/* CookieSure banner. Needs guard.js (window.CookieSure). Reject and Accept always look the same. */
( function () {
	'use strict';
	var CS = window.CookieSure;
	if ( ! CS ) {
		return;
	}
	var cfg = CS.cfg;
	var t = cfg.t;
	var d = document;
	var CATS = [ 'statistics', 'marketing', 'media' ];
	var region = 'unknown';
	var mode = 'optin';
	var gpc = navigator.globalPrivacyControl === true;
	var banner = null;
	var prefs = null;
	var lastFocus = null;

	function el( tag, attrs, kids ) {
		var n = d.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'text' ) {
				n.textContent = attrs[ k ];
			} else if ( k === 'on' ) {
				n.addEventListener( 'click', attrs[ k ] );
			} else {
				n.setAttribute( k, attrs[ k ] );
			}
		} );
		( kids || [] ).forEach( function ( k ) {
			if ( k ) {
				n.appendChild( k );
			}
		} );
		return n;
	}


	// Floating-button icon: the CookieSure "c" with the check inside, one colour, 20 px grid.
	var MARK = '<path d="M14.657 4.343A8 8 0 1 0 14.657 15.657L12.111 13.111A4.4 4.4 0 1 1 12.111 6.889ZM11.584 5.616a1.8 1.8 0 1 0 3.6 0a1.8 1.8 0 1 0 -3.6 0ZM11.584 14.384a1.8 1.8 0 1 0 3.6 0a1.8 1.8 0 1 0 -3.6 0Z"/><path d="M6.6 10.1l1.8 1.8 3.2-3.2" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>';
	// UI line icons (24 px grid) for the title and the toast settings button.
	var ICONS = {
		shield: 'M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6zM9 12l2 2 4-4',
		gear: 'M9 12a3 3 0 1 0 6 0a3 3 0 1 0-6 0M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1',
	};
	function svg( name ) {
		if ( ! ICONS[ name ] ) {
			return '<svg width="22" height="22" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">' + MARK + '</svg>';
		}
		return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + ICONS[ name ] + '"/></svg>';
	}
	var SHIELD = svg( 'shield' );

	// Colours, font and sizes from the customizer, as CSS variables on each banner element.
	// The floating button only takes the colours and font (its own side comes from fb.pos).
	function look( n, isFloat ) {
		var D = cfg.d || {};
		var c = D.dark && window.matchMedia && matchMedia( '(prefers-color-scheme: dark)' ).matches ? D.dark : D.c;
		var font = D.ff || { manrope: '"CookieSure Manrope", system-ui, sans-serif', system: 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif' }[ D.font ] || getComputedStyle( d.body ).fontFamily;
		if ( c ) {
			[ 'bg', 'text', 'btn', 'btn-text' ].forEach( function ( k, i ) {
				n.style.setProperty( '--cs-' + k, c[ i ] );
			} );
			n.style.setProperty( '--cs-accent', c[ 2 ] );
		}
		if ( D.r !== undefined ) {
			n.style.setProperty( '--cs-radius', D.r + 'px' );
		}
		n.style.setProperty( '--cs-font', font );
		if ( D.cls && ! isFloat ) {
			n.className += ' ' + D.cls;
		}
		return n;
	}

	function titleRow( id, label ) {
		var row = el( 'div', { class: 'cs-title-row' } );
		if ( ( cfg.d || {} ).icon ) {
			var i = el( 'span', { class: 'cs-icon' } );
			i.innerHTML = SHIELD;
			row.appendChild( i );
		}
		row.appendChild( el( 'p', { class: 'cs-title', id: id, text: label } ) );
		return row;
	}

	function all( on ) {
		return { statistics: on, marketing: on, media: on };
	}

	function newId() {
		var a = new Uint8Array( 16 );
		( window.crypto || window.msCrypto ).getRandomValues( a );
		return Array.prototype.map
			.call( a, function ( b ) {
				return ( '0' + b.toString( 16 ) ).slice( -2 );
			} )
			.join( '' );
	}

	function release( c ) {
		var held = d.querySelectorAll( 'script[type="text/plain"][data-cookiesure-category]' );
		Array.prototype.forEach.call( held, function ( old ) {
			if ( ! c[ old.getAttribute( 'data-cookiesure-category' ) ] ) {
				return;
			}
			var s = d.createElement( 'script' );
			Array.prototype.forEach.call( old.attributes, function ( a ) {
				if ( a.name !== 'type' && a.name.indexOf( 'data-cookiesure-' ) !== 0 ) {
					s.setAttribute( a.name, a.value );
				}
			} );
			var src = old.getAttribute( 'data-cookiesure-src' );
			if ( src ) {
				s.async = old.hasAttribute( 'async' );
				s.src = src;
			} else {
				s.text = old.text;
			}
			old.parentNode.replaceChild( s, old );
		} );
		// Held pixels and frames: give back their address.
		var media = d.querySelectorAll( 'img[data-cookiesure-src][data-cookiesure-category],iframe[data-cookiesure-src][data-cookiesure-category]' );
		Array.prototype.forEach.call( media, function ( el ) {
			if ( c[ el.getAttribute( 'data-cookiesure-category' ) ] ) {
				el.setAttribute( 'src', el.getAttribute( 'data-cookiesure-src' ) );
				el.removeAttribute( 'data-cookiesure-src' );
				el.removeAttribute( 'data-cookiesure-category' );
			}
		} );
	}

	function apply( c ) {
		CS.granted = c;
		release( c );
		if ( cfg.gcm && window.gtag ) {
			window.gtag( 'consent', 'update', CS.gcmState( c ) );
		}
		if ( cfg.wpca && typeof window.wp_set_consent === 'function' ) {
			var v = function ( on ) {
				return on ? 'allow' : 'deny';
			};
			window.wp_set_consent( 'functional', 'allow' );
			window.wp_set_consent( 'statistics', v( c.statistics ) );
			window.wp_set_consent( 'statistics-anonymous', v( c.statistics ) );
			window.wp_set_consent( 'marketing', v( c.marketing ) );
			window.wp_set_consent( 'preferences', v( c.media ) );
		}
		d.dispatchEvent( new CustomEvent( 'cookiesure:consent', { detail: c } ) );
	}

	function save( c, choice ) {
		var before = CS.granted;
		CS.id = CS.id || newId();
		var value = { v: cfg.v, id: CS.id, c: c, t: Date.now(), r: region };
		d.cookie = cfg.cookie + '=' + encodeURIComponent( JSON.stringify( value ) ) + ';path=/;max-age=31536000;SameSite=Lax' + ( location.protocol === 'https:' ? ';Secure' : '' );
		CS.has = true;
		try {
			fetch( cfg.log, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				credentials: 'omit',
				keepalive: true,
				body: JSON.stringify( { id: CS.id, choice: choice, c: c, region: region, gpc: gpc, path: location.pathname } ),
			} ).catch( function () {} );
		} catch ( e ) {}
		close();
		// Scripts that already ran cannot be unloaded: reload when something was taken back.
		var withdrawn = CATS.some( function ( k ) {
			return before[ k ] && ! c[ k ];
		} );
		if ( withdrawn ) {
			location.reload();
			return;
		}
		apply( c );
		showFloat();
	}

	function close() {
		[ banner, prefs ].forEach( function ( n ) {
			if ( n && n.parentNode ) {
				n.parentNode.removeChild( n );
			}
		} );
		banner = prefs = null;
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}
	}

	function btn( label, cls, fn ) {
		return el( 'button', { type: 'button', class: 'cs-btn ' + cls, text: label, on: fn } );
	}

	function text( msg ) {
		var p = el( 'p', { class: 'cs-text', id: 'cookiesure-text', text: msg + ' ' } );
		if ( cfg.policy ) {
			p.appendChild( el( 'a', { href: cfg.policy, text: t.policy } ) );
		}
		return p;
	}

	// "Privacy by CookieSure", only when the site owner turned on "Help us grow".
	function credit() {
		if ( ! cfg.credit ) {
			return null;
		}
		return el( 'a', { class: 'cs-credit', href: cfg.credit.url, target: '_blank', rel: 'noopener', text: cfg.credit.label } );
	}

	// Six designs. Reject and Accept are always the same button (cs-main); "Choose" is never stronger.
	function showBanner() {
		// A look for some pages only (add-ons): [ "/shop/*", { layout, d } ], first match wins.
		( cfg.over || [] ).some( function ( o ) {
			if ( new RegExp( '^' + o[ 0 ].replace( /[.+?^${}()|[\]\\]/g, '\\$&' ).replace( /\*/g, '.*' ) + '$' ).test( location.pathname ) ) {
				cfg.layout = o[ 1 ].layout || cfg.layout;
				cfg.d = Object.assign( {}, cfg.d, o[ 1 ].d );
				return true;
			}
		} );
		var L = cfg.layout;
		var order = ( cfg.d && cfg.d.order ) || '';
		var center = L === 'center';
		var optout = mode === 'optout';
		var mains = optout
			? [
					btn( t.optoutBtn, 'cs-main', function () {
						save( { statistics: false, marketing: false, media: CS.granted.media !== false }, 'optout' );
					} ),
					btn( t.ok, 'cs-main', function () {
						save( CS.granted, 'ok' );
					} ),
			  ]
			: [
					btn( center ? t.none : t.reject, 'cs-main', function () {
						save( all( false ), 'reject' );
					} ),
					btn( center ? t.all : t.accept, 'cs-main', function () {
						save( all( true ), 'accept' );
					} ),
			  ];
		// Button order: Accept first ("ar"), or the softer choice first ("cra"). Both stay the same button.
		if ( order === 'ar' ) {
			mains.reverse();
		}
		var msg = optout ? t.optout + ( gpc ? ' ' + t.gpc : '' ) : t.message;
		var chooseLink = btn( t.choose, 'cs-link', openPrefs );
		var kids = [];
		var titled = L === 'card' || L === 'sheet' || L === 'center';

		if ( L === 'float' || L === 'top' ) {
			var lead = el( 'span', { class: 'cs-lead' } );
			lead.innerHTML = svg( 'mark' );
			var line = text( msg );
			var cr = credit();
			if ( cr ) {
				line.appendChild( d.createTextNode( ' · ' ) );
				line.appendChild( cr );
			}
			kids = [ cfg.d && cfg.d.icon ? lead : null, line, chooseLink, el( 'div', { class: 'cs-btns cs-btns--2' }, mains ) ];
		} else if ( L === 'toast' ) {
			var gear = el( 'button', { type: 'button', class: 'cs-icon-btn', 'aria-label': t.prefs, title: t.prefs, on: openPrefs } );
			gear.innerHTML = svg( 'gear' );
			kids = [ el( 'div', { class: 'cs-row' }, [ text( msg ), gear ] ), el( 'div', { class: 'cs-btns cs-btns--2' }, mains ), credit() ];
		} else if ( L === 'sheet' ) {
			mains.splice( order === 'cra' ? 0 : 1, 0, btn( t.choose, 'cs-quiet', openPrefs ) );
			kids = [
				el( 'div', { class: 'cs-col' }, [ titleRow( 'cookiesure-title', t.title ), text( msg ), credit() ] ),
				el( 'div', { class: 'cs-btns cs-btns--' + mains.length }, mains ),
			];
		} else if ( center && ! optout ) {
			var rows = [ 'necessary' ].concat( CATS ).map( function ( cat ) {
				return el( 'div', { class: 'cs-cat' }, [
					el( 'span', { class: 'cs-cat-text' }, [ el( 'span', { class: 'cs-cat-name', id: 'cs-cat-' + cat, text: t.cats[ cat ][ 0 ] } ) ] ),
					sw( cat, cat === 'necessary', cat === 'necessary' ),
				] );
			} );
			mains.splice(
				order === 'cra' ? 0 : 1,
				0,
				btn( t.save, 'cs-quiet', function () {
					var c = {};
					CATS.forEach( function ( cat ) {
						c[ cat ] = banner.querySelector( '[data-cat="' + cat + '"]' ).getAttribute( 'aria-checked' ) === 'true';
					} );
					save( c, 'custom' );
				} )
			);
			kids = [ titleRow( 'cookiesure-title', t.title ), text( msg ), el( 'div', { class: 'cs-cats' }, rows ), el( 'div', { class: 'cs-btns cs-btns--3' }, mains ), credit() ];
		} else {
			// Card (and Centre for opt-out regions).
			kids = [ titleRow( 'cookiesure-title', t.title ), text( msg ), order === 'cra' ? chooseLink : null, el( 'div', { class: 'cs-btns cs-btns--2' }, mains ), order === 'cra' ? null : chooseLink, credit() ];
		}

		var attrs = {
			id: 'cookiesure',
			class: 'cs-root cs-l-' + L + ( optout ? ' cs-optout' : '' ),
			role: center ? 'dialog' : 'region',
			'aria-describedby': 'cookiesure-text',
		};
		attrs[ titled ? 'aria-labelledby' : 'aria-label' ] = titled ? 'cookiesure-title' : t.title;
		banner = el( 'div', attrs, [ el( 'div', { class: 'cs-panel' }, kids ) ] );
		if ( center ) {
			banner.setAttribute( 'aria-modal', 'true' ); // Only dialogs may carry aria-modal.
		}
		look( banner );
		// The top line sits above the page; everything else floats over it.
		if ( L === 'top' ) {
			d.body.insertBefore( banner, d.body.firstChild );
		} else {
			d.body.appendChild( banner );
		}
		if ( center ) {
			lastFocus = d.activeElement;
			mains[ 0 ].focus();
		}
	}

	function sw( cat, on, locked ) {
		var b = el( 'button', {
			type: 'button',
			role: 'switch',
			class: 'cs-switch',
			'aria-checked': on ? 'true' : 'false',
			'aria-labelledby': 'cs-cat-' + cat,
			'data-cat': cat,
		} );
		if ( locked ) {
			b.disabled = true;
		} else {
			b.addEventListener( 'click', function () {
				b.setAttribute( 'aria-checked', b.getAttribute( 'aria-checked' ) === 'true' ? 'false' : 'true' );
			} );
		}
		b.appendChild( el( 'span', { class: 'cs-knob' } ) );
		return b;
	}

	function openPrefs() {
		if ( prefs ) {
			return;
		}
		lastFocus = d.activeElement;
		var cur = CS.has ? CS.granted : mode === 'optout' ? CS.granted : all( false );
		var rows = [ 'necessary' ].concat( CATS ).map( function ( cat ) {
			var on = cat === 'necessary' ? true : !! cur[ cat ];
			return el( 'div', { class: 'cs-cat' }, [
				el( 'span', { class: 'cs-cat-text' }, [
					el( 'span', { class: 'cs-cat-name', id: 'cs-cat-' + cat, text: t.cats[ cat ][ 0 ] } ),
					el( 'span', { class: 'cs-cat-desc', text: t.cats[ cat ][ 1 ] } ),
				] ),
				sw( cat, on, cat === 'necessary' ),
			] );
		} );
		var picked = function () {
			var c = {};
			CATS.forEach( function ( cat ) {
				c[ cat ] = prefs.querySelector( '[data-cat="' + cat + '"]' ).getAttribute( 'aria-checked' ) === 'true';
			} );
			return c;
		};
		var closeBtn = el( 'button', { type: 'button', class: 'cs-x', 'aria-label': t.close, text: '×', on: function () {
			if ( prefs ) {
				prefs.parentNode.removeChild( prefs );
				prefs = null;
				if ( lastFocus && lastFocus.focus ) {
					lastFocus.focus();
				}
			}
		} } );
		prefs = el( 'div', { class: 'cs-root cs-prefs', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'cookiesure-prefs-title' }, [
			el( 'div', { class: 'cs-panel' }, [
				el( 'div', { class: 'cs-head' }, [ titleRow( 'cookiesure-prefs-title', t.prefs ), closeBtn ] ),
				el( 'div', { class: 'cs-cats' }, rows ),
				el( 'div', { class: 'cs-btns cs-btns--3' }, [
					btn( t.none, 'cs-main', function () {
						save( all( false ), 'reject' );
					} ),
					btn( t.save, 'cs-quiet', function () {
						save( picked(), 'custom' );
					} ),
					btn( t.all, 'cs-main', function () {
						save( all( true ), 'accept' );
					} ),
				] ),
				credit(),
			] ),
		] );
		prefs.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) {
				closeBtn.click();
			}
		} );
		d.body.appendChild( look( prefs ) );
		closeBtn.focus();
	}

	function showFloat() {
		if ( ! cfg.float || d.getElementById( 'cookiesure-float' ) || mode === 'none' ) {
			return;
		}
		var fb = ( cfg.d && cfg.d.fb ) || {};
		var b = el( 'button', {
			type: 'button',
			id: 'cookiesure-float',
			class: 'cs-float cs-pos-' + ( fb.pos === 'right' ? 'right' : 'left' ) + ( fb.label ? ' cs-float-label' : '' ),
			title: t.prefs,
			on: openPrefs,
		} );
		b.innerHTML = svg( 'mark' );
		if ( fb.label ) {
			b.appendChild( el( 'span', { text: t.prefs } ) );
		} else {
			b.setAttribute( 'aria-label', t.prefs );
		}
		d.body.appendChild( look( b, true ) );
	}

	function tzRegion() {
		var tz = '';
		try {
			tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
		} catch ( e ) {}
		if ( /^Europe\//.test( tz ) || /^Atlantic\/(Reykjavik|Canary|Madeira|Azores|Faroe)$/.test( tz ) ) {
			return 'eu';
		}
		if ( /^America\/(New_York|Chicago|Denver|Los_Angeles|Phoenix|Anchorage|Detroit|Boise|Juneau|Sitka|Adak|Nome|Menominee|Metlakatla|Yakutat|Indiana|Kentucky|North_Dakota)/.test( tz ) || tz === 'Pacific/Honolulu' ) {
			return 'us';
		}
		return tz ? 'rest' : 'eu';
	}

	function getRegion( done ) {
		try {
			var cached = sessionStorage.getItem( 'cookiesure_region' );
			if ( cached ) {
				return done( cached );
			}
		} catch ( e ) {}
		var finish = function ( r ) {
			r = r && r !== 'unknown' ? r : tzRegion();
			try {
				sessionStorage.setItem( 'cookiesure_region', r );
			} catch ( e ) {}
			done( r );
		};
		var timer = setTimeout( function () {
			finish( '' );
			finish = function () {};
		}, 2500 );
		fetch( cfg.region, { credentials: 'omit', cache: 'no-store' } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( j ) {
				clearTimeout( timer );
				finish( j && j.region );
			} )
			.catch( function () {
				clearTimeout( timer );
				finish( '' );
			} );
	}

	d.addEventListener( 'click', function ( e ) {
		if ( e.target.closest && e.target.closest( '.cookiesure-open' ) ) {
			e.preventDefault();
			openPrefs();
		}
	} );

	if ( CS.has ) {
		apply( CS.granted );
		showFloat();
		return;
	}

	getRegion( function ( r ) {
		region = r;
		mode = cfg.rules[ r === 'unknown' ? 'eu' : r ] || 'optin';
		if ( mode === 'none' ) {
			apply( all( true ) );
			return;
		}
		if ( mode === 'optout' ) {
			apply( { statistics: true, marketing: ! gpc, media: true } );
		}
		showBanner();
	} );
} )();
