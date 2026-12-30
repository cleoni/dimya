<?php
declare(strict_types=1);

/**
 * DimensioneY Mail Queue Worker & Inbound Signal Handler (mail.php)
 *
 * Completely independent of the game loop (`multiplayer.php`), `.dxw` loading,
 * and `WorldLock`.
 *
 * Usage:
 *  1. Automatic WP-Cron style processing: triggered automatically at shutdown
 *     of `multiplayer.php` (outside WorldLock), throttled to at most once every 10 seconds.
 *  2. Optional CLI cron:
 *       php /path/to/php/mail.php
 *       php /path/to/php/mail.php --print-key   (prints SHA-256 cron key for HTTP wget)
 *  3. Optional HTTP cron via wget/curl (protected by one-way SHA-256 hash of `adminPasswd`):
 *       wget -qO- "https://yourdomain.com/play/mail.php?action=process&key=<SHA256_CRON_KEY>"
 *  4. Email address confirmation link (public):
 *       https://yourdomain.com/play/php/mail.php?action=confirm&t=<token>
 *  5. Password recovery page & reset link (public):
 *       https://yourdomain.com/play/php/mail.php?action=recover
 *       https://yourdomain.com/play/php/mail.php?action=recover&t=<token>
 *  6. Tracking pixel (public, returns 1x1 transparent GIF):
 *       https://yourdomain.com/play/php/mail.php?action=pixel&t=<token>
 */

require_once __DIR__ . '/autoload.php';

use Dimx\I18n;
use Dimx\MailManager;
use Dimx\PersistenceManager;

$configFile = __DIR__ . '/config.php';
$config     = is_file($configFile) ? (array)(require $configFile) : [];

if (!empty($config['language'])) {
    I18n::load((string)$config['language']);
}

$pm          = new PersistenceManager($config['db'] ?? [], __DIR__ . '/data');
$mailManager = new MailManager($pm, $config);

// =========================================================================
// 1. CLI Invocation (cron every 1 minute)
// =========================================================================
if (PHP_SAPI === 'cli') {
    $batchSize = MailManager::DEFAULT_BATCH_SIZE;
    foreach ($argv ?? [] as $arg) {
        if ($arg === '--print-key') {
            echo MailManager::computeCronKey((string)($config['adminPasswd'] ?? '')) . PHP_EOL;
            exit(0);
        }
        if (str_starts_with($arg, '--batch=')) {
            $batchSize = max(1, (int)substr($arg, 8));
        }
    }
    $result = $mailManager->processQueue($batchSize);
    echo json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit(!empty($result['success']) ? 0 : 1);
}

// =========================================================================
// 2. HTTP Invocation
// =========================================================================
$action = strtolower(trim((string)($_REQUEST['action'] ?? '')));
$token  = trim((string)($_REQUEST['t'] ?? $_REQUEST['token'] ?? ''));

// ---- 2a. Tracking pixel: always emit 1x1 transparent GIF ----
if ($action === 'pixel') {
    $mailManager->handlePixel($token);
    header('Content-Type: image/gif');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    $gif = MailManager::getTransparentGifBytes();
    header('Content-Length: ' . strlen($gif));
    echo $gif;
    exit;
}

// ---- 2b. Email address confirmation link ----
if ($action === 'confirm') {
    $res      = $mailManager->handleConfirm($token);
    $ok       = !empty($res['success']);
    $title    = $ok ? I18n::t('Email Confirmed') : I18n::t('Confirmation Failed');
    $message  = (string)($res['message'] ?? '');
    $accent   = $ok ? '#4ade80' : '#f87171';
    $homeUrl  = rtrim((string)($config['base_url'] ?? '/'), '/') . '/';

    http_response_code($ok ? 200 : 400);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>'
        . 'body{margin:0;padding:24px;font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;align-items:center;justify-content:center;min-height:100vh;box-sizing:border-box;}'
        . '.card{max-width:460px;width:100%;background:#1e293b;border:1px solid #334155;border-radius:10px;padding:28px;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.35);}'
        . 'h1{margin:0 0 12px;font-size:1.35rem;color:' . $accent . ';}'
        . 'p{margin:0 0 20px;line-height:1.5;color:#cbd5e1;}'
        . 'a.btn{display:inline-block;padding:10px 18px;border-radius:6px;background:#334155;color:#f8fafc;text-decoration:none;font-weight:600;}'
        . 'a.btn:hover{background:#475569;}'
        . '</style></head><body><div class="card">'
        . '<h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1>'
        . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<a class="btn" href="' . htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars(I18n::t('Return to Game'), ENT_QUOTES, 'UTF-8') . '</a>'
        . '</div></body></html>';
    exit;
}

