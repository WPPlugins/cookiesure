<?php
/**
 * REST endpoints used by the admin app.
 *
 * @package CookieSure
 */

namespace CookieSure\Admin;

use CookieSure\Settings;
use CookieSure\Scan\Classifier;
use CookieSure\Scan\Fetcher;
use CookieSure\Scan\Library;
use CookieSure\Scan\Pages;
use CookieSure\Scan\Store;
use CookieSure\Fix\Cache;
use CookieSure\Fix\Fonts;
use CookieSure\Fix\Embeds;
use CookieSure\Health;
use CookieSure\Banner\Log;
use CookieSure\Banner\Regions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Namespace cookiesure/v1. Every admin route needs manage_options; the REST nonce is checked by WordPress.
 */
final class Rest {

	const NS = 'cookiesure/v1';

	/**
	 * Registers the routes.
	 */
	public function register() {
		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);

		$routes = array(
			'/scan'        => array( \WP_REST_Server::READABLE, 'get_scan' ),
			'/scan/pages'  => array( \WP_REST_Server::READABLE, 'scan_pages' ),
			'/scan/fetch'  => array( \WP_REST_Server::CREATABLE, 'scan_fetch' ),
			'/scan/finish' => array( \WP_REST_Server::CREATABLE, 'scan_finish' ),
			'/scan/mark'   => array( \WP_REST_Server::CREATABLE, 'scan_mark' ),
			'/fonts'       => array( \WP_REST_Server::ALLMETHODS, 'fonts' ),
			'/fixes'       => array( \WP_REST_Server::ALLMETHODS, 'fixes' ),
			'/health'      => array( \WP_REST_Server::READABLE, 'health' ),
			'/health/fix'  => array( \WP_REST_Server::CREATABLE, 'health_fix' ),
			'/log'         => array( \WP_REST_Server::READABLE, 'log' ),
			'/design/match' => array( \WP_REST_Server::CREATABLE, 'design_match' ),
			'/stats'       => array( \WP_REST_Server::READABLE, 'stats' ),
		);
		foreach ( $routes as $route => $def ) {
			register_rest_route(
				self::NS,
				$route,
				array(
					'methods'             => $def[0],
					'callback'            => array( $this, $def[1] ),
					'permission_callback' => array( $this, 'can_manage' ),
				)
			);
		}

