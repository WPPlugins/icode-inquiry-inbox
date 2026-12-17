/**
 * Industry presets (Hotel, Event location, Trades, Real estate, B2B, Education, General): pick
 * one or more and apply. Segments of industries no longer chosen are hidden, never deleted.
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, CheckboxControl } from '@wordpress/components';
import { formatDuration } from '../shared/format';

const sameSet = ( a, b ) => a.length === b.length && a.every( ( x ) => b.includes( x ) );

export const changeText = ( c ) => {
	const parts = [];
	if ( c.added.length ) {
		/* translators: %s: number of segments */
		parts.push( sprintf( _n( '%s segment added', '%s segments added', c.added.length, 'icode-inquiry-inbox' ), c.added.length ) );
	}
	if ( c.shown.length ) {
		/* translators: %s: number of segments */
		parts.push( sprintf( _n( '%s segment shown again', '%s segments shown again', c.shown.length, 'icode-inquiry-inbox' ), c.shown.length ) );
	}
	if ( c.hidden.length ) {
		/* translators: %s: number of segments */
		parts.push( sprintf( _n( '%s segment hidden', '%s segments hidden', c.hidden.length, 'icode-inquiry-inbox' ), c.hidden.length ) );
	}
	return parts.length
		? parts.join( ', ' ) + '. ' + __( 'Inquiry fields, reply targets and report words were updated. Existing inquiries keep their segment and fields.', 'icode-inquiry-inbox' )
		: __( 'Inquiry fields, reply targets and report words were updated. No segment had to change.', 'icode-inquiry-inbox' );
};

export default function IndustryPanel( { industries, active, dirty, busy, onApply } ) {
	const [ picked, setPicked ] = useState( active );
	const toggle = ( id, on ) => setPicked( ( p ) => ( on ? [ ...p.filter( ( x ) => x !== id ), id ] : p.filter( ( x ) => x !== id ) ) );
	const changed = ! sameSet( picked, active );

	return (
		<section className="iib-industries" aria-labelledby="iib-industries-title">
			<h2 id="iib-industries-title">{ __( 'Industry presets', 'icode-inquiry-inbox' ) }</h2>
			<p className="iib-muted">
				{ __( 'Each preset brings its segments with keywords, inquiry fields, reply templates (German and English), reply targets and report words. Combine several, e.g. Hotel and Event location. Switching later keeps everything: segments you no longer need are only hidden.', 'icode-inquiry-inbox' ) }
			</p>
			<div className="iib-presetcards iib-presetcards--industries">
				{ industries.map( ( ind ) => {
					const targets = Object.values( ind.targets || {} );
					return (
						<div key={ ind.id } className={ `iib-presetcard ${ picked.includes( ind.id ) ? 'is-on' : '' }` }>
							<CheckboxControl __nextHasNoMarginBottom label={ ind.label } checked={ picked.includes( ind.id ) } onChange={ ( on ) => toggle( ind.id, on ) } />
							<p className="iib-muted">{ ind.segments }</p>
							{ targets.length > 0 && (
								<p className="iib-presetcard__meta">
									{ sprintf(
										/* translators: %s: duration, e.g. 1 h */
										__( 'Fastest reply target: %s', 'icode-inquiry-inbox' ),
										formatDuration( Math.min( ...targets ) )
									) }
								</p>
							) }
						</div>
					);
				} ) }
			</div>
			<div className="iib-industries__actions">
				<Button variant="secondary" className="iib-btn" onClick={ () => onApply( picked ) } disabled={ ! changed || ! picked.length || dirty || busy } isBusy={ busy }>
					{ __( 'Apply presets', 'icode-inquiry-inbox' ) }
				</Button>
				{ ! picked.length && <span className="iib-muted" role="status">{ __( 'Pick at least one industry.', 'icode-inquiry-inbox' ) }</span> }
				{ picked.length > 0 && changed && dirty && <span className="iib-muted" role="status">{ __( 'Save or discard your other changes first.', 'icode-inquiry-inbox' ) }</span> }
			</div>
		</section>
	);
}
