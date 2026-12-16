<?php
/**
 * Regression tests for external QR generator (QRCODE_GENERATOR=external-api.qrserver.com)
 * random 128-bit disk identifiers and DB failure cleanup (SEC-06).
 *
 * Usage:
 *   php tests/ExternalQrcodeDiskIdTest.php
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $message): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$message}\n");
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void {
    $ok = ($expected === $actual);
    if (!$ok) {
        $message .= ' (expected: ' . var_export($expected, true) . ', actual: ' . var_export($actual, true) . ')';
    }
    assertTrue($ok, $message);
}

function removeDirectoryRecursive(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    @chmod($dir, 0755);
    $items = scandir($dir);
    if ($items !== false) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                removeDirectoryRecursive($path);
            } else {
                @chmod($path, 0644);
                @unlink($path);
            }
        }
    }
    @rmdir($dir);
}

/**
 * Spawns an isolated PHP subprocess with a stubbed config/config.php, mock DB,
 * and local HTTPS stream wrapper returning a valid PNG header.
 *
 * @param string $savedDir Absolute path to the saved_qrcode directory (with trailing slash).
 * @param bool $dbInsertSucceeds Whether mock MysqliDb::insert() returns a positive ID or false.
 * @param string $actionPhp PHP snippet to execute after loading DynamicQrcode/StaticQrcode.
 * @return array{exitCode: int, payload: array<string, mixed>, stderr: string}
 */
function runExternalQrScenario(string $savedDir, bool $dbInsertSucceeds, string $actionPhp): array {
    global $repoRoot;

    $stubRoot = sys_get_temp_dir() . '/ext_qr_stub_' . bin2hex(random_bytes(6));
    mkdir($stubRoot . '/config', 0755, true);

    $stubConfig = <<<'PHP'
<?php
define('BASE_PATH', %s);
define('QRCODE_GENERATOR', 'external-api.qrserver.com');
define('SAVED_QRCODE_DIRECTORY', %s);
define('READ_PATH', 'http://localhost/read.php?id=');

require_once BASE_PATH . '/helpers/helpers.php';

class MockExternalQrDb {
    public array $inserts = [];
    private bool $succeed;
    public function __construct(bool $succeed) {
        $this->succeed = $succeed;
    }
    public function insert(string $table, array $data): int|false {
        $this->inserts[] = ['table' => $table, 'data' => $data];
        return $this->succeed ? 42 : false;
    }
    public function getLastError(): string {
        return $this->succeed ? '' : 'Simulated DB insert failure';
    }
}

function getDbInstance(): MockExternalQrDb {
    global $__mockDb;
    return $__mockDb;
}
PHP;

    file_put_contents(
        $stubRoot . '/config/config.php',
        sprintf($stubConfig, var_export($repoRoot . '/src', true), var_export($savedDir, true))
    );

    $runner = <<<'PHP'
<?php
set_include_path(%s . PATH_SEPARATOR . get_include_path());

class FakeHttpsQrStream {
    public $context;
    private string $body = '';
    private int $pos = 0;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool {
        // Minimal valid PNG signature + padding
        $this->body = "\x89PNG\r\n\x1a\n" . str_repeat("\x00", 32);
        $this->pos = 0;
        return true;
    }
    public function stream_read(int $count): string {
        $chunk = substr($this->body, $this->pos, $count);
        $this->pos += strlen($chunk);
        return $chunk;
    }
    public function stream_eof(): bool {
        return $this->pos >= strlen($this->body);
    }
    public function stream_stat(): array {
        return ['size' => strlen($this->body)];
    }
}

stream_wrapper_unregister('https');
stream_wrapper_register('https', FakeHttpsQrStream::class);

require_once 'config/config.php';
$__mockDb = new MockExternalQrDb(%s);
$_SESSION = [];

register_shutdown_function(function () use ($__mockDb) {
    $files = [];
    if (is_dir(SAVED_QRCODE_DIRECTORY)) {
        foreach (scandir(SAVED_QRCODE_DIRECTORY) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $files[] = $entry;
            }
        }
        sort($files);
    }
    echo json_encode([
        'session' => $_SESSION,
        'inserts' => $__mockDb->inserts,
        'files' => $files,
    ]);
});

