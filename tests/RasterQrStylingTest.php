<?php
declare(strict_types=1);

/**
 * Automated CLI regression tests for Qrcode::applyRasterStyling and raster QR rendering.
 *
 * Usage: php tests/RasterQrStylingTest.php
 */

$repoRoot = dirname(__DIR__);
$autoloadPaths = [
    $repoRoot . '/vendor/autoload.php',
    $repoRoot . '/src/vendor/autoload.php',
];
$autoloadLoaded = false;
foreach ($autoloadPaths as $path) {
    if (file_exists($path)) {
        require_once $path;
        $autoloadLoaded = true;
        break;
    }
}
if (!$autoloadLoaded) {
    fwrite(STDERR, "ERROR: Composer autoloader not found. Run composer install first.\n");
    exit(1);
}

chdir($repoRoot . '/src');
require_once $repoRoot . '/src/lib/Qrcode/Qrcode-endroid.php';

use Endroid\QrCode\QrCode as EndroidQrCode;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $message): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$message}\n");
    }
}

function rgbAt($im, int $x, int $y): array {
    $rgb = imagecolorat($im, $x, $y);
    return [
        'r' => ($rgb >> 16) & 0xFF,
        'g' => ($rgb >> 8) & 0xFF,
        'b' => $rgb & 0xFF,
    ];
}

function colorDist(array $a, array $b): int {
    return max(abs($a['r'] - $b['r']), abs($a['g'] - $b['g']), abs($a['b'] - $b['b']));
}

function renderBaseQr(
    int $size = 300,
    RoundBlockSizeMode $mode = RoundBlockSizeMode::Margin,
    Color $fg = new Color(0, 0, 0),
    Color $bg = new Color(255, 255, 255),
    string $data = 'https://example.com/qr-regression-test'
) {
    $writer = new PngWriter();
    $qr = new EndroidQrCode(
        data: $data,
        encoding: new Encoding('UTF-8'),
        errorCorrectionLevel: ErrorCorrectionLevel::High,
        size: $size,
        margin: 10,
        roundBlockSizeMode: $mode,
        foregroundColor: $fg,
        backgroundColor: $bg
    );
    $writerOptions = defined(PngWriter::class . '::WRITER_OPTION_NUMBER_OF_COLORS')
        ? [PngWriter::WRITER_OPTION_NUMBER_OF_COLORS => null]
        : [];
    $raw = imagecreatefromstring($writer->write($qr, options: $writerOptions)->getString());
    $w = imagesx($raw);
    $h = imagesy($raw);
    $im = imagecreatetruecolor($w, $h);
    imagecopy($im, $raw, 0, 0, 0, 0, $w, $h);
    imagedestroy($raw);
    return $im;
}

function findBounds($im): array {
    $w = imagesx($im);
    $h = imagesy($im);
    $minX = $w; $maxX = 0; $minY = $h; $maxY = 0;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            if (((imagecolorat($im, $x, $y) >> 16) & 0xFF) < 128) {
                if ($x < $minX) $minX = $x;
                if ($x > $maxX) $maxX = $x;
                if ($y < $minY) $minY = $y;
                if ($y > $maxY) $maxY = $y;
            }
        }
    }
    $eyeRun = 0;
    for ($x = $minX; $x <= $maxX; $x++) {
        if (((imagecolorat($im, $x, $minY) >> 16) & 0xFF) < 128) {
            $eyeRun++;
        } else {
            break;
        }
    }
    $moduleSize = $eyeRun / 7.0;
    $N = max(21, (int)round(($maxX - $minX + 1) / $moduleSize));
    return [$minX, $minY, $maxX, $maxY, $moduleSize, $N];
}

function defaultOptions(array $overrides = []): array {
    return array_merge([
        'foreground' => '1a2b3c',
        'background' => 'f0f4f8',
        'roundBlock' => 'margin',
        'gradientType' => 'none',
        'gradientColor' => '007bff',
        'gradientAngle' => 45,
        'gradientBalance' => 50,
        'eyeOuter' => '',
        'eyeInner' => '',
        'logoScale' => 0.20,
        'logoShape' => 'circle',
    ], $overrides);
}

$qrcode = new Qrcode('static');
$apply = new ReflectionMethod(Qrcode::class, 'applyRasterStyling');
$apply->setAccessible(true);

