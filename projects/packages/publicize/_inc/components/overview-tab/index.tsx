import useConnectionErrorNotice, {
	ConnectionError,
} from '@automattic/jetpack-connection/use-connection-error-notice';
import { currentUserCan } from '@automattic/jetpack-script-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { share } from '@wordpress/icons';
import { Button, Card, EmptyState } from '@wordpress/ui';
import { store as socialStore } from '../../social-store';
import { hasAdminUiV2 } from '../../utils/script-data';
import { ConnectionFlowModal } from '../connection-flow';
import ConnectionManagement from '../connection-management';
import EngagementOverviewCard from '../engagement/engagement-overview-card';
import useOpenEngagementTab from '../engagement/use-open-engagement-tab';
import { ThemedConnectionsModal } from '../manage-connections-modal';
import PublicizeInactiveEmptyState from '../settings-tab/publicize-inactive-empty-state';
import TrafficChartCard from './traffic-chart-card';
import type { JSX } from 'react';
import './style.scss';

/**
 * Friendly empty state shown inside the Connected-accounts card when
 * the site has zero Publicize connections. The primary action mirrors
 * the page-header "Add account" button so users can finish onboarding
 * without scrolling.
 *
 * @return The empty-state body.
 */
const NoConnectionsEmptyState = () => {
	const { openConnectionsModal, startConnectionFlow } = useDispatch( socialStore );

	const onAddAccount = useCallback( () => {
		if ( hasAdminUiV2() ) {
			startConnectionFlow( { origin: 'dashboard' } );
		} else {
			openConnectionsModal();
		}
	}, [ openConnectionsModal, startConnectionFlow ] );

	return (
		<div className="jetpack-social-overview__empty">
			<EmptyState.Root>
				<EmptyState.Icon icon={ share } />
				<EmptyState.Title>
					{ __( 'No accounts connected yet', 'jetpack-publicize-pkg' ) }
				</EmptyState.Title>
				<EmptyState.Description>
					{ __(
						'Connect a social account to share your posts automatically when you publish.',
						'jetpack-publicize-pkg'
					) }
				</EmptyState.Description>
				<EmptyState.Actions>
					<Button variant="solid" onClick={ onAddAccount }>
						{ __( 'Add account', 'jetpack-publicize-pkg' ) }
					</Button>
				</EmptyState.Actions>
			</EmptyState.Root>
		</div>
	);
};

/**
 * Overview tab — sits inside the Social dashboard (`SocialPage`
 * → `Tabs.Panel value="overview"`). Renders the connection-error notice
 * above a single `Card.Root` that wraps the existing
 * `ConnectionManagement` list. The "Connect an account" CTA is lifted
 * out of `ConnectionManagement` and rendered as a page-header action by
 * the route's `Stage`, so the card itself stays purely informational.
 * When the site has zero connections, the card body becomes an
 * `EmptyState` that points back at the same action.
 *
 * @param props           - Component props.
 * @param props.socialOff - Auto-sharing is off: offer to turn it on instead of listing accounts.
 * @return The Overview tab body.
 */
export default function OverviewTab( { socialOff = false }: { socialOff?: boolean } ): JSX.Element {
	const { hasConnectionError } = useConnectionErrorNotice();

	const hasConnections = useSelect(
		select => ( select( socialStore ).getConnections() ?? [] ).length > 0,
		[]
	);

	// Social traffic is read from the WPCOM stats endpoint, which requires
	// `view_stats` — a capability non-admins lack, so the fetch 403s and the
	// card falls into its error state. Admins are the only role we expose
	// client-side, so gate the whole chart on `manage_options`: non-admins
	// only get the connection-management UI below.
	const canManageOptions = currentUserCan( 'manage_options' );
	const openEngagementTab = useOpenEngagementTab();

	if ( socialOff ) {
		return (
			<div className="jetpack-social-overview">
				<Card.Root>
					<Card.Content>
						<PublicizeInactiveEmptyState />
					</Card.Content>
				</Card.Root>
				{ canManageOptions && <EngagementOverviewCard onManage={ openEngagementTab } /> }
			</div>
		);
	}

	return (
		<div className="jetpack-social-overview">
			{ hasConnectionError && (
				<div className="jetpack-social-overview__notice">
					<ConnectionError trackingContext="social" />
				</div>
			) }
			{ /*
			 * Mount the connections modal at the tab level when the
			 * empty state replaces the connections list, so the
			 * "Add account" header + empty-state buttons stay
			 * functional. When `ConnectionManagement` renders, it
			 * already brings its own modal. Behind ADMIN_UI_V2 this is
			 * the new `ConnectionFlowModal`; otherwise today's modal.
			 */ }
			{ ! hasConnections &&
				( hasAdminUiV2() ? <ConnectionFlowModal /> : <ThemedConnectionsModal /> ) }
			{ /*
			 * Traffic chart only renders for admins with at least one
			 * connection. The no-connections state focuses the user on
			 * the onboarding CTA in the accounts card; non-admins never
			 * see the chart at all (they can't read stats). Once an admin
			 * connects a single account, the chart appears above with the
			 * paid/free/empty branches taking over from there.
			 */ }
			{ hasConnections && canManageOptions && <TrafficChartCard /> }
			<Card.Root>
				{ hasConnections && (
					<Card.Header className="jetpack-social-overview__accounts-card-header">
						<Card.Title>{ __( 'Connected accounts', 'jetpack-publicize-pkg' ) }</Card.Title>
					</Card.Header>
				) }
				<Card.Content
					className={
						hasConnections ? 'jetpack-social-overview__accounts-card-content' : undefined
					}
				>
					{ hasConnections ? (
						<ConnectionManagement
							hideConnectButton
							hideHeading
							className="jetpack-social-overview__connections-wrapper"
						/>
					) : (
						<NoConnectionsEmptyState />
					) }
				</Card.Content>
			</Card.Root>
			{ canManageOptions && <EngagementOverviewCard onManage={ openEngagementTab } /> }
		</div>
	);
}
