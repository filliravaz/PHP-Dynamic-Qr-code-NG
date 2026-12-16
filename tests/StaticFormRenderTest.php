<?php
/**
 * Regression test for hoisted shared static QR form, QR options, and lazy-loaded tab partials.
 *
 * Verifies that src/forms/form_static_add.php renders:
 * - Initial HTML payload under 51,200 bytes (50 KB)
 * - Exactly 1 #static_form with default action static_qrcode.php?type=text
 * - Exactly 1 hidden csrf_token input
 * - Exactly 5 .my-colorpicker2 containers
 * - Exactly 13 preset logo <img> elements
 * - Exactly 1 #country-code-options <template> with country-code options
 * - 0 select[data-country-code-select="1"] elements initially (phone, sms, whatsapp are lazy-loaded)
 * - 1 loaded & enabled pane <fieldset> (#text, data-loaded="true") and 21 empty disabled panes (data-loaded="false")
 * - 0 inline <script> tags (CSP compliance)
 * - Valid data-qr-type mappings on all 22 tabs matching $typeFields and $staticPartialMap in src/static_qrcode.php
 * - Valid partial rendering for all 22 types (including phone, sms, whatsapp, event, paypal, 2fa)
 * - HTTP 400 rejection for invalid or non-string partial query values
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

// 0. Initial HTML payload size under 50 KB (51,200 bytes)
$initialPayloadBytes = strlen($html);
$assert(
    $initialPayloadBytes < 51200,
    "Expected initial form_static_add.php HTML payload under 51,200 bytes (50 KB), got {$initialPayloadBytes} bytes"
);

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

// 6. 0 data-country-code-select selects in initial render (phone, sms, whatsapp are lazy-loaded)
$ccSelects = $xpath->query('//select[@data-country-code-select="1"]');
$assert($ccSelects->length === 0, 'Expected 0 select[data-country-code-select="1"] elements in initial render, found ' . $ccSelects->length);

// 7. 1 loaded & enabled pane fieldset (#text) and 21 unloaded empty disabled pane fieldsets
$paneFieldsets = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " tab-content ")]/div[contains(concat(" ", normalize-space(@class), " "), " tab-pane ")]/fieldset');
$assert($paneFieldsets->length === 22, 'Expected 22 pane <fieldset> elements, found ' . $paneFieldsets->length);
$enabledCount = 0;
$disabledCount = 0;
$loadedCount = 0;
$unloadedCount = 0;
foreach ($paneFieldsets as $fs) {
    $pane = $fs->parentNode;
    $paneId = $pane->getAttribute('id');
    $dataLoaded = $pane->getAttribute('data-loaded');
    $isDisabled = $fs->hasAttribute('disabled');
    $childElements = $xpath->query('./*', $fs);
    if ($paneId === 'text') {
        $assert(!$isDisabled, 'Expected #text pane <fieldset> to be enabled by default');
        $assert($dataLoaded === 'true', 'Expected #text pane to have data-loaded="true", got "' . $dataLoaded . '"');
        $assert($childElements->length > 0, 'Expected #text pane <fieldset> to contain form fields');
        $textareas = $xpath->query('.//textarea[@name="text"]', $fs);
        $assert($textareas->length === 1, 'Expected #text pane to contain textarea[name="text"]');
    } else {
        $assert($isDisabled, 'Expected #' . $paneId . ' pane <fieldset> to be disabled by default');
        $assert($dataLoaded === 'false', 'Expected #' . $paneId . ' pane to have data-loaded="false", got "' . $dataLoaded . '"');
        $assert($childElements->length === 0, 'Expected #' . $paneId . ' pane <fieldset> to be empty on initial render, found ' . $childElements->length . ' child elements');
    }
    if ($isDisabled) {
        $disabledCount++;
    } else {
        $enabledCount++;
    }
    if ($dataLoaded === 'true') {
        $loadedCount++;
    } elseif ($dataLoaded === 'false') {
        $unloadedCount++;
    }
}
$assert($enabledCount === 1 && $disabledCount === 21, "Expected 1 enabled and 21 disabled fieldsets, got {$enabledCount} enabled and {$disabledCount} disabled");
$assert($loadedCount === 1 && $unloadedCount === 21, "Expected 1 loaded and 21 unloaded panes, got {$loadedCount} loaded and {$unloadedCount} unloaded");

// 8. 0 inline <script> tags in form_static_add.php
$scripts = $xpath->query('//script');
$assert($scripts->length === 0, 'Expected 0 <script> tags inside form_static_add.php, found ' . $scripts->length);

// 9. Verify data-qr-type mappings against $typeFields and $staticPartialMap in src/static_qrcode.php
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

$assert(
    preg_match('/\$staticPartialMap\s*=\s*\[(.*?)\];/s', $staticQrcodeSource, $partialMapMatches) === 1,
    'Could not parse $staticPartialMap array from src/static_qrcode.php'
);
$partialMap = [];
if (!empty($partialMapMatches[1])) {
    preg_match_all("/'([a-z0-9_]+)'\s*=>\s*'([^']+)'/i", $partialMapMatches[1], $pairMatches, PREG_SET_ORDER);
    foreach ($pairMatches as $pair) {
        $partialMap[$pair[1]] = $pair[2];
    }
}
$assert(count($partialMap) === 22, 'Expected 22 entries in $staticPartialMap, parsed ' . count($partialMap));
$assert(($partialMap['2fa'] ?? '') === '2fa.php', 'Expected $staticPartialMap["2fa"] to map to "2fa.php"');

$partialMapKeys = array_keys($partialMap);
sort($partialMapKeys);
$sortedExpectedTypes = $expectedTypes;
sort($sortedExpectedTypes);
$assert(
    $partialMapKeys === $sortedExpectedTypes,
    'Keys in $staticPartialMap do not match $typeFields keys.'
);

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

sort($actualTypes);
$assert(
    $sortedExpectedTypes === $actualTypes,
    'Tab data-qr-type values do not match $typeFields keys. Expected: ' . implode(',', $sortedExpectedTypes) . '; Actual: ' . implode(',', $actualTypes)
);

// 11. Verify all 22 partials render cleanly with expected markup and 0 <script> tags
$allPartialsHtml = '';
foreach ($partialMap as $type => $filename) {
    $partialPath = BASE_PATH . '/forms/static/' . $filename;
    $assert(is_file($partialPath), "Missing partial file for type '{$type}': {$partialPath}");
    if (!is_file($partialPath)) {
        continue;
    }

    $partialErrors = [];
    set_error_handler(function (int $severity, string $message, string $file, int $line) use (&$partialErrors): bool {
        $partialErrors[] = sprintf('[%d] %s in %s:%d', $severity, $message, $file, $line);
        return true;
    });
    ob_start();
    include $partialPath;
    $partialHtml = ob_get_clean();
    restore_error_handler();

    $assert(count($partialErrors) === 0, "Expected 0 PHP warnings/notices for partial '{$type}', got: " . implode('; ', $partialErrors));
    $assert(is_string($partialHtml) && trim($partialHtml) !== '', "Rendered partial '{$type}' must be non-empty");
    $allPartialsHtml .= "\n" . $partialHtml;

    $pDom = new DOMDocument();
    $pDom->loadHTML('<?xml encoding="utf-8" ?>' . $partialHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
    $pXpath = new DOMXPath($pDom);

    $pScripts = $pXpath->query('//script');
    $assert($pScripts->length === 0, "Expected 0 <script> tags in partial '{$type}', found " . $pScripts->length);

    $pControls = $pXpath->query('//input | //textarea | //select');
    $assert($pControls->length > 0, "Expected at least 1 form control in partial '{$type}'");

    if (in_array($type, ['phone', 'sms', 'whatsapp'], true)) {
        $pCcSelects = $pXpath->query('//select[@data-country-code-select="1"]');
        $assert($pCcSelects->length === 1, "Expected 1 select[data-country-code-select=\"1\"] in partial '{$type}', found " . $pCcSelects->length);
        if ($pCcSelects->length === 1) {
            $pCcOpts = $pXpath->query('.//option', $pCcSelects->item(0));
            $assert($pCcOpts->length === 0, "Expected country_code select in partial '{$type}' to start empty, found " . $pCcOpts->length . ' options');
        }
    } elseif ($type === 'event') {
        $assert($pXpath->query('//input[@id="start"]')->length === 1, 'Expected #start input in event partial');
        $assert($pXpath->query('//input[@id="end"]')->length === 1, 'Expected #end input in event partial');
        $tzOpts = $pXpath->query('//select[@name="timezone"]//option');
        $assert($tzOpts->length > 100, 'Expected >100 timezone options in event partial, found ' . $tzOpts->length);
    } elseif ($type === 'paypal') {
        $assert($pXpath->query('//select[@id="paypal_currency"]')->length === 1, 'Expected #paypal_currency select in paypal partial');
        $assert($pXpath->query('//input[@id="paypal_amount"]')->length === 1, 'Expected #paypal_amount input in paypal partial');
        $assert($pXpath->query('//input[@id="paypal_shipping"]')->length === 1, 'Expected #paypal_shipping input in paypal partial');
    } elseif ($type === '2fa') {
        foreach (['algorithms', 'secret', 'label', 'issuer'] as $fieldName) {
            $assert(
                $pXpath->query('//*[@name="' . $fieldName . '"]')->length === 1,
                "Expected control with name=\"{$fieldName}\" in 2fa partial"
            );
        }
    }
}

$allPartialsDom = new DOMDocument();
$allPartialsDom->loadHTML('<?xml encoding="utf-8" ?>' . $allPartialsHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
$allPartialsXpath = new DOMXPath($allPartialsDom);

// 12. Verify partial handler response headers are configured in src/static_qrcode.php
$assert(
    strpos($staticQrcodeSource, "header('Content-Type: text/html; charset=UTF-8');") !== false,
    'Expected partial handler to send Content-Type: text/html; charset=UTF-8'
);
$assert(
    strpos($staticQrcodeSource, "header('X-Static-Tab-Partial: 1');") !== false,
    'Expected partial handler to send X-Static-Tab-Partial: 1'
);
$assert(
    strpos($staticQrcodeSource, "header('Cache-Control: private, max-age=300');") !== false,
    'Expected partial handler to send Cache-Control: private, max-age=300'
);

// 13. Verify ARIA tablist semantics, decorative icon hiding, and roving tabindex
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

// 12. Verify WCAG 2.2 autocomplete tokens on all 13 personal-data static QR templates
$expectedAutocompleteById = [
    // Phone, SMS, WhatsApp (renderPhoneFieldPair)
    'phone_country_code' => 'tel-country-code',
    'phone_phone_number' => 'tel-national',
    'sms_country_code' => 'tel-country-code',
    'sms_phone_number' => 'tel-national',
    'whatsapp_country_code' => 'tel-country-code',
    'whatsapp_phone_number' => 'tel-national',
    // vCard
    'vcard_full_name' => 'name',
    'vcard_nickname' => 'nickname',
    'vcard_email' => 'email',
    'vcard_website' => 'url',
    'vcard_phone' => 'tel',
    'vcard_home_phone' => 'home tel',
    'vcard_work_phone' => 'work tel',
    'vcard_company' => 'organization',
    'vcard_role' => 'organization-title',
    'vcard_photo' => 'photo',
    'vcard_address' => 'street-address',
    'vcard_city' => 'address-level2',
    'vcard_post_code' => 'postal-code',
    'vcard_state' => 'address-level1',
    // MeCard
    'mecard_name' => 'name',
    'mecard_tel' => 'tel',
    'mecard_email' => 'email',
    'mecard_url' => 'url',
    'mecard_address' => 'street-address',
    // Email, Medical, PayPal, SEPA, Pix, Skype, Telegram, Social
    'email_email' => 'email',
    'medical_name' => 'name',
    'paypal_email' => 'email',
    'sepa_name' => 'name',
    'pix_merchant_name' => 'name',
    'pix_merchant_city' => 'address-level2',
    'skype_username' => 'section-skype username',
    'telegram_username' => 'section-telegram username',
    'social_username' => 'section-social username',
    'social_custom_url' => 'url',
];

foreach ($expectedAutocompleteById as $controlId => $expectedToken) {
    $nodes = $allPartialsXpath->query('//*[@id="' . $controlId . '"]');
    $assert($nodes->length === 1, "Expected 1 control with id #{$controlId}, found " . $nodes->length);
    if ($nodes->length === 1) {
        /** @var DOMElement $el */
        $el = $nodes->item(0);
        $actualToken = $el->getAttribute('autocomplete');
        $assert(
            $actualToken === $expectedToken,
            "Control #{$controlId} expected autocomplete=\"{$expectedToken}\", got \"{$actualToken}\""
        );
        try {
            $normalized = validateWcagAutocomplete($actualToken);
            $assert(
                $normalized === $expectedToken,
                "Control #{$controlId} autocomplete token \"{$actualToken}\" failed WCAG normalization check"
            );
        } catch (InvalidArgumentException $e) {
            $assert(false, "Control #{$controlId} autocomplete token \"{$actualToken}\" rejected by WCAG allowlist: " . $e->getMessage());
        }
    }
}

