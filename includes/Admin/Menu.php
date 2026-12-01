<?php
/**
 * Admin menu, the admin app container and its assets.
 *
 * @package CookieSure
 */

namespace CookieSure\Admin;

use CookieSure\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One top-level menu with a submenu per tab. Every page renders the same React app on the matching tab.
 */
final class Menu {

	const CAP = 'manage_options';

	/**
	 * Hook suffixes of our pages, to load assets only there.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Registers the hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( COOKIESURE_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Tab id => [page slug, menu label].
	 *
	 * @return array
	 */
	public static function tabs() {
		return array(
			'health'   => array( 'cookiesure', __( 'Health', 'cookiesure' ) ),
			'scan'     => array( 'cookiesure-scan', __( 'Scan', 'cookiesure' ) ),
			'fixes'    => array( 'cookiesure-fixes', __( 'Fixes', 'cookiesure' ) ),
			'banner'   => array( 'cookiesure-banner', __( 'Banner', 'cookiesure' ) ),
			'stats'    => array( 'cookiesure-stats', __( 'Stats', 'cookiesure' ) ),
			'log'      => array( 'cookiesure-log', __( 'Log', 'cookiesure' ) ),
			'settings' => array( 'cookiesure-settings', __( 'Settings', 'cookiesure' ) ),
		);
	}

	/**
	 * Adds the menu and submenus.
	 */
	public function add_pages() {
		$brand         = \CookieSure\Plugin::brand();
		$this->hooks[] = add_menu_page(
			$brand['name'],
			$brand['name'],
			self::CAP,
			'cookiesure',
			array( $this, 'render' ),
			$brand['icon'] ? $brand['icon'] : $this->menu_icon(),
			81
		);
		foreach ( self::tabs() as $tab => $def ) {
			$this->hooks[] = add_submenu_page( 'cookiesure', $def[1] . ' ‹ ' . $brand['name'], $def[1], self::CAP, $def[0], array( $this, 'render' ) );
		}
	}

	/**
	 * White symbol for the dark admin menu (WordPress recolours it to match the admin scheme).
	 *
	 * @return string
	 */
	private function menu_icon() {
		// The "c" with the check inside (same as the floating button). Fill-only paths on a 20 px grid: WordPress recolours
		// menu icons by rewriting fill attributes (svg-painter), so a stroke stays grey; the check is drawn as a filled outline.
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M14.657 4.343A8 8 0 1 0 14.657 15.657L12.111 13.111A4.4 4.4 0 1 1 12.111 6.889ZM11.584 5.616a1.8 1.8 0 1 0 3.6 0a1.8 1.8 0 1 0 -3.6 0ZM11.584 14.384a1.8 1.8 0 1 0 3.6 0a1.8 1.8 0 1 0 -3.6 0Z"/><path fill="#a7aaad" d="M7.236 9.464L8.4 10.627L10.964 8.064A0.9 0.9 0 0 1 12.236 9.336L8.4 13.173L5.964 10.736A0.9 0.9 0 0 1 7.236 9.464Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress menu icons are passed as a base64 data URI.
	}

	/**
	 * Tab for the current admin page.
	 *
	 * @return string
	 */
	private function current_tab() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		foreach ( self::tabs() as $tab => $def ) {
			if ( $def[0] === $page ) {
				return $tab;
			}
		}
		return 'health';
	}

	/**
	 * Admin page: an empty container the React app fills.
	 */
	public function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// .wp-header-end keeps other plugins' admin notices above our app instead of after our first heading.
		echo '<div class="wrap cookiesure-wrap"><hr class="wp-header-end"><div id="cookiesure-admin" data-tab="' . esc_attr( $this->current_tab() ) . '"><noscript>' . esc_html__( 'CookieSure needs JavaScript in the admin.', 'cookiesure' ) . '</noscript></div></div>';
	}

	/**
	 * Loads the admin app on our pages only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		$asset_file = COOKIESURE_DIR . 'assets/admin/index.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
			'version'      => COOKIESURE_VERSION,
		);

		wp_enqueue_style( 'cookiesure-manrope', COOKIESURE_URL . 'assets/fonts/manrope.css', array(), COOKIESURE_VERSION );
		wp_enqueue_style( 'cookiesure-admin', COOKIESURE_URL . 'assets/admin/index.css', array( 'cookiesure-manrope' ), $asset['version'] );
		wp_style_add_data( 'cookiesure-admin', 'rtl', 'replace' );
		wp_enqueue_script( 'cookiesure-admin', COOKIESURE_URL . 'assets/admin/index.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'cookiesure-admin', 'cookiesure' );

		$tabs = array();
		foreach ( self::tabs() as $tab => $def ) {
			$tabs[] = array(
				'id'    => $tab,
				'label' => $def[1],
				'url'   => admin_url( 'admin.php?page=' . $def[0] ),
			);
		}
		$data = array(
			'version'  => COOKIESURE_VERSION,
			'tab'      => $this->current_tab(),
			'tabs'     => $tabs,
			'settings' => Settings::all(),
			'proUrl'   => 'https://cookiesure.com/pro/',
			'home'     => add_query_arg( 'cookiesure_scan', '1', home_url( '/' ) ),
			'brand'    => \CookieSure\Plugin::brand(),
			'flags'    => add_query_arg( 'ver', \CookieSure\Plugin::ver( 'assets/flags.webp' ), COOKIESURE_URL . 'assets/flags.webp' ),
		);
		if ( 'banner' === $data['tab'] ) {
			// The live preview uses the real banner stylesheet.
			wp_enqueue_style( 'cookiesure-banner', COOKIESURE_URL . 'assets/front/banner.css', array(), \CookieSure\Plugin::ver( 'assets/front/banner.css' ) );
			$data['banner'] = array(
				'texts'   => \CookieSure\Banner\Front::texts(),
				'presets' => \CookieSure\Banner\Design::presets(),
				'policy'  => (bool) get_privacy_policy_url(),
				'home'    => add_query_arg( 'cookiesure_scan', '1', home_url( '/' ) ),
			);
		}
		/**
		 * Filters the data the admin app starts with. Add-ons (CookieSure Pro) add their own keys here.
		 *
		 * @param array $data Admin app data.
		 */
		$data = apply_filters( 'cookiesure_admin_data', $data );
		wp_add_inline_script( 'cookiesure-admin', 'window.cookiesureAdmin = ' . wp_json_encode( $data ) . ';', 'before' );

		/**
		 * Fires after the admin app is enqueued on a CookieSure page, so add-ons can load their parts after it.
		 *
		 * @param string $tab Current tab id.
		 */
		do_action( 'cookiesure_admin_enqueue', $data['tab'] );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=cookiesure' ) ) . '">' . esc_html__( 'Open CookieSure', 'cookiesure' ) . '</a>' );
		return $links;
	}
}
