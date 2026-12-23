<?php
/**
 * Regression test for the declarative PHP page asset registry.
 *
 * Verifies that src/includes/assets.php, src/includes/head.php, and
 * src/includes/footer.php:
 * - Register only the active core and validation bundles (no colorpicker/moment/daterangepicker)
 * - Emit only core assets when $pageAssets is omitted (non-form pages & login.php)
 * - Emit core + validation assets on dynamic_qrcode.php and static_qrcode.php
 * - Handle duplicate, empty, unknown, and removed bundle names cleanly
 * - Never emit removed global assets (ionicons.min.css, OverlayScrollbars.css,
 *   OverlayScrollbars.js, additional-methods.min.js, legacy picker plugins)
 * - Preserve ?v=... cache-busting on dist/js/custom.js and zero inline scripts/styles
 * - Reference only existing, non-empty local asset files on disk
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers/test_harness.php';

testHarnessInit('deferred');
$srcDir = bootstrapTestBasePath();
startPhpErrorCapture();

/**
 * Render head.php and optionally footer.php in an isolated scope and extract
 * emitted <link rel="stylesheet"> hrefs and <script> elements.
 *
 * @param string           $srcDir
 * @param array|null       $pageAssets   Null simulates an omitted $pageAssets variable.
 * @param bool             $includeFooter
 * @return array{styles: list<string>, scripts: list<string>, inlineScripts: int, inlineStyles: int}
 */
$renderLayout = static function (string $srcDir, ?array $pageAssets, bool $includeFooter = true): array {
    $renderHead = static function (string $headPath, ?array $assets): string {
        $pageTitle = 'Asset Registry Test';
        if ($assets !== null) {
            $pageAssets = $assets;
        }
        ob_start();
        include $headPath;
        return (string)ob_get_clean();
    };

    $renderFooter = static function (string $footerPath, ?array $assets): string {
        if ($assets !== null) {
            $pageAssets = $assets;
        }
        ob_start();
        include $footerPath;
        return (string)ob_get_clean();
    };

    $headHtml = $renderHead($srcDir . '/includes/head.php', $pageAssets);
    $footerHtml = $includeFooter ? $renderFooter($srcDir . '/includes/footer.php', $pageAssets) : '';
    $docHtml = "<!DOCTYPE html><html><head>{$headHtml}</head><body><div>{$footerHtml}</body></html>";

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $docHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);

    $styles = [];
    foreach ($xpath->query('//head/link[@rel="stylesheet"]') as $node) {
        $styles[] = $node->getAttribute('href');
    }

    $scripts = [];
    $inlineScripts = 0;
    foreach ($xpath->query('//script') as $node) {
        if ($node->hasAttribute('src')) {
            $scripts[] = $node->getAttribute('src');
        } else {
            $inlineScripts++;
        }
    }

    $inlineStyles = $xpath->query('//style')->length;

    return [
        'styles' => $styles,
        'scripts' => $scripts,
        'inlineScripts' => $inlineScripts,
        'inlineStyles' => $inlineStyles,
    ];
};

/**
 * Sum on-disk byte sizes for all local (non-http/https) asset URLs.
 *
 * @param string       $srcDir
 * @param list<string> $urls
 * @return int
 */
$sumLocalBytes = static function (string $srcDir, array $urls): int {
    $total = 0;
    foreach ($urls as $url) {
        if (preg_match('/^https?:\/\//i', $url)) {
            continue;
        }
        $path = parse_url($url, PHP_URL_PATH);
        $fullPath = $srcDir . '/' . ltrim((string)$path, '/');
        $exists = is_file($fullPath);
        assertTrue($exists, "Referenced local asset does not exist: {$fullPath}");
        if ($exists) {
            $total += (int)filesize($fullPath);
        }
    }
    return $total;
};

// Expected core lists
$expectedCoreStyles = [
    'plugins/fontawesome-free/css/all.min.css',
    'dist/css/alt/adminlte.core.min.css',
    'dist/css/alt/adminlte.components.min.css',
    'https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700',
    'dist/css/custom.css',
];

$expectedCoreScripts = [
    'plugins/jquery/jquery.min.js',
    'plugins/bootstrap/js/bootstrap.bundle.min.js',
    'dist/js/adminlte.min.js',
    'dist/js/custom.js?v=2.3.0',
];

// Removed/optional global assets that must never appear in default output
$forbiddenDefaultAssets = [
    'dist/css/adminlte.min.css',
    'adminlte.plugins.min.css',
    'adminlte.extra-components.min.css',
    'adminlte.pages.min.css',
    'ionicons.min.css',
    'OverlayScrollbars.css',
    'OverlayScrollbars.js',
    'additional-methods.min.js',
    'bootstrap-colorpicker.min.css',
    'bootstrap-colorpicker.min.js',
    'daterangepicker.css',
    'daterangepicker.js',
    'jquery.validate.min.js',
    'moment.min.js',
];

