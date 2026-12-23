<?php
/**
 * Regression tests for remember-me cookie type and format validation (CWE-843).
 *
 * Verifies:
 * 1. Unit tests for validateRememberMeCookieToken() in src/helpers/helpers.php.
 * 2. Live HTTP tests for src/logout.php and src/login.php against a recording MysqliDb
 *    stub confirming array-typed cookies (series_id[]=x), empty strings, and malformed
 *    values never trigger SELECT or UPDATE queries binding integer 0, and that
 *    unauthenticated logout cannot revoke a session by series_id alone.
 *
 * Usage:
 *   php tests/RememberMeCookieValidationTest.php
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
 * Send a raw HTTP request to the local test PHP server without following redirects.
 *
 * @param array<string, string> $headers
 * @return array{status: int, headers: array<int, string>, body: string}
 */
function sendHttpRequest(string $method, string $url, array $headers = [], ?string $body = null): array {
    $headerLines = [];
    foreach ($headers as $name => $value) {
        $headerLines[] = "{$name}: {$value}";
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5,
        ],
    ]);

    $responseBody = @file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    if (!empty($responseHeaders[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $responseHeaders[0], $m)) {
        $status = (int)$m[1];
    }

    return [
        'status' => $status,
        'headers' => $responseHeaders,
        'body' => $responseBody !== false ? $responseBody : '',
    ];
}

function getHeaderValue(array $headers, string $name): ?string {
    $prefix = strtolower($name) . ':';
    foreach ($headers as $line) {
        if (str_starts_with(strtolower($line), $prefix)) {
            return trim(substr($line, strlen($prefix)));
        }
    }
    return null;
}

function hasClearedCookie(array $headers, string $cookieName): bool {
    foreach ($headers as $line) {
        if (
            stripos($line, 'Set-Cookie:') === 0 &&
            preg_match('/^Set-Cookie:\s*' . preg_quote($cookieName, '/') . '=(?:deleted|;)/i', $line) === 1
        ) {
            return true;
        }
    }
    return false;
}

/**
 * @return array<int, array<string, mixed>>
 */
function readQueryLog(string $logFile): array {
    if (!file_exists($logFile)) {
        return [];
    }
    $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }
    $entries = [];
    foreach ($lines as $line) {
        $decoded = json_decode($line, true);
        if (is_array($decoded)) {
            $entries[] = $decoded;
        }
    }
    return $entries;
}

function clearQueryLog(string $logFile): void {
    file_put_contents($logFile, '');
}

echo "=== Part 1: Unit tests for validateRememberMeCookieToken() ===\n";

$validHexSeries = bin2hex(random_bytes(16)); // 32 chars
$validHexToken = bin2hex(random_bytes(32));  // 64 chars
$legacySeries = 'AbCdEf1234567890';          // 16-char legacy alphanumeric

assertSame($validHexSeries, validateRememberMeCookieToken($validHexSeries, 16, 60), 'Accepts valid 32-char hex series_id');
assertSame($validHexToken, validateRememberMeCookieToken($validHexToken, 16, 128), 'Accepts valid 64-char hex remember_token');
assertSame($legacySeries, validateRememberMeCookieToken($legacySeries, 16, 60), 'Accepts legacy 16-char alphanumeric series_id');

// Non-string values must return null (never boolean false)
assertSame(null, validateRememberMeCookieToken(['x'], 16, 60), 'Rejects array-typed cookie value');
assertSame(null, validateRememberMeCookieToken(['a' => 'b'], 16, 60), 'Rejects associative array cookie value');
assertSame(null, validateRememberMeCookieToken(false, 16, 60), 'Rejects boolean false');
assertSame(null, validateRememberMeCookieToken(true, 16, 60), 'Rejects boolean true');
assertSame(null, validateRememberMeCookieToken(null, 16, 60), 'Rejects null');
assertSame(null, validateRememberMeCookieToken(0, 16, 60), 'Rejects integer 0');
assertSame(null, validateRememberMeCookieToken(1234567890123456, 16, 60), 'Rejects integer value');

