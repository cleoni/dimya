# DimensioneY CBMCOMM Protocol Specification (v1)

> **Status:** Specification v1.1 (Client/Server Contract — C64 & VIC-20+24K)
> **Target Audience:** Server-side PHP developers implementing the `UIc64` and `UIvic20` presentation layers in DimensioneY, and retro client developers (Commodore 64, Commodore VIC-20 + 24K, C128 + Meatloaf/FujiNet/WiC64/Ultimate-II+) implementing the binary turn client.

---

## 1. Purpose & Design Philosophy

On a 1 MHz 8-bit computer such as the **Commodore 64** equipped with a **Meatloaf** (or similar IEC-to-HTTP network device), parsing a full JSON response turn-by-turn requires dozens of sequential IEC round-trips (`J /ROOM/NAME`, `J /ROOM/ITEMS/0/NAME`, `J /ROOM/ITEMS/0/ID`, etc.). Each query incurs IEC bus latency and adds fragile string-checking logic in Commodore BASIC V2.

**CBMCOMM** solves this by replacing the JSON response for **recurrent gameplay moves** with a **single, compact, pre-encoded binary packet** served over HTTP in one reply and loaded straight into a dedicated C64 RAM buffer (`$8F00–$9EFF`).

### Division of Responsibilities (Hybrid Architecture)
To minimize complexity on both ends, CBMCOMM is intentionally scoped to the hot gameplay loop:

| Phase | Transport / UI | Rationale |
|---|---|---|
| **Login / Session Start** (`cmd=login`) | Existing **JSON (`UIbot`)** | Runs once per session; returns `session_id` (`SI$`). |
| **Recurrent Gameplay Moves** (`look`, `go`, `pick`, `drop`, `open`, `close`, `use`, `use2`, `give`, `say`, `search`, `enter`, `exit`, `rotl`, `rotr`, `rev`, `inv`, `save`, `logout`, custom panel commands) | **CBMCOMM `CBM1` (`UIc64`)** | Single HTTP GET (`format=c64`) → binary room/status packet loaded to `$8F00`. Zero JSON parsing. |
| **Reading / Dismissing Chat Inbox** (`view=msgs`, `popmsg`) | **CBMCOMM `CBM2` (`UIc64`)** | Single HTTP GET (`format=c64&view=msgs`) → binary messages packet (up to 10 messages) loaded to `$8F00`. Zero JSON parsing. *(JSON `UIbot` remains available as fallback.)* |
| **Scene Image Download** (`image`) | Existing **`getc64image.php`** | Uses the `image_url` unpacked directly from the CBMCOMM packet. |

### Core Principles
1. **Server does the heavy lifting:** HTML stripping, entity decoding, UTF-8 transliteration, and ASCII-to-PETSCII conversion all happen in PHP on the server.
2. **One HTTP call, one binary blob:** No multi-request field querying.
3. **Position-independent offsets + PRG load header:** Starts with a 2-byte Commodore PRG load address (`$00, $8F` = `$8F00`) so it works natively with both KERNAL `LOAD` (`$FFD5`) and BASIC `OPEN 2,8,3` streaming. All internal offsets are relative to the packet start (`BA`).
4. **BASIC V2 first, 6502 ML ready:** No compression, no varints, no bit-packed strings. Unpacking uses plain `PEEK`, 1-byte length-prefixed strings (`L8-string`), and 16-bit little-endian offsets — trivial in BASIC V2 and effortless to port to 6502 machine language later.
5. **Fair-play parity with `UIbot`:** Never leaks `is_player`, hidden exit destinations (`target_room_id`), or unrevealed item internals (`pickable`, `volume`).

---

## 2. HTTP Request & Transport Specification

### 2.1 Endpoint & Method
CBMCOMM uses the **same** DimensioneY gateway (`multiplayer.php`), selected via `format=c64` (to distinguish Commodore 64 packets from future Commodore platforms such as VIC-20; `format=cbm` and `Accept: application/x-dimy-cbm` are also accepted as aliases):

```http
GET https://<host>/<path>/multiplayer.php?format=c64&session_id=<SID>&cmd=<CMD>&param=<P1>&target=<P2>
```

- **Primary Method:** `HTTP GET` with URL-encoded query parameters.
  - Why `GET`? On Meatloaf and similar IEC network adapters, an `HTTP GET` URL can be opened directly as a raw binary stream (`OPEN 2,8,3,URL$`) or loaded directly into RAM via KERNAL `LOAD` with **zero custom HTTP headers and zero request body framing**.
- **Optional Method:** `HTTP POST` with `application/x-www-form-urlencoded` body (supported automatically because `UI::parseInput()` merges `$_POST` and `$_GET`).

### 2.2 Query Parameters

| Parameter | Required | Description |
|---|---|---|
| `format` | **Yes** | `c64` for Commodore 64 (`UIc64`, PRG load header `$8F00`; `cbm` alias also accepted) or **`vic20`** for Commodore VIC-20 + 32K (`UIvic20`, PRG load header `$A000`; see §11). |
| `session_id` | **Yes*** | Active PHP session ID obtained during JSON login (`PHPSESSID` alias also accepted). *May be omitted only if `username` and `password` are supplied as fallback credentials.* |
| `cmd` | **Yes** | Gameplay command verb (e.g., `look`, `go`, `pick`, `use2`, `say`, `logout`). |
| `param` | No | First argument (`arg0` alias also accepted). URL-encoded (`%20` or `+` for spaces). Omit if empty. |
| `target` | No | Second argument (`arg1` alias also accepted). URL-encoded. Omit if empty. |
| `enc` | No | Character encoding of strings in reply: `petscii` (**default**, C64 lowercase/uppercase mode `CHR$(14)`) or `ascii` (for debugging/non-CBM tools). |
| `max` | No | Optional client buffer cap in bytes (default and hard server maximum: `4096`). |

> **URL Length Note (C64 BASIC V2):** BASIC strings are capped at 255 characters. A typical request (`base_url` ~55 chars + `?format=c64&session_id=` ~50 chars + `&cmd=say&param=...&target=...`) fits comfortably within 140–220 characters. Clients should omit empty `param`/`target` parameters to save bytes.

### 2.3 HTTP Response Headers

The server **always** replies with a valid CBMCOMM binary packet — even for game-level errors, session expiry (`LOGIN_REQUIRED`), or lock contention (`LOCK_BUSY`) — so the client never has to parse HTML or JSON on the binary channel.

```http
HTTP/1.1 200 OK
Content-Type: application/octet-stream
Content-Length: <2 + payload_len>
Cache-Control: no-store, no-cache, must-revalidate
X-Dimy-Protocol: CBM1
```

