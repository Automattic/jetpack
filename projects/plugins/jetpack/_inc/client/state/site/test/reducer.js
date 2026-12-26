import {
	hasWordAds,
	siteHasFeature,
	hasActiveProPurchase,
	hasActiveCompletePurchase,
	hasActiveSecurityPurchase,
	hasActiveSearchPurchase,
	hasActiveGrowthPurchase,
	hasActiveBoostPurchase,
	isDoneFetchingConnectedPlugins,
	getConnectedPlugins,
	getConnectedPluginsMap,
} from '../reducer';

describe( 'site selectors', () => {
	const connectedPlugins = [
		{ slug: 'slug1', name: 'name1' },
		{ slug: 'slug2', name: 'name2' },
	];
	const active = [ 'feature_active_01', 'feature_active_02', 'feature_active_03' ];
	const baseInState = {
		jetpack: {
			siteData: {
				requests: {
					isDoneFetchingConnectedPlugins: true,
				},
				data: {
					site: {
						connectedPlugins,
						features: {
							active,
						},
					},
				},
			},
		},
	};
	let inState;

	beforeEach( () => {
		inState = JSON.parse( JSON.stringify( baseInState ) );
	} );

	describe( '#isDoneFetchingConnectedPlugins', () => {
		test( 'should return true when set true', () => {
			const result = isDoneFetchingConnectedPlugins( inState );

			expect( result ).toBe( true );
		} );

		test( 'should return false when set to false', () => {
			inState.jetpack.siteData.requests.isDoneFetchingConnectedPlugins = false;

			const result = isDoneFetchingConnectedPlugins( inState );

			expect( result ).toBe( false );
		} );

		test( 'should return false when not set', () => {
			delete inState.jetpack.siteData.requests.isDoneFetchingConnectedPlugins;

			const result = isDoneFetchingConnectedPlugins( inState );

			expect( result ).toBe( false );
		} );
	} );

	describe( '#getConnectedPlugins', () => {
		test( 'should return null if still fetching connected plugins', () => {
			inState.jetpack.siteData.requests.isDoneFetchingConnectedPlugins = false;

			const result = getConnectedPlugins( inState );

			expect( result ).toBeNull();
		} );

		test( 'should return connected plugins if finished fetching', () => {
			const result = getConnectedPlugins( inState );

			expect( result ).toEqual( connectedPlugins );
		} );
	} );

	describe( '#getConnectedPluginsMap', () => {
		test( 'should return null if still fetching connected plugins', () => {
			inState.jetpack.siteData.requests.isDoneFetchingConnectedPlugins = false;

			const result = getConnectedPluginsMap( inState );

			expect( result ).toBeNull();
		} );

		test( 'should return slug keyed object map of connected plugins when available', () => {
			const expectedMap = {
				slug1: { name: 'name1' },
				slug2: { name: 'name2' },
			};

			const result = getConnectedPluginsMap( inState );

			expect( result ).toEqual( expectedMap );
		} );
	} );

	describe( '#siteHasFeature()', () => {
		test( 'should return False when feature param is not defined', () => {
			const activeFeature = siteHasFeature( inState );
			expect( activeFeature ).toBe( false );
		} );

		test( 'should return False when feature is not defined in the active array', () => {
			const activeFeature = siteHasFeature( inState, 'unknown-feature' );
			expect( activeFeature ).toBe( false );
		} );

		test( 'should return True when feature is defined in the active array', () => {
			const activeFeature = siteHasFeature( inState, 'feature_active_01' );
			expect( activeFeature ).toBe( true );
		} );
	} );
} );

it.each( [ 'jetpack_pro_yearly', 'jetpack_pro_bi_yearly', 'jetpack_pro_monthly' ] )(
	'keeps %s distinct from Complete while recognizing its included products',
	product_slug => {
		const state = { jetpack: { siteData: { data: { plan: { product_slug } } } } };
		expect( hasActiveProPurchase( state ) ).toBe( true );
		expect( hasActiveCompletePurchase( state ) ).toBe( false );
		for ( const selector of [
			hasActiveSecurityPurchase,
			hasActiveSearchPurchase,
			hasActiveGrowthPurchase,
			hasActiveBoostPurchase,
		] ) {
			expect( selector( state ) ).toBe( true );
		}
	}
);

it.each( [
	[ 'jetpack_pro_yearly', undefined, true ],
	[ 'jetpack_complete', [], true ],
	[ 'jetpack_growth_yearly', [], true ],
	[ 'jetpack_free', [ 'wordads' ], true ],
	[ 'jetpack_free', [], false ],
] )( 'checks WordAds access for %s with features %j', ( product_slug, active, expected ) => {
	const data = { plan: { product_slug }, site: { features: { active } } };
	expect( hasWordAds( { jetpack: { siteData: { data } } } ) ).toBe( expected );
} );

it.each( [
	[ 'active', true ],
	[ 'expired', false ],
] )( 'checks WordAds access with an %s Creator purchase', ( subscription_status, expected ) => {
	const sitePurchases = [ { product_slug: 'jetpack_creator_yearly', subscription_status } ];
	expect( hasWordAds( { jetpack: { siteData: { data: { sitePurchases } } } } ) ).toBe( expected );
} );
