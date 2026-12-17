/**
 * Filter row: select-like boxes; each facet opens a checklist with live counts. Drill-down
 * filters from the reports (campaign, landing page, arrival month) show as removable chips. Counts come from the list response (one query on the server).
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, Dropdown } from '@wordpress/components';
import { slot } from '../../shared/slots';
import { data, formatNumber, formatDate, formatMonth } from '../../shared/format';
import Icon from '../../shared/icons';

const DATE_PRESETS = () => [
	{ value: 'today', label: __( 'Today', 'icode-inquiry-inbox' ) },
	{ value: 'yesterday', label: __( 'Yesterday', 'icode-inquiry-inbox' ) },
	{ value: '7d', label: __( 'Last 7 days', 'icode-inquiry-inbox' ) },
	{ value: '30d', label: __( 'Last 30 days', 'icode-inquiry-inbox' ) },
	{ value: 'this_month', label: __( 'This month', 'icode-inquiry-inbox' ) },
	{ value: 'last_month', label: __( 'Last month', 'icode-inquiry-inbox' ) },
];

/** Options per facet: [{ value, label, countKey }]. */
const facetOptions = ( facet, view ) => {
	const me = String( data.currentUser.id );
	switch ( facet ) {
		case 'segment':
			return ( data.segments || [] )
				.filter( ( s ) => view.base === 'spam' || s.slug !== 'spam' )
				.map( ( s ) => ( { value: s.slug, label: s.label, color: s.color } ) );
		case 'status': {
			const open = [ 'new', 'in_progress' ];
			return Object.entries( data.statuses || {} )
				.filter( ( [ v ] ) => v !== 'spam' && ( ! [ 'needs_reply', 'overdue' ].includes( view.base ) || open.includes( v ) ) )
				.map( ( [ value, label ] ) => ( { value, label } ) );
		}
		case 'channel':
			return Object.entries( data.channels || {} ).map( ( [ value, label ] ) => ( { value, label } ) );
		case 'form':
			return ( data.forms_list || [] ).map( ( f ) => ( { value: f.value, label: f.label, hint: f.via } ) );
	}
	const ext = FACETS().find( ( f ) => f.key === facet );
	return ext && ext.options ? ext.options( view, me ) : [];
};

// Extensions add facets with { key, label, after, options( view, me ) } (e.g. "Assigned to").
const FACETS = () => {
	const base = [
		{ key: 'segment', label: __( 'Segment', 'icode-inquiry-inbox' ) },
		{ key: 'status', label: __( 'Status', 'icode-inquiry-inbox' ) },
		{ key: 'channel', label: __( 'Channel', 'icode-inquiry-inbox' ) },
		{ key: 'form', label: __( 'Form', 'icode-inquiry-inbox' ) },
	];
	const out = [ ...base ];
	slot( 'filters.facets', [] ).forEach( ( f ) => {
		const at = f.after ? out.findIndex( ( x ) => x.key === f.after ) : -1;
		out.splice( at >= 0 ? at + 1 : out.length, 0, f );
	} );
	return out;
};

const Checklist = ( { facet, options, selected, counts, onToggle, onOnly } ) => {
	const [ q, setQ ] = useState( '' );
	const shown = q ? options.filter( ( o ) => o.label.toLowerCase().includes( q.toLowerCase() ) ) : options;
	return (
		<div className="iib-facet">
			{ options.length > 8 && (
				<input
					type="search"
					className="iib-facet__search"
					value={ q }
					onChange={ ( e ) => setQ( e.target.value ) }
					placeholder={ __( 'Find…', 'icode-inquiry-inbox' ) }
					aria-label={ __( 'Find an option', 'icode-inquiry-inbox' ) }
				/>
			) }
			<ul className="iib-facet__list" aria-label={ facet.label }>
				{ shown.map( ( o ) => {
					const count = counts[ o.countKey ?? o.value ] || 0;
					const on = selected.includes( o.value );
					return (
						<li key={ o.value } className={ count || on ? '' : 'is-empty' }>
							<label className="iib-facet__option">
								<input type="checkbox" checked={ on } onChange={ () => onToggle( o.value ) } />
								{ o.color && <span className="iib-dot" style={ { background: o.color } } aria-hidden="true" /> }
								<span className="iib-facet__label">
									{ o.label }
									{ o.hint && <span className="iib-facet__hint">{ o.hint }</span> }
								</span>
								<span className="iib-facet__count">{ formatNumber( count ) }</span>
							</label>
							<button type="button" className="iib-facet__only" onClick={ () => onOnly( o.value ) }>
								{ __( 'only', 'icode-inquiry-inbox' ) }
							</button>
						</li>
					);
				} ) }
				{ ! shown.length && <li className="iib-facet__none">{ __( 'Nothing found.', 'icode-inquiry-inbox' ) }</li> }
			</ul>
		</div>
	);
};