> **Important (HTTP Status Codes on Retro Devices):** Some IEC-to-HTTP bridges (including Meatloaf's raw stream channel `OPEN 2,8,3`) abort or return EOF without delivering the body when the HTTP status is `401` or `503`. Therefore, for `format=c64` (and `format=cbm`), the server **must** return HTTP `200 OK` and communicate `LOGIN_REQUIRED` (`status=2`), `LOCK_BUSY` (`status=3`), or `ERROR` (`status=1`) inside the CBMCOMM binary header (`BA + 5`).

---

## 3. C64 Memory Map & Target Load Area

### 3.1 Target Buffer: `$8F00–$9EFF` (`36608–40703`, 4,096 bytes)

The CBMCOMM binary payload is loaded into **`$8F00–$9EFF`** (exactly **4,096 bytes / 4 KB**).

| Address Range | Decimal | Size | Owner / Purpose |
|---|---|---|---|
| `$0000–$03FF` | `0–1023` | 1 KB | Zero page, stack, KERNAL/BASIC vectors, cassette buffer |
| `$0400–$07FF` | `1024–2047` | 1 KB | Default C64 Text Screen RAM |
| `$0801–$8EFF` | `2049–36607` | 34.75 KB | BASIC V2 program, variables, arrays, and string heap (`MEMSIZ` lowered to `$8F00` via `POKE 55,0 : POKE 56,143 : CLR`) |
| **`$8F00–$9EFF`** | **`36608–40703`** | **4 KB** | **CBMCOMM Packet Buffer (read directly via BASIC `PEEK()` or 6502 ML)** |
| `$9F00–$9FFF` | `40704–40959` | 256 B | Protected credentials saved by `program1.bas` (`DYX`, URL, user, pass) — **untouched** |
| `$A000–$BFFF` | `40960–49151` | 8 KB | BASIC ROM (unsuitable for BASIC `PEEK()` because ROM shadows RAM) |
| `$C000–$CFFF` | `49152–53247` | 4 KB | Scene image viewer (`$C000–$C3E7` Screen RAM, `$C400–$C4FF` 6502 loader, `$CC00–$CFE7` Color RAM backup) — **untouched** |
| `$D000–$DFFF` | `53248–57343` | 4 KB | I/O (VIC-II, SID, CIA1/2, Color RAM `$D800–$DBFF`) |
| `$E000–$FFFF` | `57344–65535` | 8 KB | KERNAL ROM / Scene image Bitmap RAM underneath (`$E000–$FF3F`) — **untouched** |

### 3.2 Why `$8F00–$9EFF`?
1. **Directly readable by BASIC `PEEK()`:** No ROM banking required (unlike `$A000–$BFFF` or `$E000–$FFFF`).
2. **Zero conflict with `program1.bas` credentials:** Sits immediately below `$9F00` with no gap.
3. **Zero conflict with the `image` viewer:** Opening a room scene image uses `$C000–$CFFF` and `$E000–$FF3F`, leaving the CBMCOMM room snapshot completely intact in `$8F00–$9EFF` after returning to text mode.
4. **Generous BASIC space:** BASIC keeps 34.75 KB (`$0801–$8EFF`), more than 3× the size of `program2.bas`.
5. **KERNAL `LOAD` compatible:** `$8F00` is ordinary RAM; KERNAL `LOAD` (`$FFD5`) can stream the entire HTTP reply directly into `$8F00` at full IEC speed.

---

## 4. Expected Reply Size & Truncation Policy

### 4.1 Typical vs. Maximum Size

| Component | Typical Size | Busy Room | Notes |
|---|---:|---:|---|
| PRG Load Header | 2 B | 2 B | `$00, $8F` (stripped by KERNAL `LOAD`) |
| Fixed Header & Section Directory | 32 B | 32 B | Always present |
| Section 1: Room Info (`id`, `name`, `image_url`, `desc`) | 180 B | 550 B | Description typically 80–400 chars |
| Section 2: Console (`#console`) | 120 B | 600 B | Turn feedback lines joined by `$0D` |
| Section 3: Exits (1–6 exits) | 80 B | 180 B | ~20–30 B per exit |
| Section 4: Characters (0–10 occupants) | 60 B | 300 B | ~25–30 B per character |
| Section 5: Room Items (0–15 items) | 120 B | 450 B | ~25–30 B per item |
| Section 6: Player Stats (2–8 attributes) | 50 B | 140 B | ~15–20 B per stat |
| Section 7: Player Inventory (0–15 items) | 100 B | 400 B | ~25–30 B per item |
| Section 8: Panel Commands (10–20 verbs) | 90 B | 130 B | ~5–7 B per command |
| **Total Payload** | **~830 B** | **~2,780 B** | **Hard Cap: `4,096 B` (`$1000`)** |

At typical sizes of **0.8–1.8 KB**, a single CBMCOMM transfer over Meatloaf takes a fraction of a second (compared to 20–50 separate JSON IEC queries).

### 4.2 Graceful Truncation Policy (4,096-Byte Cap)
If a room's serialized payload would exceed `4,096` bytes (`max`), the server **must never** emit a corrupt or overflowing packet. Instead, it sets `flags` bit 3 (`TRUNCATED = $08`) and trims in this strict priority order until `payload_len <= 4096`:
1. Truncate `console_text` (keeping the tail/most recent lines, or prefixing/suffixing `...`).
2. Truncate `room_desc` (ending with `...`).
3. Cap `items`, `occupants`, `inv`, and `stats` lists cleanly at whole record boundaries (never mid-record).

---

## 5. Binary Packing Format

### 5.1 Primitive Data Types

All multi-byte integers are **unsigned little-endian** (6502 native order: `LO` byte first, `HI` byte second; in BASIC: `V = PEEK(P) + 256 * PEEK(P + 1)`).

| Type | Wire Layout | Max Length | BASIC V2 Unpack |
|---|---|---:|---|
| `uint8` | 1 byte (`0..255`) | 1 B | `V = PEEK(P) : P = P + 1` |
| `uint16` | 2 bytes LE (`LO, HI`) | 2 B | `V = PEEK(P) + 256 * PEEK(P + 1) : P = P + 2` |
| `L8-string` | `uint8 len` + `len` raw bytes | 255 B | Read `L = PEEK(P)`, copy `L` bytes via `CHR$(PEEK(...))`, advance `P = P + 1 + L`. Skipping is `P = P + 1 + PEEK(P)`. |
| `L16-string` | `uint16 len` + `len` raw bytes | 65535 B | Read `L = PEEK(P) + 256 * PEEK(P + 1)`, stream directly to screen with `PRINT CHR$(PEEK(...));` (avoids BASIC's 255-byte string limit!). |

> **Why `L8-string` instead of null-terminated strings?**
> In BASIC V2, skipping an unwanted `L8-string` takes **one addition** (`P = P + 1 + PEEK(P)`) instead of a slow character-by-character scan loop. Length-prefixed strings are also immune to stray zero bytes and make 6502 ML loops trivial (`LDY len`).

---

### 5.2 Wire Envelope (2-Byte PRG Load Address)

| Wire Offset | Size | Value | Description |
|---:|---:|---|---|
| `0` | 1 | `$00` (`0`) | Target load address low byte (`$8F00` LO) |
| `1` | 1 | `$8F` (`143`) | Target load address high byte (`$8F00` HI) |
| `2..N+1` | `N` | Payload | CBMCOMM packet loaded starting at `BA = $8F00` (`36608`) |

All offsets below are measured from **`BA`** (the first byte of the payload, i.e., wire offset `2`, RAM address `$8F00`).

---

### 5.3 Fixed Header & Section Directory (`32` bytes: `BA + 0` .. `BA + 31`)

| Offset (`BA+`) | Size | Type | Field | Description |
|---:|---:|---|---|---|
| `0..3` | 4 | bytes | `magic` | Exact signature `$43 $42 $4D $31` (`"CBM1"` in ASCII) |
| `4` | 1 | `uint8` | `version` | Protocol version: `$01` (`1`) |
| `5` | 1 | `uint8` | `status` | Response status code (see §5.3.1) |
| `6` | 1 | `uint8` | `flags` | Response bitmask flags (see §5.3.2) |
| `7` | 1 | `uint8` | `facing` | Current orientation byte: `$4E` (`'N'`), `$53` (`'S'`), `$45` (`'E'`), `$57` (`'W'`), `$55` (`'U'`), `$44` (`'D'`), or `$00` if none |
| `8` | 1 | `uint8` | `msg_count` | Number of unread inbound chat messages (`0..255`, clamped at `255`) |
| `9` | 1 | `uint8` | `reserved` | Reserved (`$00`) |
| `10..11` | 2 | `uint16` | `payload_len` | Total payload length in bytes from `BA` (max `4096`) |
| `12..13` | 2 | `uint16` | `off_room` | Offset from `BA` to **Section 1: Room Info** (`0` if absent) |
| `14..15` | 2 | `uint16` | `off_console` | Offset from `BA` to **Section 2: Console (`#console`)** (`0` if absent) |
| `16..17` | 2 | `uint16` | `off_exits` | Offset from `BA` to **Section 3: Exits** (`0` if absent) |
| `18..19` | 2 | `uint16` | `off_chars` | Offset from `BA` to **Section 4: Characters** (`0` if absent) |
| `20..21` | 2 | `uint16` | `off_items` | Offset from `BA` to **Section 5: Room Items** (`0` if absent) |
| `22..23` | 2 | `uint16` | `off_stats` | Offset from `BA` to **Section 6: Player Stats** (`0` if absent) |
| `24..25` | 2 | `uint16` | `off_inv` | Offset from `BA` to **Section 7: Player Inventory** (`0` if absent) |
| `26..27` | 2 | `uint16` | `off_cmds` | Offset from `BA` to **Section 8: Panel Commands** (`0` if absent) |
| `28..31` | 4 | bytes | `reserved2` | Reserved for future expansion (`$00 $00 $00 $00`) |

#### 5.3.1 `status` Codes (`BA + 5`)

| Value | Name | Meaning & Required Client Action |
|---:|---|---|
| `0` | `OK` | Command succeeded; all applicable sections are populated. |
| `1` | `ERROR` | General error; human-readable error text is in Section 2 (`off_console`). |
| `2` | `LOGIN_REQUIRED` | Session expired or unauthenticated; client should re-login via JSON (`UIbot`) and retry the move. |
| `3` | `LOCK_BUSY` | Server world lock contention (equivalent to HTTP 503); client should pause ~250 ms and retry. |
| `4` | `LOGGED_OUT` | Player successfully logged out (`off_room = 0`); client exits game loop. |
| `5` | `DEAD` | Player died; final messages are in Section 2 (`off_console`), `off_room = 0`. |

#### 5.3.2 `flags` Bitmask (`BA + 6`)

| Bit | Mask | Name | Description |
|---:|---:|---|---|
| `0` | `$01` (`1`) | `HAS_SEVERAL_FACES` | `1` if the current room supports 360° panoramic rotation (`rotl`, `rotr`, `rev`). |
| `1` | `$02` (`2`) | `IN_VEHICLE` | `1` if the player is currently inside a vehicle. |
| `2` | `$04` (`4`) | `WORLD_RESET` | `1` if the world was reset since the last move. |
| `3` | `$08` (`8`) | `TRUNCATED` | `1` if the server had to trim data to fit the 4,096-byte cap. |
| `4` | `$10` (`16`) | `ENC_ASCII` | `0` = C64 lowercase-mode PETSCII (`CHR$(14)`), `1` = plain ASCII (`enc=ascii`). |
| `5..7` | `$E0` | Reserved | Always `0`. |

> **Note on `facing` (`BA + 7`) and exit `direction`:** Always encoded as uppercase ASCII letter codes (`$4E`=`N`, `$53`=`S`, `$45`=`E`, `$57`=`W`, `$55`=`U`, `$44`=`D`). In C64 BASIC V2, `ASC("N")` is `78` (`$4E`), so `CHR$(PEEK(BA + 7))` directly compares equal to `"N"`, `"S"`, `"E"`, `"W"`, `"U"`, `"D"`!

---

### 5.4 Section Layouts

If a section is omitted (for example, `off_room = 0` on `LOGIN_REQUIRED` or `LOGGED_OUT`), its offset in the header is `0`. Otherwise, the section starts at `BA + offset` and is packed sequentially with **no alignment padding**.

#### Section 1: Room Info (`off_room`)
| Field | Type | Description |
|---|---|---|
| `room_id` | `L8-string` | Unique room (or vehicle) ID (e.g., `"bungalow"`). |
| `room_name` | `L8-string` | Display title of the room/vehicle (e.g., `"Bungalow Bedroom"`). |
| `image_url` | `L8-string` | Full or server-relative URL of the current room/facing JPG image (length `0` if none). Ready to pass directly to `getc64image.php?image=...`. |
| `room_desc` | `L16-string` | Evaluated room description text (HTML stripped, PETSCII encoded; length `0` if empty). |

#### Section 2: Console (`off_console`)
| Field | Type | Description |
|---|---|---|
| `console_text` | `L16-string` | All `#console` output lines for this turn, HTML-stripped and joined by a single CR (`$0D`). On `status != 0`, contains the error/status message. |

#### Section 3: Exits (`off_exits`)
| Field | Type | Description |
|---|---|---|
| `count` | `uint8` | Number of exits (`0..255`). |
| *Repeated `count` times:* | | |
| ↳ `direction` | `uint8` | Cardinal direction byte (`$4E`=`N`, `$53`=`S`, `$45`=`E`, `$57`=`W`, `$55`=`U`, `$44`=`D`, or `$00` if non-cardinal). |
| ↳ `flags` | `uint8` | Bit 0 (`$01`): `IS_OPEN` (`1` = open, `0` = closed/locked). Bits 1–7: `0`. |
| ↳ `link_id` | `L8-string` | Exit/link ID for `go <link_id>`, `open <link_id>`, `use2 <key> <link_id>` (e.g., `"door_outside"`). |
| ↳ `name` | `L8-string` | Human-readable exit name (e.g., `"outside"`). |

#### Section 4: Characters / Occupants (`off_chars`)
| Field | Type | Description |
|---|---|---|
| `count` | `uint8` | Number of other characters/NPCs in the room (`0..255`). Excludes the player. |
| *Repeated `count` times:* | | |
| ↳ `flags` | `uint8` | Reserved (`$00`). Fair-play: must **not** reveal whether occupant is a human player or NPC. |
| ↳ `id` | `L8-string` | Character ID for `say`, `give`, `look` (e.g., `"surfer"`). |
| ↳ `name` | `L8-string` | Display name (e.g., `"the surfer"`). |

#### Section 5: Room Items (`off_items`)
| Field | Type | Description |
|---|---|---|
| `count` | `uint8` | Number of visible items in the room and inside open containers (`0..255`). |
| *Repeated `count` times:* | | |
| ↳ `flags` | `uint8` | Bit 0 (`$01`): `IS_OPENABLE`, Bit 1 (`$02`): `IS_OPEN`, Bit 2 (`$04`): `INSIDE_CONTAINER`. Bits 3–7: `0`. |
| ↳ `id` | `L8-string` | Item ID for `pick`, `open`, `close`, `use`, `use2`, `look` (e.g., `"key_brass"`). |
| ↳ `name` | `L8-string` | Display name (e.g., `"a brass key"`). |

#### Section 6: Player Attributes / Stats (`off_stats`)
Populated from `UIbot::buildPlayerStats($player)` (capitalized attributes matching the HTML STATS panel).

| Field | Type | Description |
|---|---|---|
| `count` | `uint8` | Number of visible player attributes (`0..255`). |
| *Repeated `count` times:* | | |
| ↳ `key` | `L8-string` | Attribute name (e.g., `"Score"`, `"Health"`). |
| ↳ `value` | `L8-string` | Stringified value (e.g., `"10"`, `"100"`, `"Healthy"`). |

#### Section 7: Player Inventory (`off_inv`)
| Field | Type | Description |
|---|---|---|
| `count` | `uint8` | Number of items currently carried by the player (`0..255`). |
| *Repeated `count` times:* | | |
| ↳ `flags` | `uint8` | Bit 0 (`$01`): `IS_OPENABLE`, Bit 1 (`$02`): `IS_OPEN`. Bits 2–7: `0`. |
| ↳ `id` | `L8-string` | Item ID for `drop`, `use`, `use2`, `give`, `look`. |
| ↳ `name` | `L8-string` | Display name. |

#### Section 8: Available Panel Commands (`off_cmds`)
Populated from the player's active `Panel::getAvailableCommands()` (including any custom commands defined by the world's `.dxw` `PANEL` block).

| Field | Type | Description |
|---|---|---|
| `count` | `uint8` | Number of available commands (`0..255`). |
| *Repeated `count` times:* | | |
| ↳ `cmd` | `L8-string` | Lowercase command verb (e.g., `"go"`, `"look"`, `"pick"`, `"drop"`, `"open"`, `"use"`, `"use2"`, `"give"`, `"say"`, `"search"`, `"inv"`, `"save"`, `"logout"`). |

---

## 6. Server-Side Text Sanitization & PETSCII Encoding

When `enc=petscii` (the default), the PHP server converts **all `L8-string` and `L16-string` text** before packing, using the following 4-step pipeline:

### Step 1: HTML Cleanup & Genuine Style-Tag Extraction (Strict Anti-Spoofing Order)
1. Strip any raw internal sentinel bytes (`0x01..0x03`) from input.
2. Convert genuine `<br>`, `<br/>`, `</p>`, `</div>`, `</li>` tags to `\n`.
3. **In `enc=petscii` multiline prose fields (`room_desc`, `off_console`, and `CBM2` `text` / `off_error`):** convert genuine `<b>` / `<strong>` and `<i>` / `<em>` spans (using a nesting stack, auto-closing any unclosed span at end-of-string) into platform/section PETSCII foreground color codes:
   - **C64 (`UIc64`, Black background):**
     - `room_desc`: normal/restore = Cyan (`$9F`), bold = White (`$05`), italic = Light Green (`$99`)
     - `off_console` (OK): normal/restore = Yellow (`$9E`), bold = White (`$05`), italic = Light Green (`$99`)
     - `CBM2` `text` (`#msgs`): normal/restore = White (`$05`), bold = Yellow (`$9E`), italic = Light Green (`$99`)
     - `STATUS_ERROR` / `CBM2` `off_error`: normal/restore = Red (`$1C`), bold = White (`$05`), italic = Yellow (`$9E`)
   - **VIC-20 (`UIvic20`, White background):**
     - `room_desc` / `off_console` (OK) / `CBM2` `text`: normal/restore = Blue (`$1F`), bold = Black (`$90`), italic = Purple (`$9C`)
     - `STATUS_ERROR` / `CBM2` `off_error`: normal/restore = Red (`$1C`), bold = Black (`$90`), italic = Purple (`$9C`)
   - *(Single-line `L8` fields such as IDs, URLs, names, stats, and command verbs never emit PETSCII color codes; `enc=ascii` mode strips genuine `<b>`/`<i>` without emitting color bytes.)*
4. Strip all remaining genuine HTML tags with `strip_tags()`.
5. **Only after all HTML tag processing/stripping is complete**, decode HTML entities with `html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8')`. Player-typed HTML tags (escaped by `GameEngine` on receipt as `&lt;b&gt;...&lt;/b&gt;`) are therefore never treated as tags, never colored, and never stripped — they display literally on screen in normal text color.
6. Normalize line endings (`\r\n` and `\r` → `\n`) and trim leading/trailing whitespace. For single-line fields (`name`, `id`, `image_url`, `key`, `value`, `cmd`), replace any `\n` with a single space.
7. Mid-span truncation in `truncateConsoleBytes()` and `truncateDescBytes()` guarantees that any truncated prose field ends restored to its section's normal foreground color within `maxPayload`.

### Step 2: UTF-8 → Printable ASCII Transliteration
Map common accented and typographic characters to 7-bit ASCII:
- `à á â ã ä å` → `a`, `À Á Â Ã Ä Å` → `A`
- `è é ê ë` → `e`, `È É Ê Ë` → `E`
- `ì í î ï` → `i`, `Ì Í Î Ï` → `I`
- `ò ó ô õ ö` → `o`, `Ò Ó Ô Õ Ö` → `O`
- `ù ú û ü` → `u`, `Ù Ú Û Ü` → `U`
- `ç` → `c`, `Ç` → `C`, `ñ` → `n`, `Ñ` → `N`
- `’ ‘` → `'`, `“ ”` → `"`, `– —` → `-`, `…` → `...`, non-breaking space (`\xC2\xA0`) → space (`0x20`)
- Drop or replace any remaining non-ASCII bytes with `?` (`0x3F`).

### Step 3: ASCII → C64 Lowercase-Mode PETSCII (`CHR$(14)`)
The C64 client runs in shifted lowercase/uppercase mode (`PRINT CHR$(14)`). Under this mode, the exact byte mapping is:

| ASCII Range | Meaning | PETSCII Output | C64 Display (`CHR$(14)`) & Meatloaf Round-Trip |
|---|---|---|---|
| `0x0A` (`\n`) | Newline | `0x0D` (CR) | Prints newline (only allowed in multiline prose fields) |
| `0x22` (`"`) | Double quote | **`0x27` (`'`)** | Prevents KERNAL `CHROUT` (`$FFD2`) Quote Mode (`$D4`), which would render PETSCII color codes as reverse-video glyphs |
| `0x20–0x40` *(except `0x22`)* | Space, digits, punctuation, `@` | **Unchanged** (`0x20–0x40`) | Identical |
| `0x41–0x5A` | Uppercase `A–Z` | **`byte + 0x80`** (`0xC1–0xDA`) | Prints `A–Z`; Meatloaf sends back as ASCII `A–Z` |
| `0x5B–0x5D` | `[`, `\`, `]` | `0x5B`, `0x2F` (`/`), `0x5D` | `[` and `]` identical; `\` mapped to `/` |
| `0x5E` (`^`) | Caret | `0x5E` | Up-arrow |
| `0x5F` (`_`) | Underscore | **`0x5F`** (keep!) | Prints `←` on C64, **and Meatloaf maps `$5F` back to `_` in URLs/IDs!** (Critical for IDs like `key_brass` and image URLs!) |
| `0x60` (`` ` ``) | Backtick | `0x27` (`'`) | Apostrophe |
| `0x61–0x7A` | Lowercase `a–z` | **`byte - 0x20`** (`0x41–0x5A`) | Prints `a–z`; Meatloaf sends back as ASCII `a–z` |
| `0x7B–0x7E` | `{`, `|`, `}`, `~` | `(`, `/`, `)`, `-` | Safe printable fallbacks |
| All other bytes | Control chars | Omitted | Prevents stray C64 cursor/color control codes! |

