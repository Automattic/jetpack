import { renderHook, waitFor } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import useProductInfo from '..';

jest.mock( '@wordpress/api-fetch' );

describe( 'useProductInfo', () => {
	it( 'preserves Social pricing when Pro is unavailable', async () => {
		const pricing = { full_price: 120, discount_price: 60, currency_code: 'USD' };
		apiFetch.mockResolvedValueOnce( { social: { pricing_for_ui: pricing } } );
		const { result } = renderHook( () => useProductInfo() );
		await waitFor( () =>
			expect( result.current ).toEqual( { social: pricing, pro: null, isLoading: false } )
		);
	} );

	it( 'finishes loading without offers when the products response is null', async () => {
		apiFetch.mockResolvedValueOnce( null );
		const { result } = renderHook( () => useProductInfo() );
		await waitFor( () =>
			expect( result.current ).toEqual( { social: null, pro: null, isLoading: false } )
		);
	} );

	it.each( [
		[ 'missing ownership', {}, undefined, false ],
		[ 'eligible', {}, false, true ],
		[ 'outside the catalog', { catalog_available: false }, false, false ],
		[ 'ineligible', { available: false }, false, false ],
		[ 'already purchased', {}, true, false ],
		[ 'missing its price', { full_price: undefined }, false, false ],
		[ 'missing its billing term', { product_term: undefined }, false, false ],
	] )( 'checks the Pro offer when %s', async ( _scenario, overrides, owned, visible ) => {
		const pro = {
			has_paid_plan_for_product: owned,
			pricing_for_ui: {
				catalog_available: true,
				available: true,
				wpcom_product_slug: 'jetpack_pro_yearly',
				full_price: 600,
				product_term: 'year',
				currency_code: 'USD',
				...overrides,
			},
		};
		apiFetch.mockResolvedValueOnce( { pro } );
		const { result } = renderHook( () => useProductInfo() );
		await waitFor( () => expect( result.current.isLoading ).toBe( false ) );
		expect( result.current.pro ).toEqual( visible ? pro : null );
	} );
} );
