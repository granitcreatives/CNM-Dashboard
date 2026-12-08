<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

/**
 * Progressive Web App (PWA) Controller
 *
 * Serves:
 * - GET /manifest.webmanifest (application/manifest+json)
 * - GET /cnm-sw.js (application/javascript with Service-Worker-Allowed: / & no-cache)
 */
class PwaController
{
    public const THEME_COLOR = '#070E1B';
    public const BACKGROUND_COLOR = '#070E1B';

    protected string $pluginMainFile;
    protected string $cacheVersion;

    public function __construct(?string $pluginMainFile = null, ?string $cacheVersion = null)
    {
        $this->pluginMainFile = $pluginMainFile
            ?? (defined('CNM_DASHBOARD_DIR')
                ? CNM_DASHBOARD_DIR . 'cnm-dashboard.php'
                : dirname(__DIR__, 2) . '/cnm-dashboard.php');

        $rawVersion = $cacheVersion ?? (function_exists('cnm_config') ? (string) cnm_config('app.version', '1.0.0') : '1.0.0');
        $this->cacheVersion = preg_replace('/[^a-zA-Z0-9._-]/', '', $rawVersion) ?: '1.0.0';
    }

    /**
     * Build the Web App Manifest data array.
     *
     * @return array<string, mixed>
     */
    public function buildManifestPayload(): array
    {
        $icon192 = plugins_url('assets/icons/cnm-icon-192.svg', $this->pluginMainFile);
        $icon512 = plugins_url('assets/icons/cnm-icon-512.svg', $this->pluginMainFile);

        return [
            'name'             => 'CNM Exam Prep',
            'short_name'       => 'CNM Prep',
            'description'      => 'Focused JEE & NEET study workspace with RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE.',
            'start_url'        => '/dashboard',
            'scope'            => '/',
            'display'          => 'standalone',
            'orientation'      => 'portrait-primary',
            'theme_color'      => self::THEME_COLOR,
            'background_color' => self::BACKGROUND_COLOR,
            'lang'             => 'en-IN',
            'categories'       => ['education', 'productivity'],
            'icons'            => [
                [
                    'src'     => $icon192,
                    'sizes'   => '192x192',
                    'type'    => 'image/svg+xml',
                    'purpose' => 'any maskable',
                ],
                [
                    'src'     => $icon512,
                    'sizes'   => '512x512',
                    'type'    => 'image/svg+xml',
                    'purpose' => 'any maskable',
                ],
            ],
        ];
    }

