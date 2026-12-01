import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import useSettings from './useSettings';
import ProSlot from './ProSlot';

const DAYS = [
	[ 90, __( '3 months', 'cookiesure' ) ],
	[ 180, __( '6 months', 'cookiesure' ) ],
	[ 365, __( '12 months', 'cookiesure' ) ],
	[ 730, __( '2 years', 'cookiesure' ) ],
	[ 1825, __( '5 years', 'cookiesure' ) ],
];

const FILTERS = [
	[ '', __( 'All', 'cookiesure' ) ],
	[ 'accept', __( 'Accepted', 'cookiesure' ) ],
	[ 'reject', __( 'Rejected', 'cookiesure' ) ],
	[ 'custom', __( 'Chose', 'cookiesure' ) ],
	[ 'optout', __( 'Opted out', 'cookiesure' ) ],
];

const CHOICE = {
	accept: [ 'okay', __( 'Accepted all', 'cookiesure' ) ],
	reject: [ 'plain', __( 'Rejected', 'cookiesure' ) ],
	custom: [ 'info', __( 'Chose', 'cookiesure' ) ],
	optout: [ 'plain', __( 'Opted out', 'cookiesure' ) ],
	ok: [ 'okay', __( 'OK (opt-out region)', 'cookiesure' ) ],
};

const CATS = {
	statistics: __( 'Statistics', 'cookiesure' ),
	marketing: __( 'Marketing', 'cookiesure' ),
	media: __( 'External media', 'cookiesure' ),
};

const REGION = { eu: __( 'EU / UK / CH', 'cookiesure' ), us: __( 'United States', 'cookiesure' ), rest: __( 'Rest of world', 'cookiesure' ), unknown: __( 'Unknown', 'cookiesure' ) };

function pct( n, total ) {
	return total ? Math.round( ( n / total ) * 100 ) + '%' : '—';
}

export default function Log( { initial } ) {
	const [ values, save, status ] = useSettings( initial );
	const [ data, setData ] = useState( null );
	const [ filter, setFilter ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/cookiesure/v1/log' + ( filter ? '?choice=' + filter : '' ) } ).then( setData ).catch( () => setData( { rows: [], counts: { total: 0 } } ) );
	}, [ filter ] );

	if ( ! data ) {
		return <section className="cs-card"><p className="cs-muted">{ __( 'Loading…', 'cookiesure' ) }</p></section>;
	}
	const c = data.counts;

	return (
		<>
			<div className="cs-toolbar">
				<p className="cs-muted cs-grow">{ __( 'Proof of every choice. Stored on your site only, without IP addresses.', 'cookiesure' ) }</p>
				<label className="cs-field cs-field--inline">
					<span className="cs-label">{ __( 'Keep entries for', 'cookiesure' ) }</span>
					<select className="cs-select" value={ values.log_days } onChange={ ( e ) => save( { log_days: Number( e.target.value ) } ) }>
						{ DAYS.map( ( [ d, label ] ) => <option key={ d } value={ d }>{ label }</option> ) }
					</select>
				</label>
				{ data.export && <a className="cs-btn cs-btn--link" href={ data.export }>{ __( 'Export CSV', 'cookiesure' ) }</a> }
			</div>
			{ status && <p className="cs-muted cs-small" role="status">{ status }</p> }

			<div className="cs-stats">
				<div className="cs-stat"><span className="cs-muted">{ __( 'Choices this month', 'cookiesure' ) }</span><span className="cs-stat-n">{ c.total || 0 }</span></div>
				<div className="cs-stat"><span className="cs-muted">{ __( 'Accepted all', 'cookiesure' ) }</span><span className="cs-stat-n">{ pct( c.accept || 0, c.total ) }</span></div>
				<div className="cs-stat"><span className="cs-muted">{ __( 'Rejected', 'cookiesure' ) }</span><span className="cs-stat-n">{ pct( ( c.reject || 0 ) + ( c.optout || 0 ), c.total ) }</span></div>
				<div className="cs-stat"><span className="cs-muted">{ __( 'Chose categories', 'cookiesure' ) }</span><span className="cs-stat-n">{ pct( c.custom || 0, c.total ) }</span></div>
			</div>

			<section className="cs-card">
				<div className="cs-list-head">
					<h2 className="cs-h2">{ __( 'Latest choices', 'cookiesure' ) }</h2>
					<div className="cs-filters" role="group" aria-label={ __( 'Filter by choice', 'cookiesure' ) }>
						{ FILTERS.map( ( [ id, label ] ) => (
							<button key={ id } type="button" className={ 'cs-filter' + ( filter === id ? ' is-on' : '' ) } aria-pressed={ filter === id } onClick={ () => setFilter( id ) }>{ label }</button>
						) ) }
					</div>
				</div>
				{ data.rows.length ? (
					<div className="cs-table-wrap">
						<table className="cs-table">
							<thead>
								<tr>
									<th>{ __( 'Time', 'cookiesure' ) }</th>
									<th>{ __( 'Choice', 'cookiesure' ) }</th>
									<th>{ __( 'Allowed', 'cookiesure' ) }</th>
									<th>{ __( 'Region', 'cookiesure' ) }</th>
									<th>{ __( 'Page', 'cookiesure' ) }</th>
									<th>{ __( 'Consent ID', 'cookiesure' ) }</th>
								</tr>
							</thead>
							<tbody>
								{ data.rows.map( ( r, i ) => {
									const ch = CHOICE[ r.choice ] || [ 'plain', r.choice ];
									const allowed = r.categories ? r.categories.split( ',' ).map( ( k ) => CATS[ k ] || k ).join( ', ' ) : __( 'Necessary only', 'cookiesure' );
									return (
										<tr key={ i }>
											<td>{ new Date( r.created_at.replace( ' ', 'T' ) + 'Z' ).toLocaleString() }</td>
											<td><span className={ 'cs-pill cs-pill--' + ch[ 0 ] }>{ ch[ 1 ] }</span></td>
											<td>{ allowed }{ r.gpc === '1' || r.gpc === 1 ? ' (GPC)' : '' }</td>
											<td>{ REGION[ r.region ] || '—' }</td>
											<td>{ r.page_path || '—' }</td>
											<td className="cs-mono cs-muted">{ r.consent_id.slice( 0, 4 ) + '…' + r.consent_id.slice( -2 ) }</td>
										</tr>
									);
								} ) }
							</tbody>
						</table>
					</div>
				) : (
					<p className="cs-muted">{ __( 'No choices logged yet. They appear here once visitors use the banner.', 'cookiesure' ) }</p>
				) }
			</section>
			<ProSlot name="log" />
		</>
	);
}
