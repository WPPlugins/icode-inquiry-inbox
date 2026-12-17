/**
 * Inbox: header with KPIs, views, combined filters, grouped list with bulk actions and
 * keyboard navigation, detail panel. State lives in the URL so views can be bookmarked.
 */
import { useState, useEffect, useCallback, useRef, useMemo } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button, Notice, Snackbar } from '@wordpress/components';
import { api, errorMessage } from '../shared/api';
import { data } from '../shared/format';
import {
	EMPTY_FILTERS,
	readUrl,
	writeUrl,
	resolveView,
	requestParams,
	hasActiveFilters,
} from './views';
import Header from './components/Header';
import ViewTabs, { SavedViews } from './components/ViewTabs';
import FilterBar from './components/FilterBar';
import ListHead, { ToolsRow } from './components/ListToolbar';
import Icon from '../shared/icons';
import { slotElements } from '../shared/slots';
import { UpsellNotice, MigrationNotice } from '../shared/ProHint';
import { PageHead } from '../shared/Shell';
import BulkBar from './components/BulkBar';
import InquiryList from './components/InquiryList';
import DetailPanel from './components/DetailPanel';
import NewInquiry from './components/NewInquiry';

const REFRESH_MS = 60000;
const PER_PAGE = 50;

/** Keeps the WP menu badge in sync without a reload. */
const updateMenuBadge = ( unread ) => {
	const menu = document.querySelector( '#toplevel_page_inquiry-inbox .wp-menu-name' );
	if ( ! menu ) {
		return;
	}
	let badge = menu.querySelector( '.awaiting-mod' );
	if ( ! unread ) {
		if ( badge ) {
			badge.remove();
		}
		return;
	}
	if ( ! badge ) {
		badge = document.createElement( 'span' );
		badge.innerHTML = '<span class="pending-count"></span>';
		menu.appendChild( document.createTextNode( ' ' ) );
		menu.appendChild( badge );
	}
	badge.className = `awaiting-mod count-${ unread }`;
	badge.querySelector( '.pending-count' ).textContent = String( unread );
};

const isTyping = ( el ) =>
	el &&
	( [ 'INPUT', 'TEXTAREA', 'SELECT' ].includes( el.tagName ) || el.isContentEditable || el.closest( '[role="dialog"], [role="menu"]' ) );

