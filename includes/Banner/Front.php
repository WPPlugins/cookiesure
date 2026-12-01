<?php
/**
 * Puts the banner, the script guard and the blocking on public pages.
 *
 * @package CookieSure
 */

namespace CookieSure\Banner;

use CookieSure\Fix\Buffer;
use CookieSure\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The banner is built in the browser from a JSON config, so cached pages work for every region.
 */
final class Front {

	const COOKIE = 'cookiesure_consent';

	/**
	 * Registers hooks.
	 */
	public static function register() {
		add_action( Log::CRON, array( Log::class, 'purge' ) );
		add_action( 'admin_post_cookiesure_export_log', array( Log::class, 'export' ) );
		if ( ! wp_next_scheduled( Log::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Log::CRON );
		}
		if ( ! Settings::get( 'banner_on' ) ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'head' ), -1000 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_shortcode( 'cookiesure_settings', array( __CLASS__, 'shortcode' ) );
		Buffer::add( array( Blocker::class, 'rewrite' ) );
		if ( Settings::get( 'wp_consent_api' ) ) {
			add_filter( 'wp_get_consent_type', array( __CLASS__, 'consent_type' ) );
			add_filter( 'wp_consent_api_registered_' . plugin_basename( COOKIESURE_FILE ), '__return_true' );
		}
	}

