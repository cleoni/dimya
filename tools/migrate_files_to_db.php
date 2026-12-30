<?php
declare(strict_types=1);

/**
 * DimensioneY File-to-MySQL Migration Script (migrate_files_to_db.php)
 *
 * One-time, idempotent CLI utility to import existing file-fallback persistence data
 * from `php/data/` into MySQL (`dimx_players`, `dimx_player_prefs`, `dimx_settings`,
 * `dimx_goals`, and `dimx_messages`).
 *
 * Source JSON/JSONL files in `php/data/` are NEVER modified or deleted (kept as backup).
 *
 * Usage:
 *   php tools/migrate_files_to_db.php --dry-run
 *   php tools/migrate_files_to_db.php
 *   php tools/migrate_files_to_db.php --overwrite
 *   php tools/migrate_files_to_db.php --world=main --no-chat
 *   php tools/migrate_files_to_db.php --data-dir=/path/to/php/data
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "This migration script must be run from the command line (CLI).\n";
    exit(1);
}

$phpDir = dirname(__DIR__) . '/php';
require_once $phpDir . '/autoload.php';

use Dimx\PersistenceManager;

// Parse CLI flags
$dryRun      = false;
$overwrite   = false;
$skipChat    = false;
$worldFilter = null;
$dataDir     = $phpDir . '/data';

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif ($arg === '--overwrite') {
        $overwrite = true;
    } elseif ($arg === '--no-chat') {
        $skipChat = true;
    } elseif (str_starts_with($arg, '--world=')) {
        $worldFilter = trim(substr($arg, 8));
    } elseif (str_starts_with($arg, '--data-dir=')) {
        $dataDir = rtrim(trim(substr($arg, 11)), '/\\');
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Usage: php tools/migrate_files_to_db.php [--dry-run] [--overwrite] [--no-chat] [--world=<id>] [--data-dir=<path>]\n";
        exit(0);
    } else {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(1);
    }
}

$configFile = $phpDir . '/config.php';
if (!is_file($configFile)) {
    fwrite(STDERR, "ERROR: php/config.php not found.\n");
    exit(1);
}

$config = (array)(require $configFile);
$dbCfg  = is_array($config['db'] ?? null) ? $config['db'] : [];

if (!is_dir($dataDir)) {
    fwrite(STDERR, "ERROR: Data directory not found: {$dataDir}\n");
    exit(1);
}

echo "=== DimensioneY File-to-MySQL Migration ===\n";
echo "Data dir : {$dataDir}\n";
echo "Mode     : " . ($dryRun ? 'DRY RUN (no DB writes)' : 'LIVE') . ($overwrite ? ' [overwrite existing]' : ' [skip existing]') . "\n";
if ($worldFilter !== null && $worldFilter !== '') {
    echo "World    : {$worldFilter}\n";
}

$pm = new PersistenceManager($dbCfg, $dataDir);
if (!$pm->isConnected() || $pm->getPdo() === null) {
    fwrite(STDERR, "ERROR: Cannot connect to MySQL using php/config.php ['db'] settings.\n");
    fwrite(STDERR, "       Verify host, port, dbname, user, pass, and that MySQL is running.\n");
    exit(1);
}

$pdo = $pm->getPdo();

if (!$dryRun) {
    $initErrors = $pm->initTables();
    if (!empty($initErrors)) {
        fwrite(STDERR, "WARNING: initTables() reported errors:\n");
        foreach ($initErrors as $k => $err) {
            fwrite(STDERR, "  - {$k}: {$err}\n");
        }
    }
}

$stats = [
    'players_imported'  => 0,
    'players_updated'   => 0,
    'players_skipped'   => 0,
    'prefs_imported'    => 0,
    'prefs_updated'     => 0,
    'prefs_skipped'     => 0,
    'prefs_orphaned'    => 0,
    'settings_imported' => 0,
    'settings_skipped'  => 0,
    'goals_imported'    => 0,
    'goals_skipped'     => 0,
    'chat_imported'     => 0,
    'chat_skipped'      => 0,
    'errors'            => 0,
];

/**
 * Helper to normalize a datetime string to MySQL DATETIME/TIMESTAMP format or null.
 */