// 14. Execute the actual partial handler block from src/static_qrcode.php in isolated PHP subprocesses
//     to verify HTTP 200 for valid types and HTTP 400 for invalid / non-string partial values.
$handlerMatched = preg_match(
    '/(\$staticPartialMap\s*=\s*\[.*?\];\s*if\s*\(\(\$_SERVER\[\'REQUEST_METHOD\'\].*?include BASE_PATH[^\n]*\n\s*exit\(\);\s*\})/s',
    $staticQrcodeSource,
    $handlerMatch
);
$assert($handlerMatched === 1, 'Could not extract partial handler block from src/static_qrcode.php');

if ($handlerMatched === 1) {
    $handlerCode = $handlerMatch[1];
    $runPartialRequest = function ($partialValue) use ($srcDir, $handlerCode): array {
        $script = sprintf(
            'define("BASE_PATH", %s);' .
            'require_once BASE_PATH . "/helpers/helpers.php";' .
            '$_SERVER["REQUEST_METHOD"] = "GET";' .
            '$_GET["partial"] = %s;' .
            'http_response_code(200);' .
            'ob_start();' .
            'register_shutdown_function(function () {' .
            '    $body = ob_get_clean();' .
            '    echo json_encode(["status" => http_response_code(), "body" => $body]);' .
            '});' .
            '%s',
            var_export($srcDir, true),
            var_export($partialValue, true),
            $handlerCode
        );
        $cmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script);
        $raw = shell_exec($cmd);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : ['status' => -1, 'body' => (string)$raw];
    };

    foreach (['text', 'phone', 'sms', 'whatsapp', 'event', 'paypal', '2fa'] as $validType) {
        $res = $runPartialRequest($validType);
        $assert(
            $res['status'] === 200 && trim((string)$res['body']) !== '',
            "Expected HTTP 200 and non-empty body for valid partial '{$validType}', got status {$res['status']}"
        );
    }

    foreach (['unknown', '../config', '', 'text.php', ['text'], null] as $invalidType) {
        $label = is_scalar($invalidType) ? (string)$invalidType : gettype($invalidType);
        $res = $runPartialRequest($invalidType);
        $assert(
            $res['status'] === 400,
            "Expected HTTP 400 for invalid partial '{$label}', got status {$res['status']}"
        );
    }
}

