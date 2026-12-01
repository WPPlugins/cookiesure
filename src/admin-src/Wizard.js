import { __, _n, sprintf } from '@wordpress/i18n';
import { useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import Toggle from './Toggle';
import runScan from './runScan';
import matchSiteDesign from './matchSite';
import { LAYOUTS } from './Banner';
import Logo from './Logo';

/** The animated CookieSure mark (Toss) on the "All set." screen. */
function DoneMark() {
	return (
		<span role="img" aria-label={ __( 'Done', 'cookiesure' ) }>
			<Logo size={ 120 } />
		</span>
	);
}

/**
 * First-run setup: Scan → Fix → Banner. Shown on the Health tab until setup_done.
 */
export default function Wizard( { home, healthUrl, onDone } ) {
	const [ step, setStep ] = useState( 1 );
	const [ progress, setProgress ] = useState( null );
	const [ report, setReport ] = useState( null );
	const [ picked, setPicked ] = useState( {} );
	const [ layout, setLayout ] = useState( 'card' );
	const [ match, setMatch ] = useState( true );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ applied, setApplied ] = useState( 0 );
	const [ bannerOn, setBannerOn ] = useState( false );
	const stopped = useRef( false );
	const headRef = useRef( null );

	const go = ( n ) => {
		setStep( n );
		setError( '' );
		// Move focus to the new step's heading for keyboard and screen reader users.
		setTimeout( () => headRef.current && headRef.current.focus(), 0 );
	};

	const fixes = report ? report.todo.filter( ( t ) => t.action === 'fix' ) : [];
	const chosen = fixes.filter( ( f ) => picked[ f.id ] !== false );
	const trackers = report ? report.trackers : [];

	const scan = async () => {
		stopped.current = false;
		setError( '' );
		setProgress( { done: 0, total: 0, url: '' } );
		try {
			await runScan( { onProgress: setProgress, isStopped: () => stopped.current } );
			setReport( await apiFetch( { path: '/cookiesure/v1/health' } ) );
			setProgress( null );
			go( 2 );
		} catch ( e ) {
			setProgress( null );
			setError( __( 'The scan stopped because of an error. Please try again.', 'cookiesure' ) );
		}
	};

	const applyFixes = async () => {
		setBusy( true );
		try {
			let last = report;
			for ( const f of chosen ) {
				last = await apiFetch( { path: '/cookiesure/v1/health/fix', method: 'POST', data: { id: f.id } } );
			}
			setReport( last );
			setApplied( chosen.length );
			go( 3 );
		} catch ( e ) {
			setError( __( 'A fix did not work. Please try again.', 'cookiesure' ) );
		}
		setBusy( false );
	};

	const finish = async ( withBanner ) => {
		setBusy( true );
		try {
			const patch = { setup_done: true };
			if ( withBanner ) {
				patch.banner_on = true;
				patch.layout = layout;
				if ( match ) {
					const r = await matchSiteDesign( home ).catch( () => null );
					if ( r && r.design ) {
						patch.design = r.design;
					}
				}
			}
			const saved = await apiFetch( { path: '/cookiesure/v1/settings', method: 'POST', data: patch } );
			window.cookiesureAdmin.settings = saved;
			setBannerOn( !! saved.banner_on );
			go( 4 );
		} catch ( e ) {
			setError( __( 'Could not save. Please try again.', 'cookiesure' ) );
		}
		setBusy( false );
	};

	const skip = async () => {
		await apiFetch( { path: '/cookiesure/v1/settings', method: 'POST', data: { setup_done: true } } ).catch( () => null );
		onDone();
	};

	const steps = [ __( 'Scan', 'cookiesure' ), __( 'Fix', 'cookiesure' ), __( 'Banner', 'cookiesure' ) ];

	return (
		<div className="cs-wizard">
			{ step < 4 && (
				<ol className="cs-wz-steps" aria-label={ __( 'Setup steps', 'cookiesure' ) }>
					{ steps.map( ( label, i ) => {
						const n = i + 1;
						const state = n === step ? ' is-current' : n < step ? ' is-done' : '';
						return (
							<li key={ label } className={ 'cs-wz-step' + state } aria-current={ n === step ? 'step' : undefined }>
								<span className="cs-wz-num" aria-hidden="true">{ n < step ? '✓' : n }</span>
								{ label }
							</li>
						);
					} ) }
				</ol>
			) }

			<section className="cs-card cs-wz-card">
				{ step === 1 && (
					<>
						<h2 className="cs-wz-title" tabIndex={ -1 } ref={ headRef }>{ __( "Let's make your site privacy-clean", 'cookiesure' ) }</h2>
						<p className="cs-muted">{ __( 'CookieSure checks what your pages load from other companies, fixes what it can, and tells you if you need a cookie banner at all. Takes about a minute.', 'cookiesure' ) }</p>
						<ul className="cs-wz-points">
							<li>{ __( 'We check up to 50 pages from your sitemap and menu.', 'cookiesure' ) }</li>
							<li>{ __( 'Nothing is sent to us. The scan runs in your browser.', 'cookiesure' ) }</li>
						</ul>
						{ progress ? (
							<div className="cs-progress" aria-live="polite">
								<strong>
									{ progress.total
										? sprintf( /* translators: 1: current page number, 2: total pages. */ __( 'Scanning page %1$d of %2$d', 'cookiesure' ), Math.min( progress.done + 1, progress.total ), progress.total )
										: __( 'Finding your pages…', 'cookiesure' ) }
								</strong>
								<div className="cs-bar" role="progressbar" aria-valuemin={ 0 } aria-valuemax={ progress.total || 1 } aria-valuenow={ progress.done }>
									<span style={ { width: ( progress.total ? ( progress.done / progress.total ) * 100 : 0 ) + '%' } } />
								</div>
								<div>
									<button type="button" className="cs-btn cs-btn--quiet" onClick={ () => ( stopped.current = true ) }>{ __( 'Stop', 'cookiesure' ) }</button>
								</div>
							</div>
						) : (
							<div className="cs-wz-actions">
								<button type="button" className="cs-btn cs-btn--quiet" onClick={ skip }>{ __( 'Skip setup', 'cookiesure' ) }</button>
								<button type="button" className="cs-btn" onClick={ scan }>{ __( 'Start scan', 'cookiesure' ) }</button>
							</div>
						) }
					</>
				) }

				{ step === 2 && report && (
					<>
						<span className="cs-wz-kicker">
							{ sprintf( /* translators: %d: number of pages scanned. */ _n( 'Scan finished · %d page', 'Scan finished · %d pages', report.pages, 'cookiesure' ), report.pages ) }
						</span>
						<h2 className="cs-wz-title" tabIndex={ -1 } ref={ headRef }>
							{ fixes.length
								? sprintf( /* translators: %d: number of fixes. */ _n( '%d thing we can fix now', '%d things we can fix now', fixes.length, 'cookiesure' ), fixes.length )
								: __( 'Nothing to fix', 'cookiesure' ) }
						</h2>
						{ fixes.length ? (
							<div className="cs-switch-list">
								{ fixes.map( ( f ) => (
									<Toggle key={ f.id } label={ f.title } help={ f.detail } checked={ picked[ f.id ] !== false } onChange={ ( on ) => setPicked( { ...picked, [ f.id ]: on } ) } />
								) ) }
							</div>
						) : (
							<p className="cs-muted">{ __( 'Fonts, videos and other outside content are already fine.', 'cookiesure' ) }</p>
						) }
						<div className="cs-wz-actions">
							<button type="button" className="cs-btn cs-btn--quiet" onClick={ () => go( 1 ) } disabled={ busy }>{ __( 'Back', 'cookiesure' ) }</button>
							<button type="button" className="cs-btn" onClick={ applyFixes } disabled={ busy }>
								{ chosen.length
									? sprintf( /* translators: %d: number of fixes. */ _n( 'Apply %d fix', 'Apply %d fixes', chosen.length, 'cookiesure' ), chosen.length )
									: __( 'Continue without fixes', 'cookiesure' ) }
							</button>
						</div>
					</>
				) }

				{ step === 3 && (
					<>
						<span className="cs-wz-kicker">{ __( 'Do you need a banner?', 'cookiesure' ) }</span>
						<h2 className="cs-wz-title" tabIndex={ -1 } ref={ headRef }>
							{ trackers.length
								? sprintf( /* translators: %d: number of services. */ _n( 'Yes, for %d service', 'Yes, for %d services', trackers.length, 'cookiesure' ), trackers.length )
								: __( 'No banner needed', 'cookiesure' ) }
						</h2>
						<p className="cs-muted">
							{ trackers.length
								? sprintf( /* translators: %s: list of services, e.g. Google Analytics, Meta Pixel. */ __( '%s set cookies for statistics or ads. EU visitors must say yes before they run. Everything else on your site is now fine without a banner.', 'cookiesure' ), trackers.join( ', ' ) )
								: __( 'Nothing on your site sets cookies that need consent. You can still turn the banner on later under Banner.', 'cookiesure' ) }
						</p>
						{ trackers.length > 0 && (
							<>
								<span className="cs-label">{ __( 'Pick a layout (you can change it later)', 'cookiesure' ) }</span>
								<div className="cs-wz-layouts">
									{ LAYOUTS.map( ( [ id, name ] ) => (
										<button key={ id } type="button" aria-pressed={ layout === id } className={ 'cs-seg-btn cs-wz-layout' + ( layout === id ? ' is-on' : '' ) } onClick={ () => setLayout( id ) }>
											<span className={ 'cs-layout-pic cs-layout-pic--' + id } aria-hidden="true"><span /></span>
											{ name }
										</button>
									) ) }
								</div>
								<Toggle label={ __( "Use my site's colours and font", 'cookiesure' ) } checked={ match } onChange={ setMatch } />
							</>
						) }
						<div className="cs-wz-actions">
							{ trackers.length > 0 ? (
								<>
									<button type="button" className="cs-btn cs-btn--quiet" onClick={ () => finish( false ) } disabled={ busy }>{ __( 'Not now', 'cookiesure' ) }</button>
									<button type="button" className="cs-btn" onClick={ () => finish( true ) } disabled={ busy }>{ busy ? __( 'Saving…', 'cookiesure' ) : __( 'Turn on banner', 'cookiesure' ) }</button>
								</>
							) : (
								<button type="button" className="cs-btn" onClick={ () => finish( false ) } disabled={ busy }>{ __( 'Finish', 'cookiesure' ) }</button>
							) }
						</div>
					</>
				) }

				{ step === 4 && (
					<div className="cs-wz-done">
						<DoneMark />
						<h2 className="cs-wz-title" tabIndex={ -1 } ref={ headRef }>{ __( 'All set.', 'cookiesure' ) }</h2>
						<p className="cs-muted">
							{ ( applied
								? sprintf( /* translators: %d: number of fixes. */ _n( '%d fix applied.', '%d fixes applied.', applied, 'cookiesure' ), applied )
								: __( 'No fixes applied.', 'cookiesure' ) ) +
								' ' +
								( bannerOn
									? __( 'Your banner is on and shows only to visitors who need it.', 'cookiesure' )
									: __( 'The banner is off; you can turn it on any time under Banner.', 'cookiesure' ) ) }
						</p>
						<a className="cs-btn cs-btn--link" href={ healthUrl }>{ __( 'Go to Privacy health', 'cookiesure' ) }</a>
						<button type="button" className="cs-btn cs-btn--quiet" onClick={ () => go( 1 ) }>{ __( 'Run setup again', 'cookiesure' ) }</button>
					</div>
				) }

				{ error && <p className="cs-note is-warn" role="alert">{ error }</p> }
			</section>
		</div>
	);
}
