<?php
/**
 * Cookieless visitor counting.
 *
 * @package CookieSure
 */

namespace CookieSure\Stats;

use CookieSure\Installer;
use CookieSure\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts page views and daily visitors without cookies or browser storage.
 *
 * A visitor is a keyed hash of IP + browser + day. The key (salt) is random, changes every day
 * and the old one is deleted, so hashes cannot be linked across days or turned back into an IP.
 * Only the first 16 hex characters are kept, and only for today and yesterday.
 */
final class Counter {

	const SALT = 'cookiesure_stats_salt';

	/**
	 * Registers hooks.
	 */
	public static function register() {
		add_action( 'cookiesure_daily', array( __CLASS__, 'purge' ) );
		if ( Settings::get( 'stats_on' ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'script' ), 100 );
		}
	}

	/**
	 * Tiny inline beacon. Not printed for people who can edit the site, so your own visits do not count.
	 */
	public static function script() {
		if ( is_admin() || is_feed() || is_preview() || is_404() || current_user_can( 'edit_posts' ) || \CookieSure\Compat::is_builder() ) {
			return;
		}
		$url = esc_url_raw( rest_url( 'cookiesure/v1/hit' ) );
		// One hit on load (path, outside referrer, time zone for the country when the host sends none),
		// then the seconds on the page once when the tab is hidden or closed.
		$js = '(function(){try{var u=' . wp_json_encode( $url ) . ',p=location.pathname,r=document.referrer,z="",d=0,'
			. 's=function(o){var b=JSON.stringify(o);if(navigator.sendBeacon){navigator.sendBeacon(u,new Blob([b],{type:"application/json"}))}else{fetch(u,{method:"POST",body:b,keepalive:true,credentials:"omit",headers:{"Content-Type":"application/json"}})}};'
			. 'try{z=Intl.DateTimeFormat().resolvedOptions().timeZone||""}catch(e){}'
			. 's({p:p,r:r&&r.indexOf(location.origin)!==0?r:"",z:z});'
			. 'addEventListener("visibilitychange",function(){if(!d&&document.visibilityState==="hidden"){d=1;s({p:p,e:Math.round(performance.now()/1000)})}})}catch(e){}})();';
		wp_print_inline_script_tag( $js, array( 'id' => 'cookiesure-stats' ) );
	}

	/**
	 * Page path only: starts with "/", no query, no fragment, max 191 chars.
	 *
	 * @param mixed $path Raw path.
	 * @return string|null
	 */
	public static function clean_path( $path ) {
		if ( ! is_string( $path ) || '' === $path || '/' !== $path[0] || 0 === strpos( $path, '//' ) ) {
			return null;
		}
		$path = preg_replace( '/[?#].*$/s', '', $path );
		$path = preg_replace( '/[^\w\-\/.~%@!$&\'()*+,;=:]/u', '', $path );
		return '' === $path ? null : substr( $path, 0, 191 );
	}

	/**
	 * Referrer host without "www.", or "" for none / this site.
	 *
	 * @param mixed  $referrer Full referrer URL.
	 * @param string $own_host This site's host.
	 * @return string
	 */
	public static function source_host( $referrer, $own_host ) {
		if ( ! is_string( $referrer ) || '' === $referrer ) {
			return '';
		}
		$host = strtolower( (string) wp_parse_url( $referrer, PHP_URL_HOST ) );
		$host = preg_replace( '/^www\./', '', $host );
		if ( '' === $host || ! preg_match( '/^[a-z0-9.-]{1,100}$/', $host ) || preg_replace( '/^www\./', '', strtolower( $own_host ) ) === $host ) {
			return '';
		}
		return $host;
	}

	/**
	 * Device type from the user agent.
	 *
	 * @param string $ua User agent.
	 * @return string mobile|tablet|desktop
	 */
	public static function device( $ua ) {
		if ( preg_match( '/iPad|Tablet|Kindle|Silk|PlayBook|Android(?!.*Mobile)/i', $ua ) ) {
			return 'tablet';
		}
		return preg_match( '/Mobi|iPhone|iPod|Android.*Mobile|Windows Phone/i', $ua ) ? 'mobile' : 'desktop';
	}

	/**
	 * Browser name from the user agent (order matters: Edge and Opera also say Chrome, Chrome also says Safari).
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function browser( $ua ) {
		$list = array(
			'Edge'             => '/Edg(e|A|iOS)?\//',
			'Opera'            => '/OPR\/|Opera/',
			'Samsung Internet' => '/SamsungBrowser/',
			'Firefox'          => '/Firefox\/|FxiOS/',
			'Chrome'           => '/Chrome\/|CriOS/',
			'Safari'           => '/Safari\//',
		);
		foreach ( $list as $name => $re ) {
			if ( preg_match( $re, $ua ) ) {
				return $name;
			}
		}
		return 'Other';
	}

	/**
	 * Operating system from the user agent.
	 *
	 * @param string $ua User agent.
	 * @return string
	 */
	public static function os( $ua ) {
		$list = array(
			'iOS'      => '/iPhone|iPad|iPod/',
			'Android'  => '/Android/',
			'Windows'  => '/Windows/',
			'ChromeOS' => '/CrOS/',
			'macOS'    => '/Mac OS X|Macintosh/',
			'Linux'    => '/Linux/',
		);
		foreach ( $list as $name => $re ) {
			if ( preg_match( $re, $ua ) ) {
				return $name;
			}
		}
		return 'Other';
	}

	/**
	 * Visitor country: the host or CDN header when there is one, else the country of the browser's time zone.
	 * Never looked up from the IP address.
	 *
	 * @param string $header Two-letter code from a request header, or ''.
	 * @param mixed  $tz     IANA time zone from the browser, like "Europe/Berlin".
	 * @return string Two-letter code or ''.
	 */
	public static function country( $header, $tz ) {
		if ( preg_match( '/^[A-Z]{2}$/', $header ) && ! in_array( $header, array( 'XX', 'T1', 'A1', 'A2', 'O1', 'EU', 'AP' ), true ) ) {
			return $header;
		}
		if ( ! is_string( $tz ) || ! preg_match( '#^[A-Za-z]+/[A-Za-z0-9_+\-/]{1,40}$#', $tz ) ) {
			return '';
		}
		try {
			$loc = ( new \DateTimeZone( $tz ) )->getLocation();
		} catch ( \Exception $e ) {
			return '';
		}
		$code = is_array( $loc ) && isset( $loc['country_code'] ) ? $loc['country_code'] : '';
		return preg_match( '/^[A-Z]{2}$/', $code ) ? $code : '';
	}

	/**
	 * Crawlers, uptime checkers and empty agents are not visitors.
	 *
	 * @param string $ua User agent.
	 * @return bool
	 */
	public static function is_bot( $ua ) {
		return '' === trim( $ua ) || (bool) preg_match( '/bot|crawl|spider|slurp|preview|lighthouse|pingdom|uptime|monitor|headless|phantom|curl|wget|python|java\/|httpclient|facebookexternalhit/i', $ua );
	}

	/**
	 * Cloudflare's published edge ranges (https://www.cloudflare.com/ips/).
	 */
	const CLOUDFLARE = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
		'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	/**
	 * Visitor IP for the hash and the rate limit (never stored). The connection's own address
	 * (REMOTE_ADDR) is used unless the request really comes through Cloudflare or a proxy the
	 * site owner trusts: only then are CF-Connecting-IP / X-Real-IP / X-Forwarded-For read,
	 * because anyone can send those headers. Pure apart from the filter.
	 *
	 * @param array      $server  $_SERVER.
	 * @param array|null $trusted Trusted proxy IPs or CIDR ranges; null = the cookiesure_trusted_proxies filter.
	 * @return string
	 */
	public static function client_ip( $server, $trusted = null ) {
		$remote = isset( $server['REMOTE_ADDR'] ) && is_string( $server['REMOTE_ADDR'] ) ? trim( $server['REMOTE_ADDR'] ) : '';
		if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		// A header that holds exactly one address (set, not appended, by the proxy).
		$single = static function ( $key ) use ( $server ) {
			$ip = isset( $server[ $key ] ) && is_string( $server[ $key ] ) ? trim( $server[ $key ] ) : '';
			return '' !== $ip && false === strpos( $ip, ',' ) && filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
		};
		if ( self::ip_in_ranges( $remote, self::CLOUDFLARE ) && $single( 'HTTP_CF_CONNECTING_IP' ) ) {
			return $single( 'HTTP_CF_CONNECTING_IP' );
		}
		$trusted = null === $trusted ? (array) apply_filters( 'cookiesure_trusted_proxies', array() ) : (array) $trusted;
		if ( ! $trusted || ! self::ip_in_ranges( $remote, $trusted ) ) {
			return $remote;
		}
		// X-Forwarded-For: proxies append, so only the right end can be trusted. Walk from the right past our
		// own trusted proxies; the first address that is not one of them is the client. Anything to its left
		// was written by the client and is ignored.
		if ( ! empty( $server['HTTP_X_FORWARDED_FOR'] ) && is_string( $server['HTTP_X_FORWARDED_FOR'] ) ) {
			foreach ( array_reverse( array_map( 'trim', explode( ',', $server['HTTP_X_FORWARDED_FOR'] ) ) ) as $hop ) {
				if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) {
					break;
				}
				if ( ! self::ip_in_ranges( $hop, $trusted ) ) {
					return $hop;
				}
			}
		}
		if ( $single( 'HTTP_X_REAL_IP' ) ) {
			return $single( 'HTTP_X_REAL_IP' );
		}
		return $remote;
	}

	/**
	 * Whether an IP is in one of the given single IPs or CIDR ranges (IPv4 and IPv6). Pure.
	 *
	 * @param string   $ip     IP address.
	 * @param string[] $ranges IPs or CIDR ranges.
	 * @return bool
	 */
	public static function ip_in_ranges( $ip, $ranges ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		if ( false === $bin ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			$parts = explode( '/', (string) $range, 2 );
			$net   = @inet_pton( trim( $parts[0] ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
			if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
				continue;
			}
			$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $bin ) * 8;
			if ( $bits < 0 || $bits > strlen( $bin ) * 8 ) {
				continue;
			}
			$bytes = intdiv( $bits, 8 );
			$rest  = $bits % 8;
			if ( substr( $bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
			if ( ( $bin[ $bytes ] & $mask ) === ( $net[ $bytes ] & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Today's salt; a new random one replaces it when the day changes.
	 *
	 * @param string $day Y-m-d.
	 * @return string
	 */
	private static function salt( $day ) {
		$s = get_option( self::SALT );
		if ( ! is_array( $s ) || ! isset( $s['day'], $s['salt'] ) || $s['day'] !== $day ) {
			$s = array(
				'day'  => $day,
				'salt' => wp_generate_password( 64, true, true ),
			);
			update_option( self::SALT, $s, false );
		}
		return $s['salt'];
	}

	/**
	 * Visitor hash for a day.
	 *
	 * @param string $ip   IP address (used here only, never stored).
	 * @param string $ua   User agent.
	 * @param string $day  Y-m-d.
	 * @param string $salt Daily salt.
	 * @return string 16 hex chars.
	 */
	public static function visitor_hash( $ip, $ua, $day, $salt ) {
		return substr( hash_hmac( 'sha256', $ip . '|' . $ua . '|' . $day, $salt ), 0, 16 );
	}

	/**
	 * Counts one page view, or the seconds spent on a page ({p, e}).
	 *
	 * @param array  $input   {p: path, r: referrer, z: time zone} or {p: path, e: seconds}.
	 * @param string $ip      Visitor IP.
	 * @param string $ua      User agent.
	 * @param string $country Two-letter code from a request header, or ''.
	 * @return bool False when ignored.
	 */
	public static function hit( $input, $ip, $ua, $country = '' ) {
		global $wpdb;
		$path = self::clean_path( isset( $input['p'] ) ? $input['p'] : null );
		if ( null === $path || self::is_bot( $ua ) ) {
			return false;
		}
		$t   = Installer::tables();
		$day = wp_date( 'Y-m-d' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- counters in own tables; table names go in as %i identifiers.
		if ( isset( $input['e'] ) ) {
			$secs = (int) $input['e'];
			if ( $secs < 1 || $secs > 1800 ) {
				return false; // Background tabs left open for hours would only skew the average.
			}
			$dev = self::device( $ua );
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (day, page_path, referrer, device, k, time_sum, time_n) VALUES (%s, %s, '', %s, %s, %d, 1) ON DUPLICATE KEY UPDATE time_sum = time_sum + VALUES(time_sum), time_n = time_n + 1", $t['stats'], $day, $path, $dev, Installer::stats_key( $path, '', $dev ), $secs ) );
			return true;
		}

		$now  = time();
		$hash = self::visitor_hash( $ip, $ua, $day, self::salt( $day ) );
		// INSERT IGNORE is atomic: 1 row inserted = first page view of this visitor today.
		$new = (int) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (day, hash, n, last) VALUES (%s, %s, 1, %d)', $t['seen'], $day, $hash, $now ) );
		if ( $new ) {
			// First page of the visit: counts as a bounce until a second page view arrives.
			$ref = self::source_host( isset( $input['r'] ) ? $input['r'] : '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$dev = self::device( $ua );
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, page_path, referrer, device, k, views, visitors, bounces) VALUES (%s, %s, %s, %s, %s, 1, 1, 1) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), views = views + 1, visitors = visitors + 1, bounces = bounces + 1', $t['stats'], $day, $path, $ref, $dev, Installer::stats_key( $path, $ref, $dev ) ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET entry = %d WHERE day = %s AND hash = %s', $t['seen'], (int) $wpdb->insert_id, $day, $hash ) );
			$dims = array(
				'c' => self::country( $country, isset( $input['z'] ) ? $input['z'] : '' ),
				'b' => self::browser( $ua ),
				'o' => self::os( $ua ),
			);
			foreach ( $dims as $kind => $value ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, kind, value, visitors, views) VALUES (%s, %s, %s, 1, 1) ON DUPLICATE KEY UPDATE visitors = visitors + 1, views = views + 1', $t['dims'], $day, $kind, $value ) );
			}
		} else {
			// Second page view of this visitor today: the entry page no longer counts as a bounce.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i s INNER JOIN %i x ON s.id = x.entry SET s.bounces = s.bounces - 1 WHERE x.day = %s AND x.hash = %s AND x.n = 1 AND s.bounces > 0', $t['stats'], $t['seen'], $day, $hash ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET n = LEAST(n + 1, 65535), last = %d WHERE day = %s AND hash = %s', $t['seen'], $now, $day, $hash ) );
			$dev = self::device( $ua );
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i (day, page_path, referrer, device, k, views) VALUES (%s, %s, '', %s, %s, 1) ON DUPLICATE KEY UPDATE views = views + 1", $t['stats'], $day, $path, $dev, Installer::stats_key( $path, '', $dev ) ) );
		}
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (day, kind, value, visitors, views) VALUES (%s, 'h', %s, %d, 1) ON DUPLICATE KEY UPDATE visitors = visitors + VALUES(visitors), views = views + 1", $t['dims'], $day, wp_date( 'H', $now ), $new ? 1 : 0 ) );
		// phpcs:enable
		return true;
	}

	/**
	 * Daily: forget visitor hashes older than yesterday.
	 */
	public static function purge() {
		global $wpdb;
		$t = Installer::tables();
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $t['seen'], wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
	}
}
