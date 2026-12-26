# AGENTS.md

Guidance for AI coding agents working in this package.

## Overview

Jetpack Premium Analytics is the unified analytics dashboard for Jetpack-connected sites — a React SPA in wp-admin. It consolidates two older surfaces:

- **Jetpack Stats** — the Odyssey dashboard; backend from the `stats-admin` package, frontend built from `apps/odyssey-stats` in Calypso. Covers traffic, posts, subscribers, email stats, WordAds, and more.
- **Woo Analytics** — store reports (orders, products, customers, coupons, order attribution), from the private repo at https://github.com/woocommerce/woocommerce-analytics. The WooCommerce tab, its widgets and their report client live in `projects/packages/woocommerce-stats`.

- Composer package: `automattic/jetpack-premium-analytics`
- PHP namespace: `Automattic\Jetpack\PremiumAnalytics`
- Text domain / REST namespace: `jetpack-premium-analytics-pkg` / `jetpack-premium-analytics/v1`
  (the `-pkg` suffix keeps the package's domain distinct from the plugin slug it ships under;
  `Assets::alias_textdomain()` maps it back to the plugin's domain at runtime)

## How it works

`Analytics::init()` loads the generated `build/build.php` on requests that render an admin screen
(not on front-end page views, REST, cron, `admin-ajax.php`, or `admin-post.php` — see
`renders_admin_chrome()`). The one exception is the admin shell's guest endpoint, an `admin-ajax.php`
request that loads it through `load_as_admin_shell_guest()` after `admin_init`, to show Stats inside
another Jetpack page. The dashboard is served from one URL,
`?page=jetpack-premium-analytics-wp-admin` (`Analytics::MENU_PAGE_SLUG`), registered with
`Admin_Menu::add_top_level_menu()` so hosts can hide it via `jetpack_admin_menu_visibility`, and
gated on `Capabilities::VIEW_ANALYTICS`. REST requests reach the dashboard's data
without the build: `Dashboard_Support_Routes::boot_routes()` registers the routes on
`rest_api_init`, and `ensure_widget_registry_ready()` loads the widget manifest lazily, when a
route callback actually reads it. `@wordpress/boot` provides the SPA shell and routing; each route
under `routes/<name>/` is a lazy-loaded ES module discovered at build time from its `package.json`.
WordPress core or Jetpack's wp-build polyfills provide the WordPress script handles/modules used
by the dashboard, so the Gutenberg plugin is not required.

wp-build also generates an ungated full-page route at `?page=jetpack-premium-analytics`;
`Analytics::remove_full_page_interceptor()` disables it. Use only the `-wp-admin` page hooks and
filters.

On Jetpack sites the Jetpack plugin boots the package, or the Jetpack Stats plugin when Jetpack is
absent; both ask `Enablement::is_enabled()`. `Classic_Stats` owns the flag that retires the classic
Stats page.

Every section the site qualifies for is shown as a tab; see `docs/dashboard-sections.md`. The
WooCommerce tab and its sync opt-in register from the woocommerce-stats package. The same list the
tab bar gets over REST also reaches the client as `premium_analytics.sections` in the script data,
which is what keeps `/reports/…` behind a hidden tab out of reach: each report declares the tab it
belongs to, and `getReportDefinition()` treats one behind a hidden tab as unknown. The detail routes
follow their own report (`posts`, `videos`, `authors`) rather than declaring a tab.

## Structure

```text
src/class-analytics.php                 # entry: loads build, registers menu + routes
src/class-dashboard-support.php         # entry without Stats v2: dashboard API + shared script modules
src/dashboard-sections.php              # section API: registry helpers, section script data, REST
src/default-dashboard-sections.php      # the package's own sections, registered through that API
docs/dashboard-sections.md              # how a section is registered, served and rendered (diagrams)
src/widget-types.php                    # widget type API: registry helpers, metadata, availability filters
docs/dashboard-widgets.md               # how a widget type is registered, served and imported (diagram)
src/promos.php                          # promos: internal registry, availability gates, promo script data
docs/whats-new-channels.md              # which page shows a What's new announcement: channels by route
src/REST/class-api-proxy-controller.php # the WPCOM data proxy (PREFIX_CONFIG)
src/REST/class-notices-controller.php   # /notices route
src/Reports/Export/                     # /reports/csv-export route
src/Sync/                               # milestone tracker for the analytics full syncs
packages/data/src/api/                  # frontend fetch helpers (apiFetch)
packages/externals/                     # passthrough module for shared third-party libraries
packages/sdk/                           # facade other plugins' widgets import the dashboard through
routes/                                 # lazy-loaded SPA pages; build/ is generated
```

## Development

```bash
composer phpunit              # PHP tests
pnpm run build / watch        # frontend build (one-off / on change)
jetpack build --deps packages/premium-analytics
```

`pnpm run build` bundles only this package; monorepo dependencies (charts,
wp-build-polyfills, assets) must already be built. `jetpack build --deps` builds them
too, but slowly: run it once per checkout or worktree, and again after merging trunk or
when charts exports look stale. After an edit, `pnpm run build` is enough and takes
seconds. `pnpm run watch` is faster but skips the text-domain stamp, so strings stay
English until the next `pnpm run build`.

### Storybook reads the internal packages from source

Most of these packages point `module` at `build-module/index.mjs`, so a story would be expected to serve a stale build. It does not: the `premium-analytics-source-package-imports` plugin in `projects/js-packages/storybook/storybook/main.js` resolves every bare `@jetpack-premium-analytics/*` import to that package's `src/index.ts`, and a subpath import reaches the source through the `@jetpack-premium-analytics` alias. An edit to any of them shows in Storybook without a rebuild.

Add a route: create `routes/<name>/package.json` (with `route.path` + `route.page`) and a
`stage.tsx` exporting `stage()`; rebuild — routes are auto-discovered.

Add a dashboard section, from this package or from another plugin: hook
`jetpack_premium_analytics_register_dashboard_sections` and call `register_dashboard_section()`
there; `src/default-dashboard-sections.php` registers the package's own sections the same way.
Another plugin extends a section through the `jetpack_premium_analytics_dashboard_default_layout`
and `jetpack_premium_analytics_dashboard_insertable_widget_types` filters.
`docs/dashboard-sections.md` walks through the whole path.

Add widget types from another plugin: hook `jetpack_premium_analytics_register_widget_types`,
compare `WIDGET_API_VERSION`, and call `register_widget_types_from_manifest()` there with the
manifest that plugin's wp-build generates. A renamed type declares `former_names`, and one that
shows a paid Stats feature declares `plan_feature`; `docs/dashboard-widgets.md` covers both.

Promos are internal to this package for now: `register_promo()` takes a placement, the copy, a CTA and an `is_available` rule, and `src/promos.php` gates and publishes them. A `section-footer` promo's `target` is the namespaced section ID that `register_dashboard_section()` takes, such as `analytics/traffic`, which the server resolves to the bare section slug when it publishes the payload. The card's header draws `title` as its heading, beside the dismiss control, with the icon `title_icon` names from the set the card knows. A promo that names a `render_module` has that script module draw the content region below it; the card keeps the frame, the dismiss control, the snooze rule and the Tracks events, and falls back to the promo's own description and CTA if the module fails to load. It is not an extension point other plugins register through, so it carries no version to compare.

### Timing-dependent JS tests use fake timers

Any Jest test that waits on time — `waitFor`, React Query updates, debounces, `setTimeout` — must
call `jest.useFakeTimers()` and restore with `jest.useRealTimers()` in `afterEach`. On real timers
a stalled CI runner can push the update past `waitFor`'s 1s deadline and flake the test. Tests
driving `userEvent` also need `userEvent.setup( { advanceTimers: jest.advanceTimersByTime } )`.
See `widgets/posting-activity/__tests__/posting-activity.test.tsx`.

### Test runs that cost more than one pass

- `test-tz` reruns the suites listed in `tests/jest.tz.config.cjs` in two more timezones. List a
  suite there only if one of its tests fails outside UTC when the machine zone leaks in (e.g.
  `Date.UTC` → `new Date`) and no test fails under UTC. Prove it with a mutant before adding one.
- CI runs suites grouped (`tests/groups/README.md`). Removing or merging a member means updating
  its group import. A path argument runs ungrouped. To keep CI's grouping, match the group file:
  `pnpm run test --testPathPatterns=<group file>` (no `--`, which turns the flag into a filter).

## API

Almost all data comes from WordPress.com via one agnostic proxy. Beside it, the namespace serves
`/notices` and `/reports/csv-export`; the dashboard support routes (sections, widget modules) live
under `wpcom/v2` (see "Choosing a REST namespace" below).

### Data proxy

`GET|POST /jetpack-premium-analytics/v1/proxy/v<version>/<prefix>/<sub-path>` forwards to
`public-api.wordpress.com/.../sites/<blog-id>/<prefix>/<sub-path>` signed as the connected blog
(no cross-origin or user-authed call).

- `<version>` is the WPCOM version (`1.1`, `1.2`, `2`); base derives from it (`v2`→`wpcom/`,
  `v1.x`→`rest/`). Use the version the old call used — the proxy does not normalise, and a wrong
  version silently hits a different endpoint.
- `<blog-id>` is injected server-side — never put it in the path.
- `<prefix>` must be allowlisted in `PREFIX_CONFIG` or the route 404s, so a proxy 404 usually means
  a missing prefix, not a missing WPCOM endpoint. This is the security boundary — the blog token is
  only forwarded for these.

| Prefix                                                   | Capability                                  | Writes (POST)                   |
| -------------------------------------------------------- | ------------------------------------------- | ------------------------------- |
| `analytics` (Woo store reports)                          | `view_woocommerce_reports`                  | —                               |
| `stats`                                                  | `view_stats`                                | `stats/referrers/spam/`         |
| `wordads`                                                | `activate_wordads` (no role has it: admins) | —                               |
| `subscribers` (only `counts`)                            | `view_stats`                                | —                               |
| `site-has-never-published-post`                          | `view_stats`                                | —                               |
| `jetpack-stats`                                          | `view_stats`                                | `jetpack-stats/user-feedback`   |
| `jetpack-stats-dashboard`                                | `view_stats`                                | whole prefix (busts read cache) |
| `commercial-classification`                              | `view_stats`                                | exact path                      |
| `upgrades` (not under `/sites/`)                         | `view_stats`                                | —                               |
| `posts` (only `<id>/likes` and `<id>/replies`, unsigned) | `view_stats`                                | —                               |

`manage_options` is always accepted too. `POST` is rejected (`405 rest_read_only`) outside the
Writes column. Query params pass through except control params (`endpoint`, `version`,
`force_refresh`), `_method` (WPCOM would honour it as the HTTP method), `http_envelope` and `site`. Successful `GET`s are cached 5 min (key: path+version+params+generation);
add `force_refresh` to bypass, e.g. when a screen looks stale. A dashboard load returning from a
Stats checkout (`statsPurchaseSuccess`) also drops every cached read and the cached notices, at most
once a minute. `x-wp-total` / `x-wp-totalpages` are forwarded back. Errors:
`403 no_connection`, `500`/`502 api_error`, `405 rest_read_only`, `401`/`403` on a failed cap.

`POST /jetpack-premium-analytics/v1/proxy/batch` takes `{ "requests": [ "/v1.1/stats/visits?…", … ] }`
(up to 20 paths below `proxy`) and answers `[ { status, body, headers }, … ]` in the same order. Each
item is a read checked exactly as the single route checks it (allowlist, version, capability,
`redact`, cache), and the cache misses go to WPCOM in parallel through
`Client::wpcom_json_api_get_multiple_as_blog()`. The client batches its local GETs, whatever the
protocol, in batches of `premium_analytics.proxy_batch_size`: 10 by default, 0 without cURL multi, and
filterable through `jetpack_premium_analytics_proxy_batch_size` (0 turns batching off). HTTP/1.1, whose
six connections per host would queue the dashboard's reads in waves, gains most. A batch that fails as
a whole (no route, a 5xx, no reply) is replayed as single reads, and the page stops batching. See
`packages/data/src/api/proxy-scheduler.ts`.

The `jetpack-stats` write is the one body the proxy rewrites: it gains the submitting user's
`user_email` (`inject_user_email`), because the blog token names no user and WPCOM would
otherwise attribute the feedback to the first administrator it finds.

Two rewrites change responses. `redact`: `stats/followers` drops subscriber addresses (and refuses
`search`) for readers without `manage_options`, and `stats/comments` unlinks guest commenters for
readers without `moderate_comments`. See `redact_emails()` for why it runs after the cache. Every
`stats/` reply also loses the posts the reader cannot open (`remove_hidden_posts()`, after the cache too).

### Notices

`GET|POST /jetpack-premium-analytics/v1/notices` (`{ id, status, postponed_for }`). Not proxied
because GET merges WPCOM dismissal state with local flags. Anything needing local processing
gets its own route outside `proxy/`, like this.

### Adding a proxied endpoint

To add a transparent forward, add a key to `PREFIX_CONFIG` (at least `capability`; the docblock
above it describes the optional keys) and cover it in `data_endpoint_matrix()`. Frontend helpers go
under `packages/data/src/api/`.

## WordPress.com Simple

Simple has no local proxy, notices, sync, or dashboard support routes — WPCOM serves the dashboard
and reaches `public-api.wordpress.com` directly. The `wpcom` repo's
`wp-content/mu-plugins/jetpack/wpcom-premium-analytics.php` boots the package via
`Analytics::init_wpcom_simple()` when the shared `jetpack_premium_analytics_enabled` filter says
yes, over the same default as the other platforms: the site's own opt-in, or classic Stats
being retired.

### Route guards must use the shared site-readiness helpers

Every route's `beforeLoad` that checks connection state, and every sync check, must call
`isPremiumAnalyticsSiteConnected()` / `isPremiumAnalyticsInitialSyncFinished()` from
`routes/site-readiness.ts` — never read `getScriptData()?.connection?.connectionStatus?.isRegistered`
or `getScriptData()?.premium_analytics?.initial_full_sync_finished` directly. Simple has no Jetpack
connection, so a direct read silently evaluates to "not connected" there, and the route then
bounces between `/connect` and `/` with nothing in the console (Automattic/jetpack#50266). For a
new guarded route, copy an existing `isPremiumAnalyticsSiteConnected` call in `routes/`.

### Initial analytics sync must not block rendering

The initial analytics full sync must not gate routes, sections, or widgets. A section that depends
on synchronized data declares `requires_sync` in its server-provided configuration; never infer
that dependency from the section slug in the SPA.

Monitor and start the sync from the dashboard stage whenever any available section requires it,
independent of the active section. Do not start it when no available section requires it.

### Choosing a REST namespace for new endpoints

**Any Premium Analytics REST endpoint that must work on both connected Jetpack sites and WPCOM
Simple registers under `wpcom/v2`** (via `DASHBOARD_REST_NAMESPACE` in `src/rest-namespace.php`).
WPCOM exposes that namespace for Simple sites with no dotcom-side registration; `jetpack/v4` and
plugin-specific namespaces only reach connected sites. An endpoint that's intentionally
connected-site-only (e.g. the local data proxy, notices) can stay under
`jetpack-premium-analytics/v1`, since Simple never calls it.

**WPCOM's public-api process calls `Dashboard_Support_Routes::register()` directly**
(`src/class-dashboard-support-routes.php`) to register the dashboard's REST support routes
(widget modules, sections) standalone. The WPCOM-side caller is
`wp-content/rest-api-plugins/jetpack-endpoints/premium-analytics-dashboard.php` in the `wpcom`
repo — it calls `::register()` by class name, never by path.

**Renaming, moving, or changing this method's signature requires a matching WPCOM-side update.**
See Automattic/jetpack#50266 for the PR that established this contract.

## Pitfalls

- Jetpack and Jetpack Stats both bundle this package, so load its function files only with
  `require_once __DIR__` from a file in the package, never by path from outside it.
- The `woocommerce_analytics` sync module lives in the jetpack-sync package, and the
  woocommerce-stats package opts in to it (`Sync_Configuration`) and backfills its lookup data
  (`Lookup_Data_Backfill`); `src/Sync/` here holds only the milestone tracker both read.
- Inside this package, import internal packages through the `@jetpack-premium-analytics/*`
  aliases, never `@automattic/jetpack-premium-analytics-*`. The `@automattic/` name is for other
  plugins, whose widgets import the dashboard as `@automattic/jetpack-premium-analytics-sdk`.
- Never import `@wordpress/ui` or `@wordpress/dataviews` directly from anything under
  `packages/`, `widgets/`, or `routes/` — go through `@jetpack-premium-analytics/externals`. A
  direct import compiles the whole library into that bundle again; ESLint enforces this.
  `@automattic/charts` follows the same rule under `packages/`, but under `widgets/` and
  `routes/` it must come from `@jetpack-premium-analytics/widgets-toolkit` instead. See
  `packages/externals/README.md`.
- An internal package's public API is every name its root `src/index.ts` exports, including
  names re-exported from a sub-barrel, whether by `export *` (`data` → `./hooks`) or by name
  (`widgets-toolkit` → `useElementSize` from `./hooks`). Add a name there only when something
  outside the package imports it — types included; `git grep` outside the package to check. A
  sub-barrel name the root does not re-export, like `statsStreakQuery` in
  `data/src/queries/index.ts`, is internal and may serve the package's own imports.

## Comments and documentation

Load-bearing here and easy to delete by mistake: the `max = 0` semantics, the
`undefined`-not-`0` comparison rules, `safeHttpUrl` guards (including the ones explaining why a
URL needs _no_ guard), import-boundary notes (WOOA7S-1836), and the WPCOM Simple route guards.

### What lint requires you to keep

Deleting a whole JSDoc block is only safe where `eslint.config.mjs` softens the jsdoc rules,
and the softening is uneven. Those overrides are temporary scaffolding for the ports, so treat
the table as "what lint tolerates today", not as the standard to write new code to:

| Path                                                                        | Whole block deletable?                         |
| --------------------------------------------------------------------------- | ---------------------------------------------- |
| `widgets/**`, `packages/{data,ui,fields,widgets-toolkit}/**`                | Yes                                            |
| `packages/routing/**`                                                       | Yes, but a surviving block needs a description |
| `packages/{datetime,formatters}/**`                                         | No — `require-jsdoc` is on; shorten instead    |
| `routes/**`, `packages/{icons,externals,init,sdk,site-sync}/**`, `types/**` | No — base rules apply; shorten instead         |

Two constraints hold everywhere:

- **PHP** is linted by WordPress Coding Standards, so file/class/function docblocks and their
  `@param` / `@return` / `@since` / `@package` tags are structural — trim the prose, keep the
  tags. Hook docblocks above `apply_filters()` / `do_action()` are required.
- A JSDoc block containing `@param props` must document every destructured property
  (`jsdoc/check-param-names`). Dropping the `@param props.X` list means dropping the root
  `@param props` line with it.

JSDoc on exported Storybook stories and `docs.description.component` is not commentary either:
Storybook renders it as user-visible docs.

## Widgets

A registered widget is a folder under `widgets/<widget-name>/`, its own pnpm workspace package so
its render bundle can be lazy-loaded. **The widget contract — which file carries what, the render
component, attribute types, import rules — is in `.agents/rules/widgets.md`** (loaded by
`widgets/AGENTS.md`); this section adds what that file does not cover.

Widgets are composed from primitives in `packages/widgets-toolkit/` — chart, metric, and layout
components built on `@automattic/charts`. The toolkit is an interim layer expected to shrink (much
of it folding into `@automattic/charts`), so treat its module paths as provisional.

- `name` in `widget.json` uses the `jpa/` prefix (`jpa/<widget-name>`); a widget another plugin
  ships uses that plugin's namespace.
- Keep `render.tsx` thin: compose toolkit primitives (`WidgetRoot`, `Leaderboard`, etc.) rather
  than reimplementing data fetching, chart wiring, or theming.
- Per-widget React/`@wordpress/*` dependencies go in the widget's own `package.json`, using
  `link:` for internal packages (e.g.
  `"@jetpack-premium-analytics/widgets-toolkit": "link:../../packages/widgets-toolkit"`).

### Storybook story for every widget

`.agents/rules/widgets.md` carries the requirement itself, for every package whose widgets this dashboard hosts. This section is what it means here: the file is `widgets/<widget-name>/stories/<widget-name>-widget.stories.tsx`, and the rest is below.

1. **Stories**: a `Default` close-up (current period only) and a `WidgetDashboardWithWidget`
   story that mounts the real `WidgetDashboard` through the shared helper in
   `widgets/stories/widget-dashboard-with-widget.tsx`, with its size / edit-mode /
   host-environment controls. Never ship only a close-up. The dashboard story passes comparison
   params unconditionally, so the widget is covered against crashing or inventing deltas when the
   host supplies comparison dates.
2. **`WithComparison`** close-up only when the widget's data hook populates `comparisonRows` — in
   practice, when it passes `mergeComparisonRows` to `useStatsReport` (see
   `packages/data/src/hooks/use-stats-clicks.ts`; `rg -l mergeComparisonRows packages/data/src/hooks`
   lists them). `hasComparison` alone does not qualify — `useReport` returns it for any params
   carrying `compare_*`, whether or not the module has comparison data to show. A widget that
   hosts its own date control passes `reportParams` without comparison, because it scopes itself
   with `offersComparison={ false }`.
3. **Mocks**: call `registerReportMocks()` at module level for any widget that fetches report
   data, or it renders an error state. It covers the Stats and WordAds endpoints the existing
   widgets read; for a new endpoint, add fixture data under
   `packages/widgets-toolkit/src/stories/mocks/data/` and wire a handler in `routeStatsReport()`
   inside `register-report-mocks.ts` (`data/search-terms.ts` is the reference).
4. **Title**: `Packages/Premium Analytics/Widgets/<WidgetName>`.
   (`Packages/Premium Analytics/Widgets Toolkit/…` is the toolkit's component stories.)
5. **Tags**: `tags: [ 'autodocs' ]`.

### Story template

The template is self-contained — copy it rather than an existing widget's story file, which may
have drifted. `meta.component` is the widget's render component; widget-specific args (view
selectors, metric toggles, …) are wired as Storybook controls. The shared imports, helpers, and
`meta`:

```tsx
import { getDefaultQueryParams } from '@jetpack-premium-analytics/data';
import {
	DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
	WidgetDashboardWithWidget as WidgetDashboardWithWidgetStory,
	widgetDashboardWithWidgetArgTypes,
	type WidgetDashboardWithWidgetControls,
} from '../../stories/widget-dashboard-with-widget';
import { createStoryWidgetType } from '../../stories/create-story-widget-type';
import { withWidgetCanvas } from '../../stories/with-widget-canvas';
import { registerReportMocks } from '../../../packages/widgets-toolkit/src/stories/mocks/register-report-mocks';
import MyWidgetRender from '../render';
import widgetDefinition from '../widget';
import widgetManifest from '../widget.json';
import type { Meta, StoryObj } from '@storybook/react';
import type { WidgetRenderProps } from '@wordpress/widget-primitives';
import type { ComponentProps, ComponentType } from 'react';

registerReportMocks();

const MY_WIDGET_RENDER_MODULE = 'storybook/<widget-name>';

function renderMyWidget() {
	return <MyWidgetRender attributes={ { reportParams: getDefaultQueryParams() } } />;
}

const meta = {
	title: 'Packages/Premium Analytics/Widgets/MyWidget',
	component: MyWidgetRender,
	tags: [ 'autodocs' ],
	parameters: {
		docs: {
			description: {
				component: 'Brief description of what this widget shows and when to use it.',
			},
		},
	},
} satisfies Meta< typeof MyWidgetRender >;

export default meta;

// Always parameterize the alias: bare `StoryObj` defaults to `Args = { [name: string]: any }`,
// which silently accepts any `args` key and degrades `render`'s parameter to `{}`.
type Story = StoryObj< typeof meta >;
```

**1. `Default`** — framed by the shared `withWidgetCanvas` decorator; do not redefine a local canvas:

```tsx
export const Default: Story = {
	render: renderMyWidget,
	decorators: [ withWidgetCanvas ],
};
```

That canvas follows the **Widget sizes** control, which the Storybook toolbar shows on these
close-up stories only: the usual card, a matrix of six boxes, or a card to resize, each
captioned with the box the widget gets. Use it to see how a widget adapts to the size it is
handed before writing a story for one size. A story that mounts the real dashboard instead
carries `tags: [ 'widget-dashboard' ]`, which hides the control there.

**2. `WidgetDashboardWithWidget`**:

```tsx
function MyWidgetDashboardStory( dashboardArgs: WidgetDashboardWithWidgetControls ) {
	return (
		<WidgetDashboardWithWidgetStory
			{ ...dashboardArgs }
			widgetType={ createStoryWidgetType( widgetManifest, widgetDefinition ) }
			renderModule={ MY_WIDGET_RENDER_MODULE }
			renderComponent={ MyWidgetRender as ComponentType< WidgetRenderProps< unknown > > }
			attributes={ { reportParams: getDefaultQueryParams( true ) } }
		/>
	);
}

export const WidgetDashboardWithWidget: StoryObj< WidgetDashboardWithWidgetControls > = {
	tags: [ 'widget-dashboard' ],
	render: args => <MyWidgetDashboardStory { ...args } />,
	args: {
		...DEFAULT_WIDGET_DASHBOARD_STORY_ARGS,
	},
	argTypes: {
		...widgetDashboardWithWidgetArgTypes,
	},
};
```

A widget without `widget.ts` drops the `widgetDefinition` import and passes the manifest
alone: `createStoryWidgetType( widgetManifest )`.

**3. `WithComparison`** — only when the widget qualifies (see above). Add a `withComparison`
control, thread it through the render helper, and add the second close-up:

```tsx
interface MyWidgetStoryControls {
	withComparison: boolean;
}

function renderMyWidget( { withComparison }: MyWidgetStoryControls ) {
	return (
		<MyWidgetRender attributes={ { reportParams: getDefaultQueryParams( withComparison ) } } />
	);
}

// The story args are the widget-specific controls, but `component` is the render component
// (host `WidgetRenderProps`). Intersect the two so `component` type-checks against the meta
// while the controls still drive `argTypes`/`args`.
const meta = {
	// …as above, plus:
	argTypes: {
		withComparison: { control: 'boolean' },
	},
} satisfies Meta< ComponentProps< typeof MyWidgetRender > & MyWidgetStoryControls >;

type Story = StoryObj< MyWidgetStoryControls >;

export const Default: Story = {
	render: renderMyWidget,
	args: { withComparison: false },
	decorators: [ withWidgetCanvas ],
};

export const WithComparison: Story = {
	render: renderMyWidget,
	args: { withComparison: true },
	decorators: [ withWidgetCanvas ],
};
```

Expose additional widget-specific props (e.g. a `view: 'source' | 'channel' | 'campaign'`
selector) as fields on a `MyWidgetStoryControls` interface plus matching `args` and `argTypes`,
switching the alias to `StoryObj< MyWidgetStoryControls >` and the `meta` to the intersection
form shown above. Where the dashboard story also needs those controls, have its props interface
extend both: `interface MyWidgetDashboardStoryProps extends WidgetDashboardWithWidgetControls,
MyWidgetStoryControls {}`. The shared dashboard helper already provides container width /
edit-mode / host-environment controls, so there's no need to add custom size decorators per
widget.

Helpers that compose a story's `reportParams` (e.g. to add a `post_id` scope) should keep
comparison as a parameter — `getMyWidgetAttributes( controls, withComparison = false )` — so the
dashboard story can call them with `true` instead of rebuilding the params and duplicating the
scoping rule.

A visible `withComparison` control must reach the render component as
`reportParams: getDefaultQueryParams( withComparison )`, in both the close-up and the dashboard
story; one that is not wired into the render/data flow gives reviewers a false comparison test.

Report mocks should exercise the shapes reviewers need to validate, not only the happy path:
populated primary data for every widget; comparison data when the widget maps comparison rows;
parent rows plus child rows for drill-down widgets; leaf rows with external links when a
leaderboard can render non-drill-down links; and known unsupported/error responses when the
module has a special failure mode. Prefer adding those shapes to the widget's existing stories
over creating one-off state stories unless the state needs direct review.

To review a widget's loading / error / empty state directly, force it with
`setReportMockState( '<endpoint>', 'loading' | 'error' | 'error-retryable' | 'empty' )` in the
story's `beforeEach`, clearing it in the returned cleanup. Keep such stories off the shared
autodocs page (`tags: [ '!autodocs' ]`, since the override is keyed by path and would otherwise
force the sibling stories into the same state). See `widgets/search-terms/stories/` for the
reference.

Setting or clearing a forced state evicts the shared query cache, so unique query keys are not
required for isolation. Different presets or parameters can still help distinguish stories, but
do not rely on them: distinct preset IDs may compute the same date range (WOOA7S-1899).

`error` mocks a permission-gated 403 and `error-retryable` the proxy's `no_connection` 403. A
widget that maps its error through `describeError` renders a Retry action only for the latter, so
give it a story for each; both mocks are 403s, so neither waits out the query's retry backoff.

### Widget pitfalls

- Using the `withWidgetRoot()` decorator for a widget story — it frames the toolkit's component
  stories; widgets render via the real `WidgetDashboard` through the shared story helper.
- Setting the period of the surface a widget sits on by writing the URL (`useReportDateFilters`,
  `useStagedSearch`) — call `useReportScope().openPeriod` instead. The host owns the period: it
  commits the range and draws the date control's attention to it. A host that offers none leaves
  `openPeriod` undefined, so the click must degrade to inert. On the dashboard the host also
  keeps the window left (`up_*` params) for the date control's zoom-out. Opening another
  dashboard section over a range is `useOpenSectionRange`.
- Writing `<button>` without an explicit `type` — the HTML default is `type="submit"`, which
  can fire accidental form submissions. Use `type="button"` for non-submit actions.
- Do not use inline `style={{ … }}` props in production widget render files — all widget
  styles belong in the widget's CSS Module. Story-only canvas wrappers may use inline
  sizing when the style is not part of the shipped widget UI.
- Reimplementing a utility that already exists in `widgets-toolkit` (e.g. `flagUrl`) — check
  `packages/widgets-toolkit/src/helpers/` before writing a new one.

### Stats widgets

Ports of Jetpack Stats modules into the dashboard follow a fixed pattern. Read this
before writing any Stats widget — many mistakes here are silent at build time.

**Data layer**

`packages/data/` already has a typed hook for every Stats module (`useStatsTopPosts`,
`useStatsSearchTerms`, `useStatsLocations`, `useStatsDevices`, …). Look there first —
do not call `fetchStatsProxy` or `apiFetch` directly from a widget.

Each hook returns `{ primary, comparison, comparisonRows, isLoading, isError, … }`. For the standard
leaderboard/list widgets, reach data through:

```ts
const report = primary.data as StatsNormalizedReport< StatsXxxItem > | undefined;
const items = report?.data?.[ 0 ]?.items ?? [];
```

Date-range conversion (`from`/`to` → `period`/`start_date`/`date`) is handled inside
the query factory — do not do it in the widget or the view hook.

**Row count**

Stats list widgets request `WIDGET_ROW_LIMIT` from
`@jetpack-premium-analytics/widgets-toolkit`. Do not add per-widget defaults or
user-editable row counts; report pages list the full result set.

In helpers that cap rows after fetching, `max = 0` means "all rows". Use
`slice( 0, max > 0 ? max : undefined )`, not `slice( 0, max )`. Endpoint request
parameters treat `max` as a page size, so `0` does not mean "all rows" there.

**Loading / error / empty state**

A ranked-rows widget renders `<Leaderboard>` and passes its rows and the hook's status; the
component owns the states, the skeleton, and the detail-link window
(`widgets/search-terms/render.tsx` is the reference). A breakdown widget renders `<Donut>` with its
segments and the hook's status; it owns the states, the total, the legend and the deltas
(the WooCommerce Stats package's widgets render it; `components/donut/stories/` shows the shape).
A half ring is the same kind with `variant="half-ring"`, as `widgets/devices` draws it; there is
no separate semi-circle kind. A funnel widget renders `<Funnel>` with its steps in order, as
counts, and the hook's status; it owns the rate of the whole, the shares, the tooltip and the
states. A columns widget renders `<Columns>` with its columns, as figures of both periods, and
the hook's status; it owns the series per period, the legend, the colors and the
states. A locations widget renders `<Locations>` with its ranking and the hook's status;
it owns the list with flags, the map and the states. Everything else renders its states through
`<WidgetState>` from `@jetpack-premium-analytics/widgets-toolkit`
rather than hand-rolling `if ( isError )` / empty branches or a `WidgetLoadingOverlay`. Map the
data/view hook's result to its four signals. For Stats API errors, pass the raw `error` to the
shared `describeError()` mapper so failures a retry cannot fix (403 access failures, data the
site's plan refuses, an unusable response, the author post limit and an outdated WooCommerce analytics schema) get
their own copy and no retry action, while other failures — including the proxy's
`no_connection` 403, which can heal after reconnecting — offer Retry. Pass the retryable copy
as a full sentence (not a fragment interpolated into a shared frame) so translators see the whole
sentence:

```tsx
<WidgetState
	isLoading={ isLoading }            // nothing on screen answers the current params
	isError={ isError }
	isEmpty={ data.length === 0 }
	// Optional: marks the widget busy while unchanged params revalidate.
	isFetching={ isFetching }
	error={ describeError( error, {
		retryDescription: __( "We couldn't load search terms. Please try again in a moment.", 'jetpack-premium-analytics-pkg' ),
		onRetry: refetch,
	} ) }
	// No `empty`: a period with no rows gets the generic "no results" state.
>
	<LeaderboardChart … />
</WidgetState>
```

`<WidgetState>` derives one state (error → loading → empty → ready) and swaps only the content
area. Notes:

- Expose `refetch` from the data/view hook so the error state's Retry can re-run the query.
- The loading state defaults to `GenericSkeleton`. Pass a content-specific shape through
  `renderLoading` when needed, and build new shapes on `SkeletonRoot`.
- **Pass the hook's `isLoading` straight through — never `isLoading && ! hasData`.** The hooks
  widen it to "nothing on screen answers the current params", which covers a range change: the
  queries carry `placeholderData`, so the previous range's numbers stay mounted. A `&& ! hasData`
  guard sees those and cancels the skeleton, leaving one period's figures under another period's
  heading.
- `isFetching` draws nothing — it only marks the widget `aria-busy`. A revalidation of unchanged
  params leaves the right numbers on screen, and blanking them reports a refresh nobody asked for
  (WOOA7S-1934). Nothing unmounts, so children keep their own state and keyboard focus.
- Every other branch _does_ unmount the children. `<WidgetState>` catches the focus that would
  otherwise fall to `<body>` and parks it on its own root, so the next Tab continues from the
  widget instead of the top of the page. Widgets need do nothing for this, but drill-down rows
  must be real focusable controls for it to have anything to catch.
- When a view hook masks `isError` (e.g. `rows.length === 0 && isError` to keep placeholder
  rows), gate `error` with the same predicate (`error: showError ? error : null`) so the two
  fields can't disagree.
- Omit `empty` for a period with no data: `<WidgetState>` then draws `ChartEmptyState`'s generic
  state, the `search` magnifier and "We couldn’t find results for this time period.". Pass
  `empty` only for a case that copy does not describe, such as a scope prompt ("Open a post to
  see…") or a fixed window. Its `icon` defaults to the same magnifier; pass one only when the
  widget needs its own neutral glyph from `@jetpack-premium-analytics/icons`. Don't use a
  caution glyph: empty is not an error.
- Keep interactive body chrome (dropdown, view selector, drill-down back link) as a **sibling**
  of `<WidgetState>`, not inside it, so it stays available in every state.
- `<WidgetState>` covers only a widget's own data state; the host still owns the crash error
  boundary and the module-load `<Suspense>`.

**Comparison data**

Stats hooks built on `useStatsReport()` return `{ primary, comparison, comparisonRows,
hasComparison, ... }`. When `reportParams` includes `comp=1`, `compare_from`, and `compare_to`,
the data layer fetches the comparison period automatically.

For leaderboard/list Stats widgets, row matching belongs in the data layer. Add or update the
module-specific `mergeStats*ComparisonRows()` helper in `packages/data/src/processing/stats/`,
then pass it to `useStatsReport()` from the corresponding `useStats*` hook. If the hook captures
options such as `maxRows`, wrap that mapper with `useCallback()` so the `useStatsReport()`
comparison memo stays stable across renders.

The merge helper should compare primary and comparison rows with the module's stable row key
(post ID/URL, country code, search term, device key, etc.), preserve missing comparison values
as `undefined`, and treat `0` as a valid previous value. Return `hasComparison: true` only when
at least one primary row has a matching comparison row.

Widgets should consume `comparisonRows?.rows` and the hook-level `hasComparison`; do not call
`mergeStats*ComparisonRows()` or duplicate the row-overlap guard from render/view code.
Widget-level mapping may still add presentation-only fields such as labels, icons, links,
or chart colors. Leave a missing `previousValue` as `undefined` so charts show the missing-data
placeholder, instead of coercing it to `0` and implying a real zero previous period.

Comparison leaderboard entries pass `currentValue` and `previousValue` only. `LeaderboardChart`
derives the shares and deltas, so do not compute `currentShare`, `previousShare`, or `delta` in a
widget.

**Remote URLs in links**

Nothing upstream validates the scheme of a URL in report data. Pass every one through
`safeHttpUrl` from `@jetpack-premium-analytics/ui` (re-exported by `widgets-toolkit` for widgets)
before using it as an `href`. It allows http(s) only; render a plain-text fallback when it returns
`null`:

```tsx
const href = safeHttpUrl( item.link );
// …
return href ? <Link href={ href }>{ label }</Link> : <span>{ label }</span>;
```

Pass `{ allowRelative: true }` only where the endpoint is known to return a root-relative path
on the site itself, such as the file-download sinks' `relative_url` fallback or the paths the edge
logs keep for a page.

Guard in the widget or route layer, either where the row is mapped or at the link itself, but
never in `packages/data/`: some modules key comparison rows on the raw URL. Locally constructed
URLs do not need the guard.

**Drill-down leaderboards**

Rows with children may be interactive and drill into a second-level leaderboard. Rows without
children must not look like drill-down rows. If a row has an external `href` and no children,
render it as a normal external link even when sibling rows drill down, unless the widget passes
`hrefAs: 'viewLink'` on purpose: then the label stays plain text and the URL is offered from the
"View in new tab" action beside it (the Top referrers widget does this, see STATS-565). A widget
adds further row actions, such as "Mark as spam", through `trailingAction`, never by linking the row.

When a leaderboard drills down, use `WidgetBackLink` from `widgets-toolkit` in the widget body
to navigate back to the parent list. Keep the static widget title/icon in the framed widget host
header, not in a body breadcrumb. The child list should show child labels only; do not repeat the
selected parent label in every row when the back link already identifies the parent view. Body
controls such as dropdowns should stay in normal flex flow with the back link; when they wrap on
narrow widget widths, order the dropdown above the back link so the back link can sit directly
above the leaderboard or chart content.

**Visual conventions**

- Widget title: use the framed widget host header via the widget definition/title/icon. Do not
  add a second in-widget `<Text variant="heading-md" render={ <h3 /> }>` title for framed Stats
  widgets.
- View count format: `dataFormat={ { type: 'number', options: { useMultipliers: true } } }`.
  Compact output picks its own precision (1.2K, 54.3K, 234K), and `MetricValue` / `LeaderboardChart`
  restore the exact figure in a tooltip and for assistive tech; wrap a hand-rendered figure in
  `<AbbreviatedValue>` to get the same. A widget whose job is one figure — a metric tile, a metric
  card, a headline, the figure above a chart — uses `HEADLINE_COUNT_FORMAT` from the toolkit
  instead, which shows the exact figure and falls back to the compact one only where it would be
  clipped (STATS-549); `git grep HEADLINE_COUNT_FORMAT widgets/` lists them. Breakdown widgets
  (leaderboards, tables, chart axes) stay compact, exact on hover and in the report: the
  leaderboard grid is `minmax(0, 1fr) auto`, so a wider value permanently takes width from the
  label. `widgets/tags` is the one breakdown widget printing full figures, to match the Jetpack
  Stats module it is read beside (WOOA7S-2018).
- Leaderboard widgets: render `<Leaderboard>` with domain rows; it applies the row builder for
  you. The notes below are for the few widgets that must drive `LeaderboardChart` themselves.
- Leaderboard rows: spread `buildLeaderboardRow()` into the chart entry — it carries the
  drill-down `onClick`/`ariaLabel` that a bare `<LeaderboardRow>` label silently drops. Use
  `<LeaderboardRow>` directly only outside a chart, as `widgets/tags` does for its drilled-in
  member list. A hand-written copy drifts from the shared row box. `video-detail-embeds` is the
  one exception, a plain list rather than a leaderboard, and matches the shared row's 36px height
  and `padding-inline` by hand — not the rest of `.row`.
