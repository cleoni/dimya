<?php
declare(strict_types=1);

/**
 * DimensioneY Mail Queue Worker & Inbound Signal Handler (mail.php)
 *
 * Completely independent of the game loop (`multiplayer.php`), `.dxw` loading,
 * and `WorldLock`.
 *
 * Usage:
 *  1. CLI cron (every 1 minute):
 *       php /path/to/php/mail.php
 *  2. HTTP cron via wget/curl (protected by `adminPasswd` from config.php):
 *       wget -qO- "https://yourdomain.com/play/mail.php?action=process&key=YOUR_ADMIN_PASSWD"
 *  3. Email address confirmation link (public):
 *       https://yourdomain.com/play/mail.php?action=confirm&t=<token>
 *  4. Tracking pixel (public, returns 1x1 transparent GIF):
 *       https://yourdomain.com/play/mail.php?action=pixel&t=<token>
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

// ---- 2c. HTTP cron trigger (e.g. wget/curl) protected by adminPasswd ----
if ($action === 'process' || $action === 'cron') {
    header('Content-Type: application/json; charset=UTF-8');
    $expectedKey = (string)($config['adminPasswd'] ?? '');
    $providedKey = (string)($_REQUEST['key'] ?? $_REQUEST['adminPasswd'] ?? '');
    if ($expectedKey === '' || $providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $batchSize = isset($_REQUEST['batch'])
        ? max(1, (int)$_REQUEST['batch'])
        : MailManager::DEFAULT_BATCH_SIZE;

    $result = $mailManager->processQueue($batchSize);
    http_response_code(!empty($result['success']) ? 200 : 500);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
header('Content-Type: application/json; charset=UTF-8');
echo json_encode(['success' => false, 'error' => 'Invalid action'], JSON_UNESCAPED_UNICODE);
