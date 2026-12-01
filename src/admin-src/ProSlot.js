import { applyFilters } from '@wordpress/hooks';

/**
 * A place where the CookieSure Pro add-on can show its own part of a screen.
 * Pro registers a component with wp.hooks.addFilter( 'cookiesure.pro.<name>', ... ).
 * Without Pro nothing renders: the free plugin has no locked or hidden features.
 */
export function proPart( name ) {
	return applyFilters( 'cookiesure.pro.' + name, null );
}

export default function ProSlot( { name, ...props } ) {
	const Part = proPart( name );
	return Part ? <Part { ...props } /> : null;
}
