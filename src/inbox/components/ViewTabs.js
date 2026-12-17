/**
 * View tabs with counts, and the saved-views controls (select, save, rename, delete).
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Button, DropdownMenu, MenuGroup, MenuItem, Modal, TextControl } from '@wordpress/components';
import { formatNumber } from '../../shared/format';
import { builtinViews, differsFromView } from '../views';
import Icon from '../../shared/icons';

const NameDialog = ( { title, initial, onSubmit, onClose } ) => {
	const [ name, setName ] = useState( initial || '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const submit = ( e ) => {
		e.preventDefault();
		if ( ! name.trim() ) {
			setError( __( 'Please give the view a name.', 'icode-inquiry-inbox' ) );
			return;
		}
		setBusy( true );
		onSubmit( name.trim() )
			.then( onClose )
			.catch( ( err ) => {
				setError( ( err && err.message ) || __( 'Could not save the view.', 'icode-inquiry-inbox' ) );
				setBusy( false );
			} );
	};
	return (
		<Modal title={ title } onRequestClose={ onClose } size="small" className="iib-modal">
			<form onSubmit={ submit } className="iib-form">
				<TextControl
					__nextHasNoMarginBottom
					label={ __( 'Name', 'icode-inquiry-inbox' ) }
					value={ name }
					onChange={ ( v ) => {
						setName( v );
						setError( '' );
					} }
					placeholder={ __( 'e.g. Weddings from Google Ads', 'icode-inquiry-inbox' ) }
					help={ error || __( 'Saves the current filters and sorting. Only you see your views.', 'icode-inquiry-inbox' ) }
					className={ error ? 'has-error' : '' }
					autoFocus // eslint-disable-line jsx-a11y/no-autofocus
					maxLength={ 40 }
				/>
				<div className="iib-form__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'icode-inquiry-inbox' ) }
					</Button>
					<Button variant="primary" type="submit" isBusy={ busy } disabled={ busy }>
						{ __( 'Save view', 'icode-inquiry-inbox' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
};

export default function ViewTabs( { current, counts, onView } ) {
	return (
		<div className="iib-tabs" role="tablist" aria-label={ __( 'Views', 'icode-inquiry-inbox' ) }>
			{ builtinViews().map( ( v ) => {
				const active = current.key === v.key;
				const count = counts[ v.count ];
				return (
					<button
						key={ v.key }
						type="button"
						role="tab"
						aria-selected={ active }
						className={ `iib-tab ${ active ? 'is-active' : '' }` }
						onClick={ () => onView( v.key ) }
						title={ v.title }
					>
						<span className="iib-tab__label">{ v.label }</span>
						{ count !== undefined && count !== null && (
							<span className={ `iib-tab__count ${ v.alert && count ? 'is-alert' : '' }` }>{ formatNumber( count ) }</span>
						) }
					</button>
				);
			} ) }
		</div>
	);
}

/**
 * "Saved views" select, "Save view" button and options for the active saved view.
 *
 * @param {Object} props Props.
 */
export function SavedViews( { current, saved, onView, canSave, onSave, onDelete, filters } ) {
	const [ dialog, setDialog ] = useState( null );
	const changed = current.saved ? differsFromView( current, filters ) : canSave;

	return (
		<>
			<label className="iib-select iib-select--views">
				<span className="screen-reader-text">{ __( 'Saved views', 'icode-inquiry-inbox' ) }</span>
				<select value={ current.saved ? current.key : '' } onChange={ ( e ) => e.target.value && onView( e.target.value ) }>
					<option value="">
						{ saved.length ? __( 'Saved views', 'icode-inquiry-inbox' ) : __( 'No saved views yet', 'icode-inquiry-inbox' ) }
					</option>
					{ saved.map( ( v ) => (
						<option key={ v.id } value={ v.id }>
							{ v.name }
						</option>
					) ) }
				</select>
			</label>
			<Button
				variant="secondary"
				className="iib-btn iib-btn--icon-text"
				disabled={ ! changed }
				onClick={ () => setDialog( current.saved ? 'update' : 'new' ) }
				title={ changed ? undefined : __( 'Change a filter first, then save it as a view.', 'icode-inquiry-inbox' ) }
			>
				<Icon name="save" size={ 17 } />
				<span>{ current.saved ? __( 'Save changes', 'icode-inquiry-inbox' ) : __( 'Save view', 'icode-inquiry-inbox' ) }</span>
			</Button>
			{ current.saved && (
				<DropdownMenu
					icon={ <Icon name="more" /> }
					label={ sprintf(
						/* translators: %s: view name */
						__( 'Options for view “%s”', 'icode-inquiry-inbox' ),
						current.label
					) }
					toggleProps={ { className: 'iib-iconbtn' } }
					popoverProps={ { placement: 'bottom-end' } }
				>
					{ ( { onClose } ) => (
						<MenuGroup>
							<MenuItem
								onClick={ () => {
									onClose();
									setDialog( 'rename' );
								} }
							>
								{ __( 'Rename', 'icode-inquiry-inbox' ) }
							</MenuItem>
							<MenuItem
								onClick={ () => {
									onClose();
									setDialog( 'new' );
								} }
							>
								{ __( 'Save as new view', 'icode-inquiry-inbox' ) }
							</MenuItem>
							<MenuItem
								isDestructive
								onClick={ () => {
									onClose();
									onDelete( current.key );
								} }
							>
								{ __( 'Delete view', 'icode-inquiry-inbox' ) }
							</MenuItem>
						</MenuGroup>
					) }
				</DropdownMenu>
			) }
			{ dialog === 'new' && (
				<NameDialog title={ __( 'Save view', 'icode-inquiry-inbox' ) } onSubmit={ ( name ) => onSave( name ) } onClose={ () => setDialog( null ) } />
			) }
			{ ( dialog === 'rename' || dialog === 'update' ) && (
				<NameDialog
					title={ dialog === 'rename' ? __( 'Rename view', 'icode-inquiry-inbox' ) : __( 'Save changes to view', 'icode-inquiry-inbox' ) }
					initial={ current.label }
					onSubmit={ ( name ) => onSave( name, current.key, dialog === 'rename' ) }
					onClose={ () => setDialog( null ) }
				/>
			) }
		</>
	);
}
