<?php
/**
 * Regression test for listing table semantics, persistent live alert region,
 * delete modal heading hierarchy, and visible filter labels.
 *
 * Verifies:
 * - renderAccessibleTableHeader() outputs <caption class="sr-only"> and mandatory scope="col"
 * - table_dynamic.php renders 10 th[scope="col"] and caption "Dynamic QR codes list"
 * - table_static.php renders 8 th[scope="col"] and caption "Static QR codes list"
 * - table_users.php renders 4 th[scope="col"] (preserving widths) and caption "Users list"
 * - bulk_action_bar.php mounts #err-msg with role="alert" aria-atomic="true" outside any display:none ancestor
 * - delete_modal.php renders #delete-modal-title as <h2 class="modal-title h4">
 * - filters.php renders visible labels for #input_order_by and #input_order inside an align-items-end row
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
$srcDir = $repoRoot . '/src';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', $srcDir);
}

require_once BASE_PATH . '/helpers/helpers.php';

$phpErrors = [];
set_error_handler(function (int $severity, string $message, string $file, int $line) use (&$phpErrors): bool {
    $phpErrors[] = sprintf('[%d] %s in %s:%d', $severity, $message, $file, $line);
    return true;
});

$failures = [];
$assert = function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$loadDom = function (string $html): array {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return [$dom, new DOMXPath($dom)];
};

// 1. Direct unit test of renderAccessibleTableHeader() escaping & attributes
$helperHtml = '<table>' . renderAccessibleTableHeader('Test <Caption> & "Quotes"', [
    'Plain <Header>',
    ['label' => '<input type="checkbox" id="cb">', 'allow_html' => true, 'class' => 'select-col'],
    ['label' => 'Sized', 'width' => '25%'],
]) . '</table>';
[, $helperXpath] = $loadDom($helperHtml);

$helperCaptions = $helperXpath->query('//table/caption');
$assert($helperCaptions->length === 1, 'Helper: expected 1 <caption> element');
if ($helperCaptions->length === 1) {
    $assert($helperCaptions->item(0)->getAttribute('class') === 'sr-only', 'Helper: expected caption class="sr-only"');
    $assert($helperCaptions->item(0)->textContent === 'Test <Caption> & "Quotes"', 'Helper: caption text should be safely escaped and decoded');
}

$helperThs = $helperXpath->query('//table/thead/tr/th');
$assert($helperThs->length === 3, 'Helper: expected 3 <th> elements, found ' . $helperThs->length);
foreach ($helperThs as $idx => $th) {
    $assert($th->getAttribute('scope') === 'col', "Helper: th[{$idx}] missing scope=\"col\"");
}
if ($helperThs->length === 3) {
    $assert($helperThs->item(0)->textContent === 'Plain <Header>', 'Helper: plain string header should be HTML-escaped');
    $assert($helperXpath->query('.//input[@id="cb"]', $helperThs->item(1))->length === 1, 'Helper: allow_html column should preserve checkbox markup');
    $assert($helperThs->item(1)->getAttribute('class') === 'select-col', 'Helper: column class attribute preserved');
    $assert($helperThs->item(2)->getAttribute('width') === '25%', 'Helper: column width attribute preserved');
}

// Shared template rendering variables
$_SESSION = [
    'type' => 'super',
    'user_id' => 1,
    'csrf_token' => 'test_csrf_token_a11y',
];
$page = 1;
$total_pages = 1;

// 2. table_dynamic.php (10 headers + caption + persistent #err-msg + h2 delete modal)
$rows = [
    [
        'id' => 1042,
        'id_owner' => 1,
        'owner_username' => 'admin',
        'filename' => 'summer_promo.png',
        'identifier' => 'qr-sum-2025a',
        'link' => 'https://example.com/summer',
        'scan' => 42,
        'state' => 'enable',
    ],
];
ob_start();
include BASE_PATH . '/forms/table_dynamic.php';
$dynamicHtml = ob_get_clean();
[, $dynamicXpath] = $loadDom($dynamicHtml);

$dynCaption = $dynamicXpath->query('//table/caption');
$assert($dynCaption->length === 1, 'table_dynamic.php: expected 1 <caption>');
if ($dynCaption->length === 1) {
    $assert(trim($dynCaption->item(0)->textContent) === 'Dynamic QR codes list', 'table_dynamic.php: unexpected caption text');
    $assert(strpos(' ' . $dynCaption->item(0)->getAttribute('class') . ' ', ' sr-only ') !== false, 'table_dynamic.php: caption must have sr-only class');
}
$dynThs = $dynamicXpath->query('//table/thead/tr/th');
$dynScopedThs = $dynamicXpath->query('//table/thead/tr/th[@scope="col"]');
$assert($dynThs->length === 10, 'table_dynamic.php: expected 10 <th> elements, found ' . $dynThs->length);
$assert($dynScopedThs->length === 10, 'table_dynamic.php: expected all 10 <th> elements to have scope="col", found ' . $dynScopedThs->length);

// 3. table_static.php (8 headers + caption)
$rows = [
    [
        'id' => 201,
        'id_owner' => 1,
        'owner_username' => 'admin',
        'filename' => 'wifi_qr.png',
        'type' => 'text',
        'content' => 'Hello world',
    ],
];
ob_start();
include BASE_PATH . '/forms/table_static.php';
$staticHtml = ob_get_clean();
[, $staticXpath] = $loadDom($staticHtml);

$statCaption = $staticXpath->query('//table/caption');
$assert($statCaption->length === 1, 'table_static.php: expected 1 <caption>');
if ($statCaption->length === 1) {
    $assert(trim($statCaption->item(0)->textContent) === 'Static QR codes list', 'table_static.php: unexpected caption text');
    $assert(strpos(' ' . $statCaption->item(0)->getAttribute('class') . ' ', ' sr-only ') !== false, 'table_static.php: caption must have sr-only class');
}
$statThs = $staticXpath->query('//table/thead/tr/th');
$statScopedThs = $staticXpath->query('//table/thead/tr/th[@scope="col"]');
$assert($statThs->length === 8, 'table_static.php: expected 8 <th> elements, found ' . $statThs->length);
$assert($statScopedThs->length === 8, 'table_static.php: expected all 8 <th> elements to have scope="col", found ' . $statScopedThs->length);

// 4. table_users.php (4 headers + caption + widths preserved)
$rows = [
    [
        'id' => 1,
        'username' => 'superadmin',
        'type' => 'super',
    ],
];
ob_start();
include BASE_PATH . '/forms/table_users.php';
$usersHtml = ob_get_clean();
[, $usersXpath] = $loadDom($usersHtml);

$usersCaption = $usersXpath->query('//table/caption');
$assert($usersCaption->length === 1, 'table_users.php: expected 1 <caption>');
if ($usersCaption->length === 1) {
    $assert(trim($usersCaption->item(0)->textContent) === 'Users list', 'table_users.php: unexpected caption text');
    $assert(strpos(' ' . $usersCaption->item(0)->getAttribute('class') . ' ', ' sr-only ') !== false, 'table_users.php: caption must have sr-only class');
}
$usersThs = $usersXpath->query('//table/thead/tr/th');
$usersScopedThs = $usersXpath->query('//table/thead/tr/th[@scope="col"]');
$assert($usersThs->length === 4, 'table_users.php: expected 4 <th> elements, found ' . $usersThs->length);
$assert($usersScopedThs->length === 4, 'table_users.php: expected all 4 <th> elements to have scope="col", found ' . $usersScopedThs->length);
if ($usersThs->length === 4) {
    $expectedWidths = ['5%', '45%', '40%', '10%'];
    foreach ($expectedWidths as $idx => $w) {
        $assert($usersThs->item($idx)->getAttribute('width') === $w, "table_users.php: th[{$idx}] expected width=\"{$w}\"");
    }
}

// 5. Persistent #err-msg live region in bulk_action_bar.php (no display:none ancestor)
$errMsgNodes = $dynamicXpath->query('//*[@id="err-msg"]');
$assert($errMsgNodes->length === 1, 'bulk_action_bar.php: expected 1 #err-msg element');
if ($errMsgNodes->length === 1) {
    $errEl = $errMsgNodes->item(0);
    $assert($errEl->getAttribute('role') === 'alert', 'bulk_action_bar.php: #err-msg must have role="alert"');
    $assert($errEl->getAttribute('aria-atomic') === 'true', 'bulk_action_bar.php: #err-msg must have aria-atomic="true"');

    $ancestor = $errEl->parentNode;
    $hasHiddenAncestor = false;
    while ($ancestor instanceof DOMElement) {
        $style = strtolower((string)$ancestor->getAttribute('style'));
        if (preg_match('/display\s*:\s*none/i', $style) === 1 || $ancestor->getAttribute('id') === 'bulk-action-div') {
            $hasHiddenAncestor = true;
            break;
        }
        $ancestor = $ancestor->parentNode;
    }
    $assert(!$hasHiddenAncestor, 'bulk_action_bar.php: #err-msg must NOT be mounted inside #bulk-action-div or any display:none ancestor');
}

// 6. Delete modal heading level (h2.modal-title.h4, no h4)
$modalH2 = $dynamicXpath->query('//div[@id="delete-modal"]//h2[@id="delete-modal-title"]');
$modalH4 = $dynamicXpath->query('//div[@id="delete-modal"]//h4');
$assert($modalH2->length === 1, 'delete_modal.php: expected #delete-modal-title to be an <h2> element');
$assert($modalH4->length === 0, 'delete_modal.php: expected 0 <h4> elements in #delete-modal');
if ($modalH2->length === 1) {
    $classes = ' ' . $modalH2->item(0)->getAttribute('class') . ' ';
    $assert(strpos($classes, ' modal-title ') !== false && strpos($classes, ' h4 ') !== false, 'delete_modal.php: #delete-modal-title must have classes "modal-title h4"');
}

// 7. Visible sort labels in filters.php
$search_str = '';
$order_by = 'id';
$order_dir = 'Desc';
$options = [
    'id' => 'ID',
    'filename' => 'Filename',
    'scan' => 'Scan',
];
ob_start();
include BASE_PATH . '/forms/filters.php';
$filtersHtml = ob_get_clean();
[, $filtersXpath] = $loadDom($filtersHtml);

$alignRows = $filtersXpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " row ") and contains(concat(" ", normalize-space(@class), " "), " align-items-end ")]');
$assert($alignRows->length >= 1, 'filters.php: expected filter row with align-items-end');

foreach (['input_order_by' => 'Order by', 'input_order' => 'Sort direction'] as $forId => $expectedText) {
    $labels = $filtersXpath->query('//label[@for="' . $forId . '"]');
    $assert($labels->length === 1, "filters.php: expected 1 <label for=\"{$forId}\">");
    if ($labels->length === 1) {
        $labelEl = $labels->item(0);
        $assert(trim($labelEl->textContent) === $expectedText, "filters.php: label for #{$forId} should be \"{$expectedText}\"");
        $labelClasses = ' ' . $labelEl->getAttribute('class') . ' ';
        $assert(strpos($labelClasses, ' sr-only ') === false, "filters.php: label for #{$forId} must be visible (not .sr-only)");
    }
}

restore_error_handler();
$assert(count($phpErrors) === 0, 'Expected 0 PHP warnings/notices, got: ' . implode('; ', $phpErrors));

if (count($failures) > 0) {
    fwrite(STDERR, "FAILED (" . count($failures) . " assertion failures):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo "PASS: All listing accessibility render assertions passed (22 scoped headers, 3 captions, persistent #err-msg, h2 delete modal, visible filter labels).\n";
