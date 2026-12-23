<?php
/**
 * Integration tests for consolidated dashboard queries, SQL 7-day aggregation,
 * MigrationManager 2.0.2 idempotency, and covering index usage via EXPLAIN.
 */

require_once __DIR__ . '/../src/config/config.php';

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

function fetchDashboardNew(MysqliDb $db, bool $isSuper, int $ownerId, array $chartDates, string $rangeStart, string $rangeEnd): array {
    if (!$isSuper) {
        $db->where('id_owner', $ownerId);
    }
    $dynamicStats = $db->getOne('dynamic_qrcodes', 'COUNT(*) AS total_dynamic, SUM(scan) AS numScan');
    $numDynamic = (int)($dynamicStats['total_dynamic'] ?? 0);
    $numScan = ['numScan' => $dynamicStats['numScan'] ?? null];

    if (!$isSuper) {
        $db->where('id_owner', $ownerId);
    }
    $numStatic = (int)$db->getValue('static_qrcodes', 'count(*)');
    $total = $numDynamic + $numStatic;

    $dynamicTable = DATABASE_PREFIX . 'dynamic_qrcodes';
    $dynamicSql = "SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count`, COALESCE(SUM(`scan`), 0) AS `scan_sum` "
        . "FROM `{$dynamicTable}` "
        . "WHERE `created_at` >= ? AND `created_at` < ?";
    $dynamicParams = [$rangeStart, $rangeEnd];
    if (!$isSuper) {
        $dynamicSql .= " AND `id_owner` = ?";
        $dynamicParams[] = $ownerId;
    }
    $dynamicSql .= " GROUP BY DATE(`created_at`)";
    $dynamicRows = $db->rawQuery($dynamicSql, $dynamicParams);

    $dynamicByDay = array_fill_keys($chartDates, 0);
    $scanByDay = array_fill_keys($chartDates, 0);
    if (is_array($dynamicRows)) {
        foreach ($dynamicRows as $row) {
            $day = $row['day'] ?? '';
            if (isset($dynamicByDay[$day])) {
                $dynamicByDay[$day] = (int)$row['created_count'];
                $scanByDay[$day] = (int)$row['scan_sum'];
            }
        }
    }

    $staticTable = DATABASE_PREFIX . 'static_qrcodes';
    $staticSql = "SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count` "
        . "FROM `{$staticTable}` "
        . "WHERE `created_at` >= ? AND `created_at` < ?";
    $staticParams = [$rangeStart, $rangeEnd];
    if (!$isSuper) {
        $staticSql .= " AND `id_owner` = ?";
        $staticParams[] = $ownerId;
    }
    $staticSql .= " GROUP BY DATE(`created_at`)";
    $staticRows = $db->rawQuery($staticSql, $staticParams);

    $staticByDay = array_fill_keys($chartDates, 0);
    if (is_array($staticRows)) {
        foreach ($staticRows as $row) {
            $day = $row['day'] ?? '';
            if (isset($staticByDay[$day])) {
                $staticByDay[$day] = (int)$row['created_count'];
            }
        }
    }

    return [
        'num_dynamic' => $numDynamic,
        'num_static' => $numStatic,
        'total' => $total,
        'num_scan' => $numScan['numScan'] === null ? null : (int)$numScan['numScan'],
        'dynamic_by_day' => $dynamicByDay,
        'scan_by_day' => $scanByDay,
        'static_by_day' => $staticByDay,
        'dynamic_row_count' => is_array($dynamicRows) ? count($dynamicRows) : 0,
        'static_row_count' => is_array($staticRows) ? count($staticRows) : 0,
    ];
}

