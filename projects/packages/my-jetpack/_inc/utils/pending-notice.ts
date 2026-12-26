import { useDispatch } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { useEffect } from 'react';

/**
 * Helpers to carry a notice across a page reload.
 *
 * Some product toggles reload the page so server-rendered UI (e.g. the wp-admin
 * sidebar) reflects the change. A client-side notice wouldn't survive that reload,
 * so we stash it in sessionStorage and replay it on the next page load.
 */

const PENDING_SUCCESS_KEY = 'myJetpackPendingSuccessNotice';
const PENDING_INFO_KEY = 'myJetpackPendingInfoNotice';

/**
 * Store a notice to be shown after the next page load.
 *
 * @param {string} key     - The notice's storage key.
 * @param {string} message - The notice message.
 */
function setPending( key: string, message: string ): void {
	try {
		window.sessionStorage?.setItem( key, message );
	} catch {
		// sessionStorage may be unavailable; the notice is non-critical.
	}
}

/**
 * Store a success notice to be shown after the next page load.
 *
 * @param {string} message - The notice message.
 */
export function setPendingSuccessNotice( message: string ): void {
	setPending( PENDING_SUCCESS_KEY, message );
}

/**
 * Store an info notice to be shown after the next page load.
 *
 * @param {string} message - The notice message.
 */
export function setPendingInfoNotice( message: string ): void {
	setPending( PENDING_INFO_KEY, message );
}

/**
 * Read and clear any pending success notice.
 *
 * @return {string | null} The stored message, or null if none.
 */
export function consumePendingSuccessNotice(): string | null {
	return consumePending( PENDING_SUCCESS_KEY );
}

/**
 * Read and clear a pending notice.
 *
 * @param {string} key - The notice's storage key.
 * @return {string | null} The stored message, or null if none.
 */
function consumePending( key: string ): string | null {
	try {
		const message = window.sessionStorage?.getItem( key ) ?? null;
		if ( message ) {
			window.sessionStorage.removeItem( key );
		}
		return message;
	} catch {
		/* istanbul ignore next -- sessionStorage may be unavailable (e.g. private mode). */
		return null;
	}
}

/**
 * On mount, replays any notice persisted before a page reload.
 */
export function useReplayPendingNotice(): void {
	const { createInfoNotice, createSuccessNotice } = useDispatch( noticesStore );

	// Consume the stored notice exactly once on mount. It must not re-run on later
	// re-renders (e.g. a product refetch), or it would consume the notice on the page
	// that set it — before the reload — so it would never reach the freshly-loaded page.
	useEffect( () => {
		const message = consumePendingSuccessNotice();
		if ( message ) {
			createSuccessNotice( message, { type: 'snackbar' } );
		}
		const info = consumePending( PENDING_INFO_KEY );
		if ( info ) {
			createInfoNotice( info, { type: 'snackbar' } );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- run once on mount.
	}, [] );
}
