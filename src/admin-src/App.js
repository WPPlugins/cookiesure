import { __ } from '@wordpress/i18n';
import Header from './Header';
import Settings from './Settings';
import Scan from './Scan';
import Fixes from './Fixes';
import Health from './Health';
import Banner from './Banner';
import Log from './Log';
import Stats from './Stats';
import Wizard from './Wizard';

const TITLES = {
	health: __( 'Privacy health', 'cookiesure' ),
	scan: __( 'Scan results', 'cookiesure' ),
	fixes: __( 'Fixes', 'cookiesure' ),
	banner: __( 'Banner', 'cookiesure' ),
	stats: __( 'Stats', 'cookiesure' ),
	log: __( 'Consent log', 'cookiesure' ),
	settings: __( 'Settings', 'cookiesure' ),
};

export default function App( { data } ) {
	const tab = data.tab || 'health';
	const tabs = data.tabs || [];
	const settings = data.settings || {};
	const healthUrl = ( tabs.find( ( t ) => t.id === 'health' ) || {} ).url || '';
	const wizard = tab === 'health' && ! settings.setup_done;

	return (
		<div className="cs-app">
			<Header tabs={ tabs } active={ tab } proUrl={ data.proUrl } pro={ data.pro } brand={ data.brand || {} } />
			<main className="cs-page">
				<h1 className="cs-h1">{ wizard ? __( 'Setup', 'cookiesure' ) : TITLES[ tab ] }</h1>
				{ wizard && <Wizard home={ data.home } healthUrl={ healthUrl } onDone={ () => ( window.location.href = healthUrl ) } /> }
				{ tab === 'health' && ! wizard && <Health tabs={ tabs } proUrl={ data.proUrl } pro={ !! data.pro } /> }
				{ tab === 'scan' && <Scan /> }
				{ tab === 'fixes' && <Fixes /> }
				{ tab === 'banner' && <Banner initial={ settings } tabs={ tabs } extra={ data.banner || {} } proUrl={ data.proUrl } /> }
				{ tab === 'log' && <Log initial={ settings } /> }
				{ tab === 'settings' && <Settings initial={ settings } /> }
				{ tab === 'stats' && <Stats initial={ settings } proUrl={ data.proUrl } /> }
			</main>
		</div>
	);
}