function fetchDashboardLegacy(MysqliDb $db, bool $isSuper, int $ownerId, array $chartDates): array {
    if (!$isSuper) {
        $db->where('id_owner', $ownerId);
    }
    $numDynamic = (int)$db->getValue('dynamic_qrcodes', 'count(*)');

    if (!$isSuper) {
        $db->where('id_owner', $ownerId);
    }
    $numStatic = (int)$db->getValue('static_qrcodes', 'count(*)');
    $total = $numDynamic + $numStatic;

    if (!$isSuper) {
        $db->where('id_owner', $ownerId);
    }
    $numScan = $db->getOne('dynamic_qrcodes', 'sum(scan) as numScan');

    $dynamicTable = DATABASE_PREFIX . 'dynamic_qrcodes';
    if (!$isSuper) {
        $dynRows = $db->query("SELECT `created_at`, `scan` FROM `{$dynamicTable}` WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND `id_owner` = " . (int)$ownerId . ";");
    } else {
        $dynRows = $db->query("SELECT `created_at`, `scan` FROM `{$dynamicTable}` WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL 7 DAY);");
    }

    $dynamicByDay = array_fill_keys($chartDates, 0);
    $scanByDay = array_fill_keys($chartDates, 0);
    foreach ($dynRows as $row) {
        $day = substr((string)$row['created_at'], 0, 10);
        if (isset($dynamicByDay[$day])) {
            $dynamicByDay[$day]++;
            $scanByDay[$day] += (int)$row['scan'];
        }
    }

    $staticTable = DATABASE_PREFIX . 'static_qrcodes';
    if (!$isSuper) {
        $statRows = $db->query("SELECT `created_at` FROM `{$staticTable}` WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL 7 DAY) AND `id_owner` = " . (int)$ownerId . ";");
    } else {
        $statRows = $db->query("SELECT `created_at` FROM `{$staticTable}` WHERE `created_at` >= DATE_SUB(CURDATE(), INTERVAL 7 DAY);");
    }

    $staticByDay = array_fill_keys($chartDates, 0);
    foreach ($statRows as $row) {
        $day = substr((string)$row['created_at'], 0, 10);
        if (isset($staticByDay[$day])) {
            $staticByDay[$day]++;
        }
    }

    return [
        'num_dynamic' => $numDynamic,
        'num_static' => $numStatic,
        'total' => $total,
        'num_scan' => ($numScan['numScan'] ?? null) === null ? null : (int)$numScan['numScan'],
        'dynamic_by_day' => $dynamicByDay,
        'scan_by_day' => $scanByDay,
        'static_by_day' => $staticByDay,
    ];
}

function getIndexNames(mysqli $mysqli, string $table): array {
    $names = [];
    $res = $mysqli->query("SHOW INDEX FROM `{$table}`");
    assertTrue($res !== false, "SHOW INDEX failed on {$table}: " . $mysqli->error);
    while ($row = $res->fetch_assoc()) {
        $names[$row['Key_name']] = true;
    }
    $res->close();
    return array_keys($names);
}

$db = getDbInstance();
$mysqli = $db->mysqli();
$prefix = (string)DATABASE_PREFIX;
$dynTable = $prefix . 'dynamic_qrcodes';
$statTable = $prefix . 'static_qrcodes';
$usersTable = $prefix . 'users';
$verTable = $prefix . 'schema_version';

// 1. Verify MigrationManager version and seeded indexes
assertTrue(array_key_exists('2.0.2', MigrationManager::getMigrations()), 'Migration 2.0.2 must be registered');
assertTrue(version_compare(MigrationManager::getLatestVersion(), '2.0.2', '>='), 'Latest migration version must be >= 2.0.2');
assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.2'), 'Schema version 2.0.2 must be recorded');
assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.3'), 'Schema version 2.0.3 must be recorded');
assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.4'), 'Schema version 2.0.4 must be recorded');

$dynIndexes = getIndexNames($mysqli, $dynTable);
assertTrue(in_array('id_owner', $dynIndexes, true), 'Existing id_owner index on dynamic_qrcodes must remain');
assertTrue(in_array('idx_created_at_scan', $dynIndexes, true), 'idx_created_at_scan missing on dynamic_qrcodes');
assertTrue(in_array('idx_owner_created_at_scan', $dynIndexes, true), 'idx_owner_created_at_scan missing on dynamic_qrcodes');

$statIndexes = getIndexNames($mysqli, $statTable);
assertTrue(in_array('id_owner', $statIndexes, true), 'Existing id_owner index on static_qrcodes must remain');
assertTrue(in_array('idx_created_at', $statIndexes, true), 'idx_created_at missing on static_qrcodes');
assertTrue(in_array('idx_owner_created_at', $statIndexes, true), 'idx_owner_created_at missing on static_qrcodes');

// 2. Verify v2.0.1 -> v2.0.2 upgrade and idempotency
$mysqli->query("ALTER TABLE `{$dynTable}` DROP INDEX `idx_created_at_scan`, DROP INDEX `idx_owner_created_at_scan`");
$mysqli->query("ALTER TABLE `{$statTable}` DROP INDEX `idx_created_at`, DROP INDEX `idx_owner_created_at`");
$mysqli->query("DELETE FROM `{$verTable}` WHERE `version` = '2.0.2'");

