<?php
/**
 * Integration tests for split-count MysqliDb::paginate(), deferred-join listing queries,
 * deterministic PK tie-breaker ordering, MigrationManager 2.0.3 idempotency,
 * EXPLAIN index plans, and DATABASE_PREFIX safety.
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

/**
 * Legacy SQL_CALC_FOUND_ROWS pagination for functional parity comparison.
 * Includes the deterministic PK tie-breaker so tied-value ordering is directly comparable.
 */
function runLegacyPaginate(
    MysqliDb $db,
    string $table,
    string $prefix,
    array $select,
    array $allowedColumns,
    array $searchFields,
    bool $isSuper,
    int $ownerId,
    int $page,
    int $pageLimit,
    string $orderBy,
    string $orderDir,
    string $searchStr,
    bool $joinUsers
): array {
    $orderTable = $prefix . $table;
    if (!in_array($orderBy, $allowedColumns, true)) {
        $orderBy = 'id';
    }
    $orderDir = (strtoupper($orderDir) === 'ASC') ? 'ASC' : 'DESC';

    if ($searchStr !== '' && !empty($searchFields)) {
        $clauses = [];
        $params = [];
        foreach ($searchFields as $col) {
            if (in_array($col, $allowedColumns, true)) {
                $clauses[] = "`{$orderTable}`.`{$col}` LIKE ?";
                $params[] = '%' . $searchStr . '%';
            }
        }
        if (!empty($clauses)) {
            $db->where('(' . implode(' OR ', $clauses) . ')', $params);
        }
    }

    if (!$isSuper && $table !== 'users') {
        $db->where($orderTable . '.id_owner', $ownerId);
    }

    if ($joinUsers) {
        $db->join('users u', 'u.id = ' . $orderTable . '.id_owner', 'LEFT');
    }

    $db->orderBy($orderTable . '.' . $orderBy, $orderDir);
    if ($orderBy !== 'id') {
        $db->orderBy($orderTable . '.id', $orderDir);
    }

    $offset = $pageLimit * ($page - 1);
    $rows = $db->arraybuilder()->withTotalCount()->get($table, [$offset, $pageLimit], $select);
    $totalCount = (int)$db->totalCount;
    $totalPages = (int)ceil($totalCount / $pageLimit);

    return [
        'rows' => $rows,
        'total_count' => $totalCount,
        'total_pages' => $totalPages,
    ];
}

/**
 * Deferred-join listing pagination mirroring src/dynamic_qrcodes.php,
 * src/static_qrcodes.php, and src/users.php.
 */
function runDeferredPaginate(
    MysqliDb $db,
    string $table,
    string $prefix,
    array $select,
    array $allowedColumns,
    array $searchFields,
    bool $isSuper,
    int $ownerId,
    int $page,
    int $pageLimit,
    string $orderBy,
    string $orderDir,
    string $searchStr,
    bool $joinUsers
): array {
    $orderTable = $prefix . $table;
    if (!in_array($orderBy, $allowedColumns, true)) {
        $orderBy = 'id';
    }
    $orderDir = (strtoupper($orderDir) === 'ASC') ? 'ASC' : 'DESC';

    if ($searchStr !== '' && !empty($searchFields)) {
        $clauses = [];
        $params = [];
        foreach ($searchFields as $col) {
            if (in_array($col, $allowedColumns, true)) {
                $clauses[] = "`{$orderTable}`.`{$col}` LIKE ?";
                $params[] = '%' . $searchStr . '%';
            }
        }
        if (!empty($clauses)) {
            $db->where('(' . implode(' OR ', $clauses) . ')', $params);
        }
    }

    if (!$isSuper && $table !== 'users') {
        $db->where($orderTable . '.id_owner', $ownerId);
    }

    $db->orderBy($orderTable . '.' . $orderBy, $orderDir);
    if ($orderBy !== 'id') {
        $db->orderBy($orderTable . '.id', $orderDir);
    }

    $db->pageLimit = $pageLimit;
    $idRows = $db->arraybuilder()->paginate($table, $page, [$orderTable . '.id']);
    $totalCount = (int)$db->totalCount;
    $totalPages = (int)$db->totalPages;

    $ids = [];
    if (is_array($idRows)) {
        foreach ($idRows as $idRow) {
            if (isset($idRow['id'])) {
                $ids[] = (int)$idRow['id'];
            }
        }
    }

    if (empty($ids)) {
        $rows = [];
    } else {
        $db->where($orderTable . '.id', $ids, 'IN');
        if ($joinUsers) {
            $db->join('users u', 'u.id = ' . $orderTable . '.id_owner', 'LEFT');
        }
        $fetchedRows = $db->arraybuilder()->get($table, null, $select);
        $rowsById = [];
        if (is_array($fetchedRows)) {
            foreach ($fetchedRows as $fetchedRow) {
                $rowsById[(int)$fetchedRow['id']] = $fetchedRow;
            }
        }
        $rows = [];
        foreach ($ids as $id) {
            if (isset($rowsById[$id])) {
                $rows[] = $rowsById[$id];
            }
        }
    }

    return [
        'rows' => $rows,
        'total_count' => $totalCount,
        'total_pages' => $totalPages,
    ];
}

