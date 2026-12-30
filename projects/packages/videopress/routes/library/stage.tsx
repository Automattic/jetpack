import useConnectionErrorNotice from '@automattic/jetpack-connection/use-connection-error-notice';
import { DropZone } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { DataViews } from '@wordpress/dataviews';
import { useCallback, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { useNavigate } from '@wordpress/route';
import { Button, Card, Tooltip } from '@wordpress/ui';
import CaptionManagerModal from '../../src/client/components/caption-manager-modal/lazy';
import RecordVideoButton from '../../src/client/components/video-recording';
import DashboardLayout from '../../src/dashboard/components/dashboard-layout';
import DataViewsContent from '../../src/dashboard/components/dataviews-toolbar';
import FetchErrorNotice from '../../src/dashboard/components/fetch-error-notice';
import FreeTierNotice, {
	FREE_TIER_AT_LIMIT_MESSAGE,
} from '../../src/dashboard/components/free-tier-notice';
import { VIDEOPRESS_NOT_ON_PLAN_MESSAGE } from '../../src/dashboard/components/free-tier-notice/constants';
import InterruptedUploads from '../../src/dashboard/components/interrupted-uploads';
import { buildLibraryActions } from '../../src/dashboard/components/library/actions';
import { libraryFields } from '../../src/dashboard/components/library/fields';
import { UploadActionsProvider } from '../../src/dashboard/components/library/upload-actions-context';
import QueryClientWrapper from '../../src/dashboard/components/query-client-wrapper';
import UploadDropzone from '../../src/dashboard/components/upload-dropzone';
import {
	DeleteVideosError,
	useDeleteVideo,
	type VideoDeletionItem,
} from '../../src/dashboard/hooks/use-delete-video';
import { useFreeTier } from '../../src/dashboard/hooks/use-free-tier';
import { isWholeLibraryView, useLibrary } from '../../src/dashboard/hooks/use-library';
import { useLibraryInteractions } from '../../src/dashboard/hooks/use-library-interactions';
import { usePersistedView } from '../../src/dashboard/hooks/use-persisted-view';
import { useSetPrivacy } from '../../src/dashboard/hooks/use-set-privacy';
import { useUpload } from '../../src/dashboard/hooks/use-upload';
import { useUploadFromLibrary } from '../../src/dashboard/hooks/use-upload-from-library';
import { useUploadIntake } from '../../src/dashboard/hooks/use-upload-intake';
import { useVideoPressUpgrade } from '../../src/dashboard/hooks/use-videopress-upgrade';
import {
	recordUploadRefusal,
	type UploadRefusal,
} from '../../src/dashboard/utils/upload-refusal-analytics';
import { uploadToLibraryItem } from '../../src/dashboard/utils/upload-to-library-item';
import { createPromoteLocal } from './promote-local';
import { classifyUploadFailure } from './upload-failure';
import './style.scss';
import type { VideoPrivacyItem } from '../../src/dashboard/hooks/use-set-privacy';
import type { LibraryItem, LibraryItemPrivacy } from '../../src/dashboard/types/library';
import type { SupportedLayouts, View } from '@wordpress/dataviews';
import type { ChangeEvent } from 'react';

const PRIVACY_LABELS: Record< LibraryItemPrivacy, string > = {
	public: __( 'Public', 'jetpack-videopress-pkg' ),
	private: __( 'Private', 'jetpack-videopress-pkg' ),
	'site-default': __( 'Site default', 'jetpack-videopress-pkg' ),
};

// Grid tiles already lead with the thumbnail + title; the filename
// below repeats information the title implies and clutters the tile.
// Keep it hidden by default — users who want it can still toggle it
// on via the DataViews field-visibility control. The orientation
// indicator is icon-only, so it earns its spot on the tile.
const GRID_VISIBLE_FIELDS: string[] = [ 'orientation' ];
// `fileSize` is intentionally omitted: it's only populated for local
// (non-VideoPress) uploads today, so it's blank for most rows. Users
// who want the column can still toggle it on via the DataViews column-
// visibility control.
const TABLE_VISIBLE_FIELDS = [ 'filename', 'duration', 'orientation', 'uploadDate', 'privacy' ];

const defaultLayouts = {
	grid: { layout: { previewSize: 220, density: 'comfortable', aspectRatio: '16/9' } },
	table: { layout: { density: 'balanced', aspectRatio: '16/9' } },
} satisfies SupportedLayouts;

const DEFAULT_VIEW: View = {
	type: 'grid',
	page: 1,
	perPage: 12,
	titleField: 'title',
	mediaField: 'thumbnail',
	fields: GRID_VISIBLE_FIELDS,
	layout: defaultLayouts.grid.layout,
	sort: { field: 'uploadDate', direction: 'desc' },
	filters: [],
	search: '',
};

// The whole library, unfiltered — `paginationInfo` on a filtered or searched
// view is scoped to it, so it cannot answer "is there anything at all". A
// perPage=1 read keeps it cheap, and the shape is stable so the query caches
// across screens.
const TOTAL_COUNT_VIEW: View = {
	type: 'table',
	page: 1,
	perPage: 1,
	fields: [],
	filters: [],
	search: '',
	sort: { field: 'date', direction: 'desc' },
};

const StageInner = () => {
	const [ initialView, persistView ] = usePersistedView( DEFAULT_VIEW, defaultLayouts );
	const [ view, setView ] = useState< View >( initialView );
	useLibraryInteractions( view );
	const [ selection, setSelection ] = useState< string[] >( [] );
	const [ captionVideo, setCaptionVideo ] = useState< LibraryItem | null >( null );
	// Local IDs currently being promoted from local-storage to VideoPress,
	// mapped to the last upload percentage (0–100) reported by the chunked
	// upload-from-library endpoint, so their rows can show the same live
	// progress as a regular upload.
	const [ promotingProgress, setPromotingProgress ] = useState< Map< string, number > >(
		() => new Map()
	);
	// IDs currently being deleted. Same overlay technique as promotingProgress:
	// rows get a "Deleting…" state (thumbnail overlay in grid, title pill in
	// table) until the post-delete refetch removes them from the listing.
	const [ deletingIds, setDeletingIds ] = useState< Set< string > >( () => new Set() );

	const { uploadQueue, cancelUpload, retryUpload } = useUpload();
	// Every byte is sent but the server is still creating the attachment, which
	// a poll would list half-made; the upload's response triggers the refetch.
	const isFinalizingUpload = uploadQueue.some( u => u.status === 'uploading' && u.progress >= 1 );
	const {
		items,
		isLoading,
		isPlaceholderData,
		paginationInfo,
		isError,
		error: libraryError,
		refetch,
	} = useLibrary( view, { poll: ! isFinalizingUpload } );
	// Read the store's existing errors so a failed row can name the cause; the
	// notice this dashboard already renders carries the diagnosis and the
	// reconnect button, so the row only has to point at it.
	const { hasConnectionError } = useConnectionErrorNotice();
	// An unfiltered listing already carries the library total, so only a narrowed view needs the count request.
	const listCountsLibrary = isWholeLibraryView( view );
	const totalQuery = useLibrary( TOTAL_COUNT_VIEW, { poll: false, enabled: ! listCountsLibrary } );
	const libraryTotal = listCountsLibrary
		? paginationInfo.totalItems
		: totalQuery.paginationInfo.totalItems;
	// A placeholder still holds the previous view's total.
	const isTotalLoading = listCountsLibrary ? isLoading || isPlaceholderData : totalQuery.isLoading;
	const isTotalError = listCountsLibrary ? isError : totalQuery.isError;
	const { mutateAsync: deleteVideo } = useDeleteVideo();
	const { mutateAsync: setPrivacyAsync } = useSetPrivacy();
	const { mutateAsync: uploadFromLibrary } = useUploadFromLibrary();
	const { isAtLimit, isIneligible, isFree, isUnlimited, limit, videoCount, videoCountKnown } =
		useFreeTier();
	// Refused either at the free limit or because the plan has no VideoPress.
	const isBlocked = isAtLimit || isIneligible;
	// Ineligible sites have no free allowance, so they get the plan copy, not the limit.
	const blockedMessage = isIneligible ? VIDEOPRESS_NOT_ON_PLAN_MESSAGE : FREE_TIER_AT_LIMIT_MESSAGE;
	// Several files at once, unless the plan hosts a single video. The free tier
	// hosts `limit` videos, and the upload intake keeps a selection to the slots
	// left, so a larger pick ends in one skipped-files notice, not a failure.
	const allowsSeveralFiles = ! isFree || isUnlimited || limit > 1;
	const runUpgrade = useVideoPressUpgrade( 'library_at_limit' );

	const onChangeView = useCallback(
		( next: View ) => {
			setView( current => {
				const resolved =
					next.type === current.type
						? next
						: {
								...next,
								fields: next.type === 'table' ? TABLE_VISIBLE_FIELDS : GRID_VISIBLE_FIELDS,
							};
				persistView( resolved );
				return resolved;
			} );
		},
		[ persistView ]
	);

	const filePickerRef = useRef< HTMLInputElement >( null );
	const onClickHeaderUpload = useCallback( () => {
		if ( isBlocked ) {
			return;
		}
		filePickerRef.current?.click();
	}, [ isBlocked ] );

	const navigate = useNavigate();

	const openVideoDetails = useCallback(
		( id: string ) => {
			navigate( { href: `/video/${ id }` } );
		},
		[ navigate ]
	);

	const { createSuccessNotice, createErrorNotice, createInfoNotice } = useDispatch( noticesStore );

	// Shared multi-file entry point for the DropZone, the header "Upload
	// video" file picker, and (via the same hook) the welcome modal's CTA.
	// Enforces the free-tier cap up front so no path can sneak past the limit
	// the picker button guards.
	const onUploadsStarted = useCallback(
		( ids: string[] ) => {
			if ( ids.length === 1 ) {
				openVideoDetails( ids[ 0 ] );
			}
		},
		[ openVideoDetails ]
	);
	const handleFilesSelected = useUploadIntake( 'library_intake', onUploadsStarted );
	const onUploadRefused = useCallback( ( refusal: UploadRefusal ) => {
		recordUploadRefusal( 'library_dropzone', refusal );
	}, [] );

	const onFilePicked = useCallback(
		( event: ChangeEvent< HTMLInputElement > ) => {
			const files = Array.from( event.target.files ?? [] );
			if ( files.length > 0 ) {
				handleFilesSelected( files );
			}
			event.target.value = '';
		},
		[ handleFilesSelected ]
	);

	// The factory owns the in-flight progress map (re-entry guard + overlay
	// snapshots, chunk progress folded in) and reacts via the mutateAsync
	// promise; see promote-local.ts for why.
	// Deliberately created ONCE per stage instance: the in-flight map lives
	// in this closure, so a fresh factory would forget mid-promote rows.
	// Captured deps are stable (useDispatch notice creators, mutateAsync,
	// state setters).
	const [ promoteLocal ] = useState( () =>
		createPromoteLocal( {
			promote: uploadFromLibrary,
			createSuccessNotice,
			createErrorNotice,
			onPromotingChange: setPromotingProgress,
		} )
	);

	const actions = useMemo(
		() =>
			buildLibraryActions( {
				promoteLocal,
				cancelUpload,
				retryUpload,
				openVideoDetails,
				manageCaptions: ( item: LibraryItem ) => {
					setCaptionVideo( item );
				},
				deleteItems: async ( deletionItems: VideoDeletionItem[] ) => {
					const ids = deletionItems.map( item => item.id );
					setDeletingIds( prev => new Set( [ ...prev, ...ids ] ) );
					// The row overlay/pill is purely visual; this notice is what
					// announces the in-flight state to screen readers. Per-batch id
					// (rows mid-delete are ineligible for another delete, so the
					// first id can't repeat across concurrent batches) lets the
					// settle notices below replace it in place rather than stack.
					const noticeId = `vp-library-deleting-${ ids[ 0 ] }-${ ids.length }`;
					createInfoNotice(
						sprintf(
							/* translators: %d: number of videos being deleted. */
							_n(
								'Deleting %d video…',
								'Deleting %d videos…',
								ids.length,
								'jetpack-videopress-pkg'
							),
							ids.length
						),
						{ id: noticeId, explicitDismiss: true, type: 'snackbar' }
					);
					// React via the mutateAsync promise, not mutate-level callbacks:
					// those are dropped if another delete starts while this one is in
					// flight (TanStack detaches the observer), which would strand
					// rows in the "Deleting…" state. The promise settles only after
					// the hook's awaited library refetch, so the cleanup below can't
					// flash rows back to their normal state ahead of their removal
					// from the listing.
					let failedIds = new Set< string >();
					try {
						await deleteVideo( deletionItems );
						createSuccessNotice(
							sprintf(
								/* translators: %d: number of deleted videos. */
								_n(
									'%d video deleted.',
									'%d videos deleted.',
									ids.length,
									'jetpack-videopress-pkg'
								),
								ids.length
							),
							{ id: noticeId, type: 'snackbar' }
						);
					} catch ( error ) {
						// Unknown error shape → assume nothing was deleted.
						failedIds =
							error instanceof DeleteVideosError
								? new Set( error.failedIds.map( String ) )
								: new Set( ids );
						createErrorNotice(
							sprintf(
								/* translators: %d: number of videos that could not be deleted. */
								_n(
									'Failed to delete %d video.',
									'Failed to delete %d videos.',
									failedIds.size,
									'jetpack-videopress-pkg'
								),
								failedIds.size
							),
							{ id: noticeId, type: 'snackbar' }
						);
					}
					setDeletingIds( prev => {
						const next = new Set( prev );
						ids.forEach( id => next.delete( id ) );
						return next;
					} );
					// Prune rows that are now gone from the DataViews selection so
					// the bulk-actions toolbar doesn't keep counting them. On partial
					// failure the failed rows survive and stay selected.
					const requested = new Set( ids );
					setSelection( prev => prev.filter( id => ! requested.has( id ) || failedIds.has( id ) ) );
				},
				setPrivacy: ( privacyItems: VideoPrivacyItem[], privacy: LibraryItemPrivacy ) => {
					// Batch through useSetPrivacy: each id is POSTed individually so one
					// failure doesn't abort the rest, and the result reports which ids
					// succeeded vs. failed so we can surface an accurate notice.
					setPrivacyAsync( { items: privacyItems, privacy } )
						.then( ( { succeeded, failed } ) => {
							if ( failed.length === 0 ) {
								createSuccessNotice(
									sprintf(
										/* translators: 1: number of videos updated. 2: new privacy label, e.g. "Public". */
										_n(
											'%1$d video set to %2$s.',
											'%1$d videos set to %2$s.',
											succeeded.length,
											'jetpack-videopress-pkg'
										),
										succeeded.length,
										PRIVACY_LABELS[ privacy ]
									),
									{ type: 'snackbar' }
								);
								return;
							}

							if ( succeeded.length === 0 ) {
								createErrorNotice(
									_n(
										'Failed to update privacy.',
										'Failed to update privacy for the selected videos.',
										failed.length,
										'jetpack-videopress-pkg'
									),
									{ type: 'snackbar' }
								);
								return;
							}

							createErrorNotice(
								sprintf(
									/* translators: 1: number of videos updated. 2: number of videos that could not be updated. */
									__(
										'Privacy updated for %1$d video; %2$d could not be updated.',
										'jetpack-videopress-pkg'
									),
									succeeded.length,
									failed.length
								),
								{ type: 'snackbar' }
							);
						} )
						.catch( () => {
							createErrorNotice( __( 'Failed to update privacy.', 'jetpack-videopress-pkg' ), {
								type: 'snackbar',
							} );
						} );
				},
			} ),
		[
			promoteLocal,
			cancelUpload,
			retryUpload,
			deleteVideo,
			setPrivacyAsync,
			openVideoDetails,
			createSuccessNotice,
			createErrorNotice,
			createInfoNotice,
		]
	);

	// Splice in-flight uploads at the top of the listing so the user sees
	// their upload immediately, before the next server refetch.
	const renderedItems = useMemo< LibraryItem[] >( () => {
		const listedIds = new Set( items.map( item => item.id ) );
		const inFlight: LibraryItem[] = uploadQueue
			// A finished upload keeps its row until the listing has the attachment.
			.filter(
				u =>
					! ( u.mediaId && listedIds.has( u.mediaId ) && ! u.detailsError && ! u.isSavingDetails )
			)
			.map( u => {
				const item = uploadToLibraryItem( u );
				if ( u.status === 'failed' ) {
					item.upload.failureReason = classifyUploadFailure( u, hasConnectionError );
				}
				return item;
			} );
		// Overlay an in-flight state on items currently being promoted from
		// local-storage to VideoPress or being deleted, so the title-cell
		// pill and the thumbnail overlay reflect the operation without
		// needing a parallel signal at every render site.
		const retainedIds = new Set(
			uploadQueue.filter( u => u.detailsError || u.isSavingDetails ).map( u => u.mediaId )
		);
		const overlaid = items
			.filter( item => ! retainedIds.has( item.id ) )
			.map( item => {
				const promoting = promotingProgress.get( item.id );
				if ( promoting !== undefined ) {
					return { ...item, upload: { status: 'promoting' as const, progress: promoting } };
				}
				if ( deletingIds.has( item.id ) ) {
					return { ...item, upload: { status: 'deleting' as const, progress: 0 } };
				}
				return item;
			} );
		return [ ...inFlight, ...overlaid ];
	}, [ uploadQueue, items, promotingProgress, deletingIds, hasConnectionError ] );

	const getItemId = useCallback( ( item: LibraryItem ) => item.id, [] );

	const renderDataViews = () => (
		<DataViews< LibraryItem >
			data={ renderedItems }
			fields={ libraryFields }
			actions={ actions }
			view={ view }
			onChangeView={ onChangeView }
			selection={ selection }
			onChangeSelection={ setSelection }
			getItemId={ getItemId }
			paginationInfo={ paginationInfo }
			isLoading={ isLoading || ( isTotalLoading && renderedItems.length === 0 ) }
			defaultLayouts={ defaultLayouts }
		>
			<DataViewsContent
				view={ view }
				onChangeView={ onChangeView }
				defaultLayouts={ defaultLayouts }
			/>
		</DataViews>
	);

	// The hook defaults its count to zero; only settled, successful reads confirm an empty library.
	const showsEmptyDropzone =
		! isLoading &&
		! isTotalLoading &&
		! isError &&
		! isTotalError &&
		items.length === 0 &&
		uploadQueue.length === 0 &&
		libraryTotal === 0;

	const renderViewport = () => {
		// A failed listing request would otherwise render as DataViews'
		// "No results" — indistinguishable from an empty library. Surface
		// the error explicitly with a Retry that refetches. Only when the
		// QUERY has nothing valid to show: a failed *background* refresh
		// keeps its cached rows (grid stays, self-heals on the next
		// poll), while a failed view change / first load leaves data
		// undefined (react-query drops keepPreviousData placeholders on
		// error), so it lands here. Deliberately `items`, not
		// `renderedItems` — the latter splices in in-flight upload rows,
		// which must not mask a failed listing.
		if ( isError && items.length === 0 ) {
			return (
				<FetchErrorNotice
					className="vp-library__error"
					message={ __( 'We couldn’t load your video library.', 'jetpack-videopress-pkg' ) }
					error={ libraryError }
					onRetry={ () => void refetch() }
				/>
			);
		}

		// An empty library gets an upload dropzone instead of DataViews'
		// "No results" — a first-video invitation rather than a failed
		// search. Dropping or picking files lands in the same
		// `handleFilesSelected` pipeline as the page-wide DropZone (and the
		// header's Upload button, once the listing shows), so the listing
		// (with its spliced in-flight rows) takes over the moment anything
		// enters the queue.
		if ( showsEmptyDropzone ) {
			return (
				<div className="vp-library__empty-state">
					<Card.Root className="vp-library__empty-card">
						<Card.Header>
							<Card.Title render={ <h2 /> }>
								{ __( 'Upload your first video', 'jetpack-videopress-pkg' ) }
							</Card.Title>
						</Card.Header>
						<Card.Content>
							<UploadDropzone
								onFiles={ handleFilesSelected }
								onRefused={ onUploadRefused }
								disabled={ isBlocked }
								allowMultiple={ allowsSeveralFiles }
								onUpgrade={ runUpgrade }
								blockedMessage={ blockedMessage }
							/>
						</Card.Content>
					</Card.Root>
				</div>
			);
		}

		// DataViews owns loading and filtered results, including "No results".
		return renderDataViews();
	};

	const onCaptionTracksChange = useCallback( () => {
		void refetch();
	}, [ refetch ] );

	return (
		<DashboardLayout
			activeTab="library"
			hideFooter
			actions={
				showsEmptyDropzone ? undefined : (
					<>
						<input
							ref={ filePickerRef }
							aria-label={ __( 'Choose videos', 'jetpack-videopress-pkg' ) }
							type="file"
							accept="video/*"
							// See `allowsSeveralFiles`: bulk selection unless the plan
							// hosts a single video.
							multiple={ allowsSeveralFiles }
							style={ { display: 'none' } }
							onChange={ onFilePicked }
						/>
						<Tooltip.Root>
							<Tooltip.Trigger
								render={
									<Button
										className="vp-library__upload-button"
										size="compact"
										onClick={ onClickHeaderUpload }
										aria-disabled={ isBlocked }
									/>
								}
							>
								{ __( 'Upload video', 'jetpack-videopress-pkg' ) }
							</Tooltip.Trigger>
							<Tooltip.Popup>
								{ isBlocked
									? blockedMessage
									: __( 'Upload a new video', 'jetpack-videopress-pkg' ) }
							</Tooltip.Popup>
						</Tooltip.Root>
						<RecordVideoButton
							size="compact"
							onRecorded={ file => handleFilesSelected( [ file ] ) }
							disabled={ isBlocked }
						/>
					</>
				)
			}
		>
			{ isBlocked && (
				<div className="vp-library__notice">
					<FreeTierNotice
						location="library_at_limit"
						message={ blockedMessage }
						videoCount={ videoCountKnown ? videoCount : undefined }
					/>
				</div>
			) }
			{ ! isBlocked && (
				<InterruptedUploads
					activeFiles={ uploadQueue.map( upload => upload.file ) }
					onResume={ file => handleFilesSelected( [ file ] ) }
				/>
			) }
			<UploadActionsProvider
				value={ { promoteLocal, cancelUpload, retryUpload, openVideoDetails } }
			>
				<div className={ `vp-library__viewport vp-library__viewport--${ view.type }` }>
					<DropZone
						label={ __( 'Drop videos to upload', 'jetpack-videopress-pkg' ) }
						onFilesDrop={ handleFilesSelected }
					/>
					{ renderViewport() }
				</div>
			</UploadActionsProvider>
			{ captionVideo && (
				<CaptionManagerModal
					isOpen={ !! captionVideo }
					guid={ captionVideo.guid }
					title={ captionVideo.title }
					poster={ captionVideo.thumbnailUrl }
					isPrivate={ captionVideo.isPrivate }
					tracks={ captionVideo.tracks }
					onClose={ () => setCaptionVideo( null ) }
					onTracksChange={ onCaptionTracksChange }
				/>
			) }
		</DashboardLayout>
	);
};

const Stage = () => (
	<QueryClientWrapper route="library">
		<StageInner />
	</QueryClientWrapper>
);

export { Stage as stage };
