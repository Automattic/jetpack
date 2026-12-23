import useMyJetpackConnection from '../../hooks/use-my-jetpack-connection';
import { leaveAfterSiteDisconnect } from '../../utils/leave-after-site-disconnect';
import ConnectionStatusCard from '../connection-status-card';

/**
 * Plan section component.
 *
 * @return ConnectionsSection React component.
 */
export default function ConnectionsSection() {
	const { apiRoot, apiNonce, topJetpackMenuItemUrl, connectedPlugins } = useMyJetpackConnection();

	return (
		<ConnectionStatusCard
			apiRoot={ apiRoot }
			apiNonce={ apiNonce }
			redirectUri={ topJetpackMenuItemUrl }
			connectedPlugins={ connectedPlugins as { name: string; slug: string }[] }
			onDisconnected={ leaveAfterSiteDisconnect }
		/>
	);
}
