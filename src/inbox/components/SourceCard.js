/**
 * Where the inquiry came from: first and last touch.
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatDateTime, channelLabel } from '../../shared/format';
import Icon from '../../shared/icons';

const ROWS = () => [
	[ 'utm_source', __( 'Source', 'icode-inquiry-inbox' ) ],
	[ 'utm_medium', __( 'Medium', 'icode-inquiry-inbox' ) ],
	[ 'utm_campaign', __( 'Campaign', 'icode-inquiry-inbox' ) ],
	[ 'utm_term', __( 'Keyword', 'icode-inquiry-inbox' ) ],
	[ 'utm_content', __( 'Ad content', 'icode-inquiry-inbox' ) ],
	[ 'referrer', __( 'Referrer', 'icode-inquiry-inbox' ) ],
	[ 'landing_page', __( 'Landing page', 'icode-inquiry-inbox' ) ],
	[ 'gclid', 'gclid' ],
	[ 'gbraid', 'gbraid' ],
	[ 'wbraid', 'wbraid' ],
	[ 'fbclid', 'fbclid' ],
	[ 'msclkid', 'msclkid' ],
	[ 'time', __( 'Visit', 'icode-inquiry-inbox' ) ],
];

const TouchTable = ( { touch } ) => {
	if ( ! touch ) {
		return (
			<p className="iib-muted">
				{ __( 'No source data. The visitor did not consent to tracking, blocked scripts, or the form was submitted before the tracking script ran.', 'icode-inquiry-inbox' ) }
			</p>
		);
	}
	const rows = ROWS().filter( ( [ k ] ) => touch[ k ] );
	if ( ! rows.length ) {
		return <p className="iib-muted">{ __( 'Direct visit (no campaign, no referrer).', 'icode-inquiry-inbox' ) }</p>;
	}
	return (
		<table className="iib-fields">
			<tbody>
				{ rows.map( ( [ k, label ] ) => (
					<tr key={ k }>
						<th scope="row">{ label }</th>
						<td className={ k.endsWith( 'clid' ) || k.endsWith( 'braid' ) ? 'iib-mono' : '' }>
							{ k === 'time' ? formatDateTime( touch[ k ] ) : touch[ k ] }
						</td>
					</tr>
				) ) }
			</tbody>
		</table>
	);
};

const daysBetween = ( a, b ) => Math.round( ( new Date( b ) - new Date( a ) ) / 86400000 );

const KEYS = () => [
	[ 'utm_campaign', __( 'Campaign', 'icode-inquiry-inbox' ) ],
	[ 'utm_source', __( 'Source', 'icode-inquiry-inbox' ) ],
	[ 'utm_medium', __( 'Medium', 'icode-inquiry-inbox' ) ],
	[ 'landing_page', __( 'Landing page', 'icode-inquiry-inbox' ) ],
	[ 'gclid', 'gclid' ],
	[ 'time', __( 'Visit', 'icode-inquiry-inbox' ) ],
];

const pathOf = ( url ) => {
	try {
		return new URL( url ).pathname;
	} catch ( e ) {
		return url;
	}
};

export default function SourceCard( { item } ) {
	const [ details, setDetails ] = useState( false );
	const [ tab, setTab ] = useState( 'last' );
	const same = JSON.stringify( item.first_touch ) === JSON.stringify( item.last_touch );
	const touch = item.last_touch || item.first_touch;
	const first = item.first_touch && item.first_touch.time;
	const before = first ? daysBetween( first, item.created_at ) : null;
	const summary = KEYS().filter( ( [ k ] ) => touch && touch[ k ] );
	if ( ! summary.some( ( [ k ] ) => k === 'landing_page' ) && item.landing_page ) {
		summary.splice( 3, 0, [ 'landing_page', __( 'Landing page', 'icode-inquiry-inbox' ) ] );
	}
	const value = ( k ) => {
		const v = ( touch && touch[ k ] ) || ( k === 'landing_page' ? item.landing_page : '' );
		if ( k === 'time' ) {
			return formatDateTime( v );
		}
		if ( k === 'landing_page' ) {
			return pathOf( v );
		}
		if ( k === 'gclid' && v.length > 14 ) {
			return v.slice( 0, 12 ) + '…';
		}
		return v;
	};

	return (
		<section className="iib-dsection iib-source">
			<h3 className="iib-detail__h">{ __( 'Where did the inquiry come from?', 'icode-inquiry-inbox' ) }</h3>
			<p className="iib-dsection__sub">{ __( 'First and last contact, used to credit the inquiry to a channel.', 'icode-inquiry-inbox' ) }</p>
			<div className="iib-source__pills">
				<span className="iib-chip iib-chip--outline">
					{ sprintf(
						/* translators: %s: channel */
						__( 'Last contact: %s', 'icode-inquiry-inbox' ),
						channelLabel( item.channel )
					) }
				</span>
				<span className="iib-chip iib-chip--outline">
					{ sprintf(
						/* translators: %s: channel */
						__( 'First contact: %s', 'icode-inquiry-inbox' ),
						channelLabel( item.first_channel || item.channel )
					) }
					{ before > 0 &&
						' · ' +
							sprintf(
								/* translators: %d: days */
								_n( '%d day before', '%d days before', before, 'icode-inquiry-inbox' ),
								before
							) }
				</span>
			</div>
			{ summary.length > 0 ? (
				<dl className="iib-kv">
					{ summary.map( ( [ k, label ] ) => (
						<div key={ k } className="iib-kv__row">
							<dt>{ label }</dt>
							<dd className={ k === 'gclid' ? 'iib-mono' : '' } title={ k === 'gclid' ? touch[ k ] : undefined }>
								{ value( k ) }
							</dd>
						</div>
					) ) }
				</dl>
			) : (
				<TouchTable touch={ touch } />
			) }
			{ touch && (
				<button type="button" className="iib-disclosure" aria-expanded={ details } onClick={ () => setDetails( ! details ) }>
					{ __( 'All tracking details', 'icode-inquiry-inbox' ) }
					<Icon name="chevronDown" size={ 15 } />
				</button>
			) }
			{ details && (
				<>
					{ ! same && (
						<div className="iib-segmented" role="tablist">
							<button type="button" role="tab" aria-selected={ tab === 'last' } onClick={ () => setTab( 'last' ) }>
								{ __( 'Last contact', 'icode-inquiry-inbox' ) }
							</button>
							<button type="button" role="tab" aria-selected={ tab === 'first' } onClick={ () => setTab( 'first' ) }>
								{ __( 'First contact', 'icode-inquiry-inbox' ) }
							</button>
						</div>
					) }
					<TouchTable touch={ same || tab === 'last' ? touch : item.first_touch } />
				</>
			) }
		</section>
	);
}
