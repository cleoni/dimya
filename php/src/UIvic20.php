<?php
declare(strict_types=1);

namespace Dimx;

/**
 * UIvic20
 *
 * Commodore VIC-20 (+32K RAM expansion, BLK5) binary presentation layer implementing
 * the CBMCOMM v1 protocol (see docs/CBMCOMM.md §11).
 *
 * Reuses 100% of UIc64's CBM1 (Room/Status) and CBM2 (Inbox/Messages) packet
 * builders, PETSCII encoding, status codes, truncation policy, and fair-play
 * rules, overriding only the 2-byte Commodore PRG load address ($A000 -> 0x00, 0xA0)
 * and UI type identifier ('vic20').
 */
class UIvic20 extends UIc64
{
    /** 2-byte Commodore PRG load header targeting $A000 (little-endian: $00, $A0) */
    public const PRG_LOAD_HEADER = "\x00\xA0";

    public function __construct(?Player $player = null, ?GameEngine $engine = null)
    {
        parent::__construct($player, $engine);
        $this->type = 'vic20';
    }
}
