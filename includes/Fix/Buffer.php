<?php
/**
 * One place for every front-end HTML fix (fonts, embeds, held scripts).
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fixes register a callback; they run on the finished HTML of normal page views through WordPress's own
 * template enhancement output buffer (WordPress 6.9+). CookieSure never opens an output buffer itself.
 *
 * Some plugins turn that buffer off for every page (Elementor returns false from
 * wp_should_output_buffer_template_for_enhancement, so that WordPress does not move late-printed styles in
 * classic themes). WordPress takes that styles decision when the style registry is set up. CookieSure asks
 * for the buffer only after that point, on template_redirect, so the styles stay exactly as the other plugin
 * wanted and only the HTML filter below runs.
 */
final class Buffer {

	/**
	 * Callbacks: html => html.
	 *
	 * @var callable[]
	 */
	private static $callbacks = array();

	/**
	 * Adds a callback and hooks the core buffer once.
	 *
	 * @param callable $callback HTML filter.
	 */
	public static function add( $callback ) {
		if ( ! self::$callbacks ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'filter' ) );
			add_action( 'template_redirect', array( __CLASS__, 'request' ), 99 );
		}
		self::$callbacks[] = $callback;
	}

	/**
	 * Whether this view gets the fixes at all.
	 *
	 * @return bool
	 */
	private static function wanted() {
		return ! ( \CookieSure\Compat::is_builder() || is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || is_trackback() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) );
	}

	/**
	 * Makes sure the core buffer runs for this page view, after WordPress has set up its styles.
	 */
	public static function request() {
		if ( ! self::wanted() ) {
			return;
		}
		wp_styles(); // Sets up the style registry now (it fires wp_default_styles), so the styles decision is already taken.
		add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_true', 99 );
	}

	/**
	 * Core filter: the full HTML of a template view.
	 *
	 * @param string $html Output so far.
	 * @return string
	 */
	public static function filter( $html ) {
		return self::wanted() ? self::process( $html ) : $html;
	}

	/**
	 * Runs the callbacks on an HTML document. Pure apart from the callbacks.
	 *
	 * @param string $html Buffered output.
	 * @return string
	 */
	public static function process( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		foreach ( self::$callbacks as $callback ) {
			$out = call_user_func( $callback, $html );
			if ( is_string( $out ) && '' !== $out ) {
				$html = $out;
			}
		}
		return $html;
	}
}
