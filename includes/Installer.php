<?php
/**
 * Creates and upgrades the database tables and the uploads folder.
 *
 * @package CookieSure
 */

namespace CookieSure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation and schema upgrades.
 */
final class Installer {

	const DB_VERSION = 4;
	const DB_OPTION  = 'cookiesure_db_version';
	const DB_ERROR   = 'cookiesure_db_error';
	const RETRY      = 'cookiesure_db_retry';

	/**
	 * Runs on plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		self::uploads_dir();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}
	}

	/**
	 * Upgrades the schema when the stored version is older (activation does not run on update).
	 */
	public static function maybe_upgrade() {
		if ( (int) get_option( self::DB_OPTION, 0 ) >= self::DB_VERSION || get_transient( self::RETRY ) ) {
			return;
		}
		self::create_tables();
		if ( (int) get_option( self::DB_OPTION, 0 ) < self::DB_VERSION ) {
			set_transient( self::RETRY, 1, HOUR_IN_SECONDS ); // Failed: try again in an hour, not on every page view.
		}
	}

	/**
	 * Row key of a stats row: page, referrer host and device in one short value, so the unique
	 * index stays far below the 767-byte limit of older MySQL setups with utf8mb4. Pure.
	 *
	 * @param string $path     Page path.
	 * @param string $referrer Referrer host.
	 * @param string $device   Device type.
	 * @return string 32 hex chars.
	 */
	public static function stats_key( $path, $referrer, $device ) {
		return md5( $path . '|' . $referrer . '|' . $device );
	}

	/**
	 * Schema 3 → 4: the stats table gets the short row key and loses its long four-column unique index.
	 * Runs before dbDelta, which cannot add a unique index over rows that are still empty.
	 */
	private static function migrate_stats_key() {
		global $wpdb;
		$t = self::tables()['stats'];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- own table, one-time schema upgrade.
		if ( ! self::table_exists( $t ) ) {
			return;
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $t, 'k' ) ) ) {
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN k char(32) NOT NULL DEFAULT '' AFTER device", $t ) );
		}
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET k = MD5(CONCAT(page_path, '|', referrer, '|', device)) WHERE k = ''", $t ) );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $t, 'day_k' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD UNIQUE KEY day_k (day, k)', $t ) );
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $t, 'day_page_ref_dev' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX day_page_ref_dev', $t ) );
		}
		// phpcs:enable
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	public static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check.
	}

	/**
	 * Admin notice when the tables could not be created (shown to people who can manage the plugin).
	 */
	public static function notice() {
		$error = get_option( self::DB_ERROR, '' );
		if ( '' === $error || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'CookieSure could not create its database tables, so the consent log and stats are paused. Please ask your host to check the database. Details:', 'cookiesure' ) . ' <code>' . esc_html( $error ) . '</code></p></div>';
	}

	/**
	 * Table names.
	 *
	 * @return array{log:string,stats:string}
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'log'   => $wpdb->prefix . 'cookiesure_log',
			'stats' => $wpdb->prefix . 'cookiesure_stats',
			'seen'  => $wpdb->prefix . 'cookiesure_seen',
			'dims'  => $wpdb->prefix . 'cookiesure_dims',
		);
	}

	/**
	 * Creates or updates both tables with dbDelta.
	 */
	private static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();
		$before  = (int) get_option( self::DB_OPTION, 0 );
		if ( $before > 0 && $before < 4 ) {
			self::migrate_stats_key();
		}

		// Consent log: one row per visitor choice. No raw IP is ever stored.
		dbDelta(
			"CREATE TABLE {$t['log']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				consent_id char(32) NOT NULL,
				choice varchar(20) NOT NULL,
				categories varchar(191) NOT NULL DEFAULT '',
				region varchar(8) NOT NULL DEFAULT '',
				gpc tinyint(1) NOT NULL DEFAULT 0,
				page_path varchar(191) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY consent_id (consent_id)
			) {$charset};"
		);

		// Cookieless stats: daily counters per page, referrer host and device.
		dbDelta(
			"CREATE TABLE {$t['stats']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				page_path varchar(191) NOT NULL DEFAULT '',
				referrer varchar(100) NOT NULL DEFAULT '',
				device varchar(10) NOT NULL DEFAULT '',
				k char(32) NOT NULL DEFAULT '',
				views int(10) unsigned NOT NULL DEFAULT 0,
				visitors int(10) unsigned NOT NULL DEFAULT 0,
				bounces int(10) unsigned NOT NULL DEFAULT 0,
				time_sum int(10) unsigned NOT NULL DEFAULT 0,
				time_n int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_k (day,k)
			) {$charset};"
		);

		// Today's and yesterday's visitor hashes (16 hex chars of a daily-salted HMAC). Purged daily.
		// n = page views today, entry = the stats row of the first page (for bounces), last = time of the last view (online now).
		dbDelta(
			"CREATE TABLE {$t['seen']} (
				day date NOT NULL,
				hash char(16) NOT NULL,
				n smallint(5) unsigned NOT NULL DEFAULT 1,
				entry bigint(20) unsigned NOT NULL DEFAULT 0,
				last int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day,hash),
				KEY last (last)
			) {$charset};"
		);

		// Daily visitors per country (c), browser (b) and system (o); visitors and views per hour (h).
		dbDelta(
			"CREATE TABLE {$t['dims']} (
				day date NOT NULL,
				kind char(1) NOT NULL,
				value varchar(40) NOT NULL DEFAULT '',
				visitors int(10) unsigned NOT NULL DEFAULT 0,
				views int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day,kind,value)
			) {$charset};"
		);

		// Only a complete schema counts as current; otherwise keep the old version so the upgrade runs again.
		$missing = array_filter(
			$t,
			static function ( $table ) {
				return ! self::table_exists( $table );
			}
		);
		if ( $missing ) {
			update_option( self::DB_ERROR, sprintf( 'Missing: %s. %s', implode( ', ', $missing ), (string) $wpdb->last_error ), false );
			return;
		}
		update_option( self::DB_OPTION, self::DB_VERSION, false );
		delete_option( self::DB_ERROR );
		delete_transient( self::RETRY );
	}

	/**
	 * Creates wp-content/uploads/cookiesure for local fonts and embed thumbnails.
	 */
	private static function uploads_dir() {
		$uploads = wp_upload_dir( null, false );
		if ( empty( $uploads['basedir'] ) ) {
			return;
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'cookiesure';
		if ( wp_mkdir_p( $dir ) && ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one tiny stub file during activation.
		}
	}
}
