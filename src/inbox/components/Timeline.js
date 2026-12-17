/**
 * Internal notes and activity timeline (newest first).
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, TextareaControl } from '@wordpress/components';
import { formatDateTime, statusLabel, segmentOf, formatMoney, channelLabel } from '../../shared/format';
import Icon from '../../shared/icons';
import { slot } from '../../shared/slots';

const who = ( e ) => e.user_name || __( 'System', 'icode-inquiry-inbox' );

/** Why an inquiry landed in its segment. Accepts the v0.3 object and the old "keyword: x" string. */
export const sortReason = ( segmentSlug, rule ) => {
	const label = segmentOf( segmentSlug ).label;
	let r = rule;
	if ( typeof r === 'string' ) {
		const [ type, ...rest ] = r.split( ': ' );
		r = { type, value: rest.join( ': ' ) };
	}
	if ( ! r || r.type === 'fallback' ) {
		/* translators: %s: segment */
		return sprintf( __( 'Sorted into %s: no rule matched', 'icode-inquiry-inbox' ), label );
	}
	let why;
	if ( r.type === 'keyword' ) {
		if ( ( r.where === 'answers' || r.where === 'subject' ) && r.field ) {
			why = sprintf(
				/* translators: 1: keyword, 2: form field label, e.g. "Betreff" */
				__( 'keyword “%1$s” in the field “%2$s”', 'icode-inquiry-inbox' ),
				r.value,
				r.field
			);
		} else if ( r.where === 'answers' || r.where === 'subject' ) {
			/* translators: %s: keyword */
			why = sprintf( __( 'keyword “%s” in the answers', 'icode-inquiry-inbox' ), r.value );
		} else {
			/* translators: %s: keyword */
			why = sprintf( __( 'keyword “%s” in the message', 'icode-inquiry-inbox' ), r.value );
		}
	} else if ( r.type === 'field' ) {
		/* translators: %s: field name */
		why = sprintf( __( 'form field “%s”', 'icode-inquiry-inbox' ), r.value );
	} else if ( r.type === 'form' && r.value ) {
		/* translators: %s: form name rule */
		why = sprintf( __( 'form name matches “%s”', 'icode-inquiry-inbox' ), r.value );
	} else if ( r.type === 'demo' ) {
		/* translators: %s: segment */
		return sprintf( __( 'Sorted into %s (demo data)', 'icode-inquiry-inbox' ), label );
	} else {
		/* translators: %s: segment */
		return sprintf( __( 'Sorted into %s', 'icode-inquiry-inbox' ), label );
	}
	/* translators: 1: segment, 2: reason */
	let text = sprintf( __( 'Sorted into %1$s: %2$s', 'icode-inquiry-inbox' ), label, why );
	if ( r.score !== undefined ) {
		text += r.runner
			? ' ' + sprintf(
				/* translators: 1: score, 2: second-best segment, 3: its score */
				__( '(score %1$d; next: %2$s %3$d)', 'icode-inquiry-inbox' ),
				r.score,
				r.runner.label || segmentOf( r.runner.slug ).label,
				r.runner.score
			)
			: ' ' + sprintf( /* translators: %d: score */ __( '(score %d)', 'icode-inquiry-inbox' ), r.score );
	}
	if ( r.weak ) {
		text += ' – ' + __( 'uncertain: nothing in the message matched, please check the segment', 'icode-inquiry-inbox' );
	}
	return text;
};

