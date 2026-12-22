import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { useNavigate, useSearch } from '@wordpress/route';
import { Notice } from '@wordpress/ui';
import { useBulkRemoveStatus } from '../data/use-bulk-remove';
import { useImportCompletionRefresh } from '../data/use-import-completion-refresh';
import { useNewsletterCategories } from '../data/use-newsletter-categories';
import { useWelcomeEmailDefault } from '../data/use-welcome-email-default';
import { isNarrowed } from '../lib/bulk-remove-scope';
import { installDataViewsFooterI18n } from '../lib/dataviews-i18n';
import { getBlogId } from '../lib/site';
import { isOpenSubscriberRemoved, toFiniteNumber } from '../lib/subscriber-helpers';
import BulkRemoveNotice from './bulk-remove-notice';
import HeaderActions from './header-actions';
import AddSubscribersModal from './modals/add-subscribers-modal';
import BulkRemoveModal from './modals/bulk-remove-modal';
import SubscribersDataViews from './subscribers-data-views';
import type { BulkRemoveJob, Subscriber, SubscribersExportQuery } from '../data/types';
import type { BulkRemoveScope } from '../data/use-bulk-remove';
import type { JSX, ReactNode } from 'react';

installDataViewsFooterI18n();

const ADD_SUBSCRIBERS_HASH = '#add-subscribers';

type SubscribersSearch = Record< string, unknown > & {
	subscriber?: string | number;
	u?: string | number;
};

type RenderProps = {
	body: ReactNode;
	actions: ReactNode;
};

/**
 * Subscribers tab body for the unified Newsletter page.
 *
 * Returns the data-view content + modals separately from the page-header
 * actions so the parent `NewsletterPage` can mount once at the route level
 * (the `Tabs.Root` indicator slides only when the tab control persists
 * between tab changes — re-mounting per route would reset it).
 *
 * @param props                      - Props.
 * @param props.importRefreshEnabled - Whether to run the import-completion poll: true only when the
 *                                   visitor can import (connected + feature enabled) AND the
 *                                   Subscribers tab is active. This shell stays mounted on every
 *                                   Newsletter page load, so the flag keeps the WP.com import
 *                                   endpoint from being polled off the Subscribers surface.
 * @param props.children             - Render-prop receiving `{ body, actions }` so the
 *                                   caller decides how to slot them into the page.
 * @return Whatever `children` returns.
 */
