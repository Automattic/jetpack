import { __ } from '@wordpress/i18n';
import DeleteVideoConfirmationModal, {
	getDeleteVideoConfirmationTitle,
} from '../delete-video-confirmation-modal';
import type { VideoDeletionItem } from '../../hooks/use-delete-video';
import type { VideoPrivacyItem } from '../../hooks/use-set-privacy';
import type { LibraryItem, LibraryItemPrivacy } from '../../types/library';
import type { Action } from '@wordpress/dataviews';

type Api = {
	promoteLocal: ( id: string ) => void;
	cancelUpload: ( id: string ) => void;
	retryUpload: ( id: string ) => void;
	deleteItems: ( items: VideoDeletionItem[] ) => void;
	setPrivacy: ( items: VideoPrivacyItem[], privacy: LibraryItemPrivacy ) => void;
	openVideoDetails: ( id: string ) => void;
	manageCaptions: ( item: LibraryItem ) => void;
};

// Server actions require a completed video; upload drafts only support editing and retrying.
const isVideoPressIdle = ( item: LibraryItem ) =>
	item.type === 'videopress' && item.upload.status === 'idle';

const isLocalIdle = ( item: LibraryItem ) => item.type === 'local' && item.upload.status === 'idle';

// Upload rows for files queued or sending bytes. Once every byte is sent the
// server is creating the attachment, so those rows (progress 100) can't be cancelled.
const isCancellableUpload = ( item: LibraryItem ) =>
	item.id.startsWith( 'upload-' ) &&
	item.upload.status === 'uploading' &&
	item.upload.progress < 100;

/**
 * Eligibility for a privacy action: the item must be an idle VideoPress video
 * that does not already have the target privacy. Local items, in-flight videos,
 * and videos already at the requested setting are filtered out, so a mixed bulk
 * selection only touches the rows that actually need to change.
 *
 * @param target - The privacy value the action would apply.
 * @return An `isEligible` predicate for the DataViews action.
 */
const isPrivacyChangeEligible = ( target: LibraryItemPrivacy ) => ( item: LibraryItem ) =>
	isVideoPressIdle( item ) && item.privacy !== target;

// The privacy actions differ only by target value, label, and id suffix, so
// build them from one descriptor to keep them in lockstep. The id suffix is
// kept separate because `site-default` ships under the shorter `set-privacy-site`.
const PRIVACY_ACTIONS: { idSuffix: string; label: string; privacy: LibraryItemPrivacy }[] = [
	{ idSuffix: 'public', label: __( 'Make public', 'jetpack-videopress-pkg' ), privacy: 'public' },
	{
		idSuffix: 'private',
		label: __( 'Make private', 'jetpack-videopress-pkg' ),
		privacy: 'private',
	},
	{
		idSuffix: 'site',
		label: __( 'Reset to site default', 'jetpack-videopress-pkg' ),
		privacy: 'site-default',
	},
];

/**
 * Build the DataViews actions array for the Library tab. Eligibility predicates
 * gate per-row availability based on `item.type` and `item.upload.status`. The
 * Delete, privacy, and Upload to VideoPress actions set `supportsBulk: true`
 * and use `isEligible` to filter out items that can't accept the change
 * (in-flight videos, videos already at the target privacy, non-local items for
 * the promote). DataViews silently skips ineligible items, so a mixed selection
 * only applies to the rows that qualify. Rows with a delete already in flight
 * are ineligible for every action so a slow delete can't be double-fired or
 * raced by an edit.
 *
 * Invariant: every idle row — local or VideoPress — must satisfy at least one
 * `supportsBulk` action's `isEligible`. DataViews disables an item's selection
 * checkbox when no bulk action applies to it, so a row type with zero
 * bulk-capable actions silently becomes unselectable in both layouts (the bug
 * behind JETPACK-2032, where local rows only had single-item actions).
 *
 * @param api - Hook mutators forwarded into the action callbacks.
 * @return The actions array for `<DataViews>`.
 */
export function buildLibraryActions( api: Api ): Action< LibraryItem >[] {
	return [
		{
			id: 'edit-details',
			label: __( 'Edit details', 'jetpack-videopress-pkg' ),
			isPrimary: true,
			supportsBulk: false,
			isEligible: item => item.id.startsWith( 'upload-' ) || isVideoPressIdle( item ),
			callback: items => {
				const [ item ] = items;
				if ( item ) {
					api.openVideoDetails( item.id );
				}
			},
		},
		{
			id: 'manage-captions',
			label: __( 'Manage subtitles', 'jetpack-videopress-pkg' ),
			supportsBulk: false,
			isEligible: isVideoPressIdle,
			callback: items => {
				const [ item ] = items;
				if ( item ) {
					api.manageCaptions( item );
				}
			},
		},
		...PRIVACY_ACTIONS.map( ( { idSuffix, label, privacy } ) => ( {
			id: `set-privacy-${ idSuffix }`,
			label,
			supportsBulk: true,
			isEligible: isPrivacyChangeEligible( privacy ),
			callback: ( items: LibraryItem[] ) => {
				api.setPrivacy(
					items.map( ( { id, type, privacy: from } ) => ( { id, type, privacy: from } ) ),
					privacy
				);
			},
		} ) ),
		{
			id: 'delete',
			label: __( 'Delete', 'jetpack-videopress-pkg' ),
			supportsBulk: true,
			// Local rows are deletable too: the pipeline is a plain core
			// DELETE /wp/v2/media/{id}?force=true either way, with nothing
			// VideoPress-specific about it.
			isEligible: item => isVideoPressIdle( item ) || isLocalIdle( item ),
			modalHeader: ( items: LibraryItem[] ) => getDeleteVideoConfirmationTitle( items.length ),
			RenderModal: ( { items, closeModal } ) => (
				<DeleteVideoConfirmationModal
					onCancel={ () => closeModal?.() }
					onConfirm={ () => {
						api.deleteItems( items.map( ( { id, type } ) => ( { id, type } ) ) );
						closeModal?.();
					} }
				/>
			),
		},
		{
			id: 'upload-to-vp',
			label: __( 'Upload to VideoPress', 'jetpack-videopress-pkg' ),
			// Not primary: both layouts show an always-visible button for it instead.
			supportsBulk: true,
			// On WordPress.com Simple the promote mutation routes through
			// wpcom/v2/videopress/promote (in-process — the file is already on
			// WordPress.com storage); elsewhere it walks /videopress/v1/upload/{id}.
			// Allowlist on 'idle' (matching the design note at the top of this
			// file) so a row whose promote is already in flight — overlaid as
			// 'promoting' — can't double-fire it.
			isEligible: isLocalIdle,
			// Fan out per item: promoteLocal owns per-id in-flight state (a
			// re-entrant id is a no-op) and each promote settles independently
			// with its own notice and row overlay.
			callback: items => {
				items.forEach( item => api.promoteLocal( item.id ) );
			},
		},
		{
			id: 'cancel-upload',
			label: __( 'Cancel upload', 'jetpack-videopress-pkg' ),
			supportsBulk: true,
			isEligible: isCancellableUpload,
			callback: items => {
				items.forEach( item => api.cancelUpload( item.id ) );
			},
		},
		{
			id: 'retry-upload',
			label: __( 'Retry', 'jetpack-videopress-pkg' ),
			isPrimary: true,
			supportsBulk: false,
			isEligible: item => item.upload.status === 'failed',
			callback: items => {
				const [ item ] = items;
				if ( item ) {
					api.retryUpload( item.id );
				}
			},
		},
	];
}
