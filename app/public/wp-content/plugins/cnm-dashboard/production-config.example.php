<?php
/**
 * CNM Student Dashboard — Staging & Production `wp-config.php` Configuration Guide
 *
 * Copy the relevant blocks below into your staging or production `wp-config.php`
 * ABOVE the line: `/* That's all, stop editing! Happy publishing. * /`
 *
 * SECURITY GUIDELINES:
 * - NEVER commit real credentials, API keys, or encryption keys to Git.
 * - Prefer injecting secrets via host environment variables (systemd `EnvironmentFile`,
 *   Docker/Kubernetes Secrets, or Nginx `fastcgi_param`), falling back cleanly with
 *   `cnm_env_or_default()`.
 * - Rotate `CNM_ENCRYPTION_KEY` only with a coordinated data re-encryption migration.
 * - After configuring, verify readiness via:
 *     `wp cnm preflight`
 *     `GET /wp-json/cnm-dashboard/v1/ops/preflight` (Administrator `manage_options` only)
 *
 * @package CNM\Dashboard
 */

if (!function_exists('cnm_env_or_default')) {
    /**
     * Read a configuration value from process environment with a safe placeholder fallback.
     *
     * @param string $key
     * @param string $default
     * @return string
     */
    function cnm_env_or_default(string $key, string $default = ''): string
    {
        $val = getenv($key);
        if ($val !== false && trim((string) $val) !== '') {
            return trim((string) $val);
        }
        if (isset($_ENV[$key]) && is_scalar($_ENV[$key]) && trim((string) $_ENV[$key]) !== '') {
            return trim((string) $_ENV[$key]);
        }
        return $default;
    }
}

/* ============================================================================
 * 1. COMMERCE (RAZORPAY) & INDIAN 18% GST INVOICING (SAC 999293)
 * ============================================================================ */

// Set to 'live' in production or 'test' in staging. Never use 'simulated' in production.
if (!defined('CNM_COMMERCE_GATEWAY_MODE')) {
    define('CNM_COMMERCE_GATEWAY_MODE', cnm_env_or_default('CNM_COMMERCE_GATEWAY_MODE', 'live'));
}

// Razorpay API credentials (Dashboard -> Account & Settings -> API Keys)
if (!defined('CNM_COMMERCE_KEY_ID')) {
    define('CNM_COMMERCE_KEY_ID', cnm_env_or_default('CNM_COMMERCE_KEY_ID', 'rzp_live_REPLACE_WITH_KEY_ID'));
}
if (!defined('CNM_COMMERCE_KEY_SECRET')) {
    define('CNM_COMMERCE_KEY_SECRET', cnm_env_or_default('CNM_COMMERCE_KEY_SECRET', 'REPLACE_WITH_RAZORPAY_KEY_SECRET'));
}

// Dedicated Razorpay Webhook Secret (Dashboard -> Webhooks -> Secret)
if (!defined('CNM_COMMERCE_WEBHOOK_SECRET')) {
    define('CNM_COMMERCE_WEBHOOK_SECRET', cnm_env_or_default('CNM_COMMERCE_WEBHOOK_SECRET', 'REPLACE_WITH_RAZORPAY_WEBHOOK_SECRET'));
}

// Supplier GST Entity Metadata (used on printable Tax Invoices & Credit Notes)
if (!defined('CNM_SUPPLIER_STATE')) {
    define('CNM_SUPPLIER_STATE', cnm_env_or_default('CNM_SUPPLIER_STATE', 'Maharashtra'));
}
if (!defined('CNM_SUPPLIER_GSTIN')) {
    define('CNM_SUPPLIER_GSTIN', cnm_env_or_default('CNM_SUPPLIER_GSTIN', 'REPLACE_WITH_15_CHAR_GSTIN'));
}
if (!defined('CNM_SUPPLIER_LEGAL_NAME')) {
    define('CNM_SUPPLIER_LEGAL_NAME', cnm_env_or_default('CNM_SUPPLIER_LEGAL_NAME', 'REPLACE_WITH_REGISTERED_LEGAL_NAME'));
}
if (!defined('CNM_SUPPLIER_TRADE_NAME')) {
    define('CNM_SUPPLIER_TRADE_NAME', cnm_env_or_default('CNM_SUPPLIER_TRADE_NAME', 'CNM Student Dashboard'));
}
if (!defined('CNM_SUPPLIER_PAN')) {
    define('CNM_SUPPLIER_PAN', cnm_env_or_default('CNM_SUPPLIER_PAN', 'REPLACE_WITH_10_CHAR_PAN'));
}
if (!defined('CNM_SUPPLIER_ADDRESS')) {
    define('CNM_SUPPLIER_ADDRESS', cnm_env_or_default('CNM_SUPPLIER_ADDRESS', 'REPLACE_WITH_REGISTERED_OFFICE_ADDRESS'));
}

