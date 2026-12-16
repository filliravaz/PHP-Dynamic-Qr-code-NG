<?php
/**
 * Integration tests for Migration 2.0.3 auth & login_attempts secondary indexes:
 * - Version registry & marker path invalidation (2.0.2 -> 2.0.3)
 * - Fresh seeding via MigrationManager::seedDatabase (with DATABASE_PREFIX) and database/init.sql
 * - checkLoginRateLimit() fallback CREATE TABLE DDL
 * - 2.0.2 -> 2.0.3 upgrade via ensureMigrated() and runMigrations() (including duplicate non-null series_id)
 * - migration203() idempotency
 * - EXPLAIN plan verification for login.php, logout.php, Users.php FOR UPDATE, and helpers.php cleanup
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/config/config.php';
require_once __DIR__ . '/../src/helpers/helpers.php';

function assertTrue(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assertSameValue($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true) . "\nActual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

/**
 * @return array<string, array{non_unique: int, columns: list<string>}>
 */
function getIndexDetails(mysqli $mysqli, string $table): array {
    $details = [];
    $res = $mysqli->query("SHOW INDEX FROM `{$table}`");
    assertTrue($res !== false, "SHOW INDEX failed on {$table}: " . $mysqli->error);
    while ($row = $res->fetch_assoc()) {
        $key = (string)$row['Key_name'];
        if (!isset($details[$key])) {
            $details[$key] = [
                'non_unique' => (int)$row['Non_unique'],
                'columns' => [],
            ];
        }
        $details[$key]['columns'][] = (string)$row['Column_name'];
    }
    $res->close();
    return $details;
}

function dropPrefixedCoreTables(mysqli $mysqli, string $prefix): void {
    $mysqli->query("SET FOREIGN_KEY_CHECKS = 0");
    foreach (['dynamic_qrcodes', 'static_qrcodes', 'login_attempts', 'schema_version', 'users'] as $base) {
        $mysqli->query("DROP TABLE IF EXISTS `{$prefix}{$base}`");
    }
    $mysqli->query("SET FOREIGN_KEY_CHECKS = 1");
}

$db = getDbInstance();
$mysqli = $db->mysqli();
$prefix = (string)DATABASE_PREFIX;
$usersTable = $prefix . 'users';
$laTable = $prefix . 'login_attempts';
$verTable = $prefix . 'schema_version';

$tempMarkerDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qr_mig203_test_' . bin2hex(random_bytes(6));
mkdir($tempMarkerDir, 0755, true);

$seedPrefix = 'm203_seed_';
$initPrefix = 'm203_init_';

