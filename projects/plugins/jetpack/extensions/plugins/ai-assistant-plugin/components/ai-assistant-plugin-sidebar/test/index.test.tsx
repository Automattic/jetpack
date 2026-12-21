import { act, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { applyFilters } from '@wordpress/hooks';
import AiAssistantPluginSidebar from '..';
import { getFeatureAvailability } from '../../../../../blocks/ai-assistant/lib/utils/get-feature-availability';

type ActionProps = {
	label: string;
	target?: string;
	onGenerateWithJetpackAi?: () => void;
	isJetpackAiDisabled?: boolean;
};
type TriggerProps = {
	disabled?: boolean;
	renderTrigger: ( start: () => void, isDisabled: boolean ) => React.ReactNode;
};

const mockEditPost = jest.fn();
const mockRecordEvent = jest.fn();
const mockStartTitle = jest.fn();
const mockStartFeedback = jest.fn();
const mockStartExcerpt = jest.fn();
const mockOpenFeaturedImage = jest.fn();
let mockHasAgent = false;
let mockIsBoxVisible = true;
let mockSupports: Record< string, boolean > | undefined;
let mockRequireUpgrade = false;
let mockPlanType = 'free';

jest.mock( '@wordpress/hooks', () => ( { applyFilters: jest.fn() } ) );

jest.mock( '../open-sidebar-from-url', () => ( { useSidebarOpenFromUrl: () => false } ) );

jest.mock( '@wordpress/data', () => ( {
	useSelect: ( selector: ( select: ( store: string ) => unknown ) => unknown ) => {
		const stores: Record< string, unknown > = {
			'core/editor': { getCurrentPostType: () => 'post' },
			core: {
				getPostType: () => ( { viewable: true, supports: mockSupports } ),
			},
		};
		return selector( ( store: string ) => stores[ store ] );
	},
	useDispatch: () => ( { editPost: mockEditPost } ),
} ) );

jest.mock( '@automattic/jetpack-ai-client', () => ( {
	useAICheckout: () => ( { checkoutUrl: 'https://checkout.example.com' } ),
	useAiFeature: () => ( {
		requireUpgrade: mockRequireUpgrade,
		upgradeType: 'default',
		currentTier: { value: 1 },
		isOverLimit: false,
	} ),
	FairUsageNotice: () => null,
	FeaturedImage: ( { disabled, renderTrigger }: TriggerProps ) =>
		renderTrigger( mockOpenFeaturedImage, !! disabled ),
} ) );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: { recordEvent: mockRecordEvent } } ),
	PLAN_TYPE_FREE: 'free',
	PLAN_TYPE_UNLIMITED: 'unlimited',
	usePlanType: () => mockPlanType,
} ) );

jest.mock( '@automattic/jetpack-shared-extension-utils/components', () => ( {
	JetpackEditorPanelLogo: () => null,
} ) );

jest.mock( '@wordpress/editor', () => ( {
	PluginPrePublishPanel: ( { children }: { children: React.ReactNode } ) => (
		<div data-testid="pre-publish-panel">{ children }</div>
	),
	PluginDocumentSettingPanel: ( { children }: { children: React.ReactNode } ) => (
		<div data-testid="document-panel">{ children }</div>
	),
	store: 'core/editor',
} ) );

jest.mock( '@wordpress/components', () => ( {
	PanelBody: ( {
		children,
		onToggle,
	}: {
		children: React.ReactNode;
		onToggle?: ( isOpen: boolean ) => void;
	} ) => (
		<div>
			<button onClick={ () => onToggle?.( true ) }>Open panel</button>
			{ children }
		</div>
	),
} ) );

jest.mock( '@wordpress/ui', () => ( {
	Icon: () => null,
	Text: ( { children }: { children: React.ReactNode } ) => <span>{ children }</span>,
	Link: ( { children, href }: { children: React.ReactNode; href: string } ) => (
		<a href={ href }>{ children }</a>
	),
} ) );

jest.mock( '@wordpress/core-data', () => ( { store: 'core' } ) );

jest.mock( '../../../../../blocks/ai-assistant/hooks/use-ai-product-page', () => () => ( {
	productPageUrl: 'https://product.example.com',
} ) );

