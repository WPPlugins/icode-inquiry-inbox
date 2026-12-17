/**
 * Grouped inquiry list with checkboxes, keyboard focus, overdue/follow-up markers and
 * "Load more" (also triggered automatically when the end of the list scrolls into view).
 */
import { useEffect, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { SegmentChip, StatusPill } from '../../shared/Chips';
import { slotElements } from '../../shared/slots';
import Icon from '../../shared/icons';
import {
	data,
	formatTime,
	formatDate,
	formatDateTime,
	formatDuration,
	formatMoney,
	formatNumber,
	channelLabel,
	statusLabel,
	segmentOf,
	dateGroup,
} from '../../shared/format';

const DATE_LABELS = () => ( {
	today: __( 'Today', 'icode-inquiry-inbox' ),
	yesterday: __( 'Yesterday', 'icode-inquiry-inbox' ),
	week: __( 'Earlier this week', 'icode-inquiry-inbox' ),
	older: __( 'Older', 'icode-inquiry-inbox' ),
} );

const groupKey = ( item, group ) => {
	if ( group === 'segment' ) {
		return item.segment;
	}
	if ( group === 'status' ) {
		return item.status;
	}
	if ( group === 'date' ) {
		return dateGroup( item.created_at );
	}
	return '';
};

const groupLabel = ( key, group ) => {
	if ( group === 'segment' ) {
		return segmentOf( key ).label;
	}
	if ( group === 'status' ) {
		return statusLabel( key );
	}
	return DATE_LABELS()[ key ] || key;
};

/** Consecutive runs of the same group key (the server sorts so groups are contiguous). */
const toGroups = ( items, group ) => {
	const out = [];
	items.forEach( ( item ) => {
		const key = groupKey( item, group );
		const last = out[ out.length - 1 ];
		if ( last && last.key === key ) {
			last.items.push( item );
		} else {
			out.push( { key, items: [ item ] } );
		}
	} );
	return out;
};

export const EmptyState = ( { view, hasFilters, totalEver, onReset, onTest } ) => {
	if ( hasFilters ) {
		return (
			<div className="iib-empty">
				<span className="iib-empty__icon"><Icon name="search" size={ 24 } /></span>
				<p className="iib-empty__title">{ __( 'No inquiries match these filters.', 'icode-inquiry-inbox' ) }</p>
				<Button variant="secondary" className="iib-btn" onClick={ onReset }>
					{ __( 'Clear filters', 'icode-inquiry-inbox' ) }
				</Button>
			</div>
		);
	}
	if ( ! totalEver ) {
		const forms = data.forms || [];
		return (
			<div className="iib-empty">
				<span className="iib-empty__icon"><Icon name="inbox" size={ 24 } /></span>
				<p className="iib-empty__title">{ __( 'No inquiries yet', 'icode-inquiry-inbox' ) }</p>
				<p>{ __( 'Send a test inquiry through one of your forms to start the inbox.', 'icode-inquiry-inbox' ) }</p>
				<p className="iib-empty__actions">
					{ onTest && (
						<Button variant="primary" className="iib-btn" onClick={ onTest }>
							{ __( 'Create a test inquiry', 'icode-inquiry-inbox' ) }
						</Button>
					) }
					{ forms.map( ( f ) => (
						<a key={ f.id } className="components-button is-secondary iib-btn" href={ f.url }>
							{
								/* translators: %s: form plugin name */
								sprintf( __( 'Open %s forms', 'icode-inquiry-inbox' ), f.label )
							}
						</a>
					) ) }
				</p>
			</div>
		);
	}
	const messages = {
		needs_reply: [ __( 'All caught up!', 'icode-inquiry-inbox' ), __( 'Every inquiry has been answered.', 'icode-inquiry-inbox' ) ],
		overdue: [ __( 'Nothing overdue.', 'icode-inquiry-inbox' ), __( 'Every inquiry was answered within the reply target.', 'icode-inquiry-inbox' ) ],
		followup: [
			__( 'No offers to follow up.', 'icode-inquiry-inbox' ),
			sprintf(
				/* translators: %d: days */
				_n( 'Offers without an answer for more than %d day appear here.', 'Offers without an answer for more than %d days appear here.', data.followupDays || 3, 'icode-inquiry-inbox' ),
				data.followupDays || 3
			),
		],
		spam: [ __( 'No spam.', 'icode-inquiry-inbox' ), __( 'Suspicious submissions are moved here automatically.', 'icode-inquiry-inbox' ) ],
	};
	const [ title, text ] = messages[ view.base ] || [ __( 'Nothing here yet.', 'icode-inquiry-inbox' ), '' ];
	return (
		<div className="iib-empty">
			<span className="iib-empty__icon"><Icon name={ view.base === 'needs_reply' ? 'checkCircle' : 'inbox' } size={ 24 } /></span>
			<p className="iib-empty__title">{ title }</p>
			{ text && <p>{ text }</p> }
		</div>
	);
};

const Skeleton = () => (
	<ul className="iib-rows" aria-busy="true" aria-label={ __( 'Loading inquiries', 'icode-inquiry-inbox' ) }>
		{ [ 0, 1, 2, 3, 4, 5 ].map( ( i ) => (
			<li key={ i } className="iib-row is-skeleton" aria-hidden="true">
				<span className="iib-skel iib-skel--name" />
				<span className="iib-skel iib-skel--line" />
				<span className="iib-skel-row">
					<span className="iib-skel iib-skel--chip" />
					<span className="iib-skel iib-skel--chip" />
					<span className="iib-skel iib-skel--chip" />
				</span>
				<span className="iib-skel iib-skel--short" />
			</li>
		) ) }
	</ul>
);

const waitingText = ( item ) =>
	sprintf(
		/* translators: %s: duration like "2 h 10 min" */
		__( 'waiting %s', 'icode-inquiry-inbox' ),
		formatDuration( item.waiting_minutes )
	);

const Row = ( { item, view, selected, active, checked, canCheck, onOpen, onFocusRow, onCheck } ) => {
	const open = [ 'new', 'in_progress' ].includes( item.status ) && ! item.first_reply_at;
	const name = item.anonymised ? __( 'Anonymised', 'icode-inquiry-inbox' ) : item.name || item.email || __( '(no name)', 'icode-inquiry-inbox' );
	const dates =
		item.arrival_date &&
		( item.departure_date && item.departure_date !== item.arrival_date
			? `${ formatDate( item.arrival_date ) } – ${ formatDate( item.departure_date ) }`
			: formatDate( item.arrival_date ) );

	let marker = null;
	if ( open ) {
		marker = (
			<span className={ `iib-pill ${ item.overdue ? 'is-overdue' : 'is-waiting' }` } title={ item.overdue ? __( 'Waiting longer than the reply target', 'icode-inquiry-inbox' ) : undefined }>
				{ item.overdue && <span className="screen-reader-text">{ __( 'Overdue:', 'icode-inquiry-inbox' ) } </span> }
				{ waitingText( item ) }
			</span>
		);
	} else if ( item.followup ) {
		marker = <span className="iib-pill is-followup">{ __( 'Follow up', 'icode-inquiry-inbox' ) }</span>;
	} else if ( item.value !== null && item.status === 'won' ) {
		marker = <span className="iib-pill is-won">{ formatMoney( item.value, item.currency ) }</span>;
	}

	return (
		<li
			className={ [
				'iib-row',
				selected ? 'is-selected' : '',
				active ? 'is-active' : '',
				checked ? 'is-checked' : '',
				item.is_read ? '' : 'is-unread',
				item.overdue ? 'is-overdue' : '',
			].join( ' ' ) }
		>
			{ canCheck && (
				<input
					type="checkbox"
					className="iib-check iib-row__check"
					checked={ checked }
					onChange={ () => onCheck( item.id ) }
					aria-label={ sprintf(
						/* translators: %s: guest name */
						__( 'Select inquiry from %s', 'icode-inquiry-inbox' ),
						name
					) }
				/>
			) }
			<button
				type="button"
				className="iib-row__main"
				data-iib-row={ item.id }
				tabIndex={ active ? 0 : -1 }
				onClick={ () => onOpen( item.id ) }
				onFocus={ () => onFocusRow( item.id ) }
				aria-current={ selected ? 'true' : undefined }
			>
				<span className="iib-row__line1">
					<span className="iib-row__name">
						{ ! item.is_read && <span className="iib-unread-dot" aria-label={ __( 'Unread', 'icode-inquiry-inbox' ) } role="img" /> }
						<span className="iib-row__name-text">{ name }</span>
					</span>
					<time className="iib-row__time" dateTime={ item.created_at } title={ formatDateTime( item.created_at ) }>
						{ formatTime( item.created_at ) }
					</time>
				</span>
				<span className="iib-row__excerpt">{ item.anonymised ? '' : item.excerpt || item.form_name }</span>
				<span className="iib-row__chips">
					<SegmentChip slug={ item.segment } />
					<span className="iib-chip iib-chip--outline" title={ item.campaign || undefined }>
						{ channelLabel( item.channel ) }
					</span>
					<StatusPill status={ item.status } />
					{ 'email' === item.form_plugin && (
						<span className="iib-chip iib-chip--email" title={ __( 'Read from the form\'s notification email. Check the details.', 'icode-inquiry-inbox' ) }>
							{ __( 'From email', 'icode-inquiry-inbox' ) }
						</span>
					) }
					{ slotElements( 'list.chips', { item } ) }
				</span>
				<span className="iib-row__meta">
					<span className={ `iib-row__dates ${ dates ? '' : 'iib-muted' }` }>
						<Icon name="calendar" size={ 15 } />
						{ dates || __( 'No date', 'icode-inquiry-inbox' ) }
					</span>
					<span className="iib-row__guests" title={ __( 'Guests', 'icode-inquiry-inbox' ) }>
						<Icon name="users" size={ 15 } />
						{ item.guests ? formatNumber( item.guests ) : '–' }
						<span className="screen-reader-text"> { __( 'Guests', 'icode-inquiry-inbox' ) }</span>
					</span>
					<span className="iib-row__marker">{ marker }</span>
					{ slotElements( 'list.meta', { item } ) }
				</span>
			</button>
		</li>
	);
};

export default function InquiryList( props ) {
	const { view, items, loading, loadingMore, total, hasMore, onMore, group, sort, selectedId, activeId, checked, canCheck } = props;
	const sentinel = useRef( null );

	useEffect( () => {
		const el = sentinel.current;
		if ( ! el || ! hasMore || typeof window.IntersectionObserver === 'undefined' ) {
			return;
		}
		const io = new window.IntersectionObserver( ( entries ) => entries[ 0 ].isIntersecting && onMore(), { rootMargin: '400px' } );
		io.observe( el );
		return () => io.disconnect();
	}, [ hasMore, onMore, items.length ] );

	if ( loading && ! items.length ) {
		return <Skeleton />;
	}
	if ( ! items.length ) {
		return <EmptyState view={ view } hasFilters={ props.hasFilters } totalEver={ props.totalEver } onReset={ props.onReset } onTest={ props.onTest } />;
	}

	// Date groups only make sense when the list is sorted by time.
	const effectiveGroup = group === 'date' && ! [ 'waiting', 'received' ].includes( sort ) ? 'none' : group;
	const groups = effectiveGroup === 'none' ? [ { key: '', items } ] : toGroups( items, effectiveGroup );
	const rowProps = ( item ) => ( {
		item,
		view,
		selected: item.id === selectedId,
		active: item.id === ( activeId || items[ 0 ].id ),
		checked: checked.includes( item.id ),
		canCheck,
		onOpen: props.onOpen,
		onFocusRow: props.onFocusRow,
		onCheck: props.onCheck,
	} );

	return (
		<div className={ `iib-list ${ loading ? 'is-loading' : '' }` }>
			{ groups.map( ( g, i ) => (
				<section key={ `${ g.key }-${ i }` } className="iib-group" aria-label={ g.key ? groupLabel( g.key, effectiveGroup ) : undefined }>
					{ g.key && (
						<h3 className="iib-group__title">
							<span>{ groupLabel( g.key, effectiveGroup ) }</span>
							<span className="iib-group__count">
								{ sprintf(
									/* translators: %s: number of inquiries */
									_n( '%s inquiry', '%s inquiries', g.items.length, 'icode-inquiry-inbox' ),
									formatNumber( g.items.length )
								) }
							</span>
						</h3>
					) }
					<ul className="iib-rows">
						{ g.items.map( ( item ) => (
							<Row key={ item.id } { ...rowProps( item ) } />
						) ) }
					</ul>
				</section>
			) ) }
			<div className="iib-list__end" ref={ sentinel }>
				{ hasMore ? (
					<Button variant="secondary" className="iib-btn" onClick={ onMore } isBusy={ loadingMore } disabled={ loadingMore }>
						{ loadingMore
							? __( 'Loading…', 'icode-inquiry-inbox' )
							: sprintf(
									/* translators: 1: shown, 2: total */
									__( 'Load more (%1$s of %2$s shown)', 'icode-inquiry-inbox' ),
									formatNumber( items.length ),
									formatNumber( total )
							  ) }
					</Button>
				) : (
					items.length > 10 && (
						<span className="iib-muted">
							{ sprintf(
								/* translators: %s: number of inquiries */
								_n( 'All %s inquiry shown.', 'All %s inquiries shown.', total, 'icode-inquiry-inbox' ),
								formatNumber( total )
							) }
						</span>
					)
				) }
			</div>
		</div>
	);
}