// 1. Solid square parity & exact color matching
{
    $base = renderBaseQr(300, RoundBlockSizeMode::Margin);
    [$minX, $minY, $maxX, $maxY, $moduleSize, $N] = findBounds($base);
    $fgExpected = ['r' => 0x1a, 'g' => 0x2b, 'b' => 0x3c];
    $bgExpected = ['r' => 0xf0, 'g' => 0xf4, 'b' => 0xf8];

    $styled = $apply->invoke($qrcode, $base, defaultOptions(), null);
    assertTrue(colorDist(rgbAt($styled, 0, 0), $bgExpected) === 0, 'Solid square top-left margin should match background');
    assertTrue(colorDist(rgbAt($styled, $minX + 2, $minY + 2), $fgExpected) === 0, 'Solid square top-left finder outer should match foreground');
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 1.5 * $moduleSize), (int)round($minY + 1.5 * $moduleSize)), $bgExpected) === 0, 'Solid square finder white ring should match background');
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 3.5 * $moduleSize), (int)round($minY + 3.5 * $moduleSize)), $fgExpected) === 0, 'Solid square finder inner should match foreground');

    // Direct Endroid color fast path parity
    $direct = renderBaseQr(300, RoundBlockSizeMode::Margin, new Color(0x1a, 0x2b, 0x3c), new Color(0xf0, 0xf4, 0xf8));
    $w = imagesx($styled);
    $h = imagesy($styled);
    assertTrue($w === imagesx($direct) && $h === imagesy($direct), 'Direct Endroid dimensions should match styled dimensions');
    $mismatches = 0;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            if (imagecolorat($styled, $x, $y) !== imagecolorat($direct, $x, $y)) {
                $mismatches++;
            }
        }
    }
    assertTrue($mismatches === 0, "Solid square styled output should match direct Endroid output pixel-for-pixel (mismatches={$mismatches})");
    imagedestroy($styled);
    imagedestroy($direct);
}

// 2. Seamless square module tiling across margin, none, enlarge (and shrink as dots)
foreach ([
    'margin' => RoundBlockSizeMode::Margin,
    'none' => RoundBlockSizeMode::None,
    'enlarge' => RoundBlockSizeMode::Enlarge,
] as $modeName => $modeEnum) {
    foreach ([300, 333, 600] as $sz) {
        $base = renderBaseQr($sz, $modeEnum);
        [$minX, $minY, $maxX, $maxY, $moduleSize, $N] = findBounds($base);
        $fgExpected = ['r' => 0x11, 'g' => 0x22, 'b' => 0x33];
        $bgExpected = ['r' => 0xff, 'g' => 0xff, 'b' => 0xff];

        $styled = $apply->invoke($qrcode, $base, defaultOptions([
            'foreground' => '112233',
            'background' => 'ffffff',
            'roundBlock' => $modeName,
        ]), null);

        // Top finder bar spans 7 consecutive dark modules horizontally at row 0.
        // Verify ZERO background-colored 1px gaps along its entire width.
        $cellW = ($maxX - $minX + 1) / $N;
        $cellH = ($maxY - $minY + 1) / $N;
        $barY = $minY + (int)floor($cellH * 0.5);
        $barXEnd = $minX + (int)round(7 * $cellW) - 1;
        $gapPixels = 0;
        for ($x = $minX; $x <= $barXEnd; $x++) {
            if (colorDist(rgbAt($styled, $x, $barY), $fgExpected) > 0) {
                $gapPixels++;
            }
        }
        assertTrue($gapPixels === 0, "Square mode '{$modeName}' at {$sz}px must have 0 gap pixels across top finder bar (found {$gapPixels})");

        // Left finder bar spans 7 consecutive dark modules vertically at col 0.
        $barX = $minX + (int)floor($cellW * 0.5);
        $barYEnd = $minY + (int)round(7 * $cellH) - 1;
        $vGapPixels = 0;
        for ($y = $minY; $y <= $barYEnd; $y++) {
            if (colorDist(rgbAt($styled, $barX, $y), $fgExpected) > 0) {
                $vGapPixels++;
            }
        }
        assertTrue($vGapPixels === 0, "Square mode '{$modeName}' at {$sz}px must have 0 vertical gap pixels across left finder bar (found {$vGapPixels})");

        imagedestroy($styled);
    }
}

// Shrink mode (renders as dots)
{
    $base = renderBaseQr(300, RoundBlockSizeMode::Shrink);
    [$minX, $minY, $maxX, $maxY, $moduleSize, $N] = findBounds($base);
    $fgExpected = ['r' => 0x1a, 'g' => 0x2b, 'b' => 0x3c];
    $bgExpected = ['r' => 0xf0, 'g' => 0xf4, 'b' => 0xf8];
    $styled = $apply->invoke($qrcode, $base, defaultOptions(['roundBlock' => 'shrink']), null);
    assertTrue(colorDist(rgbAt($styled, 0, 0), $bgExpected) === 0, 'Shrink/dots margin should match background');
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 0.5 * $moduleSize), (int)round($minY + 0.5 * $moduleSize)), $fgExpected) === 0, 'Shrink/dots module center should match foreground');
    imagedestroy($styled);
}

