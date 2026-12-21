# Error reporting

Reports uncaught Premium Analytics dashboard errors to WordPress.com's JS error log, so crashes on sites we cannot reproduce become visible.

It reports uncaught exceptions only. An API failure the UI already handles and shows to the user is not an error report, and must not be sent.

## Sources

Every report carries one of four sources.

- `boundary`: `StatsErrorBoundary` caught a render error. React already proved the error came from our tree, so the report is sent whether or not the stack has a dashboard frame. The boundary then rethrows, so the host's own boundary still renders the fallback UI. Given a `fallback` element, it renders that in place instead and the error goes no further, for a part of the page the rest can do without, such as the period menu's calendar.
- `module`: a widget module failed to load, reported from the resolver every widget import passes through. No boundary can see that failure, because the boundary is inside the module that never arrived.
- `error`: the window `error` event, installed by `installGlobalErrorHandlers()`.
- `unhandledrejection`: the window `unhandledrejection` event, installed by the same call.

The last two are dropped unless the stack has a frame inside a known dashboard script origin. A wp-admin page also runs other plugins' and browser extensions' scripts, and their errors are not ours to report. A frame of ours is not always enough: see "Errors that are not ours" for the rejection an extension raises above our frames, and for the abort of a cancelled request.

## The gate

PHP decides whether reporting is on. The package only reads the boolean `premium_analytics.error_reporting.enabled` from the script data, and does nothing when it is false or missing, the chunk-load reload included. Today only WordPress.com Simple sites report, and WoA sites for a reader with a WordPress.com account, which is the scope the logging was approved for (`p2y3YZ-bzB-p2`). Widening that to self-hosted sites is a change to that one PHP condition, with no change here.

## Script origins

`premium_analytics.error_reporting.script_origins` lists the URL prefixes that mark a stack frame as dashboard code. It starts with this package's own `build/` URL. A package that ships its own build for the dashboard adds its `build/widgets/` and `build/modules/` URLs, each ending in a slash, through the `jetpack_premium_analytics_error_reporting_script_origins` filter. `ads`, `videopress` and `woocommerce-stats` already do this. Without it, an error thrown in that package's widget bundle is dropped as foreign when it arrives through `error` or `unhandledrejection`.

Those two directories rather than the whole build, because a package ships plenty of script that never runs on the dashboard: an error in the VideoPress player is not a dashboard error. Every widget and module builds into one of the two, so a new widget needs no change here.

## Redaction

Nothing a reader typed may leave the browser, and the log index on the other side is shared with every other reporter that posts to this endpoint.

The message, the stack and the component stack lose the page's own query string and hash, the query of any absolute URL, and any email address. Truncation to the length limits runs after all of that, so a redaction cannot be cut in half. The email pattern is deliberately broader than a valid address: under-matching leaks an address, over-matching costs a few characters.

The page query reaches the report as one masked string, not as a field per parameter, because each parameter name would otherwise become a field in that shared index. A parameter whose name is not a plain identifier is dropped rather than masked: in string form the name itself is the leak, and there is no key left to hide it behind. A single marker records that something was removed.

## Dedupe and budget

A report is dropped when its redacted message and first dashboard frame match one already sent during the life of the page. The key uses the redacted message so that a message embedding the page query string does not produce a new key on every date-range change.

Each browser may send 10 reports per clock hour, counted in `localStorage` against the current hour bucket rather than a rolling window. When storage throws, the cap is 3 per page load.

Any refusal from the endpoint stops reporting for the rest of the hour, whatever its status, because a request sent while a ban is already active restarts that ban. Each refusal status is named once in the console outside production builds, so a stall does not pass for a healthy dashboard.

The budget exists because the endpoint rate-limits by IP, and a block there reaches the other Jetpack reporters sharing that IP, so a crash loop here must not be able to trigger one.

## The package version

The Premium Analytics package version travels in `properties.version`. The endpoint's top-level `jetpack_version` conventionally carries the Jetpack plugin version, so filling it with a package version would make a shared field disagree with every other reporter that sets it. `projects/packages/comments` reports its own version the same way.

## Errors that are not ours

Three kinds of report are not a bug of ours, or may not be. Each carries a tag so a search on this feature can exclude it.

A tab left open across a deploy asks for a module file that no longer exists. A widget module is reported from the resolver as `module`, and `React.lazy` then throws the same failure in render, where the dedupe drops the boundary's duplicate. A route chunk has no reporting call of its own and arrives as `unhandledrejection`, recognised by the script its message names rather than by a frame of ours. Both carry `chunk-load`, matched from the wordings that differ per browser and bundler, one of which only names the error rather than wording the message.

The page then reloads, which is the fix for that case, because the reload is served the build that is deployed now. The report goes first and `keepalive` carries it through the navigation. One attempt per tab per minute is recorded in `sessionStorage`: a failure a reload cannot fix, such as a blocked CDN, reloads once and then stops rather than looping, and a tab whose store cannot be read or written does not reload at all, because nothing would be left to stop it. Calypso keeps the same flag in the URL, which does not port here: this dashboard's query string is its own state, rewritten on navigation and copied into any link a reader shares.

A translation tool or an extension that reparents React-managed text nodes crashes the commit phase with a `NotFoundError` from `insertBefore`. Those carry `dom-interference`, and `properties.dom_interference` names the agents found, as one field rather than one per agent. The probes run only while a report is being built, and each keys on an artefact only Chromium and extension translators leave behind: Safari and Firefox translate in place with no marker, so an absent value means undetectable rather than absent.

A report whose stack has a frame from a browser extension (`chrome-extension://`, `moz-extension://`, `safari-web-extension://`, the older `safari-extension://` and `ms-browser-extension://`, and `webkit-masked-url://`, which is what Safari prints in place of an extension's URL) carries `browser-extension`. The extension took part in the call, which does not prove the fault is its own, so the report is still sent.

One such case is not sent at all. Some extensions replace `window.fetch` and keep a second promise that nothing catches, so a failed request our code handles still fires `unhandledrejection`, with the extension's frame above ours. An `unhandledrejection` is dropped when its message is a browser's wording of a network failure (`Failed to fetch`, `NetworkError when attempting to fetch resource.`, `Load failed`) and its innermost frame is an extension's. A request we did leave uncaught still reaches the log from every reader without such an extension. The reporter also remembers the rejection of its own request and drops it if it comes back the same way, so a report that failed to send never becomes a report.

An `unhandledrejection` named `AbortError` is not sent either. It is an operation that was cancelled, such as the request of a query whose last observer left, so nothing failed. The browser takes its stack where `abort()` ran, so when an extension's second promise raises it again, the stack shows our frames and none of the extension's, and the rule above cannot see it. An `AbortError` that arrives as `error` or `boundary` is still reported.