jest.mock( '../../../../../blocks/ai-assistant/lib/utils/get-feature-availability', () => ( {
	getFeatureAvailability: jest.fn( () => false ),
} ) );

jest.mock( '../../../../../shared/ai-agents', () => ( {
	PreviewSiteSwitcher: () => null,
	getPreviewJetpackAi: () => null,
	previewRequireUpgrade: ( requireUpgrade: boolean ) => requireUpgrade,
	ConnectAgentBox: ( { variant }: { variant: string } ) => (
		<div data-testid="connect-agent-box" data-variant={ variant } />
	),
	AgentSplitButton: ( { label, onGenerateWithJetpackAi, isJetpackAiDisabled }: ActionProps ) => (
		<button onClick={ onGenerateWithJetpackAi } disabled={ isJetpackAiDisabled }>
			{ label }
		</button>
	),
	AgentActionButton: ( {
		label,
		target,
		onGenerateWithJetpackAi,
		isJetpackAiDisabled,
	}: ActionProps ) => (
		<button onClick={ onGenerateWithJetpackAi } disabled={ isJetpackAiDisabled }>
			{ `${ target }: ${ label }` }
		</button>
	),
	hasWordPressAgent: () => mockHasAgent,
	useIsConnectAgentBoxVisible: () => mockIsBoxVisible,
} ) );

jest.mock( '../../excerpt', () => ( {
	__esModule: true,
	default: ( { disabled, renderTrigger }: TriggerProps ) =>
		renderTrigger( mockStartExcerpt, !! disabled ),
} ) );

jest.mock( '../../../../../shared/jetpack-plugin-sidebar', () => ( {
	__esModule: true,
	default: ( { children }: { children: React.ReactNode } ) => (
		<div data-testid="jetpack-sidebar">{ children }</div>
	),
} ) );

jest.mock( '../../breve', () => ( {
	Breve: () => null,
	registerBreveHighlights: jest.fn(),
	Highlight: () => null,
} ) );

jest.mock( '../../breve/utils/get-availability', () => ( {
	getBreveAvailability: () => false,
	canWriteBriefBeEnabled: () => false,
} ) );

jest.mock( '../../feedback', () => ( {
	__esModule: true,
	default: ( { disabled, renderTrigger }: TriggerProps ) =>
		renderTrigger( mockStartFeedback, !! disabled ),
} ) );
jest.mock( '../../title-optimization', () => ( {
	__esModule: true,
	default: ( { disabled, renderTrigger }: TriggerProps ) =>
		renderTrigger( mockStartTitle, !! disabled ),
} ) );
jest.mock( '../../usage-panel', () => ( {
	__esModule: true,
	default: () => <div data-testid="usage-panel" />,
} ) );
jest.mock( '../upgrade', () => ( {
	__esModule: true,
	default: () => <div data-testid="upgrade-row" />,
} ) );

const ALL_FEATURES = [
	'ai-assistant-usage-panel',
	'ai-featured-image-generator',
	'ai-title-optimization',
	'ai-content-lens',
	'ai-assistant-support',
];
const withFeatures = ( features: string[] ) =>
	jest.mocked( getFeatureAvailability ).mockImplementation( f => features.includes( f ) );
const ROWS = [ 'Title: Improve', 'Featured image: Create', 'Excerpt: Write' ];
const REVIEW = 'Review this post';
const rowNames = ( panel: string ) =>
	within( screen.getByTestId( panel ) )
		.getAllByRole( 'button', { name: /: / } )
		.map( button => button.textContent );

