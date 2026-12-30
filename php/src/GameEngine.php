<?php
declare(strict_types=1);

namespace Dimx;

/**
 * GameEngine
 *
 * Core engine coordinator for world execution, concurrency locking, entity mutations,
 * command routing, and event dispatch.
 * Decouples the game processing logic from the presentation layer (UIhtml / UIjson).
 */
class GameEngine
{
    public const ENGINE_VERSION = '1.0.0 (PHP) / DimensioneX 7.1.8-compat';
    private const ENGINE_SUFFIX = ' (PHP) / DimensioneX 7.1.8-compat';

    /**
     * System-reserved engine commands that cannot be redefined by game developers
     * (via PANEL BUTTON/CMD definitions, GUI HOOKS, $WORLD.hooks, or EVENT cmd_<name>).
     * Extend this list whenever new protected engine commands are introduced.
     *
     * @var array<int, string>
     */
    protected const RESERVED_COMMANDS = [
        'profile',
        'chgpass',
        'delacct',
        'saveprof',
    ];

    /**
     * Return the list of system-reserved engine command names (lowercase).
     *
     * @return array<int, string>
     */
    public static function getReservedCommands(): array
    {
        return self::RESERVED_COMMANDS;
    }

    /**
     * Check whether a command identifier is reserved by the game engine (case-insensitive).
     */
    public static function isReservedCommand(string $cmd): bool
    {
        $normalized = strtolower(trim($cmd));
        if ($normalized === '') {
            return false;
        }
        return in_array($normalized, self::RESERVED_COMMANDS, true);
    }

    /** Replaced automatically by `git archive` / GitHub Release ZIPs via `.gitattributes` export-subst */
    private const ARCHIVE_VERSION = '$Format:%(describe:tags=true)|%D|%h$';

    /** Cached resolved engine version string for the current PHP process */
    private static ?string $resolvedEngineVersion = null;

    /**
     * Return the full engine version string linked to Git release tags/commits
     * (e.g. "v1.1.0 (PHP) / DimensioneX 7.1.8-compat" or "v1.0-22-g9c70b41 (PHP) / DimensioneX 7.1.8-compat"),
     * falling back to self::ENGINE_VERSION when no Git metadata is available.
     */
    public static function getEngineVersion(): string
    {
        if (self::$resolvedEngineVersion !== null) {
            return self::$resolvedEngineVersion;
        }
        $gitVer = self::resolveGitVersion();
        self::$resolvedEngineVersion = ($gitVer !== null && $gitVer !== '')
            ? $gitVer . self::ENGINE_SUFFIX
            : self::ENGINE_VERSION;
        return self::$resolvedEngineVersion;
    }

    /**
     * Resolve the raw Git tag/commit identifier using:
     * 1. `.gitattributes` export-subst placeholder (for GitHub Release ZIP / `git archive` downloads)
     * 2. `git describe --tags --always` CLI (when `.git` and `exec` are available)
     * 3. Pure-PHP `.git/` metadata reader (when `exec` is disabled on shared hosting)
     */
    public static function resolveGitVersion(?string $repoRoot = null, ?string $archiveFormat = null, bool $allowExec = true): ?string
    {
        // 1. Check git-archive export-subst substitution
        $archiveStr = $archiveFormat ?? self::ARCHIVE_VERSION;
        if (!str_starts_with($archiveStr, '$Format:')) {
            [$desc, $decorations, $shortSha] = array_pad(explode('|', $archiveStr, 3), 3, '');
            $desc        = trim($desc);
            $decorations = trim($decorations);
            $shortSha    = trim($shortSha);
            if ($desc !== '' && !str_contains($desc, '%(')) {
                return $desc;
            }
            if ($decorations !== '' && preg_match('/\btag:\s*([^,\)\$]+)/', $decorations, $m)) {
                return trim($m[1]);
            }
            if ($shortSha !== '' && !str_contains($shortSha, '%')) {
                return $shortSha;
            }
        }

        // Locate repository root and .git directory/file
        $root    = $repoRoot ?? dirname(__DIR__, 2);
        $gitPath = $root . DIRECTORY_SEPARATOR . '.git';
        if (!file_exists($gitPath)) {
            return null;
        }

        // 2. Try `git describe --tags --always` when exec() is permitted
        if ($allowExec && \function_exists('exec')) {
            $disabled = array_map('trim', explode(',', strtolower((string)ini_get('disable_functions'))));
            if (!in_array('exec', $disabled, true)) {
                $cmd  = 'git -C ' . escapeshellarg($root) . ' describe --tags --always 2>&1';
                $out  = [];
                $code = 1;
                @exec($cmd, $out, $code);
                if ($code === 0 && !empty($out)) {
                    $ver = trim((string)$out[0]);
                    if ($ver !== '' && preg_match('/^[A-Za-z0-9._\-\/+]+$/', $ver)) {
                        return $ver;
                    }
                }
            }
        }

        // 3. Pure-PHP .git reader fallback (no shell/exec required)
        $gitDir = $gitPath;
        if (is_file($gitPath)) {
            $gitFileContent = trim((string)@file_get_contents($gitPath));
            if (str_starts_with($gitFileContent, 'gitdir:')) {
                $relDir = trim(substr($gitFileContent, 7));
                $gitDir = (preg_match('/^([A-Za-z]:[\\\\\/]|[\\\\\/])/', $relDir))
                    ? $relDir
                    : $root . DIRECTORY_SEPARATOR . $relDir;
            }
        }
        if (!is_dir($gitDir)) {
            return null;
        }

        $headFile = $gitDir . DIRECTORY_SEPARATOR . 'HEAD';
        if (!is_file($headFile)) {
            return null;
        }
        $head   = trim((string)@file_get_contents($headFile));
        $branch = null;
        $sha    = null;

        $packedRefsFile = $gitDir . DIRECTORY_SEPARATOR . 'packed-refs';
        $packedLines    = is_file($packedRefsFile)
            ? (@file($packedRefsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [])
            : [];

        if (str_starts_with($head, 'ref:')) {
            $ref = trim(substr($head, 4));
            if (str_starts_with($ref, 'refs/heads/')) {
                $branch = substr($ref, 11);
            }
            $refFile = $gitDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $ref);
            if (is_file($refFile)) {
                $sha = strtolower(trim((string)@file_get_contents($refFile)));
            } else {
                foreach ($packedLines as $line) {
                    if ($line[0] === '#' || $line[0] === '^') {
                        continue;
                    }
                    $parts = preg_split('/\s+/', trim($line), 2);
                    if (count($parts) === 2 && $parts[1] === $ref) {
                        $sha = strtolower($parts[0]);
                        break;
                    }
                }
            }
        } elseif (preg_match('/^[0-9a-f]{40}$/i', $head)) {
            $sha = strtolower($head);
        }

        if ($sha === null || !preg_match('/^[0-9a-f]{40}$/', $sha)) {
            return null;
        }

        // Match HEAD commit against packed and loose tags (both lightweight and annotated)
        $matchingTags = [];
        $lastPackedTag = null;
        foreach ($packedLines as $line) {
            if ($line[0] === '#') {
                continue;
            }
            if ($line[0] === '^' && $lastPackedTag !== null) {
                $peeled = strtolower(trim(substr($line, 1)));
                if ($peeled === $sha) {
                    $matchingTags[$lastPackedTag] = true;
                }
                continue;
            }
            $lastPackedTag = null;
            $parts = preg_split('/\s+/', trim($line), 2);
            if (count($parts) === 2 && str_starts_with($parts[1], 'refs/tags/')) {
                $tagName = substr($parts[1], 10);
                $lastPackedTag = $tagName;
                if (strtolower($parts[0]) === $sha) {
                    $matchingTags[$tagName] = true;
                }
            }
        }

        $tagsDir = $gitDir . DIRECTORY_SEPARATOR . 'refs' . DIRECTORY_SEPARATOR . 'tags';
        if (is_dir($tagsDir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($tagsDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $fileInfo) {
                if (!$fileInfo->isFile()) {
                    continue;
                }
                $relPath = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($tagsDir) + 1));
                $tagHash = strtolower(trim((string)@file_get_contents($fileInfo->getPathname())));
                if ($tagHash === $sha) {
                    $matchingTags[$relPath] = true;
                } elseif (preg_match('/^[0-9a-f]{40}$/', $tagHash) && \function_exists('zlib_decode')) {
                    $objPath = $gitDir . DIRECTORY_SEPARATOR . 'objects' . DIRECTORY_SEPARATOR
                        . substr($tagHash, 0, 2) . DIRECTORY_SEPARATOR . substr($tagHash, 2);
                    if (is_file($objPath)) {
                        $raw = @zlib_decode((string)@file_get_contents($objPath));
                        if (is_string($raw) && str_starts_with($raw, 'tag ') && preg_match('/\x00object ([0-9a-f]{40})\n/i', $raw, $m)) {
                            if (strtolower($m[1]) === $sha) {
                                $matchingTags[$relPath] = true;
                            }
                        }
                    }
                }
            }
        }

        if (!empty($matchingTags)) {
            $tags = array_keys($matchingTags);
            usort($tags, static fn(string $a, string $b): int => version_compare(ltrim($b, 'vV'), ltrim($a, 'vV')));
            return $tags[0];
        }

