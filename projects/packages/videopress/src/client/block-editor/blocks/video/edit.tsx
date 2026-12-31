/**
 * WordPress dependencies
 */
import { getUserConnectionUrl } from '@automattic/jetpack-connection';
import { useAnalytics } from '@automattic/jetpack-shared-extension-utils';
import { isBlobURL, getBlobByURL } from '@wordpress/blob';
import {
	store as blockEditorStore,
	BlockIcon,
	useBlockProps,
	InspectorControls,
	BlockControls,
} from '@wordpress/block-editor';
import { createBlock } from '@wordpress/blocks';
import {
	Spinner,
	Placeholder,
	withNotices,
	ToolbarButton,
	PanelBody,
	ToggleControl,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch } from '@wordpress/data';
import { useEffect, useState, useCallback, useRef } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { caption as captionIcon } from '@wordpress/icons';
import clsx from 'clsx';
import debugFactory from 'debug';
/**
 * Internal dependencies
 */
import {
	isStandaloneActive,
	isSiteConnected,
	isVideoPressActive,
	isVideoPressModuleActive,
} from '../../../lib/connection';
import { buildVideoPressURL, getVideoPressUrl } from '../../../lib/url';
import { getInlinePlayerConfig } from '../../hooks/use-inline-player';
import { usePreview } from '../../hooks/use-preview';
import { useSyncMedia } from '../../hooks/use-sync-media';
import { isVideoFile } from '../../utils/video';
import ConnectBanner from './components/banner/connect-banner';
import ChaptersControl from './components/chapters-control';
import ColorPanel from './components/color-panel';
import DetailsPanel from './components/details-panel';
import { VideoPressIcon } from './components/icons';
import PlaybackPanel from './components/playback-panel';
import Player from './components/player';
import PosterImageBlockControl from './components/poster-image-block-control';
import PosterPanel from './components/poster-panel';
import PreviewError from './components/preview-error';
import PrivacyAndRatingPanel from './components/privacy-and-rating-panel';
import ReplaceControl from './components/replace-control';
import TracksControl from './components/tracks-control';
import TrimCutControl from './components/trim-cut-control';
import VideoPressUploaderRaw from './components/videopress-uploader';
import { description, title } from '.';
/**
 * Types
 */
import type { VideoBlockAttributes } from './types';
import type { ComponentType, ReactNode } from 'react';

type PlaceholderWrapperProps = {
	children?: ReactNode;
	className?: string;
	disableInstructions?: boolean;
	errorMessage?: string;
	instructions?: string;
	onNoticeRemove?: ( ...args: unknown[] ) => unknown;
};

type VideoPressUploaderProps = {
	attributes: VideoBlockAttributes;
	setAttributes: ( attrs: Partial< VideoBlockAttributes > ) => void;
	handleDoneUpload: ( newVideoData: VideoBlockAttributes ) => void;
	fileToUpload: File | null;
	isReplacing?: boolean;
	onReplaceCancel: () => void;
	isActive: boolean;
};

const VideoPressUploader = VideoPressUploaderRaw as ComponentType< VideoPressUploaderProps >;

import './editor.scss';

const debug = debugFactory( 'videopress:video:edit' );
const { jetpackVideoPressSettingUrl } = window?.videoPressEditorState || {};

/**
 * It considers VideoPress active
 * if the user is connected and the module is active.
 */
const isStandalonePluginActive = isStandaloneActive();
const isActive = isVideoPressActive();
const isModuleActive = isVideoPressModuleActive();

const VIDEO_PREVIEW_ATTEMPTS_LIMIT = 10;

export const PlaceholderWrapper = withNotices( function ( {
	children,
	errorMessage,
	noticeUI,
	noticeOperations,
	instructions = description,
	disableInstructions,
	className,
} ) {
	useEffect( () => {
		if ( ! errorMessage ) {
			return;
		}

		noticeOperations.removeAllNotices();
		noticeOperations.createErrorNotice( errorMessage );
	}, [ errorMessage, noticeOperations ] );

	return (
		<Placeholder
			icon={ <BlockIcon icon={ VideoPressIcon } /> }
			label={ title }
			instructions={ disableInstructions ? null : instructions }
			notices={ noticeUI }
			className={ className }
		>
			{ children }
		</Placeholder>
	);
} ) as ComponentType< PlaceholderWrapperProps >;

