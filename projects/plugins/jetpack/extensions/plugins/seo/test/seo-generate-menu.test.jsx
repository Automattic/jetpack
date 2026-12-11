import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import SeoGenerateMenu from '../seo-generate-menu';

let mockImages;
const mockUpdateSeoData = jest.fn();

jest.mock( '../use-seo-status', () => () => ( { images: mockImages } ) );
jest.mock( '../../ai-assistant-plugin/components/seo-enhancer/store', () => ( { store: {} } ) );
jest.mock( '../../ai-assistant-plugin/components/seo-enhancer/use-seo-requests', () => ( {
	useSeoRequests: () => ( { updateSeoData: mockUpdateSeoData, isBusy: false } ),
} ) );
jest.mock( '@wordpress/data', () => ( { useSelect: () => false } ) );
jest.mock( '@automattic/jetpack-ai-client', () => ( {
	useAICheckout: () => ( { checkoutUrl: 'https://checkout.example.com' } ),
} ) );
jest.mock( '../../../shared/ai-agents', () => ( {
	previewRequireUpgrade: requireUpgrade => !! requireUpgrade,
	GenerateMenu: ( { onGenerateWithJetpackAi } ) => (
		<button onClick={ onGenerateWithJetpackAi }>Write with Jetpack AI</button>
	),
} ) );

const renderMenu = features =>
	render( <SeoGenerateMenu features={ features } canUseJetpackAi placement="jetpack-sidebar" /> );

describe( 'SeoGenerateMenu', () => {
	beforeEach( () => {
		mockUpdateSeoData.mockClear();
	} );

	it.each( [
		[ 'an image is still missing alt text', [ true, false ], [ 'images-alt-text' ] ],
		[ 'alt text was not asked for', [ true, true ], [ 'seo-title' ] ],
	] )( 'writes without asking when %s', async ( _label, images, features ) => {
		mockImages = images;
		const user = userEvent.setup();
		renderMenu( features );

		await user.click( screen.getByRole( 'button', { name: 'Write with Jetpack AI' } ) );

		expect( mockUpdateSeoData ).toHaveBeenCalledWith( { trigger: 'manual', features } );
		expect( screen.queryByRole( 'alertdialog' ) ).not.toBeInTheDocument();
	} );

	it( 'asks before replacing alt text that every image already has', async () => {
		mockImages = [ true, true ];
		const user = userEvent.setup();
		renderMenu( [ 'images-alt-text' ] );

		await user.click( screen.getByRole( 'button', { name: 'Write with Jetpack AI' } ) );

		await expect( screen.findByRole( 'alertdialog' ) ).resolves.toBeInTheDocument();
		expect( mockUpdateSeoData ).not.toHaveBeenCalled();

		await user.click( screen.getByRole( 'button', { name: 'Rewrite alt text' } ) );

		expect( mockUpdateSeoData ).toHaveBeenCalledTimes( 1 );
	} );
} );
