<?php
declare(strict_types=1);

/**
 * getc64image.php
 *
 * Converts a remote (or same-server) JPG scene image into a Commodore 64
 * Multicolor Bitmap (160x200, 16 colors, dithered) suitable for direct display
 * by the DimensioneY C64 Meatloaf client (program2.bas).
 *
 * Usage:
 *   GET getc64image.php?image=https://server.com/assets/scene.jpg
 *   GET getc64image.php?image=https://server.com/assets/scene.jpg&preview=1  (320x200 PNG preview)
 *
 * Binary Output Format (10,005 bytes, default):
 *   Offset     0..3     : 4-byte magic header "C64I" (0x43, 0x36, 0x34, 0x49)
 *   Offset     4        : 1-byte global background color ($D021, 0..15)
 *   Offset     5..8004  : 8,000 bytes C64 Multicolor Bitmap RAM ($E000..$FF3F)
 *   Offset  8005..9004  : 1,000 bytes C64 Screen RAM ($C000..$C3E7): high nibble=c1 (01), low nibble=c2 (10)
 *   Offset  9005..10004 : 1,000 bytes C64 Color RAM ($D800..$DBE7): low nibble=c3 (11)
 */

// Authentic C64 16-color palette (Colodore / Pepto PAL RGB)
const C64_PALETTE = [
    0  => [0,   0,   0],   // Black
    1  => [255, 255, 255], // White
    2  => [129, 51,  56],  // Red
    3  => [117, 206, 200], // Cyan
    4  => [142, 60,  151], // Purple
    5  => [86,  172, 77],  // Green
    6  => [46,  44,  155], // Blue
    7  => [237, 241, 113], // Yellow
    8  => [142, 80,  41],  // Orange
    9  => [85,  56,  0],   // Brown
    10 => [196, 108, 113], // Light Red
    11 => [74,  74,  74],  // Dark Grey
    12 => [123, 123, 123], // Medium Grey
    13 => [169, 255, 159], // Light Green
    14 => [112, 109, 235], // Light Blue
    15 => [178, 178, 178], // Light Grey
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
	my_logtofile("c64---",'reqs.log');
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
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_USERAGENT      => 'DimensioneY-C64ImageConverter/1.0',
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$data, &$aborted, $maxBytes): int {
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
            'header'          => "User-Agent: DimensioneY-C64ImageConverter/1.0\r\n",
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
 * Find the closest C64 palette index (0..15) for an RGB triplet.
 */
function nearestC64Color(int $r, int $g, int $b): int
{
    $bestIdx = 0;
    $bestDist = PHP_INT_MAX;
    for ($i = 0; $i < 16; $i++) {
        $p = C64_PALETTE[$i];
        $d = colorDistance($r, $g, $b, $p[0], $p[1], $p[2]);
        if ($d < $bestDist) {
            $bestDist = $d;
            $bestIdx = $i;
        }
    }
    return $bestIdx;
}

/**
 * Convert a GD image resource into C64 Multicolor Bitmap data:
 *   ['bg' => int, 'bitmap' => string(8000), 'screen' => string(1000), 'color' => string(1000)]
 *
 * @param \GdImage $srcImg
 * @return array{bg: int, bitmap: string, screen: string, color: string}
 */
function convertToC64Multicolor(\GdImage $srcImg): array
{
    $w = 160;
    $h = 200;

    $srcW = imagesx($srcImg);
    $srcH = imagesy($srcImg);

    // Resample to 160x200 multicolor canvas (displays as 320x200 / 4:3 on C64 CRT).
    // Standard landscape images (aspect 1.0..2.0) fill the full canvas;
    // extreme portrait or ultra-wide images are letterboxed cleanly with black.
    $canvas = imagecreatetruecolor($w, $h);
    $black = imagecolorallocate($canvas, 0, 0, 0);
    imagefill($canvas, 0, 0, $black);

    $srcAspect = ($srcH > 0) ? ($srcW / $srcH) : 1.6;
    if ($srcAspect >= 1.0 && $srcAspect <= 2.0) {
        $dstX = 0;
        $dstY = 0;
        $dstW = $w;
        $dstH = $h;
    } else {
        // Effective display canvas is 320x200 (ratio 1.6)
        $displayAspect = 1.6;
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
    // which C64 colors are most needed in each 4x8 character cell.
    // This helps smooth gradients recruit a second dithering color into the cell palette.
    $cellVotes = array_fill(0, 1000, []);
    $globalCellPresence = array_fill(0, 16, 0);
    $globalPixelCount   = array_fill(0, 16, 0);

    for ($cy = 0; $cy < 25; $cy++) {
        $y0 = $cy * 8;
        for ($cx = 0; $cx < 40; $cx++) {
            $x0 = $cx * 4;
            $cellIdx = $cy * 40 + $cx;
            $votes = [];
            $seen = [];

            for ($ry = 0; $ry < 8; $ry++) {
                $y = $y0 + $ry;
                $bRow = BAYER_4X4[$ry & 3];
                for ($px = 0; $px < 4; $px++) {
                    $x = $x0 + $px;
                    $d = $bRow[$px & 3] * 3.0; // +/- 22.5 ordered dither amplitude
                    $r = max(0, min(255, (int)round($pixR[$y][$x] + $d)));
                    $g = max(0, min(255, (int)round($pixG[$y][$x] + $d)));
                    $b = max(0, min(255, (int)round($pixB[$y][$x] + $d)));
                    $c = nearestC64Color($r, $g, $b);
                    $votes[$c] = ($votes[$c] ?? 0) + 1;
                    $seen[$c] = true;
                    $globalPixelCount[$c]++;
                }
            }

            $cellVotes[$cellIdx] = $votes;
            foreach ($seen as $c => $_) {
                $globalCellPresence[$c]++;
            }
        }
    }

    // Choose optimal global background color ($D021):
    // Score favors colors appearing in the most cells (maximizing free slot utility).
    $bgColor = 0;
    $bestBgScore = -1;
    for ($c = 0; $c < 16; $c++) {
        $score = $globalCellPresence[$c] * 16 + $globalPixelCount[$c];
        if ($score > $bestBgScore) {
            $bestBgScore = $score;
            $bgColor = $c;
        }
    }

    // Pass 2: Pick up to 3 cell-local colors (c1, c2, c3) for each of the 1,000 cells.
    $cellPalettes = [];
    $screenBytes = str_repeat("\x00", 1000);
    $colorBytes  = str_repeat("\x00", 1000);

    for ($cellIdx = 0; $cellIdx < 1000; $cellIdx++) {
        $votes = $cellVotes[$cellIdx];
        unset($votes[$bgColor]);
        arsort($votes);
        $top = array_keys($votes);

        $c1 = $top[0] ?? $bgColor;
        $c2 = $top[1] ?? $c1;
        $c3 = $top[2] ?? $c2;

        $cellPalettes[$cellIdx] = [$bgColor, $c1, $c2, $c3];
        $screenBytes[$cellIdx] = chr((($c1 & 0x0F) << 4) | ($c2 & 0x0F));
        $colorBytes[$cellIdx]  = chr($c3 & 0x0F);
    }

    // Pass 3: Serpentine Floyd-Steinberg error-diffusion dithering,
    // constrained strictly to each cell's 4 legal colors [bg, c1, c2, c3].
    $bitmapBytes = str_repeat("\x00", 8000);
    $errStrength = 0.75; // Damped diffusion prevents bleeding across 4x8 cell boundaries

    for ($y = 0; $y < $h; $y++) {
        $cy = $y >> 3;
        $ry = $y & 7;
        $ltr = (($y & 1) === 0);
        $xStart = $ltr ? 0 : ($w - 1);
        $xEnd   = $ltr ? $w : -1;
        $xStep  = $ltr ? 1 : -1;

        for ($x = $xStart; $x !== $xEnd; $x += $xStep) {
            $cx = $x >> 2;
            $px = $x & 3;
            $cellIdx = $cy * 40 + $cx;
            $pal = $cellPalettes[$cellIdx];

            $oldR = max(0, min(255, (int)round($pixR[$y][$x])));
            $oldG = max(0, min(255, (int)round($pixG[$y][$x])));
            $oldB = max(0, min(255, (int)round($pixB[$y][$x])));

            // Pick best among the 4 legal colors for this cell
            $bestSlot = 0;
            $bestDist = PHP_INT_MAX;
            for ($s = 0; $s < 4; $s++) {
                $p = C64_PALETTE[$pal[$s]];
                $d = colorDistance($oldR, $oldG, $oldB, $p[0], $p[1], $p[2]);
                if ($d < $bestDist) {
                    $bestDist = $d;
                    $bestSlot = $s;
                }
            }

            // Pack 2-bit pixel value into bitmap byte (MSB first)
            $bmpOff = ($cellIdx << 3) + $ry;
            $shift = (3 - $px) << 1;
            $bitmapBytes[$bmpOff] = chr(ord($bitmapBytes[$bmpOff]) | ($bestSlot << $shift));

            // Quantization error (clamped to avoid runaway artifacts across cell edges)
            $chosen = C64_PALETTE[$pal[$bestSlot]];
            $er = max(-64.0, min(64.0, ($oldR - $chosen[0]) * $errStrength));
            $eg = max(-64.0, min(64.0, ($oldG - $chosen[1]) * $errStrength));
            $eb = max(-64.0, min(64.0, ($oldB - $chosen[2]) * $errStrength));

            // Diffuse error to neighboring pixels (Floyd-Steinberg weights: 7, 3, 5, 1 / 16)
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
    }

    return [
        'bg'     => $bgColor,
        'bitmap' => $bitmapBytes,
        'screen' => $screenBytes,
        'color'  => $colorBytes,
    ];
}

/**
 * Render the encoded C64 Multicolor Bitmap back to a 320x200 PNG for browser preview.
 *
 * @param array{bg: int, bitmap: string, screen: string, color: string} $c64
 */
function outputPreviewPng(array $c64): never
{
    $img = imagecreatetruecolor(320, 200);
    $colors = [];
    for ($i = 0; $i < 16; $i++) {
        $p = C64_PALETTE[$i];
        $colors[$i] = imagecolorallocate($img, $p[0], $p[1], $p[2]);
    }

    $bg = $c64['bg'] & 0x0F;
    $bmp = $c64['bitmap'];
    $scr = $c64['screen'];
    $col = $c64['color'];

    for ($cy = 0; $cy < 25; $cy++) {
        for ($cx = 0; $cx < 40; $cx++) {
            $cellIdx = $cy * 40 + $cx;
            $sByte = ord($scr[$cellIdx]);
            $cByte = ord($col[$cellIdx]);
            $cellColors = [
                $bg,
                ($sByte >> 4) & 0x0F,
                $sByte & 0x0F,
                $cByte & 0x0F,
            ];

            for ($ry = 0; $ry < 8; $ry++) {
                $byte = ord($bmp[($cellIdx << 3) + $ry]);
                $y = $cy * 8 + $ry;
                for ($px = 0; $px < 4; $px++) {
                    $slot = ($byte >> ((3 - $px) << 1)) & 0x03;
                    $gdCol = $colors[$cellColors[$slot]];
                    $x2 = ($cx * 4 + $px) * 2;
                    imagesetpixel($img, $x2, $y, $gdCol);
                    imagesetpixel($img, $x2 + 1, $y, $gdCol);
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
    failRequest(500, 'PHP GD extension is required for C64 image conversion.');
}

$rawImage = (string)($_GET['image'] ?? $_POST['image'] ?? '');
$imageUrl = resolveImageUrl($rawImage);
$jpgBytes = fetchImageBytes($imageUrl);

$srcImg = @imagecreatefromstring($jpgBytes);
if ($srcImg === false) {
    failRequest(422, 'Unable to decode image as a valid JPG.');
}

$c64 = convertToC64Multicolor($srcImg);
imagedestroy($srcImg);

// Optional browser preview mode (?preview=1)
if (!empty($_GET['preview'])) {
    outputPreviewPng($c64);
}

// Optional standard Koala (.koa) output (?format=koa -> 10,003 bytes with $6000 load header)
if (strtolower((string)($_GET['format'] ?? '')) === 'koa') {
    $payload = "\x00\x60" . $c64['bitmap'] . $c64['screen'] . $c64['color'] . chr($c64['bg'] & 0x0F);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . strlen($payload));
    header('Cache-Control: no-store');
    echo $payload;
    exit;
}

// Default: DimensioneY C64I binary stream (10,005 bytes)
$payload = 'C64I'
         . chr($c64['bg'] & 0x0F)
         . $c64['bitmap']
         . $c64['screen']
         . $c64['color'];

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