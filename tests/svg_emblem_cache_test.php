<?php
declare(strict_types=1);

/**
 * Unit, regression, and warm-vs-cold benchmark tests for SVG emblem PNG caching
 * and atomic temp-file writes in Qrcode::resolveCachedSvgEmblemPng() and
 * Qrcode::applyRasterStyling().
 *
 * Usage: php tests/svg_emblem_cache_test.php
 */

$repoRoot = dirname(__DIR__);
chdir($repoRoot . '/src');
require_once $repoRoot . '/src/lib/Qrcode/Qrcode-endroid.php';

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

function makeTinyPngBytes(int $r = 0, int $g = 180, int $b = 60): string {
    $im = imagecreatetruecolor(16, 16);
    imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
    ob_start();
    imagepng($im);
    $bytes = ob_get_clean();
    imagedestroy($im);
    return is_string($bytes) ? $bytes : '';
}

function cleanupDir(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            @chmod($path, 0755);
            cleanupDir($path);
        } else {
            @chmod($path, 0644);
            @unlink($path);
        }
    }
    @rmdir($dir);
}

$qrcode = new Qrcode('static');
$resolveMethod = new ReflectionMethod(Qrcode::class, 'resolveCachedSvgEmblemPng');
$resolveMethod->setAccessible(true);
$applyMethod = new ReflectionMethod(Qrcode::class, 'applyRasterStyling');
$applyMethod->setAccessible(true);

$testRoot = sys_get_temp_dir() . '/qr_svg_cache_test_' . bin2hex(random_bytes(6));
mkdir($testRoot, 0755, true);
$cacheDir = $testRoot . '/cache';
mkdir($cacheDir, 0755, true);

$svgPath = $testRoot . '/emblem.svg';
file_put_contents($svgPath, '<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32"><rect width="32" height="32" fill="#00b43c"/></svg>');
$pngPayloadV1 = makeTinyPngBytes(0, 180, 60);
$pngPayloadV2 = makeTinyPngBytes(200, 30, 40);

