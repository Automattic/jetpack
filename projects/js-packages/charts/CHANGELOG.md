# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [4.20.1] - 2026-12-28
### Changed
- Update package dependencies. [#56460]

## [4.20.0] - 2026-12-21
### Added
- Leaderboard: Add a `headings` prop that draws the column headings in the chart grid, so each lines up with its column. [#56264]
- Leaderboard: Add heading rows, which start a section whose bars scale against its own rows. [#56291]

## [4.19.5] - 2026-12-17
### Changed
- Internal updates.

## [4.19.4] - 2026-12-16
### Changed
- Update package dependencies. [#55217] [#56164]

## [4.19.3] - 2026-12-10
### Changed
- Update package dependencies. [#56042]

## [4.19.2] - 2026-12-10
### Changed
- Build: Ship one file per module, so bundlers can leave out the charts a consumer does not import. [#55934]
- Leaderboard chart: Fold pinned rows into the overflow row, and fill the room they leave, when keeping them would leave no other row in view. [#55828]

### Fixed
- Fix a line chart crash when the series change while a tooltip is open, and close a line or area chart's pointer tooltip when its series is replaced. [#55971]

## [4.19.1] - 2026-12-07
### Fixed
- Geo chart: Retry Google's chart loader script when it fails to download, including once the browser is back online or the tab is shown again, instead of showing the loading placeholder until the page is reloaded. [#55832]

## [4.19.0] - 2026-12-04
### Added
- Leaderboard chart: Add `getOverflowEntry`, which folds the rows a fitted chart hides into one row, and `pinned` on an entry to keep it last. [#55630]

### Changed
- Update package dependencies. [#55619] [#55621]

## [4.18.0] - 2026-12-01
### Added
- Area and bar charts: Add `emphasizedSeries` to bring one series out and dim the others, comparison bars included. [#55501]
- Leaderboard chart: Add `figureColumns`, which draws further figures and their change in columns after the value, from the `figures` on each entry. [#55557]

## [4.17.0] - 2026-11-30
### Added
- Bar chart: Sum comparison series into one bar beside each stack in the stacked layout, keyed `COMPARISON_TOTAL_KEY` and colored by the new `--a8c-charts-color-comparison` role. [#54731]

### Fixed
- Keep a hidden legend item from showing through a tooltip that covers it in bar, line and area charts. [#55532]
- Tooltips: Stop a tooltip at the edge of a scrolling card from adding scrollbars that resize the chart, as it appears, changes, or sits flush with the edge. [#54776]

## [4.16.2] - 2026-11-23
### Changed
- Remove five dependencies the package does not use. [#55224]

## [4.16.1] - 2026-11-17
### Changed
- Update dependencies.

## [4.16.0] - 2026-11-16
### Changed
- Heatmap Chart: Add `scale="log"` and `scale="buckets"` to color cells by their distance in log space or by their rank, keeping the existing placement by distance as the default, darken the top of the color range, and leave incomplete periods off the color scale with a hatched pattern. [#54838]
- Update package dependencies. [#54703] [#54704]
- Warn when a chart's parent cannot give it a width, and document the container a responsive chart needs. [#54720]

### Fixed
- Wait for a chart's size before drawing it, so charts and their legends no longer jump into place as a page loads. [#54720]

## [4.15.2] - 2026-11-09
### Fixed
- Pie and semi-circle charts: Name each segment, so a screen reader reads the breakdown instead of an empty chart. [#54599]

## [4.15.1] - 2026-11-06
### Removed
- Leaderboard: Lay out rows with CSS grid, so the package no longer ships its own copy of the WordPress components Grid and the Emotion runtime.

### Fixed
- Leaderboard chart: Keep an interactive row's label clear of its value on hover and focus, without rewrapping it.

## [4.15.0] - 2026-11-04
### Added
- Axis: Add a `tickDecimals` option that keeps value-axis ticks to a number of decimal places, so rounded labels never repeat. [#54399]
- Bar chart: Add a stacked layout. [#54447]
- Line, area and bar charts: Add `compactWhenShort`, which drops the axes, grid and legend while the chart is shorter than the new `theme.compactWhenShort.below` (140px by default). [#54338]

### Changed
- Update package dependencies. [#54391] [#54512]

## [4.14.0] - 2026-11-02
### Added
- Leaderboard chart: Derive bar shares and percentage change from the values when an entry omits them, and add a `negativeBars` option to draw negative values as empty bars. [#54250]
- Legend: Let an interactive legend item own its pressed state and toggle handler. [#54328]

### Changed
- Update package dependencies. [#53869]

### Fixed
- Leaderboard chart: Inset overlay labels from the inline start, so they keep their padding in right-to-left languages, and expose the label inset as a CSS custom property. [#54192]

## [4.13.0] - 2026-10-28
### Added
- Conversion funnel chart: Add `getTooltipContent` to set what each step's tooltip shows, which screen readers also read, and show the default tooltip's count and conversion rate as labeled lines. [#53637]
- Leaderboard Chart: Show negative values as bars extending left of a shared zero point. [#53794]

### Fixed
- Conversion funnel chart: Select a step and show its tooltip when it takes keyboard focus, move between steps with the arrow keys, and have screen readers read the tooltip as the step's description. [#53637]
- Leaderboard chart: Line the values up on the right edge and the deltas in a column of their own when a comparison is shown, instead of letting a wide delta push its row's value out of line. [#54162]
- Read every series at the selected or hovered date in tooltips, so series that skip a date no longer pair points from different dates. [#54132]

## [4.12.0] - 2026-10-26
### Added
- Bar chart: Add an overlap layout that draws each group inside the one before it, with comparisons in a slot beside them, and expose its bar colors through a `useBarColors` hook. [#53836]

### Changed
- Bar chart: Draw comparison bars opaque, in a tint of their primary's color that keeps 3:1 contrast, and deprecate the theme's `barChart.barStyles.comparison.opacity`. [#53836]
- Bar chart: Mark the keyboard-selected bar with a two-tone focus ring in the design system's focus color, so it shows on any bar color. [#53830]
- Update package dependencies. [#53951] [#54001]

### Fixed
- Line chart: Leave hidden series out of the keyboard tooltip. [#53910]

## [4.11.1] - 2026-10-20
### Changed
- Internal updates.

## [4.11.0] - 2026-10-19
### Changed
- Geo chart: Draw tooltips on the same dark surface, and at the same distance from the cursor, as the other chart tooltips. [#53515]
- Heatmap chart: Lighten the color scale to 2.5:1 contrast at the lowest step and 6:1 at the highest, and keep the two ends apart when the empty-cell color sits far from the background. [#53450]
- Heatmap chart: Offset the grid's focus ring by the design system focus width. [#53522]
- Legend: Set wrapped rows of a horizontal legend closer together than items on one row, and expose both gaps as CSS variables. [#53704]
- Update package dependencies. [#53004] [#53678] [#53806]

### Fixed
- Conversion funnel chart: Show a focus ring on the focused step bar. [#53522]

## [4.10.0] - 2026-10-14
### Added
- Give the geo, leaderboard, conversion funnel and bar list charts an accessible name, and accept `ariaLabel` on every chart except Sparkline. [#53516]
- Legend: Add a comparisonSeriesItems option that adds one static item per comparison series, named after its metric and hidden along with it. [#53457]

### Changed
- Reject invalid values like `12.px` when resolving theme font sizes. [#53475]

### Fixed
- Conversion funnel chart: Tighten the spacing on a short chart so its bars stay visible. [#53554]
- Ignore invalid theme label font sizes, such as negative values, so axis labels no longer clip. Accept a leading `+` sign, as CSS does. [#53498]
- Pie Chart, Pie Semi-Circle Chart: Paint the tooltip above content passed as children, such as a center total. [#53449]

## [4.9.0] - 2026-10-12
### Added
- Heatmap chart: Add a fitCells option that grows compact cells to fill the chart, wrapping column groups onto more rows when that makes the cells larger, and draw column group labels at 13px in the body text color. [#53341]
- Leaderboard chart: Let a clickable row hold a link in its label with the new `hasInteractiveLabel` entry option. [#53307]
- Line, Area and Bar charts: Add an `ariaLabel` prop to name each chart for screen readers. [#53202]

### Changed
- Heatmap chart: Start the legend with a swatch in the empty-cell color. [#53338]
- Line, Area and Bar charts: Change the chart container's role from `grid` to `application`, so it is valid for screen readers, and drop the inner svg's `aria-label="XYChart"`. Update any selector that targets `[role="grid"]` or `[aria-label="XYChart"]`. [#53202]

### Fixed
- Pie and semi-circle charts: Let keyboard users move through segments with the arrow keys, and give the chart an accessible name with a new `ariaLabel` prop. [#53274]

## [4.8.0] - 2026-10-07
### Added
- Add `TooltipBox`, the chart tooltip box, and `XYChartTooltip`, the new name for `AccessibleTooltip`. [#53075]
- Bar Chart: Add the `--a8c-charts-border-radius-bar-chart` role to round bar corners. Bars stay square by default. [#53132]

### Deprecated
- Deprecate `AccessibleTooltip` in favor of `XYChartTooltip`, and `BaseTooltip`'s `data`, `component`, `renderContainer`, `top` and `left` props in favor of `TooltipBox`. [#53075]

### Fixed
- Bar chart: Stop drawing an axis set to display: false. [#53203]
- ConversionFunnelChart: Give the tooltip content `role="tooltip"`, like the other charts. [#53075]
- Heatmap chart: Keep the lowest step of the color scale at 3:1 contrast against the chart background and empty cells in every theme, deepen the highest step to 9:1, and draw zeros in data without negative values as empty cells. [#53085]
- Line, bar and area charts: Reserve no margin for a hidden x axis, matching a hidden y axis. [#53265]
- Tooltip: Keep the tooltip as wide as its content when the host page caps the width of visx tooltips. [#53135]

## [4.7.0] - 2026-10-05
### Added
- Conversion funnel chart: Add `tooltipStyle` to restyle the tooltip box. [#52850]

### Changed
- Tooltips: Draw every chart tooltip on one dark surface that matches the WordPress design system; set `--a8c-charts-color-tooltip-surface` for a light tooltip. [#52850]

### Deprecated
- Conversion funnel chart: Deprecate `className` in the custom `renderTooltip` props, which is no longer set. [#52850]
- Deprecate the `prefersLightText` color utility. [#52968]
- Heatmap chart: Deprecate `tooltipVariant`, which no longer has an effect. [#52850]

### Fixed
- Keep values drawn on heatmap and pie chart fills at WCAG AA contrast. [#52968]

## [4.6.0] - 2026-09-29
### Added
- Geo Chart: Add a displayMode prop to draw rows as markers. [#52859]

## [4.5.0] - 2026-09-28
### Added
- GeoChart: Add a `domain` prop that draws disputed borders from a given country's viewpoint. [#52805]

### Deprecated
- Deprecate `getColorDistance`, which is no longer used to generate palette colors. [#52680]

### Fixed
- Bar chart: End a keyboard selection when the pointer moves over the chart, instead of flickering between the hovered and selected bars. [#52821]
- Keep generated series colors distinguishable from each other, including for color-blind viewers, and legible on the chart background. [#52680]
- Pick pie label text that contrasts with each slice. [#52680]

## [4.4.0] - 2026-09-23
### Added
- Bar chart: Add per-datum bar classes and tooltip box style overrides. [#52547]

### Fixed
- Bar chart: Fix the comparison shadow baseline on horizontal charts whose domain excludes zero. [#52547]

## [4.3.0] - 2026-09-23
### Added
- Add required key and index fields to BandHighlightSelection for identifying the selected series and rendered data point. [#52544]
- Legend: Add a comparisonItem option that appends a static Comparison period item, and let a legend item opt out of interactivity. Keep comparison items visible when their labels match a metric. [#52423]

### Changed
- Bar chart: Start the value axis at zero by default; pass `zero: false` on the value scale to fit it to the data. [#52597]

### Fixed
- Bar chart: Draw a gap for a period with no data instead of refusing to render the chart. [#52522]
- Bar chart: Give a flat or single-bucket series a value axis with height, so its bars are visible. [#52522]
- Bar chart: Translate the "No data available" and "Invalid data" messages. [#52522]
- Line, bar and area charts: Draw gridlines at the ticks set by each axis's `numTicks` and `tickValues`, matching the axis labels. [#52588]
- Line, bar and area charts: Label the value axis only at whole numbers when every value is a whole number. [#52588]
- Line chart: Break the line at a period with no data instead of refusing to render the chart. [#52580]
- LineChart: Round the top of a zero-based value axis from zero, so the line no longer runs into the top edge. [#52601]
- Line chart: Start the value axis at zero for a flat series, so its line is not drawn halfway up the plot. [#52580]
- Line chart: Translate the "No data available" and "Invalid data" messages. [#52580]

## [4.2.0] - 2026-09-18
### Added
- Bar chart: Add a beside tooltip placement that flips only horizontally. [#52234]
- Bar chart: Add an optional band highlight. [#52234]
- Bar chart: Support individual data point colors. [#52234]
- Heatmap: add `columnGroups` for labeled, gapped column runs, a `keyboardNavigation="calendar"` mode that steps by day, week and month, and `buildMonthCalendarHeatmapData` / `useMonthCalendarHeatmapData`, which draw a date-keyed map as one month calendar per month on a shared scale. The column-label row is omitted when no column has a label, the grid takes an `ariaLabel`, the keyboard selection scrolls into view, calendar labels stay Gregorian under any locale, and `CompleteChartTheme.heatmapChart` gains a required `groupGap`. [#52259]
- Heatmap chart: Add `tooltipVariant="dark"`, which draws the tooltip on the package's dark tooltip surface, `tooltipStyle` for inline box overrides, and a `variant="bar"` legend that joins the scale steps into one continuous band. [#52368]

### Changed
- Update package dependencies. [#52187] [#52401]

### Fixed
- Bar chart: Align grid lines with axis ticks (explicit or derived). [#52234]
- Bar chart: Return focus to the chart after pressing Escape. [#52234]
- Bar chart: Select the bar under the pointer for tooltips and pointer callbacks. [#52234]
- Keep keyboard focus on the first or last data point when an arrow key reaches the end of a chart, return focus to the chart when Escape closes a tooltip, skip hidden series during bar chart keyboard navigation, stop a focused chart from swallowing keys it does not use such as Page Down, and close the tooltip when the series it describes is hidden. [#50140]

## [4.1.1] - 2026-09-15
### Changed
- Update package dependencies. [#52297]

### Fixed
- Fix unreadable axis labels in forced-colors mode. [#52268]
- Return keyboard focus to line and area charts after closing a tooltip with Escape. [#52284]

## [4.1.0] - 2026-09-14
### Added
- Heatmap: add `locale` and `timeZone` options and a `useCalendarHeatmapData` hook, so a host can bucket and label the calendar in its own zone and language instead of the viewer's. Labels with no `locale` now follow the runtime locale rather than always rendering in English, and a calendar `dateString` must start `yyyy-MM-dd`. [#52114]
- HeatmapChart: Add summary columns, per-row roll-ups drawn outside the color scale. [#52135]
- Line chart: Add options to place tooltips below the x-axis label band and customize tooltip and crosshair styles. [#52143]

### Changed
- AccessibleTooltip: Merge supplied styles with the default box styles instead of replacing them; use unstyled to remove the box styles. [#52143]
- LeaderboardChart: Let valueFormatter return a React node, so a value can carry a tooltip. [#52177]
- Line chart: Keep the page from scrolling when keyboard focus moves to a below-axis tooltip. [#52143]

### Fixed
- Flip the tooltip to the side of the anchor that stays inside the chart wrapper, so a box that fits in the chart no longer reaches past it into page content that paints over it. [#52123]
- HeatmapChart: Fix an endless re-render when the keyboard tooltip opens on a chart without row labels. [#52135]
- LineChart, AreaChart, BarChart: Date a naive dateString point in the provider's time zone, so every viewer reads the same day. [#52113]
- Reserve room for the first and last labels on a time axis, size the y-axis gutter from a pinned domain, and reserve nothing for a hidden y axis. [#52112]

## [4.0.0] - 2026-09-04
### Changed
- Inject WPDS design-token fallbacks at build time via @wordpress/theme's LightningCSS plugin. [#51722]
- Render chart tooltips inside the chart instead of a document.body portal, so they stack correctly under sticky and fixed page elements. `detectBounds` now keeps the box inside the nearest ancestor that clips its overflow, or the viewport. The tooltip's `scroll`, `debounce` and `resizeObserverPolyfill` options are deprecated and ignored. [#51640]
- Render time-axis and tooltip dates in a host-supplied locale and time zone, set on GlobalChartsProvider. Both default to the browser's, as before. [#51812]
- Update package dependencies. [#51701]

### Removed
- Remove every color field from the chart theme. Set the matching `--a8c-charts-color-*` custom property inside the provider tree instead — every removed field named one, and they were deprecated in the previous release. `TOKENS.md` lists the catalog. `LeaderboardChart`'s `primaryColor` and `secondaryColor` props and `HeatmapChart`'s `primaryColor` prop are unaffected, and a single annotation still takes colors through its own `styles` prop.
  
  Remove `gridColor` and `gridColorDark`, which were undocumented visx passthroughs. `gridColor` painted the y axis line and y tick marks, which no other field could reach. Add `--a8c-charts-color-axis-y` and `--a8c-charts-color-tick-y` to replace it: both resolve to `none`, so the y axis still carries labels only by default, and a chart that wants a painted y axis declares them.
  
  Rename `--a8c-charts-color-axis` to `--a8c-charts-color-axis-x` and `--a8c-charts-color-tick` to `--a8c-charts-color-tick-x`. Both only ever painted the x axis; now that the y axis has roles of its own, the names say which one they move.
  
  Add `leaderboard-chart`, `conversion-funnel-chart` and `bar-list-chart` classes to those charts' roots, and add the `pie-semi-circle-chart` class to that chart's error state, which was missing it. This matches the `bar-chart`, `line-chart` and `pie-chart` classes the other charts already carry, and gives a consumer somewhere to scope a role to one chart — which matters for a role more than one chart reads, since `--a8c-charts-color-surface-secondary` paints the funnel's track and `GeoChart`'s dataless regions, and the trend pair paints the funnel's change indicator and the leaderboard's deltas.
  
  `BarListChart` and `PieSemiCircleChart`'s error state now also pass a caller's own `className` through, which they previously dropped.
  
  Remove `--a8c-charts-color-label-on-fill`. Set `--a8c-charts-color-label-inverse` instead: both meant label text on a filled surface, and one role covers the pie segment labels and the heatmap cell values together. Pie labels follow that role's `--wpds-color-foreground-interactive-neutral-strong` mapping now, so they are off-white rather than pure white until a consumer sets the role.
  
  Remove `theme.leaderboardChart.rowGap` and `.columnGap`. Declare `--a8c-charts-dimension-leaderboard-row-gap` or `--a8c-charts-dimension-leaderboard-column-gap` inside the provider tree instead; they map to `--wpds-dimension-gap-md` and `--wpds-dimension-gap-xs`, so the default spacing follows the design system. `TOKENS.md` lists both roles.
  
  Remove the two remaining deprecated APIs, so this major carries every removal at once rather than spending a second one later. `AreaChart`'s `rescaleYOnLegendToggle` prop goes — use `rescaleYOnVisibilityChange`, which is the same setting under a name that matches when it applies. The `parseRgbString` helper goes — use `normalizeColorToHex`, which handles `rgb()` alongside every other format. [#51748]

### Fixed
- Place line and area chart date ticks on the host time zone's calendar boundaries, name the hour in tooltips on hourly data, let the locale rather than a forced 12-hour clock choose how every chart's hour labels read, and hand a custom tooltip the chart's date bucket classification. [#51813]
- Tooltip: Keep the drop shadow when `--a8c-charts-color-label-axis` resolves to something other than a 6-digit hex. visx appends an alpha suffix to that color to build the shadow, which only parses after a hex, so an `rgb()` or `hsl()` value silently dropped the shadow entirely. [#51748]

## [3.2.0] - 2026-09-01
### Added
- Bar and line charts: Report a click through the pointer event handlers and Enter or Space through an activation callback, so a chart can open the point under the pointer or the keyboard selection. [#51544]

### Changed
- Follow the WordPress admin color scheme for series colors, and move the palette to five --a8c-charts-color-series-* custom properties. theme.colors is deprecated. [#51535]
- Stop resolving the grid, axis, tick and label colors in JavaScript and let their `--a8c-charts-color-*` chain reach the element instead, so an override set on a chart's own element applies to it and a theme change repaints with no re-render. Add `--a8c-charts-color-label-background` for the plate behind a pie-slice label.
  
  Deprecate every color field on the chart theme — each one now has a `--a8c-charts-color-*` role, a component prop, or both. They all still work. Where a field mixes a color with something else, only the color member is deprecated: `gridStyles.strokeWidth`, `svgLabelSmall.fontFamily` and the annotation geometry are unaffected. [#51687]
- Update package dependencies. [#51303] [#51665] [#51802]

## [3.1.1] - 2026-08-26
### Fixed
- LineChart, AreaChart, BarChart: Keep the derived date tick labels when a consumer passes an undefined tickFormat. [#51531]

## [3.1.0] - 2026-08-25
### Added
- Add `defaultHiddenSeries` to seed a series hidden on load, plus absolute visibility setters. Keep the keyboard tooltip open when the chart re-renders under it. [#51458]
- Export `GoogleDataTableColumnRoleType` as a value, so a consumer can build a GeoChart tooltip column. [#51312]
- Let a calendar heatmap draw a grid wider than its data, filling the extra weeks with cells that report nothing rather than claiming there was no activity on them. [#51385]

### Fixed
- Draw labels at the design system's font weight and size, and follow the WordPress admin color scheme for the zoom selection. [#51452]
- GeoChart: Stop an HTML tooltip breaking its lines when it opens near a map edge. [#51312]
- Honor series visibility set programmatically, not only through the interactive legend. [#51457]
- Keep a series revealed from the legend revealed when the chart remounts, instead of re-applying `defaultHiddenSeries`. [#51468]

## [3.0.0] - 2026-08-21
### Changed
- Emit the `--a8c-charts-*` token catalog on the charts provider, so any token can be overridden in CSS anywhere inside it or through the `theme` prop, and resolve tokens against the chart element so CSS-painted and SVG-painted colors honour the same override. A `theme`-prop override keeps the reach of the field it was set from: `svgLabelSmall.fill` moves the SVG axis labels without touching legend labels or heatmap cell values, and `backgroundColor` repaints the chart background without touching tooltips, the annotation label or the zoom-reset control.
  
  `useChartRegistration` and `useChartScopeElement` are now exported from the package root. Both were documented with a `@automattic/charts` import that did not resolve.
  
  Breaking changes:
  
  - An override set above `GlobalChartsProvider` — on `:root`, on `body`, or on any other ancestor — no longer applies, because the provider declares the role on its own wrapper and a declaration beats a value inherited from further up the tree. Replace `:root { --a8c-charts-… }` with `.a8c-charts-scope { --a8c-charts-… }`, which themes the whole page as before: it matches every provider wrapper, including the one a bare chart mounts for itself and the one a portal-rendered tooltip carries.
  - `@wordpress/theme`'s `ThemeProvider` must sit above the charts provider rather than between it and a chart, or CSS-painted colors keep their light-mode defaults.
  - The override names that predate the `--a8c-charts-{category}-{name}` convention are removed. Set `--a8c-charts-color-trend-up`, `--a8c-charts-color-trend-down` and `--a8c-charts-color-trend-neutral` in place of `--charts-trend-up-color`, `--charts-trend-down-color` and `--charts-trend-neutral-color`, and `--a8c-charts-border-radius-leaderboard-bar` in place of `--a8c--charts--leaderboard--bar--border-radius`.
  - `--a8c-charts-color-focus` is removed. Focus and selection rings follow `--wpds-color-stroke-focus`, so override that token instead.
  - The `GridProps` type is removed. It described a grid component that was never exported and is no longer part of the package; gridlines are drawn and coloured by the chart itself.
  - `resolveThemeColor` is removed from the value returned by `useGlobalChartsContext`. It resolved against the `GlobalChartsProvider` wrapper, so it could not see an override set closer to a single chart — the reason every chart that needed a resolved color stopped calling it. Call `normalizeColorToHex( value, useChartScopeElement(), resolveCssVariable )` instead, which resolves at the scope the same override paints CSS at. `resolveCssVariable` is now exported for this. [#51308]

## [2.0.1] - 2026-08-19
### Changed
- Charts: adapt bar chart time-axis tick labels to the data's bucket resolution and time span, support the `tickResolution` hint, and name each bar's bucket in its tooltip. [#51274]
- Resolve an XY chart theme's color roles from a single computed-style snapshot, and rebuild the theme only when a series color changes rather than on every render. [#51342]

### Fixed
- Charts: keep a bar chart's time axis on the buckets it actually draws, so a labelled bar, a comparison series, or a series hidden from the legend can no longer strand a tick at the axis origin, and label such a bar by its label in both the axis and the tooltip. [#51343]
- Charts: keep the year and the day on a bar chart's time axis, which could previously skip the tick that named them, and stop the same label falling on two ticks in a row. [#51339]
- Charts: measure a horizontal chart's left margin from the labels it will actually draw, so a caller's tick formatter is applied exactly once and time-of-day labels stop reserving room for the string "Invalid Date". [#51272]
- Charts: stop a bar chart's time axis dropping to a couple of ticks when it reaches for the year, and speed up how it picks them. [#51339]

## [2.0.0] - 2026-08-10
### Added
- Time axis: Accept a tickResolution hint on the x-axis options so callers that know the data's bucket size can set tick formats directly instead of relying on inference. [#51017]

### Changed
- Time axis: Pick tick formats by bucket resolution as well as span — hour ticks (with the date at midnight boundaries) for sub-daily series spanning up to a week, and month ticks (with the year at January) instead of full dates for month-or-coarser buckets. [#51010]
- Update package dependencies. [#50509]
- Zoom: Expose the reset button's shadow as `--a8c-charts-elevation-xs`, replacing the `--wpds-elevation-xs` token removed in `@wordpress/theme` 1.0.0. [#50509]
- Zoom: Restore the accessible tooltip on the reset control. `@wordpress/ui` is no longer bundled into the package output, so each consumer's bundler now resolves it. It remains a dependency and resolves from node_modules by default, but a bundler that externalizes `@wordpress/*` to `window.wp.*` must bundle `@wordpress/ui` instead — `window.wp.ui` does not exist. [#51016]

### Fixed
- Time axis: Show date ticks rather than hour ticks for a daily-bucket pair spanning exactly one day. [#51013]

## [1.12.0] - 2026-08-03
### Added
- New `legend.collapseGroups` option folds series that share a `group` into a single legend item, labelled by the group's primary series; with `legend.interactive` that item toggles the whole group in one click. Off by default, so legends keep one item per series unless you opt in. Available on the bar, line and area charts. The line chart gains a `rescaleYOnVisibilityChange` prop (matching the area chart) to pin the value axis to the full data range while series are hidden; and when every series is hidden, the grid and axes are dropped so the empty state stands on its own. The area chart's `rescaleYOnLegendToggle` prop is deprecated in favour of `rescaleYOnVisibilityChange` (still honoured as an alias). [#50194]

### Changed
- Zoom: Render the reset control with the WordPress UI Button, fix keyboard activation, expose the selection rectangle's colors as `--a8c-charts-color-zoom-selection` and `--a8c-charts-color-zoom-selection-stroke`, and document the `zoomable` prop for the line and area charts. [#50796]

## [1.11.0] - 2026-07-27
### Added
- Add a `fitRows` prop to LeaderboardChart so a chart in a fixed-height container shows only the rows that fit instead of scrolling. [#50688]

### Changed
- Standardize CSS custom properties on the `--a8c-charts-{category}-{name}` naming convention; existing override variables keep working via deprecated aliases. [#50656]

### Fixed
- Leaderboard: Distinguish unavailable percentage changes from missing comparison data. [#50690]

## [1.10.3] - 2026-07-22
### Fixed
- LeaderboardChart: Keep row spacing and column alignment identical whether or not a row is interactive. [#50657]

## [1.10.2] - 2026-07-20
### Added
- Add HeatmapChart min/max cell size bounds and floor an all-zero heatmap at the scale bottom instead of full intensity. [#50517]

### Changed
- Make calendar heatmaps render ragged edges by default, with out-of-range days skipped by hover and keyboard navigation. [#50520]
- Update package dependencies. [#50510] [#50529]

### Fixed
- Keep aspectRatio charts within their parent on both axes so a height-constrained container no longer overflows vertically. [#50468]

## [1.10.1] - 2026-07-13
### Changed
- HeatmapChart: Fix the grid's ARIA structure, shrink to fit short containers instead of scrolling, hide the colliding partial first-month calendar label, and keep in-cell text legible on themed and dark backgrounds. [#50136]
- Reserve the y-axis tick label dx offset in the auto margin so the widest label no longer clips at the chart edge. [#50366]

### Fixed
- Leaderboard Chart: Avoid fabricated deltas for rows without matching comparison data. [#50196]

## [1.10.0] - 2026-07-09
### Added
- Add GeoChart error reporting. [#50251]

### Changed
- Update package dependencies. [#49272]
- Update WPDS design tokens to the @wordpress/theme 0.16/0.17 names and migrate the Storybook decorator to the public ThemeProvider export (see https://github.com/WordPress/gutenberg/blob/trunk/packages/theme/CHANGELOG.md#0160-2026-06-24 ). [#49272]

## [1.9.0] - 2026-07-06
### Added
- Add HeatmapChart for matrix and calendar/contribution-style data, with a compact mode and a composition color-scale legend. [#50065]

### Changed
- Bar Chart: Declare a local process type so the comparison-bars module type-checks when imported as source by other packages. [#49205]
- Replace hardcoded surface, foreground, and UI colors with WPDS design tokens. [#49946]
- Tokenize box-shadow, transition, and animation values with WPDS elevation and motion tokens, making elevation and motion themeable. [#49947]
- Update package dependencies. [#50097] [#50183] [#50212]

### Fixed
- Conversion Funnel Chart: Let the funnel shrink to fit height-constrained cards instead of enforcing a 200px minimum that forced a scrollbar. [#50163]
- GeoChart: Load the required Google Charts package explicitly. [#50018]
- Line Chart: Fix typing on `.gradient.from` and `.gradient.to` to better match behavior and documentation. [#50212]

## [1.8.1] - 2026-06-26
### Fixed
- Fix Bar Chart comparison mode — pair the keyboard tooltip with the focused bar, keep the value axis zero-based, and make the tooltip label/value separator translatable. [#49959]

## [1.8.0] - 2026-06-24
### Added
- Add comparison mode to the Bar Chart — a translucent shadow bar (standard slot width, 50% opacity) rendered behind each primary bar, paired by group. Primary bars are narrowed to 1/widthFactor of the slot (default widthFactor 1.5 → ~67% width, centered), with widthFactor as the single control. [#49676]

### Changed
- Add an internal Center layout primitive and use it for centered chart wrappers. [#49164]

## [1.7.0] - 2026-06-23
### Added
- Leaderboard interactive rows gain an opt-in `ariaLabel` for image-only labels, and the hover affordance now shrinks each bar in proportion to its length so small-share rows stay consistent. [#49812]

### Changed
- Add React 19 compatibility for consumers. [#49661]
- Type `leaderboardChart.labelSpacing` as a WPDS `GapSize` token instead of `number` (the numeric value was silently ignored by `@wordpress/ui`'s Stack) to fix `@wordpress/ui` 0.15 type errors. [#49797]

## [1.6.0] - 2026-06-22
### Added
- Allow Leaderboard items to be made interactive via a per-entry onClick, rendering the row as a keyboard-accessible button with a hover chevron. [#49733]

### Changed
- Update package dependencies. [#49594] [#49631] [#49691] [#49757]

## [1.5.3] - 2026-06-10
### Changed
- Update package dependencies. [#49273]

## [1.5.2] - 2026-06-08
### Changed
- Internal updates.

## [1.5.1] - 2026-06-05
### Changed
- Charts: clip zoomable LineChart/AreaChart series to the plot area so zoomed views don't paint outside the axes. [#49357]
- Update dependencies. [#49354]

## [1.5.0] - 2026-06-01
### Added
- Charts: Optional zoomable X-axis on LineChart and AreaChart. Pass `zoomable` to enable drag-to-zoom; a reset button appears in the top-right while zoomed. [#49167]

### Changed
- Charts: AreaChart Y-axis now rescales to the visible series when interactive legends toggle items off. Pass `rescaleYOnLegendToggle={ false }` to restore the previous pinned-extent behavior. [#49241]
- Update package dependencies. [#48404]

## [1.4.3] - 2026-05-25
### Changed
- Update dependencies.

## [1.4.2] - 2026-05-21
### Changed
- Update package dependencies. [#48405] [#49012]

## [1.4.1] - 2026-05-19
### Changed
- Keep stacked area chart paths mounted on legend toggle so only the hidden series animates down and the y-axis stays fixed. [#48804]

## [1.4.0] - 2026-05-14
### Changed
- Charts: Expose a source-side `./style.css` alias so monorepo consumers can resolve the import without a prior build. [#48682]
- Charts: Expose tickValues on AxisOptions and nice on ScaleOptions so callers can force exact axis ticks. [#48722]
- Update package dependencies. [#48695] [#48696]

### Removed
- Charts: Remove the `useTooltipPortalRelocator` hook and the `portalContainer` prop on `GlobalChartsProvider`. The relocator (added in #47118 / 0.56.4) caused tooltip glyphs and the tooltip box to drift away from the chart line by exactly the page scroll offset on scrolled pages. [#48617]

## [1.3.1] - 2026-05-11
### Changed
- Update dependencies.

## [1.3.0] - 2026-05-04
### Added
- Charts: Add AreaChart component for stacked and overlapping area visualisations. [#48388]

### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [1.2.1] - 2026-04-27
### Changed
- Update package dependencies. [#48302]

## [1.2.0] - 2026-04-20
### Changed
- Charts: Replace hard-coded spacing and border values in module SCSS with WPDS dimension and border design tokens. [#48019]
- Update package dependencies. [#48106] [#48126] [#48141]

## [1.1.1] - 2026-04-15
### Changed
- Charts: Document WordPress UI + Theme integration defaults. [#48020]
- Charts: Replace ad-hoc flexbox layouts with @wordpress/ui Stack across legend, conversion funnel, line chart, geo chart, conversion funnel tooltip, and donut story. [#47981]
- Update package dependencies. [#47907]

## [1.1.0] - 2026-04-10
### Changed
- Replace hardcoded typography values with WPDS design tokens for font family, size, weight, and line height. [#47989]
- Replace __experimentalText from @wordpress/components with stable Text from @wordpress/ui. [#47894]
- Update package dependencies. [#47890] [#47998]

### Fixed
- Fix Line Chart Annotations Custom and Alert story errors in Storybook by replacing the CJS-only gridicons dependency with @wordpress/icons. [#47990]
- Storybook: Replace manual design-system token override with real WPDS ThemeProvider. [#47983]

## [1.0.2] - 2026-04-06
### Changed
- Conversion Funnel Chart: Rename non-BEM classnames to BEM modifiers. [#47854]
- Update package dependencies. [#47870] [#47886]

### Fixed
- Fix conversion funnel chart color flicker on initial render by deferring CSS transitions until the color palette is resolved. [#47851]

## [1.0.1] - 2026-03-30
### Security
- Sanitize GeoChart HTML tooltip content with DOMPurify. [#47789]

### Changed
- Bump minimum Node version to 20.11. [#47770]
- Support all CSS color formats (HSL, HSLA, RGB, RGBA, named colors) in theme colors. [#46349]
- Update package dependencies. [#47799]

### Fixed
- ChartLayout: Display SVG as block to avoid unexpected resizing in certain browser environments. [#47802]

## [1.0.0] - 2026-03-24
### Changed
- Internal updates. [#43811]

## [0.59.0] - 2026-03-23
### Added
- ChartLayout: Add component for shared chart and legend layout. [#47554]

### Changed
- Move tooltip portal containerRef from ChartLayout to inner svg-wrapper in pie charts. [#47619]
- Remove internal hooks, utilities, and types from public exports to reduce API surface. [#47703]
- Remove `percentage` from DataPointPercentage interface. [#47668]
- Standardize legend stories and documentation across all chart types. [#47545]
- Update package dependencies. [#47684] [#47719]

### Removed
- Remove individual chart entry point exports in favor of the main package entry point for v1. [#47673]

### Fixed
- Derive default legend shape from chart type in composition API. [#47671]
- Fix broken story references and simplify legend sections in Storybook docs. [#47663]
- Fix empty-state text wrapping when all legend items are hidden. [#47620]

## [0.58.0] - 2026-03-16
### Security
- Fix ReDoS vulnerability in date parsing timezone detection. [#47524]

### Changed
- Breaking: Consolidate flat legend props into a nested legend configuration object on BaseChartProps. [#47506]
- Charts: Fix Legend position prop in the composition API so that legends render in the correct top or bottom slot. [#47478]
- Remove useHasLegendChild hook from @automattic/charts/hooks (charts now derive legend presence from useChartChildren). [#47478]
- Update dependencies. [#47472]

### Fixed
- Bundle fast-deep-equal as a non-external dependency to fix compatibility with webpack strict ESM mode. [#47372]

## [0.57.0] - 2026-03-09
### Added
- Add identity-obj-proxy to enable CSS module class assertions in tests. [#47476]

### Changed
- BREAKING: Legend: Replace individual visx styling props with itemStyles, labelStyles, shapeStyles objects, rename legendItemClassName to itemClassName, add labelClassName, and move maxWidth/textOverflow into labelStyles. LeaderboardChart: replace legendShapeWidth/legendShapeHeight with legendShapeStyles. [#47454]
- Breaking: Legend theme properties (`legendShapeStyles`, `legendLabelStyles`, `legendContainerStyles`) are now nested under a `legend` object (`legend.shapeStyles`, `legend.labelStyles`, `legend.containerStyles`) in `ChartTheme`. [#47439]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update package dependencies. [#47496]

### Fixed
- Fix leaderboard chart height calculation to include legend layout and keep responsive sizing by default. [#47369]
- Fix zero-value bars not visible in small chart heights by ensuring minimum pixel-based value. [#47477]
- Legend: Fix value rendering for falsy values (e.g. 0), guard against empty string spans, make value optional in types, and use index-based lookup for better performance. [#47459]

## [0.56.7] - 2026-03-02
### Changed
- Improve AI agent documentation and validation workflow for chart development. [#47334]
- Standardize chart documentation structure: add Responsive Behavior and Legends as standard sections, remove Browser Compatibility and Performance Considerations sections, and align all chart docs to established template. [#47363]

## [0.56.6] - 2026-02-26
### Changed
- Simplify relocated portal positioning with CSS inset shorthand. [#47220]
- Update package dependencies. [#47285] [#47300] [#47309]

### Fixed
- Fix chart height and size calculations for Pie Chart and variants. [#47074]
- Fix `PieSemiCircleChart` height and size calculations to be responsive by default, maintaining 2:1 width-to-height ratio. [#47312]
- Tooltip: Prevent flash at origin before visx calculates correct position. [#47189]

## [0.56.5] - 2026-02-23
### Changed
- Add dynamic x‑axis margin in `LineChart` to prevent crowded/clipped tick labels. [#45815]

## [0.56.4] - 2026-02-19
### Changed
- Build: strip data-testid attributes from production builds to reduce bundle size and keep the DOM cleaner. [#47185]

### Fixed
- ConversionFunnelChart: Default to filling the parent container height and add a height prop for explicit sizing. [#47119]
- Relocate visx tooltip portals from document.body into the chart container to fix z-index stacking issues with sticky headers and other positioned elements. [#47118]

## [0.56.3] - 2026-02-18
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. [#47149]

## [0.56.2] - 2026-02-16
### Changed
- Internal updates.

## [0.56.1] - 2026-02-12
### Changed
- Remove redundant moduleNameMapper from jest config. [#46962]
- Update package dependencies. [#47099]

### Fixed
- Allow responsive wrapper to shrink properly in flex layouts by adding min-width and min-height CSS properties. [#47070]
- Compatibility: Clean up deprecated CSS. [#47067]

## [0.56.0] - 2026-02-10
### Added
- Add `renderTooltip` prop for custom tooltip rendering in pie charts. [#46971]

### Changed
- Responsive charts now fill parent container by default instead of using a fixed aspect ratio. [#46846]

### Fixed
- Bundle `@wordpress/ui` into dist output to prevent runtime errors in consumers using wp-build. [#47004]
- Fix tooltip positioning when container moves without triggering containerBounds refresh. [#46963]

## [0.55.0] - 2026-02-04
### Changed
- Update package dependencies. [#46933]

### Fixed
- Fix Sparkline component export paths in package.json and update documentation to include GeoChart, Sparkline, and TrendIndicator components. [#46842]

## [0.54.3] - 2026-02-03
### Changed
- Update package dependencies. [#46905]

### Fixed
- Add missing stories referenced by Storybook MDX docs. [#46883]

## [0.54.2] - 2026-02-02
### Changed
- Update package dependencies. [#46854]

## [0.54.1] - 2026-01-26
### Changed
- Update dependencies.

## [0.54.0] - 2026-01-21
### Added
- Add labelOverflow ellipsis option to truncate long axis labels for bar chart. [#46656]

## [0.53.4] - 2026-01-19
### Changed
- Update package dependencies. [#46647]

## [0.53.3] - 2026-01-14
### Changed
- Update package dependencies. [#46552]

## [0.53.2] - 2026-01-07
### Changed
- Update package dependencies. [#46456]

## [0.53.1] - 2026-01-06
### Added
- Add animation support to Sparkline chart component. [#46333]
- Add Geo Chart exports to package. [#46438]

## [0.53.0] - 2025-12-22
### Added
- Add Geo chart [#45883]
- Add TrendIndicator component for displaying directional trends with values [#46213]
- GeoChart: Add region and resolution props for state/province-level map views [#46332]

### Changed
- Change Geo Chart data format to handle all Google Charts data [#46330]
- Update package dependencies. [#46362] [#46363]

### Fixed
- Charts: Add documentation and API references of animation feature. [#46326]

## [0.52.0] - 2025-12-15
### Added
- Add new sparkline chart type. [#46165]

### Changed
- Restructure directories to allow expansion of library. [#46232]

## [0.51.0] - 2025-12-11
### Changed
- Update package dependencies. [#46245]

### Removed
- Remove Woo and Jetpack themes [#46119]

## [0.50.2] - 2025-12-08
### Changed
- Internal updates.

## [0.50.1] - 2025-12-01
### Changed
- Update package dependencies. [#46143]

### Fixed
- Fix zero value tooltip in conversion funnel chart. [#46106]
- Improve guessOptimalNumTicks to use custom formatter and handle empty data. [#46096]

## [0.50.0] - 2025-11-26
### Added
- Add Charts utils to package exports [#46095]
- Global theme: enable color generation from CSS custom properties [#45889]

## [0.49.1] - 2025-11-20
### Changed
- Update package dependencies. [#46022]

### Fixed
- Localize numbers in legend labels and tooltips [#45991]

## [0.49.0] - 2025-11-19
### Added
- Add animation in circular shaped charts. [#45870]
- Add usePrefersReducedMotion hook for accecibility. [#45955]

## [0.48.0] - 2025-11-18
### Changed
- Remove inline styles from containers to allow consumer overrides. [#45953]

## [0.47.0] - 2025-11-17
### Added
- Chart: Add animation support. [#45837]

### Changed
- Update package dependencies. [#45915] [#45958]

## [0.46.3] - 2025-11-12
### Changed
- Internal updates.

## [0.46.2] - 2025-11-10
### Changed
- Update package dependencies. [#45737]

## [0.46.1] - 2025-11-03
### Fixed
- Fix lints. [#45658]

## [0.46.0] - 2025-10-28
### Added
- Add interactive legend support to LeaderboardChart. [#45581]

### Changed
- Update package dependencies. [#45652]

## [0.45.0] - 2025-10-27
### Added
- Add interactive legend support to BarChart. [#45561]
- Add interactive legend to pie charts. [#45580]

## [0.44.0] - 2025-10-21
### Changed
- Improve legends toggling. [#45545]

## [0.43.0] - 2025-10-20
### Added
- Add legend interactivity. [#45506]
- Show ticks in year format when the interval is more than a year. [#45529]

### Changed
- Add Group Storybook controls. [#45503]

## [0.42.0] - 2025-10-14
### Changed
- Leaderboard chart: Update exports and layout flex behavior. [#45480]

## [0.41.1] - 2025-10-13
### Fixed
- Fix conversion funnel height inconsistency when toggling comparison mode. [#45434]

## [0.41.0] - 2025-10-08
### Added
- Add custom legend support. [#45347]
- Set the color of the axis labels via the theme. [#45406]
- Legend: Update docs. [#45391]
- Show ticks in hours when the interval is less than 24 hours. [#45390]

### Changed
- Separate API reference documentation from usage documentation. [#45322]

## [0.40.0] - 2025-10-06
### Added
- Add `legendItemClassName` prop for custom legend item styling. [#45286]

### Changed
- Update package dependencies. [#45334] [#45335]

## [0.39.0] - 2025-09-29
### Added
- Generate extra colors from theme colors if needed. [#45276]
- Global Charts context: Add documentation. [#45313]
- Guess a better x-axis ticks value in line charts. [#45259]
- Line Chart: Add support for annotated line section. [#45284]

### Changed
- Improve tooltip positioning in pie charts. [#45237]
- Conversion Funnel chart: Use global charts context theme for consistency. [#45264]

## [0.38.2] - 2025-09-22
### Changed
- Update dependencies.

## [0.38.1] - 2025-09-19
### Changed
- Update package dependencies. [#45241]

## [0.38.0] - 2025-09-19
### Added
- Add get element styles utility to global context. [#45207]

### Changed
- Update package dependencies. [#45229]

## [0.37.0] - 2025-09-15
### Changed
- Handle legend overflow when not enough space. [#45144]

## [0.36.0] - 2025-09-11
### Added
- Leaderboard chart: Add legend support. [#45126]

### Changed
- Leaderboard chart: Make docs consistent with other charts. [#45125]
- Update package dependencies. [#45127]

## [0.35.0] - 2025-09-10
### Added
- Export all unresponsive charts. [#45129]

### Removed
- Deprecate ThemeProvider in favor of GlobalChartsProvider. [#45081]

## [0.34.1] - 2025-09-08
### Fixed
- Fix Type error with legendValueDisplay. [#45099]

## [0.34.0] - 2025-09-08
### Changed
- Leaderboard Chart: Extend BaseChartProps [#45100]

### Fixed
- Fix SASS and CSS Modules processing. [#45098]

## [0.33.0] - 2025-09-08
### Added
- Add ability to control percentage vs. value display. [#45052]

### Changed
- Leaderboard Chart: Use GlobalContextProvider theme for colors. [#45067]
- Update package dependencies. [#45027] [#45097]
- Use `tsup` for builds. [#45051]

### Fixed
- Allow type-checking of tests and stories. [#45082]

## [0.32.0] - 2025-09-02
### Added
- Add controls for label visibility. [#45040]

### Changed
- Fix the conversion-funnel-chart component export. [#45033]
- Format percentage values to be prettier. [#45032]
- Use a global context provider for theme configuration in all stories. [#45028]
- Use `getStringWidth` for label size calculations. [#45030]

### Fixed
- Prevent z-index issue across all charts. [#45043]

## [0.31.0] - 2025-09-01
### Added
- Add an agents.md file to project root. [#44954]
- Ensure stable colors for series groups. [#44730]
- Pie Chart: Refactor to improve readability. [#44989]

### Changed
- Enhance ConversionFunnelChart with render props and TooltipInPortal. [#45019]
- Refactor shared components, hooks and utils. [#44971]

### Fixed
- Fix label background and text color. [#44990]
- Refactor leaderboard chart to remove progress bar. [#44982]

## [0.30.0] - 2025-08-27
### Added
- Export ConversionFunnelChart for usage outside. [#44952]

### Changed
- Storybook: Consolidate sample data across stories for consistency and maintainability. [#44903]

## [0.29.0] - 2025-08-25
### Changed
- Consolidate and clean up pie chart composition API. [#44856]

## [0.28.0] - 2025-08-21
### Added
- Add composition legend to pie family charts. [#44796]
- Add theme to global context and use instead of that from theme provider. [#44809]

## [0.27.0] - 2025-08-18
### Added
- Add support for custom labels in the leaderboard chart for greater flexibility. [#44751]

## [0.26.0] - 2025-08-14
### Added
- Bar Chart: Add composition API. [#44771]
- Line Chart: Add composition legends. [#44691]
- Line Chart: Add comparison style to theme. [#44676]

### Changed
- Update legend positioning and alignment. [#44747]
- Update package dependencies. [#44701]

## [0.25.0] - 2025-08-11
### Added
- Add internationalization. [#44652]

### Changed
- Improve legend functionality and tidy up some legend layout issues. [#44573]
- Update package dependencies. [#44677]

### Removed
- Remove redundant internal chart ID. [#44728]

### Fixed
- Fix legend alignment issues for right-aligned vertical legends. [#44622]

## [0.24.0] - 2025-08-04
### Added
- Add Conversion Funnel Chart document to Storybook index page. [#44548]

### Fixed
- Tests: Specify locale in tooltip tests. [#44594]

## [0.23.1] - 2025-08-01
### Fixed
- Line Chart: Improve pointer event types. [#44510]

## [0.23.0] - 2025-07-30
### Added
- Add component ConversionFunnelChart. [#44433]
- Add showZeroValues option to BarChart to render zero-value with a small visible value. [#44443]

### Fixed
- Charts: Fix TS errors related to missing React import in stories. [#44190]
- Fix top margin for semi cicle chart. [#44539]

## [0.22.0] - 2025-07-28
### Added
- Add a standalone chart legend component. [#44245]
- Add docs for various charts. [#44441] [#44465] [#44466] [#44467]

### Changed
- Apply theme to the LeaderboardChart component. [#44419]

### Fixed
- Fix issue where pie chart can be cut off. [#44490]

## [0.21.0] - 2025-07-25
### Added
- Add Storybook docs introduction. [#44427]

### Changed
- Fix export structure for charts. [#44440]
- Remove non-production files from built package. [#44438]

## [0.20.0] - 2025-07-23
### Added
- Line Chart: Add documentation. [#44410]

## [0.19.1] - 2025-07-22
### Changed
- Remove dependency on jetpack-components. [#44411]

## [0.19.0] - 2025-07-21
### Added
- Added more exports for Woo Analytics to get rid of visx dependencies. [#44390]

## [0.18.0] - 2025-07-21
### Added
- Add keyboard navigation support for bar and line charts. [#44036]
- Add Woo Analytics Leaderboard chart component. [#44299]
- Line chart: Add documentation for annotations. [#44361]
- Line chart: Add support for custom interactive annotations. Includes a breaking change to the annotations API, from an `annotations` prop to a compound component pattern. [#44131]

### Changed
- Replace `lodash` with `deepmerge`. [#44316]
- Update package dependencies. [#44356]

## [0.17.0] - 2025-07-14
### Added
- Add foundation for ChartContext system. [#44189]

### Changed
- Update package dependencies. [#44219]

## [0.16.2] - 2025-07-08
### Changed
- Update package dependencies. [#44217]

## [0.16.1] - 2025-07-03
### Changed
- Update package dependencies. [#44151]

## [0.16.0] - 2025-07-01
### Added
- Line chart: Add keyboard navigation support. [#43962]

## [0.15.0] - 2025-06-30
### Added
- Add new `legendHorizontalAlign` and `legendVerticalAlign` props to chart legend components, allowing flexible positioning of legends. [#43979]
- Bar chart: Support date literal parsing. [#44101]
- Line chart: Add annotation support. [#43978]
- Update exports config to work with Jetpack. [#43870]

### Changed
- Replace absolute positioning with flexbox. [#44085]
- Update package dependencies. [#44020]

### Removed
- Remove unused `legendAlign` references and consolidate legend storybook item grouping. [#44100]
- Remove unused `legend-stories.tsx` file. [#44120]

### Fixed
- Fix chart flickering on initial load. [#44062]
- Fix internal resolution in Jetpack monorepo. [#44102]
- Line chart: Remove duplicate stories and centralize story config. [#43994]
- Properly pass `key` to JSX. [#44128]

## [0.14.0] - 2025-06-16
### Added
- Allow setting the glyphs array in the theme to have these rendered in the line chart [#43875]
- Bar chart: Add support for pattern fill for accessibility [#43812]
- Line chart: Add support for Tooltip crosshairs [#43921]
- Show glyph in legends [#43851]

### Changed
- Line chart: Organise stories for easier browsing [#43922]

### Fixed
- Fix useElementHeight hook to use a callback ref for reliable height measurement [#43896]

## [0.13.0] - 2025-06-11
### Added
- Add responsive configuration options for charts [#43871]
- Add supports for customizing legend label/container styles [#43868]
- Charts: Add support for the glyph at the start of the line chart [#43819]
- Support date literals [#43791]

### Changed
- Janitorial: clean up dependency versions. [#43841]
- Set SVG overflow to visible in bar-chart and line-chart styles [#43869]

### Fixed
- Chart components now subtract legend height from total height, ensuring the rendered chart (including legend) does not exceed the specified height prop [#43844]
- Fix default bar chart gridVisibility [#43845]
- Fix output CSS file name [#43842]

## [0.12.1] - 2025-06-06
### Fixed
- Fix @automattic/number-formatters dependency issue [#43813]

## [0.12.0] - 2025-06-06
### Added
- Add bar list chart component [#43763]
- Added support for customizable legend shapes/styles [#43792]
- Charts: Expose types from the charts library and visx package [#43723]
- Enhance BarChart component to support horizontal orientation [#43741]
- Support tick dasharray overridden by series data [#43761]

### Changed
- Add dynamic chart margin calculation and improve Y-axis tick formatting [#43679]
- Refactor BarChart to use @visx/xychart [#43677]
- Update dependencies. [#43068]
- Update package dependencies. [#43326] [#43354] [#43398] [#43399] [#43400] [#43516] [#43578] [#43718] [#43734] [#43766]

### Removed
- Removed animation for line and bar charts [#43809]

### Fixed
- Charts: use color set from the data for the stroke as legend if available and fallback to theme color if it was not available [#43772]
- Fix @rollup/plugin-typescript warnings [#43742]
- Fixed smoothing is not working when specified [#43810]
- Fix tooltip causing horizontal scrollbars to appear [#43613]
- Linting: Fix more Stylelint violations. [#43213]

## [0.11.4] - 2025-04-10
### Changed
- Internal updates.

## [0.11.3] - 2025-04-10
### Changed
- Internal updates.

## [0.11.2] - 2025-04-10
### Changed
- Internal updates.

## [0.11.1] - 2025-04-10
### Added
- Export DataPoint, DataPointDate and SeriesData types [#42981]

### Changed
- Code: First pass of style coding standards. [#42734]
- Update package dependencies. [#42762] [#42809]

### Fixed
- Code: Update stylesheets to use hex instead of named colors. [#42920]
- Code: Update stylesheets to use WordPress font styles. [#42928]
- Fixed TS type checking in the monorepo [#42817]

## [0.11.0] - 2025-03-26
### Added
- Chart library: adds new curve smoothing option to linechart [#42281]

## [0.10.1] - 2025-03-18
### Added
- Introduce Theme seriesLineStyles property [#42530]

### Changed
- Update package dependencies. [#42509] [#42511]

### Fixed
- Bar chart: fix tickFormat not working issue [#42524]

## [0.10.0] - 2025-03-17
### Changed
- Bar chart: align options with line chart [#42448]
- Update package dependencies. [#42163] [#42384]

## [0.9.0] - 2025-03-02
### Added
- Expose event handling for line chart [#42168]

## [0.8.4] - 2025-02-27
### Fixed
- Line chart: no need for min x tick num [#42087]

## [0.8.3] - 2025-02-25
### Changed
- Set options as optional for series [#42047]
- Update package dependencies. [#41955]

## [0.8.2] - 2025-02-19
### Added
- Add yScale options support. [#41866]

### Changed
- Updated package dependencies. [#41578]

### Fixed
- Line chart: support custom tooltips [#41738]

## [0.8.1] - 2025-02-04
### Fixed
- Charts: fixed type exports [#41562]

## [0.8.0] - 2025-02-04
### Added
- Charts: add additional testing for library [#41449]
- Charts: add line smoothing toggle on line chart [#41495]
- Charts: adds donut pie chart story [#41496]
- Charts: adds tests for mouse-handler hook, responsive HOC, and grid control [#41455]
- Charts: adds tests for semi circle chart [#41416]

### Changed
- Small type and style fixes [#41523]
- Updated package dependencies. [#41491]

## [0.7.1] - 2025-02-04
### Changed
- Internal updates.

## [0.7.0] - 2025-01-31
### Added
- Automatic margin for axis labels [#41325]
- Charts: adds tests and fixes to bar chart component [#41296]
- Charts: adds tests for line chart component [#41174]
- Line chart: draw x-axis and ticks [#41346]
- Line chart: use natural curve [#41293]
- Y axis non-zero start for line chart [#41291]

### Changed
- Introduce `children` PieChart property [#41289]
- Only use area line for line chart [#41292]
- Updated package dependencies. [#41286]

## [0.6.0] - 2025-01-23
### Changed
- size props renamed to width for semi circle chart [#41270]

## [0.5.0] - 2025-01-22
### Changed
- Simplify rollup config and remove a cjs import [#41266]

## [0.4.0] - 2025-01-22
### Added
- Added passing through options for X, Y axis [#41109]
- Add gradient fill for line chart [#41143]
- Charts: add responsive chart stories [#41018]
- Charts: adds dependencies and config for jest testing. Adds some initial tests to pie chart component [#41148]
- Charts: adds more pie chart tests [#41175]

### Changed
- Changed back to build with Rollup [#41234]
- Introduce gapScale and cornerScale properties [#41033]
- PieChart: iterate a bit over component API [#40993]

## [0.3.0] - 2025-01-12
### Changed
- make charts responsive [#40922]

### Fixed
- Fixed React reference [#40978]

## [0.2.3] - 2025-01-12
### Changed
- Replace Rollup with Webpack for charts [#40912]
- Updated package dependencies. [#40841]

## [0.2.2] - 2025-01-03
### Changed
- Switching esbuild to rollup for better treeshaking. [#40817]
- Updated package dependencies. [#40798]

## [0.2.1] - 2024-12-31
### Added
- Added dist to mirror repo [#40776]

## [0.2.0] - 2024-12-31
### Added
- Charts: adds grid component to charts [#40683]

### Fixed
- Fixing incorrect TS build. [#40761]

## 0.1.0 - 2024-12-20
### Added
- Adding a theme provider to Automattic Charts [#40558]
- Adding build option for Charts. [#40676]
- Adding new chart type - pie chart. [#40581]
- Adding new chart type. [#40466]
- Adding support for multiple data series to the Bar chart component. [#40641]
- Adding support for mutliple data series for the line charts. [#40605]
- Chart library: add legend component [#40594]
- Charts: adds Barchart functionality and storybook item [#40353]
- Charts: adds tooltip component [#40495]
- Initial version. [#40250]

### Changed
- Chart Library: Update tooltip component [#40582]
- Update PieSemiCircleChart component [#40625]

### Fixed
- Fixed lints following ESLint rule changes for TS [#40584]
- Fixing a bug in Chart storybook data. [#40640]

[4.20.1]: https://github.com/Automattic/charts/compare/v4.20.0...v4.20.1
[4.20.0]: https://github.com/Automattic/charts/compare/v4.19.5...v4.20.0
[4.19.5]: https://github.com/Automattic/charts/compare/v4.19.4...v4.19.5
[4.19.4]: https://github.com/Automattic/charts/compare/v4.19.3...v4.19.4
[4.19.3]: https://github.com/Automattic/charts/compare/v4.19.2...v4.19.3
[4.19.2]: https://github.com/Automattic/charts/compare/v4.19.1...v4.19.2
[4.19.1]: https://github.com/Automattic/charts/compare/v4.19.0...v4.19.1
[4.19.0]: https://github.com/Automattic/charts/compare/v4.18.0...v4.19.0
[4.18.0]: https://github.com/Automattic/charts/compare/v4.17.0...v4.18.0
[4.17.0]: https://github.com/Automattic/charts/compare/v4.16.2...v4.17.0
[4.16.2]: https://github.com/Automattic/charts/compare/v4.16.1...v4.16.2
[4.16.1]: https://github.com/Automattic/charts/compare/v4.16.0...v4.16.1
[4.16.0]: https://github.com/Automattic/charts/compare/v4.15.2...v4.16.0
[4.15.2]: https://github.com/Automattic/charts/compare/v4.15.1...v4.15.2
[4.15.1]: https://github.com/Automattic/charts/compare/v4.15.0...v4.15.1
[4.15.0]: https://github.com/Automattic/charts/compare/v4.14.0...v4.15.0
[4.14.0]: https://github.com/Automattic/charts/compare/v4.13.0...v4.14.0
[4.13.0]: https://github.com/Automattic/charts/compare/v4.12.0...v4.13.0
[4.12.0]: https://github.com/Automattic/charts/compare/v4.11.1...v4.12.0
[4.11.1]: https://github.com/Automattic/charts/compare/v4.11.0...v4.11.1
[4.11.0]: https://github.com/Automattic/charts/compare/v4.10.0...v4.11.0
[4.10.0]: https://github.com/Automattic/charts/compare/v4.9.0...v4.10.0
[4.9.0]: https://github.com/Automattic/charts/compare/v4.8.0...v4.9.0
[4.8.0]: https://github.com/Automattic/charts/compare/v4.7.0...v4.8.0
[4.7.0]: https://github.com/Automattic/charts/compare/v4.6.0...v4.7.0
[4.6.0]: https://github.com/Automattic/charts/compare/v4.5.0...v4.6.0
[4.5.0]: https://github.com/Automattic/charts/compare/v4.4.0...v4.5.0
[4.4.0]: https://github.com/Automattic/charts/compare/v4.3.0...v4.4.0
[4.3.0]: https://github.com/Automattic/charts/compare/v4.2.0...v4.3.0
[4.2.0]: https://github.com/Automattic/charts/compare/v4.1.1...v4.2.0
[4.1.1]: https://github.com/Automattic/charts/compare/v4.1.0...v4.1.1
[4.1.0]: https://github.com/Automattic/charts/compare/v4.0.0...v4.1.0
[4.0.0]: https://github.com/Automattic/charts/compare/v3.2.0...v4.0.0
[3.2.0]: https://github.com/Automattic/charts/compare/v3.1.1...v3.2.0
[3.1.1]: https://github.com/Automattic/charts/compare/v3.1.0...v3.1.1
[3.1.0]: https://github.com/Automattic/charts/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/Automattic/charts/compare/v2.0.1...v3.0.0
[2.0.1]: https://github.com/Automattic/charts/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/Automattic/charts/compare/v1.12.0...v2.0.0
[1.12.0]: https://github.com/Automattic/charts/compare/v1.11.0...v1.12.0
[1.11.0]: https://github.com/Automattic/charts/compare/v1.10.3...v1.11.0
[1.10.3]: https://github.com/Automattic/charts/compare/v1.10.2...v1.10.3
[1.10.2]: https://github.com/Automattic/charts/compare/v1.10.1...v1.10.2
[1.10.1]: https://github.com/Automattic/charts/compare/v1.10.0...v1.10.1
[1.10.0]: https://github.com/Automattic/charts/compare/v1.9.0...v1.10.0
[1.9.0]: https://github.com/Automattic/charts/compare/v1.8.1...v1.9.0
[1.8.1]: https://github.com/Automattic/charts/compare/v1.8.0...v1.8.1
[1.8.0]: https://github.com/Automattic/charts/compare/v1.7.0...v1.8.0
[1.7.0]: https://github.com/Automattic/charts/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/Automattic/charts/compare/v1.5.3...v1.6.0
[1.5.3]: https://github.com/Automattic/charts/compare/v1.5.2...v1.5.3
[1.5.2]: https://github.com/Automattic/charts/compare/v1.5.1...v1.5.2
[1.5.1]: https://github.com/Automattic/charts/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/Automattic/charts/compare/v1.4.3...v1.5.0
[1.4.3]: https://github.com/Automattic/charts/compare/v1.4.2...v1.4.3
[1.4.2]: https://github.com/Automattic/charts/compare/v1.4.1...v1.4.2
[1.4.1]: https://github.com/Automattic/charts/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/Automattic/charts/compare/v1.3.1...v1.4.0
[1.3.1]: https://github.com/Automattic/charts/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/Automattic/charts/compare/v1.2.1...v1.3.0
[1.2.1]: https://github.com/Automattic/charts/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/Automattic/charts/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/Automattic/charts/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Automattic/charts/compare/v1.0.2...v1.1.0
[1.0.2]: https://github.com/Automattic/charts/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Automattic/charts/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Automattic/charts/compare/v0.59.0...v1.0.0
[0.59.0]: https://github.com/Automattic/charts/compare/v0.58.0...v0.59.0
[0.58.0]: https://github.com/Automattic/charts/compare/v0.57.0...v0.58.0
[0.57.0]: https://github.com/Automattic/charts/compare/v0.56.7...v0.57.0
[0.56.7]: https://github.com/Automattic/charts/compare/v0.56.6...v0.56.7
[0.56.6]: https://github.com/Automattic/charts/compare/v0.56.5...v0.56.6
[0.56.5]: https://github.com/Automattic/charts/compare/v0.56.4...v0.56.5
[0.56.4]: https://github.com/Automattic/charts/compare/v0.56.3...v0.56.4
[0.56.3]: https://github.com/Automattic/charts/compare/v0.56.2...v0.56.3
[0.56.2]: https://github.com/Automattic/charts/compare/v0.56.1...v0.56.2
[0.56.1]: https://github.com/Automattic/charts/compare/v0.56.0...v0.56.1
[0.56.0]: https://github.com/Automattic/charts/compare/v0.55.0...v0.56.0
[0.55.0]: https://github.com/Automattic/charts/compare/v0.54.3...v0.55.0
[0.54.3]: https://github.com/Automattic/charts/compare/v0.54.2...v0.54.3
[0.54.2]: https://github.com/Automattic/charts/compare/v0.54.1...v0.54.2
[0.54.1]: https://github.com/Automattic/charts/compare/v0.54.0...v0.54.1
[0.54.0]: https://github.com/Automattic/charts/compare/v0.53.4...v0.54.0
[0.53.4]: https://github.com/Automattic/charts/compare/v0.53.3...v0.53.4
[0.53.3]: https://github.com/Automattic/charts/compare/v0.53.2...v0.53.3
[0.53.2]: https://github.com/Automattic/charts/compare/v0.53.1...v0.53.2
[0.53.1]: https://github.com/Automattic/charts/compare/v0.53.0...v0.53.1
[0.53.0]: https://github.com/Automattic/charts/compare/v0.52.0...v0.53.0
[0.52.0]: https://github.com/Automattic/charts/compare/v0.51.0...v0.52.0
[0.51.0]: https://github.com/Automattic/charts/compare/v0.50.2...v0.51.0
[0.50.2]: https://github.com/Automattic/charts/compare/v0.50.1...v0.50.2
[0.50.1]: https://github.com/Automattic/charts/compare/v0.50.0...v0.50.1
[0.50.0]: https://github.com/Automattic/charts/compare/v0.49.1...v0.50.0
[0.49.1]: https://github.com/Automattic/charts/compare/v0.49.0...v0.49.1
[0.49.0]: https://github.com/Automattic/charts/compare/v0.48.0...v0.49.0
[0.48.0]: https://github.com/Automattic/charts/compare/v0.47.0...v0.48.0
[0.47.0]: https://github.com/Automattic/charts/compare/v0.46.3...v0.47.0
[0.46.3]: https://github.com/Automattic/charts/compare/v0.46.2...v0.46.3
[0.46.2]: https://github.com/Automattic/charts/compare/v0.46.1...v0.46.2
[0.46.1]: https://github.com/Automattic/charts/compare/v0.46.0...v0.46.1
[0.46.0]: https://github.com/Automattic/charts/compare/v0.45.0...v0.46.0
[0.45.0]: https://github.com/Automattic/charts/compare/v0.44.0...v0.45.0
[0.44.0]: https://github.com/Automattic/charts/compare/v0.43.0...v0.44.0
[0.43.0]: https://github.com/Automattic/charts/compare/v0.42.0...v0.43.0
[0.42.0]: https://github.com/Automattic/charts/compare/v0.41.1...v0.42.0
[0.41.1]: https://github.com/Automattic/charts/compare/v0.41.0...v0.41.1
[0.41.0]: https://github.com/Automattic/charts/compare/v0.40.0...v0.41.0
[0.40.0]: https://github.com/Automattic/charts/compare/v0.39.0...v0.40.0
[0.39.0]: https://github.com/Automattic/charts/compare/v0.38.2...v0.39.0
[0.38.2]: https://github.com/Automattic/charts/compare/v0.38.1...v0.38.2
[0.38.1]: https://github.com/Automattic/charts/compare/v0.38.0...v0.38.1
[0.38.0]: https://github.com/Automattic/charts/compare/v0.37.0...v0.38.0
[0.37.0]: https://github.com/Automattic/charts/compare/v0.36.0...v0.37.0
[0.36.0]: https://github.com/Automattic/charts/compare/v0.35.0...v0.36.0
[0.35.0]: https://github.com/Automattic/charts/compare/v0.34.1...v0.35.0
[0.34.1]: https://github.com/Automattic/charts/compare/v0.34.0...v0.34.1
[0.34.0]: https://github.com/Automattic/charts/compare/v0.33.0...v0.34.0
[0.33.0]: https://github.com/Automattic/charts/compare/v0.32.0...v0.33.0
[0.32.0]: https://github.com/Automattic/charts/compare/v0.31.0...v0.32.0
[0.31.0]: https://github.com/Automattic/charts/compare/v0.30.0...v0.31.0
[0.30.0]: https://github.com/Automattic/charts/compare/v0.29.0...v0.30.0
[0.29.0]: https://github.com/Automattic/charts/compare/v0.28.0...v0.29.0
[0.28.0]: https://github.com/Automattic/charts/compare/v0.27.0...v0.28.0
[0.27.0]: https://github.com/Automattic/charts/compare/v0.26.0...v0.27.0
[0.26.0]: https://github.com/Automattic/charts/compare/v0.25.0...v0.26.0
[0.25.0]: https://github.com/Automattic/charts/compare/v0.24.0...v0.25.0
[0.24.0]: https://github.com/Automattic/charts/compare/v0.23.1...v0.24.0
[0.23.1]: https://github.com/Automattic/charts/compare/v0.23.0...v0.23.1
[0.23.0]: https://github.com/Automattic/charts/compare/v0.22.0...v0.23.0
[0.22.0]: https://github.com/Automattic/charts/compare/v0.21.0...v0.22.0
[0.21.0]: https://github.com/Automattic/charts/compare/v0.20.0...v0.21.0
[0.20.0]: https://github.com/Automattic/charts/compare/v0.19.1...v0.20.0
[0.19.1]: https://github.com/Automattic/charts/compare/v0.19.0...v0.19.1
[0.19.0]: https://github.com/Automattic/charts/compare/v0.18.0...v0.19.0
[0.18.0]: https://github.com/Automattic/charts/compare/v0.17.0...v0.18.0
[0.17.0]: https://github.com/Automattic/charts/compare/v0.16.2...v0.17.0
[0.16.2]: https://github.com/Automattic/charts/compare/v0.16.1...v0.16.2
[0.16.1]: https://github.com/Automattic/charts/compare/v0.16.0...v0.16.1
[0.16.0]: https://github.com/Automattic/charts/compare/v0.15.0...v0.16.0
[0.15.0]: https://github.com/Automattic/charts/compare/v0.14.0...v0.15.0
[0.14.0]: https://github.com/Automattic/charts/compare/v0.13.0...v0.14.0
[0.13.0]: https://github.com/Automattic/charts/compare/v0.12.1...v0.13.0
[0.12.1]: https://github.com/Automattic/charts/compare/v0.12.0...v0.12.1
[0.12.0]: https://github.com/Automattic/charts/compare/v0.11.4...v0.12.0
[0.11.4]: https://github.com/Automattic/charts/compare/v0.11.3...v0.11.4
[0.11.3]: https://github.com/Automattic/charts/compare/v0.11.2...v0.11.3
[0.11.2]: https://github.com/Automattic/charts/compare/v0.11.1...v0.11.2
[0.11.1]: https://github.com/Automattic/charts/compare/v0.11.0...v0.11.1
[0.11.0]: https://github.com/Automattic/charts/compare/v0.10.1...v0.11.0
[0.10.1]: https://github.com/Automattic/charts/compare/v0.10.0...v0.10.1
[0.10.0]: https://github.com/Automattic/charts/compare/v0.9.0...v0.10.0
[0.9.0]: https://github.com/Automattic/charts/compare/v0.8.4...v0.9.0
[0.8.4]: https://github.com/Automattic/charts/compare/v0.8.3...v0.8.4
[0.8.3]: https://github.com/Automattic/charts/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/Automattic/charts/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/Automattic/charts/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/Automattic/charts/compare/v0.7.1...v0.8.0
[0.7.1]: https://github.com/Automattic/charts/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/Automattic/charts/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/Automattic/charts/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/Automattic/charts/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/charts/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Automattic/charts/compare/v0.2.3...v0.3.0
[0.2.3]: https://github.com/Automattic/charts/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/Automattic/charts/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/Automattic/charts/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/charts/compare/v0.1.0...v0.2.0
