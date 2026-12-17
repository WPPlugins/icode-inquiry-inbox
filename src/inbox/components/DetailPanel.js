/**
 * Inquiry detail: contact, actions, facts, message, fields, source, reply and timeline.
 */
import { useState, useEffect } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, SelectControl, Notice, Modal, DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { api, errorMessage } from '../../shared/api';
import {
	data,
	formatDateTime,
	formatDate,
	formatMoney,
	formatDuration,
	nights,
	statusLabel,
	channelLabel,
	formatNumber,
} from '../../shared/format';
import Icon from '../../shared/icons';
import { SegmentChip, StatusPill } from '../../shared/Chips';
import ReplyComposer from './ReplyComposer';
import SourceCard from './SourceCard';
import Timeline from './Timeline';
import WonValueModal from './WonValueModal';
import { slotElements } from '../../shared/slots';

const Fact = ( { label, children } ) => (
	<div className="iib-tile">
		<dt>{ label }</dt>
		<dd>{ children }</dd>
	</div>
);

export default function DetailPanel( { id, onClose, onChanged, onDeleted, startReply, onReplyStarted } ) {
	const [ item, setItem ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ wonOpen, setWonOpen ] = useState( false );
	const [ replyOpen, setReplyOpen ] = useState( false );
	const [ fieldsOpen, setFieldsOpen ] = useState( false );
	const [ confirmDelete, setConfirmDelete ] = useState( false );
	const [ askOffer, setAskOffer ] = useState( false );
	const canManage = data.currentUser && data.currentUser.canManage;

	useEffect( () => {
		let live = true;
		api.get( id )
			.then( ( res ) => {
				if ( live ) {
					setItem( res );
					onChanged( res, '', false );
				}
			} )
			.catch( ( e ) => live && setError( errorMessage( e ) ) );
		return () => {
			live = false;
		};
	}, [ id ] ); // eslint-disable-line react-hooks/exhaustive-deps

	// "r" in the list: open the reply box (also when this inquiry is already open).
	useEffect( () => {
		if ( startReply && item && canManage ) {
			setReplyOpen( true );
			onReplyStarted();
		}
	}, [ startReply, item ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const run = ( promise, message ) => {
		setBusy( true );
		setError( '' );
		return promise
			.then( ( res ) => {
				setItem( res );
				onChanged( res, message );
				return res;
			} )
			.catch( ( e ) => {
				setError( errorMessage( e ) );
				throw e;
			} )
			.finally( () => setBusy( false ) );
	};

	if ( error && ! item ) {
		return (
			<div className="iib-detail">
				<Button className="iib-back" onClick={ onClose }>
					<Icon name="back" size={ 17 } />
					{ __( 'Back', 'icode-inquiry-inbox' ) }
				</Button>
				<Notice status="error" isDismissible={ false }>{ error }</Notice>
			</div>
		);
	}
	if ( ! item ) {
		return (
			<div className="iib-detail is-loading" aria-busy="true" aria-label={ __( 'Loading inquiry', 'icode-inquiry-inbox' ) }>
				<div className="iib-detail__top">
					<span className="iib-skel iib-skel--title" />
					<span className="iib-skel iib-skel--short" />
					<span className="iib-skel-row">
						<span className="iib-skel iib-skel--chip" />
						<span className="iib-skel iib-skel--chip" />
						<span className="iib-skel iib-skel--chip" />
					</span>
				</div>
				<div className="iib-dsection">
					<span className="iib-skel iib-skel--box" />
					<div className="iib-tiles">
						{ [ 0, 1, 2, 3, 4, 5 ].map( ( i ) => (
							<span key={ i } className="iib-skel iib-skel--tile" />
						) ) }
					</div>
					<span className="iib-skel iib-skel--line" />
					<span className="iib-skel iib-skel--line" />
				</div>
			</div>
		);
	}

	const statusOptions = Object.entries( data.statuses ).map( ( [ value, label ] ) => ( { value, label } ) );
	const segmentOptions = ( data.segments || [] ).filter( ( s ) => ! s.hidden || s.slug === item.segment ).map( ( s ) => ( { value: s.slug, label: s.label } ) );

	const onStatus = ( status ) => {
		if ( status === 'won' ) {
			setWonOpen( true );
			return;
		}
		run(
			api.update( id, { status } ),
			/* translators: %s: status label */
			sprintf( __( 'Status changed to %s.', 'icode-inquiry-inbox' ), statusLabel( status ) )
		).catch( () => {} );
	};

	const n = nights( item.arrival_date, item.departure_date );
	const open = [ 'new', 'in_progress' ].includes( item.status );
	const name = item.anonymised ? __( 'Anonymised', 'icode-inquiry-inbox' ) : item.name || item.email || __( '(no name)', 'icode-inquiry-inbox' );
	const tel = item.phone ? item.phone.replace( /[^\d+]/g, '' ) : '';

	const copyContact = () => {
		const text = [ item.name, item.email, item.phone ].filter( Boolean ).join( '\n' );
		const done = () => onChanged( null, __( 'Contact details copied.', 'icode-inquiry-inbox' ), false );
		if ( window.navigator.clipboard && window.isSecureContext ) {
			window.navigator.clipboard.writeText( text ).then( done ).catch( () => setError( __( 'Could not copy. Please select the text by hand.', 'icode-inquiry-inbox' ) ) );
		} else {
			const ta = document.createElement( 'textarea' );
			ta.value = text;
			ta.setAttribute( 'readonly', '' );
			ta.style.position = 'fixed';
			ta.style.opacity = '0';
			document.body.appendChild( ta );
			ta.select();
			try {
				document.execCommand( 'copy' ); // eslint-disable-line @wordpress/no-unsafe-wp-apis
				done();
			} catch ( e ) {}
			ta.remove();
		}
	};

	// Context for the extension points (Inquiry Inbox Pro adds priority, take-over, custom fields …).
	const ctx = { item, id, busy, run, canManage, open };

	// Values the field mapper guessed because the form uses generic labels ("Text", "Textarea").
	const created = ( item.events || [] ).find( ( e ) => 'created' === e.type );
	const guessed = ( created && created.data && created.data.guessed ) || [];
	const AutoChip = ( { field } ) =>
		guessed.includes( field ) ? (
			<span
				className="iib-chip iib-chip--auto"
				title={ __( 'The form has no clear label for this field, so Inquiry Inbox chose it from the submitted values. Check it against “All form fields”.', 'icode-inquiry-inbox' ) }
			>
				{ __( 'Detected automatically', 'icode-inquiry-inbox' ) }
			</span>
		) : null;

	const firstReply = item.first_reply_at
		? formatDuration( ( new Date( item.first_reply_at ) - new Date( item.created_at ) ) / 60000 )
		: '';

	return (
		<article className={ `iib-detail ${ replyOpen ? 'is-replying' : '' }` } aria-busy={ busy } aria-labelledby={ `iib-detail-name-${ id }` }>
			<header className="iib-detail__top">
				<Button className="iib-back" onClick={ onClose }>
					<Icon name="back" size={ 17 } />
					{ __( 'Back', 'icode-inquiry-inbox' ) }
				</Button>
				<div className="iib-detail__titlerow">
					<h2 className="iib-detail__name" id={ `iib-detail-name-${ id }` }>
						{ name }
					</h2>
					<AutoChip field="name" />
					{ canManage && (
						<DropdownMenu
							icon={ <Icon name="more" /> }
							label={ __( 'More actions', 'icode-inquiry-inbox' ) }
							toggleProps={ { className: 'iib-iconbtn' } }
							popoverProps={ { placement: 'bottom-end' } }
						>
							{ ( { onClose: close } ) => (
								<MenuGroup>
									{ item.status === 'spam' ? (
										<MenuItem
											onClick={ () => {
												close();
												run( api.notSpam( id ), __( 'Moved back to the inbox.', 'icode-inquiry-inbox' ) ).catch( () => {} );
											} }
										>
											{ __( 'Not spam', 'icode-inquiry-inbox' ) }
										</MenuItem>
									) : (
										<MenuItem
											onClick={ () => {
												close();
												run( api.update( id, { status: 'spam' } ), __( 'Moved to spam.', 'icode-inquiry-inbox' ) ).catch( () => {} );
											} }
										>
											{ __( 'Mark as spam', 'icode-inquiry-inbox' ) }
										</MenuItem>
									) }
									<MenuItem
										isDestructive
										onClick={ () => {
											close();
											setConfirmDelete( true );
										} }
									>
										{ __( 'Delete inquiry permanently', 'icode-inquiry-inbox' ) }
									</MenuItem>
								</MenuGroup>
							) }
						</DropdownMenu>
					) }
				</div>
				<p className="iib-detail__sub">
					{ sprintf(
						/* translators: 1: form name, 2: date and time, 3: inquiry number */
						__( '%1$s · %2$s · #%3$s', 'icode-inquiry-inbox' ),
						item.form_name || item.form_plugin_label,
						formatDateTime( item.created_at ),
						item.id
					) }
				</p>
				<div className="iib-detail__chips">
					<SegmentChip slug={ item.segment } />
					<span className="iib-chip iib-chip--outline">{ channelLabel( item.channel ) }</span>
					<StatusPill status={ item.status } />
					{ slotElements( 'detail.chips', ctx ) }
					{ item.anonymised && <span className="iib-chip iib-chip--anon">{ __( 'Anonymised', 'icode-inquiry-inbox' ) }</span> }
					{ 'email' === item.form_plugin && <span className="iib-chip iib-chip--email">{ __( 'Captured from email', 'icode-inquiry-inbox' ) }</span> }
					{ open && ! item.first_reply_at && (
						<span className={ `iib-pill ${ item.overdue ? 'is-overdue' : 'is-waiting' }` }>
							{ sprintf(
								/* translators: %s: duration */
								__( 'waiting %s', 'icode-inquiry-inbox' ),
								formatDuration( item.waiting_minutes )
							) }
						</span>
					) }
				</div>
				{ ( item.email || item.phone ) && (
					<div className="iib-contact">
						{ item.email && (
							<a className="iib-contact__btn" href={ `mailto:${ item.email }` } title={ item.email }>
								<Icon name="mail" size={ 17 } />
								<span>{ __( 'Email', 'icode-inquiry-inbox' ) }</span>
								<span className="screen-reader-text"> { item.email }</span>
							</a>
						) }
						{ item.phone && (
							<a className="iib-contact__btn" href={ `tel:${ tel }` } title={ item.phone }>
								<Icon name="phone" size={ 17 } />
								<span>{ __( 'Call', 'icode-inquiry-inbox' ) }</span>
								<span className="screen-reader-text"> { item.phone }</span>
							</a>
						) }
						<button type="button" className="iib-contact__btn" onClick={ copyContact } title={ __( 'Copy name, email and phone', 'icode-inquiry-inbox' ) }>
							<Icon name="copy" size={ 17 } />
							<span>{ __( 'Copy', 'icode-inquiry-inbox' ) }</span>
						</button>
					</div>
				) }
			</header>

			{ 'email' === item.form_plugin && (
				<div className="iib-note iib-detail__note">
					<Icon name="mail" size={ 16 } />
					<p>
						{ 0 === ( item.form_id || '' ).indexOf( 'missed-' )
							? __( 'The form plugin did not pass this submission on directly, so it was saved from its notification email. Names, dates and the message may be incomplete – check them before you reply.', 'icode-inquiry-inbox' )
							: __( 'This inquiry was read from the notification email of a form without a direct connection. Names, dates and the message may be incomplete – check them before you reply.', 'icode-inquiry-inbox' ) }
					</p>
				</div>
			) }

			{ slotElements( 'detail.top', ctx ) }

			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			{ replyOpen ? (
				<ReplyComposer
					item={ item }
					onCancel={ () => setReplyOpen( false ) }
					onSend={ ( payload ) =>
						run( api.reply( id, payload ), __( 'Reply sent.', 'icode-inquiry-inbox' ) ).then( () => {
							setReplyOpen( false );
							setAskOffer( true );
						} )
					}
				/>
			) : (
				canManage && (
					<section className="iib-actionbox" aria-label={ __( 'Actions', 'icode-inquiry-inbox' ) }>
						<div className="iib-actionbox__buttons">
							{ item.status !== 'spam' && (
								<Button
									variant="primary"
									className="iib-btn iib-btn--icon-text"
									onClick={ () => setReplyOpen( true ) }
									disabled={ ! item.email }
									title={ item.email ? undefined : __( 'No email address. Reply by phone and mark as replied.', 'icode-inquiry-inbox' ) }
								>
									<Icon name="send" size={ 17 } />
									<span>{ __( 'Reply', 'icode-inquiry-inbox' ) }</span>
								</Button>
							) }
							{ slotElements( 'detail.buttons', ctx ) }
							{ ! item.first_reply_at && open && (
								<Button
									variant="secondary"
									className="iib-btn iib-btn--icon-text"
									disabled={ busy }
									onClick={ () => run( api.markReplied( id ), __( 'Marked as replied.', 'icode-inquiry-inbox' ) ).catch( () => {} ) }
								>
									<Icon name="checkCircle" size={ 17 } />
									<span>{ __( 'Mark as replied', 'icode-inquiry-inbox' ) }</span>
								</Button>
							) }
							{ item.status === 'spam' && (
								<Button
									variant="secondary"
									className="iib-btn"
									disabled={ busy }
									onClick={ () => run( api.notSpam( id ), __( 'Moved back to the inbox.', 'icode-inquiry-inbox' ) ).catch( () => {} ) }
								>
									{ __( 'Not spam', 'icode-inquiry-inbox' ) }
								</Button>
							) }
						</div>
						<div className="iib-actionbox__selects">
							<SelectControl
								__nextHasNoMarginBottom
								label={ __( 'Status', 'icode-inquiry-inbox' ) }
								value={ item.status }
								options={ statusOptions.filter( ( o ) => o.value !== 'spam' || item.status === 'spam' ) }
								disabled={ busy }
								onChange={ ( v ) => v !== item.status && onStatus( v ) }
							/>
							{ slotElements( 'detail.selects', ctx ) }
							<SelectControl
								__nextHasNoMarginBottom
								label={ __( 'Segment', 'icode-inquiry-inbox' ) }
								value={ item.segment }
								options={ segmentOptions }
								disabled={ busy }
								onChange={ ( segment ) => run( api.update( id, { segment } ), __( 'Segment changed.', 'icode-inquiry-inbox' ) ).catch( () => {} ) }
							/>
						</div>
					</section>
				)
			) }

			{ askOffer && (
				<div className="iib-offer-prompt" role="status">
					<Icon name="checkCircle" size={ 20 } />
					<p>
						<strong>{ __( 'Reply sent.', 'icode-inquiry-inbox' ) }</strong> { __( 'Was this an offer?', 'icode-inquiry-inbox' ) }
					</p>
					<div className="iib-offer-prompt__actions">
						<Button
							variant="primary"
							onClick={ () => {
								setAskOffer( false );
								run( api.update( id, { status: 'offer_sent' } ), __( 'Status: Offer sent.', 'icode-inquiry-inbox' ) ).catch( () => {} );
							} }
						>
							{ __( 'Yes, offer sent', 'icode-inquiry-inbox' ) }
						</Button>
						<Button variant="tertiary" onClick={ () => setAskOffer( false ) }>
							{ __( 'No, keep "In progress"', 'icode-inquiry-inbox' ) }
						</Button>
					</div>
				</div>
			) }

			<section className="iib-dsection">
				<div className="iib-dsection__head">
					<h3 className="iib-detail__h">{ __( 'Inquiry details', 'icode-inquiry-inbox' ) }</h3>
					<div className="iib-dsection__actions">
						{ slotElements( 'detail.sectionActions', ctx ) }
						{ canManage && item.status === 'won' && (
							<Button variant="secondary" className="iib-btn iib-btn--sm iib-btn--icon-text" onClick={ () => setWonOpen( true ) }>
								<Icon name="pencil" size={ 15 } />
								<span>{ __( 'Edit value', 'icode-inquiry-inbox' ) }</span>
							</Button>
						) }
					</div>
				</div>
				<dl className="iib-tiles">
					<Fact label={ item.departure_date ? __( 'Arrival / date', 'icode-inquiry-inbox' ) : __( 'Date', 'icode-inquiry-inbox' ) }>{ item.arrival_date ? formatDate( item.arrival_date ) : '–' }</Fact>
					<Fact label={ __( 'Departure', 'icode-inquiry-inbox' ) }>{ item.departure_date ? formatDate( item.departure_date ) : '–' }</Fact>
					<Fact label={ __( 'Nights', 'icode-inquiry-inbox' ) }>{ n ? formatNumber( n ) : '–' }</Fact>
					<Fact label={ __( 'Guests', 'icode-inquiry-inbox' ) }>{ item.guests ? formatNumber( item.guests ) : '–' }</Fact>
					<Fact label={ __( 'Value', 'icode-inquiry-inbox' ) }>{ item.value !== null ? formatMoney( item.value, item.currency ) : '–' }</Fact>
					<Fact label={ __( 'First reply', 'icode-inquiry-inbox' ) }>
						{ item.first_reply_at ? (
							<span title={ formatDateTime( item.first_reply_at ) }>
								{ sprintf(
									/* translators: %s: duration */
									__( 'after %s', 'icode-inquiry-inbox' ),
									firstReply
								) }
							</span>
						) : (
							__( 'Open', 'icode-inquiry-inbox' )
						) }
					</Fact>
					{ slotElements( 'detail.tiles', ctx ) }
				</dl>
			</section>

			<section className="iib-dsection">
				<h3 className="iib-detail__h">
					{ __( 'Message from the guest', 'icode-inquiry-inbox' ) } <AutoChip field="message" />
				</h3>
				<p className="iib-dsection__sub">
					{ ( item.form_name || item.form_plugin_label ) + ' · ' + formatDateTime( item.created_at ) }
				</p>
				<div className="iib-message">
					{ item.anonymised ? <em className="iib-muted">{ __( 'The guest\'s data was removed.', 'icode-inquiry-inbox' ) }</em> : item.message || <em className="iib-muted">{ __( 'No message.', 'icode-inquiry-inbox' ) }</em> }
				</div>
				{ item.fields.length > 0 && (
					<>
						<button
							type="button"
							className="iib-disclosure"
							aria-expanded={ fieldsOpen }
							onClick={ () => setFieldsOpen( ! fieldsOpen ) }
						>
							{
								/* translators: %d: number of form fields */
								sprintf( __( 'All form fields (%d)', 'icode-inquiry-inbox' ), item.fields.length )
							}
							<Icon name="chevronDown" size={ 15 } />
						</button>
						{ fieldsOpen && (
							<table className="iib-fields">
								<tbody>
									{ item.fields.map( ( f, i ) => (
										<tr key={ i }>
											<th scope="row">{ f.label || f.key }</th>
											<td>{ f.value }</td>
										</tr>
									) ) }
								</tbody>
							</table>
						) }
					</>
				) }
			</section>

			<SourceCard item={ item } />

			{ slotElements( 'detail.sections', ctx ) }

			<Timeline
				events={ item.events }
				canManage={ canManage }
				onNote={ ( note ) => run( api.note( id, note ), __( 'Note added.', 'icode-inquiry-inbox' ) ) }
			/>

			{ wonOpen && (
				<WonValueModal
					initialValue={ item.value }
					initialCurrency={ item.currency || data.currency }
					onCancel={ () => setWonOpen( false ) }
					onSave={ ( value, currency ) => {
						setWonOpen( false );
						run(
							api.update( id, { status: 'won', value: value === null ? '' : value, currency } ),
							sprintf( /* translators: %s: status, e.g. Booked/Won */ __( 'Marked as %s.', 'icode-inquiry-inbox' ), data.statuses.won )
						).catch( () => {} );
					} }
				/>
			) }

			{ confirmDelete && (
				<Modal title={ __( 'Delete this inquiry?', 'icode-inquiry-inbox' ) } onRequestClose={ () => setConfirmDelete( false ) } size="small" className="iib-modal">
					<p>{ __( 'The inquiry and its timeline will be removed permanently. This cannot be undone.', 'icode-inquiry-inbox' ) }</p>
					<div className="iib-modal-actions">
						<Button variant="tertiary" onClick={ () => setConfirmDelete( false ) }>
							{ __( 'Cancel', 'icode-inquiry-inbox' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ () =>
								api.remove( id ).then( onDeleted ).catch( ( e ) => {
									setConfirmDelete( false );
									setError( errorMessage( e ) );
								} )
							}
						>
							{ __( 'Delete', 'icode-inquiry-inbox' ) }
						</Button>
					</div>
				</Modal>
			) }
		</article>
	);
}
