<?php
/**
 * Shared zero-dependency PHP CLI test harness for standalone test scripts in tests/.
 *
 * Supports three assertion workflows:
 * - 'fail_fast': prints failure to STDERR and exits with code 1 immediately.
 * - 'counter': tracks pass/fail counts (optional verbose pass output) and exits via finishCounterTests().
 * - 'deferred': collects failure messages and exits via finishDeferredTests().
 */

declare(strict_types=1);

$GLOBALS['__testHarnessState'] = [
    'mode' => 'fail_fast',
    'verbosePass' => false,
    'passed' => 0,
    'failed' => 0,
    'failures' => [],
];

/**
 * Configure the assertion mode and reset counters/failure buffers.
 *
 * @param 'fail_fast'|'counter'|'deferred' $mode
 */
function testHarnessInit(string $mode = 'fail_fast', bool $verbosePass = false): void {
    if (!in_array($mode, ['fail_fast', 'counter', 'deferred'], true)) {
        throw new \InvalidArgumentException("Unsupported test harness mode: {$mode}");
    }

    $GLOBALS['__testHarnessState'] = [
        'mode' => $mode,
        'verbosePass' => $verbosePass,
        'passed' => 0,
        'failed' => 0,
        'failures' => [],
    ];
}

/**
 * Assert that a boolean condition is true according to the configured harness mode.
 */
function assertTrue(bool $condition, string $message): void {
    $state = &$GLOBALS['__testHarnessState'];
    $mode = $state['mode'] ?? 'fail_fast';

    if ($mode === 'counter') {
        if ($condition) {
            $state['passed']++;
            if (!empty($state['verbosePass'])) {
                echo "  [PASS] {$message}\n";
            }
        } else {
            $state['failed']++;
            if (!empty($state['verbosePass'])) {
                fwrite(STDERR, "  [FAIL] {$message}\n");
            } else {
                fwrite(STDERR, "FAIL: {$message}\n");
            }
        }
        return;
    }

    if ($mode === 'deferred') {
        if (!$condition) {
            $state['failures'][] = $message;
        }
        return;
    }

    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

/**
 * Strictly compare two values using assertTrue() with inline expected/actual formatting.
 */
function assertSame(mixed $expected, mixed $actual, string $message): void {
    $ok = ($expected === $actual);
    if (!$ok) {
        $message .= ' (expected: ' . var_export($expected, true) . ', actual: ' . var_export($actual, true) . ')';
    }
    assertTrue($ok, $message);
}

/**
 * Fail-fast strict comparison with multiline Expected/Actual output on STDERR.
 */
function assertSameValue(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        fwrite(
            STDERR,
            "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual:   " . var_export($actual, true) . "\n"
        );
        exit(1);
    }
}

/**
 * Fail-fast assertion that invoking $fn throws an instance of $expectedClass.
 *
 * @param class-string<\Throwable> $expectedClass
 */
function assertThrows(string $expectedClass, callable $fn, string $message): void {
    try {
        $fn();
    } catch (\Throwable $e) {
        if ($e instanceof $expectedClass) {
            return;
        }
        fwrite(
            STDERR,
            "FAIL: {$message} (expected {$expectedClass}, got " . get_class($e) . ": {$e->getMessage()})\n"
        );
        exit(1);
    }
    fwrite(STDERR, "FAIL: {$message} (no exception thrown)\n");
    exit(1);
}

/**
 * Print pass/fail summary for counter-mode tests and exit with status 0 or 1.
 */
function finishCounterTests(string $label = "\nSummary"): never {
    $state = $GLOBALS['__testHarnessState'];
    $passed = (int)($state['passed'] ?? 0);
    $failed = (int)($state['failed'] ?? 0);

    echo "{$label}: {$passed} passed, {$failed} failed.\n";
    exit($failed > 0 ? 1 : 0);
}

/**
 * Print deferred failures (and exit 1) or print the pass message (and exit 0).
 */
function finishDeferredTests(string $passMessage): never {
    $failures = $GLOBALS['__testHarnessState']['failures'] ?? [];
    if (count($failures) > 0) {
        fwrite(STDERR, 'FAILED (' . count($failures) . " assertion failures):\n");
        foreach ($failures as $failure) {
            fwrite(STDERR, "  - {$failure}\n");
        }
        exit(1);
    }

    echo rtrim($passMessage, "\r\n") . "\n";
    exit(0);
}

/**
 * Run a PHP snippet in a fresh subprocess with optional environment overrides.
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
    $proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__, 2), $env);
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
 * Recursively delete a directory tree, relaxing read-only permissions before unlinking.
 */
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
 * Return unique index names defined on a MySQL/MariaDB table.
 *
 * @return list<string>
 */
function getIndexNames(\mysqli $mysqli, string $table): array {
    $names = [];
    $res = $mysqli->query("SHOW INDEX FROM `{$table}`");
    assertTrue($res !== false, "SHOW INDEX failed on {$table}: " . $mysqli->error);
    while ($row = $res->fetch_assoc()) {
        $names[$row['Key_name']] = true;
    }
    $res->close();
    return array_keys($names);
}

/**
 * Define BASE_PATH pointing to the repository src/ directory if not already defined.
 */
function bootstrapTestBasePath(): string {
    $srcDir = dirname(__DIR__, 2) . '/src';
    if (!defined('BASE_PATH')) {
        define('BASE_PATH', $srcDir);
    }
    return $srcDir;
}

/**
 * Define a deterministic getCsrfToken() stub for standalone form rendering tests.
 */
function defineTestCsrfTokenStub(string $token = 'test_csrf_token_12345'): void {
    $GLOBALS['__testHarnessCsrfToken'] = $token;
    if (!function_exists('getCsrfToken')) {
        function getCsrfToken(): string {
            return (string)($GLOBALS['__testHarnessCsrfToken'] ?? 'test_csrf_token_12345');
        }
    }
}

/**
 * Start capturing PHP warnings, notices, and errors into an internal list.
 */
function startPhpErrorCapture(): void {
    $GLOBALS['__testHarnessPhpErrors'] = [];
    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        $GLOBALS['__testHarnessPhpErrors'][] = sprintf('[%d] %s in %s:%d', $severity, $message, $file, $line);
        return true;
    });
}

/**
 * Restore the previous PHP error handler and return all captured error messages.
 *
 * @return list<string>
 */
function stopPhpErrorCapture(): array {
    restore_error_handler();
    $errors = $GLOBALS['__testHarnessPhpErrors'] ?? [];
    $GLOBALS['__testHarnessPhpErrors'] = [];
    return $errors;
}
