export {
	getComparisonRangeFromPreset,
	isComparisonPresetId,
	toComparisonPresetId,
	type DateRange,
	type ComparisonPresetId,
} from './get-comparison-range';
export type { ComparisonRangeOptions } from './get-comparison-range';

/**
 * Re-exported so a consumer naming a `DateRange` bound does not have to take a
 * direct dependency on `@date-fns/tz`.
 */
export type { TZDate } from '@date-fns/tz';

export {
	createTZDateFromParts,
	toLocalTZ,
	formatToTimezoneNaiveString,
	dateToISOStringWithTZ,
	startOfDayTZ,
	endOfDayTZ,
} from './tz';

export { formatRelativeSince } from './relative-since';

export { INTERVAL_TYPES, isIntervalType, type IntervalType } from './interval';

export { getDateRangeSpan, type DateRangeSpan, type DateRangeSpanUnit } from './date-range-span';

export {
	bucketStepId,
	parseDateStepId,
	type DateStepId,
	type StepDirection,
} from './step-date-range';
export { planDateStep, type DateStep, type DateStepContext } from './plan-date-step';

export { drillDateRange, isDrillableInterval, type DrillableInterval } from './drill-date-range';

export { toBucketStamp, resolveBucketStamp } from './bucket-stamp';

export { isRepeatedHour } from './repeated-hour';

export {
	clipBucketToRange,
	getRangeBuckets,
	type DayRange,
	type RangeBucket,
	type RangeBucketPeriod,
} from './range-buckets';

export { parseSiteDateTime } from './site-datetime';

export { readSiteTimestamp, type SiteTimestamp, type TimestampParts } from './site-timestamp';

export { reportingTimeZone, localTZDate, dateToISOStringWithLocalTZ } from './reporting-time-zone';

export { calendarTimeZone, type CalendarTimeZone } from './calendar-time-zone';

export {
	formatDatePartWithTime,
	getDateIntervalDateParts,
	getDatePart,
	parseExactLabel,
	type DateIntervalDateParts,
	type DateIntervalPeriod,
} from './date';

export {
	// Constants
	SELECTABLE_PRESETS,
	PRESET_TODAY,
	PRESET_YESTERDAY,
	PRESET_LAST_24_HOURS,
	PRESET_LAST_7_DAYS,
	PRESET_LAST_30_DAYS,
	PRESET_LAST_90_DAYS,
	PRESET_LAST_365_DAYS,
	PRESET_MONTH_TO_DATE,
	PRESET_LAST_MONTH,
	PRESET_YEAR_TO_DATE,
	PRESET_LAST_12_MONTHS,
	PRESET_LAST_YEAR,
	PRESET_LAST_3_YEARS,
	PRESET_CUSTOM,
	PRESET_ALL_TIME,
	MENU_SURFACE_PRESETS,
	MENU_SURFACE_PRESET_GROUPS,
	QUICK_SURFACE_PRESETS,
	MENU_SURFACE_PRESETS_WITH_ALL_TIME,
	YEAR_PRESET_PREFIX,

	// Guards
	isSelectablePreset,
	isPrimaryPreset,
	isYearPresetId,
	isYearSurfacePresetId,

	// Year preset ID helpers
	toYearPresetId,
	getPresetYear,

	// Types
	type SelectablePresetId,
	type QuickSurfacePresetId,
	type PrimaryPresetId,
	type ComputablePresetId,
	type YearPresetId,
	type YearSurfacePresetId,

	// Primary presets
	PRESET_DEFINITIONS,
	DEFAULT_YEAR_SURFACE_COUNT,
	getPresetLabel,
	getDefaultDateRangePresets,
	getMenuSurfacePresetGroups,
	getQuickSurfacePresets,
	getYearSurfacePresets,
	computePrimaryRange,
	type DateRangePreset,
	type YearSurfaceOptions,
	type AllTimeRangeOptions,
	type QuickSurfaceOptions,

	// Comparison presets
	findComparisonOption,
	getComparisonOptions,
	type ComparisonOption,
} from './presets';
