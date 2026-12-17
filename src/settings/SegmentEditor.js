/**
 * Editable segment list: name, colour, keywords, form/field rules, reply target, reply templates.
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, CheckboxControl, Modal, SelectControl, TextControl, TextareaControl } from '@wordpress/components';
import { slot, slotElements } from '../shared/slots';
import { chipColors, data, formatDuration } from '../shared/format';

const SYSTEM = [ 'other', 'spam' ];

const toText = ( list ) => ( list || [] ).join( ', ' );
const toList = ( text ) =>
	text
		.split( /[,\n]/ )
		.map( ( s ) => s.trim() )
		.filter( Boolean );

/** Keeps the raw text while typing (so commas and spaces stay) and reports the parsed list on every change. */
const ListField = ( { label, help, value, onChange, rows = 2 } ) => {
	const [ text, setText ] = useState( toText( value ) );
	return (
		<TextareaControl
			__nextHasNoMarginBottom
			label={ label }
			help={ help }
			rows={ rows }
			value={ text }
			onChange={ ( t ) => {
				setText( t );
				onChange( toList( t ) );
			} }
		/>
	);
};


const targetOptions = ( current ) => {
	const presets = [ 30, 60, 120, 240, 480, 1440, 2880 ];
	const list = current && ! presets.includes( current ) ? [ ...presets, current ].sort( ( a, b ) => a - b ) : presets;
	return [
		{
			value: '0',
			label: sprintf(
				/* translators: %s: duration, e.g. 2 h */
				__( 'Default (%s)', 'icode-inquiry-inbox' ),
				formatDuration( data.threshold )
			),
		},
	].concat( list.map( ( m ) => ( { value: String( m ), label: formatDuration( m ) } ) ) );
};