$db = getDbInstance();
$mysqli = $db->mysqli();
$prefix = (string)DATABASE_PREFIX;
$dynTable = $prefix . 'dynamic_qrcodes';
$statTable = $prefix . 'static_qrcodes';
$usersTable = $prefix . 'users';
$verTable = $prefix . 'schema_version';

// ============================================================================
// 1. Verify MigrationManager 2.0.4 registration, seeded indexes, and idempotency
// ============================================================================
assertTrue(array_key_exists('2.0.4', MigrationManager::getMigrations()), 'Migration 2.0.4 must be registered');
assertTrue(version_compare(MigrationManager::getLatestVersion(), '2.0.4', '>='), 'Latest migration version must be >= 2.0.4');
assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.4'), 'Schema version 2.0.4 must be recorded');

$expectedDynIndexes = ['idx_filename', 'idx_updated_at', 'idx_owner_filename', 'idx_owner_updated_at'];
$expectedStatIndexes = ['idx_filename', 'idx_type', 'idx_updated_at', 'idx_owner_filename', 'idx_owner_type', 'idx_owner_updated_at'];
$expectedUsersIndexes = ['idx_type'];

foreach ($expectedDynIndexes as $idx) {
    assertTrue(in_array($idx, getIndexNames($mysqli, $dynTable), true), "Missing {$idx} on {$dynTable}");
}
foreach ($expectedStatIndexes as $idx) {
    assertTrue(in_array($idx, getIndexNames($mysqli, $statTable), true), "Missing {$idx} on {$statTable}");
}
foreach ($expectedUsersIndexes as $idx) {
    assertTrue(in_array($idx, getIndexNames($mysqli, $usersTable), true), "Missing {$idx} on {$usersTable}");
}

// Simulate upgrade from 2.0.3 -> 2.0.4
$mysqli->query("ALTER TABLE `{$dynTable}` DROP INDEX `idx_filename`, DROP INDEX `idx_updated_at`, DROP INDEX `idx_owner_filename`, DROP INDEX `idx_owner_updated_at`");
$mysqli->query("ALTER TABLE `{$statTable}` DROP INDEX `idx_filename`, DROP INDEX `idx_type`, DROP INDEX `idx_updated_at`, DROP INDEX `idx_owner_filename`, DROP INDEX `idx_owner_type`, DROP INDEX `idx_owner_updated_at`");
$mysqli->query("ALTER TABLE `{$usersTable}` DROP INDEX `idx_type`");
$mysqli->query("DELETE FROM `{$verTable}` WHERE `version` = '2.0.4'");