// 3. Linear & radial gradient parity + custom eyes
foreach (['linear', 'radial'] as $gradType) {
    $base = renderBaseQr(400, RoundBlockSizeMode::Margin);
    [$minX, $minY, $maxX, $maxY, $moduleSize, $N] = findBounds($base);
    $bgExpected = ['r' => 0xff, 'g' => 0xff, 'b' => 0xff];
    $eyeOuterExpected = ['r' => 0xcc, 'g' => 0x00, 'b' => 0x00];
    $eyeInnerExpected = ['r' => 0x00, 'g' => 0x88, 'b' => 0x00];

    $styled = $apply->invoke($qrcode, $base, defaultOptions([
        'foreground' => '0000ff',
        'background' => 'ffffff',
        'gradientType' => $gradType,
        'gradientColor' => 'ff0000',
        'gradientAngle' => 0,
        'gradientBalance' => 50,
        'eyeOuter' => 'cc0000',
        'eyeInner' => '008800',
    ]), null);

    // Margin must stay pure background
    assertTrue(colorDist(rgbAt($styled, 2, 2), $bgExpected) === 0, "{$gradType} gradient top-left margin should be background");
    assertTrue(colorDist(rgbAt($styled, imagesx($styled) - 3, imagesy($styled) - 3), $bgExpected) === 0, "{$gradType} gradient bottom-right margin should be background");

    // Custom eyes must be exact eye colors
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 0.5 * $moduleSize), (int)round($minY + 0.5 * $moduleSize)), $eyeOuterExpected) === 0, "{$gradType} gradient outer eye should be custom eyeOuter color");
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 3.5 * $moduleSize), (int)round($minY + 3.5 * $moduleSize)), $eyeInnerExpected) === 0, "{$gradType} gradient inner eye should be custom eyeInner color");

    // White ring inside finder must be pure background
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 1.5 * $moduleSize), (int)round($minY + 1.5 * $moduleSize)), $bgExpected) === 0, "{$gradType} gradient light module should be background");

    // Verify gradient varies across body dark modules (not flat solid color)
    $bodyColors = [];
    for ($r = 8; $r < $N - 8; $r++) {
        for ($c = 8; $c < $N - 8; $c++) {
            $px = (int)round($minX + ($c + 0.5) * $moduleSize);
            $py = (int)round($minY + ($r + 0.5) * $moduleSize);
            $col = rgbAt($styled, $px, $py);
            if (colorDist($col, $bgExpected) > 20) {
                $bodyColors[] = sprintf('%02x%02x%02x', $col['r'], $col['g'], $col['b']);
            }
        }
    }
    assertTrue(count(array_unique($bodyColors)) > 5, "{$gradType} gradient should produce smooth varying colors across body modules");
    imagedestroy($styled);
}

// 4. Dots and rounded modes with custom eyes and gradients
foreach (['dots', 'rounded'] as $shape) {
    $base = renderBaseQr(400, RoundBlockSizeMode::Margin);
    [$minX, $minY, $maxX, $maxY, $moduleSize, $N] = findBounds($base);
    $eyeOuterExpected = ['r' => 0xcc, 'g' => 0x00, 'b' => 0x00];
    $eyeInnerExpected = ['r' => 0x00, 'g' => 0x88, 'b' => 0x00];
    $bgExpected = ['r' => 0xff, 'g' => 0xff, 'b' => 0xff];

    $styled = $apply->invoke($qrcode, $base, defaultOptions([
        'foreground' => '003366',
        'background' => 'ffffff',
        'roundBlock' => $shape,
        'gradientType' => 'linear',
        'gradientColor' => 'ff6600',
        'eyeOuter' => 'cc0000',
        'eyeInner' => '008800',
    ]), null);

    assertTrue(colorDist(rgbAt($styled, 2, 2), $bgExpected) === 0, "{$shape} mode margin should be background");
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 0.5 * $moduleSize), (int)round($minY + 0.5 * $moduleSize)), $eyeOuterExpected) === 0, "{$shape} mode outer eye should match eyeOuter");
    assertTrue(colorDist(rgbAt($styled, (int)round($minX + 3.5 * $moduleSize), (int)round($minY + 3.5 * $moduleSize)), $eyeInnerExpected) === 0, "{$shape} mode inner eye should match eyeInner");
    imagedestroy($styled);
}

// 5. Light foreground on dark background with logo and punchout shapes
$tmpDir = sys_get_temp_dir() . '/qr_raster_test_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0755, true);

