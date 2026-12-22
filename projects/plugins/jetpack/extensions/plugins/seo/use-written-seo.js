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

// What changed, with the text from before and after.
const getChanges = ( before, after ) =>
	Object.fromEntries(
		Object.entries( after )
			.filter( ( [ key, text ] ) => text && text !== before[ key ] )
			.map( ( [ key, text ] ) => [ key, { before: before[ key ] ?? '', after: text } ] )
	);

/**
 * Remembers what Jetpack AI wrote in the SEO fields, so it can be shown and undone.
 *
 * @return {object} `images` that got new alt text, and `track( write )`, which runs a write
 * and hands it an `undo` to offer once it is done.
 */
export default function useWrittenSeo() {
	const { editPost } = useDispatch( editorStore );
	const { updateBlockAttributes } = useDispatch( 'core/block-editor' );
	const [ images, setImages ] = useState( [] );

	const track = useCallback(
		async write => {
			const before = { meta: readMeta(), images: readImages() };
			let changes = { meta: {}, images: {} };

			const undo = () => {
				// Text the user changed since is theirs now, so it stays.
				const current = { meta: readMeta(), images: readImages() };
				const getUntouched = kind =>
					Object.entries( changes[ kind ] ).filter(
						( [ key, { after } ] ) => current[ kind ][ key ] === after
					);

				const meta = getUntouched( 'meta' ).map( ( [ key, change ] ) => [ key, change.before ] );
				if ( meta.length ) {
					editPost( { meta: Object.fromEntries( meta ) } );
				}
				getUntouched( 'images' ).forEach( ( [ clientId, change ] ) =>
					updateBlockAttributes( clientId, { alt: change.before } )
				);
				setImages( [] );
			};

			await write( undo );

			const { [ TITLE ]: title, [ DESCRIPTION ]: description } = readMeta();
			changes = {
				meta: getChanges( before.meta, { [ TITLE ]: title, [ DESCRIPTION ]: description } ),
				images: getChanges( before.images, readImages() ),
			};
			setImages( Object.keys( changes.images ) );
		},
		[ editPost, updateBlockAttributes ]
	);

	return { images, track };
}
