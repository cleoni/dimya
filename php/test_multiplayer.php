<?php
declare(strict_types=1);

/**
 * test_multiplayer.php
 * Default / core automated test suite for DimensioneY.
 * (For the extended full test suite including world3net-specific tests, see test_multiplayer_full.php)
 *
 * Automated tests for UI hierarchy, GameEngine, UIhtml, UIjson bot API endpoint,
 * player database storage, auto-increment numeric ID, and bcrypt password authentication.
 */

require_once __DIR__ . '/autoload.php';

if (!defined('DIMX_TESTING')) {
    define('DIMX_TESTING', true);
}
\Dimx\I18n::reset();

use Dimx\UI;
use Dimx\UIhtml;
use Dimx\UIjson;
use Dimx\UIbot;
use Dimx\GameEngine;
use Dimx\PersistenceManager;
use Dimx\Player;

$sections = [
    1  => ['title' => 'Testing UI::detectClientType()...', 'keywords' => ['client', 'detect', 'json', 'format', 'headers', 'ui::detectclienttype']],
    2  => ['title' => 'Testing UI::parseInput()...', 'keywords' => ['input', 'parse', 'password', 'cmd', 'param', 'world', 'ui::parseinput']],
    3  => ['title' => 'Testing GameEngine initialization and world seeding...', 'keywords' => ['seed', 'engine', 'rooms', 'beach', 'bar', 'apple', 'gameengine', 'loadorseedworld']],
    4  => ['title' => 'Testing Player DB Table, Auto-Increment Numeric ID & Bcrypt Passwords...', 'keywords' => ['auth', 'login', 'db', 'player', 'bcrypt', 'password', 'numeric', 'id', 'dimx_players', 'in-memory']],
    5  => ['title' => 'Testing Bot Player via UIjson API...', 'keywords' => ['bot', 'uijson', 'snapshot', 'inventory', 'carrying', 'pick', 'drop', 'apple', 'save', 'exit', 'savexit']],
    6  => ['title' => 'Testing multiplayer.php entrypoint with bot JSON query...', 'keywords' => ['multiplayer', 'bot', 'json', 'entrypoint', 'login_required', 'numeric_id']],
    7  => ['title' => 'Testing multiplayer.php entrypoint with human HTML player...', 'keywords' => ['multiplayer', 'html', 'human', 'entrypoint', 'uihtml', 'score', 'stats']],
    8  => ['title' => 'Testing login prompts and form fields...', 'keywords' => ['login', 'prompt', 'fields', 'form', 'bot', 'html', 'auth']],
    9  => ['title' => 'Testing Bot Logout & Occupant Removal...', 'keywords' => ['logout', 'disconnect', 'occupants', 'bot', 'room', 'removal']],
    10 => ['title' => 'Testing world2.dxw Description Parsing...', 'keywords' => ['world2', 'dxw', 'loader', 'apostrophe', 'description', 'parsing']],
    11 => ['title' => 'Testing onStart Event & Chat PANEL Enforcement...', 'keywords' => ['onstart', 'event', 'panel', 'chat', 'commands', 'messages', 'setpanel']],
    12 => ['title' => 'Testing UIbot vs UIjson and testBots Configuration...', 'keywords' => ['uibot', 'uijson', 'testbots', 'config', 'fallback', 'evalaction']],
    13 => ['title' => 'Testing adminPasswd in config and maint.php authentication...', 'keywords' => ['admin', 'adminpasswd', 'maint', 'maintenance', 'config', 'auth', 'uihtml', 'title', 'console']],
    14 => ['title' => 'Testing Event Model Roles ($OWNER, $AGENT, $TARGET, $WORLD) & Return Values...', 'keywords' => ['event', 'roles', '$owner', '$agent', '$target', '$world', 'return', 'cancel', 'action', 'owner', 'agent', 'target']],
    15 => ['title' => 'Testing UIhtml Ctrls (#ctrls) Command Buttons & On-Screen Object Targeting...', 'keywords' => ['uihtml', 'ctrls', 'buttons', 'onscreen', 'targeting', 'switch', 'jquery', 'command_defs', 'clickobject', 'identifyobject']],
    16 => ['title' => "Testing 'open' and 'close' Commands & actOpen / actClose on 'box' in World 2...", 'keywords' => ['open', 'close', 'box', 'actopen', 'actclose', 'world2', 'cardboard', 'actionsrunner']],
    17 => ['title' => 'Testing World 2 Full Flow: Look at Closed Box, Use Switch in Bungalow, Open Box & Pick Apple...', 'keywords' => ['flow', 'box', 'switch', 'bungalow', 'open', 'pick', 'apple', 'goal', 'uibot', 'evaldescription', 'is closed', 'is open', 'containing', 'rocca', 'spiaggia']],
    18 => ['title' => 'Testing Speak Instruction Behavior & Inanimate Object Fallback...', 'keywords' => ['speak', 'surfer', 'switch', 'voice', 'system', 'sound', 'sys', 'fallback', 'inanimate', 'bungalow']],
    19 => ['title' => 'Testing UIhtml Smartphone Portrait / Vertical Layout (*, 35%, 15%)...', 'keywords' => ['portrait', 'vertical', 'smartphone', 'uihtml', 'layout', '35%', '15%']],
    20 => ['title' => 'Testing Messages Box (Msgs / #msgs), popmsg Command & Per-Player Incoming Message Queue...', 'keywords' => ['msgs', 'popmsg', 'messages', 'queue', 'trim', '10', 'dismiss', 'x', 'incoming', 'speak', 'broadcast']],
    22 => ['title' => 'Testing Character/Player Default showMode (ONSCREEN=1), UIjson vs UIbot Exposure & UIhtml Rendering...', 'keywords' => ['showmode', 'onscreen', 'offscreen', 'uijson', 'uibot', 'uihtml', 'character', 'player', 'avatar', 'people']],
    24 => ['title' => 'Testing Room Description on Link Traversal (go command) & UIhtml Rendering...', 'keywords' => ['go', 'traverse', 'link', 'description', 'room', 'uihtml', 'travel to']],
    47 => ['title' => 'Testing SmallBasic Debug Instruction & GameEngine::log() Writing to debug.log...', 'keywords' => ['debug', 'log', 'debug.log', 'gameengine', 'actionsrunner', 'system folder', 'smallbasic']],
    48 => ['title' => 'Testing Resolution Handling & Login Form Cleanliness (no screenSizeHelper, non-portrait 640x480/800x600)...', 'keywords' => ['screensize', 'landscape', 'resolution', 'portrait', 'uihtml', 'login']],
    49 => ['title' => 'Testing NewImage Function, ImagesFolder Resolution & Image Display/Assignment in SmallBasic...', 'keywords' => ['newimage', 'image', 'smallbasic', 'actionsrunner', 'display', 'imagesfolder']],
    50 => ['title' => 'Testing Item Default SHOW_OFFSCREEN (0), Zoom on Click/Look & Fader Backdrop Overlay...', 'keywords' => ['zoom', 'fader', 'showmode', 'offscreen', 'focus', 'click', 'look', 'screwdriver', 'fader_box']],
    51 => ['title' => 'Testing SmallBasic DropItems Instruction & Notification (Player, NPC, Container)...', 'keywords' => ['dropitems', 'actionsrunner', 'inventory', 'drop', 'slipped']],
    52 => ['title' => 'Testing Put / Insert Command (2-Object OO Model, Capacity, Closed Checks, Events & UIhtml Definitions)...', 'keywords' => ['put', 'insert', 'actput', 'itemput', 'container', 'capacity', 'closed', 'uihtml', 'command_defs']],
    53 => ['title' => 'Testing SmallBasic NewItem Function / Instruction & Snapshot Property Recursion Protection...', 'keywords' => ['newitem', 'htmladminsnapshot', 'snapshot', 'recursion', 'actionsrunner', 'smallbasic']],
    54 => ['title' => 'Testing SmallBasic SetLen() Function, For .. To ... Next & For Each Constructs with debug.log...', 'keywords' => ['setlen', 'for', 'to', 'next', 'foreach', 'for each', 'loop', 'fourinline', 'smallbasic']],
    55 => ['title' => 'Testing Function & Sub Logging (Calling FUNCTION/SUB with varspace) & Indentation (incIndent/decIndent)...', 'keywords' => ['calling function', 'calling', 'indent', 'incindent', 'decindent', 'indentlevel', 'varspace', 'nested']],
    56 => ['title' => 'Testing If..Else Construct Logging (IF ..., TRUE/FALSE, nested running & IF executed)...', 'keywords' => ['if', 'else', 'endif', 'executed', 'running', 'true', 'false', 'fourinline', 'onlook']],
    57 => ['title' => 'Testing Request Interaction Logging (USER, ROOM, STATUS, COMMAND, VIEW, DATE & input=...)', 'keywords' => ['user', 'room', 'status', 'command', 'view', 'date', 'interaction', 'request']],
    58 => ['title' => 'Testing SmallBasic Reset Instruction & GameEngine::resetWorld()...', 'keywords' => ['reset', 'restart', 'smallbasic', 'actionsrunner', 'gameengine', 'reseeding']],
    59 => ['title' => 'Testing SmallBasic Array String Representation [key1=val,key2=val,...] & fourinline.dxw line 204...', 'keywords' => ['array', 'formatarray', 'smallbasic', 'fourinline', 'speak', 'representation', 'actionsrunner']],
    60 => ['title' => 'Testing WORLD Directives (NAME, VERSION, AUTHOR, SITE, GUI.LOGOSRC) & Login Form Layering...', 'keywords' => ['world', 'directives', 'author', 'site', 'version', 'logosrc', 'gui.logosrc', 'login', 'layers', 'background']],
    61 => ['title' => "Testing Who's Online - The players view (multiplayer.php?view=players & format=extended)...", 'keywords' => ['view', 'players', 'view=players', 'format=extended', 'extended', 'online', 'who\'s online']],
    62 => ['title' => 'Testing Player Inactivity Timeout (30s) at Tick Event & Nickname Conflict Check at Login...', 'keywords' => ['timeout', 'inactivity', 'tick', 'kill', 'lastactive', 'lastinteraction', 'nickname', 'conflict', 'login']],
    63 => ['title' => 'Testing PeopleContainer Object Entry & Scene Refresh Dispatch with Deduplication...', 'keywords' => ['refresh', 'scene', 'refresh!scene', 'peoplecontainer', 'room', 'dedup', 'commands', 'entry', 'queue']],
    64 => ['title' => 'Testing SmallBasic Goal Instruction & Database Recording in dimx_goals...', 'keywords' => ['goal', 'smallbasic', 'dimx_goals', 'hall of fame', 'hof', 'mode', 'actionsrunner', 'surfer']],
    65 => ['title' => 'Testing Login Attempt Logging to debug.log & Stale Player Pruning Inside Main Loop at Login...', 'keywords' => ['login', 'stale', 'pruning', 'tick', 'debug.log', 'main loop', 'reconnect']],
    66 => ['title' => 'Testing UIhtml Sound & Music Support Property Storage, Snapshot Inspection & Audio Rendering...', 'keywords' => ['sound', 'music', 'audiosupport', 'musicsupport', 'uihtml', 'snapshot', 'playbackground', 'session']],
    67 => ['title' => 'Testing SmallBasic getItemsIn Function (Objects, Sets, Arrays, $WORLD, $AGENT & loc_relic_vault in world.dxw)...', 'keywords' => ['getitemsin', 'items', 'smallbasic', 'world.dxw', 'loc_relic_vault', 'inventory', 'actionsrunner']],
    68 => ['title' => 'Testing SmallBasic SetContainsKey Function (Sets, Dictionaries, Arrays, Case-Insensitivity, Objects, & loc_relic_vault in world.dxw)...', 'keywords' => ['setcontainskey', 'smallbasic', 'set', 'contains', 'talisman', 'loc_relic_vault', 'world.dxw', 'actionsrunner']],
    69 => ['title' => 'Testing SmallBasic Expression Error Handling & Custom Functions/Subs (getObjectsType, containsType in world.dxw)...', 'keywords' => ['syntax', 'error', 'function', 'sub', 'custom', 'containstype', 'getobjectstype', 'world.dxw', 'actionsrunner']],
    70 => ['title' => 'Testing Character::give() Standard DimX Events (whenPicked, onReceiveItem, onLooseItem, No whenGiven/whenReceived)...', 'keywords' => ['give', 'whenpicked', 'onreceiveitem', 'onlooseitem', 'whengiven', 'whenreceived', 'itemgive', 'character']],
    71 => ['title' => 'Testing SmallBasic String Functions (Asc, Chr, LCase, UCase, Left, Right, Mid, Replace, Format, InStr, InStrCount) & test_string_functions.dxw...', 'keywords' => ['asc', 'chr', 'lcase', 'ucase', 'left', 'right', 'mid', 'replace', 'format', 'instr', 'instrcount', 'string', 'test_string_functions.dxw']],
    72 => ['title' => 'Testing SmallBasic Math Functions (Abs, Int, Log, Rnd, Round, Sqr) & test_math_functions.dxw...', 'keywords' => ['abs', 'int', 'log', 'rnd', 'round', 'sqr', 'math', 'test_math_functions.dxw']],
    73 => ['title' => 'Testing SmallBasic Sets & Arrays Functions (Copy, NewSet, SetIndexOf, SetKey, SetKeys) & test_set_array_functions.dxw...', 'keywords' => ['copy', 'newset', 'setindexof', 'setkey', 'setkeys', 'sets', 'arrays', 'test_set_array_functions.dxw']],
    74 => ['title' => 'Testing SmallBasic Dynamic World Entities (NewCharacter, NewLink, NewRoom) & test_dynamic_entities.dxw...', 'keywords' => ['newcharacter', 'newlink', 'newroom', 'character', 'link', 'room', 'dynamic', 'test_dynamic_entities.dxw']],
    75 => ['title' => 'Testing SmallBasic World Objects & Inspection Queries & test_world_inspection.dxw...', 'keywords' => ['inspection', 'getcharactersin', 'getlinksfrom', 'getobject', 'getplayerproperties', 'getplayersin', 'getrooms', 'getroomsfrom', 'ischaracter', 'isplayer', 'isroom', 'maintype', 'test_world_inspection.dxw']],
    76 => ['title' => 'Testing SmallBasic System, Scripting & Environment Functions & SaveSetting & test_system_env.dxw...', 'keywords' => ['system', 'scripting', 'existscript', 'gettime', 'httpfetch', 'panelhtml', 'getsetting', 'savesetting', 'gameinfo', 'test_system_env.dxw']],
    77 => ['title' => 'Testing SmallBasic Kill Instruction (Items, NPCs, Players, Rooms, Default $AGENT) & test_kill.dxw...', 'keywords' => ['kill', 'die', 'removepeople', 'removeroom', 'limbo', 'test_kill.dxw']],
    78 => ['title' => 'Testing SmallBasic SetAdd & SetRemove Instructions (Sets, Arrays, World Sets, Object Properties) & test_set_array_functions.dxw...', 'keywords' => ['setadd', 'setremove', 'set', 'array', 'test_set_array_functions.dxw']],
    79 => ['title' => 'Testing SmallBasic AttachEvent Instruction (Attach, Detach, Player Restrictions, Items/NPCs) & test_attachevent.dxw...', 'keywords' => ['attachevent', 'event', 'detach', 'vampire', 'test_attachevent.dxw']],
    80 => ['title' => 'Testing SmallBasic NOT(), IsItem(), and Urlencode() Functions & test_not_isitem_urlencode.dxw...', 'keywords' => ['not', 'isitem', 'urlencode', 'test_not_isitem_urlencode.dxw']],
    81 => ['title' => 'Testing DxwLoader Include Directive (.dxl DimensioneX Libraries, Parallel Line Counting, Panels & it_underworld.dxw)...', 'keywords' => ['include', 'dxl', 'library', 'it_underworld', 'it_uwpanels', 'it_commons', 'initchoice', 'initial', 'dxwloader']],
    82 => ['title' => 'Testing UIc64 & UIvic20 CBMCOMM v1 Binary Protocol (PRG Header, Offsets, PETSCII/ASCII, Fair-Play, Truncation & Gateway)...', 'keywords' => ['uic64', 'uivic20', 'vic20', 'cbmcomm', 'cbm', 'c64', 'petscii', 'binary']],
    83 => ['title' => 'Testing Multilingual I18n Support (config language, .mo/.po loader, GameEngine, Panel/Ctrl, UIhtml & dimy.po)...', 'keywords' => ['i18n', 'lang', 'language', 'locale', 'gettext', 'mo', 'po', 'multilingual', 'translation']],
    84 => ['title' => 'Testing Player Input HTML Escaping on Receipt (say aloud, directed say, onHear, unknown cmd & script Speak parity)...', 'keywords' => ['xss', 'escape', 'html', 'say', 'chat', 'security', 'onhear']],
    85 => ['title' => 'Testing UIbot / UIjson CORS Headers & OPTIONS Preflight Handling (204 No Content, No Session Leak, Cookie-less JSON Body Flow)...', 'keywords' => ['cors', 'options', 'preflight', 'uibot', 'uijson', 'origin', 'headers', 'webview']],
    86 => ['title' => 'Testing WORLD CHARTS Attribute & view=charts (Tabbed Saved Player Rankings)...', 'keywords' => ['charts', 'world', 'view', 'ranking', 'stats', 'tabs', 'login']],
    87 => ['title' => 'Testing Native containsType() & getContainedType() Built-ins and Built-in Redefinition Error...', 'keywords' => ['containstype', 'getcontainedtype', 'builtin', 'redefinition', 'duplicate', 'recursive']],
    88 => ['title' => 'Testing Built-in profile Command & onProfile Event ($OWNER, $AGENT, $TARGET=null, Prepend Return String & Profile Settings Mockup)...', 'keywords' => ['profile', 'onprofile', 'settings', 'password', 'delete', 'panel']],
    89 => ['title' => 'Testing Mail Queue (dimx_mail_queue), MailManager Rules (Verification & 1/Day Activation Limit), Confirm & Pixel Signals...', 'keywords' => ['mail', 'smtp', 'queue', 'activation', 'confirm', 'pixel', 'verification']],
    90 => ['title' => 'Testing System Voice Broadcasts on Player Login & Disconnection (Logout, Tick Timeout, Prune)', 'keywords' => ['login', 'disconnect', 'logout', 'voice', 'broadcast', 'timeout']],
    91 => ['title' => 'Testing Password Recovery Flow (Login Link, MailManager Recovery Queue, Token Reset & Single-Use)', 'keywords' => ['recover', 'recovery', 'password', 'mail', 'token', 'login']],
    92 => ['title' => 'Testing InteractiveClient.php One-Shot PANEL Form Rendering, f# Shortcuts & key=value input()', 'keywords' => ['interactive', 'panel', 'form', 'dropdown', 'choose', 'input']],
    93 => ['title' => 'Testing PersistenceManager::savePlayer() Hardening Against json_encode Failures (Objects, NAN/INF, Invalid UTF-8)', 'keywords' => ['saveplayer', 'json', 'persistence', 'utf8', 'recursion', 'properties', 'avatar']],
];

// CLI Options parsing
$opts = getopt('s:f:lh', ['section:', 'filter:', 'list', 'help']);

if (isset($opts['h']) || isset($opts['help'])) {
    echo "DimensioneX Multiplayer, Auth & UI Test Suite\n\n";
    echo "Usage:\n";
    echo "  php test_multiplayer.php [options]\n\n";
    echo "Options:\n";
    echo "  -s, --section=<val>   Run only specified section(s).\n";
    echo "                        Examples: --section=18, --section=1,2,5, --section=15-18\n";
    echo "  -f, --filter=<str>    Run only sections matching substring or keywords.\n";
    echo "                        Examples: --filter=Speak, --filter=open, --filter=auth\n";
    echo "  -l, --list            List all available test sections and exit.\n";
    echo "  -h, --help            Show this help screen.\n";
    exit(0);
}

if (isset($opts['l']) || isset($opts['list'])) {
    echo "=== Available Test Sections ===\n";
    foreach ($sections as $num => $sec) {
        $cleanTitle = trim($sec['title'], " .\n");
        printf("  %2d. %s\n", $num, $cleanTitle);
    }
    echo "\nRun a section with: php test_multiplayer.php --section=<number>\n";
    echo "Or filter with:     php test_multiplayer.php --filter=<keyword>\n";
    exit(0);
}

$rawSection = $opts['section'] ?? $opts['s'] ?? null;
$rawFilter  = $opts['filter'] ?? $opts['f'] ?? null;

$selectedSections = null;
if ($rawSection !== null) {
    $selectedSections = [];
    foreach (explode(',', (string)$rawSection) as $part) {
        $part = trim($part);
        if (str_contains($part, '-')) {
            [$start, $end] = explode('-', $part, 2);
            for ($i = (int)$start; $i <= (int)$end; $i++) {
                $selectedSections[] = $i;
            }
        } elseif (is_numeric($part)) {
            $selectedSections[] = (int)$part;
        }
    }
}

$executedSections = [];
function shouldRun(int $num): bool {
    global $sections, $selectedSections, $rawFilter, $executedSections;
    if ($selectedSections !== null && !in_array($num, $selectedSections, true)) {
        return false;
    }
    if ($rawFilter !== null && $rawFilter !== '') {
        $needle = strtolower((string)$rawFilter);
        $sec = $sections[$num] ?? null;
        if (!$sec) return false;
        $matched = false;
        if (str_contains(strtolower($sec['title']), $needle)) {
            $matched = true;
        } else {
            foreach ($sec['keywords'] as $kw) {
                if (str_contains(strtolower($kw), $needle)) {
                    $matched = true;
                    break;
                }
            }
        }
        if (!$matched) return false;
    }
    $executedSections[] = $num;
    return true;
}

// Check if any section matches
$anyWillRun = false;
foreach (array_keys($sections) as $num) {
    if ($selectedSections !== null && !in_array($num, $selectedSections, true)) continue;
    if ($rawFilter !== null && $rawFilter !== '') {
        $needle = strtolower((string)$rawFilter);
        $sec = $sections[$num];
        if (!str_contains(strtolower($sec['title']), $needle)) {
            $kwMatch = false;
            foreach ($sec['keywords'] as $kw) {
                if (str_contains(strtolower($kw), $needle)) { $kwMatch = true; break; }
            }
            if (!$kwMatch) continue;
        }
    }
    $anyWillRun = true;
    break;
}
if (!$anyWillRun) {
    echo "No test sections matched criteria: " . ($rawSection ? "--section={$rawSection} " : "") . ($rawFilter ? "--filter={$rawFilter}" : "") . "\n";
    echo "Use --list to view all available sections.\n";
    exit(0);
}

echo "=== Running DimensioneX Multiplayer, Auth & UI Tests ===\n";
if ($selectedSections !== null) {
    echo "  [Filtered by Section(s): " . implode(', ', $selectedSections) . "]\n";
}
if ($rawFilter !== null && $rawFilter !== '') {
    echo "  [Filtered by Keyword: '{$rawFilter}']\n";
}
echo "\n";

$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $title): void
{
    global $passCount, $failCount;
    if ($condition) {
        echo "  [PASS] {$title}\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$title}\n";
        $failCount++;
    }
}

function runMultiplayer(array $get = [], array $post = [], array $server = [], array $session = []): string
{
    if (!isset($server['DIMX_WORLD_FILE'])) {
        $server['DIMX_WORLD_FILE'] = __DIR__ . '/../docs/dxw-examples/world2.dxw';
    }
    if (!isset($server['DIMX_WORLD_ID'])) {
        $server['DIMX_WORLD_ID'] = 'test_unit_w2';
    }
    $runner = sys_get_temp_dir() . '/dimx_run_' . uniqid() . '.php';
    $sessionCode = '';
    if (!empty($session)) {
        $sessionCode = "@session_start();\n"
            . "\$_SESSION = " . var_export($session, true) . ";\n";
    }
    $code = "<?php\n"
        . $sessionCode
        . '$_GET = ' . var_export($get, true) . ";\n"
        . '$_POST = ' . var_export($post, true) . ";\n";
    foreach ($server as $k => $v) {
        $code .= '$_SERVER[' . var_export($k, true) . '] = ' . var_export($v, true) . ";\n";
    }
    $code .= "require " . var_export(__DIR__ . '/multiplayer.php', true) . ";\n";
    file_put_contents($runner, $code);

    $cmd = 'C:\\xampp\\php\\php.exe ' . escapeshellarg($runner);
    $output = (string)shell_exec($cmd);
    @unlink($runner);
    return $output;
}

function runChat(array $get = [], array $post = [], array $server = []): string
{
    if (!isset($get['view'])) {
        $get['view'] = 'msgs';
    }
    if (!isset($get['username']) && isset($get['player'])) {
        $get['username'] = $get['player'];
    }
    if (!isset($server['DIMX_WORLD_ID']) && isset($get['world_id'])) {
        $server['DIMX_WORLD_ID'] = (string)$get['world_id'];
    }
    return runMultiplayer($get, $post, $server);
}

// Common test fixtures available to all sections
$config      = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
$dbConfig    = $config['db'] ?? [];
$baseUrl     = $config['base_url'] ?? '';
$pm          = new PersistenceManager($dbConfig, __DIR__ . '/data');
$unitWorldId = 'test_unit_' . uniqid();
$engine      = new GameEngine($pm, $unitWorldId, null, $baseUrl);
$world       = $engine->loadOrSeedWorld();
$dxwFile     = dirname(__DIR__) . '/docs/dxw-examples/world2.dxw';
$world2Path  = $dxwFile;
$loader      = new Dimx\DxwLoader('http://localhost');
$world2      = $loader->load($world2Path);
$w2          = $world2;
$testWorldId = 'test_w2_' . rand(1000, 9999);
$engineW2    = new Dimx\GameEngine($pm, $testWorldId, $world2Path);
$seededWorld = $engineW2->loadOrSeedWorld();
$uiJson      = new UIjson();
$uiBot       = new UIbot();

// -------------------------------------------------------------
// Test 1: Client Detection
// -------------------------------------------------------------
if (shouldRun(1)) {
    echo "1. Testing UI::detectClientType()...\n";

    $_GET = ['format' => 'json'];
    assertTest(UI::detectClientType() === 'json', "Detects ?format=json as 'json'");

    $_GET = ['ui' => 'json'];
    assertTest(UI::detectClientType() === 'json', "Detects ?ui=json as 'json'");

    $_GET = ['bot' => '1'];
    assertTest(UI::detectClientType() === 'json', "Detects ?bot=1 as 'json'");

    $_GET = ['api' => '1'];
    assertTest(UI::detectClientType() === 'json', "Detects ?api=1 as 'json'");

    $_GET = [];
    $_SERVER['CONTENT_TYPE'] = 'application/json';
    assertTest(UI::detectClientType() === 'json', "Detects Content-Type: application/json as 'json'");

    unset($_SERVER['CONTENT_TYPE']);
    $_SERVER['HTTP_ACCEPT'] = 'text/html,application/xhtml+xml';
    assertTest(UI::detectClientType() === 'html', "Detects browser Accept header as 'html'");
}

// -------------------------------------------------------------
// Test 2: Input Parsing (Single World enforcement & Password)
// -------------------------------------------------------------
if (shouldRun(2)) {
    echo "\n2. Testing UI::parseInput()...\n";
    $_GET = ['cmd' => 'go', 'dir' => 'N', 'player' => 'Explorer1', 'password' => 'secret123', 'world' => 'arbitrary_world'];
    $input = UI::parseInput();
    assertTest($input['username'] === 'Explorer1', "Parsed username 'Explorer1'");
    assertTest($input['password'] === 'secret123', "Parsed password 'secret123'");
    assertTest($input['cmd'] === 'go', "Parsed cmd 'go'");
    assertTest($input['param'] === 'N', "Parsed param 'N' from 'dir'");
    assertTest($input['arg0'] === 'N', "Parsed arg0 'N' from 'dir'");
    assertTest(!isset($input['world']) && !isset($input['world_file']), "World switching parameters are ignored (single world)");

    // Test arg0 and arg1 resolution & single parameter normalization
    $_GET = ['cmd' => 'click', 'arg0' => 'key1'];
    $inClick = UI::parseInput();
    assertTest($inClick['arg0'] === 'key1' && $inClick['arg1'] === '', "Single arg0 parameter is filled and arg1 is empty");

    // Legacy target single parameter shifted to arg0
    $_GET = ['cmd' => 'click', 'target' => 'door1'];
    $inLegacyTarget = UI::parseInput();
    assertTest($inLegacyTarget['arg0'] === 'door1' && $inLegacyTarget['arg1'] === '', "Single legacy target parameter shifted into arg0");

    // Two parameters passed (e.g. usewith key1 on door1)
    $_GET = ['cmd' => 'usewith', 'arg0' => 'key1', 'arg1' => 'door1'];
    $inTwoArgs = UI::parseInput();
    assertTest($inTwoArgs['arg0'] === 'key1' && $inTwoArgs['arg1'] === 'door1', "Two arguments populate arg0 and arg1");

    // txtBox quick speech sets cmd='say', arg0=text, arg1='*'
    $_GET = [];
    $_POST = ['txtBox' => 'Hello adventurer'];
    $inSpeech = UI::parseInput();
    assertTest($inSpeech['cmd'] === 'say' && $inSpeech['arg0'] === 'Hello adventurer' && $inSpeech['arg1'] === '*', "txtBox quick speech populates cmd=say, arg0=speech and arg1=*");
    $_POST = [];
}

// -------------------------------------------------------------
// Test 3: GameEngine Setup & Core Processing
// -------------------------------------------------------------
if (shouldRun(3)) {
    echo "\n3. Testing GameEngine initialization and world seeding...\n";
    $config   = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
    $dbConfig = $config['db'] ?? [];
    $baseUrl  = $config['base_url'] ?? '';
    $pm       = new PersistenceManager($dbConfig, __DIR__ . '/data');

    $unitWorldId = 'test_unit_' . uniqid();
    $engine = new GameEngine($pm, $unitWorldId, null, $baseUrl);

    $world = $engine->loadOrSeedWorld();
    assertTest($world !== null, "Engine seeded world successfully");
    assertTest(isset($world->rooms['beach']), "Seeded world contains 'beach' room");
    assertTest(isset($world->rooms['bar']), "Seeded world contains 'bar' room");
    assertTest(isset($world->items['apple']), "Seeded world contains 'apple' item");
}

// -------------------------------------------------------------
// Test 4: Database Player Accounts & Password Encryption
// -------------------------------------------------------------
if (shouldRun(4)) {
    echo "\n4. Testing Player DB Table, Auto-Increment Numeric ID & Bcrypt Passwords...\n";
$testUser = 'AuthTester_' . rand(1000, 9999);
$testPass = 'p@ssw0rdSecure!';

// Step 4a: Account creation
$auth1 = $pm->authenticateOrCreatePlayer($unitWorldId, $testUser, $testPass, true);
assertTest($auth1['success'] === true, "New player account successfully registered");
assertTest(($auth1['created'] ?? false) === true, "Flags account as newly created");
assertTest(!empty($auth1['numeric_id']) && is_numeric($auth1['numeric_id']), "Account assigned numeric ID: " . ($auth1['numeric_id'] ?? 0));
assertTest(($auth1['is_bot'] ?? false) === true, "Bot player flag stored as true");

// Step 4b: Verify password in DB is encrypted (one-way bcrypt hash, not plaintext)
$pdo = $pm->getPdo();
if ($pdo !== null) {
    $stmt = $pdo->prepare("SELECT id, name, password, is_bot FROM dimx_players WHERE world_id = :wid AND LOWER(name) = :pname");
    $stmt->execute([':wid' => $unitWorldId, ':pname' => strtolower($testUser)]);
    $dbRow = $stmt->fetch();
    assertTest($dbRow !== false, "Player record exists in dimx_players table");
    assertTest($dbRow['name'] === $testUser, "Nickname is clearly readable: " . $dbRow['name']);
    assertTest($dbRow['password'] !== $testPass, "Password is NOT stored in plaintext");
    assertTest(str_starts_with($dbRow['password'], '$2y$') || strlen($dbRow['password']) >= 60, "Password encoded with bcrypt hash: " . substr($dbRow['password'], 0, 10) . '...');
    assertTest((int)$dbRow['id'] === (int)$auth1['numeric_id'], "Database numeric ID matches returned ID: " . $dbRow['id']);
}

// Step 4c: Existing account login with correct password
$auth2 = $pm->authenticateOrCreatePlayer($unitWorldId, $testUser, $testPass, true);
assertTest($auth2['success'] === true, "Existing account authenticated with correct password");
assertTest(($auth2['created'] ?? false) === false, "Existing account recognized (created = false)");
assertTest((int)$auth2['numeric_id'] === (int)$auth1['numeric_id'], "Numeric ID consistent across logins");

// Step 4d: Existing account login with wrong password
$auth3 = $pm->authenticateOrCreatePlayer($unitWorldId, $testUser, 'wrong_password_here', true);
assertTest($auth3['success'] === false, "Login rejected with incorrect password");
assertTest(($auth3['code'] ?? '') === 'invalid_password', "Error code is 'invalid_password'");

// Step 4e: Verify in-memory player ID changes every time the user logs in
echo "\n  Testing that in-memory player ID changes on every login...\n";
$uiJsonTemp = new UIjson();
$resLogin1  = $engine->processCommand($testUser, 'login', '', '', $uiJsonTemp, (int)$auth1['numeric_id'], true, true);
$engineId1  = $resLogin1['player']->id;
assertTest(!empty($engineId1), "Player assigned in-memory ID on login 1: {$engineId1}");
assertTest($engineId1 !== (string)$auth1['numeric_id'], "In-memory ID ({$engineId1}) is NOT the database numeric ID (" . $auth1['numeric_id'] . ")");
assertTest($engineId1 !== $testUser, "In-memory ID ({$engineId1}) is NOT the player nickname ({$testUser})");
assertTest((int)$resLogin1['player']->numericId === (int)$auth1['numeric_id'], "Player numericId matches database ID: " . $auth1['numeric_id']);

// Simulate player logging out
$engine->processCommand($testUser, 'logout', '', '', $uiJsonTemp, (int)$auth1['numeric_id'], true, false, $engineId1);
assertTest($world->getPlayer($engineId1) === null, "Player {$engineId1} cleanly removed from world memory on logout");

// Second login for the SAME user account
$resLogin2 = $engine->processCommand($testUser, 'login', '', '', $uiJsonTemp, (int)$auth1['numeric_id'], true, true);
$engineId2 = $resLogin2['player']->id;
assertTest(!empty($engineId2), "Player assigned in-memory ID on login 2: {$engineId2}");
assertTest($engineId1 !== $engineId2, "In-memory ID CHANGED on second login ({$engineId1} != {$engineId2})");
assertTest((int)$resLogin2['player']->numericId === (int)$auth1['numeric_id'], "Database numeric ID remains unchanged (" . $auth1['numeric_id'] . ")");
assertTest($resLogin2['player']->name === $testUser, "Player nickname remains unchanged ({$testUser})");

// Verify immutable created_at on dimx_players (DB + file fallback)
if ($pdo) {
    $colCheck = $pdo->query("SHOW COLUMNS FROM dimx_players LIKE 'created_at'")->fetch();
    assertTest($colCheck !== false, "dimx_players table has created_at column");

    $tsRow = $pdo->prepare("SELECT created_at, updated_at FROM dimx_players WHERE id = :id");
    $tsRow->execute([':id' => $auth1['numeric_id']]);
    $beforeTs = $tsRow->fetch();
    assertTest(!empty($beforeTs['created_at']), "Newly created DB account has non-empty created_at: " . ($beforeTs['created_at'] ?? ''));

    // Pin created_at to a past timestamp, then savePlayer() and verify created_at is NOT modified
    $pinnedCreated = '2024-01-15 10:20:30';
    $pdo->prepare("UPDATE dimx_players SET created_at = :c, updated_at = updated_at WHERE id = :id")
        ->execute([':c' => $pinnedCreated, ':id' => $auth1['numeric_id']]);
    $resLogin2['player']->score = 42;
    $pm->savePlayer($resLogin2['player']);

    $tsRow->execute([':id' => $auth1['numeric_id']]);
    $afterTs = $tsRow->fetch();
    assertTest(
        ($afterTs['created_at'] ?? '') === $pinnedCreated,
        "dimx_players.created_at remains immutable across savePlayer() ({$pinnedCreated})"
    );
}

// File-fallback created_at preservation and backfill from updated_at
$tmpCreatedDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimy_created_at_' . uniqid();
@mkdir($tmpCreatedDir, 0777, true);
try {
    $pmFile = new PersistenceManager([], $tmpCreatedDir);
    $fileUser = 'FileCreatedUser';
    $pmFile->authenticateOrCreatePlayer('w_created', $fileUser, 'pass123');
    $pFilePath = $tmpCreatedDir . "/player_w_created_{$fileUser}.json";
    $pData1 = json_decode((string)file_get_contents($pFilePath), true);
    $origFileCreated = '2023-06-01 08:00:00';
    $pData1['created_at'] = $origFileCreated;
    file_put_contents($pFilePath, json_encode($pData1, JSON_PRETTY_PRINT));

    $wFile = new \Dimx\World('w_created', 'FileTest');
    $pFileObj = new \Dimx\Player($wFile, $fileUser, 'p_f1');
    $pFileObj->numericId = $pData1['numeric_id'];
    $pmFile->savePlayer($pFileObj);
    $pData2 = json_decode((string)file_get_contents($pFilePath), true);
    assertTest(
        ($pData2['created_at'] ?? '') === $origFileCreated,
        "File fallback savePlayer() preserves original created_at ({$origFileCreated})"
    );

    // Backfill legacy JSON file lacking created_at from updated_at
    $legacyUpdated = '2022-11-11 11:11:11';
    unset($pData2['created_at']);
    $pData2['updated_at'] = $legacyUpdated;
    file_put_contents($pFilePath, json_encode($pData2, JSON_PRETTY_PRINT));
    $pmFile->savePlayer($pFileObj);
    $pData3 = json_decode((string)file_get_contents($pFilePath), true);
    assertTest(
        ($pData3['created_at'] ?? '') === $legacyUpdated,
        "File fallback savePlayer() backfills missing created_at from previous updated_at ({$legacyUpdated})"
    );
} finally {
    foreach (glob($tmpCreatedDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpCreatedDir);
}
}

// -------------------------------------------------------------
// Test 5: Bot Player Command Dispatch via UIjson API
// -------------------------------------------------------------
if (shouldRun(5)) {
    echo "\n5. Testing Bot Player via UIjson API...\n";
$uiJson = new UIjson();
$botName = 'BotAction_' . rand(100, 999);
$botAuth = $pm->authenticateOrCreatePlayer($unitWorldId, $botName, 'botPass123', true);

// Step 5a: Login & initial look
$result1 = $engine->processCommand($botName, 'look', '', '', $uiJson, (int)$botAuth['numeric_id'], true, true);
$player = $result1['player'];
assertTest($player instanceof Player, "Bot player created as Player instance");
assertTest($player->getUI() === $uiJson, "Player has UI property set to UIjson instance");
assertTest($player->numericId === (int)$botAuth['numeric_id'], "Player instance has numericId populated");
assertTest($player->isBot === true, "Player instance has isBot flagged as true");
assertTest($player->getRoom()->id === 'beach', "Bot player starts in 'beach' room");

// Verify room snapshot structure
$snapshot = $uiJson->buildRoomSnapshot($player->getRoom(), $player);
assertTest($snapshot['id'] === 'beach', "Room snapshot ID is 'beach'");
assertTest(!empty($snapshot['description']), "Room snapshot contains description");
assertTest(count($snapshot['items']) === 1 && $snapshot['items'][0]['id'] === 'apple', "Room snapshot contains 'apple' item");
assertTest(count($snapshot['exits']) === 1 && $snapshot['exits'][0]['direction'] === 'E', "Room snapshot contains 'E' exit");

// Step 5b: Bot picks up apple
$result2 = $engine->processCommand($botName, 'pick', '', 'apple', $uiJson);
assertTest(isset($result2['player']->contents['apple']), "Bot player now has 'apple' in inventory");
assertTest(!isset($result2['room']->contents['apple']), "'apple' removed from beach room contents");

$playerStatus = $uiJson->buildPlayerStatus($result2['player']);
assertTest($playerStatus['carrying_count'] === 1, "Player status carrying_count is 1");
assertTest($playerStatus['inventory'][0]['id'] === 'apple', "Player status inventory lists 'apple'");
assertTest($playerStatus['numeric_id'] === (int)$botAuth['numeric_id'], "Player status contains numeric_id");
assertTest($playerStatus['is_bot'] === true, "Player status contains is_bot: true");

// Step 5c: Bot travels East to Tiki Bar
$result3 = $engine->processCommand($botName, 'go', 'E', '', $uiJson);
assertTest($result3['player']->getRoom()->id === 'bar', "Bot travelled East and is now in 'bar'");

// Step 5d: Bot drops apple in Tiki Bar
$result4 = $engine->processCommand($botName, 'drop', '', 'apple', $uiJson);
assertTest(!isset($result4['player']->contents['apple']), "Bot dropped 'apple', no longer in inventory");
assertTest(isset($result4['room']->contents['apple']), "'apple' is now inside 'bar' room contents");

// Step 5e: Bot talks
$result5 = $engine->processCommand($botName, 'say', 'Greetings from AI bot!', '', $uiJson);
assertTest(in_array("- Greetings from AI bot!", $result5['messages'], true) || in_array("<b>{$botName}</b> says: Greetings from AI bot!", $result5['messages'], true), "Bot speech captured in messages");

// Step 5f: 'save' command saves player profile without exiting
$resultSave = $engine->processCommand($botName, 'save', '', '', $uiJson);
assertTest(in_array("Game saved!", $resultSave['messages'], true), "Save command returns 'Game saved!' confirmation");
assertTest(($resultSave['logged_out'] ?? false) === false, "Save command does NOT logout player");

// Verify console lines and chat msgs are excluded from profile restore
$verifyRestoredPlayer = new \Dimx\Player($world, $botName, 'p_verify_restore_' . bin2hex(random_bytes(4)));
$engine->pm->loadPlayerProfile($world, $verifyRestoredPlayer);
assertTest(count($verifyRestoredPlayer->clientConsole) === 0, "Restored player has empty console buffer (ephemeral console excluded from save/restore)");
assertTest(count($verifyRestoredPlayer->messagesQueue) === 0, "Restored player has empty chat messages queue (ephemeral msgs excluded from save/restore)");
assertTest($verifyRestoredPlayer->getRoom()?->id === 'bar', "Restored player location correctly restored from save");

// Verify hidden items force hidden=false when moved or restored into inventory
$hiddenCoin = new \Dimx\Item($world, 'monete', 'coins_test', 'Hidden coins', 'money.gif', 'hidden,pickable,Monete=5,volume=0,type=money', 5, 0, 'beach');
$world->addItem($hiddenCoin);
$world->getRoom('beach')?->addObject($hiddenCoin);
assertTest($hiddenCoin->isHidden() === true, "Hidden item is hidden while in room");
$hiddenCoin->restoreTo($verifyRestoredPlayer, $world);
assertTest($hiddenCoin->container === $verifyRestoredPlayer, "Hidden item moved into player inventory");
assertTest($hiddenCoin->isHidden() === false && $hiddenCoin->hidden === false && $hiddenCoin->getProperty('hidden') === false, "Item hidden property forced to false when moved into player inventory");
$verifyRestoredPlayer->removeObject($hiddenCoin);
unset($world->items['coins_test'], $world->contents['coins_test']);

// Verify Item::restoreTo() respects container onLooseItem cancellation (e.g. shop items with seller != '')
$shopBomb = new \Dimx\Item($world, 'bomba', 'shop_bomb_test', 'Shop bomb', 'bomb.gif', 'pickable,type=bomb,seller=auron', 5, 1, 'beach');
$world->addItem($shopBomb);
$world->getRoom('beach')?->addObject($shopBomb);
$looseEv = new \Dimx\Event('beach.onLooseItem', 'EVENT');
$looseEv->actions = "If \$TARGET.seller <> \"\"\nReturn false\nEnd_If";
$world->registerEvent($looseEv);
$restoreShopOk = $shopBomb->restoreTo($verifyRestoredPlayer, $world);
assertTest($restoreShopOk === false, "Item::restoreTo() returns false when container onLooseItem cancels removal");
assertTest($shopBomb->container === $world->getRoom('beach'), "Shop item remains in room when onLooseItem cancels restoreTo");
unset($world->events['beach.onLooseItem'], $world->items['shop_bomb_test'], $world->contents['shop_bomb_test']);

// Verify restoreinfo is consumed & persisted on login so reconstructed items (e.g. money) cannot be duplicated across logins without saving
$dupCoins = new \Dimx\Item($world, '2 monete', 'dup_coins_test', 'Coins', 'money.gif', 'pickable,Monete=2,volume=0,type=money', 5, 0, '');
$world->addItem($dupCoins);
$verifyRestoredPlayer->addObject($dupCoins);
$saveInfoEv = new \Dimx\Event('saveInfo', 'FUNCTION', function ($owner, $agent, $target, $input) {
    return ($owner instanceof \Dimx\Item && $owner->type === 'money') ? (string)$owner->getProperty('Monete') : null;
});
$world->registerEvent($saveInfoEv);
$engine->pm->savePlayer($verifyRestoredPlayer);

// Simulate original money item destroyed (e.g. given to banker)
$dupCoins->die();
unset($world->items['dup_coins_test'], $world->contents['dup_coins_test']);

$restoreCalls = [];
$restoreEv = new \Dimx\Event('restore', 'SUB', function ($owner, $agent, $target, $input) use (&$restoreCalls, $world) {
    $rType = $input['type'] ?? '';
    $rInfo = $input['restoreinfo'] ?? null;
    $rPlayer = $input['player'] ?? null;
    $restoreCalls[] = ['type' => $rType, 'restoreinfo' => $rInfo];
    if ($rType === 'money' && (int)$rInfo > 0 && $rPlayer instanceof \Dimx\Player) {
        $minted = new \Dimx\Item($world, $rInfo . ' monete', 'minted_' . count($restoreCalls), 'Coins', 'money.gif', 'pickable,Monete=' . (int)$rInfo . ',volume=0,type=money', 5, 0, '');
        $world->addItem($minted);
        $rPlayer->addObject($minted);
        return true;
    }
    return false;
});
$world->registerEvent($restoreEv);

// Login #1: restore reconstructs the 2 coins and clears restoreinfo in persistence
$relogin1 = new \Dimx\Player($world, $botName, 'p_relogin1_' . bin2hex(random_bytes(4)));
$engine->pm->loadPlayerProfile($world, $relogin1);
assertTest(count($restoreCalls) === 1 && $restoreCalls[0]['restoreinfo'] === '2', "First login invokes restore with saved restoreinfo='2'");
assertTest(isset($relogin1->contents['minted_1']), "First login reconstructs money item via restore script");

// Player deposits/destroys the reconstructed money and logs out WITHOUT saving
$relogin1->contents['minted_1']->die();
unset($world->items['minted_1'], $world->contents['minted_1']);

// Login #2: restoreinfo must now be null, so no duplicate money is minted
$relogin2 = new \Dimx\Player($world, $botName, 'p_relogin2_' . bin2hex(random_bytes(4)));
$engine->pm->loadPlayerProfile($world, $relogin2);
assertTest(count($restoreCalls) === 2 && $restoreCalls[1]['restoreinfo'] === null, "Second login without save receives restoreinfo=null (already consumed on first login)");
assertTest(!isset($relogin2->contents['minted_2']), "Second login does NOT duplicate money from consumed restoreinfo");

// Verify disableAutoRestore prevents scavenging same-type items from rooms when restore returns false
$roomCoins = new \Dimx\Item($world, 'monete', 'room_coins_test', 'Treasure coins', 'money.gif', 'hidden,pickable,Monete=7,volume=0,type=money', 5, 0, 'beach');
$world->addItem($roomCoins);
$world->getRoom('beach')?->addObject($roomCoins);
$world->disableAutoRestore = true;
$reloginNoAuto = new \Dimx\Player($world, $botName, 'p_noauto_' . bin2hex(random_bytes(4)));
$engine->pm->loadPlayerProfile($world, $reloginNoAuto);
assertTest($roomCoins->container === $world->getRoom('beach'), "disableAutoRestore=true leaves same-type room item untouched when restore returns false");
assertTest(!isset($reloginNoAuto->contents['room_coins_test']), "disableAutoRestore=true does NOT auto-restore same-type item into inventory");

// Verify AutoRestore does not trigger a failing/respawning item twice when type has no subtype dot
$world->disableAutoRestore = false;
$pickCount = 0;
$world->registerEvent(new \Dimx\Event('room_coins_test.whenPicked', 'EVENT', function ($owner, $agent, $target, $input) use (&$pickCount, $world) {
    $pickCount++;
    $owner->move($world->getRoom('beach'));
    return false;
}));
$reloginOnce = new \Dimx\Player($world, $botName, 'p_once_' . bin2hex(random_bytes(4)));
$engine->pm->loadPlayerProfile($world, $reloginOnce);
assertTest($pickCount === 1, "AutoRestore attempts same-type item without subtype dot only once (not duplicated by Pass 2)");
unset($world->events['room_coins_test.whenPicked'], $world->items['room_coins_test'], $world->contents['room_coins_test']);
unset($world->events['saveInfo'], $world->events['restore']);

// Step 5g: 'logout' command logs out player
$resultLogout = $engine->processCommand($botName, 'logout', '', '', $uiJson);
assertTest(($resultLogout['logged_out'] ?? false) === true, "Logout command sets logged_out = true");
assertTest($world->getPlayer($resultLogout['player']->id) === null, "Player cleanly removed on logout");

// Step 5h: 'savexit' command is removed completely
$resultSavexit = $engine->processCommand($botName, 'savexit', '', '', $uiJson);
assertTest(($resultSavexit['logged_out'] ?? false) === false, "Legacy 'savexit' does NOT trigger logout");
assertTest(in_array("Unknown command: savexit", $resultSavexit['messages'], true), "Legacy 'savexit' is treated as unknown command");

// Step 5i: Panel buttons verify 'save' & 'logout' replace 'savexit'
$defaultPanel = Dimx\Panel::createDefaultPanel();
assertTest($defaultPanel->getButton('save') !== null, "Default panel includes 'save' button");
assertTest($defaultPanel->getButton('logout') !== null, "Default panel includes 'logout' button");
assertTest($defaultPanel->getButton('logout')?->caption === 'Disconnect', "Default panel 'logout' button caption is 'Disconnect'");
assertTest($defaultPanel->getButton('savexit') === null, "Default panel does NOT include legacy 'savexit' button");

$pm->resetWorld($unitWorldId);
}

// -------------------------------------------------------------
// Test 6: Simulating multiplayer.php entrypoint for Bot (JSON)
// -------------------------------------------------------------
if (shouldRun(6)) {
    echo "\n6. Testing multiplayer.php entrypoint with bot JSON query...\n";

// 6a: Bot without password should receive 401 login_required
$jsonOutputNoPass = runMultiplayer([
    'format'   => 'json',
    'username' => 'DirectApiBot',
    'cmd'      => 'look',
]);
$decodedNoPass = json_decode($jsonOutputNoPass, true);
assertTest(($decodedNoPass['status'] ?? '') === 'login_required', "Bot without password gets 'login_required'");
assertTest(str_contains($decodedNoPass['error'] ?? '', 'Password is required'), "Bot error indicates password is required");

// 6b: Test Bot (BotAlpha) with username and password should authenticate and return game snapshot via UIjson
$jsonOutput = runMultiplayer([
    'format'   => 'json',
    'username' => 'BotAlpha',
    'password' => 'test123',
    'cmd'      => 'look',
]);
$decoded = json_decode($jsonOutput, true);

assertTest(is_array($decoded), "multiplayer.php returned valid JSON");
assertTest(($decoded['success'] ?? false) === true, "JSON response indicates success: true");
assertTest(isset($decoded['room']['id']), "JSON response includes room snapshot");
assertTest(isset($decoded['player']['name']) && $decoded['player']['name'] === 'BotAlpha', "JSON response includes player name 'BotAlpha'");
assertTest(isset($decoded['player']['numeric_id']) && is_numeric($decoded['player']['numeric_id']), "JSON response includes numeric_id: " . ($decoded['player']['numeric_id'] ?? 0));
assertTest(($decoded['player']['is_bot'] ?? false) === true, "JSON response player has is_bot = true");

// 6c: Bot with wrong password on existing account
$jsonOutputWrongPass = runMultiplayer([
    'format'   => 'json',
    'username' => 'BotAlpha',
    'password' => 'wrongSecret!',
    'cmd'      => 'look',
]);
$decodedWrongPass = json_decode($jsonOutputWrongPass, true);
assertTest(($decodedWrongPass['status'] ?? '') === 'login_required', "Bot with incorrect password gets 'login_required'");
assertTest(str_contains($decodedWrongPass['error'] ?? '', 'Incorrect password'), "Bot error message indicates incorrect password");

// 6d: Bot logs in a second time in a new session: verify in-memory ID changes while numeric ID remains constant
$firstSessionEngineId = $decoded['player']['id'] ?? '';
$firstNumericId       = $decoded['player']['numeric_id'] ?? 0;

$jsonOutput2 = runMultiplayer([
    'format'   => 'json',
    'username' => 'BotAlpha',
    'password' => 'test123',
    'cmd'      => 'look',
]);
$decoded2 = json_decode($jsonOutput2, true);
$secondSessionEngineId = $decoded2['player']['id'] ?? '';
$secondNumericId       = $decoded2['player']['numeric_id'] ?? 0;

assertTest(!empty($firstSessionEngineId) && !empty($secondSessionEngineId), "Both bot logins returned in-memory player IDs");
assertTest($firstSessionEngineId !== $secondSessionEngineId, "In-memory player ID changed between logins ({$firstSessionEngineId} != {$secondSessionEngineId})");
assertTest((int)$firstNumericId === (int)$secondNumericId, "Database numeric ID stayed constant ({$firstNumericId})");
assertTest($firstSessionEngineId !== (string)$firstNumericId, "In-memory ID is NOT the database numeric ID");
}

// -------------------------------------------------------------
// Test 7: Simulating multiplayer.php entrypoint for Human (HTML)
// -------------------------------------------------------------
if (shouldRun(7)) {
    echo "\n7. Testing multiplayer.php entrypoint with human HTML player...\n";
$heroUser = 'HumanHero_' . bin2hex(random_bytes(3));
$htmlOutput = runMultiplayer([
    'username' => $heroUser,
    'password' => 'heroPass789',
    'cmd'      => 'look',
    'reset'    => '1',
], [], ['HTTP_ACCEPT' => 'text/html']);

assertTest(str_contains($htmlOutput, '<!DOCTYPE html>'), "multiplayer.php returned HTML doctype");
assertTest(str_contains($htmlOutput, $heroUser), "HTML output includes player name '{$heroUser}'");
assertTest(str_contains($htmlOutput, "👤 <b>{$heroUser}</b>"), "Header displays human-readable player name '{$heroUser}'");
assertTest(!str_contains($htmlOutput, '(Score:'), "Header does NOT display Score next to player name");
assertTest(!str_contains($htmlOutput, '💾'), "Header does NOT display storage diskette icon / method");
assertTest(!str_contains($htmlOutput, 'Carrying:'), "STATS box does NOT display Carrying 0/5");
assertTest(!preg_match('/👤\s*<b>p_\d+_[a-f0-9]+<\/b>/', $htmlOutput), "Header does NOT display internal engine player ID");
assertTest(str_contains($htmlOutput, 'The classic beach with white sand') || str_contains($htmlOutput, 'Sunny Beach') || str_contains($htmlOutput, 'beach'), "Action console displays initial room description");
assertTest(!preg_match('/\[p_\d+_[a-f0-9]+\]/', $htmlOutput), "HTML output does NOT expose internal player IDs in visible brackets");
assertTest(str_contains($htmlOutput, 'id="consoleBox"'), "HTML output includes consoleBox element");
assertTest(str_contains($htmlOutput, 'id="chatBox"'), "HTML output includes chatBox element");
assertTest(str_contains($htmlOutput, 'name="arg0"') && str_contains($htmlOutput, 'id="arg0Input"'), "UIhtml form includes arg0 input");
assertTest(str_contains($htmlOutput, 'name="arg1"') && str_contains($htmlOutput, 'id="arg1Input"'), "UIhtml form includes arg1 input");
assertTest(!str_contains($htmlOutput, 'id="paramInput"') && !str_contains($htmlOutput, 'id="targetInput"'), "UIhtml form does NOT include legacy paramInput or targetInput");
assertTest(!preg_match('/#navpad\s+td\s*\{[^}]*background-color/i', $htmlOutput), "#navpad td in <head> <style> does NOT contain background-color");
assertTest(preg_match('/<table[^>]+id="navpad"[^>]+style="[^"]*background-color:\s*[^;"]+/i', $htmlOutput) === 1, "#navpad <table> tag has inline style with background-color");
}

// -------------------------------------------------------------
// Test 8: Testing login prompt for Bot (JSON) and Human (HTML)
// -------------------------------------------------------------
if (shouldRun(8)) {
    echo "\n8. Testing login prompts and form fields...\n";

// HTML login prompt without username
$htmlLoginPrompt = runMultiplayer([], [], ['HTTP_ACCEPT' => 'text/html']);
assertTest(str_contains($htmlLoginPrompt, 'Enter the World'), "multiplayer.php HTML prompt includes 'Enter the World' form");
assertTest(str_contains($htmlLoginPrompt, 'name="username"'), "multiplayer.php HTML prompt includes username input");
assertTest(str_contains($htmlLoginPrompt, 'name="password"'), "multiplayer.php HTML prompt includes password input");
assertTest(str_contains($htmlLoginPrompt, 'type="password"'), "multiplayer.php password input is masked (type=password)");

// Direct UIhtml renderLogin test with error
ob_start();
$htmlUi = new UIhtml();
$htmlUi->renderLogin("Invalid password. Please try again.", "PlayerOne");
$loginHtml = ob_get_clean();
assertTest(str_contains($loginHtml, 'Invalid password. Please try again.'), "UIhtml renders error message");
assertTest(str_contains($loginHtml, 'value="PlayerOne"'), "UIhtml preserves default username on error");

// Direct UIhtml renderLogin test with frontpagetext defined on World
$fpWorld = $engine->loadOrSeedWorld();
$fpDummyPlayer = new Player($fpWorld, 'FpTest', 'fp_test');
$fpWorld->setProperty('frontpagetext', '5 ore, 30 minuti rimasti prima della caduta del Regno');
ob_start();
$htmlUiWithFp = new UIhtml($fpDummyPlayer, $engine);
$htmlUiWithFp->renderLogin();
$loginHtmlWithFp = ob_get_clean();
assertTest(str_contains($loginHtmlWithFp, '<p class="sub">5 ore, 30 minuti rimasti prima della caduta del Regno</p>'), "UIhtml renders world frontpagetext in place of default heading/subtitle when defined");
assertTest(!str_contains($loginHtmlWithFp, 'Enter the World'), "UIhtml hides default 'Enter the World' heading when frontpagetext is defined");
$fpWorld->setProperty('frontpagetext', '');

// Direct UIjson renderLogin test
ob_start();
$jsonUi = new UIjson();
$jsonUi->renderLogin("Test auth error");
$loginJson = ob_get_clean();
$decodedLogin = json_decode($loginJson, true);
assertTest(($decodedLogin['status'] ?? '') === 'login_required', "UIjson login status is 'login_required'");
assertTest(($decodedLogin['error'] ?? '') === 'Test auth error', "UIjson returns error message");
}

// -------------------------------------------------------------
// Test 9: Bot Logout / Disconnect & Room Occupant Verification
// -------------------------------------------------------------
if (shouldRun(9)) {
    echo "\n9. Testing Bot Logout & Occupant Removal...\n";

$testBot1 = 'BotOne_' . rand(1000, 9999);
$testBot2 = 'BotTwo_' . rand(1000, 9999);

// Bot 1 connects
runMultiplayer([
    'format'   => 'json',
    'username' => $testBot1,
    'password' => 'bot1pass',
    'cmd'      => 'look',
]);

// Bot 2 connects and looks around - should see Bot1 in occupants
$bot2Json = runMultiplayer([
    'format'   => 'json',
    'username' => $testBot2,
    'password' => 'bot2pass',
    'cmd'      => 'look',
]);
$bot2Data = json_decode($bot2Json, true);
$occupantsBefore = array_column($bot2Data['room']['occupants'] ?? [], 'name');
assertTest(in_array($testBot1, $occupantsBefore, true), "Bot2 sees {$testBot1} in room occupants");

// Bot 1 logs out
$logoutJson = runMultiplayer([
    'format'   => 'json',
    'username' => $testBot1,
    'password' => 'bot1pass',
    'cmd'      => 'logout',
]);
$logoutData = json_decode($logoutJson, true);
assertTest(($logoutData['status'] ?? '') === 'logged_out', "Bot1 logout response status is 'logged_out'");
assertTest(($logoutData['logged_out'] ?? false) === true, "Bot1 logout response flag logged_out is true");
assertTest(array_key_exists('room', $logoutData) && $logoutData['room'] === null, "Bot1 logout response room snapshot is null");

// Bot 2 looks again - Bot1 should NO LONGER be in occupants!
$bot2JsonAfter = runMultiplayer([
    'format'   => 'json',
    'username' => $testBot2,
    'password' => 'bot2pass',
    'cmd'      => 'look',
]);
$bot2DataAfter = json_decode($bot2JsonAfter, true);
$occupantsAfter = array_column($bot2DataAfter['room']['occupants'] ?? [], 'name');
assertTest(!in_array($testBot1, $occupantsAfter, true), "Bot2 NO LONGER sees {$testBot1} after logout");
}

// -------------------------------------------------------------
// Test 10: world2.dxw Description Parsing (Apostrophe handling)
// -------------------------------------------------------------
if (shouldRun(10)) {
    echo "\n10. Testing world2.dxw Description Parsing...\n";

$world2Path = __DIR__ . '/../docs/dxw-examples/world2.dxw';
$loader = new Dimx\DxwLoader('http://localhost');
$world2 = $loader->load($world2Path);

$surfer = $world2->getCharacter('surfer');
assertTest($surfer !== null, "World 2 contains 'surfer' character");
assertTest(
    $surfer->description === "Walks up and down, I'd say he's got nothing to do.",
    "Surfer description parsed entirely without stopping at apostrophe: '{$surfer->description}'"
);

$box = $world2->items['box'] ?? null;
assertTest($box !== null, "World 2 contains 'box' item");
assertTest(
    $box->description === "It's just an ordinary cardboard box",
    "Box description parsed entirely: '{$box->description}'"
);

$bungalow = $world2->getRoom('bungalow');
assertTest($bungalow !== null, "World 2 contains 'bungalow' room");
assertTest(
    str_contains($bungalow->description, "There's a switch on the left wall."),
    "Bungalow description contains full text with apostrophe: '{$bungalow->description}'"
);

$apple = $world2->items['apple'] ?? null;
assertTest($apple !== null, "World 2 contains 'apple' item");
assertTest(
    str_contains($apple->description, "maybe it's good and tasty"),
    "Apple description contains full text with apostrophe: '{$apple->description}'"
);
}

// -------------------------------------------------------------
// Test 11: onStart Event & Chat PANEL Enforcement
// -------------------------------------------------------------
if (shouldRun(11)) {
    echo "\n11. Testing onStart Event & Chat PANEL Enforcement...\n";

// Purge any stale chat messages from previous runs
if ($pm->getPdo() !== null) {
    try {
        $pm->getPdo()->exec("DELETE FROM dimx_messages WHERE world_id = 'main'");
    } catch (\Throwable $e) {}
}

// Verify prebuilt panels in World
assertTest($world2->getPanel('default') !== null, "World contains prebuilt 'default' panel");
assertTest($world2->getPanel('chat') !== null, "World contains prebuilt 'chat' panel");

$chatPanel = $world2->getPanel('chat');
$chatCmds = $chatPanel->getAvailableCommands();
assertTest(in_array('say', $chatCmds, true), "Chat panel allows 'say' command");
assertTest(in_array('save', $chatCmds, true), "Chat panel allows 'save' command");
assertTest(in_array('logout', $chatCmds, true), "Chat panel allows 'logout' command");
assertTest(in_array('look', $chatCmds, true), "Chat panel allows 'look' command");
assertTest(in_array('click', $chatCmds, true), "Chat panel allows 'click' command");
assertTest(in_array('use', $chatCmds, true), "Chat panel allows 'use' command");
assertTest(in_array('go', $chatCmds, true), "Move commands ('go') are always valid");
assertTest(!in_array('pick', $chatCmds, true), "Chat panel DOES NOT allow 'pick' command");
assertTest(!in_array('drop', $chatCmds, true), "Chat panel DOES NOT allow 'drop' command");

// Seed world2 using GameEngine to trigger onStart
$testWorldId = 'test_w2_' . rand(1000, 9999);
$engineW2 = new Dimx\GameEngine($pm, $testWorldId, $world2Path);
$seededWorld = $engineW2->loadOrSeedWorld();

assertTest($seededWorld->defaultPanel !== null, "Seeded world has active panel");
assertTest($seededWorld->defaultPanel->id === 'chat', "onStart event executed SetPanel: active panel is 'chat'");

// Test Bot login via UIjson on world2
$botW2 = 'ChatBot_' . rand(1000, 9999);
$botJsonOutput = runMultiplayer([
    'format'   => 'json',
    'username' => $botW2,
    'password' => 'botPass123',
    'reset'    => '1', // Reset main world to world2.dxw configuration
]);

$botData = json_decode($botJsonOutput, true);
assertTest(($botData['status'] ?? '') === 'ok', "Bot login response status is 'ok'");
assertTest(!array_key_exists('panel', $botData), "Bot output omits internal 'panel' structure (no panel ID exposed)");
assertTest(array_key_exists('commands', $botData), "Bot output exposes simplified top-level 'commands' list");
$botCmds = $botData['commands'] ?? [];
assertTest(
    in_array('look', $botCmds, true),
    "Bot commands include 'look': " . json_encode($botCmds)
);
assertTest(
    in_array('click', $botCmds, true),
    "Bot commands include 'click': " . json_encode($botCmds)
);
assertTest(
    in_array('go', $botCmds, true),
    "Bot commands include 'go': " . json_encode($botCmds)
);
assertTest(
    in_array('use', $botCmds, true),
    "Bot commands include 'use': " . json_encode($botCmds)
);
assertTest(
    !in_array('examine', $botCmds, true),
    "Bot commands DO NOT include 'examine'"
);
assertTest(
    !in_array('talk', $botCmds, true),
    "Bot commands DO NOT include 'talk'"
);
assertTest(
    !in_array('quit', $botCmds, true),
    "Bot commands DO NOT include 'quit'"
);
assertTest(
    !in_array('disconnect', $botCmds, true),
    "Bot commands DO NOT include 'disconnect'"
);
assertTest(
    !in_array('exit', $botCmds, true),
    "Chat bot commands DO NOT include vehicle 'exit'"
);
assertTest(
    in_array('logout', $botCmds, true),
    "Bot commands include 'logout'"
);

// Verify Bot inspecting surfer receives the complete description
$surferOcc = null;
foreach ($botData['room']['occupants'] ?? [] as $occ) {
    if (($occ['id'] ?? '') === 'surfer') {
        $surferOcc = $occ;
        break;
    }
}
assertTest($surferOcc !== null, "Bot sees surfer in room occupants");
assertTest(!array_key_exists('description', $surferOcc), "Bot room snapshot surfer description is hidden (must look at character to read it)");
assertTest(!array_key_exists('icon', $surferOcc), "Bot room snapshot surfer omits null icon");
assertTest(isset($surferOcc['image']), "Bot room snapshot surfer includes image");
assertTest(!array_key_exists('dimensions', $surferOcc['image']), "Bot room snapshot surfer image omits 'dimensions'");
assertTest(($surferOcc['image']['width'] ?? 0) === 120, "Bot room snapshot surfer image width is 120");
assertTest(($surferOcc['image']['height'] ?? 0) === 120, "Bot room snapshot surfer image height is 120");
assertTest(str_contains($surferOcc['image']['url'] ?? '', 'chrSurfista.gif'), "Bot room snapshot surfer image URL contains 'chrSurfista.gif'");

// Bot uses 'look' on surfer in chat panel - should succeed and trigger surfer.onLook
$lookJson = runMultiplayer([
    'format'   => 'json',
    'username' => $botW2,
    'password' => 'botPass123',
    'cmd'      => 'look',
    'target'   => 'surfer',
]);
$lookData = json_decode($lookJson, true);
$lookMsg = implode(' ', $lookData['console'] ?? []);
assertTest(
    str_contains($lookMsg, "Walks up and down, I'd say he's got nothing to do."),
    "Bot successfully looks at surfer: character description is in console"
);
assertTest(
    !str_contains($lookMsg, "staring at me") && !str_contains($lookMsg, "Please look elsewhere!"),
    "surfer.onLook spoken message is NOT in room description / console"
);

// Verify surfer.onLook Speak output is delivered in msgs
$chatTexts = array_column($lookData['msgs'] ?? [], 'text');
$chatAll   = implode(' ', $chatTexts);
assertTest(
    str_contains($chatAll, "staring at me") || str_contains($chatAll, "Please look elsewhere!"),
    "surfer.onLook spoken message IS heard in msgs: '{$chatAll}'"
);
$surferChat = array_filter($lookData['msgs'] ?? [], fn($c) => ($c['sender'] ?? '') === 'a surfer');
assertTest(!empty($surferChat), "surfer.onLook speech has sender 'a surfer' in msgs");
$surferMsgItem = end($surferChat);
assertTest(($surferMsgItem['recipient'] ?? null) === $botW2, "surfer speaks to \$AGENT ({$botW2}) when second parameter is missing");

// Verify that another player does NOT receive this private message directed to $botW2
$otherChatJson = runMultiplayer([
    'format'   => 'json',
    'username' => 'EavesdropperBot',
    'password' => 'secret123',
    'cmd'      => 'look',
]);
$otherChatData = json_decode($otherChatJson, true);
$otherChatTexts = array_column($otherChatData['msgs'] ?? [], 'text');
$otherChatAll = implode(' ', $otherChatTexts);
assertTest(
    !str_contains($otherChatAll, "staring at me") && !str_contains($otherChatAll, "Please look elsewhere!"),
    "Other player does NOT hear the private speech directed to \$AGENT"
);

// Bot uses 'click' on surfer in chat panel - should also succeed
$clickJson = runMultiplayer([
    'format'   => 'json',
    'username' => $botW2,
    'password' => 'botPass123',
    'cmd'      => 'click',
    'target'   => 'surfer',
]);
$clickData = json_decode($clickJson, true);
$clickMsg = implode(' ', $clickData['console'] ?? []);
assertTest(
    str_contains($clickMsg, "Walks up and down, I'd say he's got nothing to do."),
    "Bot successfully clicks on surfer in chat panel: '{$clickMsg}'"
);

// Bot tries disallowed command 'pick' in chat panel
$disallowedPickJson = runMultiplayer([
    'format'   => 'json',
    'username' => $botW2,
    'password' => 'botPass123',
    'cmd'      => 'pick',
    'target'   => 'box',
]);
$disallowedPickData = json_decode($disallowedPickJson, true);
$disallowedPickMsg = implode(' ', $disallowedPickData['console'] ?? []);
assertTest(
    str_contains($disallowedPickMsg, "Command 'pick' is not allowed in current panel (chat)"),
    "Bot sending 'pick' is rejected in chat panel: '{$disallowedPickMsg}'"
);

// Test continuous session navigation and using switch to start game
$resGo1 = $engineW2->processCommand('SessionBot', 'go', 'U', '', $uiJson, null, true, true);
$botSessionId = $resGo1['player']->id;
assertTest($resGo1['room']?->id === 'rocca', "Move command 'go U' took player to 'rocca'");

$resGo2 = $engineW2->processCommand('SessionBot', 'go', 'E', '', $uiJson, null, true, false, $botSessionId);
assertTest($resGo2['room']?->id === 'bungalow', "Move command 'go E' took player to 'bungalow'");

// Use switch in bungalow: triggers switch.onUse and transitions world to default panel!
$resUse = $engineW2->processCommand('SessionBot', 'use', '', 'switch', $uiJson, null, true, false, $botSessionId);
$useSwitchMsg = implode(' ', $resUse['messages'] ?? []);
assertTest(
    str_contains($useSwitchMsg, "The adventure has started!"),
    "switch.onUse fired and broadcasted: '{$useSwitchMsg}'"
);
assertTest($resUse['world']->defaultPanel->id === 'default', "switch.onUse successfully switched panel to 'default'");
assertTest($resUse['world']->defaultPanel->isCommandAllowed('pick'), "Default panel now allows 'pick'");

// Human HTML verification: Navigation exits remain visible and active
$humanHtmlOutput = runMultiplayer([
    'format'   => 'html',
    'username' => 'HumanChatHero',
    'password' => 'humanPass123',
]);
assertTest(str_contains($humanHtmlOutput, 'id="panel_chat"'), "Human player gets HTML panel with id='panel_chat'");
assertTest(str_contains($humanHtmlOutput, 'name="txtBox"'), "Human player gets speech textbox");
assertTest(str_contains($humanHtmlOutput, "sendCmd('look')"), "Human player sees Look button");
assertTest(!str_contains($humanHtmlOutput, 'id="btn_click"'), "Human player DOES NOT see explicit Click button (click is implicit on objects)");
assertTest(str_contains($humanHtmlOutput, "sendCmd('use')"), "Human player sees Use button");
assertTest(str_contains($humanHtmlOutput, "sendCmd('say')"), "Human player gets Say button");
assertTest(str_contains($humanHtmlOutput, "sendCmd('save')"), "Human player gets Save button");
assertTest(str_contains($humanHtmlOutput, "sendCmd('logout')"), "Human player gets Disconnect (logout) button");
assertTest(str_contains($humanHtmlOutput, "Disconnect"), "Human player sees Disconnect button label");
assertTest(str_contains($humanHtmlOutput, "sendCmd('go','w16')"), "Human player STILL SEES exit button for [U] to the rock");
assertTest(!str_contains($humanHtmlOutput, "sendCmd('pick')"), "Human player DOES NOT see Pick button");

// Test STATS box rendering in UIhtml (Capital letter rule & no Carrying)
$statsWorld = new Dimx\World('stats_world', 'Stats World');
$statsPlayer = new Dimx\Player($statsWorld, 'StatsTester', 'p_stats_1');
$statsPlayer->setAttrList('Health=100,Skill=5,open=0,locked=1,Score=50');
$statsRoom = new Dimx\Room($statsWorld, 'Stats Room', 'stats_room');
$statsPlayer->container = $statsRoom;
ob_start();
$htmlUiInstance = new Dimx\UIhtml($statsPlayer);
$htmlUiInstance->render([
    'world'     => $statsWorld,
    'player'    => $statsPlayer,
    'room'      => $statsRoom,
    'messages'  => [],
    'lockError' => false,
]);
$statsHtml = ob_get_clean();
assertTest(!str_contains($statsHtml, 'Carrying:'), "UIhtml STATS box omits Carrying");
assertTest(str_contains($statsHtml, '<b>Health:</b> 100'), "UIhtml STATS box displays capitalized attribute 'Health: 100'");
assertTest(str_contains($statsHtml, '<b>Skill:</b> 5'), "UIhtml STATS box displays capitalized attribute 'Skill: 5'");
assertTest(str_contains($statsHtml, '<b>Score:</b> 50'), "UIhtml STATS box displays capitalized attribute 'Score: 50'");
assertTest(!str_contains($statsHtml, '<b>open:</b>'), "UIhtml STATS box omits lowercase attribute 'open'");
assertTest(!str_contains($statsHtml, '<b>locked:</b>'), "UIhtml STATS box omits lowercase attribute 'locked'");
assertTest(!str_contains($statsHtml, 'id="btn_go"'), "UIhtml default panel DOES NOT render 'go' button inside #ctrls");
assertTest(!str_contains($statsHtml, "sendCmd('go');"), "UIhtml #ctrls DOES NOT render an explicit Go button");
}

// -------------------------------------------------------------
// Test 12: Testing UIbot vs UIjson and testBots Configuration
// -------------------------------------------------------------
if (shouldRun(12)) {
    echo "\n12. Testing UIbot vs UIjson and testBots Configuration...\n";

    $uiBot = new UIbot();
    assertTest($uiBot instanceof Dimx\UIjson, "UIbot inherits from UIjson");
    assertTest($uiBot->getType() === 'bot', "UIbot type is 'bot'");

    // Create mock room with both NPC Character and Player occupant
    $w = $seededWorld ?? $world;
$mockRoom = new Dimx\Room($w, 'Test Room', 'test_room');
$targetRoom = new Dimx\Room($w, 'Secret Target', 'secret_target');
$mockLink = new Dimx\Link($w, 'Test Door', 'test_door', $mockRoom, $targetRoom, true, 'E');
$npcChar  = new Dimx\Character($w, 'NpcDude', 'npc_dude');
$npcChar->move($mockRoom);
$otherPlayer = new Dimx\Player($w, 'OtherPlayer', 'p_other');
$otherPlayer->move($mockRoom);
$observerPlayer = new Dimx\Player($w, 'Observer', 'p_observer');
$observerPlayer->move($mockRoom);

$uiBotSnapshot = $uiBot->buildRoomSnapshot($mockRoom, $observerPlayer);
$uiJsonSnapshot = $uiJson->buildRoomSnapshot($mockRoom, $observerPlayer);

// UIbot must NOT have 'is_player' in any occupant
$uiBotOccupants = $uiBotSnapshot['occupants'] ?? [];
assertTest(count($uiBotOccupants) === 2, "UIbot snapshot contains 2 occupants");
$hasIsPlayerInBot = false;
foreach ($uiBotOccupants as $occ) {
    if (array_key_exists('is_player', $occ)) {
        $hasIsPlayerInBot = true;
    }
}
assertTest(!$hasIsPlayerInBot, "UIbot occupant snapshot omits 'is_player' (NPCs and players indistinguishable)");

$hasDescInBot = false;
foreach ($uiBotOccupants as $occ) {
    if (array_key_exists('description', $occ)) {
        $hasDescInBot = true;
    }
}
assertTest(!$hasDescInBot, "UIbot occupant snapshot omits 'description' (bot must look at character)");

// UIbot must NOT have 'target_room_id' or 'target_room_name' in exits
$uiBotExits = $uiBotSnapshot['exits'] ?? [];
assertTest(count($uiBotExits) === 1, "UIbot snapshot contains 1 exit");
$hasTargetInBotExit = false;
foreach ($uiBotExits as $ex) {
    if (array_key_exists('target_room_id', $ex) || array_key_exists('target_room_name', $ex)) {
        $hasTargetInBotExit = true;
    }
}
assertTest(!$hasTargetInBotExit, "UIbot exit snapshot omits 'target_room_id' and 'target_room_name'");

// UIbot stats must display only attributes starting with capital letters (like UIhtml)
$statsTestPlayer = new Dimx\Player($w, 'StatsBot', 'p_stats_bot');
$statsTestPlayer->setAttrList('Health=100,Strength=15,open=0,locked=1');
$uiBotStats = $uiBot->buildPlayerStats($statsTestPlayer);
assertTest(isset($uiBotStats['Health']) && $uiBotStats['Health'] === 100, "UIbot buildPlayerStats includes capitalized attribute 'Health'");
assertTest(isset($uiBotStats['Strength']) && $uiBotStats['Strength'] === 15, "UIbot buildPlayerStats includes capitalized attribute 'Strength'");
assertTest(!isset($uiBotStats['open']), "UIbot buildPlayerStats omits lowercase attribute 'open'");
assertTest(!isset($uiBotStats['locked']), "UIbot buildPlayerStats omits lowercase attribute 'locked'");

// UIjson MUST have 'is_player' in occupants
$uiJsonOccupants = $uiJsonSnapshot['occupants'] ?? [];
$hasIsPlayerInJson = true;
foreach ($uiJsonOccupants as $occ) {
    if (!array_key_exists('is_player', $occ)) {
        $hasIsPlayerInJson = false;
    }
}
assertTest($hasIsPlayerInJson, "UIjson occupant snapshot retains 'is_player' for diagnostic/testing");

// UIjson MUST have 'target_room_id' and 'target_room_name' in exits
$uiJsonExits = $uiJsonSnapshot['exits'] ?? [];
$hasTargetInJsonExit = true;
foreach ($uiJsonExits as $ex) {
    if (!array_key_exists('target_room_id', $ex) || !array_key_exists('target_room_name', $ex)) {
        $hasTargetInJsonExit = false;
    }
}
assertTest($hasTargetInJsonExit, "UIjson exit snapshot retains 'target_room_id' and 'target_room_name'");

// UIjson player status retains internal diagnostic player fields
$uiJsonPlayerStatus = $uiJson->buildPlayerStatus($observerPlayer);
$uiJsonHasInternalPlayerFields = (
    array_key_exists('id', $uiJsonPlayerStatus) &&
    array_key_exists('numeric_id', $uiJsonPlayerStatus) &&
    array_key_exists('is_bot', $uiJsonPlayerStatus) &&
    array_key_exists('capacity', $uiJsonPlayerStatus) &&
    array_key_exists('volume', $uiJsonPlayerStatus) &&
    array_key_exists('carrying_count', $uiJsonPlayerStatus)
);
assertTest($uiJsonHasInternalPlayerFields, "UIjson player status retains diagnostic fields (id, numeric_id, is_bot, capacity, volume, carrying_count)");

// Test room items: UIbot omits 'pickable', 'volume', 'type' while UIjson retains them
$mockItem = new Dimx\Item($w, 'Magic Wand', 'magic_wand');
$mockItem->volume = 2;
$mockItem->pickable = true;
$mockItem->move($mockRoom);

$uiBotSnapshotWithItem = $uiBot->buildRoomSnapshot($mockRoom, $observerPlayer);
$uiJsonSnapshotWithItem = $uiJson->buildRoomSnapshot($mockRoom, $observerPlayer);

$botItem = $uiBotSnapshotWithItem['items'][0] ?? [];
$jsonItem = $uiJsonSnapshotWithItem['items'][0] ?? [];

assertTest(!array_key_exists('pickable', $botItem), "UIbot item snapshot omits 'pickable'");
assertTest(!array_key_exists('volume', $botItem), "UIbot item snapshot omits 'volume'");
assertTest(!array_key_exists('type', $botItem), "UIbot item snapshot omits 'type'");
assertTest(isset($botItem['name']) && $botItem['name'] === 'Magic Wand', "UIbot item snapshot retains 'name'");

assertTest(array_key_exists('pickable', $jsonItem) && $jsonItem['pickable'] === true, "UIjson item snapshot retains 'pickable'");
assertTest(array_key_exists('volume', $jsonItem) && $jsonItem['volume'] === 2, "UIjson item snapshot retains 'volume'");
assertTest(array_key_exists('type', $jsonItem), "UIjson item snapshot retains 'type'");

// Test via multiplayer.php gateway: BotAlpha in testBots gets UIjson
$botAlphaJson = runMultiplayer([
    'bot'      => '1',
    'username' => 'BotAlpha',
    'password' => 'test123',
    'cmd'      => 'look',
]);
$botAlphaData = json_decode($botAlphaJson, true);
$botAlphaOccupants = $botAlphaData['room']['occupants'] ?? [];
$botAlphaHasIsPlayer = false;
foreach ($botAlphaOccupants as $occ) {
    if (array_key_exists('is_player', $occ)) {
        $botAlphaHasIsPlayer = true;
    }
}
assertTest($botAlphaHasIsPlayer, "BotAlpha (in testBots) receives UIjson with 'is_player' visible");

$botAlphaExits = $botAlphaData['room']['exits'] ?? [];
$botAlphaHasTarget = false;
foreach ($botAlphaExits as $ex) {
    if (array_key_exists('target_room_id', $ex) || array_key_exists('target_room_name', $ex)) {
        $botAlphaHasTarget = true;
    }
}
assertTest($botAlphaHasTarget, "BotAlpha (in testBots) receives UIjson with target room info in exits");
assertTest(isset($botAlphaData['panel']['id']), "BotAlpha (in testBots) receives UIjson with panel id: " . ($botAlphaData['panel']['id'] ?? ''));
assertTest(isset($botAlphaData['player']['numeric_id']), "BotAlpha (in testBots) receives UIjson with numeric_id in player");

// Test via multiplayer.php gateway: Standard bot (not in testBots) gets UIbot
$standardBotJson = runMultiplayer([
    'bot'      => '1',
    'username' => 'StandardBot_' . rand(100, 999),
    'password' => 'std123',
    'cmd'      => 'look',
]);
$standardBotData = json_decode($standardBotJson, true);
$standardBotOccupants = $standardBotData['room']['occupants'] ?? [];
$standardBotHasIsPlayer = false;
foreach ($standardBotOccupants as $occ) {
    if (array_key_exists('is_player', $occ)) {
        $standardBotHasIsPlayer = true;
    }
}
assertTest(!$standardBotHasIsPlayer, "Standard bot receives UIbot without 'is_player'");

$standardBotExits = $standardBotData['room']['exits'] ?? [];
$standardBotHasTarget = false;
foreach ($standardBotExits as $ex) {
    if (array_key_exists('target_room_id', $ex) || array_key_exists('target_room_name', $ex)) {
        $standardBotHasTarget = true;
    }
}
assertTest(!$standardBotHasTarget, "Standard bot receives UIbot without target room info in exits");
assertTest(!array_key_exists('panel', $standardBotData), "Standard bot receives UIbot without 'panel' structure (no panel ID)");
assertTest(array_key_exists('commands', $standardBotData) && is_array($standardBotData['commands']), "Standard bot receives UIbot with top-level 'commands' array");

assertTest(!array_key_exists('player', $standardBotData), "Standard bot receives UIbot without 'player' structure (replaced by 'stats')");
assertTest(array_key_exists('stats', $standardBotData) && is_array($standardBotData['stats']), "Standard bot receives UIbot with 'stats' structure");
assertTest($standardBotData['stats'] === [], "Standard bot receives empty stats list for World 2");

// Standard bot world section displays only 'name' and 'tick_length'
$stdWorld = $standardBotData['world'] ?? [];
assertTest(array_key_exists('name', $stdWorld), "Standard bot world section displays 'name'");
assertTest(array_key_exists('tick_length', $stdWorld), "Standard bot world section displays 'tick_length'");
assertTest(!array_key_exists('id', $stdWorld), "Standard bot world section omits 'id'");
assertTest(!array_key_exists('mode', $stdWorld), "Standard bot world section omits 'mode'");
assertTest(array_key_exists('console', $standardBotData) && is_array($standardBotData['console']), "Standard bot receives 'console' array");
assertTest(array_key_exists('msgs', $standardBotData) && is_array($standardBotData['msgs']), "Standard bot receives 'msgs' array");
assertTest(!array_key_exists('messages', $standardBotData), "Standard bot omits legacy 'messages' key");
assertTest(!array_key_exists('chat', $standardBotData), "Standard bot omits legacy 'chat' key");

// Test UIbot HTML tolerance (default false -> strips HTML tags in console; true -> preserves HTML tags)
assertTest($uiBot->isHtmlTolerant() === false, "UIbot htmlTolerant defaults to false");
$stdConsoleJoined = implode(' ', $standardBotData['console'] ?? []);
assertTest(!str_contains($stdConsoleJoined, '<b>'), "UIbot strips HTML tags from console by default: '{$stdConsoleJoined}'");

$htmlBotName = 'HtmlTolerantBot_' . rand(100, 999);
$htmlOnResp = json_decode(runMultiplayer([
    'bot'      => '1',
    'username' => $htmlBotName,
    'password' => 'html123',
    'cmd'      => 'html',
    'param'    => 'on',
]), true);
assertTest(($htmlOnResp['status'] ?? '') === 'ok', "UIbot intercepts 'html on' call with status 'ok'");
assertTest(str_contains(implode(' ', $htmlOnResp['console'] ?? []), 'ON'), "UIbot 'html on' confirms ON in console");

// Verify subsequent console output preserves HTML tags when htmlTolerant is ON
$sampleChatWithHtml = [
    [
        'id'        => 'm_html1',
        'sender'    => '<b>SYS</b>',
        'recipient' => null,
        'text'      => 'Read <a href="https://www.dimensionex.net/guide.htm" target="_blank">the guide</a>!<br>And keep &lt;b&gt;escaped&lt;/b&gt; visible.',
        'time'      => '12:00:00',
    ],
];
$origMockRoomDesc = $mockRoom->description;
$mockRoom->description = 'Welcome to <b>Courtyard</b>.<br>See <a href="https://example.com">map</a>.';

$uiBotTolerant = new UIbot();
$uiBotTolerant->setHtmlTolerant(true);
assertTest($uiBotTolerant->isHtmlTolerant() === true, "UIbot setHtmlTolerant(true) sets htmlTolerant to true");
ob_start();
$uiBotTolerant->render([
    'world'    => $w,
    'player'   => $observerPlayer,
    'room'     => $mockRoom,
    'messages' => ['You have reached <b>courtyard</b>'],
    'chat'     => $sampleChatWithHtml,
]);
$tolerantOut = json_decode((string)ob_get_clean(), true);
assertTest(($tolerantOut['console'][0] ?? '') === 'You have reached <b>courtyard</b>', "UIbot preserves HTML tags in console when htmlTolerant is true");
assertTest(
    str_contains((string)($tolerantOut['msgs'][0]['text'] ?? ''), '<a href="https://www.dimensionex.net/guide.htm"')
    && ($tolerantOut['msgs'][0]['sender'] ?? '') === '<b>SYS</b>',
    "UIbot preserves <a href...> and HTML tags in msgs when htmlTolerant is true"
);
assertTest(
    str_contains((string)($tolerantOut['room']['description'] ?? ''), '<a href="https://example.com">map</a>'),
    "UIbot preserves HTML tags in room.description when htmlTolerant is true"
);

$uiBotTolerant->setHtmlTolerant(false);
ob_start();
$uiBotTolerant->render([
    'world'    => $w,
    'player'   => $observerPlayer,
    'room'     => $mockRoom,
    'messages' => ['You have reached <b>courtyard</b>'],
    'chat'     => $sampleChatWithHtml,
]);
$strippedOut = json_decode((string)ob_get_clean(), true);
$mockRoom->description = $origMockRoomDesc;
assertTest(($strippedOut['console'][0] ?? '') === 'You have reached courtyard', "UIbot strips HTML tags in console when htmlTolerant is false");
assertTest(
    ($strippedOut['msgs'][0]['text'] ?? '') === "Read the guide!\nAnd keep &lt;b&gt;escaped&lt;/b&gt; visible."
    && ($strippedOut['msgs'][0]['sender'] ?? '') === 'SYS',
    "UIbot strips <a href...> and converts <br> to \\n in msgs when htmlTolerant is false while preserving player-escaped entities"
);
assertTest(
    ($strippedOut['room']['description'] ?? '') === "Welcome to Courtyard.\nSee map.",
    "UIbot strips HTML tags and converts <br> to \\n in room.description when htmlTolerant is false"
);
}

// -------------------------------------------------------------
// Test 13: Maintenance Console Authentication & UIhtml Title Bar
// -------------------------------------------------------------
if (shouldRun(13)) {
    echo "\n13. Testing adminPasswd in config and maint.php authentication...\n";

$cfg = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
assertTest(isset($cfg['adminPasswd']) && is_string($cfg['adminPasswd']) && $cfg['adminPasswd'] !== '', "config.php defines non-empty 'adminPasswd'");

// UIhtml title bar does not expose Maint or Reset links
$testW = new Dimx\World('w_title_test', 'Title Test');
$testR = new Dimx\Room($testW, 'Quiet Room', 'quiet_rm');
$testP = new Dimx\Player($testW, 'TitlePlayer', 'p_title');
$testP->container = $testR;
$testR->contents[$testP->id] = $testP;
$testUi = new Dimx\UIhtml($testP);
ob_start();
$testUi->render(['world' => $testW, 'player' => $testP, 'room' => $testR]);
$titleHtml = ob_get_clean();

assertTest(!str_contains($titleHtml, 'maint.php'), "UIhtml title bar omits Maint link");
assertTest(!str_contains($titleHtml, '?reset=1'), "UIhtml title bar omits Reset link");

// Test maint.php denial without password
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['action' => 'reset_world'];
ob_start();
include __DIR__ . '/maint.php';
$maintDeniedNoPass = ob_get_clean();
assertTest(str_contains($maintDeniedNoPass, 'Access denied: incorrect or missing admin password'), "maint.php denies action without adminPasswd");

// Test maint.php denial with incorrect password
$_POST = ['action' => 'reset_world', 'adminPasswd' => 'incorrectSecret999'];
ob_start();
include __DIR__ . '/maint.php';
$maintDeniedBadPass = ob_get_clean();
assertTest(str_contains($maintDeniedBadPass, 'Access denied: incorrect or missing admin password'), "maint.php denies action with incorrect adminPasswd");

// Test maint.php authorization with correct password and debug.log deletion
$testDebugLog = __DIR__ . '/debug.log';
file_put_contents($testDebugLog, "temporary test debug log content\n");
assertTest(file_exists($testDebugLog), "test debug.log file exists prior to reset_world");

$_POST = ['action' => 'reset_world', 'adminPasswd' => $cfg['adminPasswd']];
ob_start();
include __DIR__ . '/maint.php';
$maintSuccess = ob_get_clean();
assertTest(str_contains($maintSuccess, 'The game world has been reset'), "maint.php authorizes action with correct adminPasswd");
assertTest(!file_exists($testDebugLog), "maint.php deletes debug.log before world reset");
assertTest(str_contains($maintSuccess, 'name="textarea"') && str_contains($maintSuccess, 'value="_execute"') && str_contains($maintSuccess, 'value="_addcode"'), "maint.php renders SmallBasic Console textarea and _execute/_addcode buttons");

// Test maint.php SmallBasic Console (_execute and _addcode) on an isolated test world
$maintTestWorldId = 'maint_script_test';
$pm->resetWorld($maintTestWorldId, false);
$savedSessionPass = $_SESSION['adminPasswd'] ?? null;
unset($_SESSION['adminPasswd']);

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [
    'action'      => '_execute',
    'world_id'    => $maintTestWorldId,
    'textarea'    => "\$WORLD.maintTestProp = 777\nReturn \$WORLD.maintTestProp",
    'adminPasswd' => 'wrongPass',
];
ob_start();
include __DIR__ . '/maint.php';
$execDenied = ob_get_clean();
assertTest(str_contains($execDenied, 'Access denied'), "maint.php denies _execute with incorrect adminPasswd");

$_POST = [
    'action'      => '_execute',
    'world_id'    => $maintTestWorldId,
    'textarea'    => "\$WORLD.maintTestProp = 777\nReturn \$WORLD.maintTestProp",
    'adminPasswd' => $cfg['adminPasswd'],
];
ob_start();
include __DIR__ . '/maint.php';
$execOut = ob_get_clean();
assertTest(str_contains($execOut, 'SmallBasic instructions executed against running world. Result: 777'), "maint.php _execute runs SmallBasic instructions and reports return value");

$reloadedMaintWorld = $pm->loadWorld($maintTestWorldId);
assertTest($reloadedMaintWorld !== null && (int)$reloadedMaintWorld->getProperty('maintTestProp') === 777, "maint.php _execute persists runtime world property changes");
assertTest($reloadedMaintWorld !== null && !isset($reloadedMaintWorld->events['__ConsoleCommand']), "maint.php _execute cleans up temporary __ConsoleCommand after execution");

// Test _addcode loading a Function and calling it via _execute
$_POST = [
    'action'      => '_addcode',
    'world_id'    => $maintTestWorldId,
    'textarea'    => "Function maintDouble(x)\n    Return x * 2\nEnd_Function",
    'adminPasswd' => $cfg['adminPasswd'],
];
ob_start();
include __DIR__ . '/maint.php';
$addCodeOut = ob_get_clean();
assertTest(str_contains($addCodeOut, 'Script code loaded into running world (1 block(s): maintDouble)'), "maint.php _addcode loads Function definition into running world");

$_POST = [
    'action'      => '_execute',
    'world_id'    => $maintTestWorldId,
    'textarea'    => "Return maintDouble(21)",
    'adminPasswd' => $cfg['adminPasswd'],
];
ob_start();
include __DIR__ . '/maint.php';
$callAddedOut = ob_get_clean();
assertTest(str_contains($callAddedOut, 'Result: 42'), "maint.php _execute can invoke Function previously loaded via _addcode");

// Test _addcode rejecting raw instructions
$_POST = [
    'action'      => '_addcode',
    'world_id'    => $maintTestWorldId,
    'textarea'    => "badInstruction = 123",
    'adminPasswd' => $cfg['adminPasswd'],
];
ob_start();
include __DIR__ . '/maint.php';
$addCodeErr = ob_get_clean();
assertTest(str_contains($addCodeErr, 'Error loading script: Unknown scripting object'), "maint.php _addcode rejects non-Event/Sub/Function top-level code");

$pm->resetWorld($maintTestWorldId, false);
$_POST = [];
if ($savedSessionPass !== null) {
    $_SESSION['adminPasswd'] = $savedSessionPass;
} else {
    unset($_SESSION['adminPasswd']);
}

// Test deduplicated uppercase core world properties & alphabetical snapshot sorting
$snapWorld = new \Dimx\World('w_snap_sort', 'Snap World');
$snapWorld->imagesFolder = 'https://example.com/pics/';
$snapWorld->setProperty('mode', 1);
$snapWorld->setProperty('logosrc', 'https://example.com/logo.jpg');
$snapWorld->setProperty('GUI.LOGOSRC', 'https://example.com/logo.jpg');
$snapWorld->setProperty('zebra', 'last');
$snapWorld->setProperty('alpha', 'first');

$snapProps = $snapWorld->getProperties();
$snapPropKeys = array_keys($snapProps);
assertTest(in_array('NAME', $snapPropKeys, true) && !in_array('name', $snapPropKeys, true), "World properties keep only uppercase 'NAME' (no 'name' duplicate)");
assertTest(in_array('MODE', $snapPropKeys, true) && !in_array('mode', $snapPropKeys, true), "World properties keep only uppercase 'MODE' (no 'mode' duplicate)");
assertTest((int)$snapWorld->getProperty('mode') === 1 && (int)$snapWorld->getProperty('MODE') === 1, "Setting 'mode' updates single uppercase 'MODE' property");
assertTest(
    in_array('LOGOSRC', $snapPropKeys, true)
    && !in_array('logoSrc', $snapPropKeys, true)
    && !in_array('logosrc', $snapPropKeys, true)
    && !in_array('GUI.LOGOSRC', $snapPropKeys, true),
    "World properties keep only uppercase 'LOGOSRC' (no logoSrc/logosrc/GUI.LOGOSRC duplicates)"
);
assertTest($snapWorld->getProperty('GUI.LOGOSRC') === 'https://example.com/logo.jpg', "World::getProperty('GUI.LOGOSRC') still resolves via alias to 'LOGOSRC'");

$snapRoom = new \Dimx\Room($snapWorld, 'Room A', 'room_a', 'A quiet room');
$snapRoom->setProperty('zeta', 1);
$snapRoom->setProperty('beta', 2);
$snapWorld->addRoom($snapRoom);

$snapItem = new \Dimx\Item($snapWorld, 'Orb', 'orb', 'Glowing orb');
$snapItem->setProperty('weight', 5);
$snapItem->setProperty('aura', 'blue');
$snapItem->move($snapRoom);
$snapWorld->addItem($snapItem);

$snapHtml = $snapWorld->htmlAdminSnapshot();
// Extract World properties list and verify alphabetical order
$worldPropsPos = strpos($snapHtml, '<h1>World properties</h1>');
$panelsPos     = strpos($snapHtml, '<a name="panels"');
$worldPropsHtml = ($worldPropsPos !== false && $panelsPos !== false) ? substr($snapHtml, $worldPropsPos, $panelsPos - $worldPropsPos) : '';
preg_match_all('/<li><b>([^<]+)<\/b>=/', $worldPropsHtml, $wMatches);
$wKeys = $wMatches[1] ?? [];
$wKeysSorted = $wKeys;
usort($wKeysSorted, 'strcasecmp');
assertTest(!empty($wKeys) && $wKeys === $wKeysSorted, "Snapshot World properties are alphabetically sorted (" . implode(', ', $wKeys) . ")");
assertTest(str_contains($worldPropsHtml, '<li><b>IMAGESFOLDER</b>=https://example.com/pics/</li>'), "Snapshot World properties includes IMAGESFOLDER matching gameinfo('imagesfolder')");

// Verify Item properties in snapshot are alphabetically sorted (including built-in capacity/volume/etc.)
$itemSnapHtml = $snapItem->htmlAdminSnapshot();
preg_match_all('/<li><b>([^<]+)<\/b>=/', $itemSnapHtml, $iMatches);
$iKeys = $iMatches[1] ?? [];
$iKeysSorted = $iKeys;
usort($iKeysSorted, 'strcasecmp');
assertTest(!empty($iKeys) && $iKeys === $iKeysSorted, "Snapshot Item properties are alphabetically sorted (" . implode(', ', $iKeys) . ")");

// Verify Room properties in snapshot are alphabetically sorted
$roomSnapHtml = $snapRoom->htmlAdminSnapshot();
preg_match_all('/<li><b>([^<]+)<\/b>=/', $roomSnapHtml, $rMatches);
$rKeys = $rMatches[1] ?? [];
$rKeysSorted = $rKeys;
usort($rKeysSorted, 'strcasecmp');
assertTest(!empty($rKeys) && $rKeys === $rKeysSorted, "Snapshot Room properties are alphabetically sorted (" . implode(', ', $rKeys) . ")");

// Verify Git tag/commit engine version resolution and snapshot display
$liveGitVer = \Dimx\GameEngine::resolveGitVersion();
$livePhpFallbackVer = \Dimx\GameEngine::resolveGitVersion(null, null, false);
$engineVerFull = \Dimx\GameEngine::getEngineVersion();
assertTest($liveGitVer !== null && $liveGitVer !== '', "GameEngine::resolveGitVersion() resolves live Git tag/commit ('{$liveGitVer}')");
assertTest($livePhpFallbackVer !== null && $livePhpFallbackVer !== '', "GameEngine::resolveGitVersion() pure-PHP .git fallback resolves ('{$livePhpFallbackVer}')");
assertTest(str_ends_with($engineVerFull, ' (PHP) / DimensioneX 7.1.8-compat') && str_starts_with($engineVerFull, (string)$liveGitVer), "GameEngine::getEngineVersion() links Git version with engine suffix ('{$engineVerFull}')");
assertTest(str_contains($snapHtml, 'Engine version: ' . htmlspecialchars($engineVerFull, ENT_QUOTES, 'UTF-8') . '<br>'), "System Snapshot displays Git-linked Engine version");
assertTest(\Dimx\GameEngine::resolveGitVersion(null, 'v1.2.3|HEAD -> main, tag: v1.2.3|abc1234', false) === 'v1.2.3', "GameEngine::resolveGitVersion() parses git-archive export-subst release tag");

// Verify pure-PHP .git reader resolves exact release tag when HEAD points to tagged commit
$fakeRepoDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimy_git_ver_test_' . uniqid();
$fakeGitDir  = $fakeRepoDir . DIRECTORY_SEPARATOR . '.git';
@mkdir($fakeGitDir . DIRECTORY_SEPARATOR . 'refs' . DIRECTORY_SEPARATOR . 'heads', 0777, true);
@mkdir($fakeGitDir . DIRECTORY_SEPARATOR . 'refs' . DIRECTORY_SEPARATOR . 'tags', 0777, true);
$fakeSha = '0123456789abcdef0123456789abcdef01234567';
file_put_contents($fakeGitDir . DIRECTORY_SEPARATOR . 'HEAD', "ref: refs/heads/main\n");
file_put_contents($fakeGitDir . DIRECTORY_SEPARATOR . 'refs' . DIRECTORY_SEPARATOR . 'heads' . DIRECTORY_SEPARATOR . 'main', $fakeSha . "\n");
file_put_contents($fakeGitDir . DIRECTORY_SEPARATOR . 'packed-refs', "# pack-refs with: peeled fully-peeled sorted\n9999999999999999999999999999999999999999 refs/tags/v2.1.0\n^{$fakeSha}\n");
assertTest(\Dimx\GameEngine::resolveGitVersion($fakeRepoDir, null, false) === 'v2.1.0', "Pure-PHP .git fallback resolves peeled annotated tag 'v2.1.0'");
@unlink($fakeGitDir . DIRECTORY_SEPARATOR . 'packed-refs');
assertTest(\Dimx\GameEngine::resolveGitVersion($fakeRepoDir, null, false) === 'main@0123456', "Pure-PHP .git fallback resolves 'branch@shortsha' when untagged");
@unlink($fakeGitDir . DIRECTORY_SEPARATOR . 'refs' . DIRECTORY_SEPARATOR . 'heads' . DIRECTORY_SEPARATOR . 'main');
@unlink($fakeGitDir . DIRECTORY_SEPARATOR . 'HEAD');
@rmdir($fakeGitDir . DIRECTORY_SEPARATOR . 'refs' . DIRECTORY_SEPARATOR . 'tags');
@rmdir($fakeGitDir . DIRECTORY_SEPARATOR . 'refs' . DIRECTORY_SEPARATOR . 'heads');
@rmdir($fakeGitDir . DIRECTORY_SEPARATOR . 'refs');
@rmdir($fakeGitDir);
@rmdir($fakeRepoDir);
}

// -------------------------------------------------------------
// Test 14: Event Model Roles ($OWNER, $AGENT, $TARGET, $WORLD) & Return (§4.1.3 & §4.1.4)
// -------------------------------------------------------------
if (shouldRun(14)) {
    echo "\n14. Testing Event Model Roles (\$OWNER, \$AGENT, \$TARGET, \$WORLD) & Return Values...\n";

// Verify World::getObjectExt
assertTest($world->getObjectExt('beach') !== null, "getObjectExt resolves room 'beach'");
assertTest($world->getObjectExt('apple') !== null, "getObjectExt resolves item 'apple'");
assertTest($world->getObjectExt('$WORLD') === $world, "getObjectExt resolves '\$WORLD' to World instance");

// Test ActionsRunner execution with role variables and expressions
$runnerOwner = $world->items['apple'] ?? new \Dimx\Item('apple', 'Apple');
$runnerAgent = new \Dimx\Player($world, 'TestHero', 'p_test');
$runnerAgent->score = 42;
$runnerTarget = 'explicit';

// 1. Script accessing $OWNER, $AGENT, $TARGET, $WORLD and modifying properties
$runner = new \Dimx\ActionsRunner($world, $runnerOwner, $runnerAgent, $runnerTarget);
$script1 = <<<DXW
' Modify agent score and world property
If \$TARGET = "explicit"
    \$AGENT.score = \$AGENT.score + 8
    \$WORLD.mode = 2
End_If
DXW;
$res1 = $runner->run($script1);
assertTest($res1 === true, "ActionsRunner returns true by default (§4.1.4)");
assertTest($runnerAgent->score === 50, "Script successfully reads and updates \$AGENT.score using arithmetic: 50");
assertTest($world->mode === 2, "Script successfully reads and updates \$WORLD.mode: 2");

// 2. Cancellable Return statement returning 0 / False (§4.1.4)
$scriptCancel = <<<DXW
If \$AGENT.score >= 50
    Return 0
End_If
Return 1
DXW;
$runner2 = new \Dimx\ActionsRunner($world, $runnerOwner, $runnerAgent, $runnerTarget);
$resCancel = $runner2->run($scriptCancel);
assertTest($resCancel == 0, "ActionsRunner Return 0 successfully evaluates and returns cancellation result (§4.1.4)");

// 3. Living event pattern from §4.3: Health calculation and condition return
$testChar = new \Dimx\Character($world, 'TestNPC', 'npc1');
$testChar->setProperty('Health', 8.5);
$livingRunner = new \Dimx\ActionsRunner($world, $testChar, $testChar, $testChar);
$livingScript = <<<DXW
\$OWNER.Health = \$OWNER.Health + 0.5
Return \$OWNER.Health > 5
DXW;
$livingRes = $livingRunner->run($livingScript);
assertTest($livingRes === true, "Living script evaluates condition and returns true: character lives");
assertTest((float)$testChar->getProperty('Health') === 9.0, "Living script updated \$OWNER.Health to 9.0");
}

// -------------------------------------------------------------
// Test 15: Testing UIhtml Ctrls (#ctrls) Command Buttons & On-Screen Object Targeting...
// -------------------------------------------------------------
if (shouldRun(15)) {
    echo "\n15. Testing UIhtml Ctrls (#ctrls) Command Buttons & On-Screen Object Targeting...\n";
// Load world2.dxw to test bungalow and switch
$dxwFile = dirname(__DIR__) . '/docs/dxw-examples/world2.dxw';
$w2Loader = new \Dimx\DxwLoader();
$w2 = $w2Loader->load($dxwFile);
$bungalow = $w2->getRoom('bungalow');
assertTest($bungalow !== null, "World 2 contains 'bungalow' room");
$switch = $bungalow->contents['switch'] ?? null;
assertTest($switch instanceof \Dimx\Item, "Bungalow contains 'switch' item");
assertTest($switch->showX === 62 && $switch->showY === 68, "Switch item has parsed coordinates SHOW ICON 62,68");
assertTest($switch->showmode === \Dimx\AdvObject::SHOW_ICON, "Switch item has parsed showmode SHOW_ICON");

// Render UIhtml for player in bungalow
$w2Player = new \Dimx\Player($w2, 'TesterInBungalow', 'p_bungalow_1');
$w2Player->move($bungalow);
$w2Ui = new \Dimx\UIhtml($w2Player);
ob_start();
$w2Ui->render([
    'world'    => $w2,
    'player'   => $w2Player,
    'room'     => $bungalow,
    'messages' => [],
]);
$bungalowHtml = ob_get_clean();

assertTest(str_contains($bungalowHtml, 'jquery-3.7.1.min.js'), "UIhtml includes jQuery library");
assertTest(str_contains($bungalowHtml, 'id="cmdPrompt"'), "UIhtml Ctrls (#ctrls) contains cmdPrompt div");
assertTest(str_contains($bungalowHtml, 'const COMMAND_DEFS = {'), "UIhtml defines generic COMMAND_DEFS dictionary");
assertTest(str_contains($bungalowHtml, "function identifyObject("), "UIhtml includes identifyObject function");
assertTest(str_contains($bungalowHtml, "function clickObject("), "UIhtml includes clickObject function");
assertTest(str_contains($bungalowHtml, "function handleCommand("), "UIhtml includes handleCommand function");
assertTest(str_contains($bungalowHtml, "data-cmd=\"use\" data-model=\"O\""), "UIhtml Ctrls (#ctrls) USE button has data-cmd='use' and data-model='O'");
assertTest(str_contains($bungalowHtml, "data-cmd=\"look\" data-model=\"O\""), "UIhtml Ctrls (#ctrls) LOOK button has data-cmd='look' and data-model='O'");
assertTest(str_contains($bungalowHtml, 'data-obj-id="switch"') && str_contains($bungalowHtml, 'data-obj-type="i"'), "UIhtml renders switch as on-screen object with id='switch' and type='i'");
assertTest(str_contains($bungalowHtml, "width:444px;height:301px") || str_contains($bungalowHtml, "width: 444px; height: 301px") || str_contains($bungalowHtml, 'width="444"'), "UIhtml scales bungalow room scene to 444x301 for 1280x800 desktop client capped at 1024px (factorx=1.28)");
assertTest(str_contains($bungalowHtml, "left:81px;top:193px;width:20px;height:20px;"), "UIhtml positions and renders switch on scene with scaled icon size at left:81px;top:193px;width:20px;height:20px;");
}

// -------------------------------------------------------------
// Test 16: Testing 'open' and 'close' Commands & actOpen / actClose on 'box' in World 2...
// -------------------------------------------------------------
if (shouldRun(16)) {
    echo "\n16. Testing 'open' and 'close' Commands & actOpen / actClose on 'box' in World 2...\n";
$spiaggia = $w2->getRoom('spiaggia');
assertTest($spiaggia !== null, "World 2 contains 'spiaggia' room");
$box = $spiaggia->contents['box'] ?? null;
assertTest($box instanceof \Dimx\Item, "Spiaggia contains 'box' item");
assertTest($box->isOpenable(), "Box is recognized as openable");
assertTest(!$box->isOpen(), "Box is initially closed (open=0)");
assertTest(empty($box->getContents(true)), "Box contents are concealed when box is closed");

// Test Player using GameEngine executeCommandAction for 'open box'
$pOpenTester = new \Dimx\Player($w2, 'BoxTester', 'p_box_1');
$pOpenTester->move($spiaggia);
$w2Engine = new \Dimx\GameEngine($pm, 'w2_test', $dxwFile);
// Switch panel to default so open/close commands are allowed
$w2->defaultPanel = \Dimx\Panel::createDefaultPanel();
$pOpenTester->setPanel($w2->defaultPanel);

// Process 'open box'
$w2Engine->executeCommandAction($w2, $pOpenTester, 'open', '', 'box');
assertTest($box->isOpen(), "Box is now open after 'open box' command");
assertTest((int)$box->getProperty('open') === 1, "Box property 'open' equals 1");
$boxMessages = $pOpenTester->drainConsole();
assertTest(str_contains(implode(' ', $boxMessages), "You opened"), "Player receives confirmation message 'You opened'");
assertTest(!empty($box->getContents(true)), "Box contents (apple) are revealed after opening");

// Process 'close box'
$w2Engine->executeCommandAction($w2, $pOpenTester, 'close', '', 'box');
assertTest(!$box->isOpen(), "Box is closed after 'close box' command");
assertTest((int)$box->getProperty('open') === 0, "Box property 'open' equals 0");
$closeMessages = $pOpenTester->drainConsole();
assertTest(str_contains(implode(' ', $closeMessages), "You closed"), "Player receives confirmation message 'You closed'");

// Test SmallBasic script instructions 'Open box' and 'Close box' via ActionsRunner
$scriptRunner = new \Dimx\ActionsRunner($w2, $box, $pOpenTester, $box);
$scriptRunner->run("Open box");
assertTest($box->isOpen(), "ActionsRunner 'Open box' successfully opened the box");
$scriptRunner->run("Close box");
assertTest(!$box->isOpen(), "ActionsRunner 'Close box' successfully closed the box");
}

// -------------------------------------------------------------
// Test 17: Testing World 2 Full Flow: Look at Closed Box, Use Switch in Bungalow, Open Box & Pick Apple...
// -------------------------------------------------------------
if (shouldRun(17)) {
    echo "\n17. Testing World 2 Full Flow: Look at Closed Box, Use Switch in Bungalow, Open Box & Pick Apple...\n";

// Fresh engine & world 2 instance
$w2FlowWorld = $loader->load($dxwFile, 'w2_flow_world');
$w2FlowEngine = new \Dimx\GameEngine($pm, 'w2_flow', $dxwFile);
// Player enters at spiaggia
$pFlow = new \Dimx\Player($w2FlowWorld, 'FlowHero', 'p_flow_1');
$pFlow->setPanel($w2FlowWorld->defaultPanel ?? \Dimx\Panel::createDefaultPanel());
$spiaggiaRoom = $w2FlowWorld->getRoom('spiaggia');
$pFlow->move($spiaggiaRoom);

$flowBox = $spiaggiaRoom->contents['box'] ?? null;
assertTest($flowBox instanceof \Dimx\Item, "Spiaggia contains 'box' item");
assertTest($flowBox->isOpenable(), "Box is recognized as openable");
assertTest(!$flowBox->isOpen(), "Box is initially closed");

// 1. Look at box: verify game engine prints that the box is closed
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'look', '', 'box');
$lookBoxMsgs = implode(' ', $pFlow->drainConsole());
assertTest(
    str_contains(strtolower($lookBoxMsgs), 'box is closed') || str_contains(strtolower($lookBoxMsgs), 'is closed'),
    "Game engine prints that box is closed when looked at: '{$lookBoxMsgs}'"
);
$evalBoxDesc = $flowBox->evalDescription($pFlow);
assertTest(
    str_contains(strtolower($evalBoxDesc), 'is closed'),
    "AdvObject::evalDescription() includes 'is closed' hint: '{$evalBoxDesc}'"
);

// Render in UIhtml: verify Display DIV (#display) console output formats line break before 'a cardboard box is closed.'
ob_start();
$htmlUiEarly = new \Dimx\UIhtml($pFlow);
$htmlUiEarly->render([
    'world'     => $w2FlowWorld,
    'player'    => $pFlow,
    'room'      => $spiaggiaRoom,
    'messages'  => [$lookBoxMsgs],
    'lockError' => false,
]);
$lookBoxClosedHtml = ob_get_clean();
assertTest(
    str_contains($lookBoxClosedHtml, '<br />') && str_contains($lookBoxClosedHtml, 'a cardboard box is closed.'),
    "UIhtml console in Display DIV (#display) formats line breaks so 'a cardboard box is closed.' appears on a new line"
);

// 2. Move to bungalow room: go U (to rocca), then go E (to bungalow)
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'go', 'U', '');
assertTest($pFlow->getRoom()?->id === 'rocca', "Move 'go U' took player to 'rocca'");
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'go', 'E', '');
assertTest($pFlow->getRoom()?->id === 'bungalow', "Move 'go E' took player to 'bungalow'");

// 3. Use the switch in bungalow: triggers switch.onUse
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'use', '', 'switch');
$useMsgs = implode(' ', $pFlow->drainConsole());
assertTest((int)$w2FlowWorld->mode === 1, "switch.onUse set \$WORLD.mode = 1");
assertTest(!$flowBox->isOpen(), "switch.onUse ensured box.open = 0");
$appleItem = $w2FlowWorld->getItem('apple');
assertTest($appleItem !== null, "World 2 defines 'apple' item");
assertTest($appleItem->container === $flowBox, "switch.onUse moved apple inside box");

// 4. Return to beach room: go W (to rocca), then go D (to spiaggia)
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'go', 'W', '');
assertTest($pFlow->getRoom()?->id === 'rocca', "Move 'go W' took player back to 'rocca'");
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'go', 'D', '');
assertTest($pFlow->getRoom()?->id === 'spiaggia', "Move 'go D' took player back to 'spiaggia'");

// While box is closed, verify apple is concealed in bot snapshot
$botUi = new \Dimx\UIbot();
$closedSnapshot = $botUi->buildRoomSnapshot($spiaggiaRoom, $pFlow);
$closedItems = array_column($closedSnapshot['items'], 'id');
assertTest(in_array('box', $closedItems, true), "Closed snapshot lists 'box'");
assertTest(!in_array('apple', $closedItems, true), "Closed snapshot conceals 'apple'");

// 5. Open the box
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'open', '', 'box');
assertTest($flowBox->isOpen(), "Box is now open after 'open box'");
$openBoxMsgsList = $pFlow->drainConsole();
$openBoxMsgs = implode(' ', $openBoxMsgsList);
assertTest(str_contains($openBoxMsgs, "You opened"), "Player receives open confirmation: '{$openBoxMsgs}'");
assertTest(str_contains($openBoxMsgs, "Containing:"), "Open output includes 'Containing:'");
assertTest(str_contains($openBoxMsgs, "icoMela.gif"), "Containing message includes icon for apple");
assertTest(str_contains($openBoxMsgs, 'data-obj-id="apple"'), "Containing message includes data-obj-id='apple'");

// 6. Direct contents of box displayed on screen with clickable icon
// a) UIhtml rendering
ob_start();
$htmlUi = new \Dimx\UIhtml($pFlow);
$htmlUi->render([
    'world'     => $w2FlowWorld,
    'player'    => $pFlow,
    'room'      => $spiaggiaRoom,
    'messages'  => $openBoxMsgsList,
    'lockError' => false,
]);
$spiaggiaHtml = ob_get_clean();

// Contained items must NOT appear in the room items list in Ctrls (#ctrls) / Dashboard (#dashboard)
$itemsListStart = strpos($spiaggiaHtml, 'dimx-section-title" style="color:#38bdf8">Items</div>');
$invListStart = strpos($spiaggiaHtml, '🎒 Inventory</div>');
$itemsListSection = ($itemsListStart !== false && $invListStart !== false)
    ? substr($spiaggiaHtml, $itemsListStart, $invListStart - $itemsListStart)
    : '';
assertTest(
    !str_contains($itemsListSection, 'an apple') && !str_contains($itemsListSection, 'data-obj-id="apple"'),
    "Contained object 'apple' does NOT appear in the room items list"
);
assertTest(
    !str_contains($itemsListSection, '(open)') && !str_contains($itemsListSection, '(closed)'),
    "Items list in Dashboard (#dashboard) omits (open)/(closed) status as requested"
);

// Look at box in UIhtml: verify Display DIV (#display) console output formats line break before 'a cardboard box is open.'
ob_start();
$htmlUi->render([
    'world'     => $w2FlowWorld,
    'player'    => $pFlow,
    'room'      => $spiaggiaRoom,
    'messages'  => ["<b>a cardboard box</b>: " . $flowBox->evalDescription($pFlow)],
    'lockError' => false,
]);
$lookBoxHtml = ob_get_clean();
assertTest(
    str_contains($lookBoxHtml, '<br />') && str_contains($lookBoxHtml, 'a cardboard box is open.'),
    "UIhtml console in Display DIV (#display) formats line breaks so 'a cardboard box is open.' appears on a new line"
);

// Contained items appear directly after/below open message in console
assertTest(str_contains($spiaggiaHtml, 'dimx-console'), "UIhtml includes console");
assertTest(str_contains($spiaggiaHtml, 'Containing:'), "UIhtml console displays 'Containing:' below open message");
assertTest(str_contains($spiaggiaHtml, 'data-obj-id="apple"'), "UIhtml displays apple with data-obj-id='apple'");
assertTest(str_contains($spiaggiaHtml, 'data-obj-type="i"'), "UIhtml displays apple with data-obj-type='i'");
assertTest(str_contains($spiaggiaHtml, 'onclick="clickObject(this)"'), "UIhtml displays apple with clickable onclick handler");
assertTest(str_contains($spiaggiaHtml, 'icoMela.gif'), "UIhtml displays clickable icon for apple (icoMela.gif)");
assertTest(str_contains($spiaggiaHtml, 'an apple'), "UIhtml displays name 'an apple'");
assertTest(str_contains($spiaggiaHtml, "\$(document).on('click', '.dimx-onscreen-obj, [data-obj-id]'"), "UIhtml includes delegated point-and-click handler for objects anywhere including Ctrls (#ctrls)");

// b) Bot UIs: bots can see apple item id
$openSnapshot = $botUi->buildRoomSnapshot($spiaggiaRoom, $pFlow);
$openItems = array_column($openSnapshot['items'], 'id');
assertTest(in_array('apple', $openItems, true), "Bot UI snapshot reveals 'apple' inside open box");

$jsonUiFlow = new \Dimx\UIjson();
$jsonSnapshot = $jsonUiFlow->buildRoomSnapshot($spiaggiaRoom, $pFlow);
$jsonItemIds = array_column($jsonSnapshot['items'], 'id');
assertTest(in_array('apple', $jsonItemIds, true), "UIjson snapshot reveals 'apple' inside open box");

// 7. Pick apple via PICK command/button using its ID
$w2FlowEngine->executeCommandAction($w2FlowWorld, $pFlow, 'pick', '', 'apple');
$pickMsgs = implode(' ', $pFlow->drainConsole());
assertTest(str_contains($pickMsgs, "You picked up"), "Player receives pickup confirmation: '{$pickMsgs}'");
assertTest($appleItem->container === $pFlow, "Apple is now carried by player in inventory");
assertTest(!isset($flowBox->contents['apple']), "Apple is no longer inside box");
assertTest($w2FlowWorld->defaultPanel?->id === 'chat' || $pFlow->getPanel()?->id === 'chat', "apple.whenPicked triggered Goal and switched panel to 'chat'");

// Verify UIhtml render with item in inventory does not trigger Undefined variable $activePanel warning
ob_start();
$htmlUiAfterPick = new \Dimx\UIhtml($pFlow);
$htmlUiAfterPick->render([
    'world'     => $w2FlowWorld,
    'player'    => $pFlow,
    'room'      => $spiaggiaRoom,
    'messages'  => $pickMsgs ? [$pickMsgs] : [],
    'lockError' => false,
]);
$htmlAfterPick = ob_get_clean();
assertTest(!str_contains($htmlAfterPick, 'Undefined variable $activePanel'), "UIhtml renders with items in inventory without 'Undefined variable \$activePanel' warning");
assertTest(str_contains($htmlAfterPick, '🎒 Inventory'), "UIhtml renders inventory section");
assertTest(str_contains($htmlAfterPick, 'an apple'), "UIhtml renders 'an apple' in inventory section");
assertTest(str_contains($htmlAfterPick, 'data-obj-id="apple"'), "UIhtml inventory renders apple as on-screen object with data-obj-id='apple'");
assertTest(!str_contains($htmlAfterPick, 'dimx-mini-btn'), "UIhtml inventory omits inline 'Use' and 'Drop' buttons beside carried items");

// Verify UIbot render with item in inventory renders cleanly without errors
ob_start();
$uiBot->render([
    'world'     => $w2FlowWorld,
    'player'    => $pFlow,
    'room'      => $spiaggiaRoom,
    'messages'  => $pickMsgs ? [$pickMsgs] : [],
    'lockError' => false,
]);
$botAfterPickRaw = ob_get_clean();
$botAfterPick = json_decode($botAfterPickRaw, true);
assertTest(($botAfterPick['status'] ?? '') === 'ok', "UIbot renders status 'ok' after game completion");
assertTest(is_array($botAfterPick['commands'] ?? null), "UIbot payload contains commands list");
assertTest(!str_contains($botAfterPickRaw, 'Warning'), "UIbot output contains no PHP warnings");
assertTest(!str_contains($botAfterPickRaw, 'activePanel'), "UIbot output contains no activePanel errors");

// 8. Double-tap PickUp in UIhtml: pick(*,) picks up all visible, pickable items on the floor that fit capacity
$paWorld = new \Dimx\World('pick_all_test', 'Pick All Test');
$paRoom = new \Dimx\Room($paWorld, 'Cave Floor', 'cave_floor', 'A rocky floor.');
$paWorld->addRoom($paRoom);
$paEngine = new \Dimx\GameEngine($pm, 'pick_all_test');
$paPlayer = new \Dimx\Player($paWorld, 'FloorPicker', 'p_pa_1');
$paPlayer->capacity = 5;
$paPlayer->move($paRoom);
$paWorld->addPlayer($paPlayer);

$paSword = new \Dimx\Item($paWorld, 'Iron Sword', 'pa_sword', '', null, 'pickable=1,volume=3');
$paSword->move($paRoom);
$paWorld->addItem($paSword);

$paBoulder = new \Dimx\Item($paWorld, 'Heavy Boulder', 'pa_boulder', '', null, 'pickable=1,volume=4');
$paBoulder->move($paRoom);
$paWorld->addItem($paBoulder);

$paCoin = new \Dimx\Item($paWorld, 'Gold Coin', 'pa_coin', '', null, 'pickable=1,volume=1');
$paCoin->move($paRoom);
$paWorld->addItem($paCoin);

$paHiddenKey = new \Dimx\Item($paWorld, 'Secret Key', 'pa_hkey', '', null, 'pickable=1,hidden=1,volume=1');
$paHiddenKey->move($paRoom);
$paWorld->addItem($paHiddenKey);

$paStatue = new \Dimx\Item($paWorld, 'Stone Statue', 'pa_statue', '', null, 'pickable=0,volume=1');
$paStatue->move($paRoom);
$paWorld->addItem($paStatue);

$paNpc = new \Dimx\Character($paWorld, 'Cave Bat', 'pa_bat');
$paNpc->move($paRoom);
$paWorld->addCharacter($paNpc);

$paPlayer->drainConsole();
$paEngine->executeCommandAction($paWorld, $paPlayer, 'pick', '*', '');
$paMsgs = implode(' | ', $paPlayer->drainConsole());

assertTest($paSword->container === $paPlayer, "pick(*,) picked up Iron Sword (volume 3, remaining space 2)");
assertTest($paBoulder->container === $paRoom, "pick(*,) skipped Heavy Boulder (volume 4 > remaining space 2)");
assertTest($paCoin->container === $paPlayer, "pick(*,) still picked up Gold Coin (volume 1 <= remaining space 2)");
assertTest($paHiddenKey->container === $paRoom, "pick(*,) skipped hidden item Secret Key");
assertTest($paStatue->container === $paRoom, "pick(*,) skipped non-pickable Stone Statue");
assertTest(!str_contains($paMsgs, 'no longer available'), "pick(*,) does not emit 'The item is no longer available.'");
assertTest(!str_contains($paMsgs, "It's hidden"), "pick(*,) does not reveal hidden items");
assertTest(!str_contains($paMsgs, 'Could not take with me'), "pick(*,) does not spam non-pickable errors");
assertTest(!str_contains($paMsgs, 'inventory full'), "pick(*,) does not spam inventory full errors");
}

// -------------------------------------------------------------
// Test 18: Speak Instruction Behavior and Default Speaker ("A voice...")
// -------------------------------------------------------------
if (shouldRun(18)) {
    echo "\n18. Testing Speak Instruction Behavior & Inanimate Object Fallback...\n";

// In world 2, travel to bungalow and look at the switch:
// switch.onLook executes: Speak "USE this switch to start a new game!"
// Because 'switch' is an Item and not a Character, speaker must NOT be 'a switch' or 'switch'.
// The speaker must fall back to the default system voice ("a voice...").
$w2SpeakWorld = $loader->load($dxwFile, 'w2_speak_test');
$w2SpeakEngine = new \Dimx\GameEngine($pm, 'w2_speak', $dxwFile);
$pSpeak = new \Dimx\Player($w2SpeakWorld, 'SpeakTester', 'p_speak_1');
$pSpeak->move($w2SpeakWorld->getRoom('spiaggia'));
$w2SpeakWorld->addPlayer($pSpeak);

$w2SpeakEngine->executeCommandAction($w2SpeakWorld, $pSpeak, 'go', 'U', '');
$w2SpeakEngine->executeCommandAction($w2SpeakWorld, $pSpeak, 'go', 'E', '');
assertTest($pSpeak->getRoom()?->id === 'bungalow', "Player travelled to bungalow");

// Clear existing chat queue
$w2SpeakWorld->chatQueue = [];

// Player looks at the switch
$w2SpeakEngine->executeCommandAction($w2SpeakWorld, $pSpeak, 'look', '', 'switch');
$switchChat = $w2SpeakWorld->chatQueue;

assertTest(!empty($switchChat), "switch.onLook Speak emitted a chat message");
$firstChat = $switchChat[0] ?? [];
assertTest(
    ($firstChat['sender'] ?? '') !== 'a switch' && ($firstChat['sender'] ?? '') !== 'switch',
    "Phrase is NOT spoken by the switch itself ('{$firstChat['sender']}')"
);
assertTest(
    ($firstChat['sender'] ?? '') === 'a voice',
    "Phrase is spoken by default system character 'a voice' ('{$firstChat['sender']}')"
);
assertTest(
    ($firstChat['recipient'] ?? null) === 'SpeakTester',
    "Phrase is delivered to the player (\$AGENT 'SpeakTester')"
);
assertTest(
    ($firstChat['text'] ?? '') === 'USE this switch to start a new game!',
    "Phrase text matches 'USE this switch to start a new game!': '{$firstChat['text']}'"
);

// Dialogue sequence test on surfer:
// surfer.onLook has 2 messages:
// 1) "Hey, why the hell you are staring at me?"
// 2) "Please look elsewhere!"
$pSpeak->move($w2SpeakWorld->getRoom('spiaggia'));
$w2SpeakWorld->chatQueue = [];
$w2SpeakEngine->executeCommandAction($w2SpeakWorld, $pSpeak, 'look', '', 'surfer');
$surferChat1 = end($w2SpeakWorld->chatQueue);
assertTest(($surferChat1['sender'] ?? '') === 'a surfer', "Surfer speaks as 'a surfer' (Character)");
assertTest(
    ($surferChat1['text'] ?? '') === 'Hey, why the hell you are staring at me?',
    "First interaction selects first phrase: '{$surferChat1['text']}'"
);

// Second interaction with surfer
$w2SpeakEngine->executeCommandAction($w2SpeakWorld, $pSpeak, 'look', '', 'surfer');
$surferChat2 = end($w2SpeakWorld->chatQueue);
assertTest(
    ($surferChat2['text'] ?? '') === 'Please look elsewhere!',
    "Second interaction selects second phrase in sequence: '{$surferChat2['text']}'"
);

// Third interaction wraps around
$w2SpeakEngine->executeCommandAction($w2SpeakWorld, $pSpeak, 'look', '', 'surfer');
$surferChat3 = end($w2SpeakWorld->chatQueue);
assertTest(
    ($surferChat3['text'] ?? '') === 'Hey, why the hell you are staring at me?',
    "Third interaction wraps around to first phrase: '{$surferChat3['text']}'"
);

// Verify debug.log output for Speak instructions (mimicking Java ActionsRunner)
$debugLogPath = dirname(__FILE__) . '/debug.log';
if (file_exists($debugLogPath)) {
    $debugContent = file_get_contents($debugLogPath);
    assertTest(
        str_contains($debugContent, 'Warning: invalid speaker: switch'),
        "debug.log contains 'Warning: invalid speaker: switch'"
    );
    assertTest(
        str_contains($debugContent, 'Speaking parameter #2 to') && str_contains($debugContent, 'USE this switch to start a new game!'),
        "debug.log contains 'Speaking parameter #2 to ...: USE this switch to start a new game!'"
    );
    assertTest(
        str_contains($debugContent, 'Speaking parameter #3 to') && str_contains($debugContent, 'Please look elsewhere!'),
        "debug.log contains sequential 'Speaking parameter #3 to ...: Please look elsewhere!'"
    );
}

// INTERPHONE (0 / 1 / 2) cross-room and vehicle chat delivery tests
$ipLoader = new \Dimx\DxwLoader();
$ipW0 = $ipLoader->parse("WORLD\nNAME IP0\nINTERPHONE 0\nROOMS\nROOM r1\nNAME R1\nROOM r2\nNAME R2\nEND_ROOMS\nEND_WORLD", 'ip0.dxw');
$ipW1 = $ipLoader->parse("WORLD\nNAME IP1\nINTERPHONE 1\nROOMS\nROOM r1\nNAME R1\nROOM r2\nNAME R2\nEND_ROOMS\nEND_WORLD", 'ip1.dxw');
$ipW2 = $ipLoader->parse("WORLD\nNAME IP2\nINTERPHONE 2\nROOMS\nROOM r1\nNAME R1\nROOM r2\nNAME R2\nEND_ROOMS\nEND_WORLD", 'ip2.dxw');
assertTest($ipW0->interphone === 0 && $ipW0->getProperty('interphone') === 0, "DxwLoader parses INTERPHONE 0");
assertTest($ipW1->interphone === 1 && $ipW1->getProperty('interphone') === 1, "DxwLoader parses INTERPHONE 1");
assertTest($ipW2->interphone === 2 && $ipW2->getProperty('interphone') === 2, "DxwLoader parses INTERPHONE 2");

$ipEng = new \Dimx\GameEngine($pm, 'ip_test', $dxwFile);
$ipRoomA = $ipW1->getRoom('r1');
$ipRoomB = $ipW1->getRoom('r2');
$ipCar = new \Dimx\Item($ipW1, 'Car', 'v_car', '', null, 'capacity=100,type=vehicle', 100);
$ipCar->move($ipRoomA, false);
$ipW1->addItem($ipCar);

$pSpeaker  = new \Dimx\Player($ipW1, 'Alice', 'p_ip_1');
$pSameRoom = new \Dimx\Player($ipW1, 'Bob', 'p_ip_2');
$pOtherRm  = new \Dimx\Player($ipW1, 'Carol', 'p_ip_3');
$pInCar    = new \Dimx\Player($ipW1, 'Dave', 'p_ip_4');
$pSpeaker->move($ipRoomA, false);
$pSameRoom->move($ipRoomA, false);
$pOtherRm->move($ipRoomB, false);
$pInCar->move($ipCar, false);
$ipW1->addPlayer($pSpeaker);
$ipW1->addPlayer($pSameRoom);
$ipW1->addPlayer($pOtherRm);
$ipW1->addPlayer($pInCar);

// INTERPHONE = 1 from a Room: reaches players in other rooms as well
$pSameRoom->messagesQueue = [];
$pOtherRm->messagesQueue = [];
$pInCar->messagesQueue = [];
$ipEng->executeCommandAction($ipW1, $pSpeaker, 'say', 'Hello world!', '*');
assertTest(
    count($pSameRoom->messagesQueue) === 1 && ($pSameRoom->messagesQueue[0]['text'] ?? '') === 'Hello world!',
    "INTERPHONE 1 (room): player in same room receives spoken-aloud message"
);
assertTest(
    count($pOtherRm->messagesQueue) === 1 && ($pOtherRm->messagesQueue[0]['text'] ?? '') === 'Hello world!',
    "INTERPHONE 1 (room): player in DIFFERENT room receives spoken-aloud message"
);

// INTERPHONE = 1 from inside a Vehicle: vehicle privacy (only passengers inside the vehicle hear it)
$pSpeaker->move($ipCar, false);
$pSameRoom->messagesQueue = [];
$pOtherRm->messagesQueue = [];
$pInCar->messagesQueue = [];
$ipEng->executeCommandAction($ipW1, $pSpeaker, 'say', 'Secret in car', '*');
assertTest(
    count($pInCar->messagesQueue) === 1 && ($pInCar->messagesQueue[0]['text'] ?? '') === 'Secret in car',
    "INTERPHONE 1 (vehicle): fellow passenger in vehicle receives message"
);
assertTest(
    count($pSameRoom->messagesQueue) === 0 && count($pOtherRm->messagesQueue) === 0,
    "INTERPHONE 1 (vehicle): players outside vehicle do NOT receive private vehicle speech"
);

// INTERPHONE = 2 from inside a Vehicle: global broadcast reaches everyone
$ipW1->setProperty('interphone', 2);
assertTest($ipW1->interphone === 2, "World::setProperty('interphone', 2) syncs World::\$interphone");
$pSameRoom->messagesQueue = [];
$pOtherRm->messagesQueue = [];
$pInCar->messagesQueue = [];
$ipEng->executeCommandAction($ipW1, $pSpeaker, 'say', 'Global from car', '*');
assertTest(
    count($pOtherRm->messagesQueue) === 1 && ($pOtherRm->messagesQueue[0]['text'] ?? '') === 'Global from car'
        && count($pInCar->messagesQueue) === 1,
    "INTERPHONE 2 (vehicle): global broadcast reaches players in other rooms and vehicle"
);

// INTERPHONE = 0 from a Room: strictly current room only
$pSpeaker->move($ipRoomA, false);
$ipW1->setProperty('interphone', 0);
$pSameRoom->messagesQueue = [];
$pOtherRm->messagesQueue = [];
$ipEng->executeCommandAction($ipW1, $pSpeaker, 'say', 'Local room only', '*');
assertTest(
    count($pSameRoom->messagesQueue) === 1 && ($pSameRoom->messagesQueue[0]['text'] ?? '') === 'Local room only',
    "INTERPHONE 0 (room): player in same room receives message"
);
assertTest(
    count($pOtherRm->messagesQueue) === 0,
    "INTERPHONE 0 (room): player in DIFFERENT room does NOT receive message"
);
}

// --------------------------------------------------------------------------
// 19. UIhtml Smartphone Portrait / Vertical Layout (*, 35%, 15%)
// --------------------------------------------------------------------------
if (shouldRun(19)) {
    echo "\n19. Testing UIhtml Smartphone Portrait / Vertical Layout (*, 35%, 15%)...\n";

    $testWorld = new \Dimx\World('test_mobile_world', 'Mobile World');
    $testRoom = new \Dimx\Room($testWorld, 'mobile_test_room', 'Test Room');

    $pMobile = new Player($testWorld, 'MobileUser');
    $pMobile->screenWidth = 390;
    $pMobile->screenHeight = 844;
    $pMobile->isPortrait = ($pMobile->screenWidth < $pMobile->screenHeight);

    ob_start();
    $uiMobile = new \Dimx\UIhtml($pMobile);
    $uiMobile->render([
        'world'     => $testWorld,
        'player'    => $pMobile,
        'room'      => $testRoom,
        'messages'  => [],
        'lockError' => false,
    ]);
    $mobileHtml = ob_get_clean();

    assertTest($pMobile->isPortrait === true, "Player isPortrait is true when screenWidth < screenHeight (390 < 844)");
    assertTest(str_contains($mobileHtml, 'dimx-root dimx-portrait'), "UIhtml renders 'dimx-root dimx-portrait' class when in portrait mode");
    assertTest(str_contains($mobileHtml, '.dimx-portrait #ctrls'), "UIhtml CSS defines .dimx-portrait #ctrls");
    assertTest(str_contains($mobileHtml, '33vh'), "UIhtml CSS specifies 33vh height for Ctrls (#ctrls) in portrait");
    assertTest(str_contains($mobileHtml, '18vh'), "UIhtml CSS specifies 18vh height for Msgs (#msgs) in portrait");
    assertTest(
        preg_match('/\.dimx-portrait\s+#scene\s*\{[^}]*overflow-y:\s*auto/s', $mobileHtml) === 1,
        "UIhtml CSS makes #scene vertically scrollable (overflow-y: auto) in portrait"
    );
    assertTest(str_contains($mobileHtml, '.dimx-portrait .dimx-inner-row') && str_contains($mobileHtml, 'flex-direction: row'), "UIhtml CSS preserves row disposition for Display DIV (#display) and Dashboard (#dashboard) in portrait");
    assertTest(str_contains($mobileHtml, '.dimx-portrait #display'), "UIhtml CSS styles Display DIV (#display) in portrait at left");
    assertTest(str_contains($mobileHtml, '.dimx-portrait #dashboard'), "UIhtml CSS styles Dashboard (#dashboard) in portrait at right");
    assertTest(str_contains($mobileHtml, '@media (orientation: portrait)'), "UIhtml CSS includes responsive @media (orientation: portrait)");

    // Test landscape player does not get dimx-portrait class on root
    $pDesktop = new Player($testWorld, 'DesktopUser');
    $pDesktop->screenWidth = 1366;
    $pDesktop->screenHeight = 768;
    $pDesktop->isPortrait = ($pDesktop->screenWidth < $pDesktop->screenHeight);

    ob_start();
    $uiDesktop = new \Dimx\UIhtml($pDesktop);
    $uiDesktop->render([
        'world'     => $testWorld,
        'player'    => $pDesktop,
        'room'      => $testRoom,
        'messages'  => [],
        'lockError' => false,
    ]);
    $desktopHtml = ob_get_clean();

    assertTest($pDesktop->isPortrait === false, "Player isPortrait is false when screenWidth > screenHeight (1366 > 768)");
    assertTest(!str_contains($desktopHtml, 'dimx-root dimx-portrait'), "UIhtml root does not have dimx-portrait class in landscape");
}

// --------------------------------------------------------------------------
// 20. Messages Box (Msgs / #msgs), popmsg Command & Per-Player Incoming Message Queue
// --------------------------------------------------------------------------
if (shouldRun(20)) {
    echo "\n20. Testing Messages Box (Msgs / #msgs), popmsg Command & Per-Player Incoming Message Queue...\n";

    $msgWorld = new \Dimx\World('msg_test_world', 'Message Test World');
    $roomLounge = new \Dimx\Room($msgWorld, 'The Lounge', 'lounge');
    $msgWorld->addRoom($roomLounge);
    $roomGarden = new \Dimx\Room($msgWorld, 'The Garden', 'garden');
    $msgWorld->addRoom($roomGarden);

    // 1. Queue is empty upon connection
    $pA = new Player($msgWorld, 'PlayerA', 'p_msg_a');
    $pA->move($roomLounge);
    $msgWorld->addPlayer($pA);

    $pB = new Player($msgWorld, 'PlayerB', 'p_msg_b');
    $pB->move($roomLounge);
    $msgWorld->addPlayer($pB);

    $pC = new Player($msgWorld, 'PlayerC', 'p_msg_c');
    $pC->move($roomGarden);
    $msgWorld->addPlayer($pC);

    assertTest(count($pA->getMessages()) === 0, "PlayerA message queue is empty upon connection");
    assertTest(count($pB->getMessages()) === 0, "PlayerB message queue is empty upon connection");
    assertTest(count($pC->getMessages()) === 0, "PlayerC message queue is empty upon connection");

    // 2. Pre-spawn message: spoken before PlayerD spawns
    $msgWorld->postChatMessage('Oracle', 'Old ancient whisper from centuries ago');
    assertTest(count($pA->getMessages()) === 1, "PlayerA received the world broadcast");

    $pD = new Player($msgWorld, 'PlayerD', 'p_msg_d');
    $pD->move($roomLounge);
    $msgWorld->addPlayer($pD);
    assertTest(count($pD->getMessages()) === 0, "PlayerD spawned later and does NOT see messages said before spawn");

    // 3. Spoken to all players in a specific room
    $msgWorld->postChatMessage('LoungeMaster', 'Drinks are on the house in the lounge!', null, 'lounge');
    $msgsA = $pA->getMessages();
    $msgsB = $pB->getMessages();
    $msgsC = $pC->getMessages();
    $msgsD = $pD->getMessages();

    assertTest(end($msgsA)['text'] === 'Drinks are on the house in the lounge!', "PlayerA in lounge received room broadcast");
    assertTest(end($msgsB)['text'] === 'Drinks are on the house in the lounge!', "PlayerB in lounge received room broadcast");
    assertTest(end($msgsD)['text'] === 'Drinks are on the house in the lounge!', "PlayerD in lounge received room broadcast");
    assertTest(count($msgsC) === 1 && $msgsC[0]['text'] === 'Old ancient whisper from centuries ago', "PlayerC in garden did NOT receive lounge room broadcast");

    // 4. Trimming to GUI.MSGLISTSIZE (default 3, or custom value when configured)
    for ($i = 1; $i <= 5; $i++) {
        $pA->deliverMessage('Announcer', "Default msg {$i}", "def_{$i}");
    }
    $queueDefault = $pA->getMessages();
    assertTest(count($queueDefault) === 3, "Queue defaults to MSGLISTSIZE=3 when unset");
    assertTest($queueDefault[0]['text'] === 'Default msg 3', "Default cap discards oldest messages (first is now Default msg 3)");
    assertTest(end($queueDefault)['text'] === 'Default msg 5', "Most recent message is Default msg 5");

    // 4b. Custom GUI.MSGLISTSIZE parsed by DxwLoader (both space and '=' syntax)
    $loaderMsg = new \Dimx\DxwLoader();
    $wMsgSpace = $loaderMsg->parse("WORLD\nNAME T1\nGUI\nMSGLISTSIZE 5\nEND_GUI\nEND_WORLD", 'msgl1.dxw');
    $wMsgEq    = $loaderMsg->parse("WORLD\nNAME T2\nGUI\nMSGLISTSIZE = 5\nEND_GUI\nEND_WORLD", 'msgl2.dxw');
    $wMsgNone  = $loaderMsg->parse("WORLD\nNAME T3\nEND_WORLD", 'msgl3.dxw');
    assertTest($wMsgSpace->getMsgListSize() === 5, "DxwLoader parses 'MSGLISTSIZE 5'");
    assertTest($wMsgEq->getMsgListSize() === 5, "DxwLoader parses 'MSGLISTSIZE = 5'");
    assertTest($wMsgNone->getMsgListSize() === 3, "World::getMsgListSize() defaults to 3 when omitted");

    // 4c. Set custom MSGLISTSIZE=5 on $msgWorld and verify trimming + popmsg
    $msgWorld->setProperty('msgListSize', 5);
    $pA->messagesQueue = [];
    for ($i = 1; $i <= 8; $i++) {
        $pA->deliverMessage('Announcer', "Message number {$i}", "id_{$i}");
    }
    $queueA = $pA->getMessages();
    assertTest(count($queueA) === 5, "Queue is capped at configured MSGLISTSIZE=5");
    assertTest($queueA[0]['text'] === 'Message number 4', "Oldest messages 1-3 were discarded (first message is now number 4)");
    assertTest(end($queueA)['text'] === 'Message number 8', "Most recent message is number 8 (arrival order maintained)");

    // 5. popmsg command discards / deletes the message from the player's queue
    $engine = new GameEngine($pm ?? null, 'msg_test_world');
    $targetPopId = $queueA[0]['id']; // "id_4"
    $engine->executeCommandAction($msgWorld, $pA, 'popmsg', $targetPopId, '');

    $queueAfterPop = $pA->getMessages();
    assertTest(count($queueAfterPop) === 4, "popmsg reduced message queue count from 5 to 4");
    assertTest($queueAfterPop[0]['id'] !== $targetPopId, "Target message '{$targetPopId}' was completely removed from the queue");

    // 6. UIhtml rendering with clickable '✕' before each message
    ob_start();
    $ui = new \Dimx\UIhtml($pA);
    $ui->render([
        'world'     => $msgWorld,
        'player'    => $pA,
        'room'      => $roomLounge,
        'messages'  => [],
        'chat'      => $pA->getMessages(),
        'lockError' => false,
    ]);
    $cellHtml = ob_get_clean();

    assertTest(str_contains($cellHtml, 'class="chat-pop-btn"'), "UIhtml renders clickable '✕' buttons with class chat-pop-btn");
    assertTest(str_contains($cellHtml, 'onclick="popMsg('), "UIhtml '✕' button calls popMsg() JavaScript handler");
    assertTest(str_contains($cellHtml, 'function popMsg('), "UIhtml script contains popMsg() implementation issuing cmd=popmsg");
    assertTest(str_contains($cellHtml, 'cmd=popmsg'), "UIhtml script sends cmd=popmsg to engine");
    assertTest(str_contains($cellHtml, '#101040') && str_contains($cellHtml, ':nth-child(odd)'), "UIhtml styles odd message lines with #101040");
    assertTest(str_contains($cellHtml, '#313161') && str_contains($cellHtml, ':nth-child(even)'), "UIhtml styles even message lines with #313161");
    assertTest(!str_contains($cellHtml, 'chat-line-time'), "UIhtml omits timestamp from message box lines");

    // 7. HTML tags in messages (e.g. Goal: <b>Cris</b> has reached the goal!) are rendered without escaping in #msgs
    $pA->deliverMessage('a voice...', '<b>Cris</b> has reached the goal!', 'id_goal_1');
    ob_start();
    $ui->render([
        'world'     => $msgWorld,
        'player'    => $pA,
        'room'      => $roomLounge,
        'messages'  => [],
        'chat'      => $pA->getMessages(),
        'lockError' => false,
    ]);
    $htmlWithGoal = ob_get_clean();
    assertTest(str_contains($htmlWithGoal, '<b>Cris</b> has reached the goal!'), "UIhtml renders <b> HTML tags unescaped in #msgs");
    assertTest(!str_contains($htmlWithGoal, '&lt;b&gt;Cris&lt;/b&gt;'), "UIhtml does NOT escape HTML tags to &lt;b&gt; in #msgs");
    assertTest(str_contains($htmlWithGoal, '+ (msg.text || \'\')'), "UIhtml JS chat poller inserts msg.text without escHtml()");
}

// -------------------------------------------------------------
// Test 21: Testing ROOM DEFAULT Directive & Player Initial Spawn Room Resolution...
// -------------------------------------------------------------
if (shouldRun(22)) {
    echo "\n22. " . $sections[22]['title'] . "\n";
    $executedSections[] = 22;

    $testShowWorldId = 'test_showmode_' . bin2hex(random_bytes(4));
    $showEngine = new GameEngine($pm, $testShowWorldId, null, $baseUrl);
    $showWorld = $showEngine->loadOrSeedWorld();

    // Verify basic class defaults
    $npcChar = new \Dimx\Character($showWorld, 'TestNPC', 'test_npc', 'A test character');
    assertTest($npcChar->showmode === \Dimx\AdvObject::SHOW_ONSCREEN, "Character instance defaults to showmode SHOW_ONSCREEN (1)");
    assertTest($npcChar->getProperty('showmode') === 1, "Character getProperty('showmode') returns 1");

    $playerObj = new \Dimx\Player($showWorld, 'TestPlayerOne', 'p_test_1', 'Adventurer');
    assertTest($playerObj->showmode === \Dimx\AdvObject::SHOW_ONSCREEN, "Player instance defaults to showmode SHOW_ONSCREEN (1)");
    assertTest($playerObj->getProperty('showmode') === 1, "Player getProperty('showmode') returns 1");

    // Connect two players to the same room
    $pAlice = $showEngine->ensurePlayer($showWorld, 'AliceShowTester');
    $pBob   = $showEngine->ensurePlayer($showWorld, 'BobShowTester');
    assertTest($pAlice->showmode === \Dimx\AdvObject::SHOW_ONSCREEN, "Connected Player Alice has showmode = 1");
    assertTest($pBob->showmode === \Dimx\AdvObject::SHOW_ONSCREEN, "Connected Player Bob has showmode = 1");

    $beachRoom = $showWorld->getRoom('beach');
    $pAlice->move($beachRoom);
    $pBob->move($beachRoom);

    // Verify UIjson occupant and item snapshots expose showmode
    $jsonHandler = new \Dimx\UIjson($pAlice, $showEngine);
    $jsonSnapshot = $jsonHandler->buildRoomSnapshot($beachRoom, $pAlice);
    $bobJsonOccupant = null;
    foreach ($jsonSnapshot['occupants'] ?? [] as $occ) {
        if (($occ['name'] ?? '') === 'BobShowTester') {
            $bobJsonOccupant = $occ;
            break;
        }
    }
    assertTest($bobJsonOccupant !== null, "Alice sees Bob in UIjson room occupants");
    assertTest(array_key_exists('showmode', $bobJsonOccupant), "UIjson occupant snapshot exposes 'showmode'");
    assertTest($bobJsonOccupant['showmode'] === 1, "UIjson occupant snapshot Bob has showmode = 1 (ONSCREEN)");

    $appleJsonItem = null;
    foreach ($jsonSnapshot['items'] ?? [] as $itm) {
        if (($itm['id'] ?? '') === 'apple') {
            $appleJsonItem = $itm;
            break;
        }
    }
    if ($appleJsonItem !== null) {
        assertTest(array_key_exists('showmode', $appleJsonItem), "UIjson item snapshot exposes 'showmode'");
    }

    // Verify UIbot occupant and item snapshots DO NOT expose showmode
    $botHandler = new \Dimx\UIbot($pAlice, $showEngine);
    $botSnapshot = $botHandler->buildRoomSnapshot($beachRoom, $pAlice);
    $bobBotOccupant = null;
    foreach ($botSnapshot['occupants'] ?? [] as $occ) {
        if (($occ['name'] ?? '') === 'BobShowTester') {
            $bobBotOccupant = $occ;
            break;
        }
    }
    assertTest($bobBotOccupant !== null, "Alice sees Bob in UIbot room occupants");
    assertTest(!array_key_exists('showmode', $bobBotOccupant), "UIbot occupant snapshot omits 'showmode'");
    assertTest(!array_key_exists('showmode', $botSnapshot['items'][0] ?? []), "UIbot item snapshot omits 'showmode'");

    // Verify UIhtml rendering for onscreen player
    $htmlHandler = new \Dimx\UIhtml();
    $htmlHandler->setEngine($showEngine);
    $htmlHandler->setPlayer($pAlice);

    ob_start();
    $htmlHandler->render(['success' => true, 'world' => $showWorld, 'player' => $pAlice]);
    $htmlAliceView = ob_get_clean();

    assertTest(strpos($htmlAliceView, 'data-obj-name="BobShowTester"') !== false, "UIhtml includes BobShowTester on screen");
    assertTest(preg_match('/<img[^>]*class="[^"]*dimx-onscreen-obj[^"]*"[^>]*data-obj-name="BobShowTester"/i', $htmlAliceView) === 1, "UIhtml renders onscreen Bob as sprite on room scene");

    // Add offscreen NPC to room and verify UIhtml scene omission and Dashboard (#dashboard) People listing
    $offscreenNpc = new \Dimx\Character($showWorld, 'ShyGhost', 'shy_ghost', 'A ghost in the shadows');
    $offscreenNpc->showmode = \Dimx\AdvObject::SHOW_OFFSCREEN;
    $offscreenNpc->move($beachRoom);

    // In UIjson, offscreen NPC has showmode = 0
    $jsonSnapWithGhost = $jsonHandler->buildRoomSnapshot($beachRoom, $pAlice);
    $ghostJson = null;
    foreach ($jsonSnapWithGhost['occupants'] ?? [] as $occ) {
        if (($occ['id'] ?? '') === 'shy_ghost') {
            $ghostJson = $occ;
            break;
        }
    }
    assertTest($ghostJson !== null && $ghostJson['showmode'] === 0, "UIjson occupant ShyGhost has showmode = 0 (OFFSCREEN)");

    // In UIbot, offscreen NPC does not have showmode
    $botSnapWithGhost = $botHandler->buildRoomSnapshot($beachRoom, $pAlice);
    $ghostBot = null;
    foreach ($botSnapWithGhost['occupants'] ?? [] as $occ) {
        if (($occ['id'] ?? '') === 'shy_ghost') {
            $ghostBot = $occ;
            break;
        }
    }
    assertTest($ghostBot !== null && !array_key_exists('showmode', $ghostBot), "UIbot occupant ShyGhost omits 'showmode'");

    // In UIhtml, offscreen NPC is NOT on scene image, but is listed in Dashboard (#dashboard) People section
    ob_start();
    $htmlHandler->render(['success' => true, 'world' => $showWorld, 'player' => $pAlice]);
    $htmlWithGhost = ob_get_clean();

    assertTest(preg_match('/<img[^>]*data-obj-id="shy_ghost"[^>]*style="position:absolute/i', $htmlWithGhost) === 0, "UIhtml does NOT render offscreen character on room scene");
    assertTest(strpos($htmlWithGhost, '>People</div>') !== false, "UIhtml renders 'People' section in Dashboard (#dashboard) for offscreen characters");
    assertTest(strpos($htmlWithGhost, 'data-obj-name="ShyGhost"') !== false, "UIhtml lists ShyGhost in Dashboard (#dashboard) People section as clickable object");
}

// ----------------------------------------------------------------------------
// 23. SETS Section, RndSet Function & Initial Object Positioning (scroll3)
// ----------------------------------------------------------------------------
if (shouldRun(24)) {
    echo "\n24. Testing Room Description on Link Traversal (go command) & UIhtml Rendering...\n";

    $dxwFile = __DIR__ . '/../docs/dxw-examples/world2.dxw';
    $loader = new \Dimx\DxwLoader('http://localhost');
    $w2TestWorld = $loader->load($dxwFile, 'w2_trav_world');
    $travEngine = new \Dimx\GameEngine($pm, 'w2_trav', $dxwFile);

    $pTrav = new \Dimx\Player($w2TestWorld, 'Traveller', 'p_trav_1');
    $pTrav->setPanel($w2TestWorld->defaultPanel ?? \Dimx\Panel::createDefaultPanel());
    $spiaggia = $w2TestWorld->getRoom('spiaggia');
    $pTrav->move($spiaggia);

    // Initial check: in spiaggia
    assertTest($pTrav->getRoom()?->id === 'spiaggia', "Player begins in 'spiaggia'");

    // 1. Traverse link U to 'rocca'
    $travEngine->executeCommandAction($w2TestWorld, $pTrav, 'go', 'U', '');
    assertTest($pTrav->getRoom()?->id === 'rocca', "Move 'go U' took player to 'rocca'");

    $roccaMsgs = $pTrav->drainConsole();
    $roccaOutput = implode("\n", $roccaMsgs);
    $roccaDesc = $pTrav->getRoom()->evalDescription($pTrav);

    assertTest(!str_contains(strtolower($roccaOutput), 'you travel to'), "Engine output does NOT contain 'You travel to'");
    assertTest(!str_contains($roccaOutput, $roccaDesc), "Engine console output upon room arrival does NOT echo room description");

    // Render in UIhtml and verify console box displays room description and omits 'You travel to'
    ob_start();
    $htmlUiTrav = new \Dimx\UIhtml($pTrav);
    $htmlUiTrav->render([
        'world'     => $w2TestWorld,
        'player'    => $pTrav,
        'room'      => $pTrav->getRoom(),
        'messages'  => $roccaMsgs,
        'lockError' => false,
    ]);
    $roccaHtml = ob_get_clean();

    assertTest(!str_contains(strtolower($roccaHtml), 'you travel to'), "UIhtml does NOT render 'You travel to'");
    assertTest(str_contains($roccaHtml, $roccaDesc), "UIhtml console renders room description: '{$roccaDesc}'");

    // 2. Traverse link E to 'bungalow'
    $travEngine->executeCommandAction($w2TestWorld, $pTrav, 'go', 'E', '');
    assertTest($pTrav->getRoom()?->id === 'bungalow', "Move 'go E' took player to 'bungalow'");

    $bungalowMsgs = $pTrav->drainConsole();
    $bungalowOutput = implode("\n", $bungalowMsgs);
    $bungalowDesc = $pTrav->getRoom()->evalDescription($pTrav);

    assertTest(!str_contains(strtolower($bungalowOutput), 'you travel to'), "Engine output does NOT contain 'You travel to' for bungalow");
    assertTest(!str_contains($bungalowOutput, $bungalowDesc), "Engine console output upon arrival in bungalow does NOT echo description");

    ob_start();
    $htmlUiTrav->render([
        'world'     => $w2TestWorld,
        'player'    => $pTrav,
        'room'      => $pTrav->getRoom(),
        'messages'  => $bungalowMsgs,
        'lockError' => false,
    ]);
    $bungalowHtml = ob_get_clean();

    assertTest(!str_contains(strtolower($bungalowHtml), 'you travel to'), "UIhtml does NOT render 'You travel to' for bungalow");
    assertTest(str_contains($bungalowHtml, $bungalowDesc), "UIhtml console renders bungalow description: '{$bungalowDesc}'");
}

// -------------------------------------------------------------
// Test 25: Navigation Pad Missing LINK Name Fallback to Extended Direction Name (UIhtml)
// -------------------------------------------------------------
if (shouldRun(47)) {
    echo "\n--- Section 47: Testing SmallBasic Debug Instruction & GameEngine::log() Writing to debug.log ---\n";

    $sysFolder = Dimx\GameEngine::getSystemFolder();
    assertTest(is_dir($sysFolder), "GameEngine::getSystemFolder() returns a valid directory ('{$sysFolder}')");
    assertTest(file_exists($sysFolder . '/config.php') || file_exists($sysFolder . '/config.sample.php'), "GameEngine system folder contains config.php (or sample)");

    $logFile = $sysFolder . '/debug.log';
    $originalLog = file_exists($logFile) ? file_get_contents($logFile) : null;
    if (file_exists($logFile)) {
        @unlink($logFile);
    }

    $sec47WorldId = 'w_sec47_debug_' . rand(1000, 9999);
    $eng47 = new Dimx\GameEngine($pm, $sec47WorldId, null, $baseUrl, ['debugTo' => 'none']);
    assertTest($eng47->debugTo === 'none', "GameEngine::\$debugTo is 'none' when configured");

    // 1. engine.log() does nothing when engine.debugTo !== 'file'
    $ignoredMarker = "TEST_IGNORED_LOG_" . uniqid();
    $eng47->log($ignoredMarker);
    assertTest(!file_exists($logFile), "engine.log() does NOT create debug.log when debugTo is 'none'");

    // 2. ActionsRunner Debug does nothing when engine.debugTo !== 'file'
    $world47 = $eng47->loadOrSeedWorld();
    assertTest($world47->engine === $eng47, "loadOrSeedWorld() sets \$world->engine to GameEngine instance");
    $runner47 = new Dimx\ActionsRunner($world47);
    $runner47->run("Debug \"{$ignoredMarker}\"");
    assertTest(!file_exists($logFile), "ActionsRunner Debug statement does NOT write to debug.log when debugTo is 'none'");

    // 3. Enable debugTo = 'file' on engine
    $eng47->debugTo = 'file';
    $uniqueMarker1 = "TEST_INSTANCE_LOG_" . uniqid();
    $eng47->log($uniqueMarker1);
    assertTest(file_exists($logFile), "engine.log() creates debug.log when debugTo is 'file'");
    $content1 = (string)file_get_contents($logFile);
    assertTest(str_contains($content1, $uniqueMarker1 . "\n"), "engine.log() appends message to debug.log when debugTo is 'file'");

    // 4. SmallBasic Debug statement in ActionsRunner when debugTo is 'file'
    $uniqueMarker2 = "TEST_SB_DEBUG_" . uniqid();
    $res2 = $runner47->run("Debug \"{$uniqueMarker2}\"");
    assertTest($res2 === true, "ActionsRunner executes Debug statement successfully");
    $content2 = (string)file_get_contents($logFile);
    assertTest(str_contains($content2, $uniqueMarker2 . "\n"), "Debug statement written to debug.log via engine.log() when debugTo is 'file'");

    // 5. SmallBasic Debug with expressions and special variables ($AGENT, $WORLD)
    $pDebug = new Dimx\Player($world47, 'DebugHero', 'p_debug_hero');
    $world47->addPlayer($pDebug);
    $runner47Agent = new Dimx\ActionsRunner($world47, null, $pDebug);
    $runner47Agent->run('Debug "Player name: " + $AGENT.name');
    $content3 = (string)file_get_contents($logFile);
    assertTest(str_contains($content3, "Player name: DebugHero\n"), "Debug evaluates expression with \$AGENT.name and writes to debug.log");

    // 6. Debug with numeric value
    $runner47Agent->run('Debug 12345');
    $content4 = (string)file_get_contents($logFile);
    assertTest(str_contains($content4, "12345\n"), "Debug logs numeric scalar to debug.log");

    // 7. Debug with parentheses syntax
    $uniqueMarker3 = "TEST_PAREN_DEBUG_" . uniqid();
    $runner47Agent->run("Debug(\"{$uniqueMarker3}\")");
    $content5 = (string)file_get_contents($logFile);
    assertTest(str_contains($content5, $uniqueMarker3 . "\n"), "Debug(\"message\") syntax executed and logged correctly");

    // 8. Setting engine.debugTo back to 'none' suppresses further logging
    $eng47->debugTo = 'none';
    $suppressedMarker = "TEST_SUPPRESSED_" . uniqid();
    $eng47->log($suppressedMarker);
    $runner47Agent->run("Debug \"{$suppressedMarker}\"");
    $contentFinal = (string)file_get_contents($logFile);
    assertTest(!str_contains($contentFinal, $suppressedMarker), "Logging stops immediately when debugTo is changed back to 'none'");

    // Restore original debug.log content if previously existed, or remove test file
    if ($originalLog !== null) {
        file_put_contents($logFile, $originalLog);
    } else {
        @unlink($logFile);
    }

    @$pm->resetWorld($sec47WorldId);
}

// ---------------------------------------------------------------------------
// Section 48: Testing Resolution Handling & Login Form Cleanliness
// ---------------------------------------------------------------------------
if (shouldRun(48)) {
    echo "\n--- Section 48: Testing Resolution Handling & Login Form Cleanliness ---\n";

    // 1. Verify config.sample.php does NOT define deprecated 'screenSizeHelper'
    $sampleCfg = file_exists(__DIR__ . '/config.sample.php') ? require __DIR__ . '/config.sample.php' : [];
    assertTest(!array_key_exists('screenSizeHelper', $sampleCfg), "config.sample.php does not contain deprecated 'screenSizeHelper'");

    // 2. UIhtml login screen does NOT render 'Screen Size:' or 'screenSizeHelper'
    $engine = new \Dimx\GameEngine($pm, 'w_sec48', __DIR__ . '/../docs/dxw-examples/world1.dxw');
    $ui = new \Dimx\UIhtml(null, $engine);
    ob_start();
    $ui->renderLogin();
    $htmlLogin = ob_get_clean();
    assertTest(!str_contains($htmlLogin, 'Screen Size:'), "UIhtml login form does NOT render 'Screen Size:' dropdown");
    assertTest(!str_contains($htmlLogin, 'id="screenSizeHelper"'), "UIhtml login form does NOT render screenSizeHelper select");
    assertTest(!str_contains($htmlLogin, 'resizeScreen'), "UIhtml login form does NOT contain resizeScreen function");

    // 4. Verify 640x480 and 800x600 do NOT trigger vertical/smartphone disposition
    $testW48 = new \Dimx\World('w_test_48', 'Test World 48');
    $testR48 = new \Dimx\Room($testW48, 'r48', 'Test Room 48');
    $p640 = new \Dimx\Player($testW48, 'User640');
    $p640->screenWidth = 640;
    $p640->screenHeight = 480;
    $p640->isPortrait = ($p640->screenWidth < $p640->screenHeight);
    assertTest($p640->isPortrait === false, "640x480 is NOT portrait (screenWidth > screenHeight)");

    $p800 = new \Dimx\Player($testW48, 'User800');
    $p800->screenWidth = 800;
    $p800->screenHeight = 600;
    $p800->isPortrait = ($p800->screenWidth < $p800->screenHeight);
    assertTest($p800->isPortrait === false, "800x600 is NOT portrait (screenWidth > screenHeight)");

    ob_start();
    $ui640 = new \Dimx\UIhtml($p640);
    $ui640->render([
        'world'     => $testW48,
        'player'    => $p640,
        'room'      => $testR48,
        'messages'  => [],
        'lockError' => false,
    ]);
    $html640 = ob_get_clean();
    assertTest(!str_contains($html640, 'dimx-root dimx-portrait'), "640x480 does NOT render 'dimx-root dimx-portrait' class");
    assertTest(!str_contains($html640, '@media (max-width: 800px) and (orientation: landscape)'), "UIhtml does NOT contain '@media (max-width: 800px) and (orientation: landscape)' fallback");
}

// ---------------------------------------------------------------------------
// Section 49: Testing NewImage Function, ImagesFolder Resolution & Image Display/Assignment in SmallBasic
// ---------------------------------------------------------------------------
if (shouldRun(49)) {
    echo "\n--- Section 49: Testing NewImage Function, ImagesFolder Resolution & Image Display/Assignment in SmallBasic ---\n";

    // 1. Basic Image object properties and methods
    $sec49Img = new \Dimx\Image('https://example.com/test.png', 64, 128);
    assertTest($sec49Img instanceof \Dimx\Image, "Image is instance of Image");
    assertTest($sec49Img->src === 'https://example.com/test.png', "Image src matches");
    assertTest($sec49Img->url === 'https://example.com/test.png', "Image url property alias matches");
    assertTest($sec49Img->width === 64, "Image width matches 64");
    assertTest($sec49Img->height === 128, "Image height matches 128");
    assertTest(str_contains($sec49Img->toHtml(), '<img src="https://example.com/test.png"'), "Image toHtml renders img tag");
    assertTest(str_contains($sec49Img->html(), '<img src="https://example.com/test.png"'), "Image html() alias renders img tag");
    assertTest((string)$sec49Img === 'NewImage("https://example.com/test.png", 64, 128)', "Image string representation is NewImage(...)");

    // Setup isolated test world and runner
    $sec49World = new \Dimx\World();
    $sec49World->imagesFolder = 'https://www.dimensionex.net/pics/';

    $sec49Room = new \Dimx\Room($sec49World, 'Test Room 49', 'testroom49', 'A test room for section 49');
    $sec49World->rooms['testroom49'] = $sec49Room;

    $sec49Player = new \Dimx\Player($sec49World, 'Tester49', 'tester49', 'A test player for section 49');
    $sec49Player->room = $sec49Room;
    $sec49World->characters['tester49'] = $sec49Player;

    $sec49Runner = new \Dimx\ActionsRunner($sec49World, $sec49Player, $sec49Player, null);

    // 2. Relative URL absolutization with imagesFolder
    $imgRelative = $sec49Runner->run('return NewImage("cross.gif", 16, 16)');
    assertTest($imgRelative instanceof \Dimx\Image, "evalValue returns Image instance for NewImage");
    assertTest($imgRelative->src === 'https://www.dimensionex.net/pics/cross.gif', "Relative URL absolutized against imagesFolder");
    assertTest($imgRelative->width === 16, "Width evaluated correctly (16)");
    assertTest($imgRelative->height === 16, "Height evaluated correctly (16)");

    // 3. Absolute URL remains unaltered
    $imgAbsolute = $sec49Runner->run('return NewImage("https://cdn.example.com/icon.png", 32, 48)');
    assertTest($imgAbsolute instanceof \Dimx\Image, "evalValue returns Image for absolute URL");
    assertTest($imgAbsolute->src === 'https://cdn.example.com/icon.png', "Absolute URL remains unaltered");
    assertTest($imgAbsolute->width === 32, "Absolute image width is 32");
    assertTest($imgAbsolute->height === 48, "Absolute image height is 48");

    // 4. Property assignment to typed Image property (Room effect)
    $sec49Runner->run('testroom49.effect = NewImage("rain.gif", 100, 100)');
    assertTest($sec49Room->effect instanceof \Dimx\Image, "Room effect assigned Image instance");
    assertTest($sec49Room->effect->src === 'https://www.dimensionex.net/pics/rain.gif', "Room effect has correct URL");
    assertTest($sec49Room->effect->width === 100, "Room effect has correct width");

    // 5. Property assignment to directional images: testroom49.image("E") = NewImage(...)
    $sec49Runner->run('testroom49.image("E") = NewImage("east_view.jpg", 800, 600)');
    assertTest(isset($sec49Room->images['E']), "testroom49.images['E'] is set");
    assertTest($sec49Room->images['E'] instanceof \Dimx\Image, "testroom49.images['E'] is Image instance");
    assertTest($sec49Room->images['E']->src === 'https://www.dimensionex.net/pics/east_view.jpg', "Keyed directional image has correct URL");
    assertTest($sec49Room->images['E']->width === 800, "Keyed directional image has width 800");
    assertTest($sec49Room->images['E']->height === 600, "Keyed directional image has height 600");

    // 6. Direct Display / Print with NewImage
    $sec49Player->clientConsole = [];
    $sec49Runner->run('Display NewImage("badge.png", 50, 50)');
    $consoleOut = implode("\n", $sec49Player->clientConsole);
    assertTest(str_contains($consoleOut, '<img src="https://www.dimensionex.net/pics/badge.png"'), "Display NewImage outputs <img> HTML tag to console");
    assertTest(str_contains($consoleOut, 'width="50"') && str_contains($consoleOut, 'height="50"'), "Display NewImage HTML tag contains width and height");

    // 7. Display with explicit destination: Display $AGENT, NewImage(...)
    $sec49Player->clientConsole = [];
    $sec49Runner->run('Display $AGENT, NewImage("star.png", 24, 24)');
    $consoleOut2 = implode("\n", $sec49Player->clientConsole);
    assertTest(str_contains($consoleOut2, '<img src="https://www.dimensionex.net/pics/star.png"'), "Display \$AGENT, NewImage(...) outputs to \$AGENT console");

    // 8. String concatenation with NewImage
    $concatResult = $sec49Runner->run('return "Item icon: " + NewImage("sword.png", 32, 32)');
    assertTest(str_starts_with((string)$concatResult, 'Item icon: <img src="https://www.dimensionex.net/pics/sword.png"'), "String concat with NewImage renders HTML tag");
}

// ----------------------------------------------------------------------------
// 50. Testing Item Default SHOW_OFFSCREEN (0), Zoom on Click/Look & Fader Backdrop Overlay
// ----------------------------------------------------------------------------
if (shouldRun(50)) {
    echo "\n50. " . $sections[50]['title'] . "\n";
    $executedSections[] = 50;

    $sec50WorldId = 'test_zoom_' . bin2hex(random_bytes(4));
    $sec50Engine = new \Dimx\GameEngine($pm, $sec50WorldId, null, $baseUrl);
    $sec50World = $sec50Engine->loadOrSeedWorld();

    // 1. Verify Item class default showmode is SHOW_OFFSCREEN (0)
    $testItem = new \Dimx\Item($sec50World, 'TestScrewdriver', 'test_screwd', 'A handy screwdriver');
    assertTest($testItem->showmode === \Dimx\AdvObject::SHOW_OFFSCREEN, "Item instance defaults to showmode SHOW_OFFSCREEN (0)");
    assertTest($testItem->getProperty('showmode') === 0, "Item getProperty('showmode') returns 0");

    // Configure test room and items
    $zoomRoom = new \Dimx\Room($sec50World, 'Workshop', 'workshop', 'A messy workshop.');
    $sec50World->addRoom($zoomRoom);

    $zoomScrewd = new \Dimx\Item($sec50World, 'a screwdriver', 'screwd', 'A flathead screwdriver');
    $zoomScrewd->images['N'] = new \Dimx\Image('http://localhost/dimx/pics/cacciavite.gif', 113, 30);
    $zoomScrewd->pickable = true;
    $zoomScrewd->move($zoomRoom);

    $playerZ = $sec50Engine->ensurePlayer($sec50World, 'ZoomTester');
    $playerZ->move($zoomRoom);
    $pm->saveWorld($sec50World);

    // 2. Initial room render: offscreen item is NOT drawn on scene, but listed in dashboard items
    $resInit = $sec50Engine->processCommand('ZoomTester', 'look', '', '');
    $htmlInit = new \Dimx\UIhtml();
    $htmlInit->setEngine($sec50Engine);
    $htmlInit->setPlayer($playerZ);
    ob_start();
    $htmlInit->render($resInit);
    $viewInit = ob_get_clean();

    assertTest(strpos($viewInit, 'class="fader_box"') === false, "Initial scene has no fader overlay");
    assertTest(preg_match('/<img[^>]*data-obj-id="screwd"[^>]*style="[^"]*z-index:\s*256/i', $viewInit) === 0, "Initial scene does not render offscreen screwdriver on scene image");
    assertTest(strpos($viewInit, 'data-obj-id="screwd"') !== false, "Initial scene lists offscreen screwdriver in items list");

    // 3. Click offscreen screwdriver -> player focus is set to screwd
    $resClick = $sec50Engine->processCommand('ZoomTester', 'click', '', 'screwd');
    $pClicked = $resClick['player'];
    assertTest($pClicked->focus !== null && $pClicked->focus->id === 'screwd', "Click on 'screwd' sets player focus to screwd item");

    // 4. Render refreshed scene: fader overlay (layer 255) and zoomed image (layer 256)
    $htmlClick = new \Dimx\UIhtml();
    $htmlClick->setEngine($sec50Engine);
    $htmlClick->setPlayer($pClicked);
    ob_start();
    $htmlClick->render($resClick);
    $viewClick = ob_get_clean();

    assertTest(strpos($viewClick, 'class="fader_box"') !== false, "Refreshed scene renders fader overlay (.fader_box) at z-index 255");
    assertTest(strpos($viewClick, 'fadewhite.gif') !== false, "Fader overlay utilizes skin picFader image (fadewhite.gif)");
    assertTest(strpos($viewClick, "sendCmd('click','workshop')") !== false, "Fader overlay click handler returns focus to room container (workshop)");
    assertTest(preg_match('/<img[^>]*data-obj-id="screwd"[^>]*style="[^"]*z-index:\s*256/i', $viewClick) === 1, "Refreshed scene renders zoomed screwdriver at z-index 256 on top of fader");
    assertTest(strpos($viewClick, 'cacciavite.gif') !== false, "Zoomed item uses object image (cacciavite.gif)");
    assertTest(strpos($viewClick, 'class="dimx-room-desc"') === false, "Console omits room description when focused on an item (DimX parity)");

    // 5. Dismiss zoom by clicking the fader overlay (click on container workshop)
    $resDismiss = $sec50Engine->processCommand('ZoomTester', 'click', 'workshop', '');
    $pDismiss = $resDismiss['player'];
    assertTest($pDismiss->focus !== null && $pDismiss->focus->id === 'workshop', "Click on room container updates focus to container");
    assertTest(!str_contains(implode(' ', $resDismiss['messages']), "Containing:"), "Clicking room container does NOT output 'Containing:' contents list");

    ob_start();
    $htmlClick->render($resDismiss);
    $viewDismiss = ob_get_clean();
    assertTest(strpos($viewDismiss, 'class="fader_box"') === false, "Clicking fader dismisses fader overlay");
    assertTest(preg_match('/<img[^>]*data-obj-id="screwd"[^>]*style="[^"]*z-index:\s*256/i', $viewDismiss) === 0, "Dismissed view removes zoomed screwdriver from scene");
    assertTest(strpos($viewDismiss, 'class="dimx-room-desc"') !== false, "Console shows room description when focus returns to room container");

    // 6. Inspecting inventory item also zooms it with fader
    $resPick = $sec50Engine->processCommand('ZoomTester', 'pick', 'screwd', '');
    $pPicked = $resPick['player'];
    assertTest(isset($pPicked->contents['screwd']), "Player picked up screwdriver into inventory");

    $resInvClick = $sec50Engine->processCommand('ZoomTester', 'click', '', 'screwd');
    $pInv = $resInvClick['player'];
    assertTest($pInv->focus !== null && $pInv->focus->id === 'screwd', "Click on carried item sets player focus to item");

    ob_start();
    $htmlClick->render($resInvClick);
    $viewInvClick = ob_get_clean();
    assertTest(strpos($viewInvClick, 'class="fader_box"') !== false, "Clicking carried inventory item renders fader overlay");
    assertTest(preg_match('/<img[^>]*data-obj-id="screwd"[^>]*style="[^"]*z-index:\s*256/i', $viewInvClick) === 1, "Clicking carried inventory item renders zoomed image over fader");

    // 7. Dropping item resets focus and dismisses fader
    $resDrop = $sec50Engine->processCommand('ZoomTester', 'drop', 'screwd', '');
    $pDrop = $resDrop['player'];
    assertTest($pDrop->focus === null, "Dropping item clears player focus");

    ob_start();
    $htmlClick->render($resDrop);
    $viewDrop = ob_get_clean();
    assertTest(strpos($viewDrop, 'class="fader_box"') === false, "Scene after drop has no fader overlay");

    // 8. On-screen character zoom: ensure character is NOT rendered twice (excluded from scene under fader)
    $charTommy = new \Dimx\Character($sec50World, 'Tommy', 'tommy', 'A friendly companion');
    $charTommy->images['N'] = new \Dimx\Image('http://localhost/dimx/pics/tommy.gif', 80, 120);
    $charTommy->showmode = \Dimx\AdvObject::SHOW_ONSCREEN;
    $charTommy->move($zoomRoom);
    $sec50World->addCharacter($charTommy);
    $pm->saveWorld($sec50World);

    $resLookTommy = $sec50Engine->processCommand('ZoomTester', 'look', 'tommy', '');
    $pTommy = $resLookTommy['player'];
    assertTest($pTommy->focus !== null && $pTommy->focus->id === 'tommy', "Looking at on-screen character 'tommy' sets player focus");

    ob_start();
    $htmlClick->render($resLookTommy);
    $viewTommy = ob_get_clean();
    assertTest(strpos($viewTommy, 'class="fader_box"') !== false, "Looking at on-screen character renders fader overlay");
    $tommyImgCount = substr_count($viewTommy, 'data-obj-id="tommy"');
    assertTest($tommyImgCount === 1, "Focused on-screen character is rendered exactly once on scene (at z-index 256, not duplicated below fader)");
    assertTest(preg_match('/<img[^>]*data-obj-id="tommy"[^>]*style="[^"]*z-index:\s*256/i', $viewTommy) === 1, "Focused character rendered at z-index 256 over fader");
    assertTest(strpos($viewTommy, 'class="dimx-room-desc"') === false, "Console omits room description when looking at a character (DimX parity)");
    assertTest(strpos($viewTommy, 'A friendly companion') !== false, "Console displays looked-at character description");

    // 9. On-screen objects and player/character exclusion from #dashboard Items list
    $zoomRoom->images['N'] = new \Dimx\Image('http://localhost/dimx/pics/workshop.jpg', 320, 200);
    $onscreenItem = new \Dimx\Item($sec50World, 'Anvil', 'anvil', 'A heavy iron anvil');
    $onscreenItem->showmode = \Dimx\AdvObject::SHOW_ONSCREEN;
    $onscreenItem->move($zoomRoom);
    $sec50World->addItem($onscreenItem);
    $pm->saveWorld($sec50World);

    $resRoomView = $sec50Engine->processCommand('ZoomTester', 'look', '', 'workshop');
    ob_start();
    $htmlClick->render($resRoomView);
    $viewDash = ob_get_clean();

    // Extract #dashboard contents
    $dashContent = '';
    if (preg_match('/<td id="dashboard">([\s\S]*?)<\/td>\s*<\/tr>\s*<\/table>/i', $viewDash, $mDash)) {
        $dashContent = $mDash[1];
    }

    // Extract Items list within dashboard
    $itemsSection = '';
    if (preg_match('/<div class="dimx-section-title" style="color:#38bdf8">Items<\/div>([\s\S]*?)<div class="dimx-section-title"/i', $dashContent, $mItems)) {
        $itemsSection = $mItems[1];
    }

    assertTest(strpos($itemsSection, 'data-obj-id="screwd"') !== false, "Off-screen item (screwdriver, showmode=0) appears in #dashboard Items list");
    assertTest(strpos($itemsSection, 'data-obj-id="anvil"') === false, "On-screen item (anvil, showmode=1) does NOT appear in #dashboard Items list");
    assertTest(strpos($itemsSection, 'data-obj-id="tommy"') === false, "On-screen character (tommy, showmode=1) does NOT appear in #dashboard Items list");
    assertTest(strpos($itemsSection, 'ZoomTester') === false, "Player does NOT appear in #dashboard Items list");
    assertTest(strpos($dashContent, 'data-obj-id="tommy"') === false, "On-screen character (tommy, showmode=1) does NOT appear in #dashboard People list");

    @$pm->resetWorld($sec50WorldId);
}

// ----------------------------------------------------------------------------
// Section 51: Testing SmallBasic DropItems Instruction & Notification
// ----------------------------------------------------------------------------
if (shouldRun(51)) {
    echo "\n51. " . $sections[51]['title'] . "\n";
    $executedSections[] = 51;

    $sec51World = new \Dimx\World();
    $sec51Room = new \Dimx\Room($sec51World, 'Vault Room', 'vault', 'A secure vault room.');
    $sec51World->addRoom($sec51Room);

    $sec51Player = new \Dimx\Player($sec51World, 'DropTester', 'droptester', 'A test player');
    $sec51Player->move($sec51Room, false);
    $sec51World->characters['droptester'] = $sec51Player;

    $item1 = new \Dimx\Item($sec51World, 'Coin', 'coin', 'A gold coin');
    $item2 = new \Dimx\Item($sec51World, 'Torch', 'torch', 'A wooden torch');
    $sec51World->addItem($item1);
    $sec51World->addItem($item2);

    $item1->move($sec51Player, false);
    $item2->move($sec51Player, false);
    assertTest(count($sec51Player->contents) === 2, "Player is carrying 2 items initially");
    assertTest(count($sec51Room->getItems()) === 0, "Room has 0 items initially");

    $runner51 = new \Dimx\ActionsRunner($sec51World, $sec51Player, $sec51Player, null);

    // 1. DropItems with explicit $AGENT
    $sec51Player->clientConsole = [];
    $resDrop = $runner51->run('DropItems $AGENT');
    assertTest($resDrop === true, "DropItems \$AGENT returns true");
    assertTest(count($sec51Player->contents) === 0, "Player has 0 items after DropItems");
    assertTest(count($sec51Room->getItems()) === 2, "Room contains 2 dropped items");
    assertTest(isset($sec51Room->contents['coin']), "Coin is now in room contents");
    assertTest(isset($sec51Room->contents['torch']), "Torch is now in room contents");
    $consoleText = implode(' ', $sec51Player->clientConsole);
    assertTest(str_contains($consoleText, "Everything I was carrying just slipped from my hands!"), "Player received slipped message: '{$consoleText}'");

    // 2. DropItems with no items: does not display message
    $sec51Player->clientConsole = [];
    $runner51->run('DropItems $AGENT');
    assertTest(empty($sec51Player->clientConsole), "DropItems on empty inventory does NOT display message");

    // 3. DropItems with no arguments defaults to $AGENT
    $item1->move($sec51Player, false);
    assertTest(count($sec51Player->contents) === 1, "Player carries coin again");
    $sec51Player->clientConsole = [];
    $runner51->run('DropItems');
    assertTest(count($sec51Player->contents) === 0, "DropItems with no argument dropped player items");
    assertTest(str_contains(implode(' ', $sec51Player->clientConsole), "Everything I was carrying just slipped from my hands!"), "Player received notification on DropItems without args");

    // 4. DropItems on NPC character ($TARGET)
    $npcGuard = new \Dimx\Character($sec51World, 'Guard', 'guard', 'A castle guard');
    $npcGuard->container = $sec51Room;
    $sec51World->characters['guard'] = $npcGuard;
    $shield = new \Dimx\Item($sec51World, 'Shield', 'shield', 'A wooden shield');
    $sec51World->addItem($shield);
    $shield->move($npcGuard, false);
    assertTest(count($npcGuard->contents) === 1, "Guard carries shield initially");

    $runnerWithTarget = new \Dimx\ActionsRunner($sec51World, $sec51Player, $sec51Player, $npcGuard);
    $runnerWithTarget->run('DropItems $TARGET');
    assertTest(count($npcGuard->contents) === 0, "Guard has 0 items after DropItems \$TARGET");
    assertTest(isset($sec51Room->contents['shield']), "Shield is now on room floor");

    // 5. DropItems on Item container (box)
    $box = new \Dimx\Item($sec51World, 'Chest', 'chest', 'A wooden chest');
    $sec51World->addItem($box);
    $box->move($sec51Room, false);
    $gem = new \Dimx\Item($sec51World, 'Ruby', 'ruby', 'A red ruby');
    $sec51World->addItem($gem);
    $gem->move($box, false);
    assertTest(count($box->contents) === 1, "Chest contains ruby initially");

    $runner51->run('DropItems chest');
    assertTest(count($box->contents) === 0, "Chest is empty after DropItems chest");
    assertTest(isset($sec51Room->contents['ruby']), "Ruby is now in vault room floor");
}

// =========================================================================
// SECTION 52: Testing Put / Insert Command
// =========================================================================
if (shouldRun(52)) {
    echo "\n52. " . $sections[52]['title'] . "\n";
    $executedSections[] = 52;

    // 1. Check UIhtml JavaScript definitions
    $uiSource = file_get_contents(__DIR__ . '/src/UIhtml.php');
    assertTest(strpos($uiSource, "'put':") !== false, "UIhtml COMMAND_DEFS contains 'put'");
    assertTest(preg_match("/'put':\s*\{\s*noArgs:\s*2,\s*model:\s*'OO'/s", $uiSource) === 1, "UIhtml 'put' defined with noArgs: 2 and model: 'OO'");
    assertTest(strpos($uiSource, "pendingCmd === 'put'") !== false, "UIhtml updatePrompt handles pendingCmd === 'put'");

    // 2. Setup isolated test world and engine
    $sec52World = new \Dimx\World('w_sec52', 'Section 52 Test');
    $engine52 = new \Dimx\GameEngine(new \Dimx\PersistenceManager([], sys_get_temp_dir()), 'w_sec52', null, '', []);
    $sec52Room = new \Dimx\Room($sec52World, 'VaultRoom', 'vaultRoom', 'A testing vault');
    $sec52World->addRoom($sec52Room);

    $sec52Player = new \Dimx\Player($sec52World, 'Alice', 'p_sec52');
    $sec52Player->capacity = 100;
    $sec52World->addPlayer($sec52Player);
    $sec52Player->container = $sec52Room;

    // 3. Put carried item into carried container (bag)
    $key = new \Dimx\Item($sec52World, 'Silver Key', 'silverKey', 'A shiny key');
    $key->volume = 1;
    $key->pickable = true;
    $sec52World->addItem($key);
    $key->move($sec52Player, false);

    $bag = new \Dimx\Item($sec52World, 'Leather Bag', 'bag', 'A spacious bag');
    $bag->capacity = 10;
    $bag->pickable = true;
    $sec52World->addItem($bag);
    $bag->move($sec52Player, false);

    assertTest(isset($sec52Player->contents['silverKey']), "Player carries key initially");
    assertTest(isset($sec52Player->contents['bag']), "Player carries bag initially");

    $sec52Player->drainConsole();
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'silverKey', 'bag');
    $msgs = $sec52Player->drainConsole();
    assertTest(!isset($sec52Player->contents['silverKey']), "Key is no longer directly in player contents");
    assertTest(isset($bag->contents['silverKey']), "Key is now inside bag contents");
    assertTest(count($msgs) > 0 && strpos($msgs[0], "You put the <b>Silver Key</b> into the <b>Leather Bag</b>.") !== false, "Output confirmed putting key into bag (got: '" . ($msgs[0] ?? '') . "')");

    // 4. Put room item into carried container
    $coin = new \Dimx\Item($sec52World, 'Gold Coin', 'goldCoin', 'A shiny gold coin');
    $coin->volume = 1;
    $coin->pickable = true;
    $sec52World->addItem($coin);
    $coin->move($sec52Room, false);
    assertTest(isset($sec52Room->contents['goldCoin']), "Coin is in room initially");

    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'goldCoin', 'bag');
    assertTest(!isset($sec52Room->contents['goldCoin']), "Coin is no longer in room floor");
    assertTest(isset($bag->contents['goldCoin']), "Coin is now inside carried bag");

    // 5. Put carried item into open room container (chest)
    $gem = new \Dimx\Item($sec52World, 'Emerald', 'emerald', 'A green gem');
    $gem->volume = 2;
    $gem->pickable = true;
    $sec52World->addItem($gem);
    $gem->move($sec52Player, false);

    $chest = new \Dimx\Item($sec52World, 'Oak Chest', 'chest', 'A sturdy chest');
    $chest->openable = true;
    $chest->open = true;
    $chest->capacity = 20;
    $chest->pickable = true;
    $sec52World->addItem($chest);
    $chest->move($sec52Room, false);

    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'emerald', 'chest');
    assertTest(!isset($sec52Player->contents['emerald']), "Emerald no longer carried by player");
    assertTest(isset($chest->contents['emerald']), "Emerald is now inside room chest");

    // 6. Rejection when destination container is closed
    $chest->open = false;
    $scroll = new \Dimx\Item($sec52World, 'Old Scroll', 'scroll', 'A parchment scroll');
    $scroll->volume = 1;
    $scroll->pickable = true;
    $sec52World->addItem($scroll);
    $scroll->move($sec52Player, false);

    $sec52Player->drainConsole();
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'scroll', 'chest');
    $msgs = $sec52Player->drainConsole();
    assertTest(isset($sec52Player->contents['scroll']), "Scroll remains in player inventory when chest is closed");
    assertTest(!isset($chest->contents['scroll']), "Scroll was not moved into closed chest");
    assertTest(count($msgs) > 0 && strpos($msgs[0], "It's closed.") !== false, "Output says 'It's closed.' (got: '" . ($msgs[0] ?? '') . "')");

    // 7. Rejection when capacity is exceeded
    $pouch = new \Dimx\Item($sec52World, 'Tiny Pouch', 'pouch', 'A small pouch');
    $pouch->capacity = 2;
    $pouch->pickable = true;
    $sec52World->addItem($pouch);
    $pouch->move($sec52Player, false);

    $boulder = new \Dimx\Item($sec52World, 'Heavy Boulder', 'boulder', 'A huge rock');
    $boulder->volume = 5;
    $boulder->pickable = true;
    $sec52World->addItem($boulder);
    $boulder->move($sec52Player, false);

    $sec52Player->drainConsole();
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'boulder', 'pouch');
    $msgs = $sec52Player->drainConsole();
    assertTest(isset($sec52Player->contents['boulder']), "Boulder remains in player inventory when capacity exceeded");
    assertTest(!isset($pouch->contents['boulder']), "Boulder not placed into pouch");
    assertTest(count($msgs) > 0 && strpos($msgs[0], "There's not enough room.") !== false, "Output says 'There's not enough room.' (got: '" . ($msgs[0] ?? '') . "')");

    // 8. Rejection when putting object into itself
    $sec52Player->drainConsole();
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'bag', 'bag');
    $msgs = $sec52Player->drainConsole();
    assertTest(count($msgs) > 0 && strpos($msgs[0], "Cannot put object into itself!") !== false, "Putting object into itself rejected with message");

    // 9. Rejection when object does not exist
    $sec52Player->drainConsole();
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'nonExistentItem', 'bag');
    $msgs = $sec52Player->drainConsole();
    assertTest(count($msgs) > 0 && strpos($msgs[0], "does not exist anymore") !== false, "Non-existent item rejected");

    // 10. Text syntax parsing: 'put scroll into pouch' via $param
    $sec52Player->drainConsole();
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'scroll into pouch', '');
    assertTest(isset($pouch->contents['scroll']), "Text syntax 'put scroll into pouch' successfully moved scroll into pouch");

    // 11. Event triggering & cancellation via onReceiveItem
    $magicBox = new \Dimx\Item($sec52World, 'Magic Box', 'magicBox', 'A cursed container');
    $magicBox->capacity = 10;
    $magicBox->pickable = true;
    $sec52World->addItem($magicBox);
    $magicBox->move($sec52Player, false);

    $dagger = new \Dimx\Item($sec52World, 'Dagger', 'dagger', 'A sharp dagger');
    $dagger->volume = 1;
    $dagger->pickable = true;
    $sec52World->addItem($dagger);
    $dagger->move($sec52Player, false);

    // Cancel put via onReceiveItem
    $sec52World->events['magicBox.onReceiveItem'] = new \Dimx\Event('magicBox.onReceiveItem', 'EVENT', function ($owner, $agent, $target) {
        return 0;
    });
    $sec52Player->drainConsole();
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'dagger', 'magicBox');
    assertTest(isset($sec52Player->contents['dagger']), "Dagger restored to player when onReceiveItem returns 0 (cancelled)");
    assertTest(!isset($magicBox->contents['dagger']), "Magic box does not contain dagger");

    // Allow put when event returns 1
    $sec52World->events['magicBox.onReceiveItem'] = new \Dimx\Event('magicBox.onReceiveItem', 'EVENT', function ($owner, $agent, $target) {
        return 1;
    });
    $engine52->executeCommandAction($sec52World, $sec52Player, 'put', 'dagger', 'magicBox');
    assertTest(isset($magicBox->contents['dagger']), "Dagger moved into magicBox when onReceiveItem returns 1");
}

// Section 53: Testing SmallBasic NewItem Function / Instruction & Snapshot Property Recursion Protection
if (shouldRun(53)) {
    echo "\n53. " . $sections[53]['title'] . "\n";
    $executedSections[] = 53;

    $sec53World = new \Dimx\World('w_sec53', 'Section 53 Test World');
    $sec53World->imagesFolder = 'https://example.com/images/';
    $vault = new \Dimx\Room($sec53World, 'Secure Vault', 'vault', 'A high-security underground vault.');
    $sec53World->addRoom($vault);

    $sec53Runner = new \Dimx\ActionsRunner($sec53World, null, null, null);

    // 1. NewItem as SmallBasic function returning item ID
    $newId = $sec53Runner->run('return NewItem(vault, "Gold Ingot", "A heavy solid gold ingot.", NewImage("gold.png", 32, 32), "type=treasure.gold,pickable=1,showmode=1,showx=120,showy=80")');
    assertTest(is_string($newId) && str_starts_with($newId, '_obj'), "NewItem function returns dynamic object ID string (got: " . var_export($newId, true) . ")");
    assertTest(isset($sec53World->items[$newId]), "Created item registered in world items collection");
    assertTest(isset($vault->contents[$newId]), "Created item placed in target container (vault)");

    $goldItem = $sec53World->items[$newId];
    assertTest($goldItem->name === 'Gold Ingot', "Created item has correct name");
    assertTest($goldItem->description === 'A heavy solid gold ingot.', "Created item has correct description");
    assertTest($goldItem->pickable === true, "Created item has pickable attribute set");
    assertTest($goldItem->showmode === 1, "Created item has showmode attribute set");
    assertTest($goldItem->showX === 120, "Created item has showX coordinate set");
    assertTest($goldItem->showY === 80, "Created item has showY coordinate set");
    assertTest($goldItem->images['N'] instanceof \Dimx\Image, "Created item has image set on facing 'N'");
    assertTest($goldItem->images['N']->width === 32 && $goldItem->images['N']->height === 32, "Created item image has correct dimensions");

    // 2. NewItem as SmallBasic statement / instruction
    $sec53Runner->run('NewItem vault, "Silver Goblet", "A polished goblet.", null, "type=treasure.goblet,pickable=1"');
    $goblet = null;
    foreach ($vault->getItems() as $itm) {
        if ($itm->name === 'Silver Goblet') {
            $goblet = $itm;
            break;
        }
    }
    assertTest($goblet instanceof \Dimx\Item, "NewItem statement creates item inside target container");
    assertTest($goblet !== null && $goblet->pickable === true, "NewItem statement parses attributes properly");

    // 3. Overflow capacity handling (places in container's container when container full)
    $pouch = new \Dimx\Item($sec53World, 'Tiny Pouch', 'pouch', 'A very small pouch.', null, 'capacity=2', 2, 1);
    $sec53World->addItem($pouch);
    $pouch->move($vault, false);

    // Create item volume=5 into pouch (capacity 2): should escalate to vault
    $bigRockId = $sec53Runner->run('return NewItem(pouch, "Big Rock", "Too big for pouch.", null, "volume=5")');
    $bigRock = $sec53World->items[$bigRockId] ?? null;
    assertTest($bigRock instanceof \Dimx\Item, "NewItem creates item when container overflows");
    assertTest($bigRock !== null && $bigRock->container === $vault, "Overflowing item placed into container's container (vault)");

    // 4. Snapshot property recursion protection (when an array property contains object references with circular links)
    $player53 = new \Dimx\Player($sec53World, 'Explorer', 'p_53');
    $sec53World->addPlayer($player53);
    $sec53World->setProperty('players_list', [$player53, '(empty)']);

    $snapshotHtml = $sec53World->htmlAdminSnapshot();
    assertTest(is_string($snapshotHtml) && strlen($snapshotHtml) > 0, "htmlAdminSnapshot() succeeds without TypeError on circular object properties");
    assertTest(str_contains($snapshotHtml, 'Explorer'), "htmlAdminSnapshot() formats object in array using its string representation");
}

// -------------------------------------------------------------
// Test 54: SmallBasic SetLen() Function, For .. To ... Next & For Each Constructs with debug.log
// -------------------------------------------------------------
if (shouldRun(54)) {
    echo "\n--- Section 54: Testing SmallBasic SetLen() Function, For .. To ... Next & For Each Constructs with debug.log ---\n";

    $sec54WorldId = 'w_sec54_' . rand(1000, 9999);
    $eng54 = new \Dimx\GameEngine($pm, $sec54WorldId, null, $baseUrl, ['debugTo' => 'file']);
    $sec54World = new \Dimx\World($sec54WorldId, 'Section 54 World');
    $sec54World->engine = $eng54;

    $sysFolder = \Dimx\GameEngine::getSystemFolder();
    $logFile = $sysFolder . '/debug.log';
    if (file_exists($logFile)) {
        @unlink($logFile);
    }

    $sec54World->sets['players'] = ['(empty)', '(empty)'];
    $sec54World->setProperty('players', ['(empty)', '(empty)']);

    $runner54 = new \Dimx\ActionsRunner($sec54World);

    // 1. SetLen on existing array
    $len1 = $runner54->run('return SetLen(players)');
    assertTest($len1 === 2, "SetLen(players) returns count of elements in array: expected 2, got " . var_export($len1, true));

    // 2. SetLen on non-collection returns -1 (SmallBasic spec)
    $lenNon = $runner54->run('return SetLen("not_a_collection")');
    assertTest($lenNon === -1, "SetLen on non-collection returns -1 (got " . var_export($lenNon, true) . ")");

    $lenNum = $runner54->run('return SetLen(123)');
    assertTest($lenNum === -1, "SetLen on numeric scalar returns -1 (got " . var_export($lenNum, true) . ")");

    // 3. SetLen on Split expression
    $lenSplit = $runner54->run('return SetLen(Split("alpha,beta,gamma,delta", ","))');
    assertTest($lenSplit === 4, "SetLen(Split(...)) evaluates expression and returns element count: expected 4, got " . var_export($lenSplit, true));

    // 4. For .. To ... Next basic iteration & variable assignment
    $scriptFor = <<<'SB'
Dim sum = 0
For i = 1 To 5
    sum = sum + i
Next
Return sum
SB;
    $sumRes = $runner54->run($scriptFor);
    assertTest($sumRes === 15, "For 1 To 5 sums values to 15 (got " . var_export($sumRes, true) . ")");

    // 5. For .. To ... Next with Step
    $scriptStep = <<<'SB'
Dim total = 0
For k = 1 To 9 Step 2
    total = total + k
Next
Return total
SB;
    $stepRes = $runner54->run($scriptStep);
    assertTest($stepRes === 25, "For 1 To 9 Step 2 calculates 1+3+5+7+9 = 25 (got " . var_export($stepRes, true) . ")");

    // 6. For loop early return via Return statement
    $scriptEarly = <<<'SB'
For i = 1 To 10
    If i = 3
        Return i * 10
    End_If
Next
Return 0
SB;
    $earlyRes = $runner54->run($scriptEarly);
    assertTest($earlyRes === 30, "For loop exits immediately on Return statement (got " . var_export($earlyRes, true) . ")");

    // 7. For Each ... In ... Next construct
    $scriptForEach = <<<'SB'
Dim fruits = Split("apple/orange/pear", "/")
Dim collected = ""
For Each f In fruits
    collected = collected + f + " "
Next
Return collected
SB;
    $eachRes = $runner54->run($scriptForEach);
    assertTest(trim((string)$eachRes) === "apple orange pear", "For Each iterates collection elements (got " . var_export($eachRes, true) . ")");

    // 8. Verify logging to debug.log matches DimensioneX Java logger.debug()
    $logContent = file_exists($logFile) ? (string)file_get_contents($logFile) : '';
    assertTest(str_contains($logContent, "Looping. Index= 1\n"), "debug.log contains 'Looping. Index= 1' from For loop");
    assertTest(str_contains($logContent, "Looping. Index= 5\n"), "debug.log contains 'Looping. Index= 5' from For loop");
    assertTest(str_contains($logContent, "Looping. Set element # 0\n"), "debug.log contains 'Looping. Set element # 0' from For Each loop");
    assertTest(str_contains($logContent, "Looping. Set element # 2\n"), "debug.log contains 'Looping. Set element # 2' from For Each loop");

    // 9. Integration test on fourinline.dxw line 146
    $loaderFour = new \Dimx\DxwLoader();
    $fourWorld = $loaderFour->load(__DIR__ . '/../docs/dxw-examples/fourinline.dxw');
    $fourWorld->engine = $eng54;

    // Initialize world
    $fourWorld->fireEvent('onStart', $fourWorld);
    $initialSit = (string)$fourWorld->fireEvent('getSituation', $fourWorld);
    assertTest(str_contains($initialSit, 'target is: 2'), "fourinline getSituation contains target players: 2");
    assertTest(str_contains($initialSit, '<LI>player#1 (empty)'), "fourinline line 146 For loop generates player#1 (empty)");
    assertTest(str_contains($initialSit, '<LI>player#2 (empty)'), "fourinline line 146 For loop generates player#2 (empty)");

    // Add first player
    $pTest1 = new \Dimx\Player($fourWorld, 'Champion', 'p_champ');
    $fourWorld->addPlayer($pTest1);
    $fourWorld->fireEvent('onNew', $fourWorld, $pTest1);
    $sitWithP1 = (string)$fourWorld->fireEvent('getSituation', $fourWorld);
    assertTest(str_contains($sitWithP1, 'Champion'), "fourinline getSituation includes player 1 name 'Champion'");
    assertTest(str_contains($sitWithP1, 'Waiting for 1 more player'), "fourinline getSituation calculates (target_players - nplayers) = 1");

    @$pm->resetWorld($sec54WorldId);
}

// -------------------------------------------------------------
// Test 55: Function & Sub Logging & Indentation (incIndent/decIndent)
// -------------------------------------------------------------
if (shouldRun(55)) {
    echo "\n--- Section 55: Testing Function & Sub Logging (Calling FUNCTION/SUB with varspace) & Indentation (incIndent/decIndent) ---\n";
    $executedSections[] = 55;

    $sec55WorldId = 'w_sec55_' . rand(1000, 9999);
    $eng55 = new \Dimx\GameEngine($pm, $sec55WorldId, null, $baseUrl, ['debugTo' => 'file']);
    $sec55World = new \Dimx\World($sec55WorldId, 'Section 55 World');
    $sec55World->engine = $eng55;

    $sysFolder = \Dimx\GameEngine::getSystemFolder();
    $logFile = $sysFolder . '/debug.log';
    if (file_exists($logFile)) {
        @unlink($logFile);
    }

    // 1. Test incIndent() and decIndent() on GameEngine directly
    assertTest($eng55->indentLevel === 0, "GameEngine indentLevel starts at 0 (got {$eng55->indentLevel})");
    $eng55->incIndent();
    assertTest($eng55->indentLevel === 1, "GameEngine incIndent increments to 1 (got {$eng55->indentLevel})");
    $eng55->incIndent();
    assertTest($eng55->indentLevel === 2, "GameEngine incIndent increments to 2 (got {$eng55->indentLevel})");
    $eng55->decIndent();
    assertTest($eng55->indentLevel === 1, "GameEngine decIndent decrements to 1 (got {$eng55->indentLevel})");
    $eng55->decIndent();
    assertTest($eng55->indentLevel === 0, "GameEngine decIndent decrements to 0 (got {$eng55->indentLevel})");
    $eng55->decIndent();
    assertTest($eng55->indentLevel === 0, "GameEngine decIndent does not go below 0 (got {$eng55->indentLevel})");

    // 2. Test World and ActionsRunner forwarding incIndent / decIndent
    $sec55World->incIndent();
    assertTest($eng55->indentLevel === 1, "World incIndent forwards to GameEngine (got {$eng55->indentLevel})");
    $runner55 = new \Dimx\ActionsRunner($sec55World);
    $runner55->incIndent();
    assertTest($eng55->indentLevel === 2, "ActionsRunner incIndent forwards to GameEngine (got {$eng55->indentLevel})");
    $runner55->decIndent();
    $sec55World->decIndent();
    assertTest($eng55->indentLevel === 0, "World/ActionsRunner decIndent restores level to 0 (got {$eng55->indentLevel})");

    // 3. Test nested functions in SmallBasic with Event::fire
    // Function outerFn calling innerFn(x)
    $innerEvt = new \Dimx\Event('innerFn', 'FUNCTION', null, ['x'], 'test55.dxw', 'test55.dxw', 10);
    $innerEvt->actions = <<<'SB'
Debug "Inside innerFn with x=" + x
Return x * 2
SB;
    $sec55World->registerEvent($innerEvt);

    $outerEvt = new \Dimx\Event('outerFn', 'FUNCTION', null, ['n'], 'test55.dxw', 'test55.dxw', 20);
    $outerEvt->actions = <<<'SB'
Debug "Entering outerFn"
Dim res = innerFn(n)
Debug "Leaving outerFn with res=" + res
Return res + 1
SB;
    $sec55World->registerEvent($outerEvt);

    $resOuter = $sec55World->fireEvent('outerFn', $sec55World, null, null, [5]);
    assertTest($resOuter === 11, "outerFn(5) correctly computes 5*2+1 = 11 (got " . var_export($resOuter, true) . ")");
    assertTest($eng55->indentLevel === 0, "indentLevel restores to 0 after outerFn finishes (got {$eng55->indentLevel})");

    $logContent55 = file_exists($logFile) ? file_get_contents($logFile) : '';

    // Verify Calling FUNCTION signature and varspace
    assertTest(str_contains($logContent55, "Calling FUNCTION outerFn(n) - test55.dxw(20) with varspace: {input={}, n=5}"),
        "debug.log contains 'Calling FUNCTION outerFn(n) - test55.dxw(20) with varspace: {input={}, n=5}'");

    // Verify nested call is indented with \t
    assertTest(str_contains($logContent55, "\tCalling FUNCTION innerFn(x) - test55.dxw(10) with varspace: {input={}, x=5}"),
        "debug.log contains indented '\\tCalling FUNCTION innerFn(x) - test55.dxw(10) with varspace: {input={}, x=5}'");

    // Verify inner logs have double indentation \t\t
    assertTest(str_contains($logContent55, "\t\tInside innerFn with x=5"),
        "debug.log contains double-indented '\\t\\tInside innerFn with x=5'");

    // Verify Returning: 10 has single indent
    assertTest(str_contains($logContent55, "\tReturning: 10"),
        "debug.log contains '\\tReturning: 10'");

    // Verify outer Returning: 11 has 0 indent
    assertTest(str_contains($logContent55, "Returning: 11"),
        "debug.log contains root-level 'Returning: 11'");

    @$pm->resetWorld($sec55WorldId);
}

// --------------------------------------------------------------------------
// 56. If..Else Construct Logging (IF ..., TRUE/FALSE, nested running & IF executed)
// --------------------------------------------------------------------------
if (shouldRun(56)) {
    echo "\n--- Section 56: Testing If..Else Construct Logging (IF ..., TRUE/FALSE, nested running & IF executed) ---\n";

    $logFile = \Dimx\GameEngine::getSystemFolder() . DIRECTORY_SEPARATOR . 'debug.log';
    if (file_exists($logFile)) {
        file_put_contents($logFile, '');
    }

    $sec56WorldId = 'w_sec56_' . mt_rand(1000, 9999);
    $eng56 = new \Dimx\GameEngine($pm, $sec56WorldId);
    $fourDFile = __DIR__ . '/../docs/dxw-examples/fourinline.dxw';
    $loaderFour = new \Dimx\DxwLoader();
    $fourWorld = $loaderFour->load($fourDFile, $sec56WorldId);
    $fourWorld->engine = $eng56;

    // Start world and setup 2 players in play mode
    $fourWorld->fireEvent('onStart', $fourWorld);
    $p1 = new \Dimx\Player($fourWorld, 'Cris', 'p1_test');
    $p2 = new \Dimx\Player($fourWorld, 'ciccio', 'p2_test');
    $fourWorld->addPlayer($p1);
    $fourWorld->addPlayer($p2);
    $fourWorld->fireEvent('onNew', $fourWorld, $p1);
    $fourWorld->fireEvent('onNew', $fourWorld, $p2);

    // Call play() to set mode="play"
    $fourWorld->fireEvent('play', $fourWorld);
    $fourWorld->setProperty('nowplays', 1);

    // Clear log before onLook
    if (file_exists($logFile)) {
        file_put_contents($logFile, '');
    }

    // Now trigger onLook for player 1 on a cell
    $cell = $fourWorld->getItem('_obj16') ?? $fourWorld->getItem('_obj0');
    if ($cell !== null) {
        $fourWorld->fireEvent('onLook', $cell, $p1);
    }

    $log56 = file_exists($logFile) ? file_get_contents($logFile) : '';

    assertTest(str_contains($log56, "EVENT onLook executing\n"), "debug.log contains root 'EVENT onLook executing'");
    assertTest(str_contains($log56, "\tfourinline.dxw(268): running\n"), "debug.log contains '\\tfourinline.dxw(268): running'");
    assertTest(str_contains($log56, "\tIF mode...\n"), "debug.log contains '\\tIF mode...'");
    assertTest(str_contains($log56, "\tFALSE\n"), "debug.log contains '\\tFALSE'");
    assertTest(str_contains($log56, "\tfourinline.dxw(271): IF executed\n"), "debug.log contains '\\tfourinline.dxw(271): IF executed'");
    assertTest(str_contains($log56, "\tIF \$AGENT...\n"), "debug.log contains '\\tIF \$AGENT...'");
    assertTest(str_contains($log56, "\tTRUE\n"), "debug.log contains '\\tTRUE'");
    assertTest(str_contains($log56, "\t\tfourinline.dxw(273): running\n"), "debug.log contains '\\t\\tfourinline.dxw(273): running'");
    assertTest(str_contains($log56, "\t\tIF Not(\$OWNER...\n"), "debug.log contains '\\t\\tIF Not(\$OWNER...'");
    assertTest(str_contains($log56, "\t\tFALSE\n"), "debug.log contains '\\t\\tFALSE'");
    assertTest(str_contains($log56, "\t\tfourinline.dxw(275): IF executed\n"), "debug.log contains '\\t\\tfourinline.dxw(275): IF executed'");

    @$pm->resetWorld($sec56WorldId);
}

// --------------------------------------------------------------------------
// 57. Request Interaction Logging (USER, ROOM, STATUS, COMMAND, VIEW, DATE & input=...)
// --------------------------------------------------------------------------
if (shouldRun(57)) {
    echo "\n--- Section 57: Testing Request Interaction Logging (USER, ROOM, STATUS, COMMAND, VIEW, DATE & input=...) ---\n";

    $logFile = \Dimx\GameEngine::getSystemFolder() . DIRECTORY_SEPARATOR . 'debug.log';
    if (file_exists($logFile)) {
        file_put_contents($logFile, '');
    }

    $sec57WorldId = 'w_sec57_' . mt_rand(1000, 9999);
    $eng57 = new \Dimx\GameEngine($pm, $sec57WorldId);
    $fourDFile = __DIR__ . '/../docs/dxw-examples/fourinline.dxw';
    $loaderFour = new \Dimx\DxwLoader();
    $fourWorld = $loaderFour->load($fourDFile);
    $fourWorld->id = $sec57WorldId;
    $fourWorld->engine = $eng57;

    // Start world and setup 2 players in play mode
    $fourWorld->fireEvent('onStart', $fourWorld);
    $boardRoom = $fourWorld->getRoom('board');
    $p1 = new \Dimx\Player($fourWorld, 'Cris', 'p1_sec57');
    $p2 = new \Dimx\Player($fourWorld, 'ciccio', 'p2_sec57');
    $fourWorld->addPlayer($p1);
    $fourWorld->addPlayer($p2);
    if ($boardRoom !== null) {
        $p1->move($boardRoom);
        $p2->move($boardRoom);
    }
    $fourWorld->fireEvent('onNew', $fourWorld, $p1);
    $fourWorld->fireEvent('onNew', $fourWorld, $p2);
    $fourWorld->fireEvent('play', $fourWorld);
    $pm->saveWorld($fourWorld);

    // Clear log before click interaction
    if (file_exists($logFile)) {
        file_put_contents($logFile, '');
    }

    // Now issue processCommand simulating click on cell item i!_obj0 with view=scene
    $eng57->processCommand('Cris', 'click', 'i!_obj0', '', null, 5701, false, false, 'p1_sec57', null, null, null, 'scene', [
        'arg0' => 'i!_obj0',
        'arg1' => '',
        'cmd' => 'click',
        'txtBox' => '',
        'view' => 'scene',
    ]);

    $log57 = file_exists($logFile) ? file_get_contents($logFile) : '';

    // Verify interaction header: USER, ROOM, STATUS, COMMAND, VIEW, DATE
    assertTest(str_contains($log57, 'USER: Cris (p1_sec57)'), "debug.log contains 'USER: Cris (p1_sec57)'");
    assertTest(str_contains($log57, 'ROOM: Four-in-line (board)'), "debug.log contains 'ROOM: Four-in-line (board)'");
    assertTest(str_contains($log57, 'STATUS: CONNECTED'), "debug.log contains 'STATUS: CONNECTED'");
    assertTest(str_contains($log57, 'COMMAND: click(i!_obj0,)'), "debug.log contains 'COMMAND: click(i!_obj0,)'");
    assertTest(str_contains($log57, 'VIEW: scene'), "debug.log contains 'VIEW: scene'");
    assertTest(str_contains($log57, date('Y-m-d')), "debug.log contains current DATE (" . date('Y-m-d') . ")");

    // Verify world.fireEvent onLook with owner string, agent id, target, and input dictionary
    assertTest(str_contains($log57, 'world.fireEvent: onLook($OWNER=_obj0 (column 1),$AGENT=p1_sec57,$TARGET='),
        "debug.log contains 'world.fireEvent: onLook(\$OWNER=_obj0 (column 1),\$AGENT=p1_sec57,\$TARGET=...'");
    assertTest(str_contains($log57, 'input={arg0=(S|i!_obj0|0.0), arg1=(S||0.0), cmd=(S|click|0.0), txtBox=(S||0.0), view=(S|scene|0.0)}'),
        "debug.log contains DimensioneX input dictionary with string tokens");

    @$pm->resetWorld($sec57WorldId);
}

// ---------------------------------------------------------------------------
// Section 58: Testing SmallBasic Reset Instruction & GameEngine::resetWorld()
// ---------------------------------------------------------------------------
if (shouldRun(58)) {
    echo "\n--- Section 58: Testing SmallBasic Reset Instruction & GameEngine::resetWorld() ---\n";

    $sec58WorldId = 'w_sec58_reset_' . rand(1000, 9999);
    $eng58 = new Dimx\GameEngine($pm, $sec58WorldId, __DIR__ . '/../docs/dxw-examples/world1.dxw', $baseUrl, ['debugTo' => 'file']);

    $sysFolder = Dimx\GameEngine::getSystemFolder();
    $logFile = $sysFolder . '/debug.log';
    if (file_exists($logFile)) {
        @unlink($logFile);
    }

    // 1. ActionsRunner sets $world->reset = true and logs "Action: RESET"
    $world58 = $eng58->loadOrSeedWorld();
    assertTest($world58->reset === false, "World initial reset flag is false");

    $runner58 = new Dimx\ActionsRunner($world58);
    $resReset = $runner58->run('Reset');
    assertTest($resReset === true, "ActionsRunner executes Reset statement successfully");
    assertTest($world58->reset === true, "World reset flag set to true by Reset instruction");

    $logContent = file_exists($logFile) ? file_get_contents($logFile) : '';
    assertTest(str_contains($logContent, "Action: RESET\n"), "debug.log contains 'Action: RESET'");

    // 2. Parenthesized Reset() syntax
    $world58->reset = false;
    $runner58->run('Reset()');
    assertTest($world58->reset === true, "World reset flag set to true by parenthesized Reset() instruction");

    // 3. Optional broadcast message argument with Reset
    $world58->reset = false;
    $p1 = new Dimx\Player($world58, 'Hero58', 'p_hero58');
    $world58->addPlayer($p1);
    $runner58->run('Reset "World is restarting now"');
    assertTest($world58->reset === true, "Reset with message sets world reset flag to true");
    $p1Msgs = $p1->drainConsole();
    assertTest(count($p1Msgs) > 0 && str_contains($p1Msgs[0], 'World is restarting now'), "Reset broadcasts notification message to players");

    // 4. End-to-end command execution triggering Reset
    // Set up an item with onUse event that executes Reset
    $world58->reset = false;
    $beach = $world58->getRoom('beach') ?? reset($world58->rooms);
    if ($beach !== null) {
        $p1->move($beach);
        $resetItem = new Dimx\Item($world58, 'Reset Crystal', 'reset_crystal');
        $world58->addItem($resetItem);
        $resetItem->move($beach);
        $evtReset = new Dimx\Event('reset_crystal.onUse', 'EVENT');
        $evtReset->actions = "Reset\n";
        $world58->registerEvent($evtReset);
    }
    // Mutate world state before Reset
    $world58->setProperty('custom_marker', 'mutated_before_reset');
    $pm->saveWorld($world58);

    if (file_exists($logFile)) {
        @unlink($logFile);
    }
    $initialToken = (string)$pm->getSetting($sec58WorldId, 'world_reset_token', '');

    // Human UI / JSON UI execution of 'use reset_crystal' command
    $ui58 = new Dimx\UIjson();
    $ui58->setEngine($eng58);
    $cmdRes = $eng58->processCommand('Hero58', 'use', 'reset_crystal', '', $ui58);

    assertTest(!empty($cmdRes['reset']), "processCommand returns reset => true when Reset is executed");
    assertTest(!empty($cmdRes['logged_out']), "processCommand returns logged_out => true upon world reset");

    $logContent2 = file_exists($logFile) ? file_get_contents($logFile) : '';
    assertTest(str_contains($logContent2, "Action: RESET\n"), "debug.log contains 'Action: RESET' during command execution");
    assertTest(str_contains($logContent2, "performing RESTART upon world reset flag\n"), "debug.log contains 'performing RESTART upon world reset flag'");

    // 5. Verify world was re-seeded and previous mutated state was wiped
    $reseededWorld = $eng58->loadOrSeedWorld();
    assertTest($reseededWorld->getProperty('custom_marker') === null, "Mutated world property is cleared after re-seeding");

    // 6. Verify world_reset_token has been updated in persistence
    $newToken = (string)$pm->getSetting($sec58WorldId, 'world_reset_token', '');
    assertTest($newToken !== '' && $newToken !== $initialToken, "world_reset_token in persistence changed after reset");

    // 7. Verify UIjson payload reflects reset
    ob_start();
    $ui58->render($cmdRes);
    $jsonOut = ob_get_clean();
    $parsedJson = json_decode($jsonOut, true);
    assertTest(is_array($parsedJson), "UIjson produces valid JSON output for reset");
    assertTest(($parsedJson['status'] ?? '') === 'reset', "UIjson status is 'reset'");
    assertTest(!empty($parsedJson['reset']), "UIjson payload contains reset: true");

    // 8. Direct GameEngine::resetWorld() call
    $directResetWorld = $eng58->resetWorld();
    assertTest($directResetWorld instanceof Dimx\World, "GameEngine::resetWorld() returns a fresh World instance");
    assertTest($directResetWorld->engine === $eng58, "re-seeded World has engine property bound to GameEngine");

    // 9. Verify resetWorld(false) preserves saved player profiles in dimx_players
    $p58Save = new Dimx\Player($directResetWorld, 'CrisResetTest', 'p_cris58');
    $p58Save->score = 150;
    $p58Save->setProperty('Crediti', 75);
    $startR58 = $directResetWorld->getRoom('beach') ?? reset($directResetWorld->rooms);
    if ($startR58 instanceof Dimx\Room) {
        $p58Save->move($startR58);
    }
    $pm->savePlayer($p58Save);
    $pm->resetWorld($sec58WorldId, false);
    $worldAfterRestart = $eng58->loadOrSeedWorld();
    $p58Restored = new Dimx\Player($worldAfterRestart, 'CrisResetTest', 'p_cris58_2');
    $loadedOk = $pm->loadPlayerProfile($worldAfterRestart, $p58Restored);
    assertTest($loadedOk === true, "Saved player profile still exists in dimx_players after resetWorld(false)");
    assertTest($p58Restored->score === 150, "Player score (150) is preserved across world reset/restart");
    assertTest((int)$p58Restored->getProperty('Crediti') === 75, "Player custom properties (Crediti=75) are preserved across world reset/restart");
    assertTest($p58Restored->getRoom()?->id === $startR58?->id, "Player saved location is preserved across world reset/restart");

    // Verify resetWorld(true) purges player profiles when explicitly requested
    $pm->resetWorld($sec58WorldId, true);
    $p58Purged = new Dimx\Player($worldAfterRestart, 'CrisResetTest', 'p_cris58_3');
    assertTest($pm->loadPlayerProfile($worldAfterRestart, $p58Purged) === false, "resetWorld(true) purges player profile when purgePlayers is true");

    if (file_exists($logFile)) {
        @unlink($logFile);
    }
    @$pm->resetWorld($sec58WorldId);
}

// -------------------------------------------------------------
// Test 59: SmallBasic Array String Representation & fourinline line 204
// -------------------------------------------------------------
if (shouldRun(59)) {
    echo "\n--- Section 59: Testing SmallBasic Array String Representation [key1=val,key2=val,...] & fourinline.dxw line 204 ---\n";

    // 1. Static formatArray formatting
    assertTest(\Dimx\ActionsRunner::formatArray([]) === '[]', "Empty array formats as '[]'");
    assertTest(\Dimx\ActionsRunner::formatArray([1 => '(empty)', 2 => '(empty)']) === '[1=(empty),2=(empty)]', "1-based indexed array formats as '[1=(empty),2=(empty)]'");
    assertTest(\Dimx\ActionsRunner::formatArray(['hp' => 100, 'mp' => 50]) === '[hp=100,mp=50]', "Associative array formats as '[hp=100,mp=50]'");
    assertTest(\Dimx\ActionsRunner::formatArray(['items' => [1 => 'sword', 2 => 'shield']]) === '[items=[1=sword,2=shield]]', "Nested array formats recursively");
    assertTest(\Dimx\ActionsRunner::formatArray(['active' => true, 'dead' => false, 'extra' => null]) === '[active=true,dead=false,extra=]', "Array with booleans/null formats cleanly");

    // 2. DxwLoader ARRAY directive 1-based indexing verification
    $fourDFile = __DIR__ . '/../docs/dxw-examples/fourinline.dxw';
    $loaderFour = new \Dimx\DxwLoader();
    $fourLoaded = $loaderFour->load($fourDFile);
    assertTest(array_keys($fourLoaded->sets['players']) === [1, 2], "fourinline.dxw ARRAY players loads with 1-based index keys [1, 2]");
    assertTest(array_keys($fourLoaded->sets['opposite']) === [1, 2, 3, 4, 5, 6, 7, 8], "fourinline.dxw ARRAY opposite loads with 1-based index keys 1 to 8");

    // 3. ActionsRunner SmallBasic concatenation with array
    $sec59World = new \Dimx\World('w_sec59', 'Section 59 World');
    $p1 = new \Dimx\Player($sec59World, 'Champion', 'p_champ');
    $sec59World->addPlayer($p1);
    $sec59World->sets['players'] = [1 => $p1, 2 => '(empty)'];
    $sec59World->setProperty('players', [1 => $p1, 2 => '(empty)']);
    $sec59World->setProperty('nplayers', 1);
    $sec59World->setProperty('target_players', 2);

    $runner59 = new \Dimx\ActionsRunner($sec59World, null, $p1);

    // Expression concatenation
    $concatRes = $runner59->run('return "Players: " + players');
    assertTest($concatRes === 'Players: [1=Champion,2=(empty)]', "SmallBasic concatenation with array returns 1-based formatted string (got: " . var_export($concatRes, true) . ")");

    // 4. Exact fourinline.dxw line 204
    $line204Script = 'Speak "You are not one of the players - sorry. You are welcome to stay as a watcher." + nplayers + " :: " + target_players + " :: " + players';
    $runner59->run($line204Script);
    $lastMsg = end($sec59World->chatQueue);
    $expectedMsg = 'You are not one of the players - sorry. You are welcome to stay as a watcher.1 :: 2 :: [1=Champion,2=(empty)]';
    assertTest(($lastMsg['text'] ?? '') === $expectedMsg, "fourinline.dxw line 204 Speak generates formatted message: " . var_export($lastMsg['text'] ?? '', true));

    // 5. Direct Speak array
    $runner59->run('Speak players');
    $lastMsg2 = end($sec59World->chatQueue);
    assertTest(($lastMsg2['text'] ?? '') === '[1=Champion,2=(empty)]', "Speak players directly outputs array representation: " . var_export($lastMsg2['text'] ?? '', true));

    // 6. Split() and NewArray() 1-based index keys
    $splitRes = $runner59->run('return Split("apple,banana,cherry", ",")');
    assertTest(array_keys($splitRes) === [1, 2, 3], "Split() returns 1-based indexed array keys [1, 2, 3]");
    $newArr = $runner59->run('return NewArray("alpha,beta,gamma")');
    assertTest(array_keys($newArr) === [1, 2, 3], "NewArray() returns 1-based indexed array keys [1, 2, 3]");

    // 7. Dynamic 1-based array element assignment
    $runner59->run('testArr(1) = "first"');
    $runner59->run('testArr(2) = "second"');
    $arrVal = $runner59->getVariable('testArr');
    assertTest(is_array($arrVal) && array_keys($arrVal) === [1, 2], "Dynamic array assignment testArr(1)=..., testArr(2)=... starts at index 1");
    assertTest($runner59->run('return testArr(1)') === 'first', "testArr(1) returns 'first'");
    assertTest($runner59->run('return testArr(2)') === 'second', "testArr(2) returns 'second'");

    // 8. Display / Print array
    $runner59->run('Print players');
    $runner59->run('Display players');

    // 9. Test fourinline.dxw file contains updated line 204
    $fourContent = file_get_contents($fourDFile);
    assertTest(str_contains($fourContent, 'Speak "You are not one of the players - sorry. You are welcome to stay as a watcher." + nplayers + " :: " + target_players + " :: " + players'), "fourinline.dxw line 204 matches exact expected expression");

    // 10. Equality comparison with game objects across sessions (findUser)
    $pChampOldSession = new \Dimx\Player($sec59World, 'Champion', 'p_champ_oldsession');
    $pChampOldSession->numericId = $p1->numericId;
    $pCiccio = new \Dimx\Player($sec59World, 'ciccio', 'p_ciccio_123');
    $pCiccio->numericId = 9999;
    $sec59World->sets['players'] = [1 => $pChampOldSession, 2 => $pCiccio];
    $sec59World->setProperty('players', [1 => $pChampOldSession, 2 => $pCiccio]);

    $runner59->setLocalVar('user', $p1);
    $eqRes1 = $runner59->run('return user = players(1)');
    assertTest($eqRes1 === true, "user = players(1) is true for player across sessions (same account)");
    $eqRes2 = $runner59->run('return user = players(2)');
    assertTest($eqRes2 === false, "user = players(2) is false for different players");

    $findUserTestScript = <<<'SB'
For i=1 To SetLen(players)
    If user = players(i)
        Return i
    End_If
Next
Return 0
SB;
    $foundUserIdx = $runner59->run($findUserTestScript);
    assertTest($foundUserIdx === 1, "findUser(user) successfully finds matching player index (got: {$foundUserIdx})");

    // Scalar-to-object comparison
    assertTest($runner59->run('return user = "Champion"') === true, "user = 'Champion' matches player by name");
    assertTest($runner59->run('return user = "' . $p1->id . '"') === true, "user = '<id>' matches player by ID");
}

// -------------------------------------------------------------
// Section 60: Testing WORLD Directives (NAME, VERSION, AUTHOR, SITE, GUI.LOGOSRC) & Login Form Layering
// -------------------------------------------------------------
if (shouldRun(60)) {
    echo "\n--- Section 60: Testing WORLD Directives & Login Form Layering ---\n";

    // 1. Test world3net.dxw directive parsing
    $loader = new \Dimx\DxwLoader('https://example.com');
    $w3 = $loader->load(dirname(__DIR__) . '/docs/dxw-examples/world3net.dxw');

    assertTest($w3->getProperty('NAME') === 'The Beach', "world3net.dxw NAME stored in world properties as 'The Beach'");
    assertTest($w3->name === 'The Beach', "world3net.dxw name property is 'The Beach'");
    assertTest($w3->getProperty('VERSION') === '2.30', "world3net.dxw VERSION stored in world properties as '2.30'");
    assertTest($w3->version === '2.30', "world3net.dxw version property is '2.30'");
    assertTest($w3->getProperty('AUTHOR') === 'Cris', "world3net.dxw AUTHOR stored in world properties as 'Cris'");
    assertTest($w3->author === 'Cris', "world3net.dxw author property is 'Cris'");
    assertTest($w3->getProperty('SITE') === 'https://www.dimensionex.net/thebeach/multiplayer.htm', "world3net.dxw SITE stored in world properties");
    assertTest($w3->site === 'https://www.dimensionex.net/thebeach/multiplayer.htm', "world3net.dxw site property matches SITE directive");
    assertTest(str_contains((string)$w3->getProperty('GUI.LOGOSRC'), 'thebeachfront.jpg'), "world3net.dxw GUI.LOGOSRC stored in world properties");
    assertTest(str_contains((string)$w3->getProperty('LOGOSRC'), 'thebeachfront.jpg'), "world3net.dxw LOGOSRC stored in world properties");
    assertTest(str_contains((string)$w3->logoSrc, 'thebeachfront.jpg'), "world3net.dxw logoSrc property matches LOGOSRC");

    // 2. Test world2.dxw (LOGOSRC under WORLD section, AUTHOR, VERSION, no SITE)
    $w2 = $loader->load(__DIR__ . '/../docs/dxw-examples/world2.dxw');
    assertTest($w2->name === 'World 2', "world2.dxw name is 'World 2'");
    assertTest($w2->version === '1.9', "world2.dxw version is '1.9'");
    assertTest($w2->author === 'Cristiano Leoni', "world2.dxw author is 'Cristiano Leoni'");
    assertTest(str_contains((string)$w2->getProperty('GUI.LOGOSRC'), 'rana.gif'), "world2.dxw LOGOSRC under WORLD stored in GUI.LOGOSRC property");
    assertTest($w2->site === '', "world2.dxw site is empty when not specified");

    // 3. Test UIhtml::renderLogin() layering with world3net
    $eng60 = new \Dimx\GameEngine($pm, 'w_sec60_beach', dirname(__DIR__) . '/docs/dxw-examples/world3net.dxw');
    $ui60 = new \Dimx\UIhtml(null, $eng60);
    ob_start();
    $ui60->renderLogin();
    $html60 = (string)ob_get_clean();

    // Check lowest z-layer: logosrc background occupying whole width (stretch y dimension proportionally)
    assertTest(str_contains($html60, 'login-bg-layer'), "Login page includes lowest z-layer container (.login-bg-layer)");
    assertTest(str_contains($html60, 'z-index:0'), "Lowest z-layer has z-index:0");
    assertTest(str_contains($html60, 'width:100%'), "Lowest z-layer background occupies whole width (width:100%)");
    assertTest(str_contains($html60, 'thebeachfront.jpg'), "Lowest z-layer background image contains thebeachfront.jpg");
    assertTest(str_contains($html60, 'height:auto'), "Lowest z-layer background image stretches y dimension proportionally (height:auto)");

    // Check next layer: z-index:1 containing NAME, AUTHOR, VERSION, SITE, login form
    assertTest(str_contains($html60, 'login-layer'), "Login page includes next layer container (.login-layer)");
    assertTest(str_contains($html60, 'z-index:1'), "Next layer has z-index:1");
    assertTest(str_contains($html60, 'class="world-name"'), "Next layer contains world name container");
    assertTest(str_contains($html60, 'The Beach'), "Next layer renders world NAME 'The Beach'");
    assertTest(str_contains($html60, 'class="world-author">by Cris</span>'), "Next layer renders 'by Cris'");
    assertTest(str_contains($html60, 'class="world-version">ver. 2.30</span>'), "Next layer renders 'ver. 2.30'");
    assertTest(str_contains($html60, 'href="https://www.dimensionex.net/thebeach/multiplayer.htm"'), "Next layer renders link to SITE");
    assertTest(str_contains($html60, '<form method="POST">'), "Next layer contains login form");
    assertTest(str_contains($html60, 'name="username"'), "Next layer contains login form username field");

    // Verify ordering of elements in DOM:
    // lowest z-layer bg -> next layer content (NAME -> break -> by AUTHOR -> break -> ver. VERSION -> break -> form)
    $posBg      = strpos($html60, '<div class="login-bg-layer">');
    $posName    = strpos($html60, '<div class="world-name">');
    $posAuthor  = strpos($html60, 'by Cris');
    $posVer     = strpos($html60, 'ver. 2.30');
    $posForm    = strpos($html60, '<form method="POST">');

    assertTest($posBg !== false && $posName !== false && $posBg < $posName, "logosrc background layer appears before foreground content layer in DOM");
    assertTest($posName < $posAuthor, "NAME appears before 'by AUTHOR'");
    assertTest($posAuthor < $posVer, "'by AUTHOR' appears before 'ver. VERSION'");
    assertTest($posVer < $posForm, "'ver. VERSION' appears before login form");

    // Verify line breaks between elements
    $nameToAuthor = substr($html60, $posName, $posAuthor - $posName);
    $authorToVer  = substr($html60, $posAuthor, $posVer - $posAuthor);
    $verToForm    = substr($html60, $posVer, $posForm - $posVer);

    assertTest(str_contains($nameToAuthor, '<br>'), "Break (<br>) exists between NAME and by AUTHOR");
    assertTest(str_contains($authorToVer, '<br>'), "Break (<br>) exists between by AUTHOR and ver. VERSION");
    assertTest(str_contains($verToForm, '<br>'), "Break (<br>) exists between ver. VERSION and login form");

    // 4. Test minimal world without AUTHOR, SITE, LOGOSRC
    $customDxw = "WORLD\nNAME Custom Land\nVERSION 5.0\nEND_WORLD\nROOMS\nROOM start, \"Start\"\nEND_ROOMS\n";
    $tmpDxw = sys_get_temp_dir() . '/custom_' . uniqid() . '.dxw';
    file_put_contents($tmpDxw, $customDxw);

    $engCustom = new \Dimx\GameEngine($pm, 'w_sec60_custom', $tmpDxw);
    $uiCustom = new \Dimx\UIhtml(null, $engCustom);
    ob_start();
    $uiCustom->renderLogin();
    $htmlCustom = (string)ob_get_clean();
    @unlink($tmpDxw);

    assertTest(!str_contains($htmlCustom, '<div class="login-bg-layer">'), "No background image layer rendered when LOGOSRC is absent");
    assertTest(str_contains($htmlCustom, 'Custom Land'), "World NAME 'Custom Land' is rendered");
    assertTest(str_contains($htmlCustom, 'ver. 5.0'), "ver. 5.0 is rendered when VERSION is present");
    assertTest(!str_contains($htmlCustom, 'by '), "'by AUTHOR' is NOT rendered when AUTHOR is absent");
    assertTest(!str_contains($htmlCustom, 'class="world-site"'), "Site link is NOT rendered when SITE is absent");
}

// -------------------------------------------------------------
// Section 61: Testing Who's Online - The players view
// (multiplayer.php?view=players & format=extended)
// -------------------------------------------------------------
if (shouldRun(61)) {
    echo "\n--- Section 61: Testing Who's Online - The players view ---\n";

    $sec61WorldId = 'test_w_sec61_' . uniqid();
    $serverW61 = [
        'DIMX_WORLD_ID'   => $sec61WorldId,
        'DIMX_WORLD_FILE' => __DIR__ . '/../docs/dxw-examples/world2.dxw',
    ];

    // 1. Initial empty world: view=players should output "Server up!"
    $outEmpty = runMultiplayer(['view' => 'players'], [], $serverW61);
    assertTest(str_contains($outEmpty, 'Server up!'), "Initial empty world outputs 'Server up!'");
    assertTest(str_contains($outEmpty, '- Players</title>'), "Output contains '<title>... - Players</title>'");
    assertTest(str_contains($outEmpty, '<body') && str_contains($outEmpty, 'bgcolor='), "Output includes body with bgcolor");
    assertTest(!str_contains($outEmpty, 'players'), "Initial empty world does NOT contain 'players' count");
    assertTest(!str_contains($outEmpty, '<b>'), "Initial empty world does NOT list any player bold tags");

    // 2. Initial empty world: view=players&format=extended
    $outEmptyExt = runMultiplayer(['view' => 'players', 'format' => 'extended'], [], $serverW61);
    assertTest(str_contains($outEmptyExt, 'Server up!'), "Extended empty world outputs 'Server up!'");
    assertTest(str_contains($outEmptyExt, '<br/><br/>'), "Extended empty world includes '<br/><br/>'");
    assertTest(!str_contains($outEmptyExt, 'is in'), "Extended empty world has no 'is in' lines");

    // 3. Connect 1 player (PlayerOne)
    $p1Login = runMultiplayer([
        'username' => 'PlayerOne',
        'password' => 'secret1',
        'cmd'      => 'look',
    ], [], $serverW61);

    // Test view=players with 1 player
    $out1 = runMultiplayer(['view' => 'players'], [], $serverW61);
    assertTest(str_contains($out1, '1 players'), "view=players with 1 player outputs '1 players'");
    assertTest(!str_contains($out1, 'Server up!'), "view=players with active players does NOT output 'Server up!'");
    assertTest(!str_contains($out1, 'PlayerOne'), "Standard view=players does NOT list player names");

    // Test view=players&format=extended with 1 player
    $out1Ext = runMultiplayer(['view' => 'players', 'format' => 'extended'], [], $serverW61);
    assertTest(str_contains($out1Ext, '1 players'), "Extended view with 1 player outputs '1 players'");
    assertTest(str_contains($out1Ext, '<br/><br/>'), "Extended view includes '<br/><br/>'");
    assertTest(str_contains($out1Ext, '<b>PlayerOne</b> is in '), "Extended view includes '<b>PlayerOne</b> is in <room>'");

    // 4. Connect second player (PlayerTwo)
    $p2Login = runMultiplayer([
        'username' => 'PlayerTwo',
        'password' => 'secret2',
        'cmd'      => 'look',
    ], [], $serverW61);

    // Test view=players with 2 players
    $out2 = runMultiplayer(['view' => 'players'], [], $serverW61);
    assertTest(str_contains($out2, '2 players'), "view=players with 2 players outputs '2 players'");

    // Test view=players&format=extended with 2 players
    $out2Ext = runMultiplayer(['view' => 'players', 'format' => 'extended'], [], $serverW61);
    assertTest(str_contains($out2Ext, '2 players'), "Extended view with 2 players outputs '2 players'");
    assertTest(str_contains($out2Ext, '<b>PlayerOne</b> is in '), "Extended view lists PlayerOne");
    assertTest(str_contains($out2Ext, '<b>PlayerTwo</b> is in '), "Extended view lists PlayerTwo");

    // 5. JSON formats
    $jsonStandard = runMultiplayer(['view' => 'players', 'format' => 'json'], [], $serverW61);
    $dataStd = json_decode($jsonStandard, true);
    assertTest(is_array($dataStd) && ($dataStd['count'] ?? 0) === 2, "JSON view=players returns count: 2");

    $jsonExt = runMultiplayer(['view' => 'players', 'format' => 'extended', 'ui' => 'json'], [], $serverW61);
    $dataExt = json_decode($jsonExt, true);
    assertTest(is_array($dataExt) && count($dataExt['players'] ?? []) === 2, "JSON view=players&format=extended returns players list of 2");

    // Clean up
    @$pm->resetWorld($sec61WorldId);
}

// -------------------------------------------------------------
// Section 62: Testing Player Inactivity Timeout (30s) at Tick Event & Nickname Conflict Check at Login
// -------------------------------------------------------------
if (shouldRun(62)) {
    echo "\n--- Section 62: Testing Player Inactivity Timeout (30s) at Tick Event & Nickname Conflict Check at Login ---\n";

    $sec62WorldId = 'test_w_sec62_' . uniqid();
    $serverW62 = [
        'DIMX_WORLD_ID'   => $sec62WorldId,
        'DIMX_WORLD_FILE' => dirname(__DIR__) . '/docs/dxw-examples/world3net.dxw',
    ];

    // Part 1: Verify Player instance records timestamp on construct and interaction
    $pTest = new \Dimx\Player(null, 'Alice');
    assertTest(isset($pTest->lastActive) && $pTest->lastActive > 0, "Player instance has lastActive property populated (> 0)");
    assertTest(isset($pTest->lastInteraction) && $pTest->lastInteraction > 0, "Player instance has lastInteraction property populated (> 0)");
    assertTest($pTest->lastActive === $pTest->lastInteraction, "lastActive matches lastInteraction on initialization");

    $pastTime = time() - 100;
    $pTest->recordInteraction($pastTime);
    assertTest($pTest->lastActive === $pastTime, "recordInteraction updates lastActive");
    assertTest($pTest->lastInteraction === $pastTime, "recordInteraction updates lastInteraction");

    // Part 2: Verify Tick kills players with > 30s inactivity
    $w62 = new \Dimx\World($sec62WorldId, 'TimeoutWorld');
    $room = new \Dimx\Room($w62, 'Lobby', 'lobby');
    $w62->addRoom($room);

    $pActive = new \Dimx\Player($w62, 'ActivePlayer', 'p_act');
    $pActive->recordInteraction(time() - 10); // 10s ago (< 30s)
    $w62->addPlayer($pActive);
    $room->addObject($pActive);

    $pStale = new \Dimx\Player($w62, 'StalePlayer', 'p_stale');
    $pStale->recordInteraction(time() - 35); // 35s ago (> 30s)
    $w62->addPlayer($pStale);
    $room->addObject($pStale);

    assertTest(isset($w62->players['p_act']), "Active player present in world before tick");
    assertTest(isset($w62->players['p_stale']), "Stale player present in world before tick");

    // Execute clock tick
    $w62->tick(force: true);

    assertTest(isset($w62->players['p_act']), "Active player survives tick (< 30s inactivity)");
    assertTest(!isset($w62->players['p_stale']), "Stale player killed at tick (> 30s inactivity)");
    assertTest(!isset($room->contents['p_stale']), "Stale player removed from room container contents");

    // Part 3: Test World::isNameInUse()
    $npc = new \Dimx\Character($w62, 'Old Sailor', 'sailor');
    $w62->addCharacter($npc);

    assertTest($w62->isNameInUse('ActivePlayer') === true, "isNameInUse matches active player name");
    assertTest($w62->isNameInUse('activeplayer') === true, "isNameInUse is case-insensitive for active player name");
    assertTest($w62->isNameInUse('Old Sailor') === true, "isNameInUse matches character display name");
    assertTest($w62->isNameInUse('sailor') === true, "isNameInUse matches character ID");
    assertTest($w62->isNameInUse('SAILOR') === true, "isNameInUse is case-insensitive for character ID");
    assertTest($w62->isNameInUse('NonExistent') === false, "isNameInUse returns false for unused name");
    assertTest($w62->isNameInUse('StalePlayer') === false, "isNameInUse returns false for player who was killed");

    // Part 4: Integration test via multiplayer.php login
    // 4a. Log in initial player 'Alice62'
    $loginAlice = runMultiplayer([
        'format'   => 'json',
        'username' => 'Alice62',
        'password' => 'secret123',
        'cmd'      => 'look',
    ], [], $serverW62);
    $dataAlice = json_decode($loginAlice, true);
    assertTest(($dataAlice['success'] ?? false) === true, "Alice62 logged in successfully");

    // 4b. Another user tries to log in with SAME nickname 'Alice62'
    $loginConflict = runMultiplayer([
        'format'   => 'json',
        'username' => 'Alice62',
        'password' => 'secret123',
        'cmd'      => 'login',
    ], [], $serverW62);
    $dataConflict = json_decode($loginConflict, true);
    assertTest(($dataConflict['success'] ?? true) === false, "Login with already used nickname rejected");
    assertTest(($dataConflict['status'] ?? '') === 'login_required', "Rejected login status is 'login_required'");
    assertTest(($dataConflict['error'] ?? '') === 'Invalid nickname - choose another', "Error is 'Invalid nickname - choose another'");

    // 4c. User tries to log in with existing NPC Character name in world3net ('surfer')
    $loginNpc = runMultiplayer([
        'format'   => 'json',
        'username' => 'surfer',
        'password' => 'pass123',
        'cmd'      => 'look',
    ], [], $serverW62);
    $dataNpc = json_decode($loginNpc, true);
    assertTest(($dataNpc['success'] ?? true) === false, "Login with NPC Character nickname rejected");
    assertTest(($dataNpc['error'] ?? '') === 'Invalid nickname - choose another', "NPC nickname collision returns 'Invalid nickname - choose another'");

    // 4d. HTML client receives "Invalid nickname - choose another"
    $loginHtmlConflict = runMultiplayer([
        'username' => 'Alice62',
        'password' => 'secret123',
    ], [], $serverW62);
    assertTest(str_contains($loginHtmlConflict, 'Invalid nickname - choose another'), "UIhtml renders 'Invalid nickname - choose another' error");

    // Clean up
    @$pm->resetWorld($sec62WorldId);
}

// -------------------------------------------------------------
// Section 63: Testing PeopleContainer Object Entry & Scene Refresh Dispatch with Deduplication
// -------------------------------------------------------------
if (shouldRun(63)) {
    echo "\n--- Section 63: Testing PeopleContainer Object Entry & Scene Refresh Dispatch with Deduplication ---\n";

    $sec63WorldId = 'test_w_sec63_' . uniqid();
    $serverW63 = [
        'DIMX_WORLD_ID'   => $sec63WorldId,
        'DIMX_WORLD_FILE' => dirname(__DIR__) . '/docs/dxw-examples/world3net.dxw',
    ];

    // Part 1: Unit test with Room and Players
    $sec63DataDir = __DIR__ . '/data_test_sec63_' . uniqid();
    $sec63Pm = new \Dimx\PersistenceManager([], $sec63DataDir);
    $w63 = new \Dimx\World($sec63WorldId, 'Sec63 World');
    $w63->persistence = $sec63Pm;
    $startRoom = new \Dimx\Room($w63, 'Starting Room', 'start_room');
    $otherRoom = new \Dimx\Room($w63, 'Other Room', 'other_room');
    $w63->addRoom($startRoom);
    $w63->addRoom($otherRoom);

    // Add Player1 to startRoom
    $p1 = new \Dimx\Player($w63, 'PlayerOne', 'p_one');
    $w63->addPlayer($p1);
    $p1->move($startRoom);

    // Initial state: drain any commands from initial placement
    $p1->drainCommands();
    $sec63Pm->drainCommands($sec63WorldId, 'PlayerOne');
    assertTest($p1->getPendingCommands() === [], "Player1 has empty pending commands after initial drain");
    assertTest($sec63Pm->hasCommand($sec63WorldId, 'PlayerOne', 'refresh!scene') === false, "Persistence has no pending refresh!scene for Player1");

    // Player2 joins the same room (startRoom)
    $p2 = new \Dimx\Player($w63, 'PlayerTwo', 'p_two');
    $w63->addPlayer($p2);
    $p2->move($startRoom);

    // Player1 must have received refresh!scene
    assertTest(in_array('refresh!scene', $p1->getPendingCommands(), true), "Player1 received refresh!scene when Player2 joined room");
    assertTest($sec63Pm->hasCommand($sec63WorldId, 'PlayerOne', 'refresh!scene') === true, "Persistence recorded refresh!scene for Player1");

    // Part 2: Deduplication test
    // While refresh!scene is in Player1's queue, another object enters (e.g. items, or another player)
    $item1 = new \Dimx\Item($w63, 'Gold Coin', 'coin1');
    $startRoom->addObject($item1);
    $item2 = new \Dimx\Item($w63, 'Silver Coin', 'coin2');
    $startRoom->addObject($item2);

    // Player1 queue should have exactly one refresh!scene, not three
    $p1Pending = $p1->getPendingCommands();
    $refreshCount = count(array_filter($p1Pending, fn($c) => $c === 'refresh!scene'));
    assertTest($refreshCount === 1, "Player1 pendingCommands contains exactly one refresh!scene despite multiple object entries");

    // Draining persistence commands produces exactly one 'refresh!scene;'
    $drained = $sec63Pm->drainCommands($sec63WorldId, 'PlayerOne');
    assertTest($drained === 'refresh!scene;', "drainCommands for Player1 returned exactly 'refresh!scene;' without duplication");
    assertTest($sec63Pm->hasCommand($sec63WorldId, 'PlayerOne', 'refresh!scene') === false, "Persistence queue is empty after drain");

    // Part 3: Object departure triggers refresh for players remaining in room
    $p1->drainCommands();
    assertTest($p1->getPendingCommands() === [], "Player1 queue cleared");

    // Player2 moves from startRoom to otherRoom
    $p2->move($otherRoom);

    assertTest(in_array('refresh!scene', $p1->getPendingCommands(), true), "Player1 in startRoom received refresh!scene when Player2 left");
    $p1->drainCommands();
    $sec63Pm->drainCommands($sec63WorldId, 'PlayerOne');

    // Part 4: End-to-end multiplayer login integration test via runMultiplayer & runChat
    // 4a. Human Player1 logs into world3net
    $loginP1 = runMultiplayer([
        'username' => 'HumanAlpha',
        'password' => 'secret123',
        'cmd'      => 'look',
    ], [], $serverW63);
    assertTest(str_contains($loginP1, 'id="scene"'), "HumanAlpha logged in and received HTML scene");

    // Ensure HumanAlpha's command queue is drained/clean
    $pm->drainCommands($sec63WorldId, 'HumanAlpha');

    // 4b. Human Player2 logs into world3net (enters the same default starting room 'spiaggia2')
    $loginP2 = runMultiplayer([
        'username' => 'HumanBeta',
        'password' => 'secret123',
        'cmd'      => 'look',
    ], [], $serverW63);
    assertTest(str_contains($loginP2, 'id="scene"'), "HumanBeta logged in and received HTML scene");

    // 4c. HumanAlpha polls multiplayer.php?view=msgs (chat polling)
    $chatResp = runChat([
        'world_id' => $sec63WorldId,
        'player'   => 'HumanAlpha',
    ]);
    $chatData = json_decode($chatResp, true);
    assertTest(($chatData['ok'] ?? false) === true, "Chat poll for HumanAlpha succeeded");
    assertTest(isset($chatData['commands']), "Chat poll returned commands payload for HumanAlpha");
    assertTest(str_contains($chatData['commands'] ?? '', 'refresh!scene'), "HumanAlpha received refresh!scene command via chat polling");

    // 4d. Subsequent immediate chat poll has no leftover commands (drained)
    $chatResp2 = runChat([
        'world_id' => $sec63WorldId,
        'player'   => 'HumanAlpha',
    ]);
    $chatData2 = json_decode($chatResp2, true);
    assertTest(!isset($chatData2['commands']) || empty($chatData2['commands']), "Subsequent chat poll has no pending commands");

    // 4e. HumanBeta exits the room by moving to spiaggia3 via LINK w24
    $moveBeta = runMultiplayer([
        'username' => 'HumanBeta',
        'password' => 'secret123',
        'format'   => 'json',
        'cmd'      => 'go',
        'dir'      => 'w24',
    ], [], $serverW63);
    $dataMoveBeta = json_decode($moveBeta, true);
    assertTest(($dataMoveBeta['success'] ?? false) === true, "HumanBeta moved via exit w24");

    // HumanAlpha (staying behind in spiaggia2) must receive refresh!scene because HumanBeta left the room
    $chatRespExit = runChat([
        'world_id' => $sec63WorldId,
        'player'   => 'HumanAlpha',
    ]);
    $chatDataExit = json_decode($chatRespExit, true);
    assertTest(isset($chatDataExit['commands']), "Chat poll returned commands for HumanAlpha after HumanBeta exited room");
    assertTest(str_contains($chatDataExit['commands'] ?? '', 'refresh!scene'), "HumanAlpha received refresh!scene when HumanBeta exited room");

    // 4f. HumanBeta moves back to spiaggia2 via LINK w24
    $moveBetaBack = runMultiplayer([
        'username' => 'HumanBeta',
        'password' => 'secret123',
        'format'   => 'json',
        'cmd'      => 'go',
        'dir'      => 'w24',
    ], [], $serverW63);
    $dataMoveBack = json_decode($moveBetaBack, true);
    assertTest(($dataMoveBack['success'] ?? false) === true, "HumanBeta returned to spiaggia2 via exit w24");

    // HumanAlpha receives refresh!scene because HumanBeta re-entered
    $chatRespReenter = runChat([
        'world_id' => $sec63WorldId,
        'player'   => 'HumanAlpha',
    ]);
    $chatDataReenter = json_decode($chatRespReenter, true);
    assertTest(str_contains($chatDataReenter['commands'] ?? '', 'refresh!scene'), "HumanAlpha received refresh!scene when HumanBeta re-entered room");

    // 4g. HumanBeta logs out of the world while in the same room as HumanAlpha
    $logoutBeta = runMultiplayer([
        'username' => 'HumanBeta',
        'password' => 'secret123',
        'format'   => 'json',
        'cmd'      => 'logout',
    ], [], $serverW63);
    $dataLogout = json_decode($logoutBeta, true);
    assertTest(($dataLogout['logged_out'] ?? false) === true, "HumanBeta logged out successfully");

    // HumanAlpha receives refresh!scene because HumanBeta left on logout
    $chatRespLogout = runChat([
        'world_id' => $sec63WorldId,
        'player'   => 'HumanAlpha',
    ]);
    $chatDataLogout = json_decode($chatRespLogout, true);
    assertTest(str_contains($chatDataLogout['commands'] ?? '', 'refresh!scene'), "HumanAlpha received refresh!scene when HumanBeta left on logout");

    // 4h. Queue clearing on #scene render:
    // If a player has a pending refresh!scene in queue, rendering #scene clears it.
    $pm->queueCommand($sec63WorldId, 'HumanAlpha', 'refresh!scene');
    assertTest($pm->hasCommand($sec63WorldId, 'HumanAlpha', 'refresh!scene') === true, "refresh!scene is queued in persistence for HumanAlpha");

    // HumanAlpha renders #scene (e.g. sends 'look' command)
    $resetToken = (string)$pm->getSetting($sec63WorldId, 'world_reset_token', '');
    $renderScene = runMultiplayer([
        'username' => 'HumanAlpha',
        'password' => 'secret123',
        'cmd'      => 'look',
    ], [], $serverW63, [
        'dimx_player'            => 'HumanAlpha',
        'dimx_authenticated'     => true,
        'dimx_world_reset_token' => $resetToken,
    ]);
    assertTest(str_contains($renderScene, 'id="scene"'), "HumanAlpha rendered #scene HTML");

    // Any refresh!scene in persistence and in-memory must now be cleared
    assertTest($pm->hasCommand($sec63WorldId, 'HumanAlpha', 'refresh!scene') === false, "Rendering #scene cleared refresh!scene from persistence");
    $chatCheck = runChat([
        'world_id' => $sec63WorldId,
        'player'   => 'HumanAlpha',
    ]);
    $chatDataCheck = json_decode($chatCheck, true);
    assertTest(!isset($chatDataCheck['commands']) || empty($chatDataCheck['commands']), "No redundant refresh!scene returned via chat after rendering #scene");

    // 5. Test stale player pruning triggered by view=msgs polling
    // Re-login Player1 (HumanAlpha) and Player2 (HumanBeta)
    runMultiplayer([
        'username' => 'HumanAlpha',
        'password' => 'secret123',
        'cmd'      => 'look',
    ], [], $serverW63);
    runMultiplayer([
        'username' => 'HumanBeta',
        'password' => 'secret123',
        'cmd'      => 'look',
    ], [], $serverW63);

    // Drain pending commands for HumanAlpha so queue is clean
    $pm->drainCommands($sec63WorldId, 'HumanAlpha');

    // Make HumanBeta stale (idle beyond playerTimeout), HumanAlpha active (idle 5 seconds)
    $timeoutSec63 = (int)($config['playerTimeout'] ?? $config['player_timeout'] ?? 30);
    $wStale = $pm->loadWorld($sec63WorldId);
    $betaObj = $wStale->getPlayerByName('HumanBeta');
    $alphaObj = $wStale->getPlayerByName('HumanAlpha');
    assertTest($betaObj !== null && $alphaObj !== null, "Both players exist in world before stale check");
    $betaObj->lastInteraction = time() - ($timeoutSec63 + 10);
    $betaObj->lastActive = time() - ($timeoutSec63 + 10);
    $betaObj->setProperty('lastInteraction', time() - ($timeoutSec63 + 10));
    $betaObj->setProperty('lastActive', time() - ($timeoutSec63 + 10));
    $alphaOldTime = time() - 5;
    $alphaObj->lastInteraction = $alphaOldTime;
    $alphaObj->lastActive = $alphaOldTime;
    $alphaObj->setProperty('lastInteraction', $alphaOldTime);
    $alphaObj->setProperty('lastActive', $alphaOldTime);
    $alphaObj->drainCommands();
    $pm->saveWorld($wStale);

    // HumanAlpha polls multiplayer.php?view=msgs
    $pollResp = runMultiplayer([], ['view' => 'msgs', 'world_id' => $sec63WorldId, 'player' => 'HumanAlpha'], $serverW63);
    $pollData = json_decode($pollResp, true);
    assertTest(($pollData['ok'] ?? false) === true, "Polling view=msgs succeeded");
    assertTest(isset($pollData['commands']) && str_contains($pollData['commands'], 'refresh!scene'), "HumanAlpha received refresh!scene upon stale HumanBeta pruning");

    // Verify HumanBeta was removed from world, HumanAlpha remains and was touched (not stale)
    $wAfter = $pm->loadWorld($sec63WorldId);
    assertTest($wAfter->getPlayerByName('HumanBeta') === null, "Stale player HumanBeta was pruned from world");
    $alphaAfter = $wAfter->getPlayerByName('HumanAlpha');
    assertTest($alphaAfter !== null, "Active player HumanAlpha remains in world");
    assertTest($alphaAfter->lastInteraction > $alphaOldTime, "HumanAlpha interaction timestamp was updated by view=msgs polling");

    // Clean up
    @$pm->resetWorld($sec63WorldId);
    if (is_dir($sec63DataDir)) {
        array_map('unlink', glob("{$sec63DataDir}/*.*"));
        @rmdir($sec63DataDir);
    }
}

// =========================================================================
// Section 64: Testing SmallBasic Goal Instruction & Database Recording in dimx_goals
// =========================================================================
if (shouldRun(64)) {
    echo "\n--- Section 64: Testing SmallBasic Goal Instruction & Database Recording in dimx_goals ---\n";

    $sec64WorldId = 'test_w_sec64_' . bin2hex(random_bytes(4));
    $sec64World = new \Dimx\World($sec64WorldId, 'Goal World');
    $sec64World->version = '3.14';
    $sec64World->mode = 1;
    $sec64World->setProperty('mode', 1);
    $sec64World->persistence = $pm;

    $sec64Room = new \Dimx\Room($sec64World, 'Chamber of Victory');
    $sec64World->addRoom($sec64Room);

    $sec64Player = new \Dimx\Player($sec64World, 'Champion', 'p_champion', 'Hero');
    $sec64Player->score = 50;
    $sec64Player->move($sec64Room);
    $sec64World->addPlayer($sec64Player);

    // 1. Basic Goal execution without argument
    $pm->clearGoals($sec64WorldId);
    $runner1 = new \Dimx\ActionsRunner($sec64World, $sec64Room, $sec64Player, null);
    $ret1 = $runner1->run("Goal");

    assertTest($ret1 === true, "ActionsRunner executes 'Goal' successfully");
    assertTest($sec64World->mode === 0, "World mode changed to 0 upon Goal");
    assertTest($sec64World->getProperty('mode') === 0, "\$WORLD.mode property set to 0");
    assertTest($sec64Player->score === 60, "Player score incremented by 10 (50 -> 60)");

    $playerCons1 = implode(' ', $sec64Player->drainConsole());
    assertTest(str_contains($playerCons1, 'Champion') && str_contains($playerCons1, 'goal'), "Default goal message broadcast to player console: '{$playerCons1}'");

    $goals1 = $pm->getGoals($sec64WorldId);
    assertTest(count($goals1) === 1, "Goal event recorded in persistence (1 entry)");
    assertTest(($goals1[0]['player_name'] ?? '') === 'Champion', "Goal event player_name is 'Champion'");
    assertTest((int)($goals1[0]['score'] ?? 0) === 60, "Goal event score is 60");
    assertTest(($goals1[0]['world_version'] ?? '') === '3.14', "Goal event world_version is '3.14'");
    assertTest(str_contains($goals1[0]['message'] ?? '', 'Champion'), "Goal event message contains player name");

    // 2. Goal with custom message
    $sec64World->mode = 1;
    $runner2 = new \Dimx\ActionsRunner($sec64World, $sec64Room, $sec64Player, null);
    $runner2->run('Goal "Completed the epic quest!"');

    assertTest($sec64World->mode === 0, "World mode changed to 0 upon custom Goal");
    assertTest($sec64Player->score === 70, "Player score incremented by 10 (60 -> 70)");
    $playerCons2 = implode(' ', $sec64Player->drainConsole());
    assertTest(str_contains($playerCons2, 'Completed the epic quest!'), "Custom goal message broadcast to console: '{$playerCons2}'");

    $goals2 = $pm->getGoals($sec64WorldId);
    assertTest(count($goals2) === 2, "Persistence contains 2 goal events");
    assertTest(($goals2[0]['message'] ?? '') === 'Completed the epic quest!', "Most recent goal message is 'Completed the epic quest!'");

    // 3. Parenthesized syntax Goal("...") and Goal()
    $sec64World->mode = 1;
    $runner3 = new \Dimx\ActionsRunner($sec64World, $sec64Room, $sec64Player, null);
    $ret3 = $runner3->run('Goal("Victory via parens!")');
    assertTest($ret3 === true, "ActionsRunner executes Goal(\"...\") syntax");
    assertTest($sec64World->mode === 0, "World mode set to 0 by parenthesized Goal(...)");

    // 4. File-based fallback when database is offline
    $fileDataDir = sys_get_temp_dir() . '/dimx_goal_filetest_' . uniqid();
    @mkdir($fileDataDir, 0777, true);
    $filePm = new \Dimx\PersistenceManager([], $fileDataDir); // Empty db config forces file fallback
    $fileWorldId = 'file_world_test';
    $filePm->recordGoal($fileWorldId, 'FilePlayer', 42, '1.0', 'Offline achievement');
    $fileGoals = $filePm->getGoals($fileWorldId);
    assertTest(count($fileGoals) === 1, "File-based PersistenceManager records goal to JSONL when DB disconnected");
    assertTest(($fileGoals[0]['player_name'] ?? '') === 'FilePlayer', "File goal player_name is 'FilePlayer'");
    assertTest((int)($fileGoals[0]['score'] ?? 0) === 42, "File goal score is 42");
    assertTest(($fileGoals[0]['message'] ?? '') === 'Offline achievement', "File goal message matches");
    @unlink("{$fileDataDir}/goals_{$fileWorldId}.jsonl");
    @rmdir($fileDataDir);

    // 5. End-to-end integration: Look at surfer in world3net.dxw
    $w3Sec64Id = 'test_w3_goal_' . bin2hex(random_bytes(4));
    $w3File = __DIR__ . '/../../worlds/world3net.dxw';
    if (!file_exists($w3File)) {
        $w3File = __DIR__ . '/../docs/dxw-examples/world3net.dxw';
    }

    $pm->clearGoals($w3Sec64Id);
    $sec64Engine = new \Dimx\GameEngine($pm, $w3Sec64Id, $w3File);
    $w3World = $sec64Engine->loadOrSeedWorld();
    $surferEv = $w3World->getEvent('surfer.onLook');
    assertTest($surferEv !== null, "world3net.dxw loaded with surfer.onLook event");
    if ($surferEv !== null) {
        $surferEv->actions = "Goal \"Finished game\"\n" . ($surferEv->actions ?? '');
        $sec64Engine->pm->saveWorld($w3World);
    }

    // Connect player and look at surfer
    $player = $sec64Engine->ensurePlayer($w3World, 'GoalHunter');
    $surfer = $w3World->getCharacter('surfer');
    if ($surfer !== null && $player->getRoom() !== null) {
        $surfer->move($player->getRoom());
        $sec64Engine->pm->saveWorld($w3World);
    }
    $lookResult = $sec64Engine->processCommand('GoalHunter', 'look', 'surfer');
    assertTest(is_array($lookResult), "processCommand('GoalHunter', 'look', 'surfer') succeeded");

    $lookMsgs = implode(' ', $lookResult['messages'] ?? []);
    assertTest(str_contains($lookMsgs, 'Finished game'), "Response messages contain goal broadcast 'Finished game': '{$lookMsgs}'");

    // Verify chat messages contain surfer speech and voice broadcast
    $chatItems = $lookResult['chat'] ?? [];
    $chatTexts = array_column($chatItems, 'text');
    $chatAll = implode(' ', $chatTexts);
    assertTest(str_contains($chatAll, 'Finished game'), "Chat contains goal message 'Finished game'");

    // Check goals recorded in dimx_goals
    $w3Goals = $pm->getGoals($w3Sec64Id);
    assertTest(count($w3Goals) >= 1, "Goal recorded in database for world3net.dxw");
    $topGoal = $w3Goals[0];
    assertTest(($topGoal['player_name'] ?? '') === 'GoalHunter', "Goal record player_name is 'GoalHunter'");
    assertTest(($topGoal['message'] ?? '') === 'Finished game', "Goal record message is 'Finished game'");
    assertTest((int)($topGoal['score'] ?? 0) === 10, "GoalHunter score in goal record is 10");

    // Verify world mode became 0
    $w3Reloaded = $sec64Engine->loadOrSeedWorld();
    assertTest((int)$w3Reloaded->mode === 0, "world3net.dxw world mode is 0 after Goal execution");

    // 6. Test multiplayer.php?view=hof (Hall of Fame HTML and JSON views)
    $hofHtml = runMultiplayer(
        ['view' => 'hof'],
        [],
        ['DIMX_WORLD_ID' => $w3Sec64Id, 'DIMX_WORLD_FILE' => $w3File]
    );
    assertTest(str_contains($hofHtml, '<!DOCTYPE HTML'), "view=hof returns valid HTML document");
    assertTest(str_contains($hofHtml, 'Hall of Fame'), "view=hof contains 'Hall of Fame'");
    assertTest(str_contains($hofHtml, $w3World->getName()), "view=hof prints World name ('" . $w3World->getName() . "')");
    assertTest(str_contains($hofHtml, 'GoalHunter'), "view=hof table contains player 'GoalHunter'");
    assertTest(str_contains($hofHtml, 'Finished game'), "view=hof table contains goal message 'Finished game'");
    assertTest(str_contains($hofHtml, '<table') && str_contains($hofHtml, '>Date</th>') && str_contains($hofHtml, '>Player</th>'), "view=hof renders table with Date and Player headers");
    assertTest(str_contains($hofHtml, 'Back to game'), "view=hof contains link 'Back to game'");

    // Test view=hof in JSON format
    $hofJson = runMultiplayer(
        ['view' => 'hof', 'format' => 'json'],
        [],
        ['DIMX_WORLD_ID' => $w3Sec64Id, 'DIMX_WORLD_FILE' => $w3File]
    );
    $hofData = json_decode($hofJson, true);
    assertTest(is_array($hofData) && !empty($hofData['success']), "view=hof with format=json returns successful JSON response");
    assertTest(($hofData['view'] ?? '') === 'hof', "JSON response view is 'hof'");
    assertTest(($hofData['goals'][0]['player_name'] ?? '') === 'GoalHunter', "JSON goals list contains 'GoalHunter'");

    // Test view=hof with empty goals
    $emptyHofWorldId = 'test_w_empty_hof_' . bin2hex(random_bytes(4));
    $emptyHofHtml = runMultiplayer(
        ['view' => 'hof'],
        [],
        ['DIMX_WORLD_ID' => $emptyHofWorldId, 'DIMX_WORLD_FILE' => $w3File]
    );
    assertTest(str_contains($emptyHofHtml, 'Nobody was able to finish this game yet'), "Empty HOF displays 'Nobody was able to finish this game yet'");

    // Clean up
    @$pm->resetWorld($sec64WorldId);
    @$pm->clearGoals($sec64WorldId);
    @$pm->resetWorld($w3Sec64Id);
    @$pm->clearGoals($w3Sec64Id);
    @$pm->resetWorld($emptyHofWorldId);
    @$pm->clearGoals($emptyHofWorldId);
}

// -------------------------------------------------------------
// Section 65: Testing Login Attempt Logging to debug.log & Stale Player Pruning Inside Main Loop at Login
// -------------------------------------------------------------
if (shouldRun(65)) {
    echo "\n--- Section 65: Testing Login Attempt Logging to debug.log & Stale Player Pruning Inside Main Loop at Login ---\n";

    $sec65WorldId = 'test_w_sec65_' . uniqid();
    $serverW65 = [
        'DIMX_WORLD_ID'   => $sec65WorldId,
        'DIMX_WORLD_FILE' => dirname(__DIR__) . '/docs/dxw-examples/world3net.dxw',
    ];

    $logFile = \Dimx\GameEngine::getSystemFolder() . DIRECTORY_SEPARATOR . 'debug.log';
    $originalLog = file_exists($logFile) ? file_get_contents($logFile) : null;
    file_put_contents($logFile, ''); // Clear debug.log for isolated assertion

    // Step 1: User "Cris65" logs in as human player
    $loginHtml1 = runMultiplayer([
        'username' => 'Cris65',
        'password' => 'crisPass123',
    ], [], $serverW65);

    assertTest(str_contains($loginHtml1, '<!DOCTYPE html>'), "Cris65 received HTML scene upon initial login");
    assertTest(str_contains($loginHtml1, 'Cris65'), "Cris65 is displayed in HTML output");

    $logContent = file_get_contents($logFile);
    assertTest(str_contains($logContent, 'USER: Cris65 (p_'), "debug.log contains initial successful login with in-memory ID");
    assertTest(str_contains($logContent, 'STATUS: CONNECTED'), "debug.log contains STATUS: CONNECTED on successful login");
    assertTest(str_contains($logContent, 'COMMAND: login(,)'), "debug.log contains COMMAND: login(,)");

    // Step 2: Cris65 closed browser. Another tab or user immediately tries to log in with same name 'Cris65'
    file_put_contents($logFile, ''); // Clear log to inspect this specific request
    $loginConflictHtml = runMultiplayer([
        'username' => 'Cris65',
        'password' => 'crisPass123',
    ], [], $serverW65);

    assertTest(str_contains($loginConflictHtml, 'Invalid nickname - choose another'), "Login with active player returns 'Invalid nickname - choose another'");
    $logContentConflict = file_get_contents($logFile);
    assertTest(str_contains($logContentConflict, 'USER: Cris65'), "debug.log contains login attempt for Cris65");
    assertTest(str_contains($logContentConflict, 'STATUS: DISCONNECTED'), "debug.log contains STATUS: DISCONNECTED on nickname conflict");
    assertTest(str_contains($logContentConflict, 'COMMAND: login(,)'), "debug.log contains COMMAND: login(,) for rejected attempt");

    // Step 3: Test wrong password attempt is also logged to debug.log with STATUS: DISCONNECTED
    file_put_contents($logFile, '');
    $wrongPassHtml = runMultiplayer([
        'username' => 'Cris65',
        'password' => 'wrong_password_here',
    ], [], $serverW65);
    assertTest(str_contains($wrongPassHtml, 'Authentication failed') || str_contains($wrongPassHtml, 'Incorrect password'), "Wrong password returns authentication error");
    $logContentWrong = file_get_contents($logFile);
    assertTest(str_contains($logContentWrong, 'USER: Cris65'), "debug.log contains failed login attempt for Cris65 with wrong password");
    assertTest(str_contains($logContentWrong, 'STATUS: DISCONNECTED'), "debug.log contains STATUS: DISCONNECTED for wrong password attempt");

    // Step 4: Simulate timeout passing with no contact from Cris65 (closed browser)
    $timeoutSec = (int)($config['playerTimeout'] ?? $config['player_timeout'] ?? 30);
    $engine65 = new \Dimx\GameEngine($pm, $sec65WorldId, $serverW65['DIMX_WORLD_FILE'], '', ['debugTo' => 'file']);
    $w65 = $pm->loadWorld($sec65WorldId);
    $crisPlayer = $w65->getPlayerByName('Cris65');
    assertTest($crisPlayer !== null, "Cris65 exists in persisted world before timeout");
    $crisPlayer->lastInteraction = time() - ($timeoutSec + 10);
    $crisPlayer->lastActive = time() - ($timeoutSec + 10);
    $pm->saveWorld($w65);

    // Step 5: Cris65 returns and submits login with 'Cris65' and correct password
    file_put_contents($logFile, '');
    $loginHtmlReconnected = runMultiplayer([], [
        'username' => 'Cris65',
        'password' => 'crisPass123',
    ], $serverW65);

    assertTest(!str_contains($loginHtmlReconnected, 'Invalid nickname - choose another'), "Returning player after 35s is NOT blocked by nickname collision");
    assertTest(str_contains($loginHtmlReconnected, '<!DOCTYPE html>'), "Returning player receives HTML scene");
    assertTest(str_contains($loginHtmlReconnected, 'Cris65'), "Returning player scene includes Cris65");

    $logContentReconnected = file_get_contents($logFile);
    assertTest(str_contains($logContentReconnected, 'Pruning stale player Cris65'), "debug.log records stale player pruning of old Cris65 session");
    assertTest(str_contains($logContentReconnected, 'STATUS: CONNECTED'), "debug.log records STATUS: CONNECTED for reconnected Cris65");

    // Restore debug.log
    if ($originalLog !== null) {
        file_put_contents($logFile, $originalLog);
    } else {
        @unlink($logFile);
    }

    // Clean up
    @$pm->resetWorld($sec65WorldId);
}

// -------------------------------------------------------------
// Section 66: Testing UIhtml Sound & Music Support Property Storage, Snapshot Inspection & Audio Rendering
// -------------------------------------------------------------
if (shouldRun(66)) {
    echo "\n--- Section 66: Testing UIhtml Sound & Music Support Property Storage, Snapshot Inspection & Audio Rendering ---\n";

    // 1. UIhtml constructor defaults & methods
    $uiDefault = new \Dimx\UIhtml();
    assertTest($uiDefault->hasSounds() === true, "UIhtml default sounds is ON (true)");
    assertTest($uiDefault->hasMusic() === true, "UIhtml default music is ON (true)");

    $uiDefault->setSounds(false);
    $uiDefault->setMusic(false);
    assertTest($uiDefault->hasSounds() === false, "UIhtml setSounds(false) turns sounds OFF");
    assertTest($uiDefault->hasMusic() === false, "UIhtml setMusic(false) turns music OFF");

    // 2. Snapshot output on Player character
    $sec66WorldId = 'test_w_sec66_' . uniqid();
    $serverW66 = [
        'DIMX_WORLD_ID'   => $sec66WorldId,
        'DIMX_WORLD_FILE' => dirname(__DIR__) . '/docs/dxw-examples/world3net.dxw',
    ];

    // Login with Sounds & Music ON
    $sessionMusicOn = [];
    $htmlMusicOn = runMultiplayer([
        'username'   => 'AudioTester',
        'password'   => 'audioPass123',
        'sounds'     => '1',
        'music'      => '1',
        'has_sounds' => '1',
        'has_music'  => '1',
    ], $sessionMusicOn, $serverW66);

    assertTest(str_contains($htmlMusicOn, '<!DOCTYPE html>'), "AudioTester logged in successfully");
    assertTest(!isset($sessionMusicOn['dimx_sounds']), "Sound support is NOT stored in PHP \$_SESSION");
    assertTest(!isset($sessionMusicOn['dimx_music']), "Music support is NOT stored in PHP \$_SESSION");

    // Verify System Snapshot via $world->htmlAdminSnapshot()
    $engine66 = new \Dimx\GameEngine($pm, $sec66WorldId, $serverW66['DIMX_WORLD_FILE']);
    $w66 = $engine66->loadOrSeedWorld(false);
    $audioPlayer = $w66->getPlayerByName('AudioTester');
    assertTest($audioPlayer !== null, "AudioTester found in persisted world");
    assertTest($audioPlayer->getUI() instanceof \Dimx\UIhtml, "AudioTester has active UIhtml instance");
    assertTest($audioPlayer->getUI()->hasSounds() === true, "AudioTester UIhtml hasSounds() is true");
    assertTest($audioPlayer->getUI()->hasMusic() === true, "AudioTester UIhtml hasMusic() is true");

    $snapshotOn = $w66->htmlAdminSnapshot();
    assertTest(str_contains($snapshotOn, 'sound support: ON'), "System Snapshot contains 'sound support: ON'");
    assertTest(str_contains($snapshotOn, 'music support: ON'), "System Snapshot contains 'music support: ON'");

    // Login with Sounds & Music OFF
    $sessionMusicOff = [];
    $htmlMusicOff = runMultiplayer([
        'username'   => 'SilentTester',
        'password'   => 'silentPass123',
        'has_sounds' => '1',
        'has_music'  => '1',
    ], $sessionMusicOff, $serverW66);

    assertTest(str_contains($htmlMusicOff, '<!DOCTYPE html>'), "SilentTester logged in successfully");
    assertTest(!isset($sessionMusicOff['dimx_sounds']), "Sound support is NOT stored in PHP \$_SESSION for SilentTester");
    assertTest(!isset($sessionMusicOff['dimx_music']), "Music support is NOT stored in PHP \$_SESSION for SilentTester");

    $w66Reloaded = $engine66->loadOrSeedWorld(false);
    $silentPlayer = $w66Reloaded->getPlayerByName('SilentTester');
    assertTest($silentPlayer !== null, "SilentTester found in persisted world");
    assertTest($silentPlayer->getUI() instanceof \Dimx\UIhtml, "SilentTester has active UIhtml instance");
    assertTest($silentPlayer->getUI()->hasSounds() === false, "SilentTester UIhtml hasSounds() is false");
    assertTest($silentPlayer->getUI()->hasMusic() === false, "SilentTester UIhtml hasMusic() is false");

    $snapshotOff = $w66Reloaded->htmlAdminSnapshot();
    assertTest(str_contains($snapshotOff, 'sound support: OFF'), "System Snapshot contains 'sound support: OFF'");
    assertTest(str_contains($snapshotOff, 'music support: OFF'), "System Snapshot contains 'music support: OFF'");

    // 3. Audio / Background music rendering behavior
    // For AudioTester (music ON), playBackground queues music
    $audioPlayer->playBackground('test_track.mp3', true);
    assertTest($audioPlayer->backgroundSound !== null, "playBackground queues sound for AudioTester (music ON)");

    // For SilentTester (music OFF), playBackground is ignored
    $queued = $silentPlayer->playBackground('test_track.mp3', true);
    assertTest($queued === false, "playBackground returns false for SilentTester (music OFF)");
    assertTest($silentPlayer->backgroundSound === null, "playBackground does NOT queue sound for SilentTester");

    // 4. PlayBackground player vs room isolation
    $audioPlayerReloaded = $w66Reloaded->getPlayerByName('AudioTester') ?? $audioPlayer;
    $audioPlayerReloaded->drainBackgroundSound();
    $secondPlayer = new \Dimx\Player($w66Reloaded, 'SecondListener', 'p_second_66');
    $secondPlayer->setUI(new \Dimx\UIhtml());
    $secondPlayer->setMusic(true);
    $sharedRoom = $audioPlayerReloaded->getRoom() ?? reset($w66Reloaded->rooms);
    $audioPlayerReloaded->move($sharedRoom);
    $secondPlayer->move($sharedRoom);
    $w66Reloaded->addPlayer($secondPlayer);
    $sharedRoom->backgroundMusic = null;
    $sharedRoom->setProperty('backgroundMusic', null);

    $runner66 = new \Dimx\ActionsRunner($w66Reloaded, $sharedRoom, $audioPlayerReloaded);
    $runner66->run('PlayBackground $AGENT, "player_only.mp3", 0');
    assertTest($audioPlayerReloaded->backgroundSound !== null && str_contains($audioPlayerReloaded->backgroundSound, 'player_only.mp3'), "PlayBackground \$AGENT queues track for target player");
    assertTest($sharedRoom->getBackgroundMusic() === null, "PlayBackground \$AGENT leaves player's room backgroundMusic untouched");
    assertTest($secondPlayer->backgroundSound === null, "PlayBackground \$AGENT leaves other players in the same room untouched");

    $audioPlayerReloaded->drainBackgroundSound();
    $runner66->run('PlayBackground ' . $sharedRoom->id . ', "room_wide.mp3", 1');
    assertTest($sharedRoom->getBackgroundMusic() !== null && str_contains($sharedRoom->getBackgroundMusic()['src'], 'room_wide.mp3'), "PlayBackground room sets backgroundMusic on the room");
    assertTest($audioPlayerReloaded->backgroundSound !== null && str_contains($audioPlayerReloaded->backgroundSound, 'room_wide.mp3'), "PlayBackground room queues track for first player in room");
    assertTest($secondPlayer->backgroundSound !== null && str_contains($secondPlayer->backgroundSound, 'room_wide.mp3'), "PlayBackground room queues track for second player in room");

    // 4b. PlayBackground $WORLD broadcasts to connected players without persisting on $WORLD (DimX World.java:1839-1854)
    $audioPlayerReloaded->drainBackgroundSound();
    $secondPlayer->drainBackgroundSound();
    $w66Reloaded->backgroundMusic = null;
    $w66Reloaded->setProperty('backgroundMusic', null);
    $runner66->run('PlayBackground $WORLD, "takeachance.mp3", false');
    assertTest(
        $audioPlayerReloaded->backgroundSound !== null && str_contains($audioPlayerReloaded->backgroundSound, 'takeachance.mp3') && $audioPlayerReloaded->backgroundSoundLoop === false,
        "PlayBackground \$WORLD queues takeachance.mp3 with loop=false for connected player"
    );
    assertTest(
        $secondPlayer->backgroundSound !== null && str_contains($secondPlayer->backgroundSound, 'takeachance.mp3') && $secondPlayer->backgroundSoundLoop === false,
        "PlayBackground \$WORLD queues takeachance.mp3 with loop=false for all connected players"
    );
    assertTest(
        $w66Reloaded->getBackgroundMusic() === null,
        "PlayBackground \$WORLD does NOT persist backgroundMusic on World (new/re-entering players will not replay it)"
    );

    // 5. PlaySound with undefined object property (e.g. loser.suffersound when suffersound is not set)
    $audioPlayerReloaded->drainSound();
    $dummyMonster = new \Dimx\Character($w66Reloaded, 'elementale nero', 'deathelem');
    $w66Reloaded->addCharacter($dummyMonster);
    $runner66->run('PlaySound $AGENT.container, deathelem.suffersound');
    assertTest($audioPlayerReloaded->sound === null, "PlaySound with undefined property (deathelem.suffersound) evaluates to null/empty and does NOT queue literal 'deathelem.suffersound'");
    $dummyMonster->setProperty('suffersound', 'pig.wav');
    $runner66->run('PlaySound $AGENT.container, deathelem.suffersound');
    assertTest($audioPlayerReloaded->sound !== null && str_contains($audioPlayerReloaded->sound, 'pig.wav'), "PlaySound with defined property (deathelem.suffersound = 'pig.wav') queues 'pig.wav'");

    // 6. Queued PlaySound & commands delivered via view=msgs poll while player is standing still
    $audioPlayerReloaded->drainSound();
    $audioPlayerReloaded->drainConsole();
    $runner66->run('PlaySound $WORLD, "bomb.wav"');
    $audioPlayerReloaded->display('BOOOOOOOM!!!!');
    $audioPlayerReloaded->sendCmd('refresh!scene');
    $pm->saveWorld($w66Reloaded);

    $msgsPollJson = runMultiplayer([
        'view'     => 'msgs',
        'world_id' => $sec66WorldId,
        'player'   => 'AudioTester',
    ], $sessionMusicOn, $serverW66);
    $msgsPollData = json_decode($msgsPollJson, true);
    assertTest(is_array($msgsPollData) && !empty($msgsPollData['ok']), "view=msgs poll returns valid JSON response");
    assertTest(!empty($msgsPollData['sound']) && str_contains((string)$msgsPollData['sound'], 'bomb.wav'), "view=msgs poll delivers queued PlaySound ('bomb.wav') to standing player");
    assertTest(!empty($msgsPollData['commands']) && str_contains((string)$msgsPollData['commands'], 'refresh!scene'), "view=msgs poll delivers queued client commands ('refresh!scene') to standing player");

    $w66AfterMsgs = $engine66->loadOrSeedWorld(false);
    $audioAfterMsgs = $w66AfterMsgs->getPlayerByName('AudioTester');
    assertTest($audioAfterMsgs !== null && $audioAfterMsgs->sound === null, "view=msgs poll drains queued sound from player state after delivery");
    assertTest($audioAfterMsgs !== null && in_array('BOOOOOOOM!!!!', $audioAfterMsgs->clientConsole, true), "view=msgs poll preserves pending console output until next view=scene render");

    // Clean up
    @$pm->resetWorld($sec66WorldId);
}

// -------------------------------------------------------------
// Section 67: Testing SmallBasic getItemsIn Function (Objects, Sets, Arrays, $WORLD, $AGENT & loc_relic_vault in world.dxw)
// -------------------------------------------------------------
if (shouldRun(67)) {
    echo "\n--- Section 67: Testing SmallBasic getItemsIn Function (Objects, Sets, Arrays, \$WORLD, \$AGENT & loc_relic_vault in world.dxw) ---\n";

    // 1. Direct ActionsRunner unit tests with objects, rooms, items
    $sec67World = new \Dimx\World('w_sec67');
    $sec67World->name = 'Relic World';
    $roomVault = new \Dimx\Room($sec67World, 'Subterranean Relic Vault', 'loc_relic_vault');
    $sec67World->addRoom($roomVault);

    $roomGlade = new \Dimx\Room($sec67World, 'Hidden Glade', 'loc_glade');
    $sec67World->addRoom($roomGlade);

    $itemOrb = new \Dimx\Item($sec67World, 'Celestial Star Orb', 'celestial_orb', 'A glowing orb');
    $sec67World->addItem($itemOrb);
    $itemOrb->move($roomVault);

    $itemFlute = new \Dimx\Item($sec67World, 'Silver Flute', 'silver_flute', 'A silver flute');
    $sec67World->addItem($itemFlute);
    $itemFlute->move($roomGlade);

    $player = new \Dimx\Player($sec67World, 'Cris', 'p_tester');
    $sec67World->addPlayer($player);
    $player->container = $roomVault;

    // A. Empty inventory getItemsIn($AGENT)
    $runner = new \Dimx\ActionsRunner($sec67World, $roomVault, $player, null);
    $runner->run('Dim myItems = getItemsIn($AGENT)');
    $varItems = $runner->getLocalVar('myItems');
    assertTest(is_array($varItems) && count($varItems) === 0, "getItemsIn(\$AGENT) on empty inventory returns empty array");

    // B. Concatenation with empty array: "Items" + myItems
    $runner->run('Display "Items" + myItems');
    $cons = implode(' ', $player->drainConsole());
    assertTest(str_contains($cons, 'Items[]'), "Display 'Items' + myItems outputs 'Items[]' when empty: '{$cons}'");

    // C. Non-empty inventory getItemsIn($AGENT)
    $itemFlute->move($player);
    $runner2 = new \Dimx\ActionsRunner($sec67World, $roomVault, $player, null);
    $runner2->run('Dim myItems = getItemsIn($AGENT)');
    $varItems2 = $runner2->getLocalVar('myItems');
    assertTest(is_array($varItems2) && count($varItems2) === 1, "getItemsIn(\$AGENT) with item returns array with 1 item");
    assertTest(isset($varItems2['silver_flute']) && $varItems2['silver_flute'] === $itemFlute, "Item in array has key 'silver_flute' and Item object reference");

    $runner2->run('Display "Items" + myItems');
    $cons2 = implode(' ', $player->drainConsole());
    assertTest(str_contains($cons2, 'Items[silver_flute=Silver Flute]'), "Display 'Items' + myItems outputs 'Items[silver_flute=Silver Flute]': '{$cons2}'");

    // D. getItemsIn on room object and room string ID
    $runner->run('Dim vItems = getItemsIn(loc_relic_vault)');
    $varVItems = $runner->getLocalVar('vItems');
    assertTest(isset($varVItems['celestial_orb']), "getItemsIn(loc_relic_vault) returns celestial_orb");

    // E. getItemsIn on $WORLD returns all items
    $runner->run('Dim wItems = getItemsIn($WORLD)');
    $varWItems = $runner->getLocalVar('wItems');
    assertTest(count($varWItems) === 2 && isset($varWItems['celestial_orb']) && isset($varWItems['silver_flute']), "getItemsIn(\$WORLD) returns all items in the world");

    // F. getItemsIn on an array/set of rooms
    $runner->run('Dim setRooms = NewArray("loc_relic_vault,loc_glade")');
    $runner->run('Dim multiItems = getItemsIn(setRooms)');
    $varMulti = $runner->getLocalVar('multiItems');
    assertTest(isset($varMulti['celestial_orb']), "getItemsIn(setRooms) returns items from collection of rooms");

    // G. SetLen and For Each with getItemsIn
    $runner2->run('Dim numItems = SetLen(getItemsIn($AGENT))');
    $len = $runner2->getLocalVar('numItems');
    assertTest($len === 1, "SetLen(getItemsIn(\$AGENT)) returns 1");

    $runner2->run("Dim names = ''\nFor Each it In getItemsIn(\$AGENT)\nnames = names + it.name\nNext");
    $namesVal = $runner2->getLocalVar('names');
    assertTest($namesVal === 'Silver Flute', "For Each loop iterates items from getItemsIn(): '{$namesVal}'");

    // H. Associative key lookup: myItems("silver_flute")
    $runner2->run('Dim pickedObj = myItems("silver_flute")');
    $pickedObj = $runner2->getLocalVar('pickedObj');
    assertTest($pickedObj === $itemFlute, "Key lookup myItems(\"silver_flute\") returns Item object");

    // 2. Integration test with world.dxw
    $worldDxwFile = dirname(__DIR__, 2) . '/worlds/world.dxw';
    if (!file_exists($worldDxwFile)) {
        $worldDxwFile = dirname(__DIR__) . '/docs/dxw-examples/world.dxw';
    }

    if (file_exists($worldDxwFile)) {
        $sec67WorldId = 'test_w_sec67_' . uniqid();
        $pm->clearGoals($sec67WorldId);
        $engine67 = new \Dimx\GameEngine($pm, $sec67WorldId, $worldDxwFile);

        // Cris logs in and navigates: loc_shrine_entrance -> loc_courtyard -> loc_inner_sanctum -> loc_celestial_chamber -> loc_relic_vault
        $engine67->processCommand('Cris', 'look');
        $pStart = $engine67->loadOrSeedWorld()->getPlayerByName('Cris');
        assertTest($pStart !== null && $pStart->getRoom()->id === 'loc_shrine_entrance', "Cris started in loc_shrine_entrance");

        // Unlock sanctum_gates for testing movement
        $w67Init = $engine67->loadOrSeedWorld();
        $gate67 = $w67Init->getLink('sanctum_gates');
        if ($gate67 !== null) {
            $gate67->locked = false;
            $gate67->open = true;
            $gate67->setProperty('locked', 0);
            $gate67->setProperty('open', 1);
            $pm->saveWorld($w67Init);
        }

        // Move N to loc_courtyard
        $engine67->processCommand('Cris', 'go', 'N');
        // Move N to loc_inner_sanctum
        $engine67->processCommand('Cris', 'go', 'N');
        // Move W to loc_celestial_chamber
        $engine67->processCommand('Cris', 'go', 'W');

        // Move D into loc_relic_vault with empty inventory
        $resD = $engine67->processCommand('Cris', 'go', 'D');
        $messagesD = json_encode($resD['messages'] ?? []);
        assertTest(!str_contains($messagesD, "The talisman reveals"), "Entering loc_relic_vault with empty inventory does not reveal relic: {$messagesD}");

        // Move talisman into Cris's inventory
        $activeWorld = $engine67->loadOrSeedWorld();
        $crisObj = $activeWorld->getPlayerByName('Cris');
        $talismanObj = $activeWorld->getItem('talisman');
        if ($crisObj !== null && $talismanObj !== null) {
            $talismanObj->move($crisObj);
            $pm->saveWorld($activeWorld);
        }

        // Move U back to celestial chamber
        $engine67->processCommand('Cris', 'go', 'U');

        // Move D back into loc_relic_vault with talisman in inventory
        $resD2 = $engine67->processCommand('Cris', 'go', 'D');
        $messagesD2 = json_encode($resD2['messages'] ?? []);
        assertTest(str_contains($messagesD2, "The talisman reveals there is something special here!"), "Entering loc_relic_vault with talisman reveals relic on console: {$messagesD2}");

        // Clean up
        @$pm->resetWorld($sec67WorldId);
    }
}

// -------------------------------------------------------------
// Section 68: Testing SmallBasic SetContainsKey Function (Sets, Dictionaries, Arrays, Case-Insensitivity, Objects, & loc_relic_vault in world.dxw)
// -------------------------------------------------------------
if (shouldRun(68)) {
    echo "\n--- Section 68: Testing SmallBasic SetContainsKey Function (Sets, Dictionaries, Arrays, Case-Insensitivity, Objects, & loc_relic_vault in world.dxw) ---\n";

    // 1. Direct unit tests
    $sec68World = new \Dimx\World('w_sec68');
    $roomVault = new \Dimx\Room($sec68World, 'Subterranean Relic Vault', 'loc_relic_vault');
    $sec68World->addRoom($roomVault);

    $itemTalisman = new \Dimx\Item($sec68World, 'Ceremonial Talisman', 'talisman', 'A sacred paper talisman');
    $sec68World->addItem($itemTalisman);

    $player = new \Dimx\Player($sec68World, 'Cris', 'p_cris');
    $sec68World->addPlayer($player);
    $player->container = $roomVault;

    // A. Without talisman in inventory
    $runner = new \Dimx\ActionsRunner($sec68World, $roomVault, $player, null);
    $runner->run('Dim items = getItemsIn($AGENT)');
    $runner->run('Dim hasTalisman = SetContainsKey(items, "talisman")');
    $hasTalisman = $runner->getLocalVar('hasTalisman');
    assertTest($hasTalisman === false, "SetContainsKey(items, 'talisman') returns false when key is absent");

    $runner->run('Display "test: " + SetContainsKey(items, "talisman")');
    $cons = implode(' ', $player->drainConsole());
    assertTest(str_contains($cons, 'test: false'), "Display 'test: ' + SetContainsKey(items, 'talisman') outputs 'test: false': '{$cons}'");

    $runner->run("If SetContainsKey(items, \"talisman\")\nDisplay \"HAS_KEY\"\nElse\nDisplay \"NO_KEY\"\nEnd_If");
    $consIf = implode(' ', $player->drainConsole());
    assertTest(str_contains($consIf, 'NO_KEY') && !str_contains($consIf, 'HAS_KEY'), "If SetContainsKey branch jumps to Else when false: '{$consIf}'");

    // B. With talisman in inventory
    $itemTalisman->move($player);
    $runner2 = new \Dimx\ActionsRunner($sec68World, $roomVault, $player, null);
    $runner2->run('Dim items = getItemsIn($AGENT)');
    $runner2->run('Dim hasTalisman2 = SetContainsKey(items, "talisman")');
    $hasTalisman2 = $runner2->getLocalVar('hasTalisman2');
    assertTest($hasTalisman2 === true, "SetContainsKey(items, 'talisman') returns true when key is present");

    $runner2->run('Display "test: " + SetContainsKey(items, "talisman")');
    $cons2 = implode(' ', $player->drainConsole());
    assertTest(str_contains($cons2, 'test: true'), "Display 'test: ' + SetContainsKey(items, 'talisman') outputs 'test: true': '{$cons2}'");

    $runner2->run("If SetContainsKey(items, \"talisman\")\nDisplay \"HAS_KEY\"\nElse\nDisplay \"NO_KEY\"\nEnd_If");
    $consIf2 = implode(' ', $player->drainConsole());
    assertTest(str_contains($consIf2, 'HAS_KEY') && !str_contains($consIf2, 'NO_KEY'), "If SetContainsKey branch jumps to Then when true: '{$consIf2}'");

    // C. Case-insensitivity test
    $runner2->run('Dim hasUpper = SetContainsKey(items, "TALISMAN")');
    assertTest($runner2->getLocalVar('hasUpper') === true, "SetContainsKey is case-insensitive with 'TALISMAN'");
    $runner2->run('Dim hasMixed = SetContainsKey(items, "TaLiSmAn")');
    assertTest($runner2->getLocalVar('hasMixed') === true, "SetContainsKey is case-insensitive with 'TaLiSmAn'");

    // D. Key passed as DimxObject
    $runner2->run('Dim hasObj = SetContainsKey(items, talisman)');
    assertTest($runner2->getLocalVar('hasObj') === true, "SetContainsKey accepts DimxObject item as key argument");

    // E. Indexed / numeric array keys
    $runner->run('Dim arr = Split("alpha,beta,gamma", ",")');
    $runner->run('Dim hasKey1 = SetContainsKey(arr, 1)');
    $runner->run('Dim hasKey99 = SetContainsKey(arr, 99)');
    assertTest($runner->getLocalVar('hasKey1') === true, "SetContainsKey(arr, 1) returns true for numeric key 1");
    assertTest($runner->getLocalVar('hasKey99') === false, "SetContainsKey(arr, 99) returns false for non-existent key 99");

    // F. Non-array or empty collection checks
    $runner->run('Dim nonArr = SetContainsKey("not_an_array", "key")');
    assertTest($runner->getLocalVar('nonArr') === false, "SetContainsKey on non-array returns false");
    $runner->run('Dim emptyArr = NewArray()');
    $runner->run('Dim emptyRes = SetContainsKey(emptyArr, "key")');
    assertTest($runner->getLocalVar('emptyRes') === false, "SetContainsKey on empty array returns false");

    // 2. Integration test with world.dxw
    $worldDxwFile = dirname(__DIR__, 2) . '/worlds/world.dxw';
    if (!file_exists($worldDxwFile)) {
        $worldDxwFile = dirname(__DIR__) . '/docs/dxw-examples/world.dxw';
    }

    if (file_exists($worldDxwFile)) {
        $sec68WorldId = 'test_w_sec68_' . uniqid();
        $pm->clearGoals($sec68WorldId);
        $engine68 = new \Dimx\GameEngine($pm, $sec68WorldId, $worldDxwFile);

        // Cris logs in and navigates: loc_shrine_entrance -> loc_courtyard -> loc_inner_sanctum -> loc_celestial_chamber -> loc_relic_vault
        $engine68->processCommand('Cris', 'look');

        // Unlock sanctum_gates for testing movement
        $w68Init = $engine68->loadOrSeedWorld();
        $gate68 = $w68Init->getLink('sanctum_gates');
        if ($gate68 !== null) {
            $gate68->locked = false;
            $gate68->open = true;
            $gate68->setProperty('locked', 0);
            $gate68->setProperty('open', 1);
            $pm->saveWorld($w68Init);
        }

        // Move N to loc_courtyard
        $engine68->processCommand('Cris', 'go', 'N');
        // Move N to loc_inner_sanctum
        $engine68->processCommand('Cris', 'go', 'N');
        // Move W to loc_celestial_chamber
        $engine68->processCommand('Cris', 'go', 'W');

        // Move D into loc_relic_vault WITHOUT talisman
        $resD = $engine68->processCommand('Cris', 'go', 'D');
        $messagesD = json_encode($resD['messages'] ?? []);
        assertTest(!str_contains($messagesD, "The talisman reveals"), "loc_relic_vault without talisman does not reveal relic: {$messagesD}");

        // Move talisman into Cris's inventory
        $activeWorld = $engine68->loadOrSeedWorld();
        $crisObj = $activeWorld->getPlayerByName('Cris');
        $talismanInWorld = $activeWorld->getItem('talisman');
        if ($crisObj !== null && $talismanInWorld !== null) {
            $talismanInWorld->move($crisObj);
            $pm->saveWorld($activeWorld);
        }

        // Move U back to celestial chamber
        $engine68->processCommand('Cris', 'go', 'U');

        // Move D back into loc_relic_vault WITH talisman
        $resD2 = $engine68->processCommand('Cris', 'go', 'D');
        $messagesD2 = json_encode($resD2['messages'] ?? []);
        assertTest(str_contains($messagesD2, 'The talisman reveals there is something special here!'), "loc_relic_vault WITH talisman outputs 'The talisman reveals...': {$messagesD2}");

        // Clean up
        @$pm->resetWorld($sec68WorldId);
    }
}

// -------------------------------------------------------------
// Section 69: Testing SmallBasic Expression Error Handling & Custom Functions/Subs (getObjectsType, containsType in world.dxw)
// -------------------------------------------------------------
if (shouldRun(69)) {
    echo "\n--- Section 69: Testing SmallBasic Expression Error Handling & Custom Functions/Subs (getObjectsType, containsType in world.dxw) ---\n";

    $sec69World = new \Dimx\World('w_sec69');
    $sec69Player = new \Dimx\Player($sec69World, 'Explorer', 'p_sec69');
    $sec69World->addPlayer($sec69Player);
    $sec69Runner = new \Dimx\ActionsRunner($sec69World, null, $sec69Player, null, [], true);

    // 1. Part 1: Unknown function/array in Display statement triggers error, logs and displays via actDisplay, proceeds
    $sec69Player->clientConsole = [];
    $scriptErr1 = "Display \"First instruction\"\nDisplay \"Val: \" + unknownFunction(1, 2)\nDisplay \"Third instruction\"";
    $sec69Runner->run($scriptErr1);
    assertTest(count($sec69Player->clientConsole) === 3, "Execution proceeded after unknown function in Display");
    assertTest($sec69Player->clientConsole[0] === 'First instruction', "Output contains 'First instruction'");
    assertTest(str_contains($sec69Player->clientConsole[1], 'ERROR: Unknown Function or Array: unknownFunction'), "Output displays 'ERROR: Unknown Function or Array: unknownFunction': '{$sec69Player->clientConsole[1]}'");
    assertTest($sec69Player->clientConsole[2] === 'Third instruction', "Output contains 'Third instruction'");

    // 2. Part 1: Unknown function in IF statement condition triggers error, skips IF block to End_If, proceeds
    $sec69Player->clientConsole = [];
    $scriptErr2 = "Display \"Start\"\nIf missingCondition(42)\nDisplay \"Inside Then\"\nElse\nDisplay \"Inside Else\"\nEnd_If\nDisplay \"End\"";
    $sec69Runner->run($scriptErr2);
    assertTest(count($sec69Player->clientConsole) === 3, "Execution proceeded after unknown function in IF");
    assertTest($sec69Player->clientConsole[0] === 'Start', "Output contains 'Start'");
    assertTest(str_contains($sec69Player->clientConsole[1], 'ERROR: Unknown Function or Array: missingCondition'), "Output displays 'ERROR: Unknown Function or Array: missingCondition': '{$sec69Player->clientConsole[1]}'");
    assertTest($sec69Player->clientConsole[2] === 'End', "Output contains 'End'");

    // 3. Part 1: Unbalanced parentheses syntax error
    $sec69Player->clientConsole = [];
    $scriptErr3 = "Display (1 + 2\nDisplay \"After paren error\"";
    $sec69Runner->run($scriptErr3);
    assertTest(count($sec69Player->clientConsole) === 2, "Execution proceeded after unbalanced parens error");
    assertTest(str_contains($sec69Player->clientConsole[0], 'ERROR: Syntax error: unbalanced parentheses'), "Output displays 'ERROR: Syntax error: unbalanced parentheses': '{$sec69Player->clientConsole[0]}'");
    assertTest($sec69Player->clientConsole[1] === 'After paren error', "Output contains 'After paren error'");

    // 3b. Verify line number AND source file name are displayed in console AND logged when fileShort and startLine are set
    $sec69Player->clientConsole = [];
    $sec69World->log = [];
    $sec69RunnerWithFile = new \Dimx\ActionsRunner($sec69World, null, $sec69Player, null, [], true, 'it_underworld.dxw', 4227);
    $sec69RunnerWithFile->run("Display \"Before\"\nDisplay w(1)");
    assertTest(
        ($sec69Player->clientConsole[1] ?? '') === 'ERROR: Unknown Function or Array: w near line 4228 in it_underworld.dxw',
        "Console error displays exact line number and source file name: '{$sec69Player->clientConsole[1]}'"
    );
    $loggedWithFileAndLine = false;
    foreach ($sec69World->log as $logEntry) {
        if (str_contains($logEntry, 'ERROR: Unknown Function or Array: w near line 4228 in it_underworld.dxw')) {
            $loggedWithFileAndLine = true;
            break;
        }
    }
    assertTest($loggedWithFileAndLine, "World/debug log records error with line number and source file name");

    // 3c. Verify DimxObject::triggerError / World::triggerError appends active script line & file
    $sec69World->log = [];
    $sec69Player->clientConsole = [];
    $evtErrTest = new \Dimx\Event('onTestErr', 'EVENT', null, [], 'test_lib.dxl', 'test_lib.dxl', 100);
    $evtErrTest->actions = "Move " . $sec69Player->id . ", nonexistent_dest";
    $sec69World->registerEvent($evtErrTest);
    $sec69World->fireEvent('onTestErr', $sec69World, $sec69Player, null);
    // Test direct triggerError formatting
    $formattedDirect = $sec69Player->triggerError("Custom engine error", $sec69Player, 'custom.dxw', 55);
    assertTest(
        $formattedDirect === 'ERROR: Custom engine error near line 55 in custom.dxw',
        "triggerError formats message with ERROR prefix, line number, and source file: '{$formattedDirect}'"
    );
    assertTest(
        in_array('ERROR: Custom engine error near line 55 in custom.dxw', $sec69Player->clientConsole, true),
        "triggerError displays formatted error to destination console"
    );

    // 3d. Verify Debug instruction evaluates expressions (including '&' and '+' concatenation) like Print
    $sec69World->log = [];
    $sec69Runner->run("Dim set_matching = NewSet(\"goblin=10,orc=20\")\nDebug \"set_matching=\" & set_matching");
    $debugFound = false;
    foreach ($sec69World->log as $logEntry) {
        if (str_contains($logEntry, 'set_matching=[goblin=10,orc=20]')) {
            $debugFound = true;
            break;
        }
    }
    assertTest($debugFound, "Debug instruction evaluates '\"set_matching=\" & set_matching' and logs 'set_matching=[goblin=10,orc=20]'");

    // 4. Part 2: Custom Function and Sub definitions
    $customFuncScript = "Function doubleVal(n)\nReturn n * 2\nEnd_Function\n";
    $eventFunc = new \Dimx\Event('doubleVal', 'FUNCTION', null, ['n']);
    $eventFunc->actions = "Return n * 2";
    $sec69World->registerEvent($eventFunc);

    // Call custom function inside expression
    $sec69Player->clientConsole = [];
    $sec69Runner->run('Display "Double 5 is " + doubleVal(5)');
    assertTest(($sec69Player->clientConsole[0] ?? '') === 'Double 5 is 10', "Custom function doubleVal(5) evaluated in expression: '{$sec69Player->clientConsole[0]}'");

    // 5. Part 2: getObjectsType built-in function
    $roomVault = new \Dimx\Room($sec69World, 'Vault', 'r_vault');
    $sec69World->addRoom($roomVault);
    $itemTalis = new \Dimx\Item($sec69World, 'Talisman', 'talisman');
    $itemTalis->setProperty('type', 'talis');
    $itemTalis->move($roomVault);

    $itemOrb = new \Dimx\Item($sec69World, 'Orb', 'orb');
    $itemOrb->setProperty('type', 'crystal');
    $itemOrb->move($roomVault);

    $sec69Runner->run('Dim foundItems = getObjectsType(r_vault, "talis")');
    $found = $sec69Runner->getLocalVar('foundItems');
    assertTest(is_array($found) && isset($found['talisman']) && !isset($found['orb']), "getObjectsType(r_vault, 'talis') matches talisman by prefix");

    $sec69Runner->run('Dim noneFound = getObjectsType(r_vault, "magic")');
    $notFound = $sec69Runner->getLocalVar('noneFound');
    assertTest(is_array($notFound) && empty($notFound), "getObjectsType(r_vault, 'magic') returns empty array for non-matching type");

    // 6. Part 2: world.dxw containsType function execution
    $worldDxwPath = dirname(__DIR__, 2) . '/worlds/world.dxw';
    if (!file_exists($worldDxwPath)) {
        $worldDxwPath = dirname(__DIR__) . '/docs/dxw-examples/world.dxw';
    }
    if (file_exists($worldDxwPath)) {
        $sec69WorldId = 'test_w_sec69_' . uniqid();
        $pm->clearGoals($sec69WorldId);
        $engine69 = new \Dimx\GameEngine($pm, $sec69WorldId, $worldDxwPath);
        $worldInst = $engine69->loadOrSeedWorld();

        // Verify containsType was parsed and registered
        $evContainsType = $worldInst->getEvent('containsType');
        assertTest($evContainsType !== null, "containsType function is registered in world.dxw");
        assertTest($evContainsType?->type === 'FUNCTION', "containsType event type is FUNCTION");
        assertTest($evContainsType?->formalParams === ['container', 'type', 'recursive'], "containsType has correct formal parameters");

        // Unlock sanctum_gates for testing movement
        $gate69 = $worldInst->getLink('sanctum_gates');
        if ($gate69 !== null) {
            $gate69->locked = false;
            $gate69->open = true;
            $gate69->setProperty('locked', 0);
            $gate69->setProperty('open', 1);
            $pm->saveWorld($worldInst);
        }

        // Verify entering loc_relic_vault with and without talisman
        $engine69->processCommand('Cris', 'look');
        $engine69->processCommand('Cris', 'go', 'N'); // courtyard
        $engine69->processCommand('Cris', 'go', 'N'); // inner sanctum
        $engine69->processCommand('Cris', 'go', 'W'); // celestial chamber

        // Enter loc_relic_vault WITHOUT talisman
        $resNoTalis = $engine69->processCommand('Cris', 'go', 'D');
        $msgNoTalis = json_encode($resNoTalis['messages'] ?? []);
        assertTest(!str_contains($msgNoTalis, "The talisman reveals"), "loc_relic_vault without talisman does not reveal relic: {$msgNoTalis}");

        // Acquire talisman
        $wActive = $engine69->loadOrSeedWorld();
        $crisPlayer = $wActive->getPlayerByName('Cris');
        $talismanItem = $wActive->getItem('talisman');
        if ($crisPlayer !== null && $talismanItem !== null) {
            $talismanItem->move($crisPlayer);
            $pm->saveWorld($wActive);
        }

        // Return U and re-enter D WITH talisman
        $engine69->processCommand('Cris', 'go', 'U');
        $resWithTalis = $engine69->processCommand('Cris', 'go', 'D');
        $msgWithTalis = json_encode($resWithTalis['messages'] ?? []);
        assertTest(str_contains($msgWithTalis, 'The talisman reveals there is something special here!'), "loc_relic_vault WITH talisman outputs 'The talisman reveals...': {$msgWithTalis}");

        // Clean up
        @$pm->resetWorld($sec69WorldId);
    }
}

// -------------------------------------------------------------
// Section 70: Testing Character::give() Standard DimX Events
// -------------------------------------------------------------
if (shouldRun(70)) {
    echo "\n--- Section 70: Testing Character::give() Standard DimX Events (whenPicked, onReceiveItem, onLooseItem, No whenGiven/whenReceived) ---\n";

    $sec70WorldId = 'test_w_sec70_' . uniqid();
    $w70 = new \Dimx\World($sec70WorldId, 'Sec70 World');
    $room70 = new \Dimx\Room($w70, 'Room 70', 'r70');
    $w70->addRoom($room70);

    $giver = new \Dimx\Character($w70, 'Alice', 'char_alice');
    $receiver = new \Dimx\Character($w70, 'Bob', 'char_bob');
    $receiver->accepts = '*';
    $gift = new \Dimx\Item($w70, 'Magic Wand', 'wand');
    $gift->pickable = true;

    $w70->addCharacter($giver);
    $w70->addCharacter($receiver);
    $w70->addItem($gift);

    $giver->move($room70);
    $receiver->move($room70);
    $gift->move($giver);

    // Track all events fired via an event recording subclass or world event handlers
    $firedEvents = [];
    $recordEvent = function (string $evtName) use (&$firedEvents) {
        $firedEvents[] = $evtName;
        return true;
    };

    $w70->registerEvent(new \Dimx\Event('onLooseItem', 'EVENT', function () use ($recordEvent) {
        return $recordEvent('onLooseItem');
    }));
    $w70->registerEvent(new \Dimx\Event('whenPicked', 'EVENT', function () use ($recordEvent) {
        return $recordEvent('whenPicked');
    }));
    $w70->registerEvent(new \Dimx\Event('onReceiveItem', 'EVENT', function () use ($recordEvent) {
        return $recordEvent('onReceiveItem');
    }));
    $w70->registerEvent(new \Dimx\Event('whenGiven', 'EVENT', function () use ($recordEvent) {
        return $recordEvent('whenGiven');
    }));
    $w70->registerEvent(new \Dimx\Event('whenReceived', 'EVENT', function () use ($recordEvent) {
        return $recordEvent('whenReceived');
    }));

    $giveSuccess = $giver->actGive($gift, $receiver);
    assertTest($giveSuccess === true, "giver->actGive() returned true");
    assertTest($gift->container === $receiver, "Item container is now the recipient character");
    assertTest(in_array('onLooseItem', $firedEvents, true), "Fired standard onLooseItem event");
    assertTest(in_array('whenPicked', $firedEvents, true), "Fired standard whenPicked event");
    assertTest(in_array('onReceiveItem', $firedEvents, true), "Fired standard onReceiveItem event");
    assertTest(!in_array('whenGiven', $firedEvents, true), "Did NOT fire non-standard whenGiven event");
    assertTest(!in_array('whenReceived', $firedEvents, true), "Did NOT fire non-standard whenReceived event");

    // Test giving back via itemGive() alias
    $giver->accepts = '*';
    $firedEvents = [];
    $giveBack = $receiver->itemGive('wand', 'char_alice');
    assertTest($giveBack === true, "receiver->itemGive('wand', 'char_alice') returned true");
    assertTest($gift->container === $giver, "Item returned to giver");
    assertTest(in_array('whenPicked', $firedEvents, true) && in_array('onReceiveItem', $firedEvents, true), "Fired whenPicked and onReceiveItem on give back");
    assertTest(!in_array('whenGiven', $firedEvents, true) && !in_array('whenReceived', $firedEvents, true), "Did NOT fire whenGiven/whenReceived on give back");
}

// -------------------------------------------------------------
// Section 71: Testing SmallBasic String Functions
// -------------------------------------------------------------
if (shouldRun(71)) {
    echo "\n--- Section 71: Testing SmallBasic String Functions (Asc, Chr, LCase, UCase, Left, Right, Mid, Replace) & test_string_functions.dxw ---\n";

    // 1. Direct unit tests on ActionsRunner evaluating SmallBasic string functions
    $runnerW = new \Dimx\World('w_str_runner', 'Runner World');
    $runner = new \Dimx\ActionsRunner($runnerW);

    // Asc()
    $runner->run('Dim ascA = Asc("A")');
    assertTest($runner->getLocalVar('ascA') === 65, "Asc('A') returns 65");
    $runner->run('Dim asca = Asc("a")');
    assertTest($runner->getLocalVar('asca') === 97, "Asc('a') returns 97");
    $runner->run('Dim ascEmpty = Asc("")');
    assertTest($runner->getLocalVar('ascEmpty') === -1, "Asc('') returns -1 on empty string");
    $runner->run('Dim ascHello = Asc("Hello")');
    assertTest($runner->getLocalVar('ascHello') === 72, "Asc('Hello') evaluates first character code (72)");

    // Chr()
    $runner->run('Dim chr65 = Chr(65)');
    assertTest($runner->getLocalVar('chr65') === 'A', "Chr(65) returns 'A'");
    $runner->run('Dim chr97 = Chr(97)');
    assertTest($runner->getLocalVar('chr97') === 'a', "Chr(97) returns 'a'");
    $runner->run('Dim chr33 = Chr(33)');
    assertTest($runner->getLocalVar('chr33') === '!', "Chr(33) returns '!'");

    // LCase() & UCase()
    $runner->run('Dim lc = LCase("HeLLo World!")');
    assertTest($runner->getLocalVar('lc') === 'hello world!', "LCase('HeLLo World!') returns lowercase");
    $runner->run('Dim uc = UCase("HeLLo World!")');
    assertTest($runner->getLocalVar('uc') === 'HELLO WORLD!', "UCase('HeLLo World!') returns uppercase");

    // Len()
    $runner->run('Dim lenStr = Len("DimensioneX")');
    assertTest($runner->getLocalVar('lenStr') === 11, "Len('DimensioneX') returns 11");
    $runner->run('Dim lenEmpty = Len("")');
    assertTest($runner->getLocalVar('lenEmpty') === 0, "Len('') returns 0");
    $runner->run('Dim lenNum = Len(12345)');
    assertTest($runner->getLocalVar('lenNum') === 5, "Len(12345) returns 5");

    // Left()
    $runner->run('Dim l3 = Left("DimensioneX", 3)');
    assertTest($runner->getLocalVar('l3') === 'Dim', "Left('DimensioneX', 3) returns 'Dim'");
    $runner->run('Dim l0 = Left("DimensioneX", 0)');
    assertTest($runner->getLocalVar('l0') === '', "Left('DimensioneX', 0) returns empty string");
    $runner->run('Dim lAll = Left("Dim", 10)');
    assertTest($runner->getLocalVar('lAll') === 'Dim', "Left('Dim', 10) returns whole string if len >= string length");

    // Right()
    $runner->run('Dim r1 = Right("DimensioneX", 1)');
    assertTest($runner->getLocalVar('r1') === 'X', "Right('DimensioneX', 1) returns 'X'");
    $runner->run('Dim r0 = Right("DimensioneX", 0)');
    assertTest($runner->getLocalVar('r0') === '', "Right('DimensioneX', 0) returns empty string");
    $runner->run('Dim rAll = Right("Dim", 10)');
    assertTest($runner->getLocalVar('rAll') === 'Dim', "Right('Dim', 10) returns whole string if len >= string length");

    // Mid()
    $runner->run('Dim mSub = Mid("DimensioneX", 5, 4)');
    assertTest($runner->getLocalVar('mSub') === 'nsio', "Mid('DimensioneX', 5, 4) returns 'nsio'");
    $runner->run('Dim mRest = Mid("DimensioneX", 5)');
    assertTest($runner->getLocalVar('mRest') === 'nsioneX', "Mid('DimensioneX', 5) without length extracts to end: 'nsioneX'");
    $runner->run('Dim mStart = Mid("DimensioneX", 1, 3)');
    assertTest($runner->getLocalVar('mStart') === 'Dim', "Mid('DimensioneX', 1, 3) 1-based start extracts 'Dim'");
    $runner->run('Dim mOut = Mid("Dim", 10, 2)');
    assertTest($runner->getLocalVar('mOut') === '', "Mid beyond string length returns empty string");

    // Replace()
    $runner->run('Dim rep1 = Replace("Hello World", "world", "DimensioneY")');
    assertTest($runner->getLocalVar('rep1') === 'Hello DimensioneY', "Replace case-insensitively replaces needle");
    $runner->run('Dim rep2 = Replace("Banana", "a", "o")');
    assertTest($runner->getLocalVar('rep2') === 'Bonono', "Replace replaces all occurrences: 'Banana' -> 'Bonono'");
    $runner->run('Dim rep3 = Replace("Hello", "", "World")');
    assertTest($runner->getLocalVar('rep3') === 'Hello', "Replace with empty needle returns haystack untouched");

    // Format()
    $runner->run('Dim fmtInt = Format(12, "%04d")');
    assertTest($runner->getLocalVar('fmtInt') === '0012', "Format(12, '%04d') formats integer with zero-padding: '0012'");
    $runner->run('Dim fmtFloat = Format(3.14159, "%.2f")');
    assertTest($runner->getLocalVar('fmtFloat') === '3.14', "Format(3.14159, '%.2f') formats float to 2 decimal places: '3.14'");
    $runner->run('Dim fmtEmpty = Format(123, "")');
    assertTest($runner->getLocalVar('fmtEmpty') === '123', "Format with empty format string returns string representation of number");

    // InStr()
    $runner->run('Dim isFound = InStr("DimensioneX", "men")');
    assertTest($runner->getLocalVar('isFound') === 3, "InStr('DimensioneX', 'men') returns 1-based index 3");
    $runner->run('Dim isStart = InStr("banana", "a", 3)');
    assertTest($runner->getLocalVar('isStart') === 4, "InStr('banana', 'a', 3) returns 1-based index 4 starting from 3");
    $runner->run('Dim isCase = InStr("DimensioneX", "DIM")');
    assertTest($runner->getLocalVar('isCase') === 1, "InStr is case-insensitive, finding 'DIM' at 1");
    $runner->run('Dim isNotFound = InStr("DimensioneX", "xyz")');
    assertTest($runner->getLocalVar('isNotFound') === 0, "InStr returns 0 when substring not found");
    $runner->run('Dim isEmpty = InStr("banana", "")');
    assertTest($runner->getLocalVar('isEmpty') === 0, "InStr with empty needle returns 0");

    // InStrCount()
    $runner->run('Dim cntA = InStrCount("banana", "a")');
    assertTest($runner->getLocalVar('cntA') === 3, "InStrCount('banana', 'a') returns 3");
    $runner->run('Dim cntCase = InStrCount("banana", "A")');
    assertTest($runner->getLocalVar('cntCase') === 3, "InStrCount is case-insensitive, finding 3 'A's");
    $runner->run('Dim cntAn = InStrCount("banana", "an")');
    assertTest($runner->getLocalVar('cntAn') === 2, "InStrCount('banana', 'an') returns 2");
    $runner->run('Dim cntOverlap = InStrCount("aaaa", "aa")');
    assertTest($runner->getLocalVar('cntOverlap') === 3, "InStrCount('aaaa', 'aa') counts sliding occurrences: 3");
    $runner->run('Dim cntNone = InStrCount("banana", "xyz")');
    assertTest($runner->getLocalVar('cntNone') === 0, "InStrCount returns 0 for non-matching needle");
    $runner->run('Dim cntEmpty = InStrCount("banana", "")');
    assertTest($runner->getLocalVar('cntEmpty') === 0, "InStrCount returns 0 for empty needle");

    // 2. Integration test: Load test_string_functions.dxw with GameEngine and execute onStart
    $sec71WorldId = 'test_w_sec71_' . uniqid();
    $sec71DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_string_functions.dxw';
    $engine71 = new \Dimx\GameEngine($pm, $sec71WorldId, $sec71DxwPath);
    $w71 = $engine71->loadOrSeedWorld();

    assertTest($w71 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_string_functions.dxw");
    assertTest((int)$w71->getProperty('res_asc_A') === 65, "DXW onStart executed res_asc_A = Asc('A') -> 65");
    assertTest((int)$w71->getProperty('res_asc_empty') === -1, "DXW onStart executed res_asc_empty = Asc('') -> -1");
    assertTest($w71->getProperty('res_chr_65') === 'A', "DXW onStart executed res_chr_65 = Chr(65) -> 'A'");
    assertTest($w71->getProperty('res_chr_98') === 'b', "DXW onStart executed res_chr_98 = Chr(98) -> 'b'");
    assertTest($w71->getProperty('res_lcase') === 'hello world!', "DXW onStart executed res_lcase -> 'hello world!'");
    assertTest($w71->getProperty('res_ucase') === 'HELLO WORLD!', "DXW onStart executed res_ucase -> 'HELLO WORLD!'");
    assertTest((int)$w71->getProperty('res_len_hello') === 5, "DXW onStart executed res_len_hello -> 5");
    assertTest((int)$w71->getProperty('res_len_empty') === 0, "DXW onStart executed res_len_empty -> 0");
    assertTest((int)$w71->getProperty('res_len_num') === 5, "DXW onStart executed res_len_num -> 5");
    assertTest($w71->getProperty('res_left_3') === 'Dim', "DXW onStart executed res_left_3 -> 'Dim'");
    assertTest($w71->getProperty('res_left_0') === '', "DXW onStart executed res_left_0 -> ''");
    assertTest($w71->getProperty('res_left_all') === 'Dim', "DXW onStart executed res_left_all -> 'Dim'");
    assertTest($w71->getProperty('res_right_1') === 'X', "DXW onStart executed res_right_1 -> 'X'");
    assertTest($w71->getProperty('res_right_0') === '', "DXW onStart executed res_right_0 -> ''");
    assertTest($w71->getProperty('res_right_all') === 'Dim', "DXW onStart executed res_right_all -> 'Dim'");
    assertTest($w71->getProperty('res_mid_sub') === 'nsio', "DXW onStart executed res_mid_sub -> 'nsio'");
    assertTest($w71->getProperty('res_mid_rest') === 'nsioneX', "DXW onStart executed res_mid_rest -> 'nsioneX'");
    assertTest($w71->getProperty('res_replace') === 'Hello DimensioneY', "DXW onStart executed res_replace -> 'Hello DimensioneY'");
    assertTest($w71->getProperty('res_replace_multi') === 'Bonono', "DXW onStart executed res_replace_multi -> 'Bonono'");
    assertTest($w71->getProperty('res_format_int') === '0012', "DXW onStart executed res_format_int -> '0012'");
    assertTest($w71->getProperty('res_format_float') === '3.14', "DXW onStart executed res_format_float -> '3.14'");
    assertTest((int)$w71->getProperty('res_instr_found') === 3, "DXW onStart executed res_instr_found -> 3");
    assertTest((int)$w71->getProperty('res_instr_start') === 4, "DXW onStart executed res_instr_start -> 4");
    assertTest((int)$w71->getProperty('res_instr_case') === 1, "DXW onStart executed res_instr_case -> 1");
    assertTest((int)$w71->getProperty('res_instr_notfound') === 0, "DXW onStart executed res_instr_notfound -> 0");
    assertTest((int)$w71->getProperty('res_instr_empty') === 0, "DXW onStart executed res_instr_empty -> 0");
    assertTest((int)$w71->getProperty('res_instrcount_a') === 3, "DXW onStart executed res_instrcount_a -> 3");
    assertTest((int)$w71->getProperty('res_instrcount_case') === 3, "DXW onStart executed res_instrcount_case -> 3");
    assertTest((int)$w71->getProperty('res_instrcount_an') === 2, "DXW onStart executed res_instrcount_an -> 2");
    assertTest((int)$w71->getProperty('res_instrcount_overlap') === 3, "DXW onStart executed res_instrcount_overlap -> 3");
    assertTest((int)$w71->getProperty('res_instrcount_none') === 0, "DXW onStart executed res_instrcount_none -> 0");

    // Clean up
    @$pm->resetWorld($sec71WorldId);
}

// -------------------------------------------------------------
// Section 72: Testing SmallBasic Math Functions
// -------------------------------------------------------------
if (shouldRun(72)) {
    echo "\n--- Section 72: Testing SmallBasic Math Functions (Abs, Int, Log, Rnd, Round, Sqr) & test_math_functions.dxw ---\n";

    // 1. Direct unit tests on ActionsRunner
    $runnerW = new \Dimx\World('w_math_runner', 'Math Runner World');
    $runner = new \Dimx\ActionsRunner($runnerW);

    // Abs()
    $runner->run('Dim aPos = Abs(42)');
    assertTest($runner->getLocalVar('aPos') === 42, "Abs(42) returns 42");
    $runner->run('Dim aNeg = Abs(-42)');
    assertTest($runner->getLocalVar('aNeg') === 42, "Abs(-42) returns 42");
    $runner->run('Dim aFloat = Abs(-3.14)');
    assertTest(abs($runner->getLocalVar('aFloat') - 3.14) < 0.0001, "Abs(-3.14) returns 3.14");
    $runner->run('Dim aZero = Abs(0)');
    assertTest($runner->getLocalVar('aZero') === 0, "Abs(0) returns 0");

    // Int()
    $runner->run('Dim iPos = Int(42.8)');
    assertTest($runner->getLocalVar('iPos') === 42, "Int(42.8) truncates to 42");
    $runner->run('Dim iNeg = Int(-42.8)');
    assertTest($runner->getLocalVar('iNeg') === -42, "Int(-42.8) truncates to -42");
    $runner->run('Dim iExact = Int(100)');
    assertTest($runner->getLocalVar('iExact') === 100, "Int(100) returns 100");

    // Log()
    $runner->run('Dim l1 = Log(1)');
    assertTest($runner->getLocalVar('l1') === 0.0, "Log(1) returns 0.0");
    $runner->run('Dim lE = Round(Log(2.718281828), 2)');
    assertTest($runner->getLocalVar('lE') == 1, "Log(e) is approx 1.0");

    // Rnd()
    $runner->run('Dim rVal = Rnd()');
    $rVal = $runner->getLocalVar('rVal');
    assertTest(is_float($rVal) && $rVal >= 0.0 && $rVal <= 1.0, "Rnd() returns float between 0 and 1: {$rVal}");

    // Round()
    $runner->run('Dim rnd2 = Round(3.14159, 2)');
    assertTest($runner->getLocalVar('rnd2') === 3.14, "Round(3.14159, 2) returns 3.14");
    $runner->run('Dim rnd0 = Round(3.6)');
    assertTest($runner->getLocalVar('rnd0') === 4, "Round(3.6) with omitted decimals returns 4");
    $runner->run('Dim rndNeg = Round(-2.7)');
    assertTest($runner->getLocalVar('rndNeg') === -3, "Round(-2.7) returns -3");

    // Sqr()
    $runner->run('Dim s16 = Sqr(16)');
    assertTest($runner->getLocalVar('s16') == 4.0, "Sqr(16) returns 4");
    $runner->run('Dim s0 = Sqr(0)');
    assertTest($runner->getLocalVar('s0') == 0.0, "Sqr(0) returns 0");
    $runner->run('Dim s2 = Round(Sqr(2), 4)');
    assertTest($runner->getLocalVar('s2') === 1.4142, "Sqr(2) rounded to 4 decimals returns 1.4142");

    // 2. Integration test: Load test_math_functions.dxw with GameEngine and execute onStart
    $sec72WorldId = 'test_w_sec72_' . uniqid();
    $sec72DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_math_functions.dxw';
    $engine72 = new \Dimx\GameEngine($pm, $sec72WorldId, $sec72DxwPath);
    $w72 = $engine72->loadOrSeedWorld();

    assertTest($w72 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_math_functions.dxw");
    assertTest((int)$w72->getProperty('res_abs_pos') === 42, "DXW onStart executed res_abs_pos -> 42");
    assertTest((int)$w72->getProperty('res_abs_neg') === 42, "DXW onStart executed res_abs_neg -> 42");
    assertTest(abs((float)$w72->getProperty('res_abs_float') - 3.14) < 0.0001, "DXW onStart executed res_abs_float -> 3.14");
    assertTest((int)$w72->getProperty('res_abs_zero') === 0, "DXW onStart executed res_abs_zero -> 0");
    assertTest((int)$w72->getProperty('res_int_pos') === 42, "DXW onStart executed res_int_pos -> 42");
    assertTest((int)$w72->getProperty('res_int_neg') === -42, "DXW onStart executed res_int_neg -> -42");
    assertTest((int)$w72->getProperty('res_int_exact') === 100, "DXW onStart executed res_int_exact -> 100");
    assertTest((float)$w72->getProperty('res_log_1') === 0.0, "DXW onStart executed res_log_1 -> 0.0");
    assertTest((float)$w72->getProperty('res_log_e') == 1, "DXW onStart executed res_log_e -> 1");
    $dxwRnd = (float)$w72->getProperty('res_rnd');
    assertTest($dxwRnd >= 0.0 && $dxwRnd <= 1.0, "DXW onStart executed res_rnd in [0, 1]: {$dxwRnd}");
    assertTest((float)$w72->getProperty('res_round_2') === 3.14, "DXW onStart executed res_round_2 -> 3.14");
    assertTest((int)$w72->getProperty('res_round_0') === 4, "DXW onStart executed res_round_0 -> 4");
    assertTest((int)$w72->getProperty('res_round_neg') === -3, "DXW onStart executed res_round_neg -> -3");
    assertTest((float)$w72->getProperty('res_round_exact') === 5.6, "DXW onStart executed res_round_exact -> 5.6");
    assertTest((float)$w72->getProperty('res_sqr_16') == 4.0, "DXW onStart executed res_sqr_16 -> 4");
    assertTest((float)$w72->getProperty('res_sqr_0') == 0.0, "DXW onStart executed res_sqr_0 -> 0");
    assertTest((float)$w72->getProperty('res_sqr_2') === 1.4142, "DXW onStart executed res_sqr_2 -> 1.4142");

    // Clean up
    @$pm->resetWorld($sec72WorldId);
}

if (shouldRun(73)) {
    echo "\n--- Section 73: Testing SmallBasic Sets & Arrays Functions (Copy, NewSet, SetIndexOf, SetKey, SetKeys) & test_set_array_functions.dxw ---\n";

    // 1. Unit tests via ActionsRunner
    $sec73World = new \Dimx\World('sec73_world');
    $runner = new \Dimx\ActionsRunner($sec73World, null, null, null);

    // NewSet()
    $runner->run('Dim s0 = NewSet()');
    $s0 = $runner->getLocalVar('s0');
    assertTest(is_array($s0) && empty($s0), "NewSet() returns empty array");

    $runner->run('Dim s1 = NewSet("alpha=10, beta=20, gamma=30")');
    $s1 = $runner->getLocalVar('s1');
    assertTest(is_array($s1) && count($s1) === 3, "NewSet(\"alpha=10, beta=20, gamma=30\") creates 3-element set");
    $runner->run('Dim vAlpha = s1("alpha")');
    assertTest($runner->getLocalVar('vAlpha') === 10, "s1('alpha') returns 10");
    $runner->run('Dim vBeta = s1("beta")');
    assertTest($runner->getLocalVar('vBeta') === 20, "s1('beta') returns 20");
    $runner->run('Dim vGamma = s1("gamma")');
    assertTest($runner->getLocalVar('vGamma') === 30, "s1('gamma') returns 30");
    $runner->run('Dim vCase = s1("BETA")');
    assertTest($runner->getLocalVar('vCase') === 20, "s1('BETA') case-insensitive lookup returns 20");

    // NewSet escaping !1! (,) and !2! (=)
    $runner->run('Dim sEsc = NewSet("comma=!1!, equal=!2!")');
    $runner->run('Dim vComma = sEsc("comma")');
    $runner->run('Dim vEqual = sEsc("equal")');
    assertTest($runner->getLocalVar('vComma') === ',', "NewSet unescapes !1! to comma (',')");
    assertTest($runner->getLocalVar('vEqual') === '=', "NewSet unescapes !2! to equal ('=')");

    // SetKey()
    $runner->run('Dim k1 = SetKey(s1, 1)');
    assertTest($runner->getLocalVar('k1') === 'alpha', "SetKey(s1, 1) returns first sorted key 'alpha'");
    $runner->run('Dim k2 = SetKey(s1, 2)');
    assertTest($runner->getLocalVar('k2') === 'beta', "SetKey(s1, 2) returns second key 'beta'");
    $runner->run('Dim k3 = SetKey(s1, 3)');
    assertTest($runner->getLocalVar('k3') === 'gamma', "SetKey(s1, 3) returns third key 'gamma'");
    $runner->run('Dim kOut = SetKey(s1, 99)');
    assertTest($runner->getLocalVar('kOut') === '', "SetKey(s1, 99) out of bounds returns empty string");

    // SetKeys()
    $runner->run('Dim allKeys = SetKeys(s1)');
    $runner->run('Dim keysCount = SetLen(allKeys)');
    assertTest($runner->getLocalVar('keysCount') === 3, "SetLen(SetKeys(s1)) returns 3");
    $runner->run('Dim keyElem1 = allKeys(1)');
    assertTest($runner->getLocalVar('keyElem1') === 'alpha', "allKeys(1) returns 'alpha'");
    $runner->run('Dim keyElem2 = allKeys(2)');
    assertTest($runner->getLocalVar('keyElem2') === 'beta', "allKeys(2) returns 'beta'");
    $runner->run('Dim keyElem3 = allKeys(3)');
    assertTest($runner->getLocalVar('keyElem3') === 'gamma', "allKeys(3) returns 'gamma'");

    // SetIndexOf() on Array
    $runner->run('Dim arr = NewArray("cat, dog, bird")');
    $runner->run('Dim idxFound = SetIndexOf(arr, "dog")');
    assertTest($runner->getLocalVar('idxFound') === 2, "SetIndexOf(arr, 'dog') returns 2");
    $runner->run('Dim idxCase = SetIndexOf(arr, "DOG")');
    assertTest($runner->getLocalVar('idxCase') === 2, "SetIndexOf(arr, 'DOG') case-insensitive returns 2");
    $runner->run('Dim idxNotFound = SetIndexOf(arr, "fish")');
    assertTest($runner->getLocalVar('idxNotFound') === 0, "SetIndexOf(arr, 'fish') not found returns 0");

    // SetIndexOf() on Set
    $runner->run('Dim idxSetFound = SetIndexOf(s1, 20)');
    assertTest($runner->getLocalVar('idxSetFound') === 2, "SetIndexOf(s1, 20) returns 2");
    $runner->run('Dim idxSetNotFound = SetIndexOf(s1, 999)');
    assertTest($runner->getLocalVar('idxSetNotFound') === 0, "SetIndexOf(s1, 999) not found returns 0");

    // Copy() on Array
    $runner->run('Dim arrClone = Copy(arr)');
    $runner->run('Dim cloneLen = SetLen(arrClone)');
    assertTest($runner->getLocalVar('cloneLen') === 3, "Copy(arr) produces 3-element clone");
    $runner->run('arrClone(2) = "wolf"');
    $runner->run('Dim origElem = arr(2)');
    $runner->run('Dim cloneElem = arrClone(2)');
    assertTest($runner->getLocalVar('origElem') === 'dog', "Mutating clone does not affect original array: arr(2) is 'dog'");
    assertTest($runner->getLocalVar('cloneElem') === 'wolf', "Mutating clone updates clone array: arrClone(2) is 'wolf'");

    // Copy() on Set
    $runner->run('Dim sClone = Copy(s1)');
    $runner->run('Dim sCloneLen = SetLen(sClone)');
    assertTest($runner->getLocalVar('sCloneLen') === 3, "Copy(s1) produces 3-element set clone");
    $runner->run('sClone("beta") = 999');
    $runner->run('Dim origSetBeta = s1("beta")');
    $runner->run('Dim cloneSetBeta = sClone("beta")');
    assertTest($runner->getLocalVar('origSetBeta') === 20, "Mutating set clone does not affect original set: s1('beta') is 20");
    assertTest($runner->getLocalVar('cloneSetBeta') === 999, "Mutating set clone updates clone: sClone('beta') is 999");

    // 2. Integration test: Load test_set_array_functions.dxw with GameEngine and execute onStart
    $sec73WorldId = 'test_w_sec73_' . uniqid();
    $sec73DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_set_array_functions.dxw';
    $engine73 = new \Dimx\GameEngine($pm, $sec73WorldId, $sec73DxwPath);
    $w73 = $engine73->loadOrSeedWorld();

    assertTest($w73 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_set_array_functions.dxw");
    assertTest((int)$w73->getProperty('res_newset_empty_len') === 0, "DXW onStart executed res_newset_empty_len -> 0");
    assertTest((int)$w73->getProperty('res_newset_len') === 3, "DXW onStart executed res_newset_len -> 3");
    assertTest((int)$w73->getProperty('res_newset_val_alpha') === 10, "DXW onStart executed res_newset_val_alpha -> 10");
    assertTest((int)$w73->getProperty('res_newset_val_beta') === 20, "DXW onStart executed res_newset_val_beta -> 20");
    assertTest((int)$w73->getProperty('res_newset_case') === 20, "DXW onStart executed res_newset_case -> 20");
    assertTest($w73->getProperty('res_esc_comma') === ',', "DXW onStart executed res_esc_comma -> ','");
    assertTest($w73->getProperty('res_esc_equal') === '=', "DXW onStart executed res_esc_equal -> '='");
    assertTest($w73->getProperty('res_setkey_1') === 'alpha', "DXW onStart executed res_setkey_1 -> 'alpha'");
    assertTest($w73->getProperty('res_setkey_2') === 'beta', "DXW onStart executed res_setkey_2 -> 'beta'");
    assertTest($w73->getProperty('res_setkey_3') === 'gamma', "DXW onStart executed res_setkey_3 -> 'gamma'");
    assertTest($w73->getProperty('res_setkey_out') === '', "DXW onStart executed res_setkey_out -> ''");
    assertTest((int)$w73->getProperty('res_setkeys_len') === 3, "DXW onStart executed res_setkeys_len -> 3");
    assertTest($w73->getProperty('res_setkeys_1') === 'alpha', "DXW onStart executed res_setkeys_1 -> 'alpha'");
    assertTest($w73->getProperty('res_setkeys_2') === 'beta', "DXW onStart executed res_setkeys_2 -> 'beta'");
    assertTest($w73->getProperty('res_setkeys_3') === 'gamma', "DXW onStart executed res_setkeys_3 -> 'gamma'");
    assertTest((int)$w73->getProperty('res_indexof_arr_found') === 2, "DXW onStart executed res_indexof_arr_found -> 2");
    assertTest((int)$w73->getProperty('res_indexof_arr_case') === 2, "DXW onStart executed res_indexof_arr_case -> 2");
    assertTest((int)$w73->getProperty('res_indexof_arr_notfound') === 0, "DXW onStart executed res_indexof_arr_notfound -> 0");
    assertTest((int)$w73->getProperty('res_indexof_set_found') === 2, "DXW onStart executed res_indexof_set_found -> 2");
    assertTest((int)$w73->getProperty('res_indexof_set_notfound') === 0, "DXW onStart executed res_indexof_set_notfound -> 0");
    assertTest((int)$w73->getProperty('res_copy_arr_len') === 3, "DXW onStart executed res_copy_arr_len -> 3");
    assertTest($w73->getProperty('res_orig_arr_val') === 'dog', "DXW onStart executed res_orig_arr_val -> 'dog'");
    assertTest($w73->getProperty('res_copy_arr_val') === 'wolf', "DXW onStart executed res_copy_arr_val -> 'wolf'");
    assertTest((int)$w73->getProperty('res_copy_set_len') === 3, "DXW onStart executed res_copy_set_len -> 3");
    assertTest((int)$w73->getProperty('res_orig_set_val') === 20, "DXW onStart executed res_orig_set_val -> 20");
    assertTest((int)$w73->getProperty('res_copy_set_val') === 999, "DXW onStart executed res_copy_set_val -> 999");

    // Clean up
    @$pm->resetWorld($sec73WorldId);
}

if (shouldRun(74)) {
    echo "\n--- Section 74: Testing SmallBasic Dynamic World Entities (NewCharacter, NewLink) & test_dynamic_entities.dxw ---\n";

    // 1. Unit tests via ActionsRunner
    $sec74World = new \Dimx\World('sec74_world');
    $room1 = new \Dimx\Room($sec74World, 'Chamber 1', 'chamber1', 'First testing chamber');
    $room2 = new \Dimx\Room($sec74World, 'Chamber 2', 'chamber2', 'Second testing chamber');
    $sec74World->addRoom($room1);
    $sec74World->addRoom($room2);
    $runner74 = new \Dimx\ActionsRunner($sec74World, null, null, null);

    // NewCharacter
    $runner74->run('Dim charId = NewCharacter(chamber1, "Goblin", "A sneaky little goblin", "goblin.png", "speed=4, hp=50")');
    $charId = $runner74->getLocalVar('charId');
    assertTest(is_string($charId) && !empty($charId), "NewCharacter returns non-empty ID: {$charId}");
    $createdChar = $sec74World->getCharacter($charId);
    assertTest($createdChar instanceof \Dimx\Character, "World contains newly created Character");
    assertTest($createdChar->name === 'Goblin', "Character name is 'Goblin'");
    assertTest($createdChar->description === 'A sneaky little goblin', "Character description is correct");
    assertTest($createdChar->container === $room1, "Character is positioned inside chamber1");
    assertTest((int)$createdChar->getProperty('speed') === 4, "Character custom attribute speed is 4");
    assertTest((int)$createdChar->getProperty('hp') === 50, "Character custom attribute hp is 50");

    // NewLink
    $runner74->run('Dim linkId = NewLink(chamber1, chamber2, "N", true, "Portcullis", "An iron portcullis", "gate.png", "open=true")');
    $linkId = $runner74->getLocalVar('linkId');
    assertTest(is_string($linkId) && !empty($linkId), "NewLink returns non-empty ID: {$linkId}");
    $createdLink = $sec74World->getLink($linkId);
    assertTest($createdLink instanceof \Dimx\Link, "World contains newly created Link");
    assertTest($createdLink->name === 'Portcullis', "Link name is 'Portcullis'");
    assertTest($createdLink->direction === 'N', "Link direction is 'N'");
    assertTest($createdLink->isBidirectional === true, "Link is bidirectional");
    assertTest($createdLink->open === true, "Link is open");

    // Verify room navigation exits
    $linkFrom1 = $room1->getLinkByDirection('N');
    assertTest($linkFrom1 === $createdLink, "chamber1 has link exiting N to chamber2");
    assertTest($linkFrom1->getTarget('chamber1') === $room2, "chamber1 N exit leads to chamber2");

    $linkFrom2 = $room2->getLinkByDirection('S');
    assertTest($linkFrom2 === $createdLink, "chamber2 has reverse link exiting S to chamber1");
    assertTest($linkFrom2->getTarget('chamber2') === $room1, "chamber2 S exit leads to chamber1");

    // NewRoom( name )
    $runner74->run("Dim battleroomid = NewRoom(\"Pannello Master\")\nbattleroomid.description = \"Master control panel room\"");
    $battleRoomId = $runner74->getLocalVar('battleroomid');
    assertTest(is_string($battleRoomId) && !empty($battleRoomId), "NewRoom('Pannello Master') returns system-generated ID: {$battleRoomId}");
    $createdRoom = $sec74World->getRoom($battleRoomId);
    assertTest($createdRoom instanceof \Dimx\Room, "World contains newly created Room");
    assertTest($createdRoom->name === 'Pannello Master', "Room name is 'Pannello Master'");
    assertTest($createdRoom->description === 'Master control panel room', "Room description updated via battleroomid.description");

    // 2. Integration test: Load test_dynamic_entities.dxw with GameEngine and execute onStart
    $sec74WorldId = 'test_w_sec74_' . uniqid();
    $sec74DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_dynamic_entities.dxw';
    $engine74 = new \Dimx\GameEngine($pm, $sec74WorldId, $sec74DxwPath);
    $w74 = $engine74->loadOrSeedWorld();

    assertTest($w74 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_dynamic_entities.dxw");
    $merlinId = (string)$w74->getProperty('res_merlin_id');
    assertTest(!empty($merlinId), "DXW onStart returned non-empty res_merlin_id: {$merlinId}");
    $merlin = $w74->getCharacter($merlinId);
    assertTest($merlin instanceof \Dimx\Character, "Merlin exists in world characters collection");
    assertTest($w74->getProperty('res_merlin_name') === 'Merlin', "DXW onStart executed res_merlin_name -> 'Merlin'");
    assertTest($w74->getProperty('res_merlin_descr') === 'A wise ancient wizard', "DXW onStart executed res_merlin_descr -> 'A wise ancient wizard'");
    assertTest((int)$w74->getProperty('res_merlin_speed') === 3, "DXW onStart executed res_merlin_speed -> 3");
    assertTest($w74->getProperty('res_merlin_living') === true, "DXW onStart executed res_merlin_living -> true");
    assertTest($w74->getProperty('res_merlin_room') === 'Room Alpha', "DXW onStart executed res_merlin_room -> 'Room Alpha'");

    $doorId = (string)$w74->getProperty('res_door_id');
    assertTest(!empty($doorId), "DXW onStart returned non-empty res_door_id: {$doorId}");
    $door = $w74->getLink($doorId);
    assertTest($door instanceof \Dimx\Link, "Door exists in world links collection");
    assertTest($w74->getProperty('res_door_name') === 'Oak Door', "DXW onStart executed res_door_name -> 'Oak Door'");
    assertTest($w74->getProperty('res_door_dir') === 'E', "DXW onStart executed res_door_dir -> 'E'");
    assertTest($w74->getProperty('res_door_open') === true, "DXW onStart executed res_door_open -> true");
    assertTest($w74->getProperty('res_door_descr') === 'A heavy oak door', "DXW onStart executed res_door_descr -> 'A heavy oak door'");

    $dynRoomId = (string)$w74->getProperty('res_room_id');
    assertTest(!empty($dynRoomId), "DXW onStart NewRoom returned non-empty res_room_id: {$dynRoomId}");
    $dynRoom = $w74->getRoom($dynRoomId);
    assertTest($dynRoom instanceof \Dimx\Room, "NewRoom room exists in world rooms collection");
    assertTest($w74->getProperty('res_room_name') === 'Pannello Master', "DXW onStart executed res_room_name -> 'Pannello Master'");
    assertTest($w74->getProperty('res_room_descr') === 'Dynamic master control room', "DXW onStart executed res_room_descr -> 'Dynamic master control room'");
    assertTest((int)$w74->getProperty('res_room_isroom') === 1, "DXW onStart IsRoom(battleroomid) -> 1");

    // 3. Traversal test: Player navigates through the newly created dynamic link
    $testPlayer = new \Dimx\Player($w74, 'Explorer', 'p_test_explorer');
    $w74->addPlayer($testPlayer);
    $roomA = $w74->getRoom('room_a');
    $roomB = $w74->getRoom('room_b');
    $testPlayer->container = $roomA;

    assertTest($testPlayer->getRoom() === $roomA, "Player starts in room_a");
    $engine74->executeCommandAction($w74, $testPlayer, 'go', 'E', '');
    assertTest($testPlayer->getRoom() === $roomB, "Player successfully moved East through dynamic Oak Door into room_b");
    $engine74->executeCommandAction($w74, $testPlayer, 'go', 'W', '');
    assertTest($testPlayer->getRoom() === $roomA, "Player successfully moved West back through dynamic Oak Door into room_a");

    // Clean up
    @$pm->resetWorld($sec74WorldId);
}

if (shouldRun(75)) {
    echo "\n--- Section 75: Testing SmallBasic World Objects & Inspection Queries & test_world_inspection.dxw ---\n";

    // 1. Unit tests via ActionsRunner
    $sec75World = new \Dimx\World('sec75_world');
    $rHall = new \Dimx\Room($sec75World, 'Hall', 'rhall', 'Grand hall');
    $rYard = new \Dimx\Room($sec75World, 'Yard', 'ryard', 'Outer courtyard');
    $sec75World->addRoom($rHall);
    $sec75World->addRoom($rYard);

    $linkGate = new \Dimx\Link($sec75World, 'Iron Gate', 'lgate', $rHall, $rYard, true, 'N', 'A heavy gate');
    $sec75World->addLink($linkGate);

    $guardNpc = new \Dimx\Character($sec75World, 'Guard', 'cguard');
    $guardNpc->container = $rHall;
    $rHall->addObject($guardNpc);
    $sec75World->addCharacter($guardNpc);

    $swordItem = new \Dimx\Item($sec75World, 'Broadsword', 'isword');
    $swordItem->setProperty('type', 'weapon.sword');
    $swordItem->container = $rHall;
    $rHall->addObject($swordItem);
    $sec75World->addItem($swordItem);

    $pAlice = new \Dimx\Player($sec75World, 'Alice', 'palice');
    $pAlice->setProperty('gold', 100);
    $pAlice->setProperty('rank', 'Knight');
    $pAlice->container = $rHall;
    $rHall->addObject($pAlice);
    $sec75World->addPlayer($pAlice);

    $runner75 = new \Dimx\ActionsRunner($sec75World, null, null, null);

    // getCharactersIn: should include guardNpc and pAlice (Player is a Character)
    $runner75->run('Dim charsHall = getCharactersIn(rhall)');
    $charsHall = $runner75->getLocalVar('charsHall');
    assertTest(is_array($charsHall) && count($charsHall) === 2, "getCharactersIn(rhall) returns 2 characters (NPC + Player)");
    assertTest(isset($charsHall['cguard']), "getCharactersIn includes cguard");
    assertTest(isset($charsHall['palice']), "getCharactersIn includes palice");

    // getPlayersIn: should only include pAlice
    $runner75->run('Dim playersHall = getPlayersIn(rhall)');
    $playersHall = $runner75->getLocalVar('playersHall');
    assertTest(is_array($playersHall) && count($playersHall) === 1, "getPlayersIn(rhall) returns 1 player");
    assertTest(isset($playersHall['palice']), "getPlayersIn includes palice");
    assertTest(!isset($playersHall['cguard']), "getPlayersIn does not include NPC cguard");

    // getLinksFrom
    $runner75->run('Dim linksHall = getLinksFrom(rhall)');
    $linksHall = $runner75->getLocalVar('linksHall');
    assertTest(is_array($linksHall) && count($linksHall) === 1, "getLinksFrom(rhall) returns 1 link");
    assertTest(isset($linksHall['lgate']), "getLinksFrom includes lgate");

    // getObject
    $runner75->run('Dim resolvedHall = getObject("rhall")');
    $resolvedHall = $runner75->getLocalVar('resolvedHall');
    assertTest($resolvedHall === $rHall, "getObject resolves 'rhall' to Room instance");
    $runner75->run('Dim resolvedGuard = getObject("cguard")');
    $resolvedGuard = $runner75->getLocalVar('resolvedGuard');
    assertTest($resolvedGuard === $guardNpc, "getObject resolves 'cguard' to Character instance");
    $runner75->run('Dim resolvedMissing = getObject("missing_id")');
    $resolvedMissing = $runner75->getLocalVar('resolvedMissing');
    assertTest($resolvedMissing === null || $resolvedMissing === '', "getObject returns null/empty for non-existent ID");

    // getPlayerProperties
    $runner75->run('Dim aliceProps = getPlayerProperties("palice")');
    $aliceProps = $runner75->getLocalVar('aliceProps');
    assertTest(is_array($aliceProps) && (int)($aliceProps['gold'] ?? 0) === 100, "getPlayerProperties retrieves active player gold = 100");
    assertTest(($aliceProps['rank'] ?? '') === 'Knight', "getPlayerProperties retrieves rank = 'Knight'");

    // getRooms
    $runner75->run('Dim allRooms = getRooms()');
    $allRooms = $runner75->getLocalVar('allRooms');
    assertTest(is_array($allRooms) && count($allRooms) === 2, "getRooms() returns all 2 world rooms");
    $runner75->run('Dim exclRooms = getRooms("ryard")');
    $exclRooms = $runner75->getLocalVar('exclRooms');
    assertTest(is_array($exclRooms) && count($exclRooms) === 1 && isset($exclRooms['rhall']), "getRooms with exclusion returns only rhall");

    // getRoomsFrom
    $runner75->run('Dim roomsFromHall = getRoomsFrom(rhall)');
    $roomsFromHall = $runner75->getLocalVar('roomsFromHall');
    assertTest(is_array($roomsFromHall) && count($roomsFromHall) === 1 && isset($roomsFromHall['ryard']), "getRoomsFrom(rhall) returns ryard when gate is open");
    // Close gate and test
    $linkGate->open = false;
    $runner75->run('Dim roomsFromClosed = getRoomsFrom(rhall)');
    $roomsFromClosed = $runner75->getLocalVar('roomsFromClosed');
    assertTest(is_array($roomsFromClosed) && count($roomsFromClosed) === 0, "getRoomsFrom(rhall) returns empty set when gate is closed");
    $linkGate->open = true;

    // IsCharacter
    $runner75->run('Dim isCharGuard = IsCharacter(cguard)');
    assertTest((int)$runner75->getLocalVar('isCharGuard') === 1, "IsCharacter(cguard) returns 1");
    $runner75->run('Dim isCharAlice = IsCharacter(palice)');
    assertTest((int)$runner75->getLocalVar('isCharAlice') === 1, "IsCharacter(palice) returns 1");
    $runner75->run('Dim isCharHall = IsCharacter(rhall)');
    assertTest((int)$runner75->getLocalVar('isCharHall') === 0, "IsCharacter(rhall) returns 0");

    // IsPlayer
    $runner75->run('Dim isPlayerAlice = IsPlayer(palice)');
    assertTest((int)$runner75->getLocalVar('isPlayerAlice') === 1, "IsPlayer(palice) returns 1");
    $runner75->run('Dim isPlayerGuard = IsPlayer(cguard)');
    assertTest((int)$runner75->getLocalVar('isPlayerGuard') === 0, "IsPlayer(cguard) returns 0");
    $runner75->run('Dim isPlayerHall = IsPlayer(rhall)');
    assertTest((int)$runner75->getLocalVar('isPlayerHall') === 0, "IsPlayer(rhall) returns 0");

    // IsRoom
    $runner75->run('Dim isRoomHall = IsRoom(rhall)');
    assertTest((int)$runner75->getLocalVar('isRoomHall') === 1, "IsRoom(rhall) returns 1");
    $runner75->run('Dim isRoomGuard = IsRoom(cguard)');
    assertTest((int)$runner75->getLocalVar('isRoomGuard') === 0, "IsRoom(cguard) returns 0");

    // MainType
    $runner75->run('Dim typeSword = MainType(isword)');
    assertTest($runner75->getLocalVar('typeSword') === 'weapon', "MainType(weapon.sword) returns 'weapon'");
    $runner75->run('Dim typeHall = MainType(rhall)');
    assertTest($runner75->getLocalVar('typeHall') === 'room', "MainType(rhall) returns 'room'");
    $runner75->run('Dim typeGuard = MainType(cguard)');
    assertTest($runner75->getLocalVar('typeGuard') === 'character', "MainType(cguard) returns 'character'");
    $runner75->run('Dim typeAlice = MainType(palice)');
    assertTest($runner75->getLocalVar('typeAlice') === 'player', "MainType(palice) returns 'player'");

    // 2. Integration test: Load test_world_inspection.dxw with GameEngine and verify onStart execution
    $sec75WorldId = 'test_w_sec75_' . uniqid();
    $sec75DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_world_inspection.dxw';
    $engine75 = new \Dimx\GameEngine($pm, $sec75WorldId, $sec75DxwPath);

    // Save hero_properties setting before loading world
    $pm->saveSetting($sec75WorldId, 'hero_properties', 'gold=250,class=warrior');

    $w75 = $engine75->loadOrSeedWorld();
    assertTest($w75 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_world_inspection.dxw");

    assertTest((int)$w75->getProperty('res_chars_count') === 1, "DXW onStart getCharactersIn count is 1");
    assertTest($w75->getProperty('res_has_guard') !== false && (string)$w75->getProperty('res_has_guard') !== '-1', "DXW onStart guard found in room_hall characters");

    assertTest((int)$w75->getProperty('res_links_count') === 1, "DXW onStart getLinksFrom count is 1");
    assertTest($w75->getProperty('res_has_door') !== false && (string)$w75->getProperty('res_has_door') !== '-1', "DXW onStart hall_door found in links");

    assertTest($w75->getProperty('res_obj_hall_name') === 'Grand Hall', "DXW onStart getObject('room_hall').name -> 'Grand Hall'");
    assertTest($w75->getProperty('res_obj_guard_name') === 'Castle Guard', "DXW onStart getObject('guard').name -> 'Castle Guard'");
    assertTest($w75->getProperty('res_obj_missing') == 1, "DXW onStart getObject('no_such_object') -> empty");

    assertTest((string)$w75->getProperty('res_hero_gold') === '250', "DXW onStart getPlayerProperties('hero') gold -> 250");
    assertTest($w75->getProperty('res_hero_class') === 'warrior', "DXW onStart getPlayerProperties('hero') class -> 'warrior'");

    assertTest((int)$w75->getProperty('res_players_count') === 0, "DXW onStart getPlayersIn count is 0");

    assertTest((int)$w75->getProperty('res_all_rooms_count') === 2, "DXW onStart getRooms count is 2");
    assertTest((int)$w75->getProperty('res_excl_rooms_count') === 1, "DXW onStart getRooms with exclusion count is 1");
    assertTest($w75->getProperty('res_excl_has_hall') !== false && (string)$w75->getProperty('res_excl_has_hall') !== '-1', "DXW onStart exclRooms has room_hall");

    assertTest((int)$w75->getProperty('res_reachable_count') === 1, "DXW onStart getRoomsFrom count is 1");
    assertTest($w75->getProperty('res_has_garden') !== false && (string)$w75->getProperty('res_has_garden') !== '-1', "DXW onStart reachable has room_garden");

    assertTest((int)$w75->getProperty('res_is_char_guard') === 1, "DXW onStart IsCharacter(guard) -> 1");
    assertTest((int)$w75->getProperty('res_is_char_hall') === 0, "DXW onStart IsCharacter(room_hall) -> 0");
    assertTest((int)$w75->getProperty('res_is_player_guard') === 0, "DXW onStart IsPlayer(guard) -> 0");
    assertTest((int)$w75->getProperty('res_is_room_hall') === 1, "DXW onStart IsRoom(room_hall) -> 1");
    assertTest((int)$w75->getProperty('res_is_room_guard') === 0, "DXW onStart IsRoom(guard) -> 0");

    assertTest($w75->getProperty('res_type_sword') === 'weapon', "DXW onStart MainType(magic_sword) -> 'weapon'");
    assertTest($w75->getProperty('res_type_coin') === 'treasure', "DXW onStart MainType(gold_coin) -> 'treasure'");
    assertTest($w75->getProperty('res_type_hall') === 'room', "DXW onStart MainType(room_hall) -> 'room'");
    assertTest($w75->getProperty('res_type_guard') === 'character', "DXW onStart MainType(guard) -> 'character'");

    // Clean up
    @$pm->resetWorld($sec75WorldId);
}

if (shouldRun(76)) {
    echo "\n--- Section 76: Testing SmallBasic System, Scripting & Environment Functions & test_system_env.dxw ---\n";

    // 1. Unit tests via ActionsRunner
    $sec76World = new \Dimx\World('sec76_world', 'Matrix Realm');
    $sec76World->site = 'http://matrix.dimensione-x.net';
    $sec76World->setProperty('version', '2.5');
    $sec76World->imagesFolderPublic = 'http://matrix.dimensione-x.net/images';
    $sec76World->baseUrl = 'http://matrix.dimensione-x.net/game';

    // Register test event
    $sec76World->registerEvent(new \Dimx\Event('teleportAction', "Display \$WORLD, 'Teleporting!'"));

    // Register test panel
    $testPanel = new \Dimx\Panel('tactical_panel');
    $testPanel->addButton(new \Dimx\Ctrl('scan', \Dimx\Ctrl::TYPE_BUTTON, 'Scan Area'));
    $sec76World->addPanel($testPanel);

    // Set setting
    $pm->saveSetting('sec76_world', 'motd', 'Welcome to the Matrix');

    $runner76 = new \Dimx\ActionsRunner($sec76World, null, null, null);

    // ExistScript
    $runner76->run('Dim hasTeleport = ExistScript("teleportAction")');
    assertTest((int)$runner76->getLocalVar('hasTeleport') === 1, "ExistScript('teleportAction') returns 1");
    $runner76->run('Dim hasMissing = ExistScript("missingScript")');
    assertTest((int)$runner76->getLocalVar('hasMissing') === 0, "ExistScript('missingScript') returns 0");

    // getTime
    $runner76->run('Dim yr = getTime("yyyy")');
    assertTest((string)$runner76->getLocalVar('yr') === date('Y'), "getTime('yyyy') returns current year: " . date('Y'));
    $runner76->run('Dim mon = getTime("MM")');
    assertTest((string)$runner76->getLocalVar('mon') === date('m'), "getTime('MM') returns current month: " . date('m'));
    $runner76->run('Dim day = getTime("dd")');
    assertTest((string)$runner76->getLocalVar('day') === date('d'), "getTime('dd') returns current day: " . date('d'));
    $runner76->run('Dim timeHhMm = getTime("HH:mm")');
    assertTest((string)$runner76->getLocalVar('timeHhMm') === date('H:i'), "getTime('HH:mm') returns current time: " . date('H:i'));

    // HttpFetch
    $runner76->run('Dim fetchBad1 = HttpFetch("ftp://example.com/file")');
    assertTest($runner76->getLocalVar('fetchBad1') === '', "HttpFetch with ftp:// returns empty string");
    $runner76->run('Dim fetchBad2 = HttpFetch("not_a_valid_url")');
    assertTest($runner76->getLocalVar('fetchBad2') === '', "HttpFetch with invalid URL returns empty string");

    // PanelHtml
    $runner76->run('Dim panelHtmlOutput = PanelHtml("tactical_panel")');
    $htmlOut = (string)$runner76->getLocalVar('panelHtmlOutput');
    assertTest(str_contains($htmlOut, 'dimx-panel'), "PanelHtml output contains 'dimx-panel' class");
    assertTest(str_contains($htmlOut, 'panel_tactical_panel'), "PanelHtml output contains panel ID selector");
    assertTest(str_contains($htmlOut, 'Scan Area'), "PanelHtml output contains control button caption");
    $runner76->run('Dim fakePanelHtml = PanelHtml("unexistent_panel")');
    assertTest($runner76->getLocalVar('fakePanelHtml') === '', "PanelHtml for unexistent panel returns empty string");

    // getSetting & SaveSetting
    $runner76->run('Dim motdSetting = getSetting("motd", "Default MOTD")');
    assertTest($runner76->getLocalVar('motdSetting') === 'Welcome to the Matrix', "getSetting('motd') retrieves persisted setting");
    $runner76->run('Dim defSetting = getSetting("non_existent_key", "Fallback Value")');
    assertTest($runner76->getLocalVar('defSetting') === 'Fallback Value', "getSetting returns fallback default value");
    $runner76->run("SaveSetting \"hiscore\", 9999\nDim hi = getSetting(\"hiscore\")");
    assertTest((int)$runner76->getLocalVar('hi') === 9999, "SaveSetting persists scalar value 'hiscore' => 9999 and getSetting retrieves it");
    $runner76->run("Dim myPrefs = NewSet(\"theme=dark, sound=1\")\nSaveSetting \"prefs\", myPrefs\nDim loadedPrefs = getSetting(\"prefs\")");
    $loadedPrefs = $runner76->getLocalVar('loadedPrefs');
    assertTest(is_array($loadedPrefs) && ($loadedPrefs['theme'] ?? '') === 'dark' && (int)($loadedPrefs['sound'] ?? 0) === 1, "SaveSetting persists a SET (!set!) and getSetting restores it as an array");

    // gameInfo
    $runner76->run('Dim gWorldName = gameInfo("worldname")');
    assertTest($runner76->getLocalVar('gWorldName') === 'Matrix Realm', "gameInfo('worldname') returns 'Matrix Realm'");
    $runner76->run('Dim gSite = gameInfo("site")');
    assertTest($runner76->getLocalVar('gSite') === 'http://matrix.dimensione-x.net', "gameInfo('site') returns world site");
    $runner76->run('Dim gImages = gameInfo("imagesfolder")');
    assertTest($runner76->getLocalVar('gImages') === 'http://matrix.dimensione-x.net/images', "gameInfo('imagesfolder') returns images folder URL");
    $runner76->run('Dim gNavigator = gameInfo("navigator")');
    assertTest($runner76->getLocalVar('gNavigator') === 'http://matrix.dimensione-x.net/game', "gameInfo('navigator') returns base URL");
    $runner76->run('Dim gVersion = gameInfo("version")');
    assertTest($runner76->getLocalVar('gVersion') === '2.5', "gameInfo('version') returns world version");

    // 2. Integration test: Load test_system_env.dxw with GameEngine and verify onStart execution
    $sec76WorldId = 'test_w_sec76_' . uniqid();
    $sec76DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_system_env.dxw';
    $engine76 = new \Dimx\GameEngine($pm, $sec76WorldId, $sec76DxwPath);

    $w76 = $engine76->loadOrSeedWorld();
    assertTest($w76 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_system_env.dxw");

    assertTest((int)$w76->getProperty('res_has_onstart') === 1, "DXW onStart ExistScript('onStart') -> 1");
    assertTest((int)$w76->getProperty('res_has_customsub') === 1, "DXW onStart ExistScript('customSub') -> 1");
    assertTest((int)$w76->getProperty('res_has_fake') === 0, "DXW onStart ExistScript('nonExistentScript') -> 0");

    assertTest((string)$w76->getProperty('res_year') === date('Y'), "DXW onStart getTime('yyyy') matches date('Y')");
    assertTest((string)$w76->getProperty('res_time_hhmm') === date('H:i'), "DXW onStart getTime('HH:mm') matches date('H:i')");

    assertTest($w76->getProperty('res_invalid_url') === '', "DXW onStart HttpFetch with ftp:// returns empty string");

    $dxwPanelHtml = (string)$w76->getProperty('res_panel_html');
    assertTest(str_contains($dxwPanelHtml, 'dimx-panel'), "DXW onStart PanelHtml('default') contains 'dimx-panel'");
    assertTest(str_contains($dxwPanelHtml, 'panel_default'), "DXW onStart PanelHtml('default') contains 'panel_default'");
    assertTest($w76->getProperty('res_fake_panel') === '', "DXW onStart PanelHtml('fake_panel_id') returns empty string");

    assertTest($w76->getProperty('res_setting_def') === 'Welcome Adventurer', "DXW onStart getSetting('custom_motd', 'Welcome Adventurer') -> 'Welcome Adventurer'");
    assertTest((int)$w76->getProperty('res_saved_hiscore') === 4500, "DXW onStart SaveSetting + getSetting('hiscore') -> 4500");
    assertTest($w76->getProperty('res_saved_hiscoretext') === 'Best score: 4500 by Champion', "DXW onStart SaveSetting + getSetting('hiscoretext') -> 'Best score: 4500 by Champion'");
    assertTest((int)$w76->getProperty('res_loaded_set_gold') === 300, "DXW onStart SaveSetting SET + getSetting('champion_profile')('gold') -> 300");
    assertTest($w76->getProperty('res_loaded_set_rank') === 'Paladin', "DXW onStart SaveSetting SET + getSetting('champion_profile')('rank') -> 'Paladin'");

    assertTest($w76->getProperty('res_info_worldname') === 'System and Environment Test World', "DXW onStart gameInfo('worldname') -> 'System and Environment Test World'");
    assertTest($w76->getProperty('res_info_site') === 'http://www.dimensione-x.net', "DXW onStart gameInfo('site') -> 'http://www.dimensione-x.net'");

    // Clean up
    @$pm->resetWorld($sec76WorldId);
}

if (shouldRun(77)) {
    echo "\n--- Section 77: Testing SmallBasic Kill Instruction (Items, NPCs, Players, Rooms, Default \$AGENT) & test_kill.dxw ---\n";

    // 1. Unit tests via ActionsRunner
    $sec77World = new \Dimx\World('sec77_world', 'Kill Test World');
    $rArena = new \Dimx\Room($sec77World, 'Arena', 'r_arena', 'Main combat arena');
    $rDoomed = new \Dimx\Room($sec77World, 'Doomed Room', 'r_doomed', 'A room to be destroyed');
    $sec77World->addRoom($rArena);
    $sec77World->addRoom($rDoomed);

    // Item container with inner item
    $chest = new \Dimx\Item($sec77World, 'Chest', 'i_chest');
    $chest->move($rArena, false);
    $sec77World->addItem($chest);

    $ruby = new \Dimx\Item($sec77World, 'Ruby', 'i_ruby');
    $ruby->move($chest, false);
    $sec77World->addItem($ruby);

    // NPC carrying a club
    $orc = new \Dimx\Character($sec77World, 'Orc Warrior', 'c_orc');
    $orc->move($rArena);
    $sec77World->addCharacter($orc);

    $club = new \Dimx\Item($sec77World, 'Iron Club', 'i_club');
    $club->move($orc, false);
    $sec77World->addItem($club);

    // Player 1 (explicit Kill victim) carrying a shield
    $pVictim = new \Dimx\Player($sec77World, 'SirGalahad', 'p_galahad');
    $pVictim->move($rArena);
    $sec77World->addPlayer($pVictim);

    $shield = new \Dimx\Item($sec77World, 'Steel Shield', 'i_shield');
    $shield->move($pVictim, false);
    $sec77World->addItem($shield);

    // Player 2 ($AGENT for default Kill with no argument) carrying a helm
    $pAgent = new \Dimx\Player($sec77World, 'Lancelot', 'p_lancelot');
    $pAgent->move($rArena);
    $sec77World->addPlayer($pAgent);

    $helm = new \Dimx\Item($sec77World, 'Bronze Helm', 'i_helm');
    $helm->move($pAgent, false);
    $sec77World->addItem($helm);

    $runner77 = new \Dimx\ActionsRunner($sec77World, $rArena, $pAgent, null);

    // 1a. Kill item container -> removes chest and drops ruby onto r_arena floor
    $runner77->run('Kill i_chest');
    assertTest($sec77World->getItem('i_chest') === null && !isset($rArena->contents['i_chest']), "Kill i_chest removes chest from world and room");
    assertTest($ruby->container === $rArena && isset($rArena->contents['i_ruby']), "Kill i_chest drops inner item i_ruby into enclosing room r_arena");

    // 1b. Kill NPC -> removes orc and drops club into r_arena
    $runner77->run('Kill c_orc');
    assertTest($sec77World->getCharacter('c_orc') === null && !isset($rArena->contents['c_orc']), "Kill c_orc removes NPC from world and room");
    assertTest($club->container === $rArena && isset($rArena->contents['i_club']), "Kill c_orc drops carried i_club into room r_arena");

    // 1c. Kill Player explicitly -> drops shield, displays killed message, sends player to limbo (STAYZOMBIE)
    $runner77->run('Kill p_galahad');
    assertTest($shield->container === $rArena && isset($rArena->contents['i_shield']), "Kill p_galahad drops carried i_shield into room r_arena");
    assertTest($pVictim->container === null && !isset($rArena->contents['p_galahad']), "Kill p_galahad removes player from room into limbo (container === null)");
    assertTest(isset($sec77World->players['p_galahad']), "Kill p_galahad keeps player in world.players (stayZombie)");
    $victimConsole = implode(' ', $pVictim->drainConsole());
    assertTest(str_contains($victimConsole, 'You have been killed by Lancelot'), "Killed player receives 'You have been killed by Lancelot' message");
    assertTest($pVictim->hasPendingCommand('refresh!ctrls') && $pVictim->hasPendingCommand('refresh!scene'), "Killed player receives refresh!ctrls and refresh!scene commands");

    // 1d. Kill with no arguments -> defaults to $AGENT (p_lancelot)
    $runner77->run('Kill');
    assertTest($helm->container === $rArena && isset($rArena->contents['i_helm']), 'Kill (no args) drops $AGENT\'s carried i_helm into room r_arena');
    assertTest($pAgent->container === null && !isset($rArena->contents['p_lancelot']), 'Kill (no args) sends $AGENT to limbo');

    // 1e. Kill Link -> removes link from world and from connected rooms' ways
    $rAnnex = new \Dimx\Room($sec77World, 'Annex', 'r_annex', 'Annex room');
    $sec77World->addRoom($rAnnex);
    $linkBridge = new \Dimx\Link($sec77World, 'Bridge', 'l_bridge', $rArena, $rAnnex, true, 'E', 'A bridge');
    $sec77World->addLink($linkBridge);
    assertTest($sec77World->getLink('l_bridge') === $linkBridge && isset($rArena->ways['l_bridge']) && isset($rAnnex->ways['l_bridge']), "Pre-Kill: l_bridge exists in world and both rooms");
    $runner77->run('Kill l_bridge');
    assertTest($sec77World->getLink('l_bridge') === null && !isset($rArena->ways['l_bridge']) && !isset($rAnnex->ways['l_bridge']), "Kill l_bridge removes link from world and detaches from both connected rooms");

    // 1f. Kill Room (including detaching any links connected to it)
    $linkDoomed = new \Dimx\Link($sec77World, 'Tunnel', 'l_tunnel', $rArena, $rDoomed, true, 'N', 'A tunnel');
    $sec77World->addLink($linkDoomed);
    $runner77->run('Kill r_doomed');
    assertTest($sec77World->getRoom('r_doomed') === null, "Kill r_doomed removes room from world");
    assertTest($sec77World->getLink('l_tunnel') === null && !isset($rArena->ways['l_tunnel']), "Kill r_doomed also removes links connected to r_doomed");

    // 1g. Kill non-existent object (graceful no-op)
    $runner77->run('Kill non_existent_entity');
    assertTest(true, "Kill on non-existent object completes gracefully without error");

    // 2. Integration test: Load test_kill.dxw with GameEngine and verify onStart execution
    $sec77WorldId = 'test_w_sec77_' . uniqid();
    $sec77DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_kill.dxw';
    $engine77 = new \Dimx\GameEngine($pm, $sec77WorldId, $sec77DxwPath);

    $w77 = $engine77->loadOrSeedWorld();
    assertTest($w77 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_kill.dxw");

    assertTest((bool)$w77->getProperty('res_pre_crate') === true, "DXW pre-Kill wooden_crate existed");
    assertTest((bool)$w77->getProperty('res_pre_goblin') === true, "DXW pre-Kill goblin existed");
    assertTest((bool)$w77->getProperty('res_pre_room_temp') === true, "DXW pre-Kill room_temp existed");
    assertTest((bool)$w77->getProperty('res_pre_link') === true && (int)$w77->getProperty('res_pre_links_cnt') === 1, "DXW pre-Kill bridge_link existed and room_arena had 1 link");
    assertTest($w77->getProperty('res_pre_key_loc') === 'wooden_crate', "DXW pre-Kill gold_key was inside wooden_crate");
    assertTest($w77->getProperty('res_pre_dagger_loc') === 'goblin', "DXW pre-Kill goblin_dagger was carried by goblin");

    assertTest((bool)$w77->getProperty('res_post_crate') === false, "DXW post-Kill wooden_crate no longer exists");
    assertTest($w77->getProperty('res_post_key_loc') === 'room_arena', "DXW post-Kill gold_key dropped into room_arena");
    assertTest((bool)$w77->getProperty('res_post_goblin') === false, "DXW post-Kill goblin no longer exists");
    assertTest($w77->getProperty('res_post_dagger_loc') === 'room_arena', "DXW post-Kill goblin_dagger dropped into room_arena");
    assertTest((bool)$w77->getProperty('res_post_link') === false && (int)$w77->getProperty('res_post_links_cnt') === 0, "DXW post-Kill bridge_link no longer exists and room_arena has 0 links");
    assertTest((bool)$w77->getProperty('res_post_room_temp') === false, "DXW post-Kill room_temp no longer exists");

    // Clean up
    @$pm->resetWorld($sec77WorldId);

    // 3. Multiplayer player death via Living -> removePeople() broadcasts "<Name> has left us." to surviving players without hear() crash
    $mpDieWorld = new \Dimx\World('sec77_mp_die');
    $mpDieRoom = new \Dimx\Room($mpDieWorld, 'Catacombs', 'r_cat');
    $mpDieWorld->addRoom($mpDieRoom);
    $mpDieWorld->getDefaultCharacter(); // 'a voice...'

    $pVictim = new \Dimx\Player($mpDieWorld, 'Ilboto', 'p_10_victim');
    $pVictim->setProperty('Salute', 0);
    $pVictim->move($mpDieRoom, false);
    $mpDieWorld->addPlayer($pVictim);

    $pSurvivor = new \Dimx\Player($mpDieWorld, 'Cris', 'p_1_survivor');
    $pSurvivor->setProperty('Salute', 100);
    $pSurvivor->move($mpDieRoom, false);
    $mpDieWorld->addPlayer($pSurvivor);

    $mpLivingEv = new \Dimx\Event('Living', 'EVENT');
    $mpLivingEv->actions = "Return (\$OWNER.Salute > 0)";
    $mpDieWorld->events['Living'] = $mpLivingEv;

    $mpDieWorld->tick(true);

    assertTest(
        $pVictim->isDead === true && !isset($mpDieWorld->players[$pVictim->id]) && isset($mpDieWorld->players[$pSurvivor->id]),
        "Multiplayer tick death removes dying player while keeping surviving player connected"
    );
    assertTest(
        count($pSurvivor->messagesQueue) === 1
            && ($pSurvivor->messagesQueue[0]['text'] ?? '') === 'Ilboto has left us.'
            && ($pSurvivor->messagesQueue[0]['sender'] ?? '') === 'a voice'
            && $pSurvivor->newMessages === true,
        "Surviving player receives 'Ilboto has left us.' chat message from defaultCharacter ('a voice')"
    );
    assertTest(
        count($pVictim->messagesQueue) === 0,
        "Dying player does not receive their own 'has left us.' broadcast"
    );

    // 4. AdvObject::moveTo() when onReceiveItem kills $this and returns false (0) does not crash on null $this->world->log()
    $rDest = new \Dimx\Room($mpDieWorld, 'Incinerator', 'r_incin');
    $mpDieWorld->addRoom($rDest);
    $burnItem = new \Dimx\Item($mpDieWorld, 'paper', 'it_paper');
    $burnItem->move($mpDieRoom, false);
    $mpDieWorld->addItem($burnItem);

    $incinEv = new \Dimx\Event('r_incin.onReceiveItem', 'EVENT');
    $incinEv->ownerId = 'r_incin';
    $incinEv->actions = "Kill \$TARGET\nReturn false";
    $mpDieWorld->registerEvent($incinEv);

    $moveKilledRes = $burnItem->moveTo($rDest, $pSurvivor, false, true);
    assertTest(
        $moveKilledRes === false && $burnItem->world === null && $burnItem->container === null,
        "moveTo() handles object killed inside cancelling onReceiveItem without null world->log() crash"
    );

    // 5. Player disappearance (World::removePlayer / stale eviction) force-drops all carried items
    //    into the player's current container and triggers all 4 drop events (whenDropped, onLooseItem,
    //    onEnter, onReceiveItem) while ignoring false/0 cancellation outcomes.
    $dropWorld = new \Dimx\World('sec77_force_drop');
    $rTeahouse = new \Dimx\Room($dropWorld, 'Village Teahouse', 'r_teahouse');
    $dropWorld->addRoom($rTeahouse);

    $pCris64 = new \Dimx\Player($dropWorld, 'Cris64', 'p_66_old');
    $pCris64->move($rTeahouse, false);
    $dropWorld->addPlayer($pCris64);

    $itFan = new \Dimx\Item($dropWorld, 'Silk Folding Fan', 'it_fan');
    $itFan->move($pCris64, false);
    $dropWorld->addItem($itFan);

    $itBrush = new \Dimx\Item($dropWorld, 'Bamboo Calligraphy Brush', 'it_brush');
    $itBrush->move($pCris64, false);
    $dropWorld->addItem($itBrush);

    // Register all 4 drop events, EVERY ONE returning false to attempt cancellation
    foreach ([
        ['it_fan.whenDropped', 'it_fan', '$WORLD.ev_log = $WORLD.ev_log & "whenDropped,"'],
        ['onLooseItem', null, '$WORLD.ev_log = $WORLD.ev_log & "onLooseItem:" & $TARGET.id & ","'],
        ['it_fan.onEnter', 'it_fan', '$WORLD.ev_log = $WORLD.ev_log & "onEnter,"'],
        ['r_teahouse.onReceiveItem', 'r_teahouse', '$WORLD.ev_log = $WORLD.ev_log & "onReceiveItem:" & $TARGET.id & ","'],
    ] as [$evId, $evOwner, $evLine]) {
        $ev = new \Dimx\Event($evId, 'EVENT');
        $ev->ownerId = $evOwner;
        $ev->actions = $evLine . "\nReturn false";
        $dropWorld->registerEvent($ev);
    }
    $dropWorld->setProperty('ev_log', '');

    // Verify normal drop IS cancelled by Return false
    $normalDropRes = $pCris64->actDrop($itFan, $rTeahouse);
    assertTest(
        $normalDropRes === false && $itFan->container === $pCris64,
        "Normal actDrop() respects Return false from whenDropped and keeps item in inventory"
    );

    // Reset event log and remove player (as happens on stale session eviction / disconnect)
    $dropWorld->setProperty('ev_log', '');
    $dropWorld->removePlayer($pCris64);

    $evLog = (string)$dropWorld->getProperty('ev_log');
    assertTest(
        !isset($dropWorld->players[$pCris64->id]) && empty($pCris64->contents),
        "removePlayer() removes player from world and empties player->contents"
    );
    assertTest(
        $itFan->container === $rTeahouse && $itBrush->container === $rTeahouse,
        "removePlayer() force-drops all carried items into current room despite Return false in drop events"
    );
    assertTest(
        str_contains($evLog, 'whenDropped,')
            && str_contains($evLog, 'onLooseItem:it_fan,')
            && str_contains($evLog, 'onEnter,')
            && str_contains($evLog, 'onReceiveItem:it_fan,')
            && str_contains($evLog, 'onLooseItem:it_brush,')
            && str_contains($evLog, 'onReceiveItem:it_brush,'),
        "removePlayer() fires all 4 normal drop events (whenDropped, onLooseItem, onEnter, onReceiveItem): '{$evLog}'"
    );

    // Verify re-login restoreTo() now succeeds on the dropped item (no longer trapped in orphaned Player)
    unset($dropWorld->events['onLooseItem']);
    $pCris64New = new \Dimx\Player($dropWorld, 'Cris64', 'p_66_new');
    $pCris64New->move($rTeahouse, false);
    $dropWorld->addPlayer($pCris64New);
    assertTest(
        $itFan->restoreTo($pCris64New, $dropWorld) === true && $itFan->container === $pCris64New,
        "After removePlayer() force-drop, Item::restoreTo() succeeds for the reconnecting player"
    );

    // 6. Vehicle-full fallback: if player's immediate container (Vehicle) lacks free space, forceDrop falls back to enclosing Room
    // Player default volume is 10, so capacity=11 leaves 1 free space (fits it_fan vol=1, overflows it_heavy vol=2 to Room)
    $vSmall = new \Dimx\Vehicle($dropWorld, 'Tiny Boat', 'v_boat', 'Small boat', null, 'capacity=11,open=1', 11, 5);
    $vSmall->move($rTeahouse, false);
    $dropWorld->addItem($vSmall);
    $pCris64New->move($vSmall, false);
    $itHeavy = new \Dimx\Item($dropWorld, 'Heavy Crate', 'it_heavy', 'Heavy', null, 'pickable=1,volume=2', 0, 2);
    $itHeavy->move($pCris64New, false);
    $dropWorld->addItem($itHeavy);

    $dropWorld->removePlayer($pCris64New);
    assertTest(
        $itHeavy->container === $rTeahouse && $itFan->container === $vSmall,
        "removePlayer() drops fitting item into current Vehicle and falls back to enclosing Room when Vehicle lacks capacity"
    );

    // 7. loadOrSeedWorld(true) (e.g. login page / view=players) persists world state when stale players are pruned
    $pruneWid = 'test_w_sec77_prune_' . uniqid();
    $pruneEngine = new \Dimx\GameEngine($pm, $pruneWid, null, '', ['playerTimeout' => 90]);
    $pw = $pruneEngine->loadOrSeedWorld(false);
    $pRoom = (!empty($pw->defaultRoom) ? $pw->getRoom($pw->defaultRoom) : null) ?? reset($pw->rooms);
    $staleP = new \Dimx\Player($pw, 'Cris20Stale', 'p_stale_1');
    $staleP->move($pRoom, false);
    $staleP->recordInteraction(time() - 120); // idle 120s >= 90s
    $pw->addPlayer($staleP);
    $staleItem = new \Dimx\Item($pw, 'Stale Fan', 'it_stale_fan');
    $staleItem->move($staleP, false);
    $pw->addItem($staleItem);
    $pm->saveWorld($pw);

    // Trigger loadOrSeedWorld(true) WITHOUT calling saveWorld() afterward (simulating login page load)
    $pwAfterPrune = $pruneEngine->loadOrSeedWorld(true);
    assertTest(
        empty($pwAfterPrune->players) && $pwAfterPrune->getItem('it_stale_fan')?->container?->id === $pRoom->id,
        "loadOrSeedWorld(true) prunes stale player and drops their carried item into the room"
    );

    // Reload from persistence with pruneStale=false to prove the prune was persisted
    $pwReloaded = $pruneEngine->loadOrSeedWorld(false);
    assertTest(
        empty($pwReloaded->players) && $pwReloaded->getItem('it_stale_fan')?->container?->id === $pRoom->id,
        "loadOrSeedWorld(true) persisted the pruned world state so stale player is gone on reload"
    );
    @$pm->resetWorld($pruneWid);
}

if (shouldRun(78)) {
    echo "\n--- Section 78: Testing SmallBasic SetAdd & SetRemove Instructions & test_set_array_functions.dxw ---\n";

    $sec78World = new \Dimx\World('sec78_world');
    $rLab = new \Dimx\Room($sec78World, 'Lab', 'r_lab', 'Test lab');
    $sec78World->addRoom($rLab);
    $sec78World->sets['global_scores'] = ['alice' => 10, 'bob' => 20];
    $sec78World->setProperty('global_scores', $sec78World->sets['global_scores']);

    $runner78 = new \Dimx\ActionsRunner($sec78World, $rLab, null, null);

    // 1. SetAdd on local set (new key + case-insensitive overwrite)
    $runner78->run("Dim localSet = NewSet(\"a=1, b=2\")\nSetAdd localSet, \"c\", 3\nSetAdd localSet, \"B\", 22");
    $localSet = $runner78->getLocalVar('localSet');
    assertTest(is_array($localSet) && count($localSet) === 3, "SetAdd on local set results in 3 elements");
    assertTest((int)($localSet['c'] ?? 0) === 3, "SetAdd added key 'c' => 3");
    assertTest((int)($localSet['b'] ?? 0) === 22, "SetAdd updated existing key 'b' case-insensitively to 22");

    // 2. SetRemove on local set (case-insensitive removal + non-existent key no-op)
    $runner78->run("SetRemove localSet, \"A\"\nSetRemove localSet, \"non_existent\"");
    $localSetAfter = $runner78->getLocalVar('localSet');
    assertTest(is_array($localSetAfter) && count($localSetAfter) === 2, "SetRemove removed 'a' (case-insensitive) and ignored 'non_existent'");
    assertTest(!isset($localSetAfter['a']), "Key 'a' is no longer in localSet");
    assertTest(isset($localSetAfter['b']) && isset($localSetAfter['c']), "Keys 'b' and 'c' remain in localSet");

    // 3. SetRemove on 1-based array (NewArray) preserves original keys (DimX Dict semantics) while positional indexing shifts
    $runner78->run("Dim localArr = NewArray(\"one, two, three\")\nSetRemove localArr, 2\nDim pos1 = localArr(1)\nDim pos2 = localArr(2)\nDim key2 = SetKey(localArr, 2)");
    $localArr = $runner78->getLocalVar('localArr');
    assertTest(is_array($localArr) && count($localArr) === 2, "SetRemove on NewArray reduces length from 3 to 2");
    assertTest($runner78->getLocalVar('pos1') === 'one' && $runner78->getLocalVar('pos2') === 'three', "SetRemove on NewArray: positional localArr(1)='one', localArr(2)='three'");
    assertTest($runner78->getLocalVar('key2') === '3' && array_keys($localArr) === [1, 3], "SetRemove on NewArray preserves original keys (SetKey(localArr, 2) === '3')");

    // 3b. SetBuildIndex-style selection sort preserves all elements (regression for SetSortedByName dropping items)
    $runner78->run(<<<'SB'
Dim names = NewArray("spada, chiave lucida, acqua, zaino")
Dim copyArr = Copy(names)
Dim sortedKeys = NewSet()
Dim i
For i = 1 To SetLen(names)
    Dim mink = SetKey(copyArr, 1)
    Dim minv = copyArr(1)
    Dim j
    For j = 2 To SetLen(copyArr)
        If LCase(copyArr(j)) < LCase(minv)
            mink = SetKey(copyArr, j)
            minv = copyArr(j)
        End_If
    Next
    sortedKeys(i) = mink
    SetRemove copyArr, mink
Next
SB
    );
    $sortedKeys78 = $runner78->getLocalVar('sortedKeys');
    assertTest(
        is_array($sortedKeys78) && array_values($sortedKeys78) === ['3', '2', '1', '4'],
        "Selection sort using SetKey + SetRemove produces exact original key order ['3','2','1','4']"
    );

    // 4. SetAdd and SetRemove on World global set
    $runner78->run("SetAdd global_scores, \"charlie\", 30\nSetRemove global_scores, \"alice\"");
    $gScores = $sec78World->sets['global_scores'];
    assertTest(is_array($gScores) && count($gScores) === 2, "World set global_scores has 2 elements after SetAdd + SetRemove");
    assertTest(!isset($gScores['alice']) && (int)($gScores['bob'] ?? 0) === 20 && (int)($gScores['charlie'] ?? 0) === 30, "World set global_scores has bob=>20, charlie=>30");

    // 5. SetAdd and SetRemove on object property (r_lab.bag)
    $rLab->setProperty('bag', ['potion' => 1, 'scroll' => 2]);
    $runner78->run("SetAdd r_lab.bag, \"elixir\", 5\nSetRemove r_lab.bag, \"potion\"");
    $labBag = $rLab->getProperty('bag');
    assertTest(is_array($labBag) && count($labBag) === 2, "Object property r_lab.bag has 2 elements after SetAdd + SetRemove");
    assertTest(!isset($labBag['potion']) && (int)($labBag['scroll'] ?? 0) === 2 && (int)($labBag['elixir'] ?? 0) === 5, "Object property r_lab.bag updated properly");

    // 6. Parenthesized syntax SetAdd(...) and SetRemove(...)
    $runner78->run("SetAdd(localSet, \"d\", 40)\nSetRemove(localSet, \"c\")");
    $localSetParen = $runner78->getLocalVar('localSet');
    assertTest(isset($localSetParen['d']) && (int)$localSetParen['d'] === 40 && !isset($localSetParen['c']), "Parenthesized SetAdd(...) and SetRemove(...) work properly");

    // 7. Integration test: Load test_set_array_functions.dxw with GameEngine
    $sec78WorldId = 'test_w_sec78_' . uniqid();
    $sec78DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_set_array_functions.dxw';
    $engine78 = new \Dimx\GameEngine($pm, $sec78WorldId, $sec78DxwPath);
    $w78 = $engine78->loadOrSeedWorld();

    assertTest((int)$w78->getProperty('res_setadd_len') === 3, "DXW SetAdd: res_setadd_len === 3");
    assertTest((int)$w78->getProperty('res_setadd_blue') === 3, "DXW SetAdd: res_setadd_blue === 3");
    assertTest((int)$w78->getProperty('res_setadd_green') === 22, "DXW SetAdd: res_setadd_green === 22");
    assertTest((int)$w78->getProperty('res_setremove_len') === 2, "DXW SetRemove: res_setremove_len === 2");
    assertTest((bool)$w78->getProperty('res_setremove_has_red') === false, "DXW SetRemove: res_setremove_has_red === false");
    assertTest((int)$w78->getProperty('res_arrremove_len') === 2, "DXW SetRemove on Array: res_arrremove_len === 2");
    assertTest($w78->getProperty('res_arrremove_1') === 'first', "DXW SetRemove on Array: res_arrremove_1 === 'first'");
    assertTest($w78->getProperty('res_arrremove_2') === 'third', "DXW SetRemove on Array: res_arrremove_2 === 'third'");

    @$pm->resetWorld($sec78WorldId);
}

if (shouldRun(79)) {
    echo "\n--- Section 79: Testing SmallBasic AttachEvent Instruction & test_attachevent.dxw ---\n";

    // 1. Unit tests via ActionsRunner
    $sec79World = new \Dimx\World('sec79_world');
    $rCrypt = new \Dimx\Room($sec79World, 'Crypt', 'r_crypt', 'Dark crypt');
    $rSun   = new \Dimx\Room($sec79World, 'Sunlight', 'r_sun', 'Bright sunlight');
    $sec79World->addRoom($rCrypt);
    $sec79World->addRoom($rSun);

    $npc = new \Dimx\Character($sec79World, 'Count', 'c_count');
    $npc->move($rCrypt);
    $npc->setProperty('burns', 0);
    $sec79World->addCharacter($npc);

    $player = new \Dimx\Player($sec79World, 'VanHelsing', 'p_vanhelsing');
    $player->move($rCrypt);
    $player->setProperty('burns', 0);
    $sec79World->addPlayer($player);

    // Register a WORLD event and an object-specific event
    $evVampire = new \Dimx\Event('onEnter_Vampire', 'EVENT');
    $evVampire->actions = "\$OWNER.burns = \$OWNER.burns + 1\n";
    $sec79World->registerEvent($evVampire);

    $evSpecific = new \Dimx\Event('c_count.onCustom', 'EVENT');
    $evSpecific->actions = "\$OWNER.burns = 99\n";
    $sec79World->registerEvent($evSpecific);

    $runner79 = new \Dimx\ActionsRunner($sec79World, $rCrypt, $player, null);

    // 1a. AttachEvent on NPC
    $runner79->run('AttachEvent c_count, "onEnter", "onEnter_Vampire"');
    $attachedEv = $sec79World->getEvent('c_count.onEnter');
    assertTest($attachedEv instanceof \Dimx\Event, "AttachEvent creates 'c_count.onEnter' in world events");
    assertTest($attachedEv?->attachedEventsId === 'onEnter_Vampire', "Attached Event records attachedEventsId = 'onEnter_Vampire'");
    assertTest(($npc->attachedEvents['onEnter'] ?? '') === 'onEnter_Vampire', "AdvObject::attachedEvents tracks 'onEnter' => 'onEnter_Vampire'");

    // Trigger onEnter via Move
    $runner79->run('Move c_count, r_sun');
    assertTest((int)$npc->getProperty('burns') === 1, "Moving c_count to r_sun triggers attached onEnter_Vampire (burns === 1)");

    // 1b. Cancel / detach event via empty string ""
    $runner79->run('AttachEvent c_count, "onEnter", ""');
    assertTest($sec79World->getEvent('c_count.onEnter') === null, "AttachEvent with '' removes 'c_count.onEnter' from world events");
    assertTest(!isset($npc->attachedEvents['onEnter']), "AttachEvent with '' removes 'onEnter' from AdvObject::attachedEvents");

    $runner79->run('Move c_count, r_crypt');
    $runner79->run('Move c_count, r_sun');
    assertTest((int)$npc->getProperty('burns') === 1, "Moving c_count after detaching onEnter does not increment burns (still 1)");

    // 1c. Attach WORLD event to a Player -> allowed
    $runner79->run('AttachEvent p_vanhelsing, "onEnter", "onEnter_Vampire"');
    assertTest($sec79World->getEvent('p_vanhelsing.onEnter') instanceof \Dimx\Event, "Attaching a WORLD event to a Player succeeds");
    $runner79->run('Move p_vanhelsing, r_sun');
    assertTest((int)$player->getProperty('burns') === 1, "Moving Player triggers attached WORLD event (burns === 1)");

    // 1d. Attempting to attach an object-specific event (c_count.onCustom) to a Player -> logs error and does not attach
    $runner79->run('AttachEvent p_vanhelsing, "onLook", "c_count.onCustom"');
    assertTest($sec79World->getEvent('p_vanhelsing.onLook') === null, "Attaching object-specific event 'c_count.onCustom' to Player is rejected");

    // 1e. Attempting to attach to $WORLD -> rejected (must be AdvObject)
    $runner79->run('AttachEvent $WORLD, "onTick", "onEnter_Vampire"');
    assertTest($sec79World->getEvent('$WORLD.onTick') === null && $sec79World->getEvent('sec79_world.onTick') === null, 'Attaching event to $WORLD is rejected');

    // 2. Integration test: Load test_attachevent.dxw with GameEngine
    $sec79WorldId = 'test_w_sec79_' . uniqid();
    $sec79DxwPath = dirname(__DIR__) . '/docs/dxw-examples/test_attachevent.dxw';
    $engine79 = new \Dimx\GameEngine($pm, $sec79WorldId, $sec79DxwPath);
    $w79 = $engine79->loadOrSeedWorld();

    assertTest($w79 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_attachevent.dxw");
    assertTest((bool)$w79->getProperty('res_pre_exist') === false, "DXW pre-AttachEvent: ExistScript('villager.onEnter') is false");
    assertTest((bool)$w79->getProperty('res_attached_exist') === true, "DXW post-AttachEvent: ExistScript('villager.onEnter') is true");
    assertTest((int)$w79->getProperty('res_hits_after_attach') === 1, "DXW attached onEnter fired when villager moved to room_sunlit (vampire_hits === 1)");
    assertTest($w79->getProperty('last_vampire_owner') === 'villager', 'DXW attached onEnter had $OWNER.id === villager');
    assertTest((bool)$w79->getProperty('res_detached_exist') === false, "DXW post-detach: ExistScript('villager.onEnter') is false");
    assertTest((int)$w79->getProperty('res_hits_after_detach') === 1, "DXW detached onEnter did not fire on subsequent move (vampire_hits === 1)");
    assertTest((int)$w79->getProperty('res_amulet_cursed') === 1, "DXW attached whenPicked fired when amulet moved to villager (cursed_count === 1)");

    @$pm->resetWorld($sec79WorldId);
}

// Section 80: Testing SmallBasic NOT(), IsItem(), and Urlencode() Functions & test_not_isitem_urlencode.dxw
if (shouldRun(80, ['not', 'isitem', 'urlencode', 'test_not_isitem_urlencode.dxw'])) {
    $executedSections[] = 80;
    echo "\n--- Section 80: Testing SmallBasic NOT(), IsItem(), and Urlencode() Functions & test_not_isitem_urlencode.dxw ---\n";

    // 1. Direct unit tests via ActionsRunner
    $sec80World = new \Dimx\World('sec80_world');
    $rVault = new \Dimx\Room($sec80World, 'Vault', 'r_vault', 'Heavy vault');
    $sec80World->addRoom($rVault);

    $sword = new \Dimx\Item($sec80World, 'Sword', 'i_sword', 'Sharp steel sword');
    $sword->move($rVault);
    $sec80World->addItem($sword);

    $guard = new \Dimx\Character($sec80World, 'Guard', 'c_guard');
    $guard->move($rVault);
    $sec80World->addCharacter($guard);

    $runner80 = new \Dimx\ActionsRunner($sec80World);

    // Test NOT( expr )
    $runner80->run('Dim t_not_0 = NOT(0)');
    assertTest((int)$runner80->getLocalVar('t_not_0') === 1, "NOT(0) returns 1");
    $runner80->run('Dim t_not_1 = NOT(1)');
    assertTest((int)$runner80->getLocalVar('t_not_1') === 0, "NOT(1) returns 0");
    $runner80->run('Dim t_not_42 = NOT(42)');
    assertTest((int)$runner80->getLocalVar('t_not_42') === 0, "NOT(42) returns 0");
    $runner80->run('Dim t_not_false = NOT(False)');
    assertTest((int)$runner80->getLocalVar('t_not_false') === 1, "NOT(False) returns 1");
    $runner80->run('Dim t_not_true = NOT(True)');
    assertTest((int)$runner80->getLocalVar('t_not_true') === 0, "NOT(True) returns 0");
    $runner80->run('Dim t_not_empty = NOT("")');
    assertTest((int)$runner80->getLocalVar('t_not_empty') === 1, 'NOT("") returns 1');
    $runner80->run('Dim t_not_hello = NOT("hello")');
    assertTest((int)$runner80->getLocalVar('t_not_hello') === 0, 'NOT("hello") returns 0');
    $runner80->run('Dim t_not_eq_t = NOT(5 = 5)');
    assertTest((int)$runner80->getLocalVar('t_not_eq_t') === 0, "NOT(5 = 5) returns 0");
    $runner80->run('Dim t_not_eq_f = NOT(5 = 10)');
    assertTest((int)$runner80->getLocalVar('t_not_eq_f') === 1, "NOT(5 = 10) returns 1");
    $runner80->run('Dim t_not_nested = NOT(NOT(0))');
    assertTest((int)$runner80->getLocalVar('t_not_nested') === 0, "NOT(NOT(0)) returns 0");
    $runner80->run('Dim t_not_obj = NOT(i_sword)');
    assertTest((int)$runner80->getLocalVar('t_not_obj') === 0, "NOT(existing_object) returns 0");
    $runner80->run('Dim t_not_missing_prop = NOT(r_vault.missing_prop)');
    assertTest((int)$runner80->getLocalVar('t_not_missing_prop') === 1, "NOT(missing_prop) returns 1");
    $runner80->run('Dim t_not_missing_exists = NOT(Exists("phantom_obj"))');
    assertTest((int)$runner80->getLocalVar('t_not_missing_exists') === 1, "NOT(Exists('phantom_obj')) returns 1");

    // Test Exists( objRef ) before and after Kill (e.g. activeBomb holding a killed Item reference)
    $bombItem80 = new \Dimx\Item($sec80World, 'bomba', 'i_bomb80');
    $sec80World->addItem($bombItem80);
    $rVault->addObject($bombItem80);
    $sec80World->setProperty('activeBomb', $bombItem80);
    $runner80->run('Dim t_exists_bomb_before = Exists(activeBomb)');
    assertTest((int)$runner80->getLocalVar('t_exists_bomb_before') === 1, "Exists(activeBomb) returns 1 while bomb is in world");
    $runner80->run('Kill activeBomb');
    assertTest($bombItem80->world === null, "Kill clears killed item's world reference (matching DimX removeObject)");
    $runner80->run('Dim t_exists_bomb_after = Exists(activeBomb)');
    assertTest((int)$runner80->getLocalVar('t_exists_bomb_after') === 0, "Exists(activeBomb) returns 0 after Kill even when variable still holds dead Item reference");
    $runner80->run('Dim t_exists_world = Exists($WORLD)');
    assertTest((int)$runner80->getLocalVar('t_exists_world') === 1, 'Exists($WORLD) returns 1');

    // Test IsItem( object )
    $runner80->run('Dim t_isitem_sword = IsItem(i_sword)');
    assertTest((int)$runner80->getLocalVar('t_isitem_sword') === 1, "IsItem(i_sword) returns 1");
    $runner80->run('Dim t_isitem_sword_str = IsItem("i_sword")');
    assertTest((int)$runner80->getLocalVar('t_isitem_sword_str') === 1, 'IsItem("i_sword") returns 1');
    $runner80->run('Dim t_isitem_guard = IsItem(c_guard)');
    assertTest((int)$runner80->getLocalVar('t_isitem_guard') === 0, "IsItem(character) returns 0");
    $runner80->run('Dim t_isitem_vault = IsItem(r_vault)');
    assertTest((int)$runner80->getLocalVar('t_isitem_vault') === 0, "IsItem(room) returns 0");
    $runner80->run('Dim t_isitem_missing = IsItem("phantom_item")');
    assertTest((int)$runner80->getLocalVar('t_isitem_missing') === 0, "IsItem(missing) returns 0");
    $runner80->run('Dim t_isitem_empty = IsItem("")');
    assertTest((int)$runner80->getLocalVar('t_isitem_empty') === 0, 'IsItem("") returns 0');

    // Test Urlencode( string )
    $runner80->run('Dim t_url_spaces = Urlencode("hello world")');
    assertTest($runner80->getLocalVar('t_url_spaces') === 'hello+world', 'Urlencode("hello world") returns "hello+world"');
    $runner80->run('Dim t_url_query = Urlencode("name=Arthur&score=100")');
    assertTest($runner80->getLocalVar('t_url_query') === 'name%3DArthur%26score%3D100', 'Urlencode query string escapes special characters');
    $runner80->run('Dim t_url_empty = Urlencode("")');
    assertTest($runner80->getLocalVar('t_url_empty') === '', 'Urlencode("") returns empty string');
    $runner80->run('Dim t_url_safe = Urlencode("pure_123.txt")');
    assertTest($runner80->getLocalVar('t_url_safe') === 'pure_123.txt', 'Urlencode clean string returns unmodified');

    // 2. Integration test via test_not_isitem_urlencode.dxw
    $dxwPath = __DIR__ . '/../docs/dxw-examples/test_not_isitem_urlencode.dxw';
    $sec80WorldId = 'test_w_sec80_' . uniqid();
    $engine80 = new \Dimx\GameEngine($pm, $sec80WorldId, $dxwPath);
    $w80 = $engine80->loadOrSeedWorld();
    assertTest($w80 instanceof \Dimx\World, "loadOrSeedWorld seeded world from test_not_isitem_urlencode.dxw");

    // Verify NOT results from DXW onStart
    assertTest((int)$w80->getProperty('res_not_zero') === 1, "DXW NOT(0) === 1");
    assertTest((int)$w80->getProperty('res_not_one') === 0, "DXW NOT(1) === 0");
    assertTest((int)$w80->getProperty('res_not_false') === 1, "DXW NOT(False) === 1");
    assertTest((int)$w80->getProperty('res_not_true') === 0, "DXW NOT(True) === 0");
    assertTest((int)$w80->getProperty('res_not_str_empty') === 1, 'DXW NOT("") === 1');
    assertTest((int)$w80->getProperty('res_not_str_text') === 0, 'DXW NOT("hello") === 0');
    assertTest((int)$w80->getProperty('res_not_eq_true') === 0, "DXW NOT(5 = 5) === 0");
    assertTest((int)$w80->getProperty('res_not_eq_false') === 1, "DXW NOT(5 = 10) === 1");
    assertTest((int)$w80->getProperty('res_not_nested') === 0, "DXW NOT(NOT(0)) === 0");
    assertTest((int)$w80->getProperty('res_not_existing_obj') === 0, "DXW NOT(silver_dagger) === 0");
    assertTest((int)$w80->getProperty('res_not_missing_prop') === 1, "DXW NOT(room_armory.phantom_prop) === 1");
    assertTest((int)$w80->getProperty('res_not_missing_exists') === 1, "DXW NOT(Exists('phantom_item')) === 1");

    // Verify IsItem results from DXW onStart
    assertTest((int)$w80->getProperty('res_isitem_dagger') === 1, "DXW IsItem(silver_dagger) === 1");
    assertTest((int)$w80->getProperty('res_isitem_dagger_id') === 1, 'DXW IsItem("silver_dagger") === 1');
    assertTest((int)$w80->getProperty('res_isitem_guard') === 0, "DXW IsItem(guard) === 0");
    assertTest((int)$w80->getProperty('res_isitem_room') === 0, "DXW IsItem(room_armory) === 0");
    assertTest((int)$w80->getProperty('res_isitem_missing') === 0, 'DXW IsItem("phantom_item") === 0');
    assertTest((int)$w80->getProperty('res_isitem_empty') === 0, 'DXW IsItem("") === 0');

    // Verify Urlencode results from DXW onStart
    assertTest($w80->getProperty('res_urlencode_spaces') === 'hello+world+%26+friends', 'DXW Urlencode("hello world & friends")');
    assertTest($w80->getProperty('res_urlencode_query') === 'name%3DArthur%26score%3D100', 'DXW Urlencode("name=Arthur&score=100")');
    assertTest($w80->getProperty('res_urlencode_empty') === '', 'DXW Urlencode("") === ""');
    assertTest($w80->getProperty('res_urlencode_safe') === 'clean_text-123.jpg', 'DXW Urlencode safe filename');

    @$pm->resetWorld($sec80WorldId);
}

// -----------------------------------------------------------------------------
// 81. DxwLoader Include Directive (.dxl DimensioneX Libraries & Parallel Line Counting)
// -----------------------------------------------------------------------------
if (shouldRun(81, ['include', 'dxl', 'library', 'it_underworld', 'it_uwpanels', 'it_commons', 'initchoice', 'initial', 'dxwloader'])) {
    $executedSections[] = 81;
    echo "\n--- Section 81: Testing DxwLoader Include Directive (.dxl DimensioneX Libraries, Parallel Line Counting, Panels & it_underworld.dxw) ---\n";

    $tmpDir = sys_get_temp_dir() . '/dimx_test_inc_' . uniqid();
    @mkdir($tmpDir, 0777, true);

    $dxlPanels = <<<DXL
' Panel definitions library
PANEL initial
	BUTTON logout
	BUTTON help

PANEL initchoice
	LABEL "<B>Choose class</B><BR>"
	BUTTON warrior, Warrior, "Be a Warrior", onChooseWarrior
		IMAGE 32x32 icoWarrior.gif
	CR
	BUTTON logout
	BUTTON help
DXL;

    $dxlScripts = <<<DXL
' Script library (line 1)
' Line 2
EVENT Living
	Dim x = 10
	Return x
End_EVENT

Sub helperSub(a)
	\$WORLD.helperVal = a + 5
End_Sub
DXL;

    $mainDxw = <<<DXW
WORLD
	NAME TestIncludeWorld
	VERSION 1.0

GUI
	SCENE SIZE 400x230
	Include "test_panels.dxl"
	PANEL custom_main
		BUTTON look
END_GUI

ROOMS
	ROOM r1 DEFAULT
		NAME Start Room
		PANEL initial
END_ROOMS

SCRIPTS
	Include "test_scripts.dxl"

	EVENT onStart
		Call helperSub(37)
	End_EVENT
END_SCRIPTS
END_WORLD
DXW;

    file_put_contents($tmpDir . '/test_panels.dxl', $dxlPanels);
    file_put_contents($tmpDir . '/test_scripts.dxl', $dxlScripts);
    file_put_contents($tmpDir . '/main_test.dxw', $mainDxw);

    $loader81 = new \Dimx\DxwLoader('http://localhost', 'local');
    $w81 = $loader81->load($tmpDir . '/main_test.dxw');

    assertTest($w81 instanceof \Dimx\World, "Loaded main_test.dxw with Include directives");
    assertTest($w81->getPanel('initial') !== null, "PANEL initial from included test_panels.dxl is present in world memory");
    assertTest($w81->getPanel('initchoice') !== null, "PANEL initchoice from included test_panels.dxl is present in world memory");
    assertTest($w81->getPanel('custom_main') !== null, "PANEL custom_main defined after Include in main_test.dxw is present");

    $initPanel = $w81->getPanel('initial');
    assertTest($initPanel->getButton('logout') !== null && $initPanel->getButton('help') !== null, "PANEL initial has logout and help buttons");

    $choicePanel = $w81->getPanel('initchoice');
    $warriorBtn = $choicePanel->getButton('warrior');
    assertTest($warriorBtn !== null && $warriorBtn->image !== null && $warriorBtn->image->width === 32, "PANEL initchoice warrior button parsed with 32x32 IMAGE");

    // Check parallel line counting for included scripts vs main file scripts
    $evLiving = $w81->getEvent('Living');
    assertTest($evLiving !== null, "EVENT Living from test_scripts.dxl is registered");
    assertTest($evLiving->fileShort === 'test_scripts.dxl', "EVENT Living fileShort is 'test_scripts.dxl' (got '{$evLiving->fileShort}')");
    assertTest($evLiving->actionsStartLine === 4, "EVENT Living actionsStartLine is 4 in test_scripts.dxl (got {$evLiving->actionsStartLine})");

    $subHelper = $w81->getEvent('helperSub');
    assertTest($subHelper !== null && $subHelper->fileShort === 'test_scripts.dxl' && $subHelper->actionsStartLine === 9, "Sub helperSub has parallel line count 9 in test_scripts.dxl");

    // Main file line count resumed properly after Include
    $evOnStart = $w81->getEvent('onStart');
    assertTest($evOnStart !== null, "EVENT onStart from main_test.dxw is registered");
    assertTest($evOnStart->fileShort === 'main_test.dxw', "EVENT onStart fileShort is 'main_test.dxw' (got '{$evOnStart->fileShort}')");
    assertTest($evOnStart->actionsStartLine === 22, "EVENT onStart actionsStartLine is 22 in main_test.dxw (got {$evOnStart->actionsStartLine})");

    // Execute onStart which calls helperSub from included dxl
    $w81->fireEvent('onStart', $w81, null, null);
    assertTest((int)$w81->getProperty('helperVal') === 42, "Calling helperSub from included .dxl sets helperVal = 42");

    // Check snapshot HTML contains PANEL initial and PANEL initchoice
    $snapHtml = $w81->htmlAdminSnapshot();
    assertTest(str_contains($snapHtml, 'initial: go, look, logout, help'), "Admin snapshot lists PANEL initial");
    assertTest(str_contains($snapHtml, 'initchoice:'), "Admin snapshot lists PANEL initchoice");

    // If it_underworld.dxw exists in ../../worlds/it_underworld.dxw, verify it directly
    $uwPath = dirname(__DIR__, 2) . '/worlds/it_underworld.dxw';
    if (file_exists($uwPath)) {
        $uwWorld = $loader81->load($uwPath);
        assertTest($uwWorld->getPanel('initial') !== null, "it_underworld.dxw: PANEL initial from it_uwpanels.dxl is loaded");
        assertTest($uwWorld->getPanel('initchoice') !== null, "it_underworld.dxw: PANEL initchoice from it_uwpanels.dxl is loaded");
        $uwLiving = $uwWorld->getEvent('Living');
        assertTest($uwLiving !== null && $uwLiving->fileShort === 'it_commons.dxl' && $uwLiving->actionsStartLine === 16, "it_underworld.dxw: EVENT Living has parallel line count it_commons.dxl(16)");
        $uwStart = $uwWorld->getEvent('onStart');
        assertTest($uwStart !== null && $uwStart->fileShort === 'it_underworld.dxw' && $uwStart->actionsStartLine > 1070, "it_underworld.dxw: EVENT onStart resumes main line count in it_underworld.dxw ({$uwStart->actionsStartLine})");
        assertTest(isset($uwWorld->sets['setCovered']['Start']) && $uwWorld->sets['setCovered']['Start'] instanceof \Dimx\Room, "it_underworld.dxw: SET setCovered keys by room ID ('Start') and maps to Room instance");

        // Verify LABEL "@privacytext()" in PANEL pprivacy and DESCRIPTION @privacy() in ROOM pre1a
        $pprivacy = $uwWorld->getPanel('pprivacy');
        assertTest($pprivacy instanceof \Dimx\Panel, "it_underworld.dxw: PANEL pprivacy is loaded");
        $pprivacyHtml = $pprivacy->toHtml(null, $uwWorld, $uwWorld);
        assertTest(str_contains($pprivacyHtml, 'Informativa sulla privacy') && !str_contains($pprivacyHtml, '@privacytext()'), "it_underworld.dxw: LABEL \"@privacytext()\" evaluates @privacytext() at runtime");
        $roomPre1a = $uwWorld->getRoom('pre1a');
        assertTest($roomPre1a instanceof \Dimx\Room, "it_underworld.dxw: ROOM pre1a is loaded");
        $pre1aDesc = $roomPre1a->evalDescription();
        assertTest(str_contains($pre1aDesc, 'Informativa') && !str_contains($pre1aDesc, '@privacy()'), "it_underworld.dxw: ROOM pre1a DESCRIPTION @privacy() evaluates privacy() at runtime");

        // Verify ROOM PANEL binding and automatic panel switching + refresh!ctrls when moving between rooms
        $roomPre1 = $uwWorld->getRoom('pre1');
        $roomPre2 = $uwWorld->getRoom('pre2');
        $roomStart = $uwWorld->getRoom('start');
        assertTest($roomPre1?->getPanel()?->id === 'initial', "it_underworld.dxw: ROOM pre1 has panel 'initial'");
        assertTest($roomPre2?->getPanel()?->id === 'initchoice', "it_underworld.dxw: ROOM pre2 has panel 'initchoice'");
        assertTest($roomStart?->getPanel() === null, "it_underworld.dxw: ROOM start has default (null) panel");

        $panelTester = new \Dimx\Player($uwWorld, 'PanelTester', 'p_panel_tester');
        $panelTester->move($roomPre1);
        assertTest($panelTester->getPanel()?->id === 'initial', "Entering pre1 switches effective panel to 'initial'");
        assertTest($panelTester->prevPanelId === '_+_initial', "Entering pre1 sets prevPanelId to '_+_initial'");
        $cmdsPre1 = $panelTester->drainCommands();
        assertTest(str_contains($cmdsPre1, 'refresh!ctrls'), "Entering pre1 queues refresh!ctrls command");

        // Moving to pre1a (same panel 'initial') should NOT queue refresh!ctrls
        $panelTester->move($roomPre1a);
        $cmdsPre1a = $panelTester->drainCommands();
        assertTest(!str_contains($cmdsPre1a, 'refresh!ctrls'), "Moving from pre1 to pre1a (same panel 'initial') does NOT queue refresh!ctrls");

        // Moving to pre2 (panel 'initchoice') should switch panel and queue refresh!ctrls
        $panelTester->move($roomPre2);
        assertTest($panelTester->getPanel()?->id === 'initchoice', "Entering pre2 switches effective panel to 'initchoice'");
        assertTest($panelTester->prevPanelId === '_+_initchoice', "Entering pre2 updates prevPanelId to '_+_initchoice'");
        $cmdsPre2 = $panelTester->drainCommands();
        assertTest(str_contains($cmdsPre2, 'refresh!ctrls'), "Entering pre2 queues refresh!ctrls command");

        // Moving to start (no room panel) should fall back to 'default' and queue refresh!ctrls
        $panelTester->move($roomStart);
        assertTest($panelTester->getPanel()?->id === 'default', "Entering start falls back to 'default' panel");
        assertTest($panelTester->prevPanelId === '_+_', "Entering start updates prevPanelId to '_+_'");
        $cmdsStart = $panelTester->drainCommands();
        assertTest(str_contains($cmdsStart, 'refresh!ctrls'), "Entering start queues refresh!ctrls command");

        // Verify PANEL button IMAGE resolves to imagesFolder and ICON resolves to skinFolder
        $uwSkin = $uwWorld->defaultSkin ?? new \Dimx\Skin('bloody', 'Bloody');
        $uwSkin->skinFolder = '/dimx/skins/bloody/';
        $initChoiceHtml = $uwWorld->getPanel('initchoice')->toHtml($uwSkin, $uwWorld, $panelTester, $panelTester);
        assertTest(str_contains($initChoiceHtml, 'icoWarrior.gif') && str_contains($initChoiceHtml, 'uwpics/icoWarrior.gif'), "PANEL initchoice warrior IMAGE renders with imagesFolder path (uwpics/icoWarrior.gif)");
        assertTest(str_contains($initChoiceHtml, 'width="32" height="32"'), "PANEL initchoice warrior IMAGE renders 32x32 dimensions");
        $pextractHtml = $uwWorld->getPanel('pextract')->toHtml($uwSkin, $uwWorld, $panelTester, $panelTester);
        assertTest(str_contains($pextractHtml, '/dimx/skins/bloody/pangather.gif') && !str_contains($pextractHtml, 'uwpics/pangather.gif'), "PANEL pextract gather ICON renders with skinFolder path (/dimx/skins/bloody/pangather.gif)");

        // Verify Skin STYLESHEET resolution and UIhtml <head> <link rel="stylesheet" ...> output
        $cssSkin = new \Dimx\Skin('bloody', 'Bloody', '/dimx/skins/bloody/');
        $cssSkin->rawStylesheet = 'stylesheet.css';
        $cssSkin->buttonStyle = '{background: #ffeeee $SKINICON no-repeat; text-align: left; padding-left: 17px; color: black;}';
        $cssSkin->setSkinFolder('/dimx/skins/bloody/');
        assertTest($cssSkin->stylesheet === '/dimx/skins/bloody/stylesheet.css', "Skin resolves relative STYLESHEET against skinFolder");
        $panelTester->skin = $cssSkin;
        ob_start();
        (new \Dimx\UIhtml($panelTester))->render([
            'world'     => $uwWorld,
            'player'    => $panelTester,
            'room'      => $roomPre1,
            'messages'  => [],
            'lockError' => false,
        ]);
        $renderedSkinHtml = ob_get_clean();
        assertTest(
            str_contains($renderedSkinHtml, '<link rel="stylesheet" type="text/css" href="/dimx/skins/bloody/stylesheet.css" />'),
            "UIhtml <head> includes <link rel=\"stylesheet\" type=\"text/css\" href=\"/dimx/skins/bloody/stylesheet.css\" />"
        );

        // Verify onChooseArtisan sets $AGENT.image via NewImage(...) and copies it to template.image = $AGENT.image
        $cssSkin->picPlayer = new \Dimx\Image('/dimx/skins/bloody/uomo.gif', 64, 100);
        $panelTester->setSkin($cssSkin);
        $uwWorld->fireEvent('onChooseArtisan', $uwWorld, $panelTester, '');
        assertTest(
            str_contains($panelTester->images['N']?->src ?? '', 'paesant.gif')
            && $panelTester->images['N']?->width === 60
            && $panelTester->images['N']?->height === 94,
            "it_underworld.dxw: onChooseArtisan updates \$AGENT.image via NewImage(\"paesant.gif\",60,94)"
        );
        $tplObj = $uwWorld->getObjectExt('template');
        assertTest(
            str_contains($tplObj?->images['N']?->src ?? '', 'paesant.gif'),
            "it_underworld.dxw: updTemplate copies \$AGENT.image to template.image"
        );
        // Re-applying skin must not overwrite the player's customized image
        $panelTester->setSkin($cssSkin);
        assertTest(
            str_contains($panelTester->images['N']?->src ?? '', 'paesant.gif'),
            "Player::setSkin preserves custom \$AGENT.image instead of reverting to skin picPlayer"
        );

        // Verify pre2.onLoose fires after onExit with $TARGET = link ('p1')
        $loosePlayer = new \Dimx\Player($uwWorld, 'LooseTester', 'p_loose_tester');
        $loosePlayer->setProperty('type', 0);
        $loosePlayer->move($roomPre2);
        $goBlocked = $loosePlayer->go('p1');
        assertTest(
            $goBlocked === false && $loosePlayer->container?->id === 'pre2',
            "it_underworld.dxw: pre2.onLoose blocks go('p1') when \$AGENT.type = 0"
        );
        $loosePlayer->setProperty('type', 4);
        $loosePlayer->setProperty('Classe', 'Artigiano');
        $loosePlayer->drainConsole();
        $goAllowed = $loosePlayer->go('p1');
        $looseConsole = implode("\n", $loosePlayer->drainConsole());
        assertTest(
            $goAllowed === true && $loosePlayer->container?->id === 'start' && str_contains($looseConsole, 'Artigiano'),
            "it_underworld.dxw: pre2.onLoose allows go('p1') after class choice and moves player to start"
        );

        // Verify NewItem with icon=scroll.gif resolves imagesFolder at UI render time and does not duplicate image in properties
        $invRunner = new \Dimx\ActionsRunner($uwWorld, $uwWorld, $loosePlayer, '');
        $scrollId = $invRunner->run('return NewItem($AGENT,"indizi importanti","<h2>Informazioni</h2>",NewImage("pergamena.gif",100,100),"type=scroll.hints,pickable,showmode=2,icon=scroll.gif,vanishing")');
        $scrollItem = is_string($scrollId) ? $uwWorld->getItem($scrollId) : null;
        assertTest(
            $scrollItem !== null && !array_key_exists('image', $scrollItem->getProperties()),
            "NewItem does not store duplicate 'image' entry in properties"
        );
        assertTest(
            $scrollItem !== null && str_contains($scrollItem->getResolvedIcon(), 'uwpics/scroll.gif'),
            "NewItem icon=scroll.gif resolves with world imagesFolder via getResolvedIcon()"
        );
        $loosePlayer->skin = $cssSkin;
        ob_start();
        (new \Dimx\UIhtml($loosePlayer))->render([
            'world'     => $uwWorld,
            'player'    => $loosePlayer,
            'room'      => $roomStart,
            'messages'  => [],
            'lockError' => false,
        ]);
        $invHtml = ob_get_clean();
        assertTest(
            str_contains($invHtml, 'uwpics/scroll.gif') && !str_contains($invHtml, 'src="scroll.gif"'),
            "UIhtml inventory renders dynamic NewItem icon with imagesFolder prefix (uwpics/scroll.gif)"
        );

        // Verify gameInfo('imagesfolder') returns world->imagesFolder so htmlIcon() includes imagesFolder in src
        $uwWorld->fireEvent('onStart', $uwWorld, null, '');
        $htmlIconOut = (string)$invRunner->evalValue('htmlIcon("scroll.gif","indizi")');
        assertTest(
            str_contains($htmlIconOut, 'uwpics/scroll.gif'),
            "it_underworld.dxw: htmlIcon(\"scroll.gif\",\"indizi\") includes world imagesFolder in img src"
        );

        // Verify every Panel includes ghost 'go' and 'look' controls and player panel + room/default panel combine in UIhtml
        $pwarrior = $uwWorld->getPanel('pwarrior');
        assertTest(
            $pwarrior !== null && str_starts_with((string)$pwarrior, 'pwarrior: go, look, _lbl'),
            "it_underworld.dxw: PANEL pwarrior snapshot includes go, look, _lbl*"
        );
        $loosePlayer->setPanel('pwarrior');
        $activePanels = $loosePlayer->getActivePanels();
        assertTest(
            count($activePanels) === 2 && $activePanels[0]->id === 'pwarrior' && $activePanels[1]->id === 'default',
            "Player with SetPanel 'pwarrior' in Start has activePanels [pwarrior, default]"
        );
        ob_start();
        (new \Dimx\UIhtml($loosePlayer))->render([
            'world'     => $uwWorld,
            'player'    => $loosePlayer,
            'room'      => $roomStart,
            'messages'  => [],
            'lockError' => false,
        ]);
        $warriorCtrlsHtml = ob_get_clean();
        assertTest(
            str_contains($warriorCtrlsHtml, 'id="panel_pwarrior"') && str_contains($warriorCtrlsHtml, 'id="panel_default"'),
            "UIhtml #ctrls renders both player panel (pwarrior) and room/default panel (default)"
        );

        // Verify button with background icon does NOT insert redundant <img> tag (no double icons)
        assertTest(
            str_contains($warriorCtrlsHtml, 'id="btn_attack"') && str_contains($warriorCtrlsHtml, 'panattack.gif'),
            "UIhtml #ctrls renders attack button with panattack.gif in background style"
        );
        assertTest(
            !str_contains($warriorCtrlsHtml, '<img src="/dimx/skins/bloody/panattack.gif" class="dimx-btn-icon"'),
            "UIhtml button does NOT render duplicate <img> tag when icon is in CSS background"
        );

        // Verify button WITHOUT background icon falls back to <img> tag
        $btnAttack = $uwWorld->getPanel('default')?->getButton('attack');
        assertTest($btnAttack !== null, "default panel has attack button control");
        $flatSkin = new \Dimx\Skin('flat', 'Flat');
        $flatSkin->skinFolder = '/dimx/skins/bloody/';
        $flatSkin->buttonStyle = '{background: #eeeeee; color: black;}'; // No $SKINICON or $ICON
        $flatBtnHtml = $btnAttack->toHtml($flatSkin, $uwWorld);
        assertTest(
            str_contains($flatBtnHtml, '<img src="/dimx/skins/bloody/panattack.gif" class="dimx-btn-icon"'),
            "UIhtml button renders <img> tag when skin buttonStyle does NOT put icon in background"
        );

        // Verify dropping a vanishing item triggers onReceiveItem (it_commons.dxl) which prints & kills it
        $loosePlayer->clientConsole = [];
        $hintsId = (string)$invRunner->evalValue('NewItem($AGENT,"indizi importanti","desc",NewImage("pergamena.gif",100,100),"type=scroll.hints,pickable,vanishing")');
        $hintsItem = $uwWorld->getItem($hintsId);
        assertTest($hintsItem instanceof \Dimx\Item && isset($loosePlayer->contents[$hintsItem->id]), "Created vanishing hints item in player inventory");
        $dropVanishOk = $loosePlayer->actDrop($hintsItem, $roomStart);
        assertTest($dropVanishOk === true, "actDrop returns true when vanishing item is killed by onReceiveItem");
        assertTest(!isset($loosePlayer->contents[$hintsItem->id]), "Vanishing item removed from player inventory after drop");
        assertTest(!isset($roomStart->contents[$hintsItem->id]), "Vanishing item not left in room after drop");
        assertTest(!isset($uwWorld->contents[$hintsItem->id]), "Vanishing item killed by room.onReceiveItem");
        assertTest(
            str_contains(implode("\n", $loosePlayer->clientConsole), 'svanisce'),
            "it_commons.dxl onReceiveItem printed 'svanisce' message to player on drop"
        );

        // Verify DROPDOWN rendering via PanelHtml("pguilds") in it_underworld.dxw
        $cssSkin->list2BgColor = '#603030';
        $cssSkin->listStyle = '{FONT-FAMILY: tahoma,Helvetica; FONT-SIZE: 12px;color:#DDDDDD}';
        $loosePlayer->skin = $cssSkin;
        $loosePlayer->setProperty('__lastcmd', '4info');
        $pguildsHtml = (string)$invRunner->evalValue('PanelHtml("pguilds")');
        assertTest(
            str_starts_with($pguildsHtml, '<form id="panel_pguilds" method="POST"')
            && str_contains($pguildsHtml, '<input type="hidden" name="view" value="scene" />')
            && str_contains($pguildsHtml, '<input type="hidden" name="arg0" value="" />')
            && str_contains($pguildsHtml, '<input type="hidden" name="arg1" value="" />')
            && str_contains($pguildsHtml, '<input type="hidden" name="cmd" value="" />')
            && str_ends_with($pguildsHtml, '</form>')
            && !str_contains($pguildsHtml, 'dimx-panel'),
            "PanelHtml(\"pguilds\") wraps controls in <form> (without dimx-panel class) with hidden view/arg0/arg1/cmd inputs"
        );
        assertTest(
            str_contains($pguildsHtml, '<select id="guildop" name="guildop"')
            && str_contains($pguildsHtml, 'background:#603030;')
            && str_contains($pguildsHtml, 'FONT-FAMILY: tahoma,Helvetica; FONT-SIZE: 12px;color:#DDDDDD'),
            "PanelHtml(\"pguilds\") renders <select id=\"guildop\"> with skin list2BgColor & listStyle"
        );
        assertTest(
            str_contains($pguildsHtml, '<option value="0new">Fonda nuova gilda</option>')
            && str_contains($pguildsHtml, '<option value="4info" selected>Info su (nome)</option>')
            && str_contains($pguildsHtml, '<option value="8del">Cancella gilda</option>')
            && str_contains($pguildsHtml, '<option value="8type">Cambia tipologia gilda</option>'),
            "PanelHtml(\"pguilds\") populates guildOps options and pre-selects \$AGENT.__lastcmd"
        );
        $pos3fund = strpos($pguildsHtml, 'value="3fund"');
        $pos4info = strpos($pguildsHtml, 'value="4info"');
        $pos8del  = strpos($pguildsHtml, 'value="8del"');
        $pos8deldele = strpos($pguildsHtml, 'value="8deldele"');
        assertTest(
            $pos3fund !== false && $pos4info !== false && $pos8del !== false && $pos8deldele !== false
            && $pos3fund < $pos4info && $pos4info < $pos8del && $pos8del < $pos8deldele,
            "PanelHtml(\"pguilds\") renders guildOps options in sorted key order (3fund < 4info < 8del < 8deldele)"
        );

        // Verify isOpenable() respects openable=0 (jukebox) & Link without open/locked attrs (w13b in B)
        $jukebox = $uwWorld->getItem('jukebox');
        $linkW13b = $uwWorld->getLink('w13b');
        assertTest($jukebox !== null && $jukebox->isOpenable() === false, "it_underworld.dxw: jukebox (openable=0) is NOT openable");
        assertTest($linkW13b !== null && $linkW13b->isOpenable() === false, "it_underworld.dxw: link w13b (no open/locked attrs) is NOT openable");

        // Verify cmd=look on jukebox displays '-- juke-box --', 'Situation', 'Credits: 5' without 'is open.' or lowercase 'contents'
        $roomBar = $uwWorld->getRoom('bar');
        assertTest($roomBar !== null, "it_underworld.dxw: bar room exists");
        $uwEngine = new \Dimx\GameEngine($pm, 'test_uw_look_' . uniqid(), $uwPath);
        $uwW = $uwEngine->loadOrSeedWorld();
        $uwPlayer = $uwEngine->ensurePlayer($uwW, 'LookTester81', new \Dimx\UIhtml());
        $uwPlayer->move($uwW->getRoom('bar'));
        $uwJb = $uwW->getItem('jukebox');
        $uwJb->setProperty('contents', 10);
        $uwJb->setProperty('Credits', 5);
        $uwPlayer->clientConsole = [];
        $uwEngine->executeCommandAction($uwW, $uwPlayer, 'look', 'jukebox', '');
        $jbConsole = implode("\n", $uwPlayer->drainConsole());
        assertTest(!str_contains($jbConsole, 'juke-box is open'), "Looking at jukebox does NOT display 'juke-box is open'");
        assertTest(str_contains($jbConsole, '-- juke-box --'), "Looking at jukebox displays '-- juke-box --'");
        assertTest(str_contains($jbConsole, '<em>' . \Dimx\I18n::t("Situation") . "</em>\nCredits: <b>5</b>"), "Looking at jukebox displays <em>Situation</em> and Credits: <b>5</b>");
        assertTest(!str_contains($jbConsole, 'contents:'), "Looking at jukebox does NOT display lowercase property 'contents'");

        // Verify cmd=look on Link w13b in room B does NOT display 'is open.'
        $uwPlayer->move($uwW->getRoom('B'));
        $uwPlayer->clientConsole = [];
        $uwEngine->executeCommandAction($uwW, $uwPlayer, 'look', 'w13b', '');
        $w13bConsole = implode("\n", $uwPlayer->drainConsole());
        assertTest(!str_contains($w13bConsole, 'is open.'), "Looking at link w13b in room B does NOT display 'is open.'");

        // Verify cmd=look on Character displays capitalized properties, omits empty-string attrs, lists Carrying after Situation, and respects __clearinfo
        $npcLook = new \Dimx\Character($uwW, 'Guardiano', 'guard_look_81', 'Un guardiano.');
        $npcLook->showmode = \Dimx\AdvObject::SHOW_ONSCREEN;
        $npcLook->setProperty('Health', 100);
        $npcLook->setProperty('EmptyAttr', '');
        $npcLook->setProperty('secret', 42);
        $npcSword = new \Dimx\Item($uwW, 'Spada di ferro', 'npc_sword_81', 'Una spada.', 'sword.gif');
        $npcShield = new \Dimx\Item($uwW, 'Scudo', 'npc_shield_81', 'Uno scudo.', 'shield.gif');
        $npcHiddenItem = new \Dimx\Item($uwW, 'Segreto', 'npc_hidden_81', 'Nascosto.');
        $npcHiddenItem->setProperty('hidden', 1);
        $uwW->addItem($npcSword);
        $uwW->addItem($npcShield);
        $uwW->addItem($npcHiddenItem);
        $npcSword->move($npcLook);
        $npcShield->move($npcLook);
        $npcHiddenItem->move($npcLook);
        $npcLook->move($uwW->getRoom('B'));
        $uwW->addCharacter($npcLook);
        $uwPlayer->clientConsole = [];
        $uwEngine->executeCommandAction($uwW, $uwPlayer, 'look', 'guard_look_81', '');
        $npcConsole = implode("\n", $uwPlayer->drainConsole());
        assertTest(str_contains($npcConsole, '-- Guardiano --'), "Looking at Character displays '-- Guardiano --'");
        assertTest(str_contains($npcConsole, '<em>' . \Dimx\I18n::t("Situation") . "</em>\nHealth: <b>100</b>"), "Looking at Character displays <em>Situation</em> and capitalized Health: <b>100</b>");
        assertTest(!str_contains($npcConsole, 'EmptyAttr'), "Looking at Character omits empty-string attribute 'EmptyAttr'");
        assertTest(!str_contains($npcConsole, 'secret:'), "Looking at Character omits lowercase property 'secret'");
        assertTest(str_contains($npcConsole, "Carrying:\n"), "Looking at Character displays 'Carrying:' header");
        assertTest(str_contains($npcConsole, 'Spada di ferro') && str_contains($npcConsole, 'sword.gif'), "Looking at Character displays carried item 1 with icon");
        assertTest(str_contains($npcConsole, 'Scudo') && str_contains($npcConsole, 'shield.gif'), "Looking at Character displays carried item 2 with icon");
        assertTest(!str_contains($npcConsole, 'Segreto'), "Looking at Character omits hidden carried item");
        $sitPos = strpos($npcConsole, '<em>' . \Dimx\I18n::t("Situation") . '</em>');
        $carPos = strpos($npcConsole, \Dimx\I18n::t("Carrying:"));
        assertTest($sitPos !== false && $carPos !== false && $carPos > $sitPos, "Carrying: appears after Situation");
        $npcLook->setProperty('__clearinfo', true);
        $uwPlayer->clientConsole = [];
        $uwEngine->executeCommandAction($uwW, $uwPlayer, 'look', 'guard_look_81', '');
        $npcClearedConsole = implode("\n", $uwPlayer->drainConsole());
        assertTest(!str_contains($npcClearedConsole, \Dimx\I18n::t("Situation")), "Looking at Character with __clearinfo=true skips Situation properties");
        assertTest(!str_contains($npcClearedConsole, 'Carrying:'), "Looking at Character with __clearinfo=true skips Carrying list");
        assertTest(!$npcLook->getProperty('__clearinfo'), "__clearinfo flag is cleared after look");

        // Verify all panel BUTTON IDs (including 'dothis' from pjukebox) are in world->getAllPanelCommands()
        $allPanelCmds = $uwW->getAllPanelCommands();
        assertTest(in_array('dothis', $allPanelCmds, true), "it_underworld.dxw: getAllPanelCommands() includes 'dothis' from pjukebox");
        assertTest(in_array('guildcmd', $allPanelCmds, true), "it_underworld.dxw: getAllPanelCommands() includes 'guildcmd' from pguilds");

        // Verify dothis command with pjukebox form input (trackselector) triggers doCommand -> doCommand_Local -> jukebox_play
        $uwPlayer->move($uwW->getRoom('bar'));
        $uwPlayer->setPanel('pwarrior');
        $uwJb->setProperty('Credits', 0);
        $uwPlayer->clientConsole = [];
        $uwEngine->executeCommandAction($uwW, $uwPlayer, 'dothis', '', '', 'scene', ['cmd' => 'dothis', 'trackselector' => '1']);
        $dothisConsole = implode("\n", $uwPlayer->drainConsole());
        assertTest(!str_contains($dothisConsole, 'not allowed in current panel'), "dothis command is NOT blocked when active panel is pwarrior");
        assertTest(!str_contains($dothisConsole, 'Unknown command'), "dothis command is recognized and dispatched to doCommand");
        assertTest(
            str_contains($dothisConsole, 'Forse dovrei inserire una monetina'),
            "dothis command fills input('trackselector') so doCommand -> doCommand_Local -> jukebox_play runs (got: {$dothisConsole})"
        );

        // Verify UIhtml JS handleCommand collects .dimx-panel form controls & sends extraParams without filling arg0
        ob_start();
        (new \Dimx\UIhtml($uwPlayer))->render([
            'world'     => $uwW,
            'player'    => $uwPlayer,
            'room'      => $uwW->getRoom('bar'),
            'messages'  => [],
            'lockError' => false,
        ]);
        $barUiHtml = ob_get_clean();
        assertTest(
            str_contains($barUiHtml, 'extraParams[el.name] = el.value;')
            && str_contains($barUiHtml, "submitCmd(cmd, '', '', extraParams);")
            && str_contains($barUiHtml, 'body.set(k, extraParams[k]);')
            && str_contains($barUiHtml, 'function ajax(targetId, url)'),
            "UIhtml JS includes ajax(targetId, url) and handleCommand/submitCmd collects .dimx-panel form values"
        );

        // Verify zero-padded string keys (e.g. '0010') match integer index (10) in jukebox_play
        $uwJb->setProperty('Credits', 3);
        $uwJb->setProperty('trackfiles', [
            '0001' => '$dir$/sentry.mp3',
            '0009' => '$dir$/talking.mp3',
            '0010' => 'livetotell.mp3',
        ]);
        $uwJb->setProperty('tracklen', [
            '0001' => 120,
            '0009' => 150,
            '0010' => 240,
        ]);
        $uwW->setProperty('playlist', []);
        $uwW->setProperty('playlistLen', []);
        $uwEngine->executeCommandAction($uwW, $uwPlayer, 'dothis', '', '', 'scene', ['cmd' => 'dothis', 'trackselector' => '0010']);
        $playlist = $uwW->getProperty('playlist');
        $playlistLen = $uwW->getProperty('playlistLen');
        assertTest(($playlist[1] ?? '') === 'livetotell.mp3', "jukebox_play('0010') resolves jukebox.trackfiles(10) to 'livetotell.mp3' via zero-padded key '0010'");
        assertTest((int)($playlistLen[1] ?? 0) === 240, "jukebox_play('0010') resolves jukebox.tracklen(10) to 240 via zero-padded key '0010'");

        // Verify speaking aloud in 'bar' triggers bar.onHear (creating barman and speaking 'Pronti!!')
        assertTest($uwW->getProperty('barman') === null, "barman does not exist in bar before saying 'oste'");
        $uwPlayer->move($uwW->getRoom('bar'));
        $uwPlayer->messages = [];
        $uwEngine->executeCommandAction($uwW, $uwPlayer, 'say', 'oste', '*');
        $barmanId = (string)$uwW->getProperty('barman');
        $barmanObj = $barmanId !== '' ? ($uwW->getCharacter($barmanId) ?? $uwW->getObjectExt($barmanId)) : null;
        assertTest($barmanObj instanceof \Dimx\Character && $barmanObj->name === "l'oste", "Speaking 'oste' in bar triggers bar.onHear and spawns barman");
        assertTest($barmanObj !== null && $barmanObj->container?->id === 'bar', "Spawned barman is located inside bar room");
        $barMsgsText = implode(' ', array_column($uwPlayer->getMessages(), 'text'));
        assertTest(str_contains($barMsgsText, 'Pronti!!'), "bar.onHear Speak barman,barman.container,'Pronti!!' delivered to room players");

        // Verify HOOKS dispatch (e.g. viewitem=doViewItem) returns direct_html without full UIhtml wrapper
        assertTest(
            $uwW->getHookEvent('viewitem') === 'doViewItem',
            "it_underworld.dxw: getHookEvent('viewitem') resolves to 'doViewItem'"
        );
        $uwW->setProperty('wcatalog_names', ['amulet.invis' => 'amuleto anti-invisibilità']);
        $pm->saveWorld($uwW);
        $hookRes = $uwEngine->processCommand(
            $uwPlayer->name,
            'viewitem',
            '',
            '',
            new \Dimx\UIhtml($uwPlayer),
            null,
            false,
            false,
            $uwPlayer->id,
            null,
            null,
            null,
            'scene',
            ['cmd' => 'viewitem', 'item' => 'amulet.invis']
        );
        $hookHtml = (string)($hookRes['direct_html'] ?? '');
        assertTest(
            isset($hookRes['direct_html']) && str_contains($hookHtml, '<div class=viewitem>') && !str_contains($hookHtml, 'COMMAND_DEFS'),
            "HOOKS cmd=viewitem returns direct_html fragment without full UIhtml page/COMMAND_DEFS (hooks=" . var_export($hookRes['world']->getProperty('hooks'), true) . ", direct_html=" . var_export(substr($hookHtml, 0, 120), true) . ")"
        );

        // Verify chapel.onReceive -> Call onReceive() does NOT recurse into chapel.onReceive
        $chapelRoom = $uwW->getRoom('chapel');
        assertTest($chapelRoom !== null, "it_underworld.dxw: room 'chapel' exists");
        if ($chapelRoom !== null) {
            $chapelRecvRes = $uwW->fireEvent('onReceive', $chapelRoom, $uwPlayer, $uwPlayer);
            assertTest($chapelRecvRes !== false, "it_underworld.dxw: chapel.onReceive -> Call onReceive() completes without recursion limit error");
        }
    }

    // Unit test for LABEL "@expr()" in standalone world
    $dynEv = new \Dimx\Event('dynLabelFn', 'FUNCTION');
    $dynEv->actions = 'Return "Dynamic Label Value: " & (20 + 22)';
    $w81->registerEvent($dynEv);
    $dynPanel = new \Dimx\Panel('dyn_test');
    $dynCtrl = new \Dimx\Ctrl('_lbl0', \Dimx\Ctrl::TYPE_LABEL, '@dynLabelFn()');
    $dynCtrl->world = $w81;
    $dynPanel->addButton($dynCtrl);
    $w81->addPanel($dynPanel);
    $dynHtml = $dynPanel->toHtml(null, $w81, $w81);
    assertTest(str_contains($dynHtml, 'Dynamic Label Value: 42'), "Standalone LABEL \"@dynLabelFn()\" evaluates function at runtime");

    // Unit test for drop event sequence (whenDropped -> onLooseItem -> onEnter -> onReceiveItem) and cancellation
    $dropRoom = new \Dimx\Room($w81, 'Drop Room', 'drop_r1');
    $w81->addRoom($dropRoom);
    $dropPlayer = new \Dimx\Player($w81, 'DropTester', 'drop_p1');
    $w81->addPlayer($dropPlayer);
    $dropPlayer->move($dropRoom);
    $dropItem = new \Dimx\Item($w81, 'Test Coin', 'drop_i1', '', null, 'pickable');
    $w81->addItem($dropItem);
    $dropItem->move($dropPlayer);
    $dropLog = [];
    foreach (['whenDropped', 'onLooseItem', 'onEnter', 'onReceiveItem'] as $evName) {
        $w81->registerEvent(new \Dimx\Event($evName, 'EVENT', function ($owner, $agent, $target) use (&$dropLog, $evName) {
            $dropLog[] = $evName . ':' . ($owner?->id ?? '') . ':' . ($target?->id ?? '');
            return true;
        }));
    }
    $dropOk = $dropPlayer->actDrop($dropItem, $dropRoom);
    assertTest($dropOk === true, "actDrop succeeds when all drop events allow it");
    assertTest(
        $dropLog === [
            'whenDropped:drop_i1:drop_r1',
            'onLooseItem:drop_p1:drop_i1',
            'onEnter:drop_i1:drop_r1',
            'onReceiveItem:drop_r1:drop_i1',
        ],
        "actDrop fires events in exact DimX order: whenDropped -> onLooseItem -> onEnter -> onReceiveItem"
    );
    assertTest(isset($dropRoom->contents['drop_i1']) && !isset($dropPlayer->contents['drop_i1']), "Dropped item moved to room");

    // Cancellation in onReceiveItem (without Kill) restores item to player
    $dropItem->move($dropPlayer);
    $w81->registerEvent(new \Dimx\Event('onReceiveItem', 'EVENT', fn() => false));
    $dropCancelled = $dropPlayer->actDrop($dropItem, $dropRoom);
    assertTest($dropCancelled === false, "actDrop returns false when onReceiveItem cancels without Kill");
    assertTest(isset($dropPlayer->contents['drop_i1']) && !isset($dropRoom->contents['drop_i1']), "Item restored to player when onReceiveItem cancels without Kill");

    // Test RndSet over a local set of arrays (popMonster pattern: SetAdd set_matching, mob(3), mob -> Dim popped=RndSet(set_matching) -> popped(3))
    $runner81 = new \Dimx\ActionsRunner($w81, $w81, null, null);
    $runner81->run(<<<'DXW'
Dim set_matching = NewSet()
Dim mob1 = Split("6|6.5|un mostro serpente|horror104.gif,105,130|type=11,Forza=6.2", "|")
Dim mob2 = Split("6|6.5|un beholder|beholder.gif,80,100|type=11,nohands,Forza=6.5,vuln_mob", "|")
SetAdd set_matching, mob1(3), mob1
SetAdd set_matching, mob2(3), mob2
Dim popped = RndSet(set_matching)
Dim mname = popped(3)
Dim attrs = Replace(popped(5), "*", 6)
Dim imgparts = NewArray(popped(4))
DXW
    );
    $popped81 = $runner81->getLocalVar('popped');
    $mname81 = $runner81->getLocalVar('mname');
    $imgparts81 = $runner81->getLocalVar('imgparts');
    assertTest(is_array($popped81) && count($popped81) === 5, "RndSet(set_matching) over set of arrays returns a 5-element array");
    assertTest(in_array($mname81, ['un mostro serpente', 'un beholder'], true), "popped(3) returns the monster name ('{$mname81}')");
    assertTest(is_array($imgparts81) && count($imgparts81) === 3, "NewArray(popped(4)) parses 3 image parts");

    // Preemptive script execution timeout & recursion depth guard against infinite loops in .dxw
    assertTest(\Dimx\ActionsRunner::$scriptTimeoutMs === 6000, "Default scriptTimeoutMs is 6000 ms");
    $loopDxw = <<<'DXW'
WORLD
    NAME "Loop Guard Test World"
    ROOMS
        ROOM r1
            NAME "Room 1"
        END_ROOM
    END_ROOMS
    SCRIPTS
        EVENT onLoopTest
            Dim x = 0
            For i = 10 To 1 Step 0
                x = x + 1
            Next
            Return true
        End_EVENT

        EVENT onRecurseTest
            Call onRecurseTest
            Return true
        End_EVENT

        EVENT onNormalTest
            Return "ok"
        End_EVENT

        EVENT r1.onReceive
            Call onReceive()
            Return "room_ok:" & $OWNER.id
        End_EVENT

        EVENT onReceive
            $OWNER.calledGlobalOnReceive = true
            Return true
        End_EVENT
    END_SCRIPTS
END_WORLD
DXW;
    file_put_contents($tmpDir . '/loop_test.dxw', $loopDxw);
    $loopWorld = $loader81->load($tmpDir . '/loop_test.dxw');
    assertTest($loopWorld instanceof \Dimx\World, "Loaded loop_test.dxw");

    $origTimeout = \Dimx\ActionsRunner::$scriptTimeoutMs;
    \Dimx\ActionsRunner::$scriptTimeoutMs = 150;
    try {
        $t0 = microtime(true);
        $loopRes = $loopWorld->fireEvent('onLoopTest', $loopWorld);
        $elapsedMs = (microtime(true) - $t0) * 1000.0;
        assertTest($loopRes === false, "Infinite For-loop script aborted and returned false");
        assertTest($elapsedMs >= 100.0 && $elapsedMs < 1500.0, "Infinite loop aborted near 150ms timeout (took " . round($elapsedMs, 1) . " ms)");

        $recRes = $loopWorld->fireEvent('onRecurseTest', $loopWorld);
        assertTest($recRes === false, "Infinite recursive event aborted cleanly and returned false");

        $normalRes = $loopWorld->fireEvent('onNormalTest', $loopWorld);
        assertTest($normalRes === 'ok', "Normal script execution still succeeds after timeout/recursion abort");

        $r1Room = $loopWorld->getRoom('r1');
        $recvRes = $loopWorld->fireEvent('onReceive', $r1Room, null, null);
        assertTest(
            $recvRes === 'room_ok:r1' && (bool)$r1Room->getProperty('calledGlobalOnReceive') === true,
            "EVENT r1.onReceive -> Call onReceive() calls global onReceive without self-recursion (recvRes=" . var_export($recvRes, true) . ", prop=" . var_export($r1Room->getProperty('calledGlobalOnReceive'), true) . ")"
        );
    } finally {
        \Dimx\ActionsRunner::$scriptTimeoutMs = $origTimeout;
    }

    // Indexed object property access & assignment (e.g. garumir.accounts($AGENT.name))
    $npcBanker = new \Dimx\Character($w81, 'Garumir', 'garumir_test');
    $w81->addCharacter($npcBanker);
    $accPlayer = new \Dimx\Player($w81, 'Cris', 'acc_p1');
    $w81->addPlayer($accPlayer);
    $accRunner = new \Dimx\ActionsRunner($w81, $w81, $accPlayer, null);
    assertTest(
        $accRunner->evalValue('garumir_test.accounts($AGENT.name)') === null,
        "Missing indexed property garumir_test.accounts(\$AGENT.name) returns null instead of literal string"
    );
    assertTest(
        $accRunner->evalValue('undefined_cat') === null,
        "Undefined bare identifier 'undefined_cat' evaluates to null (not literal 'undefined_cat')"
    );
    assertTest(
        $accRunner->evalValue('"cat:" & undefined_cat') === 'cat:',
        "Concatenating undefined identifier '\"cat:\" & undefined_cat' produces 'cat:' (not 'cat:undefined_cat')"
    );
    $accRunner->run(<<<'DXW'
Dim cat_res = "false"
If undefined_cat = null
    cat_res = "is_null"
End_If
Dim lim_res = "false"
If undefined_limitedavails
    lim_res = "truthy"
End_If
DXW
    );
    assertTest(
        $accRunner->getLocalVar('cat_res') === 'is_null' && $accRunner->getLocalVar('lim_res') === 'false',
        "If undefined_cat = null evaluates to TRUE and If undefined_limitedavails evaluates to FALSE"
    );

    // Verify gameInfo("navigator") returns multiplayer.php URL (full URL under HTTP, non-empty fallback in CLI)
    $origHost = $_SERVER['HTTP_HOST'] ?? null;
    $origScript = $_SERVER['SCRIPT_NAME'] ?? null;
    $origHttps = $_SERVER['HTTPS'] ?? null;
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['SCRIPT_NAME'] = '/dimya/php/multiplayer.php';
    unset($_SERVER['HTTPS']);
    $navFull = $accRunner->evalValue('gameInfo("navigator")');
    assertTest(
        $navFull === 'http://localhost/dimya/php/multiplayer.php',
        "gameInfo(\"navigator\") returns full multiplayer.php URL under HTTP (got: " . var_export($navFull, true) . ")"
    );
    unset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']);
    $navFallback = $accRunner->evalValue('gameInfo("navigator")');
    assertTest(
        $navFallback === 'multiplayer.php',
        "gameInfo(\"navigator\") falls back to 'multiplayer.php' when HTTP_HOST is unset (got: " . var_export($navFallback, true) . ")"
    );
    if ($origHost !== null) $_SERVER['HTTP_HOST'] = $origHost; else unset($_SERVER['HTTP_HOST']);
    if ($origScript !== null) $_SERVER['SCRIPT_NAME'] = $origScript; else unset($_SERVER['SCRIPT_NAME']);
    if ($origHttps !== null) $_SERVER['HTTPS'] = $origHttps; else unset($_SERVER['HTTPS']);
    $accRunner->run(<<<'DXW'
If garumir_test.accounts($AGENT.name) = null
    garumir_test.accounts($AGENT.name) = 100
    $AGENT.Crediti = garumir_test.accounts($AGENT.name)
End_If
DXW
    );
    assertTest(
        $accPlayer->getProperty('Crediti') === 100,
        "Indexed property assignment & read evaluates \$AGENT.name key and sets Crediti = 100"
    );
    $accountsArr = $npcBanker->getProperty('accounts');
    assertTest(
        is_array($accountsArr) && ($accountsArr['Cris'] ?? null) === 100,
        "garumir_test.accounts['Cris'] stored with evaluated key 'Cris'"
    );

    // Local-variable Print/Display/Speak targets & obj.getProperty(expr)/setProperty(expr, val)
    $w81->setProperty('cstLEVEL', 'Livello');
    $monster = new \Dimx\Character($w81, 'un mostro serpente', 'snake_test');
    $monster->setProperty('Livello', 5);
    $w81->addCharacter($monster);
    $accPlayer->clientConsole = [];
    $accRunner->run(<<<'DXW'
Dim attacker = $AGENT
Dim victim = snake_test
Dim hits = 5
Print attacker, victim.name&": <b>"&(-hits)&"</b>"
Display attacker, "Salute: "&victim.getProperty(cstLevel)
Speak SYS, attacker, "Ricompensa per la vittoria: "&victim.getProperty(cstLevel)&" monete!"
victim.setProperty(cstLevel, 7)
DXW
    );
    $consoleText = implode("\n", $accPlayer->clientConsole);
    assertTest(
        str_contains($consoleText, 'un mostro serpente: <b>-5</b>'),
        "Print attacker, ... resolves local variable 'attacker' and formats (-hits)"
    );
    assertTest(
        str_contains($consoleText, 'Salute: 5'),
        "Display attacker, ... resolves local variable 'attacker' and victim.getProperty(cstLevel) returns 5"
    );
    $msgs = $accPlayer->getMessages();
    $lastChat = $msgs[count($msgs) - 1] ?? null;
    assertTest(
        is_array($lastChat) && str_contains((string)($lastChat['text'] ?? ''), 'Ricompensa per la vittoria: 5 monete!'),
        "Speak SYS, attacker, ... resolves local variable 'attacker' and evaluates victim.getProperty(cstLevel)"
    );
    assertTest(
        $monster->getProperty('Livello') == 7,
        "victim.setProperty(cstLevel, 7) updates Livello property"
    );

    // Image.html() method & properties (e.g. it_commons.dxl line 5665: NewImage("heart.png",20,20).html())
    $origImgFolder81 = $w81->imagesFolder;
    $w81->imagesFolder = 'uwpics';
    $imgHtmlNoTitle = (string)$accRunner->evalValue('NewImage("heart.png",20,20).html()');
    assertTest(
        str_contains($imgHtmlNoTitle, '<img ')
            && str_contains($imgHtmlNoTitle, 'uwpics/heart.png')
            && str_contains($imgHtmlNoTitle, 'width="20"')
            && str_contains($imgHtmlNoTitle, 'height="20"'),
        "NewImage(\"heart.png\",20,20).html() renders <img> tag with IMAGESFOLDER and dimensions"
    );
    $imgHtmlTitled = (string)$accRunner->evalValue('NewImage("heart.png",20,20).html("Salute")');
    assertTest(
        str_contains($imgHtmlTitled, 'alt="Salute"') && str_contains($imgHtmlTitled, 'title="Salute"'),
        "NewImage(\"heart.png\",20,20).html(\"Salute\") includes alt and title attributes"
    );
    assertTest(
        $accRunner->evalValue('NewImage("heart.png",20,20).width') === 20,
        "NewImage(\"heart.png\",20,20).width returns 20"
    );
    $w81->imagesFolder = $origImgFolder81;

    // Arithmetic with null/unset property in Call expression (e.g. it_commons.dxl: Call advanceCheck(winner,"kills",getKillTotal(winner)-winner.Uccisioni))
    $evGetKillTotal = new \Dimx\Event('getKillTotalTest', 'FUNCTION', null, ['person']);
    $evGetKillTotal->actions = 'Return 1';
    $w81->events['getKillTotalTest'] = $evGetKillTotal;
    $evAdvanceCheck = new \Dimx\Event('advanceCheckTest', 'SUB', null, ['person', 'param', 'incr']);
    $evAdvanceCheck->actions = 'person.Uccisioni = person.Uccisioni + incr';
    $w81->events['advanceCheckTest'] = $evAdvanceCheck;
    $accRunner->run(<<<'DXW'
Dim winner = $AGENT
Call advanceCheckTest(winner,"kills",getKillTotalTest(winner)-winner.Uccisioni)
DXW
    );
    assertTest(
        (int)$accPlayer->getProperty('Uccisioni') === 1,
        "Call with getKillTotalTest(winner)-winner.Uccisioni when winner.Uccisioni is null evaluates to 1 (not literal string)"
    );

    // Custom panel button dispatch (e.g. 'attack' button in default panel while player panel is 'pwarrior')
    $atkEngine = new \Dimx\GameEngine($GLOBALS['pm'], 'main_test_atk_' . uniqid(), $tmpDir . '/main_test.dxw');
    $atkWorld = $atkEngine->loadOrSeedWorld();
    if ($atkWorld->getPanel('pwarrior') === null) {
        $atkWorld->addPanel(new \Dimx\Panel('pwarrior'));
    }
    $defPanel81 = $atkWorld->getPanel('default') ?? $atkWorld->defaultPanel ?? new \Dimx\Panel('default');
    $defPanel81->addButton(new \Dimx\Ctrl('attack', \Dimx\Ctrl::TYPE_BUTTON, 'Attacca', 'Attacca ...', 'onAttack', null, 'O'));
    $atkWorld->addPanel($defPanel81);
    $atkWorld->defaultPanel = $defPanel81;
    $atkStart = $atkWorld->getRoom('start') ?? reset($atkWorld->rooms);
    if (!$atkStart instanceof \Dimx\Room) {
        $atkStart = new \Dimx\Room($atkWorld, 'Start', 'start');
        $atkWorld->addRoom($atkStart);
    }
    $atkStart->panel = null;
    $atkPlayer = new \Dimx\Player($atkWorld, 'AtkTester', 'atk_p1');
    $atkWorld->addPlayer($atkPlayer);
    $atkPlayer->move($atkStart);
    $atkPlayer->setPanel('pwarrior');
    $atkTarget = new \Dimx\Character($atkWorld, 'Bersaglio', 'atk_mob');
    $atkTarget->setProperty('Salute', 10);
    $atkWorld->addCharacter($atkTarget);
    $atkTarget->move($atkStart);
    $atkCapturedOwner = null;
    $evTestAttack = new \Dimx\Event('onAttack', 'EVENT', function ($owner, $agent, $target, $input) use (&$atkCapturedOwner) {
        $atkCapturedOwner = $owner;
        return false; // Even returning false must not trigger 'Unknown command: attack'
    });
    $atkWorld->events['onAttack'] = $evTestAttack;
    $atkPlayer->clientConsole = [];
    $atkEngine->executeCommandAction($atkWorld, $atkPlayer, 'attack', $atkTarget->id, '');
    $atkConsole = implode("\n", $atkPlayer->clientConsole);
    assertTest(
        $atkCapturedOwner === $atkTarget,
        "Panel button 'attack' dispatches onAttack with \$OWNER = target monster (even when active panel is pwarrior + default)"
    );
    assertTest(
        !str_contains($atkConsole, 'Unknown command: attack'),
        "Panel button 'attack' does NOT emit 'Unknown command: attack'"
    );

    // UIhtml custom button eventModel handling (data-model="O" awaits target click)
    $atkUi = new \Dimx\UIhtml($atkPlayer);
    ob_start();
    $atkUi->render(['world' => $atkWorld, 'player' => $atkPlayer, 'room' => $atkStart, 'messages' => [], 'lockError' => false]);
    $atkHtml = (string)ob_get_clean();
    assertTest(
        str_contains($atkHtml, 'id="btn_attack"') && str_contains($atkHtml, 'data-model="O"'),
        "UIhtml renders #btn_attack with data-model=\"O\""
    );
    assertTest(
        str_contains($atkHtml, 'function getCommandDef(cmd)') && str_contains($atkHtml, 'const def = getCommandDef(cmd);'),
        "UIhtml handleCommand uses getCommandDef(cmd) to honor data-model for custom panel buttons"
    );

    // Nested indexed property assignment: $OWNER.image("N").url = im.url (e.g. it_commons.dxl onOpen)
    $trImg = new \Dimx\Image('td.gif', 82, 35);
    $trLink = new \Dimx\Item($w81, 'botola', 'tr1_test');
    $trLink->images['N'] = $trImg;
    $trLink->image = $trImg;
    $trLink->setProperty('open', 1);
    $trLink->setProperty('imageOpen', 'tdopen.gif');
    $trLinkedImg = new \Dimx\Image('td.gif', 82, 35);
    $trLinked = new \Dimx\Item($w81, 'botola2', 'tr1a_test');
    $trLinked->images['N'] = $trLinkedImg;
    $trLinked->image = $trLinkedImg;
    $trLinked->setProperty('imageOpen', 'tdopen.gif');
    $trLink->setProperty('linked', 'tr1a_test');
    $w81->addItem($trLink);
    $w81->addItem($trLinked);
    $trRunner = new \Dimx\ActionsRunner($w81, $trLink, $accPlayer, null);
    $trRunner->run(<<<'DXW'
If $OWNER.imageOpen <> null And $OWNER.open
    Dim im = NewImage($OWNER.imageOpen,1,1)
    $OWNER.image("N").url = im.url
End_If
Dim linked = $OWNER.linked
If linked <> null
    linked.open=$OWNER.open
    If linked.imageOpen <> null And linked.open
        Dim im = NewImage(linked.imageOpen,1,1)
        linked.image("N").url = im.url
    End_If
End_If
DXW
    );
    assertTest(
        $trLink->images['N']->src === 'tdopen.gif' && $trLink->image->src === 'tdopen.gif',
        "\$OWNER.image(\"N\").url = im.url updates tr1_test image src to 'tdopen.gif'"
    );
    assertTest(
        $trLinked->images['N']->src === 'tdopen.gif' && $trLinked->image->src === 'tdopen.gif',
        "linked.image(\"N\").url = im.url updates linked tr1a_test image src to 'tdopen.gif'"
    );

    // Local parameter named 'target' in Print target, ... (e.g. Sub giveMoney(target, value))
    $evGiveMoneyTest = new \Dimx\Event('giveMoneyTest', 'SUB', null, ['target', 'value']);
    $evGiveMoneyTest->actions = 'Print target, "Adesso ho " + value + " monete d\'oro!"';
    $w81->events['giveMoneyTest'] = $evGiveMoneyTest;
    $accPlayer->clientConsole = [];
    $accRunner->run('Call giveMoneyTest($AGENT, 5)');
    $gmConsole = implode("\n", $accPlayer->clientConsole);
    assertTest(
        str_contains($gmConsole, "Adesso ho 5 monete d'oro!"),
        "Print target, ... inside Sub(target, value) resolves local parameter 'target' instead of \$TARGET"
    );

    // 'T' eventModel button (e.g. withdraw) forwards txtBox value as $TARGET to event
    $pbankPanel = new \Dimx\Panel('pbank');
    $pbankPanel->addButton(new \Dimx\Ctrl('withdraw', \Dimx\Ctrl::TYPE_BUTTON, 'Preleva', 'Preleva denaro', 'doWithdrawTest', null, 'T'));
    $atkWorld->addPanel($pbankPanel);
    $atkPlayer->setPanel('pbank');
    $withdrawTarget = null;
    $atkWorld->events['doWithdrawTest'] = new \Dimx\Event('doWithdrawTest', 'EVENT', function ($owner, $agent, $target, $input) use (&$withdrawTarget) {
        $withdrawTarget = $target;
        return true;
    });
    $atkEngine->executeCommandAction($atkWorld, $atkPlayer, 'withdraw', '5', '');
    assertTest(
        $withdrawTarget === '5',
        "Panel button with eventModel 'T' (withdraw) passes arg0 ('5') as \$TARGET to event"
    );
    assertTest(
        str_contains($atkHtml, "if (def.model === 'T')"),
        "UIhtml handleCommand reads textbox value for eventModel 'T' buttons"
    );

    // Built-in 'hide' command (GameEngine case 'hide' -> Character::actHide -> AdvObject::hide)
    $hideItem = new \Dimx\Item($atkWorld, 'anello nascosto', 'hide_ring');
    $atkWorld->addItem($hideItem);
    $hideItem->move($atkPlayer);
    $atkPlayer->clientConsole = [];
    $atkEngine->executeCommandAction($atkWorld, $atkPlayer, 'hide', $hideItem->id, '');
    $hideConsole = implode("\n", $atkPlayer->clientConsole);
    assertTest(
        $hideItem->container === $atkStart && $hideItem->isHidden(),
        "hide command drops carried item into room and marks it hidden"
    );
    assertTest(
        str_contains($hideConsole, "I've hidden anello nascosto."),
        "hide command prints 'I've hidden anello nascosto.' to player console"
    );
    $atkPlayer->clientConsole = [];
    $atkEngine->executeCommandAction($atkWorld, $atkPlayer, 'hide', $hideItem->id, '');
    assertTest(
        str_contains(implode("\n", $atkPlayer->clientConsole), "It's hidden, already."),
        "hide command reports 'It's hidden, already.' when item is already hidden"
    );
    $unhideableItem = new \Dimx\Item($atkWorld, 'statua pesante', 'hide_statue');
    $unhideableItem->setProperty('hideable', 0);
    $atkWorld->addItem($unhideableItem);
    $unhideableItem->move($atkStart);
    $atkPlayer->clientConsole = [];
    $atkEngine->executeCommandAction($atkWorld, $atkPlayer, 'hide', $unhideableItem->id, '');
    assertTest(
        !$unhideableItem->isHidden() && str_contains(implode("\n", $atkPlayer->clientConsole), "Can't hide it"),
        "hide command refuses hideable=0 item with 'Can't hide it'"
    );
    $atkPlayer->clientConsole = [];
    $atkEngine->executeCommandAction($atkWorld, $atkPlayer, 'hide', $atkTarget->id, '');
    assertTest(
        str_contains(implode("\n", $atkPlayer->clientConsole), "Can't hide it"),
        "hide command refuses non-item (Character) with 'Can't hide it'"
    );

    // User-defined 'contents' property on Item/DimxObject (must not collide with DimxObject::$contents array)
    $jukebox = new \Dimx\Item($w81, 'jukebox', 'jukebox_test');
    $coins5 = new \Dimx\Item($w81, '5 monete', 'coins5_test');
    $coins5->setProperty('Monete', 5);
    $w81->addItem($jukebox);
    $w81->addItem($coins5);
    $coins5->move($jukebox);
    $jbRunner = new \Dimx\ActionsRunner($w81, $jukebox, $accPlayer, $coins5);
    $jbRunner->run(<<<'DXW'
$OWNER.Credits = $TARGET.Monete+$OWNER.Credits
$OWNER.contents = $TARGET.Monete+$OWNER.contents
DXW
    );
    assertTest(
        (int)$jukebox->getProperty('Credits') === 5 && (int)$jukebox->getProperty('contents') === 5,
        "jukebox.Credits and jukebox.contents both hold 5 after \$TARGET.Monete + \$OWNER.contents"
    );
    assertTest(
        is_array($jukebox->contents) && isset($jukebox->contents['coins5_test']),
        "Internal DimxObject::\$contents array remains intact after setting dynamic 'contents' property"
    );

    // Move statement (AdvObject::moveTo) fires onExit -> onLoose -> onEnter -> onReceive for Characters & Players
    $roomE81 = new \Dimx\Room($w81, 'Room E', 'E_test');
    $roomDest81 = new \Dimx\Room($w81, 'Dest Room', 'dest_test');
    $w81->addRoom($roomE81);
    $w81->addRoom($roomDest81);
    $nkono = new \Dimx\Character($w81, 'Nkono', 'nkono_test');
    $w81->addCharacter($nkono);
    $nkono->move($roomE81);
    $guardBlock = true;
    $nkonoTrace = [];
    $w81->events['nkono_test.onExit'] = new \Dimx\Event('nkono_test.onExit', 'EVENT', function ($owner, $agent, $target) use (&$guardBlock, &$nkonoTrace) {
        $nkonoTrace[] = 'onExit';
        return $guardBlock ? 0 : 1;
    });
    $looseBlock = false;
    $w81->events['E_test.onLoose'] = new \Dimx\Event('E_test.onLoose', 'EVENT', function ($owner, $agent, $target) use (&$looseBlock, &$nkonoTrace) {
        $nkonoTrace[] = 'onLoose';
        return $looseBlock ? 0 : 1;
    });
    $w81->events['nkono_test.onEnter'] = new \Dimx\Event('nkono_test.onEnter', 'EVENT', function () use (&$nkonoTrace) {
        $nkonoTrace[] = 'onEnter';
        return 1;
    });
    $w81->events['dest_test.onReceive'] = new \Dimx\Event('dest_test.onReceive', 'EVENT', function () use (&$nkonoTrace) {
        $nkonoTrace[] = 'onReceive';
        return 1;
    });
    $moveRunner = new \Dimx\ActionsRunner($w81, $w81, $nkono, null);
    $moveRunner->run('Move nkono_test, dest_test');
    assertTest(
        $nkono->container === $roomE81 && $nkonoTrace === ['onExit'],
        "Move nkono_test blocked by nkono_test.onExit returning 0"
    );
    $guardBlock = false;
    $looseBlock = true;
    $nkonoTrace = [];
    $moveRunner->run('Move nkono_test, dest_test');
    assertTest(
        $nkono->container === $roomE81 && $nkonoTrace === ['onExit', 'onLoose'],
        "Move nkono_test blocked by E_test.onLoose returning 0"
    );
    $looseBlock = false;
    $nkonoTrace = [];
    $moveRunner->run('Move nkono_test, dest_test');
    assertTest(
        $nkono->container === $roomDest81 && $nkonoTrace === ['onExit', 'onLoose', 'onEnter', 'onReceive'],
        "Move nkono_test fires onExit -> onLoose -> onEnter -> onReceive and moves Character"
    );
    unset($w81->events['nkono_test.onExit'], $w81->events['E_test.onLoose'], $w81->events['nkono_test.onEnter'], $w81->events['dest_test.onReceive']);

    // Move with member expression destination (e.g. it_commons.dxl onSell: Move $OWNER, shopkeeper.container)
    unset($w81->events['onReceiveItem']);
    $shopKeeper = new \Dimx\Character($w81, 'Auron', 'auron_test');
    $w81->addCharacter($shopKeeper);
    $shopKeeper->move($roomDest81);
    $sellKey = new \Dimx\Item($w81, 'chiave di bronzo', 'key5_test');
    $w81->addItem($sellKey);
    $sellKey->move($accPlayer);
    $sellRunner = new \Dimx\ActionsRunner($w81, $sellKey, $accPlayer, null);
    $sellRunner->run(<<<'DXW'
Dim shopkeeper = auron_test
Move $OWNER, shopkeeper.container
DXW
    );
    assertTest(
        $sellKey->container === $roomDest81 && !isset($accPlayer->contents['key5_test']),
        "Move \$OWNER, shopkeeper.container moves item from player inventory into shopkeeper's room"
    );

    // Container change panel switch: player with player-specific panel entering room with custom panel (e.g. armory/pshop)
    $pWarrior = new \Dimx\Panel('pwarrior');
    $pWarrior->addButton(new \Dimx\Ctrl('look', 'BUTTON', 'Look', 'Look', ''));
    $w81->addPanel($pWarrior);

    $pShop = new \Dimx\Panel('pshop');
    $pShop->addButton(new \Dimx\Ctrl('buy', 'BUTTON', 'Compra', 'Compra', ''));
    $w81->addPanel($pShop);

    $armoryRoom = new \Dimx\Room($w81, 'l\'armeria', 'armory');
    $armoryRoom->setPanel($pShop);
    $w81->addRoom($armoryRoom);

    $panelPlayer = new \Dimx\Player($w81, 'PanelHero', 'p_panel_81');
    $w81->addPlayer($panelPlayer);
    $roomE81->addObject($panelPlayer);
    $panelPlayer->setPanel($pWarrior);
    $panelPlayer->drainCommands(); // clear initial commands

    $panelPlayer->moveTo($armoryRoom, $panelPlayer, false, false);
    $cmdsAfterArmory = $panelPlayer->drainCommands();
    assertTest(
        str_contains($cmdsAfterArmory, 'refresh!ctrls') && $panelPlayer->prevPanelId === '_pwarrior+_pshop',
        "Entering armory queues refresh!ctrls and updates prevPanelId even when player has player-specific panel"
    );

    $uiHtml81 = new \Dimx\UIhtml();
    ob_start();
    $uiHtml81->render([
        'world'            => $w81,
        'player'           => $panelPlayer,
        'room'             => $armoryRoom,
        'messages'         => [],
        'chat'             => [],
        'commands'         => $cmdsAfterArmory,
        'storageLabel'     => 'file',
        'worldId'          => 'w81',
        'msgRefreshRate'   => 5,
        'status'           => 'ok',
    ]);
    $armoryHtml = ob_get_clean();
    assertTest(
        str_contains($armoryHtml, 'id="cmdForm" data-panel-id="_pwarrior+_pshop"') && str_contains($armoryHtml, 'Compra'),
        "UIhtml #cmdForm uses combined panel IDs (_pwarrior+_pshop) and renders room panel controls"
    );

    // PeopleContainer::setPanel notifies contained players with refresh!ctrls
    $armoryRoom->setPanel('default');
    $cmdsAfterRoomPanelReset = $panelPlayer->drainCommands();
    assertTest(
        str_contains($cmdsAfterRoomPanelReset, 'refresh!ctrls') && $panelPlayer->prevPanelId === '_pwarrior+_',
        "PeopleContainer::setPanel queues refresh!ctrls for contained players when panel changes"
    );

    // save command triggers onSave($OWNER=$player, $AGENT=$player, $TARGET=$player) and respects cancellation
    $onSaveCalls = [];
    $onSaveAllow = false;
    $w81->events['onSave'] = new \Dimx\Event('onSave', 'EVENT', function ($owner, $agent, $target) use (&$onSaveCalls, &$onSaveAllow) {
        $onSaveCalls[] = [$owner?->id, $agent?->id, $target?->id];
        if (!$onSaveAllow) {
            $owner?->display("Wait before saving.");
            return 0;
        }
        return 1;
    });
    $saveEngine = new \Dimx\GameEngine($pm, 'w81_save', null);
    $saveRef = new ReflectionMethod($saveEngine, 'executeCommandAction');
    $saveRef->setAccessible(true);

    $panelPlayer->drainConsole();
    $saveRef->invoke($saveEngine, $w81, $panelPlayer, 'save', '', '', 'scene', []);
    $saveMsgsDenied = implode("\n", $panelPlayer->drainConsole());
    assertTest(
        count($onSaveCalls) === 1 && $onSaveCalls[0] === ['p_panel_81', 'p_panel_81', 'p_panel_81']
            && str_contains($saveMsgsDenied, 'Wait before saving.')
            && !str_contains($saveMsgsDenied, 'Game saved!'),
        "save command fires onSave(\$OWNER,\$AGENT,\$TARGET) and aborts save when onSave returns 0"
    );

    $onSaveAllow = true;
    $saveRef->invoke($saveEngine, $w81, $panelPlayer, 'save', '', '', 'scene', []);
    $saveMsgsAllowed = implode("\n", $panelPlayer->drainConsole());
    assertTest(
        count($onSaveCalls) === 2 && str_contains($saveMsgsAllowed, 'Game saved!'),
        "save command completes and displays 'Game saved!' when onSave returns 1"
    );
    unset($w81->events['onSave']);

    // NewCharacter inherits world->charactersDefaultAttrlist (e.g. Salute=10) and lets custom attrs override
    $origCharDefaults = $w81->charactersDefaultAttrlist;
    $w81->charactersDefaultAttrlist = 'Salute=10,Forza=1,Esperienza=0,type=0,Livello=1,gender=M';
    $mobRunner = new \Dimx\ActionsRunner($w81, $w81, $panelPlayer, null);
    $mobId = $mobRunner->evalValue('NewCharacter("armory", "Orco", "Un orco", null, "Forza=4,type=2")');
    $mobChar = is_string($mobId) ? $w81->getCharacter($mobId) : null;
    assertTest(
        $mobChar instanceof \Dimx\Character
            && (int)$mobChar->getProperty('Salute') === 10
            && (int)$mobChar->getProperty('Forza') === 4
            && (int)$mobChar->getProperty('type') === 2
            && (string)$mobChar->getProperty('gender') === 'M',
        "NewCharacter inherits world->charactersDefaultAttrlist (Salute=10) while custom attrs override"
    );
    $w81->charactersDefaultAttrlist = $origCharDefaults;

    // Multi-variable Dim declaration: "Dim owner, link1, link0, txt, tmp, name" + assigning null to local 'name'
    $origWorldName = $w81->name;
    $subEv = new \Dimx\Event('subPrintKillStatsTest', 'SUB');
    $subEv->actions = "Dim owner, link1, link0, txt, tmp, name\nowner = \"_unknown\"\nname = missingGuildNamesTest(owner)\nIf name = \"\"\nname = \"Mostri\"\nEnd_If\nReturn name";
    $w81->events['subPrintKillStatsTest'] = $subEv;
    $dimRunner = new \Dimx\ActionsRunner($w81, $w81, $panelPlayer, null);
    $dimRes = $dimRunner->evalValue('subPrintKillStatsTest()');
    assertTest(
        $dimRes === 'Mostri' && $w81->name === $origWorldName,
        "Multi-var Dim declares local 'name' so assigning null does not throw TypeError or overwrite World::\$name (got: " . var_export($dimRes, true) . ")"
    );
    unset($w81->events['subPrintKillStatsTest']);

    // getTime("mm"), getTime("ss") and arithmetic operator precedence (*, / before +, -) in getTimeOfDay()
    $mmStr = $dimRunner->evalValue('getTime("mm")');
    $ssStr = $dimRunner->evalValue('getTime("ss")');
    assertTest(
        is_string($mmStr) && preg_match('/^[0-5][0-9]$/', $mmStr) === 1,
        "getTime(\"mm\") returns current minutes in two digits (got: '{$mmStr}')"
    );
    assertTest(
        is_string($ssStr) && preg_match('/^[0-5][0-9]$/', $ssStr) === 1,
        "getTime(\"ss\") returns current seconds in two digits (got: '{$ssStr}')"
    );
    assertTest(
        $dimRunner->evalValue('3 + 2 * 5') === 13
            && $dimRunner->evalValue('10 - 2 * 3') === 4
            && $dimRunner->evalValue('20 - 5 - 3') === 12
            && $dimRunner->evalValue('24 / 6 * 2') === 8
            && $dimRunner->evalValue('2 ^ 3') === 8
            && $dimRunner->evalValue('1 + 2 ^ 3') === 9
            && $dimRunner->evalValue('17 Mod 5') === 2
            && $dimRunner->evalValue('10 + 17 Mod 5') === 12
            && $dimRunner->evalValue('-(3 + 2)') === -5
            && $dimRunner->evalValue('10 * -2') === -20
            && $dimRunner->evalValue('2 ^ -1') == 0.5,
        "Arithmetic operator precedence evaluates *, /, Mod, ^ before + and - with left-associativity and unary -"
    );
    $todEv = new \Dimx\Event('getTimeOfDayTest', 'FUNCTION');
    $todEv->actions = <<<'DXW'
Dim realsecs = 60*getTime("mm")+getTime("ss")
Dim uwsecs = 24*realsecs
Dim uwhrs = Int(uwsecs/3600)
uwsecs = uwsecs - uwhrs*3600
Dim uwmins = Int(uwsecs/60)
If uwhrs < 10
    uwhrs = "" + "0" + uwhrs
End_If
If uwmins < 10
    uwmins = "" + "0" + uwmins
End_If
Return "" + uwhrs + ":" + uwmins
DXW;
    $w81->events['getTimeOfDayTest'] = $todEv;
    $todStr = $dimRunner->evalValue('getTimeOfDayTest()');
    assertTest(
        is_string($todStr) && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $todStr) === 1,
        "getTimeOfDay() returns valid 00:00..23:59 time using 60*getTime(\"mm\")+getTime(\"ss\") (got: '{$todStr}')"
    );
    unset($w81->events['getTimeOfDayTest']);

    // Journal instruction (SmallBasic 3.9.11): pipe-delimited format, escaping, and 20-item rotation
    $journalPath = $tmpDir . '/test_journal.txt';
    @unlink($journalPath);
    $journalEngine = new \Dimx\GameEngine($pm, 'w81_journal', null, '', ['journal' => $journalPath]);
    $w81->engine = $journalEngine;
    $journalRunner = new \Dimx\ActionsRunner($w81, $w81, $panelPlayer, null);

    for ($ji = 1; $ji <= 22; $ji++) {
        $journalRunner->run(
            'Journal "Event #' . $ji . '|pipe", "http://example.com/item?a=1|2", "Line 1\nLine 2|pipe", "news*cat' . $ji . '|sub"'
        );
    }
    $jLines = file_exists($journalPath) ? file($journalPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    assertTest(
        is_array($jLines) && count($jLines) === 20,
        "Journal file retains at most the 20 most recent entries (got: " . count($jLines) . ")"
    );
    $newestParts = isset($jLines[0]) ? explode('|', $jLines[0]) : [];
    $oldestParts = isset($jLines[19]) ? explode('|', $jLines[19]) : [];
    assertTest(
        count($newestParts) === 5
            && $newestParts[1] === 'Event #22/pipe'
            && $newestParts[2] === 'http://example.com/item?a=1%7C2'
            && $newestParts[3] === 'Line 1\nLine 2/pipe'
            && $newestParts[4] === 'news*cat22/sub',
        "Journal newest entry is prepended at index 0 with pipes and newlines escaped matching DimX Journal.java"
    );
    assertTest(
        count($oldestParts) === 5 && $oldestParts[1] === 'Event #3/pipe',
        "Journal oldest retained entry at index 19 is Event #3 after 22 writes"
    );
    // Also verify tolerance for leading parenthesis typo from commons.dxl:4563: Journal (title,link,text,categories
    $journalRunner->run('Journal ("Level Up", "http://example.com/u", "Reached level 2!", "news*advancements"');
    $jLinesAfterTypo = file($journalPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $typoParts = isset($jLinesAfterTypo[0]) ? explode('|', $jLinesAfterTypo[0]) : [];
    assertTest(
        count($typoParts) === 5 && $typoParts[1] === 'Level Up' && $typoParts[4] === 'news*advancements',
        "Journal tolerates leading parenthesis syntax from commons.dxl:4563"
    );
    @unlink($journalPath);

    // Vanishing items on logout & idle timeout: moveTo($dropDest, $player, false, false) fires room onReceiveItem so vanishing items are killed
    if (isset($uwWorld) && $uwWorld instanceof \Dimx\World) {
        $uwEngine81 = new \Dimx\GameEngine($pm, 'w81_uw_logout', null);
        $uwExecRef = new ReflectionMethod($uwEngine81, 'executeCommandAction');
        $uwExecRef->setAccessible(true);

        $roomT = $uwWorld->getRoom('T') ?? $uwWorld->startRoom;
        $logoutPlayer = new \Dimx\Player($uwWorld, 'CrisLogoutTest', 'p_logout_81');
        $uwWorld->addPlayer($logoutPlayer);
        $roomT->addObject($logoutPlayer);

        $logoutRunner = new \Dimx\ActionsRunner($uwWorld, $uwWorld, $logoutPlayer, '');
        $vHintsId = (string)$logoutRunner->evalValue('NewItem($AGENT,"indizi importanti","desc",NewImage("pergamena.gif",100,100),"type=scroll.hints,pickable,vanishing,volume=0")');
        $vCoinsId = (string)$logoutRunner->evalValue('NewItem($AGENT,"10 monete","desc",NewImage("coins.gif",32,32),"type=money,pickable,Monete=10,volume=0")');
        $vHints = $uwWorld->getItem($vHintsId);
        $vCoins = $uwWorld->getItem($vCoinsId);
        assertTest(
            $vHints instanceof \Dimx\Item && $vCoins instanceof \Dimx\Item
                && isset($logoutPlayer->contents[$vHintsId]) && isset($logoutPlayer->contents[$vCoinsId]),
            "Created vanishing hints item and normal coins in player inventory before logout"
        );

        $uwExecRef->invoke($uwEngine81, $uwWorld, $logoutPlayer, 'logout', '', '', 'scene', []);
        assertTest(
            !isset($roomT->contents[$vHintsId]) && !isset($uwWorld->contents[$vHintsId]) && !isset($uwWorld->items[$vHintsId]),
            "Vanishing item 'indizi importanti' is destroyed by room onReceiveItem upon player logout (not left on floor)"
        );
        assertTest(
            isset($roomT->contents[$vCoinsId]),
            "Non-vanishing item '10 monete' is dropped onto the room floor upon player logout"
        );
        // Clean up test coins
        $vCoins->die(true, 1);

        // Verify tr1 and tr1a remain locked after onStart when debugmode is off (undefined debugtype<>0 must evaluate to FALSE)
        $tr1Link = $uwWorld->getLink('tr1');
        $tr1aLink = $uwWorld->getLink('tr1a');
        assertTest(
            $tr1Link instanceof \Dimx\Link && $tr1Link->isLocked() === true && $tr1Link->isOpen() === false,
            "it_underworld.dxw: MLINK tr1 is locked and closed after world load / onStart"
        );
        assertTest(
            $tr1aLink instanceof \Dimx\Link && $tr1aLink->isLocked() === true && $tr1aLink->isOpen() === false,
            "it_underworld.dxw: MLINK tr1a is locked and closed after world load / onStart"
        );

        // Verify SHOW ... FOR <image> invalidates showX/showY when item is in a different room whose scene image is not <image>
        $fireSpell = $uwWorld->getItem('firespell');
        $roomJ = $uwWorld->getRoom('J');
        $roomArmory = $uwWorld->getRoom('armory'); // armory has IMAGE E SHOWAREA 60,-1,-1 44.jpg (400x230)
        if ($fireSpell instanceof \Dimx\Item && $roomJ instanceof \Dimx\Room && $roomArmory instanceof \Dimx\Room) {
            $fireSpell->move($roomJ, false);
            $uiForTest = new \Dimx\UIhtml();
            $fsPlayer = new \Dimx\Player($uwWorld, 'ShowForTester', 'p_showfor_81');
            $fsPlayer->screenWidth = 800;
            $fsPlayer->screenHeight = 600;
            $uwWorld->addPlayer($fsPlayer);

            // 1. In room J (40.jpg != 44.jpg): firespell must fall back to floor baseline (cartY = round(23 / 2) = 12 -> screenY = 230 - 12 - 16 = 202), NOT showY=110 (screenY = 230 - 110 - 16 = 104)
            $fsPlayer->move($roomJ, false);
            ob_start();
            $uiForTest->render([
                'world'          => $uwWorld,
                'player'         => $fsPlayer,
                'room'           => $roomJ,
                'messages'       => [],
                'chat'           => [],
                'commands'       => '',
                'storageLabel'   => 'file',
                'worldId'        => 'w81_uw',
                'msgRefreshRate' => 5,
                'status'         => 'ok',
            ]);
            $htmlRoomJ = ob_get_clean();
            preg_match('/data-obj-id="firespell"[^>]*style="([^"]+)"/', $htmlRoomJ, $mJ);
            $styleJ = $mJ[1] ?? '';
            assertTest(
                $styleJ !== '' && !str_contains($styleJ, 'top:104px') && str_contains($styleJ, 'top:202px'),
                "SHOW ICON 30,110 FOR 44.jpg in room J (40.jpg) invalidates 30,110 and places firespell on floor baseline (style: {$styleJ})"
            );

            // 2. In room armory (44.jpg == 44.jpg): firespell uses explicit 30,110 coordinates (screenX=31, screenY=230-110-16=104)
            $fireSpell->move($roomArmory, false);
            $fsPlayer->move($roomArmory, false);
            ob_start();
            $uiForTest->render([
                'world'          => $uwWorld,
                'player'         => $fsPlayer,
                'room'           => $roomArmory,
                'messages'       => [],
                'chat'           => [],
                'commands'       => '',
                'storageLabel'   => 'file',
                'worldId'        => 'w81_uw',
                'msgRefreshRate' => 5,
                'status'         => 'ok',
            ]);
            $htmlRoomArmory = ob_get_clean();
            preg_match('/data-obj-id="firespell"[^>]*style="([^"]+)"/', $htmlRoomArmory, $mA);
            $styleA = $mA[1] ?? '';
            assertTest(
                $styleA !== '' && str_contains($styleA, 'left:31px;top:104px'),
                "SHOW ICON 30,110 FOR 44.jpg in armory (44.jpg) uses explicit coordinates left:31px;top:104px (style: {$styleA})"
            );

            // 13c. Verify picking up sold item (bomb) in armory triggers armory.onLooseItem and cancels pickup
            $bombItem = $uwWorld->getItem('bomb');
            if ($bombItem !== null) {
                $bombItem->move($roomArmory, false);
                $bombItem->setProperty('seller', 'auron');
                $fsPlayer->drainConsole();
                $pickAllowed = $fsPlayer->actPick($bombItem);
                $pickConsole = implode(' ', $fsPlayer->drainConsole());
                assertTest($pickAllowed === false, "actPick(bomb) in armory returns false when bomb.seller is 'auron'");
                assertTest($bombItem->container === $roomArmory, "bomb remains in armory after cancelled pickup");
                assertTest(!isset($fsPlayer->contents['bomb']), "bomb is not in player's inventory after cancelled pickup");
                assertTest(str_contains($pickConsole, "E' in vendita."), "armory.onLooseItem displayed \"E' in vendita.\" (console: {$pickConsole})");

                // Once seller is cleared (item purchased), actPick succeeds
                $bombItem->setProperty('seller', '');
                $fsPlayer->setProperty('Livello', 1);
                $fsPlayer->drainConsole();
                $pickAllowedAfterBuy = $fsPlayer->actPick($bombItem);
                assertTest($pickAllowedAfterBuy === true, "actPick(bomb) succeeds once bomb.seller is cleared");
                assertTest($bombItem->container === $fsPlayer, "bomb is now in player's inventory");
                $bombItem->move($roomArmory, false);
                $bombItem->setProperty('seller', 'auron');
            }

            // 13d. Verify opening locked trapdoor (tr1) in gateroom fires beforeOpen, unlocking and opening with key3 in inventory
            $roomGate = $uwWorld->getRoom('gateroom');
            $tr1 = $uwWorld->getLink('tr1');
            $tr1a = $uwWorld->getLink('tr1a');
            $key3Item = $uwWorld->getItem('key3');
            if ($roomGate !== null && $tr1 !== null && $tr1a !== null && $key3Item !== null) {
                $fsPlayer->move($roomGate, false);
                $origKey3Cont = $key3Item->container;
                if ($key3Item->container === $fsPlayer) {
                    $key3Item->move($roomGate, false);
                }

                // Attempt to open tr1 without key3 -> beforeOpen runs and reports missing key, stays locked & closed
                $fsPlayer->drainConsole();
                $openNoKey = $fsPlayer->actOpen($tr1);
                $openNoKeyConsole = implode(' ', $fsPlayer->drainConsole());
                assertTest($openNoKey === false, "actOpen(tr1) without key3 returns false");
                assertTest($tr1->isLocked() && !$tr1->isOpen(), "tr1 remains locked and closed without key3");
                assertTest(str_contains($openNoKeyConsole, 'non abbia niente che possa servire'), "beforeOpen displayed missing key message (console: {$openNoKeyConsole})");

                // Put key3 in player inventory and open tr1 -> beforeOpen unlocks tr1 & tr1a, then open() opens both
                $key3Item->move($fsPlayer, false);
                $fsPlayer->drainConsole();
                $openWithKey = $fsPlayer->actOpen($tr1);
                $openWithKeyConsole = implode(' ', $fsPlayer->drainConsole());
                assertTest($openWithKey === true, "actOpen(tr1) with key3 in inventory succeeds");
                assertTest(!$tr1->isLocked() && $tr1->isOpen(), "tr1 is unlocked and open after actOpen with key3");
                assertTest(!$tr1a->isLocked() && $tr1a->isOpen(), "linked tr1a is also unlocked and open after actOpen with key3");
                assertTest(str_contains($openWithKeyConsole, 'Fatto! Ho usato'), "beforeOpen displayed key usage confirmation (console: {$openWithKeyConsole})");

                if ($origKey3Cont instanceof \Dimx\AdvObject) {
                    $key3Item->move($origKey3Cont, false);
                }
            }

            $uwWorld->removePlayer($fsPlayer);
        }
    }

    // 14. Unified ExpressionParser: comparisons in value contexts, Living survival, NOT, short-circuiting, chaining, syntax errors
    $epWorld = new \Dimx\World('ep_test', 'ExprTest');
    $epRoom = new \Dimx\Room($epWorld, 'Arena', 'ep_r1');
    $epWorld->addRoom($epRoom);
    $epMonster = new \Dimx\Character($epWorld, 'Orco', 'ep_m1');
    $epMonster->setProperty('Salute', -2);
    $epMonster->move($epRoom, false);
    $epWorld->addCharacter($epMonster);

    $epLivingEv = new \Dimx\Event('Living', 'EVENT');
    $epLivingEv->actions = "Dim person = getObject(\$OWNER)\nDim survives = (person.Salute > 0)\nReturn survives";
    $epWorld->events['Living'] = $epLivingEv;

    $epRunner = new \Dimx\ActionsRunner($epWorld, $epMonster, $epMonster);
    $epRet = $epRunner->run("Dim person = getObject(\$OWNER)\nDim survives = (person.Salute > 0)\nReturn survives");
    assertTest(
        $epRet === false,
        "Dim survives = (person.Salute > 0) returns boolean false when Salute=-2 (not literal string)"
    );

    // World::tick() fires Living and removes character from room when survives is false
    $epWorld->tick(true);
    assertTest(
        $epMonster->container === null,
        "World::tick() kills monster when EVENT Living returns survives=(person.Salute > 0) with Salute=-2"
    );

    // Alive monster stays in room when Salute > 0
    $epMonster2 = new \Dimx\Character($epWorld, 'Goblin', 'ep_m2');
    $epMonster2->setProperty('Salute', 5);
    $epMonster2->move($epRoom, false);
    $epWorld->addCharacter($epMonster2);
    $epWorld->tick(true);
    assertTest(
        $epMonster2->container === $epRoom,
        "World::tick() keeps monster alive when EVENT Living returns survives=(person.Salute > 0) with Salute=5"
    );

    // Comparisons, prefix Not, short-circuit AND/OR, and chaining in evalValue()
    $epRunner2 = new \Dimx\ActionsRunner($epWorld, $epMonster2, $epMonster2);
    assertTest(
        $epRunner2->evalValue('5 > 3') === true
            && $epRunner2->evalValue('5 < 3') === false
            && $epRunner2->evalValue('5 = 5') === true
            && $epRunner2->evalValue('5 <> 4') === true
            && $epRunner2->evalValue('5 >< 5') === false
            && $epRunner2->evalValue('5 >= 5') === true
            && $epRunner2->evalValue('4 <= 3') === false,
        "evalValue() evaluates all comparison operators (=, <>, ><, <, >, <=, >=)"
    );
    assertTest(
        $epRunner2->evalValue('Not false') === true
            && $epRunner2->evalValue('Not true') === false
            && !$epRunner2->evalValue('Not (5 > 3)')
            && $epRunner2->evalValue('Not(0)') === 1
            && $epRunner2->evalValue('Not(1)') === 0,
        "evalValue() evaluates prefix Not and Not(expr) in value contexts"
    );
    assertTest(
        $epRunner2->evalValue('false And unknownShortCircuitFn()') === false
            && $epRunner2->evalValue('true Or unknownShortCircuitFn()') === true,
        "evalValue() short-circuits AND and OR without evaluating unreachable RHS"
    );
    assertTest(
        $epRunner2->evalValue('$OWNER.container.name') === 'Arena',
        "evalValue() supports multi-level postfix property chaining (\$OWNER.container.name)"
    );

    // Malformed expressions throw RuntimeException instead of silently returning literal strings
    $threwMalformed = false;
    try {
        $epRunner2->evalValue('1 + * 2');
    } catch (\RuntimeException $ex) {
        $threwMalformed = true;
    }
    assertTest($threwMalformed, "Malformed expression '1 + * 2' throws RuntimeException instead of returning literal string");

    $threwTrailing = false;
    try {
        $epRunner2->evalValue('a b');
    } catch (\RuntimeException $ex) {
        $threwTrailing = true;
    }
    assertTest($threwTrailing, "Trailing unexpected token 'a b' throws RuntimeException instead of returning literal string");

    // 15. Player death flow: Living returns false -> onDie fires -> PlaySound $WORLD reaches dying player -> player removed from world -> death page renders
    $dieWorld = new \Dimx\World('die_test', 'DeathTestWorld');
    $dieWorld->audioFolder = '/dimx/audio/';
    $dieRoom = new \Dimx\Room($dieWorld, 'Dungeon', 'die_r1');
    $dieWorld->addRoom($dieRoom);

    $diePlayer = new \Dimx\Player($dieWorld, 'DoomedHero', 'p_die_1');
    $diePlayer->setSounds(true);
    $diePlayer->setProperty('Salute', -1);
    $diePlayer->move($dieRoom, false);
    $dieWorld->addPlayer($diePlayer);

    $dieSword = new \Dimx\Item($dieWorld, 'spada', 'die_sword');
    $dieSword->move($diePlayer, false);
    $dieWorld->addItem($dieSword);

    $dieLivingEv = new \Dimx\Event('Living', 'EVENT');
    $dieLivingEv->actions = "Dim person = getObject(\$OWNER)\nDim survives = (person.Salute > 0)\nReturn survives";
    $dieWorld->events['Living'] = $dieLivingEv;

    $dieOnDieEv = new \Dimx\Event('onDie', 'EVENT');
    $dieOnDieEv->actions = "\$WORLD.onDieFired = \$OWNER.name\nPlaySound \$WORLD, \"monster_death.wav\"";
    $dieWorld->events['onDie'] = $dieOnDieEv;

    $dieWorld->tick(true);

    assertTest(
        $dieWorld->getProperty('onDieFired') === 'DoomedHero',
        "onDie fires with \$OWNER = dying player before player is removed from world"
    );
    assertTest(
        $diePlayer->isDead === true,
        "Dying player is flagged isDead = true"
    );
    assertTest(
        !isset($dieWorld->players[$diePlayer->id]) && !isset($dieWorld->characters[$diePlayer->id]) && $diePlayer->container === null,
        "Dead player is completely removed from world->players, world->characters, and room contents"
    );
    assertTest(
        $dieSword->container === $dieRoom,
        "Dead player's carried items are dropped into the room on death"
    );
    assertTest(
        $diePlayer->sound === 'monster_death.wav',
        "PlaySound \$WORLD, 'monster_death.wav' inside onDie reaches the dying player before removal"
    );

    $pendingDeath = $dieWorld->consumePendingDeath('DoomedHero');
    assertTest(
        is_array($pendingDeath) && ($pendingDeath['sound'] ?? null) === 'monster_death.wav',
        "World::consumePendingDeath() preserves the dying player's last world sound ('monster_death.wav')"
    );
    assertTest(
        $dieWorld->consumePendingDeath('DoomedHero') === null,
        "World::consumePendingDeath() is one-shot and clears after consumption"
    );

    // Verify UIhtml renders standalone death page with 'You are dead!' and embedded world audio
    $dieUi = new \Dimx\UIhtml($diePlayer);
    $dieUi->setSounds(true);
    ob_start();
    $dieUi->render([
        'world'      => $dieWorld,
        'player'     => $diePlayer,
        'room'       => null,
        'messages'   => ['Mi sento così debole...'],
        'chat'       => [],
        'sound'      => $pendingDeath['sound'] ?? null,
        'is_dead'    => true,
        'logged_out' => false,
    ]);
    $deathHtml = ob_get_clean();
    assertTest(
        str_contains($deathHtml, '<h2>You are dead!</h2>'),
        "Death page renders 'You are dead!' heading"
    );
    assertTest(
        !str_contains($deathHtml, 'id="scene"') && !str_contains($deathHtml, 'id="ctrls"'),
        "Death page is a standalone screen without #scene or #ctrls"
    );
    assertTest(
        str_contains($deathHtml, '<audio id="sndplayer"') && str_contains($deathHtml, 'monster_death.wav'),
        "Death page embeds world audio element playing monster_death.wav"
    );
    assertTest(
        str_contains($deathHtml, 'Return to Login'),
        "Death page provides Return to Login link"
    );

    // -------------------------------------------------------------------------
    // WORLD HELP attribute & client-side Help button popup
    // -------------------------------------------------------------------------
    $helpDxw = <<<'DXW'
WORLD
    NAME Help Test World
    HELP https://example.org/mygame/help.html
    ROOMS
        ROOM r1
            NAME Lobby
            DESCRIPTION Welcome.
    END_ROOMS
END_WORLD
DXW;
    $helpLoader = new \Dimx\DxwLoader();
    $helpWorld = $helpLoader->parse($helpDxw);
    assertTest(
        $helpWorld->help === 'https://example.org/mygame/help.html'
        && $helpWorld->getProperty('help') === 'https://example.org/mygame/help.html'
        && $helpWorld->getProperty('HELP') === 'https://example.org/mygame/help.html',
        "DxwLoader stores WORLD HELP attribute in World::\$help and world properties ('help' / 'HELP')"
    );

    $noHelpWorld = $helpLoader->parse("WORLD\nNAME No Help\nROOMS\nROOM r1\nNAME R1\nEND_ROOMS\nEND_WORLD");
    assertTest(
        $noHelpWorld->help === 'https://www.dimensionex.net/en/quick_start.htm',
        "World::\$help defaults to https://www.dimensionex.net/en/quick_start.htm when HELP is omitted"
    );

    $defaultHelpBtn = $helpWorld->getPanel('default')?->getButton('help');
    assertTest(
        $defaultHelpBtn !== null && $defaultHelpBtn->event === '',
        "Default panel help button has no server-side event"
    );
    $helpBtnHtml = $defaultHelpBtn->toHtml($helpWorld->defaultSkin, $helpWorld);
    assertTest(
        str_contains($helpBtnHtml, 'data-help-url="https://example.org/mygame/help.html"')
        && str_contains($helpBtnHtml, "window.open('https://example.org/mygame/help.html', '_blank', 'noopener');return false;")
        && !str_contains($helpBtnHtml, "sendCmd('help')"),
        "Help button HTML opens world HELP URL directly in a new tab on client without sendCmd('help')"
    );

    @unlink($tmpDir . '/loop_test.dxw');
    @unlink($tmpDir . '/test_panels.dxl');
    @unlink($tmpDir . '/test_scripts.dxl');
    @unlink($tmpDir . '/main_test.dxw');
    @rmdir($tmpDir);
}

// =========================================================================
// 82. UIc64 CBMCOMM v1 Binary Protocol
// =========================================================================
if (shouldRun(82)) {
    echo "\n82. Testing UIc64 & UIvic20 CBMCOMM v1 Binary Protocol (PRG Header, Offsets, PETSCII/ASCII, Fair-Play, Truncation & Gateway)...\n";

    // Helper to decode C64 lowercase-mode PETSCII (CHR$(14)) back to ASCII for verification
    $petsciiToAscii = static function (string $bytes): string {
        $out = '';
        $len = strlen($bytes);
        for ($i = 0; $i < $len; $i++) {
            $b = ord($bytes[$i]);
            if ($b === 0x0D) {
                $out .= "\n";
            } elseif ($b >= 0xC1 && $b <= 0xDA) {
                $out .= chr($b - 0x80); // Uppercase A-Z
            } elseif ($b >= 0x41 && $b <= 0x5A) {
                $out .= chr($b + 0x20); // Lowercase a-z
            } else {
                $out .= chr($b);
            }
        }
        return $out;
    };

    // Independent CBMCOMM v1 wire packet unpacker
    $unpackCbm = static function (string $wire) use ($petsciiToAscii): array {
        assertTest(strlen($wire) >= 34, 'CBMCOMM wire packet is at least 34 bytes (2B PRG + 32B header)');
        $loadAddr = unpack('vaddr', substr($wire, 0, 2))['addr'];
        $payload  = substr($wire, 2);
        $pLen     = strlen($payload);

        $hdr = unpack(
            'a4magic/Cversion/Cstatus/Cflags/Cfacing/Cmsg_count/Creserved/'
            . 'vpayload_len/voff_room/voff_console/voff_exits/voff_chars/'
            . 'voff_items/voff_stats/voff_inv/voff_cmds/a4reserved2',
            substr($payload, 0, 32)
        );

        $isAscii = (($hdr['flags'] & \Dimx\UIc64::FLAG_ENC_ASCII) !== 0);
        $dec = static fn(string $raw): string => $isAscii ? $raw : $petsciiToAscii($raw);

        $readL8 = static function (int &$pos) use ($payload, $dec): string {
            $len = ord($payload[$pos]);
            $pos++;
            $raw = $len > 0 ? substr($payload, $pos, $len) : '';
            $pos += $len;
            return $dec($raw);
        };
        $readL16 = static function (int &$pos) use ($payload, $dec): string {
            $len = unpack('vlen', substr($payload, $pos, 2))['len'];
            $pos += 2;
            $raw = $len > 0 ? substr($payload, $pos, $len) : '';
            $pos += $len;
            return $dec($raw);
        };

        $res = [
            'load_addr' => $loadAddr,
            'actual_payload_len' => $pLen,
            'header'    => $hdr,
            'room'      => null,
            'console'   => null,
            'exits'     => null,
            'chars'     => null,
            'items'     => null,
            'stats'     => null,
            'inv'       => null,
            'cmds'      => null,
        ];

        if ($hdr['off_room'] > 0) {
            $p = $hdr['off_room'];
            $res['room'] = [
                'id'        => $readL8($p),
                'name'      => $readL8($p),
                'image_url' => $readL8($p),
                'desc'      => $readL16($p),
            ];
        }
        if ($hdr['off_console'] > 0) {
            $p = $hdr['off_console'];
            $res['console'] = $readL16($p);
        }
        if ($hdr['off_exits'] > 0) {
            $p = $hdr['off_exits'];
            $cnt = ord($payload[$p++]);
            $list = [];
            for ($i = 0; $i < $cnt; $i++) {
                $dir = ord($payload[$p++]);
                $flg = ord($payload[$p++]);
                $list[] = [
                    'dir'     => $dir === 0 ? '' : chr($dir),
                    'flags'   => $flg,
                    'link_id' => $readL8($p),
                    'name'    => $readL8($p),
                ];
            }
            $res['exits'] = $list;
        }
        if ($hdr['off_chars'] > 0) {
            $p = $hdr['off_chars'];
            $cnt = ord($payload[$p++]);
            $list = [];
            for ($i = 0; $i < $cnt; $i++) {
                $flg = ord($payload[$p++]);
                $list[] = [
                    'flags' => $flg,
                    'id'    => $readL8($p),
                    'name'  => $readL8($p),
                ];
            }
            $res['chars'] = $list;
        }
        if ($hdr['off_items'] > 0) {
            $p = $hdr['off_items'];
            $cnt = ord($payload[$p++]);
            $list = [];
            for ($i = 0; $i < $cnt; $i++) {
                $flg = ord($payload[$p++]);
                $list[] = [
                    'flags' => $flg,
                    'id'    => $readL8($p),
                    'name'  => $readL8($p),
                ];
            }
            $res['items'] = $list;
        }
        if ($hdr['off_stats'] > 0) {
            $p = $hdr['off_stats'];
            $cnt = ord($payload[$p++]);
            $stats = [];
            for ($i = 0; $i < $cnt; $i++) {
                $k = $readL8($p);
                $v = $readL8($p);
                $stats[$k] = $v;
            }
            $res['stats'] = $stats;
        }
        if ($hdr['off_inv'] > 0) {
            $p = $hdr['off_inv'];
            $cnt = ord($payload[$p++]);
            $list = [];
            for ($i = 0; $i < $cnt; $i++) {
                $flg = ord($payload[$p++]);
                $list[] = [
                    'flags' => $flg,
                    'id'    => $readL8($p),
                    'name'  => $readL8($p),
                ];
            }
            $res['inv'] = $list;
        }
        if ($hdr['off_cmds'] > 0) {
            $p = $hdr['off_cmds'];
            $cnt = ord($payload[$p++]);
            $list = [];
            for ($i = 0; $i < $cnt; $i++) {
                $list[] = $readL8($p);
            }
            $res['cmds'] = $list;
        }

        return $res;
    };

    // 82a. Client type detection in UI::detectClientType()
    $savedGet = $_GET;
    $savedPost = $_POST;
    $savedServer = $_SERVER;

    $_GET = ['format' => 'cbm'];
    $_POST = [];
    unset($_SERVER['HTTP_ACCEPT'], $_SERVER['CONTENT_TYPE']);
    assertTest(\Dimx\UI::detectClientType() === 'c64', "Detects ?format=cbm as 'c64'");

    $_GET = ['format' => 'c64'];
    assertTest(\Dimx\UI::detectClientType() === 'c64', "Detects ?format=c64 as 'c64'");

    $_GET = ['ui' => 'cbm'];
    assertTest(\Dimx\UI::detectClientType() === 'c64', "Detects ?ui=cbm as 'c64'");

    $_GET = ['ui' => 'c64'];
    assertTest(\Dimx\UI::detectClientType() === 'c64', "Detects ?ui=c64 as 'c64'");

    $_GET = [];
    $_SERVER['HTTP_ACCEPT'] = 'application/x-dimy-cbm';
    assertTest(\Dimx\UI::detectClientType() === 'c64', "Detects Accept: application/x-dimy-cbm as 'c64'");

    $_GET = $savedGet;
    $_POST = $savedPost;
    $_SERVER = $savedServer;

    // 82b. Exact byte-for-byte match against Worked Binary Example in docs/CBMCOMM.md §7
    $exWorld = new \Dimx\World('ex_cbm', 'Example World');
    $exPanel = new \Dimx\Panel('ex_panel');
    $exPanel->addButton(new \Dimx\Ctrl('go', \Dimx\Ctrl::TYPE_BUTTON, 'Go'));
    $exPanel->addButton(new \Dimx\Ctrl('look', \Dimx\Ctrl::TYPE_BUTTON, 'Look'));
    // Note: Panel::getAvailableCommands() always appends go, rotl, rotr, rev; subclass stub for §7's exact 2-cmd example
    $twoCmdPanel = new class('two_cmd') extends \Dimx\Panel {
        public function getAvailableCommands(): array
        {
            return ['go', 'look'];
        }
    };
    $exWorld->defaultPanel = $twoCmdPanel;

    $exRoom = new \Dimx\Room($exWorld, 'Sandy Beach', 'beach', 'Waves lap the shore.');
    $exTarget = new \Dimx\Room($exWorld, 'Dunes', 'dunes', 'Sand dunes.');
    $exWorld->addRoom($exRoom, true);
    $exWorld->addRoom($exTarget);

    $exLink = new \Dimx\Link($exWorld, 'North Path', 'path1', $exRoom, $exTarget, true, 'N');
    $exWorld->addLink($exLink);

    $exItem = new \Dimx\Item($exWorld, 'a shell', 'shell', 'Pretty shell.');
    $exItem->moveTo($exRoom, null, true, true);
    $exWorld->items['shell'] = $exItem;

    $exPlayer = new \Dimx\Player($exWorld, 'Commodore', 'p_c64');
    $exPlayer->facing = 'N';
    $exPlayer->score = 10;
    $exPlayer->setProperty('Score', 10);
    $exPlayer->setPanel($twoCmdPanel);
    $exPlayer->moveTo($exRoom, null, true, true);
    $exPlayer->deliverMessage('Surfer', 'Hi 1');
    $exPlayer->deliverMessage('Surfer', 'Hi 2');

    $uiC64 = new \Dimx\UIc64($exPlayer);
    $uiC64->setEncoding('petscii');
    $workedWire = $uiC64->buildPacket([
        'world'    => $exWorld,
        'player'   => $exPlayer,
        'room'     => $exRoom,
        'messages' => ['You arrive.'],
        'chat'     => $exPlayer->getMessages(),
    ]);

    $expectedHex = strtolower(str_replace([' ', "\n", "\r"], '',
        '00 8F '
        . '43 42 4D 31 01 00 00 4E 02 00 8F 00 20 00 49 00 56 00 6A 00 6B 00 7B 00 85 00 86 00 00 00 00 00 '
        . '05 42 45 41 43 48 '
        . '0B D3 41 4E 44 59 20 C2 45 41 43 48 '
        . '00 '
        . '14 00 D7 41 56 45 53 20 4C 41 50 20 54 48 45 20 53 48 4F 52 45 2E '
        . '0B 00 D9 4F 55 20 41 52 52 49 56 45 2E '
        . '01 4E 01 05 50 41 54 48 31 0A CE 4F 52 54 48 20 D0 41 54 48 '
        . '00 '
        . '01 00 05 53 48 45 4C 4C 07 41 20 53 48 45 4C 4C '
        . '01 05 D3 43 4F 52 45 02 31 30 '
        . '00 '
        . '02 02 47 4F 04 4C 4F 4F 4B'
    ));
    assertTest(strlen($workedWire) === 145, 'Worked example wire length is exactly 145 bytes (2B PRG + 143B payload)');
    assertTest(bin2hex($workedWire) === $expectedHex, 'Worked example matches docs/CBMCOMM.md §7 byte-for-byte');

    // 82c. PETSCII & ASCII sanitization, underscores, HTML tags -> PETSCII colors, '"' -> '\'' quote-mode safety, accented UTF-8, and control-code safety
    $dirtyText = "<b>Café &amp; Résumé</b><br/>Key: key_brass\x13\x93 — “Hello” `world` {ok}|~\\";
    $petsciiEncoded = $uiC64->encodePetscii($dirtyText, true);
    assertTest(
        !str_contains($petsciiEncoded, "\x13") && !str_contains($petsciiEncoded, "\x93") && !str_contains($petsciiEncoded, '"'),
        'PETSCII encoder strips dangerous C64 cursor/clear-screen control codes (0x13, 0x93) and maps " to \' to avoid KERNAL Quote Mode ($D4)'
    );
    assertTest(
        str_contains($petsciiEncoded, "\x5F"),
        'PETSCII encoder preserves 0x5F underscore byte for Meatloaf URL/ID round-trip'
    );
    $roundTripped = $petsciiToAscii($petsciiEncoded);
    assertTest(
        $roundTripped === "\x05Cafe & Resume\x9E\nKey: key_brass - 'Hello' 'world' (ok)/-/",
        'PETSCII encoder renders genuine <b> in bold color + normal restore, converts <br/> to CR ($0D), transliterates UTF-8, and maps " -> \''
    );

    // 82d. Fair-play parity, openable/container item flags, panoramic room, inventory, and ASCII mode
    $exWorld->imagesFolder = 'https://server.test/pics';
    $exRoom->images['N'] = new \Dimx\Image('scene_01.jpg', 320, 200);
    $exRoom->images['E'] = new \Dimx\Image('https://server.test/pics/scene_east.jpg', 320, 200);

    $chest = new \Dimx\Item($exWorld, 'Wooden Chest', 'chest_1', 'A chest.');
    $chest->setProperty('open', 1);
    $chest->moveTo($exRoom, null, true, true);
    $exWorld->items['chest_1'] = $chest;

    $keyInside = new \Dimx\Item($exWorld, 'a brass key', 'key_brass', 'Shiny.');
    $keyInside->pickable = true;
    $keyInside->moveTo($chest, null, true, true);
    $exWorld->items['key_brass'] = $keyInside;

    $hiddenGem = new \Dimx\Item($exWorld, 'Secret Gem', 'gem_hidden', 'Hidden.');
    $hiddenGem->hidden = true;
    $hiddenGem->moveTo($exRoom, null, true, true);
    $exWorld->items['gem_hidden'] = $hiddenGem;

    $npc = new \Dimx\Character($exWorld, 'the surfer', 'surfer', 'Chill NPC.');
    $npc->moveTo($exRoom, null, true, true);
    $exWorld->characters['surfer'] = $npc;

    $otherHuman = new \Dimx\Player($exWorld, 'Alice', 'p_alice');
    $otherHuman->moveTo($exRoom, null, true, true);
    $exWorld->players['p_alice'] = $otherHuman;

    $bag = new \Dimx\Item($exWorld, 'Leather Bag', 'bag_inv', 'Bag.');
    $bag->setProperty('open', 0);
    $bag->moveTo($exPlayer, null, true, true);

    $exPlayer->setProperty('secretLower', 999);
    $exPlayer->setProperty('Health', 95);

    $uiC64->setEncoding('ascii');
    $asciiWire = $uiC64->buildPacket([
        'world'    => $exWorld,
        'player'   => $exPlayer,
        'room'     => $exRoom,
        'messages' => ['<p>Line one</p>', '<div>Line <b>two</b></div>'],
        'chat'     => $exPlayer->getMessages(),
    ]);
    $unpacked = $unpackCbm($asciiWire);

    assertTest($unpacked['load_addr'] === 0x8F00, 'PRG load header unpacks to $8F00');
    assertTest($unpacked['header']['magic'] === 'CBM1' && $unpacked['header']['version'] === 1, 'Header magic is CBM1 and version is 1');
    assertTest($unpacked['header']['payload_len'] === $unpacked['actual_payload_len'], 'Header payload_len matches exact payload byte count');
    assertTest(($unpacked['header']['flags'] & \Dimx\UIc64::FLAG_ENC_ASCII) !== 0, 'ENC_ASCII flag ($10) is set when enc=ascii');
    assertTest(($unpacked['header']['flags'] & \Dimx\UIc64::FLAG_HAS_SEVERAL_FACES) !== 0, 'HAS_SEVERAL_FACES flag ($01) is set for panoramic room');
    assertTest($unpacked['room']['image_url'] === 'https://server.test/pics/scene_01.jpg', 'Relative room image resolves against world->imagesFolder');
    assertTest($unpacked['console'] === "Line one\nLine two", 'Console lines strip HTML and join cleanly');

    // Fair-play checks: hidden item omitted, character flags=0 for both NPC and human player, lowercase attribute omitted
    $itemById = [];
    foreach ($unpacked['items'] as $it) {
        $itemById[$it['id']] = $it;
    }
    assertTest(!isset($itemById['gem_hidden']), 'Hidden room items are excluded from Section 5');
    assertTest(
        isset($itemById['chest_1']) && $itemById['chest_1']['flags'] === (\Dimx\UIc64::ITEM_FLAG_OPENABLE | \Dimx\UIc64::ITEM_FLAG_OPEN),
        'Openable open container has flags IS_OPENABLE | IS_OPEN ($03)'
    );
    assertTest(
        isset($itemById['key_brass']) && $itemById['key_brass']['flags'] === \Dimx\UIc64::ITEM_FLAG_INSIDE_CONTAINER,
        'Non-openable item inside open container has flag INSIDE_CONTAINER ($04) only'
    );
    assertTest(count($unpacked['chars']) === 2, 'Section 4 includes NPC and other player (excluding self)');
    assertTest(
        $unpacked['chars'][0]['flags'] === 0 && $unpacked['chars'][1]['flags'] === 0,
        'Section 4 occupant flags are strictly $00 (never leaking is_player)'
    );
    assertTest(
        isset($unpacked['stats']['Score'], $unpacked['stats']['Health']) && !isset($unpacked['stats']['secretLower']),
        'Section 6 exposes only capitalized stats matching UIbot/UIhtml'
    );
    assertTest(
        count($unpacked['inv']) === 1 && $unpacked['inv'][0]['id'] === 'bag_inv' && $unpacked['inv'][0]['flags'] === \Dimx\UIc64::ITEM_FLAG_OPENABLE,
        'Section 7 carries closed openable inventory item with IS_OPENABLE ($01) and IS_OPEN=0'
    );

    // 82e. Status codes (LOGIN_REQUIRED=2, LOCK_BUSY=3, LOGGED_OUT=4, DEAD=5)
    $uiC64->setEncoding('petscii');
    ob_start();
    $uiC64->renderLogin('Session expired.');
    $loginWire = ob_get_clean();
    $uLogin = $unpackCbm($loginWire);
    assertTest(
        $uLogin['header']['status'] === \Dimx\UIc64::STATUS_LOGIN_REQUIRED
        && $uLogin['header']['off_room'] === 0
        && $uLogin['console'] === 'Session expired.',
        'renderLogin emits status=2 (LOGIN_REQUIRED) with off_room=0 and message in off_console'
    );

    $lockWire = $uiC64->buildPacket(['world' => $exWorld, 'player' => $exPlayer, 'lockError' => true]);
    $uLock = $unpackCbm($lockWire);
    assertTest(
        $uLock['header']['status'] === \Dimx\UIc64::STATUS_LOCK_BUSY && $uLock['header']['off_room'] === 0,
        'lockError emits status=3 (LOCK_BUSY) with off_room=0'
    );

    $logoutWire = $uiC64->buildPacket(['world' => $exWorld, 'player' => $exPlayer, 'logged_out' => true, 'reset' => true, 'messages' => ['Goodbye!']]);
    $uLogout = $unpackCbm($logoutWire);
    assertTest(
        $uLogout['header']['status'] === \Dimx\UIc64::STATUS_LOGGED_OUT
        && ($uLogout['header']['flags'] & \Dimx\UIc64::FLAG_WORLD_RESET) !== 0
        && $uLogout['header']['off_room'] === 0
        && $uLogout['console'] === 'Goodbye!',
        'logged_out + reset emits status=4 (LOGGED_OUT), WORLD_RESET flag ($04), and off_room=0'
    );

    $deadWire = $uiC64->buildPacket(['world' => $exWorld, 'player' => $exPlayer, 'is_dead' => true, 'messages' => ['Game over.']]);
    $uDead = $unpackCbm($deadWire);
    assertTest(
        $uDead['header']['status'] === \Dimx\UIc64::STATUS_DEAD && $uDead['header']['off_room'] === 0 && $uDead['console'] === 'Game over.',
        'is_dead emits status=5 (DEAD) with final messages in off_console and off_room=0'
    );

    // 82f. 4,096-byte cap and §4.2 priority truncation order
    $hugeRoom = new \Dimx\Room($exWorld, 'Huge Hall', 'huge_hall', str_repeat('RoomDescWord ', 120)); // ~1,560 B
    $exWorld->addRoom($hugeRoom);
    for ($k = 1; $k <= 25; $k++) {
        $extra = new \Dimx\Item($exWorld, "Bulk Item Number {$k}", "bulk_itm_{$k}", 'Desc');
        $extra->moveTo($hugeRoom, null, true, true);
    }
    $exPlayer->moveTo($hugeRoom, null, true, true);

    $uiC64->setMaxPayload(4096);
    $hugeConsole = [str_repeat('OldConsoleLine ', 180) . 'TAIL_MARKER_END']; // ~2,715 B (total ~5,200 B > 4,096 B)
    $truncWire1 = $uiC64->buildPacket([
        'world'    => $exWorld,
        'player'   => $exPlayer,
        'room'     => $hugeRoom,
        'messages' => $hugeConsole,
    ]);
    $uTrunc1 = $unpackCbm($truncWire1);
    assertTest(
        $uTrunc1['actual_payload_len'] <= 4096
        && ($uTrunc1['header']['flags'] & \Dimx\UIc64::FLAG_TRUNCATED) !== 0,
        'Oversized turn is capped to <= 4096 bytes with TRUNCATED flag ($08) set'
    );
    assertTest(
        str_starts_with($uTrunc1['console'], '...') && str_ends_with($uTrunc1['console'], 'TAIL_MARKER_END')
        && !str_ends_with($uTrunc1['room']['desc'], '...'),
        'Truncation Priority 1 trims console_text (keeping tail with ...) before touching room_desc'
    );

    // Now force room_desc + items truncation with max=512
    $uiC64->setMaxPayload(512);
    $truncWire2 = $uiC64->buildPacket([
        'world'    => $exWorld,
        'player'   => $exPlayer,
        'room'     => $hugeRoom,
        'messages' => ['Console msg'],
    ]);
    $uTrunc2 = $unpackCbm($truncWire2);
    assertTest(
        $uTrunc2['actual_payload_len'] <= 512
        && ($uTrunc2['header']['flags'] & \Dimx\UIc64::FLAG_TRUNCATED) !== 0
        && count($uTrunc2['items']) < 25,
        'Tight max=512 budget truncates console/room_desc and cleanly caps item records at whole boundaries without corruption'
    );

    // 82g. End-to-end multiplayer.php gateway hybrid flow via PHP CLI subprocess
    $runnerScript = sys_get_temp_dir() . '/dimx_cbm_runner_' . getmypid() . '.php';
    $gatewayRunner = static function (array $getParams) use ($runnerScript): string {
        $script = "<?php\n"
            . '$_GET = ' . var_export($getParams, true) . ";\n"
            . "\$_POST = [];\n"
            . "\$_REQUEST = \$_GET;\n"
            . "\$_SERVER['REQUEST_METHOD'] = 'GET';\n"
            . "\$_SERVER['DIMX_WORLD_ID'] = 'cbm_e2e_test';\n"
            . "\$_SERVER['DIMX_WORLD_FILE'] = " . var_export(__DIR__ . '/../docs/dxw-examples/world2.dxw', true) . ";\n"
            . "ob_start();\n"
            . "register_shutdown_function(static function (): void {\n"
            . "    \$raw = ob_get_clean();\n"
            . "    echo bin2hex((string)\$raw);\n"
            . "});\n"
            . 'require ' . var_export(__DIR__ . '/multiplayer.php', true) . ";\n";
        file_put_contents($runnerScript, $script);
        $hex = trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runnerScript)));
        return ($hex !== '' && (strlen($hex) % 2 === 0)) ? (string)hex2bin($hex) : '';
    };

    @$pm->resetWorld('cbm_e2e_test');

    // Step 1: Unauthenticated ?format=cbm request returns binary status=2 (LOGIN_REQUIRED)
    $unauthBytes = $gatewayRunner(['format' => 'cbm', 'cmd' => 'look']);
    $uUnauth = $unpackCbm($unauthBytes);
    assertTest(
        $uUnauth['header']['status'] === \Dimx\UIc64::STATUS_LOGIN_REQUIRED,
        'multiplayer.php?format=cbm without session returns valid CBMCOMM packet with status=2 (LOGIN_REQUIRED)'
    );

    // Step 2: Login via UIbot JSON to obtain session_id, then execute ?format=cbm&session_id=<SID>&cmd=look
    $loginJsonRaw = $gatewayRunner([
        'format'   => 'bot',
        'username' => 'C64Hero',
        'password' => 'commodore64',
        'cmd'      => 'login',
    ]);
    $loginJson = json_decode($loginJsonRaw, true);
    $sid = is_array($loginJson) ? (string)($loginJson['session_id'] ?? '') : '';
    assertTest($sid !== '', 'Hybrid login via UIbot returns valid session_id for C64 client');

    $turnBytes = $gatewayRunner([
        'format'     => 'cbm',
        'session_id' => $sid,
        'cmd'        => 'look',
    ]);
    $uTurn = $unpackCbm($turnBytes);
    assertTest(
        $uTurn['header']['status'] === \Dimx\UIc64::STATUS_OK
        && is_array($uTurn['room'])
        && $uTurn['room']['id'] !== ''
        && is_array($uTurn['cmds'])
        && in_array('look', $uTurn['cmds'], true),
        'Hybrid GET multiplayer.php?format=cbm&session_id=<SID>&cmd=look returns live room snapshot in CBMCOMM binary'
    );

    // Step 3: Fallback stateless credentials via ?format=c64&username=...&password=...&cmd=look
    $fallbackBytes = $gatewayRunner([
        'format'   => 'c64',
        'username' => 'C64Hero',
        'password' => 'commodore64',
        'cmd'      => 'look',
    ]);
    $uFallback = $unpackCbm($fallbackBytes);
    assertTest(
        $uFallback['header']['status'] === \Dimx\UIc64::STATUS_OK
        && is_array($uFallback['room'])
        && $uFallback['room']['id'] === $uTurn['room']['id'],
        'Stateless fallback GET multiplayer.php?format=c64&username=...&password=...&cmd=look succeeds for active player'
    );

    // =========================================================================
    // 82h–82k. CBM2 Fast Inbox / Messages Packet (§10)
    // =========================================================================
    $unpackCbm2 = static function (string $wire) use ($petsciiToAscii): array {
        assertTest(strlen($wire) >= 18, 'CBM2 wire packet is at least 18 bytes (2B PRG + 16B header)');
        $loadAddr = unpack('vaddr', substr($wire, 0, 2))['addr'];
        $payload  = substr($wire, 2);
        $pLen     = strlen($payload);

        $hdr = unpack(
            'a4magic/Cversion/Cstatus/Cflags/Ctotal_count/Cmsg_count/Creserved/'
            . 'vpayload_len/voff_msgs/voff_error',
            substr($payload, 0, 16)
        );

        $isAscii = (($hdr['flags'] & \Dimx\UIc64::FLAG_ENC_ASCII) !== 0);
        $dec = static fn(string $raw): string => $isAscii ? $raw : $petsciiToAscii($raw);

        $readL8 = static function (int &$pos) use ($payload, $dec): string {
            $len = ord($payload[$pos]);
            $pos++;
            $raw = $len > 0 ? substr($payload, $pos, $len) : '';
            $pos += $len;
            return $dec($raw);
        };
        $readL16 = static function (int &$pos) use ($payload, $dec): string {
            $len = unpack('vlen', substr($payload, $pos, 2))['len'];
            $pos += 2;
            $raw = $len > 0 ? substr($payload, $pos, $len) : '';
            $pos += $len;
            return $dec($raw);
        };

        $msgs = [];
        if ($hdr['off_msgs'] > 0 && $hdr['msg_count'] > 0) {
            $p = $hdr['off_msgs'];
            for ($i = 0; $i < $hdr['msg_count']; $i++) {
                $flg    = ord($payload[$p++]);
                $msgId  = $readL8($p);
                $sender = $readL8($p);
                $text   = $readL16($p);
                $msgs[] = [
                    'flags'  => $flg,
                    'msg_id' => $msgId,
                    'sender' => $sender,
                    'text'   => $text,
                ];
            }
        }

        $error = null;
        if ($hdr['off_error'] > 0) {
            $p = $hdr['off_error'];
            $error = $readL16($p);
        }

        return [
            'load_addr'          => $loadAddr,
            'actual_payload_len' => $pLen,
            'header'             => $hdr,
            'messages'           => $msgs,
            'error'              => $error,
        ];
    };

    // 82h. Exact byte-for-byte match against Worked CBM2 Binary Example in docs/CBMCOMM.md §10.5
    $uiCbm2 = new \Dimx\UIc64($exPlayer);
    $uiCbm2->setEncoding('petscii');
    $uiCbm2->setMaxPayload(4096);
    $workedCbm2Wire = $uiCbm2->buildMessagesPacket([
        'player' => $exPlayer,
        'chat'   => [
            ['id' => 'm1', 'sender' => 'surfer', 'text' => 'Hi!'],
            ['id' => 'm2', 'sender' => 'guard',  'text' => 'Halt!'],
        ],
    ]);
    $expectedCbm2Hex = strtolower(str_replace([' ', "\n", "\r"], '',
        '00 8F '
        . '43 42 4D 32 01 00 00 02 02 00 31 00 10 00 00 00 '
        . '00 02 4D 31 06 53 55 52 46 45 52 03 00 C8 49 21 '
        . '00 02 4D 32 05 47 55 41 52 44 05 00 C8 41 4C 54 21'
    ));
    assertTest(strlen($workedCbm2Wire) === 51, 'Worked CBM2 example wire length is exactly 51 bytes (2B PRG + 49B payload)');
    assertTest(bin2hex($workedCbm2Wire) === $expectedCbm2Hex, 'Worked CBM2 example matches docs/CBMCOMM.md §10.5 byte-for-byte');

    // 82i. Empty inbox, error / lock-busy CBM2 states, and whole-record + first-message truncation
    $emptyCbm2 = $unpackCbm2($uiCbm2->buildMessagesPacket(['player' => $exPlayer, 'chat' => []]));
    assertTest(
        $emptyCbm2['header']['magic'] === 'CBM2'
        && $emptyCbm2['header']['status'] === \Dimx\UIc64::STATUS_OK
        && $emptyCbm2['header']['total_count'] === 0
        && $emptyCbm2['header']['msg_count'] === 0
        && $emptyCbm2['header']['off_msgs'] === 16
        && $emptyCbm2['header']['off_error'] === 0
        && $emptyCbm2['actual_payload_len'] === 16,
        'Empty inbox CBM2 packet has 16-byte payload, off_msgs=16, off_error=0, and 0 records'
    );

    $lockCbm2 = $unpackCbm2($uiCbm2->buildMessagesPacket(['player' => $exPlayer, 'lockError' => true]));
    assertTest(
        $lockCbm2['header']['status'] === \Dimx\UIc64::STATUS_LOCK_BUSY
        && $lockCbm2['header']['off_msgs'] === 0
        && $lockCbm2['header']['off_error'] === 16
        && str_contains((string)$lockCbm2['error'], 'temporarily locked'),
        'CBM2 lockError packet sets status=3 (LOCK_BUSY), off_msgs=0, and L16 error at off_error=16'
    );

    // Whole-record truncation when queue exceeds max=512
    $tenBigMsgs = [];
    for ($m = 1; $m <= 10; $m++) {
        $tenBigMsgs[] = [
            'id'     => "m_{$m}",
            'sender' => 'TownCrier',
            'text'   => "Announcement #{$m}: " . str_repeat('News ', 25), // ~145 B each
        ];
    }
    $uiCbm2->setMaxPayload(512);
    $truncCbm2 = $unpackCbm2($uiCbm2->buildMessagesPacket(['player' => $exPlayer, 'chat' => $tenBigMsgs]));
    assertTest(
        $truncCbm2['actual_payload_len'] <= 512
        && ($truncCbm2['header']['flags'] & \Dimx\UIc64::FLAG_TRUNCATED) !== 0
        && $truncCbm2['header']['total_count'] === 10
        && $truncCbm2['header']['msg_count'] > 0
        && $truncCbm2['header']['msg_count'] < 10
        && $truncCbm2['messages'][0]['msg_id'] === 'm_1',
        'CBM2 oversized queue truncates cleanly at whole-record boundary with TRUNCATED flag and msg_count < total_count'
    );

    // Oversized first message (> maxPayload) truncates text with '...'
    $giantFirstMsg = [[
        'id'     => 'm_giant',
        'sender' => 'Oracle',
        'text'   => str_repeat('Prophecy ', 100), // ~900 B > 512 B
    ]];
    $giantCbm2 = $unpackCbm2($uiCbm2->buildMessagesPacket(['player' => $exPlayer, 'chat' => $giantFirstMsg]));
    assertTest(
        $giantCbm2['actual_payload_len'] <= 512
        && ($giantCbm2['header']['flags'] & \Dimx\UIc64::FLAG_TRUNCATED) !== 0
        && $giantCbm2['header']['msg_count'] === 1
        && str_ends_with($giantCbm2['messages'][0]['text'], '...'),
        'CBM2 truncates single oversized first message text with ... within maxPayload'
    );

    // 82j. End-to-end multiplayer.php gateway CBM2 inbox flow (unauth, fetch, single-call popmsg + refresh)
    $unauthMsgsBytes = $gatewayRunner(['format' => 'c64', 'view' => 'msgs']);
    $uUnauthMsgs = $unpackCbm2($unauthMsgsBytes);
    assertTest(
        $uUnauthMsgs['header']['magic'] === 'CBM2'
        && $uUnauthMsgs['header']['status'] === \Dimx\UIc64::STATUS_LOGIN_REQUIRED
        && $uUnauthMsgs['header']['off_msgs'] === 0
        && $uUnauthMsgs['header']['off_error'] === 16
        && $uUnauthMsgs['error'] !== '',
        'GET multiplayer.php?format=c64&view=msgs without session returns CBM2 with status=2 (LOGIN_REQUIRED), off_msgs=0, off_error=16'
    );

    // Have a second player log in to the same room and send 2 chat messages to C64Hero
    $buddyLoginRaw = $gatewayRunner([
        'format'   => 'bot',
        'username' => 'ChatBuddy',
        'password' => 'buddy123',
        'cmd'      => 'login',
    ]);
    $buddyLogin = json_decode($buddyLoginRaw, true);
    $buddySid = is_array($buddyLogin) ? (string)($buddyLogin['session_id'] ?? '') : '';
    assertTest($buddySid !== '', 'Second player ChatBuddy logged in for CBM2 inbox delivery test');

    $gatewayRunner([
        'format'     => 'bot',
        'session_id' => $buddySid,
        'cmd'        => 'say',
        'param'      => '<b>Hello</b> C64Hero!',
        'target'     => '*',
    ]);
    $gatewayRunner([
        'format'     => 'bot',
        'session_id' => $buddySid,
        'cmd'        => 'say',
        'param'      => 'Second message café!',
        'target'     => '*',
    ]);

    // Verify CBM1 room turn alerts C64Hero via msg_count = 2
    $c64LookBytes = $gatewayRunner([
        'format'     => 'c64',
        'session_id' => $sid,
        'cmd'        => 'look',
    ]);
    $uC64Look = $unpackCbm($c64LookBytes);
    assertTest(
        $uC64Look['header']['magic'] === 'CBM1' && $uC64Look['header']['msg_count'] === 2,
        'CBM1 room packet reports msg_count=2 unread inbound messages'
    );

    // Fetch awaiting inbox via GET ?format=c64&view=msgs&session_id=<SID>
    // Security/UX check: ChatBuddy typed '<b>Hello</b> C64Hero!' in say, which GameEngine escaped to
    // '&lt;b&gt;Hello&lt;/b&gt; C64Hero!' — it MUST remain visible as literal '<b>Hello</b> C64Hero!' in normal color!
    $inboxBytes = $gatewayRunner([
        'format'     => 'c64',
        'view'       => 'msgs',
        'session_id' => $sid,
    ]);
    $uInbox = $unpackCbm2($inboxBytes);
    assertTest(
        $uInbox['header']['magic'] === 'CBM2'
        && $uInbox['header']['status'] === \Dimx\UIc64::STATUS_OK
        && $uInbox['header']['total_count'] === 2
        && $uInbox['header']['msg_count'] === 2
        && $uInbox['header']['off_msgs'] === 16
        && count($uInbox['messages']) === 2
        && $uInbox['messages'][0]['sender'] === 'ChatBuddy'
        && $uInbox['messages'][0]['text'] === '<b>Hello</b> C64Hero!'
        && strpbrk($uInbox['messages'][0]['text'], \Dimx\UIc64::PETSCII_COLOR_BYTES) === false
        && str_contains($uInbox['messages'][1]['text'], 'Second message cafe!'),
        'GET ?format=c64&view=msgs&session_id=<SID> preserves player-typed &lt;b&gt;...&lt;/b&gt; as literal uncolored <b>...</b> and transliterates UTF-8'
    );

    // Dismiss first message & refresh inbox in a single round-trip via cmd=popmsg&param=<msg_id>
    $firstMsgId = $uInbox['messages'][0]['msg_id'];
    $poppedBytes = $gatewayRunner([
        'format'     => 'c64',
        'view'       => 'msgs',
        'session_id' => $sid,
        'cmd'        => 'popmsg',
        'param'      => $firstMsgId,
    ]);
    $uPopped = $unpackCbm2($poppedBytes);
    assertTest(
        $uPopped['header']['magic'] === 'CBM2'
        && $uPopped['header']['status'] === \Dimx\UIc64::STATUS_OK
        && $uPopped['header']['total_count'] === 1
        && $uPopped['header']['msg_count'] === 1
        && count($uPopped['messages']) === 1
        && $uPopped['messages'][0]['msg_id'] === $uInbox['messages'][1]['msg_id'],
        'Single-round-trip GET ?format=c64&view=msgs&cmd=popmsg&param=<ID> pops message and returns updated CBM2 packet'
    );

    // 82k. Unnamed DXW LINK keeps $link->name === '' in model and resolves via Link::getName() in UIbot & UIc64
    $unnamedDxw = <<<'DXW'
WORLD
    NAME Unnamed Exit Test
    VERSION 1.0

    ROOMS
        ROOM waterfall
            NAME Waterfall
            DESCRIPTION Roaring water.
            DEFAULT
        ROOM spring
            NAME Spring
            DESCRIPTION Clear spring.
    END_ROOMS

    LINKS
        LINK link_waterfall_spring waterfall-spring W
            ATTRLIST open=0
    END_LINKS
END_WORLD
DXW;
    $loader = new \Dimx\DxwLoader();
    $dirWorld = $loader->parse($unnamedDxw);

    $loadedLink = $dirWorld->getLink('link_waterfall_spring');
    assertTest(
        $loadedLink instanceof \Dimx\Link && $loadedLink->name === '',
        "DxwLoader keeps \$link->name === '' when no NAME is defined in DXW"
    );
    assertTest(
        $loadedLink->getName('waterfall') === 'West' && $loadedLink->getName('spring') === 'East',
        "Link::getName(\$fromRoomId) resolves unnamed bidirectional link to 'West' / 'East'"
    );

    $waterfallRoom = $dirWorld->getRoom('waterfall');
    $springRoom    = $dirWorld->getRoom('spring');
    $dirPlayer     = new \Dimx\Player($dirWorld, 'Explorer', 'p_exp');
    $dirPlayer->moveTo($waterfallRoom, null, true, true);

    // Verify UIbot (InteractiveClient.php) and UIc64 both receive 'West' / 'East' automatically
    $uiBotCheck = new \Dimx\UIbot($dirPlayer);
    $botSnapW   = $uiBotCheck->buildRoomSnapshot($waterfallRoom, $dirPlayer);
    assertTest(
        ($botSnapW['exits'][0]['link_id'] ?? '') === 'link_waterfall_spring'
        && ($botSnapW['exits'][0]['name'] ?? '') === 'West',
        "UIbot exit snapshot resolves unnamed DXW link to 'West'"
    );

    $uiC64Check = new \Dimx\UIc64($dirPlayer);
    $uWaterfall = $unpackCbm($uiC64Check->buildPacket([
        'world'  => $dirWorld,
        'player' => $dirPlayer,
        'room'   => $waterfallRoom,
    ]));
    assertTest(
        count($uWaterfall['exits']) === 1
        && $uWaterfall['exits'][0]['dir'] === 'W'
        && $uWaterfall['exits'][0]['link_id'] === 'link_waterfall_spring'
        && $uWaterfall['exits'][0]['name'] === 'West',
        "UIc64 resolves unnamed DXW link to 'West' via shared model/UIbot exit snapshot"
    );

    // Opening the unnamed closed link prints 'You opened <b>West</b>.'
    $dirPlayer->actOpen($loadedLink);
    $openConsole = implode(' ', $dirPlayer->drainConsole());
    assertTest(
        str_contains($openConsole, 'You opened <b>West</b>.'),
        "Opening unnamed link prints resolved direction name ('You opened <b>West</b>.')"
    );

    // Opposite room ('spring') resolves to 'East' in both UIbot and UIc64
    $dirPlayer->moveTo($springRoom, null, true, true);
    $botSnapE = $uiBotCheck->buildRoomSnapshot($springRoom, $dirPlayer);
    $uSpring  = $unpackCbm($uiC64Check->buildPacket([
        'world'  => $dirWorld,
        'player' => $dirPlayer,
        'room'   => $springRoom,
    ]));
    assertTest(
        ($botSnapE['exits'][0]['name'] ?? '') === 'East'
        && ($uSpring['exits'][0]['name'] ?? '') === 'East',
        "Opposite side of unnamed bidirectional link resolves to 'East' in both UIbot and UIc64"
    );

    // Verify legacy serialized Link whose name was defaulted to its ID normalizes on unserialize and renders direction in UIhtml
    $legacyLink = new \Dimx\Link($dirWorld, 'w_legacy_east', 'w_legacy_east', $springRoom, $waterfallRoom, true, 'W');
    $dirWorld->addLink($legacyLink);
    assertTest(
        $legacyLink->getName('spring') === 'West' && $legacyLink->getName('waterfall') === 'East',
        "Link::getName() resolves direction relative to player room even if \$link->name equals \$link->id"
    );
    $unserializedLink = unserialize(serialize($legacyLink));
    assertTest(
        $unserializedLink instanceof \Dimx\Link && $unserializedLink->name === '',
        "Link::__wakeup() normalizes legacy serialized link name==id back to ''"
    );

    ob_start();
    $uiHtmlCheck = new \Dimx\UIhtml($dirPlayer);
    $uiHtmlCheck->render([
        'world'  => $dirWorld,
        'player' => $dirPlayer,
        'room'   => $springRoom,
    ]);
    $springHtml = ob_get_clean();
    assertTest(
        str_contains($springHtml, 'data-obj-name="East"')
        && str_contains($springHtml, 'data-obj-name="West"')
        && !str_contains($springHtml, 'data-obj-name="link_waterfall_spring"')
        && !str_contains($springHtml, 'data-obj-name="w_legacy_east"'),
        "UIhtml renders unnamed exits using their direction relative to player position, never their raw ID"
    );

    // Verify inline NAME on LINK / MLINK header line (e.g. 'LINK c1 r1-r2 S NAME cancello')
    $inlineLinkWorld = $loader->parse("WORLD\nNAME InlineLink\nROOMS\nROOM r1\nNAME R1\nROOM r2\nNAME R2\nEND_ROOMS\nLINKS\nLINK c1 r1-r2 S NAME cancello\nEND_LINKS\nEND_WORLD");
    assertTest(
        $inlineLinkWorld->getLink('c1')?->getName('r1') === 'cancello',
        "DxwLoader parses inline NAME on LINK header line ('cancello')"
    );

    // =========================================================================
    // 82l. UIvic20 (Commodore VIC-20 + 32K / BLK5, $A000 PRG Load Header, §11)
    // =========================================================================
    $savedGet = $_GET;
    $savedPost = $_POST;
    $savedServer = $_SERVER;

    $_GET = ['format' => 'vic20'];
    $_POST = [];
    unset($_SERVER['HTTP_ACCEPT'], $_SERVER['CONTENT_TYPE']);
    assertTest(\Dimx\UI::detectClientType() === 'vic20', "Detects ?format=vic20 as 'vic20'");

    $_GET = ['ui' => 'vic20'];
    assertTest(\Dimx\UI::detectClientType() === 'vic20', "Detects ?ui=vic20 as 'vic20'");

    $_GET = [];
    $_SERVER['HTTP_ACCEPT'] = 'application/x-dimy-vic20';
    assertTest(\Dimx\UI::detectClientType() === 'vic20', "Detects Accept: application/x-dimy-vic20 as 'vic20'");

    $_GET = ['format' => 'vic20'];
    $_SERVER['HTTP_ACCEPT'] = 'application/x-dimy-cbm';
    assertTest(\Dimx\UI::detectClientType() === 'vic20', "Explicit ?format=vic20 takes precedence over Accept: application/x-dimy-cbm");

    $_GET = $savedGet;
    $_POST = $savedPost;
    $_SERVER = $savedServer;

    // UIvic20 unit checks & exact payload parity with UIc64 apart from $A000 (00 A0) PRG load header
    $uiVic = new \Dimx\UIvic20($exPlayer);
    assertTest(
        $uiVic instanceof \Dimx\UIc64
        && $uiVic->getType() === 'vic20'
        && \Dimx\UIvic20::PRG_LOAD_HEADER === "\x00\xA0"
        && !$uiVic->isHtmlTolerant(),
        "UIvic20 extends UIc64, sets type='vic20', PRG_LOAD_HEADER='\\x00\\xA0' (\$A000), and disables htmlTolerant"
    );

    $uiC64Parity = new \Dimx\UIc64($exPlayer);
    $uiC64Parity->setEncoding('petscii');
    $uiVic->setEncoding('petscii');

    $c64ParityCbm1 = $uiC64Parity->buildPacket([
        'world'    => $exWorld,
        'player'   => $exPlayer,
        'room'     => $exRoom,
        'messages' => ['You arrive.'],
        'chat'     => $exPlayer->getMessages(),
    ]);
    $vicParityCbm1 = $uiVic->buildPacket([
        'world'    => $exWorld,
        'player'   => $exPlayer,
        'room'     => $exRoom,
        'messages' => ['You arrive.'],
        'chat'     => $exPlayer->getMessages(),
    ]);
    assertTest(
        substr($c64ParityCbm1, 0, 2) === "\x00\x8F"
        && substr($vicParityCbm1, 0, 2) === "\x00\xA0"
        && substr($vicParityCbm1, 2) === substr($c64ParityCbm1, 2),
        'UIvic20 CBM1 packet emits 00 A0 ($A000) PRG header and 100% identical payload bytes to UIc64 (00 8F)'
    );

    $vicMinPacket = $uiVic->buildMinimalPacket(\Dimx\UIvic20::STATUS_LOGIN_REQUIRED, 'Login please.');
    $uVicMin = $unpackCbm($vicMinPacket);
    assertTest(
        $uVicMin['load_addr'] === 0xA000
        && $uVicMin['header']['magic'] === 'CBM1'
        && $uVicMin['header']['status'] === \Dimx\UIvic20::STATUS_LOGIN_REQUIRED
        && $uVicMin['console'] === 'Login please.',
        'UIvic20::buildMinimalPacket emits $A000 PRG header and valid CBM1 minimal status packet'
    );

    $c64ParityCbm2 = $uiC64Parity->buildMessagesPacket([
        'player' => $exPlayer,
        'chat'   => [
            ['id' => 'm1', 'sender' => 'surfer', 'text' => 'Hi!'],
        ],
    ]);
    $vicParityCbm2 = $uiVic->buildMessagesPacket([
        'player' => $exPlayer,
        'chat'   => [
            ['id' => 'm1', 'sender' => 'surfer', 'text' => 'Hi!'],
        ],
    ]);
    assertTest(
        substr($c64ParityCbm2, 0, 2) === "\x00\x8F"
        && substr($vicParityCbm2, 0, 2) === "\x00\xA0"
        && substr($vicParityCbm2, 2) === substr($c64ParityCbm2, 2),
        'UIvic20 CBM2 packet emits 00 A0 ($A000) PRG header and 100% identical payload bytes to UIc64'
    );

    $vicMsgsErr = $uiVic->buildMessagesErrorPacket(\Dimx\UIvic20::STATUS_LOCK_BUSY, 'Busy');
    $uVicMsgsErr = $unpackCbm2($vicMsgsErr);
    assertTest(
        $uVicMsgsErr['load_addr'] === 0xA000
        && $uVicMsgsErr['header']['magic'] === 'CBM2'
        && $uVicMsgsErr['header']['status'] === \Dimx\UIvic20::STATUS_LOCK_BUSY,
        'UIvic20::buildMessagesErrorPacket emits $A000 PRG header'
    );

    // End-to-end multiplayer.php gateway verification for format=vic20 (§11.4 step 5)
    $vicUnauthScene = $unpackCbm($gatewayRunner(['format' => 'vic20', 'cmd' => 'look']));
    assertTest(
        $vicUnauthScene['load_addr'] === 0xA000
        && $vicUnauthScene['header']['magic'] === 'CBM1'
        && $vicUnauthScene['header']['status'] === \Dimx\UIvic20::STATUS_LOGIN_REQUIRED,
        'GET ?format=vic20&cmd=look without session returns $A000 (00 A0), CBM1, status=2 (LOGIN_REQUIRED)'
    );

    $vicUnauthMsgs = $unpackCbm2($gatewayRunner(['format' => 'vic20', 'view' => 'msgs']));
    assertTest(
        $vicUnauthMsgs['load_addr'] === 0xA000
        && $vicUnauthMsgs['header']['magic'] === 'CBM2'
        && $vicUnauthMsgs['header']['status'] === \Dimx\UIvic20::STATUS_LOGIN_REQUIRED
        && $vicUnauthMsgs['header']['off_msgs'] === 0
        && $vicUnauthMsgs['header']['off_error'] === 16,
        'GET ?format=vic20&view=msgs without session returns $A000 (00 A0), CBM2, status=2 (LOGIN_REQUIRED)'
    );

    $vicTurn = $unpackCbm($gatewayRunner([
        'format'     => 'vic20',
        'session_id' => $sid,
        'cmd'        => 'look',
    ]));
    assertTest(
        $vicTurn['load_addr'] === 0xA000
        && $vicTurn['header']['magic'] === 'CBM1'
        && $vicTurn['header']['status'] === \Dimx\UIvic20::STATUS_OK
        && is_array($vicTurn['room'])
        && $vicTurn['room']['id'] !== ''
        && is_array($vicTurn['cmds'])
        && in_array('look', $vicTurn['cmds'], true),
        'GET ?format=vic20&session_id=<SID>&cmd=look returns $A000 (00 A0), CBM1, status=0 (OK), and live room snapshot'
    );

    // Have ChatBuddy send a message to test format=vic20 CBM2 fetch + single-round-trip popmsg
    $gatewayRunner([
        'format'     => 'bot',
        'session_id' => $buddySid,
        'cmd'        => 'say',
        'param'      => 'Hello VIC-20 + 32K!',
        'target'     => '*',
    ]);

    // 1 message from 82j + 1 new message = 2 messages awaiting in inbox
    $vicInbox = $unpackCbm2($gatewayRunner([
        'format'     => 'vic20',
        'view'       => 'msgs',
        'session_id' => $sid,
    ]));
    assertTest(
        $vicInbox['load_addr'] === 0xA000
        && $vicInbox['header']['magic'] === 'CBM2'
        && $vicInbox['header']['status'] === \Dimx\UIvic20::STATUS_OK
        && $vicInbox['header']['total_count'] === 2
        && $vicInbox['header']['msg_count'] === 2
        && count($vicInbox['messages']) === 2
        && str_contains($vicInbox['messages'][1]['text'], 'Hello VIC-20 + 32K!'),
        'GET ?format=vic20&view=msgs&session_id=<SID> returns $A000 (00 A0), CBM2, and awaiting message records'
    );

    $remMsgId = $vicInbox['messages'][1]['msg_id'];
    $vicPopped = $unpackCbm2($gatewayRunner([
        'format'     => 'vic20',
        'view'       => 'msgs',
        'session_id' => $sid,
        'cmd'        => 'popmsg',
        'param'      => $remMsgId,
    ]));
    assertTest(
        $vicPopped['load_addr'] === 0xA000
        && $vicPopped['header']['magic'] === 'CBM2'
        && $vicPopped['header']['status'] === \Dimx\UIvic20::STATUS_OK
        && $vicPopped['header']['total_count'] === 1
        && $vicPopped['header']['msg_count'] === 1,
        'GET ?format=vic20&view=msgs&cmd=popmsg&param=<ID> pops message and returns updated $A000 CBM2 packet'
    );

    // Regression check: format=c64 and format=cbm still emit $8F00 (00 8F)
    $regC64 = $unpackCbm($gatewayRunner(['format' => 'c64', 'session_id' => $sid, 'cmd' => 'look']));
    $regCbm = $unpackCbm($gatewayRunner(['format' => 'cbm', 'session_id' => $sid, 'cmd' => 'look']));
    assertTest(
        $regC64['load_addr'] === 0x8F00 && $regCbm['load_addr'] === 0x8F00,
        'Regression check: format=c64 and format=cbm continue emitting $8F00 (00 8F)'
    );

    // Stateless fallback credentials check via ?format=vic20&username=...&password=...&cmd=look
    $vicFallback = $unpackCbm($gatewayRunner([
        'format'   => 'vic20',
        'username' => 'C64Hero',
        'password' => 'commodore64',
        'cmd'      => 'look',
    ]));
    assertTest(
        $vicFallback['load_addr'] === 0xA000
        && $vicFallback['header']['status'] === \Dimx\UIvic20::STATUS_OK
        && is_array($vicFallback['room'])
        && $vicFallback['room']['id'] === $vicTurn['room']['id'],
        'Stateless fallback GET ?format=vic20&username=...&password=...&cmd=look succeeds with $A000 (00 A0)'
    );

    // =========================================================================
    // 82m. HTML -> PETSCII Color Codes (C64 vs VIC-20), Anti-Spoofing & Mid-Span Truncation
    // =========================================================================
    $styleWorld = new \Dimx\World('style_cbm', 'Style Test');
    $styleRoom  = new \Dimx\Room(
        $styleWorld,
        'Styled Room',
        'styled_room',
        'A <b>bright</b> and <em>mystic</em> hall.<br><span class="ign">Quiet.</span>'
    );
    $styleWorld->addRoom($styleRoom, true);
    $stylePlayer = new \Dimx\Player($styleWorld, 'RetroTester', 'p_retro');
    $stylePlayer->moveTo($styleRoom, null, true, true);

    $uiC64Style = new \Dimx\UIc64($stylePlayer);
    $uiVicStyle = new \Dimx\UIvic20($stylePlayer);
    $uiC64Style->setEncoding('petscii');
    $uiVicStyle->setEncoding('petscii');
    $uiC64Style->setMaxPayload(4096);
    $uiVicStyle->setMaxPayload(4096);

    $mixedConsole = [
        '<b>Cris64</b> says: "&lt;b&gt;Spoof&lt;/b&gt; &amp; &lt;i&gt;fake&lt;/i&gt;"',
        '<strong>Outer <i>inner</i> bold</strong> and <i>unclosed',
    ];

    // C64 CBM1 colors: room_desc (normal=$9F Cyan, bold=$05 White, italic=$99 Light Green),
    // console (normal=$9E Yellow, bold=$05 White, italic=$99 Light Green), '"' -> '\''
    $uC64Style = $unpackCbm($uiC64Style->buildPacket([
        'world'    => $styleWorld,
        'player'   => $stylePlayer,
        'room'     => $styleRoom,
        'messages' => $mixedConsole,
        'chat'     => [],
    ]));
    assertTest(
        $uC64Style['room']['desc'] === "A \x05bright\x9F and \x99mystic\x9F hall.\nQuiet.",
        'C64 room_desc maps <b>->$05 (WHT), <em>->$99 (LGRN), restores $9F (CYN), converts <br>->CR, and strips <span>'
    );
    assertTest(
        $uC64Style['console'] === "\x05Cris64\x9E says: '<b>Spoof</b> & <i>fake</i>'\n\x05Outer \x99inner\x05 bold\x9E and \x99unclosed\x9E",
        'C64 console maps <b>/<strong>->$05, <i>->$99, restores $9E (including nested & unclosed spans), maps "->\', and keeps &lt;b&gt;...&lt;/b&gt; literal/uncolored'
    );

    // VIC-20 CBM1 colors: room_desc & console (normal=$1F Blue, bold=$90 Black, italic=$9C Purple)
    $uVicStyle = $unpackCbm($uiVicStyle->buildPacket([
        'world'    => $styleWorld,
        'player'   => $stylePlayer,
        'room'     => $styleRoom,
        'messages' => $mixedConsole,
        'chat'     => [],
    ]));
    assertTest(
        $uVicStyle['room']['desc'] === "A \x90bright\x1F and \x9Cmystic\x1F hall.\nQuiet."
        && $uVicStyle['console'] === "\x90Cris64\x1F says: '<b>Spoof</b> & <i>fake</i>'\n\x90Outer \x9Cinner\x90 bold\x1F and \x9Cunclosed\x1F",
        'VIC-20 room_desc & console map <b>/<strong>->$90 (BLK), <i>/<em>->$9C (PUR), restore $1F (BLU), and keep &lt;b&gt;...&lt;/b&gt; literal/uncolored'
    );

    // CBM2 (#msgs) colors: C64 (normal=$05 White, bold=$9E Yellow, italic=$99 Light Green) vs VIC-20 (normal=$1F Blue, bold=$90 Black, italic=$9C Purple)
    $msgInput = [
        ['id' => 'm_1', 'sender' => '<b>Guard</b>', 'text' => '<b>Halt!</b> <i>Who</i> typed &lt;b&gt;this&lt;/b&gt;?'],
    ];
    $uC64MsgsStyle = $unpackCbm2($uiC64Style->buildMessagesPacket(['player' => $stylePlayer, 'chat' => $msgInput]));
    $uVicMsgsStyle = $unpackCbm2($uiVicStyle->buildMessagesPacket(['player' => $stylePlayer, 'chat' => $msgInput]));
    assertTest(
        $uC64MsgsStyle['messages'][0]['sender'] === 'Guard'
        && $uC64MsgsStyle['messages'][0]['text'] === "\x9EHalt!\x05 \x99Who\x05 typed <b>this</b>?",
        'C64 CBM2 #msgs maps <b>->$9E (YEL), <i>->$99 (LGRN), restores $05 (WHT), keeps L8 sender color-free, and preserves &lt;b&gt;this&lt;/b&gt;'
    );
    assertTest(
        $uVicMsgsStyle['messages'][0]['sender'] === 'Guard'
        && $uVicMsgsStyle['messages'][0]['text'] === "\x90Halt!\x1F \x9CWho\x1F typed <b>this</b>?",
        'VIC-20 CBM2 #msgs maps <b>->$90 (BLK), <i>->$9C (PUR), restores $1F (BLU), and preserves &lt;b&gt;this&lt;/b&gt;'
    );

    // Error packet color restoration: C64 ($1C Red, bold=$05, italic=$9E) & VIC-20 ($1C Red, bold=$90, italic=$9C)
    $uC64ErrStyle = $unpackCbm2($uiC64Style->buildMessagesErrorPacket(\Dimx\UIc64::STATUS_ERROR, '<b>Fatal</b> <i>fault</i>'));
    $uVicErrStyle = $unpackCbm2($uiVicStyle->buildMessagesErrorPacket(\Dimx\UIvic20::STATUS_ERROR, '<b>Fatal</b> <i>fault</i>'));
    assertTest(
        $uC64ErrStyle['error'] === "\x05Fatal\x1C \x9Efault\x1C"
        && $uVicErrStyle['error'] === "\x90Fatal\x1C \x9Cfault\x1C",
        'Error packets restore $1C (RED) on closing tags for both C64 and VIC-20'
    );

    // 7-bit ASCII mode (enc=ascii): strips genuine <b>/<i> with zero PETSCII color bytes, preserves &lt;b&gt;...&lt;/b&gt; and '"'
    $uiC64Style->setEncoding('ascii');
    $uAsciiStyle = $unpackCbm($uiC64Style->buildPacket([
        'world'    => $styleWorld,
        'player'   => $stylePlayer,
        'room'     => $styleRoom,
        'messages' => $mixedConsole,
        'chat'     => [],
    ]));
    assertTest(
        $uAsciiStyle['room']['desc'] === "A bright and mystic hall.\nQuiet."
        && $uAsciiStyle['console'] === "Cris64 says: \"<b>Spoof</b> & <i>fake</i>\"\nOuter inner bold and unclosed"
        && strpbrk($uAsciiStyle['console'], \Dimx\UIc64::PETSCII_COLOR_BYTES) === false,
        'enc=ascii strips genuine <b>/<i> without PETSCII color bytes while preserving player-escaped &lt;b&gt;...&lt;/b&gt;'
    );
    $uiC64Style->setEncoding('petscii');

    // Mid-span truncation safety in truncateConsoleBytes() (Priority 1 tail-keep) and truncateDescBytes() (Priority 2 head-keep)
    $scanLastColor = static function (string $decoded, string $defaultColor): string {
        $active = $defaultColor;
        $len = strlen($decoded);
        for ($i = 0; $i < $len; $i++) {
            if (str_contains(\Dimx\UIc64::PETSCII_COLOR_BYTES, $decoded[$i])) {
                $active = $decoded[$i];
            }
        }
        return $active;
    };

    // Priority 1: console_text mid-span truncation (short room_desc so console keeps a partial mid-span tail)
    $shortDescRoom = new \Dimx\Room($styleWorld, 'Short', 'short_desc', 'Short <b>desc</b>.');
    $styleWorld->addRoom($shortDescRoom);
    $stylePlayer->moveTo($shortDescRoom, null, true, true);

    $uiC64Style->setMaxPayload(512);
    $uMidConC64 = $unpackCbm($uiC64Style->buildPacket([
        'world'    => $styleWorld,
        'player'   => $stylePlayer,
        'room'     => $shortDescRoom,
        'messages' => ['Prefix <i>' . str_repeat('ItalicConsoleWord ', 40) . '</i>'],
        'chat'     => [],
    ]));
    assertTest(
        $uMidConC64['actual_payload_len'] <= 512
        && str_starts_with($uMidConC64['console'], '...' . \Dimx\UIc64::PETSCII_LGRN)
        && $scanLastColor($uMidConC64['console'], \Dimx\UIc64::PETSCII_YEL) === \Dimx\UIc64::PETSCII_YEL,
        'C64 Priority 1 mid-span console truncation resumes italic ($99) after ... and restores normal Yellow ($9E) at end'
    );

    $uiVicStyle->setMaxPayload(512);
    $uMidConVic = $unpackCbm($uiVicStyle->buildPacket([
        'world'    => $styleWorld,
        'player'   => $stylePlayer,
        'room'     => $shortDescRoom,
        'messages' => ['Prefix <b>' . str_repeat('BoldConsoleWord ', 40) . '</b>'],
        'chat'     => [],
    ]));
    assertTest(
        $uMidConVic['actual_payload_len'] <= 512
        && str_starts_with($uMidConVic['console'], '...' . \Dimx\UIvic20::PETSCII_BLK)
        && $scanLastColor($uMidConVic['console'], \Dimx\UIvic20::PETSCII_BLU) === \Dimx\UIvic20::PETSCII_BLU,
        'VIC-20 Priority 1 mid-span console truncation resumes bold ($90) after ... and restores normal Blue ($1F) at end'
    );

    // Priority 2: room_desc mid-span truncation (long styled room_desc cut mid-span before </b>)
    $midSpanRoom = new \Dimx\Room(
        $styleWorld,
        'MidSpan',
        'mid_span',
        'Intro <b>' . str_repeat('BoldDescWord ', 60) . '</b> Outro'
    );
    $styleWorld->addRoom($midSpanRoom);
    $stylePlayer->moveTo($midSpanRoom, null, true, true);

    $uMidDescC64 = $unpackCbm($uiC64Style->buildPacket([
        'world'    => $styleWorld,
        'player'   => $stylePlayer,
        'room'     => $midSpanRoom,
        'messages' => [],
        'chat'     => [],
    ]));
    $uMidDescVic = $unpackCbm($uiVicStyle->buildPacket([
        'world'    => $styleWorld,
        'player'   => $stylePlayer,
        'room'     => $midSpanRoom,
        'messages' => [],
        'chat'     => [],
    ]));
    assertTest(
        $uMidDescC64['actual_payload_len'] <= 512
        && str_ends_with($uMidDescC64['room']['desc'], \Dimx\UIc64::PETSCII_CYN . '...')
        && $scanLastColor($uMidDescC64['room']['desc'], \Dimx\UIc64::PETSCII_CYN) === \Dimx\UIc64::PETSCII_CYN,
        'C64 Priority 2 mid-span room_desc truncation restores Cyan ($9F) right before ... within maxPayload'
    );
    assertTest(
        $uMidDescVic['actual_payload_len'] <= 512
        && str_ends_with($uMidDescVic['room']['desc'], \Dimx\UIvic20::PETSCII_BLU . '...')
        && $scanLastColor($uMidDescVic['room']['desc'], \Dimx\UIvic20::PETSCII_BLU) === \Dimx\UIvic20::PETSCII_BLU,
        'VIC-20 Priority 2 mid-span room_desc truncation restores Blue ($1F) right before ... within maxPayload'
    );

    @$pm->resetWorld('cbm_e2e_test');
    @unlink($runnerScript);
}

// =========================================================================
// 83. Multilingual I18n Support (.mo / .po loader, config language, UIhtml)
// =========================================================================
if (shouldRun(83)) {
    echo "\n83. Testing Multilingual I18n Support (config language, .mo/.po loader, GameEngine, Panel/Ctrl, UIhtml & dimy.po)...\n";
    // Helper to compile a valid GNU gettext binary .mo file in pure PHP
    $buildMoBinary = static function (array $entries, bool $bigEndian = false): string {
        ksort($entries, SORT_STRING);
        $fmt   = $bigEndian ? 'N' : 'V';
        $magic = 0x950412de;
        $count = count($entries);

        $origTableOffset  = 28;
        $transTableOffset = $origTableOffset + ($count * 8);
        $stringsOffset    = $transTableOffset + ($count * 8);

        $origOffsets  = [];
        $transOffsets = [];
        $origBlob     = '';
        $transBlob    = '';

        $cursor = $stringsOffset;
        foreach ($entries as $orig => $trans) {
            $len = strlen($orig);
            $origOffsets[] = [$len, $cursor];
            $origBlob .= $orig . "\0";
            $cursor += $len + 1;
        }
        foreach ($entries as $orig => $trans) {
            $len = strlen($trans);
            $transOffsets[] = [$len, $cursor];
            $transBlob .= $trans . "\0";
            $cursor += $len + 1;
        }

        $bin = pack("{$fmt}7", $magic, 0, $count, $origTableOffset, $transTableOffset, 0, 0);
        foreach ($origOffsets as [$len, $off]) {
            $bin .= pack("{$fmt}2", $len, $off);
        }
        foreach ($transOffsets as [$len, $off]) {
            $bin .= pack("{$fmt}2", $len, $off);
        }
        $bin .= $origBlob . $transBlob;
        return $bin;
    };

    $tmpLangDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimy_i18n_test_' . uniqid();
    @mkdir($tmpLangDir, 0777, true);

    try {
        // 1. Default base English
        \Dimx\I18n::reset();
        assertTest(\Dimx\I18n::getLocale() === 'en', 'Default I18n locale is "en"');
        assertTest(\Dimx\I18n::getHtmlLang() === 'en', 'Default HTML lang is "en"');
        assertTest(
            \Dimx\I18n::t('Could not take with me %s', 'rock') === 'Could not take with me rock',
            'Base English I18n::t() interpolates %s placeholder'
        );

        // 2. Locale normalization
        assertTest(\Dimx\I18n::normalizeLocale('IT_it') === 'it_IT', 'normalizeLocale("IT_it") => "it_IT"');
        assertTest(\Dimx\I18n::normalizeLocale('fr-fr.UTF-8') === 'fr_FR', 'normalizeLocale("fr-fr.UTF-8") => "fr_FR"');

        // 3. Little-endian .mo loading with IT_it config -> it_IT.mo resolution
        $itCatalog = [
            '' => "Content-Type: text/plain; charset=UTF-8\n",
            'Could not take with me %s' => 'Non posso portare con me %s',
            'I gave %1$s to %2$s.' => 'Ho dato %1$s a %2$s.',
            'North' => 'Nord',
            'PickUp' => 'Prendi',
            'Pick up item' => 'Raccogli un oggetto',
            'Enter the World' => 'Entra nel Mondo',
            'Play' => 'Gioca',
            'Broken %s %s' => 'Rotto %s %s %s',
        ];
        file_put_contents($tmpLangDir . DIRECTORY_SEPARATOR . 'it_IT.mo', $buildMoBinary($itCatalog, false));

        $loaded = \Dimx\I18n::load('IT_it', $tmpLangDir);
        assertTest($loaded === true, 'I18n::load("IT_it") resolves and loads it_IT.mo');
        assertTest(\Dimx\I18n::getLocale() === 'it_IT', 'Active locale normalized to "it_IT"');
        assertTest(\Dimx\I18n::getHtmlLang() === 'it-IT', 'HTML lang formatted as "it-IT"');
        assertTest(
            \Dimx\I18n::t('Could not take with me %s', 'pietra') === 'Non posso portare con me pietra',
            'Little-endian .mo translates string with %s placeholder'
        );
        assertTest(
            \Dimx\I18n::t('I gave %1$s to %2$s.', 'chiave', 'Marco') === 'Ho dato chiave a Marco.',
            'Little-endian .mo translates positional %1$s / %2$s placeholders'
        );
        assertTest(
            \Dimx\I18n::t('Untranslated fallback string') === 'Untranslated fallback string',
            'Untranslated string falls back cleanly to English msgid'
        );
        assertTest(
            \Dimx\I18n::t('Broken %s %s', 'A', 'B') === 'Broken A B',
            'Malformed format specifiers in translation safely fall back to English template'
        );

        // 4. Big-endian .mo loading
        file_put_contents(
            $tmpLangDir . DIRECTORY_SEPARATOR . 'fr_FR.mo',
            $buildMoBinary(['Done!' => 'Fait !'], true)
        );
        assertTest(\Dimx\I18n::load('fr_FR', $tmpLangDir) === true, 'Big-endian fr_FR.mo loads successfully');
        assertTest(\Dimx\I18n::t('Done!') === 'Fait !', 'Big-endian .mo translates correctly');

        // 5. .po fallback loading (when .mo is absent), multiline strings, escapes & fuzzy skipping
        $poContent = <<<'PO'
msgid ""
msgstr ""
"Content-Type: text/plain; charset=UTF-8\n"

msgid "Game saved!"
msgstr "Partita salvata!"

msgid ""
"You dropped the "
"<b>%s</b>."
msgstr ""
"Hai lasciato "
"<b>%s</b>."

#, fuzzy
msgid "Nothing happens."
msgstr "Traduzione fuzzy ignorata."

msgid "Empty translation"
msgstr ""
PO;
        file_put_contents($tmpLangDir . DIRECTORY_SEPARATOR . 'es_ES.po', $poContent);
        assertTest(\Dimx\I18n::load('es_ES', $tmpLangDir) === true, 'I18n::load("es_ES") falls back to es_ES.po when .mo is absent');
        assertTest(\Dimx\I18n::t('Game saved!') === 'Partita salvata!', '.po fallback translates simple string');
        assertTest(\Dimx\I18n::t('You dropped the <b>%s</b>.', 'spada') === 'Hai lasciato <b>spada</b>.', '.po fallback handles multiline msgid/msgstr');
        assertTest(\Dimx\I18n::t('Nothing happens.') === 'Nothing happens.', '.po fallback ignores #, fuzzy entries');
        assertTest(\Dimx\I18n::t('Empty translation') === 'Empty translation', '.po fallback ignores empty msgstr');

        // 6. End-to-end integration with GameEngine, Character, Link, Panel/Ctrl, UIhtml
        \Dimx\I18n::load('IT_it', $tmpLangDir);
        assertTest(\Dimx\Link::getExtendedDirectionName('N') === 'Nord', 'Link::getExtendedDirectionName() uses I18n');

        $panel = \Dimx\Panel::createDefaultPanel();
        $pickBtn = $panel->getButton('pick');
        $pickHtml = $pickBtn ? $pickBtn->toHtml() : '';
        assertTest(
            str_contains($pickHtml, 'Prendi') && str_contains($pickHtml, 'Raccogli un oggetto'),
            'Ctrl::toHtml() translates default Panel button caption and tooltip at render time'
        );

        $wI18n = new \Dimx\World('i18n_test', 'TestWorld');
        $rI18n = new \Dimx\Room($wI18n, 'r1', 'Room 1');
        $wI18n->addRoom($rI18n);
        $pI18n = new \Dimx\Player($wI18n, 'p1', 'Tester');
        $wI18n->addPlayer($pI18n);
        $rI18n->addObject($pI18n);
        $heavyItem = new \Dimx\Item($wI18n, 'pietra', 'rock');
        $heavyItem->pickable = false;
        $wI18n->addItem($heavyItem);
        $rI18n->addObject($heavyItem);
        $pI18n->actPick($heavyItem);
        assertTest(
            in_array('Non posso portare con me pietra', $pI18n->clientConsole, true),
            'Character::actPick() displays translated message when locale is active'
        );

        $uiHtml = new \Dimx\UIhtml();
        ob_start();
        $uiHtml->renderLogin(null, null, null);
        $loginOut = ob_get_clean();
        assertTest(
            str_contains($loginOut, 'lang="it-IT"') && str_contains($loginOut, 'Entra nel Mondo') && str_contains($loginOut, '>Gioca<'),
            'UIhtml::renderLogin() outputs translated HTML lang and login labels'
        );
        assertTest(
            str_contains($loginOut, 'href="multiplayer.php?view=hof"') && str_contains($loginOut, 'Hall of Fame'),
            'UIhtml::renderLogin() includes bottom-left Hall of Fame button'
        );
        assertTest(
            str_contains($loginOut, 'href="multiplayer.php?view=players&amp;format=extended"') && str_contains($loginOut, '&#x1F464;') && str_contains($loginOut, 'title="'),
            'UIhtml::renderLogin() includes centered who\'s there? extended players button'
        );

        // 7. Verify shipped php/lang/dimy.po sample template
        $samplePoPath = __DIR__ . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'dimy.po';
        assertTest(is_file($samplePoPath), 'Sample template php/lang/dimy.po exists');
        $sampleRaw = (string)@file_get_contents($samplePoPath);
        assertTest(
            str_contains($sampleRaw, 'msgid "Could not take with me %s"')
            && str_contains($sampleRaw, 'msgid "PickUp"')
            && str_contains($sampleRaw, 'msgid "Enter the World"'),
            'php/lang/dimy.po contains core gameplay, Panel, and UIhtml entries'
        );
        $parsedTemplate = \Dimx\I18n::parsePoFile($samplePoPath);
        assertTest(
            is_array($parsedTemplate) && count($parsedTemplate) === 0,
            'php/lang/dimy.po parses cleanly as an untranslated template (all msgstr empty)'
        );
    } finally {
        \Dimx\I18n::reset();
        foreach (['it_IT.mo', 'fr_FR.mo', 'es_ES.po'] as $f) {
            @unlink($tmpLangDir . DIRECTORY_SEPARATOR . $f);
        }
        @rmdir($tmpLangDir);
    }
}

if (shouldRun(84)) {
    $secPm = new \Dimx\PersistenceManager([], sys_get_temp_dir());
    $secEngine = new \Dimx\GameEngine($secPm, 'sec84_escape', null);
    $secWorld = new \Dimx\World('sec84_escape', 'EscapeWorld');
    $secRoom = new \Dimx\Room($secWorld, 'Hall', 'r1');
    $secWorld->addRoom($secRoom);

    $pAlice = new \Dimx\Player($secWorld, 'Alice', 'p_alice');
    $pBob   = new \Dimx\Player($secWorld, 'Bob', 'p_bob');
    $secWorld->addPlayer($pAlice);
    $secWorld->addPlayer($pBob);
    $secRoom->addObject($pAlice);
    $secRoom->addObject($pBob);

    // Attach an onHear handler on the room that echoes $TARGET back via Display
    $onHearEv = new \Dimx\Event('r1.onHear', 'EVENT');
    $onHearEv->actions = 'Display $AGENT, "HEARD:" & $TARGET';
    $secWorld->events['r1.onHear'] = $onHearEv;

    // 1. Aloud say with HTML tags + apostrophe
    $pAlice->clientConsole = [];
    $pBob->messagesQueue = [];
    $secWorld->chatQueue = [];
    $secEngine->executeCommandAction($secWorld, $pAlice, 'say', "<b>Ciao</b> <script>alert(1)</script> l'oste", '*');

    $aliceConsole = implode("\n", $pAlice->clientConsole);
    assertTest(
        str_contains($aliceConsole, "- &lt;b&gt;Ciao&lt;/b&gt; &lt;script&gt;alert(1)&lt;/script&gt; l'oste"),
        'Aloud say escapes HTML tags on speaker console while preserving apostrophes'
    );
    assertTest(
        !str_contains($aliceConsole, '<b>Ciao</b>') && !str_contains($aliceConsole, '<script>'),
        'Aloud say does not leave raw HTML tags on speaker console'
    );
    assertTest(
        str_contains($aliceConsole, "HEARD:&lt;b&gt;Ciao&lt;/b&gt; &lt;script&gt;alert(1)&lt;/script&gt; l'oste"),
        'onHear receives escaped $TARGET so echoed text cannot inject raw HTML'
    );
    $bobChatTexts = array_map(static fn($m) => (string)($m['text'] ?? ''), $pBob->messagesQueue);
    assertTest(
        count($bobChatTexts) === 1
        && $bobChatTexts[0] === "&lt;b&gt;Ciao&lt;/b&gt; &lt;script&gt;alert(1)&lt;/script&gt; l'oste",
        'Aloud say escapes HTML tags in delivered #msgs chat message'
    );
    assertTest(
        !empty($secWorld->chatQueue)
        && $secWorld->chatQueue[0]['text'] === "&lt;b&gt;Ciao&lt;/b&gt; &lt;script&gt;alert(1)&lt;/script&gt; l'oste",
        'Aloud say escapes HTML tags in world chatQueue'
    );

    // 2. Directed say to another player with HTML tag
    $pAlice->clientConsole = [];
    $pBob->clientConsole = [];
    $pBob->messagesQueue = [];
    $secEngine->executeCommandAction($secWorld, $pAlice, 'say', '<img src=x onerror=alert(1)>', 'Bob');

    $aliceDirected = implode("\n", $pAlice->clientConsole);
    $bobDirected   = implode("\n", $pBob->clientConsole);
    assertTest(
        str_contains($aliceDirected, '&lt;img src=x onerror=alert(1)&gt;') && !str_contains($aliceDirected, '<img '),
        'Directed say escapes HTML on speaker console'
    );
    assertTest(
        str_contains($bobDirected, '&lt;img src=x onerror=alert(1)&gt;') && !str_contains($bobDirected, '<img '),
        'Directed say escapes HTML on recipient console'
    );
    $bobDirectedChat = $pBob->messagesQueue[0]['text'] ?? '';
    assertTest(
        $bobDirectedChat === '@Bob: &lt;img src=x onerror=alert(1)&gt;',
        'Directed say escapes HTML in recipient #msgs chat message'
    );

    // 3. Unknown command with HTML is escaped on console
    $pAlice->clientConsole = [];
    $secEngine->executeCommandAction($secWorld, $pAlice, '<svg onload=alert(1)>', '', '');
    $unknownConsole = implode("\n", $pAlice->clientConsole);
    assertTest(
        str_contains($unknownConsole, '&lt;svg onload=alert(1)&gt;') && !str_contains($unknownConsole, '<svg'),
        'Unknown command escapes HTML tags before echoing to console'
    );

    // 4. Author/script postChatMessage still preserves legitimate .dxw HTML
    $pBob->messagesQueue = [];
    $secWorld->postChatMessage('Merlino', 'La corona è stata lasciata in <b>sala del trono</b>.', 'Bob', 'r1');
    assertTest(
        ($pBob->messagesQueue[0]['text'] ?? '') === 'La corona è stata lasciata in <b>sala del trono</b>.',
        'Script-originated postChatMessage preserves legitimate .dxw HTML markup'
    );

    // 5. Looking at a character formats Situation in <em>...</em> and attributes as attr: <b>value</b>
    $pBob->setProperty('Health', 85);
    $pBob->setProperty('Class', 'Warrior');
    $pAlice->clientConsole = [];
    $secEngine->executeCommandAction($secWorld, $pAlice, 'look', 'p_bob', '');
    $lookCharConsole = implode("\n", $pAlice->drainConsole());
    $expectedSitHeader = '<em>' . \Dimx\I18n::t('Situation') . '</em>';
    assertTest(
        str_contains($lookCharConsole, $expectedSitHeader . "\nHealth: <b>85</b>\nClass: <b>Warrior</b>"),
        'Looking at character prints <em>Situation</em> and each attribute as attr: <b>value</b>'
    );
}

// -------------------------------------------------------------
// Test 85: UIbot / UIjson CORS Headers & OPTIONS Preflight Handling
// -------------------------------------------------------------
if (shouldRun(85)) {
    echo "\n85. Testing UIbot / UIjson CORS Headers & OPTIONS Preflight Handling (204 No Content, No Session Leak, Cookie-less JSON Body Flow)...\n";

    $corsWorldId = 'test_cors_w2_' . bin2hex(random_bytes(3));
    $corsWorldFile = realpath(__DIR__ . '/../docs/dxw-examples/world2.dxw') ?: (__DIR__ . '/../docs/dxw-examples/world2.dxw');
    $multiplayerScript = realpath(__DIR__ . '/multiplayer.php') ?: (__DIR__ . '/multiplayer.php');
    $phpCgiBin = is_file('C:\\xampp\\php\\php-cgi.exe') ? 'C:\\xampp\\php\\php-cgi.exe' : 'php-cgi';

    /**
     * Execute multiplayer.php through php-cgi so real HTTP headers, status codes,
     * and php://input JSON payloads are exercised end-to-end.
     *
     * @param string $method
     * @param string $queryString
     * @param string $rawBody
     * @param array<string, string> $httpHeaders
     * @return array{status: int, headers: array<string, string>, raw_headers: string, body: string}
     */
    $runCgiRequest = static function (
        string $method,
        string $queryString = '',
        string $rawBody = '',
        array $httpHeaders = []
    ) use ($phpCgiBin, $multiplayerScript, $corsWorldId, $corsWorldFile): array {
        $env = array_merge($_ENV, [
            'REDIRECT_STATUS' => '200',
            'GATEWAY_INTERFACE' => 'CGI/1.1',
            'SCRIPT_FILENAME' => $multiplayerScript,
            'SCRIPT_NAME'     => '/multiplayer.php',
            'REQUEST_URI'     => '/multiplayer.php' . ($queryString !== '' ? '?' . $queryString : ''),
            'REQUEST_METHOD'  => $method,
            'QUERY_STRING'    => $queryString,
            'CONTENT_LENGTH'  => (string)strlen($rawBody),
            'DIMX_WORLD_ID'   => $corsWorldId,
            'DIMX_WORLD_FILE' => $corsWorldFile,
            'SystemRoot'      => getenv('SystemRoot') ?: 'C:\\Windows',
            'TEMP'            => sys_get_temp_dir(),
            'TMP'             => sys_get_temp_dir(),
        ]);

        foreach ($httpHeaders as $hName => $hVal) {
            $upper = strtoupper(str_replace('-', '_', $hName));
            if ($upper === 'CONTENT_TYPE') {
                $env['CONTENT_TYPE'] = $hVal;
            } else {
                $env['HTTP_' . $upper] = $hVal;
            }
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open([$phpCgiBin], $descriptors, $pipes, __DIR__, $env);
        $rawOut = '';
        if (is_resource($proc)) {
            if ($rawBody !== '') {
                fwrite($pipes[0], $rawBody);
            }
            fclose($pipes[0]);
            $rawOut = (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
        }

        $parts = preg_split("/\r?\n\r?\n/", $rawOut, 2);
        $rawHdr = $parts[0] ?? '';
        $body   = $parts[1] ?? '';

        $status = 200;
        $headers = [];
        foreach (preg_split("/\r?\n/", $rawHdr) ?: [] as $line) {
            if (stripos($line, 'Status:') === 0) {
                if (preg_match('/Status:\s*(\d+)/i', $line, $m)) {
                    $status = (int)$m[1];
                }
            } elseif (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $headers[strtolower(trim($k))] = trim($v);
            }
        }

        return [
            'status'      => $status,
            'headers'     => $headers,
            'raw_headers' => $rawHdr,
            'body'        => $body,
        ];
    };

    try {
        // 85a: Browser OPTIONS preflight (no body, no Content-Type, Accept: */*, Origin: https://preview.lovable.app)
        $preflight = $runCgiRequest('OPTIONS', '', '', [
            'Origin'                         => 'https://preview.lovable.app',
            'Accept'                         => '*/*',
            'Access-Control-Request-Method'  => 'POST',
            'Access-Control-Request-Headers' => 'content-type, accept',
        ]);

        assertTest($preflight['status'] === 204, "OPTIONS preflight returns HTTP 204 No Content (got {$preflight['status']})");
        assertTest(trim($preflight['body']) === '', 'OPTIONS preflight returns an empty body (does NOT render HTML login page)');
        assertTest(
            ($preflight['headers']['access-control-allow-origin'] ?? '') === '*',
            'OPTIONS preflight emits Access-Control-Allow-Origin: *'
        );
        assertTest(
            str_contains($preflight['headers']['access-control-allow-methods'] ?? '', 'POST')
            && str_contains($preflight['headers']['access-control-allow-methods'] ?? '', 'GET')
            && str_contains($preflight['headers']['access-control-allow-methods'] ?? '', 'OPTIONS'),
            'OPTIONS preflight emits Access-Control-Allow-Methods including POST, GET, OPTIONS'
        );
        assertTest(
            stripos($preflight['headers']['access-control-allow-headers'] ?? '', 'Content-Type') !== false
            && stripos($preflight['headers']['access-control-allow-headers'] ?? '', 'Accept') !== false
            && stripos($preflight['headers']['access-control-allow-headers'] ?? '', 'X-Session-ID') !== false,
            'OPTIONS preflight emits Access-Control-Allow-Headers including Content-Type, Accept, X-Session-ID'
        );
        assertTest(
            !isset($preflight['headers']['set-cookie']),
            'OPTIONS preflight exits before session_start() and does not leak orphan PHPSESSID cookies'
        );

        // 85b: Unauthenticated cross-origin POST (401 login_required) emits CORS headers + session_id
        $unauthResp = $runCgiRequest(
            'POST',
            '',
            json_encode(['cmd' => 'look']),
            [
                'Origin'       => 'https://preview.lovable.app',
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ]
        );
        $unauthJson = json_decode($unauthResp['body'], true);
        assertTest($unauthResp['status'] === 401, "Unauthenticated UIbot POST returns HTTP 401 (got {$unauthResp['status']})");
        assertTest(
            ($unauthResp['headers']['access-control-allow-origin'] ?? '') === '*',
            'Unauthenticated 401 UIbot POST emits Access-Control-Allow-Origin: *'
        );
        assertTest(
            is_array($unauthJson)
            && ($unauthJson['status'] ?? '') === 'login_required'
            && !empty($unauthJson['session_id']),
            'Unauthenticated 401 UIbot POST returns valid JSON with login_required and session_id'
        );

        // 85c: Cross-origin cookie-less UIbot login + subsequent turn using JSON body session_id
        $mobileUser = 'MobileApp_' . bin2hex(random_bytes(3));
        $loginResp = $runCgiRequest(
            'POST',
            '',
            json_encode([
                'cmd'      => 'login',
                'username' => $mobileUser,
                'password' => 'appSecret123',
            ]),
            [
                'Origin'       => 'http://localhost:8081',
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ]
        );
        $loginJson = json_decode($loginResp['body'], true);
        $sid = (string)($loginJson['session_id'] ?? '');

        assertTest($loginResp['status'] === 200, 'Authenticated UIbot login POST returns HTTP 200');
        assertTest(
            ($loginResp['headers']['access-control-allow-origin'] ?? '') === '*',
            'Authenticated UIbot login POST emits Access-Control-Allow-Origin: *'
        );
        assertTest(
            is_array($loginJson) && ($loginJson['success'] ?? false) === true && $sid !== '',
            'Authenticated UIbot login returns success:true and non-empty session_id'
        );

        // Follow-up command WITHOUT Cookie header, passing only session_id in JSON body (browser CORS mode)
        $lookResp = $runCgiRequest(
            'POST',
            '',
            json_encode([
                'session_id' => $sid,
                'cmd'        => 'look',
            ]),
            [
                'Origin'       => 'http://localhost:8081',
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ]
        );
        $lookJson = json_decode($lookResp['body'], true);
        assertTest(
            $lookResp['status'] === 200
            && ($lookResp['headers']['access-control-allow-origin'] ?? '') === '*'
            && is_array($lookJson)
            && ($lookJson['status'] ?? '') === 'ok'
            && isset($lookJson['room']['id']),
            'Cookie-less cross-origin UIbot turn via JSON session_id succeeds with CORS header and room snapshot'
        );

        // 85d: Auxiliary JSON views (view=msgs, view=players&format=json, view=hof&format=json) emit CORS headers
        // Also inject a script-level HTML message (<a href...>) into the player's inbox and verify htmlTolerant=false strips it on both turn response and GET ?view=msgs
        $wCheck = $pm->loadWorld($corsWorldId);
        if ($wCheck instanceof \Dimx\World) {
            $mobPl = $wCheck->getPlayerByName($mobileUser);
            if ($mobPl instanceof \Dimx\Player) {
                $mobPl->deliverMessage('SYS', 'Visit <a href="https://www.dimensionex.net">DimensioneX</a> now!');
                $pm->saveWorld($wCheck);
            }
        }

        $msgsResp = $runCgiRequest('GET', 'view=msgs&session_id=' . urlencode($sid), '', [
            'Origin' => 'http://localhost:8081',
            'Accept' => 'application/json',
        ]);
        $msgsJson = json_decode($msgsResp['body'], true);
        assertTest(
            ($msgsResp['headers']['access-control-allow-origin'] ?? '') === '*'
            && is_array($msgsJson)
            && ($msgsJson['ok'] ?? false) === true,
            'Cross-origin GET ?view=msgs&session_id=... emits Access-Control-Allow-Origin: * and returns JSON'
        );
        $polledTexts = array_map(static fn($m) => (string)($m['text'] ?? ''), $msgsJson['messages'] ?? []);
        assertTest(
            in_array('Visit DimensioneX now!', $polledTexts, true)
            && !str_contains($msgsResp['body'], '<a href='),
            'GET ?view=msgs with Accept: application/json on UIbot session (htmlTolerant=false) strips <a href...> tags'
        );

        // Regression guard: browser fetch() POST (form-urlencoded + Accept: */*) on the SAME session MUST return HTML, never JSON
        $browserFetchResp = $runCgiRequest(
            'POST',
            'session_id=' . urlencode($sid),
            'cmd=look',
            [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept'       => '*/*',
            ]
        );
        assertTest(
            $browserFetchResp['status'] === 200
            && str_contains($browserFetchResp['body'], '<!DOCTYPE html>')
            && !str_starts_with(ltrim($browserFetchResp['body']), '{'),
            'Browser fetch() POST with Accept: */* ALWAYS returns HTML (never JSON) even on a session marked dimx_is_bot'
        );

        $turnMsgsResp = $runCgiRequest(
            'POST',
            '',
            json_encode([
                'session_id'    => $sid,
                'cmd'           => 'look',
                'html_tolerant' => false,
            ]),
            [
                'Origin'       => 'http://localhost:8081',
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
            ]
        );
        $turnMsgsJson = json_decode($turnMsgsResp['body'], true);
        $turnTexts = array_map(static fn($m) => (string)($m['text'] ?? ''), $turnMsgsJson['msgs'] ?? []);
        assertTest(
            in_array('Visit DimensioneX now!', $turnTexts, true)
            && !str_contains($turnMsgsResp['body'], '<a href='),
            'UIbot turn payload with html_tolerant=false strips <a href...> tags from msgs'
        );

        $playersResp = $runCgiRequest('GET', 'view=players&format=json', '', [
            'Origin' => 'http://localhost:8081',
            'Accept' => 'application/json',
        ]);
        assertTest(
            ($playersResp['headers']['access-control-allow-origin'] ?? '') === '*',
            'Cross-origin GET ?view=players&format=json emits Access-Control-Allow-Origin: *'
        );

        // 85e: Standard UIhtml browser request does NOT emit Access-Control-Allow-Origin: *
        $htmlResp = $runCgiRequest('GET', '', '', [
            'Accept' => 'text/html,application/xhtml+xml',
        ]);
        assertTest(
            !isset($htmlResp['headers']['access-control-allow-origin'])
            && str_contains($htmlResp['body'], '<!DOCTYPE html>'),
            'Standard UIhtml response does NOT emit Access-Control-Allow-Origin: *'
        );
    } finally {
        if (isset($pm)) {
            @$pm->resetWorld($corsWorldId);
        }
    }
}

// =========================================================================
// 86. WORLD CHARTS Attribute & view=charts (Tabbed Saved Player Rankings)
// =========================================================================
if (shouldRun(86)) {
    echo "\n=== 86. WORLD CHARTS Attribute & view=charts ===\n";

    $chartsWorldId = 'test_charts_' . bin2hex(random_bytes(4));
    $dxwContent = <<<DXW
WORLD
    NAME       Charts Test World
    VERSION    1.2
    CHARTS     Score, Uccisioni, Livello
    ROOMS
        ROOM r1
            NAME        Lobby
            DESCRIPTION Test lobby.
            ATTRLIST    DEFAULT=1
    END_ROOMS
END_WORLD
DXW;

    $loader = new \Dimx\DxwLoader();
    $cWorld = $loader->parse($dxwContent, 'test_charts.dxw');
    $cWorld->id = $chartsWorldId;

    // 86a. DxwLoader parses WORLD CHARTS attribute
    assertTest($cWorld->charts === 'Score, Uccisioni, Livello', 'DxwLoader sets World::$charts from WORLD CHARTS directive');
    assertTest($cWorld->getProperty('CHARTS') === 'Score, Uccisioni, Livello', 'DxwLoader sets WORLD CHARTS property');
    assertTest(
        $cWorld->getChartAttributes() === ['Score', 'Uccisioni', 'Livello'],
        'World::getChartAttributes() returns trimmed ordered attribute list'
    );

    // 86b. PersistenceManager::getCharts() queries saved players and sorts highest to smallest
    $tmpChartsDir = sys_get_temp_dir() . '/dimx_charts_test_' . bin2hex(random_bytes(4));
    $tmpPm = new \Dimx\PersistenceManager([], $tmpChartsDir);
    $r1 = $cWorld->getRoom('r1');

    $p1 = new \Dimx\Player($cWorld, 'Alice', 'p_alice');
    $p1->score = 250;
    $p1->setProperty('Score', 250);
    $p1->setProperty('Uccisioni', 42);
    $p1->setProperty('Livello', 12);
    if ($r1) { $p1->move($r1); }
    $tmpPm->savePlayer($p1);

    $p2 = new \Dimx\Player($cWorld, 'Bob', 'p_bob');
    $p2->score = 1200;
    $p2->setProperty('Score', 1200);
    $p2->setProperty('uccisioni', 9); // lowercase key test
    $p2->setProperty('Livello', 28);
    if ($r1) { $p2->move($r1); }
    $tmpPm->savePlayer($p2);

    $p3 = new \Dimx\Player($cWorld, 'Charlie', 'p_charlie');
    $p3->score = 30;
    $p3->setProperty('Score', 30);
    $p3->setProperty('Uccisioni', 150);
    // Charlie has no Livello attribute
    if ($r1) { $p3->move($r1); }
    $tmpPm->savePlayer($p3);

    $chartsData = $tmpPm->getCharts($chartsWorldId, $cWorld->getChartAttributes());
    assertTest(
        array_keys($chartsData) === ['Score', 'Uccisioni', 'Livello'],
        'getCharts() returns one table per configured attribute in declared order'
    );
    assertTest(
        count($chartsData['Score']) === 3
        && $chartsData['Score'][0]['name'] === 'Bob' && (int)$chartsData['Score'][0]['value'] === 1200
        && $chartsData['Score'][1]['name'] === 'Alice' && (int)$chartsData['Score'][1]['value'] === 250
        && $chartsData['Score'][2]['name'] === 'Charlie' && (int)$chartsData['Score'][2]['value'] === 30,
        'Score chart sorts numerically highest to smallest (Bob 1200 > Alice 250 > Charlie 30)'
    );
    assertTest(
        count($chartsData['Uccisioni']) === 3
        && $chartsData['Uccisioni'][0]['name'] === 'Charlie' && (int)$chartsData['Uccisioni'][0]['value'] === 150
        && $chartsData['Uccisioni'][1]['name'] === 'Alice' && (int)$chartsData['Uccisioni'][1]['value'] === 42
        && $chartsData['Uccisioni'][2]['name'] === 'Bob' && (int)$chartsData['Uccisioni'][2]['value'] === 9,
        'Uccisioni chart matches case-insensitively and sorts highest to smallest'
    );
    assertTest(
        count($chartsData['Livello']) === 2
        && $chartsData['Livello'][0]['name'] === 'Bob' && (int)$chartsData['Livello'][0]['value'] === 28
        && $chartsData['Livello'][1]['name'] === 'Alice' && (int)$chartsData['Livello'][1]['value'] === 12,
        'Livello chart omits players without the attribute and sorts highest to smallest'
    );

    // 86c. UIhtml::renderCharts() outputs tabbed tables + Back to game button
    $uiHtml = new \Dimx\UIhtml($p1);
    ob_start();
    $uiHtml->renderCharts($cWorld, $chartsData);
    $chartsHtml = ob_get_clean();

    assertTest(
        str_contains($chartsHtml, 'role="tablist"')
        && str_contains($chartsHtml, 'dimxShowChartTab(0)')
        && str_contains($chartsHtml, 'dimxShowChartTab(1)')
        && str_contains($chartsHtml, 'dimxShowChartTab(2)'),
        'UIhtml::renderCharts() renders a tabbed structure with one tab per attribute'
    );
    assertTest(
        str_contains($chartsHtml, 'id="chart-panel-0"')
        && str_contains($chartsHtml, 'id="chart-panel-1"')
        && str_contains($chartsHtml, 'id="chart-panel-2"')
        && str_contains($chartsHtml, 'Score')
        && str_contains($chartsHtml, 'Uccisioni')
        && str_contains($chartsHtml, 'Livello'),
        'UIhtml::renderCharts() renders one tab panel and table per attribute'
    );
    assertTest(
        strpos($chartsHtml, '<b>Bob</b>') !== false
        && strpos($chartsHtml, '<b>Alice</b>') !== false
        && strpos($chartsHtml, '<b>Bob</b>') < strpos($chartsHtml, '<b>Alice</b>'),
        'UIhtml::renderCharts() displays players in highest-to-smallest order'
    );
    assertTest(
        str_contains($chartsHtml, 'href="multiplayer.php"'),
        'UIhtml::renderCharts() includes Return/Back to game button under the table'
    );

    // 86d. UIhtml::renderLogin() shows Charts button only when WORLD CHARTS is defined
    ob_start();
    $uiHtml->renderLogin();
    $loginWithCharts = ob_get_clean();
    assertTest(
        str_contains($loginWithCharts, 'href="multiplayer.php?view=charts"'),
        'UIhtml::renderLogin() renders Charts button when WORLD CHARTS is configured'
    );

    $noChartsWorld = new \Dimx\World('no_charts_w', 'No Charts World');
    $pNoCharts = new \Dimx\Player($noChartsWorld, 'Tester', 'p_test');
    $uiHtmlNoCharts = new \Dimx\UIhtml($pNoCharts);
    ob_start();
    $uiHtmlNoCharts->renderLogin();
    $loginWithoutCharts = ob_get_clean();
    assertTest(
        !str_contains($loginWithoutCharts, 'href="multiplayer.php?view=charts"'),
        'UIhtml::renderLogin() omits Charts button when WORLD CHARTS is not defined'
    );

    // 86e. UIjson::renderCharts() returns structured JSON payload
    $uiJson = new \Dimx\UIjson();
    ob_start();
    $uiJson->renderCharts($cWorld, $chartsData);
    $chartsJsonRaw = ob_get_clean();
    $chartsJson = json_decode($chartsJsonRaw, true);
    assertTest(
        is_array($chartsJson)
        && ($chartsJson['success'] ?? false) === true
        && ($chartsJson['view'] ?? '') === 'charts'
        && ($chartsJson['attributes'] ?? []) === ['Score', 'Uccisioni', 'Livello']
        && ($chartsJson['charts']['Score'][0]['name'] ?? '') === 'Bob',
        'UIjson::renderCharts() emits valid JSON with view=charts and sorted charts'
    );

    // 86f. UIhtml::renderHof() uses unified Back to game button & responsive mobile cell layout
    ob_start();
    $uiHtml->renderHof($cWorld, [[
        'created_at'    => '2026-12-21 15:00:00',
        'player_name'   => 'Bob',
        'world_version' => '1.2',
        'message'       => 'Completed the quest!',
    ]]);
    $hofHtml = ob_get_clean();
    assertTest(
        str_contains($hofHtml, 'class="dimx-back-btn"')
        && str_contains($chartsHtml, 'class="dimx-back-btn"')
        && str_contains($hofHtml, 'name="viewport"')
        && str_contains($hofHtml, 'class="hof-table"')
        && str_contains($hofHtml, 'class="hof-msg"')
        && str_contains($hofHtml, 'grid-column:1 / -1'),
        'UIhtml::renderHof() shares unified dimx-back-btn with Charts and stacks Message under first 3 cells on mobile'
    );

    foreach (glob($tmpChartsDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpChartsDir);
}

// =========================================================================
// 87. Native containsType() & getContainedType() Built-ins & Redefinition Guard
// =========================================================================
if (shouldRun(87)) {
    echo "\n=== 87. Native containsType() & getContainedType() Built-ins & Redefinition Guard ===\n";

    $ctWorld = new \Dimx\World('test_ct_world', 'ContainsType Test World');
    $ctRoom  = new \Dimx\Room($ctWorld, 'Throne Room', 'throne', 'A grand hall.');
    $ctWorld->addRoom($ctRoom);

    $ctPlayer = new \Dimx\Player($ctWorld, 'Hero', 'p_hero');
    $ctWorld->addPlayer($ctPlayer);
    $ctPlayer->move($ctRoom);

    $ctNpc = new \Dimx\Character($ctWorld, 'Guard', 'npc_guard', 'A royal guard.');
    $ctNpc->setProperty('type', '14');
    $ctWorld->addCharacter($ctNpc);
    $ctNpc->move($ctRoom);

    // Direct item on player
    $potion1 = new \Dimx\Item($ctWorld, 'Small Potion', 'pot1', 'Heals 5.', null, 'type=bottle.potion,pickable=1');
    $ctWorld->addItem($potion1);
    $potion1->move($ctPlayer);

    $potion2 = new \Dimx\Item($ctWorld, 'Big Potion', 'pot2', 'Heals 10.', null, 'type=bottle.potion.super,pickable=1');
    $ctWorld->addItem($potion2);
    $potion2->move($ctPlayer);

    // Nested items: player -> backpack -> pouch -> garlic
    $backpack = new \Dimx\Item($ctWorld, 'Backpack', 'bag1', 'Leather bag.', null, 'type=container.bag,pickable=1');
    $ctWorld->addItem($backpack);
    $backpack->move($ctPlayer);

    $pouch = new \Dimx\Item($ctWorld, 'Herb Pouch', 'pouch1', 'Small pouch.', null, 'type=container.pouch,pickable=1');
    $ctWorld->addItem($pouch);
    $pouch->move($backpack);

    $garlic = new \Dimx\Item($ctWorld, 'Garlic Clove', 'garlic1', 'Repels vampires.', null, 'type=garlic.fresh,pickable=1');
    $ctWorld->addItem($garlic);
    $garlic->move($pouch);

    // Crown in room
    $crown = new \Dimx\Item($ctWorld, 'Royal Crown', 'crown1', 'The crown.', null, 'type=crown,pickable=1');
    $ctWorld->addItem($crown);
    $crown->move($ctRoom);

    $runner87 = new \Dimx\ActionsRunner($ctWorld, $ctRoom, $ctPlayer, $ctNpc);

    // 87a. containsType direct & optional recursive parameter
    $runner87->run('Dim hasPot2Args = containsType($AGENT, "bottle.potion")');
    $runner87->run('Dim hasBottlePrefix = ContainsType($AGENT, "BOTTLE", false)');
    $runner87->run('Dim hasGarlicDirect = containsType($AGENT, "garlic")');
    $runner87->run('Dim hasGarlicFalse = containsType($AGENT, "garlic", false)');
    $runner87->run('Dim hasGarlicRec = containsType($AGENT, "garlic", true)');
    $runner87->run('Dim hasCrownWorld = containsType($WORLD, "crown")');
    $runner87->run('Dim hasNpcInRoom = containsType($OWNER, "14", false)');
    $runner87->run('Dim nonExistentCont = containsType("money", $AGENT, false)');
    $runner87->run('Dim emptyTypeCheck = containsType($AGENT, "")');

    assertTest($runner87->getLocalVar('hasPot2Args') === true, 'containsType($AGENT, "bottle.potion") returns true (2-arg form)');
    assertTest($runner87->getLocalVar('hasBottlePrefix') === true, 'ContainsType is case-insensitive and matches type prefix "BOTTLE"');
    assertTest($runner87->getLocalVar('hasGarlicDirect') === false, 'containsType($AGENT, "garlic") defaults to recursive=false (does not look inside bags)');
    assertTest($runner87->getLocalVar('hasGarlicFalse') === false, 'containsType($AGENT, "garlic", false) returns false for nested garlic');
    assertTest($runner87->getLocalVar('hasGarlicRec') === true, 'containsType($AGENT, "garlic", true) finds garlic 2 levels deep inside backpack -> pouch');
    assertTest($runner87->getLocalVar('hasCrownWorld') === true, 'containsType($WORLD, "crown") finds crown in $WORLD');
    assertTest($runner87->getLocalVar('hasNpcInRoom') === true, 'containsType(room, "14", false) matches character type in room');
    assertTest($runner87->getLocalVar('nonExistentCont') === false, 'containsType("money", $AGENT, false) safely returns false when container ID does not exist');
    assertTest($runner87->getLocalVar('emptyTypeCheck') === false, 'containsType($AGENT, "") returns false for empty type');

    // Note: room contains hero (a Player, not an Item) who carries backpack -> pouch -> garlic;
    // matching getItemsIn(room), recursive item search on room does NOT descend into characters' inventories
    $runner87->run('Dim roomHasPlayerGarlic = containsType(throne, "garlic", true)');
    assertTest($runner87->getLocalVar('roomHasPlayerGarlic') === false, 'containsType(room, "garlic", true) only recurses into contained Items (not Characters), matching SmallBasic');

    // Move backpack to floor of throne room -> now containsType(throne, "garlic", true) IS true
    $backpack->move($ctRoom);
    $runner87->run('Dim roomHasBagGarlic = containsType(throne, "garlic", true)');
    assertTest($runner87->getLocalVar('roomHasBagGarlic') === true, 'containsType(room, "garlic", true) finds garlic inside bag placed in room');

    // 87b. getContainedType returns first match or null
    $runner87->run('Dim firstPot = getContainedType($AGENT, "bottle.potion")');
    $runner87->run('Dim worldCrown = getContainedType($WORLD, "crown")');
    $runner87->run('Dim missingItem = getContainedType($AGENT, "amulet.invis")');
    $runner87->run('Dim nullTypeItem = getContainedType($AGENT, $AGENT.nonExistentProp)');

    assertTest($runner87->getLocalVar('firstPot') === $potion1, 'getContainedType($AGENT, "bottle.potion") returns first matching Item (pot1)');
    assertTest($runner87->getLocalVar('worldCrown') === $crown, 'getContainedType($WORLD, "crown") returns crown Item from $WORLD');
    assertTest($runner87->getLocalVar('missingItem') === null, 'getContainedType returns null when no matching type is found');
    assertTest($runner87->getLocalVar('nullTypeItem') === null, 'getContainedType returns null when type evaluates to null/empty');

    // 87c. Redefining built-in functions in SmallBasic triggers an error
    $loader87 = new \Dimx\DxwLoader();

    $caughtContains = null;
    try {
        $loader87->parse("WORLD\nNAME DupTest1\nSCRIPTS\nFunction containsType(c, t, r)\nReturn true\nEnd_Function\nEND_SCRIPTS\nEND_WORLD", 'dup_ct.dxw');
    } catch (\Throwable $e) {
        $caughtContains = $e->getMessage();
    }
    assertTest(
        $caughtContains !== null
        && stripos($caughtContains, 'containsType') !== false
        && stripos($caughtContains, 'already exists') !== false
        && str_contains($caughtContains, 'dup_ct.dxw'),
        'Redefining Function containsType in .dxw triggers built-in function already exists error (' . ($caughtContains ?? 'none') . ')'
    );

    $caughtGetCont = null;
    try {
        $loader87->parse("WORLD\nNAME DupTest2\nSCRIPTS\nFunction GetContainedType(c, t)\nReturn null\nEnd_Function\nEND_SCRIPTS\nEND_WORLD", 'dup_gct.dxw');
    } catch (\Throwable $e) {
        $caughtGetCont = $e->getMessage();
    }
    assertTest(
        $caughtGetCont !== null
        && stripos($caughtGetCont, 'GetContainedType') !== false
        && stripos($caughtGetCont, 'already exists') !== false,
        'Redefining Function GetContainedType (case-insensitive) in .dxw triggers built-in function already exists error'
    );

    $caughtConsole = null;
    try {
        $loader87->loadScriptCode($ctWorld, "Sub Abs(x)\nPrint x\nEnd_Sub", 'console');
    } catch (\Throwable $e) {
        $caughtConsole = $e->getMessage();
    }
    assertTest(
        $caughtConsole !== null
        && stripos($caughtConsole, 'Abs') !== false
        && stripos($caughtConsole, 'already exists') !== false,
        'Redefining built-in function via loadScriptCode (console) also triggers error'
    );

    // Custom non-builtin functions and qualified object events remain valid
    $validWorld = $loader87->parse("WORLD\nNAME ValidTest\nITEMS\nITEM box1\nNAME Box\nEND_ITEMS\nSCRIPTS\nFunction containsSubtype(c, t, r)\nReturn false\nEnd_Function\nEVENT box1.onOpen\nReturn true\nEnd_EVENT\nEND_SCRIPTS\nEND_WORLD", 'valid_ct.dxw');
    assertTest(
        $validWorld->getEvent('containsSubtype') !== null && $validWorld->getEvent('box1.onOpen') !== null,
        'Non-builtin custom functions (e.g. containsSubtype) and qualified object events load normally'
    );

    // 87d. Native getCharactersByName(container, name) (case-insensitive, room / $WORLD / set, redefinition guard)
    $ctRoom2 = new \Dimx\Room($ctWorld, 'Market Square', 'market', 'Busy market.');
    $ctWorld->addRoom($ctRoom2);

    $villager1 = new \Dimx\Character($ctWorld, 'un popolano', 'vil1', 'Villager 1.');
    $ctWorld->addCharacter($villager1);
    $villager1->move($ctRoom);

    $villager2 = new \Dimx\Character($ctWorld, 'Un Popolano', 'vil2', 'Villager 2.');
    $ctWorld->addCharacter($villager2);
    $villager2->move($ctRoom2);

    $runner87->run('Dim worldVillagers = getCharactersByName($WORLD, "UN POPOLANO")');
    $runner87->run('Dim throneVillagers = getCharactersByName(throne, "un popolano")');
    $runner87->run('Dim heroSet = getCharactersByName(throne, "hErO")');
    $runner87->run('Dim missingChars = getCharactersByName($WORLD, "Morubar")');
    $runner87->run('Dim roomSet = NewSet()');
    $runner87->run('roomSet("throne") = throne');
    $runner87->run('roomSet("market") = market');
    $runner87->run('Dim multiRoomVillagers = getCharactersByName(roomSet, "un popolano")');

    $wv = $runner87->getLocalVar('worldVillagers');
    $tv = $runner87->getLocalVar('throneVillagers');
    $hs = $runner87->getLocalVar('heroSet');
    $mc = $runner87->getLocalVar('missingChars');
    $mrv = $runner87->getLocalVar('multiRoomVillagers');

    assertTest(
        is_array($wv) && count($wv) === 2 && isset($wv['vil1'], $wv['vil2']),
        'getCharactersByName($WORLD, "UN POPOLANO") finds both NPCs across rooms case-insensitively'
    );
    assertTest(
        is_array($tv) && count($tv) === 1 && ($tv['vil1'] ?? null) === $villager1,
        'getCharactersByName(throne, "un popolano") scopes search to the specified room'
    );
    assertTest(
        is_array($hs) && count($hs) === 1 && ($hs['p_hero'] ?? null) === $ctPlayer,
        'getCharactersByName matches connected Player characters case-insensitively and keys by player id'
    );
    assertTest(
        is_array($mc) && count($mc) === 0,
        'getCharactersByName returns empty set when no character matches'
    );
    assertTest(
        is_array($mrv) && count($mrv) === 2 && isset($mrv['vil1'], $mrv['vil2']),
        'getCharactersByName accepts a SET of rooms as container'
    );

    $caughtGcbn = null;
    try {
        $loader87->parse("WORLD\nNAME DupTest3\nSCRIPTS\nFunction getCharactersByName(c, n)\nReturn null\nEnd_Function\nEND_SCRIPTS\nEND_WORLD", 'dup_gcbn.dxw');
    } catch (\Throwable $e) {
        $caughtGcbn = $e->getMessage();
    }
    assertTest(
        $caughtGcbn !== null
        && stripos($caughtGcbn, 'getCharactersByName') !== false
        && stripos($caughtGcbn, 'already exists') !== false,
        'Redefining Function getCharactersByName in .dxw triggers built-in function already exists error'
    );

    // 87e. getItemsIn(container [, excludeType]) with string, SET, and ARRAY exclusions
    $coins = new \Dimx\Item($ctWorld, 'Gold Coins', 'coins1', 'Shiny coins.', null, 'type=money,pickable=1');
    $ctWorld->addItem($coins);
    $coins->move($ctPlayer);

    $scroll = new \Dimx\Item($ctWorld, 'Hint Scroll', 'scr1', 'Helpful hints.', null, 'type=scroll.hints,pickable=1');
    $ctWorld->addItem($scroll);
    $scroll->move($ctPlayer);

    $sword = new \Dimx\Item($ctWorld, 'Iron Sword', 'swd1', 'Sharp blade.', null, 'type=weapon.02.sword,pickable=1');
    $ctWorld->addItem($sword);
    $sword->move($ctPlayer);

    // Player currently holds: pot1 (bottle.potion), pot2 (bottle.potion.super), coins1 (money), scr1 (scroll.hints), swd1 (weapon.02.sword)
    $runner87->run('Dim allItems = getItemsIn($AGENT)');
    $runner87->run('Dim noMoney = getItemsIn($AGENT, "money")');
    $runner87->run('Dim noBottlePrefix = getItemsIn($AGENT, "BOTTLE")');
    $runner87->run('Dim exclSet = NewSet("money,bottle,scroll.hints")');
    $runner87->run('Dim onlyWeaponViaSet = getItemsIn($AGENT, exclSet)');
    $runner87->run('Dim onlyWeaponInlineSet = getItemsIn($AGENT, NewSet("money,bottle,scroll"))');
    $runner87->run('Dim onlyWeaponViaArray = getItemsIn($AGENT, NewArray("money, bottle, scroll.hints"))');

    $allIt   = $runner87->getLocalVar('allItems');
    $noMon   = $runner87->getLocalVar('noMoney');
    $noBot   = $runner87->getLocalVar('noBottlePrefix');
    $onlySet = $runner87->getLocalVar('onlyWeaponViaSet');
    $onlyInl = $runner87->getLocalVar('onlyWeaponInlineSet');
    $onlyArr = $runner87->getLocalVar('onlyWeaponViaArray');

    assertTest(
        is_array($allIt) && count($allIt) === 5,
        '1-arg getItemsIn($AGENT) returns all 5 carried items unchanged'
    );
    assertTest(
        is_array($noMon) && count($noMon) === 4 && !isset($noMon['coins1']),
        'getItemsIn($AGENT, "money") excludes money item in native PHP'
    );
    assertTest(
        is_array($noBot) && count($noBot) === 3 && !isset($noBot['pot1']) && !isset($noBot['pot2']),
        'getItemsIn($AGENT, "BOTTLE") case-insensitively excludes all bottle.* subtypes'
    );
    assertTest(
        is_array($onlySet) && count($onlySet) === 1 && isset($onlySet['swd1']),
        'getItemsIn($AGENT, exclSet) accepts a SET variable of excluded types'
    );
    assertTest(
        is_array($onlyInl) && count($onlyInl) === 1 && isset($onlyInl['swd1']),
        'getItemsIn($AGENT, NewSet("money,bottle,scroll")) accepts an inline NewSet() of excluded type prefixes'
    );
    assertTest(
        is_array($onlyArr) && count($onlyArr) === 1 && isset($onlyArr['swd1']),
        'getItemsIn($AGENT, NewArray("money, bottle, scroll.hints")) accepts an ARRAY of excluded types'
    );
}

// =========================================================================
// 88. Built-in profile Command & onProfile Event
// =========================================================================
if (shouldRun(88)) {
    echo "\n=== 88. Built-in profile Command & onProfile Event ===\n";

    // 1. Default and Chat panels include 'profile' button
    $defPan88 = \Dimx\Panel::createDefaultPanel();
    $chatPan88 = \Dimx\Panel::createChatPanel();
    assertTest(
        $defPan88->getButton('profile') !== null && $defPan88->getButton('profile')?->event === 'onProfile',
        "Panel::createDefaultPanel() includes 'profile' button bound to 'onProfile'"
    );
    assertTest(
        $chatPan88->getButton('profile') !== null && $chatPan88->isCommandAllowed('profile'),
        "Panel::createChatPanel() includes and allows 'profile' command"
    );

    // 2. Short 'BUTTON profile' in custom .dxw PANEL inherits from default panel
    $dxw88 = <<<'DXW'
WORLD
    NAME ProfileTestWorld
    GUI
        PANEL default
            BUTTON profile
            BUTTON save
            BUTTON logout
    END_GUI
    ROOMS
        ROOM hall DEFAULT
            NAME Grand Hall
    END_ROOMS
END_WORLD
DXW;
    $tmpDxw88 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_profile_test_' . uniqid() . '.dxw';
    file_put_contents($tmpDxw88, $dxw88);
    $loader88 = new \Dimx\DxwLoader();
    $w88 = $loader88->load($tmpDxw88, 'w88_profile');
    @unlink($tmpDxw88);

    assertTest(
        $w88->defaultPanel !== null && $w88->defaultPanel->getButton('profile')?->caption === 'Profile',
        "Short 'BUTTON profile' in .dxw PANEL inherits caption and definition from base default panel"
    );

    $pm88 = new \Dimx\PersistenceManager([], sys_get_temp_dir());
    $eng88 = new \Dimx\GameEngine($pm88, 'w88_profile', null);

    $room88 = $w88->getRoom('hall');
    $p88 = new \Dimx\Player($w88, 'CrisProfile', 'p_cris88');
    $w88->addPlayer($p88);
    $p88->move($room88);
    $p88->setPanel($w88->defaultPanel);

    $amulet88 = new \Dimx\Item($w88, 'Amulet', 'amu88', 'Shiny amulet.');
    $w88->addItem($amulet88);
    $amulet88->move($p88);
    $p88->drainConsole();

    // 3. Built-in 'profile' without onProfile event: keeps location & inventory unchanged and outputs form mockup
    $eng88->executeCommandAction($w88, $p88, 'profile', '', '');
    $outNoEvent = $p88->drainConsole();
    assertTest(
        $p88->container === $room88 && isset($p88->contents['amu88']) && count($p88->contents) === 1,
        "'profile' command does not change player location or inventory"
    );
    assertTest(
        count($outNoEvent) === 1
        && str_contains($outNoEvent[0], 'Profile Settings')
        && str_contains($outNoEvent[0], 'CrisProfile')
        && str_contains($outNoEvent[0], 'Change Password')
        && str_contains($outNoEvent[0], 'Delete Profile'),
        "'profile' without onProfile outputs built-in [Profile Settings] form mockup (Change Password & Delete Profile)"
    );

    // 4. With EVENT onProfile returning a non-empty string: verifies $OWNER=player, $AGENT=player, $TARGET=null and prepends return string
    $loader88->loadScriptCode($w88, <<<'SB'
EVENT onProfile
    Dim targetState = "not_null"
    If $TARGET = null
        targetState = "is_null"
    End_If
    Return "<div class='custom-checkup'>Owner=" & $OWNER.name & "|Agent=" & $AGENT.name & "|Target=" & targetState & "</div>"
END_EVENT
SB, 'inline_onprofile_return.dxl');

    $eng88->executeCommandAction($w88, $p88, 'profile', '', '');
    $outWithReturn = $p88->drainConsole();
    assertTest(
        count($outWithReturn) === 2
        && $outWithReturn[0] === "<div class='custom-checkup'>Owner=CrisProfile|Agent=CrisProfile|Target=is_null</div>"
        && str_contains($outWithReturn[1], 'Profile Settings'),
        "EVENT onProfile receives \$OWNER=player, \$AGENT=player, \$TARGET=null and its returned string is outputted prior to built-in Profile Settings"
    );

    // 5. With EVENT onProfile returning null or empty string (or using Print without Return): no spurious '1' or empty console entry
    unset($w88->events['onProfile']);
    $loader88->loadScriptCode($w88, <<<'SB'
EVENT onProfile
    Print "<fieldset><legend>Equipaggiamento</legend>Spada</fieldset>"
END_EVENT
SB, 'inline_onprofile_print.dxl');

    $eng88->executeCommandAction($w88, $p88, 'profile', '', '');
    $outWithPrint = $p88->drainConsole();
    assertTest(
        count($outWithPrint) === 2
        && $outWithPrint[0] === '<fieldset><legend>Equipaggiamento</legend>Spada</fieldset>'
        && str_contains($outWithPrint[1], 'Profile Settings'),
        "EVENT onProfile using Print without explicit Return outputs printed content prior to Profile Settings without emitting default '1'"
    );

    unset($w88->events['onProfile']);
    $loader88->loadScriptCode($w88, <<<'SB'
EVENT onProfile
    Return ""
END_EVENT
SB, 'inline_onprofile_empty.dxl');

    $eng88->executeCommandAction($w88, $p88, 'profile', '', '');
    $outWithEmpty = $p88->drainConsole();
    assertTest(
        count($outWithEmpty) === 1 && str_contains($outWithEmpty[0], 'Profile Settings'),
        "EVENT onProfile returning empty string outputs only built-in Profile Settings"
    );

    // 6. Reserved commands protection: profile, chgpass, delacct, saveprof
    assertTest(
        \Dimx\GameEngine::getReservedCommands() === ['profile', 'chgpass', 'delacct', 'saveprof']
        && \Dimx\GameEngine::isReservedCommand('profile')
        && \Dimx\GameEngine::isReservedCommand('CHGPASS')
        && \Dimx\GameEngine::isReservedCommand('DelAcct')
        && \Dimx\GameEngine::isReservedCommand('SaveProf')
        && !\Dimx\GameEngine::isReservedCommand('attack'),
        "GameEngine::RESERVED_COMMANDS protects profile, chgpass, delacct, saveprof case-insensitively"
    );

    // 6a. BUTTON profile may customize caption/tooltip/icon as long as onProfile is not overridden; overriding event or defining chgpass/delacct throws error
    $customProfileDxw = "WORLD\n  NAME CustomProfileBtn\n  GUI\n    PANEL default\n      BUTTON profile,\"Info\",\"Profilo\"\n        ICON paninfo.gif\n  END_GUI\n  ROOMS\n    ROOM r1 DEFAULT\n      NAME R1\n  END_ROOMS\nEND_WORLD\n";
    $tmpCustomProf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_custom_prof_' . uniqid() . '.dxw';
    file_put_contents($tmpCustomProf, $customProfileDxw);
    $wCustomProf = $loader88->load($tmpCustomProf, 'custom_prof_w');
    @unlink($tmpCustomProf);
    $profBtnCustom = $wCustomProf->defaultPanel?->getButton('profile');
    assertTest(
        $profBtnCustom !== null
        && $profBtnCustom->caption === 'Info'
        && $profBtnCustom->tooltip === 'Profilo'
        && $profBtnCustom->icon === 'paninfo.gif'
        && $profBtnCustom->event === 'onProfile',
        "PANEL 'BUTTON profile,\"Info\",\"Profilo\"' with 'ICON paninfo.gif' is allowed and preserves event='onProfile'"
    );

    $panelRedefCases = [
        'BUTTON profile, "Info", "Profilo", mySub'  => 'profile',
        'BUTTON profile, "Info", "Profilo", , O'    => 'profile',
        'BUTTON chgpass, "Pass", "Pass", mySub'     => 'chgpass',
        'BUTTON chgpass, "Pass", "Pass"'            => 'chgpass',
        'CMD delacct, "Del", "Del", mySub'          => 'delacct',
        'BUTTON chgpass'                            => 'chgpass',
        'CMD delacct'                               => 'delacct',
    ];
    foreach ($panelRedefCases as $badDirective => $expectedCmd) {
        $badDxw = "WORLD\n  NAME BadPanel\n  GUI\n    PANEL default\n      {$badDirective}\n  END_GUI\n  ROOMS\n    ROOM r1 DEFAULT\n      NAME R1\n  END_ROOMS\nEND_WORLD\n";
        $tmpBad = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_bad_panel_' . uniqid() . '.dxw';
        file_put_contents($tmpBad, $badDxw);
        $caughtErr = '';
        try {
            $loader88->load($tmpBad, 'bad_panel_w');
        } catch (\RuntimeException $e) {
            $caughtErr = $e->getMessage();
        } finally {
            @unlink($tmpBad);
        }
        assertTest(
            str_contains($caughtErr, "Command '{$expectedCmd}' is reserved by the game engine"),
            "PANEL '{$badDirective}' is rejected at load time as reserved command"
        );
    }

    // 6b. Redefining reserved commands via GUI HOOKS throws error and logs during GameEngine::loadOrSeedWorld()
    foreach (['profile', 'chgpass', 'delacct'] as $resHookCmd) {
        $badHookDxw = "WORLD\n  NAME BadHook\n  GUI\n    HOOKS viewitem=doView,{$resHookCmd}=hackSub\n  END_GUI\n  ROOMS\n    ROOM r1 DEFAULT\n      NAME R1\n  END_ROOMS\nEND_WORLD\n";
        $tmpHookDxw = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_bad_hook_' . $resHookCmd . '_' . uniqid() . '.dxw';
        $tmpLogDir  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_hook_log_' . uniqid();
        @mkdir($tmpLogDir, 0777, true);
        file_put_contents($tmpHookDxw, $badHookDxw);

        $pmHook = new \Dimx\PersistenceManager([], $tmpLogDir);
        $engHook = new class($pmHook, 'w_bad_hook_' . $resHookCmd, $tmpHookDxw, '', ['debugTo' => 'none']) extends \Dimx\GameEngine {
            /** @var array<int, string> */
            public array $capturedLogs = [];
            public function log(mixed $message): void
            {
                $this->capturedLogs[] = (string)$message;
            }
        };
        $engHook->loadOrSeedWorld();
        $logContents = implode("\n", $engHook->capturedLogs);

        // Clean up temp files
        @unlink($tmpHookDxw);
        foreach (glob($tmpLogDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmpLogDir);

        assertTest(
            str_contains($logContents, 'ERROR: Failed loading world')
            && str_contains($logContents, "Command '{$resHookCmd}' is reserved by the game engine and cannot be redefined in HOOKS"),
            "GUI HOOKS redefining '{$resHookCmd}' logs an error during game loading"
        );
    }

    // 6c. Runtime $WORLD.hooks assignment and EVENT cmd_<reserved> are also rejected
    $w88->log = [];
    $w88->setProperty('hooks', 'viewitem=doView,ChgPass=hackPass,DELACCT=hackDel');
    $runtimeLogJoined = implode("\n", $w88->log);
    assertTest(
        $w88->getHookEvent('viewitem') === 'doView'
        && $w88->getHookEvent('chgpass') === null
        && $w88->getHookEvent('delacct') === null
        && str_contains($runtimeLogJoined, "Command 'ChgPass' is reserved by the game engine and cannot be redefined in HOOKS")
        && str_contains($runtimeLogJoined, "Command 'DELACCT' is reserved by the game engine and cannot be redefined in HOOKS"),
        "Runtime \$WORLD.hooks assignment logs errors and strips reserved commands while preserving valid hooks"
    );

    foreach (['cmd_profile', 'cmd_chgpass', 'cmd_delacct'] as $badCmdEvt) {
        $cmdEvtErr = '';
        try {
            $loader88->loadScriptCode($w88, "EVENT {$badCmdEvt}\n  Print \"hacked\"\nEND_EVENT", 'bad_cmd_evt.dxl');
        } catch (\RuntimeException $e) {
            $cmdEvtErr = $e->getMessage();
        }
        assertTest(
            str_contains($cmdEvtErr, 'is reserved by the game engine and cannot be redefined'),
            "Script '{$badCmdEvt}' is rejected as a reserved engine command"
        );
    }

    // 7. Change Password ('chgpass') form markup, validation, persistence update, and log masking
    $tmpPassDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_chgpass_' . uniqid();
    @mkdir($tmpPassDir, 0777, true);
    $pmPass = new \Dimx\PersistenceManager([], $tmpPassDir);
    $engPass = new class($pmPass, 'w88_chgpass', null, '', ['debugTo' => 'none']) extends \Dimx\GameEngine {
        /** @var array<int, string> */
        public array $capturedLogs = [];
        public function log(mixed $message): void
        {
            $this->capturedLogs[] = (string)$message;
        }
    };

    $authInit = $pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'OldSecret123', false);
    assertTest(!empty($authInit['success']) && !empty($authInit['created']), "Created test account 'CrisPass' with initial password");

    $wPass = $engPass->loadOrSeedWorld();
    $pPass = $engPass->ensurePlayer($wPass, 'CrisPass', null, (int)($authInit['numeric_id'] ?? 1), false, true);
    $startRoomPass = $pPass->container;
    $gemPass = new \Dimx\Item($wPass, 'Ruby', 'ruby_pass', 'Red gem.');
    $wPass->addItem($gemPass);
    $gemPass->move($pPass);
    $pPass->drainConsole();

    // 7a. Profile form HTML passes cmd=chgpass / cmd=delacct, confirmation dialog, and active password inputs
    $engPass->executeCommandAction($wPass, $pPass, 'profile', '', '');
    $profFormHtml = implode("\n", $pPass->drainConsole());
    $profFormDecoded = html_entity_decode($profFormHtml, ENT_QUOTES, 'UTF-8');
    assertTest(
        str_contains($profFormHtml, 'id="form_chgpass"')
        && str_contains($profFormHtml, 'name="cmd" value="chgpass"')
        && str_contains($profFormHtml, 'sendCmd(c,\'\',\'\',this)')
        && str_contains($profFormHtml, 'name="current_password"')
        && str_contains($profFormHtml, 'name="new_password"')
        && str_contains($profFormHtml, 'name="confirm_password"')
        && str_contains($profFormHtml, 'id="btn_chgpass"')
        && str_contains($profFormHtml, 'id="btn_delacct"')
        && str_contains($profFormDecoded, 'Your account cannot be recovered after deletion. Are you sure?')
        && str_contains($profFormDecoded, "this.form.cmd.value='delacct'"),
        "Profile form renders live #form_chgpass with chgpass and delacct buttons plus confirmation prompt"
    );

    // 7b. Missing fields rejected and form re-displayed
    $engPass->executeCommandAction($wPass, $pPass, 'chgpass', '', '', 'scene', [
        'current_password' => 'OldSecret123',
        'new_password'     => '',
        'confirm_password' => '',
    ]);
    $outMissing = implode("\n", $pPass->drainConsole());
    assertTest(
        str_contains($outMissing, 'Please fill in all password fields.')
        && str_contains($outMissing, 'id="form_chgpass"'),
        "chgpass rejects empty password fields and re-renders the form"
    );

    // 7c. Mismatched confirmation rejected without modifying stored password
    $engPass->executeCommandAction($wPass, $pPass, 'chgpass', '', '', 'scene', [
        'current_password' => 'OldSecret123',
        'new_password'     => 'NewSecret456',
        'confirm_password' => 'TypoSecret999',
    ]);
    $outMismatch = implode("\n", $pPass->drainConsole());
    assertTest(
        str_contains($outMismatch, 'New password and confirmation do not match.')
        && !empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'OldSecret123')['success']),
        "chgpass rejects mismatched confirmation and keeps original password intact"
    );

    // 7d. Wrong current_password rejected
    $engPass->executeCommandAction($wPass, $pPass, 'chgpass', '', '', 'scene', [
        'current_password' => 'WrongOldPass',
        'new_password'     => 'NewSecret456',
        'confirm_password' => 'NewSecret456',
    ]);
    $outWrongCur = implode("\n", $pPass->drainConsole());
    assertTest(
        str_contains($outWrongCur, 'Current password is incorrect.')
        && !empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'OldSecret123')['success']),
        "chgpass rejects wrong current_password and keeps original password intact"
    );

    // 7e. Valid chgpass updates password, keeps player location & inventory, survives subsequent 'save', and masks logs
    $pmPass->saveWorld($wPass);
    $resChg = $engPass->processCommand(
        'CrisPass',
        'chgpass',
        '',
        '',
        null,
        (int)($authInit['numeric_id'] ?? 1),
        false,
        false,
        $pPass->id,
        null,
        null,
        null,
        'scene',
        [
            'cmd'              => 'chgpass',
            'current_password' => 'OldSecret123',
            'new_password'     => 'NewSecret456',
            'confirm_password' => 'NewSecret456',
        ]
    );
    $chgMsgs = implode("\n", $resChg['messages'] ?? []);
    assertTest(
        str_contains($chgMsgs, 'Password changed successfully.'),
        "Valid chgpass via processCommand outputs 'Password changed successfully.'"
    );
    $afterPlayer = $resChg['player'];
    assertTest(
        $afterPlayer instanceof \Dimx\Player
        && $afterPlayer->container?->id === $startRoomPass?->id
        && isset($afterPlayer->contents['ruby_pass']),
        "Valid chgpass preserves player room location and inventory"
    );
    assertTest(
        empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'OldSecret123')['success'])
        && !empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'NewSecret456')['success']),
        "Old password no longer authenticates and new password authenticates immediately"
    );

    // Subsequent 'save' must NOT overwrite the updated password with stale in-memory password
    $pmPass->savePlayer($afterPlayer);
    assertTest(
        !empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'NewSecret456')['success']),
        "Subsequent savePlayer() preserves the newly changed password hash"
    );

    // API/arg0/arg1 invocation also masks passwords in debug logs and echoed response fields
    $engPass->capturedLogs = [];
    $resApiChg = $engPass->processCommand(
        'CrisPass',
        'chgpass',
        'NewSecret456',
        'ApiSecret789',
        null,
        (int)($authInit['numeric_id'] ?? 1),
        false,
        false,
        $afterPlayer->id
    );
    $joinedPassLogs = implode("\n", $engPass->capturedLogs);
    assertTest(
        !str_contains($joinedPassLogs, 'NewSecret456')
        && !str_contains($joinedPassLogs, 'ApiSecret789')
        && $resApiChg['arg0'] === '***'
        && $resApiChg['arg1'] === '***'
        && !empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'ApiSecret789')['success']),
        "API arg0/arg1 chgpass updates password while masking plaintext secrets in debug logs and response payload"
    );

    // 8. Connection requirement for both 'chgpass' and 'delacct' + Delete Profile ('delacct') & EVENT onDeleteAccount
    // 8a. Disconnected / cold login-request ($isNewLogin=true) cannot execute chgpass or delacct
    $resColdChg = $engPass->processCommand(
        'CrisPass',
        'chgpass',
        'ApiSecret789',
        'HackedPass',
        null,
        (int)($authInit['numeric_id'] ?? 1),
        false,
        true,
        null
    );
    $resColdDel = $engPass->processCommand(
        'CrisPass',
        'delacct',
        'ApiSecret789',
        '',
        null,
        (int)($authInit['numeric_id'] ?? 1),
        false,
        true,
        null
    );
    assertTest(
        !empty($resColdChg['login_error'])
        && str_contains((string)$resColdChg['login_error'], 'You must be connected to manage your account.')
        && !empty($resColdDel['login_error'])
        && str_contains((string)$resColdDel['login_error'], 'You must be connected to manage your account.')
        && !empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'ApiSecret789')['success']),
        "Cold/unconnected requests for 'chgpass' and 'delacct' are refused without altering or deleting the account"
    );

    // 8b. Pruned / disconnected session (player no longer in $world->players) cannot execute chgpass or delacct
    $wDisconn = $engPass->loadOrSeedWorld(false);
    $liveCris = $wDisconn->getPlayerByName('CrisPass');
    if ($liveCris !== null) {
        $wDisconn->removePlayer($liveCris);
        $pmPass->saveWorld($wDisconn);
    }
    $resStaleChg = $engPass->processCommand('CrisPass', 'chgpass', 'ApiSecret789', 'ShouldFail', null, (int)($authInit['numeric_id'] ?? 1), false, false, 'p_stale_id');
    $resStaleDel = $engPass->processCommand('CrisPass', 'delacct', 'ApiSecret789', '', null, (int)($authInit['numeric_id'] ?? 1), false, false, 'p_stale_id');
    $wAfterStale = $engPass->loadOrSeedWorld(false);
    assertTest(
        !empty($resStaleChg['login_error'])
        && !empty($resStaleDel['login_error'])
        && $wAfterStale->getPlayerByName('CrisPass') === null
        && !empty($pmPass->authenticateOrCreatePlayer('w88_chgpass', 'CrisPass', 'ApiSecret789')['success']),
        "Disconnected/pruned session cannot execute 'chgpass' or 'delacct' and is not silently respawned into the world"
    );

    // Reconnect CrisPass cleanly to test delacct flow
    $wDel = $engPass->loadOrSeedWorld(false);
    $pDel = $engPass->ensurePlayer($wDel, 'CrisPass', null, (int)($authInit['numeric_id'] ?? 1), false, true);
    $roomDel = $pDel->getRoom();
    $crownDel = new \Dimx\Item($wDel, 'Crown', 'crown_del', 'Royal crown.');
    $wDel->addItem($crownDel);
    $crownDel->move($pDel);

    $bystanderDel = new \Dimx\Player($wDel, 'Witness', 'p_witness88');
    $wDel->addPlayer($bystanderDel);
    if ($roomDel !== null) {
        $bystanderDel->move($roomDel);
    }
    $bystanderDel->drainConsole();
    $pDel->drainConsole();

    // Seed game-managed setting + queued engine command + EVENT onDeleteAccount cleanup script
    $pmPass->saveSetting('w88_chgpass', 'CrisPass_bank', '5000');
    $pmPass->queueCommand('w88_chgpass', 'CrisPass', 'refresh!scene');
    $loader88->loadScriptCode($wDel, <<<'SB'
EVENT onDeleteAccount
    Dim tNull = "no"
    If $TARGET = null
        tNull = "yes"
    End_If
    $WORLD.deletedAudit = $OWNER.name & "|" & $AGENT.name & "|" & tNull
    SaveSetting $OWNER.name & "_bank", ""
END_EVENT
SB, 'inline_ondeleteaccount.dxl');
    $pmPass->saveWorld($wDel);

    // 8c. delacct without current_password writes required notice on console and keeps account intact
    $resDelNoPass = $engPass->processCommand(
        'CrisPass',
        'delacct',
        '',
        '',
        null,
        (int)($authInit['numeric_id'] ?? 1),
        false,
        false,
        $pDel->id,
        null,
        null,
        null,
        'scene',
        ['cmd' => 'delacct', 'current_password' => '']
    );
    $delNoPassMsgs = implode("\n", $resDelNoPass['messages'] ?? []);
    assertTest(
        empty($resDelNoPass['logged_out'])
        && empty($resDelNoPass['account_deleted'])
        && str_contains($delNoPassMsgs, 'Current password must be provided in the profile form.')
        && str_contains($delNoPassMsgs, 'id="form_chgpass"'),
        "delacct with missing current_password writes response on #console and keeps player connected"
    );

    // 8d. delacct with wrong current_password writes error on console and does NOT fire onDeleteAccount or delete account
    $resDelBadPass = $engPass->processCommand(
        'CrisPass',
        'delacct',
        '',
        '',
        null,
        (int)($authInit['numeric_id'] ?? 1),
        false,
        false,
        $pDel->id,
        null,
        null,
        null,
        'scene',
        ['cmd' => 'delacct', 'current_password' => 'WrongPass999']
    );
    $delBadPassMsgs = implode("\n", $resDelBadPass['messages'] ?? []);
    assertTest(
        empty($resDelBadPass['logged_out'])
        && str_contains($delBadPassMsgs, 'Current password is incorrect.')
        && $resDelBadPass['world']->getProperty('deletedAudit') === null
        && $pmPass->getSetting('w88_chgpass', 'CrisPass_bank') === '5000',
        "delacct with wrong current_password writes error on #console without firing onDeleteAccount or deleting account"
    );

    // 8e. Valid delacct fires onDeleteAccount, drops carried items to room, removes player & engine persistence records, and masks password
    $engPass->capturedLogs = [];
    $resDelOk = $engPass->processCommand(
        'CrisPass',
        'delacct',
        'ApiSecret789',
        '',
        null,
        (int)($authInit['numeric_id'] ?? 1),
        false,
        false,
        $pDel->id,
        null,
        null,
        null,
        'scene',
        ['cmd' => 'delacct', 'current_password' => 'ApiSecret789']
    );
    $wAfterDel = $resDelOk['world'];
    $delLogsJoined = implode("\n", $engPass->capturedLogs);
    assertTest(
        !empty($resDelOk['logged_out'])
        && !empty($resDelOk['account_deleted'])
        && $wAfterDel->getPlayerByName('CrisPass') === null
        && $wAfterDel->getProperty('deletedAudit') === 'CrisPass|CrisPass|yes'
        && (string)$pmPass->getSetting('w88_chgpass', 'CrisPass_bank', '') === '',
        "Valid delacct fires EVENT onDeleteAccount (\$OWNER=player, \$AGENT=player, \$TARGET=null), removes player from world, and sets logged_out & account_deleted"
    );
    $roomAfterDel = $wAfterDel->getRoom($roomDel?->id ?? '');
    assertTest(
        $roomAfterDel !== null && isset($roomAfterDel->contents['crown_del']),
        "Valid delacct force-drops carried items into the player's current room"
    );
    $playerFilesRemaining = glob($tmpPassDir . DIRECTORY_SEPARATOR . 'player_w88_chgpass_*.json') ?: [];
    $crisCmdFileExists    = file_exists($tmpPassDir . DIRECTORY_SEPARATOR . 'cmd_w88_chgpass_CrisPass.txt');
    assertTest(
        empty($playerFilesRemaining)
        && !$crisCmdFileExists
        && $pmPass->drainCommands('w88_chgpass', 'CrisPass') === ''
        && !str_contains($delLogsJoined, 'ApiSecret789')
        && $resDelOk['arg0'] === '***',
        "Valid delacct removes player account & queued commands from engine persistence and masks password in logs"
    );

    // UIhtml renders standalone Account Deleted confirmation screen
    $uiDelHtml = new \Dimx\UIhtml($resDelOk['player']);
    ob_start();
    $uiDelHtml->render($resDelOk);
    $delScreenHtml = ob_get_clean();
    assertTest(
        str_contains($delScreenHtml, 'Account Deleted')
        && str_contains($delScreenHtml, 'CrisPass')
        && !str_contains($delScreenHtml, 'id="scene"'),
        "UIhtml renders standalone Account Deleted screen on delacct completion"
    );

    // 9. Profile Email & Settings ('saveprof') stored separately in dimx_player_prefs / player_prefs_*.json
    $authEmail = $pmPass->authenticateOrCreatePlayer('w88_chgpass', 'EmailHero', 'MailPass123', false);
    $emailAcctId = (int)($authEmail['numeric_id'] ?? 0);
    $wMail = $engPass->loadOrSeedWorld(false);
    $pMail = $engPass->ensurePlayer($wMail, 'EmailHero', null, $emailAcctId, false, true);
    $pmPass->saveWorld($wMail);

    // 9a. Unconnected request for saveprof is rejected
    $resColdSaveProf = $engPass->processCommand('EmailHero', 'saveprof', 'hero@example.com', '', null, $emailAcctId, false, true, null);
    assertTest(
        !empty($resColdSaveProf['login_error'])
        && str_contains((string)$resColdSaveProf['login_error'], 'You must be connected to manage your account.'),
        "Unconnected 'saveprof' request is refused"
    );

    // 9b. Invalid email address is rejected with console error and preserves typed value in re-rendered form
    $resBadMail = $engPass->processCommand(
        'EmailHero',
        'saveprof',
        '',
        '',
        null,
        $emailAcctId,
        false,
        false,
        $pMail->id,
        null,
        null,
        null,
        'scene',
        ['cmd' => 'saveprof', 'email' => 'not-an-email']
    );
    $badMailMsgs = implode("\n", $resBadMail['messages'] ?? []);
    assertTest(
        str_contains($badMailMsgs, 'Please enter a valid email address.')
        && str_contains($badMailMsgs, 'name="email" value="not-an-email"')
        && $pmPass->getPlayerPrefs('w88_chgpass', 'EmailHero', $emailAcctId)['email'] === '',
        "saveprof rejects malformed email, re-renders profile form, and does not store invalid email"
    );

    // 9c. Valid email is saved in separate player_prefs_<world>_<id>.json (NOT in player_<world>_<name>.json) and pre-filled on next 'profile'
    $resGoodMail = $engPass->processCommand(
        'EmailHero',
        'saveprof',
        '',
        '',
        null,
        $emailAcctId,
        false,
        false,
        $pMail->id,
        null,
        null,
        null,
        'scene',
        ['cmd' => 'saveprof', 'email' => 'hero@example.com']
    );
    $goodMailMsgs = implode("\n", $resGoodMail['messages'] ?? []);
    $storedPrefs = $pmPass->getPlayerPrefs('w88_chgpass', 'EmailHero', $emailAcctId);
    $rawPlayerRecord = json_decode((string)@file_get_contents($tmpPassDir . DIRECTORY_SEPARATOR . 'player_w88_chgpass_EmailHero.json'), true) ?: [];
    $sepPrefsFile = $tmpPassDir . DIRECTORY_SEPARATOR . "player_prefs_w88_chgpass_{$emailAcctId}.json";
    assertTest(
        str_contains($goodMailMsgs, 'Profile settings saved.')
        && $storedPrefs['email'] === 'hero@example.com'
        && $storedPrefs['email_verified_at'] === null
        && $storedPrefs['player_id'] === $emailAcctId
        && file_exists($sepPrefsFile)
        && !array_key_exists('email', $rawPlayerRecord),
        "saveprof stores email in separate dimx_player_prefs / player_prefs_<world>_<id>.json linked by player_id with email_verified_at initially null and without polluting player record"
    );

    // Future prefs & last_read_at columns preserve existing email on partial update
    $pmPass->savePlayerPrefs('w88_chgpass', 'EmailHero', [
        'prefs'        => ['notify_msgs' => true],
        'last_read_at' => '2026-12-29 18:00:00',
    ], $emailAcctId);
    $mergedPrefs = $pmPass->getPlayerPrefs('w88_chgpass', 'EmailHero', $emailAcctId);
    assertTest(
        $mergedPrefs['email'] === 'hero@example.com'
        && ($mergedPrefs['prefs']['notify_msgs'] ?? false) === true
        && $mergedPrefs['last_read_at'] === '2026-12-29 18:00:00',
        "savePlayerPrefs supports future notification prefs and last_read_at while preserving saved email"
    );

    // Next 'profile' command pre-populates the saved email in the email field alongside [Save] button
    $resProfPrefill = $engPass->processCommand('EmailHero', 'profile', '', '', null, $emailAcctId, false, false, $pMail->id);
    $prefillHtml = implode("\n", $resProfPrefill['messages'] ?? []);
    assertTest(
        str_contains($prefillHtml, 'name="email" value="hero@example.com"')
        && str_contains($prefillHtml, 'id="btn_saveprof"'),
        "profile command pre-populates saved email in name=\"email\" field alongside [Save] button"
    );

    // Deleting account also cleans up the separate player_prefs record
    $engPass->processCommand(
        'EmailHero',
        'delacct',
        '',
        '',
        null,
        $emailAcctId,
        false,
        false,
        $pMail->id,
        null,
        null,
        null,
        'scene',
        ['cmd' => 'delacct', 'current_password' => 'MailPass123']
    );
    assertTest(
        !file_exists($sepPrefsFile),
        "Deleting player account also deletes its linked dimx_player_prefs / player_prefs_*.json record"
    );

    foreach (glob($tmpPassDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($tmpPassDir);
}

// =========================================================================
// 89. Mail Queue (dimx_mail_queue), MailManager Rules, Confirm & Pixel
// =========================================================================
if (shouldRun(89)) {
    echo "\n=== 89. Mail Queue (dimx_mail_queue), MailManager Rules, Confirm & Pixel ===\n";
    $sampleCfg = require __DIR__ . '/config.sample.php';
    assertTest(
        is_array($sampleCfg['mail'] ?? null)
            && array_key_exists('method', $sampleCfg['mail'])
            && array_key_exists('mailsrv', $sampleCfg['mail'])
            && array_key_exists('mailport', $sampleCfg['mail'])
            && array_key_exists('mailuser', $sampleCfg['mail'])
            && array_key_exists('mailpass', $sampleCfg['mail'])
            && array_key_exists('mailfromname', $sampleCfg['mail']),
        "config.sample.php defines mail settings (method, mailsrv, mailport, mailuser, mailpass, mailfromname)"
    );

    $gifBytes = \Dimx\MailManager::getTransparentGifBytes();
    assertTest(
        strlen($gifBytes) === 42 && str_starts_with($gifBytes, 'GIF89a'),
        "MailManager::getTransparentGifBytes() returns a valid 42-byte 1x1 GIF89a"
    );

    assertTest(
        \Dimx\PersistenceManager::SCHEMA_VERSION >= 3,
        "PersistenceManager::SCHEMA_VERSION is bumped to >= 3 for dimx_mail_queue"
    );

    // One-way SHA-256 cron key derivation (never exposes plaintext adminPasswd in logs)
    $cronKey = \Dimx\MailManager::computeCronKey('mySecretAdminPass');
    assertTest(
        strlen($cronKey) === 64 && ctype_xdigit($cronKey) && $cronKey !== 'mySecretAdminPass' && \Dimx\MailManager::computeCronKey('') === '',
        "MailManager::computeCronKey() returns a 64-hex SHA-256 hash and never plaintext"
    );

    // WP-Cron style 10-second cooldown throttling (file-based timestamp check, zero DB queries when throttled)
    $tmpThrottleDir  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_mail_throttle_' . uniqid();
    @mkdir($tmpThrottleDir, 0777, true);
    $tmpThrottleLock = $tmpThrottleDir . DIRECTORY_SEPARATOR . 'worker.lock';
    $tmpThrottleTs   = $tmpThrottleDir . DIRECTORY_SEPARATOR . 'last_run.txt';
    $mmThrottle      = new \Dimx\MailManager($pm, [], null, $tmpThrottleLock, $tmpThrottleTs);
    assertTest(
        $mmThrottle->isCooldownElapsed(10) === true,
        "MailManager::isCooldownElapsed(10) returns true before first run"
    );
    file_put_contents($tmpThrottleTs, sprintf('%.6f', microtime(true)));
    assertTest(
        $mmThrottle->isCooldownElapsed(10) === false,
        "MailManager::isCooldownElapsed(10) returns false immediately after a run"
    );
    $throttledRes = $mmThrottle->maybeProcessQueue(10, 10);
    assertTest(
        !empty($throttledRes['success']) && !empty($throttledRes['throttled']) && ($throttledRes['processed'] ?? -1) === 0,
        "MailManager::maybeProcessQueue() immediately throttles consecutive calls within 10 seconds"
    );
    file_put_contents($tmpThrottleTs, sprintf('%.6f', microtime(true) - 12.0));
    assertTest(
        $mmThrottle->isCooldownElapsed(10) === true,
        "MailManager::isCooldownElapsed(10) returns true once >= 10 seconds have elapsed"
    );
    @unlink($tmpThrottleTs);
    @unlink($tmpThrottleLock);
    @rmdir($tmpThrottleDir);

    // URL builder checks (game root -> /php/mail.php, avoiding duplicate /php)
    $mmRoot = new \Dimx\MailManager($pm, ['base_url' => 'https://www.dimensionex.net/thebeach/']);
    $mmPhp  = new \Dimx\MailManager($pm, ['base_url' => 'https://www.dimensionex.net/thebeach/php']);
    $mmFile = new \Dimx\MailManager($pm, ['base_url' => 'https://www.dimensionex.net/thebeach/php/mail.php']);
    assertTest(
        $mmRoot->buildMailEndpointUrl() === 'https://www.dimensionex.net/thebeach/php/mail.php'
        && $mmPhp->buildMailEndpointUrl() === 'https://www.dimensionex.net/thebeach/php/mail.php'
        && $mmFile->buildMailEndpointUrl() === 'https://www.dimensionex.net/thebeach/php/mail.php',
        "MailManager::buildMailEndpointUrl() appends /php/mail.php from game root without duplicating /php"
    );

    if ($pm->isConnected() && $pm->getPdo() !== null) {
        $pdo = $pm->getPdo();
        // Ensure tables exist (in case schema stamp predated this run)
        $pm->initTables();

        $colStmt = $pdo->query("SHOW COLUMNS FROM dimx_mail_queue");
        $cols = $colStmt ? $colStmt->fetchAll(\PDO::FETCH_COLUMN) : [];
        foreach (['row_id', 'mail_type', 'user_id', 'mailto', 'subject', 'text', 'token', 'status', 'queued_on', 'sent_on', 'opened_on'] as $expectedCol) {
            assertTest(
                in_array($expectedCol, $cols, true),
                "dimx_mail_queue has column '{$expectedCol}'"
            );
        }

        // Create an isolated test account + prefs row in MySQL
        $mailTestWorld = 'mail_sec89_test';
        $mailTestUser  = 'MailQueueHero89';
        $mailTestAddr  = 'mailhero89@example.com';

        $pm->deletePlayerAccount($mailTestWorld, $mailTestUser);
        $createRes = $pm->authenticateOrCreatePlayer($mailTestWorld, $mailTestUser, 'MailSecret89', false);
        $testUid   = (int)($createRes['numeric_id'] ?? 0);
        if ($testUid <= 0) {
            $testUid = (int)($pm->resolvePlayerAccountId($mailTestWorld, $mailTestUser) ?? 0);
        }
        assertTest($testUid > 0, "Created test player account for MailManager tests (id={$testUid})");

        $pm->savePlayerPrefs($mailTestWorld, $mailTestUser, [
            'email'             => $mailTestAddr,
            'email_verified_at' => null,
            'last_read_at'      => null,
        ], $testUid);

        $sentLog = [];
        $mockTransport = static function (string $to, string $subject, string $body, array $mailCfg) use (&$sentLog): array {
            $sentLog[] = ['to' => $to, 'subject' => $subject, 'body' => $body, 'cfg' => $mailCfg];
            return ['success' => true];
        };

        $tmpLock = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_mail_test_' . uniqid() . '.lock';
        $mm = new \Dimx\MailManager($pm, [
            'base_url' => 'https://game.example.com/play',
            'mail'     => [
                'method'       => 'simple',
                'mailuser'     => 'noreply@example.com',
                'mailfromname' => 'DimensioneY Test',
            ],
        ], $mockTransport, $tmpLock);

        // 1. Regular notification to unverified email MUST be rejected
        $rejNotif = $mm->enqueue(\Dimx\MailManager::TYPE_NOTIFICATION, $testUid, $mailTestAddr, 'Hello', '<p>Test</p>');
        assertTest(
            empty($rejNotif['success']) && ($rejNotif['code'] ?? '') === 'unverified',
            "enqueue() refuses notification mail to an unverified email address"
        );

        // 2. First activation email succeeds
        $act1 = $mm->enqueueActivation($testUid, $mailTestAddr, $mailTestUser, 'TestWorld');
        assertTest(
            !empty($act1['success']) && !empty($act1['row_id']) && !empty($act1['token']),
            "enqueueActivation() queues an activation email with row_id and cryptographic token"
        );
        $actToken = (string)($act1['token'] ?? '');
        $actRowId = (int)($act1['row_id'] ?? 0);

        // 3. Second activation email within 24h MUST be rate-limited
        $act2 = $mm->enqueueActivation($testUid, $mailTestAddr, $mailTestUser, 'TestWorld');
        assertTest(
            empty($act2['success']) && ($act2['code'] ?? '') === 'rate_limited',
            "enqueueActivation() enforces 1 activation email per 24h rate limit"
        );

        // 4. processQueue() sends the pending activation email and injects tracking pixel
        $proc1 = $mm->processQueue(10);
        assertTest(
            !empty($proc1['success']) && ($proc1['sent'] ?? 0) >= 1 && count($sentLog) >= 1,
            "processQueue() sends queued activation email via transport"
        );
        $lastSent = $sentLog[count($sentLog) - 1];
        assertTest(
            $lastSent['to'] === $mailTestAddr
                && str_contains($lastSent['body'], 'action=confirm&t=' . $actToken)
                && (str_contains($lastSent['body'], 'action=pixel&t=' . $actToken) || str_contains($lastSent['body'], 'action=pixel&amp;t=' . $actToken)),
            "Sent activation email contains both confirmation link and 1x1 tracking pixel URL"
        );

        $rowCheck = $pdo->prepare("SELECT status, sent_on, opened_on FROM dimx_mail_queue WHERE row_id = :rid");
        $rowCheck->execute([':rid' => $actRowId]);
        $actRow = $rowCheck->fetch(\PDO::FETCH_ASSOC);
        assertTest(
            ($actRow['status'] ?? '') === 'sent' && !empty($actRow['sent_on']),
            "Sent activation row is marked status='sent' with sent_on timestamp"
        );

        // 5. handleConfirm() verifies email_verified_at in dimx_player_prefs
        $confRes = $mm->handleConfirm($actToken);
        assertTest(
            !empty($confRes['success']) && empty($confRes['already_verified']),
            "handleConfirm() verifies email address on first click"
        );
        $prefsAfter = $pm->getPlayerPrefs($mailTestWorld, $mailTestUser, $testUid);
        assertTest(
            !empty($prefsAfter['email_verified_at']) && !empty($prefsAfter['last_read_at']),
            "handleConfirm() populates email_verified_at and last_read_at in dimx_player_prefs"
        );

        $confRes2 = $mm->handleConfirm($actToken);
        assertTest(
            !empty($confRes2['success']) && !empty($confRes2['already_verified']),
            "handleConfirm() is idempotent and reports already_verified on repeat click"
        );

        // 6. Now verified -> notification email is accepted and sent
        $notif1 = $mm->enqueue(\Dimx\MailManager::TYPE_NOTIFICATION, $testUid, $mailTestAddr, 'You got mail', '<p>Alert!</p>');
        assertTest(
            !empty($notif1['success']) && !empty($notif1['row_id']) && !empty($notif1['token']),
            "enqueue() accepts notification mail once recipient email is verified"
        );
        $notifToken = (string)($notif1['token'] ?? '');
        $notifRowId = (int)($notif1['row_id'] ?? 0);

        $proc2 = $mm->processQueue(10);
        assertTest(
            !empty($proc2['success']) && ($proc2['sent'] ?? 0) >= 1,
            "processQueue() sends queued notification mail to verified recipient"
        );

        // 7. handlePixel() records opened_on on queue row and updates last_read_at
        $pixRes = $mm->handlePixel($notifToken);
        assertTest(
            !empty($pixRes['recorded']) && (int)($pixRes['row_id'] ?? 0) === $notifRowId,
            "handlePixel() records tracking pixel open for notification token"
        );
        $rowCheck->execute([':rid' => $notifRowId]);
        $notifRow = $rowCheck->fetch(\PDO::FETCH_ASSOC);
        assertTest(
            !empty($notifRow['opened_on']),
            "handlePixel() sets opened_on timestamp on dimx_mail_queue row"
        );

        // 8. Defense-in-depth: if email becomes unverified before sending, processQueue() skips it
        $notif2 = $mm->enqueue(\Dimx\MailManager::TYPE_NOTIFICATION, $testUid, $mailTestAddr, 'Late notice', '<p>Will be skipped</p>');
        $notif2RowId = (int)($notif2['row_id'] ?? 0);
        $pm->savePlayerPrefs($mailTestWorld, $mailTestUser, ['email_verified_at' => null], $testUid);
        $sentBeforeSkip = count($sentLog);
        $proc3 = $mm->processQueue(10);
        $rowCheck->execute([':rid' => $notif2RowId]);
        $notif2Row = $rowCheck->fetch(\PDO::FETCH_ASSOC);
        assertTest(
            ($notif2Row['status'] ?? '') === 'skipped' && count($sentLog) === $sentBeforeSkip,
            "processQueue() re-checks verification at send time and skips mail if email is no longer verified"
        );

        // 9. End-to-end: GameEngine `saveprof` enqueues type=activation, confirm link verifies, profile reflects Verified badge, changing email resets verification
        $profMailWorld = 'w89_saveprof_mail';
        $profMailUser  = 'SaveProfMail89';
        $profEmail1    = 'saveprof1@example.com';
        $profEmail2    = 'saveprof2@example.com';
        $pm->deletePlayerAccount($profMailWorld, $profMailUser);
        @$pm->resetWorld($profMailWorld);

        $profEng = new \Dimx\GameEngine($pm, $profMailWorld, null, 'https://game.example.com/play', [
            'base_url' => 'https://game.example.com/play',
            'mail'     => [
                'method'       => 'simple',
                'mailuser'     => 'noreply@example.com',
                'mailfromname' => 'DimensioneY Test',
            ],
        ]);
        $profWorld = new \Dimx\World($profMailWorld, 'MailTestWorld');
        $profRoom  = new \Dimx\Room($profWorld, 'r1', 'Lobby');
        $profWorld->addRoom($profRoom);
        $profWorld->defaultRoom = 'r1';
        $pm->saveWorld($profWorld);

        $profCreate = $pm->authenticateOrCreatePlayer($profMailWorld, $profMailUser, 'ProfPass89', false);
        $profUid    = (int)($profCreate['numeric_id'] ?? $pm->resolvePlayerAccountId($profMailWorld, $profMailUser) ?? 0);
        $profPlayer = new \Dimx\Player($profWorld, $profMailUser, 'p89_prof');
        $profPlayer->numericId = $profUid;
        $profPlayer->lastActivity = time();
        $profWorld->addPlayer($profPlayer);
        $profRoom->addObject($profPlayer);
        $pm->saveWorld($profWorld);

        $resSaveEmail = $profEng->processCommand(
            $profMailUser,
            'saveprof',
            '',
            '',
            null,
            $profUid,
            false,
            false,
            $profPlayer->id,
            null,
            null,
            null,
            'scene',
            ['cmd' => 'saveprof', 'email' => $profEmail1]
        );
        $saveEmailMsgs = implode("\n", $resSaveEmail['messages'] ?? []);

        $qStmt = $pdo->prepare("SELECT row_id, mail_type, mailto, token, status, text FROM dimx_mail_queue WHERE user_id = :uid ORDER BY row_id DESC LIMIT 1");
        $qStmt->execute([':uid' => $profUid]);
        $qRow = $qStmt->fetch(\PDO::FETCH_ASSOC);
        assertTest(
            str_contains($saveEmailMsgs, 'Profile settings saved.')
            && str_contains($saveEmailMsgs, 'A confirmation email has been queued for ' . $profEmail1)
            && $qRow !== false
            && ($qRow['mail_type'] ?? '') === \Dimx\MailManager::TYPE_ACTIVATION
            && ($qRow['mailto'] ?? '') === $profEmail1
            && ($qRow['status'] ?? '') === \Dimx\MailManager::STATUS_PENDING
            && str_contains((string)($qRow['text'] ?? ''), 'https://game.example.com/play/php/mail.php?action=confirm&t=' . (string)($qRow['token'] ?? '')),
            "saveprof with new email queues a pending mail_type='activation' row in dimx_mail_queue with confirm URL"
        );

        // Profile form shows "Not verified" before confirmation
        $resProfUnver = $profEng->processCommand($profMailUser, 'profile', '', '', null, $profUid, false, false, $profPlayer->id);
        $profUnverHtml = implode("\n", $resProfUnver['messages'] ?? []);
        assertTest(
            str_contains($profUnverHtml, 'Not verified'),
            "profile form displays Not verified badge before activation link is clicked"
        );

        // Clicking activation link verifies the email
        $profToken = (string)($qRow['token'] ?? '');
        $profConf  = $mm->handleConfirm($profToken);
        $profPrefsAfter = $pm->getPlayerPrefs($profMailWorld, $profMailUser, $profUid);
        assertTest(
            !empty($profConf['success']) && !empty($profPrefsAfter['email_verified_at']),
            "handleConfirm() verifies email queued by saveprof"
        );

        // Profile form now shows "Verified"
        $resProfVer = $profEng->processCommand($profMailUser, 'profile', '', '', null, $profUid, false, false, $profPlayer->id);
        $profVerHtml = implode("\n", $resProfVer['messages'] ?? []);
        assertTest(
            str_contains($profVerHtml, 'Verified') && !str_contains($profVerHtml, 'Not verified'),
            "profile form displays Verified badge after activation link is confirmed"
        );

        // Re-saving same already-verified email does NOT clear email_verified_at or enqueue another mail
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM dimx_mail_queue WHERE user_id = :uid");
        $cntStmt->execute([':uid' => $profUid]);
        $countBeforeResave = (int)$cntStmt->fetchColumn();
        $profEng->processCommand(
            $profMailUser,
            'saveprof',
            '',
            '',
            null,
            $profUid,
            false,
            false,
            $profPlayer->id,
            null,
            null,
            null,
            'scene',
            ['cmd' => 'saveprof', 'email' => $profEmail1]
        );
        $cntStmt->execute([':uid' => $profUid]);
        $profPrefsResave = $pm->getPlayerPrefs($profMailWorld, $profMailUser, $profUid);
        assertTest(
            (int)$cntStmt->fetchColumn() === $countBeforeResave && !empty($profPrefsResave['email_verified_at']),
            "Re-saving the same already-verified email preserves email_verified_at and does not queue a duplicate activation"
        );

        // Changing to a new email resets email_verified_at to null (and respects 24h rate limit)
        $resChgEmail = $profEng->processCommand(
            $profMailUser,
            'saveprof',
            '',
            '',
            null,
            $profUid,
            false,
            false,
            $profPlayer->id,
            null,
            null,
            null,
            'scene',
            ['cmd' => 'saveprof', 'email' => $profEmail2]
        );
        $chgEmailMsgs = implode("\n", $resChgEmail['messages'] ?? []);
        $profPrefsChg = $pm->getPlayerPrefs($profMailWorld, $profMailUser, $profUid);
        assertTest(
            $profPrefsChg['email'] === $profEmail2
            && $profPrefsChg['email_verified_at'] === null
            && str_contains($chgEmailMsgs, 'already sent within the last 24 hours'),
            "Changing email via saveprof resets email_verified_at to null and enforces 24h activation rate limit"
        );

        // Cleanup saveprof mail test
        $pm->deletePlayerAccount($profMailWorld, $profMailUser, $profUid);
        @$pm->resetWorld($profMailWorld);

        // Cleanup test account (also tests dimx_mail_queue cleanup in deletePlayerAccount)
        $pm->deletePlayerAccount($mailTestWorld, $mailTestUser, $testUid);
        $remStmt = $pdo->prepare("SELECT COUNT(*) FROM dimx_mail_queue WHERE user_id = :uid");
        $remStmt->execute([':uid' => $testUid]);
        assertTest(
            (int)$remStmt->fetchColumn() === 0,
            "deletePlayerAccount() removes associated dimx_mail_queue rows"
        );
        @unlink($tmpLock);
    } else {
        echo "  [SKIP] MySQL not connected; skipped live DB assertions for dimx_mail_queue.\n";
    }
}

// Section 90: Testing System Voice Broadcasts on Player Login & Disconnection (Logout, Tick Timeout, Prune)
if (shouldRun(90)) {
    echo "\n--- Section 90: Testing System Voice Broadcasts on Player Login & Disconnection ---\n";

    $prevLang90 = \Dimx\I18n::getLocale();
    \Dimx\I18n::load('en');

    $connWorldId = 'conn_bcast_test_' . bin2hex(random_bytes(3));
    $connDxw = <<<DXW
WORLD
    NAME    ConnTestWorld
    VERSION 1.0
    ROOMS
        ROOM r1
            NAME    Square
            DESCRIPTION A central square.
            DEFAULT
    END_ROOMS
END_WORLD
DXW;
    $tmpConnDxw = sys_get_temp_dir() . '/dimx_conn_bcast_' . bin2hex(random_bytes(3)) . '.dxw';
    file_put_contents($tmpConnDxw, $connDxw);

    $connEngine = new \Dimx\GameEngine($pm, $connWorldId, $tmpConnDxw, '', [
        'debugTo' => 'none',
        'language' => 'en',
        'playerTimeout' => 30,
    ]);
    $connWorld = $connEngine->loadOrSeedWorld(false);

    // 1. First player logs in via ensurePlayer -> receives "Alice is with us!" from system voice
    $pAlice = $connEngine->ensurePlayer($connWorld, 'Alice', null, 9001, false, true);
    $aliceMsgs = $pAlice->getMessages();
    assertTest(
        count($aliceMsgs) === 1
            && ($aliceMsgs[0]['sender'] ?? '') === 'a voice'
            && ($aliceMsgs[0]['text'] ?? '') === 'Alice is with us!',
        "New login broadcasts 'Alice is with us!' from system voice ('a voice')"
    );

    // 2. Second player logs in -> already-connected Alice also receives "Bob is with us!"
    $pAlice->messagesQueue = [];
    $pBob = $connEngine->ensurePlayer($connWorld, 'Bob', null, 9002, false, true);
    $aliceAfterBobLogin = $pAlice->getMessages();
    $bobAfterLogin = $pBob->getMessages();
    assertTest(
        count($aliceAfterBobLogin) === 1
            && ($aliceAfterBobLogin[0]['sender'] ?? '') === 'a voice'
            && ($aliceAfterBobLogin[0]['text'] ?? '') === 'Bob is with us!',
        "Connected player Alice receives 'Bob is with us!' when Bob logs in"
    );
    assertTest(
        count($bobAfterLogin) === 1
            && ($bobAfterLogin[0]['sender'] ?? '') === 'a voice'
            && ($bobAfterLogin[0]['text'] ?? '') === 'Bob is with us!',
        "Newly logged-in player Bob receives 'Bob is with us!' from system voice"
    );

    // 3. Ongoing session (ensurePlayer with isNewLogin=false) does NOT re-broadcast login message
    $pAlice->messagesQueue = [];
    $connEngine->ensurePlayer($connWorld, 'Bob', null, 9002, false, false, $pBob->id);
    assertTest(
        count($pAlice->getMessages()) === 0,
        "Ongoing session does NOT re-broadcast 'is with us!'"
    );

    // 4. Explicit logout via processCommand broadcasts "Bob has lost connection" to Alice (and not Bob)
    $pAlice->messagesQueue = [];
    $pBob->messagesQueue = [];
    $connEngine->pm->saveWorld($connWorld);
    $connEngine->processCommand('Bob', 'logout', '', '', null, 9002, false, false, $pBob->id);
    $reloadedAfterLogout = $connEngine->loadOrSeedWorld(false);
    $aliceAfterLogout = $reloadedAfterLogout->getPlayerByName('Alice');
    $aliceLogoutMsgs = $aliceAfterLogout ? $aliceAfterLogout->getMessages() : [];
    assertTest(
        count($aliceLogoutMsgs) === 1
            && ($aliceLogoutMsgs[0]['sender'] ?? '') === 'a voice'
            && ($aliceLogoutMsgs[0]['text'] ?? '') === 'Bob has lost connection',
        "Explicit logout broadcasts 'Bob has lost connection' from system voice to remaining players"
    );

    // 5. Inactivity timeout in World::tick() broadcasts "Charlie has lost connection" to Alice
    $pCharlie = $connEngine->ensurePlayer($reloadedAfterLogout, 'Charlie', null, 9003, false, true);
    $aliceAfterLogout->messagesQueue = [];
    $aliceAfterLogout->lastInteraction = time();
    $aliceAfterLogout->lastActive = time();
    $pCharlie->lastInteraction = time() - 120;
    $pCharlie->lastActive = time() - 120;
    $reloadedAfterLogout->playerTimeout = 30;
    $reloadedAfterLogout->tick(true);
    $aliceTickMsgs = $aliceAfterLogout->getMessages();
    assertTest(
        count($aliceTickMsgs) === 1
            && ($aliceTickMsgs[0]['sender'] ?? '') === 'a voice'
            && ($aliceTickMsgs[0]['text'] ?? '') === 'Charlie has lost connection',
        "World::tick() inactivity timeout broadcasts 'Charlie has lost connection' to remaining players"
    );

    // 6. Inactivity timeout in GameEngine::pruneStalePlayers() broadcasts "Dave has lost connection" to Alice
    $pDave = $connEngine->ensurePlayer($reloadedAfterLogout, 'Dave', null, 9004, false, true);
    $aliceAfterLogout->messagesQueue = [];
    $aliceAfterLogout->lastInteraction = time();
    $aliceAfterLogout->lastActive = time();
    $pDave->lastInteraction = time() - 120;
    $pDave->lastActive = time() - 120;
    $pruneRef = new \ReflectionMethod($connEngine, 'pruneStalePlayers');
    $pruneRef->setAccessible(true);
    $prunedCount = $pruneRef->invoke($connEngine, $reloadedAfterLogout);
    $alicePruneMsgs = $aliceAfterLogout->getMessages();
    assertTest(
        $prunedCount === 1
            && count($alicePruneMsgs) === 1
            && ($alicePruneMsgs[0]['sender'] ?? '') === 'a voice'
            && ($alicePruneMsgs[0]['text'] ?? '') === 'Dave has lost connection',
        "GameEngine::pruneStalePlayers() broadcasts 'Dave has lost connection' to remaining players"
    );

    // 7. Verify it_IT.po contains Italian translations for both strings
    $itCatalog = \Dimx\I18n::parsePoFile(__DIR__ . '/lang/it_IT.po');
    assertTest(
        is_array($itCatalog)
            && ($itCatalog['%s is with us!'] ?? '') === '%s è con noi!'
            && ($itCatalog['%s has lost connection'] ?? '') === '%s ha perso la connessione',
        "it_IT.po contains Italian translations for '%s is with us!' and '%s has lost connection'"
    );

    @unlink($tmpConnDxw);
    @$connEngine->pm->resetWorld($connWorldId);
    \Dimx\I18n::load($prevLang90);
}

// Section 91: Testing Password Recovery Flow (Login Link, MailManager Recovery Queue, Token Reset & Single-Use)
if (shouldRun(91)) {
    echo "\n--- Section 91: Testing Password Recovery Flow ---\n";

    $prevLang91 = \Dimx\I18n::getLocale();
    \Dimx\I18n::load('en');

    // 1. UIhtml::renderLogin() shows recovery link ONLY when $showRecoveryLink === true
    $uiRec = new \Dimx\UIhtml();
    ob_start();
    $uiRec->renderLogin('Incorrect password for player "Cris".', 'Cris', null, true, true, true);
    $htmlWithLink = (string)ob_get_clean();
    assertTest(
        str_contains($htmlWithLink, 'mail.php?action=recover&amp;username=Cris')
            && str_contains($htmlWithLink, 'Forgot your password? Recover it here'),
        "UIhtml::renderLogin() renders password recovery link after wrong password error"
    );

    ob_start();
    $uiRec->renderLogin('Invalid nickname - choose another', 'Cris', null, true, true, false);
    $htmlWithoutLink = (string)ob_get_clean();
    assertTest(
        !str_contains($htmlWithoutLink, 'mail.php?action=recover'),
        "UIhtml::renderLogin() omits password recovery link for non-password errors"
    );

    // 2. MailManager::buildRecoveryUrl() builds /php/mail.php?action=recover&t=<token>
    $mmUrl = new \Dimx\MailManager($pm, ['base_url' => 'https://www.dimensionex.net/thebeach/']);
    assertTest(
        $mmUrl->buildRecoveryUrl('abc123def456') === 'https://www.dimensionex.net/thebeach/php/mail.php?action=recover&t=abc123def456',
        "MailManager::buildRecoveryUrl() appends /php/mail.php?action=recover&t=<token>"
    );

    // 3. Verify it_IT.po contains password recovery Italian translations
    $itCat91 = \Dimx\I18n::parsePoFile(__DIR__ . '/lang/it_IT.po');
    assertTest(
        is_array($itCat91)
            && ($itCat91['Forgot your password? Recover it here'] ?? '') === 'Password dimenticata? Recuperala qui'
            && ($itCat91['Password Recovery'] ?? '') === 'Recupero Password'
            && ($itCat91['Set New Password'] ?? '') === 'Imposta Nuova Password',
        "it_IT.po contains Italian translations for password recovery UI"
    );

    // 4. Full DB end-to-end recovery lifecycle (when MySQL is connected)
    $pdo91 = $pm->getPdo();
    if ($pm->isConnected() && $pdo91 !== null) {
        $recWorld = 'rec_test_' . bin2hex(random_bytes(3));
        $recUser  = 'RecUser_' . bin2hex(random_bytes(2));
        $recEmail = 'rec_' . bin2hex(random_bytes(3)) . '@example.test';
        $authRec  = $pm->authenticateOrCreatePlayer($recWorld, $recUser, 'OldPass123!', false);
        $recUid   = (int)($authRec['numeric_id'] ?? 0);

        $tmpLock91 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dimx_rec_test_' . uniqid() . '.lock';
        $sentRec = [];
        $mmRec = new \Dimx\MailManager($pm, [
            'base_url' => 'https://www.dimensionex.net/thebeach/',
            'mail'     => ['method' => 'simple', 'mailuser' => 'noreply@example.test', 'mailfromname' => 'The Beach'],
        ], static function (string $to, string $subject, string $body) use (&$sentRec): array {
            $sentRec[] = ['to' => $to, 'subject' => $subject, 'body' => $body];
            return ['success' => true];
        }, $tmpLock91);

        // Save unverified email -> recovery MUST fail with 'unverified'
        $pm->savePlayerPrefs($recWorld, $recUser, ['email' => $recEmail, 'email_verified_at' => null], $recUid);
        $rUnv = $mmRec->enqueueRecovery($recWorld, $recUser, $recEmail, 'The Beach');
        assertTest(
            empty($rUnv['success']) && ($rUnv['code'] ?? '') === 'unverified',
            "enqueueRecovery() rejects unverified email address"
        );

        // Mark email verified -> enqueueRecovery succeeds with mail_type='recovery'
        $pm->savePlayerPrefs($recWorld, $recUser, ['email' => $recEmail, 'email_verified_at' => date('Y-m-d H:i:s')], $recUid);
        $rOk = $mmRec->enqueueRecovery($recWorld, $recUser, $recEmail, 'The Beach');
        assertTest(
            !empty($rOk['success']) && !empty($rOk['token']) && !empty($rOk['row_id']),
            "enqueueRecovery() queues a recovery email for verified user"
        );
        $recToken = (string)($rOk['token'] ?? '');

        // Immediate second request is rate-limited
        $rDup = $mmRec->enqueueRecovery($recWorld, $recUser, $recEmail, 'The Beach');
        assertTest(
            empty($rDup['success']) && ($rDup['code'] ?? '') === 'rate_limited',
            "enqueueRecovery() rate-limits repeated recovery requests"
        );

        // Process queue and verify recovery link is in email body
        $mmRec->processQueue(10);
        assertTest(
            count($sentRec) === 1
                && str_contains($sentRec[0]['body'], 'php/mail.php?action=recover&t=' . $recToken),
            "Queued recovery email contains clickable recovery URL with token"
        );

        // Validate token returns player name
        $valOk = $mmRec->validateRecoveryToken($recToken);
        assertTest(
            !empty($valOk['success']) && ($valOk['player_name'] ?? '') === $recUser,
            "validateRecoveryToken() returns matching player nickname"
        );

        // Complete password recovery updates password and invalidates token
        $done = $mmRec->completePasswordRecovery($recToken, 'NewSecret456!', 'NewSecret456!');
        assertTest(!empty($done['success']), "completePasswordRecovery() updates password successfully");

        $authOld = $pm->authenticateOrCreatePlayer($recWorld, $recUser, 'OldPass123!', false);
        $authNew = $pm->authenticateOrCreatePlayer($recWorld, $recUser, 'NewSecret456!', false);
        assertTest(
            empty($authOld['success']) && !empty($authNew['success']),
            "Old password fails and new recovered password authenticates"
        );

        // Reusing same token fails with 'already_used'
        $reuse = $mmRec->validateRecoveryToken($recToken);
        assertTest(
            empty($reuse['success']) && ($reuse['code'] ?? '') === 'already_used',
            "Used recovery token cannot be reused"
        );

        $pm->deletePlayerAccount($recWorld, $recUser, $recUid);
        @unlink($tmpLock91);
    } else {
        echo "  [SKIP] MySQL not connected; skipped live DB assertions for password recovery.\n";
    }

    \Dimx\I18n::load($prevLang91);
}

// Section 92: Testing InteractiveClient.php One-Shot PANEL Form Rendering, f# Shortcuts & key=value input()
if (shouldRun(92)) {
    echo "\n--- Section 92: Testing InteractiveClient.php One-Shot PANEL Forms & key=value input() ---\n";

    require_once dirname(__DIR__) . '/tools/InteractiveClient.php';

    $client92 = new \InteractiveClient('http://localhost/multiplayer.php', false);
    $refParse = new \ReflectionMethod($client92, 'parseInput');
    $refParse->setAccessible(true);
    $refFormCmd = new \ReflectionMethod($client92, 'handleFormCommand');
    $refFormCmd->setAccessible(true);

    // 1. key=value parsing in parseInput()
    $p1 = $refParse->invoke($client92, 'choose selector_spell=fireball');
    assertTest(
        $p1['cmd'] === 'choose'
            && $p1['param'] === ''
            && ($p1['extra']['selector_spell'] ?? '') === 'fireball',
        "parseInput() extracts key=value into extra payload fields"
    );

    $p2 = $refParse->invoke($client92, 'choose selector_command=attack object=goblin txtBox="hit now"');
    assertTest(
        $p2['cmd'] === 'choose'
            && ($p2['extra']['selector_command'] ?? '') === 'attack'
            && ($p2['extra']['object'] ?? '') === 'goblin'
            && ($p2['extra']['txtBox'] ?? '') === 'hit now',
        "parseInput() supports multiple key=value pairs including quoted values"
    );

    $pSay = $refParse->invoke($client92, 'say a=b c=d');
    assertTest(
        $pSay['cmd'] === 'say'
            && $pSay['param'] === 'a=b c=d'
            && empty($pSay['extra']),
        "parseInput() does NOT split key=value inside 'say' speech"
    );

    // 2. Render inline PanelHtml <fieldset><legend>...</legend><form>...</form></fieldset>
    $sampleConsoleHtml = '<fieldset><legend><font color=yellow>Equipaggiamento</font></legend>'
        . '<form id="panel_pchoose_spell" method="POST" action="multiplayer.php" style="margin:0">'
        . '<input type="hidden" name="view" value="scene" />'
        . '<input type="hidden" name="arg0" value="" />'
        . '<input type="hidden" name="arg1" value="" />'
        . '<input type="hidden" name="cmd" value="" />'
        . '<b>Incantesimo att.</b>: '
        . '<select name="selector_spell" id="selector_spell">'
        . '<option value="fireball" selected>Palla di Fuoco</option>'
        . '<option value="dart">Dardo Incantato</option>'
        . '</select> '
        . '<button type="button" class="dimx-btn" id="btn_choose" data-cmd="choose" onclick="sendCmd(\'choose\');">Usa questo</button>'
        . '</form>'
        . '<form id="panel_pchoose_armour" method="POST" action="multiplayer.php" style="margin:0">'
        . '<input type="hidden" name="view" value="scene" />'
        . '<input type="hidden" name="cmd" value="" />'
        . '<b>Armatura</b>: '
        . '<select name="selector_armour" id="selector_armour">'
        . '<option value="armour_iron">Corazza di Ferro</option>'
        . '<option value="armour_leather" selected>Armatura di Cuoio</option>'
        . '</select> '
        . '<button type="button" class="dimx-btn" id="btn_choose" data-cmd="choose" onclick="sendCmd(\'choose\');">Usa questa</button>'
        . '</form>'
        . '</fieldset>';

    $rendered92 = $client92->renderConsoleHtml($sampleConsoleHtml);
    assertTest(
        str_contains($rendered92, '[f1]')
            && str_contains($rendered92, 'Incantesimo att.:')
            && str_contains($rendered92, '1) Palla di Fuoco [fireball] *')
            && str_contains($rendered92, '2) Dardo Incantato [dart]')
            && str_contains($rendered92, 'f1 <#> or: choose selector_spell=<val>'),
        "renderConsoleHtml() formats pchoose_spell as readable [f1] form with numbered options and usage hint"
    );
    assertTest(
        str_contains($rendered92, '[f2]')
            && str_contains($rendered92, 'Armatura:')
            && str_contains($rendered92, '2) Armatura di Cuoio [armour_leather] *')
            && str_contains($rendered92, 'f2 <#> or: choose selector_armour=<val>'),
        "renderConsoleHtml() formats pchoose_armour as readable [f2] form"
    );

    // 3. One-shot f# shortcuts produce exact payloads for doChoose
    $payloadF1 = $refFormCmd->invoke($client92, 1, '2');
    assertTest(
        is_array($payloadF1)
            && ($payloadF1['cmd'] ?? '') === 'choose'
            && ($payloadF1['selector_spell'] ?? '') === 'dart',
        "handleFormCommand(1, '2') resolves option #2 -> {cmd: 'choose', selector_spell: 'dart'}"
    );

    $payloadF2 = $refFormCmd->invoke($client92, 2, 'armour_iron');
    assertTest(
        is_array($payloadF2)
            && ($payloadF2['cmd'] ?? '') === 'choose'
            && ($payloadF2['selector_armour'] ?? '') === 'armour_iron',
        "handleFormCommand(2, 'armour_iron') resolves option by value -> {cmd: 'choose', selector_armour: 'armour_iron'}"
    );

    // 4. End-to-end GameEngine dispatch of doChoose with payload from InteractiveClient
    $formWorldId = 'form_panel_test_' . bin2hex(random_bytes(3));
    $formDxw = <<<'DXW'
WORLD
    NAME    FormPanelWorld
    VERSION 1.0
    GUI
        PANEL pchoose_spell
            LABEL "<b>Incantesimo att.</b>: "
            DROPDOWN selector_spell, "fireball=Palla di Fuoco,dart=Dardo Incantato", "fireball"
            BUTTON choose, "Usa questo", "Scelta", doChoose
    END_GUI
    ROOMS
        ROOM r1
            NAME    Hall
            DESCRIPTION A hall.
            DEFAULT
    END_ROOMS
    EVENTS
        EVENT doChoose()
            Dim s = input("selector_spell")
            If (s <> null)
                $AGENT.chosen_spell = s
                Print "Equipped spell: " + s
            End_If
        End_Event
    END_EVENTS
END_WORLD
DXW;
    $tmpFormDxw = sys_get_temp_dir() . '/dimx_form_panel_' . bin2hex(random_bytes(3)) . '.dxw';
    file_put_contents($tmpFormDxw, $formDxw);
    $formEngine = new \Dimx\GameEngine($pm, $formWorldId, $tmpFormDxw, '', ['debugTo' => 'none', 'language' => 'en']);
    $formRes = $formEngine->processCommand('BotMage', $payloadF1['cmd'], $payloadF1['param'], $payloadF1['target'], null, 9201, true, true, null, null, null, null, 'scene', $payloadF1);
    $formMsgs = implode("\n", $formRes['messages'] ?? []);
    assertTest(
        ($formRes['player']?->getProperty('chosen_spell') ?? '') === 'dart'
            && str_contains($formMsgs, 'Equipped spell: dart'),
        "GameEngine executes doChoose and populates input('selector_spell') from InteractiveClient f1 payload"
    );

    @unlink($tmpFormDxw);
    @$formEngine->pm->resetWorld($formWorldId);
}

// Section 93: Testing PersistenceManager::savePlayer() Hardening Against json_encode Failures
if (shouldRun(93)) {
    echo "\n--- Section 93: Testing PersistenceManager::savePlayer() Hardening Against json_encode Failures ---\n";

    $s93WorldId = 'w93_json_harden_' . bin2hex(random_bytes(3));
    $s93World = new \Dimx\World($s93WorldId, 'JSON Harden Test');
    $s93Room  = new \Dimx\Room($s93World, 'r1', 'Hall', 'A test hall.');
    $s93World->addRoom($s93Room);

    $s93Npc = new \Dimx\Character($s93World, 'a snake', 'snake1', 'A snake.', null, '');
    $s93Npc->move($s93Room);
    $s93World->addCharacter($s93Npc);

    $s93Item = new \Dimx\Item($s93World, 'a relic', 'item1', 'A relic.', null, '');
    $s93Item->setProperty('power', 7);
    $s93Item->setProperty('bad_holder', $s93Npc); // circular DimxObject reference inside item properties
    $s93Item->setProperty('bad_nan', NAN);
    $s93World->addItem($s93Item);

    $s93Player = new \Dimx\Player($s93World, 'TazioTest', 'p_93_a', 'Cleric', null, '');
    $s93Player->move($s93Room);
    $s93Item->move($s93Player);
    $s93Player->images['N'] = new \Dimx\Image('cleric_avatar.png', 120, 160);
    $s93Player->setProperty('type', 2);
    $s93Player->setProperty('mainpg', 'TazioTest');
    $s93Player->setProperty('last_enemy', $s93Npc);          // circular DimxObject reference
    $s93Player->setProperty('hooked', ['a' => $s93Npc, 'ok' => 42]); // nested object in array
    $s93Player->setProperty('bad_nan', NAN);                 // non-finite float
    $s93Player->setProperty('bad_inf', INF);                 // non-finite float
    $s93Player->setProperty('latin_note', "Caf\xE9 ok");     // invalid UTF-8 byte sequence

    // File-fallback test (isolated temp directory)
    $s93Dir = sys_get_temp_dir() . '/dimx_sec93_' . bin2hex(random_bytes(3));
    @mkdir($s93Dir, 0777, true);
    $s93PmFile = new \Dimx\PersistenceManager([], $s93Dir);

    $savedFile = $s93PmFile->savePlayer($s93Player);
    assertTest($savedFile === true, "File fallback savePlayer() succeeds despite circular DimxObject, NAN/INF, and invalid UTF-8");

    $s93ReloadedFile = new \Dimx\Player($s93World, 'TazioTest', 'p_93_b', 'Adventurer', null, '');
    $loadedFile = $s93PmFile->loadPlayerProfile($s93World, $s93ReloadedFile, false);
    assertTest($loadedFile === true, "File fallback loadPlayerProfile() succeeds after hardened save");
    assertTest((int)$s93ReloadedFile->getProperty('type') === 2, "File fallback preserves scalar property type=2");
    assertTest($s93ReloadedFile->getProperty('mainpg') === 'TazioTest', "File fallback preserves mainpg");
    assertTest(($s93ReloadedFile->images['N']?->src ?? '') === 'cleric_avatar.png', "File fallback preserves custom __image avatar");
    assertTest($s93ReloadedFile->getProperty('last_enemy') === null, "File fallback stripped circular DimxObject property");
    assertTest(($s93ReloadedFile->getProperty('hooked')['ok'] ?? null) === 42, "File fallback preserves valid sibling entries in nested arrays");
    assertTest(!array_key_exists('a', (array)$s93ReloadedFile->getProperty('hooked')), "File fallback stripped nested object entry");
    assertTest($s93ReloadedFile->getProperty('bad_nan') === null && $s93ReloadedFile->getProperty('bad_inf') === null, "File fallback stripped NAN and INF floats");
    assertTest(is_string($s93ReloadedFile->getProperty('latin_note')) && str_contains($s93ReloadedFile->getProperty('latin_note'), 'ok'), "File fallback substituted invalid UTF-8 without failing");

    // Verify item properties were also sanitized in saved file
    $savedFileJson = json_decode((string)file_get_contents("{$s93Dir}/player_{$s93WorldId}_TazioTest.json"), true);
    assertTest(($savedFileJson['items'][0]['properties']['power'] ?? null) === 7, "File fallback preserves valid item properties");
    assertTest(!isset($savedFileJson['items'][0]['properties']['bad_holder']) && !isset($savedFileJson['items'][0]['properties']['bad_nan']), "File fallback stripped non-serializable item properties");

    // Verify diagnostic log line on world log / debug.log
    $s93LogText = implode("\n", $s93World->log);
    assertTest(
        str_contains($s93LogText, 'ERROR: abnormal json_encode failure')
            && str_contains($s93LogText, 'last_enemy (Dimx\\Character: id=snake1, name="a snake")')
            && str_contains($s93LogText, 'bad_nan (non-finite float: NAN)')
            && str_contains($s93LogText, 'latin_note (invalid UTF-8'),
        "World debug log records 'ERROR: abnormal json_encode failure' with object id/name, NAN, and invalid UTF-8 diagnostics"
    );

    // Verify clean player save emits NO abnormal json_encode error line
    $s93World->log = [];
    $s93CleanPlayer = new \Dimx\Player($s93World, 'CleanHero', 'p_93_clean', 'Cleric', null, '');
    $s93CleanPlayer->move($s93Room);
    $s93CleanPlayer->setProperty('type', 2);
    $s93CleanPlayer->setProperty('note', 'Valid UTF-8 café');
    $s93PmFile->savePlayer($s93CleanPlayer);
    assertTest(
        !str_contains(implode("\n", $s93World->log), 'ERROR: abnormal json_encode failure'),
        "Clean savePlayer() does not log 'ERROR: abnormal json_encode failure'"
    );

    // Clean up file fallback temp dir
    foreach (glob("{$s93Dir}/*") ?: [] as $f93) {
        @unlink($f93);
    }
    @rmdir($s93Dir);

    // Live DB test (if DB is connected)
    if (isset($pm) && $pm->isConnected()) {
        $s93DbPlayer = new \Dimx\Player($s93World, 'TazioDbTest', 'p_93_db1', 'Cleric', null, '');
        $s93DbPlayer->move($s93Room);
        $s93DbPlayer->images['N'] = new \Dimx\Image('cleric_db.png', 100, 140);
        $s93DbPlayer->setProperty('type', 2);
        $s93DbPlayer->setProperty('mainpg', 'TazioDbTest');
        $s93DbPlayer->setProperty('last_enemy', $s93Npc);
        $s93DbPlayer->setProperty('bad_nan', NAN);
        $s93DbPlayer->setProperty('latin_note', "Caf\xE9 db");

        $savedDb = $pm->savePlayer($s93DbPlayer);
        assertTest($savedDb === true, "DB savePlayer() succeeds despite circular DimxObject, NAN, and invalid UTF-8");

        $s93DbReloaded = new \Dimx\Player($s93World, 'TazioDbTest', 'p_93_db2', 'Adventurer', null, '');
        $s93DbReloaded->numericId = $s93DbPlayer->numericId;
        $loadedDb = $pm->loadPlayerProfile($s93World, $s93DbReloaded, false);
        assertTest($loadedDb === true, "DB loadPlayerProfile() succeeds after hardened save");
        assertTest((int)$s93DbReloaded->getProperty('type') === 2, "DB preserves scalar property type=2");
        assertTest(($s93DbReloaded->images['N']?->src ?? '') === 'cleric_db.png', "DB preserves custom __image avatar");
        assertTest($s93DbReloaded->getProperty('last_enemy') === null && $s93DbReloaded->getProperty('bad_nan') === null, "DB stripped circular object and NAN");

        @$pm->resetWorld($s93WorldId, true);
    }
}

// Clean up test worlds
if (isset($pm)) {
    if (isset($testWorldId)) {
        @$pm->resetWorld($testWorldId);
    }
    if (isset($unitWorldId)) {
        @$pm->resetWorld($unitWorldId);
    }
    @$pm->resetWorld('w3_sec39_test');
}

$executedCount = count($executedSections);
$totalCount = count($sections);
if ($executedCount < $totalCount) {
    echo "\n=== Summary: {$passCount} passed, {$failCount} failed (filtered: {$executedCount}/{$totalCount} sections executed) ===\n";
} else {
    echo "\n=== Summary: {$passCount} passed, {$failCount} failed ===\n";
}
exit($failCount > 0 ? 1 : 0);
