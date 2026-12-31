<?php
declare(strict_types=1);

namespace Dimx;

/**
 * UIjson
 *
 * REST / JSON API presentation layer for bot and AI players.
 * Can serve as an autonomous API endpoint:
 *   - Parses commands and payload from incoming HTTP requests.
 *   - Executes actions on world objects via GameEngine.
 *   - Returns structured JSON room snapshots, inventories, occupants, exits, and action results.
 */
class UIjson extends UI
{
    public function __construct(?Player $player = null, ?GameEngine $engine = null)
    {
        $this->type = 'json';
        $this->player = $player;
        $this->engine = $engine;
    }

    /**
     * Render authentication required response.
     */
    public function renderLogin(?string $errorMessage = null, ?string $defaultUsername = null, ?string $selectedSkin = null): void
    {
        $this->sendJson([
            'success'    => false,
            'status'     => 'login_required',
            'session_id' => session_id() !== '' ? session_id() : null,
            'error'      => $errorMessage ?? "Player authentication required. Please supply 'username' (or 'player') and 'password'.",
            'message'    => $errorMessage ?? "Player authentication required. If the account does not exist, it will be created automatically.",
        ], 401);
    }

    /**
     * Render an error response in JSON.
     */
    public function renderError(string $message, int $statusCode = 400): void
    {
        $this->sendJson([
            'success' => false,
            'status'  => 'error',
            'error'   => $message,
        ], $statusCode);
    }

    /**
     * Render the connected players view as JSON (multiplayer.php?view=players&format=json).
     */
    public function renderPlayers(World $world, string $format = '', ?Skin $skin = null): void
    {
        $activePlayers = [];
        $seen = [];
        foreach ($world->players as $p) {
            if ($p instanceof Player) {
                $key = $p->id !== '' ? $p->id : $p->getName();
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $activePlayers[] = $p;
                }
            }
        }
        $count = count($activePlayers);

        $payload = [
            'success' => true,
            'count'   => $count,
        ];

        if (strcasecmp($format, 'extended') === 0) {
            $list = [];
            foreach ($activePlayers as $p) {
                $c = $p->container;
                $list[] = [
                    'name' => $p->getName(),
                    'room' => $c !== null ? $c->getName() : 'NOWHERE',
                ];
            }
            $payload['players'] = $list;
        }

