<?php
declare(strict_types=1);

/**
 * savImporter.php - DimensioneX (.sav) to DimensioneY Player Importer
 *
 * Interactive CLI utility that reads a DimensioneX Java .properties savegame (.sav),
 * locates a player's entries by nickname, validates room placement against the
 * currently configured DimensioneY world, and imports the adapted player profile
 * into the active DimensioneY persistence backend (MySQL or JSON file storage).
 *
 * Usage:
 *   php tools/savImporter.php [path/to/file.sav] [--php-dir=/path/to/dimy/php]
 */

if (PHP_SAPI !== 'cli') {
    $msg = "This script must be run from the command line (CLI).\n";
    if (defined('STDERR')) {
        fwrite(STDERR, $msg);
    } else {
        echo $msg;
    }
    exit(1);
}

// Always display errors on CLI so failures never go silently to error_log
ini_set('display_errors', '1');
error_reporting(E_ALL);

// Parse CLI args: optional .sav path and optional --php-dir=<path>
$savArg    = null;
$phpDirArg = null;
for ($i = 1; $i < count($argv); $i++) {
    $arg = (string)$argv[$i];
    if (str_starts_with($arg, '--php-dir=')) {
        $phpDirArg = substr($arg, 10);
    } elseif ($arg === '--php-dir' && isset($argv[$i + 1])) {
        $phpDirArg = (string)$argv[++$i];
    } elseif ($savArg === null && !str_starts_with($arg, '--')) {
        $savArg = $arg;
    }
}

// Locate DimensioneY's php/ directory (containing autoload.php and config.php)
$resolvePhpDir = function (?string $explicit): string {
    $candidates = [];
    if ($explicit !== null && trim($explicit) !== '') {
        $candidates[] = rtrim(trim($explicit), '/\\');
    }
    $candidates[] = __DIR__ . '/../php';
    $candidates[] = __DIR__ . '/php';
    $candidates[] = __DIR__ . '/dimya/php';
    $candidates[] = __DIR__ . '/dimy/php';
    $candidates[] = __DIR__;
    $cwd = getcwd();
    if ($cwd !== false) {
        $candidates[] = $cwd . '/php';
        $candidates[] = $cwd . '/../php';
        $candidates[] = $cwd . '/dimya/php';
    }

    foreach ($candidates as $dir) {
        if (is_file($dir . '/autoload.php')) {
            return realpath($dir) ?: $dir;
        }
    }

    echo "Could not automatically locate DimensioneY's php/ directory (containing autoload.php).\n";
    echo "Checked relative to " . __DIR__ . " and " . ($cwd ?: '.') . ".\n";
    while (true) {
        echo "Enter path to DimensioneY's php/ directory (empty to quit): ";
        $line = fgets(STDIN);
        $input = ($line === false) ? '' : rtrim(trim($line), '/\\');
        if ($input === '') {
            exit(1);
        }
        if (is_file($input . '/autoload.php')) {
            return realpath($input) ?: $input;
        }
        if (is_file($input . '/php/autoload.php')) {
            return realpath($input . '/php') ?: ($input . '/php');
        }
        echo "ERROR: autoload.php not found in '{$input}'. Please try again.\n";
    }
};

$phpDir = $resolvePhpDir($phpDirArg);
require_once $phpDir . '/autoload.php';

use Dimx\GameEngine;
use Dimx\PersistenceManager;
use Dimx\Room;
use Dimx\World;

class SavImporter
{
    /** Known DimensioneX per-player key suffixes in .sav files */
    private const PLAYER_SUFFIXES = [
        'name',
        'pass',
        'location',
        'image',
        'properties',
        'items',
        'when',
        'login',
        'panel',
        'events',
        'cluster',
        'worldId',
        'worldInstanceId',
        'worldVersion',
        'fbid',
    ];

    private PersistenceManager $pm;
    private World $world;
    private string $storageDir;

    public function __construct(PersistenceManager $pm, World $world, string $storageDir)
    {
        $this->pm         = $pm;
        $this->world      = $world;
        $this->storageDir = rtrim($storageDir, '/\\');
    }

