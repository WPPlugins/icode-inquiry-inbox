/**
 * Page head (eyebrow, title, status sentence, actions) and the KPI cards with comparisons.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, DropdownMenu, MenuGroup, MenuItem } from '@wordpress/components';
import { formatDuration, formatNumber, siteHour, data } from '../../shared/format';
import { ownTargets } from '../../shared/vocab';
import { slot, slotElements } from '../../shared/slots';
import Icon from '../../shared/icons';
import { PageHead, KpiCard, iconLabel } from '../../shared/Shell';

const greeting = () => {
	const h = siteHour();
	if ( h < 5 || h >= 22 ) {
		return __( 'Good evening.', 'icode-inquiry-inbox' );
	}
	if ( h < 12 ) {
		return __( 'Good morning.', 'icode-inquiry-inbox' );
	}
	if ( h < 18 ) {
		return __( 'Good afternoon.', 'icode-inquiry-inbox' );
	}
	return __( 'Good evening.', 'icode-inquiry-inbox' );
};

/** "6 inquiries are waiting for a reply, 2 of them longer than 2 h." */
export const statusSentence = ( counts ) => {
	const waiting = counts.needs_reply || 0;
	const overdue = counts.overdue || 0;
	if ( counts.all === undefined ) {
		return '';
	}
	if ( ! counts.all && ! counts.spam ) {
		return __( 'New form submissions appear here automatically.', 'icode-inquiry-inbox' );
	}
	if ( ! waiting ) {
		return __( 'Every inquiry has been answered.', 'icode-inquiry-inbox' );
	}
	const first = sprintf(
		/* translators: %s: number of inquiries */
		_n( '%s inquiry is waiting for a reply', '%s inquiries are waiting for a reply', waiting, 'icode-inquiry-inbox' ),
		formatNumber( waiting )
	);
	if ( ! overdue ) {
		return first + '.';
	}
	const text =
		first +
		( ownTargets()
			? sprintf(
					/* translators: %s: number of overdue inquiries */
					_n( ', %s of them over its reply target', ', %s of them over their reply target', overdue, 'icode-inquiry-inbox' ),
					formatNumber( overdue )
			  )
			: sprintf(
					/* translators: 1: number of overdue inquiries, 2: reply target like "2 h" */
					_n( ', %1$s of them longer than %2$s', ', %1$s of them longer than %2$s', overdue, 'icode-inquiry-inbox' ),
					formatNumber( overdue ),
					formatDuration( data.threshold )
			  ) );
	return /[.!?]$/.test( text ) ? text : text + '.';
};

/** "+2 compared with yesterday" style line. */
const diffTrend = ( now, before, text ) => {
	if ( before === undefined || before === null ) {
		return null;
	}
	const d = now - before;
	return { dir: d > 0 ? 'up' : d < 0 ? 'down' : 'flat', text: sprintf( text, ( d > 0 ? '+' : d < 0 ? '−' : '±' ) + formatNumber( Math.abs( d ) ) ) };
};

const pctTrend = ( now, before, text ) => {
	if ( ! before ) {
		return null;
	}
	const p = Math.round( ( ( now - before ) / before ) * 100 );
	return { dir: p > 0 ? 'up' : p < 0 ? 'down' : 'flat', text: sprintf( text, ( p > 0 ? '+' : p < 0 ? '−' : '±' ) + formatNumber( Math.abs( p ) ) ) };
};

