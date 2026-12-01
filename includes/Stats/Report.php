<?php
/**
 * Reads the cookieless stats for the Stats screen and the dashboard widget.
 *
 * @package CookieSure
 */

namespace CookieSure\Stats;

use CookieSure\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Totals, visitors per day, top pages and sources.
 */
final class Report {

	/**
	 * Friendly name for a referrer host. "" means typed in or bookmarked.
	 *
	 * @param string $host Referrer host.
	 * @return string
	 */
	public static function source_label( $host ) {
		if ( '' === $host ) {
			return __( 'Direct', 'cookiesure' );
		}
		$known = array(
			'/(^|\.)google\.[a-z.]+$/'                  => __( 'Google search', 'cookiesure' ),
			'/(^|\.)bing\.com$/'                        => 'Bing',
			'/(^|\.)duckduckgo\.com$/'                  => 'DuckDuckGo',
			'/(^|\.)(yahoo|ecosia|qwant|brave)\.[a-z.]+$/' => __( 'Other search', 'cookiesure' ),
			'/(^|\.)(facebook\.com|fb\.com|fb\.me)$/'   => 'Facebook',
			'/(^|\.)instagram\.com$/'                   => 'Instagram',
			'/(^|\.)(t\.co|x\.com|twitter\.com)$/'      => 'X (Twitter)',
			'/(^|\.)(linkedin\.com|lnkd\.in)$/'         => 'LinkedIn',
			'/(^|\.)(youtube\.com|youtu\.be)$/'         => 'YouTube',
			'/(^|\.)pinterest\.[a-z.]+$/'               => 'Pinterest',
			'/(^|\.)reddit\.com$/'                      => 'Reddit',
			'/(^|\.)(chatgpt\.com|openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com)$/' => __( 'AI assistants', 'cookiesure' ),
		);
		foreach ( $known as $re => $label ) {
			if ( preg_match( $re, $host ) ) {
				return $label;
			}
		}
		return $host;
	}

	/**
	 * Groups referrer rows into labels, top 4 + "Other", with percentages of all visitors.
	 *
	 * @param array $rows  host => visitors.
	 * @param int   $total All visitors.
	 * @return array[] {name, n, pct}
	 */
	public static function group_sources( $rows, $total ) {
		$by = array();
		foreach ( $rows as $host => $n ) {
			$label        = self::source_label( (string) $host );
			$by[ $label ] = ( isset( $by[ $label ] ) ? $by[ $label ] : 0 ) + (int) $n;
		}
		arsort( $by );
		$out   = array();
		$other = 0;
		$i     = 0;
		foreach ( $by as $label => $n ) {
			if ( $i++ < 4 ) {
				$out[] = array( 'name' => $label, 'n' => $n );
			} else {
				$other += $n;
			}
		}
		if ( $other ) {
			$out[] = array( 'name' => __( 'Other', 'cookiesure' ), 'n' => $other );
		}
		foreach ( $out as &$row ) {
			$row['pct'] = $total ? (int) round( 100 * $row['n'] / $total ) : 0;
		}
		return $out;
	}