    public function run(?string $savPathArg = null): int
    {
        echo "\n" . str_repeat('=', 66) . "\n";
        echo "       DIMENSIONEX (.sav) -> DIMENSIONEY PLAYER IMPORTER\n";
        echo str_repeat('=', 66) . "\n\n";

        $conn = $this->pm->checkConnection();
        echo "Persistence : {$conn['type']} ({$conn['message']})\n";
        echo "Target Game : {$this->world->name} (world_id: {$this->world->id})\n";
        echo "Loaded Rooms: " . count($this->world->rooms) . "\n\n";

        // Resolve .sav file path
        $savPath = $savPathArg;
        if ($savPath === null || trim($savPath) === '') {
            $defaultSav = __DIR__ . '/../_diagnose/sottomondo.sav';
            $hint = file_exists($defaultSav) ? " [{$defaultSav}]" : '';
            $input = $this->prompt("Path to .sav file{$hint}: ");
            $savPath = ($input === '' && file_exists($defaultSav)) ? $defaultSav : $input;
        }

        if ($savPath === '' || !is_file($savPath) || !is_readable($savPath)) {
            echo "ERROR: Cannot read .sav file: {$savPath}\n";
            return 1;
        }

        echo "Reading {$savPath}...\n";
        $savRaw = $this->parseSavFile($savPath);
        echo "Loaded " . count($savRaw) . " entries from .sav file.\n\n";

        while (true) {
            echo "Select an option:\n";
            echo "  1) Import a player profile\n";
            echo "  2) Import a game setting\n";
            echo "  0) Quit\n";
            $choice = $this->prompt("Choice [1/2/0]: ");

            if ($choice === '' || $choice === '0' || strtolower($choice) === 'q') {
                echo "Exiting.\n";
                return 0;
            }

            if ($choice === '1') {
                $this->runPlayerImportLoop($savRaw);
            } elseif ($choice === '2') {
                $this->runSettingImportLoop($savRaw);
            } else {
                echo "Invalid choice '{$choice}'. Please enter 1, 2, or 0.\n\n";
                continue;
            }

            echo "\n";
        }
    }

    /**
     * Interactive loop for option 1: Import a player profile.
     *
     * @param array<string, string> $savRaw
     */
    private function runPlayerImportLoop(array $savRaw): void
    {
        while (true) {
            $nickname = $this->prompt("\nEnter player Nickname to import (empty to return to menu): ");
            if ($nickname === '') {
                return;
            }

            $this->importSinglePlayer($savRaw, $nickname);

            echo "\n";
            if (!$this->confirm("Import another player?", false)) {
                return;
            }
        }
    }

    /**
     * Interactive loop for option 2: Import a non-player game setting.
     *
     * @param array<string, string> $savRaw
     */
    private function runSettingImportLoop(array $savRaw): void
    {
        $settings = $this->extractNonPlayerSettings($savRaw);
        if (empty($settings)) {
            echo "\nNo non-player game settings found in the .sav file.\n";
            return;
        }

        $keys = array_keys($settings);

        while (true) {
            echo "\n--- Non-Player Game Settings in .sav (" . count($keys) . ") ---\n";
            foreach ($keys as $idx => $key) {
                $num = $idx + 1;
                $unescaped = $this->unescapeJavaProperties($settings[$key]);
                $preview = $this->formatSettingPreview($unescaped);
                printf("  %2d) %-24s %s\n", $num, $key, $preview);
            }
            echo "--------------------------------------------------\n";

            $input = $this->prompt("Enter setting name or number to import (empty to return to menu): ");
            if ($input === '') {
                return;
            }

            $selectedKey = null;
            if (ctype_digit($input)) {
                $numIdx = (int)$input - 1;
                if (isset($keys[$numIdx])) {
                    $selectedKey = $keys[$numIdx];
                }
            } else {
                // Exact match first, then case-insensitive fallback
                if (array_key_exists($input, $settings)) {
                    $selectedKey = $input;
                } else {
                    foreach ($keys as $k) {
                        if (strcasecmp($k, $input) === 0) {
                            $selectedKey = $k;
                            break;
                        }
                    }
                }
            }

            if ($selectedKey === null) {
                echo "ERROR: Setting '{$input}' not found in the non-player settings list.\n";
                continue;
            }

            $this->importSingleSetting($selectedKey, $settings[$selectedKey]);

            echo "\n";
            if (!$this->confirm("Import another game setting?", false)) {
                return;
            }
        }
    }

    /**
     * Extract all non-player settings from the parsed .sav file, sorted by key name.
     *
     * @param array<string, string> $savRaw
     * @return array<string, string>
     */
    public function extractNonPlayerSettings(array $savRaw): array
    {
        $pattern = '/_(' . implode('|', array_map('preg_quote', self::PLAYER_SUFFIXES)) . ')$/';
        $settings = [];
        foreach ($savRaw as $key => $rawVal) {
            if (preg_match($pattern, $key)) {
                continue;
            }
            $settings[$key] = $rawVal;
        }
        uksort($settings, 'strnatcasecmp');
        return $settings;
    }

