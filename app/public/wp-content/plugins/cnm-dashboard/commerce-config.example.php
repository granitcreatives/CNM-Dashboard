<?php
/**
 * CNM Dashboard - Commerce Configuration Example
 *
 * Copy the relevant configuration constants into your wp-config.php or define
 * them as environment variables in your deployment environment.
 *
 * DO NOT commit live credentials, secret keys, or authentication salts into version control.
 */

// Gateway Execution Mode:
// Options: 'actual' (production/live or actual test API) | 'simulation' (local simulated test harness)
// Default when omitted: 'actual' (requires valid credentials)
define('CNM_COMMERCE_GATEWAY_MODE', 'actual');

// Razorpay API Credentials:
// Obtain Key ID and Key Secret from your Razorpay Dashboard (Settings -> API Keys).
// For test transactions, use key starting with 'rzp_test_'.
// For production, use key starting with 'rzp_live_'.
define('CNM_COMMERCE_KEY_ID', 'rzp_test_YOUR_KEY_ID_HERE');
define('CNM_COMMERCE_KEY_SECRET', 'YOUR_KEY_SECRET_HERE');

// Razorpay Webhook Secret:
// Configured in Razorpay Dashboard -> Webhooks -> Add New Webhook.
// Subscribed events: order.paid, payment.captured, payment.failed
define('CNM_COMMERCE_WEBHOOK_SECRET', 'YOUR_WEBHOOK_SECRET_HERE');

/**
 * Alternative: Environment Variables
 * If you prefer configuring through environment variables (e.g. Docker, Heroku, AWS ECS),
 * the plugin also reads the following environment variables if constants are not defined:
 *
 * - CNM_COMMERCE_GATEWAY_MODE
 * - CNM_COMMERCE_KEY_ID
 * - CNM_COMMERCE_KEY_SECRET (or CNM_COMMERCE_GATEWAY_SECRET)
 * - CNM_COMMERCE_WEBHOOK_SECRET
 */
