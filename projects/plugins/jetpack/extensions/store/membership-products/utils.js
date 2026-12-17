import { currentUserCan } from '@automattic/jetpack-script-data';
import { store as noticesStore } from '@wordpress/notices';

// Mirrors can_modify_products_permission_check on the memberships REST endpoint.
export const canManageProducts = () => currentUserCan( 'manage_options' );

export const onError = ( message, registry ) =>
	registry.dispatch( noticesStore ).createErrorNotice( message, { type: 'snackbar' } );

export const onSuccess = ( message, registry ) =>
	registry.dispatch( noticesStore ).createSuccessNotice( message, { type: 'snackbar' } );
