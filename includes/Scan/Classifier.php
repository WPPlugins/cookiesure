<?php
/**
 * Turns raw scan findings into services, cookies and a plain verdict.
 *
 * @package CookieSure
 */

namespace CookieSure\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure logic (no WordPress calls besides wp_parse_url), so it is covered by the self-checks.
 */
final class Classifier {

	/**
	 * Builds the stored scan result.
	 *
	 * @param array    $pages    Each: url, requests (URLs), cookies (names), inline (service ids).
	 * @param string   $own_host This site's host.
	 * @param int      $time     Unix time of the scan.
	 * @param string[] $browser  Cookies that were already in the admin's browser and that no scanned page set or changed.
	 * @return array
	 */
	public static function classify( $pages, $own_host, $time, $browser = array() ) {
		$own      = Library::bare_host( $own_host );
		$services = array();
		$unknown  = array();
		$cookies  = array();
		$paths    = array();

		foreach ( $pages as $page ) {
			$path    = self::path( $page['url'] );
			$paths[] = $path;

			foreach ( $page['requests'] as $url ) {
				$host = wp_parse_url( $url, PHP_URL_HOST );
				if ( ! $host || Library::bare_host( $host ) === $own ) {
					continue;
				}
				$id = Library::match_url( $url );
				if ( $id ) {
					self::add_service( $services, $id, $path );
				} else {
					$key               = Library::bare_host( $host );
					$unknown[ $key ][] = $path;
				}
			}
			foreach ( $page['inline'] as $id ) {
				if ( Library::get( $id ) ) {
					self::add_service( $services, $id, $path );
				}
			}
			foreach ( $page['cookies'] as $name ) {
				$id = Library::match_cookie( $name );
				if ( ! isset( $cookies[ $name ] ) ) {
					$cookies[ $name ] = array( 'id' => $id, 'pages' => array() );
				}
				$cookies[ $name ]['pages'][] = $path;
				// A cookie of a known outside service proves that service runs here.
				if ( $id && ! in_array( Library::get( $id )['category'], array( 'necessary' ), true ) ) {
					self::add_service( $services, $id, $path );
				}
			}
		}

		// Listed for completeness, but not proof that this site sets them (and they never make a service "found").
		foreach ( $browser as $name ) {
			if ( ! isset( $cookies[ $name ] ) ) {
				$cookies[ $name ] = array(
					'id'      => Library::match_cookie( $name ),
					'pages'   => array(),
					'browser' => true,
				);
			}
		}

		$service_rows = array();
		foreach ( $services as $id => $found_on ) {
			$s              = Library::get( $id );
			$service_rows[] = array(
				'id'       => $id,
				'name'     => $s['name'],
				'company'  => $s['company'],
				'category' => $s['category'],
				'fix'      => $s['fix'],
				'status'   => self::status( $s ),
				'pages'    => self::unique( $found_on ),
			);
		}
		usort( $service_rows, array( __CLASS__, 'by_status' ) );

		$cookie_rows = array();
		foreach ( $cookies as $name => $c ) {
			$s             = $c['id'] ? Library::get( $c['id'] ) : null;
			$cookie_rows[] = array(
				'name'         => $name,
				'service'      => $s ? $s['name'] : '',
				'category'     => $s ? $s['category'] : 'unknown',
				'consent'      => $s ? (bool) $s['consent'] : null,
				'pages'        => self::unique( $c['pages'] ),
				'browser_only' => ! empty( $c['browser'] ),
			);
		}

		$unknown_rows = array();
		foreach ( $unknown as $host => $found_on ) {
			$unknown_rows[] = array( 'host' => $host, 'pages' => self::unique( $found_on ) );
		}

		return array(
			'time'     => (int) $time,
			'pages'    => self::unique( $paths ),
			'services' => $service_rows,
			'cookies'  => $cookie_rows,
			'unknown'  => $unknown_rows,
			'verdict'  => self::verdict( $service_rows, $cookie_rows, $unknown_rows ),
		);
	}

	/**
	 * Status of one service: needs-consent (banner), fixable (CookieSure can remove the need), fine.
	 *
	 * @param array $service Library entry.
	 * @return string
	 */
	public static function status( $service ) {
		if ( empty( $service['consent'] ) ) {
			return 'fine';
		}
		return empty( $service['fix'] ) ? 'needs-consent' : 'fixable';
	}