	/**
	 * Time buckets for a period, oldest first, and the same buckets for the period before.
	 * Today = 24 hours ("Y-m-d HH"), 7 or 30 = days ("Y-m-d"), 365 = 12 months ("Y-m").
	 *
	 * @param int    $days  1, 7, 30 or 365.
	 * @param string $today Y-m-d.
	 * @return array{unit:string,cur:string[],prev:string[],labels:string[],from:string,to:string,pfrom:string,pto:string}
	 */
	public static function buckets( $days, $today ) {
		$base = strtotime( $today . ' 12:00:00 UTC' );
		$day  = static function ( $back ) use ( $base ) {
			return gmdate( 'Y-m-d', $base - $back * DAY_IN_SECONDS );
		};
		if ( 1 === $days ) {
			$yday   = $day( 1 );
			$cur    = array();
			$prev   = array();
			$labels = array();
			for ( $h = 0; $h < 24; $h++ ) {
				$hh       = sprintf( '%02d', $h );
				$cur[]    = $today . ' ' . $hh;
				$prev[]   = $yday . ' ' . $hh;
				$labels[] = $hh . ':00';
			}
			return array(
				'unit'   => 'hour',
				'cur'    => $cur,
				'prev'   => $prev,
				'labels' => $labels,
				'from'   => $today,
				'to'     => $today,
				'pfrom'  => $yday,
				'pto'    => $yday,
			);
		}
		if ( 365 === $days ) {
			$y     = (int) substr( $today, 0, 4 );
			$m     = (int) substr( $today, 5, 2 );
			$month = static function ( $back ) use ( $y, $m ) {
				return gmdate( 'Y-m', gmmktime( 12, 0, 0, $m - $back, 1, $y ) );
			};
			$cur  = array();
			$prev = array();
			for ( $i = 11; $i >= 0; $i-- ) {
				$cur[]  = $month( $i );
				$prev[] = $month( $i + 12 );
			}
			return array(
				'unit'   => 'month',
				'cur'    => $cur,
				'prev'   => $prev,
				'labels' => $cur,
				'from'   => $cur[0] . '-01',
				'to'     => $today,
				'pfrom'  => $prev[0] . '-01',
				'pto'    => gmdate( 'Y-m-t', gmmktime( 12, 0, 0, $m, 1, $y - 1 ) ),
			);
		}
		$cur  = array();
		$prev = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$cur[]  = $day( $i );
			$prev[] = $day( $i + $days );
		}
		return array(
			'unit'   => 'day',
			'cur'    => $cur,
			'prev'   => $prev,
			'labels' => $cur,
			'from'   => $cur[0],
			'to'     => $today,
			'pfrom'  => $prev[0],
			'pto'    => $prev[ $days - 1 ],
		);
	}

	/**
	 * Top entries with their share, the rest summed as "Other" (value "*").
	 *
	 * @param array $rows  value => visitors.
	 * @param int   $limit How many to list.
	 * @return array[] {value, n, pct}
	 */
	public static function top_share( $rows, $limit ) {
		arsort( $rows );
		$total = array_sum( $rows );
		$out   = array();
		$other = 0;
		foreach ( $rows as $value => $n ) {
			if ( count( $out ) < $limit ) {
				$out[] = array(
					'value' => (string) $value,
					'n'     => (int) $n,
				);
			} else {
				$other += (int) $n;
			}
		}
		if ( $other ) {
			$out[] = array(
				'value' => '*',
				'n'     => $other,
			);
		}
		foreach ( $out as &$row ) {
			$row['pct'] = $total ? (int) round( 100 * $row['n'] / $total ) : 0;
		}
		return $out;
	}

	/**
	 * Page title for a path, or the path itself.
	 *
	 * @param string $path Page path.
	 * @return string
	 */
	private static function page_label( $path ) {
		if ( '/' === $path ) {
			return __( 'Home', 'cookiesure' );
		}
		$id = url_to_postid( home_url( $path ) );
		return $id ? wp_strip_all_tags( get_the_title( $id ) ) : $path;
	}

	/**
	 * Everything the Stats screen shows.
	 *
	 * @param int $days 1 (today), 7, 30 or 365.
	 * @return array
	 */
	public static function summary( $days ) {
		global $wpdb;
		$days  = in_array( (int) $days, array( 1, 7, 30, 365 ), true ) ? (int) $days : 7;
		$t     = Installer::tables();
		$today = wp_date( 'Y-m-d' );
		$b     = self::buckets( $days, $today );
		$from  = $b['from'];
		$to    = $b['to'];

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own tables (names as %i identifiers), live numbers, not worth caching.
		if ( 1 === $days ) {
			$per = $wpdb->get_results( $wpdb->prepare( "SELECT CONCAT(day, ' ', value) k, visitors v, views p FROM %i WHERE kind = 'h' AND day IN (%s, %s)", $t['dims'], $b['pfrom'], $to ), ARRAY_A );
		} elseif ( 365 === $days ) {
			$per = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(day, '%%Y-%%m') k, SUM(visitors) v, SUM(views) p FROM %i WHERE day BETWEEN %s AND %s GROUP BY k", $t['stats'], $b['pfrom'], $to ), ARRAY_A );
		} else {
			$per = $wpdb->get_results( $wpdb->prepare( 'SELECT day k, SUM(visitors) v, SUM(views) p FROM %i WHERE day BETWEEN %s AND %s GROUP BY day', $t['stats'], $b['pfrom'], $to ), ARRAY_A );
		}
		$total   = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(visitors) v, SUM(views) p, SUM(bounces) b FROM %i WHERE day BETWEEN %s AND %s', $t['stats'], $from, $to ), ARRAY_A );
		$ptotal  = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(visitors) v, SUM(views) p, SUM(bounces) b FROM %i WHERE day BETWEEN %s AND %s', $t['stats'], $b['pfrom'], $b['pto'] ), ARRAY_A );
		$pages   = $wpdb->get_results( $wpdb->prepare( 'SELECT page_path, SUM(views) p, SUM(time_sum) ts, SUM(time_n) tn FROM %i WHERE day BETWEEN %s AND %s GROUP BY page_path HAVING p > 0 ORDER BY p DESC LIMIT 6', $t['stats'], $from, $to ), ARRAY_A );
		$entry   = $wpdb->get_results( $wpdb->prepare( 'SELECT page_path, SUM(visitors) v, SUM(bounces) b FROM %i WHERE day BETWEEN %s AND %s GROUP BY page_path HAVING v > 0 ORDER BY v DESC LIMIT 6', $t['stats'], $from, $to ), ARRAY_A );
		$refs    = $wpdb->get_results( $wpdb->prepare( 'SELECT referrer, SUM(visitors) v FROM %i WHERE day BETWEEN %s AND %s AND visitors > 0 GROUP BY referrer', $t['stats'], $from, $to ), ARRAY_A );
		$devices = $wpdb->get_results( $wpdb->prepare( 'SELECT device, SUM(visitors) v FROM %i WHERE day BETWEEN %s AND %s AND visitors > 0 GROUP BY device', $t['stats'], $from, $to ), ARRAY_A );
		$dims    = $wpdb->get_results( $wpdb->prepare( "SELECT kind, value, SUM(visitors) v FROM %i WHERE kind IN ('c', 'b', 'o') AND day BETWEEN %s AND %s GROUP BY kind, value", $t['dims'], $from, $to ), ARRAY_A );
		$online  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE last >= %d', $t['seen'], time() - 5 * MINUTE_IN_SECONDS ) );
		// phpcs:enable

		$rows = array();
		foreach ( (array) $per as $r ) {
			$rows[ $r['k'] ] = array( (int) $r['v'], (int) $r['p'] );
		}
		$series = array();
		foreach ( $b['cur'] as $i => $k ) {
			$pk       = $b['prev'][ $i ];
			$series[] = array(
				'day'           => $b['labels'][ $i ],
				'visitors'      => isset( $rows[ $k ] ) ? $rows[ $k ][0] : 0,
				'views'         => isset( $rows[ $k ] ) ? $rows[ $k ][1] : 0,
				'prev_visitors' => isset( $rows[ $pk ] ) ? $rows[ $pk ][0] : 0,
				'prev_views'    => isset( $rows[ $pk ] ) ? $rows[ $pk ][1] : 0,
			);
		}

		$visitors = (int) $total['v'];
		$views    = (int) $total['p'];
		$prev     = array(
			'visitors' => (int) $ptotal['v'],
			'views'    => (int) $ptotal['p'],
			'bounce'   => $ptotal['v'] ? (int) round( 100 * $ptotal['b'] / $ptotal['v'] ) : null,
		);
		if ( 1 === $days ) {
			// Today so far against yesterday up to the same hour.
			$hour             = (int) wp_date( 'G' );
			$prev['visitors'] = array_sum( array_slice( wp_list_pluck( $series, 'prev_visitors' ), 0, $hour + 1 ) );
			$prev['views']    = array_sum( array_slice( wp_list_pluck( $series, 'prev_views' ), 0, $hour + 1 ) );
		}
		$prev['per'] = $prev['visitors'] ? round( $prev['views'] / $prev['visitors'], 1 ) : 0;

		$sources = self::group_sources( wp_list_pluck( (array) $refs, 'v', 'referrer' ), $visitors );
		$device  = array();
		$dev_all = array_sum( wp_list_pluck( (array) $devices, 'v' ) );
		foreach ( (array) $devices as $r ) {
			$device[ $r['device'] ] = $dev_all ? (int) round( 100 * $r['v'] / $dev_all ) : 0;
		}
		$by = array(
			'c' => array(),
			'b' => array(),
			'o' => array(),
		);
		foreach ( (array) $dims as $r ) {
			$by[ $r['kind'] ][ $r['value'] ] = (int) $r['v'];
		}

		return array(
			'days'      => $days,
			'unit'      => $b['unit'],
			'series'    => $series,
			'visitors'  => $visitors,
			'views'     => $views,
			'per'       => $visitors ? round( $views / $visitors, 1 ) : 0,
			'bounce'    => $visitors ? (int) round( 100 * $total['b'] / $visitors ) : null,
			'prev'      => $prev,
			'online'    => $online,
			'top'       => $sources ? $sources[0]['name'] : '',
			'pages'     => array_map(
				static function ( $r ) {
					return array(
						'path' => $r['page_path'],
						'name' => self::page_label( $r['page_path'] ),
						'n'    => (int) $r['p'],
						'time' => $r['tn'] ? (int) round( $r['ts'] / $r['tn'] ) : null,
					);
				},
				(array) $pages
			),
			'entry'     => array_map(
				static function ( $r ) {
					return array(
						'path'   => $r['page_path'],
						'name'   => self::page_label( $r['page_path'] ),
						'n'      => (int) $r['v'],
						'bounce' => (int) round( 100 * $r['b'] / $r['v'] ),
					);
				},
				(array) $entry
			),
			'sources'   => $sources,
			'devices'   => $device,
			'countries' => self::top_share( $by['c'], 6 ),
			'browsers'  => self::top_share( $by['b'], 4 ),
			'systems'   => self::top_share( $by['o'], 4 ),
		);
	}
}
