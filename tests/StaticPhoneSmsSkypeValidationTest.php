<?php
/**
 * Regression tests for StaticQrcode phoneQrcode(), smsQrcode(), and skypeQrcode()
 * input validation, normalization, and URI encoding (CWE-74).
 *
 * Usage:
 *   php tests/StaticPhoneSmsSkypeValidationTest.php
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
 * Runs a StaticQrcode method in an isolated PHP subprocess using a stubbed
 * Qrcode generator so we can capture the exact payload and session flash state
 * even when failure() terminates via exit().
 *
 * @param string $method Method name on StaticQrcode ('phoneQrcode', 'smsQrcode', 'skypeQrcode').
 * @param array<int, mixed> $args Positional arguments to pass.
 * @return array{exitCode: int, result: array<string, mixed>, stderr: string}
 */
function runStaticQrcodeCase(string $method, array $args): array {
    global $repoRoot;

    $stubRoot = sys_get_temp_dir() . '/static_qr_uri_test_' . bin2hex(random_bytes(6));
    mkdir($stubRoot . '/config', 0755, true);
    mkdir($stubRoot . '/lib/ICS', 0755, true);
    mkdir($stubRoot . '/lib/vCard', 0755, true);
    mkdir($stubRoot . '/lib/Qrcode', 0755, true);
    file_put_contents($stubRoot . '/lib/Qrcode/AbstractQrcodeModel.php', '<?php require_once ' . var_export(dirname(__DIR__) . '/src/lib/Qrcode/AbstractQrcodeModel.php', true) . ';');

    $stubConfig = <<<'PHP'
<?php
define('BASE_PATH', %s);
define('QRCODE_GENERATOR', 'internal-endroid.qrcode');

if (!function_exists('withSessionWrite')) {
    function withSessionWrite(callable $fn): void {
        $fn();
    }
}
PHP;

    file_put_contents(
        $stubRoot . '/config/config.php',
        sprintf($stubConfig, var_export($stubRoot, true))
    );

    file_put_contents($stubRoot . '/lib/ICS/ICS.php', "<?php\n");
    file_put_contents($stubRoot . '/lib/vCard/vCard.php', "<?php\n");

    $stubQrcode = <<<'PHP'
<?php
class Qrcode {
    public static array $captured = [];
    public function __construct(string $type = 'static') {}
    public function sanitizeFilename(string $filename): string {
        return $filename !== '' ? $filename : 'test';
    }
    public function setFormRecoveryContext(...$args): void {}
    public function addQrcode(array $input_data, array $data_to_db, string $data_to_qrcode): void {
        self::$captured[] = [
            'type' => $data_to_db['type'] ?? null,
            'content' => $data_to_db['content'] ?? null,
            'encoded_data' => $data_to_qrcode,
            'decoded_payload' => urldecode($data_to_qrcode),
        ];
    }
}
PHP;
    file_put_contents($stubRoot . '/lib/Qrcode/Qrcode-endroid.php', $stubQrcode);

    $runner = <<<'PHP'
<?php
set_include_path(%s . PATH_SEPARATOR . get_include_path());
$_SESSION = ['type' => 'super', 'user_id' => 1];
$_POST = ['filename' => 'test-qr', 'format' => 'svg'];

require_once %s;

register_shutdown_function(function () {
    $out = [
        'failure' => $_SESSION['failure'] ?? null,
        'captured' => Qrcode::$captured,
    ];
    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
});

$qr = new StaticQrcode();
$method = %s;
$args = unserialize(%s);
$qr->$method(...$args);
PHP;

    $runnerFile = $stubRoot . '/runner.php';
    file_put_contents(
        $runnerFile,
        sprintf(
            $runner,
            var_export($stubRoot, true),
            var_export($repoRoot . '/src/lib/StaticQrcode/StaticQrcode.php', true),
            var_export($method, true),
            var_export(serialize($args), true)
        )
    );

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open([PHP_BINARY, $runnerFile], $descriptors, $pipes);
    if (!is_resource($proc)) {
        removeDirectoryRecursive($stubRoot);
        throw new RuntimeException('Failed to spawn PHP test subprocess.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    removeDirectoryRecursive($stubRoot);

    $decoded = json_decode((string)$stdout, true);
    return [
        'exitCode' => $exitCode,
        'result' => is_array($decoded) ? $decoded : ['raw_stdout' => $stdout],
        'stderr' => (string)$stderr,
    ];
}

echo "=== Valid Phone QR payloads ===\n";
$validPhoneCases = [
    ['+1', '5550100', 'TEL:+15550100', 'US +1 country code with plain digits'],
    ['1', '(555) 010-0199', 'TEL:15550100199', 'Digit-only country code from select with formatted phone'],
    ['', '+44 20 7946 0958', 'TEL:+442079460958', 'Empty country code with leading + in formatted phone'],
    [' 90392 ', ' 555-0100 ', 'TEL:903925550100', '5-digit country code with leading/trailing spaces'],
];
foreach ($validPhoneCases as [$cc, $num, $expectedPayload, $label]) {
    $res = runStaticQrcodeCase('phoneQrcode', [$cc, $num]);
    assertSame(0, $res['exitCode'], "phoneQrcode valid ({$label}): exit 0");
    assertSame(null, $res['result']['failure'] ?? null, "phoneQrcode valid ({$label}): no failure flash");
    assertSame(1, count($res['result']['captured'] ?? []), "phoneQrcode valid ({$label}): QR generated");
    assertSame(
        $expectedPayload,
        $res['result']['captured'][0]['decoded_payload'] ?? null,
        "phoneQrcode valid ({$label}): decoded payload matches"
    );
}

echo "\n=== Invalid / Injection Phone QR payloads ===\n";
$invalidPhoneCases = [
    ['+1', '5550100;ext=marker', 'semicolon parameter injection'],
    ['+1', '5550100:injected', 'colon delimiter injection'],
    ['+1', '5550100?foo=bar', 'query delimiter injection'],
    ['+1', '5550100&foo=bar', 'ampersand injection'],
    ['+1', '5550100#frag', 'fragment delimiter injection'],
    ['+1;ext=2', '5550100', 'semicolon in country code'],
    ['+1', "5550100\n", 'trailing newline control char'],
    ['+1', "555\x000100", 'NUL byte in phone number'],
    ['+1', '+5550100', 'leading + in phone number when country code is present'],
    ['+1', '--- ()', 'formatting characters without digits'],
    ['+', '5550100', 'lone + as country code'],
];
foreach ($invalidPhoneCases as [$cc, $num, $label]) {
    $res = runStaticQrcodeCase('phoneQrcode', [$cc, $num]);
    assertTrue(!empty($res['result']['failure']), "phoneQrcode invalid ({$label}): sets failure flash");
    assertSame(0, count($res['result']['captured'] ?? []), "phoneQrcode invalid ({$label}): no QR generated");
}

echo "\n=== Valid SMS QR payloads ===\n";
$validSmsCases = [
    ['+1', '555-0100', 'hello', 'SMSTO:+15550100:hello', 'standard SMS with hyphenated phone'],
    ['44', '(20) 7946 0958', "Line 1\nLine 2: with colon", "SMSTO:442079460958:Line 1\nLine 2: with colon", 'multiline SMS message with colon'],
    ['', '+1 555 0100', 'Code 1234', 'SMSTO:+15550100:Code 1234', 'empty country code with + in phone'],
];
foreach ($validSmsCases as [$cc, $num, $msg, $expectedPayload, $label]) {
    $res = runStaticQrcodeCase('smsQrcode', [$cc, $num, $msg]);
    assertSame(0, $res['exitCode'], "smsQrcode valid ({$label}): exit 0");
    assertSame(null, $res['result']['failure'] ?? null, "smsQrcode valid ({$label}): no failure flash");
    assertSame(1, count($res['result']['captured'] ?? []), "smsQrcode valid ({$label}): QR generated");
    assertSame(
        $expectedPayload,
        $res['result']['captured'][0]['decoded_payload'] ?? null,
        "smsQrcode valid ({$label}): decoded payload matches"
    );
}

echo "\n=== Invalid / Injection SMS QR payloads ===\n";
$invalidSmsCases = [
    ['+1', '5550100:injected-marker', 'hello', 'colon injection in phone number'],
    ['+1:evil', '5550100', 'hello', 'colon injection in country code'],
    ['+1', '5550100;ext=1', 'hello', 'semicolon injection in phone number'],
    ['+1', '5550100?body=x', 'hello', 'question mark injection in phone number'],
    ['+1', "5550100\r\n", 'hello', 'CRLF control chars in phone number'],
    ['+1', '5550100', "hello\x00world", 'NUL byte in SMS message'],
];
foreach ($invalidSmsCases as [$cc, $num, $msg, $label]) {
    $res = runStaticQrcodeCase('smsQrcode', [$cc, $num, $msg]);
    assertTrue(!empty($res['result']['failure']), "smsQrcode invalid ({$label}): sets failure flash");
    assertSame(0, count($res['result']['captured'] ?? []), "smsQrcode invalid ({$label}): no QR generated");
}

echo "\n=== Valid Skype QR payloads ===\n";
$validSkypeCases = [
    ['alice', 'skype:alice?call', 'simple handle'],
    ['alice.smith_1-2', 'skype:alice.smith_1-2?call', 'handle with dot, underscore, hyphen'],
    ['live:.cid.1234567890abcdef', 'skype:live:.cid.1234567890abcdef?call', 'live: prefixed handle kept literal'],
    ['live:alice_123', 'skype:live:alice_123?call', 'live: prefixed username kept literal'],
    ['alice@example.com', 'skype:alice@example.com?call', 'email-style Skype handle kept literal'],
];
foreach ($validSkypeCases as [$username, $expectedPayload, $label]) {
    $res = runStaticQrcodeCase('skypeQrcode', [$username]);
    assertSame(0, $res['exitCode'], "skypeQrcode valid ({$label}): exit 0");
    assertSame(null, $res['result']['failure'] ?? null, "skypeQrcode valid ({$label}): no failure flash");
    assertSame(1, count($res['result']['captured'] ?? []), "skypeQrcode valid ({$label}): QR generated");
    assertSame(
        $expectedPayload,
        $res['result']['captured'][0]['decoded_payload'] ?? null,
        "skypeQrcode valid ({$label}): decoded payload matches"
    );
}

echo "\n=== Invalid / Injection Skype QR payloads ===\n";
$invalidSkypeCases = [
    ['alice?chat&topic=marker#', 'query/action override injection'],
    ['live:alice?chat', 'query override on live: handle'],
    ['alice&topic=test', 'ampersand injection'],
    ['alice#fragment', 'fragment injection'],
    ['alice/path', 'slash injection'],
    ['alice bob', 'embedded whitespace'],
    ['alice:bob', 'arbitrary colon outside live: prefix'],
    ['live:', 'empty handle after live: prefix'],
    ["alice\n", 'trailing newline control char'],
    ["alice\x00bob", 'NUL byte in Skype username'],
];
foreach ($invalidSkypeCases as [$username, $label]) {
    $res = runStaticQrcodeCase('skypeQrcode', [$username]);
    assertTrue(!empty($res['result']['failure']), "skypeQrcode invalid ({$label}): sets failure flash");
    assertSame(0, count($res['result']['captured'] ?? []), "skypeQrcode invalid ({$label}): no QR generated");
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