	/**
	 * Do you need a banner, and why.
	 *
	 * @param array $services Service rows.
	 * @param array $cookies  Cookie rows.
	 * @param array $unknown  Unknown host rows.
	 * @return array{banner:bool,because:string[],fixable:string[],unknown_hosts:int,unknown_cookies:int}
	 */
	public static function verdict( $services, $cookies, $unknown ) {
		$because = array();
		$fixable = array();
		foreach ( $services as $s ) {
			if ( 'needs-consent' === $s['status'] ) {
				$because[] = $s['name'];
			} elseif ( 'fixable' === $s['status'] ) {
				$fixable[] = $s['name'];
			}
		}
		$unknown_cookies = 0;
		foreach ( $cookies as $c ) {
			if ( null === $c['consent'] && empty( $c['browser_only'] ) && empty( $c['marked'] ) ) {
				++$unknown_cookies;
			}
		}
		$unknown_hosts = 0;
		foreach ( $unknown as $u ) {
			if ( empty( $u['marked'] ) ) {
				++$unknown_hosts;
			}
		}
		return array(
			'banner'          => ! empty( $because ),
			'because'         => $because,
			'fixable'         => $fixable,
			'unknown_hosts'   => $unknown_hosts,
			'unknown_cookies' => $unknown_cookies,
		);
	}

	/**
	 * The admin's own answers for things the library does not know, applied to a stored scan. Pure.
	 * "necessary" = needed for the site, no consent; "ignore" = not ours / not relevant, left out of the counts.
	 *
	 * @param array|null $result Stored scan.
	 * @param array      $marks  {cookies: name => necessary|ignore, hosts: host => necessary|ignore}.
	 * @return array|null
	 */
	public static function apply_marks( $result, $marks ) {
		if ( ! is_array( $result ) ) {
			return $result;
		}
		$cookie_marks = isset( $marks['cookies'] ) && is_array( $marks['cookies'] ) ? $marks['cookies'] : array();
		$host_marks   = isset( $marks['hosts'] ) && is_array( $marks['hosts'] ) ? $marks['hosts'] : array();
		foreach ( (array) ( $result['cookies'] ?? array() ) as $i => $c ) {
			$mark = isset( $cookie_marks[ $c['name'] ] ) ? $cookie_marks[ $c['name'] ] : '';
			if ( 'unknown' !== $c['category'] || ! in_array( $mark, array( 'necessary', 'ignore' ), true ) ) {
				continue;
			}
			$result['cookies'][ $i ]['marked'] = $mark;
			if ( 'necessary' === $mark ) {
				$result['cookies'][ $i ]['category'] = 'necessary';
				$result['cookies'][ $i ]['consent']  = false;
			}
		}
		foreach ( (array) ( $result['unknown'] ?? array() ) as $i => $u ) {
			$mark = isset( $host_marks[ $u['host'] ] ) ? $host_marks[ $u['host'] ] : '';
			if ( in_array( $mark, array( 'necessary', 'ignore' ), true ) ) {
				$result['unknown'][ $i ]['marked'] = $mark;
			}
		}
		$result['verdict'] = self::verdict( (array) ( $result['services'] ?? array() ), (array) ( $result['cookies'] ?? array() ), (array) ( $result['unknown'] ?? array() ) );
		return $result;
	}

	/**
	 * Records a service on a page.
	 *
	 * @param array  $services Map id => pages.
	 * @param string $id       Service id.
	 * @param string $path     Page path.
	 */
	private static function add_service( &$services, $id, $path ) {
		$services[ $id ][] = $path;
	}

	/**
	 * Site-relative path of a page URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function path( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		return $path ? $path : '/';
	}

	/**
	 * Unique values in first-seen order.
	 *
	 * @param array $list Values.
	 * @return array
	 */
	private static function unique( $list ) {
		return array_values( array_unique( $list ) );
	}

	/**
	 * Sort: needs-consent, fixable, fine; then by name.
	 *
	 * @param array $a Row.
	 * @param array $b Row.
	 * @return int
	 */
	public static function by_status( $a, $b ) {
		$order = array( 'needs-consent' => 0, 'fixable' => 1, 'fine' => 2 );
		$diff  = $order[ $a['status'] ] - $order[ $b['status'] ];
		return 0 !== $diff ? $diff : strcmp( $a['name'], $b['name'] );
	}
}
