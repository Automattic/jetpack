import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import GenerateMenu from '../generate-menu';

const mockRecordEvent = jest.fn();
const mockCreateSuccessNotice = jest.fn();
const mockCreateErrorNotice = jest.fn();
let mockHasAgent = false;
let mockIsAgentReady = true;
let mockNeedsAgentSetup = false;
let mockCanConnect = true;
let mockAskAgent = jest.fn( ( prompt: string ) => !! prompt );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: mockRecordEvent } } ),
} ) );

jest.mock( '@wordpress/data', () => ( {
	useSelect: () => ( { siteName: 'example.com', postId: 42, postTitle: 'A slow weekend' } ),
	useDispatch: () => ( {
		createSuccessNotice: mockCreateSuccessNotice,
		createErrorNotice: mockCreateErrorNotice,
	} ),
} ) );
jest.mock( '@wordpress/core-data', () => ( { store: 'core' } ) );
jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );

jest.mock( '../wordpress-agent', () => ( {
	hasWordPressAgent: () => mockHasAgent,
	askWordPressAgent: ( prompt: string ) => mockAskAgent( prompt ),
	useIsAgentReady: () => mockIsAgentReady,
	needsWordPressAgentSetup: () => mockNeedsAgentSetup,
	getWordPressAgentSettingsUrl: () => 'https://wordpress.com/sites/example.com/settings/ai-tools',
} ) );

jest.mock( '../connect-agents', () => ( {
	canConnectAgent: () => mockCanConnect,
	getAgentLogoUrl: ( file: string ) => `/images/${ file }`,
} ) );

const onGenerateWithJetpackAi = jest.fn();

async function openMenu( props = {} ) {
	const user = userEvent.setup();
	render(
		<GenerateMenu
			tasks={ [ 'excerpt' ] }
			placement="jetpack-sidebar"
			onGenerateWithJetpackAi={ onGenerateWithJetpackAi }
			{ ...props }
		/>
	);
	await user.click( screen.getByRole( 'button', { name: /Generate/ } ) );
	await expect( screen.findByRole( 'menu' ) ).resolves.toBeInTheDocument();
	return user;
}

describe( 'GenerateMenu', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockHasAgent = false;
		mockIsAgentReady = true;
		mockNeedsAgentSetup = false;
		mockCanConnect = true;
		mockAskAgent = jest.fn( ( prompt: string ) => !! prompt );
		jest.spyOn( window, 'open' ).mockImplementation( () => null );
		Object.defineProperty( window.navigator, 'clipboard', {
			configurable: true,
			value: { writeText: jest.fn( () => Promise.resolve() ) },
		} );
	} );

	it( 'offers Jetpack AI first on a site without the WordPress Agent', async () => {
		const user = await openMenu();

		expect( screen.queryByRole( 'menuitem', { name: /WordPress Agent/ } ) ).not.toBeInTheDocument();
		await user.click( screen.getByRole( 'menuitem', { name: 'Generate with Jetpack AI' } ) );

		expect( onGenerateWithJetpackAi ).toHaveBeenCalledTimes( 1 );
		expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_ai_generate_menu_select', {
			task: 'excerpt',
			route: 'jetpack-ai',
			placement: 'jetpack-sidebar',
			outcome: 'sent',
		} );
	} );

	it( 'offers the WordPress Agent and never Jetpack AI on a site with the Agent', async () => {
		mockHasAgent = true;
		const user = await openMenu();

		expect( screen.queryByRole( 'menuitem', { name: /Jetpack AI/ } ) ).not.toBeInTheDocument();
		await user.click( screen.getByRole( 'menuitem', { name: 'Open in WordPress Agent' } ) );

		expect( mockAskAgent ).toHaveBeenCalledWith( expect.stringContaining( 'ID 42' ) );
		expect( mockAskAgent ).toHaveBeenCalledWith( expect.not.stringContaining( 'connector' ) );
	} );

	it.each( [
		[ 'points an admin to the settings page', true, 1 ],
		[ 'offers nobody else a WordPress Agent item', false, 0 ],
	] )( '%s while the Agent is not turned on', async ( _label, canConnect, links ) => {
		mockHasAgent = true;
		mockNeedsAgentSetup = true;
		mockCanConnect = canConnect;
		await openMenu();

		expect(
			screen.queryByRole( 'menuitem', { name: 'Open in WordPress Agent' } )
		).not.toBeInTheDocument();
		expect( screen.queryAllByRole( 'menuitem', { name: /Turn on WordPress Agent/ } ) ).toHaveLength(
			links
		);
	} );

	it( 'offers an upgrade in place of a Jetpack AI item that cannot run', async () => {
		const user = await openMenu( {
			onGenerateWithJetpackAi: jest.fn(),
			jetpackAiUpgradeUrl: 'https://checkout.example.com',
		} );

		expect( screen.queryByRole( 'menuitem', { name: /with Jetpack AI/ } ) ).not.toBeInTheDocument();
		await user.click( screen.getByRole( 'menuitem', { name: /Upgrade Jetpack AI/ } ) );

		expect( window.open ).toHaveBeenCalledWith(
			'https://checkout.example.com',
			'_blank',
			'noopener,noreferrer'
		);
	} );

	it( 'says so when the WordPress Agent could not be opened', async () => {
		mockHasAgent = true;
		mockAskAgent = jest.fn( ( prompt: string ) => ! prompt );
		const user = await openMenu();

		await user.click( screen.getByRole( 'menuitem', { name: 'Open in WordPress Agent' } ) );

		expect( mockCreateErrorNotice ).toHaveBeenCalledWith(
			'Couldn’t open the WordPress Agent.',
			expect.objectContaining( { type: 'snackbar' } )
		);
	} );

	it.each( [
		[ 'Open in ChatGPT', 'https://chatgpt.com/?q=' ],
		[ 'Open in Claude', 'https://claude.ai/new?q=' ],
	] )( '%s opens a new tab with the encoded prompt', async ( name, urlStart ) => {
		const user = await openMenu();

		await user.click( screen.getByRole( 'menuitem', { name: new RegExp( name ) } ) );

		const [ url, target ] = ( window.open as jest.Mock ).mock.calls[ 0 ];
		expect( url.startsWith( urlStart ) ).toBe( true );
		expect( decodeURIComponent( url.slice( urlStart.length ) ) ).toContain( 'example.com' );
		expect( url ).not.toContain( ' ' );
		expect( target ).toBe( '_blank' );
	} );

	it( 'copies the prompt and confirms it', async () => {
		const user = await openMenu();
		// userEvent.setup() installs its own clipboard, so read back from that one.
		const writeText = jest.spyOn( window.navigator.clipboard, 'writeText' );

		await user.click( screen.getByRole( 'menuitem', { name: 'Copy for another agent' } ) );

		expect( writeText ).toHaveBeenCalledWith( expect.stringContaining( 'post excerpt' ) );
		expect( mockCreateSuccessNotice ).toHaveBeenCalledWith(
			'Prompt copied. Paste it into your agent.',
			expect.objectContaining( { type: 'snackbar' } )
		);
	} );

	it( 'disables every generate route when there is nothing to generate', async () => {
		await openMenu( { disabled: true } );

		for ( const name of [ /Jetpack AI/, /ChatGPT/, /Claude/, /Copy/ ] ) {
			expect( screen.getByRole( 'menuitem', { name } ) ).toHaveAttribute( 'aria-disabled', 'true' );
		}
	} );
} );
