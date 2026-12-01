import { useInstanceId } from '@wordpress/compose';

/**
 * Brand symbol "c." with the Toss animation: the cookie jumps into the c and a green check
 * draws itself inside (CSS in admin.css, still on reduced motion). Decorative.
 */
export default function Logo( { size = 30, animated = true } ) {
	const id = 'cs-logo-' + useInstanceId( Logo );
	return (
		<svg className={ animated ? 'cs-logo is-animated' : 'cs-logo' } width={ size } height={ size } viewBox="0 0 64 64" aria-hidden="true">
			<defs>
				<radialGradient id={ id + '-g' } cx="0.4" cy="0.35" r="0.75">
					<stop offset="0" stopColor="#EDBE78" />
					<stop offset="1" stopColor="#C47F34" />
				</radialGradient>
				<mask id={ id + '-b' }>
					<rect width="64" height="64" fill="#fff" />
					<circle cx="55" cy="38" r="3" fill="#000" />
				</mask>
			</defs>
			<rect width="64" height="64" rx="15" fill="#3557E8" />
			<path d="M41.9 22.1A14 14 0 1 0 41.9 41.9" fill="none" stroke="#fff" strokeWidth="8.5" strokeLinecap="round" />
			<g className="cs-logo-cookie">
				<circle cx="50" cy="43" r="6.6" fill={ `url(#${ id }-g)` } mask={ `url(#${ id }-b)` } />
				<g fill="#4A2A14">
					<circle cx="47.6" cy="41" r="1.15" />
					<circle cx="51.6" cy="45.8" r="1.15" />
					<circle cx="47" cy="46" r="0.95" />
					<circle cx="52" cy="41.6" r="0.75" />
				</g>
			</g>
			{ animated && <path className="cs-logo-tick" d="M26.6 32.4l4 4 7.6-7.6" fill="none" stroke="#3DDC84" strokeWidth="4.4" strokeLinecap="round" strokeLinejoin="round" /> }
		</svg>
	);
}
