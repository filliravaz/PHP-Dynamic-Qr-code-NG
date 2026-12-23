<?php
/**
 * Unit tests verifying AbstractQrcodeModel inheritance and RBAC enforcement
 * across DynamicQrcode and StaticQrcode for super, admin, and unauthorized roles.
 */

$repoRoot = realpath(__DIR__ . '/..');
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

function assertSame($expected, $actual, string $message): void {
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        fwrite(STDERR, "  [FAIL] {$message} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n");
    }
}

function runSubprocess(string $phpCode): array {
    $cmd = [PHP_BINARY, '-r', $phpCode];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($proc)) {
        fwrite(STDERR, "FAIL: Could not spawn PHP subprocess\n");
        exit(1);
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
}

// Create a temporary stub directory with config/config.php and a fake Qrcode class
// so we can test AbstractQrcodeModel, DynamicQrcode, and StaticQrcode in isolation.
$stubRoot = sys_get_temp_dir() . '/abstract_qr_rbac_' . bin2hex(random_bytes(5));
mkdir($stubRoot . '/config', 0700, true);
mkdir($stubRoot . '/lib/Qrcode', 0700, true);
mkdir($stubRoot . '/lib/ICS', 0700, true);
mkdir($stubRoot . '/lib/vCard', 0700, true);
mkdir($stubRoot . '/helpers', 0700, true);

// Copy real AbstractQrcodeModel, DynamicQrcode, StaticQrcode via symlinks/requires,
// while stubbing Qrcode.php so we can inspect all calls to $qrcode_instance without DB/filesystem side effects.
file_put_contents($stubRoot . '/helpers/helpers.php', <<<'PHP'
<?php
require_once getenv('REAL_SRC_PATH') . '/helpers/helpers.php';
PHP
);

file_put_contents($stubRoot . '/lib/ICS/ICS.php', "<?php\n");
file_put_contents($stubRoot . '/lib/vCard/vCard.php', "<?php\n");
file_put_contents($stubRoot . '/lib/Qrcode/AbstractQrcodeModel.php', <<<'PHP'
<?php
require_once getenv('REAL_SRC_PATH') . '/lib/Qrcode/AbstractQrcodeModel.php';
PHP
);

file_put_contents($stubRoot . '/lib/Qrcode/Qrcode.php', <<<'PHP'
<?php
class Qrcode {
    public string $type;
    public static array $rowsById = [];
    public static array $calls = [];

    public function __construct(string $type) {
        $this->type = $type;
    }

    public function getQrcode($id) {
        self::$calls[] = ['method' => 'getQrcode', 'id' => $id];
        return self::$rowsById[(int)$id] ?? [];
    }

    public function getQrcodesByIds(array $ids, ?int $ownerId = null): array {
        self::$calls[] = ['method' => 'getQrcodesByIds', 'ids' => $ids, 'ownerId' => $ownerId];
        $result = [];
        foreach ($ids as $id) {
            if (isset(self::$rowsById[(int)$id])) {
                $row = self::$rowsById[(int)$id];
                if ($ownerId === null || (int)($row['id_owner'] ?? 0) === $ownerId) {
                    $result[] = $row;
                }
            }
        }
        return $result;
    }

    public function deleteQrcodes(array $ids, bool $async = false, ?array $prefetchedRows = null): void {
        self::$calls[] = [
            'method' => 'deleteQrcodes',
            'ids' => $ids,
            'async' => $async,
            'prefetchedCount' => $prefetchedRows === null ? null : count($prefetchedRows),
        ];
    }

    public function sanitizeFilename($filename) {
        return trim((string)$filename);
    }

    public function addQrcode($input_data, $data_to_db, $data_to_qrcode) {
        self::$calls[] = [
            'method' => 'addQrcode',
            'input_data' => $input_data,
            'data_to_db' => $data_to_db,
            'data_to_qrcode' => $data_to_qrcode,
        ];
    }

    public function setFormRecoveryContext(...$args) {}
    public function editQrcode($input_data, $data_to_db) {
        self::$calls[] = [
            'method' => 'editQrcode',
            'input_data' => $input_data,
            'data_to_db' => $data_to_db,
        ];
    }
}
PHP
);