    /**
     * GET /manifest.webmanifest
     */
    public function manifest(): void
    {
        if (!headers_sent()) {
            status_header(200);
            header('Content-Type: application/manifest+json; charset=utf-8');
            header('Cache-Control: public, max-age=3600');
            header('X-Content-Type-Options: nosniff');
        }

        echo wp_json_encode($this->buildManifestPayload(), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * Build the Service Worker JavaScript source.
     *
     * Caching strategy:
     * - Stale-while-revalidate for same-origin static assets (CSS, JS, fonts, icons).
     * - Network-first with graceful offline fallback HTML page for navigation requests.
     * - Strict bypass (NEVER cached) for /wp-json/, /checkout, /login, /signup, /register,
     *   /logout, /forgot-password, /reset-password, /auth/, /admin/*, /wp-admin/, and mutations.
     */
    public function buildServiceWorkerScript(): string
    {
        $cacheName = 'cnm-static-v1-' . $this->cacheVersion;
        $cacheNameJson = wp_json_encode($cacheName);

        return <<<JS
/* CNM Exam Prep Service Worker */
'use strict';

var CNM_STATIC_CACHE = {$cacheNameJson};
var CNM_OFFLINE_PACKS_CACHE = 'cnm-offline-packs-v1';
var CNM_NEVER_CACHE_PREFIXES = [
    '/wp-json/',
    '/wp-admin/',
    '/wp-login.php',
    '/checkout',
    '/login',
    '/signup',
    '/register',
    '/logout',
    '/forgot-password',
    '/reset-password',
    '/auth/',
    '/admin',
    '/cnm-sw.js'
];
var CNM_STATIC_EXT_RE = /\.(?:css|js|woff2?|ttf|otf|svg|png|jpe?g|webp|ico)(?:\?.*)?$/i;

function cnmIsNeverCacheUrl(urlObj) {
    var pathname = urlObj.pathname || '/';
    if (urlObj.searchParams && urlObj.searchParams.has('rest_route')) {
        return true;
    }
    for (var i = 0; i < CNM_NEVER_CACHE_PREFIXES.length; i++) {
        var prefix = CNM_NEVER_CACHE_PREFIXES[i];
        if (pathname === prefix || pathname.indexOf(prefix) === 0) {
            return true;
        }
    }
    return false;
}

function cnmIsStaticAsset(urlObj, request) {
    if (request.destination === 'style' || request.destination === 'script' || request.destination === 'font' || request.destination === 'image') {
        return true;
    }
    return CNM_STATIC_EXT_RE.test(urlObj.pathname || '');
}

function cnmBuildOfflineHtml() {
    return '<!DOCTYPE html>'
        + '<html lang="en">'
        + '<head>'
        + '<meta charset="UTF-8">'
        + '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        + '<meta name="theme-color" content="#070E1B">'
        + '<title>Offline — CNM Exam Prep</title>'
        + '<style>'
        + 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#070E1B;color:#F8FAFC;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;box-sizing:border-box;}'
        + '.card{max-width:440px;width:100%;background:#121C2E;border:1px solid rgba(242,184,75,0.35);border-radius:16px;padding:32px;text-align:center;box-shadow:0 20px 44px rgba(0,0,0,0.45);}'
        + '.badge{display:inline-block;padding:4px 12px;border-radius:999px;background:#1E2D45;color:#F2B84B;font-size:12px;font-weight:700;letter-spacing:0.06em;margin-bottom:14px;}'
        + 'h1{margin:0 0 10px;font-size:24px;color:#F8FAFC;}'
        + 'p{margin:0 0 22px;font-size:15px;line-height:1.55;color:#CBD5E1;}'
        + 'button{min-height:46px;padding:10px 22px;border-radius:10px;border:0;background:#F2B84B;color:#17120A;font-size:15px;font-weight:700;cursor:pointer;}'
        + 'button:focus-visible{outline:2px solid #FFFFFF;outline-offset:2px;}'
        + '</style>'
        + '</head>'
        + '<body>'
        + '<main class="card" role="main">'
        + '<span class="badge">OFFLINE MODE</span>'
        + '<h1>You are currently offline</h1>'
        + '<p>Your saved study progress remains safe on the CNM server. Reconnect to the internet to continue your study session.</p>'
        + '<button type="button" onclick="window.location.reload()">Try Reconnecting</button>'
        + '</main>'
        + '</body>'
        + '</html>';
}

self.addEventListener('install', function(event) {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', function(event) {
    event.waitUntil(
        caches.keys().then(function(keys) {
            return Promise.all(
                keys.map(function(key) {
                    if (key.indexOf('cnm-static-') === 0 && key !== CNM_STATIC_CACHE) {
                        return caches.delete(key);
                    }
                    return Promise.resolve();
                })
            );
        }).then(function() {
            return self.clients.claim();
        })
    );
});

self.addEventListener('fetch', function(event) {
    var request = event.request;
    if (!request || request.method !== 'GET') {
        return;
    }

    var urlObj;
    try {
        urlObj = new URL(request.url);
    } catch (e) {
        return;
    }

    if (urlObj.origin !== self.location.origin) {
        return;
    }

    if (cnmIsNeverCacheUrl(urlObj)) {
        return;
    }

    // Serve explicitly saved Offline Study Packs (network-first with cache fallback)
    if (urlObj.origin === self.location.origin && (
        urlObj.pathname.indexOf('/dashboard/courses/lesson/') === 0 ||
        urlObj.pathname.indexOf('/dashboard/learning/offline-pack/') === 0
    )) {
        event.respondWith(
            caches.open(CNM_OFFLINE_PACKS_CACHE).then(function(packCache) {
                return packCache.match(request).then(function(cachedPack) {
                    if (!cachedPack) {
                        return fetch(request);
                    }
                    return fetch(request).then(function(networkResp) {
                        if (networkResp && networkResp.status === 200 && networkResp.type === 'basic') {
                            packCache.put(request, networkResp.clone());
                        }
                        return networkResp;
                    }).catch(function() {
                        return cachedPack;
                    });
                });
            })
        );
        return;
    }

    // Navigation requests: Network-first with graceful offline fallback page (never cached in CacheStorage)
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(function() {
                return new Response(cnmBuildOfflineHtml(), {
                    status: 503,
                    statusText: 'Service Unavailable',
                    headers: {
                        'Content-Type': 'text/html; charset=utf-8',
                        'Cache-Control': 'no-store'
                    }
                });
            })
        );
        return;
    }

    // Static assets (CSS, JS, fonts, icons): Stale-while-revalidate
    if (cnmIsStaticAsset(urlObj, request)) {
        event.respondWith(
            caches.open(CNM_STATIC_CACHE).then(function(cache) {
                return cache.match(request).then(function(cachedResponse) {
                    var networkFetch = fetch(request).then(function(networkResponse) {
                        if (networkResponse && networkResponse.status === 200 && networkResponse.type === 'basic') {
                            cache.put(request, networkResponse.clone());
                        }
                        return networkResponse;
                    }).catch(function() {
                        return cachedResponse;
                    });
                    return cachedResponse || networkFetch;
                });
            })
        );
    }
});

self.addEventListener('message', function(event) {
    var data = event.data || {};
    if (!data || !data.type) {
        return;
    }
    var replyPort = event.source;
    function notifyClient(msg) {
        if (replyPort && typeof replyPort.postMessage === 'function') {
            replyPort.postMessage(msg);
        }
    }

    if (data.type === 'CNM_CACHE_PACK' && data.packId) {
        var urls = Array.isArray(data.urls) ? data.urls : [];
        event.waitUntil(
            caches.open(CNM_OFFLINE_PACKS_CACHE).then(function(packCache) {
                return Promise.all(urls.map(function(u) {
                    try {
                        var parsed = new URL(u, self.location.origin);
                        if (parsed.origin !== self.location.origin || cnmIsNeverCacheUrl(parsed)) {
                            return Promise.resolve(false);
                        }
                        return fetch(parsed.href, { credentials: 'same-origin' }).then(function(resp) {
                            if (resp && resp.status === 200) {
                                return packCache.put(parsed.href, resp.clone()).then(function() { return true; });
                            }
                            return false;
                        }).catch(function() { return false; });
                    } catch (_e) {
                        return Promise.resolve(false);
                    }
                })).then(function(results) {
                    var metaReq = new Request(self.location.origin + '/__cnm_pack_meta/' + encodeURIComponent(String(data.packId)));
                    var metaPayload = JSON.stringify({
                        packId: String(data.packId),
                        urls: urls,
                        snapshot: data.snapshot || null,
                        savedAt: new Date().toISOString()
                    });
                    return packCache.put(metaReq, new Response(metaPayload, {
                        status: 200,
                        headers: { 'Content-Type': 'application/json' }
                    })).then(function() {
                        notifyClient({ type: 'CNM_PACK_CACHED', packId: data.packId, ok: results.indexOf(true) !== -1 || !!data.snapshot });
                    });
                });
            })
        );
    } else if (data.type === 'CNM_DELETE_PACK' && data.packId) {
        var delUrls = Array.isArray(data.urls) ? data.urls : [];
        event.waitUntil(
            caches.open(CNM_OFFLINE_PACKS_CACHE).then(function(packCache) {
                var metaUrl = self.location.origin + '/__cnm_pack_meta/' + encodeURIComponent(String(data.packId));
                return packCache.delete(new Request(metaUrl)).then(function() {
                    return Promise.all(delUrls.map(function(u) {
                        try {
                            var parsed = new URL(u, self.location.origin);
                            return packCache.delete(parsed.href);
                        } catch (_e) {
                            return Promise.resolve(false);
                        }
                    }));
                }).then(function() {
                    notifyClient({ type: 'CNM_PACK_DELETED', packId: data.packId, ok: true });
                });
            })
        );
    }
});
JS;
    }

    /**
     * GET /cnm-sw.js
     */
    public function serviceWorker(): void
    {
        if (!headers_sent()) {
            status_header(200);
            header('Content-Type: application/javascript; charset=utf-8');
            header('Service-Worker-Allowed: /');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('X-Content-Type-Options: nosniff');
        }

        echo $this->buildServiceWorkerScript();
    }
}
