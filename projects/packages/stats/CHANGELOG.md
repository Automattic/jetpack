# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.28.1] - 2026-12-28
### Changed
- Traffic data: Keep the code and the earliest available day when WordPress.com refuses data the plan does not cover. [#56437]

## [0.28.0] - 2026-12-18
### Changed
- Stats abilities: Limit sites without the stats-full-history feature to the last 30 days, and keep full history while the cached plan is stale and cannot be refreshed. [#56143]

### Deprecated
- Deprecate the jetpack_stats_plan_window_start filter, which no longer has an effect. [#56143]

## [0.27.2] - 2026-12-16
### Fixed
- Leave pages the user cannot open out of the pages a video was played on. [#55985]
- Leave posts the user cannot open out of the abilities' post lists, and let editors see the stats of a post whose type is no longer registered. [#55924]

## [0.27.1] - 2026-12-09
### Changed
- Internal updates.

## [0.27.0] - 2026-12-07
### Added
- Add a shared check for whether the current user may see the stats of a single post. [#55846]
- Stats abilities: add `jetpack-stats/download-history`, which returns a site's views, visitors, likes and comments for its whole history on every plan, a page of up to 366 rows at a time. [#55816]
- Stats abilities: limit free sites created on or after a configurable start date to the last 30 days of Stats, and return one `jetpack_stats_requires_plan` refusal for data a plan lacks. [#55591]

### Changed
- Abilities: write ability and schema descriptions as plain English for agents, and keep only labels translated. [#55611]

### Fixed
- Abilities: Only report on a post or video the user can open on the site, and keep recent comments behind a post's password. [#55631]

## [0.26.0] - 2026-11-30
### Added
- Abilities: Chart one email's opens and clicks over time in `get-email-detail`, and add impressions, hours watched and retention to `get-video-stats`. [#55362]
- Let a caller cap how long a Stats plan usage lookup waits on WordPress.com. [#55232]

## [0.25.0] - 2026-11-23
### Added
- Abilities: Add a definitions block to every Stats reader response, saying what each metric counts and which time window it covers. [#54488]
- Abilities: Add a `compare` preset to the site overview and visits readers, matching the Compare menu in the Stats dashboard. [#54488]
- Abilities: Add `expand` to the top-content reader, returning the pages, engines, links and terms each referrer, click and tags item groups. Links WordPress.com routes through its href.li redirector now report where they lead. [#54488]
- Stats abilities: add an email detail reader that breaks one newsletter email down by mail app, device, country and clicked link, and a video reader for one video's plays over time; give video-plays top content items their video ID; add the posting calendar to insights, and find its streaks among a year of posts instead of only the latest. [#55139]
- Stats abilities: add author views, insights, email stats, subscribers and ad stats readers; add regions, cities, devices, UTM and comment reports to top content; chart subscribers and count paid ones in followers. [#55043]
- Stats abilities: add get-post-detail, one post or page's views, likes, comments, UTM values and newsletter email stats. [#55280]
- Stats abilities: chart visits, post views, followers, author views and ad stats by quarter, and list the posts each UTM value sent views to with `expand`. [#55222]

### Changed
- Abilities: Label weekly visits rows with the date the week starts, return every top-content item for max=0, and flag top-content results that leave items out. [#54483]
- Abilities: Mark abilities as public with the `meta.public` flag. [#55104]
- Stats abilities: describe the email detail and video readers without naming other readers or listing their output fields. [#55163]
- Stats abilities: Describe the site overview without calling it a zero-argument call, since MCP servers may add a site argument. [#54953]
- Stats abilities: drop the posting streak from the site overview; get-insights reports it. [#55043]

### Deprecated
- Settings: Deprecate `Settings::update_reader_views()`, as the WordPress.com Reader no longer shows post views. [#54987]

### Fixed
- Abilities: Explain that file download stats are not available on Jetpack-connected sites, instead of failing with a generic error. [#53562]
- Abilities: validate an unexpected input key on a no-argument ability as an error instead of a PHP error. [#55136]
- Stats abilities: get-post-detail treats a post the user cannot open on the site as not found, counts the comments it lists the same way as its total, and keeps comment excerpts plain text. [#55318]

## [0.24.2] - 2026-11-16
### Changed
- Abilities: Declare the nested Stats result fields in each output schema, and remove the result-shape sentences from the ability descriptions. [#54778]
- Abilities: Describe what the site overview ability is for, and leave its result fields to the output schema. [#54909]
- Stats abilities: Mark jetpack-stats/update-settings as destructive, since it overwrites the saved Stats settings. [#54724]

### Fixed
- Abilities: Limit get-settings to administrators, matching the Stats settings screen. [#53556]
- Tracking pixel: Count visitors who have not made a consent choice on opt-out sites when a performance plugin delays the WP Consent API script. [#54675]
- Tracking pixel: On sites running the WP Consent API, count AMP views only after an AMP consent banner is accepted, and stop counting AMP pages without one, AMP pages not rendered by the AMP plugin, and Web Stories. [#54671]

## [0.24.1] - 2026-11-09
### Fixed
- Tracking pixel: Count visitors who allowed statistics when a performance plugin delays the WP Consent API script until they interact with the page. [#54520]

## [0.24.0] - 2026-11-02
### Changed
- Abilities: get-visits takes and returns `period` and `num`, matching get-top-content and get-post-views, in place of `unit` and `quantity`. [#54227]
- Abilities: Report counts WordPress.com could not supply as null instead of 0, and name the site that was read in every Stats reader's response. [#54231]
- Tracking pixel: Honor the WP Consent API on every site, so visitors who have not allowed statistics cookies are not counted, and remove the honor_cookie_consent option. Without the WP Consent API plugin, tracking is unchanged. [#54187]

## [0.23.2] - 2026-10-28
### Fixed
- Abilities: Fix the views, visitors, streak, followers, top content and post views the Stats abilities report, reject dates that do not exist, and return get-followers' `publicize` as an object. [#53385]

## [0.23.1] - 2026-10-26
### Changed
- Internal updates.

## [0.23.0] - 2026-10-12
### Added
- Settings: Add a method that saves the WordPress.com Reader setting, and give each settings error its HTTP status. [#53357]

## [0.22.1] - 2026-10-05
### Changed
- Internal updates.

## [0.22.0] - 2026-09-23
### Added
- Add a Settings class that reads and validates the Stats settings a site owner can change. [#52540]

## [0.21.1] - 2026-09-08
### Fixed
- Return uncached connection errors for Stats requests with missing or rejected blog tokens so requests recover when the connection is restored. [#51998]

## [0.21.0] - 2026-09-01
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

### Fixed
- Fix the `view_stats` capability check for users with multiple roles by checking all roles instead of only the first. [#51514]

## [0.20.4] - 2026-08-25
### Changed
- Escape the AMP tracking pixel URL at output. [#51472]

### Fixed
- Normalize the excluded IP list so addresses written in another form still match. [#51349]

## [0.20.3] - 2026-08-20
### Changed
- Load the rule that hides the tracking pixel through the stylesheet queue. [#51358]

### Fixed
- Let a Stats page load asking for fresh data bypass the cached copy, so a site that has just connected or bought a plan is not shown what it saw before. [#51200]
- Stop caching the failure a request makes when the site has no WordPress.com connection, so a site that has just connected sees its stats straight away. [#51200]

## [0.20.2] - 2026-08-13
### Fixed
- Fix daily history lookups on WordPress.com sites. [#51197]

## [0.20.1] - 2026-08-10
### Security
- Ensure post IDs are cast to integers before they are used in the post views query on Simple sites. [#51049]

### Changed
- Rename the text domain to jetpack-stats-pkg, freeing jetpack-stats for the standalone plugin. [#51115]

## [0.20.0] - 2026-07-22
### Added
- Add a per-site setting to make the Stats tracking pixel honor the WP Consent API statistics category. [#50602]

## [0.19.7] - 2026-06-25
### Changed
- Defer loading the Stats REST API provider until a REST request is served, reducing the per-request PHP/opcache footprint. [#49806]

## [0.19.6] - 2026-06-15
### Changed
- Internal updates.

## [0.19.5] - 2026-06-10
### Changed
- Add `fetchpriority="low"` to the Stats script and remove `dns-prefetch` for `stats.wp.com` to improve LCP in Safari and Firefox. [#47936]

## [0.19.4] - 2026-06-08
### Fixed
- Abilities: Allow readonly stats abilities with optional input to run when no input is sent. [#49370]

## [0.19.3] - 2026-06-01
### Changed
- Internal updates.

## [0.19.2] - 2026-05-25
### Fixed
- Phan: Address `PhanPluginDuplicateConditionalNullCoalescing` violations. [#48887]

## [0.19.1] - 2026-05-19
### Changed
- Internal updates.

## [0.19.0] - 2026-05-04
### Added
- Abilities API: Register jetpack-stats abilities for site overview, top content, post views, visits, followers, and stats configuration. [#48286]

### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.18.1] - 2026-02-26
### Added
- Add `AGENTS.md` for coding agent guidelines compliance. [#47330]

### Changed
- Exclude `AGENTS.md` and `CLAUDE.md` from production builds. [#47333]

## [0.18.0] - 2026-02-23
### Added
- Add `Transient_Cleanup` class to periodically clean up expired stats cache transients on sites without persistent object cache. [#47212]

### Changed
- Transient cleanup: Skip scheduling cron job entirely on sites with persistent object cache. [#47270]

## [0.17.8] - 2026-02-02
### Changed
- Update dependencies.

## [0.17.7] - 2025-12-15
### Changed
- Improve Post Stats cache handling for invalid or error data. [#46211]

## [0.17.6] - 2025-12-08
### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]

## [0.17.5] - 2025-11-12
### Changed
- Internal updates.

## [0.17.4] - 2025-11-10
### Changed
- Tests: Ensure PHP 8.5 compatibility. [#45769]

## [0.17.3] - 2025-10-10
### Changed
- Handle lazy-loading of `WP_User` object properties. [#45450]

## [0.17.2] - 2025-07-21
### Changed
- Internal updates. [#39260]

## [0.17.1] - 2025-06-23
### Fixed
- Autoloader: Prevent double slash in autoloader path. [#44030]

## [0.17.0] - 2025-06-23
### Added
- Add archives endpoint support. [#44028]

## [0.16.3] - 2025-06-16
### Fixed
- Fix tracking of search terms and tags. [#43879]
- Fix parsing of taxonomies query. [#43879]

## [0.16.2] - 2025-04-28
### Changed
- Internal updates.

## [0.16.1] - 2025-04-15
### Fixed
- Fix PHP TypeError. [#43072]

## [0.16.0] - 2025-04-14
### Added
- Support tracking of archived pages and searches in tracking pixel. [#42368]

### Changed
- Update home tracking pixel to match archive ones. [#43043]

## [0.15.9] - 2025-03-31
### Changed
- Internal updates.

## [0.15.8] - 2025-03-24
### Changed
- Internal updates.

## [0.15.7] - 2025-03-18
### Changed
- Internal updates.

## [0.15.6] - 2025-03-17
### Changed
- Internal updates.

## [0.15.5] - 2025-03-12
### Changed
- Internal updates.

## [0.15.4] - 2025-03-10
### Changed
- Internal updates.

## [0.15.3] - 2025-03-03
### Fixed
- Tracking Pixel: Ensure the tracking script can be deferred, so it is not blocking. [#42175]

## [0.15.2] - 2025-02-24
### Changed
- Update dependencies.

## [0.15.1] - 2025-02-03
### Fixed
- Code: Remove extra params on function calls. [#41263]

## [0.15.0] - 2025-01-06
### Added
- Stats: Add API support for location stats. [#40852]

## [0.14.1] - 2024-11-25
### Changed
- Updated dependencies. [#40286]

## [0.14.0] - 2024-11-18
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [0.13.5] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [0.13.4] - 2024-10-29
### Changed
- Internal updates. [#39260]

## [0.13.3] - 2024-09-23
### Changed
- Internal updates.

## [0.13.2] - 2024-09-05
### Changed
- Update dependencies. [#39253]

## [0.13.1] - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## [0.13.0] - 2024-06-10
### Added
- Staging: deprecating staging mode and separating the logic into is_development_site and in_safe_mode [#37023]

## [0.12.5] - 2024-05-06
### Changed
- Internal updates.

## [0.12.4] - 2024-04-26
### Changed
- Internal updates.

## [0.12.3] - 2024-04-25
### Changed
- Update dependencies.

## [0.12.2] - 2024-04-22
### Changed
- Internal updates.

## [0.12.1] - 2024-04-08
### Changed
- Internal updates.

## [0.12.0] - 2024-04-01
### Added
- Add the 'stats/blog' REST endpoint. [#36571]
- Composer: added version constant for ststs package. [#36657]

## [0.11.2] - 2024-03-25
### Changed
- Internal updates.

## [0.11.1] - 2024-03-18
### Changed
- Internal updates.

## [0.11.0] - 2024-02-26
### Added
- Add new method to convert stats data for external consumption. [#35865]

## [0.10.1] - 2024-02-19
### Fixed
- Avoid Fatal errors when saved stats data is a WP_Error object [#35746]

## [0.10.0] - 2024-02-05
### Added
- Stats fetching mechanism: add filter allowing one to customize how long we cache results. [#35421]

### Changed
- Permit overriding cache when retrieving post views. [#34557]
- Remove pre-6.3 asset enqueuing method, and relying on WordPress Core method instead. [#34072]

### Removed
- Stop requiring the Jetpack Assets Composer package. [#34072]

## [0.9.0] - 2023-12-25
### Added
- Stats: added passing select UTM parameters to Tracking Pixel requests. [#34431]

## [0.8.0] - 2023-12-11
### Changed
- Permit overriding cache when retrieving top posts. [#34153]

## [0.7.2] - 2023-12-03
### Changed
- Internal updates.

## [0.7.1] - 2023-11-21

## [0.7.0] - 2023-11-20
### Changed
- Updated required PHP version to >= 7.0. [#34192]

## [0.6.6] - 2023-10-23
### Fixed
- Stats: Increase timeout to 20s. [#33549]

## [0.6.5] - 2023-08-28
### Changed
- Updated package dependencies. [#32605]

## [0.6.4] - 2023-08-09
### Added
- Stats: compatibility for AMP for WP plugin [#32328]

## [0.6.3] - 2023-05-15
### Changed
- PHP 8.1 compatibility updates [#30517]

## [0.6.2] - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]

## [0.6.1] - 2023-04-05
### Bug fixes
- Assets: avoid fatal error with outdated package versions. [#29947]

## [0.6.0] - 2023-04-04
### Changed
- Use core WordPress methods to add the Tracking pixel to the page, instead of printing the tracking pixel directly. [#29780]

### Deprecated
- Methods used to retrieve tracking pixels are now deprecated. No replacement needed, we now hook / enqueue the tracking pixels using core WP methods. [#29780]

## [0.5.2] - 2023-03-20
### Changed
- Updated package dependencies. [#29480]

## [0.5.1] - 2023-02-20
### Changed
- Minor internal updates.

## [0.5.0] - 2023-02-15
### Added
- Added new options to store the timestamp when Odyssey is enabled and disabled [#28794]
- Stats: Adds support for Notice control [#28857]

## [0.4.2] - 2023-02-08
### Changed
- Minor internal updates.

## [0.4.1] - 2023-01-11
### Changed
- Updated package dependencies.

## [0.4.0] - 2022-12-06
### Added
- Stats: added streak, highlights, insights for WPCOM_Stats [#27604]

### Changed
- Updated package dependencies. [#27688]

## [0.3.3] - 2022-11-28
### Changed
- Updated package dependencies. [#27043]

## [0.3.2] - 2022-11-07
### Changed
- Updated package dependencies. [#27278]

## [0.3.1] - 2022-10-25
### Changed
- Updated package dependencies. [#26705]

## [0.3.0] - 2022-10-19
### Changed
- Cache errors when fetching stats and reverted cache prefix. [#26922]

## [0.2.0] - 2022-10-13
### Changed
- Changed cache prefix [#26719]
- Updated readme for Stats package [#26759]

## 0.1.0 - 2022-10-11
### Added
- Stats: Add package scaffold [#26312]
- Stats package: Add 'jetpack.getBlog' XMLRPC endpoint [#26473]
- Stats package: Add entrypoint class for setting hooks and configuration. [#26601]
- Stats package: Introduce WPCOM_Stats class [#26530]
- Stats package: Manage Stats options [#26431]
- Stats Package: Tracking Pixel functionality [#26516]

### Changed
- Add mirror repo [#26750]

### Fixed
- Fixing static method which was called without self reference. [#26640]

[0.28.1]: https://github.com/Automattic/jetpack-stats/compare/v0.28.0...v0.28.1
[0.28.0]: https://github.com/Automattic/jetpack-stats/compare/v0.27.2...v0.28.0
[0.27.2]: https://github.com/Automattic/jetpack-stats/compare/v0.27.1...v0.27.2
[0.27.1]: https://github.com/Automattic/jetpack-stats/compare/v0.27.0...v0.27.1
[0.27.0]: https://github.com/Automattic/jetpack-stats/compare/v0.26.0...v0.27.0
[0.26.0]: https://github.com/Automattic/jetpack-stats/compare/v0.25.0...v0.26.0
[0.25.0]: https://github.com/Automattic/jetpack-stats/compare/v0.24.2...v0.25.0
[0.24.2]: https://github.com/Automattic/jetpack-stats/compare/v0.24.1...v0.24.2
[0.24.1]: https://github.com/Automattic/jetpack-stats/compare/v0.24.0...v0.24.1
[0.24.0]: https://github.com/Automattic/jetpack-stats/compare/v0.23.2...v0.24.0
[0.23.2]: https://github.com/Automattic/jetpack-stats/compare/v0.23.1...v0.23.2
[0.23.1]: https://github.com/Automattic/jetpack-stats/compare/v0.23.0...v0.23.1
[0.23.0]: https://github.com/Automattic/jetpack-stats/compare/v0.22.1...v0.23.0
[0.22.1]: https://github.com/Automattic/jetpack-stats/compare/v0.22.0...v0.22.1
[0.22.0]: https://github.com/Automattic/jetpack-stats/compare/v0.21.1...v0.22.0
[0.21.1]: https://github.com/Automattic/jetpack-stats/compare/v0.21.0...v0.21.1
[0.21.0]: https://github.com/Automattic/jetpack-stats/compare/v0.20.4...v0.21.0
[0.20.4]: https://github.com/Automattic/jetpack-stats/compare/v0.20.3...v0.20.4
[0.20.3]: https://github.com/Automattic/jetpack-stats/compare/v0.20.2...v0.20.3
[0.20.2]: https://github.com/Automattic/jetpack-stats/compare/v0.20.1...v0.20.2
[0.20.1]: https://github.com/Automattic/jetpack-stats/compare/v0.20.0...v0.20.1
[0.20.0]: https://github.com/Automattic/jetpack-stats/compare/v0.19.7...v0.20.0
[0.19.7]: https://github.com/Automattic/jetpack-stats/compare/v0.19.6...v0.19.7
[0.19.6]: https://github.com/Automattic/jetpack-stats/compare/v0.19.5...v0.19.6
[0.19.5]: https://github.com/Automattic/jetpack-stats/compare/v0.19.4...v0.19.5
[0.19.4]: https://github.com/Automattic/jetpack-stats/compare/v0.19.3...v0.19.4
[0.19.3]: https://github.com/Automattic/jetpack-stats/compare/v0.19.2...v0.19.3
[0.19.2]: https://github.com/Automattic/jetpack-stats/compare/v0.19.1...v0.19.2
[0.19.1]: https://github.com/Automattic/jetpack-stats/compare/v0.19.0...v0.19.1
[0.19.0]: https://github.com/Automattic/jetpack-stats/compare/v0.18.1...v0.19.0
[0.18.1]: https://github.com/Automattic/jetpack-stats/compare/v0.18.0...v0.18.1
[0.18.0]: https://github.com/Automattic/jetpack-stats/compare/v0.17.8...v0.18.0
[0.17.8]: https://github.com/Automattic/jetpack-stats/compare/v0.17.7...v0.17.8
[0.17.7]: https://github.com/Automattic/jetpack-stats/compare/v0.17.6...v0.17.7
[0.17.6]: https://github.com/Automattic/jetpack-stats/compare/v0.17.5...v0.17.6
[0.17.5]: https://github.com/Automattic/jetpack-stats/compare/v0.17.4...v0.17.5
[0.17.4]: https://github.com/Automattic/jetpack-stats/compare/v0.17.3...v0.17.4
[0.17.3]: https://github.com/Automattic/jetpack-stats/compare/v0.17.2...v0.17.3
[0.17.2]: https://github.com/Automattic/jetpack-stats/compare/v0.17.1...v0.17.2
[0.17.1]: https://github.com/Automattic/jetpack-stats/compare/v0.17.0...v0.17.1
[0.17.0]: https://github.com/Automattic/jetpack-stats/compare/v0.16.3...v0.17.0
[0.16.3]: https://github.com/Automattic/jetpack-stats/compare/v0.16.2...v0.16.3
[0.16.2]: https://github.com/Automattic/jetpack-stats/compare/v0.16.1...v0.16.2
[0.16.1]: https://github.com/Automattic/jetpack-stats/compare/v0.16.0...v0.16.1
[0.16.0]: https://github.com/Automattic/jetpack-stats/compare/v0.15.9...v0.16.0
[0.15.9]: https://github.com/Automattic/jetpack-stats/compare/v0.15.8...v0.15.9
[0.15.8]: https://github.com/Automattic/jetpack-stats/compare/v0.15.7...v0.15.8
[0.15.7]: https://github.com/Automattic/jetpack-stats/compare/v0.15.6...v0.15.7
[0.15.6]: https://github.com/Automattic/jetpack-stats/compare/v0.15.5...v0.15.6
[0.15.5]: https://github.com/Automattic/jetpack-stats/compare/v0.15.4...v0.15.5
[0.15.4]: https://github.com/Automattic/jetpack-stats/compare/v0.15.3...v0.15.4
[0.15.3]: https://github.com/Automattic/jetpack-stats/compare/v0.15.2...v0.15.3
[0.15.2]: https://github.com/Automattic/jetpack-stats/compare/v0.15.1...v0.15.2
[0.15.1]: https://github.com/Automattic/jetpack-stats/compare/v0.15.0...v0.15.1
[0.15.0]: https://github.com/Automattic/jetpack-stats/compare/v0.14.1...v0.15.0
[0.14.1]: https://github.com/Automattic/jetpack-stats/compare/v0.14.0...v0.14.1
[0.14.0]: https://github.com/Automattic/jetpack-stats/compare/v0.13.5...v0.14.0
[0.13.5]: https://github.com/Automattic/jetpack-stats/compare/v0.13.4...v0.13.5
[0.13.4]: https://github.com/Automattic/jetpack-stats/compare/v0.13.3...v0.13.4
[0.13.3]: https://github.com/Automattic/jetpack-stats/compare/v0.13.2...v0.13.3
[0.13.2]: https://github.com/Automattic/jetpack-stats/compare/v0.13.1...v0.13.2
[0.13.1]: https://github.com/Automattic/jetpack-stats/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/Automattic/jetpack-stats/compare/v0.12.5...v0.13.0
[0.12.5]: https://github.com/Automattic/jetpack-stats/compare/v0.12.4...v0.12.5
[0.12.4]: https://github.com/Automattic/jetpack-stats/compare/v0.12.3...v0.12.4
[0.12.3]: https://github.com/Automattic/jetpack-stats/compare/v0.12.2...v0.12.3
[0.12.2]: https://github.com/Automattic/jetpack-stats/compare/v0.12.1...v0.12.2
[0.12.1]: https://github.com/Automattic/jetpack-stats/compare/v0.12.0...v0.12.1
[0.12.0]: https://github.com/Automattic/jetpack-stats/compare/v0.11.2...v0.12.0
[0.11.2]: https://github.com/Automattic/jetpack-stats/compare/v0.11.1...v0.11.2
[0.11.1]: https://github.com/Automattic/jetpack-stats/compare/v0.11.0...v0.11.1
[0.11.0]: https://github.com/Automattic/jetpack-stats/compare/v0.10.1...v0.11.0
[0.10.1]: https://github.com/Automattic/jetpack-stats/compare/v0.10.0...v0.10.1
[0.10.0]: https://github.com/Automattic/jetpack-stats/compare/v0.9.0...v0.10.0
[0.9.0]: https://github.com/Automattic/jetpack-stats/compare/v0.8.0...v0.9.0
[0.8.0]: https://github.com/Automattic/jetpack-stats/compare/v0.7.2...v0.8.0
[0.7.2]: https://github.com/Automattic/jetpack-stats/compare/v0.7.1...v0.7.2
[0.7.1]: https://github.com/Automattic/jetpack-stats/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/Automattic/jetpack-stats/compare/v0.6.6...v0.7.0
[0.6.6]: https://github.com/Automattic/jetpack-stats/compare/v0.6.5...v0.6.6
[0.6.5]: https://github.com/Automattic/jetpack-stats/compare/v0.6.4...v0.6.5
[0.6.4]: https://github.com/Automattic/jetpack-stats/compare/v0.6.3...v0.6.4
[0.6.3]: https://github.com/Automattic/jetpack-stats/compare/v0.6.2...v0.6.3
[0.6.2]: https://github.com/Automattic/jetpack-stats/compare/v0.6.1...v0.6.2
[0.6.1]: https://github.com/Automattic/jetpack-stats/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-stats/compare/v0.5.2...v0.6.0
[0.5.2]: https://github.com/Automattic/jetpack-stats/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-stats/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-stats/compare/v0.4.2...v0.5.0
[0.4.2]: https://github.com/Automattic/jetpack-stats/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/Automattic/jetpack-stats/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-stats/compare/v0.3.3...v0.4.0
[0.3.3]: https://github.com/Automattic/jetpack-stats/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/Automattic/jetpack-stats/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-stats/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-stats/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-stats/compare/v0.1.0...v0.2.0
