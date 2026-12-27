# DimensioneX → DimensioneY Migration & Parity Guide

Migration of world code written for **DimensioneX (Java)** to **DimensioneY (PHP)** is designed to be straightforward, with high compatibility for `.dxw` world definitions, SmallBasic scripts, and `.dxs` skins.

This document is the single source of truth for **differences**, **dropped features**, and **unimplemented or partly implemented DimensioneX features** in DimensioneY. For DimensioneY's supported syntax and APIs, see:
- [**DXW_SPECIFICATION.md**](DXW_SPECIFICATION.md)
- [**SMALLBASIC.md**](SMALLBASIC.md)
- [**SKINS.md**](SKINS.md)

---

## 1. Migration Differences (Behavioral Changes)

### 1.1 `NewRoom` is a Function, Not a Statement
In DimensioneX, `NewRoom` was a statement taking an explicit ID. In DimensioneY, `NewRoom(name)` is a built-in function that generates and returns the room ID automatically. *(Similarly, `NewItem`, `NewCharacter`, and `NewLink` work both as functions and statements.)*

**Old DimensioneX code:**
```basic
Dim roomid = $AGENT.id + "_myroom"
NewRoom roomid
roomid.name = "Master Room"
```

**New DimensioneY code:**
```basic
Dim roomid = NewRoom("Master Room")
```

### 1.2 Clusters Dropped (`WORLD.CLUSTER` & `MoveOutside`)
Multi-world clustering (`WORLD.CLUSTER` directive and `MoveOutside` instruction) has been intentionally dropped in DimensioneY. `CLUSTER` and `MoveOutside` are silently ignored.
- **Recommended fix**: Combine all rooms, objects, and scripts from clustered `.dxw` files into a single `.dxw` world.

### 1.3 `Dict` / `DictSorted` Replaced by Native PHP Arrays (`SETS`)
`Dict` and `DictSorted` have been replaced by native PHP arrays (`World::$sets` and a world property of the same name):
- Numeric values in `key=value` entries are converted to `int` / `float`.
- `ARRAY` / `SET` entries without `=` get auto-numbered integer keys (rather than `0001` string keys).
- `SET` is **not** sorted alphabetically by key.
- `(empty)` placeholders are kept as literal strings.

### 1.4 `Goal` Persistence (`dimx_goals` vs `.hof`)
`Goal` records completion events in the `dimx_goals` database table (with JSONL fallback when offline) rather than writing to a `.hof` (Hall of Fame) text file.

### 1.5 DimensioneY Built-in Statement Shorthands
DimensioneY adds built-in SmallBasic statement shorthands: `Broadcast`, `Open`, `Close`, `Search`, and `Give`.

### 1.6 Skin Defaults & `.dxs` Comments
- `#` comments are supported alongside `'` in `.dxs` files.
- Several built-in default filenames and colors differ from DimensioneX:
  - `PICPLAYER`: `uomo.gif` (was `player.gif`)
  - `PICFADER`: `fadewhite.gif` (was `fader.gif`)
  - `ICOPLAYER`: `icoPlayer.gif` (was `player.gif`)
  - `ICOCHARACTER`: `icouser.gif` (was `character.gif`)
  - `ICOITEM`: `icoitem.gif` (was `item.gif`)
  - `ICOWAY` / `ICOWAYN` / `S` / `E` / `W` / `U` / `D`: `icoway.gif`, `icowayn.gif`, `icoways.gif`, `icowaye.gif`, `icowayw.gif`, `icowayu.gif`, `icowayd.gif`
  - `ICOROTL` / `ICOROTR`: `icorotl.gif`, `icorotr.gif` (was `left.gif`, `right.gif`)
  - `LIST1BGCOLOR` / `LIST2BGCOLOR`: `#101040` / `#313161` (was `#000000` / `#414141`)

---

## 2. Unimplemented & Partly Implemented Features

### 2.1 `.DXW` World Definition (`DxwLoader.php`)

