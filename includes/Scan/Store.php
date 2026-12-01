<?php
/**
 * Saved scan result and the admin's marks for unknown cookies and services.
 *
 * @package CookieSure
 */

namespace CookieSure\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two options, not autoloaded.
 */
final class Store {

	const OPTION = 'cookiesure_scan';
	const MARKS  = 'cookiesure_scan_marks';

	/**
	 * Last result with the admin's marks applied, or null.
	 *
	 * @return array|null
	 */
	public static function get() {
		$value = get_option( self::OPTION, null );
		return is_array( $value ) ? Classifier::apply_marks( $value, self::marks() ) : null;
	}

	/**
	 * Saves a result.
	 *
	 * @param array $result Classifier output.
	 */
	public static function save( $result ) {
		update_option( self::OPTION, $result, false );
	}

	/**
	 * The admin's marks.
	 *
	 * @return array{cookies:array,hosts:array}
	 */
	public static function marks() {
		$m = get_option( self::MARKS, array() );
		return array(
			'cookies' => isset( $m['cookies'] ) && is_array( $m['cookies'] ) ? $m['cookies'] : array(),
			'hosts'   => isset( $m['hosts'] ) && is_array( $m['hosts'] ) ? $m['hosts'] : array(),
		);
	}

	/**
	 * Sets or clears one mark.
	 *
	 * @param string $kind cookie | host.
	 * @param string $name Cookie name or host.
	 * @param string $mark necessary | ignore | '' (clear).
	 * @return bool False on bad input.
	 */
	public static function set_mark( $kind, $name, $mark ) {
		$key  = 'cookie' === $kind ? 'cookies' : ( 'host' === $kind ? 'hosts' : '' );
		$name = trim( (string) $name );
		if ( ! $key || '' === $name || strlen( $name ) > 200 || ! in_array( $mark, array( 'necessary', 'ignore', '' ), true ) ) {
			return false;
		}
		$m = self::marks();
		if ( '' === $mark ) {
			unset( $m[ $key ][ $name ] );
		} else {
			$m[ $key ][ $name ] = $mark;
		}
		update_option( self::MARKS, $m, false );
		return true;
	}
}