try {
    // 1. Cold cache miss writes via unique .tmp sibling path, then warm hits skip rasterizer
    {
        $calls = 0;
        $seenTmpPaths = [];
        $expectedCachePath = $cacheDir . '/logo_raster_' . md5($svgPath . filemtime($svgPath)) . '.png';

        $rasterizer = static function (string $srcSvg, string $tmpWritePath) use (&$calls, &$seenTmpPaths, $svgPath, $expectedCachePath, $pngPayloadV1): bool {
            $calls++;
            $seenTmpPaths[] = $tmpWritePath;
            assertTrue($srcSvg === $svgPath, 'Rasterizer should receive the source SVG path');
            assertTrue($tmpWritePath !== $expectedCachePath, 'Rasterizer must write to a unique temp path, not the shared cache path');
            assertTrue(str_starts_with($tmpWritePath, $expectedCachePath . '.') && str_ends_with($tmpWritePath, '.tmp'), 'Temp write path should be a sibling .tmp file');
            return file_put_contents($tmpWritePath, $pngPayloadV1) !== false;
        };

        $first = $resolveMethod->invoke($qrcode, $svgPath, $cacheDir, $rasterizer);
        assertTrue($first === $expectedCachePath, 'Cold miss should return deterministic cache path');
        assertTrue($calls === 1, 'Cold miss should invoke rasterizer exactly once');
        assertTrue(is_file($expectedCachePath) && file_get_contents($expectedCachePath) === $pngPayloadV1, 'Cached PNG should contain rasterized bytes');
        assertTrue(glob($cacheDir . '/*.tmp') === [], 'No .tmp files should remain after successful atomic rename');

        for ($i = 0; $i < 5; $i++) {
            $hit = $resolveMethod->invoke($qrcode, $svgPath, $cacheDir, $rasterizer);
            assertTrue($hit === $expectedCachePath, "Warm cache hit #{$i} should return cached PNG path");
        }
        assertTrue($calls === 1, 'Repeated calls for unchanged SVG must execute rasterizer only once');
    }

    // 2. filemtime invalidation produces a new cache key and triggers a single re-rasterization
    {
        $oldMtime = filemtime($svgPath);
        $newMtime = ($oldMtime !== false ? $oldMtime : time()) + 10;
        touch($svgPath, $newMtime);
        clearstatcache(true, $svgPath);

        $calls = 0;
        $expectedNewPath = $cacheDir . '/logo_raster_' . md5($svgPath . $newMtime) . '.png';
        $rasterizer = static function (string $srcSvg, string $tmpWritePath) use (&$calls, $pngPayloadV2): bool {
            $calls++;
            return file_put_contents($tmpWritePath, $pngPayloadV2) !== false;
        };

        $updated = $resolveMethod->invoke($qrcode, $svgPath, $cacheDir, $rasterizer);
        assertTrue($updated === $expectedNewPath, 'Updated filemtime should compute a new cache path');
        assertTrue($calls === 1, 'Updated SVG version should trigger one new rasterization');
        assertTrue(file_get_contents($expectedNewPath) === $pngPayloadV2, 'New cache file should contain updated PNG bytes');

        $updatedHit = $resolveMethod->invoke($qrcode, $svgPath, $cacheDir, $rasterizer);
        assertTrue($updatedHit === $expectedNewPath && $calls === 1, 'Subsequent call at updated filemtime should hit cache');
    }

    // 3. Zero-byte cached file triggers re-rasterization and atomic replacement
    {
        $zeroSvg = $testRoot . '/zero_byte.svg';
        file_put_contents($zeroSvg, '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"/>');
        $zeroCachePath = $cacheDir . '/logo_raster_' . md5($zeroSvg . filemtime($zeroSvg)) . '.png';
        file_put_contents($zeroCachePath, '');
        assertTrue(is_file($zeroCachePath) && filesize($zeroCachePath) === 0, 'Precondition: zero-byte cache file exists');

        $calls = 0;
        $rasterizer = static function (string $srcSvg, string $tmpWritePath) use (&$calls, $pngPayloadV1): bool {
            $calls++;
            return file_put_contents($tmpWritePath, $pngPayloadV1) !== false;
        };

        $recovered = $resolveMethod->invoke($qrcode, $zeroSvg, $cacheDir, $rasterizer);
        assertTrue($recovered === $zeroCachePath, 'Zero-byte recovery should return the cache path');
        assertTrue($calls === 1, 'Zero-byte cache file must be treated as a cache miss');
        assertTrue(filesize($zeroCachePath) === strlen($pngPayloadV1), 'Zero-byte cache file should be atomically replaced with valid PNG');
        assertTrue(glob($cacheDir . '/*.tmp') === [], 'No .tmp files should remain after zero-byte recovery');
    }

    // 4. Atomic .tmp cleanup on rasterizer exception, false return, zero-byte write, and unwritable dir
    {
        // 4a. Exception after writing partial bytes to .tmp
        $failSvg = $testRoot . '/fail_exception.svg';
        file_put_contents($failSvg, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $failCachePath = $cacheDir . '/logo_raster_' . md5($failSvg . filemtime($failSvg)) . '.png';
        $capturedTmp = null;

        $res = $resolveMethod->invoke($qrcode, $failSvg, $cacheDir, static function (string $srcSvg, string $tmpWritePath) use (&$capturedTmp): bool {
            $capturedTmp = $tmpWritePath;
            file_put_contents($tmpWritePath, 'partial-bytes');
            throw new RuntimeException('Simulated Imagick failure');
        });
        assertTrue($res === null, 'Throwing rasterizer should return null');
        assertTrue($capturedTmp !== null && !file_exists($capturedTmp), 'Temp file written before exception must be unlinked');
        assertTrue(!file_exists($failCachePath), 'Shared cache path must not be created on rasterizer exception');

        // 4b. Rasterizer returns false after creating .tmp
        $resFalse = $resolveMethod->invoke($qrcode, $failSvg, $cacheDir, static function (string $srcSvg, string $tmpWritePath) use (&$capturedTmp): bool {
            $capturedTmp = $tmpWritePath;
            file_put_contents($tmpWritePath, 'partial-bytes');
            return false;
        });
        assertTrue($resFalse === null, 'Rasterizer returning false should return null');
        assertTrue($capturedTmp !== null && !file_exists($capturedTmp), 'Temp file must be unlinked when rasterizer returns false');
        assertTrue(!file_exists($failCachePath), 'Shared cache path must not be created when rasterizer returns false');

        // 4c. Rasterizer writes 0 bytes
        $resZero = $resolveMethod->invoke($qrcode, $failSvg, $cacheDir, static function (string $srcSvg, string $tmpWritePath) use (&$capturedTmp): bool {
            $capturedTmp = $tmpWritePath;
            file_put_contents($tmpWritePath, '');
            return true;
        });
        assertTrue($resZero === null, 'Zero-byte temp output should return null');
        assertTrue($capturedTmp !== null && !file_exists($capturedTmp), 'Zero-byte temp file must be unlinked');
        assertTrue(!file_exists($failCachePath), 'Zero-byte temp file must never be renamed into cache path');

        // 4d. Unwritable cache directory
        $roDir = $testRoot . '/readonly_cache';
        mkdir($roDir, 0555, true);
        if (!is_writable($roDir)) {
            $resRo = $resolveMethod->invoke($qrcode, $failSvg, $roDir, static function (string $srcSvg, string $tmpWritePath) use ($pngPayloadV1): bool {
                return @file_put_contents($tmpWritePath, $pngPayloadV1) !== false;
            });
            assertTrue($resRo === null, 'Unwritable cache directory should return null cleanly');
            assertTrue(glob($roDir . '/*.tmp') === [], 'No .tmp files should exist in unwritable directory');
        }
        @chmod($roDir, 0755);
    }

    // 5. Integration with applyRasterStyling(): warm cache hit without Imagick, error on miss, sibling PNG fast path
    {
        $base = imagecreatetruecolor(200, 200);
        imagefill($base, 0, 0, imagecolorallocate($base, 255, 255, 255));
        $options = [
            'foreground' => '000000',
            'background' => 'ffffff',
            'roundBlock' => 'margin',
            'gradientType' => 'none',
            'gradientColor' => '007bff',
            'gradientAngle' => 45,
            'gradientBalance' => 50,
            'eyeOuter' => '',
            'eyeInner' => '',
            'logoScale' => 0.25,
            'logoShape' => 'square',
        ];

        // 5a. Pre-populated cache in sys_get_temp_dir() should be reused by applyRasterStyling() even without Imagick
        $integrationSvg = $testRoot . '/integration_cached.svg';
        file_put_contents($integrationSvg, '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"/>');
        $sysCachePath = rtrim(sys_get_temp_dir(), '/\\') . '/logo_raster_' . md5($integrationSvg . filemtime($integrationSvg)) . '.png';
        file_put_contents($sysCachePath, $pngPayloadV1);

        try {
            $styled = $applyMethod->invoke($qrcode, $base, $options, $integrationSvg);
            $centerRgb = imagecolorat($styled, 100, 100);
            $r = ($centerRgb >> 16) & 0xFF;
            $g = ($centerRgb >> 8) & 0xFF;
            $b = $centerRgb & 0xFF;
            assertTrue(abs($r - 0) <= 2 && abs($g - 180) <= 2 && abs($b - 60) <= 2, 'applyRasterStyling() should composite pre-cached SVG PNG without invoking Imagick');
            imagedestroy($styled);
        } finally {
            @unlink($sysCachePath);
        }

        // 5b. Missing cache without Imagick should still throw RuntimeException
        if (!extension_loaded('imagick')) {
            $base2 = imagecreatetruecolor(200, 200);
            imagefill($base2, 0, 0, imagecolorallocate($base2, 255, 255, 255));
            $missSvg = $testRoot . '/integration_miss.svg';
            file_put_contents($missSvg, '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"/>');
            $threw = false;
            try {
                $applyMethod->invoke($qrcode, $base2, $options, $missSvg);
            } catch (RuntimeException $e) {
                $threw = str_contains($e->getMessage(), 'cannot be rendered for raster output');
            }
            assertTrue($threw, 'SVG emblem without sibling PNG, cached PNG, or Imagick must throw RuntimeException');
            imagedestroy($base2);
        }

        // 5c. Sibling .png preset fast path (x-twitter.svg -> x-twitter.png) stays intact
        $xTwitterSvg = $repoRoot . '/src/dist/img/presets/x-twitter.svg';
        if (is_file($xTwitterSvg)) {
            $base3 = imagecreatetruecolor(200, 200);
            imagefill($base3, 0, 0, imagecolorallocate($base3, 255, 255, 255));
            $styled3 = $applyMethod->invoke($qrcode, $base3, $options, $xTwitterSvg);
            assertTrue($styled3 instanceof GdImage || is_resource($styled3), 'Sibling PNG preset (x-twitter.svg) should render cleanly via fast path');
            imagedestroy($styled3);
        }
    }

    // 6. Warm-cache vs cold-cache benchmark (confirming O(1) rasterization across repeated requests)
    {
        $benchSvg = $testRoot . '/benchmark_preset.svg';
        file_put_contents($benchSvg, '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><circle cx="32" cy="32" r="28" fill="#1d9bf0"/></svg>');
        $iterations = 25;
        $simulatedRasterDelayUs = 2000; // 2ms per simulated SVG rasterization

        // Baseline (cold on every request, simulating pre-fix uncached behavior)
        $coldCalls = 0;
        $coldStart = hrtime(true);
        for ($i = 0; $i < $iterations; $i++) {
            $coldDir = $testRoot . '/bench_cold_' . $i;
            mkdir($coldDir, 0755, true);
            $resolved = $resolveMethod->invoke($qrcode, $benchSvg, $coldDir, static function (string $srcSvg, string $tmpWritePath) use (&$coldCalls, $simulatedRasterDelayUs, $pngPayloadV1): bool {
                $coldCalls++;
                usleep($simulatedRasterDelayUs);
                return file_put_contents($tmpWritePath, $pngPayloadV1) !== false;
            });
            assertTrue($resolved !== null, "Cold benchmark iteration {$i} should succeed");
        }
        $coldMs = (hrtime(true) - $coldStart) / 1e6;

        // Cached (1 cold miss + N-1 warm hits)
        $warmDir = $testRoot . '/bench_warm';
        mkdir($warmDir, 0755, true);
        $warmCalls = 0;
        $warmStart = hrtime(true);
        for ($i = 0; $i < $iterations; $i++) {
            $resolved = $resolveMethod->invoke($qrcode, $benchSvg, $warmDir, static function (string $srcSvg, string $tmpWritePath) use (&$warmCalls, $simulatedRasterDelayUs, $pngPayloadV1): bool {
                $warmCalls++;
                usleep($simulatedRasterDelayUs);
                return file_put_contents($tmpWritePath, $pngPayloadV1) !== false;
            });
            assertTrue($resolved !== null, "Warm benchmark iteration {$i} should succeed");
        }
        $warmMs = (hrtime(true) - $warmStart) / 1e6;

        assertTrue($coldCalls === $iterations, "Uncached baseline should rasterize {$iterations} times (got {$coldCalls})");
        assertTrue($warmCalls === 1, "Warm-cached path should rasterize exactly once across {$iterations} requests (got {$warmCalls})");
        assertTrue($warmMs < $coldMs, sprintf('Warm-cached path (%.2f ms) should be faster than uncached path (%.2f ms)', $warmMs, $coldMs));

        echo sprintf(
            "Benchmark (%d requests, %.1f ms/raster): cold/uncached=%.2f ms (%d rasterizations) vs cached=%.2f ms (%d rasterization, %.1fx speedup)\n",
            $iterations,
            $simulatedRasterDelayUs / 1000.0,
            $coldMs,
            $coldCalls,
            $warmMs,
            $warmCalls,
            $warmMs > 0 ? $coldMs / $warmMs : 0.0
        );
    }
} finally {
    cleanupDir($testRoot);
}

echo "SVG emblem cache tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
