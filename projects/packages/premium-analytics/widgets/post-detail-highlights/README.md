# Post highlights

Metric tiles for the post or page a report is scoped to (`reportParams.post_id`). The widget owns Views, Likes and Comments (`metrics.ts`). Other metrics come through a filter: AI bots and Other bots register on it where the AI tab is available (`ai-metrics.ts`), and a plugin adds its own the same way.

## Add a metric

Register a `PostHighlightsMetric` (contract in `metric.ts`) on the `jetpack.premiumAnalytics.postHighlights.metrics` filter of `@wordpress/hooks`. Return the list with your metric in; never replace it.

```ts
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

const shares = {
	id: 'my-plugin/shares',
	order: 35,
	label: __( 'Shares', 'my-plugin' ),
	note: __( 'Shares in the selected date range.', 'my-plugin' ),
	useValue: reportParams => useSharesValue( reportParams ),
};

addFilter(
	'jetpack.premiumAnalytics.postHighlights.metrics',
	'my-plugin/post-highlights',
	metrics => [ ...metrics, shares ]
);
```

| Field        | What it does                                                                                                                                                                                                                      |
| ------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `id`         | Keys the tile. Unique: a repeat is dropped.                                                                                                                                                                                       |
| `order`      | Tile position, lowest first. The widget's own run 10 to 50. Absent, the tile goes after every placed one, in registration order.                                                                                                  |
| `label`      | The tile's label.                                                                                                                                                                                                                 |
| `icon`       | Optional. An icon from `@wordpress/icons`.                                                                                                                                                                                        |
| `note`       | Optional. Shown in a tooltip on the tile header.                                                                                                                                                                                  |
| `dataFormat` | Optional. How the value is formatted; the widget's headline count format otherwise.                                                                                                                                               |
| `useValue`   | A React hook. Takes the page's `ReportParams`, with the post in `post_id`, and returns `value`, `previousValue` and the request's `isLoading`, `isFetching`, `isError`, `error`, `hasData` and `refetch`, plus an optional stable `message` shown in place of the value. It runs only on a post. |

An entry missing a required field, or with an `order` that is not a number, is dropped. A filter that returns no array is ignored.

The widget shows its loading state until one metric has loaded; after that a tile whose metric is still loading shows a placeholder bar. It shows its error state only when no metric has data, with the copy `describeError()` gives the failed metrics' `error`. A metric that fails beside others shows its placeholder.

## When to register

Whenever the module is ready. The widget reads the list again each time the filter gains or loses a registrant (`hookAdded`, `hookRemoved`). Gate the registration on whatever decides who sees the metric: the widget has no setting to hide one.
