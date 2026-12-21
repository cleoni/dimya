<?php
declare(strict_types=1);

namespace Dimx;

/**
 * UIc64
 *
 * Commodore 64 binary presentation layer implementing the CBMCOMM v1 protocol
 * (see docs/CBMCOMM.md).
 *
 * Emits a single position-independent binary packet prefixed with the 2-byte
 * Commodore PRG load address ($8F00 -> 0x00, 0x8F) for recurrent gameplay turns,
 * keeping full fair-play parity with UIbot.
 */
class UIc64 extends UIbot
{
    /** 2-byte Commodore PRG load header targeting $8F00 (little-endian: $00, $8F) */
    public const PRG_LOAD_HEADER = "\x00\x8F";

    /** 4-byte CBMCOMM magic signature at BA+0..3 (Room / Status packet) */
    public const MAGIC = 'CBM1';

    /** 4-byte CBMCOMM magic signature at BA+0..3 (Inbox / Messages packet, §10) */
    public const MAGIC_MSGS = 'CBM2';

    /** CBMCOMM protocol version at BA+4 */
    public const VERSION = 1;

    /** Fixed header and section directory byte length for CBM1 (BA+0..31) */
    public const HEADER_SIZE = 32;

    /** Fixed header byte length for CBM2 messages packet (BA+0..15, §10.3) */
    public const MSGS_HEADER_SIZE = 16;

    /** Maximum messages packed per CBM2 packet (§10.2) */
    public const MAX_MSGS = 10;

    /** Payload size bounds (measured from BA, excluding 2-byte PRG load header) */
    public const MIN_MAX_PAYLOAD     = 512;
    public const DEFAULT_MAX_PAYLOAD = 4096;
    public const HARD_MAX_PAYLOAD    = 4096;

    /** Response status codes (BA+5) */
    public const STATUS_OK             = 0;
    public const STATUS_ERROR          = 1;
    public const STATUS_LOGIN_REQUIRED = 2;
    public const STATUS_LOCK_BUSY      = 3;
    public const STATUS_LOGGED_OUT     = 4;
    public const STATUS_DEAD           = 5;

    /** Header bitmask flags (BA+6) */
    public const FLAG_HAS_SEVERAL_FACES = 0x01;
    public const FLAG_IN_VEHICLE        = 0x02;
    public const FLAG_WORLD_RESET       = 0x04;
    public const FLAG_TRUNCATED         = 0x08;
    public const FLAG_ENC_ASCII         = 0x10;

    /** Section 3 exit flags */
    public const EXIT_FLAG_OPEN = 0x01;

    /** Section 5 & 7 item flags */
    public const ITEM_FLAG_OPENABLE         = 0x01;
    public const ITEM_FLAG_OPEN             = 0x02;
    public const ITEM_FLAG_INSIDE_CONTAINER = 0x04;

    /** Commodore PETSCII foreground color control bytes */
    public const PETSCII_WHT  = "\x05"; // White
    public const PETSCII_RED  = "\x1C"; // Red
    public const PETSCII_GRN  = "\x1E"; // Green
    public const PETSCII_BLU  = "\x1F"; // Blue
    public const PETSCII_BLK  = "\x90"; // Black
    public const PETSCII_LRED = "\x96"; // Light Red (C64)
    public const PETSCII_LGRN = "\x99"; // Light Green (C64)
    public const PETSCII_LGRY = "\x9B"; // Light Grey (C64)
    public const PETSCII_PUR  = "\x9C"; // Purple
    public const PETSCII_YEL  = "\x9E"; // Yellow
    public const PETSCII_CYN  = "\x9F"; // Cyan

    /** Complete set of 16 Commodore PETSCII color control bytes (disjoint from printable PETSCII) */
    public const PETSCII_COLOR_BYTES = "\x05\x1C\x1E\x1F\x81\x90\x95\x96\x97\x98\x99\x9A\x9B\x9C\x9E\x9F";

    /** Prose section identifiers for platform/section-aware PETSCII color mapping */
    public const SECTION_PLAIN   = '';
    public const SECTION_DESC    = 'desc';
    public const SECTION_CONSOLE = 'console';
    public const SECTION_MSGS    = 'msgs';
    public const SECTION_ERROR   = 'error';

    /** Internal 7-bit style sentinels used between HTML tag parsing and PETSCII encoding */
    private const SENTINEL_NORM   = "\x01";
    private const SENTINEL_BOLD   = "\x02";
    private const SENTINEL_ITALIC = "\x03";