    /**
     * Import a single non-player setting into DimensioneY persistence (dimx_settings / settings JSON).
     */
    private function importSingleSetting(string $key, string $rawValue): void
    {
        $value = $this->unescapeJavaProperties($rawValue);

        echo "\n--- Game Setting Import Summary ---\n";
        echo "  Setting Key : {$key}\n";
        if (str_starts_with($value, '!set!')) {
            $body = substr($value, 5);
            $entries = ($body === '') ? [] : array_filter(explode(',', $body), fn($p) => $p !== '');
            echo "  Type        : SmallBasic Set (" . count($entries) . " entries)\n";
            $sample = array_slice($entries, 0, 8);
            if (!empty($sample)) {
                echo "  Sample      : " . implode(', ', $sample);
                if (count($entries) > 8) {
                    echo ' ... (+' . (count($entries) - 8) . ' more)';
                }
                echo "\n";
            }
        } else {
            echo "  Type        : Scalar / String (" . strlen($value) . " bytes)\n";
            echo "  Value       : " . $this->truncatePreview($value, 120) . "\n";
        }
        echo "-----------------------------------\n";

        $existing = $this->pm->getSetting($this->world->id, $key, null);
        if ($existing !== null) {
            echo "\nSetting '{$key}' already exists in current game persistence.\n";
            echo "  Current value: " . $this->formatSettingPreview((string)$existing) . "\n";
            if (!$this->confirm("Overwrite existing setting '{$key}'?", false)) {
                echo "Import cancelled.\n";
                return;
            }
        }

        echo "\n";
        if (!$this->confirm("Are you sure you want to load setting '{$key}' into game {$this->world->name}?", false)) {
            echo "Import cancelled.\n";
            return;
        }

        $ok = $this->pm->saveSetting($this->world->id, $key, $value);
        if ($ok) {
            echo "\nSUCCESS: Setting '{$key}' imported into game '{$this->world->name}' (world_id='{$this->world->id}').\n";
            echo "Note: Reset the game (or reload the world) for in-memory world state to pick up the new setting.\n";
        } else {
            echo "\nERROR: Failed to save setting '{$key}' into persistence.\n";
        }
    }

    private function formatSettingPreview(string $value): string
    {
        if (str_starts_with($value, '!set!')) {
            $body = substr($value, 5);
            $count = ($body === '') ? 0 : count(array_filter(explode(',', $body), fn($p) => $p !== ''));
            return "[Set: {$count} " . ($count === 1 ? 'entry' : 'entries') . ']';
        }
        if ($value === '') {
            return '(empty)';
        }
        return '"' . $this->truncatePreview($value, 55) . '"';
    }

    private function truncatePreview(string $str, int $maxLen): string
    {
        $clean = str_replace(["\r", "\n"], ['\r', '\n'], $str);
        if (strlen($clean) <= $maxLen) {
            return $clean;
        }
        return substr($clean, 0, $maxLen - 3) . '...';
    }

