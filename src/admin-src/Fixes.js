import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import Toggle from './Toggle';
import ProSlot from './ProSlot';

const MODES = [
	[ 'host', __( 'Host on my site', 'cookiesure' ), __( 'Same look, no request to Google', 'cookiesure' ) ],
	[ 'remove', __( 'Remove them', 'cookiesure' ), __( 'Your theme falls back to its other fonts', 'cookiesure' ) ],
	[ 'leave', __( 'Leave as is', 'cookiesure' ), __( 'Visitors keep connecting to Google', 'cookiesure' ) ],
];

function FontIcon() {
	return (
		<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
			<path d="M3 19 8 5h1l5 14M5 14h7M16 12h4M18 10v9" />
		</svg>
	);
}

function size( bytes ) {
	return bytes >= 1024 * 1024 ? ( bytes / 1048576 ).toFixed( 1 ) + ' MB' : Math.max( 1, Math.round( bytes / 1024 ) ) + ' KB';
}

function FontStatus( { mode } ) {
	if ( mode === 'host' ) {
		return <span className="cs-pill cs-pill--okay">{ __( 'Served from your site', 'cookiesure' ) }</span>;
	}
	if ( mode === 'remove' ) {
		return <span className="cs-pill cs-pill--okay">{ __( 'Removed', 'cookiesure' ) }</span>;
	}
	return <span className="cs-pill cs-pill--risk">{ __( 'Loads from Google', 'cookiesure' ) }</span>;
}

