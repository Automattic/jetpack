import useConnectionErrorNotice, {
	ConnectionError,
} from '@automattic/jetpack-connection/use-connection-error-notice';
import { currentUserCan } from '@automattic/jetpack-script-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Card, Stack, Text } from '@wordpress/ui';
import { store as socialStore } from '../../social-store';
import { PlatformGrid } from '../connection-flow/platform-grid';
import ConnectionManagement from '../connection-management';
import EngagementOverviewCard from '../engagement/engagement-overview-card';
import useOpenEngagementTab from '../engagement/use-open-engagement-tab';
import { ThemedConnectionsModal } from '../manage-connections-modal';
import { FirstShare, FirstShareContext } from '../manage-connections-modal/first-share';
import { OpenServiceContext } from '../services/services-list';
import { useRequestAccess } from '../services/use-request-access';
import { useSupportedServices } from '../services/use-supported-services';
import PublicizeInactiveEmptyState from '../settings-tab/publicize-inactive-empty-state';
import TrafficChartCard from './traffic-chart-card';
import type { Connection } from '../../social-store/types';
import type { SupportedService } from '../services/types';
import type { JSX } from 'react';
import './style.scss';

/**
 * With no accounts connected, every platform as a card. A card asks for the platform's details, or starts its
 * sign-in at once, in the connections modal.
 *
 * @param props            - Component props.
 * @param props.onOpenForm - Opens the modal with a platform's details form showing.
 * @return The empty-state body.
 */
const NoConnectionsEmptyState = ( {
	onOpenForm,
}: {
	onOpenForm: ( serviceId: string ) => void;
} ) => {
	const services = useSupportedServices();
	const { openConnectionsModal, fetchKeyringResult, setKeyringResult } = useDispatch( socialStore );

	// The modal shows the account to confirm once the result is set.
	const onConfirm = useCallback(
		async ( requestId: string ) => {
			const result = await fetchKeyringResult( requestId );
			if ( result?.ID ) {
				setKeyringResult( result );
			}
		},
		[ fetchKeyringResult, setKeyringResult ]
	);
	const requestAccess = useRequestAccess( { onConfirm } );

	const onSelect = useCallback(
		( serviceId: string ) => {
			const service = services.find( item => item.id === serviceId );
			if ( ! service || service.needsCustomInputs ) {
				onOpenForm( serviceId );
				return;
			}
			openConnectionsModal();
			requestAccess( new FormData(), { service } );
		},
		[ services, onOpenForm, openConnectionsModal, requestAccess ]
	);

	return (
		<Stack direction="column" gap="xl" className="jetpack-social-overview__platforms">
			<Stack direction="column" gap="xs">
				<Text variant="heading-lg" render={ <h2 /> }>
					{ __( 'Connect your first account', 'jetpack-publicize-pkg' ) }
				</Text>
				<Text variant="body-md" className="jetpack-social-overview__platforms-description">
					{ __(
						'Pick a platform, and your new posts are shared there automatically when you publish.',
						'jetpack-publicize-pkg'
					) }
				</Text>
			</Stack>
			<PlatformGrid onSelect={ onSelect } />
		</Stack>
	);
};

/**
 * Overview tab — sits inside the Social dashboard (`SocialPage`
 * → `Tabs.Panel value="overview"`). Renders the connection-error notice
 * above a single `Card.Root` that wraps the existing
 * `ConnectionManagement` list. The "Connect an account" CTA is lifted
 * out of `ConnectionManagement` and rendered as a page-header action by
 * the route's `Stage`, so the card itself stays purely informational.
 * When the site has zero connections, the card lists every platform to
 * connect instead, and the header action is hidden.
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
	const { openConnectionsModal } = useDispatch( socialStore );
	const [ openService, setOpenService ] = useState< string | null >( null );
	const [ firstShare, setFirstShare ] = useState< {
		connection: Connection | null;
		service?: SupportedService;
	} | null >( null );
	const onFirstConnect = useCallback(
		( created: Promise< Connection | undefined >, service?: SupportedService ) => {
			setFirstShare( { connection: null, service } );
			created.then( connection => setFirstShare( connection ? { connection, service } : null ) );
		},
		[]
	);
	const closeFirstShare = useCallback( () => setFirstShare( null ), [] );
	const onOpenForm = useCallback(
		( serviceId: string ) => {
			setOpenService( serviceId );
			openConnectionsModal();
		},
		[ openConnectionsModal ]
	);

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
			{ ! hasConnections && (
				<OpenServiceContext.Provider value={ openService }>
					<FirstShareContext.Provider value={ onFirstConnect }>
						<ThemedConnectionsModal />
					</FirstShareContext.Provider>
				</OpenServiceContext.Provider>
			) }
			{ /* Outlives the swap from the platform grid to the accounts list that the new account causes. */ }
			{ firstShare && (
				<FirstShare
					connection={ firstShare.connection }
					service={ firstShare.service }
					onDone={ closeFirstShare }
				/>
			) }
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
						<NoConnectionsEmptyState onOpenForm={ onOpenForm } />
					) }
				</Card.Content>
			</Card.Root>
			{ canManageOptions && <EngagementOverviewCard onManage={ openEngagementTab } /> }
		</div>
	);
}
