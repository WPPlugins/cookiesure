<?php
/**
 * The bundled service library (data/services.json): who a request or cookie belongs to.
 *
 * @package CookieSure
 */

namespace CookieSure\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Matches URLs, cookie names and inline code against known services. No remote lookups.
 */
final class Library {

	/**
	 * Parsed services, keyed by id.
	 *
	 * @var array|null
	 */
	private static $services = null;

	/**
	 * All services, keyed by id.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$services ) {
			self::$services = array();
			$raw            = file_get_contents( COOKIESURE_DIR . 'data/services.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
			$data           = json_decode( (string) $raw, true );
			foreach ( isset( $data['services'] ) ? $data['services'] : array() as $service ) {
				self::$services[ $service['id'] ] = $service;
			}
		}
		return self::$services;
	}

	/**
	 * One service or null.
	 *
	 * @param string $id Service id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Host without a leading "www.", lower case.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	public static function bare_host( $host ) {
		$host = strtolower( (string) $host );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Service id for a request URL. The longest matching pattern wins, so
	 * "connect.facebook.net/en_US/sdk.js" beats "connect.facebook.net".
	 *
	 * @param string $url Absolute URL.
	 * @return string|null
	 */
	public static function match_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return null;
		}
		$host  = self::bare_host( $parts['host'] );
		$full  = strtolower( $host . ( isset( $parts['path'] ) ? $parts['path'] : '/' ) ); // Patterns are lower case too.
		$best  = null;
		$score = 0;
		foreach ( self::all() as $id => $service ) {
			foreach ( $service['hosts'] as $pattern ) {
				$pattern = self::bare_host( $pattern );
				if ( false !== strpos( $pattern, '/' ) ) {
					$hit = 0 === strpos( $full, $pattern );
				} else {
					$hit = $host === $pattern || substr( $host, -strlen( '.' . $pattern ) ) === '.' . $pattern;
				}
				if ( $hit && strlen( $pattern ) > $score ) {
					$best  = $id;
					$score = strlen( $pattern );
				}
			}
		}
		return $best;
	}

	/**
	 * Service id for a cookie name. Exact names beat wildcards; longer patterns beat shorter.
	 *
	 * @param string $name Cookie name.
	 * @return string|null
	 */
	public static function match_cookie( $name ) {
		$best  = null;
		$score = -1;
		foreach ( self::all() as $id => $service ) {
			foreach ( $service['cookies'] as $pattern ) {
				if ( false === strpos( $pattern, '*' ) ) {
					$hit  = $pattern === $name;
					$rank = 1000 + strlen( $pattern );
				} else {
					$regex = '/^' . str_replace( '\\*', '.*', preg_quote( $pattern, '/' ) ) . '$/';
					$hit   = (bool) preg_match( $regex, $name );
					$rank  = strlen( $pattern );
				}
				if ( $hit && $rank > $score ) {
					$best  = $id;
					$score = $rank;
				}
			}
		}
		return $best;
	}

	/**
	 * Services whose inline code signature appears in the HTML.
	 *
	 * @param string $html Page HTML.
	 * @return string[]
	 */
	public static function inline_matches( $html ) {
		$found = array();
		foreach ( self::all() as $id => $service ) {
			foreach ( $service['inline'] as $pattern ) {
				if ( preg_match( '~' . str_replace( '~', '\\~', $pattern ) . '~i', $html ) ) {
					$found[] = $id;
					break;
				}
			}
		}
		return $found;
	}
}
