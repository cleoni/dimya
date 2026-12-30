<?php
declare(strict_types=1);

namespace Dimx;

/**
 * UIhtml
 *
 * Full HTML / graphical web client presentation layer for human players.
 * Renders the room scene images, entity tags, action console, player command panel,
 * inventory controls, live chat, and directional exit buttons.
 */
class UIhtml extends UI
{
    public function __construct(
        ?Player $player = null,
        ?GameEngine $engine = null,
        bool $sounds = false,
        bool $music = false
    ) {
        $this->type = 'html';
        $this->player = $player;
        $this->engine = $engine;
        $this->sounds = $sounds;
        $this->audioSupport = $sounds;
        $this->music = $music;
        $this->musicSupport = $music;
    }

    public function __sleep(): array
    {
        return ['type', 'sounds', 'audioSupport', 'music', 'musicSupport'];
    }

    /**
     * Compute horizontal viewport scaling factor (factorx) for properly displaying
     * the scene and onscreen objects.
     */
    public function getFactorX(?Player $player = null, ?World $world = null): float
    {
        $p = $player ?? $this->player;
        $w = $world ?? $p?->world ?? ($this->engine ? $this->engine->loadOrSeedWorld() : null);
        $worldWidth = ($w && $w->screenwidth > 0) ? $w->screenwidth : 800;
        $width = ($p && $p->screenWidth > 0) ? $p->screenWidth : 800;
		
		// Cap at 1024 (otherwise we loose space below the scene on PC screens)
		if ($width > 1024) {$width = 1024;}

        return (float)($width / $worldWidth);
    }