        $this->sendJson($payload);
    }

    /**
     * Render the Hall of Fame view as JSON (multiplayer.php?view=hof&format=json).
     */
    public function renderHof(World $world, array $goals = [], string $format = '', ?Skin $skin = null): void
    {
        $payload = [
            'success'     => true,
            'view'        => 'hof',
            'world'       => [
                'id'      => $world->id,
                'name'    => $world->name,
                'version' => $world->version,
            ],
            'goals_count' => count($goals),
            'goals'       => $goals,
        ];

        $this->sendJson($payload);
    }

    /**
     * Render the player stats Charts view as JSON (multiplayer.php?view=charts&format=json).
     */
    public function renderCharts(World $world, array $charts = [], string $format = '', ?Skin $skin = null): void
    {
        $payload = [
            'success'    => true,
            'view'       => 'charts',
            'world'      => [
                'id'      => $world->id,
                'name'    => $world->name,
                'version' => $world->version,
            ],
            'attributes' => array_keys($charts),
            'charts'     => $charts,
        ];

        $this->sendJson($payload);
    }

    /**
     * Render the game state / command outcome as a structured JSON record.
     */
    public function render(array $context): void
    {
        /** @var World $world */
        $world  = $context['world'];
        /** @var Player $player */
        $player = $context['player'];
        /** @var Room|null $room */
        $room   = $context['room'] ?? $player->getRoom();
        $lockError = (bool)($context['lockError'] ?? false);
        $loggedOut = (bool)($context['logged_out'] ?? false);
        $isDead    = !empty($context['is_dead']) || !empty($player->isDead);

        $status = 'ok';
        if ($lockError) {
            $status = 'lock_busy';
        } elseif (!empty($context['reset'])) {
            $status = 'reset';
        } elseif ($isDead) {
            $status = 'dead';
        } elseif ($loggedOut) {
            $status = 'logged_out';
        }

        $panel = $player->getPanel() ?? $world->defaultPanel;

        $response = $this->buildResponsePayload(
            $context,
            $world,
            $player,
            $room,
            $panel,
            $status,
            $loggedOut,
            $lockError
        );

        $this->sendJson($response, $lockError ? 503 : 200);
    }

    /**
     * Build the full response array before JSON encoding.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    protected function buildResponsePayload(
        array $context,
        World $world,
        Player $player,
        ?Room $room,
        ?Panel $panel,
        string $status,
        bool $loggedOut,
        bool $lockError
    ): array {
        $activePanels = $player->getActivePanels();
        if (empty($activePanels) && $panel !== null) {
            $activePanels = [$panel];
        }
        $panelCommands = [];
        foreach ($activePanels as $ap) {
            foreach ($ap->getAvailableCommands() as $c) {
                if (!in_array($c, $panelCommands, true)) {
                    $panelCommands[] = $c;
                }
            }
        }

        $isDead = !empty($context['is_dead']) || !empty($player->isDead);

        $response = [
            'success'      => !$lockError,
            'status'       => $status,
            'session_id'   => session_id() !== '' ? session_id() : null,
            'is_new_login' => !empty($context['is_new_login']),
            'reset'        => !empty($context['reset']),
            'is_dead'      => $isDead,
            'logged_out' => $loggedOut,
            'lock_error' => $lockError,
            'world'      => [
                'id'          => $world->id,
                'name'        => $world->name,
                'mode'        => $world->mode,
                'tick_length' => $world->tickLength,
            ],
            'panel'      => [
                'id'       => $panel?->id ?? 'default',
                'commands' => $panelCommands,
            ],
            'player'     => $this->buildPlayerStatus($player),
            'room'       => ($loggedOut || $isDead) ? null : $this->buildRoomSnapshot($room, $player),
            'console'    => $context['messages'] ?? [],
            'msgs'       => $context['chat'] ?? ($world->chatQueue ?? []),
            'command'    => [
                'cmd'    => $context['cmd']    ?? null,
                'arg0'   => $context['arg0']   ?? $context['param'] ?? null,
                'arg1'   => $context['arg1']   ?? $context['target'] ?? null,
                'param'  => $context['arg0']   ?? $context['param']  ?? null,
                'target' => $context['arg1']   ?? $context['target'] ?? null,
            ],
        ];

        if ($lockError) {
            $response['error'] = 'World is temporarily locked by another transaction. Please retry.';
        }

        return $response;
    }

    /**
     * Build structured room snapshot with description, items, exits, and occupants.
     *
     * @return array<string, mixed>|null
     */
    public function buildRoomSnapshot(?Room $room, Player $player): ?array
    {
        if ($room === null) {
            return null;
        }

        $isInsideVehicle = ($player->container instanceof AdvObject && $player->container->isVehicle());
        $activeContainer = $isInsideVehicle ? $player->container : $room;

        // Room items (including accessible items inside open containers)
        $items = [];
        foreach ($activeContainer->getItems() as $item) {
            $items[] = $this->buildItemSnapshot($item, $player);
            if ($item->isOpen() && !$item->isVehicle()) {
                $this->collectVisibleContents($item, $player, $items);
            }
        }

        // Room occupants (other players and NPCs)
        $occupants = [];
        foreach ($activeContainer->getOccupants() as $occ) {
            if ($occ === $player) {
                continue;
            }
            $occupants[] = $this->buildOccupantSnapshot($occ, $player);
        }

        // Room exits / links - no room exits when inside vehicle
        $exits = [];
        if (!$isInsideVehicle) {
            foreach ($room->getLinks() as $link) {
                $exits[] = $this->buildExitSnapshot($link, $room, $player);
            }
        }

        $imgObj = $room->getImageForFacing($player->facing ?? 'N');
        $sceneImg = $imgObj ? $imgObj->src : null;

        return [
            'id'                => $activeContainer->id,
            'name'              => $activeContainer->name,
            'description'       => $activeContainer->evalDescription($player),
            'image'             => ($isInsideVehicle && !empty($activeContainer->innerImage?->src)) ? $activeContainer->innerImage->src : $sceneImg,
            'facing'            => $player->facing ?? 'N',
            'has_several_faces' => !$isInsideVehicle && $room->hasSeveralFaces(),
            'items'             => $items,
            'occupants'         => $occupants,
            'exits'             => $exits,
        ];
    }

    /**
     * Recursively collect items inside open containers.
     *
     * @param array<int, array<string, mixed>> $items
     */
    protected function collectVisibleContents(AdvObject $container, Player $player, array &$items): void
    {
        foreach ($container->getContents(true) as $contained) {
            if ($contained instanceof Item) {
                $items[] = $this->buildItemSnapshot($contained, $player);
                if ($contained->isOpen()) {
                    $this->collectVisibleContents($contained, $player, $items);
                }
            }
        }
    }

    /**
     * Build single item snapshot record.
     *
     * @return array<string, mixed>
     */
    protected function buildItemSnapshot(Item $item, Player $player): array
    {
        $data = [
            'id'          => $item->id,
            'name'        => $item->name,
            'description' => $item->evalDescription($player),
            'pickable'    => (bool)$item->pickable,
            'volume'      => $item->volume,
            'type'        => $item->type ?? '',
            'icon'        => ($item->icon !== null && $item->icon !== '') ? $item->getResolvedIcon() : null,
            'showmode'    => $item->showmode,
        ];
        if ($item->isOpenable()) {
            $data['open'] = $item->isOpen();
        }
        if ($item->container instanceof AdvObject && $item->container->isanItem()) {
            $data['container_id'] = $item->container->id;
        }
        return $data;
    }

    /**
     * Build occupant snapshot record.
     *
     * @return array<string, mixed>
     */
    protected function buildOccupantSnapshot(Character $occ, Player $player): array
    {
        return [
            'id'          => $occ->id,
            'name'        => $occ->name,
            'description' => $occ->evalDescription($player),
            'is_player'   => ($occ instanceof Player),
            'icon'        => ($occ->icon !== null && $occ->icon !== '') ? $occ->getResolvedIcon() : null,
            'showmode'    => $occ->showmode,
        ];
    }

    /**
     * Build exit snapshot record.
     *
     * @return array<string, mixed>
     */
    protected function buildExitSnapshot(Link $link, Room $room, Player $player): array
    {
        $direction = $link->getDirection($room->id);
        $targetRoom = $link->getTarget($room->id);

        return [
            'direction'        => $direction,
            'link_id'          => $link->id,
            'name'             => $link->getName($room->id),
            'target_room_id'   => $targetRoom?->id,
            'target_room_name' => $targetRoom?->name,
            'open'             => $link->isOpen(),
        ];
    }

    /**
     * Build player status representation.
     *
     * @return array<string, mixed>
     */
    public function buildPlayerStatus(Player $player): array
    {
        $inventory = [];
        foreach ($player->contents as $item) {
            if ($item instanceof Item) {
                $inventory[] = [
                    'id'          => $item->id,
                    'name'        => $item->name,
                    'description' => $item->evalDescription($player),
                    'volume'      => $item->volume,
                    'type'        => $item->type ?? '',
                ];
            }
        }

        return [
            'id'             => $player->id,
            'numeric_id'     => $player->numericId,
            'is_bot'         => (bool)$player->isBot,
            'name'           => $player->name,
            'facing'         => $player->facing ?? 'N',
            'score'          => $player->score,
            'health'         => $player->getProperty('Health') ?? 100,
            'capacity'       => $player->capacity,
            'volume'         => $player->volume,
            'carrying_count' => count($player->contents),
            'inventory'      => $inventory,
        ];
    }

    /**
     * Dispatch an incoming API request using the supplied GameEngine.
     *
     * @param GameEngine $engine
     * @param array{username?: string, password?: string, cmd?: string, param?: string, target?: string}|null $input
     */
    public function handleApiRequest(GameEngine $engine, ?array $input = null): void
    {
        $this->engine = $engine;
        $params = $input ?? self::parseInput();

        if (empty($params['username'])) {
            $this->renderLogin();
            return;
        }

        $password = $params['password'] ?? '';
        if ($password === '') {
            $this->renderLogin("Password is required for player '{$params['username']}'.");
            return;
        }

        $auth = $engine->pm->authenticateOrCreatePlayer($engine->worldId, $params['username'], $password, true);
        if (!$auth['success']) {
            $this->renderLogin($auth['error'] ?? 'Authentication failed.');
            return;
        }

        $result = $engine->processCommand(
            $params['username'],
            $params['cmd'] ?? 'look',
            $params['arg0'] ?? $params['param'] ?? '',
            $params['arg1'] ?? $params['target'] ?? '',
            $this,
            $auth['numeric_id'] ?? null,
            true
        );

        $this->player = $result['player'] ?? null;
        if ($this->player !== null) {
            $this->player->setUI($this);
        }

        $this->render($result);
    }

    /**
     * Emit CORS headers for cross-origin JSON / UIbot API clients
     * (web apps, PWAs, mobile WebViews, and AI-generated frontends).
     */
    public static function sendCorsHeaders(): void
    {
        if (!headers_sent()) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Accept, X-Session-ID, X-Requested-With');
            header('Access-Control-Max-Age: 86400');
        }
    }

    /**
     * Helper to send JSON response with appropriate headers and HTTP status code.
     */
    protected function sendJson(array $data, int $statusCode = 200): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            self::sendCorsHeaders();
            header('Content-Type: application/json; charset=utf-8');
        }
        $encoded = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($encoded === false) {
            echo json_encode([
                'success' => false,
                'status'  => 'error',
                'error'   => 'JSON serialization error: ' . json_last_error_msg(),
            ]);
        } else {
            echo $encoded;
        }
    }
}
