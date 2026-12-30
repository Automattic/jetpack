# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.43.3 - 2026-12-28
### Changed
- REST API: Describe the admin bar setting as a chart of daily views for the last 7 days. [#56499]
- REST API: Pass on the details WordPress.com sends with an error, such as the earliest day the plan covers, and keep its HTTP status when it sends no JSON. [#56437]

## 0.43.2 - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## 0.43.1 - 2026-12-18
### Changed
- Update dependencies. [#56353]

## 0.43.0 - 2026-12-16
### Changed
- Admin bar: Draw the 7-day chart as bars or a line, following the chart type picked on the Stats traffic chart. [#56068]
- Admin bar: Show a 7-day views chart, with views and visitors on hover, instead of the 48-hour chart. [#56017]
- Update package dependencies. [#55217]

### Fixed
- Leave pages the user cannot open out of the pages a video was played on. [#55985]
- Leave posts the user cannot open out of Stats lists, such as top posts and top authors. [#55924]

## 0.42.0 - 2026-12-10
### Added
- Admin bar: Add the 7-day chart's length and Traffic link to the admin bar data, so the WordPress.com toolbar can show the same chart. [#55978]
- Admin bar: Let a host such as WordPress.com show the 7-day chart with the views and visitors it supplies. [#55979]

## 0.41.2 - 2026-12-07
### Changed
- Update package dependencies. [#55595] [#55619]

### Fixed
- Only forward a request for one post's email stats when the user can open that post on the site. [#55846]
- Only forward a request for one post's or video's stats when the user can open that post on the site. [#55668]
- Only return a post's details to a user who can open that post on the site. [#55631]

## 0.41.1 - 2026-11-30
### Changed
- Update dependencies. [#55587]

## 0.41.0 - 2026-11-23
### Changed
- Admin bar: Let the browser reuse the views chart image for five minutes instead of fetching it on every page view. [#55208]
- Load the Stats page faster by including the WordPress.com site details in the page instead of fetching them first. [#55211]

### Removed
- Settings: Stop offering the WordPress.com Reader post views setting on the Stats settings route. [#54987]

## 0.40.1 - 2026-11-16
### Changed
- Update package dependencies. [#54703]

## 0.40.0 - 2026-11-09
### Added
- Admin bar: Add a 7-day views chart with views and visitors on hover, off by default behind a feature flag. [#54234]

### Changed
- Update package dependencies. [#54512]

## 0.39.3 - 2026-11-02
### Changed
- Stats widget: render a loading skeleton instead of a spinner while the script loads. [#54257]

## 0.39.2 - 2026-10-28
### Added
- Add a filter that lets the host skip the pre-connection Stats dashboard. [#54138]

## 0.39.1 - 2026-10-26
### Changed
- Admin bar: Load the views chart without relying on the Stats page. [#53831]

## 0.39.0 - 2026-10-12
### Added
- Add the jetpack_stats_url filter to the admin bar views chart, the admin bar Stats menu link and the post list Views column, and deprecate jetpack_stats_post_list_column_url in its favor. [#52905]
- Stats app: Pass the site timezone to the app, so links into the new analytics dashboard keep whole days across daylight-saving changes. [#52905]

### Changed
- Admin bar: Add the Stats chart from admin_bar_menu, so the admin-bar REST endpoint returns it too. [#53082]
- Settings: Save the WordPress.com Reader setting through the Stats package, and answer a save the site did not store with a 500 status. [#53357]

### Fixed
- Post list column: Show view counts on lists with more than 100 posts, such as Pages, instead of leaving them blank. [#53045]

## 0.38.2 - 2026-10-05
### Fixed
- Decide the dashboard's paywalls from the site's current features rather than from a plan it cached before its last upgrade. [#52098]

## 0.38.1 - 2026-09-28
### Fixed
- Notices: Prevent a dismissed notice from coming back for up to 5 minutes after it is dismissed. [#52599]

## 0.38.0 - 2026-09-23
### Added
- Add a REST route to read and change the Stats settings, for the Settings tab in the Stats dashboard. [#52540]
- Add the views chart and Stats link to the admin bar, and let any plugin that ships Stats add the Stats widget to the WordPress dashboard. [#52528]

## 0.37.0 - 2026-09-21
### Changed
- Hide WordPress admin notices on the Stats dashboard, and let hosts show or hide the Stats sidebar entry. [#52351]

## 0.36.0 - 2026-09-15
### Added
- Notices: Add an `include_details` parameter that returns a detail record per notice, so a dismissal can escalate, and accept a dismissal that omits `postponed_for`. [#52075]

## 0.35.1 - 2026-09-08
### Fixed
- Stats: Fix endless spinner when the blog token is invalid. [#51998]

## 0.35.0 - 2026-09-01
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## 0.34.0 - 2026-08-25
### Added
- Add a filter for the post list table's views column link. [#51357]

### Changed
- Make the Blaze package a development-only dependency. [#51462]

## 0.33.0 - 2026-08-20
### Added
- Show the Stats dashboard before the site is connected to WordPress.com, so a plan can be picked and the site connected from there. [#51200]

### Changed
- Load the post list Stats column CSS through the stylesheet queue. [#51353]
- Load the Stats dashboard bootstrap script through the script queue. [#51355]
- Update dependencies. [#51190]

### Fixed
- Return a clear error instead of a server error when a stats request is made before the site is connected to WordPress.com. [#51200]

## 0.32.1 - 2026-08-10
### Security
- Cast the quick-edit post ID to an integer before requesting its view counts. [#51049]

## 0.32.0 - 2026-08-03
### Fixed
- Stats Dashboard: Declare `wp-components` as a stylesheet dependency, so the dashboard's own component styling (Button, Card, Modal, etc.) no longer relies on another admin feature enqueuing it as a side effect, and is emitted in the correct cascade order. [#50881]

## 0.31.11 - 2026-07-27
### Changed
- Update dependencies. [#50719]

## 0.31.10 - 2026-07-20
### Changed
- Update dependencies.

## 0.31.9 - 2026-07-13
### Changed
- Internal updates.

## 0.31.8 - 2026-07-06
### Changed
- Internal updates.

## 0.31.7 - 2026-06-25
### Changed
- Defer Stats Admin REST controller instantiation so the controller class only loads on REST API requests. [#49803]

## 0.31.6 - 2026-06-15
### Changed
- Internal updates.

## 0.31.5 - 2026-06-08
### Changed
- Internal updates.

## 0.31.4 - 2026-05-25
### Fixed
- Phan: Address `PhanPluginDuplicateConditionalNullCoalescing` violations. [#48887]

## 0.31.3 - 2026-05-19
### Changed
- Internal updates.

## 0.31.2 - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## 0.31.1 - 2026-04-15
### Changed
- Update purchases endpoint from v1.1 /sites/$site/purchases to v1.2 /upgrades?site=$site. [#48035]

## 0.31.0 - 2026-04-10
### Added
- Add GET endpoint for retrieving spam site referrers. [#47566]

## 0.30.9 - 2026-03-23
### Fixed
- Hide stats column for non-public post types in the WP Admin post list. [#47704]

## 0.30.8 - 2026-02-26
### Changed
- Add `AGENTS.md` and `CLAUDE.md` for coding agent guidelines compliance. [#47333]

## 0.30.7 - 2026-02-23
### Added
- Register `STATS_REST_RESP_` transient prefix for cleanup by the stats package transient cleanup cron. [#47213]

## 0.30.6 - 2026-02-02
### Changed
- Update dependencies.

## 0.30.5 - 2026-01-26
### Changed
- Update dependencies.

## 0.30.4 - 2025-12-15
### Changed
- Internal updates.

## 0.30.3 - 2025-12-08
### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]

## 0.30.2 - 2025-12-01
### Changed
- Update dependencies.

## 0.30.1 - 2025-11-10
### Changed
- Tests: Ensure PHP 8.5 compatibility. [#45769]

### Fixed
- Stats: Display post views after quick edit. [#45793]

## 0.30.0 - 2025-10-27
### Removed
- Remove "Jetpack > Stats" menu. [#45607]

## 0.29.1 - 2025-09-29
### Fixed
- Fix dashboard.wordpress.com breaking non-odyssey stats on older versions of Jetpack. [#45283]

## 0.29.0 - 2025-09-19
### Changed
- Change the location of the Jetpack -> Stats submenu item to a new top-level admin menu item called "Stats". [#44524]

## 0.28.5 - 2025-08-25
### Fixed
- Fix a PHP fatal error in the stats icon column when the first column is "comments". [#44847]

## 0.28.4 - 2025-08-11
### Changed
- Update dependencies. [#44673]

## 0.28.3 - 2025-08-04
### Changed
- Internal updates.

## 0.28.2 - 2025-07-28
### Changed
- Update dependencies.

## 0.28.1 - 2025-07-21
### Changed
- Update dependencies.

## 0.28.0 - 2025-07-14
### Changed
- Use the `view_stats` capability for the Jetpack Stats menu item instead of `manage_options`. [#44194]

## 0.27.0 - 2025-06-23
### Added
- Add archives endpoint support. [#44028]

## 0.26.3 - 2025-06-02
### Added
- Add query parameters to the stats URL from post list to reconstruct the back URL from stats view. [#43567]

### Fixed
- Fix wrapping on the stats column heading in non-English languages. [#43630]

## 0.26.2 - 2025-05-12
### Fixed
- Stats column: Avoid PHP error when a locale is not available. [#43396]

## 0.26.1 - 2025-05-05
### Changed
- Update dependencies.

## 0.26.0 - 2025-04-28
### Removed
- SAL_Site: Remove unused `view_hosting` field. [#43237]

### Fixed
- Stats: Avoid PHP warning when we have no views data about a specific post. [#43146]

## 0.25.2 - 2025-04-21
### Changed
- Internal updates.

## 0.25.1 - 2025-04-14
### Changed
- Internal updates.

## 0.25.0 - 2025-03-31
### Added
- Add page view count in the post and page list. [#42218]
- Update icon in stats column. [#42218]

## 0.24.6 - 2025-03-24
### Changed
- Internal updates.

## 0.24.5 - 2025-03-18
### Changed
- Update dependencies.

## 0.24.4 - 2025-03-12
### Changed
- Internal updates.

## 0.24.3 - 2025-03-10
### Changed
- Internal updates.

## 0.24.2 - 2025-02-24
### Changed
- Internal updates.

## 0.24.1 - 2025-02-03
### Changed
- Phan: Update baselines. [#41263]

## 0.24.0 - 2025-01-06
### Added
- Stats: Add API support for location stats. [#40852]

## 0.23.1 - 2024-11-25
### Changed
- Updated dependencies. [#40286]

### Fixed
- Catch an issue when custom code removes `ver` param. [#40322]
- Stats: Remove cache for purchases and usage endpoints. [#40266]

## 0.23.0 - 2024-11-18
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## 0.22.6 - 2024-11-11
### Fixed
- Fixed flaky tests [#40062]

## 0.22.5 - 2024-11-04
### Added
- Enable test coverage. [#39961]

### Fixed
- API cache not refreshing when cache is bypassed. [#39955]

## 0.22.4 - 2024-10-28
### Changed
- Odyssey Stats cache busting: Use option instead of transient. [#39887]

## 0.22.3 - 2024-10-21
### Changed
- JITM: Expose function to render message. [#39714]

## 0.22.2 - 2024-10-14
### Fixed
- Added missing fields for stats single post endpoint. [#39691]

## 0.22.1 - 2024-09-23
### Changed
- Update dependencies.

## 0.22.0 - 2024-09-16
### Added
- Create the user feedback endpoint proxy with a user login status check. [#39287]

## 0.21.2 - 2024-09-09
### Changed
- Update dependencies. [#39253]

## 0.21.1 - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## 0.21.0 - 2024-07-08
### Added
- Stats: Add purchases endpoint [#38150]

## 0.20.0 - 2024-06-18
### Added
- Check if Jetpack is integrated with the Complianz plugin to show the notice from blocking Stats. [#37870]

## 0.19.3 - 2024-06-10
### Changed
- Update dependencies.

## 0.19.2 - 2024-05-20
### Fixed
- Stats: Use user language instead of site language for translations. [#37423]

## 0.19.1 - 2024-05-06
### Changed
- Internal updates.

## 0.19.0 - 2024-04-29
### Added
- Proxy Devices Stats API endpoint. [#37098]

## 0.18.3 - 2024-04-25
### Changed
- Update dependencies.

## 0.18.2 - 2024-04-22
### Changed
- Internal updates.

## 0.18.1 - 2024-04-08
### Fixed
- Change Odyssey Stats default admin menu name and slug for Simple Classic. [#36689]

## 0.18.0 - 2024-04-01
### Added
- Change Phan baselines. [#36627]
- Stats: Add commercial classification endpoint [#36597]

### Changed
- Add config fields for odyssey stats to be loaded in Simple Site Classic. [#36633]

## 0.17.1 - 2024-03-25
### Changed
- Internal updates.

## 0.17.0 - 2024-03-18
### Added
- Stats: Add UTM stats endpoint [#36402]

## 0.16.2 - 2024-03-04
### Fixed
- Stats: fix posts endpoint for Atomic sites [#36039]

## 0.16.1 - 2024-02-26
### Changed
- Update dependencies.

## 0.16.0 - 2024-02-19
### Added
- Stats: added support for Email stats [#35703]

## 0.15.3 - 2024-02-14
### Fixed
- Stats: clear usage, modules, module-settings cache after purchase [#35590]

## 0.15.2 - 2024-02-05
### Changed
- Update dependencies.

## 0.15.1 - 2023-12-25
### Changed
- Update dependencies.

## 0.15.0 - 2023-12-11
### Added
- Introduced the plan usage API route porting to wpcom. [#34516]

## 0.14.0 - 2023-11-24
### Added
- Added support to load scripts conditionally for the Stats widget. [#34284]

## 0.13.0 - 2023-11-20
### Changed
- Updated required PHP version to >= 7.0. [#34192]

## 0.12.2 - 2023-09-19
### Changed
- Updated Jetpack submenu sort order so individual features are alpha-sorted. [#32958]

## 0.12.1 - 2023-08-28
### Changed
- Updated package dependencies. [#32605]

## 0.12.0 - 2023-07-05
### Added
- Stats Admin: add plan and product for site [#31663]

## 0.11.0 - 2023-06-26
### Added
- Stats Admin: add subscribers endpoints. [#31394]

### Removed
- Stats: removed notices from initial state for better performance. [#31475]

### Fixed
- Stats Admin: fix user capabilities data especially for view_stats. [#31448]

## 0.10.0 - 2023-06-19
### Added
- Add new dependency: Jetpack Plans package. [#31213]

### Changed
- Switch to relying on the Plans package instead of a class available in the Jetpack plugin only. [#31213]

## 0.9.0 - 2023-06-12
### Added
- Stats Admin: added modules toggling API support [#31230]
- Stats Admin: Add module settings API [#31231]

### Changed
- Stats Admin: use WPCOM notices API [#31261]

### Fixed
- Replace dependency on deprecated `automattic/jetpack-options` package. [#31280]

## 0.8.0 - 2023-05-15
### Added
- Stats Admin: adds rest api for marking and unmarking referrers as spam [#30625]
- Stats Admin: adds versions and platform info to Odyssey config data [#30573]

### Fixed
- Stats Admin: align is_automated_transfer with other places [#30622]

## 0.7.3 - 2023-05-01
### Fixed
- Stats Admin: Cache bust the cache buster [#30374]

## 0.7.2 - 2023-04-25
### Changed
- Stats Admin: add minify=false to avoid JS minified by WP.com [#30174]
- Stats Admin: changed to use custom config data variable name to avoid conflicts with `configData` [#30147]

## 0.7.1 - 2023-04-17
### Changed
- Stats Admin: change site locale format from only language code to real locale e.g. `en-us` [#29958]

## 0.7.0 - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]
- Stats Admin: Adds ability to render Odyssey Widget [#29929]

## 0.6.4 - 2023-04-04
### Changed
- Stats Admin: moved Odyssey assets loading to separate class [#29893]
- Stats Admin: refactoring config data code to Odyssey_Config_Data [#29863]

## 0.6.3 - 2023-03-20
### Added
- Add momentjs dependency for Odyssey Stats [#29329]

## 0.6.2 - 2023-02-28
### Changed
- Stats: moved New Stats toggling logic to stats-admin [#29064]

### Fixed
- Stats Admin: Opt-in notice should be shown a month after the customer has opted out of Odyssey Stats. [#29065]

## 0.6.1 - 2023-02-20
### Fixed
- Fixed unit tests without internet [#28985]
- Stats: fix broken request_as_blog_cached [#28992]

## 0.6.0 - 2023-02-15
### Added
- Stats: Adds support for Notice control [#28857]

### Changed
- Rename stats option enable_calypso_stats to enable_odyssey_stats [#28794]

### Fixed
- Stats: remove unnecessary params that breaks wpcom API [#28935]

## 0.5.0 - 2023-02-08
### Added
- Stats: adds new Stats opt out notice [#28733]

### Changed
- Stats: Remove feature lock for Ads page [#28657]

## 0.4.1 - 2023-01-26
### Fixed
- Stats: fixed missing params to WPCOM API. [#28544]

## 0.4.0 - 2023-01-23
### Added
- Stats: enable Ads page [#27791]

## 0.3.1 - 2023-01-16
### Fixed
- Fix Odyssey Stats footer position [#28308]

## 0.3.0 - 2023-01-11
### Added
- Stats: add loading spinner for Stats Dashboard [#28219]

## 0.2.1 - 2022-12-27
### Changed
- Stats: added more dependencies to be loaded for stats bundle [#28065]

## 0.2.0 - 2022-12-19
### Added
- Stats: added list posts endpoint. [#27875]

### Changed
- Stats: changed loading assets from odyssey-stats folder and some names. [#27971]
- Stats Admin: changed the time to refresh cache buster to 15 min. [#27969]

### Removed
- Stats: removed style overriding for Odyssey stats. [#27896]

### Fixed
- Stats: added `hostname` and `admin_url` to config. [#27922]
- Stats Admin: fixed phpunit CI tests. [#27948]

## 0.1.1 - 2022-12-06
### Changed
- Stats: explicitly allow only certain API access with blog token to wpcom [#27604]
- Updated package dependencies. [#27688]

## 0.1.0 - 2022-11-28
### Added
- Stats: add stats-admin package [#27247]
- Stats: add stats option `enable_calypso_stats` to allow users to enable the new Calypso Stats experience [#27431]

### Changed
- Updated package dependencies. [#27043]
