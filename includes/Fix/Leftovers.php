<?php
/**
 * Hidden calls to other servers (features X3 and X4): Gravatar, WordPress emoji, DNS prefetch to s.w.org.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

use CookieSure\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each switch is independent and off until the site owner turns it on.
 */
final class Leftovers {

	/**
	 * Registers the hooks for the switches that are on.
	 */
	public static function register() {
		if ( Settings::get( 'gravatar_off' ) ) {
			add_filter( 'get_avatar_url', array( __CLASS__, 'avatar_url' ), 20 );
		}
		if ( Settings::get( 'emoji_off' ) ) {
			add_action( 'init', array( __CLASS__, 'no_emoji' ) );
		}
		if ( Settings::get( 'prefetch_off' ) ) {
			add_filter( 'wp_resource_hints', array( __CLASS__, 'no_wp_org_hints' ), 20 );
		}
	}

	/**
	 * Gravatar URLs become one local default avatar.
	 *
	 * @param string $url Avatar URL.
	 * @return string
	 */
	public static function avatar_url( $url ) {
		$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
		if ( 'gravatar.com' === $host || '.gravatar.com' === substr( $host, -13 ) ) {
			return COOKIESURE_URL . 'assets/front/avatar.svg';
		}
		return $url;
	}

	/**
	 * Removes the emoji script and styles WordPress loads from s.w.org.
	 */
	public static function no_emoji() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'embed_head', 'print_emoji_detection_script' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * Drops resource hints to WordPress.org servers.
	 *
	 * @param array $urls Hint URLs (strings or arrays with href).
	 * @return array
	 */
	public static function no_wp_org_hints( $urls ) {
		return array_values(
			array_filter(
				$urls,
				static function ( $u ) {
					$href = is_array( $u ) ? ( isset( $u['href'] ) ? $u['href'] : '' ) : (string) $u;
					return false === stripos( $href, 's.w.org' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- removes the s.w.org DNS prefetch, nothing is loaded from it.
				}
			)
		);
	}
}
