/**
 * Settings: General, Segments & templates, Access, Privacy, Form plugins.
 */
import { useState, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	Modal,
} from '@wordpress/components';
import { api, errorMessage } from '../shared/api';
import { data } from '../shared/format';
import IndustryPanel, { changeText } from './IndustryPanel';
import SegmentEditor from './SegmentEditor';
import FormPluginsTab from './FormPluginsTab';
import { slot, slotElements } from '../shared/slots';
import { ProHint, MigrationNotice } from '../shared/ProHint';
import Icon from '../shared/icons';
import { PageHead } from '../shared/Shell';

const Field = ( { children } ) => <div className="iib-field">{ children }</div>;

export default function SettingsApp() {
	const [ payload, setPayload ] = useState( null );
	const [ settings, setSettings ] = useState( null );
	const [ segments, setSegments ] = useState( [] );
	const [ segmentMoves, setSegmentMoves ] = useState( {} );
	const [ dirty, setDirty ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ resetOpen, setResetOpen ] = useState( false );
	const [ version, setVersion ] = useState( 0 );
	const [ tab, setTab ] = useState( () => window.location.hash.replace( '#', '' ) || 'general' );
	const [ industryBusy, setIndustryBusy ] = useState( false );
	// Settings sections of extensions: [{ key, from( payload ), to( value ), always }].
	const [ ext, setExtState ] = useState( {} );
	const [ extDirty, setExtDirty ] = useState( {} );

	const apply = ( res ) => {
		setPayload( res );
		setSettings( res.settings );
		setSegments( res.segments );
		setSegmentMoves( {} );
		const next = {};
		slot( 'settings.sections', [] ).forEach( ( sec ) => {
			next[ sec.key ] = sec.from ? sec.from( res ) : res[ sec.key ];
		} );
		setExtState( next );
		setExtDirty( {} );
		setDirty( false );
	};

	useEffect( () => {
		api.settings()
			.then( apply )
			.catch( ( e ) => setNotice( { status: 'error', text: errorMessage( e ) } ) );
	}, [] );

	useEffect( () => {
		const warn = ( e ) => {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	if ( ! settings ) {
		return (
			<div className="iib-settings">
				<PageHead eyebrow="Inquiry Inbox" title={ __( 'Settings', 'icode-inquiry-inbox' ) } subtitle={ __( 'Adapt Inquiry Inbox to the way your business works.', 'icode-inquiry-inbox' ) } />
				{ notice ? (
					<div className="iib-error-state" role="alert">
						<Icon name="alert" size={ 24 } />
						<p className="iib-error-state__title">{ __( 'The settings could not be loaded', 'icode-inquiry-inbox' ) }</p>
						<p>{ notice.text }</p>
						<Button variant="primary" className="iib-btn" onClick={ () => window.location.reload() }>
							{ __( 'Try again', 'icode-inquiry-inbox' ) }
						</Button>
					</div>
				) : (
					<div className="iib-settings__layout" aria-busy="true">
						<div className="iib-settings__nav">
							{ [ 0, 1, 2, 3, 4, 5, 6 ].map( ( i ) => (
								<span key={ i } className="iib-skel iib-skel--line" style={ { width: '80%' } } />
							) ) }
						</div>
						<div className="iib-settings__panel">
							<span className="iib-skel iib-skel--title" />
							<span className="iib-skel iib-skel--line" />
							<span className="iib-skel iib-skel--box" style={ { marginTop: 24 } } />
						</div>
					</div>
				) }
			</div>
		);
	}

	const setExt = ( key ) => ( value ) => {
		setExtState( ( e ) => ( { ...e, [ key ]: 'function' === typeof value ? value( e[ key ] ) : value } ) );
		setExtDirty( ( d ) => ( { ...d, [ key ]: true } ) );
		setDirty( true );
	};

	const set = ( key ) => ( value ) => {
		setSettings( ( s ) => ( { ...s, [ key ]: value } ) );
		setDirty( true );
	};

	const save = () => {
		setSaving( true );
		setNotice( null );
		const sections = {};
		slot( 'settings.sections', [] ).forEach( ( sec ) => {
			if ( sec.always || extDirty[ sec.key ] ) {
				sections[ sec.key ] = sec.to ? sec.to( ext[ sec.key ] ) : ext[ sec.key ];
			}
		} );
		api.saveSettings( { settings, segments, ...sections, segment_moves: segmentMoves } )
			.then( ( res ) => {
				apply( res );
				setNotice( { status: 'success', text: __( 'Settings saved.', 'icode-inquiry-inbox' ) } );
			} )
			.catch( ( e ) =>
				setNotice( {
					status: 'error',
					text: errorMessage( e ),
					list: e && e.data && Array.isArray( e.data.errors ) && e.data.errors.length > 1 ? e.data.errors : null,
				} )
			)
			.finally( () => setSaving( false ) );
	};

	const applyIndustries = ( industries ) => {
		setIndustryBusy( true );
		api.applyIndustries( industries )
			.then( ( res ) => {
				apply( res );
				setVersion( ( v ) => v + 1 );
				setNotice( { status: 'success', text: changeText( res.changes ) } );
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: errorMessage( e ) } ) )
			.finally( () => setIndustryBusy( false ) );
	};

	const reset = ( industries ) => {
		setResetOpen( false );
		api.resetSegments( industries )
			.then( ( res ) => {
				apply( res );
				setVersion( ( v ) => v + 1 );
				setNotice( { status: 'success', text: __( 'Segments reset to the preset.', 'icode-inquiry-inbox' ) } );
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: errorMessage( e ) } ) );
	};

	const toggleRole = ( slug, on ) => {
		const roles = new Set( settings.access_roles );
		if ( on ) {
			roles.add( slug );
		} else {
			roles.delete( slug );
		}
		set( 'access_roles' )( [ ...roles ] );
	};

	const tabs = [
		{ name: 'general', icon: 'gear', title: __( 'General', 'icode-inquiry-inbox' ), desc: __( 'Reply target, follow-ups, notifications and export.', 'icode-inquiry-inbox' ) },
		{ name: 'replies', icon: 'globe', title: __( 'Language & signature', 'icode-inquiry-inbox' ), desc: __( 'Guest language, sender details and signatures of replies.', 'icode-inquiry-inbox' ) },
		{ name: 'segments', icon: 'tag', title: __( 'Segments & templates', 'icode-inquiry-inbox' ), desc: __( 'How inquiries are sorted, who is responsible and the reply templates.', 'icode-inquiry-inbox' ) },
		{ name: 'access', icon: 'users', title: __( 'Team', 'icode-inquiry-inbox' ), desc: __( 'Who may see inquiries.', 'icode-inquiry-inbox' ) },
		{ name: 'privacy', icon: 'shield', title: __( 'Privacy', 'icode-inquiry-inbox' ), desc: __( 'Consent, retention and anonymisation.', 'icode-inquiry-inbox' ) },
		{ name: 'forms', icon: 'plug', title: __( 'Form plugins', 'icode-inquiry-inbox' ), desc: __( 'Which plugins and forms are captured, spam, the email fallback and duplicate emails.', 'icode-inquiry-inbox' ) },
	];
	// Context for the extension points (Inquiry Inbox Pro adds tabs and sections).
	const ctx = {
		payload,
		setPayload,
		settings,
		set,
		segments,
		ext,
		setExt,
		// Replace a section value without marking it as changed (e.g. after a server action).
		replaceExt: ( key, value ) => setExtState( ( e ) => ( { ...e, [ key ]: value } ) ),
		extDirty,
		dirty,
		setNotice,
		apply,
		version,
		bumpVersion: () => setVersion( ( v ) => v + 1 ),
	};
	// Extension tabs: { name, icon, title, desc, after, render( ctx ) }.
	slot( 'settings.tabs', [], ctx ).forEach( ( t ) => {
		const at = t.after ? tabs.findIndex( ( x ) => x.name === t.after ) : -1;
		tabs.splice( at >= 0 ? at + 1 : tabs.length, 0, t );
	} );
	const current = tabs.find( ( t ) => t.name === tab ) || tabs[ 0 ];
	const openTab = ( name ) => {
		setTab( name );
		window.history.replaceState( null, '', `${ window.location.pathname }${ window.location.search }#${ name }` );
	};

	const general = (
		<div className="iib-panel">
			<h2>{ __( 'Reply target', 'icode-inquiry-inbox' ) }</h2>
			<Field>
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					min={ 1 }
					label={ __( 'Mark inquiries as overdue after (minutes)', 'icode-inquiry-inbox' ) }
					help={ __( 'Overdue inquiries turn red in the list. Default: 120 (2 hours).', 'icode-inquiry-inbox' ) }
					value={ String( settings.threshold_minutes ) }
					onChange={ ( v ) => set( 'threshold_minutes' )( parseInt( v, 10 ) || 1 ) }
				/>
			</Field>
			<Field>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Default currency for booking values', 'icode-inquiry-inbox' ) }
					value={ settings.currency }
					options={ payload.currencies.map( ( c ) => ( { value: c, label: c } ) ) }
					onChange={ set( 'currency' ) }
				/>
			</Field>

			<Field>
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					min={ 1 }
					label={ __( 'Follow up on offers after (days)', 'icode-inquiry-inbox' ) }
					help={ __( 'Inquiries in "Offer sent" for longer than this appear in the Follow up view. Default: 3.', 'icode-inquiry-inbox' ) }
					value={ String( settings.followup_days ) }
					onChange={ ( v ) => set( 'followup_days' )( Math.max( 1, parseInt( v, 10 ) || 3 ) ) }
				/>
			</Field>

			<h2>{ __( 'CSV export', 'icode-inquiry-inbox' ) }</h2>
			<Field>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Column separator', 'icode-inquiry-inbox' ) }
					help={ __( 'Automatic uses a semicolon for German, Austrian, Swiss and Croatian sites (what Excel expects there) and a comma otherwise.', 'icode-inquiry-inbox' ) }
					value={ settings.csv_delimiter }
					options={ [
						{ value: 'auto', label: __( 'Automatic (by site language)', 'icode-inquiry-inbox' ) },
						{ value: ';', label: __( 'Semicolon ( ; )', 'icode-inquiry-inbox' ) },
						{ value: ',', label: __( 'Comma ( , )', 'icode-inquiry-inbox' ) },
					] }
					onChange={ set( 'csv_delimiter' ) }
				/>
			</Field>

			<h2>{ __( 'Notifications', 'icode-inquiry-inbox' ) }</h2>
			<Field>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Email about each new inquiry', 'icode-inquiry-inbox' ) }
					checked={ settings.notify_new }
					onChange={ set( 'notify_new' ) }
				/>
			</Field>
			<Field>
				<TextControl
					__nextHasNoMarginBottom
					type="email"
					label={ __( 'Email address for new inquiries', 'icode-inquiry-inbox' ) }
					help={ __( 'Leave empty to use the site admin email.', 'icode-inquiry-inbox' ) }
					value={ settings.fallback_email }
					onChange={ set( 'fallback_email' ) }
				/>
			</Field>

			{ slotElements( 'settings.panel.general', ctx ) }
			<ProHint text={ __( 'Inquiry Inbox Pro adds phone, Slack, Teams and Telegram alerts, reminders, escalation steps and a webhook.', 'icode-inquiry-inbox' ) } />
		</div>
	);

	const segmentsTab = (
		<div className="iib-panel">
			<p className="iib-intro">
				{ __( 'Each new inquiry is scored against every segment and goes to the highest score: a keyword in the message counts 10 points, in a subject field 5 and in other answers 3; "specific topic" segments get a bonus of 30 when a keyword matches in the message or subject; field names count 2 points and a form-name rule 1 point. A segment needs at least 3 points or a matching form-name rule, otherwise the inquiry goes to "Other". On a tie, the segment higher in the list wins. The activity log of every inquiry shows why it was sorted where it is. Use * as a wildcard: "zimmer*" matches Zimmerpreis, "*zimmer" matches Doppelzimmer. Case and umlauts are ignored.', 'icode-inquiry-inbox' ) }
			</p>
			<IndustryPanel
				key={ `ind-${ version }` }
				industries={ payload.industries || [] }
				active={ payload.industry_ids || [] }
				dirty={ dirty }
				busy={ industryBusy }
				onApply={ applyIndustries }
			/>
			<SegmentEditor
				key={ version }
				segments={ segments }
				onChange={ ( next ) => {
					setSegments( next );
					setDirty( true );
				} }
				ctx={ ctx }
				counts={ payload.segment_counts || {} }
				onDeleted={ ( slug, target ) => setSegmentMoves( ( m ) => ( { ...m, [ slug ]: target } ) ) }
			/>
			<p>
				<Button variant="link" isDestructive onClick={ () => setResetOpen( true ) }>
					{ __( 'Reset segments to a preset…', 'icode-inquiry-inbox' ) }
				</Button>
			</p>
			<ProHint text={ __( 'Inquiry Inbox Pro adds your own inquiry fields (e.g. room type or budget), a default priority and a responsible person per segment.', 'icode-inquiry-inbox' ) } />
		</div>
	);

	const access = (
		<div className="iib-panel">
			<p className="iib-intro">
				{ __( 'Give reception staff the "Inquiry Agent" role: they can see and answer inquiries but cannot edit pages, posts or settings.', 'icode-inquiry-inbox' ) }{ ' ' }
				<a href={ data.urls.newUser }>{ __( 'Add a user', 'icode-inquiry-inbox' ) }</a>
			</p>
			<h2>{ __( 'Roles with inbox access', 'icode-inquiry-inbox' ) }</h2>
			{ payload.roles.map( ( r ) => (
				<CheckboxControl
					__nextHasNoMarginBottom
					key={ r.slug }
					label={ r.label }
					help={ r.locked ? __( 'Always has access.', 'icode-inquiry-inbox' ) : undefined }
					checked={ r.locked || settings.access_roles.includes( r.slug ) }
					disabled={ r.locked }
					onChange={ ( on ) => toggleRole( r.slug, on ) }
				/>
			) ) }
			<p className="iib-muted">{ __( 'Only administrators can change these settings.', 'icode-inquiry-inbox' ) }</p>
			{ slotElements( 'settings.panel.access', ctx ) }
			<ProHint text={ __( 'Inquiry Inbox Pro adds assignment, “Take over”, teams with working hours and substitutes, and reports per team.', 'icode-inquiry-inbox' ) } />
		</div>
	);

	const privacy = (
		<div className="iib-panel">
			<h2>{ __( 'Cookie consent', 'icode-inquiry-inbox' ) }</h2>
			<Field>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Wait for consent before tracking the source', 'icode-inquiry-inbox' ) }
					help={ __( 'Turn on if your site uses a cookie banner. Inquiries are always saved; without consent their source shows as "No data".', 'icode-inquiry-inbox' ) }
					checked={ settings.wait_for_consent }
					onChange={ set( 'wait_for_consent' ) }
				/>
			</Field>
			{ settings.wait_for_consent && (
				<div className="iib-help-box">
					<p>
						<strong>{ __( 'Connect your banner in one step:', 'icode-inquiry-inbox' ) }</strong>{ ' ' }
						{ __( 'add this line to the code your banner runs when a visitor accepts the Statistics or Marketing category:', 'icode-inquiry-inbox' ) }
					</p>
					<code>window.InquiryInbox &amp;&amp; InquiryInbox.grantConsent();</code>
					<p>{ __( 'Borlabs Cookie and Real Cookie Banner have an "opt-in code" field for this. For Cookiebot, Complianz and CookieYes, ready-made snippets are in README.md.', 'icode-inquiry-inbox' ) }</p>
				</div>
			) }

			<h2>{ __( 'Stored data', 'icode-inquiry-inbox' ) }</h2>
			<Field>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'IP addresses', 'icode-inquiry-inbox' ) }
					value={ settings.ip_mode }
					options={ [
						{ value: 'none', label: __( 'Do not store (recommended)', 'icode-inquiry-inbox' ) },
						{ value: 'anonymised', label: __( 'Store anonymised (last part removed)', 'icode-inquiry-inbox' ) },
					] }
					onChange={ set( 'ip_mode' ) }
				/>
			</Field>
			<Field>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'When erasing personal data (Tools → Erase Personal Data)', 'icode-inquiry-inbox' ) }
					help={ __( 'Anonymise removes name, email, phone, message, all form fields, click IDs, IP, notes and reply texts, and keeps segment, channel, campaign, status, value, dates and guest count, so reports stay correct.', 'icode-inquiry-inbox' ) }
					value={ settings.erase_mode }
					options={ [
						{ value: 'anonymise', label: __( 'Anonymise (keep statistics)', 'icode-inquiry-inbox' ) },
						{ value: 'delete', label: __( 'Delete completely', 'icode-inquiry-inbox' ) },
					] }
					onChange={ set( 'erase_mode' ) }
				/>
			</Field>
			<Field>
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					min={ 0 }
					label={ __( 'Delete closed inquiries after (days)', 'icode-inquiry-inbox' ) }
					help={ __( 'Booked/Won, Lost and Spam inquiries are deleted this many days after their last change. 0 = keep forever.', 'icode-inquiry-inbox' ) }
					value={ String( settings.retention_days ) }
					onChange={ ( v ) => set( 'retention_days' )( Math.max( 0, parseInt( v, 10 ) || 0 ) ) }
				/>
			</Field>
			<Field>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Delete all inquiries and settings when the plugin is deleted', 'icode-inquiry-inbox' ) }
					checked={ settings.delete_on_uninstall }
					onChange={ set( 'delete_on_uninstall' ) }
				/>
			</Field>
			<p className="iib-muted">
				{ __( 'Guests can request their data: use Tools → Export Personal Data / Erase Personal Data with their email address.', 'icode-inquiry-inbox' ) }
			</p>
		</div>
	);

	const replies = (
		<div className="iib-panel">
			<p className="iib-intro">
				{ __( 'Replies to guests are written in the guest\'s language, independent of the language of this admin screen. German templates use the formal "Sie".', 'icode-inquiry-inbox' ) }
			</p>
			<Field>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Default guest language', 'icode-inquiry-inbox' ) }
					help={ __( 'Can be changed for each inquiry in the reply box.', 'icode-inquiry-inbox' ) }
					value={ settings.guest_language }
					options={ [
						{ value: 'auto', label: __( 'Same as the site language', 'icode-inquiry-inbox' ) },
						{ value: 'de_DE', label: 'Deutsch' },
						{ value: 'en_US', label: 'English' },
					] }
					onChange={ set( 'guest_language' ) }
				/>
			</Field>
			<h2>{ __( 'Signature', 'icode-inquiry-inbox' ) }</h2>
			<div className="iib-grid-2">
				<TextControl __nextHasNoMarginBottom label={ __( 'Hotel name', 'icode-inquiry-inbox' ) } placeholder={ payload.defaults.hotel_name } value={ settings.hotel_name } onChange={ set( 'hotel_name' ) } />
				<TextControl __nextHasNoMarginBottom type="tel" label={ __( 'Phone', 'icode-inquiry-inbox' ) } value={ settings.hotel_phone } onChange={ set( 'hotel_phone' ) } />
				<TextControl __nextHasNoMarginBottom type="url" label={ __( 'Website', 'icode-inquiry-inbox' ) } placeholder={ payload.defaults.website } value={ settings.website } onChange={ set( 'website' ) } />
			</div>
			<div className="iib-grid-2">
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Signature (Deutsch)', 'icode-inquiry-inbox' ) }
					rows={ 6 }
					value={ settings.signature_de_DE }
					onChange={ set( 'signature_de_DE' ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Signature (English)', 'icode-inquiry-inbox' ) }
					rows={ 6 }
					value={ settings.signature_en_US }
					onChange={ set( 'signature_en_US' ) }
				/>
			</div>
			<p className="iib-muted">
				{ __( 'Placeholders: {sender_name} (display name of the person replying), {hotel_name}, {hotel_phone}, {website}. Lines with an empty placeholder are left out. Templates insert the signature with {signature}.', 'icode-inquiry-inbox' ) }
			</p>
		</div>
	);

	const forms = (
		<>
			<FormPluginsTab
				plugins={ payload.form_plugins || [] }
				log={ payload.health_log || [] }
				ctx={ ctx }
				settings={ settings }
				set={ set }
				onChecked={ ( res ) => setPayload( { ...payload, ...res } ) }
			/>
			<div className="iib-panel">
				<h2>{ __( 'Duplicate emails', 'icode-inquiry-inbox' ) }</h2>
				<Field>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Turn off the form plugins\' own admin emails (Inquiry Inbox notifications only)', 'icode-inquiry-inbox' ) }
						help={ __( 'Contact Form 7 and WPForms stop emailing the hotel; you get the Inquiry Inbox notification instead. Confirmation emails to the guest are never turned off. Switch this off again at any time to restore the original emails.', 'icode-inquiry-inbox' ) }
						checked={ settings.suppress_form_mail }
						onChange={ set( 'suppress_form_mail' ) }
					/>
				</Field>
				{ settings.suppress_form_mail && (
					<Notice status="warning" isDismissible={ false }>
						{ settings.notify_new
							? __( 'From now on, new inquiries are announced only by Inquiry Inbox. Make sure the email for new inquiries is correct (General → Notifications).', 'icode-inquiry-inbox' )
							: __( 'Careful: Inquiry Inbox notifications are switched off (General → Notifications). With this setting on, nobody gets an email about new inquiries.', 'icode-inquiry-inbox' ) }
					</Notice>
				) }
			</div>
		</>
	);

	const content = { general, segments: segmentsTab, replies, access, privacy, forms };

	return (
		<div className="iib-settings">
			<PageHead
				eyebrow="Inquiry Inbox"
				title={ __( 'Settings', 'icode-inquiry-inbox' ) }
				subtitle={ __( 'Adapt Inquiry Inbox to the way your business works.', 'icode-inquiry-inbox' ) }
				actions={
					<Button variant={ dirty ? 'primary' : 'secondary' } className="iib-btn iib-btn--icon-text iib-savebtn" onClick={ save } isBusy={ saving } disabled={ saving || ! dirty }>
						<Icon name={ dirty ? 'save' : 'check' } size={ 17 } />
						<span>{ dirty ? __( 'Save changes', 'icode-inquiry-inbox' ) : __( 'Saved', 'icode-inquiry-inbox' ) }</span>
					</Button>
				}
			/>
			<MigrationNotice />
			{ slotElements( 'page.notices', { page: 'settings' } ) }
			{ notice && (
				<Notice status={ notice.status } onRemove={ () => setNotice( null ) }>
					<p>{ notice.text }</p>
					{ notice.list && (
						<ul className="iib-error-list">
							{ notice.list.map( ( m, i ) => (
								<li key={ i }>{ m }</li>
							) ) }
						</ul>
					) }
				</Notice>
			) }
			<div className="iib-settings__layout">
				<nav className="iib-settings__nav" aria-label={ __( 'Settings sections', 'icode-inquiry-inbox' ) }>
					<ul>
						{ tabs.map( ( t ) => (
							<li key={ t.name }>
								<button
									type="button"
									className={ `iib-snav ${ current.name === t.name ? 'is-active' : '' }` }
									aria-current={ current.name === t.name ? 'page' : undefined }
									onClick={ () => openTab( t.name ) }
								>
									<Icon name={ t.icon } size={ 17 } />
									<span>{ t.title }</span>
								</button>
							</li>
						) ) }
					</ul>
				</nav>
				<section className="iib-settings__panel" aria-labelledby="iib-settings-title">
					<header className="iib-settings__panelhead">
						<div>
							<h2 className="iib-settings__title" id="iib-settings-title">{ current.title }</h2>
							<p className="iib-settings__desc">{ current.desc }</p>
						</div>
						<span className={ `iib-chip ${ dirty ? 'iib-chip--unsaved' : 'iib-chip--saved' }` } aria-live="polite">
							{ dirty ? __( 'Unsaved changes', 'icode-inquiry-inbox' ) : __( 'All changes saved', 'icode-inquiry-inbox' ) }
						</span>
					</header>
					{ current.render ? current.render( ctx ) : content[ current.name ] }
				</section>
			</div>
			{ dirty && (
				<div className="iib-savebar">
					<span className="iib-muted">{ __( 'Unsaved changes', 'icode-inquiry-inbox' ) }</span>
					<Button variant="primary" className="iib-btn" onClick={ save } isBusy={ saving } disabled={ saving }>
						{ __( 'Save settings', 'icode-inquiry-inbox' ) }
					</Button>
				</div>
			) }
			{ resetOpen && (
				<Modal title={ __( 'Reset segments?', 'icode-inquiry-inbox' ) } onRequestClose={ () => setResetOpen( false ) } size="small">
					<p>{ __( 'This replaces all segments, keywords, reply targets and templates with the presets of the chosen industries. Your own segments are removed. Existing inquiries keep their segment.', 'icode-inquiry-inbox' ) }</p>
					<p className="iib-muted">
						{ ( payload.industries || [] )
							.filter( ( i ) => ( payload.industry_ids || [] ).includes( i.id ) )
							.map( ( i ) => i.label )
							.join( ' + ' ) }
					</p>
					<div className="iib-modal-actions">
						<Button variant="tertiary" onClick={ () => setResetOpen( false ) }>{ __( 'Cancel', 'icode-inquiry-inbox' ) }</Button>
						<Button variant="primary" isDestructive onClick={ () => reset( payload.industry_ids || [ 'hotel' ] ) }>{ __( 'Reset segments', 'icode-inquiry-inbox' ) }</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
