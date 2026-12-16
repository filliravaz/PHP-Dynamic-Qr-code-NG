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
    'dist/css/adminlte.min.css',
    'https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700',
    'dist/css/custom.css',
];

$expectedCoreScripts = [
    'plugins/jquery/jquery.min.js',
    'plugins/bootstrap/js/bootstrap.bundle.min.js',
    'dist/js/adminlte.min.js',
    'dist/js/custom.js?v=2.3.0',
];

// Removed global assets that must never appear in default output
$forbiddenDefaultAssets = [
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

// 1. Default profile (omitted $pageAssets: 6 non-form authenticated pages)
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

// 2. Login profile (head.php only, omitted $pageAssets)
$loginProfile = $renderLayout($srcDir, null, false);
$assert($loginProfile['styles'] === $expectedCoreStyles, 'Login styles mismatch: ' . implode(', ', $loginProfile['styles']));
$assert($loginProfile['scripts'] === [], 'Expected 0 scripts for head-only login profile');

// 3. Dynamic QR form profile: ['validation', 'colorpicker']
$dynamicProfile = $renderLayout($srcDir, ['validation', 'colorpicker'], true);
$expectedDynamicStyles = array_merge($expectedCoreStyles, [
    'plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css',
]);
$expectedDynamicScripts = array_merge($expectedCoreScripts, [
    'plugins/jquery-validation/jquery.validate.min.js',
    'plugins/bootstrap-colorpicker/js/bootstrap-colorpicker.min.js',
]);
$assert($dynamicProfile['styles'] === $expectedDynamicStyles, 'Dynamic QR styles mismatch: ' . implode(', ', $dynamicProfile['styles']));
$assert($dynamicProfile['scripts'] === $expectedDynamicScripts, 'Dynamic QR scripts mismatch: ' . implode(', ', $dynamicProfile['scripts']));

// 4. Static QR form profile: ['validation', 'colorpicker', 'daterangepicker']
$staticProfile = $renderLayout($srcDir, ['validation', 'colorpicker', 'daterangepicker'], true);
$expectedStaticStyles = array_merge($expectedDynamicStyles, [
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

// 5. Dependency auto-resolution & deduplication edge cases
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

// 6. Exact before-and-after local asset byte budgets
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

$baselineHeadBytes = $sumLocalBytes($srcDir, $baselineHeadLocalAssets);
$baselineFooterBytes = $sumLocalBytes($srcDir, $baselineFooterLocalAssets);
$baselineFullBytes = $baselineHeadBytes + $baselineFooterBytes;

$defaultLocalBytes = $sumLocalBytes($srcDir, array_merge($defaultProfile['styles'], $defaultProfile['scripts']));
$defaultJsBytes = $sumLocalBytes($srcDir, $defaultProfile['scripts']);
$dynamicLocalBytes = $sumLocalBytes($srcDir, array_merge($dynamicProfile['styles'], $dynamicProfile['scripts']));
$staticLocalBytes = $sumLocalBytes($srcDir, array_merge($staticProfile['styles'], $staticProfile['scripts']));
$loginLocalBytes = $sumLocalBytes($srcDir, $loginProfile['styles']);

$assert($baselineFullBytes === 2380529, "Expected baseline full local bytes = 2380529, got {$baselineFullBytes}");
$assert($defaultLocalBytes === 1715100, "Expected default non-form local bytes = 1715100, got {$defaultLocalBytes}");
$assert(($baselineFullBytes - $defaultLocalBytes) === 665429, 'Expected non-form byte reduction = 665429, got ' . ($baselineFullBytes - $defaultLocalBytes));
$assert(($baselineFullBytes - $dynamicLocalBytes) === 534424, 'Expected dynamic_qrcode.php byte reduction = 534424, got ' . ($baselineFullBytes - $dynamicLocalBytes));
$assert(($baselineFullBytes - $staticLocalBytes) === 407738, 'Expected static_qrcode.php byte reduction = 407738, got ' . ($baselineFullBytes - $staticLocalBytes));
$assert(($baselineHeadBytes - $loginLocalBytes) === 40574, 'Expected login.php CSS byte reduction = 40574, got ' . ($baselineHeadBytes - $loginLocalBytes));

$jsReductionPct = (($baselineFooterBytes - $defaultJsBytes) / $baselineFooterBytes) * 100.0;
$assert($jsReductionPct >= 71.6 && $jsReductionPct <= 71.8, sprintf('Expected ~71.7%% global JS reduction on non-form pages, got %.2f%%', $jsReductionPct));

// 7. Page template and CSP checks
$dynamicSource = (string)file_get_contents($srcDir . '/dynamic_qrcode.php');
$staticSource = (string)file_get_contents($srcDir . '/static_qrcode.php');
$configSource = (string)file_get_contents($srcDir . '/config/config.php');

$assert(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'validation\'\s*,\s*\'colorpicker\'\s*\]\s*;.*?includes\/head\.php/s', $dynamicSource) === 1,
    'src/dynamic_qrcode.php must declare $pageAssets = [\'validation\', \'colorpicker\']; before including head.php'
);
$assert(
    preg_match('/\$pageAssets\s*=\s*\[\s*\'validation\'\s*,\s*\'colorpicker\'\s*,\s*\'daterangepicker\'\s*\]\s*;.*?includes\/head\.php/s', $staticSource) === 1,
    'src/static_qrcode.php must declare $pageAssets = [\'validation\', \'colorpicker\', \'daterangepicker\']; before including head.php'
);

$coreOnlyPages = [
    'index.php',
    'dynamic_qrcodes.php',
    'static_qrcodes.php',
    'users.php',
    'user.php',
    'change_password.php',
    'login.php',
];
foreach ($coreOnlyPages as $page) {
    $pageSource = (string)file_get_contents($srcDir . '/' . $page);
    $assert(strpos($pageSource, '$pageAssets') === false, "Core-only page src/{$page} should omit \$pageAssets");
    $assert(strpos($pageSource, 'ionicons.min.css') === false, "src/{$page} must not reference ionicons.min.css");
}

foreach (['includes/head.php', 'includes/footer.php', 'includes/assets.php', 'dynamic_qrcode.php', 'static_qrcode.php'] as $file) {
    $content = (string)file_get_contents($srcDir . '/' . $file);
    $assert(strpos($content, 'ionicons.min.css') === false, "src/{$file} must not reference ionicons.min.css");
}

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
