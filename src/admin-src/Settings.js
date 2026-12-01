import { __ } from '@wordpress/i18n';
import { useRef, useState } from '@wordpress/element';
import Toggle from './Toggle';
import useSettings from './useSettings';
import ProSlot from './ProSlot';

const REGIONS = [
	[ 'eu', __( 'EU, EEA, United Kingdom and Switzerland', 'cookiesure' ), __( 'GDPR: visitors must agree before cookies', 'cookiesure' ) ],
	[ 'us', __( 'United States', 'cookiesure' ), __( 'Global Privacy Control is always respected', 'cookiesure' ) ],
	[ 'rest', __( 'Rest of the world', 'cookiesure' ), __( 'Safest default: ask first', 'cookiesure' ) ],
];

const RULES = [
	[ 'optin', __( 'Ask first (opt-in)', 'cookiesure' ) ],
	[ 'optout', __( 'Allow, offer opt-out', 'cookiesure' ) ],
	[ 'none', __( 'No banner', 'cookiesure' ) ],
];

export default function Settings( { initial } ) {
	const [ values, save, status ] = useSettings( initial );
	const regions = values.regions || {};
	const fileRef = useRef( null );
	const [ note, setNote ] = useState( null );

	// Export: the saved settings as a JSON file, built in the browser.
	const exportFile = () => {
		const body = JSON.stringify( { plugin: 'cookiesure', version: window.cookiesureAdmin.version, settings: values }, null, 2 );
		const a = document.createElement( 'a' );
		a.href = URL.createObjectURL( new Blob( [ body ], { type: 'application/json' } ) );
		a.download = 'cookiesure-settings-' + new Date().toISOString().slice( 0, 10 ) + '.json';
		document.body.appendChild( a );
		a.click();
		a.remove();
		URL.revokeObjectURL( a.href );
	};

	// Import: the server sanitizes every value and drops unknown keys.
	const importFile = async ( e ) => {
		const file = e.target.files[ 0 ];
		e.target.value = '';
		if ( ! file ) {
			return;
		}
		let data = null;
		try {
			data = file.size < 200000 ? JSON.parse( await file.text() ) : null;
		} catch ( err ) {
			data = null;
		}
		if ( ! data || data.plugin !== 'cookiesure' || typeof data.settings !== 'object' ) {
			setNote( { ok: false, text: __( 'This is not a CookieSure settings file.', 'cookiesure' ) } );
			return;
		}
		await save( data.settings );
		setNote( { ok: true, text: __( 'Settings imported.', 'cookiesure' ) } );
	};

	const rerunSetup = async () => {
		await save( { setup_done: false } );
		const health = ( window.cookiesureAdmin.tabs || [] ).find( ( t ) => t.id === 'health' );
		window.location.href = health ? health.url : window.location.href;
	};

	return (
		<>
			<section className="cs-card cs-stack-wide">
				<div>
					<h2 className="cs-h2">{ __( 'Who sees the banner', 'cookiesure' ) }</h2>
					<p className="cs-muted cs-small">{ __( "The banner follows the rules of the visitor's country. Works with page caching.", 'cookiesure' ) }</p>
				</div>
				<div className="cs-switch-list">
					{ REGIONS.map( ( [ id, label, help ] ) => (
						<div key={ id } className="cs-toggle-row">
							<span className="cs-toggle-text">
								<span className="cs-toggle-label" id={ 'cs-region-' + id }>{ label }</span>
								<span className="cs-hint">{ help }</span>
							</span>
							<select className="cs-select" aria-labelledby={ 'cs-region-' + id } value={ regions[ id ] } onChange={ ( e ) => save( { regions: { ...regions, [ id ]: e.target.value } } ) }>
								{ RULES.map( ( [ rule, ruleLabel ] ) => (
									<option key={ rule } value={ rule }>{ ruleLabel }</option>
								) ) }
							</select>
						</div>
					) ) }
				</div>
			</section>

			<section className="cs-card cs-stack-wide">
				<h2 className="cs-h2">{ __( 'Connections', 'cookiesure' ) }</h2>
				<div className="cs-switch-list">
					<Toggle label={ __( 'Google Consent Mode v2', 'cookiesure' ) } help={ __( 'Tells Google tags what the visitor chose', 'cookiesure' ) } checked={ !! values.gcm } onChange={ ( on ) => save( { gcm: on } ) } />
					<Toggle label={ __( 'WP Consent API', 'cookiesure' ) } help={ __( 'Lets other plugins read the choice', 'cookiesure' ) } checked={ !! values.wp_consent_api } onChange={ ( on ) => save( { wp_consent_api: on } ) } />
					<Toggle label={ __( 'Floating privacy button', 'cookiesure' ) } help={ __( 'Lets visitors change their mind any time', 'cookiesure' ) } checked={ !! values.float_button } onChange={ ( on ) => save( { float_button: on } ) } />
				</div>
			</section>

			<section className="cs-card cs-stack-wide">
				<h2 className="cs-h2">{ __( 'Data', 'cookiesure' ) }</h2>
				<Toggle
					label={ __( 'Count visitors without cookies', 'cookiesure' ) }
					help={ __( 'Page views, visitors, top pages and sources. No cookies, no IP addresses stored.', 'cookiesure' ) }
					checked={ !! values.stats_on }
					onChange={ ( on ) => save( { stats_on: on } ) }
				/>
				<Toggle
					label={ __( 'Remove all CookieSure data when the plugin is deleted', 'cookiesure' ) }
					help={ __( 'Off by default, because the consent log is your proof.', 'cookiesure' ) }
					checked={ !! values.remove_on_uninstall }
					onChange={ ( on ) => save( { remove_on_uninstall: on } ) }
				/>
			</section>

			<section className="cs-card cs-stack-wide">
				<h2 className="cs-h2">{ __( 'Backup and setup', 'cookiesure' ) }</h2>
				<p className="cs-muted">{ __( 'Move your CookieSure settings to another site, or run the first setup again.', 'cookiesure' ) }</p>
				<div className="cs-row">
					<button type="button" className="cs-btn" onClick={ exportFile }>{ __( 'Export settings', 'cookiesure' ) }</button>
					<button type="button" className="cs-btn cs-btn--soft" onClick={ () => fileRef.current.click() }>{ __( 'Import settings', 'cookiesure' ) }</button>
					<input ref={ fileRef } type="file" accept="application/json,.json" hidden onChange={ importFile } aria-label={ __( 'Settings file', 'cookiesure' ) } />
					<button type="button" className="cs-btn cs-btn--quiet" onClick={ rerunSetup }>{ __( 'Run setup again', 'cookiesure' ) }</button>
				</div>
				{ note && <p role="status" className={ 'cs-note ' + ( note.ok ? 'is-ok' : 'is-warn' ) }>{ note.text }</p> }
			</section>
			<ProSlot name="settings" />
			{ status && <p className="cs-muted cs-small" role="status">{ status }</p> }
		</>
	);
}