file_put_contents($stubRoot . '/config/config.php', <<<'PHP'
<?php
if (!defined('BASE_PATH')) {
    define('BASE_PATH', getenv('STUB_BASE_PATH'));
}
if (!defined('QRCODE_GENERATOR')) {
    define('QRCODE_GENERATOR', 'external-api.qrserver.com');
}
if (!defined('READ_PATH')) {
    define('READ_PATH', 'http://localhost/read.php?id=');
}
require_once BASE_PATH . '/helpers/helpers.php';
PHP
);

register_shutdown_function(function () use ($stubRoot) {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($stubRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        if ($file->isDir()) {
            @rmdir($file->getPathname());
        } else {
            @unlink($file->getPathname());
        }
    }
    @rmdir($stubRoot);
});

function runModelScenario(string $stubRoot, string $repoRoot, string $modelRelPath, string $snippet): array {
    $code = sprintf(<<<'PHP'
set_include_path(%s . PATH_SEPARATOR . get_include_path());
putenv('STUB_BASE_PATH=' . %s);
putenv('REAL_SRC_PATH=' . %s);
require_once %s;
%s
PHP,
        var_export($stubRoot, true),
        var_export($stubRoot, true),
        var_export($repoRoot . '/src', true),
        var_export($repoRoot . '/src/lib/' . $modelRelPath, true),
        $snippet
    );
    return runSubprocess($code);
}

$models = [
    [
        'class' => 'DynamicQrcode',
        'file' => 'DynamicQrcode/DynamicQrcode.php',
        'type' => 'dynamic',
        'redirect' => 'dynamic_qrcodes.php',
    ],
    [
        'class' => 'StaticQrcode',
        'file' => 'StaticQrcode/StaticQrcode.php',
        'type' => 'static',
        'redirect' => 'static_qrcodes.php',
    ],
];

echo "=== Part 1: Inheritance & Shared Method Declaration Checks ===\n";
foreach ($models as $m) {
    $res = runModelScenario($stubRoot, $repoRoot, $m['file'], sprintf(<<<'PHP'
$ref = new ReflectionClass(%s);
$parent = $ref->getParentClass();
$sharedMethods = ['getQrcode', 'getQrcodesByIds', 'deleteQrcode', 'deleteQrcodes', 'failure', 'success', 'info'];
$declaring = [];
foreach ($sharedMethods as $name) {
    $declaring[$name] = $ref->getMethod($name)->getDeclaringClass()->getName();
}
$obj = new %s();
$redirectMethod = $ref->getMethod('getRedirectPage');
$redirectMethod->setAccessible(true);
$prop = $ref->getProperty('qrcode_instance');
$prop->setAccessible(true);
echo json_encode([
    'parent' => $parent ? $parent->getName() : null,
    'parentAbstract' => $parent ? $parent->isAbstract() : false,
    'declaring' => $declaring,
    'redirect' => $redirectMethod->invoke($obj),
    'qrcodeType' => $prop->getValue($obj)->type,
]);
PHP,
        var_export($m['class'], true),
        $m['class']
    ));
    assertSame(0, $res['code'], "{$m['class']}: Reflection check exited cleanly (stderr={$res['stderr']})");
    $data = json_decode($res['stdout'], true);
    assertSame('AbstractQrcodeModel', $data['parent'] ?? null, "{$m['class']} extends AbstractQrcodeModel");
    assertSame(true, $data['parentAbstract'] ?? false, "AbstractQrcodeModel is abstract");
    assertSame($m['redirect'], $data['redirect'] ?? null, "{$m['class']}::getRedirectPage() returns {$m['redirect']}");
    assertSame($m['type'], $data['qrcodeType'] ?? null, "{$m['class']} initializes Qrcode('{$m['type']}')");
    foreach (['getQrcode', 'getQrcodesByIds', 'deleteQrcode', 'deleteQrcodes', 'failure', 'success', 'info'] as $methodName) {
        assertSame(
            'AbstractQrcodeModel',
            $data['declaring'][$methodName] ?? null,
            "{$m['class']}::{$methodName}() is declared on AbstractQrcodeModel"
        );
    }
}

