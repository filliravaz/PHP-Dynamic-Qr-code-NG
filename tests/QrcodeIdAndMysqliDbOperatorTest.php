<?php
/**
 * Regression tests for:
 * 1. MysqliDb::where() / having() SQL operator allowlist enforcement.
 * 2. Qrcode::getQrcode() integer ID validation (both Qrcode.php and Qrcode-endroid.php).
 * 3. DynamicQrcode / StaticQrcode / Qrcode async deleteQrcode($id, true) throwing RuntimeException on invalid IDs.
 */

if (!defined('DATABASE_PREFIX')) {
    define('DATABASE_PREFIX', 'qr_');
}

require_once __DIR__ . '/../src/lib/MysqliDb/MysqliDb.php';

function assertTrue(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertThrows(string $expectedClass, callable $fn, string $message): void {
    try {
        $fn();
    } catch (\Throwable $e) {
        if ($e instanceof $expectedClass) {
            return;
        }
        fwrite(STDERR, "FAIL: {$message} (expected {$expectedClass}, got " . get_class($e) . ": {$e->getMessage()})\n");
        exit(1);
    }
    fwrite(STDERR, "FAIL: {$message} (no exception thrown)\n");
    exit(1);
}

/**
 * Lightweight MysqliDb subclass that compiles queries without needing a live MySQL connection.
 */
class OfflineMysqliDb extends MysqliDb {
    public string $compiledSql = '';
    public array $compiledParams = [];

    public function __construct() {
        // Intentionally skip parent::__construct() so no DB connection is attempted.
    }

    public function compileSelect(string $table, ?int $numRows = 1): string {
        $this->_query = 'SELECT * FROM ' . self::$prefix . $table;
        $this->_buildCondition('WHERE', $this->_where);
        $this->_buildGroupBy();
        $this->_buildCondition('HAVING', $this->_having);
        $this->_buildOrderBy();
        $this->_buildLimit($numRows);
        $this->compiledSql = $this->_query;
        $this->compiledParams = $this->_bindParams;
        $sql = $this->_query;
        $this->reset();
        return $sql;
    }
}

// --- 1. MysqliDb::where() operator allowlist tests ---

$db = new OfflineMysqliDb();

// Reject associative-array operator injection
$marker = 'INERT_OP_MARKER';
assertThrows(
    \InvalidArgumentException::class,
    function () use ($db, $marker) {
        $db->where('id', [$marker => 1]);
    },
    'MysqliDb::where must reject associative-array operator injection'
);

// Reject SQL injection strings passed as explicit operator
foreach ([
    '= 1 OR 1=1 --',
    '= ? UNION SELECT 1 --',
    'INERT_OP_MARKER',
    '==',
    '; DROP TABLE users --',
    '',
    '   ',
] as $badOp) {
    assertThrows(
        \InvalidArgumentException::class,
        function () use ($db, $badOp) {
            $db->where('id', 1, $badOp);
        },
        "MysqliDb::where must reject disallowed operator: {$badOp}"
    );
}

// Reject non-string array key (e.g. int key 1 triggers legacy operator path because 1 != "0")
assertThrows(
    \InvalidArgumentException::class,
    function () use ($db) {
        $db->where('id', [1 => 'injected']);
    },
    'MysqliDb::where must reject non-string operator keys'
);

// Reject disallowed operator in having()
assertThrows(
    \InvalidArgumentException::class,
    function () use ($db, $marker) {
        $db->having('cnt', [$marker => 1]);
    },
    'MysqliDb::having must reject disallowed operator'
);

// Verify all legitimate operators still work (including lowercase and whitespace-trimmed)
$validScalarOps = ['=', '!=', '<>', '<=>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE', 'like', 'IS', 'IS NOT', 'REGEXP', 'NOT REGEXP'];
foreach ($validScalarOps as $op) {
    $db = new OfflineMysqliDb();
    $db->where('col', 'val', $op);
    $sql = $db->compileSelect('dynamic_qrcodes');
    $expectedOp = strtoupper(trim($op));
    assertTrue(str_contains($sql, "col {$expectedOp} ?"), "Expected compiled SQL to contain 'col {$expectedOp} ?', got: {$sql}");
}

// IN / NOT IN (including lowercase 'in' used inside MysqliDb::tableExists)
foreach (['IN', 'in', 'NOT IN', 'not in'] as $op) {
    $db = new OfflineMysqliDb();
    $db->where('id', [1, 2, 3], $op);
    $sql = $db->compileSelect('dynamic_qrcodes', null);
    $expectedOp = strtoupper(trim($op));
    assertTrue(str_contains($sql, "id {$expectedOp} ( ?, ?, ? )"), "Expected IN SQL for {$op}, got: {$sql}");
}

// BETWEEN / NOT BETWEEN
foreach (['BETWEEN', 'NOT BETWEEN'] as $op) {
    $db = new OfflineMysqliDb();
    $db->where('id', [1, 10], $op);
    $sql = $db->compileSelect('dynamic_qrcodes', null);
    assertTrue(str_contains($sql, "id {$op} ? AND ?"), "Expected BETWEEN SQL for {$op}, got: {$sql}");
}

// Raw parameterized clause with 0-indexed array (used by helpers.php and search_order.php)
$db = new OfflineMysqliDb();
$db->where('attempted_at >= ?', ['2026-01-01 00:00:00']);
$sql = $db->compileSelect('login_attempts', null);
assertTrue(str_contains($sql, 'WHERE  attempted_at >= ?'), "Expected raw parameterized WHERE clause, got: {$sql}");
assertTrue($db->compiledParams === ['s', '2026-01-01 00:00:00'], 'Expected bound params for raw WHERE clause');

// orHaving with default null operator
$db = new OfflineMysqliDb();
$db->having('COUNT(*) > 1')->orHaving('SUM(scan) > 10');
$sql = $db->compileSelect('dynamic_qrcodes', null);
assertTrue(str_contains($sql, 'HAVING  COUNT(*) > 1 OR SUM(scan) > 10'), "Expected HAVING SQL, got: {$sql}");

echo "OK: MysqliDb operator allowlist checks passed.\n";

// --- 2. Subprocess regression tests for Qrcode.php and Qrcode-endroid.php ---

function runPhpSubprocess(string $code): array {
    $cmd = [PHP_BINARY, '-r', $code];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes);
    assertTrue(is_resource($proc), 'Failed to start PHP subprocess');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);
    return ['code' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
}

