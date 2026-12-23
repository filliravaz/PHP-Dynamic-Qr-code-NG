<?php
/**
 * Regression test for action-specific bulk bar, accessible bulk delete modal,
 * partial bulk download reporting, and bulk delete session flash persistence.
 *
 * Usage:
 *   php tests/BulkActionFeedbackTest.php
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
$srcDir = $repoRoot . '/src';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', $srcDir);
}

require_once BASE_PATH . '/helpers/helpers.php';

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

function loadDom(string $html): array {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return [$dom, new DOMXPath($dom)];
}

function removeDirRecursive(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if ($items !== false) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                removeDirRecursive($path);
            } else {
                @unlink($path);
            }
        }
    }
    @rmdir($dir);
}

echo "=== Part 1: Template Rendering (bulk_action_bar, table_dynamic, table_static, bulk_delete_modal) ===\n";

$_SESSION = [
    'type' => 'super',
    'user_id' => 1,
    'csrf_token' => 'test_bulk_csrf_token',
];
$page = 1;
$total_pages = 1;

$rows = [
    [
        'id' => 104,
        'id_owner' => 1,
        'owner_username' => 'admin',
        'filename' => 'summer-promo',
        'identifier' => 'sum26',
        'link' => 'https://example.com/summer-sale',
        'scan' => 1248,
        'state' => 'enable',
    ],
];
ob_start();
include BASE_PATH . '/forms/table_dynamic.php';
$dynamicHtml = ob_get_clean();
[, $dynXpath] = loadDom($dynamicHtml);

assertSame(0, $dynXpath->query('//*[@id="bulk-action-select"]')->length, 'table_dynamic.php omits legacy #bulk-action-select dropdown');
assertSame(1, $dynXpath->query('//*[@id="bulk-selected-count"]')->length, 'table_dynamic.php renders #bulk-selected-count');
assertSame(1, $dynXpath->query('//button[@id="bulk-clear-btn"]')->length, 'table_dynamic.php renders #bulk-clear-btn');
assertSame(1, $dynXpath->query('//button[@id="bulk-download-btn"]')->length, 'table_dynamic.php renders #bulk-download-btn');
assertSame(1, $dynXpath->query('//button[@id="bulk-delete-btn"]')->length, 'table_dynamic.php renders #bulk-delete-btn');

$dynCb = $dynXpath->query('//input[@id="select-row-104"]');
assertSame(1, $dynCb->length, 'table_dynamic.php renders row checkbox #select-row-104');
assertSame('summer-promo', $dynCb->item(0)?->getAttribute('data-filename'), 'table_dynamic.php row checkbox exposes data-filename');

$dynModal = $dynXpath->query('//div[@id="bulk-delete-modal"]');
assertSame(1, $dynModal->length, 'table_dynamic.php includes #bulk-delete-modal');
assertSame('dynamic', $dynModal->item(0)?->getAttribute('data-type'), 'table_dynamic.php #bulk-delete-modal has data-type="dynamic"');
assertSame('dialog', $dynModal->item(0)?->getAttribute('role'), '#bulk-delete-modal has role="dialog"');
assertSame('true', $dynModal->item(0)?->getAttribute('aria-modal'), '#bulk-delete-modal has aria-modal="true"');
assertSame(1, $dynXpath->query('//div[@id="bulk-delete-modal"]//h2[@id="bulk-delete-modal-title"]')->length, '#bulk-delete-modal uses h2.modal-title');
assertSame(1, $dynXpath->query('//div[@id="bulk-delete-modal"]//ul[@id="bulk-delete-preview-list"]')->length, '#bulk-delete-modal includes preview list');
assertSame(1, $dynXpath->query('//div[@id="bulk-delete-modal"]//button[@id="bulk-delete-confirm-btn"]')->length, '#bulk-delete-modal includes confirm button');

$rows = [
    [
        'id' => 201,
        'id_owner' => 1,
        'owner_username' => 'admin',
        'filename' => 'lobby-wifi',
        'type' => 'wifi',
        'content' => 'WIFI:T:WPA;S:Guest;;',
    ],
];
ob_start();
include BASE_PATH . '/forms/table_static.php';
$staticHtml = ob_get_clean();
[, $statXpath] = loadDom($staticHtml);

$statCb = $statXpath->query('//input[@id="select-row-201"]');
assertSame(1, $statCb->length, 'table_static.php renders row checkbox #select-row-201');
assertSame('lobby-wifi', $statCb->item(0)?->getAttribute('data-filename'), 'table_static.php row checkbox exposes data-filename');
$statModal = $statXpath->query('//div[@id="bulk-delete-modal"]');
assertSame(1, $statModal->length, 'table_static.php includes #bulk-delete-modal');
assertSame('static', $statModal->item(0)?->getAttribute('data-type'), 'table_static.php #bulk-delete-modal has data-type="static"');

echo "\n=== Part 2: bulk_action.php Partial Download & Bulk Delete Flash Persistence ===\n";

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qr_bulk_test_' . bin2hex(random_bytes(6));
$sandboxSrc = $tmpDir . '/src';
$savedDir = $tmpDir . '/saved_qrcode/';
$sessDir = $tmpDir . '/sessions';
mkdir($sandboxSrc . '/config', 0700, true);
mkdir($sandboxSrc . '/includes', 0700, true);
mkdir($sandboxSrc . '/lib/DynamicQrcode', 0700, true);
mkdir($sandboxSrc . '/lib/StaticQrcode', 0700, true);
mkdir($sandboxSrc . '/helpers', 0700, true);
mkdir($savedDir, 0700, true);
mkdir($sessDir, 0700, true);

try {
    copy($srcDir . '/bulk_action.php', $sandboxSrc . '/bulk_action.php');
    copy($srcDir . '/helpers/helpers.php', $sandboxSrc . '/helpers/helpers.php');

    // Create 2 valid PNG files on disk
    file_put_contents($savedDir . 'ok1.png', str_repeat('A', 64));
    file_put_contents($savedDir . 'ok2.png', str_repeat('B', 64));

    // Stub config.php, auth_validate.php, DynamicQrcode.php, StaticQrcode.php
    file_put_contents($sandboxSrc . '/config/config.php', '<?php
define("BASE_PATH", dirname(__DIR__));
define("SAVED_QRCODE_DIRECTORY", getenv("TEST_SAVED_DIR"));
session_save_path(getenv("TEST_SESS_DIR"));
session_id(getenv("TEST_SESS_ID"));
require_once BASE_PATH . "/helpers/helpers.php";
function getDbInstance() { return new stdClass(); }
');

    file_put_contents($sandboxSrc . '/includes/auth_validate.php', '<?php
// Authenticated stub
');

    $stubClassCode = '<?php
class __CLASSNAME__ {
    public function getQrcodesByIds(array $ids, ?int $ownerId = null): array {
        $all = json_decode(getenv("TEST_ROWS_JSON") ?: "[]", true);
        $out = [];
        foreach ($all as $r) {
            if (in_array((int)$r["id"], $ids, true)) {
                $out[] = $r;
            }
        }
        return $out;
    }
    public function deleteQrcodes(array $ids, bool $async = false): void {
        if (getenv("TEST_DELETE_FAIL") === "1") {
            throw new \RuntimeException("You cannot delete this qrcode because it\'s of another user", 403);
        }
    }
}
';
    file_put_contents($sandboxSrc . '/lib/DynamicQrcode/DynamicQrcode.php', str_replace('__CLASSNAME__', 'DynamicQrcode', $stubClassCode));
    file_put_contents($sandboxSrc . '/lib/StaticQrcode/StaticQrcode.php', str_replace('__CLASSNAME__', 'StaticQrcode', $stubClassCode));

    $runBulkRequest = function (string $sessId, array $payload, array $rowsData, array $extraEnv = []) use ($sandboxSrc, $savedDir, $sessDir): array {
        $runner = $sandboxSrc . '/_run_req.php';
        file_put_contents($runner, '<?php
$_SERVER["REQUEST_METHOD"] = "POST";
$_SERVER["HTTP_X_CSRF_TOKEN"] = getenv("TEST_CSRF_HEADER") ?: "";
class TestInputStream {
    public $context;
    private int $pos = 0;
    private string $data = "";
    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool {
        $this->data = getenv("TEST_BODY") ?: "";
        $this->pos = 0;
        return true;
    }
    public function stream_read(int $count): string {
        $chunk = substr($this->data, $this->pos, $count);
        $this->pos += strlen($chunk);
        return $chunk;
    }
    public function stream_eof(): bool {
        return $this->pos >= strlen($this->data);
    }
    public function stream_stat(): array { return []; }
}
stream_wrapper_unregister("php");
stream_wrapper_register("php", TestInputStream::class);
chdir(__DIR__);
require __DIR__ . "/bulk_action.php";
');

        $env = array_merge($_ENV, getenv() ?: [], [
            'TEST_SAVED_DIR' => $savedDir,
            'TEST_SESS_DIR' => $sessDir,
            'TEST_SESS_ID' => $sessId,
            'TEST_ROWS_JSON' => json_encode($rowsData),
            'TEST_BODY' => json_encode($payload),
            'TEST_CSRF_HEADER' => (string)($payload['csrf_token'] ?? ''),
        ], $extraEnv);

        $proc = proc_open(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $sandboxSrc,
            $env
        );
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        return [
            'exitCode' => $exitCode,
            'stdout' => $stdout !== false ? $stdout : '',
            'stderr' => $stderr !== false ? $stderr : '',
            'json' => json_decode(trim($stdout !== false ? $stdout : ''), true),
        ];
    };

    $seedSession = function (string $sessId) use ($sessDir): string {
        $token = bin2hex(random_bytes(32));
        $code = 'session_save_path(getenv("SDIR")); session_id(getenv("SID")); session_start(); $_SESSION["user_logged_in"] = true; $_SESSION["user_id"] = 1; $_SESSION["type"] = "super"; $_SESSION["csrf_token"] = getenv("TOK"); session_write_close();';
        $proc = proc_open(
            escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $sessDir,
            array_merge($_ENV, getenv() ?: [], ['SDIR' => $sessDir, 'SID' => $sessId, 'TOK' => $token])
        );
        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        return $token;
    };

    $readSession = function (string $sessId) use ($sessDir): array {
        $code = 'session_save_path(getenv("SDIR")); session_id(getenv("SID")); session_start(["read_and_close" => true]); echo json_encode($_SESSION);';
        $proc = proc_open(
            escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $sessDir,
            array_merge($_ENV, getenv() ?: [], ['SDIR' => $sessDir, 'SID' => $sessId])
        );
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        return json_decode(trim($out ?: '{}'), true) ?: [];
    };

    // 2.1 Partial bulk download (2 present, 2 missing)
    $sess1 = 'bulkdl' . bin2hex(random_bytes(6));
    $tok1 = $seedSession($sess1);
    $dlRows = [
        ['id' => 1, 'filename' => 'summer-promo', 'qrcode' => 'ok1.png'],
        ['id' => 2, 'filename' => 'lobby-wifi', 'qrcode' => 'ok2.png'],
        ['id' => 3, 'filename' => 'missing-poster', 'qrcode' => 'does-not-exist.png'],
        ['id' => 4, 'filename' => 'empty-entry', 'qrcode' => ''],
    ];
    $res1 = $runBulkRequest($sess1, [
        'action' => 'download',
        'type' => 'dynamic',
        'params' => [1, 2, 3, 4],
        'csrf_token' => $tok1,
    ], $dlRows);
    assertSame(0, $res1['exitCode'], 'Partial download request exited cleanly');
    assertSame(200, $res1['json']['status'] ?? null, 'Partial download returns HTTP 200 status in JSON');
    assertSame(2, $res1['json']['included_count'] ?? null, 'Partial download reports included_count = 2');
    assertSame(2, $res1['json']['skipped_count'] ?? null, 'Partial download reports skipped_count = 2');
    assertSame(['missing-poster', 'empty-entry'], $res1['json']['skipped_items'] ?? null, 'Partial download reports skipped_items filenames');
    assertTrue(!empty($res1['json']['csrf_token']) && $res1['json']['csrf_token'] !== $tok1, 'Partial download rotates CSRF token');

    // 2.2 Capped skipped_items (> 10 missing files)
    $tok1Next = (string)($res1['json']['csrf_token'] ?? '');
    $manyMissingRows = [['id' => 1, 'filename' => 'valid-one', 'qrcode' => 'ok1.png']];
    $manyIds = [1];
    for ($i = 2; $i <= 13; $i++) {
        $manyMissingRows[] = ['id' => $i, 'filename' => 'missing-' . $i, 'qrcode' => 'nofile-' . $i . '.png'];
        $manyIds[] = $i;
    }
    $resCap = $runBulkRequest($sess1, [
        'action' => 'download',
        'type' => 'dynamic',
        'params' => $manyIds,
        'csrf_token' => $tok1Next,
    ], $manyMissingRows);
    assertSame(1, $resCap['json']['included_count'] ?? null, 'Capped download reports included_count = 1');
    assertSame(12, $resCap['json']['skipped_count'] ?? null, 'Capped download reports skipped_count = 12');
    assertSame(10, count($resCap['json']['skipped_items'] ?? []), 'Capped download caps skipped_items at 10 entries');

    // 2.3 All files missing -> HTTP 400 with skipped counts
    $tok1AfterCap = (string)($resCap['json']['csrf_token'] ?? '');
    $resNone = $runBulkRequest($sess1, [
        'action' => 'download',
        'type' => 'dynamic',
        'params' => [3, 4],
        'csrf_token' => $tok1AfterCap,
    ], $dlRows);
    assertSame(400, $resNone['json']['status'] ?? null, 'All-missing download returns status 400');
    assertSame(0, $resNone['json']['included_count'] ?? null, 'All-missing download reports included_count = 0');
    assertSame(2, $resNone['json']['skipped_count'] ?? null, 'All-missing download reports skipped_count = 2');

    // 2.4 Bulk delete (3 dynamic QR codes) -> flash message persisted & CSRF rotated
    $sess2 = 'bulkdel' . bin2hex(random_bytes(6));
    $tok2 = $seedSession($sess2);
    $delRows = [
        ['id' => 10, 'filename' => 'qr-a'],
        ['id' => 11, 'filename' => 'qr-b'],
        ['id' => 12, 'filename' => 'qr-c'],
    ];
    $resDel = $runBulkRequest($sess2, [
        'action' => 'delete',
        'type' => 'dynamic',
        'params' => [10, 11, 12],
        'csrf_token' => $tok2,
    ], $delRows);
    assertSame(200, $resDel['json']['status'] ?? null, 'Bulk delete returns status 200');
    assertSame(3, $resDel['json']['deleted_count'] ?? null, 'Bulk delete returns deleted_count = 3');
    $sessAfterDel = $readSession($sess2);
    assertSame('3 dynamic QR codes were permanently deleted.', $sessAfterDel['success'] ?? null, 'Bulk delete persists exact flash success message in session');
    assertTrue(!empty($sessAfterDel['csrf_token']) && $sessAfterDel['csrf_token'] !== $tok2, 'Bulk delete persists rotated CSRF token in session');

    // 2.5 Single bulk delete (1 static QR code) -> singular flash message
    $tok2Next = (string)($sessAfterDel['csrf_token'] ?? '');
    $resDel1 = $runBulkRequest($sess2, [
        'action' => 'delete',
        'type' => 'static',
        'params' => [10],
        'csrf_token' => $tok2Next,
    ], $delRows);
    assertSame(200, $resDel1['json']['status'] ?? null, 'Single static bulk delete returns status 200');
    assertSame(1, $resDel1['json']['deleted_count'] ?? null, 'Single static bulk delete returns deleted_count = 1');
    $sessAfterDel1 = $readSession($sess2);
    assertSame('1 static QR code was permanently deleted.', $sessAfterDel1['success'] ?? null, 'Single static bulk delete persists singular flash success message');
} finally {
    removeDirRecursive($tmpDir);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
