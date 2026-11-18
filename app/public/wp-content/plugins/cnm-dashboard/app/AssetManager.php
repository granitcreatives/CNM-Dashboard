<?php
namespace CNM\Dashboard\App;

/**
 * Asset Manager
 * 
 * Manages registration and conditional loading of CSS and JS bundles.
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
     * Get style url directly.
     *
     * @param string $path
     * @return string
     */
    public function getStyleUrl(string $path): string {
        return $this->assetsUrl . '/' . ltrim($path, '/');
    }

    /**
     * Get script url directly.
     *
     * @param string $path
     * @return string
     */
    public function getScriptUrl(string $path): string {
        return $this->assetsUrl . '/' . ltrim($path, '/');
    }

    /**
     * Register a stylesheet with WordPress.
     *
     * @param string $handle Name of the style.
     * @param string $path   Relative file path inside the assets folder.
     * @param array  $deps   Dependencies.
     * @param string $media  Media type.
     * @return void
     */
    public function registerStyle(string $handle, string $path, array $deps = [], string $media = 'all'): void {
        $url = $this->assetsUrl . '/' . ltrim($path, '/');
        wp_register_style($handle, $url, $deps, $this->version, $media);
    }

    /**
     * Register a script with WordPress.
     *
     * @param string $handle   Name of the script.
     * @param string $path     Relative file path inside assets folder.
     * @param array  $deps     Dependencies.
     * @param bool   $inFooter Load in footer.
     * @return void
     */
    public function registerScript(string $handle, string $path, array $deps = [], bool $inFooter = true): void {
        $url = $this->assetsUrl . '/' . ltrim($path, '/');
        wp_register_script($handle, $url, $deps, $this->version, $inFooter);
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
