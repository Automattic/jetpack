import analytics from '@automattic/jetpack-analytics';
import { getUserConnectionUrl } from '@automattic/jetpack-connection/get-user-connection-url';
import useConnection from '@automattic/jetpack-connection/use-connection';
import { getSiteData, getSiteType, isSimpleSite } from '@automattic/jetpack-script-data';
import { QueryClientProvider } from '@tanstack/react-query';
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { useSearch } from '@wordpress/route';
import { Tabs } from '@wordpress/ui';
import NewsletterPage, { type NewsletterTab } from '../../_inc/components/newsletter-page';
import OwnerEmailNotice from '../../_inc/components/owner-email-notice';
import ConnectionGate from '../../_inc/subscribers/components/connection-gate';
import SubscribersBody from '../../_inc/subscribers/components/subscribers-body';
import { queryClient } from '../../_inc/subscribers/lib/query-client';
import { NewsletterSettingsBody } from '../../src/settings/newsletter-settings';
import { getNewsletterScriptData } from '../../src/settings/script-data';
import OverviewBody from './components/overview-body';
import '../../src/settings/style.scss';
import './route.scss';

type StageSearch = Record< string, unknown > & {
	tab?: string;
};

const NEWSLETTER_ADMIN_PAGE = 'admin.php?page=jetpack-newsletter';

/**
 * After connecting, return the visitor to the Newsletter dashboard.
 *
 * @return The absolute Newsletter admin URL, or undefined when the admin URL isn't in script data (e.g. tests).
 */
function getRedirectUri(): string | undefined {
	const adminUrl = getSiteData()?.admin_url;
	return adminUrl ? `${ adminUrl }${ NEWSLETTER_ADMIN_PAGE }` : undefined;
}

/**
 * The tab a `?tab=` value shows.
 *
 * @param tab - The `tab` search value.
 * @return The tab.
 */
function resolveTab( tab: unknown ): NewsletterTab {
	// When `jetpack_wp_admin_subscriber_management_enabled` is filtered to
	// false on the server, the page is Settings-only — pin the tab
	// there so we never try to render the Subscribers body.
	const newsletterData = getNewsletterScriptData();
	if ( newsletterData?.subscriberManagementEnabled === false || tab === 'settings' ) {
		return 'settings';
	}
	if ( tab === 'subscribers' ) {
		return 'subscribers';
	}
	return newsletterData?.overviewEnabled === true ? 'overview' : 'subscribers';
}

/**
 * The tab a page URL shows; the router keeps its route in the `p` query arg.
 *
 * @param url - The page URL.
 * @return The tab.
 */
function tabOf( url: string ): NewsletterTab {
	const route = new URL( url ).searchParams.get( 'p' ) ?? '/';
	return resolveTab( new URL( route, 'https://route.invalid' ).searchParams.get( 'tab' ) );
}

/**
 * Single stage that owns the unified Newsletter page chrome — Page header,
 * tab nav, and one `Tabs.Root` that persists across tab changes so the
 * active-tab indicator slides between tabs instead of remounting on each
 * route hop.
 *
 * Active tab is read from `?tab=`. Overview is the default, and shows Stats once onboarding is done;
 * the other tabs load via `?tab=subscribers` and `?tab=settings`. Inactive panels stay empty so we don't pay
 * for the other view's data fetching until the user opens it.
 *
 * @return Stage content.
 */