MigrationManager::runMigrations($mysqli, $prefix);
assertTrue(MigrationManager::hasVersionRecord($mysqli, $prefix, '2.0.4'), 'Upgrade from 2.0.3 must record 2.0.4');
foreach ($expectedDynIndexes as $idx) {
    assertTrue(in_array($idx, getIndexNames($mysqli, $dynTable), true), "migration204 must recreate {$idx} on {$dynTable}");
}
foreach ($expectedStatIndexes as $idx) {
    assertTrue(in_array($idx, getIndexNames($mysqli, $statTable), true), "migration204 must recreate {$idx} on {$statTable}");
}
foreach ($expectedUsersIndexes as $idx) {
    assertTrue(in_array($idx, getIndexNames($mysqli, $usersTable), true), "migration204 must recreate {$idx} on {$usersTable}");
}

// Second direct invocation must be a clean no-op
MigrationManager::migration204($mysqli, $prefix, null);

// ============================================================================
// 2. Empty table & out-of-range page short-circuit checks
// ============================================================================
$mysqli->query("DELETE FROM `{$dynTable}`");
$mysqli->query("DELETE FROM `{$statTable}`");
$mysqli->query("DELETE FROM `{$usersTable}` WHERE `id` > 1");

$dynAllowed = ['id', 'id_owner', 'filename', 'identifier', 'link', 'qrcode', 'scan', 'state', 'created_at', 'updated_at'];
$dynSelect = [
    $dynTable . '.id', $dynTable . '.id_owner', $dynTable . '.filename', $dynTable . '.identifier',
    $dynTable . '.link', $dynTable . '.qrcode', $dynTable . '.scan', $dynTable . '.state',
    $dynTable . '.created_at', $dynTable . '.updated_at', 'u.username AS owner_username'
];
$dynSearchFields = ['filename', 'identifier', 'link'];

$statAllowed = ['id', 'id_owner', 'filename', 'type', 'content', 'qrcode', 'created_at', 'updated_at'];
$statSelect = [
    $statTable . '.id', $statTable . '.id_owner', $statTable . '.filename', $statTable . '.type',
    $statTable . '.content', $statTable . '.qrcode', $statTable . '.created_at', $statTable . '.updated_at',
    'u.username AS owner_username'
];
$statSearchFields = ['filename', 'type', 'content'];

$usersAllowed = ['id', 'username', 'type'];
$usersSelect = [$usersTable . '.id', $usersTable . '.username', $usersTable . '.type'];
$usersSearchFields = ['username'];

$db->setTrace(true);
$db->trace = [];
$emptyDyn = runDeferredPaginate($db, 'dynamic_qrcodes', $prefix, $dynSelect, $dynAllowed, $dynSearchFields, true, 1, 1, 15, 'id', 'DESC', '', true);
assertSameValue([], $emptyDyn['rows'], 'Empty dynamic_qrcodes must return []');
assertSameValue(0, $emptyDyn['total_count'], 'Empty dynamic_qrcodes totalCount must be 0');
assertSameValue(0, $emptyDyn['total_pages'], 'Empty dynamic_qrcodes totalPages must be 0');
assertSameValue(1, count($db->trace), 'Empty table must execute only COUNT(*) and short-circuit both inner and outer fetches');

// ============================================================================
// 3. Seed realistic fixtures including tied sort values and multiple owners
// ============================================================================
$mysqli->begin_transaction();
$userStmt = $mysqli->prepare("INSERT INTO `{$usersTable}` (`id`, `username`, `password`, `type`) VALUES (?, ?, 'hash', ?) ON DUPLICATE KEY UPDATE `username` = VALUES(`username`), `type` = VALUES(`type`)");
for ($u = 2; $u <= 40; $u++) {
    $uname = sprintf('user_%03d', $u);
    $utype = ($u % 5 === 0) ? 'super' : 'admin';
    $userStmt->bind_param('iss', $u, $uname, $utype);
    assertTrue($userStmt->execute(), 'Failed inserting user fixture: ' . $userStmt->error);
}
$userStmt->close();