try {
    // ------------------------------------------------------------------------
    // 1. Version registry and marker path invalidation
    // ------------------------------------------------------------------------
    assertTrue(array_key_exists('2.0.3', MigrationManager::getMigrations()), 'Migration 2.0.3 must be registered');
    assertTrue(version_compare(MigrationManager::getLatestVersion(), '2.0.3', '>='), 'Latest migration version must be >= 2.0.3');

    MigrationManager::setMarkerDirectory($tempMarkerDir);
    $marker202 = MigrationManager::getMarkerFilePath($prefix, '2.0.2');
    $markerLatest = MigrationManager::getMarkerFilePath($prefix);
    assertTrue($marker202 !== $markerLatest, 'Marker file path must differ between 2.0.2 and latest version');

    // ------------------------------------------------------------------------
    // 2. Fresh seeding via MigrationManager::seedDatabase (with prefix)
    // ------------------------------------------------------------------------
    dropPrefixedCoreTables($mysqli, $seedPrefix);
    MigrationManager::seedDatabase($mysqli, $seedPrefix);

    assertTrue(MigrationManager::hasVersionRecord($mysqli, $seedPrefix, '2.0.3'), 'seedDatabase must record version 2.0.3');

    $seedUserIdx = getIndexDetails($mysqli, $seedPrefix . 'users');
    assertTrue(isset($seedUserIdx['PRIMARY']), 'seedDatabase users must keep PRIMARY key');
    assertTrue(isset($seedUserIdx['username']) && $seedUserIdx['username']['non_unique'] === 0, 'seedDatabase users must keep UNIQUE KEY username');
    assertTrue(isset($seedUserIdx['idx_series_id']) && $seedUserIdx['idx_series_id']['non_unique'] === 1, 'seedDatabase users must create non-unique KEY idx_series_id');
    assertSameValue(['series_id'], $seedUserIdx['idx_series_id']['columns'], 'idx_series_id must index series_id');
    assertTrue(isset($seedUserIdx['idx_type']) && $seedUserIdx['idx_type']['non_unique'] === 1, 'seedDatabase users must create non-unique KEY idx_type');
    assertSameValue(['type'], $seedUserIdx['idx_type']['columns'], 'idx_type must index type');

    $seedLaIdx = getIndexDetails($mysqli, $seedPrefix . 'login_attempts');
    assertTrue(isset($seedLaIdx['PRIMARY']), 'seedDatabase login_attempts must keep PRIMARY key');
    assertTrue(isset($seedLaIdx['idx_ip_time']), 'seedDatabase login_attempts must keep idx_ip_time');
    assertTrue(isset($seedLaIdx['idx_user_time']), 'seedDatabase login_attempts must keep idx_user_time');
    assertTrue(isset($seedLaIdx['idx_user_ip_time']), 'seedDatabase login_attempts must keep idx_user_ip_time');
    assertTrue(isset($seedLaIdx['idx_attempted_at']) && $seedLaIdx['idx_attempted_at']['non_unique'] === 1, 'seedDatabase login_attempts must create KEY idx_attempted_at');
    assertSameValue(['attempted_at'], $seedLaIdx['idx_attempted_at']['columns'], 'idx_attempted_at must index attempted_at');

    // ------------------------------------------------------------------------
    // 3. Fresh seeding via database/init.sql
    // ------------------------------------------------------------------------
    dropPrefixedCoreTables($mysqli, $initPrefix);
    $initSql = file_get_contents(__DIR__ . '/../database/init.sql');
    assertTrue($initSql !== false, 'Failed reading database/init.sql');

    // Execute init.sql against isolated prefixed table names so it works without CREATE DATABASE privileges
    $prefixedInitSql = str_replace(
        ['`users`', '`dynamic_qrcodes`', '`static_qrcodes`', '`login_attempts`', '`schema_version`', '`fk_dynamic_owner`', '`fk_static_owner`'],
        [
            "`{$initPrefix}users`",
            "`{$initPrefix}dynamic_qrcodes`",
            "`{$initPrefix}static_qrcodes`",
            "`{$initPrefix}login_attempts`",
            "`{$initPrefix}schema_version`",
            "`fk_{$initPrefix}dynamic_owner`",
            "`fk_{$initPrefix}static_owner`",
        ],
        $initSql
    );
    assertTrue($mysqli->multi_query($prefixedInitSql), 'Executing database/init.sql failed: ' . $mysqli->error);
    while ($mysqli->more_results()) {
        assertTrue($mysqli->next_result(), 'Executing statement in database/init.sql failed: ' . $mysqli->error);
        if ($r = $mysqli->store_result()) {
            $r->free();
        }
    }

    assertTrue(MigrationManager::hasVersionRecord($mysqli, $initPrefix, '2.0.3'), 'database/init.sql must record schema version 2.0.3');
    $initUserIdx = getIndexDetails($mysqli, $initPrefix . 'users');
    assertTrue(isset($initUserIdx['idx_series_id']) && $initUserIdx['idx_series_id']['non_unique'] === 1, 'database/init.sql must create non-unique idx_series_id on users');
    assertTrue(isset($initUserIdx['idx_type']) && $initUserIdx['idx_type']['non_unique'] === 1, 'database/init.sql must create non-unique idx_type on users');
    $initLaIdx = getIndexDetails($mysqli, $initPrefix . 'login_attempts');
    assertTrue(isset($initLaIdx['idx_attempted_at']) && $initLaIdx['idx_attempted_at']['non_unique'] === 1, 'database/init.sql must create idx_attempted_at on login_attempts');

    // ------------------------------------------------------------------------
    // 4. checkLoginRateLimit() fallback $createTableAndRetry DDL
    // ------------------------------------------------------------------------
    assertTrue($mysqli->query("DROP TABLE IF EXISTS `{$laTable}`") !== false, 'Failed dropping login_attempts to test fallback DDL');
    $allowed = checkLoginRateLimit('fallback_test_user', '127.0.0.1');
    assertTrue($allowed === true, 'checkLoginRateLimit() must recreate missing login_attempts and allow first login');

    $fallbackLaIdx = getIndexDetails($mysqli, $laTable);
    assertTrue(isset($fallbackLaIdx['idx_ip_time']), 'Fallback login_attempts must keep idx_ip_time');
    assertTrue(isset($fallbackLaIdx['idx_user_time']), 'Fallback login_attempts must keep idx_user_time');
    assertTrue(isset($fallbackLaIdx['idx_user_ip_time']), 'Fallback login_attempts must keep idx_user_ip_time');
    assertTrue(isset($fallbackLaIdx['idx_attempted_at']) && $fallbackLaIdx['idx_attempted_at']['non_unique'] === 1, 'Fallback login_attempts must create idx_attempted_at');

    // ------------------------------------------------------------------------
    // 5. Upgrade from 2.0.2 via ensureMigrated() and runMigrations(), plus idempotency
    // ------------------------------------------------------------------------
    // Simulate a 2.0.2 database: drop the 3 new indexes and remove >= 2.0.3 from schema_version
    assertTrue($mysqli->query("ALTER TABLE `{$usersTable}` DROP INDEX `idx_series_id`, DROP INDEX `idx_type`") !== false, 'Failed dropping users auth indexes to simulate 2.0.2');
    assertTrue($mysqli->query("ALTER TABLE `{$laTable}` DROP INDEX `idx_attempted_at`") !== false, 'Failed dropping login_attempts idx_attempted_at to simulate 2.0.2');
    assertTrue($mysqli->query("DELETE FROM `{$verTable}` WHERE `version` >= '2.0.3'") !== false, 'Failed removing >= 2.0.3 version records to simulate 2.0.2');

    // Insert duplicate non-null series_id values to prove non-unique KEY succeeds on legacy data
    assertTrue(
        $mysqli->query("INSERT INTO `{$usersTable}` (`username`, `password`, `series_id`, `type`) VALUES "
            . "('dup_series_a', 'hash_a', 'dup_series_token_001', 'admin'), "
            . "('dup_series_b', 'hash_b', 'dup_series_token_001', 'admin')") !== false,
        'Failed inserting duplicate series_id test rows: ' . $mysqli->error
    );

    // Write a stale 2.0.2 marker file and reset in-process cache
    file_put_contents($marker202, "2.0.2\n");
    MigrationManager::resetCache($prefix);
    assertTrue(!is_file($markerLatest), 'Latest marker file must not exist prior to upgrade');

    MigrationManager::ensureMigrated($mysqli);

    assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.3'), 'ensureMigrated() must record version 2.0.3');
    assertTrue(is_file($markerLatest), 'ensureMigrated() must write latest marker file');
    assertSameValue(MigrationManager::getLatestVersion(), trim((string)file_get_contents($markerLatest)), 'Latest marker file must contain latest version');

    $upgradedUserIdx = getIndexDetails($mysqli, $usersTable);
    assertTrue(isset($upgradedUserIdx['idx_series_id']) && $upgradedUserIdx['idx_series_id']['non_unique'] === 1, 'ensureMigrated() must add non-unique idx_series_id');
    assertTrue(isset($upgradedUserIdx['idx_type']) && $upgradedUserIdx['idx_type']['non_unique'] === 1, 'ensureMigrated() must add non-unique idx_type');
    $upgradedLaIdx = getIndexDetails($mysqli, $laTable);
    assertTrue(isset($upgradedLaIdx['idx_attempted_at']) && $upgradedLaIdx['idx_attempted_at']['non_unique'] === 1, 'ensureMigrated() must add idx_attempted_at');

    // Also verify runMigrations() path from 2.0.2 -> 2.0.3
    assertTrue($mysqli->query("ALTER TABLE `{$usersTable}` DROP INDEX `idx_series_id`, DROP INDEX `idx_type`") !== false, 'Failed dropping users indexes for runMigrations test');
    assertTrue($mysqli->query("ALTER TABLE `{$laTable}` DROP INDEX `idx_attempted_at`") !== false, 'Failed dropping login_attempts index for runMigrations test');
    assertTrue($mysqli->query("DELETE FROM `{$verTable}` WHERE `version` = '2.0.3'") !== false, 'Failed deleting 2.0.3 version for runMigrations test');

    MigrationManager::runMigrations($mysqli, $prefix);
    assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.3'), 'runMigrations() must record version 2.0.3');
    assertTrue(isset(getIndexDetails($mysqli, $usersTable)['idx_series_id']), 'runMigrations() must restore idx_series_id');
    assertTrue(isset(getIndexDetails($mysqli, $usersTable)['idx_type']), 'runMigrations() must restore idx_type');
    assertTrue(isset(getIndexDetails($mysqli, $laTable)['idx_attempted_at']), 'runMigrations() must restore idx_attempted_at');

    // Repeated direct invocation must be a no-op with zero errors and no duplicate indexes
    MigrationManager::migration203($mysqli, $prefix, null);
    MigrationManager::migration203($mysqli, $prefix, null);

    // ------------------------------------------------------------------------
    // 6. Seed representative rows, ANALYZE TABLE, and verify EXPLAIN plans
    // ------------------------------------------------------------------------
    $mysqli->query("DELETE FROM `{$usersTable}` WHERE `username` LIKE 'm203_user_%' OR `username` IN ('dup_series_a', 'dup_series_b')");
    $mysqli->query("DELETE FROM `{$laTable}`");

    $mysqli->begin_transaction();
    $uStmt = $mysqli->prepare("INSERT INTO `{$usersTable}` (`username`, `password`, `series_id`, `remember_token`, `expires`, `type`) VALUES (?, 'hash', ?, 'token_hash', DATE_ADD(NOW(), INTERVAL 30 DAY), ?)");
    assertTrue($uStmt !== false, 'Failed preparing user seed statement: ' . $mysqli->error);
    for ($i = 1; $i <= 500; $i++) {
        $uname = sprintf('m203_user_%04d', $i);
        $sid = ($i % 5 === 0) ? null : sprintf('series_%012d', $i);
        $type = ($i <= 3) ? 'super' : 'admin';
        $uStmt->bind_param('sss', $uname, $sid, $type);
        assertTrue($uStmt->execute(), 'Failed inserting seeded user: ' . $uStmt->error);
    }
    $uStmt->close();

    $laStmt = $mysqli->prepare("INSERT INTO `{$laTable}` (`ip_address`, `username`, `attempted_at`) VALUES (?, ?, ?)");
    assertTrue($laStmt !== false, 'Failed preparing login_attempts seed statement: ' . $mysqli->error);
    $now = time();
    for ($i = 1; $i <= 2000; $i++) {
        $ip = '10.0.' . (($i >> 8) & 255) . '.' . ($i & 255);
        $uname = 'user_' . ($i % 100);
        // 5% older than 24h (expired), 95% recent within last 12h
        $ageSeconds = ($i <= 100) ? (90000 + $i * 60) : ($i % 43200);
        $attemptedAt = date('Y-m-d H:i:s', $now - $ageSeconds);
        $laStmt->bind_param('sss', $ip, $uname, $attemptedAt);
        assertTrue($laStmt->execute(), 'Failed inserting seeded login_attempt: ' . $laStmt->error);
    }
    $laStmt->close();
    $mysqli->commit();

    $mysqli->query("ANALYZE TABLE `{$usersTable}`, `{$laTable}`");

    $cutoff = date('Y-m-d H:i:s', $now - 86400);
    $explainChecks = [
        [
            'name' => 'login.php remember-me lookup',
            'sql' => "EXPLAIN SELECT * FROM `{$usersTable}` WHERE `series_id` = 'series_000000000251' LIMIT 1",
            'expected_key' => 'idx_series_id',
        ],
        [
            'name' => 'logout.php cookie-only revoke',
            'sql' => "EXPLAIN UPDATE `{$usersTable}` SET `series_id` = NULL, `remember_token` = NULL, `expires` = NULL WHERE `series_id` = 'series_000000000251'",
            'expected_key' => 'idx_series_id',
        ],
        [
            'name' => 'Users.php superadmin FOR UPDATE check',
            'sql' => "EXPLAIN SELECT count(*) FROM `{$usersTable}` WHERE `type` = 'super' FOR UPDATE",
            'expected_key' => 'idx_type',
        ],
        [
            'name' => 'helpers.php login_attempts cleanup delete',
            'sql' => "EXPLAIN DELETE FROM `{$laTable}` WHERE `attempted_at` < '{$cutoff}'",
            'expected_key' => 'idx_attempted_at',
        ],
    ];

    foreach ($explainChecks as $check) {
        $res = $mysqli->query($check['sql']);
        assertTrue($res !== false, "EXPLAIN failed for {$check['name']}: " . $mysqli->error);
        $plan = $res->fetch_assoc();
        $res->close();
        assertSameValue(
            $check['expected_key'],
            $plan['key'] ?? null,
            "EXPLAIN {$check['name']} must use {$check['expected_key']} (got " . ($plan['key'] ?? 'NULL') . ", type=" . ($plan['type'] ?? 'NULL') . ")"
        );
    }

    echo "OK: Migration 2.0.3 auth indexes, seeding, fallback DDL, upgrade, idempotency, and EXPLAIN plans verified.\n";
} finally {
    MigrationManager::setMarkerDirectory(null);
    dropPrefixedCoreTables($mysqli, $seedPrefix);
    dropPrefixedCoreTables($mysqli, $initPrefix);
    $mysqli->query("DELETE FROM `{$usersTable}` WHERE `username` LIKE 'm203_user_%' OR `username` IN ('dup_series_a', 'dup_series_b')");
    $mysqli->query("DELETE FROM `{$laTable}`");
    if (is_dir($tempMarkerDir)) {
        foreach (scandir($tempMarkerDir) ?: [] as $f) {
            if ($f !== '.' && $f !== '..') {
                @unlink($tempMarkerDir . DIRECTORY_SEPARATOR . $f);
            }
        }
        @rmdir($tempMarkerDir);
    }
}
