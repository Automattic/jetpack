import useAttachedMedia from '../use-attached-media';
import useFeaturedImage from '../use-featured-image';
import useImageGeneratorConfig from '../use-image-generator-config';
import { usePostMeta } from '../use-post-meta';

/**
 * Returns the ID of the media the post's shares will carry, so it can be validated.
 *
 * @return {number | undefined} The attachment ID, or undefined when there is none to validate.
 */
export default function useValidatedMediaId(): number | undefined {
	const { attachedMedia } = useAttachedMedia();
	const featuredImageId = useFeaturedImage();
	const { isEnabled: sigEnabled } = useImageGeneratorConfig();
	const { mediaSource } = usePostMeta();

	// A generated image is attached as ID 0 and is always valid; don't validate the featured image in its place.
	if ( mediaSource === 'sig' || ( sigEnabled && attachedMedia[ 0 ]?.id === 0 ) ) {
		return undefined;
	}

	return attachedMedia[ 0 ]?.id || featuredImageId;
}
