# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.10.5] - 2026-12-28
### Changed
- Internal updates.

## [0.10.4] - 2026-12-17
### Security
- Require the edit_css capability to import custom CSS.
- Skip protected meta keys and filter meta values for users without the unfiltered_html capability.

## [0.10.3] - 2026-12-07
### Changed
- Internal updates.

## [0.10.2] - 2026-11-16
### Changed
- Internal updates.

## [0.10.1] - 2026-10-26
### Changed
- Internal updates.

## [0.10.0] - 2026-09-01
### Security
- Harden post meta handling so imported values are only restored as plain data. [#51830]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.9.19] - 2026-06-08
### Changed
- Internal updates.

## [0.9.18] - 2026-06-01
### Changed
- Internal updates.

## [0.9.17] - 2026-05-19
### Changed
- Internal updates.

## [0.9.16] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.9.15] - 2026-02-23
### Changed
- Update dependencies.

## [0.9.14] - 2026-02-02
### Changed
- Internal updates.

## [0.9.13] - 2025-11-03
### Fixed
- Phan: Address PhanRedundantCondition, PhanRedundantArrayValuesCall, and PhanPluginRedundantAssignment violations. [#45681]

## [0.9.12] - 2025-10-27
### Changed
- Internal updates.

## [0.9.11] - 2025-08-18
### Changed
- Internal updates.

## [0.9.10] - 2025-08-11
### Fixed
- Prevent PHP errors when directly accessing various files. [#44646]

## [0.9.9] - 2025-08-04
### Changed
- Internal updates.

## [0.9.8] - 2025-04-28
### Changed
- Internal updates.

## [0.9.7] - 2025-03-24
### Changed
- Internal updates.

## [0.9.6] - 2025-03-12
### Changed
- Internal updates.

## [0.9.5] - 2025-03-10
### Changed
- Internal updates.

## [0.9.4] - 2025-02-24
### Fixed
- Code: Prevent dynamic class properties. [#41857]

## [0.9.3] - 2025-01-27
### Changed
- Internal updates.

## [0.9.2] - 2024-12-16
### Fixed
- Import: setting WP_IMPORTING when doing an import. [#40563]

## [0.9.1] - 2024-11-25
### Changed
- Updated dependencies. [#40286]

## [0.9.0] - 2024-11-18
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [0.8.11] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [0.8.10] - 2024-10-29
### Changed
- Internal updates. [#39303]

## [0.8.9] - 2024-09-23
### Changed
- Update dependencies.

## [0.8.8] - 2024-09-09
### Changed
- Update dependencies. [#39253]

## [0.8.7] - 2024-08-26
### Changed
- Updated package dependencies. [#39004]

## [0.8.6] - 2024-05-27
### Changed
- Update dependencies.

## [0.8.5] - 2024-05-06
### Added
- Add missing package dependencies. [#37141]

## [0.8.4] - 2024-04-29
### Changed
- Internal updates.

## [0.8.3] - 2024-04-08
### Changed
- Internal updates.

## [0.8.2] - 2024-03-18
### Changed
- Internal updates.

## [0.8.1] - 2023-11-24
### Changed
- Replaced usage of strpos() with str_contains(). [#34137]

## [0.8.0] - 2023-11-20
### Changed
- Updated required PHP version to >= 7.0. [#34192]

## [0.7.4] - 2023-09-19

- Minor internal updates.

## [0.7.3] - 2023-09-11
### Fixed
- Handles scaled images for attachments [#32838]

## [0.7.2] - 2023-08-28
### Changed
- Updated package dependencies. [#32605]

## [0.7.1] - 2023-05-29
### Changed
- Internal updates.

## [0.7.0] - 2023-04-17
### Added
- Added Unified Importer end endpoint [#30087]
- Add new start endpoint. [#30028]

## [0.6.1] - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]

## [0.6.0] - 2023-04-04
### Added
- Add support for wp_block, wp_navigation, wp_template, wp_template_part import. [#29744]
- Align all HTTP codes to a standard 409. [#29869]

## [0.5.0] - 2023-03-29
### Added
- Prevent media duplication when it's already existed [#29646]

### Fixed
- Remove process post meta function outside of hook [#29771]

## [0.4.0] - 2023-03-27
### Added
- Added global style import. [#29622]
- Added import of custom CSS [#29595]
- Adding functionality to create term on the fly [#29581]

### Changed
- Updated package version [#29457]

### Fixed
- Fixed post meta imports issue [#29497]
- Fix wp_global_styles issue [#29686]

## [0.3.0] - 2023-03-20
### Added
- Add support for nav-menu and nav-menu-item import. [#29481]

### Fixed
- Fix attachments path for import media endpoint [#29379]

## [0.2.0] - 2023-03-08
### Added
- Add the `/jetpack/v4/import/media/*` endpoints. [#29080]

## 0.1.0 - 2023-02-20
### Added
- Added import REST endpoints. [#28824]
- Add new Jetpack Import package. [#28735]

### Fixed
- Fixed various imported resources hierarchies [#29012]

[0.10.5]: https://github.com/Automattic/jetpack-import/compare/v0.10.4...v0.10.5
[0.10.4]: https://github.com/Automattic/jetpack-import/compare/v0.10.3...v0.10.4
[0.10.3]: https://github.com/Automattic/jetpack-import/compare/v0.10.2...v0.10.3
[0.10.2]: https://github.com/Automattic/jetpack-import/compare/v0.10.1...v0.10.2
[0.10.1]: https://github.com/Automattic/jetpack-import/compare/v0.10.0...v0.10.1
[0.10.0]: https://github.com/Automattic/jetpack-import/compare/v0.9.19...v0.10.0
[0.9.19]: https://github.com/Automattic/jetpack-import/compare/v0.9.18...v0.9.19
[0.9.18]: https://github.com/Automattic/jetpack-import/compare/v0.9.17...v0.9.18
[0.9.17]: https://github.com/Automattic/jetpack-import/compare/v0.9.16...v0.9.17
[0.9.16]: https://github.com/Automattic/jetpack-import/compare/v0.9.15...v0.9.16
[0.9.15]: https://github.com/Automattic/jetpack-import/compare/v0.9.14...v0.9.15
[0.9.14]: https://github.com/Automattic/jetpack-import/compare/v0.9.13...v0.9.14
[0.9.13]: https://github.com/Automattic/jetpack-import/compare/v0.9.12...v0.9.13
[0.9.12]: https://github.com/Automattic/jetpack-import/compare/v0.9.11...v0.9.12
[0.9.11]: https://github.com/Automattic/jetpack-import/compare/v0.9.10...v0.9.11
[0.9.10]: https://github.com/Automattic/jetpack-import/compare/v0.9.9...v0.9.10
[0.9.9]: https://github.com/Automattic/jetpack-import/compare/v0.9.8...v0.9.9
[0.9.8]: https://github.com/Automattic/jetpack-import/compare/v0.9.7...v0.9.8
[0.9.7]: https://github.com/Automattic/jetpack-import/compare/v0.9.6...v0.9.7
[0.9.6]: https://github.com/Automattic/jetpack-import/compare/v0.9.5...v0.9.6
[0.9.5]: https://github.com/Automattic/jetpack-import/compare/v0.9.4...v0.9.5
[0.9.4]: https://github.com/Automattic/jetpack-import/compare/v0.9.3...v0.9.4
[0.9.3]: https://github.com/Automattic/jetpack-import/compare/v0.9.2...v0.9.3
[0.9.2]: https://github.com/Automattic/jetpack-import/compare/v0.9.1...v0.9.2
[0.9.1]: https://github.com/Automattic/jetpack-import/compare/v0.9.0...v0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-import/compare/v0.8.11...v0.9.0
[0.8.11]: https://github.com/Automattic/jetpack-import/compare/v0.8.10...v0.8.11
[0.8.10]: https://github.com/Automattic/jetpack-import/compare/v0.8.9...v0.8.10
[0.8.9]: https://github.com/Automattic/jetpack-import/compare/v0.8.8...v0.8.9
[0.8.8]: https://github.com/Automattic/jetpack-import/compare/v0.8.7...v0.8.8
[0.8.7]: https://github.com/Automattic/jetpack-import/compare/v0.8.6...v0.8.7
[0.8.6]: https://github.com/Automattic/jetpack-import/compare/v0.8.5...v0.8.6
[0.8.5]: https://github.com/Automattic/jetpack-import/compare/v0.8.4...v0.8.5
[0.8.4]: https://github.com/Automattic/jetpack-import/compare/v0.8.3...v0.8.4
[0.8.3]: https://github.com/Automattic/jetpack-import/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/Automattic/jetpack-import/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/Automattic/jetpack-import/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-import/compare/v0.7.4...v0.8.0
[0.7.4]: https://github.com/Automattic/jetpack-import/compare/v0.7.3...v0.7.4
[0.7.3]: https://github.com/Automattic/jetpack-import/compare/v0.7.2...v0.7.3
[0.7.2]: https://github.com/Automattic/jetpack-import/compare/v0.7.1...v0.7.2
[0.7.1]: https://github.com/Automattic/jetpack-import/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/Automattic/jetpack-import/compare/v0.6.1...v0.7.0
[0.6.1]: https://github.com/Automattic/jetpack-import/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-import/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/Automattic/jetpack-import/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-import/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Automattic/jetpack-import/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-import/compare/v0.1.0...v0.2.0
