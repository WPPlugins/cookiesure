<?php
/**
 * Cookie declaration built from the last scan: [cookiesure_declaration] and the block.
 *
 * @package CookieSure
 */

namespace CookieSure;

use CookieSure\Scan\Library;
use CookieSure\Scan\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rendered on every request from the saved scan, so it updates itself after each scan.
 */
final class Declaration {

	const GROUPS = array( 'necessary', 'statistics', 'marketing', 'media', 'unknown' );

	/**
	 * Registers the shortcode and the block.
	 */
	public static function register() {
		add_shortcode( 'cookiesure_declaration', array( __CLASS__, 'render' ) );
		add_action( 'init', array( __CLASS__, 'block' ) );
	}

	/**
	 * Dynamic block; the editor shows the same server-rendered table.
	 */
	public static function block() {
		wp_register_script( 'cookiesure-declaration-block', COOKIESURE_URL . 'assets/block/declaration.js', array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n', 'wp-block-editor' ), COOKIESURE_VERSION, true );
		wp_set_script_translations( 'cookiesure-declaration-block', 'cookiesure' );
		register_block_type(
			COOKIESURE_DIR . 'assets/block',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Which group a library category belongs to. Null = not listed.
	 *
	 * @param string $category Library category.
	 * @param bool   $consent  Library "needs consent".
	 * @return string|null
	 */
	public static function group_of( $category, $consent ) {
		if ( in_array( $category, array( 'statistics', 'marketing' ), true ) ) {
			return $consent ? $category : null;
		}
		if ( in_array( $category, array( 'media', 'fonts', 'leftover' ), true ) ) {
			return $consent ? 'media' : null;
		}
		return 'necessary' === $category ? 'necessary' : null;
	}

	/**
	 * Rows per group, from a scan and the settings.
	 *
	 * @param array|null $scan     Saved scan.
	 * @param array      $settings Settings.
	 * @return array group => list of {name, company, cookies[], when}
	 */
	public static function build( $scan, $settings ) {
		$groups = array_fill_keys( self::GROUPS, array() );
		$rows   = array();
		$found  = array();
		foreach ( $scan ? $scan['cookies'] : array() as $c ) {
			$found[ $c['service'] ][] = $c['name'];
		}
		$add = static function ( $id, $when ) use ( &$rows, $found ) {
			$s = Library::get( $id );
			if ( ! $s || isset( $rows[ $id ] ) ) {
				return;
			}
			$group = self::group_of( $s['category'], ! empty( $s['consent'] ) );
			if ( ! $group || ( 'necessary' === $group && empty( $found[ $s['name'] ] ) ) ) {
				return;
			}
			$cookies     = array_values( array_unique( array_merge( (array) $s['cookies'], isset( $found[ $s['name'] ] ) ? $found[ $s['name'] ] : array() ) ) );
			$rows[ $id ] = array(
				'group'   => $group,
				'name'    => $s['name'],
				'company' => $s['company'],
				'cookies' => $cookies,
				'when'    => $when,
			);
		};

		$banner = ! empty( $settings['banner_on'] );
		foreach ( $scan ? $scan['services'] : array() as $s ) {
			$add( $s['id'], $banner && 'needs-consent' === $s['status'] ? 'consent' : 'always' );
		}
		// Click-to-load embeds are not in the scan any more, but still load after a click.
		$embeds = isset( $settings['embeds'] ) ? (array) $settings['embeds'] : array();
		foreach ( Health::EMBED_MAP as $id => $provider ) {
			if ( in_array( $provider, $embeds, true ) ) {
				$add( $id, 'click' );
			}
		}

		if ( $banner ) {
			$groups['necessary'][] = array(
				'name'    => Plugin::brand()['name'],
				'company' => (string) get_bloginfo( 'name' ),
				'cookies' => array( 'cookiesure_consent' ),
				'when'    => 'own',
			);
		}
		foreach ( $rows as $r ) {
			$groups[ $r['group'] ][] = array_diff_key( $r, array( 'group' => 1 ) );
		}
		$unknown = array();
		$own     = array();
		foreach ( $scan ? $scan['cookies'] : array() as $c ) {
			if ( ! empty( $c['browser_only'] ) ) {
				continue; // Only seen in the admin's browser, not set by this site.
			}
			$marked = isset( $c['marked'] ) ? $c['marked'] : '';
			if ( 'necessary' === $marked ) {
				$own[] = $c['name'];
			} elseif ( 'unknown' === $c['category'] && 'ignore' !== $marked ) {
				$unknown[] = $c['name'];
			}
		}
		if ( $own ) {
			$groups['necessary'][] = array(
				'name'    => __( 'This website', 'cookiesure' ),
				'company' => (string) get_bloginfo( 'name' ),
				'cookies' => $own,
				'when'    => 'always',
			);
		}
		if ( $unknown ) {
			$groups['unknown'][] = array(
				'name'    => __( 'Not identified yet', 'cookiesure' ),
				'company' => '',
				'cookies' => $unknown,
				'when'    => 'always',
			);
		}
		return array_filter( $groups );
	}

	/**
	 * Shortcode / block output.
	 *
	 * @return string
	 */
	public static function render() {
		$scan   = Store::get();
		$groups = self::build( $scan, Settings::all() );
		$t      = Banner\Front::texts();
		$names  = array(
			'necessary'  => $t['cats']['necessary'],
			'statistics' => $t['cats']['statistics'],
			'marketing'  => $t['cats']['marketing'],
			'media'      => $t['cats']['media'],
			'unknown'    => array( __( 'Other', 'cookiesure' ), __( 'Found on this site but not in our library yet.', 'cookiesure' ) ),
		);
		$when   = array(
			'own'     => __( 'Stores your choice for 12 months.', 'cookiesure' ),
			'consent' => __( 'Only after you agree.', 'cookiesure' ),
			'click'   => __( 'Only after you click to load it.', 'cookiesure' ),
			'always'  => '',
		);

		wp_enqueue_style( 'cookiesure-declaration', COOKIESURE_URL . 'assets/front/declaration.css', array(), Plugin::ver( 'assets/front/declaration.css' ) );
		ob_start();
		echo '<div class="cookiesure-declaration">';
		if ( ! $groups ) {
			echo '<p>' . esc_html__( 'This site uses no cookies that need your consent.', 'cookiesure' ) . '</p>';
		}
		foreach ( $groups as $group => $rows ) {
			echo '<h3>' . esc_html( $names[ $group ][0] ) . '</h3><p>' . esc_html( $names[ $group ][1] ) . '</p>';
			echo '<table><thead><tr><th scope="col">' . esc_html__( 'Service', 'cookiesure' ) . '</th><th scope="col">' . esc_html__( 'Provider', 'cookiesure' ) . '</th><th scope="col">' . esc_html__( 'Cookies', 'cookiesure' ) . '</th><th scope="col">' . esc_html__( 'When', 'cookiesure' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $r ) {
				echo '<tr><td data-label="' . esc_attr__( 'Service', 'cookiesure' ) . '">' . esc_html( $r['name'] ) . '</td><td data-label="' . esc_attr__( 'Provider', 'cookiesure' ) . '">' . esc_html( $r['company'] ) . '</td><td data-label="' . esc_attr__( 'Cookies', 'cookiesure' ) . '">' . ( $r['cookies'] ? '<code>' . implode( '</code>, <code>', array_map( 'esc_html', $r['cookies'] ) ) . '</code>' : '–' ) . '</td><td data-label="' . esc_attr__( 'When', 'cookiesure' ) . '">' . esc_html( $when[ $r['when'] ] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $scan ) {
			/* translators: %s: date of the last scan. */
			echo '<p class="cookiesure-declaration-date">' . esc_html( sprintf( __( 'Last checked: %s', 'cookiesure' ), wp_date( get_option( 'date_format' ), (int) $scan['time'] ) ) ) . '</p>';
		}
		if ( Settings::get( 'banner_on' ) ) {
			echo '<p><button type="button" class="cookiesure-open">' . esc_html( $t['prefs'] ) . '</button></p>';
		}
		echo '</div>';
		return (string) ob_get_clean();
	}
}
