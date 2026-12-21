import { getUpgradeURL } from './connection';

const CHECKOUT =
	'https://wordpress.com/checkout/123/jetpack_boost_yearly?redirect_to=admin.php%3Fpage%3Djetpack-boost%23%2Fpurchase-successful&site=example.com';
const BOOST_SCREEN = 'https://example.com/wp-admin/admin.php?page=jetpack-boost#/getting-started';

test( 'sends Back from checkout to the Boost screen only when given one', () => {
	expect( getUpgradeURL( 'example.com', true, '123' ) ).toBe( CHECKOUT );

	const withBack = new URL( getUpgradeURL( 'example.com', true, '123', BOOST_SCREEN ) );
	expect( withBack.searchParams.get( 'checkoutBackUrl' ) ).toBe( BOOST_SCREEN );
	withBack.searchParams.delete( 'checkoutBackUrl' );
	expect( withBack.toString() ).toBe( CHECKOUT );
} );