$baseTs = strtotime('2026-01-15 12:00:00');
$dynStmt = $mysqli->prepare(
    "INSERT INTO `{$dynTable}` (`id_owner`, `filename`, `format`, `identifier`, `link`, `qrcode`, `scan`, `state`, `created_by`, `created_at`, `updated_at`) "
    . "VALUES (?, ?, 'png', ?, ?, 'qr.png', ?, 'enable', 1, ?, ?)"
);
$statStmt = $mysqli->prepare(
    "INSERT INTO `{$statTable}` (`id_owner`, `filename`, `format`, `type`, `content`, `qrcode`, `state`, `created_by`, `created_at`, `updated_at`) "
    . "VALUES (?, ?, 'png', ?, ?, 'qr.png', 'enable', 1, ?, ?)"
);
$staticTypes = ['text', 'email', 'phone', 'url', 'wifi'];
for ($i = 1; $i <= 300; $i++) {
    $owner = ($i % 10 === 0) ? null : (($i % 3 === 0) ? 2 : (($i % 3 === 1) ? 3 : 4));
    // Intentionally create tied filename, created_at, updated_at, and type values
    $fname = sprintf('file_group_%02d', $i % 12);
    $ident = sprintf('ident_%06d', $i);
    $link = ($i % 7 === 0) ? 'https://needle.example.com/item/' . $i : 'https://other.example.org/p/' . $i;
    $scan = $i % 25;
    $createdAt = date('Y-m-d H:i:s', $baseTs + (($i % 20) * 3600));
    $updatedAt = date('Y-m-d H:i:s', $baseTs + (($i % 15) * 7200));

    $dynStmt->bind_param('isssiss', $owner, $fname, $ident, $link, $scan, $createdAt, $updatedAt);
    assertTrue($dynStmt->execute(), 'Failed inserting dynamic row: ' . $dynStmt->error);

    $stype = $staticTypes[$i % count($staticTypes)];
    $content = ($i % 7 === 0) ? 'Special needle payload #' . $i . ' ' . str_repeat('x', 200) : 'Static payload #' . $i . ' ' . str_repeat('y', 200);
    $statStmt->bind_param('isssss', $owner, $fname, $stype, $content, $createdAt, $updatedAt);
    assertTrue($statStmt->execute(), 'Failed inserting static row: ' . $statStmt->error);
}
$dynStmt->close();
$statStmt->close();
$mysqli->commit();

$mysqli->query("ANALYZE TABLE `{$dynTable}`, `{$statTable}`, `{$usersTable}`");

// ============================================================================
// 4. Verify zero SQL_CALC_FOUND_ROWS / FOUND_ROWS and non-filtering LEFT JOIN omission
// ============================================================================
$db->trace = [];
$db->join('users u', 'u.id = ' . $dynTable . '.id_owner', 'LEFT');
$db->where($dynTable . '.id_owner', 2);
$db->orderBy($dynTable . '.filename', 'ASC');
$db->orderBy($dynTable . '.id', 'ASC');
$db->pageLimit = 15;
$directPaginateRows = $db->arraybuilder()->paginate('dynamic_qrcodes', 1, $dynSelect);
assertSameValue(15, count($directPaginateRows), 'Direct paginate() with LEFT JOIN should return 15 rows');
assertTrue($db->totalCount > 15, 'Direct paginate() should populate totalCount');
assertTrue($db->totalPages > 1, 'Direct paginate() should populate totalPages');
assertSameValue(2, count($db->trace), 'Direct paginate() should execute exactly 2 queries (COUNT + page)');

