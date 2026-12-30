# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.8.2] - 2026-12-28
### Changed
- Internal updates.

## [0.8.1] - 2026-12-09
### Fixed
- Match IP addresses only against hyphenated ranges of the same IP version, and treat IPv4-mapped IPv6 addresses as IPv4 in those ranges.

## [0.8.0] - 2026-11-16
### Added
- Add a method that reports whether the configured trusted header was present but could not provide an address. [#54649]

### Fixed
- Fall back to the connection address when the configured trusted header is empty or holds no valid IP address. [#54649]

## [0.7.1] - 2026-10-20
### Changed
- Internal updates.

## [0.7.0] - 2026-09-23
### Added
- Add Utils::url_is_public() to check whether a URL is a safe destination for a server-side request. [#51993]

## [0.6.0] - 2026-08-26
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.5.0] - 2026-07-09
### Added
- Add Utils::ip_is_public() to check whether an IP address is a safe, globally-routable public destination (rejects private, reserved, and special-use ranges including cloud-metadata addresses). [#50175]

## [0.4.14] - 2026-06-08
### Changed
- Internal updates.

## [0.4.13] - 2026-06-03
### Changed
- Internal updates.

## [0.4.12] - 2026-05-19
### Changed
- Internal updates.

## [0.4.11] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.4.10] - 2025-09-08
### Changed
- Internal updates.

## [0.4.9] - 2025-04-28
### Changed
- Internal updates.

## [0.4.8] - 2025-04-14
### Changed
- Internal updates.

## [0.4.7] - 2025-03-31
### Changed
- Internal updates.

## [0.4.6] - 2025-03-21
### Changed
- Internal updates.

## [0.4.5] - 2025-03-17
### Changed
- Internal updates.

## [0.4.4] - 2025-03-12
### Changed
- Internal updates.

## [0.4.3] - 2025-03-05
### Changed
- Internal updates.

## [0.4.2] - 2025-02-24
### Changed
- Update dependencies.

## [0.4.1] - 2024-11-25
### Changed
- Update package dependencies. [#40258]

## [0.4.0] - 2024-11-14
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

## [0.3.1] - 2024-11-04
### Added
- Enable test coverage. [#39961]

### Fixed
- Fix PHPUnit coverage warnings. [#39989]

## [0.3.0] - 2024-09-23
### Added
- IP Utils: added support for CIDR ranges. [#39425]

## [0.2.3] - 2024-08-23
### Changed
- Updated package dependencies. [#39004]

## [0.2.2] - 2024-03-12
### Changed
- Internal updates.

## [0.2.1] - 2023-11-21
### Changed
- Added a note of non-usage of PHP8+ functions yet. [#34137]

## [0.2.0] - 2023-11-20
### Changed
- Updated required PHP version to >= 7.0. [#34192]

## [0.1.6] - 2023-09-19

- Minor internal updates.

## [0.1.5] - 2023-08-23
### Changed
- Updated package dependencies. [#32605]

## [0.1.4] - 2023-05-29
### Changed
- Internal updates.

## [0.1.3] - 2023-05-11

- Updated package dependencies

## [0.1.2] - 2023-04-10
### Added
- Add Jetpack Autoloader package suggestion. [#29988]

## [0.1.1] - 2023-03-28
### Changed
- Update README.md [#28401]

## 0.1.0 - 2023-02-28
### Added
- Added a utility function to extract an array of IP addresses from a given string. [#29131]
- Add jetpack-ip package functionality [#28846]
- Initialized the package. [#28765]

[0.8.2]: https://github.com/automattic/jetpack-ip/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/automattic/jetpack-ip/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/automattic/jetpack-ip/compare/v0.7.1...v0.8.0
[0.7.1]: https://github.com/automattic/jetpack-ip/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/automattic/jetpack-ip/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/automattic/jetpack-ip/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/automattic/jetpack-ip/compare/v0.4.14...v0.5.0
[0.4.14]: https://github.com/automattic/jetpack-ip/compare/v0.4.13...v0.4.14
[0.4.13]: https://github.com/automattic/jetpack-ip/compare/v0.4.12...v0.4.13
[0.4.12]: https://github.com/automattic/jetpack-ip/compare/v0.4.11...v0.4.12
[0.4.11]: https://github.com/automattic/jetpack-ip/compare/v0.4.10...v0.4.11
[0.4.10]: https://github.com/automattic/jetpack-ip/compare/v0.4.9...v0.4.10
[0.4.9]: https://github.com/automattic/jetpack-ip/compare/v0.4.8...v0.4.9
[0.4.8]: https://github.com/automattic/jetpack-ip/compare/v0.4.7...v0.4.8
[0.4.7]: https://github.com/automattic/jetpack-ip/compare/v0.4.6...v0.4.7
[0.4.6]: https://github.com/automattic/jetpack-ip/compare/v0.4.5...v0.4.6
[0.4.5]: https://github.com/automattic/jetpack-ip/compare/v0.4.4...v0.4.5
[0.4.4]: https://github.com/automattic/jetpack-ip/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/automattic/jetpack-ip/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/automattic/jetpack-ip/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/automattic/jetpack-ip/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/automattic/jetpack-ip/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/automattic/jetpack-ip/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/automattic/jetpack-ip/compare/v0.2.3...v0.3.0
[0.2.3]: https://github.com/automattic/jetpack-ip/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/automattic/jetpack-ip/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/automattic/jetpack-ip/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/automattic/jetpack-ip/compare/v0.1.6...v0.2.0
[0.1.6]: https://github.com/automattic/jetpack-ip/compare/v0.1.5...v0.1.6
[0.1.5]: https://github.com/automattic/jetpack-ip/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/automattic/jetpack-ip/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/automattic/jetpack-ip/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/automattic/jetpack-ip/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/automattic/jetpack-ip/compare/v0.1.0...v0.1.1
