import { useInstanceId } from '@wordpress/compose';

/**
 * On/off switch (role="switch"). Every boolean setting uses this, never a checkbox.
 */
export default function Toggle( { label, help, checked, onChange, disabled = false } ) {
	const id = 'cs-toggle-' + useInstanceId( Toggle );
	return (
		<div className="cs-toggle-row">
			<span className="cs-toggle-text">
				<span className="cs-toggle-label" id={ id }>{ label }</span>
				{ help && <span className="cs-hint">{ help }</span> }
			</span>
			<button
				type="button"
				role="switch"
				aria-checked={ !! checked }
				aria-labelledby={ id }
				className={ 'cs-switch' + ( checked ? ' is-on' : '' ) }
				disabled={ disabled }
				onClick={ () => onChange( ! checked ) }
			>
				<span className="cs-switch-knob" />
			</button>
		</div>
	);
}
