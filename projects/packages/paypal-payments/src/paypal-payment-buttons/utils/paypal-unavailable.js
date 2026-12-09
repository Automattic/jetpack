/**
 * PayPal Payment Buttons - Whether WordPress.com has turned live PayPal off, shared by every block.
 *
 * @package
 */

import apiFetch from '@wordpress/api-fetch'; // eslint-disable-line import/no-unresolved
import { API_BASE } from './api-base';
import { toast } from './toast';
import { getUserFriendlyError, isPayPalUnavailable } from './validation';

let unavailable = false;
const listeners = new Set();

/**
 * Call a function when PayPal turns unavailable.
 *
 * @param {Function} listener - Called with no arguments.
 * @return {Function} Unsubscribes the listener.
 */
export function subscribeToUnavailable( listener ) {
	listeners.add( listener );
	return () => listeners.delete( listener );
}

/**
 * Whether a PayPal request in this editor was refused because PayPal is off.
 *
 * @return {boolean} True once refused, until the page reloads.
 */
export function isUnavailable() {
	return unavailable;
}

/**
 * Watch every PayPal request for the refusal. The request still fails for its caller.
 */
export function watchForUnavailable() {
	apiFetch.use( ( options, next ) =>
		next( options ).catch( err => {
			if ( ! unavailable && options.path?.startsWith( API_BASE ) && isPayPalUnavailable( err ) ) {
				unavailable = true;
				toast( 'warning', getUserFriendlyError( err ) );
				listeners.forEach( listener => listener() );
			}
			throw err;
		} )
	);
}