echo "\n=== Part 2: deleteQrcodes() & deleteQrcode() RBAC Enforcement ===\n";
foreach ($models as $m) {
    $res = runModelScenario($stubRoot, $repoRoot, $m['file'], sprintf(<<<'PHP'
$obj = new %s();
$results = [];

// 2a. superadmin can delete any IDs (including another user's records)
Qrcode::$calls = [];
Qrcode::$rowsById = [
    10 => ['id' => 10, 'id_owner' => 99],
    11 => ['id' => 11, 'id_owner' => 42],
];
$_SESSION = ['type' => 'super', 'user_id' => 1];
$obj->deleteQrcodes([10, '11', 10, -5, 'bad'], true);
$results['super_calls'] = Qrcode::$calls;

// 2b. admin can delete own records
Qrcode::$calls = [];
Qrcode::$rowsById = [
    20 => ['id' => 20, 'id_owner' => 7],
    21 => ['id' => 21, 'id_owner' => 7],
];
$_SESSION = ['type' => 'admin', 'user_id' => 7];
$obj->deleteQrcodes([20, 21], true);
$results['admin_own_calls'] = Qrcode::$calls;

// 2c. admin cannot delete another user's record
Qrcode::$calls = [];
Qrcode::$rowsById = [
    30 => ['id' => 30, 'id_owner' => 7],
    31 => ['id' => 31, 'id_owner' => 8],
];
$_SESSION = ['type' => 'admin', 'user_id' => 7];
try {
    $obj->deleteQrcodes([30, 31], true);
    $results['admin_other'] = null;
} catch (\RuntimeException $e) {
    $results['admin_other'] = ['code' => $e->getCode(), 'msg' => $e->getMessage()];
}
$results['admin_other_delete_called'] = array_values(array_filter(Qrcode::$calls, fn($c) => $c['method'] === 'deleteQrcodes'));

// 2d. admin cannot delete nonexistent / null-owner record
Qrcode::$calls = [];
Qrcode::$rowsById = [
    40 => ['id' => 40, 'id_owner' => null],
];
$_SESSION = ['type' => 'admin', 'user_id' => 7];
try {
    $obj->deleteQrcodes([40], true);
    $results['admin_null_owner'] = null;
} catch (\RuntimeException $e) {
    $results['admin_null_owner'] = ['code' => $e->getCode(), 'msg' => $e->getMessage()];
}

// 2e. unauthorized role ('user' and empty) rejected with 403 Unauthorized before any DB call
foreach (['user', '', null] as $idx => $badRole) {
    Qrcode::$calls = [];
    $_SESSION = $badRole === null ? ['user_id' => 7] : ['type' => $badRole, 'user_id' => 7];
    try {
        $obj->deleteQrcode(20, true);
        $results["unauth_{$idx}"] = null;
    } catch (\RuntimeException $e) {
        $results["unauth_{$idx}"] = [
            'code' => $e->getCode(),
            'msg' => $e->getMessage(),
            'calls' => Qrcode::$calls,
        ];
    }
}

echo json_encode($results);
PHP,
        $m['class']
    ));
    assertSame(0, $res['code'], "{$m['class']}: deleteQrcodes RBAC test exited cleanly (stderr={$res['stderr']})");
    $data = json_decode($res['stdout'], true);

    assertSame(1, count($data['super_calls']), "{$m['class']}: superadmin calls Qrcode::deleteQrcodes directly");
    assertSame([10, 11], $data['super_calls'][0]['ids'], "{$m['class']}: superadmin deduplicates and filters valid IDs");

    assertSame(2, count($data['admin_own_calls']), "{$m['class']}: admin fetches rows then deletes own IDs");
    assertSame('deleteQrcodes', $data['admin_own_calls'][1]['method'], "{$m['class']}: admin invokes deleteQrcodes on own IDs");
    assertSame(2, $data['admin_own_calls'][1]['prefetchedCount'], "{$m['class']}: admin passes prefetched rows to deleteQrcodes");

    assertSame(403, $data['admin_other']['code'] ?? null, "{$m['class']}: admin deleting another user's QR throws 403");
    assertSame(
        "You cannot delete this qrcode because it's of another user",
        $data['admin_other']['msg'] ?? null,
        "{$m['class']}: admin deleting another user's QR returns expected error message"
    );
    assertSame([], $data['admin_other_delete_called'], "{$m['class']}: deleteQrcodes not invoked when another user's QR is in batch");

    assertSame(403, $data['admin_null_owner']['code'] ?? null, "{$m['class']}: admin deleting unowned QR throws 403");
    assertSame(
        'You cannot delete this qrcode',
        $data['admin_null_owner']['msg'] ?? null,
        "{$m['class']}: admin deleting unowned QR returns expected error message"
    );

    foreach ([0, 1, 2] as $idx) {
        assertSame(403, $data["unauth_{$idx}"]['code'] ?? null, "{$m['class']}: unauthorized role #{$idx} throws 403");
        assertSame('Unauthorized', $data["unauth_{$idx}"]['msg'] ?? null, "{$m['class']}: unauthorized role #{$idx} returns Unauthorized");
        assertSame([], $data["unauth_{$idx}"]['calls'] ?? null, "{$m['class']}: unauthorized role #{$idx} makes no Qrcode calls");
    }
}