$countSql = $db->trace[0][0];
$pageSql = $db->trace[1][0];
assertTrue(stripos($countSql, 'COUNT(*)') !== false, 'First query in paginate() must be COUNT(*): ' . $countSql);
assertTrue(stripos($countSql, 'JOIN') === false, 'COUNT(*) query must omit non-filtering LEFT JOIN users: ' . $countSql);
assertTrue(stripos($countSql, 'ORDER BY') === false, 'COUNT(*) query must omit ORDER BY: ' . $countSql);
assertTrue(stripos($countSql, 'LIMIT') === false, 'COUNT(*) query must omit LIMIT: ' . $countSql);
assertTrue(stripos($countSql, 'SQL_CALC_FOUND_ROWS') === false, 'COUNT(*) must not use SQL_CALC_FOUND_ROWS');
assertTrue(stripos($pageSql, 'SQL_CALC_FOUND_ROWS') === false, 'Page query must not use SQL_CALC_FOUND_ROWS');
assertTrue(stripos($pageSql, 'FOUND_ROWS') === false, 'Page query must not use FOUND_ROWS');

// Verify filtering LEFT JOIN (referenced in WHERE) IS preserved in COUNT(*)
$db->trace = [];
$db->join('users u', 'u.id = ' . $dynTable . '.id_owner', 'LEFT');
$db->where('u.username', 'user_002');
$db->pageLimit = 15;
$filteredJoinRows = $db->arraybuilder()->paginate('dynamic_qrcodes', 1, $dynSelect);
assertTrue(stripos($db->trace[0][0], 'LEFT JOIN') !== false, 'COUNT(*) must keep LEFT JOIN when joined alias is referenced in WHERE');
assertTrue($db->totalCount > 0 && count($filteredJoinRows) > 0, 'Filtering LEFT JOIN paginate() should return matching rows');

// Verify GROUP BY / HAVING in paginate()
$db->trace = [];
$db->groupBy('id_owner');
$db->having('COUNT(*) > 10');
$db->pageLimit = 2;
$groupedRows = $db->arraybuilder()->paginate('dynamic_qrcodes', 1, 'id_owner, COUNT(*) AS c');
assertTrue($db->totalCount >= 3, 'GROUP BY / HAVING paginate() should count grouped rows accurately');
assertSameValue(2, count($groupedRows), 'GROUP BY / HAVING paginate() should respect pageLimit');

// ============================================================================
// 5. Functional parity against legacy SQL_CALC_FOUND_ROWS pagination
// ============================================================================
$testCases = [
    // [isSuper, ownerId, page, orderBy, orderDir, searchStr]
    [true,  1, 1,   'id',         'DESC', ''],
    [true,  1, 3,   'filename',   'ASC',  ''],
    [true,  1, 4,   'filename',   'DESC', ''],
    [true,  1, 2,   'created_at', 'DESC', ''],
    [true,  1, 2,   'updated_at', 'ASC',  ''],
    [false, 2, 1,   'filename',   'ASC',  ''],
    [false, 2, 2,   'updated_at', 'DESC', ''],
    [false, 2, 3,   'created_at', 'ASC',  ''],
    [true,  1, 1,   'id',         'DESC', 'needle'],
    [false, 3, 1,   'filename',   'ASC',  'group_0'],
    [true,  1, 999, 'id',         'DESC', ''], // out-of-range page
];