const describe = ( e ) => {
	const d = e.data || {};
	// Event types of extensions (e.g. alerts and escalations of Inquiry Inbox Pro).
	const ext = slot( 'timeline.describe', null, e, { who, ICONS } );
	if ( ext ) {
		return ext;
	}
	switch ( e.type ) {
		case 'created':
			return {
				icon: 'download',
				text: d.manual
					? sprintf(
							/* translators: 1: user, 2: source, e.g. "Phone" */
							__( 'Entered by %1$s (%2$s)', 'icode-inquiry-inbox' ),
							who( e ),
							d.form || ''
					  )
					: d.captured_from === 'email' && d.missed_plugin
					? sprintf(
							/* translators: %s: form name, e.g. "Fluent Forms: Contact" */
							__( 'Not captured directly – saved from the notification email of “%s”', 'icode-inquiry-inbox' ),
							d.form || '?'
					  )
					: d.captured_from === 'email'
					? sprintf(
							/* translators: %s: email subject used as form name */
							__( 'Captured from the notification email “%s”', 'icode-inquiry-inbox' ),
							d.form || '?'
					  )
					: sprintf(
							/* translators: %s: form name */
							__( 'Received via “%s”', 'icode-inquiry-inbox' ),
							d.form || '?'
					  ),
				extra: [
					d.segment_rule && d.segment_rule.type === 'manual'
						? sprintf(
								/* translators: %s: segment */
								__( 'Segment chosen by hand: %s', 'icode-inquiry-inbox' ),
								segmentOf( d.segment ).label
						  )
						: '',
					d.segment_rule && d.segment_rule.type === 'manual' ? '' : sortReason( d.segment, d.segment_rule ),
					d.spam_reasons
						? sprintf(
								/* translators: %s: reasons */
								__( 'Spam signals: %s', 'icode-inquiry-inbox' ),
								d.spam_reasons.map( ( r ) => ( 0 === String( r ).indexOf( 'plugin:' ) ? __( 'marked as spam by the form plugin', 'icode-inquiry-inbox' ) : r ) ).join( ', ' )
						  )
						: '',
				]
					.filter( Boolean )
					.join( ' · ' ),
			};
		case 'status_changed':
			return {
				icon: 'flag',
				text:
					d.from === d.to
						? /* translators: %s: user */
						  sprintf( __( '%s updated the value', 'icode-inquiry-inbox' ), who( e ) )
						: sprintf(
								/* translators: 1: user, 2: old status, 3: new status */
								__( '%1$s changed status from %2$s to %3$s', 'icode-inquiry-inbox' ),
								who( e ),
								statusLabel( d.from ),
								statusLabel( d.to )
						  ),
				extra: d.value !== undefined && d.value !== null ? formatMoney( d.value, d.currency ) : '',
			};
		case 'assigned':
			if ( d.reason === 'user_deleted' || d.reason === 'access_removed' ) {
				return {
					icon: 'admin-users',
					text:
						d.reason === 'user_deleted'
							? /* translators: %s: former user */
							  sprintf( __( 'Unassigned automatically: %s was deleted', 'icode-inquiry-inbox' ), d.from_name || __( 'a user', 'icode-inquiry-inbox' ) )
							: /* translators: %s: user */
							  sprintf( __( 'Unassigned automatically: %s no longer has inbox access', 'icode-inquiry-inbox' ), d.from_name || __( 'a user', 'icode-inquiry-inbox' ) ),
				};
			}
			return {
				icon: 'admin-users',
				text: d.to
					? /* translators: 1: user, 2: assignee */
					  sprintf( __( '%1$s assigned this to %2$s', 'icode-inquiry-inbox' ), who( e ), d.to_name )
					: /* translators: %s: user */
					  sprintf( __( '%s removed the assignment', 'icode-inquiry-inbox' ), who( e ) ),
			};
		case 'segment_changed':
			if ( d.deleted ) {
				return {
					icon: 'tag',
					text: sprintf(
						/* translators: 1: user, 2: deleted segment (internal name), 3: new segment */
						__( '%1$s deleted the segment “%2$s”; this inquiry moved to %3$s', 'icode-inquiry-inbox' ),
						who( e ),
						d.from,
						segmentOf( d.to ).label
					),
				};
			}
			return {
				icon: 'tag',
				text: sprintf(
					/* translators: 1: user, 2: old segment, 3: new segment */
					__( '%1$s moved this from %2$s to %3$s', 'icode-inquiry-inbox' ),
					who( e ),
					segmentOf( d.from ).label,
					segmentOf( d.to ).label
				),
			};
		case 'note':
			return { icon: 'edit', text: who( e ), body: d.note, isNote: true };
		case 'reply_sent':
			return {
				icon: 'email-alt',
				text: d.subject
					? sprintf(
							/* translators: 1: user, 2: subject */
							__( '%1$s sent a reply: “%2$s”', 'icode-inquiry-inbox' ),
							who( e ),
							d.subject
					  )
					: sprintf(
							/* translators: %s: user */
							__( '%s sent a reply', 'icode-inquiry-inbox' ),
							who( e )
					  ),
				body: d.body,
				collapsible: true,
			};
		case 'marked_replied':
			if ( d.external ) {
				return {
					icon: 'yes',
					/* translators: %s: source, e.g. outlook */
					text: sprintf( __( 'Reply reported by %s', 'icode-inquiry-inbox' ), d.via || __( 'an integration', 'icode-inquiry-inbox' ) ),
				};
			}
			return {
				icon: 'yes',
				/* translators: %s: user */
				text: sprintf( __( '%s marked this as replied', 'icode-inquiry-inbox' ), who( e ) ),
			};
		case 'notified':
			return {
				icon: 'bell',
				/* translators: %s: email address */
				text: sprintf( __( 'Notification sent to %s', 'icode-inquiry-inbox' ), d.to || '' ),
			};
		default:
			// Events of an extension that is not active: not shown.
			return null;
	}
};