// Statutory Support & India DPDP Act 2023 Grievance Officer Contact
if (!defined('CNM_SUPPORT_EMAIL')) {
    define('CNM_SUPPORT_EMAIL', cnm_env_or_default('CNM_SUPPORT_EMAIL', 'support@example.com'));
}
if (!defined('CNM_GRIEVANCE_OFFICER_NAME')) {
    define('CNM_GRIEVANCE_OFFICER_NAME', cnm_env_or_default('CNM_GRIEVANCE_OFFICER_NAME', 'Data Protection & Grievance Officer'));
}
if (!defined('CNM_GRIEVANCE_OFFICER_EMAIL')) {
    define('CNM_GRIEVANCE_OFFICER_EMAIL', cnm_env_or_default('CNM_GRIEVANCE_OFFICER_EMAIL', 'privacy@example.com'));
}


/* ============================================================================
 * 2. MEDIA CDN / SIGNED HLS VIDEO STREAMING
 *    Supported providers: 'cloudflare_stream' | 'bunny_stream' | 's3_hls'
 * ============================================================================ */

if (!defined('CNM_MEDIA_PROVIDER')) {
    define('CNM_MEDIA_PROVIDER', cnm_env_or_default('CNM_MEDIA_PROVIDER', 'cloudflare_stream'));
}

// --- Option A: Cloudflare Stream ---
if (!defined('CNM_CF_STREAM_ACCOUNT_ID')) {
    define('CNM_CF_STREAM_ACCOUNT_ID', cnm_env_or_default('CNM_CF_STREAM_ACCOUNT_ID', 'REPLACE_WITH_CF_ACCOUNT_ID'));
}
if (!defined('CNM_CF_STREAM_CUSTOMER_SUBDOMAIN')) {
    define('CNM_CF_STREAM_CUSTOMER_SUBDOMAIN', cnm_env_or_default('CNM_CF_STREAM_CUSTOMER_SUBDOMAIN', 'customer-REPLACE_ME.cloudflarestream.com'));
}
if (!defined('CNM_CF_STREAM_SIGNING_KEY_ID')) {
    define('CNM_CF_STREAM_SIGNING_KEY_ID', cnm_env_or_default('CNM_CF_STREAM_SIGNING_KEY_ID', 'REPLACE_WITH_CF_SIGNING_KEY_ID'));
}
if (!defined('CNM_CF_STREAM_SIGNING_KEY')) {
    define('CNM_CF_STREAM_SIGNING_KEY', cnm_env_or_default('CNM_CF_STREAM_SIGNING_KEY', 'REPLACE_WITH_CF_SIGNING_PRIVATE_KEY'));
}
// Runtime aliases consumed directly by CloudHlsMediaProvider
if (!defined('CNM_CLOUDFLARE_ACCOUNT_ID')) {
    define('CNM_CLOUDFLARE_ACCOUNT_ID', cnm_env_or_default('CNM_CLOUDFLARE_ACCOUNT_ID', CNM_CF_STREAM_ACCOUNT_ID));
}
if (!defined('CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN')) {
    define('CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN', cnm_env_or_default('CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN', CNM_CF_STREAM_CUSTOMER_SUBDOMAIN));
}
if (!defined('CNM_CLOUDFLARE_SIGNING_KEY_ID')) {
    define('CNM_CLOUDFLARE_SIGNING_KEY_ID', cnm_env_or_default('CNM_CLOUDFLARE_SIGNING_KEY_ID', CNM_CF_STREAM_SIGNING_KEY_ID));
}
if (!defined('CNM_CLOUDFLARE_SIGNING_KEY')) {
    define('CNM_CLOUDFLARE_SIGNING_KEY', cnm_env_or_default('CNM_CLOUDFLARE_SIGNING_KEY', CNM_CF_STREAM_SIGNING_KEY));
}