	/**
	 * First thing in <head>: the config and the guard (Consent Mode default + held dynamic scripts).
	 */
	public static function head() {
		if ( is_admin() || is_feed() || \CookieSure\Compat::is_builder() ) {
			return;
		}
		// Registered and printed here (not at the usual head priority) so Consent Mode defaults are set before any tag.
		wp_register_script( 'cookiesure-guard', COOKIESURE_URL . 'assets/front/guard.min.js', array(), \CookieSure\Plugin::ver( 'assets/front/guard.min.js' ), false ); // Readable source: guard.js beside it.
		wp_add_inline_script( 'cookiesure-guard', 'window.cookiesureConfig = ' . wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		wp_print_scripts( 'cookiesure-guard' ); // Compat::script_attributes() adds the skip-optimisation attributes.
	}

	/**
	 * Banner CSS + JS.
	 */
	public static function assets() {
		if ( \CookieSure\Compat::is_builder() ) {
			return;
		}
		$design = Settings::get( 'design' );
		$deps   = array();
		if ( isset( $design['font'] ) && 'manrope' === $design['font'] ) {
			wp_enqueue_style( 'cookiesure-manrope', COOKIESURE_URL . 'assets/fonts/manrope.css', array(), COOKIESURE_VERSION );
			$deps[] = 'cookiesure-manrope';
		}
		wp_enqueue_style( 'cookiesure-banner', COOKIESURE_URL . 'assets/front/banner.css', $deps, \CookieSure\Plugin::ver( 'assets/front/banner.css' ) );
		wp_enqueue_script(
			'cookiesure-banner',
			COOKIESURE_URL . 'assets/front/banner.min.js', // Readable source: banner.js beside it.
			array(),
			\CookieSure\Plugin::ver( 'assets/front/banner.min.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * [cookiesure_settings label="…"]: a button that opens the privacy settings.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'label' => __( 'Privacy settings', 'cookiesure' ) ), $atts, 'cookiesure_settings' );
		return '<button type="button" class="cookiesure-open">' . esc_html( $atts['label'] ) . '</button>';
	}

	/**
	 * WP Consent API: this site asks first.
	 *
	 * @return string
	 */
	public static function consent_type() {
		return 'optin';
	}

	/**
	 * Config read by guard.js and banner.js.
	 *
	 * @return array
	 */
	public static function config() {
		$s      = Settings::all();
		$cfg    = array(
			'v'       => 1,
			'cookie'  => self::COOKIE,
			'layout'  => $s['layout'],
			'd'       => self::look( $s['design'], $s['layout'] ),
			'float'   => (bool) $s['float_button'],
			// "Help us grow": only when the site owner turned it on.
			'credit'  => $s['credit_link'] ? array(
				'url'   => 'https://cookiesure.com/',
				'label' => __( 'Privacy by CookieSure', 'cookiesure' ),
			) : null,
			'gcm'     => (bool) $s['gcm'],
			'wpca'    => (bool) $s['wp_consent_api'],
			'rules'   => $s['regions'],
			'region'  => esc_url_raw( rest_url( 'cookiesure/v1/region' ) ),
			'log'     => esc_url_raw( rest_url( 'cookiesure/v1/consent' ) ),
			'policy'  => esc_url_raw( (string) get_privacy_policy_url() ),
			'block'   => Blocker::guard_patterns(),
			't'       => self::texts(),
		);
		// Own texts win over the translated defaults; empty means "keep the default".
		foreach ( (array) $s['texts'] as $key => $text ) {
			if ( '' !== $text && isset( $cfg['t'][ $key ] ) ) {
				$cfg['t'][ $key ] = $text;
			}
		}
		/**
		 * Filters the banner config before it is printed. Add-ons (CookieSure Pro) add designs and looks here.
		 * Extra keys banner.js understands: d.ff (font family), d.order ('ar' or 'cra'), over (page rules).
		 *
		 * @param array $cfg Config.
		 */
		return apply_filters( 'cookiesure_banner_config', $cfg );
	}

	/**
	 * Default banner texts (translated).
	 *
	 * @return array
	 */
	public static function texts() {
		return array(
			'title'     => __( 'Your privacy, your choice', 'cookiesure' ),
			'message'   => __( 'We use cookies for statistics and ads only if you say yes.', 'cookiesure' ),
			'optout'    => __( 'We use cookies for statistics and ads. You can opt out at any time.', 'cookiesure' ),
			'gpc'       => __( 'Your browser asked us not to sell or share your data, so ads cookies stay off.', 'cookiesure' ),
			'accept'    => __( 'Accept', 'cookiesure' ),
			'reject'    => __( 'Reject', 'cookiesure' ),
			'choose'    => __( 'Choose', 'cookiesure' ),
			'ok'        => __( 'OK', 'cookiesure' ),
			'optoutBtn' => __( 'Opt out', 'cookiesure' ),
			'prefs'     => __( 'Privacy settings', 'cookiesure' ),
			'save'      => __( 'Save choice', 'cookiesure' ),
			'all'       => __( 'Accept all', 'cookiesure' ),
			'none'      => __( 'Reject all', 'cookiesure' ),
			'close'     => __( 'Close', 'cookiesure' ),
			'policy'    => __( 'Cookie policy', 'cookiesure' ),
			'on'        => __( 'Always on', 'cookiesure' ),
			'cats'      => array(
				'necessary'  => array( __( 'Necessary', 'cookiesure' ), __( 'Keeps the site working. Always on.', 'cookiesure' ) ),
				'statistics' => array( __( 'Statistics', 'cookiesure' ), __( 'Counts visits with cookies, like Google Analytics.', 'cookiesure' ) ),
				'marketing'  => array( __( 'Marketing', 'cookiesure' ), __( 'Ads and remarketing, like the Meta Pixel.', 'cookiesure' ) ),
				'media'      => array( __( 'External media', 'cookiesure' ), __( 'Videos, maps and posts from other sites.', 'cookiesure' ) ),
			),
		);
	}

	/**
	 * Banner look for banner.js: colours, font, sizes. Shared with the admin preview.
	 *
	 * @param array  $d      Design settings.
	 * @param string $layout Layout.
	 * @return array
	 */
	public static function look( $d, $layout ) {
		$d     = Design::sanitize( array(), $d );
		$night = Design::presets()['night'];
		$pos   = in_array( $layout, array( 'card', 'toast' ), true ) ? $d['box_pos'] : '';
		return array(
			'c'     => array( $d['bg'], $d['text'], $d['btn'], $d['btn_text'] ),
			'dark'  => $d['auto_dark'] ? array( $night['bg'], $night['text'], $night['btn'], $night['btn_text'] ) : null,
			'r'     => $d['radius'],
			'font'  => $d['font'],
			'cls'   => trim( ( 'compact' === $d['size'] ? 'cs-compact ' : '' ) . ( 'outline' === $d['btn_style'] ? 'cs-outline ' : '' ) . ( $pos ? 'cs-pos-' . $pos : '' ) ),
			'icon'  => $d['icon'],
			'fb'    => array(
				'pos'   => $d['float_pos'],
				'label' => $d['float_label'],
			),
		);
	}
}
