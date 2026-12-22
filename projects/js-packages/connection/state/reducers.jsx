import { combineReducers } from '@wordpress/data';
import {
	SET_CONNECTION_STATUS,
	SET_CONNECTION_STATUS_IS_FETCHING,
	SET_SITE_IS_REGISTERING,
	SET_USER_IS_CONNECTING,
	DISCONNECT_USER_SUCCESS,
	DISCONNECT_SITE_SUCCESS,
	CLEAR_REGISTRATION_ERROR,
	SET_REGISTRATION_ERROR,
	CLEAR_USER_CONNECTION_ERROR,
	SET_USER_CONNECTION_ERROR,
	SET_AUTHORIZATION_URL,
	SET_CONNECTED_PLUGINS,
	SET_CONNECTION_ERRORS,
	SET_IS_OFFLINE_MODE,
	SET_CONNECTION_OWNER,
	SET_IDENTITY_CRISIS_DISCONNECTED,
	SET_IDENTITY_CRISIS_RESOLVED,
} from './actions';

const connectionStatus = ( state = {}, action ) => {
	switch ( action.type ) {
		case SET_CONNECTION_STATUS:
			return { ...state, ...action.connectionStatus };
		case DISCONNECT_USER_SUCCESS:
			// A non-owner's unlink leaves the owner's token alone. `isActive` is approximate: the
			// Jetpack plugin filters it to whether the site is registered, which an unlink keeps.
			return {
				...state,
				isUserConnected: false,
				...( action.wasConnectionOwner ? { hasConnectedOwner: false, isActive: false } : {} ),
			};
		case DISCONNECT_SITE_SUCCESS:
			return {
				...state,
				isActive: false,
				isRegistered: false,
				isUserConnected: false,
				hasConnectedOwner: false,
				registrationFailure: null,
			};
	}

	return state;
};

const connectedPlugins = ( state = {}, action ) => {
	switch ( action.type ) {
		case SET_CONNECTED_PLUGINS:
			return action.connectedPlugins;
	}

	return state;
};

const connectionStatusIsFetching = ( state = false, action ) => {
	switch ( action.type ) {
		case SET_CONNECTION_STATUS_IS_FETCHING:
			return action.isFetching;
	}

	return state;
};

const siteIsRegistering = ( state = false, action ) => {
	switch ( action.type ) {
		case SET_SITE_IS_REGISTERING:
			return action.isRegistering;
	}

	return state;
};

const userIsConnecting = ( state = false, action ) => {
	switch ( action.type ) {
		case SET_USER_IS_CONNECTING:
			return action.isConnecting;
	}

	return state;
};

const registrationError = ( state, action ) => {
	switch ( action.type ) {
		case CLEAR_REGISTRATION_ERROR:
			return false;
		case SET_REGISTRATION_ERROR:
			return action.registrationError;
		default:
			return state;
	}
};

const userConnectionError = ( state, action ) => {
	switch ( action.type ) {
		case CLEAR_USER_CONNECTION_ERROR:
			return false;
		case SET_USER_CONNECTION_ERROR:
			return action.userConnectionError;
		default:
			return state;
	}
};

const authorizationUrl = ( state, action ) => {
	switch ( action.type ) {
		case SET_AUTHORIZATION_URL:
			return action.authorizationUrl;
		case DISCONNECT_SITE_SUCCESS:
			return false;
		default:
			return state;
	}
};

/**
 * The viewer's connection data once their token is gone, as the endpoint then reports it: no
 * WordPress.com identity to show, and no mismatch to report about a user who is no longer connected.
 *
 * @param {object}  state   - The current userConnectionData.
 * @param {boolean} isOwner - Whether the viewer's token was the owner's.
 * @return {object} The new userConnectionData.
 */
const withoutViewerToken = ( state, isOwner ) => ( {
	...state,
	currentUser: {
		...state?.currentUser,
		isConnected: false,
		wpcomUser: { avatar: false },
		possibleAccountErrors: {},
		...( isOwner ? { isMaster: false } : {} ),
	},
	...( isOwner ? { connectionOwner: null } : {} ),
} );

