# @automattic/jetpack-premium-analytics-datetime

Date and timezone utilities for Jetpack Premium Analytics.

## Overview

Provides timezone-aware date handling and comparison range calculations
for analytics widgets and date-range pickers.

## Functions

### Timezone Utilities

#### `createTZDateFromParts( parts: number[], timezone? )`

Creates a timezone-aware date in the specified timezone using the provided date parts.
**Important:** Months are zero-based (0 = January, 11 = December).

```ts
// October 09, 2025 00:00 AM in America/New_York time
const date = createTZDateFromParts( [ 2025, 9, 9 ], 'America/New_York' );
```

**Parameters:**

- `parts` : `number[]` - Wall-clock parts to convert
- `timezone` (optional): `string` - Target timezone, default is GMT

**Returns:** `TZDate` - Timezone-aware date object

#### `reportingTimeZone()`

The timezone reports are read in, as an identifier `Intl` accepts. Today that
is the site's own timezone, read from the WordPress date settings that ship
with the page, so it needs no await.

Every layer asks here — request dates, bucket anchoring, display — so moving
reports off the site's zone stays a one-line change. Nothing outside this
package reads the site timezone directly.

```typescript
reportingTimeZone(); // 'America/New_York', or '+05:30' on an offset-configured site
```

**Returns:** `string` - An IANA zone name, or a `±HH:MM` offset

#### `toLocalTZ( value?, timezone? )`

Creates a timezone-aware date in the specified timezone.

A string that states no offset — `YYYY-MM-DD`, or a `T`- or space-separated
datetime — is read as **wall time** in that timezone. Values that already
identify an instant (offset-bearing strings, timestamps, `Date`s) keep their
instant. Surrounding whitespace is ignored, and a clock time or calendar date
that does not exist yields an invalid date rather than rolling over — whether
or not the value states an offset. `parseSiteDateTime` accepts exactly the same
values, so the two cannot disagree on what is parseable.

```typescript
const date = toLocalTZ( '2024-01-15', 'America/New_York' ); // Jan 15 00:00 in New York
const now = toLocalTZ( undefined, '+05:30' ); // Current time in +05:30
toLocalTZ( '2024-02-31', 'America/New_York' ); // Invalid Date
toLocalTZ( '2024-02-31T00:00:00Z', 'America/New_York' ); // Invalid Date
```

**Parameters:**

- `value` (optional): `number | string | Date` - Date value to convert
- `timezone` (optional): `string` - Target timezone, default is UTC

**Returns:** `TZDate` - Timezone-aware date object

#### `formatToTimezoneNaiveString( date, timezone )`

Formats a date to an ISO string without timezone offset.

```typescript
const naive = formatToTimezoneNaiveString( new Date(), 'Europe/London' );
// Returns: "2024-01-15T14:30:00.000"
```

**Parameters:**

- `date`: `Date` - Date to format
- `timezone`: `string` - Timezone for interpretation

**Returns:** `string` - ISO string without timezone offset

#### `dateToISOStringWithTZ( date, timezone )`

Converts a date to ISO string with timezone offset applied.

```typescript
const withTZ = dateToISOStringWithTZ( new Date(), 'America/New_York' );
// Returns: "2024-01-15T14:30:00.000-05:00"
```

**Parameters:**

- `date`: `Date` - Date to convert
- `timezone`: `string` - Target timezone

**Returns:** `string` - ISO string with timezone offset

#### `localTZDate( value?, timezone? )`

`toLocalTZ` with the reporting timezone as its default.

```typescript
const now = localTZDate(); // Current time in the reporting timezone
const custom = localTZDate( '2024-01-15', 'America/New_York' );
```

**Parameters:**

- `value` (optional): `number | string | Date` - Value to anchor
- `timezone` (optional): `string` - Zone to read it in, the reporting timezone when omitted

**Returns:** `TZDate` - Timezone-aware date object

#### `dateToISOStringWithLocalTZ( date )`

Converts a date to an ISO string with the reporting timezone's offset applied.

```typescript
const withTZ = dateToISOStringWithLocalTZ( new Date() );
// Returns: "2024-01-15T14:30:00.000-05:00"
```

**Parameters:**

- `date`: `Date` - Date to convert

**Returns:** `string` - ISO string with timezone offset

