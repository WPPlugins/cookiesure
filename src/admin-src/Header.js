import { __ } from '@wordpress/i18n';
import Logo from './Logo';

export default function Header( { tabs, active, proUrl, pro, brand = {} } ) {
	// White label (Pro): an own name replaces the CookieSure logo.
	const own = brand.name && brand.name !== 'CookieSure';
	return (
		<header className="cs-header">
			<a className="cs-brand" href={ tabs.length ? tabs[ 0 ].url : '#' }>
				{ own ? (
					<span className="cs-wordmark">{ brand.name }</span>
				) : (
					<>
						<Logo size={ 30 } />
						<span className="cs-wordmark">
							<span className="cs-wordmark-a">cookie</span>
							<span className="cs-wordmark-b">sure</span>
						</span>
					</>
				) }
			</a>
			<nav
				className="cs-tabs"
				aria-label={ __( 'CookieSure sections', 'cookiesure' ) }
			>
				{ tabs.map( ( t ) => (
					<a
						key={ t.id }
						href={ t.url }
						className={
							'cs-tab' + ( t.id === active ? ' is-active' : '' )
						}
						aria-current={ t.id === active ? 'page' : undefined }
					>
						{ t.label }
					</a>
				) ) }
			</nav>
			{ brand.hide_pro ? null : pro ? (
				<span className="cs-pro is-active">
					{ __( 'Pro active', 'cookiesure' ) }
				</span>
			) : (
				<a
					className="cs-pro"
					href={ proUrl }
					target="_blank"
					rel="noopener noreferrer"
				>
					<svg
						width="16"
						height="16"
						viewBox="0 0 24 24"
						fill="none"
						stroke="currentColor"
						strokeWidth="2"
						strokeLinecap="round"
						strokeLinejoin="round"
						aria-hidden="true"
					>
						<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z" />
					</svg>
					{ __( 'Pro', 'cookiesure' ) }
				</a>
			) }
		</header>
	);
}