$repoRoot = realpath(__DIR__ . '/..');
$stubDir = sys_get_temp_dir() . '/qrcode_test_stub_' . bin2hex(random_bytes(4));
mkdir($stubDir . '/config', 0700, true);
file_put_contents($stubDir . '/config/config.php', <<<'PHP'
<?php
if (!defined('DATABASE_PREFIX')) {
    define('DATABASE_PREFIX', 'qr_');
}
if (!defined('BASE_PATH')) {
    define('BASE_PATH', getenv('TEST_SRC_PATH'));
}
if (!defined('SAVED_QRCODE_DIRECTORY')) {
    define('SAVED_QRCODE_DIRECTORY', sys_get_temp_dir() . '/');
}
if (!defined('READ_PATH')) {
    define('READ_PATH', 'http://localhost/read.php?id=');
}
if (!defined('QRCODE_GENERATOR')) {
    define('QRCODE_GENERATOR', getenv('TEST_QRCODE_GENERATOR') ?: 'external-api.qrserver.com');
}
require_once BASE_PATH . '/lib/MysqliDb/MysqliDb.php';

class RecordingMysqliDb extends MysqliDb {
    public static array $queries = [];
    public static array $whereArgs = [];
    public static ?array $nextRow = null;

    public function __construct() {}

    public function where($whereProp, $whereValue = 'DBNULL', $operator = '=', $cond = 'AND') {
        self::$whereArgs[] = [$whereProp, $whereValue, $operator, $cond];
        return parent::where($whereProp, $whereValue, $operator, $cond);
    }

    public function getOne($tableName, $columns = '*') {
        $this->_query = 'SELECT ' . (is_array($columns) ? implode(', ', $columns) : $columns) . ' FROM ' . self::$prefix . $tableName;
        $this->_buildCondition('WHERE', $this->_where);
        $this->_buildLimit(1);
        self::$queries[] = ['sql' => $this->_query, 'params' => $this->_bindParams];
        $this->reset();
        return self::$nextRow;
    }
}

function getDbInstance() {
    return new RecordingMysqliDb();
}

if (!function_exists('withSessionWrite')) {
    function withSessionWrite(callable $callback) {
        return $callback();
    }
}
PHP
);

