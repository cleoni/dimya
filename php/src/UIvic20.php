<?php
declare(strict_types=1);

namespace Dimx;

/**
 * UIvic20
 *
 * Commodore VIC-20 (+24K RAM expansion) binary presentation layer implementing
 * the CBMCOMM v1 protocol (see docs/CBMCOMM.md §11).
 *
 * Reuses 100% of UIc64's CBM1 (Room/Status) and CBM2 (Inbox/Messages) packet
 * builders, PETSCII encoding, status codes, truncation policy, and fair-play
 * rules, overriding only the 2-byte Commodore PRG load address ($6F00 -> 0x00, 0x6F)
 * and UI type identifier ('vic20').
 */
class UIvic20 extends UIc64
{
    /** 2-byte Commodore PRG load header targeting $6F00 (little-endian: $00, $6F) */
    public const PRG_LOAD_HEADER = "\x00\x6F";

    public function __construct(?Player $player = null, ?GameEngine $engine = null)
    {
        parent::__construct($player, $engine);
        $this->type = 'vic20';
    }
}
