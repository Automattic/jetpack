/**
 * Tests for the store that says WordPress.com has turned live PayPal off.
 *
 * @package
 */

import { API_BASE } from '../../src/paypal-payment-buttons/utils/api-base';

const mockToast = jest.fn();
jest.mock( '../../src/paypal-payment-buttons/utils/toast', () => ( {
	toast: ( ...args ) => mockToast( ...args ),
} ) );

const refusal = {
	code: 'platform_production_not_enabled',
	message: 'PayPal is temporarily unavailable. Please try again later.',
	data: { status: 403 },
};

/**
 * A fresh store, with the middleware it registers.
 *
 * @return {object} The store's exports and `middleware`.
 */
function loadStore() {
	let store;
	jest.isolateModules( () => {
		const apiFetch = require( '@wordpress/api-fetch' );
		store = require( '../../src/paypal-payment-buttons/utils/paypal-unavailable' );
		store.watchForUnavailable();
		store = { ...store, middleware: apiFetch.use.mock.calls[ 0 ][ 0 ] };
	} );
	return store;
}

beforeEach( () => {
	mockToast.mockClear();
} );

describe( 'watchForUnavailable', () => {
	it( 'turns PayPal unavailable on the refusal, once, and still rejects', async () => {
		const { middleware, isUnavailable, subscribeToUnavailable } = loadStore();
		const listener = jest.fn();
		subscribeToUnavailable( listener );
		const refuse = () => Promise.reject( refusal );

		await expect( middleware( { path: `${ API_BASE }/onboarding/status` }, refuse ) ).rejects.toBe(
			refusal
		);
		await expect( middleware( { path: `${ API_BASE }/buttons` }, refuse ) ).rejects.toBe( refusal );

		expect( isUnavailable() ).toBe( true );
		expect( listener ).toHaveBeenCalledTimes( 1 );
		expect( mockToast.mock.calls ).toEqual( [ [ 'warning', refusal.message ] ] );
	} );

	it( 'ignores the refusal on a request outside PayPal', async () => {
		const { middleware, isUnavailable } = loadStore();

		await expect(
			middleware( { path: '/wp/v2/posts' }, () => Promise.reject( refusal ) )
		).rejects.toBe( refusal );

		expect( isUnavailable() ).toBe( false );
		expect( mockToast ).not.toHaveBeenCalled();
	} );
} );
