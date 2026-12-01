import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const LOAD_TIMEOUT = 20000;
const SETTLE = 3000;

const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

/** Cookies only logged-in admins get; visitors never see them. */
const ADMIN_ONLY = /^(wp-settings-|wordpress_logged_in_|wordpress_sec_)/;

/** Cookie names the browser can see on this site right now, without admin-only ones. */
export function cookieNames( cookieString ) {
	return Object.keys( cookieMap( cookieString ) );
}

/** Cookie name => value the browser can see on this site right now, without admin-only ones. */
export function cookieMap( cookieString ) {
	const map = {};
	( cookieString || '' ).split( ';' ).forEach( ( part ) => {
		const at = part.indexOf( '=' );
		const name = ( at < 0 ? part : part.slice( 0, at ) ).trim();
		if ( name && ! ADMIN_ONLY.test( name ) ) {
			map[ name ] = at < 0 ? '' : part.slice( at + 1 ).trim();
		}
	} );
	return map;
}

/**
 * Cookies a page set: new names, or names whose value changed since the previous look.
 *
 * @param {Object} before Name => value before the page loaded.
 * @param {Object} after  Name => value after the page loaded.
 * @return {string[]}
 */
export function changedCookies( before, after ) {
	return Object.keys( after ).filter( ( name ) => ! ( name in before ) || before[ name ] !== after[ name ] );
}

/** Loads a URL in the hidden frame and returns every resource URL it requested. */
function loadFrame( frame, url ) {
	return new Promise( ( resolve ) => {
		let done = false;
		const finish = async () => {
			if ( done ) {
				return;
			}
			done = true;
			await wait( SETTLE ); // Let late tags (consent tools, chat widgets) fire.
			let names = [];
			try {
				names = frame.contentWindow.performance.getEntriesByType( 'resource' ).map( ( e ) => e.name );
			} catch ( e ) {
				names = [];
			}
			resolve( names );
		};
		frame.onload = finish;
		setTimeout( finish, LOAD_TIMEOUT );
		frame.src = addQueryArgs( url, { cookiesure_scan: 1 } );
	} );
}

/**
 * Scans the site: each page is read twice, by the server as an anonymous visitor (tags that
 * tracking plugins hide from admins) and in a hidden frame in this browser (requests made by
 * scripts, cookies set by JavaScript). Nothing leaves the site.
 *
 * @param {Object}   opts
 * @param {Function} opts.onProgress Called with { done, total, url }.
 * @param {Function} opts.isStopped  Returns true to stop after the current page.
 * @return {Promise<Object|null>} Stored result, or null when stopped.
 */
export default async function runScan( { onProgress, isStopped } ) {
	const urls = await apiFetch( { path: '/cookiesure/v1/scan/pages' } );
	const frame = document.createElement( 'iframe' );
	frame.setAttribute( 'sandbox', 'allow-scripts allow-same-origin allow-forms allow-presentation' );
	frame.setAttribute( 'aria-hidden', 'true' );
	frame.setAttribute( 'tabindex', '-1' );
	frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:1280px;height:800px;border:0;visibility:hidden;';
	document.body.appendChild( frame );

	const pages = [];
	// Cookies already in this browser before the scan (from the admin's own visits, extensions...).
	// They count for a page only if that page sets or changes them.
	const start = cookieMap( document.cookie );
	const touched = new Set();
	let last = start;
	try {
		for ( let i = 0; i < urls.length; i++ ) {
			if ( isStopped() ) {
				return null;
			}
			const url = urls[ i ];
			onProgress( { done: i, total: urls.length, url } );

			const server = apiFetch( { path: '/cookiesure/v1/scan/fetch', method: 'POST', data: { url } } ).catch( () => ( { urls: [], inline: [] } ) );
			const browser = await loadFrame( frame, url );
			const fromServer = await server;

			const now = cookieMap( document.cookie );
			const fresh = changedCookies( last, now );
			fresh.forEach( ( name ) => touched.add( name ) );
			last = now;

			pages.push( {
				url,
				requests: Array.from( new Set( [ ...( fromServer.urls || [] ), ...browser ] ) ),
				cookies: fresh,
				inline: fromServer.inline || [],
			} );
		}
	} finally {
		frame.remove();
	}

	onProgress( { done: urls.length, total: urls.length, url: '' } );
	const browserOnly = Object.keys( start ).filter( ( name ) => ! touched.has( name ) );
	return apiFetch( { path: '/cookiesure/v1/scan/finish', method: 'POST', data: { pages, browser_cookies: browserOnly } } );
}
