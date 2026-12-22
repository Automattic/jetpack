/**
 * External dependencies
 */
import {
	askQuestionSync,
	getAllBlocks,
	getBase64Image,
	useAiFeature,
	usePostContent,
} from '@automattic/jetpack-ai-client';
import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { select as globalSelect, useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useCallback, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import debugFactory from 'debug';
/**
 * Internal dependencies
 */
import { preprocessImageContent } from '../../../../blocks/ai-assistant/extensions/lib/preprocess-image-content';
import { FEATURES } from './constants';
import { store } from './store';
/**
 * Types
 */
import type { PromptType } from './types';
import type { Block } from '@automattic/jetpack-ai-client';
const debug = debugFactory( 'seo-enhancer:use-seo-requests' );

type Trigger = 'manual' | 'auto';

const parseResponse = ( response: string ) => {
	const parsedResponse: {
		texts?: string[];
		descriptions?: string[];
		titles?: string[];
	} = JSON.parse(
		response
			?.replace?.( /^```json\s*/, '' ) // Remove the markdown code block if it exists.
			?.replace( /```$/, '' )
	);

	return parsedResponse;
};

export const useSeoRequests = () => {
	const { tracks } = useAnalytics();
	const { editPost } = useDispatch( editorStore );
	const { updateBlockAttributes } = useDispatch( 'core/block-editor' );
	const postId = useSelect( select => select( editorStore ).getCurrentPostId(), [] );
	const { getPostContent } = usePostContent();
	const isBusy = useSelect( select => select( store ).isBusy(), [] );
	const { setBusy, setTitleBusy, setDescriptionBusy } = useDispatch( store );
	const { isImageBusy, hasImageFailed } = useSelect( select => select( store ), [] );
	const { setImageBusy, setImageFailed } = useDispatch( store );
	const { createInfoNotice, createErrorNotice } = useDispatch( 'core/notices' );
	const { increaseRequestsCount, dequeueAsyncRequest, requireUpgrade } = useAiFeature();
	// Why the last image failed, as the service put it, e.g. an unsupported format.
	const lastImageError = useRef< string | null >( null );

	const request = useCallback(
		async ( type: PromptType, block?: Block, useBase64Image: boolean = false ) => {
			let context: Record< string, unknown > = { type };
			let feature = 'jetpack-seo-assistant';

			if ( type === 'seo-title' || type === 'seo-meta-description' ) {
				context = {
					...context,
					content: getPostContent(),
					count: 1,
				};
			}

			if ( type === 'images-alt-text' ) {
				context = {
					...context,
					content: getPostContent( preprocessImageContent ),
					images: [
						{
							url: useBase64Image
								? await getBase64Image( block?.attributes.url as string )
								: block?.attributes.url,
						},
					],
				};

				feature = 'jetpack-ai-image-extension';
			}

			return askQuestionSync(
				[
					{
						role: 'jetpack-ai' as const,
						context,
					},
				],
				{
					postId: Number( postId ),
					feature,
				}
			);
		},
		[ getPostContent, postId ]
	);

	const updateTitle = useCallback(
		async ( force: boolean = false, trigger: Trigger = 'manual' ) => {
			const hasTitle =
				!! globalSelect( editorStore ).getEditedPostAttribute( 'meta' )?.jetpack_seo_html_title;

			if ( hasTitle && force !== true ) {
				return null;
			}

			try {
				setTitleBusy( true );
				const response = await request( 'seo-title' );
				const title = parseResponse( response ).titles?.[ 0 ];

				if ( title && title.length > 70 ) {
					tracks.recordEvent( 'jetpack_seo_enhancer_title_too_long', {
						character_count: title.length,
					} );
				}

				if ( trigger === 'auto' && globalSelect( editorStore ).isCurrentPostPublished() ) {
					return false;
				}

				editPost( {
					meta: {
						jetpack_seo_html_title: title,
					},
				} );

				return true;
			} catch ( error ) {
				debug( 'Error updating title', error );
				return false;
			} finally {
				setTitleBusy( false );
			}
		},
		[ setTitleBusy, request, editPost, tracks ]
	);

	const updateDescription = useCallback(
		async ( force: boolean = false, trigger: Trigger = 'manual' ) => {
			const hasDescription =
				!! globalSelect( editorStore ).getEditedPostAttribute( 'meta' )?.advanced_seo_description;

			if ( hasDescription && force !== true ) {
				return null;
			}

			try {
				setDescriptionBusy( true );
				const response = await request( 'seo-meta-description' );
				const description = parseResponse( response ).descriptions?.[ 0 ];

				if ( description && description.length > 156 ) {
					tracks.recordEvent( 'jetpack_seo_enhancer_description_too_long', {
						character_count: description.length,
					} );
				}

				if ( trigger === 'auto' && globalSelect( editorStore ).isCurrentPostPublished() ) {
					return false;
				}

				editPost( {
					meta: {
						advanced_seo_description: description,
					},
				} );

				return true;
			} catch ( error ) {
				debug( 'Error updating description', error );
				return false;
			} finally {
				setDescriptionBusy( false );
			}
		},
		[ setDescriptionBusy, request, editPost, tracks ]
	);

	const updateAltText = useCallback(
		async ( block: Block, useBase64Image: boolean = false, trigger: Trigger = 'manual' ) => {
			if ( requireUpgrade ) {
				debug( 'Upgrade required, skipping' );
				return null;
			}

			if ( isImageBusy( block.clientId ) ) {
				debug( 'Already updating alt text, skipping' );
				return null;
			}

			if ( hasImageFailed( block.clientId ) ) {
				if ( trigger === 'auto' ) {
					debug( 'Image failed, skipping' );
					return null;
				}
				// Asking by hand is a request to try that image again.
				setImageFailed( block.clientId, false );
			}

			try {
				setImageBusy( block.clientId, true );
				dequeueAsyncRequest();

				const response = await request( 'images-alt-text', block, useBase64Image );

				increaseRequestsCount();

				const altText = parseResponse( response ).texts?.[ 0 ];

				if ( trigger === 'auto' && globalSelect( editorStore ).isCurrentPostPublished() ) {
					setImageBusy( block.clientId, false );
					return false;
				}

				await updateBlockAttributes( block.clientId, { alt: altText } );

				setImageBusy( block.clientId, false );

				return true;
			} catch ( error ) {
				setImageBusy( block.clientId, false );

				// If the image URL is invalid, try again with a base64 image.
				if ( error?.message.includes( 'The image URL is invalid' ) && ! useBase64Image ) {
					debug( 'Retrying with base64 image' );
					return updateAltText( block, true, trigger );
				}

				if ( error?.code !== 'fetch_error' ) {
					setImageFailed( block.clientId, true );
				}
				lastImageError.current = error?.message ?? null;
				debug( 'Error updating alt text', error );
				return false;
			}
		},
		[
			requireUpgrade,
			isImageBusy,
			hasImageFailed,
			setImageBusy,
			dequeueAsyncRequest,
			request,
			increaseRequestsCount,
			updateBlockAttributes,
			setImageFailed,
		]
	);

	const updateAltTexts = useCallback(
		async ( force: boolean = false, trigger: Trigger = 'manual' ) => {
			const imageBlocks = getAllBlocks().filter( block => block.name === 'core/image' );
			const imageBlocksWithoutAltText = imageBlocks.filter( block => ! block.attributes.alt );
			// Asked to redo when nothing is missing means redo them all.
			const blocks =
				force && imageBlocksWithoutAltText.length === 0 ? imageBlocks : imageBlocksWithoutAltText;

			const promises = blocks.map( async block => {
				return await updateAltText( block, false, trigger );
			} );

			return await Promise.all( promises );
		},
		[ updateAltText ]
	);

	const updateSeoData = useCallback(
		async ( {
			trigger = 'manual',
			features = FEATURES,
			onUndo,
		}: { trigger?: Trigger; features?: PromptType[]; onUndo?: () => void } = {} ) => {
			// Auto fills every empty field. Manual redoes the chosen fields, filled or not.
			const chosen = trigger === 'auto' ? FEATURES : features;
			const force = trigger === 'manual';
			const promises = [];
			setBusy( true );
			lastImageError.current = null;

			if ( chosen.includes( 'seo-title' ) ) {
				promises.push( updateTitle( force, trigger ) );
			}
			if ( chosen.includes( 'seo-meta-description' ) ) {
				promises.push( updateDescription( force, trigger ) );
			}
			if ( chosen.includes( 'images-alt-text' ) ) {
				promises.push( updateAltTexts( force, trigger ) );
			}

			tracks.recordEvent( 'jetpack_seo_enhancer_trigger', {
				trigger,
				seo_title: chosen.includes( 'seo-title' ),
				seo_meta_description: chosen.includes( 'seo-meta-description' ),
				images_alt_text: chosen.includes( 'images-alt-text' ),
			} );

			const result = ( await Promise.all( promises ) ).flat();
			setBusy( false );

			// The notice is only shown if at least one value was updated
			const hasUpdates = result.some( value => value === true );
			if ( hasUpdates ) {
				createInfoNotice( __( 'SEO metadata updated', 'jetpack' ), {
					type: 'snackbar',
					actions: onUndo ? [ { label: __( 'Undo', 'jetpack' ), onClick: onUndo } ] : [],
				} );
			}

			// A manual run that wrote less than it was asked for says so; auto stays quiet.
			if ( trigger === 'manual' && result.some( value => value === false ) ) {
				const fallback = hasUpdates
					? __( 'Jetpack AI couldn’t write some of these. Please try again.', 'jetpack' )
					: __(
							'Jetpack AI couldn’t write this. Please try again.',
							'jetpack',
							// @ts-expect-error Dummy arg to avoid bad minification; ignored at runtime.
							/* dummy arg to avoid bad minification */ 0
						);
				createErrorNotice( lastImageError.current ?? fallback, { type: 'snackbar' } );
			}
		},
		[
			setBusy,
			createInfoNotice,
			createErrorNotice,
			updateTitle,
			updateDescription,
			updateAltTexts,
			tracks,
		]
	);

	return { updateSeoData, updateAltText, isBusy, requireUpgrade };
};