// Empty, short, long, or malformed strings must return null
assertSame(null, validateRememberMeCookieToken('', 16, 60), 'Rejects empty string');
assertSame(null, validateRememberMeCookieToken('short123', 16, 60), 'Rejects string shorter than minLength');
assertSame(null, validateRememberMeCookieToken(str_repeat('a', 61), 16, 60), 'Rejects series_id exceeding maxLength 60');
assertSame(null, validateRememberMeCookieToken(str_repeat('a', 129), 16, 128), 'Rejects remember_token exceeding maxLength 128');
assertSame(null, validateRememberMeCookieToken($validHexSeries . "\n", 16, 60), 'Rejects trailing newline');
assertSame(null, validateRememberMeCookieToken($validHexSeries . "\0", 16, 60), 'Rejects NUL byte');
assertSame(null, validateRememberMeCookieToken("0123456789abcdef' OR '1'='1", 16, 60), 'Rejects SQL metacharacters');
assertSame(null, validateRememberMeCookieToken('01234567 89abcdef0123456789abcdef', 16, 60), 'Rejects whitespace');

echo "\n=== Part 2: HTTP regression tests for logout.php and login.php ===\n";

$tmpDir = sys_get_temp_dir() . '/qr_remember_me_test_' . bin2hex(random_bytes(6));
$docRoot = $tmpDir . '/src';
$sessionDir = $tmpDir . '/sessions';
$queryLog = $tmpDir . '/queries.jsonl';
$fixtureFile = $tmpDir . '/fixtures.json';

mkdir($docRoot . '/config', 0755, true);
mkdir($docRoot . '/helpers', 0755, true);
mkdir($docRoot . '/lib/MysqliDb', 0755, true);
mkdir($sessionDir, 0755, true);

copy($repoRoot . '/src/logout.php', $docRoot . '/logout.php');
copy($repoRoot . '/src/login.php', $docRoot . '/login.php');
copy($repoRoot . '/src/helpers/helpers.php', $docRoot . '/helpers/helpers.php');
copy($repoRoot . '/src/helpers/auth_helpers.php', $docRoot . '/helpers/auth_helpers.php');
copy($repoRoot . '/src/lib/MysqliDb/MysqliDb.php', $docRoot . '/lib/MysqliDb/MysqliDb.php');

$validUserSeries = '0a1b2c3d4e5f67890a1b2c3d4e5f6789';
$validUserToken = bin2hex(random_bytes(32));
$wrongValidToken = bin2hex(random_bytes(32));
$legacyUserSeries = 'LegacyToken12345';
$legacyUserToken = 'LegacySecretToken9876543210';

$fixtures = [
    $validUserSeries => [
        'id' => 7,
        'username' => 'alice',
        'series_id' => $validUserSeries,
        'remember_token' => password_hash($validUserToken, PASSWORD_DEFAULT),
        'expires' => date('Y-m-d H:i:s', time() + 86400),
        'type' => 'admin',
        'must_change_password' => 0,
        'session_version' => 1,
    ],
    $legacyUserSeries => [
        'id' => 9,
        'username' => 'legacy_user',
        'series_id' => $legacyUserSeries,
        'remember_token' => password_hash($legacyUserToken, PASSWORD_DEFAULT),
        'expires' => date('Y-m-d H:i:s', time() + 86400),
        'type' => 'admin',
        'must_change_password' => 0,
        'session_version' => 1,
    ],
];
file_put_contents($fixtureFile, json_encode($fixtures));
file_put_contents($queryLog, '');

// Stub config/config.php that uses the real helpers.php and MysqliDb::_determineType()
$stubConfig = <<<'PHP'
<?php
define('DATABASE_PREFIX', 'qr_');
define('BASE_PATH', dirname(__DIR__));
define('BASE_URL', 'http://127.0.0.1');
require_once BASE_PATH . '/helpers/helpers.php';
require_once BASE_PATH . '/helpers/auth_helpers.php';
require_once BASE_PATH . '/lib/MysqliDb/MysqliDb.php';

class RecordingMysqliDb extends MysqliDb {
    private string $logFile;
    private string $fixtureFile;
    /** @var array<int, array{prop: string, value: mixed, php_type: string, bind_type: string}> */
    private array $recordedWhere = [];

    public function __construct(string $logFile, string $fixtureFile) {
        $this->logFile = $logFile;
        $this->fixtureFile = $fixtureFile;
    }