    private function importSinglePlayer(array $savRaw, string $nickname): void
    {
        $prefix = $this->cookPrefix($nickname);
        $entries = $this->extractPlayerEntries($savRaw, $prefix);

        if (empty($entries)) {
            echo "ERROR: No entries found for prefix '{$prefix}_*' in the .sav file.\n";
            return;
        }

        // Verify required entries
        if (!isset($entries['name'])) {
            echo "ERROR: Missing required entry '{$prefix}_name' in the .sav file.\n";
            return;
        }

        $savName = $this->unescapeJavaProperties($entries['name']);
        if ($savName !== $nickname) {
            echo "ERROR: '{$prefix}_name' is '{$savName}', which does not equal '{$nickname}'.\n";
            echo "       Please enter the exact nickname spelling/case (e.g. '{$savName}').\n";
            return;
        }

        $missingCore = [];
        foreach (['properties', 'location', 'pass', 'image'] as $req) {
            if (!array_key_exists($req, $entries)) {
                $missingCore[] = "{$prefix}_{$req}";
            }
        }
        if (!empty($missingCore)) {
            echo "WARNING: Some expected entries are missing: " . implode(', ', $missingCore) . "\n";
        }

        // Adapt DimX data to DimY format
        $adapted = $this->adaptPlayerForDimY($entries, $savName);

        // Validate room location against current world
        $location = $adapted['container_id'];
        $room = ($location !== '') ? $this->world->getRoom($location) : null;
        if (!$room instanceof Room) {
            echo "\nWARNING: Saved location '{$location}' does not correspond to any room in '{$this->world->name}'.\n";
            $defaultRoomId = $this->findDefaultRoomId();
            $location = $this->promptForValidRoomId($defaultRoomId);
            if ($location === null) {
                echo "Import cancelled.\n";
                return;
            }
            $adapted['container_id'] = $location;
            $room = $this->world->getRoom($location);
        }

        // Display summary of adapted data
        $this->printSummary($adapted, $room, $entries);

        // Check if player already exists in current game persistence
        $existing = $this->pm->getPlayerAccount($this->world->id, $savName);
        if ($existing !== null) {
            echo "\nPlayer '{$savName}' already exists in current game persistence (id={$existing['id']}).\n";
            if (!$this->confirm("Overwrite existing player '{$savName}'?", false)) {
                echo "Import cancelled.\n";
                return;
            }
        }

        // Final confirmation
        echo "\n";
        if (!$this->confirm("Are you sure you want to load data of player {$savName} into game {$this->world->name}?", false)) {
            echo "Import cancelled.\n";
            return;
        }

        // Persist adapted player
        $ok = $this->writePlayerToPersistence($adapted, $existing);
        if ($ok) {
            echo "\nSUCCESS: Player '{$savName}' imported into game '{$this->world->name}' (world_id='{$this->world->id}').\n";
        } else {
            echo "\nERROR: Failed to save player '{$savName}' into persistence.\n";
        }
    }

    /**
     * Convert a player nickname into the DimensioneX .sav key prefix.
     * Lowercases and replaces spaces with underscores (matching DimX/uw-tools).
     */
    public function cookPrefix(string $nickname): string
    {
        return strtolower(str_replace(' ', '_', trim($nickname)));
    }

    /**
     * Parse a Java .properties (.sav) file into raw [key => rawValue] pairs.
     * Raw values preserve Java escaping (\=, \:, \!, \uXXXX) so structured fields
     * like _properties can be split accurately before unescaping.
     *
     * @return array<string, string>
     */
    public function parseSavFile(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return [];
        }

        $result = [];
        $count = count($lines);
        for ($i = 0; $i < $count; $i++) {
            $line = ltrim($lines[$i]);
            if ($line === '' || $line[0] === '#' || $line[0] === '!') {
                continue;
            }

            // Handle Java .properties line continuation (odd number of trailing backslashes)
            while ($this->hasTrailingContinuationBackslash($line) && ($i + 1) < $count) {
                $line = substr($line, 0, -1) . ltrim($lines[++$i]);
            }

            // Split on first unescaped '='
            $eqPos = $this->findUnescapedChar($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = $this->unescapeJavaProperties(trim(substr($line, 0, $eqPos)));
            $val = substr($line, $eqPos + 1);
            $result[$key] = $val;
        }

        return $result;
    }

    /**
     * Extract all known `<prefix>_<suffix>` entries for a player.
     *
     * @param array<string, string> $savRaw
     * @return array<string, string> Map of suffix => rawValue
     */
    public function extractPlayerEntries(array $savRaw, string $prefix): array
    {
        $entries = [];
        foreach (self::PLAYER_SUFFIXES as $suffix) {
            $fullKey = $prefix . '_' . $suffix;
            if (array_key_exists($fullKey, $savRaw)) {
                $entries[$suffix] = $savRaw[$fullKey];
            }
        }
        return $entries;
    }