%s
PHP;

    $script = sprintf(
        $runner,
        var_export($stubRoot, true),
        $dbInsertSucceeds ? 'true' : 'false',
        $actionPhp
    );

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open(escapeshellarg(PHP_BINARY), $descriptors, $pipes, $repoRoot);
    if (!is_resource($proc)) {
        removeDirectoryRecursive($stubRoot);
        throw new \RuntimeException('Failed to spawn PHP subprocess.');
    }

    fwrite($pipes[0], $script);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    removeDirectoryRecursive($stubRoot);

    $decoded = json_decode($stdout !== false ? $stdout : '', true);
    if (!is_array($decoded)) {
        $decoded = ['_raw_stdout' => $stdout];
    }

    return [
        'exitCode' => $exitCode,
        'payload' => $decoded,
        'stderr' => $stderr !== false ? $stderr : '',
    ];
}

// ============================================================================
// Test 1: Dynamic QR code with pre-existing tenant_probe.png on disk
// ============================================================================
echo "=== Test 1: DynamicQrcode avoids filename collision and uses 128-bit random disk ID ===\n";
$tmpDir1 = sys_get_temp_dir() . '/ext_qr_test1_' . bin2hex(random_bytes(6)) . '/';
mkdir($tmpDir1, 0755, true);
$tenantAFile = $tmpDir1 . 'tenant_probe.png';
file_put_contents($tenantAFile, 'tenant-a-sentinel');

$res1 = runExternalQrScenario($tmpDir1, true, <<<'PHP'
require_once BASE_PATH . '/lib/DynamicQrcode/DynamicQrcode.php';
$_SESSION = ['user_id' => 2, 'type' => 'admin'];
$dyn = new DynamicQrcode();
$dyn->addQrcode([
    'filename' => 'tenant_probe',
    'format' => 'png',
    'link' => 'https://example.com',
    'foreground' => '#000000',
    'background' => '#ffffff',
    'id_owner' => 2,
]);
PHP
);

assertSame(0, $res1['exitCode'], 'Subprocess exited cleanly');
assertTrue(!isset($res1['payload']['session']['failure']), 'No failure flash message (no collision error)');
assertSame('Qr code added successfully!', $res1['payload']['session']['success'] ?? null, 'Success flash message set');
assertSame(1, count($res1['payload']['inserts'] ?? []), 'One DB insert recorded');

$insert1 = $res1['payload']['inserts'][0] ?? [];
assertSame('dynamic_qrcodes', $insert1['table'] ?? null, 'Inserted into dynamic_qrcodes table');
assertSame('tenant_probe', $insert1['data']['filename'] ?? null, 'Display filename preserved in DB');
$qrcode1 = $insert1['data']['qrcode'] ?? '';
assertTrue((bool)preg_match('/^[a-f0-9]{32}\.png$/', $qrcode1), 'DB qrcode column is 32-hex .png identifier');
assertTrue(in_array($qrcode1, $res1['payload']['files'] ?? [], true), 'Randomly named PNG file written to disk');
assertTrue(in_array('tenant_probe.png', $res1['payload']['files'] ?? [], true), 'Pre-existing tenant_probe.png still present');
assertSame('tenant-a-sentinel', file_get_contents($tenantAFile), 'Pre-existing tenant_probe.png contents untouched');
removeDirectoryRecursive($tmpDir1);

// ============================================================================
// Test 2: Static QR code with pre-existing tenant_probe.png on disk
// ============================================================================
echo "=== Test 2: StaticQrcode avoids filename collision and uses 128-bit random disk ID ===\n";
$tmpDir2 = sys_get_temp_dir() . '/ext_qr_test2_' . bin2hex(random_bytes(6)) . '/';
mkdir($tmpDir2, 0755, true);
file_put_contents($tmpDir2 . 'tenant_probe.png', 'tenant-a-sentinel');

$res2 = runExternalQrScenario($tmpDir2, true, <<<'PHP'
require_once BASE_PATH . '/lib/StaticQrcode/StaticQrcode.php';
$_SESSION = ['user_id' => 2, 'type' => 'admin'];
$_POST = [
    'filename' => 'tenant_probe',
    'format' => 'png',
    'foreground' => '#000000',
    'background' => '#ffffff',
];
$st = new StaticQrcode();
$st->textQrcode('Hello World');
PHP
);

assertSame(0, $res2['exitCode'], 'Subprocess exited cleanly');
assertTrue(!isset($res2['payload']['session']['failure']), 'No failure flash message');
assertSame('Qr code added successfully!', $res2['payload']['session']['success'] ?? null, 'Success flash message set');
$insert2 = $res2['payload']['inserts'][0] ?? [];
assertSame('static_qrcodes', $insert2['table'] ?? null, 'Inserted into static_qrcodes table');
assertSame('tenant_probe', $insert2['data']['filename'] ?? null, 'Display filename preserved in DB');
$qrcode2 = $insert2['data']['qrcode'] ?? '';
assertTrue((bool)preg_match('/^[a-f0-9]{32}\.png$/', $qrcode2), 'DB qrcode column is 32-hex .png identifier');
assertTrue(in_array($qrcode2, $res2['payload']['files'] ?? [], true), 'Randomly named PNG file written to disk');
removeDirectoryRecursive($tmpDir2);

