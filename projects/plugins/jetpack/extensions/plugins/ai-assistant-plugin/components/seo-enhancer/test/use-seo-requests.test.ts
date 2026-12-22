import { askQuestionSync, getAllBlocks } from '@automattic/jetpack-ai-client';
import { act, renderHook } from '@testing-library/react';
import { useSeoRequests } from '../use-seo-requests';

const mockEditPost = jest.fn();
const mockUpdateBlockAttributes = jest.fn();
let mockMeta: Record< string, string > = {};
let mockFailedImages: string[] = [];
const mockSetImageFailed = jest.fn();
const mockCreateErrorNotice = jest.fn();
const mockCreateInfoNotice = jest.fn();

jest.mock( '@automattic/jetpack-ai-client', () => ( {
	askQuestionSync: jest.fn(),
	getAllBlocks: jest.fn( () => [] ),
	getBase64Image: jest.fn(),
	useAiFeature: () => ( {
		increaseRequestsCount: jest.fn(),
		dequeueAsyncRequest: jest.fn(),
		requireUpgrade: false,
	} ),
	usePostContent: () => ( { getPostContent: () => 'Post content' } ),
} ) );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => {
	const analytics = { tracks: { recordEvent: jest.fn() } };
	return { useAnalytics: () => analytics };
} );

jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '../store', () => ( { store: 'jetpack/seo-enhancer' } ) );
jest.mock( '../../../../../blocks/ai-assistant/extensions/lib/preprocess-image-content', () => ( {
	preprocessImageContent: jest.fn(),
} ) );

jest.mock( '@wordpress/data', () => {
	const stores = {
		'core/editor': {
			getCurrentPostId: () => 1,
			getEditedPostAttribute: () => mockMeta,
			isCurrentPostPublished: () => false,
		},
		'jetpack/seo-enhancer': {
			isBusy: () => false,
			isImageBusy: () => false,
			hasImageFailed: ( clientId: string ) => mockFailedImages.includes( clientId ),
		},
	};
	const actions = {
		editPost: ( ...args: unknown[] ) => mockEditPost( ...args ),
		updateBlockAttributes: ( ...args: unknown[] ) => mockUpdateBlockAttributes( ...args ),
		setBusy: jest.fn(),
		setTitleBusy: jest.fn(),
		setDescriptionBusy: jest.fn(),
		setImageBusy: jest.fn(),
		setImageFailed: ( ...args: unknown[] ) => mockSetImageFailed( ...args ),
		createInfoNotice: ( ...args: unknown[] ) => mockCreateInfoNotice( ...args ),
		createErrorNotice: ( ...args: unknown[] ) => mockCreateErrorNotice( ...args ),
	};
	return {
		select: ( store: string ) => stores[ store ],
		useSelect: ( selector: ( select: ( store: string ) => unknown ) => unknown ) =>
			selector( ( store: string ) => stores[ store ] ),
		useDispatch: () => actions,
	};
} );

const requestedTypes = () =>
	jest
		.mocked( askQuestionSync )
		.mock.calls.map(
			( [ messages ] ) => ( messages[ 0 ] as { context: { type: string } } ).context.type
		);
const image = ( clientId: string, alt: string ) => ( {
	clientId,
	name: 'core/image',
	attributes: { url: `https://example.com/${ clientId }.jpg`, alt },
} );

describe( 'useSeoRequests', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockFailedImages = [];
		mockMeta = { jetpack_seo_html_title: 'Existing title', advanced_seo_description: '' };
		jest
			.mocked( askQuestionSync )
			.mockResolvedValue(
				'{"titles":["New title"],"descriptions":["New description"],"texts":["New alt"]}'
			);
		jest.mocked( getAllBlocks ).mockReturnValue( [] );
	} );

	it( 'fills only the empty fields when publishing triggers it', async () => {
		const { result } = renderHook( () => useSeoRequests() );

		await act( () => result.current.updateSeoData( { trigger: 'auto' } ) );

		expect( requestedTypes() ).toEqual( [ 'seo-meta-description' ] );
		expect( mockEditPost ).toHaveBeenCalledWith( {
			meta: { advanced_seo_description: 'New description' },
		} );
	} );

	it( 'redoes a filled field that was chosen, and leaves the others alone', async () => {
		const { result } = renderHook( () => useSeoRequests() );

		await act( () =>
			result.current.updateSeoData( { trigger: 'manual', features: [ 'seo-title' ] } )
		);

		expect( requestedTypes() ).toEqual( [ 'seo-title' ] );
		expect( mockEditPost ).toHaveBeenCalledWith( {
			meta: { jetpack_seo_html_title: 'New title' },
		} );
	} );

	it.each( [
		[ 'only the images missing alt text while some are missing', [ 'a', '' ], [ 'two' ] ],
		[ 'every image once none are missing', [ 'a', 'b' ], [ 'one', 'two' ] ],
	] )( 'writes alt text for %s', async ( _label, alts, updated ) => {
		jest
			.mocked( getAllBlocks )
			.mockReturnValue( [ image( 'one', alts[ 0 ] ), image( 'two', alts[ 1 ] ) ] as never );
		const { result } = renderHook( () => useSeoRequests() );

		await act( () =>
			result.current.updateSeoData( { trigger: 'manual', features: [ 'images-alt-text' ] } )
		);

		expect( mockUpdateBlockAttributes.mock.calls.map( ( [ clientId ] ) => clientId ) ).toEqual(
			updated
		);
	} );

	it.each( [
		[ 'tries a failed image again when asked by hand', 'manual', [ 'two' ] ],
		[ 'leaves a failed image alone when publishing triggers it', 'auto', [] ],
	] as const )( '%s', async ( _label, trigger, updated ) => {
		mockFailedImages = [ 'two' ];
		jest.mocked( getAllBlocks ).mockReturnValue( [ image( 'two', '' ) ] as never );
		const { result } = renderHook( () => useSeoRequests() );

		await act( () => result.current.updateSeoData( { trigger, features: [ 'images-alt-text' ] } ) );

		expect( mockUpdateBlockAttributes.mock.calls.map( ( [ clientId ] ) => clientId ) ).toEqual(
			updated
		);
	} );

	it( 'offers Undo in the notice when the caller can undo', async () => {
		const { result } = renderHook( () => useSeoRequests() );
		const onUndo = jest.fn();

		await act( () =>
			result.current.updateSeoData( { trigger: 'manual', features: [ 'seo-title' ], onUndo } )
		);

		expect( mockCreateInfoNotice ).toHaveBeenCalledWith( 'SEO metadata updated', {
			type: 'snackbar',
			actions: [ { label: 'Undo', onClick: onUndo } ],
		} );
	} );

	it( 'gives the reason when a manual request could not be written', async () => {
		jest.mocked( askQuestionSync ).mockRejectedValue( new Error( 'The image format is invalid.' ) );
		jest.mocked( getAllBlocks ).mockReturnValue( [ image( 'two', '' ) ] as never );
		const { result } = renderHook( () => useSeoRequests() );

		await act( () =>
			result.current.updateSeoData( { trigger: 'manual', features: [ 'images-alt-text' ] } )
		);

		expect( mockCreateErrorNotice ).toHaveBeenCalledWith( 'The image format is invalid.', {
			type: 'snackbar',
		} );
	} );
} );
