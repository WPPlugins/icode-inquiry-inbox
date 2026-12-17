/**
 * Built-in views, URL <-> filter state.
 */
import { slot } from '../shared/slots';
import { __ } from '@wordpress/i18n';
import { vocab } from '../shared/vocab';

export const LIST_KEYS = [ 'status', 'segment', 'channel', 'assignee', 'form', 'campaign', 'landing', 'arrival_month' ];
export const SCALAR_KEYS = [ 'date', 'date_from', 'date_to', 'search', 'sort', 'group', 'channel_field' ];

export const EMPTY_FILTERS = {
	status: [],
	segment: [],
	channel: [],
	assignee: [],
	form: [],
	campaign: [],
	landing: [],
	arrival_month: [],
	date: '',
	date_from: '',
	date_to: '',
	search: '',
	sort: '',
	group: '',
	channel_field: '',
	cf: {},
};

/** Built-in views: a base scope plus fixed filters. "count" refers to the counts of the list response. */
export const builtinViews = () => {
	const out = baseViews();
	// Extensions add views with { key, label, base, fixed, count, after } (e.g. "Mine").
	slot( 'inbox.views', [] ).forEach( ( v ) => {
		const at = v.after ? out.findIndex( ( x ) => x.key === v.after ) : -1;
		out.splice( at >= 0 ? at + 1 : out.length, 0, v );
	} );
	return out;
};

const baseViews = () => [
	{ key: 'needs_reply', label: __( 'Needs reply', 'icode-inquiry-inbox' ), base: 'needs_reply', fixed: {}, count: 'needs_reply', hot: true },
	{ key: 'overdue', label: __( 'Overdue', 'icode-inquiry-inbox' ), base: 'overdue', fixed: {}, count: 'overdue', alert: true },
	{ key: 'offer_sent', label: __( 'Offer sent', 'icode-inquiry-inbox' ), base: 'all', fixed: { status: [ 'offer_sent' ] }, count: 'offer_sent', title: __( 'Offers waiting for the guest. “Follow up” marks those without an answer for a few days.', 'icode-inquiry-inbox' ) },
	{ key: 'booked', label: vocab().won, base: 'all', fixed: { status: [ 'won' ] }, count: 'won' },
	{ key: 'all', label: __( 'All', 'icode-inquiry-inbox' ), base: 'all', fixed: {}, count: 'all' },
	{ key: 'spam', label: __( 'Spam', 'icode-inquiry-inbox' ), base: 'spam', fixed: {}, count: 'spam' },
];

const split = ( v ) => ( v ? String( v ).split( ',' ).filter( Boolean ) : [] );

/** Filter state from a flat params object (URL or saved view). */
export const filtersFromParams = ( params ) => {
	const f = { ...EMPTY_FILTERS };
	LIST_KEYS.forEach( ( k ) => ( f[ k ] = split( params[ k ] ) ) );
	SCALAR_KEYS.forEach( ( k ) => ( f[ k ] = params[ k ] || '' ) );
	// Custom inquiry fields: cf_<key>=value or min..max.
	f.cf = {};
	Object.keys( params || {} ).forEach( ( k ) => 0 === k.indexOf( 'cf_' ) && params[ k ] && ( f.cf[ k.slice( 3 ) ] = String( params[ k ] ) ) );
	return f;
};

/** Flat params (comma lists) from filter state; empty values dropped. */
export const paramsFromFilters = ( f ) => {
	const p = {};
	LIST_KEYS.forEach( ( k ) => f[ k ] && f[ k ].length && ( p[ k ] = f[ k ].join( ',' ) ) );
	SCALAR_KEYS.forEach( ( k ) => f[ k ] && ( p[ k ] = f[ k ] ) );
	Object.entries( f.cf || {} ).forEach( ( [ k, v ] ) => v && v !== '..' && ( p[ 'cf_' + k ] = v ) );
	return p;
};

/** Resolves a view key (built-in or saved) to { key, label, base, fixed, saved }. */
export const resolveView = ( key, saved ) => {
	const b = builtinViews().find( ( v ) => v.key === key );
	if ( b ) {
		return b;
	}
	const s = ( saved || [] ).find( ( v ) => v.id === key );
	if ( s ) {
		const { view, ...rest } = s.params || {};
		return { key: s.id, label: s.name, base: view || 'all', fixed: {}, saved: s, preset: filtersFromParams( rest ) };
	}
	return builtinViews()[ 0 ];
};

/** Request params for a view + the user's filters (fixed view filters win). */
export const requestParams = ( view, filters ) => {
	const merged = { ...filters };
	Object.entries( view.fixed || {} ).forEach( ( [ k, v ] ) => ( merged[ k ] = v ) );
	return { view: view.base, ...paramsFromFilters( merged ) };
};

export const hasActiveFilters = ( f ) =>
	LIST_KEYS.some( ( k ) => f[ k ] && f[ k ].length ) || !! f.date || !! f.search || Object.values( f.cf || {} ).some( ( v ) => v && v !== '..' );

/** Whether the filters differ from what the (saved) view stores. */
export const differsFromView = ( view, f ) => {
	const base = view.preset || EMPTY_FILTERS;
	return JSON.stringify( paramsFromFilters( { ...f, sort: '', group: '' } ) ) !== JSON.stringify( paramsFromFilters( { ...base, sort: '', group: '' } ) );
};

export const readUrl = () => {
	const q = new URLSearchParams( window.location.search );
	const params = Object.fromEntries( q.entries() );
	// v0.2 links: ?view=all&segment=x (reports drill-down) keep working.
	let key = params.v || params.view || 'needs_reply';
	if ( params.status === 'spam' ) {
		key = 'spam';
	}
	return {
		key,
		id: parseInt( params.inquiry, 10 ) || null,
		filters: filtersFromParams( params ),
	};
};

export const writeUrl = ( key, filters, id ) => {
	const q = new URLSearchParams();
	const page = new URLSearchParams( window.location.search ).get( 'page' );
	if ( page ) {
		q.set( 'page', page );
	}
	q.set( 'v', key );
	Object.entries( paramsFromFilters( filters ) ).forEach( ( [ k, v ] ) => q.set( k, v ) );
	if ( id ) {
		q.set( 'inquiry', id );
	}
	window.history.replaceState( null, '', `${ window.location.pathname }?${ q }` );
};