    public function where($whereProp, $whereValue = 'DBNULL', $operator = '=', $cond = 'AND') {
        $this->recordedWhere[] = [
            'prop' => (string)$whereProp,
            'value' => $whereValue,
            'php_type' => gettype($whereValue),
            'bind_type' => $this->_determineType($whereValue),
        ];
        return $this;
    }

    public function getOne($tableName, $columns = '*') {
        $entry = [
            'op' => 'SELECT',
            'table' => $tableName,
            'where' => $this->recordedWhere,
        ];
        file_put_contents($this->logFile, json_encode($entry) . "\n", FILE_APPEND);

        $fixtures = json_decode((string)file_get_contents($this->fixtureFile), true) ?: [];
        $matched = null;
        foreach ($this->recordedWhere as $w) {
            if ($w['prop'] === 'series_id' && is_string($w['value']) && isset($fixtures[$w['value']])) {
                $matched = $fixtures[$w['value']];
                break;
            }
        }
        $this->count = $matched !== null ? 1 : 0;
        $this->recordedWhere = [];
        return $matched;
    }

    public function update($tableName, $tableData, $numRows = null) {
        $entry = [
            'op' => 'UPDATE',
            'table' => $tableName,
            'where' => $this->recordedWhere,
            'data_keys' => array_keys($tableData),
        ];
        file_put_contents($this->logFile, json_encode($entry) . "\n", FILE_APPEND);
        $this->count = 1;
        $this->recordedWhere = [];
        return true;
    }
}

function getDbInstance() {
    static $db = null;
    if ($db === null) {
        $db = new RecordingMysqliDb(getenv('TEST_QUERY_LOG'), getenv('TEST_FIXTURE_FILE'));
    }
    return $db;
}
PHP;
file_put_contents($docRoot . '/config/config.php', $stubConfig);

// Helper endpoint to bootstrap an authenticated session for testing authenticated logout
$sessionSeedEndpoint = <<<'PHP'
<?php
require_once './config/config.php';
session_start();
$_SESSION['user_logged_in'] = true;
$_SESSION['user_id'] = 42;
$_SESSION['type'] = 'admin';
$csrf = getCsrfToken();
releaseSessionLock();
header('Content-Type: application/json');
echo json_encode(['csrf_token' => $csrf]);
PHP;
file_put_contents($docRoot . '/_seed_session.php', $sessionSeedEndpoint);

// Pick a free ephemeral port
$sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($sock === false) {
    fwrite(STDERR, "Failed to allocate ephemeral port: {$errstr}\n");
    removeDirectoryRecursive($tmpDir);
    exit(1);
}
$sockName = stream_socket_get_name($sock, false);
fclose($sock);
$port = (int)substr((string)$sockName, strrpos((string)$sockName, ':') + 1);

$env = array_merge($_ENV, getenv() ?: [], [
    'TEST_QUERY_LOG' => $queryLog,
    'TEST_FIXTURE_FILE' => $fixtureFile,
]);
$cmd = sprintf(
    '%s -d session.save_path=%s -S 127.0.0.1:%d -t %s',
    escapeshellarg(PHP_BINARY),
    escapeshellarg($sessionDir),
    $port,
    escapeshellarg($docRoot)
);
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$serverProc = proc_open($cmd, $descriptors, $pipes, $docRoot, $env);
if (!is_resource($serverProc)) {
    fwrite(STDERR, "Failed to start local PHP server.\n");
    removeDirectoryRecursive($tmpDir);
    exit(1);
}
fclose($pipes[0]);
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);

// Wait for server readiness
$baseUrl = "http://127.0.0.1:{$port}";
$ready = false;
for ($i = 0; $i < 40; $i++) {
    $conn = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.1);
    if (is_resource($conn)) {
        fclose($conn);
        $ready = true;
        break;
    }
    usleep(50000);
}
assertTrue($ready, "Local PHP test server started on 127.0.0.1:{$port}");