foreach ($testCases as [$isSuper, $ownerId, $page, $orderBy, $orderDir, $searchStr]) {
    $label = sprintf('dyn super=%d owner=%d page=%d order=%s %s search=%s', $isSuper, $ownerId, $page, $orderBy, $orderDir, $searchStr);
    $legacy = runLegacyPaginate($db, 'dynamic_qrcodes', $prefix, $dynSelect, $dynAllowed, $dynSearchFields, $isSuper, $ownerId, $page, 15, $orderBy, $orderDir, $searchStr, true);
    $db->trace = [];
    $actual = runDeferredPaginate($db, 'dynamic_qrcodes', $prefix, $dynSelect, $dynAllowed, $dynSearchFields, $isSuper, $ownerId, $page, 15, $orderBy, $orderDir, $searchStr, true);

    assertSameValue($legacy['total_count'], $actual['total_count'], "{$label}: total_count mismatch");
    assertSameValue($legacy['total_pages'], $actual['total_pages'], "{$label}: total_pages mismatch");
    assertSameValue($legacy['rows'], $actual['rows'], "{$label}: rows mismatch");

    foreach ($db->trace as $entry) {
        assertTrue(stripos($entry[0], 'SQL_CALC_FOUND_ROWS') === false, "{$label}: unexpected SQL_CALC_FOUND_ROWS");
        assertTrue(stripos($entry[0], 'FOUND_ROWS') === false, "{$label}: unexpected FOUND_ROWS");
    }
    if ($page === 999) {
        assertSameValue(1, count($db->trace), "{$label}: out-of-range page must short-circuit");
    }

    // Static QR codes parity
    $sLabel = sprintf('stat super=%d owner=%d page=%d order=%s %s search=%s', $isSuper, $ownerId, $page, $orderBy, $orderDir, $searchStr);
    $sLegacy = runLegacyPaginate($db, 'static_qrcodes', $prefix, $statSelect, $statAllowed, $statSearchFields, $isSuper, $ownerId, $page, 15, $orderBy, $orderDir, $searchStr, true);
    $db->trace = [];
    $sActual = runDeferredPaginate($db, 'static_qrcodes', $prefix, $statSelect, $statAllowed, $statSearchFields, $isSuper, $ownerId, $page, 15, $orderBy, $orderDir, $searchStr, true);

    assertSameValue($sLegacy['total_count'], $sActual['total_count'], "{$sLabel}: total_count mismatch");
    assertSameValue($sLegacy['total_pages'], $sActual['total_pages'], "{$sLabel}: total_pages mismatch");
    assertSameValue($sLegacy['rows'], $sActual['rows'], "{$sLabel}: rows mismatch");
}

// Static type sort & Users pagination parity
foreach (['type', 'filename', 'updated_at', 'id'] as $col) {
    foreach (['ASC', 'DESC'] as $dir) {
        $sLegacy = runLegacyPaginate($db, 'static_qrcodes', $prefix, $statSelect, $statAllowed, $statSearchFields, false, 2, 2, 15, $col, $dir, '', true);
        $sActual = runDeferredPaginate($db, 'static_qrcodes', $prefix, $statSelect, $statAllowed, $statSearchFields, false, 2, 2, 15, $col, $dir, '', true);
        assertSameValue($sLegacy['rows'], $sActual['rows'], "stat owner=2 {$col} {$dir} rows mismatch");
        assertSameValue($sLegacy['total_pages'], $sActual['total_pages'], "stat owner=2 {$col} {$dir} total_pages mismatch");
    }
}

foreach ([['id', 'DESC', ''], ['username', 'ASC', ''], ['type', 'DESC', ''], ['username', 'ASC', 'user_01']] as [$col, $dir, $search]) {
    $uLegacy = runLegacyPaginate($db, 'users', $prefix, $usersSelect, $usersAllowed, $usersSearchFields, true, 1, 2, 15, $col, $dir, $search, false);
    $uActual = runDeferredPaginate($db, 'users', $prefix, $usersSelect, $usersAllowed, $usersSearchFields, true, 1, 2, 15, $col, $dir, $search, false);
    assertSameValue($uLegacy['total_count'], $uActual['total_count'], "users {$col} {$dir} total_count mismatch");
    assertSameValue($uLegacy['total_pages'], $uActual['total_pages'], "users {$col} {$dir} total_pages mismatch");
    assertSameValue($uLegacy['rows'], $uActual['rows'], "users {$col} {$dir} rows mismatch");
}

// Verify zero duplicates / missing rows across all pages for tied sort values (filename ASC)
$seenIds = [];
$totalPagesCheck = 0;
for ($p = 1; $p <= 20; $p++) {
    $res = runDeferredPaginate($db, 'dynamic_qrcodes', $prefix, $dynSelect, $dynAllowed, $dynSearchFields, true, 1, $p, 15, 'filename', 'ASC', '', true);
    $totalPagesCheck = $res['total_pages'];
    foreach ($res['rows'] as $row) {
        $rid = (int)$row['id'];
        assertTrue(!isset($seenIds[$rid]), "Duplicate row ID {$rid} encountered across pages on tied filename sort");
        $seenIds[$rid] = true;
    }
}
assertSameValue(300, count($seenIds), 'All 300 rows must appear exactly once across all pages on tied sort');
assertSameValue(20, $totalPagesCheck, 'Total pages for 300 rows at 15/page must be 20');

