import { render, screen } from '@testing-library/react';
import AiFeaturesNote from '../index.jsx';

const mockStore = { isReaderChatAvailable: true, supportsSearch: true };
jest.mock( '@wordpress/data', () => ( {
	useSelect: callback =>
		callback( () => ( {
			isReaderChatAvailable: () => mockStore.isReaderChatAvailable,
			supportsSearch: () => mockStore.supportsSearch,
		} ) ),
} ) );
jest.mock( 'store', () => ( { STORE_ID: 'search' } ) );

describe( 'AiFeaturesNote on AI Answers', () => {
	test.each( [
		[ 'available', true, true, '#/settings', /Both are included in paid Jetpack Search plans\./ ],
		[ 'unavailable', false, true, null, /AI Answers is included in paid Jetpack Search plans/ ],
	] )(
		'matches the copy to Site Chat being %s',
		( _, isReaderChatAvailable, supportsSearch, siteChatHref, planText ) => {
			mockStore.isReaderChatAvailable = isReaderChatAvailable;
			mockStore.supportsSearch = supportsSearch;
			render( <AiFeaturesNote feature="ai-answers" /> );

			expect(
				screen.queryByRole( 'link', { name: 'Site Chat' } )?.getAttribute( 'href' ) ?? null
			).toBe( siteChatHref );
			expect( screen.getByText( planText ) ).toBeInTheDocument();
		}
	);
} );
