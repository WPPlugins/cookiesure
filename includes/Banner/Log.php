<?php
/**
 * Consent log: proof of every choice, stored on this site only.
 *
 * @package CookieSure
 */

namespace CookieSure\Banner;

use CookieSure\Installer;
use CookieSure\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * No IP address or user id is stored. The consent id is a random value from the visitor's browser.
 */
final class Log {

	const CHOICES = array( 'accept', 'reject', 'custom', 'optout', 'ok' );
	const CRON    = 'cookiesure_daily';

	/**
	 * Validates and stores one choice.
	 *
	 * @param array $in Raw input: id, choice, c {statistics,marketing,media}, region, gpc, path.
	 * @return bool
	 */
	public static function add( $in ) {
		global $wpdb;
		$row = self::clean( $in );
		if ( ! $row ) {
			return false;
		}
		return (bool) $wpdb->insert( Installer::tables()['log'], $row, array( '%s', '%s', '%s', '%s', '%s', '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table.
	}

	/**
	 * Row from raw input, or null when invalid. Pure, covered by the self-checks.
	 *
	 * @param mixed $in Raw input.
	 * @return array|null
	 */
	public static function clean( $in ) {
		if ( ! is_array( $in ) || empty( $in['id'] ) || ! preg_match( '/^[a-f0-9]{32}$/', (string) $in['id'] ) ) {
			return null;
		}
		$choice = isset( $in['choice'] ) ? (string) $in['choice'] : '';
		if ( ! in_array( $choice, self::CHOICES, true ) ) {
			return null;
		}
		$granted = array();
		$c       = isset( $in['c'] ) && is_array( $in['c'] ) ? $in['c'] : array();
		foreach ( array( 'statistics', 'marketing', 'media' ) as $cat ) {
			if ( ! empty( $c[ $cat ] ) ) {
				$granted[] = $cat;
			}
		}
		$region = isset( $in['region'] ) ? (string) $in['region'] : '';
		$path   = isset( $in['path'] ) ? (string) $in['path'] : '';
		$path   = '/' === substr( $path, 0, 1 ) ? substr( preg_replace( '/[^A-Za-z0-9\/_\-.~%]/', '', strtok( $path, '?#' ) ), 0, 191 ) : '';
		return array(
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
			'consent_id' => (string) $in['id'],
			'choice'     => $choice,
			'categories' => implode( ',', $granted ),
			'region'     => in_array( $region, array( 'eu', 'us', 'rest', 'unknown' ), true ) ? $region : '',
			'gpc'        => empty( $in['gpc'] ) ? 0 : 1,
			'page_path'  => $path,
		);
	}

	/**
	 * Latest entries.
	 *
	 * @param string $choice Filter: all or one choice.
	 * @param int    $limit  Rows.
	 * @return array
	 */
	public static function latest( $choice = 'all', $limit = 100 ) {
		global $wpdb;
		$t = Installer::tables()['log'];
		if ( in_array( $choice, self::CHOICES, true ) ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT created_at, consent_id, choice, categories, region, gpc, page_path FROM %i WHERE choice = %s ORDER BY id DESC LIMIT %d', $t, $choice, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT created_at, consent_id, choice, categories, region, gpc, page_path FROM %i ORDER BY id DESC LIMIT %d', $t, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
	}

	/**
	 * Counts per choice this calendar month (UTC).
	 *
	 * @return array choice => count, plus total.
	 */
	public static function month_counts() {
		global $wpdb;
		$t    = Installer::tables()['log'];
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT choice, COUNT(*) AS n FROM %i WHERE created_at >= %s GROUP BY choice', $t, gmdate( 'Y-m-01 00:00:00' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$out  = array( 'total' => 0 );
		foreach ( (array) $rows as $r ) {
			$out[ $r['choice'] ] = (int) $r['n'];
			$out['total']       += (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Daily cron: deletes entries older than the retention setting.
	 */
	public static function purge() {
		global $wpdb;
		$t    = Installer::tables()['log'];
		$days = (int) Settings::get( 'log_days' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $t, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
	}

	/**
	 * admin-post.php?action=cookiesure_export_log: the whole log as CSV.
	 */
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'cookiesure' ), 403 );
		}
		check_admin_referer( 'cookiesure_export_log' );
		global $wpdb;
		$t    = Installer::tables()['log'];
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT created_at, consent_id, choice, categories, region, gpc, page_path FROM %i ORDER BY id ASC LIMIT 100000', $t ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=cookiesure-consent-log-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.
		fputcsv( $out, array( 'time_utc', 'consent_id', 'choice', 'allowed', 'region', 'gpc', 'page' ) );
		foreach ( (array) $rows as $r ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), array_values( $r ) ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming a download.
		exit;
	}

	/**
	 * Stops spreadsheet formula injection.
	 *
	 * @param mixed $value Cell.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}
}
