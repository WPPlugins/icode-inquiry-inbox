/**
 * Report and status words of the chosen industry (Booked → Order placed, Deal closed, Enrolled …).
 */
import { __ } from '@wordpress/i18n';
import { data } from './format';

export const vocab = () => ( {
	won: __( 'Booked', 'icode-inquiry-inbox' ),
	rate: __( 'Booking rate', 'icode-inquiry-inbox' ),
	value: __( 'Booked value', 'icode-inquiry-inbox' ),
	...( data.vocab || {} ),
} );

/** Hotel or event location first: booking wording. */
export const hosp = () => [ 'hotel', 'eventlocation' ].includes( ( data.industries || [ 'hotel' ] )[ 0 ] );

/** Some segments have their own reply target (e.g. 1 h for emergencies). */
export const ownTargets = () => ( data.segments || [] ).some( ( s ) => ! s.hidden && s.target && s.target !== data.threshold );