export default function Header( { counts, kpis, exportUrl, onKpi, onNew } ) {
	const unanswered = kpis ? kpis.unanswered : counts.needs_reply;
	const sentence = statusSentence( counts );
	const target = formatDuration( ( kpis && kpis.threshold ) || data.threshold );

	return (
		<>
			<PageHead
				eyebrow={ __( 'Daily workspace', 'icode-inquiry-inbox' ) }
				title={ __( 'Inquiries', 'icode-inquiry-inbox' ) }
				subtitle={ sentence ? `${ greeting() } ${ sentence }` : __( 'All forms in one inbox. Answer the inquiries that are waiting first.', 'icode-inquiry-inbox' ) }
				actions={
					<>
						{ slotElements( 'header.actions', { counts, kpis } ) }
						<DropdownMenu
							icon={ null }
							label={ __( 'Export as CSV', 'icode-inquiry-inbox' ) }
							text={ iconLabel( 'download', __( 'Export', 'icode-inquiry-inbox' ) ) }
							toggleProps={ { variant: 'secondary', className: 'iib-btn iib-btn--icon-text iib-export-menu' } }
							popoverProps={ { placement: 'bottom-end' } }
						>
							{ ( { onClose } ) => (
								<MenuGroup>
									<MenuItem href={ exportUrl( 'view' ) } onClick={ onClose } info={ __( 'The current view with its filters', 'icode-inquiry-inbox' ) }>
										{ __( 'Export this view', 'icode-inquiry-inbox' ) }
									</MenuItem>
									<MenuItem href={ exportUrl( 'all' ) } onClick={ onClose } info={ __( 'All views, same search and filters (no spam)', 'icode-inquiry-inbox' ) }>
										{ __( 'Export all matching', 'icode-inquiry-inbox' ) }
									</MenuItem>
									{ slot( 'export.formats', [] ).map( ( f ) => (
										<MenuItem key={ f.format } href={ exportUrl( 'all', null, f.format ) } onClick={ onClose } info={ f.info }>
											{ f.label }
										</MenuItem>
									) ) }
								</MenuGroup>
							) }
						</DropdownMenu>
						{ data.currentUser.canManage && (
							<Button variant="primary" className="iib-btn iib-btn--icon-text iib-new-btn" onClick={ onNew }>
								<Icon name="plus" size={ 17 } />
								<span>{ __( 'Inquiry', 'icode-inquiry-inbox' ) }</span>
								<span className="screen-reader-text"> { __( '(add by hand)', 'icode-inquiry-inbox' ) }</span>
							</Button>
						) }
					</>
				}
			/>
			<div className="iib-kpis" role="group" aria-label={ __( 'Key figures', 'icode-inquiry-inbox' ) }>
				{ kpis ? (
					<>
						<KpiCard
							label={ __( 'Today', 'icode-inquiry-inbox' ) }
							icon="inbox"
							value={ formatNumber( kpis.today ) }
							trend={ diffTrend( kpis.today, kpis.yesterday_same, /* translators: %s: signed difference, e.g. "+2" */ __( '%s compared with yesterday', 'icode-inquiry-inbox' ) ) }
							hint={ __( 'Compared with yesterday up to the same time', 'icode-inquiry-inbox' ) }
						/>
						<KpiCard
							label={ __( 'This week', 'icode-inquiry-inbox' ) }
							icon="calendar"
							value={ formatNumber( kpis.this_week ) }
							trend={ pctTrend( kpis.this_week, kpis.last_week_same, /* translators: %s: signed percentage, e.g. "+14" */ __( '%s %% compared with last week', 'icode-inquiry-inbox' ) ) || __( 'No inquiries last week', 'icode-inquiry-inbox' ) }
							hint={ __( 'Compared with last week up to the same day and time', 'icode-inquiry-inbox' ) }
						/>
						<KpiCard
							label={ __( 'Unanswered', 'icode-inquiry-inbox' ) }
							icon="alert"
							value={ formatNumber( unanswered ) }
							tone={ unanswered ? 'warning' : '' }
							trend={ kpis.overdue
								? sprintf(
										/* translators: %s: number of overdue inquiries */
										_n( '%s overdue', '%s overdue', kpis.overdue, 'icode-inquiry-inbox' ),
										formatNumber( kpis.overdue )
								  )
								: __( 'None overdue', 'icode-inquiry-inbox' ) }
							onClick={ () => onKpi( 'needs_reply' ) }
							hint={ __( 'Show inquiries that need a reply', 'icode-inquiry-inbox' ) }
						/>
						<KpiCard
							label={ __( 'Response time (median)', 'icode-inquiry-inbox' ) }
							icon="clock"
							value={ kpis.median_30d === null ? '–' : formatDuration( kpis.median_30d ) }
							trend={ sprintf( /* translators: %s: reply target like "2 h" */ __( 'Target: under %s', 'icode-inquiry-inbox' ), target ) }
							hint={ __( 'Median time to the first reply, last 30 days', 'icode-inquiry-inbox' ) }
						/>
					</>
				) : (
					[ 0, 1, 2, 3 ].map( ( i ) => <KpiCard key={ i } skeleton /> )
				) }
			</div>
		</>
	);
}
