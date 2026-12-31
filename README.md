# DimensioneY (DimY) Multiplayer Game Engine

Modern PHP 8 multiplayer virtual world and interactive adventure game engine, ported from an old project named **DimensioneX**.
In this PHP software, code-named DimensioneY, we will make changes with respect to the original DimensioneX.
DimensioneY should be able to load old files designed to run on DimensioneX, and keep its behaviour, up to a certain extent.

---

## Architecture & Specifications Documentation

Comprehensive technical documentation and formal specifications reside in the [`docs/`](docs/) directory:

- [**docs/DXW_SPECIFICATION.md**](docs/DXW_SPECIFICATION.md) — **Official DimensioneX World Definition (.DXW) Language Specification** derived from the Developer's Reference (pp. 37–70). Covers all sections (`WORLD`, `GUI`, `ROOMS`, `LINKS`, `CHARACTERS`, `ITEMS`, `SETS`, `SCRIPTS`), control panels, attribute semantics, physical simulation, image show modes, and EBNF grammar.
- [**docs/SMALLBASIC.md**](docs/SMALLBASIC.md) — **Definitive SmallBasic Language Reference**. Covers types, operators, statements, event model (`$OWNER`, `$AGENT`, `$TARGET`, `$WORLD`), and the complete catalog of all built-in functions.
- [**docs/COMMANDS.md**](docs/COMMANDS.md) — **Game Engine Command Specification & API Reference**. Details all core commands (`click`, `go`, `rotate`, `look`, `use`, `use2`, `open`, `close`, `pick`, `drop`, `search`, `hide`, `put`, `give`, `enter`, `exit`, `say`, `save`, `login`, `logout`), event bindings, parameter handling, and custom panel buttons.
- [**docs/SKINS.md**](docs/SKINS.md) — **Skins (`.dxs`) Specification**. Covers directive rules, media directories, and skin attribute reference.
- [**docs/UIBOT.md**](docs/UIBOT.md) — **UIbot API & Client Specification**. Formal REST/JSON protocol reference and implementation blueprint for AI agents and automated/interactive clients.
- [**docs/PLAY-AS-BOT.md**](docs/PLAY-AS-BOT.md) — **Bot & AI Player API Guide**. Instructions for connecting external scripts or AI agents to the multiplayer engine via the `UIbot` JSON interface.
- [**docs/CLASS_HIERARCHY.md**](docs/CLASS_HIERARCHY.md) — Class hierarchy of **DimensioneY (this PHP implementation)**, same structure as the DimX one for comparison.
- [**tools/notepadpp-syntax-highlighter/**](tools/notepadpp-syntax-highlighter/) — **Notepad++ Syntax Highlighters** (UDL 2.1) for `.dxw` and `.dxs` world definition and skin files with SmallBasic code folding, keyword, event, and function styling (light and dark mode). See [instructions](tools/notepadpp-syntax-highlighter/README.md).
- [**docs/dxw-examples/**](docs/dxw-examples/) — Reference `.dxw` world definition files:
  - `world1.dxw` — Minimal introductory world
  - `world2.dxw` — Minimal adventure with linked rooms, 1 character, events
  - `world3net.dxw` — The Beach (full multiplayer environment with multi-directional views)
  - `demoturnbased.dxw` — Minimal turn-based game implemented entirely in DXW / SmallBasic
  - `fourinline.dxw` — Turn-based board game implemented entirely in DXW / SmallBasic

---

## Historical DimensioneX Specifications

> **These files describe the original DimensioneX (Java) project, NOT DimensioneY.** They are kept as historical reference for behaviour and class mapping. What they describe may be unimplemented, implemented differently, or intentionally dropped in DimensioneY (e.g. `Cluster`, `Dict`/`DictSorted`). For the PHP implementation see [`docs/CLASS_HIERARCHY.md`](docs/CLASS_HIERARCHY.md).

- [**docs/dimx-docs/DIMX_CLASS_HIERARCHY.md**](docs/dimx-docs/DIMX_CLASS_HIERARCHY.md) — Class hierarchy of the **original DimensioneX (Java)** project: mapping, Mermaid diagrams, subsystem breakdowns, and catalog of all 46 core engine classes.
- [**docs/dimx-docs/uml_explorer.html**](docs/dimx-docs/uml_explorer.html) — Standalone, interactive HTML UML explorer with dynamic search, subsystem filters, and class inspector.
- [**docs/dimx-docs/uml_specifications.puml**](docs/dimx-docs/uml_specifications.puml) — Full PlantUML source code for rendering in PlantUML or IDE UML tools.

---

## Implementation Principles & Type Handling

- **Loose Scalar Typing**: In accordance with the DimensioneX design and PHP idiomatic behavior, **no scalar values in the game are strictly typed**. Attributes and properties (`int`, `bool`, `string`, `float`) are evaluated and coerced dynamically based on runtime context (e.g., `open=0` coerces cleanly to boolean `false`, `pickable` or `pickable=1` to boolean `true`, and numbers to their appropriate integer or string representations).
- **Responsive Web UI (`UIhtml`)**: Fully responsive web interface adapting automatically to any browser viewport, desktop screen, or mobile device without requiring manual screen size dropdowns or URL parameters. Features automatic landscape (desktop) and portrait (mobile `*, 35%, 15%`) orientation layouts, dynamic scene scaling, and dismissed message queues.
- **Native Data Structures**: Java `Dict` / `DictSorted` collections are represented via native PHP associative arrays with case-insensitive property lookup.
- **Persistent State**: Managed by `Dimx\PersistenceManager` with MySQL (PDO) support and transparent JSON file-based fallback.

---

## PHP Engine Quick Start

The PHP engine resides in [`php/`](php/):

```bash
# Direct access via Apache/XAMPP:
http://localhost/dimya/php/

# Or via PHP built-in server:
cd php
php -S localhost:8000
```

- **Game Client**: `http://localhost:8000/` or `http://localhost:8000/multiplayer.php`
- **Maintenance Console**: `http://localhost:8000/maint.php`
- **Mail Queue Worker & Signals**: Automatically processed WP-Cron style at the end of `multiplayer.php` requests (outside `WorldLock`, throttled to at most once every 10 seconds via `php/data/mail_worker_last_run.txt` — no external cron required). [`php/mail.php`](php/mail.php) handles public `?action=confirm&t=<token>` email verification links, `?action=recover` / `?action=recover&t=<token>` password recovery, `?action=pixel&t=<token>` 1×1 tracking pixels, and optional CLI/HTTP cron (`php php/mail.php` or `mail.php?action=process&key=<sha256_hash>`, printable via `php php/mail.php --print-key`).
- **Configuration**: [`php/config.php`](php/config.php) (template in [`php/config.sample.php`](php/config.sample.php) — configures `base_url`, `serverType` [`'public'` default or `'local'`], `db`, `mail` [`method`, `mailsrv`, `mailport`, `mailuser`, `mailpass`, `mailfromname`], `adminPasswd`, `world_file`, `tickLength` [default `30`s], `msgRefreshRate` [default `5`s for `#msgs` refresh in `UIhtml`], and `testBots`)

## Quick Guide for Hosting an easy-to-update game server

- Open a shell window and cd to your target domain/folder

```
git init -b main
git remote add origin https://github.com/cleoni/dimya
git sparse-checkout init --cone
git sparse-checkout set php
git fetch origin
git reset --hard origin/main
git branch -u origin/main main
```

Verify: Executing "git status", branch will result aligned with origin/main (working tree clean). In your work folder you will see just the contents of php/ (oltre ai file di configurazione presenti nella root).

only once, create a symbolic link so that the game engine will be called under "play":
```
ln -s php play

cp config.sample.php config.php
```
edit config.php then access:

```
https://yourdomain.com/play/multiplayer.php
```

**To update game engine**
```
git pull
```

### Mail Queue & Optional External Cron (`php/mail.php`)

By default, queued emails (`dimx_mail_queue`) are processed automatically in WP-Cron style at the end of `multiplayer.php` requests (outside `WorldLock`, throttled to at most once every 10 seconds via `php/data/mail_worker_last_run.txt`) — no external cron job is required.

If you also want to trigger the mail queue from an external cron job:

```bash
# Option 1: CLI cron
php /path/to/php/mail.php

# Option 2: HTTP cron via wget/curl (uses a one-way SHA-256 hash of adminPasswd, never plaintext)
# First print the hashed key for your configured adminPasswd:
php php/mail.php --print-key

# Then call mail.php with the printed hash (append &force=1 to bypass the 10-second cooldown):
wget -qO- "https://yourdomain.com/play/mail.php?action=process&key=<PRINTED_SHA256_HASH>"
```
