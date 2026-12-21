import { getAllBlocks } from '@automattic/jetpack-ai-client';
import { select, useDispatch } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useCallback, useState } from '@wordpress/element';

const TITLE = 'jetpack_seo_html_title';
const DESCRIPTION = 'advanced_seo_description';

const readMeta = () => select( editorStore ).getEditedPostAttribute( 'meta' ) ?? {};
const readImages = () =>
	Object.fromEntries(
		getAllBlocks()
			.filter( block => block.name === 'core/image' )
			.map( block => [ block.clientId, block.attributes.alt ] )
	);

// What was empty before and is filled now.
const getAdded = ( before, after ) =>
	Object.fromEntries(
		Object.entries( after ).filter( ( [ key, value ] ) => value && ! before[ key ] )
	);

/**
 * Remembers what Jetpack AI added to the empty SEO fields, so it can be shown and undone.
 *
 * @return {object} `count` of fields added, the `images` that got alt text,
 * `track( write )` to run a write and remember what it added, and `undo()`.
 */
export default function useWrittenSeo() {
	const { editPost } = useDispatch( editorStore );
	const { updateBlockAttributes } = useDispatch( 'core/block-editor' );
	const [ written, setWritten ] = useState( { meta: {}, images: {} } );

	const track = useCallback( async write => {
		const before = { meta: readMeta(), images: readImages() };
		await write();
		const { [ TITLE ]: title, [ DESCRIPTION ]: description } = readMeta();
		setWritten( {
			meta: getAdded( before.meta, { [ TITLE ]: title, [ DESCRIPTION ]: description } ),
			images: getAdded( before.images, readImages() ),
		} );
	}, [] );

	const undo = () => {
		// Text the user changed since is theirs now, so it stays.
		const current = { meta: readMeta(), images: readImages() };
		const isUntouched = kind => key => current[ kind ][ key ] === written[ kind ][ key ];

		const metaKeys = Object.keys( written.meta ).filter( isUntouched( 'meta' ) );
		if ( metaKeys.length ) {
			editPost( { meta: Object.fromEntries( metaKeys.map( key => [ key, '' ] ) ) } );
		}
		const imageIds = Object.keys( written.images ).filter( isUntouched( 'images' ) );
		if ( imageIds.length ) {
			updateBlockAttributes( imageIds, { alt: '' } );
		}
		setWritten( { meta: {}, images: {} } );
	};

	const imageIds = Object.keys( written.images );

	return {
		// All alt text counts as one field, as it does in "3 missing".
		count: Object.keys( written.meta ).length + ( imageIds.length ? 1 : 0 ),
		images: imageIds,
		track,
		undo,
	};
}