// ---- 2b-bis. Password recovery request & token-based password reset ----
if ($action === 'recover') {
    $homeUrl   = rtrim((string)($config['base_url'] ?? '/'), '/') . '/';
    $worldId   = trim((string)($_SERVER['DIMX_WORLD_ID'] ?? $_REQUEST['world_id'] ?? ($config['world_id'] ?? 'main')));
    $worldName = trim((string)($config['mail']['mailfromname'] ?? 'DimensioneY'));
    $isPost    = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
    $htmlLang  = htmlspecialchars(I18n::getHtmlLang(), ENT_QUOTES, 'UTF-8');

    $pageTitle    = I18n::t('Password Recovery');
    $errorMsg     = '';
    $successMsg   = '';
    $mode         = 'request'; // 'request' | 'reset' | 'done' | 'invalid_token'
    $prefillUser  = trim((string)($_REQUEST['username'] ?? ''));
    $prefillEmail = trim((string)($_REQUEST['email'] ?? ''));
    $tokenPlayer  = '';
    $httpStatus   = 200;

    if ($token !== '') {
        // Token-based password reset mode
        if ($isPost) {
            $newPass     = (string)($_POST['new_password'] ?? '');
            $confirmPass = (string)($_POST['confirm_password'] ?? '');
            $res = $mailManager->completePasswordRecovery($token, $newPass, $confirmPass);
            if (!empty($res['success'])) {
                $mode       = 'done';
                $successMsg = (string)($res['message'] ?? I18n::t('Your password has been updated. You can now log in with your new password.'));
            } else {
                $errCode  = (string)($res['code'] ?? '');
                $errorMsg = (string)($res['message'] ?? I18n::t('Unable to update password at this time.'));
                if ($errCode === 'empty_password' || $errCode === 'mismatch') {
                    $check = $mailManager->validateRecoveryToken($token);
                    if (!empty($check['success'])) {
                        $mode        = 'reset';
                        $tokenPlayer = (string)($check['player_name'] ?? '');
                    } else {
                        $mode       = 'invalid_token';
                        $httpStatus = 400;
                    }
                } else {
                    $mode       = 'invalid_token';
                    $httpStatus = 400;
                }
            }
        } else {
            $check = $mailManager->validateRecoveryToken($token);
            if (!empty($check['success'])) {
                $mode        = 'reset';
                $tokenPlayer = (string)($check['player_name'] ?? '');
            } else {
                $mode       = 'invalid_token';
                $errorMsg   = (string)($check['message'] ?? I18n::t('Password recovery link is invalid or expired.'));
                $httpStatus = 400;
            }
        }
    } elseif ($isPost) {
        // Request a new recovery email
        $res = $mailManager->enqueueRecovery($worldId, $prefillUser, $prefillEmail, $worldName);
        if (!empty($res['success'])) {
            $mode       = 'done';
            $successMsg = I18n::t('A password recovery email has been queued for your address. Please check your inbox and click the link to set a new password.');
        } else {
            $mode     = 'request';
            $errorMsg = (string)($res['error'] ?? I18n::t('Unable to process password recovery request.'));
        }
    }

    http_response_code($httpStatus);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="' . $htmlLang . '"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . '</title>'
        . '<style>'
        . 'body{margin:0;padding:24px;font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#e2e8f0;display:flex;align-items:center;justify-content:center;min-height:100vh;box-sizing:border-box;}'
        . '.card{max-width:420px;width:100%;background:#1e293b;border:1px solid #334155;border-radius:12px;padding:30px 32px;box-shadow:0 10px 25px rgba(0,0,0,0.4);box-sizing:border-box;}'
        . 'h1{margin:0 0 8px;font-size:1.4rem;color:#38bdf8;text-align:center;}'
        . 'p.sub{margin:0 0 18px;font-size:13px;line-height:1.5;color:#94a3b8;text-align:center;}'
        . '.err{background:rgba(239,68,68,0.15);border:1px solid #ef4444;color:#fca5a5;padding:10px 12px;border-radius:6px;font-size:13px;margin-bottom:16px;line-height:1.45;}'
        . '.ok{background:rgba(34,197,94,0.15);border:1px solid #22c55e;color:#86efac;padding:12px 14px;border-radius:6px;font-size:13px;margin-bottom:18px;line-height:1.5;text-align:center;}'
        . '.acct-box{background:#0f172a;border:1px solid #334155;border-radius:6px;padding:10px 12px;margin-bottom:16px;font-size:13px;color:#cbd5e1;text-align:center;}'
        . '.acct-box strong{color:#f8fafc;}'
        . 'label{display:block;font-size:12px;color:#cbd5e1;font-weight:600;margin-bottom:6px;text-transform:uppercase;letter-spacing:0.5px;}'
        . 'input[type="text"],input[type="email"],input[type="password"]{width:100%;padding:10px 12px;background:#0f172a;border:1px solid #475569;border-radius:6px;color:#f8fafc;font-size:14px;box-sizing:border-box;margin-bottom:16px;}'
        . 'input:focus{outline:none;border-color:#38bdf8;box-shadow:0 0 0 2px rgba(56,189,248,0.25);}'
        . 'button{width:100%;padding:11px;background:#2563eb;color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer;font-size:14px;transition:background 0.2s;}'
        . 'button:hover{background:#1d4ed8;}'
        . '.actions{margin-top:16px;text-align:center;display:flex;flex-direction:column;gap:10px;align-items:center;}'
        . 'a.btn{display:inline-block;padding:10px 18px;border-radius:6px;background:#334155;color:#f8fafc;text-decoration:none;font-weight:600;font-size:13px;}'
        . 'a.btn:hover{background:#475569;}'
        . 'a.link{color:#93c5fd;text-decoration:underline;font-size:13px;}'
        . '</style></head><body><div class="card">'
        . '<h1>' . htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') . '</h1>';

    if ($mode === 'done') {
        echo '<div class="ok">' . htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div class="actions"><a class="btn" href="' . htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars(I18n::t('Return to Game'), ENT_QUOTES, 'UTF-8') . '</a></div>';
    } elseif ($mode === 'invalid_token') {
        echo '<div class="err">' . htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div class="actions">'
            . '<a class="btn" href="mail.php?action=recover">' . htmlspecialchars(I18n::t('Request a New Recovery Link'), ENT_QUOTES, 'UTF-8') . '</a>'
            . '<a class="link" href="' . htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars(I18n::t('Return to Game'), ENT_QUOTES, 'UTF-8') . '</a>'
            . '</div>';
    } elseif ($mode === 'reset') {
        echo '<p class="sub">' . htmlspecialchars(I18n::t('Enter a new password for your account.'), ENT_QUOTES, 'UTF-8') . '</p>'
            . '<div class="acct-box">' . htmlspecialchars(I18n::t('Nickname'), ENT_QUOTES, 'UTF-8') . ': <strong>' . htmlspecialchars($tokenPlayer, ENT_QUOTES, 'UTF-8') . '</strong></div>';
        if ($errorMsg !== '') {
            echo '<div class="err">' . htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        echo '<form method="POST" action="mail.php?action=recover">'
            . '<input type="hidden" name="action" value="recover">'
            . '<input type="hidden" name="t" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">'
            . '<label for="new_password">' . htmlspecialchars(I18n::t('New password'), ENT_QUOTES, 'UTF-8') . '</label>'
            . '<input type="password" id="new_password" name="new_password" required autofocus>'
            . '<label for="confirm_password">' . htmlspecialchars(I18n::t('Confirm password'), ENT_QUOTES, 'UTF-8') . '</label>'
            . '<input type="password" id="confirm_password" name="confirm_password" required>'
            . '<button type="submit">' . htmlspecialchars(I18n::t('Set New Password'), ENT_QUOTES, 'UTF-8') . '</button>'
            . '</form>'
            . '<div class="actions"><a class="link" href="' . htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars(I18n::t('Return to Game'), ENT_QUOTES, 'UTF-8') . '</a></div>';
    } else {
        echo '<p class="sub">' . htmlspecialchars(I18n::t('Enter your nickname and verified email address to receive a password recovery link.'), ENT_QUOTES, 'UTF-8') . '</p>';
        if ($errorMsg !== '') {
            echo '<div class="err">' . htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        echo '<form method="POST" action="mail.php?action=recover">'
            . '<input type="hidden" name="action" value="recover">'
            . '<label for="username">' . htmlspecialchars(I18n::t('Nickname'), ENT_QUOTES, 'UTF-8') . '</label>'
            . '<input type="text" id="username" name="username" required maxlength="32" value="' . htmlspecialchars($prefillUser, ENT_QUOTES, 'UTF-8') . '"' . ($prefillUser === '' ? ' autofocus' : '') . '>'
            . '<label for="email">' . htmlspecialchars(I18n::t('Email'), ENT_QUOTES, 'UTF-8') . '</label>'
            . '<input type="email" id="email" name="email" required maxlength="255" value="' . htmlspecialchars($prefillEmail, ENT_QUOTES, 'UTF-8') . '"' . ($prefillUser !== '' ? ' autofocus' : '') . '>'
            . '<button type="submit">' . htmlspecialchars(I18n::t('Send Recovery Link'), ENT_QUOTES, 'UTF-8') . '</button>'
            . '</form>'
            . '<div class="actions"><a class="link" href="' . htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars(I18n::t('Return to Game'), ENT_QUOTES, 'UTF-8') . '</a></div>';
    }

    echo '</div></body></html>';
    exit;
}

// ---- 2c. Optional HTTP cron trigger (protected by one-way SHA-256 hash of adminPasswd) ----
if ($action === 'process' || $action === 'cron') {
    header('Content-Type: application/json; charset=UTF-8');
    $expectedHash = MailManager::computeCronKey((string)($config['adminPasswd'] ?? ''));
    $providedKey  = trim((string)($_REQUEST['key'] ?? ''));
    if ($expectedHash === '' || $providedKey === '' || !hash_equals($expectedHash, $providedKey)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $batchSize = isset($_REQUEST['batch'])
        ? max(1, (int)$_REQUEST['batch'])
        : MailManager::DEFAULT_BATCH_SIZE;
    $force = !empty($_REQUEST['force']);

    $result = $mailManager->processQueue($batchSize, !$force);
    http_response_code(!empty($result['success']) ? 200 : 500);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
header('Content-Type: application/json; charset=UTF-8');
echo json_encode(['success' => false, 'error' => 'Invalid action'], JSON_UNESCAPED_UNICODE);
