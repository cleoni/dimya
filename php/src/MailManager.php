<?php
declare(strict_types=1);

namespace Dimx;

use PDO;
use PDOException;

/**
 * MailManager
 *
 * Manages the database-backed outgoing mail queue (`dimx_mail_queue`),
 * enforces email verification and activation rate-limit rules, dispatches
 * emails via PHP mail() ('simple') or native socket SMTP ('smtp'), and
 * handles inbound confirmation links and tracking pixel hits.
 *
 * Designed to run completely outside the game loop and WorldLock.
 */
class MailManager
{
    public const TYPE_NOTIFICATION = 'notification';
    public const TYPE_ACTIVATION   = 'activation';
    public const TYPE_RECOVERY     = 'recovery';

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENDING = 'sending';
    public const STATUS_SENT    = 'sent';
    public const STATUS_FAILED  = 'failed';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_USED    = 'used';

    public const MAX_ATTEMPTS              = 3;
    public const DEFAULT_BATCH_SIZE        = 20;
    public const MIN_RUN_INTERVAL_SECONDS  = 10;
    public const ACTIVATION_COOLDOWN_HOURS = 24;
    public const ACTIVATION_EXPIRY_HOURS   = 48;
    public const RECOVERY_COOLDOWN_MINUTES = 15;
    public const RECOVERY_EXPIRY_HOURS     = 2;

    /** 1x1 transparent GIF (42 bytes) for tracking pixel responses. */
    public const TRANSPARENT_GIF_BASE64 = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    protected PersistenceManager $pm;
    protected array $config;
    protected string $lockFile;
    protected string $lastRunFile;

    /** @var callable|null Optional transport override for automated testing: fn(string $to, string $subject, string $body, array $mailCfg): array{success: bool, error?: string} */
    protected $transportOverride;

    public function __construct(
        PersistenceManager $pm,
        array $config = [],
        ?callable $transportOverride = null,
        ?string $lockFile = null,
        ?string $lastRunFile = null
    ) {
        $this->pm                = $pm;
        $this->config            = $config;
        $this->transportOverride = $transportOverride;
        $this->lockFile          = $lockFile ?? (__DIR__ . '/../data/mail_worker.lock');
        $this->lastRunFile       = $lastRunFile ?? (dirname($this->lockFile) . DIRECTORY_SEPARATOR . 'mail_worker_last_run.txt');
    }

    /**
     * Derive a one-way SHA-256 key from `adminPasswd` so optional HTTP cron triggers
     * (`mail.php?action=process&key=...`) never expose the plaintext admin password in server logs.
     */
    public static function computeCronKey(string $adminPasswd): string
    {
        if ($adminPasswd === '') {
            return '';
        }
        return hash('sha256', 'dimx_mail_cron:' . $adminPasswd);
    }

    /**
     * Return the Unix timestamp (float seconds) of the last mail queue run, or 0.0 if never run.
     */
    public function getLastRunTimestamp(): float
    {
        if (!is_file($this->lastRunFile)) {
            return 0.0;
        }
        $raw = trim((string)@file_get_contents($this->lastRunFile));
        return is_numeric($raw) ? (float)$raw : 0.0;
    }

    /**
     * Check whether at least `$minIntervalSeconds` have elapsed since the last execution.
     */
    public function isCooldownElapsed(int $minIntervalSeconds = self::MIN_RUN_INTERVAL_SECONDS): bool
    {
        if ($minIntervalSeconds <= 0) {
            return true;
        }
        $lastRun = $this->getLastRunTimestamp();
        if ($lastRun <= 0.0) {
            return true;
        }
        return (microtime(true) - $lastRun) >= $minIntervalSeconds;
    }