$normalizeDt = static function (mixed $val): ?string {
    if ($val === null || $val === '') {
        return null;
    }
    $s = trim((string)$val);
    if ($s === '' || $s === '0000-00-00 00:00:00') {
        return null;
    }
    $ts = strtotime($s);
    return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
};

// =========================================================================
// 1. Migrate player_<world>_<name>.json -> dimx_players
// =========================================================================
echo "\n[1/5] Migrating player profiles (player_*.json -> dimx_players)...\n";

// Map: $idMap[$worldId][$oldNumericId] = $newDbId
$idMap = [];

$playerFiles = glob($dataDir . '/player_*.json') ?: [];
sort($playerFiles);

foreach ($playerFiles as $file) {
    $base = basename($file);
    // Exclude player_prefs_*.json
    if (str_starts_with($base, 'player_prefs_')) {
        continue;
    }

    $raw = @file_get_contents($file);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        fwrite(STDERR, "  [WARN] Skipping unreadable JSON: {$base}\n");
        $stats['errors']++;
        continue;
    }

    $worldId = trim((string)($data['world_id'] ?? ''));
    $name    = trim((string)($data['name'] ?? ''));
    if ($worldId === '' || $name === '') {
        // Fallback parse from filename: player_<world>_<name>.json
        if (preg_match('/^player_([^_]+)_(.+)\.json$/', $base, $m)) {
            $worldId = $worldId !== '' ? $worldId : $m[1];
            $name    = $name !== '' ? $name : $m[2];
        }
    }
    if ($worldId === '' || $name === '') {
        fwrite(STDERR, "  [WARN] Skipping player file with missing world_id/name: {$base}\n");
        $stats['errors']++;
        continue;
    }
    if ($worldFilter !== null && $worldFilter !== '' && $worldId !== $worldFilter) {
        continue;
    }

    $oldNumId    = isset($data['numeric_id']) && is_numeric($data['numeric_id']) ? (int)$data['numeric_id'] : 0;
    $playerId    = (string)($data['player_id'] ?? $name);
    $password    = (string)($data['password'] ?? '');
    $isBot       = !empty($data['is_bot']) ? 1 : 0;
    $score       = (int)($data['score'] ?? 0);
    $containerId = (string)($data['container_id'] ?? '');
    $propsJson   = json_encode($data['properties'] ?? [], JSON_UNESCAPED_UNICODE);
    $itemsJson   = json_encode($data['items'] ?? [], JSON_UNESCAPED_UNICODE);
    $consoleJson = json_encode($data['console'] ?? [], JSON_UNESCAPED_UNICODE);
    $updatedAt   = $normalizeDt($data['updated_at'] ?? null) ?? date('Y-m-d H:i:s', filemtime($file) ?: time());
    $createdAt   = $normalizeDt($data['created_at'] ?? null) ?? $updatedAt;

    $checkStmt = $pdo->prepare("SELECT id FROM dimx_players WHERE world_id = :wid AND LOWER(name) = :lname LIMIT 1");
    $checkStmt->execute([':wid' => $worldId, ':lname' => strtolower($name)]);
    $existingId = $checkStmt->fetchColumn();

    if ($existingId !== false) {
        $dbId = (int)$existingId;
        if ($oldNumId > 0) {
            $idMap[$worldId][$oldNumId] = $dbId;
        }
        if (!$overwrite) {
            $stats['players_skipped']++;
            continue;
        }
        if ($dryRun) {
            echo "  [DRY-RUN] Would update player '{$name}' (world={$worldId}, db_id={$dbId})\n";
            $stats['players_updated']++;
            continue;
        }
        $upd = $pdo->prepare("
            UPDATE dimx_players
            SET player_id = :pid, password = :pwd, is_bot = :bot, score = :score,
                container_id = :cid, properties_json = :props, items_json = :items,
                console_json = :console, created_at = :cat, updated_at = :uat
            WHERE id = :id
        ");
        $upd->execute([
            ':pid'     => $playerId,
            ':pwd'     => $password,
            ':bot'     => $isBot,
            ':score'   => $score,
            ':cid'     => $containerId,
            ':props'   => $propsJson,
            ':items'   => $itemsJson,
            ':console' => $consoleJson,
            ':cat'     => $createdAt,
            ':uat'     => $updatedAt,
            ':id'      => $dbId,
        ]);
        $stats['players_updated']++;
        continue;
    }

    if ($dryRun) {
        echo "  [DRY-RUN] Would import player '{$name}' (world={$worldId}, old_id={$oldNumId}, score={$score})\n";
        if ($oldNumId > 0) {
            $idMap[$worldId][$oldNumId] = -$oldNumId; // placeholder for dry-run prefs matching
        }
        $stats['players_imported']++;
        continue;
    }

    try {
        $ins = $pdo->prepare("
            INSERT INTO dimx_players
                (world_id, name, player_id, password, is_bot, score, container_id, properties_json, items_json, console_json, created_at, updated_at)
            VALUES
                (:wid, :name, :pid, :pwd, :bot, :score, :cid, :props, :items, :console, :cat, :uat)
        ");
        $ins->execute([
            ':wid'     => $worldId,
            ':name'    => $name,
            ':pid'     => $playerId,
            ':pwd'     => $password,
            ':bot'     => $isBot,
            ':score'   => $score,
            ':cid'     => $containerId,
            ':props'   => $propsJson,
            ':items'   => $itemsJson,
            ':console' => $consoleJson,
            ':cat'     => $createdAt,
            ':uat'     => $updatedAt,
        ]);
        $newDbId = (int)$pdo->lastInsertId();
        if ($oldNumId > 0 && $newDbId > 0) {
            $idMap[$worldId][$oldNumId] = $newDbId;
        }
        $stats['players_imported']++;
    } catch (\PDOException $e) {
        fwrite(STDERR, "  [ERR] Failed importing player '{$name}' ({$base}): " . $e->getMessage() . "\n");
        $stats['errors']++;
    }
}

echo "  Players: {$stats['players_imported']} imported, {$stats['players_updated']} updated, {$stats['players_skipped']} skipped.\n";

// =========================================================================
// 2. Migrate player_prefs_<world>_<oldId>.json -> dimx_player_prefs
// =========================================================================
echo "\n[2/5] Migrating player preferences (player_prefs_*.json -> dimx_player_prefs)...\n";

$prefFiles = glob($dataDir . '/player_prefs_*.json') ?: [];
sort($prefFiles);

foreach ($prefFiles as $file) {
    $base = basename($file);
    $raw  = @file_get_contents($file);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        fwrite(STDERR, "  [WARN] Skipping unreadable JSON: {$base}\n");
        $stats['errors']++;
        continue;
    }

    $worldId  = trim((string)($data['world_id'] ?? ''));
    $oldId    = isset($data['player_id']) && is_numeric($data['player_id']) ? (int)$data['player_id'] : 0;
    if (($worldId === '' || $oldId <= 0) && preg_match('/^player_prefs_(.+)_(\d+)\.json$/', $base, $m)) {
        $worldId = $worldId !== '' ? $worldId : $m[1];
        $oldId   = $oldId > 0 ? $oldId : (int)$m[2];
    }
    if ($worldFilter !== null && $worldFilter !== '' && $worldId !== $worldFilter) {
        continue;
    }

    $targetDbId = $idMap[$worldId][$oldId] ?? 0;
    if ($targetDbId === 0) {
        fwrite(STDERR, "  [WARN] Orphaned prefs file (no matching player numeric_id={$oldId} in world={$worldId}): {$base}\n");
        $stats['prefs_orphaned']++;
        continue;
    }

    $email           = trim((string)($data['email'] ?? ''));
    $emailVerifiedAt = $normalizeDt($data['email_verified_at'] ?? null);
    $prefsJson       = json_encode(is_array($data['prefs'] ?? null) ? $data['prefs'] : [], JSON_UNESCAPED_UNICODE);
    $lastReadAt      = $normalizeDt($data['last_read_at'] ?? null);

    if ($dryRun) {
        echo "  [DRY-RUN] Would import prefs for world={$worldId}, old_id={$oldId} -> db_id={$targetDbId} (email='{$email}')\n";
        $stats['prefs_imported']++;
        continue;
    }

    $checkPref = $pdo->prepare("SELECT player_id FROM dimx_player_prefs WHERE player_id = :pid LIMIT 1");
    $checkPref->execute([':pid' => $targetDbId]);
    $prefExists = $checkPref->fetchColumn() !== false;

    if ($prefExists && !$overwrite) {
        $stats['prefs_skipped']++;
        continue;
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO dimx_player_prefs
                (player_id, world_id, email, email_verified_at, prefs_json, last_read_at)
            VALUES
                (:pid, :wid, :email, :ver, :prefs, :lread)
            ON DUPLICATE KEY UPDATE
                world_id          = VALUES(world_id),
                email             = VALUES(email),
                email_verified_at = VALUES(email_verified_at),
                prefs_json        = VALUES(prefs_json),
                last_read_at      = VALUES(last_read_at)
        ");
        $stmt->execute([
            ':pid'   => $targetDbId,
            ':wid'   => $worldId,
            ':email' => $email,
            ':ver'   => $emailVerifiedAt,
            ':prefs' => $prefsJson,
            ':lread' => $lastReadAt,
        ]);
        if ($prefExists) {
            $stats['prefs_updated']++;
        } else {
            $stats['prefs_imported']++;
        }
    } catch (\PDOException $e) {
        fwrite(STDERR, "  [ERR] Failed importing prefs {$base}: " . $e->getMessage() . "\n");
        $stats['errors']++;
    }
}

