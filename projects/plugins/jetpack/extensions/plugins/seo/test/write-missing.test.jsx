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

const NOTHING_WRITTEN = { count: 0, images: [], track: write => write(), undo: jest.fn() };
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
		} );
	} );

	it.each( [
		[ 'every image has alt text', [ true, true ] ],
		[ 'the post has no images', [] ],
	] )( 'has nothing to write once the fields are filled and %s', ( _label, images ) => {
		mockStatus = { hasTitle: true, hasDescription: true, images };
		renderBox();

		expect( screen.getByRole( 'button', { name: 'Write what’s missing' } ) ).toBeDisabled();
		expect( screen.queryByText( /missing$/, { selector: 'span' } ) ).not.toBeInTheDocument();
	} );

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

	it( 'says what was added, and undoes it', async () => {
		const user = userEvent.setup();
		const undo = jest.fn();
		mockStatus = { hasTitle: true, hasDescription: true, images: [ true ] };
		renderBox( { written: { ...NOTHING_WRITTEN, count: 3, undo } } );

		expect( screen.getByRole( 'status' ) ).toHaveTextContent( '3 added' );
		await user.click( screen.getByRole( 'button', { name: 'Undo' } ) );

		expect( undo ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'leaves Jetpack AI out where the site cannot use it', () => {
		renderBox( { canUseJetpackAi: false } );

		expect( lastButtonProps().onGenerateWithJetpackAi ).toBeUndefined();
	} );
} );
