<?php
/**
 * Regression test for bulk ZIP per-entry compression selection.
 *
 * Verifies:
 * 1. getBulkZipCompressionMethod() returns ZipArchive::CM_STORE for compressed raster formats
 *    (png, jpg, jpeg, webp, gif) including uppercase and padded variants.
 * 2. getBulkZipCompressionMethod() returns ZipArchive::CM_DEFLATE for vector formats (svg, eps),
 *    empty strings, and unknown extensions.
 * 3. A mixed-format ZIP archive applies CM_STORE to raster entries and CM_DEFLATE to vector entries
 *    while preserving exact extracted bytes and compressing SVG/EPS payloads.
 * 4. src/bulk_action.php wires up 'ext', getBulkZipCompressionMethod(), and setCompressionName().
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers/test_harness.php';

testHarnessInit('deferred');
$srcDir = bootstrapTestBasePath();

require_once $srcDir . '/helpers/helpers.php';

// 1. Unit tests for getBulkZipCompressionMethod()
assertTrue(function_exists('getBulkZipCompressionMethod'), 'getBulkZipCompressionMethod() must be defined in src/helpers/helpers.php');

$storeCases = [
    'png',
    'jpg',
    'jpeg',
    'webp',
    'gif',
    'PNG',
    'JPG',
    'JPEG',
    'WEBP',
    'GIF',
    'Png',
    '  png  ',
    "\tJPEG\n",
];

foreach ($storeCases as $ext) {
    $actual = getBulkZipCompressionMethod($ext);
    assertTrue(
        $actual === ZipArchive::CM_STORE,
        sprintf('Expected ZipArchive::CM_STORE (%d) for extension %s, got %d', ZipArchive::CM_STORE, var_export($ext, true), $actual)
    );
}

$deflateCases = [
    'svg',
    'eps',
    'SVG',
    'EPS',
    '  svg  ',
    '',
    '   ',
    'txt',
    'pdf',
    'bmp',
    'unknown',
];

foreach ($deflateCases as $ext) {
    $actual = getBulkZipCompressionMethod($ext);
    assertTrue(
        $actual === ZipArchive::CM_DEFLATE,
        sprintf('Expected ZipArchive::CM_DEFLATE (%d) for extension %s, got %d', ZipArchive::CM_DEFLATE, var_export($ext, true), $actual)
    );
}

// 2. Mixed-format ZipArchive integration test
$tmpDir = sys_get_temp_dir() . '/bulk_zip_compression_test_' . bin2hex(random_bytes(8));
if (!mkdir($tmpDir, 0755, true) && !is_dir($tmpDir)) {
    fwrite(STDERR, "FAIL: Could not create temporary directory {$tmpDir}\n");
    exit(1);
}

register_shutdown_function(static function () use ($tmpDir): void {
    removeDirectoryRecursive($tmpDir);
});

$svgPayload = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100">'
    . str_repeat('<rect x="10" y="10" width="10" height="10" fill="#000000"/>', 120)
    . '</svg>';
$epsPayload = "%!PS-Adobe-3.0 EPSF-3.0\n%%BoundingBox: 0 0 100 100\n"
    . str_repeat("10 10 5 5 rectfill\n", 120)
    . "showpage\n";

$entries = [
    ['name' => 'qr_1.png', 'ext' => 'png', 'bytes' => "\x89PNG\r\n\x1a\n" . random_bytes(2048), 'expected_method' => ZipArchive::CM_STORE],
    ['name' => 'qr_2.jpg', 'ext' => 'jpg', 'bytes' => "\xFF\xD8\xFF\xE0" . random_bytes(2048), 'expected_method' => ZipArchive::CM_STORE],
    ['name' => 'qr_3.jpeg', 'ext' => 'jpeg', 'bytes' => "\xFF\xD8\xFF\xE1" . random_bytes(2048), 'expected_method' => ZipArchive::CM_STORE],
    ['name' => 'qr_4.webp', 'ext' => 'webp', 'bytes' => "RIFF\x00\x00\x00\x00WEBP" . random_bytes(2048), 'expected_method' => ZipArchive::CM_STORE],
    ['name' => 'qr_5.gif', 'ext' => 'gif', 'bytes' => "GIF89a" . random_bytes(2048), 'expected_method' => ZipArchive::CM_STORE],
    ['name' => 'qr_6.svg', 'ext' => 'svg', 'bytes' => $svgPayload, 'expected_method' => ZipArchive::CM_DEFLATE],
    ['name' => 'qr_7.eps', 'ext' => 'eps', 'bytes' => $epsPayload, 'expected_method' => ZipArchive::CM_DEFLATE],
];

$zipPath = $tmpDir . '/mixed_qrcodes.zip';
$zip = new ZipArchive();
$openResult = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
assertTrue($openResult === true, 'ZipArchive::open() should succeed for test archive');

if ($openResult === true) {
    foreach ($entries as $entry) {
        $filePath = $tmpDir . '/' . $entry['name'];
        $written = file_put_contents($filePath, $entry['bytes']);
        assertTrue($written === strlen($entry['bytes']), "Failed to write temporary fixture {$entry['name']}");

        $added = $zip->addFile($filePath, $entry['name']);
        assertTrue($added === true, "ZipArchive::addFile() failed for {$entry['name']}");

        if (getBulkZipCompressionMethod($entry['ext']) === ZipArchive::CM_STORE) {
            $zip->setCompressionName($entry['name'], ZipArchive::CM_STORE);
        }
    }

    $closed = $zip->close();
    assertTrue($closed === true, 'ZipArchive::close() should succeed for test archive');
}

$verifyZip = new ZipArchive();
$reopenResult = $verifyZip->open($zipPath);
assertTrue($reopenResult === true, 'ZipArchive::open() should succeed when re-opening test archive');

if ($reopenResult === true) {
    assertTrue($verifyZip->numFiles === count($entries), sprintf('Expected %d entries in ZIP, got %d', count($entries), $verifyZip->numFiles));

    foreach ($entries as $entry) {
        $stat = $verifyZip->statName($entry['name']);
        assertTrue(is_array($stat), "statName() should return metadata array for {$entry['name']}");
        if (is_array($stat)) {
            assertTrue(
                $stat['comp_method'] === $entry['expected_method'],
                sprintf(
                    'Entry %s expected comp_method %d, got %d',
                    $entry['name'],
                    $entry['expected_method'],
                    $stat['comp_method']
                )
            );

            if ($entry['expected_method'] === ZipArchive::CM_STORE) {
                assertTrue(
                    $stat['comp_size'] === $stat['size'],
                    sprintf('Stored entry %s should have comp_size (%d) === size (%d)', $entry['name'], $stat['comp_size'], $stat['size'])
                );
            } else {
                assertTrue(
                    $stat['comp_size'] < $stat['size'],
                    sprintf('Deflated entry %s should shrink (comp_size %d < size %d)', $entry['name'], $stat['comp_size'], $stat['size'])
                );
            }
        }

        $extracted = $verifyZip->getFromName($entry['name']);
        assertTrue(
            $extracted === $entry['bytes'],
            "Extracted bytes for {$entry['name']} must match source bytes exactly"
        );
    }

    $verifyZip->close();
}

// 3. Static wiring check in src/bulk_action.php
$bulkActionSource = file_get_contents($srcDir . '/bulk_action.php');
assertTrue(is_string($bulkActionSource) && $bulkActionSource !== '', 'Could not read src/bulk_action.php');
if (is_string($bulkActionSource)) {
    assertTrue(
        strpos($bulkActionSource, "'ext' => \$ext") !== false,
        "src/bulk_action.php must record 'ext' => \$ext on each entry in \$files"
    );
    assertTrue(
        preg_match('/getBulkZipCompressionMethod\s*\(/', $bulkActionSource) === 1,
        'src/bulk_action.php must call getBulkZipCompressionMethod()'
    );
    assertTrue(
        preg_match('/->setCompressionName\s*\(\s*\$fileInfo\[\'name\'\]\s*,\s*ZipArchive::CM_STORE\s*\)/', $bulkActionSource) === 1,
        'src/bulk_action.php must call $zip->setCompressionName($fileInfo[\'name\'], ZipArchive::CM_STORE)'
    );
}

finishDeferredTests('PASS: All bulk ZIP compression regression assertions passed (helper cases, mixed-format ZIP verification, bulk_action.php wiring).');
