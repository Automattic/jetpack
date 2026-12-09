# @automattic/jetpack-premium-analytics-data

Data management for Jetpack Premium Analytics with React Query integration.

## Installation

This is an internal package of Jetpack Premium Analytics — it is never
published to npm and is resolved entirely in-tree. It's automatically
available to routes and other internal packages within
`@automattic/jetpack-premium-analytics`, imported via the
`@jetpack-premium-analytics/data` path alias.

```tsx
import {
	AnalyticsQueryClientProvider,
	useReport,
	useStatsTopPosts,
	// ... other exports
} from '@jetpack-premium-analytics/data';
```

## Features

- **React Query Integration**: Built on `@tanstack/react-query` for
  caching and state management
- **Data Processing**: Automatic sanitization of API responses
  (strings → numbers)
- **Comparison Support**: Built-in primary + comparison data fetching
- **TypeScript Support**: Fully typed data structures and API responses
- **Smart Caching**: Automatic cache invalidation and background
  refetching

## Usage

### Setup

```tsx
import { AnalyticsQueryClientProvider } from '@jetpack-premium-analytics/data';

function App() {
	return <AnalyticsQueryClientProvider>{ /* Your app components */ }</AnalyticsQueryClientProvider>;
}
```

### Fetching Data

Every report goes through `useReport`: hand it a query factory and the report
params, and it runs the primary request plus the comparison one when the params
carry a comparison range. The Stats hooks (`useStatsTopPosts`,
`useStatsReferrers`, `useStatsVisits`, …) are built on it, one per endpoint of
the Stats API.

```tsx
import { useStatsTopPosts } from '@jetpack-premium-analytics/data';

function TopPosts( { reportParams } ) {
	const { primary, comparison, hasComparison } = useStatsTopPosts( reportParams );
	// `primary.data` is the sanitized report; `comparison.data` the previous
	// period's when `hasComparison`.
}
```

The WooCommerce report client lives in the WooCommerce Stats package, which
calls `useReport` with its own queries.

## API Reference

### `useReport( queryFactory, params, options? )`

Runs a report's primary query, and its comparison query when `params` carry
`compare_from` / `compare_to`.

**Parameters:**

- `queryFactory`: builds the query definition from the params of each request
- `params`: `ReportParams` with `from`, `to`, `interval`, and optional comparison params
- `options`: optional. `enabled` turns the queries off, `disabledComparisonKey` parks the comparison query, and `refreshNotice: false` keeps a failed refresh out of the stale-data notice (default `true`)

**Returns:** `{ primary, comparison, hasComparison, isLoading, isFetching, hasData, isError, error, refetch }`

### `normalizeReportParams( search?, defaultPreset?, { lockedIntervals }? )`

Normalizes and validates report parameters, providing defaults when needed.

**Parameters:**

- `search`: Optional partial parameters object, as read off the URL
- `defaultPreset`: `PresetType | undefined` - Preset to open on when `search` names no dates; defaults to `getDefaultPreset()`
- `lockedIntervals`: `readonly LockableInterval[] | undefined` - Buckets the site's plan locks; the interval falls back to an open one. Defaults to none

**Returns:** `ReportParams` with normalized parameters

**Defaults:** The reader's last applied preset, else their Jetpack Stats v1 range, else Last 7 days; daily interval when not specified

**Validation:** Ensures required fields are present for API calls; a `step` the arrows set is kept with a hand-picked window only, so a link from a widget steps the way the dashboard did

**Presets:** A computable preset is the window it names today, whatever `from`/`to` the URL kept (all time keeps its `from`), and its `compare_preset` is measured again from that window, falling back to the previous period where the window no longer offers it. A hand-picked window is its dates, and so is its comparison. The clock is read on each call, so a memoized caller adds `useSiteDay()` to its dependencies to move to the new day at the site's midnight.

### `getDefaultIntervalForPeriod( preset, from, to )`

Returns the default interval for a preset / date range: the first one it allows.

**Parameters:**

- `preset`: `PrimaryPresetId | undefined` - Primary date-range preset, when known
- `from`: `string` - Start date
- `to`: `string` - End date

**Returns:** `IntervalType` - `'hour' | 'day' | 'week' | 'month' | 'quarter' | 'year'`

**Example:**

