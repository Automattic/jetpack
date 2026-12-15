import { getAdminUrl } from '@automattic/jetpack-script-data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link, Notice, Stack } from '@wordpress/ui';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { useSearchParams } from 'react-router';
import { getMyJetpackWindowConnectionState } from '../../../data/utils/get-my-jetpack-window-state';
import { isOfflineFeatures } from '../../../data/utils/offline-features';
import { BulkBar } from './bulk-bar';
import { ConnectResume, useConnectResume } from './connect-resume';
import { FeaturesEmptyState } from './empty-state';
import { FeatureItem } from './feature-item';
import { FeatureList, UnswitchableNote } from './feature-list';
import { FeatureModal } from './feature-modal';
import { useFeatureStates } from './feature-state';
import { FeaturesBanner } from './features-banner';
import { FeaturesTrackingProvider, useFeaturesTracking } from './features-tracking-context';
import { MenuPointer } from './menu-pointer';
import { MoreFeatures } from './more-features';
import styles from './styles.module.scss';
import { Toolbar } from './toolbar';
import { useAllJetpackModules } from './use-all-jetpack-modules';
import {
	getFeatureFilters,
	isFeatureFilter,
	matchesFilter,
	matchesModuleTag,
} from './use-feature-filter';
import { useFeatureSearch } from './use-feature-search';
import { useFeatureSelection } from './use-feature-selection';
import { useMainFeatures } from './use-main-features';
import { filterMoreFeatures, useMoreFeatures } from './use-more-features';
import { useSidebarSync } from './use-sidebar-sync';
import { useStepOrder } from './use-step-order';
import type { FeatureState } from './feature-state';
import type { ModalTrigger } from './features-tracking-context';
import type { FeaturesView } from './toolbar';
import type { FeatureFilter } from './use-feature-filter';

// Long enough that tracking a search reports the term someone settled on rather than
// every prefix they typed on the way to it. Matches the Products tab.
const SEARCH_TRACKING_DELAY = 500;

const getViewStorageKey = () => {
	const userId = getMyJetpackWindowConnectionState( 'userConnectionData' )?.currentUser?.id;
	return `jetpack-my-jetpack-features-view-${ userId ?? 0 }`;
};

const readStoredView = (): FeaturesView => {
	try {
		return window.localStorage.getItem( getViewStorageKey() ) === 'list' ? 'list' : 'grid';
	} catch {
		return 'grid';
	}
};

const storeView = ( view: FeaturesView ) => {
	try {
		window.localStorage.setItem( getViewStorageKey(), view );
	} catch {
		// Without storage the choice lasts as long as the URL keeps it.
	}
};

/**
 * Picks the layout: the URL's when it names one, otherwise the last one this user chose.
 *
 * @param viewParam - The route's `view` parameter.
 * @return The layout to show.
 */
function resolveView( viewParam: string | null ): FeaturesView {
	if ( viewParam === 'list' || viewParam === 'grid' ) {
		return viewParam;
	}

	return readStoredView();
}

/**
 * Reads the grid's state out of the URL, falling back to the stored layout when it names none.
 *
 * @return The active filter, search term, layout, and the feature whose modal is open.
 */
function useFeaturesParams(): {
	search: string;
	moduleTag: string;
	filter: FeatureFilter;
	openSlug: string | null;
	view: FeaturesView;
} {
	const [ searchParams ] = useSearchParams();
	const filterParam = searchParams.get( 'filter' ) || 'all';

	return {
		search: searchParams.get( 'search' ) || '',
		moduleTag: searchParams.get( 'module_tag' ) || '',
		filter: isFeatureFilter( filterParam ) ? filterParam : 'all',
		openSlug: searchParams.get( 'feature' ),
		view: resolveView( searchParams.get( 'view' ) ),
	};
}

/**
 * The Features content component.
 *
 * Online tracking needs the grid's state here to report what a click was made against;
 * offline content omits the tracking provider.
 *
 * @return The rendered component.
 */
export function FeaturesContent() {
	const { filter, search, view } = useFeaturesParams();

	if ( isOfflineFeatures() ) {
		return <FeaturesTabContent />;
	}

	return (
		<FeaturesTrackingProvider filter={ filter } search={ search } view={ view }>
			<FeaturesTabContent />
		</FeaturesTrackingProvider>
	);
}

