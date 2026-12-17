/**
 * REST client for the inquiry-inbox/v1 namespace. @wordpress/api-fetch adds the wp_rest nonce.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const NS = '/inquiry-inbox/v1';

const clean = ( params ) =>
	Object.fromEntries(
		Object.entries( params ).filter(
			( [ , v ] ) => v !== '' && v !== null && v !== undefined
		)
	);

export const api = {
	/** Any request to the Inquiry Inbox REST namespace (extensions use it for their routes). */
	request: ( path, options = {} ) => apiFetch( { path: `${ NS }${ path }`, ...options } ),
	list: ( params ) =>
		apiFetch( { path: addQueryArgs( `${ NS }/inquiries`, clean( params ) ) } ),
	get: ( id, markRead = true ) =>
		apiFetch( {
			path: addQueryArgs(
				`${ NS }/inquiries/${ id }`,
				markRead ? {} : { mark_read: 0 }
			),
		} ),
	update: ( id, data ) =>
		apiFetch( { path: `${ NS }/inquiries/${ id }`, method: 'PATCH', data } ),
	remove: ( id ) =>
		apiFetch( { path: `${ NS }/inquiries/${ id }`, method: 'DELETE' } ),
	note: ( id, note ) =>
		apiFetch( {
			path: `${ NS }/inquiries/${ id }/notes`,
			method: 'POST',
			data: { note },
		} ),
	reply: ( id, data ) =>
		apiFetch( {
			path: `${ NS }/inquiries/${ id }/reply`,
			method: 'POST',
			data,
		} ),
	markReplied: ( id, via = '' ) =>
		apiFetch( {
			path: `${ NS }/inquiries/${ id }/mark-replied`,
			method: 'POST',
			data: { via },
		} ),
	notSpam: ( id ) =>
		apiFetch( { path: `${ NS }/inquiries/${ id }/not-spam`, method: 'POST' } ),
	bulk: ( ids, action, value = '' ) =>
		apiFetch( {
			path: `${ NS }/inquiries/bulk`,
			method: 'POST',
			data: { ids, action, value },
		} ),
	create: ( payload ) => apiFetch( { path: `${ NS }/inquiries`, method: 'POST', data: payload } ),
	summary: () => apiFetch( { path: `${ NS }/inquiries/summary` } ),
	saveView: ( view ) =>
		apiFetch( { path: `${ NS }/views`, method: 'POST', data: view } ),
	deleteView: ( id ) =>
		apiFetch( { path: `${ NS }/views/${ id }`, method: 'DELETE' } ),
	savePrefs: ( prefs ) =>
		apiFetch( { path: `${ NS }/views/prefs`, method: 'POST', data: prefs } ),
	settings: () => apiFetch( { path: `${ NS }/settings` } ),
	healthCheck: ( plugin = '' ) =>
		apiFetch( { path: `${ NS }/health/check`, method: 'POST', data: plugin ? { plugin } : {} } ),
	saveSettings: ( data ) =>
		apiFetch( { path: `${ NS }/settings`, method: 'POST', data } ),
	resetSegments: ( industries ) =>
		apiFetch( {
			path: `${ NS }/settings/reset-segments`,
			method: 'POST',
			data: { industries },
		} ),
	applyIndustries: ( industries ) =>
		apiFetch( {
			path: `${ NS }/settings/industries`,
			method: 'POST',
			data: { industries },
		} ),
};

export const errorMessage = ( e ) =>
	( e && e.message ) || 'Request failed';
