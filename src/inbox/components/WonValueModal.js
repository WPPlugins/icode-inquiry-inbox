/**
 * Asks for an optional booking value when an inquiry is marked Booked/Won.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Modal, SelectControl, TextControl } from '@wordpress/components';
import { data } from '../../shared/format';
import { vocab } from '../../shared/vocab';

export default function WonValueModal( { initialValue, initialCurrency, onSave, onCancel } ) {
	const [ value, setValue ] = useState( initialValue !== null && initialValue !== undefined ? String( initialValue ) : '' );
	const [ currency, setCurrency ] = useState( initialCurrency || data.currency );
	const parsed = value.trim() === '' ? null : parseFloat( value.replace( ',', '.' ) );
	const invalid = parsed !== null && ( isNaN( parsed ) || parsed < 0 );

	const currencies = Array.from( new Set( [ currency, ...( data.currencies || [] ) ] ) );

	const submit = ( e ) => {
		e.preventDefault();
		if ( ! invalid ) {
			onSave( parsed, currency );
		}
	};

	return (
		<Modal title={ `${ vocab().won } 🎉` } onRequestClose={ onCancel } size="small" className="iib-modal">
			<form onSubmit={ submit }>
				<p>{ __( 'What is it worth? Optional, but it lets you see revenue by channel in the reports.', 'icode-inquiry-inbox' ) }</p>
				<div className="iib-money-input">
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Value', 'icode-inquiry-inbox' ) }
						type="text"
						inputMode="decimal"
						value={ value }
						onChange={ setValue }
						placeholder="0.00"
						autoFocus // eslint-disable-line jsx-a11y/no-autofocus
						help={ invalid ? __( 'Please enter a positive number.', 'icode-inquiry-inbox' ) : undefined }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Currency', 'icode-inquiry-inbox' ) }
						value={ currency }
						options={ currencies.map( ( c ) => ( { value: c, label: c } ) ) }
						onChange={ setCurrency }
					/>
				</div>
				<div className="iib-modal-actions">
					<Button variant="tertiary" onClick={ onCancel }>
						{ __( 'Cancel', 'icode-inquiry-inbox' ) }
					</Button>
					<Button variant="secondary" onClick={ () => onSave( null, currency ) }>
						{ __( 'Skip value', 'icode-inquiry-inbox' ) }
					</Button>
					<Button variant="primary" type="submit" disabled={ invalid }>
						{ __( 'Save', 'icode-inquiry-inbox' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}
