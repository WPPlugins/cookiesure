<?php
/**
 * Turns embeds in HTML into click-to-load placeholders.
 *
 * @package CookieSure
 */

namespace CookieSure\Fix;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure string logic, covered by the self-checks.
 * Iframes: the original tag moves into a <template> (browsers never load template content) and a
 * placeholder takes its place. Script embeds (X, Instagram, TikTok): the script gets type="text/plain"
 * and a placeholder appears before each post; the post text itself stays readable.
 */
final class EmbedHtml {

	/**
	 * Provider definitions. iframes / scripts: lower-case host+path prefixes ("www." ignored).
	 *
	 * @return array
	 */
	public static function providers() {
		/**
		 * Filters the click-to-load providers. Add-ons (CookieSure Pro) add own rules here.
		 * An own provider may carry 'text' (placeholder text) and uses kind 'custom'.
		 *
		 * @param array $providers Provider id => definition.
		 */
		return apply_filters( 'cookiesure_embed_providers', self::builtin() );
	}

	/**
	 * Built-in providers.
	 *
	 * @return array
	 */
	private static function builtin() {
		return array(
			'youtube'    => array( 'name' => 'YouTube', 'company' => 'Google', 'kind' => 'video', 'iframes' => array( 'youtube.com/embed/', 'youtube-nocookie.com/embed/' ), 'scripts' => array(), 'quote' => '' ),
			'vimeo'      => array( 'name' => 'Vimeo', 'company' => 'Vimeo', 'kind' => 'video', 'iframes' => array( 'player.vimeo.com/video/' ), 'scripts' => array(), 'quote' => '' ),
			'maps'       => array( 'name' => 'Google Maps', 'company' => 'Google', 'kind' => 'map', 'iframes' => array( 'google.com/maps/embed', 'maps.google.com/maps' ), 'scripts' => array(), 'quote' => '' ),
			'spotify'    => array( 'name' => 'Spotify', 'company' => 'Spotify', 'kind' => 'audio', 'iframes' => array( 'open.spotify.com/embed' ), 'scripts' => array(), 'quote' => '' ),
			'soundcloud' => array( 'name' => 'SoundCloud', 'company' => 'SoundCloud', 'kind' => 'audio', 'iframes' => array( 'w.soundcloud.com/player' ), 'scripts' => array(), 'quote' => '' ),
			'tiktok'     => array( 'name' => 'TikTok', 'company' => 'TikTok', 'kind' => 'video', 'iframes' => array( 'tiktok.com/embed' ), 'scripts' => array( 'tiktok.com/embed.js' ), 'quote' => 'tiktok-embed' ),
			'x'          => array( 'name' => 'X', 'company' => 'X', 'kind' => 'post', 'iframes' => array( 'platform.twitter.com/embed' ), 'scripts' => array( 'platform.twitter.com/widgets.js' ), 'quote' => 'twitter-tweet|twitter-timeline|twitter-video' ),
			'instagram'  => array( 'name' => 'Instagram', 'company' => 'Meta', 'kind' => 'post', 'iframes' => array( 'instagram.com/p/', 'instagram.com/reel/' ), 'scripts' => array( 'instagram.com/embed.js' ), 'quote' => 'instagram-media' ),
		);
	}