$cleanup = function () use ($stubDir) {
    @unlink($stubDir . '/config/config.php');
    @rmdir($stubDir . '/config');
    @rmdir($stubDir);
};
register_shutdown_function($cleanup);

foreach (['Qrcode.php', 'Qrcode-endroid.php'] as $qrcodeFile) {
    // 2a. Associative array marker passed to Qrcode::getQrcode() must be rejected before SQL compilation
    $code = sprintf(<<<'PHP'
set_include_path(%s . PATH_SEPARATOR . get_include_path());
putenv('TEST_SRC_PATH=' . %s);
require_once %s;
$_SESSION = [];
register_shutdown_function(function () {
    echo json_encode([
        'failure' => $_SESSION['failure'] ?? null,
        'queries' => RecordingMysqliDb::$queries,
        'whereArgs' => RecordingMysqliDb::$whereArgs,
    ]);
});
$marker = 'INERT_OP_MARKER';
$qr = new Qrcode('dynamic');
$qr->getQrcode([$marker => 1]);
PHP,
        var_export($stubDir, true),
        var_export($repoRoot . '/src', true),
        var_export($repoRoot . '/src/lib/Qrcode/' . $qrcodeFile, true)
    );
    $res = runPhpSubprocess($code);
    $data = json_decode($res['stdout'], true);
    assertTrue(is_array($data), "{$qrcodeFile}: Expected JSON output on array ID rejection, got stdout={$res['stdout']} stderr={$res['stderr']}");
    assertTrue($data['failure'] === 'Qrcode not found', "{$qrcodeFile}: Expected 'Qrcode not found' failure message");
    assertTrue(empty($data['queries']), "{$qrcodeFile}: No SQL query should be compiled for array ID");
    assertTrue(empty($data['whereArgs']), "{$qrcodeFile}: MysqliDb::where should not be called for array ID");
    assertTrue(!str_contains($res['stdout'], 'INERT_OP_MARKER'), "{$qrcodeFile}: Marker must never appear in compiled SQL");

    // 2b. Valid numeric string ID "42" resolves normally and binds integer 42 with '=' operator only
    $codeValid = sprintf(<<<'PHP'
set_include_path(%s . PATH_SEPARATOR . get_include_path());
putenv('TEST_SRC_PATH=' . %s);
require_once %s;
$_SESSION = [];
RecordingMysqliDb::$nextRow = ['id' => 42, 'filename' => 'demo', 'id_owner' => 1];
$qr = new Qrcode('dynamic');
$row = $qr->getQrcode('42');
echo json_encode([
    'row' => $row,
    'queries' => RecordingMysqliDb::$queries,
    'whereArgs' => RecordingMysqliDb::$whereArgs,
]);
PHP,
        var_export($stubDir, true),
        var_export($repoRoot . '/src', true),
        var_export($repoRoot . '/src/lib/Qrcode/' . $qrcodeFile, true)
    );
    $resValid = runPhpSubprocess($codeValid);
    assertTrue($resValid['code'] === 0, "{$qrcodeFile}: Valid string ID '42' failed: {$resValid['stderr']}");
    $dataValid = json_decode($resValid['stdout'], true);
    assertTrue(($dataValid['row']['id'] ?? null) === 42, "{$qrcodeFile}: Expected row id 42");
    assertTrue(count($dataValid['queries']) === 1, "{$qrcodeFile}: Expected 1 compiled query");
    assertTrue(str_contains($dataValid['queries'][0]['sql'], 'WHERE  id = ?'), "{$qrcodeFile}: Expected WHERE id = ?, got: " . $dataValid['queries'][0]['sql']);
    assertTrue($dataValid['queries'][0]['params'] === ['i', 42], "{$qrcodeFile}: Expected integer bind parameter ['i', 42]");

    // 2c. Async deleteQrcode($invalidId, true) throws RuntimeException instead of redirecting
    $codeAsync = sprintf(<<<'PHP'
set_include_path(%s . PATH_SEPARATOR . get_include_path());
putenv('TEST_SRC_PATH=' . %s);
require_once %s;
$_SESSION = ['type' => 'super', 'user_id' => 1];
$qr = new Qrcode('dynamic');
$invalids = [['INERT_OP_MARKER' => 1], 0, -5, 'abc', true, null];
$thrown = 0;
foreach ($invalids as $badId) {
    try {
        $qr->deleteQrcode($badId, true);
    } catch (\RuntimeException $e) {
        $thrown++;
    }
}
echo json_encode(['thrown' => $thrown, 'expected' => count($invalids)]);
PHP,
        var_export($stubDir, true),
        var_export($repoRoot . '/src', true),
        var_export($repoRoot . '/src/lib/Qrcode/' . $qrcodeFile, true)
    );
    $resAsync = runPhpSubprocess($codeAsync);
    assertTrue($resAsync['code'] === 0, "{$qrcodeFile}: Async deleteQrcode test failed: {$resAsync['stderr']}");
    $dataAsync = json_decode($resAsync['stdout'], true);
    assertTrue(($dataAsync['thrown'] ?? 0) === ($dataAsync['expected'] ?? -1), "{$qrcodeFile}: Expected RuntimeException for all invalid IDs in async deleteQrcode");
}

