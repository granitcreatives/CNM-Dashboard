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

// 1. Load Autoloader & Helpers
require_once plugin_dir_path( __FILE__ ) . 'app/Autoloader.php';
require_once plugin_dir_path( __FILE__ ) . 'app/helpers.php';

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

// 3. Initialize the Application Kernel
add_action( 'plugins_loaded', function() {
    try {
        $app = new \CNM\Dashboard\App\Application( plugin_dir_path( __FILE__ ) );
        $app->boot();
    } catch ( \Exception $e ) {
        error_log( 'CNM Student Dashboard Bootstrap Error: ' . $e->getMessage() );
    }
});

// 4. Register Database Setup Hooks
register_activation_hook( __FILE__, [ \CNM\Dashboard\Database\TableInstaller::class, 'install' ] );

