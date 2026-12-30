/**
 * External dependencies
 */
import { useInstanceId } from '@wordpress/compose';
import { dispatch, useDispatch } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useEffect } from '@wordpress/element';
import { addFilter, removeFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

export const UPLOAD_IN_PROGRESS_NOTICE_ID = 'videopress-upload-in-progress';

// Notice id core uses for save results, including the failure caused by our pre-save filter.
const EDITOR_SAVE_NOTICE_ID = 'editor-save';

const PRE_SAVE_FILTER_NAMESPACE = 'jetpack/videopress/block-save-while-uploading';

// Core buttons that save or publish the post. Post saving lock disables them, which
// swallows the click, so we listen for it ourselves to explain why nothing happened.
// Which ones it disables depends on the WordPress version: "Save draft" is disabled in
// recent versions, while older ones still save, and blockManualSave() explains that case.
const SAVE_BUTTON_SELECTOR =
	'.editor-post-publish-button, .editor-post-publish-panel__toggle, .editor-post-save-draft';

const getUploadInProgressMessage = () =>
	__( 'Finish your video upload to save or publish this post.', 'jetpack-videopress-pkg' );

// Locks held by uploader instances. Save attempts are watched until the last one is released.
const activeLocks = new Set();

// Whether our pre-save filter aborted a save, leaving core's failure notice on screen.
let hasBlockedSave = false;

/**
 * Shows the notice that explains why the post can't be saved yet.
 */
function showUploadInProgressNotice() {
	dispatch( noticesStore ).createWarningNotice( getUploadInProgressMessage(), {
		id: UPLOAD_IN_PROGRESS_NOTICE_ID,
		isDismissible: false,
	} );
}

/**
 * Shows the notice when a disabled save or publish button is clicked. Enabled ones
 * still work, so a click on them needs no explanation.
 *
 * @param {MouseEvent} event - The click event.
 */
function onClick( event ) {
	const button = event.target?.closest?.( SAVE_BUTTON_SELECTOR );
	if ( button?.getAttribute( 'aria-disabled' ) === 'true' ) {
		showUploadInProgressNotice();
	}
}

/**
 * Shows the notice when the save shortcut (Cmd/Ctrl+S) is pressed.
 *
 * Keydown events from the iframed editor canvas are re-dispatched on the parent
 * document, so a single listener covers both.
 *
 * @param {KeyboardEvent} event - The keydown event.
 */
function onKeyDown( event ) {
	if (
		( event.metaKey || event.ctrlKey ) &&
		! event.altKey &&
		! event.shiftKey &&
		event.key?.toLowerCase() === 's'
	) {
		showUploadInProgressNotice();
	}
}

/**
 * Aborts manual saves. Post saving lock only disables the publish button and the
 * save shortcut: "Save draft" still saves, which would store the block without its video.
 * Autosaves are left alone; they are locked separately, and previews rely on them.
 *
 * @param {object} edits   - The edits about to be saved.
 * @param {object} options - Save options.
 * @return {object} The unchanged edits, for autosaves.
 */
function blockManualSave( edits, options ) {
	if ( options?.isAutosave ) {
		return edits;
	}

	hasBlockedSave = true;
	// Core aborts the save and shows this message in its failure notice.
	throw new Error( getUploadInProgressMessage() );
}

/**
 * Starts reacting to save attempts.
 */
function watchSaveAttempts() {
	document.addEventListener( 'click', onClick, true );
	document.addEventListener( 'keydown', onKeyDown, true );
	addFilter( 'editor.preSavePost', PRE_SAVE_FILTER_NAMESPACE, blockManualSave );
}

/**
 * Stops reacting to save attempts and clears the notices they left.
 */
function unwatchSaveAttempts() {
	document.removeEventListener( 'click', onClick, true );
	document.removeEventListener( 'keydown', onKeyDown, true );
	removeFilter( 'editor.preSavePost', PRE_SAVE_FILTER_NAMESPACE );

	const { removeNotice } = dispatch( noticesStore );
	removeNotice( UPLOAD_IN_PROGRESS_NOTICE_ID );
	if ( hasBlockedSave ) {
		// Saves were blocked until now, so the last save notice is the one we caused.
		removeNotice( EDITOR_SAVE_NOTICE_ID );
		hasBlockedSave = false;
	}
}

/**
 * Stops the post from being saved, published or autosaved while a video upload is
 * in flight. The block only gets its guid when the upload finishes, so a post saved
 * before then is stored without the video.
 *
 * Nothing is shown while the upload runs: a notice only explains the lock when
 * someone tries to save or publish.
 *
 * @param {boolean} isUploading - Whether this block has an upload in flight.
 */
export default function useLockSavingWhileUploading( isUploading ) {
	const lockName = useInstanceId( useLockSavingWhileUploading, 'videopress-upload' );
	const { lockPostSaving, unlockPostSaving, lockPostAutosaving, unlockPostAutosaving } =
		useDispatch( editorStore ) ?? {};

	useEffect( () => {
		// The editor store is missing outside the post editor (e.g. the widgets screen).
		if ( ! isUploading || ! lockPostSaving ) {
			return;
		}

		lockPostSaving( lockName );
		lockPostAutosaving?.( lockName );
		activeLocks.add( lockName );
		if ( activeLocks.size === 1 ) {
			watchSaveAttempts();
		}

		return () => {
			unlockPostSaving?.( lockName );
			unlockPostAutosaving?.( lockName );
			activeLocks.delete( lockName );
			if ( activeLocks.size === 0 ) {
				unwatchSaveAttempts();
			}
		};
	}, [
		isUploading,
		lockName,
		lockPostSaving,
		unlockPostSaving,
		lockPostAutosaving,
		unlockPostAutosaving,
	] );
}
