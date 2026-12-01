import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import {
	addAction,
	applyFilters,
	doAction,
	removeAction,
} from '@wordpress/hooks';
import ProSlot, { proPart } from './ProSlot';
import Toggle from './Toggle';
import matchSiteDesign from './matchSite';
import useSettings from './useSettings';

export const LAYOUTS = [
	[ 'float', __( 'Float bar', 'cookiesure' ) ],
	[ 'card', __( 'Corner card', 'cookiesure' ) ],
	[ 'sheet', __( 'Bottom sheet', 'cookiesure' ) ],
	[ 'center', __( 'Centre with choices', 'cookiesure' ) ],
	[ 'toast', __( 'Toast', 'cookiesure' ) ],
	[ 'top', __( 'Top line', 'cookiesure' ) ],
];
// Picking these layouts also picks the colours they were designed with (only over a stock preset).
const LAYOUT_PRESET = { toast: 'night', top: 'sky' };
const PRESET_NAMES = {
	clean: __( 'Clean', 'cookiesure' ),
	night: __( 'Night', 'cookiesure' ),
	soft: __( 'Soft', 'cookiesure' ),
	mono: __( 'Mono', 'cookiesure' ),
	sky: __( 'Sky', 'cookiesure' ),
};
const COLORS = [
	[ 'bg', __( 'Background', 'cookiesure' ) ],
	[ 'text', __( 'Text', 'cookiesure' ) ],
	[ 'btn', __( 'Buttons', 'cookiesure' ) ],
	[ 'btn_text', __( 'Button text', 'cookiesure' ) ],
];
const TEXTS = [
	[ 'title', __( 'Title', 'cookiesure' ), 80 ],
	[ 'message', __( 'Message', 'cookiesure' ), 400 ],
	[ 'reject', __( 'Reject button', 'cookiesure' ), 30 ],
	[ 'choose', __( 'Choose button', 'cookiesure' ), 30 ],
	[ 'accept', __( 'Accept button', 'cookiesure' ), 30 ],
];
const FONTS = {
	manrope: '"CookieSure Manrope", system-ui, sans-serif',
	system: 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
};

// Same icons as MARK / ICONS in banner.js: the "c" with the check inside (one colour, 20 px grid) plus two UI line icons.
const MARK = (
	<>
		<path d="M14.657 4.343A8 8 0 1 0 14.657 15.657L12.111 13.111A4.4 4.4 0 1 1 12.111 6.889ZM11.584 5.616a1.8 1.8 0 1 0 3.6 0a1.8 1.8 0 1 0 -3.6 0ZM11.584 14.384a1.8 1.8 0 1 0 3.6 0a1.8 1.8 0 1 0 -3.6 0Z" />
		<path
			d="M6.6 10.1l1.8 1.8 3.2-3.2"
			fill="none"
			stroke="currentColor"
			strokeWidth="1.8"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
	</>
);
const LINE_ICONS = {
	shield: 'M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6zM9 12l2 2 4-4',
	gear: 'M9 12a3 3 0 1 0 6 0a3 3 0 1 0-6 0M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1',
};

function FloatIcon( { name } ) {
	if ( LINE_ICONS[ name ] ) {
		return (
			<svg
				width="22"
				height="22"
				viewBox="0 0 24 24"
				fill="none"
				stroke="currentColor"
				strokeWidth="2"
				strokeLinecap="round"
				strokeLinejoin="round"
				aria-hidden="true"
			>
				<path d={ LINE_ICONS[ name ] } />
			</svg>
		);
	}
	return (
		<svg
			width="22"
			height="22"
			viewBox="0 0 20 20"
			fill="currentColor"
			aria-hidden="true"
		>
			{ MARK }
		</svg>
	);
}

/** WCAG contrast ratio of two #rrggbb colours. */
function ratio( a, b ) {
	const lum = ( hex ) => {
		const c = [ 1, 3, 5 ]
			.map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) / 255 )
			.map( ( v ) =>
				v <= 0.03928
					? v / 12.92
					: Math.pow( ( v + 0.055 ) / 1.055, 2.4 )
			);
		return 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
	};
	const x = lum( a );
	const y = lum( b );
	return ( Math.max( x, y ) + 0.05 ) / ( Math.min( x, y ) + 0.05 );
}

