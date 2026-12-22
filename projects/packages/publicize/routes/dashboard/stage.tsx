import analytics from '@automattic/jetpack-analytics';
import AdminPage from '@automattic/jetpack-components/admin-page';
import { currentUserCan, getAdminUrl, getScriptData } from '@automattic/jetpack-script-data';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSearch } from '@wordpress/route';
import { Button, Notice, Tabs } from '@wordpress/ui';
import EngagementTab from '../../_inc/components/engagement/engagement-tab';
import ReadersGate from '../../_inc/components/engagement/readers-gate';
import OverviewTab from '../../_inc/components/overview-tab';
import SettingsTab from '../../_inc/components/settings-tab';
import { TurnOnSocialProvider } from '../../_inc/components/settings-tab/turn-on-social-context';
import SocialPage, { type SocialTab } from '../../_inc/components/social-page';
import useTabView from '../../_inc/hooks/use-tab-view';
import { store as socialStore } from '../../_inc/social-store';
import { canToggleSocialModule } from '../../_inc/utils/misc';
import { getSocialScriptData, hasAdminUiV2 } from '../../_inc/utils/script-data';
import type { SocialScriptData, UnavailableSocialScriptData } from '../../_inc/types';

type StageSearch = Record< string, unknown > & {
	tab?: string;
};

// One client per page load; downstream route PRs will lift this to a shared
// module so other routes/inspectors hit the same cache.
const queryClient = new QueryClient();

/**
 * "Add account" action rendered into the Page header on the Overview
 * tab. Behind `ADMIN_UI_V2` it starts the new connection flow
 * (`ConnectionFlowModal`); otherwise it opens today's
 * `ManageConnectionsModal` — both mounted by the Overview tab.
 *
 * @return The page-header action button.
 */
const AddAccountAction = () => {
	const { openConnectionsModal, startConnectionFlow } = useDispatch( socialStore );

	const onClick = useCallback( () => {
		if ( hasAdminUiV2() ) {
			startConnectionFlow( { origin: 'dashboard' } );
		} else {
			openConnectionsModal();
		}
	}, [ openConnectionsModal, startConnectionFlow ] );

	return (
		<Button variant="solid" size="compact" onClick={ onClick }>
			{ __( 'Add account', 'jetpack-publicize-pkg' ) }
		</Button>
	);
};

/**
 * Single stage that owns the unified Social page chrome — Page header,
 * tab nav, and one `Tabs.Root` that persists across tab changes so the
 * active-tab indicator slides between Overview and Settings instead of
 * remounting on each route hop.
 *
 * When the site is disconnected, or on the free plan with the pricing
 * nudge not yet dismissed, the client-side `SocialGate` (rendered inside
 * `SocialPage`) shows the connection or pricing gate in place of these
 * tabs — so the Social dashboard handles those states itself.
 *
 * @return Stage content.
 */
