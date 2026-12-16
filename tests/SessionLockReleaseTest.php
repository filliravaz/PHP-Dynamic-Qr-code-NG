<?php
/**
 * Regression & concurrency tests for shared session lifecycle helpers and early lock release.
 *
 * Usage:
 *   php tests/SessionLockReleaseTest.php
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
require_once $repoRoot . '/src/helpers/helpers.php';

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
 * Run a PHP snippet in a fresh subprocess with optional environment variables.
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

/**
 * Measure how long Worker B waits on session_start() while Worker A sleeps for $holdMs.
 *
 * @return array{waitMs: float, workerAExit: int, workerBExit: int, workerBErr: string}
 */
function runConcurrencyTrial(string $sessionDir, string $sessionId, bool $releaseEarly, bool $readAndCloseB, int $holdMs = 500): array {
    $readyFile = $sessionDir . DIRECTORY_SEPARATOR . 'ready_' . bin2hex(random_bytes(4));
    $repoRoot = dirname(__DIR__);

    $workerACode = '
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start();
        $_SESSION["worker"] = "A";
        if (getenv("TEST_RELEASE_EARLY") === "1") {
            releaseSessionLock();
        }
        file_put_contents(getenv("TEST_READY_FILE"), "ready");
        usleep((int)getenv("TEST_HOLD_MS") * 1000);
    ';

    $workerBCode = '
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        $t0 = hrtime(true);
        if (getenv("TEST_READ_AND_CLOSE") === "1") {
            session_start(["read_and_close" => true]);
        } else {
            session_start();
            session_write_close();
        }
        $elapsedMs = (hrtime(true) - $t0) / 1e6;
        echo number_format($elapsedMs, 3, ".", "");
    ';

    $baseEnv = array_merge($_ENV, getenv() ?: [], [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $sessionId,
        'TEST_READY_FILE' => $readyFile,
        'TEST_RELEASE_EARLY' => $releaseEarly ? '1' : '0',
        'TEST_READ_AND_CLOSE' => $readAndCloseB ? '1' : '0',
        'TEST_HOLD_MS' => (string)$holdMs,
    ]);

    $cmdA = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($workerACode);
    $cmdB = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($workerBCode);

    $procA = proc_open($cmdA, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesA, $repoRoot, $baseEnv);
    fclose($pipesA[0]);

    // Wait until Worker A has acquired (and optionally released) the session lock
    $deadline = microtime(true) + 5.0;
    while (!is_file($readyFile) && microtime(true) < $deadline) {
        usleep(5000);
    }

    // Small settle delay to ensure Worker A is inside usleep()
    usleep(20000);

    $procB = proc_open($cmdB, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesB, $repoRoot, $baseEnv);
    fclose($pipesB[0]);

    $outB = trim((string)stream_get_contents($pipesB[1]));
    $errB = trim((string)stream_get_contents($pipesB[2]));
    fclose($pipesB[1]);
    fclose($pipesB[2]);
    $exitB = proc_close($procB);

    stream_get_contents($pipesA[1]);
    stream_get_contents($pipesA[2]);
    fclose($pipesA[1]);
    fclose($pipesA[2]);
    $exitA = proc_close($procA);

    @unlink($readyFile);

    return [
        'waitMs' => is_numeric($outB) ? (float)$outB : -1.0,
        'workerAExit' => $exitA,
        'workerBExit' => $exitB,
        'workerBErr' => $errB,
    ];
}

$sessionDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qr_sess_test_' . bin2hex(random_bytes(6));
mkdir($sessionDir, 0700, true);

