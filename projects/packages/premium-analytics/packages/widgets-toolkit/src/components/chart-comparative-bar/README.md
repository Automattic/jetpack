# ComparativeBarChart

A date-keyed bar chart with previous-period comparison, built on `@automattic/charts` `BarChart`.
The bar counterpart to [`ComparativeLineChart`](../chart-comparative-line/README.md): it takes the
same series shape and shares its date alignment, so `MetricTabsChart` swaps the two on one flag.

## Series Styles from the Theme

Unlike `ComparativeLineChart`, which takes its series styles from props, this component reads them
from the chart theme through `useGlobalChartsContext()`. It **must be rendered inside a
`GlobalChartsProvider`** — outside one that hook throws, before `BarChart` gets a chance to supply
its own.

That is also why there is deliberately no `styles` prop. The comparison shadow's geometry comes
from the theme's `barChart.barStyles.comparison.widthFactor`, and charts tones the shadow and the
bar in front of it so they stay distinct — passing fills in here would decouple the shadow from the
bar it shadows. Bar colors are read back from `useBarColors` only to color the tooltip swatches, so
they match what the chart drew.

## Usage

```tsx
import { ComparativeBarChart } from '@jetpack-premium-analytics/widgets-toolkit';

<ComparativeBarChart series={ series } dataFormat={ { type: 'number' } } compactWhenShort />;
```

A series marked `options.type: 'comparison'` renders as the previous-period shadow behind its
same-`group` primary series, and is the only kind `alignSeriesDates` moves: it re-dates such a
series onto the dates of the first series in the array, unless it is marked `aligned` because its
points already sit on the dates they compare with. A chart may draw more than one metric — a
second current-period series keeps its own dates.

## Props

| Prop                          | Type                          | Required | Description                                                                                                                                                                                                                                                       |
| ----------------------------- | ----------------------------- | -------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `series`                      | `ComparativeBarChartSeries[]` | Yes      | Series to draw                                                                                                                                                                                                                                                    |
| `dataFormat`                  | `DataFormat`                  | Yes      | Format for values (Y-axis ticks and tooltips)                                                                                                                                                                                                                     |
| `tickFormat`                  | `DateFormatName`              | No       | Named X-axis date format; uses the chart default when omitted                                                                                                                                                                                                     |
| `compactWhenShort`            | `boolean`                     | No       | Drop the axes, grid and legend while the chart is shorter than `theme.compactWhenShort.below` (140px by default)                                                                                                                                                                |
| `cutoffDate`                  | `Date`                        | No       | Shade the plot before this date and draw a line at it, such as the start of a plan's history window                                                                                                                                                                             |
| `showLegend`                  | `boolean`                     | No       | Draw the legend under the chart. Pass `false` when the widget names the series itself. Defaults to `true`                                                                                                                                                             |
| `maxWidth`                    | `number`                      | No       | Maximum chart width                                                                                                                                                                                                                                               |
| `className`                   | `string`                      | No       | CSS class for the chart container                                                                                                                                                                                                                                 |
| `chartTitle`                  | `string`                      | No       | What the chart shows, when that is not the widget title; the chart is named "Chart: <title>"                                                                                                                                                                               |
| `chartId`                     | `string`                      | No       | Identity the charts provider keys visibility on; generated when omitted. Change it whenever `defaultHiddenSeries` should be applied again                                                                                                                         |
| `defaultHiddenSeries`         | `readonly string[]`           | No       | Labels of series hidden until revealed from the legend. Applied once per `chartId`, so only useful with `legendInteractive` or `previousPeriodShown`                                                                                                              |
| `legendInteractive`           | `boolean`                     | No       | Let the reader click legend items to show and hide series; the first item stays locked. Defaults to `false`                                                                                                                                                       |
| `comparisonLabel`             | `string`                      | No       | Names the comparison in each metric's previous-period legend item, e.g. "Prev. 30 days". Defaults to "Previous period"                                                                                                                                            |
| `layout`                      | `'grouped' \| 'overlap' \| 'stacked'` | No | The bar chart's layout; see below. Defaults to `grouped`                                                                                                                                                                                                          |
| `primarySeries`               | `string`                      | No       | Label of the series the reader picked, when it is not the first one drawn. Its legend item comes first and stays locked                                                                                                                                           |
| `previousPeriodShown`         | `boolean`                     | No       | Overlap and stacked layouts only. Whether the previous period is drawn; with `onPreviousPeriodShownChange`, its legend item becomes a toggle. See below. Omit it to keep the previous period always drawn |
| `onPreviousPeriodShownChange` | `( shown: boolean ) => void`  | No       | Called with the new value when the reader presses the previous-period legend item |
| `emphasizedSeries`           | `string \| null`              | No       | Label of the series to bring out; the other series dim, a comparison along with its primary |

## Overlap layout

With `layout="overlap"`, the chart draws each `group` inside the one before it, and the previous period in a slot beside the current one. The bars are opaque and charts tones them, so the tooltip and legend swatches read their colors from the charts `useBarColors` hook instead of the series colors. The series keep their `group`s: `group` still names the metric. The legend names the previous period with one item, in the color of the picked metric's previous bar, or else of its widest shown bar.

With both `previousPeriodShown` and `onPreviousPeriodShownChange`, that item becomes a toggle and the legend is interactive. The consumer owns the value: a press calls `onPreviousPeriodShownChange` with the opposite value, and the chart draws whatever the prop says. With `previousPeriodShown` alone the item is static and shows only while the previous period is drawn. A metric's legend item hides and shows its previous bar with it, so the bar is drawn only while both that metric and the previous period are shown.

## Stacked layout

With `layout="stacked"`, the chart stacks the `group`s into one bar per bucket and draws the previous period's total in a slot beside it, in one gray. The legend item and its toggle work as in the overlap layout. The tooltip lists each `group` with its previous value, then a Total row, and zero values draw no stub.

## Date alignment and tooltips

Comparison dates are aligned onto the primary series' dates so both land in the same band slot; the
original date survives in `realDate` and is what the tooltip shows; a week, or a month or year the range
cuts, is named by its span, and a whole year by the year alone.

The chart draws comparison series as a separate shadow layer rather than a registered series, so
their values never reach a custom `renderTooltip`. This component re-pairs them by date before
handing the data to `DatedTooltip` — without that, the shadow bar would be visible but its value
unreadable. A previous period whose bars are hidden still gives its values, as the metric cards do; only a hidden metric is left out.

## Y-axis domain

Percentage metrics are pinned to 0%–100% and an all-zero period gets a readable axis instead of a
flat baseline, both via the shared `getFixedYAxis` helper. Once a visible bar passes 100%, as a
replayed video's retention rate does, the axis scales to the data instead.
