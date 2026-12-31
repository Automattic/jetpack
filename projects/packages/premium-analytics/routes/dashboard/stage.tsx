import { currentUserCan } from '@automattic/jetpack-script-data';
import {
	DASHBOARD_PREFERENCES_SCOPE,
	orderSections,
	PeriodChangeSignalProvider,
	queryClient,
	ReportScopeProvider,
} from '@jetpack-premium-analytics/data';
import {
	PRESET_CUSTOM,
	PRESET_LAST_30_DAYS,
	computePrimaryRange,
} from '@jetpack-premium-analytics/datetime';
import { StatsErrorBoundary } from '@jetpack-premium-analytics/error-reporting';
import {
	Icon,
	JetpackFooter,
	Spinner,
	Stack,
	VisuallyHidden,
} from '@jetpack-premium-analytics/externals';
import { jetpack } from '@jetpack-premium-analytics/icons';
import {
	DashboardWidgetHostProvider,
	usePeriodHost,
	useReportDateFilters,
} from '@jetpack-premium-analytics/routing';
import { useSyncStatus } from '@jetpack-premium-analytics/site-sync';
import {
	DateFiltersPanel,
	DateIntervalDropdown,
	DateYearFilter,
	OnboardingWelcomeModal,
	PeriodChangeStatus,
	SectionHeader,
	SectionTabPanel,
	SectionTabs,
	StatsBreadcrumbs,
} from '@jetpack-premium-analytics/ui';
import {
	canSendFeedback,
	DashboardSectionProvider,
	PromoCard,
	StatsOptionsMenu,
	ResetLayoutAction,
	TrackingPageProvider,
	useHostLinkSearch,
	usePromoSlot,
	joinLayoutTypes,
	useTrackCustomize,
	useTrackEvent,
	useTrackedDateRangeApply,
	useTrackView,
} from '@jetpack-premium-analytics/widgets-toolkit';
import { Page } from '@wordpress/admin-ui';
import { useViewportMatch } from '@wordpress/compose';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { WidgetDashboard } from '@wordpress/widget-dashboard';
import clsx from 'clsx';
import { useDateWindowNotice } from '../date-window-notice';
import {
	getConnectionlessSectionSlugs,
	isPremiumAnalyticsInitialSyncFinished,
	isPremiumAnalyticsSiteConnected,
} from '../site-readiness';
import { useDateLimits } from '../use-date-limits';
import { useWidgetModules } from '../use-widget-modules';
import { useWidgetModuleResolver, useWidgetTypesWithI18n } from '../widget-module-i18n';
import {
	ConnectSection,
	DashboardNotices,
	FeedbackBanner,
	OnboardingTour,
	onboardingTourSteps,
	LockedSection,
	RefreshFailureNotice,
	SectionNotice,
	SectionSyncNotice,
} from './components';
import {
	historyWindowNoticeHoldsUpgrade,
	HistoryWindowNotice,
} from './components/history-window-notice';
import {
	buildWidgetTypeRenames,
	DASHBOARD_GRID,
	DATE_FILTER_YEAR,
	getInsertableWidgetTypeNames,
	hasStoreSection,
	isSectionAwaitingSync,
	offersDateComparison,
	resolveSectionHeading,
	resolveSectionId,
} from './config';
import {
	useActiveSection,
	useDashboardPolicy,
	useDashboardSectionLayout,
	useDashboardSections,
	useLockedSectionLayout,
	useOnboarding,
	useRememberAppliedPreset,
	useSectionDateFilter,
} from './hooks';
import './overlay-focus-ring.scss';
import { dateWindowForSectionSwitch } from './section-date-window';
import styles from './stage.module.scss';
import type { OnboardingTourStep } from './components/onboarding-tour';
import type { OnboardingFlow } from './hooks/use-onboarding';
import type { DateRange, YearSurfacePresetId } from '@jetpack-premium-analytics/datetime';
import type { DashboardWidget } from '@wordpress/widget-dashboard';
import type { JSX } from 'react';

// The section whose widgets lock before the plan's history window.
const HISTORY_WINDOW_SECTION = 'traffic';

/**
 * The promo registered for the end of a section, if any.
 *
 * @param {object} props         - The component props.
 * @param {string} props.section - The section the promo attaches to.
 * @return {JSX.Element} The promo's slot, empty when none applies.
 */