#### `calendarTimeZone( timeZone, now? )`

The zone to hand a date picker for a site zone, with the moves of a day into and out of it.
Runtimes whose `Intl` rejects a UTC offset get a whole-hour zone (`Etc/GMT±N`, or `UTC` for
`+00:00`) on the site's date at `now`, so the picker shows the site's days and today. Everywhere
else the zone passes through unchanged.

```typescript
const calendar = calendarTimeZone( '+05:30' );
// <RangeCalendar timeZone={ calendar.timeZone } value={ { from: calendar.toCalendar( from ) } } />
// onValueChange: ( _, day ) => calendar.fromCalendar( day ) // midnight of that day at +05:30
```

**Parameters:**

- `timeZone`: `string` - The site's zone, an IANA name or a `±HH:MM` offset
- `now` (optional): `number` - The instant "today" is read at, `Date.now()` by default

**Returns:** `{ timeZone, toCalendar, fromCalendar }` - The zone to hand the picker, and the day moves into and out of it

### Comparison Range Calculations

#### `getComparisonRangeFromPreset( reference, presetId, options? )`

Calculates comparison date ranges based on predefined presets.

```typescript
const reference = {
	from: localTZDate( '2024-01-15', 'America/New_York' ),
	to: localTZDate( '2024-01-21', 'America/New_York' ),
};
const comparison = getComparisonRangeFromPreset( reference, 'previous-period' );
// Returns dates for Jan 8-14, 2024
```

**Parameters:**

- `reference`: `DateRange` - Reference date range with `from` and `to`
- `presetId`: `ComparisonPresetId` - One of the supported preset identifiers
- `options`: `ComparisonRangeOptions` - Optional. `primaryPresetId` names the
  preset the reference came from

**Returns:** `DateRange | undefined` - Comparison date range or undefined
if inputs are invalid

**Supported presets:**

- `previous-period` - Same duration, immediately before reference
- `previous-period-match-day-of-week` - Same duration, shifted back by the
  fewest whole weeks that clear the reference, so it starts on the same weekday
  (offered by `getComparisonOptions` for ranges of up to 28 days, except exact
  week multiples, where it coincides with `previous-period`)
- `previous-week` - Same duration, one week before the reference
- `previous-month` - Same duration, anchored one month before the reference end
- `previous-year` - Same duration, anchored one year before the reference end
- `previous-year-match-day-of-week` - Same duration, 52 weeks (364 days) before
  the reference, so it starts on the same weekday

A reference starting on the 1st of a month instead keeps its calendar dates for
`previous-month` / `previous-year`, so its duration can differ: Year to date on
1 March 2028 (61 days) compares against 1 January to 1 March 2027 (60 days).
For whole-month references, from the 1st to a month end, `previous-period`
steps back by the month count (July against June, a calendar year against the
previous calendar year), and `previous-month` / `previous-year` stay aligned to
calendar month boundaries. A month starting mid-month (September 8 to October
7) keeps its day count, and so does a "Last N days" preset passed as
`primaryPresetId`: April 1-30 from "Last 30 days" compares against March 2-31.

A to-date preset (`last-12-months` and `last-3-years` both run to the end of
today) is measured on the window it covers once its running unit closes: the
month for `last-12-months`, the year for `last-3-years`. So `previous-period`
steps back twelve months or three years and stops as many days short as the
reference does; both windows are the same length. `previous-month` /
`previous-year` shift the dates as read, and so do the `match-day-of-week`
variants: a whole-week shift ignores the month shape and the to-date preset
alike.

#### `getComparisonOptions( reference, options? )`

