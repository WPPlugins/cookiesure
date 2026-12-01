/* CookieSure guard: runs first in <head>. Sets Google Consent Mode defaults and holds tracker
   scripts that other scripts add later, until the visitor says yes. */
( function () {
	'use strict';
	var cfg = window.cookiesureConfig;
	if ( ! cfg || typeof cfg !== 'object' ) {
		return;
	}

	var granted = {};
	var has = false;
	var id = '';
	var m = document.cookie.match( new RegExp( '(?:^|; )' + cfg.cookie + '=([^;]*)' ) );
	if ( m ) {
		try {
			var saved = JSON.parse( decodeURIComponent( m[ 1 ] ) );
			if ( saved && saved.v === cfg.v && saved.c ) {
				granted = saved.c;
				id = saved.id || '';
				has = true;
			}
		} catch ( e ) {}
	}

	function gcmState( c ) {
		var s = function ( on ) {
			return on ? 'granted' : 'denied';
		};
		return {
			analytics_storage: s( c.statistics ),
			ad_storage: s( c.marketing ),
			ad_user_data: s( c.marketing ),
			ad_personalization: s( c.marketing ),
		};
	}

	if ( cfg.gcm ) {
		window.dataLayer = window.dataLayer || [];
		window.gtag =
			window.gtag ||
			function () {
				window.dataLayer.push( arguments );
			};
		window.gtag( 'consent', 'default', {
			analytics_storage: 'denied',
			ad_storage: 'denied',
			ad_user_data: 'denied',
			ad_personalization: 'denied',
			functionality_storage: 'granted',
			security_storage: 'granted',
			wait_for_update: 500,
		} );
		if ( has ) {
			window.gtag( 'consent', 'update', gcmState( granted ) );
		}
	}

	function category( url ) {
		var u;
		try {
			u = new URL( url, location.href );
		} catch ( e ) {
			return null;
		}
		var host = u.hostname.toLowerCase().replace( /^www\./, '' );
		var full = ( host + u.pathname ).toLowerCase();
		var best = null;
		var score = 0;
		cfg.block.forEach( function ( p ) {
			var pat = p[ 0 ];
			var hit = pat.indexOf( '/' ) > -1 ? full.indexOf( pat ) === 0 : host === pat || host.slice( -pat.length - 1 ) === '.' + pat;
			if ( hit && pat.length > score ) {
				best = p[ 1 ];
				score = pat.length;
			}
		} );
		return best;
	}

	var CS = ( window.CookieSure = { cfg: cfg, granted: granted, has: has, id: id, gcmState: gcmState } );

	function hold( node ) {
		if ( node && node.tagName === 'SCRIPT' && node.src && ! node.hasAttribute( 'data-cookiesure-category' ) ) {
			var cat = category( node.src );
			if ( cat && ! CS.granted[ cat ] ) {
				node.setAttribute( 'data-cookiesure-src', node.src );
				node.setAttribute( 'data-cookiesure-category', cat );
				node.type = 'text/plain';
				node.removeAttribute( 'src' );
			}
		}
		return node;
	}

	var append = Node.prototype.appendChild;
	var insert = Node.prototype.insertBefore;
	Node.prototype.appendChild = function ( n ) {
		return append.call( this, hold( n ) );
	};
	Node.prototype.insertBefore = function ( n, ref ) {
		return insert.call( this, hold( n ), ref );
	};
	[ 'append', 'prepend' ].forEach( function ( k ) {
		var orig = Element.prototype[ k ];
		if ( orig ) {
			Element.prototype[ k ] = function () {
				for ( var i = 0; i < arguments.length; i++ ) {
					hold( arguments[ i ] );
				}
				return orig.apply( this, arguments );
			};
		}
	} );
} )();
