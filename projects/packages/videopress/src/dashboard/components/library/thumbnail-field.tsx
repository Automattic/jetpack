import { __, sprintf } from '@wordpress/i18n';
import { Button, Progress, Stack, Text } from '@wordpress/ui';
import { usePosterUrl } from '../../hooks/use-poster-url';
import { useIsVideoUnavailable, useProcessingProgress } from '../../hooks/use-processing-progress';
import { formatDuration } from '../../utils/format';
import { useUploadActions } from './upload-actions-context';
import { getUploadFailureLabel } from './upload-failure-label';
import type { LibraryItem } from '../../types/library';

type Props = { item: LibraryItem };

/**
 * Show upload progress or a poster, with details access for upload drafts and VideoPress videos.
 *
 * @param props      - Component props.
 * @param props.item - The library item rendered by this card.
 * @return The thumbnail element.
 */
export default function ThumbnailField( { item }: Props ) {
	const { promoteLocal, cancelUpload, retryUpload, openVideoDetails } = useUploadActions();
	const { type, upload, durationSeconds, id, guid, title, isPrivate, isProcessing } = item;
	const posterUrl = usePosterUrl( item );

	const failureLabel = getUploadFailureLabel( upload.failureReason );
	const isVideoPressIdle = type === 'videopress' && upload.status === 'idle';
	const processingProgress = useProcessingProgress(
		guid,
		isPrivate,
		isVideoPressIdle && isProcessing
	);
	const isUnavailable = useIsVideoUnavailable( item );

	return (
		<div className="vp-library__thumbnail">
			{ posterUrl ? (
				<img className="vp-library__thumbnail-image" src={ posterUrl } alt={ title } />
			) : null }

			{ isVideoPressIdle && item.conversionFailed ? (
				<Stack
					direction="column"
					gap="xs"
					align="center"
					justify="center"
					className="vp-library__failed"
				>
					<Text>{ __( 'Conversion failed', 'jetpack-videopress-pkg' ) }</Text>
					<Text variant="body-sm">
						{ __( 'Delete this video and upload it again.', 'jetpack-videopress-pkg' ) }
					</Text>
				</Stack>
			) : null }

			{ isUnavailable ? (
				<Stack
					direction="column"
					gap="xs"
					align="center"
					justify="center"
					className="vp-library__failed"
				>
					<Text>{ __( 'Video unavailable', 'jetpack-videopress-pkg' ) }</Text>
					<Text variant="body-sm">
						{ __(
							'WordPress.com doesn’t have this video for your site.',
							'jetpack-videopress-pkg'
						) }
					</Text>
				</Stack>
			) : null }

			{ isVideoPressIdle && isProcessing && ! isUnavailable ? (
				<Stack
					direction="column"
					gap="sm"
					align="center"
					justify="center"
					className="vp-library__processing"
				>
					<Text>
						{ processingProgress !== null
							? sprintf(
									/* translators: %d: transcoding progress percentage */
									__( 'Processing %d%%', 'jetpack-videopress-pkg' ),
									processingProgress
								)
							: __( 'Processing', 'jetpack-videopress-pkg' ) }
					</Text>
					<Progress.Root
						className="vp-library__progress-bar"
						aria-label={ __( 'Processing', 'jetpack-videopress-pkg' ) }
						value={ processingProgress }
					>
						<Progress.Track>
							<Progress.Indicator />
						</Progress.Track>
					</Progress.Root>
				</Stack>
			) : null }

			{ isVideoPressIdle && durationSeconds > 0 ? (
				<span className="vp-library__thumbnail-duration-badge">
					{ formatDuration( durationSeconds ) }
				</span>
			) : null }

			{ isVideoPressIdle || ( id.startsWith( 'upload-' ) && upload.status !== 'failed' ) ? (
				<button
					type="button"
					className="vp-library__open-details"
					onClick={ () => openVideoDetails( id ) }
					aria-label={ sprintf(
						/* translators: %s: video title. */
						__( 'Edit details for %s', 'jetpack-videopress-pkg' ),
						title
					) }
				>
					{ /* Reuses the shared hover-action overlay; revealed on
					     hover/focus by the thumbnail's :hover / :focus-within. The
					     overlay is non-interactive (pointer-events: none) so the
					     whole thumbnail stays a single keyboard-reachable button. */ }
					<span className="vp-library__hover-action">
						<span className="vp-library__hover-action-label">
							{ __( 'Edit details', 'jetpack-videopress-pkg' ) }
						</span>
					</span>
				</button>
			) : null }

			{ type === 'local' && upload.status === 'idle' ? (
				<Stack
					direction="column"
					gap="sm"
					align="center"
					justify="center"
					className="vp-library__placeholder"
				>
					<Text>{ __( 'Local video', 'jetpack-videopress-pkg' ) }</Text>
					<Button variant="outline" size="compact" onClick={ () => promoteLocal( id ) }>
						{ __( 'Upload to VideoPress', 'jetpack-videopress-pkg' ) }
					</Button>
				</Stack>
			) : null }

			{ upload.status === 'uploading' || upload.status === 'promoting' ? (
				<Stack
					direction="column"
					gap="sm"
					align="center"
					justify="center"
					className="vp-library__progress"
				>
					<Text className="vp-library__progress-percent">{ Math.round( upload.progress ) }%</Text>
					<Progress.Root
						className="vp-library__progress-bar"
						aria-label={ __( 'Uploading…', 'jetpack-videopress-pkg' ) }
						value={ upload.progress }
					>
						<Progress.Track>
							<Progress.Indicator />
						</Progress.Track>
					</Progress.Root>
					{ id.startsWith( 'upload-' ) && upload.progress < 100 ? (
						<Button
							className="vp-library__cancel-upload"
							variant="outline"
							size="compact"
							onClick={ () => cancelUpload( id ) }
						>
							{ __( 'Cancel', 'jetpack-videopress-pkg' ) }
						</Button>
					) : null }
				</Stack>
			) : null }

			{ upload.status === 'deleting' ? (
				<Stack
					direction="column"
					gap="sm"
					align="center"
					justify="center"
					className="vp-library__progress"
				>
					<Text>{ __( 'Deleting…', 'jetpack-videopress-pkg' ) }</Text>
					<Progress.Root
						className="vp-library__progress-bar"
						aria-label={ __( 'Deleting…', 'jetpack-videopress-pkg' ) }
						value={ null }
					>
						<Progress.Track>
							<Progress.Indicator />
						</Progress.Track>
					</Progress.Root>
				</Stack>
			) : null }

			{ upload.status === 'failed' ? (
				<Stack
					direction="column"
					gap="xs"
					align="center"
					justify="center"
					className="vp-library__failed"
				>
					<Text>{ failureLabel.summary }</Text>
					{ /* Own line rather than joined onto the summary: the tile is too
					     narrow for one string, and the Retry button sits below. */ }
					{ failureLabel.cause ? (
						<Text variant="body-sm" className="vp-library__failed-cause">
							{ failureLabel.cause }
						</Text>
					) : null }
					<Button size="compact" onClick={ () => retryUpload( id ) }>
						{ __( 'Retry', 'jetpack-videopress-pkg' ) }
					</Button>
				</Stack>
			) : null }
		</div>
	);
}
