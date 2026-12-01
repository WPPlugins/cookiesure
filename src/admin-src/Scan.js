import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import runScan from './runScan';
import ProSlot from './ProSlot';

export const TYPE = {
	statistics: __( 'Statistics', 'cookiesure' ),
	marketing: __( 'Marketing', 'cookiesure' ),
	media: __( 'Embed', 'cookiesure' ),
	fonts: __( 'Fonts', 'cookiesure' ),
	leftover: __( 'Leftover', 'cookiesure' ),
	necessary: __( 'Necessary', 'cookiesure' ),
	cdn: __( 'Code CDN', 'cookiesure' ),
	unknown: __( 'Unknown', 'cookiesure' ),
};

const STATUS = {
	'needs-consent': [ 'risk', __( 'Needs consent', 'cookiesure' ) ],
	fixable: [ 'check', __( 'Can be fixed', 'cookiesure' ) ],
	fine: [ 'okay', __( 'Fine', 'cookiesure' ) ],
};

const FILTERS = [
	[ 'all', __( 'All', 'cookiesure' ) ],
	[ 'fonts', __( 'Fonts', 'cookiesure' ) ],
	[ 'media', __( 'Embeds', 'cookiesure' ) ],
	[ 'trackers', __( 'Trackers', 'cookiesure' ) ],
	[ 'cookies', __( 'Cookies', 'cookiesure' ) ],
];

function Chip( { tone, children } ) {
	return <span className={ 'cs-pill cs-pill--' + tone }>{ children }</span>;
}

/**
 * The admin's answer for a cookie or service the library does not know: needed by the site, or not relevant.
 *
 * @param {Object}   props
 * @param {string}   props.label  What is being marked (for screen readers).
 * @param {string}   props.marked Current mark: '', 'necessary' or 'ignore'.
 * @param {Function} props.onMark Called with the new mark.
 * @param {boolean}  props.busy   A save is running.
 */
function MarkActions( { label, marked, onMark, busy } ) {
	if ( marked ) {
		return (
			<span className="cs-mark">
				<Chip tone={ marked === 'necessary' ? 'okay' : 'plain' }>
					{ marked === 'necessary'
						? __( 'Marked necessary', 'cookiesure' )
						: __( 'Ignored', 'cookiesure' ) }
				</Chip>
				<button
					type="button"
					className="cs-btn cs-btn--quiet cs-btn--xs"
					disabled={ busy }
					onClick={ () => onMark( '' ) }
					/* translators: %s: cookie name or web address. */
					aria-label={ sprintf( __( 'Undo the mark for %s', 'cookiesure' ), label ) }
				>
					{ __( 'Undo', 'cookiesure' ) }
				</button>
			</span>
		);
	}
	return (
		<span className="cs-mark">
			<button
				type="button"
				className="cs-btn cs-btn--quiet cs-btn--xs"
				disabled={ busy }
				onClick={ () => onMark( 'necessary' ) }
				/* translators: %s: cookie name or web address. */
				aria-label={ sprintf( __( 'Mark %s as necessary for the site', 'cookiesure' ), label ) }
			>
				{ __( 'Necessary', 'cookiesure' ) }
			</button>
			<button
				type="button"
				className="cs-btn cs-btn--quiet cs-btn--xs"
				disabled={ busy }
				onClick={ () => onMark( 'ignore' ) }
				/* translators: %s: cookie name or web address. */
				aria-label={ sprintf( __( 'Ignore %s', 'cookiesure' ), label ) }
			>
				{ __( 'Ignore', 'cookiesure' ) }
			</button>
		</span>
	);
}

function Pages( { pages } ) {
	if ( pages.length > 3 ) {
		/* translators: %d: number of pages. */
		return sprintf(
			_n( '%d page', '%d pages', pages.length, 'cookiesure' ),
			pages.length
		);
	}
	return pages.join( ', ' );
}

function Verdict( { verdict } ) {
	return (
		<section className="cs-card cs-verdict">
			<span className="cs-eyebrow">
				{ __( 'Do you need a banner?', 'cookiesure' ) }
			</span>
			{ verdict.banner ? (
				<>
					<p className="cs-big">
						{ sprintf(
							/* translators: %d: number of services. */
							_n(
								'Yes, for %d service',
								'Yes, for %d services',
								verdict.because.length,
								'cookiesure'
							),
							verdict.because.length
						) }
					</p>
					<div className="cs-chips">
						{ verdict.because.map( ( name ) => (
							<Chip key={ name } tone="risk">
								{ name }
							</Chip>
						) ) }
					</div>
					<p className="cs-muted">
						{ __(
							'These set cookies or track visitors, so visitors in the EU must say yes before they run.',
							'cookiesure'
						) }
					</p>
				</>
			) : (
				<>
					<p className="cs-big">
						{ __( 'No, not right now', 'cookiesure' ) }
					</p>
					<p className="cs-muted">
						{ __(
							'Nothing found on the scanned pages needs consent.',
							'cookiesure'
						) }
					</p>
				</>
			) }
			{ verdict.fixable.length > 0 && (
				<p className="cs-muted">
					<strong>
						{ __(
							'CookieSure can fix these without a banner:',
							'cookiesure'
						) }
					</strong>{ ' ' }
					{ verdict.fixable.join( ', ' ) }
				</p>
			) }
			{ ( verdict.unknown_hosts > 0 || verdict.unknown_cookies > 0 ) && (
				<p className="cs-muted">
					{ __(
						'Some outside services or cookies are not in our library yet. Check them below.',
						'cookiesure'
					) }
				</p>
			) }
		</section>
	);
}

