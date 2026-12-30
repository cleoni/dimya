# DimensioneX Game Engine Command Specification & Reference

This document defines the authoritative command catalog and execution model for the **DimensioneX** game engine. All commands are processed through [`GameEngine::processCommand()`](file:///c:/xampp/htdocs/dimya/php/src/GameEngine.php) within concurrency-guarded critical sections, dispatching events to game objects and formatting output through [`UIhtml`](file:///c:/xampp/htdocs/dimya/php/src/UIhtml.php), [`UIbot`](file:///c:/xampp/htdocs/dimya/php/src/UIbot.php), or [`UIjson`](file:///c:/xampp/htdocs/dimya/php/src/UIjson.php).

> [!NOTE]
> **DimX vs DimY**: This document is based on the original **DimensioneX** (Java) command/event model. Items are tagged for **DimensioneY (PHP)** status: **[DimX only - not yet implemented in DimY]**, **[DimY: partial - ...]**, or **[dropped in DimY]**. Untagged items were verified as implemented in `php/src` (`GameEngine::executeCommandAction`, `Character`, `World::fireEvent`, `ActionsRunner`, `Panel`).

### DimY implementation status

| Item | Status | Detail |
| :--- | :--- | :--- |
| `put` / `insert` command | **Implemented** | Implemented via `Character::actPut`, `GameEngine::executeCommandAction`, `UIhtml` `COMMAND_DEFS` ('OO' model) |
| `hide` command | **Implemented** | Implemented via `Character::actHide` and `AdvObject::hide()` (`GameEngine::executeCommandAction`, `UIhtml` `COMMAND_DEFS` 'O' model); hides room item in place or drops & hides carried item (firing `onLooseItem` / `onReceiveItem`) |
| `save` command & `onSave` event | **Implemented** | Fires `onSave($OWNER=$player, $AGENT=$player, $TARGET=$player)`; returning `0` / `false` aborts saving |
| `profile` command & `onProfile` event | **Implemented (DimY)** | Fires `onProfile($OWNER=$player, $AGENT=$player, $TARGET=null)` (if it returns a non-empty string, prints it on `#console` first) and outputs the built-in `[Profile Settings]` form without altering player location or inventory |
| `chgpass`, `saveprof` & `delacct` commands & `onDeleteAccount` event | **Implemented (DimY)** | Require the player to be actively connected; `chgpass` verifies `current_password` and updates the bcrypt hash; `saveprof` saves player notification settings (`email`, etc.) in a dedicated `dimx_player_prefs` table linked to `dimx_players.id`; `delacct` verifies `current_password`, fires `onDeleteAccount($OWNER=$player, $AGENT=$player, $TARGET=null)` if defined, drops carried items, disconnects the player, and removes engine persistence records (`dimx_players`, `dimx_player_prefs`, `dimx_commands`) |
| `look`: `onLook` cancel / `$TARGET` | **Implemented** | Fires `onLook` with `$TARGET = "explicit"` (via Look command) or `""` (via click); returning `0` / `false` suppresses standard description/items/properties output while preserving any custom `Print`/`Display` from `onLook` |
| `pick`, `drop`, `give`, `put`, `Move` event chains | **Implemented** | Fire full DimX `objRemove` ➔ `objPlace` event sequence (`onExit`/`onLoose`/`onLooseItem`/`whenDropped` ➔ `onEnter`/`onReceive`/`onReceiveItem`/`whenPicked`) with cancellation and rollback if an event returns `0`/`false` |
| `onRotate` event | **DimX only - not yet implemented in DimY** | `rotate`/`rotl`/`rotr`/`rev` update facing and refresh scene, but no `onRotate` event fires |
| `onLogin` event | **DimX only - not yet implemented in DimY** | New/restored players fire `$WORLD` `onNew` and room `onEnter`/`onReceive` upon placement; no separate `onLogin` event |
| `onEnterVehicle` / `onExitVehicle` | **DimX only - not yet implemented in DimY** | Vehicles fire standard `onEnter` / `onExit` / `onReceive` / `onLoose` |
| `go` aliases `walk`, `move`; `look` alias `l`; `use2` alias `combine` | **DimX only - not yet implemented in DimY** | `insert` (for `put`), `usewith` (for `use2`), and `inv`/`inventory` are implemented |
| `onUse` / `onUseWith` | **Implemented** | `actUse` fires `item.onUse` / global `onUse`; `actUseWith` fires `obj1.onUseWith($TARGET=obj2)` |
| `logout` events | **DimY: partial** | Drops carried items (`whenDropped`) and fires `onQuit`, `onExit`, `onLoose`; cancellation not honoured |
| `Cluster` / clustering | **dropped in DimY** | Intentionally removed |
| `Dict` / `DictSorted` | **dropped in DimY** | Replaced by native PHP arrays |
| Core & Custom Commands | **Implemented** | `go`, `look`, `click`, `use`, `use2`/`usewith`, `open`, `close`, `pick`, `drop`, `search`, `hide`, `put`/`insert`, `give`, `say`, `enter`, `exit`, `profile`, `chgpass`, `saveprof`, `delacct`, `save`, `login`, `logout`, `popmsg`, `rotl`/`rotr`/`rev`, custom `PANEL` `BUTTON` commands (models `""`, `"O"`, `"T"`, `"OO"`, `"TO"`), `HOOKS`, `onTick`, `Living`, `onStart`, `onNew`, `onHear`, `onSpeechFinish`, `beforeOpen`/`onOpen`/`onClose`, `onSearch`, `onProfile`, `onDeleteAccount`, `onSave`, `onEnter`/`onExit`/`onReceive`/`onLoose`, `onReceiveItem`/`onLooseItem` |

---

## 1. Command Execution Lifecycle

Every command cycle follows this processing pipeline:

```
[Player / Bot Request]
        │
        ▼
[UI::parseInput()] (Extracts cmd, param, target)
        │
        ▼
[GameEngine::processCommand()]
        │
 ┌──────┴───────────────────────────────────────────────────────┐
 │ Concurrency Guard: WorldLock::executeAtomic (MySQL GET_LOCK) │
 │                                                              │
 │ 1. Load or Seed World                                        │
 │ 2. Ensure Player in starting room                            │
 │ 3. Dispatch Command Action (Core or Custom BUTTON Handler)   │
 │ 4. Fire Script Events ($OWNER, $AGENT, $TARGET)              │
 │ 5. World Clock Tick ($world->tick() & Living checks)         │
 │ 6. Drain Player Console Buffer                               │
 │ 7. Persist Mutated World State                               │
 └──────┬───────────────────────────────────────────────────────┘
        │
        ▼
[UI::render()] ──► HTML Browser (UIhtml) OR JSON Record (UIjson)
```

---

## 2. Built-in Core Commands Catalog

### Summary Table

| Command | Arguments | Aliases | Description / Primary Effect | Events Fired |
| :--- | :--- | :--- | :--- | :--- |
| **`click`** | `target` | - | Point-and-click inspection of an object (`look` with `$TARGET = ""`); clicking a Link in the UI dispatches `go` | `onLook` (`$TARGET = ""`) |
| **`go`** | `link_or_dir` | `walk`, `move` | Traverses a Link or direction (`N`, `S`, `E`, `W`, `U`, `D`) | `onExit`, `onEnter` |
| **`rotate`** | `[direction]` | `rotr`, `rotl` | Rotates player facing orientation (N ➔ E ➔ S ➔ W) | `onRotate` |
| **`look`** | `[target]` | `l` | Inspects an object or current room, returning description and items | `onLook` |
| **`use`** | `target` | - | Uses a single item | `item.onUse`, `onUse` |
| **`use2`** | `item1`, `item2` | `usewith`, `combine`| Uses item1 with item2 (tool with target) | `item1.onUseWith(item2)` |
| **`open`** | `target` | - | Opens a container, door, or link | `onOpen` |
| **`close`** | `target` | - | Closes an opened container, door, or link | `onClose` |
| **`pick`** | `target` | `take`, `get` | Picks up an item from room or open container into player inventory | `onExit`, `onLooseItem`, `whenPicked`, `onReceiveItem` |
| **`drop`** | `target` | - | Drops carried item into current room or vehicle | `whenDropped`, `onLooseItem`, `onEnter`, `onReceiveItem` |
| **`search`** | `[target]` | - | Reveals hidden objects in room or container (`hidden = 0`) | `onSearch` |
| **`hide`** | `target` | - | Conceals an item in room or drops & hides carried item (`hidden = 1`) | `onLooseItem`, `onReceiveItem` (when carried) |
| **`put`** | `item`, `dest` | `insert` | Puts an item into a destination container | `onLooseItem`, `onEnter`, `onReceiveItem` |
| **`give`** | `item`, `character`| - | Offers an item to an NPC or another player | `onLooseItem`, `whenPicked`, `onReceiveItem` |
| **`enter`** | `vehicle` | `board` | Enters a vehicle item | `onEnterVehicle` |
| **`exit`** | - | `leave`, `disembark` | Disembarks vehicle into the surrounding room | `onExitVehicle` |
| **`say`** | `text`, `[target]` | - | Speaks aloud to room/world, or directly to a specific person if target provided | `onHear` |
| **`profile`** | - | - | Displays custom game profile output (via `onProfile`) followed by the built-in `[Profile Settings]` panel on `#console` *(DimensioneY)* | `onProfile` |
| **`chgpass`** | `current_password`, `new_password`, `[confirm_password]` | - | Changes the connected player's account password after verifying the current password *(DimensioneY)* | - |
| **`saveprof`** | `email` | - | Saves the connected player's notification email / profile preferences into `dimx_player_prefs` *(DimensioneY)* | - |
| **`delacct`** | `current_password` | - | Permanently deletes the connected player's engine account after verifying the current password *(DimensioneY)* | `onDeleteAccount`, `onExit`, `onLoose` |
| **`save`** | - | - | Saves current player data (location, inventory, properties, score) | `onSave` |
| **`popmsg`** | `msgid` | - | Discards/deletes a message from the player's incoming message queue after reading | - |
| **`login`** | `[password]` | - | Authenticates player and displays initial room snapshot | `onLogin` |
| **`logout`** | - | - | Disconnects from the virtual world (rendered as "Disconnect" on default PANEL); carried items drop to the floor | `onQuit`, `onExit` |

> [!IMPORTANT]
> **Legacy DimensioneX `savexit` Removed**: The old combined `savexit` ("Save & Exit") command from DimensioneX has been completely removed. It is replaced by two distinct, independent commands:
> - **`save`**: Saves current player data to the database without disconnecting.
> - **`logout`**: Disconnects from the world (rendered as the **Disconnect** button on the control panel), dropping carried inventory to the room floor.

---

## 3. Detailed Command Behaviors

### 1. `click (object)`
* **Intent**: Universal point-and-click interaction default.
* **Mechanism**:
  1. Clicking an exit/passage **`Link`** on screen dispatches `go (link)`.
  2. Clicking any other object (item, character, container) dispatches `click (object)`, which looks at the object and fires `onLook` with `$TARGET = ""` (distinguishing an implicit click from an explicit `look` command where `$TARGET = "explicit"`).

### 2. `go (link)`
* **Intent**: Navigation between rooms through passage links.
* **Parameters**: Direction string (`N`, `S`, `E`, `W`, `U`, `D`) or link identifier.
* **Checks**:
  * Link must exist in current room.
  * Link must be open (`$link->isOpen()`). If closed or locked, movement is prevented.
* **Events**:
  * Fires `onExit` on current room / character.
  * Fires `onEnter` on target destination room.

### 3. `rotate` **[DimY: partial - `onRotate` not fired]**
* **Intent**: Changes player compass facing angle.
* **Parameters**: Optional direction or rotation step (`rotr` for clockwise, `rotl` for counter-clockwise).
* **Behavior**: Updates `$player->facing` through `N` ➔ `E` ➔ `S` ➔ `W` (or sets facing directly).

### 4. `look [object]`
* **Intent**: Inspect room surroundings or specific items/characters.
* **Behavior**:
  * If no target specified: fires `onLook` on current room/vehicle (with `$TARGET = ""`).
  * If target specified: fires `onLook` on the target object (with `$TARGET = "explicit"` when invoked via `look`, or `""` when invoked via `click`). If `onLook` does not return `0`/`false`, displays object description, contained items (if an open container), and public capitalized/showproperties attributes, followed by any console output produced by `onLook`.
* **Events**: Fires `onLook` on the target object (cancellable by returning `0` / `false`).

### 5. `use (object)`
* **Intent**: Single-object interaction (e.g. drinking potion, pulling lever).
* **Location**: Target item must be in player inventory or in the current room.
* **Events**: Fires `[item.id].onUse`, followed by generic `onUse`.

### 6. `use2 (object1), (object2)`
* **Intent**: Dual-object interaction (e.g. key on chest, flint on torch).
* **Location**: `object1` is usually held by player; `object2` is held or in the room.
* **Events**: Fires `[object1.id].onUseWith` with `$TARGET = object2`.

### 7. `open (object)` & `close (object)`
* **Intent**: Manipulate state of doors, chests, links, and vehicles.
* **Behavior**: Sets `open = 1` or `open = 0`. For containers, closing conceals contained items; opening reveals them.
* **Events**: Fires `onOpen` / `onClose`.

### 8. `pick (object)` & `drop (object)`
* **Intent**: Inventory management.
* **`pick`** (`Character::actPick`): Verifies item is accessible (in current room or open container), not hidden, pickable (`pickable = 1`), and player has remaining free space (`getFreeSpace() >= item->volume`). Executes `objRemove` on the source container (`onExit` on item ➔ `onLooseItem` on container; returning `0`/`false` cancels pickup before removal), moves item to player contents, and executes `objPlace` on the player (`whenPicked` on item ➔ `onReceiveItem` on player; returning `0`/`false` cancels and rolls back if the item is still in player contents).
* **`drop`** (`Character::actDrop`): Verifies player carries the item and destination room/vehicle has remaining free space. Executes `objRemove` on the player (`whenDropped` on item ➔ `onLooseItem` on player), moves item into the enclosing room/vehicle, and executes `objPlace` (`onEnter` on item ➔ `onReceiveItem` on destination).

### 9. `search [object]` & `hide (object)`
* **Intent**: Concealment and discovery.
* **`search`**: Searches target container/object (or current room if omitted) for hidden items, ways, or inner items (`onSearch` is fired on each candidate; returning `0`/`false` prevents discovery).
* **`hide`**: Conceals target item (`hideable > 0`, not already hidden, and empty) by setting `hidden = true`. If the item is carried by the player, it is first moved into the enclosing room/container (firing `onLooseItem` / `onReceiveItem`).

### 10. `put (object), (destination)`
* **Intent**: Placing an item into a container item (e.g. `put key into bag`).
* **Control Panel & UI**: Included as standard button **Put** (model `OO`) on the default `PANEL`. In `UIhtml`, clicking Put prompts the player to select the item to put, then the destination container.
* **Checks**:
  * Both objects must be accessible to the player.
  * Cannot put an object into itself.
  * Both must be items (`Item`).
  * Item must be pickable.
  * If source container is closed or another character, action is rejected.
  * Destination container must be open and have sufficient capacity (`getFreeSpace() >= item->volume`).
* **Events**: Fires `onLooseItem` (on origin container), `whenDropped` (if origin is character) or `onExit` (on item), `onEnter` (on item), and `onReceiveItem` (on destination container). Cancellable if an event script returns `0`/`false`.
* **Output**: Displays confirmation message `"You put the <b>{item->name}</b> into the <b>{destination->name}</b>."` (or appropriate rejection message: `"It's closed."`, `"There's not enough room."`, etc.).

### 11. `give (object), (character)`
* **Intent**: Handing an item to an NPC or another player in the room.
* **Checks**: Character must accept the item per its `accepts` filter rule.
* **Events**: Fires `onLooseItem` on origin container, `whenPicked` on item, and `onReceiveItem` on recipient character.

### 12. `enter (object)` & `exit`
* **Intent**: Boarding and disembarking vehicles.
* **`enter`**: Moves player into vehicle container (`$player->move($vehicle)`). Serves uniquely to enter `VEHICLE` items. Checks vehicle capacity and open state.
* **`exit`**: Moves player out of vehicle back into the room containing the vehicle (`$player->move($vehicle->container)`).
* **Control Panel**: Included as standard buttons **Enter** (model `O`) and **Exit** (model `""`) on the default `PANEL`.
* **Events**: Fires `onExit` (from room/vehicle) and `onEnter` (into vehicle/room), plus `onReceive` / `onLoose`.

### 13. `say (text), [target]`
* **Intent**: Speech and communication.
* **Behavior**:
  * If `target` is omitted: broadcasts speech to current room or world (subject to world interphone settings).
  * If `target` is a room ID: delivers message to that room.
  * If `target` is a player/character name: whispers privately.
  * Speech messages from chat controls (`say`, speech textbox) and script instructions (`Speak`) are delivered directly to the chat messages queue (`#msgs` / `multiplayer.php?view=msgs` / UIjson `'chat'`) and do not pollute the room description / console space.
* **Events**: Fires `onHear` on each receiving occupant.

### 13b. `profile` *(DimensioneY)*
* **Intent**: Displays in-game player profile options and built-in account/profile settings on `#console` without modifying player location, inventory, or world state.
* **Effect**:
  1. Fires `onProfile` (`$OWNER = $player`, `$AGENT = $player`, `$TARGET = null`).
  2. `onProfile` may return a `string` or `null` (and/or use `Print` / `Display`). If `onProfile` returns a non-empty string, that string is outputted on `#console` **prior** to the built-in profile settings block.
  3. Outputs the built-in `[Profile Settings]` form (change password and delete profile controls) on `#console`.
* **Events**: Fires `onProfile` (not cancellable; return value is optional custom HTML/text string prepended before built-in profile settings).
* **Reserved System Commands (`GameEngine::RESERVED_COMMANDS`)**: The commands **`profile`**, **`chgpass`** (change password), **`delacct`** (delete account), and **`saveprof`** (save profile notification settings) are reserved exclusively to the game engine (`protected const RESERVED_COMMANDS` in `GameEngine.php`) and **cannot be redefined** by game developers via `GUI` `HOOKS`, `$WORLD.hooks`, `EVENT cmd_<name>`, or custom `PANEL` `BUTTON`/`CMD` event overrides (`chgpass`, `delacct`, and `saveprof` cannot be placed in panels at all; `BUTTON profile` may optionally customize its caption, tooltip, and `ICON`/`IMAGE`—e.g. `BUTTON profile,"Info","Profilo"`—without overriding `onProfile`). Attempting to redefine a reserved command in a `.dxw` / `.dxl` file triggers an error in `debug.log` during game loading.

### 13c. `chgpass` *(DimensioneY)*
* **Intent**: Changes the authenticated player's password from the `[Profile Settings]` form rendered on `#console` (or via JSON/API request) without disconnecting or altering location/inventory.
* **HTTP / Form Parameters**:
  * `cmd=chgpass` (always passed by `#form_chgpass` in `#console`, both via asynchronous `sendCmd('chgpass', '', '', this)` POST and standard HTML form POST fallback).
  * `current_password` (or `arg0` / `param` for API clients): player's existing password, verified against the stored hash.
  * `new_password` (or `arg1` / `target` for API clients): desired new password (stored encrypted with `password_hash(..., PASSWORD_DEFAULT)`).
  * `confirm_password`: confirmation of the new password (validated against `new_password` whenever supplied).
* **Behavior**:
  * Requires the player to be actively connected in the world (`$world->players`).
  * Validates that all fields are non-empty, `new_password === confirm_password`, and `current_password` matches the player's stored password.
  * On failure, displays an error message on `#console` alongside the `[Profile Settings]` form so the player can retry.
  * On success, updates the password hash in `dimx_players` (or file persistence) and in memory, and displays `"Password changed successfully."` on `#console`. Plaintext passwords are never written to `debug.log`.

### 13d. `delacct` *(DimensioneY)*
* **Intent**: Permanently deletes the connected player's account from engine persistence storage after password verification and optional game-level cleanup.
* **UI Confirmation & HTTP Parameters**:
  * In `UIhtml`, clicking **Delete Profile** inside `[Profile Settings]` pops up a confirmation dialog: `"Your account cannot be recovered after deletion. Are you sure?"` and proceeds only if the user confirms.
  * Submits `cmd=delacct` along with `current_password` from the profile form (or `arg0` / `param` for API clients).
* **Behavior**:
  1. Requires the player to be actively connected in the world (`$world->players`).
  2. Requires `current_password` to be provided in the profile form (if missing, writes `"Current password must be provided in the profile form."` on `#console` and re-displays the profile form) and to match the player's stored password.
  3. If `EVENT onDeleteAccount` (or `<player>.onDeleteAccount`) is defined, executes it (`$OWNER = $player`, `$AGENT = $player`, `$TARGET = null`) so the game can clean up any game-managed data (`SaveSetting` keys, bank accounts, marriages, buildings, etc.).
  4. Force-drops carried inventory items into the current room/container, notifies room occupants, fires `onExit` / `onLoose`, and removes the player from the active world.
  5. Removes engine persistence records belonging to the account (`dimx_players` / `player_*.json`, `dimx_player_prefs` / `player_prefs_*.json`, and `dimx_commands` / `cmd_*.txt`) and terminates the player's session (`logged_out = true`, `account_deleted = true`).
* **Events**: Fires `onDeleteAccount` (if defined), followed by standard departure `onExit` / `onLoose`.

### 13e. `saveprof` *(DimensioneY)*
* **Intent**: Saves engine-level player profile/notification settings (starting with `email`) triggered by the **[Save]** button next to the `email` input in `[Profile Settings]`.
* **Storage (`dimx_player_prefs`)**:
  * Stored in a dedicated table **`dimx_player_prefs`** (`player_id INT UNSIGNED PRIMARY KEY`, `world_id`, `email`, `email_verified_at`, `prefs_json`, `last_read_at`, `updated_at` — or `player_prefs_<world>_<player_id>.json` in file-fallback mode), linked `1:1` to `dimx_players.id` so notification emails, verification timestamps (`email_verified_at`, initially `NULL`), and future notification preferences / last-read timestamps remain isolated from `dimx_players`.
* **Behavior**:
  * Requires the player to be actively connected in `$world->players`.
  * Validates `email` format when non-empty (an empty string clears a previously saved email and resets `email_verified_at` to `NULL`).
  * When a new or changed non-empty email is saved, resets `email_verified_at` to `NULL` and automatically enqueues an outbound `activation` email in `dimx_mail_queue` via `MailManager::enqueueActivation()` (subject to the 1-per-24h rate limit). Re-saving the same unverified email when no activation has been queued in the last 24h also queues an activation email; re-saving an already-verified email leaves `email_verified_at` untouched and does not enqueue a new activation email.
  * Clicking the confirmation link (`mail.php?action=confirm&t=<token>`) validates the 48-hour token via `MailManager::handleConfirm()` and populates `dimx_player_prefs.email_verified_at` and `last_read_at`. The `[Profile Settings]` form displays a **Verified** / **Not verified** badge next to the Email label.
  * Does not fire any SmallBasic event (pure engine-managed storage).

### 14. `save`
* **Intent**: Saves current player data to the database without leaving the game.
* **Effect**: Fires `onSave` (`$OWNER = $player`, `$AGENT = $player`, `$TARGET = $player`). If not cancelled (return value is not `0` / `false`), persists score, room location, properties/attributes, and carried inventory items into `dimx_players`.
* **Events**: Fires `onSave` (cancellable).
* **Output**: Displays confirmation message `"Game saved!"`.

### 15. `login [password]` **[DimY: partial - `onLogin` not fired]**
* **Intent**: Connects player or bot character to world.
* **Credentials & Storage**:
  * **Nickname**: Plaintext display name stored in `dimx_players.name`.
  * **Database Account ID (`id`)**: Permanent auto-increment integer (`id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY`) indexing the account in the database.
  * **Game Engine Player ID (`$player->id`)**: Ephemeral string identifier living only in engine memory (e.g. `p_17_859e69cf`) that is generated anew on every login session and changes each time the user connects.
  * **Password**: One-way encrypted with cryptographically secure bcrypt (`password_hash($pass, PASSWORD_DEFAULT)`). Never stored or readable in plaintext.
* **Dual-Mode Behavior**:
  * **Existing Account**: If the nickname is already registered, verifies supplied password using `password_verify()`. If incorrect, rejects connection (HTML error alert or JSON `401 Unauthorized` with status `login_required`).
  * **New Account**: If the nickname does not exist, registers and creates the account automatically, stores the hashed password and bot flag (`is_bot`), generates the unique numeric ID, and connects player to the world.
* **Presentation Modes**:
  * **Human Browser (`UIhtml`)**: Displays login form with dedicated Nickname and Password fields (password masked via `<input type="password">`). On failure, displays inline error alert and pre-fills nickname. The web UI is **fully responsive**; there is no dropdown list to choose screen sizes on the login form, and no `width` or `height` query parameters on the calling `multiplayer.php` URL are needed.
  * **Bot API (`UIjson`)**: Accepts credentials via JSON body or query parameters (`username`, `password`). Returns structured JSON snapshot with player's `numeric_id` and `is_bot` boolean flag.
* **Effect**: Validates credentials, places player in start room, and generates initial room snapshot. Fires `onLogin`.

### 16. `logout`
* **Intent**: Disconnects from the virtual world (rendered as the **Disconnect** button on the control panel).
* **Effect**:
  * **Drops all carried items in inventory onto the current room floor** (firing `whenDropped` for each item).
  * Notifies other room occupants that the player has left the game.
  * Fires `onQuit` and `onExit`.
  * Removes player from active world memory and clears the active session.
* **Legacy Replacement**: Completely replaces the old legacy DimensioneX combined `savexit` ("Save & Exit") command. Saving progress is an independent action performed via `save`.

### 17. `popmsg (msgid)`
* **Intent**: Dismiss/delete an incoming message from the player's private message queue (Msgs / `#msgs`) after reading.
* **Parameters**: `msgid` (the identifier of the message to remove).
* **Behavior**:
  * Looks up the message by `id` in the player's incoming messages queue (`$player->messagesQueue`).
  * If found, removes that message from the player's queue.
  * In `UIhtml`, each message in Msgs (`#msgs`) is rendered with a clickable red/grey `✕` button (`chat-pop-btn`). Clicking it immediately removes the message from the client view and dispatches `cmd=popmsg&param=<msgid>` asynchronously to the engine.
  * The player's incoming message queue is empty upon connection, retains at most the 10 most recent incoming messages in arrival order (oldest first), and older messages are automatically discarded when new ones arrive. Messages spoken before a player spawns in the game are never delivered to that player's queue.

---

## 4. Prebuilt Panels & Command Sets

Panels define the authoritative command sets accepted by the engine and exposed to human/bot players. In DimensioneY, two prebuilt panels are maintained:

1. **`default` PANEL**:
   - The full adventure gameplay command set.
   - Includes: `look`, `go`, `use`, `pick`, `drop`, `open`, `close`, `search`, `say` (`txtBox`), `help`, `save`, and `exit`.
2. **`chat` PANEL**:
   - A communication, inspection, and session command set.
   - Includes: `look`, `click`, `use`, speech box (`txtBox`), `say`, `save`, and `exit` (movement `go` is also always valid).
   - Inventory-altering actions (`pick`, `drop`, `open`, `close`, `search`, etc.) are disallowed and rejected while this panel is active.

### Script Instruction: `SetPanel`
Scripts can switch panels globally for the world or for specific containers/players:
```dxw
SetPanel $WORLD, "chat"      ' Enforces reduced chat-only command set globally
SetPanel $WORLD, "default"   ' Restores normal adventure gameplay command set
```

### Script Instruction: `Speak` (§3.9.29, Developer's Reference p. 88)
Syntax: `Speak [speaker,] [destination,] msg1 [, msg2, ...]`
- **Speaker parameter is optional**: It should be the ID of the character which will send the message. If omitted, the default is `$OWNER`. If it does not refer to a `CHARACTER` object (e.g. when called from an `Item` or `Room` event), then the system default character is used (`"a voice..."`, id `SYS`).
- **Destination parameter is optional**: If omitted, the implicit target is `$AGENT` (delivered privately in chat to the player causing the event). Can also be `$WORLD` (broadcast), a room, or another player/character.
- **Sequential Dialogue Cycles**: When multiple message arguments are supplied, they cycle sequentially across repeated interactions for that destination.
- **Completion Marker `"*"`**: A phrase `"*"` indicates speech finished and fires `onSpeechFinish` on the target without emitting text to chat.

## 5. Custom Panel Button Commands

World developers can define new buttons and commands in `.dxw` world definitions:

```dxw
PANEL lab_controls
    BUTTON scan, "Scan Room", "Run bio-scanner", onScan
    BUTTON teleport, "Teleport", "Jump to sanctuary", onTeleport
END PANEL
```

When a player or bot issues a custom command (e.g. `cmd=scan`):
1. `GameEngine` checks built-in commands first.
2. If not a core command, it searches for registered script event hooks:
   - `world.events["cmd_scan"]`
   - `world.events["onScan"]`
3. Dispatches event with `$OWNER = $player`, `$AGENT = $player`, `$TARGET = $targetId`, and dynamic parameters passed in `$param`.

---

## 6. The Event Model & Special Script Variables (Developer's Reference §4.1.3 & §4.1.4)

SmallBasic scripts in DimensioneX and DimensioneY rely fundamentally on the system event model and four special variables: **`$OWNER`**, **`$AGENT`**, **`$TARGET`**, and **`$WORLD`**.

### 6.1 Event Parameter Roles (§4.1.3, Developer's Reference pp. 102–103)

Whenever an event fires (e.g. `onLook`, `onUseWith`, `onEnter`, `whenPicked`, `Living`), the engine automatically instantiates and binds the participating objects into predefined roles:

| Special Variable | Role Description | Concrete Examples |
|:---|:---|:---|
| **`$OWNER`** | The object that **owns** the event (the object to which the event is directly associated). | In `surfer.onLook`, the surfer is `$OWNER`. In `altar.onUseWith`, the altar is `$OWNER`. In container `chapel.onLooseItem`, the chapel is `$OWNER`. |
| **`$AGENT`** | The object (usually a `Player` or `Character`) that **caused** the action or triggered the event. | When a player clicks or looks at the surfer, the interacting player is `$AGENT`. When a player drops an apple, that player is `$AGENT`. When a character moves through a link, that character is `$AGENT`. |
| **`$TARGET`** | The secondary object, destination link/room, or situational argument involved in the interaction. | In `key.onUseWith`, the door being unlocked is `$TARGET`. In `onLook`, `$TARGET` is `"explicit"` if the Look command was invoked via button/command, or `""` (empty string) if triggered by clicking the object. In `onLooseItem`, `$TARGET` is the item leaving the container. In `onSpeechFinish`, `$TARGET` is the character who received the speech. |
| **`$WORLD`** | The global `World` instance representing the environment. | Provides direct access to world properties and configuration (e.g. `$WORLD.mode`, `$WORLD.name`, `$WORLD.tick_length`), world-wide broadcasting (`Broadcast`), and panel switching (`SetPanel $WORLD, "chat"`). |

#### Summary of Standard Roles by Event:

| Event | $OWNER | $AGENT | $TARGET | Cancellable? (Return 0) | Notes |
|:---|:---|:---|:---|:---:|:---|
| `onLook` | Object looked at | Character/Player looking | `"explicit"` (via Look button) or `""` (via click) | Yes | Returning `0` / `false` cancels standard description/properties display |
| `onUse` | Item being used | Character using item | Target or `null` | No | Single item activation |
| `onUseWith` | First item / tool | Character using | Second item / target object | No | Combines or applies tool on target |
| `beforeOpen` | Item being opened | Character opening item | Unused | Yes | Returning `0` / `false` keeps item locked/closed |
| `onOpen` | Item being opened | Character opening item | Unused | No | Post-open trigger |
| `onClose` | Item being closed | Character closing item | Unused | No | Post-close trigger |
| `whenPicked` | Item being picked | Character picking up item | Character receiving item | No | Executes right before `onReceiveItem` |
| `whenDropped`| Item being dropped | Character dropping item | Container receiving item | No | Executes right before `onLooseItem` |
| `onEnter` | Object entering container | Character moving object | Container entered | No | Precedes `onReceive` |
| `onExit` | Object exiting container | Character moving object | Container exited | Yes | Returning `0` / `false` aborts movement |
| `onReceive` | Container receiving | Character causing move | Object entering container | Yes | Default `true`; returning `false` rejects receipt |
| `onLoose` | Container losing character | Character causing move | Destination Link or object | Yes | Returning `0` / `false` aborts departure |
| `onReceiveItem`| Container receiving item | Character causing move | Item being received | Yes | Triggers right after `whenPicked` |
| `onLooseItem` | Container losing item | Character causing move | Item being lost | Yes | Returning `0` / `false` cancels pickup/loss |
| `onProfile` | Player viewing profile | Player | `null` | No | *(DimensioneY)* Returns `string` or `null`; if non-empty string, outputted on `#console` prior to built-in `[Profile Settings]` form |
| `onDeleteAccount` | Player deleting account | Player | `null` | No | *(DimensioneY)* Optional cleanup hook executed during `delacct` (after password verification, before player removal & engine account deletion) |
| `onSave` | Player saving | Player | Player (if Save) or `""` (if exit) | Yes | Returning `0` / `false` aborts save operation |
| `onSearch` | Item to be found | Character searching | Unused | Yes | Returning `0` / `false` leaves item hidden |
| `Living` | Character evaluated | Same character | Same character | Yes | Evaluated each tick; returning `0` / `false` causes NPC death |
| `onSpeechFinish`| Character speaking | Character speaking | Character receiving speech | No | Triggered when NPC finishes `Speak "*"` sequence |

---

### 6.2 Script Return Values & Action Cancellation (§4.1.4, Developer's Reference p. 103)

1. **Default Success Semantics**:
   All SmallBasic event scripts implicitly return success (`true` / `1`) when execution completes without an explicit `Return` statement.
2. **Action Cancellation**:
   For cancellable events (listed in the table above), scripts can return `0` or `false` using the `Return` instruction:
   ```dxw
   EVENT Living
   ACTIONS
       ' Restores health slightly each clock tick
       $OWNER.Health = $OWNER.Health + 0.2
       If $OWNER.Health > 10
           $OWNER.Health = 10
       End_If
       ' Return non-zero to keep character alive; return 0/false causes character to die
       Return $OWNER.Health > 0
   END_EVENT
   ```
   ```dxw
   EVENT chest.beforeOpen
   ACTIONS
       If $AGENT.has_key <> 1
           Display "The chest is firmly locked! You need a golden key."
           Return 0    ' Cancels open action; chest remains closed
       End_If
       Return 1        ' Chest unlocks and opens
   END_EVENT
   ```
3. **Execution Termination**:
   Executing `Return <expression>` immediately terminates execution of the event script, returning the evaluated boolean or numeric scalar back to the engine caller.

---

## 6. Gateway Views (`multiplayer.php?view=*`)

Clients interact with DimensioneY via the `multiplayer.php` gateway. The `view` query parameter (via GET or POST) selects the response representation:

| View Parameter | Description | Supported Formats |
|---|---|---|
| `view=scene` *(default)* | Full interactive gameplay screen containing the scene viewport (`#display`), navigation/inventory dashboard (`#dashboard`), action controls (`#ctrls`), and incoming chat panel (`#msgs`). | HTML (`UIhtml`), JSON (`UIjson`/`UIbot`) |
| `view=players` | "Who's Online" status view (§1.2.16). Displays the active player count; when called with `format=extended`, lists all connected players and their current room locations. | HTML, JSON |
| `view=hof` | "Hall of Fame" view. Displays the World Name, version, and the table of completed `Goal` victory events (from `dimx_goals`), sorted from latest to oldest with Date, Player Name, World Version, and Goal Message. | HTML, JSON |
| `view=msgs` | Lightweight real-time chat & system messages polling endpoint for `#msgs` and async command delivery. | JSON |


