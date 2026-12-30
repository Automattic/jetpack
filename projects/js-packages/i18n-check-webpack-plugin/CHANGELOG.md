# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.55] - 2026-12-28
### Changed
- Internal updates.

## [1.1.54] - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## [1.1.53] - 2026-12-02
### Changed
- Update package dependencies. [#55619]

## [1.1.52] - 2026-12-01
### Changed
- Update package dependencies. [#55595]

## [1.1.51] - 2026-11-23
### Fixed
- Use the compilation's `webpack` instance rather than requiring our own copy. This reduces the risk of duplicate classes and such with pnpm-style peer dependencies. [#54066]

## [1.1.50] - 2026-11-16
### Changed
- Update package dependencies. [#54703]

## [1.1.49] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## [1.1.48] - 2026-10-20
### Changed
- Internal updates.

## [1.1.47] - 2026-10-19
### Changed
- Update package dependencies. [#53806]

## [1.1.46] - 2026-10-05
### Changed
- Update package dependencies. [#52999]

## [1.1.45] - 2026-09-15
### Changed
- Update package dependencies. [#52297]

## [1.1.44] - 2026-07-27
### Changed
- Update package dependencies. [#50751]

## [1.1.43] - 2026-06-23
### Changed
- Update package dependencies. [#49831]

## [1.1.42] - 2026-06-22
### Changed
- Update package dependencies. [#49757]

## [1.1.41] - 2026-06-15
### Changed
- Update package dependencies. [#49631]

## [1.1.40] - 2026-06-08
### Changed
- Internal updates.

## [1.1.39] - 2026-06-03
### Changed
- Internal updates.

## [1.1.38] - 2026-05-21
### Changed
- Update package dependencies. [#49012]

## [1.1.37] - 2026-05-19
### Changed
- Internal updates.

## [1.1.36] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [1.1.35] - 2026-03-30
### Changed
- Update package dependencies. [#47799]

## [1.1.34] - 2026-02-18
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. [#47149]
- Update package dependencies. [#47173]

## [1.1.33] - 2026-02-12
### Changed
- Update package dependencies. [#47099]

## [1.1.32] - 2026-02-10
### Changed
- Update package dependencies. [#47002]

## [1.1.31] - 2025-12-11
### Changed
- Internal updates.

## [1.1.30] - 2025-12-08
### Changed
- Internal updates.

## [1.1.29] - 2025-11-17
### Changed
- Update package dependencies. [#45958]

## [1.1.28] - 2025-10-02
### Changed
- Update package dependencies. [#45334]

## [1.1.27] - 2025-09-19
### Changed
- Update package dependencies. [#45173]

## [1.1.26] - 2025-08-01
### Changed
- Internal updates.

## [1.1.25] - 2025-07-21
### Changed
- Update package dependencies. [#44356]

## [1.1.24] - 2025-07-08
### Changed
- Update package dependencies. [#44217]

## [1.1.23] - 2025-07-03
### Changed
- Update package dependencies. [#44151]

## [1.1.22] - 2025-06-18
### Added
- Add a link to the "Known problematic code patterns" documentation in relevant error messages. [#43974]

## [1.1.21] - 2025-06-03
### Changed
- Update package dependencies. [#43734]

## [1.1.20] - 2025-04-10
### Added
- Add keywords in package.json for npm search. [#42948]

### Fixed
- Code: Update stylesheets to use hex instead of named colors. [#42920]

## [1.1.19] - 2025-03-18
### Changed
- Update package dependencies. [#42511]

## [1.1.18] - 2025-02-24
### Changed
- Update dependencies.

## [1.1.17] - 2025-01-31
### Changed
- Updated package dependencies. [#41286]

## [1.1.16] - 2024-12-16
### Changed
- Internal updates.

## [1.1.15] - 2024-11-14
### Changed
- Update dependencies.

## [1.1.14] - 2024-11-11
### Changed
- Updated package dependencies. [#40060]

## [1.1.13] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [1.1.12] - 2024-09-09
### Changed
- Internal updates.

## [1.1.11] - 2024-08-29
### Changed
- Updated package dependencies. [#39111]

## [1.1.10] - 2024-08-21
### Changed
- Internal updates.

## [1.1.9] - 2024-06-12
### Changed
- Updated package dependencies. [#37796]

## [1.1.8] - 2024-05-06
### Changed
- Internal updates.

## [1.1.7] - 2024-03-04
### Changed
- Updated package dependencies. [#36142]

## [1.1.6] - 2024-02-07
### Changed
- At some point a change in the toolchain (babel? terser?) broke one of the possible fixes for expression movement. Update the docs to stop recommending that fix. [#35452]

## [1.1.5] - 2023-12-06
### Changed
- Updated package dependencies. [#34416]

## [1.1.4] - 2023-12-03
### Changed
- Updated package dependencies. [#34427]

## [1.1.3] - 2023-11-20

## [1.1.2] - 2023-10-17
### Changed
- Updated package dependencies. [#33646]

## [1.1.1] - 2023-10-16
### Changed
- Updated package dependencies. [#33429]

## [1.1.0] - 2023-10-03
### Added
- Add a sub-plugin, `I18nSafeMangleExportsPlugin`, to allow for avoiding problems with Webpack's `optimization.mangleExports` option occasionally mangling an export to one of the i18n function names. [#33392]

## [1.0.36] - 2023-09-13
### Changed
- Updated package dependencies. [#33001]

## [1.0.35] - 2023-09-04
### Changed
- Updated package dependencies. [#32804]

### Removed
- Remove unnecessary files from mirror repo and published package. [#32674]

## [1.0.34] - 2023-07-17
### Changed
- Updated package dependencies. [#31872]

## [1.0.33] - 2023-05-02
### Changed
- Updated package dependencies. [#30376]

## [1.0.32] - 2023-04-17
### Changed
- Updated package dependencies. [#30019]

## [1.0.31] - 2023-03-23
### Changed
- Updated package dependencies.

## [1.0.30] - 2023-03-20
### Changed
- Updated package dependencies. [#29471]

## [1.0.29] - 2023-03-08
### Changed
- Updated package dependencies. [#29289]

## [1.0.28] - 2023-02-06
### Changed
- Updated package dependencies. [#28682]

## [1.0.27] - 2023-01-25
### Changed
- Minor internal updates.

## [1.0.26] - 2023-01-23
### Fixed
- Clean up JavaScript eslint issues. [#28441]

## [1.0.25] - 2023-01-11
### Changed
- Updated package dependencies.

## [1.0.24] - 2022-12-02
### Changed
- Updated package dependencies. [#27576]

## [1.0.23] - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## [1.0.22] - 2022-11-10
### Changed
- Updated package dependencies. [#27319]

## [1.0.21] - 2022-10-13
### Fixed
- Update test snapshots. [#26716]

## [1.0.20] - 2022-10-05
### Changed
- Updated package dependencies. [#26583]

## [1.0.19] - 2022-09-13
### Changed
- Updated package dependencies. [#26072]

## [1.0.18] - 2022-08-23
### Added
- Add documentation of another problematic pattern (same string with different translator comments). [#25677]

### Changed
- Updated package dependencies. [#25339, #25762]

## [1.0.17] - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## [1.0.16] - 2022-07-12
### Changed
- Updated package dependencies.

## [1.0.15] - 2022-07-06
### Changed
- Updated package dependencies. [#24924]

## [1.0.14] - 2022-06-14
### Changed
- Updated package dependencies. [#24724]

## [1.0.13] - 2022-06-08
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]

## [1.0.12] - 2022-05-18
### Changed
- Updated package dependencies [#24372]

## [1.0.11] - 2022-05-10
### Changed
- Updated package dependencies [#24276]

### Fixed
- Update test snapshot. [#24302]

## [1.0.10] - 2022-05-04
### Added
- Add missing JavaScript dependencies. [#24096]

## [1.0.9] - 2022-04-26
### Changed
- Updated package dependencies.
- Update package.json metadata.

## [1.0.8] - 2022-04-12
### Changed
- Updated package dependencies

## [1.0.7] - 2022-04-05
### Changed
- Updated package dependencies.

## [1.0.6] - 2022-03-23
### Changed
- Updated package dependencies

## [1.0.5] - 2022-02-16
### Added
- Add timing info to debug output.

## [1.0.4] - 2022-01-27
### Changed
- Updated package dependencies.

## [1.0.3] - 2022-01-25
### Changed
- Updated package dependencies.

## [1.0.2] - 2022-01-18
### Changed
- General: update required node version to v16.13.2

## [1.0.1] - 2022-01-04
### Changed
- Updated package dependencies

## [1.0.0] - 2021-12-22
### Added
- Allow specifying the expected textdomain to be used in the output assets.

### Fixed
- Fix a unit test that broke when we added i18n-loader to the webpack config.
- Fixed a documentation error.
- Fix use in Node 14.

## 0.1.0 - 2021-12-14
### Added
- Initial release.

[1.1.55]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.54...v1.1.55
[1.1.54]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.53...v1.1.54
[1.1.53]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.52...v1.1.53
[1.1.52]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.51...v1.1.52
[1.1.51]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.50...v1.1.51
[1.1.50]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.49...v1.1.50
[1.1.49]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.48...v1.1.49
[1.1.48]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.47...v1.1.48
[1.1.47]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.46...v1.1.47
[1.1.46]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.45...v1.1.46
[1.1.45]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.44...v1.1.45
[1.1.44]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.43...v1.1.44
[1.1.43]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.42...v1.1.43
[1.1.42]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.41...v1.1.42
[1.1.41]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.40...v1.1.41
[1.1.40]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.39...v1.1.40
[1.1.39]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.38...v1.1.39
[1.1.38]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.37...v1.1.38
[1.1.37]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.36...v1.1.37
[1.1.36]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.35...v1.1.36
[1.1.35]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.34...v1.1.35
[1.1.34]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.33...v1.1.34
[1.1.33]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.32...v1.1.33
[1.1.32]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.31...v1.1.32
[1.1.31]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.30...v1.1.31
[1.1.30]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.29...v1.1.30
[1.1.29]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.28...v1.1.29
[1.1.28]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.27...v1.1.28
[1.1.27]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.26...v1.1.27
[1.1.26]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.25...v1.1.26
[1.1.25]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.24...v1.1.25
[1.1.24]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.23...v1.1.24
[1.1.23]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.22...v1.1.23
[1.1.22]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.21...v1.1.22
[1.1.21]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.20...v1.1.21
[1.1.20]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.19...v1.1.20
[1.1.19]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.18...v1.1.19
[1.1.18]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.17...v1.1.18
[1.1.17]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.16...v1.1.17
[1.1.16]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.15...v1.1.16
[1.1.15]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.14...v1.1.15
[1.1.14]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.13...v1.1.14
[1.1.13]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.12...v1.1.13
[1.1.12]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.11...v1.1.12
[1.1.11]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.10...v1.1.11
[1.1.10]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.9...v1.1.10
[1.1.9]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.8...v1.1.9
[1.1.8]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.7...v1.1.8
[1.1.7]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.6...v1.1.7
[1.1.6]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.5...v1.1.6
[1.1.5]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.4...v1.1.5
[1.1.4]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.3...v1.1.4
[1.1.3]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.36...v1.1.0
[1.0.36]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.35...v1.0.36
[1.0.35]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.34...v1.0.35
[1.0.34]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.33...v1.0.34
[1.0.33]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.32...v1.0.33
[1.0.32]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.31...v1.0.32
[1.0.31]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.30...v1.0.31
[1.0.30]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.29...v1.0.30
[1.0.29]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.28...v1.0.29
[1.0.28]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.27...v1.0.28
[1.0.27]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.26...v1.0.27
[1.0.26]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.25...v1.0.26
[1.0.25]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.24...v1.0.25
[1.0.24]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.23...v1.0.24
[1.0.23]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.22...v1.0.23
[1.0.22]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.21...v1.0.22
[1.0.21]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.20...v1.0.21
[1.0.20]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.19...v1.0.20
[1.0.19]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.18...v1.0.19
[1.0.18]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.17...v1.0.18
[1.0.17]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.16...v1.0.17
[1.0.16]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.15...v1.0.16
[1.0.15]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.14...v1.0.15
[1.0.14]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.13...v1.0.14
[1.0.13]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.12...v1.0.13
[1.0.12]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.11...v1.0.12
[1.0.11]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.10...v1.0.11
[1.0.10]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.9...v1.0.10
[1.0.9]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.8...v1.0.9
[1.0.8]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.7...v1.0.8
[1.0.7]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.6...v1.0.7
[1.0.6]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.5...v1.0.6
[1.0.5]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Automattic/i18n-check-webpack-plugin/compare/v0.1.0...v1.0.0
