import { act, renderHook } from '@testing-library/react';
import useWrittenSeo from '../use-written-seo';

let mockMeta;
let mockBlocks;
const mockEditPost = jest.fn( ( { meta } ) => {
	mockMeta = { ...mockMeta, ...meta };
} );
const mockUpdateBlocks = jest.fn( ( ids, attributes ) => {
	mockBlocks = mockBlocks.map( block =>
		ids.includes( block.clientId )
			? { ...block, attributes: { ...block.attributes, ...attributes } }
			: block
	);
} );

jest.mock( '@automattic/jetpack-ai-client', () => ( { getAllBlocks: () => mockBlocks } ) );
jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/data', () => ( {
	select: () => ( { getEditedPostAttribute: () => mockMeta } ),
	useDispatch: () => ( { editPost: mockEditPost, updateBlockAttributes: mockUpdateBlocks } ),
} ) );

const image = ( clientId, alt ) => ( { clientId, name: 'core/image', attributes: { alt } } );
const write = async () => {
	mockEditPost( { meta: { jetpack_seo_html_title: 'AI title' } } );
	mockUpdateBlocks( [ 'a', 'b' ], { alt: 'AI alt' } );
};
const setup = async () => {
	const { result } = renderHook( () => useWrittenSeo() );
	await act( () => result.current.track( write ) );
	jest.clearAllMocks();
	return result;
};

describe( 'useWrittenSeo', () => {
	beforeEach( () => {
		mockMeta = { jetpack_seo_html_title: '', advanced_seo_description: 'Mine' };
		mockBlocks = [ image( 'a', '' ), image( 'b', '' ), image( 'c', 'Mine' ) ];
	} );

	it( 'counts the fields that were empty, with all alt text as one', async () => {
		const result = await setup();

		expect( result.current.count ).toBe( 2 );
		expect( result.current.images ).toEqual( [ 'a', 'b' ] );
	} );

	it( 'empties only what was added', async () => {
		const result = await setup();
		act( () => result.current.undo() );

		expect( mockEditPost ).toHaveBeenCalledWith( { meta: { jetpack_seo_html_title: '' } } );
		expect( mockUpdateBlocks ).toHaveBeenCalledWith( [ 'a', 'b' ], { alt: '' } );
		expect( mockMeta.advanced_seo_description ).toBe( 'Mine' );
		expect( result.current.count ).toBe( 0 );
	} );

	it( 'keeps text the user changed afterwards', async () => {
		const result = await setup();
		mockMeta = { ...mockMeta, jetpack_seo_html_title: 'My better title' };
		act( () => result.current.undo() );

		expect( mockEditPost ).not.toHaveBeenCalled();
		expect( mockMeta.jetpack_seo_html_title ).toBe( 'My better title' );
	} );
} );
