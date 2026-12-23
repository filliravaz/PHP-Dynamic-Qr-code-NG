<?php
/**
 * Unit and HTTP integration tests for shared responsive HTML error pages across
 * src/read.php, src/download.php, and src/authenticate.php.
 *
 * Run with: php tests/ErrorPagesTest.php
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

function assertSame($expected, $actual, string $message): void {
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        fwrite(STDERR, sprintf(
            "  [FAIL] %s (expected %s, got %s)\n",
            $message,
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

function assertContains(string $needle, string $haystack, string $message): void {
    assertTrue(str_contains($haystack, $needle), $message);
}

function assertNotContains(string $needle, string $haystack, string $message): void {
    assertTrue(!str_contains($haystack, $needle), $message);
}

echo "=== Part 1: Helper Unit Tests ===\n";

// 1.1 getErrorSupportLink validation
assertSame(null, getErrorSupportLink(''), 'Empty support URL returns null');
assertSame(null, getErrorSupportLink('javascript:alert(1)'), 'javascript: support URL is rejected');
assertSame(null, getErrorSupportLink('data:text/html,<h1>x</h1>'), 'data: support URL is rejected');
assertSame(null, getErrorSupportLink('https://user:pass@example.com/help'), 'URL with userinfo is rejected');
assertSame(null, getErrorSupportLink('mailto:not-an-email'), 'Invalid mailto: support URL is rejected');

$httpsLink = getErrorSupportLink('https://example.com/help', 'Help Center');
assertSame('https://example.com/help', $httpsLink['url'] ?? null, 'Valid HTTPS support URL accepted');
assertSame('Help Center', $httpsLink['label'] ?? null, 'Custom support label used');
assertSame(true, $httpsLink['external'] ?? null, 'HTTPS support link marked external');

$defaultLabelLink = getErrorSupportLink('https://example.com', '');
assertSame('Visit Website', $defaultLabelLink['label'] ?? null, 'Default label for HTTPS link is Visit Website');

$mailtoLink = getErrorSupportLink('mailto:support@example.com', '');
assertSame('mailto:support@example.com', $mailtoLink['url'] ?? null, 'Valid mailto: support URL accepted');
assertSame('Contact Support', $mailtoLink['label'] ?? null, 'Default label for mailto: is Contact Support');
assertSame(false, $mailtoLink['external'] ?? null, 'mailto: link not marked external');

// 1.2 getSafeRetryUrl validation
$_SERVER['REQUEST_URI'] = '/read.php?id=abc123';
assertSame('/read.php?id=abc123', getSafeRetryUrl('read.php'), 'Valid relative REQUEST_URI preserved');

$_SERVER['REQUEST_URI'] = '//evil.example/read.php';
assertSame('read.php', getSafeRetryUrl('read.php'), 'Protocol-relative REQUEST_URI rejected');

$_SERVER['REQUEST_URI'] = "/read.php?id=1\r\nX-Injected: 1";
assertSame('read.php', getSafeRetryUrl('read.php'), 'CRLF in REQUEST_URI rejected');

$_SERVER['REQUEST_URI'] = '/\\evil.example';
assertSame('read.php', getSafeRetryUrl('read.php'), 'Backslash in REQUEST_URI rejected');

// 1.3 renderErrorPageHtml structure, escaping, CSP compliance (no scripts/jQuery)
$html = renderErrorPageHtml(
    403,
    'Title <script>alert(1)</script>',
    'Message with "quotes" & <tags>',
    [
        'icon' => 'link_off',
        'variant' => 'warning',
        'status_text' => 'Disabled <b>link</b>',
        'action_label' => 'Try Again',
        'action_url' => '/read.php?id=abc&x=1',
        'secondary_label' => 'Need help?',
        'secondary_url' => 'https://example.com/help',
        'secondary_external' => true,
    ]
);

assertContains('<!DOCTYPE html>', $html, 'HTML5 doctype present');
assertContains('<meta name="viewport" content="width=device-width, initial-scale=1">', $html, 'Responsive viewport meta tag present');
assertContains('href="dist/css/error-page.css"', $html, 'Lightweight local stylesheet linked');
assertNotContains('<script', $html, 'No <script> tags rendered on error page');
assertNotContains('jquery', strtolower($html), 'No jQuery referenced on error page');
assertNotContains('adminlte', strtolower($html), 'No AdminLTE JS/CSS referenced on error page');
assertContains('Title &lt;script&gt;alert(1)&lt;/script&gt;', $html, 'Title is HTML-escaped');
assertContains('Message with &quot;quotes&quot; &amp; &lt;tags&gt;', $html, 'Message is HTML-escaped');
assertContains('Status 403 · Disabled &lt;b&gt;link&lt;/b&gt;', $html, 'Status caption is HTML-escaped');
assertContains('href="/read.php?id=abc&amp;x=1"', $html, 'Primary action URL is HTML-escaped');
assertContains('href="https://example.com/help"', $html, 'Secondary support link rendered');
assertContains('rel="noopener noreferrer"', $html, 'External secondary link sets rel=noopener noreferrer');

echo "\n=== Part 2: HTTP Endpoint Integration Tests ===\n";

$tmpDir = sys_get_temp_dir() . '/qr_error_pages_test_' . bin2hex(random_bytes(4));
$tmpSrc = $tmpDir . '/src';
$tmpSessions = $tmpDir . '/sessions';
mkdir($tmpDir, 0755, true);
mkdir($tmpSessions, 0700, true);

// Copy src/ so BASE_PATH resolves to our isolated stubbed copy
$copyCmd = 'cp -r ' . escapeshellarg($repoRoot . '/src') . ' ' . escapeshellarg($tmpSrc);
exec($copyCmd, $copyOut, $copyRc);
assertSame(0, $copyRc, 'Copied src/ to temporary sandbox directory');

// Replace MysqliDb and MigrationManager with lightweight in-memory stubs
file_put_contents($tmpSrc . '/lib/Database/MigrationManager.php', <<<'PHP'
<?php
class MigrationManager {
    public static function ensureMigrated($mysqli): void {}
}
PHP
);

file_put_contents($tmpSrc . '/lib/MysqliDb/MysqliDb.php', <<<'PHP'
<?php
class MysqliDb {
    private array $where = [];
    public function __construct($params = null) {}
    public function mysqli() { return (object)['connect_errno' => 0, 'errno' => 0]; }
    public function where($prop, $value = 'DBNULL', $operator = '=', $cond = 'AND') {
        $this->where[$prop] = $value;
        return $this;
    }
    public function inc($num = 1) { return $num; }
    public function update($tableName, $tableData, $numRows = null) {
        $this->where = [];
        return true;
    }
    public function getOne($tableName, $columns = '*') {
        $w = $this->where;
        $this->where = [];
        if ($tableName === 'users' && (int)($w['id'] ?? 0) === 1) {
            return [
                'id' => 1,
                'session_version' => 1,
                'must_change_password' => 0,
                'type' => 'super',
            ];
        }
        if ($tableName === 'dynamic_qrcodes') {
            $id = $w['identifier'] ?? null;
            if ($id === 'disabled01') {
                return ['id' => 10, 'identifier' => 'disabled01', 'state' => 'disable', 'link' => 'https://example.com/secret'];
            }
            if ($id === 'badurl01') {
                return ['id' => 11, 'identifier' => 'badurl01', 'state' => 'enable', 'link' => 'javascript:alert(1)'];
            }
            if ($id === 'valid01') {
                return ['id' => 12, 'identifier' => 'valid01', 'state' => 'enable', 'link' => 'https://example.com/ok'];
            }
            return null;
        }
        if ($tableName === 'static_qrcodes') {
            if ((int)($w['id'] ?? 0) === 42) {
                return ['id' => 42, 'filename' => 'missing_demo', 'qrcode' => 'nonexistent_file_42.png'];
            }
            return null;
        }
        return null;
    }
}
PHP
);

// Helper endpoint inside tmpSrc to seed an authenticated session for download.php tests
file_put_contents($tmpSrc . '/_test_login.php', <<<'PHP'
<?php
session_start();
$_SESSION['user_logged_in'] = true;
$_SESSION['user_id'] = 1;
$_SESSION['type'] = 'super';
$_SESSION['session_version'] = 1;
session_write_close();
echo 'OK';
PHP
);

function startPhpServer(string $docRoot, string $sessionDir, array $extraEnv = []): array {
    // Pick a free ephemeral port
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    $port = (int)substr($name, strrpos($name, ':') + 1);

    $env = array_merge($_ENV, getenv(), [
        'BASE_URL' => "http://127.0.0.1:{$port}",
        'TYPE' => 'local',
    ], $extraEnv);

    $cmd = sprintf(
        'php -d session.save_path=%s -S 127.0.0.1:%d -t %s',
        escapeshellarg($sessionDir),
        $port,
        escapeshellarg($docRoot)
    );
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $docRoot, $env);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    // Wait for server to listen
    $ready = false;
    for ($i = 0; $i < 40; $i++) {
        $conn = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.1);
        if ($conn) {
            fclose($conn);
            $ready = true;
            break;
        }
        usleep(50000);
    }

    return ['proc' => $proc, 'pipes' => $pipes, 'port' => $port, 'ready' => $ready];
}

function stopPhpServer(array $server): void {
    if (!empty($server['proc'])) {
        proc_terminate($server['proc']);
        foreach ($server['pipes'] as $p) {
            @fclose($p);
        }
        proc_close($server['proc']);
    }
}

function httpRequest(int $port, string $method, string $path, array $headers = []): array {
    $headerLines = ["Host: 127.0.0.1:{$port}", "Connection: close"];
    foreach ($headers as $k => $v) {
        $headerLines[] = "{$k}: {$v}";
    }
    $rawReq = "{$method} {$path} HTTP/1.1\r\n" . implode("\r\n", $headerLines) . "\r\n\r\n";

    $fp = fsockopen('127.0.0.1', $port, $errno, $errstr, 5);
    fwrite($fp, $rawReq);
    $rawResp = stream_get_contents($fp);
    fclose($fp);

    [$rawHeaders, $body] = explode("\r\n\r\n", $rawResp, 2);
    $lines = explode("\r\n", $rawHeaders);
    $statusLine = array_shift($lines);
    preg_match('/HTTP\/\S+\s+(\d+)/', $statusLine, $m);
    $status = isset($m[1]) ? (int)$m[1] : 0;

    $respHeaders = [];
    foreach ($lines as $line) {
        if (str_contains($line, ':')) {
            [$hk, $hv] = explode(':', $line, 2);
            $respHeaders[strtolower(trim($hk))][] = trim($hv);
        }
    }

    return ['status' => $status, 'headers' => $respHeaders, 'body' => $body];
}

$server = startPhpServer($tmpSrc, $tmpSessions, [
    'ERROR_SUPPORT_URL' => 'https://support.example.com/qr-help',
    'ERROR_SUPPORT_LABEL' => 'Contact Support Team',
]);

try {
    assertTrue($server['ready'], 'Local PHP test server started');
    $port = $server['port'];

    // 2.1 read.php: missing ID -> 400 HTML
    $res = httpRequest($port, 'GET', '/read.php');
    assertSame(400, $res['status'], 'read.php missing id returns HTTP 400');
    assertContains('text/html', $res['headers']['content-type'][0] ?? '', 'read.php missing id returns text/html');
    assertContains('<meta name="viewport"', $res['body'], 'read.php missing id includes viewport meta tag');
    assertContains('Try Again', $res['body'], 'read.php missing id includes Try Again action');
    assertContains('https://support.example.com/qr-help', $res['body'], 'read.php includes configured ERROR_SUPPORT_URL');
    assertContains('Contact Support Team', $res['body'], 'read.php includes configured ERROR_SUPPORT_LABEL');
    assertTrue(isset($res['headers']['content-security-policy']), 'read.php emits CSP header');

    // 2.2 read.php: invalid ID -> 400 HTML
    $res = httpRequest($port, 'GET', '/read.php?id=bad!id$');
    assertSame(400, $res['status'], 'read.php invalid id returns HTTP 400');
    assertContains('Invalid QR code link', $res['body'], 'read.php invalid id renders plain-language heading');
    assertNotContains('bad!id$', $res['body'], 'read.php invalid id does not echo raw malformed ID in body text');

    // 2.3 read.php: unknown ID -> 404 HTML
    $res = httpRequest($port, 'GET', '/read.php?id=unknown123');
    assertSame(404, $res['status'], 'read.php unknown id returns HTTP 404');
    assertContains('QR code not found', $res['body'], 'read.php unknown id renders not found heading');
    assertContains('Status 404', $res['body'], 'read.php unknown id renders Status 404 caption');

    // 2.4 read.php: disabled QR -> 403 HTML
    $res = httpRequest($port, 'GET', '/read.php?id=disabled01');
    assertSame(403, $res['status'], 'read.php disabled QR returns HTTP 403');
    assertContains('This QR link is currently disabled', $res['body'], 'read.php disabled QR matches approved copy');
    assertContains('Status 403 · Disabled link', $res['body'], 'read.php disabled QR shows Status 403 caption');
    assertNotContains('https://example.com/secret', $res['body'], 'read.php disabled QR does not leak destination link');

    // 2.5 read.php: invalid stored URL -> 400 HTML
    $res = httpRequest($port, 'GET', '/read.php?id=badurl01');
    assertSame(400, $res['status'], 'read.php invalid stored URL returns HTTP 400');
    assertContains('Destination link unavailable', $res['body'], 'read.php invalid URL renders plain-language heading');
    assertNotContains('javascript:alert(1)', $res['body'], 'read.php invalid URL does not leak unsafe URL');

    // 2.6 read.php: valid enabled QR -> 302 redirect
    $res = httpRequest($port, 'GET', '/read.php?id=valid01');
    assertSame(302, $res['status'], 'read.php valid enabled QR still returns HTTP 302');
    assertSame('https://example.com/ok', $res['headers']['location'][0] ?? '', 'read.php valid QR redirects to destination');

    // Obtain authenticated session cookie for download.php tests
    $loginRes = httpRequest($port, 'GET', '/_test_login.php');
    $setCookie = $loginRes['headers']['set-cookie'][0] ?? '';
    $cookieHeader = explode(';', $setCookie)[0];
    assertTrue($cookieHeader !== '', 'Authenticated test session cookie acquired');

    // 2.7 download.php: expired ZIP -> 404 HTML with Back to QR Codes
    $res = httpRequest($port, 'GET', '/download.php?zip=0123456789abcdef0123456789abcdef', ['Cookie' => $cookieHeader]);
    assertSame(404, $res['status'], 'download.php expired ZIP returns HTTP 404');
    assertContains('text/html', $res['headers']['content-type'][0] ?? '', 'download.php expired ZIP returns HTML');
    assertContains('Back to QR Codes', $res['body'], 'download.php expired ZIP includes Back to QR Codes button');
    assertContains('href="dynamic_qrcodes.php"', $res['body'], 'download.php expired ZIP links to dynamic_qrcodes.php');
    assertContains('href="index.php"', $res['body'], 'download.php expired ZIP links to dashboard');

    // 2.8 download.php: invalid ZIP format -> 400 HTML
    $res = httpRequest($port, 'GET', '/download.php?zip=not-a-valid-hex', ['Cookie' => $cookieHeader]);
    assertSame(400, $res['status'], 'download.php invalid ZIP returns HTTP 400');
    assertContains('text/html', $res['headers']['content-type'][0] ?? '', 'download.php invalid ZIP returns HTML');

    // 2.9 download.php: missing QR file without ?view -> 404 HTML with Back to Static QR Codes
    $res = httpRequest($port, 'GET', '/download.php?type=static&id=42', ['Cookie' => $cookieHeader]);
    assertSame(404, $res['status'], 'download.php missing QR file returns HTTP 404');
    assertContains('text/html', $res['headers']['content-type'][0] ?? '', 'download.php missing QR file returns HTML');
    assertContains('Back to Static QR Codes', $res['body'], 'download.php static missing file links back to static QR codes');
    assertContains('href="static_qrcodes.php"', $res['body'], 'download.php static missing file links to static_qrcodes.php');

    // 2.10 download.php: missing QR file WITH ?view=1 -> 404 non-HTML plain text
    $res = httpRequest($port, 'GET', '/download.php?type=static&id=42&view=1', ['Cookie' => $cookieHeader]);
    assertSame(404, $res['status'], 'download.php?view missing file returns HTTP 404');
    assertContains('text/plain', $res['headers']['content-type'][0] ?? '', 'download.php?view returns text/plain');
    assertNotContains('<!DOCTYPE html>', $res['body'], 'download.php?view does not return HTML document');
    assertNotContains('<html', $res['body'], 'download.php?view has no <html> markup');

    // 2.11 download.php: invalid params without ?view -> 400 HTML, with ?view -> 400 text/plain
    $res = httpRequest($port, 'GET', '/download.php?type=bad&id=0', ['Cookie' => $cookieHeader]);
    assertSame(400, $res['status'], 'download.php invalid params returns HTTP 400');
    assertContains('text/html', $res['headers']['content-type'][0] ?? '', 'download.php invalid params returns HTML');

    $res = httpRequest($port, 'GET', '/download.php?type=bad&id=0&view=1', ['Cookie' => $cookieHeader]);
    assertSame(400, $res['status'], 'download.php?view invalid params returns HTTP 400');
    assertContains('text/plain', $res['headers']['content-type'][0] ?? '', 'download.php?view invalid params returns text/plain');

    // 2.12 authenticate.php: GET -> 302 redirect to login.php
    $res = httpRequest($port, 'GET', '/authenticate.php');
    assertSame(302, $res['status'], 'authenticate.php GET returns HTTP 302');
    assertSame('login.php', $res['headers']['location'][0] ?? '', 'authenticate.php GET redirects to login.php');

    // 2.13 authenticate.php: PUT and DELETE -> 405 with Allow: POST and HTML error page
    foreach (['PUT', 'DELETE'] as $method) {
        $res = httpRequest($port, $method, '/authenticate.php');
        assertSame(405, $res['status'], "authenticate.php {$method} returns HTTP 405");
        assertSame('POST', $res['headers']['allow'][0] ?? '', "authenticate.php {$method} sends Allow: POST");
        assertContains('text/html', $res['headers']['content-type'][0] ?? '', "authenticate.php {$method} returns HTML error page");
        assertContains('Go to Sign In', $res['body'], "authenticate.php {$method} includes Go to Sign In button");
        assertContains('href="login.php"', $res['body'], "authenticate.php {$method} links to login.php");
        assertContains('Status 405', $res['body'], "authenticate.php {$method} includes Status 405 caption");
    }

    // 2.14 Verify local error-page.css is served cleanly
    $cssRes = httpRequest($port, 'GET', '/dist/css/error-page.css');
    assertSame(200, $cssRes['status'], 'dist/css/error-page.css is served with HTTP 200');
} finally {
    stopPhpServer($server);
    exec('rm -rf ' . escapeshellarg($tmpDir));
}

echo "\nResults: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