// Create a solid bright green 64x64 PNG logo
$validLogoPath = $tmpDir . '/logo.png';
$logoIm = imagecreatetruecolor(64, 64);
imagefilledrectangle($logoIm, 0, 0, 63, 63, imagecolorallocate($logoIm, 0, 220, 0));
imagepng($logoIm, $validLogoPath);
imagedestroy($logoIm);

foreach (['circle', 'square', 'rounded', 'none'] as $logoShape) {
    $base = renderBaseQr(400, RoundBlockSizeMode::Margin);
    [$minX, $minY, $maxX, $maxY, $moduleSize, $N] = findBounds($base);
    $fgExpected = ['r' => 0xff, 'g' => 0xff, 'b' => 0xff];
    $bgExpected = ['r' => 0x11, 'g' => 0x11, 'b' => 0x11];
    $logoExpected = ['r' => 0x00, 'g' => 0xdc, 'b' => 0x00];

    $styled = $apply->invoke($qrcode, $base, defaultOptions([
        'foreground' => 'ffffff',
        'background' => '111111',
        'logoScale' => 0.20,
        'logoShape' => $logoShape,
    ]), $validLogoPath);

    $cx = (int)round(imagesx($styled) / 2);
    $cy = (int)round(imagesy($styled) / 2);
    assertTrue(colorDist(rgbAt($styled, 2, 2), $bgExpected) === 0, "Light-on-dark ({$logoShape}) margin should be dark background");
    assertTrue(colorDist(rgbAt($styled, $minX + 2, $minY + 2), $fgExpected) === 0, "Light-on-dark ({$logoShape}) finder module should be light foreground");
    assertTrue(colorDist(rgbAt($styled, $cx, $cy), $logoExpected) <= 2, "Light-on-dark ({$logoShape}) center should contain composited logo");

    if ($logoShape !== 'none') {
        $logoHalf = (int)round(imagesx($styled) * 0.20 / 2);
        $punchoutX = $cx + $logoHalf + 3;
        assertTrue(colorDist(rgbAt($styled, $punchoutX, $cy), $bgExpected) === 0, "Light-on-dark ({$logoShape}) punchout padding should be dark background");
    }
    imagedestroy($styled);
}

// 6. Blank image fallback ($foundDark === false)
{
    $blank = imagecreatetruecolor(200, 200);
    imagefilledrectangle($blank, 0, 0, 199, 199, imagecolorallocate($blank, 255, 255, 255));
    $bgExpected = ['r' => 0x22, 'g' => 0x33, 'b' => 0x44];

    $styled = $apply->invoke($qrcode, $blank, defaultOptions([
        'foreground' => 'ffffff',
        'background' => '223344',
    ]), null);

    $allBg = true;
    for ($y = 0; $y < 200; $y += 10) {
        for ($x = 0; $x < 200; $x += 10) {
            if (colorDist(rgbAt($styled, $x, $y), $bgExpected) !== 0) {
                $allBg = false;
                break 2;
            }
        }
    }
    assertTrue($allBg, 'Blank canvas fallback should fill entire canvas with background color');
    imagedestroy($styled);

    // Blank image with logo
    $blank2 = imagecreatetruecolor(200, 200);
    imagefilledrectangle($blank2, 0, 0, 199, 199, imagecolorallocate($blank2, 255, 255, 255));
    $styled2 = $apply->invoke($qrcode, $blank2, defaultOptions([
        'foreground' => 'ffffff',
        'background' => '223344',
    ]), $validLogoPath);
    assertTrue(colorDist(rgbAt($styled2, 2, 2), $bgExpected) === 0, 'Blank canvas with logo should fill background');
    assertTrue(colorDist(rgbAt($styled2, 100, 100), ['r' => 0, 'g' => 220, 'b' => 0]) <= 2, 'Blank canvas with logo should still composite logo');
    imagedestroy($styled2);
}

