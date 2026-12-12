# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [7.0.1] - 2026-12-11
### Changed
- Update package dependencies.

### Fixed
- Name correct license in README.md.

## [7.0.0] - 2026-09-17

As of version 7.0.0, this package is now under the MIT license.
Previous versions were licensed GPL v2.0-or-later.

### Added
- Enable new rules from `eslint-plugin-es-x`. [#49070] [#50333]

### Changed
- Relicense under the MIT license. [#52441]
- Update package dependencies. [#48106] [#48405] [#49012] [#49070] [#49273] [#49320] [#49322] [#49352] [#49691] [#49765] [#50097] [#50183] [#50333] [#50529] [#51330] [#51701] [#51839] [#52163] [#52187] [#52297]

## [6.0.0] - 2026-04-13
### Added
- Enable new rules from `eslint-plugin-es-x`. [#47066]

### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. Required for enabling provenance. [#47149]
- Update dependencies. [#47472]
- Update package dependencies. [#46647] [#46854] [#47060] [#47066] [#47283] [#47300] [#47633] [#47684] [#47799] [#47869] [#47890]

## [5.0.0] - 2026-01-12
### Added
- Enable new rules from `eslint-plugin-es-x`. [#46167]

### Changed
- Update package dependencies. [#45658] [#45915] [#45958] [#46081] [#46104] [#46143] [#46167] [#46456]

## [4.0.1] - 2025-10-13
### Changed
- Update package dependencies. [#44677] [#44701] [#44892] [#45027] [#45229] [#45242]

## [4.0.0] - 2025-08-06
### Added
- Enable new rules from `eslint-plugin-es-x`. [#44288]

### Changed
- Update package dependencies. [#43522] [#43578] [#44020] [#44148] [#44217] [#44276] [#44288] [#44289] [#44355] [#44508]

## [3.0.0] - 2025-05-13
### Added
- Add keywords in package.json for npm search. [#42948]

### Changed
- Update dependencies. [#42002]
- Update eslint-plugin-es-x and enable many new rules. [#42045]
- Update package dependencies. [#42037] [#42040] [#42163] [#42324] [#42809] [#43199] [#43200] [#43291] [#43313] [#43326]

## [2.2.2] - 2025-02-05
### Changed
- Updated package dependencies. [#40564] [#41099] [#41491]

### Fixed
- Tests: Adjust test to account for iOS Safari version ranges. [#40809]

## [2.2.1] - 2024-12-04
### Added
- Enable test coverage. [#39961]

### Changed
- Updated package dependencies. [#39176] [#39177] [#39302] [#39594] [#39707] [#39898] [#39999] [#40288] [#40363]

## [2.2.0] - 2024-08-29
### Added
- Add mapping for `es-x/no-regexp-duplicate-named-capturing-groups`. [#39005]
- Support eslint flat configs (`eslint.config.js`). [#37855]
- Updated `eslint-plugin-es-x` adds additional rules: `es-x/no-arraybuffer-prototype-transfer`, `es-x/no-object-map-groupby`, `es-x/no-promise-withresolvers`, `es-x/no-resizable-and-growable-arraybuffers`, `es-x/no-set-prototype-difference`, `es-x/no-set-prototype-intersection`, `es-x/no-set-prototype-isdisjointfrom`, `es-x/no-set-prototype-issubsetof`, `es-x/no-set-prototype-issupersetof`, `es-x/no-set-prototype-symmetricdifference`, and `es-x/no-set-prototype-union`. [#37830]

### Changed
- Updated package dependencies. [#35608] [#36095] [#36325] [#36585] [#36760] [#37147] [#37379] [#37669] [#37828] [#37830] [#38132] [#38662] [#39002]

## [2.1.0] - 2024-02-07
### Added
- All versions indicated by browserslist are now checked, not just the lowest. Added `getAllBrowsers` function to support this. [#31658]
- Support for more complex MDN data:
  * Multiple support statements are now all checked. Previously only the first (most recent) was, which may have missed cases where support was backported.
  * `version_removed` is now checked.
  * Ranged versions (≤) are now handled.
  * `prefix`, `alternative_name`, and `flags` now indicate (possible) lack of support. [#31658]

### Changed
- Updated package dependencies.

### Deprecated
- Deprecated `getBrowsers` function in favor of the new `getAllBrowsers`. [#31658]

### Fixed
- Apparently MDN data considers "preview" a version, but didn't think that worth documenting. Handle it. [#31816]

## [2.0.0] - 2023-06-26
### Changed
- As `eslint-plugin-es` appears to be abandoned, change to using `eslint-plugin-es-x`. [#31556]
- Updated package dependencies.

## [1.0.6] - 2023-04-07
### Changed
- Update to React 18.

## [1.0.5] - 2023-01-11
### Changed
- Updated package dependencies.

## [1.0.4] - 2022-11-01
### Changed
- Updated package dependencies.

## [1.0.3] - 2022-07-06
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]
- Update package.json metadata. [#23990]
- Updated package dependencies.

## [1.0.2] - 2022-04-05
### Removed
- Removed eslint from devDependencies

## [1.0.1] - 2022-02-01
### Changed
- General: update required node version to v16.13.2
- Updated package dependencies

## 1.0.0 - 2021-11-16
### Added
- Initial release.

[7.0.1]: https://github.com/Automattic/eslint-config-target-es/compare/7.0.0...7.0.1
[7.0.0]: https://github.com/Automattic/eslint-config-target-es/compare/6.0.0...7.0.0
[6.0.0]: https://github.com/Automattic/eslint-config-target-es/compare/5.0.0...6.0.0
[5.0.0]: https://github.com/Automattic/eslint-config-target-es/compare/4.0.1...5.0.0
[4.0.1]: https://github.com/Automattic/eslint-config-target-es/compare/4.0.0...4.0.1
[4.0.0]: https://github.com/Automattic/eslint-config-target-es/compare/3.0.0...4.0.0
[3.0.0]: https://github.com/Automattic/eslint-config-target-es/compare/2.2.2...3.0.0
[2.2.2]: https://github.com/Automattic/eslint-config-target-es/compare/2.2.1...2.2.2
[2.2.1]: https://github.com/Automattic/eslint-config-target-es/compare/2.2.0...2.2.1
[2.2.0]: https://github.com/Automattic/eslint-config-target-es/compare/2.1.0...2.2.0
[2.1.0]: https://github.com/Automattic/eslint-config-target-es/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/Automattic/eslint-config-target-es/compare/1.0.6...2.0.0
[1.0.6]: https://github.com/Automattic/eslint-config-target-es/compare/1.0.5...1.0.6
[1.0.5]: https://github.com/Automattic/eslint-config-target-es/compare/1.0.4...1.0.5
[1.0.4]: https://github.com/Automattic/eslint-config-target-es/compare/1.0.3...1.0.4
[1.0.3]: https://github.com/Automattic/eslint-config-target-es/compare/1.0.2...1.0.3
[1.0.2]: https://github.com/Automattic/eslint-config-target-es/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/Automattic/eslint-config-target-es/compare/1.0.0...1.0.1
