<?php
declare(strict_types=1);

/**
 * getvic20image.php
 *
 * Converts a remote (or same-server) JPG scene image into a Commodore VIC-20
 * Mixed Hi-Res + Multicolor Bitmap (160x192 / 80x192 per-cell hybrid,
 * 16 colors, dithered) suitable for direct display on a 24K-expanded VIC-20
 * running FAST-40 and the DimensioneY VIC-20 Meatloaf client (program2.bas).
 *
 * Usage:
 *   GET getvic20image.php?image=https://server.com/assets/scene.jpg
 *   GET getvic20image.php?image=https://server.com/assets/scene.jpg&preview=1  (320x192 PNG preview)
 *
 * Binary Output Format (4,086 bytes, default):
 *   Offset     0..3    : 4-byte magic header "V20I" (0x56, 0x32, 0x30, 0x49)
 *   Offset     4       : 1-byte $900F value: ((bg & 0x0F) << 4) | (border & 0x07)
 *   Offset     5       : 1-byte $900E value: ((aux & 0x0F) << 4)
 *   Offset     6..3845 : 3,840 bytes Screen Bitmap ($1100..$1FFF): 240 cells (20x12) x 16 bytes
 *   Offset  3846..4085 : 240 bytes Color RAM ($9400..$94EF): bit 3 = multicolor (1) / hi-res (0), bits 0..2 = fg (0..7)
 */

// Authentic Commodore VIC-20 16-color palette (PAL/NTSC composite RGB)
const VIC20_PALETTE = [
    0  => [0,   0,   0],   // Black
    1  => [255, 255, 255], // White
    2  => [141, 62,  55],  // Red
    3  => [114, 193, 200], // Cyan
    4  => [128, 52,  139], // Purple
    5  => [85,  160, 73],  // Green
    6  => [64,  49,  141], // Blue
    7  => [170, 185, 93],  // Yellow
    8  => [141, 85,  42],  // Orange
    9  => [196, 138, 86],  // Light Orange
    10 => [210, 147, 141], // Light Red (Pink)
    11 => [172, 232, 237], // Light Cyan
    12 => [191, 129, 201], // Light Purple
    13 => [155, 223, 143], // Light Green
    14 => [133, 121, 209], // Light Blue
    15 => [235, 240, 167], // Light Yellow
];

// 4x4 Bayer ordered dithering matrix (normalized around 0, range -7.5..+7.5)
const BAYER_4X4 = [
    [-7.5,  0.5, -5.5,  2.5],
    [ 4.5, -3.5,  6.5, -1.5],
    [-4.5,  3.5, -6.5,  1.5],
    [ 7.5, -0.5,  5.5, -2.5],
];

/**
 * Send a plain-text HTTP error response and exit.
 */
function failRequest(int $statusCode, string $message): never
{
    http_response_code($statusCode);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

/**
 * Resolve and validate the requested JPG image URL.
 */
function resolveImageUrl(string $rawUrl): string
{
	my_logtofile("vic20---",'reqs.log');
    $url = trim($rawUrl);
    if ($url === '') {
        failRequest(400, 'Missing required "image" parameter.');
    }

    // Must end with .jpg (case-insensitive)
    if (!preg_match('/\.jpg$/i', $url)) {
        failRequest(400, 'Invalid image URL: must end with .jpg');
    }

    // Reject control chars or path traversal
    if (preg_match('/[\x00-\x1F\x7F]/', $url) || str_contains($url, '..')) {
        failRequest(400, 'Invalid characters in image URL.');
    }

    // Resolve server-relative URLs (e.g. /dimx/pics/scene.jpg)
    if (str_starts_with($url, '/')) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? '';
        if ($host !== '') {
            $url = $scheme . '://' . $host . $url;
        } else {
            $cfgPath = __DIR__ . '/config.php';
            if (is_file($cfgPath)) {
                $cfg = require $cfgPath;
                $base = rtrim((string)($cfg['base_url'] ?? 'http://localhost'), '/');
                $url = $base . $url;
            } else {
                $url = 'http://localhost' . $url;
            }
        }
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        failRequest(400, 'Malformed image URL.');
    }

    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if ($scheme !== 'http' && $scheme !== 'https') {
        failRequest(400, 'Unsupported URL scheme: only http and https are allowed.');
    }

    if (empty($parts['host'])) {
        failRequest(400, 'Image URL must include a host.');
    }
	
	my_logtofile("Requested: $url",'reqs.log');	

    return $url;
}