const userConnectionData = ( state, action ) => {
	switch ( action.type ) {
		case DISCONNECT_USER_SUCCESS:
			return withoutViewerToken( state, action.wasConnectionOwner );
		case DISCONNECT_SITE_SUCCESS:
			// Every token goes, but the local user and the blog ID the survey reports stay.
			return { ...withoutViewerToken( state, true ), isRegistered: false };
		case SET_CONNECTION_OWNER:
			// Any admin can transfer, including to themselves, so the viewer is the owner only if they were chosen.
			return {
				...state,
				currentUser: {
					...state?.currentUser,
					isMaster: action.owner.id === state?.currentUser?.id,
				},
				connectionOwner: action.owner.displayName,
			};
		default:
			return state;
	}
};

const connectionOwner = ( state = null, action ) => {
	switch ( action.type ) {
		case DISCONNECT_USER_SUCCESS:
			// The owner's unlink deletes the master_user option, so there is no owner of record.
			return action.wasConnectionOwner ? null : state;
		case DISCONNECT_SITE_SUCCESS:
			return null;
		case SET_CONNECTION_OWNER:
			return { id: action.owner.id, displayName: action.owner.displayName };
		default:
			return state;
	}
};

/*
 * Protected owner. The server sends these already decided, and nothing in the client changes
 * them, so each is a pass-through: `combineReducers` drops any key it has no reducer for, which
 * would leave the selectors reading `undefined` instead of what PHP put on the page.
 *
 * `null` is the initial value on purpose. The server withholds all three from a viewer who
 * cannot manage the connection, and "cannot say" must not read as "no".
 */
const hasProtectedOwner = ( state = null, action ) => {
	switch ( action.type ) {
		case SET_CONNECTION_OWNER:
			return null;
		case DISCONNECT_SITE_SUCCESS:
			// The disconnect deletes the protected owner anchor.
			return null === state ? null : false;
		default:
			return state;
	}
};

const requiresProtectedOwner = ( state = null ) => state;

const useDefaultProtectedOwnerUi = ( state = null ) => state;

// Server-decided too, so a pass-through for the same reason, except that a disconnect empties the slot.
const canTakeOwnerSlot = ( state = null, action ) => {
	switch ( action.type ) {
		case DISCONNECT_SITE_SUCCESS:
			return null === state ? null : action.canConnect;
		default:
			return state;
	}
};
const canChangeOwner = ( state = null ) => state;
// `useIdentityCrisisActions()` marks how a fresh connection ended here, so a remounted screen still knows.
const identityCrisis = ( state = null, action ) => {
	switch ( action.type ) {
		case SET_IDENTITY_CRISIS_DISCONNECTED:
			return state && ! state.isDisconnected ? { ...state, isDisconnected: true } : state;
		case SET_IDENTITY_CRISIS_RESOLVED:
			return state && ! state.isResolved ? { ...state, isResolved: true } : state;
		default:
			return state;
	}
};

const connectionErrors = ( state = {}, action ) => {
	switch ( action.type ) {
		case SET_CONNECTION_ERRORS:
			return action.connectionErrors;
		// Either disconnect deletes every stored error on the server, not only the viewer's.
		case DISCONNECT_USER_SUCCESS:
		case DISCONNECT_SITE_SUCCESS:
			return {};
	}

	return state;
};

const isOfflineMode = ( state = false, action ) => {
	switch ( action.type ) {
		case SET_IS_OFFLINE_MODE:
			return action.isOfflineMode;
	}

	return state;
};

const reducers = combineReducers( {
	connectionStatus,
	connectionStatusIsFetching,
	siteIsRegistering,
	userIsConnecting,
	registrationError,
	userConnectionError,
	authorizationUrl,
	userConnectionData,
	connectedPlugins,
	connectionOwner,
	hasProtectedOwner,
	requiresProtectedOwner,
	useDefaultProtectedOwnerUi,
	canTakeOwnerSlot,
	canChangeOwner,
	identityCrisis,
	connectionErrors,
	isOfflineMode,
} );

export default reducers;
