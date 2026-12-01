<?php
/**
 * Privacy health: what is still wrong and what is already fine, from the last scan plus the current fixes.
 *
 * @package CookieSure
 */

namespace CookieSure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure logic (no WordPress state besides translation functions), covered by the self-checks.
 * Fixes switched on after the scan count straight away, so the list never waits for a new scan.
 */
final class Health {

	/**
	 * Scan service id => embed fix id.
	 */
	const EMBED_MAP = array(
		'youtube'       => 'youtube',
		'vimeo'         => 'vimeo',
		'google-maps'   => 'maps',
		'spotify'       => 'spotify',
		'soundcloud'    => 'soundcloud',
		'x-embeds'      => 'x',
		'instagram'     => 'instagram',
		'tiktok-embeds' => 'tiktok',
	);

	/**
	 * Builds the health report.
	 *
	 * @param array|null $scan     Last scan result.
	 * @param array      $settings Current settings.
	 * @param string[]   $held     Embed providers the buffer has held back on real pages.
	 * @return array{scanned:bool,todo:array,fine:array,trackers:string[],fixable:int}
	 */
	public static function report( $scan, $settings, $held ) {
		$todo     = array();
		$fine     = array();
		$trackers = array();
		if ( ! $scan ) {
			return array( 'scanned' => false, 'todo' => array(), 'fine' => array(), 'trackers' => array(), 'fixable' => 0 );
		}
		$found = array();
		foreach ( $scan['services'] as $s ) {
			$found[ $s['id'] ] = $s;
		}
		$embeds = (array) $settings['embeds'];

		// Google Fonts.
		$fonts_mode = $settings['fonts_mode'];
		if ( 'host' === $fonts_mode ) {
			$fine[] = self::fine( 'fonts', __( 'Google Fonts are served from your site', 'cookiesure' ) );
		} elseif ( 'remove' === $fonts_mode ) {
			$fine[] = self::fine( 'fonts', __( 'Google Fonts are removed', 'cookiesure' ) );
		} elseif ( isset( $found['google-fonts'] ) ) {
			$todo[] = self::item(
				'fonts',
				__( 'Google Fonts load from Google', 'cookiesure' ),
				self::pages_text( $found['google-fonts'] ) . ' · ' . __( 'visitors connect to Google before any choice', 'cookiesure' ),
				'risk',
				__( 'Host locally', 'cookiesure' ),
				'fix',
				array( 'fonts_mode' => 'host' )
			);
		}

		// Embeds.
		foreach ( self::EMBED_MAP as $service_id => $fix_id ) {
			$on = in_array( $fix_id, $embeds, true );
			if ( $on && ( isset( $found[ $service_id ] ) || in_array( $fix_id, $held, true ) ) ) {
				/* translators: %s: service name, e.g. YouTube. */
				$fine[] = self::fine( 'embed-' . $fix_id, sprintf( __( '%s: loads only after a click', 'cookiesure' ), self::embed_name( $fix_id, $found, $service_id ) ) );
			} elseif ( ! $on && isset( $found[ $service_id ] ) ) {
				$todo[] = self::item(
					'embed-' . $fix_id,
					/* translators: %s: service name, e.g. YouTube. */
					sprintf( __( '%s: loads before any click and can set cookies', 'cookiesure' ), $found[ $service_id ]['name'] ),
					self::pages_text( $found[ $service_id ] ),
					'check',
					__( 'Click-to-load', 'cookiesure' ),
					'fix',
					array( 'embeds' => array( $fix_id ) )
				);
			}
		}

		// Gravatar.
		if ( ! empty( $settings['gravatar_off'] ) ) {
			$fine[] = self::fine( 'gravatar', __( 'Avatars are local, no requests to Gravatar', 'cookiesure' ) );
		} elseif ( isset( $found['gravatar'] ) ) {
			$todo[] = self::item( 'gravatar', __( 'Comment avatars load from Gravatar', 'cookiesure' ), self::pages_text( $found['gravatar'] ), 'check', __( 'Use local avatars', 'cookiesure' ), 'fix', array( 'gravatar_off' => true ) );
		}

		// WordPress emoji and the s.w.org prefetch.
		if ( ! empty( $settings['emoji_off'] ) && ! empty( $settings['prefetch_off'] ) ) {
			$fine[] = self::fine( 'emoji', __( 'No calls to WordPress.org servers', 'cookiesure' ) );
		} elseif ( isset( $found['wp-emoji'] ) ) {
			$todo[] = self::item( 'emoji', __( 'WordPress contacts s.w.org on every page', 'cookiesure' ), __( 'Emoji script and DNS prefetch', 'cookiesure' ), 'check', __( 'Remove', 'cookiesure' ), 'fix', array( 'emoji_off' => true, 'prefetch_off' => true ) ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- text about removing the s.w.org emoji calls, nothing is loaded from it.
		}

		// Trackers only a banner can hold back.
		foreach ( $scan['services'] as $s ) {
			if ( 'needs-consent' !== $s['status'] ) {
				continue;
			}
			$trackers[] = $s['name'];
			if ( ! empty( $settings['banner_on'] ) ) {
				/* translators: %s: service name, e.g. Google Analytics. */
				$fine[] = self::fine( 'tracker-' . $s['id'], sprintf( __( '%s: waits for a yes from visitors', 'cookiesure' ), $s['name'] ) );
				continue;
			}
			$todo[] = self::item(
				'tracker-' . $s['id'],
				/* translators: %s: service name, e.g. Google Analytics. */
				sprintf( __( '%s runs before consent', 'cookiesure' ), $s['name'] ),
				self::pages_text( $s ) . ' · ' . __( 'only a banner can hold it until visitors say yes', 'cookiesure' ),
				'risk',
				__( 'Set up banner', 'cookiesure' ),
				'banner',
				null
			);
		}

		// Services we do not know (and the admin has not marked yet).
		$unknown = count(
			array_filter(
				$scan['unknown'],
				static function ( $u ) {
					return empty( $u['marked'] );
				}
			)
		);
		if ( $unknown ) {
			$todo[] = self::item(
				'unknown',
				/* translators: %d: number of outside services. */
				sprintf( _n( '%d outside service is not in our library', '%d outside services are not in our library', $unknown, 'cookiesure' ), $unknown ),
				__( 'Check what they are; some may need consent', 'cookiesure' ),
				'check',
				__( 'Review', 'cookiesure' ),
				'scan',
				null
			);
		}

		// Fix actions first among equals: risk, then check.
		usort(
			$todo,
			static function ( $a, $b ) {
				$order = array( 'risk' => 0, 'check' => 1 );
				return $order[ $a['tone'] ] - $order[ $b['tone'] ];
			}
		);

		$fixable = 0;
		foreach ( $todo as $t ) {
			if ( 'fix' === $t['action'] ) {
				++$fixable;
			}
		}
		return array(
			'scanned'  => true,
			'todo'     => $todo,
			'fine'     => $fine,
			'trackers' => $trackers,
			'fixable'  => $fixable,
		);
	}

	/**
	 * Settings change that applies every "fix" action of a report at once.
	 *
	 * @param array $report Report.
	 * @param array $current Current settings.
	 * @return array Partial settings.
	 */
	public static function fix_all_patch( $report, $current ) {
		$patch  = array();
		$embeds = (array) $current['embeds'];
		foreach ( $report['todo'] as $t ) {
			if ( 'fix' !== $t['action'] ) {
				continue;
			}
			foreach ( $t['patch'] as $key => $value ) {
				if ( 'embeds' === $key ) {
					$embeds = array_values( array_unique( array_merge( $embeds, $value ) ) );
					$patch['embeds'] = $embeds;
				} else {
					$patch[ $key ] = $value;
				}
			}
		}
		return $patch;
	}

	/**
	 * A to-do item.
	 *
	 * @param string     $id     Id.
	 * @param string     $title  Title.
	 * @param string     $detail Detail.
	 * @param string     $tone   risk | check.
	 * @param string     $label  Button label.
	 * @param string     $action fix | banner | scan.
	 * @param array|null $patch  Settings patch for "fix".
	 * @return array
	 */
	private static function item( $id, $title, $detail, $tone, $label, $action, $patch ) {
		return compact( 'id', 'title', 'detail', 'tone', 'label', 'action', 'patch' );
	}

	/**
	 * An "already fine" line.
	 *
	 * @param string $id    Id.
	 * @param string $title Text.
	 * @return array
	 */
	private static function fine( $id, $title ) {
		return array( 'id' => $id, 'title' => $title );
	}

	/**
	 * "On 3 pages" / "On /contact/".
	 *
	 * @param array $service Scan service row.
	 * @return string
	 */
	private static function pages_text( $service ) {
		$n = count( $service['pages'] );
		if ( 1 === $n ) {
			/* translators: %s: page path. */
			return sprintf( __( 'On %s', 'cookiesure' ), $service['pages'][0] );
		}
		/* translators: %d: number of pages. */
		return sprintf( _n( 'On %d page', 'On %d pages', $n, 'cookiesure' ), $n );
	}

	/**
	 * Display name for an embed fix id.
	 *
	 * @param string $fix_id     Fix id.
	 * @param array  $found      Scan services by id.
	 * @param string $service_id Scan service id.
	 * @return string
	 */
	private static function embed_name( $fix_id, $found, $service_id ) {
		if ( isset( $found[ $service_id ] ) ) {
			return $found[ $service_id ]['name'];
		}
		$names = array( 'youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'maps' => 'Google Maps', 'spotify' => 'Spotify', 'soundcloud' => 'SoundCloud', 'x' => 'X', 'instagram' => 'Instagram', 'tiktok' => 'TikTok' );
		return $names[ $fix_id ];
	}
}
