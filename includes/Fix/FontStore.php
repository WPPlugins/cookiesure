<?php
/**
 * Downloads Google Fonts into uploads/cookiesure/fonts and remembers them.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Downloads run only from the admin (REST) or WP-Cron, never during a visitor's page view.
 */
final class FontStore {

	const OPTION     = 'cookiesure_fonts';
	const PENDING    = 'cookiesure_fonts_pending';
	const CRON       = 'cookiesure_fonts_download';
	const MAX_FILE   = 1572864; // 1.5 MB per font file.
	const MAX_FILES  = 120;     // Per stylesheet.
	const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

	/**
	 * Saved fonts: key => { source, families, files, bytes, time }.
	 *
	 * @return array
	 */
	public static function map() {
		$map = get_option( self::OPTION, array() );
		return is_array( $map ) ? $map : array();
	}

	/**
	 * Local folder path and URL.
	 *
	 * @return array{dir:string,url:string}|null
	 */
	public static function location() {
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) ) {
			return null;
		}
		return array(
			'dir' => trailingslashit( $up['basedir'] ) . 'cookiesure/fonts',
			'url' => set_url_scheme( trailingslashit( $up['baseurl'] ) . 'cookiesure/fonts' ),
		);
	}

	/**
	 * Local stylesheet URL for a Google Fonts URL, or null when not downloaded.
	 *
	 * @param string $source Google Fonts stylesheet URL.
	 * @return string|null
	 */
	public static function local_url( $source ) {
		$key = GoogleFonts::key( $source );
		$map = self::map();
		$loc = self::location();
		if ( ! isset( $map[ $key ] ) || ! $loc || ! file_exists( $loc['dir'] . '/' . $key . '.css' ) ) {
			return null;
		}
		return $loc['url'] . '/' . $key . '.css?ver=' . (int) $map[ $key ]['time'];
	}

	/**
	 * Remembers a font seen on a page so WP-Cron can download it.
	 *
	 * @param string $source Google Fonts stylesheet URL.
	 */
	public static function queue( $source ) {
		$source  = GoogleFonts::normalize( $source );
		$pending = get_option( self::PENDING, array() );
		$pending = is_array( $pending ) ? $pending : array();
		if ( in_array( $source, $pending, true ) || count( $pending ) >= 20 ) {
			return;
		}
		$pending[] = $source;
		update_option( self::PENDING, $pending, false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 10, self::CRON );
		}
	}

	/**
	 * WP-Cron: downloads every queued font.
	 */
	public static function process_queue() {
		$pending = get_option( self::PENDING, array() );
		delete_option( self::PENDING );
		$done = false;
		foreach ( is_array( $pending ) ? $pending : array() as $source ) {
			$done = ( true === self::download( $source ) ) || $done;
		}
		if ( $done ) {
			Cache::purge();
		}
	}

	/**
	 * Downloads one Google Fonts stylesheet and its font files, rewrites the CSS to the local files.
	 *
	 * @param string $source Google Fonts stylesheet URL.
	 * @return true|\WP_Error
	 */
	public static function download( $source ) {
		$source = GoogleFonts::normalize( $source );
		if ( ! GoogleFonts::is_css_url( $source ) ) {
			return new \WP_Error( 'cookiesure_font_url', 'Not a Google Fonts URL.' );
		}
		$loc = self::location();
		if ( ! $loc || ! wp_mkdir_p( $loc['dir'] ) ) {
			return new \WP_Error( 'cookiesure_font_dir', 'The uploads folder is not writable.' );
		}

		// A modern browser user agent makes Google answer with woff2 files split by unicode-range.
		$res = wp_remote_get( $source, array( 'timeout' => 15, 'user-agent' => self::USER_AGENT ) );
		$css = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) || false === stripos( $css, '@font-face' ) ) {
			return new \WP_Error( 'cookiesure_font_css', 'Google Fonts did not return a stylesheet.' );
		}

		$key   = GoogleFonts::key( $source );
		$files = array_slice( GoogleFonts::font_urls( $css ), 0, self::MAX_FILES );
		$map   = array();
		$bytes = 0;
		foreach ( $files as $file_url ) {
			$ext = strtolower( pathinfo( (string) wp_parse_url( $file_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'woff2', 'woff', 'ttf' ), true ) ) {
				continue;
			}
			$name = $key . '-' . substr( md5( $file_url ), 0, 12 ) . '.' . $ext;
			$path = $loc['dir'] . '/' . $name;
			if ( ! file_exists( $path ) ) {
				$font = wp_remote_get( $file_url, array( 'timeout' => 15, 'user-agent' => self::USER_AGENT ) );
				$body = is_wp_error( $font ) ? '' : (string) wp_remote_retrieve_body( $font );
				if ( '' === $body || strlen( $body ) > self::MAX_FILE || 200 !== (int) wp_remote_retrieve_response_code( $font ) || ! self::write( $path, $body ) ) {
					return new \WP_Error( 'cookiesure_font_file', 'A font file could not be saved.' );
				}
			}
			$bytes             += (int) filesize( $path );
			$map[ $file_url ] = $name; // Relative to the CSS file.
		}
		if ( ! $map ) {
			return new \WP_Error( 'cookiesure_font_none', 'The stylesheet had no font files.' );
		}

		$local_css = "/* Google Fonts served from this site by CookieSure. Source: {$source} */\n" . strtr( $css, $map );
		if ( ! self::write( $loc['dir'] . '/' . $key . '.css', $local_css ) ) {
			return new \WP_Error( 'cookiesure_font_write', 'The stylesheet could not be saved.' );
		}

		$all         = self::map();
		$all[ $key ] = array(
			'source'   => $source,
			'families' => GoogleFonts::families( $source ),
			'files'    => count( $map ),
			'bytes'    => $bytes,
			'time'     => time(),
		);
		update_option( self::OPTION, $all, false );
		return true;
	}

	/**
	 * Writes a file through the WordPress filesystem API.
	 *
	 * @param string $path    Absolute path.
	 * @param string $content Content.
	 * @return bool
	 */
	private static function write( $path, $content ) {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem && $wp_filesystem->put_contents( $path, $content, FS_CHMOD_FILE );
	}
}
