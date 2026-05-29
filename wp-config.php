<?php
/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the website, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * ABSPATH
 *
 * @link https://developer.wordpress.org/advanced-administration/wordpress/wp-config/
 *
 * @package WordPress
 */
/* That's all, stop editing! Happy publishing. */
if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'ngrok-free.dev') !== false) {

    $_SERVER['HTTPS'] = 'on';

    define('WP_HOME', 'https://' . $_SERVER['HTTP_HOST'] . '/fpan');
    define('WP_SITEURL', 'https://' . $_SERVER['HTTP_HOST'] . '/fpan');

    define('FORCE_SSL_ADMIN', true);

    if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) &&
        $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') {
        $_SERVER['HTTPS'] = 'on';
    }
}
// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', 'fpan' );

/** Database username */
define( 'DB_USER', 'root' );

/** Database password */
define( 'DB_PASSWORD', '' );

/** Database hostname */
define( 'DB_HOST', 'localhost' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8mb4' );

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
define( 'AUTH_KEY',         '^feN2cbGPfcEsT.vk/&HV*3.Dlw*Mv#]xJl@fq=CV:-a;T%#y:<]mZT9#mg6pzPA' );
define( 'SECURE_AUTH_KEY',  '!;g }`VE.F-Y&MLfk,ykP2Oz<bAEea~2,}taZ+uY}U*6/.[BF`=ZN/~nC#dpzgp|' );
define( 'LOGGED_IN_KEY',    '_4,{[x_*~Gp|zIjYAbThUH=sbN$n.!k(hJ0)VCy,7e`(~Fb].zD6nGwR0x4R;CL4' );
define( 'NONCE_KEY',        'u8U3L_ifMISDIFLUO$6|_ L1ZbYtqy)x}/=8g,+57]J<XgXZT}c!xa-1_l#TylWA' );
define( 'AUTH_SALT',        'x&Q@01w8Z/*iVz5w)5{pJ/v6#O.6NTQlpByUP-Z@ju^AL 0J>U+0i4=aE $WZ5;p' );
define( 'SECURE_AUTH_SALT', 'x)K,<-SWQlv(g8w_p.2&}oL/t~Kh.+MA(^VGL ?w*HZr.6fhnC0[?K5opGVv)X5c' );
define( 'LOGGED_IN_SALT',   '?o<!zu4.SMC_NEg= z25iBPh)MqS7>uvo)/t~{=h59^IWJ28&G(7*EGSr@P!hBt`' );
define( 'NONCE_SALT',       '@nA@)1LM|?PhJX4hGr-mEyM|VCH~>lM,WL?ZQzAq?^Ww=E{rV4r=g3B+4y~b#|k;' );

/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 *
 * At the installation time, database tables are created with the specified prefix.
 * Changing this value after WordPress is installed will make your site think
 * it has not been installed.
 *
 * @link https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#table-prefix
 */
$table_prefix = 'wp_';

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
 * @link https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/
 */
/* Add any custom values between this line and the "stop editing" line. */

/**
 * Local development environment.
 * Required for Application Passwords on http://localhost (no HTTPS on XAMPP).
 *
 * @link https://developer.wordpress.org/apis/wp-config-php/#wp-environment-type
 */
define( 'WP_ENVIRONMENT_TYPE', 'local' );

define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
@ini_set( 'display_errors', '0' );



/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
