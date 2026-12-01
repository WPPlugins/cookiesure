<?php
/**
 * Local thumbnails for click-to-load videos, so the placeholder loads nothing from YouTube or Vimeo.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thumbnails are fetched by WP-Cron after a page first shows a video; until then the placeholder has no picture.
 */
final class Thumbs {

	const PENDING  = 'cookiesure_thumbs_pending';
	const CRON     = 'cookiesure_thumbs_download';
	const MAX_SIZE = 1048576; // 1 MB.

	/**
	 * Folder path and URL.
	 *
	 * @return array{dir:string,url:string}|null
	 */
	private static function location() {
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) ) {
			return null;
		}
		return array(
			'dir' => trailingslashit( $up['basedir'] ) . 'cookiesure/thumbs',
			'url' => set_url_scheme( trailingslashit( $up['baseurl'] ) . 'cookiesure/thumbs' ),
		);
	}

	/**
	 * Local thumbnail URL, queueing a download when it is missing.
	 *
	 * @param string $provider youtube | vimeo.
	 * @param string $url      Embed URL.
	 * @return string|null
	 */
	public static function url_for( $provider, $url ) {
		$id  = EmbedHtml::video_id( $provider, $url );
		$loc = self::location();
		if ( ! $id || ! $loc ) {
			return null;
		}
		$file = $provider . '-' . $id . '.jpg';
		if ( file_exists( $loc['dir'] . '/' . $file ) ) {
			return $loc['url'] . '/' . $file;
		}
		self::queue( $provider . ':' . $id );
		return null;
	}

	/**
	 * Adds "provider:id" to the download queue.
	 *
	 * @param string $item Queue item.
	 */
	private static function queue( $item ) {
		$pending = get_option( self::PENDING, array() );
		$pending = is_array( $pending ) ? $pending : array();
		if ( in_array( $item, $pending, true ) || count( $pending ) >= 50 ) {
			return;
		}
		$pending[] = $item;
		update_option( self::PENDING, $pending, false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 10, self::CRON );
		}
	}

	/**
	 * WP-Cron: downloads queued thumbnails, then clears page caches so pages show them.
	 */
	public static function process_queue() {
		$pending = get_option( self::PENDING, array() );
		delete_option( self::PENDING );
		$loc = self::location();
		if ( ! $loc || ! wp_mkdir_p( $loc['dir'] ) ) {
			return;
		}
		$saved = false;
		foreach ( is_array( $pending ) ? $pending : array() as $item ) {
			list( $provider, $id ) = array_pad( explode( ':', (string) $item, 2 ), 2, '' );
			$source                = self::source( $provider, $id );
			if ( $source && self::save( $source, $loc['dir'] . '/' . $provider . '-' . $id . '.jpg' ) ) {
				$saved = true;
			}
		}
		if ( $saved ) {
			Cache::purge();
		}
	}

	/**
	 * Remote thumbnail URL for a video.
	 *
	 * @param string $provider youtube | vimeo.
	 * @param string $id       Video id.
	 * @return string|null
	 */
	private static function source( $provider, $id ) {
		if ( 'youtube' === $provider && preg_match( '/^[A-Za-z0-9_-]{11}$/', $id ) ) {
			return 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
		}
		if ( 'vimeo' === $provider && ctype_digit( $id ) ) {
			$res  = wp_remote_get( 'https://vimeo.com/api/oembed.json?url=' . rawurlencode( 'https://vimeo.com/' . $id ), array( 'timeout' => 10 ) );
			$data = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$url  = is_array( $data ) && ! empty( $data['thumbnail_url'] ) ? (string) $data['thumbnail_url'] : '';
			return preg_match( '~^https://i\.vimeocdn\.com/~', $url ) ? $url : null;
		}
		return null;
	}

	/**
	 * Downloads an image (images only, size-capped) and writes it.
	 *
	 * @param string $source Remote image URL.
	 * @param string $path   Local path.
	 * @return bool
	 */
	private static function save( $source, $path ) {
		$res  = wp_remote_get( $source, array( 'timeout' => 10 ) );
		$type = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_header( $res, 'content-type' );
		$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
		if ( '' === $body || strlen( $body ) > self::MAX_SIZE || 0 !== strpos( $type, 'image/' ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem && $wp_filesystem->put_contents( $path, $body, FS_CHMOD_FILE );
	}
}