// Verify paginationLinks() UI contract preservation
$_GET = ['search_str' => 'needle', 'order_by' => 'filename', 'order_dir' => 'ASC', 'page' => '2'];
$linksHtml = paginationLinks(2, 20, 'dynamic_qrcodes.php');
assertTrue(is_string($linksHtml) && strpos($linksHtml, 'search_str=needle') !== false, 'paginationLinks must preserve search_str');
assertTrue(strpos($linksHtml, 'order_by=filename') !== false, 'paginationLinks must preserve order_by');
assertTrue(strpos($linksHtml, 'order_dir=ASC') !== false, 'paginationLinks must preserve order_dir');
assertTrue(strpos($linksHtml, '>First<') !== false && strpos($linksHtml, '>Last<') !== false, 'paginationLinks must render First and Last buttons');

// ============================================================================
// 6. EXPLAIN verification for COUNT(*) and deferred-join inner queries
// ============================================================================
$countExplainChecks = [
    ['name' => 'dynamic unfiltered COUNT(*)', 'sql' => "EXPLAIN SELECT COUNT(*) AS cnt FROM `{$dynTable}`"],
    ['name' => 'dynamic owner COUNT(*)',      'sql' => "EXPLAIN SELECT COUNT(*) AS cnt FROM `{$dynTable}` WHERE `id_owner` = 2"],
    ['name' => 'static unfiltered COUNT(*)',  'sql' => "EXPLAIN SELECT COUNT(*) AS cnt FROM `{$statTable}`"],
    ['name' => 'static owner COUNT(*)',       'sql' => "EXPLAIN SELECT COUNT(*) AS cnt FROM `{$statTable}` WHERE `id_owner` = 2"],
    ['name' => 'users unfiltered COUNT(*)',   'sql' => "EXPLAIN SELECT COUNT(*) AS cnt FROM `{$usersTable}`"],
];

foreach ($countExplainChecks as $check) {
    $res = $mysqli->query($check['sql']);
    assertTrue($res !== false, "EXPLAIN failed for {$check['name']}: " . $mysqli->error);
    $plan = $res->fetch_assoc();
    $res->close();
    assertTrue(!empty($plan['key']), "{$check['name']} must use an index (got NULL)");
    assertTrue(stripos((string)($plan['Extra'] ?? ''), 'Using index') !== false, "{$check['name']} must report Using index (Extra: " . ($plan['Extra'] ?? '') . ")");
}