/**
 * Fetch remote image bytes via cURL (preferred) or file_get_contents fallback.
 */
function fetchImageBytes(string $url): string
{
    $maxBytes = 10 * 1024 * 1024; // 10 MB safety cap

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            failRequest(500, 'Failed to initialize cURL.');
        }

        $data = '';
        $aborted = false;
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 5,
            CURLOPT_CONNECTTIMEOUT  => 10,
            CURLOPT_TIMEOUT         => 20,
            CURLOPT_USERAGENT       => 'DimensioneY-VIC20ImageConverter/1.0',
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION   => static function ($ch, string $chunk) use (&$data, &$aborted, $maxBytes): int {
                if (strlen($data) + strlen($chunk) > $maxBytes) {
                    $aborted = true;
                    return 0;
                }
                $data .= $chunk;
                return strlen($chunk);
            },
        ]);

        $ok = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($aborted) {
            failRequest(413, 'Source image exceeds maximum allowed size (10 MB).');
        }
        if ($ok === false || $httpCode < 200 || $httpCode >= 300 || $data === '') {
            failRequest(502, 'Failed to fetch image (HTTP ' . $httpCode . ($curlErr !== '' ? ': ' . $curlErr : '') . ').');
        }
        return $data;
    }

    $ctx = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'timeout'         => 15,
            'follow_location' => 1,
            'max_redirects'   => 5,
            'header'          => "User-Agent: DimensioneY-VIC20ImageConverter/1.0\r\n",
        ],
    ]);
    $data = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
    if ($data === false || $data === '') {
        failRequest(502, 'Failed to fetch image from URL.');
    }
    if (strlen($data) > $maxBytes) {
        failRequest(413, 'Source image exceeds maximum allowed size (10 MB).');
    }
    return $data;
}

/**
 * Redmean perceptual squared color distance (fast integer arithmetic).
 */
function colorDistance(int $r1, int $g1, int $b1, int $r2, int $g2, int $b2): int
{
    $rmean = ($r1 + $r2) >> 1;
    $dr = $r1 - $r2;
    $dg = $g1 - $g2;
    $db = $b1 - $b2;
    return (((512 + $rmean) * $dr * $dr) >> 8)
         + (4 * $dg * $dg)
         + (((767 - $rmean) * $db * $db) >> 8);
}

/**
 * Find the closest VIC-20 palette index (0..15) for an RGB triplet.
 */
function nearestVic20Color(int $r, int $g, int $b): int
{
    $bestIdx = 0;
    $bestDist = PHP_INT_MAX;
    for ($i = 0; $i < 16; $i++) {
        $p = VIC20_PALETTE[$i];
        $d = colorDistance($r, $g, $b, $p[0], $p[1], $p[2]);
        if ($d < $bestDist) {
            $bestDist = $d;
            $bestIdx = $i;
        }
    }
    return $bestIdx;
}

/**
 * Convert a GD image resource into VIC-20 Mixed Hi-Res + Multicolor Bitmap data:
 *   ['bg' => int, 'border' => int, 'aux' => int, 'bitmap' => string(3840), 'color' => string(240)]
 *
 * @param \GdImage $srcImg
 * @return array{bg: int, border: int, aux: int, bitmap: string, color: string}
 */
