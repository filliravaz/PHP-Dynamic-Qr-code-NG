<?php
/**
 * Regression & integration tests for src/read.php redirect flushing, column projection,
 * validation error paths, and persistent mysqli connection handling.
 *
 * Usage:
 *   php tests/ReadRedirectFlushTest.php
 *
 * When a MariaDB instance is reachable using DATABASE_HOST/DATABASE_PORT/DATABASE_USER/DATABASE_PASSWORD,
 * full HTTP + MariaDB integration tests (including general_log query inspection and InnoDB row-lock
 * flush-before-UPDATE verification) are executed. Set READ_TEST_REQUIRE_DB=1 to fail if MariaDB is unavailable.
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

/**
 * Run a PHP snippet in a fresh subprocess with custom environment variables.
 *
 * @param array<string, string> $envOverrides
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function runPhpSubprocess(string $code, array $envOverrides = []): array {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $env = array_merge($_ENV, getenv() ?: [], $envOverrides);
    $prefixExport = '';
    if (array_key_exists('DATABASE_PREFIX', $envOverrides) && $envOverrides['DATABASE_PREFIX'] === '') {
        $prefixExport = 'DATABASE_PREFIX="" ';
    }

    $cmd = $prefixExport . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code);
    $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__), $env);
    if (!is_resource($proc)) {
        throw new \RuntimeException('Failed to spawn PHP subprocess.');
    }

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
    ];
}

/**
 * Send a raw HTTP request and return status code, parsed headers, body, and header arrival time (ms).
 *
 * @return array{status: int, headers: array<string, string>, rawHeaders: string, body: string, headerMs: float}
 */
function rawHttpRequest(int $port, string $method, string $path): array {
    $t0 = hrtime(true);
    $fp = fsockopen('127.0.0.1', $port, $errno, $errstr, 5.0);
    if (!$fp) {
        throw new \RuntimeException("fsockopen failed: {$errstr} ({$errno})");
    }
    stream_set_timeout($fp, 5);

    $req = "{$method} {$path} HTTP/1.1\r\nHost: 127.0.0.1:{$port}\r\nConnection: close\r\n\r\n";
    fwrite($fp, $req);

    $rawHeaders = '';
    $status = 0;
    $headers = [];
    $firstLine = true;

    while (!feof($fp)) {
        $line = fgets($fp, 8192);
        if ($line === false) {
            break;
        }
        $rawHeaders .= $line;
        if ($firstLine) {
            $firstLine = false;
            if (preg_match('#^HTTP/\d+\.\d+\s+(\d{3})#', $line, $m)) {
                $status = (int)$m[1];
            }
            continue;
        }
        if ($line === "\r\n" || $line === "\n") {
            break;
        }
        $colon = strpos($line, ':');
        if ($colon !== false) {
            $name = strtolower(trim(substr($line, 0, $colon)));
            $value = trim(substr($line, $colon + 1));
            $headers[$name] = $value;
        }
    }

    $headerMs = (hrtime(true) - $t0) / 1e6;

    // For Content-Length: 0 responses, do not block waiting on EOF if the worker is still finishing post-flush work.
    $body = '';
    if (($headers['content-length'] ?? null) !== '0') {
        $body = stream_get_contents($fp);
        if ($body === false) {
            $body = '';
        }
    }

    fclose($fp);

    return [
        'status' => $status,
        'headers' => $headers,
        'rawHeaders' => $rawHeaders,
        'body' => $body,
        'headerMs' => $headerMs,
    ];
}

// ============================================================================
// PART 1: Unit Tests (No DB required)
// ============================================================================
echo "=== Part 1: Persistent Host Resolution & Source Guardrails ===\n";

$hostCheckCode = '
    require_once "src/config/config.php";
    echo json_encode([
        "persistent" => getDatabaseConnectionHost(true),
        "nonPersistent" => getDatabaseConnectionHost(false),
        "rawConstant" => DATABASE_HOST,
        "flag" => DATABASE_PERSISTENT,
    ]);
';