function FontsSection() {
	const [ state, setState ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ report, setReport ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/cookiesure/v1/fonts' } ).then( setState ).catch( () => setError( __( 'Could not load the font settings.', 'cookiesure' ) ) );
	}, [] );

	const apply = async ( mode ) => {
		setBusy( mode );
		setError( '' );
		setReport( null );
		try {
			const res = await apiFetch( { path: '/cookiesure/v1/fonts', method: 'POST', data: { mode } } );
			setState( res );
			setReport( res.report );
		} catch ( e ) {
			setError( __( 'That did not work. Please try again.', 'cookiesure' ) );
		}
		setBusy( '' );
	};

	if ( ! state ) {
		return <section className="cs-card"><p className="cs-muted">{ error || __( 'Loading…', 'cookiesure' ) }</p></section>;
	}

	return (
		<section className="cs-card cs-stack-wide">
			<div className="cs-section-head">
				<span className="cs-icon"><FontIcon /></span>
				<h2 className="cs-h2">{ __( 'Google Fonts', 'cookiesure' ) }</h2>
			</div>

			<fieldset className="cs-choices" disabled={ !! busy }>
				<legend className="cs-label">{ __( 'What should CookieSure do with them?', 'cookiesure' ) }</legend>
				{ MODES.map( ( [ id, label, help ] ) => (
					<label key={ id } className={ 'cs-choice' + ( state.mode === id ? ' is-on' : '' ) }>
						<input type="radio" name="cs-fonts-mode" value={ id } checked={ state.mode === id } onChange={ () => apply( id ) } />
						<span>
							<span className="cs-choice-title">{ label }</span>
							<span className="cs-hint">{ help }</span>
						</span>
					</label>
				) ) }
			</fieldset>

			{ busy === 'host' && (
				<p className="cs-working" role="status">{ __( 'Finding the fonts your pages use and saving them on your site. This can take up to a minute…', 'cookiesure' ) }</p>
			) }
			{ busy && busy !== 'host' && <p className="cs-working" role="status">{ __( 'Saving…', 'cookiesure' ) }</p> }
			{ error && <div className="cs-alert" role="alert">{ error }</div> }
			{ report && ! busy && state.mode === 'host' && (
				<p className="cs-muted" role="status">
					{ report.found
						? sprintf(
								/* translators: %d: number of Google Fonts stylesheets. */
								_n( 'Found %d Google Fonts stylesheet and saved it on your site.', 'Found %d Google Fonts stylesheets and saved them on your site.', report.found, 'cookiesure' ),
								report.found
						  )
						: __( 'No Google Fonts found on your pages. Nothing to do.', 'cookiesure' ) }
					{ report.errors.length > 0 && ' ' + __( 'Some could not be saved:', 'cookiesure' ) + ' ' + report.errors.join( ' ' ) }
				</p>
			) }

			{ state.fonts.length > 0 ? (
				<div className="cs-table-wrap">
					<table className="cs-table">
						<thead>
							<tr>
								<th>{ __( 'Fonts', 'cookiesure' ) }</th>
								<th>{ __( 'Files', 'cookiesure' ) }</th>
								<th>{ __( 'Size', 'cookiesure' ) }</th>
								<th>{ __( 'Status', 'cookiesure' ) }</th>
							</tr>
						</thead>
						<tbody>
							{ state.fonts.map( ( f ) => (
								<tr key={ f.key }>
									<td><strong>{ f.families.join( ', ' ) }</strong></td>
									<td>{ f.files }</td>
									<td>{ size( f.bytes ) }</td>
									<td><FontStatus mode={ state.mode } /></td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) : (
				state.mode !== 'host' && <p className="cs-muted">{ __( 'Choose "Host on my site" and CookieSure finds the Google Fonts your pages use.', 'cookiesure' ) }</p>
			) }

			{ state.mode === 'host' && (
				<div className="cs-row">
					<button type="button" className="cs-btn cs-btn--quiet" onClick={ () => apply( 'host' ) } disabled={ !! busy }>
						{ __( 'Check pages again', 'cookiesure' ) }
					</button>
					{ state.pending > 0 && (
						<span className="cs-muted cs-small">
							{ sprintf(
								/* translators: %d: number of fonts waiting to be downloaded. */
								_n( '%d new font is being downloaded in the background.', '%d new fonts are being downloaded in the background.', state.pending, 'cookiesure' ),
								state.pending
							) }
						</span>
					) }
				</div>
			) }
		</section>
	);
}

const EMBEDS = [
	[ 'youtube', 'YouTube' ],
	[ 'vimeo', 'Vimeo' ],
	[ 'maps', 'Google Maps' ],
	[ 'spotify', 'Spotify' ],
	[ 'soundcloud', 'SoundCloud' ],
	[ 'x', __( 'X (Twitter) posts', 'cookiesure' ) ],
	[ 'instagram', __( 'Instagram posts', 'cookiesure' ) ],
	[ 'tiktok', __( 'TikTok videos', 'cookiesure' ) ],
];

function foundText( state, id ) {
	if ( state.embeds.includes( id ) && ( state.held || [] ).includes( id ) ) {
		return __( 'Held back on your pages until a visitor clicks', 'cookiesure' );
	}
	if ( ! state.scanned ) {
		return __( 'Run a scan to see where it is used', 'cookiesure' );
	}
	const n = state.found[ id ];
	return n
		? sprintf(
				/* translators: %d: number of pages. */
				_n( 'Found on %d page', 'Found on %d pages', n, 'cookiesure' ),
				n
		  )
		: __( 'Not found in the last scan', 'cookiesure' );
}

function EmbedPreview() {
	return (
		<div className="cs-embed-preview" aria-hidden="true">
			<span className="cs-embed-play">
				<svg width="22" height="22" viewBox="0 0 24 24" fill="#fff"><path d="M8 5v14l11-7z" /></svg>
			</span>
			<span>{ __( 'This video is from YouTube. Playing it lets Google set cookies.', 'cookiesure' ) }</span>
			<span className="cs-embed-btns">
				<span className="cs-embed-btn">{ __( 'Play video', 'cookiesure' ) }</span>
				<span className="cs-embed-btn cs-embed-btn--ghost">{ __( 'Always allow YouTube', 'cookiesure' ) }</span>
			</span>
		</div>
	);
}

function SwitchSections() {
	const [ state, setState ] = useState( null );
	const [ status, setStatus ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/cookiesure/v1/fixes' } ).then( setState ).catch( () => setStatus( __( 'Could not load these settings.', 'cookiesure' ) ) );
	}, [] );

	const save = async ( patch ) => {
		const before = state;
		setState( { ...state, ...patch } );
		setStatus( __( 'Saving…', 'cookiesure' ) );
		try {
			setState( await apiFetch( { path: '/cookiesure/v1/fixes', method: 'POST', data: patch } ) );
			setStatus( __( 'Saved. Page caches were cleared.', 'cookiesure' ) );
		} catch ( e ) {
			setState( before );
			setStatus( __( 'Could not save. Please try again.', 'cookiesure' ) );
		}
	};

	if ( ! state ) {
		return <section className="cs-card"><p className="cs-muted">{ status || __( 'Loading…', 'cookiesure' ) }</p></section>;
	}

	const toggleEmbed = ( id, on ) => save( { embeds: on ? [ ...state.embeds, id ] : state.embeds.filter( ( e ) => e !== id ) } );

	return (
		<>
			<section className="cs-card cs-stack-wide">
				<div className="cs-section-head">
					<span className="cs-icon">
						<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
							<path d="M6 5h12a3 3 0 0 1 3 3v8a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3zM10 9l5 3-5 3z" />
						</svg>
					</span>
					<h2 className="cs-h2">{ __( 'Click-to-load embeds', 'cookiesure' ) }</h2>
				</div>
				<div className="cs-split">
					<div className="cs-switch-list">
						{ EMBEDS.map( ( [ id, label ] ) => (
							<Toggle key={ id } label={ label } help={ foundText( state, id ) } checked={ state.embeds.includes( id ) } onChange={ ( on ) => toggleEmbed( id, on ) } />
						) ) }
					</div>
					<div className="cs-preview-col">
						<span className="cs-label">{ __( 'What visitors see instead of the video', 'cookiesure' ) }</span>
						<EmbedPreview />
						<span className="cs-muted cs-small">{ __( 'The thumbnail is saved on your site, so nothing loads from YouTube before the click.', 'cookiesure' ) }</span>
					</div>
				</div>
			</section>

			<section className="cs-card cs-stack-wide">
				<h2 className="cs-h2">{ __( 'Hidden calls to other servers', 'cookiesure' ) }</h2>
				<div className="cs-switch-list">
					<Toggle
						label={ __( 'Gravatar avatars', 'cookiesure' ) }
						help={ __( 'Comment avatars load from gravatar.com. CookieSure shows a local avatar instead.', 'cookiesure' ) + ' ' + foundText( state, 'gravatar' ) }
						checked={ state.gravatar_off }
						onChange={ ( on ) => save( { gravatar_off: on } ) }
					/>
					<Toggle
						label={ __( 'WordPress emoji script', 'cookiesure' ) }
						help={ __( 'Loads emoji images from s.w.org. Browsers show emoji on their own.', 'cookiesure' ) + ' ' + foundText( state, 'emoji' ) }
						checked={ state.emoji_off }
						onChange={ ( on ) => save( { emoji_off: on } ) }
					/>
					<Toggle
						label={ __( 'DNS prefetch to s.w.org', 'cookiesure' ) }
						help={ __( 'Tells the browser to contact WordPress.org early, on every page.', 'cookiesure' ) }
						checked={ state.prefetch_off }
						onChange={ ( on ) => save( { prefetch_off: on } ) }
					/>
				</div>
			</section>
			{ status && <p className="cs-muted cs-small" role="status">{ status }</p> }
		</>
	);
}

export default function Fixes() {
	return (
		<>
			<p className="cs-muted">{ __( 'Each fix removes a reason for a cookie banner. Turn any of them off at any time.', 'cookiesure' ) }</p>
			<FontsSection />
			<SwitchSections />
			<ProSlot name="fixes" />
		</>
	);
}
