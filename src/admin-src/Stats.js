import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import Toggle from './Toggle';
import useSettings from './useSettings';
import { FLAG_CODES, FLAG_COLS, FLAG_ROWS } from './flagCodes';
import ProSlot, { proPart } from './ProSlot';

const fmt = ( n ) => Number( n || 0 ).toLocaleString();
const lang = document.documentElement.lang || undefined;

/** "1m 24s" / "45s" for seconds on a page. */
function duration( s ) {
	if ( s === null || s === undefined ) {
		return '–';
	}
	return s >= 60 ? Math.floor( s / 60 ) + 'm ' + ( s % 60 ) + 's' : s + 's';
}

/** Country name in the admin language; '' = unknown, '*' = the rest. */
function countryName( code ) {
	if ( code === '*' ) {
		return __( 'Other', 'cookiesure' );
	}
	if ( ! code ) {
		return __( 'Unknown', 'cookiesure' );
	}
	try {
		return new Intl.DisplayNames( [ lang || 'en' ], { type: 'region' } ).of(
			code
		);
	} catch ( e ) {
		return code;
	}
}

/** 24x18 flag from the sprite (assets/flags.webp, 48x36 per flag); a plain dot for unknown and "Other". */
function Flag( { code } ) {
	const i = FLAG_CODES.indexOf( ( code || '' ).toLowerCase() );
	const url = window.cookiesureAdmin && window.cookiesureAdmin.flags;
	if ( i < 0 || ! url ) {
		return <span className="cs-flag is-none" aria-hidden="true" />;
	}
	const style = {
		backgroundImage: 'url(' + url + ')',
		backgroundSize: FLAG_COLS * 24 + 'px ' + FLAG_ROWS * 18 + 'px',
		backgroundPosition:
			-( i % FLAG_COLS ) * 24 +
			'px ' +
			-Math.floor( i / FLAG_COLS ) * 18 +
			'px',
	};
	return <span className="cs-flag" aria-hidden="true" style={ style } />;
}

/** Axis label for the first bucket. */
function firstLabel( data ) {
	const k = data.series.length ? data.series[ 0 ].day : '';
	if ( data.unit === 'hour' ) {
		return k;
	}
	if ( data.unit === 'month' ) {
		const [ y, m ] = k.split( '-' );
		return new Date( Number( y ), Number( m ) - 1, 1 ).toLocaleDateString(
			lang,
			{ month: 'short', year: 'numeric' }
		);
	}
	return sprintf(
		/* translators: %d: number of days. */ __(
			'%d days ago',
			'cookiesure'
		),
		data.days - 1
	);
}

/** Change against the period before: { text, good }. lowerIsBetter for bounce rate. */
function delta( cur, prev, { points = false, lowerIsBetter = false } = {} ) {
	if ( prev === null || prev === undefined || ( ! points && ! prev ) ) {
		return null;
	}
	const diff = points
		? Math.round( cur - prev )
		: Math.round( ( ( cur - prev ) / prev ) * 100 );
	const up = diff >= 0;
	const text = points
		? /* translators: %d: change in percentage points. */ sprintf(
				__( '%d points vs period before', 'cookiesure' ),
				Math.abs( diff )
		  )
		: /* translators: %d: change in percent. */ sprintf(
				__( '%d%% vs period before', 'cookiesure' ),
				Math.abs( diff )
		  );
	return {
		text: ( up ? '▲ ' : '▼ ' ) + text,
		good: diff === 0 || up !== lowerIsBetter,
	};
}

function Seg( { label, options, value, onChange, small } ) {
	return (
		<div
			className={ 'cs-period' + ( small ? ' cs-period--small' : '' ) }
			role="group"
			aria-label={ label }
		>
			{ options.map( ( [ v, text ] ) => (
				<button
					key={ v }
					type="button"
					aria-pressed={ value === v }
					className={ value === v ? 'is-on' : '' }
					onClick={ () => onChange( v ) }
				>
					{ text }
				</button>
			) ) }
		</div>
	);
}

function ShareList( { rows, name, empty } ) {
	if ( ! rows.length ) {
		return <p className="cs-muted cs-small">{ empty }</p>;
	}
	return rows.map( ( r ) => (
		<div key={ r.value } className="cs-srow">
			<span>{ name( r.value ) }</span>
			<strong>{ r.pct }%</strong>
		</div>
	) );
}