const SegmentCard = ( { seg, index, count, onChange, onMove, onRemove, onHide, ctx, initialOpen } ) => {
	const [ open, setOpen ] = useState( !! initialOpen );
	const isSystem = SYSTEM.includes( seg.slug );
	const set = ( key ) => ( v ) => onChange( { ...seg, [ key ]: v } );
	const [ tplLang, setTplLang ] = useState( data.siteLang === 'de' ? 'de_DE' : 'en_US' );
	const templates = seg.templates || {};
	const tpl = templates[ tplLang ] || { subject: '', body: '' };
	const setTpl = ( key ) => ( v ) =>
		onChange( { ...seg, templates: { ...templates, [ tplLang ]: { ...tpl, [ key ]: v } } } );

	return (
		<li className={ `iib-seg ${ open ? 'is-open' : '' }` }>
			<div className="iib-seg__head">
				<button type="button" className="iib-seg__toggle" onClick={ () => setOpen( ! open ) } aria-expanded={ open }>
					<span className="iib-chip" style={ chipColors( seg.color ) }>
						{ seg.label || __( '(unnamed)', 'icode-inquiry-inbox' ) }
					</span>
					<span className="iib-muted iib-seg__summary">
						{ seg.slug === 'other'
							? __( 'Used when no rule matches', 'icode-inquiry-inbox' )
							: sprintf(
									/* translators: %d: number of keywords */
									__( '%d keywords', 'icode-inquiry-inbox' ),
									( seg.keywords || [] ).length
							  ) }
						{ seg.reply_minutes ? ` · ${ sprintf( /* translators: %s: duration, e.g. 1 h */ __( 'reply within %s', 'icode-inquiry-inbox' ), formatDuration( seg.reply_minutes ) ) }` : '' }
						{ slot( 'segment.summary', '', seg, ctx ) }
					</span>
				</button>
				{ seg.preset && <span className="iib-chip iib-chip--muted iib-seg__preset">{ __( 'Preset', 'icode-inquiry-inbox' ) }</span> }
				<div className="iib-seg__order">
					{ ! isSystem && (
						<>
							<Button size="small" icon="arrow-up-alt2" label={ __( 'Move up', 'icode-inquiry-inbox' ) } disabled={ index === 0 } onClick={ () => onMove( index, -1 ) } />
							<Button size="small" icon="arrow-down-alt2" label={ __( 'Move down', 'icode-inquiry-inbox' ) } disabled={ index >= count - 1 } onClick={ () => onMove( index, 1 ) } />
						</>
					) }
				</div>
			</div>
			{ open && (
				<div className="iib-seg__body">
					<div className="iib-seg__grid">
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Name', 'icode-inquiry-inbox' ) }
							value={ seg.label }
							onChange={ set( 'label' ) }
							help={ seg.preset ? __( 'Rename it if you like. As long as you keep the default name, it follows the admin language.', 'icode-inquiry-inbox' ) : undefined }
							autoFocus={ !! initialOpen }
						/>
						<label className="iib-color">
							<span>{ __( 'Colour', 'icode-inquiry-inbox' ) }</span>
							<input type="color" value={ seg.color } onChange={ ( e ) => set( 'color' )( e.target.value ) } />
						</label>
					</div>
					{ seg.slug !== 'spam' && (
						<div className="iib-seg__grid iib-seg__grid--2">
							<SelectControl
								__nextHasNoMarginBottom
								label={ __( 'Reply target', 'icode-inquiry-inbox' ) }
								help={ __( 'After this time an unanswered inquiry counts as overdue.', 'icode-inquiry-inbox' ) }
								value={ String( seg.reply_minutes || 0 ) }
								options={ targetOptions( seg.reply_minutes ) }
								onChange={ ( v ) => set( 'reply_minutes' )( parseInt( v, 10 ) || 0 ) }
							/>
							{ slotElements( 'segment.grid', { seg, set, ctx } ) }
						</div>
					) }
					{ slotElements( 'segment.sections', { seg, set, ctx } ) }
					{ seg.slug !== 'other' && seg.slug !== 'spam' && (
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __( 'Specific topic', 'icode-inquiry-inbox' ) }
							help={ __( 'A keyword match gives a bonus, so this segment wins over general ones (e.g. a wedding inquiry that also asks for rooms).', 'icode-inquiry-inbox' ) }
							checked={ !! seg.specific }
							onChange={ set( 'specific' ) }
						/>
					) }
					{ seg.slug !== 'other' && (
						<>
							<ListField
								label={ __( 'Keywords in the message or answers', 'icode-inquiry-inbox' ) }
								help={ seg.slug === 'spam' ? __( 'Inquiries containing one of these words go straight to Spam.', 'icode-inquiry-inbox' ) : __( 'Strongest signal: 10 points in the message, 5 in a subject field, 3 in other answers. Comma separated, English and German.', 'icode-inquiry-inbox' ) }
								value={ seg.keywords }
								onChange={ set( 'keywords' ) }
								rows={ 3 }
							/>
							{ seg.slug !== 'spam' && (
								<div className="iib-seg__grid iib-seg__grid--2">
									<ListField label={ __( 'Form name contains', 'icode-inquiry-inbox' ) } help={ __( 'For forms that only collect one kind of inquiry: always enough to sort there (1 point, breaks ties).', 'icode-inquiry-inbox' ) } value={ seg.form_match } onChange={ set( 'form_match' ) } />
									<ListField label={ __( 'Field name or label contains', 'icode-inquiry-inbox' ) } help={ __( 'Medium signal, e.g. "anreise" (2 points each).', 'icode-inquiry-inbox' ) } value={ seg.field_match } onChange={ set( 'field_match' ) } />
								</div>
							) }
						</>
					) }
					{ seg.slug !== 'spam' && (
						<fieldset className="iib-seg__template">
							<legend>{ __( 'Reply template', 'icode-inquiry-inbox' ) }</legend>
							<div className="iib-segmented" role="tablist" aria-label={ __( 'Guest language', 'icode-inquiry-inbox' ) }>
								{ [ [ 'de_DE', 'Deutsch (Sie)' ], [ 'en_US', 'English' ] ].map( ( [ code, label ] ) => (
									<button key={ code } type="button" role="tab" aria-selected={ tplLang === code } onClick={ () => setTplLang( code ) }>
										{ label }
									</button>
								) ) }
							</div>
							<TextControl __nextHasNoMarginBottom label={ __( 'Subject', 'icode-inquiry-inbox' ) } value={ tpl.subject } onChange={ setTpl( 'subject' ) } />
							<TextareaControl
								__nextHasNoMarginBottom
								label={ __( 'Message', 'icode-inquiry-inbox' ) }
								help={ __( 'Placeholders: {name}, {email}, {phone}, {arrival}, {departure}, {guests}, {signature} (from Settings → Replies & language), {sender_name}, {hotel_name} and every inquiry field, e.g. {zimmertyp}, {objekt_id}, {menge}.', 'icode-inquiry-inbox' ) }
								rows={ 9 }
								value={ tpl.body }
								onChange={ setTpl( 'body' ) }
							/>
						</fieldset>
					) }
					{ ! isSystem && (
						<div className="iib-seg__danger">
							<Button variant="secondary" className="iib-btn" onClick={ onHide }>
								{ seg.hidden ? __( 'Show again', 'icode-inquiry-inbox' ) : __( 'Hide segment', 'icode-inquiry-inbox' ) }
							</Button>
							<Button variant="link" isDestructive onClick={ onRemove }>
								{ __( 'Delete segment', 'icode-inquiry-inbox' ) }
							</Button>
							<span className="iib-muted">{ __( 'Hidden segments take no new inquiries and are not offered in the inbox; existing inquiries keep them.', 'icode-inquiry-inbox' ) }</span>
						</div>
					) }
				</div>
			) }
		</li>
	);
};