```tsx
import { getDefaultIntervalForPeriod } from '@jetpack-premium-analytics/data';

const interval = getDefaultIntervalForPeriod( 'last-7-days', from, to ); // 'day'
```

### `resolveIntervalForRange( preset, from, to, current?, locked? )`

Returns a valid interval for a date range. Keeps `current` when it is still
allowed; otherwise returns the range default.

**Parameters:**

- `preset`: `PrimaryPresetId | undefined`
- `from`: `string`
- `to`: `string`
- `current`: `string | undefined` - Candidate interval to keep when still allowed
- `locked`: `readonly LockableInterval[]` - Buckets the site's plan locks; `day` when none is left

**Returns:** `IntervalType`

### `resolveIntervalForPresetChange( currentPreset, nextPreset, from, to, currentInterval?, locked? )`

Returns a valid interval for a range picked while `currentPreset` was active.
Switching to a different named preset returns that preset's default; any other
change (same preset, `custom`, no preset) keeps `currentInterval` when still
allowed.

**Parameters:**

- `currentPreset`: `PrimaryPresetId | undefined`
- `nextPreset`: `PrimaryPresetId | undefined`
- `from`: `string`
- `to`: `string`
- `currentInterval`: `string | undefined` - Candidate interval to keep when still allowed
- `locked`: `readonly LockableInterval[]` - Buckets the site's plan locks

**Returns:** `IntervalType`

### `intervalMenuOptions( params, locked, periods?, extension? )`

Returns what an interval menu lists: the buckets it can pick, the ones the widget withholds for
now, and the ones the range could draw but `locked` withholds, to list after them with a lock. A
bucket lands in one list only.

**Parameters:**

- `params`: `IntervalRange` (`{ preset?: PrimaryPresetId; from?: string; to?: string }`) - The range being edited
- `locked`: `readonly LockableInterval[]` - Buckets the site's plan locks
- `periods`: `readonly [ StatsPeriod, ...StatsPeriod[] ] | undefined` - The periods the chart draws; every bucket when omitted
- `extension`: `IntervalExtension | undefined` - The widget's own changes: `extra` buckets added after the range's, and `unavailable` ones listed unpickable with a `hint`. Pass the same one to `chartInterval`

**Returns:** `{ options: IntervalType[]; lockedOptions: LockableInterval[]; unavailableOptions: IntervalType[]; unavailableHint?: string }` - Each in the range's order, a widget's `extra` buckets last

### `needsReportDateParamsSeed( search?, lockedIntervals? )`

Returns whether report date params are incomplete or the interval is invalid
for the window the report reads (`from` / `to` / `interval` missing, or
`interval` not allowed). A preset's window is the one it names today, not the
saved `from` / `to`.

**Parameters:**

- `search`: date-window fields from unnormalized report params (`from`, `to`, `interval`, `preset`)
- `lockedIntervals`: `readonly LockableInterval[] | undefined` - Buckets the site's plan locks, so a locked `interval` needs a seed. Defaults to none

**Returns:** `boolean`

### `getStatsDatePolicy()`

Returns the `StatsDatePolicy` the site's plan sets, read from the Stats gates the server publishes
(`recent-7-days`, `long-date-presets`, `intervals`) in the site's reporting timezone. A server that
publishes no gates gets `OPEN_DATE_POLICY`.

**Returns:** `StatsDatePolicy`

### `getSectionDatePolicy( section )`

Returns the date policy a dashboard section follows: the `data_policy` its registration
declares, else `getStatsDatePolicy()` when it sets `follows_plan_date_limits` (Traffic, and the
reports and ranges opened on it), else `OPEN_DATE_POLICY`.

**Returns:** `StatsDatePolicy`

### `getSurfaceDatePolicy( surface )`

Returns the date policy of a dashboard section or a report page, and the copy its registration
declares beside what the policy locks. A page that declares no policy follows its section. See
[Report data policy](../../docs/report-data-policy.md).

- `surface.section`: `string | undefined` - A dashboard section's slug
- `surface.page`: a page record, which carries a `DataPolicyDeclaration` and its `dashboard_section`

**Returns:** `{ datePolicy, upsell? }` - `upsell` is set when the policy is a declared one

### `applyStatsDatePolicy( params, policy, landingPresetId? )`

Moves a window the policy locks, or one that starts before its earliest day, to the policy's
fallback preset, drops a comparison the policy does not offer, and keeps the interval off locked
buckets.

**Parameters:**

