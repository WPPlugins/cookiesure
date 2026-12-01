<?php
/**
 * Which pages a scan visits.
 *
 * @package CookieSure
 */

namespace CookieSure\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Home, every menu link on this site, published pages and the latest posts, up to 50.
 */
final class Pages {

	const MAX = 50;

	/**
	 * Page URLs to scan.
	 *
	 * @return string[]
	 */
	public static function urls() {
		$urls = array( home_url( '/' ) );

		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				if ( ! empty( $item->url ) ) {
					$urls[] = $item->url;
				}
			}
		}

		$ids = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 30,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'has_password'   => false,
			)
		);
		$ids = array_merge(
			$ids,
			get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 10,
					'fields'         => 'ids',
					'has_password'   => false,
				)
			)
		);
		foreach ( $ids as $id ) {
			$urls[] = get_permalink( $id );
		}

		$seen = array();
		$out  = array();
		foreach ( $urls as $url ) {
			$url = strtok( (string) $url, '#' );
			if ( ! $url || ! Fetcher::is_own( $url ) ) {
				continue;
			}
			$key = untrailingslashit( preg_replace( '~^https?://(www\.)?~i', '', $url ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $url;
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}
}