try {
    // ========================================================================
    // PART 1: Concurrency Benchmark & Early Lock Release Verification
    // ========================================================================
    echo "=== Part 1: Concurrency & Early Lock Release ===\n";

    // Seed a session file first
    $concSessId = 'conctest' . bin2hex(random_bytes(8));
    $seedRes = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        session_start();
        $_SESSION["user_logged_in"] = true;
        $_SESSION["user_id"] = 1;
        $_SESSION["type"] = "super";
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        session_write_close();
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $concSessId]);
    assertSame(0, $seedRes['exitCode'], 'Seeded shared session file for concurrency tests');

    // Negative control: without releaseSessionLock(), Worker B blocks behind 500ms Worker A
    $baselineDefault = runConcurrencyTrial($sessionDir, $concSessId, false, false, 500);
    assertSame(0, $baselineDefault['workerBExit'], 'Baseline default reader exited cleanly');
    assertTrue($baselineDefault['waitMs'] > 300.0, sprintf('Negative control (no early release, default reader) blocks > 300ms (observed %.2f ms)', $baselineDefault['waitMs']));

    $baselineReadAndClose = runConcurrencyTrial($sessionDir, $concSessId, false, true, 500);
    assertSame(0, $baselineReadAndClose['workerBExit'], 'Baseline read_and_close reader exited cleanly');
    assertTrue($baselineReadAndClose['waitMs'] > 300.0, sprintf('Negative control (no early release, read_and_close reader) blocks > 300ms (observed %.2f ms)', $baselineReadAndClose['waitMs']));

    // Positive tests: with releaseSessionLock(), Worker B waits < 5 ms
    $earlyDefault = runConcurrencyTrial($sessionDir, $concSessId, true, false, 500);
    assertSame(0, $earlyDefault['workerBExit'], 'Early-release default reader exited cleanly');
    assertTrue($earlyDefault['waitMs'] >= 0.0 && $earlyDefault['waitMs'] < 5.0, sprintf('Early release (default reader) waits < 5ms behind 500ms worker (observed %.2f ms)', $earlyDefault['waitMs']));

    $earlyReadAndClose = runConcurrencyTrial($sessionDir, $concSessId, true, true, 500);
    assertSame(0, $earlyReadAndClose['workerBExit'], 'Early-release read_and_close reader exited cleanly');
    assertTrue($earlyReadAndClose['waitMs'] >= 0.0 && $earlyReadAndClose['waitMs'] < 5.0, sprintf('Early release (read_and_close reader) waits < 5ms behind 500ms worker (observed %.2f ms)', $earlyReadAndClose['waitMs']));

    // ========================================================================
    // PART 2: Lifecycle Helpers & Zero-Warning HTML Rendering After Early Release
    // ========================================================================
    echo "\n=== Part 2: Lifecycle Helpers & HTML Rendering After Lock Release ===\n";

    $helperRes = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";

        $warnings = [];
        set_error_handler(function (int $severity, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;
            return true;
        });

        // 1. withSessionWrite re-entrancy & exception safety
        session_start();
        $_SESSION["outer"] = "init";
        releaseSessionLock();
        $statusAfterRelease = session_status();

        $nestedResult = withSessionWrite(function () {
            $_SESSION["outer"] = "updated";
            return withSessionWrite(function () {
                $_SESSION["inner"] = "yes";
                return session_status();
            });
        });
        $statusAfterWrite = session_status();

        $caught = false;
        try {
            withSessionWrite(function () {
                $_SESSION["before_throw"] = "ok";
                throw new \RuntimeException("boom");
            });
        } catch (\RuntimeException $e) {
            $caught = ($e->getMessage() === "boom");
        }
        $statusAfterThrow = session_status();

        // 2. getCsrfToken initializes missing token atomically and returns from memory after close
        withSessionWrite(function () {
            unset($_SESSION["csrf_token"]);
        });
        $token1 = getCsrfToken();
        $statusAfterGetCsrf = session_status();
        $token2 = getCsrfToken();

        // 3. Render flash_messages.php and getCsrfToken() after lock release with output already started
        withSessionWrite(function () {
            $_SESSION["success"] = "Saved QR successfully";
            $_SESSION["failure"] = "Minor warning";
            $_SESSION["info"] = "FYI note";
        });
        $flashMessages = consumeFlashMessages();
        $statusAfterConsume = session_status();
        $flashMessagesSecond = consumeFlashMessages();

        ob_start();
        echo "<!DOCTYPE html><html><body>";
        include "src/includes/flash_messages.php";
        echo "<input name=\"csrf_token\" value=\"" . htmlspecialchars(getCsrfToken(), ENT_QUOTES, "UTF-8") . "\">";
        echo "</body></html>";
        $html = ob_get_clean();

        restore_error_handler();

        echo json_encode([
            "warnings" => $warnings,
            "statusAfterRelease" => $statusAfterRelease,
            "nestedStatus" => $nestedResult,
            "statusAfterWrite" => $statusAfterWrite,
            "caught" => $caught,
            "statusAfterThrow" => $statusAfterThrow,
            "tokenLen" => strlen($token1),
            "tokensMatch" => ($token1 === $token2),
            "statusAfterGetCsrf" => $statusAfterGetCsrf,
            "statusAfterConsume" => $statusAfterConsume,
            "firstFlashKeys" => array_keys($flashMessages),
            "secondFlashCount" => count($flashMessagesSecond),
            "htmlHasSuccess" => str_contains($html, "Saved QR successfully"),
            "htmlHasFailure" => str_contains($html, "Minor warning"),
            "htmlHasInfo" => str_contains($html, "FYI note"),
            "htmlHasToken" => str_contains($html, $token1),
        ]);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => 'helpertest' . bin2hex(random_bytes(8))]);

    assertSame(0, $helperRes['exitCode'], 'Lifecycle helper test subprocess exited cleanly');
    $hData = json_decode(trim($helperRes['stdout']), true);
    assertSame([], $hData['warnings'] ?? ['err'], 'Zero PHP warnings during helper calls and HTML rendering after lock release');
    assertSame(PHP_SESSION_NONE, $hData['statusAfterRelease'] ?? -1, 'releaseSessionLock() transitions session to PHP_SESSION_NONE');
    assertSame(PHP_SESSION_ACTIVE, $hData['nestedStatus'] ?? -1, 'Nested withSessionWrite() keeps session active until outermost returns');
    assertSame(PHP_SESSION_NONE, $hData['statusAfterWrite'] ?? -1, 'withSessionWrite() closes session lock immediately on return');
    assertTrue((bool)($hData['caught'] ?? false), 'withSessionWrite() propagates exceptions');
    assertSame(PHP_SESSION_NONE, $hData['statusAfterThrow'] ?? -1, 'withSessionWrite() still releases session lock when callback throws');
    assertSame(64, $hData['tokenLen'] ?? 0, 'getCsrfToken() initializes a 64-char hex token when missing');
    assertTrue((bool)($hData['tokensMatch'] ?? false), 'Subsequent getCsrfToken() returns same token from memory');
    assertSame(PHP_SESSION_NONE, $hData['statusAfterGetCsrf'] ?? -1, 'getCsrfToken() leaves session lock closed after initialization');
    assertSame(PHP_SESSION_NONE, $hData['statusAfterConsume'] ?? -1, 'consumeFlashMessages() closes session lock immediately');
    assertSame(['success', 'failure', 'info'], $hData['firstFlashKeys'] ?? [], 'consumeFlashMessages() extracts success, failure, and info keys');
    assertSame(0, $hData['secondFlashCount'] ?? -1, 'Second consumeFlashMessages() returns empty array after extraction');
    assertTrue((bool)($hData['htmlHasSuccess'] ?? false), 'flash_messages.php rendered pre-extracted success message');
    assertTrue((bool)($hData['htmlHasFailure'] ?? false), 'flash_messages.php rendered pre-extracted failure message');
    assertTrue((bool)($hData['htmlHasInfo'] ?? false), 'flash_messages.php rendered pre-extracted info message');
    assertTrue((bool)($hData['htmlHasToken'] ?? false), 'HTML form rendered CSRF token from memory after lock release');

    // ========================================================================
    // PART 3: CSRF Token Rotation Persistence Across Requests
    // ========================================================================
    echo "\n=== Part 3: CSRF Token Rotation Persistence Across Requests ===\n";

    $csrfSessId = 'csrftest' . bin2hex(random_bytes(8));

    // Request 1: Initial page load initializes CSRF token and releases lock
    $r1 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start();
        releaseSessionLock();
        echo getCsrfToken();
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $csrfSessId]);
    $initialToken = trim($r1['stdout']);
    assertSame(64, strlen($initialToken), 'Initial request generated and persisted CSRF token');

    // Request 2 (bulk_action.php error path): validateCsrfToken($token, false) does NOT rotate
    $r2 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start();
        releaseSessionLock();
        $valid = validateCsrfToken(getenv("TEST_TOKEN"), false);
        echo json_encode([
            "valid" => $valid,
            "token" => getCsrfToken(),
            "status" => session_status(),
        ]);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $csrfSessId, 'TEST_TOKEN' => $initialToken]);
    $r2Data = json_decode(trim($r2['stdout']), true);
    assertTrue((bool)($r2Data['valid'] ?? false), 'bulk_action non-rotating validation accepts valid token after early lock release');
    assertSame($initialToken, $r2Data['token'] ?? '', 'bulk_action error path preserves existing CSRF token without rotation');
    assertSame(PHP_SESSION_NONE, $r2Data['status'] ?? -1, 'bulk_action non-rotating validation keeps session lock closed');

    // Request 3 (bulk_action.php success path): validate non-rotating, do slow work, then regenerateCsrfToken()
    $r3 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start();
        releaseSessionLock();
        $valid = validateCsrfToken(getenv("TEST_TOKEN"), false);
        // Simulate ZipArchive work with lock released
        $statusDuringWork = session_status();
        $rotated = regenerateCsrfToken();
        $statusAfterRotate = session_status();
        echo json_encode([
            "valid" => $valid,
            "statusDuringWork" => $statusDuringWork,
            "rotated" => $rotated,
            "statusAfterRotate" => $statusAfterRotate,
        ]);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $csrfSessId, 'TEST_TOKEN' => $initialToken]);
    $r3Data = json_decode(trim($r3['stdout']), true);
    $bulkRotatedToken = (string)($r3Data['rotated'] ?? '');
    assertTrue((bool)($r3Data['valid'] ?? false), 'bulk_action success path validated initial token');
    assertSame(PHP_SESSION_NONE, $r3Data['statusDuringWork'] ?? -1, 'bulk_action holds no session lock during archive work');
    assertTrue(strlen($bulkRotatedToken) === 64 && $bulkRotatedToken !== $initialToken, 'bulk_action regenerateCsrfToken() generated a new token');
    assertSame(PHP_SESSION_NONE, $r3Data['statusAfterRotate'] ?? -1, 'bulk_action regenerateCsrfToken() closed session lock immediately');

    // Request 4 (dynamic_qrcode / static_qrcode / authenticate POST flow): old token rejected, rotated token accepted & rotated again
    $r4 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start();
        releaseSessionLock();
        $oldValid = validateCsrfToken(getenv("TEST_OLD_TOKEN"), true);
        $newValid = validateCsrfToken(getenv("TEST_NEW_TOKEN"), true);
        $postRotateToken = getCsrfToken();
        $statusAfterPostValidate = session_status();
        echo json_encode([
            "oldValid" => $oldValid,
            "newValid" => $newValid,
            "postRotateToken" => $postRotateToken,
            "statusAfterPostValidate" => $statusAfterPostValidate,
        ]);
    ', [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $csrfSessId,
        'TEST_OLD_TOKEN' => $initialToken,
        'TEST_NEW_TOKEN' => $bulkRotatedToken,
    ]);
    $r4Data = json_decode(trim($r4['stdout']), true);
    $postRotatedToken = (string)($r4Data['postRotateToken'] ?? '');
    assertSame(false, $r4Data['oldValid'] ?? true, 'Previous CSRF token is rejected after rotation persisted');
    assertTrue((bool)($r4Data['newValid'] ?? false), 'Rotated CSRF token persisted across requests and was accepted');
    assertTrue(strlen($postRotatedToken) === 64 && $postRotatedToken !== $bulkRotatedToken, 'POST validateCsrfToken() rotated CSRF token again');
    assertSame(PHP_SESSION_NONE, $r4Data['statusAfterPostValidate'] ?? -1, 'POST validateCsrfToken() closed session lock immediately after rotation');

    // Request 5: Verify the second rotated token also persisted on disk
    $r5 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start(["read_and_close" => true]);
        echo $_SESSION["csrf_token"] ?? "";
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $csrfSessId]);
    assertSame($postRotatedToken, trim($r5['stdout']), 'Second rotated CSRF token persisted to disk for subsequent requests');

    // ========================================================================
    // PART 4: Flash Message Persistence Across Redirects & Single-Display
    // ========================================================================
    echo "\n=== Part 4: Flash Message Persistence & Single-Display Consumption ===\n";

    $flashSessId = 'flashtest' . bin2hex(random_bytes(8));

    // Request 1: Simulate POST handler releasing lock, doing slow work, then writing flash via withSessionWrite()
    $f1 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start();
        releaseSessionLock();
        // Post-work flash write (as in Qrcode, DynamicQrcode, StaticQrcode, Users, authenticate.php)
        withSessionWrite(function () {
            $_SESSION["success"] = "QR code created!";
            $_SESSION["login_failure"] = "Invalid username or password";
        });
        echo session_status();
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $flashSessId]);
    assertSame((string)PHP_SESSION_NONE, trim($f1['stdout']), 'Flash write via withSessionWrite() closed session lock before redirect');

    // Request 2: Redirect target page consumes flash messages and renders them
    $f2 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start();
        releaseSessionLock();
        $flashMessages = consumeFlashMessages();
        $loginFlash = consumeFlashMessages(["login_failure"]);
        echo json_encode([
            "success" => $flashMessages["success"] ?? null,
            "login_failure" => $loginFlash["login_failure"] ?? null,
            "status" => session_status(),
        ]);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $flashSessId]);
    $f2Data = json_decode(trim($f2['stdout']), true);
    assertSame('QR code created!', $f2Data['success'] ?? null, 'Success flash persisted across redirect and was extracted');
    assertSame('Invalid username or password', $f2Data['login_failure'] ?? null, 'login_failure flash persisted across redirect and was extracted');
    assertSame(PHP_SESSION_NONE, $f2Data['status'] ?? -1, 'Session lock remains closed after consuming flash messages');

    // Request 3: Next page reload must NOT see the consumed flash messages again
    $f3 = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";
        session_start(["read_and_close" => true]);
        echo json_encode([
            "hasSuccess" => isset($_SESSION["success"]),
            "hasLoginFailure" => isset($_SESSION["login_failure"]),
        ]);
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $flashSessId]);
    $f3Data = json_decode(trim($f3['stdout']), true);
    assertSame(false, $f3Data['hasSuccess'] ?? true, 'Success flash cleared on disk after single display');
    assertSame(false, $f3Data['hasLoginFailure'] ?? true, 'login_failure flash cleared on disk after single display');

    // Verify all library flash writers wrap $_SESSION mutations in withSessionWrite()
    $flashFiles = [
        'src/lib/Qrcode/Qrcode.php',
        'src/lib/Qrcode/Qrcode-endroid.php',
        'src/lib/DynamicQrcode/DynamicQrcode.php',
        'src/lib/StaticQrcode/StaticQrcode.php',
        'src/lib/Users/Users.php',
        'src/authenticate.php',
    ];
    foreach ($flashFiles as $relPath) {
        $src = (string)file_get_contents($repoRoot . '/' . $relPath);
        assertTrue(str_contains($src, 'withSessionWrite('), "{$relPath} uses withSessionWrite() for post-work session writes");
    }

    // ========================================================================
    // PART 5: auth_validate.php Regression Tests
    // ========================================================================
    echo "\n=== Part 5: auth_validate.php Role Sync, must_change_password & session_version ===\n";

    $authHarness = '
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        require_once "src/helpers/helpers.php";

        $_SERVER["SCRIPT_NAME"] = getenv("TEST_SCRIPT_NAME") ?: "/index.php";

        $stubUser = json_decode(getenv("TEST_DB_USER"), true);
        class StubAuthDb {
            private $user;
            public function __construct($user) { $this->user = $user; }
            public function where($col, $val) { return $this; }
            public function getOne($table, $cols = null) { return $this->user; }
        }
        function getDbInstance() {
            global $stubUser;
            return new StubAuthDb($stubUser);
        }

        if (getenv("TEST_READ_AND_CLOSE") === "1") {
            session_start(["read_and_close" => true]);
        } else {
            session_start();
        }
        require "src/includes/auth_validate.php";
        echo json_encode([
            "continued" => true,
            "status" => session_status(),
            "type" => $_SESSION["type"] ?? null,
            "must_change_password" => $_SESSION["must_change_password"] ?? null,
        ]);
    ';

    // 5.1 Unchanged user: continues, releases lock, does not rewrite session file
    $authSess1 = 'auth1' . bin2hex(random_bytes(8));
    $seedAuth = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        session_start();
        $_SESSION["user_logged_in"] = true;
        $_SESSION["user_id"] = 7;
        $_SESSION["type"] = "admin";
        $_SESSION["session_version"] = 2;
        session_write_close();
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $authSess1]);
    assertSame(0, $seedAuth['exitCode'], 'Seeded auth_validate test session');

    $sessFile1 = $sessionDir . DIRECTORY_SEPARATOR . 'sess_' . $authSess1;
    touch($sessFile1, time() - 60);
    clearstatcache(true, $sessFile1);
    $mtimeBefore = filemtime($sessFile1);

    $a1 = runPhpSubprocess($authHarness, [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $authSess1,
        'TEST_READ_AND_CLOSE' => '1',
        'TEST_DB_USER' => json_encode(['id' => 7, 'session_version' => 2, 'must_change_password' => 0, 'type' => 'admin']),
    ]);
    $a1Data = json_decode(trim($a1['stdout']), true);
    assertTrue((bool)($a1Data['continued'] ?? false), 'auth_validate allows valid unchanged user (read_and_close)');
    assertSame(PHP_SESSION_NONE, $a1Data['status'] ?? -1, 'auth_validate leaves session lock closed for read-only flow');
    assertSame('admin', $a1Data['type'] ?? null, 'auth_validate keeps matching role');
    clearstatcache(true, $sessFile1);
    assertSame($mtimeBefore, filemtime($sessFile1), 'auth_validate does not reopen or rewrite session file when role and must_change_password are unchanged');

    $a1Default = runPhpSubprocess($authHarness, [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $authSess1,
        'TEST_DB_USER' => json_encode(['id' => 7, 'session_version' => 2, 'must_change_password' => 0, 'type' => 'admin']),
    ]);
    $a1DefaultData = json_decode(trim($a1Default['stdout']), true);
    assertTrue((bool)($a1DefaultData['continued'] ?? false), 'auth_validate allows valid unchanged user (default session_start)');
    assertSame(PHP_SESSION_NONE, $a1DefaultData['status'] ?? -1, 'auth_validate releases active session lock for read-only flow');

    // 5.2 Role changed in DB (admin -> super): synchronizes and persists across requests
    $a2 = runPhpSubprocess($authHarness, [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $authSess1,
        'TEST_DB_USER' => json_encode(['id' => 7, 'session_version' => 2, 'must_change_password' => 0, 'type' => 'super']),
    ]);
    $a2Data = json_decode(trim($a2['stdout']), true);
    assertSame('super', $a2Data['type'] ?? null, 'auth_validate synchronizes updated role in current request');
    assertSame(PHP_SESSION_NONE, $a2Data['status'] ?? -1, 'auth_validate releases session lock after role sync');

    $a2Verify = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        session_start(["read_and_close" => true]);
        echo $_SESSION["type"] ?? "";
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $authSess1]);
    assertSame('super', trim($a2Verify['stdout']), 'auth_validate persisted updated role to session file');

    // 5.3 must_change_password = 1: persists flag and redirects on index.php, allows change_password.php
    $a3Index = runPhpSubprocess($authHarness, [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $authSess1,
        'TEST_SCRIPT_NAME' => '/index.php',
        'TEST_DB_USER' => json_encode(['id' => 7, 'session_version' => 2, 'must_change_password' => 1, 'type' => 'super']),
    ]);
    assertSame('', trim($a3Index['stdout']), 'auth_validate halts/redirects index.php when must_change_password = 1');

    $a3ChangePw = runPhpSubprocess($authHarness, [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $authSess1,
        'TEST_SCRIPT_NAME' => '/change_password.php',
        'TEST_DB_USER' => json_encode(['id' => 7, 'session_version' => 2, 'must_change_password' => 1, 'type' => 'super']),
    ]);
    $a3Data = json_decode(trim($a3ChangePw['stdout']), true);
    assertTrue((bool)($a3Data['continued'] ?? false), 'auth_validate allows change_password.php when must_change_password = 1');
    assertSame(true, $a3Data['must_change_password'] ?? null, 'auth_validate persisted must_change_password = true');

    // 5.4 must_change_password cleared back to 0: unsets and persists removal
    $a4 = runPhpSubprocess($authHarness, [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $authSess1,
        'TEST_SCRIPT_NAME' => '/index.php',
        'TEST_DB_USER' => json_encode(['id' => 7, 'session_version' => 2, 'must_change_password' => 0, 'type' => 'super']),
    ]);
    $a4Data = json_decode(trim($a4['stdout']), true);
    assertTrue((bool)($a4Data['continued'] ?? false), 'auth_validate allows index.php after must_change_password cleared');
    assertSame(null, $a4Data['must_change_password'] ?? null, 'auth_validate cleared must_change_password in session');

    $a4Verify = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        session_start(["read_and_close" => true]);
        echo array_key_exists("must_change_password", $_SESSION) ? "PRESENT" : "ABSENT";
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $authSess1]);
    assertSame('ABSENT', trim($a4Verify['stdout']), 'auth_validate persisted removal of must_change_password to disk');

    // 5.5 session_version mismatch: destroys session on disk and halts request
    $a5 = runPhpSubprocess($authHarness, [
        'TEST_SESS_DIR' => $sessionDir,
        'TEST_SESS_ID' => $authSess1,
        'TEST_SCRIPT_NAME' => '/index.php',
        'TEST_DB_USER' => json_encode(['id' => 7, 'session_version' => 3, 'must_change_password' => 0, 'type' => 'super']),
    ]);
    assertSame('', trim($a5['stdout']), 'auth_validate halts/redirects when session_version mismatches');
    $a5Verify = runPhpSubprocess('
        session_save_path(getenv("TEST_SESS_DIR"));
        session_id(getenv("TEST_SESS_ID"));
        session_start(["read_and_close" => true]);
        echo empty($_SESSION) ? "DESTROYED" : "ALIVE";
    ', ['TEST_SESS_DIR' => $sessionDir, 'TEST_SESS_ID' => $authSess1]);
    assertSame('DESTROYED', trim($a5Verify['stdout']), 'auth_validate destroyed session on disk on session_version mismatch');
} finally {
    removeDirectoryRecursive($sessionDir);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
