<?php
/**
 * Works next to page builders and cache / optimisation plugins.
 *
 * @package CookieSure
 */

namespace CookieSure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two jobs:
 * 1. Page builder editors and previews get the page untouched (no banner, no blocking, no counting),
 *    so editors can see and edit their videos and scripts.
 * 2. Optimisation plugins must not combine, defer or delay CookieSure's own scripts: the guard has to run
 *    first and the banner must show without waiting for a click or scroll.
 */
final class Compat {

	/**
	 * Script attributes that most optimisers (LiteSpeed, SiteGround, Cloudflare Rocket Loader, WP Rocket) skip.
	 */
	const SKIP_ATTRS = array(
		'data-no-optimize' => '1',
		'data-no-defer'    => '1',
		'data-no-minify'   => '1',
		'data-cfasync'     => 'false',
		'nowprocket'       => true,
	);

	/**
	 * Registers hooks.
	 */
	public static function register() {
		// WP Rocket.
		add_filter( 'rocket_exclude_js', array( __CLASS__, 'add_paths' ) );
		add_filter( 'rocket_exclude_defer_js', array( __CLASS__, 'add_paths' ) );
		add_filter( 'rocket_delay_js_exclusions', array( __CLASS__, 'add_patterns' ) );
		add_filter( 'rocket_exclude_inline_js', array( __CLASS__, 'add_patterns' ) );
		// LiteSpeed Cache.
		add_filter( 'litespeed_optimize_js_excludes', array( __CLASS__, 'add_patterns' ) );
		add_filter( 'litespeed_optm_js_defer_exc', array( __CLASS__, 'add_patterns' ) );
		// Autoptimize.
		add_filter( 'autoptimize_filter_js_exclude', array( __CLASS__, 'add_to_list' ) );
		// W3 Total Cache.
		add_filter( 'w3tc_minify_js_do_tag_minification', array( __CLASS__, 'w3tc' ), 10, 2 );
		// SiteGround Optimizer (script handles).
		add_filter( 'sgo_js_minify_exclude', array( __CLASS__, 'add_handles' ) );
		add_filter( 'sgo_javascript_combine_exclude', array( __CLASS__, 'add_handles' ) );
		add_filter( 'sgo_js_async_exclude', array( __CLASS__, 'add_handles' ) );
		// Attributes on our enqueued banner script.
		add_filter( 'wp_script_attributes', array( __CLASS__, 'script_attributes' ) );
		add_filter( 'wp_inline_script_attributes', array( __CLASS__, 'script_attributes' ) );
	}

	/**
	 * True inside a page builder editor, its preview frame, or the Customizer preview.
	 *
	 * @return bool
	 */
	public static function is_builder() {
		// Only for people who can edit: a visitor adding ?elementor-preview must not switch off the blocking.
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only checks of builder query flags.
		foreach ( array( 'elementor-preview', 'et_fb', 'et_pb_preview', 'fl_builder', 'ct_builder', 'brizy-edit-iframe', 'vcv-editable', 'tve', 'breakdance_iframe', 'bricks' ) as $flag ) {
			if ( isset( $_GET[ $flag ] ) ) {
				return true;
			}
		}
		// phpcs:enable
		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			return true;
		}
		return class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode();
	}

	/**
	 * Our asset paths (WP Rocket matches file paths).
	 *
	 * @param mixed $list Existing list.
	 * @return array
	 */
	public static function add_paths( $list ) {
		$list = is_array( $list ) ? $list : array();
		// Path part of the real asset URL, so custom plugin folders and subdirectory installs work too.
		$path = (string) wp_parse_url( plugins_url( 'assets/front/', COOKIESURE_FILE ), PHP_URL_PATH );
		if ( '' !== $path ) {
			$list[] = $path . '(.*).js';
		}
		return $list;
	}

	/**
	 * Substring patterns (ids, file names, inline content).
	 *
	 * @param mixed $list Existing list.
	 * @return array
	 */
	public static function add_patterns( $list ) {
		$list = is_array( $list ) ? $list : array();
		return array_merge( $list, array( 'cookiesure', 'CookieSure' ) );
	}

	/**
	 * Autoptimize uses a comma-separated string.
	 *
	 * @param mixed $list Existing list.
	 * @return string
	 */
	public static function add_to_list( $list ) {
		$list = is_string( $list ) ? trim( $list ) : '';
		return ( '' === $list ? '' : rtrim( $list, ', ' ) . ', ' ) . 'cookiesure';
	}

	/**
	 * W3TC: leave our script tags alone.
	 *
	 * @param bool   $do  Minify this tag.
	 * @param string $tag Script tag.
	 * @return bool
	 */
	public static function w3tc( $do, $tag ) {
		return false !== stripos( (string) $tag, 'cookiesure' ) ? false : $do;
	}

	/**
	 * Script handles.
	 *
	 * @param mixed $list Existing list.
	 * @return array
	 */
	public static function add_handles( $list ) {
		$list = is_array( $list ) ? $list : array();
		return array_merge( $list, array( 'cookiesure-guard', 'cookiesure-banner', 'cookiesure-embed' ) );
	}

	/**
	 * Adds the skip attributes to our front-end script tags.
	 *
	 * @param array $attrs Attributes.
	 * @return array
	 */
	public static function script_attributes( $attrs ) {
		if ( isset( $attrs['id'] ) && 0 === strpos( (string) $attrs['id'], 'cookiesure' ) && ! is_admin() ) {
			$attrs = array_merge( $attrs, self::SKIP_ATTRS );
		}
		return $attrs;
	}
}
