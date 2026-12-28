# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.3.3] - 2026-12-28
### Changed
- Internal updates.

## [0.3.2] - 2026-12-04
### Fixed
- Registrar: Skip a category that is already registered, so registrars that share a category no longer trigger an "already registered" notice. [#55577]

## [0.3.1] - 2026-12-01
### Changed
- README: translate ability labels, and write descriptions as plain English for agents. [#55611]

## [0.3.0] - 2026-11-23
### Changed
- Registrar: Each registrar sets the default of the jetpack_wp_abilities_enabled filter through enabled_by_default(), which is false unless it overrides it, so a registrar from an older plugin release stays off. [#55259]
- Registrar: Register abilities by default. Return false from the jetpack_wp_abilities_enabled filter to turn them off. [#53563]

### Fixed
- Registrar: Skip an ability whose category is not registered, instead of letting WordPress reject it. [#53563]

## [0.2.2] - 2026-11-16
### Fixed
- Registrar: Register right away only while an Abilities API init action is running, instead of trying registrations WordPress rejects once those actions have fired. [#53560]

## [0.2.1] - 2026-10-20
### Changed
- Internal updates.

## [0.2.0] - 2026-08-26
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.1.5] - 2026-06-15
### Changed
- Internal updates.

## [0.1.4] - 2026-06-08
### Changed
- Internal updates.

## [0.1.3] - 2026-06-03
### Changed
- Internal updates.

## [0.1.2] - 2026-06-01
### Changed
- Internal updates.

## [0.1.1] - 2026-05-19
### Changed
- Internal updates.

## 0.1.0 - 2026-05-04
### Added
- Initial release of a shared Abilities API registrar base class. [#48246]

### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

[0.3.3]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.2.2...v0.3.0
[0.2.2]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.1.5...v0.2.0
[0.1.5]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/automattic/jetpack-wp-abilities/compare/v0.1.0...v0.1.1