export default function SubscribersBody( {
	importRefreshEnabled,
	children,
}: {
	importRefreshEnabled: boolean;
	children: ( props: RenderProps ) => ReactNode;
} ): JSX.Element {
	const blogId = useMemo( () => getBlogId(), [] );

	// Refresh the list when an async import job finishes — the poll lives here (not in the modal) so
	// it survives the Add Subscribers modal closing right after a submit (the user stays on the
	// Subscribers tab). The caller gates it to the Subscribers tab of an import-capable visitor, so
	// this always-mounted shell doesn't poll the WP.com import endpoint on the Settings tab, for
	// connection-gated users, or on Settings-only sites.
	useImportCompletionRefresh( importRefreshEnabled );

	// Warm the newsletter-categories cache while the list loads, so the Add Subscribers category
	// picker renders immediately when the modal opens instead of popping in after its own round
	// trip. Gated to the same import-capable audience as the completion poll so it never fetches on
	// the Settings tab or for connection-gated users. Shares the query key the modal reads.
	useNewsletterCategories( { enabled: importRefreshEnabled } );
	// Same for the welcome email default, so the modal's checkbox doesn't wait on a WP.com round trip.
	useWelcomeEmailDefault( importRefreshEnabled );

	const [ isSelfOnly, setIsSelfOnly ] = useState( false );
	const [ isNudgeDismissed, setNudgeDismissed ] = useState( false );
	const dismissNudge = useCallback( () => setNudgeDismissed( true ), [] );

	const [ exportQuery, setExportQuery ] = useState< SubscribersExportQuery >( {
		filters: [],
		search: '',
		sort: 'date_subscribed',
		sortOrder: 'desc',
	} );

	const [ bulkRemoveScope, setBulkRemoveScope ] = useState< BulkRemoveScope | null >( null );
	const closeBulkRemove = useCallback( () => setBulkRemoveScope( null ), [] );
	const [ list, setList ] = useState< { total: number; examples: string[] } >( {
		total: 0,
		examples: [],
	} );

	const [ isAddOpen, setAddOpen ] = useState( false );
	const openAdd = useCallback( () => {
		setAddOpen( true );
		setNudgeDismissed( true );
	}, [] );
	const closeAdd = useCallback( () => setAddOpen( false ), [] );

	useEffect( () => {
		if ( window.location.hash !== ADD_SUBSCRIBERS_HASH ) {
			return;
		}
		openAdd();
		const url = new URL( window.location.href );
		url.hash = '';
		window.history.replaceState( window.history.state, '', url.toString() );
	}, [ openAdd ] );

	const navigate = useNavigate();
	const search = useSearch( {
		from: '/' as unknown as never,
		strict: false,
	} ) as SubscribersSearch;

	const handleViewSubscriber = useCallback(
		( target: Subscriber ) => {
			const subscriptionId =
				target.email_subscription_id || target.wpcom_subscription_id || undefined;
			const userId = target.user_id || undefined;
			navigate( {
				search: {
					...search,
					subscriber: subscriptionId,
					u: userId,
				},
			} as unknown as Parameters< typeof navigate >[ 0 ] );
		},
		[ navigate, search ]
	);

	// Close the inspector when the subscriber it's showing gets removed — otherwise it lingers
	// with stale data (and on reload reopens from the URL but never loads the deleted row). The
	// inspector is keyed entirely by the `subscriber`/`u` URL params, so clearing them closes it.
	const handleSubscribersRemoved = useCallback(
		( removed: Subscriber[] ) => {
			const open = {
				subscriptionId: toFiniteNumber( search.subscriber ),
				userId: toFiniteNumber( search.u ),
			};
			if ( ! isOpenSubscriberRemoved( open, removed ) ) {
				return;
			}
			navigate( {
				search: {
					...search,
					subscriber: undefined,
					u: undefined,
				},
			} as unknown as Parameters< typeof navigate >[ 0 ] );
		},
		[ navigate, search ]
	);

	// A bulk job does not report who it removed, so close the inspector after any job that removed
	// someone rather than leave it showing a subscriber who may be gone.
	const handleBulkRemoveFinished = useCallback(
		( job: BulkRemoveJob ) => {
			if ( ! job.removed || ( ! search.subscriber && ! search.u ) ) {
				return;
			}
			navigate( {
				search: {
					...search,
					subscriber: undefined,
					u: undefined,
				},
			} as unknown as Parameters< typeof navigate >[ 0 ] );
		},
		[ navigate, search ]
	);

	// The site's running or latest bulk removal. Polled while it runs, so the progress notice and
	// the disabled remove buttons survive leaving the page and coming back. The remove actions only
	// show once WP.com says removal is turned on for this site; the notice shows either way.
	const {
		job: bulkRemoveJob,
		isActive: isBulkRemoveRunning,
		isEnabled: isBulkRemoveEnabled,
	} = useBulkRemoveStatus( importRefreshEnabled, handleBulkRemoveFinished );

	const openRemoveAll = useCallback( () => setBulkRemoveScope( 'all' ), [] );
	const openRemoveMatching = useCallback( () => setBulkRemoveScope( 'matching' ), [] );

	const body = (
		<>
			{ /* Always mounted, so screen readers hear the notice appear and change. */ }
			<Notice.List>
				<BulkRemoveNotice job={ bulkRemoveJob } enabled={ isBulkRemoveEnabled } />
			</Notice.List>
			<SubscribersDataViews
				onAddSubscribers={ openAdd }
				onViewSubscriber={ handleViewSubscriber }
				onSubscribersRemoved={ handleSubscribersRemoved }
				onSelfOnlyChange={ setIsSelfOnly }
				onQueryChange={ setExportQuery }
				onListChange={ setList }
				onRequestBulkRemove={ setBulkRemoveScope }
				isBulkRemoveRunning={ isBulkRemoveRunning }
				isBulkRemoveEnabled={ isBulkRemoveEnabled }
			/>
			<AddSubscribersModal isOpen={ isAddOpen } onClose={ closeAdd } />
			<BulkRemoveModal
				scope={ isBulkRemoveRunning || ! isBulkRemoveEnabled ? null : bulkRemoveScope }
				query={ exportQuery }
				examples={ list.examples }
				blogId={ blogId }
				onChangeScope={ setBulkRemoveScope }
				onClose={ closeBulkRemove }
			/>
		</>
	);

	const actions = (
		<HeaderActions
			blogId={ blogId }
			exportQuery={ exportQuery }
			onAddSubscribers={ openAdd }
			showSelfOnlyNudge={ isSelfOnly && ! isNudgeDismissed && ! isAddOpen }
			onDismissSelfOnlyNudge={ dismissNudge }
			matchingCount={ list.total }
			narrowed={ isNarrowed( exportQuery.filters, exportQuery.search ) }
			isBulkRemoveRunning={ isBulkRemoveRunning }
			isBulkRemoveEnabled={ isBulkRemoveEnabled }
			onRemoveAll={ openRemoveAll }
			onRemoveMatching={ openRemoveMatching }
		/>
	);

	return <>{ children( { body, actions } ) }</>;
}
