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

const useProductCheckoutWorkflow = ( await import( '../index' ) ).default;

const props = {
	productSlug: 'jetpack_backup_t1_yearly',
	redirectUrl: 'https://example.org/wp-admin/',
	siteSuffix: 'example.org',
	adminUrl: 'https://example.org/wp-admin/',
	from: 'my-jetpack',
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
} );