echo "  Prefs  : {$stats['prefs_imported']} imported, {$stats['prefs_updated']} updated, {$stats['prefs_skipped']} skipped, {$stats['prefs_orphaned']} orphaned.\n";

// =========================================================================
// 3. Migrate settings_<world>.json -> dimx_settings
// =========================================================================
echo "\n[3/5] Migrating world settings (settings_*.json -> dimx_settings)...\n";

$settingFiles = glob($dataDir . '/settings_*.json') ?: [];
sort($settingFiles);

foreach ($settingFiles as $file) {
    $base = basename($file);
    if (!preg_match('/^settings_(.+)\.json$/', $base, $m)) {
        continue;
    }
    $worldId = $m[1];
    if ($worldFilter !== null && $worldFilter !== '' && $worldId !== $worldFilter) {
        continue;
    }

    $raw  = @file_get_contents($file);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        fwrite(STDERR, "  [WARN] Skipping unreadable JSON: {$base}\n");
        $stats['errors']++;
        continue;
    }

    foreach ($data as $k => $v) {
        $keyStr = (string)$k;
        $valStr = is_scalar($v) || $v === null ? (string)$v : (string)json_encode($v, JSON_UNESCAPED_UNICODE);

        $chk = $pdo->prepare("SELECT 1 FROM dimx_settings WHERE world_id = :wid AND setting_key = :k LIMIT 1");
        $chk->execute([':wid' => $worldId, ':k' => $keyStr]);
        $exists = (bool)$chk->fetchColumn();

        if ($exists && !$overwrite) {
            $stats['settings_skipped']++;
            continue;
        }
        if ($dryRun) {
            $stats['settings_imported']++;
            continue;
        }

        $stmt = $pdo->prepare("
            INSERT INTO dimx_settings (world_id, setting_key, setting_value)
            VALUES (:wid, :k, :v)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        $stmt->execute([':wid' => $worldId, ':k' => $keyStr, ':v' => $valStr]);
        $stats['settings_imported']++;
    }
}

