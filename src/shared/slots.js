/**
 * Extension points of the admin apps. Extensions (e.g. Inquiry Inbox Pro) add to them with
 * wp.hooks.addFilter( 'inquiryInbox.<name>', 'my-plugin', callback ). See README → "Extending".
 */
import { applyFilters } from '@wordpress/hooks';

export const HOOK_PREFIX = 'inquiryInbox.';

/**
 * Value of an extension point.
 *
 * @param {string} name     Slot name, e.g. "detail.sections".
 * @param {*}      fallback Value without extensions.
 * @param {...*}   args     Context passed to the callbacks.
 * @return {*} Filtered value.
 */
export const slot = ( name, fallback, ...args ) => applyFilters( HOOK_PREFIX + name, fallback, ...args );

/**
 * React elements of an extension point (a list of elements, each with a key).
 *
 * @param {string} name Slot name.
 * @param {Object} ctx  Context.
 * @return {Array} Elements.
 */
export const slotElements = ( name, ctx ) => {
	const out = slot( name, [], ctx );
	return Array.isArray( out ) ? out.filter( Boolean ) : [];
};