    /** UTF-8 -> 7-bit printable ASCII transliteration map (§6 Step 2) */
    private const UTF8_TRANSLIT = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'æ' => 'ae',
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Æ' => 'AE',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'œ' => 'oe',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O', 'Œ' => 'OE',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'ý' => 'y', 'ÿ' => 'y', 'Ý' => 'Y', 'Ÿ' => 'Y',
        'ç' => 'c', 'Ç' => 'C', 'ñ' => 'n', 'Ñ' => 'N', 'ß' => 'ss',
        "\u{2019}" => "'", "\u{2018}" => "'",
        "\u{201C}" => '"', "\u{201D}" => '"', '«' => '"', '»' => '"',
        "\u{2013}" => '-', "\u{2014}" => '-',
        "\u{2026}" => '...',
        "\u{00A0}" => ' ',
    ];

    protected ?bool $forceAscii = null;
    protected ?int $forceMaxPayload = null;

    public function __construct(?Player $player = null, ?GameEngine $engine = null)
    {
        parent::__construct($player, $engine);
        $this->type = 'c64';
        $this->htmlTolerant = false;
    }

    /**
     * UIc64 strictly strips HTML before PETSCII/ASCII packing.
     */
    public function isHtmlTolerant(): bool
    {
        return false;
    }

    /**
     * Prevent enabling HTML output or mutating session html_tolerant state on UIc64.
     */
    public function setHtmlTolerant(bool $htmlTolerant, bool $explicit = true): void
    {
        $this->htmlTolerant = false;
    }

    /**
     * UIbot HTML-tolerance commands are not intercepted by the binary C64 channel.
     */
    public function interceptCall(
        array $input,
        ?GameEngine $engine = null,
        ?string $playerName = null,
        ?int $numericId = null,
        ?string $sessionEngineId = null
    ): bool {
        return false;
    }

    /**
     * Explicitly override output string encoding ('petscii' or 'ascii'), or null to use request params.
     */
    public function setEncoding(?string $enc): void
    {
        if ($enc === null) {
            $this->forceAscii = null;
            return;
        }
        $this->forceAscii = (strtolower(trim($enc)) === 'ascii');
    }

    /**
     * Explicitly override max payload size (clamped to 512..4096), or null to use request params.
     */
    public function setMaxPayload(?int $maxBytes): void
    {
        if ($maxBytes === null) {
            $this->forceMaxPayload = null;
            return;
        }
        $this->forceMaxPayload = max(static::MIN_MAX_PAYLOAD, min(static::HARD_MAX_PAYLOAD, $maxBytes));
    }

    /**
     * Whether strings in the current response should be plain ASCII instead of C64 PETSCII.
     */
    public function isAsciiEncoding(): bool
    {
        if ($this->forceAscii !== null) {
            return $this->forceAscii;
        }
        $enc = strtolower(trim((string)($_GET['enc'] ?? $_POST['enc'] ?? 'petscii')));
        return $enc === 'ascii';
    }

    /**
     * Effective maximum payload size from BA (clamped to 512..4096).
     */
    public function getMaxPayload(): int
    {
        if ($this->forceMaxPayload !== null) {
            return $this->forceMaxPayload;
        }
        $rawMax = $_GET['max'] ?? $_POST['max'] ?? null;
        if ($rawMax !== null && $rawMax !== '' && is_numeric($rawMax)) {
            return max(static::MIN_MAX_PAYLOAD, min(static::HARD_MAX_PAYLOAD, (int)$rawMax));
        }
        return static::DEFAULT_MAX_PAYLOAD;
    }

    /**
     * Render the active player/world turn outcome as a CBMCOMM binary stream (HTTP 200 OK).
     */
    public function render(array $context): void
    {
        $this->sendBinary($this->buildPacket($context));
    }

    /**
     * Render authentication required as a CBMCOMM binary packet with status=2 (LOGIN_REQUIRED), HTTP 200 OK.
     */
    public function renderLogin(?string $errorMessage = null, ?string $defaultUsername = null, ?string $selectedSkin = null): void
    {
        $msg = $errorMessage ?? "Player authentication required. Please supply 'username' and 'password'.";
        $this->sendBinary($this->buildMinimalPacket(self::STATUS_LOGIN_REQUIRED, $msg));
    }

    /**
     * Render an error as a CBMCOMM binary packet with status=1 (ERROR) or status=3 (LOCK_BUSY), HTTP 200 OK.
     */
    public function renderError(string $message, int $statusCode = 400): void
    {
        $status = ($statusCode === 503) ? self::STATUS_LOCK_BUSY : self::STATUS_ERROR;
        $this->sendBinary($this->buildMinimalPacket($status, $message));
    }

    /**
     * Render online players summary inside a valid CBMCOMM packet (off_console only).
     */
    public function renderPlayers(World $world, string $format = '', ?Skin $skin = null): void
    {
        $names = [];
        $seen = [];
        foreach ($world->players as $p) {
            if ($p instanceof Player) {
                $key = $p->id !== '' ? $p->id : $p->getName();
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $names[] = $p->getName();
                }
            }
        }
        $summary = 'Players online (' . count($names) . ')' . (!empty($names) ? ': ' . implode(', ', $names) : '.');
        $this->sendBinary($this->buildMinimalPacket(self::STATUS_OK, $summary));
    }

    /**
     * Render Hall of Fame summary inside a valid CBMCOMM packet (off_console only).
     */
    public function renderHof(World $world, array $goals = [], string $format = '', ?Skin $skin = null): void
    {
        $lines = [$world->name . ' - Hall of Fame (' . count($goals) . ')'];
        foreach (array_slice($goals, 0, 20) as $g) {
            if (is_array($g)) {
                $who = (string)($g['player_name'] ?? $g['player'] ?? '?');
                $title = (string)($g['goal_text'] ?? $g['goal'] ?? $g['title'] ?? '');
                $lines[] = $title !== '' ? "{$who}: {$title}" : $who;
            }
        }
        $this->sendBinary($this->buildMinimalPacket(self::STATUS_OK, implode("\n", $lines)));
    }

    /**
     * Render player stats Charts summary inside a valid CBMCOMM packet (off_console only).
     */
    public function renderCharts(World $world, array $charts = [], string $format = '', ?Skin $skin = null): void
    {
        $lines = [$world->name . ' - Charts'];
        foreach ($charts as $attr => $rows) {
            $lines[] = '-- ' . $attr . ' --';
            foreach (array_slice($rows, 0, 10) as $r) {
                $lines[] = (string)($r['name'] ?? '?') . ': ' . (string)($r['value'] ?? '');
            }
        }
        $this->sendBinary($this->buildMinimalPacket(self::STATUS_OK, implode("\n", $lines)));
    }

    /**
     * Build a minimal CBMCOMM wire packet containing only the 32-byte header and Section 2 (off_console).
     */
    public function buildMinimalPacket(int $status, string $consoleMessage = '', int $extraFlags = 0): string
    {
        $useAscii   = $this->isAsciiEncoding();
        $maxPayload = $this->getMaxPayload();
        $flags      = ($extraFlags & 0x07) | ($useAscii ? self::FLAG_ENC_ASCII : 0);

        $section = ($status === self::STATUS_ERROR) ? self::SECTION_ERROR : self::SECTION_CONSOLE;
        $normalColor = $useAscii ? '' : $this->getSectionPalette($section)['normal'];

        $consoleBytes = $this->encodeString($consoleMessage, true, $useAscii, $section);
        $maxConsoleLen = max(0, $maxPayload - self::HEADER_SIZE - 2);
        if (strlen($consoleBytes) > $maxConsoleLen) {
            $flags |= self::FLAG_TRUNCATED;
            $consoleBytes = self::truncateConsoleBytes($consoleBytes, $maxConsoleLen, $normalColor);
        }

        $secConsole = self::packL16($consoleBytes);
        $offConsole = self::HEADER_SIZE;
        $payloadLen = self::HEADER_SIZE + strlen($secConsole);

        $header = self::packHeader(
            $status,
            $flags,
            0x00,
            0,
            $payloadLen,
            0,
            $offConsole,
            0,
            0,
            0,
            0,
            0,
            0
        );

        return static::PRG_LOAD_HEADER . $header . $secConsole;
    }

    /**
     * Build a full CBMCOMM wire packet (2-byte PRG load header + payload up to maxPayload bytes).
     *
     * @param array<string, mixed> $context
     */
    public function buildPacket(array $context): string
    {
        $useAscii   = $this->isAsciiEncoding();
        $maxPayload = $this->getMaxPayload();

        /** @var World|null $world */
        $world = ($context['world'] ?? null) instanceof World ? $context['world'] : null;
        /** @var Player|null $player */
        $player = ($context['player'] ?? null) instanceof Player ? $context['player'] : $this->player;
        /** @var Room|null $room */
        $room = ($context['room'] ?? null) instanceof Room ? $context['room'] : $player?->getRoom();

        $lockError = !empty($context['lockError']);
        $wasReset  = !empty($context['reset']);
        $loggedOut = !empty($context['logged_out']);
        $isDead    = !empty($context['is_dead']) || ($player !== null && !empty($player->isDead));
        $loginErr  = !empty($context['login_error']) || (($context['status'] ?? '') === 'login_required');
        $genErr    = !empty($context['error']) && !$lockError && !$loginErr;

        $flags = $useAscii ? self::FLAG_ENC_ASCII : 0;
        if ($wasReset) {
            $flags |= self::FLAG_WORLD_RESET;
        }

        // Determine status code (§5.3.1)
        if ($lockError) {
            $status = self::STATUS_LOCK_BUSY;
        } elseif ($loginErr) {
            $status = self::STATUS_LOGIN_REQUIRED;
        } elseif ($isDead) {
            $status = self::STATUS_DEAD;
        } elseif ($loggedOut) {
            $status = self::STATUS_LOGGED_OUT;
        } elseif ($genErr) {
            $status = self::STATUS_ERROR;
        } else {
            $status = self::STATUS_OK;
        }

        // Collect console lines
        $rawMessages = [];
        if (is_array($context['messages'] ?? null)) {
            $rawMessages = $context['messages'];
        }
        if ($lockError && empty($rawMessages)) {
            $rawMessages[] = 'World is temporarily locked by another transaction. Please retry.';
        } elseif ($loginErr && !empty($context['login_error'])) {
            $rawMessages[] = (string)$context['login_error'];
        } elseif ($genErr && !empty($context['error'])) {
            $rawMessages[] = (string)$context['error'];
        }

        $consoleSection = ($status === self::STATUS_ERROR) ? self::SECTION_ERROR : self::SECTION_CONSOLE;
        $consoleNormal  = $useAscii ? '' : $this->getSectionPalette($consoleSection)['normal'];

        $consoleLines = [];
        foreach ($rawMessages as $line) {
            $encodedLine = $this->encodeString((string)$line, true, $useAscii, $consoleSection);
            if ($encodedLine !== '') {
                $consoleLines[] = $encodedLine;
            }
        }
        $lineSep = $useAscii ? "\x0A" : "\x0D";
        $consoleBytes = implode($lineSep, $consoleLines);

        // Non-gameplay terminal/retry states emit only Header + Section 2 (off_console)
        if (in_array($status, [
            self::STATUS_LOGIN_REQUIRED,
            self::STATUS_LOCK_BUSY,
            self::STATUS_LOGGED_OUT,
            self::STATUS_DEAD,
        ], true) || $player === null) {
            $maxConsoleLen = max(0, $maxPayload - self::HEADER_SIZE - 2);
            if (strlen($consoleBytes) > $maxConsoleLen) {
                $flags |= self::FLAG_TRUNCATED;
                $consoleBytes = self::truncateConsoleBytes($consoleBytes, $maxConsoleLen, $consoleNormal);
            }
            $secConsole = self::packL16($consoleBytes);
            $payloadLen = self::HEADER_SIZE + strlen($secConsole);

            $chatList = is_array($context['chat'] ?? null)
                ? $context['chat']
                : [];
            $msgCount = ($status === self::STATUS_OK && $player !== null)
                ? min(255, count($chatList))
                : 0;

            $header = self::packHeader(
                $status,
                $flags,
                0x00,
                $msgCount,
                $payloadLen,
                0,
                self::HEADER_SIZE,
                0,
                0,
                0,
                0,
                0,
                0
            );

            return static::PRG_LOAD_HEADER . $header . $secConsole;
        }

        // Active gameplay turn (STATUS_OK or in-room STATUS_ERROR)
        $isInsideVehicle = ($player->container instanceof AdvObject && $player->container->isVehicle());
        if ($isInsideVehicle) {
            $flags |= self::FLAG_IN_VEHICLE;
        }

        $roomSnapshot = $this->buildRoomSnapshot($room, $player);
        if ($roomSnapshot !== null && !empty($roomSnapshot['has_several_faces'])) {
            $flags |= self::FLAG_HAS_SEVERAL_FACES;
        }

        $facingByte = self::encodeDirectionByte($player->facing ?? 'N');
        $chatList = is_array($context['chat'] ?? null) ? $context['chat'] : $player->getMessages();
        $msgCount = min(255, count($chatList));

        $truncated = false;

        // Section 1 fields (Room Info)
        $hasRoom = ($roomSnapshot !== null);
        $roomIdBytes   = '';
        $roomNameBytes = '';
        $imageUrlBytes = '';
        $roomDescBytes = '';

        if ($hasRoom) {
            $rawImageUrl = (string)($roomSnapshot['image'] ?? '');
            if ($rawImageUrl !== '' && $world !== null) {
                $rawImageUrl = Image::resolveUrl($rawImageUrl, $world->imagesFolder);
            }
            $roomIdBytes   = self::clampL8($this->encodeString((string)($roomSnapshot['id'] ?? ''), false, $useAscii));
            $roomNameBytes = self::clampL8($this->encodeString((string)($roomSnapshot['name'] ?? ''), false, $useAscii));
            $imageUrlBytes = self::clampL8($this->encodeString($rawImageUrl, false, $useAscii));
            $roomDescBytes = $this->encodeString((string)($roomSnapshot['description'] ?? ''), true, $useAscii, self::SECTION_DESC);
        }

        // Section 3 records (Exits)
        $exitRecords = [];
        if ($hasRoom) {
            foreach (($roomSnapshot['exits'] ?? []) as $exit) {
                $dirByte   = self::encodeDirectionByte((string)($exit['direction'] ?? ''));
                $exitFlags = !empty($exit['open']) ? self::EXIT_FLAG_OPEN : 0x00;
                $linkIdB   = self::clampL8($this->encodeString((string)($exit['link_id'] ?? ''), false, $useAscii));
                $nameB     = self::clampL8($this->encodeString((string)($exit['name'] ?? ''), false, $useAscii));
                $exitRecords[] = chr($dirByte) . chr($exitFlags) . self::packL8($linkIdB) . self::packL8($nameB);
            }
        }

        // Section 4 records (Characters / Occupants)
        $charRecords = [];
        if ($hasRoom) {
            foreach (($roomSnapshot['occupants'] ?? []) as $occ) {
                $idB   = self::clampL8($this->encodeString((string)($occ['id'] ?? ''), false, $useAscii));
                $nameB = self::clampL8($this->encodeString((string)($occ['name'] ?? ''), false, $useAscii));
                $charRecords[] = "\x00" . self::packL8($idB) . self::packL8($nameB);
            }
        }

        // Section 5 records (Room Items)
        $itemRecords = [];
        if ($hasRoom) {
            foreach (($roomSnapshot['items'] ?? []) as $itm) {
                $itmFlags = 0x00;
                if (array_key_exists('open', $itm)) {
                    $itmFlags |= self::ITEM_FLAG_OPENABLE;
                    if (!empty($itm['open'])) {
                        $itmFlags |= self::ITEM_FLAG_OPEN;
                    }
                }
                if (!empty($itm['container_id'])) {
                    $itmFlags |= self::ITEM_FLAG_INSIDE_CONTAINER;
                }
                $idB   = self::clampL8($this->encodeString((string)($itm['id'] ?? ''), false, $useAscii));
                $nameB = self::clampL8($this->encodeString((string)($itm['name'] ?? ''), false, $useAscii));
                $itemRecords[] = chr($itmFlags) . self::packL8($idB) . self::packL8($nameB);
            }
        }

        // Section 6 records (Player Stats)
        $statRecords = [];
        foreach ($this->buildPlayerStats($player) as $sKey => $sVal) {
            $keyB = self::clampL8($this->encodeString((string)$sKey, false, $useAscii));
            $valB = self::clampL8($this->encodeString(self::stringifyStatValue($sVal), false, $useAscii));
            $statRecords[] = self::packL8($keyB) . self::packL8($valB);
        }

        // Section 7 records (Player Inventory)
        $invRecords = [];
        foreach ($player->contents as $invItem) {
            if (!($invItem instanceof Item) || $invItem->isHidden()) {
                continue;
            }
            $invFlags = 0x00;
            if ($invItem->isOpenable()) {
                $invFlags |= self::ITEM_FLAG_OPENABLE;
                if ($invItem->isOpen()) {
                    $invFlags |= self::ITEM_FLAG_OPEN;
                }
            }
            $idB   = self::clampL8($this->encodeString($invItem->id, false, $useAscii));
            $nameB = self::clampL8($this->encodeString($invItem->name, false, $useAscii));
            $invRecords[] = chr($invFlags) . self::packL8($idB) . self::packL8($nameB);
        }

        // Section 8 records (Available Panel Commands across all active panels)
        $activePanels = $player->getActivePanels();
        if (empty($activePanels) && $world?->defaultPanel !== null) {
            $activePanels = [$world->defaultPanel];
        }
        $availCmds = [];
        foreach ($activePanels as $ap) {
            foreach ($ap->getAvailableCommands() as $c) {
                if (!in_array($c, $availCmds, true)) {
                    $availCmds[] = $c;
                }
            }
        }
        $cmdRecords = [];
        foreach ($availCmds as $cmdVerb) {
            $cmdB = self::clampL8($this->encodeString(strtolower(trim((string)$cmdVerb)), false, $useAscii));
            if ($cmdB !== '') {
                $cmdRecords[] = self::packL8($cmdB);
            }
        }

        // Clamp uint8 record counts at 255
        foreach ([&$exitRecords, &$charRecords, &$itemRecords, &$statRecords, &$invRecords, &$cmdRecords] as &$listRef) {
            if (count($listRef) > 255) {
                $listRef = array_slice($listRef, 0, 255);
                $truncated = true;
            }
        }
        unset($listRef);

        // Helper closure to compute current total payload size from BA
        $calcPayloadLen = static function () use (
            $hasRoom,
            &$roomIdBytes,
            &$roomNameBytes,
            &$imageUrlBytes,
            &$roomDescBytes,
            &$consoleBytes,
            &$exitRecords,
            &$charRecords,
            &$itemRecords,
            &$statRecords,
            &$invRecords,
            &$cmdRecords
        ): int {
            $len = self::HEADER_SIZE;
            if ($hasRoom) {
                $len += (1 + strlen($roomIdBytes))
                    + (1 + strlen($roomNameBytes))
                    + (1 + strlen($imageUrlBytes))
                    + (2 + strlen($roomDescBytes));
                $len += 1 + self::sumLengths($exitRecords);
                $len += 1 + self::sumLengths($charRecords);
                $len += 1 + self::sumLengths($itemRecords);
            }
            $len += 2 + strlen($consoleBytes);
            $len += 1 + self::sumLengths($statRecords);
            $len += 1 + self::sumLengths($invRecords);
            $len += 1 + self::sumLengths($cmdRecords);
            return $len;
        };

        // Enforce maxPayload cap strictly following §4.2 priority order
        $currentLen = $calcPayloadLen();

        // Priority 1: Truncate console_text (keeping tail / most recent lines prefixed with '...')
        if ($currentLen > $maxPayload && strlen($consoleBytes) > 0) {
            $truncated = true;
            $excess = $currentLen - $maxPayload;
            $allowed = max(0, strlen($consoleBytes) - $excess);
            $consoleBytes = self::truncateConsoleBytes($consoleBytes, $allowed, $consoleNormal);
            $currentLen = $calcPayloadLen();
        }

        // Priority 2: Truncate room_desc (ending with '...')
        if ($currentLen > $maxPayload && $hasRoom && strlen($roomDescBytes) > 0) {
            $truncated = true;
            $excess = $currentLen - $maxPayload;
            $allowed = max(0, strlen($roomDescBytes) - $excess);
            $descNormal = $useAscii ? '' : $this->getSectionPalette(self::SECTION_DESC)['normal'];
            $roomDescBytes = self::truncateDescBytes($roomDescBytes, $allowed, $descNormal);
            $currentLen = $calcPayloadLen();
        }

        // Priority 3: Cap items, occupants, inv, and stats cleanly at whole record boundaries
        if ($currentLen > $maxPayload) {
            $truncated = true;
            foreach ([&$itemRecords, &$charRecords, &$invRecords, &$statRecords] as &$trimList) {
                while ($currentLen > $maxPayload && !empty($trimList)) {
                    $removed = array_pop($trimList);
                    $currentLen -= strlen($removed);
                }
            }
            unset($trimList);
        }

        // Safety fallback for extreme tight maxPayload values (e.g. max=512 with huge URLs/exits)
        if ($currentLen > $maxPayload) {
            $truncated = true;
            foreach ([&$exitRecords, &$cmdRecords] as &$fallbackList) {
                while ($currentLen > $maxPayload && !empty($fallbackList)) {
                    $removed = array_pop($fallbackList);
                    $currentLen -= strlen($removed);
                }
            }
            unset($fallbackList);

            if ($currentLen > $maxPayload && $hasRoom && $imageUrlBytes !== '') {
                $currentLen -= strlen($imageUrlBytes);
                $imageUrlBytes = '';
            }
            if ($currentLen > $maxPayload && $hasRoom && $roomNameBytes !== '') {
                $excess = $currentLen - $maxPayload;
                $allowed = max(0, strlen($roomNameBytes) - $excess);
                $roomNameBytes = self::truncateDescBytes($roomNameBytes, $allowed);
                $currentLen = $calcPayloadLen();
            }
        }

        if ($truncated) {
            $flags |= self::FLAG_TRUNCATED;
        }

        // Assemble sections sequentially with zero alignment padding (§5.4)
        $cursor = self::HEADER_SIZE;
        $body   = '';

        $offRoom = 0;
        if ($hasRoom) {
            $offRoom = $cursor;
            $secRoom = self::packL8($roomIdBytes)
                . self::packL8($roomNameBytes)
                . self::packL8($imageUrlBytes)
                . self::packL16($roomDescBytes);
            $body .= $secRoom;
            $cursor += strlen($secRoom);
        }

        $offConsole = $cursor;
        $secConsole = self::packL16($consoleBytes);
        $body .= $secConsole;
        $cursor += strlen($secConsole);

        $offExits = 0;
        $offChars = 0;
        $offItems = 0;
        if ($hasRoom) {
            $offExits = $cursor;
            $secExits = chr(count($exitRecords)) . implode('', $exitRecords);
            $body .= $secExits;
            $cursor += strlen($secExits);

            $offChars = $cursor;
            $secChars = chr(count($charRecords)) . implode('', $charRecords);
            $body .= $secChars;
            $cursor += strlen($secChars);

            $offItems = $cursor;
            $secItems = chr(count($itemRecords)) . implode('', $itemRecords);
            $body .= $secItems;
            $cursor += strlen($secItems);
        }

        $offStats = $cursor;
        $secStats = chr(count($statRecords)) . implode('', $statRecords);
        $body .= $secStats;
        $cursor += strlen($secStats);

        $offInv = $cursor;
        $secInv = chr(count($invRecords)) . implode('', $invRecords);
        $body .= $secInv;
        $cursor += strlen($secInv);

        $offCmds = $cursor;
        $secCmds = chr(count($cmdRecords)) . implode('', $cmdRecords);
        $body .= $secCmds;
        $cursor += strlen($secCmds);

        $header = self::packHeader(
            $status,
            $flags,
            $facingByte,
            $msgCount,
            $cursor,
            $offRoom,
            $offConsole,
            $offExits,
            $offChars,
            $offItems,
            $offStats,
            $offInv,
            $offCmds
        );

        return static::PRG_LOAD_HEADER . $header . $body;
    }

    /**
     * Return the PETSCII foreground color palette ('normal', 'bold', 'italic') for a prose section on C64.
     * C64 text mode runs on a Black background ($D021 = 0) with Cyan room descriptions, Yellow console,
     * White inbox messages, and Red error text.
     *
     * @return array{normal: string, bold: string, italic: string}
     */
    protected function getSectionPalette(string $section): array
    {
        return match ($section) {
            self::SECTION_DESC => [
                'normal' => self::PETSCII_CYN,
                'bold'   => self::PETSCII_WHT,
                'italic' => self::PETSCII_LGRN,
            ],
            self::SECTION_MSGS => [
                'normal' => self::PETSCII_WHT,
                'bold'   => self::PETSCII_YEL,
                'italic' => self::PETSCII_LGRN,
            ],
            self::SECTION_ERROR => [
                'normal' => self::PETSCII_RED,
                'bold'   => self::PETSCII_WHT,
                'italic' => self::PETSCII_YEL,
            ],
            default => [
                'normal' => self::PETSCII_YEL,
                'bold'   => self::PETSCII_WHT,
                'italic' => self::PETSCII_LGRN,
            ],
        };
    }

    /**
     * Sanitize UTF-8/HTML text and encode to C64 lowercase-mode PETSCII (CHR$(14)) per §6.
     */
    public function encodePetscii(string $utf8, bool $multiline = false, ?string $section = null): string
    {
        return $this->encodeString($utf8, $multiline, false, $section);
    }

    /**
     * Sanitize UTF-8/HTML text and encode to either C64/VIC-20 PETSCII or safe 7-bit ASCII (§6).
     */
    public function encodeString(string $utf8, bool $multiline = false, bool $useAscii = false, ?string $section = null): string
    {
        $resolvedSection = $section ?? ($multiline ? self::SECTION_CONSOLE : self::SECTION_PLAIN);
        $emitStyles = (!$useAscii && $multiline && $resolvedSection !== self::SECTION_PLAIN);

        $ascii = self::sanitizeToAscii($utf8, $multiline, $emitStyles);
        if ($useAscii) {
            return self::filterSafeAscii($ascii, $multiline);
        }

        $palette = $emitStyles ? $this->getSectionPalette($resolvedSection) : null;
        return self::asciiToPetscii($ascii, $multiline, $palette);
    }

    /**
     * §6 Step 1 & Step 2: Process genuine HTML tags BEFORE entity decoding so player-escaped
     * entities (&lt;b&gt;...&lt;/b&gt;) are never interpreted as tags and never stripped,
     * then decode entities, normalize whitespace, and transliterate UTF-8 to 7-bit ASCII.
     */
    public static function sanitizeToAscii(string $utf8, bool $multiline = false, bool $emitStyleSentinels = false): string
    {
        if ($utf8 === '') {
            return '';
        }

        // Strip any raw sentinel bytes (0x01..0x03) from untrusted/raw input first
        $str = str_replace([self::SENTINEL_NORM, self::SENTINEL_BOLD, self::SENTINEL_ITALIC], '', $utf8);

        // Step 1.1: Convert genuine block/line-break tags to \n
        $str = (string)preg_replace('/<br\s*\/?>|<\/(?:p|div|li)\s*>/i', "\n", $str);

        // Step 1.2: Convert genuine <b>/<strong> and <i>/<em> tags into 7-bit style sentinels
        // (only in native PETSCII multiline prose; skipped in 7-bit ASCII mode and single-line L8 tokens)
        if ($emitStyleSentinels) {
            $stack = [];
            $str = (string)preg_replace_callback(
                '/<(\/?)(b|strong|i|em)(?:\s[^<>]*)?>/i',
                static function (array $m) use (&$stack): string {
                    $isClose = ($m[1] === '/');
                    $tag = strtolower($m[2]);
                    $style = ($tag === 'b' || $tag === 'strong')
                        ? self::SENTINEL_BOLD
                        : self::SENTINEL_ITALIC;

                    if (!$isClose) {
                        $stack[] = $style;
                        return $style;
                    }

                    if (empty($stack)) {
                        return '';
                    }
                    for ($idx = count($stack) - 1; $idx >= 0; $idx--) {
                        if ($stack[$idx] === $style) {
                            array_splice($stack, $idx, 1);
                            break;
                        }
                    }
                    return empty($stack) ? self::SENTINEL_NORM : (string)end($stack);
                },
                $str
            );
            if (!empty($stack)) {
                $str .= self::SENTINEL_NORM;
            }
        }

        // Step 1.3: Strip all remaining genuine HTML tags BEFORE decoding HTML entities
        $str = strip_tags($str);

        // Step 1.4: ONLY NOW decode HTML entities so player-escaped &lt;b&gt;...&lt;/b&gt; remains literal
        $str = html_entity_decode($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Step 2: Transliterate common UTF-8 accented & typographic characters
        $str = strtr($str, self::UTF8_TRANSLIT);

        // Step 1.5: Normalize line endings & tabs
        $str = str_replace(["\r\n", "\r"], "\n", $str);
        $str = str_replace("\t", ' ', $str);
        $str = trim($str);
        if ($emitStyleSentinels && $str !== '') {
            $str = (string)preg_replace('/^([\x01-\x03]+)[ \n]+|[ \n]+([\x01-\x03]+)$/', '$1$2', $str);
        }

        if (!$multiline) {
            $str = str_replace("\n", ' ', $str);
            $str = trim($str);
        }

        // Replace valid remaining multi-byte UTF-8 codepoints with '?', and strip any stray invalid high bytes (e.g. raw 0x80-0xFF control codes)
        $validUtf8NonAscii = '/[\xC2-\xDF][\x80-\xBF]'
            . '|\xE0[\xA0-\xBF][\x80-\xBF]'
            . '|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}'
            . '|\xED[\x80-\x9F][\x80-\xBF]'
            . '|\xF0[\x90-\xBF][\x80-\xBF]{2}'
            . '|[\xF1-\xF3][\x80-\xBF]{3}'
            . '|\xF4[\x80-\x8F][\x80-\xBF]{2}/';
        $str = (string)preg_replace($validUtf8NonAscii, '?', $str);
        return (string)preg_replace('/[\x80-\xFF]/', '', $str);
    }

    /**
     * §6 Step 3: Convert 7-bit ASCII string into C64/VIC-20 lowercase-mode PETSCII (CHR$(14)),
     * mapping '"' to '\'' to prevent KERNAL CHROUT ($FFD2) Quote Mode ($D4) from corrupting
     * PETSCII color codes, and emitting only authorized style color codes + CR ($0D).
     *
     * @param array{normal: string, bold: string, italic: string}|null $palette
     */
    public static function asciiToPetscii(string $ascii, bool $multiline = false, ?array $palette = null): string
    {
        $len = strlen($ascii);
        if ($len === 0) {
            return '';
        }

        $hasPalette   = ($palette !== null);
        $normColor    = $hasPalette ? $palette['normal'] : '';
        $boldColor    = $hasPalette ? $palette['bold'] : '';
        $italicColor  = $hasPalette ? $palette['italic'] : '';
        $activeColor  = $normColor;
        $pendingColor = $normColor;

        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $b = ord($ascii[$i]);

            if ($hasPalette && $b >= 0x01 && $b <= 0x03) {
                $pendingColor = match ($b) {
                    0x02    => $boldColor,
                    0x03    => $italicColor,
                    default => $normColor,
                };
                continue;
            }

            if ($b === 0x0A) {
                if ($multiline) {
                    if ($hasPalette && $pendingColor === $normColor && $activeColor !== $normColor) {
                        $out .= $normColor;
                        $activeColor = $normColor;
                    }
                    $out .= "\x0D";
                }
                continue;
            }

            $mapped = null;
            if ($b === 0x22) {
                // '"' -> '\'' so KERNAL CHROUT ($FFD2) never enters Quote Mode ($D4)
                $mapped = "'";
            } elseif ($b >= 0x20 && $b <= 0x40) {
                // Space, digits, standard punctuation, '@'
                $mapped = chr($b);
            } elseif ($b >= 0x41 && $b <= 0x5A) {
                // Uppercase A-Z -> $C1-$DA
                $mapped = chr($b + 0x80);
            } elseif ($b === 0x5B || $b === 0x5D || $b === 0x5E || $b === 0x5F) {
                // '[', ']', '^', '_' (0x5F preserved for Meatloaf '_' round-trip)
                $mapped = chr($b);
            } elseif ($b === 0x5C) {
                // '\' -> '/'
                $mapped = '/';
            } elseif ($b === 0x60) {
                // '`' -> '\''
                $mapped = "'";
            } elseif ($b >= 0x61 && $b <= 0x7A) {
                // Lowercase a-z -> $41-$5A
                $mapped = chr($b - 0x20);
            } elseif ($b === 0x7B) {
                $mapped = '(';
            } elseif ($b === 0x7C) {
                $mapped = '/';
            } elseif ($b === 0x7D) {
                $mapped = ')';
            } elseif ($b === 0x7E) {
                $mapped = '-';
            }

            if ($mapped !== null) {
                if ($hasPalette && $pendingColor !== $activeColor) {
                    $out .= $pendingColor;
                    $activeColor = $pendingColor;
                }
                $out .= $mapped;
            }
            // All other control/non-printable bytes are omitted
        }

        if ($hasPalette && $activeColor !== $normColor) {
            $out .= $normColor;
        }

        return $out;
    }

    /**
     * Filter plain 7-bit ASCII string (for enc=ascii) to printable 0x20..0x7E (+ 0x0A if multiline).
     */
    public static function filterSafeAscii(string $ascii, bool $multiline = false): string
    {
        $len = strlen($ascii);
        if ($len === 0) {
            return '';
        }

        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $b = ord($ascii[$i]);
            if ($b === 0x0A && $multiline) {
                $out .= "\x0A";
            } elseif ($b >= 0x20 && $b <= 0x7E) {
                $out .= $ascii[$i];
            }
        }
        return $out;
    }

    /**
     * Encode cardinal direction ('N','S','E','W','U','D') as uppercase ASCII byte, or 0x00 if non-cardinal.
     */
    public static function encodeDirectionByte(?string $direction): int
    {
        $d = strtoupper(trim((string)$direction));
        return match ($d) {
            'N', 'S', 'E', 'W', 'U', 'D' => ord($d),
            default => 0x00,
        };
    }

    /**
     * Pack 32-byte fixed CBMCOMM header & section directory (BA+0..31).
     */
    protected static function packHeader(
        int $status,
        int $flags,
        int $facingByte,
        int $msgCount,
        int $payloadLen,
        int $offRoom,
        int $offConsole,
        int $offExits,
        int $offChars,
        int $offItems,
        int $offStats,
        int $offInv,
        int $offCmds
    ): string {
        return self::MAGIC
            . pack(
                'CCCCCCvvvvvvvvv',
                self::VERSION,
                $status & 0xFF,
                $flags & 0xFF,
                $facingByte & 0xFF,
                min(255, max(0, $msgCount)),
                0x00,
                $payloadLen & 0xFFFF,
                $offRoom & 0xFFFF,
                $offConsole & 0xFFFF,
                $offExits & 0xFFFF,
                $offChars & 0xFFFF,
                $offItems & 0xFFFF,
                $offStats & 0xFFFF,
                $offInv & 0xFFFF,
                $offCmds & 0xFFFF
            )
            . "\x00\x00\x00\x00";
    }

    /**
     * Clamp raw encoded bytes to <= 255 bytes for an L8-string (§6 Step 4).
     */
    protected static function clampL8(string $bytes): string
    {
        return strlen($bytes) > 255 ? substr($bytes, 0, 255) : $bytes;
    }

    /**
     * Pack an L8-string (uint8 length + raw bytes).
     */
    protected static function packL8(string $bytes): string
    {
        $clamped = self::clampL8($bytes);
        return chr(strlen($clamped)) . $clamped;
    }

    /**
     * Pack an L16-string (uint16 LE length + raw bytes).
     */
    protected static function packL16(string $bytes): string
    {
        if (strlen($bytes) > 65535) {
            $bytes = substr($bytes, 0, 65535);
        }
        return pack('v', strlen($bytes)) . $bytes;
    }

    /**
     * Determine the active PETSCII foreground color at the end of a byte slice.
     */
    protected static function scanActivePetsciiColor(string $bytes, string $initialColor): string
    {
        $active = $initialColor;
        $len = strlen($bytes);
        for ($i = 0; $i < $len; $i++) {
            $ch = $bytes[$i];
            if (str_contains(self::PETSCII_COLOR_BYTES, $ch)) {
                $active = $ch;
            }
        }
        return $active;
    }

    /**
     * Truncate console bytes keeping the tail (most recent lines), prefixed with '...' when space permits (§4.2.1).
     * When $normalColor is provided (PETSCII mode), preserves mid-span color after '...' when space allows
     * and guarantees the truncated result never ends with an unclosed non-normal color.
     */
    protected static function truncateConsoleBytes(string $bytes, int $maxLen, string $normalColor = ''): string
    {
        if ($maxLen <= 0) {
            return '';
        }
        if (strlen($bytes) <= $maxLen) {
            return $bytes;
        }
        if ($maxLen < 4) {
            return substr('...', 0, $maxLen);
        }
        if ($normalColor === '') {
            return '...' . substr($bytes, -($maxLen - 3));
        }

        $totalLen = strlen($bytes);
        $cut = $totalLen - ($maxLen - 3);
        $colorBeforeCut = self::scanActivePetsciiColor(substr($bytes, 0, $cut), $normalColor);
        $tail = substr($bytes, $cut);

        // If the cut landed inside a bold/italic span and the first kept byte isn't already a color code,
        // reserve 1 byte to re-open that span right after '...' (provided >= 1 visible tail byte remains).
        if ($colorBeforeCut !== $normalColor && $maxLen >= 6) {
            $cut2 = $totalLen - ($maxLen - 4);
            $colorBeforeCut2 = self::scanActivePetsciiColor(substr($bytes, 0, $cut2), $normalColor);
            $tail2 = substr($bytes, $cut2);
            if ($colorBeforeCut2 !== $normalColor && $tail2 !== '' && !str_contains(self::PETSCII_COLOR_BYTES, $tail2[0])) {
                $candidate = '...' . $colorBeforeCut2 . $tail2;
            } else {
                $candidate = '...' . $tail;
            }
        } else {
            // Strip any leading redundant $normalColor right after '...'
            $candidate = '...' . ltrim($tail, $normalColor);
        }

        // Guarantee normal text color is restored at the end even if raw unclosed bytes were supplied
        $endColor = self::scanActivePetsciiColor($candidate, $normalColor);
        if ($endColor !== $normalColor) {
            if ($maxLen === 4) {
                return '...';
            }
            $inner = substr($candidate, 3);
            while (strlen($inner) > 0 && (3 + strlen($inner) + 1) > $maxLen) {
                $inner = substr($inner, 1);
            }
            $inner = rtrim($inner, self::PETSCII_COLOR_BYTES);
            $candidate = '...' . $inner;
            if (self::scanActivePetsciiColor($candidate, $normalColor) !== $normalColor) {
                $candidate .= $normalColor;
            }
        }

        return $candidate;
    }

    /**
     * Truncate description bytes keeping the beginning and ending with '...' (§4.2.2).
     * When $normalColor is provided (PETSCII mode), guarantees any active bold/italic span
     * is restored to $normalColor before '...' within $maxLen.
     */
    protected static function truncateDescBytes(string $bytes, int $maxLen, string $normalColor = ''): string
    {
        if ($maxLen <= 0) {
            return '';
        }
        if (strlen($bytes) <= $maxLen) {
            return $bytes;
        }
        if ($maxLen < 4) {
            return substr('...', 0, $maxLen);
        }
        if ($normalColor === '') {
            return substr($bytes, 0, $maxLen - 3) . '...';
        }

        $prefix = rtrim(substr($bytes, 0, $maxLen - 3), self::PETSCII_COLOR_BYTES);
        if (self::scanActivePetsciiColor($prefix, $normalColor) === $normalColor) {
            return $prefix . '...';
        }

        if (strlen($prefix) + 4 <= $maxLen) {
            return $prefix . $normalColor . '...';
        }
        if ($maxLen === 4) {
            return '...';
        }

        $prefix = rtrim(substr($bytes, 0, $maxLen - 4), self::PETSCII_COLOR_BYTES);
        if (self::scanActivePetsciiColor($prefix, $normalColor) !== $normalColor) {
            return $prefix . $normalColor . '...';
        }
        return $prefix . '...';
    }

    /**
     * Format a dynamic player stat property value consistently with UIhtml's STATS panel.
     */
    protected static function stringifyStatValue(mixed $val): string
    {
        if (is_bool($val)) {
            return $val ? '1' : '0';
        }
        if ($val === null) {
            return '';
        }
        if (is_scalar($val)) {
            return (string)$val;
        }
        return (string)json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<int, string> $chunks
     */
    protected static function sumLengths(array $chunks): int
    {
        $sum = 0;
        foreach ($chunks as $c) {
            $sum += strlen($c);
        }
        return $sum;
    }

    /**
     * Render the player's awaiting messages collection as a CBM2 binary stream (view=msgs, §10).
     *
     * @param array<string, mixed> $context
     */
    public function renderMessages(array $context): void
    {
        $this->sendBinary($this->buildMessagesPacket($context), self::MAGIC_MSGS);
    }

    /**
     * Render an error/status condition on view=msgs as a CBM2 binary packet (§10.6).
     */
    public function renderMessagesError(int $status, string $message, int $extraFlags = 0): void
    {
        $this->sendBinary($this->buildMessagesErrorPacket($status, $message, $extraFlags), self::MAGIC_MSGS);
    }

    /**
     * Build a CBM2 error/non-OK wire packet with off_msgs=0 and L16 error text at off_error=16 (§10.3, §10.6).
     */
    public function buildMessagesErrorPacket(int $status, string $message = '', int $extraFlags = 0): string
    {
        $useAscii   = $this->isAsciiEncoding();
        $maxPayload = $this->getMaxPayload();
        $flags      = ($extraFlags & self::FLAG_WORLD_RESET) | ($useAscii ? self::FLAG_ENC_ASCII : 0);

        $errNormal = $useAscii ? '' : $this->getSectionPalette(self::SECTION_ERROR)['normal'];
        $errBytes  = $this->encodeString($message, true, $useAscii, self::SECTION_ERROR);
        $maxErrLen = max(0, $maxPayload - self::MSGS_HEADER_SIZE - 2);
        if (strlen($errBytes) > $maxErrLen) {
            $flags |= self::FLAG_TRUNCATED;
            $errBytes = self::truncateConsoleBytes($errBytes, $maxErrLen, $errNormal);
        }

        $secError   = self::packL16($errBytes);
        $payloadLen = self::MSGS_HEADER_SIZE + strlen($secError);

        $header = self::packMsgsHeader(
            $status,
            $flags,
            0,
            0,
            $payloadLen,
            0,
            self::MSGS_HEADER_SIZE
        );

        return static::PRG_LOAD_HEADER . $header . $secError;
    }

    /**
     * Build a CBM2 messages wire packet (2-byte PRG load header + 16-byte CBM2 header + up to 10 message records, §10).
     *
     * @param array<string, mixed> $context
     */
    public function buildMessagesPacket(array $context): string
    {
        $useAscii   = $this->isAsciiEncoding();
        $maxPayload = $this->getMaxPayload();

        /** @var Player|null $player */
        $player = ($context['player'] ?? null) instanceof Player ? $context['player'] : $this->player;

        $lockError = !empty($context['lockError']);
        $wasReset  = !empty($context['reset']);
        $loggedOut = !empty($context['logged_out']);
        $isDead    = !empty($context['is_dead']) || ($player !== null && !empty($player->isDead));
        $loginErr  = !empty($context['login_error']) || (($context['status'] ?? '') === 'login_required');
        $genErr    = !empty($context['error']) && !$lockError && !$loginErr;

        $extraFlags = $wasReset ? self::FLAG_WORLD_RESET : 0;

        if ($lockError) {
            $status = self::STATUS_LOCK_BUSY;
        } elseif ($loginErr) {
            $status = self::STATUS_LOGIN_REQUIRED;
        } elseif ($isDead) {
            $status = self::STATUS_DEAD;
        } elseif ($loggedOut) {
            $status = self::STATUS_LOGGED_OUT;
        } elseif ($genErr) {
            $status = self::STATUS_ERROR;
        } elseif ($player === null) {
            $status = self::STATUS_LOGIN_REQUIRED;
        } else {
            $status = self::STATUS_OK;
        }

        if ($status !== self::STATUS_OK || $player === null) {
            $rawLines = [];
            if (is_array($context['messages'] ?? null) && !empty($context['messages'])) {
                foreach ($context['messages'] as $mLine) {
                    $s = trim((string)$mLine);
                    if ($s !== '') {
                        $rawLines[] = $s;
                    }
                }
            }
            if (!empty($context['login_error'])) {
                $rawLines[] = (string)$context['login_error'];
            } elseif (!empty($context['error'])) {
                $rawLines[] = (string)$context['error'];
            }

            if (empty($rawLines)) {
                $rawLines[] = match ($status) {
                    self::STATUS_LOCK_BUSY      => 'World is temporarily locked by another transaction. Please retry.',
                    self::STATUS_LOGIN_REQUIRED => 'Player authentication required.',
                    self::STATUS_LOGGED_OUT     => 'Player logged out.',
                    self::STATUS_DEAD           => 'You are dead.',
                    default                     => 'Error fetching messages.',
                };
            }

            return $this->buildMessagesErrorPacket($status, implode("\n", $rawLines), $extraFlags);
        }

        $flags = $extraFlags | ($useAscii ? self::FLAG_ENC_ASCII : 0);

        $allMsgs = is_array($context['chat'] ?? null)
            ? array_values($context['chat'])
            : $player->getMessages();
        $totalCount = min(255, count($allMsgs));
        $candidates = array_slice($allMsgs, 0, static::MAX_MSGS);

        $msgsNormal    = $useAscii ? '' : $this->getSectionPalette(self::SECTION_MSGS)['normal'];
        $packedRecords = [];
        $currentLen    = self::MSGS_HEADER_SIZE;

        foreach ($candidates as $idx => $msg) {
            if (is_array($msg)) {
                $rawId     = (string)($msg['id'] ?? (string)($idx + 1));
                $rawSender = (string)($msg['sender'] ?? '');
                $rawText   = (string)($msg['text'] ?? '');
            } else {
                $rawId     = (string)($idx + 1);
                $rawSender = '';
                $rawText   = (string)$msg;
            }

            $idB     = self::clampL8($this->encodeString($rawId, false, $useAscii));
            $senderB = self::clampL8($this->encodeString($rawSender, false, $useAscii));
            $textB   = $this->encodeString($rawText, true, $useAscii, self::SECTION_MSGS);

            $rec = "\x00" . self::packL8($idB) . self::packL8($senderB) . self::packL16($textB);

            if ($currentLen + strlen($rec) <= $maxPayload) {
                $packedRecords[] = $rec;
                $currentLen += strlen($rec);
                continue;
            }

            // Budget exceeded: set TRUNCATED and stop at whole-record boundary (§10.2)
            $flags |= self::FLAG_TRUNCATED;

            // If even the very first message exceeds maxPayload, truncate its text cleanly with '...' to fit
            if (empty($packedRecords)) {
                $avail = max(0, $maxPayload - self::MSGS_HEADER_SIZE);
                $fixedPrefixLen = 1 + (1 + strlen($idB)) + (1 + strlen($senderB)) + 2;
                if ($fixedPrefixLen > $avail) {
                    $maxSenderLen = max(0, $avail - (1 + (1 + strlen($idB)) + 1 + 2));
                    $senderB = self::truncateDescBytes($senderB, $maxSenderLen);
                    $fixedPrefixLen = 1 + (1 + strlen($idB)) + (1 + strlen($senderB)) + 2;
                }
                if ($fixedPrefixLen > $avail) {
                    $maxIdLen = max(0, $avail - (1 + 1 + (1 + strlen($senderB)) + 2));
                    $idB = substr($idB, 0, $maxIdLen);
                    $fixedPrefixLen = 1 + (1 + strlen($idB)) + (1 + strlen($senderB)) + 2;
                }
                $maxTextLen = max(0, $avail - $fixedPrefixLen);
                $textB = self::truncateDescBytes($textB, $maxTextLen, $msgsNormal);
                $firstRec = "\x00" . self::packL8($idB) . self::packL8($senderB) . self::packL16($textB);
                if (self::MSGS_HEADER_SIZE + strlen($firstRec) <= $maxPayload) {
                    $packedRecords[] = $firstRec;
                    $currentLen += strlen($firstRec);
                }
            }
            break;
        }

        $msgCount   = count($packedRecords);
        $body       = implode('', $packedRecords);
        $payloadLen = self::MSGS_HEADER_SIZE + strlen($body);

        $header = self::packMsgsHeader(
            self::STATUS_OK,
            $flags,
            $totalCount,
            $msgCount,
            $payloadLen,
            self::MSGS_HEADER_SIZE,
            0
        );

        return static::PRG_LOAD_HEADER . $header . $body;
    }

    /**
     * Pack 16-byte fixed CBM2 messages header (BA+0..15, §10.3).
     */
    protected static function packMsgsHeader(
        int $status,
        int $flags,
        int $totalCount,
        int $msgCount,
        int $payloadLen,
        int $offMsgs,
        int $offError
    ): string {
        return self::MAGIC_MSGS
            . pack(
                'CCCCCCvvv',
                self::VERSION,
                $status & 0xFF,
                $flags & 0xFF,
                min(255, max(0, $totalCount)),
                min(255, max(0, $msgCount)),
                0x00,
                $payloadLen & 0xFFFF,
                $offMsgs & 0xFFFF,
                $offError & 0xFFFF
            );
    }

    /**
     * Output wire binary payload with CBMCOMM HTTP headers (§2.3, §10.1).
     * Always emits HTTP 200 OK so IEC-to-HTTP bridges deliver the binary body reliably.
     */
    protected function sendBinary(string $wireBytes, string $protocol = self::MAGIC): void
    {
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/octet-stream');
            header('Content-Length: ' . strlen($wireBytes));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('X-Dimy-Protocol: ' . $protocol);
        }
        echo $wireBytes;
    }
}