// --- 3. Subprocess regression tests for DynamicQrcode and StaticQrcode async deleteQrcode ---

foreach ([
    ['file' => 'DynamicQrcode/DynamicQrcode.php', 'class' => 'DynamicQrcode'],
    ['file' => 'StaticQrcode/StaticQrcode.php', 'class' => 'StaticQrcode'],
] as $model) {
    $codeModel = sprintf(<<<'PHP'
set_include_path(%s . PATH_SEPARATOR . get_include_path());
putenv('TEST_SRC_PATH=' . %s);
putenv('TEST_QRCODE_GENERATOR=external-api.qrserver.com');
require_once %s;
$_SESSION = ['type' => 'super', 'user_id' => 1];
$cls = %s;
$obj = new $cls();
$invalids = [['INERT_OP_MARKER' => 1], 0, -1, 'notanint', true, null];
$thrown = 0;
foreach ($invalids as $badId) {
    try {
        $obj->deleteQrcode($badId, true);
    } catch (\RuntimeException $e) {
        $thrown++;
    }
}
echo json_encode(['thrown' => $thrown, 'expected' => count($invalids), 'queries' => RecordingMysqliDb::$queries]);
PHP,
        var_export($stubDir, true),
        var_export($repoRoot . '/src', true),
        var_export($repoRoot . '/src/lib/' . $model['file'], true),
        var_export($model['class'], true)
    );
    $resModel = runPhpSubprocess($codeModel);
    assertTrue($resModel['code'] === 0, "{$model['class']}: Async deleteQrcode test failed: {$resModel['stderr']}");
    $dataModel = json_decode($resModel['stdout'], true);
    assertTrue(($dataModel['thrown'] ?? 0) === ($dataModel['expected'] ?? -1), "{$model['class']}: Expected RuntimeException for all invalid IDs in async deleteQrcode");
    assertTrue(empty($dataModel['queries']), "{$model['class']}: Expected no SQL queries on invalid IDs");
}

echo "OK: Qrcode, DynamicQrcode, and StaticQrcode ID validation & async delete checks passed.\n";
