<?php
namespace CNM\Dashboard\App;

use CNM\Dashboard\Services\Assets\AssetManifest;

/**
 * Asset Manager
 *
 * Manages registration, manifest resolution, and conditional WordPress enqueue/printing
 * of minified `assets/dist/` CSS and JS bundles.
 */
class AssetManager {
    /**
     * Base URL for the assets directory.
     *
     * @var string
     */
    protected string $assetsUrl;

    /**
     * Cache-busting version string.
     *
     * @var string
     */
    protected string $version;

    /** @var array<string, bool> */
    protected static array $printedPreloads = [];

    /** @var bool */
    protected static bool $printedManifest = false;

    /**
     * Constructor.
     *
     * @param string $assetsUrl
     * @param string $version
     */
    public function __construct(string $assetsUrl, string $version = '1.0.0') {
        $this->assetsUrl = rtrim($assetsUrl, '/\\');
        $this->version = $version;
    }

    /**
     * Normalize a relative asset path or local plugin asset URL into a manifest key.
     */
    protected function extractRelativeAssetPath(string $path): ?string {
        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('#^(?:https?:)?//#i', $trimmed)) {
            $parsedPath = (string) (parse_url($trimmed, PHP_URL_PATH) ?: '');
            $pos = strpos($parsedPath, '/assets/');
            if ($pos === false) {
                return null;
            }
            $trimmed = substr($parsedPath, $pos + 8);
        }
        $norm = ltrim(str_replace('\\', '/', $trimmed), '/');
        if (str_starts_with($norm, 'assets/')) {
            $norm = substr($norm, 7);
        }
        // Strip query string if caller appended ?ver=...
        $qPos = strpos($norm, '?');
        if ($qPos !== false) {
            $norm = substr($norm, 0, $qPos);
        }
        return $norm !== '' ? $norm : null;
    }

    /**
     * Resolve an asset path via AssetManifest (with fallback to assetsUrl).
     */
    public function resolveAssetUrl(string $path): string {
        $rel = $this->extractRelativeAssetPath($path);
        if ($rel === null) {
            return $path;
        }
        if (class_exists(AssetManifest::class)) {
            return AssetManifest::url($rel, $this->version);
        }
        return $this->assetsUrl . '/' . $rel;
    }

    /**
     * Derive a stable WordPress asset handle from a relative path.
     */
    public static function deriveHandle(string $prefix, string $path): string {
        $norm = strtolower(ltrim(str_replace(['\\', '/'], '-', $path), '-'));
        $norm = preg_replace('/\.(?:css|js)(?:\?.*)?$/', '', (string) $norm);
        $norm = preg_replace('/[^a-z0-9_-]+/', '-', (string) $norm);
        return $prefix . '-' . trim((string) $norm, '-');
    }

    /**
     * Get style url resolved via AssetManifest.
     *
     * @param string $path
     * @return string
     */
    public function getStyleUrl(string $path): string {
        return $this->resolveAssetUrl($path);
    }

    /**
     * Get script url resolved via AssetManifest.
     *
     * @param string $path
     * @return string
     */
    public function getScriptUrl(string $path): string {
        return $this->resolveAssetUrl($path);
    }

    /**
     * Register a stylesheet with WordPress using AssetManifest URL resolution.
     *
     * @param string $handle Name of the style.
     * @param string $path   Relative file path inside the assets folder.
     * @param array  $deps   Dependencies.
     * @param string $media  Media type.
     * @return void
     */
    public function registerStyle(string $handle, string $path, array $deps = [], string $media = 'all'): void {
        $url = $this->resolveAssetUrl($path);
        wp_register_style($handle, $url, $deps, null, $media);
    }

    /**
     * Register a script with WordPress using AssetManifest URL resolution.
     *
     * @param string     $handle   Name of the script.
     * @param string     $path     Relative file path inside assets folder (or external URL).
     * @param array      $deps     Dependencies.
     * @param bool|array $args     Load in footer (bool) or WP script args array.
     * @return void
     */
    public function registerScript(string $handle, string $path, array $deps = [], bool|array $args = true): void {
        $url = $this->resolveAssetUrl($path);
        wp_register_script($handle, $url, $deps, null, $args);
    }

    /**
     * Enqueue a registered style.
     *
     * @param string $handle
     * @return void
     */
    public function enqueueStyle(string $handle): void {
        wp_enqueue_style($handle);
    }

    /**
     * Enqueue a registered script.
     *
     * @param string $handle
     * @return void
     */
    public function enqueueScript(string $handle): void {
        wp_enqueue_script($handle);
    }

    /**
     * Register, enqueue, and immediately print an isolated stylesheet handle (deduplicated per request).
     */
    public function printStyle(string $path, ?string $handle = null, array $deps = [], string $media = 'all'): void {
        $rel = $this->extractRelativeAssetPath($path) ?? $path;
        $h = $handle ?: self::deriveHandle('cnm-css', $rel);
        if (function_exists('wp_styles') && wp_styles()->query($h, 'done')) {
            return;
        }
        $this->registerStyle($h, $path, $deps, $media);
        wp_enqueue_style($h);
        wp_print_styles([$h]);
    }

    /**
     * Register, enqueue, and immediately print an isolated script handle (deduplicated per request).
     */
    public function printScript(string $path, ?string $handle = null, array $deps = [], bool $defer = false, bool $inFooter = true): void {
        $rel = $this->extractRelativeAssetPath($path) ?? $path;
        $h = $handle ?: self::deriveHandle('cnm-js', $rel);
        if (function_exists('wp_scripts') && wp_scripts()->query($h, 'done')) {
            return;
        }
        $args = ['in_footer' => $inFooter];
        if ($defer) {
            $args['strategy'] = 'defer';
        }
        $this->registerScript($h, $path, $deps, $args);
        wp_enqueue_script($h);
        wp_print_scripts([$h]);
    }

    /**
     * Print a font preload link once per request.
     */
    public function printPreloadFont(string $relPath): void {
        $url = $this->resolveAssetUrl($relPath);
        if (isset(self::$printedPreloads[$url])) {
            return;
        }
        self::$printedPreloads[$url] = true;
        printf(
            '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
            esc_url($url)
        );
    }

    /**
     * Print the PWA manifest link once per request.
     */
    public function printManifestLink(string $href = '/manifest.webmanifest'): void {
        if (self::$printedManifest) {
            return;
        }
        self::$printedManifest = true;
        printf('<link rel="manifest" href="%s">' . "\n", esc_url($href));
    }

    /**
     * Register self-hosted offline-safe KaTeX math typesetting assets.
     *
     * @return void
     */
    public function registerMathAssets(): void {
        $this->registerStyle('katex', 'vendor/katex/katex.min.css', [], 'all');
        $this->registerScript('katex', 'vendor/katex/katex.min.js', [], true);
        $this->registerScript('katex-autorender', 'vendor/katex/auto-render.min.js', ['katex'], true);
        $this->registerScript('cnm-math-render', 'js/cnm-math-render.js', ['katex-autorender'], true);
    }

    /**
     * Enqueue self-hosted KaTeX math typesetting bundle.
     *
     * @return void
     */
    public function enqueueMathAssets(): void {
        $this->registerMathAssets();
        $this->enqueueStyle('katex');
        $this->enqueueScript('katex');
        $this->enqueueScript('katex-autorender');
        $this->enqueueScript('cnm-math-render');
    }
}
