/**
 * Page frame shared by inbox, reports and settings: page head (eyebrow, title, subtitle,
 * actions) and KPI cards with an icon and a comparison line. The product bar above is
 * rendered by PHP (Admin\Topbar).
 */
import Icon from './icons';

export const PageHead = ( { eyebrow, title, subtitle, actions, className = '' } ) => (
	<header className={ `iib-pagehead ${ className }` }>
		<div className="iib-pagehead__text">
			{ eyebrow && <p className="iib-eyebrow">{ eyebrow }</p> }
			<h1 className="iib-page-title">{ title }</h1>
			{ subtitle && <p className="iib-page-subtitle">{ subtitle }</p> }
		</div>
		{ actions && <div className="iib-pagehead__actions">{ actions }</div> }
	</header>
);

/**
 * KPI card. trend: { dir: 'up'|'down'|'flat', text } or a plain string for a muted hint.
 *
 * @param {Object} props Props.
 */
export const KpiCard = ( { label, value, icon, trend, tone, onClick, hint, skeleton } ) => {
	if ( skeleton ) {
		return (
			<div className="iib-kpi is-skeleton" aria-hidden="true">
				<span className="iib-skel iib-skel--text" />
				<span className="iib-skel iib-skel--value" />
				<span className="iib-skel iib-skel--text" />
			</div>
		);
	}
	const Tag = onClick ? 'button' : 'div';
	const t = typeof trend === 'string' ? { text: trend } : trend;
	return (
		<Tag type={ onClick ? 'button' : undefined } className={ `iib-kpi ${ tone ? 'is-' + tone : '' }` } onClick={ onClick } title={ hint }>
			<span className="iib-kpi__head">
				<span className="iib-kpi__label">{ label }</span>
				{ icon && <Icon name={ icon } size={ 17 } className="iib-kpi__icon" /> }
			</span>
			<span className="iib-kpi__value">{ value }</span>
			{ t && t.text && (
				<span className={ `iib-kpi__trend ${ t.dir ? 'is-' + t.dir : '' } ${ t.mood ? 'is-' + t.mood : '' }` }>
					{ t.dir === 'up' && <Icon name="trendUp" size={ 13 } /> }
					{ t.dir === 'down' && <Icon name="trendDown" size={ 13 } /> }
					{ t.text }
				</span>
			) }
		</Tag>
	);
};

/** Button with a leading icon; WP Button keeps focus handling and busy state. */
export const iconLabel = ( name, text ) => (
	<>
		<Icon name={ name } size={ 17 } />
		<span>{ text }</span>
	</>
);
