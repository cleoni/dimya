<?php
declare(strict_types=1);

namespace Dimx;

/**
 * World
 *
 * Central game environment singleton and aggregate root.
 * Manages all rooms, active players, NPCs, items, exits/links, global clock ticks,
 * event dispatching ($OWNER, $AGENT, $TARGET), and persistence.
 */
class World extends DimxObject
{
    public string $site = '';
    public string $help = 'https://www.dimensionex.net/en/quick_start.htm';
    public string $author = '';
    public string $version = '';
    public string $logoSrc = '';
    public string $charts = '';
    public string $instanceId = '';
    public string $bgcolor = '#9DB9E9';
    public int $interphone = 1; // 0=room only, 1=world with vehicle privacy, 2=global
    public int $tickLength = 30; // Seconds between clock ticks
    public int $playerTimeout = 30; // Seconds of inactivity allowed before a player is killed
    public int $lastTick = 0; // Timestamp of last executed clock tick
    public mixed $mode = 0; // 0 = stopped / lobby / won (Goal), 1 = adventure running, or string like "pre", "play"
    public int $savegamePersistence = 2; // 0=restart only, 1=version only, 2=permanent
    public bool $disableAutoRestore = false; // Is AutoRestore feature disabled? Default=false (World.java)
    public bool $reset = false;
    public mixed $logger = null;
    public int $dynObjCount = 0; // Counter for dynamically generated object IDs (_obj0, _obj1...)

    // Screen and viewport design dimensions
    public int $screenwidth = 800; // Target design screen display size (default 800)
    public int $screenheight = 600; // Target design screen display size (default 600)
    public int $sceneWidth = 350; // Default room scene width (default 350)
    public int $sceneHeight = 235; // Default room scene height (default 235)
    public int $iconSize = 16; // Default on-screen icon size (default 16)
    public string $imagesFolder = ''; // Remote or local base images folder
    public string $navigatorUrl = ''; // Full URL of multiplayer.php navigator endpoint

    /** @var array<string> Blacklisted client IPs */
    public array $bannedClients = [];

    /** @var array<string, Room> World rooms index */
    public array $rooms = [];

    /** @var array<string, Character> Non-player characters index */
    public array $characters = [];

    /** @var array<string, Player> Connected players index */
    public array $players = [];

    /** @var array<string, Item> Items index */
    public array $items = [];

    /** @var array<string, Link> Links/ways index */
    public array $links = [];

    /** @var array<string, Event> Registered script events, functions, and hooks */
    public array $events = [];

    /** @var array<string, Panel> Available command panels */
    public array $panels = [];

    /** @var string|null Default attributes string for characters and players defined under CHARACTERS section */
    public ?string $charactersDefaultAttrlist = null;

    public ?Character $defaultCharacter = null;
    public ?Panel $defaultPanel = null;
    public ?Room $startRoom = null;
    public ?string $defaultRoom = null;
    public ?PersistenceManager $persistence = null;
    public ?GameEngine $engine = null;

    /** @var array<string, array> Sets and arrays defined in SETS section */
    public array $sets = [];

    /** @var array<string, Skin> Available skins indexed by skin id */
    public mixed $skins = [];
    public mixed $skinslist = '';

    /** @var Skin|null Default skin for connected players */
    public ?Skin $defaultSkin = null;

    /** @var array<string> Runtime debug execution log */
    public array $log = [];

    /**
     * Transient record of recently killed players (keyed by lowercase player name)
     * so their next browser request/poll is redirected to the death page with their last sound
     * instead of re-spawning them in the world.
     *
     * @var array<string, array{player_name:string, sound:?string, messages:array, time:int}>
     */
    public array $pendingDeaths = [];

    public function recordPlayerDeath(Player $player): void
    {
        $now = time();
        foreach ($this->pendingDeaths as $k => $entry) {
            if (($now - (int)($entry['time'] ?? 0)) > 300) {
                unset($this->pendingDeaths[$k]);
            }
        }
        $key = strtolower(trim($player->name));
        if ($key !== '') {
            $this->pendingDeaths[$key] = [
                'player_name' => $player->name,
                'sound'       => $player->sound,
                'messages'    => $player->clientConsole,
                'time'        => $now,
            ];
        }
    }

    public function consumePendingDeath(string $playerName): ?array
    {
        $key = strtolower(trim($playerName));
        if ($key === '' || !isset($this->pendingDeaths[$key])) {
            return null;
        }
        $entry = $this->pendingDeaths[$key];
        unset($this->pendingDeaths[$key]);
        if ((time() - (int)($entry['time'] ?? 0)) > 300) {
            return null;
        }
        return $entry;
    }

    public function getSet(string $name): ?array
    {
        return $this->sets[$name] ?? $this->getProperty($name) ?? null;
    }

    public function initLogger(): void
    {
        $this->logger = new class($this) {
            private World $world;
            public function __construct(World $world)
            {
                $this->world = $world;
            }
            public function debug(mixed $msg): void
            {
                $this->world->log($msg);
            }
            public function info(mixed $msg): void
            {
                $this->world->log($msg);
            }
            public function warn(mixed $msg): void
            {
                $this->world->log($msg);
            }
            public function error(mixed $msg): void
            {
                $this->world->log($msg);
            }
            public function incIndent(): void
            {
                $this->world->incIndent();
            }
            public function decIndent(): void
            {
                $this->world->decIndent();
            }
        };
    }

    public function __construct(string $id = 'world', string $name = 'DimensioneX World')
    {
        parent::__construct($id, $name, null);
        $this->world = $this;
        $this->initLogger();
        $this->instanceId = uniqid('dimx_inst_', true);

        // Build prebuilt DimensioneY panels (default and chat)
        $this->panels['default'] = Panel::createDefaultPanel();
        $this->panels['chat']    = Panel::createChatPanel();
        $this->defaultPanel      = $this->panels['default'];
        $this->lastTick          = time();

        // Initialize default skin
        $defaultSkin = new Skin('default', 'Default', '/skins/default/');
        $this->skins['default'] = $defaultSkin;
        $this->defaultSkin = $defaultSkin;

        // Initialize core world properties (single uppercase instance per DXW directive property)
        $this->setProperty('NAME', $this->name);
        $this->setProperty('SITE', $this->site);
        $this->setProperty('HELP', $this->help);
        $this->setProperty('AUTHOR', $this->author);
        $this->setProperty('VERSION', $this->version);
        $this->setProperty('MODE', $this->mode);
        $this->setProperty('LOGOSRC', $this->logoSrc);
        $this->setProperty('INTERPHONE', $this->interphone);

        $this->log("World created with id=" . $this->id);
    }

