<?php
/**
 * Banner look: presets, sanitizing, contrast, and "Match my site".
 *
 * @package CookieSure
 */

namespace CookieSure\Banner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * No free-text CSS anywhere: every value is a hex colour, a number in range or an allow-listed word.
 */
final class Design {

	const COLORS = array( 'bg', 'text', 'btn', 'btn_text' );
	const TEXTS  = array( 'title', 'message', 'reject', 'choose', 'accept' );

	/**
	 * Ready-made colour sets.
	 *
	 * @return array
	 */
	public static function presets() {
		return array(
			'clean' => array( 'bg' => '#ffffff', 'text' => '#0e1b3d', 'btn' => '#0e1b3d', 'btn_text' => '#ffffff' ),
			'night' => array( 'bg' => '#121d40', 'text' => '#f2f4fa', 'btn' => '#8fa6ff', 'btn_text' => '#0b1430' ),
			'soft'  => array( 'bg' => '#f7f4ee', 'text' => '#0e1b3d', 'btn' => '#3557e8', 'btn_text' => '#ffffff' ),
			'mono'  => array( 'bg' => '#ffffff', 'text' => '#111111', 'btn' => '#111111', 'btn_text' => '#ffffff' ),
			'sky'   => array( 'bg' => '#eef1ff', 'text' => '#0e1b3d', 'btn' => '#3557e8', 'btn_text' => '#ffffff' ),
		);
	}

	/**
	 * Default look.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array_merge(
			array( 'preset' => 'clean' ),
			self::presets()['clean'],
			array(
				'font'      => 'site',
				'radius'    => 16,
				'size'      => 'regular',
				'btn_style' => 'filled',
				'box_pos'   => 'left',
				'bar_pos'   => 'bottom',
				'icon'        => true,
				'auto_dark'   => false,
				// Floating privacy button (shown after a choice so visitors can change their mind).
				'float_pos'   => 'left',
				'float_label' => false,
			)
		);
	}

	/**
	 * Allow-lists for the word values.
	 *
	 * @return array
	 */
	public static function choices() {
		return array(
			'preset'    => array_merge( array_keys( self::presets() ), array( '' ) ),
			'font'      => array( 'site', 'manrope', 'system' ),
			'size'      => array( 'regular', 'compact' ),
			'btn_style' => array( 'filled', 'outline' ),
			'box_pos'   => array( 'left', 'right' ),
			'bar_pos'    => array( 'bottom', 'top' ),
			'float_pos'  => array( 'left', 'right' ),
		);
	}

