import { renderHook } from '@testing-library/react';
import useAttachedMedia from '../../use-attached-media';
import useFeaturedImage from '../../use-featured-image';
import useImageGeneratorConfig from '../../use-image-generator-config';
import { usePostMeta } from '../../use-post-meta';
import useValidatedMediaId from '../index';

jest.mock( '../../use-attached-media', () => jest.fn() );
jest.mock( '../../use-featured-image', () => jest.fn() );
jest.mock( '../../use-image-generator-config', () => jest.fn() );
jest.mock( '../../use-post-meta', () => ( { usePostMeta: jest.fn() } ) );

const FEATURED = 20;

describe( 'useValidatedMediaId', () => {
	test.each( [
		[ 'the attached media', [ { id: 10 } ], undefined, false, 10 ],
		[ 'the featured image without attached media', [], undefined, true, FEATURED ],
		[ 'nothing for an attached generated image', [ { id: 0 } ], undefined, true, undefined ],
		[ 'nothing when the generated image is the source', [], 'sig', true, undefined ],
	] )( 'returns %s', ( _, attachedMedia, mediaSource, sigEnabled, expected ) => {
		jest
			.mocked( useAttachedMedia )
			.mockReturnValue( { attachedMedia } as ReturnType< typeof useAttachedMedia > );
		jest.mocked( useFeaturedImage ).mockReturnValue( FEATURED );
		jest.mocked( useImageGeneratorConfig ).mockReturnValue( {
			isEnabled: sigEnabled,
		} as ReturnType< typeof useImageGeneratorConfig > );
		jest
			.mocked( usePostMeta )
			.mockReturnValue( { mediaSource } as ReturnType< typeof usePostMeta > );

		const { result } = renderHook( () => useValidatedMediaId() );

		expect( result.current ).toBe( expected );
	} );
} );
