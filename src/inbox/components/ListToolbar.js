/**
 * Tools row (search, saved views, sort, grouping, density) and the list head (count, select all).
 */
import { useState, useEffect } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatNumber } from '../../shared/format';
import Icon from '../../shared/icons';

export const SORTS = () => [
	{ value: 'waiting', label: __( 'Waiting time', 'icode-inquiry-inbox' ) },
	{ value: 'received', label: __( 'Newest first', 'icode-inquiry-inbox' ) },
	{ value: 'arrival', label: __( 'Arrival date', 'icode-inquiry-inbox' ) },
	{ value: 'value', label: __( 'Highest value', 'icode-inquiry-inbox' ) },
];

export const GROUPS = () => [
	{ value: 'date', label: __( 'Received', 'icode-inquiry-inbox' ) },
	{ value: 'segment', label: __( 'Segment', 'icode-inquiry-inbox' ) },
	{ value: 'status', label: __( 'Status', 'icode-inquiry-inbox' ) },
	{ value: 'none', label: __( 'No grouping', 'icode-inquiry-inbox' ) },
];

const Select = ( { label, value, options, onChange, className = '' } ) => (
	<label className={ `iib-select ${ className }` } title={ label }>
		<span className="screen-reader-text">{ label }</span>
		<select value={ value } onChange={ ( e ) => onChange( e.target.value ) }>
			{ options.map( ( o ) => (
				<option key={ o.value } value={ o.value }>
					{ o.label }
				</option>
			) ) }
		</select>
	</label>
);

export function ToolsRow( { search, onSearch, searchRef, sort, group, density, onSort, onGroup, onDensity, children } ) {
	const [ text, setText ] = useState( search );
	useEffect( () => setText( search ), [ search ] );
	useEffect( () => {
		const t = setTimeout( () => text !== search && onSearch( text ), 300 );
		return () => clearTimeout( t );
	}, [ text ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const compact = density === 'compact';
	return (
		<div className="iib-tools">
			<label className="iib-search">
				<span className="screen-reader-text">{ __( 'Search inquiries', 'icode-inquiry-inbox' ) }</span>
				<Icon name="search" size={ 18 } className="iib-search__icon" />
				<input
					ref={ searchRef }
					type="search"
					value={ text }
					onChange={ ( e ) => setText( e.target.value ) }
					onKeyDown={ ( e ) => e.key === 'Escape' && e.currentTarget.blur() }
					placeholder={ __( 'Name, email, phone, message …', 'icode-inquiry-inbox' ) }
				/>
				<kbd className="iib-search__kbd" aria-hidden="true">/</kbd>
			</label>
			<div className="iib-tools__views">{ children }</div>
			<div className="iib-tools__list">
				<Select label={ __( 'Sort', 'icode-inquiry-inbox' ) } value={ sort } options={ SORTS() } onChange={ onSort } className="iib-select--sort" />
				<Select label={ __( 'Group by', 'icode-inquiry-inbox' ) } value={ group } options={ GROUPS() } onChange={ onGroup } className="iib-select--group" />
				<button
					type="button"
					className={ `iib-iconbtn iib-density-toggle ${ compact ? 'is-pressed' : '' }` }
					aria-pressed={ compact }
					onClick={ () => onDensity( compact ? 'comfortable' : 'compact' ) }
					title={ __( 'Compact list', 'icode-inquiry-inbox' ) }
				>
					<Icon name={ compact ? 'rows' : 'list' } />
					<span className="screen-reader-text">{ __( 'Compact list', 'icode-inquiry-inbox' ) }</span>
				</button>
			</div>
		</div>
	);
}

export default function ListHead( { shown, total, loading, density, onCheckAll, allChecked, canCheck } ) {
	return (
		<div className="iib-listhead">
			<span className="iib-listhead__count" aria-live="polite">
				{ loading && ! shown
					? __( 'Loading…', 'icode-inquiry-inbox' )
					: sprintf(
							/* translators: 1: shown, 2: total number of inquiries, 3: density name */
							_n( '%1$s of %2$s inquiry · %3$s', '%1$s of %2$s inquiries · %3$s', total, 'icode-inquiry-inbox' ),
							formatNumber( shown ),
							formatNumber( total ),
							density === 'compact' ? __( 'Compact', 'icode-inquiry-inbox' ) : __( 'Comfortable', 'icode-inquiry-inbox' )
					  ) }
			</span>
			{ canCheck && (
				<label className="iib-listhead__all">
					<input type="checkbox" className="iib-check" checked={ allChecked } onChange={ onCheckAll } />
					<span>{ __( 'All', 'icode-inquiry-inbox' ) }</span>
					<span className="screen-reader-text"> { __( '(select all loaded inquiries)', 'icode-inquiry-inbox' ) }</span>
				</label>
			) }
		</div>
	);
}