const Dashboard = () => {
	const search = useSearch( {
		from: '/' as unknown as never,
		strict: false,
	} ) as StageSearch;

	// Non-admins can't read stats or change settings, so the page collapses to
	// the Overview (connection-management) surface — `SocialPage` drops the tab
	// chrome for them, and we ignore any stale `?tab=settings` left in the URL.
	const canManageOptions = currentUserCan( 'manage_options' );

	// When Social is off and this user can turn it on, there are no connections
	// to manage — so collapse to the Settings tab (which hosts the turn-on
	// surface), hide the Overview tab, and drop the "Add account" action. Keeps
	// the user off a dead Overview and out of the enable → Overview → "Add
	// account points to the editor" friction loop.
	const isModuleActive = useSelect(
		select => select( socialStore ).getSocialModuleSettings().publicize,
		[]
	);

	// `turnOn` latches `isEnabling` until the reload. We keep the page collapsed
	// while enabling (`|| isEnabling`) even though the store flips the module on
	// optimistically — otherwise the dashboard would flash the enabled tabs
	// during the save, right before reloading. On enable we reload so the tabs,
	// connection list and settings hydrate; the reload lands on Overview.
	const { updateSocialModuleSettings } = useDispatch( socialStore );
	const [ isEnabling, setIsEnabling ] = useState( false );
	const turnOn = useCallback( async () => {
		setIsEnabling( true );
		await updateSocialModuleSettings( { publicize: true } );
		// `saveEntityRecord` (jetpack/v4) resolves even on API error rather than
		// throwing, so we always reload here; a failed enable just reloads back
		// onto this turn-on surface. Surfacing the error is a follow-up.
		window.location.reload();
	}, [ updateSocialModuleSettings ] );

	const socialOff = canToggleSocialModule() && ( ! isModuleActive || isEnabling );

	const resolveTab = useCallback(
		( tab: unknown ): SocialTab => {
			if ( canManageOptions && tab === 'readers' ) {
				return 'readers';
			}
			return canManageOptions && tab === 'settings' ? 'settings' : 'overview';
		},
		[ canManageOptions ]
	);
	const activeTab = resolveTab( search.tab );

	const hasConnections = useSelect(
		select => ( select( socialStore ).getConnections() ?? [] ).length > 0,
		[]
	);
	// With no accounts yet, the Overview lists every platform itself.
	const actions =
		activeTab === 'overview' && ! socialOff && hasConnections ? <AddAccountAction /> : null;

	// Initialize analytics once per mount so subsequent `recordEvent` calls
	// queue with a user identity attached. Mirrors the Newsletter chassis.
	useEffect( () => {
		const wpcomUser = getScriptData()?.user?.current_user?.wpcom;
		if ( wpcomUser?.ID && wpcomUser?.login ) {
			analytics.initialize( wpcomUser.ID, wpcomUser.login );
		}
	}, [] );

	useTabView( activeTab, resolveTab );

	// Admins get the tab panels; non-admins get the bare Overview the shell hands us.
	let content;
	if ( canManageOptions || socialOff ) {
		content = (
			<>
				<Tabs.Panel value="overview">
					{ activeTab === 'overview' ? <OverviewTab socialOff={ socialOff } /> : null }
				</Tabs.Panel>
				<Tabs.Panel value="settings">
					{ activeTab === 'settings' ? <SettingsTab /> : null }
				</Tabs.Panel>
				<Tabs.Panel value="readers">
					{ activeTab === 'readers' ? <EngagementTab /> : null }
				</Tabs.Panel>
			</>
		);
	} else {
		content = <OverviewTab />;
	}

	return (
		<QueryClientProvider client={ queryClient }>
			<TurnOnSocialProvider value={ { isEnabling, turnOn } }>
				<ReadersGate opening={ activeTab === 'readers' }>
					<SocialPage activeTab={ activeTab } actions={ actions }>
						{ content }
					</SocialPage>
				</ReadersGate>
			</TurnOnSocialProvider>
		</QueryClientProvider>
	);
};

const Stage = () => {
	const social: SocialScriptData | UnavailableSocialScriptData | undefined = getSocialScriptData();
	if ( ! social || ! ( 'unavailable' in social ) ) {
		return <Dashboard />;
	}

	const isPrivate = social.unavailable === 'private';
	return (
		<AdminPage title="Social">
			<div className="jetpack-social-page__content--padded">
				<Notice.Root intent="warning">
					<Notice.Description>
						{ isPrivate
							? __(
									'Jetpack Social is unavailable while your site is private. Make your site public to share posts to social media.',
									'jetpack-publicize-pkg'
								)
							: __( 'Jetpack Social is unavailable on this site.', 'jetpack-publicize-pkg' ) }
					</Notice.Description>
					{ isPrivate && currentUserCan( 'manage_options' ) && (
						<Notice.Actions>
							<Notice.ActionLink href={ getAdminUrl( 'options-reading.php' ) }>
								{ __( 'Review site visibility settings', 'jetpack-publicize-pkg' ) }
							</Notice.ActionLink>
						</Notice.Actions>
					) }
				</Notice.Root>
			</div>
		</AdminPage>
	);
};

export { Stage as stage };
