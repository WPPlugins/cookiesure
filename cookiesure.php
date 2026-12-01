<?php
/**
 * Plugin Name:       CookieSure
 * Plugin URI:        https://cookiesure.com/cookie-consent-features/
 * Description:       Fewer cookies, lighter banner. Scans your site, hosts Google Fonts locally, makes embeds click-to-load, counts visitors without cookies and shows a cookie banner only when you need one.
 * Version:           1.0.5
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            CookieSure
 * Author URI:        https://cookiesure.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cookiesure
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'COOKIESURE_VERSION', '1.0.5' );
define( 'COOKIESURE_FILE', __FILE__ );
define( 'COOKIESURE_DIR', plugin_dir_path( __FILE__ ) );
define( 'COOKIESURE_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'CookieSure\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = COOKIESURE_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'CookieSure\\Installer', 'activate' ) );
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'cookiesure_fonts_download' );
		wp_clear_scheduled_hook( 'cookiesure_thumbs_download' );
		wp_clear_scheduled_hook( 'cookiesure_daily' );
	}
);

CookieSure\Plugin::instance();
