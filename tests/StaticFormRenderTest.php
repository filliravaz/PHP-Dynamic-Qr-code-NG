<?php
/**
 * Regression test for hoisted shared static QR form and QR options.
 *
 * Verifies that src/forms/form_static_add.php renders:
 * - Exactly 1 #static_form with default action static_qrcode.php?type=text
 * - Exactly 1 hidden csrf_token input
 * - Exactly 5 .my-colorpicker2 containers
 * - Exactly 13 preset logo <img> elements
 * - Exactly 1 #country-code-options <template> with country-code options
 * - Exactly 3 empty select[data-country-code-select="1"] elements (phone, sms, whatsapp)
 * - 1 enabled pane <fieldset> (#text) and 21 disabled pane <fieldset> elements
 * - 0 inline <script> tags (CSP compliance)
 * - Valid data-qr-type mappings on all 22 tabs matching $typeFields in src/static_qrcode.php
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
$srcDir = $repoRoot . '/src';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', $srcDir);
}

if (!function_exists('getCsrfToken')) {
    function getCsrfToken(): string
    {
        return 'test_csrf_token_12345';
    }
}

$phpErrors = [];
set_error_handler(function (int $severity, string $message, string $file, int $line) use (&$phpErrors): bool {
    $phpErrors[] = sprintf('[%d] %s in %s:%d', $severity, $message, $file, $line);
    return true;
});

$_SESSION = [
    'type' => 'super',
    'user_id' => 1,
];
$allUsers = [
    ['id' => 1, 'username' => 'superadmin'],
    ['id' => 2, 'username' => 'alice'],
];

ob_start();
include BASE_PATH . '/forms/form_static_add.php';
$html = ob_get_clean();

restore_error_handler();

$failures = [];
$assert = function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$assert(count($phpErrors) === 0, 'Expected 0 PHP warnings/notices, got: ' . implode('; ', $phpErrors));
$assert(is_string($html) && strlen($html) > 0, 'Rendered HTML must be non-empty');

libxml_use_internal_errors(true);
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
$xpath = new DOMXPath($dom);

// 1. Exactly 1 #static_form
$forms = $xpath->query('//form[@id="static_form"]');
$assert($forms->length === 1, 'Expected 1 #static_form, found ' . $forms->length);
if ($forms->length === 1) {
    $action = $forms->item(0)->getAttribute('action');
    $assert($action === 'static_qrcode.php?type=text', 'Expected default form action "static_qrcode.php?type=text", got "' . $action . '"');
}

$allForms = $xpath->query('//form');
$assert($allForms->length === 1, 'Expected 1 total <form> element, found ' . $allForms->length);

// 2. Exactly 1 csrf_token input
$csrfInputs = $xpath->query('//input[@name="csrf_token"]');
$assert($csrfInputs->length === 1, 'Expected 1 csrf_token input, found ' . $csrfInputs->length);

// 3. Exactly 5 .my-colorpicker2 containers
$colorpickers = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " my-colorpicker2 ")]');
$assert($colorpickers->length === 5, 'Expected 5 .my-colorpicker2 containers, found ' . $colorpickers->length);

// 4. Exactly 13 preset logo <img> tags
$presetImgs = $xpath->query('//img');
$assert($presetImgs->length === 13, 'Expected 13 preset <img> tags, found ' . $presetImgs->length);

// 5. Exactly 1 #country-code-options <template> with options inside
$templates = $xpath->query('//template[@id="country-code-options"]');
$assert($templates->length === 1, 'Expected 1 #country-code-options template, found ' . $templates->length);
if ($templates->length === 1) {
    $templateOptions = $xpath->query('.//option', $templates->item(0));
    $assert($templateOptions->length > 100, 'Expected >100 country code <option> elements in #country-code-options, found ' . $templateOptions->length);
}

// 6. Exactly 3 data-country-code-select selects, initially empty
$ccSelects = $xpath->query('//select[@data-country-code-select="1"]');
$assert($ccSelects->length === 3, 'Expected 3 select[data-country-code-select="1"] elements, found ' . $ccSelects->length);
foreach ($ccSelects as $select) {
    $childOpts = $xpath->query('.//option', $select);
    $assert($childOpts->length === 0, 'Expected country_code select to start empty, found ' . $childOpts->length . ' options');
}

// 7. 1 enabled pane fieldset (#text) and 21 disabled pane fieldsets
$paneFieldsets = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " tab-content ")]/div[contains(concat(" ", normalize-space(@class), " "), " tab-pane ")]/fieldset');
$assert($paneFieldsets->length === 22, 'Expected 22 pane <fieldset> elements, found ' . $paneFieldsets->length);
$enabledCount = 0;
$disabledCount = 0;
foreach ($paneFieldsets as $fs) {
    $paneId = $fs->parentNode->getAttribute('id');
    $isDisabled = $fs->hasAttribute('disabled');
    if ($paneId === 'text') {
        $assert(!$isDisabled, 'Expected #text pane <fieldset> to be enabled by default');
    } else {
        $assert($isDisabled, 'Expected #' . $paneId . ' pane <fieldset> to be disabled by default');
    }
    if ($isDisabled) {
        $disabledCount++;
    } else {
        $enabledCount++;
    }
}
$assert($enabledCount === 1 && $disabledCount === 21, "Expected 1 enabled and 21 disabled fieldsets, got {$enabledCount} enabled and {$disabledCount} disabled");

// 8. 0 inline <script> tags in form_static_add.php
$scripts = $xpath->query('//script');
$assert($scripts->length === 0, 'Expected 0 <script> tags inside form_static_add.php, found ' . $scripts->length);

// 9. Verify data-qr-type mappings against $typeFields in src/static_qrcode.php
$staticQrcodeSource = file_get_contents($srcDir . '/static_qrcode.php');
$assert(
    preg_match('/\$typeFields\s*=\s*\[(.*?)\];/s', $staticQrcodeSource, $matches) === 1,
    'Could not parse $typeFields array from src/static_qrcode.php'
);
$expectedTypes = [];
if (!empty($matches[1])) {
    preg_match_all("/'([a-z0-9_]+)'\s*=>/i", $matches[1], $keyMatches);
    $expectedTypes = $keyMatches[1] ?? [];
}
$assert(count($expectedTypes) === 22, 'Expected 22 types in $typeFields, parsed ' . count($expectedTypes));

$tabLinks = $xpath->query('//ul[@role="tablist"]//a[@data-toggle="pill"]');
$assert($tabLinks->length === 22, 'Expected 22 tab links, found ' . $tabLinks->length);

$actualTypes = [];
$twofaMappedCorrectly = false;
foreach ($tabLinks as $link) {
    $id = $link->getAttribute('id');
    $href = $link->getAttribute('href');
    $qrType = $link->getAttribute('data-qr-type');
    $assert($qrType !== '', "Tab link #{$id} is missing data-qr-type");
    $actualTypes[] = $qrType;

    // Verify href target pane exists
    $paneId = ltrim($href, '#');
    $paneNodes = $xpath->query('//div[@id="' . $paneId . '"]');
    $assert($paneNodes->length === 1, "Tab link #{$id} points to missing pane #{$paneId}");

    if ($id === 'tab-twofa' && $href === '#twofa' && $qrType === '2fa') {
        $twofaMappedCorrectly = true;
    }
}

$assert($twofaMappedCorrectly, 'Expected #tab-twofa (href="#twofa") to map to data-qr-type="2fa"');

sort($expectedTypes);
sort($actualTypes);
$assert(
    $expectedTypes === $actualTypes,
    'Tab data-qr-type values do not match $typeFields keys. Expected: ' . implode(',', $expectedTypes) . '; Actual: ' . implode(',', $actualTypes)
);

// 10. Verify ARIA tablist semantics, decorative icon hiding, and roving tabindex
$tablists = $xpath->query('//ul[@role="tablist"]');
$assert($tablists->length === 1, 'Expected 1 <ul role="tablist">, found ' . $tablists->length);
if ($tablists->length === 1) {
    $tablistLabel = $tablists->item(0)->getAttribute('aria-label');
    $assert(
        $tablistLabel === 'Static QR code types',
        'Expected <ul role="tablist"> to have aria-label="Static QR code types", got "' . $tablistLabel . '"'
    );
}

$tabItems = $xpath->query('//ul[@role="tablist"]/li[contains(concat(" ", normalize-space(@class), " "), " nav-item ")]');
$assert($tabItems->length === 22, 'Expected 22 <li class="nav-item"> elements in tablist, found ' . $tabItems->length);
foreach ($tabItems as $idx => $li) {
    $assert(
        $li->getAttribute('role') === 'presentation',
        'Expected tablist <li class="nav-item"> #' . ($idx + 1) . ' to have role="presentation"'
    );
}

$tabIcons = $xpath->query('//ul[@role="tablist"]//a[@role="tab"]//i');
$assert($tabIcons->length === 22, 'Expected 22 <i> icons inside tab links, found ' . $tabIcons->length);
foreach ($tabIcons as $idx => $icon) {
    $assert(
        $icon->getAttribute('aria-hidden') === 'true',
        'Expected tab icon #' . ($idx + 1) . ' to have aria-hidden="true"'
    );
}

foreach ($tabLinks as $link) {
    $id = $link->getAttribute('id');
    $tabindex = $link->getAttribute('tabindex');
    $selected = $link->getAttribute('aria-selected');
    if ($id === 'tab-text') {
        $assert($tabindex === '0', 'Expected #tab-text to have tabindex="0", got "' . $tabindex . '"');
        $assert($selected === 'true', 'Expected #tab-text to have aria-selected="true", got "' . $selected . '"');
    } else {
        $assert($tabindex === '-1', "Expected #{$id} to have tabindex=\"-1\", got \"{$tabindex}\"");
        $assert($selected === 'false', "Expected #{$id} to have aria-selected=\"false\", got \"{$selected}\"");
    }
}

// 11. Verify .tab-content precedes shared qrcode_options.php controls, which precede Submit button inside #static_form
$tabContentNodes = $xpath->query('//form[@id="static_form"]//div[contains(concat(" ", normalize-space(@class), " "), " tab-content ")]');
$fgInputs = $xpath->query('//form[@id="static_form"]//input[@name="foreground"]');
$filenameInputs = $xpath->query('//form[@id="static_form"]//input[@name="filename"]');
$submitButtons = $xpath->query('//form[@id="static_form"]//button[@type="submit"]');
$assert($tabContentNodes->length === 1, 'Expected 1 .tab-content inside #static_form');
$assert($fgInputs->length === 1, 'Expected 1 foreground input inside #static_form');
$assert($filenameInputs->length === 1, 'Expected 1 filename input inside #static_form');
$assert($submitButtons->length === 1, 'Expected 1 submit button inside #static_form');

$tabContentPos = strpos($html, '<div class="tab-content">');
$fgPos = strpos($html, 'name="foreground"');
$filenamePos = strpos($html, 'name="filename"');
$submitPos = strpos($html, 'type="submit"');
$assert(
    $tabContentPos !== false && $fgPos !== false && $filenamePos !== false && $submitPos !== false
    && $tabContentPos < $fgPos && $fgPos < $filenamePos && $filenamePos < $submitPos,
    'Expected DOM order inside #static_form: .tab-content -> shared QR options (foreground, filename) -> submit button'
);

if (count($failures) > 0) {
    fwrite(STDERR, "FAILED (" . count($failures) . " assertion failures):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo "PASS: All static QR form regression assertions passed (22 types, 1 form, 5 colorpickers, 13 preset imgs, 1 country-code template).\n";