export default function FilterBar( { view, filters, facets, dates, onChange, onReset } ) {
	const hidden = Object.keys( view.fixed || {} );
	if ( [ 'followup', 'spam' ].includes( view.base ) ) {
		hidden.push( 'status' );
	}

	const toggle = ( key, value ) => {
		const cur = filters[ key ] || [];
		onChange( { [ key ]: cur.includes( value ) ? cur.filter( ( v ) => v !== value ) : cur.concat( value ) } );
	};

	const chips = [];
	// Drill-down filters from the reports.
	const extra = {
		campaign: __( 'Campaign', 'icode-inquiry-inbox' ),
		landing: __( 'Landing page', 'icode-inquiry-inbox' ),
		arrival_month: __( 'Arrival', 'icode-inquiry-inbox' ),
	};
	Object.entries( extra ).forEach( ( [ key, label ] ) =>
		( filters[ key ] || [] ).forEach( ( v ) => {
			let shown = v;
			if ( key === 'landing' ) {
				try {
					shown = new URL( v ).pathname;
				} catch ( e ) {}
			} else if ( v === 'none' ) {
				shown = __( 'none', 'icode-inquiry-inbox' );
			} else if ( key === 'arrival_month' ) {
				shown = formatMonth( v );
			}
			chips.push( { key, value: v, label: `${ label }: ${ shown }` } );
		} )
	);
	let dateText = '';
	if ( filters.date ) {
		const preset = DATE_PRESETS().find( ( p ) => p.value === filters.date );
		dateText = preset
			? preset.label
			: sprintf(
					/* translators: 1: start date, 2: end date */
					__( '%1$s – %2$s', 'icode-inquiry-inbox' ),
					filters.date_from ? formatDate( filters.date_from ) : '…',
					filters.date_to ? formatDate( filters.date_to ) : '…'
			  );
	}
	// More filters of extensions (e.g. custom inquiry fields): { active, chips, content, remove( chip ) }.
	const more = slot( 'filters.more', null, { filters, onChange } );
	( more && more.chips ? more.chips : [] ).forEach( ( c ) => chips.push( { ...c, more: true } ) );
	const anyActive = !! filters.date || chips.length > 0 || FACETS().some( ( f ) => ! hidden.includes( f.key ) && ( filters[ f.key ] || [] ).length );
	const removeChip = ( c ) => ( c.more ? more.remove( c ) : toggle( c.key, c.value ) );

	return (
		<div className="iib-filterbar">
			<div className="iib-filterbar__facets" role="group" aria-label={ __( 'Filters', 'icode-inquiry-inbox' ) }>
				{ FACETS()
					.filter( ( f ) => ! hidden.includes( f.key ) )
					.map( ( f ) => {
						const n = ( filters[ f.key ] || [] ).length;
						return (
							<Dropdown
								key={ f.key }
								popoverProps={ { placement: 'bottom-start' } }
								renderToggle={ ( { isOpen, onToggle } ) => {
									const opts = facetOptions( f.key, view );
									const sel = filters[ f.key ] || [];
									const first = sel.length ? opts.find( ( o ) => o.value === sel[ 0 ] ) : null;
									let valueText = '';
									if ( sel.length === 1 ) {
										valueText = first ? first.label : sel[ 0 ];
									} else if ( sel.length > 1 ) {
										/* translators: %d: number of selected values */
										valueText = sprintf( __( '%d selected', 'icode-inquiry-inbox' ), sel.length );
									}
									return (
										<button
											type="button"
											className={ `iib-filter-btn ${ n ? 'is-active' : '' }` }
											aria-expanded={ isOpen }
											onClick={ onToggle }
											aria-label={ valueText ? `${ f.label }: ${ valueText }` : f.label }
										>
											<span className="iib-filter-btn__text">
												{ valueText ? (
													<>
														<span className="iib-filter-btn__k">{ f.label }:</span> { valueText }
													</>
												) : (
													f.label
												) }
											</span>
											<Icon name="chevronDown" size={ 15 } />
										</button>
									);
								} }
								renderContent={ () => (
									<Checklist
										facet={ f }
										options={ facetOptions( f.key, view ) }
										selected={ filters[ f.key ] || [] }
										counts={ ( facets && facets[ f.key ] ) || {} }
										onToggle={ ( v ) => toggle( f.key, v ) }
										onOnly={ ( v ) => onChange( { [ f.key ]: [ v ] } ) }
									/>
								) }
							/>
						);
					} ) }
				<Dropdown
					popoverProps={ { placement: 'bottom-start' } }
					renderToggle={ ( { isOpen, onToggle } ) => (
						<button type="button" className={ `iib-filter-btn ${ filters.date ? 'is-active' : '' }` } aria-expanded={ isOpen } onClick={ onToggle }>
							<span className="iib-filter-btn__text">
								{ filters.date ? (
									<>
										<span className="iib-filter-btn__k">{ __( 'Date', 'icode-inquiry-inbox' ) }:</span> { dateText }
									</>
								) : (
									__( 'Date', 'icode-inquiry-inbox' )
								) }
							</span>
							<Icon name="chevronDown" size={ 15 } />
						</button>
					) }
					renderContent={ ( { onClose } ) => (
						<div className="iib-facet iib-facet--dates">
							<ul className="iib-facet__list">
								<li>
									<label className="iib-facet__option">
										<input type="radio" name="iib-date" checked={ ! filters.date } onChange={ () => onChange( { date: '', date_from: '', date_to: '' } ) } />
										<span className="iib-facet__label">{ __( 'Any time', 'icode-inquiry-inbox' ) }</span>
									</label>
								</li>
								{ DATE_PRESETS().map( ( p ) => (
									<li key={ p.value } className={ dates[ p.value ] ? '' : 'is-empty' }>
										<label className="iib-facet__option">
											<input
												type="radio"
												name="iib-date"
												checked={ filters.date === p.value }
												onChange={ () => {
													onChange( { date: p.value, date_from: '', date_to: '' } );
													onClose();
												} }
											/>
											<span className="iib-facet__label">{ p.label }</span>
											<span className="iib-facet__count">{ formatNumber( dates[ p.value ] || 0 ) }</span>
										</label>
									</li>
								) ) }
							</ul>
							<fieldset className="iib-facet__custom">
								<legend>{ __( 'Custom range', 'icode-inquiry-inbox' ) }</legend>
								<label>
									<span>{ __( 'From', 'icode-inquiry-inbox' ) }</span>
									<input type="date" value={ filters.date_from } onChange={ ( e ) => onChange( { date: 'custom', date_from: e.target.value } ) } />
								</label>
								<label>
									<span>{ __( 'To', 'icode-inquiry-inbox' ) }</span>
									<input type="date" value={ filters.date_to } onChange={ ( e ) => onChange( { date: 'custom', date_to: e.target.value } ) } />
								</label>
							</fieldset>
						</div>
					) }
				/>
				{ more && more.content && (
					<Dropdown
						popoverProps={ { placement: 'bottom-start' } }
						renderToggle={ ( { isOpen, onToggle } ) => (
							<button type="button" className={ `iib-filter-btn ${ more.active ? 'is-active' : '' }` } aria-expanded={ isOpen } onClick={ onToggle }>
								<span className="iib-filter-btn__text">
									{ more.active
										? sprintf( /* translators: %d: number of active filters */ __( 'More filters (%d)', 'icode-inquiry-inbox' ), more.active )
										: __( 'More filters', 'icode-inquiry-inbox' ) }
								</span>
								<Icon name="chevronDown" size={ 15 } />
							</button>
						) }
						renderContent={ () => more.content }
					/>
				) }
				<Button variant="tertiary" className="iib-filterbar__reset" onClick={ onReset } disabled={ ! anyActive }>
					<Icon name="x" size={ 15 } />
					{ __( 'Reset', 'icode-inquiry-inbox' ) }
				</Button>
			</div>
			{ chips.length > 0 && (
				<div className="iib-filterbar__chips">
					{ chips.map( ( c ) => (
						<span key={ `${ c.key }-${ c.value || '' }` } className="iib-filter-chip">
							{ c.label }
							<button
								type="button"
								onClick={ () => removeChip( c ) }
								aria-label={ sprintf(
									/* translators: %s: filter, e.g. "Segment: Wedding" */
									__( 'Remove filter %s', 'icode-inquiry-inbox' ),
									c.label
								) }
							>
								<svg viewBox="0 0 20 20" width="12" height="12" aria-hidden="true">
									<path fill="currentColor" d="m6.2 5.1 3.8 3.8 3.8-3.8 1.1 1.1-3.8 3.8 3.8 3.8-1.1 1.1-3.8-3.8-3.8 3.8-1.1-1.1 3.8-3.8-3.8-3.8z" />
								</svg>
							</button>
						</span>
					) ) }
				</div>
			) }
		</div>
	);
}
