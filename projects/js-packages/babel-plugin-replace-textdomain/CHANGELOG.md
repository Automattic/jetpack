# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.2.8] - 2026-12-28
### Changed
- Internal updates.

## [1.2.7] - 2026-12-02
### Changed
- Update package dependencies. [#55619]

## [1.2.6] - 2026-11-16
### Changed
- Update package dependencies. [#54703]

## [1.2.5] - 2026-11-04
### Fixed
- Skip gettext-shaped calls on an inline object, array, function or literal when `requireI18nSource` is set; rolldown inlines a single-use `cache` binding into that shape. [#54512]

## [1.2.4] - 2026-10-20
### Changed
- Internal updates.

## [1.2.3] - 2026-10-19
### Changed
- Update package dependencies. [#53806]

## [1.2.2] - 2026-09-15
### Changed
- Update package dependencies. [#52297]

## [1.2.1] - 2026-08-06
### Fixed
- Build debug code frames only when debug output is enabled, which makes stamping text domains onto large bundles dramatically faster. [#51086]

## [1.2.0] - 2026-07-31
### Added
- Add a `requireI18nSource` option to skip gettext-shaped calls whose callee provably comes from a module other than the i18n one — needed when the plugin runs over whole bundles rather than hand-written source.

## [1.1.6] - 2026-06-22
### Changed
- Update package dependencies. [#49757]

## [1.1.5] - 2026-06-15
### Changed
- Update package dependencies. [#49631]

## [1.1.4] - 2026-06-08
### Changed
- Internal updates.

## [1.1.3] - 2026-06-03
### Changed
- Internal updates.

## [1.1.2] - 2026-05-21
### Changed
- Update package dependencies. [#49012]

## [1.1.1] - 2026-05-19
### Changed
- Internal updates.

## [1.1.0] - 2026-05-13
### Added
- Detect aliased imports from the i18n ESM module. [#48355]

## [1.0.57] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [1.0.56] - 2026-03-30
### Changed
- Update package dependencies. [#47799]

## [1.0.55] - 2026-02-18
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. [#47149]

## [1.0.54] - 2026-02-12
### Changed
- Update package dependencies. [#47099]

## [1.0.53] - 2025-11-17
### Changed
- Update package dependencies. [#45958]

## [1.0.52] - 2025-10-02
### Changed
- Update package dependencies. [#45334]

## [1.0.51] - 2025-08-01
### Changed
- Internal updates.

## [1.0.50] - 2025-07-21
### Changed
- Update package dependencies. [#44356]

## [1.0.49] - 2025-07-08
### Changed
- Update package dependencies. [#44217]

## [1.0.48] - 2025-07-03
### Changed
- Update package dependencies. [#44151]

## [1.0.47] - 2025-06-18
### Changed
- Internal updates.

## [1.0.46] - 2025-06-03
### Changed
- Update package dependencies. [#43734]

## [1.0.45] - 2025-04-10
### Added
- Add keywords in package.json for npm search. [#42948]

## [1.0.44] - 2025-03-18
### Changed
- Update package dependencies. [#42511]

## [1.0.43] - 2025-02-24
### Changed
- Update dependencies.

## [1.0.42] - 2024-12-16
### Changed
- Internal updates.

## [1.0.41] - 2024-12-09
### Changed
- Internal updates.

## [1.0.40] - 2024-12-04
### Changed
- Internal updates.

## [1.0.39] - 2024-11-14
### Changed
- Update dependencies.

## [1.0.38] - 2024-11-11
### Changed
- Updated package dependencies. [#40060]

## [1.0.37] - 2024-11-04
### Added
- Enable test coverage. [#39961]

## [1.0.36] - 2024-08-29
### Changed
- Internal updates.

## [1.0.35] - 2024-06-12
### Changed
- Updated package dependencies. [#37796]

## [1.0.34] - 2024-03-04
### Changed
- Updated package dependencies. [#36142]

## [1.0.33] - 2023-12-06
### Changed
- Updated package dependencies. [#34416]

## [1.0.32] - 2023-12-03
### Changed
- Updated package dependencies. [#34427]

## [1.0.31] - 2023-11-20

## [1.0.30] - 2023-10-17
### Changed
- Updated package dependencies. [#33646]

## [1.0.29] - 2023-10-16
### Changed
- Updated package dependencies. [#33429]

## [1.0.28] - 2023-09-13
### Changed
- Updated package dependencies. [#33001]

### Fixed
- Handle calls like `(0,i18n.__)( 'foo', 'domain' )` that are sometimes generated to ensure use of the global "this". [#33001]

## [1.0.27] - 2023-09-04
### Changed
- Updated package dependencies. [#32804]

### Removed
- Remove unnecessary files from mirror repo and published package. [#32674]

### Fixed
- Fix incorrectly copy-pasted package name in readme. [#32761]

## [1.0.26] - 2023-07-17
### Changed
- Updated package dependencies. [#31872]

## [1.0.25] - 2023-05-02
### Changed
- Updated package dependencies. [#30376]

## [1.0.24] - 2023-04-17
### Changed
- Updated package dependencies. [#30019]

## [1.0.23] - 2023-03-08
### Changed
- Updated package dependencies. [#29289]

## [1.0.22] - 2023-02-06
### Changed
- Updated package dependencies.

## [1.0.21] - 2023-01-25

- Minor internal updates.

## [1.0.20] - 2023-01-11
### Changed
- Updated package dependencies.

## [1.0.19] - 2022-12-02
### Changed
- Updated package dependencies. [#27697]

## [1.0.18] - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## [1.0.17] - 2022-11-10
### Changed
- Updated package dependencies. [#27319]

## [1.0.16] - 2022-10-13
### Fixed
- Update test snapshots. [#26716]

## [1.0.15] - 2022-10-05
### Changed
- Updated package dependencies. [#26583]

## [1.0.14] - 2022-09-13
### Changed
- Updated package dependencies. [#26072]

## [1.0.13] - 2022-08-23
### Changed
- Updated package dependencies. [#25339, #25762]

## [1.0.12] - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## [1.0.11] - 2022-07-12
### Changed
- Updated package dependencies.

## [1.0.10] - 2022-07-06
### Changed
- Updated package dependencies. [#24924]

## [1.0.9] - 2022-06-14
### Changed
- Updated package dependencies. [#24724]

## [1.0.8] - 2022-06-08
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]

## [1.0.7] - 2022-05-10
### Changed
- Updated package dependencies [#24276] [#24296]

## [1.0.6] - 2022-04-26
### Changed
- Update package.json metadata.

## [1.0.5] - 2022-04-12
### Changed
- Updated package dependencies.

## [1.0.4] - 2022-04-05
### Changed
- Updated package dependencies.

## [1.0.3] - 2022-03-23
### Changed
- Updated package dependencies

## [1.0.2] - 2022-01-25
### Changed
- Updated package dependencies.

## [1.0.1] - 2022-01-18
### Changed
- General: update required node version to v16.13.2

## [1.0.0] - 2021-12-22

- Initial stable release.

## 0.1.0 - 2021-12-14
### Added
- Initial release.
- Replace missing domains too.

[1.2.8]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.7...v1.2.8
[1.2.7]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.6...v1.2.7
[1.2.6]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.5...v1.2.6
[1.2.5]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.4...v1.2.5
[1.2.4]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.3...v1.2.4
[1.2.3]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.1.6...v1.2.0
[1.1.6]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.1.5...v1.1.6
[1.1.5]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.1.4...v1.1.5
[1.1.4]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.1.3...v1.1.4
[1.1.3]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.57...v1.1.0
[1.0.57]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.56...v1.0.57
[1.0.56]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.55...v1.0.56
[1.0.55]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.54...v1.0.55
[1.0.54]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.53...v1.0.54
[1.0.53]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.52...v1.0.53
[1.0.52]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.51...v1.0.52
[1.0.51]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.50...v1.0.51
[1.0.50]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.49...v1.0.50
[1.0.49]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.48...v1.0.49
[1.0.48]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.47...v1.0.48
[1.0.47]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.46...v1.0.47
[1.0.46]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.45...v1.0.46
[1.0.45]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.44...v1.0.45
[1.0.44]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.43...v1.0.44
[1.0.43]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.42...v1.0.43
[1.0.42]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.41...v1.0.42
[1.0.41]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.40...v1.0.41
[1.0.40]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.39...v1.0.40
[1.0.39]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.38...v1.0.39
[1.0.38]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.37...v1.0.38
[1.0.37]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.36...v1.0.37
[1.0.36]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.35...v1.0.36
[1.0.35]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.34...v1.0.35
[1.0.34]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.33...v1.0.34
[1.0.33]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.32...v1.0.33
[1.0.32]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.31...v1.0.32
[1.0.31]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.30...v1.0.31
[1.0.30]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.29...v1.0.30
[1.0.29]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.28...v1.0.29
[1.0.28]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.27...v1.0.28
[1.0.27]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.26...v1.0.27
[1.0.26]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.25...v1.0.26
[1.0.25]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.24...v1.0.25
[1.0.24]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.23...v1.0.24
[1.0.23]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.22...v1.0.23
[1.0.22]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.21...v1.0.22
[1.0.21]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.20...v1.0.21
[1.0.20]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.19...v1.0.20
[1.0.19]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.18...v1.0.19
[1.0.18]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.17...v1.0.18
[1.0.17]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.16...v1.0.17
[1.0.16]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.15...v1.0.16
[1.0.15]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.14...v1.0.15
[1.0.14]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.13...v1.0.14
[1.0.13]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.12...v1.0.13
[1.0.12]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.11...v1.0.12
[1.0.11]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.10...v1.0.11
[1.0.10]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.9...v1.0.10
[1.0.9]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.8...v1.0.9
[1.0.8]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.7...v1.0.8
[1.0.7]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.6...v1.0.7
[1.0.6]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.5...v1.0.6
[1.0.5]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.4...v1.0.5
[1.0.4]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Automattic/babel-plugin-replace-textdomain/compare/v0.1.0...v1.0.0
