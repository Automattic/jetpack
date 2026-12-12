/**
 * External dependencies
 */
import {
	ReportScopeProvider,
	useReportScope,
	chartInterval,
	deriveComparisonRange,
	getDefaultPreset,
	getDefaultReportParams,
	hasComparisonEnabled,
	intervalMenuOptions,
	normalizeReportParams,
	useScopeLockedIntervals,
	useSiteDay,
	type StatsPeriod,
} from '@jetpack-premium-analytics/data';
import {
	type ComparisonPresetId,
	type IntervalType,
	MENU_SURFACE_PRESET_GROUPS,
	PRESET_CUSTOM,
	QUICK_SURFACE_PRESETS,
	type QuickSurfacePresetId,
	parseSiteDateTime,
	reportingTimeZone,
	type DateRange,
	type PrimaryPresetId,
} from '@jetpack-premium-analytics/datetime';
import {
	decodeDateSearchParam,
	encodeDateToSearchParam,
	encodeRangeToSearchParams,
	hasPrimaryDateDraft,
	useStagedValue,
} from '@jetpack-premium-analytics/routing';
import { DateFiltersPanel, type DateControlTriggerProps } from '@jetpack-premium-analytics/ui';
import { __ } from '@wordpress/i18n';
import { useCallback, useEffect, useMemo, useRef } from 'react';
/**
 * Internal dependencies
 */
import { WIDGET_HEADER_TRIGGER_PROPS } from '../helpers/widget-header-trigger';
import type { DataFormControlProps } from '@jetpack-premium-analytics/externals';
import type { WidgetAttributeField } from '@wordpress/widget-primitives';

/*
 * The editor lives here rather than in widgets-toolkit so widget metadata
 * modules can consume it through this package's script module: the toolkit is
 * bundled-from-source and its scss graph cannot enter the widget metadata build.
 *
 * The control renders as host chrome outside the widget tree, where `WidgetRootContext`
 * is unreachable, so it reads the default preset from `getDefaultPreset()` instead.
 */

type ReportParams = NonNullable< Parameters< typeof normalizeReportParams >[ 0 ] >;

export type ReportParamsFieldAttributes = {
	reportParams: ReportParams;
	/**
	 * Where the All time preset starts, as the report returns the entity's publication
	 * date. A host rendering the field as page chrome passes it in the item; a widget
	 * instance never persists it.
	 */
	allTimeStart?: string;
};

/**
 * How fine the widget's report is. The control offers nothing the report cannot
 * fill: a window with no data behind it, or a bucket the chart would clamp away.
 */
export type ReportGrain = {
	/**
	 * The quick presets to offer, in display order. Defaults to every rolling window.
	 */
	presetIds?: readonly QuickSurfacePresetId[];

	/**
	 * The bucket sizes the widget's chart draws — the same list it clamps against.
	 * Only affects the interval control.
	 */
	periods?: readonly [ StatsPeriod, ...StatsPeriod[] ];
};

type ReportParamsFieldOptions = {
	/**
	 * Whether to offer the chart bucket control.
	 */
	withIntervalControl?: boolean;

	/**
	 * How fine the widget's report is.
	 */
	grain?: ReportGrain;
	/** Omit to inherit the host's scope. */
	offersComparison?: boolean;
};

/**
 * The params a widget that owns its date range starts on, clamped to its grain.
 *
 * The default follows the reader's header preset, which can be one the widget does
 * not offer, such as `today`: a report with no sub-daily bucket draws it as one point.
 *
 * @param grain           - How fine the widget's report is.
 * @param grain.presetIds - The windows the widget offers.
 * @return The starting report params.
 */
export function defaultReportParamsForGrain( { presetIds }: ReportGrain = {} ): ReportParams {
	const { preset } = getDefaultReportParams();

	return presetIds && ! ( presetIds as readonly string[] ).includes( preset )
		? { preset: presetIds[ 0 ] }
		: { preset };
}

// A widget saved before the field existed carries no params; the picker falls
// back to the default preset through `normalizeReportParams`.
const NO_REPORT_PARAMS: ReportParams = {};

/**
 * Build a widget-owned report params field. Called once at module scope, so the
 * component identity is stable across renders.
 *
 * @param {ReportParamsFieldOptions} options - Field options.
 * @return A DataForm control component.
 */
function createReportParamsField( {
	withIntervalControl,
	grain,
	offersComparison = true,
}: ReportParamsFieldOptions = {} ) {
	return function ReportParamsFieldControl(
		props: DataFormControlProps< Partial< ReportParamsFieldAttributes > >
	) {
		const control = (
			<ReportParamsControl
				{ ...props }
				withIntervalControl={ withIntervalControl }
				grain={ grain }
				triggerProps={ WIDGET_HEADER_TRIGGER_PROPS }
			/>
		);

		/*
		 * The host renders this outside the widget tree, so it inherits the section's
		 * scope: on a comparison-enabled section it would offer and save a comparison
		 * the widget body then discards.
		 */
		return offersComparison ? (
			control
		) : (
			<ReportScopeProvider offersComparison={ false }>{ control }</ReportScopeProvider>
		);
	};
}