export const ICONS = {
	'admin-users': 'user',
	bell: 'bell',
	clock: 'clock',
	download: 'inbox',
	edit: 'pencil',
	'email-alt': 'send',
	flag: 'tag',
	marker: 'spark',
	share: 'link',
	smartphone: 'phone',
	tag: 'tag',
	warning: 'alert',
	yes: 'check',
};

const Item = ( { e, info } ) => {
	const [ open, setOpen ] = useState( false );
	return (
		<li className={ `iib-event iib-event--${ e.type } ${ info.icon === 'warning' ? 'is-warning' : '' }` }>
			<span className="iib-event__icon">
				<Icon name={ ICONS[ info.icon ] || 'spark' } size={ 15 } />
			</span>
			<div className="iib-event__content">
				<p className="iib-event__text">{ info.text }</p>
				{ info.extra && <p className="iib-event__extra">{ info.extra }</p> }
				<time className="iib-event__time" dateTime={ e.created_at }>{ formatDateTime( e.created_at ) }</time>
				{ info.body && ! info.collapsible && <div className="iib-event__body">{ info.body }</div> }
				{ info.body && info.collapsible && (
					<>
						<Button variant="link" onClick={ () => setOpen( ! open ) }>
							{ open ? __( 'Hide message', 'icode-inquiry-inbox' ) : __( 'Show message', 'icode-inquiry-inbox' ) }
						</Button>
						{ open && <div className="iib-event__body">{ info.body }</div> }
					</>
				) }
			</div>
		</li>
	);
};

export default function Timeline( { events, canManage, onNote } ) {
	const [ note, setNote ] = useState( '' );
	const [ saving, setSaving ] = useState( false );

	const submit = ( ev ) => {
		ev.preventDefault();
		if ( ! note.trim() ) {
			return;
		}
		setSaving( true );
		onNote( note )
			.then( () => setNote( '' ) )
			.catch( () => {} )
			.finally( () => setSaving( false ) );
	};

	return (
		<section className="iib-dsection iib-timeline">
			<h3 className="iib-detail__h">{ __( 'Notes & history', 'icode-inquiry-inbox' ) }</h3>
			<p className="iib-dsection__sub">{ __( 'Internal notes are never sent to the guest.', 'icode-inquiry-inbox' ) }</p>
			{ canManage && (
				<form className="iib-note-form" onSubmit={ submit }>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Internal note', 'icode-inquiry-inbox' ) }
						hideLabelFromVision
						placeholder={ __( 'Only for your team: e.g. viewing agreed by phone …', 'icode-inquiry-inbox' ) }
						value={ note }
						onChange={ setNote }
						rows={ 3 }
					/>
					<Button variant="secondary" className="iib-btn iib-btn--soft iib-btn--icon-text" type="submit" isBusy={ saving } disabled={ saving || ! note.trim() }>
						<Icon name="plus" size={ 16 } />
						<span>{ __( 'Add note', 'icode-inquiry-inbox' ) }</span>
					</Button>
				</form>
			) }
			<ol className="iib-events">
				{ [ ...events ]
					.reverse()
					.map( ( e ) => ( { e, info: describe( e ) } ) )
					.filter( ( x ) => x.info )
					.map( ( { e, info } ) => (
						<Item key={ e.id } e={ e } info={ info } />
					) ) }
			</ol>
		</section>
	);
}
