<?php
declare(strict_types=1);

/**
 * getvic20image4.php
 *
 * Converts a remote (or same-server) JPG scene image into a Commodore VIC-20
 * Full Multicolor Bitmap (80x192, 4 fixed colors: Red, Blue, Green, Yellow,
 * dithered) suitable for direct display on a 24K-expanded VIC-20 in standard
 * 22-column mode via the DimensioneY VIC-20 Meatloaf client (program2.bas).
 *
 * Usage:
 *   GET getvic20image4.php?image=https://server.com/assets/scene.jpg
 *   GET getvic20image4.php?image=https://server.com/assets/scene.jpg&preview=1  (320x192 PNG preview)
 *
 * Binary Output Format (3,844 bytes, default):
 *   Offset  0..3    : 4-byte magic header "V204" (0x56, 0x32, 0x30, 0x34)
 *   Offset  4..3843 : 3,840 bytes Multicolor Bitmap ($1100..$1FFF): 240 cells (20x12) x 16 bytes
 *                     2-bit pixel slots:
 *                       00 = Red    (2, $900F bg = 2 << 4)
 *                       01 = Blue   (6, $900F border = 6, +8 normal -> $900F = 46)
 *                       10 = Green  (5, $9400 fg = $0D / 13)
 *                       11 = Yellow (7, $900E aux = $70 / 112)
 */

// Fixed 4-color VIC-20 palette mapped to 2-bit multicolor slots (00, 01, 10, 11)
const VIC20_4_PALETTE = [
    0 => [141, 62,  55],  // 00: Red    (VIC color 2)
    1 => [64,  49,  141], // 01: Blue   (VIC color 6)
    2 => [85,  160, 73],  // 10: Green  (VIC color 5)
    3 => [170, 185, 93],  // 11: Yellow (VIC color 7)
];

/**
 * Write a log entry to file (matching getvic20image.php).
 */
function my_logtofile($what, $logfile = NULL)
{
    global $root, $logfile_default;
    if (!$logfile) {
        $logfile = $root . '/' . $logfile_default;
    }

    $fp = fopen($logfile, 'a+');
    if ($fp) {
        fwrite($fp, date('[Y-m-d H:i:s] ') . $what . "\n");
        fclose($fp);
        return true;
    }
    return false;
}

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
    my_logtofile("vic20-4---", 'reqs.log');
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

    my_logtofile("Requested: $url", 'reqs.log');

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
            CURLOPT_USERAGENT       => 'DimensioneY-VIC20Image4Converter/1.0',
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
            'header'          => "User-Agent: DimensioneY-VIC20Image4Converter/1.0\r\n",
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
 * Convert a GD image resource into VIC-20 4-color Full Multicolor Bitmap (80x192).
 *
 * @param \GdImage $srcImg
 * @return string 3,840 bytes of bitmap data
 */
function convertToVic20Multicolor4(\GdImage $srcImg): string
{
    $w = 80;
    $h = 192;

    $srcW = imagesx($srcImg);
    $srcH = imagesy($srcImg);

    // Resample to 80x192 multicolor canvas (displays as 320x192 / ~4:3 on VIC-20 CRT).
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
            $dstH = max(1, (int)round(($w * 4) / $srcAspect));
            $dstX = 0;
            $dstY = (int)floor(($h - $dstH) / 2);
        } else {
            $dstH = $h;
            $dstW = max(1, (int)round(($h * $srcAspect) / 4));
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

    // Serpentine Floyd-Steinberg error-diffusion dithering across the 4 fixed colors
    $bitmapBytes = str_repeat("\x00", 3840);
    $errStrength = 0.85;

    for ($y = 0; $y < $h; $y++) {
        $cy = $y >> 4;
        $ry = $y & 15;
        $ltr = (($y & 1) === 0);
        $xStart = $ltr ? 0 : ($w - 1);
        $xEnd   = $ltr ? $w : -1;
        $xStep  = $ltr ? 1 : -1;

        for ($x = $xStart; $x !== $xEnd; $x += $xStep) {
            $cx = $x >> 2;
            $px = $x & 3;
            $cellIdx = $cy * 20 + $cx;

            $oldR = max(0, min(255, (int)round($pixR[$y][$x])));
            $oldG = max(0, min(255, (int)round($pixG[$y][$x])));
            $oldB = max(0, min(255, (int)round($pixB[$y][$x])));

            $bestSlot = 0;
            $bestDist = PHP_INT_MAX;
            for ($s = 0; $s < 4; $s++) {
                $p = VIC20_4_PALETTE[$s];
                $d = colorDistance($oldR, $oldG, $oldB, $p[0], $p[1], $p[2]);
                if ($d < $bestDist) {
                    $bestDist = $d;
                    $bestSlot = $s;
                }
            }

            $bmpOff = ($cellIdx << 4) + $ry;
            $shift = (3 - $px) << 1;
            $bitmapBytes[$bmpOff] = chr(ord($bitmapBytes[$bmpOff]) | ($bestSlot << $shift));

            $chosen = VIC20_4_PALETTE[$bestSlot];
            $er = max(-64.0, min(64.0, ($oldR - $chosen[0]) * $errStrength));
            $eg = max(-64.0, min(64.0, ($oldG - $chosen[1]) * $errStrength));
            $eb = max(-64.0, min(64.0, ($oldB - $chosen[2]) * $errStrength));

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

    return $bitmapBytes;
}

/**
 * Render the encoded VIC-20 4-color Multicolor Bitmap back to a 320x192 PNG for browser preview.
 */
function outputPreviewPng(string $bmp): never
{
    $img = imagecreatetruecolor(320, 192);
    $colors = [];
    for ($i = 0; $i < 4; $i++) {
        $p = VIC20_4_PALETTE[$i];
        $colors[$i] = imagecolorallocate($img, $p[0], $p[1], $p[2]);
    }

    for ($cy = 0; $cy < 12; $cy++) {
        for ($cx = 0; $cx < 20; $cx++) {
            $cellIdx = $cy * 20 + $cx;
            for ($ry = 0; $ry < 16; $ry++) {
                $byte = ord($bmp[($cellIdx << 4) + $ry]);
                $y = $cy * 16 + $ry;
                for ($px = 0; $px < 4; $px++) {
                    $slot = ($byte >> ((3 - $px) << 1)) & 0x03;
                    $gdCol = $colors[$slot];
                    $x4 = ($cx * 4 + $px) * 4;
                    imagesetpixel($img, $x4, $y, $gdCol);
                    imagesetpixel($img, $x4 + 1, $y, $gdCol);
                    imagesetpixel($img, $x4 + 2, $y, $gdCol);
                    imagesetpixel($img, $x4 + 3, $y, $gdCol);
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

$bitmap = convertToVic20Multicolor4($srcImg);
imagedestroy($srcImg);

// Optional browser preview mode (?preview=1)
if (!empty($_GET['preview'])) {
    outputPreviewPng($bitmap);
}

// Default: DimensioneY V204 binary stream (3,844 bytes)
$payload = 'V204' . $bitmap;

header('Content-Type: application/octet-stream');
header('Content-Length: ' . strlen($payload));
header('Cache-Control: no-store');
echo $payload;
