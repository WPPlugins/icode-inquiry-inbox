/**
 * Hints at Inquiry Inbox Pro – only when Pro is not active. Informative and never in the way:
 * no disabled controls, at most one dismissible notice (WordPress.org guideline 11).
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/components';
import { data } from './format';
import { api } from './api';

const url = () => ( data.upsell && data.upsell.url ) || '';

/** Small "Pro" badge with one sentence and an optional link. */
export const ProHint = ( { text } ) =>
	data.pro ? null : (
		<p className="iib-prohint">
			<span className="iib-prohint__badge">Pro</span>
			<span>{ text }</span>
			{ url() && (
				<a href={ url() } target="_blank" rel="noopener noreferrer">
					{ __( 'Learn more', 'icode-inquiry-inbox' ) }
					<span className="screen-reader-text"> { __( '(opens in a new tab)', 'icode-inquiry-inbox' ) }</span>
				</a>
			) }
		</p>
	);

/** The one notice (after two weeks and 10 inquiries), closed for good per user. */
export const UpsellNotice = () => {
	const [ open, setOpen ] = useState( !! ( ! data.pro && data.upsell && data.upsell.notice ) );
	if ( ! open ) {
		return null;
	}
	const close = () => {
		setOpen( false );
		api.savePrefs( { upsell: 'hidden' } ).catch( () => {} );
	};
	return (
		<div className="iib-upsell" role="note">
			<span className="iib-prohint__badge">Pro</span>
			<p>
				{ __( 'Never miss an inquiry: Inquiry Inbox Pro alerts your team on phones, Slack, Teams or Telegram, escalates unanswered inquiries step by step and shows which channels bring bookings.', 'icode-inquiry-inbox' ) }{ ' ' }
				{ url() && (
					<a href={ url() } target="_blank" rel="noopener noreferrer">
						{ __( 'Learn more', 'icode-inquiry-inbox' ) }
						<span className="screen-reader-text"> { __( '(opens in a new tab)', 'icode-inquiry-inbox' ) }</span>
					</a>
				) }
			</p>
			<Button variant="tertiary" className="iib-upsell__close" onClick={ close } label={ __( 'Close and do not show again', 'icode-inquiry-inbox' ) } icon="no-alt" />
		</div>
	);
};

/** After the update from 0.x: link to the 1.0 check (until it is confirmed). */
export const MigrationNotice = () =>
	data.migration ? (
		<div className="iib-upsell iib-migration-notice" role="note">
			<p>
				{ __( 'Inquiry Inbox 1.0 is now the free Inquiry Inbox plus Inquiry Inbox Pro. Your data was moved; please check which features of this site need Pro.', 'icode-inquiry-inbox' ) }{ ' ' }
				<a href={ data.migration }>{ __( 'Open the update check', 'icode-inquiry-inbox' ) }</a>
			</p>
		</div>
	) : null;
