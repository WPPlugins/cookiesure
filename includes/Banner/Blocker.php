<?php
/**
 * Holds tracker scripts back until the visitor says yes.
 *
 * @package CookieSure
 */

namespace CookieSure\Banner;

use CookieSure\Scan\Library;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A held script keeps its place in the page with type="text/plain" (browsers never run it) and
 * data-cookiesure-category; an external one keeps its URL in data-cookiesure-src. banner.js
 * swaps them back in page order after consent. Pure string logic, covered by the self-checks.
 */
final class Blocker {

	/**
	 * Library category => consent category.
	 */
	const CATEGORIES = array(
		'statistics' => 'statistics',
		'marketing'  => 'marketing',
		'media'      => 'media',
	);

	/**
	 * Consent category of a library service that must be held, or null.
	 * Services CookieSure fixes another way (fonts, embeds) are not held here.
	 *
	 * @param string|null $id Service id.
	 * @return string|null
	 */
	public static function category_of( $id ) {
		$s = $id ? Library::get( $id ) : null;
		if ( ! $s || empty( $s['consent'] ) || ! empty( $s['fix'] ) || ! isset( self::CATEGORIES[ $s['category'] ] ) ) {
			return null;
		}
		return self::CATEGORIES[ $s['category'] ];
	}

	/**
	 * Host patterns + category for the browser guard (scripts added later by other scripts).
	 *
	 * @return array[] Each: [ pattern, category ].
	 */
	public static function guard_patterns() {
		$out = array();
		foreach ( Library::all() as $id => $s ) {
			$cat = self::category_of( $id );
			if ( $cat ) {
				foreach ( $s['hosts'] as $pattern ) {
					$out[] = array( Library::bare_host( $pattern ), $cat );
				}
			}
		}
		return $out;
	}

	/**
	 * Rewrites tracker scripts, pixels and frames in a page.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite( $html ) {
		return self::rewrite_media( self::rewrite_scripts( $html ) );
	}

	/**
	 * Holds tracking pixels and frames (for example the Meta Pixel <img> or the Tag Manager <iframe> in a
	 * <noscript> block): their src moves to data-cookiesure-src, so the browser requests nothing until
	 * banner.js puts it back after consent. Embeds that CookieSure makes click-to-load are not touched here.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite_media( $html ) {
		return preg_replace_callback(
			'~<(img|iframe)\b([^>]*)>~i',
			static function ( $m ) {
				$attrs = $m[2];
				if ( preg_match( '~data-cookiesure-~i', $attrs ) || ! preg_match( '~\ssrc\s*=\s*["\']([^"\']+)["\']~i', $attrs, $s ) ) {
					return $m[0];
				}
				$url = html_entity_decode( $s[1], ENT_QUOTES );
				$cat = self::category_of( Library::match_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url ) );
				if ( ! $cat ) {
					return $m[0];
				}
				$attrs = str_replace( $s[0], ' data-cookiesure-src="' . esc_attr( $url ) . '" data-cookiesure-category="' . esc_attr( $cat ) . '"', $attrs );
				$attrs = preg_replace( '~\ssrcset\s*=\s*["\'][^"\']*["\']~i', '', $attrs );
				return '<' . $m[1] . $attrs . '>';
			},
			$html
		);
	}

	/**
	 * Rewrites tracker scripts in a page.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function rewrite_scripts( $html ) {
		return preg_replace_callback(
			'~<script\b([^>]*)>(.*?)</script>~is',
			static function ( $m ) {
				$attrs = $m[1];
				$body  = $m[2];
				// Leave our own scripts, already-held ones and non-JavaScript blocks alone.
				if ( preg_match( '~\bid\s*=\s*["\']cookiesure~i', $attrs ) || preg_match( '~data-cookiesure-~i', $attrs ) ) {
					return $m[0];
				}
				if ( preg_match( '~\btype\s*=\s*["\']([^"\']*)["\']~i', $attrs, $t ) && ! in_array( strtolower( trim( $t[1] ) ), array( '', 'text/javascript', 'application/javascript', 'module' ), true ) ) {
					return $m[0];
				}
				$cat = null;
				if ( preg_match( '~\ssrc\s*=\s*["\']([^"\']+)["\']~i', $attrs, $s ) ) {
					$url = html_entity_decode( $s[1], ENT_QUOTES );
					$cat = self::category_of( Library::match_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url ) );
					if ( ! $cat ) {
						return $m[0];
					}
					$attrs = str_replace( $s[0], ' data-cookiesure-src="' . esc_attr( $url ) . '"', $attrs );
				} elseif ( '' !== trim( $body ) ) {
					foreach ( Library::inline_matches( $body ) as $id ) {
						$cat = self::category_of( $id );
						if ( $cat ) {
							break;
						}
					}
					if ( ! $cat ) {
						return $m[0];
					}
				} else {
					return $m[0];
				}
				$attrs = preg_replace( '~\s+type\s*=\s*["\'][^"\']*["\']~i', '', $attrs );
				return '<script type="text/plain" data-cookiesure-category="' . esc_attr( $cat ) . '"' . $attrs . '>' . $body . '</script>';
			},
			$html
		);
	}
}