const Stage = () => {
	const search = useSearch( {
		// SAFETY: This stage owns the root route, but generated route types are unavailable here.
		from: '/' as unknown as never,
		strict: false,
	} ) as StageSearch;
	const [ hasUnsavedChanges, setHasUnsavedChanges ] = useState( false );

	const newsletterData = getNewsletterScriptData();
	const subscribersEnabled = newsletterData?.subscriberManagementEnabled !== false;
	const overviewEnabled = newsletterData?.overviewEnabled === true;
	const activeTab = resolveTab( search.tab );

	const {
		isRegistered,
		hasConnectedOwner,
		isUserConnected,
		siteIsRegistering,
		userIsConnecting,
		handleRegisterSite,
	} = useConnection( {
		from: 'jetpack-newsletter',
		redirectUri: getRedirectUri(),
	} );

	// Subscriber management proxies to WP.com signed as the current user, so a
	// fully connected site AND user are required. Mirrors the VideoPress gate.
	// Simple sites are already hosted on WP.com — they never have a Jetpack
	// connection, and the `/wpcom/v2/subscribers/*` endpoints resolve directly
	// to WP.com authenticated by the logged-in user — so the gate never applies.
	const canManageSubscribers =
		isSimpleSite() || ( isRegistered && hasConnectedOwner && isUserConnected );

	const ownerEmailNotice = canManageSubscribers ? <OwnerEmailNotice /> : null;
	const settingsHasConnectedOwner = isSimpleSite() || hasConnectedOwner;
	const connectUrl = useMemo(
		() =>
			getUserConnectionUrl( {
				from: 'jetpack-newsletter',
				redirect_url: getRedirectUri(),
			} ),
		[]
	);

	// `handleRegisterSite` registers the site if needed and then connects the
	// user; on an already-registered site it connects the user directly.
	const handleConnect = useCallback( () => {
		handleRegisterSite();
	}, [ handleRegisterSite ] );

	// Initialize analytics once for the entire page so future tab/section
	// events fire regardless of which tab a visitor lands on. Mirrors the
	// initialization that lived in the legacy `NewsletterSettingsApp`.
	useEffect( () => {
		const tracksUserData = getNewsletterScriptData()?.tracksUserData;
		if ( tracksUserData && typeof tracksUserData === 'object' ) {
			analytics.initialize( tracksUserData.userid, tracksUserData.username );
		}
	}, [] );

	// Record a tab-view event on initial mount and whenever the active tab
	// changes. The `lastTrackedTab` ref dedupes React 18 StrictMode's
	// dev-only mount/cleanup/remount cycle — refs persist across the
	// simulated remount, so the second setup invocation finds the current
	// tab already recorded and bails out. Lives here (not in
	// `NewsletterPage.onTabChange`) so it also fires on first page render,
	// not just on user-initiated tab clicks.
	const lastTrackedTab = useRef< NewsletterTab | null >( null );
	useEffect( () => {
		if ( lastTrackedTab.current === activeTab ) {
			return;
		}
		const previousTab = lastTrackedTab.current;
		lastTrackedTab.current = activeTab;
		analytics.tracks.recordEvent( 'jetpack_newsletter_tab_view', {
			site_type: getSiteType(),
			tab: activeTab,
			...( previousTab ? { previous_tab: previousTab } : {} ),
		} );
	}, [ activeTab ] );

	// The admin shell keeps this page mounted, so a return to it is a new visit: see the admin-ui README.
	const hiddenTab = useRef( activeTab );
	useEffect( () => {
		const onHidden = ( event: Event ) => {
			if ( ( event as CustomEvent ).detail?.page === 'jetpack-newsletter' ) {
				hiddenTab.current = activeTab;
			}
		};
		const onShown = ( event: Event ) => {
			const { page, firstShow, routeChanged, url } = ( event as CustomEvent ).detail ?? {};
			if ( page !== 'jetpack-newsletter' || firstShow ) {
				return;
			}
			// The effect above records a return to another tab, but not to another URL of the same tab.
			if ( ! routeChanged || tabOf( url ) === hiddenTab.current ) {
				analytics.tracks.recordEvent( 'jetpack_newsletter_tab_view', {
					site_type: getSiteType(),
					tab: activeTab,
				} );
			}
		};
		window.addEventListener( 'jetpack-admin-shell:page-hidden', onHidden );
		window.addEventListener( 'jetpack-admin-shell:page-shown', onShown );
		return () => {
			window.removeEventListener( 'jetpack-admin-shell:page-hidden', onHidden );
			window.removeEventListener( 'jetpack-admin-shell:page-shown', onShown );
		};
	}, [ activeTab ] );

	return (
		<QueryClientProvider client={ queryClient }>
			<SubscribersBody
				importRefreshEnabled={
					subscribersEnabled && canManageSubscribers && activeTab === 'subscribers'
				}
			>
				{ ( { body, actions } ) => {
					// Gate the Subscribers tab: connected visitors get the data view,
					// everyone else gets the connect prompt.
					const subscribersPanel = canManageSubscribers ? (
						body
					) : (
						<ConnectionGate
							onConnect={ handleConnect }
							isConnecting={ siteIsRegistering || userIsConnecting }
						/>
					);

					return (
						<NewsletterPage
							activeTab={ activeTab }
							hasUnsavedChanges={ hasUnsavedChanges }
							actions={ activeTab === 'subscribers' && canManageSubscribers ? actions : undefined }
							contentHasPadding={ activeTab !== 'subscribers' }
							hideFooter={ activeTab === 'subscribers' }
						>
							{ subscribersEnabled ? (
								<>
									{ overviewEnabled ? (
										<Tabs.Panel value="overview">
											{ activeTab === 'overview' ? <OverviewBody /> : null }
										</Tabs.Panel>
									) : null }
									<Tabs.Panel value="subscribers">
										{ activeTab === 'subscribers' ? (
											<>
												{ ownerEmailNotice }
												{ subscribersPanel }
											</>
										) : null }
									</Tabs.Panel>
									<Tabs.Panel value="settings">
										{ activeTab === 'settings' ? (
											<>
												{ ownerEmailNotice }
												<NewsletterSettingsBody
													isModernized
													hasConnectedOwner={ settingsHasConnectedOwner }
													connectUrl={ connectUrl }
													onDirtyChange={ setHasUnsavedChanges }
												/>
											</>
										) : null }
									</Tabs.Panel>
								</>
							) : (
								<>
									{ ownerEmailNotice }
									<NewsletterSettingsBody
										isModernized
										hasConnectedOwner={ settingsHasConnectedOwner }
										connectUrl={ connectUrl }
										onDirtyChange={ setHasUnsavedChanges }
									/>
								</>
							) }
						</NewsletterPage>
					);
				} }
			</SubscribersBody>
		</QueryClientProvider>
	);
};

export { Stage as stage };