    /**
     * Adapt extracted DimensioneX player entries into DimensioneY persistence structure.
     *
     * @param array<string, string> $entries
     * @return array<string, mixed>
     */
    public function adaptPlayerForDimY(array $entries, string $playerName): array
    {
        // Password (unencrypted in .sav -> bcrypt hash in DimY, or '' if empty)
        $rawPass = isset($entries['pass']) ? $this->unescapeJavaProperties($entries['pass']) : '';
        $hashedPass = ($rawPass !== '') ? password_hash($rawPass, PASSWORD_DEFAULT) : '';

        // Room location
        $location = isset($entries['location']) ? trim($this->unescapeJavaProperties($entries['location'])) : '';

        // Properties (including sets and oldimage adaptation)
        $properties = isset($entries['properties'])
            ? $this->parsePropertiesField($entries['properties'])
            : [];

        // Avatar image: NewImage("url", w, h) -> properties['__image']
        $imageMeta = null;
        if (!empty($entries['image'])) {
            $imageMeta = $this->parseNewImage($this->unescapeJavaProperties($entries['image']));
            if ($imageMeta !== null) {
                $properties['__image'] = $imageMeta;
            }
        }

        // Top-level score column (kept in sync with Score property)
        $score = 0;
        if (isset($properties['Score'])) {
            $score = (int)$properties['Score'];
        } elseif (isset($properties['score'])) {
            $score = (int)$properties['score'];
        }

        // Inventory items
        $items = isset($entries['items'])
            ? $this->parseItemsField($this->unescapeJavaProperties($entries['items']))
            : [];

        // Last save timestamp (nickname_when -> updated_at)
        $updatedAt = date('Y-m-d H:i:s');
        if (!empty($entries['when'])) {
            $whenStr = trim($this->unescapeJavaProperties($entries['when']));
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $whenStr)) {
                $updatedAt = $whenStr;
            }
        }

        return [
            'name'          => $playerName,
            'player_id'     => $playerName,
            'password'      => $hashedPass,
            'has_password'  => ($rawPass !== ''),
            'is_bot'        => false,
            'score'         => $score,
            'container_id'  => $location,
            'properties'    => $properties,
            'image_meta'    => $imageMeta,
            'items'         => $items,
            'updated_at'    => $updatedAt,
            'skipped'       => $this->collectSkippedInfo($entries),
        ];
    }

    /**
     * Parse raw `nickname_properties` value from .sav into a DimY associative array.
     *
     * In DimX .sav files:
     *  - Top-level properties are separated by ','
     *  - Key/value separator is '\=' (Java-escaped '=')
     *  - Nested sets start with '\!set\!' and use '*' as entry separator and '\=' as k/v separator
     *  - Nested NewImage(...) uses '*' instead of ',' between arguments
     *
     * @return array<string, mixed>
     */
    public function parsePropertiesField(string $rawProps): array
    {
        $props = [];
        if (trim($rawProps) === '') {
            return $props;
        }

        $tokens = explode(',', $rawProps);
        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }

            // In Java .properties, '=' inside values is escaped as '\='
            $sepPos = strpos($token, '\\=');
            $sepLen = 2;
            if ($sepPos === false) {
                $sepPos = strpos($token, '=');
                $sepLen = 1;
            }
            if ($sepPos === false) {
                continue;
            }

            $key = $this->unescapeJavaProperties(substr($token, 0, $sepPos));
            $rawVal = substr($token, $sepPos + $sepLen);
            $val = $this->unescapeJavaProperties($rawVal);

            if ($key === '') {
                continue;
            }

            // Nested SmallBasic Set: !set!k1=v1*k2=v2
            if (str_starts_with($val, '!set!')) {
                $props[$key] = $this->parseDimxSet(substr($val, 5));
                continue;
            }

            // Nested NewImage("url"*w*h) (e.g. oldimage): extract URL string for DimY compatibility
            if (stripos($val, 'NewImage(') === 0) {
                $parsedImg = $this->parseNewImage($val);
                if ($parsedImg !== null) {
                    $props[$key] = $parsedImg['src'];
                    continue;
                }
            }

            // Scalar conversion (preserve 'created' timestamps and leading-zero strings as strings)
            $props[$key] = $this->coerceScalar($val, $key);
        }

        return $props;
    }

    /**
     * Parse the body of a DimX `!set!...` string (after stripping `!set!`) into a PHP array.
     *
     * @return array<string|int, mixed>
     */
    private function parseDimxSet(string $body): array
    {
        if ($body === '') {
            return [];
        }

        $result = [];
        $parts = explode('*', $body);
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $eqPos = strpos($part, '=');
            if ($eqPos !== false) {
                $k = str_replace(['!1!', '!2!'], [',', '='], trim(substr($part, 0, $eqPos)));
                $v = str_replace(['!1!', '!2!'], [',', '='], trim(substr($part, $eqPos + 1)));
                $result[$k] = $this->coerceScalar($v, $k);
            } else {
                $k = str_replace(['!1!', '!2!'], [',', '='], trim($part));
                $result[$k] = '';
            }
        }
        return $result;
    }

    /**
     * Parse a DimX `NewImage("url", w, h)` or `NewImage("url"*w*h)` expression.
     *
     * @return array{src: string, width: int, height: int}|null
     */
    public function parseNewImage(string $expr): ?array
    {
        $expr = trim($expr);
        if (preg_match('/^NewImage\(\s*"([^"]+)"\s*(?:[,*]\s*(\d+)\s*[,*]\s*(\d+))?\s*\)$/i', $expr, $m)) {
            return [
                'src'    => $m[1],
                'width'  => isset($m[2]) ? (int)$m[2] : 0,
                'height' => isset($m[3]) ? (int)$m[3] : 0,
            ];
        }
        return null;
    }

    /**
     * Parse `nickname_items` (comma-separated `id`, `id|type`, or `id|type|restoreinfo`)
     * into DimY's `items_json` array structure.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseItemsField(string $rawItems): array
    {
        $items = [];
        $rawItems = trim($rawItems);
        if ($rawItems === '') {
            return $items;
        }

        foreach (explode(',', $rawItems) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $parts = explode('|', $entry, 3);
            $id = trim($parts[0]);
            if ($id === '') {
                continue;
            }
            $type = isset($parts[1]) ? trim($parts[1]) : '';
            $restoreInfo = (isset($parts[2]) && trim($parts[2]) !== '') ? trim($parts[2]) : null;

            $items[] = [
                'id'          => $id,
                'type'        => $type,
                'name'        => '',
                'volume'      => 1,
                'properties'  => [],
                'restoreinfo' => $restoreInfo,
            ];
        }

        return $items;
    }

    /**
     * Coerce a scalar string value to int/float/bool where appropriate,
     * preserving strings like `created` timestamps or leading-zero codes.
     */
    private function coerceScalar(string $val, string $key = ''): mixed
    {
        if (strtolower($key) === 'created') {
            return $val;
        }
        if (strtolower($val) === 'true') {
            return true;
        }
        if (strtolower($val) === 'false') {
            return false;
        }
        if (is_numeric($val)) {
            // Preserve leading-zero strings like "0001"
            if (preg_match('/^-?0\d+$/', $val)) {
                return $val;
            }
            return str_contains($val, '.') ? (float)$val : (int)$val;
        }
        return $val;
    }

    /**
     * Unescape Java .properties escape sequences (\uXXXX, \=, \:, \!, \\, \n, \r, \t).
     */
    public function unescapeJavaProperties(string $str): string
    {
        $len = strlen($str);
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            if ($ch === '\\' && ($i + 1) < $len) {
                $next = $str[$i + 1];
                if ($next === 'u' && ($i + 5) < $len) {
                    $hex = substr($str, $i + 2, 4);
                    if (ctype_xdigit($hex)) {
                        $out .= $this->codepointToUtf8((int)hexdec($hex));
                        $i += 5;
                        continue;
                    }
                }
                switch ($next) {
                    case 'n': $out .= "\n"; break;
                    case 'r': $out .= "\r"; break;
                    case 't': $out .= "\t"; break;
                    case 'f': $out .= "\f"; break;
                    default:  $out .= $next; break; // \=, \:, \!, \\, etc.
                }
                $i++;
            } else {
                $out .= $ch;
            }
        }
        return $out;
    }

    /**
     * Pure-PHP Unicode codepoint to UTF-8 conversion (no deprecated utf8_encode).
     */
    private function codepointToUtf8(int $cp): string
    {
        if ($cp < 0x80) {
            return chr($cp);
        }
        if ($cp < 0x800) {
            return chr(0xC0 | ($cp >> 6))
                 . chr(0x80 | ($cp & 0x3F));
        }
        return chr(0xE0 | ($cp >> 12))
             . chr(0x80 | (($cp >> 6) & 0x3F))
             . chr(0x80 | ($cp & 0x3F));
    }

    private function hasTrailingContinuationBackslash(string $line): bool
    {
        $slashes = 0;
        for ($i = strlen($line) - 1; $i >= 0 && $line[$i] === '\\'; $i--) {
            $slashes++;
        }
        return ($slashes % 2) === 1;
    }

    private function findUnescapedChar(string $line, string $target): int|false
    {
        $len = strlen($line);
        for ($i = 0; $i < $len; $i++) {
            if ($line[$i] === '\\') {
                $i++;
                continue;
            }
            if ($line[$i] === $target) {
                return $i;
            }
        }
        return false;
    }

    /**
     * Collect info on DimX fields present in the .sav that are not persisted in DimY.
     *
     * @param array<string, string> $entries
     * @return array<string, string>
     */
    private function collectSkippedInfo(array $entries): array
    {
        $skipped = [];
        $reasons = [
            'cluster'         => 'clusters not implemented in DimY',
            'panel'           => 'not persisted in DimY dimx_players (assigned by game scripts on login)',
            'login'           => 'last-login datetime not stored in DimY dimx_players',
            'events'          => 'per-player saved events not used in DimY',
            'worldId'         => 'DimX metadata (using current DimY world_id)',
            'worldInstanceId' => 'DimX metadata',
            'worldVersion'    => 'DimX metadata',
            'fbid'            => 'legacy Facebook ID not used in DimY',
        ];

        foreach ($reasons as $key => $reason) {
            if (array_key_exists($key, $entries)) {
                $val = trim($this->unescapeJavaProperties($entries[$key]));
                $skipped[$key] = ($val !== '' ? "'{$val}' - " : '(empty) - ') . $reason;
            }
        }
        return $skipped;
    }

    /**
     * Write the adapted player profile into MySQL or JSON file persistence.
     *
     * @param array<string, mixed> $adapted
     * @param array{id: int, player_id: string, name: string, is_bot: bool}|null $existing
     */
    public function writePlayerToPersistence(array $adapted, ?array $existing): bool
    {
        $worldId        = $this->world->id;
        $propertiesJson = json_encode($adapted['properties'], JSON_UNESCAPED_SLASHES);
        $itemsJson      = json_encode($adapted['items'], JSON_UNESCAPED_SLASHES);

        if ($this->pm->isConnected()) {
            $pdo = $this->pm->getPdo();
            if ($pdo === null) {
                return false;
            }
            try {
                if ($existing !== null) {
                    $stmt = $pdo->prepare("
                        UPDATE dimx_players SET
                            player_id       = :pid,
                            name            = :name,
                            password        = :pass,
                            is_bot          = 0,
                            score           = :score,
                            container_id    = :cid,
                            properties_json = :props,
                            items_json      = :items,
                            console_json    = '[]',
                            updated_at      = :updated
                        WHERE id = :id
                    ");
                    return $stmt->execute([
                        ':pid'     => $adapted['player_id'],
                        ':name'    => $adapted['name'],
                        ':pass'    => $adapted['password'],
                        ':score'   => $adapted['score'],
                        ':cid'     => $adapted['container_id'],
                        ':props'   => $propertiesJson,
                        ':items'   => $itemsJson,
                        ':updated' => $adapted['updated_at'],
                        ':id'      => (int)$existing['id'],
                    ]);
                }

                $stmt = $pdo->prepare("
                    INSERT INTO dimx_players
                        (world_id, name, player_id, password, is_bot, score, container_id, properties_json, items_json, console_json, updated_at)
                    VALUES
                        (:wid, :name, :pid, :pass, 0, :score, :cid, :props, :items, '[]', :updated)
                ");
                return $stmt->execute([
                    ':wid'     => $worldId,
                    ':name'    => $adapted['name'],
                    ':pid'     => $adapted['player_id'],
                    ':pass'    => $adapted['password'],
                    ':score'   => $adapted['score'],
                    ':cid'     => $adapted['container_id'],
                    ':props'   => $propertiesJson,
                    ':items'   => $itemsJson,
                    ':updated' => $adapted['updated_at'],
                ]);
            } catch (\PDOException $e) {
                fwrite(STDERR, "DB Error: " . $e->getMessage() . "\n");
                return false;
            }
        }

        // File-based persistence fallback
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0777, true);
        }

        $file = "{$this->storageDir}/player_{$worldId}_{$adapted['name']}.json";
        if ($existing !== null) {
            $numericId = (int)$existing['id'];
        } else {
            $idFile = "{$this->storageDir}/last_player_id.txt";
            $numericId = file_exists($idFile) ? ((int)file_get_contents($idFile) + 1) : 1;
            file_put_contents($idFile, (string)$numericId);
        }

        $data = [
            'numeric_id'   => $numericId,
            'player_id'    => $adapted['player_id'],
            'world_id'     => $worldId,
            'name'         => $adapted['name'],
            'password'     => $adapted['password'],
            'is_bot'       => false,
            'score'        => $adapted['score'],
            'container_id' => $adapted['container_id'],
            'properties'   => $adapted['properties'],
            'items'        => $adapted['items'],
            'console'      => [],
            'updated_at'   => $adapted['updated_at'],
        ];

        return file_put_contents(
            $file,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ) !== false;
    }

    private function findDefaultRoomId(): string
    {
        if ($this->world->startRoom instanceof Room) {
            return $this->world->startRoom->id;
        }
        if (!empty($this->world->defaultRoom) && $this->world->getRoom($this->world->defaultRoom) instanceof Room) {
            return $this->world->defaultRoom;
        }
        foreach ($this->world->rooms as $r) {
            if ($r->getProperty('DEFAULT')) {
                return $r->id;
            }
        }
        $first = reset($this->world->rooms);
        return ($first instanceof Room) ? $first->id : '';
    }

    private function promptForValidRoomId(string $defaultRoomId): ?string
    {
        $hint = ($defaultRoomId !== '') ? " (default: {$defaultRoomId}, type 'list' to view rooms, 'cancel' to abort)" : " (type 'list' to view rooms, 'cancel' to abort)";
        while (true) {
            $input = $this->prompt("Enter target Room ID{$hint}: ");
            if (strtolower($input) === 'cancel') {
                return null;
            }
            if (strtolower($input) === 'list') {
                $ids = array_keys($this->world->rooms);
                echo "Available rooms (" . count($ids) . "): " . implode(', ', array_slice($ids, 0, 60));
                if (count($ids) > 60) {
                    echo " ... (" . (count($ids) - 60) . " more)";
                }
                echo "\n";
                continue;
            }
            if ($input === '' && $defaultRoomId !== '') {
                $input = $defaultRoomId;
            }
            $room = $this->world->getRoom($input);
            if ($room instanceof Room) {
                echo "Selected room: {$room->id} ({$room->name})\n";
                return $room->id;
            }
            echo "Room '{$input}' not found in world '{$this->world->name}'. Please try again.\n";
        }
    }

    /**
     * @param array<string, mixed> $adapted
     * @param array<string, string> $entries
     */
    private function printSummary(array $adapted, Room $room, array $entries): void
    {
        echo "\n--- Player Import Summary ---\n";
        echo "  Nickname    : {$adapted['name']}\n";
        echo "  Password    : " . ($adapted['has_password'] ? '(set -> will be bcrypt-hashed)' : '(empty)') . "\n";
        echo "  Location    : {$room->id} ({$room->name})\n";
        echo "  Score       : {$adapted['score']}\n";
        if ($adapted['image_meta'] !== null) {
            $img = $adapted['image_meta'];
            echo "  Avatar Image: {$img['src']} ({$img['width']}x{$img['height']})\n";
        } else {
            echo "  Avatar Image: (none)\n";
        }
        $propCount = count($adapted['properties']) - (isset($adapted['properties']['__image']) ? 1 : 0);
        echo "  Properties  : {$propCount} properties\n";
        echo "  Items       : " . count($adapted['items']) . " items\n";
        echo "  Last Save   : {$adapted['updated_at']}\n";
        if (!empty($adapted['skipped'])) {
            echo "  Skipped DimX fields:\n";
            foreach ($adapted['skipped'] as $k => $info) {
                echo "    - {$k}: {$info}\n";
            }
        }
        echo "-----------------------------\n";
    }

    private function prompt(string $label): string
    {
        echo $label;
        $line = fgets(STDIN);
        return ($line === false) ? '' : trim($line);
    }

    private function confirm(string $question, bool $defaultYes = false): bool
    {
        $suffix = $defaultYes ? ' [Y/n]: ' : ' [y/N]: ';
        $ans = strtolower($this->prompt($question . $suffix));
        if ($ans === '') {
            return $defaultYes;
        }
        return in_array($ans, ['y', 'yes', 's', 'si'], true);
    }
}

// =========================================================================
// Entrypoint
// =========================================================================

try {
    $configFile = $phpDir . '/config.php';
    if (!is_file($configFile)) {
        fwrite(STDERR, "ERROR: config.php not found in {$phpDir}.\n");
        exit(1);
    }
    $config     = require $configFile;
    $storageDir = $phpDir . '/data';

    $pm = new PersistenceManager($config['db'] ?? [], $storageDir);

    $worldId   = trim((string)($config['world_id'] ?? 'main'));
    $worldFile = $config['world_file'] ?? $config['default_world'] ?? null;
    if (empty($worldFile) || (!is_file($worldFile) && !preg_match('#^https?://#i', (string)$worldFile))) {
        fwrite(STDERR, "ERROR: Configured world_file not found in {$configFile}: " . var_export($worldFile, true) . "\n");
        exit(1);
    }

    $engine = new GameEngine($pm, $worldId, (string)$worldFile, (string)($config['base_url'] ?? ''), $config);
    $world  = $engine->loadOrSeedWorld(false);

    $importer = new SavImporter($pm, $world, $storageDir);
    exit($importer->run($savArg));
} catch (\Throwable $e) {
    fwrite(STDERR, "FATAL: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n");
    exit(1);
}
