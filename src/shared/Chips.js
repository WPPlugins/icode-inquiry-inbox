/**
 * Small badges used across the inbox.
 */
import {
	segmentOf,
	channelLabel,
	statusLabel,
	chipColors,
	formatDuration,
} from './format';
import { __, sprintf } from '@wordpress/i18n';

export const SegmentChip = ( { slug } ) => {
	const seg = segmentOf( slug );
	return (
		<span
			className="iib-chip iib-chip--segment"
			style={ chipColors( seg.color ) }
		>
			{ seg.label }
		</span>
	);
};

export const ChannelBadge = ( { channel, campaign } ) => (
	<span
		className={ `iib-chip iib-chip--channel iib-channel-${ channel }` }
		title={ campaign || undefined }
	>
		{ channelLabel( channel ) }
	</span>
);

export const StatusPill = ( { status } ) => (
	<span className={ `iib-chip iib-chip--status iib-status-${ status }` }>
		{ statusLabel( status ) }
	</span>
);

export const WaitingIndicator = ( { minutes, overdue, replied } ) => {
	if ( replied ) {
		return null;
	}
	return (
		<span
			className={ `iib-waiting ${ overdue ? 'is-overdue' : '' }` }
			title={
				overdue
					? __( 'Waiting longer than the reply target', 'icode-inquiry-inbox' )
					: __( 'Waiting for a reply', 'icode-inquiry-inbox' )
			}
		>
			<span className="iib-waiting__dot" aria-hidden="true" />
			{
				/* translators: %s: duration like "2 h 10 min" */
				sprintf( __( 'waiting %s', 'icode-inquiry-inbox' ), formatDuration( minutes ) )
			}
		</span>
	);
};
