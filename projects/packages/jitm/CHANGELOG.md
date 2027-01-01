# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [5.1.19] - 2026-12-28
### Changed
- Internal updates.

## [5.1.18] - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## [5.1.17] - 2026-12-17
### Security
- Harden how messages are rendered in the admin.

## [5.1.16] - 2026-12-16
### Changed
- Update package dependencies. [#55217]

## [5.1.15] - 2026-12-10
### Changed
- Update dependencies.

## [5.1.14] - 2026-12-09
### Fixed
- Require a logged-in user to fetch messages from the REST API.

## [5.1.13] - 2026-12-04
### Changed
- Update dependencies. [#55748]

## [5.1.12] - 2026-12-01
### Changed
- Update package dependencies. [#55595]

## [5.1.11] - 2026-11-23
### Fixed
- Show the JITM for the dashboard the admin shell switches to, rather than for the page that was loaded. [#55075]

## [5.1.10] - 2026-11-16
### Changed
- Update dependencies.

## [5.1.9] - 2026-11-04
### Changed
- Update dependencies. [#54497]
- Update package dependencies. [#54512]

## [5.1.8] - 2026-11-02
### Changed
- Keep per-screen messages on My Jetpack working once it keeps its route in the p query argument. [#54296]
- Update package dependencies. [#53869]

## [5.1.7] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## [5.1.6] - 2026-10-26
### Changed
- Update dependencies.

## [5.1.5] - 2026-10-20
### Changed
- Internal updates.

## [5.1.4] - 2026-10-19
### Changed
- Update package dependencies. [#53004]

## [5.1.3] - 2026-10-14
### Changed
- Update dependencies.

## [5.1.2] - 2026-10-12
### Fixed
- Request messages from the package's own REST route when the Jetpack plugin is not active, instead of first trying a route that does not exist. [#53251]

## [5.1.1] - 2026-10-05
### Changed
- Update package dependencies. [#52999]

## [5.1.0] - 2026-09-28
### Added
- Add a helper that clears admin notices from a screen while keeping Jetpack in-dashboard messages. [#52641]

## [5.0.6] - 2026-09-23
### Changed
- Keep matching Settings messages on the new Jetpack Settings page. [#52589]

## [5.0.5] - 2026-09-18
### Changed
- Update package dependencies. [#52187]

## [5.0.4] - 2026-09-15
### Fixed
- Show JITMs on dashboards that render their notices area after the page loads. [#52204]

## [5.0.3] - 2026-09-14
### Changed
- Internal updates.

## [5.0.2] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [5.0.1] - 2026-09-01
### Fixed
- Load messages from the jetpack/v4 route when wpcom/v3 is unavailable, fixing missing messages and a console error on sites without the Jetpack plugin. [#51733]

## [5.0.0] - 2026-08-26
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [4.3.52] - 2026-08-19
### Changed
- Internal updates.

## [4.3.51] - 2026-08-10
### Changed
- Update dependencies. [#51095]

## [4.3.50] - 2026-07-27
### Changed
- Update package dependencies. [#50751]

## [4.3.49] - 2026-07-22
### Changed
- Update dependencies.

## [4.3.48] - 2026-07-20
### Changed
- Update dependencies. [#50551]
- Update package dependencies. [#50529]

## [4.3.47] - 2026-07-13
### Changed
- Update dependencies.

## [4.3.46] - 2026-07-09
### Changed
- Update dependencies.

## [4.3.45] - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183]

## [4.3.44] - 2026-06-26
### Changed
- Update dependencies.

## [4.3.43] - 2026-06-24
### Changed
- Performance: Defer loading the connection-specific JITM classes until a JITM hook fires, reducing the per-request PHP/opcache footprint. [#49806]

## [4.3.42] - 2026-06-23
### Changed
- Update package dependencies. [#49831]

## [4.3.41] - 2026-06-22
### Changed
- Update dependencies. [#49641]
- Update package dependencies. [#49691]

## [4.3.40] - 2026-06-10
### Changed
- Update package dependencies. [#49273]

## [4.3.39] - 2026-06-08
### Changed
- Internal updates.

## [4.3.38] - 2026-06-05
### Changed
- Update dependencies. [#49354]

## [4.3.37] - 2026-06-01
### Changed
- Exclude additional unneeded files from the Composer package. [#49014]

## [4.3.36] - 2026-05-21
### Changed
- Update package dependencies. [#48405]

## [4.3.35] - 2026-05-19
### Changed
- Internal updates.

## [4.3.34] - 2026-05-14
### Changed
- Update dependencies. [#48778]

## [4.3.33] - 2026-05-11
### Changed
- Update dependencies.

## [4.3.32] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [4.3.31] - 2026-04-20
### Changed
- Update package dependencies. [#48106]

## [4.3.30] - 2026-04-09
### Changed
- Update package dependencies. [#47890]

## [4.3.29] - 2026-04-06
### Changed
- Update dependencies.

## [4.3.28] - 2026-03-30
### Changed
- Update dependencies.

## [4.3.27] - 2026-03-23
### Changed
- Update package dependencies. [#47684]

## [4.3.26] - 2026-03-16
### Changed
- Update dependencies. [#47472]

## [4.3.25] - 2026-03-09
### Changed
- Update package dependencies. [#47496]

## [4.3.24] - 2026-02-26
### Changed
- Update package dependencies. [#47300]

## [4.3.23] - 2026-02-23
### Changed
- Update dependencies.

## [4.3.22] - 2026-02-18
### Changed
- Update package dependencies. [#47173]

## [4.3.21] - 2026-02-16
### Changed
- Update dependencies. [#47109]

## [4.3.20] - 2026-02-10
### Changed
- Update package dependencies. [#47002]

## [4.3.19] - 2026-02-03
### Fixed
- Fixed JITM REST endpoint query string parsing where the first parameter was corrupted. [#46906]

## [4.3.18] - 2026-02-02
### Changed
- Update package dependencies. [#46854]

## [4.3.17] - 2026-01-26
### Changed
- Update dependencies.

## [4.3.16] - 2026-01-19
### Changed
- Update package dependencies. [#46647]

## [4.3.15] - 2026-01-14
### Changed
- Update package dependencies. [#46552]

## [4.3.14] - 2026-01-07
### Changed
- Update package dependencies. [#46456]

## [4.3.13] - 2025-12-22
### Changed
- Update dependencies. [#46381]

## [4.3.12] - 2025-12-11
### Changed
- Update dependencies.

## [4.3.11] - 2025-12-08
### Changed
- Update dependencies.

## [4.3.10] - 2025-12-01
### Changed
- Update package dependencies. [#46143]

## [4.3.9] - 2025-11-17
### Changed
- Update package dependencies. [#45915]

## [4.3.8] - 2025-10-28
### Changed
- Update dependencies.

## [4.3.7] - 2025-10-06
### Changed
- Update dependencies. [#45349]

## [4.3.6] - 2025-09-22
### Changed
- Update dependencies.

## [4.3.5] - 2025-09-19
### Changed
- Update package dependencies. [#45173] [#45229]

## [4.3.4] - 2025-09-08
### Changed
- Update package dependencies. [#45027]

## [4.3.3] - 2025-08-14
### Changed
- Update package dependencies. [#44701]

## [4.3.2] - 2025-08-11
### Changed
- Update package dependencies. [#44677]

## [4.3.1] - 2025-08-04
### Changed
- Update dependencies. [#44583]

## [4.3.0] - 2025-07-23
### Fixed
- Update JITMs to remove jQuery dependency. [#43783]

## [4.2.29] - 2025-07-21
### Changed
- Internal updates.

## [4.2.28] - 2025-07-08
### Changed
- Update dependencies. [#44229]

## [4.2.27] - 2025-07-03
### Changed
- Improve JITM caching and minimize multiple WordPress.com sidebar JITM requests. [#44130]
- Update package dependencies. [#44148]

## [4.2.26] - 2025-06-30
### Fixed
- JITM: Fix ineffective caching due to expired plugin sync transient. [#44117]

## [4.2.25] - 2025-06-23
### Changed
- Update package dependencies. [#44020]

## [4.2.24] - 2025-06-18
### Changed
- Update dependencies.

## [4.2.23] - 2025-06-06
### Changed
- Update nonce url handlers for install and activation. [#43779]

## [4.2.22] - 2025-06-05
### Changed
- Internal updates.

## [4.2.21] - 2025-06-03
### Changed
- Update dependencies.

## [4.2.20] - 2025-06-02
### Changed
- Update dependencies.

## [4.2.19] - 2025-05-26
### Changed
- Update package dependencies. [#43578]

## [4.2.18] - 2025-05-22
### Changed
- Update dependencies.

## [4.2.17] - 2025-05-15
### Changed
- Update package dependencies. [#43398]

## [4.2.16] - 2025-05-12
### Changed
- Update package dependencies. [#43400]

## [4.2.15] - 2025-05-05
### Changed
- Update package dependencies. [#43326]

### Fixed
- Linting: Address final rules in WordPress Stylelint config. [#43296]
- Linting: Do additional stylesheet cleanup. [#43247]

## [4.2.14] - 2025-04-28
### Fixed
- Linting: Fix more Stylelint violations. [#43213]

## [4.2.13] - 2025-04-14
### Fixed
- Linting: Update stylesheets to use WordPress rules for colors. [#42920]

## [4.2.12] - 2025-04-07
### Changed
- Linting: First pass of style coding standards. [#42734]

## [4.2.11] - 2025-04-02
### Changed
- Update package dependencies. [#42809]

## [4.2.10] - 2025-04-01
### Changed
- Update dependencies.

## [4.2.9] - 2025-03-31
### Changed
- Internal updates.

## [4.2.8] - 2025-03-26
### Changed
- Adjust unit tests for the new Offline Mode DB option. [#42630]

## [4.2.7] - 2025-03-24
### Changed
- Allow JITM functionality to be enabled on Simple sites. [#41252]

## [4.2.6] - 2025-03-21
### Changed
- Internal updates.

## [4.2.5] - 2025-03-18
### Changed
- Update dependencies. [#42545]

## [4.2.4] - 2025-03-17
### Changed
- Internal updates.

## [4.2.3] - 2025-03-17
### Changed
- Internal updates.

## [4.2.2] - 2025-03-12
### Changed
- Internal updates.

## [4.2.1] - 2025-03-05
### Changed
- Internal updates.

## [4.2.0] - 2025-03-03
### Changed
- Replace more JITM jQuery Ajax calls with `@wordpress/api-fetch`. [#41990]
- Update package dependencies. [#42163]

## [4.1.1] - 2025-02-24
### Changed
- Refactor handling of JITM-approved screens. [#41748]

## [4.1.0] - 2025-02-17
### Changed
- Update AJAX calls to utilise @wordpress/api-fetch. [#41745]

## [4.0.7] - 2025-02-12
### Fixed
- Fix the query parameter used for JITM query strings. [#41542]

## [4.0.6] - 2025-02-10
### Changed
- Update package dependencies. [#41491]

## [4.0.5] - 2025-02-03
### Changed
- Update package dependencies. [#41286]
- Update the WooCommerce logo in Woo JITMs. [#41322]

## [4.0.4] - 2025-01-20
### Changed
- Updated package dependencies. [#41099]

## [4.0.3] - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

## [4.0.2] - 2024-12-04
### Changed
- Updated package dependencies. [#40363]

## [4.0.1] - 2024-11-25
### Changed
- Updated package dependencies. [#40258] [#40288]

## [4.0.0] - 2024-11-14
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [3.1.29] - 2024-11-11
### Changed
- Updated package dependencies. [#39999]

## [3.1.28] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [3.1.27] - 2024-10-29
### Changed
- Internal updates.

## [3.1.26] - 2024-10-14
### Changed
- Only include `wp-polyfill` as a script dependency when needed. [#39629]

## [3.1.25] - 2024-10-10
### Changed
- Updated package dependencies. [#39707]

## [3.1.24] - 2024-10-07
### Changed
- Updated package dependencies. [#39594]

## [3.1.23] - 2024-09-23
### Changed
- Update dependencies.

## [3.1.22] - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## [3.1.21] - 2024-09-05
### Changed
- Update dependencies.

## [3.1.20] - 2024-09-05
### Changed
- Updated package dependencies. [#39176]

## [3.1.19] - 2024-08-29
### Changed
- Updated package dependencies. [#39111]

## [3.1.18] - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## [3.1.17] - 2024-08-19
### Fixed
- Lossless image optimization for images (should improve performance with no visible changes). [#38750]

## [3.1.16] - 2024-08-15
### Changed
- Updated package dependencies. [#38662]

## [3.1.15] - 2024-08-08
### Fixed
- JITM: Fix background for RTL languages. [#38706]

## [3.1.14] - 2024-07-18
### Changed
- Update margins on jitms in my jetpack [#38283]

## [3.1.13] - 2024-07-03
### Changed
- Updated package dependencies. [#38132]

## [3.1.12] - 2024-06-05
### Changed
- Updated package dependencies. [#37669]

## [3.1.11] - 2024-05-16
### Changed
- Updated package dependencies. [#37379]

## [3.1.10] - 2024-05-06
### Changed
- Updated package dependencies. [#37147]

## [3.1.9] - 2024-04-26
### Changed
- Internal updates.

## [3.1.8] - 2024-04-25
### Changed
- Internal updates.

## [3.1.7] - 2024-04-22
### Changed
- Internal updates.

## [3.1.6] - 2024-04-15
### Changed
- Internal updates.

## [3.1.5] - 2024-04-11
### Changed
- Internal updates.

## [3.1.4] - 2024-04-08
### Changed
- Updated package dependencies. [#36760]

## [3.1.3] - 2024-03-27
### Changed
- Updated package dependencies. [#36585]

## [3.1.2] - 2024-03-25
### Changed
- Update Phan baselines [#36441]

## [3.1.1] - 2024-03-14
### Changed
- Internal updates.

## [3.1.0] - 2024-03-12
### Changed
- Performance: only enqueue the JITM JavaScript on pages where it will be used. [#35997]
- Updated package dependencies. [#36325]

## [3.0.5] - 2024-03-04
### Changed
- Updated package dependencies. [#36095]

## [3.0.4] - 2024-02-13
### Changed
- Updated package dependencies. [#35608]

## [3.0.3] - 2024-02-05
### Changed
- Updated package dependencies. [#35384]

## [3.0.2] - 2024-01-04
### Changed
- Updated package dependencies. [#34815]

## [3.0.1] - 2023-12-03
### Changed
- Updated package dependencies. [#34411]

## [3.0.0] - 2023-11-20
### Changed
- Updated required PHP version to >= 7.0. [#34192]

### Removed
- Removed the Partner package requirement. Relying on the Connection package instead. [#33832]

## [2.5.3] - 2023-11-14
### Changed
- Updated package dependencies. [#34093]

## [2.5.2] - 2023-11-03

## [2.5.1] - 2023-10-19
### Changed
- Updated package dependencies. [#33687]

## [2.5.0] - 2023-10-10
### Added
- JITMs can now redirect to a specific Jetpack settings page. [#32826]

### Changed
- Update color of WooCommerce logo. [#33491]
- Updated package dependencies. [#33428]

## [2.4.0] - 2023-09-28
### Changed
- Moved tracking for JITM buttons into JITM script, added message_path property [#33252]

## [2.3.19] - 2023-09-19

- Minor internal updates.

## [2.3.18] - 2023-09-04
### Changed
- Updated package dependencies. [#32803]

## [2.3.17] - 2023-08-23
### Changed
- Updated package dependencies. [#32605]

## [2.3.16] - 2023-08-21
### Fixed
- Update secondary button styling [#32503]

## [2.3.15] - 2023-08-09
### Changed
- Updated package dependencies. [#32166]

## [2.3.14] - 2023-07-25
### Changed
- Updated package dependencies. [#32040]

## [2.3.13] - 2023-07-17
### Changed
- Generate query string when using the WPCOM API to fetch JITMs [#31809]

## [2.3.12] - 2023-07-11
### Changed
- Updated package dependencies. [#31785]

## [2.3.11] - 2023-07-05
### Changed
- Updated package dependencies. [#31659]

## [2.3.10] - 2023-06-23
### Changed
- Updated package dependencies. [#31468]

## [2.3.9] - 2023-06-06
### Changed
- Updated package dependencies. [#31129]

## [2.3.8] - 2023-05-08
### Added
- JITM: Add jetpack-videopress to JITM refetch on hashchange list [#30465]

## [2.3.7] - 2023-05-02
### Changed
- Updated package dependencies. [#30375]

## [2.3.6] - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]

## [2.3.5] - 2023-04-04
### Added
- Add external link icons in JITM [#29654]

### Changed
- Updated package dependencies. [#29854]

## [2.3.4] - 2023-03-28
### Fixed
- JITM: Fix button overflow when text length is too big [#29749]

## [2.3.3] - 2023-03-27
### Changed
- JITM: Update styles [#29709]

## [2.3.2] - 2023-03-20
### Changed
- Updated package dependencies. [#29471]

## [2.3.1] - 2023-03-08
### Changed
- Updated package dependencies. [#29216]

## [2.3.0] - 2023-02-20
### Changed
- Moving deleting connection owner notice from JITM to Connection package. [#28516]

## [2.2.42] - 2023-02-15
### Changed
- Update to React 18. [#28710]

## [2.2.41] - 2023-02-06
### Fixed
- JITM: minor fix for styles on Safari browser.

## [2.2.40] - 2023-01-30
### Changed
- Updated styles for Just in Time Messages (notices) [#27515]

## [2.2.39] - 2023-01-25
### Changed
- Minor internal updates.

## [2.2.38] - 2023-01-23
### Fixed
- Prevent the activation page from displaying the JP License Activation JITM. [#27959]

## [2.2.37] - 2023-01-11
### Changed
- Updated package dependencies.

## [2.2.36] - 2022-12-27
### Removed
- Remove src/js files from final bundle [#27930]

## [2.2.35] - 2022-12-02
### Changed
- Updated package dependencies. [#27696]

## [2.2.34] - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## [2.2.33] - 2022-11-08
### Changed
- Updated package dependencies. [#27289]

## [2.2.32] - 2022-11-07
### Changed
- Updated package dependencies. [#27278]

## [2.2.31] - 2022-11-01
### Changed
- Updated package dependencies. [#27196]

## [2.2.30] - 2022-10-25
### Changed
- Updated package dependencies. [#26705]

## [2.2.29] - 2022-10-13
### Changed
- Updated package dependencies. [#26791]

## [2.2.28] - 2022-10-05
### Changed
- Updated package dependencies. [#26568]

## [2.2.27] - 2022-09-08
### Changed
- Updated package dependencies.

## [2.2.26] - 2022-08-29
### Changed
- Updated package dependencies.

## [2.2.25] - 2022-08-25
### Changed
- Updated package dependencies. [#25814]

## [2.2.24] - 2022-08-23
### Added
- Add custom styling rules for the JITMs displayed in My Jetpack. [#22452]
- Updated JITM readme. [#25739]

### Changed
- Updated package dependencies. [#25628]

## [2.2.23] - 2022-08-03
### Changed
- Updated package dependencies. [#25300, #25315]

## [2.2.22] - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## [2.2.21] - 2022-07-12
### Changed
- Updated package dependencies.

## [2.2.20] - 2022-06-21
### Changed
- Renaming master to trunk. [#24661]

## [2.2.19] - 2022-06-14
### Changed
- Updated package dependencies. [#24529]

## [2.2.18] - 2022-06-08
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]

## [2.2.17] - 2022-05-18
### Changed
- Updated package dependencies [#24372]

## [2.2.16] - 2022-05-10
### Changed
- Updated package dependencies. [#24302]

## [2.2.15] - 2022-05-04
### Changed
- Remove use of `pnpx` in preparation for pnpm 7.0. [#24210]
- Updated package dependencies. [#24095]

### Deprecated
- Moved the options class into Connection. [#24095]

## [2.2.14] - 2022-04-26
### Changed
- Updated package dependencies.
- Update package.json metadata.

## [2.2.13] - 2022-04-19
### Changed
- PHPCS: Fix `WordPress.Security.ValidatedSanitizedInput`

## [2.2.12] - 2022-04-12
### Changed
- Updated package dependencies.

## [2.2.11] - 2022-04-06
### Changed
- Updated package dependencies

### Removed
- Removed tracking dependency.

## [2.2.10] - 2022-03-29
### Changed
- Updated package dependencies.

## [2.2.9] - 2022-03-23
### Changed
- Updated package dependencies.

## [2.2.8] - 2022-03-02
### Changed
- Updated package dependencies

## [2.2.7] - 2022-02-22
### Changed
- Updated package dependencies.

## [2.2.6] - 2022-02-16
### Changed
- Updated package dependencies.

## [2.2.5] - 2022-02-09
### Changed
- Updated package dependencies.

## [2.2.4] - 2022-02-02
### Changed
- Build: remove unneeded files from production build.
- Update use of old jQuery interfaces

## [2.2.3] - 2022-01-25
### Changed
- Updated package dependencies.

## [2.2.2] - 2022-01-18
### Changed
- General: update required node version to v16.13.2

## [2.2.1] - 2022-01-11
### Changed
- Updated package dependencies.

## [2.2.0] - 2022-01-04
### Changed
- Switch to pcov for code coverage.
- Updated package dependencies.
- Updated package textdomain from `jetpack` to `jetpack-jitm`.

## [2.1.1] - 2021-12-14
### Changed
- Updated package dependencies.

## [2.1.0] - 2021-11-30
### Added
- Add proper JS and CSS builder.
- Adds filters to allow sideloading of the Jetpack Backup plugin through JITMs.
- JITM: Added ability to sideload Jetpack Boost plugin.

### Changed
- Add `output.filename` in Webpack config to override changed default.
- Colors: update Jetpack Primary color to match latest brand book.

### Fixed
- JITM: wrap CTA below text on small viewports

## [2.0.8] - 2021-11-23
### Changed
- Updated package dependencies.

## [2.0.7] - 2021-11-16
### Added
- Use monorepo `validate-es` script to validate Webpack builds.

### Changed
- Updated package dependencies.

## [2.0.6] - 2021-11-09
### Changed
- Update webpack build config.

## [2.0.5] - 2021-11-02
### Changed
- Set `convertDeprecationsToExceptions` true in PHPUnit config.
- Update PHPUnit configs to include just what needs coverage rather than include everything then try to exclude stuff that doesn't.

## [2.0.4] - 2021-10-26
### Changed
- Updated package dependencies.

## [2.0.3] - 2021-10-19
### Changed
- Updated package dependencies.

## [2.0.2] - 2021-10-12
### Changed
- Updated package dependencies

## [2.0.1] - 2021-09-28
### Changed
- Allow Node ^14.17.6 to be used in this project. This shouldn't change the behavior of the code itself.
- Updated package dependencies.

## [2.0.0] - 2021-08-31
### Changed
- Run composer update on test-php command instead of phpunit.
- Tests: update PHPUnit polyfills dependency (yoast/phpunit-polyfills).
- Update annotations versions.
- Updated package dependencies.
- Update to latest webpack, webpack-cli and calypso-build.
- Upgrade to Webpack 5.
- Use Node 16.7.0 in tooling.

### Removed
- Removed IE11 support.

## [1.16.2] - 2021-07-27
### Changed
- Updated package dependencies.

## [1.16.1] - 2021-06-29
### Changed
- Update package dependencies.
- Update node version requirement to 14.16.1
- Update the usage of Redirect lib and passes the unlinked param as a query argument.

## [1.16.0] - 2021-05-25
### Added
- JITM: allow the plugin to set the icon for pre-connection JITMs.
- JITM: move sync updated option hook to the JITM package.

### Changed
- JITM: prevent JITMs from being registered more than once.
- JITM: remove jetpack-constants dependency from composer.json
- JITM: set the default values of the jetpack_just_in_time_msgs and jetpack_just_in_time_msg_cache filters to true.
- JITM: Use an action instead of a property to prevent JITMs from being registered multiple times
- JITM: Use the Device_Detection package to determine if the device is mobile.
- Updated package dependencies
- update jetpack-redirect dependency

## [1.15.1] - 2021-05-03
### Changed
- JITM: Use manager::get_authorization_url to obtain the authorization url in the user deletion notice.

## [1.15.0] - 2021-04-27
### Added
- Move JITM's REST API endpoints into the package

### Changed
- Always display pre-connection JITMs, without the need to set a filter.
- Avoid wrapping text in the main CTA button.
- Bump JITM package version requirement.
- JITM: Update CTA redirect url with unlinked query arg to indicate current user is not connected.
- Update package dependencies.
- Use the a8c-mc-stats package to generate stats.

## [1.14.1] - 2021-03-30
### Added
- Composer alias for dev-master, to improve dependencies

### Changed
- Use is_connected instead of is_active to instantiate Pre/Post_Connection_JITM
- Add a jetpack_pre_connection_jitms filter.
- Update colors to match upcoming WP 5.7 color changes
- Update Node to match latest LTS 12
- Update package dependencies.

### Fixed
- Use `composer update` rather than `install` in scripts, as composer.lock isn't checked in.

## [1.14.0] - 2021-02-23

- Recommendations: Hide JITMs when banner is displaying
- Setup Wizard: Remove setup wizard
- JITM: move jetpack-jitm.js to the JITM package
- CI: Make tests more generic

## [1.13.5] - 2021-02-08

- Update dependencies to latest stable

## [1.13.4] - 2021-01-28

- Update dependencies to latest stable

## [1.13.3] - 2021-01-26

- Update dependencies to latest stable

## [1.13.2] - 2021-01-26

- Update dependencies to latest stable

## [1.13.1] - 2021-01-26

- Add mirror-repo information to all current composer packages
- Monorepo: Reorganize all projects

## [1.13.0] - 2021-01-05

- Update dependency brain/monkey to v2.6.0
- Pin dependencies
- Packages: Update for PHP 8 testing

## [1.12.2] - 2020-12-09

- Update dependencies to latest stable

## [1.12.1] - 2020-11-24

- Version packages for release

## [1.12.0] - 2020-11-24

- Status: Introduce get_site_suffix method
- General: update minimum required version to WordPress 5.5
- Updated PHPCS: Packages and Debugger

## [1.11.2] - 2020-11-05

- Update dependencies to latest stable

## [1.11.1] - 2020-10-29

- Update dependencies to latest stable

## [1.11.0] - 2020-10-27

- JITM: add a Pre_Connection_JITM::generate_admin_url method
- JITM: use is_active from the connection package
- JITM: regenerate assets

## [1.10.4] - 2020-10-14

- Update dependencies to latest stable

## [1.10.3] - 2020-10-09

- Update dependencies to latest stable

## [1.10.2] - 2020-10-06

- Update dependencies to latest stable

## [1.10.1] - 2020-10-01

- Update dependencies to latest stable

## [1.10.0] - 2020-09-29

- Update dependencies to latest stable

## [1.9.1] - 2020-09-09

- Update dependencies to latest stable

## [1.9.0] - 2020-08-26

- Compat: add new Creative Mail compat file
- Packages: Update filenames after #16810
- CI: Try collect js coverage
- Docker: Add package testing shortcut

## [1.8.2] - 2020-08-10

- Update dependencies to latest stable

## [1.8.1] - 2020-08-10

- Update dependencies to latest stable

## [1.8.0] - 2020-07-28

- Core Compat: Site Environment
- Core REST API: Add permission callback to delete_jitm_message endpoint

## [1.7.2] - 2020-07-06

- Update dependencies to latest stable

## [1.7.1] - 2020-07-01

- Update dependencies to latest stable

## [1.7.0] - 2020-06-30

- PHPCS: Clean up the packages
- Hide pre-connection JITM on the posts page when few posts are published
- Jetpack Setup Wizard: Do not show pre-connection JITMs to non admins
- JITM: change 'setup' to 'set up' in pre-connection JITMs
- Pre-connection JITMS: Link to connect-in-place flow
- JITM: add Redirect use statement

## [1.6.5] - 2020-06-01

- Hide pre-connection JITM on the posts page when few posts are published

## [1.6.4] - 2020-06-01

- Update dependencies to latest stable

## [1.6.3] - 2020-05-29

- Jetpack Setup Wizard: Do not show pre-connection JITMs to non admins

## [1.6.2] - 2020-05-29

- JITM: change 'setup' to 'set up' in pre-connection JITMs
- Pre-connection JITMS: Link to connect-in-place flow

## [1.6.1] - 2020-05-28

- JITM: add Redirect use statement

## [1.6.0] - 2020-05-26

- JITM: expand docs and tests to account for pre-connection messages
- Improve responsiveness of JITMs
- JITM: fix the use statements
- Implement pre-connection JITMs
- JITM: Allow JITM on stats pages

## [1.5.1] - 2020-04-30

- JITM: Allow JITM on stats pages

## [1.5.0] - 2020-04-28

- Use jp.com redirect in all links

## [1.4.0] - 2020-03-31

- Update dependencies to latest stable

## [1.3.0] - 2020-03-31

- Use dynamic Jetpack logos on JITMs

## [1.2.0] - 2020-02-25

- JITM: Show ToS update notice

## [1.1.2] - 2020-02-14

- SSO: do not display JITM when not in wp-admin

## [1.1.1] - 2020-01-23

- Moved JITM initialization to plugins_loaded.

## [1.1.0] - 2020-01-07

- Add partner subsidiary id to upgrade URLs.

## [1.0.10] - 2019-11-25

- Connection Owner Deletion Notice: Fix display bug and sanitize…

## [1.0.9] - 2019-11-19

- Don't show JITMs on Gutenberg editor pages (for now)

## [1.0.8] - 2019-11-08

- Packages: Use classmap instead of PSR-4

## [1.0.7] - 2019-11-08

- Remove unused get_emblem method

## [1.0.6] - 2019-10-31

- Inherit 400 weight for button fonts

## [1.0.5] - 2019-10-28

- PHPCS: JITM and Assets packages

## [1.0.4] - 2019-10-24

- Update Jetpack button and card styles to match WordPress 5.3

## [1.0.3] - 2019-10-23

- Use spread operator instead of func_get_args

## [1.0.2] - 2019-10-17

- Change the class in the add_filter() calls to $this. Also fix some

## [1.0.1] - 2019-09-27

- Initial trial of prefer-dist
- JITM: Send the user's role in the request for JITM messages

## 1.0.0 - 2019-09-14

- Update Jetpack to use new JITM package

[5.1.19]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.18...v5.1.19
[5.1.18]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.17...v5.1.18
[5.1.17]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.16...v5.1.17
[5.1.16]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.15...v5.1.16
[5.1.15]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.14...v5.1.15
[5.1.14]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.13...v5.1.14
[5.1.13]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.12...v5.1.13
[5.1.12]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.11...v5.1.12
[5.1.11]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.10...v5.1.11
[5.1.10]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.9...v5.1.10
[5.1.9]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.8...v5.1.9
[5.1.8]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.7...v5.1.8
[5.1.7]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.6...v5.1.7
[5.1.6]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.5...v5.1.6
[5.1.5]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.4...v5.1.5
[5.1.4]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.3...v5.1.4
[5.1.3]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.2...v5.1.3
[5.1.2]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.1...v5.1.2
[5.1.1]: https://github.com/Automattic/jetpack-jitm/compare/v5.1.0...v5.1.1
[5.1.0]: https://github.com/Automattic/jetpack-jitm/compare/v5.0.6...v5.1.0
[5.0.6]: https://github.com/Automattic/jetpack-jitm/compare/v5.0.5...v5.0.6
[5.0.5]: https://github.com/Automattic/jetpack-jitm/compare/v5.0.4...v5.0.5
[5.0.4]: https://github.com/Automattic/jetpack-jitm/compare/v5.0.3...v5.0.4
[5.0.3]: https://github.com/Automattic/jetpack-jitm/compare/v5.0.2...v5.0.3
[5.0.2]: https://github.com/Automattic/jetpack-jitm/compare/v5.0.1...v5.0.2
[5.0.1]: https://github.com/Automattic/jetpack-jitm/compare/v5.0.0...v5.0.1
[5.0.0]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.52...v5.0.0
[4.3.52]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.51...v4.3.52
[4.3.51]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.50...v4.3.51
[4.3.50]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.49...v4.3.50
[4.3.49]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.48...v4.3.49
[4.3.48]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.47...v4.3.48
[4.3.47]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.46...v4.3.47
[4.3.46]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.45...v4.3.46
[4.3.45]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.44...v4.3.45
[4.3.44]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.43...v4.3.44
[4.3.43]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.42...v4.3.43
[4.3.42]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.41...v4.3.42
[4.3.41]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.40...v4.3.41
[4.3.40]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.39...v4.3.40
[4.3.39]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.38...v4.3.39
[4.3.38]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.37...v4.3.38
[4.3.37]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.36...v4.3.37
[4.3.36]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.35...v4.3.36
[4.3.35]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.34...v4.3.35
[4.3.34]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.33...v4.3.34
[4.3.33]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.32...v4.3.33
[4.3.32]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.31...v4.3.32
[4.3.31]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.30...v4.3.31
[4.3.30]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.29...v4.3.30
[4.3.29]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.28...v4.3.29
[4.3.28]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.27...v4.3.28
[4.3.27]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.26...v4.3.27
[4.3.26]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.25...v4.3.26
[4.3.25]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.24...v4.3.25
[4.3.24]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.23...v4.3.24
[4.3.23]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.22...v4.3.23
[4.3.22]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.21...v4.3.22
[4.3.21]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.20...v4.3.21
[4.3.20]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.19...v4.3.20
[4.3.19]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.18...v4.3.19
[4.3.18]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.17...v4.3.18
[4.3.17]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.16...v4.3.17
[4.3.16]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.15...v4.3.16
[4.3.15]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.14...v4.3.15
[4.3.14]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.13...v4.3.14
[4.3.13]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.12...v4.3.13
[4.3.12]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.11...v4.3.12
[4.3.11]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.10...v4.3.11
[4.3.10]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.9...v4.3.10
[4.3.9]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.8...v4.3.9
[4.3.8]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.7...v4.3.8
[4.3.7]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.6...v4.3.7
[4.3.6]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.5...v4.3.6
[4.3.5]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.4...v4.3.5
[4.3.4]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.3...v4.3.4
[4.3.3]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.2...v4.3.3
[4.3.2]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.1...v4.3.2
[4.3.1]: https://github.com/Automattic/jetpack-jitm/compare/v4.3.0...v4.3.1
[4.3.0]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.29...v4.3.0
[4.2.29]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.28...v4.2.29
[4.2.28]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.27...v4.2.28
[4.2.27]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.26...v4.2.27
[4.2.26]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.25...v4.2.26
[4.2.25]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.24...v4.2.25
[4.2.24]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.23...v4.2.24
[4.2.23]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.22...v4.2.23
[4.2.22]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.21...v4.2.22
[4.2.21]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.20...v4.2.21
[4.2.20]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.19...v4.2.20
[4.2.19]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.18...v4.2.19
[4.2.18]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.17...v4.2.18
[4.2.17]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.16...v4.2.17
[4.2.16]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.15...v4.2.16
[4.2.15]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.14...v4.2.15
[4.2.14]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.13...v4.2.14
[4.2.13]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.12...v4.2.13
[4.2.12]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.11...v4.2.12
[4.2.11]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.10...v4.2.11
[4.2.10]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.9...v4.2.10
[4.2.9]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.8...v4.2.9
[4.2.8]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.7...v4.2.8
[4.2.7]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.6...v4.2.7
[4.2.6]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.5...v4.2.6
[4.2.5]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.4...v4.2.5
[4.2.4]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.3...v4.2.4
[4.2.3]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.2...v4.2.3
[4.2.2]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.1...v4.2.2
[4.2.1]: https://github.com/Automattic/jetpack-jitm/compare/v4.2.0...v4.2.1
[4.2.0]: https://github.com/Automattic/jetpack-jitm/compare/v4.1.1...v4.2.0
[4.1.1]: https://github.com/Automattic/jetpack-jitm/compare/v4.1.0...v4.1.1
[4.1.0]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.7...v4.1.0
[4.0.7]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.6...v4.0.7
[4.0.6]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.5...v4.0.6
[4.0.5]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.4...v4.0.5
[4.0.4]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.3...v4.0.4
[4.0.3]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.2...v4.0.3
[4.0.2]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.1...v4.0.2
[4.0.1]: https://github.com/Automattic/jetpack-jitm/compare/v4.0.0...v4.0.1
[4.0.0]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.29...v4.0.0
[3.1.29]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.28...v3.1.29
[3.1.28]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.27...v3.1.28
[3.1.27]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.26...v3.1.27
[3.1.26]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.25...v3.1.26
[3.1.25]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.24...v3.1.25
[3.1.24]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.23...v3.1.24
[3.1.23]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.22...v3.1.23
[3.1.22]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.21...v3.1.22
[3.1.21]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.20...v3.1.21
[3.1.20]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.19...v3.1.20
[3.1.19]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.18...v3.1.19
[3.1.18]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.17...v3.1.18
[3.1.17]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.16...v3.1.17
[3.1.16]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.15...v3.1.16
[3.1.15]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.14...v3.1.15
[3.1.14]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.13...v3.1.14
[3.1.13]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.12...v3.1.13
[3.1.12]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.11...v3.1.12
[3.1.11]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.10...v3.1.11
[3.1.10]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.9...v3.1.10
[3.1.9]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.8...v3.1.9
[3.1.8]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.7...v3.1.8
[3.1.7]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.6...v3.1.7
[3.1.6]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.5...v3.1.6
[3.1.5]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.4...v3.1.5
[3.1.4]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.3...v3.1.4
[3.1.3]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.2...v3.1.3
[3.1.2]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.1...v3.1.2
[3.1.1]: https://github.com/Automattic/jetpack-jitm/compare/v3.1.0...v3.1.1
[3.1.0]: https://github.com/Automattic/jetpack-jitm/compare/v3.0.5...v3.1.0
[3.0.5]: https://github.com/Automattic/jetpack-jitm/compare/v3.0.4...v3.0.5
[3.0.4]: https://github.com/Automattic/jetpack-jitm/compare/v3.0.3...v3.0.4
[3.0.3]: https://github.com/Automattic/jetpack-jitm/compare/v3.0.2...v3.0.3
[3.0.2]: https://github.com/Automattic/jetpack-jitm/compare/v3.0.1...v3.0.2
[3.0.1]: https://github.com/Automattic/jetpack-jitm/compare/v3.0.0...v3.0.1
[3.0.0]: https://github.com/Automattic/jetpack-jitm/compare/v2.5.3...v3.0.0
[2.5.3]: https://github.com/Automattic/jetpack-jitm/compare/v2.5.2...v2.5.3
[2.5.2]: https://github.com/Automattic/jetpack-jitm/compare/v2.5.1...v2.5.2
[2.5.1]: https://github.com/Automattic/jetpack-jitm/compare/v2.5.0...v2.5.1
[2.5.0]: https://github.com/Automattic/jetpack-jitm/compare/v2.4.0...v2.5.0
[2.4.0]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.19...v2.4.0
[2.3.19]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.18...v2.3.19
[2.3.18]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.17...v2.3.18
[2.3.17]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.16...v2.3.17
[2.3.16]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.15...v2.3.16
[2.3.15]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.14...v2.3.15
[2.3.14]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.13...v2.3.14
[2.3.13]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.12...v2.3.13
[2.3.12]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.11...v2.3.12
[2.3.11]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.10...v2.3.11
[2.3.10]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.9...v2.3.10
[2.3.9]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.8...v2.3.9
[2.3.8]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.7...v2.3.8
[2.3.7]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.6...v2.3.7
[2.3.6]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.5...v2.3.6
[2.3.5]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.4...v2.3.5
[2.3.4]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.3...v2.3.4
[2.3.3]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.2...v2.3.3
[2.3.2]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.1...v2.3.2
[2.3.1]: https://github.com/Automattic/jetpack-jitm/compare/v2.3.0...v2.3.1
[2.3.0]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.42...v2.3.0
[2.2.42]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.41...v2.2.42
[2.2.41]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.40...v2.2.41
[2.2.40]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.39...v2.2.40
[2.2.39]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.38...v2.2.39
[2.2.38]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.37...v2.2.38
[2.2.37]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.36...v2.2.37
[2.2.36]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.35...v2.2.36
[2.2.35]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.34...v2.2.35
[2.2.34]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.33...v2.2.34
[2.2.33]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.32...v2.2.33
[2.2.32]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.31...v2.2.32
[2.2.31]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.30...v2.2.31
[2.2.30]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.29...v2.2.30
[2.2.29]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.28...v2.2.29
[2.2.28]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.27...v2.2.28
[2.2.27]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.26...v2.2.27
[2.2.26]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.25...v2.2.26
[2.2.25]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.24...v2.2.25
[2.2.24]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.23...v2.2.24
[2.2.23]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.22...v2.2.23
[2.2.22]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.21...v2.2.22
[2.2.21]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.20...v2.2.21
[2.2.20]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.19...v2.2.20
[2.2.19]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.18...v2.2.19
[2.2.18]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.17...v2.2.18
[2.2.17]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.16...v2.2.17
[2.2.16]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.15...v2.2.16
[2.2.15]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.14...v2.2.15
[2.2.14]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.13...v2.2.14
[2.2.13]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.12...v2.2.13
[2.2.12]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.11...v2.2.12
[2.2.11]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.10...v2.2.11
[2.2.10]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.9...v2.2.10
[2.2.9]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.8...v2.2.9
[2.2.8]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.7...v2.2.8
[2.2.7]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.6...v2.2.7
[2.2.6]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.5...v2.2.6
[2.2.5]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.4...v2.2.5
[2.2.4]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.3...v2.2.4
[2.2.3]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.2...v2.2.3
[2.2.2]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.1...v2.2.2
[2.2.1]: https://github.com/Automattic/jetpack-jitm/compare/v2.2.0...v2.2.1
[2.2.0]: https://github.com/Automattic/jetpack-jitm/compare/v2.1.1...v2.2.0
[2.1.1]: https://github.com/Automattic/jetpack-jitm/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.8...v2.1.0
[2.0.8]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.7...v2.0.8
[2.0.7]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.6...v2.0.7
[2.0.6]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.5...v2.0.6
[2.0.5]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.4...v2.0.5
[2.0.4]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.3...v2.0.4
[2.0.3]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.2...v2.0.3
[2.0.2]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.1...v2.0.2
[2.0.1]: https://github.com/Automattic/jetpack-jitm/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.16.2...v2.0.0
[1.16.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.16.1...v1.16.2
[1.16.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.16.0...v1.16.1
[1.16.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.15.1...v1.16.0
[1.15.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.15.0...v1.15.1
[1.15.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.14.1...v1.15.0
[1.14.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.14.0...v1.14.1
[1.14.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.13.5...v1.14.0
[1.13.5]: https://github.com/Automattic/jetpack-jitm/compare/v1.13.4...v1.13.5
[1.13.4]: https://github.com/Automattic/jetpack-jitm/compare/v1.13.3...v1.13.4
[1.13.3]: https://github.com/Automattic/jetpack-jitm/compare/v1.13.2...v1.13.3
[1.13.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.13.1...v1.13.2
[1.13.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.13.0...v1.13.1
[1.13.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.12.2...v1.13.0
[1.12.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.12.1...v1.12.2
[1.12.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.12.0...v1.12.1
[1.12.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.11.2...v1.12.0
[1.11.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.11.1...v1.11.2
[1.11.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.11.0...v1.11.1
[1.11.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.10.4...v1.11.0
[1.10.4]: https://github.com/Automattic/jetpack-jitm/compare/v1.10.3...v1.10.4
[1.10.3]: https://github.com/Automattic/jetpack-jitm/compare/v1.10.2...v1.10.3
[1.10.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.10.1...v1.10.2
[1.10.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.10.0...v1.10.1
[1.10.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.9.1...v1.10.0
[1.9.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.9.0...v1.9.1
[1.9.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.8.2...v1.9.0
[1.8.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.8.1...v1.8.2
[1.8.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.8.0...v1.8.1
[1.8.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.7.2...v1.8.0
[1.7.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.7.1...v1.7.2
[1.7.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.6.5...v1.7.0
[1.6.5]: https://github.com/Automattic/jetpack-jitm/compare/v1.6.4...v1.6.5
[1.6.4]: https://github.com/Automattic/jetpack-jitm/compare/v1.6.3...v1.6.4
[1.6.3]: https://github.com/Automattic/jetpack-jitm/compare/v1.6.2...v1.6.3
[1.6.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.6.1...v1.6.2
[1.6.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.6.0...v1.6.1
[1.6.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.5.1...v1.6.0
[1.5.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.1.2...v1.2.0
[1.1.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.10...v1.1.0
[1.0.10]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.9...v1.0.10
[1.0.9]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.8...v1.0.9
[1.0.8]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.7...v1.0.8
[1.0.7]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.6...v1.0.7
[1.0.6]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.5...v1.0.6
[1.0.5]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Automattic/jetpack-jitm/compare/v1.0.0...v1.0.1
