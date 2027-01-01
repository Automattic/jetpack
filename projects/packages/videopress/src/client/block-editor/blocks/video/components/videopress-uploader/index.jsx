/**
 * External dependencies
 */
import { getRedirectUrl } from '@automattic/jetpack-components';
import { isSimpleSite } from '@automattic/jetpack-script-data';
import apiFetch from '@wordpress/api-fetch';
import { BlockIcon, MediaPlaceholder } from '@wordpress/block-editor';
import { Spinner, withNotices, Button } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import {
	useCallback,
	useRef,
	useState,
	useEffect,
	createInterpolateElement,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
/**
 * Internal dependencies
 */
import { Link } from '@wordpress/ui';
import RecordVideoButton from '../../../../../components/video-recording';
import useLockSavingWhileUploading from '../../../../../hooks/use-lock-saving-while-uploading';
import useResumableUploader from '../../../../../hooks/use-resumable-uploader';
import { uploadFromLibrary } from '../../../../../hooks/use-uploader';
import { isSiteConnected } from '../../../../../lib/connection';
import { promoteOnSimple } from '../../../../../lib/promote-on-simple';
import {
	buildVideoPressURL,
	buildVideoPressVideoByFileName,
	pickVideoBlockAttributesFromUrl,
	getVideoNameFromUrl,
} from '../../../../../lib/url';
import { VIDEOPRESS_VIDEO_ALLOWED_MEDIA_TYPES } from '../../constants';
import { PlaceholderWrapper } from '../../edit';
import { VideoPressIcon } from '../icons';
import UploadError from './uploader-error.jsx';
import UploadProgress from './uploader-progress.jsx';
import './style.scss';

const VideoPressUploader = ( {
	attributes,
	setAttributes,
	noticeUI,
	noticeOperations,
	handleDoneUpload,
	fileToUpload,
	isReplacing,
	onReplaceCancel,
	isActive,
} ) => {
	const [ uploadPaused, setUploadPaused ] = useState( false );
	const [ uploadedVideoData, setUploadedVideoData ] = useState( false );
	const [ isUploadingInProgress, setIsUploadingInProgress ] = useState( false );
	const [ isVerifyingLocalMedia, setIsVerifyingLocalMedia ] = useState( false );

	const hasSiteConnection = isSiteConnected();
	const postId = useSelect( select => select( editorStore )?.getCurrentPostId?.(), [] );
	const { createWarningNotice } = useDispatch( noticesStore );

	/*
	 * Tracking error data
	 */
	const [ uploadErrorData, setUploadErrorDataState ] = useState( null );

	useLockSavingWhileUploading(
		( isUploadingInProgress || isVerifyingLocalMedia ) && ! uploadErrorData
	);

	/*
	 * When the file to upload is set, start the upload process
	 * just after the component is mounted.
	 */
	useEffect( () => {
		if ( ! fileToUpload ) {
			return;
		}

		startUpload( fileToUpload );
	}, [ fileToUpload ] );

	/*
	 * Storing the file to get it name and size for progress.
	 */
	const [ uploadFile, setFile ] = useState( null );

	/*
	 * Tracking state when uploading the video file.
	 * uploadingProgress is an array with two items:
	 *  - the first item is the upload progress
	 *  - the second item is total
	 */
	const [ uploadingProgress, setUploadingProgressState ] = useState( [] );

	// Define a memoized function to register the upload progress.
	const setUploadingProgress = useCallback( function ( ...args ) {
		setUploadingProgressState( args );
	}, [] );

	// Define a memoized function to register the error data.
	const setUploadErrorData = useCallback( function ( error ) {
		if ( error?.originalResponse ) {
			try {
				// parse failed request response message
				const body = error?.originalResponse?.getBody?.();
				const parsedBody = JSON.parse( body );
				setUploadErrorDataState( parsedBody );
				return;
			} catch {
				// If it failed to parse, handle generically below.
			}
		}

		setUploadErrorDataState( error );
	}, [] );

	const onUploadSuccess = async media => {
		if ( Number.isInteger( postId ) && postId > 0 ) {
			try {
				await apiFetch( {
					path: `/wp/v2/media/${ media.id }`,
					method: 'POST',
					data: { post: postId },
				} );
			} catch {
				// The upload succeeded; retrying it would create another video.
				createWarningNotice(
					__(
						'Your video was uploaded, but could not be attached to this post. It may still appear as Unattached in the Media Library.',
						'jetpack-videopress-pkg'
					)
				);
			}
		}
		setUploadedVideoData( media );
	};

	// Get file upload handlers, data, and error.
	const {
		uploadHandler,
		resumeHandler,
		error: uploadingError,
	} = useResumableUploader( {
		onError: setUploadErrorData,
		onProgress: setUploadingProgress,
		onSuccess: onUploadSuccess,
	} );

	/**
	 * Handler to add a video via an URL.
	 *
	 * @param {string} videoSource - URL of the video to attach
	 * @param {string} id          - Attachment ID if available
	 */
	function onSelectURL( videoSource, id ) {
		// If the video source is a VideoPress URL, we can use it directly.
		const { guid: guidFromSource, url: srcFromSource } = buildVideoPressURL( videoSource );
		const invalidUrlMessage = __( 'Invalid VideoPress URL', 'jetpack-videopress-pkg' );

		if ( guidFromSource ) {
			const attrs = pickVideoBlockAttributesFromUrl( srcFromSource );
			handleDoneUpload( { ...attrs, guid: guidFromSource, id } );
		} else {
			// If the video source is not a VideoPress URL, try to build it from the file name.
			const videoName = getVideoNameFromUrl( videoSource );

			if ( ! videoName ) {
				setUploadErrorDataState( { data: { message: invalidUrlMessage } } );
			} else {
				buildVideoPressVideoByFileName( videoName ).then( attrs => {
					attrs
						? handleDoneUpload( { ...attrs, id } )
						: setUploadErrorDataState( { data: { message: invalidUrlMessage } } );
				} );
			}
		}
	}

	const startUpload = file => {
		// reset error
		if ( uploadErrorData ) {
			setUploadErrorData( null );
		}

		setFile( file );
		setUploadingProgress( 0, file.size );
		setIsUploadingInProgress( true );

		// Upload file to VideoPress infrastructure.
		uploadHandler( file );
	};

	const libraryUploadController = useRef( null );

	const startUploadFromLibrary = attachmentId => {
		libraryUploadController.current?.abort();
		libraryUploadController.current = new AbortController();

		uploadFromLibrary( attachmentId, 'block_editor', {
			onProgress: setUploadingProgress,
			signal: libraryUploadController.current.signal,
		} )
			.then( result => {
				setUploadedVideoData( result );
			} )
			.catch( error => {
				setUploadErrorDataState( error );
			} );
	};

	const pauseOrResumeUpload = () => {
		if ( ! resumeHandler ) {
			return;
		}

		const resumablerCall = uploadPaused ? 'start' : 'abort';
		resumeHandler[ resumablerCall ]();
		setUploadPaused( ! uploadPaused );
	};

	const cancelUploadingReplaceFile = function () {
		// There is no resume handler when the video comes from the Media Library.
		resumeHandler?.abort();
		libraryUploadController.current?.abort();
		onReplaceCancel();
	};

	/**
	 * Uploading file handler.
	 *
	 * @param {File} media - media file to upload
	 * @return {void}
	 */
	function onSelectVideo( media ) {
		/*
		 * Allow uploading only (the first) one file
		 * @todo: Allow uploading multiple files
		 */
		media = media?.[ 0 ] ? media[ 0 ] : media;

		/*
		 * For some reason, the `instance of File` check doesn't work.
		 * It returns false even when the media is a File.
		 * https://github.com/Automattic/jetpack/issues/28191
		 */
		// const isUploadingFile = media instanceof File;
		const isUploadingFile = media?.name && media?.size && media?.type;

		// - Handle upload by selecting a File
		if ( isUploadingFile ) {
			startUpload( media );
			return;
		}

		// - Handle selection of Media Library VideoPress attachment
		if ( media.videopress_guid ) {
			const videoGuid = Array.isArray( media.videopress_guid )
				? media.videopress_guid[ 0 ] // <- pick the first item when it's an array
				: media.videopress_guid;

			onSelectURL( videoGuid, media?.id );
			return;
		}

		// Handle selection of Media Library regular attachment
		if ( media.id ) {
			// Store the selection so the error screen's Retry can re-dispatch
			// this flow — the library path has no File to hand to startUpload.
			setFile( media );

			// On WordPress.com Simple the videopress/v1 upload routes never
			// reach the REST dispatcher (the public-api router 404s them).
			// The file is already on WordPress.com storage, so promote the
			// attachment in place with a single wpcom/v2 POST instead of
			// probing and walking the chunked upload endpoint.
			if ( isSimpleSite() ) {
				setUploadingProgress( 1, 1 );
				setIsUploadingInProgress( true );
				promoteOnSimple( media.id, 'block_editor' )
					.then( ( { guid, mediaId } ) => {
						setUploadedVideoData( { guid, id: mediaId, src: media.url } );
					} )
					.catch( error => {
						setUploadErrorDataState( {
							data: { message: error?.message },
						} );
					} );
				return;
			}

			const path = `videopress/v1/upload/${ media.id }`;

			setIsVerifyingLocalMedia( true );

			apiFetch( { path, method: 'GET' } )
				.then( result => {
					setIsVerifyingLocalMedia( false );

					if ( 'new' === result.status || 'resume' === result.status ) {
						setFile( media );
						// The server still has to send the file to VideoPress, chunk by chunk.
						setUploadingProgress( result.bytes_uploaded || 0, result.file_size );
						setIsUploadingInProgress( true );
						startUploadFromLibrary( media.id );
					} else if ( 'uploaded' === result.status ) {
						onSelectURL( result.uploaded_video_guid );
					} else {
						setUploadErrorDataState( {
							data: {
								message: result.message
									? result.message
									: __( 'Error selecting video. Please try again.', 'jetpack-videopress-pkg' ),
							},
						} );
					}
				} )
				.catch( error => {
					setIsVerifyingLocalMedia( false );
					setUploadErrorDataState( {
						data: { message: error.message },
					} );
				} );

			return;
		}

		setUploadErrorDataState( {
			data: {
				message: __(
					'Please select a video from Library or upload a new one',
					'jetpack-videopress-pkg'
				),
			},
		} );
	}

	if ( uploadingError?.code === 'owner_not_connected' ) {
		const connectUserDescription = createInterpolateElement(
			__(
				'<connectLink>Connect</connectLink> your site to use the <moreAboutVideoPressLink>VideoPress</moreAboutVideoPressLink> video block.',
				'jetpack-videopress-pkg'
			),
			{
				connectLink: <a href={ uploadingError?.data?.connect_url } rel="noreferrer noopener" />,
				moreAboutVideoPressLink: (
					<Link openInNewTab href={ getRedirectUrl( 'jetpack-videopress' ) } />
				),
			}
		);

		return (
			<PlaceholderWrapper errorMessage={ connectUserDescription }>
				<Button
					key="videopress-connect-user"
					variant="primary"
					href={ uploadingError?.data?.connect_url }
				>
					{ __( 'Connect', 'jetpack-videopress-pkg' ) }
				</Button>
			</PlaceholderWrapper>
		);
	}

	// Showing error if upload fails
	if ( uploadErrorData ) {
		const onCancel = () => {
			setFile( null );
			setUploadingProgress( [] );
			setUploadErrorData( null );
			setIsUploadingInProgress( false );
		};

		const onRetry = () => {
			if ( ! uploadFile ) {
				// Nothing stored to retry (e.g. the failure came from the URL
				// path) — startUpload( null ) would crash reading file.size,
				// so reset back to the picker instead.
				onCancel();
				return;
			}
			// Re-dispatch by shape: a File restarts the resumable upload; a
			// media-library attachment re-runs the library flow (probe/walker,
			// or the one-shot promote on WordPress.com Simple).
			setUploadErrorData( null );
			onSelectVideo( uploadFile );
		};

		return <UploadError onRetry={ onRetry } onCancel={ onCancel } errorData={ uploadErrorData } />;
	}

	// Uploading file to backend
	if ( isUploadingInProgress ) {
		const progress = ( uploadingProgress[ 0 ] / uploadingProgress[ 1 ] ) * 100;
		return (
			<UploadProgress
				attributes={ attributes }
				setAttributes={ setAttributes }
				file={ uploadFile }
				progress={ progress }
				paused={ uploadPaused }
				uploadedVideoData={ uploadedVideoData }
				onPauseOrResume={ pauseOrResumeUpload }
				onReplaceCancel={ cancelUploadingReplaceFile }
				isReplacing={ isReplacing }
				onDone={ handleDoneUpload }
				supportPauseOrResume={ !! resumeHandler }
			/>
		);
	}

	if ( isVerifyingLocalMedia ) {
		return (
			<PlaceholderWrapper disableInstructions>
				<div className="loading-wrapper">
					<Spinner />
					<span>{ __( 'Loading…', 'jetpack-videopress-pkg' ) }</span>
				</div>
			</PlaceholderWrapper>
		);
	}

	if ( ! isActive ) {
		const needsConnectionText = __(
			'Connect your WordPress.com account to enable high-quality, ad-free video.',
			'jetpack-videopress-pkg'
		);

		const needsActivationText = __(
			'Activate the VideoPress module to enable high-quality, ad-free video.',
			'jetpack-videopress-pkg'
		);

		return (
			<PlaceholderWrapper disableInstructions className="disabled">
				<span>{ ! hasSiteConnection ? needsConnectionText : needsActivationText }</span>
			</PlaceholderWrapper>
		);
	}

	// Default view to select file to upload
	return (
		<MediaPlaceholder
			handleUpload={ false }
			className="is-videopress-placeholder"
			icon={ <BlockIcon icon={ VideoPressIcon } /> }
			labels={ {
				// These strings should match the "title" and "description" in ../../block.json.
				title: __( 'VideoPress', 'jetpack-videopress-pkg' ),
				instructions: __(
					'Embed a video from your media library or upload a new one with VideoPress.',
					'jetpack-videopress-pkg'
				),
			} }
			onSelect={ onSelectVideo }
			onSelectURL={ onSelectURL }
			accept="video/*"
			allowedTypes={ VIDEOPRESS_VIDEO_ALLOWED_MEDIA_TYPES }
			value={ attributes }
			notices={ noticeUI }
			onError={ function ( error ) {
				noticeOperations.removeAllNotices();
				noticeOperations.createErrorNotice( error );
			} }
		>
			<RecordVideoButton __next40pxDefaultSize onRecorded={ onSelectVideo } />
		</MediaPlaceholder>
	);
};

export default withNotices( VideoPressUploader );