MigrationManager::runMigrations($mysqli, $prefix);
assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.2'), 'Upgrade to 2.0.2 must record schema version');
assertTrue(in_array('idx_created_at_scan', getIndexNames($mysqli, $dynTable), true), 'migration202 must add idx_created_at_scan');
assertTrue(in_array('idx_owner_created_at_scan', getIndexNames($mysqli, $dynTable), true), 'migration202 must add idx_owner_created_at_scan');
assertTrue(in_array('idx_created_at', getIndexNames($mysqli, $statTable), true), 'migration202 must add idx_created_at');
assertTrue(in_array('idx_owner_created_at', getIndexNames($mysqli, $statTable), true), 'migration202 must add idx_owner_created_at');

// Second direct invocation must be a no-op without errors
MigrationManager::migration202($mysqli, $prefix, null);

// Align session timezone with PHP so CURDATE() in legacy comparison matches PHP date()
$phpOffset = date('P');
$mysqli->query("SET time_zone = '{$phpOffset}'");

// Compute single-timestamp 7-day window
$now = time();
$baseYear = (int)date('Y', $now);
$baseMonth = (int)date('m', $now);
$baseDay = (int)date('d', $now);
$chartDates = [];
for ($offset = 6; $offset >= 0; $offset--) {
    $chartDates[] = date('Y-m-d', mktime(0, 0, 0, $baseMonth, $baseDay - $offset, $baseYear));
}
$sevenDaysAgo = date('Y-m-d', mktime(0, 0, 0, $baseMonth, $baseDay - 7, $baseYear));
$tomorrow = date('Y-m-d', mktime(0, 0, 0, $baseMonth, $baseDay + 1, $baseYear));
$rangeStart = $chartDates[0] . ' 00:00:00';
$rangeEnd = $tomorrow . ' 00:00:00';

// 3. Empty-table behavior for super and non-super users
$mysqli->query("DELETE FROM `{$dynTable}`");
$mysqli->query("DELETE FROM `{$statTable}`");

foreach ([[true, 1], [false, 2]] as [$isSuper, $uid]) {
    $emptyResult = fetchDashboardNew($db, $isSuper, $uid, $chartDates, $rangeStart, $rangeEnd);
    assertSameValue(0, $emptyResult['num_dynamic'], 'Empty dynamic count must be 0');
    assertSameValue(0, $emptyResult['num_static'], 'Empty static count must be 0');
    assertSameValue(0, $emptyResult['total'], 'Empty total must be 0');
    assertSameValue(null, $emptyResult['num_scan'], 'Empty SUM(scan) must preserve NULL');
    assertSameValue(array_fill_keys($chartDates, 0), $emptyResult['dynamic_by_day'], 'Empty dynamic daily map must be zero-filled');
    assertSameValue(array_fill_keys($chartDates, 0), $emptyResult['scan_by_day'], 'Empty scan daily map must be zero-filled');
    assertSameValue(array_fill_keys($chartDates, 0), $emptyResult['static_by_day'], 'Empty static daily map must be zero-filled');
}

// 4. Functional equivalence with boundary dates, NULL timestamps, and super vs non-super owners
$mysqli->query("INSERT INTO `{$usersTable}` (`id`, `username`, `password`, `type`) VALUES "
    . "(2, 'test_owner_a', 'hash_a', 'admin'), "
    . "(3, 'test_owner_b', 'hash_b', 'admin') "
    . "ON DUPLICATE KEY UPDATE `username` = VALUES(`username`)");

$dynFixtures = [
    // [id_owner, scan, created_at]
    [2, 50, $sevenDaysAgo . ' 23:59:59'],     // excluded from 7-day chart, included in KPI
    [2, 10, $chartDates[0] . ' 00:00:00'],    // exact lower boundary (included)
    [2, 7,  $chartDates[3] . ' 12:30:00'],
    [2, 3,  $chartDates[3] . ' 18:45:00'],
    [2, 12, $chartDates[6] . ' 23:59:59'],    // exact upper boundary (included)
    [2, 99, $tomorrow . ' 00:00:00'],         // excluded from 7-day chart, included in KPI
    [2, 4,  null],                            // NULL timestamp (excluded from chart, included in KPI)
    [3, 15, $chartDates[0] . ' 08:00:00'],
    [3, 25, $chartDates[6] . ' 00:00:00'],
    [null, 8, $chartDates[2] . ' 10:00:00'],  // unowned row (visible only to super)
];

