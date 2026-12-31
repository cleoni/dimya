<?php
/**
 * InteractiveClient.php - CLI Terminal Client for DimensioneY (UIbot)
 *
 * Mirrors the C64 client (tools/c64/prog2fast.bas) interaction scheme:
 *  - Directional shorthands (n, s, e, w, u, d) and view rotation (rotl, rotr, rev / reverse)
 *  - Indexed references for room characters (c1, c2, ...), room items (1, 2, ...),
 *    and inventory items (i1, i2, ...), including give 1 c2 / give i1 c2
 *  - Dynamic help showing all currently available panel commands
 *  - Room image download (image -> image.jpg / image.png in current folder)
 *  - Clean exit listing without exit IDs, inbox management (read), message history (/m),
 *    and raw backend debug logging (/debug on|off).
 */

declare(strict_types=1);

class InteractiveClient
{
    protected const ANSI_RESET       = "\033[0m";
    protected const ANSI_BOLD        = "\033[1;97m";
    protected const ANSI_ITALIC      = "\033[3;96m";
    protected const ANSI_BOLD_ITALIC = "\033[1;3;96m";
    protected const ANSI_DEATH       = "\033[1;91m";

    private string $endpoint;
    private string $cookieFile;
    protected string $username = '';
    protected string $password = '';
    protected bool $stdinEof = false;
    private array $extraCookies = [
        'humans_21909' => '1'
    ];
    private string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    // Request HTML-tolerant output from UIbot so .dxw HTML can be rendered as ANSI
    protected bool $htmlTolerant = true;

    // Global accumulated log of all messages and chat lines
    private array $messageHistory = [];
    private array $seenMessageHashes = [];

    // Inbox holding up to 5 messages (#msgs)
    protected array $inbox = [];
    protected array $dismissedMessageIds = [];

    // Latest commands permitted by the game server (current panel)
    protected array $availableEngineCommands = [];

    // Indexed entities for C64-style shorthand references (c#, #, i#)
    protected array $roomCharacters = [];
    protected array $roomItems = [];
    protected array $inventoryItems = [];
    protected bool $hasInventorySnapshot = false;

    // Indexed inline <form> panels extracted from #console (f1, f2, ...)
    protected array $consoleForms = [];

    // Latest player stats, current room ID, and room image URL
    protected array $playerStats = [];
    protected string $currentRoomId = '';
    protected string $currentRoomImage = '';

    // Debug flag to print raw backend responses
    private bool $debug = false;

    public function __construct(
        string $endpoint = 'https://www.dimensionex.net/shrine/play/multiplayer.php',
        bool $debug = false
    ) {
        $this->endpoint   = $endpoint;
        $this->debug      = $debug;
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dxclient_cookie_' . uniqid() . '.txt';
        if (function_exists('sapi_windows_vt100_support') && defined('STDOUT')) {
            @sapi_windows_vt100_support(STDOUT, true);
        }
    }

