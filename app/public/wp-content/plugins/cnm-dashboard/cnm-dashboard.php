<?php
/**
 * Plugin Name: CNM Student Dashboard
 * Description: A production-grade WordPress SaaS student dashboard.
 * Version: 1.0.0
 * Author: Antigravity
 * Text Domain: cnm-dashboard
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'CNM_DASHBOARD_DIR' ) ) {
	define( 'CNM_DASHBOARD_DIR', plugin_dir_path( __FILE__ ) );
}

// 1. Load Autoloader & Helpers
require_once plugin_dir_path( __FILE__ ) . 'app/Autoloader.php';
require_once plugin_dir_path( __FILE__ ) . 'app/helpers.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/i18n-hinglish.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/student-settings-helper.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/student-account-helper.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/student-trial-helper.php';

// 2. Initialize Autoloading
\CNM\Dashboard\App\Autoloader::register();
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\App\\', plugin_dir_path( __FILE__ ) . 'app' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Includes\\', plugin_dir_path( __FILE__ ) . 'includes' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Modules\\', plugin_dir_path( __FILE__ ) . 'modules' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Routing\\', plugin_dir_path( __FILE__ ) . 'app/Routing' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Database\\', plugin_dir_path( __FILE__ ) . 'app/Database' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Database\\', plugin_dir_path( __FILE__ ) . 'database' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Services\\', plugin_dir_path( __FILE__ ) . 'app/Services' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Contracts\\', plugin_dir_path( __FILE__ ) . 'app/Contracts' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\DTOs\\', plugin_dir_path( __FILE__ ) . 'app/DTOs' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Journey\\', plugin_dir_path( __FILE__ ) . 'app/Journey' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Exceptions\\', plugin_dir_path( __FILE__ ) . 'app/Exceptions' );
\CNM\Dashboard\App\Autoloader::addNamespace( 'CNM\\Dashboard\\Commerce\\', plugin_dir_path( __FILE__ ) . 'app/Commerce' );

// 2b. Register WP-CLI Operational Commands (`wp cnm ...`, safe no-op outside WP_CLI)
\CNM\Dashboard\App\CLI\CnmCliCommands::register();

// 3. Initialize the Application Kernel
add_action( 'plugins_loaded', function() {
    try {
        $app = new \CNM\Dashboard\App\Application( plugin_dir_path( __FILE__ ) );
        $app->boot();
    } catch ( \Exception $e ) {
        error_log( 'CNM Student Dashboard Bootstrap Error: ' . $e->getMessage() );
    }
});

// 4. Register Database Setup & Plugin Lifecycle Hooks
register_activation_hook( __FILE__, function() {
    \CNM\Dashboard\Database\TableInstaller::install();
    $worker = new \CNM\Dashboard\Services\OutboxWorkerService();
    $worker->registerScheduleHook();
    $worker->scheduleWorker();
});

register_deactivation_hook( __FILE__, function() {
    $worker = new \CNM\Dashboard\Services\OutboxWorkerService();
    $worker->clearSchedule();
    if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
        wp_clear_scheduled_hook( 'cnm_parent_weekly_digest_cron' );
    }
});

// 4c. Weekly Parent Digest & Inactivity Alert WP-Cron Handler
add_filter( 'cron_schedules', function( array $schedules ): array {
    if ( ! isset( $schedules['weekly'] ) ) {
        $schedules['weekly'] = [
            'interval' => 7 * DAY_IN_SECONDS,
            'display'  => 'Once Weekly',
        ];
    }
    return $schedules;
});
add_action( 'cnm_parent_weekly_digest_cron', function() {
    try {
        if ( class_exists( '\CNM\Dashboard\Services\Parent\ParentDigestService' ) ) {
            $svc = new \CNM\Dashboard\Services\Parent\ParentDigestService();
            $svc->runScheduledWeeklyDigests();
        }
    } catch ( \Throwable $e ) {
        error_log( 'CNM Parent Weekly Digest Cron Error: ' . $e->getMessage() );
    }
});
add_action( 'init', function() {
    if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) ) {
        if ( ! wp_next_scheduled( 'cnm_parent_weekly_digest_cron' ) ) {
            wp_schedule_event( time() + 300, 'weekly', 'cnm_parent_weekly_digest_cron' );
        }
    }
});

// Auto-upgrade schema on plugins_loaded when version is behind target (Priority 5, before Application::boot at Priority 10)
add_action( 'plugins_loaded', function() {
    cnm_ensure_parent_roles_registered();
    cnm_ensure_staff_roles_registered();
    try {
        $versionManager = new \CNM\Dashboard\Database\VersionManager();
        $targetVersion = \CNM\Dashboard\Database\TableInstaller::TARGET_SCHEMA_VERSION;
        if ( $versionManager->needsUpgrade( $targetVersion ) ) {
            \CNM\Dashboard\Database\TableInstaller::install();
        }
    } catch ( \Throwable $e ) {
        error_log( 'CNM Student Dashboard Migration Auto-Upgrade Failed: ' . $e->getMessage() );
    }
}, 5 );

// 4a. Enforce cnm_account_disabled globally across wp-login.php, XML-RPC, and custom sign-on
add_filter( 'authenticate', function( $user, $username, $password ) {
    if ( $user instanceof \WP_User && ! empty( $user->ID ) ) {
        if ( get_user_meta( (int) $user->ID, 'cnm_account_disabled', true ) ) {
            return new \WP_Error(
                'cnm_account_disabled',
                __( 'Your account has been disabled. Please contact the administrator.', 'cnm-dashboard' )
            );
        }
    }
    return $user;
}, 99, 3 );

// 4a-2. Redirect root `/` away from stock WP theme ("Hello world!") to role-appropriate CNM route
add_action( 'template_redirect', function() {
    if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
        return;
    }
    // Never intercept post/page/preview/rest_route/feed/search query requests
    if ( ! empty( $_GET['p'] ) || ! empty( $_GET['page_id'] ) || ! empty( $_GET['preview'] ) || ! empty( $_GET['rest_route'] ) || ! empty( $_GET['feed'] ) || ! empty( $_GET['s'] ) ) {
        return;
    }

    $reqUri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
    $reqPath = (string) ( parse_url( $reqUri, PHP_URL_PATH ) ?: '' );
    $homePath = (string) ( parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
    $normReq = '/' . trim( $reqPath, '/' );
    $normHome = '/' . trim( $homePath, '/' );

    if ( $normReq !== $normHome ) {
        return;
    }
    if ( ! ( is_front_page() || is_home() ) ) {
        return;
    }

    if ( is_user_logged_in() ) {
        $user = wp_get_current_user();
        if ( $user && ! empty( $user->ID ) && get_user_meta( (int) $user->ID, 'cnm_account_disabled', true ) ) {
            if ( class_exists( '\WP_Session_Tokens' ) ) {
                \WP_Session_Tokens::get_instance( (int) $user->ID )->destroy_all();
            }
            wp_logout();
            wp_redirect( home_url( '/login?error=account_disabled' ), 302 );
            exit;
        }

        $roles = ( $user && isset( $user->roles ) ) ? (array) $user->roles : [];
        if ( user_can( $user, 'manage_options' ) || in_array( 'administrator', $roles, true ) ) {
            $target = home_url( '/admin' );
        } elseif ( cnm_user_has_parent_role( $user ) ) {
            $target = home_url( '/parent' );
        } elseif ( \CNM\Dashboard\Services\Auth\AuthorizationService::isAnyStaffUser( $user ) ) {
            $target = \CNM\Dashboard\Services\Auth\AuthorizationService::getStaffPrimaryAdminUrl( $user );
        } else {
            $target = home_url( '/dashboard' );
        }
    } else {
        $target = home_url( '/plans' );
    }

    wp_redirect( $target, 302 );
    exit;
}, 1 );

// 4b. Track first and latest login for student operational journey
add_action( 'wp_login', function( $user_login, $user ) {
    if ( $user && isset( $user->ID ) ) {
        $now = current_time( 'mysql' );
        if ( ! get_user_meta( $user->ID, 'cnm_first_login_at', true ) ) {
            update_user_meta( $user->ID, 'cnm_first_login_at', $now );
        }
        update_user_meta( $user->ID, 'cnm_last_login', $now );
        try {
            $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
            $journeyService->syncStaffTasks( (int) $user->ID );
        } catch ( \Throwable $e ) {
            error_log( 'CNM Login Journey Sync Error: ' . $e->getMessage() );
        }
    }
}, 10, 2 );

// 5. Cleanup ALL student/user PII & telemetry across 84+ wp_cnm_* tables upon user deletion
//    while anonymizing statutory GST invoices & commercial orders (Section 36 CGST Act retention).
add_action( 'deleted_user', function( $userId ) {
    try {
        $dpdp = new \CNM\Dashboard\Services\Privacy\DpdpComplianceService();
        $dpdp->cleanupUserDataOnDeletion( (int) $userId );
    } catch ( \Throwable $e ) {
        error_log( 'CNM User Deletion DPDP Cleanup Error: ' . $e->getMessage() );
    }
});

// 5b. Register WordPress native Privacy Tools (DPDP Act 2023 Exporter & Eraser)
\CNM\Dashboard\Services\Privacy\DpdpComplianceService::registerWpPrivacyHooks();

// Global email settings and custom sender attributes
// Universal test notification suppression: covers web requests, REST API, workers, and CLI
add_filter('pre_wp_mail', function($null, $atts = []) {
    if (get_option('cnm_test_suppress_notifications', false)) {
        return false;
    }
    $to = $atts['to'] ?? '';
    if (is_array($to)) {
        $to = implode(',', $to);
    }
    if (str_contains((string)$to, '@cnm-local-test.internal') || str_contains((string)$to, 'test_se_stud_')) {
        return false;
    }
    return $null;
}, 10, 2);

add_filter( 'wp_mail_from', function( $email ) {
    return 'noreply@cnmlearning.com';
});

add_filter( 'wp_mail_from_name', function( $name ) {
    return 'CNM Student Dashboard';
});

// Global variables to track the last configured SMTP details for diagnostics
global $cnm_last_smtp_host, $cnm_last_smtp_port;
$cnm_last_smtp_host = '';
$cnm_last_smtp_port = '';

// Force PHPMailer to connect via SMTP directly ONLY in explicit local environment (Mailpit)
add_action( 'phpmailer_init', function( $phpmailer ) {
    global $cnm_last_smtp_host, $cnm_last_smtp_port;

    // Only apply if the mailer is set to default 'mail' (do not overwrite production SMTP plugins)
    if ( $phpmailer->Mailer === 'mail' ) {
        $homeHost = strtolower( (string) ( parse_url( home_url(), PHP_URL_HOST ) ?: '' ) );
        $is_local = ( function_exists( 'wp_get_environment_type' ) && wp_get_environment_type() === 'local' ) ||
                    ( $homeHost === 'cnm-student-dashboard.local' );

        if ( $is_local ) {
            $smtp_host = ini_get( 'SMTP' ) ?: 'localhost';
            $smtp_port = (int) ( ini_get( 'smtp_port' ) ?: 10001 );
            if ( $smtp_host && $smtp_port ) {
                $phpmailer->isSMTP();
                $phpmailer->Host = $smtp_host;
                $phpmailer->Port = $smtp_port;
                $phpmailer->SMTPAuth = false;
                
                // Disable automatic STARTTLS upgrade and SSL verification for local self-signed certs/Mailpit
                $phpmailer->SMTPAutoTLS = false;
                $phpmailer->SMTPSecure = '';
                $phpmailer->SMTPOptions = [
                    'ssl' => [
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                        'allow_self_signed' => true
                    ]
                ];
            }
        }
    }

    // Capture settings for diagnostics logging
    $cnm_last_smtp_host = $phpmailer->Host;
    $cnm_last_smtp_port = $phpmailer->Port;
});

// Capture password reset link and replace with branded /reset-password URL
add_filter( 'retrieve_password_message', function( $message, $key, $user_login, $user_data ) {
    $branded_url = home_url( '/reset-password?key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user_login ) );

    // Replace default wp-login.php password reset link with branded URL
    $default_link = network_site_url( "wp-login.php?action=rp&key=$key&login=" . rawurlencode( $user_login ), 'login' );
    if ( strpos( $message, $default_link ) !== false ) {
        $message = str_replace( $default_link, $branded_url, $message );
    } else {
        $message = preg_replace( '#https?://[^\s]+/wp-login\.php\?action=rp[^\s]+#i', $branded_url, $message );
    }

    return $message;
}, 10, 4 );

// Trace and log verbose email delivery failure details
add_action( 'wp_mail_failed', function( $error ) {
    global $cnm_last_smtp_host, $cnm_last_smtp_port;

    $error_data = $error->get_error_data();
    $to = isset( $error_data['to'] ) ? implode( ', ', (array) $error_data['to'] ) : 'Unknown';
    $subject = isset( $error_data['subject'] ) ? $error_data['subject'] : 'Unknown';

    error_log( sprintf(
        "CNM EMAIL FAILURE - Recipient: %s | Subject: %s | SMTP Host: %s | SMTP Port: %s | Status: Failed | Error Message: %s",
        $to,
        $subject,
        $cnm_last_smtp_host ?: 'Default/OS',
        $cnm_last_smtp_port ?: 'Default/OS',
        $error->get_error_message()
    ));
});