		// Public routes used by the banner on cached pages.
		register_rest_route(
			self::NS,
			'/region',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'region' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/consent',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'consent' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/hit',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'hit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * POST /hit (public): one cookieless page view. Always 204 so the beacon never retries.
	 *
	 * @param \WP_REST_Request $request Body {p, r}.
	 * @return \WP_REST_Response
	 */
	public function hit( $request ) {
		$done = new \WP_REST_Response( null, 204 );
		if ( ! Settings::get( 'stats_on' ) ) {
			return $done;
		}
		$ip  = \CookieSure\Stats\Counter::client_ip( wp_unslash( $_SERVER ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is checked with FILTER_VALIDATE_IP.
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$key = 'cookiesure_hl_' . substr( md5( $ip . wp_salt( 'nonce' ) ), 0, 20 );
		$n   = (int) get_transient( $key );
		if ( $n >= 300 ) {
			return $done;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		$body = $request->get_json_params();
		$country = \CookieSure\Banner\Regions::country_from( wp_unslash( $_SERVER ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to two letters inside.
		\CookieSure\Stats\Counter::hit( is_array( $body ) ? $body : array(), $ip, $ua, $country );
		return $done;
	}

	/**
	 * GET /stats?days=1|7|30|365.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function stats( $request ) {
		return rest_ensure_response( \CookieSure\Stats\Report::summary( (int) $request->get_param( 'days' ) ) + array( 'on' => (bool) Settings::get( 'stats_on' ) ) );
	}

	/**
	 * GET /region (public, never cached): the visitor's region group.
	 *
	 * @return \WP_REST_Response
	 */
	public function region() {
		$country  = Regions::country_from( $_SERVER ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only known header keys are read and reduced to two letters.
		$response = rest_ensure_response(
			array(
				'country' => $country,
				'region'  => Regions::region_for( $country ),
			)
		);
		// Every visitor gets their own answer: page caches that also cache REST (LiteSpeed does) must skip it.
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		$response->header( 'Vary', 'CF-IPCountry' );
		do_action( 'litespeed_control_set_nocache', 'CookieSure region is per visitor' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared constant read by page cache plugins.
		}
		return $response;
	}

	/**
	 * POST /consent (public): logs one visitor choice. Limited to 30 per hour per address;
	 * the address is only hashed into a short-lived counter key and never stored.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function consent( $request ) {
		// Same rule as /hit: proxy headers only count when the request really comes through Cloudflare or a trusted proxy.
		$ip  = \CookieSure\Stats\Counter::client_ip( wp_unslash( $_SERVER ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is checked with FILTER_VALIDATE_IP.
		$key = 'cookiesure_rl_' . substr( md5( $ip . wp_salt( 'nonce' ) ), 0, 20 );
		$n   = (int) get_transient( $key );
		if ( $n >= 30 ) {
			return new \WP_Error( 'cookiesure_slow_down', 'Too many requests.', array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		$params = $request->get_json_params();
		if ( ! Log::add( is_array( $params ) ? $params : array() ) ) {
			return new \WP_Error( 'cookiesure_bad_consent', 'Invalid consent.', array( 'status' => 400 ) );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * GET /log?choice=: latest entries and this month's counts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function log( $request ) {
		$choice = sanitize_key( (string) $request->get_param( 'choice' ) );
		return rest_ensure_response(
			array(
				'rows'   => Log::latest( $choice ? $choice : 'all', 100 ),
				'counts' => Log::month_counts(),
				'days'   => (int) Settings::get( 'log_days' ),
				// Not wp_nonce_url(): it HTML-escapes "&", which breaks the link once it travels as JSON.
				'export' => add_query_arg(
					array(
						'action'   => 'cookiesure_export_log',
						'_wpnonce' => wp_create_nonce( 'cookiesure_export_log' ),
					),
					admin_url( 'admin-post.php' )
				),
			)
		);
	}

	/**
	 * GET /scan: the last result (null before the first scan).
	 *
	 * @return \WP_REST_Response
	 */
	public function get_scan() {
		return rest_ensure_response( Store::get() );
	}

	/**
	 * GET /scan/pages: URLs the scan will visit.
	 *
	 * @return \WP_REST_Response
	 */
	public function scan_pages() {
		return rest_ensure_response( Pages::urls() );
	}

	/**
	 * POST /scan/fetch {url}: anonymous server-side look at one page of this site.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function scan_fetch( $request ) {
		$url = esc_url_raw( (string) $request->get_param( 'url' ) );
		if ( ! Fetcher::is_own( $url ) ) {
			return new \WP_Error( 'cookiesure_bad_url', __( 'Only pages of this site can be scanned.', 'cookiesure' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( Fetcher::fetch( $url ) );
	}

	/**
	 * POST /scan/finish {pages}: classifies everything the browser and server found, saves it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function scan_finish( $request ) {
		$result = Classifier::classify( self::clean_pages( $request->get_param( 'pages' ) ), wp_parse_url( home_url(), PHP_URL_HOST ), time(), self::clean_cookie_names( $request->get_param( 'browser_cookies' ) ) );
		Store::save( $result );
		Cache::purge(); // The cookie declaration is built from this scan.
		return rest_ensure_response( Store::get() );
	}

	/**
	 * POST /scan/mark {kind: cookie|host, name, mark: necessary|ignore|''}: the admin's answer for one
	 * cookie or service the library does not know. Returns the scan with all marks applied.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function scan_mark( $request ) {
		$kind = (string) $request->get_param( 'kind' );
		$name = (string) $request->get_param( 'name' );
		$mark = (string) $request->get_param( 'mark' );
		$ok   = 'cookie' === $kind ? (bool) self::clean_cookie_names( array( $name ) ) : (bool) preg_match( '/^[a-z0-9.\-]{1,200}$/', $name );
		if ( ! $ok || ! Store::set_mark( $kind, $name, $mark ) ) {
			return new \WP_Error( 'cookiesure_bad_mark', __( 'This mark could not be saved.', 'cookiesure' ), array( 'status' => 400 ) );
		}
		Cache::purge(); // The cookie declaration lists marked cookies.
		return rest_ensure_response( Store::get() );
	}

	/**
	 * Valid cookie names from a list (same rule as page cookies). Pure.
	 *
	 * @param mixed $raw List.
	 * @return string[]
	 */
	public static function clean_cookie_names( $raw ) {
		$out = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, 200 ) as $c ) {
			if ( is_string( $c ) && preg_match( '/^[A-Za-z0-9_.\-$%!]{1,100}$/', $c ) ) {
				$out[] = $c;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * GET /fonts: state. POST /fonts {mode}: saves the mode; "host" also finds and downloads the fonts now.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function fonts( $request ) {
		if ( 'GET' === $request->get_method() ) {
			return rest_ensure_response( Fonts::status() );
		}
		if ( 'POST' !== $request->get_method() ) {
			return new \WP_Error( 'cookiesure_method', 'Method not allowed.', array( 'status' => 405 ) );
		}
		$mode = (string) $request->get_param( 'mode' );
		if ( ! in_array( $mode, Settings::font_modes(), true ) ) {
			return new \WP_Error( 'cookiesure_bad_mode', __( 'Unknown font option.', 'cookiesure' ), array( 'status' => 400 ) );
		}
		Settings::update( array( 'fonts_mode' => $mode ) );
		$report = array( 'found' => 0, 'errors' => array() );
		if ( 'host' === $mode ) {
			$report = Fonts::host_now();
		} else {
			Cache::purge();
		}
		return rest_ensure_response( Fonts::status() + array( 'report' => $report ) );
	}

	/**
	 * GET /fixes: embed + leftover switches and where the last scan found each.
	 * POST /fixes: partial update of those switches; page caches are cleared.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function fixes( $request ) {
		$keys = array( 'embeds', 'gravatar_off', 'emoji_off', 'prefetch_off' );
		if ( 'POST' === $request->get_method() ) {
			$params = $request->get_json_params();
			Settings::update( array_intersect_key( is_array( $params ) ? $params : array(), array_flip( $keys ) ) );
			Cache::purge();
		} elseif ( 'GET' !== $request->get_method() ) {
			return new \WP_Error( 'cookiesure_method', 'Method not allowed.', array( 'status' => 405 ) );
		}

		// Scan service id => fix id, to show "Found on N pages" next to each switch.
		$map   = Health::EMBED_MAP + array(
			'gravatar' => 'gravatar',
			'wp-emoji' => 'emoji',
		);
		$found = array();
		$scan  = Store::get();
		foreach ( $scan ? $scan['services'] : array() as $s ) {
			if ( isset( $map[ $s['id'] ] ) ) {
				$found[ $map[ $s['id'] ] ] = count( $s['pages'] );
			}
		}
		$all = Settings::all();
		return rest_ensure_response(
			array(
				'embeds'       => $all['embeds'],
				'gravatar_off' => (bool) $all['gravatar_off'],
				'emoji_off'    => (bool) $all['emoji_off'],
				'prefetch_off' => (bool) $all['prefetch_off'],
				'found'        => (object) $found,
				'held'         => array_values( (array) get_option( Embeds::HELD, array() ) ),
				'scanned'      => (bool) $scan,
			)
		);
	}

	/**
	 * Current health report.
	 *
	 * @return array
	 */
	public static function health_report() {
		$scan   = Store::get();
		$report = Health::report( $scan, Settings::all(), (array) get_option( Embeds::HELD, array() ) );
		return $report + array(
			'time'      => $scan ? (int) $scan['time'] : 0,
			'pages'     => $scan ? count( $scan['pages'] ) : 0,
			'banner_on' => (bool) Settings::get( 'banner_on' ),
		);
	}

	/**
	 * GET /health.
	 *
	 * @return \WP_REST_Response
	 */
	public function health() {
		return rest_ensure_response( self::health_report() );
	}

	/**
	 * POST /health/fix {id}: applies one to-do item's fix, or every fix when id is "all".
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function health_fix( $request ) {
		$id      = sanitize_key( (string) $request->get_param( 'id' ) );
		$report  = self::health_report();
		$current = Settings::all();
		if ( 'all' === $id ) {
			$patch = Health::fix_all_patch( $report, $current );
		} else {
			$patch = null;
			foreach ( $report['todo'] as $t ) {
				if ( $t['id'] === $id && 'fix' === $t['action'] ) {
					$patch = Health::fix_all_patch( array( 'todo' => array( $t ) ), $current );
				}
			}
			if ( null === $patch ) {
				return new \WP_Error( 'cookiesure_no_fix', __( 'Nothing to fix for that item.', 'cookiesure' ), array( 'status' => 400 ) );
			}
		}
		if ( $patch ) {
			Settings::update( $patch );
			if ( isset( $patch['fonts_mode'] ) && 'host' === $patch['fonts_mode'] ) {
				Fonts::host_now(); // Downloads the fonts and clears caches.
			} else {
				Cache::purge();
			}
		}
		return rest_ensure_response( self::health_report() );
	}

	/**
	 * Validates scan findings sent by the browser.
	 *
	 * @param mixed $raw Raw pages.
	 * @return array
	 */
	public static function clean_pages( $raw ) {
		$out = array();
		foreach ( array_slice( is_array( $raw ) ? $raw : array(), 0, Pages::MAX ) as $page ) {
			if ( ! is_array( $page ) || empty( $page['url'] ) ) {
				continue;
			}
			$url = esc_url_raw( (string) $page['url'] );
			if ( ! Fetcher::is_own( $url ) ) {
				continue;
			}
			$requests = array();
			foreach ( array_slice( isset( $page['requests'] ) && is_array( $page['requests'] ) ? $page['requests'] : array(), 0, 500 ) as $r ) {
				$r = esc_url_raw( (string) $r, array( 'http', 'https' ) );
				if ( $r ) {
					$requests[] = $r;
				}
			}
			$cookies = array();
			foreach ( array_slice( isset( $page['cookies'] ) && is_array( $page['cookies'] ) ? $page['cookies'] : array(), 0, 200 ) as $c ) {
				if ( is_string( $c ) && preg_match( '/^[A-Za-z0-9_.\-$%!]{1,100}$/', $c ) ) {
					$cookies[] = $c;
				}
			}
			$inline = array();
			foreach ( isset( $page['inline'] ) && is_array( $page['inline'] ) ? $page['inline'] : array() as $id ) {
				if ( is_string( $id ) && Library::get( $id ) ) {
					$inline[] = $id;
				}
			}
			$out[] = array(
				'url'      => $url,
				'requests' => $requests,
				'cookies'  => $cookies,
				'inline'   => $inline,
			);
		}
		return $out;
	}

	/**
	 * Only site admins.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * POST /design/match: home page colours (read by the admin's browser) + theme.json + Elementor. Nothing is saved.
	 *
	 * @param \WP_REST_Request $request Body: bg, text, btn, btn_text, font.
	 * @return array
	 */
	public function design_match( $request ) {
		$page = $request->get_json_params();
		return \CookieSure\Banner\Design::match_site( is_array( $page ) ? $page : array() );
	}

	/**
	 * GET /settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		return rest_ensure_response( Settings::all() );
	}

	/**
	 * POST /settings with a partial settings object.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_settings( $request ) {
		$params = $request->get_json_params();
		$saved  = Settings::update( is_array( $params ) ? $params : array() );
		Cache::purge(); // Banner and region settings change what cached pages contain.
		return rest_ensure_response( $saved );
	}
}