function SectionFooterPromo( { section }: { section: string } ): JSX.Element {
	const promo = usePromoSlot( 'section-footer', section );

	// Stays mounted when the promo goes: a dismissed card parks focus on this element.
	return (
		<div className={ styles.sectionFooterPromo }>{ promo && <PromoCard promo={ promo } /> }</div>
	);
}

/**
 * Premium Analytics dashboard page stage component.
 *
 * @return {JSX.Element} The Premium Analytics dashboard.
 */
function Dashboard(): JSX.Element {
	const { sections, hasResolved: hasResolvedSections } = useDashboardSections();
	const [ editMode, setEditMode ] = useState( false );
	// At 480px and under there is no room for the title lockup beside a full row of
	// actions: the actions hold their width and the page icon cannot shrink, so the
	// lockup stands down rather than being painted over (STATS-630). Only while
	// customizing, since at rest the actions leave it room.
	const isCrowdedHeader = useViewportMatch( 'mobile', '<' );
	const hasTightHeader = isCrowdedHeader && editMode;
	const switchSearch = useCallback(
		( id: string, search: Record< string, unknown > ) =>
			dateWindowForSectionSwitch(
				id,
				sections.find( section => section.slug === id ),
				search
			),
		[ sections ]
	);
	const [ activeSection, setActiveSection, isSectionCommitted ] = useActiveSection(
		sections,
		switchSearch
	);
	const widgetModules = useWidgetModules();
	const widgetTypeRenames = useMemo(
		() => buildWidgetTypeRenames( widgetModules ),
		[ widgetModules ]
	);
	const [ layout, setLayout, resetLayout ] = useDashboardSectionLayout(
		activeSection,
		sections,
		widgetTypeRenames
	);
	const activeSectionRecord = sections.find( section => section.slug === activeSection );
	// The order the reader is trying in the Arrange tabs dialog: the tab bar alone follows it.
	const [ previewOrder, setPreviewOrder ] = useState< string[] >();
	// Keyed by the URL-facing slug the active section state uses, not the namespaced id.
	const sectionTabs = useMemo(
		() =>
			orderSections( sections, previewOrder ?? [] ).map( ( { slug, label } ) => ( {
				id: slug,
				label,
			} ) ),
		[ sections, previewOrder ]
	);
	const arrangeableTabs = useMemo(
		() => ( {
			scope: DASHBOARD_PREFERENCES_SCOPE,
			items: sections.map( ( { slug, label } ) => ( { slug, label } ) ),
			onPreview: setPreviewOrder,
		} ),
		[ sections ]
	);

	// The inserter offers the active section's default layout types plus those it declares insertable.
	const insertableWidgetTypes = useMemo(
		() => getInsertableWidgetTypeNames( activeSectionRecord ? [ activeSectionRecord ] : [] ),
		[ activeSectionRecord ]
	);

	/*
	 * The watcher runs at the dashboard level, not inside the notice below, so the
	 * sync starts as soon as the dashboard opens rather than when the section is visited.
	 */
	const isSyncFinished = isPremiumAnalyticsInitialSyncFinished();
	// While disconnected, a tab that needs the connection shows a connect prompt, and the Stats chrome stays off.
	const isSiteConnected = isPremiumAnalyticsSiteConnected();
	const connectionlessSections = getConnectionlessSectionSlugs();
	const needsConnection = ( slug: string ) =>
		! isSiteConnected && ! connectionlessSections.includes( slug );
	// Sync needs the connection, so a disconnected site neither watches it nor waits on it.
	const isAwaitingSync = ( section: ( typeof sections )[ number ] ) =>
		isSiteConnected && isSectionAwaitingSync( section, isSyncFinished );
	const sectionsAwaitSync = sections.some( isAwaitingSync );
	// The sync routes take manage_options; anyone else would only collect 403s.
	const canRunSync = currentUserCan( 'manage_options' );
	const {
		data: syncStatus,
		error: syncError,
		isComplete: isSyncComplete,
		triggerSync,
	} = useSyncStatus( { enabled: sectionsAwaitSync && canRunSync, autoStart: true } );

	const [ isRetryingSync, setIsRetryingSync ] = useState( false );
	const retrySync = useCallback( async () => {
		setIsRetryingSync( true );
		try {
			await triggerSync();
		} finally {
			setIsRetryingSync( false );
		}
	}, [ triggerSync ] );

	// Widgets that rendered mid-sync cached numbers the sync has since filled in.
	useEffect( () => {
		if ( isSyncComplete ) {
			queryClient.invalidateQueries( { queryKey: [ 'reports' ] } );
		}
	}, [ isSyncComplete ] );

	const resolveWidgetModule = useWidgetModuleResolver( widgetModules );

	const trackEvent = useTrackEvent();
	const trackCustomize = useTrackCustomize( 'dashboard', activeSection );
	// Every way into and out of edit mode arrives here: the menu below, the command
	// palette, an empty layout, and the dashboard's own Cancel and Done.
	const onEditChange = useCallback(
		( nextEditMode: boolean ) => {
			if ( nextEditMode ) {
				trackCustomize.start();
			} else {
				trackCustomize.exit();
			}
			setEditMode( nextEditMode );
		},
		[ trackCustomize ]
	);
	const startCustomizing = useCallback( () => onEditChange( true ), [ onEditChange ] );
	const onLayoutChange = useCallback(
		( nextLayout: DashboardWidget[] ) => {
			trackCustomize.layoutChange( layout, nextLayout );
			setLayout( nextLayout );
		},
		[ layout, setLayout, trackCustomize ]
	);
	const { lockedSection, visibleLayout, onVisibleLayoutChange, isHiddenWidget } =
		useLockedSectionLayout( activeSection, layout, onLayoutChange );
	const isSectionLocked = !! lockedSection;
	const dashboardPolicy = useDashboardPolicy( {
		insertableWidgetTypes,
		lockedLayout: isSectionLocked ? visibleLayout : undefined,
		needsConnection: needsConnection( activeSection ),
	} );
	const canCustomizeSection = dashboardPolicy( { operation: 'customize' } );
	// Edit mode survives a tab switch, so leave it on arriving at a section that cannot be arranged.
	// The exit is recorded against the section arrived at, as Done after any tab switch is.
	useEffect( () => {
		if ( editMode && ! canCustomizeSection ) {
			onEditChange( false );
		}
	}, [ editMode, canCustomizeSection, onEditChange ] );

	// Recorded with the widgets the tab arrives with, so a tab's view counts its widgets' views.
	useTrackView(
		'jetpack_premium_analytics_section_view',
		hasResolvedSections && isSectionCommitted ? activeSection : null,
		{
			surface: 'dashboard',
			section: activeSection,
			widget_types: needsConnection( activeSection ) ? '' : joinLayoutTypes( visibleLayout ),
		}
	);

	const resetToDefault = useCallback( () => {
		trackCustomize.reset();
		// A locked section resets only what it shows, so an upgrade brings back the rest as arranged.
		resetLayout( isHiddenWidget );
		setEditMode( false );
	}, [ isHiddenWidget, resetLayout, trackCustomize ] );

	// Only the widgets this section renders need metadata at boot; the full registry
	// waits for edit mode. `null` until sections resolve, since the layout is empty until then.
	const [ widgetTypes, isResolvingWidgetTypes ] = useWidgetTypesWithI18n( widgetModules, {
		visibleNames: hasResolvedSections ? visibleLayout.map( widget => widget.type ) : null,
		includeAll: editMode,
	} );

	const { dateLimits, offersComparison: limitsOfferComparison } = useDateLimits( {
		section: activeSection,
	} );

	useDateWindowNotice();
	const lockedIntervals = dateLimits?.lockedIntervals;

	/*
	 * Date-range state lives in the URL search params; the controller stages edits
	 * locally and commits on Apply, so widgets re-fetch only on commit.
	 */
	const dateFilters = useReportDateFilters( '/', { dateLimits } );

	/*
	 * Also reconciles the preset in the URL with the resolved surface, so a section
	 * switch never leaves the visible control unable to represent the selection.
	 */
	const dateFilterSurface = useSectionDateFilter(
		activeSectionRecord,
		dateFilters,
		isSectionCommitted
	);

	// Server-driven, like the surface above, and only where the date limits have room for one.
	const offersComparison =
		offersDateComparison( dateFilterSurface, activeSectionRecord?.date_filter_options ) &&
		limitsOfferComparison;

	// The tour's anchors, handed in by the elements below once they mount.
	const [ optionsMenuFrame, setOptionsMenuFrame ] = useState< HTMLDivElement | null >( null );
	const [ controlsAnchor, setControlsAnchor ] = useState< HTMLDivElement | null >( null );
	const [ widgetsFrame, setWidgetsFrame ] = useState< HTMLDivElement | null >( null );
	const [ tabListFrame, setTabListFrame ] = useState< HTMLDivElement | null >( null );
	const tourAnchors = {
		// Every tile is a section; the grid draws them in layout order.
		firstWidget: widgetsFrame?.querySelector( 'section' ) ?? null,
		dateControls: controlsAnchor,
		optionsMenu: optionsMenuFrame?.querySelector( 'button' ) ?? null,
		sectionTabs: tabListFrame?.querySelector( '[role="tablist"]' ) ?? null,
	};
	// A step without its anchor is left out, so the counter counts what is on the page.
	const tourStepsFor = ( flow: OnboardingFlow ) =>
		onboardingTourSteps( tourAnchors, {
			withFeedback: canSendFeedback(),
			flow,
			withCustomize: canCustomizeSection,
			withComparison: offersComparison,
		} ).filter( step => step.anchor );
	// Built every render rather than memoized: the anchors are looked up fresh, since the
	// first widget mounts after its frame.
	const tourStepsByFlow: Record< OnboardingFlow, OnboardingTourStep[] > = {
		stats: tourStepsFor( 'stats' ),
		store: tourStepsFor( 'store' ),
		'stats-and-store': tourStepsFor( 'stats-and-store' ),
	};

	const defaultSection = resolveSectionId( undefined, sections );

	// The journey introduces the default section at rest: not another tab, and
	// not while the reader is already customizing.
	const onboarding = useOnboarding( {
		enabled:
			isSiteConnected && hasResolvedSections && ! editMode && activeSection === defaultSection,
		hasStoreSection: hasStoreSection( sections ),
		stepCounts: {
			stats: tourStepsByFlow.stats.length,
			store: tourStepsByFlow.store.length,
			'stats-and-store': tourStepsByFlow[ 'stats-and-store' ].length,
		},
	} );
	const tourSteps = tourStepsByFlow[ onboarding.flow ];

	// Placement only: the date state is the same either way.
	const showHeaderDateControl =
		activeSectionRecord?.date_filter_options?.with_header_date_control ?? true;
	const showHeaderIntervalControl =
		activeSectionRecord?.date_filter_options?.with_header_interval_control ?? true;

	// A widget can set the period, here or on another section (WOOA7S-2036); once
	// the section shows the period control, it draws attention to the new period.
	const showsPeriodControl =
		showHeaderDateControl && ! editMode && dateFilterSurface !== DATE_FILTER_YEAR;
	const { openPeriod, attention } = usePeriodHost(
		activeSection,
		dateFilters.appliedRange,
		showsPeriodControl,
		dateLimits,
		{ withZoomOut: true }
	);

	const {
		onChange: changeDateRange,
		onComparisonChange: changeComparison,
		onApply: applyDateRange,
		stepping,
		zoomOut,
	} = dateFilters;

	const { trackedOnChange, trackedOnApply } = useTrackedDateRangeApply(
		{
			presetId: dateFilters.presetId,
			range: dateFilters.range,
			interval: dateFilters.interval,
			comparisonPresetId: dateFilters.comparisonPresetId,
			appliedComparisonRange: dateFilters.appliedComparisonRange,
		},
		{
			surface: 'dashboard',
			section: activeSection,
			offersComparison,
			lockedIntervals,
		}
	);
	const {
		onChange: rememberOnChange,
		onComparisonChange: rememberOnComparisonChange,
		onApply: rememberOnApply,
	} = useRememberAppliedPreset();
	const onDateChange = useCallback< typeof changeDateRange >(
		( ...args ) => {
			changeDateRange( ...args );
			trackedOnChange( ...args );
			rememberOnChange( ...args );
		},
		[ changeDateRange, trackedOnChange, rememberOnChange ]
	);
	const onDateApply = useCallback( () => {
		applyDateRange();
		trackedOnApply();
		rememberOnApply();
	}, [ applyDateRange, trackedOnApply, rememberOnApply ] );

	const appliedCompareFrom = offersComparison
		? dateFilters.appliedComparisonRange?.from
		: undefined;

	// Through the picker's handlers, so it is tracked and remembered like a pick.
	// `commit()` reads what `onChange` staged in the same tick, so this lands as one navigation.
	const viewRecentDays = useCallback( () => {
		const range = computePrimaryRange( PRESET_LAST_30_DAYS, dateFilters.timeZone );
		if ( range ) {
			onDateChange( range, PRESET_LAST_30_DAYS );
			onDateApply();
		}
	}, [ dateFilters.timeZone, onDateChange, onDateApply ] );

	const onComparisonChange = useCallback< typeof changeComparison >(
		( range, presetId ) => {
			changeComparison( range, presetId );
			rememberOnComparisonChange( range, presetId );
		},
		[ changeComparison, rememberOnComparisonChange ]
	);
	// A step applies at once and is tracked like a range the reader picked. It
	// never changes the remembered preset: turning the page is not picking one.
	const stepDateRange = stepping.onStep;
	const onDateStep = useCallback< typeof stepDateRange >(
		direction => {
			const stepped = stepDateRange( direction );

			if ( stepped ) {
				trackedOnChange( stepped.range, stepped.presetId, {
					exactRange: true,
					interval: stepped.interval,
					trigger: 'arrow',
				} );
				trackedOnApply();
			}

			return stepped;
		},
		[ stepDateRange, trackedOnChange, trackedOnApply ]
	);
	const dateStepping = useMemo(
		() => ( { ...stepping, onStep: onDateStep } ),
		[ stepping, onDateStep ]
	);
	// Zooming back out applies at once too, and is tracked the same way.
	const zoomOutOfPeriod = zoomOut?.onZoomOut;
	const onDateZoomOut = useCallback( () => {
		const zoomed = zoomOutOfPeriod?.();

		if ( zoomed ) {
			trackedOnChange( zoomed.range, zoomed.presetId, {
				exactRange: true,
				interval: zoomed.interval,
				trigger: 'zoom_out',
			} );
			trackedOnApply();
		}
	}, [ zoomOutOfPeriod, trackedOnChange, trackedOnApply ] );
	const dateZoomOut = useMemo(
		() => zoomOut && { ...zoomOut, onZoomOut: onDateZoomOut },
		[ zoomOut, onDateZoomOut ]
	);
	// A period a widget opens applies at once as well, as the custom range it commits.
	const onOpenPeriod = useCallback< typeof openPeriod >(
		( range, options ) => {
			openPeriod( range, options );
			trackedOnChange( range, PRESET_CUSTOM, { exactRange: true, trigger: 'widget' } );
			trackedOnApply();
		},
		[ openPeriod, trackedOnChange, trackedOnApply ]
	);

	/*
	 * The year surface applies on click — no Apply step of its own — so stage and
	 * commit together, the way `DatePeriodDropdown` applies a period.
	 */
	const selectYear = useCallback(
		( range: DateRange, presetId: YearSurfacePresetId ) => {
			onDateChange( range, presetId );
			onDateApply();
		},
		[ onDateChange, onDateApply ]
	);

	// The year surface still measures: its pills collapse into a select where the
	// header row runs short, and the row is what it has to measure, not the body.
	const [ headerElement, setHeaderElement ] = useState< HTMLDivElement | null >( null );
	// Ignore the unmount. Tab panels overlap for a frame, so the outgoing
	// header would otherwise overwrite the incoming one with null (WOOA7S-2066).
	const setHeaderRef = useCallback( ( el: HTMLDivElement | null ) => {
		if ( el ) {
			setHeaderElement( el );
		}
	}, [] );

	// WidgetDashboard treats a transiently-empty layout as "no widgets" and
	// force-opens edit mode, so it must not mount before the sections resolve.
	if ( ! hasResolvedSections ) {
		return (
			<Stack justify="center" align="center" className={ styles.loading }>
				<Spinner />
			</Stack>
		);
	}

	/*
	 * Tab panels unmount when unfocused, so only the active section's header renders
	 * and one set of controls suffices; an opted-out section renders none at all.
	 * Gone while customizing: reading controls take no part in arranging a layout,
	 * and Done or Cancel bring them back over the applied range.
	 */
	let dateControls: JSX.Element | null = null;

	if ( showHeaderDateControl && ! editMode ) {
		dateControls =
			dateFilterSurface === DATE_FILTER_YEAR ? (
				/*
				 * The interval control is composed here rather than inside
				 * `DateYearFilter`, which stays the preset surface alone.
				 */
				<Stack direction="row" align="center" gap="sm">
					{ /*
					 * `startYear` is omitted: nothing here knows how far back data goes, so the
					 * surface falls back to `DEFAULT_YEAR_SURFACE_COUNT`.
					 */ }
					<DateYearFilter
						value={ dateFilters.appliedPresetId }
						onSelect={ selectYear }
						timeZone={ dateFilters.timeZone }
						containerElement={ headerElement }
					/>

					{ showHeaderIntervalControl && (
						<DateIntervalDropdown
							options={ dateFilters.intervalOptions }
							lockedOptions={ dateFilters.lockedIntervalOptions }
							lockUpsell={ dateLimits?.intervalUpsell }
							value={ dateFilters.interval }
							onChange={ dateFilters.onIntervalChange }
						/>
					) }
				</Stack>
			) : (
				/*
				 * Report pages mount this same panel over records tables, which have no
				 * interval, so the control is asked for rather than implied.
				 */
				<DateFiltersPanel
					{ ...dateFilters }
					onChange={ onDateChange }
					onComparisonChange={ onComparisonChange }
					onApply={ onDateApply }
					stepping={ dateStepping }
					zoomOut={ dateZoomOut }
					withIntervalControl={ showHeaderIntervalControl }
					attentionId={ attention?.id }
				/>
			);
	}

	return (
		<>
			<PeriodChangeStatus periodChange={ attention } />
			{ /*
			 * Declared once for widgets below: hiding the control doesn't strip the params,
			 * so a widget reading them off the URL could show a comparison the reader can't see.
			 */ }
			<ReportScopeProvider
				offersComparison={ offersComparison }
				openPeriod={ onOpenPeriod }
				dateLimits={ dateLimits }
			>
				{ /* Outside the dashboard: the inserter mounts beyond `children`. */ }
				<DashboardWidgetHostProvider useLinkSearch={ useHostLinkSearch }>
					<WidgetDashboard.Policy canPerform={ dashboardPolicy }>
						<WidgetDashboard
							widgetTypes={ widgetTypes }
							isResolvingWidgetTypes={ isResolvingWidgetTypes }
							resolveWidgetModule={ resolveWidgetModule }
							layout={ visibleLayout }
							onLayoutChange={ onVisibleLayoutChange }
							onLayoutReset={ resetLayout }
							gridSettings={ DASHBOARD_GRID }
							editMode={ editMode }
							onEditChange={ onEditChange }
						>
							<Page
								visual={ hasTightHeader ? undefined : <Icon icon={ jetpack } /> }
								breadcrumbs={
									hasTightHeader ? (
										<VisuallyHidden>
											<StatsBreadcrumbs isRoot />
										</VisuallyHidden>
									) : (
										<StatsBreadcrumbs isRoot />
									)
								}
								actions={
									<Stack direction="row" gap={ isCrowdedHeader ? 'xs' : 'sm' }>
										{ /* At rest these would add a second Customize beside the menu's. */ }
										{ editMode && (
											<>
												<WidgetDashboard.Actions />
												<ResetLayoutAction onReset={ resetToDefault } />
											</>
										) }
										<Stack ref={ setOptionsMenuFrame } direction="row">
											{ /* Outside the section panels, so the menu's links name the tab to return to. */ }
											<DashboardSectionProvider section={ activeSection }>
												<StatsOptionsMenu
													isSiteConnected={ isSiteConnected }
													isCustomizing={ editMode }
													onCustomize={
														editMode || ! canCustomizeSection ? undefined : startCustomizing
													}
													tabs={ arrangeableTabs }
												/>
											</DashboardSectionProvider>
										</Stack>
									</Stack>
								}
								className={ clsx( styles.dashboard, hasTightHeader && styles.tightHeader ) }
							>
								<SectionTabs
									tabs={ sectionTabs }
									value={ activeSection }
									onChange={ setActiveSection }
									rootClassName={ styles.sections }
									tabListRef={ setTabListFrame }
								>
									{ sections.map( section => (
										<SectionTabPanel
											key={ section.slug }
											value={ section.slug }
											className={ styles.content }
										>
											<SectionHeader
												ref={ setHeaderRef }
												title={ resolveSectionHeading( section ) }
												pinned
												controlsRef={ setControlsAnchor }
											>
												{ needsConnection( section.slug ) ? null : dateControls }
											</SectionHeader>

											{ /* Widgets query the committed URL, which keeps the last tab's window until a switch lands. */ }
											{ activeSection === section.slug && needsConnection( section.slug ) && (
												<ConnectSection />
											) }
											{ activeSection === section.slug &&
											isSectionCommitted &&
											! needsConnection( section.slug ) ? (
												<DashboardSectionProvider section={ section.slug }>
													<div className={ styles.body } data-testid="section-body">
														<RefreshFailureNotice />
														{ ! editMode && isSiteConnected && (
															<DashboardNotices
																withoutFreeSiteUpgrade={
																	section.slug === HISTORY_WINDOW_SECTION &&
																	historyWindowNoticeHoldsUpgrade(
																		dateFilters.appliedRange.from,
																		appliedCompareFrom
																	)
																}
															/>
														) }

														{ /* Behind the onboarding journey: it introduces the tabs
														     the banner asks about. */ }
														<FeedbackBanner
															enabled={
																isSiteConnected &&
																canSendFeedback() &&
																! editMode &&
																section.slug === defaultSection &&
																onboarding.phase === 'closed'
															}
														/>

														{ isAwaitingSync( section ) && ! isSyncComplete ? (
															<SectionSyncNotice
																canRunSync={ canRunSync }
																percentage={ syncStatus?.percentage ?? 0 }
																hasError={ !! syncError }
																onRetry={ retrySync }
																isRetrying={ isRetryingSync }
															/>
														) : (
															section.notice && <SectionNotice message={ section.notice } />
														) }

														{ ! editMode && section.slug === HISTORY_WINDOW_SECTION && (
															<HistoryWindowNotice
																from={ dateFilters.appliedRange.from }
																compareFrom={ appliedCompareFrom }
																onViewRecent={ viewRecentDays }
															/>
														) }

														{ ! isSectionLocked && <WidgetDashboard.NoWidgetsState /> }
														<div ref={ setWidgetsFrame }>
															<TrackingPageProvider
																surface="dashboard"
																section={ section.slug }
																record={ trackEvent }
															>
																<WidgetDashboard.Widgets className={ styles.widgets } />
															</TrackingPageProvider>
														</div>
														{ isSectionLocked && <LockedSection section={ section.slug } /> }
														{ ! editMode && ! isSectionLocked && (
															<SectionFooterPromo section={ section.slug } />
														) }
													</div>
												</DashboardSectionProvider>
											) : null }
										</SectionTabPanel>
									) ) }

									<JetpackFooter />
								</SectionTabs>

								<WidgetDashboard.Commands />

								<OnboardingWelcomeModal
									open={ onboarding.phase === 'modal' }
									variant={ onboarding.flow }
									onStart={ onboarding.start }
									onDismiss={ onboarding.dismiss }
								/>
								{ onboarding.phase === 'tour' && (
									<OnboardingTour
										steps={ tourSteps }
										current={ onboarding.step }
										onNext={ onboarding.next }
										onDismiss={ onboarding.dismiss }
									/>
								) }
							</Page>
						</WidgetDashboard>
					</WidgetDashboard.Policy>
				</DashboardWidgetHostProvider>
			</ReportScopeProvider>
		</>
	);
}

/**
 * Route stage wrapper: the signal provider sits above the dashboard so a widget
 * and the header, which both read it, share one.
 *
 * @return The dashboard page.
 */
export function stage(): JSX.Element {
	return (
		<StatsErrorBoundary>
			<PeriodChangeSignalProvider>
				<Dashboard />
			</PeriodChangeSignalProvider>
		</StatsErrorBoundary>
	);
}