$resDefault = runPhpSubprocess($hostCheckCode, [
    'DATABASE_HOST' => '127.0.0.1',
    'DATABASE_PERSISTENT' => 'true',
]);
$defaultData = json_decode(trim($resDefault['stdout']), true);
$allowPersistent = filter_var(ini_get('mysqli.allow_persistent'), FILTER_VALIDATE_BOOLEAN);
assertSame(0, $resDefault['exitCode'], 'Default persistent host check exited cleanly');
assertSame('127.0.0.1', $defaultData['rawConstant'] ?? null, 'DATABASE_HOST constant remains unmodified (no p: prefix)');
assertSame(true, $defaultData['flag'] ?? null, 'DATABASE_PERSISTENT defaults/parses to true');
assertSame(
    $allowPersistent ? 'p:127.0.0.1' : '127.0.0.1',
    $defaultData['persistent'] ?? null,
    'getDatabaseConnectionHost(true) applies p: prefix when mysqli.allow_persistent is enabled'
);
assertSame('127.0.0.1', $defaultData['nonPersistent'] ?? null, 'getDatabaseConnectionHost(false) returns non-persistent host');

$resAlreadyPrefixed = runPhpSubprocess($hostCheckCode, [
    'DATABASE_HOST' => 'p:db.internal',
    'DATABASE_PERSISTENT' => 'true',
]);
$prefixedData = json_decode(trim($resAlreadyPrefixed['stdout']), true);
assertSame('p:db.internal', $prefixedData['persistent'] ?? null, 'getDatabaseConnectionHost(true) does not double-prefix p:');
assertSame('db.internal', $prefixedData['nonPersistent'] ?? null, 'getDatabaseConnectionHost(false) strips existing p: prefix for fallback');

$resDisabled = runPhpSubprocess($hostCheckCode, [
    'DATABASE_HOST' => '127.0.0.1',
    'DATABASE_PERSISTENT' => 'false',
]);
$disabledData = json_decode(trim($resDisabled['stdout']), true);
assertSame(false, $disabledData['flag'] ?? null, 'DATABASE_PERSISTENT=false disables persistent connections');
assertSame('127.0.0.1', $disabledData['persistent'] ?? null, 'getDatabaseConnectionHost(true) omits p: when DATABASE_PERSISTENT=false');

// Verify src/read.php contains fastcgi_finish_request() with ob_end_flush()/flush() fallback and ignore_user_abort(true)
$readPhpSrc = (string)file_get_contents($repoRoot . '/src/read.php');
assertTrue(strpos($readPhpSrc, 'ignore_user_abort(true)') !== false, 'src/read.php enables ignore_user_abort(true)');
assertTrue(strpos($readPhpSrc, 'fastcgi_finish_request') !== false, 'src/read.php supports fastcgi_finish_request()');
assertTrue(strpos($readPhpSrc, 'ob_end_flush') !== false && strpos($readPhpSrc, 'flush()') !== false, 'src/read.php includes ob_end_flush() and flush() fallback');

// ============================================================================
// PART 2: End-to-End HTTP + MariaDB Integration Tests
// ============================================================================
echo "\n=== Part 2: HTTP Redirect Flush, Column Projection & Error Path Integration Tests ===\n";

$dbHost = getenv('DATABASE_HOST') ?: '127.0.0.1';
$dbPort = (int)(getenv('DATABASE_PORT') ?: 3306);
$dbUser = getenv('DATABASE_USER') ?: 'root';
$dbPass = getenv('DATABASE_PASSWORD') !== false ? getenv('DATABASE_PASSWORD') : 'rootpassword';
$requireDb = filter_var(getenv('READ_TEST_REQUIRE_DB'), FILTER_VALIDATE_BOOLEAN);

if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}
$rootConn = @new mysqli($dbHost, $dbUser, $dbPass, '', $dbPort);