// 7. Logo SVG fallback error & >2000px dimension guard
{
    $svgPath = $tmpDir . '/no_png_companion.svg';
    file_put_contents($svgPath, '<svg xmlns="http://www.w3.org/2000/svg" width="50" height="50"><rect width="50" height="50" fill="red"/></svg>');
    if (!extension_loaded('imagick')) {
        $base = renderBaseQr(300, RoundBlockSizeMode::Margin);
        $threw = false;
        try {
            $apply->invoke($qrcode, $base, defaultOptions(), $svgPath);
        } catch (RuntimeException $e) {
            $threw = str_contains($e->getMessage(), 'cannot be rendered for raster output');
        }
        assertTrue($threw, 'SVG logo without companion PNG or Imagick should throw RuntimeException');
        imagedestroy($base);
    }

    // Oversized >2000px logo must throw RuntimeException BEFORE carving any center cutout
    $hugeLogoPath = $tmpDir . '/huge_logo.png';
    $hugeIm = imagecreatetruecolor(2001, 50);
    imagefilledrectangle($hugeIm, 0, 0, 2000, 49, imagecolorallocate($hugeIm, 255, 0, 255));
    imagepng($hugeIm, $hugeLogoPath);
    imagedestroy($hugeIm);

    $baseControl = renderBaseQr(300, RoundBlockSizeMode::Margin);
    $styledControl = $apply->invoke($qrcode, $baseControl, defaultOptions([
        'foreground' => '000000',
        'background' => 'ffffff',
        'logoShape' => 'square',
    ]), null);

    $base = renderBaseQr(300, RoundBlockSizeMode::Margin);
    $hugeThrew = false;
    try {
        $apply->invoke($qrcode, $base, defaultOptions([
            'foreground' => '000000',
            'background' => 'ffffff',
            'logoShape' => 'square',
        ]), $hugeLogoPath);
    } catch (RuntimeException $e) {
        $hugeThrew = str_contains($e->getMessage(), 'exceed the maximum allowed limit');
    }
    assertTrue($hugeThrew, 'Logo exceeding 2000px dimension limit must throw RuntimeException');

    // Verify no center punchout was carved into $base (pixels must match no-logo styled control)
    $centerMatchesControl = true;
    $cx = (int)round(imagesx($base) / 2);
    $cy = (int)round(imagesy($base) / 2);
    for ($dy = -20; $dy <= 20; $dy += 4) {
        for ($dx = -20; $dx <= 20; $dx += 4) {
            if (colorDist(rgbAt($base, $cx + $dx, $cy + $dy), rgbAt($styledControl, $cx + $dx, $cy + $dy)) !== 0) {
                $centerMatchesControl = false;
                break 2;
            }
        }
    }
    assertTrue($centerMatchesControl, 'Oversized logo failure must not carve an empty center cutout into QR');
    imagedestroy($base);

    // Corrupt/unreadable logo must also throw RuntimeException BEFORE carving any center cutout
    $corruptLogoPath = $tmpDir . '/corrupt_logo.png';
    file_put_contents($corruptLogoPath, 'not-a-valid-png-file');

    $baseCorrupt = renderBaseQr(300, RoundBlockSizeMode::Margin);
    $corruptThrew = false;
    try {
        $apply->invoke($qrcode, $baseCorrupt, defaultOptions([
            'foreground' => '000000',
            'background' => 'ffffff',
            'logoShape' => 'circle',
        ]), $corruptLogoPath);
    } catch (RuntimeException $e) {
        $corruptThrew = str_contains($e->getMessage(), 'invalid or unreadable');
    }
    assertTrue($corruptThrew, 'Corrupt logo file must throw RuntimeException');

    $corruptCenterMatches = true;
    for ($dy = -20; $dy <= 20; $dy += 4) {
        for ($dx = -20; $dx <= 20; $dx += 4) {
            if (colorDist(rgbAt($baseCorrupt, $cx + $dx, $cy + $dy), rgbAt($styledControl, $cx + $dx, $cy + $dy)) !== 0) {
                $corruptCenterMatches = false;
                break 2;
            }
        }
    }
    assertTrue($corruptCenterMatches, 'Corrupt logo failure must not carve an empty center cutout into QR');
    imagedestroy($baseCorrupt);
    imagedestroy($styledControl);
}

// 8. Sub-quadratic runtime scaling check (300px vs 2000px)
{
    $modesToCheck = [
        'solid_square' => defaultOptions(),
        'custom_eyes' => defaultOptions(['eyeOuter' => 'cc0000', 'eyeInner' => '008800']),
        'linear_gradient' => defaultOptions(['gradientType' => 'linear']),
        'dots' => defaultOptions(['roundBlock' => 'dots']),
    ];

    $base300 = renderBaseQr(300, RoundBlockSizeMode::Margin);
    $base2000 = renderBaseQr(2000, RoundBlockSizeMode::Margin);

    foreach ($modesToCheck as $name => $opts) {
        $clone300 = imagecreatetruecolor(imagesx($base300), imagesy($base300));
        imagecopy($clone300, $base300, 0, 0, 0, 0, imagesx($base300), imagesy($base300));
        $t0 = hrtime(true);
        $clone300 = $apply->invoke($qrcode, $clone300, $opts, null);
        $ms300 = (hrtime(true) - $t0) / 1e6;
        imagedestroy($clone300);

        $clone2000 = imagecreatetruecolor(imagesx($base2000), imagesy($base2000));
        imagecopy($clone2000, $base2000, 0, 0, 0, 0, imagesx($base2000), imagesy($base2000));
        $t1 = hrtime(true);
        $clone2000 = $apply->invoke($qrcode, $clone2000, $opts, null);
        $ms2000 = (hrtime(true) - $t1) / 1e6;
        imagedestroy($clone2000);

        $maxMs = ($name === 'linear_gradient') ? 600.0 : 250.0;
        assertTrue($ms2000 < $maxMs, "2000px {$name} runtime ({$ms2000} ms) should stay well below quadratic baseline (< {$maxMs} ms)");
    }

    imagedestroy($base300);
    imagedestroy($base2000);
}

