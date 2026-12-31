# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.7.2] - 2026-12-28
### Changed
- Internal updates.

## [0.7.1] - 2026-12-07
### Fixed
- Return false from currentUserCan() when the script data has no user, as on front-end pages, instead of throwing. [#55743]

## [0.7.0] - 2026-11-23
### Added
- Add the isShownByHost type to the My Jetpack script data. [#55174]

## [0.6.13] - 2026-11-16
### Changed
- Internal updates.

## [0.6.12] - 2026-11-02
### Added
- Add the settings consolidation flag to the My Jetpack script data type. [#54414]

### Removed
- Remove the unused `activeThemeStylesheet` field from the My Jetpack Site Editor data type. [#54303]

## [0.6.11] - 2026-10-20
### Changed
- Internal updates.

## [0.6.10] - 2026-10-14
### Added
- Add `aiManageUrl` to the My Jetpack script data type. [#53519]

## [0.6.9] - 2026-10-06
### Changed
- Keep the My Jetpack productsSection type for compatibility with released footers. [#52778]

## [0.6.8] - 2026-09-23
### Changed
- Internal updates.

## [0.6.7] - 2026-09-18
### Added
- Add the My Jetpack script data type, including the products tab other packages link to. [#52346]

## [0.6.6] - 2026-07-20
### Changed
- Update package dependencies. [#50510]

## [0.6.5] - 2026-07-06
### Added
- Add `edit_others_posts` to the `UserCapabilities` type. [#50162]

## [0.6.4] - 2026-05-19
### Changed
- Internal updates.

## [0.6.3] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.6.2] - 2026-04-09
### Changed
- Use .indexOf instead of .includes for broader support without polyfills. [#48010]

## [0.6.1] - 2026-03-09
### Changed
- Switch to Native TypeScript compiler based on Go. [#47375]

## [0.6.0] - 2026-02-26
### Added
- Add `getSiteType()` utility for categorizing sites as 'simple', 'woa', or 'jetpack'. [#47259]

### Changed
- Use `isWoASite()` instead of `isWpcomPlatformSite()` in `getSiteType()` for more explicit WoA detection. [#47321]

## [0.5.5] - 2026-02-18
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. [#47149]

## [0.5.4] - 2025-10-28
### Changed
- Update package dependencies. [#45652]

## [0.5.3] - 2025-09-08
### Changed
- Update package dependencies. [#45097]

## [0.5.2] - 2025-08-18
### Added
- Add `typecheck` script to ensure that TypeScript files are type-checked. [#44795]

## [0.5.1] - 2025-08-04
### Changed
- Internal updates.

## [0.5.0] - 2025-07-08
### Removed
- Utils: Remove unused isAtomicSite function. [#44224]

## [0.4.4] - 2025-06-24
### Fixed
- Script Data: Ensure functions in utils.js allow for getScriptData being undefined. [#44070]

## [0.4.3] - 2025-06-10
### Fixed
- Utils: Ensure isWoASite has a default if the site itself can't be found. [#43824]

## [0.4.2] - 2025-05-26
### Added
- Janitorial: Ensure functionality related to WoA site checking is clearer. [#43481]

## [0.4.1] - 2025-04-28
### Fixed
- Newsletters: Show newsletter widget on P2s. [#43085]

## [0.4.0] - 2025-04-14
### Changed
- Adjust relative imports in TypeScript sources to use correct extensions after enabling TypeScript's new `rewriteRelativeImportExtensions` option. [#42990]

## [0.3.0] - 2025-03-17
### Changed
- Use `.js` imports. [#41536]

## [0.2.1] - 2025-02-24
### Added
- Update the site host utility functions. [#41713]
- User data: Add permissions to the current user object. [#41859]

### Changed
- Script data: Remove unneeded specific host check. [#41890]

## [0.2.0] - 2025-02-11
### Added
- Add some helper functions for site types. [#41393]

## [0.1.9] - 2025-01-23
### Changed
- Internal updates.

## [0.1.8] - 2025-01-22
### Added
- Add wpcom data for current user. [#40679]

## [0.1.7] - 2025-01-20
### Changed
- License: Social admin page header hides license link on WoA sites. [#41076]

## [0.1.6] - 2024-12-16
### Changed
- Internal updates.

## [0.1.5] - 2024-11-14
### Changed
- Update dependencies.

## [0.1.4] - 2024-11-11
### Changed
- Added suffix to site data [#40032]

## [0.1.3] - 2024-10-21
### Fixed
- Fixed the site features for Simple sites. [#39817]

## [0.1.2] - 2024-08-21
### Changed
- Internal updates.

## [0.1.1] - 2024-08-12
### Fixed
- Add npm auto-publish to script-data package [#38826]

## 0.1.0 - 2024-08-08
### Added
- Added jetpack-script-data package to consolidate the logic for Jetpack Initial state [#38430]

[0.7.2]: https://github.com/Automattic/jetpack-script-data/compare/v0.7.1...v0.7.2
[0.7.1]: https://github.com/Automattic/jetpack-script-data/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.13...v0.7.0
[0.6.13]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.12...v0.6.13
[0.6.12]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.11...v0.6.12
[0.6.11]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.10...v0.6.11
[0.6.10]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.9...v0.6.10
[0.6.9]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.8...v0.6.9
[0.6.8]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.7...v0.6.8
[0.6.7]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.6...v0.6.7
[0.6.6]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.5...v0.6.6
[0.6.5]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.4...v0.6.5
[0.6.4]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.3...v0.6.4
[0.6.3]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.2...v0.6.3
[0.6.2]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.1...v0.6.2
[0.6.1]: https://github.com/Automattic/jetpack-script-data/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-script-data/compare/v0.5.5...v0.6.0
[0.5.5]: https://github.com/Automattic/jetpack-script-data/compare/v0.5.4...v0.5.5
[0.5.4]: https://github.com/Automattic/jetpack-script-data/compare/v0.5.3...v0.5.4
[0.5.3]: https://github.com/Automattic/jetpack-script-data/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/Automattic/jetpack-script-data/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-script-data/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-script-data/compare/v0.4.4...v0.5.0
[0.4.4]: https://github.com/Automattic/jetpack-script-data/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/Automattic/jetpack-script-data/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/Automattic/jetpack-script-data/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/Automattic/jetpack-script-data/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-script-data/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Automattic/jetpack-script-data/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/Automattic/jetpack-script-data/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.9...v0.2.0
[0.1.9]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.8...v0.1.9
[0.1.8]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.7...v0.1.8
[0.1.7]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.6...v0.1.7
[0.1.6]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.5...v0.1.6
[0.1.5]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/Automattic/jetpack-script-data/compare/v0.1.0...v0.1.1