    public function __destruct()
    {
        if (file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function start(): void
    {
        echo "\n" . str_repeat('=', 65) . "\n";
        echo "       DIMENSIONEY INTERACTIVE BOT CLIENT (UIBOT CLI)\n";
        echo str_repeat('=', 65) . "\n\n";

        // Prompt for game server URL first (press Enter to use default)
        echo "Default Game Server: {$this->endpoint}\n";
        $serverInput = $this->prompt("Enter Game Server URL (press Enter for default): ");
        if ($serverInput !== '') {
            if (!preg_match('/^https?:\/\//i', $serverInput)) {
                $scheme = preg_match('/^(localhost|127\.0\.0\.1)(:|\/|$)/i', $serverInput) ? 'http://' : 'https://';
                $serverInput = $scheme . $serverInput;
            }
            $this->endpoint = $serverInput;
        }
        echo "\n";

        // Prompt for credentials
        $username = $this->prompt("Enter Bot Username: ");
        if ($username === '') {
            echo "Username cannot be empty.\n";
            return;
        }

        $loginResp = [];
        $password  = '';
        while (true) {
            $password = $this->prompt("Enter Bot Password: ");
            if ($password === '') {
                echo "Password cannot be empty. Aborting.\n";
                return;
            }

            echo "\nConnecting to {$this->endpoint}...\n";

            // Perform login
            $loginResp = $this->sendPayload([
                'cmd'      => 'login',
                'username' => $username,
                'password' => $password
            ]);

            if (!empty($loginResp['success'])) {
                $this->username = $username;
                $this->password = $password;
                break;
            }

            if ($this->stdinEof) {
                return;
            }

            $err = $loginResp['error'] ?? ($loginResp['status'] ?? 'Unknown authentication error');
            echo "[-] Login failed: {$err}\n";
            echo "Please re-enter password for '{$username}' (or press Enter to abort).\n\n";
        }

        echo "[+] Successfully logged in as '{$username}'!\n";
        echo "Tip: Type 'help' for available commands, 'read' for inbox, 'image' to save scene image, or '/debug on' for raw responses.\n";

        $this->recordAndRenderState($loginResp);
        if ($this->isPlayerDeadResponse($loginResp) && !$this->handleDeathAndRespawn($loginResp)) {
            return;
        }

        // Main game loop
        while (true) {
            $input = $this->prompt("\n> ");
            if ($this->stdinEof && $input === '') {
                echo "\nSession terminated. Goodbye!\n";
                break;
            }
            $input = trim($input);

            // Empty Enter refreshes room view (like C64 client)
            if ($input === '') {
                $state = $this->sendPayload([
                    'cmd'    => 'look',
                    'param'  => '',
                    'target' => ''
                ]);
                $this->recordAndRenderState($state);
                if (!$this->handlePostTurnLifecycle($state)) {
                    break;
                }
                continue;
            }

            // Handle client local commands
            $cmdLower = strtolower($input);
            if ($cmdLower === '/m') {
                $this->showMessages();
                continue;
            }

            if ($cmdLower === 'help' || $cmdLower === '/help') {
                $this->showHelp();
                continue;
            }

            if ($cmdLower === 'cmds' || $cmdLower === '/cmds') {
                $this->showAvailableCommands();
                continue;
            }

            if ($cmdLower === 'stats' || $cmdLower === '/stats') {
                $this->showStats();
                continue;
            }

            if (($cmdLower === 'i' || $cmdLower === 'inv') && $this->hasInventorySnapshot) {
                $this->showInventoryAndStats();
                continue;
            }

            if ($cmdLower === 'image') {
                $this->handleImageCommand();
                continue;
            }

            if ($cmdLower === 'read' || str_starts_with($cmdLower, 'read ') || $cmdLower === '/read' || str_starts_with($cmdLower, '/read ')) {
                if (!$this->handleReadCommand($input)) {
                    break;
                }
                continue;
            }

            if (str_starts_with($cmdLower, '/debug')) {
                if (preg_match('/^\/debug\s+on$/i', $input)) {
                    $this->debug = true;
                    echo "[*] Debug mode enabled (ON). Raw backend responses will be displayed.\n";
                } elseif (preg_match('/^\/debug\s+off$/i', $input)) {
                    $this->debug = false;
                    echo "[*] Debug mode disabled (OFF).\n";
                } elseif (trim($cmdLower) === '/debug') {
                    echo "[*] Debug mode is currently " . ($this->debug ? "ON" : "OFF") . ". Use '/debug on' or '/debug off'.\n";
                } else {
                    echo "Invalid syntax. Usage: /debug on | /debug off\n";
                }
                continue;
            }

            // Inline panel form shortcut: f1, f2, ... (or one-shot: f1 2 / f1 <value>)
            if (preg_match('/^f(\d+)(?:\s+(.*))?$/i', $input, $fm)) {
                $formPayload = $this->handleFormCommand((int)$fm[1], trim((string)($fm[2] ?? '')));
                if ($formPayload === null) {
                    continue;
                }
                $state = $this->sendPayload($formPayload);
                $this->recordAndRenderState($state);
                if (strtolower((string)($formPayload['cmd'] ?? '')) === 'logout' || !empty($state['logged_out'])) {
                    echo "\nSession terminated. Goodbye!\n";
                    break;
                }
                if (!$this->handlePostTurnLifecycle($state)) {
                    break;
                }
                continue;
            }

            // Parse command and parameters
            $parsed = $this->parseInput($input);

            if (strtolower($parsed['cmd']) === 'html') {
                $pLow = strtolower(trim($parsed['param']));
                if (in_array($pLow, ['1', 'true', 'on', 'yes', 'enable', 'enabled'], true)) {
                    $this->htmlTolerant = true;
                } elseif (in_array($pLow, ['0', 'false', 'off', 'no', 'disable', 'disabled'], true)) {
                    $this->htmlTolerant = false;
                } elseif ($pLow === 'toggle') {
                    $this->htmlTolerant = !$this->htmlTolerant;
                }
            }

            // Execute action (merging any extra key=value fields for SmallBasic input())
            $payload = [
                'cmd'    => $parsed['cmd'],
                'param'  => $parsed['param'],
                'target' => $parsed['target'],
            ];
            if (!empty($parsed['extra']) && is_array($parsed['extra'])) {
                foreach ($parsed['extra'] as $k => $v) {
                    if ($k !== '' && strtolower((string)$k) !== 'cmd') {
                        $payload[$k] = $v;
                    }
                }
            }
            $state = $this->sendPayload($payload);

            // Render updated state and store messages
            $this->recordAndRenderState($state);

            // Check if player died, session expired, or player logged out
            if (strtolower($parsed['cmd']) === 'logout' || !empty($state['logged_out'])) {
                echo "\nSession terminated. Goodbye!\n";
                break;
            }
            if (!$this->handlePostTurnLifecycle($state)) {
                break;
            }
        }
    }

    /**
     * Determine whether a backend payload indicates that the player has died
     * (supports explicit UIbot 'dead'/'is_dead' flags as well as legacy/limbo null-room responses).
     */
    public function isPlayerDeadResponse(array $data): bool
    {
        $status = strtolower(trim((string)($data['status'] ?? '')));
        if ($status === 'dead' || !empty($data['is_dead']) || !empty($data['dead'])) {
            return true;
        }

        if (
            array_key_exists('room', $data)
            && $data['room'] === null
            && empty($data['logged_out'])
            && empty($data['reset'])
            && empty($data['lock_error'])
            && !in_array($status, ['login_required', 'error', 'lock_busy', 'logged_out', 'reset'], true)
        ) {
            return true;
        }

        return false;
    }

    /**
     * Handle post-turn death, world reset, logout, or session expiration.
     *
     * @return bool True to continue gameplay loop, false to terminate client.
     */
    protected function handlePostTurnLifecycle(array $state): bool
    {
        if (!empty($state['logged_out'])) {
            echo "\nSession terminated. Goodbye!\n";
            return false;
        }

        if ($this->isPlayerDeadResponse($state)) {
            return $this->handleDeathAndRespawn($state);
        }

        $status = strtolower(trim((string)($state['status'] ?? '')));
        if ($status === 'login_required' && $this->username !== '' && $this->password !== '') {
            return $this->handleSessionReconnect();
        }

        return true;
    }

    /**
     * Wait for the user to press Enter after dying, then reconnect and respawn.
     */
    protected function handleDeathAndRespawn(array $deathState): bool
    {
        while (true) {
            $choice = $this->prompt("\nPress Enter to reconnect and respawn (or type 'quit' to exit): ");
            if ($this->stdinEof && $choice === '') {
                echo "\nSession terminated. Goodbye!\n";
                return false;
            }

            $choiceLower = strtolower(trim($choice));
            if (in_array($choiceLower, ['quit', 'logout', 'exit', 'q'], true)) {
                echo "\nSession terminated. Goodbye!\n";
                return false;
            }

            if ($choice !== '') {
                echo "Press Enter to reconnect and respawn, or type 'quit' to exit.\n";
                continue;
            }

            if ($this->reconnectAndRespawn($deathState)) {
                return true;
            }
        }
    }

    /**
     * Wait for the user to press Enter after an idle session timeout, then reconnect.
     */
    protected function handleSessionReconnect(): bool
    {
        while (true) {
            $choice = $this->prompt("\nSession expired. Press Enter to reconnect (or type 'quit' to exit): ");
            if ($this->stdinEof && $choice === '') {
                echo "\nSession terminated. Goodbye!\n";
                return false;
            }

            $choiceLower = strtolower(trim($choice));
            if (in_array($choiceLower, ['quit', 'logout', 'exit', 'q'], true)) {
                echo "\nSession terminated. Goodbye!\n";
                return false;
            }

            if ($choice !== '') {
                echo "Press Enter to reconnect, or type 'quit' to exit.\n";
                continue;
            }

            if ($this->reconnectAndRespawn(['status' => 'login_required'])) {
                return true;
            }
        }
    }

    /**
     * Re-authenticate with stored credentials on a fresh session cookie to respawn in the world.
     */
    protected function reconnectAndRespawn(array $lastState = []): bool
    {
        if ($this->username === '' || $this->password === '') {
            echo "[-] Stored credentials unavailable; cannot reconnect automatically.\n";
            return false;
        }

        // If player was moved to limbo (stayZombie, e.g. SmallBasic Kill) where session is still open,
        // send logout first so the limbo player instance is removed before re-logging in.
        $lastStatus = strtolower(trim((string)($lastState['status'] ?? '')));
        if (
            empty($lastState['is_dead'])
            && empty($lastState['dead'])
            && !in_array($lastStatus, ['dead', 'login_required', 'logged_out', 'reset'], true)
        ) {
            $this->sendPayload([
                'cmd'    => 'logout',
                'param'  => '',
                'target' => ''
            ]);
        }

        // Rotate cookie jar for a clean session
        if (file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dxclient_cookie_' . uniqid() . '.txt';

        // Reset transient room & inbox state for the respawned life
        $this->inbox               = [];
        $this->dismissedMessageIds = [];
        $this->currentRoomId       = '';
        $this->currentRoomImage    = '';
        $this->roomCharacters      = [];
        $this->roomItems           = [];
        $this->inventoryItems      = [];
        $this->playerStats         = [];

        echo "\nReconnecting to {$this->endpoint}...\n";
        $loginResp = $this->sendPayload([
            'cmd'      => 'login',
            'username' => $this->username,
            'password' => $this->password
        ]);

        if (empty($loginResp['success'])) {
            $err = $loginResp['error'] ?? ($loginResp['status'] ?? 'Connection failed');
            echo "[-] Reconnect failed: {$err}\n";
            return false;
        }

        echo "[+] Reconnected and respawned as '{$this->username}'!\n";
        $this->recordAndRenderState($loginResp);

        if ($this->isPlayerDeadResponse($loginResp)) {
            return false;
        }

        return true;
    }

    /**
     * Resolve C64-style shorthand references to actual engine object IDs:
     *  - c1, c2, ... -> room character IDs
     *  - i1, i2, ... -> inventory item IDs
     *  - 1, 2, ...   -> room item IDs
     */
    protected function resolveRef(string $token): string
    {
        if (preg_match('/^c(\d+)$/i', $token, $m)) {
            $n = (int)$m[1];
            if ($n >= 1 && $n <= count($this->roomCharacters)) {
                return (string)$this->roomCharacters[$n - 1]['id'];
            }
            return $token;
        }

        if (preg_match('/^i(\d+)$/i', $token, $m)) {
            $n = (int)$m[1];
            if ($n >= 1 && $n <= count($this->inventoryItems)) {
                return (string)$this->inventoryItems[$n - 1]['id'];
            }
            return $token;
        }

        if (preg_match('/^(\d+)$/', $token, $m)) {
            $n = (int)$m[1];
            if ($n >= 1 && $n <= count($this->roomItems)) {
                return (string)$this->roomItems[$n - 1]['id'];
            }
            return $token;
        }

        return $token;
    }

    protected function parseInput(string $input): array
    {
        $trimmed = trim($input);
        $firstParts = preg_split('/\s+/', $trimmed, 2);
        $cmd = $firstParts[0] ?? '';
        $argTail = trim((string)($firstParts[1] ?? ''));
        $cmdLower = strtolower($cmd);

        // Speech: "say [c#] <message>" (never split key=value inside spoken text)
        if ($cmdLower === 'say') {
            if ($argTail !== '' && preg_match('/^c(\d+)\s+(.+)$/i', $argTail, $m)) {
                $n = (int)$m[1];
                if ($n >= 1 && $n <= count($this->roomCharacters)) {
                    return [
                        'cmd'    => 'say',
                        'param'  => $m[2],
                        'target' => (string)$this->roomCharacters[$n - 1]['id'],
                        'extra'  => [],
                    ];
                }
            }
            return [
                'cmd'    => 'say',
                'param'  => $argTail,
                'target' => '',
                'extra'  => [],
            ];
        }

        // Tokenize arguments while supporting key=value / key="quoted value" pairs for SmallBasic input()
        $positional = [];
        $extra      = [];
        if ($argTail !== '') {
            preg_match_all('/[a-zA-Z_][a-zA-Z0-9_.-]*=(?:"[^"]*"|\'[^\']*\'|\S+)|"[^"]*"|\'[^\']*\'|\S+/', $argTail, $tokMatches);
            foreach ($tokMatches[0] ?? [] as $tok) {
                if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_.-]*)=(.*)$/', $tok, $kv)) {
                    $k = $kv[1];
                    $v = $kv[2];
                    if (
                        (str_starts_with($v, '"') && str_ends_with($v, '"') && strlen($v) >= 2)
                        || (str_starts_with($v, "'") && str_ends_with($v, "'") && strlen($v) >= 2)
                    ) {
                        $v = substr($v, 1, -1);
                    }
                    $extra[$k] = $v;
                } else {
                    $positional[] = $tok;
                }
            }
        }

        $param  = $positional[0] ?? '';
        $target = count($positional) > 1 ? implode(' ', array_slice($positional, 1)) : '';
        $paramLower = strtolower($param);

        // Direction shorthands (only N, S, E, W, U, D; no diagonals)
        $directions = [
            'n'     => 'n',
            's'     => 's',
            'e'     => 'e',
            'w'     => 'w',
            'u'     => 'u',
            'd'     => 'd',
            'north' => 'n',
            'south' => 's',
            'east'  => 'e',
            'west'  => 'w',
            'up'    => 'u',
            'down'  => 'd',
        ];

        // Standalone directional shorthands expand to "go <dir>"
        if ($param === '' && $target === '' && empty($extra) && isset($directions[$cmdLower])) {
            return [
                'cmd'    => 'go',
                'param'  => $directions[$cmdLower],
                'target' => '',
                'extra'  => [],
            ];
        }

        // View rotation commands: rotl, rotr, rev / reverse
        if ($cmdLower === 'rotl' || $cmdLower === 'rotr' || $cmdLower === 'rev' || $cmdLower === 'reverse') {
            return [
                'cmd'    => ($cmdLower === 'reverse') ? 'rev' : $cmdLower,
                'param'  => '',
                'target' => '',
                'extra'  => $extra,
            ];
        }

        // C64 command shorthands
        if ($cmdLower === 'l') {
            $cmd      = 'look';
            $cmdLower = 'look';
        } elseif ($cmdLower === 'i') {
            $cmd      = 'inv';
            $cmdLower = 'inv';
        } elseif ($cmdLower === 'quit') {
            $cmd      = 'logout';
            $cmdLower = 'logout';
        } elseif ($cmdLower === '/html') {
            $cmd      = 'html';
            $cmdLower = 'html';
        }

        // Normalize direction parameters when using explicit "go" (e.g. "go north" -> "go n")
        if ($cmdLower === 'go') {
            if (isset($directions[$paramLower])) {
                $param = $directions[$paramLower];
            }
            return [
                'cmd'    => 'go',
                'param'  => $param,
                'target' => $target,
                'extra'  => $extra,
            ];
        }

        // Support optional "to" in "give <item> to <char>" (e.g. "give 1 to c2" or "give i1 to c2")
        if ($cmdLower === 'give' && $target !== '' && preg_match('/^to\s+(.+)$/i', $target, $m)) {
            $target = trim($m[1]);
        }

        // Resolve C64-style index tokens (#, c#, i#) for object-targeting commands
        if ($cmdLower !== 'html') {
            if ($param !== '') {
                $param = $this->resolveRef($param);
            }
            if ($target !== '') {
                $target = $this->resolveRef($target);
            }
        }

        return [
            'cmd'    => $cmd,
            'param'  => $param,
            'target' => $target,
            'extra'  => $extra,
        ];
    }