/**
 * The "Date range" attribute a widget declares to host its own date controls.
 *
 * Options travel through this factory, not the descriptor: dataviews rebuilds a
 * normalized field from a fixed set of keys and drops the rest.
 *
 * @param {ReportParamsFieldOptions} options - Field options.
 * @return The attribute descriptor.
 */
export function reportParamsAttributeField<
	Attributes extends Partial< ReportParamsFieldAttributes >,
>( options: ReportParamsFieldOptions = {} ): WidgetAttributeField< Attributes > {
	return {
		// `Attributes` is unresolved here, so TS cannot see that it carries
		// `reportParams`: the key and the control both need the cast.
		id: 'reportParams' as keyof Attributes & string,
		label: __( 'Date range', 'jetpack-premium-analytics-pkg' ),
		// The host renders a high-relevance field in the widget's own header.
		relevance: 'high',
		Edit: createReportParamsField( options ) as WidgetAttributeField< Attributes >[ 'Edit' ],
	};
}

// The presets a `jpa/report-params` attribute may list as `elements`: the ones the menu can show.
const DECLARABLE_PRESET_IDS: readonly string[] = MENU_SURFACE_PRESET_GROUPS.flat();

/**
 * The `jpa/report-params` control: a date range over the presets the attribute's `elements`
 * list, with All time anchored on the item's `allTimeStart` when it carries one. No bucket
 * control and no comparison: `jpa/report-interval` and `jpa/report-comparison` are those. The
 * attention it draws when a widget sets the period is the host scope's call. The trigger keeps
 * the panel's default look: a page header is not a widget header.
 *
 * @param {DataFormControlProps< Partial< ReportParamsFieldAttributes > >} props - The DataForm control props.
 * @return The control.
 */
export function ReportParamsField(
	props: DataFormControlProps< Partial< ReportParamsFieldAttributes > >
) {
	const { elements } = props.field;
	const { attentionId } = useReportScope();
	const presetIds = useMemo( () => {
		const ids = ( elements ?? [] )
			.map( element => element.value )
			.filter( ( value ): value is QuickSurfacePresetId =>
				DECLARABLE_PRESET_IDS.includes( value )
			);

		return ids.length ? ids : undefined;
	}, [ elements ] );

	return (
		// The scope may offer a comparison to the widgets; its control is another field's.
		<ReportScopeProvider offersComparison={ false }>
			<ReportParamsControl
				{ ...props }
				grain={ presetIds ? { presetIds } : undefined }
				withIntervalControl={ false }
				attentionId={ attentionId }
			/>
		</ReportScopeProvider>
	);
}

