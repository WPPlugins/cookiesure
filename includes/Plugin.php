<?php
/**
 * Wires every part of CookieSure together.
 *
 * @package CookieSure
 */

namespace CookieSure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap (singleton).
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks the boot on plugins_loaded.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'boot' ) );
	}

	/**
	 * Starts the plugin parts.
	 */
	public function boot() {
		Installer::maybe_upgrade();

		add_action( 'rest_api_init', array( new Admin\Rest(), 'register' ) );
		add_action( 'init', array( $this, 'scan_view' ) );
		Fix\Fonts::register();
		Fix\Embeds::register();
		Fix\Leftovers::register();
		Banner\Front::register();
		Stats\Counter::register();
		Declaration::register();
		Compat::register();

		if ( is_admin() ) {
			( new Admin\Menu() )->register();
			Admin\Dashboard::register();
			add_action( 'admin_notices', array( Installer::class, 'notice' ) );
		}
	}

	/**
	 * Name and menu icon the plugin shows. Add-ons (CookieSure Pro white label) can change them.
	 *
	 * @return array{name:string,icon:string,hide_pro:bool}
	 */
	public static function brand() {
		$brand = apply_filters(
			'cookiesure_brand',
			array(
				'name'     => 'CookieSure',
				'icon'     => '',
				'hide_pro' => false,
			)
		);
		$brand['name'] = '' === trim( (string) $brand['name'] ) ? 'CookieSure' : (string) $brand['name'];
		return $brand;
	}

	/**
	 * Version string for a front-end file: plugin version + the file's change time, so CDNs and
	 * browser caches pick up a changed file even when the plugin version stays the same.
	 *
	 * @param string $rel Path under the plugin folder.
	 * @return string
	 */
	public static function ver( $rel ) {
		$file = COOKIESURE_DIR . $rel;
		return COOKIESURE_VERSION . ( file_exists( $file ) ? '.' . filemtime( $file ) : '' );
	}

	/**
	 * Pages loaded by the admin scan (?cookiesure_scan=1) show what a visitor sees: no admin bar,
	 * because its Gravatar avatar would be reported as a third-party request on every page.
	 */
	public function scan_view() {
		if ( isset( $_GET['cookiesure_scan'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display switch for admins.
			add_filter( 'show_admin_bar', '__return_false' );
		}
	}
}