> **Critical Safety Rule:** Never emit untrusted PETSCII cursor/screen control codes (`0x11/0x12/0x13/0x14`, `0x91/0x92/0x93/0x94`, etc.) inside strings — only server-generated foreground color bytes from genuine `.dxw`/engine `<b>`/`<strong>`/`<i>`/`<em>` spans (in multiline prose) and `0x0D` (CR) are permitted!

### Step 4: Length Clamping
For every `L8-string`, clamp byte length to `<= 255` before writing its 1-byte length prefix.

---

## 7. Worked Binary Example

Suppose the player is in room `beach` (`"Sandy Beach"`), facing `N`, with 2 unread messages, no image, description `"Waves lap the shore."`, console `"You arrive."`, 1 open exit (`N`, `path1`, `"North Path"`), 0 characters, 1 item (`shell`, `"a shell"`, flags `0`), 1 stat (`Score` = `10`), 0 inventory items, and 2 commands (`go`, `look`).

```text
Wire Bytes 0..1 (PRG Load Address -> $8F00):
  00 8F

Payload at BA = $8F00 (Header: 32 bytes, BA+0 .. BA+31):
  BA+00: 43 42 4D 31       ; Magic "CBM1"
  BA+04: 01                ; Version = 1
  BA+05: 00                ; Status = 0 (OK)
  BA+06: 00                ; Flags = 0 (PETSCII, not panoramic, not truncated)
  BA+07: 4E                ; Facing = 'N' ($4E)
  BA+08: 02                ; msg_count = 2 unread messages
  BA+09: 00                ; reserved
  BA+10: 8F 00             ; payload_len = 143 bytes ($008F)
  BA+12: 20 00             ; off_room    = 32  ($0020)
  BA+14: 49 00             ; off_console = 73  ($0049)
  BA+16: 56 00             ; off_exits   = 86  ($0056)
  BA+18: 6A 00             ; off_chars   = 106 ($006A)
  BA+20: 6B 00             ; off_items   = 107 ($006B)
  BA+22: 7B 00             ; off_stats   = 123 ($007B)
  BA+24: 85 00             ; off_inv     = 133 ($0085)
  BA+26: 86 00             ; off_cmds    = 134 ($0086)
  BA+28: 00 00 00 00       ; reserved2

Section 1 — Room Info at BA+32 ($0020):
  05 42 45 41 43 48                                           ; id   = "beach" (len 5)
  0B D3 41 4E 44 59 20 C2 45 41 43 48                         ; name = "Sandy Beach" (len 11)
  00                                                          ; image_url = "" (len 0)
  14 00 D7 41 56 45 53 20 4C 41 50 20 54 48 45 20 53 48 4F 52 45 2E ; desc = "Waves lap the shore." (len 20 LE)

Section 2 — Console at BA+73 ($0049):
  0B 00 D9 4F 55 20 41 52 52 49 56 45 2E                      ; "You arrive." (len 11 LE)

Section 3 — Exits at BA+86 ($0056):
  01                                                          ; count = 1
  4E 01                                                       ; dir='N', flags=$01 (open)
  05 50 41 54 48 31                                           ; link_id = "path1"
  0A CE 4F 52 54 48 20 D0 41 54 48                            ; name    = "North Path"

Section 4 — Characters at BA+106 ($006A):
  00                                                          ; count = 0

Section 5 — Room Items at BA+107 ($006B):
  01                                                          ; count = 1
  00                                                          ; flags = $00
  05 53 48 45 4C 4C                                           ; id   = "shell"
  07 41 20 53 48 45 4C 4C                                     ; name = "a shell"

Section 6 — Player Stats at BA+123 ($007B):
  01                                                          ; count = 1
  05 D3 43 4F 52 45                                           ; key   = "Score"
  02 31 30                                                    ; value = "10"

Section 7 — Player Inventory at BA+133 ($0085):
  00                                                          ; count = 0

Section 8 — Panel Commands at BA+134 ($0086):
  02                                                          ; count = 2
  02 47 4F                                                    ; "go"
  04 4C 4F 4F 4B                                              ; "look"

Total payload = 143 bytes (145 bytes on the wire including PRG header).
```