    protected function recordLastRunTimestamp(?float $timestamp = null): void
    {
        $dir = dirname($this->lastRunFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $ts = $timestamp ?? microtime(true);
        @file_put_contents($this->lastRunFile, sprintf('%.6f', $ts), LOCK_EX);
    }

    // =========================================================================
    // URL & Pixel Helpers
    // =========================================================================

    /**
     * Build the public base URL to `php/mail.php`.
     *
     * `config['base_url']` points to the game root (e.g. `https://www.dimensionex.net/thebeach`),
     * so `/php/mail.php` is appended unless `base_url` already ends with `/php` or `/mail.php`.
     */
    public function buildMailEndpointUrl(): string
    {
        $baseUrl = rtrim((string)($this->config['base_url'] ?? 'http://localhost'), '/');
        $lower   = strtolower($baseUrl);
        if (str_ends_with($lower, '/mail.php')) {
            return $baseUrl;
        }
        if (str_ends_with($lower, '/php')) {
            return $baseUrl . '/mail.php';
        }
        return $baseUrl . '/php/mail.php';
    }

    public function buildConfirmUrl(string $token): string
    {
        return $this->buildMailEndpointUrl() . '?action=confirm&t=' . rawurlencode($token);
    }

    public function buildRecoveryUrl(string $token): string
    {
        return $this->buildMailEndpointUrl() . '?action=recover&t=' . rawurlencode($token);
    }

    public function buildPixelUrl(string $token): string
    {
        return $this->buildMailEndpointUrl() . '?action=pixel&t=' . rawurlencode($token);
    }

    /**
     * Return raw bytes of a 1x1 transparent GIF.
     */
    public static function getTransparentGifBytes(): string
    {
        return (string)base64_decode(self::TRANSPARENT_GIF_BASE64, true);
    }

    // =========================================================================
    // Verification & Rate-Limit Checks
    // =========================================================================

    /**
     * Check whether the given user has verified this exact email address in `dimx_player_prefs`.
     */
    public function isEmailVerifiedForUser(int $userId, string $mailto): bool
    {
        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null || $userId <= 0 || $mailto === '') {
            return false;
        }

        try {
            $stmt = $pdo->prepare("
                SELECT email, email_verified_at
                FROM dimx_player_prefs
                WHERE player_id = :uid
                LIMIT 1
            ");
            $stmt->execute([':uid' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return false;
            }
            $verifiedAt = $row['email_verified_at'] ?? null;
            $storedEmail = trim((string)($row['email'] ?? ''));
            return $verifiedAt !== null
                && $verifiedAt !== ''
                && strtolower($storedEmail) === strtolower(trim($mailto));
        } catch (PDOException $e) {
            error_log('MailManager::isEmailVerifiedForUser DB error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Check whether an activation email was already queued or sent for this user
     * within the last 24 hours (rule: at most 1 activation email per day).
     */
    public function hasRecentActivation(int $userId, ?int $excludeRowId = null, bool $sentOnly = false): bool
    {
        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null || $userId <= 0) {
            return false;
        }

        $statuses = $sentOnly
            ? "'" . self::STATUS_SENT . "'"
            : "'" . self::STATUS_PENDING . "','" . self::STATUS_SENDING . "','" . self::STATUS_SENT . "'";

        $sql = "
            SELECT row_id
            FROM dimx_mail_queue
            WHERE user_id = :uid
              AND mail_type = :mtype
              AND status IN ({$statuses})
              AND queued_on >= DATE_SUB(NOW(), INTERVAL " . self::ACTIVATION_COOLDOWN_HOURS . " HOUR)
        ";
        $params = [
            ':uid'   => $userId,
            ':mtype' => self::TYPE_ACTIVATION,
        ];
        if ($excludeRowId !== null && $excludeRowId > 0) {
            $sql .= " AND row_id <> :exrid";
            $params[':exrid'] = $excludeRowId;
        }
        $sql .= " LIMIT 1";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('MailManager::hasRecentActivation DB error: ' . $e->getMessage());
            return true; // fail-safe to prevent spam on DB error
        }
    }

    /**
     * Check whether a password recovery email was already queued or sent for this user
     * within the cooldown window (RECOVERY_COOLDOWN_MINUTES).
     */
    public function hasRecentRecovery(int $userId, ?int $excludeRowId = null): bool
    {
        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null || $userId <= 0) {
            return false;
        }

        $statuses = "'" . self::STATUS_PENDING . "','" . self::STATUS_SENDING . "','" . self::STATUS_SENT . "'";
        $sql = "
            SELECT row_id
            FROM dimx_mail_queue
            WHERE user_id = :uid
              AND mail_type = :mtype
              AND status IN ({$statuses})
              AND queued_on >= DATE_SUB(NOW(), INTERVAL " . self::RECOVERY_COOLDOWN_MINUTES . " MINUTE)
        ";
        $params = [
            ':uid'   => $userId,
            ':mtype' => self::TYPE_RECOVERY,
        ];
        if ($excludeRowId !== null && $excludeRowId > 0) {
            $sql .= " AND row_id <> :exrid";
            $params[':exrid'] = $excludeRowId;
        }
        $sql .= " LIMIT 1";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('MailManager::hasRecentRecovery DB error: ' . $e->getMessage());
            return true;
        }
    }

    // =========================================================================
    // Queueing
    // =========================================================================

    /**
     * Enqueue a mail message in `dimx_mail_queue`.
     *
     * Rules enforced:
     *  - Non-activation mails require a verified email address matching `dimx_player_prefs`.
     *  - Activation mails are limited to 1 per 24 hours per user_id.
     *
     * Supports placeholders `{{CONFIRM_URL}}` and `{{PIXEL_URL}}` inside `$text`.
     *
     * @return array{success: bool, row_id?: int, token?: string, code?: string, error?: string}
     */
    public function enqueue(
        string $mailType,
        int $userId,
        string $mailto,
        string $subject,
        string $text
    ): array {
        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null) {
            return ['success' => false, 'code' => 'db_unavailable', 'error' => 'Database connection is required for mail queueing.'];
        }

        $mailType = strtolower(trim($mailType));
        $mailto   = trim($mailto);
        $subject  = trim($subject);

        if ($mailType === '') {
            $mailType = self::TYPE_NOTIFICATION;
        }
        if ($userId <= 0) {
            return ['success' => false, 'code' => 'invalid_user', 'error' => 'Invalid user_id.'];
        }
        if ($mailto === '' || strlen($mailto) > 255 || filter_var($mailto, FILTER_VALIDATE_EMAIL) === false) {
            return ['success' => false, 'code' => 'invalid_email', 'error' => 'Invalid recipient email address.'];
        }
        if ($subject === '') {
            return ['success' => false, 'code' => 'invalid_subject', 'error' => 'Mail subject cannot be empty.'];
        }

        // Enforce rules at enqueue time
        if ($mailType === self::TYPE_ACTIVATION) {
            if ($this->hasRecentActivation($userId)) {
                return [
                    'success' => false,
                    'code'    => 'rate_limited',
                    'error'   => I18n::t('A verification email was already sent within the last 24 hours.'),
                ];
            }
        } else {
            if (!$this->isEmailVerifiedForUser($userId, $mailto)) {
                return [
                    'success' => false,
                    'code'    => 'unverified',
                    'error'   => I18n::t('Cannot send mail to an unverified email address.'),
                ];
            }
            if ($mailType === self::TYPE_RECOVERY && $this->hasRecentRecovery($userId)) {
                return [
                    'success' => false,
                    'code'    => 'rate_limited',
                    'error'   => I18n::t('A password recovery email was already sent recently. Please wait a few minutes and check your inbox.'),
                ];
            }
        }

        try {
            $token = bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            $token = sha1(uniqid((string)$userId, true) . $mailto . microtime(true));
        }

        $renderedText = str_replace(
            ['{{CONFIRM_URL}}', '{{RECOVERY_URL}}', '{{PIXEL_URL}}'],
            [$this->buildConfirmUrl($token), $this->buildRecoveryUrl($token), $this->buildPixelUrl($token)],
            $text
        );

        try {
            $stmt = $pdo->prepare("
                INSERT INTO dimx_mail_queue
                    (mail_type, user_id, mailto, subject, text, token, status, attempts, queued_on)
                VALUES
                    (:mtype, :uid, :mailto, :subject, :text, :token, :status, 0, NOW())
            ");
            $stmt->execute([
                ':mtype'   => $mailType,
                ':uid'     => $userId,
                ':mailto'  => $mailto,
                ':subject' => mb_substr($subject, 0, 255),
                ':text'    => $renderedText,
                ':token'   => $token,
                ':status'  => self::STATUS_PENDING,
            ]);

            return [
                'success' => true,
                'row_id'  => (int)$pdo->lastInsertId(),
                'token'   => $token,
            ];
        } catch (PDOException $e) {
            error_log('MailManager::enqueue DB error: ' . $e->getMessage());
            return ['success' => false, 'code' => 'db_error', 'error' => 'Database error: ' . $e->getMessage()];
        }
    }

    /**
     * Convenience helper to enqueue a standard email address activation/verification message.
     *
     * @return array{success: bool, row_id?: int, token?: string, code?: string, error?: string}
     */
    public function enqueueActivation(
        int $userId,
        string $mailto,
        string $playerName = '',
        string $worldName = ''
    ): array {
        $fromName = trim((string)($this->config['mail']['mailfromname'] ?? 'DimensioneY'));
        $appLabel = $worldName !== '' ? $worldName : ($fromName !== '' ? $fromName : 'DimensioneY');
        $greeting = $playerName !== ''
            ? htmlspecialchars($playerName, ENT_QUOTES, 'UTF-8')
            : I18n::t('Player');

        $subject = sprintf(I18n::t('%s - Confirm your email address'), $appLabel);
        $body = '<p>' . sprintf(I18n::t('Hello %s,'), $greeting) . '</p>'
            . '<p>' . I18n::t('Please confirm your email address by clicking the link below:') . '</p>'
            . '<p><a href="{{CONFIRM_URL}}">{{CONFIRM_URL}}</a></p>'
            . '<p>' . I18n::t('If you did not request this email, you can safely ignore it.') . '</p>';

        return $this->enqueue(self::TYPE_ACTIVATION, $userId, $mailto, $subject, $body);
    }

    /**
     * Validate nickname + verified email and enqueue a password recovery email (`mail_type = 'recovery'`).
     *
     * @return array{success: bool, row_id?: int, token?: string, code?: string, error?: string}
     */
    public function enqueueRecovery(
        string $worldId,
        string $playerName,
        string $email,
        string $worldName = ''
    ): array {
        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null) {
            return ['success' => false, 'code' => 'db_unavailable', 'error' => I18n::t('Service temporarily unavailable.')];
        }

        $playerName = trim($playerName);
        $email      = trim($email);
        if ($playerName === '') {
            return ['success' => false, 'code' => 'empty_username', 'error' => I18n::t('Player nickname cannot be empty.')];
        }
        if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['success' => false, 'code' => 'invalid_email', 'error' => I18n::t('Invalid email address.')];
        }

