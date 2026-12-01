<?php
/**
 * Recognises Google Fonts in URLs and HTML, and rewrites them.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure string logic (no WordPress state), covered by the self-checks.
 */
final class GoogleFonts {

	/**
	 * Hosts that belong to Google Fonts.
	 */
	const HOSTS = array( 'fonts.googleapis.com', 'fonts.gstatic.com' );

	/**
	 * Absolute https URL from a raw attribute value ("//…", "&amp;").
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	public static function normalize( $url ) {
		$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		return preg_replace( '~^http://~i', 'https://', $url );
	}

	/**
	 * True for a Google Fonts stylesheet URL (css or css2 API).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_css_url( $url ) {
		return (bool) preg_match( '~^https://fonts\.googleapis\.com/css2?\?~i', self::normalize( $url ) );
	}

	/**
	 * Storage key for a stylesheet URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function key( $url ) {
		return substr( md5( self::normalize( $url ) ), 0, 16 );
	}

	/**
	 * Family names with their styles, e.g. [ "Lora (400, 400 italic)", "Roboto" ].
	 * Reads the query by hand: css2 repeats the "family" parameter, which parse_str would collapse.
	 *
	 * @param string $url Stylesheet URL.
	 * @return string[]
	 */
	public static function families( $url ) {
		$query = (string) wp_parse_url( self::normalize( $url ), PHP_URL_QUERY );
		$out   = array();
		foreach ( explode( '&', $query ) as $pair ) {
			$bits = explode( '=', $pair, 2 );
			if ( 'family' !== $bits[0] || ! isset( $bits[1] ) ) {
				continue;
			}
			foreach ( explode( '|', urldecode( $bits[1] ) ) as $family ) {
				$parts = explode( ':', $family, 2 );
				$name  = trim( $parts[0] );
				if ( '' === $name ) {
					continue;
				}
				$styles = isset( $parts[1] ) ? self::styles( $parts[1] ) : '';
				$out[]  = $styles ? $name . ' (' . $styles . ')' : $name;
			}
		}
		return $out;
	}

	/**
	 * Human style list from "ital,wght@0,400;1,700" (css2) or "400,700italic" (css).
	 *
	 * @param string $spec Style spec.
	 * @return string
	 */
	private static function styles( $spec ) {
		$list = array();
		if ( false !== strpos( $spec, '@' ) ) {
			list( $axes, $values ) = explode( '@', $spec, 2 );
			$axes                  = explode( ',', $axes );
			foreach ( explode( ';', $values ) as $tuple ) {
				$v      = array_combine( $axes, array_pad( explode( ',', $tuple ), count( $axes ), '' ) );
				$weight = isset( $v['wght'] ) ? $v['wght'] : '400';
				$list[] = $weight . ( ! empty( $v['ital'] ) ? ' italic' : '' );
			}
		} else {
			foreach ( explode( ',', $spec ) as $v ) {
				$v = strtolower( trim( $v ) );
				if ( 'italic' === $v || 'i' === $v ) {
					$v = '400 italic';
				} elseif ( preg_match( '/^(\d+)(italic|i)$/', $v, $m ) ) {
					$v = $m[1] . ' italic';
				} elseif ( 'regular' === $v ) {
					$v = '400';
				}
				$list[] = $v;
			}
		}
		return implode( ', ', array_unique( $list ) );
	}

	/**
	 * Every Google Fonts stylesheet URL in HTML: <link href> and CSS @import.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function find_css_urls( $html ) {
		$urls = array();
		if ( preg_match_all( '~(?:href\s*=\s*["\']|@import\s+(?:url\(\s*)?["\']?)((?:https?:)?//fonts\.googleapis\.com/css2?\?[^"\'\s)]+)~i', $html, $m ) ) {
			foreach ( $m[1] as $raw ) {
				$urls[ self::normalize( $raw ) ] = true;
			}
		}
		return array_keys( $urls );
	}

	/**
	 * Rewrites HTML for a mode.
	 * host:   stylesheet links and @imports point to the local copy when $local returns one.
	 * remove: stylesheet links and @imports are deleted.
	 * Both:   preconnect / dns-prefetch / preload hints to Google Fonts hosts are deleted.
	 *
	 * @param string   $html  HTML.
	 * @param string   $mode  host | remove.
	 * @param callable $local Source URL => local URL or null.
	 * @return string
	 */
	public static function rewrite_html( $html, $mode, $local ) {
		// Resource hints and preloads pointing at Google Fonts.
		$html = preg_replace_callback(
			'~<link\b[^>]*>~i',
			static function ( $m ) use ( $mode, $local ) {
				$tag = $m[0];
				if ( ! preg_match( '~\shref\s*=\s*["\']([^"\']+)["\']~i', $tag, $h ) ) {
					return $tag;
				}
				$href = GoogleFonts::normalize( $h[1] );
				$host = strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) );
				if ( ! in_array( $host, GoogleFonts::HOSTS, true ) ) {
					return $tag;
				}
				if ( ! GoogleFonts::is_css_url( $href ) || 'remove' === $mode ) {
					return ''; // Hint, preload, or a font stylesheet we are removing.
				}
				$to = call_user_func( $local, $href );
				return $to ? str_replace( $h[1], esc_url( $to ), $tag ) : $tag;
			},
			$html
		);

		// @import inside <style> blocks.
		return preg_replace_callback(
			'~@import\s+(?:url\(\s*)?["\']?((?:https?:)?//fonts\.googleapis\.com/css2?\?[^"\'\s)]+)["\']?\s*\)?\s*;?~i',
			static function ( $m ) use ( $mode, $local ) {
				if ( 'remove' === $mode ) {
					return '';
				}
				$to = call_user_func( $local, GoogleFonts::normalize( $m[1] ) );
				return $to ? '@import url("' . esc_url( $to ) . '");' : $m[0];
			},
			$html
		);
	}

	/**
	 * Font file URLs inside a Google Fonts stylesheet.
	 *
	 * @param string $css CSS.
	 * @return string[]
	 */
	public static function font_urls( $css ) {
		preg_match_all( '~url\(\s*["\']?(https://fonts\.gstatic\.com/[^"\')\s]+)["\']?\s*\)~i', $css, $m );
		return array_values( array_unique( $m[1] ) );
	}
}
