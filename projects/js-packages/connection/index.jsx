/*
This program is free software; you can redistribute it and/or
modify it under the terms of the GNU General Public License
as published by the Free Software Foundation; either version 2
of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, see <https://www.gnu.org/licenses/>.
*/

// Ensure that module augmentation is applied
export {} from './declarations.d.ts';

/**
 * Components.
 */
export { default as ConnectScreen } from './components/connect-screen/basic';
export { default as ConnectScreenLayout } from './components/connect-screen/layout';
export { default as ConnectScreenRequiredPlan } from './components/connect-screen/required-plan';
export { default as ConnectButton } from './components/connect-button';
export { default as ConnectionErrorDetails } from './components/connection-error-details';
export * from './components/connection-error-details/types.ts';
export { default as ConnectionErrorNotice } from './components/connection-error-notice';
export { default as ConnectionErrorSupportLink } from './components/connection-error-support-link';
export { ConnectionError, ConnectionErrorView } from './hooks/use-connection-error-notice';
export { default as DisconnectDialog } from './components/disconnect-dialog';
export { default as DisconnectCard } from './components/disconnect-card';
export { default as DisconnectUserDialog } from './components/disconnect-user-dialog';
export { default as useConnection } from './components/use-connection';
export * from './components/identity-crisis';
export { default as ManageConnectionDialog } from './components/manage-connection-dialog';
export { default as TransferConnectionOwnership } from './components/transfer-connection-ownership';
export * from './components/transfer-connection-ownership/types.ts';
export {
	default as ProtectedOwnerConfirmation,
	PROTECTED_OWNER_CLAIMED_BY_OTHER,
} from './components/protected-owner-confirmation';
export { getProtectedOwnerConfirmationCopy } from './components/protected-owner-confirmation/copy.ts';
export * from './components/protected-owner-confirmation/types.ts';
export {
	default as ProtectedOwnerRelease,
	PROTECTED_OWNER_NOT_OWNER,
} from './components/protected-owner-release';
export { getProtectedOwnerReleaseCopy } from './components/protected-owner-release/copy.ts';
export * from './components/protected-owner-release/types.ts';

/**
 * Re-exported so consumers restricted to this package's global — the Connectors card — can
 * render the same consent notice as every other connection surface.
 */
export { TermsOfService } from '@automattic/jetpack-components';

/**
 * Helpers.
 */
export { default as thirdPartyCookiesFallbackHelper } from './helpers/third-party-cookies-fallback';
export { default as getCalypsoOrigin } from './helpers/get-calypso-origin';
export * from './helpers/get-user-connection-url.ts';
export {
	CONNECTION_FROM,
	isStandardEntryPoint,
	isUnifiedConnectionFlow,
} from './helpers/connection-from.ts';
export * from './helpers/get-user-connect-kind.ts';
export { getReconnectErrorMessage } from './helpers/get-reconnect-error-message.ts';
export { formatSiteAddress } from './helpers/format-site-address.ts';
export * from './helpers/site-words.ts';
export { getTracksIdentity, initializeTracksIdentity } from './helpers/tracks-identity.ts';
/** @typedef {import('./helpers/connection-tracking.ts').ConnectionTrackingCallback} ConnectionTrackingCallback */
export {
	CONNECTION_EVENTS,
	bumpConnectionStat,
	trackConnectionEvent,
	trackIdentityCrisisEvent,
} from './helpers/connection-tracking.ts';
export {
	getConnectScreenErrorMessage,
	getRegistrationErrorCode,
	getRegistrationErrorDescription,
	getRegistrationErrorDisplay,
	getRegistrationErrorSummary,
} from './helpers/get-connect-screen-error-message';

/**
 * Store
 */
export { STORE_ID as CONNECTION_STORE_ID } from './state/store';

/**
 * Hooks
 */
export { default as useProductCheckoutWorkflow } from './hooks/use-product-checkout-workflow';
export { default as useRestoreConnection } from './hooks/use-restore-connection';
export { default as useConnectionErrorNotice } from './hooks/use-connection-error-notice';
export { default as useIdentityCrisisActions } from './hooks/use-identity-crisis-actions';
export * from './hooks/use-identity-crisis-actions/types.ts';
export {
	isOtherUsersConnectionError,
	getConnectionErrorUserScope,
} from './hooks/use-connection-error-notice/viewer-scope';

/**
 * Connection-error presentation. The notice copy lives here so every consumer
 * describes the same error the same way.
 */
export {
	isConnectionErrorMap,
	getConnectionErrorDetails,
	formatConnectionErrorDetailLine,
} from './hooks/use-connection-error-notice/error-details';
export {
	CONNECTION_ERROR_NOTICE_EVENTS,
	trackConnectionErrorNoticeEvent,
} from './hooks/use-connection-error-notice/tracking';

/**
 * Public type contract for connection-error consumers. Forwarded via `export *`
 * (not `export type`, which is invalid in this `.jsx` barrel) — type-only, so no
 * runtime effect. Mirrors the existing `get-user-connection-url` re-export.
 */
export * from './hooks/use-connection-error-notice/types.ts';