    /**
     * Retrieve a Skin instance from this world by its ID or Name (case-insensitive).
     */
    public function getSkin(?string $idOrName): ?Skin
    {
        if ($idOrName === null) {
            return null;
        }
        $target = strtolower(trim($idOrName));
        if ($target === '') {
            return null;
        }
        foreach ($this->skins as $key => $skin) {
            if (strtolower((string)$key) === $target || strtolower($skin->id) === $target || strtolower($skin->name) === $target) {
                return $skin;
            }
        }
        return null;
    }

    public function getPanel(string $id): ?Panel
    {
        return $this->panels[strtolower(trim($id))] ?? null;
    }

    /**
     * Collect all command IDs from every BUTTON/SUBMIT/CMD defined across all world panels.
     *
     * @return array<string>
     */
    public function getAllPanelCommands(): array
    {
        $cmds = [];
        foreach ($this->panels as $panel) {
            foreach ($panel->getAvailableCommands() as $c) {
                $cmds[$c] = true;
            }
        }
        return array_keys($cmds);
    }

    public function addPanel(Panel $panel): void
    {
        $this->panels[strtolower($panel->id)] = $panel;
    }

    public function setPanel(string|Panel $panel): bool
    {
        $panelId = is_string($panel) ? $panel : $panel->id;
        $this->log("Setting panel: {$panelId} in whole world");

        $p = is_string($panel) ? $this->getPanel($panel) : $panel;
        if ($p === null) {
            return false;
        }
        $this->defaultPanel = $p;
        foreach ($this->players as $player) {
            $player->setPanel($p);
        }
        return true;
    }

    public function broadcast(string $msg): bool
    {
        $this->log("Displaying: {$msg} in whole world");
        return $this->display($msg);
    }

    /**
     * Broadcast a system voice chat message to all connected players in the world.
     */
    public function speakSystem(string $text): bool
    {
        $sender = ($this->defaultCharacter !== null && $this->defaultCharacter->name !== '')
            ? $this->defaultCharacter->name
            : I18n::t('a voice');
        return $this->postChatMessage($sender, $text);
    }

    /**
     * Signal that the game objective has been achieved and the adventure is completed.
     * Sets world mode to 0 (game won / completed), broadcasts the goal message,
     * posts a chat message, logs the event, and records the goal event in persistence.
     *
     * @param string      $agentName Name of player or character achieving the goal
     * @param string|null $message   Optional custom goal message
     * @param int         $score     Player score at time of completion
     */
    public function goal(string $agentName, ?string $message = null, int $score = 0): bool
    {
        $this->log("Action: GOAL");

        $finalMsg = $message;
        if ($finalMsg === null || $finalMsg === '') {
            $finalMsg = I18n::t("<b>%s</b> has reached the goal!", $agentName);
        }

        $this->broadcast($finalMsg);

        $sender = $this->defaultCharacter?->name ?? I18n::t('a voice');
        $this->postChatMessage($sender, $finalMsg);

        $this->mode = 0;
        $this->setProperty('mode', 0);
        $this->setProperty('MODE', 0);

        $pm = $this->persistence ?? GameEngine::$activeInstance?->pm;
        if ($pm !== null) {
            $pm->recordGoal($this->id, $agentName, $score, $this->version ?: null, $finalMsg);
        }

        return true;
    }

    /** @var array<array{id: int|string, sender: string, text: string, time: string}> In-memory recent chat messages queue */
    public array $chatQueue = [];

    /**
     * Post a chat message from a player, character, or the system to the world message queue
     * and delivers it directly to each relevant connected player's incoming message queue.
     *
     * @param string      $sender    Name of character, player, or system voice speaking
     * @param string      $text      The spoken text
     * @param string|null $recipient Optional specific recipient player name
     * @param string|null $roomId    Optional specific room ID to broadcast speech within
     */
    public function postChatMessage(string $sender, string $text, ?string $recipient = null, ?string $roomId = null): bool
    {
        $text = trim($text);
        if ($text === '') {
            return false;
        }

        $msgId   = (string)(int)(microtime(true) * 1000);
        $msgTime = date('H:i:s');

        $msg = [
            'id'        => $msgId,
            'sender'    => $sender,
            'recipient' => $recipient,
            'text'      => $text,
            'time'      => $msgTime,
        ];
        $this->chatQueue[] = $msg;

        // Deliver directly to target player(s) incoming message queue
        if ($recipient !== null && $recipient !== '') {
            $p = $this->getPlayerByName($recipient);
            if ($p instanceof Player) {
                $p->deliverMessage($sender, $text, $msgId, $msgTime, $recipient);
            }
        } elseif ($roomId !== null && $roomId !== '') {
            $container = $this->getRoom($roomId) ?? $this->getItem($roomId);
            if ($container instanceof PeopleContainer) {
                foreach ($container->getOccupants() as $occ) {
                    if ($occ instanceof Player) {
                        // When a Speak operation is performed on a Room/container, speaking player should not deliver a message to himself
                        if (strcasecmp($occ->name, $sender) !== 0 && strcasecmp($occ->id, $sender) !== 0) {
                            $occ->deliverMessage($sender, $text, $msgId, $msgTime, null);
                        }
                    }
                }
            }
        } else {
            foreach ($this->players as $p) {
                if ($p instanceof Player) {
                    if (strcasecmp($p->name, $sender) !== 0 && strcasecmp($p->id, $sender) !== 0) {
                        $p->deliverMessage($sender, $text, $msgId, $msgTime, null);
                    }
                }
            }
        }

        if ($this->persistence !== null) {
            $this->persistence->postMessage($this->id, $sender, $text, $recipient);
        }

        return true;
    }