describe( 'AiAssistantPluginSidebar', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		jest.mocked( applyFilters ).mockReturnValue( null );
		withFeatures( ALL_FEATURES );
		mockHasAgent = false;
		mockIsBoxVisible = true;
		mockSupports = { title: true, thumbnail: true, excerpt: true };
		mockRequireUpgrade = false;
		mockPlanType = 'free';
	} );

	describe( 'main sidebar', () => {
		it.each( [
			[ 'the connect box', false, 'external' ],
			[ 'the WordPress Agent box', true, 'agent' ],
		] )( 'holds only %s, with none of the AI tools', async ( _name, hasAgent, variant ) => {
			mockHasAgent = hasAgent;
			render( <AiAssistantPluginSidebar /> );

			const panel = within( await screen.findByTestId( 'document-panel' ) );
			expect( panel.getByTestId( 'connect-agent-box' ) ).toHaveAttribute( 'data-variant', variant );
			expect( panel.queryByRole( 'button' ) ).not.toBeInTheDocument();
			expect( panel.queryByTestId( 'usage-panel' ) ).not.toBeInTheDocument();
		} );

		it( 'mounts after the first paint, so it lands below the panels other plugins add', async () => {
			render( <AiAssistantPluginSidebar /> );

			expect( screen.queryByTestId( 'document-panel' ) ).not.toBeInTheDocument();
			await expect( screen.findByTestId( 'document-panel' ) ).resolves.toBeInTheDocument();
		} );

		it( 'goes away with its box, and leaves the other panels in place', async () => {
			mockIsBoxVisible = false;
			render( <AiAssistantPluginSidebar /> );

			// Long enough for the late mount to have happened if it were going to.
			await act( () => new Promise( resolve => setTimeout( resolve, 20 ) ) );
			expect( screen.queryByTestId( 'document-panel' ) ).not.toBeInTheDocument();
			expect( rowNames( 'jetpack-sidebar' ) ).toEqual( ROWS );
		} );
	} );

	describe( 'Jetpack sidebar and pre-publish panel', () => {
		it.each( [ 'jetpack-sidebar', 'pre-publish-panel' ] )(
			'%s puts the review button above a row per task',
			panel => {
				render( <AiAssistantPluginSidebar /> );

				expect( rowNames( panel ) ).toEqual( ROWS );
				expect(
					within( screen.getByTestId( panel ) ).getByRole( 'button', { name: REVIEW } )
				).toBeInTheDocument();
			}
		);

		it( 'keeps only the image row when the writing assistant is off', () => {
			withFeatures( [ 'ai-assistant-usage-panel', 'ai-featured-image-generator' ] );
			render( <AiAssistantPluginSidebar /> );

			expect( rowNames( 'jetpack-sidebar' ) ).toEqual( [ 'Featured image: Create' ] );
		} );

		it.each( [
			[ 'title', 'Title: Improve' ],
			[ 'thumbnail', 'Featured image: Create' ],
			[ 'excerpt', 'Excerpt: Write' ],
		] )( 'leaves a row out for a post type without %s support', ( support, row ) => {
			mockSupports = { title: true, thumbnail: true, excerpt: true, [ support ]: false };
			render( <AiAssistantPluginSidebar /> );

			expect( rowNames( 'jetpack-sidebar' ) ).toEqual( ROWS.filter( name => name !== row ) );
		} );

		it( 'shows every row while the post type has not loaded its supports', () => {
			mockSupports = undefined;
			render( <AiAssistantPluginSidebar /> );

			expect( rowNames( 'jetpack-sidebar' ) ).toEqual( ROWS );
		} );

		it( 'starts each Jetpack AI tool from its own row', async () => {
			const user = userEvent.setup();
			render( <AiAssistantPluginSidebar /> );
			const sidebar = within( screen.getByTestId( 'jetpack-sidebar' ) );

			await user.click( sidebar.getByRole( 'button', { name: 'Title: Improve' } ) );
			await user.click( sidebar.getByRole( 'button', { name: 'Featured image: Create' } ) );
			await user.click( sidebar.getByRole( 'button', { name: 'Excerpt: Write' } ) );
			await user.click( sidebar.getByRole( 'button', { name: REVIEW } ) );

			expect( mockStartTitle ).toHaveBeenCalledTimes( 1 );
			expect( mockOpenFeaturedImage ).toHaveBeenCalledTimes( 1 );
			expect( mockStartExcerpt ).toHaveBeenCalledTimes( 1 );
			expect( mockStartFeedback ).toHaveBeenCalledTimes( 1 );
		} );

		it( 'holds back the Jetpack AI route when an upgrade is required', () => {
			mockRequireUpgrade = true;
			render( <AiAssistantPluginSidebar /> );

			for ( const button of within( screen.getByTestId( 'jetpack-sidebar' ) ).getAllByRole(
				'button',
				{ name: /: / }
			) ) {
				expect( button ).toBeDisabled();
			}
		} );

		it( 'records the Jetpack sidebar panel being opened', async () => {
			const user = userEvent.setup();
			render( <AiAssistantPluginSidebar /> );

			await user.click( screen.getByRole( 'button', { name: 'Open panel' } ) );

			expect( mockRecordEvent ).toHaveBeenCalledWith( 'jetpack_ai_panel_open', {
				placement: 'jetpack-sidebar',
			} );
		} );
	} );

	describe( 'requests meter and upgrade', () => {
		it( 'shows the meter and the Jetpack AI link on a free site without the Agent', () => {
			render( <AiAssistantPluginSidebar /> );
			const sidebar = within( screen.getByTestId( 'jetpack-sidebar' ) );

			expect( sidebar.getByTestId( 'usage-panel' ) ).toBeInTheDocument();
			expect( sidebar.queryByTestId( 'upgrade-row' ) ).not.toBeInTheDocument();
			expect( sidebar.getByRole( 'link', { name: 'Learn more about Jetpack AI' } ) ).toBeVisible();
		} );

		it( 'shows the upgrade row, not the meter, on a paid plan over its limit', () => {
			mockPlanType = 'tiered';
			mockRequireUpgrade = true;
			render( <AiAssistantPluginSidebar /> );
			const sidebar = within( screen.getByTestId( 'jetpack-sidebar' ) );

			expect( sidebar.getByTestId( 'upgrade-row' ) ).toBeInTheDocument();
			expect( sidebar.queryByTestId( 'usage-panel' ) ).not.toBeInTheDocument();
		} );

		it( 'shows no Jetpack AI meter, upgrade or link on a site with the WordPress Agent', () => {
			mockHasAgent = true;
			mockRequireUpgrade = true;
			render( <AiAssistantPluginSidebar /> );

			expect( screen.queryByTestId( 'usage-panel' ) ).not.toBeInTheDocument();
			expect( screen.queryByTestId( 'upgrade-row' ) ).not.toBeInTheDocument();
			expect( screen.queryByRole( 'link', { name: /Jetpack AI/ } ) ).not.toBeInTheDocument();
			expect( screen.getAllByRole( 'link', { name: 'AI guidelines' } ) ).toHaveLength( 2 );
		} );
	} );

	describe( 'imageGenerationHandler filter', () => {
		it( 'passes the featured-image entry point and the placement to the filter', () => {
			render( <AiAssistantPluginSidebar /> );

			expect( applyFilters ).toHaveBeenCalledWith(
				'jetpack.ai.imageGenerationHandler',
				null,
				expect.objectContaining( {
					entryPoint: 'featured-image',
					onImageSelect: expect.any( Function ),
					extra: { placement: 'jetpack-sidebar', disabled: false },
				} )
			);
		} );

		it( 'uses a handler from the filter in place of the built-in image generator', async () => {
			const user = userEvent.setup();
			const handler = jest.fn();
			jest.mocked( applyFilters ).mockReturnValue( handler );
			withFeatures( [] );
			render( <AiAssistantPluginSidebar /> );

			await user.click(
				within( screen.getByTestId( 'jetpack-sidebar' ) ).getByRole( 'button', {
					name: 'Featured image: Create',
				} )
			);

			expect( handler ).toHaveBeenCalledTimes( 1 );
			expect( mockOpenFeaturedImage ).not.toHaveBeenCalled();
		} );

		it( 'sets the image the handler returns as the featured image', () => {
			render( <AiAssistantPluginSidebar /> );
			const { onImageSelect } = jest.mocked( applyFilters ).mock.calls[ 0 ][ 2 ] as {
				onImageSelect: ( image: { id: number; url: string } ) => void;
			};

			onImageSelect( { id: 123, url: 'https://example.com/image.jpg' } );

			expect( mockEditPost ).toHaveBeenCalledWith( { featured_media: 123 } );
		} );
	} );
} );