    /**
     * Render the login form for human players.
     */
    public function renderLogin(?string $errorMessage = null, ?string $defaultUsername = null, ?string $selectedSkin = null, bool $sounds = true, bool $music = true, bool $showRecoveryLink = false): void
    {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        $valUser = htmlspecialchars($defaultUsername ?? '');
        $world = $this->player?->world ?? ($this->engine ? $this->engine->loadOrSeedWorld() : null);
        $skinsList = (!empty($world?->skins) && is_array($world->skins))
            ? $world->skins
            : ['default' => new Skin('default', 'Default')];

        $worldName    = (string)($world?->getProperty('NAME') ?? $world?->getProperty('name') ?? $world?->name ?? 'DimensioneX');
        if ($worldName === '') {
            $worldName = 'DimensioneX';
        }
        $worldVersion = (string)($world?->getProperty('VERSION') ?? $world?->getProperty('version') ?? $world?->version ?? '');
        $worldAuthor  = (string)($world?->getProperty('AUTHOR') ?? $world?->getProperty('author') ?? $world?->author ?? '');
        $worldSite    = (string)($world?->getProperty('SITE') ?? $world?->getProperty('site') ?? $world?->site ?? '');
        $worldLogoSrc = (string)($world?->getProperty('GUI.LOGOSRC') ?? $world?->getProperty('LOGOSRC') ?? $world?->getProperty('logoSrc') ?? $world?->logoSrc ?? '');
        $frontpageText = (string)($world?->getProperty('frontpagetext') ?? '');
        ?>
        <!DOCTYPE html>
        <html lang="<?= htmlspecialchars(I18n::getHtmlLang()) ?>">
        <head>
          <meta charset="UTF-8">
          <meta name="viewport" content="width=device-width, initial-scale=1.0">
          <title><?= htmlspecialchars(I18n::t('%s — Login', $worldName)) ?></title>
          <style>
            body{background:#0f172a;color:#f8fafc;font-family:system-ui,-apple-system,sans-serif;margin:0;min-height:100vh;position:relative}
            .login-bg-layer{position:fixed;top:0;left:0;width:100%;z-index:0;pointer-events:none;overflow:hidden}
            .login-bg-layer img{width:100%;height:auto;display:block}
            .login-layer{position:relative;z-index:1;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px 16px;box-sizing:border-box}
            .box{background:rgba(30,41,59,0.92);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);padding:36px 40px;border-radius:12px;border:1px solid #334155;width:360px;max-width:100%;box-shadow:0 10px 25px rgba(0,0,0,0.5);box-sizing:border-box}
            .world-header{text-align:center;margin-bottom:8px}
            .world-name{font-size:28px;font-weight:700;color:#38bdf8;line-height:1.2}
            .world-author{font-size:14px;color:#cbd5e1;font-weight:500}
            .world-version{font-size:13px;color:#94a3b8}
            .world-site a{font-size:13px;color:#60a5fa;text-decoration:underline;word-break:break-all}
            .world-site a:hover{color:#93c5fd}
            h2{margin:0 0 8px;color:#38bdf8}
            p.sub{margin:0 0 18px;font-size:13px;color:#94a3b8}
            .err{background:rgba(239,68,68,0.15);border:1px solid #ef4444;color:#fca5a5;padding:10px 12px;border-radius:6px;font-size:13px;margin-bottom:16px}
            label{display:block;font-size:12px;color:#cbd5e1;font-weight:600;margin-bottom:6px;text-transform:uppercase;letter-spacing:0.5px}
            input[type="text"],input[type="password"],select{width:100%;padding:10px 12px;background:#0f172a;border:1px solid #475569;border-radius:6px;color:#f8fafc;font-size:14px;box-sizing:border-box;margin-bottom:16px}
            input[type="text"]:focus,input[type="password"]:focus,select:focus{outline:none;border-color:#38bdf8;box-shadow:0 0 0 2px rgba(56,189,248,0.25)}
            .checkbox-row{display:flex;gap:20px;margin-bottom:16px;align-items:center}
            .checkbox-item{display:flex;align-items:center;gap:8px}
            .checkbox-item input[type="checkbox"]{width:16px;height:16px;margin:0;cursor:pointer;accent-color:#2563eb}
            .checkbox-item label{margin:0;cursor:pointer;display:inline}
            button{width:100%;padding:11px;background:#2563eb;color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer;font-size:14px;transition:background 0.2s}
            button:hover{background:#1d4ed8}
            .hint{font-size:11px;color:#64748b;margin-top:14px;text-align:center;line-height:1.4}
            .hof-row{margin-top:14px;display:grid;grid-template-columns:1fr auto 1fr;align-items:center;gap:8px}
            .hof-btn{display:inline-flex;align-items:center;gap:5px;padding:5px 10px;background:#0f172a;border:1px solid #475569;border-radius:6px;color:#cbd5e1;font-size:12px;font-weight:500;text-decoration:none;transition:border-color 0.2s,color 0.2s;justify-self:start}
            .hof-btn-icon{padding:4px 7px;font-size:13px;line-height:1;justify-self:center}
            .hof-btn-right{justify-self:end}
            .hof-btn:hover{border-color:#38bdf8;color:#f8fafc}
          </style>
        </head>
        <body>
          <?php if ($worldLogoSrc !== ''): ?>
            <div class="login-bg-layer">
              <img src="<?= htmlspecialchars($worldLogoSrc) ?>" alt="<?= htmlspecialchars($worldName) ?>" />
            </div>
          <?php endif; ?>
          <div class="login-layer">
            <div class="box">
              <div class="world-header">
                <div class="world-name"><?php if ($worldSite !== ''){ ?>
				<a href="<?= htmlspecialchars($worldSite) ?>" target="_blank" style="color:#ff6;" rel="noopener noreferrer"><?php } ?><?= htmlspecialchars($worldName) ?><?php if ($worldSite !== ''){ ?></a><?php } ?></div>
                <br>
                <?php if ($worldAuthor !== ''): ?>
                  <span class="world-author"><?= htmlspecialchars(I18n::t('by %s', $worldAuthor)) ?></span><br>
                <?php endif; ?>
                <?php if ($worldVersion !== ''): ?>
                  <span class="world-version"><?= htmlspecialchars(I18n::t('ver. %s', $worldVersion)) ?></span><br>
                <?php endif; ?>
              </div>
              <br>
              <?php if ($frontpageText !== ''): ?>
                <p class="sub"><?= $frontpageText ?></p>
              <?php else: ?>
                <h2><?= htmlspecialchars(I18n::t('Enter the World')) ?></h2>
                <p class="sub"><?= htmlspecialchars(I18n::t('Log in with your nickname or create a new account.')) ?></p>
              <?php endif; ?>
              <?php if (!empty($errorMessage)): ?>
                <div class="err">
                  <?= htmlspecialchars($errorMessage) ?>
                  <?php if ($showRecoveryLink): ?>
                    <?php
                      $recoverHref = 'mail.php?action=recover';
                      if (!empty($defaultUsername)) {
                          $recoverHref .= '&username=' . rawurlencode($defaultUsername);
                      }
                    ?>
                    <div style="margin-top:8px;"><a href="<?= htmlspecialchars($recoverHref, ENT_QUOTES, 'UTF-8') ?>" style="color:#93c5fd;text-decoration:underline;font-weight:600;"><?= htmlspecialchars(I18n::t('Forgot your password? Recover it here')) ?></a></div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <form method="POST">
                <input type="hidden" name="width" id="clientWidth" value="1280">
                <input type="hidden" name="height" id="clientHeight" value="800">

                <label for="username"><?= htmlspecialchars(I18n::t('Nickname')) ?></label>
                <input type="text" id="username" name="username" placeholder="<?= htmlspecialchars(I18n::t('Your nickname…')) ?>" required autofocus maxlength="32" value="<?= $valUser ?>" />

                <label for="password"><?= htmlspecialchars(I18n::t('Password')) ?></label>
                <input type="password" id="password" name="password" placeholder="<?= htmlspecialchars(I18n::t('Your password…')) ?>" required />

                <div class="checkbox-row">
                  <div class="checkbox-item">
                    <input type="checkbox" id="sounds" name="sounds" value="1"<?= $sounds ? ' checked' : '' ?> />
                    <label for="sounds"><?= htmlspecialchars(I18n::t('Sounds')) ?></label>
                  </div>
                  <div class="checkbox-item">
                    <input type="checkbox" id="music" name="music" value="1"<?= $music ? ' checked' : '' ?> />
                    <label for="music"><?= htmlspecialchars(I18n::t('Music')) ?></label>
                  </div>
                </div>

                <label for="skin"><?= htmlspecialchars(I18n::t('Skin')) ?></label>
                <select id="skin" name="skin">
                  <?php foreach ($skinsList as $sk): ?>
                    <?php $isSelected = ($selectedSkin !== null && $selectedSkin !== '') && (strcasecmp($sk->id, $selectedSkin) === 0 || strcasecmp($sk->name, $selectedSkin) === 0); ?>
                    <option value="<?= htmlspecialchars($sk->id) ?>"<?= $isSelected ? ' selected' : '' ?>><?= htmlspecialchars($sk->name) ?></option>
                  <?php endforeach; ?>
                </select>

                <button type="submit"><?= htmlspecialchars(I18n::t('Play')) ?></button>
              </form>
              <script>
                (function() {
                  var w = window.innerWidth || (window.screen ? window.screen.width : 0);
                  var h = window.innerHeight || (window.screen ? window.screen.height : 0);
                  if (w > 0) document.getElementById('clientWidth').value = w;
                  if (h > 0) document.getElementById('clientHeight').value = h;
                })();
              </script>
              <div class="hint"><?= htmlspecialchars(I18n::t('If the nickname does not exist, an account will be created automatically.')) ?></div>
			  <div class="hint credits"><?= I18n::t('Powered by %s', '<a target="_blank" href="https://www.dimensionex.net/news/dimensioney/">DimensioneY</a>') ?></div>
              <div class="hof-row">
                <a class="hof-btn" href="multiplayer.php?view=hof">&#x1F3C6; <?= htmlspecialchars(I18n::t('Hall of Fame')) ?></a>
                <a class="hof-btn hof-btn-icon" href="multiplayer.php?view=players&amp;format=extended" title="<?= htmlspecialchars(I18n::t("who's there?")) ?>" aria-label="<?= htmlspecialchars(I18n::t("who's there?")) ?>">&#x1F464;</a>
                <?php if (!empty($world?->getChartAttributes())): ?>
                  <a class="hof-btn hof-btn-right" href="multiplayer.php?view=charts">&#x1F4CA; <?= htmlspecialchars(I18n::t('Charts')) ?></a>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </body>
        </html>
        <?php
    }

    /**
     * Render an error page.
     */
    public function renderError(string $message, int $statusCode = 400): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: text/html; charset=utf-8');
        }
        ?>
        <!DOCTYPE html>
        <html lang="<?= htmlspecialchars(I18n::getHtmlLang()) ?>">
        <head>
          <meta charset="UTF-8">
          <title><?= htmlspecialchars(I18n::t('DimensioneX — Error')) ?></title>
          <style>
            body{background:#0f172a;color:#f8fafc;font-family:system-ui;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
            .box{background:#1e293b;padding:30px;border-radius:8px;border:1px solid #ef4444;max-width:400px;text-align:center}
            h3{color:#f87171;margin-top:0}
            a{color:#38bdf8;text-decoration:none}
          </style>
        </head>
        <body>
          <div class="box">
            <h3><?= htmlspecialchars(I18n::t('Notice')) ?></h3>
            <p><?= htmlspecialchars($message) ?></p>
            <p><a href="multiplayer.php"><?= htmlspecialchars(I18n::t('Back to Game')) ?></a></p>
          </div>
        </body>
        </html>
        <?php
    }

    /**
     * Render the connected players view (multiplayer.php?view=players).
     *
     * In standard view, outputs how many players are connected (or "Server up!" if none).
     * In extended view (format=extended), also lists player names and their current rooms.
     */
    public function renderPlayers(World $world, string $format = '', ?Skin $skin = null): void
    {
        $skin = $skin ?? $world->defaultSkin ?? new Skin();
        $activePlayers = [];
        $seen = [];
        foreach ($world->players as $p) {
            if ($p instanceof Player) {
                $key = $p->id !== '' ? $p->id : $p->getName();
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $activePlayers[] = $p;
                }
            }
        }
        $s = count($activePlayers);

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }

        echo "<!DOCTYPE HTML PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\" \"http://www.w3.org/TR/html4/loose.dtd\">\n";
        echo "<html>\n<head>\n";
        echo "<meta charset=\"utf-8\">\n";
        echo "<title>" . htmlspecialchars(I18n::t('%s - Players', $world->getName()), ENT_QUOTES, 'UTF-8') . "</title>\n";
        if (!empty($skin->stylesheet)) {
            echo "<link rel=\"stylesheet\" type=\"text/css\" href=\"" . htmlspecialchars($skin->stylesheet, ENT_QUOTES, 'UTF-8') . "\" />\n";
        }
        echo $skin->toHtml() . "\n";
        echo "</head>\n<body ";
        echo "bgcolor=\"" . htmlspecialchars($skin->bodyBgColor, ENT_QUOTES, 'UTF-8') . "\" ";
        if (!empty($skin->bodyBackground)) {
            echo "background=\"" . htmlspecialchars($skin->bodyBackground, ENT_QUOTES, 'UTF-8') . "\" ";
        }
        echo "style=\"font-family: tahoma,Helvetica;font-size:10pt\" >\n";

        if ($s > 0) {
            echo htmlspecialchars(I18n::t('%d players', $s), ENT_QUOTES, 'UTF-8') . "\n";
        } else {
            echo htmlspecialchars(I18n::t('Server up!'), ENT_QUOTES, 'UTF-8') . "\n";
        }

        if (strcasecmp($format, 'extended') === 0) {
            echo "<br/><br/>\n";
            foreach ($activePlayers as $x) {
                $c = $x->container;
                $playerName = htmlspecialchars($x->getName(), ENT_QUOTES, 'UTF-8');
                if ($c === null) {
                    echo I18n::t('<b>%s</b> is in NOWHERE', $playerName) . "<br/>\n";
                } else {
                    $roomName = htmlspecialchars($c->getName(), ENT_QUOTES, 'UTF-8');
                    echo I18n::t('<b>%1$s</b> is in %2$s', $playerName, $roomName) . "<br/>\n";
                }
            }
        }

        echo "</body>\n</html>\n";
    }

    /**
     * Render the Hall of Fame view (multiplayer.php?view=hof).
     * Prints Name of the World and goal events sorted from latest to oldest with
     * date, player name, world version and goal message.
     */
    public function renderHof(World $world, array $goals = [], string $format = '', ?Skin $skin = null): void
    {
        $skin = $skin ?? $world->defaultSkin ?? new Skin();
        $worldName = htmlspecialchars($world->getName(), ENT_QUOTES, 'UTF-8');
        $worldVer  = htmlspecialchars((string)($world->version ?? ''), ENT_QUOTES, 'UTF-8');

        // Ensure latest to oldest date sorting
        usort($goals, function ($a, $b) {
            $timeA = strtotime((string)($a['created_at'] ?? $a['date'] ?? ''));
            $timeB = strtotime((string)($b['created_at'] ?? $b['date'] ?? ''));
            if ($timeA === $timeB) {
                return ((int)($b['goal_id'] ?? 0)) <=> ((int)($a['goal_id'] ?? 0));
            }
            return $timeB <=> $timeA;
        });

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }

        echo "<!DOCTYPE HTML PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\" \"http://www.w3.org/TR/html4/loose.dtd\">\n";
        echo "<html>\n<head>\n";
        echo "<meta charset=\"utf-8\">\n";
        echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n";
        echo "<title>" . htmlspecialchars(I18n::t('%s - Hall of Fame', $world->getName()), ENT_QUOTES, 'UTF-8') . "</title>\n";
        if (!empty($skin->stylesheet)) {
            echo "<link rel=\"stylesheet\" type=\"text/css\" href=\"" . htmlspecialchars($skin->stylesheet, ENT_QUOTES, 'UTF-8') . "\" />\n";
        }
        echo $skin->toHtml() . "\n";
        echo "<style>\n";
        echo ".hof-table{border-collapse:collapse;width:100%;max-width:850px;}\n";
        echo ".hof-table th,.hof-table td{padding:8px;vertical-align:top;}\n";
        echo ".hof-date{white-space:nowrap;}\n";
        echo ".dimx-back-btn{display:inline-block;padding:7px 14px;background:#0284c7;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;}\n";
        echo ".dimx-back-btn:hover{background:#0369a1;}\n";
        echo "@media (max-width: 640px){\n";
        echo "  .hof-table,.hof-table thead,.hof-table tbody{display:block;width:100%;border:none;}\n";
        echo "  .hof-table thead tr{display:grid;grid-template-columns:auto 1fr auto;border:1px solid #64748b;border-bottom:2px solid #64748b;}\n";
        echo "  .hof-table thead th{border:none;padding:6px 8px;}\n";
        echo "  .hof-table thead th.hof-msg{display:none;}\n";
        echo "  .hof-table tbody tr{display:grid;grid-template-columns:auto 1fr auto;border:1px solid #64748b;border-top:none;}\n";
        echo "  .hof-table tbody td{border:none;padding:6px 8px;}\n";
        echo "  .hof-table tbody td.hof-date{white-space:normal;font-size:9pt;opacity:0.85;}\n";
        echo "  .hof-table tbody td.hof-ver{text-align:right;font-size:9pt;opacity:0.85;}\n";
        echo "  .hof-table tbody td.hof-msg{grid-column:1 / -1;border-top:1px dashed rgba(100,116,139,0.45);padding:6px 8px 8px 8px;word-break:break-word;}\n";
        echo "}\n";
        echo "</style>\n";
        echo "</head>\n<body ";
        echo "bgcolor=\"" . htmlspecialchars($skin->bodyBgColor, ENT_QUOTES, 'UTF-8') . "\" ";
        if (!empty($skin->bodyBackground)) {
            echo "background=\"" . htmlspecialchars($skin->bodyBackground, ENT_QUOTES, 'UTF-8') . "\" ";
        }
        echo "style=\"font-family: tahoma,Helvetica,Arial,sans-serif;font-size:10pt;padding:20px;\" >\n";

        echo "<h2>" . $worldName . "</h2>\n";
        if ($worldVer !== '') {
            echo "<p style=\"color:#64748b;margin-top:-6px;\">" . htmlspecialchars(I18n::t('version %s', (string)($world->version ?? '')), ENT_QUOTES, 'UTF-8') . "</p>\n";
        }
        echo "<h3>" . htmlspecialchars(I18n::t('Hall of Fame'), ENT_QUOTES, 'UTF-8') . "</h3>\n";

        if (empty($goals)) {
            echo "<p><b>" . htmlspecialchars(I18n::t('Nobody was able to finish this game yet.'), ENT_QUOTES, 'UTF-8') . "</b></p>\n";
        } else {
            echo "<table border=\"1\" cellpadding=\"6\" cellspacing=\"0\" class=\"hof-table\">\n";
            echo "<thead>\n<tr style=\"text-align:left;\">\n";
            echo "<th class=\"hof-date\">" . htmlspecialchars(I18n::t('Date'), ENT_QUOTES, 'UTF-8') . "</th>\n";
            echo "<th class=\"hof-player\">" . htmlspecialchars(I18n::t('Player'), ENT_QUOTES, 'UTF-8') . "</th>\n";
            echo "<th class=\"hof-ver\">" . htmlspecialchars(I18n::t('Version'), ENT_QUOTES, 'UTF-8') . "</th>\n";
            echo "<th class=\"hof-msg\">" . htmlspecialchars(I18n::t('Message'), ENT_QUOTES, 'UTF-8') . "</th>\n";
            echo "</tr>\n</thead>\n<tbody>\n";

            foreach ($goals as $g) {
                $dateStr    = (string)($g['created_at'] ?? $g['date'] ?? '');
                $playerName = (string)($g['player_name'] ?? 'Unknown');
                $verStr     = (string)($g['world_version'] ?? '—');
                $msgStr     = (string)($g['message'] ?? '—');

                echo "<tr>\n";
                echo "<td class=\"hof-date\">" . $dateStr . "</td>\n";
                echo "<td class=\"hof-player\"><b>" . $playerName . "</b></td>\n";
                echo "<td class=\"hof-ver\">" . $verStr . "</td>\n";
                echo "<td class=\"hof-msg\">" . $msgStr . "</td>\n";
                echo "</tr>\n";
            }

            echo "</tbody>\n</table>\n";
        }

        echo "<p style=\"margin-top:20px;\"><a class=\"dimx-back-btn\" href=\"multiplayer.php\">&laquo; " . htmlspecialchars(I18n::t('Back to game'), ENT_QUOTES, 'UTF-8') . "</a></p>\n";
        echo "</body>\n</html>\n";
    }

    /**
     * Render the player stats Charts view (multiplayer.php?view=charts).
     * Displays a tabbed structure with one table per attribute configured in WORLD CHARTS,
     * sorted from highest to smallest value.
     */
    public function renderCharts(World $world, array $charts = [], string $format = '', ?Skin $skin = null): void
    {
        $skin = $skin ?? $world->defaultSkin ?? new Skin();
        $worldName = htmlspecialchars($world->getName(), ENT_QUOTES, 'UTF-8');
        $worldVer  = htmlspecialchars((string)($world->version ?? ''), ENT_QUOTES, 'UTF-8');

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }

        echo "<!DOCTYPE HTML PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\" \"http://www.w3.org/TR/html4/loose.dtd\">\n";
        echo "<html>\n<head>\n";
        echo "<meta charset=\"utf-8\">\n";
        echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n";
        echo "<title>" . htmlspecialchars(I18n::t('%s - Charts', $world->getName()), ENT_QUOTES, 'UTF-8') . "</title>\n";
        if (!empty($skin->stylesheet)) {
            echo "<link rel=\"stylesheet\" type=\"text/css\" href=\"" . htmlspecialchars($skin->stylesheet, ENT_QUOTES, 'UTF-8') . "\" />\n";
        }
        echo $skin->toHtml() . "\n";
        echo "<style>\n";
        echo ".charts-wrap{max-width:650px;}\n";
        echo ".charts-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0 0 0;border-bottom:2px solid #475569;padding-bottom:0;}\n";
        echo ".charts-tab{padding:7px 14px;cursor:pointer;background:rgba(15,23,42,0.12);border:1px solid #64748b;border-bottom:none;border-radius:6px 6px 0 0;font-family:inherit;font-size:10pt;font-weight:600;color:inherit;opacity:0.8;transition:opacity 0.15s,background 0.15s;}\n";
        echo ".charts-tab:hover{opacity:1;}\n";
        echo ".charts-tab.active{background:#0284c7;color:#ffffff;border-color:#0284c7;opacity:1;}\n";
        echo ".charts-panel{display:none;padding-top:12px;}\n";
        echo ".charts-panel.active{display:block;}\n";
        echo ".charts-table{border-collapse:collapse;width:100%;max-width:650px;}\n";
        echo ".charts-table th,.charts-table td{padding:8px;}\n";
        echo ".dimx-back-btn{display:inline-block;padding:7px 14px;background:#0284c7;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;}\n";
        echo ".dimx-back-btn:hover{background:#0369a1;}\n";
        echo "</style>\n";
        echo "</head>\n<body ";
        echo "bgcolor=\"" . htmlspecialchars($skin->bodyBgColor, ENT_QUOTES, 'UTF-8') . "\" ";
        if (!empty($skin->bodyBackground)) {
            echo "background=\"" . htmlspecialchars($skin->bodyBackground, ENT_QUOTES, 'UTF-8') . "\" ";
        }
        echo "style=\"font-family: tahoma,Helvetica,Arial,sans-serif;font-size:10pt;padding:20px;\" >\n";

        echo "<div class=\"charts-wrap\">\n";
        echo "<h2>" . $worldName . "</h2>\n";
        if ($worldVer !== '') {
            echo "<p style=\"color:#64748b;margin-top:-6px;\">" . htmlspecialchars(I18n::t('version %s', (string)($world->version ?? '')), ENT_QUOTES, 'UTF-8') . "</p>\n";
        }
        echo "<h3>" . htmlspecialchars(I18n::t('Charts'), ENT_QUOTES, 'UTF-8') . "</h3>\n";

        if (empty($charts)) {
            echo "<p><b>" . htmlspecialchars(I18n::t('No charts have been configured for this world.'), ENT_QUOTES, 'UTF-8') . "</b></p>\n";
        } else {
            $attrNames = array_keys($charts);
            echo "<div class=\"charts-tabs\" role=\"tablist\">\n";
            foreach ($attrNames as $idx => $attrName) {
                $activeClass = $idx === 0 ? ' active' : '';
                $ariaSel = $idx === 0 ? 'true' : 'false';
                $labelEsc = htmlspecialchars($attrName, ENT_QUOTES, 'UTF-8');
                echo "<button type=\"button\" class=\"charts-tab{$activeClass}\" role=\"tab\" aria-selected=\"{$ariaSel}\" aria-controls=\"chart-panel-{$idx}\" onclick=\"dimxShowChartTab({$idx})\">{$labelEsc}</button>\n";
            }
            echo "</div>\n";

            foreach ($attrNames as $idx => $attrName) {
                $rows = $charts[$attrName];
                $activeClass = $idx === 0 ? ' active' : '';
                $attrEsc = htmlspecialchars($attrName, ENT_QUOTES, 'UTF-8');
                echo "<div id=\"chart-panel-{$idx}\" class=\"charts-panel{$activeClass}\" role=\"tabpanel\">\n";
                if (empty($rows)) {
                    echo "<p><b>" . htmlspecialchars(I18n::t('No player data available yet.'), ENT_QUOTES, 'UTF-8') . "</b></p>\n";
                } else {
                    echo "<table border=\"1\" cellpadding=\"6\" cellspacing=\"0\" class=\"charts-table\">\n";
                    echo "<thead>\n<tr style=\"text-align:left;\">\n";
                    echo "<th>" . htmlspecialchars(I18n::t('Player'), ENT_QUOTES, 'UTF-8') . "</th>\n";
                    echo "<th style=\"text-align:right;\">" . $attrEsc . "</th>\n";
                    echo "</tr>\n</thead>\n<tbody>\n";

                    foreach ($rows as $row) {
                        $playerName = htmlspecialchars((string)($row['name'] ?? ''), ENT_QUOTES, 'UTF-8');
                        $statVal    = htmlspecialchars((string)($row['value'] ?? ''), ENT_QUOTES, 'UTF-8');
                        echo "<tr>\n";
                        echo "<td><b>" . $playerName . "</b></td>\n";
                        echo "<td style=\"text-align:right;\">" . $statVal . "</td>\n";
                        echo "</tr>\n";
                    }

                    echo "</tbody>\n</table>\n";
                }
                echo "</div>\n";
            }

            echo "<script>\n";
            echo "function dimxShowChartTab(idx) {\n";
            echo "  var tabs = document.querySelectorAll('.charts-tab');\n";
            echo "  var panels = document.querySelectorAll('.charts-panel');\n";
            echo "  for (var i = 0; i < tabs.length; i++) {\n";
            echo "    var isActive = (i === idx);\n";
            echo "    tabs[i].classList.toggle('active', isActive);\n";
            echo "    tabs[i].setAttribute('aria-selected', isActive ? 'true' : 'false');\n";
            echo "  }\n";
            echo "  for (var j = 0; j < panels.length; j++) {\n";
            echo "    panels[j].classList.toggle('active', j === idx);\n";
            echo "  }\n";
            echo "}\n";
            echo "</script>\n";
        }

        echo "<p style=\"margin-top:20px;\"><a class=\"dimx-back-btn\" href=\"multiplayer.php\">&laquo; " . htmlspecialchars(I18n::t('Back to game'), ENT_QUOTES, 'UTF-8') . "</a></p>\n";
        echo "</div>\n";
        echo "</body>\n</html>\n";
    }

    /**
     * Render the full interactive web player view.
     */
    public function render(array $context): void
    {
        /** @var World $world */
        $world           = $context['world'];
        /** @var Player $player */
        $player          = $context['player'];
        /** @var Room|null $currentRoom */
        $currentRoom     = $context['room'] ?? $player->getRoom();
        $consoleMessages = $context['messages'] ?? [];
        $lockError       = (bool)($context['lockError'] ?? false);
        $worldId         = $context['worldId'] ?? $world->id;
        $playerName      = $player->name;
        $rawRefreshRate  = $context['msgRefreshRate'] ?? $this->engine?->config['msgRefreshRate'] ?? null;
        if ($rawRefreshRate === null && file_exists(__DIR__ . '/../config.php')) {
            $loadedCfg = @require __DIR__ . '/../config.php';
            if (is_array($loadedCfg) && isset($loadedCfg['msgRefreshRate'])) {
                $rawRefreshRate = $loadedCfg['msgRefreshRate'];
            }
        }
        $msgRefreshRate  = (is_numeric($rawRefreshRate) && (int)$rawRefreshRate > 0) ? (int)$rawRefreshRate : 5;

        // Render world reset notice
        if (!empty($context['reset'])) {
            if (!headers_sent()) {
                header('Content-Type: text/html; charset=utf-8');
            }
            ?>
            <!DOCTYPE html>
            <html lang="<?= htmlspecialchars(I18n::getHtmlLang()) ?>">
            <head>
              <meta charset="UTF-8">
              <meta name="viewport" content="width=device-width, initial-scale=1.0">
              <title><?= htmlspecialchars(I18n::t('%s — World Reset', $world->name)) ?></title>
              <style>
                body{background:#0f172a;color:#f8fafc;font-family:system-ui;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
                .box{background:#1e293b;padding:36px 40px;border-radius:12px;border:1px solid #334155;width:340px;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.5)}
                h2{margin:0 0 16px;color:#38bdf8}
                p{font-size:14px;color:#94a3b8;line-height:1.6}
                .btn{display:inline-block;margin-top:16px;padding:10px 20px;background:#2563eb;color:#fff;border-radius:4px;text-decoration:none;font-weight:600}
                .btn:hover{background:#1d4ed8}
              </style>
            </head>
            <body>
              <div class="box">
                <h2><?= htmlspecialchars(I18n::t('World Reset')) ?></h2>
                <p><?= I18n::t('The game world <b>%s</b> has been reset and restarted.', htmlspecialchars($world->name)) ?></p>
                <a href="multiplayer.php" class="btn"><?= htmlspecialchars(I18n::t('Log In')) ?></a>
              </div>
            </body>
            </html>
            <?php
            return;
        }

        // Render departure / logged-out / account-deleted screen
        if (!empty($context['logged_out'])) {
            $isAccountDeleted = !empty($context['account_deleted']) || ($player instanceof Player && !empty($player->accountDeleted));
            if (!headers_sent()) {
                header('Content-Type: text/html; charset=utf-8');
            }
            $pageTitle = $isAccountDeleted
                ? I18n::t('%s — Account Deleted', $world->name)
                : I18n::t('%s — Logged Out', $world->name);
            ?>
            <!DOCTYPE html>
            <html lang="<?= htmlspecialchars(I18n::getHtmlLang()) ?>">
            <head>
              <meta charset="UTF-8">
              <meta name="viewport" content="width=device-width, initial-scale=1.0">
              <title><?= htmlspecialchars($pageTitle) ?></title>
              <style>
                body{background:#0f172a;color:#f8fafc;font-family:system-ui;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
                .box{background:#1e293b;padding:36px 40px;border-radius:12px;border:1px solid #334155;width:340px;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.5)}
                h2{margin:0 0 16px;color:<?= $isAccountDeleted ? '#fca5a5' : '#38bdf8' ?>}
                p{font-size:14px;color:#94a3b8;line-height:1.6}
                .btn{display:inline-block;margin-top:16px;padding:10px 20px;background:#2563eb;color:#fff;border-radius:4px;text-decoration:none;font-weight:600}
                .btn:hover{background:#1d4ed8}
              </style>
            </head>
            <body>
              <div class="box">
                <?php if ($isAccountDeleted): ?>
                  <h2><?= htmlspecialchars(I18n::t('Account Deleted')) ?></h2>
                  <p><?= I18n::t('Your account "%1$s" has been permanently deleted from <b>%2$s</b>.', htmlspecialchars($player->name), htmlspecialchars($world->name)) ?></p>
                  <a href="multiplayer.php" class="btn"><?= htmlspecialchars(I18n::t('Return to Login')) ?></a>
                <?php else: ?>
                  <h2><?= htmlspecialchars(I18n::t('Goodbye, %s', $player->name)) ?></h2>
                  <p><?= I18n::t('Your game was saved and you have safely left <b>%s</b>.', htmlspecialchars($world->name)) ?></p>
                  <a href="multiplayer.php" class="btn"><?= htmlspecialchars(I18n::t('Play Again')) ?></a>
                <?php endif; ?>
              </div>
            </body>
            </html>
            <?php
            return;
        }

        // Render player death screen (with embedded last world sound from onDie)
        if (!empty($context['is_dead'])) {
            if (!headers_sent()) {
                header('Content-Type: text/html; charset=utf-8');
            }
            $deathSoundsEnabled = ($player instanceof Player) ? (bool)$player->sounds : (bool)$this->sounds;
            $deathRawSound = $context['sound'] ?? ($player instanceof Player ? $player->drainSound() : null);
            $deathSoundUrl = ($deathSoundsEnabled && !empty($deathRawSound) && $world instanceof World)
                ? $world->resolveSoundUrl((string)$deathRawSound)
                : null;
            $deathConsole = is_array($context['messages'] ?? null) ? $context['messages'] : [];
            ?>
            <!DOCTYPE html>
            <html lang="<?= htmlspecialchars(I18n::getHtmlLang()) ?>">
            <head>
              <meta charset="UTF-8">
              <meta name="viewport" content="width=device-width, initial-scale=1.0">
              <title><?= htmlspecialchars(I18n::t('%s — You are dead!', $world->name)) ?></title>
              <style>
                body{background:#0f172a;color:#f8fafc;font-family:system-ui;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
                .box{background:#1e293b;padding:36px 40px;border-radius:12px;border:1px solid #7f1d1d;width:360px;text-align:center;box-shadow:0 10px 25px rgba(0,0,0,0.5)}
                h2{margin:0 0 16px;color:#f87171}
                p{font-size:14px;color:#94a3b8;line-height:1.6}
                .death-msg{font-size:13px;color:#cbd5e1;margin:8px 0}
                .btn{display:inline-block;margin-top:16px;padding:10px 20px;background:#2563eb;color:#fff;border-radius:4px;text-decoration:none;font-weight:600}
                .btn:hover{background:#1d4ed8}
              </style>
            </head>
            <body>
              <div class="box">
                <h2><?= htmlspecialchars(I18n::t('You are dead!')) ?></h2>
                <?php foreach ($deathConsole as $dLine): ?>
                  <?php if (trim((string)$dLine) !== ''): ?>
                    <div class="death-msg"><?= $dLine ?></div>
                  <?php endif; ?>
                <?php endforeach; ?>
                <p><?= I18n::t('Your adventure in <b>%s</b> has come to an end.', htmlspecialchars($world->name)) ?></p>
                <a href="multiplayer.php" class="btn"><?= htmlspecialchars(I18n::t('Return to Login')) ?></a>
              </div>
              <?php if (!empty($deathSoundUrl)): ?>
                <audio id="sndplayer" src="<?= htmlspecialchars($deathSoundUrl) ?>" autoplay hidden style="display:none"><source src="<?= htmlspecialchars($deathSoundUrl) ?>" type="audio/wav"></audio>
                <script>
                  (function() {
                    const audio = document.getElementById('sndplayer');
                    if (audio && typeof audio.play === 'function') {
                      const p = audio.play();
                      if (p && typeof p.catch === 'function') p.catch(function() {});
                    }
                  })();
                </script>
              <?php endif; ?>
            </body>
            </html>
            <?php
            return;
        }

        $isInsideVehicle = ($player->container instanceof \Dimx\AdvObject && $player->container->isVehicle());
        $activeContainer = $isInsideVehicle ? $player->container : $currentRoom;

        // When the player is rendering #scene, they are looking directly at the freshly rendered scene.
        // Clear any pending scene refresh commands in memory and in persistence to prevent useless refreshes right after.
        if ($player instanceof Player) {
            $player->clearPendingCommand(['refresh!scene', 'refresh #scene', 'refresh!all', 'refresh #all']);
            $pm = $world->persistence ?? $this->engine?->pm ?? null;
            if ($pm !== null) {
                $pm->clearCommand($world->id, $player->name, 'refresh!scene');
                $pm->clearCommand($world->id, $player->name, 'refresh #scene');
            }
        }

        $skin         = $player->skin ?? $world->skins['default'] ?? $world->defaultSkin ?? new Skin('default', 'Default');
        $occupants    = $activeContainer ? array_values(array_filter($activeContainer->getOccupants(), fn($c) => !$c->isHidden())) : [];
        $roomItems    = $activeContainer ? array_values(array_filter($activeContainer->getItems(), fn($i) => !$i->isHidden()))     : [];
        $inventory    = array_values(array_filter($player->contents, fn($i) => !$i->isHidden()));
        $links        = (!$isInsideVehicle && $currentRoom) ? array_values(array_filter($currentRoom->getLinks(), fn($l) => !$l->isHidden()))     : [];
        $activePanel  = $player->getPanel() ?? $world->defaultPanel;
        $panelIdsAttr = $player->getPanelIds();

        // One-shot Sound FX resolution (driven by UIhtml sound support property)
        $commands      = (string)($context['commands'] ?? '');
        $soundsEnabled = $this->hasSounds();
        if ($player !== null) {
            $player->sounds = $soundsEnabled;
            $player->audioSupport = $soundsEnabled;
        }
        $pendingSound  = $context['sound'] ?? $player->drainSound();
        $hasNewMsgs    = !empty($context['new_messages']) || $player->drainNewMessages();
        $soundUrl      = null;
        if ($soundsEnabled) {
            if (!empty($pendingSound)) {
                $soundUrl = $world->resolveSoundUrl((string)$pendingSound);
            } elseif ($hasNewMsgs && !empty($skin->sndNewmsg)) {
                $soundUrl = $skin->sndNewmsg;
            }
        } else {
            $player->drainSound();
            $player->drainNewMessages();
        }

        // Background Music resolution (driven by UIhtml music support property)
        $musicEnabled = $this->hasMusic();
        if ($player !== null) {
            $player->music = $musicEnabled;
            $player->musicSupport = $musicEnabled;
        }
        $pendingBg    = $context['background_music'] ?? $player->drainBackgroundSound();
        $bgMusic      = null;
        $bgTriggered  = false;
        if (is_array($pendingBg) && !empty($pendingBg['src'])) {
            $bgTriggered = true;
        }
        if ($musicEnabled) {
            if (is_array($pendingBg) && !empty($pendingBg['src'])) {
                $bgMusic = [
                    'src'  => $world->resolveSoundUrl((string)$pendingBg['src']),
                    'loop' => !empty($pendingBg['loop']),
                ];
            } elseif ($activeContainer !== null && ($contBg = $activeContainer->getBackgroundMusic()) !== null) {
                $bgMusic = $contBg;
            } elseif ($currentRoom !== null && $currentRoom !== $activeContainer && ($roomBg = $currentRoom->getBackgroundMusic()) !== null) {
                $bgMusic = $roomBg;
            } elseif (($worldBg = $world->getBackgroundMusic()) !== null) {
                $bgMusic = $worldBg;
            }
        } else {
            $player->drainBackgroundSound();
        }

        // Portrait / vertical display detection (width < height at login or client)
        $isPortrait   = !empty($player->isPortrait) || ($player->screenWidth > 0 && $player->screenHeight > 0 && $player->screenWidth < $player->screenHeight);

        // Viewport resolution scaling factor (factorx = clientWidth / worldDesignWidth)
        $factorx = $this->getFactorX($player, $world);
        $roomW   = (!empty($currentRoom?->images['N']?->width)) ? $currentRoom->images['N']->width : ($world->sceneWidth ?? 350);
        $roomH   = (!empty($currentRoom?->images['N']?->height)) ? $currentRoom->images['N']->height : ($world->sceneHeight ?? 235);
        $scaledRoomW = (int)($factorx * max(1, $roomW - 3));
        $scaledRoomH = max(1, (int)($factorx * ($roomH + 1)) - 1);

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        ?>
        <!DOCTYPE html>
        <html lang="<?= htmlspecialchars(I18n::getHtmlLang()) ?>">
        <head>
          <meta charset="UTF-8">
          <meta name="viewport" content="width=device-width, initial-scale=1.0">
          <title><?= htmlspecialchars($world->name) ?> — DimensioneX</title>
          <?php if (!empty($skin->stylesheet)): ?>
            <link rel="stylesheet" type="text/css" href="<?= htmlspecialchars($skin->stylesheet, ENT_QUOTES, 'UTF-8') ?>" />
          <?php endif; ?>
          <style>
            <?= $skin->getCss() ?>
            <?php
              $bodyBg = htmlspecialchars($skin->bodyBgColor ?: '#000040');
              $rawBodyStyle = trim($skin->bodyStyle ?? '');
              if (preg_match('/\{([^}]*)\}/', $rawBodyStyle, $bsm)) {
                  $bodyStyleDecls = rtrim(trim($bsm[1]), ';');
              } else {
                  $bodyStyleDecls = rtrim(trim($rawBodyStyle, " \t\n\r\0\x0B{}"), ';');
              }
              if ($bodyStyleDecls === '') {
                  $bodyStyleDecls = 'font-size: 10pt;font-family: Tahoma;color:#00FFFF;margin:0';
              }
            ?>
            *, *:before, *:after { box-sizing: border-box; }
            html, body {
              height: 100%;
              margin: 0;
              padding: 0;
              overflow: hidden;
              background: <?= $bodyBg ?>;
            }
            body, td {
              <?= $bodyStyleDecls ?>;
            }
            .dimx-root {
              display: flex;
              flex-direction: column;
              width: 100vw;
              height: 100vh;
              overflow: hidden;
            }
            /* Row 1: occupies all available height */
            .dimx-row-top {
              display: flex;
              flex-direction: row;
              height: 85%;
              min-height: 0;
              width: 100%;
            }
            /* Row 2: occupies 15% of screen height */
            .dimx-row-bottom {
              display: flex;
              height: 15%;
              min-height: 0;
              width: 100%;
            }
            /* Cell A: uses all available width for left cell, grey frame */
            #scene {
              flex: 1 1 auto;
              min-width: 0;
              height: 100%;
              overflow-y: auto;
              border-right: 2px solid #808080;
              border-bottom: 2px solid #808080;
              display: flex;
              flex-direction: column;
              background: transparent;
            }
            <?php
              $rawPanelStyle = trim($skin->panelStyle ?? '');
              if (preg_match('/\{([^}]*)\}/', $rawPanelStyle, $psm)) {
                  $panelStyleDecls = rtrim(trim($psm[1]), ';');
              } else {
                  $panelStyleDecls = rtrim(trim($rawPanelStyle, " \t\n\r\0\x0B{}"), ';');
              }
              if ($panelStyleDecls === '') {
                  $panelStyleDecls = 'font-size: 10pt;font-family: Tahoma;color:#600000';
              }
            ?>
            /* Cell B: 255 pixels wide, grey frame */
            #ctrls {
              width: 255px;
              flex: 0 0 255px;
              height: 100%;
              overflow-y: auto;
              border-bottom: 2px solid #808080;
              background-color: <?= htmlspecialchars($skin->panelBgColor ?: 'SILVER') ?>;
<?php if (!empty($skin->panelBackground)): ?>
              background-image: url('<?= htmlspecialchars($skin->panelBackground) ?>');
<?php endif; ?>
              <?= $panelStyleDecls ?>;
              padding: 10px;
            }
            /* Cell C: uses all width for a single cell, grey frame */
            #msgs {
              width: 100%;
              height: 100%;
              overflow-y: auto;
              background: transparent;
              color: #e2e8f0;
              padding: 8px 12px;
              font-size: 13px;
              line-height: 1.5;
            }
            <?php
              $rawTitleStyle = trim($skin->titleStyle ?? '');
              if (preg_match('/\{([^}]*)\}/', $rawTitleStyle, $tsm)) {
                  $titleStyleDecls = rtrim(trim($tsm[1]), ';');
              } else {
                  $titleStyleDecls = rtrim(trim($rawTitleStyle, " \t\n\r\0\x0B{}"), ';');
              }
              if ($titleStyleDecls === '') {
                  $titleStyleDecls = 'font-size: 10pt;font-family: Tahoma;color:#FFFF10;background-color:#000090';
              }
            ?>
            /* Title bar across top of Cell A */
            #dimx-title-bar, .dimx-title-bar {
              background: #000040;
              color: #ffff00;
              font-weight: bold;
              font-size: 13px;
              padding: 4px 8px;
              border-bottom: 1px solid #444466;
              display: flex;
              justify-content: space-between;
              align-items: center;
              flex: 0 0 auto;
              <?= $titleStyleDecls ?>;
            }
            #dimx-title-bar a, .dimx-title-bar a {
              color: #94a3b8;
              font-size: 11px;
              text-decoration: none;
              padding: 1px 5px;
              border: 1px solid #444466;
              border-radius: 3px;
            }
            .dimx-title-bar a:hover {
              color: #f8fafc;
              border-color: #64748b;
            }
            /* Inner row in Cell A (preserved for backward compatibility & testing) */
            .dimx-inner-row {
              display: flex;
              flex-direction: row;
              flex: 1 1 auto;
              min-height: 0;
              width: 100%;
            }
            /* Table in Cell A containing #display and #dashboard */
            .dimx-scene-table {
              width: 100%;
              border-collapse: collapse;
              border-spacing: 0;
              flex: 0 0 auto;
              background: transparent;
            }
            /* #display: left cell containing scene picture */
            #display {
              vertical-align: top;
              padding: 4px;
            }
            /* #dashboard: right cell containing navigation, inventory, stats */
            #dashboard {
              vertical-align: top;
              padding: 4px 8px;
              border-left: 1px solid #444466;
              background: transparent;
            }
            /* Subtle / hidden scrollbars while preserving y-scrollability */
            #scene, #display, #dashboard, #ctrls, #msgs, #consoleBox {
              scrollbar-width: none;
              -ms-overflow-style: none;
            }
            #scene::-webkit-scrollbar,
            #display::-webkit-scrollbar,
            #dashboard::-webkit-scrollbar,
            #ctrls::-webkit-scrollbar,
            #msgs::-webkit-scrollbar,
            #consoleBox::-webkit-scrollbar {
              display: none;
              width: 0;
              height: 0;
            }
            .dimx-scene-container {
              position: relative;
              display: inline-block;
              margin-bottom: 0;
              overflow: hidden;
            }
            .dimx-scene-img {
              display: block;
            }
            .dimx-scene-placeholder {
              min-height: 240px;
              display: flex;
              align-items: center;
              justify-content: center;
              background: #090d16;
              color: #64748b;
              font-size: 14px;
            }
            .dimx-console, #consoleBox {
              line-height: 1.5;
              padding: 0;
              margin-top: 4px;
              overflow-y: auto;
              box-sizing: border-box;
            }
            .dimx-room-desc {
              margin-bottom: 4px;
            }
            .dimx-section-title {
              font-size: 12px;
              font-weight: bold;
              margin: 8px 0 4px;
            }
            .dimx-tag {
              display: inline-flex;
              align-items: center;
              gap: 4px;
              background: rgba(51,65,85,0.85);
              padding: 2px 6px;
              border-radius: 4px;
              font-size: 11px;
              cursor: pointer;
            }
            .dimx-tag:hover { background: #475569; }

            #dashboard .dimx-btn {
              background: #1e40af;
              color: #f8fafc;
              border: 1px solid #3b82f6;
              padding: 4px 8px;
              border-radius: 4px;
              cursor: pointer;
              font-size: 12px;
              display: inline-flex;
              align-items: center;
              gap: 4px;
            }
            #dashboard .dimx-btn:hover {
              background: #1d4ed8;
              border-color: #60a5fa;
            }
            /* Cell B controls styling */
            #ctrls .dimx-panel {
              background: transparent;
              padding: 0;
              display: block;
            }
            #ctrls .dimx-panel .dimx-btn,
            #ctrls .dimx-panel .dimx-img-btn,
            #ctrls .dimx-panel .dimx-dropdown {
              margin: 2px 3px;
              vertical-align: middle;
            }
            #ctrls .dimx-textbox {
              width: 100%;
              padding: 6px 8px;
              background: #ffffff;
              border: 1px solid #777777;
              color: #000000;
              border-radius: 2px;
              margin-bottom: 8px;
              font-size: 13px;
              box-sizing: border-box;
            }
            #ctrls .dimx-btn {
              background: #ececec;
              border: 1px solid #777777;
              padding: 4px 10px;
              border-radius: 2px;
              cursor: pointer;
              <?= $panelStyleDecls ?>;
            }
            #ctrls .dimx-btn:hover { background: #f4f4f4; }
            #ctrls .dimx-btn:active {
              background: #d8d8d8;
            }
            #ctrls .dimx-btn.dimx-btn-active {
              background: #2563eb !important;
              color: #ffffff !important;
              border-color: #1d4ed8 !important;
              box-shadow: inset 0 2px 4px rgba(0,0,0,0.3) !important;
              font-weight: bold;
            }
            .dimx-cmd-prompt {
              font-size: 12px;
              color: #1e3a8a;
              background: #dbeafe;
              border: 1px solid #93c5fd;
              border-radius: 4px;
              padding: 5px 8px;
              margin-bottom: 8px;
              display: none;
              cursor: pointer;
              line-height: 1.3;
            }
            .dimx-cmd-prompt.dimx-prompt-visible {
              display: block;
            }
            .dimx-onscreen-obj {
              transition: filter 0.15s ease, transform 0.15s ease;
            }
            .dimx-onscreen-obj:hover {
              filter: brightness(1.2) drop-shadow(0 0 3px #38bdf8);
            }
            #navpad {
              border-collapse: separate;
              border-spacing: 2px;
              margin: 0 auto 10px auto;
              border: 1px solid #94a3b8;
              padding: 2px;
              border-radius: 4px;
            }
            #navpad td {
              width: 20px;
              height: 20px;
              padding: 0;
              text-align: center;
              vertical-align: middle;
            }
            .dimx-nav-btn {
              display: inline-flex;
              align-items: center;
              justify-content: center;
              width: 20px;
              height: 20px;
              border: 1px outset #cbd5e1;
              border-radius: 2px;
              background-color: #e2e8f0;
              box-sizing: border-box;
              cursor: pointer;
              text-decoration: none;
              padding: 0;
              transition: all 0.15s ease;
            }
            .dimx-nav-btn:hover {
              background-color: #ffffff;
              border-color: #0284c7;
              filter: brightness(1.1) drop-shadow(0 0 2px #38bdf8);
            }
            <?php if (!empty($skin->listStyle)): ?>
            <?php
              $trimmedListStyle = str_ireplace('.listing', '#chatBox', trim($skin->listStyle));
              $cssListStyle = str_starts_with($trimmedListStyle, '{') ? $trimmedListStyle : '{' . $trimmedListStyle . '}';
            ?>
            #chatBox <?= $cssListStyle ?>
            <?php endif; ?>
            .chat-line {
              margin: 0;
              padding: 3px 6px;
              line-height: 1.4;
              border-radius: 2px;
            }
            .chat-line:nth-child(odd) {
              background-color: <?= htmlspecialchars($skin->list1BgColor ?: '#101040') ?>;
            }
            .chat-line:nth-child(even) {
              background-color: <?= htmlspecialchars($skin->list2BgColor ?: '#313161') ?>;
            }
            .chat-pop-btn {
              color: #f87171;
              text-decoration: none;
              font-weight: bold;
              font-size: 11px;
              cursor: pointer;
              margin-right: 6px;
              display: inline-block;
              line-height: 1;
              padding: 1px 4px;
              border: 1px solid rgba(248, 113, 113, 0.4);
              border-radius: 3px;
              background: rgba(248, 113, 113, 0.1);
              vertical-align: middle;
            }
            .chat-pop-btn:hover {
              background: rgba(239, 68, 68, 0.35);
              color: #ffffff;
              border-color: #ef4444;
            }
            .chat-line-sender { color: #38bdf8; font-weight: 600; margin-right: 4px; }

            /* Vertical / Portrait Layout (*, 35%, 15% share for cells A, B, C) */
            .dimx-portrait {
              height: 100vh !important;
              max-height: 100vh !important;
              overflow: hidden !important;
            }
            .dimx-portrait .dimx-row-top {
              display: flex !important;
              flex-direction: column !important;
              height: 82vh !important;
              flex: 1 1 82vh !important;
              min-height: 0 !important;
              width: 100% !important;
            }
            /* Cell A (Scene frame): gets dynamic remaining height (*, approx 49%) and scrolls vertically */
            .dimx-portrait #scene {
              width: 100% !important;
              flex: 1 1 auto !important;
              min-height: 0 !important;
              height: auto !important;
              border-right: none !important;
              border-bottom: 2px solid #808080 !important;
              overflow-y: auto !important;
              overflow-x: auto !important;
              -webkit-overflow-scrolling: touch;
              display: flex !important;
              flex-direction: column !important;
            }
            /* Cell B (Controls frame): gets approx 33% of total height */
            .dimx-portrait #ctrls {
              width: 100% !important;
              flex: 0 0 33vh !important;
              height: 33vh !important;
              max-height: 33vh !important;
              min-height: 0 !important;
              border-right: none !important;
              border-bottom: 2px solid #808080 !important;
              overflow-y: auto !important;
              -webkit-overflow-scrolling: touch;
            }
            /* Row 2 / Cell C (Messages frame): gets approx 18% of total height */
            .dimx-portrait .dimx-row-bottom {
              height: 18vh !important;
              flex: 0 0 18vh !important;
              min-height: 0 !important;
              width: 100% !important;
              display: flex !important;
            }
            .dimx-portrait #msgs {
              width: 100% !important;
              height: 100% !important;
              overflow-y: auto !important;
              padding: 4px 8px !important;
            }
            /* Subcells D (left) and E (right) stay in a row */
            .dimx-portrait .dimx-inner-row {
              display: flex !important;
              flex-direction: row !important;
              flex: 1 1 auto !important;
              min-height: 0 !important;
              width: 100% !important;
            }
            .dimx-portrait #display {
              width: 60% !important;
              min-width: 0 !important;
              height: auto !important;
              overflow: visible !important;
              padding: 8px !important;
              vertical-align: top !important;
            }
            .dimx-portrait #dashboard {
              width: 40% !important;
              max-width: 40% !important;
              min-width: 120px !important;
              height: auto !important;
              overflow: visible !important;
              padding: 8px !important;
              vertical-align: top !important;
              border-left: 1px solid #444466 !important;
              border-top: none !important;
              background: #000040 !important;
            }

            @media (orientation: portrait) {
              .dimx-root {
                height: 100vh !important;
                max-height: 100vh !important;
                overflow: hidden !important;
              }
              .dimx-row-top {
                display: flex !important;
                flex-direction: column !important;
                height: 82vh !important;
                flex: 1 1 82vh !important;
                min-height: 0 !important;
                width: 100% !important;
              }
              #scene {
                width: 100% !important;
                flex: 1 1 auto !important;
                min-height: 0 !important;
                height: auto !important;
                border-right: none !important;
                border-bottom: 2px solid #808080 !important;
                overflow-y: auto !important;
                overflow-x: auto !important;
                -webkit-overflow-scrolling: touch;
                display: flex !important;
                flex-direction: column !important;
              }
              #ctrls {
                width: 100% !important;
                flex: 0 0 33vh !important;
                height: 33vh !important;
                max-height: 33vh !important;
                min-height: 0 !important;
                border-right: none !important;
                border-bottom: 2px solid #808080 !important;
                overflow-y: auto !important;
                -webkit-overflow-scrolling: touch;
              }
              .dimx-row-bottom {
                height: 18vh !important;
                flex: 0 0 18vh !important;
                min-height: 0 !important;
                width: 100% !important;
                display: flex !important;
              }
              #msgs {
                width: 100% !important;
                height: 100% !important;
                overflow-y: auto !important;
                padding: 4px 8px !important;
              }
              .dimx-inner-row {
                display: flex !important;
                flex-direction: row !important;
                flex: 1 1 auto !important;
                min-height: 0 !important;
                width: 100% !important;
              }
              #display {
                width: 60% !important;
                min-width: 0 !important;
                height: auto !important;
                overflow: visible !important;
                padding: 8px !important;
                vertical-align: top !important;
              }
              #dashboard {
                width: 40% !important;
                max-width: 40% !important;
                min-width: 120px !important;
                height: auto !important;
                overflow: visible !important;
                padding: 8px !important;
                vertical-align: top !important;
                border-left: 1px solid #444466 !important;
                border-top: none !important;
                background: transparent !important;
              }
            }
          </style>
          <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
        </head>
        <body style="background: <?= $bodyBg ?>;">

          <div class="dimx-root <?= $isPortrait ? 'dimx-portrait' : '' ?>">

            <!-- FIRST ROW (occupies all available height, divided in cells A and B) -->
            <div class="dimx-row-top">

              <!-- CELL A: Left cell, uses all available width -->
              <div id="scene">
                <!-- Title bar: room name and player name -->
                <div id="dimx-title-bar" class="dimx-title-bar" style="<?= htmlspecialchars($titleStyleDecls) ?>">
                  <span>📍 <b><?= htmlspecialchars($activeContainer->name ?? $currentRoom->name ?? 'Unknown') ?><?= ' - ' . htmlspecialchars(\Dimx\Link::getExtendedDirectionName($player->facing ?? 'N')) ?></b> (👤 <b><?= htmlspecialchars($player->name) ?></b>)</span>
                  <?php if ($lockError): ?><span style="color:#f87171;font-size:11px">⚠ <?= htmlspecialchars(I18n::t('Lock busy')) ?></span><?php endif; ?>
                </div>

                <div id="dimx-scene-meta" style="display:none" data-panel-id="<?= htmlspecialchars($panelIdsAttr) ?>" data-sound-url="<?= htmlspecialchars($soundUrl ?? '') ?>" data-bg-src="<?= htmlspecialchars($bgMusic['src'] ?? '') ?>" data-bg-loop="<?= !empty($bgMusic['loop']) ? '1' : '0' ?>" data-bg-triggered="<?= $bgTriggered ? '1' : '0' ?>" data-commands="<?= htmlspecialchars($commands, ENT_QUOTES, 'UTF-8') ?>"></div>
                <!-- 1-row table for #display and #dashboard -->
                <table id="dimx-scene-table" class="dimx-scene-table">
                  <tr style="vertical-align:top">
                    <!-- #display: Room image and on-screen entities -->
                    <td id="display">
                    <div class="dimx-scene-container" style="position:relative;width:<?= $scaledRoomW ?>px;height:<?= $scaledRoomH ?>px;background-color:<?= htmlspecialchars($world->bgcolor ?? '#000040') ?>;">
                      <?php
                        $sceneImg = $currentRoom ? $currentRoom->getImageForFacing($player->facing ?? 'N') : null;
                        $saX1 = ($sceneImg && $sceneImg->showareaX1 >= 0) ? $sceneImg->showareaX1 : 0;
                        $saX2 = ($sceneImg && $sceneImg->showareaX2 >= 0 && $sceneImg->showareaX2 > $saX1) ? $sceneImg->showareaX2 : $roomW;
                        $saBaseline = ($sceneImg && $sceneImg->showareaY >= 0)
                          ? $sceneImg->showareaY
                          : (($sceneImg && $sceneImg->baseline >= 0) ? $sceneImg->baseline : (int)round(0.10 * $roomH));

                        $focusObj = $player->focus ?? null;
                        $focusHasZoom = false;
                        $focusImg = null;
                        $isZoomImg = false;
                        if ($focusObj !== null && $focusObj !== $activeContainer && $focusObj->isAccessibleFrom($player)) {
                          if ($focusObj instanceof \Dimx\Item && !empty($focusObj->zoomImage?->src)) {
                            $focusImg = $focusObj->zoomImage;
                            $isZoomImg = true;
                            $focusHasZoom = true;
                          } else {
                            $focusImg = $focusObj->getNearestImage($player->facing ?? 'N');
                            if ($focusImg !== null && !empty($focusImg->src)) {
                              $focusHasZoom = true;
                            }
                          }
                        }
                      ?>
                      <?php if (!empty($sceneImg)): ?>
                        <img src="<?= htmlspecialchars($sceneImg->src) ?>"
                             class="dimx-scene-img"
                             alt="Scene"
                             width="<?= $scaledRoomW ?>"
                             height="<?= $scaledRoomH ?>"
                             style="position:absolute;left:0;top:0;width:<?= $scaledRoomW ?>px;height:<?= $scaledRoomH ?>px;z-index:2;display:block;" />
                      <?php else: ?>
                        <div class="dimx-scene-placeholder" style="width:<?= $scaledRoomW ?>px;height:<?= $scaledRoomH ?>px;">
                          [<?= htmlspecialchars($activeContainer->name ?? $currentRoom->name ?? 'Scene') ?>]
                        </div>
                      <?php endif; ?>

                      <!-- Characters on scene -->
                      <?php foreach ($occupants as $char): ?>
                        <?php if ($char !== $player && !$char->isHidden() && (!$focusHasZoom || $char !== $focusObj)): ?>
                          <?php
                            if ($char->showmode === \Dimx\AdvObject::SHOW_OFFSCREEN) {
                              continue;
                            }
                            $charImg = $char->images['N'] ?? $char->image ?? $char->skin?->picPlayer ?? $skin->picPlayer ?? $world->defaultSkin?->picPlayer ?? null;
                            // Check SHOW FOR restriction
                            $xValid = ($char->showX >= 0 && $char->showX < $roomW);
                            $yValid = ($char->showY >= 0 && $char->showY < $roomH);
                            if (!empty($char->showFor) && $sceneImg !== null) {
                              $sceneUrl = $sceneImg->src;
                              $resolvedShowFor = $world->resolveImageUrl($char->showFor);
                              if (!str_ends_with($sceneUrl, $resolvedShowFor) && !str_ends_with($sceneUrl, $char->showFor)) {
                                $faceMatches = false;
                                foreach ($currentRoom->images ?? [] as $fImg) {
                                  if (str_ends_with($fImg->src, $resolvedShowFor) || str_ends_with($fImg->src, $char->showFor)) {
                                    $faceMatches = true;
                                    break;
                                  }
                                }
                                if ($faceMatches) {
                                  continue;
                                }
                                $xValid = false;
                                $yValid = false;
                              }
                            }

                            if ($charImg && !empty($charImg->src)):
                              $isIcon = ($char->showmode === \Dimx\AdvObject::SHOW_ICON);
                              $imgSrc = ($isIcon && !empty($char->icon)) ? $char->getResolvedIcon() : $world->resolveImageUrl($charImg->src);
                              $baseW = $isIcon ? ($world->iconSize ?? 16) : (!empty($charImg->width) ? $charImg->width : ($world->iconSize ?? 16));
                              $baseH = $isIcon ? ($world->iconSize ?? 16) : (!empty($charImg->height) ? $charImg->height : ($world->iconSize ?? 16));

                              // Cartesian coordinate conversion (0,0 is lower-left of room scene)
                              if ($xValid) {
                                $cartX = $char->showX;
                              } else {
                                $range = ($saX2 - $saX1) - $baseW;
                                $cartX = ($range > 0) ? ($saX1 + mt_rand(0, $range)) : $saX1;
                              }

                              if ($yValid) {
                                $cartY = $char->showY;
                              } else {
                                $cartY = $isIcon ? (int)round($saBaseline / 2) : $saBaseline;
                              }

                              $screenX = 1 + $cartX;
                              $screenY = $roomH - $cartY - $baseH;
                              $dispW = (int)round($factorx * $baseW);
                              $dispH = (int)round($factorx * $baseH);
                              $posX = (int)round($factorx * $screenX);
                              $posY = (int)round($factorx * $screenY);
                              $stackpos = $isInsideVehicle
                                ? 206 + (int)round((($roomH - $cartY) / ($roomH ?: 1)) * (254 - 206))
                                : 15 + (int)round((($roomH - $cartY) / ($roomH ?: 1)) * (204 - 15));
                          ?>
                            <img src="<?= htmlspecialchars($imgSrc) ?>"
                                 alt="<?= htmlspecialchars($char->name) ?>"
                                 title="<?= htmlspecialchars($char->name) ?>"
                                 class="dimx-onscreen-obj"
                                 data-obj-id="<?= htmlspecialchars($char->id) ?>"
                                 data-obj-type="c"
                                 data-obj-name="<?= htmlspecialchars($char->name) ?>"
                                 style="position:absolute;left:<?= $posX ?>px;top:<?= $posY ?>px;width:<?= $dispW ?>px;height:<?= $dispH ?>px;cursor:pointer;z-index:<?= $stackpos ?>"
                                 onclick="clickObject(this)" />
                          <?php else: ?>
                            <span class="dimx-tag dimx-onscreen-obj"
                                  data-obj-id="<?= htmlspecialchars($char->id) ?>"
                                  data-obj-type="c"
                                  data-obj-name="<?= htmlspecialchars($char->name) ?>"
                                  style="position:absolute;bottom:8px;left:8px;cursor:pointer;z-index:100"
                                  onclick="clickObject(this)">👤 <?= htmlspecialchars($char->name) ?></span>
                          <?php endif; ?>
                        <?php endif; ?>
                      <?php endforeach; ?>

                      <!-- Links on scene (positioned) -->
                      <?php foreach ($links as $lnk): ?>
                        <?php
                          if ($lnk->showmode !== \Dimx\AdvObject::SHOW_OFFSCREEN && !$lnk->isHidden() && (!$focusHasZoom || $lnk !== $focusObj)):
                            // Check SHOW FOR restriction
                            if (!empty($lnk->showFor) && $sceneImg !== null) {
                              $sceneUrl = $sceneImg->src;
                              if (!str_ends_with($sceneUrl, $lnk->showFor)) {
                                continue;
                              }
                            }

                            $isIcon = ($lnk->showmode === \Dimx\AdvObject::SHOW_ICON);
                            $imgSrc = ($isIcon && !empty($lnk->icon))
                              ? $lnk->getResolvedIcon()
                              : ($lnk->images['N']->src ?? $lnk->image->src ?? (!empty($lnk->icon) ? $lnk->getResolvedIcon() : null));
                            if ($imgSrc) {
                              $imgSrc = $world->resolveImageUrl($imgSrc);
                            }
                            if ($imgSrc):
                              $baseW = $isIcon
                                ? ($world->iconSize ?? 16)
                                : (!empty($lnk->images['N']->width) ? $lnk->images['N']->width : (!empty($lnk->image->width) ? $lnk->image->width : ($world->iconSize ?? 16)));
                              $baseH = $isIcon
                                ? ($world->iconSize ?? 16)
                                : (!empty($lnk->images['N']->height) ? $lnk->images['N']->height : (!empty($lnk->image->height) ? $lnk->image->height : ($world->iconSize ?? 16)));

                              // Cartesian coordinate conversion (0,0 is lower-left of room scene)
                              $xValid = ($lnk->showX >= 0 && $lnk->showX < $roomW);
                              if ($xValid) {
                                $cartX = $lnk->showX;
                              } else {
                                $range = ($saX2 - $saX1) - $baseW;
                                $cartX = ($range > 0) ? ($saX1 + mt_rand(0, $range)) : $saX1;
                              }

                              $yValid = ($lnk->showY >= 0 && $lnk->showY < $roomH);
                              if ($yValid) {
                                $cartY = $lnk->showY;
                              } else {
                                $cartY = $isIcon ? (int)round($saBaseline / 2) : $saBaseline;
                              }

                              $screenX = 1 + $cartX;
                              $screenY = $roomH - $cartY - $baseH;
                              $dispW = (int)round($factorx * $baseW);
                              $dispH = (int)round($factorx * $baseH);
                              $posX = (int)round($factorx * $screenX);
                              $posY = (int)round($factorx * $screenY);

                              // DimX way layers 6..14 (base layer for room features / portals)
                              $stackpos = 6 + (int)round((($roomH - $cartY) / ($roomH ?: 1)) * (14 - 6));
                              $lnkName = ($lnk instanceof \Dimx\Link) ? $lnk->getDisplayName($currentRoom->id) : ($lnk->name ?? $lnk->id);
                              $lnkDir = $lnk->getDirection($currentRoom->id);
                        ?>
                          <img src="<?= htmlspecialchars($imgSrc) ?>"
                               alt="<?= htmlspecialchars($lnkName) ?>"
                               title="<?= htmlspecialchars($lnkName) ?>"
                               class="dimx-onscreen-obj"
                               data-obj-id="<?= htmlspecialchars($lnk->id) ?>"
                               data-obj-type="w"
                               data-obj-name="<?= htmlspecialchars($lnkName) ?>"
                               data-dir="<?= htmlspecialchars($lnkDir) ?>"
                               style="position:absolute;left:<?= $posX ?>px;top:<?= $posY ?>px;width:<?= $dispW ?>px;height:<?= $dispH ?>px;cursor:pointer;z-index:<?= $stackpos ?>"
                               onclick="clickObject(this)" />
                        <?php endif; endif; ?>
                      <?php endforeach; ?>

                      <!-- Items on scene (positioned) -->
                      <?php foreach ($roomItems as $itm): ?>
                        <?php
                          if ($itm !== $player->container && $itm->showmode !== \Dimx\AdvObject::SHOW_OFFSCREEN && !$itm->isHidden() && (!$focusHasZoom || $itm !== $focusObj)):
                            // Check SHOW FOR restriction
                            $xValid = ($itm->showX >= 0 && $itm->showX < $roomW);
                            $yValid = ($itm->showY >= 0 && $itm->showY < $roomH);
                            if (!empty($itm->showFor) && $sceneImg !== null) {
                              $sceneUrl = $sceneImg->src;
                              $resolvedShowFor = $world->resolveImageUrl($itm->showFor);
                              if (!str_ends_with($sceneUrl, $resolvedShowFor) && !str_ends_with($sceneUrl, $itm->showFor)) {
                                $faceMatches = false;
                                foreach ($currentRoom->images ?? [] as $fImg) {
                                  if (str_ends_with($fImg->src, $resolvedShowFor) || str_ends_with($fImg->src, $itm->showFor)) {
                                    $faceMatches = true;
                                    break;
                                  }
                                }
                                if ($faceMatches) {
                                  continue;
                                }
                                $xValid = false;
                                $yValid = false;
                              }
                            }

                            $isIcon = ($itm->showmode === \Dimx\AdvObject::SHOW_ICON);
                            $imgSrc = ($isIcon && !empty($itm->icon))
                              ? $itm->getResolvedIcon()
                              : ($itm->images['N']->src ?? (!empty($itm->icon) ? $itm->getResolvedIcon() : ($isIcon ? $skin->getItemIcon() : null)));
                            if ($imgSrc) {
                              $imgSrc = $world->resolveImageUrl($imgSrc);
                            }
                            if ($imgSrc):
                              $baseW = $isIcon
                                ? ($world->iconSize ?? 16)
                                : (!empty($itm->images['N']->width) ? $itm->images['N']->width : ($world->iconSize ?? 16));
                              $baseH = $isIcon
                                ? ($world->iconSize ?? 16)
                                : (!empty($itm->images['N']->height) ? $itm->images['N']->height : ($world->iconSize ?? 16));

                              // Cartesian coordinate conversion (0,0 is lower-left of room scene)
                              // If x or y is -1 (or outside bounds, or in a room different from SHOW FOR), fall back to SHOWAREA baseline
                              if ($xValid) {
                                $cartX = $itm->showX;
                              } else {
                                $range = ($saX2 - $saX1) - $baseW;
                                $cartX = ($range > 0) ? ($saX1 + mt_rand(0, $range)) : $saX1;
                              }

                              if ($yValid) {
                                $cartY = $itm->showY;
                              } else {
                                $cartY = $isIcon ? (int)round($saBaseline / 2) : $saBaseline; // Item icons sit on lower half-baseline (5%)
                              }

                              $screenX = 1 + $cartX;
                              $screenY = $roomH - $cartY - $baseH;
                              $dispW = (int)round($factorx * $baseW);
                              $dispH = (int)round($factorx * $baseH);
                              $posX = (int)round($factorx * $screenX);
                              $posY = (int)round($factorx * $screenY);

                              // Stacking depth order (layers 15..204)
                              $stackpos = $isInsideVehicle
                                ? 206 + (int)round((($roomH - $cartY) / ($roomH ?: 1)) * (254 - 206))
                                : 15 + (int)round((($roomH - $cartY) / ($roomH ?: 1)) * (204 - 15));
                        ?>
                          <img src="<?= htmlspecialchars($imgSrc) ?>"
                               alt="<?= htmlspecialchars($itm->name) ?>"
                               title="<?= htmlspecialchars($itm->name) ?>"
                               class="dimx-onscreen-obj"
                               data-obj-id="<?= htmlspecialchars($itm->id) ?>"
                               data-obj-type="i"
                               data-obj-name="<?= htmlspecialchars($itm->name) ?>"
                               style="position:absolute;left:<?= $posX ?>px;top:<?= $posY ?>px;width:<?= $dispW ?>px;height:<?= $dispH ?>px;cursor:pointer;z-index:<?= $stackpos ?>"
                               onclick="clickObject(this)" />
                        <?php endif; endif; ?>
                      <?php endforeach; ?>

                      <!-- Vehicle interior overlay (Layer 201) -->
                      <?php
                        $playerVehicle = ($player->container instanceof \Dimx\AdvObject && $player->container->isVehicle()) ? $player->container : null;
                        if ($playerVehicle && !empty($playerVehicle->innerImage?->src)):
                          $innerImg = $playerVehicle->innerImage;
                          $innerW = (!empty($innerImg->width)) ? (int)round($factorx * $innerImg->width) : $scaledRoomW;
                          $innerH = (!empty($innerImg->height)) ? (int)round($factorx * $innerImg->height) : $scaledRoomH;
                      ?>
                        <div class="vehicle_interiors" style="left:0;top:0;position:absolute;z-index:201;pointer-events:none;">
                          <img src="<?= htmlspecialchars($innerImg->src) ?>"
                               alt="<?= htmlspecialchars($playerVehicle->name) ?>"
                               title="<?= htmlspecialchars($playerVehicle->name) ?>"
                               width="<?= $innerW ?>"
                               height="<?= $innerH ?>"
                               style="width:<?= $innerW ?>px;height:<?= $innerH ?>px;border:0;display:block;" />
                        </div>
                      <?php endif; ?>

                      <!-- Fader overlay (Layer 255) and Focused Object Zoom (Layer 256) -->
                      <?php
                        if ($focusHasZoom && $focusObj !== null && $focusImg !== null && !empty($focusImg->src)):
                          $faderSrc = $skin?->picFader?->src ?? '';
                          $dismissId = htmlspecialchars($activeContainer->id ?? $currentRoom->id ?? '');
                      ?>
                        <!-- Fader overlay mask (Layer 255) -->
                        <div class="fader_box"
                             style="position:absolute;left:0;top:0;width:<?= $scaledRoomW ?>px;height:<?= $scaledRoomH ?>px;z-index:255;cursor:pointer;"
                             onclick="sendCmd('click','<?= $dismissId ?>');if(window.event){window.event.stopPropagation();}"
                             title="Click to dismiss">
                          <?php if (!empty($faderSrc)): ?>
                            <img src="<?= htmlspecialchars($faderSrc) ?>"
                                 alt="Dismiss"
                                 style="width:<?= $scaledRoomW ?>px;height:<?= $scaledRoomH ?>px;display:block;opacity:0.75;" />
                          <?php else: ?>
                            <div style="width:<?= $scaledRoomW ?>px;height:<?= $scaledRoomH ?>px;background-color:rgba(255,255,255,0.65);"></div>
                          <?php endif; ?>
                        </div>

                        <!-- Focused Object Zoom (Layer 256) -->
                        <?php
                          $focusBaseW = !empty($focusImg->width) ? $focusImg->width : ($world->iconSize ?? 16);
                          $focusBaseH = !empty($focusImg->height) ? $focusImg->height : ($world->iconSize ?? 16);

                          if ($isZoomImg) {
                            $focusCartX = (int)round(($roomW - $focusBaseW) / 2);
                            $focusCartY = (int)round(($roomH - $focusBaseH) / 2);
                          } else {
                            $xValid = ($focusObj->showX >= 0 && $focusObj->showX < $roomW);
                            if ($xValid) {
                              $focusCartX = $focusObj->showX;
                            } else {
                              $range = ($saX2 - $saX1) - $focusBaseW;
                              $focusCartX = ($range > 0) ? ($saX1 + (abs(crc32($focusObj->id)) % $range)) : $saX1;
                            }

                            $yValid = ($focusObj->showY >= 0 && $focusObj->showY < $roomH);
                            if ($yValid) {
                              $focusCartY = $focusObj->showY;
                            } else {
                              $focusCartY = ($focusObj->showmode === \Dimx\AdvObject::SHOW_ICON)
                                ? (int)round($saBaseline / 2)
                                : $saBaseline;
                            }
                          }

                          $focusScreenX = 1 + $focusCartX;
                          $focusScreenY = $roomH - $focusCartY - $focusBaseH;
                          $focusDispW   = (int)round($factorx * $focusBaseW);
                          $focusDispH   = (int)round($factorx * $focusBaseH);
                          $focusPosX    = (int)round($factorx * $focusScreenX);
                          $focusPosY    = (int)round($factorx * $focusScreenY);

                          // Clamp to keep within visible scene boundaries
                          $focusPosX = max(0, min($focusPosX, $scaledRoomW - $focusDispW));
                          $focusPosY = max(0, min($focusPosY, $scaledRoomH - $focusDispH));
                          $focusName = ($focusObj instanceof \Dimx\Link && $currentRoom !== null)
                            ? $focusObj->getDisplayName($currentRoom->id)
                            : $focusObj->name;
                        ?>
                        <img src="<?= htmlspecialchars($focusImg->src) ?>"
                             alt="<?= htmlspecialchars($focusName) ?>"
                             title="<?= htmlspecialchars($focusName) ?>"
                             class="dimx-onscreen-obj"
                             data-obj-id="<?= htmlspecialchars($focusObj->id) ?>"
                             data-obj-type="<?= htmlspecialchars($focusObj->getTypePrefix()) ?>"
                             data-obj-name="<?= htmlspecialchars($focusName) ?>"
                             style="position:absolute;left:<?= $focusPosX ?>px;top:<?= $focusPosY ?>px;width:<?= $focusDispW ?>px;height:<?= $focusDispH ?>px;cursor:pointer;z-index:256;"
                             onclick="clickObject(this)" />
                      <?php endif; ?>
                    </div>

                    <!-- Description / main messages output -->
                    <?php
                      $showContainerDesc = ($focusObj === null || $focusObj === $activeContainer || $focusObj === $currentRoom);
                      $activeContainerDesc = ($showContainerDesc && $activeContainer) ? $activeContainer->evalDescription($player) : '';
                    ?>
                    <div class="dimx-console" id="consoleBox">
                      <?php if ($activeContainerDesc !== ''): ?>
                        <div class="dimx-room-desc"><?= nl2br($activeContainerDesc) ?></div>
                      <?php endif; ?>
                      <?php if (!empty($consoleMessages)): ?>
                        <?= nl2br(implode("\n", $consoleMessages)) ?>
                      <?php endif; ?>
                    </div>
                    </td>

                    <!-- #dashboard: Navigation controls, inventory, stats -->
                    <td id="dashboard">
                    <!-- Navigation / Exits (Navpad) -->
                    <?php
                      $isMultiface = $currentRoom && $currentRoom->hasSeveralFaces();
                      if ($currentRoom !== null) {
                          if ($currentRoom->hasSeveralFaces()) {
                              if ($currentRoom->getExactImage($player->facing) === null) {
                                  $player->facing = (string)array_key_first($currentRoom->images);
                              }
                          } elseif (count($currentRoom->images) === 1) {
                              $player->facing = (string)array_key_first($currentRoom->images);
                          }
                      }
                      $facing = strtoupper($player->facing ?? 'N');
                      $compassLinks = [
                          'N' => null,
                          'W' => null,
                          'E' => null,
                          'S' => null,
                      ];
                      $otherLinks = [];
                      $forwardLink = null;
                      $turnLeftFace = null;
                      $turnRightFace = null;
                      $revFace = null;

                      if ($isMultiface) {
                          $waysPool = $links;
                          // 1. Forward link in player's current facing
                          foreach ($waysPool as $idx => $link) {
                              $linkDir = strtoupper(trim($link->getDirection($currentRoom->id)));
                              if ($linkDir === $facing) {
                                  $forwardLink = $link;
                                  unset($waysPool[$idx]);
                                  break;
                              }
                          }
                          // Remove links facing left, right, reverse if room has an image in that face
                          $turnLeftFace = \Dimx\Character::nextFace($facing, 'l');
                          $turnRightFace = \Dimx\Character::nextFace($facing, 'r');
                          $revFace = \Dimx\Character::getOppositeDirection($facing);

                          foreach ($waysPool as $idx => $link) {
                              $linkDir = strtoupper(trim($link->getDirection($currentRoom->id)));
                              if ($linkDir === $turnLeftFace && $currentRoom->getExactImage($turnLeftFace) !== null) {
                                  unset($waysPool[$idx]);
                              } elseif ($linkDir === $turnRightFace && $currentRoom->getExactImage($turnRightFace) !== null) {
                                  unset($waysPool[$idx]);
                              } elseif ($linkDir === $revFace && $currentRoom->getExactImage($revFace) !== null) {
                                  unset($waysPool[$idx]);
                              }
                          }
                          $otherLinks = array_values($waysPool);
                      } else {
                          foreach ($links as $link) {
                              $linkDir = strtoupper(trim($link->getDirection($currentRoom->id)));
                              $relDir = \Dimx\Character::getRelativeDirection($linkDir, $facing);
                              if (in_array($relDir, ['N', 'W', 'E', 'S'], true)) {
                                  if ($compassLinks[$relDir] === null) {
                                      $compassLinks[$relDir] = $link;
                                  } elseif (empty($compassLinks[$relDir]->icon) && (!empty($link->icon) || $link->isOpenable())) {
                                      $otherLinks[] = $compassLinks[$relDir];
                                      $compassLinks[$relDir] = $link;
                                  } else {
                                      $otherLinks[] = $link;
                                  }
                              } else {
                                  $otherLinks[] = $link;
                              }
                          }
                          // If cell N is free and an Up link exists, place it in cell N
                          if ($compassLinks['N'] === null) {
                              foreach ($otherLinks as $idx => $link) {
                                  $d = strtoupper(trim($link->getDirection($currentRoom->id)));
                                  if ($d === 'U' || $d === 'UP') {
                                      $compassLinks['N'] = $link;
                                      unset($otherLinks[$idx]);
                                      break;
                                  }
                              }
                          }
                          // If cell S is free and a Down link exists (e.g. w6 in bar), place it in cell S
                          if ($compassLinks['S'] === null) {
                              foreach ($otherLinks as $idx => $link) {
                                  $d = strtoupper(trim($link->getDirection($currentRoom->id)));
                                  if ($d === 'D' || $d === 'DOWN') {
                                      $compassLinks['S'] = $link;
                                      unset($otherLinks[$idx]);
                                      break;
                                  }
                              }
                          }
                          $otherLinks = array_values($otherLinks);
                      }
                    ?>
                    <table id="navpad" border="0" cellpadding="2" cellspacing="0" style="background-color: <?= htmlspecialchars($skin->panelBgColor ?: 'SILVER') ?>;" bgcolor="<?= htmlspecialchars($skin->panelBgColor ?: 'SILVER') ?>">
                      <tbody>
                        <!-- Row 1: Cells 1, 2, 3 -->
                        <tr>
                          <!-- Cell 1: Empty -->
                          <td><img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" /></td>
                          <!-- Cell 2: Forward exit in multi-face, or North/Up exit in compass -->
                          <td>
                            <?php if ($isMultiface): ?>
                              <?php if (!empty($forwardLink)): ?>
                                <?php
                                  $actualDir = $forwardLink->getDirection($currentRoom->id);
                                  $linkDisplayName = ($forwardLink instanceof \Dimx\Link)
                                    ? $forwardLink->getDisplayName($currentRoom->id)
                                    : (!empty($forwardLink->name) && $forwardLink->name !== ($forwardLink->id ?? '') ? $forwardLink->name : \Dimx\Link::getExtendedDirectionName($actualDir));
                                  // In multiface navpad, forward direction arrow is always North pointing arrow (straight ahead)
                                  $linkIcon = $forwardLink->getResolvedIcon($skin->getWayIcon('N'));
                                ?>
                                <a href="#" class="dimx-nav-btn dimx-onscreen-obj" data-obj-id="<?= htmlspecialchars(!empty($forwardLink->id) ? $forwardLink->id : $actualDir) ?>" data-obj-type="w" data-obj-name="<?= htmlspecialchars($linkDisplayName) ?>" data-dir="<?= htmlspecialchars($actualDir) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" onclick="sendCmd('go','<?= htmlspecialchars(!empty($forwardLink->id) ? $forwardLink->id : $actualDir) ?>');if(window.event){window.event.stopPropagation();}return false;">
                                  <img src="<?= htmlspecialchars($linkIcon) ?>" width="16" height="16" alt="<?= htmlspecialchars($linkDisplayName) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php else: ?>
                              <?php if (!empty($compassLinks['N'])): ?>
                                <?php
                                  $link = $compassLinks['N'];
                                  $actualDir = $link->getDirection($currentRoom->id);
                                  $linkDisplayName = ($link instanceof \Dimx\Link)
                                    ? $link->getDisplayName($currentRoom->id)
                                    : (!empty($link->name) && $link->name !== ($link->id ?? '') ? $link->name : \Dimx\Link::getExtendedDirectionName($actualDir));
                                  $linkIcon = $link->getResolvedIcon(in_array(strtoupper($actualDir), ['U', 'UP'], true) ? $skin->getWayIcon('U') : $skin->getWayIcon('N'));
                                ?>
                                <a href="#" class="dimx-nav-btn dimx-onscreen-obj" data-obj-id="<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>" data-obj-type="w" data-obj-name="<?= htmlspecialchars($linkDisplayName) ?>" data-dir="<?= htmlspecialchars($actualDir) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" onclick="sendCmd('go','<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>');if(window.event){window.event.stopPropagation();}return false;">
                                  <img src="<?= htmlspecialchars($linkIcon) ?>" width="16" height="16" alt="<?= htmlspecialchars($linkDisplayName) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php endif; ?>
                          </td>
                          <!-- Cell 3: Empty -->
                          <td><img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" /></td>
                        </tr>
                        <!-- Row 2: Cells 4, 5 (Center), 6 -->
                        <tr>
                          <!-- Cell 4: Rotate Left in multi-face, or West exit in compass -->
                          <td>
                            <?php if ($isMultiface): ?>
                              <?php if ($currentRoom->getExactImage($turnLeftFace) !== null): ?>
                                <?php $rotLeftLabel = htmlspecialchars(I18n::t('Rotate Left')); ?>
                                <a href="#" class="dimx-nav-btn" title="<?= $rotLeftLabel ?>" onclick="sendCmd('rotl','');return false;">
                                  <img src="<?= htmlspecialchars($skin->getRotLIcon()) ?>" width="16" height="16" alt="<?= $rotLeftLabel ?>" title="<?= $rotLeftLabel ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php else: ?>
                              <?php if (!empty($compassLinks['W'])): ?>
                                <?php
                                  $link = $compassLinks['W'];
                                  $actualDir = $link->getDirection($currentRoom->id);
                                  $linkDisplayName = ($link instanceof \Dimx\Link)
                                    ? $link->getDisplayName($currentRoom->id)
                                    : (!empty($link->name) && $link->name !== ($link->id ?? '') ? $link->name : \Dimx\Link::getExtendedDirectionName($actualDir));
                                  $linkIcon = $link->getResolvedIcon($skin->getWayIcon('W'));
                                ?>
                                <a href="#" class="dimx-nav-btn dimx-onscreen-obj" data-obj-id="<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>" data-obj-type="w" data-obj-name="<?= htmlspecialchars($linkDisplayName) ?>" data-dir="<?= htmlspecialchars($actualDir) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" onclick="sendCmd('go','<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>');if(window.event){window.event.stopPropagation();}return false;">
                                  <img src="<?= htmlspecialchars($linkIcon) ?>" width="16" height="16" alt="<?= htmlspecialchars($linkDisplayName) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php endif; ?>
                          </td>
                          <!-- Cell 5: Center (Empty) -->
                          <td><img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" /></td>
                          <!-- Cell 6: Rotate Right in multi-face, or East exit in compass -->
                          <td>
                            <?php if ($isMultiface): ?>
                              <?php if ($currentRoom->getExactImage($turnRightFace) !== null): ?>
                                <?php $rotRightLabel = htmlspecialchars(I18n::t('Rotate Right')); ?>
                                <a href="#" class="dimx-nav-btn" title="<?= $rotRightLabel ?>" onclick="sendCmd('rotr','');return false;">
                                  <img src="<?= htmlspecialchars($skin->getRotRIcon()) ?>" width="16" height="16" alt="<?= $rotRightLabel ?>" title="<?= $rotRightLabel ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php else: ?>
                              <?php if (!empty($compassLinks['E'])): ?>
                                <?php
                                  $link = $compassLinks['E'];
                                  $actualDir = $link->getDirection($currentRoom->id);
                                  $linkDisplayName = ($link instanceof \Dimx\Link)
                                    ? $link->getDisplayName($currentRoom->id)
                                    : (!empty($link->name) && $link->name !== ($link->id ?? '') ? $link->name : \Dimx\Link::getExtendedDirectionName($actualDir));
                                  $linkIcon = $link->getResolvedIcon($skin->getWayIcon('E'));
                                ?>
                                <a href="#" class="dimx-nav-btn dimx-onscreen-obj" data-obj-id="<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>" data-obj-type="w" data-obj-name="<?= htmlspecialchars($linkDisplayName) ?>" data-dir="<?= htmlspecialchars($actualDir) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" onclick="sendCmd('go','<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>');if(window.event){window.event.stopPropagation();}return false;">
                                  <img src="<?= htmlspecialchars($linkIcon) ?>" width="16" height="16" alt="<?= htmlspecialchars($linkDisplayName) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php endif; ?>
                          </td>
                        </tr>
                        <!-- Row 3: Cells 7, 8, 9 -->
                        <tr>
                          <!-- Cell 7: Empty -->
                          <td><img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" /></td>
                          <!-- Cell 8: Reverse in multi-face, or South/Down exit in compass -->
                          <td>
                            <?php if ($isMultiface): ?>
                              <?php if ($currentRoom->getExactImage($revFace) !== null): ?>
                                <?php $revLabel = htmlspecialchars(I18n::t('Reverse')); ?>
                                <a href="#" class="dimx-nav-btn" title="<?= $revLabel ?>" onclick="sendCmd('rev','');return false;">
                                  <img src="<?= htmlspecialchars($skin->getRevIcon()) ?>" width="16" height="16" alt="<?= $revLabel ?>" title="<?= $revLabel ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php else: ?>
                              <?php if (!empty($compassLinks['S'])): ?>
                                <?php
                                  $link = $compassLinks['S'];
                                  $actualDir = $link->getDirection($currentRoom->id);
                                  $linkDisplayName = ($link instanceof \Dimx\Link)
                                    ? $link->getDisplayName($currentRoom->id)
                                    : (!empty($link->name) && $link->name !== ($link->id ?? '') ? $link->name : \Dimx\Link::getExtendedDirectionName($actualDir));
                                  $linkIcon = $link->getResolvedIcon(in_array(strtoupper($actualDir), ['D', 'DOWN'], true) ? $skin->getWayIcon('D') : $skin->getWayIcon('S'));
                                ?>
                                <a href="#" class="dimx-nav-btn dimx-onscreen-obj" data-obj-id="<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>" data-obj-type="w" data-obj-name="<?= htmlspecialchars($linkDisplayName) ?>" data-dir="<?= htmlspecialchars($actualDir) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" onclick="sendCmd('go','<?= htmlspecialchars(!empty($link->id) ? $link->id : $actualDir) ?>');if(window.event){window.event.stopPropagation();}return false;">
                                  <img src="<?= htmlspecialchars($linkIcon) ?>" width="16" height="16" alt="<?= htmlspecialchars($linkDisplayName) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" style="border:0;display:block" />
                                </a>
                              <?php else: ?>
                                <img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" />
                              <?php endif; ?>
                            <?php endif; ?>
                          </td>
                          <!-- Cell 9: Empty -->
                          <td><img src="<?= htmlspecialchars($skin->getSpacerIcon()) ?>" width="16" height="16" alt="" style="display:block;border:0" /></td>
                        </tr>
                      </tbody>
                    </table>

                    <!-- Other remaining exits (e.g. non-compass or duplicate directions) -->
                    <?php if (!empty($otherLinks)): ?>
                      <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;justify-content:center">
                        <?php foreach ($otherLinks as $link): ?>
                          <?php
                            $dir = $link->getDirection($currentRoom->id);
                            $dirExtended = \Dimx\Link::getExtendedDirectionName($dir);
                            $relIconDir = \Dimx\Character::getRelativeDirection($dir, $facing);
                            $otherIcon = $link->getResolvedIcon($skin->getWayIcon($relIconDir !== '' ? $relIconDir : $dir));
                            $linkDisplayName = ($link instanceof \Dimx\Link)
                              ? $link->getDisplayName($currentRoom->id)
                              : (!empty($link->name) && $link->name !== ($link->id ?? '') ? $link->name : $dirExtended);
                          ?>
                          <button type="button" class="dimx-btn dimx-onscreen-obj" data-obj-id="<?= htmlspecialchars(!empty($link->id) ? $link->id : $dir) ?>" data-obj-type="w" data-obj-name="<?= htmlspecialchars($linkDisplayName) ?>" data-dir="<?= htmlspecialchars($dir) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" onclick="sendCmd('go','<?= htmlspecialchars(!empty($link->id) ? $link->id : $dir) ?>');if(window.event){window.event.stopPropagation();}">
                            <img src="<?= htmlspecialchars($otherIcon) ?>" width="16" height="16" alt="<?= htmlspecialchars($linkDisplayName) ?>" title="<?= htmlspecialchars($linkDisplayName) ?>" style="vertical-align:middle;border:0" />
                            <?= htmlspecialchars($linkDisplayName) ?>
                          </button>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                    <?php if (empty($links)): ?>
                      <div style="font-size:12px;color:#64748b;text-align:center;margin-bottom:12px"><?= htmlspecialchars(I18n::t('No visible exits.')) ?></div>
                    <?php endif; ?>

                    <!-- People in room (offscreen characters) -->
                    <?php
                      $offscreenChars = array_filter($occupants, fn($c) => $c !== $player && $c->showmode === \Dimx\AdvObject::SHOW_OFFSCREEN);
                    ?>
                    <?php if (!empty($offscreenChars)): ?>
                      <div class="dimx-section-title" style="color:#a78bfa"><?= htmlspecialchars(I18n::t('People')) ?></div>
                      <div style="display:flex;flex-direction:column;gap:4px;margin-bottom:10px">
                        <?php foreach ($offscreenChars as $oc): ?>
                          <?php
                            $charIcon = $oc->getResolvedIcon($oc instanceof \Dimx\Player ? $skin->getPlayerIcon() : $skin->getCharacterIcon());
                          ?>
                          <div>
                            <a href="javascript:void(0)"
                               class="dimx-onscreen-obj"
                               data-obj-id="<?= htmlspecialchars($oc->id) ?>"
                               data-obj-type="c"
                               data-obj-name="<?= htmlspecialchars($oc->name) ?>"
                               onclick="clickObject(this)"
                               style="color:#e2e8f0;text-decoration:none;font-size:12px;cursor:pointer;display:inline-flex;align-items:center;gap:6px">
                               <?php if (!empty($charIcon)): ?>
                                 <img src="<?= htmlspecialchars($charIcon) ?>" alt="<?= htmlspecialchars($oc->name) ?>" style="width:20px;height:20px;object-fit:contain;vertical-align:middle;border-radius:2px" />
                               <?php else: ?>
                                 <span>👤</span>
                               <?php endif; ?>
                               <span><?= htmlspecialchars($oc->name) ?></span>
                            </a>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>

                    <!-- Items in room (offscreen items) -->
                    <?php
                      $offscreenItems = array_filter($roomItems, fn($itm) =>
                        !($itm instanceof \Dimx\Character) &&
                        ($itm->showmode === \Dimx\AdvObject::SHOW_OFFSCREEN || $sceneImg === null)
                      );
                    ?>
                    <?php if (!empty($offscreenItems)): ?>
                      <div class="dimx-section-title" style="color:#38bdf8"><?= htmlspecialchars(I18n::t('Items')) ?></div>
                      <div style="display:flex;flex-direction:column;gap:4px;margin-bottom:10px">
                        <?php foreach ($offscreenItems as $itm): ?>
                          <?php
                            $itemIcon = $itm->getResolvedIcon($skin->getItemIcon());
                          ?>
                          <div>
                            <a href="javascript:void(0)"
                               class="dimx-onscreen-obj"
                               data-obj-id="<?= htmlspecialchars($itm->id) ?>"
                               data-obj-type="i"
                               data-obj-name="<?= htmlspecialchars($itm->name) ?>"
                               onclick="clickObject(this)"
                               style="color:#e2e8f0;text-decoration:none;font-size:12px;cursor:pointer;display:inline-flex;align-items:center;gap:6px">
                               <?php if (!empty($itemIcon)): ?>
                                 <img src="<?= htmlspecialchars($itemIcon) ?>" alt="<?= htmlspecialchars($itm->name) ?>" style="width:20px;height:20px;object-fit:contain;vertical-align:middle;border-radius:2px" />
                               <?php else: ?>
                                 <span>📦</span>
                               <?php endif; ?>
                               <span><?= htmlspecialchars($itm->name) ?></span>
                            </a>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                    <!-- Inventory -->
                    <div class="dimx-section-title" style="color:#94a3b8;text-transform:uppercase">🎒 <?= htmlspecialchars(I18n::t('Inventory')) ?></div>
                    <div style="display:flex;flex-direction:column;gap:4px;margin-bottom:10px">
                      <?php foreach ($inventory as $item): ?>
                        <?php
                          $itemIcon = $item->getResolvedIcon($skin->getItemIcon());
                        ?>
                        <div style="background:rgba(255,255,255,0.06);padding:3px 6px;border-radius:3px;font-size:12px">
                          <a href="javascript:void(0)"
                             class="dimx-onscreen-obj"
                             data-obj-id="<?= htmlspecialchars($item->id) ?>"
                             data-obj-type="i"
                             data-obj-name="<?= htmlspecialchars($item->name) ?>"
                             onclick="clickObject(this)"
                             style="color:#e2e8f0;text-decoration:none;cursor:pointer;display:inline-flex;align-items:center;gap:6px"
                             title="<?= htmlspecialchars(I18n::t('Click to select this item')) ?>">
                            <?php if (!empty($itemIcon)): ?>
                              <img src="<?= htmlspecialchars($itemIcon) ?>" alt="<?= htmlspecialchars($item->name) ?>" style="width:18px;height:18px;object-fit:contain;vertical-align:middle;border-radius:2px" />
                            <?php else: ?>
                              <span>📦</span>
                            <?php endif; ?>
                            <b><?= htmlspecialchars($item->name) ?></b>
                          </a>
                        </div>
                      <?php endforeach; ?>
                      <?php if (empty($inventory)): ?>
                        <span style="font-size:11px;color:#64748b"><?= htmlspecialchars(I18n::t('Empty.')) ?></span>
                      <?php endif; ?>
                    </div>

                    <!-- Stats -->
                    <div class="dimx-section-title" style="color:#94a3b8;text-transform:uppercase">📊 <?= htmlspecialchars(I18n::t('Stats')) ?></div>
                    <div style="font-size:12px;line-height:1.6">
                      <?php
                      $hasStats = false;
                      foreach ($player->getProperties() as $statKey => $statVal) {
                          if (is_string($statKey) && $statKey !== '' && $statKey[0] >= 'A' && $statKey[0] <= 'Z') {
                              $hasStats = true;
                              if (is_bool($statVal)) {
                                  $valDisplay = $statVal ? '1' : '0';
                              } elseif (is_scalar($statVal)) {
                                  $valDisplay = (string)$statVal;
                              } else {
                                  $valDisplay = json_encode($statVal);
                              }
                              ?>
                              <div><b><?= htmlspecialchars($statKey) ?>:</b> <?= htmlspecialchars($valDisplay) ?></div>
                              <?php
                          }
                      }
                      if (!$hasStats): ?>
                        <span style="font-size:11px;color:#64748b"><?= htmlspecialchars(I18n::t('None.')) ?></span>
                      <?php endif; ?>
                    </div>
                    </td>
                  </tr>
                </table>

              </div>

              <!-- CELL B: Right cell of top row (255px wide, ACTIONS panel) -->
              <?php
                $ctrlsStyle = 'background-color:' . htmlspecialchars($skin->panelBgColor ?: 'SILVER') . ';';
                if (!empty($skin->panelBackground)) {
                    $ctrlsStyle .= "background-image:url('" . htmlspecialchars($skin->panelBackground) . "');";
                }
              ?>
              <div id="ctrls" style="<?= $ctrlsStyle ?>">
                <?php
                  $activePanels = $player->getActivePanels();
                  $activePanel  = $activePanels[0] ?? $world->defaultPanel;
                  $hasTxtBox    = false;
                  foreach ($activePanels as $ap) {
                      if ($ap->getButton('txtBox') !== null) {
                          $hasTxtBox = true;
                          break;
                      }
                  }
                ?>
                <div id="cmdPrompt" class="dimx-cmd-prompt" title="<?= htmlspecialchars(I18n::t('Click to cancel pending command')) ?>" onclick="clearPendingCmd()"></div>
                <form id="cmdForm" data-panel-id="<?= htmlspecialchars($panelIdsAttr) ?>" method="POST" action="multiplayer.php" style="margin:0" onsubmit="return handleFormSubmit(event)">
                  <input type="hidden" name="cmd"  id="cmdInput"  value="look" />
                  <input type="hidden" name="arg0" id="arg0Input" value="" />
                  <input type="hidden" name="arg1" id="arg1Input" value="" />
                  <input type="hidden" name="view" id="viewInput" value="scene" />
                  <?php foreach ($activePanels as $idx => $ap): ?>
                    <?php if ($idx > 0): ?><br /><?php endif; ?>
                    <?= $ap->toHtml($skin, $world, $player->container ?? $player, $player) ?>
                  <?php endforeach; ?>
                </form>
                <?php if ($musicEnabled): ?>
                  <audio id="bgplayer"<?= ($bgMusic !== null && !empty($bgMusic['src'])) ? ' src="' . htmlspecialchars($bgMusic['src']) . '"' : '' ?><?= (!empty($bgMusic['loop'])) ? ' loop' : '' ?> hidden style="display:none"></audio>
                <?php endif; ?>
              </div>

            </div>

            <!-- SECOND ROW: 15% height, single cell C spanning all width -->
            <div class="dimx-row-bottom">
              <!-- CELL C: Messages -->
              <div id="msgs">
                <?php
                  $rawListStyle = trim($skin->listStyle ?? '');
                  if (preg_match('/\{([^}]*)\}/', $rawListStyle, $lsm)) {
                      $inlineListStyle = trim($lsm[1]);
                  } else {
                      $inlineListStyle = trim($rawListStyle, " \t\n\r\0\x0B{}");
                  }
                ?>
                <div id="chatBox"<?= $inlineListStyle !== '' ? ' style="' . htmlspecialchars($inlineListStyle) . '"' : '' ?>>
                  <?php foreach (($context['chat'] ?? []) as $chatMsg): ?>
                    <div id="msg_<?= htmlspecialchars((string)($chatMsg['id'] ?? '')) ?>" class="chat-line">
                      <a href="javascript:void(0)" class="chat-pop-btn" onclick="popMsg('<?= htmlspecialchars((string)($chatMsg['id'] ?? '')) ?>')" title="<?= htmlspecialchars(I18n::t('Dismiss message')) ?>">✕</a>
                      <span class="chat-line-sender"><?= htmlspecialchars($chatMsg['sender'] ?? '') ?>:</span>
                      <?= ($chatMsg['text'] ?? '') ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <?php if ($soundsEnabled && !empty($soundUrl)): ?>
                  <audio id="sndplayer" src="<?= htmlspecialchars($soundUrl) ?>" autoplay hidden style="display:none"><source src="<?= htmlspecialchars($soundUrl) ?>" type="audio/wav"></audio>
                <?php endif; ?>
                <?php if ($musicEnabled): ?>
                  <!-- bgplayer moved to #ctrls -->
                <?php endif; ?>
              </div>
            </div>

          </div>

          <script>
            // ---- Command definitions and argument models ----
            const I18N_UI = <?= json_encode([
              'dismissMessage' => I18n::t('Dismiss message'),
              'selectTargetFor' => I18n::t('Select target object for %s (Click to cancel)'),
              'promptUseWith' => I18n::t('👉 Use %s WITH ... (click target object)'),
              'promptGiveTo' => I18n::t('👉 Give %s TO ... (click recipient character)'),
              'promptPutIn' => I18n::t('👉 Put %s IN ... (click target container)'),
            ], JSON_UNESCAPED_UNICODE) ?>;
            const COMMAND_DEFS = {
              'use': {
                noArgs: 1,
                model: 'O',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Use ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an object on screen to USE (or click another command to cancel)'), JSON_UNESCAPED_UNICODE) ?>
              },
              'use2': {
                noArgs: 2,
                model: 'OO',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Use ... With ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an item to USE, then click an object to use it WITH'), JSON_UNESCAPED_UNICODE) ?>
              },
              'usewith': {
                noArgs: 2,
                model: 'OO',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Use ... With ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an item to USE, then click an object to use it WITH'), JSON_UNESCAPED_UNICODE) ?>
              },
              'look': {
                noArgs: 1,
                model: 'O',
                allowDouble: true,
                desc: <?= json_encode(I18n::t('Look ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an object to LOOK at (or click Look again to inspect the room)'), JSON_UNESCAPED_UNICODE) ?>
              },
              'click': {
                noArgs: 1,
                model: 'O',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Click ...'), JSON_UNESCAPED_UNICODE) ?>
              },
              'pick': {
                noArgs: 1,
                model: 'O',
                allowDouble: true,
                desc: <?= json_encode(I18n::t('PickUp ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an item to PICK UP (or click PickUp again to pick everything)'), JSON_UNESCAPED_UNICODE) ?>
              },
              'drop': {
                noArgs: 1,
                model: 'O',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Drop ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an item in inventory to DROP'), JSON_UNESCAPED_UNICODE) ?>
              },
              'open': {
                noArgs: 1,
                model: 'O',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Open ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an object or door to OPEN'), JSON_UNESCAPED_UNICODE) ?>
              },
              'close': {
                noArgs: 1,
                model: 'O',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Close ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an object or door to CLOSE'), JSON_UNESCAPED_UNICODE) ?>
              },
              'search': { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Search'), JSON_UNESCAPED_UNICODE) ?> },
              'put': {
                noArgs: 2,
                model: 'OO',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Put ... In ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an item to PUT, then click a container to put it IN'), JSON_UNESCAPED_UNICODE) ?>
              },
              'give': {
                noArgs: 2,
                model: 'OO',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Give ... To ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click an item to GIVE, then click a character to give it TO'), JSON_UNESCAPED_UNICODE) ?>
              },
              'enter': {
                noArgs: 1,
                model: 'O',
                allowDouble: false,
                desc: <?= json_encode(I18n::t('Enter ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click a vehicle to ENTER'), JSON_UNESCAPED_UNICODE) ?>
              },
              'help':    { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Help'), JSON_UNESCAPED_UNICODE) ?> },
              'profile':  { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Profile'), JSON_UNESCAPED_UNICODE) ?> },
              'chgpass':  { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Change Password'), JSON_UNESCAPED_UNICODE) ?> },
              'delacct':  { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Delete Profile'), JSON_UNESCAPED_UNICODE) ?> },
              'saveprof': { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Save'), JSON_UNESCAPED_UNICODE) ?> },
              'save':    { noArgs: 0, model: 'T', desc: <?= json_encode(I18n::t('Save'), JSON_UNESCAPED_UNICODE) ?> },
              'logout': { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Disconnect'), JSON_UNESCAPED_UNICODE) ?> },
              'exit':   { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Exit'), JSON_UNESCAPED_UNICODE) ?> },
              'clear':  { noArgs: 0, model: '',  desc: <?= json_encode(I18n::t('Clear'), JSON_UNESCAPED_UNICODE) ?> },
              'say': {
                noArgs: 1,
                model: 'TO',
                allowDouble: true,
                desc: <?= json_encode(I18n::t('Say ... To ...'), JSON_UNESCAPED_UNICODE) ?>,
                prompt: <?= json_encode(I18n::t('👉 Click a character to SPEAK TO (or click Say again to speak aloud)'), JSON_UNESCAPED_UNICODE) ?>
              }
            };

            // Pending command state
            let pendingCmd   = '';
            let pendingArgs  = [];
            let pendingNames = [];

            function getCommandDef(cmd) {
              if (COMMAND_DEFS[cmd]) {
                return COMMAND_DEFS[cmd];
              }
              const btn = document.getElementById('btn_' + cmd) || document.querySelector('#ctrls [data-cmd="' + cmd + '"]');
              const model = (btn?.dataset?.model || btn?.getAttribute?.('data-model') || '').trim().toUpperCase();
              const title = (btn?.title || btn?.innerText || cmd).trim();
              let noArgs = 0;
              if (model === 'OO') {
                noArgs = 2;
              } else if (model === 'O' || model === 'TO') {
                noArgs = 1;
              }
              return {
                noArgs: noArgs,
                model: model,
                allowDouble: false,
                desc: title,
                prompt: noArgs > 0 ? ('👉 ' + title) : ''
              };
            }

            /**
             * Identify an on-screen object from a DOM element, jQuery wrapper, or DimensioneX string ref.
             * Returns { id: string, type: string, name: string, fullId: string } or null.
             */
            function identifyObject(target) {
              if (!target) return null;
              let type = 'i';
              let id = '';
              let name = '';

              if (typeof target === 'string') {
                // DimensioneX string format: "type!id|name" or "type!id" or just "id"
                const bang = target.indexOf('!');
                const pipe = target.indexOf('|', bang + 1);
                if (bang >= 0) {
                  type = target.substring(0, bang);
                  if (pipe > bang) {
                    id = target.substring(bang + 1, pipe);
                    name = target.substring(pipe + 1);
                  } else {
                    id = target.substring(bang + 1);
                    name = id;
                  }
                } else {
                  id = target;
                  name = target;
                }
              } else if (typeof target === 'object') {
                // DOM element or jQuery object
                const el = (target.jquery ? target[0] : target);
                const host = (el.closest ? el.closest('.dimx-onscreen-obj') : null) || el;
                id = host.dataset?.objId || host.dataset?.id || host.getAttribute('data-obj-id') || host.getAttribute('data-id') || '';
                type = host.dataset?.objType || host.dataset?.type || host.getAttribute('data-obj-type') || 'i';
                name = host.dataset?.objName || host.dataset?.name || host.getAttribute('data-obj-name') || host.title || host.alt || host.innerText || id;
              }

              id = String(id).trim();
              if (!id) return null;

              return {
                id: id,
                type: String(type).trim().toLowerCase(),
                name: String(name).trim(),
                fullId: type + '!' + id
              };
            }

            let lastClickedObjTime = 0;
            let lastClickedObjId = null;

            /**
             * Handle interaction with any on-screen object (character, room item, inventory, link).
             * Works for objects placed anywhere on screen: scene, console messages, cell B, or subcell E.
             */
            function clickObject(target, fallbackParam = '') {
              const now = Date.now();
              const obj = identifyObject(target);
              if (!obj) {
                return;
              }

              // Debounce duplicate invocations from inline onclick + delegated listener
              if (obj.id === lastClickedObjId && (now - lastClickedObjTime) < 150) {
                return;
              }
              lastClickedObjTime = now;
              lastClickedObjId = obj.id;

              // 1. If no command is currently awaiting target:
              if (!pendingCmd) {
                if (obj.type === 'w') {
                  const host = (typeof target === 'object' && target) ? ((target.jquery ? target[0] : target).closest?.('.dimx-onscreen-obj') || target) : null;
                  const dir = host?.dataset?.dir || host?.getAttribute?.('data-dir') || fallbackParam || obj.id;
                  sendCmd('go', obj.id || dir);
                } else {
                  // Direct click on object inspects it (click / onLook)
                  sendCmd('click', obj.id);
                }
                return;
              }

              // 2. A command is currently awaiting a target:
              // DimensioneX special rule: 'use' on a link/way waypoint translates to 'go'
              if (pendingCmd === 'use' && obj.type === 'w') {
                const host = (typeof target === 'object' && target) ? ((target.jquery ? target[0] : target).closest?.('.dimx-onscreen-obj') || target) : null;
                const dir = host?.dataset?.dir || host?.getAttribute?.('data-dir') || fallbackParam || obj.id;
                clearPendingCmd();
                sendCmd('go', obj.id || dir);
                return;
              }

              // Collect target argument
              pendingArgs.push(obj.id);
              pendingNames.push(obj.name);

              const def = getCommandDef(pendingCmd);
              if (pendingArgs.length >= (def.noArgs || 1)) {
                // All required arguments acquired -> execute command!
                const cmdToSubmit = pendingCmd;
                const firstArg    = pendingArgs[0];
                const secondArg   = pendingArgs.length > 1 ? pendingArgs[1] : '';
                clearPendingCmd();
                if (cmdToSubmit === 'say' || def.model === 'TO') {
                  const tb = document.getElementById('txtBox');
                  const text = (tb && tb.value) ? tb.value : '';
                  submitCmd(cmdToSubmit, text, firstArg);
                } else if ((def.noArgs || 1) === 1) {
                  submitCmd(cmdToSubmit, firstArg, '');
                } else {
                  submitCmd(cmdToSubmit, firstArg, secondArg);
                }
              } else {
                updatePrompt();
              }
            }

            /**
             * Legacy DimensioneX AJAX helper: fetches HTML from url and injects it into #targetId.
             */
            function ajax(targetId, url) {
              const target = document.getElementById(targetId);
              if (!target || !url) return false;
              if (typeof $ !== 'undefined' && typeof $.ajax === 'function') {
                $.ajax({
                  url: url,
                  type: 'GET',
                  dataType: 'html',
                  xhrFields: { withCredentials: true },
                  success: function(html) {
                    $(target).html(html);
                  },
                  error: function(xhr) {
                    target.textContent = 'Error loading content (' + (xhr.status || 'network') + ')';
                  }
                });
              } else {
                fetch(url, { credentials: 'same-origin' })
                  .then(r => r.text())
                  .then(html => { target.innerHTML = html; })
                  .catch(() => { target.textContent = 'Error loading content'; });
              }
              return false;
            }

            /**
             * Generic command button handler for panel buttons (in #ctrls or in-page PanelHtml).
             */
            function handleCommand(cmd, sourceEl = null) {
              if (!sourceEl && typeof window !== 'undefined' && window.event) {
                sourceEl = window.event.currentTarget || window.event.target;
              }
              const def = getCommandDef(cmd);

              // Double-click check: if user presses the same button twice
              if (pendingCmd === cmd && def.allowDouble) {
                clearPendingCmd();
                if (cmd === 'look') {
                  // Look around current room
                  submitCmd('look', '', '');
                  return;
                } else if (cmd === 'pick') {
                  // Pick everything
                  submitCmd('pick', '*', '');
                  return;
                } else if (cmd === 'say') {
                  // Speak aloud
                  const tb = document.getElementById('txtBox');
                  const text = (tb && tb.value) ? tb.value : '';
                  submitCmd('say', text, '*');
                  return;
                }
              }

              // If another command was pending, reset before switching
              if (pendingCmd && pendingCmd !== cmd) {
                clearPendingCmd();
              }

              // Special command: clear cancels pending command
              if (cmd === 'clear') {
                clearPendingCmd();
                return;
              }

              // Special command: help opens world help URL directly on the client without server action
              if (cmd === 'help') {
                clearPendingCmd();
                const helpBtn = sourceEl || document.getElementById('btn_help') || document.querySelector('#ctrls [data-cmd="help"]');
                const helpUrl = helpBtn?.dataset?.helpUrl || <?= json_encode($world->help !== '' ? $world->help : 'https://www.dimensionex.net/en/quick_start.htm', JSON_UNESCAPED_SLASHES) ?>;
                if (helpUrl) {
                  window.open(helpUrl, '_blank', 'noopener');
                }
                return;
              }

              // If command requires 0 arguments (instant execution)
              if (!def.noArgs || def.noArgs === 0) {
                clearPendingCmd();
                const panelEl = sourceEl?.closest?.('form, .dimx-panel')
                             || document.getElementById('btn_' + cmd)?.closest?.('form, .dimx-panel')
                             || document.querySelector('#ctrls .dimx-panel');
                const extraParams = {};
                if (panelEl && typeof panelEl.querySelectorAll === 'function') {
                  panelEl.querySelectorAll('select[name], input[name], textarea[name]').forEach(function(el) {
                    if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) {
                      return;
                    }
                    extraParams[el.name] = el.value;
                  });
                }
                if (def.model === 'T') {
                  const panelTb = panelEl?.querySelector?.('input.dimx-textbox');
                  const tb = panelTb || document.getElementById('txtBox');
                  const text = (tb && tb.value) ? tb.value : '';
                  submitCmd(cmd, text, '', extraParams);
                } else {
                  submitCmd(cmd, '', '', extraParams);
                }
                return;
              }

              // Command requires 1 or more arguments (e.g. 'use', 'look') -> await on-screen target
              pendingCmd   = cmd;
              pendingArgs  = [];
              pendingNames = [];

              highlightButton(cmd, true);
              updatePrompt();
            }

            function highlightButton(cmd, isActive) {
              document.querySelectorAll('#ctrls .dimx-btn').forEach(btn => {
                btn.classList.remove('dimx-btn-active');
              });

              if (isActive && cmd) {
                const btn = document.getElementById('btn_' + cmd);
                if (btn) {
                  btn.classList.add('dimx-btn-active');
                }
              }
            }

            function updatePrompt() {
              const pBox = document.getElementById('cmdPrompt');
              if (!pBox) return;

              if (!pendingCmd) {
                pBox.innerText = '';
                pBox.classList.remove('dimx-prompt-visible');
                return;
              }

              const def = getCommandDef(pendingCmd);
              let msg = def.prompt || I18N_UI.selectTargetFor.replace('%s', pendingCmd.toUpperCase());
              if (pendingNames.length > 0) {
                if (pendingCmd === 'use2' || pendingCmd === 'usewith') {
                  msg = I18N_UI.promptUseWith.replace('%s', pendingNames[0]);
                } else if (pendingCmd === 'give') {
                  msg = I18N_UI.promptGiveTo.replace('%s', pendingNames[0]);
                } else if (pendingCmd === 'put') {
                  msg = I18N_UI.promptPutIn.replace('%s', pendingNames[0]);
                } else {
                  msg = pendingCmd.toUpperCase() + ' ' + pendingNames.join(', ') + '...';
                }
              }
              pBox.innerText = msg;
              pBox.classList.add('dimx-prompt-visible');
            }

            function clearPendingCmd() {
              if (pendingCmd) {
                highlightButton(pendingCmd, false);
              }
              pendingCmd   = '';
              pendingArgs  = [];
              pendingNames = [];
              updatePrompt();
            }

            // Keyboard shortcut: Escape cancels pending command
            document.addEventListener('keydown', function(e) {
              if (e.key === 'Escape' && pendingCmd) {
                clearPendingCmd();
              }
            });

            // Delegated click handler: point-and-click system works for objects anywhere on screen (cell B, console, subcell E, scene)
            $(document).on('click', '.dimx-onscreen-obj, [data-obj-id]', function(e) {
              if (this.tagName === 'BUTTON' && this.hasAttribute('data-cmd') && !this.hasAttribute('data-obj-id')) {
                return;
              }
              if (this.getAttribute('onclick')?.includes('sendCmd')) {
                return;
              }
              clickObject(this);
              e.preventDefault();
            });

            // ---- Game command submission ----
            function sendCmd(cmd, arg0 = '', arg1 = '', sourceEl = null) {
              if (!sourceEl && typeof window !== 'undefined' && window.event) {
                sourceEl = window.event.currentTarget || window.event.target;
              }
              const now = Date.now();
              // In case just 1 parameter is passed in arg1 position, ensure arg0 gets filled
              if (arg0 === '' && arg1 !== '' && cmd !== 'say') {
                arg0 = arg1;
                arg1 = '';
              }
              const clickedId = arg0 || arg1;
              if (clickedId) {
                lastClickedObjId = clickedId;
                lastClickedObjTime = now;
              }

              // If a command is currently pending (e.g. open, usewith, etc.), target this object/exit!
              if (pendingCmd && (cmd === 'go' || cmd === 'click')) {
                // DimensioneX: if pendingCmd is 'use', 'use' on a link translates to 'go'
                if (pendingCmd === 'use') {
                  clearPendingCmd();
                  submitCmd(cmd, arg0, arg1);
                  return;
                }
                pendingArgs.push(clickedId);
                const def = getCommandDef(pendingCmd);
                if (pendingArgs.length >= (def.noArgs || 1)) {
                  const cmdToSubmit = pendingCmd;
                  const firstArg = pendingArgs[0];
                  const secondArg = pendingArgs.length > 1 ? pendingArgs[1] : '';
                  clearPendingCmd();
                  if (cmdToSubmit === 'say' || def.model === 'TO') {
                    const tb = document.getElementById('txtBox');
                    const text = (tb && tb.value) ? tb.value : '';
                    submitCmd(cmdToSubmit, text, firstArg);
                  } else if ((def.noArgs || 1) === 1) {
                    submitCmd(cmdToSubmit, firstArg, '');
                  } else {
                    submitCmd(cmdToSubmit, firstArg, secondArg);
                  }
                } else {
                  updatePrompt();
                }
                return;
              }

              // If arg0 or arg1 is already explicitly supplied (e.g. from exit button or inventory button)
              if (arg0 !== '' || arg1 !== '') {
                clearPendingCmd();
                submitCmd(cmd, arg0, arg1);
                return;
              }

              // Called without arguments (e.g. from cell B or in-page panel button click)
              handleCommand(cmd, sourceEl);
            }

            function submitCmd(cmd, arg0 = '', arg1 = '', extraParams = null) {
              // In case just 1 parameter is passed in arg1 position, ensure arg0 gets filled
              if (arg0 === '' && arg1 !== '' && cmd !== 'say') {
                arg0 = arg1;
                arg1 = '';
              }
              if (cmd === 'say') {
                if (!arg0) {
                  const tb = document.getElementById('txtBox');
                  if (tb && tb.value) {
                    arg0 = tb.value;
                  }
                }
                if (!arg1) {
                  arg1 = '*';
                }
              }
              const cmdInput  = document.getElementById('cmdInput');
              const arg0Input = document.getElementById('arg0Input');
              const arg1Input = document.getElementById('arg1Input');
              if (cmdInput)  cmdInput.value  = cmd;
              if (arg0Input) arg0Input.value = arg0;
              if (arg1Input) arg1Input.value = arg1;

              // Full page navigation for logout/disconnect
              if (cmd === 'logout') {
                document.getElementById('cmdForm').submit();
                return;
              }

              // Clear speech input box after submitting 'say'
              if (cmd === 'say') {
                const tb = document.getElementById('txtBox');
                if (tb) tb.value = '';
              }

              // Asynchronous submission with selective refresh of #scene, #ctrls, and #msgs
              if (typeof window.fetch === 'function' && typeof window.DOMParser === 'function') {
                const body = new URLSearchParams();
                body.set('cmd', cmd);
                body.set('arg0', arg0);
                body.set('arg1', arg1);
                body.set('view', 'scene');
                if (extraParams && typeof extraParams === 'object') {
                  Object.keys(extraParams).forEach(function(k) {
                    if (k !== 'cmd' && k !== 'arg0' && k !== 'arg1' && k !== 'view') {
                      body.set(k, extraParams[k]);
                    }
                  });
                }

                fetch('multiplayer.php', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                  body: body.toString(),
                  credentials: 'same-origin'
                })
                .then(function(res) { return res.text(); })
                .then(function(html) {
                  refreshAreas(html);
                })
                .catch(function() {
                  document.getElementById('cmdForm').submit();
                });
              } else {
                document.getElementById('cmdForm').submit();
              }
            }

            function handleFormSubmit(e) {
              if (e && typeof e.preventDefault === 'function') {
                e.preventDefault();
              }
              const tb = document.getElementById('txtBox');
              if (tb && tb.value.trim() !== '') {
                submitCmd('say', tb.value, '*');
                return false;
              }
              const cmd  = document.getElementById('cmdInput')?.value || 'look';
              const arg0 = document.getElementById('arg0Input')?.value || '';
              const arg1 = document.getElementById('arg1Input')?.value || '';
              submitCmd(cmd, arg0, arg1);
              return false;
            }

            /**
             * Selective UI area refresher operating on #scene, #ctrls, and #msgs.
             * Replaces only the areas that need refreshing while keeping #bgplayer inside #ctrls intact.
             */
            function refreshAreas(html, areas = { scene: true, ctrls: true, msgs: true }) {
              const doc = new DOMParser().parseFromString(html, 'text/html');
              const newScene = doc.getElementById('scene');
              if (!newScene) {
                // Full screen replacement (e.g., logout, player death, or session expired login page)
                if (typeof stopChatPolling === 'function') stopChatPolling();
                document.open();
                document.write(html);
                document.close();
                return;
              }

              // 1. Refresh #scene (title bar, #display, #consoleBox, #dashboard)
              if (areas.scene !== false) {
                lastSceneRenderTime = Date.now();
                const curScene = document.getElementById('scene');
                if (curScene) {
                  curScene.innerHTML = newScene.innerHTML;
                  const cBox = document.getElementById('consoleBox');
                  if (cBox) cBox.scrollTop = cBox.scrollHeight;
                }
              }

              // 2. Selectively refresh #ctrls (#cmdForm only when panel changes, keeping #bgplayer untouched)
              if (areas.ctrls !== false) {
                const newForm = doc.getElementById('cmdForm');
                const curForm = document.getElementById('cmdForm');
                if (curForm && newForm) {
                  const curPanelId = curForm.getAttribute('data-panel-id') || '';
                  const newPanelId = newForm.getAttribute('data-panel-id') || '';
                  const curPanelEls = curForm.querySelectorAll('.dimx-panel');
                  const newPanelEls = newForm.querySelectorAll('.dimx-panel');
                  let panelsHtmlChanged = curPanelEls.length !== newPanelEls.length;
                  if (!panelsHtmlChanged) {
                    for (let i = 0; i < curPanelEls.length; i++) {
                      if (curPanelEls[i].innerHTML !== newPanelEls[i].innerHTML) {
                        panelsHtmlChanged = true;
                        break;
                      }
                    }
                  }
                  if (curPanelId !== newPanelId || panelsHtmlChanged) {
                    curForm.setAttribute('data-panel-id', newPanelId);
                    curForm.innerHTML = newForm.innerHTML;
                  }
                }
              }

              // 3. Selectively sync #msgs / #chatBox
              if (areas.msgs !== false) {
                const newChatBox = doc.getElementById('chatBox');
                const curChatBox = document.getElementById('chatBox');
                if (curChatBox && newChatBox) {
                  let appended = false;
                  const serverIds = new Set();
                  newChatBox.querySelectorAll('.chat-line').forEach(function(line) {
                    const lineId = line.id;
                    if (lineId) {
                      serverIds.add(lineId);
                      if (!document.getElementById(lineId)) {
                        curChatBox.appendChild(line.cloneNode(true));
                        appended = true;
                        const numId = parseInt(lineId.replace(/^msg_/, ''), 10);
                        if (!isNaN(numId) && typeof lastMsgId !== 'undefined' && numId > lastMsgId) {
                          lastMsgId = numId;
                        }
                      }
                    }
                  });
                  curChatBox.querySelectorAll('.chat-line').forEach(function(line) {
                    if (line.id && !serverIds.has(line.id)) {
                      line.remove();
                    }
                  });
                  if (appended) {
                    const mBox = document.getElementById('msgs');
                    if (mBox) mBox.scrollTop = mBox.scrollHeight;
                  }
                }
              }

              // 4. Execute backend audio/music orders from #dimx-scene-meta
              const meta = doc.getElementById('dimx-scene-meta') || document.getElementById('dimx-scene-meta');
              if (meta) {
                const soundUrl    = meta.getAttribute('data-sound-url') || '';
                const bgSrc       = meta.getAttribute('data-bg-src') || '';
                const bgLoop      = meta.getAttribute('data-bg-loop') === '1';
                const bgTriggered = meta.getAttribute('data-bg-triggered') === '1';
                const cmds        = meta.getAttribute('data-commands') || '';

                if (soundUrl) {
                  playOneShotSound(soundUrl);
                }
                if (bgSrc) {
                  playBackgroundMusic(bgSrc, bgLoop, bgTriggered);
                }
                if (cmds) {
                  clientExecute(cmds);
                }
              }
            }

            // Global window exports
            window.identifyObject   = identifyObject;
            window.clickObject      = clickObject;
            window.handleCommand    = handleCommand;
            window.sendCmd          = sendCmd;
            window.submitCmd        = submitCmd;
            window.clearPendingCmd  = clearPendingCmd;
            window.refreshAreas     = refreshAreas;
            window.handleFormSubmit = handleFormSubmit;
            window.clientExecuteCmd = clientExecuteCmd;
            window.clientExecute    = clientExecute;
            window.refreshScene     = refreshScene;

            // Auto-scroll console
            const cBox = document.getElementById('consoleBox');
            if (cBox) cBox.scrollTop = cBox.scrollHeight;

            // ---- Async chat & Audio/Music players ----
            const WORLD_ID         = <?= json_encode($worldId) ?>;
            const PLAYER_NAME      = <?= json_encode($playerName) ?>;
            const SOUNDS_ENABLED   = <?= $soundsEnabled ? 'true' : 'false' ?>;
            const MUSIC_ENABLED    = <?= $musicEnabled ? 'true' : 'false' ?>;
            const SND_NEW_MSG      = <?= json_encode($skin->sndNewmsg ?? '') ?>;
            const MSG_REFRESH_RATE = <?= $msgRefreshRate ?>;

            function playOneShotSound(url) {
              if (!SOUNDS_ENABLED || !url) return;
              let audio = document.getElementById('sndplayer');
              if (!audio) {
                audio = document.createElement('audio');
                audio.id = 'sndplayer';
                audio.hidden = true;
                audio.style.display = 'none';
                (document.getElementById('msgs') || document.body).appendChild(audio);
              }
              while (audio.firstChild) {
                audio.removeChild(audio.firstChild);
              }
              audio.src = url;
              try { audio.currentTime = 0; } catch (e) {}
              audio.play().catch(function() {});
            }

            function playBackgroundMusic(src, loop = false, forceRestart = false) {
              if (!MUSIC_ENABLED || !src) return;
              let player = document.getElementById('bgplayer');
              if (!player) {
                player = document.createElement('audio');
                player.id = 'bgplayer';
                player.hidden = true;
                player.style.display = 'none';
                (document.getElementById('ctrls') || document.body).appendChild(player);
              }
              player.loop = !!loop;
              const currentAttr = player.getAttribute('src') || '';
              const currentProp = player.src || '';
              let fullTargetUrl = src;
              try {
                fullTargetUrl = new URL(src, window.location.href).href;
              } catch (e) {}

              const isSame = (currentAttr === src) || (currentProp === fullTargetUrl) || (currentProp === src);

              if (isSame && !forceRestart) {
                if (!player.paused) {
                  return;
                }
                // Non-looping track already finished playing: do not restart it on subsequent commands
                if (player.ended && !loop) {
                  return;
                }
              }

              if (!isSame || forceRestart) {
                player.src = src;
                player.setAttribute('src', src);
                player.load();
              } else if (player.paused) {
                try { player.currentTime = 0; } catch (e) {}
              }

              const playPromise = player.play();
              if (playPromise && typeof playPromise.catch === 'function') {
                playPromise.catch(function(err) {
                  // Autoplay policy fallback: resume playing on first user gesture
                  const resumeOnInteract = function() {
                    player.play().catch(function() {});
                    document.removeEventListener('click', resumeOnInteract);
                    document.removeEventListener('keydown', resumeOnInteract);
                    document.removeEventListener('touchstart', resumeOnInteract);
                  };
                  document.addEventListener('click', resumeOnInteract, { once: true });
                  document.addEventListener('keydown', resumeOnInteract, { once: true });
                  document.addEventListener('touchstart', resumeOnInteract, { once: true });
                });
              }
            }
            window.playBackgroundMusic = playBackgroundMusic;
            <?php if ($musicEnabled && $bgMusic !== null && !empty($bgMusic['src'])): ?>
            $(function() {
              playBackgroundMusic(<?= json_encode($bgMusic['src']) ?>, <?= !empty($bgMusic['loop']) ? 'true' : 'false' ?>);
            });
            <?php endif; ?>
            <?php
            $initialChat = $context['chat'] ?? [];
            $initLastId = (int)($player->spawnMessageId ?? 0);
            if (!empty($initialChat)) {
                $lastItem = end($initialChat);
                if (isset($lastItem['id']) && is_numeric($lastItem['id'])) {
                    $initLastId = max($initLastId, (int)$lastItem['id']);
                }
            }
            ?>
            let lastMsgId = <?= $initLastId ?>;

            const msgsBox = document.getElementById('msgs');
            if (msgsBox) msgsBox.scrollTop = msgsBox.scrollHeight;

            function popMsg(msgId) {
              const el = document.getElementById('msg_' + msgId);
              if (el) {
                el.remove();
              }
              // Issue popmsg command to engine
              fetch('multiplayer.php?format=json', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'cmd=popmsg&arg0=' + encodeURIComponent(msgId)
              }).catch(function() {});
            }

            function renderMessage(msg) {
              const div = document.createElement('div');
              div.id = 'msg_' + msg.id;
              div.className = 'chat-line';
              div.innerHTML = '<a href="javascript:void(0)" class="chat-pop-btn" onclick="popMsg(\'' + escHtml(msg.id) + '\')" title="' + escHtml(I18N_UI.dismissMessage) + '">✕</a> '
                            + '<span class="chat-line-sender">' + escHtml(msg.sender) + ':</span> '
                            + (msg.text || '');
              return div;
            }

            function escHtml(s) {
              return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
            }

            let lastSceneRenderTime = Date.now();
            let sceneRefreshPending = false;
            function refreshScene() {
              if (sceneRefreshPending || typeof window.fetch !== 'function' || typeof window.DOMParser !== 'function') {
                return;
              }
              sceneRefreshPending = true;
              fetch('multiplayer.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'cmd=look',
                credentials: 'same-origin'
              })
              .then(function(res) { return res.text(); })
              .then(function(html) {
                sceneRefreshPending = false;
                refreshAreas(html);
              })
              .catch(function() {
                sceneRefreshPending = false;
              });
            }

            function clientExecuteCmd(what) {
              what = (what || '').trim();
              if (what === 'refresh!scene' || what === 'refresh #scene' || what === 'refresh!all' || what === 'refresh #all') {
                refreshScene();
              } else if (what === 'refresh!ctrls' || what === 'refresh #ctrls') {
                refreshScene();
              } else if (what === 'silence') {
                const $bg = $('#bgplayer');
                const player = $bg.length ? $bg[0] : document.getElementById('bgplayer');
                if (player) {
                  player.pause();
                  player.currentTime = 0;
                }
              } else if (what.startsWith('play!')) {
                playOneShotSound(what.substring(5));
              } else if (what.startsWith('playLooping!')) {
                playBackgroundMusic(what.substring(12), true);
              }
            }

            function clientExecute(commands) {
              if (!commands) return;
              const list = commands.split(';');
              for (let i = 0; i < list.length; i++) {
                const cmd = list[i].trim();
                if (cmd) {
                  clientExecuteCmd(cmd);
                }
              }
            }

            let chatPollPending = false;
            let chatPollWorker = null;
            let chatPollInterval = null;
            function stopChatPolling() {
              if (chatPollWorker) {
                try { chatPollWorker.terminate(); } catch (e) {}
                chatPollWorker = null;
              }
              if (chatPollInterval) {
                clearInterval(chatPollInterval);
                chatPollInterval = null;
              }
            }
            async function pollChat() {
              if (chatPollPending) return;
              chatPollPending = true;
              try {
                const url = 'multiplayer.php?view=msgs&world_id=' + encodeURIComponent(WORLD_ID)
                          + '&player=' + encodeURIComponent(PLAYER_NAME);
                const resp = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
                if (!resp.ok) return;
                const data = await resp.json();
                if (data && data.dead) {
                  stopChatPolling();
                  window.location.href = 'multiplayer.php?dead=1';
                  return;
                }
                if (data && data.sound) {
                  playOneShotSound(data.sound);
                }
                if (data && data.background_music && data.background_music.src) {
                  playBackgroundMusic(data.background_music.src, !!data.background_music.loop, true);
                }
                if (data && data.commands) {
                  clientExecute(data.commands);
                }
                if (data && Array.isArray(data.messages)) {
                  const box = document.getElementById('chatBox');
                  if (!box) return;

                  let newHtml = '';
                  for (let i = 0; i < data.messages.length; i++) {
                    const msg = data.messages[i];
                    newHtml += '<div id="msg_' + escHtml(msg.id) + '" class="chat-line">'
                             + '<a href="javascript:void(0)" class="chat-pop-btn" onclick="popMsg(\'' + escHtml(msg.id) + '\')" title="' + escHtml(I18N_UI.dismissMessage) + '">✕</a> '
                             + '<span class="chat-line-sender">' + escHtml(msg.sender) + ':</span> '
                             + (msg.text || '')
                             + '</div>';
                  }

                  if (box.innerHTML.trim() !== newHtml.trim()) {
                    const hadNew = data.messages.length > box.children.length;
                    box.innerHTML = newHtml;
                    const msgsBox = document.getElementById('msgs');
                    if (msgsBox) msgsBox.scrollTop = msgsBox.scrollHeight;
                    if (hadNew && SOUNDS_ENABLED && SND_NEW_MSG && !(data && data.sound)) {
                      playOneShotSound(SND_NEW_MSG);
                    }
                  }
                }
              } catch (e) { /* network error — silent */ }
              finally {
                chatPollPending = false;
              }
            }

            // Initial load + recurring poll every <?= $msgRefreshRate ?> seconds (msgRefreshRate).
            // Use a dedicated Web Worker timer so background/unfocused browser tabs are not throttled to 60s.
            pollChat();
            <?php if (!empty($commands)): ?>
            clientExecute(<?= json_encode($commands) ?>);
            <?php endif; ?>
            (function startChatPollTimer(intervalMs) {
              if (typeof window.Worker === 'function' && typeof window.Blob === 'function' && window.URL && typeof window.URL.createObjectURL === 'function') {
                try {
                  const blob = new Blob(['setInterval(function(){postMessage(1);},' + intervalMs + ');'], { type: 'application/javascript' });
                  chatPollWorker = new Worker(window.URL.createObjectURL(blob));
                  chatPollWorker.onmessage = pollChat;
                  return;
                } catch (e) {}
              }
              chatPollInterval = setInterval(pollChat, intervalMs);
            })(<?= $msgRefreshRate * 1000 ?>);

            // Responsive orientation adjustment on resize / rotate
            function updateOrientationClass() {
              const root = document.querySelector('.dimx-root');
              if (!root) return;
              if (window.innerWidth < window.innerHeight) {
                root.classList.add('dimx-portrait');
              } else if (!<?= $isPortrait ? 'true' : 'false' ?>) {
                root.classList.remove('dimx-portrait');
              }
            }
            window.addEventListener('resize', updateOrientationClass);
            window.addEventListener('orientationchange', updateOrientationClass);
          </script>
        </body>
        </html>
        <?php
    }
}
