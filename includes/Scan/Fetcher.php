<?php
/**
 * Fetches a page of this site as an anonymous visitor and lists what it loads from elsewhere.
 *
 * @package CookieSure
 */

namespace CookieSure\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The anonymous view matters: many tracking plugins hide their tags from logged-in admins,
 * so the in-browser pass alone would miss them.
 */
final class Fetcher {

	/**
	 * Most outside URLs kept per page.
	 */
	const MAX_URLS = 300;

	/**
	 * True when the URL is on this site (prevents fetching anything else).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_own( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$own  = wp_parse_url( home_url(), PHP_URL_HOST );
		$sch  = wp_parse_url( $url, PHP_URL_SCHEME );
		return $host && $own && in_array( $sch, array( 'http', 'https' ), true )
			&& Library::bare_host( $host ) === Library::bare_host( $own );
	}

	/**
	 * Fetches and parses one page.
	 *
	 * @param string $url Page URL on this site.
	 * @return array{ok:bool,status:int,urls:string[],inline:string[]}
	 */
	public static function fetch( $url ) {
		if ( ! self::is_own( $url ) ) {
			return array( 'ok' => false, 'status' => 0, 'urls' => array(), 'inline' => array() );
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 3,
				'user-agent'  => 'Mozilla/5.0 (compatible; CookieSure-Scan/' . COOKIESURE_VERSION . '; +' . home_url() . ')',
				'cookies'     => array(),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'status' => 0, 'urls' => array(), 'inline' => array() );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$parsed = self::parse( (string) wp_remote_retrieve_body( $response ), wp_parse_url( home_url(), PHP_URL_HOST ) );
		return array( 'ok' => $status >= 200 && $status < 400, 'status' => $status ) + $parsed;
	}

	/**
	 * Lists outside URLs in tags (script, iframe, link, img, source, embed, video, audio, CSS imports)
	 * and services found in inline code.
	 *
	 * @param string $html     Page HTML.
	 * @param string $own_host This site's host.
	 * @return array{urls:string[],inline:string[]}
	 */
	public static function parse( $html, $own_host ) {
		$own  = Library::bare_host( $own_host );
		$urls = array();
		// Embeds held in <template> by click-to-load never load, so they are not requests.
		$html = (string) preg_replace( '~<template\b.*?</template>~is', '', $html );
		// CookieSure's own config lists tracker hosts to block; reading it as page code would "find" all of them.
		$html = (string) preg_replace( '~<script\b[^>]*\bid\s*=\s*["\']cookiesure-[^"\']*["\'][^>]*>.*?</script>~is', '', $html );

		// Trackers the banner holds (data-cookiesure-src) count: they load after consent, so the scan and the declaration need them.
		$found = array();
		if ( preg_match_all( '~<(?:script|iframe|img|source|embed|video|audio)\b[^>]*?\s(?:data-(?:cookiesure-)?)?src\s*=\s*["\']([^"\']+)["\']~i', $html, $m ) ) {
			$found = $m[1];
		}
		if ( preg_match_all( '~@import\s+(?:url\()?\s*["\']?([^"\')\s;]+)~i', $html, $m ) ) {
			$found = array_merge( $found, $m[1] );
		}
		// <link> only when the browser actually connects; rel="profile", "canonical" etc. are just labels.
		if ( preg_match_all( '~<link\b[^>]*>~i', $html, $m ) ) {
			foreach ( $m[0] as $tag ) {
				$rel = preg_match( '~\srel\s*=\s*["\']([^"\']*)["\']~i', $tag, $r ) ? strtolower( trim( $r[1] ) ) : '';
				if ( preg_match( '~\shref\s*=\s*["\']([^"\']+)["\']~i', $tag, $h ) && self::link_loads( $rel ) ) {
					$found[] = $h[1];
				}
			}
		}
		foreach ( $found as $raw ) {
			$url = html_entity_decode( trim( $raw ), ENT_QUOTES );
			if ( 0 === strpos( $url, '//' ) ) {
				$url = 'https:' . $url;
			}
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( ! $host || ! preg_match( '~^https?://~i', $url ) || Library::bare_host( $host ) === $own ) {
				continue;
			}
			$urls[ $url ] = true;
			if ( count( $urls ) >= self::MAX_URLS ) {
				break;
			}
		}

		return array(
			'urls'   => array_keys( $urls ),
			'inline' => Library::inline_matches( $html ),
		);
	}

	/**
	 * Whether a <link rel> makes the browser contact the URL.
	 *
	 * @param string $rel Lower-case rel value (may hold several words).
	 * @return bool
	 */
	public static function link_loads( $rel ) {
		$loading = array( 'stylesheet', 'preload', 'modulepreload', 'prefetch', 'preconnect', 'dns-prefetch', 'icon', 'apple-touch-icon', 'manifest' );
		return (bool) array_intersect( preg_split( '/\s+/', $rel ), $loading );
	}
}
