import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import runScan from './runScan';

const ICONS = {
	fonts: 'M3 19 8 5h1l5 14M5 14h7M16 12h4M18 10v9',
	embed: 'M6 5h12a3 3 0 0 1 3 3v8a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3zM10 9l5 3-5 3z',
	gravatar: 'M8 8a4 4 0 1 0 8 0a4 4 0 1 0-8 0M4 21a8 8 0 0 1 16 0',
	emoji: 'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M3 12h18M12 3c3 3.2 3 14.8 0 18M12 3c-3 3.2-3 14.8 0 18',
	tracker: 'M5 20v-6M12 20V5M19 20v-10',
	unknown:
		'M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01',
};

function Icon( { d, color = 'currentColor', size = 22, width = 1.75 } ) {
	return (
		<svg
			width={ size }
			height={ size }
			viewBox="0 0 24 24"
			fill="none"
			stroke={ color }
			strokeWidth={ width }
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
		>
			<path d={ d } />
		</svg>
	);
}

function iconFor( id ) {
	return ICONS[ id.split( '-' )[ 0 ] ] || ICONS.unknown;
}

export default function Health( { tabs, proUrl, pro } ) {
	const [ report, setReport ] = useState( null );
	const [ progress, setProgress ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const stopped = useRef( false );
	const url = ( id ) => ( tabs.find( ( t ) => t.id === id ) || {} ).url;

	const load = () =>
		apiFetch( { path: '/cookiesure/v1/health' } )
			.then( setReport )
			.catch( () =>
				setError(
					__( 'Could not load the health report.', 'cookiesure' )
				)
			);

	const [ week, setWeek ] = useState( null );

	useEffect( () => {
		load();
		apiFetch( { path: '/cookiesure/v1/stats?days=7' } )
			.then( setWeek )
			.catch( () => setWeek( null ) );
	}, [] );

	const scan = async () => {
		stopped.current = false;
		setError( '' );
		setProgress( { done: 0, total: 0, url: '' } );
		try {
			await runScan( {
				onProgress: setProgress,
				isStopped: () => stopped.current,
			} );
			await load();
		} catch ( e ) {
			setError(
				__(
					'The scan stopped because of an error. Please try again.',
					'cookiesure'
				)
			);
		}
		setProgress( null );
	};

	const fix = async ( id ) => {
		setBusy( id );
		setError( '' );
		try {
			setReport(
				await apiFetch( {
					path: '/cookiesure/v1/health/fix',
					method: 'POST',
					data: { id },
				} )
			);
		} catch ( e ) {
			setError(
				__( 'That fix did not work. Please try again.', 'cookiesure' )
			);
		}
		setBusy( '' );
	};

	if ( ! report ) {
		return (
			<section className="cs-card">
				<p className="cs-muted">
					{ error || __( 'Loading…', 'cookiesure' ) }
				</p>
			</section>
		);
	}

	const running = !! progress;
	const total = report.todo.length + report.fine.length;
	const done = report.fine.length;

	return (
		<>
			<div className="cs-toolbar">
				<p className="cs-muted cs-grow">
					{ report.scanned
						? sprintf(
								/* translators: 1: date and time, 2: number of pages. */
								__(
									'Last scan: %1$s · %2$d pages checked',
									'cookiesure'
								),
								new Date( report.time * 1000 ).toLocaleString(),
								report.pages
						  )
						: __(
								'Scan your site to see what to fix.',
								'cookiesure'
						  ) }
				</p>
				{ report.scanned && ! running && (
					<a
						className="cs-btn cs-btn--quiet cs-btn--link"
						href={ url( 'scan' ) }
					>
						{ __( 'See scan details', 'cookiesure' ) }
					</a>
				) }
				{ running ? (
					<button
						type="button"
						className="cs-btn cs-btn--quiet"
						onClick={ () => ( stopped.current = true ) }
					>
						{ __( 'Stop', 'cookiesure' ) }
					</button>
				) : (
					<button
						type="button"
						className="cs-btn cs-btn--icon"
						onClick={ scan }
						disabled={ !! busy }
					>
						<Icon
							d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"
							size={ 18 }
							width={ 2 }
						/>
						{ report.scanned
							? __( 'Scan again', 'cookiesure' )
							: __( 'Start scan', 'cookiesure' ) }
					</button>
				) }
			</div>

			{ error && (
				<div className="cs-alert" role="alert">
					{ error }
				</div>
			) }

			{ running && (
				<section className="cs-card cs-progress" aria-live="polite">
					<strong>
						{ progress.total
							? sprintf(
									/* translators: 1: current page number, 2: total pages. */
									__(
										'Scanning page %1$d of %2$d',
										'cookiesure'
									),
									Math.min(
										progress.done + 1,
										progress.total
									),
									progress.total
							  )
							: __( 'Finding your pages…', 'cookiesure' ) }
					</strong>
					<div
						className="cs-bar"
						role="progressbar"
						aria-valuemin={ 0 }
						aria-valuemax={ progress.total || 1 }
						aria-valuenow={ progress.done }
					>
						<span
							style={ {
								width:
									( progress.total
										? ( progress.done / progress.total ) *
										  100
										: 0 ) + '%',
							} }
						/>
					</div>
					<span className="cs-muted cs-small">{ progress.url }</span>
				</section>
			) }

			{ ! report.scanned && ! running && (
				<section className="cs-card cs-stack">
					<h2 className="cs-h2">
						{ __( "Let's check your site", 'cookiesure' ) }
					</h2>
					<p className="cs-muted">
						{ __(
							'CookieSure opens up to 50 of your pages, lists what they load from other companies, and tells you what to fix and whether you need a banner at all. It runs in your browser and on your server; nothing is sent to us.',
							'cookiesure'
						) }
					</p>
				</section>
			) }

			{ report.scanned && ! running && (
				<>
					<div className="cs-cards">
						<section className="cs-card cs-mini">
							<span className="cs-eyebrow">
								{ __( 'Do you need a banner?', 'cookiesure' ) }
							</span>
							{ report.trackers.length ? (
								<>
									<span className="cs-big">
										{ sprintf(
											/* translators: %d: number of services. */
											_n(
												'Yes, for %d service',
												'Yes, for %d services',
												report.trackers.length,
												'cookiesure'
											),
											report.trackers.length
										) }
									</span>
									<div className="cs-chips">
										{ report.trackers.map( ( t ) => (
											<span
												key={ t }
												className="cs-pill cs-pill--risk"
											>
												{ t }
											</span>
										) ) }
									</div>
									<p className="cs-muted cs-small">
										{ report.banner_on
											? __(
													'Your banner is on: they wait until visitors say yes.',
													'cookiesure'
											  )
											: __(
													'They set cookies for statistics or ads, so visitors in the EU must say yes first.',
													'cookiesure'
											  ) }
									</p>
									<a
										className="cs-strong-link"
										href={ url( 'banner' ) }
									>
										{ __(
											'Banner settings',
											'cookiesure'
										) }
									</a>
								</>
							) : (
								<>
									<span className="cs-big">
										{ __( 'No', 'cookiesure' ) }
									</span>
									<p className="cs-muted cs-small">
										{ __(
											'Nothing on your scanned pages needs consent once the fixes are on.',
											'cookiesure'
										) }
									</p>
								</>
							) }
						</section>

						<section className="cs-card cs-mini">
							<span className="cs-eyebrow">
								{ __( 'Fixes', 'cookiesure' ) }
							</span>
							<span className="cs-big">
								{ report.todo.length
									? sprintf(
											/* translators: %d: number of things to fix. */
											_n(
												'%d thing to fix',
												'%d things to fix',
												report.todo.length,
												'cookiesure'
											),
											report.todo.length
									  )
									: __( 'All fixed', 'cookiesure' ) }
							</span>
							<div
								className="cs-bar cs-bar--okay"
								role="img"
								aria-label={ sprintf(
									/* translators: 1: things fine, 2: total things. */
									__( '%1$d of %2$d fine', 'cookiesure' ),
									done,
									total
								) }
							>
								<span
									style={ {
										width:
											( total
												? ( done / total ) * 100
												: 100 ) + '%',
									} }
								/>
							</div>
							<p className="cs-muted cs-small">
								{ sprintf(
									/* translators: 1: things fine, 2: total things. */
									__(
										'%1$d of %2$d already fine.',
										'cookiesure'
									),
									done,
									total
								) }
							</p>
							{ report.todo.length > 0 && (
								<a className="cs-strong-link" href="#cs-to-fix">
									{ __( 'Go to the list', 'cookiesure' ) }
								</a>
							) }
						</section>

						<section className="cs-card cs-mini">
							<span className="cs-eyebrow">
								{ __( 'Visitors this week', 'cookiesure' ) }
							</span>
							<span className="cs-big">
								{ week && week.on
									? Number( week.visitors ).toLocaleString()
									: '—' }
							</span>
							<p className="cs-muted cs-small">
								{ week && week.on
									? sprintf(
											/* translators: %s: number of page views. */ __(
												'%s page views, counted without cookies.',
												'cookiesure'
											),
											Number(
												week.views
											).toLocaleString()
									  )
									: __(
											'Stats are off. Turn them on under Settings.',
											'cookiesure'
									  ) }
							</p>
							<a
								className="cs-strong-link"
								href={ url(
									week && week.on ? 'stats' : 'settings'
								) }
							>
								{ week && week.on
									? __( 'Open stats', 'cookiesure' )
									: __( 'Settings', 'cookiesure' ) }
							</a>
						</section>
					</div>

					{ report.todo.length > 0 && (
						<section className="cs-card" id="cs-to-fix">
							<div className="cs-list-head">
								<h2 className="cs-h2">
									{ __( 'To fix', 'cookiesure' ) }
								</h2>
								{ report.fixable > 1 && (
									<button
										type="button"
										className="cs-btn"
										onClick={ () => fix( 'all' ) }
										disabled={ !! busy }
									>
										{ busy === 'all'
											? __( 'Fixing…', 'cookiesure' )
											: sprintf(
													/* translators: %d: number of fixes. */
													__(
														'Fix all %d',
														'cookiesure'
													),
													report.fixable
											  ) }
									</button>
								) }
							</div>
							{ report.todo.map( ( t ) => (
								<div key={ t.id } className="cs-item">
									<span className="cs-item-icon">
										<Icon d={ iconFor( t.id ) } />
									</span>
									<span className="cs-item-text">
										<strong>{ t.title }</strong>
										<span className="cs-muted cs-small">
											{ t.detail }
										</span>
									</span>
									<span
										className={
											'cs-pill cs-pill--' + t.tone
										}
									>
										{ t.tone === 'risk'
											? __( 'Risk', 'cookiesure' )
											: __( 'Check', 'cookiesure' ) }
									</span>
									{ t.action === 'fix' && (
										<button
											type="button"
											className="cs-btn cs-btn--soft"
											onClick={ () => fix( t.id ) }
											disabled={ !! busy }
										>
											{ busy === t.id || busy === 'all'
												? __( 'Fixing…', 'cookiesure' )
												: t.label }
										</button>
									) }
									{ t.action !== 'fix' && (
										<a
											className="cs-btn cs-btn--soft cs-btn--link"
											href={ url(
												t.action === 'banner'
													? 'banner'
													: 'scan'
											) }
										>
											{ t.label }
										</a>
									) }
								</div>
							) ) }
						</section>
					) }

					{ report.fine.length > 0 && (
						<section className="cs-card">
							<h2 className="cs-h2">
								{ __( 'Already fine', 'cookiesure' ) }
							</h2>
							{ report.fine.map( ( f ) => (
								<div key={ f.id } className="cs-fine">
									<Icon
										d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0-18 0M8.5 12l2.5 2.5 4.5-5"
										color="#187A4E"
										width={ 2 }
									/>
									<span>{ f.title }</span>
								</div>
							) ) }
						</section>
					) }

					{ ! pro && (
						<div className="cs-teaser">
							<Icon
								d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"
								color="#3557E8"
								size={ 26 }
							/>
							<p>
								{ __(
									'Plugin updates can add new trackers. CookieSure Watch checks every week and emails you if something new appears.',
									'cookiesure'
								) }
							</p>
							<a
								className="cs-strong-link"
								href={ proUrl }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __( 'That is in Pro', 'cookiesure' ) }
							</a>
						</div>
					) }
				</>
			) }
		</>
	);
}