$dynStmt = $mysqli->prepare("INSERT INTO `{$dynTable}` (`id_owner`, `filename`, `format`, `identifier`, `link`, `qrcode`, `scan`, `state`, `created_by`, `created_at`) VALUES (?, ?, 'png', ?, 'https://example.com', 'qr.png', ?, 'enable', 1, ?)");
foreach ($dynFixtures as $i => [$owner, $scan, $createdAt]) {
    $fname = 'dyn_' . $i;
    $ident = sprintf('testid_%08d', $i);
    $dynStmt->bind_param('issis', $owner, $fname, $ident, $scan, $createdAt);
    assertTrue($dynStmt->execute(), 'Failed inserting dynamic fixture: ' . $dynStmt->error);
}
$dynStmt->close();

$statFixtures = [
    // [id_owner, created_at]
    [2, $sevenDaysAgo . ' 23:59:59'],
    [2, $chartDates[0] . ' 00:00:00'],
    [2, $chartDates[1] . ' 09:15:00'],
    [2, $chartDates[6] . ' 23:59:59'],
    [2, $tomorrow . ' 00:00:00'],
    [2, null],
    [3, $chartDates[1] . ' 14:00:00'],
    [3, $chartDates[5] . ' 16:00:00'],
    [null, $chartDates[4] . ' 11:00:00'],
];

$statStmt = $mysqli->prepare("INSERT INTO `{$statTable}` (`id_owner`, `filename`, `format`, `type`, `content`, `qrcode`, `state`, `created_by`, `created_at`) VALUES (?, ?, 'png', 'text', 'hello', 'qr.png', 'enable', 1, ?)");
foreach ($statFixtures as $i => [$owner, $createdAt]) {
    $fname = 'stat_' . $i;
    $statStmt->bind_param('iss', $owner, $fname, $createdAt);
    assertTrue($statStmt->execute(), 'Failed inserting static fixture: ' . $statStmt->error);
}
$statStmt->close();

foreach ([['super', true, 1], ['owner_a', false, 2], ['owner_b', false, 3]] as [$label, $isSuper, $uid]) {
    $legacy = fetchDashboardLegacy($db, $isSuper, $uid, $chartDates);
    $new = fetchDashboardNew($db, $isSuper, $uid, $chartDates, $rangeStart, $rangeEnd);

    assertSameValue($legacy['num_dynamic'], $new['num_dynamic'], "{$label}: dynamic KPI mismatch");
    assertSameValue($legacy['num_static'], $new['num_static'], "{$label}: static KPI mismatch");
    assertSameValue($legacy['total'], $new['total'], "{$label}: total KPI mismatch");
    assertSameValue($legacy['num_scan'], $new['num_scan'], "{$label}: total scan KPI mismatch");
    assertSameValue($legacy['dynamic_by_day'], $new['dynamic_by_day'], "{$label}: dynamic 7-day buckets mismatch");
    assertSameValue($legacy['scan_by_day'], $new['scan_by_day'], "{$label}: scan 7-day buckets mismatch");
    assertSameValue($legacy['static_by_day'], $new['static_by_day'], "{$label}: static 7-day buckets mismatch");
    assertTrue($new['dynamic_row_count'] <= 7, "{$label}: dynamic query must return at most 7 rows");
    assertTrue($new['static_row_count'] <= 7, "{$label}: static query must return at most 7 rows");
}

// Explicitly verify boundary counts for owner_a (id_owner = 2)
$ownerA = fetchDashboardNew($db, false, 2, $chartDates, $rangeStart, $rangeEnd);
assertSameValue(7, $ownerA['num_dynamic'], 'owner_a total dynamic KPI should include out-of-window and NULL rows');
assertSameValue(185, $ownerA['num_scan'], 'owner_a total scan KPI should include all owned rows');
assertSameValue(6, $ownerA['num_static'], 'owner_a total static KPI should include out-of-window and NULL rows');
assertSameValue(1, $ownerA['dynamic_by_day'][$chartDates[0]], 'owner_a d-6 00:00:00 must be included');
assertSameValue(2, $ownerA['dynamic_by_day'][$chartDates[3]], 'owner_a d-3 must aggregate 2 rows');
assertSameValue(10, $ownerA['scan_by_day'][$chartDates[3]], 'owner_a d-3 scan sum must be 10');
assertSameValue(1, $ownerA['dynamic_by_day'][$chartDates[6]], 'owner_a today 23:59:59 must be included');
assertSameValue(4, array_sum($ownerA['dynamic_by_day']), 'owner_a 7-day dynamic sum must exclude d-7, tomorrow, and NULL');
assertSameValue(3, array_sum($ownerA['static_by_day']), 'owner_a 7-day static sum must exclude d-7, tomorrow, and NULL');

