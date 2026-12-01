<?php
/**
 * Which privacy rules apply to a visitor's country.
 *
 * @package CookieSure
 */

namespace CookieSure\Banner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Country comes from a CDN / host header when there is one; the browser falls back to its time zone.
 */
final class Regions {

	/**
	 * EU + EEA + United Kingdom + Switzerland: all ask first (opt-in).
	 */
	const OPT_IN = array( 'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'IS', 'LI', 'NO', 'GB', 'CH' );

	/**
	 * Region group for a country code.
	 *
	 * @param string $country Two-letter code or ''.
	 * @return string eu | us | rest | unknown
	 */
	public static function region_for( $country ) {
		$country = strtoupper( (string) $country );
		if ( ! preg_match( '/^[A-Z]{2}$/', $country ) || in_array( $country, array( 'XX', 'T1', 'A1', 'A2', 'O1' ), true ) ) {
			return 'unknown';
		}
		if ( in_array( $country, self::OPT_IN, true ) ) {
			return 'eu';
		}
		return 'US' === $country ? 'us' : 'rest';
	}

	/**
	 * Country code from request headers set by Cloudflare, CloudFront or the host.
	 *
	 * @param array $server Usually $_SERVER.
	 * @return string Two-letter code or ''.
	 */
	public static function country_from( $server ) {
		foreach ( array( 'HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_GEO_COUNTRY', 'GEOIP_COUNTRY_CODE' ) as $key ) {
			if ( ! empty( $server[ $key ] ) && is_string( $server[ $key ] ) ) {
				$code = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $server[ $key ] ), 0, 2 ) );
				if ( 2 === strlen( $code ) ) {
					return $code;
				}
			}
		}
		return '';
	}
}