/**
 * The features themselves, with the toolbar above them and the modal over them.
 *
 * Owns the filter and the search term for the grid, both kept in the URL so a narrowed
 * list survives a reload and travels in a shared link.
 *
 * @return The rendered component.
 */
function FeaturesTabContent() {
	const contentRef = useRef< HTMLElement >( null );
	const mainFeatures = useMainFeatures();
	const { modules, hasLoaded: modulesLoaded, hasFailed: modulesFailed } = useAllJetpackModules();
	const { states, isLoading } = useFeatureStates( mainFeatures );
	const { pointer, dismissPointer } = useSidebarSync( mainFeatures.features );
	const moreFeatures = useMoreFeatures( mainFeatures );
	const tracking = useFeaturesTracking();
	const allStates = useMemo(
		() => [ ...states, ...moreFeatures.flatMap( group => group.states ) ],
		[ states, moreFeatures ]
	);
	const turnOn = useConnectResume( allStates, ! isLoading && modulesLoaded );

	const [ searchParams, setSearchParams ] = useSearchParams();

	const { search, moduleTag, filter, openSlug, view } = useFeaturesParams();

	const updateParams = useCallback(
		( changes: Record< string, string | null > ) => {
			const next = new URLSearchParams( searchParams );

			Object.entries( changes ).forEach( ( [ key, value ] ) => {
				if ( value ) {
					next.set( key, value );
				} else {
					next.delete( key );
				}
			} );

			setSearchParams( next, { replace: true } );
		},
		[ searchParams, setSearchParams ]
	);

	const legacyParams = new URLSearchParams( window.location.search );
	const hasModulesFallback = legacyParams.get( 'modules_fallback' ) === '1';
	const legacySearch = hasModulesFallback && legacyParams.get( 's' ) === search;
	const classicUrl = getAdminUrl(
		`admin.php?${ new URLSearchParams( {
			page: 'jetpack_modules',
			modules_fallback: '1',
			...( search ? { s: search } : {} ),
			...( moduleTag ? { module_tag: moduleTag } : {} ),
		} ) }`
	);
	// Searching replaces the grid outright, so a term in play takes the filter's place
	// rather than narrowing alongside it.
	const results = useFeatureSearch( states, search, legacySearch ? modules : undefined );
	const visible = useMemo(
		() =>
			(
				results ??
				// A feature being switched stays put: its status has moved to what the click
				// asked for, and dropping the card out of the list mid-request takes away the
				// control and the place any error notice refers to.
				states.filter( state => matchesFilter( state, filter ) || state.isSwitching )
			).filter( state => matchesModuleTag( state, moduleTag, modules, modulesLoaded ) ),
		[ filter, results, states, moduleTag, modules, modulesLoaded ]
	);
	const visibleMore = useMemo(
		() =>
			filterMoreFeatures( moreFeatures, filter, search, legacySearch )
				.map( group => ( {
					...group,
					states: group.states.filter( state =>
						matchesModuleTag( state, moduleTag, modules, modulesLoaded )
					),
				} ) )
				.filter( group => group.states.length > 0 ),
		[ moreFeatures, filter, search, moduleTag, modules, modulesLoaded, legacySearch ]
	);
	// Flattened once: the bulk bar selects over both lists, and the counts read both.
	const visibleMoreStates = useMemo(
		() => visibleMore.flatMap( group => group.states ),
		[ visibleMore ]
	);
	const shownCount = visible.length + visibleMoreStates.length;

	const selection = useFeatureSelection(
		useMemo( () => [ ...visible, ...visibleMoreStates ], [ visible, visibleMoreStates ] ),
		mainFeatures.jetpack === 'active'
	);

	// Both lists, since a filter narrows both: the pills, and the count the filter event
	// reports, are answers about the whole tab rather than about the grid alone.
	const countable = useMemo(
		() => allStates.filter( state => matchesModuleTag( state, moduleTag, modules, modulesLoaded ) ),
		[ allStates, moduleTag, modules, modulesLoaded ]
	);

	// Read once, so the pills hold steady until the visitor leaves the tab.
	const [ ownedView ] = useState( () => filter === 'included' );
	const filters = useMemo( () => getFeatureFilters( filter, ownedView ), [ filter, ownedView ] );
	// Pill counts ignore the search so choosing a filter shows the total it promises.
	const counts = useMemo(
		() =>
			Object.fromEntries(
				filters.map( ( { value } ) => [
					value,
					countable.filter( state => matchesFilter( state, value ) ).length,
				] )
			) as Record< FeatureFilter, number >,
		[ countable, filters ]
	);

	const open =
		results?.find( item => item.feature.slug === openSlug ) ??
		states.find( item => item.feature.slug === openSlug );

	// Set by the grid and the modal's arrows so the view event can tell them from a link
	// opened straight to a feature, which the URL alone cannot.
	const openTriggerRef = useRef< ModalTrigger >( 'link' );

	const openFeature = useCallback(
		( slug: string ) => {
			openTriggerRef.current = 'card';
			updateParams( { feature: slug } );
		},
		[ updateParams ]
	);
	const stepFeature = useCallback(
		( slug: string ) => {
			openTriggerRef.current = 'step';
			updateParams( { feature: slug } );
		},
		[ updateParams ]
	);
	const clearModuleTag = useCallback( () => {
		updateParams( { module_tag: null } );
		contentRef.current?.querySelector< HTMLInputElement >( 'input[type="search"]' )?.focus();
	}, [ updateParams ] );
	const closeFeature = useCallback( () => updateParams( { feature: null } ), [ updateParams ] );

	// The modal opens from a link as well as from a card, and closes by being navigated
	// away from as well as by its own button, so both events are taken from the URL
	// rather than from the handlers above.
	const shownRef = useRef< string | null >( null );
	const shownStateRef = useRef< FeatureState | null >( null );

	useEffect( () => {
		if ( ! tracking ) {
			return;
		}

		// A deep link can land before the modules do, and a placeholder reads inactive.
		if ( openSlug && open && ! open.pending ) {
			if ( shownRef.current !== openSlug ) {
				// Stepping swaps the feature without closing the modal, so the one left is closed here.
				if ( shownRef.current && shownStateRef.current ) {
					tracking.trackModalClose( shownStateRef.current );
				}

				tracking.trackModalView( open, openTriggerRef.current );
				shownRef.current = openSlug;
				openTriggerRef.current = 'link';
			}

			// Kept current so closing reports the feature as the visitor left it.
			shownStateRef.current = open;
		}

		if ( ! openSlug && shownRef.current ) {
			if ( shownStateRef.current ) {
				tracking.trackModalClose( shownStateRef.current );
			}

			shownRef.current = null;
			shownStateRef.current = null;
		}
	}, [ open, openSlug, tracking ] );

	const searchTimeoutRef = useRef< ReturnType< typeof setTimeout > | null >( null );
	const trackedSearchRef = useRef( '' );
	const pendingSearchRef = useRef( '' );
	// Both read when the delay is up rather than when the key was pressed, so the count
	// and the grid reported are the ones the visitor is looking at by then — the filter
	// or the layout may have moved on since.
	const visibleCountRef = useRef( 0 );
	const trackingRef = useRef( tracking );

	useEffect( () => {
		// Everything the search turned up, More Features included, since it searches both.
		visibleCountRef.current = shownCount;
		trackingRef.current = tracking;
	} );

	// Leaving the tab with the details open closes them, so it is reported as a close:
	// otherwise every such visit is a view the events never answer.
	useEffect( () => {
		return () => {
			if ( shownRef.current && shownStateRef.current ) {
				trackingRef.current?.trackModalClose( shownStateRef.current );
			}
		};
	}, [] );

	const sendSearch = useCallback( () => {
		const term = pendingSearchRef.current;
		pendingSearchRef.current = '';

		// An emptied box is the end of a search rather than one of its own.
		if ( term && term !== trackedSearchRef.current ) {
			trackingRef.current?.trackSearch( term, visibleCountRef.current );
		}

		trackedSearchRef.current = term;
	}, [] );

	// Dropped whenever something other than typing clears the term, so the next search
	// starts from nothing: the timer would otherwise report a term already navigated away
	// from, and the ref would swallow that same term when it is searched for again.
	const forgetPendingSearch = useCallback( () => {
		clearTimeout( searchTimeoutRef.current ?? undefined );
		pendingSearchRef.current = '';
		trackedSearchRef.current = '';
	}, [] );

	// Sent rather than dropped on the way out: a search abandoned for the thing it found
	// is the one worth knowing about.
	useEffect( () => {
		return () => {
			if ( searchTimeoutRef.current ) {
				clearTimeout( searchTimeoutRef.current );
				sendSearch();
			}
		};
	}, [ sendSearch ] );

	const onSearchChange = useCallback(
		( term: string ) => {
			updateParams( { search: term || null, feature: null } );

			clearTimeout( searchTimeoutRef.current ?? undefined );
			pendingSearchRef.current = term;
			searchTimeoutRef.current = setTimeout( sendSearch, SEARCH_TRACKING_DELAY );
		},
		[ sendSearch, updateParams ]
	);

	const onFilterChange = useCallback(
		// Clears the search: a term in play replaces the grid outright, so a pill picked
		// while searching would otherwise light up and change nothing.
		( next: FeatureFilter ) => {
			// Picking the pill already in play changes nothing to report, unless a search is
			// running: no pill reads as selected then, so the click does narrow the grid.
			if ( next !== filter || search ) {
				tracking?.trackFilterChange( next, counts[ next ] ?? 0 );
			}

			forgetPendingSearch();
			updateParams( { filter: next === 'all' ? null : next, search: null } );
		},
		[ counts, filter, forgetPendingSearch, search, tracking, updateParams ]
	);

	const onViewChange = useCallback(
		( next: FeaturesView ) => {
			if ( next !== view ) {
				tracking?.trackViewChange( next );
			}

			storeView( next );
			// Named even for the grid, so a stale stored list cannot win if storing fails.
			updateParams( { view: next } );
		},
		[ tracking, updateParams, view ]
	);

	// A new filter or search can leave the page scrolled past the end of a shorter list, so a
	// list whose start is hidden is brought back to just under the sticky toolbar.
	const toolbarRef = useRef< HTMLDivElement >( null );
	const listStartRef = useRef< HTMLDivElement >( null );
	const listQueryRef = useRef( `${ filter }|${ search }` );

	useLayoutEffect( () => {
		const query = `${ filter }|${ search }`;
		if ( query === listQueryRef.current ) {
			return;
		}
		listQueryRef.current = query;

		const content = contentRef.current;
		const toolbar = toolbarRef.current;
		const listStart = listStartRef.current;
		if ( ! content || ! toolbar || ! listStart ) {
			return;
		}
		const toolbarBox = toolbar.getBoundingClientRect();
		if ( listStart.getBoundingClientRect().top >= toolbarBox.bottom ) {
			return;
		}

		// Where the list sits when the toolbar first sticks, so the toolbar itself stays put. Pinned
		// tabs are cleared by the scroller's scroll-padding, set in ../styles.module.scss.
		const gap =
			parseFloat( getComputedStyle( toolbar ).marginBlockEnd ) +
			parseFloat( getComputedStyle( content ).rowGap );
		listStart.style.scrollMarginBlockStart = `${ toolbarBox.height + gap }px`;
		listStart.scrollIntoView( { block: 'start' } );
	}, [ filter, search ] );

	// Arrow keys step through what the grid shows, so a filter or search bounds them too.
	// Retaken once modules land, since a status filter reads every pending feature as inactive.
	const stepOrder = useStepOrder(
		visible,
		openSlug,
		`${ filter }|${ search }|${ moduleTag }|${ isLoading }`
	);
	const openIndex = stepOrder.findIndex( feature => feature.slug === openSlug );

	// Wait before showing empty status, tag, or migrated search results: every feature reads as
	// inactive and unavailable until module data arrives. Available and migrated views stop waiting
	// even when the module request fails.
	const onModules =
		filter === 'active' ||
		filter === 'inactive' ||
		( filter === 'available' && ! search.trim() && ! modulesLoaded );
	const settling =
		( mainFeatures.isPlaceholderData && mainFeatures.features.length === 0 ) ||
		( onModules && states.some( state => state.pending ) ) ||
		( ( Boolean( moduleTag ) || legacySearch ) && ! modulesLoaded );

	return (
		<section ref={ contentRef } className={ styles.content }>
			{ turnOn && <ConnectResume state={ turnOn } /> }
			{ modulesFailed && Object.keys( modules ).length === 0 && (
				<Notice.Root intent="error" role="alert">
					<Notice.Title>
						{ __( 'Some features could not be loaded', 'jetpack-my-jetpack' ) }
					</Notice.Title>
					<Notice.Description>
						{ __( 'This list is incomplete. Reload the page to try again.', 'jetpack-my-jetpack' ) }
					</Notice.Description>
				</Notice.Root>
			) }
			{ ! isOfflineFeatures() && <FeaturesBanner /> }

			<Toolbar
				ref={ toolbarRef }
				view={ view }
				onViewChange={ onViewChange }
				filter={ filter }
				filters={ filters }
				onFilterChange={ onFilterChange }
				counts={ counts }
				countsPending={ isLoading }
				search={ search }
				onSearchChange={ onSearchChange }
				bulk={ view === 'list' && shownCount > 0 ? <BulkBar selection={ selection } /> : null }
			/>
			<div ref={ listStartRef } className={ styles[ 'list-start' ] } aria-hidden="true" />

			{ ( moduleTag || hasModulesFallback ) && (
				<Stack
					direction="row"
					align="center"
					gap="md"
					wrap="wrap"
					className={ styles[ 'modules-navigation' ] }
				>
					{ moduleTag && (
						<>
							<span>
								{ sprintf(
									/* translators: %s is a module tag name from the classic Modules screen, such as "Writing". */
									__( 'Tag: %s', 'jetpack-my-jetpack' ),
									moduleTag
								) }
							</span>
							<Link
								className={ styles[ 'link-button' ] }
								render={ <button type="button" /> }
								onClick={ clearModuleTag }
							>
								{ __( 'Clear tag', 'jetpack-my-jetpack' ) }
							</Link>
						</>
					) }
					{ hasModulesFallback && (
						<Link href={ classicUrl } className={ styles[ 'classic-link' ] }>
							{ __( 'Classic Modules list', 'jetpack-my-jetpack' ) }
						</Link>
					) }
				</Stack>
			) }

			{ /* Always rendered, so a screen reader is listening before the count changes. */ }
			<p className="screen-reader-text" role="status">
				{ sprintf(
					/* translators: %d is how many features the filter or search matched. */
					_n( '%d feature shown', '%d features shown', shownCount, 'jetpack-my-jetpack' ),
					shownCount
				) }
			</p>

			{ view === 'list' && shownCount > 0 && <UnswitchableNote /> }

			{ shownCount === 0 && ! settling && (
				<FeaturesEmptyState
					search={ search }
					filter={ moduleTag ? 'all' : filter }
					hasCatalog={ mainFeatures.features.length > 0 }
					onFilterChange={ onFilterChange }
				/>
			) }
			{ visible.length > 0 &&
				( view === 'list' ? (
					<FeatureList states={ visible } onOpen={ openFeature } selection={ selection } />
				) : (
					<div className={ styles[ 'feature-grid' ] }>
						{ visible.map( state => (
							<FeatureItem key={ state.feature.slug } state={ state } onOpen={ openFeature } />
						) ) }
					</div>
				) ) }

			{ pointer && <MenuPointer target={ pointer } onDismiss={ dismissPointer } /> }
			<MoreFeatures
				groups={ visibleMore }
				selection={ selection }
				jetpack={ mainFeatures.jetpack }
				isList={ view === 'list' }
				isNarrowed={ filter !== 'all' || Boolean( search ) || Boolean( moduleTag ) }
				isSearching={ Boolean( search ) }
			/>

			{ open && (
				<FeatureModal
					state={ open }
					previous={ openIndex > 0 ? stepOrder[ openIndex - 1 ] : undefined }
					next={ openIndex >= 0 ? stepOrder[ openIndex + 1 ] : undefined }
					position={ openIndex + 1 }
					total={ stepOrder.length }
					onStep={ stepFeature }
					onClose={ closeFeature }
				/>
			) }
		</section>
	);
}