$insertBeforeCustomCss = static function (array $coreStyles, array $extraStyles): array {
    $customIdx = array_search('dist/css/custom.css', $coreStyles, true);
    if ($customIdx === false) {
        return array_merge($coreStyles, $extraStyles);
    }
    return array_merge(
        array_slice($coreStyles, 0, $customIdx),
        $extraStyles,
        array_slice($coreStyles, $customIdx)
    );
};

// 1. Default profile (omitted $pageAssets: 4 core-only CRUD/user pages)
$defaultProfile = $renderLayout($srcDir, null, true);
assertTrue($defaultProfile['styles'] === $expectedCoreStyles, 'Default styles mismatch: ' . implode(', ', $defaultProfile['styles']));
assertTrue($defaultProfile['scripts'] === $expectedCoreScripts, 'Default scripts mismatch: ' . implode(', ', $defaultProfile['scripts']));
assertTrue($defaultProfile['inlineScripts'] === 0, 'Expected 0 inline <script> tags in head.php/footer.php, got ' . $defaultProfile['inlineScripts']);
assertTrue($defaultProfile['inlineStyles'] === 0, 'Expected 0 inline <style> tags in head.php/footer.php, got ' . $defaultProfile['inlineStyles']);

$defaultCombined = array_merge($defaultProfile['styles'], $defaultProfile['scripts']);
foreach ($forbiddenDefaultAssets as $forbidden) {
    foreach ($defaultCombined as $asset) {
        assertTrue(strpos($asset, $forbidden) === false, "Forbidden asset '{$forbidden}' found in default output: {$asset}");
    }
}

// 2. Dashboard (['extra-components']) and auth pages (['auth-pages']: login.php, change_password.php)
$indexProfile = $renderLayout($srcDir, ['extra-components'], true);
assertTrue($indexProfile['styles'] === $insertBeforeCustomCss($expectedCoreStyles, ['dist/css/alt/adminlte.extra-components.min.css']), 'Dashboard styles mismatch: ' . implode(', ', $indexProfile['styles']));
assertTrue($indexProfile['scripts'] === $expectedCoreScripts, 'Dashboard scripts mismatch: ' . implode(', ', $indexProfile['scripts']));
$expectedAuthStyles = $insertBeforeCustomCss($expectedCoreStyles, ['dist/css/alt/adminlte.pages.min.css']);
$loginProfile = $renderLayout($srcDir, ['auth-pages'], false);
assertTrue($loginProfile['styles'] === $expectedAuthStyles, 'Login styles mismatch: ' . implode(', ', $loginProfile['styles']));
assertTrue($loginProfile['scripts'] === [], 'Expected 0 scripts for head-only login profile');
$changePasswordProfile = $renderLayout($srcDir, ['auth-pages'], true);
assertTrue($changePasswordProfile['styles'] === $expectedAuthStyles, 'Change password styles mismatch: ' . implode(', ', $changePasswordProfile['styles']));

// 3. Registry contents: only active 'core' and 'validation' bundles are registered
require_once $srcDir . '/includes/assets.php';
$registry = getPageAssetRegistry();
$registryKeys = array_keys($registry);
sort($registryKeys);
assertTrue(
    $registryKeys === ['auth-pages', 'core', 'extra-components', 'validation'],
    'Expected getPageAssetRegistry() to contain only auth-pages, core, extra-components and validation, got: ' . implode(', ', array_keys($registry))
);
foreach (['colorpicker', 'moment', 'daterangepicker'] as $removedBundle) {
    assertTrue(!isset($registry[$removedBundle]), "Removed bundle '{$removedBundle}' must no longer be registered");
}

// 4. Form profile (dynamic_qrcode.php & static_qrcode.php): ['validation']
$validationProfile = $renderLayout($srcDir, ['validation'], true);
$expectedValidationScripts = array_merge($expectedCoreScripts, [
    'plugins/jquery-validation/jquery.validate.min.js',
]);
assertTrue($validationProfile['styles'] === $expectedCoreStyles, 'Validation form styles mismatch: ' . implode(', ', $validationProfile['styles']));
assertTrue($validationProfile['scripts'] === $expectedValidationScripts, 'Validation form scripts mismatch: ' . implode(', ', $validationProfile['scripts']));

$jqueryIdx = array_search('plugins/jquery/jquery.min.js', $validationProfile['scripts'], true);
$bootstrapIdx = array_search('plugins/bootstrap/js/bootstrap.bundle.min.js', $validationProfile['scripts'], true);
$validateIdx = array_search('plugins/jquery-validation/jquery.validate.min.js', $validationProfile['scripts'], true);

assertTrue($jqueryIdx !== false && $bootstrapIdx !== false && $jqueryIdx < $bootstrapIdx, 'jquery.min.js must precede bootstrap.bundle.min.js');
assertTrue($validateIdx !== false && $validateIdx > $bootstrapIdx, 'validation bundle must emit after jquery.min.js and bootstrap.bundle.min.js');

