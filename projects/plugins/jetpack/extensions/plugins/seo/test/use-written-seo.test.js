import { act, renderHook } from '@testing-library/react';
import useWrittenSeo from '../use-written-seo';

let mockMeta;
let mockBlocks;
const mockEditPost = jest.fn( ( { meta } ) => {
	mockMeta = { ...mockMeta, ...meta };
} );
const mockUpdateBlocks = jest.fn( ( ids, attributes ) => {
	mockBlocks = mockBlocks.map( block =>
		[ ids ].flat().includes( block.clientId )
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
const setup = async write => {
	const { result } = renderHook( () => useWrittenSeo() );
	let undo;
	await act( () =>
		result.current.track( async offered => {
			undo = offered;
			await write();
		} )
	);
	jest.clearAllMocks();
	return { result, undo: () => act( () => undo() ) };
};
const fillEmpty = async () => {
	mockEditPost( { meta: { jetpack_seo_html_title: 'AI title' } } );
	mockUpdateBlocks( [ 'a', 'b' ], { alt: 'AI alt' } );
};
const getAlts = () => mockBlocks.map( block => block.attributes.alt );

describe( 'useWrittenSeo', () => {
	beforeEach( () => {
		mockMeta = { jetpack_seo_html_title: '', advanced_seo_description: 'Mine' };
		mockBlocks = [ image( 'a', '' ), image( 'b', '' ), image( 'c', 'Mine' ) ];
	} );

	it( 'lists the images that got alt text', async () => {
		const { result } = await setup( fillEmpty );

		expect( result.current.images ).toEqual( [ 'a', 'b' ] );
	} );

	it( 'empties only what was added', async () => {
		const { result, undo } = await setup( fillEmpty );
		undo();

		expect( mockEditPost ).toHaveBeenCalledWith( { meta: { jetpack_seo_html_title: '' } } );
		expect( getAlts() ).toEqual( [ '', '', 'Mine' ] );
		expect( result.current.images ).toEqual( [] );
	} );

	it( 'brings back the text it replaced', async () => {
		const { undo } = await setup( async () => {
			mockEditPost( { meta: { advanced_seo_description: 'AI description' } } );
			mockUpdateBlocks( [ 'c' ], { alt: 'AI alt' } );
		} );
		undo();

		expect( mockMeta.advanced_seo_description ).toBe( 'Mine' );
		expect( getAlts() ).toEqual( [ '', '', 'Mine' ] );
	} );

	it( 'keeps text the user changed afterwards', async () => {
		const { undo } = await setup( fillEmpty );
		mockMeta = { ...mockMeta, jetpack_seo_html_title: 'My better title' };
		undo();

		expect( mockEditPost ).not.toHaveBeenCalled();
		expect( mockMeta.jetpack_seo_html_title ).toBe( 'My better title' );
	} );
} );
