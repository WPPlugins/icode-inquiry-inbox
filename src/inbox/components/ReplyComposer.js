/**
 * Reply composer: guest language switch (independent of the admin language) and per-segment
 * templates. Placeholders are already filled in by the server.
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, SelectControl, TextControl, TextareaControl } from '@wordpress/components';
import { data } from '../../shared/format';
import Icon from '../../shared/icons';

export const GUEST_LANGUAGES = () => [
	{ value: 'de_DE', label: 'Deutsch' },
	{ value: 'en_US', label: 'English' },
];

const listFor = ( item, lang ) => ( item.templates && item.templates[ lang ] ) || [];

const pick = ( item, lang, slug ) => {
	const t = listFor( item, lang );
	return (
		t.find( ( x ) => x.slug === slug ) ||
		t.find( ( x ) => x.slug === item.segment ) ||
		t.find( ( x ) => x.slug === 'other' ) ||
		t[ 0 ] || { slug: '', subject: '', body: '' }
	);
};

export default function ReplyComposer( { item, onSend, onCancel } ) {
	const [ lang, setLang ] = useState( item.guest_language || 'de_DE' );
	const initial = pick( item, lang );
	const [ template, setTemplate ] = useState( initial.slug );
	const [ subject, setSubject ] = useState( initial.subject );
	const [ body, setBody ] = useState( initial.body );
	const [ edited, setEdited ] = useState( false );
	const [ sending, setSending ] = useState( false );
	const formRef = useRef( null );

	// Bring the composer into view (it opens in place of the action box, which may be scrolled away).
	useEffect( () => {
		const el = formRef.current;
		if ( ! el || ! el.scrollIntoView ) {
			return;
		}
		const reduce = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		el.scrollIntoView( { block: 'start', behavior: reduce ? 'auto' : 'smooth' } );
		const field = el.querySelector( 'textarea' );
		if ( field ) {
			field.focus( { preventScroll: true } );
		}
	}, [] );

	const options = [ { value: '', label: __( 'Blank', 'icode-inquiry-inbox' ) } ].concat(
		listFor( item, lang ).map( ( t ) => ( { value: t.slug, label: t.label } ) )
	);

	const apply = ( nextLang, slug ) => {
		const t = slug ? pick( item, nextLang, slug ) : { slug: '', subject: '', body: '' };
		setTemplate( t.slug );
		setSubject( t.subject );
		setBody( t.body );
		setEdited( false );
	};

	const changeLanguage = ( next ) => {
		// eslint-disable-next-line no-alert
		if ( edited && ! window.confirm( __( 'Switching the language replaces your text with the template in that language. Continue?', 'icode-inquiry-inbox' ) ) ) {
			return;
		}
		setLang( next );
		apply( next, template || item.segment );
	};

	const missing = /\{(name|arrival|departure|guests)\}/.test( subject + body ) || ( subject + body ).includes( '…' );

	const submit = ( e ) => {
		e.preventDefault();
		setSending( true );
		onSend( { subject, body, template, language: lang } ).catch( () => setSending( false ) );
	};

	const to = item.name ? `${ item.name } <${ item.email }>` : item.email;
	return (
		<form ref={ formRef } className="iib-reply" onSubmit={ submit } aria-labelledby="iib-reply-title">
			<div className="iib-reply__head">
				<h3 className="iib-reply__title" id="iib-reply-title">
					<Icon name="send" size={ 18 } />
					{ __( 'Write a reply', 'icode-inquiry-inbox' ) }
				</h3>
				<button type="button" className="iib-iconbtn" onClick={ onCancel } aria-label={ __( 'Close the reply', 'icode-inquiry-inbox' ) }>
					<Icon name="x" />
				</button>
			</div>
			<TextControl __nextHasNoMarginBottom label={ __( 'Send to', 'icode-inquiry-inbox' ) } value={ to } readOnly onChange={ () => {} } />
			<TextControl
				__nextHasNoMarginBottom
				label={ __( 'Replies from the guest go to …', 'icode-inquiry-inbox' ) }
				value={ data.currentUser.email }
				readOnly
				onChange={ () => {} }
				help={ __( 'Your own address, so the answer reaches you directly.', 'icode-inquiry-inbox' ) }
			/>
			<SelectControl
				__nextHasNoMarginBottom
				label={ __( 'Reply template', 'icode-inquiry-inbox' ) }
				value={ template }
				options={ options }
				onChange={ ( slug ) => apply( lang, slug ) }
			/>
			<SelectControl
				__nextHasNoMarginBottom
				label={ __( 'Guest language', 'icode-inquiry-inbox' ) }
				value={ lang }
				options={ GUEST_LANGUAGES() }
				onChange={ changeLanguage }
			/>
			<TextControl
				__nextHasNoMarginBottom
				label={ __( 'Subject', 'icode-inquiry-inbox' ) }
				value={ subject }
				onChange={ ( v ) => {
					setSubject( v );
					setEdited( true );
				} }
				required
			/>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Message', 'icode-inquiry-inbox' ) }
				value={ body }
				onChange={ ( v ) => {
					setBody( v );
					setEdited( true );
				} }
				rows={ 12 }
				required
				help={ __( 'Your signature is already at the end of the text. Change it under Settings → Language & signature.', 'icode-inquiry-inbox' ) }
			/>
			{ missing && (
				<p className="iib-reply__hint" role="status">
					{ __( 'The text still contains “…”: fill in the missing details (e.g. dates or your offer) before sending.', 'icode-inquiry-inbox' ) }
				</p>
			) }
			<div className="iib-reply__actions">
				<Button variant="secondary" className="iib-btn" onClick={ onCancel } disabled={ sending }>
					{ __( 'Cancel', 'icode-inquiry-inbox' ) }
				</Button>
				<Button variant="primary" className="iib-btn iib-btn--icon-text" type="submit" isBusy={ sending } disabled={ sending || ! subject.trim() || ! body.trim() }>
					<Icon name="send" size={ 17 } />
					<span>{ sending ? __( 'Sending…', 'icode-inquiry-inbox' ) : __( 'Send reply', 'icode-inquiry-inbox' ) }</span>
				</Button>
			</div>
		</form>
	);
}
