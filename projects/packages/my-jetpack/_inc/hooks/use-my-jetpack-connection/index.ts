import { useConnection } from '@automattic/jetpack-connection';
import {
	getMyJetpackWindowInitialState,
	getMyJetpackWindowRestState,
	getMyJetpackWindowConnectionState,
} from '../../data/utils/get-my-jetpack-window-state';
type MyJetpackConnection = {
	apiNonce: string;
	apiRoot: string;
	blogID: string;
	registrationNonce: string;
	isSiteConnected: boolean;
	siteIsRegistered: boolean;
	topJetpackMenuItemUrl: string;
} & ReturnType< typeof useConnection >;

type UseConnectionProps = NonNullable< Parameters< typeof useConnection >[ 0 ] >;

export type MyJetpackConnectionOptions = {
	skipUserConnection?: boolean;
	redirectUri?: string;
	from?: string;
} & Pick<
	UseConnectionProps,
	'trackingCallback' | 'trackingContext' | 'trackingPlacement' | 'trackingScreen'
>;

/**
 * React custom hook to get the site connection data.
 *
 * The tracking options label `jetpack_connection_registration_error` when registering fails.
 * Callers pass `trackingCallback` in: building it here would loop, as `useAnalytics()` calls this hook.
 *
 * @param {MyJetpackConnectionOptions} options - Connection flow and tracking options for `useConnection()`.
 * @return {MyJetpackConnection} Site connection data.
 */
const useMyJetpackConnection = ( {
	skipUserConnection = false,
	redirectUri = '',
	from = 'my-jetpack',
	trackingCallback,
	trackingContext,
	trackingPlacement,
	trackingScreen,
}: MyJetpackConnectionOptions = {} ): MyJetpackConnection => {
	const { apiRoot, apiNonce } = getMyJetpackWindowRestState();
	const { topJetpackMenuItemUrl, blogID } = getMyJetpackWindowInitialState();
	const { registrationNonce } = getMyJetpackWindowConnectionState();
	const connectionData = useConnection( {
		apiRoot,
		apiNonce,
		registrationNonce,
		skipUserConnection,
		from,
		redirectUri: redirectUri,
		autoTrigger: false,
		trackingCallback,
		trackingContext,
		trackingPlacement,
		trackingScreen,
	} );

	// Alias: https://github.com/Automattic/jetpack/blob/trunk/projects/packages/connection/src/class-rest-connector.php/#L315
	const isSiteConnected = connectionData.isRegistered;
	const siteIsRegistered = connectionData.isRegistered;
	const hasConnectedOwner = connectionData.hasConnectedOwner;

	return {
		apiNonce,
		apiRoot,
		blogID,
		registrationNonce,
		...connectionData,
		isSiteConnected,
		siteIsRegistered,
		topJetpackMenuItemUrl,
		hasConnectedOwner,
	};
};

export default useMyJetpackConnection;
