# DimensioneY World Definition (.DXW) Language Specification

> This specification is the authoritative reference for `.dxw` world definition files in the **DimensioneY** game engine (verified against [`DxwLoader.php`](../php/src/DxwLoader.php), [`World.php`](../php/src/World.php), [`Room.php`](../php/src/Room.php), [`Item.php`](../php/src/Item.php), [`Link.php`](../php/src/Link.php), [`Character.php`](../php/src/Character.php), [`Panel.php`](../php/src/Panel.php), [`Ctrl.php`](../php/src/Ctrl.php), [`Image.php`](../php/src/Image.php), and [`UIhtml.php`](../php/src/UIhtml.php)).

> [!NOTE]
> Features that are not yet implemented or only partially implemented are tagged inline with **unimplemented - available in DimensioneX only** or **partly implemented - fully available in DimensioneX**. Behavioral differences from DimensioneX are highlighted in **Difference with DimensioneX** boxes to help developers migrating existing worlds.

### Implementation Status Summary

| Feature | Status |
|---|---|
| `WORLD`: `NAME`, `IMAGESFOLDER`, `IMAGESFOLDER_LOCAL/PUBLIC`, `VERSION`, `AUTHOR`, `SITE`, `BGCOLOR` | Implemented (`NAME`, `VERSION`, `AUTHOR`, `SITE` stored as world properties and rendered on login form; `IMAGESFOLDER_LOCAL` and `IMAGESFOLDER_PUBLIC` selected according to `GameEngine::$serverType` / `config.php` `'serverType'`) |
| `WORLD`: `ENCODING` | **partly implemented - fully available in DimensioneX** (directive is ignored; encoding is auto-detected and non-UTF-8 input is converted from ISO-8859-1/Windows-1252) |
| `WORLD`: `AUTHOREMAIL`, `HELP`, `COUNTERHTML`, `SAVEGAME_PERSISTENCE`, `MUTING`, `INTERPHONE` | **unimplemented - available in DimensioneX only** (not parsed; `World::$interphone` keeps its default `1`) |
| `WORLD`: `CLUSTER` | Dropped (see **Difference with DimensioneX** in Section 3) |
| `Include` directive (any section) | Implemented (loads `.dxl` / `.dxw` libraries relative to parent file or HTTP URL, with independent parallel line counting per included file) |
| `GUI`: `SCENE SIZE`, `SCREEN SIZE`, [`SKINS`](SKINS.md), `LOGOSRC`, `HOOKS` | Implemented (`LOGOSRC` stored as `logoSrc`/`GUI.LOGOSRC` and rendered as lowest z-layer background in the login form; `HOOKS` dispatched via `GameEngine::dispatchHookCommand()`) |
| `GUI`: `SCENE LOOK`, `MAP`, `COMPASS`, `MSGLISTSIZE`, `SHOW PROPERTIES` | **unimplemented - available in DimensioneX only** (parsed and stored as world properties, but not used by the UI/engine) |
| `GUI`: `PANEL`, `PANEL ... VERSION OF`, controls (`BUTTON`, `CR`, `MAP`, `TEXTBOX`, `LABEL`, `DROPDOWN`, `DELETE`, `CMD`) | **unimplemented - available in DimensioneX only** (not parsed; only the built-in `default`/`chat` panels exist) |
| `GUI`: `PAGE` templates and placeholders | **unimplemented - available in DimensioneX only** (not parsed) |
| `ROOMS`: `ROOM`, `DEFAULT`, `NAME`, `DESCRIPTION`, `ATTRLIST`, `IMAGE` (+`SHOWAREA`) | Implemented (`PANEL` is **unimplemented - available in DimensioneX only** — stored as property only) |
| `LINKS`: `LINK`, `MLINK`, `NAME`, `DESCRIPTION`, `ATTRLIST`, `ICON`, `SHOW`, `IMAGE` | Implemented (`IMAGE` is **partly implemented - fully available in DimensioneX**: no orientation/`SHOWAREA`) |
| `CHARACTERS`: global `ATTRLIST`, `CHARACTER`, `NAME`, `DESCRIPTION`, `POSITION`, `ATTRLIST`, `ACCEPTS`, `ICON`, `SHOW`, `IMAGE` | Implemented (`IMAGE` is **partly implemented - fully available in DimensioneX**: `N` face only, no orientation/`SHOWAREA`) |
| `CHARACTERS`: `CAPACITY`, `VOLUME` | **unimplemented - available in DimensioneX only** (not parsed; class defaults 5/10 always used) |
| `ITEMS`: `ITEM`, `VEHICLE` and all sub-directives | Implemented |
| `SETS`: `ARRAY`, `SET` | Implemented using native PHP arrays (see **Difference with DimensioneX** in Section 11) |
| `SCRIPTS`: `EVENT`, `SUB`, `FUNCTION` | Implemented |

---

## Table of Contents