$innerExplainChecks = [
    // dynamic_qrcodes
    ['name' => 'dynamic inner id DESC',                  'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` ORDER BY `id` DESC LIMIT 0, 15", 'allowed_keys' => ['PRIMARY']],
    ['name' => 'dynamic inner created_at DESC',          'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` ORDER BY `created_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_created_at_scan']],
    ['name' => 'dynamic inner updated_at DESC',          'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` ORDER BY `updated_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_updated_at']],
    ['name' => 'dynamic inner filename ASC',             'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` ORDER BY `filename` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['idx_filename']],
    ['name' => 'dynamic inner owner + filename ASC',     'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` WHERE `id_owner` = 2 ORDER BY `filename` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['idx_owner_filename']],
    ['name' => 'dynamic inner owner + updated_at DESC',  'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` WHERE `id_owner` = 2 ORDER BY `updated_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_owner_updated_at']],
    ['name' => 'dynamic inner owner + created_at DESC',  'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` WHERE `id_owner` = 2 ORDER BY `created_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_owner_created_at_scan']],
    ['name' => 'dynamic inner owner + id DESC',          'sql' => "EXPLAIN SELECT `id` FROM `{$dynTable}` WHERE `id_owner` = 2 ORDER BY `id` DESC LIMIT 0, 15", 'allowed_keys' => ['id_owner', 'idx_owner_filename', 'idx_owner_updated_at', 'idx_owner_created_at_scan']],
    // static_qrcodes
    ['name' => 'static inner id DESC',                   'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` ORDER BY `id` DESC LIMIT 0, 15", 'allowed_keys' => ['PRIMARY']],
    ['name' => 'static inner created_at DESC',           'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` ORDER BY `created_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_created_at']],
    ['name' => 'static inner updated_at DESC',           'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` ORDER BY `updated_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_updated_at']],
    ['name' => 'static inner filename ASC',              'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` ORDER BY `filename` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['idx_filename']],
    ['name' => 'static inner type ASC',                  'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` ORDER BY `type` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['idx_type']],
    ['name' => 'static inner owner + filename ASC',      'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` WHERE `id_owner` = 2 ORDER BY `filename` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['idx_owner_filename']],
    ['name' => 'static inner owner + type ASC',          'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` WHERE `id_owner` = 2 ORDER BY `type` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['idx_owner_type']],
    ['name' => 'static inner owner + updated_at DESC',   'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` WHERE `id_owner` = 2 ORDER BY `updated_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_owner_updated_at']],
    ['name' => 'static inner owner + created_at DESC',   'sql' => "EXPLAIN SELECT `id` FROM `{$statTable}` WHERE `id_owner` = 2 ORDER BY `created_at` DESC, `id` DESC LIMIT 0, 15", 'allowed_keys' => ['idx_owner_created_at']],
    // users
    ['name' => 'users inner id DESC',                    'sql' => "EXPLAIN SELECT `id` FROM `{$usersTable}` ORDER BY `id` DESC LIMIT 0, 15", 'allowed_keys' => ['PRIMARY']],
    ['name' => 'users inner username ASC',               'sql' => "EXPLAIN SELECT `id` FROM `{$usersTable}` ORDER BY `username` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['username']],
    ['name' => 'users inner type ASC',                   'sql' => "EXPLAIN SELECT `id` FROM `{$usersTable}` ORDER BY `type` ASC, `id` ASC LIMIT 0, 15", 'allowed_keys' => ['idx_type']],
];

foreach ($innerExplainChecks as $check) {
    $res = $mysqli->query($check['sql']);
    assertTrue($res !== false, "EXPLAIN failed for {$check['name']}: " . $mysqli->error);
    $plan = $res->fetch_assoc();
    $res->close();
    $key = (string)($plan['key'] ?? '');
    assertTrue(
        in_array($key, $check['allowed_keys'], true),
        "EXPLAIN {$check['name']} expected one of [" . implode(', ', $check['allowed_keys']) . "], got '{$key}' (type={$plan['type']}, Extra={$plan['Extra']})"
    );
    if ($key === 'PRIMARY') {
        assertSameValue('index', (string)($plan['type'] ?? ''), "EXPLAIN {$check['name']} on PRIMARY should use index scan");
        assertTrue(stripos((string)($plan['Extra'] ?? ''), 'Using filesort') === false, "EXPLAIN {$check['name']} on PRIMARY must not filesort");
    } else {
        assertTrue(
            stripos((string)($plan['Extra'] ?? ''), 'Using index') !== false,
            "EXPLAIN {$check['name']} should be a covering index scan (key={$key}, Extra=" . ($plan['Extra'] ?? '') . ")"
        );
    }
}

// Cleanup test data
$mysqli->query("DELETE FROM `{$dynTable}`");
$mysqli->query("DELETE FROM `{$statTable}`");
$mysqli->query("DELETE FROM `{$usersTable}` WHERE `id` > 1");

echo "OK: Split-count pagination, deferred joins, PK tie-breaker, migration 2.0.3 idempotency, and EXPLAIN index plans verified.\n";
