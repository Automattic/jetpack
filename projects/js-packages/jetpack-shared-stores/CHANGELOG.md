# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.32] - 2026-12-28
### Changed
- Internal updates.

## [0.2.31] - 2026-12-21
### Changed
- Update dependencies.

## [0.2.30] - 2026-12-16
### Changed
- Update package dependencies. [#55217]

## [0.2.29] - 2026-12-10
### Changed
- Update dependencies.

## [0.2.28] - 2026-12-07
### Changed
- Update dependencies.

## [0.2.27] - 2026-12-04
### Changed
- Update package dependencies. [#55619] [#55621]

## [0.2.26] - 2026-12-01
### Changed
- Update dependencies.

## [0.2.25] - 2026-11-23
### Changed
- Update dependencies.

## [0.2.24] - 2026-11-16
### Changed
- Update package dependencies. [#54703]

### Fixed
- Keep module and plan stores intact when another script on the page bundles its own copy of the package. [#54655]

## [0.2.23] - 2026-11-04
### Changed
- Update package dependencies. [#54512]

## [0.2.22] - 2026-11-03
### Changed
- Update package dependencies. [#54391]

## [0.2.21] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [0.2.20] - 2026-10-28
### Changed
- Update dependencies.

## [0.2.19] - 2026-10-26
### Fixed
- Modules store: Retry loading the module list after a rate-limited or unreadable response, so a module switch survives one or two rate-limited refreshes. [#53988]

## [0.2.18] - 2026-10-20
### Changed
- Internal updates.

## [0.2.17] - 2026-10-19
### Changed
- Update package dependencies. [#53806]

## [0.2.16] - 2026-10-15
### Changed
- Update package dependencies. [#53004]

## [0.2.15] - 2026-10-14
### Changed
- Update dependencies.

## [0.2.14] - 2026-10-12
### Changed
- Update dependencies.

## [0.2.13] - 2026-10-06
### Changed
- Update dependencies.

## [0.2.12] - 2026-10-05
### Changed
- Update dependencies.

## [0.2.11] - 2026-09-28
### Changed
- Internal updates.

## [0.2.10] - 2026-09-23
### Changed
- Update dependencies.

## [0.2.9] - 2026-09-18
### Changed
- Update package dependencies. [#52187]

## [0.2.8] - 2026-09-15
### Changed
- Update package dependencies. [#52297]

## [0.2.7] - 2026-09-14
### Changed
- Update dependencies.

## [0.2.6] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [0.2.5] - 2026-09-01
### Changed
- Declare react-dom, which @wordpress/element now requires as a peer dependency. [#51303]
- Update package dependencies. [#51802]

## [0.2.4] - 2026-08-06
### Changed
- Update dependencies.

## [0.2.3] - 2026-07-31
### Changed
- Update dependencies.

## [0.2.2] - 2026-07-27
### Changed
- Update dependencies.

## [0.2.1] - 2026-07-22
### Changed
- Update dependencies.

## [0.2.0] - 2026-07-20
### Added
- Export mapAiFeatureResponseToAiFeatureProps from the package barrel so consumers can hydrate the wordpress-com/plans store from a server-side preload of the ai-assistant-feature payload. [#50494]

### Changed
- Update package dependencies. [#50510] [#50529]

## [0.1.5] - 2026-07-13
### Changed
- Update dependencies.

## [0.1.4] - 2026-07-09
### Changed
- Update dependencies.

## [0.1.3] - 2026-07-06
### Changed
- Use store objects instead of string IDs. [#49810]
- Update package dependencies. [#50097] [#50183]

## [0.1.2] - 2026-06-26
### Changed
- Internal updates.

## [0.1.1] - 2026-06-23
### Changed
- Update dependencies.

## 0.1.0 - 2026-06-22
### Added
- Add dedicated package for the externalized `jetpack-modules` and `wordpress-com/plans` data stores. [#49494]

### Changed
- Update package dependencies. [#49757]

[0.2.32]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.31...v0.2.32
[0.2.31]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.30...v0.2.31
[0.2.30]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.29...v0.2.30
[0.2.29]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.28...v0.2.29
[0.2.28]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.27...v0.2.28
[0.2.27]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.26...v0.2.27
[0.2.26]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.25...v0.2.26
[0.2.25]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.24...v0.2.25
[0.2.24]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.23...v0.2.24
[0.2.23]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.22...v0.2.23
[0.2.22]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.21...v0.2.22
[0.2.21]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.20...v0.2.21
[0.2.20]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.19...v0.2.20
[0.2.19]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.18...v0.2.19
[0.2.18]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.17...v0.2.18
[0.2.17]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.16...v0.2.17
[0.2.16]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.15...v0.2.16
[0.2.15]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.14...v0.2.15
[0.2.14]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.13...v0.2.14
[0.2.13]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.12...v0.2.13
[0.2.12]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.11...v0.2.12
[0.2.11]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.10...v0.2.11
[0.2.10]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.9...v0.2.10
[0.2.9]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.8...v0.2.9
[0.2.8]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.7...v0.2.8
[0.2.7]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.6...v0.2.7
[0.2.6]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.5...v0.2.6
[0.2.5]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.4...v0.2.5
[0.2.4]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.3...v0.2.4
[0.2.3]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.1.5...v0.2.0
[0.1.5]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/Automattic/jetpack-shared-stores/compare/v0.1.0...v0.1.1