// 9. saveRasterQrResult(): direct unstyled PNG byte parity, styled PNG, webp/jpg, and error handling
{
    $saveRaster = new ReflectionMethod(Qrcode::class, 'saveRasterQrResult');
    $saveRaster->setAccessible(true);

    $makePngBytes = function (
        int $size,
        Color $fg,
        Color $bg,
        ?int $numberOfColors = null
    ): string {
        $writer = new PngWriter();
        $qr = new EndroidQrCode(
            data: 'https://example.com/qr-direct-png-test',
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: $size,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: $fg,
            backgroundColor: $bg
        );
        $writerOptions = defined(PngWriter::class . '::WRITER_OPTION_NUMBER_OF_COLORS')
            ? [PngWriter::WRITER_OPTION_NUMBER_OF_COLORS => $numberOfColors]
            : [];
        $result = !empty($writerOptions) ? $writer->write($qr, options: $writerOptions) : $writer->write($qr);
        return $result->getString();
    };

    // 9a. Direct unstyled PNG byte-for-byte parity & RGB parity with applyRasterStyling()
    $fgRgb = ['r' => 0x1a, 'g' => 0x2b, 'b' => 0x3c];
    $bgRgb = ['r' => 0xf0, 'g' => 0xf4, 'b' => 0xf8];
    $unstyledPngBytes = $makePngBytes(300, new Color($fgRgb['r'], $fgRgb['g'], $fgRgb['b']), new Color($bgRgb['r'], $bgRgb['g'], $bgRgb['b']), null);
    $directPngPath = $tmpDir . '/direct_unstyled.png';
    $saveRaster->invoke($qrcode, $unstyledPngBytes, $directPngPath, 'png', true, defaultOptions(), null);

    assertTrue(file_exists($directPngPath), 'Direct unstyled PNG file should be written');
    $savedBytes = file_get_contents($directPngPath);
    assertTrue($savedBytes === $unstyledPngBytes, 'Direct unstyled PNG bytes should match PngWriter::getString() byte-for-byte');
    assertTrue(str_starts_with($savedBytes, "\x89PNG\r\n\x1a\n"), 'Direct unstyled PNG should have valid PNG signature');

    $directIm = imagecreatefrompng($directPngPath);
    assertTrue($directIm !== false, 'Direct unstyled PNG should decode cleanly via imagecreatefrompng');
    $baseForParity = renderBaseQr(300, RoundBlockSizeMode::Margin, new Color(0, 0, 0), new Color(255, 255, 255), 'https://example.com/qr-direct-png-test');
    $styledParity = $apply->invoke($qrcode, $baseForParity, defaultOptions(), null);
    assertTrue(imagesx($directIm) === imagesx($styledParity) && imagesy($directIm) === imagesy($styledParity), 'Direct unstyled PNG dimensions should match applyRasterStyling() output');
    $rgbMismatches = 0;
    for ($y = 0; $y < imagesy($directIm); $y++) {
        for ($x = 0; $x < imagesx($directIm); $x++) {
            if (colorDist(rgbAt($directIm, $x, $y), rgbAt($styledParity, $x, $y)) !== 0) {
                $rgbMismatches++;
            }
        }
    }
    assertTrue($rgbMismatches === 0, "Direct unstyled PNG should match applyRasterStyling() pixel-for-pixel (mismatches={$rgbMismatches})");
    imagedestroy($directIm);
    imagedestroy($styledParity);

    // 9b. Styled PNG output (palette-based input converted in-place to TrueColor + level-6 PNG)
    $bwPalettePngBytes = $makePngBytes(300, new Color(0, 0, 0), new Color(255, 255, 255), 16);
    $styledPngPath = $tmpDir . '/styled_output.png';
    $styledOpts = defaultOptions([
        'foreground' => '003366',
        'background' => 'ffffff',
        'roundBlock' => 'dots',
        'gradientType' => 'linear',
        'gradientColor' => 'ff6600',
        'eyeOuter' => 'cc0000',
        'eyeInner' => '008800',
    ]);
    $saveRaster->invoke($qrcode, $bwPalettePngBytes, $styledPngPath, 'png', false, $styledOpts, null);
    assertTrue(file_exists($styledPngPath) && filesize($styledPngPath) > 0, 'Styled PNG file should be written');
    $styledSavedBytes = file_get_contents($styledPngPath);
    assertTrue(str_starts_with($styledSavedBytes, "\x89PNG\r\n\x1a\n"), 'Styled PNG should have valid PNG signature');
    $styledIm = imagecreatefrompng($styledPngPath);
    assertTrue($styledIm !== false, 'Styled PNG should decode cleanly');
    assertTrue(colorDist(rgbAt($styledIm, 2, 2), ['r' => 0xff, 'g' => 0xff, 'b' => 0xff]) === 0, 'Styled PNG margin should match background');
    imagedestroy($styledIm);

    // 9c. JPEG and WebP formats (both unstyled TrueColor fast path and styled path)
    $jpgPath = $tmpDir . '/unstyled_output.jpg';
    $saveRaster->invoke($qrcode, $unstyledPngBytes, $jpgPath, 'jpg', true, defaultOptions(), null);
    assertTrue(file_exists($jpgPath) && filesize($jpgPath) > 0, 'JPG output file should be written');
    $jpgBytes = file_get_contents($jpgPath);
    assertTrue(str_starts_with($jpgBytes, "\xFF\xD8\xFF"), 'JPG output should have valid JPEG SOI signature');
    $jpgIm = imagecreatefromjpeg($jpgPath);
    assertTrue($jpgIm !== false && imagesx($jpgIm) > 0, 'JPG output should decode cleanly');
    assertTrue(colorDist(rgbAt($jpgIm, 2, 2), $bgRgb) <= 3, 'JPG margin should match background color within JPEG tolerance');
    imagedestroy($jpgIm);

    $webpPath = $tmpDir . '/unstyled_output.webp';
    $saveRaster->invoke($qrcode, $unstyledPngBytes, $webpPath, 'webp', true, defaultOptions(), null);
    assertTrue(file_exists($webpPath) && filesize($webpPath) > 0, 'WebP output file should be written');
    $webpBytes = file_get_contents($webpPath);
    if (function_exists('imagewebp')) {
        assertTrue(str_starts_with($webpBytes, 'RIFF') && substr($webpBytes, 8, 4) === 'WEBP', 'WebP output should have valid RIFF/WEBP header');
        $webpIm = imagecreatefromwebp($webpPath);
        assertTrue($webpIm !== false && imagesx($webpIm) > 0, 'WebP output should decode cleanly');
        assertTrue(colorDist(rgbAt($webpIm, 2, 2), $bgRgb) <= 3, 'WebP margin should match background color within WebP tolerance');
        imagedestroy($webpIm);
    } else {
        assertTrue(str_starts_with($webpBytes, "\x89PNG\r\n\x1a\n"), 'WebP fallback without imagewebp() should produce valid PNG');
    }

    // 9d. Error handling: empty PNG bytes, unwritable destination, and corrupt GD bytes
    $emptyThrew = false;
    try {
        $saveRaster->invoke($qrcode, '', $tmpDir . '/empty.png', 'png', true, defaultOptions(), null);
    } catch (RuntimeException $e) {
        $emptyThrew = str_contains($e->getMessage(), 'Failed to save final QR image to ');
    }
    assertTrue($emptyThrew, 'Direct unstyled PNG with empty bytes should throw RuntimeException');

    $unwritableDirectPath = $tmpDir . '/nonexistent_subdir/direct.png';
    $unwritableDirectThrew = false;
    try {
        $saveRaster->invoke($qrcode, $unstyledPngBytes, $unwritableDirectPath, 'png', true, defaultOptions(), null);
    } catch (RuntimeException $e) {
        $unwritableDirectThrew = $e->getMessage() === 'Failed to save final QR image to ' . $unwritableDirectPath;
    }
    assertTrue($unwritableDirectThrew, 'Direct unstyled PNG write failure should throw expected RuntimeException');

    $unwritableGdPath = $tmpDir . '/nonexistent_subdir/styled.png';
    $unwritableGdThrew = false;
    try {
        $saveRaster->invoke($qrcode, $bwPalettePngBytes, $unwritableGdPath, 'png', false, $styledOpts, null);
    } catch (RuntimeException $e) {
        $unwritableGdThrew = $e->getMessage() === 'Failed to save final QR image to ' . $unwritableGdPath;
    }
    assertTrue($unwritableGdThrew, 'GD fallback write failure should throw expected RuntimeException');

    $corruptGdThrew = false;
    try {
        $saveRaster->invoke($qrcode, 'not-a-valid-png', $tmpDir . '/corrupt.jpg', 'jpg', true, defaultOptions(), null);
    } catch (RuntimeException $e) {
        $corruptGdThrew = $e->getMessage() === 'Failed to initialize GD image from generated QR data.';
    }
    assertTrue($corruptGdThrew, 'Corrupt image bytes on GD path should throw RuntimeException');
}