export default function Stats( { initial, proUrl } ) {
	const [ values, save ] = useSettings( initial );
	const [ days, setDays ] = useState( 7 );
	const [ metric, setMetric ] = useState( 'visitors' );
	const [ tab, setTab ] = useState( 'top' );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		setError( '' );
		apiFetch( { path: '/cookiesure/v1/stats?days=' + days } )
			.then( setData )
			.catch( () =>
				setError(
					__(
						'Could not load the stats. Please reload the page.',
						'cookiesure'
					)
				)
			);
	}, [ days ] );

	const nothing = __( 'Nothing yet.', 'cookiesure' );
	const other = ( v ) => ( v === '*' ? __( 'Other', 'cookiesure' ) : v );
	let kpis = [];
	let max = 1;
	if ( data ) {
		// No visitors in the period before (new install, or before the upgrade): nothing to compare with.
		const p = data.prev && data.prev.visitors ? data.prev : {};
		kpis = [
			[
				__( 'Visitors', 'cookiesure' ),
				fmt( data.visitors ),
				delta( data.visitors, p.visitors ),
			],
			[
				__( 'Page views', 'cookiesure' ),
				fmt( data.views ),
				delta( data.views, p.views ),
			],
			[
				__( 'Pages per visit', 'cookiesure' ),
				data.per ? data.per.toLocaleString() : '0',
				delta( data.per, p.per ),
			],
			[
				__( 'Bounce rate', 'cookiesure' ),
				data.bounce === null ? '–' : data.bounce + '%',
				data.bounce === null
					? null
					: delta( data.bounce, p.bounce, {
							points: true,
							lowerIsBetter: true,
					  } ),
			],
			[
				__( 'Online now', 'cookiesure' ),
				fmt( data.online ),
				{ text: __( 'Last 5 minutes', 'cookiesure' ), muted: true },
				true,
			],
		];
		max = Math.max(
			1,
			...data.series.map( ( d ) =>
				Math.max( d[ metric ], d[ 'prev_' + metric ] )
			)
		);
	}
	const unitTitle = {
		hour:
			metric === 'visitors'
				? __( 'Visitors per hour', 'cookiesure' )
				: __( 'Page views per hour', 'cookiesure' ),
		day:
			metric === 'visitors'
				? __( 'Visitors per day', 'cookiesure' )
				: __( 'Page views per day', 'cookiesure' ),
		month:
			metric === 'visitors'
				? __( 'Visitors per month', 'cookiesure' )
				: __( 'Page views per month', 'cookiesure' ),
	};

	return (
		<>
			<div className="cs-bar-row">
				<p className="cs-muted cs-lock">
					<svg
						width="18"
						height="18"
						viewBox="0 0 24 24"
						fill="none"
						stroke="#187A4E"
						strokeWidth="2"
						strokeLinecap="round"
						strokeLinejoin="round"
						aria-hidden="true"
					>
						<path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6zM9 12l2 2 4-4" />
					</svg>
					{ __(
						'No cookies, no IP addresses stored. No banner needed for this.',
						'cookiesure'
					) }
				</p>
				<Seg
					label={ __( 'Period', 'cookiesure' ) }
					options={ [
						[ 1, __( 'Today', 'cookiesure' ) ],
						[ 7, __( '7 days', 'cookiesure' ) ],
						[ 30, __( '30 days', 'cookiesure' ) ],
						[ 365, __( '12 months', 'cookiesure' ) ],
					] }
					value={ days }
					onChange={ setDays }
				/>
			</div>

			<ProSlot name="statsTop" days={ days } />

			{ ! values.stats_on && (
				<section className="cs-card cs-stack-wide">
					<Toggle
						label={ __(
							'Count visitors without cookies',
							'cookiesure'
						) }
						help={ __(
							'Stats are off. Turn them on to count page views and visitors. No cookies, no IP addresses.',
							'cookiesure'
						) }
						checked={ false }
						onChange={ ( on ) => save( { stats_on: on } ) }
					/>
				</section>
			) }

			{ error && (
				<p className="cs-note is-warn" role="alert">
					{ error }
				</p>
			) }

			{ data && (
				<>
					<div className="cs-kpis">
						{ kpis.map( ( [ label, value, d, live ] ) => (
							<div key={ label } className="cs-card cs-kpi">
								<span className="cs-muted">
									{ live && (
										<span
											className="cs-live"
											aria-hidden="true"
										/>
									) }
									{ label }
								</span>
								<strong>{ value }</strong>
								{ d && (
									<span
										className={
											'cs-delta' +
											( d.muted
												? ''
												: d.good
												? ' is-good'
												: ' is-bad' )
										}
									>
										{ d.text }
									</span>
								) }
							</div>
						) ) }
					</div>

					<section className="cs-card cs-stack-wide">
						<div className="cs-card-head">
							<h2 className="cs-h2">
								{ unitTitle[ data.unit ] }
							</h2>
							<Seg
								small
								label={ __( 'Chart', 'cookiesure' ) }
								options={ [
									[
										'visitors',
										__( 'Visitors', 'cookiesure' ),
									],
									[
										'views',
										__( 'Page views', 'cookiesure' ),
									],
								] }
								value={ metric }
								onChange={ setMetric }
							/>
						</div>
						<div
							className={
								'cs-chart' +
								( data.series.length > 12 ? ' is-dense' : '' )
							}
							role="img"
							aria-label={ sprintf(
								/* translators: 1: chart title, 2: total this period, 3: total the period before. */
								__(
									'%1$s: %2$s this period, %3$s the period before',
									'cookiesure'
								),
								unitTitle[ data.unit ],
								fmt(
									metric === 'visitors'
										? data.visitors
										: data.views
								),
								fmt(
									metric === 'visitors'
										? data.prev.visitors
										: data.prev.views
								)
							) }
						>
							{ data.series.map( ( d ) => (
								<span
									key={ d.day }
									className="cs-pair"
									title={
										d.day +
										': ' +
										fmt( d[ metric ] ) +
										' (' +
										fmt( d[ 'prev_' + metric ] ) +
										')'
									}
								>
									<i
										className="is-prev"
										style={ {
											height:
												Math.round(
													( d[ 'prev_' + metric ] /
														max ) *
														100
												) + '%',
										} }
									/>
									<i
										style={ {
											height:
												Math.round(
													( d[ metric ] / max ) * 100
												) + '%',
										} }
									/>
								</span>
							) ) }
						</div>
						<div className="cs-chart-axis">
							<span>{ firstLabel( data ) }</span>
							<span className="cs-legend">
								<span>
									<i aria-hidden="true" />
									{ __( 'This period', 'cookiesure' ) }
								</span>
								<span>
									<i className="is-prev" aria-hidden="true" />
									{ __( 'Period before', 'cookiesure' ) }
								</span>
							</span>
							<span>
								{ data.unit === 'hour'
									? __( 'Now', 'cookiesure' )
									: data.unit === 'month'
									? __( 'This month', 'cookiesure' )
									: __( 'Today', 'cookiesure' ) }
							</span>
						</div>
						{ ! data.visitors && (
							<p className="cs-muted cs-small">
								{ __(
									'No visitors counted yet. Visits by logged-in editors and bots are not counted.',
									'cookiesure'
								) }
							</p>
						) }
					</section>

					<div className="cs-two">
						<section className="cs-card">
							<div className="cs-card-head">
								<h2 className="cs-h2 cs-list-title">
									{ tab === 'top'
										? __( 'Top pages', 'cookiesure' )
										: __(
												'Where visits start',
												'cookiesure'
										  ) }
								</h2>
								<Seg
									small
									label={ __( 'Pages list', 'cookiesure' ) }
									options={ [
										[
											'top',
											__( 'Top pages', 'cookiesure' ),
										],
										[
											'entry',
											__( 'Entry pages', 'cookiesure' ),
										],
									] }
									value={ tab }
									onChange={ setTab }
								/>
							</div>
							{ ( tab === 'top' ? data.pages : data.entry )
								.length ? (
								<>
									<div className="cs-srow cs-srow--head">
										<span>
											{ __( 'Page', 'cookiesure' ) }
										</span>
										<span className="cs-cols">
											<span>
												{ tab === 'top'
													? __(
															'Views',
															'cookiesure'
													  )
													: __(
															'Visits',
															'cookiesure'
													  ) }
											</span>
											<span>
												{ tab === 'top'
													? __(
															'Avg. time',
															'cookiesure'
													  )
													: __(
															'Bounce',
															'cookiesure'
													  ) }
											</span>
										</span>
									</div>
									{ ( tab === 'top'
										? data.pages
										: data.entry
									).map( ( p ) => (
										<div key={ p.path } className="cs-srow">
											<span title={ p.path }>
												{ p.name }
											</span>
											<span className="cs-cols">
												<strong>{ fmt( p.n ) }</strong>
												<span className="cs-muted">
													{ tab === 'top'
														? duration( p.time )
														: p.bounce + '%' }
												</span>
											</span>
										</div>
									) ) }
								</>
							) : (
								<p className="cs-muted cs-small">{ nothing }</p>
							) }
						</section>
						<section className="cs-card">
							<h2 className="cs-h2 cs-list-title">
								{ __(
									'Where visitors come from',
									'cookiesure'
								) }
							</h2>
							{ data.sources.length ? (
								data.sources.map( ( s ) => (
									<div
										key={ s.name }
										className="cs-srow cs-srow--bar"
									>
										<span className="cs-srow-head">
											<span>{ s.name }</span>
											<strong>{ s.pct }%</strong>
										</span>
										<span
											className="cs-meter"
											aria-hidden="true"
										>
											<span
												style={ { width: s.pct + '%' } }
											/>
										</span>
									</div>
								) )
							) : (
								<p className="cs-muted cs-small">{ nothing }</p>
							) }
						</section>
					</div>

					<div className="cs-two">
						<section className="cs-card">
							<h2 className="cs-h2 cs-list-title">
								{ __( 'Countries', 'cookiesure' ) }
							</h2>
							{ data.countries.length ? (
								data.countries.map( ( c ) => (
									<div
										key={ c.value }
										className="cs-srow cs-srow--bar"
									>
										<span className="cs-srow-head">
											<span className="cs-country">
												<Flag code={ c.value } />
												{ countryName( c.value ) }
											</span>
											<span className="cs-cols">
												<strong>{ fmt( c.n ) }</strong>
												<span className="cs-muted">
													{ c.pct }%
												</span>
											</span>
										</span>
										<span
											className="cs-meter cs-meter--strong"
											aria-hidden="true"
										>
											<span
												style={ { width: c.pct + '%' } }
											/>
										</span>
									</div>
								) )
							) : (
								<p className="cs-muted cs-small">{ nothing }</p>
							) }
							<p className="cs-muted cs-small cs-note-line">
								{ __(
									"Country comes from your host or CDN (like Cloudflare). Without one, CookieSure uses the visitor's time zone. Never from the IP address.",
									'cookiesure'
								) }
							</p>
						</section>
						<section className="cs-card cs-stack">
							<h2 className="cs-h2">
								{ __( 'Devices', 'cookiesure' ) }
							</h2>
							{ Object.keys( data.devices ).length ? (
								<>
									<div
										className="cs-stackbar"
										role="img"
										aria-label={ [
											[
												'mobile',
												__( 'Mobile', 'cookiesure' ),
											],
											[
												'desktop',
												__( 'Desktop', 'cookiesure' ),
											],
											[
												'tablet',
												__( 'Tablet', 'cookiesure' ),
											],
										]
											.map(
												( [ k, l ] ) =>
													l +
													' ' +
													( data.devices[ k ] || 0 ) +
													'%'
											)
											.join( ', ' ) }
									>
										<span
											style={ {
												width:
													( data.devices.mobile ||
														0 ) + '%',
											} }
										/>
										<span
											style={ {
												width:
													( data.devices.desktop ||
														0 ) + '%',
											} }
										/>
										<span
											style={ {
												width:
													( data.devices.tablet ||
														0 ) + '%',
											} }
										/>
									</div>
									<div className="cs-legend cs-legend--devices">
										{ [
											[
												'mobile',
												__( 'Mobile', 'cookiesure' ),
											],
											[
												'desktop',
												__( 'Desktop', 'cookiesure' ),
											],
											[
												'tablet',
												__( 'Tablet', 'cookiesure' ),
											],
										].map( ( [ k, l ], i ) => (
											<span key={ k }>
												<i
													className={ 'is-' + i }
													aria-hidden="true"
												/>
												{ l }{ ' ' }
												<strong>
													{ data.devices[ k ] || 0 }%
												</strong>
											</span>
										) ) }
									</div>
								</>
							) : (
								<p className="cs-muted cs-small">{ nothing }</p>
							) }
							<div className="cs-two cs-two--tight">
								<div>
									<h3 className="cs-h3">
										{ __( 'Browsers', 'cookiesure' ) }
									</h3>
									<ShareList
										rows={ data.browsers }
										name={ other }
										empty={ nothing }
									/>
								</div>
								<div>
									<h3 className="cs-h3">
										{ __( 'Systems', 'cookiesure' ) }
									</h3>
									<ShareList
										rows={ data.systems }
										name={ other }
										empty={ nothing }
									/>
								</div>
							</div>
						</section>
					</div>

					{ proPart( 'stats' ) ? (
						<ProSlot name="stats" days={ days } data={ data } />
					) : (
						<div className="cs-card cs-card--tint cs-bar-row">
							<p className="cs-muted">
								{ __(
									'Want goals, campaign links (UTM), WooCommerce sales and a monthly email report?',
									'cookiesure'
								) }{ ' ' }
								<strong>
									{ __( 'Stats Pro', 'cookiesure' ) }
								</strong>{ ' ' }
								{ __(
									'adds them, still without cookies.',
									'cookiesure'
								) }
							</p>
							<a
								className="cs-strong-link"
								href={ proUrl }
								target="_blank"
								rel="noreferrer"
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