function convertToVic20Mixed(\GdImage $srcImg): array
{
    $w = 160;
    $h = 192;

    $srcW = imagesx($srcImg);
    $srcH = imagesy($srcImg);

    // Resample to 160x192 canvas (displays as 320x192 / ~4:3 on VIC-20 CRT).
    // Standard landscape/square images (aspect 0.9..2.0) fill the full canvas;
    // extreme portrait or ultra-wide images are letterboxed cleanly with black.
    $canvas = imagecreatetruecolor($w, $h);
    $black = imagecolorallocate($canvas, 0, 0, 0);
    imagefill($canvas, 0, 0, $black);

    $srcAspect = ($srcH > 0) ? ($srcW / $srcH) : 1.67;
    if ($srcAspect >= 0.9 && $srcAspect <= 2.0) {
        $dstX = 0;
        $dstY = 0;
        $dstW = $w;
        $dstH = $h;
    } else {
        $displayAspect = 1.67;
        if ($srcAspect > $displayAspect) {
            $dstW = $w;
            $dstH = max(1, (int)round(($w * 2) / $srcAspect));
            $dstX = 0;
            $dstY = (int)floor(($h - $dstH) / 2);
        } else {
            $dstH = $h;
            $dstW = max(1, (int)round(($h * $srcAspect) / 2));
            $dstX = (int)floor(($w - $dstW) / 2);
            $dstY = 0;
        }
    }

    imagecopyresampled($canvas, $srcImg, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);

    // Extract RGB arrays (float buffers for Floyd-Steinberg error diffusion)
    $pixR = [];
    $pixG = [];
    $pixB = [];
    for ($y = 0; $y < $h; $y++) {
        $rowR = [];
        $rowG = [];
        $rowB = [];
        for ($x = 0; $x < $w; $x++) {
            $rgb = imagecolorat($canvas, $x, $y);
            $rowR[$x] = (float)(($rgb >> 16) & 0xFF);
            $rowG[$x] = (float)(($rgb >> 8) & 0xFF);
            $rowB[$x] = (float)($rgb & 0xFF);
        }
        $pixR[$y] = $rowR;
        $pixG[$y] = $rowG;
        $pixB[$y] = $rowB;
    }
    imagedestroy($canvas);

    // Pass 1: Pre-classify pixels with mild 4x4 Bayer dithering to discover
    // global color frequency for choosing optimal Background (0..15), Border (0..7), and Aux (0..15).
    $globalCellPresence = array_fill(0, 16, 0);
    $globalPixelCount   = array_fill(0, 16, 0);

    for ($cy = 0; $cy < 12; $cy++) {
        $y0 = $cy * 16;
        for ($cx = 0; $cx < 20; $cx++) {
            $x0 = $cx * 8;
            $seen = [];

            for ($ry = 0; $ry < 16; $ry++) {
                $y = $y0 + $ry;
                $bRow = BAYER_4X4[$ry & 3];
                for ($px = 0; $px < 8; $px++) {
                    $x = $x0 + $px;
                    $d = $bRow[$px & 3] * 3.0;
                    $r = max(0, min(255, (int)round($pixR[$y][$x] + $d)));
                    $g = max(0, min(255, (int)round($pixG[$y][$x] + $d)));
                    $b = max(0, min(255, (int)round($pixB[$y][$x] + $d)));
                    $c = nearestVic20Color($r, $g, $b);
                    $seen[$c] = true;
                    $globalPixelCount[$c]++;
                }
            }

            foreach ($seen as $c => $_) {
                $globalCellPresence[$c]++;
            }
        }
    }

    $scores = [];
    for ($c = 0; $c < 16; $c++) {
        $scores[$c] = $globalCellPresence[$c] * 32 + $globalPixelCount[$c];
    }

    // 1) Global Background ($900F bits 4..7, 0..15)
    $bgColor = 0;
    $bestScore = -1;
    for ($c = 0; $c < 16; $c++) {
        if ($scores[$c] > $bestScore) {
            $bestScore = $scores[$c];
            $bgColor = $c;
        }
    }

    // 2) Global Border ($900F bits 0..2, 0..7 only)
    $borderColor = ($bgColor === 0) ? 1 : 0;
    $bestScore = -1;
    for ($c = 0; $c < 8; $c++) {
        if ($c === $bgColor) {
            continue;
        }
        if ($scores[$c] > $bestScore) {
            $bestScore = $scores[$c];
            $borderColor = $c;
        }
    }

    // 3) Global Auxiliary ($900E bits 4..7, 0..15)
    $auxColor = 1;
    $bestScore = -1;
    for ($c = 0; $c < 16; $c++) {
        if ($c === $bgColor || $c === $borderColor) {
            continue;
        }
        if ($scores[$c] > $bestScore) {
            $bestScore = $scores[$c];
            $auxColor = $c;
        }
    }

    // Pass 2: For each of the 240 cells (8x16 pixels), evaluate both:
    //   - Hi-Res (8x16, 2 colors: [bg, fg], fg in 0..7)
    //   - Multicolor (4x16, 4 colors: [bg, border, fg, aux], fg in 0..7)
    // Pick whichever minimizes total perceptual color error for that cell.
    $cellModeMc = array_fill(0, 240, false);
    $cellFg     = array_fill(0, 240, 1);
    $colorBytes = str_repeat("\x00", 240);

    $bgRgb  = VIC20_PALETTE[$bgColor];
    $brdRgb = VIC20_PALETTE[$borderColor];
    $auxRgb = VIC20_PALETTE[$auxColor];

    for ($cy = 0; $cy < 12; $cy++) {
        $y0 = $cy * 16;
        for ($cx = 0; $cx < 20; $cx++) {
            $x0 = $cx * 8;
            $cellIdx = $cy * 20 + $cx;

            // Precompute distances to shared global colors for this cell
            $bestHiresErr = PHP_INT_MAX;
            $bestHiresFg  = 1;
            $bestMcErr    = PHP_INT_MAX;
            $bestMcFg     = 1;

            // Cache pixel RGBs in cell
            $cR = [];
            $cG = [];
            $cB = [];
            $dBg = [];
            for ($ry = 0; $ry < 16; $ry++) {
                $y = $y0 + $ry;
                for ($px = 0; $px < 8; $px++) {
                    $x = $x0 + $px;
                    $r = (int)round($pixR[$y][$x]);
                    $g = (int)round($pixG[$y][$x]);
                    $b = (int)round($pixB[$y][$x]);
                    $idx = ($ry << 3) | $px;
                    $cR[$idx] = $r;
                    $cG[$idx] = $g;
                    $cB[$idx] = $b;
                    $dBg[$idx] = colorDistance($r, $g, $b, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
                }
            }

            // Precompute pair-wise best error using only [bg, border, aux] for multicolor
            $dSharedPair = [];
            for ($ry = 0; $ry < 16; $ry++) {
                for ($p = 0; $p < 4; $p++) {
                    $iL = ($ry << 3) | ($p << 1);
                    $iR = $iL | 1;
                    $eBg  = $dBg[$iL] + $dBg[$iR];
                    $eBrd = colorDistance($cR[$iL], $cG[$iL], $cB[$iL], $brdRgb[0], $brdRgb[1], $brdRgb[2])
                          + colorDistance($cR[$iR], $cG[$iR], $cB[$iR], $brdRgb[0], $brdRgb[1], $brdRgb[2]);
                    $eAux = colorDistance($cR[$iL], $cG[$iL], $cB[$iL], $auxRgb[0], $auxRgb[1], $auxRgb[2])
                          + colorDistance($cR[$iR], $cG[$iR], $cB[$iR], $auxRgb[0], $auxRgb[1], $auxRgb[2]);
                    $dSharedPair[($ry << 2) | $p] = min($eBg, $eBrd, $eAux);
                }
            }

            for ($fg = 0; $fg < 8; $fg++) {
                $fgRgb = VIC20_PALETTE[$fg];
                $hiresErr = 0;
                $mcErr = 0;

                for ($ry = 0; $ry < 16; $ry++) {
                    for ($p = 0; $p < 4; $p++) {
                        $iL = ($ry << 3) | ($p << 1);
                        $iR = $iL | 1;
                        $dFgL = colorDistance($cR[$iL], $cG[$iL], $cB[$iL], $fgRgb[0], $fgRgb[1], $fgRgb[2]);
                        $dFgR = colorDistance($cR[$iR], $cG[$iR], $cB[$iR], $fgRgb[0], $fgRgb[1], $fgRgb[2]);

                        $hiresErr += min($dBg[$iL], $dFgL) + min($dBg[$iR], $dFgR);
                        $mcErr    += min($dSharedPair[($ry << 2) | $p], $dFgL + $dFgR);
                    }
                }

                if ($hiresErr < $bestHiresErr) {
                    $bestHiresErr = $hiresErr;
                    $bestHiresFg  = $fg;
                }
                if ($mcErr < $bestMcErr) {
                    $bestMcErr = $mcErr;
                    $bestMcFg  = $fg;
                }
            }

            // Slight preference (5%) for Hi-Res when errors are nearly tied to preserve sharp edges
            if ($bestHiresErr <= (int)($bestMcErr * 1.05)) {
                $cellModeMc[$cellIdx] = false;
                $cellFg[$cellIdx]     = $bestHiresFg;
                $colorBytes[$cellIdx] = chr($bestHiresFg & 0x07);
            } else {
                $cellModeMc[$cellIdx] = true;
                $cellFg[$cellIdx]     = $bestMcFg;
                $colorBytes[$cellIdx] = chr(0x08 | ($bestMcFg & 0x07));
            }
        }
    }

    // Pass 3: Serpentine Floyd-Steinberg error-diffusion dithering,
    // strictly honoring each cell's chosen mode (Hi-Res 8x16 or Multicolor 4x16).
    $bitmapBytes = str_repeat("\x00", 3840);
    $errStrength = 0.75; // Damped diffusion prevents bleeding across 8x16 cell boundaries

    for ($y = 0; $y < $h; $y++) {
        $cy = $y >> 4;
        $ry = $y & 15;
        $ltr = (($y & 1) === 0);
        $xStart = $ltr ? 0 : ($w - 1);
        $xEnd   = $ltr ? $w : -1;
        $xStep  = $ltr ? 1 : -1;

        for ($x = $xStart; $x !== $xEnd; $x += $xStep) {
            $cx = $x >> 3;
            $px = $x & 7;
            $cellIdx = $cy * 20 + $cx;
            $isMc = $cellModeMc[$cellIdx];
            $fg = $cellFg[$cellIdx];

            if (!$isMc) {
                // Hi-Res 1bpp pixel: [bg, fg]
                $oldR = max(0, min(255, (int)round($pixR[$y][$x])));
                $oldG = max(0, min(255, (int)round($pixG[$y][$x])));
                $oldB = max(0, min(255, (int)round($pixB[$y][$x])));

                $fgRgb = VIC20_PALETTE[$fg];
                $d0 = colorDistance($oldR, $oldG, $oldB, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
                $d1 = colorDistance($oldR, $oldG, $oldB, $fgRgb[0], $fgRgb[1], $fgRgb[2]);
                $bit = ($d1 < $d0) ? 1 : 0;

                if ($bit === 1) {
                    $bmpOff = ($cellIdx << 4) + $ry;
                    $bitmapBytes[$bmpOff] = chr(ord($bitmapBytes[$bmpOff]) | (1 << (7 - $px)));
                }

                $chosen = ($bit === 1) ? $fgRgb : $bgRgb;
                $er = max(-64.0, min(64.0, ($oldR - $chosen[0]) * $errStrength));
                $eg = max(-64.0, min(64.0, ($oldG - $chosen[1]) * $errStrength));
                $eb = max(-64.0, min(64.0, ($oldB - $chosen[2]) * $errStrength));

                diffuseError($pixR, $pixG, $pixB, $x, $y, $xStep, $w, $h, $er, $eg, $eb);
            } else {
                // Multicolor 2bpp pixel: only process once per 2-pixel pair (even x in LTR, odd x in RTL)
                $isFirstInPair = $ltr ? (($px & 1) === 0) : (($px & 1) === 1);
                if (!$isFirstInPair) {
                    continue;
                }

                $xPair = $ltr ? ($x + 1) : ($x - 1);
                $avgR = max(0, min(255, (int)round(($pixR[$y][$x] + $pixR[$y][$xPair]) * 0.5)));
                $avgG = max(0, min(255, (int)round(($pixG[$y][$x] + $pixG[$y][$xPair]) * 0.5)));
                $avgB = max(0, min(255, (int)round(($pixB[$y][$x] + $pixB[$y][$xPair]) * 0.5)));

                $pal = [$bgColor, $borderColor, $fg, $auxColor];
                $bestSlot = 0;
                $bestDist = PHP_INT_MAX;
                for ($s = 0; $s < 4; $s++) {
                    $p = VIC20_PALETTE[$pal[$s]];
                    $d = colorDistance($avgR, $avgG, $avgB, $p[0], $p[1], $p[2]);
                    if ($d < $bestDist) {
                        $bestDist = $d;
                        $bestSlot = $s;
                    }
                }

                $mcPx = $px >> 1; // 0..3
                $bmpOff = ($cellIdx << 4) + $ry;
                $shift = (3 - $mcPx) << 1;
                $bitmapBytes[$bmpOff] = chr(ord($bitmapBytes[$bmpOff]) | ($bestSlot << $shift));

                $chosen = VIC20_PALETTE[$pal[$bestSlot]];
                // Split pair quantization error across both pixels
                $er = max(-64.0, min(64.0, ($avgR - $chosen[0]) * $errStrength));
                $eg = max(-64.0, min(64.0, ($avgG - $chosen[1]) * $errStrength));
                $eb = max(-64.0, min(64.0, ($avgB - $chosen[2]) * $errStrength));

                diffuseError($pixR, $pixG, $pixB, $xPair, $y, $xStep, $w, $h, $er, $eg, $eb);
            }
        }
    }

    return [
        'bg'     => $bgColor,
        'border' => $borderColor,
        'aux'    => $auxColor,
        'bitmap' => $bitmapBytes,
        'color'  => $colorBytes,
    ];
}

/**
 * Diffuse Floyd-Steinberg error to neighboring pixels.
 */
function diffuseError(
    array &$pixR,
    array &$pixG,
    array &$pixB,
    int $x,
    int $y,
    int $xStep,
    int $w,
    int $h,
    float $er,
    float $eg,
    float $eb
): void {
    $nx = $x + $xStep;
    if ($nx >= 0 && $nx < $w) {
        $pixR[$y][$nx] += $er * 0.4375;
        $pixG[$y][$nx] += $eg * 0.4375;
        $pixB[$y][$nx] += $eb * 0.4375;
    }
    $ny = $y + 1;
    if ($ny < $h) {
        $pxPrev = $x - $xStep;
        if ($pxPrev >= 0 && $pxPrev < $w) {
            $pixR[$ny][$pxPrev] += $er * 0.1875;
            $pixG[$ny][$pxPrev] += $eg * 0.1875;
            $pixB[$ny][$pxPrev] += $eb * 0.1875;
        }
        $pixR[$ny][$x] += $er * 0.3125;
        $pixG[$ny][$x] += $eg * 0.3125;
        $pixB[$ny][$x] += $eb * 0.3125;
        if ($nx >= 0 && $nx < $w) {
            $pixR[$ny][$nx] += $er * 0.0625;
            $pixG[$ny][$nx] += $eg * 0.0625;
            $pixB[$ny][$nx] += $eb * 0.0625;
        }
    }
}

/**
 * Render the encoded VIC-20 Mixed Bitmap back to a 320x192 PNG for browser preview.
 *
 * @param array{bg: int, border: int, aux: int, bitmap: string, color: string} $v20
 */
function outputPreviewPng(array $v20): never
{
    $img = imagecreatetruecolor(320, 192);
    $colors = [];
    for ($i = 0; $i < 16; $i++) {
        $p = VIC20_PALETTE[$i];
        $colors[$i] = imagecolorallocate($img, $p[0], $p[1], $p[2]);
    }

    $bg  = $v20['bg'] & 0x0F;
    $brd = $v20['border'] & 0x07;
    $aux = $v20['aux'] & 0x0F;
    $bmp = $v20['bitmap'];
    $col = $v20['color'];

    for ($cy = 0; $cy < 12; $cy++) {
        for ($cx = 0; $cx < 20; $cx++) {
            $cellIdx = $cy * 20 + $cx;
            $cByte = ord($col[$cellIdx]);
            $isMc  = (($cByte & 0x08) !== 0);
            $fg    = $cByte & 0x07;
            $mcPal = [$bg, $brd, $fg, $aux];

            for ($ry = 0; $ry < 16; $ry++) {
                $byte = ord($bmp[($cellIdx << 4) + $ry]);
                $y = $cy * 16 + $ry;

                if (!$isMc) {
                    for ($px = 0; $px < 8; $px++) {
                        $bit = ($byte >> (7 - $px)) & 0x01;
                        $gdCol = $colors[$bit ? $fg : $bg];
                        $x2 = ($cx * 8 + $px) * 2;
                        imagesetpixel($img, $x2, $y, $gdCol);
                        imagesetpixel($img, $x2 + 1, $y, $gdCol);
                    }
                } else {
                    for ($px = 0; $px < 4; $px++) {
                        $slot = ($byte >> ((3 - $px) << 1)) & 0x03;
                        $gdCol = $colors[$mcPal[$slot]];
                        $x4 = ($cx * 4 + $px) * 4;
                        imagesetpixel($img, $x4, $y, $gdCol);
                        imagesetpixel($img, $x4 + 1, $y, $gdCol);
                        imagesetpixel($img, $x4 + 2, $y, $gdCol);
                        imagesetpixel($img, $x4 + 3, $y, $gdCol);
                    }
                }
            }
        }
    }

    header('Content-Type: image/png');
    header('Cache-Control: public, max-age=3600');
    imagepng($img);
    imagedestroy($img);
    exit;
}

// ============================================================================
// Main Request Entry Point
// ============================================================================

if (!function_exists('imagecreatefromstring')) {
    failRequest(500, 'PHP GD extension is required for VIC-20 image conversion.');
}

$rawImage = (string)($_GET['image'] ?? $_POST['image'] ?? '');
$imageUrl = resolveImageUrl($rawImage);
$jpgBytes = fetchImageBytes($imageUrl);

$srcImg = @imagecreatefromstring($jpgBytes);
if ($srcImg === false) {
    failRequest(422, 'Unable to decode image as a valid JPG.');
}

$v20 = convertToVic20Mixed($srcImg);
imagedestroy($srcImg);

// Optional browser preview mode (?preview=1)
if (!empty($_GET['preview'])) {
    outputPreviewPng($v20);
}

// Default: DimensioneY V20I binary stream (4,086 bytes)
// Note: bit 3 (0x08) of $900F MUST be 1 for normal (non-inverted) video on VIC-I!
$reg900F = (($v20['bg'] & 0x0F) << 4) | 0x08 | ($v20['border'] & 0x07);
$reg900E = (($v20['aux'] & 0x0F) << 4);

$payload = 'V20I'
         . chr($reg900F)
         . chr($reg900E)
         . $v20['bitmap']
         . $v20['color'];

header('Content-Type: application/octet-stream');
header('Content-Length: ' . strlen($payload));
header('Cache-Control: no-store');
echo $payload;

// Writes on logfile. If you don't specify which file, it has a globl default
function my_logtofile($what,$logfile=NULL) {
	global $root,$logfile_default;
	if (!$logfile) $logfile = $root.'/'.$logfile_default;

	// write to log file
	$fp = fopen($logfile, 'a+'); // append to end of content in log file
	if ($fp) {
		//chmod($logfile, 0777); // make sure file is writable
		$res = fwrite($fp, date('[Y-m-d H:i:s] ') . $what."\n");
		fclose($fp);
		return TRUE;
	} else {
		//echo "Cannot write on log: $logfile";
		return FALSE;
	}
}