// 15. Verify every telephone input uses type="tel"
$expectedTelInputIds = [
    'phone_phone_number',
    'sms_phone_number',
    'whatsapp_phone_number',
    'vcard_phone',
    'vcard_home_phone',
    'vcard_work_phone',
    'mecard_tel',
];

foreach ($expectedTelInputIds as $telId) {
    $nodes = $allPartialsXpath->query('//input[@id="' . $telId . '"]');
    $assert($nodes->length === 1, "Expected 1 <input> with id #{$telId}, found " . $nodes->length);
    if ($nodes->length === 1) {
        /** @var DOMElement $el */
        $el = $nodes->item(0);
        $typeAttr = $el->getAttribute('type');
        $assert($typeAttr === 'tel', "Phone input #{$telId} expected type=\"tel\", got \"{$typeAttr}\"");
    }
}

// 12. Verify non-personal fields omit autocomplete attributes (WCAG 2.2 Failure F107)
$nonPersonalFieldIds = [
    'bitcoin_address',
    'crypto_address',
    'bookmark_url',
    'event_url',
    'meeting_url',
    'medical_emergency_contact',
    'vcard_categories',
    'vcard_note',
    'mecard_reading',
    'mecard_memo',
];

foreach ($nonPersonalFieldIds as $fieldId) {
    $nodes = $allPartialsXpath->query('//*[@id="' . $fieldId . '"]');
    $assert($nodes->length === 1, "Expected 1 non-personal control with id #{$fieldId}, found " . $nodes->length);
    if ($nodes->length === 1) {
        /** @var DOMElement $el */
        $el = $nodes->item(0);
        $assert(
            !$el->hasAttribute('autocomplete'),
            "Non-personal control #{$fieldId} must not have an autocomplete attribute, got \"" . $el->getAttribute('autocomplete') . "\""
        );
    }
}