        $short = substr($sha, 0, 7);
        return ($branch !== null && $branch !== '') ? ($branch . '@' . $short) : $short;
    }

    public PersistenceManager $pm;
    public string $worldId;
    public ?string $worldFile;
    public string $baseUrl;
    public ?\PDO $pdo = null;
    public ?WorldLock $lock = null;
    public array $config = [];
    public string $serverType = 'public';
    public string $debugTo = 'none';
    public string $journalFile = '';
    public string $language = 'en';

    /** Optional custom system folder override. Defaults to dirname(__DIR__) (where config.php resides). */
    public static ?string $systemFolder = null;

    /** Active engine instance for fallback context */
    public static ?GameEngine $activeInstance = null;

    /**
     * Get the game engine system folder path (where config.php and debug.log reside).
     */
    public static function getSystemFolder(): string
    {
        return self::$systemFolder ?? dirname(__DIR__);
    }

    /** Current debug log indentation level (0 = root level, incremented per nested call) */
    public int $indentLevel = 0;

    /** Current executing script source file (short name) and line number for error reporting */
    public static string $currentScriptFile = '';
    public static int $currentScriptLine = 0;

    /**
     * Format an engine error message with the current or explicit script line number and source file name.
     */
    public static function formatError(string $errMsg, ?string $fileShort = null, ?int $line = null): string
    {
        $msg = trim($errMsg);
        if (!str_starts_with(strtoupper($msg), 'ERROR:')) {
            $msg = 'ERROR: ' . $msg;
        }
        $f = ($fileShort !== null && $fileShort !== '') ? $fileShort : self::$currentScriptFile;
        $l = ($line !== null && $line > 0) ? $line : self::$currentScriptLine;
        if ($f !== '' && $l > 0 && !str_contains($msg, " in {$f}")) {
            $msg .= " near line {$l} in {$f}";
        } elseif ($f !== '' && !str_contains($msg, " in {$f}")) {
            $msg .= " in {$f}";
        } elseif ($l > 0 && !str_contains($msg, "near line {$l}")) {
            $msg .= " near line {$l}";
        }
        return $msg;
    }

    /**
     * Log an engine error to debug.log (and World log) with line number and source file name,
     * and optionally display it in the console of the target object/player/world.
     */
    public function triggerError(
        string $errMsg,
        ?DimxObject $destination = null,
        ?string $fileShort = null,
        ?int $line = null
    ): string {
        $formatted = self::formatError($errMsg, $fileShort, $line);
        $this->log($formatted);

        if ($destination instanceof DimxObject && method_exists($destination, 'display')) {
            $destination->display($formatted);
        } elseif ($destination instanceof Room) {
            foreach ($destination->getOccupants() as $occ) {
                if (method_exists($occ, 'display')) {
                    $occ->display($formatted);
                }
            }
        } elseif ($destination instanceof World) {
            $destination->broadcast($formatted);
        }

        return $formatted;
    }

    /**
     * Increment debug log indentation by 1 level.
     */
    public function incIndent(): void
    {
        $this->indentLevel++;
    }

    /**
     * Decrement debug log indentation by 1 level (lower bound is 0).
     */
    public function decIndent(): void
    {
        if ($this->indentLevel > 0) {
            $this->indentLevel--;
        }
    }

    /**
     * Log a message to debug.log in the game engine's system folder if debugTo is 'file'.
     *
     * @param mixed $message String expression or message to be logged.
     */
    public function log(mixed $message): void
    {
        if (strtolower((string)$this->debugTo) !== 'file') {
            return;
        }

        $logFile = self::getSystemFolder() . '/debug.log';
        if (is_bool($message)) {
            $entry = $message ? '1' : '0';
        } else {
            $entry = (string)$message;
        }

        $indent = ($this->indentLevel > 0) ? str_repeat("\t", $this->indentLevel) : '';
        if ($indent !== '' && str_contains($entry, "\n")) {
            $lines = explode("\n", $entry);
            $indentedLines = array_map(fn($l) => ($l !== '') ? $indent . $l : $l, $lines);
            $entry = implode("\n", $indentedLines);
        } else {
            $entry = $indent . $entry;
        }

        @file_put_contents($logFile, $entry . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * Resolve the configured journal file path (if any).
     * Relative paths are resolved against the game engine's system folder.
     */
    public function getJournalFilePath(): string
    {
        $jf = trim($this->journalFile);
        if ($jf === '' && isset($this->config['journal']) && is_string($this->config['journal'])) {
            $jf = trim($this->config['journal']);
        }
        if ($jf === '') {
            return '';
        }
        $isAbsolute = str_starts_with($jf, '/')
            || str_starts_with($jf, '\\')
            || (strlen($jf) >= 3 && ctype_alpha($jf[0]) && $jf[1] === ':' && ($jf[2] === '/' || $jf[2] === '\\'));
        if (!$isAbsolute) {
            $jf = rtrim(self::getSystemFolder(), '/\\') . '/' . $jf;
        }
        return $jf;
    }

    /**
     * Prepends a new RSS-style journal item to the configured journal file, retaining up to 20 most recent entries.
     * Matches DimensioneX Java Journal.newItem(String title, String link, String what, String categories).
     */
    public function writeJournalItem(string $title, string $link, string $what, string $categories): bool
    {
        $filePath = $this->getJournalFilePath();
        if ($filePath === '') {
            return true;
        }

        try {
            $existingLines = [];
            if (file_exists($filePath)) {
                $lines = @file($filePath, FILE_IGNORE_NEW_LINES);
                if (is_array($lines)) {
                    $existingLines = array_slice($lines, 0, 19);
                }
            }

            $title      = str_replace('|', '/', $title);
            $what       = str_replace('|', '/', $what);
            $what       = str_replace(["\r\n", "\r", "\n"], '\\n', $what);
            $link       = str_replace('|', '%7C', $link);
            $categories = str_replace('|', '/', $categories);

            $newEntry = date('D, d M Y H:i:s O') . '|' . $title . '|' . $link . '|' . $what . '|' . $categories;
            $allLines = array_merge([$newEntry], $existingLines);

            $dir = dirname($filePath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }

            return @file_put_contents($filePath, implode("\n", $allLines) . "\n", LOCK_EX) !== false;
        } catch (\Throwable $e) {
            $this->log("Cannot write to file {$filePath} due to " . get_class($e));
            return false;
        }
    }

    /**
     * Truncates the configured journal file upon administrator request.
     * Matches DimensioneX Java Journal.clear().
     */
    public function clearJournal(): bool
    {
        $filePath = $this->getJournalFilePath();
        if ($filePath === '') {
            return false;
        }
        $msg = "This journal file was truncated at " . date('F j, Y g:i:s A T') . " upon request of the administrator\n";
        return @file_put_contents($filePath, $msg, LOCK_EX) !== false;
    }

    /** Inactivity timeout for automatically disconnecting idle players (seconds) */
    public int $playerTimeout = 30; // 30 seconds

    public function __construct(
        PersistenceManager $pm,
        string $worldId = 'default',
        ?string $worldFile = null,
        string $baseUrl = '',
        array $config = []
    ) {
        $this->pm        = $pm;
        $this->worldId   = $worldId;
        $this->worldFile = $worldFile;
        $this->baseUrl   = $baseUrl;
        $this->config    = $config;
        self::$activeInstance = $this;

        if (empty($this->config) && file_exists(__DIR__ . '/../config.php')) {
            $loadedConfig = @require __DIR__ . '/../config.php';
            if (is_array($loadedConfig)) {
                $this->config = $loadedConfig;
            }
        }

        if (isset($this->config['player_timeout']) && is_numeric($this->config['player_timeout'])) {
            $this->playerTimeout = max(1, (int)$this->config['player_timeout']);
        } elseif (isset($this->config['playerTimeout']) && is_numeric($this->config['playerTimeout'])) {
            $this->playerTimeout = max(1, (int)$this->config['playerTimeout']);
        }

        if (isset($this->config['serverType']) && is_string($this->config['serverType'])) {
            $st = strtolower(trim($this->config['serverType']));
            if ($st === 'public' || $st === 'local') {
                $this->serverType = $st;
            }
        }

        if (isset($this->config['debugTo']) && is_string($this->config['debugTo'])) {
            $dt = strtolower(trim($this->config['debugTo']));
            if ($dt === 'none' || $dt === 'file') {
                $this->debugTo = $dt;
            }
        }

        if (isset($this->config['journal']) && is_string($this->config['journal'])) {
            $this->journalFile = trim($this->config['journal']);
        }

        if (isset($this->config['language']) && is_string($this->config['language'])) {
            $lang = trim($this->config['language']);
            if ($lang !== '') {
                $this->language = $lang;
            }
        }
        if (defined('DIMX_TESTING') && DIMX_TESTING && !isset($config['language'])) {
            $this->language = 'en';
        }
        I18n::load($this->language, self::getSystemFolder() . DIRECTORY_SEPARATOR . 'lang');

        $this->pdo  = $pm->getPdo();
        $this->lock = ($this->pdo !== null) ? new WorldLock($this->pdo) : null;

        if ($this->lock !== null) {
            register_shutdown_function(fn() => $this->lock->releaseAll());
        }
    }

    /**
     * Load an existing world from storage or seed it from .dxw / demo fallback.
     */
    public function loadOrSeedWorld(bool $pruneStale = true): World
    {
        // 1. Try loading from persistence
        $world = $this->pm->loadWorld($this->worldId);
        if ($world !== null) {
            $world->persistence = $this->pm;
            $world->engine      = $this;
            unset($world->imagesFolderPublic, $world->imagesFolderLocal);
            if (isset($this->config['tickLength']) && is_numeric($this->config['tickLength'])) {
                $world->tickLength = max(1, (int)$this->config['tickLength']);
            }
            if (array_key_exists('disableAutoRestore', $this->config)) {
                $world->disableAutoRestore = (bool)$this->config['disableAutoRestore'];
            }
            $world->playerTimeout = $this->playerTimeout;
            if ($pruneStale && $this->hasStalePlayers($world)) {
                if ($this->pdo !== null && $this->lock !== null && !$this->lock->isHeld($this->worldId)) {
                    $lockedWorld = $this->lock->executeAtomic($this->worldId, function (\PDO $pdo): ?World {
                        $fresh = $this->pm->loadWorld($this->worldId);
                        if ($fresh === null) {
                            return null;
                        }
                        $fresh->persistence = $this->pm;
                        $fresh->engine      = $this;
                        unset($fresh->imagesFolderPublic, $fresh->imagesFolderLocal);
                        if (isset($this->config['tickLength']) && is_numeric($this->config['tickLength'])) {
                            $fresh->tickLength = max(1, (int)$this->config['tickLength']);
                        }
                        if (array_key_exists('disableAutoRestore', $this->config)) {
                            $fresh->disableAutoRestore = (bool)$this->config['disableAutoRestore'];
                        }
                        $fresh->playerTimeout = $this->playerTimeout;
                        if ($this->pruneStalePlayers($fresh) > 0) {
                            $this->pm->saveWorld($fresh);
                        }
                        return $fresh;
                    });
                    if ($lockedWorld instanceof World) {
                        return $lockedWorld;
                    }
                } else {
                    if ($this->pruneStalePlayers($world) > 0) {
                        $this->pm->saveWorld($world);
                    }
                }
            }
            return $world;
        }

        // 2. Not found — seed from .dxw file if specified
        if (!empty($this->worldFile)) {
            $resolvedFile = $this->worldFile;
            $isUrl = str_starts_with($resolvedFile, 'http://') || str_starts_with($resolvedFile, 'https://');
            if (!$isUrl && !file_exists($resolvedFile)) {
                $base = basename($resolvedFile);
                $fallbacks = [
                    dirname(__DIR__) . '/' . $base,
                    dirname(__DIR__, 2) . '/docs/dxw-examples/' . $base,
                    dirname(__DIR__, 2) . '/' . $base,
                ];
                foreach ($fallbacks as $fb) {
                    if (file_exists($fb)) {
                        $resolvedFile = $fb;
                        break;
                    }
                }
            }
            $loader = new DxwLoader($this->baseUrl, $this->serverType);
            try {
                $world = $loader->load($resolvedFile);
            } catch (\Throwable $e) {
                $this->log("ERROR: Failed loading world '{$resolvedFile}': " . $e->getMessage());
                error_log("Failed loading world '{$resolvedFile}': " . $e->getMessage());
            }
        }

        // 3. Fallback demo world
        if ($world === null) {
            $world = new World($this->worldId, 'DimensioneX Demo World');
            $beach = new Room($world, 'Sunny Beach', 'beach', 'A warm sandy beach with gentle waves.');
            $bar   = new Room($world, 'Tiki Bar', 'bar', 'A lively bamboo bar with tropical refreshments.');
            $world->addRoom($beach);
            $world->addRoom($bar);

            new Link($world, 'Path to Bar', 'path_bar', $beach, $bar, true, 'E');
            $apple = new Item($world, 'Fresh Apple', 'apple', 'A crisp red apple.', null, 'pickable=1,Value=2');
            $apple->type = 'food.apple';
            $apple->move($beach);
            $world->addItem($apple);
        }

        $world->id          = $this->worldId;
        $world->persistence = $this->pm;
        $world->engine      = $this;

        if (isset($this->config['tickLength']) && is_numeric($this->config['tickLength'])) {
            $world->tickLength = max(1, (int)$this->config['tickLength']);
        }
        if (array_key_exists('disableAutoRestore', $this->config)) {
            $world->disableAutoRestore = (bool)$this->config['disableAutoRestore'];
        }

        // Trigger onStart event at world initialization (as in DimensioneX World.start())
        $world->fireEvent('onStart', $world, null, null);

        // Persist seed so future requests read from persistence
        $this->pm->saveWorld($world, $this->worldFile);

        return $world;
    }

    /**
     * Reset the game world state, re-seeding it from definition and invalidating player sessions.
     */
    public function resetWorld(bool $purgePlayers = false): World
    {
        $this->log("performing RESTART upon world reset flag");
        $this->pm->resetWorld($this->worldId, $purgePlayers);
        return $this->loadOrSeedWorld();
    }

    /**
     * Check whether any player currently in the world has exceeded the inactivity timeout.
     */
    protected function hasStalePlayers(World $world): bool
    {
        $now = time();
        foreach ($world->players as $p) {
            if (!$p instanceof Player) {
                continue;
            }
            $last = (int)($p->lastInteraction ?: $p->lastActive ?: $p->getProperty('lastInteraction') ?: $p->getProperty('lastActive') ?: 0);
            if ($last > 0 && ($now - $last) >= $this->playerTimeout) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove players that have exceeded the inactivity timeout.
     *
     * @return int Number of pruned players
     */
    protected function pruneStalePlayers(World $world): int
    {
        $now = time();
        $pruned = 0;
        $playersToCheck = array_values($world->players);
        foreach ($playersToCheck as $p) {
            if (!$p instanceof Player) {
                continue;
            }
            $last = (int)($p->lastInteraction ?: $p->lastActive ?: $p->getProperty('lastInteraction') ?: $p->getProperty('lastActive') ?: 0);
            if ($last > 0 && ($now - $last) >= $this->playerTimeout) {
                $dateStr = date('Y-m-d H:i:s');
                $this->log("Pruning stale player {$p->name} ({$p->id}) - idle for " . ($now - $last) . "s");
                $this->log("{$dateStr} USER: {$p->name} ({$p->id}) | IDLE TIMEOUT (" . ($now - $last) . "s >= {$this->playerTimeout}s) | STATUS: DISCONNECTED");
                $world->forceDropCharacterItems($p);
                $p->die(true, 1);
                $world->removePlayer($p);
                $world->speakSystem(I18n::t('%s has lost connection', $p->name));
                $pruned++;
            }
        }
        return $pruned;
    }

    /**
     * Advance the world clock tick and prune stale players inside concurrency lock.
     */
    public function executeTick(): void
    {
        if ($this->pdo !== null && $this->lock !== null) {
            $this->lock->executeAtomic($this->worldId, function (\PDO $pdo): array {
                $world = $this->loadOrSeedWorld(true);
                $world->tick();
                $this->pm->saveWorld($world);
                return [];
            });
        } else {
            $world = $this->loadOrSeedWorld(true);
            $world->tick();
            $this->pm->saveWorld($world);
        }
    }

    /**
     * Ensure the player exists in the world, setting start room and UI if new.
     * The in-memory player ID lives strictly in memory and changes every time the user logs in.
     */
    public function ensurePlayer(
        World $world,
        string $playerName,
        mixed $ui = null,
        ?int $numericId = null,
        bool $isBot = false,
        bool $isNewLogin = false,
        ?string $existingEngineId = null,
        ?string $skinId = null,
        ?bool $sounds = null,
        ?bool $music = null
    ): Player {
        $player = null;
        $chosenSkin = ($skinId !== null && trim($skinId) !== '') ? $world->getSkin($skinId) : null;

        if (!$isNewLogin) {
            // Ongoing session: find existing in-memory player
            if (!empty($existingEngineId)) {
                $player = $world->getPlayer($existingEngineId);
            }
            if ($player === null) {
                $player = $world->getPlayerByName($playerName);
            }
            if ($player === null && $numericId !== null && (int)$numericId > 0) {
                $candidate = $world->getPlayerByNumericId($numericId);
                if ($candidate !== null && strtolower(trim($candidate->name)) === strtolower(trim($playerName))) {
                    $player = $candidate;
                }
            }
        } else {
            // New login: remove any stale in-memory player instance from a previous session
            $stale = $world->getPlayerByName($playerName);
            if ($stale === null && $numericId !== null && (int)$numericId > 0) {
                $candidate = $world->getPlayerByNumericId($numericId);
                if ($candidate !== null && strtolower(trim($candidate->name)) === strtolower(trim($playerName))) {
                    $stale = $candidate;
                }
            }
            if ($stale !== null) {
                $world->removePlayer($stale);
            }
        }

        if ($player === null) {
            // Player ID in game engine lives in memory and changes every time the user logs in
            $engineId = 'p_' . ($numericId ?? '0') . '_' . bin2hex(random_bytes(4));
            $player   = new Player($world, $playerName, $engineId, 'Adventurer', null, $world->charactersDefaultAttrlist ?? '');
            $player->skin      = $chosenSkin ?? $world->defaultSkin ?? new Skin('default', 'Default');
            $player->numericId = $numericId;
            $player->isBot     = $isBot;
            if ($sounds !== null) {
                $player->setSounds($sounds);
                if ($ui instanceof UI) {
                    $ui->setSounds($sounds);
                }
            } elseif ($ui instanceof UI) {
                $player->setSounds($ui->hasSounds());
            }
            if ($music !== null) {
                $player->setMusic($music);
                if ($ui instanceof UI) {
                    $ui->setMusic($music);
                }
            } elseif ($ui instanceof UI) {
                $player->setMusic($ui->hasMusic());
            }
            if ($player->skin?->picPlayer) {
                $player->images['N'] = clone $player->skin->picPlayer;
            }
            if ($player->skin && !empty($player->skin->icons['ICOPLAYER'])) {
                $player->icon = $player->skin->icons['ICOPLAYER'];
            }
            $player->messagesQueue  = []; // Empty upon connection
            $player->spawnMessageId = !empty($this->pm) ? $this->pm->getLatestMessageId($world->id) : 0;

            if (!empty($world->charactersDefaultAttrlist)) {
                $player->setAttrList($world->charactersDefaultAttrlist);
            }

            // Restore saved profile (score, location, properties, inventory) from persistence
            $this->pm->loadPlayerProfile($world, $player);

            // Apply chosen skin (or saved skinId from profile if no explicit skin choice was supplied)
            if ($chosenSkin !== null) {
                $player->setSkin($chosenSkin);
            } else {
                $savedSkinId = $player->getProperty('skinId');
                $savedSkin = (is_string($savedSkinId) && $savedSkinId !== '') ? $world->getSkin($savedSkinId) : null;
                if ($savedSkin !== null) {
                    $player->setSkin($savedSkin);
                }
            }

            // Ensure avatar images remain properly configured after profile load
            if (empty($player->images['N']) && $player->skin?->picPlayer) {
                $player->images['N'] = clone $player->skin->picPlayer;
            }
            if (empty($player->icon) && !empty($player->skin?->icons['ICOPLAYER'])) {
                $player->icon = $player->skin->icons['ICOPLAYER'];
            }

            // If player doesn't have a room yet, find starting room
            if ($player->getRoom() === null) {
                $startRoom = $world->startRoom ?? null;
                if ($startRoom === null && !empty($world->defaultRoom)) {
                    $startRoom = $world->getRoom($world->defaultRoom);
                }
                if ($startRoom === null) {
                    foreach ($world->rooms as $r) {
                        if ($r->getProperty('DEFAULT')) {
                            $startRoom = $r;
                            break;
                        }
                    }
                }
                if ($startRoom === null) {
                    $startRoom = reset($world->rooms) ?: null;
                }
                if ($startRoom !== null) {
                    $player->move($startRoom);
                }
            }

            $world->addPlayer($player);
            $world->speakSystem(I18n::t('%s is with us!', $player->name));

            // Re-point any player references in world sets (e.g. players array) to active player instance
            foreach ($world->sets as $sName => $sArr) {
                if (is_array($sArr)) {
                    $changed = false;
                    foreach ($sArr as $sKey => $sVal) {
                        if ($sVal instanceof Player) {
                            if (($player->numericId !== null && $sVal->numericId === $player->numericId) ||
                                strcasecmp($sVal->name, $player->name) === 0) {
                                $sArr[$sKey] = $player;
                                $changed = true;
                            }
                        }
                    }
                    if ($changed) {
                        $world->sets[$sName] = $sArr;
                        $world->setProperty($sName, $sArr);
                    }
                }
            }

            $world->fireEvent('onNew', $world, $player, null);
        } else {
            if ($player->numericId === null && $numericId !== null) {
                $player->numericId = $numericId;
            }
            if ($isBot) {
                $player->isBot = true;
            }
            if ($sounds !== null) {
                $player->setSounds($sounds);
                if ($ui instanceof UI) {
                    $ui->setSounds($sounds);
                }
            } elseif ($player->ui instanceof UI) {
                if ($ui instanceof UI) {
                    $ui->setSounds($player->ui->hasSounds());
                }
                $player->setSounds($player->ui->hasSounds());
            } elseif ($ui instanceof UI) {
                $ui->setSounds($player->sounds || $player->audioSupport);
            }

            if ($music !== null) {
                $player->setMusic($music);
                if ($ui instanceof UI) {
                    $ui->setMusic($music);
                }
            } elseif ($player->ui instanceof UI) {
                if ($ui instanceof UI) {
                    $ui->setMusic($player->ui->hasMusic());
                }
                $player->setMusic($player->ui->hasMusic());
            } elseif ($ui instanceof UI) {
                $ui->setMusic($player->music || $player->musicSupport);
            }
            if ($ui instanceof UIbot && $player->ui instanceof UIbot) {
                if ($ui->getExplicitHtmlTolerant() !== null) {
                    $player->ui->setHtmlTolerant($ui->isHtmlTolerant(), false);
                } elseif (!isset($_SESSION['dimx_html_tolerant'])) {
                    $ui->setHtmlTolerant($player->ui->isHtmlTolerant(), false);
                }
            }
            if ($chosenSkin !== null) {
                $player->setSkin($chosenSkin);
            } elseif ($player->skin === null) {
                $player->skin = $world->defaultSkin ?? new Skin('default', 'Default');
            }
            if (empty($player->images['N']) && $player->skin?->picPlayer) {
                $player->images['N'] = clone $player->skin->picPlayer;
            }
            if (empty($player->icon) && !empty($player->skin?->icons['ICOPLAYER'])) {
                $player->icon = $player->skin->icons['ICOPLAYER'];
            }
        }

        // If numeric ID still unknown, query account table
        if ($player->numericId === null) {
            $acc = $this->pm->getPlayerAccount($this->worldId, $playerName);
            if ($acc !== null) {
                $player->numericId = $acc['id'];
                if (!empty($acc['is_bot'])) {
                    $player->isBot = true;
                }
            }
        }

        // Update player activity timestamp
        $player->recordInteraction();

        if ($ui !== null) {
            $player->setUI($ui);
        }

        return $player;
    }

    /**
     * Check whether a Player instance is actively connected and placed in the given World.
     */
    public function isPlayerConnected(World $world, ?Player $player): bool
    {
        if (!$player instanceof Player || !empty($player->isDead) || $player->container === null) {
            return false;
        }
        if ($player->id === '' || !isset($world->players[$player->id])) {
            return false;
        }
        return $world->players[$player->id] === $player;
    }

    /**
     * Locate an already-connected Player in $world for commands that require an active connection
     * (such as `chgpass` and `delacct`), without spawning a new player instance.
     */
    protected function resolveAlreadyConnectedPlayer(
        World $world,
        string $playerName,
        ?int $numericId,
        bool $isBot,
        bool &$isNewLogin,
        ?string $existingEngineId
    ): ?Player {
        $existingConnected = null;
        if (!$isNewLogin) {
            if (!empty($existingEngineId)) {
                $existingConnected = $world->getPlayer($existingEngineId);
            }
            if ($existingConnected === null) {
                $existingConnected = $world->getPlayerByName($playerName);
            }
            if ($existingConnected === null && $numericId !== null && $numericId > 0) {
                $cand = $world->getPlayerByNumericId($numericId);
                if ($cand !== null && strcasecmp(trim($cand->name), trim($playerName)) === 0) {
                    $existingConnected = $cand;
                }
            }
        } elseif ($isBot) {
            // Cookie-less bots re-authenticate per request ($isNewLogin=true in multiplayer.php);
            // allow only if this bot is already actively connected in $world->players.
            $cand = $world->getPlayerByName($playerName);
            if ($cand !== null && ($numericId === null || (int)$cand->numericId === (int)$numericId)) {
                $existingConnected = $cand;
                $isNewLogin = false;
            }
        }

        return $this->isPlayerConnected($world, $existingConnected) ? $existingConnected : null;
    }

    /**
     * Process an incoming player command inside the concurrency critical section.
     *
     * @param string $playerName Unique player name / ID
     * @param string $cmd Command verb (look, go, pick, drop, use, say, logout, etc.)
     * @param string $arg0 Primary argument (e.g. clicked object ID, speech text, direction)
     * @param string $arg1 Optional secondary argument (e.g. second object clicked, speech recipient)
     * @param mixed $ui Optional UI instance to attach to player
     * @param int|null $numericId Optional account numeric ID
     * @param bool $isBot Whether player is a bot
     * @param bool $isNewLogin Whether this request represents a new login connection
     * @param string|null $existingEngineId Known in-memory player ID from active session
     * @param string|null $skinId Optional chosen skin ID or name from login/session
     * @return array<string, mixed> Execution outcome context
     */
    public function processCommand(
        string $playerName,
        string $cmd = 'look',
        string $arg0 = '',
        string $arg1 = '',
        mixed $ui = null,
        ?int $numericId = null,
        bool $isBot = false,
        bool $isNewLogin = false,
        ?string $existingEngineId = null,
        ?string $skinId = null,
        ?bool $sounds = null,
        ?bool $music = null,
        string $view = 'scene',
        array $rawInput = []
    ): array {
        $cmd   = strtolower(trim((string)$cmd));
        $arg0  = trim($arg0);
        $arg1  = trim($arg1);
        $view  = trim((string)($view ?: 'scene'));

        if ($cmd === '' && strtolower($view) !== 'msgs') {
            $cmd = 'look';
        }

        // When just 1 parameter is passed, arg0 has to be the argument that gets filled
        if ($arg0 === '' && $arg1 !== '' && $cmd !== 'say') {
            $arg0 = $arg1;
            $arg1 = '';
        }

        $consoleMessages = [];
        $pendingSound    = null;
        $pendingBgMusic  = null;
        $pendingCommands = '';
        $hasNewMsgs      = false;
        $lockError       = false;
        $loggedOut       = in_array($cmd, ['logout'], true);
        $isDead          = false;
        $accountDeleted  = false;
        $wasReset        = false;
        $isSensitiveCmd  = in_array($cmd, ['chgpass', 'delacct'], true);
        $outArg0         = ($isSensitiveCmd && $arg0 !== '') ? '***' : $arg0;
        $outArg1         = ($isSensitiveCmd && $arg1 !== '') ? '***' : $arg1;

        // Concurrency-controlled execution via WorldLock (MySQL GET_LOCK)
        if ($this->pdo !== null && $this->lock !== null) {
            $result = $this->lock->executeAtomic($this->worldId, function (\PDO $pdo) use (
                $playerName, $cmd, $arg0, $arg1, $ui, $loggedOut, $numericId, $isBot, $isNewLogin, $existingEngineId, $skinId, $sounds, $music, $view, $rawInput
            ): array {
                $world = $this->loadOrSeedWorld(true);

                if (in_array($cmd, ['chgpass', 'delacct', 'saveprof'], true)) {
                    $alreadyConnected = $this->resolveAlreadyConnectedPlayer($world, $playerName, $numericId, $isBot, $isNewLogin, $existingEngineId);
                    if ($alreadyConnected === null) {
                        $dateStr = date('Y-m-d H:i:s');
                        $this->log("{$dateStr} USER: {$playerName} | COMMAND: {$cmd}(,) | VIEW: {$view} | ROOM: | STATUS: DISCONNECTED (REFUSAL: player not connected)");
                        $this->pm->saveWorld($world);
                        return [
                            'world'       => $world,
                            'player'      => null,
                            'login_error' => I18n::t('You must be connected to manage your account.'),
                        ];
                    }
                }

                if ($isNewLogin) {
                    $isNpcCollision = false;
                    foreach ($world->characters as $c) {
                        if (!$c instanceof Player) {
                            if (strcasecmp(trim($c->name), trim($playerName)) === 0 || strcasecmp(trim($c->id), trim($playerName)) === 0) {
                                $isNpcCollision = true;
                                break;
                            }
                        }
                    }

                    $activeInWorld = $world->getPlayerByName($playerName);
                    $isPlayerCollision = false;
                    if ($activeInWorld !== null) {
                        if ($isBot && (int)$activeInWorld->numericId === $numericId && $cmd !== 'login') {
                            $isPlayerCollision = false;
                        } else {
                            $isPlayerCollision = true;
                        }
                    }

                    if ($isNpcCollision || $isPlayerCollision) {
                        $room = $activeInWorld?->getRoom();
                        $roomStr = ($room !== null) ? ($room->name . ' (' . $room->id . ')') : '';
                        $isChgPassCmd = (strcasecmp((string)$cmd, 'chgpass') === 0);
                $logArg0    = ($isChgPassCmd && $arg0 !== '') ? '***' : $arg0;
                $logArg1    = ($isChgPassCmd && $arg1 !== '') ? '***' : $arg1;
                $commandStr = $cmd . '(' . $logArg0 . ',' . $logArg1 . ')';
                        $dateStr = date('Y-m-d H:i:s');
                        $reason = $isNpcCollision ? 'NPC name collision' : 'player name in use';
                        $this->log("{$dateStr} USER: {$playerName} | COMMAND: {$commandStr} | VIEW: {$view} | ROOM: {$roomStr} | STATUS: DISCONNECTED (REFUSAL: {$reason})");

                        $world->tick();
                        $this->pm->saveWorld($world);

                        return [
                            'world'       => $world,
                            'player'      => null,
                            'login_error' => I18n::t('Invalid nickname - choose another'),
                        ];
                    }
                }

                if ($isNewLogin) {
                    $world->consumePendingDeath($playerName);
                } else {
                    $pendingDeath = $world->consumePendingDeath($playerName);
                    if ($pendingDeath !== null) {
                        $this->pm->saveWorld($world);
                        $ghostPlayer = new Player($world, $playerName, $existingEngineId ?? ('dead_' . bin2hex(random_bytes(4))));
                        $ghostPlayer->isDead = true;
                        $ghostPlayer->numericId = $numericId;
                        $ghostPlayer->isBot = $isBot;
                        if ($sounds !== null) {
                            $ghostPlayer->setSounds($sounds);
                        }
                        if ($music !== null) {
                            $ghostPlayer->setMusic($music);
                        }
                        return [
                            'world'            => $world,
                            'player'           => $ghostPlayer,
                            'msgs'             => is_array($pendingDeath['messages'] ?? null) ? $pendingDeath['messages'] : [],
                            'sound'            => $pendingDeath['sound'] ?? null,
                            'background_music' => null,
                            'new_messages'     => false,
                            'commands'         => '',
                            'logged_out'       => false,
                            'is_dead'          => true,
                            'reset'            => false,
                        ];
                    }
                }

                $player = $this->ensurePlayer($world, $playerName, $ui, $numericId, $isBot, $isNewLogin, $existingEngineId, $skinId, $sounds, $music);

                $userStr    = $playerName . ' (' . $player->id . ')';
                $room       = $player->getRoom();
                $roomStr    = ($room !== null) ? ($room->name . ' (' . $room->id . ')') : '';
                $status     = ($player !== null && !$loggedOut) ? 'CONNECTED' : 'DISCONNECTED';
                $isSensLog  = in_array(strtolower((string)$cmd), ['chgpass', 'delacct'], true);
                $logArg0    = ($isSensLog && $arg0 !== '') ? '***' : $arg0;
                $logArg1    = ($isSensLog && $arg1 !== '') ? '***' : $arg1;
                $commandStr = $cmd . '(' . $logArg0 . ',' . $logArg1 . ')';
                $dateStr    = date('Y-m-d H:i:s');
                $this->log("{$dateStr} USER: {$userStr} | COMMAND: {$commandStr} | VIEW: {$view} | ROOM: {$roomStr} | STATUS: {$status}");

                $hookResult = $this->dispatchHookCommand($world, $player, $cmd, $rawInput);
                if ($hookResult !== null) {
                    return $hookResult;
                }

                $this->executeCommandAction($world, $player, $cmd, $arg0, $arg1, $view, $rawInput);

                $accountDeleted = !empty($player->accountDeleted);
                if ($accountDeleted) {
                    $loggedOut = true;
                }

                // Advance world clock tick
                $world->tick();

                $isDead = !empty($player->isDead);
                if ($isDead) {
                    $world->consumePendingDeath($player->name);
                }

                $wasReset = false;
                if (!empty($world->reset)) {
                    $world = $this->resetWorld();
                    $wasReset = true;
                    $loggedOut = true;
                }

                // Drain console output (only on non-msgs views, unless player just died) and pending sound/music/message flags for this player
                $isMsgsView     = (strtolower(trim((string)$view)) === 'msgs');
                $msgs           = ($isMsgsView && !$isDead) ? [] : $player->drainConsole();
                $pendingSound   = $player->drainSound();
                $pendingBgMusic = $player->drainBackgroundSound();
                $hasNewMsgs     = $player->drainNewMessages();
                $rawMem  = $player->drainCommands();
                $rawPm   = $this->pm->drainCommands($this->worldId, $player->name);
                $rawAll  = array_filter(array_merge(explode(';', $rawMem), explode(';', $rawPm)));
                $cmdList = array_filter($rawAll, function ($c) use ($view) {
                    $t = strtolower(trim($c));
                    if ($t === '') {
                        return false;
                    }
                    if (($t === 'refresh!scene' || $t === 'refresh #scene') && strtolower(trim((string)$view)) === 'scene') {
                        return false;
                    }
                    return true;
                });
                $cmdsToDeliver  = !empty($cmdList) ? implode(';', array_unique($cmdList)) . ';' : '';

                // Save mutated world state back to persistence (only if NOT reset, since resetWorld already seeded fresh world)
                if (!$wasReset) {
                    $this->pm->saveWorld($world);
                }

                return [
                    'world'            => $world,
                    'player'           => $player,
                    'msgs'             => $msgs,
                    'sound'            => $pendingSound,
                    'background_music' => $pendingBgMusic,
                    'new_messages'     => $hasNewMsgs,
                    'commands'         => $cmdsToDeliver,
                    'logged_out'       => $loggedOut,
                    'account_deleted'  => $accountDeleted,
                    'is_dead'          => $isDead,
                    'reset'            => $wasReset,
                ];
            });

            if ($result === null) {
                $lockError = true;
                $consoleMessages = ["<span style='color:#f87171'>⚠ The game world is busy. Please try again in a moment.</span>"];
                $world  = $this->pm->loadWorld($this->worldId) ?? new World($this->worldId, 'DimensioneX');
                $world->persistence = $this->pm;
                $world->engine      = $this;
                $player = ($existingEngineId ? $world->getPlayer($existingEngineId) : null)
                    ?? $world->getPlayerByName($playerName)
                    ?? new Player($world, $playerName, $existingEngineId ?? ('p_' . ($numericId ?? '0') . '_' . bin2hex(random_bytes(4))));
                $player->numericId = $numericId;
                $player->isBot     = $isBot;
                if ($sounds !== null) {
                    $player->setSounds($sounds);
                }
                if ($music !== null) {
                    $player->setMusic($music);
                }
                if ($skinId !== null && $skinId !== '' && ($sk = $world->getSkin($skinId)) !== null) {
                    $player->setSkin($sk);
                }
            } else {
                if (!empty($result['login_error'])) {
                    $storageLabel = $this->pm->checkConnection()['type'];
                    return [
                        'world'            => $result['world'] ?? null,
                        'player'           => null,
                        'room'             => null,
                        'messages'         => [],
                        'chat'             => [],
                        'sound'            => null,
                        'background_music' => null,
                        'new_messages'     => false,
                        'commands'         => '',
                        'lockError'        => false,
                        'login_error'      => $result['login_error'],
                        'success'          => false,
                        'cmd'              => $cmd,
                        'arg0'             => $outArg0,
                        'arg1'             => $outArg1,
                        'param'            => $outArg0,
                        'target'           => $outArg1,
                        'storageLabel'     => $storageLabel,
                        'worldId'          => $this->worldId,
                        'status'           => 'login_required',
                        'error'            => $result['login_error'],
                    ];
                }
                if (isset($result['direct_html'])) {
                    return $result;
                }
                $world           = $result['world'];
                $player          = $result['player'];
                $consoleMessages = $result['msgs'];
                $pendingSound    = $result['sound'] ?? null;
                $pendingBgMusic  = $result['background_music'] ?? null;
                $hasNewMsgs      = (bool)($result['new_messages'] ?? false);
                $pendingCommands = (string)($result['commands'] ?? '');
                $loggedOut       = $result['logged_out'] ?? $loggedOut;
                $accountDeleted  = (bool)($result['account_deleted'] ?? false);
                $isDead          = (bool)($result['is_dead'] ?? false);
                $wasReset        = (bool)($result['reset'] ?? false);
            }
        } else {
            // Graceful degradation when DB is offline (session / memory fallback)
            $world  = $this->loadOrSeedWorld(true);

            if (in_array($cmd, ['chgpass', 'delacct', 'saveprof'], true)) {
                $alreadyConnected = $this->resolveAlreadyConnectedPlayer($world, $playerName, $numericId, $isBot, $isNewLogin, $existingEngineId);
                if ($alreadyConnected === null) {
                    $dateStr = date('Y-m-d H:i:s');
                    $this->log("{$dateStr} USER: {$playerName} | COMMAND: {$cmd}(,) | VIEW: {$view} | ROOM: | STATUS: DISCONNECTED (REFUSAL: player not connected)");
                    $this->pm->saveWorld($world);
                    $storageLabel = $this->pm->checkConnection()['type'];
                    return [
                        'world'            => $world,
                        'player'           => null,
                        'room'             => null,
                        'messages'         => [],
                        'chat'             => [],
                        'sound'            => null,
                        'background_music' => null,
                        'new_messages'     => false,
                        'commands'         => '',
                        'lockError'        => false,
                        'login_error'      => I18n::t('You must be connected to manage your account.'),
                        'success'          => false,
                        'cmd'              => $cmd,
                        'arg0'             => $outArg0,
                        'arg1'             => $outArg1,
                        'param'            => $outArg0,
                        'target'           => $outArg1,
                        'storageLabel'     => $storageLabel,
                        'worldId'          => $this->worldId,
                        'status'           => 'login_required',
                        'error'            => I18n::t('You must be connected to manage your account.'),
                    ];
                }
            }

            if ($isNewLogin) {
                $isNpcCollision = false;
                foreach ($world->characters as $c) {
                    if (!$c instanceof Player) {
                        if (strcasecmp(trim($c->name), trim($playerName)) === 0 || strcasecmp(trim($c->id), trim($playerName)) === 0) {
                            $isNpcCollision = true;
                            break;
                        }
                    }
                }

                $activeInWorld = $world->getPlayerByName($playerName);
                $isPlayerCollision = false;
                if ($activeInWorld !== null) {
                    if ($isBot && (int)$activeInWorld->numericId === $numericId && $cmd !== 'login') {
                        $isPlayerCollision = false;
                    } else {
                        $isPlayerCollision = true;
                    }
                }

                if ($isNpcCollision || $isPlayerCollision) {
                    $room = $activeInWorld?->getRoom();
                    $roomStr = ($room !== null) ? ($room->name . ' (' . $room->id . ')') : '';
                    $isChgPassCmd = (strcasecmp((string)$cmd, 'chgpass') === 0);
                $logArg0    = ($isChgPassCmd && $arg0 !== '') ? '***' : $arg0;
                $logArg1    = ($isChgPassCmd && $arg1 !== '') ? '***' : $arg1;
                $commandStr = $cmd . '(' . $logArg0 . ',' . $logArg1 . ')';
                    $dateStr = date('Y-m-d H:i:s');
                    $reason = $isNpcCollision ? 'NPC name collision' : 'player name in use';
                    $this->log("{$dateStr} USER: {$playerName} | COMMAND: {$commandStr} | VIEW: {$view} | ROOM: {$roomStr} | STATUS: DISCONNECTED (REFUSAL: {$reason})");

                    $world->tick();
                    $this->pm->saveWorld($world);

                    $storageLabel = $this->pm->checkConnection()['type'];
                    return [
                        'world'            => $world,
                        'player'           => null,
                        'room'             => null,
                        'messages'         => [],
                        'chat'             => [],
                        'sound'            => null,
                        'background_music' => null,
                        'new_messages'     => false,
                        'commands'         => '',
                        'lockError'        => false,
                        'login_error'      => I18n::t('Invalid nickname - choose another'),
                        'success'          => false,
                        'cmd'              => $cmd,
                        'arg0'             => $arg0,
                        'arg1'             => $arg1,
                        'param'            => $arg0,
                        'target'           => $arg1,
                        'storageLabel'     => $storageLabel,
                        'worldId'          => $this->worldId,
                        'status'           => 'login_required',
                        'error'            => I18n::t('Invalid nickname - choose another'),
                    ];
                }
            }

            if ($isNewLogin) {
                $world->consumePendingDeath($playerName);
            } else {
                $pendingDeath = $world->consumePendingDeath($playerName);
                if ($pendingDeath !== null) {
                    $this->pm->saveWorld($world);
                    $player = new Player($world, $playerName, $existingEngineId ?? ('dead_' . bin2hex(random_bytes(4))));
                    $player->isDead = true;
                    $player->numericId = $numericId;
                    $player->isBot = $isBot;
                    if ($sounds !== null) {
                        $player->setSounds($sounds);
                    }
                    if ($music !== null) {
                        $player->setMusic($music);
                    }
                    $consoleMessages = is_array($pendingDeath['messages'] ?? null) ? $pendingDeath['messages'] : [];
                    $pendingSound    = $pendingDeath['sound'] ?? null;
                    $isDead          = true;
                }
            }

            if (!$isDead) {
                $player = $this->ensurePlayer($world, $playerName, $ui, $numericId, $isBot, $isNewLogin, $existingEngineId, $skinId, $sounds, $music);

                $userStr    = $playerName . ' (' . $player->id . ')';
                $room       = $player->getRoom();
                $roomStr    = ($room !== null) ? ($room->name . ' (' . $room->id . ')') : '';
                $status     = ($player !== null && !$loggedOut) ? 'CONNECTED' : 'DISCONNECTED';
                $isSensLog  = in_array(strtolower((string)$cmd), ['chgpass', 'delacct'], true);
                $logArg0    = ($isSensLog && $arg0 !== '') ? '***' : $arg0;
                $logArg1    = ($isSensLog && $arg1 !== '') ? '***' : $arg1;
                $commandStr = $cmd . '(' . $logArg0 . ',' . $logArg1 . ')';
                $dateStr    = date('Y-m-d H:i:s');
                $this->log("{$dateStr} USER: {$userStr} | COMMAND: {$commandStr} | VIEW: {$view} | ROOM: {$roomStr} | STATUS: {$status}");

                $hookResult = $this->dispatchHookCommand($world, $player, $cmd, $rawInput);
                if ($hookResult !== null) {
                    return $hookResult;
                }

                $this->executeCommandAction($world, $player, $cmd, $arg0, $arg1, $view, $rawInput);

                $accountDeleted = !empty($player->accountDeleted);
                if ($accountDeleted) {
                    $loggedOut = true;
                }

                $world->tick();

                $isDead = !empty($player->isDead);
                if ($isDead) {
                    $world->consumePendingDeath($player->name);
                }

                $wasReset = false;
                if (!empty($world->reset)) {
                    $world = $this->resetWorld();
                    $wasReset = true;
                    $loggedOut = true;
                }

                $isMsgsView      = (strtolower(trim((string)$view)) === 'msgs');
                $consoleMessages = ($isMsgsView && !$isDead) ? [] : $player->drainConsole();
                $pendingSound    = $player->drainSound();
                $pendingBgMusic  = $player->drainBackgroundSound();
                $hasNewMsgs      = $player->drainNewMessages();
                $rawMem  = $player->drainCommands();
                $rawPm   = $this->pm->drainCommands($this->worldId, $player->name);
                $rawAll  = array_filter(array_merge(explode(';', $rawMem), explode(';', $rawPm)));
                $cmdList = array_filter($rawAll, function ($c) use ($view) {
                    $t = strtolower(trim($c));
                    if ($t === '') {
                        return false;
                    }
                    if (($t === 'refresh!scene' || $t === 'refresh #scene') && strtolower(trim((string)$view)) === 'scene') {
                        return false;
                    }
                    return true;
                });
                $pendingCommands = !empty($cmdList) ? implode(';', array_unique($cmdList)) . ';' : '';

                if (!$wasReset) {
                    $this->pm->saveWorld($world);
                }
            }
        }

        if ($player !== null && $ui !== null) {
            $player->setUI($ui);
        }

        $storageLabel = $this->pm->checkConnection()['type'];
        $msgRefreshRate = (isset($this->config['msgRefreshRate']) && is_numeric($this->config['msgRefreshRate']) && (int)$this->config['msgRefreshRate'] > 0)
            ? (int)$this->config['msgRefreshRate']
            : 5;

        // Messages box (Cell C) displays the player's 10 most recent incoming messages only (arrival order)
        $chatMessages = $player ? $player->getMessages() : [];

        return [
            'world'            => $world,
            'player'           => $player,
            'room'             => $player?->getRoom(),
            'messages'         => $consoleMessages,
            'chat'             => $chatMessages,
            'sound'            => $pendingSound,
            'background_music' => $pendingBgMusic,
            'new_messages'     => $hasNewMsgs,
            'commands'         => $pendingCommands,
            'lockError'        => $lockError,
            'cmd'              => $cmd,
            'arg0'             => $outArg0,
            'arg1'             => $outArg1,
            'param'            => $outArg0,
            'target'           => $outArg1,
            'storageLabel'     => $storageLabel,
            'worldId'          => $this->worldId,
            'msgRefreshRate'   => $msgRefreshRate,
            'logged_out'       => $loggedOut,
            'account_deleted'  => $accountDeleted,
            'is_dead'          => $isDead,
            'reset'            => $wasReset,
        ];
    }

    /**
     * Dispatches a world HOOKS command (e.g. viewitem=doViewItem) and returns a direct_html response, or null.
     */
    protected function dispatchHookCommand(World $world, Player $player, string $cmd, array $rawInput): ?array
    {
        if ($cmd === '' || self::isReservedCommand($cmd)) {
            return null;
        }
        $hookEvent = $world->getHookEvent($cmd);
        if ($hookEvent === null) {
            return null;
        }
        $world->fireEvent($hookEvent, $world, $player, null, $rawInput, true);
        $hookLines = $player->drainConsole();
        $this->pm->saveWorld($world);
        return [
            'world'       => $world,
            'player'      => $player,
            'direct_html' => implode("\n", $hookLines),
        ];
    }

    /**
     * Internal dispatcher for player commands mutating game objects.
     */
    public function executeCommandAction(
        World $world,
        Player $player,
        string $cmd,
        string $arg0,
        string $arg1,
        string $view = 'scene',
        array $rawInput = []
    ): void {
        $cmd  = trim($cmd);
        if ($cmd === '') {
            return;
        }
        $cmdKey = strtolower($cmd);
        $isReservedCmd = self::isReservedCommand($cmdKey);
        $arg0 = trim($arg0);
        $arg1 = trim($arg1);

        // When just 1 parameter is passed, arg0 has to be the argument that gets filled
        if ($arg0 === '' && $arg1 !== '' && $cmdKey !== 'say') {
            $arg0 = $arg1;
            $arg1 = '';
        }

        $activePanels = $player->getActivePanels();
        $panel = $activePanels[0] ?? $world->defaultPanel;
        $isCoreCommand = in_array($cmdKey, [
            'look', 'click', 'go', 'pick', 'drop',
            'give', 'put', 'insert', 'use', 'use2', 'usewith', 'open', 'close', 'search', 'hide', 'say', 'help', 'profile', 'save', 'enter', 'exit', 
            'logout', 'rotl', 'rotr', 'rev'
        ], true);

        $btn = null;
        $cmdAllowed = empty($activePanels) || in_array($cmdKey, ['chgpass', 'delacct', 'saveprof'], true);
        foreach ($activePanels as $ap) {
            if ($btn === null) {
                $btn = $ap->getButton($cmd);
            }
            if ($ap->isCommandAllowed($cmd)) {
                $cmdAllowed = true;
            }
        }
        $hasCustomEvent = !$isReservedCmd && (($btn !== null && !empty($btn->event)) || isset($world->events["cmd_{$cmd}"]));
        if ($panel !== null && ($isCoreCommand || $hasCustomEvent || (!$isReservedCmd && $btn !== null)) && !$cmdAllowed) {
            $isWorldPanelCustomBtn = false;
            if (!$isCoreCommand && !$isReservedCmd && $btn === null) {
                foreach ($world->panels as $wp) {
                    if ($wp->getButton($cmd) !== null) {
                        $isWorldPanelCustomBtn = true;
                        break;
                    }
                }
            }
            if (!$isWorldPanelCustomBtn) {
                $player->display(I18n::t("Command '%1\$s' is not allowed in current panel (%2\$s).", self::escapePlayerText($cmd), $panel->id));
                return;
            }
        }

        $currentRoom = $player->getRoom();
        $player->focus = null;

        switch ($cmdKey) {
            case 'look':
            case 'click':
                $lookTarget = !empty($arg0) ? $arg0 : $arg1;
                $inputData = [
                    'arg0'   => $arg0 !== '' ? $arg0 : $arg1,
                    'arg1'   => ($arg0 !== '' && $arg1 !== '') ? $arg1 : '',
                    'cmd'    => $cmd,
                    'txtBox' => $rawInput['txtBox'] ?? '',
                    'view'   => $view ?: 'scene',
                ];
                if (!empty($lookTarget)) {
                    $targetObj = $this->findAccessibleObject($player, $lookTarget);

                    if ($targetObj instanceof AdvObject) {
                        $player->focus = $targetObj;
                        $desc = $targetObj->isaRoom() ? '' : $targetObj->evalDescription($player);

                        $preOnLookConsole = $player->clientConsole;
                        $onLookTarget = ($cmd === 'look') ? 'explicit' : '';
                        $lookRes = $world->fireEvent('onLook', $targetObj, $player, $onLookTarget, $inputData);
                        $onLookConsole = array_slice($player->clientConsole, count($preOnLookConsole));
                        $player->clientConsole = $preOnLookConsole;

                        if ($lookRes !== false && !$targetObj->isaRoom()) {
                            $targetLabel = ($targetObj instanceof Link && $currentRoom !== null)
                                ? $targetObj->getName($currentRoom->id)
                                : $targetObj->getName();
                            $header = ($targetObj->showmode !== AdvObject::SHOW_OFFSCREEN)
                                ? "-- {$targetLabel} --"
                                : '';
                            if ($header !== '' && $desc !== '') {
                                $player->display("{$header}\n{$desc}");
                            } elseif ($header !== '') {
                                $player->display($header);
                            } elseif ($desc !== '') {
                                $player->display($desc);
                            }

                            if ($targetObj->isanItem() && $targetObj->isOpen() && !$targetObj->isVehicle()) {
                                $itemLinks = $this->formatConsoleItemLinks($world, $player, $targetObj->getContents(true));
                                if (!empty($itemLinks)) {
                                    $player->display(I18n::t("Containing: %s", implode(', ', $itemLinks)));
                                }
                            }

                            if ($targetObj->isaCharacter() || $targetObj->isanItem()) {
                                $skipProps = false;
                                if ($targetObj->getProperty('__clearinfo')) {
                                    $skipProps = true;
                                    $targetObj->setProperty('__clearinfo', false);
                                }
                                if (!$skipProps) {
                                    $propLines = [];
                                    $showProps = $world->showproperties ?? null;
                                    foreach ($targetObj->getProperties() as $propKey => $propVal) {
                                        if (!is_string($propKey) || $propKey === '') {
                                            continue;
                                        }
                                        $shouldDisplay = false;
                                        if ($showProps === null) {
                                            if ($propKey[0] >= 'A' && $propKey[0] <= 'Z') {
                                                $shouldDisplay = true;
                                            }
                                        } else {
                                            $showList = is_array($showProps) ? $showProps : array_map('trim', explode(',', (string)$showProps));
                                            foreach ($showList as $sp) {
                                                if (strcasecmp($propKey, (string)$sp) === 0) {
                                                    $shouldDisplay = true;
                                                    break;
                                                }
                                            }
                                        }
                                        if ($shouldDisplay) {
                                            if ($propVal instanceof DimxObject) {
                                                $valDisplay = $propVal->getName();
                                            } elseif (is_bool($propVal)) {
                                                $valDisplay = $propVal ? '1' : '0';
                                            } elseif (is_scalar($propVal)) {
                                                $valDisplay = (string)$propVal;
                                            } else {
                                                $valDisplay = ActionsRunner::formatValue($propVal);
                                            }
                                            if ($valDisplay === '') {
                                                continue;
                                            }
                                            $propLines[] = htmlspecialchars($propKey) . ': <b>' . htmlspecialchars($valDisplay) . '</b>';
                                        }
                                    }
                                    if (!empty($propLines)) {
                                        $player->display('<em>' . I18n::t("Situation") . "</em>\n" . implode("\n", $propLines));
                                    }
                                    if ($targetObj->isaCharacter()) {
                                        $carryingLinks = $this->formatConsoleItemLinks($world, $player, $targetObj->getContents(true), true);
                                        if (!empty($carryingLinks)) {
                                            $player->display(I18n::t("Carrying:") . "\n" . implode("\n", $carryingLinks));
                                        }
                                    }
                                }
                            }
                        }

                        foreach ($onLookConsole as $line) {
                            $player->display($line);
                        }
                    } else {
                        $player->display(I18n::t("You do not see that here."));
                    }
                } else {
                    $activeCont = ($player->container instanceof AdvObject && $player->container->isVehicle())
                        ? $player->container
                        : $currentRoom;
                    $player->focus = $activeCont;
                    if ($activeCont !== null) {
                        $world->fireEvent('onLook', $activeCont, $player, '', $inputData);
                    } else {
                        $player->display(I18n::t("You are in the void."));
                    }
                }
                break;

            case 'go':
                $dir = $arg0 ?: $arg1;
                if (!empty($dir)) {
                    $link = $currentRoom ? ($currentRoom->getWay($dir) ?? $currentRoom->getLinkByDirection($dir) ?? $this->findAccessibleObject($player, $dir)) : null;
                    if ($link instanceof Link && !$link->isOpen()) {
                        $linkName = $link->getDisplayName($currentRoom->id);
                        $player->display(I18n::t("%s is closed.", $linkName));
                    } elseif ($player->go($dir)) {
                        // Room traversal successful; description is rendered by UI / view
                    } else {
                        $player->display(I18n::t("You cannot go that way."));
                    }
                } else {
                    $player->display(I18n::t("Specify a direction to travel."));
                }
                break;

            case 'pick':
                $pickTarget = !empty($arg0) ? $arg0 : $arg1;
                if ($pickTarget === '*') {
                    $floorCont = ($player->container instanceof AdvObject) ? $player->container : $currentRoom;
                    if ($floorCont instanceof AdvObject) {
                        foreach (array_values($floorCont->getContents(false)) as $it) {
                            if ($player->world === null || ($player->container !== null && $player->container !== $floorCont)) {
                                break;
                            }
                            if (
                                $it instanceof Item
                                && $it->world !== null
                                && $it->container === $floorCont
                                && !$it->isHidden()
                                && $it->isPickable()
                                && $player->getFreeSpace() >= $it->volume
                            ) {
                                $this->actPick($it, $player);
                            }
                        }
                    }
                } elseif (!empty($pickTarget) && $currentRoom !== null) {
                    $item = $this->findAccessibleObject($player, $pickTarget);
                    if ($item instanceof Item) {
                        $this->actPick($item, $player);
                    } else {
                        $player->display(I18n::t("The item is no longer available."));
                    }
                } else {
                    $player->display(I18n::t("Specify an item to pick up."));
                }
                break;

            case 'drop':
                $dropTarget = !empty($arg0) ? $arg0 : $arg1;
                $dropDest = ($player->container instanceof AdvObject && $player->container->isVehicle())
                    ? $player->container
                    : $currentRoom;
                if (!empty($dropTarget) && $dropDest !== null) {
                    $item = $player->contents[$dropTarget] ?? null;
                    if ($item instanceof Item) {
                        $player->actDrop($item, $dropDest);
                    } else {
                        $player->display(I18n::t("You are not carrying that item."));
                    }
                } else {
                    $player->display(I18n::t("Specify an item to drop."));
                }
                break;

            case 'open':
                $openTarget = !empty($arg0) ? $arg0 : $arg1;
                if (!empty($openTarget)) {
                    $targetObj = $this->findAccessibleObject($player, $openTarget);
                    if ($targetObj instanceof AdvObject) {
                        if ($this->actOpen($targetObj, $player)) {
                            if (!$targetObj->isLink() && $targetObj->showmode !== AdvObject::SHOW_OFFSCREEN) {
                                $player->focus = $targetObj;
                            }
                        }
                    } else {
                        $player->display(I18n::t("You do not see that here."));
                    }
                } else {
                    $player->display(I18n::t("Specify what you want to open."));
                }
                break;

            case 'close':
                $closeTarget = !empty($arg0) ? $arg0 : $arg1;
                if (!empty($closeTarget)) {
                    $targetObj = $this->findAccessibleObject($player, $closeTarget);
                    if ($targetObj instanceof AdvObject) {
                        $this->actClose($targetObj, $player);
                    } else {
                        $player->display(I18n::t("You do not see that here."));
                    }
                } else {
                    $player->display(I18n::t("Specify what you want to close."));
                }
                break;

            case 'use':
                if (!empty($arg1) && !empty($arg0)) {
                    $this->executeCommandAction($world, $player, 'use2', $arg0, $arg1);
                    break;
                }
                $useTarget = !empty($arg0) ? $arg0 : $arg1;
                if (!empty($useTarget)) {
                    $clean = preg_replace('/\bwith\b/i', ' ', $useTarget);
                    $tokens = preg_split('/[,\s]+/', trim($clean));
                    if (count($tokens) >= 2) {
                        $this->executeCommandAction($world, $player, 'use2', $tokens[0], $tokens[1]);
                        break;
                    }
                    $item = $this->findAccessibleObject($player, $useTarget);
                    if ($item instanceof AdvObject) {
                        $this->actUse($item, $player);
                    } else {
                        $player->display(I18n::t("Item not found."));
                    }
                } else {
                    $player->display(I18n::t("Specify an item to use."));
                }
                break;

            case 'use2':
                $item1Id = '';
                $item2Id = '';

                if (!empty($arg1) && !empty($arg0)) {
                    $item1Id = $arg0;
                    $item2Id = $arg1;
                } else {
                    $raw = !empty($arg0) ? $arg0 : $arg1;
                    $raw = preg_replace('/\bwith\b/i', ' ', $raw);
                    $tokens = preg_split('/[,\s]+/', trim($raw));
                    $item1Id = $tokens[0] ?? '';
                    $item2Id = $tokens[1] ?? '';
                }

                if (empty($item1Id) || empty($item2Id)) {
                    $player->display(I18n::t("Specify two objects to use together."));
                    break;
                }

                $obj1 = $this->findAccessibleObject($player, $item1Id);
                $obj2 = $this->findAccessibleObject($player, $item2Id);

                if ($obj1 === null || $obj2 === null) {
                    $player->display(I18n::t("One of the selected items does not exist anymore."));
                    break;
                }

                $this->actUseWith($obj1, $obj2, $player);
                break;

            case 'search':
                $searchTarget = !empty($arg0) ? $arg0 : $arg1;
                if (!empty($searchTarget)) {
                    $targetObj = $this->findAccessibleObject($player, $searchTarget);
                    if ($targetObj instanceof AdvObject) {
                        $this->actSearch($targetObj, $player);
                    } else {
                        $player->display(I18n::t("The selected item does not exist anymore."));
                    }
                } else {
                    $currentRoom = $player->getRoom();
                    if ($currentRoom instanceof AdvObject) {
                        $this->actSearch($currentRoom, $player);
                    } else {
                        $player->display(I18n::t("I found nothing new."));
                    }
                }
                break;

            case 'hide':
                $hideTarget = !empty($arg0) ? $arg0 : $arg1;
                if ($hideTarget !== '') {
                    $targetObj = $this->findAccessibleObject($player, $hideTarget);
                    if ($targetObj instanceof AdvObject) {
                        $player->actHide($targetObj);
                    } else {
                        $player->display(I18n::t("The selected item does not exist anymore."));
                    }
                } else {
                    $player->actHide(null);
                }
                break;

            case 'give':
                $itemTarget = '';
                $toWhoTarget = '';

                if (!empty($arg1) && !empty($arg0)) {
                    $itemTarget = $arg0;
                    $toWhoTarget = $arg1;
                } else {
                    $raw = !empty($arg0) ? $arg0 : $arg1;
                    $raw = preg_replace('/\bto\b/i', ' ', $raw);
                    $tokens = preg_split('/[,\s]+/', trim($raw));
                    $itemTarget = $tokens[0] ?? '';
                    $toWhoTarget = $tokens[1] ?? '';
                }

                if (empty($itemTarget) || empty($toWhoTarget)) {
                    $player->display(I18n::t("Specify an item to give and a recipient."));
                    break;
                }

                $obj1 = $this->findAccessibleObject($player, $itemTarget);
                $obj2 = $this->findAccessibleObject($player, $toWhoTarget);

                if ($obj1 === null || $obj2 === null) {
                    $player->display(I18n::t("The selected item does not exist anymore."));
                    break;
                }

                // If user selected recipient first and item second, swap them
                if (!($obj1 instanceof Item) && ($obj2 instanceof Item)) {
                    $tmp = $obj1;
                    $obj1 = $obj2;
                    $obj2 = $tmp;
                }

                if (!($obj1 instanceof Item)) {
                    $player->display(I18n::t("I can only give items."));
                    break;
                }

                if (!($obj2 instanceof Character)) {
                    $player->display(I18n::t("I can only give objects to other actors."));
                    break;
                }

                $this->actGive($obj1, $obj2, $player);
                break;

            case 'put':
            case 'insert':
                $itemTarget = '';
                $containerTarget = '';

                if (!empty($arg1) && !empty($arg0)) {
                    $itemTarget = $arg0;
                    $containerTarget = $arg1;
                } else {
                    $raw = !empty($arg0) ? $arg0 : $arg1;
                    $raw = preg_replace('/\b(in|into)\b/i', ' ', $raw);
                    $tokens = preg_split('/[,\s]+/', trim($raw));
                    $itemTarget = $tokens[0] ?? '';
                    $containerTarget = $tokens[1] ?? '';
                }

                if (empty($itemTarget) || empty($containerTarget)) {
                    $player->display(I18n::t("Specify an item to put and a container."));
                    break;
                }

                $obj1 = $this->findAccessibleObject($player, $itemTarget);
                $obj2 = $this->findAccessibleObject($player, $containerTarget);

                if ($obj1 === null || $obj2 === null) {
                    $player->display(I18n::t("One of the selected items does not exist anymore."));
                    break;
                }

                $this->actPut($obj1, $obj2, $player);
                break;

            case 'say':
                if (!empty($arg0)) {
                    // Escape player-supplied speech immediately upon receipt to prevent HTML/XSS injection
                    // in #console, #msgs, and onHear handlers while preserving apostrophes/quotes.
                    $safeMsg = self::escapePlayerText($arg0);

                    // Check if an explicit target was specified (say to someone)
                    $isSpeakAloud = empty($arg1) || $arg1 === '*';
                    $targetObj = null;

                    if (!$isSpeakAloud) {
                        $targetObj = $currentRoom?->getOccupants()[$arg1]
                            ?? $world->getCharacter($arg1)
                            ?? $world->getPlayer($arg1)
                            ?? $currentRoom?->contents[$arg1]
                            ?? null;

                        if ($targetObj === null && $currentRoom !== null) {
                            $targetLower = strtolower($arg1);
                            foreach ($currentRoom->getOccupants() as $occ) {
                                if (strtolower($occ->name) === $targetLower || strtolower($occ->id) === $targetLower) {
                                    $targetObj = $occ;
                                    break;
                                }
                            }
                        }
                    }

                    if (!$isSpeakAloud && $targetObj instanceof Character) {
                        // Spoken directly to someone
                        $player->display(I18n::t("You say to <b>%1\$s</b>: %2\$s", self::escapePlayerText($targetObj->name), $safeMsg));
                        if ($targetObj instanceof Player) {
                            $targetObj->display(I18n::t("<b>%1\$s</b> says to you: %2\$s", self::escapePlayerText($player->name), $safeMsg));
                        }
                        $world->postChatMessage($player->name, "@" . self::escapePlayerText($targetObj->name) . ": " . $safeMsg, $targetObj->name, $currentRoom?->id);
                        $world->fireEvent('onHear', $targetObj, $player, $safeMsg);
                    } else {
						//Spoken message shows on speaker's console
						$player->display("- " . $safeMsg);
                        // Fire onHear on the containing PeopleContainer (e.g. room or vehicle) first
                        $hearContainer = ($player->container instanceof PeopleContainer) ? $player->container : $currentRoom;
                        $hearRes = true;
                        if ($hearContainer !== null) {
                            $hearRes = $world->fireEvent('onHear', $hearContainer, $player, $safeMsg);
                        }

                        if ($hearRes !== false) {
                            // Respect WORLD INTERPHONE setting (DimX PeopleContainer.hear semantics):
                            // 0 = current container only
                            // 1 = whole world if speaker is in a Room; current container only if inside a Vehicle/Item
                            // 2 = whole world globally (even from inside a Vehicle/Item)
                            $interphoneLevel = (int)$world->interphone;
                            $broadcastWorld = ($interphoneLevel >= 2)
                                || ($interphoneLevel === 1 && ($hearContainer instanceof Room));

                            if ($broadcastWorld) {
                                $world->postChatMessage($player->name, $safeMsg, null, null);

                                // Fire onHear on all other connected Players in the world
                                foreach ($world->players as $occ) {
                                    if ($occ !== $player && $occ instanceof Player) {
                                        $world->fireEvent('onHear', $occ, $player, $safeMsg);
                                    }
                                }
                            } else {
                                $targetContainer = $hearContainer ?? $currentRoom;
                                $world->postChatMessage($player->name, $safeMsg, null, $targetContainer?->id);

                                // Fire onHear only on other Players in the same container (computer controlled characters excluded)
                                if ($targetContainer !== null) {
                                    foreach ($targetContainer->getOccupants() as $occ) {
                                        if ($occ !== $player && $occ instanceof Player) {
                                            $world->fireEvent('onHear', $occ, $player, $safeMsg);
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
                break;

            case 'inv':
            case 'inventory':
                if (empty($player->contents)) {
                    $player->display(I18n::t("Your inventory is empty."));
                } else {
                    $list = [];
                    foreach ($player->contents as $itm) {
                        $list[] = $itm->name;
                    }
                    $player->display(I18n::t("You are carrying: %s", implode(', ', $list)));
                }
                break;

            case 'logout':
                // Notify other occupants in room & drop carried inventory to the floor with full event chain
                $world->forceDropCharacterItems($player);
                if ($currentRoom !== null) {
                    foreach ($currentRoom->getOccupants() as $occ) {
                        if ($occ !== $player) {
                            $occ->display(I18n::t("<b>%s</b> has left the game.", $player->name));
                        }
                    }
                }

                $world->fireEvent('onQuit', $player, $player, null);
                if ($currentRoom !== null) {
                    $world->fireEvent('onExit', $player, $player, null);
                    $world->fireEvent('onLoose', $currentRoom, $player, $player);
                }

                $player->display(I18n::t("You have logged out of <b>%s</b>. Goodbye!", $world->name));

                // Remove player from active world and room contents
                $world->removePlayer($player);
                $world->speakSystem(I18n::t('%s has lost connection', $player->name));
                break;

            case 'enter':
                $enterTarget = !empty($arg0) ? $arg0 : $arg1;
                if (!empty($enterTarget)) {
                    $targetObj = $this->findAccessibleObject($player, $enterTarget);
                    if ($targetObj === null) {
                        $player->display(I18n::t("The selected item does not exist anymore."));
                        break;
                    }
                    $player->actEnter($targetObj);
                } else {
                    $player->display(I18n::t("Specify a vehicle to enter."));
                }
                break;

            case 'exit':
                $player->actExit();
                break;

            case 'profile':
                if ($player->container === null) {
                    break;
                }
                $safeProfileInput = $rawInput;
                if (isset($safeProfileInput['txtBox']) && is_string($safeProfileInput['txtBox'])) {
                    $safeProfileInput['txtBox'] = self::escapePlayerText($safeProfileInput['txtBox']);
                }
                $profileOut = $world->fireEvent('onProfile', $player, $player, null, $safeProfileInput, null);
                if (is_string($profileOut) && $profileOut !== '') {
                    $player->display($profileOut);
                }
                $player->display($this->renderProfileMockup($player));
                break;

            case 'chgpass':
                if (!$this->isPlayerConnected($world, $player)) {
                    $player->display('<span style="color:#f87171">' . htmlspecialchars(I18n::t('You must be connected to manage your account.'), ENT_QUOTES, 'UTF-8') . '</span>');
                    break;
                }
                $curPass  = trim((string)($rawInput['current_password'] ?? $arg0));
                $newPass  = trim((string)($rawInput['new_password'] ?? $arg1));
                $hasConf  = array_key_exists('confirm_password', $rawInput);
                $confPass = $hasConf ? trim((string)$rawInput['confirm_password']) : $newPass;

                if ($curPass === '' || $newPass === '' || ($hasConf && $confPass === '')) {
                    $player->display('<span style="color:#f87171">' . htmlspecialchars(I18n::t('Please fill in all password fields.'), ENT_QUOTES, 'UTF-8') . '</span>');
                    $player->display($this->renderProfileMockup($player));
                    break;
                }
                if ($newPass !== $confPass) {
                    $player->display('<span style="color:#f87171">' . htmlspecialchars(I18n::t('New password and confirmation do not match.'), ENT_QUOTES, 'UTF-8') . '</span>');
                    $player->display($this->renderProfileMockup($player));
                    break;
                }

                $chgRes = $this->pm->changePlayerPassword($world->id, $player->name, $curPass, $newPass, $player->numericId);
                if (empty($chgRes['success'])) {
                    $errMsg = (string)($chgRes['error'] ?? I18n::t('Password change failed.'));
                    $player->display('<span style="color:#f87171">' . htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') . '</span>');
                    $player->display($this->renderProfileMockup($player));
                    break;
                }

                if (!empty($chgRes['password_hash'])) {
                    $player->password = (string)$chgRes['password_hash'];
                }
                if ($player->numericId === null && !empty($chgRes['numeric_id'])) {
                    $player->numericId = (int)$chgRes['numeric_id'];
                }
                $player->display('<span style="color:#4ade80"><b>' . htmlspecialchars(I18n::t('Password changed successfully.'), ENT_QUOTES, 'UTF-8') . '</b></span>');
                break;

            case 'delacct':
                if (!$this->isPlayerConnected($world, $player)) {
                    $player->display('<span style="color:#f87171">' . htmlspecialchars(I18n::t('You must be connected to manage your account.'), ENT_QUOTES, 'UTF-8') . '</span>');
                    break;
                }
                $curPassDel = trim((string)($rawInput['current_password'] ?? $arg0));
                if ($curPassDel === '') {
                    $player->display('<span style="color:#f87171">' . htmlspecialchars(I18n::t('Current password must be provided in the profile form.'), ENT_QUOTES, 'UTF-8') . '</span>');
                    $player->display($this->renderProfileMockup($player));
                    break;
                }

                $verRes = $this->pm->verifyPlayerPassword($world->id, $player->name, $curPassDel, $player->numericId);
                if (empty($verRes['success'])) {
                    $errMsg = (string)($verRes['error'] ?? I18n::t('Current password is incorrect.'));
                    $player->display('<span style="color:#f87171">' . htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') . '</span>');
                    $player->display($this->renderProfileMockup($player));
                    break;
                }

                // Execute game-level cleanup hook if defined before removing player & persistence records
                if ($world->getEvent("{$player->id}.onDeleteAccount") !== null || $world->getEvent('onDeleteAccount') !== null) {
                    $safeDelInput = $rawInput;
                    if (isset($safeDelInput['txtBox']) && is_string($safeDelInput['txtBox'])) {
                        $safeDelInput['txtBox'] = self::escapePlayerText($safeDelInput['txtBox']);
                    }
                    unset($safeDelInput['current_password'], $safeDelInput['new_password'], $safeDelInput['confirm_password']);
                    $world->fireEvent('onDeleteAccount', $player, $player, null, $safeDelInput);
                }

                // Drop carried items into current room/container and disconnect player from world
                $world->forceDropCharacterItems($player);
                if ($currentRoom !== null) {
                    foreach ($currentRoom->getOccupants() as $occ) {
                        if ($occ !== $player) {
                            $occ->display(I18n::t("<b>%s</b> has left the game.", $player->name));
                        }
                    }
                    $world->fireEvent('onExit', $player, $player, null);
                    $world->fireEvent('onLoose', $currentRoom, $player, $player);
                }
                $world->removePlayer($player);
                $world->speakSystem(I18n::t('%s has lost connection', $player->name));

                // Delete engine persistence records (dimx_players / player_*.json, dimx_commands / cmd_*.txt)
                $resolvedNumericId = isset($verRes['numeric_id']) ? (int)$verRes['numeric_id'] : $player->numericId;
                $this->pm->deletePlayerAccount($world->id, $player->name, $resolvedNumericId, $player->id);

                $player->accountDeleted = true;
                $player->display(I18n::t('Your account "%s" has been deleted.', $player->name));
                break;

            case 'saveprof':
                if (!$this->isPlayerConnected($world, $player)) {
                    $player->display('<span style="color:#f87171">' . htmlspecialchars(I18n::t('You must be connected to manage your account.'), ENT_QUOTES, 'UTF-8') . '</span>');
                    break;
                }
                $email = trim((string)($rawInput['email'] ?? $arg0));
                if ($email !== '' && (strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                    $player->display('<span style="color:#f87171">' . htmlspecialchars(I18n::t('Please enter a valid email address.'), ENT_QUOTES, 'UTF-8') . '</span>');
                    $player->display($this->renderProfileMockup($player, $email));
                    break;
                }

                $existingPrefs = $this->pm->getPlayerPrefs($world->id, $player->name, $player->numericId);
                $previousEmail = trim((string)($existingPrefs['email'] ?? ''));
                $wasVerified   = !empty($existingPrefs['email_verified_at']);
                $emailChanged  = strtolower($email) !== strtolower($previousEmail);

                $prefUpdate = ['email' => $email];
                if ($email === '' || $emailChanged) {
                    $prefUpdate['email_verified_at'] = null;
                }

                $savePrefRes = $this->pm->savePlayerPrefs($world->id, $player->name, $prefUpdate, $player->numericId);
                if (empty($savePrefRes['success'])) {
                    $errMsg = (string)($savePrefRes['error'] ?? I18n::t('Failed saving profile settings.'));
                    $player->display('<span style="color:#f87171">' . htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') . '</span>');
                    $player->display($this->renderProfileMockup($player, $email));
                    break;
                }

                if ($player->numericId === null && !empty($savePrefRes['player_id'])) {
                    $player->numericId = (int)$savePrefRes['player_id'];
                }
                $player->display('<span style="color:#4ade80"><b>' . htmlspecialchars(I18n::t('Profile settings saved.'), ENT_QUOTES, 'UTF-8') . '</b></span>');

                if ($email !== '') {
                    $playerId = (int)($player->numericId ?? ($savePrefRes['player_id'] ?? 0));
                    if ($playerId > 0) {
                        $mailConfig = $this->config;
                        if (empty($mailConfig['base_url']) && $this->baseUrl !== '') {
                            $mailConfig['base_url'] = $this->baseUrl;
                        }
                        $mailManager = new MailManager($this->pm, $mailConfig);

                        if ($emailChanged) {
                            $enqRes = $mailManager->enqueueActivation($playerId, $email, $player->name, $world->name);
                            if (!empty($enqRes['success'])) {
                                $player->display('<span style="color:#38bdf8">' . htmlspecialchars(I18n::t('A confirmation email has been queued for %s. Please check your inbox and click the activation link.', $email), ENT_QUOTES, 'UTF-8') . '</span>');
                            } elseif (($enqRes['code'] ?? '') === 'rate_limited') {
                                $player->display('<span style="color:#fbbf24">' . htmlspecialchars((string)($enqRes['error'] ?? I18n::t('A verification email was already sent within the last 24 hours.')), ENT_QUOTES, 'UTF-8') . '</span>');
                            } elseif (($enqRes['code'] ?? '') !== 'db_unavailable') {
                                $this->log('saveprof: failed to enqueue activation email: ' . (string)($enqRes['error'] ?? 'unknown'));
                                $player->display('<span style="color:#fbbf24">' . htmlspecialchars(I18n::t('Could not queue confirmation email at this time.'), ENT_QUOTES, 'UTF-8') . '</span>');
                            }
                        } elseif (!$wasVerified && !$mailManager->hasRecentActivation($playerId)) {
                            $enqRes = $mailManager->enqueueActivation($playerId, $email, $player->name, $world->name);
                            if (!empty($enqRes['success'])) {
                                $player->display('<span style="color:#38bdf8">' . htmlspecialchars(I18n::t('A confirmation email has been queued for %s. Please check your inbox and click the activation link.', $email), ENT_QUOTES, 'UTF-8') . '</span>');
                            } elseif (($enqRes['code'] ?? '') !== 'db_unavailable' && ($enqRes['code'] ?? '') !== 'rate_limited') {
                                $this->log('saveprof: failed to enqueue activation email: ' . (string)($enqRes['error'] ?? 'unknown'));
                            }
                        }
                    }
                }
                break;

            case 'save':
                if ($player->container === null) {
                    break;
                }
                $saveAllowed = $world->fireEvent('onSave', $player, $player, $player, $rawInput);
                if ($saveAllowed === false || $saveAllowed === 0 || $saveAllowed === '0') {
                    break;
                }
                $this->pm->savePlayer($player);
                $player->display(I18n::t("Game saved!"));
                break;

            case 'login':
                // Initial login / connection handshake; room description is rendered by UI / view
                break;

            case 'popmsg':
                $msgId = !empty($arg0) ? $arg0 : (!empty($arg1) ? $arg1 : ($_REQUEST['msgid'] ?? ''));
                if ($msgId !== '') {
                    $player->popMessage((string)$msgId);
                }
                break;

            case 'rotl':
                $player->rotate('l');
                break;

            case 'rotr':
                $player->rotate('r');
                break;

            case 'rev':
                $player->rotate('b');
                break;

            default:
                // Check active panels first, then all world panels (matching DimX world.getAllPanelButtons().getIC(cmd))
                $btn = null;
                foreach ($player->getActivePanels() as $ap) {
                    $btn = $ap->getButton($cmd);
                    if ($btn !== null) {
                        break;
                    }
                }
                if ($btn === null) {
                    foreach ($world->panels as $wp) {
                        $btn = $wp->getButton($cmd);
                        if ($btn !== null) {
                            break;
                        }
                    }
                }

                $safeRawInput = $rawInput;
                if (isset($safeRawInput['txtBox']) && is_string($safeRawInput['txtBox'])) {
                    $safeRawInput['txtBox'] = self::escapePlayerText($safeRawInput['txtBox']);
                }

                $handled = false;
                if ($btn !== null) {
                    $handled = true;
                    if (empty($btn->event)) {
                        $this->log("Warning: No event foreseen for command {$cmd}");
                    } else {
                        $isTargetModel = (strlen($btn->eventModel) > 0 && strtoupper($btn->eventModel[0]) === 'T');
                        $rawOwnerArg = $isTargetModel ? $arg1 : $arg0;
                        $targId = self::escapePlayerText($isTargetModel ? $arg0 : $arg1);
                        $cleanOwnerId = preg_replace('/^[a-z]!/i', '', (string)$rawOwnerArg);
                        $o = ($cleanOwnerId !== '')
                            ? ($this->findAccessibleObject($player, $cleanOwnerId) ?? $world->getObjectExt($cleanOwnerId))
                            : null;
                        $owner = $o ?? $player;
                        $cmdInput = array_merge($safeRawInput, ['param' => self::escapePlayerText($arg0), 'arg0' => self::escapePlayerText($arg0), 'arg1' => self::escapePlayerText($arg1)]);
                        $world->evaluateExpression($btn->event, $owner, $player, $targId, $cmdInput);
                    }
                }
                if (!$handled) {
                    $cmdInput = array_merge($safeRawInput, ['param' => self::escapePlayerText($arg0), 'arg0' => self::escapePlayerText($arg0), 'arg1' => self::escapePlayerText($arg1)]);
                    $handled = (bool)$world->fireEvent("cmd_{$cmd}", $player, $player, self::escapePlayerText($arg1), $cmdInput, false);
                }
                if (!$handled) {
                    $player->display(I18n::t("Unknown command: %s", self::escapePlayerText($cmd)));
                }
                break;
        }
    }

    /**
     * Render the built-in [Profile Settings] HTML form outputted on #console
     * by the `profile` command (Change Password -> `chgpass`, Email/Settings -> `saveprof`,
     * and Delete Profile -> `delacct`).
     */
    protected function renderProfileMockup(Player $player, ?string $emailOverride = null): string
    {
        $worldId      = $player->world?->id ?? $this->worldId;
        $actionUrl    = htmlspecialchars(($player->world !== null) ? $player->world->getNavigatorUrl() : 'multiplayer.php', ENT_QUOTES, 'UTF-8');
        $safeName     = htmlspecialchars($player->name, ENT_QUOTES, 'UTF-8');
        $prefs        = $this->pm->getPlayerPrefs($worldId, $player->name, $player->numericId);
        $currentEmail = $emailOverride !== null
            ? $emailOverride
            : (string)($prefs['email'] ?? '');
        $safeEmail    = htmlspecialchars($currentEmail, ENT_QUOTES, 'UTF-8');
        $emailBadge   = '';
        if ($emailOverride === null && $currentEmail !== '') {
            if (!empty($prefs['email_verified_at'])) {
                $emailBadge = ' <span style="color:#4ade80;font-size:0.85em">(&#10003; ' . htmlspecialchars(I18n::t('Verified'), ENT_QUOTES, 'UTF-8') . ')</span>';
            } else {
                $emailBadge = ' <span style="color:#fbbf24;font-size:0.85em">(' . htmlspecialchars(I18n::t('Not verified'), ENT_QUOTES, 'UTF-8') . ')</span>';
            }
        }
        $title        = htmlspecialchars(I18n::t('Profile Settings'), ENT_QUOTES, 'UTF-8');
        $lblAccount   = htmlspecialchars(I18n::t('Account'), ENT_QUOTES, 'UTF-8');
        $lblChangePwd = htmlspecialchars(I18n::t('Change Password'), ENT_QUOTES, 'UTF-8');
        $lblCurPwd    = htmlspecialchars(I18n::t('Current password'), ENT_QUOTES, 'UTF-8');
        $lblNewPwd    = htmlspecialchars(I18n::t('New password'), ENT_QUOTES, 'UTF-8');
        $lblConfPwd   = htmlspecialchars(I18n::t('Confirm new password'), ENT_QUOTES, 'UTF-8');
        $lblEmail     = htmlspecialchars(I18n::t('Email'), ENT_QUOTES, 'UTF-8');
        $lblSave      = htmlspecialchars(I18n::t('Save'), ENT_QUOTES, 'UTF-8');
        $lblDelete    = htmlspecialchars(I18n::t('Delete Profile'), ENT_QUOTES, 'UTF-8');
        $confirmMsgJs = json_encode(
            I18n::t('Your account cannot be recovered after deletion. Are you sure?'),
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
        );
        $delOnclick   = htmlspecialchars(
            "if(!window.confirm({$confirmMsgJs})){return false;}this.form.cmd.value='delacct';",
            ENT_QUOTES,
            'UTF-8'
        );

        return '<fieldset class="dimx-profile-box">'
            . '<legend><font color="yellow">' . $title . '</font></legend> '
            . '<b>' . $lblAccount . ':</b> ' . $safeName . '<br/>'
            . '<form id="form_chgpass" class="dimx-profile-form" method="POST" action="' . $actionUrl . '"'
            . ' onsubmit="var c=(this.cmd&amp;&amp;this.cmd.value)||\'chgpass\';if(typeof window.fetch===\'function\'&amp;&amp;typeof sendCmd===\'function\'){sendCmd(c,\'\',\'\',this);return false;}"'
            . ' style="margin:6px 0 0 0">'
            . '<input type="hidden" name="view" value="scene" />'
            . '<input type="hidden" name="cmd" value="chgpass" />'
            . '<div style="margin-bottom:8px">'
            . '<b>' . $lblCurPwd . ':</b><br/>'
            . '<input type="password" name="current_password" placeholder="' . $lblCurPwd . '" autocomplete="current-password" style="margin:2px 4px 2px 0" />'
            . '</div> '
            . '<div style="margin-bottom:8px">'
            . '<b>' . $lblChangePwd . '</b><br/>'
            . '<input type="password" name="new_password" placeholder="' . $lblNewPwd . '" autocomplete="new-password" onkeydown="if(event.key===\'Enter\'){this.form.cmd.value=\'chgpass\';}" style="margin:2px 4px 2px 0" /> '
            . '<input type="password" name="confirm_password" placeholder="' . $lblConfPwd . '" autocomplete="new-password" onkeydown="if(event.key===\'Enter\'){this.form.cmd.value=\'chgpass\';}" style="margin:2px 4px 2px 0" /> '
            . '<button type="submit" class="dimx-btn" id="btn_chgpass" data-cmd="chgpass" onclick="this.form.cmd.value=\'chgpass\';">' . $lblChangePwd . '</button>'
            . '</div> '
            . '<div style="margin-bottom:8px">'
            . '<b>' . $lblEmail . ':</b>' . $emailBadge . '<br/>'
            . '<input type="text" name="email" value="' . $safeEmail . '" placeholder="' . $lblEmail . '" inputmode="email" autocomplete="email" onkeydown="if(event.key===\'Enter\'){this.form.cmd.value=\'saveprof\';}" style="margin:2px 4px 2px 0" /> '
            . '<button type="submit" class="dimx-btn" id="btn_saveprof" data-cmd="saveprof" onclick="this.form.cmd.value=\'saveprof\';">' . $lblSave . '</button>'
            . '</div> '
            . '<div style="margin-top:6px;padding-top:6px;border-top:1px solid rgba(255,255,255,0.15)">'
            . '<button type="submit" class="dimx-btn" id="btn_delacct" data-cmd="delacct" style="color:#fca5a5" onclick="' . $delOnclick . '">' . $lblDelete . '</button>'
            . '</div>'
            . '</form>'
            . '</fieldset>';
    }

    /**
     * Escape player-supplied text upon receipt so HTML tags/entities cannot be injected
     * into #console, #msgs, or event handlers, while preserving apostrophes and quotes
     * for natural-language text and SmallBasic keyword matching.
     */
    public static function escapePlayerText(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Find an object accessible to the player (in inventory, room, open containers, or room links).
     */
    public function findAccessibleObject(Player $player, string $targetId): ?AdvObject
    {
        if (preg_match('/^[a-z]!(.+)$/i', $targetId, $m)) {
            $targetId = $m[1];
        }

        // 1. Carried in player inventory
        if (isset($player->contents[$targetId])) {
            return $player->contents[$targetId];
        }

        // If player is inside a vehicle:
        if ($player->container instanceof AdvObject && $player->container->isVehicle()) {
            $vehicle = $player->container;
            if ($vehicle->id === $targetId) {
                return $vehicle;
            }
            if (isset($vehicle->contents[$targetId])) {
                return $vehicle->contents[$targetId];
            }
            // Inside open container in vehicle or player inventory
            foreach ($vehicle->contents as $cont) {
                if ($cont instanceof AdvObject && $cont->isOpen() && !$cont->isVehicle() && isset($cont->contents[$targetId])) {
                    return $cont->contents[$targetId];
                }
            }
            foreach ($player->contents as $cont) {
                if ($cont instanceof AdvObject && $cont->isOpen() && !$cont->isVehicle() && isset($cont->contents[$targetId])) {
                    return $cont->contents[$targetId];
                }
            }
            // Global world lookup checked via isAccessibleFrom
            $world = $player->world ?? null;
            if ($world !== null) {
                $globalObj = $world->contents[$targetId] ?? $world->getCharacter($targetId) ?? $world->getItem($targetId) ?? null;
                if ($globalObj instanceof AdvObject && $globalObj->isAccessibleFrom($player)) {
                    return $globalObj;
                }
            }
            return null;
        }

        $currentRoom = $player->getRoom();
        // 2. Directly in current room
        if ($currentRoom !== null && isset($currentRoom->contents[$targetId])) {
            return $currentRoom->contents[$targetId];
        }
        // 3. Inside an open container in the room or player inventory (excluding vehicles)
        if ($currentRoom !== null) {
            foreach ($currentRoom->contents as $cont) {
                if ($cont instanceof AdvObject && $cont->isOpen() && !$cont->isVehicle() && isset($cont->contents[$targetId])) {
                    return $cont->contents[$targetId];
                }
            }
        }
        foreach ($player->contents as $cont) {
            if ($cont instanceof AdvObject && $cont->isOpen() && !$cont->isVehicle() && isset($cont->contents[$targetId])) {
                return $cont->contents[$targetId];
            }
        }
        $targetLower = strtolower(trim($targetId));
        foreach ($player->contents as $id => $it) {
            if ($it instanceof AdvObject && (strtolower((string)$id) === $targetLower || strtolower($it->name ?? '') === $targetLower)) {
                return $it;
            }
        }
        if ($currentRoom !== null) {
            foreach ($currentRoom->contents as $id => $it) {
                if ($it instanceof AdvObject && (strtolower((string)$id) === $targetLower || strtolower($it->name ?? '') === $targetLower)) {
                    return $it;
                }
            }
        }
        // 4. Directional way or link in the room
        if ($currentRoom !== null) {
            $way = $currentRoom->getWay($targetId);
            if ($way !== null) {
                return $way;
            }
            $targetUpper = strtoupper(trim($targetId));
            $matchingLinks = [];
            foreach ($currentRoom->getLinks() as $lnk) {
                if (strtoupper($lnk->getDirection($currentRoom->id)) === $targetUpper) {
                    $matchingLinks[] = $lnk;
                }
            }
            if (!empty($matchingLinks)) {
                // If any matching link is openable or locked, prefer it (e.g. door vs open passage in same direction)
                foreach ($matchingLinks as $ml) {
                    if ($ml->isOpenable() || $ml->isLocked() || !empty($ml->icon)) {
                        return $ml;
                    }
                }
                return $matchingLinks[0];
            }
            $way = $currentRoom->getLinkByDirection($targetId);
            if ($way !== null) {
                return $way;
            }
            $targetLower = strtolower(trim($targetId));
            foreach ($currentRoom->getLinks() as $lnk) {
                if ($lnk instanceof Link) {
                    $displayName = strtolower($lnk->getName($currentRoom->id));
                    $rawName = strtolower($lnk->name ?? '');
                    if ($displayName === $targetLower
                        || ($rawName !== '' && $rawName === $targetLower)
                        || ltrim($displayName, 'the ') === ltrim($targetLower, 'the ')
                        || ($rawName !== '' && ltrim($rawName, 'the ') === ltrim($targetLower, 'the '))
                        || ($targetLower !== '' && str_contains($displayName, $targetLower))
                        || ($rawName !== '' && $targetLower !== '' && str_contains($rawName, $targetLower))) {
                        return $lnk;
                    }
                }
            }
        }
        // 5. Global world occupants or items or links
        $world = $player->world ?? null;
        if ($world !== null) {
            $globalObj = $world->contents[$targetId] ?? $world->getCharacter($targetId) ?? $world->getItem($targetId) ?? $world->getLink($targetId) ?? null;
            if ($globalObj !== null && $globalObj->isAccessibleFrom($player)) {
                return $globalObj;
            }
        }
        return null;
    }

    /**
     * Use an adventure object for the given player.
     */
    public function actUse(AdvObject $targetObj, Player $player): bool
    {
        return $player->actUse($targetObj);
    }

    /**
     * Use two adventure objects together for the given player.
     */
    public function actUseWith(AdvObject $obj1, AdvObject $obj2, Player $player): bool
    {
        return $player->actUseWith($obj1, $obj2);
    }

    /**
     * Open an adventure object for the given player.
     */
    public function actOpen(AdvObject $targetObj, Player $player): bool
    {
        return $player->actOpen($targetObj);
    }

    /**
     * Close an adventure object for the given player.
     */
    public function actClose(AdvObject $targetObj, Player $player): bool
    {
        return $player->actClose($targetObj);
    }

    /**
     * Search an adventure object or container (or current room) for the given player.
     */
    public function actSearch(?AdvObject $targetObj, Player $player): bool
    {
        return $player->actSearch($targetObj);
    }

    /**
     * Pick up an item for the given player.
     */
    public function actPick(AdvObject $item, Player $player): bool
    {
        return $player->actPick($item);
    }

    /**
     * Give an item to another character for the given player.
     */
    public function actGive(Item $item, Character $recipient, Player $player): bool
    {
        return $player->actGive($item, $recipient);
    }

    /**
     * Format a list of contained objects as clickable console links with icons.
     *
     * @param array<int|string, AdvObject> $contents
     * @return array<int, string>
     */
    private function formatConsoleItemLinks(World $world, Player $player, array $contents, bool $skipHidden = false): array
    {
        $itemLinks = [];
        $skin = $player->skin ?? $world->skins['default'] ?? $world->defaultSkin;
        foreach ($contents as $it) {
            if ($skipHidden && $it->isHidden()) {
                continue;
            }
            $ico = $it->getResolvedIcon($skin?->getItemIcon() ?? '');
            $iconImg = !empty($ico)
                ? "<img src=\"" . htmlspecialchars($ico) . "\" alt=\"" . htmlspecialchars($it->name) . "\" style=\"width:20px;height:20px;object-fit:contain;vertical-align:middle;margin-right:4px;border-radius:2px\" />"
                : "📦 ";
            $itemLinks[] = "<a href=\"javascript:void(0)\" class=\"dimx-onscreen-obj\" data-obj-id=\"" . htmlspecialchars($it->id) . "\" data-obj-type=\"i\" data-obj-name=\"" . htmlspecialchars($it->name) . "\" onclick=\"clickObject(this)\" style=\"color:#38bdf8;text-decoration:none;display:inline-flex;align-items:center;cursor:pointer;\">{$iconImg}<b>" . htmlspecialchars($it->name) . "</b></a>";
        }
        return $itemLinks;
    }

    /**
     * Put an item into a container for the given player.
     */
    public function actPut(AdvObject $what, AdvObject $where, Player $player): bool
    {
        return $player->actPut($what, $where);
    }
}
