# Report data policy

A report data policy says what the data of a report allows: the days it can be analyzed for, the intervals it groups by, and whether two periods compare.

A consumer declares it. The dashboard reflects it in its UI.

## Who decides and who applies

The policy carries no reason. A consumer builds it from whatever decides the limit, such as a feature or a plan, and the dashboard never learns which one.

The policy does not protect the data. The endpoint that serves the report enforces the limit. The policy describes that limit, so the UI does not offer what the endpoint would refuse.

## What a policy says

Each key names one dimension of the data, and its value is what that dimension allows. A key left out sets no limit, and so does no policy at all.

| Key          | Says                              | Value                                                           |
| ------------ | --------------------------------- | --------------------------------------------------------------- |
| `period`     | The days that can be analyzed.    | One ISO 8601 value, or a list of them.                          |
| `intervals`  | The intervals the data groups by. | A list among `hour`, `day`, `week`, `month`, `quarter`, `year`. |
| `comparison` | Whether two periods compare.      | `false`, when they do not.                                      |

Whatever a reader asks for has to lie within what the policy allows. A comparison period is a period too, so `period` holds for it as for the one it is compared with.

The keys name the data, not a control. A surface reflects a key in the way that fits it, and a section below is how the date controls do.

### The period

| Value                   | Allows                                  |
| ----------------------- | --------------------------------------- |
| `P30D`                  | The last 30 days, today included.       |
| `P12M`                  | The last 12 months, today included.     |
| `2025`                  | The year 2025.                          |
| `2025-03`               | March 2025.                             |
| `2025-01-10/2025-02-20` | From one day to another, both included. |
| `2026-03-15/..`         | From a day on.                          |
| `../2025-12-31`         | Up to a day.                            |

A day is a day of the site, in its timezone. A year or a month stands for all of its days, as a value and as either end of a range. A list allows the days of any of its values.

A duration counts whole days: weeks alone, as `P4W`, or years, months and days in that order, as `P1Y6M`.

### What the client reads

The client parses no ISO 8601. It reads `period` resolved into windows of site days, which is the `ReportDataPolicy` of the data package.

| Declared        | Resolved                                   |
| --------------- | ------------------------------------------ |
| `P30D`          | `{ last: { days: 30 } }`                   |
| `2025`          | `{ from: '2025-01-01', to: '2025-12-31' }` |
| `2026-03-15/..` | `{ from: '2026-03-15' }`                   |

A `last` window ends today, so the client works out its first day, and does it again when the site's day changes.

## Declaring a policy

A dashboard section, a reports page and a single-report page take a policy when they register, as `data_policy`, and the copy beside what it locks as `policy_message`.

```php
register_single_report_page(
	DASHBOARD_NAME,
	'my-plugin/orders',
	array(
		'data_policy'    => static function () {
			return my_plugin_has_full_history() ? null : array( 'period' => 'P30D' );
		},
		'policy_message' => array(
			'period' => array(
				'description' => __( 'This report covers the last 30 days. <link>Learn more</link>', 'my-plugin' ),
				'link_url'    => 'https://example.com/support',
				'action'      => array(
					'label' => __( 'Get more history', 'my-plugin' ),
					'url'   => 'https://example.com/more-history',
				),
			),
		),
	)
);
```

Each argument is a value, or a callable that returns it and receives the section or the page. `null` sets no limit, and so does a policy with no key.

`Report_Data_Policy::resolve()` reads the policy on each request and resolves `period` into the windows the client reads. A value it cannot read is a `_doing_it_wrong()`, and it is left out rather than opened: a `period` with no readable value allows no day, and the date control then offers today alone. A key it does not know is reported too, and it closes the `period` whatever else the policy declares. A `period` written as a keyed array, such as one with `from` and `to`, is reported and allows no day: it takes one value, or a list of them.

| Declared on                            | Published as                                                                    |
| -------------------------------------- | ------------------------------------------------------------------------------- |
| A reports page or a single-report page | `data_policy` and `policy_message`, in the page's record.                       |
| A dashboard section                    | `premium_analytics.section_data_policies`, in the script data, by section slug. |

## How the UI reflects it

`datePolicyFromDataPolicy()`, in the data package, turns a policy into the date policy the dashboard already works with for the Jetpack Stats plans. That one value has two readers.

`reportScopeFromDatePolicy()` turns it into what `ReportScopeProvider` takes. The controls under that provider read the scope, as they do for any other limit.

| Key          | Under the provider                                                                                                                               |
| ------------ | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `period`     | The period menu locks the periods that start before its first day, the calendar stops at that day, and no comparison is offered.                 |
| `intervals`  | The interval menu locks `week`, `month`, `quarter` or `year` when the list leaves it out, where the surface draws one. A report page draws none. |
| `comparison` | The date control offers no comparison.                                                                                                           |

`applyStatsDatePolicy()` keeps the report params within it. A period that starts before the first day moves to the longest of the last 365, 90, 30 or 7 days the policy still allows, else to today, and a withheld comparison is dropped.

The CSV export has no key of its own. It exports the period on screen, so `period` reaches it through that one.

## How far a policy reaches

A provider is mounted per surface: a dashboard section, a report page, one widget. A policy reaches as far as the provider it was turned into.

The dashboard mounts the provider of a section and of a single-report page from what each declares, and its routes keep their URLs within it. A page that declares no policy follows its section's. A section that declares one follows it instead of the date limits of the Jetpack Stats plans.

An inner provider inherits the outer scope and overrides only what it is given. One with no date limits keeps the outer ones, and one with its own replaces them whole.

## The message beside a limit

The copy beside the locked options is not part of the policy, because it says how a limit is presented and not what the data allows. It is where a consumer tells the reader why the limit is there, under the key it speaks for: `period` or `intervals`.

A registration declares it as `policy_message`: a `description`, where `<link>` wraps the link to `link_url`, and an `action` with a `label` and a `url`. A `link_url` or an `action` left out leaves its link out.

On the client it is the second argument of `reportScopeFromDatePolicy()`. A key with no copy shows its limit and no message.

## Example

A section or a page needs none of this, because the dashboard reads what it declares. A consumer that mounts a provider of its own, around one widget for instance, builds the scope from its policy:

```tsx
const policy: ReportDataPolicy = hasFullHistory ? {} : { period: [ { last: { days: 30 } } ] };

const datePolicy = datePolicyFromDataPolicy( policy, reportingTimeZone() );
const scope = reportScopeFromDatePolicy( datePolicy, {
	period: { description, linkUrl, action },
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