    /**
     * Prevent serializing runtime service instances (like PersistenceManager/PDO) and transient execution logs.
     */
    public function __sleep(): array
    {
        $vars = array_keys(get_object_vars($this));
        return array_values(array_diff($vars, ['persistence', 'engine', 'logger', 'log']));
    }

    public function __wakeup(): void
    {
        $this->initLogger();
        if (!is_array($this->players)) {
            $this->players = [];
        } else {
            foreach ($this->players as $k => $p) {
                if (!$p instanceof Player) {
                    unset($this->players[$k]);
                }
            }
        }
        // Deduplicate legacy lowercase/alias world properties from previously serialized states
        if (isset($this->properties['GUI.LOGOSRC'])) {
            if ($this->logoSrc === '' && !empty($this->properties['GUI.LOGOSRC'])) {
                $this->logoSrc = (string)$this->properties['GUI.LOGOSRC'];
            }
            unset($this->properties['GUI.LOGOSRC']);
        }
        $coreUpper = [
            'name'    => ['NAME', $this->name],
            'site'    => ['SITE', $this->site],
            'help'    => ['HELP', $this->help],
            'author'  => ['AUTHOR', $this->author],
            'version' => ['VERSION', $this->version],
            'mode'    => ['MODE', $this->mode],
            'logosrc' => ['LOGOSRC', $this->logoSrc],
        ];
        $deduped = [];
        $seenLower = [];
        foreach ($this->properties as $k => $v) {
            $kStr = (string)$k;
            $kl = strtolower($kStr);
            if (array_key_exists($kl, $coreUpper)) {
                [$upperKey, $declaredVal] = $coreUpper[$kl];
                if (!isset($seenLower[$kl])) {
                    $deduped[$upperKey] = $declaredVal;
                    $seenLower[$kl] = $upperKey;
                }
                continue;
            }
            if (isset($seenLower[$kl])) {
                $deduped[$seenLower[$kl]] = $v;
            } else {
                $deduped[$kStr] = $v;
                $seenLower[$kl] = $kStr;
            }
        }
        $this->properties = $deduped;
    }

    public function getProperty(string $name): mixed
    {
        if (strcasecmp($name, 'GUI.LOGOSRC') === 0) {
            return parent::getProperty('LOGOSRC');
        }
        if (strcasecmp($name, 'interphone') === 0) {
            return $this->interphone;
        }
        return parent::getProperty($name);
    }

    public function setProperty(string $name, mixed $value): mixed
    {
        $lower = strtolower($name);
        if ($lower === 'gui.logosrc') {
            return parent::setProperty('LOGOSRC', $value);
        }
        if ($lower === 'interphone') {
            $parsed = is_string($value) && strcasecmp(trim($value), 'true') === 0
                ? 1
                : (is_string($value) && strcasecmp(trim($value), 'false') === 0 ? 0 : (int)$value);
            $this->interphone = max(0, min(2, $parsed));
            return parent::setProperty('INTERPHONE', $this->interphone);
        }
        if ($lower === 'hooks' || $lower === 'gui.hooks') {
            if (is_string($value)) {
                $validPairs = [];
                foreach (explode(',', $value) as $hookPair) {
                    $trimmedPair = trim($hookPair);
                    if ($trimmedPair === '') {
                        continue;
                    }
                    $eqPos = strpos($trimmedPair, '=');
                    $hookCmd = trim($eqPos !== false ? substr($trimmedPair, 0, $eqPos) : $trimmedPair);
                    if ($hookCmd !== '' && GameEngine::isReservedCommand($hookCmd)) {
                        $this->triggerError(
                            "Command '{$hookCmd}' is reserved by the game engine and cannot be redefined in HOOKS",
                            null,
                            GameEngine::$currentScriptFile !== '' ? GameEngine::$currentScriptFile : null,
                            GameEngine::$currentScriptLine > 0 ? GameEngine::$currentScriptLine : null
                        );
                        continue;
                    }
                    $validPairs[] = $trimmedPair;
                }
                $value = implode(',', $validPairs);
            }
            return parent::setProperty('hooks', $value);
        }
        // Protect core internal collections from being overwritten by SmallBasic script variables/arrays (e.g. ARRAY players)
        if (in_array($lower, ['players', 'rooms', 'characters', 'items', 'links', 'contents', 'sets', 'events', 'skins'], true)) {
            $key = $this->resolvePropertyKey($name);
            $this->properties[$key] = $value;
            return $value;
        }
        return parent::setProperty($name, $value);
    }

    public function addRoom(Room $room): void
    {
        $room->world = $this;
        $this->rooms[$room->id] = $room;
        $this->contents[$room->id] = $room;
    }

    public function getRoom(string $id): ?Room
    {
        if (isset($this->rooms[$id])) {
            return $this->rooms[$id];
        }
        foreach ($this->rooms as $k => $r) {
            if (strcasecmp((string)$k, $id) === 0) {
                return $r;
            }
        }
        return null;
    }

    public function addCharacter(Character $character): void
    {
        $character->world = $this;
        $this->characters[$character->id] = $character;
        $this->contents[$character->id] = $character;
    }

    public function getCharacter(string $id): ?Character
    {
        if (isset($this->characters[$id])) {
            return $this->characters[$id];
        }
        foreach ($this->characters as $k => $c) {
            if (strcasecmp((string)$k, $id) === 0) {
                return $c;
            }
        }
        return null;
    }

    /**
     * Retrieve or instantiate the world's default system speaker character ("SYS", "a voice...").
     */
    public function getDefaultCharacter(): Character
    {
        if ($this->defaultCharacter === null) {
            if (isset($this->characters['SYS'])) {
                $this->defaultCharacter = $this->characters['SYS'];
            } else {
                $sys = new Character($this, I18n::t('a voice'), 'SYS');
                $sys->showmode = AdvObject::SHOW_OFFSCREEN;
                $this->addCharacter($sys);
                $this->defaultCharacter = $sys;
            }
        }
        return $this->defaultCharacter;
    }

    public function addPlayer(Player $player): void
    {
        $player->world = $this;
        $this->players[$player->id] = $player;
        $this->characters[$player->id] = $player;
        $this->contents[$player->id] = $player;
    }

    public function getPlayer(string $id): ?Player
    {
        return $this->players[$id] ?? null;
    }