// 5. Dependency auto-resolution, deduplication, and unknown/removed bundle handling
$dedupProfile = $renderLayout($srcDir, ['validation', 'validation', 'unknown_bundle', 'colorpicker', 'moment', 'daterangepicker', ''], true);
assertTrue($dedupProfile['styles'] === $expectedCoreStyles, 'Duplicate/unknown bundles should deduplicate cleanly for styles');
assertTrue($dedupProfile['scripts'] === $expectedValidationScripts, 'Duplicate/unknown bundles should deduplicate cleanly for scripts');

$removedOnlyProfile = $renderLayout($srcDir, ['colorpicker', 'moment', 'daterangepicker'], true);
assertTrue($removedOnlyProfile['styles'] === $expectedCoreStyles, 'Removed bundle names should fall back cleanly to core styles');
assertTrue($removedOnlyProfile['scripts'] === $expectedCoreScripts, 'Removed bundle names should fall back cleanly to core scripts');

// 6. Verify all local assets in active bundles exist on disk and are non-empty
$defaultLocalBytes = $sumLocalBytes($srcDir, array_merge($defaultProfile['styles'], $defaultProfile['scripts']));
$validationLocalBytes = $sumLocalBytes($srcDir, array_merge($validationProfile['styles'], $validationProfile['scripts']));
$loginLocalBytes = $sumLocalBytes($srcDir, $loginProfile['styles']);

assertTrue($defaultLocalBytes > 0, 'Expected positive total byte size for core local assets');
assertTrue($validationLocalBytes > $defaultLocalBytes, 'Expected validation profile local bytes to exceed core-only profile');
assertTrue($loginLocalBytes > 0, 'Expected positive total byte size for login local CSS assets');

// 8. Page template, custom.css parity, and CSP checks
$indexSource = (string)file_get_contents($srcDir . '/index.php');
$loginSource = (string)file_get_contents($srcDir . '/login.php');
$changePasswordSource = (string)file_get_contents($srcDir . '/change_password.php');
$dynamicSource = (string)file_get_contents($srcDir . '/dynamic_qrcode.php');
$staticSource = (string)file_get_contents($srcDir . '/static_qrcode.php');
$customCssSource = (string)file_get_contents($srcDir . '/dist/css/custom.css');
$configSource = (string)file_get_contents($srcDir . '/config/config.php');

assertTrue(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'validation\'\s*\]\s*;.*?includes\/head\.php/s', $dynamicSource) === 1,
    'src/dynamic_qrcode.php must declare $pageAssets = [\'validation\']; before including head.php'
);
assertTrue(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'validation\'\s*\]\s*;.*?includes\/head\.php/s', $staticSource) === 1,
    'src/static_qrcode.php must declare $pageAssets = [\'validation\']; before including head.php'
);

$coreOnlyPages = [
    'dynamic_qrcodes.php',
    'static_qrcodes.php',
    'users.php',
    'user.php',
];
foreach ($coreOnlyPages as $page) {
    $pageSource = (string)file_get_contents($srcDir . '/' . $page);
    assertTrue(strpos($pageSource, '$pageAssets') === false, "Core-only page src/{$page} should omit \$pageAssets");
    assertTrue(strpos($pageSource, 'ionicons.min.css') === false, "src/{$page} must not reference ionicons.min.css");
}

$allHtmlPagesAndIncludes = [
    'index.php',
    'dynamic_qrcodes.php',
    'static_qrcodes.php',
    'dynamic_qrcode.php',
    'static_qrcode.php',
    'users.php',
    'user.php',
    'change_password.php',
    'login.php',
    'includes/head.php',
    'includes/footer.php',
    'includes/assets.php',
];
foreach ($allHtmlPagesAndIncludes as $file) {
    $content = (string)file_get_contents($srcDir . '/' . $file);
    assertTrue(strpos($content, 'ionicons.min.css') === false, "src/{$file} must not reference ionicons.min.css");
}

assertTrue(strpos($configSource, 'code.ionicframework.com') === false, 'src/config/config.php should not allow unused code.ionicframework.com in CSP');
assertTrue(strpos($configSource, "script-src 'self' 'nonce-{\$cspNonce}'") !== false, 'src/config/config.php must preserve CSP script-src nonce directive');

$phpErrors = stopPhpErrorCapture();
assertTrue(count($phpErrors) === 0, 'Expected 0 PHP warnings/notices, got: ' . implode('; ', $phpErrors));

if (count($failures) > 0) {
    fwrite(STDERR, "FAILED (" . count($failures) . " assertion failures):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo sprintf(
    "PASS: All asset registry regression assertions passed (core: %d B, validation: %d B, login CSS: %d B).\n",
    $defaultLocalBytes,
    $validationLocalBytes,
    $loginLocalBytes
);
