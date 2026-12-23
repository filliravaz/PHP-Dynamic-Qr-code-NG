<?php
/**
 * Declarative page asset registry.
 *
 * Maps named frontend bundles to their stylesheet and script paths with
 * dependency resolution so shared templates only emit assets required by
 * the current page.
 */

if (!function_exists('getPageAssetRegistry')) {
    /**
     * Return the declarative registry of named CSS/JS asset bundles.
     *
     * @return array<string, array{
     *     depends: list<string>,
     *     styles: list<string|array{href: string, versioned?: bool}>,
     *     scripts: list<string|array{src: string, versioned?: bool}>
     * }>
     */
    function getPageAssetRegistry(): array
    {
        return [
            'core' => [
                'depends' => [],
                'styles' => [
                    'plugins/fontawesome-free/css/all.min.css',
                    'dist/css/alt/adminlte.core.min.css',
                    'dist/css/alt/adminlte.components.min.css',
                    'https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700',
                    'dist/css/custom.css',
                ],
                'scripts' => [
                    'plugins/jquery/jquery.min.js',
                    'plugins/bootstrap/js/bootstrap.bundle.min.js',
                    'dist/js/adminlte.min.js',
                    ['src' => 'dist/js/custom.js', 'versioned' => true],
                ],
            ],
            'extra-components' => [
                'depends' => ['core'],
                'styles' => [
                    'dist/css/alt/adminlte.extra-components.min.css',
                ],
                'scripts' => [],
            ],
            'auth-pages' => [
                'depends' => ['core'],
                'styles' => [
                    'dist/css/alt/adminlte.pages.min.css',
                ],
                'scripts' => [],
            ],
            'validation' => [
                'depends' => ['core'],
                'styles' => [],
                'scripts' => [
                    'plugins/jquery-validation/jquery.validate.min.js',
                ],
            ],
            'colorpicker' => [
                'depends' => ['core'],
                'styles' => [
                    'plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css',
                ],
                'scripts' => [
                    'plugins/bootstrap-colorpicker/js/bootstrap-colorpicker.min.js',
                ],
            ],
            'moment' => [
                'depends' => ['core'],
                'styles' => [],
                'scripts' => [
                    'plugins/moment/moment.min.js',
                ],
            ],
            'daterangepicker' => [
                'depends' => ['core', 'moment'],
                'styles' => [
                    'plugins/daterangepicker/daterangepicker.css',
                ],
                'scripts' => [
                    'plugins/daterangepicker/daterangepicker.js',
                ],
            ],
        ];
    }
}

if (!function_exists('resolvePageAssets')) {
    /**
     * Resolve requested bundle names (always starting with 'core') into
     * ordered, deduplicated stylesheet and script URLs.
     *
     * @param array<int, mixed> $requestedBundles Optional page bundle names.
     * @param string|null       $versionTag       Optional cache-busting tag for versioned assets.
     * @return array{styles: list<string>, scripts: list<string>}
     */
    function resolvePageAssets(array $requestedBundles = [], ?string $versionTag = null): array
    {
        $registry = getPageAssetRegistry();
        $resolvedBundles = [];
        $visited = [];
        $visiting = [];

        $visit = function (string $bundleName) use (&$visit, $registry, &$resolvedBundles, &$visited, &$visiting): void {
            if (isset($visited[$bundleName]) || isset($visiting[$bundleName])) {
                return;
            }
            if (!isset($registry[$bundleName])) {
                return;
            }

            $visiting[$bundleName] = true;
            foreach ($registry[$bundleName]['depends'] ?? [] as $dependency) {
                if (is_string($dependency)) {
                    $visit($dependency);
                }
            }
            unset($visiting[$bundleName]);

            $visited[$bundleName] = true;
            $resolvedBundles[] = $bundleName;
        };

        $visit('core');
        foreach ($requestedBundles as $bundle) {
            if (is_string($bundle) && $bundle !== '') {
                $visit($bundle);
            }
        }

        $styles = [];
        $seenStyles = [];
        $scripts = [];
        $seenScripts = [];

        $appendVersion = static function (string $path, bool $versioned) use ($versionTag): string {
            if (!$versioned || $versionTag === null || $versionTag === '') {
                return $path;
            }
            $separator = strpos($path, '?') === false ? '?' : '&';
            return $path . $separator . 'v=' . urlencode($versionTag);
        };

        foreach ($resolvedBundles as $bundleName) {
            $bundle = $registry[$bundleName];

            foreach ($bundle['styles'] ?? [] as $entry) {
                $href = is_array($entry) ? (string)($entry['href'] ?? '') : (string)$entry;
                $versioned = is_array($entry) && !empty($entry['versioned']);
                if ($href === '') {
                    continue;
                }
                $resolvedHref = $appendVersion($href, $versioned);
                if (!isset($seenStyles[$resolvedHref])) {
                    $seenStyles[$resolvedHref] = true;
                    $styles[] = $resolvedHref;
                }
            }

            foreach ($bundle['scripts'] ?? [] as $entry) {
                $src = is_array($entry) ? (string)($entry['src'] ?? '') : (string)$entry;
                $versioned = is_array($entry) && !empty($entry['versioned']);
                if ($src === '') {
                    continue;
                }
                $resolvedSrc = $appendVersion($src, $versioned);
                if (!isset($seenScripts[$resolvedSrc])) {
                    $seenScripts[$resolvedSrc] = true;
                    $scripts[] = $resolvedSrc;
                }
            }
        }

        // Ensure dist/css/custom.css always loads last so application overrides win the cascade.
        $orderedStyles = [];
        $deferredStyles = [];
        foreach ($styles as $href) {
            if ((string)parse_url($href, PHP_URL_PATH) === 'dist/css/custom.css') {
                $deferredStyles[] = $href;
            } else {
                $orderedStyles[] = $href;
            }
        }
        $styles = array_merge($orderedStyles, $deferredStyles);

        return [
            'styles' => $styles,
            'scripts' => $scripts,
        ];
    }
}

if (!function_exists('renderPageStyles')) {
    /**
     * Render <link rel="stylesheet"> tags for the resolved page bundles.
     *
     * @param array<int, mixed> $requestedBundles Optional page bundle names.
     * @param string|null       $versionTag       Optional cache-busting tag.
     * @return string
     */
    function renderPageStyles(array $requestedBundles = [], ?string $versionTag = null): string
    {
        $resolved = resolvePageAssets($requestedBundles, $versionTag);
        $tags = [];
        foreach ($resolved['styles'] as $href) {
            $tags[] = '  <link rel="stylesheet" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">';
        }
        return implode("\n", $tags) . "\n";
    }
}

if (!function_exists('renderPageScripts')) {
    /**
     * Render <script src="..."> tags for the resolved page bundles.
     *
     * @param array<int, mixed> $requestedBundles Optional page bundle names.
     * @param string|null       $versionTag       Optional cache-busting tag.
     * @return string
     */
    function renderPageScripts(array $requestedBundles = [], ?string $versionTag = null): string
    {
        $resolved = resolvePageAssets($requestedBundles, $versionTag);
        $tags = [];
        foreach ($resolved['scripts'] as $src) {
            $tags[] = '<script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"></script>';
        }
        return implode("\n", $tags) . "\n";
    }
}