/** Two-option or three-option button group (aria-pressed). */
function Seg( { label, options, value, onChange } ) {
	return (
		<div className="cs-field">
			{ label && <span className="cs-label">{ label }</span> }
			<div className="cs-seg" role="group" aria-label={ label }>
				{ options.map( ( [ id, name ] ) => (
					<button
						key={ id }
						type="button"
						aria-pressed={ value === id }
						className={
							'cs-seg-btn' + ( value === id ? ' is-on' : '' )
						}
						onClick={ () => onChange( id ) }
					>
						{ name }
					</button>
				) ) }
			</div>
		</div>
	);
}

/** The real banner markup and stylesheet, placed inside a fake page. */
function Preview( {
	layout,
	d,
	texts,
	policy,
	fontName,
	credit,
	extraCls = '',
	ff = '',
	order = '',
} ) {
	const vars = {
		'--cs-bg': d.bg,
		'--cs-text': d.text,
		'--cs-btn': d.btn,
		'--cs-btn-text': d.btn_text,
		'--cs-accent': d.btn,
		'--cs-radius': d.radius + 'px',
		'--cs-font':
			ff ||
			FONTS[ d.font ] ||
			( fontName ? `"${ fontName }", ` : '' ) + 'system-ui, sans-serif',
	};
	const pos = layout === 'card' || layout === 'toast' ? d.box_pos : '';
	const cls = [
		'cs-root',
		'cs-l-' + layout,
		d.size === 'compact' && 'cs-compact',
		d.btn_style === 'outline' && 'cs-outline',
		pos && 'cs-pos-' + pos,
		extraCls,
	]
		.filter( Boolean )
		.join( ' ' );
	// Same markup per design as banner.js builds on the site.
	const button = ( text, kind ) => (
		<button type="button" tabIndex={ -1 } className={ 'cs-btn ' + kind }>
			{ text }
		</button>
	);
	const center = layout === 'center';
	const mains = [
		button( center ? texts.none : texts.reject, 'cs-main' ),
		button( center ? texts.all : texts.accept, 'cs-main' ),
	];
	if ( order === 'ar' ) {
		mains.reverse();
	}
	const first = order === 'cra';
	const title = (
		<div className="cs-title-row">
			{ d.icon && (
				<span className="cs-icon">
					<FloatIcon name="shield" />
				</span>
			) }
			<p className="cs-title">{ texts.title }</p>
		</div>
	);
	const message = (
		<p className="cs-text">
			{ texts.message }{ ' ' }
			{ policy && (
				<a href="#cookiesure" tabIndex={ -1 }>
					{ texts.policy }
				</a>
			) }
			{ credit && ( layout === 'float' || layout === 'top' ) && (
				<>
					{ ' · ' }
					<a href="#cookiesure" tabIndex={ -1 }>
						{ texts.credit }
					</a>
				</>
			) }
		</p>
	);
	const creditLink = credit && (
		<a className="cs-credit" href="#cookiesure" tabIndex={ -1 }>
			{ texts.credit }
		</a>
	);
	const link = button( texts.choose, 'cs-link' );
	let kids;
	if ( layout === 'float' || layout === 'top' ) {
		kids = (
			<>
				{ d.icon && (
					<span className="cs-lead">
						<FloatIcon name="mark" />
					</span>
				) }
				{ message }
				{ link }
				<div className="cs-btns cs-btns--2">{ mains }</div>
			</>
		);
	} else if ( layout === 'toast' ) {
		kids = (
			<>
				<div className="cs-row">
					{ message }
					<button
						type="button"
						tabIndex={ -1 }
						className="cs-icon-btn"
					>
						<FloatIcon name="gear" />
					</button>
				</div>
				<div className="cs-btns cs-btns--2">{ mains }</div>
				{ creditLink }
			</>
		);
	} else if ( layout === 'sheet' ) {
		kids = (
			<>
				<div className="cs-col">
					{ title }
					{ message }
					{ creditLink }
				</div>
				<div className="cs-btns cs-btns--3">
					{ first && button( texts.choose, 'cs-quiet' ) }
					{ mains[ 0 ] }
					{ ! first && button( texts.choose, 'cs-quiet' ) }
					{ mains[ 1 ] }
				</div>
			</>
		);
	} else if ( center ) {
		kids = (
			<>
				{ title }
				{ message }
				<div className="cs-cats">
					{ [ 'necessary', 'statistics', 'marketing', 'media' ].map(
						( cat ) => (
							<div key={ cat } className="cs-cat">
								<span className="cs-cat-text">
									<span className="cs-cat-name">
										{ ( texts.cats &&
											texts.cats[ cat ] &&
											texts.cats[ cat ][ 0 ] ) ||
											cat }
									</span>
								</span>
								<button
									type="button"
									tabIndex={ -1 }
									className="cs-switch"
									aria-checked={ cat === 'necessary' }
									disabled={ cat === 'necessary' }
								>
									<span className="cs-knob" />
								</button>
							</div>
						)
					) }
				</div>
				<div className="cs-btns cs-btns--3">
					{ first && button( texts.save, 'cs-quiet' ) }
					{ mains[ 0 ] }
					{ ! first && button( texts.save, 'cs-quiet' ) }
					{ mains[ 1 ] }
				</div>
				{ creditLink }
			</>
		);
	} else {
		kids = (
			<>
				{ title }
				{ message }
				{ first && link }
				<div className="cs-btns cs-btns--2">{ mains }</div>
				{ ! first && link }
				{ creditLink }
			</>
		);
	}
	const bannerEl = (
		<div className={ cls } style={ vars }>
			<div className="cs-panel">{ kids }</div>
		</div>
	);
	return (
		<div
			className={ 'cs-preview cs-preview--' + layout }
			aria-hidden="true"
		>
			{ layout === 'top' && bannerEl }
			<div className="cs-preview-nav">
				<strong>{ __( 'Your site', 'cookiesure' ) }</strong>
				<span>{ __( 'Shop', 'cookiesure' ) }</span>
				<span>{ __( 'About', 'cookiesure' ) }</span>
				<span>{ __( 'Contact', 'cookiesure' ) }</span>
			</div>
			<div className="cs-preview-body">
				<span style={ { width: '60%', height: 28 } } />
				<span style={ { width: '80%' } } />
				<span style={ { width: '70%' } } />
				<span style={ { height: 180 } } />
			</div>
			{ layout !== 'top' && bannerEl }
		</div>
	);
}