// 10. SVG custom eye coloring (solid, gradient, and dots/rounded modes)
{
    $applySvgEyes = new ReflectionMethod(Qrcode::class, 'applySvgCustomEyes');
    $applySvgEyes->setAccessible(true);

    $svgWriter = new SvgWriter();
    $qrObj = new EndroidQrCode(
        data: 'https://example.com/svg-custom-eyes',
        encoding: new Encoding('UTF-8'),
        errorCorrectionLevel: ErrorCorrectionLevel::High,
        size: 300,
        margin: 10,
        roundBlockSizeMode: RoundBlockSizeMode::Margin,
        foregroundColor: new Color(0, 0, 0),
        backgroundColor: new Color(255, 255, 255)
    );
    $rawSvg = $svgWriter->write($qrObj, null, null, ['compact' => false])->getString();

    // 10a. Solid foreground + custom outer & inner eye colors
    $styledSvg = $applySvgEyes->invoke($qrcode, $rawSvg, defaultOptions([
        'eyeOuter' => '0056b3',
        'eyeInner' => '006e25',
    ]));
    assertTrue(str_contains($styledSvg, 'id="block-eye-outer"') && str_contains($styledSvg, 'fill="#0056b3"'), 'SVG custom eyes must define #block-eye-outer with outer eye color');
    assertTrue(str_contains($styledSvg, 'id="block-eye-inner"') && str_contains($styledSvg, 'fill="#006e25"'), 'SVG custom eyes must define #block-eye-inner with inner eye color');
    $outerUses = preg_match_all('/xlink:href="#block-eye-outer"/', $styledSvg);
    $innerUses = preg_match_all('/xlink:href="#block-eye-inner"/', $styledSvg);
    // 3 finder patterns: each outer ring has 7*7 - 5*5 = 24 dark modules (72 total); each inner 3x3 has 9 dark modules (27 total)
    assertTrue($outerUses === 72, "SVG custom eyes must color exactly 72 outer ring modules, got {$outerUses}");
    assertTrue($innerUses === 27, "SVG custom eyes must color exactly 27 inner center modules, got {$innerUses}");
    assertTrue(preg_match('/xlink:href="#block"/', $styledSvg) === 1, 'SVG custom eyes must preserve body #block modules');

    // 10b. Gradient foreground + custom eye colors (eyes must override url(#qr-grad))
    $gradSvg = preg_replace('/fill="#000000"/', 'fill="url(#qr-grad)"', $rawSvg, 1);
    $styledGradSvg = $applySvgEyes->invoke($qrcode, $gradSvg, defaultOptions([
        'gradientType' => 'linear',
        'eyeOuter' => 'cc0000',
        'eyeInner' => '008800',
    ]));
    assertTrue(str_contains($styledGradSvg, 'id="block-eye-outer"') && str_contains($styledGradSvg, 'fill="#cc0000"'), 'SVG custom eyes with gradient must set solid #cc0000 on #block-eye-outer');
    assertTrue(str_contains($styledGradSvg, 'id="block-eye-inner"') && str_contains($styledGradSvg, 'fill="#008800"'), 'SVG custom eyes with gradient must set solid #008800 on #block-eye-inner');
    assertTrue(str_contains($styledGradSvg, 'fill="url(#qr-grad)"'), 'SVG custom eyes with gradient must preserve body gradient fill');

    // 10c. Dots/rounded blocks + custom eye colors (rx/ry preserved on eye defs)
    $dotsSvg = preg_replace('/(<rect id="block"[^>]*)\/>/', '$1 rx="6" ry="6"/>', $rawSvg, 1);
    $styledDotsSvg = $applySvgEyes->invoke($qrcode, $dotsSvg, defaultOptions([
        'roundBlock' => 'dots',
        'eyeOuter' => '112233',
        'eyeInner' => '445566',
    ]));
    assertTrue((bool)preg_match('/<rect id="block-eye-outer"[^>]*rx="6"[^>]*fill="#112233"|<rect id="block-eye-outer"[^>]*fill="#112233"[^>]*rx="6"/', $styledDotsSvg), 'SVG dots mode must preserve rx/ry on #block-eye-outer');
    assertTrue((bool)preg_match('/<rect id="block-eye-inner"[^>]*rx="6"[^>]*fill="#445566"|<rect id="block-eye-inner"[^>]*fill="#445566"[^>]*rx="6"/', $styledDotsSvg), 'SVG dots mode must preserve rx/ry on #block-eye-inner');
}

// Cleanup temporary files
foreach (glob($tmpDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpDir);

echo "RasterQrStylingTest: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
