<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Media;

use CNM\Dashboard\Contracts\MediaProviderInterface;

/**
 * Media Provider Factory
 *
 * Resolves the active MediaProviderInterface implementation from the `CNM_MEDIA_PROVIDER`
 * PHP constant or environment variable, cleanly falling back to `LocalFixtureMediaProvider`
 * whenever unset or set to `local_fixture`.
 */
class MediaProviderFactory
{
    /**
     * Resolve the configured provider driver key.
     */
    public static function getConfiguredProviderKey(?string $override = null): string
    {
        $raw = '';
        if ($override !== null && trim($override) !== '') {
            $raw = trim($override);
        } elseif (defined('CNM_MEDIA_PROVIDER') && is_scalar(constant('CNM_MEDIA_PROVIDER'))) {
            $raw = trim((string) constant('CNM_MEDIA_PROVIDER'));
        } else {
            $env = getenv('CNM_MEDIA_PROVIDER');
            if (is_string($env)) {
                $raw = trim($env);
            }
        }

        $normalized = strtolower($raw);
        if (in_array($normalized, CloudHlsMediaProvider::SUPPORTED_DRIVERS, true)) {
            return $normalized;
        }

        return CloudHlsMediaProvider::DRIVER_LOCAL;
    }

    /**
     * Instantiate the active MediaProviderInterface cleanly.
     *
     * @param string|null          $overrideProvider Optional provider key override
     * @param array<string, mixed> $config           Optional runtime configuration overrides
     * @return MediaProviderInterface
     */
    public static function create(?string $overrideProvider = null, array $config = []): MediaProviderInterface
    {
        $key = self::getConfiguredProviderKey($overrideProvider);
        $localProvider = new LocalFixtureMediaProvider();

        if ($key === CloudHlsMediaProvider::DRIVER_LOCAL) {
            return $localProvider;
        }

        return new CloudHlsMediaProvider($key, $config, $localProvider);
    }

    /**
     * Return a safe operational status summary for UI badges / diagnostics.
     *
     * @param string|null          $overrideProvider
     * @param array<string, mixed> $config
     * @return array{driver: string, label: string, cloud_ready: bool, fallback_active: bool, hls_enabled: bool}
     */
    public static function getProviderStatus(?string $overrideProvider = null, array $config = []): array
    {
        $key = self::getConfiguredProviderKey($overrideProvider);
        $cloud = new CloudHlsMediaProvider($key, $config, new LocalFixtureMediaProvider());
        return $cloud->getStatusSummary();
    }
}
