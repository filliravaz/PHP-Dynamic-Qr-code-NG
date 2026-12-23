<?php
/**
 * Regression test for native HTML5 color and datetime-local controls.
 *
 * Verifies:
 * - Both static and dynamic QR forms render 5 .my-colorpicker2 groups with:
 *   - Native <input type="color"> with aria-label and no name attribute
 *   - Paired <input type="text"> with aria-describedby referencing a visible #RRGGBB hint
 *   - No legacy .fa-square swatch icon
 * - Event form renders #start and #end as <input type="datetime-local"> with aria-describedby hints
 * - ICS / DateTime parsing handles native YYYY-MM-DDTHH:mm values cleanly and formats display without raw 'T'
 * - Legacy bootstrap-colorpicker and daterangepicker assets and bindings are removed
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers/test_harness.php';

testHarnessInit('deferred');
$srcDir = bootstrapTestBasePath();
defineTestCsrfTokenStub('test_csrf_token_12345');

$_SESSION = [
    'type' => 'super',
    'user_id' => 1,
];
$allUsers = [
    ['id' => 1, 'username' => 'superadmin'],
];

$renderTemplate = function (string $templatePath) use ($allUsers): DOMXPath {
    ob_start();
    include $templatePath;
    $html = ob_get_clean();

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($dom);
};

$verifyColorPickers = function (DOMXPath $xpath, string $contextLabel): void {
    $groups = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " my-colorpicker2 ")]');
    assertTrue($groups->length === 5, "{$contextLabel}: Expected 5 .my-colorpicker2 groups, found {$groups->length}");

    $expectedNames = ['foreground', 'background', 'gradient_color', 'eye_outer', 'eye_inner'];
    $foundNames = [];

    foreach ($groups as $idx => $group) {
        $colorInputs = $xpath->query('.//input[@type="color"]', $group);
        assertTrue($colorInputs->length === 1, "{$contextLabel} group #{$idx}: Expected 1 <input type=\"color\">");

        if ($colorInputs->length === 1) {
            /** @var DOMElement $colorInput */
            $colorInput = $colorInputs->item(0);
            $ariaLabel = trim($colorInput->getAttribute('aria-label'));
            assertTrue($ariaLabel !== '', "{$contextLabel} group #{$idx}: <input type=\"color\"> missing aria-label");
            assertTrue(!$colorInput->hasAttribute('name'), "{$contextLabel} group #{$idx}: <input type=\"color\"> must not have a name attribute");
            assertTrue(
                preg_match('/^#[0-9a-fA-F]{6}$/', $colorInput->getAttribute('value')) === 1,
                "{$contextLabel} group #{$idx}: <input type=\"color\"> default value must be #RRGGBB"
            );
        }

        $textInputs = $xpath->query('.//input[@type="text"]', $group);
        assertTrue($textInputs->length === 1, "{$contextLabel} group #{$idx}: Expected 1 paired <input type=\"text\">");

        if ($textInputs->length === 1) {
            /** @var DOMElement $textInput */
            $textInput = $textInputs->item(0);
            $foundNames[] = $textInput->getAttribute('name');
            $describedBy = trim($textInput->getAttribute('aria-describedby'));
            assertTrue($describedBy !== '', "{$contextLabel} group #{$idx}: Hex text input missing aria-describedby");

            if ($describedBy !== '') {
                $hintNodes = $xpath->query('//*[@id="' . $describedBy . '"]');
                assertTrue($hintNodes->length === 1, "{$contextLabel} group #{$idx}: aria-describedby target #{$describedBy} not found");
                if ($hintNodes->length === 1) {
                    $hintText = trim($hintNodes->item(0)->textContent);
                    assertTrue(
                        strpos($hintText, '#RRGGBB') !== false,
                        "{$contextLabel} group #{$idx}: Hint #{$describedBy} must mention #RRGGBB, got '{$hintText}'"
                    );
                }
            }
        }

        $legacySquares = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " fa-square ")]', $group);
        assertTrue($legacySquares->length === 0, "{$contextLabel} group #{$idx}: Legacy .fa-square icon should be removed");
    }

    assertTrue(
        $foundNames === $expectedNames,
        "{$contextLabel}: Expected color input names " . implode(',', $expectedNames) . ', got ' . implode(',', $foundNames)
    );
};

// 1. Verify color pickers in both static and dynamic forms
$staticXpath = $renderTemplate(BASE_PATH . '/forms/form_static_add.php');
$verifyColorPickers($staticXpath, 'form_static_add.php');

$_SESSION['type'] = 'admin';
$dynamicXpath = $renderTemplate(BASE_PATH . '/forms/form_dynamic_add.php');
$verifyColorPickers($dynamicXpath, 'form_dynamic_add.php');