if ($rootConn->connect_errno !== 0) {
    $msg = "MariaDB not reachable at {$dbHost}:{$dbPort} ({$rootConn->connect_error}).";
    if ($requireDb) {
        assertTrue(false, "Required DB connection failed: {$msg}");
    } else {
        echo "  [SKIP] {$msg} Skipping Part 2 DB integration tests.\n";
    }
} else {
    $testDb = 'qr_read_test_' . bin2hex(random_bytes(4));
    $port = 18089;
    $serverProc = null;

    try {
        $rootConn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $rootConn->select_db($testDb);

        $serverEnv = [
            'TYPE' => 'docker',
            'DATABASE_HOST' => $dbHost,
            'DATABASE_PORT' => (string)$dbPort,
            'DATABASE_NAME' => $testDb,
            'DATABASE_USER' => $dbUser,
            'DATABASE_PASSWORD' => $dbPass,
            'DATABASE_PREFIX' => '',
            'DATABASE_CHARSET' => 'utf8mb4',
            'DATABASE_PERSISTENT' => 'true',
            'BASE_URL' => "http://127.0.0.1:{$port}",
        ];

        // Seed schema via getDbInstance() in a subprocess
        $seedRes = runPhpSubprocess('require_once "src/config/config.php"; getDbInstance(); echo "SEEDED";', $serverEnv);
        assertSame(0, $seedRes['exitCode'], 'Seeded test database schema cleanly');
        assertSame('SEEDED', trim($seedRes['stdout']), 'Schema bootstrap completed');

        // Insert test QR codes
        $rootConn->query("INSERT INTO dynamic_qrcodes (id_owner, filename, format, identifier, link, qrcode, scan, state) VALUES
            (1, 'enabled_qr', 'png', 'en0001', 'https://example.com/ok', 'en.png', 0, 'enable'),
            (1, 'disabled_qr', 'png', 'dis001', 'https://example.com/dis', 'dis.png', 0, 'disable'),
            (1, 'unsafe_js', 'png', 'js0001', 'javascript:alert(1)', 'js.png', 0, 'enable'),
            (1, 'unsafe_userinfo', 'png', 'ui0001', 'https://trusted.example@evil.example/', 'ui.png', 0, 'enable')
        ");

        // Start multi-worker PHP built-in server
        $procEnv = array_merge($_ENV, getenv() ?: [], $serverEnv);
        $shellCmd = sprintf(
            'DATABASE_PREFIX="" PHP_CLI_SERVER_WORKERS=4 exec %s -S 127.0.0.1:%d -t %s',
            escapeshellarg(PHP_BINARY),
            $port,
            escapeshellarg($repoRoot . '/src')
        );
        $serverProc = proc_open($shellCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repoRoot, $procEnv);
        assertTrue(is_resource($serverProc), 'Started PHP test HTTP server');

        $ready = false;
        for ($i = 0; $i < 40; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($fp) {
                fclose($fp);
                $ready = true;
                break;
            }
            usleep(50_000);
        }
        assertTrue($ready, 'PHP test HTTP server accepted connections');

        // --------------------------------------------------------------------
        // Test 2.1: general_log confirms SELECT id, state, link (not SELECT *)
        // --------------------------------------------------------------------
        $generalLogOk = $rootConn->query("SET GLOBAL log_output = 'TABLE'")
            && $rootConn->query("SET GLOBAL general_log = 'ON'")
            && $rootConn->query("TRUNCATE TABLE mysql.general_log");

        $resEnabled = rawHttpRequest($port, 'GET', '/read.php?id=en0001');
        usleep(150_000); // allow post-flush UPDATE to finish

        assertSame(302, $resEnabled['status'], 'Enabled QR returns HTTP 302');
        assertSame('https://example.com/ok', $resEnabled['headers']['location'] ?? null, 'Enabled QR returns exact Location header');
        assertSame('0', $resEnabled['headers']['content-length'] ?? null, 'Enabled QR sets Content-Length: 0');
        assertTrue(
            stripos($resEnabled['headers']['connection'] ?? '', 'close') !== false,
            'Enabled QR sets Connection: close'
        );
        assertSame('SAMEORIGIN', $resEnabled['headers']['x-frame-options'] ?? null, 'Enabled QR preserves X-Frame-Options header');
        assertSame('nosniff', $resEnabled['headers']['x-content-type-options'] ?? null, 'Enabled QR preserves X-Content-Type-Options header');
        assertSame('strict-origin-when-cross-origin', $resEnabled['headers']['referrer-policy'] ?? null, 'Enabled QR preserves Referrer-Policy header');
        assertTrue(!empty($resEnabled['headers']['content-security-policy']), 'Enabled QR preserves Content-Security-Policy header');

        $scanRow = $rootConn->query("SELECT scan FROM dynamic_qrcodes WHERE identifier = 'en0001'")->fetch_assoc();
        assertSame(1, (int)$scanRow['scan'], 'Enabled QR incremented scan count by 1');

        if ($generalLogOk) {
            $logRes = $rootConn->query("SELECT argument FROM mysql.general_log WHERE command_type IN ('Query', 'Execute', 'Prepare')");
            $selectQueries = [];
            while ($r = $logRes->fetch_assoc()) {
                $arg = (string)$r['argument'];
                if (stripos($arg, 'dynamic_qrcodes') !== false && stripos($arg, 'SELECT') !== false) {
                    $selectQueries[] = $arg;
                }
            }
            assertTrue(count($selectQueries) >= 1, 'Captured SELECT query against dynamic_qrcodes in general_log');
            $hasProjectedSelect = false;
            $hasSelectStar = false;
            foreach ($selectQueries as $q) {
                if (preg_match('/SELECT\s+id,\s*state,\s*link\s+FROM\s+dynamic_qrcodes/i', $q)) {
                    $hasProjectedSelect = true;
                }
                if (preg_match('/SELECT\s+\*\s+FROM\s+dynamic_qrcodes/i', $q)) {
                    $hasSelectStar = true;
                }
            }
            assertTrue($hasProjectedSelect, 'src/read.php executes SELECT id, state, link FROM dynamic_qrcodes');
            assertTrue(!$hasSelectStar, 'src/read.php does not execute SELECT * FROM dynamic_qrcodes');
            $rootConn->query("SET GLOBAL general_log = 'OFF'");
        } else {
            echo "  [SKIP] general_log unavailable for current DB user; skipped SQL log assertion.\n";
        }

        // --------------------------------------------------------------------
        // Test 2.2: HTTP 302 is flushed BEFORE InnoDB UPDATE commits
        // --------------------------------------------------------------------
        $lockHoldMs = 250;
        $lockScript = sprintf(
            '$c = new mysqli(%s, %s, %s, %s, %d);
             $c->begin_transaction();
             $c->query("SELECT id FROM dynamic_qrcodes WHERE identifier = \'en0001\' FOR UPDATE");
             echo "LOCKED\n"; flush();
             usleep(%d);
             $c->commit();
             $c->close();',
            var_export($dbHost, true),
            var_export($dbUser, true),
            var_export($dbPass, true),
            var_export($testDb, true),
            $dbPort,
            $lockHoldMs * 1000
        );
        $lockProc = proc_open(
            escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($lockScript),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $lockPipes
        );
        $lockSignal = trim((string)fgets($lockPipes[1]));
        assertSame('LOCKED', $lockSignal, 'Acquired InnoDB FOR UPDATE lock on dynamic_qrcodes row');

        $resLocked = rawHttpRequest($port, 'GET', '/read.php?id=en0001');
        // Client must receive 302 well before the 250ms InnoDB lock is released
        assertSame(302, $resLocked['status'], 'Locked-row request returns HTTP 302');
        assertTrue(
            $resLocked['headerMs'] < 150.0,
            sprintf('Client received HTTP 302 before 250ms InnoDB UPDATE lock released (%.2fms < 150ms)', $resLocked['headerMs'])
        );

        proc_close($lockProc);
        usleep(200_000); // wait for post-flush UPDATE to commit after lock release

        $scanAfterLock = $rootConn->query("SELECT scan FROM dynamic_qrcodes WHERE identifier = 'en0001'")->fetch_assoc();
        assertSame(2, (int)$scanAfterLock['scan'], 'Post-flush scan UPDATE completed after client disconnected and lock released');

        // --------------------------------------------------------------------
        // Test 2.3: Error paths return exact HTTP codes and never increment scan
        // --------------------------------------------------------------------
        $resDisabled = rawHttpRequest($port, 'GET', '/read.php?id=dis001');
        assertSame(403, $resDisabled['status'], 'Disabled QR returns HTTP 403');
        $disScan = $rootConn->query("SELECT scan FROM dynamic_qrcodes WHERE identifier = 'dis001'")->fetch_assoc();
        assertSame(0, (int)$disScan['scan'], 'Disabled QR never increments scan');

        $resMissing = rawHttpRequest($port, 'GET', '/read.php?id=missing999');
        assertSame(404, $resMissing['status'], 'Missing QR returns HTTP 404');

        $resUnsafeJs = rawHttpRequest($port, 'GET', '/read.php?id=js0001');
        assertSame(400, $resUnsafeJs['status'], 'Unsafe javascript: URL returns HTTP 400');
        $jsScan = $rootConn->query("SELECT scan FROM dynamic_qrcodes WHERE identifier = 'js0001'")->fetch_assoc();
        assertSame(0, (int)$jsScan['scan'], 'Unsafe javascript: URL never increments scan');

        $resUnsafeUserinfo = rawHttpRequest($port, 'GET', '/read.php?id=ui0001');
        assertSame(400, $resUnsafeUserinfo['status'], 'Unsafe userinfo URL returns HTTP 400');
        $uiScan = $rootConn->query("SELECT scan FROM dynamic_qrcodes WHERE identifier = 'ui0001'")->fetch_assoc();
        assertSame(0, (int)$uiScan['scan'], 'Unsafe userinfo URL never increments scan');

        $resInvalidId = rawHttpRequest($port, 'GET', '/read.php?id=bad!id');
        assertSame(400, $resInvalidId['status'], 'Invalid identifier format returns HTTP 400');

        $resNoId = rawHttpRequest($port, 'GET', '/read.php');
        assertSame(400, $resNoId['status'], 'Missing id parameter returns HTTP 400');

        $resPost = rawHttpRequest($port, 'POST', '/read.php?id=en0001');
        assertSame(400, $resPost['status'], 'POST request returns HTTP 400');
        $scanAfterPost = $rootConn->query("SELECT scan FROM dynamic_qrcodes WHERE identifier = 'en0001'")->fetch_assoc();
        assertSame(2, (int)$scanAfterPost['scan'], 'POST request never increments scan');

        // --------------------------------------------------------------------
        // Test 2.4: Persistent mysqli connection reuses MariaDB CONNECTION_ID()
        // --------------------------------------------------------------------
        if ($allowPersistent) {
            $reuseCode = '
                require_once "src/config/config.php";
                $host = getDatabaseConnectionHost(true);
                $db1 = new MysqliDb([
                    "host" => $host,
                    "username" => DATABASE_USER,
                    "password" => DATABASE_PASSWORD,
                    "db" => DATABASE_NAME,
                    "port" => DATABASE_PORT,
                    "prefix" => DATABASE_PREFIX,
                    "charset" => DATABASE_CHARSET,
                ]);
                $id1 = (int)$db1->mysqli()->query("SELECT CONNECTION_ID() AS cid")->fetch_assoc()["cid"];
                $db1->disconnect();

                $db2 = new MysqliDb([
                    "host" => $host,
                    "username" => DATABASE_USER,
                    "password" => DATABASE_PASSWORD,
                    "db" => DATABASE_NAME,
                    "port" => DATABASE_PORT,
                    "prefix" => DATABASE_PREFIX,
                    "charset" => DATABASE_CHARSET,
                ]);
                $id2 = (int)$db2->mysqli()->query("SELECT CONNECTION_ID() AS cid")->fetch_assoc()["cid"];
                $db2->disconnect();
                echo json_encode(["host" => $host, "id1" => $id1, "id2" => $id2]);
            ';
            $reuseRes = runPhpSubprocess($reuseCode, $serverEnv);
            $reuseData = json_decode(trim($reuseRes['stdout']), true);
            assertSame(0, $reuseRes['exitCode'], 'Persistent connection reuse test exited cleanly');
            assertTrue(($reuseData['id1'] ?? 0) > 0, 'First persistent connection returned valid CONNECTION_ID()');
            assertSame($reuseData['id1'] ?? -1, $reuseData['id2'] ?? -2, 'Persistent p: connection reused the same MariaDB CONNECTION_ID()');
        }
    } finally {
        if (is_resource($serverProc)) {
            proc_terminate($serverProc);
            proc_close($serverProc);
        }
        @$rootConn->query("SET GLOBAL general_log = 'OFF'");
        @$rootConn->query("DROP DATABASE IF EXISTS `{$testDb}`");
        $rootConn->close();
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
