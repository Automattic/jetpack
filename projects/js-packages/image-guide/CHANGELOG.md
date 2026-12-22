# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.0.2] - 2026-12-01
### Changed
- Update dependencies. [#55350]
- Update package dependencies. [#55595]

## [2.0.1] - 2026-11-17
### Changed
- Internal updates.

## [2.0.0] - 2026-11-06
### Added
- Support React 19.

### Changed
- Add @wordpress/data dependency and React peer dependencies.
- Update package dependencies.
- Use React to render the Image Guide overlay. Change setupImageGuideUI to return an object with an unmount method, and use the host's React, ReactDOM and JSX runtime in the built file. Prevent bubble entrances and label fades from replaying when a hidden container is shown again.

### Fixed
- Fix popup links to open in separate new tabs.

## [1.0.21] - 2026-09-28
### Changed
- Update package dependencies. [#52297]

## [1.0.20] - 2026-09-14
### Changed
- Update package dependencies. [#51399]

## [1.0.19] - 2026-08-14
### Changed
- Update package dependencies. [#50510] [#50751] [#50753] [#51008]

## [1.0.18] - 2026-06-26
### Changed
- Internal updates.

## [1.0.17] - 2026-06-24
### Changed
- Update package dependencies. [#49757] [#49831]

## [1.0.16] - 2026-06-10
### Changed
- Update package dependencies. [#49492]

## [1.0.15] - 2026-06-08
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Update package dependencies. [#48302] [#48695] [#48844] [#49012]

## [1.0.14] - 2026-04-13
### Changed
- Update package dependencies. [#47610] [#47799] [#47998]

## [1.0.13] - 2026-03-09
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. Required for enabling provenance. [#47149]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update package dependencies. [#47002] [#47099] [#47173] [#47229] [#47337] [#47498]

## [1.0.12] - 2026-01-26
### Changed
- Update package dependencies. [#46552]

## [1.0.11] - 2025-11-25
### Changed
- Update package dependencies. [#45958]

## [1.0.10] - 2025-11-11
### Changed
- Update package dependencies. [#45756]

## [1.0.9] - 2025-10-28
### Changed
- Update package dependencies. [#45652]

## [1.0.8] - 2025-10-14
### Changed
- Update package dependencies. [#45173] [#45241] [#45334]

## [1.0.7] - 2025-09-17
### Changed
- Update package dependencies. [#45097] [#45127]

## [1.0.6] - 2025-08-21
### Added
- Add `typecheck` script to ensure that TypeScript files are type-checked. [#44795]

## [1.0.5] - 2025-08-05
### Changed
- Internal updates.

## [1.0.4] - 2025-07-23
### Changed
- Update package dependencies. [#44356]

## [1.0.3] - 2025-07-08
### Changed
- Build with new React JSX transform. [#44128]
- Update package dependencies. [#44217]

## [1.0.2] - 2025-06-23
### Fixed
- Fix picking up images in WordPress admin bar. [#43964]

## [1.0.1] - 2025-06-11
### Changed
- Update package dependencies. [#43766]

## [1.0.0] - 2025-06-03
### Changed
- Update package dependencies. [#43734]

## [0.6.1] - 2025-05-15
### Changed
- Update package dependencies. [#43398] [#43400]

### Fixed
- Linting: Fix more Stylelint violations. [#43213]

## [0.6.0] - 2025-04-16
### Changed
- Adjust relative imports in TypeScript sources to use correct extensions after enabling TypeScript's new `rewriteRelativeImportExtensions` option. The built JS should be unaffected, so this is not a breaking change. [#42990]
- Update expensive image weight determining operation to happen only when necessary. [#43021]

## [0.5.20] - 2025-04-01
### Changed
- Update package dependencies. [#42762]

## [0.5.19] - 2025-03-18
### Changed
- Update package dependencies. [#42511]

## [0.5.18] - 2025-03-05
### Changed
- Update dependencies. [#42002]

## [0.5.17] - 2025-02-12
### Changed
- Updated package dependencies. [#41286]

## [0.5.16] - 2025-01-23
### Changed
- Internal updates.

## [0.5.15] - 2025-01-06
### Changed
- Updated package dependencies. [#40797]

## [0.5.14] - 2024-11-28
### Changed
- Updated package dependencies. [#40060]

## [0.5.13] - 2024-11-04
### Added
- Enable test coverage. [#39961]

### Changed
- Updated package dependencies. [#39898] [#39910]

## [0.5.12] - 2024-09-25
### Security
- Security: Fix XSS vulnerability. [#39507]

### Changed
- Updated package dependencies. [#39170]

## [0.5.11] - 2024-08-29
### Changed
- Updated package dependencies. [#38287]

### Fixed
- Fix: Handle uncaught exception for images with empty or no src attributes. [#39024]
- Fixed a bug where image guide would show up for svg images. [#38329]

## [0.5.10] - 2024-07-10
### Changed
- Updated package dependencies. [#38092]

## [0.5.9] - 2024-06-21
### Changed
- Updated package dependencies. [#37796] [#37830]

## [0.5.8] - 2024-03-29
### Changed
- Updated package dependencies. [#30684]

## [0.5.7] - 2024-03-15
### Changed
- Updated package dependencies. [#36142]

## [0.5.6] - 2024-02-22
### Changed
- Make build usable in projects using tsc with `moduleResolution` set to 'nodenext'. [#35453]
- Updated targets in build configuration to better match supported browsers. [#35764]

### Fixed
- Fix image name causing image to go outside details panel. [#35309]

## [0.5.5] - 2024-01-22
### Changed
- Updated package dependencies. [#34427]

## [0.5.4] - 2023-10-26
### Changed
- Updated package dependencies. [#32957] [#33567] [#33569]

## [0.5.3] - 2023-09-13
### Changed
- Updated package dependencies. [#32953]

## [0.5.2] - 2023-09-01
### Changed
- Updated package dependencies. [#31815] [#32605]
- Update tiny image check to treat images who's dimentions are missing as tiny. [#32144]

### Removed
- Remove unnecessary files from mirror repo and published package. [#32674]

### Fixed
- Handle zero dimensions in getOversizedRatio [#32548]

## [0.5.1] - 2023-07-11
### Fixed
- Image Guide: Fix for broken background-images causing the image guide not to load [#31792]

## [0.5.0] - 2023-07-07
### Added
- Boost: exclude small images from Image Size Analysis [#31504]

### Changed
- Return an error when an image is missing, instead of -1 by -1 dimensions. [#31632]

### Fixed
- Check response.url, not response.ok to verify a response worked [#31538]

## [0.4.0] - 2023-06-23
### Added
- Jetpack Boost: add a proxy to Image Guide so it can load remote images. [#31145]

### Fixed
- Improved image url validation for background image source. [#31410]

## 0.3.0 - 2023-05-11
### Changed
- Set `exports` in package.json. This will break directly requiring files from within the package in environments that respect `exports`. [#30313]
- Updated package dependencies. [#30264] [#30265] [#30294]

## 0.2.1 - 2023-04-06
### Changed
- Updated package dependencies. [#28609]

## 0.2.0 - 2023-01-19
### Changed
- Bundle the package to make it easy to consume [#28429]

### Fixed
- Clean up JavaScript eslint issues. [#28441]

## 0.1.2 - 2023-01-17
### Added
- Fixed an issue that would break the release process [#28186]

### Fixed
- Adding prepare script back to package.json, was needed for an ESlint test [#28103]

## 0.1.1 - 2022-12-26
### Added
- Turn on auto-publish [#28032]

### Removed
- Minor package.json change - removing private entry. [#28071]

## 0.1.0 - 2022-12-23
### Added
- Turn on auto-publish

### Removed
- Minor package.json change - removing private entry.

[2.0.2]: https://github.com/Automattic/jetpack-image-guide/compare/v2.0.1...v2.0.2
[2.0.1]: https://github.com/Automattic/jetpack-image-guide/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.21...v2.0.0
[1.0.21]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.20...v1.0.21
[1.0.20]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.19...v1.0.20
[1.0.19]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.18...v1.0.19
[1.0.18]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.17...v1.0.18
[1.0.17]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.16...v1.0.17
[1.0.16]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.15...v1.0.16
[1.0.15]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.14...v1.0.15
[1.0.14]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.13...v1.0.14
[1.0.13]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.12...v1.0.13
[1.0.12]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.11...v1.0.12
[1.0.11]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.10...v1.0.11
[1.0.10]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.9...v1.0.10
[1.0.9]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.8...v1.0.9
[1.0.8]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.7...v1.0.8
[1.0.7]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.6...v1.0.7
[1.0.6]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.5...v1.0.6
[1.0.5]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Automattic/jetpack-image-guide/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Automattic/jetpack-image-guide/compare/v0.6.1...v1.0.0
[0.6.1]: https://github.com/Automattic/jetpack-image-guide/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.20...v0.6.0
[0.5.20]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.19...v0.5.20
[0.5.19]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.18...v0.5.19
[0.5.18]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.17...v0.5.18
[0.5.17]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.16...v0.5.17
[0.5.16]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.15...v0.5.16
[0.5.15]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.14...v0.5.15
[0.5.14]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.13...v0.5.14
[0.5.13]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.12...v0.5.13
[0.5.12]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.11...v0.5.12
[0.5.11]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.10...v0.5.11
[0.5.10]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.9...v0.5.10
[0.5.9]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.8...v0.5.9
[0.5.8]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.7...v0.5.8
[0.5.7]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.6...v0.5.7
[0.5.6]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.5...v0.5.6
[0.5.5]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.4...v0.5.5
[0.5.4]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.3...v0.5.4
[0.5.3]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-image-guide/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-image-guide/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-image-guide/compare/v0.3.0...v0.4.0
