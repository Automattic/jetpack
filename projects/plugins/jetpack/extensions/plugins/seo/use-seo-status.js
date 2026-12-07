import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useMemo } from '@wordpress/element';

const collectImageAltFlags = blocks =>
	blocks.flatMap( block => [
		...( block.name === 'core/image' && block.attributes?.url
			? [ block.attributes.alt ? '1' : '0' ]
			: [] ),
		...collectImageAltFlags( block.innerBlocks ?? [] ),
	] );

/**
 * Which SEO fields are filled, and which images in the post have alt text.
 *
 * @return {object} `hasTitle`, `hasDescription`, and `images`: one boolean per image, true with alt text.
 */
export default function useSeoStatus() {
	const { hasTitle, hasDescription, imageFlags } = useSelect( select => {
		const meta = select( editorStore ).getEditedPostAttribute( 'meta' );

		return {
			hasTitle: !! meta?.jetpack_seo_html_title,
			hasDescription: !! meta?.advanced_seo_description,
			// A string, so an unchanged post returns an equal value and does not re-render.
			imageFlags: collectImageAltFlags( select( 'core/block-editor' ).getBlocks() ).join( '' ),
		};
	}, [] );

	const images = useMemo(
		() => imageFlags.split( '' ).map( flag => flag === '1' ),
		[ imageFlags ]
	);

	return { hasTitle, hasDescription, images };
}