// 5. Seed enough rows across 60 days so optimizer chooses covering indexes, then verify EXPLAIN
$mysqli->begin_transaction();
$bulkDyn = $mysqli->prepare("INSERT INTO `{$dynTable}` (`id_owner`, `filename`, `format`, `identifier`, `link`, `qrcode`, `scan`, `state`, `created_by`, `created_at`) VALUES (?, 'bulk', 'png', ?, 'https://example.com', 'bulk.png', ?, 'enable', 1, ?)");
$bulkStat = $mysqli->prepare("INSERT INTO `{$statTable}` (`id_owner`, `filename`, `format`, `type`, `content`, `qrcode`, `state`, `created_by`, `created_at`) VALUES (?, 'bulk', 'png', 'text', 'bulk', 'bulk.png', 'enable', 1, ?)");
for ($i = 0; $i < 600; $i++) {
    $owner = ($i % 3 === 0) ? 1 : (($i % 3 === 1) ? 2 : 3);
    $dayOffset = $i % 60;
    $ts = date('Y-m-d H:i:s', $now - ($dayOffset * 86400) - ($i % 3600));
    $ident = sprintf('bulk_%010d', $i);
    $scan = $i % 20;
    $bulkDyn->bind_param('isis', $owner, $ident, $scan, $ts);
    $bulkDyn->execute();
    $bulkStat->bind_param('is', $owner, $ts);
    $bulkStat->execute();
}
$bulkDyn->close();
$bulkStat->close();
$mysqli->commit();

$mysqli->query("ANALYZE TABLE `{$dynTable}`, `{$statTable}`");

$explainChecks = [
    [
        'name' => 'super dynamic 7-day aggregation',
        'sql' => "EXPLAIN SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count`, COALESCE(SUM(`scan`), 0) AS `scan_sum` FROM `{$dynTable}` WHERE `created_at` >= '{$rangeStart}' AND `created_at` < '{$rangeEnd}' GROUP BY DATE(`created_at`)",
        'expected_key' => 'idx_created_at_scan',
    ],
    [
        'name' => 'non-super dynamic 7-day aggregation',
        'sql' => "EXPLAIN SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count`, COALESCE(SUM(`scan`), 0) AS `scan_sum` FROM `{$dynTable}` WHERE `created_at` >= '{$rangeStart}' AND `created_at` < '{$rangeEnd}' AND `id_owner` = 2 GROUP BY DATE(`created_at`)",
        'expected_key' => 'idx_owner_created_at_scan',
    ],
    [
        'name' => 'super static 7-day aggregation',
        'sql' => "EXPLAIN SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count` FROM `{$statTable}` WHERE `created_at` >= '{$rangeStart}' AND `created_at` < '{$rangeEnd}' GROUP BY DATE(`created_at`)",
        'expected_key' => 'idx_created_at',
    ],
    [
        'name' => 'non-super static 7-day aggregation',
        'sql' => "EXPLAIN SELECT DATE(`created_at`) AS `day`, COUNT(*) AS `created_count` FROM `{$statTable}` WHERE `created_at` >= '{$rangeStart}' AND `created_at` < '{$rangeEnd}' AND `id_owner` = 2 GROUP BY DATE(`created_at`)",
        'expected_key' => 'idx_owner_created_at',
    ],
];

foreach ($explainChecks as $check) {
    $res = $mysqli->query($check['sql']);
    assertTrue($res !== false, "EXPLAIN failed for {$check['name']}: " . $mysqli->error);
    $plan = $res->fetch_assoc();
    $res->close();

    assertSameValue($check['expected_key'], $plan['key'] ?? null, "EXPLAIN {$check['name']} must use {$check['expected_key']} (got " . ($plan['key'] ?? 'NULL') . ")");
    assertTrue(stripos((string)($plan['Extra'] ?? ''), 'Using index') !== false, "EXPLAIN {$check['name']} should be a covering index scan (Extra: " . ($plan['Extra'] ?? '') . ")");
}

// Cleanup test data
$mysqli->query("DELETE FROM `{$dynTable}`");
$mysqli->query("DELETE FROM `{$statTable}`");
$mysqli->query("DELETE FROM `{$usersTable}` WHERE `id` IN (2, 3)");

echo "OK: Dashboard queries, migration 2.0.2 idempotency, boundary equivalence, and EXPLAIN covering indexes verified.\n";
