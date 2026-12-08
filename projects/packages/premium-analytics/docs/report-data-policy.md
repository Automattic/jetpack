# Report data policy

A report data policy says what the data of a report offers: how far back it goes, which intervals it groups by, and whether two periods compare.

A consumer declares it. The dashboard reflects it in its UI.

## Who decides and who applies

The policy carries no reason. A consumer builds it from whatever decides the limit, such as a feature or a plan, and the dashboard never learns which one.

The policy does not protect the data. The endpoint that serves the report enforces the limit. The policy describes that limit, so the UI does not offer what the endpoint would refuse.

## What a policy says

| Key                 | Says                                                              |
| ------------------- | ----------------------------------------------------------------- |
| `history.days`      | How many days of data there are, today included.                  |
| `intervals.locked`  | The intervals withheld, among `week`, `month`, `quarter`, `year`. |
| `comparison: false` | Two periods do not compare.                                       |

A key left out sets no limit, and so does no policy at all.

The keys name the data, not a control. A surface reflects a key in the way that fits it, and the section below is how the date controls do.

## How the UI reflects it

`datePolicyFromDataPolicy()`, in the data package, turns a policy into the date policy the dashboard already works with for the Jetpack Stats plans. That one value has two readers.

`reportScopeFromDatePolicy()` turns it into what `ReportScopeProvider` takes. The controls under that provider read the scope, as they do for any other limit.

| Key          | Under the provider                                                                               |
| ------------ | ------------------------------------------------------------------------------------------------ |
| `history`    | The period menu locks the periods that start before the first day, and the calendar stops at it. |
| `intervals`  | The interval menu locks those intervals, where the surface draws one. A report page draws none.  |
| `comparison` | The date control offers no comparison.                                                           |

`applyStatsDatePolicy()` keeps the report params within it. A period that starts before the first day moves to the longest of the last 365, 90, 30 or 7 days the history still shows, else to today, and a withheld comparison is dropped.

The CSV export has no key of its own. It exports the period on screen, so `history` reaches it through the period.

## How far a policy reaches

A provider is mounted per surface: a dashboard section, a report page, one widget. A policy reaches as far as the provider it was turned into.

An inner provider replaces the outer one. The two are not merged.

## The upsell copy

The copy beside the locked options is not part of the policy, because it says how a limit is presented and not what the data offers. It is the second argument of `reportScopeFromDatePolicy()`, with one entry per key that locks options: `history` and `intervals`.

## Example

A consumer that reads its own feature, and mounts a report under the policy it gets from it:

```tsx
const policy: ReportDataPolicy = hasFullHistory ? {} : { history: { days: 30 }, comparison: false };

const datePolicy = datePolicyFromDataPolicy( policy, reportingTimeZone() );
const scope = reportScopeFromDatePolicy( datePolicy, {
	history: { description, supportUrl, upgradeUrl },
} );

return <ReportScopeProvider { ...scope }>{ children }</ReportScopeProvider>;
```

The story `Report Page / Report data policy` mounts a report page under a policy edited from the Storybook controls.

## Other limits the dashboard applies

A data policy is one of several limits, each with its own mechanism.

| Limit                                          | Where it is described                                |
| ---------------------------------------------- | ---------------------------------------------------- |
| Which sections a site gets                     | [Dashboard sections](dashboard-sections.md)          |
| Which widget types a site gets, and plan locks | [Dashboard widget types](dashboard-widgets.md)       |
| What a reader may do to a layout               | `useDashboardPolicy()`, in `routes/dashboard/hooks/` |
| The date limits of the Jetpack Stats plans     | `getStatsDatePolicy()`, in the data package's README |
