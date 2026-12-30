<?php
declare(strict_types=1);

/**
 * DimensioneY Configuration Template (config.sample.php)
 *
 * Copy this file to `config.php` and adjust the settings to match your environment.
 * DimensioneY is a single-world multiplayer virtual world and interactive fiction engine.
 * One world per installation, configured authoritatively on the server.
 */

return [
    // -------------------------------------------------------------------------
    // Base URL
    // -------------------------------------------------------------------------
    // Base URL for web resources, client scripts, and media assets
    // when media directives (e.g. IMAGESFOLDER, sounds) use relative paths.
    'base_url' => 'http://localhost',

    // -------------------------------------------------------------------------
    // Server Type ("public" or "local")
    // -------------------------------------------------------------------------
    // Determines whether the game engine runs in production ("public", default)
    // or development ("local") mode. Maps to GameEngine::$serverType and selects
    // between IMAGESFOLDER_PUBLIC and IMAGESFOLDER_LOCAL when loading a .dxw world.
    'serverType' => 'public',

    // -------------------------------------------------------------------------
    // Debug Output Destination ("none" or "file")
    // -------------------------------------------------------------------------
    // Sets destination for game engine debug logging ("none" by default, or "file").
    // Maps to GameEngine::$debugTo.
    'debugTo' => 'none',

    // -------------------------------------------------------------------------
    // Engine Language / Locale
    // -------------------------------------------------------------------------
    // Default and base language is "en". To load a translation catalog from
    // `php/lang/<locale>.mo` (or `.po` fallback), specify a locale such as
    // "it_IT" (or "IT_it", "it"). See `php/lang/dimy.po` for the template.
    'language' => 'en',

    // -------------------------------------------------------------------------
    // Database Connection Settings
    // -------------------------------------------------------------------------
    // Configure your MySQL / MariaDB connection credentials here.
    // If credentials are left blank, host is unreachable, or the database is offline,
    // the engine automatically falls back to local file persistence in `php/data/`.
    'db' => [
        'host'   => '127.0.0.1',
        'port'   => 3306,
        'dbname' => 'dimya',
        'user'   => 'dbuser',
        'pass'   => 'dbpass',
    ],

    // -------------------------------------------------------------------------
    // Mail Sending Settings
    // -------------------------------------------------------------------------
    // method:       'simple' (default, PHP mail()) or 'smtp'
    // mailsrv:      SMTP server hostname / address
    // mailport:     SMTP server port (e.g. 587 for TLS, 465 for SSL, 25 for plain)
    // mailuser:     SMTP account username (also used as the From address)
    // mailpass:     SMTP account password
    // mailfromname: Display name shown in the From header
    'mail' => [
        'method'       => 'simple',
        'mailsrv'      => '',
        'mailport'     => 587,
        'mailuser'     => '',
        'mailpass'     => '',
        'mailfromname' => 'DimensioneY',
    ],

    // -------------------------------------------------------------------------
    // Administrator Password
    // -------------------------------------------------------------------------
    // Required to authenticate maintenance, world re-seeding, and reset
    // operations via the web maintenance console (`php/maint.php`).
    'adminPasswd' => 'admin',

    // -------------------------------------------------------------------------
    // Journal Output File (optional)
    // -------------------------------------------------------------------------
    // File path for the SmallBasic Journal instruction (RSS-style pipe-delimited
    // log of the 20 most recent events). Leave empty ('') to disable journal output.
    'journal' => '',

    // -------------------------------------------------------------------------
    // World Definition File (.dxw)
    // -------------------------------------------------------------------------
    // The single authoritative world definition file for this installation.
    // Can be an absolute/relative local file path or a remote HTTP/HTTPS URL.
    // (Legacy alias 'default_world' is also supported as fallback).
    'world_file' => __DIR__ . '/../docs/dxw-examples/world1.dxw',

    // -------------------------------------------------------------------------
    // World Clock Tick Interval (seconds)
    // -------------------------------------------------------------------------
    // The game engine evaluates a global clock tick on incoming client requests.
    // When elapsed time since the previous tick is >= tickLength (default: 30 seconds),
    // the global 'onTick' event is triggered, and all characters evaluate their
    // periodic 'Living' routine.
    'tickLength' => 30,

    // -------------------------------------------------------------------------
    // Player Inactivity Timeout (seconds)
    // -------------------------------------------------------------------------
    // Maximum idle time in seconds before an inactive player character is
    // automatically disconnected and pruned from the world (default: 30 seconds).
    // For human players or retro/terminal clients (such as Commodore 64),
    // a higher value such as 90 or 300 seconds is recommended.
    'playerTimeout' => 90,

    // -------------------------------------------------------------------------
    // Messages Panel (#msgs) Refresh Rate (seconds)
    // -------------------------------------------------------------------------
    // Interval in seconds at which the web client (UIhtml) polls the server
    // to refresh incoming chat and system messages in DIV #msgs (default: 5 seconds).
    'msgRefreshRate' => 5,

    // -------------------------------------------------------------------------
    // Disable AutoRestore on Login (optional)
    // -------------------------------------------------------------------------
    // When true, disables automatic world-wide scavenging of same-type items
    // upon player login when a saved item no longer exists and the world's
    // `restore` script returns false. Matches DimensioneX `disableAutoRestore`.
    'disableAutoRestore' => false,

    // -------------------------------------------------------------------------
    // Test Bots (UIjson vs UIbot)
    // -------------------------------------------------------------------------
    // List of bot account nicknames that should receive diagnostic UIjson
    // responses (including hidden items and internal inspect fields) instead
    // of standard gameplay UIbot snapshots.
    'testBots' => [
        'testbot',
    ],
];
