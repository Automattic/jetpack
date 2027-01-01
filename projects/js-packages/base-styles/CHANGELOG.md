# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.1.0] - 2026-12-28
### Added
- Add shared widths for admin overview and settings pages. [#56490]

## [2.0.3] - 2026-12-17
### Changed
- Admin page layout: make the scrolling middle's default flex rules zero-specificity, so consumer overrides always win. [#53366]

## [2.0.2] - 2026-12-04
### Fixed
- Admin page layout: Keep the page's scrollbar clear of the window's overlay scrollbar when the admin menu is taller than the window. [#52985]

## [2.0.1] - 2026-11-30
### Fixed
- Center snackbar notices over the content column of wp-build admin pages instead of the whole screen. [#55387]

## [2.0.0] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

### Removed
- Remove the `gutenberg-base-styles` export. Load the `@wordpress/base-styles` modules you need directly instead. [#54406]

### Fixed
- Admin page layout: Keep the inspector at full width beside the page. [#54296]

## [1.2.20] - 2026-10-28
### Changed
- Internal updates.

## [1.2.19] - 2026-10-20
### Changed
- Internal updates.

## [1.2.18] - 2026-10-15
### Changed
- Update package dependencies. [#53004]

## [1.2.17] - 2026-10-12
### Added
- Admin page layout: Add a header mixin that keeps the page header the same height on every screen and centers the logo. [#53435]

### Fixed
- Admin page layout: let consumers override the scrolling middle's children again, which the JITM slot exclusion had out-ranked. [#53365]

## [1.2.16] - 2026-10-05
### Added
- Add missing Jetpack palette CSS custom properties from ThemeProvider. [#50108]

## [1.2.15] - 2026-09-28
### Fixed
- Adjust the page header's bottom border and padding on dashboards with a tabs strip. [#52641]
- Keep the Jetpack in-dashboard message slot out of the scrollable page middle. [#52641]

## [1.2.14] - 2026-09-21
### Fixed
- Admin page layout: Clip the wp-build stage so content outside the scrolling area cannot add a second scrollbar. [#52507]

## [1.2.13] - 2026-09-18
### Changed
- Update package dependencies. [#52187]

### Fixed
- Admin pages: Keep the footer at the bottom when page content includes a preview stage. [#52489]

## [1.2.12] - 2026-09-09
### Fixed
- Admin page layout: Stop the flex chain at the boot stage again, so a dashboard's sidebar panel keeps its side-by-side layout on boot 0.21 and later. [#52096]

## [1.2.11] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

### Fixed
- Admin page layout: Fix admin screens overlapping the admin menu in right-to-left languages. [#51963]

## [1.2.10] - 2026-07-20
### Changed
- Update package dependencies. [#50529]

## [1.2.9] - 2026-07-09
### Changed
- Update WPDS design tokens to the @wordpress/theme 0.16/0.17 names (see https://github.com/WordPress/gutenberg/blob/trunk/packages/theme/CHANGELOG.md#0160-2026-06-24 ). [#49272]

## [1.2.8] - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183]

## [1.2.7] - 2026-06-22
### Changed
- Update package dependencies. [#49691]

## [1.2.6] - 2026-06-09
### Changed
- Update package dependencies. [#49273]

## [1.2.5] - 2026-06-01
### Fixed
- Stop the admin-page-layout flex chain at the boot stage so a @wordpress/boot dashboard's inspector renders beside the page instead of below it. [#49199]

## [1.2.4] - 2026-05-21
### Changed
- Update package dependencies. [#48405]

### Fixed
- Base styles: Update admin-page-layout mixin's header selector from `> header` to `> :first-child` so it keeps matching after @wordpress/admin-ui 2.1 changed the page header element from `<header>` to `<div>`. [#49006]

## [1.2.3] - 2026-05-19
### Changed
- Admin page tabs: Add a minimal-tabs modifier and restore the intended tab font size in WP Admin. [#48908]

## [1.2.2] - 2026-05-14
### Added
- admin-page-layout: add `jetpack-admin-page-layout-wp-build` mixin that layers defensive resets for wp-admin's `ul li { margin-bottom }` and `a { text-decoration: underline }` defaults onto the shared chrome, so wp-build dashboards rendering admin-ui `<Breadcrumbs>` don't inherit those globals. Non-wp-build dashboards continue using `jetpack-admin-page-layout` and stay untouched. [#48682]

### Changed
- Admin page mixin: move the tabs-strip horizontal padding from the tab buttons onto the `.jp-admin-page-tabs` wrapper, so we no longer override the @wordpress/ui tab button's own padding. [#48706]

## [1.2.1] - 2026-05-11
### Changed
- Admin Page Layout: Explicitly set `overflow: visible` on `.jp-admin-page` so consumers can't accidentally turn the AdminPage root into a scroll container. [#48578]

### Fixed
- Admin Page Layout: Restore page-layout selectors after admin-ui 2.0.0 moved its `.admin-ui-page*` classes to CSS Modules. [#48410]

## [1.2.0] - 2026-05-04
### Added
- admin-page-layout mixin: Use style hooks for `@wordpress/ui` Tabs hosted in an AdminPage (sticky `.jp-admin-page-tabs` wrapper, inline-padding alignment for tab buttons, header bottom-border/padding suppression when tabs are present). [#48277]

### Changed
- admin-page-layout mixin: extend the flex chain into AdminPage's outer Container/Col so DataViews-style consumers can fill their bounded slot and let their own internal scroll handle the table body. [#48244]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [1.1.0] - 2026-04-20
### Added
- Add admin-page-layout mixin, a shared SCSS mixin that standardizes Jetpack wp-admin pages with a viewport-pinned content column (pinned header, scrolling middle, pinned footer). Consumed as `@use "@automattic/jetpack-base-styles/admin-page-layout"`. [#48109]

### Changed
- Remove unused `--jp-highlight` CSS variable. [#47317]
- Update package dependencies. [#48106]

### Fixed
- admin-page-layout: Honor WordPress.com nav unification's 272px sidebar width at expanded viewports so the content column aligns with the visible sidebar instead of leaving a 112px gap. [#48182]
- Hide `#screen-meta-links` inside the jetpack-admin-page-layout mixin so the WP Admin Screen Options/Help wrapper stops reserving a 20px slot at the top of the content column. [#48195]

## [1.0.21] - 2026-04-09
### Changed
- Update package dependencies. [#47890]

## [1.0.20] - 2026-03-23
### Changed
- Update package dependencies. [#47684]

## [1.0.19] - 2026-03-16
### Changed
- Update dependencies. [#47472]

## [1.0.18] - 2026-02-26
### Changed
- Set `exports` in package.json. [#47283]
- Update package dependencies. [#47300]

## [1.0.17] - 2026-02-18
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. [#47149]

## [1.0.16] - 2026-02-16
### Fixed
- Compatibility: Clean up deprecated CSS. [#47067]

## [1.0.15] - 2026-02-02
### Changed
- Update package dependencies. [#46854]

## [1.0.14] - 2026-01-19
### Changed
- Update package dependencies. [#46647]

## [1.0.13] - 2026-01-07
### Changed
- Update package dependencies. [#46456]

## [1.0.12] - 2025-12-01
### Changed
- Update package dependencies. [#46143]

## [1.0.11] - 2025-11-17
### Changed
- Update package dependencies. [#45915]

## [1.0.10] - 2025-09-19
### Changed
- Update package dependencies. [#45229]

## [1.0.9] - 2025-09-08
### Changed
- Update package dependencies. [#45027]

## [1.0.8] - 2025-08-13
### Changed
- Update package dependencies. [#44701]

## [1.0.7] - 2025-08-11
### Changed
- Update package dependencies. [#44677]

## [1.0.6] - 2025-07-23
### Changed
- Internal updates.

## [1.0.5] - 2025-07-21
### Changed
- Internal updates.

## [1.0.4] - 2025-07-10
### Changed
- Internal updates.

## [1.0.3] - 2025-07-03
### Changed
- Update package dependencies. [#44148]

## [1.0.2] - 2025-07-01
### Changed
- Internal updates.

## [1.0.1] - 2025-06-23
### Changed
- Update package dependencies. [#44020]

## [1.0.0] - 2025-06-03
### Changed
- Internal updates.

## [0.8.0] - 2025-06-02
### Changed
- sass: Convert `@automattic/jetpack-base-styles/gutenberg-base-styles` to modules format. [#43607]
- Update README for Sass modules. [#43670]

## [0.7.5] - 2025-05-26
### Changed
- Update package dependencies. [#43578]

## [0.7.4] - 2025-05-12
### Changed
- Update package dependencies. [#43400]

## [0.7.3] - 2025-05-05
### Changed
- Update package dependencies. [#43326]

## [0.7.2] - 2025-04-28
### Fixed
- Linting: Fix more Stylelint violations. [#43213]

## [0.7.1] - 2025-04-14
### Fixed
- Linting: Update stylesheets to use WordPress rules for fonts and colors. [#42920] [#42928]
- Linting: Clean up various Stylelint violations. [#43010]
- Linting: Format SCSS imports consistently. [#43018]
- Linting: Use double colon notation for pseudo-element selectors. [#43019]

## [0.7.0] - 2025-04-07
### Added
- Add new `--jp-green-mint` color. [#42910]

### Changed
- Code: First pass of style coding standards. [#42734]

## [0.6.45] - 2025-04-01
### Changed
- Update package dependencies. [#42809]

## [0.6.44] - 2025-03-03
### Changed
- Update package dependencies. [#42163]

## [0.6.43] - 2025-02-24
### Changed
- Update dependencies.

## [0.6.42] - 2025-02-05
### Changed
- Updated package dependencies. [#41491]

## [0.6.41] - 2025-01-23
### Changed
- Internal updates.

## [0.6.40] - 2025-01-20
### Changed
- Updated package dependencies. [#41099]

## [0.6.39] - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

## [0.6.38] - 2024-12-04
### Changed
- Updated package dependencies. [#40363]

## [0.6.37] - 2024-11-25
### Changed
- Updated package dependencies. [#40288]

## [0.6.36] - 2024-11-14
### Changed
- Update dependencies.

## [0.6.35] - 2024-11-11
### Changed
- Updated package dependencies. [#39999]

## [0.6.34] - 2024-10-10
### Changed
- Updated package dependencies.

## [0.6.33] - 2024-10-07
### Changed
- Updated package dependencies. [#39594]

## [0.6.32] - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## [0.6.31] - 2024-09-05
### Changed
- Updated package dependencies. [#39176]

## [0.6.30] - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## [0.6.29] - 2024-08-15
### Changed
- Updated package dependencies. [#38662]

## [0.6.28] - 2024-07-03
### Changed
- Updated package dependencies. [#38132]

## [0.6.27] - 2024-06-17
### Added
- Add color variable [#37802]

## [0.6.26] - 2024-06-05
### Changed
- Updated package dependencies. [#37669]

## [0.6.25] - 2024-05-16
### Changed
- Updated package dependencies. [#37379]

## [0.6.24] - 2024-05-06
### Changed
- Updated package dependencies. [#37147]

## [0.6.23] - 2024-04-25
### Changed
- Base Styles: Reduce specificity of the body selector. [#37043]

## [0.6.22] - 2024-04-11
### Removed
- Removed automattic brand colors. [#36747]

## [0.6.21] - 2024-04-08
### Added
- Added color variables for Automattic branding [#36664]

### Changed
- Updated package dependencies. [#36760]

## [0.6.20] - 2024-03-27
### Changed
- Updated package dependencies. [#36585]

## [0.6.19] - 2024-03-12
### Changed
- Updated package dependencies. [#36325]

## [0.6.18] - 2024-03-04
### Changed
- Updated package dependencies. [#36095]

## [0.6.17] - 2024-02-13
### Changed
- Updated package dependencies. [#35608]

## [0.6.16] - 2024-02-05
### Changed
- Updated package dependencies. [#35384]

## [0.6.15] - 2024-01-04
### Changed
- Updated package dependencies. [#34815]

## [0.6.14] - 2023-12-03
### Changed
- Updated package dependencies. [#34411]

## [0.6.13] - 2023-11-20

## [0.6.12] - 2023-11-14
### Changed
- Updated package dependencies. [#34093]

## [0.6.11] - 2023-10-19
### Changed
- Updated package dependencies. [#33687]

## [0.6.10] - 2023-10-10
### Changed
- Updated package dependencies. [#33428]

## [0.6.9] - 2023-09-11
### Changed
- Bump pkgs version [#32825]

## [0.6.8] - 2023-09-04
### Changed
- Updated package dependencies. [#32803]

## [0.6.7] - 2023-09-01
### Removed
- Remove unnecessary files from mirror repo and published package. [#32674]

## [0.6.6] - 2023-08-23
### Changed
- Updated package dependencies. [#32605]

## [0.6.5] - 2023-08-09
### Changed
- Updated package dependencies. [#32166]

## [0.6.4] - 2023-07-24

## [0.6.3] - 2023-07-11
### Changed
- Updated package dependencies. [#31785]

## [0.6.2] - 2023-07-05
### Changed
- Updated package dependencies. [#31659]
- Update storybook mdx to use `@storybook/blocks` directly rather than `@storybook/addon-docs`. [#31607]

## [0.6.1] - 2023-06-21
### Changed
- Updated package dependencies. [#31468]

## [0.6.0] - 2023-06-06
### Changed
- Update connection module to have an RNA option that updates the design [#31201]
- Updated package dependencies. [#31129]

## [0.5.1] - 2023-05-29
### Added
- Added the jp-highlight colour for use with the social previews [#31023]

## [0.5.0] - 2023-05-18
### Added
- Add root variable for boost score bar [#30037]

## [0.4.4] - 2023-05-02
### Changed
- Updated package dependencies. [#30375]

## [0.4.3] - 2023-04-04
### Changed
- Updated package dependencies. [#29854]

## [0.4.2] - 2023-03-29
### Changed
- Minor internal updates.

## [0.4.1] - 2023-03-28
### Changed
- Minor internal updates.

## [0.4.0] - 2023-03-27
### Changed
- Add new vars [#29644]
- Modularized root variable declaration out of main style file [#29600]

## [0.3.20] - 2023-03-08
### Changed
- Updated package dependencies. [#29216]

## [0.3.19] - 2023-02-15
### Changed
- Update to React 18. [#28710]

## [0.3.18] - 2023-01-25
### Changed
- Minor internal updates.

## [0.3.17] - 2022-12-27
### Fixed
- Base styles: Removed box-sizing which caused a style issue in the customizer-themes dashboard. [#28024]

## [0.3.16] - 2022-12-02
### Changed
- Updated package dependencies. [#27696]

## [0.3.15] - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## [0.3.14] - 2022-11-08
### Changed
- Updated package dependencies. [#27289]

## [0.3.13] - 2022-11-01
### Changed
- Updated package dependencies.

## [0.3.12] - 2022-10-13
### Changed
- Updated package dependencies. [#26791]

## [0.3.11] - 2022-10-05
### Changed
- Updated package dependencies. [#26568]

## [0.3.10] - 2022-09-13
### Changed
- Updated package dependencies. [#26072]

## [0.3.9] - 2022-08-23
### Changed
- Updated package dependencies. [#25338]

## [0.3.8] - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## [0.3.7] - 2022-07-12
### Changed
- Updated package dependencies.

## [0.3.6] - 2022-07-06
### Changed
- Updated package dependencies. [#24923]

## [0.3.5] - 2022-06-14

## [0.3.4] - 2022-05-30
### Changed
- Updated package dependencies

## [0.3.3] - 2022-05-18
### Changed
- Changed the @wordpress/base-style imports to be compatible with Rollup [#23795]

## [0.3.2] - 2022-05-04
### Changed
- Updated package dependencies [#24198]

## [0.3.1] - 2022-04-26
### Changed
- Updated package dependencies.
- Update package.json metadata.

## [0.3.0] - 2022-04-19
### Added
- Moved gutenberg-base-styles.scss file to js-packages/base-styles and updated its imports in the Jetpack plugin directory

## [0.2.0] - 2022-04-12
### Added
- Add Yellow 10 to base colors.

## [0.1.11] - 2022-04-05
### Changed
- Updated package dependencies

## [0.1.10] - 2022-03-08
### Added
- Added color variables

## [0.1.9] - 2022-03-02
### Changed
- Updated package dependencies

## [0.1.8] - 2022-02-09
### Changed
- Updated package dependencies

## [0.1.7] - 2022-01-25
### Changed
- Updated package dependencies.

## [0.1.6] - 2022-01-18
### Changed
- General: update required node version to v16.13.2

## [0.1.5] - 2022-01-17
### Changed
- Package management: make package public so it can be published to npm.

## [0.1.4] - 2022-01-11
### Removed
- Remove use of deprecated `~` in sass-loader imports.

### Fixed
- Fixed wrong color definition for --jp-gray-80

## [0.1.3] - 2022-01-04
### Changed
- Updated package dependencies

## [0.1.2] - 2021-12-14
### Fixed
- Linting.

## [0.1.1] - 2021-12-07
### Changed
- Updated package dependencies

## 0.1.0 - 2021-11-23
### Added
- Add base styles package
- Example story with a button

### Changed
- Allow Node ^14.17.6 to be used in this project. This shouldn't change the behavior of the code itself.
- Move repeated RNA styles to base styles.
- Tests: update PHPUnit polyfills dependency (yoast/phpunit-polyfills).
- Updated package dependencies.
- Use Node 16.7.0 in tooling. This shouldn't change the behavior of the code itself.

[2.1.0]: https://github.com/Automattic/jetpack-base-styles/compare/2.0.3...2.1.0
[2.0.3]: https://github.com/Automattic/jetpack-base-styles/compare/2.0.2...2.0.3
[2.0.2]: https://github.com/Automattic/jetpack-base-styles/compare/2.0.1...2.0.2
[2.0.1]: https://github.com/Automattic/jetpack-base-styles/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.20...2.0.0
[1.2.20]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.19...1.2.20
[1.2.19]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.18...1.2.19
[1.2.18]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.17...1.2.18
[1.2.17]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.16...1.2.17
[1.2.16]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.15...1.2.16
[1.2.15]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.14...1.2.15
[1.2.14]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.13...1.2.14
[1.2.13]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.12...1.2.13
[1.2.12]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.11...1.2.12
[1.2.11]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.10...1.2.11
[1.2.10]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.9...1.2.10
[1.2.9]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.8...1.2.9
[1.2.8]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.7...1.2.8
[1.2.7]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.6...1.2.7
[1.2.6]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.5...1.2.6
[1.2.5]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.4...1.2.5
[1.2.4]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.3...1.2.4
[1.2.3]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.2...1.2.3
[1.2.2]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.1...1.2.2
[1.2.1]: https://github.com/Automattic/jetpack-base-styles/compare/1.2.0...1.2.1
[1.2.0]: https://github.com/Automattic/jetpack-base-styles/compare/1.1.0...1.2.0
[1.1.0]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.21...1.1.0
[1.0.21]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.20...1.0.21
[1.0.20]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.19...1.0.20
[1.0.19]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.18...1.0.19
[1.0.18]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.17...1.0.18
[1.0.17]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.16...1.0.17
[1.0.16]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.15...1.0.16
[1.0.15]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.14...1.0.15
[1.0.14]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.13...1.0.14
[1.0.13]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.12...1.0.13
[1.0.12]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.11...1.0.12
[1.0.11]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.10...1.0.11
[1.0.10]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.9...1.0.10
[1.0.9]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.8...1.0.9
[1.0.8]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.7...1.0.8
[1.0.7]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.6...1.0.7
[1.0.6]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.5...1.0.6
[1.0.5]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.4...1.0.5
[1.0.4]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.3...1.0.4
[1.0.3]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.2...1.0.3
[1.0.2]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/Automattic/jetpack-base-styles/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.8.0...1.0.0
[0.8.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.7.5...0.8.0
[0.7.5]: https://github.com/Automattic/jetpack-base-styles/compare/0.7.4...0.7.5
[0.7.4]: https://github.com/Automattic/jetpack-base-styles/compare/0.7.3...0.7.4
[0.7.3]: https://github.com/Automattic/jetpack-base-styles/compare/0.7.2...0.7.3
[0.7.2]: https://github.com/Automattic/jetpack-base-styles/compare/0.7.1...0.7.2
[0.7.1]: https://github.com/Automattic/jetpack-base-styles/compare/0.7.0...0.7.1
[0.7.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.45...0.7.0
[0.6.45]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.44...0.6.45
[0.6.44]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.43...0.6.44
[0.6.43]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.42...0.6.43
[0.6.42]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.41...0.6.42
[0.6.41]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.40...0.6.41
[0.6.40]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.39...0.6.40
[0.6.39]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.38...0.6.39
[0.6.38]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.37...0.6.38
[0.6.37]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.36...0.6.37
[0.6.36]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.35...0.6.36
[0.6.35]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.34...0.6.35
[0.6.34]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.33...0.6.34
[0.6.33]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.32...0.6.33
[0.6.32]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.31...0.6.32
[0.6.31]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.30...0.6.31
[0.6.30]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.29...0.6.30
[0.6.29]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.28...0.6.29
[0.6.28]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.27...0.6.28
[0.6.27]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.26...0.6.27
[0.6.26]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.25...0.6.26
[0.6.25]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.24...0.6.25
[0.6.24]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.23...0.6.24
[0.6.23]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.22...0.6.23
[0.6.22]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.21...0.6.22
[0.6.21]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.20...0.6.21
[0.6.20]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.19...0.6.20
[0.6.19]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.18...0.6.19
[0.6.18]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.17...0.6.18
[0.6.17]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.16...0.6.17
[0.6.16]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.15...0.6.16
[0.6.15]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.14...0.6.15
[0.6.14]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.13...0.6.14
[0.6.13]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.12...0.6.13
[0.6.12]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.11...0.6.12
[0.6.11]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.10...0.6.11
[0.6.10]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.9...0.6.10
[0.6.9]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.8...0.6.9
[0.6.8]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.7...0.6.8
[0.6.7]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.6...0.6.7
[0.6.6]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.5...0.6.6
[0.6.5]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.4...0.6.5
[0.6.4]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.3...0.6.4
[0.6.3]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.2...0.6.3
[0.6.2]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.1...0.6.2
[0.6.1]: https://github.com/Automattic/jetpack-base-styles/compare/0.6.0...0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.5.1...0.6.0
[0.5.1]: https://github.com/Automattic/jetpack-base-styles/compare/0.5.0...0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.4.4...0.5.0
[0.4.4]: https://github.com/Automattic/jetpack-base-styles/compare/0.4.3...0.4.4
[0.4.3]: https://github.com/Automattic/jetpack-base-styles/compare/0.4.2...0.4.3
[0.4.2]: https://github.com/Automattic/jetpack-base-styles/compare/0.4.1...0.4.2
[0.4.1]: https://github.com/Automattic/jetpack-base-styles/compare/0.4.0...0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.20...0.4.0
[0.3.20]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.19...0.3.20
[0.3.19]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.18...0.3.19
[0.3.18]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.17...0.3.18
[0.3.17]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.16...0.3.17
[0.3.16]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.15...0.3.16
[0.3.15]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.14...0.3.15
[0.3.14]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.13...0.3.14
[0.3.13]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.12...0.3.13
[0.3.12]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.11...0.3.12
[0.3.11]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.10...0.3.11
[0.3.10]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.9...0.3.10
[0.3.9]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.8...0.3.9
[0.3.8]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.7...0.3.8
[0.3.7]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.6...0.3.7
[0.3.6]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.5...0.3.6
[0.3.5]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.4...0.3.5
[0.3.4]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.3...0.3.4
[0.3.3]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.2...0.3.3
[0.3.2]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.1...0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-base-styles/compare/0.3.0...0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.2.0...0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.11...0.2.0
[0.1.11]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.10...0.1.11
[0.1.10]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.9...0.1.10
[0.1.9]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.8...0.1.9
[0.1.8]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.7...0.1.8
[0.1.7]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.6...0.1.7
[0.1.6]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.5...0.1.6
[0.1.5]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.4...0.1.5
[0.1.4]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.3...0.1.4
[0.1.3]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.2...0.1.3
[0.1.2]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.1...0.1.2
[0.1.1]: https://github.com/Automattic/jetpack-base-styles/compare/0.1.0...0.1.1
