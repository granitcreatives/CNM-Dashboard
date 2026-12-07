<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Assets;

/**
 * Frontend Asset Manifest Resolver
 *
 * Resolves plugin CSS/JS assets to content-hashed esbuild minified bundles under
 * `assets/dist/` whenever `assets/dist/manifest.json` maps the asset, the built
 * file exists on disk, and its mtime is at least as new as the source file.
 *
 * Automatically falls back to the unminified source file with `?ver={filemtime}`
 * whenever the manifest is absent, an entry is unmapped (e.g., newly added module
 * assets prior to rebuild), or the source file is newer than the built bundle.
 */
class AssetManifest
{
    /** @var array<string, mixed>|null */
    private static ?array $manifestCache = null;

    private static bool $manifestLoaded = false;

    /** @var string|null Optional override for testing */
    private static ?string $pluginDirOverride = null;

    /**
     * Resolve a relative asset path (e.g., `css/refocus-theme.css` or `js/cnm-ui-primitives.js`)
     * to either its immutable content-hashed `assets/dist/...` URL or its source URL with `?ver={filemtime}`.
     */
    public static function url(string $relativePath, ?string $fallbackVersion = null): string
    {
        $resolved = self::resolveEntry($relativePath, $fallbackVersion);
        return $resolved['url'];
    }

    /**
     * Resolve full metadata for an asset path (dist vs fallback, disk path, reason).
     *
     * @return array{
     *   key: string,
     *   is_dist: bool,
     *   relative_asset_path: string,
     *   disk_path: string,
     *   url: string,
     *   reason: string
     * }
     */
    public static function resolveEntry(string $relativePath, ?string $fallbackVersion = null): array
    {
        $key = self::normalizeKey($relativePath);
        $pluginDir = self::getPluginDir();
        $pluginMainFile = $pluginDir . '/cnm-dashboard.php';
        $assetsDir = $pluginDir . '/assets';
        $srcDisk = $assetsDir . '/' . $key;

        $manifest = self::getManifest();
        $distRel = self::lookupManifestMapping($manifest, $key);

        if ($distRel !== null) {
            $distNorm = ltrim(str_replace('\\', '/', $distRel), '/');
            $distDisk = $assetsDir . '/' . $distNorm;

            if (is_file($distDisk)) {
                $srcExists = is_file($srcDisk);
                $distMtime = @filemtime($distDisk);
                $srcMtime = $srcExists ? @filemtime($srcDisk) : false;

                if (!$srcExists || ($distMtime !== false && $srcMtime !== false && $distMtime >= $srcMtime)) {
                    return [
                        'key'                 => $key,
                        'is_dist'             => true,
                        'relative_asset_path' => $distNorm,
                        'disk_path'           => $distDisk,
                        'url'                 => self::buildAssetUrl($distNorm, $pluginMainFile),
                        'reason'              => 'dist_fresh',
                    ];
                }

                $reason = 'stale_source';
            } else {
                $reason = 'missing_dist';
            }
        } else {
            $reason = $manifest === null ? 'missing_manifest' : 'unmapped';
        }

        $ver = is_file($srcDisk)
            ? (string) (@filemtime($srcDisk) ?: ($fallbackVersion ?: '1.0.0'))
            : ($fallbackVersion ?: '1.0.0');

        return [
            'key'                 => $key,
            'is_dist'             => false,
            'relative_asset_path' => $key,
            'disk_path'           => $srcDisk,
            'url'                 => self::buildAssetUrl($key, $pluginMainFile) . '?ver=' . rawurlencode($ver),
            'reason'              => $reason,
        ];
    }

    /**
     * Load and statically cache `assets/dist/manifest.json` for the duration of the PHP request.
     *
     * @return array<string, mixed>|null
     */
    public static function getManifest(): ?array
    {
        if (self::$manifestLoaded) {
            return self::$manifestCache;
        }

        self::$manifestLoaded = true;
        $manifestPath = self::getPluginDir() . '/assets/dist/manifest.json';

        if (!is_file($manifestPath) || !is_readable($manifestPath)) {
            self::$manifestCache = null;
            return null;
        }

        $raw = @file_get_contents($manifestPath);
        if (!is_string($raw) || $raw === '') {
            self::$manifestCache = null;
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            self::$manifestCache = null;
            return null;
        }

        self::$manifestCache = $decoded;
        return self::$manifestCache;
    }

    /**
     * Return build summary stats from `assets/dist/manifest.json`, if present.
     *
     * @return array<string, mixed>|null
     */
    public static function getStats(): ?array
    {
        $manifest = self::getManifest();
        if (!is_array($manifest)) {
            return null;
        }

        if (isset($manifest['stats']) && is_array($manifest['stats'])) {
            return array_merge(
                ['built_at' => $manifest['built_at'] ?? null, 'builder' => $manifest['builder'] ?? 'esbuild'],
                $manifest['stats']
            );
        }

        return [
            'built_at'     => $manifest['built_at'] ?? null,
            'source_bytes' => $manifest['source_bytes'] ?? null,
            'dist_bytes'   => $manifest['dist_bytes'] ?? null,
            'savings_pct'  => $manifest['savings_pct'] ?? null,
        ];
    }

    /**
     * Clear the per-request manifest cache (and optional plugin directory override).
     */
    public static function resetCache(?string $pluginDirOverride = null): void
    {
        self::$manifestCache = null;
        self::$manifestLoaded = false;
        self::$pluginDirOverride = $pluginDirOverride !== null
            ? rtrim(str_replace('\\', '/', $pluginDirOverride), '/')
            : null;
    }

    /**
     * Normalize an input path such as `css/app.css`, `/assets/css/app.css`, or `js\app.js`.
     */
    protected static function normalizeKey(string $relativePath): string
    {
        $norm = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if (str_starts_with($norm, 'assets/')) {
            $norm = substr($norm, 7);
        }
        return $norm;
    }

    /**
     * Look up a normalized key in either `manifest['assets']` or top-level manifest keys.
     *
     * @param array<string, mixed>|null $manifest
     */
    protected static function lookupManifestMapping(?array $manifest, string $key): ?string
    {
        if (!is_array($manifest)) {
            return null;
        }
        if (isset($manifest['assets']) && is_array($manifest['assets']) && isset($manifest['assets'][$key]) && is_string($manifest['assets'][$key])) {
            return $manifest['assets'][$key];
        }
        if (isset($manifest[$key]) && is_string($manifest[$key])) {
            return $manifest[$key];
        }
        return null;
    }

    /**
     * Resolve plugin root directory cleanly.
     */
    protected static function getPluginDir(): string
    {
        if (self::$pluginDirOverride !== null && self::$pluginDirOverride !== '') {
            return self::$pluginDirOverride;
        }
        if (defined('CNM_DASHBOARD_DIR')) {
            return rtrim(str_replace('\\', '/', (string) CNM_DASHBOARD_DIR), '/');
        }
        return rtrim(str_replace('\\', '/', dirname(__DIR__, 3)), '/');
    }

    /**
     * Build public URL for a path relative to the plugin `assets/` directory.
     */
    protected static function buildAssetUrl(string $assetRelPath, string $pluginMainFile): string
    {
        $rel = 'assets/' . ltrim($assetRelPath, '/');
        if (function_exists('plugins_url')) {
            return (string) plugins_url($rel, $pluginMainFile);
        }
        return '/wp-content/plugins/cnm-dashboard/' . $rel;
    }
}