// 16. Verify preserved names, validation attributes, and input-group prepend addons
$skypeNodes = $allPartialsXpath->query('//input[@id="skype_username"]');
if ($skypeNodes->length === 1) {
    $assert($skypeNodes->item(0)->getAttribute('name') === 'skype_username', 'Expected #skype_username to preserve name="skype_username"');
}

foreach (['telegram_username', 'social_username'] as $handleId) {
    $prependSpans = $allPartialsXpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " input-group ")][.//input[@id="' . $handleId . '"]]//div[contains(concat(" ", normalize-space(@class), " "), " input-group-prepend ")]/span[contains(concat(" ", normalize-space(@class), " "), " input-group-text ")]');
    $assert($prependSpans->length === 1 && trim($prependSpans->item(0)->textContent) === '@', "Expected #{$handleId} to render Bootstrap input-group-prepend '@' addon");
}

// 17. Verify renderFormInput rejects invalid autocomplete tokens via WCAG 2.2 allowlist
foreach (['not-a-wcag-token', 'home name', 'section-bad! username', 'shipping billing name'] as $invalidToken) {
    $threw = false;
    try {
        renderFormInput('test', 'field', 'Label', ['autocomplete' => $invalidToken]);
    } catch (InvalidArgumentException $e) {
        $threw = true;
    }
    $assert($threw, "Expected renderFormInput to reject invalid autocomplete token \"{$invalidToken}\"");
}
if (count($failures) > 0) {
    fwrite(STDERR, "FAILED (" . count($failures) . " assertion failures):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo sprintf(
    "PASS: All static QR form & lazy-partial regression assertions passed (initial payload: %d bytes / %.2f KB, 22 types, 1 loaded pane, 21 empty disabled panes).\n",
    $initialPayloadBytes,
    $initialPayloadBytes / 1024
);
