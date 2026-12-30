<?php
declare(strict_types=1);

/**
 * maint.php
 *
 * DimensioneX Web Administration & Maintenance Page.
 * Allows checking/initializing MySQL database, managing saved player profiles,
 * and inspecting server diagnostics including lock state and chat.
 */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_name('DIMXMAINT_' . substr(sha1(realpath(__DIR__) ?: __DIR__), 0, 8));
    session_start();
}

require_once __DIR__ . '/autoload.php';

use Dimx\PersistenceManager;

$config      = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
$dbConfig    = $config['db'] ?? [];
$adminPasswd = (string)($config['adminPasswd'] ?? '');
$pm          = new PersistenceManager($dbConfig, __DIR__ . '/data');

$action          = $_POST['action'] ?? $_GET['action'] ?? '';
$inputPasswd     = (string)($_POST['adminPasswd'] ?? $_GET['adminPasswd'] ?? $_SESSION['adminPasswd'] ?? '');
$isAuthenticated = ($adminPasswd !== '' && hash_equals($adminPasswd, $inputPasswd));
$message         = '';
$messageType     = 'alert';
$scriptCode      = (string)($_POST['textarea'] ?? $_POST['code'] ?? '');

$createEngine = function () use ($pm, $config): \Dimx\GameEngine {
    $worldId   = trim((string)($_SERVER['DIMX_WORLD_ID'] ?? $_POST['world_id'] ?? $_GET['world_id'] ?? ($config['world_id'] ?? 'main')));
    $worldFile = $_SERVER['DIMX_WORLD_FILE'] ?? $_ENV['DIMX_WORLD_FILE'] ?? ($config['world_file'] ?? $config['default_world'] ?? null);
    if (empty($worldFile) || !file_exists($worldFile)) {
        if (file_exists(__DIR__ . '/world3net.dxw')) {
            $worldFile = __DIR__ . '/world3net.dxw';
        } elseif (file_exists(__DIR__ . '/../docs/dxw-examples/world3net.dxw')) {
            $worldFile = __DIR__ . '/../docs/dxw-examples/world3net.dxw';
        }
    }
    $baseUrl = $config['base_url'] ?? '';
    return new \Dimx\GameEngine($pm, $worldId, $worldFile, $baseUrl, $config);
};