export default function SegmentEditor( { segments, onChange, ctx, counts = {}, onDeleted } ) {
	const [ fresh, setFresh ] = useState( -1 );
	const [ removing, setRemoving ] = useState( null );
	const [ target, setTarget ] = useState( 'other' );
	const system = segments.filter( ( s ) => SYSTEM.includes( s.slug ) );
	const own = segments.filter( ( s ) => ! SYSTEM.includes( s.slug ) );
	const visible = own.filter( ( s ) => ! s.hidden );
	const hidden = own.filter( ( s ) => s.hidden );

	const update = ( list ) => onChange( [ ...list, ...system ] );
	const replace = ( seg, next ) => update( own.map( ( x ) => ( x === seg ? next : x ) ) );

	const move = ( i, dir ) => {
		const a = visible[ i ];
		const b = visible[ i + dir ];
		if ( ! a || ! b ) {
			return;
		}
		const next = [ ...own ];
		const ia = next.indexOf( a );
		const ib = next.indexOf( b );
		next[ ia ] = b;
		next[ ib ] = a;
		update( next );
	};

	const add = () => {
		setFresh( own.length );
		update( [
			...own,
			{
				// Stable ID from the start, so alerts and inquiry fields can be linked before saving.
				slug: 'seg_' + Date.now().toString( 36 ),
				label: __( 'New segment', 'icode-inquiry-inbox' ),
				color: '#3858e9',
				keywords: [],
				form_match: [],
				field_match: [],
				hidden: false,
				templates: { de_DE: { subject: '', body: '' }, en_US: { subject: '', body: '' } },
			},
		] );
	};

	const card = ( seg, i, list ) => (
		<SegmentCard
			key={ seg.slug || `new-${ own.indexOf( seg ) }` }
			seg={ seg }
			index={ i }
			count={ list.length }
			initialOpen={ own.indexOf( seg ) === fresh }
			onMove={ seg.hidden ? () => {} : move }
			onChange={ ( s ) => replace( seg, s ) }
			onHide={ () => replace( seg, { ...seg, hidden: ! seg.hidden } ) }
			onRemove={ () => {
				setTarget( 'other' );
				setRemoving( seg );
			} }
			ctx={ ctx }
		/>
	);

	const n = removing ? counts[ removing.slug ] || 0 : 0;

	return (
		<>
			<div className="iib-segs__head">
				<Button variant="primary" className="iib-btn iib-btn--icon-text" icon="plus" onClick={ add }>
					{ __( 'Add your own segment', 'icode-inquiry-inbox' ) }
				</Button>
				<span className="iib-muted">{ __( 'Name, colour, keywords, form and field rules, reply target and reply templates – all in one place.', 'icode-inquiry-inbox' ) }</span>
			</div>
			<ol className="iib-segs">{ visible.map( ( seg, i ) => card( seg, i, visible ) ) }</ol>
			<ol className="iib-segs iib-segs--system">
				{ system.map( ( seg ) => (
					<SegmentCard
						key={ seg.slug }
						seg={ seg }
						index={ 0 }
						count={ 1 }
									onMove={ () => {} }
						onChange={ ( s ) => onChange( [ ...own, ...system.map( ( x ) => ( x.slug === s.slug ? s : x ) ) ] ) }
						onRemove={ () => {} }
						onHide={ () => {} }
						ctx={ ctx }
					/>
				) ) }
			</ol>
			{ hidden.length > 0 && (
				<>
					<h3 className="iib-segs__hiddenhead">{ __( 'Hidden segments', 'icode-inquiry-inbox' ) }</h3>
					<ol className="iib-segs iib-segs--hidden">{ hidden.map( ( seg, i ) => card( seg, i, hidden ) ) }</ol>
				</>
			) }
			{ removing && (
				<Modal title={ sprintf( /* translators: %s: segment */ __( 'Delete “%s”?', 'icode-inquiry-inbox' ), removing.label ) } onRequestClose={ () => setRemoving( null ) } size="small">
					{ n > 0 ? (
						<>
							<p>
								{ sprintf(
									/* translators: 1: number of inquiries, 2: segment */
									_n( '%1$s inquiry is in “%2$s”. It moves to the segment you choose when you save.', '%1$s inquiries are in “%2$s”. They move to the segment you choose when you save.', n, 'icode-inquiry-inbox' ),
									n,
									removing.label
								) }
							</p>
							<SelectControl
								__nextHasNoMarginBottom
								label={ __( 'Move inquiries to', 'icode-inquiry-inbox' ) }
								value={ target }
								options={ segments.filter( ( s ) => s !== removing && s.slug && s.slug !== 'spam' && ! s.hidden ).map( ( s ) => ( { value: s.slug, label: s.label } ) ) }
								onChange={ setTarget }
							/>
						</>
					) : (
						<p>{ __( 'No inquiries are in this segment.', 'icode-inquiry-inbox' ) }</p>
					) }
					<p className="iib-muted">{ __( 'To keep it for old inquiries, hide it instead.', 'icode-inquiry-inbox' ) }</p>
					<div className="iib-modal-actions">
						<Button variant="tertiary" onClick={ () => setRemoving( null ) }>
							{ __( 'Cancel', 'icode-inquiry-inbox' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ () => {
								update( own.filter( ( x ) => x !== removing ) );
								if ( removing.slug && onDeleted ) {
									onDeleted( removing.slug, target );
								}
								setRemoving( null );
							} }
						>
							{ __( 'Delete segment', 'icode-inquiry-inbox' ) }
						</Button>
					</div>
				</Modal>
			) }
		</>
	);
}