echo "  Settings: {$stats['settings_imported']} imported/updated, {$stats['settings_skipped']} skipped.\n";

// =========================================================================
// 4. Migrate goals_<world>.jsonl -> dimx_goals (Hall of Fame)
// =========================================================================
echo "\n[4/5] Migrating Hall of Fame goals (goals_*.jsonl -> dimx_goals)...\n";

$goalFiles = glob($dataDir . '/goals_*.jsonl') ?: [];
sort($goalFiles);

foreach ($goalFiles as $file) {
    $base = basename($file);
    if (!preg_match('/^goals_(.+)\.jsonl$/', $base, $m)) {
        continue;
    }
    $worldId = $m[1];
    if ($worldFilter !== null && $worldFilter !== '' && $worldId !== $worldFilter) {
        continue;
    }

    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $row = json_decode($line, true);
        if (!is_array($row)) {
            continue;
        }
        $pName = trim((string)($row['player_name'] ?? ''));
        if ($pName === '') {
            continue;
        }
        $score   = (int)($row['score'] ?? 0);
        $version = isset($row['world_version']) ? (string)$row['world_version'] : null;
        $msg     = isset($row['message']) ? (string)$row['message'] : null;
        $cat     = $normalizeDt($row['created_at'] ?? null) ?? date('Y-m-d H:i:s');

        $chk = $pdo->prepare("
            SELECT 1 FROM dimx_goals
            WHERE world_id = :wid AND player_name = :pn AND score = :sc AND created_at = :cat
            LIMIT 1
        ");
        $chk->execute([':wid' => $worldId, ':pn' => $pName, ':sc' => $score, ':cat' => $cat]);
        if ($chk->fetchColumn() !== false) {
            $stats['goals_skipped']++;
            continue;
        }

        if ($dryRun) {
            $stats['goals_imported']++;
            continue;
        }

        $ins = $pdo->prepare("
            INSERT INTO dimx_goals (world_id, player_name, score, world_version, message, created_at)
            VALUES (:wid, :pn, :sc, :ver, :msg, :cat)
        ");
        $ins->execute([
            ':wid' => $worldId,
            ':pn'  => $pName,
            ':sc'  => $score,
            ':ver' => $version,
            ':msg' => $msg,
            ':cat' => $cat,
        ]);
        $stats['goals_imported']++;
    }
}

echo "  Goals  : {$stats['goals_imported']} imported, {$stats['goals_skipped']} skipped.\n";

// =========================================================================
// 5. Migrate chat_<world>.jsonl -> dimx_messages
// =========================================================================
if ($skipChat) {
    echo "\n[5/5] Skipping chat history (--no-chat).\n";
} else {
    echo "\n[5/5] Migrating chat history (chat_*.jsonl -> dimx_messages)...\n";
    $chatFiles = glob($dataDir . '/chat_*.jsonl') ?: [];
    sort($chatFiles);

    foreach ($chatFiles as $file) {
        $base = basename($file);
        if (!preg_match('/^chat_(.+)\.jsonl$/', $base, $m)) {
            continue;
        }
        $worldId = $m[1];
        if ($worldFilter !== null && $worldFilter !== '' && $worldId !== $worldFilter) {
            continue;
        }

        $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            if (!is_array($row)) {
                continue;
            }
            $sender = trim((string)($row['sender'] ?? ''));
            $text   = (string)($row['text'] ?? '');
            if ($sender === '' || $text === '') {
                continue;
            }
            $recip = isset($row['recipient']) && $row['recipient'] !== '' ? (string)$row['recipient'] : null;
            $cat   = $normalizeDt($row['time'] ?? null) ?? date('Y-m-d H:i:s');

            $chk = $pdo->prepare("
                SELECT 1 FROM dimx_messages
                WHERE world_id = :wid AND sender_name = :snd AND message_text = :txt AND created_at = :cat
                LIMIT 1
            ");
            $chk->execute([':wid' => $worldId, ':snd' => $sender, ':txt' => $text, ':cat' => $cat]);
            if ($chk->fetchColumn() !== false) {
                $stats['chat_skipped']++;
                continue;
            }

            if ($dryRun) {
                $stats['chat_imported']++;
                continue;
            }

            $ins = $pdo->prepare("
                INSERT INTO dimx_messages (world_id, sender_name, recipient_name, message_text, created_at)
                VALUES (:wid, :snd, :rec, :txt, :cat)
            ");
            $ins->execute([
                ':wid' => $worldId,
                ':snd' => $sender,
                ':rec' => $recip,
                ':txt' => $text,
                ':cat' => $cat,
            ]);
            $stats['chat_imported']++;
        }
    }
    echo "  Chat   : {$stats['chat_imported']} imported, {$stats['chat_skipped']} skipped.\n";
}

echo "\n=== Migration " . ($dryRun ? 'Dry-Run ' : '') . "Complete (errors: {$stats['errors']}) ===\n";
if (!$dryRun) {
    echo "Note: Original files in {$dataDir} were kept untouched as a backup.\n";
    echo "      World state (world_<id>.bin) is automatically loaded on first request and saved into dimx_worlds.\n";
}
exit($stats['errors'] > 0 ? 1 : 0);