- `params`: `ReportParams` - Normalized report params
- `policy`: `StatsDatePolicy`
- `landingPresetId`: `PresetType | undefined` - Where a replaced window lands instead of the fallback, when the policy allows it

**Returns:** `{ params, isWindowAdjusted, isComparisonDropped }`

### `getPolicyDefaultPreset( policy, defaultPreset? )`

Returns the preset a page opens on when its URL names no dates: `defaultPreset` (the reader's
own by default), or the policy's fallback when the policy locks it.

**Returns:** `PresetType`

### `isPresetLockedByPolicy( presetId, policy )`

Returns whether the policy locks a preset. A policy that limits the window locks every
single-year preset.

**Returns:** `boolean`

### `isDateLimitedPolicy( policy )`

Returns whether the policy sets any limit: a limited window, a locked bucket, or a withheld
comparison. `OPEN_DATE_POLICY` sets none.

**Returns:** `boolean`

### `ReportScopeProvider`'s `dateLimits`

The date options the surface's plan locks, as `DateLimits`: the policy's `lockedPresetIds`,
`earliestDate` and `lockedIntervals`, plus the `upsell` for locked periods and the
`intervalUpsell` for locked chart intervals, each copy carrying its own `onUpgradeClick`.
The date controls read it through `useReportScope()`; absent where the host applies no limits.

### `datePolicyFromDataPolicy( policy, timeZone )`

Turns a `ReportDataPolicy` into a `StatsDatePolicy`, so the date controls and
`applyStatsDatePolicy()` read a declared policy as they read the plan's. Its fallback preset is
the longest of the last 365, 90, 30 or 7 days the period still allows, else today. See
[Report data policy](../../docs/report-data-policy.md).

- `policy`: `ReportDataPolicy | null | undefined` - What the data allows; none sets no limit
- `timeZone`: `string` - The site's reporting timezone

**Returns:** `StatsDatePolicy`

### `reportScopeFromDatePolicy( datePolicy, upsell? )`

Turns a date policy into what `ReportScopeProvider` takes: the `dateLimits` and
`offersComparison` that reflect it.

- `datePolicy`: `StatsDatePolicy`
- `upsell`: `{ period?, intervals? }` - The `DateLimitUpsellCopy` beside the locked periods and the locked intervals

**Returns:** `{ dateLimits?, offersComparison }`

### Period changes a widget sets

A widget never writes the surface's window itself. It calls `openPeriod` from `useReportScope()`,
which the host built with `usePeriodHost()` (routing package), or `useOpenSectionRange()` to open
another dashboard section. Either call raises a period-change signal (`PeriodChangeSignalProvider`,
mounted once per stage) naming the surface and the range, and commits the range to the URL in one
history entry. `useSettlePeriodChange()` fires the signal as soon as it names the host's surface
and the host's control shows, so a change on the same surface fires at once and one for another
section waits for that section. It hands out the `PeriodChange` (`id` and `range`) for 1.6
seconds, or until the control hides, the surface moves on, or the reader moves the applied range
away from the one raised; a signal whose surface lands elsewhere, or older than 5 seconds, is
dropped unused, so a period the reader picked, a tab switch or Customize never replay it.

The host passes the change's `id` to the date control (`DatePeriodDropdown` draws a fading fill)
and, on a detail page, to the layout's `returnToTopKey`, and the change itself to
`PeriodChangeStatus`, whose live region reads the range out. `ReportScope` also carries an
`attentionId` for the `jpa/report-params` field to read; the stages in this package hand the `id`
straight to their date control instead.

A range the surface's plan will move (one starting before `dateLimits.earliestDate`) is committed
but not signalled: the route redirects to the plan's window and explains it, and the control never
draws attention to a period it does not show.

A host that asks for it (`usePeriodHost(..., { withZoomOut: true })`, the dashboard) also keeps
the window the widget zoomed in from in the URL (`up_*` params, the shape of a detail page's
`ref_*`), and `useReportDateFilters().zoomOut` offers it back: `DateFiltersPanel` renders a
zoom-out control before the arrows while the applied window is a hand-picked one inside it, or
inside the period it was compared with. Any other range change clears it.

## Architecture