function ReportParamsControl( {
	data: attributes,
	onChange,
	withIntervalControl,
	grain,
	attentionId,
	triggerProps,
}: DataFormControlProps< Partial< ReportParamsFieldAttributes > > &
	ReportParamsFieldOptions & {
		attentionId?: number;
		triggerProps?: DateControlTriggerProps;
	} ) {
	const { presetIds, periods } = grain ?? {};
	const committed = attributes?.reportParams ?? NO_REPORT_PARAMS;
	const allTimeStart = useMemo(
		() => parseSiteDateTime( attributes?.allTimeStart ),
		[ attributes?.allTimeStart ]
	);

	const saveReportParams = useCallback(
		( next: ReportParams ) => onChange( { reportParams: next } ),
		[ onChange ]
	);

	const {
		staged: stagedReportParams,
		stage,
		commit,
		revert,
	} = useStagedValue< ReportParams >( committed, saveReportParams );

	const defaultPreset = getDefaultPreset();
	const lockedIntervals = useScopeLockedIntervals();
	// Not memoized below, so subscribing alone re-reads the window when the day changes.
	useSiteDay();

	const reportParams = normalizeReportParams( stagedReportParams, defaultPreset, {
		lockedIntervals,
	} );

	const range = {
		from: decodeDateSearchParam( reportParams.from ),
		to: decodeDateSearchParam( reportParams.to ),
	};

	// What the widget is actually showing. Without it an open draft clears the
	// preset, and the pill row reports no selection at all.
	const appliedParams = normalizeReportParams( committed, defaultPreset );
	// Normalizing reads a custom range as no preset; the menu needs the name to reopen on the calendar.
	const appliedPresetId = committed.preset === PRESET_CUSTOM ? PRESET_CUSTOM : appliedParams.preset;

	const appliedRange = {
		from: decodeDateSearchParam( appliedParams.from ),
		to: decodeDateSearchParam( appliedParams.to ),
	};

	/*
	 * Migrate an instance saved on a window this widget stopped offering: left
	 * alone it highlights no pill, reads "Custom", and keeps a bucket menu scoped
	 * to that window. A custom range or a year is not ours to rewrite.
	 */
	const offeredPresetIds = presetIds as readonly string[] | undefined;
	const { preset: fallbackPreset } = defaultReportParamsForGrain( grain );

	const appliedPreset = appliedParams.preset;
	const isUnofferedPreset =
		!! offeredPresetIds &&
		!! appliedPreset &&
		( QUICK_SURFACE_PRESETS as readonly string[] ).includes( appliedPreset ) &&
		! offeredPresetIds.includes( appliedPreset );

	const hasMigratedPreset = useRef( false );

	useEffect( () => {
		if ( hasMigratedPreset.current || ! isUnofferedPreset || ! fallbackPreset ) {
			return;
		}
		hasMigratedPreset.current = true;
		// A preset alone, the shape `getDefaultReportParams` writes: the stored
		// window and bucket describe a range this widget no longer offers.
		const migrated = { ...committed, preset: fallbackPreset };
		delete migrated.from;
		delete migrated.to;
		delete migrated.interval;
		onChange( { reportParams: migrated } );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ isUnofferedPreset, fallbackPreset ] );

	const stageDateRange = useCallback(
		( nextRange?: DateRange, nextPresetId?: PrimaryPresetId ) => {
			const patch: Partial< ReportParams > = {};

			if ( nextRange?.from && nextRange?.to ) {
				Object.assign(
					patch,
					encodeRangeToSearchParams(
						{ from: nextRange.from, to: nextRange.to },
						{ presetId: nextPresetId }
					)
				);
			}

			if ( nextPresetId ) {
				patch.preset = nextPresetId;
			}

			if ( reportParams.comp === '1' ) {
				const derived = deriveComparisonRange( { ...stagedReportParams, ...patch } );
				if ( derived ) {
					patch.compare_from = derived.compare_from;
					patch.compare_to = derived.compare_to;
					// May differ from the active preset: a preset the new range no
					// longer offers falls back to the previous period.
					patch.compare_preset = derived.compare_preset;
				}
			}

			stage( patch );
		},
		[ stagedReportParams, reportParams.comp, stage ]
	);

	const isDateRangeDirty = useMemo(
		() => hasPrimaryDateDraft( committed, stagedReportParams ),
		[ committed, stagedReportParams ]
	);

	const changeComparisonRange = useCallback(
		( nextComparisonRange?: DateRange, nextComparisonPresetId?: ComparisonPresetId ) => {
			stage( {
				compare_from: encodeDateToSearchParam( nextComparisonRange?.from ),
				compare_to: encodeDateToSearchParam( nextComparisonRange?.to ),
				compare_preset: nextComparisonPresetId,
				comp: nextComparisonRange ? ( '1' as const ) : undefined,
			} );

			// Rides along with an open range draft, so changing the comparison
			// never applies a range the user has not committed.
			if ( ! isDateRangeDirty ) {
				commit();
			}
		},
		[ isDateRangeDirty, commit, stage ]
	);

	// Staged, not committed: a range being drafted has to reshape the menu with
	// it, or the click is dropped on Apply.
	const { options: intervalOptions, lockedOptions: lockedIntervalOptions } = useMemo(
		() =>
			intervalMenuOptions(
				{ preset: reportParams.preset, from: reportParams.from, to: reportParams.to },
				lockedIntervals,
				periods
			),
		[ reportParams.preset, reportParams.from, reportParams.to, periods, lockedIntervals ]
	);

	// Check what the chart draws, through the call the chart itself makes: a
	// stored bucket the widget clamps away is not what is on screen.
	const interval = periods
		? chartInterval( reportParams, periods, lockedIntervals )
		: reportParams.interval;

	const changeInterval = useCallback(
		( nextInterval: IntervalType ) => {
			stage( { interval: nextInterval } );

			// Applies on click, the way the preset pills do — unless a range draft
			// is open, in which case it rides along and commits on Apply.
			if ( ! isDateRangeDirty ) {
				commit();
			}
		},
		[ isDateRangeDirty, commit, stage ]
	);

	return (
		<DateFiltersPanel
			range={ range }
			attentionId={ attentionId }
			appliedPresetId={ appliedPresetId }
			appliedRange={ appliedRange }
			comparisonPresetId={
				hasComparisonEnabled( stagedReportParams ) ? stagedReportParams.compare_preset : undefined
			}
			onChange={ stageDateRange }
			onComparisonChange={ changeComparisonRange }
			onApply={ commit }
			canApply={ isDateRangeDirty }
			onCancel={ revert }
			timeZone={ reportingTimeZone() }
			triggerProps={ triggerProps }
			presetIds={ presetIds }
			allTimeStart={ allTimeStart }
			withIntervalControl={ withIntervalControl }
			interval={ interval }
			intervalOptions={ intervalOptions }
			lockedIntervalOptions={ lockedIntervalOptions }
			onIntervalChange={ changeInterval }
		/>
	);
}
