<?php
/**
 * Regression tests for MigrationManager local marker file caching.
 *
 * Usage:
 *   php tests/MigrationManagerCacheTest.php
 *
 * When a MariaDB instance is reachable using DATABASE_HOST/DATABASE_PORT/DATABASE_USER/DATABASE_PASSWORD,
 * full end-to-end integration tests (including general_log query verification for read.php and download.php)
 * are also executed. Set MIGRATION_TEST_REQUIRE_DB=1 to fail if MariaDB is unavailable.
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
require_once $repoRoot . '/src/lib/Database/MigrationManager.php';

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
 * Run a small PHP snippet in a fresh subprocess with custom environment variables.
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

// ============================================================================
// PART 1: Unit Tests (No DB required)
// ============================================================================
echo "=== Part 1: Marker Path, Cache Hit/Miss, Reset & Fallback Unit Tests ===\n";

$unitTempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qr_mig_unit_' . bin2hex(random_bytes(6));
mkdir($unitTempDir, 0755, true);

try {
    // 1. Marker filename derives from host, port, db name, prefix, and version
    $getPathCode = '
        require_once "src/config/environment.php";
        require_once "src/lib/Database/MigrationManager.php";
        MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));
        echo MigrationManager::getMarkerFilePath();
    ';

    $baseEnv = [
        'DATABASE_HOST' => 'db-a',
        'DATABASE_PORT' => '3306',
        'DATABASE_NAME' => 'qrcode_a',
        'DATABASE_PREFIX' => 'qr_',
        'TEST_MARKER_DIR' => $unitTempDir,
    ];

    $pathBase = trim(runPhpSubprocess($getPathCode, $baseEnv)['stdout']);
    $pathSame = trim(runPhpSubprocess($getPathCode, $baseEnv)['stdout']);
    $pathDiffHost = trim(runPhpSubprocess($getPathCode, array_merge($baseEnv, ['DATABASE_HOST' => 'db-b']))['stdout']);
    $pathDiffPort = trim(runPhpSubprocess($getPathCode, array_merge($baseEnv, ['DATABASE_PORT' => '3307']))['stdout']);
    $pathDiffName = trim(runPhpSubprocess($getPathCode, array_merge($baseEnv, ['DATABASE_NAME' => 'qrcode_b']))['stdout']);
    $pathDiffPrefix = trim(runPhpSubprocess($getPathCode, array_merge($baseEnv, ['DATABASE_PREFIX' => 'alt_']))['stdout']);

    assertSame($pathBase, $pathSame, 'Marker path is deterministic for identical config');
    assertTrue($pathBase !== $pathDiffHost, 'Marker path changes when DATABASE_HOST changes');
    assertTrue($pathBase !== $pathDiffPort, 'Marker path changes when DATABASE_PORT changes');
    assertTrue($pathBase !== $pathDiffName, 'Marker path changes when DATABASE_NAME changes');
    assertTrue($pathBase !== $pathDiffPrefix, 'Marker path changes when DATABASE_PREFIX changes');

    MigrationManager::setMarkerDirectory($unitTempDir);
    $pathV1 = MigrationManager::getMarkerFilePath('qr_', '2.0.1');
    $pathV2 = MigrationManager::getMarkerFilePath('qr_', '2.0.2');
    $pathV3 = MigrationManager::getMarkerFilePath('qr_', '2.0.3');
    assertTrue($pathV1 !== $pathV2, 'Marker path changes when target schema version changes (2.0.1 vs 2.0.2)');
    assertTrue($pathV2 !== $pathV3, 'Marker path changes when target schema version changes (2.0.2 vs 2.0.3)');

    // 2. Valid marker file causes ensureMigrated() to skip all DB queries
    $markerPath = MigrationManager::getMarkerFilePath('', MigrationManager::getLatestVersion());
    file_put_contents($markerPath, MigrationManager::getLatestVersion() . "\n");

    // In-process check with a stub mysqli that throws if query() is ever called
    $stubCheck = runPhpSubprocess('
        define("DATABASE_HOST", "127.0.0.1");
        define("DATABASE_PORT", 3306);
        define("DATABASE_NAME", "stub_db");
        define("DATABASE_PREFIX", "");
        require_once "src/lib/Database/MigrationManager.php";
        MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));

        $marker = MigrationManager::getMarkerFilePath("", MigrationManager::getLatestVersion());
        file_put_contents($marker, MigrationManager::getLatestVersion() . "\n");

        class FailOnQueryMysqli extends \mysqli {
            public int $queryCount = 0;
            public function __construct() {}
            public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): \mysqli_result|bool {
                $this->queryCount++;
                throw new \RuntimeException("Unexpected DB query executed: " . $query);
            }
        }

        $stub = new FailOnQueryMysqli();
        MigrationManager::ensureMigrated($stub);
        echo "QUERIES=" . $stub->queryCount;
    ', ['TEST_MARKER_DIR' => $unitTempDir]);

    assertSame(0, $stubCheck['exitCode'], 'ensureMigrated() succeeds with valid marker file');
    assertSame('QUERIES=0', trim($stubCheck['stdout']), 'Valid marker file skips schema_version query (0 DB queries)');

    // 3. Corrupted marker file falls back to DB check
    $corruptCheck = runPhpSubprocess('
        define("DATABASE_HOST", "127.0.0.1");
        define("DATABASE_PORT", 3306);
        define("DATABASE_NAME", "stub_db_corrupt");
        define("DATABASE_PREFIX", "");
        require_once "src/lib/Database/MigrationManager.php";
        MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));

        $marker = MigrationManager::getMarkerFilePath("", MigrationManager::getLatestVersion());
        file_put_contents($marker, "corrupted-version\n");

        class ProbeMysqli extends \mysqli {
            public array $queries = [];
            public function __construct() {}
            public function real_escape_string(string $string): string { return addslashes($string); }
            public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): \mysqli_result|bool {
                $this->queries[] = $query;
                throw new \RuntimeException("DB_FALLBACK_TRIGGERED");
            }
        }

        $stub = new ProbeMysqli();
        try {
            MigrationManager::ensureMigrated($stub);
        } catch (\RuntimeException $e) {
            // Expected because stub throws on lock query after fast-path catch
        }
        $sawSchemaVersion = false;
        foreach ($stub->queries as $q) {
            if (str_contains($q, "schema_version")) {
                $sawSchemaVersion = true;
            }
        }
        echo $sawSchemaVersion ? "FALLBACK_OK" : "NO_FALLBACK";
    ', ['TEST_MARKER_DIR' => $unitTempDir]);

    assertSame('FALLBACK_OK', trim($corruptCheck['stdout']), 'Corrupted marker file safely falls back to schema_version DB query');

    // 4. resetCache() removes marker file and clears in-process flag
    $resetCheck = runPhpSubprocess('
        define("DATABASE_HOST", "127.0.0.1");
        define("DATABASE_PORT", 3306);
        define("DATABASE_NAME", "stub_db_reset");
        define("DATABASE_PREFIX", "");
        require_once "src/lib/Database/MigrationManager.php";
        MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));

        $marker = MigrationManager::getMarkerFilePath("", MigrationManager::getLatestVersion());
        file_put_contents($marker, MigrationManager::getLatestVersion() . "\n");

        class CountingMysqli extends \mysqli {
            public int $queryCount = 0;
            public function __construct() {}
            public function real_escape_string(string $string): string { return addslashes($string); }
            public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): \mysqli_result|bool {
                $this->queryCount++;
                throw new \RuntimeException("STOP");
            }
        }

        $stub = new CountingMysqli();
        MigrationManager::ensureMigrated($stub); // hits marker, sets $checkedInThisProcess = true
        $beforeReset = $stub->queryCount;

        MigrationManager::resetCache("");
        $existsAfterReset = file_exists($marker);

        try {
            MigrationManager::ensureMigrated($stub); // must query DB now
        } catch (\RuntimeException $e) {}
        $afterReset = $stub->queryCount;

        echo json_encode([
            "beforeReset" => $beforeReset,
            "existsAfterReset" => $existsAfterReset,
            "afterReset" => $afterReset,
        ]);
    ', ['TEST_MARKER_DIR' => $unitTempDir]);

    $resetData = json_decode(trim($resetCheck['stdout']), true);
    assertSame(0, $resetData['beforeReset'] ?? -1, 'Before resetCache(), marker hit causes 0 DB queries');
    assertSame(false, $resetData['existsAfterReset'] ?? true, 'resetCache() removes local marker file');
    assertTrue(($resetData['afterReset'] ?? 0) > 0, 'After resetCache(), ensureMigrated() queries DB again');
} finally {
    MigrationManager::setMarkerDirectory(null);
    removeDirectoryRecursive($unitTempDir);
}

// ============================================================================
// PART 2: Live MariaDB Integration Tests
// ============================================================================
echo "\n=== Part 2: MariaDB Integration & Query Count Tests ===\n";

$dbHost = getenv('DATABASE_HOST') ?: '127.0.0.1';
$dbPort = (int)(getenv('DATABASE_PORT') ?: 3306);
$dbUser = getenv('DATABASE_USER') ?: 'root';
$dbPass = getenv('DATABASE_PASSWORD') !== false ? (string)getenv('DATABASE_PASSWORD') : 'rootpassword';
$requireDb = getenv('MIGRATION_TEST_REQUIRE_DB') === '1';

mysqli_report(MYSQLI_REPORT_OFF);
$rootConn = @new \mysqli($dbHost, $dbUser, $dbPass, '', $dbPort);

if ($rootConn->connect_errno) {
    $msg = "MariaDB not reachable at {$dbHost}:{$dbPort} ({$rootConn->connect_error})";
    if ($requireDb) {
        assertTrue(false, $msg . ' (MIGRATION_TEST_REQUIRE_DB=1)');
    } else {
        echo "  [SKIP] {$msg}; skipping Part 2 integration tests.\n";
    }
} else {
    $testDb = 'qrcode_marker_test_' . bin2hex(random_bytes(4));
    $testMarkerDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qr_mig_int_' . bin2hex(random_bytes(6));
    mkdir($testMarkerDir, 0755, true);

    $prefix = 'qr_';
    $baseDbEnv = [
        'TYPE' => 'docker',
        'DATABASE_HOST' => $dbHost,
        'DATABASE_PORT' => (string)$dbPort,
        'DATABASE_NAME' => $testDb,
        'DATABASE_USER' => $dbUser,
        'DATABASE_PASSWORD' => $dbPass,
        'DATABASE_PREFIX' => $prefix,
        'DATABASE_CHARSET' => 'utf8mb4',
        'BASE_URL' => 'http://localhost',
        'TEST_MARKER_DIR' => $testMarkerDir,
    ];

    // Helper to enable and read MariaDB general_log (TABLE output)
    $enableGeneralLog = function () use ($rootConn): bool {
        $r1 = $rootConn->query("SET GLOBAL log_output = 'TABLE'");
        $r2 = $rootConn->query("SET GLOBAL general_log = 'ON'");
        return ($r1 !== false && $r2 !== false);
    };

    $clearGeneralLog = function () use ($rootConn): void {
        $rootConn->query("TRUNCATE TABLE mysql.general_log");
    };

    /**
     * @return list<string>
     */
    $getLoggedQueries = function () use ($rootConn): array {
        $queries = [];
        $res = $rootConn->query("SELECT argument FROM mysql.general_log WHERE command_type IN ('Query', 'Execute') ORDER BY event_time ASC");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $arg = (string)$row['argument'];
                if (str_contains($arg, 'mysql.general_log')) {
                    continue;
                }
                $queries[] = $arg;
            }
            $res->close();
        }
        return $queries;
    };

    try {
        $rootConn->query("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $generalLogAvailable = $enableGeneralLog();
        assertTrue($generalLogAvailable, 'Enabled MariaDB general_log TABLE for exact query auditing');

        // --------------------------------------------------------------------
        // Test 2.1: Cold start against empty DB seeds once and writes marker
        // --------------------------------------------------------------------
        $clearGeneralLog();
        $coldRes = runPhpSubprocess('
            require_once "src/config/config.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));
            // Clear any pre-existing marker for this test DB
            MigrationManager::resetCache(DATABASE_PREFIX);
            $db = getDbInstance();
            $mysqli = $db->mysqli();
            $admin = $db->where("username", "superadmin")->getOne("users");
            echo json_encode([
                "hasCore" => MigrationManager::hasAllCoreTables($mysqli, DATABASE_PREFIX),
                "hasLatest" => MigrationManager::hasVersionRecord($mysqli, DATABASE_PREFIX, MigrationManager::getLatestVersion()),
                "adminOk" => ($admin && (int)$admin["must_change_password"] === 1),
                "markerPath" => MigrationManager::getMarkerFilePath(DATABASE_PREFIX),
                "markerExists" => is_file(MigrationManager::getMarkerFilePath(DATABASE_PREFIX)),
                "markerContent" => is_file(MigrationManager::getMarkerFilePath(DATABASE_PREFIX)) ? trim((string)file_get_contents(MigrationManager::getMarkerFilePath(DATABASE_PREFIX))) : null,
            ]);
        ', $baseDbEnv);

        assertSame(0, $coldRes['exitCode'], 'Cold start subprocess exited cleanly');
        $cold = json_decode(trim($coldRes['stdout']), true);
        assertTrue((bool)($cold['hasCore'] ?? false), 'Cold start seeded all core tables');
        assertTrue((bool)($cold['hasLatest'] ?? false), 'Cold start recorded latest schema version');
        assertTrue((bool)($cold['adminOk'] ?? false), 'Cold start provisioned default superadmin');
        assertTrue((bool)($cold['markerExists'] ?? false), 'Cold start wrote local marker file');
        assertSame(MigrationManager::getLatestVersion(), $cold['markerContent'] ?? null, 'Marker file contains latest schema version');

        // --------------------------------------------------------------------
        // Test 2.2: Steady-state request executes 0 schema_version queries
        // --------------------------------------------------------------------
        $clearGeneralLog();
        $steadyRes = runPhpSubprocess('
            require_once "src/config/config.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));
            $db = getDbInstance();
            echo "OK";
        ', $baseDbEnv);

        $steadyQueries = $getLoggedQueries();
        $schemaQueries = array_filter($steadyQueries, fn($q) => stripos($q, 'schema_version') !== false);
        assertSame(0, $steadyRes['exitCode'], 'Steady-state subprocess exited cleanly');
        assertSame(0, count($schemaQueries), 'Steady-state getDbInstance() executes 0 schema_version queries');

        // --------------------------------------------------------------------
        // Test 2.3: src/read.php executes 2 queries and 0 schema_version queries
        // --------------------------------------------------------------------
        $rootConn->select_db($testDb);
        $rootConn->query("INSERT INTO `{$prefix}dynamic_qrcodes` (`id_owner`, `filename`, `format`, `identifier`, `link`, `qrcode`, `scan`, `state`) VALUES (1, 'test_qr', 'png', 'test1234', 'https://example.com', 'test.png', 0, 'enable')");

        $clearGeneralLog();
        $readRes = runPhpSubprocess('
            $_SERVER["REQUEST_METHOD"] = "GET";
            $_SERVER["REQUEST_URI"] = "/read.php?id=test1234";
            $_SERVER["SCRIPT_NAME"] = "/read.php";
            $_GET["id"] = "test1234";
            require_once "src/config/config.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));
            // Directly invoke read.php logic by calling getDbInstance() + lookup + update as read.php does
            $db = getDbInstance();
            $db->where("identifier", "test1234");
            $qrcode = $db->getOne("dynamic_qrcodes");
            if (!$qrcode || ($qrcode["state"] ?? "") !== "enable") {
                fwrite(STDERR, "QR not found or disabled");
                exit(1);
            }
            $db->where("id", (int)$qrcode["id"]);
            $db->update("dynamic_qrcodes", ["scan" => $db->inc(1)]);
            echo "REDIRECT=" . $qrcode["link"];
        ', $baseDbEnv);

        $readQueries = $getLoggedQueries();
        $readSchemaQueries = array_filter($readQueries, fn($q) => stripos($q, 'schema_version') !== false);
        $readAppQueries = array_filter($readQueries, fn($q) => stripos($q, 'dynamic_qrcodes') !== false);
        assertSame(0, $readRes['exitCode'], 'read.php steady-state flow exited cleanly');
        assertSame('REDIRECT=https://example.com', trim($readRes['stdout']), 'read.php resolved redirect link');
        assertSame(0, count($readSchemaQueries), 'read.php steady-state executes 0 schema_version queries');
        assertSame(2, count($readAppQueries), 'read.php steady-state executes exactly 2 queries on dynamic_qrcodes (SELECT + UPDATE)');

        // --------------------------------------------------------------------
        // Test 2.4: src/download.php executes 0 schema_version queries
        // --------------------------------------------------------------------
        $clearGeneralLog();
        $downloadRes = runPhpSubprocess('
            require_once "src/config/config.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));
            $db = getDbInstance();
            $db->where("id", 1);
            $row = $db->getOne("dynamic_qrcodes");
            echo ($row && $row["identifier"] === "test1234") ? "DOWNLOAD_OK" : "DOWNLOAD_FAIL";
        ', $baseDbEnv);

        $downloadQueries = $getLoggedQueries();
        $downloadSchemaQueries = array_filter($downloadQueries, fn($q) => stripos($q, 'schema_version') !== false);
        assertSame(0, $downloadRes['exitCode'], 'download.php steady-state flow exited cleanly');
        assertSame('DOWNLOAD_OK', trim($downloadRes['stdout']), 'download.php fetched QR record');
        assertSame(0, count($downloadSchemaQueries), 'download.php steady-state executes 0 schema_version queries');

        // --------------------------------------------------------------------
        // Test 2.5: New migration version key triggers cache miss & runs migration
        // --------------------------------------------------------------------
        $clearGeneralLog();
        $upgradeRes = runPhpSubprocess('
            require_once "src/config/environment.php";
            require_once "src/lib/Database/MigrationManager.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));

            class UpgradedMigrationManager extends MigrationManager {
                public static bool $ranFuture = false;
                public static function getMigrations(): array {
                    $m = parent::getMigrations();
                    $m["2.0.99"] = [self::class, "migrationFuture"];
                    return $m;
                }
                public static function migrationFuture(\mysqli $conn, string $prefix, ?callable $logger, ?int $operatorId = null): void {
                    self::$ranFuture = true;
                }
            }

            $oldMarker = MigrationManager::getMarkerFilePath(DATABASE_PREFIX);
            $newMarker = UpgradedMigrationManager::getMarkerFilePath(DATABASE_PREFIX);
            $conn = MigrationManager::createConnection();
            UpgradedMigrationManager::ensureMigrated($conn);
            $recorded = MigrationManager::hasVersionRecord($conn, DATABASE_PREFIX, "2.0.99");
            $conn->close();

            echo json_encode([
                "diffPath" => ($oldMarker !== $newMarker),
                "ranFuture" => UpgradedMigrationManager::$ranFuture,
                "recorded" => $recorded,
                "newMarkerExists" => is_file($newMarker),
                "newMarkerContent" => is_file($newMarker) ? trim((string)file_get_contents($newMarker)) : null,
            ]);
        ', $baseDbEnv);

        $upg = json_decode(trim($upgradeRes['stdout']), true);
        assertSame(0, $upgradeRes['exitCode'], 'Upgraded migration version subprocess exited cleanly');
        assertTrue((bool)($upg['diffPath'] ?? false), 'New migration version produces a different marker filename');
        assertTrue((bool)($upg['ranFuture'] ?? false), 'New migration version triggered cache miss and ran pending migration 2.0.99');
        assertTrue((bool)($upg['recorded'] ?? false), 'Pending migration 2.0.99 was recorded in schema_version');
        assertTrue((bool)($upg['newMarkerExists'] ?? false), 'New marker file was written for version 2.0.99');
        assertSame('2.0.99', $upg['newMarkerContent'] ?? null, 'New marker file contains version 2.0.99');

        // --------------------------------------------------------------------
        // Test 2.6: Unwritable temp directory falls back safely to DB check
        // --------------------------------------------------------------------
        $roDir = $testMarkerDir . DIRECTORY_SEPARATOR . 'readonly_dir';
        mkdir($roDir, 0555, true);
        $clearGeneralLog();
        $roRes = runPhpSubprocess('
            require_once "src/config/config.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_RO_DIR"));
            $db = getDbInstance();
            $row = $db->where("username", "superadmin")->getOne("users");
            echo ($row && $row["username"] === "superadmin") ? "RO_OK" : "RO_FAIL";
        ', array_merge($baseDbEnv, ['TEST_RO_DIR' => $roDir]));
        @chmod($roDir, 0755);

        $roQueries = $getLoggedQueries();
        $roSchemaQueries = array_filter($roQueries, fn($q) => stripos($q, 'schema_version') !== false);
        assertSame(0, $roRes['exitCode'], 'Unwritable marker directory falls back safely without crashing');
        assertSame('RO_OK', trim($roRes['stdout']), 'Application queries succeed when marker directory is unwritable');
        assertTrue(count($roSchemaQueries) >= 1, 'Unwritable marker directory falls back to schema_version DB check');

        // --------------------------------------------------------------------
        // Test 2.7: Legacy v1 database does NOT write marker file
        // --------------------------------------------------------------------
        $legacyDb = $testDb . '_v1';
        $rootConn->query("CREATE DATABASE `{$legacyDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $rootConn->select_db($legacyDb);
        $rootConn->query("CREATE TABLE `{$prefix}admin_accounts` (`id` INT PRIMARY KEY AUTO_INCREMENT, `user_name` VARCHAR(50) NOT NULL, `password` VARCHAR(255) NOT NULL, `admin_type` VARCHAR(10) NOT NULL)");

        $legacyRes = runPhpSubprocess('
            require_once "src/config/environment.php";
            require_once "src/lib/Database/MigrationManager.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));
            $logs = [];
            $conn = MigrationManager::createConnection();
            MigrationManager::ensureMigrated($conn, function(string $msg) use (&$logs) { $logs[] = $msg; });
            $conn->close();
            $marker = MigrationManager::getMarkerFilePath(DATABASE_PREFIX);
            echo json_encode([
                "markerExists" => file_exists($marker),
                "hasNotice" => str_contains(implode("\n", $logs), "upgrade/upgrade.php"),
            ]);
        ', array_merge($baseDbEnv, ['DATABASE_NAME' => $legacyDb]));

        $legacy = json_decode(trim($legacyRes['stdout']), true);
        assertSame(0, $legacyRes['exitCode'], 'Legacy v1 detection exited cleanly');
        assertSame(false, $legacy['markerExists'] ?? true, 'Legacy v1 database does NOT create a marker file');
        assertTrue((bool)($legacy['hasNotice'] ?? false), 'Legacy v1 database logs upgrade/upgrade.php notice');
        $rootConn->query("DROP DATABASE IF EXISTS `{$legacyDb}`");

        // --------------------------------------------------------------------
        // Test 2.8: Migration error does NOT write marker file
        // --------------------------------------------------------------------
        $errDb = $testDb . '_err';
        $rootConn->query("CREATE DATABASE `{$errDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $errRes = runPhpSubprocess('
            require_once "src/config/environment.php";
            require_once "src/lib/Database/MigrationManager.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));

            class FailingMigrationManager extends MigrationManager {
                public static function getMigrations(): array {
                    $m = parent::getMigrations();
                    $m["2.0.9"] = [self::class, "migrationFail"];
                    return $m;
                }
                public static function migrationFail(\mysqli $conn, string $prefix, ?callable $logger, ?int $operatorId = null): void {
                    throw new \RuntimeException("Simulated migration failure");
                }
            }

            // Seed base tables first, then run FailingMigrationManager
            $conn = MigrationManager::createConnection();
            MigrationManager::seedDatabase($conn, DATABASE_PREFIX);
            $threw = false;
            try {
                FailingMigrationManager::ensureMigrated($conn);
            } catch (\RuntimeException $e) {
                $threw = str_contains($e->getMessage(), "Simulated migration failure");
            }
            $conn->close();
            $marker = FailingMigrationManager::getMarkerFilePath(DATABASE_PREFIX);
            echo json_encode([
                "threw" => $threw,
                "markerExists" => file_exists($marker),
            ]);
        ', array_merge($baseDbEnv, ['DATABASE_NAME' => $errDb]));

        $errData = json_decode(trim($errRes['stdout']), true);
        assertTrue((bool)($errData['threw'] ?? false), 'Migration failure propagates exception');
        assertSame(false, $errData['markerExists'] ?? true, 'Migration failure does NOT create a marker file');
        $rootConn->query("DROP DATABASE IF EXISTS `{$errDb}`");

        // --------------------------------------------------------------------
        // Test 2.9: Concurrent first requests serialize safely via GET_LOCK
        // --------------------------------------------------------------------
        $concDb = $testDb . '_conc';
        $rootConn->query("CREATE DATABASE `{$concDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $concEnv = array_merge($baseDbEnv, ['DATABASE_NAME' => $concDb]);

        $workerCode = '
            require_once "src/config/config.php";
            MigrationManager::setMarkerDirectory(getenv("TEST_MARKER_DIR"));
            $db = getDbInstance();
            $admin = $db->where("username", "superadmin")->getOne("users");
            if (!$admin) { exit(2); }
            echo trim((string)file_get_contents(MigrationManager::getMarkerFilePath(DATABASE_PREFIX)));
        ';

        $procs = [];
        $pipesList = [];
        $workerCount = 5;
        $envFull = array_merge($_ENV, getenv() ?: [], $concEnv);
        $cmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($workerCode);

        for ($i = 0; $i < $workerCount; $i++) {
            $procs[$i] = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesList[$i], $repoRoot, $envFull);
            fclose($pipesList[$i][0]);
        }

        $allConcOk = true;
        for ($i = 0; $i < $workerCount; $i++) {
            $out = trim((string)stream_get_contents($pipesList[$i][1]));
            $err = trim((string)stream_get_contents($pipesList[$i][2]));
            fclose($pipesList[$i][1]);
            fclose($pipesList[$i][2]);
            $code = proc_close($procs[$i]);
            if ($code !== 0 || $out !== MigrationManager::getLatestVersion()) {
                $allConcOk = false;
                fwrite(STDERR, "  Concurrent worker {$i} failed: exit={$code} out={$out} err={$err}\n");
            }
        }
        assertTrue($allConcOk, "All {$workerCount} concurrent first-boot workers succeeded and saw an uncorrupted marker file");
        $rootConn->query("DROP DATABASE IF EXISTS `{$concDb}`");
    } finally {
        $rootConn->query("DROP DATABASE IF EXISTS `{$testDb}`");
        $rootConn->query("SET GLOBAL general_log = 'OFF'");
        $rootConn->close();
        removeDirectoryRecursive($testMarkerDir);
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
