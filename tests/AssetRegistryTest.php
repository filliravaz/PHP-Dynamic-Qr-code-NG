<?php
/**
 * Regression test for the declarative PHP page asset registry.
 *
 * Verifies that src/includes/assets.php, src/includes/head.php, and
 * src/includes/footer.php:
 * - Emit only core assets when $pageAssets is omitted (non-form pages & login.php)
 * - Emit validation + colorpicker assets on dynamic_qrcode.php
 * - Emit validation + colorpicker + daterangepicker (with moment before daterangepicker) on static_qrcode.php
 * - Never emit removed global assets (ionicons.min.css, OverlayScrollbars.css,
 *   OverlayScrollbars.js, additional-methods.min.js)
 * - Preserve ?v=... cache-busting on dist/js/custom.js and zero inline scripts/styles
 * - Meet exact before-and-after local byte reduction budgets across all page profiles
 */

declare(strict_types=1);

$repoRoot = dirname(__DIR__);
$srcDir = $repoRoot . '/src';

if (!defined('BASE_PATH')) {
    define('BASE_PATH', $srcDir);
}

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
$sumLocalBytes = static function (string $srcDir, array $urls) use ($assert): int {
    $total = 0;
    foreach ($urls as $url) {
        if (preg_match('/^https?:\/\//i', $url)) {
            continue;
        }
        $path = parse_url($url, PHP_URL_PATH);
        $fullPath = $srcDir . '/' . ltrim((string)$path, '/');
        $exists = is_file($fullPath);
        $assert($exists, "Referenced local asset does not exist: {$fullPath}");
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
$assert($defaultProfile['styles'] === $expectedCoreStyles, 'Default styles mismatch: ' . implode(', ', $defaultProfile['styles']));
$assert($defaultProfile['scripts'] === $expectedCoreScripts, 'Default scripts mismatch: ' . implode(', ', $defaultProfile['scripts']));
$assert($defaultProfile['inlineScripts'] === 0, 'Expected 0 inline <script> tags in head.php/footer.php, got ' . $defaultProfile['inlineScripts']);
$assert($defaultProfile['inlineStyles'] === 0, 'Expected 0 inline <style> tags in head.php/footer.php, got ' . $defaultProfile['inlineStyles']);

$defaultCombined = array_merge($defaultProfile['styles'], $defaultProfile['scripts']);
foreach ($forbiddenDefaultAssets as $forbidden) {
    foreach ($defaultCombined as $asset) {
        $assert(strpos($asset, $forbidden) === false, "Forbidden asset '{$forbidden}' found in default output: {$asset}");
    }
}

// 2. Dashboard profile (['extra-components'])
$indexProfile = $renderLayout($srcDir, ['extra-components'], true);
$expectedIndexStyles = $insertBeforeCustomCss($expectedCoreStyles, [
    'dist/css/alt/adminlte.extra-components.min.css',
]);
$assert($indexProfile['styles'] === $expectedIndexStyles, 'Dashboard styles mismatch: ' . implode(', ', $indexProfile['styles']));
$assert($indexProfile['scripts'] === $expectedCoreScripts, 'Dashboard scripts mismatch: ' . implode(', ', $indexProfile['scripts']));
$assert(end($indexProfile['styles']) === 'dist/css/custom.css', 'dist/css/custom.css must emit last on dashboard');

// 3. Auth page profiles (['auth-pages']): login.php (head only) and change_password.php (head + footer)
$expectedAuthStyles = $insertBeforeCustomCss($expectedCoreStyles, [
    'dist/css/alt/adminlte.pages.min.css',
]);
$loginProfile = $renderLayout($srcDir, ['auth-pages'], false);
$assert($loginProfile['styles'] === $expectedAuthStyles, 'Login styles mismatch: ' . implode(', ', $loginProfile['styles']));
$assert($loginProfile['scripts'] === [], 'Expected 0 scripts for head-only login profile');
$assert(end($loginProfile['styles']) === 'dist/css/custom.css', 'dist/css/custom.css must emit last on login.php');

$changePasswordProfile = $renderLayout($srcDir, ['auth-pages'], true);
$assert($changePasswordProfile['styles'] === $expectedAuthStyles, 'Change password styles mismatch: ' . implode(', ', $changePasswordProfile['styles']));
$assert($changePasswordProfile['scripts'] === $expectedCoreScripts, 'Change password scripts mismatch: ' . implode(', ', $changePasswordProfile['scripts']));

// 4. Dynamic QR form profile: ['validation', 'colorpicker']
$dynamicProfile = $renderLayout($srcDir, ['validation', 'colorpicker'], true);
$expectedDynamicStyles = $insertBeforeCustomCss($expectedCoreStyles, [
    'plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css',
]);
$expectedDynamicScripts = array_merge($expectedCoreScripts, [
    'plugins/jquery-validation/jquery.validate.min.js',
    'plugins/bootstrap-colorpicker/js/bootstrap-colorpicker.min.js',
]);
$assert($dynamicProfile['styles'] === $expectedDynamicStyles, 'Dynamic QR styles mismatch: ' . implode(', ', $dynamicProfile['styles']));
$assert($dynamicProfile['scripts'] === $expectedDynamicScripts, 'Dynamic QR scripts mismatch: ' . implode(', ', $dynamicProfile['scripts']));

// 5. Static QR form profile: ['validation', 'colorpicker', 'daterangepicker']
$staticProfile = $renderLayout($srcDir, ['validation', 'colorpicker', 'daterangepicker'], true);
$expectedStaticStyles = $insertBeforeCustomCss($expectedCoreStyles, [
    'plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css',
    'plugins/daterangepicker/daterangepicker.css',
]);
$expectedStaticScripts = array_merge($expectedDynamicScripts, [
    'plugins/moment/moment.min.js',
    'plugins/daterangepicker/daterangepicker.js',
]);
$assert($staticProfile['styles'] === $expectedStaticStyles, 'Static QR styles mismatch: ' . implode(', ', $staticProfile['styles']));
$assert($staticProfile['scripts'] === $expectedStaticScripts, 'Static QR scripts mismatch: ' . implode(', ', $staticProfile['scripts']));

$jqueryIdx = array_search('plugins/jquery/jquery.min.js', $staticProfile['scripts'], true);
$bootstrapIdx = array_search('plugins/bootstrap/js/bootstrap.bundle.min.js', $staticProfile['scripts'], true);
$validateIdx = array_search('plugins/jquery-validation/jquery.validate.min.js', $staticProfile['scripts'], true);
$colorpickerIdx = array_search('plugins/bootstrap-colorpicker/js/bootstrap-colorpicker.min.js', $staticProfile['scripts'], true);
$momentIdx = array_search('plugins/moment/moment.min.js', $staticProfile['scripts'], true);
$daterangeIdx = array_search('plugins/daterangepicker/daterangepicker.js', $staticProfile['scripts'], true);

$assert($jqueryIdx !== false && $bootstrapIdx !== false && $jqueryIdx < $bootstrapIdx, 'jquery.min.js must precede bootstrap.bundle.min.js');
$assert($validateIdx > $bootstrapIdx && $colorpickerIdx > $bootstrapIdx && $momentIdx > $bootstrapIdx && $daterangeIdx > $bootstrapIdx, 'All optional bundles must emit after jquery.min.js and bootstrap.bundle.min.js');
$assert($momentIdx !== false && $daterangeIdx !== false && $momentIdx < $daterangeIdx, 'moment.min.js must emit before daterangepicker.js');

// 6. Dependency auto-resolution & deduplication edge cases
$daterangeOnly = $renderLayout($srcDir, ['daterangepicker'], true);
$expectedDaterangeOnlyScripts = array_merge($expectedCoreScripts, [
    'plugins/moment/moment.min.js',
    'plugins/daterangepicker/daterangepicker.js',
]);
$assert($daterangeOnly['scripts'] === $expectedDaterangeOnlyScripts, 'daterangepicker bundle must auto-include core and moment.min.js before daterangepicker.js');

$dedupProfile = $renderLayout($srcDir, ['colorpicker', 'colorpicker', 'unknown_bundle', ''], true);
$assert($dedupProfile['styles'] === $expectedDynamicStyles, 'Duplicate/unknown bundles should deduplicate cleanly for styles');
$assert(
    $dedupProfile['scripts'] === array_merge($expectedCoreScripts, ['plugins/bootstrap-colorpicker/js/bootstrap-colorpicker.min.js']),
    'Duplicate/unknown bundles should deduplicate cleanly for scripts'
);

// 7. Exact before-and-after local asset byte budgets
$baselineHeadLocalAssets = [
    'plugins/fontawesome-free/css/all.min.css',
    'dist/css/adminlte.min.css',
    'plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css',
    'plugins/daterangepicker/daterangepicker.css',
    'plugins/overlayScrollbars/css/OverlayScrollbars.css',
    'dist/css/custom.css',
];
$baselineFooterLocalAssets = [
    'plugins/jquery/jquery.min.js',
    'plugins/bootstrap/js/bootstrap.bundle.min.js',
    'plugins/jquery-validation/jquery.validate.min.js',
    'plugins/jquery-validation/additional-methods.min.js',
    'dist/js/adminlte.min.js',
    'dist/js/custom.js',
    'plugins/bootstrap-colorpicker/js/bootstrap-colorpicker.min.js',
    'plugins/moment/moment.min.js',
    'plugins/daterangepicker/daterangepicker.js',
    'plugins/overlayScrollbars/js/OverlayScrollbars.js',
];

$sumAdminlteCssBytes = static function (string $srcDir, array $styles) use ($sumLocalBytes): int {
    $adminlteStyles = array_values(array_filter(
        $styles,
        static fn (string $url): bool => strpos($url, 'dist/css/adminlte') === 0 || strpos($url, 'dist/css/alt/adminlte.') === 0
    ));
    return $sumLocalBytes($srcDir, $adminlteStyles);
};

$monolithicAdminlteBytes = $sumLocalBytes($srcDir, ['dist/css/adminlte.min.css']);
$defaultAdminlteBytes = $sumAdminlteCssBytes($srcDir, $defaultProfile['styles']);
$indexAdminlteBytes = $sumAdminlteCssBytes($srcDir, $indexProfile['styles']);
$authAdminlteBytes = $sumAdminlteCssBytes($srcDir, $loginProfile['styles']);

$assert($monolithicAdminlteBytes === 1396747, "Expected monolithic adminlte.min.css = 1396747 B, got {$monolithicAdminlteBytes}");
$assert($defaultAdminlteBytes === 1073795, "Expected standard page AdminLTE CSS = 1073795 B, got {$defaultAdminlteBytes}");
$assert(($monolithicAdminlteBytes - $defaultAdminlteBytes) === 322952, 'Expected standard page AdminLTE CSS reduction = 322952 B, got ' . ($monolithicAdminlteBytes - $defaultAdminlteBytes));
$assert($indexAdminlteBytes === 1108142, "Expected index.php AdminLTE CSS = 1108142 B, got {$indexAdminlteBytes}");
$assert(($monolithicAdminlteBytes - $indexAdminlteBytes) === 288605, 'Expected index.php AdminLTE CSS reduction = 288605 B, got ' . ($monolithicAdminlteBytes - $indexAdminlteBytes));
$assert($authAdminlteBytes === 1090243, "Expected auth page AdminLTE CSS = 1090243 B, got {$authAdminlteBytes}");
$assert(($monolithicAdminlteBytes - $authAdminlteBytes) === 306504, 'Expected auth page AdminLTE CSS reduction = 306504 B, got ' . ($monolithicAdminlteBytes - $authAdminlteBytes));

$baselineHeadBytes = $sumLocalBytes($srcDir, $baselineHeadLocalAssets);
$baselineFooterBytes = $sumLocalBytes($srcDir, $baselineFooterLocalAssets);
$baselineFullBytes = $baselineHeadBytes + $baselineFooterBytes;

$defaultLocalBytes = $sumLocalBytes($srcDir, array_merge($defaultProfile['styles'], $defaultProfile['scripts']));
$defaultJsBytes = $sumLocalBytes($srcDir, $defaultProfile['scripts']);
$indexLocalBytes = $sumLocalBytes($srcDir, array_merge($indexProfile['styles'], $indexProfile['scripts']));
$changePasswordLocalBytes = $sumLocalBytes($srcDir, array_merge($changePasswordProfile['styles'], $changePasswordProfile['scripts']));
$dynamicLocalBytes = $sumLocalBytes($srcDir, array_merge($dynamicProfile['styles'], $dynamicProfile['scripts']));
$staticLocalBytes = $sumLocalBytes($srcDir, array_merge($staticProfile['styles'], $staticProfile['scripts']));
$loginLocalBytes = $sumLocalBytes($srcDir, $loginProfile['styles']);

$assert(($baselineFullBytes - $defaultLocalBytes) === 988381, 'Expected standard page byte reduction = 988381, got ' . ($baselineFullBytes - $defaultLocalBytes));
$assert(($baselineFullBytes - $indexLocalBytes) === 954034, 'Expected index.php byte reduction = 954034, got ' . ($baselineFullBytes - $indexLocalBytes));
$assert(($baselineFullBytes - $changePasswordLocalBytes) === 971933, 'Expected change_password.php byte reduction = 971933, got ' . ($baselineFullBytes - $changePasswordLocalBytes));
$assert(($baselineFullBytes - $dynamicLocalBytes) === 857376, 'Expected dynamic_qrcode.php byte reduction = 857376, got ' . ($baselineFullBytes - $dynamicLocalBytes));
$assert(($baselineFullBytes - $staticLocalBytes) === 730690, 'Expected static_qrcode.php byte reduction = 730690, got ' . ($baselineFullBytes - $staticLocalBytes));
$assert(($baselineHeadBytes - $loginLocalBytes) === 347078, 'Expected login.php CSS byte reduction = 347078, got ' . ($baselineHeadBytes - $loginLocalBytes));

$jsReductionPct = (($baselineFooterBytes - $defaultJsBytes) / $baselineFooterBytes) * 100.0;
$assert($jsReductionPct >= 70.0 && $jsReductionPct <= 72.0, sprintf('Expected ~70-72%% global JS reduction on non-form pages, got %.2f%%', $jsReductionPct));

// 8. Page template, custom.css parity, and CSP checks
$indexSource = (string)file_get_contents($srcDir . '/index.php');
$loginSource = (string)file_get_contents($srcDir . '/login.php');
$changePasswordSource = (string)file_get_contents($srcDir . '/change_password.php');
$dynamicSource = (string)file_get_contents($srcDir . '/dynamic_qrcode.php');
$staticSource = (string)file_get_contents($srcDir . '/static_qrcode.php');
$customCssSource = (string)file_get_contents($srcDir . '/dist/css/custom.css');
$configSource = (string)file_get_contents($srcDir . '/config/config.php');

$assert(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'extra-components\'\s*\]\s*;.*?includes\/head\.php/s', $indexSource) === 1,
    'src/index.php must declare $pageAssets = [\'extra-components\']; before including head.php'
);
$assert(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'auth-pages\'\s*\]\s*;.*?includes\/head\.php/s', $loginSource) === 1,
    'src/login.php must declare $pageAssets = [\'auth-pages\']; before including head.php'
);
$assert(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'auth-pages\'\s*\]\s*;.*?includes\/head\.php/s', $changePasswordSource) === 1,
    'src/change_password.php must declare $pageAssets = [\'auth-pages\']; before including head.php'
);
$assert(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'validation\'\s*\]\s*;.*?includes\/head\.php/s', $dynamicSource) === 1,
    'src/dynamic_qrcode.php must declare $pageAssets = [\'validation\']; before including head.php'
);
$assert(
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
    $assert(strpos($pageSource, '$pageAssets') === false, "Core-only page src/{$page} should omit \$pageAssets");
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
    $assert(strpos($content, 'ionicons.min.css') === false, "src/{$file} must not reference ionicons.min.css");
    $assert(strpos($content, 'dist/css/adminlte.min.css') === false, "src/{$file} must not reference dist/css/adminlte.min.css");
    $assert(strpos($content, 'adminlte.plugins.min.css') === false, "src/{$file} must not reference adminlte.plugins.min.css");
}