        $account = $this->pm->getPlayerAccount($worldId, $playerName);
        if ($account === null) {
            return [
                'success' => false,
                'code'    => 'not_found',
                'error'   => I18n::t('No account found matching that nickname and email address.'),
            ];
        }

        $userId = (int)$account['id'];
        $prefs  = $this->getPrefsRow($userId);
        $storedEmail = trim((string)($prefs['email'] ?? ''));
        if ($prefs === null || $storedEmail === '' || strtolower($storedEmail) !== strtolower($email)) {
            return [
                'success' => false,
                'code'    => 'not_found',
                'error'   => I18n::t('No account found matching that nickname and email address.'),
            ];
        }

        $verifiedAt = $prefs['email_verified_at'] ?? null;
        if ($verifiedAt === null || $verifiedAt === '') {
            return [
                'success' => false,
                'code'    => 'unverified',
                'error'   => I18n::t('This email address has not been verified yet and cannot be used for password recovery.'),
            ];
        }

        $fromName = trim((string)($this->config['mail']['mailfromname'] ?? 'DimensioneY'));
        $appLabel = $worldName !== '' ? $worldName : ($fromName !== '' ? $fromName : 'DimensioneY');
        $displayName = htmlspecialchars((string)$account['name'], ENT_QUOTES, 'UTF-8');

        $subject = sprintf(I18n::t('%s - Password Recovery'), $appLabel);
        $body = '<p>' . sprintf(I18n::t('Hello %s,'), $displayName) . '</p>'
            . '<p>' . I18n::t('We received a request to reset your password. Click the link below to set a new password:') . '</p>'
            . '<p><a href="{{RECOVERY_URL}}">{{RECOVERY_URL}}</a></p>'
            . '<p>' . I18n::t('This link will expire in 2 hours. If you did not request a password reset, you can safely ignore this email.') . '</p>';

