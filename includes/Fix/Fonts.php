<?php
/**
 * Local Google Fonts (feature X1): wires the font mode into WordPress.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

use CookieSure\Settings;
use CookieSure\Scan\Fetcher;
use CookieSure\Scan\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * host: Google stylesheets are swapped for local copies (new ones are queued and downloaded by WP-Cron;
 * until then the page keeps the Google link so nothing breaks). remove: Google stylesheets are dropped.
 */
final class Fonts {

	/**
	 * Most pages read when looking for fonts from the admin.
	 */
	const DISCOVER_PAGES = 15;

	/**
	 * Registers the hooks for the saved mode.
	 */
	public static function register() {
		add_action( FontStore::CRON, array( FontStore::class, 'process_queue' ) );
		$mode = Settings::get( 'fonts_mode' );
		if ( 'host' !== $mode && 'remove' !== $mode ) {
			return;
		}
		add_filter( 'style_loader_src', array( __CLASS__, 'style_src' ), 20 );
		add_filter( 'wp_resource_hints', array( __CLASS__, 'resource_hints' ), 20 );
		Buffer::add( array( __CLASS__, 'html' ) );
	}

	/**
	 * Enqueued stylesheets (themes, Elementor, page builders).
	 *
	 * @param string $src Stylesheet URL.
	 * @return string|false
	 */
	public static function style_src( $src ) {
		if ( ! $src || ! GoogleFonts::is_css_url( $src ) ) {
			return $src;
		}
		if ( 'remove' === Settings::get( 'fonts_mode' ) ) {
			return false; // WordPress skips a stylesheet whose URL is empty.
		}
		$local = FontStore::local_url( $src );
		if ( $local ) {
			return $local;
		}
		FontStore::queue( $src );
		return $src;
	}

	/**
	 * Drops preconnect / dns-prefetch hints to Google Fonts.
	 *
	 * @param array $urls Hint URLs (strings or arrays with href).
	 * @return array
	 */
	public static function resource_hints( $urls ) {
		return array_values(
			array_filter(
				$urls,
				static function ( $u ) {
					$href = is_array( $u ) ? ( isset( $u['href'] ) ? $u['href'] : '' ) : $u;
					$host = strtolower( (string) wp_parse_url( GoogleFonts::normalize( $href ), PHP_URL_HOST ) );
					return ! in_array( $host, GoogleFonts::HOSTS, true );
				}
			)
		);
	}

	/**
	 * Hard-coded links and @imports in the page HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function html( $html ) {
		$mode = Settings::get( 'fonts_mode' );
		return GoogleFonts::rewrite_html(
			$html,
			$mode,
			static function ( $source ) {
				$local = FontStore::local_url( $source );
				if ( ! $local ) {
					FontStore::queue( $source );
				}
				return $local;
			}
		);
	}

	/**
	 * Admin: finds the Google Fonts your pages load and downloads them all now.
	 *
	 * @return array{found:int,errors:string[]}
	 */
	public static function host_now() {
		$found = array();
		foreach ( array_slice( Pages::urls(), 0, self::DISCOVER_PAGES ) as $url ) {
			if ( ! Fetcher::is_own( $url ) ) {
				continue;
			}
			$res = wp_remote_get( add_query_arg( 'cookiesure_nocache', time(), $url ), array( 'timeout' => 15, 'cookies' => array() ) );
			if ( is_wp_error( $res ) ) {
				continue;
			}
			foreach ( GoogleFonts::find_css_urls( (string) wp_remote_retrieve_body( $res ) ) as $source ) {
				$found[ $source ] = true;
			}
		}
		$pending = get_option( FontStore::PENDING, array() );
		foreach ( is_array( $pending ) ? $pending : array() as $source ) {
			$found[ $source ] = true;
		}
		delete_option( FontStore::PENDING );

		$errors = array();
		foreach ( array_keys( $found ) as $source ) {
			$result = FontStore::download( $source );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
			}
		}
		Cache::purge();
		return array( 'found' => count( $found ), 'errors' => array_values( array_unique( $errors ) ) );
	}

	/**
	 * State for the Fixes screen.
	 *
	 * @return array
	 */
	public static function status() {
		$fonts = array();
		foreach ( FontStore::map() as $key => $f ) {
			$fonts[] = array(
				'key'      => $key,
				'families' => $f['families'],
				'files'    => (int) $f['files'],
				'bytes'    => (int) $f['bytes'],
				'time'     => (int) $f['time'],
			);
		}
		$pending = get_option( FontStore::PENDING, array() );
		return array(
			'mode'    => Settings::get( 'fonts_mode' ),
			'fonts'   => $fonts,
			'pending' => is_array( $pending ) ? count( $pending ) : 0,
		);
	}
}