The comparison options the given range offers, in display order: the previous
period always; the week, month, and year shifts only while they cannot overlap
the range (7, 28, and 364 inclusive days at most); an option resolving to the
same window as another is folded into it as an alias; a weekday-aligned variant
yields to whichever option it coincides with, not necessarily its calendar
sibling (a single-day `previous-period-match-day-of-week` folds into
`previous-week`). The weekday-aligned period is offered
up to 28 days (except where it coincides with another entry, as an exact week
multiple usually does), the weekday-aligned year up to 364. Each option carries the resolved
`range`, the `aliases` folded into it, a `label` naming the comparison target
("Previous 7 days", "Same period in July", "Same period in 2024", "Same period
last year (match day of week)"), a trigger `shortLabel`, and a `legendLabel` a chart
legend repeats after each metric ("Prev. 7 days", "Jul", "2024").

**Parameters:**

- `reference`: `DateRange` - The applied range with `from` and `to`
- `options`: `ComparisonRangeOptions` - Optional. `primaryPresetId` names the
  preset the range came from, so a to-date window is measured on its
  completed month

**Returns:** `ComparisonOption[]` - Empty when the range is incomplete or
inverted

#### `findComparisonOption( options, id )`

The option a comparison preset selects from `getComparisonOptions`, matching
either its `id` or one of its `aliases`.

**Parameters:**

- `options`: `ComparisonOption[]` - Options from `getComparisonOptions`
- `id`: `ComparisonPresetId` - The comparison preset

**Returns:** `ComparisonOption | undefined` - `undefined` when no option in
`options` has that id or alias

### Range Measurement and Stepping

#### `getDateRangeSpan( range? )`

Measures how long a range is, in the coarsest unit that divides it evenly.
Returns `null` when the range is missing an end.

```typescript
getDateRangeSpan( { from, to } );
// 24 hours:  { unit: 'hour', value: 24 }
// 7 days:    { unit: 'day', value: 7 }
// 12 months: { unit: 'month', value: 12 }
```

A whole-month range stays in days below two months and only collapses into
years from two years up, so "Last 30 days" reads as 30 days and a
twelve-month window as 12 months.

#### `planDateStep( range, direction, context )`

Decides a step in full, for the arrows that offer it and the filters that
apply it to share one answer: whether the window can move that way, where it
lands, what the landing is called, and the `step` it is to carry. `context`
carries the applied `presetId`, the `step` search param the window was reached
by, the site `timeZone`, `now` and the plan's `earliestDate`. Returns
`undefined` when the window cannot move.

A window steps by one unit, decided once and carried in the URL as `step`: a
preset's own (`last-7-days` moves 7 days, `month-to-date` a month,
`last-12-months` 12 months, `year-to-date` a year, `last-3-years` 3 years,
`last-24-hours` 24 elapsed hours), or the shape a hand-picked window has on its
first step, written as an
ISO 8601 duration (`P30D`, `P1M`, `P1Y`, `PT6H`: whole calendar months step by
months, whole years by years, any other run of whole days by its days, anything
else by its hours). The applied preset wins over a `step` the URL carries; a
`step` the URL cannot name, or longer than a century, is ignored. Every later step moves the same way
whatever shape it lands on, so the reverse step always undoes it: a 30-day
window stepped back onto a whole June returns to its 30 days. "All time" does
not step.

A step moves the start by the unit and rebuilds both ends on the calendar, so a
window cut at today steps away whole. Backward, the step has to start on or
after `earliestDate`. Forward, the next window has to have begun; its end is
cut at the end of today (of the running hour, by hours), so "Last month" steps
into the month in progress and "Oct 1 – 30" into Oct 31 – today. The landing
reads as a preset only when it is the window of the preset the reader set out
from; anywhere else it is `custom`.

```typescript
planDateStep( range, 'previous', { presetId: 'last-7-days', timeZone, now: new Date() } );
// { range: the 7 days before, presetId: 'custom', step: 'last-7-days' }
planDateStep( range, 'next', { step: 'last-7-days', timeZone, now: new Date() } );
// { range: the last 7 days, presetId: 'last-7-days', step: 'last-7-days' }
```

## Types

### `DateRange`

```typescript
type DateRange = {
	from?: TZDate;
	to?: TZDate;
};
```

Both bounds stay optional: `resolveBucketStamp` returns `undefined` for a bound
it cannot resolve, and the chart passes that straight through.

### `ComparisonPresetId`

```typescript
type ComparisonPresetId =
	| 'previous-period'
	| 'previous-period-match-day-of-week'
	| 'previous-week'
	| 'previous-month'
	| 'previous-year'
	| 'previous-year-match-day-of-week';
```

### `DateRangeSpan`

```typescript
type DateRangeSpan = {
	unit: 'hour' | 'day' | 'month' | 'year';
	value: number;
};
```

## Dependencies

- `date-fns` - Date manipulation functions
- `@date-fns/tz` - Timezone support for date-fns