```
src/
├── api/                    # Transport: the proxy fetchers and the CSV export request
├── queries/                # React Query definitions, one per Stats endpoint
├── hooks/                  # useReport and the Stats hooks built on it
├── processing/             # Response sanitization (author, latest post, stats)
├── providers/              # React Query client, the report scope, the period-change signal
├── defaults/               # Default report params and presets
└── utils/                  # Report params, intervals, timezone, API errors
```

### Data Flow

1. **Component Consumption**: A component calls a hook, which builds the
   query from the report params
2. **Automatic Processing**: Raw API responses are sanitized
   (strings → numbers)
3. **Comparison Handling**: Primary and comparison queries are managed
   automatically
4. **Cache Management**: React Query handles caching, background updates,
   and invalidation

## Core Settings

Timezone-aware date helpers live in `@jetpack-premium-analytics/datetime`.

### `ensureCoreSettingsReady()`

Starts loading the WordPress core `site` record for the Stats settings form.
The settings route calls it without awaiting, so the page never waits on the
request; the form handles `undefined` while it loads. Nothing else reads the
record: the site's home URL comes with the page, through `useSiteHomeUrl()`.

```typescript
// In the settings route's beforeLoad hook
void ensureCoreSettingsReady().catch( () => undefined );
```

**Returns:** `Promise<void>` - Resolves when settings are loaded, rejects on failure. The next call after a failure sends a new request.

**Features:**

- Memoizes the promise to avoid duplicate requests
- Resolves at once for readers without `manage_options`

## Complete API Exports

This package exports the following public API:

### Components

- `AnalyticsQueryClientProvider` - React Query provider wrapper

### Hooks

- `useReport` - Run a report query with comparison support
- `useStats*` - One hook per Stats endpoint (`useStatsTopPosts`, `useStatsReferrers`, `useStatsVisits`, …)
- `useScopeLockedIntervals` - The buckets the nearest report scope's plan locks; none where it sets no date limits
- `useSiteDay` - The start of the site's current day, which changes at the site's midnight; a memo dependency for anything that reads a preset's window

### Functions

- `normalizeReportParams` - Normalize and validate parameters
- `getDefaultIntervalForPeriod` - Default interval for a preset / range
- `resolveIntervalForRange` - Keep a still-valid candidate interval, else the range default
- `resolveIntervalForPresetChange` - Reset to the preset default on a named-preset switch, else keep a still-valid interval
- `intervalMenuOptions` - The open, withheld and locked buckets an interval menu lists
- `getDaysBetweenInclusive` - The calendar days a range spans, both ends counted
- `needsReportDateParamsSeed` - Whether report date params are incomplete or the interval is invalid for the window the report reads
- `deriveComparisonRange` - The comparison window a range offers for a comparison preset, else its previous period
- `getStatsDatePolicy` - The date limits the site's plan sets
- `getSectionDatePolicy` - The date limits a dashboard section follows
- `getSurfaceDatePolicy` - The date limits a dashboard section or a report page follows, and their declared copy
- `isPlanDateLimitedSection` - Whether a dashboard section's dates follow the plan
- `applyStatsDatePolicy` - Keep report params within a date policy
- `getPolicyDefaultPreset` - The preset a page opens on within a date policy
- `isPresetLockedByPolicy` - Whether a date policy locks a preset
- `isDateLimitedPolicy` - Whether a date policy sets any limit
- `datePolicyFromDataPolicy` - The date policy a data policy sets
- `reportScopeFromDatePolicy` - What a report scope takes to reflect a date policy
- `downloadReport` - Download one report as a CSV file

### Core Settings

- `ensureCoreSettingsReady` - Ensure core settings records are resolved

### Constants

- `OPEN_DATE_POLICY` - The date policy of a plan that sets no limits

### Types

- `ReportParams` - The report params every hook takes
- `LockableInterval` - A bucket a plan can lock (`week`, `month`, `quarter`, `year`)
- `IntervalRange` - A range as the interval helpers read it (`preset`, `from`, `to`)
- `IntervalExtension` - The buckets a widget adds to its range (`extra`) or lists unpickable with a hint (`unavailable`)
- `StatsDatePolicy` - The date limits a plan or a data policy sets
- `DateLimitFeature` - The Stats gate a date limit comes from
- `DateLimits` - The date limits a report scope declares to its controls
- `DateLimitUpsellCopy` - The copy, links and upgrade callback of an upsell beside locked date options
- `ReportDataPolicy` - What the data of a report allows: its period, its intervals and its comparison
