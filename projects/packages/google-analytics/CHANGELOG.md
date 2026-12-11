# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.5.0] - 2026-12-11
### Added
- Add a shared way to save the settings. New Measurement IDs with extra text around them are refused, and surrounding spaces are ignored. [#55095]

## [0.4.0] - 2026-10-14
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

### Fixed
- Phan: Address PhanPluginDuplicateConditionalNullCoalescing violations. [#48887]

## [0.3.4] - 2026-01-09
### Changed
- Replace use of confusing `esc_js` with `wp_json_encode`. [#46229]

### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]
- Provide fallback value when $woocommerce_loop global is not set. [#46055]

## [0.3.3] - 2025-08-05
### Changed
- Internal updates.

## [0.3.2] - 2025-06-03
### Changed
- Internal updates.

## [0.3.1] - 2025-04-02
### Changed
- Internal updates.

## [0.3.0] - 2024-12-04
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [0.2.5] - 2024-11-11
### Added
- Enable test coverage. [#39961]

## [0.2.4] - 2024-09-10
### Changed
- Update dependencies. [#39260]

## [0.2.3] - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## [0.2.2] - 2024-07-01
### Fixed
- Fix the 'missing array key' notice. [#38111]

## [0.2.1] - 2024-06-27
### Changed
- Only activate if enabled. [#37984]

## [0.2.0] - 2024-06-24
### Added
- Add the GA API handling moved from Jetpack. [#37358]

## 0.1.0 - 2024-05-13
### Added
- Initial version. [#37137]
- Copy the code from the Jetpack module into the package. [#37184]
- Migrate unit tests from the Jetpack module. [#37246]

[0.5.0]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.3.4...v0.4.0
[0.3.4]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.3.3...v0.3.4
[0.3.3]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.2.5...v0.3.0
[0.2.5]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.2.4...v0.2.5
[0.2.4]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.2.3...v0.2.4
[0.2.3]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-google-analytics/compare/v0.1.0...v0.2.0
