<?php
/**
 * Unit and subprocess regression tests for shared auth helpers in src/helpers/auth_helpers.php.
 *
 * Usage:
 *   php tests/AuthHelpersTest.php
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
require_once $repoRoot . '/src/helpers/helpers.php';
require_once $repoRoot . '/src/helpers/auth_helpers.php';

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
    $cmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code);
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

function removeDirectoryRecursive(string $dir): void {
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
                removeDirectoryRecursive($path);
            } else {
                @unlink($path);
            }
        }
    }
    @rmdir($dir);
}

$sessionDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qr_auth_helpers_test_' . bin2hex(random_bytes(6));
mkdir($sessionDir, 0700, true);

try {
    echo "=== Part 1: getAuthCookieOptions() & clearAuthCookie() ===\n";

    $ts = 1800000000;
    $origHttps = $_SERVER['HTTPS'] ?? null;
    unset($_SERVER['HTTPS']);
    $httpOpts = getAuthCookieOptions($ts);
    assertSame([
        'expires' => $ts,
        'path' => '/',
        'secure' => false,
        'httponly' => true,
        'samesite' => 'Lax',
    ], $httpOpts, 'getAuthCookieOptions() returns expected flags over HTTP');

    $_SERVER['HTTPS'] = 'on';
    $httpsOpts = getAuthCookieOptions($ts);
    assertSame(true, $httpsOpts['secure'], 'getAuthCookieOptions() sets secure=true over HTTPS');
    if ($origHttps === null) {
        unset($_SERVER['HTTPS']);
    } else {
        $_SERVER['HTTPS'] = $origHttps;
    }

    // Verify clearAuthCookie() works when only helpers.php is loaded
    $standaloneClear = runPhpSubprocess('
        require_once "src/helpers/helpers.php";
        $_COOKIE["series_id"] = "abc";
        $_COOKIE["remember_token"] = "def";
        clearAuthCookie();
        echo json_encode([
            "hasSeries" => isset($_COOKIE["series_id"]),
            "hasToken" => isset($_COOKIE["remember_token"]),
            "helperLoaded" => function_exists("getAuthCookieOptions"),
        ]);
    ');
    assertSame(0, $standaloneClear['exitCode'], 'clearAuthCookie() exits cleanly when only helpers.php is required');
    $clearData = json_decode(trim($standaloneClear['stdout']), true);
    assertSame(false, $clearData['hasSeries'] ?? true, 'clearAuthCookie() unsets $_COOKIE["series_id"]');
    assertSame(false, $clearData['hasToken'] ?? true, 'clearAuthCookie() unsets $_COOKIE["remember_token"]');
    assertSame(true, $clearData['helperLoaded'] ?? false, 'clearAuthCookie() loads getAuthCookieOptions()');

    echo "\n=== Part 2: issueRememberMeToken() ===\n";

    $stubDb = new class {
        /** @var array<int, array{0: string, 1: mixed}> */
        public array $wheres = [];
        public ?string $updatedTable = null;
        /** @var array<string, mixed>|null */
        public ?array $updatedData = null;

        public function where(string $col, mixed $val): self {
            $this->wheres[] = [$col, $val];
            return $this;
        }

        /** @param array<string, mixed> $data */
        public function update(string $table, array $data): bool {
            $this->updatedTable = $table;
            $this->updatedData = $data;
            return true;
        }
    };

    $beforeIssue = time();
    @issueRememberMeToken($stubDb, 42);
    $afterIssue = time();

    assertSame([['id', 42]], $stubDb->wheres, 'issueRememberMeToken() filters users by id');
    assertSame('users', $stubDb->updatedTable, 'issueRememberMeToken() updates users table');
    assertTrue(is_array($stubDb->updatedData), 'issueRememberMeToken() passes update payload');
    assertSame(32, strlen((string)($stubDb->updatedData['series_id'] ?? '')), 'series_id is 16 random bytes (32 hex chars)');
    assertTrue((bool)preg_match('/^[0-9a-f]{32}$/', (string)($stubDb->updatedData['series_id'] ?? '')), 'series_id is lowercase hex');
    assertTrue(str_starts_with((string)($stubDb->updatedData['remember_token'] ?? ''), '$'), 'remember_token is hashed with password_hash(PASSWORD_DEFAULT)');
    $expiryTs = strtotime((string)($stubDb->updatedData['expires'] ?? ''));
    assertTrue($expiryTs !== false && $expiryTs >= ($beforeIssue + 30 * 86400 - 5) && $expiryTs <= ($afterIssue + 30 * 86400 + 5), 'expires is ~30 days in the future');

    echo "\n=== Part 3: completeUserLogin() ===\n";

    // 3.1 Regular login (must_change_password = 0)
    $sessRegular = 'reg' . bin2hex(random_bytes(8));
    $regRes = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        require_once "src/helpers/auth_helpers.php";
        session_start();
        $oldId = session_id();
        releaseSessionLock();
        register_shutdown_function(function () use ($oldId) {
            echo json_encode([
                "oldId" => $oldId,
                "newId" => session_id(),
                "status" => session_status(),
                "session" => $_SESSION,
            ]);
        });
        completeUserLogin([
            "id" => "9",
            "type" => "admin",
            "session_version" => "3",
            "must_change_password" => 0,
        ]);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $sessRegular]);
    assertSame(0, $regRes['exitCode'], 'completeUserLogin() regular flow exited cleanly');
    $regData = json_decode(trim($regRes['stdout']), true);
    assertTrue(($regData['oldId'] ?? '') !== ($regData['newId'] ?? ''), 'completeUserLogin() regenerates session ID');
    assertSame(PHP_SESSION_NONE, $regData['status'] ?? -1, 'completeUserLogin() releases session lock before exit');
    assertSame(true, $regData['session']['user_logged_in'] ?? null, 'completeUserLogin() sets user_logged_in = true');
    assertSame('admin', $regData['session']['type'] ?? null, 'completeUserLogin() sets type');
    assertSame(9, $regData['session']['user_id'] ?? null, 'completeUserLogin() casts user_id to int');
    assertSame(3, $regData['session']['session_version'] ?? null, 'completeUserLogin() casts session_version to int');
    assertSame(false, array_key_exists('must_change_password', $regData['session'] ?? []), 'completeUserLogin() omits must_change_password when falsy');

    // 3.2 Forced password change login (must_change_password = 1, missing session_version defaults to 1)
    $sessForced = 'frc' . bin2hex(random_bytes(8));
    $frcRes = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        require_once "src/helpers/auth_helpers.php";
        session_start();
        releaseSessionLock();
        register_shutdown_function(function () {
            echo json_encode([
                "status" => session_status(),
                "session" => $_SESSION,
            ]);
        });
        completeUserLogin([
            "id" => 1,
            "type" => "super",
            "must_change_password" => 1,
        ]);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $sessForced]);
    assertSame(0, $frcRes['exitCode'], 'completeUserLogin() forced-change flow exited cleanly');
    $frcData = json_decode(trim($frcRes['stdout']), true);
    assertSame(1, $frcData['session']['session_version'] ?? null, 'completeUserLogin() defaults missing session_version to 1');
    assertSame(true, $frcData['session']['must_change_password'] ?? null, 'completeUserLogin() sets must_change_password = true when truthy');

    echo "\n=== Part 4: failLoginWithDelay() ===\n";

    $sessFail = 'fail' . bin2hex(random_bytes(8));
    $failRes = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        require_once "src/helpers/auth_helpers.php";
        session_start();
        releaseSessionLock();
        register_shutdown_function(function () {
            echo json_encode([
                "status" => session_status(),
                "login_failure" => $_SESSION["login_failure"] ?? null,
            ]);
        });
        failLoginWithDelay("Invalid username or password", 1000);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $sessFail]);
    assertSame(0, $failRes['exitCode'], 'failLoginWithDelay() exited cleanly');
    $failData = json_decode(trim($failRes['stdout']), true);
    assertSame(PHP_SESSION_NONE, $failData['status'] ?? -1, 'failLoginWithDelay() releases session lock before exit');
    assertSame('Invalid username or password', $failData['login_failure'] ?? null, 'failLoginWithDelay() stores login_failure flash message');

    // Verify persisted to session file
    $failVerify = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        session_start(["read_and_close" => true]);
        echo $_SESSION["login_failure"] ?? "";
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $sessFail]);
    assertSame('Invalid username or password', trim($failVerify['stdout']), 'failLoginWithDelay() persisted login_failure across requests');

    echo "\n=== Part 5: clearRememberMeAndRedirectToLogin() ===\n";

    $clearRedirectRes = runPhpSubprocess('
        require_once "src/helpers/helpers.php";
        require_once "src/helpers/auth_helpers.php";
        $_COOKIE["series_id"] = "stale_series";
        $_COOKIE["remember_token"] = "stale_token";
        register_shutdown_function(function () {
            echo json_encode([
                "hasSeries" => isset($_COOKIE["series_id"]),
                "hasToken" => isset($_COOKIE["remember_token"]),
            ]);
        });
        clearRememberMeAndRedirectToLogin();
    ');
    assertSame(0, $clearRedirectRes['exitCode'], 'clearRememberMeAndRedirectToLogin() exited cleanly');
    $crData = json_decode(trim($clearRedirectRes['stdout']), true);
    assertSame(false, $crData['hasSeries'] ?? true, 'clearRememberMeAndRedirectToLogin() cleared series_id cookie');
    assertSame(false, $crData['hasToken'] ?? true, 'clearRememberMeAndRedirectToLogin() cleared remember_token cookie');
} finally {
    removeDirectoryRecursive($sessionDir);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