	/**
	 * Normalises #rgb / #rrggbb to lower-case #rrggbb, anything else to null.
	 *
	 * @param mixed $value Raw colour.
	 * @return string|null
	 */
	public static function hex( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim( $value ), $m ) ) {
			return null;
		}
		$h = strtolower( $m[1] );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		return '#' . $h;
	}

	/**
	 * Sanitizes a (partial) design over the current one.
	 *
	 * @param mixed $value   Raw input.
	 * @param array $current Current design.
	 * @return array
	 */
	public static function sanitize( $value, $current ) {
		$out   = array_merge( self::defaults(), is_array( $current ) ? $current : array() );
		$value = is_array( $value ) ? $value : array();
		foreach ( self::COLORS as $k ) {
			if ( isset( $value[ $k ] ) ) {
				$hex       = self::hex( $value[ $k ] );
				$out[ $k ] = $hex ? $hex : $out[ $k ];
			}
		}
		foreach ( self::choices() as $k => $allowed ) {
			if ( isset( $value[ $k ] ) ) {
				$out[ $k ] = in_array( $value[ $k ], $allowed, true ) ? $value[ $k ] : self::defaults()[ $k ];
			}
		}
		if ( isset( $value['radius'] ) && is_numeric( $value['radius'] ) ) {
			$out['radius'] = max( 0, min( 24, (int) $value['radius'] ) );
		}
		foreach ( array( 'icon', 'auto_dark', 'float_label' ) as $k ) {
			if ( isset( $value[ $k ] ) ) {
				$out[ $k ] = (bool) rest_sanitize_boolean( $value[ $k ] );
			}
		}
		return array_intersect_key( $out, self::defaults() );
	}

	/**
	 * Sanitizes banner texts. Empty means "use the translated default".
	 *
	 * @param mixed $value   Raw input.
	 * @param array $current Current texts.
	 * @return array
	 */
	public static function sanitize_texts( $value, $current ) {
		$out   = array();
		$value = is_array( $value ) ? $value : array();
		foreach ( self::TEXTS as $k ) {
			$given     = array_key_exists( $k, $value ) ? $value[ $k ] : ( isset( $current[ $k ] ) ? $current[ $k ] : '' );
			$clean     = 'message' === $k ? sanitize_textarea_field( (string) $given ) : sanitize_text_field( (string) $given );
			$out[ $k ] = mb_substr( $clean, 0, 'message' === $k ? 400 : ( 'title' === $k ? 80 : 30 ) );
		}
		return $out;
	}

	/**
	 * WCAG contrast ratio of two #rrggbb colours.
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @return float
	 */
	public static function ratio( $a, $b ) {
		$lum = static function ( $hex ) {
			$c = array();
			foreach ( array( 1, 3, 5 ) as $i ) {
				$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
				$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			}
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		};
		$x = $lum( $a );
		$y = $lum( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/**
	 * Resolves a theme.json value ("var:preset|color|base", "var(--wp--preset--color--base)" or a hex) to hex.
	 *
	 * @param mixed $value   Theme value.
	 * @param array $palette slug => colour.
	 * @return string|null
	 */
	public static function resolve( $value, $palette ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		if ( preg_match( '/^var:preset\|color\|([a-z0-9_-]+)$/i', $value, $m ) || preg_match( '/^var\(--wp--preset--color--([a-z0-9_-]+)\)$/i', $value, $m ) ) {
			$value = isset( $palette[ $m[1] ] ) ? $palette[ $m[1] ] : '';
		}
		return self::hex( $value );
	}

	/**
	 * Builds colours from what the theme gives. Missing pieces fall back sensibly.
	 *
	 * @param array $found bg, text, btn, btn_text (any may be null), font name.
	 * @return array design patch + 'font_name'
	 */
	public static function from_found( $found ) {
		$bg   = ! empty( $found['bg'] ) ? $found['bg'] : '#ffffff';
		$dark = self::ratio( $bg, '#000000' ) < self::ratio( $bg, '#ffffff' );
		$text = ! empty( $found['text'] ) && self::ratio( $found['text'], $bg ) >= 4.5 ? $found['text'] : ( $dark ? '#f2f4fa' : '#0e1b3d' );
		$btn  = ! empty( $found['btn'] ) && self::ratio( $found['btn'], $bg ) >= 3 ? $found['btn'] : $text;
		$bt   = ! empty( $found['btn_text'] ) && self::ratio( $found['btn_text'], $btn ) >= 4.5 ? $found['btn_text'] : ( self::ratio( $btn, '#ffffff' ) >= self::ratio( $btn, '#000000' ) ? '#ffffff' : '#000000' );
		return array(
			'design'    => array(
				'preset'   => '',
				'bg'       => $bg,
				'text'     => $text,
				'btn'      => $btn,
				'btn_text' => $bt,
				'font'     => 'site',
			),
			'font_name' => isset( $found['font'] ) ? (string) $found['font'] : '',
		);
	}

	/**
	 * Colours and font from the home page as the admin's browser sees it, then theme.json and the Elementor kit on top.
	 *
	 * @param array $page bg, text, btn, btn_text, font read from the live home page (any may be missing).
	 * @return array from_found() result plus 'source'.
	 */
	public static function match_site( $page = array() ) {
		$found  = array();
		$source = array();
		foreach ( self::COLORS as $k ) {
			$found[ $k ] = isset( $page[ $k ] ) ? self::hex( $page[ $k ] ) : null;
		}
		$font = isset( $page['font'] ) ? trim( sanitize_text_field( (string) $page['font'] ), " \"'" ) : '';
		if ( '' !== $font && preg_match( '/^[\p{L}0-9 _-]{1,60}$/u', $font ) ) {
			$found['font'] = $font;
		}
		if ( array_filter( $found ) ) {
			$source[] = __( 'your home page', 'cookiesure' );
		}
		// Classic themes have no theme.json: global styles then only hold WordPress defaults (#32373c buttons), so skip them.
		if ( function_exists( 'wp_theme_has_theme_json' ) && wp_theme_has_theme_json() ) {
			$palette = array();
			$sets    = wp_get_global_settings( array( 'color', 'palette' ) );
			foreach ( array( 'theme', 'custom', 'default' ) as $origin ) {
				foreach ( isset( $sets[ $origin ] ) && is_array( $sets[ $origin ] ) ? $sets[ $origin ] : array() as $p ) {
					if ( isset( $p['slug'], $p['color'] ) && ! isset( $palette[ $p['slug'] ] ) ) {
						$palette[ $p['slug'] ] = $p['color'];
					}
				}
			}
			$styles = wp_get_global_styles();
			$theme  = array(
				'bg'       => self::resolve( isset( $styles['color']['background'] ) ? $styles['color']['background'] : null, $palette ),
				'text'     => self::resolve( isset( $styles['color']['text'] ) ? $styles['color']['text'] : null, $palette ),
				'btn'      => self::resolve( isset( $styles['elements']['button']['color']['background'] ) ? $styles['elements']['button']['color']['background'] : null, $palette ),
				'btn_text' => self::resolve( isset( $styles['elements']['button']['color']['text'] ) ? $styles['elements']['button']['color']['text'] : null, $palette ),
			);
			$found  = array_merge( $found, array_filter( $theme ) );
			if ( ! empty( $styles['typography']['fontFamily'] ) && preg_match( '/font-family(?:--|\|)([a-z0-9_-]+)/i', $styles['typography']['fontFamily'], $m ) ) {
				$found['font'] = ucwords( str_replace( array( '-', '_' ), ' ', $m[1] ) );
			}
			if ( array_filter( $theme ) ) {
				$source[] = wp_get_theme()->get( 'Name' );
			}
		}
		if ( empty( $found['bg'] ) && get_theme_support( 'custom-background' ) ) {
			$found['bg'] = self::hex( '#' . ltrim( (string) get_background_color(), '#' ) );
		}
		$kit = (int) get_option( 'elementor_active_kit' );
		if ( $kit ) {
			$ks     = get_post_meta( $kit, '_elementor_page_settings', true );
			$colors = array();
			foreach ( isset( $ks['system_colors'] ) && is_array( $ks['system_colors'] ) ? $ks['system_colors'] : array() as $c ) {
				if ( isset( $c['_id'], $c['color'] ) ) {
					$colors[ $c['_id'] ] = self::hex( $c['color'] );
				}
			}
			if ( ! empty( $colors['primary'] ) || ! empty( $colors['accent'] ) ) {
				$found['btn'] = ! empty( $colors['accent'] ) ? $colors['accent'] : $colors['primary'];
				if ( ! empty( $colors['text'] ) ) {
					$found['text'] = $colors['text'];
				}
				$source[] = 'Elementor';
			}
			if ( ! empty( $ks['body_background_color'] ) && self::hex( $ks['body_background_color'] ) ) {
				$found['bg'] = self::hex( $ks['body_background_color'] );
			}
			foreach ( isset( $ks['system_typography'] ) && is_array( $ks['system_typography'] ) ? $ks['system_typography'] : array() as $ty ) {
				if ( isset( $ty['_id'], $ty['typography_font_family'] ) && 'text' === $ty['_id'] ) {
					$found['font'] = $ty['typography_font_family'];
				}
			}
		}
		$out           = self::from_found( $found );
		$out['source'] = implode( ' + ', array_unique( array_filter( $source ) ) );
		return $out;
	}
}