try {
    if ($ready) {
        // 1. Unauthenticated POST /logout.php with array-typed series_id[]=x
        clearQueryLog($queryLog);
        $res = sendHttpRequest('POST', "{$baseUrl}/logout.php", [
            'Cookie' => 'series_id[]=x',
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(302, $res['status'], 'POST /logout.php with series_id[]=x returns 302');
        assertSame('login.php', getHeaderValue($res['headers'], 'Location'), 'POST /logout.php with series_id[]=x redirects to login.php');
        assertSame(0, count($queries), 'POST /logout.php with series_id[]=x executes zero DB queries');
        assertTrue(hasClearedCookie($res['headers'], 'series_id'), 'POST /logout.php with series_id[]=x clears series_id cookie');

        // 2. Unauthenticated POST /logout.php with valid series_id alone (no remember_token)
        clearQueryLog($queryLog);
        $res = sendHttpRequest('POST', "{$baseUrl}/logout.php", [
            'Cookie' => "series_id={$validUserSeries}",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(302, $res['status'], 'POST /logout.php with series_id alone returns 302');
        assertSame(0, count($queries), 'POST /logout.php with series_id alone executes zero DB queries (requires remember_token proof)');

        // 3. Unauthenticated POST /logout.php with valid series_id + array-typed remember_token[]=x
        clearQueryLog($queryLog);
        $res = sendHttpRequest('POST', "{$baseUrl}/logout.php", [
            'Cookie' => "series_id={$validUserSeries}; remember_token[]=x",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(0, count($queries), 'POST /logout.php with remember_token[]=x executes zero DB queries');

        // 4. Unauthenticated POST /logout.php with valid series_id + wrong remember_token
        clearQueryLog($queryLog);
        $res = sendHttpRequest('POST', "{$baseUrl}/logout.php", [
            'Cookie' => "series_id={$validUserSeries}; remember_token={$wrongValidToken}",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(1, count($queries), 'POST /logout.php with wrong remember_token only performs SELECT lookup');
        assertSame('SELECT', $queries[0]['op'] ?? null, 'Only SELECT is executed when remember_token does not verify');
        assertSame('s', $queries[0]['where'][0]['bind_type'] ?? null, 'SELECT binds series_id as string (s)');

        // 5. Unauthenticated POST /logout.php with valid series_id + matching remember_token
        clearQueryLog($queryLog);
        $res = sendHttpRequest('POST', "{$baseUrl}/logout.php", [
            'Cookie' => "series_id={$validUserSeries}; remember_token={$validUserToken}",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(2, count($queries), 'POST /logout.php with valid series_id + matching remember_token performs SELECT then UPDATE');
        assertSame('SELECT', $queries[0]['op'] ?? null, 'First query is SELECT by series_id');
        assertSame('s', $queries[0]['where'][0]['bind_type'] ?? null, 'SELECT binds series_id as string (s)');
        assertSame('UPDATE', $queries[1]['op'] ?? null, 'Second query is UPDATE after password_verify succeeds');
        assertSame('id', $queries[1]['where'][0]['prop'] ?? null, 'UPDATE targets verified user primary key id');
        assertSame(7, $queries[1]['where'][0]['value'] ?? null, 'UPDATE targets verified user id 7');

        // 6. Authenticated POST /logout.php with valid session + CSRF token (even without cookies)
        clearQueryLog($queryLog);
        $seedRes = sendHttpRequest('GET', "{$baseUrl}/_seed_session.php");
        $seedData = json_decode($seedRes['body'], true);
        $sessionCookie = '';
        foreach ($seedRes['headers'] as $h) {
            if (stripos($h, 'Set-Cookie:') === 0 && preg_match('/^Set-Cookie:\s*([^;]+)/i', $h, $m)) {
                $sessionCookie = $m[1];
                break;
            }
        }
        assertTrue($sessionCookie !== '' && !empty($seedData['csrf_token']), 'Seeded authenticated session with CSRF token');
        $res = sendHttpRequest(
            'POST',
            "{$baseUrl}/logout.php",
            [
                'Cookie' => $sessionCookie,
                'Content-Type' => 'application/x-www-form-urlencoded',
            ],
            http_build_query(['csrf_token' => $seedData['csrf_token']])
        );
        $queries = readQueryLog($queryLog);
        assertSame(302, $res['status'], 'Authenticated POST /logout.php returns 302');
        assertSame(1, count($queries), 'Authenticated POST /logout.php executes single UPDATE by user_id');
        assertSame('UPDATE', $queries[0]['op'] ?? null, 'Authenticated logout executes UPDATE');
        assertSame('id', $queries[0]['where'][0]['prop'] ?? null, 'Authenticated logout updates by id');
        assertSame(42, $queries[0]['where'][0]['value'] ?? null, 'Authenticated logout updates session user_id 42');

        // 7. GET /login.php with array-typed series_id[]=x + valid remember_token
        clearQueryLog($queryLog);
        $res = sendHttpRequest('GET', "{$baseUrl}/login.php", [
            'Cookie' => "series_id[]=x; remember_token={$validUserToken}",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(302, $res['status'], 'GET /login.php with series_id[]=x redirects to login.php');
        assertSame('login.php', getHeaderValue($res['headers'], 'Location'), 'GET /login.php with series_id[]=x Location is login.php');
        assertSame(0, count($queries), 'GET /login.php with series_id[]=x executes zero DB queries');
        assertTrue(hasClearedCookie($res['headers'], 'series_id'), 'GET /login.php with series_id[]=x clears series_id cookie');
        assertTrue(hasClearedCookie($res['headers'], 'remember_token'), 'GET /login.php with series_id[]=x clears remember_token cookie');

        // 8. GET /login.php with valid series_id + array-typed remember_token[]=x
        clearQueryLog($queryLog);
        $res = sendHttpRequest('GET', "{$baseUrl}/login.php", [
            'Cookie' => "series_id={$validUserSeries}; remember_token[]=x",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(302, $res['status'], 'GET /login.php with remember_token[]=x redirects to login.php');
        assertSame(0, count($queries), 'GET /login.php with remember_token[]=x executes zero DB queries');

        // 9. GET /login.php with empty / malformed remember-me cookies
        foreach ([
            'empty cookies' => 'series_id=; remember_token=',
            'malformed series_id' => "series_id=bad!token%27; remember_token={$validUserToken}",
            'short series_id' => "series_id=abc; remember_token={$validUserToken}",
        ] as $label => $cookieHeader) {
            clearQueryLog($queryLog);
            $res = sendHttpRequest('GET', "{$baseUrl}/login.php", [
                'Cookie' => $cookieHeader,
            ]);
            $queries = readQueryLog($queryLog);
            assertSame(302, $res['status'], "GET /login.php with {$label} redirects to login.php");
            assertSame(0, count($queries), "GET /login.php with {$label} executes zero DB queries");
        }

        // 10. GET /login.php with valid hex series_id + matching remember_token
        clearQueryLog($queryLog);
        $res = sendHttpRequest('GET', "{$baseUrl}/login.php", [
            'Cookie' => "series_id={$validUserSeries}; remember_token={$validUserToken}",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(302, $res['status'], 'GET /login.php with valid hex remember-me cookies succeeds with 302');
        assertSame('index.php', getHeaderValue($res['headers'], 'Location'), 'GET /login.php with valid hex cookies redirects to index.php');
        assertSame(2, count($queries), 'GET /login.php with valid hex cookies executes SELECT and token-rotation UPDATE');
        assertSame('SELECT', $queries[0]['op'] ?? null, 'First query on valid auto-login is SELECT');
        assertSame('s', $queries[0]['where'][0]['bind_type'] ?? null, 'Auto-login SELECT binds series_id as string (s)');
        assertSame($validUserSeries, $queries[0]['where'][0]['value'] ?? null, 'Auto-login SELECT binds exact series_id string');

        // 11. GET /login.php with legacy alphanumeric series_id + matching remember_token
        clearQueryLog($queryLog);
        $res = sendHttpRequest('GET', "{$baseUrl}/login.php", [
            'Cookie' => "series_id={$legacyUserSeries}; remember_token={$legacyUserToken}",
        ]);
        $queries = readQueryLog($queryLog);
        assertSame(302, $res['status'], 'GET /login.php with legacy alphanumeric remember-me cookies succeeds');
        assertSame('index.php', getHeaderValue($res['headers'], 'Location'), 'Legacy alphanumeric remember-me cookies redirect to index.php');
        assertSame('s', $queries[0]['where'][0]['bind_type'] ?? null, 'Legacy auto-login SELECT binds series_id as string (s)');
    }
} finally {
    proc_terminate($serverProc);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($serverProc);
    removeDirectoryRecursive($tmpDir);
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
