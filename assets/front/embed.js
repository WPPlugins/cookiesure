/* CookieSure click-to-load embeds. No dependencies. Loaded only on pages with a placeholder. */
( function () {
	'use strict';

	var COOKIE = 'cookiesure_embeds';

	function allowed() {
		var m = document.cookie.match( /(?:^|; )cookiesure_embeds=([^;]*)/ );
		return m ? decodeURIComponent( m[ 1 ] ).split( ',' ).filter( Boolean ) : [];
	}

	function remember( provider ) {
		var list = allowed();
		if ( list.indexOf( provider ) === -1 ) {
			list.push( provider );
		}
		document.cookie = COOKIE + '=' + encodeURIComponent( list.join( ',' ) ) + ';path=/;max-age=31536000;SameSite=Lax' + ( location.protocol === 'https:' ? ';Secure' : '' );
	}

	function withParam( src, key, value ) {
		return src + ( src.indexOf( '?' ) === -1 ? '?' : '&' ) + key + '=' + value;
	}

	function prepare( frame, provider, play ) {
		var src = frame.getAttribute( 'src' ) || frame.getAttribute( 'data-src' ) || '';
		if ( provider === 'youtube' ) {
			src = src.replace( /\/\/(www\.)?youtube\.com\/embed\//, '//www.youtube-nocookie.com/embed/' );
		}
		if ( play && ( provider === 'youtube' || provider === 'vimeo' ) && src.indexOf( 'autoplay=' ) === -1 ) {
			src = withParam( src, 'autoplay', '1' );
		}
		frame.setAttribute( 'src', src );
	}

	function loadScripts( provider ) {
		var held = document.querySelectorAll( 'template[data-cookiesure-embed="' + provider + '"]' );
		Array.prototype.forEach.call( held, function ( old ) {
			var s = document.createElement( 'script' );
			s.src = old.getAttribute( 'data-cookiesure-src' );
			s.async = true;
			old.parentNode.replaceChild( s, old );
		} );
		var boxes = document.querySelectorAll( '.cookiesure-embed--script[data-cookiesure-provider="' + provider + '"]' );
		Array.prototype.forEach.call( boxes, function ( box ) {
			box.parentNode.removeChild( box );
		} );
	}

	function activate( box, play ) {
		var provider = box.getAttribute( 'data-cookiesure-provider' );
		var tpl = box.querySelector( 'template' );
		if ( ! tpl ) {
			loadScripts( provider );
			return;
		}
		var content = tpl.content.cloneNode( true );
		var frame = content.querySelector( 'iframe' );
		if ( frame ) {
			prepare( frame, provider, play );
		}
		box.parentNode.replaceChild( content, box );
	}

	function activateAll( provider ) {
		var boxes = document.querySelectorAll( '.cookiesure-embed[data-cookiesure-provider="' + provider + '"]' );
		Array.prototype.forEach.call( boxes, function ( box ) {
			activate( box, false );
		} );
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest ? e.target.closest( '.cookiesure-embed__load, .cookiesure-embed__always' ) : null;
		if ( ! btn ) {
			return;
		}
		var box = btn.closest( '.cookiesure-embed' );
		var provider = box.getAttribute( 'data-cookiesure-provider' );
		if ( btn.classList.contains( 'cookiesure-embed__always' ) ) {
			remember( provider );
			activate( box, true );
			activateAll( provider );
		} else {
			activate( box, true );
		}
	} );

	function activateEverything() {
		var boxes = document.querySelectorAll( '.cookiesure-embed' );
		Array.prototype.forEach.call( boxes, function ( box ) {
			if ( box.parentNode ) {
				activate( box, false );
			}
		} );
	}

	allowed().forEach( activateAll );

	// "External media" allowed in the CookieSure banner loads every embed.
	var CS = window.CookieSure;
	if ( CS && CS.granted && CS.granted.media ) {
		activateEverything();
	}
	document.addEventListener( 'cookiesure:consent', function ( e ) {
		if ( e.detail && e.detail.media ) {
			activateEverything();
		}
	} );
} )();
