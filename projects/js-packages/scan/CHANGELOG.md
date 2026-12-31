# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.12] - 2026-12-28
### Changed
- Internal updates.

## [1.5.11] - 2026-12-21
### Changed
- Update dependencies.

## [1.5.10] - 2026-12-17
### Changed
- Update dependencies. [#56335]

## [1.5.9] - 2026-12-16
### Changed
- Update package dependencies. [#55217]

## [1.5.8] - 2026-12-10
### Changed
- Update dependencies. [#56025]

## [1.5.7] - 2026-12-07
### Changed
- Update dependencies. [#55644]
- Update package dependencies. [#55621]

### Fixed
- Show the version an automatic update will install in the fix description. [#55543]

## [1.5.6] - 2026-11-30
### Changed
- Update dependencies. [#55587]

## [1.5.5] - 2026-11-23
### Changed
- Update dependencies. [#55058]

## [1.5.4] - 2026-11-16
### Changed
- Update dependencies.

## [1.5.3] - 2026-11-06
### Added
- Add lastScanFailed to the ScanStatus type.

### Changed
- Describe the threat fixer button status to screen readers.
- Sort a threat with no severity just above Low instead of below it.
- Update package dependencies.
- Use the design system tooltip for the threat fixer button.

### Fixed
- Show no severity badge for a threat without a severity, instead of labeling it Low.

## [1.5.2] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [1.5.1] - 2026-10-28
### Changed
- Update dependencies.

## [1.5.0] - 2026-10-26
### Added
- Support React 19. [#53882]

### Changed
- Update package dependencies. [#53951]

### Fixed
- Threats list: Show a default icon for threats of an unknown type instead of crashing the list layout. [#53818]

## [1.4.25] - 2026-10-19
### Changed
- Update package dependencies. [#53004] [#53806]

### Fixed
- Threats data views: Stop requesting two stylesheets that do not exist on pages built with wp-build. [#53565]

## [1.4.24] - 2026-10-12
### Changed
- Update dependencies. [#53250]

## [1.4.23] - 2026-10-05
### Changed
- Internal updates.

## [1.4.22] - 2026-09-29
### Changed
- Internal updates.

## [1.4.21] - 2026-09-28
### Changed
- Update dependencies. [#52691]

## [1.4.20] - 2026-09-21
### Changed
- Update package dependencies. [#52187]

## [1.4.19] - 2026-09-15
### Changed
- Update dependencies. [#52269]
- Update package dependencies. [#52297]

## [1.4.18] - 2026-09-09
### Changed
- Internal updates.

## [1.4.17] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [1.4.16] - 2026-09-01
### Changed
- Update package dependencies. [#51303] [#51802]

## [1.4.15] - 2026-08-20
### Changed
- Update dependencies. [#51407]

## [1.4.14] - 2026-08-10
### Changed
- Update package dependencies. [#50509]

## [1.4.13] - 2026-08-03
### Changed
- Update dependencies.

## [1.4.12] - 2026-07-27
### Changed
- Update dependencies. [#50719]

## [1.4.11] - 2026-07-20
### Changed
- Update package dependencies. [#50510] [#50529]

## [1.4.10] - 2026-07-13
### Changed
- Update package dependencies. [#49272]

### Removed
- Remove test files from published package. [#50418]

## [1.4.9] - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183] [#50212]

## [1.4.8] - 2026-06-29
### Changed
- Update dependencies. [#50001]

## [1.4.7] - 2026-06-25
### Changed
- Update dependencies. [#49857]

## [1.4.6] - 2026-06-22
### Changed
- Update dependencies. [#49641]
- Update package dependencies. [#49691]

## [1.4.5] - 2026-06-15
### Changed
- Update package dependencies. [#49273]

## [1.4.4] - 2026-06-08
### Changed
- Update dependencies. [#49354]

## [1.4.3] - 2026-06-01
### Changed
- Update package dependencies. [#48404]

## [1.4.2] - 2026-05-25
### Changed
- Replace internal `ContextualUpgradeTrigger` upgrade prompts with `@wordpress/ui` `Notice` composition. [#48909]
- Update package dependencies. [#48405] [#49012]

## [1.4.1] - 2026-05-19
### Changed
- Update package dependencies. [#48696]

## [1.4.0] - 2026-05-11
### Added
- ThreatsDataViews: Accept `RenderFixModal`, `RenderIgnoreModal`, and `RenderUnignoreModal` props so consumers can route row actions through DataViews-managed confirmation modals. [#48458]
- ThreatsDataViews: Add an optional `empty` prop that's forwarded to the underlying `DataViews` so consumers can render their own empty-state node instead of DataViews' built-in "no items" body. [#48458]
- ThreatsDataViews: Add an optional `onTrackEvent` callback for DataViews-canonical view transition events. [#48458]
- ThreatsDataViews: Add an optional `persistKey` prop to persist filters, sort, search, pagination, and layout in local storage. [#48458]
- ThreatsDataViews: Add an optional `RenderViewModal` prop for always-available threat detail views. [#48458]
- ThreatsDataViews: Add an optional `showStatusFilter` prop so consumers that already filter by status can hide the in-table active/history toggle. [#48458]

### Changed
- Badge: Migrated usages to @wordpress/ui Badge. [#48156]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Scan Package: Switch the package to source exports so consumers resolve `@automattic/jetpack-scan` directly to `./src/index.ts`. [#48458]
- ThreatsDataViews: Anchor the DataViews empty body to `calc(100vh - 320px)` so consumers get a full-height empty state without wiring a custom flex chain. [#48458]
- Update package dependencies. [#47907] [#48106] [#48126] [#48141] [#48346]

## [1.3.0] - 2026-04-11
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. Required for enabling provenance. [#47149]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update DataViews dependency. [#46973]
- Update dependencies. [#47038] [#47472]
- Update package dependencies. [#47285] [#47300] [#47309] [#47684] [#47719] [#47799] [#47870] [#47890]

## [1.2.2] - 2026-02-04
### Changed
- Update package dependencies. [#45914] [#46143] [#46244] [#46362] [#46363] [#46430] [#46456] [#46647] [#46853] [#46854] [#46905]

### Removed
- Remove peer dependency on `@wordpress/i18n`, as it already has a non-peer dependency on the package. [#46167]

### Fixed
- `react` and `react-dom` should be peer dependencies, not direct dependencies. [#46167]

## [1.2.1] - 2025-11-21
### Changed
- Replace icons removed from @wordpress/icons with alternatives. [#45760]
- Update dependencies. [#45488]
- Update package dependencies. [#45551] [#45652] [#45735] [#45737] [#45915] [#45958] [#46022]

## [1.2.0] - 2025-10-10
### Added
- Add missing types. [#44787]

### Changed
- Update @wordpress/dataviews package. [#44376] [#45012] [#45213]
- Update package dependencies. [#44677] [#44701] [#45027] [#45097] [#45229] [#45335] [#45428]

## [1.1.0] - 2025-07-30
### Added
- Add UI confirmation via text box when deleting an extension via delete-fixer so that the user is fully aware that it may break their site. [#44521]

### Changed
- Update dependencies. [#44214]

## [1.0.2] - 2025-07-03
### Changed
- Update package dependencies. [#44148]

## [1.0.1] - 2025-06-05
### Changed
- Update package dependencies. [#43766]

## [1.0.0] - 2025-06-03
### Added
- Add threat components. [#41654]

### Changed
- Adjust relative imports in TypeScript sources to use correct extensions after enabling TypeScript's new `rewriteRelativeImportExtensions` option. The built JS should be unaffected, so this is not a breaking change. [#42990]
- Code: First pass of style coding standards. [#42734]
- Update package dependencies. [#42762] [#42806] [#42809] [#43326] [#43578] [#43711] [#43718]

### Fixed
- Code: Update stylesheets to use WordPress font styles. [#42928]
- Fixed TS type checking in the monorepo [#42817]

## [0.5.9] - 2025-03-18
### Changed
- Update package dependencies. [#42509]

## [0.5.8] - 2025-03-03
### Changed
- Update package dependencies. [#42163]

## [0.5.7] - 2025-02-24
### Changed
- Update package dependencies. [#41955]

## [0.5.6] - 2025-02-05
### Changed
- Updated package dependencies. [#41491] [#41577]

## [0.5.5] - 2025-01-23
### Changed
- Internal updates.

## [0.5.4] - 2025-01-20
### Changed
- Updated package dependencies. [#41099]

## [0.5.3] - 2025-01-06
### Changed
- Updated package dependencies. [#40798] [#40810] [#40841]

## [0.5.2] - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

## [0.5.1] - 2024-12-09
### Changed
- Internal updates.

## [0.5.0] - 2024-12-04
### Added
- Added more types for working with scan results. [#40399]

### Changed
- Updated package dependencies. [#40363]

## [0.4.1] - 2024-11-28
### Fixed
- Fix package build. [#40299]

## [0.4.0] - 2024-11-26
### Added
- Adds utility for retrieving a detailed action description [#40214]

## [0.3.0] - 2024-11-25
### Added
- Adds utilities for retrieving fixer messaging [#40197]

### Changed
- Updated package dependencies. [#40288]

## [0.2.0] - 2024-11-14
### Added
- Adds fixer utility functions [#40111]

## 0.1.0 - 2024-11-11
### Added
- Added threat and fixer types. [#39754]
- Enable test coverage. [#39961]
- Initial version [#34818]

### Changed
- Make build usable in projects using tsc with `moduleResolution` set to 'nodenext'. [#35453]
- Updated package dependencies. [#35384] [#35385] [#35608] [#35793] [#36095] [#36097] [#36142] [#36143] [#36325] [#36539] [#36585] [#36756] [#36760] [#36761] [#37147] [#37148] [#37160] [#37379] [#37382] [#37669] [#37779] [#37796] [#38132] [#38662] [#38665] [#38893] [#39004] [#39176] [#39302] [#39332] [#39594] [#39669] [#39707] [#39999] [#40000] [#40060]

### Removed
- Updated dependencies. [#39754]

[1.5.12]: https://github.com/Automattic/jetpack-scan/compare/v1.5.11...v1.5.12
[1.5.11]: https://github.com/Automattic/jetpack-scan/compare/v1.5.10...v1.5.11
[1.5.10]: https://github.com/Automattic/jetpack-scan/compare/v1.5.9...v1.5.10
[1.5.9]: https://github.com/Automattic/jetpack-scan/compare/v1.5.8...v1.5.9
[1.5.8]: https://github.com/Automattic/jetpack-scan/compare/v1.5.7...v1.5.8
[1.5.7]: https://github.com/Automattic/jetpack-scan/compare/v1.5.6...v1.5.7
[1.5.6]: https://github.com/Automattic/jetpack-scan/compare/v1.5.5...v1.5.6
[1.5.5]: https://github.com/Automattic/jetpack-scan/compare/v1.5.4...v1.5.5
[1.5.4]: https://github.com/Automattic/jetpack-scan/compare/v1.5.3...v1.5.4
[1.5.3]: https://github.com/Automattic/jetpack-scan/compare/v1.5.2...v1.5.3
[1.5.2]: https://github.com/Automattic/jetpack-scan/compare/v1.5.1...v1.5.2
[1.5.1]: https://github.com/Automattic/jetpack-scan/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/Automattic/jetpack-scan/compare/v1.4.25...v1.5.0
[1.4.25]: https://github.com/Automattic/jetpack-scan/compare/v1.4.24...v1.4.25
[1.4.24]: https://github.com/Automattic/jetpack-scan/compare/v1.4.23...v1.4.24
[1.4.23]: https://github.com/Automattic/jetpack-scan/compare/v1.4.22...v1.4.23
[1.4.22]: https://github.com/Automattic/jetpack-scan/compare/v1.4.21...v1.4.22
[1.4.21]: https://github.com/Automattic/jetpack-scan/compare/v1.4.20...v1.4.21
[1.4.20]: https://github.com/Automattic/jetpack-scan/compare/v1.4.19...v1.4.20
[1.4.19]: https://github.com/Automattic/jetpack-scan/compare/v1.4.18...v1.4.19
[1.4.18]: https://github.com/Automattic/jetpack-scan/compare/v1.4.17...v1.4.18
[1.4.17]: https://github.com/Automattic/jetpack-scan/compare/v1.4.16...v1.4.17
[1.4.16]: https://github.com/Automattic/jetpack-scan/compare/v1.4.15...v1.4.16
[1.4.15]: https://github.com/Automattic/jetpack-scan/compare/v1.4.14...v1.4.15
[1.4.14]: https://github.com/Automattic/jetpack-scan/compare/v1.4.13...v1.4.14
[1.4.13]: https://github.com/Automattic/jetpack-scan/compare/v1.4.12...v1.4.13
[1.4.12]: https://github.com/Automattic/jetpack-scan/compare/v1.4.11...v1.4.12
[1.4.11]: https://github.com/Automattic/jetpack-scan/compare/v1.4.10...v1.4.11
[1.4.10]: https://github.com/Automattic/jetpack-scan/compare/v1.4.9...v1.4.10
[1.4.9]: https://github.com/Automattic/jetpack-scan/compare/v1.4.8...v1.4.9
[1.4.8]: https://github.com/Automattic/jetpack-scan/compare/v1.4.7...v1.4.8
[1.4.7]: https://github.com/Automattic/jetpack-scan/compare/v1.4.6...v1.4.7
[1.4.6]: https://github.com/Automattic/jetpack-scan/compare/v1.4.5...v1.4.6
[1.4.5]: https://github.com/Automattic/jetpack-scan/compare/v1.4.4...v1.4.5
[1.4.4]: https://github.com/Automattic/jetpack-scan/compare/v1.4.3...v1.4.4
[1.4.3]: https://github.com/Automattic/jetpack-scan/compare/v1.4.2...v1.4.3
[1.4.2]: https://github.com/Automattic/jetpack-scan/compare/v1.4.1...v1.4.2
[1.4.1]: https://github.com/Automattic/jetpack-scan/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/Automattic/jetpack-scan/compare/v1.3.0...v1.4.0
[1.3.0]: https://github.com/Automattic/jetpack-scan/compare/v1.2.2...v1.3.0
[1.2.2]: https://github.com/Automattic/jetpack-scan/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/Automattic/jetpack-scan/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/Automattic/jetpack-scan/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/Automattic/jetpack-scan/compare/v1.0.2...v1.1.0
[1.0.2]: https://github.com/Automattic/jetpack-scan/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Automattic/jetpack-scan/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Automattic/jetpack-scan/compare/v0.5.9...v1.0.0
[0.5.9]: https://github.com/Automattic/jetpack-scan/compare/v0.5.8...v0.5.9
[0.5.8]: https://github.com/Automattic/jetpack-scan/compare/v0.5.7...v0.5.8
[0.5.7]: https://github.com/Automattic/jetpack-scan/compare/v0.5.6...v0.5.7
[0.5.6]: https://github.com/Automattic/jetpack-scan/compare/v0.5.5...v0.5.6
[0.5.5]: https://github.com/Automattic/jetpack-scan/compare/v0.5.4...v0.5.5
[0.5.4]: https://github.com/Automattic/jetpack-scan/compare/v0.5.3...v0.5.4
[0.5.3]: https://github.com/Automattic/jetpack-scan/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/Automattic/jetpack-scan/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-scan/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-scan/compare/v0.4.1...v0.5.0
[0.4.1]: https://github.com/Automattic/jetpack-scan/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-scan/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Automattic/jetpack-scan/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-scan/compare/v0.1.0...v0.2.0