export default function App() {
	const initial = useMemo( readUrl, [] );
	const [ savedViews, setSavedViews ] = useState( data.savedViews || [] );
	const [ viewKey, setViewKey ] = useState( initial.key );
	const [ filters, setFilters ] = useState( initial.filters );
	const [ prefs, setPrefs ] = useState( data.prefs || { density: 'comfortable', group: 'date' } );
	const [ list, setList ] = useState( { items: [], total: 0, pages: 0, counts: {}, facets: {}, dates: {} } );
	const [ page, setPage ] = useState( 1 );
	const [ loading, setLoading ] = useState( true );
	const [ loadingMore, setLoadingMore ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ selectedId, setSelectedId ] = useState( initial.id );
	const [ checked, setChecked ] = useState( [] );
	const [ activeId, setActiveId ] = useState( initial.id );
	const [ replyFor, setReplyFor ] = useState( null );
	const [ toast, setToast ] = useState( '' );
	const [ kpis, setKpis ] = useState( null );
	const [ adding, setAdding ] = useState( false );
	const requestRef = useRef( 0 );
	const searchRef = useRef( null );

	const view = useMemo( () => resolveView( viewKey, savedViews ), [ viewKey, savedViews ] );
	const effective = useMemo(
		() => ( { ...filters, group: filters.group || prefs.group || 'date' } ),
		[ filters, prefs.group ]
	);
	const params = useMemo( () => requestParams( view, effective ), [ view, effective ] );

	const fetchPage = useCallback(
		( p, mode ) => {
			const req = ++requestRef.current;
			if ( mode === 'more' ) {
				setLoadingMore( true );
			} else if ( mode !== 'quiet' ) {
				setLoading( true );
			}
			return api
				.list( { ...params, page: p, per_page: PER_PAGE } )
				.then( ( res ) => {
					if ( req !== requestRef.current ) {
						return;
					}
					setList( ( prev ) => {
						let items = res.items;
						if ( mode === 'more' ) {
							const seen = new Set( prev.items.map( ( i ) => i.id ) );
							items = prev.items.concat( res.items.filter( ( i ) => ! seen.has( i.id ) ) );
						} else if ( mode === 'quiet' && prev.items.length > res.items.length ) {
							// Keep what was loaded further down; refresh the first page.
							const fresh = new Set( res.items.map( ( i ) => i.id ) );
							items = res.items.concat( prev.items.slice( res.items.length ).filter( ( i ) => ! fresh.has( i.id ) ) );
						}
						return { ...res, items };
					} );
					if ( mode !== 'quiet' ) {
						setPage( p );
					}
					setError( '' );
					updateMenuBadge( res.unread );
				} )
				.catch( ( e ) => req === requestRef.current && setError( errorMessage( e ) ) )
				.finally( () => {
					if ( req === requestRef.current ) {
						setLoading( false );
						setLoadingMore( false );
					}
				} );
		},
		[ params ]
	);

	const loadKpis = useCallback( () => api.summary().then( setKpis ).catch( () => {} ), [] );

	// New view/filters → first page, clear selection.
	useEffect( () => {
		setChecked( [] );
		fetchPage( 1, 'replace' );
	}, [ fetchPage ] );

	useEffect( () => {
		loadKpis();
	}, [ loadKpis ] );

	useEffect( () => {
		const t = setInterval( () => {
			if ( ! document.hidden ) {
				fetchPage( 1, 'quiet' );
				loadKpis();
			}
		}, REFRESH_MS );
		return () => clearInterval( t );
	}, [ fetchPage, loadKpis ] );

	useEffect( () => {
		writeUrl( viewKey, filters, selectedId );
	}, [ viewKey, filters, selectedId ] );

	const refresh = () => {
		fetchPage( 1, 'quiet' );
		loadKpis();
	};

	const changeView = ( key ) => {
		const next = resolveView( key, savedViews );
		setViewKey( next.key );
		setFilters( next.preset ? { ...next.preset } : { ...EMPTY_FILTERS, search: filters.search } );
	};

	const changeFilters = ( patch ) => setFilters( ( f ) => ( { ...f, ...patch } ) );

	const changePrefs = ( patch ) => {
		const next = { ...prefs, ...patch };
		setPrefs( next );
		api.savePrefs( patch ).catch( () => {} );
	};

	const loadMore = () => {
		if ( ! loadingMore && ! loading && page < list.pages ) {
			fetchPage( page + 1, 'more' );
		}
	};

	/** Called by the detail panel after any change, so the row updates immediately. */
	const onChanged = ( updated, message, reload = true ) => {
		if ( updated ) {
			setList( ( l ) => ( {
				...l,
				items: l.items.map( ( it ) => ( it.id === updated.id ? { ...it, ...updated } : it ) ),
			} ) );
		}
		if ( message ) {
			setToast( message );
		}
		if ( reload ) {
			refresh();
		}
	};

	const onDeleted = () => {
		setSelectedId( null );
		setToast( __( 'Inquiry deleted.', 'icode-inquiry-inbox' ) );
		refresh();
	};

	const open = ( id ) => {
		setSelectedId( id );
		setActiveId( id );
	};

	const exportUrl = ( scope = 'view', ids = null, format = '' ) => {
		const p = new URLSearchParams( ids ? { ids: ids.join( ',' ) } : { ...params, scope: scope === 'crm' ? 'all' : scope, ...( format ? { format } : {} ) } );
		return `${ data.exportUrl }&${ p }`;
	};

	// Saved views.
	const saveView = ( name, id = '', rename = false ) => {
		const { view: base, ...rest } = requestParams( { base: view.base, fixed: view.fixed }, { ...filters, group: '' } );
		const stored = rename && view.saved ? view.saved.params : { view: base, ...rest };
		return api.saveView( { id, name, params: stored } ).then( ( res ) => {
			setSavedViews( res.views );
			setViewKey( res.id );
			setToast( rename ? __( 'View renamed.', 'icode-inquiry-inbox' ) : __( 'View saved.', 'icode-inquiry-inbox' ) );
		} );
	};
	const deleteView = ( id ) =>
		api.deleteView( id ).then( ( res ) => {
			setSavedViews( res.views );
			if ( viewKey === id ) {
				changeView( 'all' );
			}
			setToast( __( 'View deleted.', 'icode-inquiry-inbox' ) );
		} );

	// Bulk actions.
	const runBulk = ( action, value, label ) =>
		api
			.bulk( checked, action, value )
			.then( ( res ) => {
				setToast(
					res.failed
						? sprintf(
								/* translators: 1: number changed, 2: number failed */
								__( '%1$d changed, %2$d could not be changed.', 'icode-inquiry-inbox' ),
								res.updated,
								res.failed
						  )
						: label ||
								sprintf(
									/* translators: %d: number of inquiries */
									_n( '%d inquiry updated.', '%d inquiries updated.', res.updated, 'icode-inquiry-inbox' ),
									res.updated
								)
				);
				setChecked( [] );
				fetchPage( 1, 'replace' );
				loadKpis();
			} )
			.catch( ( e ) => setToast( errorMessage( e ) ) );

	const toggleCheck = ( id ) =>
		setChecked( ( c ) => ( c.includes( id ) ? c.filter( ( x ) => x !== id ) : c.concat( id ) ) );

	// Keyboard: j/k or arrows move, Enter opens, r replies, x selects, / searches, Esc closes.
	useEffect( () => {
		const onKey = ( e ) => {
			if ( e.metaKey || e.ctrlKey || e.altKey ) {
				return;
			}
			if ( e.key === 'Escape' && ! isTyping( document.activeElement ) ) {
				if ( checked.length ) {
					setChecked( [] );
				} else if ( selectedId ) {
					setSelectedId( null );
				}
				return;
			}
			if ( isTyping( e.target ) ) {
				return;
			}
			const ids = list.items.map( ( i ) => i.id );
			const idx = ids.indexOf( activeId );
			const move = ( d ) => {
				e.preventDefault();
				const next = ids[ Math.max( 0, Math.min( ids.length - 1, idx + d ) ) ] ?? ids[ 0 ];
				if ( next ) {
					setActiveId( next );
					if ( selectedId ) {
						setSelectedId( next );
					}
					const row = document.querySelector( `[data-iib-row="${ next }"]` );
					if ( row ) {
						row.focus( { preventScroll: true } );
						row.scrollIntoView( { block: 'nearest' } );
					}
					if ( idx + d >= ids.length - 3 ) {
						loadMore();
					}
				}
			};
			switch ( e.key ) {
				case 'j':
				case 'ArrowDown':
					move( 1 );
					break;
				case 'k':
				case 'ArrowUp':
					move( -1 );
					break;
				case 'Enter':
					if ( activeId && e.target.closest && ! e.target.closest( 'button:not([data-iib-row]), a' ) ) {
						e.preventDefault();
						open( activeId );
					}
					break;
				case 'r':
					if ( activeId && data.currentUser.canManage ) {
						e.preventDefault();
						open( activeId );
						setReplyFor( activeId );
					}
					break;
				case 'x':
					if ( activeId && data.currentUser.canManage ) {
						e.preventDefault();
						toggleCheck( activeId );
					}
					break;
				case '/':
					e.preventDefault();
					if ( searchRef.current ) {
						searchRef.current.focus();
					}
					break;
			}
		};
		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	} );

	const totalEver = ( list.counts.all || 0 ) + ( list.counts.spam || 0 );
	const active = hasActiveFilters( filters );
	const fatal = error && ! list.items.length && ! loading && list.counts.all === undefined;

	const createTest = () =>
		api
			.create( {
				source: 'other',
				name: 'Test Testić',
				email: 'test@example.com',
				phone: '',
				message: __( 'This is a test inquiry. You can delete it after trying the inbox.', 'icode-inquiry-inbox' ),
				arrival_date: '',
				departure_date: '',
				guests: 2,
				segment: '',
			} )
			.then( ( item ) => {
				setToast( __( 'Test inquiry created.', 'icode-inquiry-inbox' ) );
				open( item.id );
				fetchPage( 1, 'replace' );
				loadKpis();
			} )
			.catch( ( e ) => setToast( errorMessage( e ) ) );

	if ( fatal ) {
		return (
			<div className="iib-inbox">
				<PageHead eyebrow={ __( 'Daily workspace', 'icode-inquiry-inbox' ) } title={ __( 'Inquiries', 'icode-inquiry-inbox' ) } />
				<div className="iib-error-state" role="alert">
					<Icon name="alert" size={ 24 } />
					<p className="iib-error-state__title">{ __( 'Connection temporarily unavailable', 'icode-inquiry-inbox' ) }</p>
					<p>
						{ error } { __( 'Your inquiries are not affected.', 'icode-inquiry-inbox' ) }
					</p>
					<Button variant="primary" className="iib-btn" onClick={ () => fetchPage( 1, 'replace' ) }>
						{ __( 'Try again', 'icode-inquiry-inbox' ) }
					</Button>
				</div>
			</div>
		);
	}

	return (
		<div className={ `iib-inbox iib-density-${ prefs.density } ${ selectedId ? 'has-selection' : '' }` }>
			<MigrationNotice />
			{ slotElements( 'page.notices', { page: 'inbox' } ) }
			<UpsellNotice />
			<Header
				counts={ list.counts }
				kpis={ kpis }
				exportUrl={ exportUrl }
				onKpi={ ( key ) => changeView( key ) }
				onNew={ () => setAdding( true ) }
			/>
			<div className="iib-workspace">
				<div className="iib-controls">
					<ViewTabs current={ view } counts={ list.counts } onView={ changeView } />
					<FilterBar
						view={ view }
						filters={ filters }
						facets={ list.facets || {} }
						dates={ list.dates || {} }
						onChange={ changeFilters }
						onReset={ () => setFilters( { ...EMPTY_FILTERS, sort: filters.sort } ) }
					/>
					<ToolsRow
						search={ filters.search }
						onSearch={ ( search ) => changeFilters( { search } ) }
						searchRef={ searchRef }
						sort={ list.sort || filters.sort || 'waiting' }
						group={ effective.group }
						density={ prefs.density }
						onSort={ ( sort ) => changeFilters( { sort } ) }
						onGroup={ ( group ) => {
							changeFilters( { group: '' } );
							changePrefs( { group } );
						} }
						onDensity={ ( density ) => changePrefs( { density } ) }
					>
						<SavedViews
							current={ view }
							saved={ savedViews }
							onView={ changeView }
							canSave={ active }
							onSave={ saveView }
							onDelete={ deleteView }
							filters={ filters }
						/>
					</ToolsRow>
				</div>
				<div className="iib-inbox__body">
					<div className="iib-inbox__list-pane">
						{ checked.length > 0 ? (
							<BulkBar
								count={ checked.length }
								view={ view }
								onRun={ runBulk }
								onClear={ () => setChecked( [] ) }
								exportHref={ exportUrl( 'ids', checked ) }
							/>
						) : (
							<ListHead
								shown={ list.items.length }
								total={ list.total }
								loading={ loading }
								density={ prefs.density }
								allChecked={ false }
								onCheckAll={ () => setChecked( list.items.map( ( i ) => i.id ) ) }
								canCheck={ !! data.currentUser.canManage && list.items.length > 0 }
							/>
						) }
						{ error && (
							<Notice status="error" isDismissible={ false } actions={ [ { label: __( 'Try again', 'icode-inquiry-inbox' ), onClick: () => fetchPage( 1, 'replace' ) } ] }>
								{ error }
							</Notice>
						) }
						<InquiryList
							view={ view }
							items={ list.items }
							loading={ loading }
							loadingMore={ loadingMore }
							total={ list.total }
							hasMore={ page < list.pages }
							onMore={ loadMore }
							group={ effective.group }
							sort={ list.sort || filters.sort }
							selectedId={ selectedId }
							activeId={ activeId }
							onOpen={ open }
							onFocusRow={ setActiveId }
							checked={ checked }
							onCheck={ toggleCheck }
							canCheck={ !! data.currentUser.canManage }
							hasFilters={ active }
							onReset={ () => setFilters( { ...EMPTY_FILTERS } ) }
							totalEver={ totalEver }
							onTest={ data.currentUser.canManage ? createTest : null }
						/>
						<p className="iib-kbd-hint">
							{ __( 'Keyboard:', 'icode-inquiry-inbox' ) } <kbd>j</kbd>/<kbd>k</kbd> { __( 'select', 'icode-inquiry-inbox' ) } · <kbd>Enter</kbd> { __( 'open', 'icode-inquiry-inbox' ) } · <kbd>r</kbd> { __( 'reply', 'icode-inquiry-inbox' ) } · <kbd>x</kbd> { __( 'tick', 'icode-inquiry-inbox' ) } · <kbd>/</kbd> { __( 'search', 'icode-inquiry-inbox' ) }
						</p>
					</div>
					<div className="iib-inbox__detail-pane">
						{ selectedId ? (
							<DetailPanel
								key={ selectedId }
								id={ selectedId }
								startReply={ replyFor === selectedId }
								onReplyStarted={ () => setReplyFor( null ) }
								onClose={ () => setSelectedId( null ) }
								onChanged={ onChanged }
								onDeleted={ onDeleted }
							/>
						) : (
							<div className="iib-detail-empty">
								<span className="iib-empty__icon">
									<Icon name="inbox" size={ 24 } />
								</span>
								<p className="iib-empty__title">{ __( 'No inquiry selected', 'icode-inquiry-inbox' ) }</p>
								<p className="iib-muted">
									{ list.items.length || loading
										? __( 'Select an inquiry on the left to see the details.', 'icode-inquiry-inbox' )
										: __( 'Choose another view or remove the filters.', 'icode-inquiry-inbox' ) }
								</p>
							</div>
						) }
					</div>
				</div>
			</div>
			{ adding && (
				<NewInquiry
					onClose={ () => setAdding( false ) }
					onCreated={ ( item ) => {
						setAdding( false );
						setToast( __( 'Inquiry saved.', 'icode-inquiry-inbox' ) );
						open( item.id );
						fetchPage( 1, 'replace' );
						loadKpis();
					} }
				/>
			) }
			{ toast && (
				<div className="iib-snackbar" aria-live="polite">
					<Snackbar onRemove={ () => setToast( '' ) }>{ toast }</Snackbar>
				</div>
			) }
		</div>
	);
}

