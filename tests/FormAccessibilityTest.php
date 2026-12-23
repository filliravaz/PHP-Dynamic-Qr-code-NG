<?php
/**
 * Accessibility regression tests for shared PHP form helpers, static/dynamic QR forms,
 * password change error handling, and inline logo validation markup.
 *
 * Covers WCAG 2.2 SC 1.3.1, SC 3.3.1, SC 3.3.2, SC 4.1.2, SC 4.1.3.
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
        return 'test_csrf_token_a11y';
    }
}

if (!class_exists('Users')) {
    class Users
    {
        public function getAllUsers(): array
        {
            return [
                ['id' => 1, 'username' => 'superadmin'],
                ['id' => 2, 'username' => 'alice'],
            ];
        }
    }
}

require_once BASE_PATH . '/helpers/helpers.php';

$failures = [];
$assert = function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$loadDom = function (string $html): DOMXPath {
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($dom);
};

// 1. Helper unit tests: renderRequiredFieldsLegend()
$legendHtml = renderRequiredFieldsLegend();
$assert(strpos($legendHtml, '<span aria-hidden="true">*</span>') !== false, 'renderRequiredFieldsLegend() must wrap * in aria-hidden="true"');
$assert(strpos($legendHtml, 'are required.') !== false, 'renderRequiredFieldsLegend() must explain required fields');

// 2. Helper unit tests: renderFormLabel()
$plainLabel = renderFormLabel('email', 'Email');
$assert($plainLabel === '<label for="email">Email</label>', 'renderFormLabel() default output mismatch: ' . $plainLabel);

$reqLabel = renderFormLabel('email', 'Email', 'font-weight-bold', false, true);
$assert(
    $reqLabel === '<label class="font-weight-bold" for="email">Email <span aria-hidden="true">*</span></label>',
    'renderFormLabel() required output mismatch: ' . $reqLabel
);

// 3. Helper unit tests: renderOwnerSelect()
$ownerUsers = [
    ['id' => 1, 'username' => 'superadmin'],
    ['id' => 2, 'username' => 'alice'],
];
$optionalOwnerHtml = renderOwnerSelect([
    'is_super' => true,
    'users' => $ownerUsers,
    'id' => 'id_owner',
]);
$xpOwnerOpt = $loadDom($optionalOwnerHtml);
$ownerOptLabel = $xpOwnerOpt->query('//label[@for="id_owner"]')->item(0);
$ownerOptSelect = $xpOwnerOpt->query('//select[@id="id_owner"]')->item(0);
$assert($ownerOptLabel !== null && trim($ownerOptLabel->textContent) === 'Owner', 'renderOwnerSelect() default label must be "Owner" without *');
$assert($ownerOptSelect !== null && !$ownerOptSelect->hasAttribute('required'), 'renderOwnerSelect() default select must not be required');

$requiredOwnerHtml = renderOwnerSelect([
    'is_super' => true,
    'users' => $ownerUsers,
    'id' => 'id_owner_req',
    'required' => true,
]);
$xpOwnerReq = $loadDom($requiredOwnerHtml);
$ownerReqLabel = $xpOwnerReq->query('//label[@for="id_owner_req"]')->item(0);
$ownerReqSelect = $xpOwnerReq->query('//select[@id="id_owner_req"]')->item(0);
$assert($ownerReqLabel !== null && $xpOwnerReq->query('.//span[@aria-hidden="true" and text()="*"]', $ownerReqLabel)->length === 1, 'renderOwnerSelect(required=true) must render aria-hidden *');
$assert($ownerReqSelect !== null && $ownerReqSelect->hasAttribute('required') && $ownerReqSelect->getAttribute('aria-required') === 'true', 'renderOwnerSelect(required=true) must set required and aria-required="true"');

// 4. Helper unit tests: per-field server error helpers
$fieldErrors = ['new_password' => 'New password must be at least 8 characters long.'];
$assert(renderFieldValidationAttrs('current_password', $fieldErrors) === '', 'Valid field should have no validation ARIA attrs');
$newPwAttrs = renderFieldValidationAttrs('new_password', $fieldErrors);
$assert(strpos($newPwAttrs, 'aria-invalid="true"') !== false, 'Failing field must have aria-invalid="true"');
$assert(strpos($newPwAttrs, 'aria-describedby="new_password-error"') !== false, 'Failing field must link aria-describedby to new_password-error');
$assert(renderFieldErrorFeedback('current_password', $fieldErrors) === '', 'Valid field should render no inline feedback');
$newPwFeedback = renderFieldErrorFeedback('new_password', $fieldErrors);
$assert(strpos($newPwFeedback, 'id="new_password-error"') !== false && strpos($newPwFeedback, 'invalid-feedback d-block') !== false, 'Failing field feedback must have deterministic id and invalid-feedback d-block');

$summaryHtml = renderErrorSummaryAlert([], $fieldErrors, ['new_password' => 'New Password']);
$xpSummary = $loadDom($summaryHtml);
$summaryAlert = $xpSummary->query('//div[@role="alert"]')->item(0);
$summaryLink = $xpSummary->query('//div[@role="alert"]//a[@href="#new_password"]')->item(0);
$assert($summaryAlert !== null, 'renderErrorSummaryAlert() must render role="alert"');
$assert($summaryLink !== null && strpos($summaryLink->textContent, 'New Password: New password must be at least 8 characters long.') !== false, 'renderErrorSummaryAlert() must render jump link to #new_password');

// 5. Render form_static_add.php and verify all 47 starred controls across 22 templates
$_SESSION = ['type' => 'super', 'user_id' => 1];
$allUsers = $ownerUsers;
ob_start();
include BASE_PATH . '/forms/form_static_add.php';
$staticAddHtml = ob_get_clean();
$xpStaticAdd = $loadDom($staticAddHtml);

$assert($xpStaticAdd->query('//div[@id="static-form-error-summary" and @role="alert"]')->length === 1, 'form_static_add.php must mount persistent #static-form-error-summary live region');
$assert(strpos($staticAddHtml, 'Fields marked with <span aria-hidden="true">*</span>') !== false, 'form_static_add.php must render required-fields legend');
$assert($xpStaticAdd->query('//div[contains(@class, "logo-file-error") and @role="alert"]')->length === 1, 'qrcode_options.php must mount persistent .logo-file-error[role="alert"]');

// Verify all 47 starred required controls across all 22 static QR partials (initial #text pane + 21 lazy-loaded partials)
$staticPartials = glob(BASE_PATH . '/forms/static/*.php');
sort($staticPartials);
$assert(count($staticPartials) === 22, 'Expected 22 static QR partial templates, found ' . count($staticPartials));
$starredCount = 0;
foreach ($staticPartials as $partialFile) {
    $paneId = basename($partialFile, '.php');
    ob_start();
    include $partialFile;
    $partialHtml = ob_get_clean();
    $xpPartial = $loadDom($partialHtml);
    $labels = $xpPartial->query('//label');
    foreach ($labels as $lbl) {
        if (strpos($lbl->textContent, '*') !== false) {
            $starredCount++;
            $for = $lbl->getAttribute('for');
            $ctrl = $xpPartial->query('//*[@id="' . $for . '"]')->item(0);
            $assert($ctrl !== null, "Static pane #{$paneId}: label for '{$for}' has no matching control");
            if ($ctrl !== null) {
                $assert($ctrl->hasAttribute('required'), "Static pane #{$paneId}: #{$for} is missing required attribute");
                $assert($ctrl->getAttribute('aria-required') === 'true', "Static pane #{$paneId}: #{$for} is missing aria-required=\"true\"");
            }
            $hiddenStar = $xpPartial->query('.//span[@aria-hidden="true" and text()="*"]', $lbl);
            $assert($hiddenStar->length === 1, "Static pane #{$paneId}: label for #{$for} must wrap * in aria-hidden span");
        }
    }
}
$assert($starredCount === 47, "Expected 47 required controls across static QR templates, found {$starredCount}");

// Verify Owner select in form_static_add.php has no '*'
$staticOwnerLabels = $xpStaticAdd->query('//select[@name="id_owner"]/preceding-sibling::label');
$assert($staticOwnerLabels->length === 1 && trim($staticOwnerLabels->item(0)->textContent) === 'Owner', 'Owner select in form_static_add.php must not show *');

// 6. Render form_dynamic_add.php
ob_start();
include BASE_PATH . '/forms/form_dynamic_add.php';
$dynamicAddHtml = ob_get_clean();
$xpDynamicAdd = $loadDom($dynamicAddHtml);

$assert($xpDynamicAdd->query('//div[@id="dynamic-form-error-summary" and @role="alert"]')->length === 1, 'form_dynamic_add.php must mount persistent #dynamic-form-error-summary live region');
$assert(strpos($dynamicAddHtml, 'Fields marked with <span aria-hidden="true">*</span>') !== false, 'form_dynamic_add.php must render required-fields legend');
$filenameInput = $xpDynamicAdd->query('//input[@id="filename"]')->item(0);
$assert($filenameInput !== null, 'form_dynamic_add.php must render #filename');
if ($filenameInput !== null) {
    $classes = preg_split('/\s+/', trim($filenameInput->getAttribute('class')));
    $assert(!in_array('error', $classes, true), 'form_dynamic_add.php #filename must not have hardcoded "error" class');
    $assert($filenameInput->hasAttribute('required') && $filenameInput->getAttribute('aria-required') === 'true', 'form_dynamic_add.php #filename must have required and aria-required="true"');
}
$dynOwnerLabel = $xpDynamicAdd->query('//label[@for="id_owner"]')->item(0);
$assert($dynOwnerLabel !== null && trim($dynOwnerLabel->textContent) === 'Owner', 'Owner select in form_dynamic_add.php must not show *');

// 7. Render form_dynamic_edit.php and form_static_edit.php
$edit = true;
$dynamic_qrcode = ['id' => 1, 'identifier' => 'abc', 'filename' => 'test', 'link' => 'https://example.com', 'state' => 'enable', 'id_owner' => 1];
ob_start();
include BASE_PATH . '/forms/form_dynamic_edit.php';
$dynamicEditHtml = ob_get_clean();
$assert(strpos($dynamicEditHtml, 'Fields marked with <span aria-hidden="true">*</span>') !== false, 'form_dynamic_edit.php must render required-fields legend');
$assert(strpos($dynamicEditHtml, 'id="dynamic-form-error-summary"') !== false, 'form_dynamic_edit.php must mount live alert container');

$static_qrcode = ['id' => 1, 'filename' => 'test', 'id_owner' => 1];
ob_start();
include BASE_PATH . '/forms/form_static_edit.php';
$staticEditHtml = ob_get_clean();
$assert(strpos($staticEditHtml, 'Fields marked with <span aria-hidden="true">*</span>') !== false, 'form_static_edit.php must render required-fields legend');
$assert(strpos($staticEditHtml, 'id="static-form-error-summary"') !== false, 'form_static_edit.php must mount live alert container');

// 8. Verify zero alert() calls in qr-preview.js
$qrPreviewJs = file_get_contents(BASE_PATH . '/dist/js/qr-preview.js');
$assert(preg_match('/\b(window\.)?alert\s*\(/', (string)$qrPreviewJs) === 0, 'src/dist/js/qr-preview.js must not contain window.alert() or alert() calls');

if (count($failures) > 0) {
    fwrite(STDERR, 'FAILED (' . count($failures) . " assertion failures):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo "PASS: All form accessibility assertions passed (helpers, 47 static controls, dynamic/static forms, owner select, logo alert check).\n";