1. [Overview & General Syntax Rules](#1-overview--general-syntax-rules)
2. [Document Structure](#2-document-structure)
3. [The WORLD Section](#3-the-world-section)
4. [The GUI Section](#4-the-gui-section)
   - [Scene & Display Settings](#41-scene--display-settings)
   - [External Hooks (HOOKS)](#42-external-hooks-hooks)
   - [Panel Definitions (PANEL)](#43-panel-definitions-panel)
   - [Controls (BUTTON, CR, MAP, TEXTBOX, LABEL, DROPDOWN, DELETE, CMD)](#44-controls)
   - [Page Templates (PAGE)](#45-page-templates-page)
5. [The ROOMS Section](#5-the-rooms-section)
   - [Room Definition & Attributes](#51-room-definition--attributes)
   - [Multi-Directional Imagery & Sky Color](#52-multi-directional-imagery--sky-color)
6. [Show Modes & Image Syntax](#6-show-modes--image-syntax)
   - [Show Modes (SHOW)](#61-show-modes-show)
   - [Image Descriptors (IMAGE) & Show Areas](#62-image-descriptors-image--show-areas)
7. [Attributes & Property Semantics (ATTRLIST)](#7-attributes--property-semantics-attrlist)
   - [Syntax & Loose Scalar Typing](#71-syntax--loose-scalar-typing)
   - [Standard Engine Attributes](#72-standard-engine-attributes)
   - [Display Rules (Capital Letter Rule)](#73-display-rules-capital-letter-rule)
   - [Capacity & Volume Physical Simulation](#74-capacity--volume-physical-simulation)
8. [The LINKS Section (LINK & MLINK)](#8-the-links-section-link--mlink)
9. [The CHARACTERS Section](#9-the-characters-section)
   - [Global Character Attributes](#91-global-character-attributes)
   - [Character Definition (NPCs & Agents)](#92-character-definition-npcs--agents)
10. [The ITEMS Section (ITEM & VEHICLE)](#10-the-items-section-item--vehicle)
    - [Interactive Items](#101-interactive-items)
    - [Vehicles & Passenger Transport](#102-vehicles--passenger-transport)
11. [The SETS Section (ARRAY & SET)](#11-the-sets-section-array--set)
12. [The SCRIPTS Section](#12-the-scripts-section)
13. [File Inclusion Directive (Include)](#13-file-inclusion-directive-include)
14. [Reference Parsing Grammar Summary](#14-reference-parsing-grammar-summary)

---

## 1. Overview & General Syntax Rules

A DimensioneY world is defined in a plain-text source file bearing the `.dxw` extension. A single file can describe a full interactive multiplayer world or load modular definitions using `Include` statements.

### Key Syntax Rules:
* **Encoding**: Text files are expected to be encoded in **UTF-8** by default. Non-UTF-8 input (ISO-8859-1 / Windows-1252) is auto-detected and converted.
* **Line-Oriented**: Each directive or definition is written on its own line.
* **Case-Insensitive Directives**: Section tags (`WORLD`, `GUI`, `ROOMS`, `LINKS`, `CHARACTERS`, `ITEMS`, `SETS`, `SCRIPTS`), keywords, and property names are case-insensitive in parser interpretation.
* **Whitespace & Indentation**: Leading and trailing tabs or spaces are ignored. Indentation is purely cosmetic.
* **Comments**: Any text following a single quote (`'`) up to the end of the line is treated as a comment and ignored by the parser:
  ```text
  ' This is a comment
  ROOM beach ' Comment after directive
  ```
* **Identifiers**: IDs for rooms, items, characters, links, and panels must consist of alphanumeric characters (`[a-zA-Z0-9_]`) without spaces or special punctuation.
* **Loose Scalar Typing**: In accordance with the DimensioneY runtime architecture, scalar values (integers, booleans, floating-point numbers, and strings) are **not strictly typed**. They behave dynamically according to context:
  * Booleans accept `1`, `0`, `true`, `false`, `yes`, `no`, `on`, `off`.
  * Numeric attributes can be read as strings or integers.
  * Empty attribute flags (e.g. `pickable` without `=`) default to `true` / `1`.

---

## 2. Document Structure

A complete `.dxw` file consists of seven optional inner sections enclosed within a root `WORLD ... END_WORLD` block:

```text
WORLD
    NAME            World Title
    IMAGESFOLDER    http://www.domain.com/pics/
    ...

    GUI
        ...
    END_GUI

    ROOMS
        ...
    END_ROOMS

    LINKS
        ...
    END_LINKS

    CHARACTERS
        ...
    END_CHARACTERS

    ITEMS
        ...
    END_ITEMS

    SETS
        ...
    END_SETS

    SCRIPTS
        ...
    END_SCRIPTS

END_WORLD
```

All inner sections are optional. Each inner section has a matching closing tag (`END_GUI`, `END_ROOMS`, `END_LINKS`, `END_CHARACTERS`, `END_ITEMS`, `END_SETS`, `END_SCRIPTS`).

---

## 3. The WORLD Section

The `WORLD` section defines global metadata, network configuration, and multimedia base paths.

### Syntax:
```text
WORLD
    NAME                  <title>
    IMAGESFOLDER          <url>
    [ IMAGESFOLDER_LOCAL  <local_url> ]
    [ IMAGESFOLDER_PUBLIC <public_url> ]
    [ ENCODING            UTF-8 | ANSI ]
    [ VERSION             <version_string> ]
    [ AUTHOR              <author_name> ]
    [ AUTHOREMAIL         <email> ]
    [ SITE                <website_url> ]
    [ HELP                <help_url> ]
    [ COUNTERHTML         <html_string> ]
    [ INTERPHONE          0 | 1 | 2 ]
    [ SAVEGAME_PERSISTENCE 0 | 1 | 2 ]
    [ MUTING              0 | 1 | 2 | 3 ]
    [ Include             "library.dxl" ]
    ...
END_WORLD
```

### Directive Reference:

| Directive | Type | Default | Description |
|---|---|---|---|
| `NAME` | String | *Required* | Title of the world and default identifier. |
| `IMAGESFOLDER` | URL | (none) | Base URL for images and sounds. Must end with a trailing forward slash `/`. Never use Windows backslashes `\`. |
| `IMAGESFOLDER_LOCAL` | URL | (none) | Asset path prioritized when running in local development mode (`serverType = 'local'` in `config.php` / `GameEngine::$serverType`). |
| `IMAGESFOLDER_PUBLIC` | URL | (none) | Asset path prioritized when deployed to production (`serverType = 'public'` in `config.php` / `GameEngine::$serverType`, default). |
| `ENCODING` | Keyword | `UTF-8` | Source file character encoding (`UTF-8` or `ANSI`). **partly implemented - fully available in DimensioneX** (directive is ignored; encoding is auto-detected and non-UTF-8 input is converted from ISO-8859-1/Windows-1252). |
| `VERSION` | String | `1.0` | World script version (independent of engine version). |
| `AUTHOR` | String | `""` | Creator name or organization (stored in world property `author` and rendered in the login form). |
| `AUTHOREMAIL` | String | `""` | Contact email address. **unimplemented - available in DimensioneX only** (not parsed). |
| `SITE` | URL | `""` | Official website URL for the game world (stored in world property `site` and rendered as a link in the login form). |
| `HELP` | URL | `""` | Link opened when a player clicks the "Help" command button. **unimplemented - available in DimensioneX only** (not parsed). |
| `COUNTERHTML` | HTML | `""` | Optional HTML snippet for visitor analytics or counter scripts. **unimplemented - available in DimensioneX only** (not parsed). |
| `INTERPHONE` | Integer | `1` | Chat broadcast range (`0` = same room only, `1` = world-wide with private enclosed items/vehicles, `2` = global world-wide). **unimplemented - available in DimensioneX only** (not parsed by `DxwLoader`; `World::$interphone` stays at `1` unless set by script). |
| `SAVEGAME_PERSISTENCE` | Integer | `2` | Profile validity across restarts (`0` = reset on restart, `1` = reset if `VERSION` changes, `2` = permanently preserved). **unimplemented - available in DimensioneX only** (not parsed). |
| `MUTING` | Integer | `2` | Chat moderation filter (`0` = Off, `1` = Censor, `2` = 1-minute mute, `3` = Cumulative penalty). **unimplemented - available in DimensioneX only** (not parsed). |
| `BGCOLOR` | Color | `#000040` | Scene background color for transparent scene images (parsed in the `WORLD` section). |

> [!NOTE]
> **Difference with DimensioneX**: The `CLUSTER` directive (and `MoveOutside` instruction) for multi-area clustered worlds has been dropped in DimensioneY. If migrating a clustered DimensioneX world, combine all game objects and scripts into a single `.dxw` world file.


### Media Resolution & Subfolder Deployment (`base_url` + `IMAGESFOLDER`)

The runtime URL for all media assets (scene pictures, sprites, sound files) is computed by concatenating `config.php`'s `'base_url'` and `.dxw`'s `IMAGESFOLDER`:

Asset URL=`config[′base_url′]` + `WORLD.IMAGESFOLDER` + filename

When deploying DimensioneY inside an application subfolder (e.g. `http://localhost/game1/`), beware of duplicate path segments:

| Configuration Pattern | `config['base_url']` | `.dxw` `IMAGESFOLDER` | Resolved URL Example | Verdict |
|---|---|---|---|---|
| **Recommended (App Base)** | `http://localhost/game1` | `/pics/` | `http://localhost/game1/pics/...` | **Correct** |
| **Server Root Base** | `http://localhost` | `/game1/pics/` | `http://localhost/game1/pics/...` | **Correct** |
| **Duplicate Path Bug** | `http://localhost/game1` | `/game1/assets/images/` | `http://localhost/game1/game1/assets/images/...` | ❌ **Broken (404)** |

*Rule:* If `'base_url'` contains the application folder (`/game1`), never repeat `/game1/` inside `IMAGESFOLDER`.

---

## 4. The GUI Section

The `GUI ... END_GUI` block configures the graphical client appearance, screen resolutions, custom control panels, external HTTP hooks, and HTML page templates.

### 4.1 Scene & Display Settings

```text
GUI
    [ SCENE SIZE       350x235 ]
    [ SCREEN SIZE      800x600 ]
    [ SCENE LOOK       1STPERSON | 3RDPERSON ]
    [ LOGOSRC          gamelogo.jpg ]
    [ MAP              gamemap.jpg ]
    [ COMPASS          true | false ]
    [ MSGLISTSIZE      3 ]
    [ SKINS            skin1.dxs,skin2.dxs,default ]
    [ SHOW PROPERTIES  Health,Strength,Cash ]
    [ HOOKS            cmd1=event1,cmd2=event2 ]
    ...
END_GUI
```

* **`SCENE SIZE <W>x<H>`**: Dimensions in pixels for the typical room image (default: `350x235`). SHOWAREA and ONSCREEN coordinates are based on this declared value.
* **`SCREEN SIZE <W>x<H>`**: Target design screen resolution (default: `800x600`). Specifies the monitor resolution the world designer tested against.
* **Responsive Web Browser UI (`UIhtml`)**:
  * The web interface is **fully responsive** and adapts automatically to any browser viewport, desktop screen, tablet, or smartphone.
  * **No URL Parameters / No Login Dropdown**: There is **no dropdown list in the login form** to choose a screen size, nor are `width` or `height` query parameters required when calling `multiplayer.php`. The client browser automatically measures viewport dimensions and dynamically applies responsive CSS layouts.
  * **Landscape Layout**:
    * **Row 1 (Top, 85% height)**: Divided horizontally into **Scene (`#scene`)** (left, filling available width, containing **Display DIV (`#display`)** room scene/description and **Dashboard (`#dashboard`)** navigation/occupants/inventory/stats side-by-side) and **Ctrls (`#ctrls`)** (right, 300px controls panel).
    * **Row 2 (Bottom, 15% height)**: **Msgs (`#msgs`)** spanning full width (messages console with alternating `#101040` / `#313161` row stripes and dismiss buttons, refreshed automatically every `msgRefreshRate` seconds as configured in `php/config.php`, default `5`s).
  * **Portrait / Mobile Layout (`width < height`)**:
    * Automatically rearranges the three main DIVs into vertically stacked, full-width rows:
      1. **Scene (`#scene`, Scene Frame)**: Placed on top across full width, dynamically receiving all remaining height (`*`). Inside Scene, row disposition is preserved with Display DIV (`#display`, scene + description) on the left and Dashboard (`#dashboard`, navigation + inventory + stats) on the right.
      2. **Ctrls (`#ctrls`, Controls Frame)**: Positioned directly below Scene across full width, occupying **35%** of total viewport height (`35vh`).
      3. **Msgs (`#msgs`, Messages Frame)**: Bottom row across full width, occupying **15%** of total viewport height (`15vh`).
* **Proportional Scene & Sprite Scaling (`factorx`)**:
  * In DimensioneY (`UIhtml`), viewport scene elements and on-screen coordinates are proportionally scaled based on the ratio between the client's screen width and the world's design screen width.
  * In `UIhtml::getFactorX()`, client screen width is capped at **1024px** on desktop screens to preserve comfortable vertical reading space for the description and messages console (`#consoleBox`) below the scene:
    $$\text{effectiveWidth} = \min(\text{client.screenwidth}, 1024)$$
    $$\text{factorx} = \frac{\text{effectiveWidth}}{\text{world.screenwidth}}$$
  * Notice that only **width** is used to determine `factorx` for uniform aspect-ratio scaling.
  * **Example (1366x768 or 1280x800 Desktop Display)**:
    When a player accesses the game on a standard 1280x800 or 1366x768 desktop monitor, the effective width is capped at 1024px:
    $$\text{factorx} = \frac{1024}{800} = 1.28$$
    For a default room scene with dimensions $350 \times 235$ (scaled via $(350-3) \times 1.28$ and $(235+1) \times 1.28 - 1$):
    $$\text{width} = \text{int}(1.28 \times 347) = 444\text{px}$$
    $$\text{height} = \text{int}(1.28 \times 236) - 1 = 301\text{px}$$
* **`SCENE LOOK <mode>`** **unimplemented - available in DimensioneX only** (parsed and stored as world property `sceneLook`; avatar is never drawn in the scene): 
  * `1STPERSON` (default): Standard view; avatar is not drawn inside the room scene.
  * `3RDPERSON`: Avatar is rendered inside the room scene.
* **`LOGOSRC <filename | URL>`**: Title logo graphic stored as `logoSrc` / `GUI.LOGOSRC` and rendered as the lowest z-layer background on the login form.
* **`MAP <filename | URL>`**: Default mini-map image (recommended size: `200x200`). **unimplemented - available in DimensioneX only** (parsed and stored as `map`, no mini-map is rendered).
* **`COMPASS <true | false>`**: If `true`, the navigation compass is permanently shown in the top bar; if `false`, only shown in rooms with multiple view angles. **unimplemented - available in DimensioneX only** (parsed and stored as `compass`; `UIhtml` always uses its own navpad logic).
* **`MSGLISTSIZE <int>`**: Maximum number of speech/event messages retained in the active console box (default: `3`). **unimplemented - available in DimensioneX only** (parsed and stored as `msgListSize`).
* **`SKINS <list>`**: Comma-separated list of available skin definition files (`.dxs`), remote `.dxs` URLs, or `default`. See the complete [**Skins & `.dxs` Specification (`docs/SKINS.md`)**](SKINS.md) for skin principles, `SKINFOLDER` resolution rules, and `.dxs` directives.
* **`SHOW PROPERTIES <list>`**: Explicit list of object properties exposed in the player UI stats panel. (See [Display Rules](#73-display-rules-capital-letter-rule)). **unimplemented - available in DimensioneX only** (parsed and stored as `showproperties`, not consulted by `UIhtml`).

### 4.2 External Hooks (HOOKS)

Enables external web applications or services to interact with the game server via HTTP GET/POST (`GameEngine::dispatchHookCommand()`):

```text
GUI
    HOOKS  findobj=doFindObj, score=reportScore
END_GUI
```

* **Invocation URL**: `http://server/dimya/php/multiplayer.php?cmd=findobj&obj=sword`
* Triggers the corresponding SmallBasic `Function doFindObj(obj)` or `EVENT` and returns outputs produced by `Print` as a `direct_html` response.

---

### 4.3 Panel Definitions (PANEL)

> **unimplemented - available in DimensioneX only**: `DxwLoader` does not parse `PANEL ... VERSION OF`, nor the control directives below (`BUTTON`, `CR`, `MAP`, `TEXTBOX`, `LABEL`, `DROPDOWN`, `DELETE`, `CMD`, `ICON`, `IMAGE` inside panels). DimensioneY provides built-in `default` and `chat` panels (`Panel::createDefaultPanel()`); `connect`, `connecting`, and `exiting` are handled directly by the UI rather than `Panel` objects. Room/item `PANEL` references are stored as properties only.

Panels define the command buttons, text boxes, and dropdown menus available to players:

```text
PANEL <panelId> [VERSION OF <parentPanelId>]
    [control definitions ...]
```

#### Pre-Defined Panel IDs:
* **`default`**: Main gameplay panel loaded on world start.
* **`chat`**: Simplified communication panel (speech box + exits + logout).
* **`connect`**: Initial connection / character selection screen.
* **`connecting`**: Password login screen for existing profiles.
* **`exiting`**: Confirmation screen when issuing `logout`.

#### Panel Inheritance (`VERSION OF`):
Creates a modified version of an existing panel, inheriting its controls while allowing addition or removal:
```text
PANEL custom_beach VERSION OF default
    DELETE search
    BUTTON dig, "Dig", "Dig into the sand!", onDig
END_GUI
```

---

### 4.4 Controls

Controls are declared inside `PANEL` blocks:

#### 1. BUTTON
```text
' Syntax #1: Standard text button
BUTTON id, "Label", "ToolTipText", Event [, EventModel]

' Syntax #2: Icon-enhanced button
BUTTON id, "BalloonText", "ToolTipText", Event [, EventModel]
    ICON src

' Syntax #3: Image button
BUTTON id, "BalloonText", "ToolTipText", Event [, EventModel]
    IMAGE [widthxheight] src

' Syntax #4: Quick reference to standard default command
BUTTON id
    [ICON src]
```

* **Reserved Built-in Button IDs**: `click`, `go`, `rotate`, `look`, `use`, `use2`, `open`, `close`, `pick`, `drop`, `search`, `hide`, `put`, `give`, `enter`, `exit`, `say`, `save`, `login`, `logout`, `rotr`, `rotl`. See [**COMMANDS.md**](COMMANDS.md) for the full engine command reference and execution semantics.
* **Event Models**:
  * `(none)`: No parameters passed.
  * `O`: 1 object parameter (`$OWNER`).
  * `OO`: 2 object parameters (`$OWNER`, `$TARGET`).
  * `T`: 1 text parameter (`$TARGET`).
  * `TO`: 1 text parameter, 1 object parameter.

#### 2. CR
Carriage return / line break in the control layout.
```text
CR
```

#### 3. MAP
Renders the navigation mini-map in the panel.
```text
MAP
```

#### 4. TEXTBOX
Text entry input field (accessible in scripts via `input("txtBox")` or custom ID):
```text
TEXTBOX [id]
```

#### 5. LABEL
Displays text or custom inline HTML in the control panel. If the label string begins with `@`, the remainder is evaluated at runtime as a SmallBasic expression or function call (e.g. `LABEL "@privacytext()"`):
```text
LABEL "<b>Choose your action:</b>"
LABEL "@privacytext()"
```

#### 6. DROPDOWN
Dynamic dropdown select box:
```text
DROPDOWN id, SetExpression, DefaultValue [, WorkingModel]
```
* Example: `DROPDOWN choices, "$OWNER.setChoices", 0001`

#### 7. DELETE
Removes an inherited control from the parent panel:
```text
DELETE _sep3
DELETE search
```

#### 8. CMD
Invisible command handler mapped to client interactions without rendering a UI button (e.g. `CMD click`).
```text
CMD id
```

---

### 4.5 Page Templates (PAGE)

> **unimplemented - available in DimensioneX only**: `PAGE` directives and the placeholders below are not parsed; a `Page` class exists in `php/src/Page.php` but is not populated from `.dxw` files.

Defines custom full-screen HTML layouts using template placeholders:
```text
PAGE <viewId>, <template_path_or_url>
```

#### Supported Placeholders:
| Placeholder | Replaced With |
|---|---|
| `$scene` | Scene graphic with focus items overlay. |
| `$icons` | Icons list of objects/characters present in the current room. |
| `$navpad` | Directional navigation pad (compass buttons). |
| `$inventory` | Player's inventory list. |
| `$banner` | Title banner of the focused entity. |
| `$properties` | List of player's displayed attributes. |
| `$display` | Player's personal message / narration console. |

---

## 5. The ROOMS Section

The `ROOMS ... END_ROOMS` block defines the geographical spaces in the game world.

### 5.1 Room Definition & Attributes

> **partly implemented - fully available in DimensioneX**: Room `PANEL` is stored as property `panel` only, and `mapx`/`mapy` exist on `Room`, but custom panels and mini-maps are not rendered.

```text
ROOM <id> [DEFAULT]
    NAME         <Display Name>
    [DESCRIPTION <text | @function($AGENT)>]
    [ATTRLIST    <key=value,...>]
    [PANEL       <panelId>]
    [IMAGE       [orientation] [WxH] [SHOWAREA x1,x2,y] <url>]
    ...
```

* **`id`**: Unique alphanumeric room identifier.
* **`DEFAULT`**: Keyword designating the entry / spawn room for newly connecting players.
* **`NAME`**: User-facing room title.
* **`DESCRIPTION`**: Text displayed on entry or `look`.
  * **Dynamic Descriptions**: Prefixing with `@` executes a function at runtime:
    ```text
    DESCRIPTION @getRoomDesc($AGENT)
    ```
* **`PANEL`**: Assigns a room-specific control panel (overrides the world default).
* **`ATTRLIST`**: Room properties (e.g. `mapx=100,mapy=200` for map position tracking).

### 5.2 Multi-Directional Imagery & Sky Color

Rooms can define multiple scene images mapped to cardinal viewpoints (`N`, `S`, `E`, `W`, `U`, `D`), providing 360-degree rotation:

```text
ROOM pathgate
    NAME        The gate
    DESCRIPTION The path connects a hill with a cliff.
    IMAGE   N   pathgaten.jpg
    IMAGE   S   SHOWAREA 100,-1,-1  pathgates.jpg
    IMAGE   W   pathgatew.jpg
    IMAGE   E   SHOWAREA -1,-1,0    pathgatee.jpg
```

* **Sky Color**: For transparent scene images (GIF/PNG), the background sky color can be configured via `WORLD.bgcolor` (e.g. `bgcolor="#003355"`).

---

## 6. Show Modes & Image Syntax

### 6.1 Show Modes (SHOW)

Controls how items and characters are visualised within their container or room:

```text
SHOW <showMode> [showX,showY [FOR showForUrl]]
```

| Mode | Numeric Code | Typical For | Description |
|---|---|---|---|
| `OFFSCREEN` | `0` | `ITEM` (default) | Represented as an icon in the sidebar / items list outside the scene picture. If an `IMAGE` (or `ZOOMIMAGE`) is specified, clicking or looking at the item zooms it onto the refreshed scene over the semi-transparent fader overlay (`picFader`). |
| `ONSCREEN` | `1` | `CHARACTER` (default) | Rendered as a full sprite directly over the room scene image. |
| `ICON` | `2` | Interactive props | Rendered as a clickable icon placed directly on the scene image. |

#### Coordinate System & Positioning (`showX, showY`):
* **Cartesian Origin**: Coordinates `(0, 0)` represent the **lower-left** corner of the scene picture.
* **HTML Top-Down Transformation** (from Cartesian Y to screen pixels):
  $$\text{screenX} = 1 + \text{showX}$$
  $$\text{screenY} = \text{roomHeight} - \text{showY} - \text{objectHeight}$$
* **Default Placement & The `-1` Special Coordinate (KB Article #013)**:
  * Passing `-1` for either coordinate (or omitting coordinates entirely, e.g. `SHOW ICON` or `SHOW ONSCREEN`) instructs the engine to use automatic placement on the scene's baseline:
    * **`showX = -1`**: The engine assigns a horizontal position between the baseline bounds ($x_1$ and $x_2$ from `SHOWAREA`, defaulting to $0$ and $\text{roomWidth}$).
    * **`showY = -1` (The Dual Baseline Principle)**:
      * **Characters / Sprites**: Placed on the **primary baseline**, located at **10% of the scene's height** from the bottom ($y = 0.10 \times \text{roomHeight}$, or $y$ from `SHOWAREA`).
      * **Items / Icons**: Placed on an implicit **secondary lower baseline at half-height** ($y = 0.05 \times \text{roomHeight}$, or $\text{baseline} / 2$) so items sit in front of players/characters and are never occluded by them.
* **Proportional Viewport Scaling (`factorx`)**:
  When rendered for a client with scaling factor $\text{factorx} = \frac{\text{client.screenwidth}}{\text{world.screenwidth}}$:
  $$\text{left} = \text{round}(\text{factorx} \times \text{screenX})$$
  $$\text{top} = \text{round}(\text{factorx} \times \text{screenY})$$
  $$\text{objectWidth} = \text{round}(\text{factorx} \times \text{designWidth})$$
  $$\text{objectHeight} = \text{round}(\text{factorx} \times \text{designHeight})$$
  *(For `ICON` mode, `designWidth = designHeight = world.iconSize`, default 16px).*

#### Placement Examples:
* **Example 1 — Corner Placement**:
  ```text
  ITEM trash
      SHOW ONSCREEN 250,0
  ```
  On a $350 \times 235$ scene with a $100\text{px}$ wide trash graphic, $x = 350 - 100 = 250$ places it at the right edge; $y = 0$ places it sitting directly on the bottom border of the scene canvas.
* **Example 2 — Specific Altitude with Random Horizontal Position**:
  ```text
  ITEM butterfly
      SHOW ICON -1,100
  ```
  $x = -1$ uses the default horizontal placement, while $y = 100$ positions the butterfly higher up on the canvas (e.g. in the air).

#### Concrete Example (`world2.dxw` — `switch`):
```text
ITEM switch
    NAME        a switch
    DESCRIPTION What is this switch for?
    POSITION    bungalow
    ICON        icoInterruttore.gif
    IMAGE       77x111  interruttore.gif
    SHOW        ICON 62,68
```
1. **At Design Baseline (800x600 display, 350x235 room)**:
   * $\text{showX} = 62$, $\text{showY} = 68$.
   * $\text{objectWidth} = 16$, $\text{objectHeight} = 16$ (from `ICON`).
   * $\text{screenX} = 1 + 62 = 63\text{px}$.
   * $\text{screenY} = 235 - 68 - 16 = 151\text{px}$.
2. **On Player's 1280x800 Desktop Display** (capped at 1024px $\rightarrow \text{factorx} = 1024 / 800 = 1.28$):
   * Room image: $(350 - 3) \times 1.28 = \mathbf{444\text{px}}$ wide, $(235 + 1) \times 1.28 - 1 = \mathbf{301\text{px}}$ high.
   * Switch icon position: $\text{left} = \text{round}(1.28 \times 63) = \mathbf{81\text{px}}$, $\text{top} = \text{round}(1.28 \times 151) = \mathbf{193\text{px}}$.
   * Switch icon dimensions: $\text{round}(1.28 \times 16) = \mathbf{20\text{px}} \times \mathbf{20\text{px}}$.

#### Stacking Order (HTML z-index Layers):
In `UIhtml`, scene graphics are stacked in layers from bottom to top:
1. **Layer 0 (`z-index: 0`)**: Background color box (`.scene_background`), rendered if scene image has transparency (`.gif` / `.png`). Uses `BGCOLOR` (default `#9DB9E9`).
2. **Layer 2 (`z-index: 2`)**: Main room scene picture (`.scene_image`).
3. **Layer 3 (`z-index: 3`)**: Room atmospheric/weather effect image (`.scene_effect`).
4. **Layers 6–14 (`z-index: 6..14`)**: Room links, exits, and passages.
5. **Layers 15–204 (`z-index: 15..204`)**: Room contents (items and characters). Depth-sorted by vertical position so entities closer to the viewer (lower in the frame) render on top of entities farther back:
   $$\text{stackpos} = \text{proportion}(\text{imheight} - \text{showY}, 0, \text{imheight}, 15, 204)$$
6. **Layer 201 (`z-index: 201`)**: Vehicle and container interior graphics (`.vehicle_interiors`).
7. **Layers 206–254 (`z-index: 206..254`)**: Internal contents of vehicles and containers.
8. **Layer 255 (`z-index: 255`)**: Fader overlay mask (`.fader_box` using `picFader`).
9. **Layers 256–260 (`z-index: 256..260`)**: Currently focused / inspected object (`focus`).

* **`FOR <showForUrl>`**: Binds the explicit `showX,showY` coordinates to a specific scene image file:
  * When the current room scene picture matches `<showForUrl>`, the object is rendered at `(showX, showY)`.
  * When the current room has multiple directional faces and `<showForUrl>` belongs to a **different face of the same room**, the object is hidden on the current face (`showit = false`).
  * When the object has been moved or dropped into **another room** whose scene image(s) do not include `<showForUrl>`:
    * If the object is a **`Link`**, it is not shown (`showit = false`).
    * If the object is an **`Item`** or **`Character`**, it is still displayed in the room, but `showX` and `showY` are invalidated (`xvalid = false`, `yvalid = false`) so it falls back to automatic `SHOWAREA` baseline placement on the floor instead of floating at coordinates meant for another room's background picture.

---

### 6.2 Image Descriptors (IMAGE) & Show Areas

```text
IMAGE [orientation] [dimensions] [SHOWAREA [x1],[x2],y] <url>
```

* **Orientation**: `N`, `S`, `E`, `W`, `U`, `D`.
* **Dimensions**: Formatted as `WIDTHxHEIGHT` in pixels (e.g. `120x130`, `400x300`).
* **`SHOWAREA x1,x2,y`**: Defines the ground baseline zone for randomly positioned entities:
  * `x1`: Left horizontal boundary (default: `0`).
  * `x2`: Right horizontal boundary (default: picture width).
  * `y`: Vertical baseline height from bottom (default: 10% of image height).
  * Pass `-1` to accept the default value (e.g. `SHOWAREA -1,-1,20`).
* **URL Resolution**:
  * Starts with `http://` or `https://` $\rightarrow$ Absolute remote URL.
  * Starts with `/` $\rightarrow$ Relative to web server root.
  * Relative filename $\rightarrow$ Resolved against `IMAGESFOLDER`.

---

## 7. Attributes & Property Semantics (ATTRLIST)

### 7.1 Syntax & Loose Scalar Typing

`ATTRLIST` specifies a comma-separated list of attributes:

```text
ATTRLIST  pickable, open=0, locked=1, Health=100, Price=15.50
```

* **Flag Syntax**: A key without `=value` defaults to `true` (or `1`).
* **Engine Scalar Typing Rule**: **No scalar values in the game are strictly typed.** All scalar values must be coerced dynamically in PHP context:
  * `open=0` $\rightarrow$ Boolean `false` on boolean properties.
  * `pickable=1` $\rightarrow$ Boolean `true`.
  * `Health=10` $\rightarrow$ Integer `10`.
  * Contextual conversions between `int`, `bool`, and `string` must not trigger PHP `TypeError` exceptions.

---

### 7.2 Standard Engine Attributes

| Attribute | Applies To | Default | Meaning |
|---|---|---|---|
| `open` | Link, Item | `1` (Item `0`) | Whether passage or container is currently open. |
| `openable` | Link, Item | `1` | Whether player can open it (`openable=0` for sealed chests). |
| `locked` | Link, Item | `0` | Whether opening requires unlocking with a key. |
| `pickable` | Item | `0` | If `1` or present, player can take the item into inventory. |
| `hidden` | Item, Character | `0` | If `1`, hidden from normal view until discovered by `search`. |
| `hideable` | Item | `1` | If `0`, cannot be hidden by players (Vehicles default to `0`). |
| `type` | Item, Character | `"generic"` | Type taxonomy in `type.subtype` format (e.g. `weapon.sword`). |
| `mapx`, `mapy` | Room | `0, 0` | Coordinates on the mini-map graphic for player marker tracking. |

---

### 7.3 Display Rules (Capital Letter Rule & STATS Box)

* **Automatic Stats Display**: As a rule of thumb, all player attributes defined in the DXW source with the `ATTRLIST` directive (either globally under `CHARACTERS` or specifically on a character/player) are displayed in the **📊 Stats** sidebar box in the HTML client (`UIhtml`) **if and only if** their names begin with an **uppercase letter** (e.g. `Health`, `Strength`, `Skill`, `Score`, `Magic`).
* **Hidden Internal Attributes**: Properties starting with lowercase letters (e.g. `open`, `locked`, `hidden`, `mapx`, `type`) are treated as internal engine or private variables and are never shown in the player's Stats box.
* **Carrying & Capacity Hidden from STATS**: Player carrying count and capacity limits (e.g. `Carrying: 0/5`) are internal physics engine constraints and are never displayed in the STATS box. Players see what items they carry directly in their Inventory list, without being told the exact numeric storage cap.

---

### 7.4 Capacity & Volume Physical Simulation

Every entity participates in a physical volume/capacity model:

| Object Type | Default CAPACITY | Default VOLUME |
|---|---|---|
| `CHARACTER` / `Player` | `5` units | `10` units |
| `ITEM` | `5` units | `1` unit |
| `VEHICLE` | `10` units | `10` units |

* A player with capacity 5 can carry five 1-unit items, or one 3-unit item and one 2-unit item.
* Setting `volume=0` makes an item weightless/volumeless (ideal for gold coins, keys, spells).
* Containers (chests, closets, vehicles) can define large capacities (e.g. `capacity=1000`).

---

## 8. The LINKS Section (LINK & MLINK)

The `LINKS ... END_LINKS` block defines passages between rooms:

* **`LINK`**: Bidirectional connection (creates passage in both directions).
* **`MLINK`**: Monodirectional / one-way connection.

### Syntax:
```text
LINK  <id> <from_room>-<to_room> [orientation]
    NAME        <name | *>
    [DESCRIPTION <text>]
    [ATTRLIST   <attributes>]
    [ICON       <icon_url>]
    [SHOW       <show_type>]
    [IMAGE      <image_definition>]
```

* **`IMAGE` on Links**: **partly implemented - fully available in DimensioneX** — link `IMAGE` ignores orientation and `SHOWAREA`; the image is stored as the `N` face only.
* **Orientation**: `N`, `S`, `E`, `W`, `U` (Up), `D` (Down).
* **Name Wildcard (`*`)**: Using `*` automatically generates the direction name from the orientation (e.g. "North", "Down").
* **Example**:
  ```text
  LINK door1 beach-bungalow E
      NAME      wooden door
      ATTRLIST  open=0,locked
      ICON      icoDoor.gif
  ```

---

## 9. The CHARACTERS Section

### 9.1 Global Character Attributes
Defining an `ATTRLIST` directly under `CHARACTERS` applies default attributes to **all** characters and connecting players:

```text
CHARACTERS
    ATTRLIST Health=10, Strength=1, Dexterity=1
    ...
END_CHARACTERS
```

### 9.2 Character Definition (NPCs & Agents)

```text
CHARACTER <id> [DEFAULT]
    NAME        <Full Name>
    [DESCRIPTION <text>]
    [POSITION   <room_id>]
    [ATTRLIST   <attributes>]
    [ACCEPTS    <* | item_ids | type_ids>]
    [ICON       <icon_url>]
    [CAPACITY   <int>]      ' unimplemented - available in DimensioneX only
    [VOLUME     <int>]      ' unimplemented - available in DimensioneX only
    [SHOW       <showMode [x,y]>]
    [IMAGE      [dimensions] <url>]
```

* **`CAPACITY` / `VOLUME` (characters)**: **unimplemented - available in DimensioneX only** (`DxwLoader` does not read them inside `CHARACTER`; `Character` constructor defaults of capacity 5 and volume 10 always apply).
* **Character `IMAGE`**: **partly implemented - fully available in DimensioneX** (only a single image on the `N` face with optional `WxH` is supported; no orientation or `SHOWAREA`).
* **`ACCEPTS`**: Comma-separated list of accepted items or types. Wildcard `*` accepts anything. By default, NPCs accept no items from players.
* **`DEFAULT`**: Marks this character as the system default announcer voice (`SYS`).

---

## 10. The ITEMS Section (ITEM & VEHICLE)

### 10.1 Interactive Items

```text
ITEM <id>
    NAME         <Display Name>
    [DESCRIPTION <text>]
    [TYPE        <type.subtype>]
    [POSITION    <room_id | container_item_id | character_id>]
    [ATTRLIST    <attributes>]
    [CAPACITY    <int>]
    [VOLUME      <int>]
    [ICON        <icon_url>]
    [PANEL       <panelId>]
    [SHOW        <showMode [x,y]>]
    [IMAGE       [dimensions] <url>]
    [INNER IMAGE [dimensions] <url>]
    [ZOOMIMAGE   [dimensions] <url>]
```

* **Default Show Mode (`SHOW OFFSCREEN`)**: When `SHOW` is omitted, items default to `OFFSCREEN` (`showmode = 0`). They appear as icons in the `#dashboard` items panel or player inventory rather than on the room scene picture.
* **Zoom on Click / Look**: If an item defines an `IMAGE` (or `ZOOMIMAGE`), clicking or looking at the item zooms it onto the room scene picture. The refreshed scene renders the semi-transparent fader overlay mask (Layer 255 `.fader_box` using skin `picFader`) with the item's on-screen image rendered on top (Layer 256). Clicking anywhere on the fader returns focus to the room and dismisses the zoom overlay.
* **Nested Containment**: `POSITION` can point to another `ITEM` (e.g. `apple` inside `box`), a `ROOM`, or a `CHARACTER` (inventory).
* **`INNER IMAGE`**: Visual interior displayed when an entity is inside this container.
* **`ZOOMIMAGE`**: High-detail close-up shown when inspected with `look` or clicked; automatically centered horizontally and vertically in the scene picture.

### 10.2 Vehicles & Passenger Transport

```text
VEHICLE <id>
    NAME         <Display Name>
    ...
```

* **Vehicle Mechanics**:
  * Inherits all `ITEM` properties, but defaults to `CAPACITY 10`, `VOLUME 10`, and `hideable=0`.
  * When a player enters a vehicle, navigation controls forward movement commands to the vehicle itself, driving it through room exits.
  * Transparent areas in the `INNER IMAGE` let players see the room outside while driving.

---

## 11. The SETS Section (ARRAY & SET)

Initializes structured collections (`World::$sets` and a world property of the same name) as native PHP arrays:

> [!NOTE]
> **Difference with DimensioneX**: `Dict` / `DictSorted` have been replaced by native PHP arrays in DimensioneY. Numeric values in `key=value` entries are converted to `int`/`float`; entries without `=` get auto-numbered integer keys (rather than `0001` string keys); `SET` is **not** sorted alphabetically by key; and `(empty)` placeholders are kept as literal strings.

```text
SETS
    ' Ordered array
    ARRAY arrMusic  intro.mid, Runner.mid, Theme.mid, Chase.mid
    ARRAY players   (empty), (empty)

    ' Key-value associative array
    SET setWeapons  sword=10, dagger=4, bow=8
    SET setValuable scroll, book, crown, sword
END_SETS
```

---

## 12. The SCRIPTS Section

Contains SmallBasic event routines, subroutines, and functions:

```text
SCRIPTS
    Include "combat_system.dxl"

    Sub initWorld()
        $WORLD.mode = 1
    End_Sub

    Function doubleVal(x)
        Return x * 2
    End_Function

    EVENT onStart
        Call initWorld
    End_EVENT

    EVENT switch.onUse
        If $WORLD.mode <> 1
            $WORLD.mode = 1
            SetPanel $WORLD, "default"
            Broadcast "Game started!"
        End_If
    End_EVENT
END_SCRIPTS
```

* **Event Parameters (Roles)**:
  * `$OWNER`: Object to which the event belongs.
  * `$AGENT`: Character who initiated the action.
  * `$TARGET`: Secondary target object or direction.
  * `input()`: Key-value dictionary containing submitted form/panel input.

---

## 13. File Inclusion Directive (Include)

`DxwLoader` expands `Include` directives across all sections (`WORLD`, `GUI`, `ROOMS`, `LINKS`, `ITEMS`, `CHARACTERS`, `SETS`, `SCRIPTS`), suspending the parent file's line count and switching to an independent line count and source filename for the included file.

The `Include` directive imports modular library files (typically bearing the `.dxl` extension, which share the same syntax and section rules as `.dxw` files):

```text
Include "common_rooms.dxl"
Include "https://www.myserver.com/lib/spells.dxl"
```

* Can appear at root level or within any section.
* Path resolution:
  * Remote URLs (`http://`, `https://`) fetched over HTTP.
  * Relative paths resolved relative to the directory containing the parent `.dxw` file.

---

## 14. Reference Parsing Grammar Summary

```ebnf
WorldFile       ::= 'WORLD' WorldDirectives EndWorld
EndWorld        ::= 'END_WORLD' | EOF

WorldDirectives ::= ( WorldProperty | Include | Section )*
Section         ::= GuiSection | RoomsSection | LinksSection 
                  | CharactersSection | ItemsSection | SetsSection | ScriptsSection

GuiSection      ::= 'GUI' ( GuiDirective | PanelDef | PageDef | Include )* 'END_GUI'
RoomsSection    ::= 'ROOMS' ( RoomDef | Include )* 'END_ROOMS'
LinksSection    ::= 'LINKS' ( LinkDef | MLinkDef | Include )* 'END_LINKS'
CharactersSection ::= 'CHARACTERS' [ AttrListDef ] ( CharacterDef | Include )* 'END_CHARACTERS'
ItemsSection    ::= 'ITEMS' ( ItemDef | VehicleDef | Include )* 'END_ITEMS'
SetsSection     ::= 'SETS' ( ArrayDef | SetDef | Include )* 'END_SETS'
ScriptsSection  ::= 'SCRIPTS' ( EventDef | SubDef | FunctionDef | Include )* 'END_SCRIPTS'

AttrListDef     ::= 'ATTRLIST' AttrItem ( ',' AttrItem )*
AttrItem        ::= Identifier [ '=' LiteralValue ]
LiteralValue    ::= Number | String | Boolean
```