// --- Option B: Bunny Stream ---
if (!defined('CNM_BUNNY_STREAM_LIBRARY_ID')) {
    define('CNM_BUNNY_STREAM_LIBRARY_ID', cnm_env_or_default('CNM_BUNNY_STREAM_LIBRARY_ID', 'REPLACE_WITH_BUNNY_LIBRARY_ID'));
}
if (!defined('CNM_BUNNY_STREAM_API_KEY')) {
    define('CNM_BUNNY_STREAM_API_KEY', cnm_env_or_default('CNM_BUNNY_STREAM_API_KEY', 'REPLACE_WITH_BUNNY_API_KEY'));
}
if (!defined('CNM_BUNNY_STREAM_TOKEN_KEY')) {
    define('CNM_BUNNY_STREAM_TOKEN_KEY', cnm_env_or_default('CNM_BUNNY_STREAM_TOKEN_KEY', 'REPLACE_WITH_BUNNY_TOKEN_KEY'));
}
if (!defined('CNM_BUNNY_STREAM_CDN_HOST')) {
    define('CNM_BUNNY_STREAM_CDN_HOST', cnm_env_or_default('CNM_BUNNY_STREAM_CDN_HOST', 'vz-REPLACE_ME.b-cdn.net'));
}
// Runtime aliases consumed directly by CloudHlsMediaProvider
if (!defined('CNM_BUNNY_LIBRARY_ID')) {
    define('CNM_BUNNY_LIBRARY_ID', cnm_env_or_default('CNM_BUNNY_LIBRARY_ID', CNM_BUNNY_STREAM_LIBRARY_ID));
}
if (!defined('CNM_BUNNY_API_KEY')) {
    define('CNM_BUNNY_API_KEY', cnm_env_or_default('CNM_BUNNY_API_KEY', CNM_BUNNY_STREAM_API_KEY));
}
if (!defined('CNM_BUNNY_TOKEN_KEY')) {
    define('CNM_BUNNY_TOKEN_KEY', cnm_env_or_default('CNM_BUNNY_TOKEN_KEY', CNM_BUNNY_STREAM_TOKEN_KEY));
}
if (!defined('CNM_BUNNY_CDN_HOST')) {
    define('CNM_BUNNY_CDN_HOST', cnm_env_or_default('CNM_BUNNY_CDN_HOST', CNM_BUNNY_STREAM_CDN_HOST));
}
if (!defined('CNM_BUNNY_BIND_IP')) {
    define('CNM_BUNNY_BIND_IP', cnm_env_or_default('CNM_BUNNY_BIND_IP', 'false'));
}

