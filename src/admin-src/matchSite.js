import apiFetch from '@wordpress/api-fetch';

/** "rgb(1, 2, 3)" → "#010203"; transparent → null. */
function toHex( css ) {
	const m = ( css || '' ).match( /rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?/ );
	if ( ! m || ( m[ 4 ] !== undefined && Number( m[ 4 ] ) < 0.9 ) ) {
		return null;
	}
	return '#' + [ 1, 2, 3 ].map( ( i ) => ( '0' + Math.round( m[ i ] ).toString( 16 ) ).slice( -2 ) ).join( '' );
}

/**
 * Opens the home page in a hidden, script-free iframe and reads what visitors see:
 * page background, text colour, the first button's colours and the body font.
 */
export function readHome( url ) {
	return new Promise( ( resolve ) => {
		const frame = document.createElement( 'iframe' );
		frame.setAttribute( 'sandbox', 'allow-same-origin' );
		frame.setAttribute( 'aria-hidden', 'true' );
		frame.tabIndex = -1;
		frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:1280px;height:800px;border:0;visibility:hidden';
		const done = ( v ) => {
			clearTimeout( timer );
			frame.remove();
			resolve( v );
		};
		const timer = setTimeout( () => done( {} ), 15000 );
		frame.onload = () => {
			try {
				const doc = frame.contentDocument;
				const style = ( n ) => frame.contentWindow.getComputedStyle( n );
				const body = style( doc.body );
				const out = {
					bg: toHex( body.backgroundColor ) || toHex( style( doc.documentElement ).backgroundColor ) || '#ffffff',
					text: toHex( body.color ),
					font: ( body.fontFamily.split( ',' )[ 0 ] || '' ).replace( /["']/g, '' ).trim(),
				};
				const buttons = doc.querySelectorAll( '.wp-element-button, .wp-block-button__link, .elementor-button, a.button, .button, button, input[type="submit"]' );
				for ( const b of buttons ) {
					const bs = style( b );
					const bg = toHex( bs.backgroundColor );
					if ( bg && bg !== out.bg && bs.display !== 'none' ) {
						out.btn = bg;
						out.btn_text = toHex( bs.color );
						break;
					}
				}
				if ( ! out.btn ) {
					const link = doc.querySelector( 'main a, .entry-content a, article a, a' );
					out.btn = link ? toHex( style( link ).color ) : null;
				}
				done( out );
			} catch ( e ) {
				done( {} );
			}
		};
		frame.src = url;
		document.body.appendChild( frame );
	} );
}

/**
 * Colours and font for the banner from the live home page + theme.json + Elementor (nothing is saved).
 *
 * @param {string} home Home URL with ?cookiesure_scan=1.
 */
export default async function matchSiteDesign( home ) {
	const page = home ? await readHome( home ) : {};
	return apiFetch( { path: '/cookiesure/v1/design/match', method: 'POST', data: page } );
}