echo "\n=== Part 3: editQrcode() Ownership & addQrcode() Owner Assignment ===\n";
foreach ($models as $m) {
    // 3a. Superadmin editing another user's QR code & reassigning owner
    $editPayload = $m['class'] === 'DynamicQrcode'
        ? "['id' => '15', 'id_owner' => '99', 'filename' => 'renamed', 'link' => 'https://example.com', 'state' => 'enable']"
        : "['id' => '15', 'id_owner' => '99', 'filename' => 'renamed']";

    $resSuper = runModelScenario($stubRoot, $repoRoot, $m['file'], sprintf(<<<'PHP'
$obj = new %s();
Qrcode::$rowsById = [15 => ['id' => 15, 'id_owner' => 5]];
$_SESSION = ['type' => 'super', 'user_id' => 1];
$obj->editQrcode(%s);
echo json_encode(Qrcode::$calls);
PHP,
        $m['class'],
        $editPayload
    ));
    assertSame(0, $resSuper['code'], "{$m['class']}: superadmin editQrcode exited cleanly (stderr={$resSuper['stderr']})");
    $superCalls = json_decode($resSuper['stdout'], true);
    assertSame('editQrcode', $superCalls[1]['method'] ?? null, "{$m['class']}: superadmin editQrcode delegates to Qrcode::editQrcode");
    assertSame(15, $superCalls[1]['input_data']['id'] ?? null, "{$m['class']}: superadmin editQrcode normalizes id to int");
    assertSame(99, $superCalls[1]['data_to_db']['id_owner'] ?? null, "{$m['class']}: superadmin editQrcode can reassign id_owner");

    // 3b. Admin editing own QR code cannot spoof id_owner
    $resAdminOwn = runModelScenario($stubRoot, $repoRoot, $m['file'], sprintf(<<<'PHP'
$obj = new %s();
Qrcode::$rowsById = [15 => ['id' => 15, 'id_owner' => 5]];
$_SESSION = ['type' => 'admin', 'user_id' => 5];
$obj->editQrcode(%s);
echo json_encode(Qrcode::$calls);
PHP,
        $m['class'],
        $editPayload
    ));
    assertSame(0, $resAdminOwn['code'], "{$m['class']}: admin own editQrcode exited cleanly (stderr={$resAdminOwn['stderr']})");
    $adminOwnCalls = json_decode($resAdminOwn['stdout'], true);
    assertSame(5, $adminOwnCalls[1]['data_to_db']['id_owner'] ?? null, "{$m['class']}: admin editQrcode pins id_owner to session user_id");

    // 3c. Admin editing another user's QR code fails with flash message and exits before Qrcode::editQrcode
    $resAdminOther = runModelScenario($stubRoot, $repoRoot, $m['file'], sprintf(<<<'PHP'
$obj = new %s();
Qrcode::$rowsById = [15 => ['id' => 15, 'id_owner' => 8]];
$_SESSION = ['type' => 'admin', 'user_id' => 5];
register_shutdown_function(function () {
    echo json_encode([
        'failure' => $_SESSION['failure'] ?? null,
        'calls' => Qrcode::$calls,
    ]);
});
$obj->editQrcode(%s);
PHP,
        $m['class'],
        $editPayload
    ));
    $adminOtherData = json_decode($resAdminOther['stdout'], true);
    assertSame(
        'You cannot edit this qrcode because it belongs to another user',
        $adminOtherData['failure'] ?? null,
        "{$m['class']}: admin editing another user's QR sets expected failure flash"
    );
    $editCalled = array_filter($adminOtherData['calls'] ?? [], fn($c) => $c['method'] === 'editQrcode');
    assertSame(0, count($editCalled), "{$m['class']}: Qrcode::editQrcode not called when admin does not own record");

    // 3d. addQrcode owner assignment for super vs admin
    $addSnippet = $m['class'] === 'DynamicQrcode'
        ? <<<'PHP'
$obj = new DynamicQrcode();
$_SESSION = ['type' => 'super', 'user_id' => 1];
$obj->addQrcode(['id_owner' => '42', 'filename' => 'f1', 'link' => 'https://example.com', 'format' => 'png']);
$superOwner = Qrcode::$calls[0]['data_to_db']['id_owner'];

Qrcode::$calls = [];
$_SESSION = ['type' => 'admin', 'user_id' => 7];
$obj->addQrcode(['id_owner' => '42', 'filename' => 'f2', 'link' => 'https://example.com', 'format' => 'png']);
$adminOwner = Qrcode::$calls[0]['data_to_db']['id_owner'];
echo json_encode(['superOwner' => $superOwner, 'adminOwner' => $adminOwner]);
PHP
        : <<<'PHP'
$obj = new StaticQrcode();
$_SESSION = ['type' => 'super', 'user_id' => 1];
$_POST = ['id_owner' => '42', 'filename' => 'f1', 'format' => 'png'];
$obj->textQrcode('hello');
$superOwner = Qrcode::$calls[0]['data_to_db']['id_owner'];

Qrcode::$calls = [];
$_SESSION = ['type' => 'admin', 'user_id' => 7];
$_POST = ['id_owner' => '42', 'filename' => 'f2', 'format' => 'png'];
$obj->textQrcode('hello');
$adminOwner = Qrcode::$calls[0]['data_to_db']['id_owner'];
echo json_encode(['superOwner' => $superOwner, 'adminOwner' => $adminOwner]);
PHP;

    $resAdd = runModelScenario($stubRoot, $repoRoot, $m['file'], $addSnippet);
    assertSame(0, $resAdd['code'], "{$m['class']}: addQrcode owner assignment test exited cleanly (stderr={$resAdd['stderr']})");
    $addData = json_decode($resAdd['stdout'], true);
    assertSame(42, $addData['superOwner'] ?? null, "{$m['class']}: superadmin create respects explicit id_owner");
    assertSame(7, $addData['adminOwner'] ?? null, "{$m['class']}: admin create pins id_owner to session user_id");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