// --- Option C: AWS S3 + CloudFront Signed HLS ---
if (!defined('CNM_S3_HLS_BUCKET')) {
    define('CNM_S3_HLS_BUCKET', cnm_env_or_default('CNM_S3_HLS_BUCKET', 'REPLACE_WITH_S3_HLS_BUCKET'));
}
if (!defined('CNM_S3_HLS_REGION')) {
    define('CNM_S3_HLS_REGION', cnm_env_or_default('CNM_S3_HLS_REGION', 'ap-south-1'));
}
if (!defined('CNM_S3_HLS_ACCESS_KEY')) {
    define('CNM_S3_HLS_ACCESS_KEY', cnm_env_or_default('CNM_S3_HLS_ACCESS_KEY', 'REPLACE_WITH_AWS_ACCESS_KEY_ID'));
}
if (!defined('CNM_S3_HLS_SECRET_KEY')) {
    define('CNM_S3_HLS_SECRET_KEY', cnm_env_or_default('CNM_S3_HLS_SECRET_KEY', 'REPLACE_WITH_AWS_SECRET_ACCESS_KEY'));
}
if (!defined('CNM_S3_HLS_CLOUDFRONT_DOMAIN')) {
    define('CNM_S3_HLS_CLOUDFRONT_DOMAIN', cnm_env_or_default('CNM_S3_HLS_CLOUDFRONT_DOMAIN', 'dREPLACE_ME.cloudfront.net'));
}
if (!defined('CNM_S3_HLS_CLOUDFRONT_KEY_PAIR_ID')) {
    define('CNM_S3_HLS_CLOUDFRONT_KEY_PAIR_ID', cnm_env_or_default('CNM_S3_HLS_CLOUDFRONT_KEY_PAIR_ID', 'REPLACE_WITH_CF_KEY_PAIR_ID'));
}
if (!defined('CNM_S3_HLS_CLOUDFRONT_PRIVATE_KEY')) {
    define('CNM_S3_HLS_CLOUDFRONT_PRIVATE_KEY', cnm_env_or_default('CNM_S3_HLS_CLOUDFRONT_PRIVATE_KEY', 'REPLACE_WITH_CLOUDFRONT_PEM_PRIVATE_KEY'));
}
// Runtime aliases consumed directly by CloudHlsMediaProvider
if (!defined('CNM_S3_ACCESS_KEY')) {
    define('CNM_S3_ACCESS_KEY', cnm_env_or_default('CNM_S3_ACCESS_KEY', CNM_S3_HLS_ACCESS_KEY));
}
if (!defined('CNM_S3_SECRET_KEY')) {
    define('CNM_S3_SECRET_KEY', cnm_env_or_default('CNM_S3_SECRET_KEY', CNM_S3_HLS_SECRET_KEY));
}
if (!defined('CNM_CLOUDFRONT_DOMAIN')) {
    define('CNM_CLOUDFRONT_DOMAIN', cnm_env_or_default('CNM_CLOUDFRONT_DOMAIN', CNM_S3_HLS_CLOUDFRONT_DOMAIN));
}
if (!defined('CNM_CLOUDFRONT_KEY_PAIR_ID')) {
    define('CNM_CLOUDFRONT_KEY_PAIR_ID', cnm_env_or_default('CNM_CLOUDFRONT_KEY_PAIR_ID', CNM_S3_HLS_CLOUDFRONT_KEY_PAIR_ID));
}
if (!defined('CNM_CLOUDFRONT_PRIVATE_KEY')) {
    define('CNM_CLOUDFRONT_PRIVATE_KEY', cnm_env_or_default('CNM_CLOUDFRONT_PRIVATE_KEY', CNM_S3_HLS_CLOUDFRONT_PRIVATE_KEY));
}


/* ============================================================================
 * 3. MESSAGING (WHATSAPP) & TRANSACTIONAL OTP PROVIDERS
 * ============================================================================ */

// WhatsApp provider: 'meta_cloud' | 'interakt' | 'wati'
if (!defined('CNM_WHATSAPP_PROVIDER')) {
    define('CNM_WHATSAPP_PROVIDER', cnm_env_or_default('CNM_WHATSAPP_PROVIDER', 'meta_cloud'));
}
if (!defined('CNM_WHATSAPP_API_KEY')) {
    define('CNM_WHATSAPP_API_KEY', cnm_env_or_default('CNM_WHATSAPP_API_KEY', 'REPLACE_WITH_WHATSAPP_API_KEY'));
}
if (!defined('CNM_WHATSAPP_PHONE_ID')) {
    define('CNM_WHATSAPP_PHONE_ID', cnm_env_or_default('CNM_WHATSAPP_PHONE_ID', 'REPLACE_WITH_WHATSAPP_PHONE_NUMBER_ID'));
}
// Optional: required only when CNM_WHATSAPP_PROVIDER === 'wati'
if (!defined('CNM_WATI_ENDPOINT')) {
    define('CNM_WATI_ENDPOINT', cnm_env_or_default('CNM_WATI_ENDPOINT', ''));
}

// OTP provider: 'msg91' | 'twilio' | 'whatsapp'
if (!defined('CNM_OTP_PROVIDER')) {
    define('CNM_OTP_PROVIDER', cnm_env_or_default('CNM_OTP_PROVIDER', 'msg91'));
}
if (!defined('CNM_OTP_API_KEY')) {
    define('CNM_OTP_API_KEY', cnm_env_or_default('CNM_OTP_API_KEY', 'REPLACE_WITH_OTP_API_KEY'));
}


/* ============================================================================
 * 4. AUTHENTICATION & AUTHENTICATED CRYPTOGRAPHY (AES-256-GCM)
 * ============================================================================ */