export default function Banner( { initial, tabs, extra, proUrl } ) {
	const [ values, save, status ] = useSettings( initial );
	const [ draft, setDraft ] = useState( {
		layout: initial.layout,
		design: initial.design,
		texts: initial.texts,
		float_button: !! initial.float_button,
		credit_link: !! initial.credit_link,
	} );
	const [ dirty, setDirty ] = useState( false );
	const [ note, setNote ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ fontName, setFontName ] = useState( '' );
	const settingsUrl = ( tabs.find( ( t ) => t.id === 'settings' ) || {} ).url;
	const presets = extra.presets || {};
	const defaults = extra.texts || {};
	const d = draft.design;

	const change = ( patch ) => {
		setDraft( ( cur ) => ( { ...cur, ...patch } ) );
		setDirty( true );
		setNote( null );
	};
	const design = ( patch ) => change( { design: { ...d, ...patch } } );

	// Add-ons (CookieSure Pro) can redraw the preview and change the draft.
	const [ , redraw ] = useState( 0 );
	useEffect( () => {
		addAction( 'cookiesure.banner.refresh', 'cookiesure', () =>
			redraw( ( n ) => n + 1 )
		);
		addAction( 'cookiesure.banner.setDraft', 'cookiesure', ( patch ) => {
			setDraft( ( cur ) => ( {
				...cur,
				...patch,
				design: { ...cur.design, ...( patch.design || {} ) },
			} ) );
			setDirty( true );
		} );
		return () => {
			removeAction( 'cookiesure.banner.refresh', 'cookiesure' );
			removeAction( 'cookiesure.banner.setDraft', 'cookiesure' );
		};
	}, [] );
	const shown = applyFilters(
		'cookiesure.banner.preview',
		{ layout: draft.layout, cls: '', ff: '', order: '' },
		draft
	);
	const text = ( key, value ) =>
		change( { texts: { ...draft.texts, [ key ]: value } } );
	// Toast and Top line come with their own colours, unless the site owner already has custom colours.
	const pickLayout = ( layout ) => {
		const preset =
			LAYOUT_PRESET[ layout ] ||
			( LAYOUT_PRESET[ draft.layout ] === d.preset ? 'clean' : null );
		const stock = d.preset && presets[ d.preset ];
		if ( preset && stock && presets[ preset ] ) {
			change( {
				layout,
				design: { ...d, ...presets[ preset ], preset },
			} );
		} else {
			change( { layout } );
		}
		doAction( 'cookiesure.banner.freeLayout', layout );
	};

	const saveDraft = async () => {
		setBusy( 'save' );
		await save( draft );
		setBusy( '' );
		setDirty( false );
	};

	const matchSite = async () => {
		setBusy( 'match' );
		try {
			const r = await matchSiteDesign( extra.home );
			design( r.design );
			setFontName( r.font_name || '' );
			setNote( {
				ok: true,
				text: r.source
					? sprintf(
							/* translators: 1: where colours came from (theme or Elementor), 2: font name. */
							__(
								'Matched your site: colours from %1$s, font %2$s. Adjust anything below, then Save.',
								'cookiesure'
							),
							r.source,
							r.font_name || __( 'from your theme', 'cookiesure' )
					  )
					: __(
							'Your theme does not share its colours, so a clean look was picked. Adjust anything below, then Save.',
							'cookiesure'
					  ),
			} );
		} catch ( e ) {
			setNote( {
				ok: false,
				text: __(
					'Could not read your theme. Please try again.',
					'cookiesure'
				),
			} );
		}
		setBusy( '' );
	};

	const outline = d.btn_style === 'outline';
	const textRatio = ratio( d.text, d.bg );
	const btnRatio = outline
		? ratio( d.btn, d.bg )
		: ratio( d.btn_text, d.btn );
	const readable = textRatio >= 4.5 && btnRatio >= 4.5;
	const fmt = ( n ) => n.toFixed( 1 ) + ':1';
	const texts = { ...defaults };
	Object.keys( draft.texts || {} ).forEach( ( k ) => {
		if ( draft.texts[ k ] ) {
			texts[ k ] = draft.texts[ k ];
		}
	} );

	return (
		<>
			<div className="cs-bar-row">
				<p className="cs-muted">
					{ __(
						'Shown only to visitors whose country needs it. Every change shows live on the right.',
						'cookiesure'
					) }
				</p>
				<button
					type="button"
					className="cs-btn cs-btn--outline cs-btn--icon"
					onClick={ matchSite }
					disabled={ !! busy }
				>
					<svg
						className="cs-sparkle"
						width="18"
						height="18"
						viewBox="0 0 24 24"
						aria-hidden="true"
					>
						<path
							d="M10 3.5c.5 3.6 2.4 5.5 6 6-3.6.5-5.5 2.4-6 6-.5-3.6-2.4-5.5-6-6 3.6-.5 5.5-2.4 6-6z"
							fill="currentColor"
						/>
						<path
							d="M18 13.5c.3 2 1.3 3 3.3 3.3-2 .3-3 1.3-3.3 3.3-.3-2-1.3-3-3.3-3.3 2-.3 3-1.3 3.3-3.3z"
							fill="currentColor"
							opacity="0.7"
						/>
					</svg>
					{ busy === 'match'
						? __( 'Reading your theme…', 'cookiesure' )
						: __( 'Match my site', 'cookiesure' ) }
				</button>
				<button
					type="button"
					className="cs-btn"
					onClick={ saveDraft }
					disabled={ ! dirty || !! busy }
				>
					{ busy === 'save'
						? __( 'Saving…', 'cookiesure' )
						: __( 'Save', 'cookiesure' ) }
				</button>
			</div>
			{ note && (
				<p
					role="status"
					className={ 'cs-note ' + ( note.ok ? 'is-ok' : 'is-warn' ) }
				>
					{ note.text }
				</p>
			) }

			<section className="cs-card cs-stack-wide">
				<Toggle
					label={ __( 'Show the cookie banner', 'cookiesure' ) }
					help={ __(
						'Holds Google Analytics, Meta Pixel and other trackers until a visitor agrees, and logs every choice.',
						'cookiesure'
					) }
					checked={ !! values.banner_on }
					onChange={ ( on ) => save( { banner_on: on } ) }
				/>
			</section>

			<div className="cs-designer">
				<div className="cs-designer-controls">
					<section className="cs-card cs-stack-wide">
						<h2 className="cs-h2">
							{ __( 'Layout', 'cookiesure' ) }
						</h2>
						<div
							className="cs-layout-grid"
							role="group"
							aria-label={ __( 'Layout', 'cookiesure' ) }
						>
							{ LAYOUTS.map( ( [ id, name ] ) => (
								<button
									key={ id }
									type="button"
									aria-pressed={ draft.layout === id }
									className={
										'cs-seg-btn cs-layout-tile' +
										( draft.layout === id ? ' is-on' : '' )
									}
									onClick={ () => pickLayout( id ) }
								>
									<span
										className={
											'cs-layout-pic cs-layout-pic--' + id
										}
										aria-hidden="true"
									>
										<span />
									</span>
									{ name }
								</button>
							) ) }
						</div>
						{ ( draft.layout === 'card' ||
							draft.layout === 'toast' ) && (
							<Seg
								label={ __( 'Corner', 'cookiesure' ) }
								options={ [
									[ 'left', __( 'Left', 'cookiesure' ) ],
									[ 'right', __( 'Right', 'cookiesure' ) ],
								] }
								value={ d.box_pos }
								onChange={ ( box_pos ) =>
									design( { box_pos } )
								}
							/>
						) }
						<h3 className="cs-h3">
							{ __( 'Presets', 'cookiesure' ) }
						</h3>
						<div className="cs-presets">
							{ Object.keys( presets ).map( ( id ) => (
								<button
									key={ id }
									type="button"
									aria-pressed={ d.preset === id }
									className={
										'cs-preset' +
										( d.preset === id ? ' is-on' : '' )
									}
									onClick={ () =>
										design( {
											...presets[ id ],
											preset: id,
										} )
									}
								>
									<span
										className="cs-preset-pic"
										style={ {
											background: presets[ id ].bg,
										} }
										aria-hidden="true"
									>
										<span
											style={ {
												background: presets[ id ].btn,
											} }
										/>
									</span>
									{ PRESET_NAMES[ id ] || id }
								</button>
							) ) }
						</div>
					</section>

					<section className="cs-card cs-stack-wide">
						<h2 className="cs-h2">
							{ __( 'Colours', 'cookiesure' ) }
						</h2>
						<div className="cs-colors">
							{ COLORS.map( ( [ key, label ] ) => (
								<label key={ key } className="cs-color">
									<input
										type="color"
										value={ d[ key ] }
										onChange={ ( e ) =>
											design( {
												[ key ]: e.target.value,
												preset: '',
											} )
										}
									/>
									{ label }
								</label>
							) ) }
						</div>
						<p
							role="status"
							className={
								'cs-note ' + ( readable ? 'is-ok' : 'is-warn' )
							}
						>
							{ readable
								? sprintf(
										/* translators: 1: text contrast, 2: button contrast. */ __(
											'Easy to read: text %1$s, buttons %2$s (WCAG AA).',
											'cookiesure'
										),
										fmt( textRatio ),
										fmt( btnRatio )
								  )
								: sprintf(
										/* translators: 1: text contrast, 2: button contrast. */ __(
											'Hard to read: text %1$s, buttons %2$s. Needs at least 4.5:1.',
											'cookiesure'
										),
										fmt( textRatio ),
										fmt( btnRatio )
								  ) }
						</p>
						<Toggle
							label={ __(
								'Dark colours at night',
								'cookiesure'
							) }
							help={ __(
								'Uses the Night look when the visitor’s device is in dark mode.',
								'cookiesure'
							) }
							checked={ !! d.auto_dark }
							onChange={ ( auto_dark ) =>
								design( { auto_dark } )
							}
						/>
					</section>

					<section className="cs-card cs-stack-wide">
						<h2 className="cs-h2">
							{ __( 'Style', 'cookiesure' ) }
						</h2>
						<label className="cs-field">
							<span className="cs-label">
								{ __( 'Font', 'cookiesure' ) }
							</span>
							<select
								className="cs-select"
								value={ d.font }
								onChange={ ( e ) =>
									design( { font: e.target.value } )
								}
							>
								<option value="site">
									{ fontName
										? sprintf(
												/* translators: %s: font name. */ __(
													'Site font (%s)',
													'cookiesure'
												),
												fontName
										  )
										: __( 'Site font', 'cookiesure' ) }
								</option>
								<option value="manrope">Manrope</option>
								<option value="system">
									{ __( 'System font', 'cookiesure' ) }
								</option>
							</select>
						</label>
						<label className="cs-field">
							<span className="cs-label">
								{ sprintf(
									/* translators: %d: pixels. */ __(
										'Corner radius · %d px',
										'cookiesure'
									),
									d.radius
								) }
							</span>
							<input
								type="range"
								className="cs-range"
								min="0"
								max="24"
								value={ d.radius }
								onChange={ ( e ) =>
									design( {
										radius: Number( e.target.value ),
									} )
								}
							/>
						</label>
						<Seg
							label={ __( 'Buttons', 'cookiesure' ) }
							options={ [
								[ 'filled', __( 'Filled', 'cookiesure' ) ],
								[ 'outline', __( 'Outline', 'cookiesure' ) ],
							] }
							value={ d.btn_style }
							onChange={ ( btn_style ) =>
								design( { btn_style } )
							}
						/>
						<Seg
							label={ __( 'Size', 'cookiesure' ) }
							options={ [
								[ 'compact', __( 'Compact', 'cookiesure' ) ],
								[ 'regular', __( 'Regular', 'cookiesure' ) ],
							] }
							value={ d.size }
							onChange={ ( size ) => design( { size } ) }
						/>
						<Toggle
							label={ __( 'Show the shield icon', 'cookiesure' ) }
							checked={ !! d.icon }
							onChange={ ( icon ) => design( { icon } ) }
						/>
					</section>

					<section className="cs-card cs-stack-wide">
						<h2 className="cs-h2">
							{ __( 'Privacy button', 'cookiesure' ) }
						</h2>
						<Toggle
							label={ __(
								'Show the floating privacy button',
								'cookiesure'
							) }
							help={ __(
								'Appears after a choice so visitors can change their mind.',
								'cookiesure'
							) }
							checked={ !! draft.float_button }
							onChange={ ( on ) =>
								change( { float_button: on } )
							}
						/>
						{ draft.float_button && (
							<>
								<Seg
									label={ __( 'Side', 'cookiesure' ) }
									options={ [
										[ 'left', __( 'Left', 'cookiesure' ) ],
										[
											'right',
											__( 'Right', 'cookiesure' ),
										],
									] }
									value={ d.float_pos }
									onChange={ ( float_pos ) =>
										design( { float_pos } )
									}
								/>
								<Toggle
									label={ __(
										'Show "Privacy settings" next to the icon',
										'cookiesure'
									) }
									checked={ !! d.float_label }
									onChange={ ( float_label ) =>
										design( { float_label } )
									}
								/>
							</>
						) }
					</section>

					<section className="cs-card cs-stack-wide">
						<h2 className="cs-h2">
							{ __( 'Help us grow', 'cookiesure' ) }
						</h2>
						<Toggle
							label={ __(
								'Show "Privacy by CookieSure" in the banner',
								'cookiesure'
							) }
							help={ __(
								'A small link at the bottom of the banner and the privacy settings. Off unless you turn it on. Thank you if you do.',
								'cookiesure'
							) }
							checked={ !! draft.credit_link }
							onChange={ ( credit_link ) =>
								change( { credit_link } )
							}
						/>
					</section>

					<section className="cs-card cs-stack-wide">
						<h2 className="cs-h2">
							{ __( 'Text', 'cookiesure' ) }
						</h2>
						{ TEXTS.map( ( [ key, label, max ] ) => (
							<label key={ key } className="cs-field">
								<span className="cs-label">{ label }</span>
								{ key === 'message' ? (
									<textarea
										className="cs-input"
										rows="3"
										maxLength={ max }
										value={ draft.texts[ key ] || '' }
										placeholder={ defaults[ key ] }
										onChange={ ( e ) =>
											text( key, e.target.value )
										}
									/>
								) : (
									<input
										type="text"
										className="cs-input"
										maxLength={ max }
										value={ draft.texts[ key ] || '' }
										placeholder={ defaults[ key ] }
										onChange={ ( e ) =>
											text( key, e.target.value )
										}
									/>
								) }
							</label>
						) ) }
						<p className="cs-muted cs-small cs-lock">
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
								<path d="M6 11h12a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2zM8 11V7a4 4 0 0 1 8 0v4" />
							</svg>
							{ __(
								'Reject and Accept always look the same, whatever you choose (EU rule). Empty fields use the translated default.',
								'cookiesure'
							) }
						</p>
					</section>

					<ProSlot name="banner" draft={ draft } />

					{ ! proPart( 'banner' ) && (
						<section className="cs-card cs-stack-wide cs-card--tint">
							<h2 className="cs-h2">
								{ __( 'More in Pro', 'cookiesure' ) }
							</h2>
							<p className="cs-muted">
								{ __(
									'6 more designs · your own font · spacing, shadow, border · entrance animation · different look per page or language · saved presets',
									'cookiesure'
								) }
							</p>
							<a
								className="cs-strong-link"
								href={ proUrl }
								target="_blank"
								rel="noreferrer"
							>
								{ __( 'See what Pro adds', 'cookiesure' ) }
							</a>
						</section>
					) }
				</div>

				<div className="cs-designer-preview">
					<span className="cs-label">
						{ __( 'Live preview', 'cookiesure' ) }
					</span>
					<Preview
						layout={ shown.layout }
						extraCls={ shown.cls }
						ff={ shown.ff }
						order={ shown.order }
						d={ d }
						texts={ {
							...texts,
							credit: __( 'Privacy by CookieSure', 'cookiesure' ),
						} }
						policy={ !! extra.policy }
						fontName={ fontName }
						credit={ draft.credit_link }
					/>
					{ draft.float_button && (
						<>
							<span className="cs-label">
								{ __( 'After a choice', 'cookiesure' ) }
							</span>
							<div
								className="cs-preview cs-preview--small"
								aria-hidden="true"
							>
								<span
									className={
										'cs-float-preview' +
										( d.float_pos === 'right'
											? ' is-right'
											: '' ) +
										( d.float_label ? ' has-label' : '' )
									}
									style={ {
										background: d.btn,
										color: d.btn_text,
										fontFamily:
											FONTS[ d.font ] || 'inherit',
									} }
								>
									<FloatIcon name="mark" />
									{ d.float_label &&
										( defaults.prefs ||
											__(
												'Privacy settings',
												'cookiesure'
											) ) }
								</span>
							</div>
						</>
					) }
				</div>
			</div>

			<section className="cs-card cs-stack-wide">
				<h2 className="cs-h2">
					{ __( 'Where and how', 'cookiesure' ) }
				</h2>
				<p className="cs-muted">
					{ __(
						'EU, UK and Switzerland: ask first. United States: allowed with an opt-out, Global Privacy Control respected. Rest of the world: ask first.',
						'cookiesure'
					) }{ ' ' }
					<a className="cs-strong-link" href={ settingsUrl }>
						{ __( 'Change in Settings', 'cookiesure' ) }
					</a>
				</p>
				<p className="cs-muted cs-small">
					{ __(
						'Visitors can change their mind with the floating privacy button or any link with the shortcode',
						'cookiesure'
					) }{ ' ' }
					<code>[cookiesure_settings]</code>.
				</p>
			</section>
			{ ( status || dirty ) && (
				<p className="cs-muted cs-small" role="status">
					{ dirty ? __( 'Unsaved changes.', 'cookiesure' ) : status }
				</p>
			) }
		</>
	);
}
