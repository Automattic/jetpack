# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.4.5] - 2026-12-28
### Changed
- Internal updates.

## [0.4.4] - 2026-12-09
### Security
- Keep block scanning fast on long posts with malformed comments, and only match block delimiters that are a single HTML comment.

## [0.4.3] - 2026-11-23
### Added
- Add `Block_Scanner::remove_blocks()` to remove every block of a given type from a document. [#54906]

## [0.4.2] - 2026-11-16
### Changed
- Internal updates.

## [0.4.1] - 2026-10-26
### Changed
- Internal updates.

## [0.4.0] - 2026-09-01
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.3.8] - 2026-06-08
### Changed
- Internal updates.

## [0.3.7] - 2026-05-19
### Changed
- Internal updates.

## [0.3.6] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.3.5] - 2026-02-10
### Changed
- Internal updates.

## [0.3.4] - 2025-09-01
### Changed
- Internal updates.

## [0.3.3] - 2025-08-18
### Changed
- Internal updates.

## [0.3.2] - 2025-08-04
### Changed
- Internal updates.

## [0.3.1] - 2025-07-21
### Changed
- Scanner: Revert changes to returned parsed attributes. [#44365]

## [0.3.0] - 2025-07-14
### Added
- Add Block_Scanner class as a replacement to Block_Delimiter. [#44158]

## [0.2.1] - 2025-06-23
### Changed
- Performance improvement: Extract anonymous function into static method. [#43984]

## [0.2.0] - 2025-06-09
### Changed
- Update PHPCS and Phan configuration to be more permissive, and update main class accordingly. [#43683]

## 0.1.0 - 2025-05-28
### Added
- Initial release.

[0.4.5]: https://github.com/Automattic/block-delimiter/compare/v0.4.4...v0.4.5
[0.4.4]: https://github.com/Automattic/block-delimiter/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/Automattic/block-delimiter/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/Automattic/block-delimiter/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/Automattic/block-delimiter/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/block-delimiter/compare/v0.3.8...v0.4.0
[0.3.8]: https://github.com/Automattic/block-delimiter/compare/v0.3.7...v0.3.8
[0.3.7]: https://github.com/Automattic/block-delimiter/compare/v0.3.6...v0.3.7
[0.3.6]: https://github.com/Automattic/block-delimiter/compare/v0.3.5...v0.3.6
[0.3.5]: https://github.com/Automattic/block-delimiter/compare/v0.3.4...v0.3.5
[0.3.4]: https://github.com/Automattic/block-delimiter/compare/v0.3.3...v0.3.4
[0.3.3]: https://github.com/Automattic/block-delimiter/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/Automattic/block-delimiter/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/block-delimiter/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/block-delimiter/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/Automattic/block-delimiter/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/block-delimiter/compare/v0.1.0...v0.2.0