// Dedicated 32+ byte random key for CNM\Dashboard\Database\Encryption (AES-256-GCM).
// Generate securely via:  openssl rand -base64 32
if (!defined('CNM_ENCRYPTION_KEY')) {
    define('CNM_ENCRYPTION_KEY', cnm_env_or_default('CNM_ENCRYPTION_KEY', 'REPLACE_WITH_32_PLUS_RANDOM_BYTES_BASE64'));
}

// Google OAuth 2.0 Client (Google Cloud Console -> APIs & Services -> Credentials)
if (!defined('CNM_GOOGLE_OAUTH_CLIENT_ID')) {
    define('CNM_GOOGLE_OAUTH_CLIENT_ID', cnm_env_or_default('CNM_GOOGLE_OAUTH_CLIENT_ID', 'REPLACE_WITH_GOOGLE_OAUTH_CLIENT_ID.apps.googleusercontent.com'));
}
if (!defined('CNM_GOOGLE_OAUTH_CLIENT_SECRET')) {
    define('CNM_GOOGLE_OAUTH_CLIENT_SECRET', cnm_env_or_default('CNM_GOOGLE_OAUTH_CLIENT_SECRET', 'REPLACE_WITH_GOOGLE_OAUTH_CLIENT_SECRET'));
}


/* ============================================================================
 * 5. WORDPRESS PRODUCTION HARDENING & EXTERNAL CRON RUNNER
 * ============================================================================ */

if (!defined('WP_ENVIRONMENT_TYPE')) {
    define('WP_ENVIRONMENT_TYPE', cnm_env_or_default('WP_ENVIRONMENT_TYPE', 'production'));
}
if (!defined('WP_DEBUG')) {
    define('WP_DEBUG', false);
}
if (!defined('WP_DEBUG_DISPLAY')) {
    define('WP_DEBUG_DISPLAY', false);
}
if (!defined('WP_DEBUG_LOG')) {
    define('WP_DEBUG_LOG', true);
}
if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
if (!defined('DISALLOW_FILE_EDIT')) {
    define('DISALLOW_FILE_EDIT', true);
}
if (!defined('FORCE_SSL_ADMIN')) {
    define('FORCE_SSL_ADMIN', true);
}

// ============================================================================
// 6. PRODUCTION CRON / SYSTEMD TIMER SNIPPETS (REQUIRED WHEN DISABLE_WP_CRON=true)
// ============================================================================
//
// Primary outbox CLI command: `wp cnm outbox run --batch-size=25`
//
// --- Option 1: Linux crontab (`crontab -u www-data -e`) ---
//
//   # Process CNM transactional outbox every minute (flock prevents overlap)
//   * * * * * /usr/bin/flock -n /tmp/cnm-outbox.lock /usr/local/bin/wp --path=/var/www/cnm/public cnm outbox run --batch-size=25 >> /var/log/cnm/outbox.log 2>&1
//
//   # Process remaining due WordPress cron hooks every 5 minutes
//   */5 * * * * /usr/bin/flock -n /tmp/cnm-wpcron.lock /usr/local/bin/wp --path=/var/www/cnm/public cron event run --due-now >> /var/log/cnm/wp-cron.log 2>&1
//
// --- Option 2: systemd service + timer ---
//
//   # /etc/systemd/system/cnm-outbox.service
//   [Unit]
//   Description=CNM Student Dashboard Transactional Outbox Worker
//   After=network.target mysql.service
//
//   [Service]
//   Type=oneshot
//   User=www-data
//   Group=www-data
//   EnvironmentFile=/etc/cnm/production.env
//   WorkingDirectory=/var/www/cnm/public
//   ExecStart=/usr/local/bin/wp cnm outbox run --batch-size=25 --lease-duration=300
//   TimeoutStartSec=55
//
//   # /etc/systemd/system/cnm-outbox.timer
//   [Unit]
//   Description=Run CNM Outbox Worker every minute
//
//   [Timer]
//   OnBootSec=30s
//   OnUnitActiveSec=60s
//   AccuracySec=5s
//   Unit=cnm-outbox.service
//
//   [Install]
//   WantedBy=timers.target
//
//   # Enable with:
//   #   sudo systemctl daemon-reload && sudo systemctl enable --now cnm-outbox.timer
// ============================================================================
