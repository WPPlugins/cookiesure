<?php
/**
 * Plugin settings: defaults, reading and sanitizing.
 *
 * @package CookieSure
 */

namespace CookieSure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All settings live in one option array. Unknown keys are dropped on save.
 */
final class Settings {

	const OPTION = 'cookiesure_settings';

	/**
	 * Default values. Every saved key must exist here.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'setup_done'          => false,
			'log_days'            => 365,
			'remove_on_uninstall' => false,
			'fonts_mode'          => 'leave',
			'embeds'              => array(),
			'gravatar_off'        => false,
			'emoji_off'           => false,
			'prefetch_off'        => false,
			'banner_on'           => false,
			'layout'              => 'card',
			'regions'             => array(
				'eu'   => 'optin',
				'us'   => 'optout',
				'rest' => 'optin',
			),
			'gcm'                 => true,
			'wp_consent_api'      => true,
			'float_button'        => true,
			'stats_on'            => true,
			'credit_link'         => false, // "Help us grow": opt-in only (WordPress.org guideline 10).
			'design'              => Banner\Design::defaults(),
			'texts'               => array_fill_keys( Banner\Design::TEXTS, '' ),
		);
	}

	/**
	 * Banner layouts in Free.
	 *
	 * @return string[]
	 */
	public static function layouts() {
		return array( 'float', 'card', 'sheet', 'center', 'toast', 'top' );
	}

	/**
	 * A saved layout, with the three early names mapped to their new designs.
	 *
	 * @param mixed $value Saved value.
	 * @return string
	 */
	public static function layout_of( $value ) {
		$old = array(
			'bar'   => 'sheet',
			'box'   => 'card',
			'modal' => 'center',
		);
		if ( is_string( $value ) && isset( $old[ $value ] ) ) {
			return $old[ $value ];
		}
		return in_array( $value, self::layouts(), true ) ? $value : 'card';
	}

	/**
	 * Rules a region can have: ask first, allow with an opt-out, or no banner.
	 *
	 * @return string[]
	 */
	public static function region_rules() {
		return array( 'optin', 'optout', 'none' );
	}

	/**
	 * Embed providers that can be made click-to-load.
	 *
	 * @return string[]
	 */
	public static function embed_providers() {
		return array( 'youtube', 'vimeo', 'maps', 'spotify', 'soundcloud', 'x', 'instagram', 'tiktok' );
	}

	/**
	 * What to do with Google Fonts: host them on this site, remove them, or leave them alone.
	 *
	 * @return string[]
	 */
	public static function font_modes() {
		return array( 'host', 'remove', 'leave' );
	}

	/**
	 * Allowed consent log retention values, in days.
	 *
	 * @return int[]
	 */
	public static function log_day_choices() {
		return array( 90, 180, 365, 730, 1825 );
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved          = get_option( self::OPTION, array() );
		$all            = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		$all['layout'] = self::layout_of( $all['layout'] );
		return $all;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves a partial update after sanitizing it.
	 *
	 * @param array $input Raw values.
	 * @return array The settings now stored.
	 */
	public static function update( $input ) {
		$clean = self::sanitize( is_array( $input ) ? $input : array(), self::all() );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Sanitizes raw input over the current settings. Keys not in the defaults are ignored.
	 *
	 * @param array $input   Raw values.
	 * @param array $current Current settings.
	 * @return array
	 */
	public static function sanitize( $input, $current ) {
		$out = array_merge( self::defaults(), $current );
		foreach ( $input as $key => $value ) {
			if ( ! array_key_exists( $key, self::defaults() ) ) {
				continue;
			}
			switch ( $key ) {
				case 'embeds':
					$out[ $key ] = array_values( array_intersect( self::embed_providers(), is_array( $value ) ? $value : array() ) );
					break;
				case 'layout':
					$out[ $key ] = self::layout_of( $value );
					break;
				case 'regions':
					$regions = self::defaults()['regions'];
					foreach ( $regions as $region => $rule ) {
						$given              = is_array( $value ) && isset( $value[ $region ] ) ? $value[ $region ] : ( isset( $out['regions'][ $region ] ) ? $out['regions'][ $region ] : $rule );
						$regions[ $region ] = in_array( $given, self::region_rules(), true ) ? $given : $rule;
					}
					$out[ $key ] = $regions;
					break;
				case 'setup_done':
				case 'remove_on_uninstall':
				case 'gravatar_off':
				case 'emoji_off':
				case 'prefetch_off':
				case 'banner_on':
				case 'gcm':
				case 'wp_consent_api':
				case 'float_button':
				case 'stats_on':
				case 'credit_link':
					$out[ $key ] = (bool) rest_sanitize_boolean( $value );
					break;
				case 'design':
					$out[ $key ] = Banner\Design::sanitize( $value, $out['design'] );
					break;
				case 'texts':
					$out[ $key ] = Banner\Design::sanitize_texts( $value, $out['texts'] );
					break;
				case 'log_days':
					$days        = is_numeric( $value ) ? (int) $value : 0; // Not absint: -90 must not become 90.
					$out[ $key ] = in_array( $days, self::log_day_choices(), true ) ? $days : 365;
					break;
				case 'fonts_mode':
					$out[ $key ] = in_array( $value, self::font_modes(), true ) ? $value : 'leave';
					break;
			}
		}
		return $out;
	}
}