$assert(
    preg_match('/\.connectedSortable\s*\{[^}]*min-height:\s*100px/s', $customCssSource) === 1,
    'src/dist/css/custom.css must preserve .connectedSortable { min-height: 100px; }'
);
$assert(
    preg_match('/\.chart\s*\{[^}]*overflow:\s*hidden[^}]*position:\s*relative/s', $customCssSource) === 1,
    'src/dist/css/custom.css must preserve .chart { overflow: hidden; position: relative; }'
);

$assert(strpos($configSource, 'code.ionicframework.com') === false, 'src/config/config.php should not allow unused code.ionicframework.com in CSP');
$assert(strpos($configSource, "script-src 'self' 'nonce-{\$cspNonce}'") !== false, 'src/config/config.php must preserve CSP script-src nonce directive');

restore_error_handler();
$assert(count($phpErrors) === 0, 'Expected 0 PHP warnings/notices, got: ' . implode('; ', $phpErrors));

if (count($failures) > 0) {
    fwrite(STDERR, "FAILED (" . count($failures) . " assertion failures):\n");
    foreach ($failures as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

echo sprintf(
    "PASS: All asset registry regression assertions passed (non-form: -%d B / -%.1f%% JS, dynamic: -%d B, static: -%d B, login: -%d B).\n",
    $baselineFullBytes - $defaultLocalBytes,
    $jsReductionPct,
    $baselineFullBytes - $dynamicLocalBytes,
    $baselineFullBytes - $staticLocalBytes,
    $baselineHeadBytes - $loginLocalBytes
);