// ============================================================================
// Test 3: DB insert failure unlinks newly written file (no orphaned files)
// ============================================================================
echo "=== Test 3: DB insert failure unlinks newly written QR file ===\n";
$tmpDir3 = sys_get_temp_dir() . '/ext_qr_test3_' . bin2hex(random_bytes(6)) . '/';
mkdir($tmpDir3, 0755, true);
file_put_contents($tmpDir3 . 'tenant_probe.png', 'tenant-a-sentinel');

$res3 = runExternalQrScenario($tmpDir3, false, <<<'PHP'
require_once BASE_PATH . '/lib/DynamicQrcode/DynamicQrcode.php';
$_SESSION = ['user_id' => 2, 'type' => 'admin'];
$dyn = new DynamicQrcode();
$dyn->addQrcode([
    'filename' => 'tenant_probe',
    'format' => 'png',
    'link' => 'https://example.com',
    'foreground' => '#000000',
    'background' => '#ffffff',
    'id_owner' => 2,
]);
PHP
);

assertSame(0, $res3['exitCode'], 'Subprocess exited cleanly');
assertSame('Failed to create QR code.', $res3['payload']['session']['failure'] ?? null, 'Failure flash message set on DB insert error');
assertSame(['tenant_probe.png'], $res3['payload']['files'] ?? [], 'Newly written file unlinked; only pre-existing file remains');
removeDirectoryRecursive($tmpDir3);

// ============================================================================
// Test 4: Missing SAVED_QRCODE_DIRECTORY is created automatically
// ============================================================================
echo "=== Test 4: Missing SAVED_QRCODE_DIRECTORY is created before writing ===\n";
$tmpBase4 = sys_get_temp_dir() . '/ext_qr_test4_' . bin2hex(random_bytes(6));
$tmpDir4 = $tmpBase4 . '/nested/saved_qrcode/';

$res4 = runExternalQrScenario($tmpDir4, true, <<<'PHP'
require_once BASE_PATH . '/lib/DynamicQrcode/DynamicQrcode.php';
$_SESSION = ['user_id' => 2, 'type' => 'admin'];
$dyn = new DynamicQrcode();
$dyn->addQrcode([
    'filename' => 'auto_mkdir_test',
    'format' => 'png',
    'link' => 'https://example.com',
    'foreground' => '#000000',
    'background' => '#ffffff',
    'id_owner' => 2,
]);
PHP
);

assertSame(0, $res4['exitCode'], 'Subprocess exited cleanly');
assertSame('Qr code added successfully!', $res4['payload']['session']['success'] ?? null, 'Success when directory did not exist');
assertTrue(is_dir($tmpDir4), 'Storage directory was created');
assertSame(1, count($res4['payload']['files'] ?? []), 'One QR file created inside new directory');
removeDirectoryRecursive($tmpBase4);

// ============================================================================
// Test 5: Unwritable directory fails explicitly without calling DB insert
// ============================================================================
echo "=== Test 5: Unwritable storage directory fails cleanly without DB insert ===\n";
$tmpDir5 = sys_get_temp_dir() . '/ext_qr_test5_' . bin2hex(random_bytes(6)) . '/';
mkdir($tmpDir5, 0555, true);

$res5 = runExternalQrScenario($tmpDir5, true, <<<'PHP'
require_once BASE_PATH . '/lib/DynamicQrcode/DynamicQrcode.php';
$_SESSION = ['user_id' => 2, 'type' => 'admin'];
$dyn = new DynamicQrcode();
$dyn->addQrcode([
    'filename' => 'readonly_test',
    'format' => 'png',
    'link' => 'https://example.com',
    'foreground' => '#000000',
    'background' => '#ffffff',
    'id_owner' => 2,
]);
PHP
);

assertSame(0, $res5['exitCode'], 'Subprocess exited cleanly');
assertSame('Failed to save QR code image.', $res5['payload']['session']['failure'] ?? null, 'Explicit failure when file_put_contents returns false');
assertSame(0, count($res5['payload']['inserts'] ?? []), 'No DB insert attempted when file write fails');
removeDirectoryRecursive($tmpDir5);

echo "\nResults: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
