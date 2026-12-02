import { act, render, screen } from '@testing-library/react';
import CommandPalette from '../command-palette';

const mockCreateInfoNotice = jest.fn();
const mockInsertBlocks = jest.fn();
const mockSetAccess = jest.fn();
let mockJetpackData = {};
let mockCommands = [];

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	getJetpackData: () => mockJetpackData,
	useAnalytics: () => ( { tracks: { recordEvent: jest.fn() } } ),
	useModuleStatus: () => ( { isLoadingModules: false, isModuleActive: true } ),
} ) );

jest.mock( '@wordpress/commands', () => ( {
	useCommandLoader: ( { hook } ) => {
		mockCommands = hook().commands;
	},
} ) );

// Paid subscribers isn't set up: Stripe isn't connected and there are no tiers.
jest.mock( '@wordpress/data', () => {
	const selectors = {
		getBlockCount: () => 2,
		getBlocksByName: () => [],
		canInsertBlockType: () => true,
		canRemoveBlock: () => true,
		getConnectUrl: () => 'https://example.com/connect-stripe',
		getNewsletterTierProducts: () => [],
		getCurrentPostType: () => 'post',
		hasFinishedResolution: () => true,
	};
	const mocks = {
		useSelect: mapSelect =>
			typeof mapSelect === 'function' ? mapSelect( () => selectors ) : selectors,
		useDispatch: () => ( {
			createInfoNotice: mockCreateInfoNotice,
			insertBlocks: mockInsertBlocks,
			removeBlock: jest.fn(),
		} ),
	};
	return new Proxy( jest.requireActual( '@wordpress/data' ), {
		get: ( target, property ) => mocks[ property ] ?? target[ property ],
	} );
} );

jest.mock( '../../../shared/memberships/settings', () => ( {
	useSetAccess: () => mockSetAccess,
} ) );

jest.mock(
	'../../../shared/components/plans-setup-dialog',
	() =>
		( { showDialog } ) =>
			showDialog ? <div>Set up payments</div> : null
);

describe( 'CommandPalette', () => {
	beforeEach( () => jest.clearAllMocks() );

	const notices = () => mockCreateInfoNotice.mock.calls.map( ( [ text ] ) => text );

	test.each( [
		[
			'admins to the setup dialog',
			'https://example.com/wp-admin/admin.php?page=jetpack-monetize',
			true,
		],
		[ 'everyone else to an administrator', '', false ],
	] )(
		'sends %s, without a paywall, when paid subscribers is not set up',
		async ( _, payments, isAdmin ) => {
			mockJetpackData = { jetpack: { has_monetize_page: true, monetize_urls: { payments } } };
			render( <CommandPalette /> );

			const paid = mockCommands.find( c => c.name === 'jetpack/subscriptions-access-paid' );
			await act( async () => paid.callback( { close: jest.fn() } ) );

			expect( mockInsertBlocks ).not.toHaveBeenCalled();
			expect( mockSetAccess ).not.toHaveBeenCalled();
			expect( notices() ).not.toContain( 'Post limited to paid subscribers only.' );
			expect( !! screen.queryByText( 'Set up payments' ) ).toBe( isAdmin );
			expect( notices().includes( 'Ask a site administrator to turn on paid subscribers.' ) ).toBe(
				! isAdmin
			);
		}
	);
} );
