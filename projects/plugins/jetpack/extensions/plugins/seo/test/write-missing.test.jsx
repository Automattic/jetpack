import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import WriteMissing from '../write-missing';

let mockStatus;
let mockRequireUpgrade;
const mockUpdateSeoData = jest.fn();
const mockButton = jest.fn();

jest.mock( '../use-seo-status', () => () => mockStatus );
jest.mock( '@automattic/jetpack-ai-client', () => ( {
	useAICheckout: () => ( { checkoutUrl: 'https://checkout.example.com' } ),
	useAiFeature: () => ( { requestsCount: 6, requestsLimit: 20, currentTier: { value: 0 } } ),
} ) );
jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	PLAN_TYPE_FREE: 'free',
	usePlanType: tier => ( tier.value === 0 ? 'free' : 'tiered' ),
} ) );
jest.mock( '@wordpress/data', () => ( {
	useSelect: selector =>
		selector( () => ( {
			isTitleBusy: () => false,
			isDescriptionBusy: () => false,
			isAnyImageBusy: () => false,
		} ) ),
} ) );
jest.mock( '../../ai-assistant-plugin/components/seo-enhancer/store', () => ( { store: 'seo' } ) );
jest.mock( '../../ai-assistant-plugin/components/seo-enhancer/use-seo-requests', () => ( {
	useSeoRequests: () => ( {
		updateSeoData: mockUpdateSeoData,
		isBusy: false,
		requireUpgrade: mockRequireUpgrade,
	} ),
} ) );
jest.mock( '../../../shared/ai-agents', () => ( {
	previewRequireUpgrade: requireUpgrade => requireUpgrade,
	AgentSplitButton: props => {
		mockButton( props );
		return (
			<button onClick={ props.onGenerateWithJetpackAi } disabled={ props.disabled }>
				{ props.label }
			</button>
		);
	},
} ) );

const mockUndo = jest.fn();
const NOTHING_WRITTEN = { images: [], track: write => write( mockUndo ) };
const renderBox = ( props = {} ) =>
	render(
		<WriteMissing
			placement="jetpack-sidebar"
			canUseJetpackAi
			written={ NOTHING_WRITTEN }
			{ ...props }
		/>
	);
const lastButtonProps = () => mockButton.mock.calls.at( -1 )[ 0 ];

describe( 'WriteMissing', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockRequireUpgrade = false;
		mockStatus = { hasTitle: false, hasDescription: true, images: [ true, false, false ] };
	} );

	it( 'counts and writes only the empty fields', async () => {
		const user = userEvent.setup();
		renderBox();

		expect( screen.getByText( '2 missing' ) ).toBeInTheDocument();
		expect( lastButtonProps().tasks ).toEqual( [ 'seo-title', 'alt-text' ] );

		await user.click( screen.getByRole( 'button', { name: 'Write what’s missing' } ) );

		expect( mockUpdateSeoData ).toHaveBeenCalledWith( {
			trigger: 'manual',
			features: [ 'seo-title', 'images-alt-text' ],
			onUndo: mockUndo,
		} );
		expect( lastButtonProps().confirmation ).toBeUndefined();
	} );

	it.each( [
		[
			'with alt text when the post has images',
			[ true, true ],
			[ 'images-alt-text' ],
			[ 'replace-alt-text' ],
			/alt text/,
		],
		[ 'without alt text when it has none', [], [], [], /title and SEO description,/ ],
	] )(
		'asks before it replaces filled fields, %s',
		async ( _label, images, extra, extraTasks, text ) => {
			const user = userEvent.setup();
			mockStatus = { hasTitle: true, hasDescription: true, images };
			renderBox();

			expect( lastButtonProps().tasks ).toEqual( [
				'seo-title',
				'seo-description',
				...extraTasks,
			] );
			expect( lastButtonProps().confirmation.getDescription( 'Claude' ) ).toMatch( /^Claude will/ );
			expect( lastButtonProps().confirmation.getDescription( 'Claude' ) ).toMatch( text );
			expect( screen.queryByText( /missing$/, { selector: 'span' } ) ).not.toBeInTheDocument();

			await user.click( screen.getByRole( 'button', { name: 'Rewrite all' } ) );

			expect( mockUpdateSeoData ).toHaveBeenCalledWith( {
				trigger: 'manual',
				features: [ 'seo-title', 'seo-meta-description', ...extra ],
				onUndo: mockUndo,
			} );
		}
	);

	it( 'offers the user’s own AI and an upgrade when the requests run out', () => {
		mockRequireUpgrade = true;
		renderBox();

		expect( screen.getByText( /used all your Jetpack AI requests/ ) ).toBeInTheDocument();
		expect( lastButtonProps().needsJetpackAiUpgrade ).toBe( true );
		expect( screen.getByRole( 'link', { name: /Upgrade Jetpack AI/ } ) ).toHaveAttribute(
			'href',
			'https://checkout.example.com'
		);
	} );

	it( 'counts down the requests left', () => {
		renderBox();

		expect( lastButtonProps().jetpackAiRequestsLeft ).toBe( 14 );
	} );

	it( 'leaves Jetpack AI out where the site cannot use it', () => {
		renderBox( { canUseJetpackAi: false } );

		expect( lastButtonProps().onGenerateWithJetpackAi ).toBeUndefined();
	} );
} );
