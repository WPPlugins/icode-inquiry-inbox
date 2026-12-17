/**
 * Settings → Form plugins: detected plugins and their forms, capture on/off per plugin and form,
 * counts and last capture, spam handling, email fallback and the "duplicate emails" switch.
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice, ToggleControl, SelectControl, Button, TextControl } from '@wordpress/components';
import { formatDateTime, formatNumber } from '../shared/format';
import Icon from '../shared/icons';
import { api, errorMessage } from '../shared/api';
import { slotElements } from '../shared/slots';
import { ProHint } from '../shared/ProHint';

export const EXCLUDED_REASONS = () => ( {
	newsletter: __( 'Newsletter form', 'icode-inquiry-inbox' ),
	login: __( 'Login form', 'icode-inquiry-inbox' ),
	registration: __( 'Registration form', 'icode-inquiry-inbox' ),
	search: __( 'Search form', 'icode-inquiry-inbox' ),
	comment: __( 'Comment form', 'icode-inquiry-inbox' ),
	password: __( 'Password form', 'icode-inquiry-inbox' ),
} );

const HEALTH = () => ( {
	ok: __( 'OK', 'icode-inquiry-inbox' ),
	warning: __( 'Warning', 'icode-inquiry-inbox' ),
	error: __( 'Error', 'icode-inquiry-inbox' ),
} );

/**
 * Status chip: OK / Warnung / Fehler. Never colour alone – the word is always shown, with an icon.
 *
 * @param {Object} props
 * @param {string} props.state ok|warning|error.
 * @param {string} props.title Optional tooltip.
 */
export const HealthChip = ( { state, title } ) => {
	if ( ! HEALTH()[ state ] ) {
		return null;
	}
	return (
		<span className={ `iib-chip iib-health iib-health--${ state }` } title={ title }>
			<Icon name={ 'ok' === state ? 'check' : 'alert' } size={ 13 } />
			{ HEALTH()[ state ] }
		</span>
	);
};

const lastText = ( iso ) => ( iso ? formatDateTime( iso ) : __( 'Not yet', 'icode-inquiry-inbox' ) );