---

## 8. C64 Client Unpacking Reference (BASIC V2 & ML Upgrade Path)

### 8.1 Loading the Reply (Pure BASIC V2)
```basic
10 IF PEEK(55) <> 0 OR PEEK(56) <> 143 THEN POKE 55, 0 : POKE 56, 143 : CLR
20 BA = 36608 : REM $8F00
...
400 REM --- FETCH CBMCOMM BINARY REPLY INTO $8F00 ---
405 CLOSE 2 : OPEN 2, 8, 3, QU$
410 GET#2, A$ : LO = ASC(A$ + CHR$(0))
415 GET#2, A$ : HI = ASC(A$ + CHR$(0))
420 AD = BA : REM (OR LO + 256 * HI)
425 GET#2, A$ : IF ST AND 128 THEN CLOSE 2 : ER = 1 : RETURN
430 POKE AD, ASC(A$ + CHR$(0)) : AD = AD + 1
435 IF (ST AND 64) = 0 AND AD < 40704 THEN GOTO 425
440 CLOSE 2 : ER = 0 : RETURN
```
*(Later optimization: replace lines 410–435 with a ~35-byte 6502 `CHKIN`/`CHRIN` loop at `$C500` — just like `program2.bas`'s existing image loader — or a 12-byte KERNAL `LOAD` `$FFD5` stub, reducing load time for a 1.5 KB packet from ~1.5 s in BASIC to <0.15 s!)*

### 8.2 Validating Header & Reading Sections in BASIC V2
```basic
500 REM --- VERIFY MAGIC "CBM1" ---
505 IF PEEK(BA) <> 67 OR PEEK(BA+1) <> 66 OR PEEK(BA+2) <> 77 OR PEEK(BA+3) <> 49 THEN ER = 2 : RETURN
510 SC = PEEK(BA + 5) : REM STATUS CODE (0=OK, 2=LOGIN_REQUIRED, 3=LOCK_BUSY)
515 FL = PEEK(BA + 6) : REM FLAGS
520 FC$ = CHR$(PEEK(BA + 7)) : REM FACING ('N','S','E','W','U','D')
525 MC = PEEK(BA + 8) : REM UNREAD INBOX MESSAGE COUNT
...
600 REM --- HELPER: READ L8-STRING AT POINTER P INTO V$ ---
605 L = PEEK(P) : P = P + 1 : V$ = ""
610 IF L = 0 THEN RETURN
615 FOR K = 0 TO L - 1 : V$ = V$ + CHR$(PEEK(P + K)) : NEXT K
620 P = P + L : RETURN
...
630 REM --- HELPER: PRINT L16-STRING AT POINTER P DIRECTLY ---
635 L = PEEK(P) + 256 * PEEK(P + 1) : P = P + 2
640 IF L = 0 THEN RETURN
645 FOR K = 0 TO L - 1 : PRINT CHR$(PEEK(P + K)); : NEXT K : PRINT
650 P = P + L : RETURN
```

### 8.3 Jumping Directly to Any Section (O(1) Seek)
```basic
700 REM --- PRINT ROOM ITEMS ---
705 OF = PEEK(BA + 20) + 256 * PEEK(BA + 21) : IF OF = 0 THEN RETURN
710 P = BA + OF : IC = PEEK(P) : P = P + 1 : IF IC = 0 THEN RETURN
715 PRINT "{YEL}ITEMS HERE:"
720 FOR I = 0 TO IC - 1
725   FG = PEEK(P) : P = P + 1
730   GOSUB 600 : II$(I) = V$ : REM ITEM ID
735   GOSUB 600 : NM$ = V$    : REM ITEM NAME
740   IF (FG AND 2) <> 0 THEN NM$ = NM$ + " (open)"
745   PRINT "{WHT}  "; MID$(STR$(I + 1), 2); ". {YEL}"; NM$
750 NEXT I : RETURN
```

---

## 9. Server-Side PHP Implementation Guide (DimensioneY)

This section provides a checklist for the developer / AI agent implementing the server side in DimensioneY (`php/`):

1. **Create `php/src/UIc64.php` (`namespace Dimx; class UIc64 extends UIbot`):**
   - Set `$this->type = 'c64';` and force `$this->htmlTolerant = false;`.
   - Reuse `UIbot`'s fair-play snapshot builders (`buildRoomSnapshot()`, `buildPlayerStats()`, `buildOccupantSnapshot()`, `buildItemSnapshot()`, `buildExitSnapshot()`) plus `Player::$contents` for inventory and `$panel->getAvailableCommands()` for available panel commands.
   - Override:
     - `render(array $context): void` — packs the full 8-section CBMCOMM binary and outputs it with HTTP `200 OK` + `Content-Type: application/octet-stream`.
     - `renderLogin(?string $errorMessage = null, ...): void` — outputs a minimal CBMCOMM packet with `status = 2` (`LOGIN_REQUIRED`) and `$errorMessage` in `off_console` (all other section offsets `0`), HTTP `200 OK`.
     - `renderError(string $message, int $statusCode = 400): void` — outputs a minimal CBMCOMM packet with `status = 1` (`ERROR`) (or `3` if lock error) and `$message` in `off_console`, HTTP `200 OK`.
   - Include `encodePetscii(string $utf8): string` implementing §6 (or ASCII when `$_GET['enc'] === 'ascii'`).
   - Enforce the `4,096`-byte payload limit (respecting optional `$_GET['max']` clamped to `512..4096`) using the truncation order in §4.2.
   - Prepend the 2-byte PRG load address `"\x00\x8F"` before outputting.
2. **Hook into `php/src/UI.php` (`UI::detectClientType()`):**
   - Recognize `$format === 'c64' || $ui === 'c64' || $format === 'cbm' || $ui === 'cbm'` or `Accept: application/x-dimy-cbm` and return `'c64'`.
3. **Hook into `php/multiplayer.php`:**
   - When `$clientType === 'c64'`, instantiate `new UIc64()`.
   - Ensure `session_id` from `$_GET['session_id']` (already handled at lines 20–33 of `multiplayer.php`) authenticates the existing session cleanly on `GET` requests.
   - Ensure `WorldLock` contention (`$lockError === true`) calls `$ui->render(...)` with `status = 3` (`LOCK_BUSY`) and HTTP `200 OK`.
4. **Testing Checklist:**
   - Verify magic `"CBM1"`, 2-byte PRG header `00 8F`, exact `payload_len`, and all 8 section offsets against a PHP unpacker unit test.
   - Verify `enc=petscii` vs `enc=ascii` round-trip for mixed-case names, underscores in IDs/URLs (`key_brass`, `scene_01.jpg`), HTML tags (`<b>`, `<br>`), and accented characters.
   - Verify `status=2` (`LOGIN_REQUIRED`) when `session_id` is missing/invalid.
   - Verify `TRUNCATED` flag (`$08`) and `payload_len <= 4096` on an artificially huge room description/console.
   - Verify fair-play parity: no `is_player`, no `target_room_id`, no `pickable`/`volume`.

---

## 10. Fast Inbox / Messages Packet Specification (`CBM2`)

To eliminate JSON polling in the inbox (`READ` / `POPMSG`) screen as well, `UIc64` supports a dedicated **Messages Packet (`CBM2`)** over the exact same `$8F00–$9EFF` RAM buffer, 2-byte PRG load header, `LOAD_CBM` (`$C500`) loader, and `PRINT_L8`/`PRINT_L16` printers.

### 10.1 Unambiguous Request Routing (`view=scene` vs. `view=msgs`)

DimensioneY already distinguishes scene requests from chat-poll requests using the **`view`** query parameter (`php/multiplayer.php`, `UI::parseInput()`):

| Operation | HTTP Request | Packet Returned |
|---|---|---|
| **Room / Status Move** *(default)* | `GET multiplayer.php?format=c64&session_id=<SID>&cmd=<CMD>&param=<P1>&target=<P2>` *(i.e. `view` omitted or `view=scene`)* | **`CBM1`** (Room / Status packet) |
| **Fetch Awaiting Messages** | `GET multiplayer.php?format=c64&view=msgs&session_id=<SID>` *(no `cmd` required; `UI::parseInput()` sets `$cmd = ''`)* | **`CBM2`** (Messages packet) |
| **Dismiss Message & Refresh Inbox** *(single round-trip)* | `GET multiplayer.php?format=c64&view=msgs&session_id=<SID>&cmd=popmsg&param=<MSG_ID>` | **`CBM2`** (Updated messages packet after popping `<MSG_ID>`) |

- **Zero ambiguity on the server:**
  - `format=c64` + `view=msgs` **always** returns a **`CBM2`** binary packet (`Content-Type: application/octet-stream`, HTTP `200 OK`, `X-Dimy-Protocol: CBM2`).
  - `format=c64` without `view=msgs` (or `view=scene`) **always** returns a **`CBM1`** binary packet (`X-Dimy-Protocol: CBM1`).
- **Zero ambiguity on the client:**
  - Magic bytes at `BA + 0..3` are `"CBM1"` (`$43 $42 $4D $31`) for Room/Status and `"CBM2"` (`$43 $42 $4D $32`) for Messages.

### 10.2 Capacity, Expected Size & Truncation (`N = 10`)

- **Maximum messages per packet (`N`):** **10** (matching DimensioneY's 10-message player queue limit in `GameEngine.php` / `Player::$messagesQueue`), delivered in arrival order.
- **Target load area:** Same **`$8F00–$9EFF`** (4,096 bytes), prefixed with the same 2-byte PRG load header (`$00, $8F`).
- **Expected size:**
  - Typical 1–5 messages: **~150–650 bytes**.
  - Full 10 messages: **~900–1,800 bytes**.
  - Hard cap: **4,096 bytes** (`maxPayload`, respecting optional `max` query param clamped to `512..4096`).
- **Truncation policy:**
  - Pack messages sequentially (oldest-first / arrival order).
  - If adding the next message record would exceed `maxPayload`, stop at the whole-record boundary and set `flags` bit 3 (`TRUNCATED = $08`). `total_count` (`BA + 7`) still reports the full queue count while `msg_count` (`BA + 8`) reports the exact number of records packed.
  - If even the very first message exceeds `maxPayload`, truncate its `text` field cleanly with `...` to fit and set `TRUNCATED`.

### 10.3 `CBM2` Wire Envelope & 16-Byte Fixed Header (`BA + 0` .. `BA + 15`)

Bytes `4..11` intentionally mirror `CBM1`'s exact byte offsets so client status/flag/count checks are identical across both packet types:

| Wire / `BA+` Offset | Size | Type | Field | Description |
|---:|---:|---|---|---|
| Wire `0..1` | 2 | bytes | `prg_addr` | `$00, $8F` (`$8F00` little-endian PRG load header) |
| `BA + 0..3` | 4 | bytes | `magic` | Exact signature `$43 $42 $4D $32` (`"CBM2"` in ASCII) |
| `BA + 4` | 1 | `uint8` | `version` | Protocol version: `$01` (`1`) |
| `BA + 5` | 1 | `uint8` | `status` | Same status codes as `CBM1`: `0`=OK, `1`=ERROR, `2`=LOGIN_REQUIRED, `3`=LOCK_BUSY, `4`=LOGGED_OUT, `5`=DEAD |
| `BA + 6` | 1 | `uint8` | `flags` | Same bitmask as `CBM1`: bit 2=`WORLD_RESET`, bit 3=`TRUNCATED`, bit 4=`ENC_ASCII` (`0`=PETSCII, `1`=ASCII) |
| `BA + 7` | 1 | `uint8` | `total_count` | Total awaiting messages in the player's server queue (`0..255`) |
| `BA + 8` | 1 | `uint8` | `msg_count` | Number of message records packed in this packet (`0..10`, always `<= total_count`) |
| `BA + 9` | 1 | `uint8` | `reserved` | Reserved (`$00`) |
| `BA + 10..11` | 2 | `uint16` | `payload_len` | Total payload length in bytes from `BA` (max `4096`) |
| `BA + 12..13` | 2 | `uint16` | `off_msgs` | Offset from `BA` to **Message Records** (`16` / `$0010` when `status = 0`, `0` on error/login-required) |
| `BA + 14..15` | 2 | `uint16` | `off_error` | Offset from `BA` to optional `L16-string` error/status text (`0` if none; populated when `status != 0`) |

### 10.4 Message Record Layout (`BA + off_msgs`)

Repeated **`msg_count`** times sequentially with no padding (all strings sanitized & PETSCII-encoded via §6, or plain ASCII if `enc=ascii`):

| Field | Type | Description |
|---|---|---|
| `flags` | `uint8` | Reserved (`$00`). |
| `msg_id` | `L8-string` | Exact message ID (e.g., `"m1"` or timestamp/UUID token) to pass to `cmd=popmsg&param=<msg_id>`. |
| `sender` | `L8-string` | Sender display name (e.g., `"the surfer"`). |
| `text` | `L16-string` | Message text (multiline allowed; `L16` avoids 255-char truncation and prints directly via `PRINT_L16`). |

### 10.5 Worked `CBM2` Binary Example

Suppose 2 awaiting messages: `m1` from `"surfer"` saying `"Hi!"`, and `m2` from `"guard"` saying `"Halt!"`:

```text
Wire Bytes 0..1 (PRG Load Address -> $8F00):
  00 8F

Payload at BA = $8F00 (Header: 16 bytes, BA+0 .. BA+15):
  BA+00: 43 42 4D 32       ; Magic "CBM2"
  BA+04: 01                ; Version = 1
  BA+05: 00                ; Status = 0 (OK)
  BA+06: 00                ; Flags = 0 (PETSCII, not truncated)
  BA+07: 02                ; total_count = 2
  BA+08: 02                ; msg_count = 2
  BA+09: 00                ; reserved
  BA+10: 31 00             ; payload_len = 49 bytes ($0031)
  BA+12: 10 00             ; off_msgs  = 16 ($0010)
  BA+14: 00 00             ; off_error = 0

Message 1 at BA+16 ($0010):
  00                       ; flags = 0
  02 4D 31                 ; msg_id = "m1"
  06 53 55 52 46 45 52     ; sender = "surfer"
  03 00 C8 49 21           ; text   = "Hi!" (L16)

Message 2 at BA+32 ($0020):
  00                       ; flags = 0
  02 4D 32                 ; msg_id = "m2"
  05 47 55 41 52 44        ; sender = "guard"
  05 00 C8 41 4C 54 21     ; text   = "Halt!" (L16)

Total payload = 49 bytes (51 bytes on the wire including PRG header).
```

### 10.6 Server-Side PHP Implementation Checklist (`CBM2`)

1. **`php/src/UIc64.php`:**
   - Add `public const MAGIC_MSGS = 'CBM2';`, `public const MSGS_HEADER_SIZE = 16;`, and `public const MAX_MSGS = 10;`.
   - Add `buildMessagesPacket(array $context): string` and `renderMessages(array $context): void`:
     - Uses `$context['chat']` (or `$player->getMessages()`), sets `total_count = min(255, count($allMsgs))`, packs up to `min(10, count($allMsgs))` records within `maxPayload`, sets `X-Dimy-Protocol: CBM2`, `Content-Type: application/octet-stream`, HTTP `200 OK`.
     - For error / `LOGIN_REQUIRED` / `LOCK_BUSY` / `DEAD` states on `view=msgs`, sets `off_msgs = 0`, packs the error message as an `L16-string` at `off_error = 16`, and returns HTTP `200 OK`.
   - Add `renderMessagesError(int $status, string $message): void` helper for early-exit auth/lock errors on `view=msgs`.
2. **`php/multiplayer.php`:**
   - In the anonymous / unauthenticated `if ($view === 'msgs')` branch (~line 247): if `$ui instanceof UIc64`, call `$ui->renderMessagesError(UIc64::STATUS_LOGIN_REQUIRED, 'Player authentication required.'); exit;` instead of echoing JSON.
   - In the main `if ($view === 'msgs')` output branch (~line 368): if `$ui instanceof UIc64`, call `$ui->renderMessages($result); exit;` instead of echoing JSON.
   - Note: `cmd=popmsg&param=<id>` combined with `view=msgs` already runs through `GameEngine::processCommand()` first, popping the message before `$result['chat']` is passed to `$ui->renderMessages($result)` — enabling single-request dismiss + refresh.
3. **Testing Checklist (`CBM2`):**
   - `GET ?format=c64&view=msgs&session_id=<SID>` returns `"CBM2"` with exact `total_count`, `msg_count`, `off_msgs = 16`, and valid `msg_id`/`sender`/`text` records.
   - `GET ?format=c64&view=msgs&session_id=<SID>&cmd=popmsg&param=<ID>` pops the message and returns the updated `"CBM2"` packet with decremented `msg_count` in one call.
   - Missing/invalid `session_id` with `format=c64&view=msgs` returns HTTP `200 OK` with `"CBM2"`, `status = 2` (`LOGIN_REQUIRED`), `off_msgs = 0`, `off_error = 16`.
   - Oversized queue (>4,096 bytes) truncates cleanly at whole-record boundary with `TRUNCATED` flag set and `msg_count < total_count`.

---

## 11. Commodore VIC-20 (+32K RAM Expansion / BLK5) Specification (`UIvic20`)

This section defines the **VIC-20 + 32K** counterpart (`UIvic20` on the server, `tools/vic20/prog2fast.bas` on the client). It reuses **100% of the `CBM1` and `CBM2` binary packet formats, PETSCII encoding, status codes, flags, and fair-play rules** defined in §§1–10, changing only the platform selector (`format=vic20`) and the 2-byte PRG load address (`$A000` in BLK5).

### 11.1 Target Platform & Unchanged Flows

- **Target Hardware:** Stock Commodore VIC-20 with **32K RAM expansion** (`BLK1` `$2000–$3FFF`, `BLK2` `$4000–$5FFF`, `BLK3` `$6000–$7FFF`, `BLK5` `$A000–$BFFF`) and a **Meatloaf** IEC-to-HTTP device, running in standard **22-column** mode (no FAST-40 or extra software required).
- **Unchanged Flows:**
  - **Credentials Setup (`tools/vic20/program1.bas`):** Unchanged; continues storing `DYX` + URL + user + pass at `$7F00–$7FFF` (`32512–32767`).
  - **Login & Logout (`cmd=login`, `cmd=logout`):** Unchanged; continues using the existing JSON (`UIbot`) Meatloaf `M POST` path.
  - **Scene Image Download (`image`):** Unchanged; continues calling `getvic20image4.php?image=<IM$>` (`V204` 3,844-byte 4-color full multicolor bitmap loaded into `$1100–$1FFF`), using `image_url` unpacked lazily from Section 1 of `CBM1`.
- **Upgraded Flows (Single-Request Binary via `UIvic20`):**
  - **Recurrent Gameplay Moves:** `GET multiplayer.php?format=vic20&session_id=<SID>&cmd=<CMD>[&param=<P1>][&target=<P2>]` → **`CBM1`** binary packet loaded to `$A000`.
  - **Messages Inbox & Dismiss:** `GET multiplayer.php?format=vic20&view=msgs&session_id=<SID>[&cmd=popmsg&param=<MSG_ID>]` → **`CBM2`** binary packet loaded to `$A000`.

### 11.2 VIC-20 + 32K Memory Map & Target Load Area (`$A000–$AFFF` in BLK5)

On a 32K-expanded VIC-20, stock KERNAL sets Start-of-BASIC (`TXTTAB`, `$2B/$2C`) to `$1201`, which overlaps the `$1000–$1FFF` onboard 4K RAM needed by the VIC-I chip for the `V204` multicolor graphics screen. Therefore, `prog2fast.bas` relocates itself at startup **top-down (backwards, avoiding overlap)** from `$1201` to `$2001`, freeing `$1000–$1FFF` completely while keeping all 23.75 KB (`$2001–$7EFF`) for BASIC and placing CBMCOMM in BLK5 (`$A000–$BFFF`):

| Address Range | Decimal | Size | Owner / Purpose |
|---|---:|---:|---|
| `$0000–$033B` | `0–827` | 828 B | Zero page (`$FB–$FE` free for 6502 ML), stack, OS/KERNAL/BASIC vectors |
| `$033C–$03FB` | `828–1019` | 192 B | **Cassette Buffer:** startup top-down BASIC relocator (`$1201 → $2001`), then overwritten with `LOAD_IMG` + `SET_GFX` (`V204` loader, 133 B; status at `$03FB` = `1019`) |
| `$1000–$1FFF` | `4096–8191` | 4 KB | Standard 22×23 text screen RAM (`$1000–$11FA`) in text mode; `V204` 80×192 multicolor graphics (`$1000–$10EF` matrix + `$1100–$1FFF` bitmap) during `IMAGE` — **isolated from BASIC & CBMCOMM** |
| `$2001–$7EFF` | `8193–32511` | ~23.75 KB | Relocated BASIC V2 program (`prog2fast.bas`), variables, arrays, and string heap (`MEMSIZ` lowered to `$7F00` via `POKE 55, 0 : POKE 56, 127 : CLR`) |
| `$7F00–$7FFF` | `32512–32767` | 256 B | Protected credentials saved by `program1.bas` (`DYX`, URL, user, pass) — **untouched** |
| `$8000–$8FFF` | `32768–36863` | 4 KB | Character Generator ROM |
| `$9000–$97FF` | `36864–38911` | 2 KB | VIC-I (`$9000–$900F`), VIA1/2 (`$9110–$912F`), Color RAM (`$9400–$95FA`) |
| **`$A000–$AFFF`** | **`40960–45055`** | **4 KB** | **CBMCOMM Packet Buffer in BLK5 (`BA = $A000`, exact 4,096-byte mirror of C64 `$8F00–$9EFF`)** |
| `$B000–$B0FF` | `45056–45311` | 256 B | **6502 CBMCOMM ML Helpers in BLK5:** `LOAD_CBM` (streams into `$A000–$AFFF`), `PRINT_L8`, `PRINT_L16`; load status at `$B0FF` (`45311`) |
| `$B100–$BFFF` | `45312–49151` | ~3.75 KB | Free spare RAM in BLK5 |
| `$C000–$FFFF` | `49152–65535` | 16 KB | BASIC & KERNAL ROM |

#### Why `$A000–$AFFF` (BLK5)?
1. **Zero pressure on BASIC RAM:** BASIC keeps the entire `$2001–$7EFF` (~23.75 KB) workspace, leaving generous room for `prog2fast.bas`, arrays, and string heap.
2. **Exact 4,096-byte parity with C64:** Reuses the same `DEFAULT_MAX_PAYLOAD = 4096` and truncation policy (§4.2) with zero protocol changes.
3. **Zero conflict with `program1.bas` credentials (`$7F00–$7FFF`)** and **zero conflict with `IMAGE` (`$1000–$1FFF`)**: After viewing a room image and clearing the screen (`PRINT "{CLR}"`), the cached `CBM1` room packet at `$A000` is still intact, so `prog2fast.bas` re-renders the room immediately from RAM with **zero network round-trip**.

### 11.3 Wire Differences vs. C64 (`UIc64` vs. `UIvic20`)

| Aspect | C64 (`UIc64`) | VIC-20 + 32K (`UIvic20`) |
|---|---|---|
| Query parameter | `format=c64` (or `format=cbm`) | **`format=vic20`** (`ui=vic20` also accepted) |
| Optional `Accept` header | `application/x-dimy-cbm` | `application/x-dimy-vic20` |
| `$this->type` | `'c64'` | `'vic20'` |
| **Wire bytes `0..1` (PRG Load Header)** | `$00, $8F` (`$8F00` / `36608`) | **`$00, $A0` (`$A000` / `40960`)** |
| Packet formats & magic | `CBM1` (32-byte header + 8 sections), `CBM2` (16-byte header + up to 10 msgs) | **Identical** (`CBM1`, `CBM2`) |
| Text encoding (`enc=petscii` default) | Lowercase-mode PETSCII (`CHR$(14)`) + C64 prose colors (`$05`/`$9E` bold, `$99` italic) | Lowercase-mode PETSCII (`CHR$(14)`) + VIC-20 prose colors (`$90` bold, `$9C` italic, `$1F`/`$1C` restore) |
| Line wrapping | Continuous text (`$0D` on newlines; client wraps) | **Identical** (VIC-20 KERNAL wraps at 22 cols; keeps IDs/URLs intact) |
| HTTP status codes | Always `200 OK` (errors in `BA + 5`) | **Identical** |
| Max payload cap | `4,096` bytes (`max` query param `512..4096`) | **Identical** (`4,096` bytes) |

### 11.4 Server-Side PHP Implementation Checklist (`UIvic20`)

1. **`php/src/UIc64.php`:** Uses late static binding (`static::PRG_LOAD_HEADER`, `static::DEFAULT_MAX_PAYLOAD`, `static::HARD_MAX_PAYLOAD`).
2. **`php/src/UIvic20.php` (`namespace Dimx; class UIvic20 extends UIc64`):**
   - `public const PRG_LOAD_HEADER = "\x00\xA0";` (`$A000` little-endian).
   - Sets `$this->type = 'vic20';` in `__construct()`.
3. **`php/src/UI.php` & `php/multiplayer.php`:** Detects `format=vic20` / `ui=vic20` / `Accept: application/x-dimy-vic20`, instantiates `UIvic20`, and includes `'vic20'` in `$isBot`.

### 11.5 Client Design Notes for `tools/vic20/prog2fast.bas`

- **Startup:** Relocate BASIC `$1201 → $2001` **top-down (backwards)** via `$033C` (if `PEEK(44) = 18`), lower `MEMSIZ` to `$7F00` (`POKE 55, 0 : POKE 56, 127 : CLR`), verify `DYX` at `$7F00` (`32512`), install `LOAD_IMG` + `SET_GFX` into `$033C`, and install `LOAD_CBM` + `PRINT_L8` + `PRINT_L16` into `$B000` (`45056`, targeting `BA = $A000` / `40960`, upper bound `$B0` / `176`, status at `$B0FF` / `45311`).
- **Session & Image Compatibility:** Keep `LOGIN`, `LOGOUT`, and `IMAGE` (`getvic20image4.php` → `$1100–$1FFF`) unchanged; after `IMAGE` exits and clears the screen, re-render locally from `$A000` (`GOSUB 700`) without an extra network call.
- **22-Column UI:** Keep all banners/separators trimmed to 22 columns (`DIMY FAST CLIENT`, 22-char `===`/`---`, compact `HELP`/`INBOX`/`INV`/`STATS`/`CMDS` output).