// 2. Verify #start and #end in static event form partial (lazy-loaded on tab activation)
$eventXpath = $renderTemplate(BASE_PATH . '/forms/static/event.php');
foreach (['start', 'end'] as $fieldId) {
    $nodes = $eventXpath->query('//input[@id="' . $fieldId . '"]');
    assertTrue($nodes->length === 1, "Expected 1 input#{$fieldId}, found {$nodes->length}");
    if ($nodes->length === 1) {
        /** @var DOMElement $el */
        $el = $nodes->item(0);
        assertTrue($el->getAttribute('type') === 'datetime-local', "Expected input#{$fieldId} to be type=\"datetime-local\", got \"" . $el->getAttribute('type') . '"');
        $describedBy = trim($el->getAttribute('aria-describedby'));
        assertTrue($describedBy !== '', "Expected input#{$fieldId} to have aria-describedby");
        if ($describedBy !== '') {
            $hintNodes = $eventXpath->query('//*[@id="' . $describedBy . '"]');
            assertTrue($hintNodes->length === 1, "Expected hint element #{$describedBy} for input#{$fieldId}");
            if ($hintNodes->length === 1) {
                assertTrue(trim($hintNodes->item(0)->textContent) !== '', "Hint #{$describedBy} must have non-empty text");
            }
        }
    }
}

// 3. Verify native YYYY-MM-DDTHH:mm datetime parsing and ICS generation
require_once BASE_PATH . '/lib/ICS/ICS.php';
$rawStart = '2026-12-16T14:30';
$rawEnd = '2026-12-16T16:00';
$tz = 'Europe/Berlin';
$tmpStart = new DateTime($rawStart, new DateTimeZone($tz));
$tmpEnd = new DateTime($rawEnd, new DateTimeZone($tz));
$displayStart = $tmpStart->format('Y-m-d H:i');
$displayEnd = $tmpEnd->format('Y-m-d H:i');
$tmpStart->setTimezone(new DateTimeZone('UTC'));
$tmpEnd->setTimezone(new DateTimeZone('UTC'));

assertTrue($displayStart === '2026-12-16 14:30', "Expected formatted display start '2026-12-16 14:30', got '{$displayStart}'");
assertTrue($displayEnd === '2026-12-16 16:00', "Expected formatted display end '2026-12-16 16:00', got '{$displayEnd}'");
assertTrue(strpos($displayStart, 'T') === false && strpos($displayEnd, 'T') === false, 'Formatted display timestamps must not contain raw T separator');

$ics = new ICS([
    'location' => 'Berlin',
    'description' => 'Accessibility review',
    'dtstart' => $tmpStart->format('Y-m-d H:i:s'),
    'dtend' => $tmpEnd->format('Y-m-d H:i:s'),
    'summary' => 'Team Sync',
    'url' => 'https://example.com/event',
]);
$icsText = $ics->to_string();
assertTrue(strpos($icsText, 'BEGIN:VEVENT') !== false, 'ICS output must contain BEGIN:VEVENT');
assertTrue(strpos($icsText, 'DTSTART:20261216T133000Z') !== false, "Expected UTC DTSTART:20261216T133000Z in ICS output, got:\n{$icsText}");
assertTrue(strpos($icsText, 'DTEND:20261216T150000Z') !== false, "Expected UTC DTEND:20261216T150000Z in ICS output, got:\n{$icsText}");

// Confirm StaticQrcode::eventQrcode formats displayStart/displayEnd cleanly
$staticQrcodeLib = file_get_contents(BASE_PATH . '/lib/StaticQrcode/StaticQrcode.php');
assertTrue(
    strpos($staticQrcodeLib, "\$displayStart = \$tmpStart->format('Y-m-d H:i');") !== false
    && strpos($staticQrcodeLib, "\$displayEnd = \$tmpEnd->format('Y-m-d H:i');") !== false,
    'StaticQrcode::eventQrcode must format displayStart and displayEnd without raw T separator'
);

// 4. Verify legacy picker assets and JS bindings are completely removed
$checkedFiles = [
    'includes/head.php',
    'includes/footer.php',
    'static_qrcode.php',
    'dynamic_qrcode.php',
    'dist/js/qr-preview.js',
];
$forbiddenPatterns = [
    'bootstrap-colorpicker',
    'daterangepicker',
    '.colorpicker(',
    'colorpickerChange',
];
foreach ($checkedFiles as $relPath) {
    $content = file_get_contents(BASE_PATH . '/' . $relPath);
    foreach ($forbiddenPatterns as $pattern) {
        assertTrue(
            strpos($content, $pattern) === false,
            "Found forbidden legacy picker reference '{$pattern}' in src/{$relPath}"
        );
    }
}

finishDeferredTests('PASS: All native HTML5 color and datetime-local control assertions passed.');
