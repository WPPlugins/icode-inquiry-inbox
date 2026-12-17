/**
 * "+ Inquiry": save an inquiry taken by phone, at the desk or from a direct email.
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, Modal, Notice, SelectControl, TextControl, TextareaControl } from '@wordpress/components';
import { api, errorMessage } from '../../shared/api';
import { data } from '../../shared/format';
import { slotElements } from '../../shared/slots';

const SOURCES = () => [
	[ 'phone', __( 'Phone', 'icode-inquiry-inbox' ) ],
	[ 'walk_in', __( 'Walk-in', 'icode-inquiry-inbox' ) ],
	[ 'email', __( 'Email to the hotel', 'icode-inquiry-inbox' ) ],
	[ 'other', __( 'Other', 'icode-inquiry-inbox' ) ],
];

export default function NewInquiry( { onClose, onCreated } ) {
	const [ f, setF ] = useState( {
		source: 'phone',
		name: '',
		phone: '',
		email: '',
		message: '',
		arrival_date: '',
		departure_date: '',
		guests: '',
		segment: '',
	} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const set = ( k ) => ( v ) => {
		setError( '' );
		setF( ( x ) => ( { ...x, [ k ]: v } ) );
	};

	const submit = ( e ) => {
		e.preventDefault();
		if ( ! f.name.trim() && ! f.phone.trim() && ! f.email.trim() ) {
			setError( __( 'Please enter at least a name, an email address or a phone number.', 'icode-inquiry-inbox' ) );
			return;
		}
		setBusy( true );
		setError( '' );
		api.create( { ...f, guests: f.guests === '' ? '' : parseInt( f.guests, 10 ) } )
			.then( ( item ) => onCreated( item ) )
			.catch( ( err ) => {
				setError( errorMessage( err ) );
				setBusy( false );
			} );
	};

	const segments = [ { value: '', label: __( 'Automatic (from the message)', 'icode-inquiry-inbox' ) } ].concat(
		( data.segments || [] ).filter( ( s ) => s.slug !== 'spam' && ! s.hidden ).map( ( s ) => ( { value: s.slug, label: s.label } ) )
	);

	return (
		<Modal title={ __( 'New inquiry', 'icode-inquiry-inbox' ) } onRequestClose={ onClose } className="iib-modal iib-new-inquiry" size="medium">
			<form onSubmit={ submit } className="iib-form" noValidate>
				<p className="iib-muted iib-new-inquiry__intro">
					{ __( 'For inquiries by phone, at the desk or by email. They appear in the inbox like form inquiries.', 'icode-inquiry-inbox' ) }
				</p>
				<div className="iib-segmented iib-new-inquiry__source" role="radiogroup" aria-label={ __( 'How did the inquiry come in?', 'icode-inquiry-inbox' ) }>
					{ SOURCES().map( ( [ value, label ] ) => (
						<button key={ value } type="button" role="radio" aria-checked={ f.source === value } aria-selected={ f.source === value } onClick={ () => set( 'source' )( value ) }>
							{ label }
						</button>
					) ) }
				</div>
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				<div className="iib-grid-2">
					<TextControl __nextHasNoMarginBottom label={ __( 'Name', 'icode-inquiry-inbox' ) } value={ f.name } onChange={ set( 'name' ) } autoComplete="off" />
					<TextControl __nextHasNoMarginBottom type="tel" label={ __( 'Phone', 'icode-inquiry-inbox' ) } value={ f.phone } onChange={ set( 'phone' ) } autoComplete="off" />
				</div>
				<TextControl __nextHasNoMarginBottom type="email" label={ __( 'Email', 'icode-inquiry-inbox' ) } help={ __( 'Needed to reply from the inbox.', 'icode-inquiry-inbox' ) } value={ f.email } onChange={ set( 'email' ) } autoComplete="off" />
				<TextareaControl __nextHasNoMarginBottom label={ __( 'What does the guest want?', 'icode-inquiry-inbox' ) } rows={ 4 } value={ f.message } onChange={ set( 'message' ) } />
				<div className="iib-grid-3">
					<TextControl __nextHasNoMarginBottom type="date" label={ __( 'Arrival / date', 'icode-inquiry-inbox' ) } value={ f.arrival_date } onChange={ set( 'arrival_date' ) } />
					<TextControl __nextHasNoMarginBottom type="date" label={ __( 'Departure', 'icode-inquiry-inbox' ) } value={ f.departure_date } min={ f.arrival_date || undefined } onChange={ set( 'departure_date' ) } />
					<TextControl __nextHasNoMarginBottom type="number" min={ 0 } label={ __( 'Guests', 'icode-inquiry-inbox' ) } value={ f.guests } onChange={ set( 'guests' ) } />
				</div>
				<div className="iib-grid-2">
					<SelectControl __nextHasNoMarginBottom label={ __( 'Segment', 'icode-inquiry-inbox' ) } value={ f.segment } options={ segments } onChange={ set( 'segment' ) } />
					{ slotElements( 'newInquiry.fields', { values: f, set } ) }
				</div>
				<div className="iib-form__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'icode-inquiry-inbox' ) }
					</Button>
					<Button variant="primary" type="submit" isBusy={ busy } disabled={ busy }>
						{ __( 'Save inquiry', 'icode-inquiry-inbox' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}
