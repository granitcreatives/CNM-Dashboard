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
define( 'AUTH_KEY',          '(M rNQt+Joe)5S4Py-(A@>0=DT^DgM!5-]iZf+z a:Y&uzbAVZxMF%M5De4Jph<r' );
define( 'SECURE_AUTH_KEY',   'E<m|cJ5;&)UC(FrM6FSB}1J^N,/wZ.N[3FgC=rPS2=Ly|->Y>o(T3ErO+mKG;E.l' );
define( 'LOGGED_IN_KEY',     'VVMU#T8/L~~f8}jjAg`&RayL+~fnB>S!+*~z8kMy*lWui9*4*.9.p@OG#q8oyS&y' );
define( 'NONCE_KEY',         'A^veEyTEgwv.~xf#.,5cs3d#n]29@-4& ^cvY _(^?XI|}.vz@C_+diN+A]9~%<b' );
define( 'AUTH_SALT',         'I/HLbsi;+@(a7;n+edX4m;Ks^l*tEv].DfhqEGf,z5{ vE> ^yAC81qh5~Z5qXrI' );
define( 'SECURE_AUTH_SALT',  'm4m8juaSmNYm?CF/#Ar3#$#D[w[F*J/J:>8oB8>Ei2|BHE2l>KD$BFhB-yCZ>@4A' );
define( 'LOGGED_IN_SALT',    '@piu^y?EdXzy|>*:L=uD`p~FBqafD[pGP^1$@l&gB .b0I1&o[,E~2h+R2Z#FmPd' );
define( 'NONCE_SALT',        '&/VRG&)%Bd6]x[IbC1i<^dEsDGp*vQvQn%N}D@stxW5~m)iQ<8`Gm{F~idbIzy(9' );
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
