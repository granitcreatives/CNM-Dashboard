<?php
declare(strict_types=1);

/**
 * Auth (Mobile OTP, Google OAuth 2.0) & PWA (Web Manifest, Service Worker) Routes
 *
 * Loaded by RouteServiceProvider (`$router` is already in scope).
 */

use CNM\Dashboard\App\Controllers\AuthController;
use CNM\Dashboard\App\Controllers\PwaController;
use CNM\Dashboard\Routing\Middleware\GuestMiddleware;

if (!isset($router)) {
    return;
}

// 1. Progressive Web App Manifest & Root-Scoped Service Worker
$router->web('/manifest.webmanifest', PwaController::class . '@manifest');
$router->web('/cnm-sw.js', PwaController::class . '@serviceWorker');

// 2. Google OAuth 2.0 Authorization Code + PKCE Web Flow
$router->web('/auth/google/start', AuthController::class . '@startGoogleOAuth', [
    GuestMiddleware::class,
]);
$router->web('/auth/google/callback', AuthController::class . '@handleGoogleOAuthCallback');

// 3. Mobile OTP Sign-In REST Endpoints (CSRF nonce + sliding-window rate-limited)
$router->post('/auth/otp/send', AuthController::class . '@sendOtpRest');
$router->post('/auth/otp/verify', AuthController::class . '@verifyOtpRest');
