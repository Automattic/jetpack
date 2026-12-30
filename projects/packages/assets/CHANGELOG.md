# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [5.0.28] - 2026-12-28
### Changed
- Internal updates.

## [5.0.27] - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## [5.0.26] - 2026-12-16
### Changed
- Update package dependencies. [#55217]

## [5.0.25] - 2026-12-10
### Changed
- Update dependencies.

## [5.0.24] - 2026-12-07
### Changed
- Update dependencies.

## [5.0.23] - 2026-12-04
### Changed
- Update dependencies. [#55748]

## [5.0.22] - 2026-12-01
### Changed
- Update package dependencies. [#55595]

## [5.0.21] - 2026-11-23
### Changed
- Update dependencies.

## [5.0.20] - 2026-11-16
### Fixed
- I18n loader: Replace the md5-es dependency with md5, which hashes non-ASCII script paths as UTF-8 like WordPress does. [#54934]

## [5.0.19] - 2026-11-04
### Changed
- Update package dependencies. [#54512]

## [5.0.18] - 2026-11-03
### Changed
- Update dependencies.

## [5.0.17] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [5.0.16] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## [5.0.15] - 2026-10-26
### Changed
- Internal updates.

## [5.0.14] - 2026-10-20
### Changed
- Internal updates.

## [5.0.13] - 2026-10-19
### Changed
- Update package dependencies. [#53806]

## [5.0.12] - 2026-10-15
### Changed
- Update package dependencies. [#53004]

## [5.0.11] - 2026-10-14
### Changed
- Update dependencies.

## [5.0.10] - 2026-10-12
### Changed
- Update dependencies.

## [5.0.9] - 2026-10-06
### Changed
- Update dependencies.

## [5.0.8] - 2026-10-05
### Changed
- Update package dependencies. [#52999]

## [5.0.7] - 2026-09-28
### Changed
- Update dependencies.

## [5.0.6] - 2026-09-23
### Changed
- Update dependencies.

## [5.0.5] - 2026-09-18
### Changed
- Update package dependencies. [#52187]

### Fixed
- Register the shared data stores when an older copy of the package bootstraps first, so dependent admin scripts are no longer dropped. [#52362]

## [5.0.4] - 2026-09-15
### Changed
- Update package dependencies. [#52297]

## [5.0.3] - 2026-09-14
### Changed
- Update dependencies.

## [5.0.2] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [5.0.1] - 2026-09-01
### Changed
- Update dependencies.

## [5.0.0] - 2026-08-26
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [4.4.11] - 2026-08-19
### Changed
- Update package dependencies. [#51399]

## [4.4.10] - 2026-08-06
### Fixed
- Script Data: Decode HTML entities in the shared site title to avoid consumers seeing the encoded entities. [#50991]

## [4.4.9] - 2026-07-31
### Fixed
- Don't honor a textdomain self-alias: aliasing a domain to itself made the gettext filter recurse infinitely on any untranslated string in that domain. The package's path is still recorded, since JavaScript translation files are located by it whether or not the domain is aliased.

## [4.4.8] - 2026-07-27
### Changed
- Update package dependencies. [#50751]

## [4.4.7] - 2026-07-22
### Changed
- Update dependencies.

## [4.4.6] - 2026-07-20
### Changed
- Update dependencies. [#50551]
- Update package dependencies. [#50529]

## [4.4.5] - 2026-07-13
### Changed
- Update dependencies.

## [4.4.4] - 2026-07-09
### Changed
- Update dependencies.

## [4.4.3] - 2026-07-06
### Added
- Expose the current user's `edit_others_posts` capability in the localized script data. [#50162]

### Changed
- Update package dependencies. [#50097] [#50183]

## [4.4.2] - 2026-06-26
### Changed
- Update dependencies.

## [4.4.1] - 2026-06-23
### Changed
- Update package dependencies. [#49831]

## [4.4.0] - 2026-06-22
### Added
- Register the `jetpack-shared-stores` asset bundle so dependent scripts can declare it as a dependency. [#49494]

### Changed
- Update package dependencies. [#49691]

## [4.3.44] - 2026-06-15
### Changed
- Update dependencies.

## [4.3.43] - 2026-06-10
### Changed
- Update package dependencies. [#49492]

## [4.3.42] - 2026-06-09
### Changed
- Update package dependencies. [#49273]

## [4.3.41] - 2026-06-08
### Changed
- Internal updates.

## [4.3.40] - 2026-06-03
### Changed
- Internal updates.

## [4.3.39] - 2026-06-02
### Changed
- Update dependencies.

## [4.3.38] - 2026-05-21
### Changed
- Update package dependencies. [#48405] [#49012]

## [4.3.37] - 2026-05-19
### Changed
- Internal updates.

## [4.3.36] - 2026-05-13
### Changed
- Update dependencies.

## [4.3.35] - 2026-05-11
### Changed
- Update dependencies.

## [4.3.34] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [4.3.33] - 2026-04-20
### Changed
- Update package dependencies. [#48106]

## [4.3.32] - 2026-04-09
### Changed
- Update package dependencies. [#47890]

## [4.3.31] - 2026-04-06
### Changed
- Update dependencies.

## [4.3.30] - 2026-03-30
### Changed
- Update package dependencies. [#47799]

## [4.3.29] - 2026-03-23
### Changed
- Update package dependencies. [#47684]

## [4.3.28] - 2026-03-16
### Changed
- Update dependencies. [#47472]

## [4.3.27] - 2026-03-09
### Changed
- Update dependencies.

## [4.3.26] - 2026-02-26
### Changed
- Update package dependencies. [#47300]

## [4.3.25] - 2026-02-18
### Changed
- Update package dependencies. [#47173]

## [4.3.24] - 2026-02-16
### Changed
- Internal updates.

## [4.3.23] - 2026-02-10
### Changed
- Update package dependencies. [#47002]

## [4.3.22] - 2026-02-02
### Changed
- Update package dependencies. [#46836] [#46854]

## [4.3.21] - 2026-01-26
### Changed
- Update dependencies.

## [4.3.20] - 2026-01-19
### Changed
- Update package dependencies. [#46647]

## [4.3.19] - 2026-01-07
### Changed
- Update package dependencies. [#46456]

## [4.3.18] - 2025-12-22
### Changed
- Internal updates.

## [4.3.17] - 2025-12-15
### Changed
- Internal updates.

## [4.3.16] - 2025-12-11
### Changed
- Update dependencies.

## [4.3.15] - 2025-12-08
### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]

## [4.3.14] - 2025-12-01
### Changed
- Update package dependencies. [#46143]

## [4.3.13] - 2025-11-17
### Changed
- Update package dependencies. [#45915] [#45958]

## [4.3.12] - 2025-11-10
### Changed
- Tests: Ensure PHP 8.5 compatibility. [#45769]
- Update package dependencies. [#45756]

### Fixed
- Tests: Improve compatibility with PHP 8.5. [#45771]

## [4.3.11] - 2025-10-28
### Changed
- Update dependencies.

## [4.3.10] - 2025-10-02
### Changed
- Update dependencies.

## [4.3.9] - 2025-09-22
### Changed
- Update dependencies.

## [4.3.8] - 2025-09-19
### Changed
- Update package dependencies. [#45173] [#45229]

## [4.3.7] - 2025-09-15
### Changed
- Internal updates.

## [4.3.6] - 2025-09-08
### Changed
- Update package dependencies. [#45027]

## [4.3.5] - 2025-08-18
### Changed
- Update dependencies.

## [4.3.4] - 2025-08-13
### Changed
- Update package dependencies. [#44701] [#44725]

## [4.3.3] - 2025-08-11
### Changed
- Update package dependencies. [#44677]

## [4.3.2] - 2025-08-04
### Changed
- Internal updates.

## [4.3.1] - 2025-07-30
### Fixed
- Script Data: Ensure we always enqueue instead of print script data. [#44447]

## [4.3.0] - 2025-07-23
### Changed
- Script data: Provide script data to authenticated REST API requests. [#44077]

## [4.2.0] - 2025-07-21
### Changed
- Script Data: Ensure we only add host information on the front-end for P2 and sites using Verbum Comments. [#44241]

## [4.1.2] - 2025-07-08
### Changed
- Update dependencies.

## [4.1.1] - 2025-07-08
### Changed
- Update package dependencies. [#44217]

## [4.1.0] - 2025-07-07
### Changed
- Scripts: Ensure host-related checks and functionality are only added via Assets. [#44133]

## [4.0.32] - 2025-07-03
### Changed
- Update package dependencies. [#44148]

## [4.0.31] - 2025-06-30
### Changed
- Update dependencies.

## [4.0.30] - 2025-06-27
### Added
- Script Data: Add host information available on front-end. [#44072]

## [4.0.29] - 2025-06-24
### Changed
- Update dependencies.

## [4.0.28] - 2025-06-23
### Changed
- Update package dependencies. [#44020]

## [4.0.27] - 2025-06-18
### Changed
- Internal updates.

## [4.0.26] - 2025-06-10
### Changed
- Update dependencies.

## [4.0.25] - 2025-06-04
### Changed
- Update dependencies.

## [4.0.24] - 2025-06-03
### Changed
- Update dependencies.

## [4.0.23] - 2025-06-02
### Changed
- Update dependencies.

## [4.0.22] - 2025-05-26
### Changed
- Update package dependencies. [#43578]

## [4.0.21] - 2025-05-22
### Changed
- Update dependencies.

## [4.0.20] - 2025-05-05
### Changed
- Update package dependencies. [#43326]

## [4.0.19] - 2025-04-28
### Fixed
- Newsletters: Show newsletter widget on P2s. [#43085]

## [4.0.18] - 2025-04-14
### Fixed
- Linting: Clean up various Stylelint violations. [#43010]

## [4.0.17] - 2025-04-01
### Changed
- Update package dependencies. [#42809]

## [4.0.16] - 2025-04-01
### Changed
- Update dependencies.

## [4.0.15] - 2025-03-31
### Changed
- Internal updates.

## [4.0.14] - 2025-03-21
### Changed
- Internal updates.

## [4.0.13] - 2025-03-18
### Changed
- Update dependencies. [#42545]

## [4.0.12] - 2025-03-17
### Changed
- Internal updates.

## [4.0.11] - 2025-03-12
### Changed
- Internal updates.

## [4.0.10] - 2025-03-05
### Changed
- Internal updates.

## [4.0.9] - 2025-03-03
### Changed
- Update package dependencies. [#42163]

## [4.0.8] - 2025-02-24
### Added
- User data: Add permissions to the current user object. [#41859]

## [4.0.7] - 2025-02-17
### Changed
- Update dependencies.

## [4.0.6] - 2025-02-11
### Changed
- Update dependencies.

## [4.0.5] - 2025-02-05
### Changed
- Updated package dependencies. [#41491]

## [4.0.4] - 2025-02-03
### Changed
- Updated package dependencies. [#41286]

## [4.0.3] - 2025-01-20
### Changed
- Updated package dependencies. [#41099]

## [4.0.2] - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

## [4.0.1] - 2024-12-04
### Changed
- Updated package dependencies. [#40363]

## [4.0.0] - 2024-11-25
### Changed
- Updated package dependencies. [#40258] [#40288]

### Removed
- Remove JSX runtime polyfill, now that we've dropped support for WordPress < 6.6. [#40200]

## [3.0.0] - 2024-11-14
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [2.3.14] - 2024-11-11
### Changed
- Updated package dependencies. [#39999]

## [2.3.13] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [2.3.12] - 2024-10-29
### Changed
- Internal updates.

## [2.3.11] - 2024-10-29
### Fixed
- Fixed the outdated JS build for script-data [#39937]

## [2.3.10] - 2024-10-10
### Changed
- Updated package dependencies.

## [2.3.9] - 2024-10-07
### Changed
- Updated package dependencies. [#39594]

## [2.3.8] - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## [2.3.7] - 2024-09-05
### Changed
- Internal updates.

## [2.3.6] - 2024-09-05
### Changed
- Updated package dependencies. [#39176]

### Fixed
- Fixed script data not available in block editor iframe [#39221]

## [2.3.5] - 2024-08-29
### Changed
- Updated package dependencies. [#39111]

## [2.3.4] - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## [2.3.3] - 2024-08-21
### Changed
- i18n loader script & React JSX runtime: load scripts in the footer. [#38929]

## [2.3.2] - 2024-08-15
### Changed
- Updated package dependencies. [#38662]

## [2.3.1] - 2024-08-12
### Fixed
- Fixed variable names. [#38606]

## [2.3.0] - 2024-08-08
### Added
- Added jetpack-initial-state package to consolidate the logic for Initial state. [#38430]

## [2.2.0] - 2024-07-23
### Added
- Assets: Add JSX runtime polyfill `react-jsx-runtime` for WordPress < 6.6. [#38428]

## [2.1.13] - 2024-07-03
### Changed
- Updated package dependencies. [#38132]

## [2.1.12] - 2024-06-05
### Changed
- Updated package dependencies. [#37669]

## [2.1.11] - 2024-05-20
### Changed
- Internal updates.

## [2.1.10] - 2024-05-16
### Added
- Assets: Adding comments to explain why we use variables within translation functions [#37397]

### Changed
- Updated package dependencies. [#37379]

## [2.1.9] - 2024-05-06
### Changed
- Updated package dependencies. [#37147]

## [2.1.8] - 2024-04-22
### Changed
- Internal updates.

## [2.1.7] - 2024-04-08
### Changed
- Updated package dependencies. [#36760]

## [2.1.6] - 2024-03-27
### Changed
- Updated package dependencies. [#36585]

## [2.1.5] - 2024-03-18
### Changed
- Internal updates.

## [2.1.4] - 2024-03-12
### Changed
- Internal updates.

## [2.1.3] - 2024-03-12
### Changed
- Updated package dependencies. [#36325]

## [2.1.2] - 2024-03-04
### Changed
- Updated package dependencies. [#36095]

## [2.1.1] - 2024-02-13
### Changed
- Updated package dependencies. [#35608]

## [2.1.0] - 2024-02-05
### Added
- Add support for script enqueuing strategies implemented in WordPress 6.3 [#34072]

### Changed
- Updated package dependencies. [#35384]

## [2.0.4] - 2024-01-04
### Changed
- Updated package dependencies. [#34815]

## [2.0.3] - 2023-12-11
### Changed
- Updated package dependencies. [#34492]

## [2.0.2] - 2023-12-03
### Changed
- Updated package dependencies. [#34411] [#34427]

## [2.0.1] - 2023-11-21

## [2.0.0] - 2023-11-20
### Changed
- Updated required PHP version to >= 7.0. [#34192]

## [1.18.15] - 2023-11-14
### Changed
- Updated package dependencies. [#34093]

## [1.18.14] - 2023-11-03

## [1.18.13] - 2023-10-19
### Changed
- Updated package dependencies. [#33687]

## [1.18.12] - 2023-10-10
### Changed
- Updated package dependencies. [#33428]

### Fixed
- Pass `false`, not `null`, to `WP_Scripts->add()`. [#33513]

## [1.18.11] - 2023-09-19

- Minor internal updates.

## [1.18.10] - 2023-09-04
### Changed
- Updated package dependencies. [#32803]

## [1.18.9] - 2023-08-23
### Changed
- Updated package dependencies. [#32605]

## [1.18.8] - 2023-08-09
### Changed
- Updated package dependencies. [#32166]

## [1.18.7] - 2023-07-11
### Changed
- Updated package dependencies. [#31785]

## [1.18.6] - 2023-07-05
### Changed
- Updated package dependencies. [#31659]

## [1.18.5] - 2023-06-21
### Changed
- Updated package dependencies. [#31468]

## [1.18.4] - 2023-06-06
### Changed
- Updated package dependencies. [#31129]

## [1.18.3] - 2023-05-15
### Changed
- Internal updates.

## [1.18.2] - 2023-05-02
### Changed
- Updated package dependencies. [#30375]

## [1.18.1] - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]

## [1.18.0] - 2023-04-04
### Changed
- Async script enqueuing: switch to static method. [#29780]
- Updated package dependencies. [#29854]

## [1.17.34] - 2023-03-20
### Changed
- Updated package dependencies. [#29471]

## [1.17.33] - 2023-03-08
### Changed
- Updated package dependencies. [#29216]

## [1.17.32] - 2023-02-20
### Changed
- Minor internal updates.

## [1.17.31] - 2023-02-15
### Changed
- Update to React 18. [#28710]

## [1.17.30] - 2023-01-25
### Changed
- Minor internal updates.

## [1.17.29] - 2023-01-11
### Changed
- Updated package dependencies.

## [1.17.28] - 2022-12-02
### Changed
- Updated package dependencies.

## [1.17.27] - 2022-11-28
### Changed
- Updated package dependencies. [#27576]

## [1.17.26] - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## [1.17.25] - 2022-11-08
### Changed
- Updated package dependencies. [#27289]

## [1.17.24] - 2022-11-01
### Changed
- Updated package dependencies.

## [1.17.23] - 2022-10-13
### Changed
- Updated package dependencies. [#26791]

## [1.17.22] - 2022-10-05
### Changed
- Updated package dependencies. [#26568]

## [1.17.21] - 2022-08-25
### Changed
- Updated package dependencies. [#25814]

## [1.17.20] - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## [1.17.19] - 2022-07-12
### Changed
- Updated package dependencies.

## [1.17.18] - 2022-07-06
### Changed
- Updated package dependencies

## [1.17.17] - 2022-06-21
### Changed
- Renaming master to trunk.

## [1.17.16] - 2022-06-14

## [1.17.15] - 2022-06-08
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]

## [1.17.14] - 2022-05-18
### Changed
- Updated package dependencies [#24372]

## [1.17.13] - 2022-05-10
### Changed
- Updated package dependencies. [#24302]

## [1.17.12] - 2022-05-04
### Added
- Add missing JavaScript dependencies, and fix a test. [#24096]

## [1.17.11] - 2022-04-26
### Changed
- Updated package dependencies.

## [1.17.10] - 2022-04-19
### Fixed
- Assets: Defer the enqueued script instead of its translations

## [1.17.9] - 2022-04-05
### Changed
- Updated package dependencies.

## [1.17.8] - 2022-03-29
### Changed
- Updated package dependencies.

## [1.17.7] - 2022-03-23
### Changed
- Updated package dependencies.

## [1.17.6] - 2022-03-02
### Changed
- Updated package dependencies.

## [1.17.5] - 2022-02-16
### Changed
- Updated package dependencies.

## [1.17.4] - 2022-02-09
### Changed
- Updated package dependencies.

## [1.17.3] - 2022-02-02
### Fixed
- Fixed minor coding standard violation.

## [1.17.2] - 2022-02-01
### Changed
- Build: remove unneeded files from production build.

## [1.17.1] - 2022-01-27
### Changed
- Updated package dependencies.

## [1.17.0] - 2022-01-25
### Added
- Accept package path prefixes from jetpack-composer-plugin and use them when lazy-loading JS translations.
- Generate the `wp-jp-i18n-loader` module needed by the new i18n-loader-webpack-plugin.

### Deprecated
- Deprecated the `wp-jp-i18n-state` module.

## [1.16.2] - 2022-01-18
### Fixed
- Handle the case where `WP_LANG_DIR` is in `WP_CONTENT_DIR`, but `WP_CONTENT_DIR` is not in `ABSPATH`.

## [1.16.1] - 2022-01-05
### Fixed
- Don't issue a "doing it wrong" warning for registering aliases during plugin activation.

## [1.16.0] - 2022-01-04
### Added
- Document use of jetpack-assets, jetpack-composer-plugin, and i18n-loader-webpack-plugin together.

### Changed
- Switch to pcov for code coverage.
- Updated package dependencies
- Updated package textdomain from `jetpack` to `jetpack-assets`.

## [1.15.0] - 2021-12-20
### Added
- Add `alias_textdomain()`.

## [1.14.0] - 2021-12-14
### Added
- Generate `wp-jp-i18n-state` script.

## [1.13.1] - 2021-11-22
### Fixed
- Call `_doing_it_wrong` correctly.

## [1.13.0] - 2021-11-22
### Added
- Have `Assets::register_script()` accept a textdomain for `wp_set_script_translations` (and complain if no textdomain is passed when `wp-i18n` is depended on).

### Changed
- Updated package dependencies

### Fixed
- Added missing option doc for `Assets::register_script()`.

## [1.12.0] - 2021-11-15
### Added
- Add `Assets::register_script()` for easier loading of Webpack-built scripts.

## [1.11.10] - 2021-11-02
### Changed
- Set `convertDeprecationsToExceptions` true in PHPUnit config.
- Update PHPUnit configs to include just what needs coverage rather than include everything then try to exclude stuff that doesn't.

## [1.11.9] - 2021-10-13
### Changed
- Updated package dependencies.

## [1.11.8] - 2021-10-06
### Changed
- Updated package dependencies

## [1.11.7] - 2021-09-28
### Changed
- Updated package dependencies.

## [1.11.6] - 2021-08-30
### Changed
- Run composer update on test-php command instead of phpunit
- Tests: update PHPUnit polyfills dependency (yoast/phpunit-polyfills).
- update annotations versions

## [1.11.5] - 2021-05-25
### Changed
- Updated package dependencies.

## [1.11.4] - 2021-04-08
### Changed
- Packaging and build changes, no change to the package itself.

## [1.11.3] - 2021-03-30
### Added
- Composer alias for dev-master, to improve dependencies

### Changed
- Update package dependencies.

### Fixed
- Use `composer update` rather than `install` in scripts, as composer.lock isn't checked in.

## [1.11.2] - 2021-02-23

- CI: Make tests more generic

## [1.11.1] - 2021-01-26

- Add mirror-repo information to all current composer packages
- Monorepo: Reorganize all projects

## [1.11.0] - 2021-01-05

- Update dependency brain/monkey to v2.6.0

## [1.10.0] - 2020-12-08

- Assets: introduce new method to process static resources
- Assets: Use defer for script tags
- Pin dependencies
- Packages: Update for PHP 8 testing

## [1.9.1] - 2020-11-24

- Update dependency brain/monkey to v2.5.0
- Updated PHPCS: Packages and Debugger

## [1.9.0] - 2020-10-27

- Instagram oEmbed: Simplify

## [1.8.0] - 2020-09-29

- Consolidate the Lazy Images package to rely on the Assets package

## [1.7.0] - 2020-08-25

- Packages: Update filenames after #16810
- CI: Try collect js coverage
- Docker: Add package testing shortcut

## [1.6.0] - 2020-07-28

- Various: Use wp_resource_hints

## [1.5.0] - 2020-06-30

- PHPCS: Clean up the packages
- WooCommerce Analytics: avoid 404 error when enqueuing script

## [1.4.0] - 2020-05-26

- Add Jetpack Scan threat notifications

## [1.3.0] - 2020-04-28

- Update dependencies to latest stable

## [1.2.0] - 2020-03-31

- Update dependencies to latest stable

## [1.1.1] - 2020-01-27

- Pin dependency brain/monkey to 2.4.0

## [1.1.0] - 2020-01-14

- Packages: Various improvements for wp.com or self-contained consumers

## [1.0.3] - 2019-11-08

- Packages: Use classmap instead of PSR-4

## [1.0.1] - 2019-10-28

- PHPCS: JITM and Assets packages
- Packages: Add gitattributes files to all packages that need th…

## 1.0.0 - 2019-09-14

- Statically access asset tools

[5.0.28]: https://github.com/Automattic/jetpack-assets/compare/v5.0.27...v5.0.28
[5.0.27]: https://github.com/Automattic/jetpack-assets/compare/v5.0.26...v5.0.27
[5.0.26]: https://github.com/Automattic/jetpack-assets/compare/v5.0.25...v5.0.26
[5.0.25]: https://github.com/Automattic/jetpack-assets/compare/v5.0.24...v5.0.25
[5.0.24]: https://github.com/Automattic/jetpack-assets/compare/v5.0.23...v5.0.24
[5.0.23]: https://github.com/Automattic/jetpack-assets/compare/v5.0.22...v5.0.23
[5.0.22]: https://github.com/Automattic/jetpack-assets/compare/v5.0.21...v5.0.22
[5.0.21]: https://github.com/Automattic/jetpack-assets/compare/v5.0.20...v5.0.21
[5.0.20]: https://github.com/Automattic/jetpack-assets/compare/v5.0.19...v5.0.20
[5.0.19]: https://github.com/Automattic/jetpack-assets/compare/v5.0.18...v5.0.19
[5.0.18]: https://github.com/Automattic/jetpack-assets/compare/v5.0.17...v5.0.18
[5.0.17]: https://github.com/Automattic/jetpack-assets/compare/v5.0.16...v5.0.17
[5.0.16]: https://github.com/Automattic/jetpack-assets/compare/v5.0.15...v5.0.16
[5.0.15]: https://github.com/Automattic/jetpack-assets/compare/v5.0.14...v5.0.15
[5.0.14]: https://github.com/Automattic/jetpack-assets/compare/v5.0.13...v5.0.14
[5.0.13]: https://github.com/Automattic/jetpack-assets/compare/v5.0.12...v5.0.13
[5.0.12]: https://github.com/Automattic/jetpack-assets/compare/v5.0.11...v5.0.12
[5.0.11]: https://github.com/Automattic/jetpack-assets/compare/v5.0.10...v5.0.11
[5.0.10]: https://github.com/Automattic/jetpack-assets/compare/v5.0.9...v5.0.10
[5.0.9]: https://github.com/Automattic/jetpack-assets/compare/v5.0.8...v5.0.9
[5.0.8]: https://github.com/Automattic/jetpack-assets/compare/v5.0.7...v5.0.8
[5.0.7]: https://github.com/Automattic/jetpack-assets/compare/v5.0.6...v5.0.7
[5.0.6]: https://github.com/Automattic/jetpack-assets/compare/v5.0.5...v5.0.6
[5.0.5]: https://github.com/Automattic/jetpack-assets/compare/v5.0.4...v5.0.5
[5.0.4]: https://github.com/Automattic/jetpack-assets/compare/v5.0.3...v5.0.4
[5.0.3]: https://github.com/Automattic/jetpack-assets/compare/v5.0.2...v5.0.3
[5.0.2]: https://github.com/Automattic/jetpack-assets/compare/v5.0.1...v5.0.2
[5.0.1]: https://github.com/Automattic/jetpack-assets/compare/v5.0.0...v5.0.1
[5.0.0]: https://github.com/Automattic/jetpack-assets/compare/v4.4.11...v5.0.0
[4.4.11]: https://github.com/Automattic/jetpack-assets/compare/v4.4.10...v4.4.11
[4.4.10]: https://github.com/Automattic/jetpack-assets/compare/v4.4.9...v4.4.10
[4.4.9]: https://github.com/Automattic/jetpack-assets/compare/v4.4.8...v4.4.9
[4.4.8]: https://github.com/Automattic/jetpack-assets/compare/v4.4.7...v4.4.8
[4.4.7]: https://github.com/Automattic/jetpack-assets/compare/v4.4.6...v4.4.7
[4.4.6]: https://github.com/Automattic/jetpack-assets/compare/v4.4.5...v4.4.6
[4.4.5]: https://github.com/Automattic/jetpack-assets/compare/v4.4.4...v4.4.5
[4.4.4]: https://github.com/Automattic/jetpack-assets/compare/v4.4.3...v4.4.4
[4.4.3]: https://github.com/Automattic/jetpack-assets/compare/v4.4.2...v4.4.3
[4.4.2]: https://github.com/Automattic/jetpack-assets/compare/v4.4.1...v4.4.2
[4.4.1]: https://github.com/Automattic/jetpack-assets/compare/v4.4.0...v4.4.1
[4.4.0]: https://github.com/Automattic/jetpack-assets/compare/v4.3.44...v4.4.0
[4.3.44]: https://github.com/Automattic/jetpack-assets/compare/v4.3.43...v4.3.44
[4.3.43]: https://github.com/Automattic/jetpack-assets/compare/v4.3.42...v4.3.43
[4.3.42]: https://github.com/Automattic/jetpack-assets/compare/v4.3.41...v4.3.42
[4.3.41]: https://github.com/Automattic/jetpack-assets/compare/v4.3.40...v4.3.41
[4.3.40]: https://github.com/Automattic/jetpack-assets/compare/v4.3.39...v4.3.40
[4.3.39]: https://github.com/Automattic/jetpack-assets/compare/v4.3.38...v4.3.39
[4.3.38]: https://github.com/Automattic/jetpack-assets/compare/v4.3.37...v4.3.38
[4.3.37]: https://github.com/Automattic/jetpack-assets/compare/v4.3.36...v4.3.37
[4.3.36]: https://github.com/Automattic/jetpack-assets/compare/v4.3.35...v4.3.36
[4.3.35]: https://github.com/Automattic/jetpack-assets/compare/v4.3.34...v4.3.35
[4.3.34]: https://github.com/Automattic/jetpack-assets/compare/v4.3.33...v4.3.34
[4.3.33]: https://github.com/Automattic/jetpack-assets/compare/v4.3.32...v4.3.33
[4.3.32]: https://github.com/Automattic/jetpack-assets/compare/v4.3.31...v4.3.32
[4.3.31]: https://github.com/Automattic/jetpack-assets/compare/v4.3.30...v4.3.31
[4.3.30]: https://github.com/Automattic/jetpack-assets/compare/v4.3.29...v4.3.30
[4.3.29]: https://github.com/Automattic/jetpack-assets/compare/v4.3.28...v4.3.29
[4.3.28]: https://github.com/Automattic/jetpack-assets/compare/v4.3.27...v4.3.28
[4.3.27]: https://github.com/Automattic/jetpack-assets/compare/v4.3.26...v4.3.27
[4.3.26]: https://github.com/Automattic/jetpack-assets/compare/v4.3.25...v4.3.26
[4.3.25]: https://github.com/Automattic/jetpack-assets/compare/v4.3.24...v4.3.25
[4.3.24]: https://github.com/Automattic/jetpack-assets/compare/v4.3.23...v4.3.24
[4.3.23]: https://github.com/Automattic/jetpack-assets/compare/v4.3.22...v4.3.23
[4.3.22]: https://github.com/Automattic/jetpack-assets/compare/v4.3.21...v4.3.22
[4.3.21]: https://github.com/Automattic/jetpack-assets/compare/v4.3.20...v4.3.21
[4.3.20]: https://github.com/Automattic/jetpack-assets/compare/v4.3.19...v4.3.20
[4.3.19]: https://github.com/Automattic/jetpack-assets/compare/v4.3.18...v4.3.19
[4.3.18]: https://github.com/Automattic/jetpack-assets/compare/v4.3.17...v4.3.18
[4.3.17]: https://github.com/Automattic/jetpack-assets/compare/v4.3.16...v4.3.17
[4.3.16]: https://github.com/Automattic/jetpack-assets/compare/v4.3.15...v4.3.16
[4.3.15]: https://github.com/Automattic/jetpack-assets/compare/v4.3.14...v4.3.15
[4.3.14]: https://github.com/Automattic/jetpack-assets/compare/v4.3.13...v4.3.14
[4.3.13]: https://github.com/Automattic/jetpack-assets/compare/v4.3.12...v4.3.13
[4.3.12]: https://github.com/Automattic/jetpack-assets/compare/v4.3.11...v4.3.12
[4.3.11]: https://github.com/Automattic/jetpack-assets/compare/v4.3.10...v4.3.11
[4.3.10]: https://github.com/Automattic/jetpack-assets/compare/v4.3.9...v4.3.10
[4.3.9]: https://github.com/Automattic/jetpack-assets/compare/v4.3.8...v4.3.9
[4.3.8]: https://github.com/Automattic/jetpack-assets/compare/v4.3.7...v4.3.8
[4.3.7]: https://github.com/Automattic/jetpack-assets/compare/v4.3.6...v4.3.7
[4.3.6]: https://github.com/Automattic/jetpack-assets/compare/v4.3.5...v4.3.6
[4.3.5]: https://github.com/Automattic/jetpack-assets/compare/v4.3.4...v4.3.5
[4.3.4]: https://github.com/Automattic/jetpack-assets/compare/v4.3.3...v4.3.4
[4.3.3]: https://github.com/Automattic/jetpack-assets/compare/v4.3.2...v4.3.3
[4.3.2]: https://github.com/Automattic/jetpack-assets/compare/v4.3.1...v4.3.2
[4.3.1]: https://github.com/Automattic/jetpack-assets/compare/v4.3.0...v4.3.1
[4.3.0]: https://github.com/Automattic/jetpack-assets/compare/v4.2.0...v4.3.0
[4.2.0]: https://github.com/Automattic/jetpack-assets/compare/v4.1.2...v4.2.0
[4.1.2]: https://github.com/Automattic/jetpack-assets/compare/v4.1.1...v4.1.2
[4.1.1]: https://github.com/Automattic/jetpack-assets/compare/v4.1.0...v4.1.1
[4.1.0]: https://github.com/Automattic/jetpack-assets/compare/v4.0.32...v4.1.0
[4.0.32]: https://github.com/Automattic/jetpack-assets/compare/v4.0.31...v4.0.32
[4.0.31]: https://github.com/Automattic/jetpack-assets/compare/v4.0.30...v4.0.31
[4.0.30]: https://github.com/Automattic/jetpack-assets/compare/v4.0.29...v4.0.30
[4.0.29]: https://github.com/Automattic/jetpack-assets/compare/v4.0.28...v4.0.29
[4.0.28]: https://github.com/Automattic/jetpack-assets/compare/v4.0.27...v4.0.28
[4.0.27]: https://github.com/Automattic/jetpack-assets/compare/v4.0.26...v4.0.27
[4.0.26]: https://github.com/Automattic/jetpack-assets/compare/v4.0.25...v4.0.26
[4.0.25]: https://github.com/Automattic/jetpack-assets/compare/v4.0.24...v4.0.25
[4.0.24]: https://github.com/Automattic/jetpack-assets/compare/v4.0.23...v4.0.24
[4.0.23]: https://github.com/Automattic/jetpack-assets/compare/v4.0.22...v4.0.23
[4.0.22]: https://github.com/Automattic/jetpack-assets/compare/v4.0.21...v4.0.22
[4.0.21]: https://github.com/Automattic/jetpack-assets/compare/v4.0.20...v4.0.21
[4.0.20]: https://github.com/Automattic/jetpack-assets/compare/v4.0.19...v4.0.20
[4.0.19]: https://github.com/Automattic/jetpack-assets/compare/v4.0.18...v4.0.19
[4.0.18]: https://github.com/Automattic/jetpack-assets/compare/v4.0.17...v4.0.18
[4.0.17]: https://github.com/Automattic/jetpack-assets/compare/v4.0.16...v4.0.17
[4.0.16]: https://github.com/Automattic/jetpack-assets/compare/v4.0.15...v4.0.16
[4.0.15]: https://github.com/Automattic/jetpack-assets/compare/v4.0.14...v4.0.15
[4.0.14]: https://github.com/Automattic/jetpack-assets/compare/v4.0.13...v4.0.14
[4.0.13]: https://github.com/Automattic/jetpack-assets/compare/v4.0.12...v4.0.13
[4.0.12]: https://github.com/Automattic/jetpack-assets/compare/v4.0.11...v4.0.12
[4.0.11]: https://github.com/Automattic/jetpack-assets/compare/v4.0.10...v4.0.11
[4.0.10]: https://github.com/Automattic/jetpack-assets/compare/v4.0.9...v4.0.10
[4.0.9]: https://github.com/Automattic/jetpack-assets/compare/v4.0.8...v4.0.9
[4.0.8]: https://github.com/Automattic/jetpack-assets/compare/v4.0.7...v4.0.8
[4.0.7]: https://github.com/Automattic/jetpack-assets/compare/v4.0.6...v4.0.7
[4.0.6]: https://github.com/Automattic/jetpack-assets/compare/v4.0.5...v4.0.6
[4.0.5]: https://github.com/Automattic/jetpack-assets/compare/v4.0.4...v4.0.5
[4.0.4]: https://github.com/Automattic/jetpack-assets/compare/v4.0.3...v4.0.4
[4.0.3]: https://github.com/Automattic/jetpack-assets/compare/v4.0.2...v4.0.3
[4.0.2]: https://github.com/Automattic/jetpack-assets/compare/v4.0.1...v4.0.2
[4.0.1]: https://github.com/Automattic/jetpack-assets/compare/v4.0.0...v4.0.1
[4.0.0]: https://github.com/Automattic/jetpack-assets/compare/v3.0.0...v4.0.0
[3.0.0]: https://github.com/Automattic/jetpack-assets/compare/v2.3.14...v3.0.0
[2.3.14]: https://github.com/Automattic/jetpack-assets/compare/v2.3.13...v2.3.14
[2.3.13]: https://github.com/Automattic/jetpack-assets/compare/v2.3.12...v2.3.13
[2.3.12]: https://github.com/Automattic/jetpack-assets/compare/v2.3.11...v2.3.12
[2.3.11]: https://github.com/Automattic/jetpack-assets/compare/v2.3.10...v2.3.11
[2.3.10]: https://github.com/Automattic/jetpack-assets/compare/v2.3.9...v2.3.10
[2.3.9]: https://github.com/Automattic/jetpack-assets/compare/v2.3.8...v2.3.9
[2.3.8]: https://github.com/Automattic/jetpack-assets/compare/v2.3.7...v2.3.8
[2.3.7]: https://github.com/Automattic/jetpack-assets/compare/v2.3.6...v2.3.7
[2.3.6]: https://github.com/Automattic/jetpack-assets/compare/v2.3.5...v2.3.6
[2.3.5]: https://github.com/Automattic/jetpack-assets/compare/v2.3.4...v2.3.5
[2.3.4]: https://github.com/Automattic/jetpack-assets/compare/v2.3.3...v2.3.4
[2.3.3]: https://github.com/Automattic/jetpack-assets/compare/v2.3.2...v2.3.3
[2.3.2]: https://github.com/Automattic/jetpack-assets/compare/v2.3.1...v2.3.2
[2.3.1]: https://github.com/Automattic/jetpack-assets/compare/v2.3.0...v2.3.1
[2.3.0]: https://github.com/Automattic/jetpack-assets/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/Automattic/jetpack-assets/compare/v2.1.13...v2.2.0
[2.1.13]: https://github.com/Automattic/jetpack-assets/compare/v2.1.12...v2.1.13
[2.1.12]: https://github.com/Automattic/jetpack-assets/compare/v2.1.11...v2.1.12
[2.1.11]: https://github.com/Automattic/jetpack-assets/compare/v2.1.10...v2.1.11
[2.1.10]: https://github.com/Automattic/jetpack-assets/compare/v2.1.9...v2.1.10
[2.1.9]: https://github.com/Automattic/jetpack-assets/compare/v2.1.8...v2.1.9
[2.1.8]: https://github.com/Automattic/jetpack-assets/compare/v2.1.7...v2.1.8
[2.1.7]: https://github.com/Automattic/jetpack-assets/compare/v2.1.6...v2.1.7
[2.1.6]: https://github.com/Automattic/jetpack-assets/compare/v2.1.5...v2.1.6
[2.1.5]: https://github.com/Automattic/jetpack-assets/compare/v2.1.4...v2.1.5
[2.1.4]: https://github.com/Automattic/jetpack-assets/compare/v2.1.3...v2.1.4
[2.1.3]: https://github.com/Automattic/jetpack-assets/compare/v2.1.2...v2.1.3
[2.1.2]: https://github.com/Automattic/jetpack-assets/compare/v2.1.1...v2.1.2
[2.1.1]: https://github.com/Automattic/jetpack-assets/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/Automattic/jetpack-assets/compare/v2.0.4...v2.1.0
[2.0.4]: https://github.com/Automattic/jetpack-assets/compare/v2.0.3...v2.0.4
[2.0.3]: https://github.com/Automattic/jetpack-assets/compare/v2.0.2...v2.0.3
[2.0.2]: https://github.com/Automattic/jetpack-assets/compare/v2.0.1...v2.0.2
[2.0.1]: https://github.com/Automattic/jetpack-assets/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/Automattic/jetpack-assets/compare/v1.18.15...v2.0.0
[1.18.15]: https://github.com/Automattic/jetpack-assets/compare/v1.18.14...v1.18.15
[1.18.14]: https://github.com/Automattic/jetpack-assets/compare/v1.18.13...v1.18.14
[1.18.13]: https://github.com/Automattic/jetpack-assets/compare/v1.18.12...v1.18.13
[1.18.12]: https://github.com/Automattic/jetpack-assets/compare/v1.18.11...v1.18.12
[1.18.11]: https://github.com/Automattic/jetpack-assets/compare/v1.18.10...v1.18.11
[1.18.10]: https://github.com/Automattic/jetpack-assets/compare/v1.18.9...v1.18.10
[1.18.9]: https://github.com/Automattic/jetpack-assets/compare/v1.18.8...v1.18.9
[1.18.8]: https://github.com/Automattic/jetpack-assets/compare/v1.18.7...v1.18.8
[1.18.7]: https://github.com/Automattic/jetpack-assets/compare/v1.18.6...v1.18.7
[1.18.6]: https://github.com/Automattic/jetpack-assets/compare/v1.18.5...v1.18.6
[1.18.5]: https://github.com/Automattic/jetpack-assets/compare/v1.18.4...v1.18.5
[1.18.4]: https://github.com/Automattic/jetpack-assets/compare/v1.18.3...v1.18.4
[1.18.3]: https://github.com/Automattic/jetpack-assets/compare/v1.18.2...v1.18.3
[1.18.2]: https://github.com/Automattic/jetpack-assets/compare/v1.18.1...v1.18.2
[1.18.1]: https://github.com/Automattic/jetpack-assets/compare/v1.18.0...v1.18.1
[1.18.0]: https://github.com/Automattic/jetpack-assets/compare/v1.17.34...v1.18.0
[1.17.34]: https://github.com/Automattic/jetpack-assets/compare/v1.17.33...v1.17.34
[1.17.33]: https://github.com/Automattic/jetpack-assets/compare/v1.17.32...v1.17.33
[1.17.32]: https://github.com/Automattic/jetpack-assets/compare/v1.17.31...v1.17.32
[1.17.31]: https://github.com/Automattic/jetpack-assets/compare/v1.17.30...v1.17.31
[1.17.30]: https://github.com/Automattic/jetpack-assets/compare/v1.17.29...v1.17.30
[1.17.29]: https://github.com/Automattic/jetpack-assets/compare/v1.17.28...v1.17.29
[1.17.28]: https://github.com/Automattic/jetpack-assets/compare/v1.17.27...v1.17.28
[1.17.27]: https://github.com/Automattic/jetpack-assets/compare/v1.17.26...v1.17.27
[1.17.26]: https://github.com/Automattic/jetpack-assets/compare/v1.17.25...v1.17.26
[1.17.25]: https://github.com/Automattic/jetpack-assets/compare/v1.17.24...v1.17.25
[1.17.24]: https://github.com/Automattic/jetpack-assets/compare/v1.17.23...v1.17.24
[1.17.23]: https://github.com/Automattic/jetpack-assets/compare/v1.17.22...v1.17.23
[1.17.22]: https://github.com/Automattic/jetpack-assets/compare/v1.17.21...v1.17.22
[1.17.21]: https://github.com/Automattic/jetpack-assets/compare/v1.17.20...v1.17.21
[1.17.20]: https://github.com/Automattic/jetpack-assets/compare/v1.17.19...v1.17.20
[1.17.19]: https://github.com/Automattic/jetpack-assets/compare/v1.17.18...v1.17.19
[1.17.18]: https://github.com/Automattic/jetpack-assets/compare/v1.17.17...v1.17.18
[1.17.17]: https://github.com/Automattic/jetpack-assets/compare/v1.17.16...v1.17.17
[1.17.16]: https://github.com/Automattic/jetpack-assets/compare/v1.17.15...v1.17.16
[1.17.15]: https://github.com/Automattic/jetpack-assets/compare/v1.17.14...v1.17.15
[1.17.14]: https://github.com/Automattic/jetpack-assets/compare/v1.17.13...v1.17.14
[1.17.13]: https://github.com/Automattic/jetpack-assets/compare/v1.17.12...v1.17.13
[1.17.12]: https://github.com/Automattic/jetpack-assets/compare/v1.17.11...v1.17.12
[1.17.11]: https://github.com/Automattic/jetpack-assets/compare/v1.17.10...v1.17.11
[1.17.10]: https://github.com/Automattic/jetpack-assets/compare/v1.17.9...v1.17.10
[1.17.9]: https://github.com/Automattic/jetpack-assets/compare/v1.17.8...v1.17.9
[1.17.8]: https://github.com/Automattic/jetpack-assets/compare/v1.17.7...v1.17.8
[1.17.7]: https://github.com/Automattic/jetpack-assets/compare/v1.17.6...v1.17.7
[1.17.6]: https://github.com/Automattic/jetpack-assets/compare/v1.17.5...v1.17.6
[1.17.5]: https://github.com/Automattic/jetpack-assets/compare/v1.17.4...v1.17.5
[1.17.4]: https://github.com/Automattic/jetpack-assets/compare/v1.17.3...v1.17.4
[1.17.3]: https://github.com/Automattic/jetpack-assets/compare/v1.17.2...v1.17.3
[1.17.2]: https://github.com/Automattic/jetpack-assets/compare/v1.17.1...v1.17.2
[1.17.1]: https://github.com/Automattic/jetpack-assets/compare/v1.17.0...v1.17.1
[1.17.0]: https://github.com/Automattic/jetpack-assets/compare/v1.16.2...v1.17.0
[1.16.2]: https://github.com/Automattic/jetpack-assets/compare/v1.16.1...v1.16.2
[1.16.1]: https://github.com/Automattic/jetpack-assets/compare/v1.16.0...v1.16.1
[1.16.0]: https://github.com/Automattic/jetpack-assets/compare/v1.15.0...v1.16.0
[1.15.0]: https://github.com/Automattic/jetpack-assets/compare/v1.14.0...v1.15.0
[1.14.0]: https://github.com/Automattic/jetpack-assets/compare/v1.13.1...v1.14.0
[1.13.1]: https://github.com/Automattic/jetpack-assets/compare/v1.13.0...v1.13.1
[1.13.0]: https://github.com/Automattic/jetpack-assets/compare/v1.12.0...v1.13.0
[1.12.0]: https://github.com/Automattic/jetpack-assets/compare/v1.11.10...v1.12.0
[1.11.10]: https://github.com/Automattic/jetpack-assets/compare/v1.11.9...v1.11.10
[1.11.9]: https://github.com/Automattic/jetpack-assets/compare/v1.11.8...v1.11.9
[1.11.8]: https://github.com/Automattic/jetpack-assets/compare/v1.11.7...v1.11.8
[1.11.7]: https://github.com/Automattic/jetpack-assets/compare/v1.11.6...v1.11.7
[1.11.6]: https://github.com/Automattic/jetpack-assets/compare/v1.11.5...v1.11.6
[1.11.5]: https://github.com/Automattic/jetpack-assets/compare/v1.11.4...v1.11.5
[1.11.4]: https://github.com/Automattic/jetpack-assets/compare/v1.11.3...v1.11.4
[1.11.3]: https://github.com/Automattic/jetpack-assets/compare/v1.11.2...v1.11.3
[1.11.2]: https://github.com/Automattic/jetpack-assets/compare/v1.11.1...v1.11.2
[1.11.1]: https://github.com/Automattic/jetpack-assets/compare/v1.11.0...v1.11.1
[1.11.0]: https://github.com/Automattic/jetpack-assets/compare/v1.10.0...v1.11.0
[1.10.0]: https://github.com/Automattic/jetpack-assets/compare/v1.9.1...v1.10.0
[1.9.1]: https://github.com/Automattic/jetpack-assets/compare/v1.9.0...v1.9.1
[1.9.0]: https://github.com/Automattic/jetpack-assets/compare/v1.8.0...v1.9.0
[1.8.0]: https://github.com/Automattic/jetpack-assets/compare/v1.7.0...v1.8.0
[1.7.0]: https://github.com/Automattic/jetpack-assets/compare/v1.6.0...v1.7.0
[1.6.0]: https://github.com/Automattic/jetpack-assets/compare/v1.5.0...v1.6.0
[1.5.0]: https://github.com/Automattic/jetpack-assets/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/Automattic/jetpack-assets/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/Automattic/jetpack-assets/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/Automattic/jetpack-assets/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/Automattic/jetpack-assets/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Automattic/jetpack-assets/compare/v1.0.3...v1.1.0
[1.0.3]: https://github.com/Automattic/jetpack-assets/compare/v1.0.1...v1.0.3
[1.0.1]: https://github.com/Automattic/jetpack-assets/compare/v1.0.0...v1.0.1