	/**
	 * Provider id for a URL, or null.
	 *
	 * @param string $url   URL (may be protocol-relative or HTML-escaped).
	 * @param string $field iframes | scripts.
	 * @return string|null
	 */
	public static function provider_for( $url, $field = 'iframes' ) {
		$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return null;
		}
		$host = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		$full = $host . strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		foreach ( self::providers() as $id => $p ) {
			foreach ( $p[ $field ] as $prefix ) {
				if ( 0 === strpos( $full, $prefix ) || false !== strpos( $full, '.' . $prefix ) ) {
					return $id;
				}
			}
		}
		return null;
	}

	/**
	 * Video id for providers that have a thumbnail (YouTube, Vimeo), else null.
	 *
	 * @param string $provider Provider id.
	 * @param string $url      Embed URL.
	 * @return string|null
	 */
	public static function video_id( $provider, $url ) {
		$url = html_entity_decode( (string) $url, ENT_QUOTES );
		if ( 'youtube' === $provider && preg_match( '~/embed/([A-Za-z0-9_-]{11})~', $url, $m ) ) {
			return $m[1];
		}
		if ( 'vimeo' === $provider && preg_match( '~/video/(\d{3,12})~', $url, $m ) ) {
			return $m[1];
		}
		return null;
	}

	/**
	 * YouTube id from a watch, short, shorts or embed URL.
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	public static function youtube_id( $url ) {
		return preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', (string) $url, $m ) ? $m[1] : null;
	}

	/**
	 * Elementor's video widget prints an empty div and loads YouTube later with JavaScript, past any HTML
	 * filter. This puts a normal YouTube iframe in that div (which replace_iframes() then turns into a
	 * placeholder) and renames the widget type so Elementor's video script leaves it alone.
	 *
	 * @param string   $html    HTML.
	 * @param string[] $enabled Enabled provider ids.
	 * @return string
	 */
	public static function elementor_videos( $html, $enabled ) {
		if ( ! in_array( 'youtube', (array) $enabled, true ) || false === strpos( $html, 'data-widget_type="video.default"' ) ) {
			return $html;
		}
		$out = preg_replace_callback(
			'~(<div\b[^>]*\bdata-settings="([^"]*)"[^>]*\bdata-widget_type=")video\.default("[^>]*>)((?:(?!data-widget_type=)[\s\S])*?)<div class="elementor-video"></div>~',
			static function ( $m ) {
				$settings = json_decode( html_entity_decode( $m[2], ENT_QUOTES ), true );
				$type     = isset( $settings['video_type'] ) ? $settings['video_type'] : 'youtube';
				$id       = 'youtube' === $type && isset( $settings['youtube_url'] ) ? self::youtube_id( $settings['youtube_url'] ) : null;
				if ( ! $id ) {
					return $m[0];
				}
				// The image overlay would sit on top of the placeholder; the placeholder has its own thumbnail.
				$middle = preg_replace( '~<div class="elementor-custom-embed-image-overlay"[\s\S]*?<div class="elementor-custom-embed-play"[\s\S]*?</div>\s*</div>~', '', $m[4] );
				return $m[1] . 'video.cookiesure' . $m[3] . $middle . '<div class="elementor-video"><iframe src="https://www.youtube.com/embed/' . $id . '" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe></div>';
			},
			$html
		);
		return is_string( $out ) ? $out : $html; // A regex failure must never blank the page.
	}

	/**
	 * Replaces iframes of enabled providers with placeholders.
	 *
	 * @param string   $html    HTML.
	 * @param string[] $enabled Enabled provider ids.
	 * @param callable $thumb   ( provider, url ) => local thumbnail URL or null.
	 * @return string
	 */
	public static function replace_iframes( $html, $enabled, $thumb ) {
		if ( ! $enabled || false === stripos( $html, '<iframe' ) ) {
			return $html;
		}
		return preg_replace_callback(
			'~<iframe\b[^>]*>.*?</iframe>~is',
			static function ( $m ) use ( $enabled, $thumb ) {
				$tag = $m[0];
				if ( ! preg_match( '~\s(?:data-)?src\s*=\s*["\']([^"\']+)["\']~i', $tag, $s ) ) {
					return $tag;
				}
				$provider = EmbedHtml::provider_for( $s[1] );
				if ( ! $provider || ! in_array( $provider, $enabled, true ) ) {
					return $tag;
				}
				$w     = preg_match( '~\swidth\s*=\s*["\']?(\d{2,4})~i', $tag, $wm ) ? (int) $wm[1] : 0;
				$h     = preg_match( '~\sheight\s*=\s*["\']?(\d{2,4})~i', $tag, $hm ) ? (int) $hm[1] : 0;
				$ratio = ( $w && $h ) ? $w . '/' . $h : ( 'map' === EmbedHtml::providers()[ $provider ]['kind'] ? '4/3' : '16/9' );
				$style = 'aspect-ratio:' . $ratio . ';' . ( $w ? 'max-width:' . $w . 'px;' : '' );
				return EmbedHtml::placeholder( $provider, $style, call_user_func( $thumb, $provider, $s[1] ), $tag );
			},
			$html
		);
	}

	/**
	 * Holds back the scripts of script-based embeds and puts a placeholder before each post.
	 *
	 * @param string   $html    HTML.
	 * @param string[] $enabled Enabled provider ids.
	 * @return string
	 */
	public static function block_scripts( $html, $enabled ) {
		if ( ! $enabled ) {
			return $html;
		}
		$blocked = array();
		$html    = preg_replace_callback(
			'~<script\b([^>]*)\ssrc\s*=\s*["\']([^"\']+)["\']([^>]*)>\s*</script>~i',
			static function ( $m ) use ( $enabled, &$blocked ) {
				$provider = EmbedHtml::provider_for( $m[2], 'scripts' );
				if ( ! $provider || ! in_array( $provider, $enabled, true ) ) {
					return $m[0];
				}
				$blocked[ $provider ] = true;
				// An inert marker in place of the provider's script tag; embed.js adds the real script after the click.
				return '<template data-cookiesure-embed="' . esc_attr( $provider ) . '" data-cookiesure-src="' . esc_attr( html_entity_decode( $m[2], ENT_QUOTES ) ) . '"></template>';
			},
			$html
		);
		foreach ( array_keys( $blocked ) as $provider ) {
			$quote = self::providers()[ $provider ]['quote'];
			$html  = preg_replace_callback(
				'~<blockquote\b[^>]*class\s*=\s*["\'][^"\']*\b(?:' . $quote . ')\b[^"\']*["\'][^>]*>~i',
				static function ( $m ) use ( $provider ) {
					return EmbedHtml::placeholder( $provider, '', null, '' ) . $m[0];
				},
				$html
			);
		}
		return $html;
	}

	/**
	 * Placeholder markup.
	 *
	 * @param string      $provider Provider id.
	 * @param string      $style    Inline size style (built from numbers only).
	 * @param string|null $thumb    Local thumbnail URL.
	 * @param string      $original Original iframe ('' for script embeds).
	 * @return string
	 */
	public static function placeholder( $provider, $style, $thumb, $original ) {
		$p     = self::providers()[ $provider ];
		$texts = self::texts( $p );
		$class = 'cookiesure-embed cookiesure-embed--' . $p['kind'] . ( $thumb ? ' has-thumb' : '' ) . ( '' === $original ? ' cookiesure-embed--script' : '' );
		$out   = '<div class="' . esc_attr( $class ) . '" data-cookiesure-provider="' . esc_attr( $provider ) . '"' . ( $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';
		if ( $thumb ) {
			$out .= '<img class="cookiesure-embed__thumb" src="' . esc_url( $thumb ) . '" alt="" loading="lazy" decoding="async">';
		}
		$out .= '<div class="cookiesure-embed__box">'
			. '<p class="cookiesure-embed__text">' . esc_html( $texts['text'] ) . '</p>'
			. '<span class="cookiesure-embed__buttons">'
			. '<button type="button" class="cookiesure-embed__load">' . esc_html( $texts['load'] ) . '</button>'
			. '<button type="button" class="cookiesure-embed__always">' . esc_html( $texts['always'] ) . '</button>'
			. '</span></div>';
		if ( '' !== $original ) {
			$out .= '<template>' . $original . '</template>';
		}
		return $out . '</div>';
	}

	/**
	 * Visitor-facing texts for a provider.
	 *
	 * @param array $p Provider definition.
	 * @return array{text:string,load:string,always:string}
	 */
	private static function texts( $p ) {
		switch ( $p['kind'] ) {
			case 'map':
				/* translators: 1: service name, 2: company name. */
				$text = sprintf( __( 'This map is from %1$s. Loading it lets %2$s set cookies.', 'cookiesure' ), $p['name'], $p['company'] );
				$load = __( 'Load map', 'cookiesure' );
				break;
			case 'audio':
				/* translators: 1: service name, 2: company name. */
				$text = sprintf( __( 'This player is from %1$s. Loading it lets %2$s set cookies.', 'cookiesure' ), $p['name'], $p['company'] );
				$load = __( 'Load player', 'cookiesure' );
				break;
			case 'post':
				/* translators: 1: service name, 2: company name. */
				$text = sprintf( __( 'This post is from %1$s. Loading it lets %2$s set cookies.', 'cookiesure' ), $p['name'], $p['company'] );
				$load = __( 'Load post', 'cookiesure' );
				break;
			case 'custom':
				$text = isset( $p['text'] ) ? (string) $p['text'] : '';
				$load = __( 'Load', 'cookiesure' );
				break;
			default:
				/* translators: 1: service name, 2: company name. */
				$text = sprintf( __( 'This video is from %1$s. Playing it lets %2$s set cookies.', 'cookiesure' ), $p['name'], $p['company'] );
				$load = __( 'Play video', 'cookiesure' );
		}
		/* translators: %s: service name, e.g. YouTube. */
		$always = sprintf( __( 'Always allow %s', 'cookiesure' ), $p['name'] );
		return array( 'text' => $text, 'load' => $load, 'always' => $always );
	}
}
