# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.18.4] - 2026-12-28
### Changed
- Internal updates.

## [0.18.3] - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## [0.18.2] - 2026-12-17
### Changed
- Internal updates.

## [0.18.1] - 2026-12-16
### Changed
- Update package dependencies. [#55217]

### Fixed
- Admin shell: Keep a dashboard's snackbars, such as a save confirmation, from showing on the next dashboard after a switch. [#56099]
- Admin shell: Make sure a dashboard that stops listening for a window event no longer hears it. [#56165]
- Admin shell: Move focus to the page heading and announce the page as soon as a dashboard you return to is on screen, without waiting for its feature check. A page whose feature turns out to be off says so in the tab title. [#56097]
- Admin shell: When a dashboard's feature turns out to be off, keep the site name in the tab title on translated sites, move focus to the card even if the page had no heading, and announce the same title the tab shows. [#56160]

## [0.18.0] - 2026-12-10
### Changed
- Remove design token fallback for WordPress <7.1. [#55960]

### Fixed
- Admin shell: Make sure screen readers hear the page title, and focus reaches the heading, after going back from a page with a dialog open. [#55599]

## [0.17.2] - 2026-12-04
### Changed
- Update dependencies.

## [0.17.1] - 2026-12-02
### Changed
- Update dependencies.

## [0.17.0] - 2026-12-01
### Changed
- Admin shell: Switch between Jetpack dashboards without a page load by default. Add `?jetpack_admin_shell=0` to a URL to turn it off for that page load. [#55406]
- Update package dependencies. [#55595]

### Fixed
- Admin shell: Keep showing a dashboard's loading header and progress bar when you leave it and come back before it opens. [#55607]

## [0.16.0] - 2026-11-30
### Added
- Admin shell: Add an optional member `data` key for the page data a guest dashboard needs. [#55309]
- Admin shell: Show a progress bar in the content area while a dashboard loads. [#55311]

### Changed
- Admin shell: Save the CSS and theme styles that dashboard headers share once, and keep saved headers only for the browser tab that saved them. [#55202]
- Admin shell: Stop sending each dashboard the shared script data the current page already has. [#55314]

### Fixed
- Stop the media library and dashboard switching from running scripts the page already loaded, which unstyled the media library and broke saving on WordPress.com Simple sites. [#55349]

## [0.15.0] - 2026-11-23
### Added
- Add a media library endpoint, so dashboards can load the media library when it is first opened instead of on every page load. [#55120]
- Admin shell: Check that a page's feature is still on each time it is opened, and offer to turn it back on when it is not. [#55003]
- Admin shell: Keep at most a few dashboards live, sized from the device's memory, and load the page past that, after asking hidden dashboards with unsaved changes. Add the jetpack_admin_shell_max_live_apps filter to set the limit. [#55111]
- Admin shell: Name the page about to be shown in the page-hidden event, and document the page events. [#55073]
- Admin shell: Say in page-shown how long a dashboard was hidden, and whether that left it stale. [#55114]
- Admin shell: Say in the page-shown event whether the page opened at a different route than it was left on. [#55087]
- Admin shell: Support dashboards on a top-level menu page, load the modules a dashboard adds to its own page, let a dashboard ask for the admin menu's pages on the guest endpoint, without what its callbacks print or hook, wait to run the script modules a dashboard's page init enqueues until the shell readies it, and add `Admin_Shell::requested_guest()` so a dashboard can tell the guest endpoint is loading it. [#54915]

### Changed
- Admin shell: Keep up to 10 dashboards live on devices with less than 8 GB of memory, or when the browser does not report it. [#55201]
- Admin shell: Let a page opt out of the stand-in header, or keep a line for a subtitle it picks as it renders, and title a borrowed header with the page's declared title. [#55116]
- Admin shell: Prewarm a dashboard only once the pointer rests on its menu link, and not at all when the browser reports Save-Data, low memory or a slow connection. [#55112]
- Admin shell: Prewarm only the route a menu link opens, and load a dashboard's other routes when it first reaches them. [#55223]

### Removed
- Admin shell: Remove the media member key. Members load the media library with loadMediaLibrary() when it is opened. [#55124]

### Fixed
- Admin shell: Close the sidebar on phones when switching to another dashboard, as a page load does. [#55228]
- Admin shell: Fix edge cases in the turned-off feature panel, such as a late feature check overruling a newer one, or hover preloading a page that is turned off. [#55186]
- Admin shell: Give each dashboard its own Jetpack config when others are prewarmed. [#55126]
- Admin shell: Keep a dashboard that hides its header from lending a blank one to the page that opens next. [#54958]
- Admin shell: Stop other plugins' footer scripts from running again each time a dashboard opens. [#55115]
- Admin shell: Stop scripts other plugins enqueue on the print hooks from loading again when switching dashboards, which broke switching to Social on WordPress.com. [#55219]
- Admin shell: Switch pages without a reload when the Gutenberg plugin provides @wordpress/boot. [#55034]

## [0.14.16] - 2026-11-17
### Fixed
- Admin shell: Wait for a closing dialog to finish its exit before announcing the page and moving focus, so the announcement isn't hidden from screen readers. [#54944]

## [0.14.15] - 2026-11-16
### Added
- Add an off-by-default feature flag and member registration for the admin shell, which will switch between Jetpack dashboards without a page load. [#54696]
- Add the admin shell client and its guest endpoint, so Jetpack dashboards can switch without a page load when the admin shell flag is on. [#54708]
- Admin shell: Let members ask for the media library, so it works when their page opens inside another dashboard. [#54768]
- Admin shell: Show the page header and its tabs straight away while a dashboard opens, including one opened for the first time. [#54881]

### Changed
- Admin shell: Show each page's own title and subtitle while it opens, on a first visit too. [#54945]

### Fixed
- Admin shell: Ask a page with unsaved changes before opening it at another route, so a link can no longer silently drop an edit. [#54951]
- Admin shell: Give a dashboard opened inside another the same routes it has on its own page, including any added on its page init action. [#54946]
- Admin shell: Move focus to the page heading, announce the page, and close a hidden page's dialogs on in-shell switches. [#54760]
- Admin shell: Retry a dashboard's setup after it fails, and set up one dashboard at a time so each loads with its own configuration. [#54821]
- Admin shell: Stop REST requests from retrying without end after the nonce expires on a page that loaded another dashboard. [#54768]

## [0.14.14] - 2026-11-09
### Changed
- Internal updates.

## [0.14.13] - 2026-11-04
### Changed
- Update package dependencies. [#54512]

## [0.14.12] - 2026-11-03
### Changed
- Update dependencies.

## [0.14.11] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [0.14.10] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## [0.14.9] - 2026-10-26
### Fixed
- Keep the Akismet Anti-spam item in sorted order when the menu is set up after Akismet registers it. [#53943]

## [0.14.8] - 2026-10-20
### Changed
- Internal updates.

## [0.14.7] - 2026-10-19
### Changed
- Update dependencies.

## [0.14.6] - 2026-10-15
### Changed
- Update package dependencies. [#53004]

## [0.14.5] - 2026-10-14
### Changed
- Update dependencies.

## [0.14.4] - 2026-10-12
### Changed
- Update dependencies.

## [0.14.3] - 2026-10-05
### Changed
- Update package dependencies. [#52999]

### Fixed
- Hide default WordPress notices and apply design tokens on pages registered under the `admin_page_` prefix.

## [0.14.2] - 2026-09-29
### Changed
- Prefer default WordPress `wp-theme` stylesheet for WPDS design tokens when it is registered. [#52183]

## [0.14.1] - 2026-09-28
### Changed
- Update dependencies.

## [0.14.0] - 2026-09-23
### Added
- Honor `jetpack_feature_policy` when deciding which Jetpack items appear in the sidebar. [#52587]

## [0.13.0] - 2026-09-21
### Added
- Sidebar: Add `Admin_Menu::add_top_level_menu()` so a Jetpack page outside the Jetpack menu can declare a visibility gate and appear in the `jetpack_admin_menu_visibility` filter. [#52351]

### Fixed
- Sidebar: Keep Jetpack menu items in alphabetical order, with My Jetpack first, even when a plugin passes an unsupported position. [#52337]

## [0.12.1] - 2026-09-18
### Changed
- Update package dependencies. [#52187]

## [0.12.0] - 2026-09-15
### Added
- Sidebar: Let menu items declare their gate and a stable key, and add the `jetpack_admin_menu_visibility` filter so hosts can show or hide an item. [#52102]

## [0.11.4] - 2026-09-14
### Fixed
- Admin menu: Match the Jetpack logo's first paint to the active admin color scheme. [#52086]

## [0.11.3] - 2026-09-09
### Changed
- Sidebar: Sort Jetpack menu items alphabetically, pinning My Jetpack to the top and external links and Settings to the bottom. [#52003]

## [0.11.2] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [0.11.1] - 2026-09-01
### Changed
- Update package dependencies. [#51303]

## [0.11.0] - 2026-08-26
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.10.0] - 2026-08-25
### Changed
- Load the CSS that hides core admin notices on Jetpack pages through the style queue instead of printing a style element. [#51474]

### Deprecated
- Deprecate `Admin_Menu::print_hide_core_admin_notices_style()`; `hide_core_admin_notices()` enqueues the CSS now. [#51474]

## [0.9.15] - 2026-08-06
### Changed
- Update package dependencies. [#50509]

## [0.9.14] - 2026-07-31
### Changed
- Update dependencies.

## [0.9.13] - 2026-07-27
### Changed
- Update package dependencies. [#50751]

## [0.9.12] - 2026-07-22
### Changed
- Update dependencies.

## [0.9.11] - 2026-07-20
### Changed
- Update package dependencies. [#50529]

## [0.9.10] - 2026-07-15
### Changed
- Update dependencies.

## [0.9.9] - 2026-07-13
### Changed
- Update dependencies.

## [0.9.8] - 2026-07-09
### Changed
- Update package dependencies. [#49272]

## [0.9.7] - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183]

## [0.9.6] - 2026-06-26
### Changed
- Update dependencies.

## [0.9.5] - 2026-06-23
### Changed
- Update package dependencies. [#49831]

## [0.9.4] - 2026-06-22
### Changed
- Update package dependencies. [#49691]

## [0.9.3] - 2026-06-15
### Changed
- Update dependencies.

## [0.9.2] - 2026-06-09
### Changed
- Update package dependencies. [#49273]

## [0.9.1] - 2026-06-08
### Changed
- Internal updates.

## [0.9.0] - 2026-06-05
### Added
- Add a shared, token-only WPDS design-tokens stylesheet and enqueue it on Jetpack admin pages so `var(--wpds-*)` values resolve at runtime. [#49345]

## [0.8.9] - 2026-06-03
### Changed
- Internal updates.

## [0.8.8] - 2026-06-02
### Changed
- Update dependencies.

## [0.8.7] - 2026-06-01
### Added
- Hide WordPress core admin notices on Jetpack admin pages. [#49237]

## [0.8.6] - 2026-05-21
### Changed
- Update package dependencies. [#48405]

## [0.8.5] - 2026-05-19
### Changed
- Internal updates.

## [0.8.4] - 2026-05-14
### Changed
- Update dependencies. [#48778]

## [0.8.3] - 2026-05-11
### Changed
- Update dependencies.

## [0.8.2] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.8.1] - 2026-04-20
### Changed
- Update package dependencies. [#48106]

## [0.8.0] - 2026-04-10
### Changed
- Hide the sidebar upsell when the site is not connected to Jetpack or is in offline mode. [#47967]

## [0.7.1] - 2026-04-09
### Changed
- Update package dependencies. [#47890]

## [0.7.0] - 2026-04-06
### Added
- Add "Upgrade Jetpack" menu item for free users in the Jetpack admin menu. [#47418]
- Admin: Record Tracks when the Jetpack sidebar "Upgrade Jetpack" link is clicked. [#47937]

### Changed
- Update design of the sidebar upsell. [#47909]

### Fixed
- Fix upgrade menu item color on problematic admin color schemes and add build pipeline for CSS assets. [#47903]

## [0.6.0] - 2026-03-30
### Changed
- Sidebar: Change "Anti-spam" to "Akismet Anti-spam". [#47834]

## [0.5.12] - 2026-03-09
### Changed
- Simplify Akismet admin menu title from 'Akismet Anti-spam' to 'Anti-spam'. [#47417]

## [0.5.11] - 2025-08-04
### Changed
- Internal updates.

## [0.5.10] - 2025-06-06
### Fixed
- Fix the Jetpack submenu order for WordPress.com sites that use Nav Unification. [#43781]

## [0.5.9] - 2025-05-05
### Fixed
- Remove the Jetpack submenu only if My Jetpack is present. [#43282]

## [0.5.8] - 2025-04-28
### Changed
- Internal updates.

## [0.5.7] - 2025-03-21
### Changed
- Internal updates.

## [0.5.6] - 2025-03-17
### Changed
- Internal updates.

## [0.5.5] - 2025-03-12
### Changed
- Internal updates.

## [0.5.4] - 2025-03-05
### Changed
- Internal updates.

## [0.5.3] - 2025-02-24
### Changed
- Update dependencies.

## [0.5.2] - 2025-02-03
### Added
- Add `remove_menu` method to `Admin_Menu` class. [#41422]

## [0.5.1] - 2024-11-25
### Changed
- Update dependencies. [#40286]

## [0.5.0] - 2024-11-14
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [0.4.6] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [0.4.5] - 2024-09-05
### Changed
- Jetpack menu: only register Jetpack admin page for contributor roles and above. [#39081]

## [0.4.4] - 2024-08-29
### Changed
- Admin menu: change order of Jetpack sub-menu items [#39095]

## [0.4.3] - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## [0.4.2] - 2024-04-22
### Changed
- Internal updates.

## [0.4.1] - 2024-03-12
### Changed
- Internal updates.

## [0.4.0] - 2024-03-01
### Added
- Register menus in network admin as well as regular admin. [#36058]

## [0.3.2] - 2024-01-29
### Fixed
- Wait until 'admin_menu' action to call `add_menu()`, to avoid triggering the l10n load too early. [#35279]

## [0.3.1] - 2023-11-24

## [0.3.0] - 2023-11-20
### Changed
- Updated required PHP version to >= 7.0. [#34192]

## [0.2.25] - 2023-11-14

## [0.2.24] - 2023-10-30
### Fixed
- Handle Akismet submenu even if Jetpack is present, as Jetpack now relies on this package to do so. [#33559]

## [0.2.23] - 2023-09-19
### Changed
- Updated Jetpack submenu sort order so individual features are alpha-sorted. [#32958]

## [0.2.22] - 2023-09-11
### Fixed
- Akismet: update naming to common form [#32908]

## [0.2.21] - 2023-08-23
### Changed
- Updated package dependencies. [#32605]

## [0.2.20] - 2023-04-25
### Fixed
- Avoid errors when used in combination with an older version of the Logo package. [#30136]

## [0.2.19] - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]

## [0.2.18] - 2023-04-04
### Changed
- Menu icon: update to latest version of the Jetpack logo [#29418]

## [0.2.17] - 2023-02-20
### Changed
- Minor internal updates.

## [0.2.16] - 2023-01-25
### Changed
- Minor internal updates.

## [0.2.15] - 2023-01-11
### Changed
- Updated package dependencies.

## [0.2.14] - 2022-12-02
### Changed
- Updated package dependencies. [#27688]

## [0.2.13] - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## [0.2.12] - 2022-09-20
### Changed
- Updated package dependencies.

## [0.2.11] - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## [0.2.10] - 2022-07-12
### Changed
- Updated package dependencies.

## [0.2.9] - 2022-06-21
### Changed
- Renaming master to trunk.

## [0.2.8] - 2022-06-14
### Changed
- Updated package dependencies.

## [0.2.7] - 2022-04-26
### Changed
- Update package.json metadata.

## [0.2.6] - 2022-04-05
### Changed
- Updated package dependencies.

## [0.2.5] - 2022-03-08
### Fixed
- Do not handle Akismet submenu if Jetpack plugin is present

## [0.2.4] - 2022-02-09
### Added
- Support for akismet menu with stand-alone plugins

### Fixed
- Fixes menu order working around a bug in add_submenu_page

## [0.2.3] - 2022-01-25
### Changed
- Updated package dependencies.

## [0.2.2] - 2022-01-18
### Changed
- General: update required node version to v16.13.2

## [0.2.1] - 2022-01-04
### Changed
- Switch to pcov for code coverage.
- Updated package dependencies

## [0.2.0] - 2021-12-14
### Added
- New method to get the top level menu item

## [0.1.1] - 2021-11-17
### Changed
- Set `convertDeprecationsToExceptions` true in PHPUnit config.
- Update PHPUnit configs to include just what needs coverage rather than include everything then try to exclude stuff that doesn't.

## 0.1.0 - 2021-10-13
### Added
- Created the package.

### Changed
- Updated package dependencies.

### Fixed
- Fixing menu visibility issues.

[0.18.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.18.3...0.18.4
[0.18.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.18.2...0.18.3
[0.18.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.18.1...0.18.2
[0.18.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.18.0...0.18.1
[0.18.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.17.2...0.18.0
[0.17.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.17.1...0.17.2
[0.17.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.17.0...0.17.1
[0.17.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.16.0...0.17.0
[0.16.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.15.0...0.16.0
[0.15.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.16...0.15.0
[0.14.16]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.15...0.14.16
[0.14.15]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.14...0.14.15
[0.14.14]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.13...0.14.14
[0.14.13]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.12...0.14.13
[0.14.12]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.11...0.14.12
[0.14.11]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.10...0.14.11
[0.14.10]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.9...0.14.10
[0.14.9]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.8...0.14.9
[0.14.8]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.7...0.14.8
[0.14.7]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.6...0.14.7
[0.14.6]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.5...0.14.6
[0.14.5]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.4...0.14.5
[0.14.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.3...0.14.4
[0.14.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.2...0.14.3
[0.14.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.1...0.14.2
[0.14.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.14.0...0.14.1
[0.14.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.13.0...0.14.0
[0.13.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.12.1...0.13.0
[0.12.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.12.0...0.12.1
[0.12.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.11.4...0.12.0
[0.11.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.11.3...0.11.4
[0.11.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.11.2...0.11.3
[0.11.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.11.1...0.11.2
[0.11.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.11.0...0.11.1
[0.11.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.10.0...0.11.0
[0.10.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.15...0.10.0
[0.9.15]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.14...0.9.15
[0.9.14]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.13...0.9.14
[0.9.13]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.12...0.9.13
[0.9.12]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.11...0.9.12
[0.9.11]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.10...0.9.11
[0.9.10]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.9...0.9.10
[0.9.9]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.8...0.9.9
[0.9.8]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.7...0.9.8
[0.9.7]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.6...0.9.7
[0.9.6]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.5...0.9.6
[0.9.5]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.4...0.9.5
[0.9.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.3...0.9.4
[0.9.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.2...0.9.3
[0.9.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.1...0.9.2
[0.9.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.9.0...0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.9...0.9.0
[0.8.9]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.8...0.8.9
[0.8.8]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.7...0.8.8
[0.8.7]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.6...0.8.7
[0.8.6]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.5...0.8.6
[0.8.5]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.4...0.8.5
[0.8.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.3...0.8.4
[0.8.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.2...0.8.3
[0.8.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.1...0.8.2
[0.8.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.8.0...0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.7.1...0.8.0
[0.7.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.7.0...0.7.1
[0.7.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.6.0...0.7.0
[0.6.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.12...0.6.0
[0.5.12]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.11...0.5.12
[0.5.11]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.10...0.5.11
[0.5.10]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.9...0.5.10
[0.5.9]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.8...0.5.9
[0.5.8]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.7...0.5.8
[0.5.7]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.6...0.5.7
[0.5.6]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.5...0.5.6
[0.5.5]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.4...0.5.5
[0.5.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.3...0.5.4
[0.5.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.2...0.5.3
[0.5.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.1...0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.5.0...0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.4.6...0.5.0
[0.4.6]: https://github.com/Automattic/jetpack-admin-ui/compare/0.4.5...0.4.6
[0.4.5]: https://github.com/Automattic/jetpack-admin-ui/compare/0.4.4...0.4.5
[0.4.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.4.3...0.4.4
[0.4.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.4.2...0.4.3
[0.4.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.4.1...0.4.2
[0.4.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.4.0...0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.3.2...0.4.0
[0.3.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.3.1...0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.3.0...0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.25...0.3.0
[0.2.25]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.24...0.2.25
[0.2.24]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.23...0.2.24
[0.2.23]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.22...0.2.23
[0.2.22]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.21...0.2.22
[0.2.21]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.20...0.2.21
[0.2.20]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.19...0.2.20
[0.2.19]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.18...0.2.19
[0.2.18]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.17...0.2.18
[0.2.17]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.16...0.2.17
[0.2.16]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.15...0.2.16
[0.2.15]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.14...0.2.15
[0.2.14]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.13...0.2.14
[0.2.13]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.12...0.2.13
[0.2.12]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.11...0.2.12
[0.2.11]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.10...0.2.11
[0.2.10]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.9...0.2.10
[0.2.9]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.8...0.2.9
[0.2.8]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.7...0.2.8
[0.2.7]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.6...0.2.7
[0.2.6]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.5...0.2.6
[0.2.5]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.4...0.2.5
[0.2.4]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.3...0.2.4
[0.2.3]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.2...0.2.3
[0.2.2]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.1...0.2.2
[0.2.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.2.0...0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-admin-ui/compare/0.1.1...0.2.0
[0.1.1]: https://github.com/Automattic/jetpack-admin-ui/compare/0.1.0...0.1.1
