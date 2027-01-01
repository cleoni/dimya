<?php
declare(strict_types=1);

namespace Dimx;

use PDO;
use PDOException;

/**
 * PersistenceManager
 *
 * Handles game persistence using MySQL via PDO, with transparent fallback to
 * JSON file storage if MySQL is unconfigured or temporarily unavailable.
 *
 * Key design:
 *  - World state is stored as a full PHP-serialized + base64-encoded blob in
 *    dimx_worlds.state_json.  This makes save/load trivially round-trip the
 *    entire object graph (rooms, items, links, characters, events, players).
 *  - Player console messages pending delivery are stored per-player in
 *    dimx_players.console_json so they survive across HTTP requests.
 *  - Chat messages live in dimx_messages and are written/read WITHOUT holding
 *    the world lock (fully concurrent).
 */
class PersistenceManager
{
    /**
     * Increment whenever the MySQL schema in initTables() changes.
     * Installations automatically run initTables() once after an upgrade.
     */
    public const SCHEMA_VERSION = 3;

    protected ?PDO $pdo = null;
    protected bool $dbConnected = false;
    protected string $storageDir = '';
    protected array $dbConfig = [];

    public function __construct(array $dbConfig = [], string $storageDir = __DIR__ . '/../data')
    {
        $this->dbConfig   = $dbConfig;
        $this->storageDir = rtrim($storageDir, '/\\');

        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0777, true);
        }

        $this->connect();
    }

    /**
     * Prevent serializing the live PDO instance.
     */
    public function __sleep(): array
    {
        return ['dbConfig', 'storageDir', 'dbConnected'];
    }

    public function __wakeup(): void
    {
        $this->connect();
    }

    // =========================================================================
    // Connection
    // =========================================================================

    /**
     * Connect to MySQL database or switch to file storage fallback.
     */
    public function connect(): bool
    {
        if (empty($this->dbConfig['dbname'])) {
            $this->dbConnected = false;
            return false;
        }

        $host   = $this->dbConfig['host']   ?? '127.0.0.1';
        $port   = $this->dbConfig['port']   ?? 3306;
        $dbname = $this->dbConfig['dbname'];
        $user   = $this->dbConfig['user']   ?? 'root';
        $pass   = $this->dbConfig['pass']   ?? '';

        try {
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
            $this->pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $this->dbConnected = true;
            $this->ensureSchema();
            return true;
        } catch (PDOException $e) {
            $this->pdo         = null;
            $this->dbConnected = false;
            return false;
        }
    }

    public function isConnected(): bool
    {
        return $this->dbConnected && $this->pdo !== null;
    }

    /** Return the raw PDO handle (needed by WorldLock). */
    public function getPdo(): ?PDO
    {
        return $this->pdo;
    }

    // =========================================================================
    // Schema
    // =========================================================================

    /**
     * Path to the local schema-version stamp file for the configured database.
     */
    protected function getSchemaStampFile(): string
    {
        $host   = (string)($this->dbConfig['host']   ?? '127.0.0.1');
        $port   = (string)($this->dbConfig['port']   ?? 3306);
        $dbname = (string)($this->dbConfig['dbname'] ?? '');
        $key    = substr(sha1("{$host}:{$port}/{$dbname}"), 0, 12);
        return "{$this->storageDir}/.schema_version_{$key}";
    }

    /**
     * Run initTables() only when the recorded schema version for this database
     * is missing or older than self::SCHEMA_VERSION.
     */
    protected function ensureSchema(): void
    {
        $stampFile = $this->getSchemaStampFile();
        $applied   = is_file($stampFile) ? (int)trim((string)@file_get_contents($stampFile)) : 0;
        if ($applied >= self::SCHEMA_VERSION) {
            return;
        }
        $this->initTables();
    }

    /**
     * Record that self::SCHEMA_VERSION has been applied to the current database.
     */
    protected function writeSchemaStamp(): void
    {
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0777, true);
        }
        @file_put_contents($this->getSchemaStampFile(), (string)self::SCHEMA_VERSION, LOCK_EX);
    }

    /**
     * Initialize required MySQL schema if not present.
     */
    public function initTables(): bool
    {
        if (!$this->isConnected()) {
            return false;
        }

        // Each DDL statement runs in its own try/catch so a failure on one
        // (e.g. column already exists, or unsupported syntax on older MariaDB)
        // never prevents the rest from executing.
        $errors = [];

        $statements = [
            // ---- CREATE tables (safe to repeat) ----
            'create_worlds' => "CREATE TABLE IF NOT EXISTS dimx_worlds (
                world_id    VARCHAR(64)  PRIMARY KEY,
                name        VARCHAR(128) NOT NULL,
                instance_id VARCHAR(64)  NOT NULL DEFAULT '',
                mode        INT          DEFAULT 1,
                state_json  LONGTEXT,
                world_src   VARCHAR(512) DEFAULT NULL,
                updated_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'create_players' => "CREATE TABLE IF NOT EXISTS dimx_players (
                id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                world_id        VARCHAR(64)  NOT NULL,
                name            VARCHAR(128) NOT NULL,
                player_id       VARCHAR(64)  NOT NULL DEFAULT '',
                password        VARCHAR(255) NOT NULL DEFAULT '',
                is_bot          TINYINT(1)   DEFAULT 0,
                score           INT          DEFAULT 0,
                container_id    VARCHAR(64)  NOT NULL DEFAULT '',
                properties_json MEDIUMTEXT,
                items_json      MEDIUMTEXT,
                console_json    MEDIUMTEXT,
                created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
                updated_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_world_name (world_id, name),
                INDEX idx_world (world_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'create_settings' => "CREATE TABLE IF NOT EXISTS dimx_settings (
                world_id      VARCHAR(64)  NOT NULL,
                setting_key   VARCHAR(128) NOT NULL,
                setting_value MEDIUMTEXT,
                updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (world_id, setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'create_messages' => "CREATE TABLE IF NOT EXISTS dimx_messages (
                message_id     BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                world_id       VARCHAR(64)  NOT NULL,
                sender_name    VARCHAR(128) NOT NULL,
                recipient_name VARCHAR(128) DEFAULT NULL,
                message_text   TEXT         NOT NULL,
                created_at     TIMESTAMP(3) DEFAULT CURRENT_TIMESTAMP(3),
                INDEX idx_world_time (world_id, message_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'create_commands' => "CREATE TABLE IF NOT EXISTS dimx_commands (
                command_id     BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                world_id       VARCHAR(64)  NOT NULL,
                player_name    VARCHAR(128) NOT NULL,
                command_text   VARCHAR(255) NOT NULL,
                created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_world_player (world_id, player_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'create_goals' => "CREATE TABLE IF NOT EXISTS dimx_goals (
                goal_id       BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                world_id      VARCHAR(64)  NOT NULL,
                player_name   VARCHAR(128) NOT NULL,
                score         INT          DEFAULT 0,
                world_version VARCHAR(32)  DEFAULT NULL,
                message       TEXT         DEFAULT NULL,
                created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_world (world_id),
                INDEX idx_world_player (world_id, player_name),
                INDEX idx_world_time (world_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'create_player_prefs' => "CREATE TABLE IF NOT EXISTS dimx_player_prefs (
                player_id         INT UNSIGNED PRIMARY KEY,
                world_id          VARCHAR(64)  NOT NULL DEFAULT '',
                email             VARCHAR(255) NOT NULL DEFAULT '',
                email_verified_at DATETIME     DEFAULT NULL,
                prefs_json        MEDIUMTEXT   DEFAULT NULL,
                last_read_at      DATETIME     DEFAULT NULL,
                updated_at        TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_world (world_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'create_mail_queue' => "CREATE TABLE IF NOT EXISTS dimx_mail_queue (
                row_id      BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                mail_type   VARCHAR(32)      NOT NULL DEFAULT 'notification',
                user_id     INT UNSIGNED     NOT NULL DEFAULT 0,
                mailto      VARCHAR(255)     NOT NULL DEFAULT '',
                subject     VARCHAR(255)     NOT NULL DEFAULT '',
                text        MEDIUMTEXT       NOT NULL,
                token       VARCHAR(64)      NOT NULL DEFAULT '',
                status      VARCHAR(24)      NOT NULL DEFAULT 'pending',
                attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
                last_error  VARCHAR(512)     DEFAULT NULL,
                queued_on   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
                sent_on     DATETIME         DEFAULT NULL,
                opened_on   DATETIME         DEFAULT NULL,
                INDEX idx_status_queued (status, queued_on),
                INDEX idx_user_type_queued (user_id, mail_type, queued_on),
                INDEX idx_token (token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        foreach ($statements as $key => $sql) {
            try {
                $this->pdo->exec($sql);
            } catch (PDOException $e) {
                $errors[$key] = $e->getMessage();
                error_log("PersistenceManager::initTables [{$key}]: " . $e->getMessage());
            }
        }

        // ---- ALTER: add missing columns safely across all MySQL & MariaDB versions ----
        // Avoid "ADD COLUMN IF NOT EXISTS" because standard MySQL (< 8.0.29) throws syntax error 1064.
        $columnAdditions = [
            'dimx_worlds'   => [
                'world_src' => "ALTER TABLE dimx_worlds ADD COLUMN world_src VARCHAR(512) DEFAULT NULL",
            ],
            'dimx_players'  => [
                'console_json' => "ALTER TABLE dimx_players ADD COLUMN console_json MEDIUMTEXT",
                'is_bot'       => "ALTER TABLE dimx_players ADD COLUMN is_bot TINYINT(1) DEFAULT 0",
                'id'           => "ALTER TABLE dimx_players ADD COLUMN id INT UNSIGNED AUTO_INCREMENT UNIQUE FIRST",
                'created_at'   => "ALTER TABLE dimx_players ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP AFTER console_json",
            ],
            'dimx_messages' => [
                'recipient_name' => "ALTER TABLE dimx_messages ADD COLUMN recipient_name VARCHAR(128) DEFAULT NULL",
            ],
            'dimx_player_prefs' => [
                'email_verified_at' => "ALTER TABLE dimx_player_prefs ADD COLUMN email_verified_at DATETIME DEFAULT NULL AFTER email",
            ],
        ];

        foreach ($columnAdditions as $table => $cols) {
            foreach ($cols as $col => $alterSql) {
                try {
                    $checkStmt = $this->pdo->query("SHOW COLUMNS FROM `{$table}` LIKE '{$col}'");
                    if (!$checkStmt->fetch()) {
                        $this->pdo->exec($alterSql);
                        if ($table === 'dimx_players' && $col === 'created_at') {
                            // Backfill existing accounts with their latest savegame datetime without bumping updated_at
                            $this->pdo->exec("UPDATE dimx_players SET created_at = updated_at, updated_at = updated_at WHERE updated_at IS NOT NULL");
                        }
                    }
                } catch (PDOException $e) {
                    $errors["alter_{$table}_{$col}"] = $e->getMessage();
                    error_log("PersistenceManager::initTables [alter_{$table}_{$col}]: " . $e->getMessage());
                }
            }
        }

        // Modifications that are safe to repeat
        $modifications = [
            'alter_worlds_json'  => "ALTER TABLE dimx_worlds MODIFY COLUMN state_json LONGTEXT",
            'alter_players_pass' => "ALTER TABLE dimx_players MODIFY COLUMN password VARCHAR(255) NOT NULL DEFAULT ''",
        ];

        foreach ($modifications as $key => $sql) {
            try {
                $this->pdo->exec($sql);
            } catch (PDOException $e) {
                $errors[$key] = $e->getMessage();
                error_log("PersistenceManager::initTables [{$key}]: " . $e->getMessage());
            }
        }

        // Return true if no errors, or only ALTER errors (which often just mean
        // the column already exists in the right form — not a real problem).
        $createErrors = array_filter($errors, fn($k) => str_starts_with($k, 'create_'), ARRAY_FILTER_USE_KEY);
        $ok = empty($createErrors);
        if ($ok) {
            $this->writeSchemaStamp();
        }
        return $ok;
    }

    // =========================================================================
    // World state (full serialized object graph)
    // =========================================================================

    /**
     * Save the complete world object to MySQL (or file fallback).
     *
     * The world is serialized with PHP serialize() and base64-encoded so it
     * survives round-trips through TEXT columns without encoding issues.
     * The PersistenceManager reference is excluded via World::__sleep().
     */
    public function saveWorld(World $world, ?string $worldSrc = null): bool
    {
        // Detach persistence before serializing (PDO is not serializable).
        $pm = $world->persistence;
        $world->persistence = null;
        $blob = base64_encode(serialize($world));
        $world->persistence = $pm;

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO dimx_worlds (world_id, name, instance_id, mode, state_json, world_src)
                    VALUES (:wid, :name, :inst, :mode, :json, :src)
                    ON DUPLICATE KEY UPDATE
                        name        = VALUES(name),
                        instance_id = VALUES(instance_id),
                        mode        = VALUES(mode),
                        state_json  = VALUES(state_json),
                        world_src   = COALESCE(VALUES(world_src), world_src)
                ");
                return $stmt->execute([
                    ':wid'  => $world->id,
                    ':name' => $world->name,
                    ':inst' => $world->instanceId,
                    ':mode' => $world->mode,
                    ':json' => $blob,
                    ':src'  => $worldSrc,
                ]);
            } catch (PDOException $e) {
                error_log("PersistenceManager::saveWorld DB error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $file = "{$this->storageDir}/world_{$world->id}.bin";
        return file_put_contents($file, $blob) !== false;
    }

    /**
     * Load the complete world object from MySQL (or file fallback).
     *
     * Returns the deserialized World on success, or null if not found.
     */
    public function loadWorld(string $worldId): ?World
    {
        $blob = null;

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("SELECT state_json FROM dimx_worlds WHERE world_id = :wid");
                $stmt->execute([':wid' => $worldId]);
                $row = $stmt->fetchColumn();
                if ($row !== false && $row !== null && $row !== '') {
                    $blob = $row;
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::loadWorld DB error: " . $e->getMessage());
            }
        }

        if ($blob === null) {
            $file = "{$this->storageDir}/world_{$worldId}.bin";
            if (file_exists($file)) {
                $blob = file_get_contents($file);
            }
        }

        if ($blob === null || $blob === '') {
            return null;
        }

        $world = @unserialize(base64_decode($blob));
        if (!$world instanceof World) {
            error_log("PersistenceManager::loadWorld — deserialization failed for world '{$worldId}'");
            return null;
        }

        return $world;
    }

    /**
     * Get the stored world_src for a world (the .dxw URL/path used to seed it).
     */
    public function getWorldSrc(string $worldId): ?string
    {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("SELECT world_src FROM dimx_worlds WHERE world_id = :wid");
                $stmt->execute([':wid' => $worldId]);
                $val = $stmt->fetchColumn();
                return ($val !== false && $val !== null) ? (string)$val : null;
            } catch (PDOException $e) {
                // Fallthrough
            }
        }
        return null;
    }

    /**
     * Reset / delete a world record from MySQL and file cache,
     * invalidating active player sessions and resetting player positions.
     */
    public function resetWorld(string $worldId, bool $purgePlayers = false): bool
    {
        $resetToken = (string)time() . '_' . bin2hex(random_bytes(4));
        $this->saveSetting($worldId, 'world_reset_token', $resetToken);

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("DELETE FROM dimx_worlds WHERE world_id = :wid");
                $stmt->execute([':wid' => $worldId]);
                $stmt = $this->pdo->prepare("DELETE FROM dimx_messages WHERE world_id = :wid");
                $stmt->execute([':wid' => $worldId]);

                if ($purgePlayers) {
                    $stmt = $this->pdo->prepare("DELETE FROM dimx_players WHERE world_id = :wid");
                    $stmt->execute([':wid' => $worldId]);
                    $stmtPrefs = $this->pdo->prepare("DELETE FROM dimx_player_prefs WHERE world_id = :wid");
                    $stmtPrefs->execute([':wid' => $worldId]);
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::resetWorld DB error: " . $e->getMessage());
            }
        }
        $file = "{$this->storageDir}/world_{$worldId}.bin";
        if (file_exists($file)) {
            @unlink($file);
        }
        $msgFile = "{$this->storageDir}/messages_{$worldId}.jsonl";
        if (file_exists($msgFile)) {
            @unlink($msgFile);
        }
        if ($purgePlayers) {
            $playerFiles = glob("{$this->storageDir}/player_{$worldId}_*.json") ?: [];
            foreach ($playerFiles as $pf) {
                @unlink($pf);
            }
            $prefFiles = glob("{$this->storageDir}/player_prefs_{$worldId}_*.json") ?: [];
            foreach ($prefFiles as $prf) {
                @unlink($prf);
            }
        }
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("DELETE FROM dimx_commands WHERE world_id = :wid");
                $stmt->execute([':wid' => $worldId]);
            } catch (PDOException $e) {}
        }
        $cmdFiles = glob("{$this->storageDir}/cmd_{$worldId}_*.txt") ?: [];
        foreach ($cmdFiles as $cf) {
            @unlink($cf);
        }
        return true;
    }

    // =========================================================================
    // Player persistence (score, location, properties, inventory)
    // =========================================================================

    /**
     * Strip ephemeral runtime properties (e.g. Display/Speak cycling cursors)
     * and empty/null values that should not be persisted in dimx_players.properties_json.
     *
     * @param array<string, mixed> $props
     * @return array<string, mixed>
     */
    private static function stripEphemeralProperties(array $props): array
    {
        return array_filter(
            $props,
            static function (mixed $val, int|string $key): bool {
                if ($val === null || $val === '') {
                    return false;
                }
                if (is_string($key) && (str_starts_with($key, '__act_disp_') || str_starts_with($key, '__act_speak_'))) {
                    return false;
                }
                return true;
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Recursively sanitize a property array for JSON serialization.
     * Drops non-serializable values (objects, resources, non-finite floats, or values exceeding max depth)
     * and records diagnostic details (including invalid UTF-8 byte sequences) so callers can log
     * abnormal json_encode conditions to debug.log while keeping the player's saved profile intact.
     *
     * @param array<int|string, mixed> $arr
     * @param array<int, string> $anomalies Out-parameter collecting diagnostic descriptions of abnormal entries
     * @return array<int|string, mixed>
     */
    private static function sanitizeArrayForJson(array $arr, array &$anomalies, string $prefix = '', int $depth = 0): array
    {
        if ($depth >= 32) {
            $anomalies[] = ($prefix !== '' ? $prefix : '<root>') . ' (max depth 32)';
            return [];
        }

        $clean = [];
        foreach ($arr as $key => $val) {
            $path = $prefix === '' ? (string)$key : "{$prefix}.{$key}";
            if ($val === null || is_bool($val) || is_int($val)) {
                $clean[$key] = $val;
            } elseif (is_string($val)) {
                if (preg_match('//u', $val) !== 1) {
                    $anomalies[] = "{$path} (invalid UTF-8, len=" . strlen($val) . ", hex=" . bin2hex(substr($val, 0, 32)) . ")";
                }
                $clean[$key] = $val;
            } elseif (is_float($val)) {
                if (is_finite($val)) {
                    $clean[$key] = $val;
                } else {
                    $floatLabel = is_nan($val) ? 'NAN' : ($val > 0 ? 'INF' : '-INF');
                    $anomalies[] = "{$path} (non-finite float: {$floatLabel})";
                }
            } elseif (is_array($val)) {
                $clean[$key] = self::sanitizeArrayForJson($val, $anomalies, $path, $depth + 1);
            } else {
                // Objects (e.g. live DimxObject references with circular $world/$container links)
                // and resources cannot be JSON-serialized safely.
                $typeDesc = get_debug_type($val);
                if ($val instanceof DimxObject) {
                    $typeDesc .= ": id={$val->id}, name=\"{$val->name}\"";
                }
                $anomalies[] = "{$path} ({$typeDesc})";
            }
        }
        return $clean;
    }

    /**
     * Save player profile (properties, inventory, score, location).
     */
    public function savePlayer(Player $player): bool
    {
        $worldId     = $player->world?->id ?? 'default';
        $containerId = $player->container?->id ?? '';
        $ctxInfo     = "player='{$player->name}' (engineId={$player->id}, numericId=" . ($player->numericId ?? 'null') . ", world={$worldId}, room={$containerId})";

        $itemIds = [];
        foreach ($player->contents as $item) {
            if ($item instanceof Item) {
                $restoreInfo = null;
                if ($player->world !== null && $player->world->getEvent('saveInfo') !== null) {
                    $evRes = $player->world->fireEvent('saveInfo', $item, $player, $player, ['exiting' => false], null);
                    if ($evRes !== null && $evRes !== false) {
                        $restoreInfo = (string)$evRes;
                    }
                }
                $itemAnomalies = [];
                $itemProps = self::sanitizeArrayForJson($item->getProperties(), $itemAnomalies);
                if (!empty($itemAnomalies)) {
                    $err = "ERROR: abnormal json_encode failure (item '{$item->id}' prevented by sanitization) in PersistenceManager::savePlayer for {$ctxInfo}: " . implode('; ', $itemAnomalies);
                    error_log($err);
                    $player->world?->log($err);
                }
                $itemIds[] = [
                    'id'          => $item->id,
                    'type'        => $item->type,
                    'name'        => $item->name,
                    'volume'      => $item->volume,
                    'properties'  => $itemProps,
                    'restoreinfo' => $restoreInfo,
                ];
            }
        }

        $propAnomalies  = [];
        $props          = self::sanitizeArrayForJson(
            self::stripEphemeralProperties($player->getProperties()),
            $propAnomalies
        );
        $propKeysStr    = implode(',', array_map('strval', array_keys($props)));
        if (!empty($propAnomalies)) {
            $err = "ERROR: abnormal json_encode failure (properties prevented by sanitization) in PersistenceManager::savePlayer for {$ctxInfo}: " . implode('; ', $propAnomalies) . "; propKeys=[{$propKeysStr}]";
            error_log($err);
            $player->world?->log($err);
        }
        $customImg      = $player->images['N'] ?? null;
        $skinPicSrc     = $player->skin?->picPlayer?->src;
        if ($customImg instanceof Image && $customImg->src !== '' && $customImg->src !== $skinPicSrc) {
            $props['__image'] = [
                'src'    => $customImg->src,
                'width'  => $customImg->width,
                'height' => $customImg->height,
            ];
        } else {
            unset($props['__image']);
        }
        $jsonFlags      = JSON_INVALID_UTF8_SUBSTITUTE;
        $propertiesJson = json_encode($props, $jsonFlags);
        if ($propertiesJson === false) {
            $err = "ERROR: abnormal json_encode failure (properties) in PersistenceManager::savePlayer for {$ctxInfo}: json_error=" . json_last_error() . ' (' . json_last_error_msg() . "); propKeys=[{$propKeysStr}]";
            error_log($err);
            $player->world?->log($err);
            return false;
        }
        $itemsJson      = json_encode($itemIds, $jsonFlags);
        if ($itemsJson === false) {
            $err = "ERROR: abnormal json_encode failure (items) in PersistenceManager::savePlayer for {$ctxInfo}: json_error=" . json_last_error() . ' (' . json_last_error_msg() . "); itemCount=" . count($itemIds);
            error_log($err);
            $player->world?->log($err);
            return false;
        }
        // Console lines and chat messages are ephemeral and not saved with player profile
        $consoleJson    = '[]';
        $isBotVal       = !empty($player->isBot) ? 1 : 0;

        if ($this->isConnected()) {
            try {
                // If numericId is set, update account record by primary key
                if ($player->numericId !== null && (int)$player->numericId > 0) {
                    $stmt = $this->pdo->prepare("
                        UPDATE dimx_players SET
                            player_id       = :pid,
                            name            = :name,
                            is_bot          = :bot,
                            score           = :score,
                            container_id    = :cid,
                            properties_json = :props,
                            items_json      = :items,
                            console_json    = :console
                        WHERE id = :id
                    ");
                    return $stmt->execute([
                        ':pid'     => $player->name,
                        ':name'    => $player->name,
                        ':bot'     => $isBotVal,
                        ':score'   => $player->score,
                        ':cid'     => $containerId,
                        ':props'   => $propertiesJson,
                        ':items'   => $itemsJson,
                        ':console' => $consoleJson,
                        ':id'      => (int)$player->numericId,
                    ]);
                }

                // Otherwise insert or update by unique (world_id, name)
                $stmt = $this->pdo->prepare("
                    INSERT INTO dimx_players
                        (world_id, name, player_id, password, is_bot, score, container_id, properties_json, items_json, console_json)
                    VALUES
                        (:wid, :name, :pid, :pass, :bot, :score, :cid, :props, :items, :console)
                    ON DUPLICATE KEY UPDATE
                        player_id       = VALUES(player_id),
                        name            = VALUES(name),
                        password        = CASE WHEN VALUES(password) != '' THEN VALUES(password) ELSE password END,
                        is_bot          = VALUES(is_bot),
                        score           = VALUES(score),
                        container_id    = VALUES(container_id),
                        properties_json = VALUES(properties_json),
                        items_json      = VALUES(items_json),
                        console_json    = VALUES(console_json)
                ");
                $ok = $stmt->execute([
                    ':wid'     => $worldId,
                    ':name'    => $player->name,
                    ':pid'     => $player->name,
                    ':pass'    => $player->password,
                    ':bot'     => $isBotVal,
                    ':score'   => $player->score,
                    ':cid'     => $containerId,
                    ':props'   => $propertiesJson,
                    ':items'   => $itemsJson,
                    ':console' => $consoleJson,
                ]);

                if ($player->numericId === null) {
                    $idStmt = $this->pdo->prepare("SELECT id FROM dimx_players WHERE world_id = :wid AND LOWER(name) = :name LIMIT 1");
                    $idStmt->execute([':wid' => $worldId, ':name' => strtolower($player->name)]);
                    $idVal = $idStmt->fetchColumn();
                    if ($idVal !== false) {
                        $player->numericId = (int)$idVal;
                    }
                }

                return $ok;
            } catch (PDOException $e) {
                error_log("PersistenceManager::savePlayer DB error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $file = "{$this->storageDir}/player_{$worldId}_{$player->name}.json";
        $existing = file_exists($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
        if ($player->numericId === null) {
            $player->numericId = $existing['numeric_id'] ?? time();
        }
        $data = [
            'numeric_id'  => $player->numericId,
            'player_id'   => $player->id,
            'world_id'    => $worldId,
            'name'        => $player->name,
            'password'    => !empty($player->password) ? $player->password : ($existing['password'] ?? ''),
            'is_bot'      => !empty($player->isBot),
            'score'       => $player->score,
            'container_id'=> $containerId,
            'properties'  => $props,
            'items'       => $itemIds,
            'console'     => [],
            'created_at'  => $existing['created_at'] ?? ($existing['updated_at'] ?? date('Y-m-d H:i:s')),
            'updated_at'  => date('Y-m-d H:i:s'),
        ];
        $fileJson = json_encode($data, JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($fileJson === false) {
            $err = "ERROR: abnormal json_encode failure (file) in PersistenceManager::savePlayer for {$ctxInfo}: json_error=" . json_last_error() . ' (' . json_last_error_msg() . "); propKeys=[{$propKeysStr}]";
            error_log($err);
            $player->world?->log($err);
            return false;
        }
        return file_put_contents($file, $fileJson) !== false;
    }

    /**
     * Restore saved player profile (score, location, properties, inventory) from DB/file
     * into an in-memory Player object.
     */
    public function loadPlayerProfile(World $world, Player $player, bool $restoreInventory = true): bool
    {
        $data = null;

        if ($this->isConnected()) {
            try {
                if ($player->numericId !== null && (int)$player->numericId > 0) {
                    $stmt = $this->pdo->prepare("SELECT * FROM dimx_players WHERE id = :id LIMIT 1");
                    $stmt->execute([':id' => (int)$player->numericId]);
                    $row = $stmt->fetch();
                } else {
                    $stmt = $this->pdo->prepare("SELECT * FROM dimx_players WHERE world_id = :wid AND LOWER(name) = :name LIMIT 1");
                    $stmt->execute([':wid' => $world->id, ':name' => strtolower($player->name)]);
                    $row = $stmt->fetch();
                }
                if ($row) {
                    $data = [
                        'numeric_id'   => (int)$row['id'],
                        'is_bot'       => !empty($row['is_bot']),
                        'name'         => $row['name'],
                        'score'        => (int)$row['score'],
                        'container_id' => $row['container_id'],
                        'properties'   => json_decode($row['properties_json'] ?: '{}', true) ?: [],
                        'items'        => json_decode($row['items_json']       ?: '[]', true) ?: [],
                        'console'      => json_decode($row['console_json']     ?: '[]', true) ?: [],
                    ];
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::loadPlayerProfile DB error: " . $e->getMessage());
            }
        }

        if ($data === null) {
            $file = "{$this->storageDir}/player_{$world->id}_{$player->name}.json";
            if (!file_exists($file)) {
                $file = "{$this->storageDir}/player_{$world->id}_{$player->id}.json";
            }
            if (file_exists($file)) {
                $data = json_decode((string)file_get_contents($file), true);
            }
        }

        if ($data === null) {
            return false;
        }

        if ($player->numericId === null && isset($data['numeric_id'])) {
            $player->numericId = (int)$data['numeric_id'];
        }
        if (!empty($data['is_bot'])) {
            $player->isBot = true;
        }
        $player->score = $data['score'] ?? 0;
        if (!empty($data['properties'])) {
            $props = self::stripEphemeralProperties($data['properties']);
            if (isset($props['__image']) && is_array($props['__image']) && !empty($props['__image']['src'])) {
                $player->images['N'] = new Image(
                    (string)$props['__image']['src'],
                    (int)($props['__image']['width'] ?? 0),
                    (int)($props['__image']['height'] ?? 0)
                );
                unset($props['__image']);
            }
            $player->setAttrList($props);
        }

        if ($restoreInventory) {
            $targetRoom = !empty($data['container_id']) ? $world->getRoom($data['container_id']) : null;
            if ($targetRoom instanceof Room) {
                $player->move($targetRoom);
            }

            // Console and chat messages are ephemeral: ensure clean queues upon profile restore
            $player->clientConsole = [];
            $player->messagesQueue = [];

            // Auto-restore items
            $this->restorePlayerItems($world, $player, $data['items'] ?? []);
        }

        return true;
    }

    /**
     * Restore a player's saved inventory items following DimensioneX Player.java:restoreContents()
     * and World.java:recordLogin().
     * When an item is reconstructed by the world's SmallBasic `restore` script, its `restoreinfo`
     * is cleared and written back to persistence so it cannot be re-minted on subsequent logins
     * without saving.
     *
     * @param array<int, array<string, mixed>> $items
     */
    private function restorePlayerItems(World $world, Player $player, array $items): void
    {
        if (empty($items)) {
            return;
        }

        $prevListening = $player->listening;
        $player->listening = false; // Ignore messages resulting from failed restore attempts

        $updatedItems = [];
        $itemsModified = false;

        foreach ($items as $itemData) {
            $updatedEntry = $itemData;
            $oid = (string)($itemData['id'] ?? '');
            $otype = (string)($itemData['type'] ?? '');
            $restoreInfo = $itemData['restoreinfo'] ?? null;

            $done = false;
            $item = $oid !== '' ? $world->getItem($oid) : null;
            if ($item instanceof Item && ($otype === '' || strcasecmp($item->type, $otype) === 0)) {
                $done = $item->restoreTo($player, $world);
            }

            if (!$done) {
                $world->log("{$oid} doesn't exist anymore");
                if ($otype !== '') {
                    $restoreResult = false;
                    $restoreEvent = $world->getEvent('restore');
                    if ($restoreEvent !== null) {
                        $player->listening = true;
                        $restoreResult = $restoreEvent->fire(
                            $world,
                            null,
                            '',
                            [
                                'type'        => $otype,
                                'restoreinfo' => $restoreInfo,
                                'player'      => $player,
                            ],
                            false,
                            $world
                        );
                        $player->listening = false;
                    }

                    $isRestoredByScript = ($restoreResult !== null && $restoreResult !== false && $restoreResult !== 0 && $restoreResult !== '0' && $restoreResult !== '');
                    if ($isRestoredByScript) {
                        // Item was reconstructed by the world's `restore` script: clear restoreinfo
                        // so subsequent logins without saving cannot duplicate it (Player.java:338).
                        if (array_key_exists('restoreinfo', $updatedEntry) && $updatedEntry['restoreinfo'] !== null) {
                            $updatedEntry['restoreinfo'] = null;
                            $itemsModified = true;
                        }
                    } elseif ($world->disableAutoRestore) {
                        $world->log("AutoRestore is disabled");
                    } else {
                        $triedIds = [];
                        // Search world for same exact type (reverse order, matching Player.java:351-365)
                        foreach (array_reverse($world->items, true) as $candidate) {
                            if ($candidate instanceof Item && strcasecmp($candidate->type, $otype) === 0) {
                                $triedIds[$candidate->id] = true;
                                if ($candidate->restoreTo($player, $world)) {
                                    $done = true;
                                    break;
                                }
                            }
                        }

                        // Fallback: search world by main type prefix (matching Player.java:366-381)
                        $dotPos = strpos($otype, '.');
                        if (!$done && $dotPos !== false && $dotPos > 0) {
                            $mainType = substr($otype, 0, $dotPos);
                            foreach (array_reverse($world->items, true) as $candidate) {
                                if ($candidate instanceof Item && !isset($triedIds[$candidate->id]) && $candidate->matchesType($mainType)) {
                                    if ($candidate->restoreTo($player, $world)) {
                                        $done = true;
                                        break;
                                    }
                                }
                            }
                        }
                    }
                }
            }

            $updatedItems[] = $updatedEntry;
        }

        $player->listening = $prevListening;

        if ($itemsModified) {
            $this->updatePlayerItems($world->id, $player, $updatedItems);
        }
    }

    /**
     * Persist updated saved items list for a player after login restoration
     * (matches DimensioneX World.java:recordLogin saving post-restore items list).
     *
     * @param array<int, array<string, mixed>> $items
     */
    private function updatePlayerItems(string $worldId, Player $player, array $items): bool
    {
        $itemsJson = json_encode($items);

        if ($this->isConnected()) {
            try {
                if ($player->numericId !== null && (int)$player->numericId > 0) {
                    $stmt = $this->pdo->prepare("UPDATE dimx_players SET items_json = :items WHERE id = :id");
                    return $stmt->execute([
                        ':items' => $itemsJson,
                        ':id'    => (int)$player->numericId,
                    ]);
                }

                $stmt = $this->pdo->prepare("UPDATE dimx_players SET items_json = :items WHERE world_id = :wid AND LOWER(name) = :name");
                return $stmt->execute([
                    ':items' => $itemsJson,
                    ':wid'   => $worldId,
                    ':name'  => strtolower($player->name),
                ]);
            } catch (PDOException $e) {
                error_log("PersistenceManager::updatePlayerItems DB error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $file = "{$this->storageDir}/player_{$worldId}_{$player->name}.json";
        if (!file_exists($file)) {
            $file = "{$this->storageDir}/player_{$worldId}_{$player->id}.json";
        }
        if (file_exists($file)) {
            $existing = json_decode((string)file_get_contents($file), true);
            if (is_array($existing)) {
                $existing['items'] = $items;
                return file_put_contents($file, json_encode($existing, JSON_PRETTY_PRINT)) !== false;
            }
        }

        return false;
    }

    /**
     * Load player profile from DB or JSON file and restore into world.
     */
    public function loadPlayer(World $world, string $playerId, string $password = ''): ?Player
    {
        $data = null;

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT * FROM dimx_players WHERE world_id = :wid AND player_id = :pid
                ");
                $stmt->execute([':wid' => $world->id, ':pid' => $playerId]);
                $row = $stmt->fetch();
                if ($row) {
                    $data = [
                        'numeric_id'   => isset($row['id']) ? (int)$row['id'] : null,
                        'is_bot'       => !empty($row['is_bot']),
                        'player_id'    => $row['player_id'],
                        'name'         => $row['name'],
                        'password'     => $row['password'],
                        'score'        => (int)$row['score'],
                        'container_id' => $row['container_id'],
                        'properties'   => json_decode($row['properties_json'] ?: '{}', true) ?: [],
                        'items'        => json_decode($row['items_json']       ?: '[]', true) ?: [],
                        'console'      => json_decode($row['console_json']     ?: '[]', true) ?: [],
                    ];
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::loadPlayer DB error: " . $e->getMessage());
            }
        }

        if ($data === null) {
            $file = "{$this->storageDir}/player_{$world->id}_{$playerId}.json";
            if (file_exists($file)) {
                $data = json_decode((string)file_get_contents($file), true);
            }
        }

        if ($data === null) {
            return null;
        }

        // Validate password if supplied
        if (!empty($data['password']) && !empty($password)) {
            $storedHash = (string)$data['password'];
            if (!password_verify($password, $storedHash) && $storedHash !== $password) {
                return null;
            }
        }

        $player = $world->getPlayer($playerId) ?? new Player($world, $data['name'], $playerId);
        $player->numericId = $data['numeric_id'] ?? null;
        $player->isBot     = !empty($data['is_bot']);
        $player->password  = $data['password'] ?? '';
        $player->score     = $data['score'] ?? 0;
        if (!empty($data['properties'])) {
            $player->setAttrList(self::stripEphemeralProperties($data['properties']));
        }

        $targetRoom = $world->getRoom($data['container_id'] ?? '') ?? reset($world->rooms);
        if ($targetRoom instanceof Room) {
            $player->move($targetRoom);
        }

        $world->addPlayer($player);

        // Console and chat messages are ephemeral: ensure clean queues upon player restore
        $player->clientConsole = [];
        $player->messagesQueue = [];

        // Auto-restore items
        $this->restorePlayerItems($world, $player, $data['items'] ?? []);

        return $player;
    }

    /**
     * Authenticate player credentials or register a new player account if nonexistent.
     * Passwords are encrypted using bcrypt (password_hash).
     *
     * @param string $worldId
     * @param string $playerName
     * @param string $password
     * @param bool $isBot
     * @return array{
     *   success: bool,
     *   created?: bool,
     *   numeric_id?: int,
     *   player_id?: string,
     *   name?: string,
     *   is_bot?: bool,
     *   error?: string,
     *   code?: string
     * }
     */
    public function authenticateOrCreatePlayer(
        string $worldId,
        string $playerName,
        string $password,
        bool $isBot = false
    ): array {
        $playerName = trim($playerName);
        if ($playerName === '') {
            return ['success' => false, 'error' => I18n::t('Player nickname cannot be empty.'), 'code' => 'empty_username'];
        }

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT id, player_id, name, password, is_bot
                    FROM dimx_players
                    WHERE world_id = :wid AND (player_id = :pid OR LOWER(name) = :pname)
                    LIMIT 1
                ");
                $stmt->execute([
                    ':wid'   => $worldId,
                    ':pid'   => $playerName,
                    ':pname' => strtolower($playerName),
                ]);
                $row = $stmt->fetch();

                if ($row) {
                    $hash = (string)$row['password'];
                    $valid = false;
                    if ($hash === '' && $password !== '') {
                        // Unset password account being initialized
                        $valid = true;
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $upStmt = $this->pdo->prepare("UPDATE dimx_players SET password = :p WHERE id = :id");
                        $upStmt->execute([':p' => $newHash, ':id' => $row['id']]);
                    } elseif ($hash === '' && $password === '') {
                        $valid = true;
                    } elseif ($hash !== '' && password_verify($password, $hash)) {
                        $valid = true;
                    } elseif ($hash === $password) {
                        // Legacy unhashed entry — upgrade to password_hash
                        $valid = true;
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $upStmt = $this->pdo->prepare("UPDATE dimx_players SET password = :p WHERE id = :id");
                        $upStmt->execute([':p' => $newHash, ':id' => $row['id']]);
                    }

                    if (!$valid) {
                        return [
                            'success' => false,
                            'error'   => I18n::t('Incorrect password for player "%s".', $playerName),
                            'code'    => 'invalid_password',
                        ];
                    }

                    return [
                        'success'    => true,
                        'created'    => false,
                        'numeric_id' => (int)$row['id'],
                        'player_id'  => (string)$row['player_id'],
                        'name'       => (string)$row['name'],
                        'is_bot'     => !empty($row['is_bot']),
                    ];
                }

                // Account does not exist — create account automatically
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $this->pdo->prepare("
                    INSERT INTO dimx_players
                        (player_id, world_id, name, password, is_bot, score, container_id, properties_json, items_json, console_json)
                    VALUES
                        (:pid, :wid, :name, :pass, :bot, 0, '', '{}', '[]', '[]')
                ");
                $ins->execute([
                    ':pid'  => $playerName,
                    ':wid'  => $worldId,
                    ':name' => $playerName,
                    ':pass' => $hash,
                    ':bot'  => $isBot ? 1 : 0,
                ]);
                $numericId = (int)$this->pdo->lastInsertId();

                return [
                    'success'    => true,
                    'created'    => true,
                    'numeric_id' => $numericId,
                    'player_id'  => $playerName,
                    'name'       => $playerName,
                    'is_bot'     => $isBot,
                ];
            } catch (PDOException $e) {
                error_log("PersistenceManager::authenticateOrCreatePlayer DB error: " . $e->getMessage());
                return ['success' => false, 'error' => 'Database error: ' . $e->getMessage(), 'code' => 'db_error'];
            }
        }

        // File-based fallback
        $file = "{$this->storageDir}/player_{$worldId}_{$playerName}.json";
        if (file_exists($file)) {
            $data = json_decode((string)file_get_contents($file), true) ?: [];
            $hash = (string)($data['password'] ?? '');
            $valid = false;
            if ($hash === '' && $password !== '') {
                $valid = true;
                $data['password'] = password_hash($password, PASSWORD_DEFAULT);
                file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
            } elseif ($hash === '' && $password === '') {
                $valid = true;
            } elseif ($hash !== '' && (password_verify($password, $hash) || $hash === $password)) {
                $valid = true;
            }
            if (!$valid) {
                return [
                    'success' => false,
                    'error'   => I18n::t('Incorrect password for player "%s".', $playerName),
                    'code'    => 'invalid_password',
                ];
            }
            return [
                'success'    => true,
                'created'    => false,
                'numeric_id' => (int)($data['numeric_id'] ?? 1),
                'player_id'  => $playerName,
                'name'       => (string)($data['name'] ?? $playerName),
                'is_bot'     => !empty($data['is_bot']),
            ];
        }

        // Create new account in file fallback
        $hash   = password_hash($password, PASSWORD_DEFAULT);
        $idFile = "{$this->storageDir}/last_player_id.txt";
        $nextId = file_exists($idFile) ? ((int)file_get_contents($idFile) + 1) : 1;
        file_put_contents($idFile, (string)$nextId);

        $data = [
            'numeric_id'  => $nextId,
            'player_id'   => $playerName,
            'world_id'    => $worldId,
            'name'        => $playerName,
            'password'    => $hash,
            'is_bot'      => $isBot,
            'score'       => 0,
            'container_id'=> '',
            'properties'  => [],
            'items'       => [],
            'console'     => [],
            'created_at'  => date('Y-m-d H:i:s'),
        ];
        file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));

        return [
            'success'    => true,
            'created'    => true,
            'numeric_id' => $nextId,
            'player_id'  => $playerName,
            'name'       => $playerName,
            'is_bot'     => $isBot,
        ];
    }

    /**
     * Verify a player's current password against stored persistence (MySQL or file fallback).
     *
     * @return array{success: bool, error?: string, code?: string, numeric_id?: int}
     */
    public function verifyPlayerPassword(
        string $worldId,
        string $playerName,
        string $currentPassword,
        ?int $numericId = null
    ): array {
        $playerName = trim($playerName);
        if ($playerName === '') {
            return ['success' => false, 'error' => I18n::t('Player nickname cannot be empty.'), 'code' => 'empty_username'];
        }

        if ($this->isConnected()) {
            try {
                $row = null;
                if ($numericId !== null && $numericId > 0) {
                    $stmt = $this->pdo->prepare("SELECT id, name, password FROM dimx_players WHERE id = :id LIMIT 1");
                    $stmt->execute([':id' => $numericId]);
                    $row = $stmt->fetch() ?: null;
                }
                if (!$row) {
                    $stmt = $this->pdo->prepare("
                        SELECT id, name, password
                        FROM dimx_players
                        WHERE world_id = :wid AND (player_id = :pid OR LOWER(name) = :pname)
                        LIMIT 1
                    ");
                    $stmt->execute([
                        ':wid'   => $worldId,
                        ':pid'   => $playerName,
                        ':pname' => strtolower($playerName),
                    ]);
                    $row = $stmt->fetch() ?: null;
                }

                if (!$row) {
                    return [
                        'success' => false,
                        'error'   => I18n::t('Player account not found.'),
                        'code'    => 'not_found',
                    ];
                }

                $hash = (string)$row['password'];
                $valid = ($hash === '')
                    ? ($currentPassword === '')
                    : (password_verify($currentPassword, $hash) || $hash === $currentPassword);

                if (!$valid) {
                    return [
                        'success' => false,
                        'error'   => I18n::t('Current password is incorrect.'),
                        'code'    => 'invalid_password',
                    ];
                }

                return [
                    'success'    => true,
                    'numeric_id' => (int)$row['id'],
                ];
            } catch (PDOException $e) {
                error_log("PersistenceManager::verifyPlayerPassword DB error: " . $e->getMessage());
                return ['success' => false, 'error' => 'Database error: ' . $e->getMessage(), 'code' => 'db_error'];
            }
        }

        // File-based fallback
        $file = "{$this->storageDir}/player_{$worldId}_{$playerName}.json";
        if (!file_exists($file)) {
            foreach (glob("{$this->storageDir}/player_{$worldId}_*.json") ?: [] as $cand) {
                $candData = json_decode((string)file_get_contents($cand), true);
                if (is_array($candData) && strcasecmp((string)($candData['name'] ?? ''), $playerName) === 0) {
                    $file = $cand;
                    break;
                }
            }
        }
        if (!file_exists($file)) {
            return [
                'success' => false,
                'error'   => I18n::t('Player account not found.'),
                'code'    => 'not_found',
            ];
        }

        $data = json_decode((string)file_get_contents($file), true) ?: [];
        $hash = (string)($data['password'] ?? '');
        $valid = ($hash === '')
            ? ($currentPassword === '')
            : (password_verify($currentPassword, $hash) || $hash === $currentPassword);

        if (!$valid) {
            return [
                'success' => false,
                'error'   => I18n::t('Current password is incorrect.'),
                'code'    => 'invalid_password',
            ];
        }

        return [
            'success'    => true,
            'numeric_id' => (int)($data['numeric_id'] ?? 1),
        ];
    }

    /**
     * Permanently delete a player's engine persistence records (account profile in dimx_players /
     * player_*.json, notification preferences in dimx_player_prefs / player_prefs_*.json, and
     * queued UI commands in dimx_commands / cmd_*.txt).
     */
    public function deletePlayerAccount(
        string $worldId,
        string $playerName,
        ?int $numericId = null,
        ?string $enginePlayerId = null
    ): bool {
        $playerName = trim($playerName);
        if ($playerName === '') {
            return false;
        }

        $resolvedId = ($numericId !== null && $numericId > 0)
            ? $numericId
            : $this->resolvePlayerAccountId($worldId, $playerName, null);

        $dbOk = true;
        if ($this->isConnected()) {
            try {
                if ($resolvedId !== null && $resolvedId > 0) {
                    $mailStmt = $this->pdo->prepare("DELETE FROM dimx_mail_queue WHERE user_id = :id");
                    $mailStmt->execute([':id' => $resolvedId]);
                    $prefStmt = $this->pdo->prepare("DELETE FROM dimx_player_prefs WHERE player_id = :id");
                    $prefStmt->execute([':id' => $resolvedId]);
                    $stmt = $this->pdo->prepare("DELETE FROM dimx_players WHERE id = :id");
                    $stmt->execute([':id' => $resolvedId]);
                }
                $stmt2 = $this->pdo->prepare("
                    DELETE FROM dimx_players
                    WHERE world_id = :wid AND (player_id = :pid OR LOWER(name) = :pname)
                ");
                $stmt2->execute([
                    ':wid'   => $worldId,
                    ':pid'   => $playerName,
                    ':pname' => strtolower($playerName),
                ]);

                $cmdStmt = $this->pdo->prepare("
                    DELETE FROM dimx_commands
                    WHERE world_id = :wid AND LOWER(player_name) = :pname
                ");
                $cmdStmt->execute([
                    ':wid'   => $worldId,
                    ':pname' => strtolower($playerName),
                ]);
            } catch (PDOException $e) {
                error_log("PersistenceManager::deletePlayerAccount DB error: " . $e->getMessage());
                $dbOk = false;
            }
        }

        // Remove any file-based player profile, notification prefs, and queued command files
        if ($resolvedId !== null && $resolvedId > 0) {
            $prefFile = "{$this->storageDir}/player_prefs_{$worldId}_{$resolvedId}.json";
            if (file_exists($prefFile)) {
                @unlink($prefFile);
            }
        }
        $directFiles = [
            "{$this->storageDir}/player_{$worldId}_{$playerName}.json",
        ];
        if ($enginePlayerId !== null && $enginePlayerId !== '') {
            $directFiles[] = "{$this->storageDir}/player_{$worldId}_{$enginePlayerId}.json";
        }
        foreach ($directFiles as $df) {
            if (file_exists($df)) {
                @unlink($df);
            }
        }
        foreach (glob("{$this->storageDir}/player_{$worldId}_*.json") ?: [] as $cand) {
            $candData = json_decode((string)@file_get_contents($cand), true);
            if (!is_array($candData)) {
                continue;
            }
            $nameMatch = strcasecmp((string)($candData['name'] ?? ''), $playerName) === 0;
            $idMatch   = ($resolvedId !== null && $resolvedId > 0 && (int)($candData['numeric_id'] ?? 0) === $resolvedId);
            if ($nameMatch || $idMatch) {
                $candId = (int)($candData['numeric_id'] ?? 0);
                if ($candId > 0) {
                    $candPref = "{$this->storageDir}/player_prefs_{$worldId}_{$candId}.json";
                    if (file_exists($candPref)) {
                        @unlink($candPref);
                    }
                }
                @unlink($cand);
            }
        }

        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $playerName);
        $cmdFile  = "{$this->storageDir}/cmd_{$worldId}_{$safeName}.txt";
        if (file_exists($cmdFile)) {
            @unlink($cmdFile);
        }

        return $dbOk;
    }

    /**
     * Resolve a player's permanent numeric account ID (`dimx_players.id` / file `numeric_id`).
     */
    public function resolvePlayerAccountId(
        string $worldId,
        string $playerName,
        ?int $numericId = null
    ): ?int {
        if ($numericId !== null && $numericId > 0) {
            return $numericId;
        }
        $playerName = trim($playerName);
        if ($playerName === '') {
            return null;
        }

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT id
                    FROM dimx_players
                    WHERE world_id = :wid AND (player_id = :pid OR LOWER(name) = :pname)
                    LIMIT 1
                ");
                $stmt->execute([
                    ':wid'   => $worldId,
                    ':pid'   => $playerName,
                    ':pname' => strtolower($playerName),
                ]);
                $val = $stmt->fetchColumn();
                if ($val !== false && (int)$val > 0) {
                    return (int)$val;
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::resolvePlayerAccountId DB error: " . $e->getMessage());
            }
            return null;
        }

        $file = "{$this->storageDir}/player_{$worldId}_{$playerName}.json";
        if (!file_exists($file)) {
            foreach (glob("{$this->storageDir}/player_{$worldId}_*.json") ?: [] as $cand) {
                $candData = json_decode((string)@file_get_contents($cand), true);
                if (is_array($candData) && strcasecmp((string)($candData['name'] ?? ''), $playerName) === 0) {
                    $file = $cand;
                    break;
                }
            }
        }
        if (file_exists($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data) && !empty($data['numeric_id'])) {
                return (int)$data['numeric_id'];
            }
        }
        return null;
    }

    /**
     * Load a player's engine notification settings (email, preferences, last_read_at)
     * from the dedicated `dimx_player_prefs` table (or separate `player_prefs_<world>_<id>.json` file)
     * linked to `dimx_players.id`.
     *
     * @return array{player_id: int, world_id: string, email: string, email_verified_at: ?string, prefs: array<string, mixed>, last_read_at: ?string}
     */
    public function getPlayerPrefs(
        string $worldId,
        string $playerName,
        ?int $numericId = null
    ): array {
        $defaults = [
            'player_id'         => 0,
            'world_id'          => $worldId,
            'email'             => '',
            'email_verified_at' => null,
            'prefs'             => [],
            'last_read_at'      => null,
        ];

        $accountId = $this->resolvePlayerAccountId($worldId, $playerName, $numericId);
        if ($accountId === null || $accountId <= 0) {
            return $defaults;
        }
        $defaults['player_id'] = $accountId;

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT player_id, world_id, email, email_verified_at, prefs_json, last_read_at
                    FROM dimx_player_prefs
                    WHERE player_id = :pid
                    LIMIT 1
                ");
                $stmt->execute([':pid' => $accountId]);
                $row = $stmt->fetch();
                if ($row) {
                    $decodedPrefs = !empty($row['prefs_json']) ? json_decode((string)$row['prefs_json'], true) : [];
                    return [
                        'player_id'         => (int)$row['player_id'],
                        'world_id'          => (string)($row['world_id'] ?: $worldId),
                        'email'             => (string)($row['email'] ?? ''),
                        'email_verified_at' => isset($row['email_verified_at']) && $row['email_verified_at'] !== '' ? (string)$row['email_verified_at'] : null,
                        'prefs'             => is_array($decodedPrefs) ? $decodedPrefs : [],
                        'last_read_at'      => isset($row['last_read_at']) && $row['last_read_at'] !== '' ? (string)$row['last_read_at'] : null,
                    ];
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::getPlayerPrefs DB error: " . $e->getMessage());
            }
            return $defaults;
        }

        // File-based fallback: dedicated per-account prefs file linked by numeric account ID
        $prefFile = "{$this->storageDir}/player_prefs_{$worldId}_{$accountId}.json";
        if (file_exists($prefFile)) {
            $data = json_decode((string)@file_get_contents($prefFile), true);
            if (is_array($data)) {
                return [
                    'player_id'         => $accountId,
                    'world_id'          => (string)($data['world_id'] ?? $worldId),
                    'email'             => (string)($data['email'] ?? ''),
                    'email_verified_at' => isset($data['email_verified_at']) && $data['email_verified_at'] !== '' ? (string)$data['email_verified_at'] : null,
                    'prefs'             => is_array($data['prefs'] ?? null) ? $data['prefs'] : [],
                    'last_read_at'      => isset($data['last_read_at']) && $data['last_read_at'] !== '' ? (string)$data['last_read_at'] : null,
                ];
            }
        }

        return $defaults;
    }

    /**
     * Save or update a player's engine notification settings (email, email_verified_at, preferences, last_read_at)
     * in `dimx_player_prefs` (or `player_prefs_<world>_<id>.json`), linked to `dimx_players.id`.
     *
     * @param array<string, mixed> $settings Keys: 'email' (string), 'email_verified_at' (?string), 'prefs' (array), 'last_read_at' (?string)
     * @return array{success: bool, player_id?: int, error?: string, code?: string}
     */
    public function savePlayerPrefs(
        string $worldId,
        string $playerName,
        array $settings,
        ?int $numericId = null
    ): array {
        $accountId = $this->resolvePlayerAccountId($worldId, $playerName, $numericId);
        if ($accountId === null || $accountId <= 0) {
            return [
                'success' => false,
                'error'   => I18n::t('Player account not found.'),
                'code'    => 'not_found',
            ];
        }

        $current = $this->getPlayerPrefs($worldId, $playerName, $accountId);
        $email = array_key_exists('email', $settings)
            ? trim((string)$settings['email'])
            : $current['email'];
        $emailVerifiedAt = array_key_exists('email_verified_at', $settings)
            ? ($settings['email_verified_at'] !== null && $settings['email_verified_at'] !== '' ? (string)$settings['email_verified_at'] : null)
            : $current['email_verified_at'];
        $prefs = array_key_exists('prefs', $settings) && is_array($settings['prefs'])
            ? array_merge($current['prefs'], $settings['prefs'])
            : $current['prefs'];
        $lastReadAt = array_key_exists('last_read_at', $settings)
            ? ($settings['last_read_at'] !== null && $settings['last_read_at'] !== '' ? (string)$settings['last_read_at'] : null)
            : $current['last_read_at'];

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO dimx_player_prefs
                        (player_id, world_id, email, email_verified_at, prefs_json, last_read_at)
                    VALUES
                        (:pid, :wid, :email, :everified, :prefs, :lread)
                    ON DUPLICATE KEY UPDATE
                        world_id          = VALUES(world_id),
                        email             = VALUES(email),
                        email_verified_at = VALUES(email_verified_at),
                        prefs_json        = VALUES(prefs_json),
                        last_read_at      = VALUES(last_read_at)
                ");
                $stmt->execute([
                    ':pid'       => $accountId,
                    ':wid'       => $worldId,
                    ':email'     => $email,
                    ':everified' => $emailVerifiedAt,
                    ':prefs'     => !empty($prefs) ? json_encode($prefs, JSON_UNESCAPED_UNICODE) : null,
                    ':lread'     => $lastReadAt,
                ]);
                return [
                    'success'   => true,
                    'player_id' => $accountId,
                ];
            } catch (PDOException $e) {
                error_log("PersistenceManager::savePlayerPrefs DB error: " . $e->getMessage());
                return ['success' => false, 'error' => 'Database error: ' . $e->getMessage(), 'code' => 'db_error'];
            }
        }

        // File-based fallback: dedicated per-account prefs file linked by numeric account ID
        $prefFile = "{$this->storageDir}/player_prefs_{$worldId}_{$accountId}.json";
        $payload = [
            'player_id'         => $accountId,
            'world_id'          => $worldId,
            'email'             => $email,
            'email_verified_at' => $emailVerifiedAt,
            'prefs'             => $prefs,
            'last_read_at'      => $lastReadAt,
            'updated_at'        => date('Y-m-d H:i:s'),
        ];
        if (file_put_contents($prefFile, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
            return ['success' => false, 'error' => 'Failed writing profile settings.', 'code' => 'io_error'];
        }

        return [
            'success'   => true,
            'player_id' => $accountId,
        ];
    }

    /**
     * Verify a player's current password and update it to a new bcrypt-hashed password.
     *
     * @return array{success: bool, error?: string, code?: string, password_hash?: string, numeric_id?: int}
     */
    public function changePlayerPassword(
        string $worldId,
        string $playerName,
        string $currentPassword,
        string $newPassword,
        ?int $numericId = null
    ): array {
        $playerName = trim($playerName);
        if ($playerName === '') {
            return ['success' => false, 'error' => I18n::t('Player nickname cannot be empty.'), 'code' => 'empty_username'];
        }
        if ($newPassword === '') {
            return ['success' => false, 'error' => I18n::t('New password cannot be empty.'), 'code' => 'empty_password'];
        }

        $verified = $this->verifyPlayerPassword($worldId, $playerName, $currentPassword, $numericId);
        if (empty($verified['success'])) {
            return $verified;
        }
        $resolvedId = isset($verified['numeric_id']) ? (int)$verified['numeric_id'] : $numericId;

        if ($this->isConnected()) {
            try {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upStmt = $this->pdo->prepare("UPDATE dimx_players SET password = :p WHERE id = :id");
                $upStmt->execute([':p' => $newHash, ':id' => (int)$resolvedId]);

                return [
                    'success'       => true,
                    'password_hash' => $newHash,
                    'numeric_id'    => (int)$resolvedId,
                ];
            } catch (PDOException $e) {
                error_log("PersistenceManager::changePlayerPassword DB error: " . $e->getMessage());
                return ['success' => false, 'error' => 'Database error: ' . $e->getMessage(), 'code' => 'db_error'];
            }
        }

        // File-based fallback
        $file = "{$this->storageDir}/player_{$worldId}_{$playerName}.json";
        if (!file_exists($file)) {
            foreach (glob("{$this->storageDir}/player_{$worldId}_*.json") ?: [] as $cand) {
                $candData = json_decode((string)file_get_contents($cand), true);
                if (is_array($candData) && strcasecmp((string)($candData['name'] ?? ''), $playerName) === 0) {
                    $file = $cand;
                    break;
                }
            }
        }
        $data = json_decode((string)file_get_contents($file), true) ?: [];
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $data['password'] = $newHash;
        if (file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT)) === false) {
            return ['success' => false, 'error' => 'Failed writing player account.', 'code' => 'io_error'];
        }

        return [
            'success'       => true,
            'password_hash' => $newHash,
            'numeric_id'    => (int)($data['numeric_id'] ?? 1),
        ];
    }

    /**
     * Directly update a player's password hash by numeric ID (used by verified password recovery flow).
     *
     * @return array{success: bool, error?: string, code?: string, password_hash?: string}
     */
    public function setPlayerPasswordById(int $numericId, string $newPassword): array
    {
        if ($numericId <= 0) {
            return ['success' => false, 'error' => 'Invalid player ID.', 'code' => 'invalid_user'];
        }
        if ($newPassword === '') {
            return ['success' => false, 'error' => I18n::t('New password cannot be empty.'), 'code' => 'empty_password'];
        }
        if (!$this->isConnected() || $this->pdo === null) {
            return ['success' => false, 'error' => I18n::t('Service temporarily unavailable.'), 'code' => 'db_unavailable'];
        }

        try {
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $upStmt = $this->pdo->prepare("UPDATE dimx_players SET password = :p WHERE id = :id");
            $upStmt->execute([':p' => $newHash, ':id' => $numericId]);
            return [
                'success'       => true,
                'password_hash' => $newHash,
            ];
        } catch (PDOException $e) {
            error_log("PersistenceManager::setPlayerPasswordById DB error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Database error: ' . $e->getMessage(), 'code' => 'db_error'];
        }
    }

    /**
     * Retrieve basic player account details including numeric ID and bot status.
     *
     * @return array{id: int, player_id: string, name: string, is_bot: bool}|null
     */
    public function getPlayerAccount(string $worldId, string $playerName): ?array
    {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT id, player_id, name, is_bot
                    FROM dimx_players
                    WHERE world_id = :wid AND (player_id = :pid OR LOWER(name) = :pname)
                    LIMIT 1
                ");
                $stmt->execute([
                    ':wid'   => $worldId,
                    ':pid'   => $playerName,
                    ':pname' => strtolower($playerName),
                ]);
                $row = $stmt->fetch();
                if ($row) {
                    return [
                        'id'        => (int)$row['id'],
                        'player_id' => (string)$row['player_id'],
                        'name'      => (string)$row['name'],
                        'is_bot'    => !empty($row['is_bot']),
                    ];
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::getPlayerAccount error: " . $e->getMessage());
            }
        }

        $file = "{$this->storageDir}/player_{$worldId}_{$playerName}.json";
        if (file_exists($file)) {
            $data = json_decode((string)file_get_contents($file), true) ?: [];
            return [
                'id'        => (int)($data['numeric_id'] ?? 1),
                'player_id' => (string)($data['player_id'] ?? $playerName),
                'name'      => (string)($data['name'] ?? $playerName),
                'is_bot'    => !empty($data['is_bot']),
            ];
        }

        return null;
    }

    // =========================================================================
    // Settings
    // =========================================================================

    public function saveSetting(string $worldId, string $key, mixed $value): bool
    {
        $valStr = is_string($value) ? $value : json_encode($value);

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO dimx_settings (world_id, setting_key, setting_value)
                    VALUES (:wid, :k, :v)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                return $stmt->execute([':wid' => $worldId, ':k' => $key, ':v' => $valStr]);
            } catch (PDOException $e) {
                error_log("PersistenceManager::saveSetting error: " . $e->getMessage());
            }
        }

        $file     = "{$this->storageDir}/settings_{$worldId}.json";
        $settings = file_exists($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
        $settings[$key] = $value;
        return file_put_contents($file, json_encode($settings, JSON_PRETTY_PRINT)) !== false;
    }

    public function getSetting(string $worldId, string $key, mixed $default = null): mixed
    {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT setting_value FROM dimx_settings WHERE world_id = :wid AND setting_key = :k
                ");
                $stmt->execute([':wid' => $worldId, ':k' => $key]);
                $val = $stmt->fetchColumn();
                if ($val !== false) {
                    return $val;
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::getSetting error: " . $e->getMessage());
            }
        }

        $file = "{$this->storageDir}/settings_{$worldId}.json";
        if (file_exists($file)) {
            $settings = json_decode((string)file_get_contents($file), true);
            if (isset($settings[$key])) {
                return $settings[$key];
            }
        }

        return $default;
    }

    // =========================================================================
    // Chat messages (fully concurrent — no world lock required)
    // =========================================================================

    /**
     * Post a chat message from a player. No lock needed — INSERT is atomic.
     * If $recipientName is provided, the message is privately directed to that player/character.
     */
    public function postMessage(string $worldId, string $senderName, string $text, ?string $recipientName = null): bool
    {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO dimx_messages (world_id, sender_name, recipient_name, message_text)
                    VALUES (:wid, :sender, :recip, :text)
                ");
                return $stmt->execute([
                    ':wid'    => $worldId,
                    ':sender' => $senderName,
                    ':recip'  => $recipientName,
                    ':text'   => $text,
                ]);
            } catch (PDOException $e) {
                error_log("PersistenceManager::postMessage error: " . $e->getMessage());
            }
        }

        // File-based fallback (append to JSONL)
        $file = "{$this->storageDir}/chat_{$worldId}.jsonl";
        $line = json_encode([
            'id'        => time(),
            'sender'    => $senderName,
            'recipient' => $recipientName,
            'text'      => $text,
            'time'      => date('Y-m-d H:i:s'),
        ]) . "\n";
        return file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== false;
    }

    /**
     * Get the highest current message ID in the dimx_messages table for the world.
     */
    public function getLatestMessageId(string $worldId): int
    {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("SELECT MAX(message_id) AS max_id FROM dimx_messages WHERE world_id = :wid");
                $stmt->execute([':wid' => $worldId]);
                $val = $stmt->fetchColumn();
                return $val !== false ? (int)$val : 0;
            } catch (PDOException $e) {
                error_log("PersistenceManager::getLatestMessageId error: " . $e->getMessage());
            }
        }
        return 0;
    }

    /**
     * Fetch chat messages newer than $afterId (message_id, not timestamp).
     * If $playerName is provided, includes broadcast messages plus private messages to/from this player.
     * Returns array of ['id', 'sender', 'text', 'time', 'recipient'] sorted ascending.
     *
     * @param string      $worldId
     * @param int         $afterId     Last known message_id (0 = return last $limit messages)
     * @param int         $limit       Max rows to return
     * @param string|null $playerName  Optional player name to filter private recipient messages
     */
    public function getMessages(string $worldId, int $afterId = 0, int $limit = 50, ?string $playerName = null): array
    {
        if ($this->isConnected()) {
            try {
                $recipSql = "";
                $params   = [':wid' => $worldId];
                $limInt   = max(1, (int)$limit);

                if ($playerName !== null && $playerName !== '') {
                    $recipSql = " AND (recipient_name IS NULL OR recipient_name = '' OR recipient_name = :pname1 OR sender_name = :pname2)";
                    $params[':pname1'] = $playerName;
                    $params[':pname2'] = $playerName;
                }

                if ($afterId > 0) {
                    $params[':after'] = (int)$afterId;
                    $stmt = $this->pdo->prepare("
                        SELECT message_id AS id, sender_name AS sender, recipient_name AS recipient,
                               message_text AS text, DATE_FORMAT(created_at, '%H:%i:%s') AS time
                        FROM dimx_messages
                        WHERE world_id = :wid AND message_id > :after {$recipSql}
                        ORDER BY message_id ASC
                        LIMIT {$limInt}
                    ");
                    $stmt->execute($params);
                } else {
                    // Initial load: return last $limit messages
                    $stmt = $this->pdo->prepare("
                        SELECT message_id AS id, sender_name AS sender, recipient_name AS recipient,
                               message_text AS text, DATE_FORMAT(created_at, '%H:%i:%s') AS time
                        FROM (
                            SELECT message_id, sender_name, recipient_name, message_text, created_at
                            FROM dimx_messages
                            WHERE world_id = :wid {$recipSql}
                            ORDER BY message_id DESC
                            LIMIT {$limInt}
                        ) sub
                        ORDER BY message_id ASC
                    ");
                    $stmt->execute($params);
                }
                return $stmt->fetchAll();
            } catch (PDOException $e) {
                error_log("PersistenceManager::getMessages error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $file = "{$this->storageDir}/chat_{$worldId}.jsonl";
        if (!file_exists($file)) {
            return [];
        }
        $lines  = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $result = [];
        foreach ($lines as $line) {
            $msg = json_decode($line, true);
            if ($msg && $msg['id'] > $afterId) {
                if ($playerName !== null && $playerName !== '') {
                    $recip = $msg['recipient'] ?? null;
                    if ($recip !== null && $recip !== '' && $recip !== $playerName && ($msg['sender'] ?? '') !== $playerName) {
                        continue;
                    }
                }
                $result[] = [
                    'id'        => $msg['id'],
                    'sender'    => $msg['sender'],
                    'recipient' => $msg['recipient'] ?? null,
                    'text'      => $msg['text'],
                    'time'      => $msg['time'] ?? '',
                ];
            }
        }
        return array_slice($result, -$limit);
    }

    /**
     * Check if a specific client command is already queued for a player.
     */
    public function hasCommand(string $worldId, string $playerName, string $command): bool
    {
        $command = trim($command);
        if ($command === '') {
            return false;
        }

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT 1 FROM dimx_commands
                    WHERE world_id = :wid AND player_name = :pname AND command_text = :cmd
                    LIMIT 1
                ");
                $stmt->execute([
                    ':wid'   => $worldId,
                    ':pname' => $playerName,
                    ':cmd'   => $command,
                ]);
                return (bool)$stmt->fetchColumn();
            } catch (\PDOException $e) {
                error_log("PersistenceManager::hasCommand error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $playerName);
        $file = "{$this->storageDir}/cmd_{$worldId}_{$safeName}.txt";
        if (file_exists($file)) {
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    if (trim($line) === $command) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * Clear a specific client command (or variant) for a player.
     */
    public function clearCommand(string $worldId, string $playerName, string $command): bool
    {
        $command = trim($command);
        if ($command === '') {
            return false;
        }

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    DELETE FROM dimx_commands
                    WHERE world_id = :wid AND player_name = :pname AND LOWER(command_text) = LOWER(:cmd)
                ");
                return $stmt->execute([
                    ':wid'   => $worldId,
                    ':pname' => $playerName,
                    ':cmd'   => $command,
                ]);
            } catch (\PDOException $e) {
                error_log("PersistenceManager::clearCommand error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $playerName);
        $file = "{$this->storageDir}/cmd_{$worldId}_{$safeName}.txt";
        if (file_exists($file)) {
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                $filtered = array_filter($lines, function ($line) use ($command) {
                    return strcasecmp(trim($line), $command) !== 0;
                });
                if (empty($filtered)) {
                    @unlink($file);
                } else {
                    file_put_contents($file, implode("\n", $filtered) . "\n", LOCK_EX);
                }
            }
        }
        return true;
    }

    /**
     * Queue a client command for a player (e.g. "refresh!scene", "refresh!ctrls").
     */
    public function queueCommand(string $worldId, string $playerName, string $command): bool
    {
        $command = trim($command);
        if ($command === '') {
            return false;
        }

        if ($this->hasCommand($worldId, $playerName, $command)) {
            return true; // Already queued, avoid duplicates
        }

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO dimx_commands (world_id, player_name, command_text)
                    VALUES (:wid, :pname, :cmd)
                ");
                return $stmt->execute([
                    ':wid'   => $worldId,
                    ':pname' => $playerName,
                    ':cmd'   => $command,
                ]);
            } catch (\PDOException $e) {
                error_log("PersistenceManager::queueCommand error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $playerName);
        $file = "{$this->storageDir}/cmd_{$worldId}_{$safeName}.txt";
        return file_put_contents($file, $command . "\n", FILE_APPEND | LOCK_EX) !== false;
    }

    /**
     * Read and clear all pending client commands for a player.
     * Formats commands separated by semicolons for clientExecute, e.g. "refresh!scene;".
     */
    public function drainCommands(string $worldId, string $playerName): string
    {
        $commands = [];

        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT command_id, command_text
                    FROM dimx_commands
                    WHERE world_id = :wid AND player_name = :pname
                    ORDER BY command_id ASC
                ");
                $stmt->execute([':wid' => $worldId, ':pname' => $playerName]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                if (!empty($rows)) {
                    $ids = array_column($rows, 'command_id');
                    $delStmt = $this->pdo->prepare("
                        DELETE FROM dimx_commands
                        WHERE command_id IN (" . implode(',', array_map('intval', $ids)) . ")
                    ");
                    $delStmt->execute();
                    foreach ($rows as $r) {
                        $c = trim((string)($r['command_text'] ?? ''));
                        if ($c !== '' && !in_array($c, $commands, true)) {
                            $commands[] = $c;
                        }
                    }
                }
            } catch (\PDOException $e) {
                error_log("PersistenceManager::drainCommands error: " . $e->getMessage());
            }
        }

        // File-based fallback
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $playerName);
        $file = "{$this->storageDir}/cmd_{$worldId}_{$safeName}.txt";
        if (file_exists($file)) {
            $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            @unlink($file);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    $c = trim($line);
                    if ($c !== '' && !in_array($c, $commands, true)) {
                        $commands[] = $c;
                    }
                }
            }
        }

        if (empty($commands)) {
            return '';
        }
        return implode(';', $commands) . ';';
    }

    // =========================================================================
    // Diagnostics
    // =========================================================================

    public function checkConnection(): array
    {
        if ($this->isConnected()) {
            return [
                'connected' => true,
                'type'      => 'MySQL (PDO)',
                'message'   => "Connected to MySQL database '{$this->dbConfig['dbname']}' on {$this->dbConfig['host']}.",
            ];
        }
        return [
            'connected' => false,
            'type'      => 'JSON File Storage',
            'message'   => "MySQL is unconfigured or unreachable. Using file-based storage in {$this->storageDir}.",
        ];
    }

    /**
     * Count rows in a table for diagnostics.
     */
    public function countRows(string $table): int
    {
        if (!$this->isConnected()) {
            return -1;
        }
        try {
            $stmt = $this->pdo->query("SELECT COUNT(*) FROM `{$table}`");
            return (int)$stmt->fetchColumn();
        } catch (PDOException $e) {
            return -1;
        }
    }

    // =========================================================================
    // Goal events (Hall of Fame)
    // =========================================================================

    /**
     * Record a goal event achieved by a player.
     */
    public function recordGoal(
        string $worldId,
        string $playerName,
        int $score = 0,
        ?string $worldVersion = null,
        ?string $message = null
    ): bool {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO dimx_goals (world_id, player_name, score, world_version, message, created_at)
                    VALUES (:wid, :player, :score, :ver, :msg, NOW())
                ");
                return $stmt->execute([
                    ':wid'    => $worldId,
                    ':player' => $playerName,
                    ':score'  => $score,
                    ':ver'    => $worldVersion,
                    ':msg'    => $message,
                ]);
            } catch (PDOException $e) {
                error_log("PersistenceManager::recordGoal error: " . $e->getMessage());
            }
        }

        // File-based fallback (append to JSONL)
        $file = "{$this->storageDir}/goals_{$worldId}.jsonl";
        $line = json_encode([
            'world_id'      => $worldId,
            'player_name'   => $playerName,
            'score'         => $score,
            'world_version' => $worldVersion,
            'message'       => $message,
            'created_at'    => date('Y-m-d H:i:s'),
        ]) . "\n";
        return file_put_contents($file, $line, FILE_APPEND | LOCK_EX) !== false;
    }

    /**
     * Retrieve goal events for a given world, most recent first.
     *
     * @return array<array{goal_id?: int, world_id: string, player_name: string, score: int, world_version: ?string, message: ?string, created_at: string}>
     */
    public function getGoals(string $worldId, int $limit = 50): array
    {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT * FROM dimx_goals
                    WHERE world_id = :wid
                    ORDER BY goal_id DESC
                    LIMIT :lim
                ");
                $stmt->bindValue(':wid', $worldId);
                $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
                $stmt->execute();
                return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            } catch (PDOException $e) {
                error_log("PersistenceManager::getGoals error: " . $e->getMessage());
            }
        }

        $file = "{$this->storageDir}/goals_{$worldId}.jsonl";
        if (!file_exists($file)) {
            return [];
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $goals = [];
        foreach (array_reverse($lines) as $l) {
            $data = json_decode($l, true);
            if (is_array($data)) {
                $goals[] = $data;
                if (count($goals) >= $limit) {
                    break;
                }
            }
        }
        return $goals;
    }

    /**
     * Clear goal records for a given world (useful in tests).
     */
    public function clearGoals(string $worldId): bool
    {
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("DELETE FROM dimx_goals WHERE world_id = :wid");
                $stmt->execute([':wid' => $worldId]);
            } catch (PDOException $e) {
                error_log("PersistenceManager::clearGoals error: " . $e->getMessage());
            }
        }
        $file = "{$this->storageDir}/goals_{$worldId}.jsonl";
        if (file_exists($file)) {
            @unlink($file);
        }
        return true;
    }

    /**
     * Query saved player data (lock-free, safe to run concurrently with gameplay)
     * and build ranked chart tables for each requested attribute (highest to smallest).
     *
     * @param string $worldId World identifier
     * @param array<int, string> $attributes Ordered list of attribute names from WORLD CHARTS
     * @return array<string, array<int, array{name: string, value: mixed}>>
     */
    public function getCharts(string $worldId, array $attributes): array
    {
        $charts = [];
        foreach ($attributes as $attr) {
            $attr = trim((string)$attr);
            if ($attr !== '') {
                $charts[$attr] = [];
            }
        }
        if (empty($charts)) {
            return [];
        }

        $rows = [];
        if ($this->isConnected()) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT name, score, properties_json
                    FROM dimx_players
                    WHERE world_id = :wid
                ");
                $stmt->execute([':wid' => $worldId]);
                $dbRows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                foreach ($dbRows as $r) {
                    $props = json_decode((string)($r['properties_json'] ?? '{}'), true);
                    $rows[] = [
                        'name'       => (string)($r['name'] ?? ''),
                        'score'      => $r['score'] ?? null,
                        'properties' => is_array($props) ? $props : [],
                    ];
                }
            } catch (PDOException $e) {
                error_log("PersistenceManager::getCharts error: " . $e->getMessage());
            }
        } else {
            $pattern = "{$this->storageDir}/player_{$worldId}_*.json";
            $files = glob($pattern) ?: [];
            foreach ($files as $file) {
                $data = json_decode((string)@file_get_contents($file), true);
                if (is_array($data)) {
                    $rows[] = [
                        'name'       => (string)($data['name'] ?? ''),
                        'score'      => $data['score'] ?? null,
                        'properties' => is_array($data['properties'] ?? null) ? $data['properties'] : [],
                    ];
                }
            }
        }

        foreach ($rows as $row) {
            $playerName = trim($row['name']);
            if ($playerName === '') {
                continue;
            }
            $props = $row['properties'];
            $lowerProps = [];
            foreach ($props as $k => $v) {
                $lowerProps[strtolower((string)$k)] = $v;
            }

            foreach (array_keys($charts) as $attr) {
                $lowerAttr = strtolower($attr);
                $found = false;
                $val = null;

                if (array_key_exists($attr, $props)) {
                    $val = $props[$attr];
                    $found = true;
                } elseif (array_key_exists($lowerAttr, $lowerProps)) {
                    $val = $lowerProps[$lowerAttr];
                    $found = true;
                } elseif ($lowerAttr === 'score' && $row['score'] !== null && (!empty($props) || (int)$row['score'] !== 0)) {
                    $val = (int)$row['score'];
                    $found = true;
                }

                if ($found && is_scalar($val) && (string)$val !== '') {
                    $charts[$attr][] = [
                        'name'  => $playerName,
                        'value' => $val,
                    ];
                }
            }
        }

        foreach ($charts as $attr => &$entries) {
            usort($entries, function (array $a, array $b): int {
                $valA = $a['value'];
                $valB = $b['value'];
                $numA = is_numeric($valA);
                $numB = is_numeric($valB);

                if ($numA && $numB) {
                    $cmp = ((float)$valB) <=> ((float)$valA);
                } elseif ($numA !== $numB) {
                    $cmp = $numB <=> $numA;
                } else {
                    $cmp = strnatcasecmp((string)$valB, (string)$valA);
                }

                if ($cmp !== 0) {
                    return $cmp;
                }
                return strcasecmp($a['name'], $b['name']);
            });
        }
        unset($entries);

        return $charts;
    }
}
