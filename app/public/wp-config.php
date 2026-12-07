<?php
/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the web site, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * Localized language
 * * ABSPATH
 *
 * @link https://wordpress.org/support/article/editing-wp-config-php/
 *
 * @package WordPress
 */

// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', 'local' );

/** Database username */
define( 'DB_USER', 'root' );

/** Database password */
define( 'DB_PASSWORD', 'root' );

/** Database hostname */
define( 'DB_HOST', 'localhost' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8' );

/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );

/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define( 'AUTH_KEY',          ':}Aa/oL@OeRloE {<v2X5U1xk*&Dj-;_=O7-s5gjd8RletNo~Z8>n.SAyGdgp91+' );
define( 'SECURE_AUTH_KEY',   '3$ rpI%&cY^g[oG?X](>d(cyR>JwyF+WXg1i><)7!Dgx%&XR&1mWvI*Z/L8Vl}3<' );
define( 'LOGGED_IN_KEY',     'X&&kY1LkkWhW/;8yp}tvcM13o>{nn0S)B]{%JR|*9B7!?P)(:?A}}gN9ksg6{?`a' );
define( 'NONCE_KEY',         '[-D1[jR*W3u2qf=ZJKS~/kr!Wso`D[K#T6he`m<6f}B4TiwG|~n`pQ}FO~JX_cAZ' );
define( 'AUTH_SALT',         '$t`Re3i!F$[NIf4T2p`_3n%[cjpj<uDB!I?+l,POm.fQhkS?],Z&JRNfUv s23f&' );
define( 'SECURE_AUTH_SALT',  '([]n?FwQu*g1WCfX_~SZ`nV8ySzLdi~EQ9V#-`dqQ;v.V_&VZzqU8vQ):8zt8P&1' );
define( 'LOGGED_IN_SALT',    'fkZee2e(n6t[|RP,S3C8{//ovFB^R#*X@~VdXyCi`]$e#bz^DZ=eKwL#!~VCN46F' );
define( 'NONCE_SALT',        'Ba49deh=mAHjc%w.e_w_JJM8 J]uuWRveA|q*[kO W%b4dndDx:A!_:g@9yfyTl*' );
define( 'WP_CACHE_KEY_SALT', '0{R+OqMG=[4^p>7){fO}DFDr`x*&>o-kV0XAUB*geE}PCVKSN7V|#<6$`q]J?>B2' );


/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'wp_';


/* Add any custom values between this line and the "stop editing" line. */



/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://wordpress.org/support/article/debugging-in-wordpress/
 */
if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', true );
}
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', true );

define( 'WP_ENVIRONMENT_TYPE', 'local' );

// Controlled Commerce Gateway Test Harness Configuration
// Explicitly enables local simulated test harness in local environment while live merchant credentials remain pending.
if ( ! defined( 'CNM_COMMERCE_GATEWAY_MODE' ) ) {
	define( 'CNM_COMMERCE_GATEWAY_MODE', 'local_simulated_harness' );
}
if ( ! defined( 'CNM_COMMERCE_KEY_ID' ) ) {
	define( 'CNM_COMMERCE_KEY_ID', 'rzp_test_controlled_fixture' );
}
/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
