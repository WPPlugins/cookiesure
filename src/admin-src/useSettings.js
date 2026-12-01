import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

/**
 * Settings that save as soon as they change (switches, selects). Returns [ values, save, status ].
 */
export default function useSettings( initial ) {
	const [ values, setValues ] = useState( initial );
	const [ status, setStatus ] = useState( '' );

	const save = async ( patch ) => {
		const before = values;
		setValues( { ...values, ...patch } );
		setStatus( __( 'Saving…', 'cookiesure' ) );
		try {
			const saved = await apiFetch( { path: '/cookiesure/v1/settings', method: 'POST', data: patch } );
			setValues( saved );
			window.cookiesureAdmin.settings = saved;
			setStatus( __( 'Saved.', 'cookiesure' ) );
		} catch ( e ) {
			setValues( before );
			setStatus( __( 'Could not save. Please try again.', 'cookiesure' ) );
		}
	};

	return [ values, save, status ];
}
