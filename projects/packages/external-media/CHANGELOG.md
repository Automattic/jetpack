# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.10.0] - 2026-12-28
### Changed
- Allow selecting up to 50 items at once in multi-select flows, and show a notice when the limit is reached instead of silently deselecting an item. [#54900]

## [0.9.20] - 2026-12-21
### Changed
- Update dependencies. [#56335]
- Update package dependencies. [#56457]

## [0.9.19] - 2026-12-17
### Security
- Google Photos: Validate the picker session id read from the browser cookie and encode it before building the session REST path.

## [0.9.18] - 2026-12-16
### Changed
- Update dependencies. [#56025]
- Update package dependencies. [#55217]

## [0.9.17] - 2026-12-07
### Changed
- Update package dependencies. [#55595] [#55619] [#55621]

## [0.9.16] - 2026-11-30
### Changed
- Update dependencies. [#55587]

## [0.9.15] - 2026-11-23
### Changed
- Update dependencies. [#55058]

## [0.9.14] - 2026-11-16
### Changed
- Update package dependencies. [#54703]

## [0.9.13] - 2026-11-09
### Changed
- Update dependencies. [#54497]
- Update package dependencies. [#54512]

## [0.9.12] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [0.9.11] - 2026-10-28
### Changed
- Google Photos: Use @wordpress/ui components for the connection, picker and album views. [#54097]
- Update package dependencies. [#54118]

## [0.9.10] - 2026-10-26
### Removed
- Google Photos: Remove the unused filters for the legacy, non-picker view. [#54046]

## [0.9.9] - 2026-10-19
### Changed
- Update dependencies. [#53618]
- Update package dependencies. [#53004]

## [0.9.8] - 2026-10-12
### Changed
- Update dependencies. [#53250]

### Fixed
- Google Photos: Show a reconnect prompt when the Google connection is rejected, explain when the Google account has no Google Photos set up, and start a new picker session when the saved one no longer exists. [#53303]

## [0.9.7] - 2026-10-05
### Changed
- Update package dependencies. [#52955] [#52999]

### Fixed
- Google Photos: Show an error with a retry option when the picker cannot be opened, instead of loading indefinitely. [#53076]
- Make the featured image picker fill the full width of the sidebar. [#52888]

## [0.9.6] - 2026-09-29
### Changed
- Update dependencies.

## [0.9.5] - 2026-09-28
### Fixed
- Fix the width of the Select Media button in narrow block placeholders, such as the Media & Text block. [#52631]

## [0.9.4] - 2026-09-21
### Changed
- Update package dependencies. [#52187]

### Fixed
- Rename the `mediaSource` Tracks prop to `media_source` so the event is no longer rejected at ingest. [#52415]

## [0.9.3] - 2026-09-15
### Changed
- Update dependencies. [#52269]

## [0.9.2] - 2026-09-09
### Changed
- Update dependencies.

## [0.9.1] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [0.9.0] - 2026-09-01
### Changed
- Update package dependencies. [#51303] [#51802]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.8.30] - 2026-08-20
### Changed
- Update package dependencies. [#50509]

## [0.8.29] - 2026-08-03
### Changed
- Update dependencies.

## [0.8.28] - 2026-07-27
### Changed
- Update dependencies. [#50719]
- Update package dependencies. [#50751]

## [0.8.27] - 2026-07-20
### Changed
- Update package dependencies. [#50510] [#50529]

## [0.8.26] - 2026-07-13
### Changed
- Update package dependencies. [#49272]

## [0.8.25] - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183]

## [0.8.24] - 2026-06-29
### Changed
- Internal updates.

## [0.8.23] - 2026-06-25
### Changed
- Update package dependencies. [#49831]

## [0.8.22] - 2026-06-22
### Changed
- Update package dependencies. [#49631] [#49691] [#49757]

## [0.8.21] - 2026-06-15
### Changed
- Update package dependencies. [#49273]

## [0.8.20] - 2026-06-08
### Changed
- Update dependencies. [#49354]

## [0.8.19] - 2026-06-01
### Changed
- Update package dependencies. [#48404]

## [0.8.18] - 2026-05-25
### Changed
- Update package dependencies. [#48405]

## [0.8.17] - 2026-05-19
### Changed
- Exclude development files from production builds. [#47365]
- Update dependencies. [#48778]

## [0.8.16] - 2026-05-11
### Changed
- Update dependencies.

## [0.8.15] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.8.14] - 2026-04-27
### Changed
- Update dependencies.

## [0.8.13] - 2026-04-20
### Changed
- Update package dependencies. [#48106] [#48141]

## [0.8.12] - 2026-04-15
### Changed
- Update package dependencies. [#47907]

### Fixed
- Media Library: Fix Import Media button styling for WordPress 7.0. [#48083]

## [0.8.11] - 2026-04-13
### Changed
- Update package dependencies. [#47890]

## [0.8.10] - 2026-04-06
### Changed
- Update package dependencies. [#47899]

### Fixed
- External Media: Ensure that the new WordPress "Embed video from URL" option appears in the Cover block options alongside Jetpack's External Media options. [#47819]

## [0.8.9] - 2026-03-30
### Changed
- Update dependencies.

## [0.8.8] - 2026-03-23
### Changed
- Update package dependencies. [#47684]

## [0.8.7] - 2026-03-16
### Changed
- Update dependencies. [#47472]

## [0.8.6] - 2026-03-09
### Changed
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update package dependencies. [#47496]

## [0.8.5] - 2026-03-02
### Changed
- Update dependencies.

## [0.8.4] - 2026-02-26
### Changed
- Update package dependencies. [#47300]

## [0.8.3] - 2026-02-23
### Changed
- Update package dependencies. [#47173]

## [0.8.2] - 2026-02-16
### Changed
- Update package dependencies. [#47099]

### Fixed
- Compatibility: Clean up deprecated CSS. [#47067]

## [0.8.1] - 2026-02-10
### Changed
- Update dependencies. [#46931] [#47002]

### Fixed
- External Media: Pass media props to MediaSources during replace flow. [#46881]

## [0.8.0] - 2026-02-02
### Changed
- Update package dependencies. [#46854]

### Removed
- Remove support for WordPress <6.8. [#46843]

## [0.7.5] - 2026-01-26
### Changed
- Update package dependencies. [#46716]

## [0.7.4] - 2026-01-19
### Changed
- Update package dependencies. [#46552] [#46647]

## [0.7.3] - 2026-01-12
### Changed
- Update package dependencies. [#46456]

## [0.7.2] - 2026-01-06
### Changed
- Update dependencies.

## [0.7.1] - 2025-12-22
### Changed
- Update dependencies. [#46381]

## [0.7.0] - 2025-12-15
### Added
- Support external media in replace flow. [#45841]

## [0.6.0] - 2025-12-08
### Added
- Add filter for adding custom sources to the media sources dropdown. [#46131]

### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]

## [0.5.14] - 2025-12-01
### Changed
- Update package dependencies. [#46143]

## [0.5.13] - 2025-11-24
### Changed
- Update dependencies. [#46031]

## [0.5.12] - 2025-11-18
### Changed
- Update dependencies.

## [0.5.11] - 2025-11-17
### Changed
- Update package dependencies. [#45915]

## [0.5.10] - 2025-11-10
### Changed
- Update dependencies.

## [0.5.9] - 2025-11-03
### Changed
- Update package dependencies. [#45652]

## [0.5.8] - 2025-10-27
### Removed
- GutenbergKit: Disable problematic media providers. [#45461]

## [0.5.7] - 2025-10-20
### Changed
- External media: Prevent site editor performance issues by bringing back previous script enqueue approach. [#45546]
- Update dependencies. [#45488]

## [0.5.6] - 2025-10-06
### Changed
- Update package dependencies. [#45334]

## [0.5.5] - 2025-09-29
### Changed
- Update dependencies.

## [0.5.4] - 2025-09-22
### Fixed
- Fix lints. [#45242]

## [0.5.3] - 2025-09-19
### Changed
- Update package dependencies. [#45173] [#45229]

## [0.5.2] - 2025-09-15
### Changed
- Update dependencies.

## [0.5.1] - 2025-09-08
### Changed
- Update package dependencies. [#45027] [#45097]

## [0.5.0] - 2025-09-01
### Added
- Media Settings: Add Google Photos connection. [#44825]

## [0.4.11] - 2025-08-25
### Changed
- Update dependencies. [#44934]

## [0.4.10] - 2025-08-18
### Added
- Add `typecheck` script to ensure that TypeScript files are type-checked. [#44795]

## [0.4.9] - 2025-08-14
### Changed
- Update package dependencies. [#44701]

## [0.4.8] - 2025-08-11
### Changed
- Update package dependencies. [#44677]

## [0.4.7] - 2025-08-04
### Changed
- Update dependencies. [#44551]

## [0.4.6] - 2025-07-28
### Changed
- Internal updates.

## [0.4.5] - 2025-07-21
### Changed
- Update package dependencies. [#44356]

## [0.4.4] - 2025-07-14
### Changed
- Update dependencies. [#44229]

## [0.4.3] - 2025-07-07
### Changed
- Update package dependencies. [#44148] [#44151]

## [0.4.2] - 2025-06-30
### Changed
- Update dependencies.

## [0.4.1] - 2025-06-24
### Changed
- Update dependencies.

## [0.4.0] - 2025-06-23
### Changed
- Scripts: Change imports for hosting checks. [#43972]
- Update package dependencies. [#44020]

## [0.3.14] - 2025-06-16
### Changed
- Update dependencies. [#43878]

## [0.3.13] - 2025-06-05
### Changed
- Update package dependencies. [#43734]

## [0.3.12] - 2025-06-02
### Changed
- Internal updates.

## [0.3.11] - 2025-05-26
### Changed
- Update package dependencies. [#43514] [#43578]

## [0.3.10] - 2025-05-19
### Changed
- Update package dependencies. [#43398]

## [0.3.9] - 2025-05-15
### Changed
- Update dependencies.

## [0.3.8] - 2025-05-12
### Changed
- Stable release management: Do not ship source files. [#43310]
- Update package dependencies. [#43400]

## [0.3.7] - 2025-05-05
### Changed
- Update package dependencies. [#43326]

### Fixed
- Linting: Address final rules in WordPress Stylelint config. [#43296]

## [0.3.6] - 2025-04-28
### Fixed
- Linting: Fix more Stylelint violations. [#43213]

## [0.3.5] - 2025-04-21
### Fixed
- Scripts: Prevent console warnings by ensuring styles are correctly added to iframe. [#42985]

## [0.3.4] - 2025-04-14
### Fixed
- Linting: Update stylesheets to use WordPress rules for fonts and colors. [#42920] [#42928]

## [0.3.3] - 2025-04-07
### Changed
- Linting: First pass of style coding standards. [#42734]
- Update dependencies. [#42820]
- Update package dependencies. [#42809]

## [0.3.2] - 2025-03-31
### Changed
- Update dependencies. [#42678]

### Fixed
- Components: Prevent deprecation notices by adding `__next40pxDefaultSize` to controls. [#42677]

## [0.3.1] - 2025-03-24
### Changed
- Update dependencies. [#42565]

## [0.3.0] - 2025-03-18
### Changed
- Update package dependencies. [#42511]

### Fixed
- Jetpack App: Fix uploader spacing. [#42472]

## [0.2.6] - 2025-03-17
### Changed
- Update dependencies. [#42498]

## [0.2.5] - 2025-03-12
### Changed
- Internal updates.

## [0.2.4] - 2025-03-10
### Changed
- Internal updates.

## [0.2.3] - 2025-03-03
### Changed
- Update package dependencies. [#42163]

## [0.2.2] - 2025-02-24
### Changed
- Update dependencies.

## [0.2.1] - 2025-02-17
### Changed
- Update dependencies.

## [0.2.0] - 2025-02-11
### Added
- Untangle Calypso Media Page: Enable the feature. [#41628]

## 0.1.0 - 2025-02-10
### Added
- Add external media modal on the Media Import page. [#41282]
- Add Import button in Media Library. [#41544]
- Add track events to the Import page and modal. [#41592]
- Initial version. [#41078]
- Media Library: Add track events for upload from URL feature. [#41620]
- Media Library: Add track event to the Import Media button. [#41626]

### Changed
- Update styles of the external media modal. [#41303]

### Fixed
- Fix the button size in the editor for Gutenberg 18 or below. [#41619]
- Media Library: Fix the Import Media button color in some color schemes. [#41664]

[0.10.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.20...v0.10.0
[0.9.20]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.19...v0.9.20
[0.9.19]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.18...v0.9.19
[0.9.18]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.17...v0.9.18
[0.9.17]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.16...v0.9.17
[0.9.16]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.15...v0.9.16
[0.9.15]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.14...v0.9.15
[0.9.14]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.13...v0.9.14
[0.9.13]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.12...v0.9.13
[0.9.12]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.11...v0.9.12
[0.9.11]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.10...v0.9.11
[0.9.10]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.9...v0.9.10
[0.9.9]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.8...v0.9.9
[0.9.8]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.7...v0.9.8
[0.9.7]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.6...v0.9.7
[0.9.6]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.5...v0.9.6
[0.9.5]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.4...v0.9.5
[0.9.4]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.3...v0.9.4
[0.9.3]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.2...v0.9.3
[0.9.2]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.1...v0.9.2
[0.9.1]: https://github.com/Automattic/jetpack-external-media/compare/v0.9.0...v0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.30...v0.9.0
[0.8.30]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.29...v0.8.30
[0.8.29]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.28...v0.8.29
[0.8.28]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.27...v0.8.28
[0.8.27]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.26...v0.8.27
[0.8.26]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.25...v0.8.26
[0.8.25]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.24...v0.8.25
[0.8.24]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.23...v0.8.24
[0.8.23]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.22...v0.8.23
[0.8.22]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.21...v0.8.22
[0.8.21]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.20...v0.8.21
[0.8.20]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.19...v0.8.20
[0.8.19]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.18...v0.8.19
[0.8.18]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.17...v0.8.18
[0.8.17]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.16...v0.8.17
[0.8.16]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.15...v0.8.16
[0.8.15]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.14...v0.8.15
[0.8.14]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.13...v0.8.14
[0.8.13]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.12...v0.8.13
[0.8.12]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.11...v0.8.12
[0.8.11]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.10...v0.8.11
[0.8.10]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.9...v0.8.10
[0.8.9]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.8...v0.8.9
[0.8.8]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.7...v0.8.8
[0.8.7]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.6...v0.8.7
[0.8.6]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.5...v0.8.6
[0.8.5]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.4...v0.8.5
[0.8.4]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.3...v0.8.4
[0.8.3]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/Automattic/jetpack-external-media/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.7.5...v0.8.0
[0.7.5]: https://github.com/Automattic/jetpack-external-media/compare/v0.7.4...v0.7.5
[0.7.4]: https://github.com/Automattic/jetpack-external-media/compare/v0.7.3...v0.7.4
[0.7.3]: https://github.com/Automattic/jetpack-external-media/compare/v0.7.2...v0.7.3
[0.7.2]: https://github.com/Automattic/jetpack-external-media/compare/v0.7.1...v0.7.2
[0.7.1]: https://github.com/Automattic/jetpack-external-media/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.14...v0.6.0
[0.5.14]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.13...v0.5.14
[0.5.13]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.12...v0.5.13
[0.5.12]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.11...v0.5.12
[0.5.11]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.10...v0.5.11
[0.5.10]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.9...v0.5.10
[0.5.9]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.8...v0.5.9
[0.5.8]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.7...v0.5.8
[0.5.7]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.6...v0.5.7
[0.5.6]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.5...v0.5.6
[0.5.5]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.4...v0.5.5
[0.5.4]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.3...v0.5.4
[0.5.3]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-external-media/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.11...v0.5.0
[0.4.11]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.10...v0.4.11
[0.4.10]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.9...v0.4.10
[0.4.9]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.8...v0.4.9
[0.4.8]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.7...v0.4.8
[0.4.7]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.6...v0.4.7
[0.4.6]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.5...v0.4.6
[0.4.5]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.4...v0.4.5
[0.4.4]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/Automattic/jetpack-external-media/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.14...v0.4.0
[0.3.14]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.13...v0.3.14
[0.3.13]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.12...v0.3.13
[0.3.12]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.11...v0.3.12
[0.3.11]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.10...v0.3.11
[0.3.10]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.9...v0.3.10
[0.3.9]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.8...v0.3.9
[0.3.8]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.7...v0.3.8
[0.3.7]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.6...v0.3.7
[0.3.6]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.5...v0.3.6
[0.3.5]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.4...v0.3.5
[0.3.4]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.3...v0.3.4
[0.3.3]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-external-media/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.2.6...v0.3.0
[0.2.6]: https://github.com/Automattic/jetpack-external-media/compare/v0.2.5...v0.2.6
[0.2.5]: https://github.com/Automattic/jetpack-external-media/compare/v0.2.4...v0.2.5
[0.2.4]: https://github.com/Automattic/jetpack-external-media/compare/v0.2.3...v0.2.4
[0.2.3]: https://github.com/Automattic/jetpack-external-media/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/Automattic/jetpack-external-media/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/Automattic/jetpack-external-media/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-external-media/compare/v0.1.0...v0.2.0