export default function Scan() {
	const [ result, setResult ] = useState( undefined );
	const [ progress, setProgress ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ filter, setFilter ] = useState( 'all' );
	const [ marking, setMarking ] = useState( '' );
	const stopped = useRef( false );

	const mark = ( kind, name, value ) => {
		setMarking( kind + ':' + name );
		setError( '' );
		apiFetch( { path: '/cookiesure/v1/scan/mark', method: 'POST', data: { kind, name, mark: value } } )
			.then( setResult )
			.catch( () => setError( __( 'This mark could not be saved. Please try again.', 'cookiesure' ) ) )
			.finally( () => setMarking( '' ) );
	};

	useEffect( () => {
		apiFetch( { path: '/cookiesure/v1/scan' } )
			.then( setResult )
			.catch( () => setResult( null ) );
	}, [] );

	const start = async () => {
		stopped.current = false;
		setError( '' );
		setProgress( { done: 0, total: 0, url: '' } );
		try {
			const res = await runScan( {
				onProgress: setProgress,
				isStopped: () => stopped.current,
			} );
			if ( res ) {
				setResult( res );
			}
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

	const running = !! progress;
	const trackers = [ 'statistics', 'marketing' ];
	const services = result
		? result.services.filter(
				( s ) =>
					filter === 'all' ||
					s.category === filter ||
					( filter === 'trackers' && trackers.includes( s.category ) )
		  )
		: [];
	const showServices = filter !== 'cookies';
	const showCookies = filter === 'all' || filter === 'cookies';
	const consentCookies = result
		? result.cookies.filter( ( c ) => c.consent === true ).length
		: 0;

	return (
		<>
			<div className="cs-toolbar">
				<p className="cs-muted cs-grow">
					{ result
						? sprintf(
								/* translators: 1: date and time, 2: number of pages. */
								__(
									'Last scan: %1$s · %2$d pages',
									'cookiesure'
								),
								new Date( result.time * 1000 ).toLocaleString(),
								result.pages.length
						  )
						: __(
								'What your pages load from other companies, and which cookies they set.',
								'cookiesure'
						  ) }
				</p>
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
						className="cs-btn"
						onClick={ start }
						disabled={ result === undefined }
					>
						{ result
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

			<ProSlot name="scan" result={ result } />

			{ ! running && result === null && (
				<section className="cs-card cs-stack">
					<h2 className="cs-h2">
						{ __( 'No scan yet', 'cookiesure' ) }
					</h2>
					<p className="cs-muted">
						{ __(
							'CookieSure opens up to 50 of your pages and lists every outside service and cookie. It runs in your browser and on your server; nothing is sent to us.',
							'cookiesure'
						) }
					</p>
				</section>
			) }

			{ result && ! running && (
				<>
					<Verdict verdict={ result.verdict } />

					<div className="cs-stats">
						<div className="cs-stat">
							<span className="cs-stat-n">
								{ result.pages.length }
							</span>
							<span className="cs-muted">
								{ __( 'pages scanned', 'cookiesure' ) }
							</span>
						</div>
						<div className="cs-stat">
							<span className="cs-stat-n">
								{ result.services.length }
							</span>
							<span className="cs-muted">
								{ __( 'outside services', 'cookiesure' ) }
							</span>
						</div>
						<div className="cs-stat">
							<span className="cs-stat-n">
								{ result.cookies.length }
							</span>
							<span className="cs-muted">
								{ sprintf(
									/* translators: %d: number of cookies that need consent. */
									__(
										'cookies, %d need consent',
										'cookiesure'
									),
									consentCookies
								) }
							</span>
						</div>
						<div className="cs-stat">
							<span className="cs-stat-n">
								{ result.unknown.filter( ( u ) => ! u.marked ).length }
							</span>
							<span className="cs-muted">
								{ __( 'unknown services', 'cookiesure' ) }
							</span>
						</div>
					</div>

					<div
						className="cs-filters"
						role="group"
						aria-label={ __( 'Filter results', 'cookiesure' ) }
					>
						{ FILTERS.map( ( [ id, label ] ) => (
							<button
								key={ id }
								type="button"
								className={
									'cs-filter' +
									( filter === id ? ' is-on' : '' )
								}
								aria-pressed={ filter === id }
								onClick={ () => setFilter( id ) }
							>
								{ label }
							</button>
						) ) }
					</div>

					{ showServices && (
						<section className="cs-card">
							<h2 className="cs-h2">
								{ __( 'Outside services', 'cookiesure' ) }
							</h2>
							{ services.length ? (
								<div className="cs-table-wrap">
									<table className="cs-table">
										<thead>
											<tr>
												<th>
													{ __(
														'Service',
														'cookiesure'
													) }
												</th>
												<th>
													{ __(
														'Type',
														'cookiesure'
													) }
												</th>
												<th>
													{ __(
														'Found on',
														'cookiesure'
													) }
												</th>
												<th>
													{ __(
														'Status',
														'cookiesure'
													) }
												</th>
											</tr>
										</thead>
										<tbody>
											{ services.map( ( s ) => (
												<tr key={ s.id }>
													<td>
														<strong>
															{ s.name }
														</strong>
														<span className="cs-sub">
															{ s.company }
														</span>
													</td>
													<td>
														{ TYPE[ s.category ] ||
															s.category }
													</td>
													<td>
														<Pages
															pages={ s.pages }
														/>
													</td>
													<td>
														<Chip
															tone={
																STATUS[
																	s.status
																][ 0 ]
															}
														>
															{
																STATUS[
																	s.status
																][ 1 ]
															}
														</Chip>
													</td>
												</tr>
											) ) }
										</tbody>
									</table>
								</div>
							) : (
								<p className="cs-muted">
									{ __(
										'Nothing in this group.',
										'cookiesure'
									) }
								</p>
							) }
						</section>
					) }

					{ filter === 'all' && result.unknown.length > 0 && (
						<section className="cs-card">
							<h2 className="cs-h2">
								{ __( 'Not in our library yet', 'cookiesure' ) }
							</h2>
							<p className="cs-muted">
								{ __(
									'Your pages load these. Check what they are; some may need consent. If you know one is needed for your site, or does not matter, mark it.',
									'cookiesure'
								) }
							</p>
							<div className="cs-table-wrap">
								<table className="cs-table">
									<thead>
										<tr>
											<th>
												{ __(
													'Address',
													'cookiesure'
												) }
											</th>
											<th>
												{ __(
													'Found on',
													'cookiesure'
												) }
											</th>
											<th>
												{ __(
													'Your answer',
													'cookiesure'
												) }
											</th>
										</tr>
									</thead>
									<tbody>
										{ result.unknown.map( ( u ) => (
											<tr key={ u.host }>
												<td className="cs-mono">
													{ u.host }
												</td>
												<td>
													<Pages pages={ u.pages } />
												</td>
												<td>
													<MarkActions
														label={ u.host }
														marked={ u.marked || '' }
														busy={ marking === 'host:' + u.host }
														onMark={ ( v ) => mark( 'host', u.host, v ) }
													/>
												</td>
											</tr>
										) ) }
									</tbody>
								</table>
							</div>
						</section>
					) }

					{ showCookies && (
						<section className="cs-card">
							<h2 className="cs-h2">
								{ __( 'Cookies', 'cookiesure' ) }
							</h2>
							{ result.cookies.length ? (
								<div className="cs-table-wrap">
									<table className="cs-table">
										<thead>
											<tr>
												<th>
													{ __(
														'Cookie',
														'cookiesure'
													) }
												</th>
												<th>
													{ __(
														'Set by',
														'cookiesure'
													) }
												</th>
												<th>
													{ __(
														'Category',
														'cookiesure'
													) }
												</th>
												<th>
													{ __(
														'Consent',
														'cookiesure'
													) }
												</th>
											</tr>
										</thead>
										<tbody>
											{ result.cookies.map( ( c ) => (
												<tr key={ c.name }>
													<td className="cs-mono">
														{ c.name }
														{ c.browser_only && (
															<span className="cs-sub">
																{ __(
																	'Only in your browser: no scanned page set it',
																	'cookiesure'
																) }
															</span>
														) }
													</td>
													<td>
														{ c.service || '—' }
													</td>
													<td>
														{ TYPE[ c.category ] ||
															c.category }
													</td>
													<td>
														{ c.consent ===
															true && (
															<Chip tone="risk">
																{ __(
																	'Needs consent',
																	'cookiesure'
																) }
															</Chip>
														) }
														{ c.consent ===
															false && (
															<Chip tone="okay">
																{ __(
																	'Not needed',
																	'cookiesure'
																) }
															</Chip>
														) }
														{ c.consent ===
															null && ! c.marked && ! c.browser_only && (
															<Chip tone="check">
																{ __(
																	'Check',
																	'cookiesure'
																) }
															</Chip>
														) }
														{ ( c.marked || c.category === 'unknown' ) && (
															<MarkActions
																label={ c.name }
																marked={ c.marked || '' }
																busy={ marking === 'cookie:' + c.name }
																onMark={ ( v ) => mark( 'cookie', c.name, v ) }
															/>
														) }
													</td>
												</tr>
											) ) }
										</tbody>
									</table>
								</div>
							) : (
								<p className="cs-muted">
									{ __(
										'No cookies that scripts can see were set.',
										'cookiesure'
									) }
								</p>
							) }
							<p className="cs-muted cs-small">
								{ __(
									'Cookies that outside services keep on their own domains are counted under their service.',
									'cookiesure'
								) }
							</p>
						</section>
					) }
				</>
			) }
		</>
	);
}