        return $this->enqueue(self::TYPE_RECOVERY, $userId, $storedEmail, $subject, $body);
    }

    /**
     * Validate a password recovery token from `mail.php?action=recover&t=<token>`.
     *
     * @return array{success: bool, row_id?: int, user_id?: int, world_id?: string, player_name?: string, email?: string, code?: string, message?: string}
     */
    public function validateRecoveryToken(string $token): array
    {
        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null) {
            return ['success' => false, 'code' => 'db_unavailable', 'message' => I18n::t('Service temporarily unavailable.')];
        }

        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{16,64}$/i', $token)) {
            return ['success' => false, 'code' => 'invalid_token', 'message' => I18n::t('Invalid password recovery link.')];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT q.row_id, q.user_id, q.mailto, q.status, q.queued_on,
                       p.world_id, p.name AS player_name
                FROM dimx_mail_queue q
                INNER JOIN dimx_players p ON p.id = q.user_id
                WHERE q.token = :tok AND q.mail_type = :mtype
                LIMIT 1
            ");
            $stmt->execute([
                ':tok'   => $token,
                ':mtype' => self::TYPE_RECOVERY,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return ['success' => false, 'code' => 'not_found', 'message' => I18n::t('Password recovery link is invalid or expired.')];
            }

            if (strtolower((string)$row['status']) === self::STATUS_USED) {
                return ['success' => false, 'code' => 'already_used', 'message' => I18n::t('This password recovery link has already been used.')];
            }

            $expStmt = $pdo->prepare("
                SELECT 1
                FROM dimx_mail_queue
                WHERE row_id = :rid
                  AND queued_on >= DATE_SUB(NOW(), INTERVAL " . self::RECOVERY_EXPIRY_HOURS . " HOUR)
                LIMIT 1
            ");
            $expStmt->execute([':rid' => (int)$row['row_id']]);
            if (!$expStmt->fetch()) {
                return ['success' => false, 'code' => 'expired', 'message' => I18n::t('Password recovery link has expired.')];
            }

            $userId = (int)$row['user_id'];
            $mailto = trim((string)$row['mailto']);
            if (!$this->isEmailVerifiedForUser($userId, $mailto)) {
                return ['success' => false, 'code' => 'email_mismatch', 'message' => I18n::t('This email address no longer matches your current profile.')];
            }

            return [
                'success'     => true,
                'row_id'      => (int)$row['row_id'],
                'user_id'     => $userId,
                'world_id'    => (string)$row['world_id'],
                'player_name' => (string)$row['player_name'],
                'email'       => $mailto,
            ];
        } catch (PDOException $e) {
            error_log('MailManager::validateRecoveryToken DB error: ' . $e->getMessage());
            return ['success' => false, 'code' => 'db_error', 'message' => I18n::t('Service temporarily unavailable.')];
        }
    }

    /**
     * Complete password recovery: validate token + new password, update password hash,
     * and mark the recovery token (and any other open recovery tokens for the user) as used.
     *
     * @return array{success: bool, player_name?: string, code?: string, message: string}
     */
    public function completePasswordRecovery(string $token, string $newPassword, string $confirmPassword): array
    {
        if ($newPassword === '') {
            return ['success' => false, 'code' => 'empty_password', 'message' => I18n::t('New password cannot be empty.')];
        }
        if ($newPassword !== $confirmPassword) {
            return ['success' => false, 'code' => 'mismatch', 'message' => I18n::t('New passwords do not match.')];
        }

        $check = $this->validateRecoveryToken($token);
        if (empty($check['success'])) {
            return [
                'success' => false,
                'code'    => (string)($check['code'] ?? 'invalid_token'),
                'message' => (string)($check['message'] ?? I18n::t('Password recovery link is invalid or expired.')),
            ];
        }

        $userId = (int)$check['user_id'];
        $rowId  = (int)$check['row_id'];
        $updRes = $this->pm->setPlayerPasswordById($userId, $newPassword);
        if (empty($updRes['success'])) {
            return [
                'success' => false,
                'code'    => (string)($updRes['code'] ?? 'update_failed'),
                'message' => (string)($updRes['error'] ?? I18n::t('Unable to update password at this time.')),
            ];
        }

        $pdo = $this->pm->getPdo();
        if ($pdo !== null) {
            try {
                // Mark this recovery token as used (and invalidate any other pending/sent recovery tokens for this user)
                $stmt = $pdo->prepare("
                    UPDATE dimx_mail_queue
                    SET status = :used, opened_on = COALESCE(opened_on, NOW())
                    WHERE row_id = :rid
                       OR (user_id = :uid AND mail_type = :mtype AND status IN (:pending, :sent))
                ");
                $stmt->execute([
                    ':used'    => self::STATUS_USED,
                    ':rid'     => $rowId,
                    ':uid'     => $userId,
                    ':mtype'   => self::TYPE_RECOVERY,
                    ':pending' => self::STATUS_PENDING,
                    ':sent'    => self::STATUS_SENT,
                ]);

                $prefsStmt = $pdo->prepare("UPDATE dimx_player_prefs SET last_read_at = NOW() WHERE player_id = :uid");
                $prefsStmt->execute([':uid' => $userId]);
            } catch (PDOException $e) {
                error_log('MailManager::completePasswordRecovery status update error: ' . $e->getMessage());
            }
        }

        return [
            'success'     => true,
            'player_name' => (string)$check['player_name'],
            'message'     => I18n::t('Your password has been updated. You can now log in with your new password.'),
        ];
    }

    // =========================================================================
    // Queue Processing (Cron / Worker)
    // =========================================================================

    /**
     * WP-Cron style entry point intended to run at request shutdown (outside WorldLock).
     * Performs a fast file-based timestamp check first so consecutive calls within
     * `$minIntervalSeconds` (default 10s) return immediately with zero DB queries.
     *
     * @return array{success: bool, throttled: bool, locked: bool, processed: int, sent: int, skipped: int, failed: int, error?: string}
     */
    public function maybeProcessQueue(
        int $batchSize = self::DEFAULT_BATCH_SIZE,
        int $minIntervalSeconds = self::MIN_RUN_INTERVAL_SECONDS
    ): array {
        return $this->processQueue($batchSize, true, $minIntervalSeconds);
    }

    /**
     * Extract pending (and retryable failed) mails from `dimx_mail_queue` and send them.
     * Protected by a non-blocking file lock and an optional minimum interval cooldown
     * so overlapping or rapid consecutive calls never double-send.
     *
     * @return array{success: bool, throttled: bool, locked: bool, processed: int, sent: int, skipped: int, failed: int, error?: string}
     */
    public function processQueue(
        int $batchSize = self::DEFAULT_BATCH_SIZE,
        bool $enforceCooldown = false,
        int $minIntervalSeconds = self::MIN_RUN_INTERVAL_SECONDS
    ): array {
        // Fast-path throttle check before touching DB or lock file
        if ($enforceCooldown && !$this->isCooldownElapsed($minIntervalSeconds)) {
            return [
                'success'   => true,
                'throttled' => true,
                'locked'    => false,
                'processed' => 0,
                'sent'      => 0,
                'skipped'   => 0,
                'failed'    => 0,
            ];
        }

        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null) {
            return [
                'success'   => false,
                'throttled' => false,
                'locked'    => false,
                'processed' => 0,
                'sent'      => 0,
                'skipped'   => 0,
                'failed'    => 0,
                'error'     => 'Database connection is unavailable.',
            ];
        }

        $batchSize = max(1, min(200, $batchSize));

        $lockDir = dirname($this->lockFile);
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0777, true);
        }

        $fp = @fopen($this->lockFile, 'c+');
        if ($fp === false) {
            return [
                'success'   => false,
                'throttled' => false,
                'locked'    => false,
                'processed' => 0,
                'sent'      => 0,
                'skipped'   => 0,
                'failed'    => 0,
                'error'     => 'Unable to open worker lock file.',
            ];
        }

        if (!@flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return [
                'success'   => true,
                'throttled' => false,
                'locked'    => true,
                'processed' => 0,
                'sent'      => 0,
                'skipped'   => 0,
                'failed'    => 0,
            ];
        }

        // Re-check cooldown inside the exclusive lock to prevent boundary races
        if ($enforceCooldown && !$this->isCooldownElapsed($minIntervalSeconds)) {
            @flock($fp, LOCK_UN);
            fclose($fp);
            return [
                'success'   => true,
                'throttled' => true,
                'locked'    => false,
                'processed' => 0,
                'sent'      => 0,
                'skipped'   => 0,
                'failed'    => 0,
            ];
        }

        // Record execution timestamp immediately upon acquiring the lock
        $this->recordLastRunTimestamp();

        $processed = 0;
        $sent      = 0;
        $skipped   = 0;
        $failed    = 0;

        try {
            $stmt = $pdo->prepare("
                SELECT row_id, mail_type, user_id, mailto, subject, text, token, status, attempts
                FROM dimx_mail_queue
                WHERE status = :pending
                   OR (status = :failed AND attempts < :maxAttempts)
                ORDER BY queued_on ASC, row_id ASC
                LIMIT :lim
            ");
            $stmt->bindValue(':pending', self::STATUS_PENDING, PDO::PARAM_STR);
            $stmt->bindValue(':failed', self::STATUS_FAILED, PDO::PARAM_STR);
            $stmt->bindValue(':maxAttempts', self::MAX_ATTEMPTS, PDO::PARAM_INT);
            $stmt->bindValue(':lim', $batchSize, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $rowId    = (int)$row['row_id'];
                $mailType = strtolower(trim((string)$row['mail_type']));
                $userId   = (int)$row['user_id'];
                $mailto   = trim((string)$row['mailto']);
                $subject  = (string)$row['subject'];
                $body     = (string)$row['text'];
                $token    = (string)$row['token'];

                // Atomically claim row
                $claim = $pdo->prepare("
                    UPDATE dimx_mail_queue
                    SET status = :sending, attempts = attempts + 1
                    WHERE row_id = :rid AND status IN (:pending, :failed)
                ");
                $claim->execute([
                    ':sending' => self::STATUS_SENDING,
                    ':rid'     => $rowId,
                    ':pending' => self::STATUS_PENDING,
                    ':failed'  => self::STATUS_FAILED,
                ]);
                if ($claim->rowCount() !== 1) {
                    continue;
                }

                $processed++;

                // Defense-in-depth rule re-check at send time
                $skipReason = $this->checkSendEligibility($rowId, $mailType, $userId, $mailto);
                if ($skipReason !== null) {
                    $this->markRowStatus($rowId, self::STATUS_SKIPPED, $skipReason);
                    $skipped++;
                    continue;
                }

                // Append tracking pixel to outgoing HTML message
                $outgoingBody = $this->injectTrackingPixel($body, $token);

                $res = $this->sendMail($mailto, $subject, $outgoingBody);
                if (!empty($res['success'])) {
                    $upd = $pdo->prepare("
                        UPDATE dimx_mail_queue
                        SET status = :sent, sent_on = NOW(), last_error = NULL
                        WHERE row_id = :rid
                    ");
                    $upd->execute([
                        ':sent' => self::STATUS_SENT,
                        ':rid'  => $rowId,
                    ]);
                    $sent++;
                } else {
                    $errMsg = mb_substr((string)($res['error'] ?? 'Unknown mail transport error'), 0, 500);
                    $this->markRowStatus($rowId, self::STATUS_FAILED, $errMsg);
                    $failed++;
                }
            }
        } catch (PDOException $e) {
            error_log('MailManager::processQueue DB error: ' . $e->getMessage());
            return [
                'success'   => false,
                'throttled' => false,
                'locked'    => false,
                'processed' => $processed,
                'sent'      => $sent,
                'skipped'   => $skipped,
                'failed'    => $failed,
                'error'     => 'Database error: ' . $e->getMessage(),
            ];
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }

        return [
            'success'   => true,
            'throttled' => false,
            'locked'    => false,
            'processed' => $processed,
            'sent'      => $sent,
            'skipped'   => $skipped,
            'failed'    => $failed,
        ];
    }

    /**
     * Re-verify eligibility right before sending a queued mail row.
     * Returns null if eligible to send, or a skip reason string otherwise.
     */
    protected function checkSendEligibility(int $rowId, string $mailType, int $userId, string $mailto): ?string
    {
        if ($mailto === '' || filter_var($mailto, FILTER_VALIDATE_EMAIL) === false) {
            return 'Invalid recipient email address';
        }

        if ($mailType === self::TYPE_ACTIVATION) {
            if ($this->hasRecentActivation($userId, $rowId, true)) {
                return 'Activation rate limit (1 per 24h) exceeded';
            }
            $prefs = $this->getPrefsRow($userId);
            if ($prefs !== null) {
                $currentEmail = trim((string)($prefs['email'] ?? ''));
                if ($currentEmail !== '' && strtolower($currentEmail) !== strtolower($mailto)) {
                    return 'Recipient email changed before activation was sent';
                }
                if (!empty($prefs['email_verified_at']) && strtolower($currentEmail) === strtolower($mailto)) {
                    return 'Recipient email is already verified';
                }
            }
            return null;
        }

        // All non-activation mails require a verified email address
        if (!$this->isEmailVerifiedForUser($userId, $mailto)) {
            return 'Recipient email is not verified';
        }

        return null;
    }

    protected function markRowStatus(int $rowId, string $status, ?string $error = null): void
    {
        $pdo = $this->pm->getPdo();
        if ($pdo === null) {
            return;
        }
        $upd = $pdo->prepare("
            UPDATE dimx_mail_queue
            SET status = :status, last_error = :err
            WHERE row_id = :rid
        ");
        $upd->execute([
            ':status' => $status,
            ':err'    => $error !== null ? mb_substr($error, 0, 500) : null,
            ':rid'    => $rowId,
        ]);
    }

    protected function getPrefsRow(int $userId): ?array
    {
        $pdo = $this->pm->getPdo();
        if ($pdo === null || $userId <= 0) {
            return null;
        }
        $stmt = $pdo->prepare("
            SELECT player_id, world_id, email, email_verified_at, last_read_at
            FROM dimx_player_prefs
            WHERE player_id = :uid
            LIMIT 1
        ");
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Inject a 1x1 tracking pixel into the outgoing HTML body if not already present.
     */
    protected function injectTrackingPixel(string $body, string $token): string
    {
        if ($token === '') {
            return $body;
        }
        $pixelUrl = $this->buildPixelUrl($token);
        if (str_contains($body, $pixelUrl)) {
            return $body;
        }
        $img = '<img src="' . htmlspecialchars($pixelUrl, ENT_QUOTES, 'UTF-8')
            . '" width="1" height="1" alt="" style="display:none;border:0;" />';

        if (stripos($body, '</body>') !== false) {
            return (string)preg_replace('/<\/body>/i', $img . '</body>', $body, 1);
        }
        return $body . "\n" . $img;
    }

    // =========================================================================
    // Inbound Signals: Email Confirmation & Tracking Pixel
    // =========================================================================

    /**
     * Handle an inbound email confirmation link (`mail.php?action=confirm&t=<token>`).
     *
     * @return array{success: bool, already_verified?: bool, email?: string, message: string, code?: string}
     */
    public function handleConfirm(string $token): array
    {
        $pdo = $this->pm->getPdo();
        if (!$this->pm->isConnected() || $pdo === null) {
            return ['success' => false, 'code' => 'db_unavailable', 'message' => I18n::t('Service temporarily unavailable.')];
        }

        $token = trim($token);
        if (!preg_match('/^[a-f0-9]{16,64}$/i', $token)) {
            return ['success' => false, 'code' => 'invalid_token', 'message' => I18n::t('Invalid confirmation link.')];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT row_id, user_id, mailto, queued_on
                FROM dimx_mail_queue
                WHERE token = :tok AND mail_type = :mtype
                LIMIT 1
            ");
            $stmt->execute([
                ':tok'   => $token,
                ':mtype' => self::TYPE_ACTIVATION,
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return ['success' => false, 'code' => 'not_found', 'message' => I18n::t('Confirmation link is invalid or expired.')];
            }

            // Check token expiry (48 hours from queued_on)
            $expStmt = $pdo->prepare("
                SELECT 1
                FROM dimx_mail_queue
                WHERE row_id = :rid
                  AND queued_on >= DATE_SUB(NOW(), INTERVAL " . self::ACTIVATION_EXPIRY_HOURS . " HOUR)
                LIMIT 1
            ");
            $expStmt->execute([':rid' => (int)$row['row_id']]);
            if (!$expStmt->fetch()) {
                return ['success' => false, 'code' => 'expired', 'message' => I18n::t('Confirmation link has expired.')];
            }

            $userId = (int)$row['user_id'];
            $mailto = trim((string)$row['mailto']);
            $prefs  = $this->getPrefsRow($userId);

            if ($prefs === null || strtolower(trim((string)($prefs['email'] ?? ''))) !== strtolower($mailto)) {
                return [
                    'success' => false,
                    'code'    => 'email_mismatch',
                    'message' => I18n::t('This email address no longer matches your current profile.'),
                ];
            }

            // Record opened_on on the queue row as well
            $pdo->prepare("UPDATE dimx_mail_queue SET opened_on = COALESCE(opened_on, NOW()) WHERE row_id = :rid")
                ->execute([':rid' => (int)$row['row_id']]);

            if (!empty($prefs['email_verified_at'])) {
                $pdo->prepare("UPDATE dimx_player_prefs SET last_read_at = NOW() WHERE player_id = :uid")
                    ->execute([':uid' => $userId]);
                return [
                    'success'          => true,
                    'already_verified' => true,
                    'email'            => $mailto,
                    'message'          => I18n::t('Your email address is already verified.'),
                ];
            }

            $pdo->prepare("
                UPDATE dimx_player_prefs
                SET email_verified_at = NOW(), last_read_at = NOW()
                WHERE player_id = :uid
            ")->execute([':uid' => $userId]);

            return [
                'success'          => true,
                'already_verified' => false,
                'email'            => $mailto,
                'message'          => I18n::t('Your email address has been confirmed.'),
            ];
        } catch (PDOException $e) {
            error_log('MailManager::handleConfirm DB error: ' . $e->getMessage());
            return ['success' => false, 'code' => 'db_error', 'message' => I18n::t('Unable to confirm email address at this time.')];
        }
    }

    /**
     * Handle an inbound tracking pixel request (`mail.php?action=pixel&t=<token>`).
     * Records `opened_on` on `dimx_mail_queue` and updates `last_read_at` on `dimx_player_prefs`.
     *
     * @return array{recorded: bool, row_id?: int, user_id?: int}
     */
    public function handlePixel(string $token): array
    {
        $pdo = $this->pm->getPdo();
        $token = trim($token);
        if (!$this->pm->isConnected() || $pdo === null || !preg_match('/^[a-f0-9]{16,64}$/i', $token)) {
            return ['recorded' => false];
        }

        try {
            $stmt = $pdo->prepare("
                SELECT row_id, user_id
                FROM dimx_mail_queue
                WHERE token = :tok
                LIMIT 1
            ");
            $stmt->execute([':tok' => $token]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return ['recorded' => false];
            }

            $rowId  = (int)$row['row_id'];
            $userId = (int)$row['user_id'];

            $pdo->prepare("UPDATE dimx_mail_queue SET opened_on = COALESCE(opened_on, NOW()) WHERE row_id = :rid")
                ->execute([':rid' => $rowId]);

            if ($userId > 0) {
                $pdo->prepare("UPDATE dimx_player_prefs SET last_read_at = NOW() WHERE player_id = :uid")
                    ->execute([':uid' => $userId]);
            }

            return [
                'recorded' => true,
                'row_id'   => $rowId,
                'user_id'  => $userId,
            ];
        } catch (PDOException $e) {
            error_log('MailManager::handlePixel DB error: ' . $e->getMessage());
            return ['recorded' => false];
        }
    }

    // =========================================================================
    // Mail Transport ('simple' via PHP mail() or 'smtp' via native sockets)
    // =========================================================================

    /**
     * Dispatch a single HTML email according to `$config['mail']`.
     *
     * @return array{success: bool, error?: string}
     */
    public function sendMail(string $to, string $subject, string $htmlBody): array
    {
        $mailCfg = is_array($this->config['mail'] ?? null) ? $this->config['mail'] : [];

        if ($this->transportOverride !== null) {
            $result = ($this->transportOverride)($to, $subject, $htmlBody, $mailCfg);
            return is_array($result) ? $result : ['success' => (bool)$result];
        }

        $method = strtolower(trim((string)($mailCfg['method'] ?? 'simple')));
        if ($method === 'smtp') {
            return $this->sendSmtp($to, $subject, $htmlBody, $mailCfg);
        }

        return $this->sendSimple($to, $subject, $htmlBody, $mailCfg);
    }

    protected function formatFromHeader(array $mailCfg): array
    {
        $fromEmail = trim((string)($mailCfg['mailuser'] ?? ''));
        $fromName  = trim((string)($mailCfg['mailfromname'] ?? ''));

        if ($fromEmail === '') {
            return ['email' => '', 'header' => ''];
        }
        if ($fromName !== '') {
            $encodedName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            return ['email' => $fromEmail, 'header' => "{$encodedName} <{$fromEmail}>"];
        }
        return ['email' => $fromEmail, 'header' => $fromEmail];
    }

    protected function encodeHeaderSubject(string $subject): string
    {
        $clean = str_replace(["\r", "\n"], ' ', $subject);
        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    }

    /**
     * Send via PHP's built-in mail() function.
     *
     * @return array{success: bool, error?: string}
     */
    protected function sendSimple(string $to, string $subject, string $htmlBody, array $mailCfg): array
    {
        $from = $this->formatFromHeader($mailCfg);
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        if ($from['header'] !== '') {
            $headers[] = 'From: ' . $from['header'];
        }

        $encodedBody = chunk_split(base64_encode($htmlBody));
        $ok = @mail($to, $this->encodeHeaderSubject($subject), $encodedBody, implode("\r\n", $headers));
        if (!$ok) {
            $lastErr = error_get_last();
            return ['success' => false, 'error' => (string)($lastErr['message'] ?? 'PHP mail() returned false')];
        }
        return ['success' => true];
    }

    /**
     * Send via native PHP TCP/TLS sockets (zero external dependencies).
     * Supports implicit SSL on port 465, STARTTLS on port 587 (or whenever advertised),
     * and AUTH LOGIN when `mailuser` and `mailpass` are provided.
     *
     * @return array{success: bool, error?: string}
     */
    protected function sendSmtp(string $to, string $subject, string $htmlBody, array $mailCfg): array
    {
        $host = trim((string)($mailCfg['mailsrv'] ?? ''));
        $port = (int)($mailCfg['mailport'] ?? 587);
        $user = trim((string)($mailCfg['mailuser'] ?? ''));
        $pass = (string)($mailCfg['mailpass'] ?? '');

        if ($host === '') {
            return ['success' => false, 'error' => 'SMTP server (mailsrv) is not configured.'];
        }
        if ($port <= 0) {
            $port = 587;
        }

        $from = $this->formatFromHeader($mailCfg);
        $fromEmail = $from['email'] !== '' ? $from['email'] : 'noreply@localhost';
        $fromHeader = $from['header'] !== '' ? $from['header'] : $fromEmail;

        $remote = ($port === 465) ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
        $errno  = 0;
        $errstr = '';
        $sock   = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT);
        if (!is_resource($sock)) {
            return ['success' => false, 'error' => "SMTP connect failed ({$errno}): {$errstr}"];
        }
        stream_set_timeout($sock, 10);

        $readResp = static function ($s): array {
            $lines = '';
            $code  = 0;
            while (($line = fgets($s, 515)) !== false) {
                $lines .= $line;
                $code = (int)substr($line, 0, 3);
                if (strlen($line) < 4 || $line[3] === ' ') {
                    break;
                }
            }
            return [$code, trim($lines)];
        };

        $cmd = static function ($s, string $command, array $expectedCodes) use ($readResp): array {
            fwrite($s, $command . "\r\n");
            [$code, $msg] = $readResp($s);
            if (!in_array($code, $expectedCodes, true)) {
                return [false, $code, $msg];
            }
            return [true, $code, $msg];
        };

        try {
            [$code, $banner] = $readResp($sock);
            if ($code !== 220) {
                return ['success' => false, 'error' => "SMTP unexpected banner ({$code}): {$banner}"];
            }

            $ehloHost = gethostname() ?: 'localhost';
            [$ok, $code, $ehloResp] = $cmd($sock, "EHLO {$ehloHost}", [250]);
            if (!$ok) {
                return ['success' => false, 'error' => "SMTP EHLO failed ({$code}): {$ehloResp}"];
            }

            // Upgrade to TLS via STARTTLS when not already on implicit SSL (465)
            if ($port !== 465 && stripos($ehloResp, 'STARTTLS') !== false) {
                [$ok, $code, $msg] = $cmd($sock, 'STARTTLS', [220]);
                if (!$ok) {
                    return ['success' => false, 'error' => "SMTP STARTTLS failed ({$code}): {$msg}"];
                }
                $cryptoOk = @stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if (!$cryptoOk) {
                    return ['success' => false, 'error' => 'SMTP TLS handshake failed.'];
                }
                [$ok, $code, $ehloResp] = $cmd($sock, "EHLO {$ehloHost}", [250]);
                if (!$ok) {
                    return ['success' => false, 'error' => "SMTP post-TLS EHLO failed ({$code}): {$ehloResp}"];
                }
            }

            // Authenticate when credentials are configured
            if ($user !== '' && $pass !== '') {
                [$ok, $code, $msg] = $cmd($sock, 'AUTH LOGIN', [334]);
                if (!$ok) {
                    return ['success' => false, 'error' => "SMTP AUTH LOGIN failed ({$code}): {$msg}"];
                }
                [$ok, $code, $msg] = $cmd($sock, base64_encode($user), [334]);
                if (!$ok) {
                    return ['success' => false, 'error' => "SMTP username rejected ({$code}): {$msg}"];
                }
                [$ok, $code, $msg] = $cmd($sock, base64_encode($pass), [235]);
                if (!$ok) {
                    return ['success' => false, 'error' => "SMTP password rejected ({$code}): {$msg}"];
                }
            }

            [$ok, $code, $msg] = $cmd($sock, "MAIL FROM:<{$fromEmail}>", [250]);
            if (!$ok) {
                return ['success' => false, 'error' => "SMTP MAIL FROM failed ({$code}): {$msg}"];
            }

            [$ok, $code, $msg] = $cmd($sock, "RCPT TO:<{$to}>", [250, 251]);
            if (!$ok) {
                return ['success' => false, 'error' => "SMTP RCPT TO failed ({$code}): {$msg}"];
            }

            [$ok, $code, $msg] = $cmd($sock, 'DATA', [354]);
            if (!$ok) {
                return ['success' => false, 'error' => "SMTP DATA failed ({$code}): {$msg}"];
            }

            $dateHeader = date(DATE_RFC2822);
            $encodedSubject = $this->encodeHeaderSubject($subject);
            $encodedBody = chunk_split(base64_encode($htmlBody));

            $message = "Date: {$dateHeader}\r\n"
                . "From: {$fromHeader}\r\n"
                . "To: <{$to}>\r\n"
                . "Subject: {$encodedSubject}\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . "\r\n"
                . $encodedBody;

            // RFC 5321 dot-stuffing
            $message = str_replace("\r\n.", "\r\n..", $message);
            if (!str_ends_with($message, "\r\n")) {
                $message .= "\r\n";
            }

            fwrite($sock, $message . ".\r\n");
            [$code, $msg] = $readResp($sock);
            if ($code !== 250) {
                return ['success' => false, 'error' => "SMTP message body rejected ({$code}): {$msg}"];
            }

            @fwrite($sock, "QUIT\r\n");
            return ['success' => true];
        } finally {
            fclose($sock);
        }
    }
}
