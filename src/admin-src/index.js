import { createRoot } from '@wordpress/element';
import App from './App';
import './admin.css';

// Render once the page has loaded, so add-ons loaded after this script (CookieSure Pro) have registered their parts.
function start() {
	const root = document.getElementById( 'cookiesure-admin' );
	if ( root ) {
		createRoot( root ).render( <App data={ window.cookiesureAdmin || {} } /> );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}
