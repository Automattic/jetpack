import { act, render, screen } from '@testing-library/react';
import CommandPalette from '../command-palette';

const mockCreateInfoNotice = jest.fn();
const mockInsertBlocks = jest.fn();
const mockSetAccess = jest.fn();
let mockJetpackData = {};
let mockPaidSetUp = false;
let mockLockedPaywall = false;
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

jest.mock( '@wordpress/data', () => {
	const selectors = {
		getBlockCount: () => 2,
		getBlocksByName: () => ( mockLockedPaywall ? [ 'paywall' ] : [] ),
		canInsertBlockType: () => true,
		canRemoveBlock: () => ! mockLockedPaywall,
		getConnectUrl: () => ( mockPaidSetUp ? null : 'https://example.com/connect-stripe' ),
		getNewsletterTierProducts: () => ( mockPaidSetUp ? [ { id: 1 } ] : [] ),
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

jest.mock( '@wordpress/blocks', () => ( {
	...jest.requireActual( '@wordpress/blocks' ),
	createBlock: name => ( { name } ),
} ) );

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
	const notices = () => mockCreateInfoNotice.mock.calls.map( ( [ text ] ) => text );
	const runPaidCommand = async () => {
		render( <CommandPalette /> );
		const paid = mockCommands.find( c => c.name === 'jetpack/subscriptions-access-paid' );
		await act( async () => paid.callback( { close: jest.fn() } ) );
	};

	beforeEach( () => {
		jest.clearAllMocks();
		mockJetpackData = {};
		mockPaidSetUp = false;
		mockLockedPaywall = false;
	} );

	test( 'does not make the post public when the Paywall block is locked', async () => {
		mockLockedPaywall = true;
		render( <CommandPalette /> );
		const everyone = mockCommands.find( c => c.name === 'jetpack/subscriptions-access-everyone' );
		await act( async () => everyone.callback( { close: jest.fn() } ) );

		expect( mockSetAccess ).not.toHaveBeenCalled();
		expect( notices() ).toEqual( [ 'Remove the Paywall block before choosing Everyone.' ] );
	} );

	test( 'limits the post to paid subscribers and adds a paywall once paid subscribers is set up', async () => {
		mockPaidSetUp = true;
		await runPaidCommand();

		expect( mockSetAccess ).toHaveBeenCalledWith( 'paid_subscribers' );
		expect( mockInsertBlocks ).toHaveBeenCalled();
		expect( notices() ).toContain( 'Post limited to paid subscribers only.' );
	} );

	test.each( [
		[ 'sites without the Monetize page', {}, true ],
		[
			'admins',
			{
				has_monetize_page: true,
				monetize_urls: { payments: 'https://example.com/wp-admin/admin.php?page=jetpack-monetize' },
			},
			true,
		],
		[ 'non-admins', { has_monetize_page: true, monetize_urls: { payments: '' } }, false ],
	] )(
		'only explains how to set up paid subscribers, for %s, while it is not set up',
		async ( _, jetpack, showsDialog ) => {
			mockJetpackData = { jetpack };
			await runPaidCommand();

			expect( mockInsertBlocks ).not.toHaveBeenCalled();
			expect( mockSetAccess ).not.toHaveBeenCalled();
			expect( notices() ).not.toContain( 'Post limited to paid subscribers only.' );
			expect( !! screen.queryByText( 'Set up payments' ) ).toBe( showsDialog );
			expect( notices().includes( 'Ask a site administrator to turn on paid subscribers.' ) ).toBe(
				! showsDialog
			);
		}
	);
} );