if (!empty($action) && (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' || $action === 'snapshot')) {
    if (!$isAuthenticated) {
        $message     = "Access denied: incorrect or missing admin password. Please enter the valid admin password.";
        $messageType = 'err';
    } else {
        $_SESSION['adminPasswd'] = $inputPasswd;
        switch ($action) {
            case 'snapshot':
                $engine = $createEngine();
                $world  = $engine->loadOrSeedWorld();

                if (!headers_sent()) {
                    header('Content-Type: text/html; charset=UTF-8');
                }
                ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($world->name, ENT_QUOTES, 'UTF-8') ?> - Snapshot</title>
  <style>
    body {
      background: #0f172a;
      color: #f8fafc;
      font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", monospace;
      font-size: 13px;
      line-height: 1.5;
      margin: 0;
      padding: 24px;
    }
    a { color: #38bdf8; text-decoration: none; }
    a:hover { text-decoration: underline; }
    h1 { color: #38bdf8; font-size: 18px; margin-top: 24px; border-bottom: 1px solid #334155; padding-bottom: 4px; }
    ul { list-style-type: square; padding-left: 20px; }
    li { margin: 2px 0; }
    b { color: #e2e8f0; }
    .snapshot-container { max-width: 960px; margin: 0 auto; }
  </style>
</head>
<body>
<?= $world->htmlAdminSnapshot() ?>
</body>
</html>
                <?php
                if (!defined('DIMX_TESTING')) {
                    exit;
                }
                return;

            case 'init_db':
                if ($pm->isConnected()) {
                    $res     = $pm->initTables();
                    $message = $res ? "Database tables successfully initialized (all 4 tables)." : "Failed to initialize tables.";
                } else {
                    $message     = "Cannot initialize tables: MySQL is not connected.";
                    $messageType = 'err';
                }
                break;

            case 'clear_file_cache':
                $files = array_merge(
                    glob(__DIR__ . '/data/*.json') ?: [],
                    glob(__DIR__ . '/data/*.bin')  ?: [],
                    glob(__DIR__ . '/data/*.jsonl') ?: []
                );
                foreach ($files as $f) { @unlink($f); }
                $message = "Local file cache cleared (" . count($files) . " files removed).";
                break;

            case 'reset_world':
                $worldId = trim((string)($_SERVER['DIMX_WORLD_ID'] ?? $_POST['world_id'] ?? $_GET['world_id'] ?? ($config['world_id'] ?? 'main')));
                $purgePlayers = !empty($_POST['purge_players']);
                // Delete debug.log before world reset
                $debugLogFiles = array_unique([
                    __DIR__ . '/debug.log',
                    \Dimx\GameEngine::getSystemFolder() . '/debug.log',
                ]);
                foreach ($debugLogFiles as $logFile) {
                    if (file_exists($logFile)) {
                        @unlink($logFile);
                    }
                }

                $pm->resetWorld($worldId, $purgePlayers);
                $message = "The game world has been reset and all active player sessions have been invalidated. It will be re-seeded from server configuration on the next player connection.";
                break;

            case 'clear_chat':
                $worldId = trim((string)($_SERVER['DIMX_WORLD_ID'] ?? $_POST['world_id'] ?? $_GET['world_id'] ?? ($config['world_id'] ?? 'main')));
                if ($pm->isConnected()) {
                    try {
                        $pdo = $pm->getPdo();
                        $pdo->prepare("DELETE FROM dimx_messages WHERE world_id = :w")->execute([':w' => $worldId]);
                        $message = "Chat history cleared for the game world.";
                    } catch (\Throwable $e) {
                        $message     = "Error: " . $e->getMessage();
                        $messageType = 'err';
                    }
                } else {
                    $file = __DIR__ . "/data/chat_{$worldId}.jsonl";
                    if (file_exists($file)) { @unlink($file); }
                    $message = "Local chat history cleared.";
                }
                break;

            case 'reset_player_password':
                $worldId      = trim((string)($_SERVER['DIMX_WORLD_ID'] ?? $_POST['world_id'] ?? $_GET['world_id'] ?? ($config['world_id'] ?? 'main')));
                $targetPlayer = trim((string)($_POST['player_name'] ?? ''));
                $newPassword  = (string)($_POST['new_password'] ?? '');

                if ($targetPlayer === '') {
                    $message     = "Please enter a player nickname.";
                    $messageType = 'err';
                    break;
                }

                $newHash         = ($newPassword !== '') ? password_hash($newPassword, PASSWORD_DEFAULT) : '';
                $matchedName     = null;
                $matchedPlayerId = null;

                try {
                    if ($pm->isConnected()) {
                        $pdo  = $pm->getPdo();
                        $stmt = $pdo->prepare("
                            SELECT id, player_id, name
                            FROM dimx_players
                            WHERE world_id = :wid AND (player_id = :pid OR LOWER(name) = :pname)
                            LIMIT 1
                        ");
                        $stmt->execute([
                            ':wid'   => $worldId,
                            ':pid'   => $targetPlayer,
                            ':pname' => strtolower($targetPlayer),
                        ]);
                        $row = $stmt->fetch();
                        if (!$row) {
                            $message     = "Player \"{$targetPlayer}\" not found in world \"{$worldId}\".";
                            $messageType = 'err';
                            break;
                        }
                        $upd = $pdo->prepare("UPDATE dimx_players SET password = :pass, updated_at = updated_at WHERE id = :id");
                        $upd->execute([':pass' => $newHash, ':id' => $row['id']]);
                        $matchedName     = (string)$row['name'];
                        $matchedPlayerId = (string)$row['player_id'];
                    } else {
                        $foundFile = null;
                        $foundData = null;
                        foreach (glob(__DIR__ . "/data/player_{$worldId}_*.json") ?: [] as $pFile) {
                            $pData = json_decode((string)@file_get_contents($pFile), true);
                            if (!is_array($pData)) {
                                continue;
                            }
                            $pId   = (string)($pData['player_id'] ?? '');
                            $pName = (string)($pData['name'] ?? '');
                            if ($pId === $targetPlayer || strtolower($pName) === strtolower($targetPlayer) || strtolower($pId) === strtolower($targetPlayer)) {
                                $foundFile = $pFile;
                                $foundData = $pData;
                                break;
                            }
                        }
                        if ($foundFile === null) {
                            $message     = "Player \"{$targetPlayer}\" not found in local file storage for world \"{$worldId}\".";
                            $messageType = 'err';
                            break;
                        }
                        $foundData['password'] = $newHash;
                        file_put_contents($foundFile, json_encode($foundData, JSON_PRETTY_PRINT));
                        $matchedName     = (string)($foundData['name'] ?? $targetPlayer);
                        $matchedPlayerId = (string)($foundData['player_id'] ?? $targetPlayer);
                    }

                    // If the player is currently loaded in the live world, sync their in-memory password too
                    $liveSynced = false;
                    try {
                        $engine = $createEngine();
                        $syncLiveWorld = function () use ($pm, $worldId, $matchedPlayerId, $matchedName, $newHash): bool {
                            $world = $pm->loadWorld($worldId);
                            if ($world === null) {
                                return false;
                            }
                            $changed = false;
                            foreach ($world->characters as $char) {
                                if ($char instanceof \Dimx\Player && (
                                    $char->id === $matchedPlayerId
                                    || strtolower((string)$char->name) === strtolower($matchedName)
                                )) {
                                    $char->password = $newHash;
                                    $changed = true;
                                }
                            }
                            if ($changed) {
                                $pm->saveWorld($world);
                            }
                            return $changed;
                        };
                        $liveSynced = ($engine->pdo !== null && $engine->lock !== null)
                            ? (bool)$engine->lock->executeAtomic($engine->worldId, fn() => $syncLiveWorld())
                            : $syncLiveWorld();
                    } catch (\Throwable $e) {
                        // DB/file update already succeeded; live world sync is best-effort
                    }

                    if ($newPassword === '') {
                        $message = "Password cleared for player \"{$matchedName}\". They can choose a new password on their next login.";
                    } else {
                        $message = "Password updated for player \"{$matchedName}\".";
                    }
                    if ($liveSynced) {
                        $message .= " (Active in-world session synced.)";
                    }
                } catch (\Throwable $e) {
                    $message     = "Error resetting password: " . $e->getMessage();
                    $messageType = 'err';
                }
                break;

            case '_addcode':
                if (trim($scriptCode) === '') {
                    $message     = "Please enter SmallBasic script definitions (Event/Sub/Function) before submitting.";
                    $messageType = 'err';
                    break;
                }
                try {
                    $engine = $createEngine();
                    $runAddCode = function () use ($engine, $pm, $scriptCode): array {
                        $world  = $engine->loadOrSeedWorld(false);
                        $loader = new \Dimx\DxwLoader($engine->baseUrl, $engine->serverType);
                        $loaded = $loader->loadScriptCode($world, $scriptCode, 'console');
                        $pm->saveWorld($world);
                        return $loaded;
                    };
                    $loaded = ($engine->pdo !== null && $engine->lock !== null)
                        ? $engine->lock->executeAtomic($engine->worldId, fn() => $runAddCode())
                        : $runAddCode();
                    if (empty($loaded)) {
                        $message     = "No Event, Sub, or Function blocks were found in the submitted script.";
                        $messageType = 'err';
                    } else {
                        $message = "Script code loaded into running world (" . count($loaded) . " block(s): " . implode(', ', $loaded) . ").";
                    }
                } catch (\Throwable $e) {
                    $message     = "Error loading script: " . $e->getMessage();
                    $messageType = 'err';
                }
                break;

            case '_execute':
                if (trim($scriptCode) === '') {
                    $message     = "Please enter SmallBasic instructions to execute.";
                    $messageType = 'err';
                    break;
                }
                try {
                    $engine = $createEngine();
                    $runExecute = function () use ($engine, $pm, $scriptCode): string {
                        $world   = $engine->loadOrSeedWorld(false);
                        $wrapped = "Sub __ConsoleCommand\n" . $scriptCode . "\nEnd_Sub";
                        $loader  = new \Dimx\DxwLoader($engine->baseUrl, $engine->serverType);
                        $loader->loadScriptCode($world, $wrapped, 'console');
                        try {
                            $result = $world->fireEvent('__ConsoleCommand', $world, null, null, [], true);
                        } finally {
                            unset($world->events['__ConsoleCommand']);
                        }
                        $pm->saveWorld($world);
                        return \Dimx\Event::formatVarspaceValue($result, $world);
                    };
                    $resultStr = ($engine->pdo !== null && $engine->lock !== null)
                        ? $engine->lock->executeAtomic($engine->worldId, fn() => $runExecute())
                        : $runExecute();
                    $message = "SmallBasic instructions executed against running world. Result: " . $resultStr;
                } catch (\Throwable $e) {
                    $message     = "Error executing instructions: " . $e->getMessage();
                    $messageType = 'err';
                }
                break;
        }
    }
}

$diag       = $pm->checkConnection();
$savedFiles = array_merge(
    glob(__DIR__ . '/data/*.json')  ?: [],
    glob(__DIR__ . '/data/*.bin')   ?: [],
    glob(__DIR__ . '/data/*.jsonl') ?: []
);

// Row counts for diagnostics
$worlds   = $pm->countRows('dimx_worlds');
$players  = $pm->countRows('dimx_players');
$settings = $pm->countRows('dimx_settings');
$messages = $pm->countRows('dimx_messages');

// Active MySQL advisory locks (information_schema)
$activeLocks = [];
if ($pm->isConnected()) {
    try {
        $pdo  = $pm->getPdo();
        $stmt = $pdo->query("
            SELECT SUBSTRING_INDEX(LOCK_NAME, ':', 1) AS lock_name, LOCK_STATUS
            FROM performance_schema.metadata_locks
            WHERE LOCK_TYPE = 'USER LEVEL LOCK' AND LOCK_STATUS = 'GRANTED'
        ");
        $activeLocks = $stmt ? $stmt->fetchAll() : [];
    } catch (\Throwable $e) {
        $activeLocks = [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>DimensioneY Maintenance Console</title>
  <style>
    body{background:#0f172a;color:#f8fafc;font-family:ui-sans-serif,system-ui,sans-serif;margin:0;padding:24px}
    .maint-card{background:#1e293b;border:1px solid #334155;border-radius:8px;padding:20px;margin-bottom:20px;max-width:900px}
    .maint-card h3{margin-top:0;color:#38bdf8}
    .btn{background:#2563eb;color:#fff;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;font-weight:500}
    .btn:hover{background:#1d4ed8}
    .btn-danger{background:#dc2626}.btn-danger:hover{background:#b91c1c}
    .status-badge{display:inline-block;padding:4px 10px;border-radius:4px;font-weight:600;font-size:13px}
    .badge-ok{background:#065f46;color:#34d399}.badge-warn{background:#854d0e;color:#fde047}
    .alert{padding:12px;border-radius:6px;margin-bottom:16px;background:#1e40af;color:#dbeafe}
    .alert-err{background:#991b1b;color:#fecaca}
    table{width:100%;border-collapse:collapse;font-size:13px}
    th,td{padding:6px 10px;text-align:left;border-bottom:1px solid #334155}
    th{color:#94a3b8;text-transform:uppercase;font-size:11px;letter-spacing:.05em}
    input[type=text]{background:#0f172a;border:1px solid #475569;border-radius:4px;color:#f8fafc;padding:5px 8px;font-size:13px}
    .stat-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}
    .stat-box{background:#0f172a;border-radius:6px;padding:12px;text-align:center}
    .stat-num{font-size:28px;font-weight:700;color:#38bdf8}
    .stat-label{font-size:11px;color:#94a3b8;text-transform:uppercase;margin-top:4px}
  </style>
</head>
<body>
<div style="max-width:900px;margin:0 auto">

  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px">
    <h1 style="margin:0;font-size:22px">⚙ DimensioneY Maintenance Console</h1>
    <a href="multiplayer.php" class="btn" style="text-decoration:none;font-size:13px">▶ Return to Game</a>
  </div>

  <?php if (!empty($message)): ?>
    <div class="alert <?= $messageType === 'err' ? 'alert-err' : '' ?>"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>

  <!-- Admin Authentication Card -->
  <div class="maint-card" style="border-left:4px solid #38bdf8">
    <h3>🔑 Administrator Authentication</h3>
    <p style="font-size:13px;color:#94a3b8">Enter the <code>adminPasswd</code> configured in <code>config.php</code> to authorize world reset and maintenance operations.</p>
    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
      <label for="adminPasswd" style="font-size:13px;font-weight:600">Admin Password:</label>
      <input type="password" id="adminPasswd" name="adminPasswd" value="<?= htmlspecialchars($inputPasswd) ?>" placeholder="Enter admin password…" style="padding:6px 10px;background:#0f172a;border:1px solid #475569;border-radius:4px;color:#fff;font-size:14px;width:240px" oninput="updateAllFormPasswords(this.value)" />
      <?php if ($isAuthenticated): ?>
        <span class="status-badge badge-ok">✔ Authenticated</span>
      <?php else: ?>
        <span class="status-badge badge-warn">🔒 Authentication Required</span>
      <?php endif; ?>
    </div>
  </div>

  <!-- World management -->
  <div class="maint-card">
    <h3>🌍 World Management</h3>
    <p style="font-size:13px;color:#94a3b8">Reset (restart) the game world. On the next player connection, the authoritative state will be re-seeded from the server's configured definition file. All active player sessions will be invalidated (players forced to log in fresh), while saved player profiles in <code>dimx_players</code> are preserved unless purged.</p>
    <form method="POST" onsubmit="return confirmAction(this, 'Reset the game world? All in-game state will be lost and players will be logged out.')">
      <input type="hidden" name="action" value="reset_world" />
      <input type="hidden" name="adminPasswd" class="form-admin-passwd" value="<?= htmlspecialchars($inputPasswd) ?>" />
      <div style="margin-bottom:10px">
        <label style="font-size:13px;color:#cbd5e1;cursor:pointer">
          <input type="checkbox" name="purge_players" value="1" onchange="if(this.checked && !confirm('WARNING: Selecting this option will permanently delete ALL player accounts, credentials, and saved profiles from dimx_players when you reset the world. Are you sure?')) this.checked=false;" /> Also purge all player accounts and credentials
        </label>
      </div>
      <button type="submit" class="btn btn-danger">🔄 Reset Game World</button>
    </form>
  </div>

  <!-- System Snapshot -->
  <div class="maint-card">
    <h3>📸 System Snapshot</h3>
    <p style="font-size:13px;color:#94a3b8">Generate a full runtime text snapshot of the game engine and world (rooms, characters, items, links, events, panels, and properties).</p>
    <form method="POST" onsubmit="return syncPasswd(this)">
      <input type="hidden" name="action" value="snapshot" />
      <input type="hidden" name="adminPasswd" class="form-admin-passwd" value="<?= htmlspecialchars($inputPasswd) ?>" />
      <button type="submit" class="btn">📸 Generate System Snapshot</button>
    </form>
  </div>

  <!-- SmallBasic Console (_execute / _addcode) -->
  <div class="maint-card">
    <h3>💻 SmallBasic Console</h3>
    <p style="font-size:13px;color:#94a3b8">Run SmallBasic instructions directly against the running world (<code>_execute</code>, wrapped in a temporary <code>Sub __ConsoleCommand</code>) or load/replace <code>Event</code>/<code>Sub</code>/<code>Function</code> definitions (<code>_addcode</code>). Changes are persisted immediately.</p>
    <form method="POST" onsubmit="return syncPasswd(this)">
      <input type="hidden" name="adminPasswd" class="form-admin-passwd" value="<?= htmlspecialchars($inputPasswd) ?>" />
      <textarea name="textarea" rows="8" placeholder="Example (_execute):&#10;apple.Value = 42&#10;Return apple.Value&#10;&#10;Example (_addcode):&#10;Sub myHelper&#10;  $WORLD.debugFlag = 1&#10;End_Sub" style="width:100%;box-sizing:border-box;background:#0f172a;border:1px solid #475569;border-radius:4px;color:#f8fafc;padding:10px;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:13px;line-height:1.45;resize:vertical;margin-bottom:10px"><?= htmlspecialchars($scriptCode, ENT_QUOTES, 'UTF-8') ?></textarea>
      <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button type="submit" name="action" value="_execute" class="btn">▶ Execute Instructions (_execute)</button>
        <button type="submit" name="action" value="_addcode" class="btn" style="background:#475569">📥 Enter Script (_addcode)</button>
      </div>
    </form>
  </div>

  <!-- Player Password Reset -->
  <div class="maint-card">
    <h3>👤 Player Password Reset</h3>
    <p style="font-size:13px;color:#94a3b8">Reset a saved player's password in <code>dimx_players</code>. Leave <strong>New Password</strong> blank to clear the password so the player can set a new one on their next login.</p>
    <form method="POST" onsubmit="return confirmPasswordReset(this)">
      <input type="hidden" name="action" value="reset_player_password" />
      <input type="hidden" name="adminPasswd" class="form-admin-passwd" value="<?= htmlspecialchars($inputPasswd) ?>" />
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
        <input type="text" name="player_name" placeholder="Player nickname…" required style="width:200px" />
        <input type="password" name="new_password" placeholder="New password (blank = clear)" style="padding:5px 8px;background:#0f172a;border:1px solid #475569;border-radius:4px;color:#f8fafc;font-size:13px;width:230px" />
        <button type="submit" class="btn">🔑 Reset Password</button>
      </div>
    </form>
  </div>

  <!-- Chat management -->
  <div class="maint-card">
    <h3>💬 Chat Management</h3>
    <p style="font-size:13px;color:#94a3b8">Clear the world chat log history.</p>
    <form method="POST" onsubmit="return confirmAction(this, 'Clear all chat messages for the world?')">
      <input type="hidden" name="action" value="clear_chat" />
      <input type="hidden" name="adminPasswd" class="form-admin-passwd" value="<?= htmlspecialchars($inputPasswd) ?>" />
      <button type="submit" class="btn btn-danger">Clear Chat History</button>
    </form>
  </div>

  <!-- Local file cache -->
  <div class="maint-card">
    <h3>📂 Local File Cache</h3>
    <p style="font-size:14px;color:#94a3b8">Found <?= count($savedFiles) ?> files in <code>php/data/</code> (used as fallback when MySQL is unavailable).</p>
    <?php if (!empty($savedFiles)): ?>
      <ul style="font-size:12px;color:#cbd5e1;font-family:monospace;max-height:180px;overflow-y:auto">
        <?php foreach ($savedFiles as $file): ?>
          <li><?= htmlspecialchars(basename($file)) ?> (<?= number_format(filesize($file)) ?> B)</li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <form method="POST" style="margin-top:10px"
          onsubmit="return confirmAction(this, 'Erase all local cache files?')">
      <input type="hidden" name="action" value="clear_file_cache" />
      <input type="hidden" name="adminPasswd" class="form-admin-passwd" value="<?= htmlspecialchars($inputPasswd) ?>" />
      <button type="submit" class="btn btn-danger">Clear Local File Cache</button>
    </form>
  </div>

  <!-- Storage diagnostics -->
  <div class="maint-card">
    <h3>Storage &amp; Database</h3>
    <p>
      Status:
      <?php if ($diag['connected']): ?>
        <span class="status-badge badge-ok">✔ <?= $diag['type'] ?></span>
      <?php else: ?>
        <span class="status-badge badge-warn">⚠ <?= $diag['type'] ?></span>
      <?php endif; ?>
    </p>
    <p style="font-size:14px;color:#94a3b8"><?= htmlspecialchars($diag['message']) ?></p>

    <?php if ($diag['connected']): ?>
    <!-- Row count stats -->
    <div class="stat-grid" style="margin:16px 0">
      <div class="stat-box"><div class="stat-num">Active</div><div class="stat-label">Single World</div></div>
      <div class="stat-box"><div class="stat-num"><?= $players >= 0 ? $players : '?' ?></div><div class="stat-label">Players</div></div>
      <div class="stat-box"><div class="stat-num"><?= $settings >= 0 ? $settings : '?' ?></div><div class="stat-label">Settings</div></div>
      <div class="stat-box"><div class="stat-num"><?= $messages >= 0 ? $messages : '?' ?></div><div class="stat-label">Chat Messages</div></div>
    </div>
    <?php endif; ?>

    <form method="POST" style="display:inline" onsubmit="return syncPasswd(this)">
      <input type="hidden" name="action" value="init_db" />
      <input type="hidden" name="adminPasswd" class="form-admin-passwd" value="<?= htmlspecialchars($inputPasswd) ?>" />
      <button type="submit" class="btn">Initialize / Upgrade MySQL Tables</button>
    </form>
  </div>

  <!-- Active world locks -->
  <div class="maint-card">
    <h3>🔐 Active World Locks</h3>
    <?php if (empty($activeLocks)): ?>
      <p style="color:#64748b;font-size:14px">No world locks currently held. (Requires performance_schema access.)</p>
    <?php else: ?>
      <table>
        <tr><th>Lock Name</th><th>Status</th></tr>
        <?php foreach ($activeLocks as $lk): ?>
          <tr>
            <td><?= htmlspecialchars($lk['lock_name'] ?? '') ?></td>
            <td><?= htmlspecialchars($lk['LOCK_STATUS'] ?? '') ?></td>
          </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>
  </div>


</div>

<script>
  function updateAllFormPasswords(val) {
    document.querySelectorAll('.form-admin-passwd').forEach(function(el) {
      el.value = val;
    });
  }

  function syncPasswd(form) {
    var pwdInput = document.getElementById('adminPasswd');
    var pwd = pwdInput ? pwdInput.value : '';
    var hidden = form.querySelector('.form-admin-passwd');
    if (hidden) hidden.value = pwd;
    if (!pwd) {
      alert('Please enter the admin password first.');
      if (pwdInput) pwdInput.focus();
      return false;
    }
    return true;
  }

  function confirmAction(form, msg) {
    if (!syncPasswd(form)) return false;
    return confirm(msg) && (!form.querySelector('input[name="purge_players"]:checked') || confirm('FINAL CONFIRMATION: Are you absolutely sure you want to PERMANENTLY DELETE all player accounts and saved profiles from dimx_players? This cannot be undone!'));
  }

  function confirmPasswordReset(form) {
    if (!syncPasswd(form)) return false;
    var nick = (form.querySelector('input[name="player_name"]').value || '').trim();
    var newPwd = form.querySelector('input[name="new_password"]').value || '';
    if (!nick) {
      alert('Please enter a player nickname.');
      return false;
    }
    var msg = newPwd === ''
      ? 'Clear the password for player "' + nick + '" so they can set a new one on next login?'
      : 'Set a new password for player "' + nick + '"?';
    return confirm(msg);
  }
</script>
</body>
</html>