    /**
     * Retrieve an active in-memory player by their database numerical account ID.
     */
    public function getPlayerByNumericId(mixed $numericId): ?Player
    {
        if ($numericId === null || $numericId === '' || $numericId === 0 || $numericId === '0') {
            return null;
        }
        foreach ($this->players as $p) {
            if ((string)$p->numericId === (string)$numericId) {
                return $p;
            }
        }
        return null;
    }

    /**
     * Retrieve an active in-memory player by their display nickname.
     */
    public function getPlayerByName(string $name): ?Player
    {
        $target = strtolower(trim($name));
        if ($target === '') {
            return null;
        }
        foreach ($this->players as $p) {
            if (strtolower(trim($p->name)) === $target) {
                return $p;
            }
        }
        return null;
    }

    /**
     * Retrieve a character by their display name (case-insensitive).
     */
    public function getCharacterByName(string $name): ?Character
    {
        $target = strtolower(trim($name));
        if ($target === '') {
            return null;
        }
        foreach ($this->characters as $c) {
            if (strtolower(trim($c->name)) === $target) {
                return $c;
            }
        }
        return null;
    }

    /**
     * Check if a player or character with the given name (or id) is currently active in the World.
     */
    public function isNameInUse(string $name): bool
    {
        $target = strtolower(trim($name));
        if ($target === '') {
            return false;
        }

        // Check active players (display name or in-memory ID)
        foreach ($this->players as $p) {
            if (strtolower(trim($p->name)) === $target || strtolower(trim($p->id)) === $target) {
                return true;
            }
        }

        // Check characters (NPCs and entities in the world, by display name or definition ID)
        foreach ($this->characters as $c) {
            if (strtolower(trim($c->name)) === $target || strtolower(trim($c->id)) === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * Force-drop all items carried by a character into their current container
     * (falling back to their enclosing room or the default room if needed).
     * Fires all normal drop events (whenDropped, onLooseItem, onEnter, onReceiveItem)
     * while ignoring false/0 cancellation outcomes so items always fall.
     */
    public function forceDropCharacterItems(Character $c): void
    {
        if (empty($c->contents)) {
            return;
        }

        $primaryDest = ($c->container instanceof AdvObject) ? $c->container : $c->getRoom();
        $defaultRoomObj = !empty($this->defaultRoom) ? $this->getRoom($this->defaultRoom) : null;
        if ($defaultRoomObj === null && !empty($this->rooms)) {
            $firstRoom = reset($this->rooms);
            if ($firstRoom instanceof Room) {
                $defaultRoomObj = $firstRoom;
            }
        }
        $fallbackRoom = $c->getRoom() ?? $defaultRoomObj;

        foreach (array_reverse(array_values($c->contents)) as $item) {
            if (!$item instanceof AdvObject || $item->container !== $c || $item->world === null) {
                continue;
            }
            $dropped = false;
            if ($primaryDest instanceof AdvObject) {
                $dropped = $item->moveTo($primaryDest, $c, false, false);
            }
            if (!$dropped && $item->container === $c && $item->world !== null
                && $fallbackRoom instanceof AdvObject && $fallbackRoom !== $primaryDest
            ) {
                $item->moveTo($fallbackRoom, $c, false, false);
            }
        }
    }

    /**
     * Remove a player from world registry and their current room/container.
     * Force-drops any remaining carried items to the player's current container first
     * (firing drop events while ignoring cancellation outcomes) so items are never
     * orphaned inside a disconnected player.
     */
    public function removePlayer(Player|string $player): ?Player
    {
        $id = is_string($player) ? $player : $player->id;
        $p  = $this->players[$id] ?? null;
        if ($p !== null) {
            $this->forceDropCharacterItems($p);
            unset($this->players[$id]);
            unset($this->characters[$id]);
            unset($this->contents[$id]);
            if ($p->container !== null) {
                $p->container->removeObject($p);
            }
        }
        return $p;
    }

    /**
     * Removes a Character or Player from the world (or moves a Player to limbo if stayZombie is true).
     * Matches DimensioneX Java World.removePeople().
     */
    public function removePeople(Character $c, bool $stayZombie = false, bool $dropItems = true, ?string $altMessage = null): bool
    {
        if ($dropItems) {
            $this->forceDropCharacterItems($c);
        }

        if (!$stayZombie) {
            $this->log("Character {$c->id} definitely dies.");
            $c->die(true, $dropItems ? 1 : 2);
            unset($this->characters[$c->id]);
            unset($this->contents[$c->id]);
            if ($c->isPlayer()) {
                unset($this->players[$c->id]);
                $message = $altMessage ?? I18n::t("%s has left us.", $c->getName());
                $sender = ($this->defaultCharacter !== null && $this->defaultCharacter->name !== '')
                    ? $this->defaultCharacter->name
                    : I18n::t('a voice');
                $this->postChatMessage($sender, $message);
            }
        } else {
            $this->log("Character {$c->id} goes to limbo.");
            $c->sendCmd('refresh!ctrls');
            $c->sendCmd('refresh!scene');
            if ($c->container !== null) {
                $c->container->removeObject($c);
            }
        }

        return true;
    }

    /**
     * Removes a Room from the world and detaches any links connected to it.
     * Matches DimensioneX Java World.removeRoom().
     */
    public function removeRoom(Room $r): bool
    {
        foreach (array_values($this->links) as $link) {
            if ($link instanceof Link && ($link->startsFrom($r->id) || $link->leadsTo($r->id) || isset($r->ways[$link->id]))) {
                $this->removeLink($link);
            }
        }
        $r->die(true, 0);
        unset($this->rooms[$r->id]);
        unset($this->contents[$r->id]);
        return true;
    }

    /**
     * Removes a Link from the world and detaches it from connected rooms.
     */
    public function removeLink(Link $link): bool
    {
        foreach ($link->fromto as $fromId => $toRoom) {
            $fromRoom = $this->rooms[$fromId] ?? null;
            if ($fromRoom instanceof Room) {
                unset($fromRoom->ways[$link->id]);
                $fromRoom->sendCmd('refresh!scene');
            }
            if ($toRoom instanceof Room) {
                unset($toRoom->ways[$link->id]);
                $toRoom->sendCmd('refresh!scene');
            }
        }
        foreach ($this->rooms as $room) {
            if (isset($room->ways[$link->id])) {
                unset($room->ways[$link->id]);
                $room->sendCmd('refresh!scene');
            }
        }
        $link->die(true, 0);
        unset($this->links[$link->id]);
        unset($this->contents[$link->id]);
        return true;
    }

    /**
     * Generate a unique sequential dynamic object ID (_obj0, _obj1, ...).
     */
    public function getNextId(): string
    {
        do {
            $id = "_obj" . ($this->dynObjCount++);
        } while (isset($this->contents[$id]) || isset($this->items[$id]) || isset($this->characters[$id]) || isset($this->rooms[$id]));
        return $id;
    }

    public function addItem(Item $item, bool $defineId = false): void
    {
        $item->world = $this;
        if ($defineId || $item->id === '' || $item->id === '(new)') {
            $item->id = $this->getNextId();
        }
        $this->items[$item->id] = $item;
        $this->contents[$item->id] = $item;
    }

    public function getItem(string $id): ?Item
    {
        if (isset($this->items[$id])) {
            return $this->items[$id];
        }
        foreach ($this->items as $k => $itm) {
            if (strcasecmp((string)$k, $id) === 0) {
                return $itm;
            }
        }
        return null;
    }

    /**
     * Get all world objects (rooms, characters, players, items, contents).
     * Matches DimensioneX Java World.getContents().
     *
     * @return array<string, mixed>
     */
    public function getContents(bool $checkOpen = false): array
    {
        return array_merge($this->rooms, $this->characters, $this->players, $this->items, $this->contents);
    }

    public function addLink(Link $link): void
    {
        $link->world = $this;
        $this->links[$link->id] = $link;
        $this->contents[$link->id] = $link;
    }

    public function getLink(string $id): ?Link
    {
        if (isset($this->links[$id])) {
            return $this->links[$id];
        }
        foreach ($this->links as $k => $lnk) {
            if (strcasecmp((string)$k, $id) === 0) {
                return $lnk;
            }
        }
        return null;
    }

    /**
     * Resolves an object by ID across all world collections (rooms, items, characters, players, links, contents).
     */
    public function getObjectExt(string $id): ?DimxObject
    {
        $id = trim($id);
        if ($id === '' || strcasecmp($id, 'world') === 0 || strcasecmp($id, '$world') === 0) {
            return $this;
        }
        if (strcasecmp($id, 'sys') === 0) {
            return $this->getDefaultCharacter();
        }
        $exact = $this->contents[$id]
            ?? $this->rooms[$id]
            ?? $this->items[$id]
            ?? $this->characters[$id]
            ?? $this->players[$id]
            ?? $this->links[$id]
            ?? null;
        if ($exact !== null) {
            return $exact;
        }
        foreach ([$this->contents, $this->rooms, $this->items, $this->characters, $this->players, $this->links] as $coll) {
            foreach ($coll as $k => $obj) {
                if (strcasecmp((string)$k, $id) === 0 && $obj instanceof DimxObject) {
                    return $obj;
                }
            }
        }
        return null;
    }

    public function registerEvent(Event $event): void
    {
        $this->events[$event->id] = $event;
    }

    public function getNavigatorUrl(): string
    {
        if ($this->navigatorUrl !== '') {
            return $this->navigatorUrl;
        }
        if (!empty($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/multiplayer.php'));
            $dir = rtrim(dirname($script), '/');
            if ($dir === '.' || $dir === '\\') {
                $dir = '';
            }
            return $scheme . '://' . $_SERVER['HTTP_HOST'] . $dir . '/multiplayer.php';
        }
        $base = rtrim((string)($this->engine?->baseUrl ?? ''), '/');
        if ($base !== '') {
            return str_ends_with($base, 'multiplayer.php') ? $base : $base . '/multiplayer.php';
        }
        return 'multiplayer.php';
    }

    public function getHookEvent(string $hookCmd): ?string
    {
        $hookCmd = trim($hookCmd);
        if ($hookCmd === '' || GameEngine::isReservedCommand($hookCmd)) {
            return null;
        }
        $hooksRaw = (string)$this->getProperty('hooks');
        if ($hooksRaw === '') {
            return null;
        }
        foreach (explode(',', $hooksRaw) as $pair) {
            $eqPos = strpos($pair, '=');
            if ($eqPos === false) {
                continue;
            }
            $k = trim(substr($pair, 0, $eqPos));
            $v = trim(substr($pair, $eqPos + 1));
            if ($k !== '' && $v !== '' && strcasecmp($k, $hookCmd) === 0) {
                return $v;
            }
        }
        return null;
    }

    public function getEvent(string $id): ?Event
    {
        if (isset($this->events[$id])) {
            return $this->events[$id];
        }
        foreach ($this->events as $k => $ev) {
            if (strcasecmp($k, $id) === 0) {
                return $ev;
            }
        }
        return null;
    }

    /**
     * Dispatch an event to registered script handlers using standard DimensioneX event model.
     * Looks first for an object-qualified handler (e.g. 'sword.onUse'), then generic ('onUse').
     *
     * @param string $eventId Name of event (e.g. 'onLook', 'onEnter', 'whenPicked')
     * @param DimxObject|null $owner The $OWNER object
     * @param mixed $agent The $AGENT initiator
     * @param mixed $target The $TARGET secondary object
     * @param array<string, mixed> $input Dynamic input parameters
     * @param mixed $defaultResult Default return value
     * @return mixed
     */
    public function fireEvent(
        string $eventId,
        ?DimxObject $owner = null,
        mixed $agent = null,
        mixed $target = null,
        array $input = [],
        mixed $defaultResult = true
    ): mixed {
        $ownerStr  = $owner !== null ? (string)$owner : 'null';
        $agentStr  = $agent instanceof DimxObject ? (string)$agent->id : (is_scalar($agent) ? (string)$agent : 'null');
        $targetStr = $target instanceof DimxObject ? (string)$target->id : (is_scalar($target) ? (string)$target : '');
        $inputStr  = !empty($input) ? (',input=' . Event::formatVarspaceValue($input, $this)) : '';
        $this->log("world.fireEvent: {$eventId}(\$OWNER={$ownerStr},\$AGENT={$agentStr},\$TARGET={$targetStr}{$inputStr})");

        // 1. Try qualified event: owner.eventId (e.g., 'altar.onLook')
        if ($owner !== null) {
            $qualifiedId = "{$owner->id}.{$eventId}";
            if (isset($this->events[$qualifiedId])) {
                return $this->events[$qualifiedId]->fire($owner, $agent, $target, $input, $defaultResult, $this);
            }
            foreach ($this->events as $k => $ev) {
                if (strcasecmp($k, $qualifiedId) === 0) {
                    return $ev->fire($owner, $agent, $target, $input, $defaultResult, $this);
                }
            }
        }

        // 2. Try generic event: eventId (e.g., 'onLook')
        if (isset($this->events[$eventId])) {
            return $this->events[$eventId]->fire($owner, $agent, $target, $input, $defaultResult, $this);
        }
        foreach ($this->events as $k => $ev) {
            if (strcasecmp($k, $eventId) === 0) {
                return $ev->fire($owner, $agent, $target, $input, $defaultResult, $this);
            }
        }

        return $defaultResult;
    }

    /**
     * Evaluates a SmallBasic expression or function call at runtime (e.g. for '@...' in LABEL or DESCRIPTION).
     * Mirrors DimensioneX World.evaluateExpression(expression, owner, agent, targetid, input).
     */
    public function evaluateExpression(
        string $expression,
        ?DimxObject $owner = null,
        mixed $agent = null,
        mixed $target = null,
        array $input = []
    ): mixed {
        $expression = trim($expression);
        if ($expression === '') {
            return '';
        }

        // If it's a bare event/function identifier without parentheses and exists in world->events, fire it directly
        if (!str_contains($expression, '(') && $this->getEvent($expression) !== null) {
            return $this->fireEvent($expression, $owner ?? $this, $agent, $target, $input);
        }

        $isOuter = ActionsRunner::beginExecution();
        $runner = new ActionsRunner($this, $owner ?? $this, $agent, $target, $input);
        try {
            ActionsRunner::checkExecutionLimits($this, '', 0);
            return $runner->evalValue($expression);
        } catch (ScriptTimeoutException $e) {
            if (!$isOuter) {
                throw $e;
            }
            $runner->displayError("ERROR: " . $e->getMessage());
            return '';
        } catch (\Throwable $e) {
            $runner->displayError("ERROR: " . $e->getMessage());
            return '';
        } finally {
            ActionsRunner::endExecution($isOuter);
        }
    }

    /**
     * Executes the global world clock tick:
     * Checks if time passed since the last tick is >= tickLength.
     * If so (or if $force is true):
     * 1. Updates lastTick timestamp.
     * 2. Fires global 'onTick' event.
     * 3. Fires 'Living' event for each Character to evaluate NPC AI / survival.
     *
     * @param bool $force If true, bypasses the elapsed time check.
     * @return bool True if tick was executed, false if skipped.
     */
    public function tick(bool $force = false): bool
    {
        $now = time();

        if (!$force) {
            if ($this->lastTick === 0) {
                $this->lastTick = $now;
                return false;
            }

            if (($now - $this->lastTick) < $this->tickLength) {
                return false;
            }
        }

        $this->lastTick = $now;
        $nextTickStr = date('Y-m-d H:i:s', $now + $this->tickLength);
        $this->log("*Tick* - next at {$nextTickStr}");
        $this->log("Checking survival...");

        // Fire onTick
        $this->fireEvent('onTick', $this, null, null);

        // Check for inactive players (> 30s since last interaction) and kill them
        $playersToCheck = array_values($this->players);
        foreach ($playersToCheck as $player) {
            if (!$player instanceof Player) {
                continue;
            }
            $last = (int)($player->lastInteraction ?: $player->lastActive ?: $player->getProperty('lastInteraction') ?: $player->getProperty('lastActive') ?: 0);
            if ($last > 0 && ($now - $last) >= $this->playerTimeout) {
                $this->log("Player {$player->name} ({$player->id}) timed out after " . ($now - $last) . "s of inactivity - killing player.");
                $this->forceDropCharacterItems($player);
                $player->die(true, 1);
                $this->removePlayer($player);
                $this->speakSystem(I18n::t('%s has lost connection', $player->name));
            }
        }

        // Fire Living for all characters (snapshot array since dying characters are removed)
        foreach (array_values($this->characters) as $char) {
            if ($char->container === null) {
                continue;
            }
            $lives = $this->fireEvent('Living', $char, $char, null, [], true);
            if ($lives === false || $lives === 0 || $lives === '0') {
                $this->log("{$char->name} dies because EVENT Living returned false:");
                if ($char instanceof Player) {
                    // Trigger onDie BEFORE removing the player from $this->players so
                    // PlaySound $WORLD, "..." reaches the dying player as their last sound.
                    $this->fireEvent('onDie', $char, $char, null, [], false);
                    $char->isDead = true;
                    $this->recordPlayerDeath($char);
                    $this->removePeople($char, false, true, null);
                } else {
                    $this->removePeople($char, false, true, null);
                }
            }
        }

        return true;
    }

    /**
     * Broadcast message to all connected players in the world.
     */
    public function display(string $msg): bool
    {
        $this->log("Displaying: {$msg} in whole world");
        foreach ($this->players as $player) {
            $player->display($msg);
        }
        return true;
    }

    /**
     * Broadcast a one-shot sound FX to all connected players in the world.
     */
    public function playSound(string $soundfile): bool
    {
        $this->log("Sounding: {$soundfile} in the whole world");
        foreach ($this->players as $player) {
            $player->playSound($soundfile);
        }
        return true;
    }

    /**
     * Broadcast a client command to all connected players in the world.
     * Matches DimensioneX World.sendCmd().
     */
    public function sendCmd(string $cmd): bool
    {
        $this->log("Sending: {$cmd} to the whole world");
        foreach ($this->players as $player) {
            if ($player instanceof Player) {
                $player->sendCmd($cmd);
            }
        }
        return true;
    }

    /**
     * Sets the background music property on the world and broadcasts it to all connected players.
     */
    public function playBackground(string $soundfile, bool $loop = false): bool
    {
        $soundfile = trim($soundfile);

        // Matches DimensioneX World.java:1839-1854: broadcast background sound to currently
        // connected players without persisting it as a permanent world property.
        $this->log("Playing background sound: {$soundfile} in the whole world");
        foreach ($this->players as $player) {
            $player->playBackground($soundfile, $loop);
        }
        return true;
    }

    /**
     * Resolve a sound filename against the world's IMAGESFOLDER.
     */
    public function resolveSoundUrl(string $soundfile): string
    {
        $soundfile = trim($soundfile);
        if ($soundfile === '') {
            return '';
        }
        if (
            str_starts_with($soundfile, 'http://') ||
            str_starts_with($soundfile, 'https://') ||
            str_starts_with($soundfile, '/')
        ) {
            return $soundfile;
        }
        $folder = rtrim($this->imagesFolder, '/');
        if ($folder !== '') {
            if (str_starts_with($soundfile, $folder . '/')) {
                return $soundfile;
            }
            return $folder . '/' . $soundfile;
        }
        return $soundfile;
    }

    public function log(mixed $message): void
    {
        $line = "[" . date('H:i:s') . "] " . (is_scalar($message) ? (string)$message : json_encode($message));
        $this->log[] = $line;

        if ($this->engine instanceof GameEngine) {
            $this->engine->log($message);
        } elseif (GameEngine::$activeInstance !== null) {
            GameEngine::$activeInstance->log($message);
        }
    }

    public function incIndent(): void
    {
        if ($this->engine instanceof GameEngine) {
            $this->engine->incIndent();
        } elseif (GameEngine::$activeInstance !== null) {
            GameEngine::$activeInstance->incIndent();
        }
    }

    public function decIndent(): void
    {
        if ($this->engine instanceof GameEngine) {
            $this->engine->decIndent();
        } elseif (GameEngine::$activeInstance !== null) {
            GameEngine::$activeInstance->decIndent();
        }
    }

    public function logDebug(string $msg): void
    {
        $this->log($msg);
    }

    /**
     * Trigger and format a game engine error with source file name and line number,
     * logging it to debug.log and optionally displaying it to a destination object/player/world.
     */
    public function triggerError(
        string $errMsg,
        ?DimxObject $destination = null,
        ?string $fileShort = null,
        ?int $line = null
    ): string {
        $formatted = GameEngine::formatError($errMsg, $fileShort, $line);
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
     * Persist world state via the configured persistence manager.
     */
    public function save(): bool
    {
        if ($this->persistence !== null) {
            return $this->persistence->saveWorld($this);
        }
        return false;
    }

    /**
     * Restore world state via the configured persistence manager.
     */
    public function load(): bool
    {
        if ($this->persistence !== null) {
            return $this->persistence->loadWorld($this);
        }
        return false;
    }

    /**
     * Retrieves a persisted setting by key.
     * Matches DimensioneX World.getSetting() and DimxParser.funGetSetting().
     */
    public function getSetting(string $key, mixed $default = null): mixed
    {
        $val = null;
        $pm = $this->persistence ?? GameEngine::$activeInstance?->pm;
        if ($pm !== null) {
            $val = $pm->getSetting($this->id, $key, null);
        }
        if ($val === null) {
            $val = $this->properties[$key] ?? $default;
        }
        if (is_string($val) && str_starts_with($val, '!set!')) {
            $setStr = substr($val, 5);
            if ($setStr === '') {
                return [];
            }
            $parts = explode(',', $setStr);
            $res = [];
            foreach ($parts as $part) {
                if ($part === '') {
                    continue;
                }
                if (str_contains($part, '=')) {
                    [$k, $v] = explode('=', $part, 2);
                    $k = str_replace(['!1!', '!2!'], [',', '='], trim($k));
                    $v = str_replace(['!1!', '!2!'], [',', '='], trim($v));
                    if (is_numeric($v)) {
                        $v = str_contains($v, '.') ? (float)$v : (int)$v;
                    }
                    $res[$k] = $v;
                } else {
                    $k = str_replace(['!1!', '!2!'], [',', '='], trim($part));
                    $res[$k] = '';
                }
            }
            uksort($res, 'strcasecmp');
            return $res;
        }
        return $val;
    }

    /**
     * Persists a setting by key.
     * Matches DimensioneX World.saveSetting() and Dict.toSettingsPair().
     */
    public function saveSetting(string $key, mixed $value): bool
    {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $k => $v) {
                $escK = str_replace([',', '='], ['!1!', '!2!'], (string)$k);
                $vStr = ($v instanceof DimxObject) ? (string)$v->id : (is_scalar($v) ? (string)$v : '');
                $escV = str_replace([',', '='], ['!1!', '!2!'], $vStr);
                $parts[] = "{$escK}={$escV}";
            }
            $value = '!set!' . implode(',', $parts);
        }
        $this->properties[$key] = $value;
        $pm = $this->persistence ?? GameEngine::$activeInstance?->pm;
        if ($pm !== null) {
            return $pm->saveSetting($this->id, $key, (string)$value);
        }
        return true;
    }

    /**
     * Resolve a relative image/icon filename against this world's imagesFolder.
     */
    public function resolveImageUrl(string $url): string
    {
        return Image::resolveUrl($url, $this->imagesFolder);
    }

    /**
     * Generate complete HTML snapshot of the world and engine state.
     */
    public function htmlAdminSnapshot(): string
    {
        $engineVersion = GameEngine::getEngineVersion();
        $worldVersion  = (string)($this->getProperty('version') ?? '1.0');
        if ($worldVersion === '') {
            $worldVersion = '1.0';
        }
        $serverTime    = date('D M d H:i:s T Y');

        $roomsCount = count($this->rooms);
        $charCount  = count($this->characters);
        $eventCount = count($this->events);
        $waysCount  = count($this->links);
        $itemsCount = count($this->items);
        $panelCount = count($this->panels);

        $sb = "<a name=\"top\" id=\"top\"></a>\n";
        $sb .= "<div class=\"snapshot-container\">\n";
        $sb .= "Engine version: " . htmlspecialchars($engineVersion, ENT_QUOTES, 'UTF-8') . "<br>\n";
        $sb .= "World: " . htmlspecialchars($this->name, ENT_QUOTES, 'UTF-8') . " v." . htmlspecialchars($worldVersion, ENT_QUOTES, 'UTF-8') . "<br>\n";
        $sb .= "Images folder: " . htmlspecialchars($this->imagesFolder, ENT_QUOTES, 'UTF-8') . "<br>\n";
        $sb .= "Server time is now: " . htmlspecialchars($serverTime, ENT_QUOTES, 'UTF-8') . "<br><br>\n";

        $sb .= "Players: ";
        if (empty($this->players)) {
            $sb .= "(none)<br>\n";
        } else {
            $pLinks = [];
            foreach ($this->players as $p) {
                $pIdEsc   = htmlspecialchars($p->id, ENT_QUOTES, 'UTF-8');
                $pNameEsc = htmlspecialchars((string)$p, ENT_QUOTES, 'UTF-8');
                $pLinks[] = "<a href=\"#{$pIdEsc}\">{$pNameEsc}</a>";
            }
            $sb .= implode(', ', $pLinks) . "<br>\n";
        }

        $sb .= "<ul>\n";
        $sb .= "<li><a href=\"#rooms\">{$roomsCount} rooms</a></li>\n";
        $sb .= "<li><a href=\"#characters\">{$charCount} characters</a></li>\n";
        $sb .= "<li><a href=\"#events\">({$eventCount}) events</a></li>\n";
        $sb .= "<li><a href=\"#ways\">{$waysCount} links</a></li>\n";
        $sb .= "<li><a href=\"#items\">{$itemsCount} items</a></li>\n";
        $sb .= "<li><a href=\"#properties\">World properties</a></li>\n";
        $sb .= "<li><a href=\"#panels\">{$panelCount} panels</a></li>\n";
        $sb .= "</ul>\n";

        // Rooms section
        $sb .= "<p><a name=\"rooms\" id=\"rooms\"></a></p>\n<h1>{$roomsCount} rooms</h1>\n<ul>\n";
        foreach ($this->rooms as $room) {
            $sb .= $room->htmlAdminSnapshot();
        }
        $sb .= "</ul>\n<p><a href=\"#top\">Summary</a></p>\n";

        // Characters section
        $sb .= "<p><a name=\"characters\" id=\"characters\"></a></p>\n<h1>{$charCount} characters</h1>\n<ul>\n";
        foreach ($this->characters as $char) {
            $sb .= $char->htmlAdminSnapshot();
        }
        $sb .= "</ul>\n<p><a href=\"#top\">Summary</a></p>\n";

        // Events section
        $sb .= "<p><a name=\"events\" id=\"events\"></a></p>\n<h1>({$eventCount}) events</h1>\n<ul>\n";
        foreach ($this->events as $event) {
            $sb .= $event->htmlAdminSnapshot();
        }
        $sb .= "</ul>\n<p><a href=\"#top\">Summary</a></p>\n";

        // Links / Ways section (supports both #ways and #links anchors)
        $sb .= "<p><a name=\"ways\" id=\"ways\"></a><a name=\"links\" id=\"links\"></a></p>\n<h1>{$waysCount} links</h1>\n<ul>\n";
        foreach ($this->links as $link) {
            $sb .= $link->htmlAdminSnapshot();
        }
        $sb .= "</ul>\n<p><a href=\"#top\">Summary</a></p>\n";

        // Items section
        $sb .= "<p><a name=\"items\" id=\"items\"></a></p>\n<h1>Items</h1>\n<ul>\n";
        foreach ($this->items as $item) {
            $sb .= $item->htmlAdminSnapshot();
        }
        $sb .= "<li>Items count={$itemsCount}</li>\n";
        $sb .= "</ul>\n<p><a href=\"#top\">Summary</a></p>\n";

        // World properties section (alphabetically sorted)
        $sb .= "<p><a name=\"properties\" id=\"properties\"></a></p>\n<h1>World properties</h1>\n<ul>\n";
        $imagesFolderVal = !empty($this->imagesFolder)
            ? (string)$this->imagesFolder
            : (string)($this->imagesFolderPublic ?? $this->imagesFolderLocal ?? '');
        $sb .= $this->renderSnapshotProperties([
            'IMAGESFOLDER' => htmlspecialchars($imagesFolderVal, ENT_QUOTES, 'UTF-8'),
        ]);
        $sb .= "</ul>\n<p><a href=\"#top\">Summary</a></p>\n";

        // Panels section
        $sb .= "<p><a name=\"panels\" id=\"panels\"></a></p>\n<h1>{$panelCount} panels</h1>\n<ul>\n";
        foreach ($this->panels as $panel) {
            $sb .= $panel->htmlAdminSnapshot();
        }
        $sb .= "</ul>\n<p><a href=\"#top\">Summary</a></p>\n";

        $sb .= "</div>\n";
        return $sb;
    }

    /**
     * Parse and return the ordered list of player attribute names configured via
     * the WORLD CHARTS directive (e.g. "CHARTS Score,Uccisioni,Livello").
     *
     * @return array<int, string>
     */
    public function getChartAttributes(): array
    {
        $raw = trim($this->charts);
        if ($raw === '') {
            $prop = $this->getProperty('CHARTS') ?? $this->getProperty('charts') ?? '';
            $raw = is_scalar($prop) ? trim((string)$prop) : '';
        }
        if ($raw === '') {
            return [];
        }

        $result = [];
        $seen = [];
        foreach (explode(',', $raw) as $part) {
            $attr = trim($part);
            if ($attr === '') {
                continue;
            }
            $lower = strtolower($attr);
            if (!isset($seen[$lower])) {
                $seen[$lower] = true;
                $result[] = $attr;
            }
        }
        return $result;
    }

    /**
     * Return the configured GUI.MSGLISTSIZE (maximum messages kept in a player's #msgs inbox).
     * Defaults to 3 unless a positive integer is defined in the world.
     */
    public function getMsgListSize(): int
    {
        $val = $this->getProperty('msgListSize') ?? $this->getProperty('MSGLISTSIZE');
        if ($val !== null && is_numeric($val) && (int)$val > 0) {
            return (int)$val;
        }
        return 3;
    }
}