const FormsTable = ( { plugin, choices, pluginOn, onForm } ) => {
	if ( ! plugin.forms.length ) {
		return (
			<p className="iib-muted iib-fp__none">
				{ plugin.fallback
					? __( 'No email captured yet. Each new set of form fields appears here as its own form.', 'icode-inquiry-inbox' )
					: __( 'No forms found yet. Forms you create in this plugin appear here automatically.', 'icode-inquiry-inbox' ) }
			</p>
		);
	}
	return (
		<div className="iib-table-wrap">
			<table className="iib-table iib-fp__table">
				<thead>
					<tr>
						<th scope="col">{ __( 'Form', 'icode-inquiry-inbox' ) }</th>
						<th scope="col" className="is-num">{ __( 'Captured', 'icode-inquiry-inbox' ) }</th>
						<th scope="col">{ __( 'Last captured', 'icode-inquiry-inbox' ) }</th>
						<th scope="col" className="iib-fp__switchcol">{ __( 'Capture', 'icode-inquiry-inbox' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ plugin.forms.map( ( f ) => {
						const explicit = choices.forms && Object.prototype.hasOwnProperty.call( choices.forms, f.id );
						const on = explicit ? !! choices.forms[ f.id ] : f.default_on;
						return (
							<tr key={ f.id } className={ on && pluginOn ? '' : 'is-off' }>
								<th scope="row">
									<span className="iib-fp__name">{ f.name || f.id }</span>
									{ f.excluded_by && (
										<span className="iib-chip iib-chip--muted" title={ __( 'Detected automatically. Switch it on if this form collects inquiries.', 'icode-inquiry-inbox' ) }>
											{ sprintf(
												/* translators: %s: e.g. "Newsletter form" */
												__( '%s – off by default', 'icode-inquiry-inbox' ),
												EXCLUDED_REASONS()[ f.excluded_by ] || f.excluded_by
											) }
										</span>
									) }
									{ ! f.listed && ! plugin.fallback && <span className="iib-chip iib-chip--muted">{ __( 'Only known from inquiries', 'icode-inquiry-inbox' ) }</span> }
									{ f.mapped && <span className="iib-chip iib-chip--mapped">{ __( 'Own field mapping', 'icode-inquiry-inbox' ) }</span> }
									{ slotElements( 'forms.formActions', { plugin, form: f } ) }
									{ f.health && 'ok' !== f.health.state && on && pluginOn && (
										<span className={ `iib-fp__formhealth is-${ f.health.state }` }>
											<HealthChip state={ f.health.state } />
											<span>{ f.health.reason }</span>
										</span>
									) }
								</th>
								<td className="is-num">{ formatNumber( f.count ) }</td>
								<td className="iib-muted">{ lastText( f.last ) }</td>
								<td className="iib-fp__switchcol">
									<ToggleControl
										__nextHasNoMarginBottom
										label={
											<span className="screen-reader-text">
												{ sprintf(
													/* translators: %s: form name */
													__( 'Capture “%s”', 'icode-inquiry-inbox' ),
													f.name || f.id
												) }
											</span>
										}
										checked={ on }
										disabled={ ! pluginOn }
										onChange={ ( v ) => onForm( f.id, v ) }
									/>
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
		</div>
	);
};

const HealthBlock = ( { p, onCheck, checking } ) => {
	const h = p.health;
	if ( ! h || 'inactive' === h.state ) {
		return null;
	}
	const versionLine = h.version
		? sprintf(
				/* translators: 1: installed version, 2: highest tested version */
				__( 'Version %1$s · tested up to %2$s', 'icode-inquiry-inbox' ),
				h.version,
				h.tested_max
		  )
		: '';
	return (
		<div className={ `iib-fp__health is-${ h.state }` }>
			<div className="iib-fp__healthhead">
				<HealthChip state={ h.state } />
				<span className="iib-fp__version">
					{ versionLine }
					{ h.version_since &&
						' · ' +
							sprintf(
								/* translators: %s: date */
								__( 'installed since %s', 'icode-inquiry-inbox' ),
								formatDateTime( h.version_since )
							) }
				</span>
				<Button
					variant="secondary"
					size="compact"
					className="iib-btn iib-fp__check"
					onClick={ () => onCheck( p.id ) }
					isBusy={ checking === p.id }
					disabled={ !! checking }
					aria-label={ sprintf(
						/* translators: %s: plugin name */
						__( 'Check %s now', 'icode-inquiry-inbox' ),
						p.label
					) }
				>
					{ __( 'Check now', 'icode-inquiry-inbox' ) }
				</Button>
			</div>
			{ h.reasons.length > 0 ? (
				<ul className="iib-fp__reasons">
					{ h.reasons.map( ( r, i ) => (
						<li key={ i } className={ `is-${ r.level }` }>
							<Icon name="alert" size={ 14 } />
							<span>{ r.text }</span>
						</li>
					) ) }
				</ul>
			) : (
				<p className="iib-fp__okline">
					{ p.checked_at
						? sprintf(
								/* translators: %s: date and time */
								__( 'Connection works. Last checked %s.', 'icode-inquiry-inbox' ),
								formatDateTime( p.checked_at )
						  )
						: __( 'Connection works.', 'icode-inquiry-inbox' ) }
				</p>
			) }
		</div>
	);
};

export default function FormPluginsTab( { plugins, log = [], settings, set, onChecked, ctx } ) {
	const [ open, setOpen ] = useState( {} );
	const [ checking, setChecking ] = useState( '' );
	const [ checkMsg, setCheckMsg ] = useState( null );
	const [ logOpen, setLogOpen ] = useState( false );

	const runCheck = ( plugin ) => {
		setChecking( plugin || 'all' );
		setCheckMsg( null );
		api.healthCheck( plugin )
			.then( ( res ) => {
				onChecked( res );
				setCheckMsg( { status: 'success', text: __( 'Check finished. The status below is up to date.', 'icode-inquiry-inbox' ) } );
			} )
			.catch( ( e ) => setCheckMsg( { status: 'error', text: errorMessage( e ) } ) )
			.finally( () => setChecking( '' ) );
	};
	const capture = settings.form_capture && ! Array.isArray( settings.form_capture ) ? settings.form_capture : {};
	const choicesFor = ( id ) => capture[ id ] || {};

	const setPlugin = ( id, on ) => set( 'form_capture' )( { ...capture, [ id ]: { ...choicesFor( id ), on } } );
	const setForm = ( id, fid, on ) => {
		const c = choicesFor( id );
		set( 'form_capture' )( { ...capture, [ id ]: { ...c, forms: { ...( c.forms || {} ), [ fid ]: on } } } );
	};

	const active = plugins.filter( ( p ) => ! p.fallback && ( p.available || p.count > 0 ) );
	const missing = plugins.filter( ( p ) => ! p.fallback && ! p.available && ! p.count );
	const email = plugins.find( ( p ) => p.fallback );

	const pluginCard = ( p ) => {
		const c = choicesFor( p.id );
		const on = p.fallback ? !! settings.email_capture : c.on === undefined || !! c.on;
		const isOpen = open[ p.id ] !== undefined ? open[ p.id ] : p.forms.length <= 6;
		const offForms = p.forms.filter( ( f ) => {
			const explicit = c.forms && Object.prototype.hasOwnProperty.call( c.forms, f.id );
			return ! ( explicit ? c.forms[ f.id ] : f.default_on );
		} ).length;
		return (
			<li key={ p.id } className={ `iib-fp ${ on ? '' : 'is-off' }` }>
				<div className="iib-fp__head">
					<div className="iib-fp__title">
						<span className={ `iib-fp__dot ${ p.available ? 'is-on' : '' }` } aria-hidden="true" />
						<h3>{ p.label }</h3>
						<span className={ `iib-chip ${ p.available ? 'iib-chip--saved' : 'iib-chip--muted' }` }>
							{ p.available ? __( 'Active', 'icode-inquiry-inbox' ) : __( 'Not active', 'icode-inquiry-inbox' ) }
						</span>
						{ p.health && 'untested_major' === p.health.compat && (
							<span className="iib-chip iib-chip--untested">
								{ sprintf(
									/* translators: %s: plugin version */
									__( 'Not yet checked with version %s', 'icode-inquiry-inbox' ),
									p.health.version
								) }
							</span>
						) }
					</div>
					{ ! p.fallback && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Capture', 'icode-inquiry-inbox' ) }
							checked={ on }
							onChange={ ( v ) => setPlugin( p.id, v ) }
						/>
					) }
				</div>
				<p className="iib-fp__meta">
					{ sprintf(
						/* translators: %s: number of forms */
						_n( '%s form', '%s forms', p.forms.length, 'icode-inquiry-inbox' ),
						formatNumber( p.forms.length )
					) }
					{ ' · ' }
					{ sprintf(
						/* translators: %s: number of captured inquiries */
						_n( '%s inquiry captured', '%s inquiries captured', p.count, 'icode-inquiry-inbox' ),
						formatNumber( p.count )
					) }
					{ offForms > 0 &&
						' · ' +
							sprintf(
								/* translators: %s: number of forms */
								_n( '%s form not captured', '%s forms not captured', offForms, 'icode-inquiry-inbox' ),
								formatNumber( offForms )
							) }
				</p>
				{ ! p.fallback && p.available && <HealthBlock p={ p } onCheck={ runCheck } checking={ checking } /> }
				{ p.forms.length > 0 && (
					<button type="button" className="iib-disclosure" aria-expanded={ isOpen } onClick={ () => setOpen( { ...open, [ p.id ]: ! isOpen } ) }>
						{ isOpen ? __( 'Hide forms', 'icode-inquiry-inbox' ) : __( 'Show forms', 'icode-inquiry-inbox' ) }
						<Icon name="chevronDown" size={ 15 } />
					</button>
				) }
				{ ( isOpen || ! p.forms.length ) && <FormsTable plugin={ p } choices={ c } pluginOn={ on } onForm={ ( fid, v ) => setForm( p.id, fid, v ) } /> }
			</li>
		);
	};

	return (
		<div className="iib-panel">
			<p className="iib-intro">
				{ __( 'Submissions from these form plugins are captured automatically. Your forms do not need to be changed. Newsletter, login, registration, search and comment forms are left out unless you switch them on.', 'icode-inquiry-inbox' ) }
			</p>

			<h2>{ __( 'Detected form plugins', 'icode-inquiry-inbox' ) }</h2>
			{ active.length ? (
				<ul className="iib-fps">{ active.map( pluginCard ) }</ul>
			) : (
				<Notice status="warning" isDismissible={ false }>
					{ __( 'No supported form plugin is active. Install one of the plugins below, or switch on the email fallback for other forms.', 'icode-inquiry-inbox' ) }
				</Notice>
			) }
			{ missing.length > 0 && (
				<p className="iib-muted iib-fp__missing">
					{ sprintf(
						/* translators: %s: list of plugin names */
						__( 'Also supported when installed: %s.', 'icode-inquiry-inbox' ),
						missing.map( ( p ) => p.label ).join( ', ' )
					) }
				</p>
			) }

			{ slotElements( 'forms.panels', ctx ) }
			<ProHint text={ __( 'Inquiry Inbox Pro adds field mapping per form, universal capture for any other form and an inbound webhook for CRMs and booking tools.', 'icode-inquiry-inbox' ) } />

			<h2>{ __( 'Health check', 'icode-inquiry-inbox' ) }</h2>
			<p className="iib-muted">
				{ __( 'Inquiry Inbox checks the connection to each form plugin after every plugin update and once a day. If a form plugin sends its notification email but the submission was not captured, the inquiry is saved from the email and you are notified.', 'icode-inquiry-inbox' ) }
			</p>
			{ checkMsg && (
				<Notice status={ checkMsg.status } isDismissible onRemove={ () => setCheckMsg( null ) }>
					{ checkMsg.text }
				</Notice>
			) }
			<div className="iib-fp__healthactions">
				<Button variant="secondary" className="iib-btn" onClick={ () => runCheck( '' ) } isBusy={ 'all' === checking } disabled={ !! checking }>
					{ __( 'Check all now', 'icode-inquiry-inbox' ) }
				</Button>
			</div>
			<div className="iib-field iib-field--narrow">
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					min={ 1 }
					max={ 60 }
					label={ __( 'Warn when a form has captured nothing for (days)', 'icode-inquiry-inbox' ) }
					help={ __( 'Only forms that usually get inquiries are watched: the warning is based on the form’s average over the last 30 days, so quiet forms do not cause false alarms.', 'icode-inquiry-inbox' ) }
					value={ String( settings.health_quiet_days ?? 3 ) }
					onChange={ ( v ) => set( 'health_quiet_days' )( Math.max( 1, Math.min( 60, parseInt( v, 10 ) || 1 ) ) ) }
				/>
			</div>
			<div className="iib-field">
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Email me when a submission was not captured directly', 'icode-inquiry-inbox' ) }
					help={ __( 'Sent to the site address and the fallback address, at most once a day per form plugin. The email names the plugin, the form and the plugin version, never the visitor’s details.', 'icode-inquiry-inbox' ) }
					checked={ settings.health_notify !== false }
					onChange={ set( 'health_notify' ) }
				/>
			</div>
			{ log.length > 0 && (
				<>
					<button type="button" className="iib-disclosure" aria-expanded={ logOpen } onClick={ () => setLogOpen( ! logOpen ) }>
						{ logOpen ? __( 'Hide history', 'icode-inquiry-inbox' ) : __( 'Show history', 'icode-inquiry-inbox' ) }
						<Icon name="chevronDown" size={ 15 } />
					</button>
					{ logOpen && (
						<ul className="iib-fp__log">
							{ log.map( ( e, i ) => (
								<li key={ i } className={ `is-${ e.type }` }>
									<time dateTime={ e.time }>{ formatDateTime( e.time ) }</time>
									<span>{ e.text }</span>
								</li>
							) ) }
						</ul>
					) }
				</>
			) }

			<h2>{ __( 'Spam found by the form plugin', 'icode-inquiry-inbox' ) }</h2>
			<div className="iib-field">
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Submissions the form plugin marked as spam (honeypot, reCAPTCHA, Akismet)', 'icode-inquiry-inbox' ) }
					value={ settings.plugin_spam || 'store' }
					options={ [
						{ value: 'store', label: __( 'Keep in the Spam view (no alerts)', 'icode-inquiry-inbox' ) },
						{ value: 'skip', label: __( 'Do not capture', 'icode-inquiry-inbox' ) },
					] }
					onChange={ set( 'plugin_spam' ) }
					help={ __( 'Most plugins reject spam before it is stored; this applies to the spam they keep (for example Akismet in Fluent Forms, Forminator, Everest Forms, Formidable and Gravity Forms).', 'icode-inquiry-inbox' ) }
				/>
			</div>

			<h2>{ __( 'Email fallback for other forms', 'icode-inquiry-inbox' ) }</h2>
			<div className="iib-field">
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Capture inquiries from form notification emails', 'icode-inquiry-inbox' ) }
					help={ __( 'For form plugins without their own connection: when a form on your website sends its notification email to you or your team, Inquiry Inbox reads the “Label: value” lines and creates an inquiry marked “Captured from email”. The email itself is sent as before. Forms with a connection above are never captured twice, and the same email address with the same message within 60 seconds counts as one inquiry.', 'icode-inquiry-inbox' ) }
					checked={ !! settings.email_capture }
					onChange={ set( 'email_capture' ) }
				/>
			</div>
			{ settings.email_capture && (
				<div className="iib-note is-warning">
					<Icon name="alert" size={ 16 } />
					<p>
						{ __( 'Fields read from an email are less reliable than a direct connection: check names, dates and the message of these inquiries. Only emails sent to the site address, the fallback address or a team member while a visitor submits a form are read.', 'icode-inquiry-inbox' ) }
					</p>
				</div>
			) }
			{ email && ( settings.email_capture || email.forms.length > 0 ) && (
				<ul className="iib-fps">{ pluginCard( { ...email, label: __( 'Captured from email', 'icode-inquiry-inbox' ), available: !! settings.email_capture } ) }</ul>
			) }
		</div>
	);
}