| Section | Feature | Status | Notes |
|---|---|---|---|
| `WORLD` | `ENCODING` | **Partly implemented** | Directive is ignored; encoding is auto-detected and non-UTF-8 input is converted from ISO-8859-1 / Windows-1252. |
| `WORLD` | `AUTHOREMAIL`, `COUNTERHTML`, `SAVEGAME_PERSISTENCE`, `MUTING` | **Unimplemented** | Not parsed. (`INTERPHONE` is parsed into `World::$interphone` — `0`=container only, `1`=world from rooms / vehicle privacy, `2`=global.) |
| `GUI` | `SCENE LOOK`, `MAP`, `COMPASS`, `MSGLISTSIZE`, `SHOW PROPERTIES` | **Unimplemented** | Parsed and stored as world properties, but not used by `UIhtml` or the engine. |
| `GUI` | `PANEL`, `PANEL ... VERSION OF`, controls (`BUTTON`, `CR`, `MAP`, `TEXTBOX`, `LABEL`, `DROPDOWN`, `DELETE`, `CMD`) | **Unimplemented** | Not parsed; only the built-in `default` and `chat` panels exist (`Panel::createDefaultPanel()`). |
| `GUI` | `PAGE` templates and placeholders (`$scene`, `$icons`, `$navpad`, `$inventory`, `$banner`, `$properties`, `$display`) | **Unimplemented** | Not parsed (`Page` class exists in `php/src/Page.php` but is not populated from `.dxw`). |
| `ROOMS` | `PANEL`, `mapx`, `mapy` | **Partly implemented** | `PANEL` is stored as a property only; `mapx`/`mapy` exist on `Room`, but no mini-map or custom panel is rendered. |
| `LINKS` | `IMAGE` orientation & `SHOWAREA` | **Partly implemented** | Link `IMAGE` ignores orientation and `SHOWAREA`; stored as the `N` face only. |
| `CHARACTERS` | `IMAGE` orientation & `SHOWAREA` | **Partly implemented** | Character `IMAGE` supports a single image on the `N` face with optional `WxH`; no orientation or `SHOWAREA`. |
| `CHARACTERS` | `CAPACITY`, `VOLUME` | **Unimplemented** | Not parsed inside `CHARACTER`; constructor defaults (capacity `5`, volume `10`) always apply. |

### 2.2 SmallBasic Scripting (`ActionsRunner.php`)

| Area | Feature | Status | Notes |
|---|---|---|---|
| Operators | `AND` / `OR` | **Partly implemented** | Split at the first top-level keyword; `Not` is supported as `Not(expr)` or prefix `Not expr` in conditions. |
| Variables | Null-object rules | **Partly implemented** | Unresolved / `NULL` objects are silently skipped rather than logging warnings or raising runtime errors on property read/write. |
| Statements | `Ban` | **Unimplemented** | Silently ignored (IP/session banning is handled via web server or maintenance scripts). |
| Statements | `SendPage` (`UseView`) | **Unimplemented** | Silently ignored (`PAGE` definitions in `GUI` are not implemented). Replace with `HttpFetch()` if external HTML is needed. |
| Statements | `Move` | **Partly implemented** | Both arguments (`Move what, where`) are required; the 1-argument form defaulting `what` to `$AGENT` is not implemented. Only `AdvObject` instances can be moved. |
| Statements | `PrintRight` | **Partly implemented** | Routed to `displayRight()` only when the destination object provides it; otherwise falls back to `display()`. |
| Statements | `SetPanel` | **Partly implemented** | Works for `$WORLD`, rooms/containers (`PeopleContainer`), and players; other destination types return `false`. |
| Functions | `Image.html( [title [, player]] )` | **Partly implemented** | Client `factorx` scaling via the optional `player` argument is ignored. |

### 2.3 Skins & `.DXS` (`Skin.php`)

| Feature | Status | Notes |
|---|---|---|
| `STYLESHEET` | **Partly implemented** | Parsed into `Skin::$stylesheet`, but not yet linked into HTML (`UIhtml` emits built-in CSS via `Skin::getCss()`). |
| `SYSMSGSTYLE`, `LINKSTYLE`, `ALINKSTYLE`, `ICONLABELSTYLE` | **Unimplemented** | Ignored / not parsed. |
| `$ICON` placeholder in `BUTTONSTYLE` | **Unimplemented** | Not used. |
| `.txt` descriptor fallback | **Unimplemented** | Only `.dxs` files are looked up. |

---

## Support & Issues
If you encounter compatibility bugs or need help porting legacy `.dxw` code, please report them at:
https://github.com/cleoni/dimya/issues
