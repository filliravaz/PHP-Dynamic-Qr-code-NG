<?php
/**
 * Regression & contract tests for PRG Form Input Preservation & Field-Level Error Recovery.
 *
 * Run: php tests/FormRecoveryPrgTest.php
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('BASE_PATH', realpath(__DIR__ . '/../src'));
$tmpSessionDir = sys_get_temp_dir() . '/qr_prg_test_' . bin2hex(random_bytes(4));
mkdir($tmpSessionDir, 0700, true);
ini_set('session.save_path', $tmpSessionDir);
session_id('prgtest' . bin2hex(random_bytes(6)));

require_once BASE_PATH . '/helpers/helpers.php';

$passed = 0;
$failed = 0;
$failures = [];

function assertTrue(bool $cond, string $message): void {
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        $failures[] = $message;
        echo "  [FAIL] {$message}\n";
    }
}

function assertSame($expected, $actual, string $message): void {
    assertTrue($expected === $actual, $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}

function assertContains(string $needle, string $haystack, string $message): void {
    assertTrue(strpos($haystack, $needle) !== false, $message . " (missing: {$needle})");
}

function assertNotContains(string $needle, string $haystack, string $message): void {
    assertTrue(strpos($haystack, $needle) === false, $message . " (unexpected: {$needle})");
}

echo "=== Part 1: sanitizeFormRecoveryInput() ===\n";
$sanitized = sanitizeFormRecoveryInput([
    'full_name' => 'Jane Doe',
    'email' => 'jane@example.com',
    'password' => 'SuperSecret123!',
    'wifi_password' => 'MyWifiPass!',
    'ConfirmPassword' => 'AnotherSecret',
    'csrf_token' => 'abcdef123456',
    'CSRF_FIELD' => 'xyz',
    'MAX_FILE_SIZE' => '5242880',
    'max_file_size' => '5242880',
    'logo_file' => 'binary_stub',
    'nested' => ['a', 'b'],
    'obj' => new stdClass(),
    'count' => 42,
    'huge' => str_repeat('A', 20000),
]);

assertSame('Jane Doe', $sanitized['full_name'] ?? null, 'Preserves regular string input');
assertSame('jane@example.com', $sanitized['email'] ?? null, 'Preserves email input');
assertSame('42', $sanitized['count'] ?? null, 'Normalizes scalar int to string');
assertTrue(!array_key_exists('password', $sanitized), 'Strips password key');
assertTrue(!array_key_exists('wifi_password', $sanitized), 'Strips wifi_password key');
assertTrue(!array_key_exists('ConfirmPassword', $sanitized), 'Strips case-insensitive password key');
assertTrue(!array_key_exists('csrf_token', $sanitized), 'Strips csrf_token key');
assertTrue(!array_key_exists('CSRF_FIELD', $sanitized), 'Strips case-insensitive CSRF key');
assertTrue(!array_key_exists('MAX_FILE_SIZE', $sanitized), 'Strips MAX_FILE_SIZE');
assertTrue(!array_key_exists('max_file_size', $sanitized), 'Strips max_file_size');
assertTrue(!array_key_exists('logo_file', $sanitized), 'Strips logo_file');
assertTrue(!array_key_exists('nested', $sanitized), 'Strips array values');
assertTrue(!array_key_exists('obj', $sanitized), 'Strips object values');
assertTrue(isset($sanitized['huge']) && strlen($sanitized['huge']) <= 16384, 'Caps overly long string values at 16KB');

echo "\n=== Part 2: One-time PRG Session Lifecycle ===\n";

// Simulate uploaded file present so logo_reattach_notice auto-detects
$_FILES['logo_file'] = [
    'name' => 'brand.png',
    'type' => 'image/png',
    'tmp_name' => '/tmp/fake',
    'error' => UPLOAD_ERR_OK,
    'size' => 12345,
];

flashFormRecovery(
    'static_add',
    [
        'full_name' => 'Jane Doe',
        'password' => 'should_be_stripped',
        'csrf_token' => 'should_be_stripped',
        'foreground' => '#1d4ed8',
    ],
    ['phone' => 'Please enter a valid phone number.'],
    'vcard',
    null
);
assertSame(PHP_SESSION_NONE, session_status(), 'flashFormRecovery() releases session lock immediately');

$consumed = consumeFormRecovery('static_add');
assertSame(PHP_SESSION_NONE, session_status(), 'consumeFormRecovery() releases session lock immediately');
assertSame('vcard', $consumed['active_tab'], 'Restores active_tab');
assertSame('Jane Doe', $consumed['old_input']['full_name'] ?? null, 'Restores old_input full_name');
assertSame('#1d4ed8', $consumed['old_input']['foreground'] ?? null, 'Restores old_input foreground');
assertTrue(!array_key_exists('password', $consumed['old_input']), 'Never persists password in session');
assertTrue(!array_key_exists('csrf_token', $consumed['old_input']), 'Never persists csrf_token in session');
assertSame('Please enter a valid phone number.', $consumed['field_errors']['phone'] ?? null, 'Restores field_errors');
assertTrue($consumed['logo_reattach_notice'] === true, 'Auto-sets logo_reattach_notice when $_FILES[logo_file] was attached');

// Second consume must be empty (refresh does not replay stale errors)
$secondConsume = consumeFormRecovery('static_add');
assertSame([], $secondConsume['old_input'], 'Second consume returns empty old_input');
assertSame([], $secondConsume['field_errors'], 'Second consume returns empty field_errors');
assertSame(null, $secondConsume['active_tab'], 'Second consume returns null active_tab');
assertTrue($secondConsume['logo_reattach_notice'] === false, 'Second consume clears logo_reattach_notice');

// Explicit logo_file error should suppress duplicate logo_reattach_notice
flashFormRecovery(
    'static_add',
    ['text' => 'Hello'],
    ['logo_file' => 'The selected logo must be a PNG, JPG, or WebP image.'],
    'text'
);
$logoErrConsumed = consumeFormRecovery('static_add');
assertTrue($logoErrConsumed['logo_reattach_notice'] === false, 'Suppresses duplicate logo_reattach_notice when explicit logo_file error exists');
unset($_FILES['logo_file']);

echo "\n=== Part 3: form_static_add.php PRG Recovery Rendering (Vcard 4.0) ===\n";
setActiveFormRecovery([
    'old_input' => [
        'full_name' => 'Jane Doe',
        'email' => 'jane.doe@acme.example',
        'company' => 'Acme Labs',
        'phone' => 'invalid-phone',
        'foreground' => '#1d4ed8',
        'background' => '#ffffff',
        'preset_logo' => 'linkedin',
        'logo_scale' => '25',
        'filename' => 'Jane_Doe_Vcard',
        'format' => 'svg',
    ],
    'field_errors' => [
        'phone' => 'Please enter a valid phone number (e.g., +1 555 010 9999).',
    ],
    'active_tab' => 'vcard',
    'general_error' => null,
    'logo_reattach_notice' => true,
]);

$activeStaticType = 'vcard';
$edit = false;
$qrCode = null;
ob_start();
include BASE_PATH . '/forms/form_static_add.php';
$vcardHtml = ob_get_clean();

assertContains('action="static_qrcode.php?type=vcard"', $vcardHtml, 'Form action targets active vcard tab');
assertContains('Please fix 2 issues before generating your QR code', $vcardHtml, 'Top dismissible alert shows exact issue count heading');
assertContains('Please enter a valid phone number (e.g., +1 555 010 9999).', $vcardHtml, 'Top alert & inline feedback include phone error');
assertContains(getFormLogoReattachNoticeText(), $vcardHtml, 'Top alert & inline logo error include logo re-attach notice');
assertContains('id="tab-vcard"', $vcardHtml, 'Vcard tab exists');
assertContains('id="vcard" role="tabpanel" aria-labelledby="tab-vcard" data-loaded="true"', $vcardHtml, 'Vcard pane is active and pre-loaded');
assertContains('value="Jane Doe"', $vcardHtml, 'Preserves full_name value');
assertContains('value="jane.doe@acme.example"', $vcardHtml, 'Preserves email value');
assertContains('value="Acme Labs"', $vcardHtml, 'Preserves company value');
assertContains('value="invalid-phone"', $vcardHtml, 'Preserves submitted phone value for correction');
assertContains('value="#1d4ed8"', $vcardHtml, 'Preserves foreground hex color');
assertContains('name="preset_logo" class="input-preset-logo" value="linkedin"', $vcardHtml, 'Preserves preset_logo hidden input');
assertContains('data-preset="linkedin" aria-pressed="true"', $vcardHtml, 'Marks restored preset emblem button active');
assertContains('value="Jane_Doe_Vcard"', $vcardHtml, 'Preserves filename');
assertContains('<option value="svg" selected>SVG</option>', $vcardHtml, 'Preserves format selection');
assertContains('class="invalid-feedback d-block logo-file-error" role="alert" aria-live="polite">' . getFormLogoReattachNoticeText(), $vcardHtml, 'Mounts and populates persistent inline logo error container');

// Verify DOM accessibility attributes on phone field
libxml_use_internal_errors(true);
$dom = new DOMDocument();
$dom->loadHTML('<?xml encoding="utf-8" ?>' . $vcardHtml);
$xpath = new DOMXPath($dom);
$phoneInput = $xpath->query('//input[@name="phone"]')->item(0);
assertTrue($phoneInput instanceof DOMElement, 'Vcard phone input rendered');
assertContains('is-invalid', (string)$phoneInput->getAttribute('class'), 'Phone input has is-invalid class');
assertSame('true', $phoneInput->getAttribute('aria-invalid'), 'Phone input has aria-invalid="true"');
assertTrue($phoneInput->getAttribute('aria-describedby') !== '', 'Phone input has aria-describedby wired to inline error');

$logoInput = $xpath->query('//input[@name="logo_file"]')->item(0);
assertTrue($logoInput instanceof DOMElement, 'Logo file input rendered');
assertContains('is-invalid', (string)$logoInput->getAttribute('class'), 'Logo file input has is-invalid class on re-attach notice');
assertTrue($logoInput->getAttribute('data-error-target') !== '', 'Logo file input has data-error-target');

echo "\n=== Part 4: Dynamic, Static Edit, and User Forms PRG Recovery ===\n";
// Dynamic Add
setActiveFormRecovery([
    'old_input' => [
        'link' => 'not-a-valid-url',
        'filename' => 'Promo_Flyer_2026',
        'format' => 'webp',
        'foreground' => '#0f766e',
    ],
    'field_errors' => [
        'link' => 'Please enter a valid http:// or https:// destination URL.',
    ],
    'active_tab' => null,
    'general_error' => null,
    'logo_reattach_notice' => false,
]);
ob_start();
include BASE_PATH . '/forms/form_dynamic_add.php';
$dynAddHtml = ob_get_clean();
assertContains('Please fix 1 issue before generating your QR code', $dynAddHtml, 'Dynamic add renders top recovery alert');
assertContains('value="not-a-valid-url"', $dynAddHtml, 'Dynamic add preserves link value');
assertContains('value="Promo_Flyer_2026"', $dynAddHtml, 'Dynamic add preserves filename');
assertContains('<option value="webp" selected>WebP</option>', $dynAddHtml, 'Dynamic add preserves format');
assertContains('Please enter a valid http:// or https:// destination URL.', $dynAddHtml, 'Dynamic add renders inline link error');

// Static Edit
setActiveFormRecovery([
    'old_input' => ['filename' => 'Bad/Name'],
    'field_errors' => ['filename' => 'Filename cannot be empty.'],
    'active_tab' => null,
    'general_error' => null,
    'logo_reattach_notice' => false,
]);
$edit = true;
$static_qrcode = ['id' => 1, 'filename' => 'Original_Name', 'id_owner' => 1];
$_SESSION['type'] = 'admin';
ob_start();
include BASE_PATH . '/forms/form_static_edit.php';
$staticEditHtml = ob_get_clean();
assertContains('Please fix 1 issue before saving your changes', $staticEditHtml, 'Static edit renders top recovery alert');
assertContains('value="Bad/Name"', $staticEditHtml, 'Static edit preserves submitted filename over DB value');
assertContains('Filename cannot be empty.', $staticEditHtml, 'Static edit renders inline filename error');

// User Add/Edit (must never restore password)
setActiveFormRecovery([
    'old_input' => [
        'username' => 'existing_user',
        'type' => 'admin',
        'password' => 'MUST_NOT_APPEAR',
    ],
    'field_errors' => [
        'username' => 'Username already exists. Please choose another.',
    ],
    'active_tab' => null,
    'general_error' => null,
    'logo_reattach_notice' => false,
]);
$edit = false;
$admin_account = ['username' => '', 'type' => ''];
ob_start();
include BASE_PATH . '/forms/form_users.php';
$userFormHtml = ob_get_clean();
assertContains('Please fix 1 issue before creating the user', $userFormHtml, 'User form renders top recovery alert');
assertContains('value="existing_user"', $userFormHtml, 'User form preserves username');
assertNotContains('MUST_NOT_APPEAR', $userFormHtml, 'User form never renders password value');
assertContains('Username already exists. Please choose another.', $userFormHtml, 'User form renders inline username error');

// WiFi & Meeting partials must never restore password
setActiveFormRecovery([
    'old_input' => [
        'ssid' => 'Office_5G',
        'encryption' => 'WEP',
        'password' => 'SECRET_WIFI_PASS',
        'meeting_id' => '999 888 7777',
    ],
    'field_errors' => ['ssid' => 'SSID is required.'],
    'active_tab' => 'wifi',
    'general_error' => null,
    'logo_reattach_notice' => false,
]);
ob_start();
include BASE_PATH . '/forms/static/wifi.php';
$wifiHtml = ob_get_clean();
assertContains('value="Office_5G"', $wifiHtml, 'WiFi partial preserves SSID');
assertContains('<option value="WEP" selected>WEP</option>', $wifiHtml, 'WiFi partial preserves encryption');
assertNotContains('SECRET_WIFI_PASS', $wifiHtml, 'WiFi partial never restores password');

ob_start();
include BASE_PATH . '/forms/static/meeting.php';
$meetingHtml = ob_get_clean();
assertContains('value="999 888 7777"', $meetingHtml, 'Meeting partial preserves meeting_id');
assertNotContains('SECRET_WIFI_PASS', $meetingHtml, 'Meeting partial never restores passcode');

resetActiveFormRecovery();

echo "\n=== Part 5: Safe Plain-Language Error Mapping in Qrcode-endroid.php ===\n";
$endroidSource = file_get_contents(BASE_PATH . '/lib/Qrcode/Qrcode-endroid.php');
assertContains('mapGenerationThrowableToUserMessage', $endroidSource, 'Qrcode-endroid.php defines mapGenerationThrowableToUserMessage');
assertContains('error_log(', $endroidSource, 'Qrcode-endroid.php logs raw exceptions to server error_log');
assertNotContains("->failure('Error generating QR code: ' . \$e->getMessage())", $endroidSource, 'Qrcode-endroid.php never echoes raw $e->getMessage() to user');

$qrcodeSource = file_get_contents(BASE_PATH . '/lib/Qrcode/Qrcode.php');
assertContains('flashFormRecovery(', $qrcodeSource, 'Qrcode.php uses flashFormRecovery on form-context failure');
assertContains('error_log(', $qrcodeSource, 'Qrcode.php logs raw exceptions to server error_log');

echo "\n=== Part 6: Listing-Page Error Redirects Preserved ===\n";
$staticLibSource = file_get_contents(BASE_PATH . '/lib/StaticQrcode/StaticQrcode.php');
assertContains("header('Location: static_qrcodes.php');", $staticLibSource, 'StaticQrcode.php keeps listing-page redirects for delete/auth errors');
assertContains('failureToForm(', $staticLibSource, 'StaticQrcode.php routes validation failures through failureToForm()');

$dynamicLibSource = file_get_contents(BASE_PATH . '/lib/DynamicQrcode/DynamicQrcode.php');
assertContains("header('Location: dynamic_qrcodes.php');", $dynamicLibSource, 'DynamicQrcode.php keeps listing-page redirects for delete/auth errors');
assertContains('failureToForm(', $dynamicLibSource, 'DynamicQrcode.php routes validation failures through failureToForm()');

$usersLibSource = file_get_contents(BASE_PATH . '/lib/Users/Users.php');
assertContains("header('Location: users.php');", $usersLibSource, 'Users.php keeps listing-page redirects for delete/auth errors');
assertContains('failureToForm(', $usersLibSource, 'Users.php routes validation failures through failureToForm()');

// Cleanup temp session dir
foreach (glob($tmpSessionDir . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmpSessionDir);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
if ($failed > 0) {
    fwrite(STDERR, "FAILURES:\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "ALL TESTS PASSED: FormRecoveryPrgTest.php\n";
