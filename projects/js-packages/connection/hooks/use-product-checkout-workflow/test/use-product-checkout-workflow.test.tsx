import { jest } from '@jest/globals';
import { act, renderHook } from '@testing-library/react';

const registerSite = jest.fn< ( options: Record< string, unknown > ) => Promise< unknown > >();
let isRegistered = false;
jest.unstable_mockModule( '@automattic/jetpack-api', () => ( {
	__esModule: true,
	default: { setApiRoot: jest.fn(), setApiNonce: jest.fn() },
} ) );
jest.unstable_mockModule( '@wordpress/data', () => ( {
	__esModule: true,
	useDispatch: () => ( { registerSite } ),
	useSelect: () => undefined,
	createReduxStore: jest.fn(),
	register: jest.fn(),
} ) );
jest.unstable_mockModule( '../../../components/use-connection', () => ( {
	__esModule: true,
	default: () => ( {
		isUserConnected: false,
		isRegistered,
		handleConnectUser: jest.fn(),
	} ),
} ) );
jest.unstable_mockModule( '../../../helpers/get-calypso-origin', () => ( {
	__esModule: true,
	default: () => 'https://wordpress.com/',
} ) );
jest.unstable_mockModule( '../../../state/store.jsx', () => ( {
	__esModule: true,
	STORE_ID: 'jetpack-connection',
} ) );
const assignLocation = jest.fn< ( url: string ) => void >();
jest.unstable_mockModule( '../../../state/assignLocation', () => ( {
	__esModule: true,
	assignLocation,
} ) );

const useProductCheckoutWorkflow = ( await import( '../index' ) ).default;

const props = {
	productSlug: 'jetpack_backup_t1_yearly',
	redirectUrl: 'https://example.org/wp-admin/',
	siteSuffix: 'example.org',
	adminUrl: 'https://example.org/wp-admin/',
	from: 'my-jetpack',
};

const BACK_URL = 'https://example.org/wp-admin/admin.php?page=my-jetpack#/add-boost';
const SITE_CHECKOUT =
	'https://wordpress.com/checkout/example.org/jetpack_backup_t1_yearly?site=example.org&source=my-jetpack&redirect_to=https%3A%2F%2Fexample.org%2Fwp-admin%2F&unlinked=1';
const CONNECT_AFTER_CHECKOUT =
	'https://wordpress.com/checkout/jetpack/jetpack_backup_t1_yearly?connect_after_checkout=true&admin_url=https%3A%2F%2Fexample.org%2Fwp-admin%2F&from_site_slug=example.org&source=my-jetpack&redirect_to=https%3A%2F%2Fexample.org%2Fwp-admin%2F&unlinked=1';

const runCheckout = async (
	extra: { connectAfterCheckout?: boolean; checkoutBackUrl?: string },
	redirect: string | null = null
) => {
	assignLocation.mockClear();
	const { result } = renderHook( () => useProductCheckoutWorkflow( { ...props, ...extra } ) );
	await act( async () => {
		await result.current.run( undefined, redirect );
	} );
	return new URL( assignLocation.mock.lastCall?.[ 0 ] ?? '' );
};

describe( 'useProductCheckoutWorkflow', () => {
	afterEach( () => {
		isRegistered = false;
	} );

	it( 'stops the busy state and reports the error when site registration fails', async () => {
		registerSite.mockRejectedValue( new Error( 'Registration failed' ) );
		const { result } = renderHook( () => useProductCheckoutWorkflow( props ) );

		await act( async () => {
			await result.current.run();
		} );

		expect( result.current.hasCheckoutStarted ).toBe( false );
		expect( result.current.checkoutError ).toBe( 'Registration failed' );
		expect( registerSite.mock.lastCall?.[ 0 ] ).not.toHaveProperty( 'from' );
	} );

	it.each( [
		[
			'rejects on an unregistered site',
			false,
			() => Promise.reject( new Error( 'Lookup failed' ) ),
		],
		[
			'throws on a registered site',
			true,
			() => {
				throw new Error( 'Lookup failed' );
			},
		],
	] )(
		'stops the busy state and reports the error when the product lookup %s',
		async ( _, registered, impl ) => {
			isRegistered = registered;
			registerSite.mockResolvedValue( {} );
			const siteProductAvailabilityHandler = jest.fn< () => Promise< boolean > >( impl );
			const { result } = renderHook( () =>
				useProductCheckoutWorkflow( { ...props, siteProductAvailabilityHandler } )
			);

			await act( async () => {
				await result.current.run();
			} );

			expect( result.current.hasCheckoutStarted ).toBe( false );
			expect( result.current.checkoutError ).toBe( 'Lookup failed' );
		}
	);

	it.each( [
		[ 'site', false, SITE_CHECKOUT ],
		[ 'connect-after-checkout', true, CONNECT_AFTER_CHECKOUT ],
	] )(
		'adds the Back URL to the %s checkout only when given one',
		async ( _, connectAfterCheckout, expected ) => {
			isRegistered = true;

			expect( ( await runCheckout( { connectAfterCheckout } ) ).toString() ).toBe( expected );

			const withBack = await runCheckout( { connectAfterCheckout, checkoutBackUrl: BACK_URL } );
			expect( withBack.searchParams.get( 'checkoutBackUrl' ) ).toBe( BACK_URL );
			withBack.searchParams.delete( 'checkoutBackUrl' );
			expect( withBack.toString() ).toBe( expected );
		}
	);

	it( 'keeps the Back URL when run() overrides redirect_to', async () => {
		const landing = 'https://example.org/wp-admin/admin.php?page=jetpack-boost';
		const url = await runCheckout(
			{ connectAfterCheckout: true, checkoutBackUrl: BACK_URL },
			landing
		);

		expect( url.searchParams.get( 'redirect_to' ) ).toBe( landing );
		expect( url.searchParams.get( 'checkoutBackUrl' ) ).toBe( BACK_URL );
	} );
} );