/**
 * VideoPress block Edit react components
 *
 * @param {object}   props               - Component props.
 * @param {object}   props.attributes    - Block attributes.
 * @param {Function} props.setAttributes - Function to set block attributes.
 * @param {boolean}  props.isSelected    - Whether the block is selected.
 * @param {string}   props.clientId      - Block client ID.
 * @return {ReactNode}            - React component.
 */
export default function VideoPressEdit( {
	attributes,
	setAttributes,
	isSelected,
	clientId,
} ): ReactNode {
	const {
		autoplay,
		loop,
		muted,
		controls,
		showTitle,
		playsinline,
		preload,
		useAverageColor,
		seekbarColor,
		seekbarLoadingColor,
		seekbarPlayedColor,
		guid,
		cacheHtml,
		poster,
		posterData,
		align,
		videoRatio,
		tracks,
		src,
		caption,
		isExample,
		useQueriedVideo,
		useLatestVideo,
	} = attributes;

	const videoPressUrl = getVideoPressUrl( guid, {
		autoplay: autoplay || posterData.previewOnHover, // enabled when `previewOnHover` is enabled.
		controls,
		showTitle,
		loop,
		muted: muted || posterData.previewOnHover, // enabled when `previewOnHover` is enabled.
		playsinline,
		preload,
		seekbarColor,
		seekbarLoadingColor,
		seekbarPlayedColor,
		useAverageColor,
		poster,
	} );

	// Get the redirect URI for the connection flow.
	const [ isRedirectingToMyJetpack, setIsRedirectingToMyJetpack ] = useState( false );
	const hasSiteConnection = isSiteConnected();
	const { tracks: analyticsTracks } = useAnalytics();

	// Detect if the chapter file is auto-generated.
	const chapter = tracks?.filter( track => track.kind === 'chapters' )?.[ 0 ];

	const [ showCaption, setShowCaption ] = useState( !! caption );
	const { replaceBlock, __unstableMarkNextChangeAsNotPersistent } = useDispatch( blockEditorStore );

	const {
		videoData,
		isRequestingVideoData,
		error: syncError,
		isOverwriteChapterAllowed,
		isGeneratingPoster,
		posterError,
		retryPosterGeneration,
		videoBelongToSite,
		setAttributesToSync,
		chaptersDescription,
		forceInitialState,
	} = useSyncMedia( attributes, setAttributes );

	// The chapter manager has already saved the description, so it is also the video's value now.
	const setSavedChapters = useCallback(
		( { description: savedDescription }: VideoBlockAttributes ) => {
			setAttributes( { description: savedDescription } );
			forceInitialState( { description: savedDescription } );
		},
		[ setAttributes, forceInitialState ]
	);

	const { filename, private_enabled_for_site: privateEnabledForSite } = videoData;

	// Get video preview status.
	const { preview, isRequestingEmbedPreview } = usePreview( videoPressUrl );

	/*
	 * VideoPress only sends a preview to other sites when sharing is on for the video,
	 * so asking again won't help. Both values are undefined or null until they are known.
	 */
	const isSharingOff = videoData.display_embed === false && videoBelongToSite === false;

	// Pick video properties from preview.
	const { html: previewHtml, width: previewWidth, height: previewHeight } = preview;

	/*
	 * Store the preview markup and video thumbnail image
	 * into a block `html` and `thumbnail` attributes respectively.
	 *
	 * `html` will be used to render the player asap,
	 * while a fresh preview is going fetched from the server,
	 * via the core store selectors.
	 *
	 * `thumbnail` will be shown as a fallback image
	 * until the fetching preview process finishes.
	 */
	useEffect( () => {
		if ( ! previewHtml || previewHtml === cacheHtml ) {
			return;
		}

		__unstableMarkNextChangeAsNotPersistent();
		setAttributes( { cacheHtml: previewHtml } );
	}, [ previewHtml, cacheHtml, setAttributes ] );

	const html = previewHtml || cacheHtml;

	// Store the video ratio to define the initial height of the video.
	useEffect( () => {
		if ( ! previewWidth || ! previewHeight ) {
			return;
		}

		const ratio = ( previewHeight / previewWidth ) * 100;
		if ( ratio === videoRatio ) {
			return;
		}

		__unstableMarkNextChangeAsNotPersistent();
		setAttributes( { videoRatio: ratio } );
	}, [ videoRatio, previewWidth, previewHeight, setAttributes ] );

	const [ playerRevision, setPlayerRevision ] = useState( 0 );

	// Helper to invalidate the preview cache.
	const invalidateResolution = useDispatch( coreStore ).invalidateResolution;
	const invalidateCachedEmbedPreview = useCallback( () => {
		invalidateResolution( 'getEmbedPreview', [ videoPressUrl ] );
	}, [ videoPressUrl, invalidateResolution ] );

	const reloadProcessedVideo = useCallback( () => {
		invalidateCachedEmbedPreview();
		// The GUID and embed markup can stay unchanged after edits, so remount either player.
		setPlayerRevision( revision => revision + 1 );
	}, [ invalidateCachedEmbedPreview ] );

	/*
	 * Getting VideoPress preview.
	 * The following code tries to handle issues
	 * when the preview is not available even when
	 * the VideoPress URL is gotten.
	 * It attempts every two seconds to get the so desired video preview.
	 */
	const [ generatingPreviewCounter, setGeneratingPreviewCounter ] = useState( 0 );

	const rePreviewAttemptTimer = useRef< ReturnType< typeof setTimeout > | void >( undefined );

	/**
	 * Clean the generating process timer.
	 *
	 * @todo improve doc
	 */
	function cleanRegeneratingProcessTimer() {
		if ( ! rePreviewAttemptTimer?.current ) {
			return;
		}

		/*
		 * Clean the timer, and updates the reference
		 * to force a new attempt in case the preview is not available.
		 */
		rePreviewAttemptTimer.current = clearInterval( rePreviewAttemptTimer.current );
	}

	useEffect( () => {
		if ( generatingPreviewCounter >= VIDEO_PREVIEW_ATTEMPTS_LIMIT ) {
			debug( 'Generating preview ➡ attempts number reached out 😪', generatingPreviewCounter );
			return cleanRegeneratingProcessTimer();
		}

		// VideoPress URL is not defined. Bail early and cleans the time.
		if ( ! videoPressUrl ) {
			debug( 'Generating preview ➡ No URL Provided 👋🏻' );
			return cleanRegeneratingProcessTimer();
		}

		// Bail early (clean the timer) if the preview is already being requested.
		if ( isRequestingEmbedPreview ) {
			debug( 'Generating preview ➡ Requesting… ⌛' );
			return cleanRegeneratingProcessTimer();
		}

		if ( isSharingOff ) {
			debug( 'Generating preview ➡ Sharing is off for this video' );
			return cleanRegeneratingProcessTimer();
		}

		// Bail early (clean the timer) when preview is defined.
		if ( preview.html ) {
			debug( 'Generating preview ➡ Preview achieved 🎉 %o', preview );
			return cleanRegeneratingProcessTimer();
		}

		// Bail early when it has been already started.
		if ( rePreviewAttemptTimer?.current ) {
			debug( 'Generating preview ➡ Process already requested ⌛' );
			return;
		}

		rePreviewAttemptTimer.current = setTimeout( () => {
			// Abort whether the preview is already defined.
			if ( preview.html ) {
				debug( 'Generating preview ➡ Preview already achieved 🎉 %o', preview );
				setGeneratingPreviewCounter( 0 ); // reset counter.
				return;
			}

			setGeneratingPreviewCounter( v => v + 1 );
			debug(
				'Generating preview ➡ Not achieved so far. Start attempt %o 🔥',
				generatingPreviewCounter + 1 // +1 because the counter is updated after the effect.
			);
			invalidateCachedEmbedPreview();
		}, 2000 );

		return cleanRegeneratingProcessTimer;
	}, [
		generatingPreviewCounter,
		rePreviewAttemptTimer,
		invalidateCachedEmbedPreview,
		preview,
		videoPressUrl,
		isRequestingEmbedPreview,
		isSharingOff,
	] );

	const { className: blockMainClassName, ...blockProps } = useBlockProps( {
		className: 'wp-block-jetpack-videopress',
	} );

	// Setting video media process
	const [ isUploadingFile, setIsUploadingFile ] = useState( ! guid );
	const [ fileToUpload, setFileToUpload ] = useState( null );
	/*
	 * Check if the video URL is a blob URL.
	 * If so, it means that the video needs to be uploaded.
	 * This scenario happens when the user drops a video file
	 * into the editor canvas (transformFromFile).
	 */
	useEffect( () => {
		if ( ! src ) {
			return;
		}

		if ( ! isBlobURL( src ) ) {
			return;
		}

		// Get the file from the blob URL.
		const file = getBlobByURL( src );
		if ( ! file ) {
			return;
		}

		// Check if the file is a video file.
		if ( ! isVideoFile( file ) ) {
			return;
		}

		// Clean the src attribute.
		__unstableMarkNextChangeAsNotPersistent();
		setAttributes( { src: undefined } );

		// Set state to start the upload process.
		setIsUploadingFile( true );
		setFileToUpload( file );
	}, [ src ] );

	// Replace video state
	const [ isReplacingFile, setIsReplacingFile ] = useState< {
		isReplacing: boolean;
		prevAttrs: VideoBlockAttributes;
	} >( {
		isReplacing: false,
		prevAttrs: {},
	} );

	// Cancel replace video handler
	const cancelReplacingVideoFile = () => {
		setAttributes( isReplacingFile.prevAttrs );
		setIsReplacingFile( { isReplacing: false, prevAttrs: {} } );
		setIsUploadingFile( false );
	};

	// Render Example block view
	// Channel video pages: the block renders whichever video the page is for.
	const queriedVideoControls = (
		<InspectorControls>
			<PanelBody title={ __( 'Channel', 'jetpack-videopress-pkg' ) } initialOpen={ false }>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Show the video being viewed', 'jetpack-videopress-pkg' ) }
					help={ __(
						'For channel video pages: renders the video of the page or of the list entry instead of a fixed one.',
						'jetpack-videopress-pkg'
					) }
					checked={ !! useQueriedVideo }
					onChange={ ( value: boolean ) => setAttributes( { useQueriedVideo: value } ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Show the newest upload', 'jetpack-videopress-pkg' ) }
					help={ __(
						'Renders the newest VideoPress video in your library, e.g. a featured video.',
						'jetpack-videopress-pkg'
					) }
					checked={ !! useLatestVideo }
					onChange={ ( value: boolean ) => setAttributes( { useLatestVideo: value } ) }
				/>
			</PanelBody>
		</InspectorControls>
	);

	if ( useQueriedVideo || useLatestVideo ) {
		return (
			<div { ...blockProps } className={ blockMainClassName }>
				{ queriedVideoControls }
				<Placeholder
					icon={ VideoPressIcon }
					label={
						useQueriedVideo
							? __( 'Video being viewed', 'jetpack-videopress-pkg' )
							: _x( 'Newest upload', '', 'jetpack-videopress-pkg' )
					}
					instructions={
						useQueriedVideo
							? __(
									'On the site, this shows the VideoPress video of the page or list entry.',
									'jetpack-videopress-pkg'
								)
							: _x(
									'On the site, this plays your newest VideoPress video.',
									'',
									'jetpack-videopress-pkg'
								)
					}
				/>
			</div>
		);
	}

	if ( isExample ) {
		return (
			<img
				style={ {
					width: '100%',
					height: 'auto',
					backgroundSize: 'cover',
				} }
				className="wp-block-jetpack-videopress__example"
				src={ src }
				alt={ caption }
			/>
		);
	}

	// Render uploading block view
	if ( isUploadingFile ) {
		const handleDoneUpload = ( newVideoData: VideoBlockAttributes ) => {
			setIsUploadingFile( false );
			if ( isReplacingFile.isReplacing ) {
				const newBlockAttributes = {
					...attributes,
					...newVideoData,
				};

				// Remove the old video's poster unless a new one was selected during
				// upload. Only delete if it still matches the poster from before the
				// replacement started, so we don't drop a poster that was set via
				// setAttributes during upload but not included in newVideoData.
				if (
					! newVideoData.poster &&
					( ! attributes.poster || attributes.poster === isReplacingFile.prevAttrs?.poster )
				) {
					delete newBlockAttributes.poster;
				}

				setIsReplacingFile( { isReplacing: false, prevAttrs: {} } );
				replaceBlock( clientId, createBlock( 'videopress/video', newBlockAttributes ) );
				return;
			}

			__unstableMarkNextChangeAsNotPersistent();
			setAttributes( newVideoData );
		};

		return (
			<div { ...blockProps } className={ blockMainClassName }>
				<>
					<ConnectBanner
						isConnected={ hasSiteConnection }
						isModuleActive={ isModuleActive || isStandalonePluginActive }
						isConnecting={ isRedirectingToMyJetpack }
						onConnect={ () => {
							setIsRedirectingToMyJetpack( true );
							if ( ! hasSiteConnection ) {
								analyticsTracks.recordEvent( 'jetpack_editor_connect_banner_click', {
									block: 'VideoPress',
								} );
								return ( window.location.href = getUserConnectionUrl() );
							}
							analyticsTracks.recordEvent( 'jetpack_editor_activate_banner_click', {
								block: 'VideoPress',
							} );
							window.location.href = jetpackVideoPressSettingUrl;
						} }
					/>

					<VideoPressUploader
						setAttributes={ setAttributes }
						attributes={ attributes }
						handleDoneUpload={ handleDoneUpload }
						fileToUpload={ fileToUpload }
						isReplacing={ isReplacingFile?.isReplacing }
						onReplaceCancel={ cancelReplacingVideoFile }
						isActive={ isActive }
					/>
				</>
			</div>
		);
	}

	// Generating video preview. The in-page player does not need it to render.
	if (
		( isRequestingEmbedPreview || ! preview.html ) &&
		! getInlinePlayerConfig() &&
		! isSharingOff &&
		generatingPreviewCounter > 0 &&
		generatingPreviewCounter < VIDEO_PREVIEW_ATTEMPTS_LIMIT
	) {
		return (
			<div { ...blockProps } className={ blockMainClassName }>
				<PlaceholderWrapper disableInstructions>
					<div className="loading-wrapper">
						<Spinner />
						{ __( 'Generating preview…', 'jetpack-videopress-pkg' ) }
						<strong> { generatingPreviewCounter }</strong>
					</div>
				</PlaceholderWrapper>
			</div>
		);
	}

	// 5 - Generating video preview failed.
	if (
		( generatingPreviewCounter >= VIDEO_PREVIEW_ATTEMPTS_LIMIT ||
			( isSharingOff && ! isRequestingEmbedPreview ) ) &&
		! preview.html &&
		! getInlinePlayerConfig()
	) {
		return (
			<div { ...blockProps } className={ blockMainClassName }>
				<PreviewError
					guid={ guid }
					isSharingOff={ isSharingOff }
					onRetry={ () => {
						// Restart the attempt loop so the progress state shows again.
						setGeneratingPreviewCounter( 1 );
						invalidateCachedEmbedPreview();
					} }
					onChooseAnother={ () => {
						setGeneratingPreviewCounter( 0 );
						setIsUploadingFile( true );
						setAttributes( {
							src: undefined,
							id: undefined,
							guid: undefined,
							cacheHtml: '',
							videoRatio: undefined,
						} );
					} }
				/>
			</div>
		);
	}

	const removeCaptionLabel = __( 'Remove caption', 'jetpack-videopress-pkg' );
	const addCaptionLabel = __( 'Add caption', 'jetpack-videopress-pkg' );

	// Show VideoPress player.
	return (
		<div
			{ ...blockProps }
			className={ clsx( blockMainClassName, {
				[ `align${ align }` ]: align,
				'is-updating-preview': ! previewHtml,
			} ) }
		>
			<BlockControls group="block">
				<ToolbarButton
					onClick={ () => {
						setShowCaption( ! showCaption );
						if ( showCaption && caption ) {
							setAttributes( { caption: undefined } );
						}
					} }
					icon={ captionIcon }
					aria-pressed={ showCaption }
					label={ showCaption ? removeCaptionLabel : addCaptionLabel }
				/>

				<PosterImageBlockControl
					attributes={ attributes }
					setAttributes={ setAttributes }
					clientId={ clientId }
				/>

				<TracksControl attributes={ attributes } setAttributes={ setAttributes } />

				<TrimCutControl
					attributes={ attributes }
					setAttributes={ setAttributes }
					onProcessed={ reloadProcessedVideo }
				/>
				<ChaptersControl
					attributes={ attributes }
					setAttributes={ setSavedChapters }
					description={ chaptersDescription }
				/>
			</BlockControls>

			<BlockControls group="other">
				<ReplaceControl
					setAttributes={ setAttributes }
					attributes={ attributes }
					onUploadFileStart={ media => {
						// Store current attributes in case we wanto to cancel the replacing.
						setIsReplacingFile( {
							isReplacing: true,
							prevAttrs: attributes,
						} );
						setIsUploadingFile( true );

						// Clean relevant attributes to show the uploader placeholder.
						setAttributes( { id: null, guid: null, cacheHtml: '', videoRatio: null } );

						// Pass, through local state, the new file to upload.
						setFileToUpload( media );
					} }
					onSelectVideoFromLibrary={ media => {
						// Depending on the endpoint, `videopress_guid` can be an array or a string.
						const mediaGuid = Array.isArray( media.videopress_guid )
							? media.videopress_guid[ 0 ]
							: media.videopress_guid;
						if ( ! mediaGuid ) {
							debug( 'No media guid provided' );
							return;
						}

						setAttributes( {
							guid: mediaGuid,
							id: media.id,
							src: media.url,
							title: media.title,
							description: media.description,
						} );
					} }
					onSelectURL={ videoSource => {
						const { guid: guidFromSource, url: srcFromSource } = buildVideoPressURL( videoSource );
						if ( ! guidFromSource ) {
							debug( 'Invalid URL. No video GUID  provided' );
							return;
						}

						// Update guid based on the URL.
						setAttributes( { guid: guidFromSource, src: srcFromSource } );
					} }
				/>
			</BlockControls>

			{ queriedVideoControls }

			<InspectorControls>
				<DetailsPanel
					filename={ filename }
					chapter={ chapter }
					isAutoGeneratedChapter={ isOverwriteChapterAllowed }
					updateError={ syncError }
					isRequestingVideoData={ isRequestingVideoData }
					videoBelongToSite={ videoBelongToSite }
					attributes={ attributes }
					setAttributes={ setAttributesToSync }
				/>

				<PlaybackPanel { ...{ attributes, setAttributes, isRequestingVideoData } } />

				<PosterPanel
					clientId={ clientId }
					attributes={ attributes }
					setAttributes={ setAttributes }
					isGeneratingPoster={ isGeneratingPoster }
					posterError={ posterError }
					onRetryPoster={ retryPosterGeneration }
					// The poster route authorizes by guid on the server, so only a confirmed "no" disables it.
					videoBelongToSite={ videoBelongToSite !== false }
				/>

				<PrivacyAndRatingPanel
					setAttributes={ setAttributesToSync }
					{ ...{
						attributes,
						isRequestingVideoData,
						privateEnabledForSite,
						videoBelongToSite,
					} }
				/>
			</InspectorControls>

			<InspectorControls group="color">
				<ColorPanel
					clientId={ clientId }
					{ ...{ attributes, setAttributes, isRequestingVideoData } }
				/>
			</InspectorControls>

			<ConnectBanner
				isModuleActive={ isModuleActive || isStandalonePluginActive }
				isConnected={ hasSiteConnection }
				isConnecting={ isRedirectingToMyJetpack }
				onConnect={ () => {
					setIsRedirectingToMyJetpack( true );
					if ( ! hasSiteConnection ) {
						analyticsTracks.recordEvent( 'jetpack_editor_connect_banner_click', {
							block: 'VideoPress',
						} );
						return ( window.location.href = getUserConnectionUrl() );
					}
					analyticsTracks.recordEvent( 'jetpack_editor_activate_banner_click', {
						block: 'VideoPress',
					} );
					window.location.href = jetpackVideoPressSettingUrl;
				} }
			/>

			<Player
				key={ playerRevision }
				showCaption={ showCaption }
				html={ html }
				isRequestingEmbedPreview={ isRequestingEmbedPreview }
				attributes={ attributes }
				setAttributes={ setAttributes }
				isSelected={ isSelected }
				preview={ preview }
			/>
		</div>
	);
}
