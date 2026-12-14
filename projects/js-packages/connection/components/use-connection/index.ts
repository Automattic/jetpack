import restApi from '@automattic/jetpack-api';
import { getScriptData } from '@automattic/jetpack-script-data';
import { useSelect, useDispatch } from '@wordpress/data';
import { useCallback, useEffect } from 'react';
import { STORE_ID } from '../../state/store.jsx';
import { isConnectionOwner } from '../../types.ts';
import type {
	ConnectError,
	RegistrationError,
	UserConnectionData,
	UseConnectionProps,
	UseConnectionReturn,
} from './types.ts';
import type { SyntheticEvent } from 'react';

type StoreSelector = ( storeId: string ) => Record< string, ( ...args: unknown[] ) => unknown >;

/**
 * Shared empty-value fallback for an absent `userConnectionData` slice.
 *
 * `useSelect` shallow-compares the object its callback returns and re-renders on
 * any difference, so a fresh `{}` literal per call would make an absent slice
 * look like a change on every store update, anywhere in the store.
 *
 * Typed rather than asserted: the shape has no required members, so an empty
 * object really is one.
 */
const EMPTY_USER_CONNECTION_DATA: UserConnectionData = {};

const initialState =
	window?.JP_CONNECTION_INITIAL_STATE ||
	getScriptData()?.connection ||
	( {} as Record< string, string > );

/**
 * Hook to handle the connection process.
 *
 * @param {UseConnectionProps} props - The props.
 * @return {UseConnectionReturn} The connection state and handlers.
 */
export default function useConnection( {
	registrationNonce = initialState.registrationNonce,
	apiRoot = initialState.apiRoot,
	apiNonce = initialState.apiNonce,
	redirectUri,
	autoTrigger,
	from,
	trackingContext,
	trackingPlacement,
	trackingScreen,
	trackingCallback,
	skipUserConnection,
	skipPricingPage,
}: UseConnectionProps = {} ): UseConnectionReturn {
	const { registerSite, connectUser, refreshConnectedPlugins } = useDispatch( STORE_ID );

	const registrationError = useSelect(
		( select: StoreSelector ) =>
			select( STORE_ID ).getRegistrationError() as RegistrationError | false,
		[]
	);
	const {
		siteIsRegistering,
		userIsConnecting,
		userConnectionError,
		userConnectionData,
		connectedPlugins,
		connectionOwner,
		connectionErrors,
		isRegistered,
		isUserConnected,
		hasConnectedOwner,
		isOfflineMode,
	} = useSelect( ( select: StoreSelector ) => {
		const connectionStatus = select( STORE_ID ).getConnectionStatus() as Record< string, unknown >;
		// Optional-call the selector: downstream consumers that register a partial
		// connection-store mock may not define it.
		const owner = select( STORE_ID ).getConnectionOwner?.();
		return {
			siteIsRegistering: select( STORE_ID ).getSiteIsRegistering() as boolean,
			userIsConnecting: select( STORE_ID ).getUserIsConnecting() as boolean,
			// Optional-call too: an older bundled copy of this store can be the one registered.
			userConnectionError:
				( select( STORE_ID ).getUserConnectionError?.() as ConnectError | undefined ) ||
				( false as const ),
			// The assertion sits on the selector call — the one untyped step — so the
			// fallback stays a real `UserConnectionData` rather than an empty object
			// asserted into one.
			userConnectionData:
				( select( STORE_ID ).getUserConnectionData() as UserConnectionData | undefined ) ||
				EMPTY_USER_CONNECTION_DATA,
			connectedPlugins: select( STORE_ID ).getConnectedPlugins() as
				Record< string, unknown > | unknown[],
			connectionOwner: isConnectionOwner( owner ) ? owner : null,
			connectionErrors: select( STORE_ID ).getConnectionErrors() as Array< string | object >,
			isOfflineMode: select( STORE_ID ).getIsOfflineMode() as boolean,
			isRegistered: ( connectionStatus.isRegistered ?? false ) as boolean,
			isUserConnected: ( connectionStatus.isUserConnected ?? false ) as boolean,
			hasConnectedOwner: ( connectionStatus.hasConnectedOwner ?? false ) as boolean,
		};
	}, [] );

	const connectError = registrationError || userConnectionError;

	/**
	 * User register process handler.
	 *
	 * @return Promise when running the user connection process. Otherwise, nothing.
	 */
	const handleConnectUser = useCallback( (): Promise< unknown > => {
		if ( ! skipUserConnection ) {
			return connectUser( {
				from,
				redirectUri,
				skipPricingPage,
				trackingContext,
				trackingPlacement,
				trackingScreen,
				trackingCallback,
			} );
		} else if ( redirectUri ) {
			window.location.href = redirectUri;
			return Promise.resolve( redirectUri );
		}

		return Promise.resolve();
	}, [
		skipUserConnection,
		connectUser,
		from,
		redirectUri,
		skipPricingPage,
		trackingContext,
		trackingPlacement,
		trackingScreen,
		trackingCallback,
	] );

	/**
	 * Site register process handler.
	 *
	 * It handles the process to register the site,
	 * considering also the user registration status.
	 * When they are registered, it will try to only register the site.
	 * Otherwise, will try to register the user right after
	 * the site was successfully registered.
	 *
	 * @param {Event} [e] - Event that dispatched handleRegisterSite
	 * @return Promise when running the site connection process. Otherwise, nothing.
	 */
	const handleRegisterSite = useCallback(
		( e?: Event | SyntheticEvent ): Promise< unknown > => {
			e && e.preventDefault();

			if ( isRegistered ) {
				return handleConnectUser();
			}

			return registerSite( {
				registrationNonce,
				redirectUri,
				from,
				trackingContext,
				trackingPlacement,
				trackingScreen,
				trackingCallback,
			} ).then( handleConnectUser );
		},
		[
			isRegistered,
			registerSite,
			registrationNonce,
			redirectUri,
			from,
			trackingContext,
			trackingPlacement,
			trackingScreen,
			trackingCallback,
			handleConnectUser,
		]
	);

	/**
	 * Initialize/Setup the REST API.
	 */
	useEffect( () => {
		restApi.setApiRoot( apiRoot );
		restApi.setApiNonce( apiNonce );
	}, [ apiRoot, apiNonce ] );

	/**
	 * Auto-trigger the flow, only do it once.
	 */
	useEffect( () => {
		if ( autoTrigger && ! siteIsRegistering && ! userIsConnecting ) {
			handleRegisterSite();
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	return {
		handleRegisterSite,
		handleConnectUser,
		refreshConnectedPlugins,
		isRegistered,
		isUserConnected,
		siteIsRegistering,
		userIsConnecting,
		registrationError,
		connectError,
		userConnectionData,
		connectionOwner,
		hasConnectedOwner,
		connectedPlugins,
		connectionErrors,
		isOfflineMode,
	};
}
