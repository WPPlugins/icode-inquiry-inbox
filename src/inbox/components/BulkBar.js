/**
 * Bulk actions for the checked inquiries.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { data, formatNumber } from '../../shared/format';
import { slot } from '../../shared/slots';

const Menu = ( { label, items, onPick } ) => (
	<DropdownMenu
		icon={ null }
		text={ label }
		label={ label }
		toggleProps={ { variant: 'secondary', className: 'iib-btn iib-btn--sm' } }
		popoverProps={ { placement: 'bottom-start' } }
	>
		{ ( { onClose } ) => (
			<MenuGroup>
				{ items.map( ( i ) => (
					<MenuItem
						key={ i.value }
						onClick={ () => {
							onClose();
							onPick( i.value, i.label );
						} }
					>
						{ i.label }
					</MenuItem>
				) ) }
			</MenuGroup>
		) }
	</DropdownMenu>
);

export default function BulkBar( { count, view, onRun, onClear, exportHref } ) {
	const statuses = Object.entries( data.statuses || {} )
		.filter( ( [ v ] ) => v !== 'spam' )
		.map( ( [ value, label ] ) => ( { value, label } ) );
	const segments = ( data.segments || [] ).filter( ( s ) => s.slug !== 'spam' && ! s.hidden ).map( ( s ) => ( { value: s.slug, label: s.label } ) );
	const done = ( what ) =>
		sprintf(
			/* translators: 1: number, 2: what happened, e.g. "assigned to Anna" */
			_n( '%1$s inquiry %2$s.', '%1$s inquiries %2$s.', count, 'icode-inquiry-inbox' ),
			formatNumber( count ),
			what
		);

	return (
		<div className="iib-bulkbar" role="region" aria-label={ __( 'Bulk actions', 'icode-inquiry-inbox' ) }>
			<input type="checkbox" className="iib-check" checked onChange={ onClear } aria-label={ __( 'Clear selection', 'icode-inquiry-inbox' ) } />
			<strong className="iib-bulkbar__count">
				{ sprintf(
					/* translators: %s: number of selected inquiries */
					__( '%s selected', 'icode-inquiry-inbox' ),
					formatNumber( count )
				) }
			</strong>
			<div className="iib-bulkbar__actions">
				{ slot( 'bulk.menus', [] ).map( ( m ) => (
					<Menu key={ m.action } label={ m.label } items={ m.items() } onPick={ ( v, l ) => onRun( m.action, v, done( m.done( v, l ) ) ) } />
				) ) }
				<Menu
					label={ __( 'Status', 'icode-inquiry-inbox' ) }
					items={ statuses }
					onPick={ ( v, l ) =>
						onRun(
							'status',
							v,
							done(
								/* translators: %s: status */
								sprintf( __( 'set to “%s”', 'icode-inquiry-inbox' ), l )
							)
						)
					}
				/>
				<Menu
					label={ __( 'Segment', 'icode-inquiry-inbox' ) }
					items={ segments }
					onPick={ ( v, l ) =>
						onRun(
							'segment',
							v,
							done(
								/* translators: %s: segment */
								sprintf( __( 'moved to %s', 'icode-inquiry-inbox' ), l )
							)
						)
					}
				/>
				<Button variant="tertiary" className="iib-btn iib-btn--sm" onClick={ () => onRun( 'read', '', done( __( 'marked as read', 'icode-inquiry-inbox' ) ) ) }>
					{ __( 'Mark read', 'icode-inquiry-inbox' ) }
				</Button>
				<Button variant="tertiary" className="iib-btn iib-btn--sm" onClick={ () => onRun( 'unread', '', done( __( 'marked as unread', 'icode-inquiry-inbox' ) ) ) }>
					{ __( 'Mark unread', 'icode-inquiry-inbox' ) }
				</Button>
				{ view.base === 'spam' ? (
					<Button variant="tertiary" className="iib-btn iib-btn--sm" onClick={ () => onRun( 'not_spam', '', done( __( 'moved back to the inbox', 'icode-inquiry-inbox' ) ) ) }>
						{ __( 'Not spam', 'icode-inquiry-inbox' ) }
					</Button>
				) : (
					<Button variant="tertiary" className="iib-btn iib-btn--sm" isDestructive onClick={ () => onRun( 'spam', '', done( __( 'moved to spam', 'icode-inquiry-inbox' ) ) ) }>
						{ __( 'Spam', 'icode-inquiry-inbox' ) }
					</Button>
				) }
				<Button variant="tertiary" className="iib-btn iib-btn--sm" href={ exportHref }>
					{ __( 'Export selected', 'icode-inquiry-inbox' ) }
				</Button>
			</div>
			<Button variant="link" className="iib-bulkbar__clear" onClick={ onClear }>
				{ __( 'Cancel', 'icode-inquiry-inbox' ) }
			</Button>
		</div>
	);
}