    protected function recordAndRenderState(array $data): void
    {
        // Update permitted command list (current panel) if returned by engine
        if (isset($data['commands']) && is_array($data['commands'])) {
            $this->availableEngineCommands = array_values($data['commands']);
        } elseif (isset($data['panel']['commands']) && is_array($data['panel']['commands'])) {
            $this->availableEngineCommands = array_values($data['panel']['commands']);
        }

        // Update player stats if returned
        if (isset($data['stats']) && is_array($data['stats'])) {
            $this->playerStats = $data['stats'];
        }

        // Update indexed inventory list (i1, i2, ...) if returned by UIbot or UIjson
        $invSource = null;
        if (isset($data['inventory']) && is_array($data['inventory'])) {
            $invSource = $data['inventory'];
        } elseif (isset($data['player']['inventory']) && is_array($data['player']['inventory'])) {
            $invSource = $data['player']['inventory'];
        }
        if ($invSource !== null) {
            $this->hasInventorySnapshot = true;
            $this->inventoryItems = [];
            foreach ($invSource as $invItem) {
                if (!is_array($invItem)) {
                    continue;
                }
                $entry = [
                    'id'   => (string)($invItem['id'] ?? ($invItem['name'] ?? '')),
                    'name' => (string)($invItem['name'] ?? ($invItem['id'] ?? 'Unknown')),
                ];
                if (array_key_exists('open', $invItem)) {
                    $entry['open'] = (bool)$invItem['open'];
                }
                $this->inventoryItems[] = $entry;
            }
        }

        // 1. Process incoming messages into inbox (holds up to 5 messages)
        if (!empty($data['msgs']) && is_array($data['msgs'])) {
            foreach ($data['msgs'] as $chatMsg) {
                if (!is_array($chatMsg)) {
                    continue;
                }
                $sender = (string)($chatMsg['sender'] ?? 'Chat');
                $text   = (string)($chatMsg['text'] ?? ($chatMsg['message'] ?? ''));
                $time   = (string)($chatMsg['time'] ?? date('H:i:s'));
                $msgId  = (string)($chatMsg['id'] ?? md5($sender . ':' . $text . ':' . $time));

                if (isset($this->dismissedMessageIds[$msgId])) {
                    continue;
                }

                $exists = false;
                foreach ($this->inbox as $m) {
                    if ((string)($m['id'] ?? '') === $msgId) {
                        $exists = true;
                        break;
                    }
                }

                if (!$exists) {
                    $entry = [
                        'id'        => $msgId,
                        'sender'    => $sender,
                        'recipient' => (string)($chatMsg['recipient'] ?? ''),
                        'text'      => $text,
                        'time'      => $time,
                    ];
                    $this->inbox[] = $entry;

                    $line = "<{$sender}> {$text}";
                    $hash = md5("chat:" . $line);
                    if (!isset($this->seenMessageHashes[$hash])) {
                        $this->seenMessageHashes[$hash] = true;
                        $this->messageHistory[] = [
                            'time'   => $time,
                            'type'   => 'CHAT',
                            'sender' => $sender,
                            'text'   => $text
                        ];
                    }
                }
            }

            // Keep only the most recent 5 messages in inbox
            while (count($this->inbox) > 5) {
                array_shift($this->inbox);
            }
        }

        // 2. Record console output to messageHistory for /m
        if (!empty($data['console']) && is_array($data['console'])) {
            foreach ($data['console'] as $cMsg) {
                $text = (string)$cMsg;
                $this->messageHistory[] = [
                    'time' => date('H:i:s'),
                    'type' => 'SERVER',
                    'text' => $text
                ];
            }
        }

        $room = $data['room'] ?? null;
        if (!is_array($room)) {
            $this->currentRoomId    = '';
            $this->currentRoomImage = '';
            $this->roomCharacters   = [];
            $this->roomItems        = [];

            $linesToPrint = [];
            if (!empty($data['console']) && is_array($data['console'])) {
                foreach ($data['console'] as $cMsg) {
                    $rendered = $this->renderHtmlToAnsi((string)$cMsg);
                    if ($rendered !== '') {
                        $linesToPrint[] = "[!] " . $this->ansiWordwrap($rendered, 61, "\n    ");
                    }
                }
            }
            if ($this->isPlayerDeadResponse($data)) {
                $linesToPrint[] = self::ANSI_DEATH . "*** You have died. ***" . self::ANSI_RESET;
            } elseif (!empty($data['error'])) {
                $errRendered = $this->renderHtmlToAnsi((string)$data['error']);
                if ($errRendered !== '') {
                    $linesToPrint[] = "[-] " . $this->ansiWordwrap($errRendered, 61, "\n    ");
                }
            } elseif (empty($data)) {
                $linesToPrint[] = "[-] Empty or invalid response from server.";
            }

            if (!empty($linesToPrint)) {
                echo "\n" . str_repeat('-', 65) . "\n";
                foreach ($linesToPrint as $l) {
                    echo $l . "\n";
                }
                echo str_repeat('-', 65) . "\n";
            }
            return;
        }

        echo "\n" . str_repeat('-', 65) . "\n";

        // Store current room image URL for the "image" command
        $this->currentRoomImage = is_string($room['image'] ?? null) ? trim($room['image']) : '';

        // Rebuild indexed room characters (c1, c2, ...) and room items (1, 2, ...)
        $this->roomCharacters = [];
        if (!empty($room['occupants']) && is_array($room['occupants'])) {
            foreach ($room['occupants'] as $occ) {
                if (!is_array($occ)) {
                    continue;
                }
                $this->roomCharacters[] = [
                    'id'   => (string)($occ['id'] ?? ($occ['name'] ?? '')),
                    'name' => (string)($occ['name'] ?? ($occ['id'] ?? 'Unknown')),
                ];
            }
        }

        $this->roomItems = [];
        if (!empty($room['items']) && is_array($room['items'])) {
            foreach ($room['items'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $entry = [
                    'id'   => (string)($item['id'] ?? ($item['name'] ?? '')),
                    'name' => (string)($item['name'] ?? ($item['id'] ?? 'Unknown')),
                ];
                if (array_key_exists('open', $item)) {
                    $entry['open'] = (bool)$item['open'];
                }
                $this->roomItems[] = $entry;
            }
        }

        $prevRoomId = $this->currentRoomId;
        $newRoomId  = (string)($room['id'] ?? '');
        $this->currentRoomId = $newRoomId;

        // Determine if this turn is an object/character inspection ("look <target>") in the same room
        $execCmd   = strtolower(trim((string)($data['command']['cmd'] ?? '')));
        $execParam = trim((string)($data['command']['param'] ?? ($data['command']['arg0'] ?? '')));
        $isObjectLookInSameRoom = (
            ($execCmd === 'look' || $execCmd === 'click')
            && $execParam !== ''
            && strcasecmp($execParam, $newRoomId) !== 0
            && ($prevRoomId === '' || $newRoomId === $prevRoomId)
        );

        // 1. First, Room Name & Facing
        $roomName = (string)($room['name'] ?? 'Unknown Area');
        $facing   = (string)($room['facing'] ?? ($data['facing'] ?? ''));
        $tagStr   = ($facing !== '') ? " [{$facing}]" : '';
        $panoStr  = !empty($room['has_several_faces']) ? ' (360)' : '';
        echo "=== {$roomName}{$tagStr}{$panoStr} ===\n";

        // 2. Second, Room description (omitted when looking at a specific character/object)
        if (!$isObjectLookInSameRoom && !empty($room['description'])) {
            $descRendered = $this->renderHtmlToAnsi((string)$room['description']);
            if ($descRendered !== '') {
                echo $this->ansiWordwrap($descRendered, 65) . "\n";
            }
        }

        // 3. Third, the #console (extracting any inline one-shot PANEL <form> blocks as f1, f2, ...)
        if (!empty($data['console']) && is_array($data['console'])) {
            $this->consoleForms = [];
            $consoleRendered = [];
            foreach ($data['console'] as $cMsg) {
                $rendered = $this->renderConsoleHtml((string)$cMsg);
                if ($rendered !== '') {
                    $consoleRendered[] = $rendered;
                }
            }
            if (!empty($consoleRendered)) {
                echo "\n";
                foreach ($consoleRendered as $line) {
                    echo "[!] " . $this->ansiWordwrap($line, 61, "\n    ") . "\n";
                }
            }
        }

        // 4. Fourth, number of messages. If zero don't print anything (no 0 messages)
        $inboxCount = count($this->inbox);
        if ($inboxCount > 0) {
            $msgLabel = ($inboxCount === 1) ? 'message' : 'messages';
            echo "\nInbox: {$inboxCount} {$msgLabel}\n";
        }

        // 5. Fifth, Exits (no exit IDs shown)
        if (!empty($room['exits']) && is_array($room['exits'])) {
            echo "\nExits:\n";
            foreach ($room['exits'] as $exit) {
                if (!is_array($exit)) {
                    continue;
                }
                $dir  = (string)($exit['direction'] ?? '?');
                $name = (string)($exit['name'] ?? '');
                $open = (isset($exit['open']) && !$exit['open']) ? ' (closed)' : '';
                echo "  [{$dir}] -> {$name}{$open}\n";
            }
        }

        // 6. Sixth, Characters (indexed c1, c2, ...)
        if (!empty($this->roomCharacters)) {
            echo "\nCharacters here:\n";
            foreach ($this->roomCharacters as $idx => $occ) {
                $num = $idx + 1;
                echo "  c{$num}. {$occ['name']}\n";
            }
        }

        // 7. Seventh, Items (indexed 1, 2, 3, ...)
        if (!empty($this->roomItems)) {
            echo "\nItems here:\n";
            foreach ($this->roomItems as $idx => $item) {
                $num    = $idx + 1;
                $status = isset($item['open']) ? ($item['open'] ? ' (open)' : ' (closed)') : '';
                echo "  {$num}. {$item['name']}{$status}\n";
            }
        }

        echo str_repeat('-', 65) . "\n";
    }

    protected function showInventoryAndStats(): void
    {
        if (empty($this->inventoryItems)) {
            echo "\nInventory empty.\n";
        } else {
            echo "\nInventory:\n";
            foreach ($this->inventoryItems as $idx => $item) {
                $num    = $idx + 1;
                $status = isset($item['open']) ? ($item['open'] ? ' (open)' : ' (closed)') : '';
                echo "  i{$num}. {$item['name']}{$status}\n";
            }
        }

        $this->showStats();
    }

    protected function showStats(): void
    {
        if (empty($this->playerStats)) {
            echo "No attributes.\n";
            return;
        }
        echo "\nAttributes:\n";
        foreach ($this->playerStats as $key => $val) {
            $valStr = is_scalar($val) ? (string)$val : json_encode($val);
            echo "  {$key}: {$valStr}\n";
        }
    }

    protected function showAvailableCommands(): void
    {
        echo "\nAvailable commands (current panel):\n";
        if (!empty($this->availableEngineCommands)) {
            $cmdChunks = array_chunk($this->availableEngineCommands, 6);
            foreach ($cmdChunks as $chunk) {
                echo "  " . implode(', ', $chunk) . "\n";
            }
        } else {
            echo "  (none reported yet)\n";
        }
    }

    protected function resolveImageUrl(string $rawUrl): string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $url)) {
            return $url;
        }

        $parts  = parse_url($this->endpoint);
        $scheme = $parts['scheme'] ?? 'https';
        $host   = $parts['host'] ?? '';
        $port   = isset($parts['port']) ? ':' . $parts['port'] : '';

        if (str_starts_with($url, '//')) {
            return $scheme . ':' . $url;
        }

        if ($host === '') {
            return $url;
        }

        if (str_starts_with($url, '/')) {
            return "{$scheme}://{$host}{$port}{$url}";
        }

        $path = $parts['path'] ?? '/';
        $dir  = rtrim(dirname($path), '/\\');
        return "{$scheme}://{$host}{$port}{$dir}/{$url}";
    }

    protected function detectImageExtension(string $contentType, string $body, string $url): string
    {
        $mime = strtolower(trim(explode(';', $contentType)[0]));
        if ($mime === 'image/png') {
            return 'png';
        }
        if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
            return 'jpg';
        }
        if ($mime === 'image/gif') {
            return 'gif';
        }
        if ($mime === 'image/webp') {
            return 'webp';
        }

        // Magic-byte fallback
        if (str_starts_with($body, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (str_starts_with($body, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($body, 'GIF87a') || str_starts_with($body, 'GIF89a')) {
            return 'gif';
        }
        if (strlen($body) >= 12 && substr($body, 0, 4) === 'RIFF' && substr($body, 8, 4) === 'WEBP') {
            return 'webp';
        }

        // URL path extension fallback
        $urlPath = (string)(parse_url($url, PHP_URL_PATH) ?? '');
        $urlExt  = strtolower(pathinfo($urlPath, PATHINFO_EXTENSION));
        if ($urlExt === 'png') {
            return 'png';
        }
        if ($urlExt === 'jpeg' || $urlExt === 'jpg') {
            return 'jpg';
        }
        if ($urlExt === 'gif') {
            return 'gif';
        }
        if ($urlExt === 'webp') {
            return 'webp';
        }

        return 'jpg';
    }

    protected function downloadBinary(string $url): array
    {
        $ch = curl_init($url);

        $cookieHeader = '';
        foreach ($this->extraCookies as $name => $val) {
            $cookieHeader .= "{$name}={$val}; ";
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_COOKIE         => rtrim($cookieHeader, '; '),
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_USERAGENT      => $this->userAgent,
        ]);

        $body        = curl_exec($ch);
        $httpCode    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $curlErr     = curl_error($ch);
        curl_close($ch);

        return [
            'http_code'    => $httpCode,
            'content_type' => $contentType,
            'body'         => is_string($body) ? $body : '',
            'error'        => $curlErr,
        ];
    }

    protected function handleImageCommand(): void
    {
        if ($this->currentRoomImage === '') {
            echo "No image for this room.\n";
            return;
        }

        $url = $this->resolveImageUrl($this->currentRoomImage);
        echo "Downloading room image from {$url}...\n";

        $resp = $this->downloadBinary($url);
        if ($resp['http_code'] !== 200 || $resp['body'] === '') {
            $err = $resp['error'] !== '' ? $resp['error'] : "HTTP {$resp['http_code']}";
            echo "[-] Image download failed ({$err}).\n";
            return;
        }

        $ext      = $this->detectImageExtension($resp['content_type'], $resp['body'], $url);
        $filename = "image.{$ext}";
        $destPath = getcwd() . DIRECTORY_SEPARATOR . $filename;

        $written = @file_put_contents($destPath, $resp['body']);
        if ($written === false) {
            echo "[-] Failed to save image to {$destPath}.\n";
            return;
        }

        echo "[+] Saved room image to {$filename} ({$written} bytes).\n";
    }

    private function handleReadCommand(string $input): bool
    {
        $parts = preg_split('/\s+/', trim($input));
        $targetIndex = null;
        if (isset($parts[1]) && is_numeric($parts[1])) {
            $targetIndex = (int)$parts[1];
        }

        if ($targetIndex !== null) {
            return $this->executeReadMessage($targetIndex);
        }

        // Pass onto inbox mode
        return $this->enterInboxMode();
    }

    private function enterInboxMode(): bool
    {
        $count = count($this->inbox);
        if ($count === 0) {
            echo "\nYour inbox is empty (no messages).\n";
            return true;
        }

        echo "\n" . str_repeat('=', 65) . "\n";
        echo "                       INBOX (" . $count . " " . ($count === 1 ? 'message' : 'messages') . ")\n";
        echo str_repeat('=', 65) . "\n";
        foreach ($this->inbox as $idx => $msg) {
            $num     = $idx + 1;
            $sender  = $this->renderHtmlToAnsi((string)($msg['sender'] ?? 'Unknown'));
            $time    = $msg['time'] ?? '';
            $text    = (string)($msg['text'] ?? '');
            $preview = $this->formatAnsiPreview($text, 42);
            echo "  [{$num}] <{$sender}> ({$time}): {$preview}\n";
        }
        echo str_repeat('-', 65) . "\n";
        echo "Enter message number (1-{$count}) to read and dismiss, or press Enter to return:\n";

        $choice = $this->prompt("inbox> ");
        $choice = trim($choice);

        if ($choice === '' || in_array(strtolower($choice), ['q', 'exit', 'cancel', 'back'], true)) {
            echo "Exited inbox mode.\n";
            return true;
        }

        if (preg_match('/^(?:read\s+)?(\d+)$/i', $choice, $m)) {
            $num = (int)$m[1];
            return $this->executeReadMessage($num);
        }

        echo "Invalid selection. Exited inbox mode.\n";
        return true;
    }

    private function executeReadMessage(int $num): bool
    {
        $count = count($this->inbox);
        if ($count === 0) {
            echo "\nYour inbox is empty.\n";
            return true;
        }

        if ($num < 1 || $num > $count) {
            echo "\nInvalid message number [{$num}]. Inbox has {$count} " . ($count === 1 ? 'message' : 'messages') . " (1-{$count}).\n";
            return true;
        }

        $msgIndex = $num - 1;
        $msg      = $this->inbox[$msgIndex];
        $msgId    = (string)($msg['id'] ?? '');

        // 1. Printout message
        $senderRendered = $this->renderHtmlToAnsi((string)($msg['sender'] ?? 'Unknown'));
        echo "\n" . str_repeat('=', 65) . "\n";
        echo "MESSAGE [{$num}] FROM <{$senderRendered}> ({$msg['time']})\n";
        if (!empty($msg['recipient'])) {
            echo "To: " . $this->renderHtmlToAnsi((string)$msg['recipient']) . "\n";
        }
        echo str_repeat('-', 65) . "\n";
        $bodyRendered = $this->renderHtmlToAnsi((string)($msg['text'] ?? ''));
        echo $this->ansiWordwrap($bodyRendered, 65) . "\n";
        echo str_repeat('=', 65) . "\n";
        echo "[Message dismissed]\n";

        // 2. Dismiss message locally
        if ($msgId !== '') {
            $this->dismissedMessageIds[$msgId] = true;
        }
        array_splice($this->inbox, $msgIndex, 1);
        $this->inbox = array_values($this->inbox);

        // 3. Dismiss on game server using popmsg command
        $this->sendPayload([
            'cmd'    => 'popmsg',
            'param'  => ($msgId !== '' ? $msgId : (string)$num),
            'target' => ''
        ]);

        // 4. Return to normal mode as if had performed a plain look command
        $state = $this->sendPayload([
            'cmd'    => 'look',
            'param'  => '',
            'target' => ''
        ]);
        $this->recordAndRenderState($state);
        return $this->handlePostTurnLifecycle($state);
    }

    private function showMessages(): void
    {
        echo "\n" . str_repeat('=', 65) . "\n";
        echo "               ALL RECEIVED MESSAGES HISTORY (/m)\n";
        echo str_repeat('=', 65) . "\n";

        if (empty($this->messageHistory)) {
            echo "No messages recorded yet.\n";
        } else {
            foreach ($this->messageHistory as $idx => $entry) {
                $num  = str_pad((string)($idx + 1), 3, ' ', STR_PAD_LEFT);
                $text = str_replace("\n", ' ', $this->renderHtmlToAnsi((string)($entry['text'] ?? '')));
                if ($entry['type'] === 'CHAT') {
                    $sender = $this->renderHtmlToAnsi((string)($entry['sender'] ?? 'Chat'));
                    echo "[{$num} | {$entry['time']}] <{$sender}> {$text}\n";
                } else {
                    echo "[{$num} | {$entry['time']}] [SERVER] {$text}\n";
                }
            }
        }

        echo str_repeat('=', 65) . "\n";
    }

    protected function showHelp(): void
    {
        echo "\n" . str_repeat('=', 65) . "\n";
        echo "                    DIMENSIONEY COMMANDS HELP\n";
        echo str_repeat('=', 65) . "\n";

        echo "Directions : n, s, e, w, u, d (or go <dir>)\n";
        echo "Rotate View: rotl, rotr, rev (or reverse)\n";
        echo "Look/Info  : l, look [<#|c#|i#>], i/inv, stats, cmds\n";
        echo "Items      : pick <#>, drop <i#>, open <#>, close <#>\n";
        echo "Interaction: use <#|i#>, use2 <#|i#> <#|c#|i#>, give <#|i#> <c#>\n";
        echo "Speech     : say [c#] <message>\n";
        echo "Inbox/Read : read, read <1-5>, /m (history)\n";
        echo "Panel Forms: f<#> [opt|#], or <cmd> key=value (for input())\n";
        echo "Other      : search, save, image (saves image.jpg/.png)\n";
        echo "Client/UI  : /debug on|off, html on|off, help, logout (or quit)\n";

        echo "\nAvailable Commands (Current Panel):\n";
        if (!empty($this->availableEngineCommands)) {
            $cmdChunks = array_chunk($this->availableEngineCommands, 6);
            foreach ($cmdChunks as $chunk) {
                echo "  " . implode(', ', $chunk) . "\n";
            }
        } else {
            echo "  (none reported yet)\n";
        }

        echo "\nIndexing:\n";
        echo "  1, 2, 3...   Room items      (e.g., pick 1, give 1 c2)\n";
        echo "  c1, c2, ...  Room characters (e.g., look c1, say c2 hello)\n";
        echo "  i1, i2, ...  Inventory items (e.g., drop i1, give i1 c2)\n";
        echo "  f1, f2, ...  Inline panel forms (e.g., f1, f1 2, choose selector_spell=id)\n";
        echo str_repeat('=', 65) . "\n";
    }

    /**
     * Render a #console HTML fragment, converting inline one-shot PANEL <form> blocks
     * into readable indexed entries ([f1], [f2], ...) and storing their metadata in $this->consoleForms.
     */
    public function renderConsoleHtml(string $html): string
    {
        if (stripos($html, '<form') === false) {
            return $this->renderHtmlToAnsi($html);
        }

        // Format <legend> headings nicely before form extraction
        $work = (string)preg_replace('/<legend\b[^>]*>(.*?)<\/legend>/is', "<br><b>$1</b><br>", $html);

        $placeholders = [];
        $work = (string)preg_replace_callback('/<form\b[^>]*>.*?<\/form>/is', function (array $m) use (&$placeholders): string {
            $parsedForm = $this->parseFormHtml($m[0]);
            if ($parsedForm === null) {
                return $m[0];
            }
            $this->consoleForms[] = $parsedForm;
            $idx = count($this->consoleForms);
            $token = "___DIMX_FORM_{$idx}___";
            $placeholders[$token] = $this->formatFormForTerminal($idx, $parsedForm);
            return "\n{$token}\n";
        }, $work);

        $rendered = $this->renderHtmlToAnsi($work);
        if (!empty($placeholders)) {
            $rendered = strtr($rendered, $placeholders);
            $rendered = (string)preg_replace("/\n{3,}/", "\n\n", $rendered);
        }
        return trim($rendered, " \t\r\n");
    }

    /**
     * Parse an inline HTML <form> (such as PanelHtml("pchoose_spell")) into structured form metadata.
     *
     * @return array{id: string, cmd: string, button_label: string, label: string, hidden: array<string, string>, selects: array<int, array{name: string, options: array<int, array{value: string, label: string, selected: bool}>}>, inputs: array<int, array{name: string, type: string, value: string, placeholder: string}>}|null
     */
    protected function parseFormHtml(string $formHtml): ?array
    {
        if (!class_exists(\DOMDocument::class)) {
            return null;
        }

        $prevErr = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = @$dom->loadHTML('<?xml encoding="UTF-8"><div>' . $formHtml . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErr);

        if (!$loaded) {
            return null;
        }

        $forms = $dom->getElementsByTagName('form');
        if ($forms->length === 0) {
            return null;
        }
        /** @var \DOMElement $formEl */
        $formEl = $forms->item(0);
        $formId = trim($formEl->getAttribute('id'));

        $cmd         = '';
        $buttonLabel = '';
        $hidden      = [];
        $selects     = [];
        $inputs      = [];

        // Extract <input> controls
        foreach ($formEl->getElementsByTagName('input') as $inp) {
            $type = strtolower(trim($inp->getAttribute('type') ?: 'text'));
            $name = trim($inp->getAttribute('name'));
            $val  = $inp->getAttribute('value');
            if ($type === 'hidden') {
                if (strtolower($name) === 'cmd' && trim($val) !== '' && $cmd === '') {
                    $cmd = trim($val);
                } elseif ($name !== '' && !in_array(strtolower($name), ['view', 'cmd', 'arg0', 'arg1'], true)) {
                    $hidden[$name] = $val;
                } elseif (in_array(strtolower($name), ['arg0', 'arg1'], true) && trim($val) !== '') {
                    $hidden[$name] = $val;
                }
            } elseif ($type === 'submit' || $type === 'button') {
                $dCmd = trim($inp->getAttribute('data-cmd'));
                if ($dCmd !== '' && $cmd === '') {
                    $cmd = $dCmd;
                }
                if ($buttonLabel === '' && trim($val) !== '') {
                    $buttonLabel = trim($val);
                }
            } else {
                if ($name !== '') {
                    $inputs[] = [
                        'name'        => $name,
                        'type'        => $type,
                        'value'       => $val,
                        'placeholder' => trim($inp->getAttribute('placeholder')),
                    ];
                }
            }
        }

        // Extract <button> controls
        foreach ($formEl->getElementsByTagName('button') as $btn) {
            $dCmd = trim($btn->getAttribute('data-cmd'));
            if ($dCmd === '') {
                $onclick = $btn->getAttribute('onclick');
                if (preg_match("/sendCmd\(\s*['\"]([^'\"]+)['\"]/", $onclick, $om)) {
                    $dCmd = trim($om[1]);
                }
            }
            if ($dCmd === '') {
                $bId = trim($btn->getAttribute('id'));
                if (str_starts_with($bId, 'btn_') && strlen($bId) > 4) {
                    $dCmd = substr($bId, 4);
                }
            }
            if ($dCmd !== '' && $cmd === '') {
                $cmd = $dCmd;
            }
            $txt = trim(preg_replace('/\s+/', ' ', (string)$btn->textContent));
            if ($txt !== '' && $buttonLabel === '') {
                $buttonLabel = $txt;
            }
        }

        // Fallback: <a data-cmd="..."> image buttons
        if ($cmd === '') {
            foreach ($formEl->getElementsByTagName('a') as $aEl) {
                $dCmd = trim($aEl->getAttribute('data-cmd'));
                if ($dCmd !== '') {
                    $cmd = $dCmd;
                    if ($buttonLabel === '') {
                        $buttonLabel = trim($aEl->getAttribute('title') ?: $aEl->textContent);
                    }
                    break;
                }
            }
        }

        // Extract <select> dropdowns & their <option> entries
        foreach ($formEl->getElementsByTagName('select') as $sel) {
            $sName = trim($sel->getAttribute('name') ?: $sel->getAttribute('id'));
            if ($sName === '') {
                continue;
            }
            $opts = [];
            foreach ($sel->getElementsByTagName('option') as $opt) {
                $oVal   = $opt->hasAttribute('value') ? $opt->getAttribute('value') : trim((string)$opt->textContent);
                $oLabel = trim(preg_replace('/\s+/', ' ', (string)$opt->textContent));
                $opts[] = [
                    'value'    => $oVal,
                    'label'    => $oLabel !== '' ? $oLabel : $oVal,
                    'selected' => $opt->hasAttribute('selected'),
                ];
            }
            $selects[] = [
                'name'    => $sName,
                'options' => $opts,
            ];
        }

        // Extract visible label text outside <select> and <button>
        $labelClone = $formEl->cloneNode(true);
        if ($labelClone instanceof \DOMElement) {
            foreach (['select', 'button', 'script', 'style'] as $tagToRemove) {
                $nodes = [];
                foreach ($labelClone->getElementsByTagName($tagToRemove) as $n) {
                    $nodes[] = $n;
                }
                foreach ($nodes as $n) {
                    $n->parentNode?->removeChild($n);
                }
            }
            $labelText = trim((string)preg_replace('/\s+/', ' ', (string)$labelClone->textContent));
        } else {
            $labelText = '';
        }

        if ($cmd === '' && empty($selects) && empty($inputs)) {
            return null;
        }

        return [
            'id'           => $formId,
            'cmd'          => $cmd,
            'button_label' => $buttonLabel,
            'label'        => $labelText,
            'hidden'       => $hidden,
            'selects'      => $selects,
            'inputs'       => $inputs,
        ];
    }

    /**
     * Format a parsed form into a clean, compact ANSI block for terminal display.
     */
    protected function formatFormForTerminal(int $idx, array $form): string
    {
        $tag    = self::ANSI_BOLD . "[f{$idx}]" . self::ANSI_RESET;
        $title  = $form['label'] !== '' ? $form['label'] : ($form['button_label'] !== '' ? $form['button_label'] : $form['cmd']);
        $cmdStr = $form['cmd'] !== '' ? $form['cmd'] : 'submit';

        $lines = [];

        // Simple single-button form (no selects or text inputs)
        if (empty($form['selects']) && empty($form['inputs'])) {
            $hint = $form['cmd'] !== '' ? " -> f{$idx} (or: {$form['cmd']})" : " -> f{$idx}";
            return "{$tag} {$title}{$hint}";
        }

        $lines[] = "{$tag} {$title}";

        foreach ($form['selects'] as $sel) {
            $sName = $sel['name'];
            $opts  = $sel['options'];
            if (empty($opts)) {
                $lines[] = "  ({$sName}: no options)";
                continue;
            }
            $lines[] = "  Options ({$sName}):";
            foreach ($opts as $i => $opt) {
                $num = $i + 1;
                $mark = !empty($opt['selected']) ? ' *' : '';
                $valPart = ($opt['value'] !== '' && $opt['value'] !== $opt['label']) ? " [{$opt['value']}]" : '';
                $lines[] = "    {$num}) {$opt['label']}{$valPart}{$mark}";
            }
        }

        foreach ($form['inputs'] as $inp) {
            $valHint = ($inp['type'] !== 'password' && $inp['value'] !== '') ? " (current: {$inp['value']})" : '';
            $lines[] = "  Field: {$inp['name']}{$valHint}";
        }

        // Compact usage hint
        if (count($form['selects']) === 1 && empty($form['inputs'])) {
            $sName = $form['selects'][0]['name'];
            $lines[] = "  -> f{$idx} <#> or: {$cmdStr} {$sName}=<val>";
        } elseif (!empty($form['inputs'])) {
            $fieldHints = array_map(fn($i) => $i['name'] . '=<val>', $form['inputs']);
            $lines[] = "  -> f{$idx} or: {$cmdStr} " . implode(' ', $fieldHints);
        } else {
            $lines[] = "  -> f{$idx}";
        }

        return implode("\n", $lines);
    }

    /**
     * Handle user/bot form command (`f1`, `f1 2`, `f1 <value>`), returning the JSON payload to send
     * or null if cancelled / invalid.
     */
    protected function handleFormCommand(int $formIndex, string $inlineArg = ''): ?array
    {
        if ($formIndex < 1 || $formIndex > count($this->consoleForms)) {
            echo "[-] Form f{$formIndex} is not available. (Available forms: " . count($this->consoleForms) . ")\n";
            return null;
        }

        $form = $this->consoleForms[$formIndex - 1];
        if (empty($form['cmd'])) {
            echo "[-] Form f{$formIndex} has no executable command.\n";
            return null;
        }

        $payload = [
            'cmd'    => $form['cmd'],
            'param'  => '',
            'target' => '',
        ];
        foreach ($form['hidden'] as $hk => $hv) {
            $payload[$hk] = $hv;
        }

        // Case 1: Single dropdown form with one-shot argument (e.g. "f1 2" or "f1 fireball")
        if (count($form['selects']) === 1 && empty($form['inputs']) && $inlineArg !== '') {
            $sel = $form['selects'][0];
            $chosen = $this->resolveFormOption($sel['options'], $inlineArg);
            if ($chosen === null) {
                echo "[-] Invalid option '{$inlineArg}' for {$sel['name']}.\n";
                return null;
            }
            $payload[$sel['name']] = $chosen;
            return $payload;
        }

        // Case 2: Interactive prompts for dropdowns and text inputs
        foreach ($form['selects'] as $sel) {
            $opts = $sel['options'];
            if (empty($opts)) {
                echo "[-] No options available for {$sel['name']}.\n";
                return null;
            }
            echo "\n{$sel['name']}:\n";
            foreach ($opts as $i => $opt) {
                $num  = $i + 1;
                $mark = !empty($opt['selected']) ? ' *' : '';
                $valPart = ($opt['value'] !== '' && $opt['value'] !== $opt['label']) ? " [{$opt['value']}]" : '';
                echo "  {$num}) {$opt['label']}{$valPart}{$mark}\n";
            }
            $ans = $this->prompt("Select option [1-" . count($opts) . "] (Enter to cancel): ");
            if ($ans === '') {
                echo "Cancelled.\n";
                return null;
            }
            $chosen = $this->resolveFormOption($opts, $ans);
            if ($chosen === null) {
                echo "[-] Invalid option '{$ans}'.\n";
                return null;
            }
            $payload[$sel['name']] = $chosen;
        }

        foreach ($form['inputs'] as $inp) {
            $defHint = ($inp['type'] !== 'password' && $inp['value'] !== '') ? " [{$inp['value']}]" : '';
            $ans = $this->prompt("Enter {$inp['name']}{$defHint}: ");
            if ($this->stdinEof) {
                return null;
            }
            $payload[$inp['name']] = ($ans !== '') ? $ans : $inp['value'];
        }

        return $payload;
    }

    /**
     * Resolve a user/bot option selector (1-based index, exact value, or label match) to its option value.
     */
    protected function resolveFormOption(array $options, string $choice): ?string
    {
        $choice = trim($choice);
        if ($choice === '') {
            return null;
        }
        if (ctype_digit($choice)) {
            $n = (int)$choice;
            if ($n >= 1 && $n <= count($options)) {
                return (string)$options[$n - 1]['value'];
            }
        }
        foreach ($options as $opt) {
            if (strcasecmp((string)$opt['value'], $choice) === 0) {
                return (string)$opt['value'];
            }
        }
        foreach ($options as $opt) {
            if (strcasecmp((string)$opt['label'], $choice) === 0) {
                return (string)$opt['value'];
            }
        }
        return null;
    }

    /**
     * Render server/script HTML into terminal ANSI styling while keeping
     * player-escaped HTML entities (&lt;b&gt;...&lt;/b&gt;) visible as literal text:
     *  a) <br>, <br/>, </p>, </div> -> \n
     *  b) genuine <b> / <strong> -> ANSI bold bright highlight
     *  c) genuine <i> / <em> -> ANSI italic cyan accent
     *  d) strip remaining unsupported genuine HTML tags
     *  e) decode HTML entities LAST so escaped player tags print literally
     *  f) guarantee trailing ANSI reset if any tag was left unclosed
     */
    public function renderHtmlToAnsi(string $html, string $baseStyle = '', bool $trim = true): string
    {
        if ($html === '') {
            return '';
        }

        $str = str_replace(["\r\n", "\r"], "\n", $html);

        // (a) Convert <br>, <br/>, </p>, </div> to \n
        $str = (string)preg_replace('/<(?:br\b[^>]*\/?|\/p\s*|\/div\s*)>/i', "\n", $str);

        // (b) & (c) Render genuine <b>/<strong> and <i>/<em> to ANSI escape sequences
        $boldDepth   = 0;
        $italicDepth = 0;

        $str = (string)preg_replace_callback(
            '/<(\/?)(b|strong|i|em)(?:\s[^>]*)?>/i',
            static function (array $m) use (&$boldDepth, &$italicDepth, $baseStyle): string {
                $isClosing = ($m[1] === '/');
                $tag       = strtolower($m[2]);

                if ($tag === 'b' || $tag === 'strong') {
                    $boldDepth = $isClosing ? max(0, $boldDepth - 1) : ($boldDepth + 1);
                } else {
                    $italicDepth = $isClosing ? max(0, $italicDepth - 1) : ($italicDepth + 1);
                }

                if ($boldDepth > 0 && $italicDepth > 0) {
                    return ($isClosing ? (self::ANSI_RESET . $baseStyle) : '') . self::ANSI_BOLD_ITALIC;
                }
                if ($boldDepth > 0) {
                    return ($isClosing ? (self::ANSI_RESET . $baseStyle) : '') . self::ANSI_BOLD;
                }
                if ($italicDepth > 0) {
                    return ($isClosing ? (self::ANSI_RESET . $baseStyle) : '') . self::ANSI_ITALIC;
                }

                return self::ANSI_RESET . $baseStyle;
            },
            $str
        );

        // (d) Strip any other unsupported genuine HTML tags
        $str = strip_tags($str);

        // (e) Decode HTML entities ONLY AFTER tag processing so &lt;b&gt;...&lt;/b&gt; stays literal <b>...</b>
        $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($trim) {
            $str = trim($str, " \t\r\n");
        }

        if ($this->visibleLength($str) === 0) {
            return '';
        }

        if ($baseStyle !== '') {
            $str = $baseStyle . $str;
        }

        // (f) Always reset ANSI attributes at the end if an HTML tag was left unclosed (or baseStyle active)
        if (($boldDepth > 0 || $italicDepth > 0 || $baseStyle !== '') && !str_ends_with($str, self::ANSI_RESET)) {
            $str .= self::ANSI_RESET;
        }

        return $str;
    }

    public function stripAnsi(string $text): string
    {
        return (string)preg_replace('/\033\[[0-9;]*m/', '', $text);
    }

    public function visibleLength(string $text): int
    {
        $plain = $this->stripAnsi($text);
        return function_exists('mb_strlen') ? mb_strlen($plain, 'UTF-8') : strlen($plain);
    }

    /**
     * Word-wrap text while ignoring zero-width ANSI escape codes when measuring line width.
     */
    public function ansiWordwrap(string $text, int $width = 65, string $break = "\n"): string
    {
        if ($text === '' || $width < 1) {
            return $text;
        }

        $lines  = explode("\n", $text);
        $output = [];

        foreach ($lines as $line) {
            if ($this->visibleLength($line) <= $width) {
                $output[] = $line;
                continue;
            }

            $tokens      = preg_split('/( +)/', $line, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$line];
            $wrapped     = [];
            $currentLine = '';
            $currentLen  = 0;
            $pendingSp   = '';
            $startIdx    = 0;

            // Preserve intentional leading spaces at column 0 of the original line
            if (count($tokens) >= 2 && $tokens[0] === '' && str_starts_with($tokens[1], ' ')) {
                $currentLine = $tokens[1];
                $currentLen  = strlen($tokens[1]);
                $startIdx    = 2;
            }

            $count = count($tokens);
            for ($i = $startIdx; $i < $count; $i++) {
                $tok = $tokens[$i];
                if ($tok === '') {
                    continue;
                }

                if ($tok[0] === ' ' && trim($tok, ' ') === '') {
                    $pendingSp .= $tok;
                    continue;
                }

                $wordLen = $this->visibleLength($tok);

                if ($currentLen === 0) {
                    $currentLine .= $tok;
                    $currentLen   = $wordLen;
                    $pendingSp    = '';
                    continue;
                }

                $spLen = strlen($pendingSp);
                if ($wordLen === 0) {
                    if ($currentLen + $spLen <= $width) {
                        $currentLine .= $pendingSp . $tok;
                        $currentLen  += $spLen;
                    } else {
                        $wrapped[]   = $currentLine;
                        $currentLine = $tok;
                        $currentLen  = 0;
                    }
                    $pendingSp = '';
                    continue;
                }

                if ($currentLen + $spLen + $wordLen <= $width) {
                    $currentLine .= $pendingSp . $tok;
                    $currentLen  += $spLen + $wordLen;
                } else {
                    $wrapped[]   = $currentLine;
                    $currentLine = $tok;
                    $currentLen  = $wordLen;
                }
                $pendingSp = '';
            }

            if ($currentLine !== '' || empty($wrapped)) {
                $wrapped[] = $currentLine;
            }

            $output[] = implode($break, $wrapped);
        }

        $result = implode($break, $output);
        if (str_contains($result, "\033[") && !str_ends_with($result, self::ANSI_RESET)) {
            // If the last ANSI sequence wasn't a reset (e.g. unclosed tag passed directly), append reset
            $lastEscPos = strrpos($result, "\033[");
            if ($lastEscPos !== false && substr($result, $lastEscPos, 4) !== self::ANSI_RESET) {
                $result .= self::ANSI_RESET;
            }
        }

        return $result;
    }

    /**
     * Render HTML to single-line ANSI preview truncated to $maxVisible visible columns.
     */
    protected function formatAnsiPreview(string $html, int $maxVisible = 42): string
    {
        $rendered   = $this->renderHtmlToAnsi($html);
        $singleLine = (string)preg_replace('/\s+/', ' ', $rendered);

        if ($this->visibleLength($singleLine) <= $maxVisible) {
            return $singleLine;
        }

        $limit = max(1, $maxVisible - 3);
        preg_match_all('/\033\[[0-9;]*m|./us', $singleLine, $matches);

        $out      = '';
        $visCount = 0;
        $hasAnsi  = false;
        foreach ($matches[0] as $piece) {
            if (str_starts_with($piece, "\033[")) {
                $out    .= $piece;
                $hasAnsi = true;
                continue;
            }
            if ($visCount >= $limit) {
                break;
            }
            $out .= $piece;
            $visCount++;
        }

        return $out . ($hasAnsi ? self::ANSI_RESET : '') . '...';
    }

    protected function sendPayload(array $payload): array
    {
        if (!array_key_exists('html_tolerant', $payload) && strtolower((string)($payload['cmd'] ?? '')) !== 'html') {
            $payload['html_tolerant'] = $this->htmlTolerant;
        }

        $resp = $this->httpPostJson($payload);

        if (($resp['http_code'] ?? 200) === 503 || ($resp['data']['status'] ?? '') === 'lock_busy') {
            usleep(200000);
            $resp = $this->httpPostJson($payload);
        }

        return $resp['data'] ?? [];
    }

    protected function httpPostJson(array $data): array
    {
        $ch = curl_init($this->endpoint);
        $json = json_encode($data);

        $cookieHeader = '';
        foreach ($this->extraCookies as $name => $val) {
            $cookieHeader .= "{$name}={$val}; ";
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_COOKIE         => rtrim($cookieHeader, '; '),
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Sec-Ch-Ua: "Chromium";v="124", "Google Chrome";v="124", "Not-A.Brand";v="99"',
                'Sec-Ch-Ua-Mobile: ?0',
                'Sec-Ch-Ua-Platform: "Windows"'
            ]
        ]);

        $rawResponse = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if (is_string($rawResponse) && preg_match('/document\.cookie\s*=\s*["\']([^=]+)=([^;\'"]+)["\']/', $rawResponse, $m)) {
            $this->extraCookies[$m[1]] = $m[2];
            return $this->httpPostJson($data);
        }

        if ($this->debug) {
            echo "\n" . str_repeat('-', 25) . " [BACKEND RAW RESPONSE (HTTP {$httpCode})] " . str_repeat('-', 25) . "\n";
            if ($curlErr !== '') {
                echo "[CURL ERROR: {$curlErr}]\n";
            }
            echo ($rawResponse !== false && $rawResponse !== '') ? (string)$rawResponse : '<empty response>';
            echo "\n" . str_repeat('-', 78) . "\n";
        }

        $decoded = is_string($rawResponse) ? json_decode($rawResponse, true) : null;

        return [
            'http_code' => $httpCode,
            'data'      => is_array($decoded) ? $decoded : []
        ];
    }

    protected function prompt(string $message): string
    {
        echo $message;
        $line = fgets(STDIN);
        if ($line === false) {
            $this->stdinEof = true;
            return '';
        }
        $this->stdinEof = false;
        return trim($line);
    }
}

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    $endpoint = 'https://www.dimensionex.net/shrine/play/multiplayer.php';
    $debug = false;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--debug') {
            $debug = true;
        } elseif (!str_starts_with($arg, '--')) {
            $endpoint = $arg;
        }
    }
    $client = new InteractiveClient(endpoint: $endpoint, debug: $debug);
    $client->start();
}
