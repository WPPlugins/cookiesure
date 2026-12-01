<?php
/**
 * Click-to-load embeds (feature X2): wires EmbedHtml into page output.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

use CookieSure\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs in the shared output buffer; adds the tiny embed CSS/JS only to pages that got a placeholder.
 */
final class Embeds {

	const HELD = 'cookiesure_embeds_held';

	/**
	 * Registers hooks when at least one provider is on.
	 */
	public static function register() {
		add_action( Thumbs::CRON, array( Thumbs::class, 'process_queue' ) );
		if ( self::enabled() ) {
			Buffer::add( array( __CLASS__, 'html' ) );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'style' ) );
		}
	}

	/**
	 * Providers that are click-to-load right now.
	 *
	 * @return string[]
	 */
	public static function enabled() {
		/**
		 * Filters the click-to-load providers that are on. Add-ons add their own rules here.
		 *
		 * @param string[] $ids Provider ids.
		 */
		return (array) apply_filters( 'cookiesure_embeds_enabled', (array) Settings::get( 'embeds' ) );
	}

	/**
	 * Output buffer callback.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function html( $html ) {
		$enabled = self::enabled();
		$html    = EmbedHtml::elementor_videos( $html, $enabled );
		$html    = EmbedHtml::replace_iframes( $html, $enabled, array( Thumbs::class, 'url_for' ) );
		$html    = EmbedHtml::block_scripts( $html, $enabled );
		if ( false === strpos( $html, 'cookiesure-embed' ) ) {
			return $html;
		}
		self::remember_held( $html );
		// Only pages with a placeholder get the script; it is added here because only now we know.
		$js = wp_get_script_tag(
			array(
				'id'    => 'cookiesure-embed-js',
				'src'   => esc_url( COOKIESURE_URL . 'assets/front/embed.min.js?ver=' . rawurlencode( \CookieSure\Plugin::ver( 'assets/front/embed.min.js' ) ) ),
				'defer' => true,
			)
		);
		return self::insert_before( $html, '</body>', $js );
	}

	/**
	 * Placeholder styles (under 1 KB gzipped), on every front page while click-to-load is on.
	 */
	public static function style() {
		if ( ! \CookieSure\Compat::is_builder() ) {
			wp_enqueue_style( 'cookiesure-embed', COOKIESURE_URL . 'assets/front/embed.css', array(), \CookieSure\Plugin::ver( 'assets/front/embed.css' ) );
		}
	}

	/**
	 * Remembers which providers were actually held back on pages, so the admin can say so
	 * (a new scan no longer sees them). Writes only when a provider is new.
	 *
	 * @param string $html Page HTML with placeholders.
	 */
	private static function remember_held( $html ) {
		if ( ! preg_match_all( '~data-cookiesure-provider="([a-z]+)"~', $html, $m ) ) {
			return;
		}
		$held = get_option( self::HELD, array() );
		$held = is_array( $held ) ? $held : array();
		$new  = array_diff( array_unique( $m[1] ), $held );
		if ( $new ) {
			update_option( self::HELD, array_values( array_merge( $held, $new ) ), false );
		}
	}

	/**
	 * Inserts markup before the last occurrence of a closing tag (or appends it).
	 *
	 * @param string $html   HTML.
	 * @param string $tag    Closing tag.
	 * @param string $markup Markup.
	 * @return string
	 */
	private static function insert_before( $html, $tag, $markup ) {
		$pos = strripos( $html, $tag );
		return false === $pos ? $html . $markup : substr_replace( $html, $markup, $pos, 0 );
	}
}
