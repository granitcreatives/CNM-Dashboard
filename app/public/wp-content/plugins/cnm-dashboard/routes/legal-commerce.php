<?php
declare(strict_types=1);

/**
 * Legal, India DPDP Act 2023 Privacy Hub, GST Tax Invoice & Refund/Offline Commerce Routes
 * Loaded by Stage 2 wiring-integrator (`routes/web.php` / `RouteServiceProvider.php`).
 * `$router` is already in scope.
 */

use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\App\Controllers\LegalPrivacyController;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;

if (!isset($router)) {
    return;
}

// 1. Public Statutory & India DPDP Act 2023 Legal Pages
$router->web('/terms', LegalPrivacyController::class . '@showTermsWeb');
$router->web('/privacy-policy', LegalPrivacyController::class . '@showPrivacyPolicyWeb');
$router->web('/refund-policy', LegalPrivacyController::class . '@showRefundPolicyWeb');
$router->web('/contact-us', LegalPrivacyController::class . '@showContactUsWeb');
$router->web('/parental-consent/{token}', LegalPrivacyController::class . '@showParentalConsentWeb');

// 2. Authenticated Student/User DPDP Privacy Hub & Printable GST Tax Invoice
$router->web('/dashboard/privacy', LegalPrivacyController::class . '@showPrivacyHubWeb', [
    LoginMiddleware::class,
]);
$router->web('/checkout/invoice/{order_number}', CommerceController::class . '@showGstInvoiceWeb', [
    LoginMiddleware::class,
]);

// 3. Authenticated DPDP Self-Service REST API Endpoints
$router->get('/privacy/summary', LegalPrivacyController::class . '@getPrivacySummaryRest');
$router->get('/privacy/export', LegalPrivacyController::class . '@exportMyDataRest');
$router->post('/privacy/export', LegalPrivacyController::class . '@exportMyDataRest');
$router->post('/privacy/erasure-request', LegalPrivacyController::class . '@requestErasureRest');
$router->post('/privacy/consent', LegalPrivacyController::class . '@recordConsentRest');
$router->post('/privacy/parental-consent/resend', LegalPrivacyController::class . '@resendParentalConsentRest');

// 4. Admin Commerce Refund & Offline Admission REST API Endpoints (manage_options enforced)
$router->post('/commerce/admin/orders/{id}/refund', CommerceController::class . '@adminRefundOrder');
$router->post('/commerce/admin/orders/offline-admit', CommerceController::class . '@adminRecordOfflineAdmission');
