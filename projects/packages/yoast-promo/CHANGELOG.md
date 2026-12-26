# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.5.1] - 2026-12-11
### Changed
- Update dependencies.
- Update package dependencies.

## [0.5.0] - 2026-10-15
### Changed
- Components: Use Link from `@wordpress/ui` instead of ExternalLink. [#48529]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Update dependencies. [#48112]
- Update package dependencies. [#48106] [#48404] [#48405] [#49272] [#49273] [#49631] [#49691] [#49757] [#49831] [#50097] [#50183] [#50407] [#50509] [#50529] [#50751] [#51303] [#51701] [#51802] [#52187] [#52999] [#53004]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.4.3] - 2026-04-13
### Changed
- Update dependencies. [#47472]
- Update package dependencies. [#46552] [#46647] [#46854] [#47002] [#47099] [#47173] [#47300] [#47496] [#47684] [#47890] [#47998]

## [0.4.2] - 2026-01-12
### Changed
- Update dependencies. [#45664] [#45915] [#46143] [#46456]

## [0.4.1] - 2025-10-13
### Changed
- Update package dependencies. [#44677] [#44701] [#45027] [#45173] [#45229] [#45334]

## [0.4.0] - 2025-08-06
### Changed
- Scripts: Change imports for hosting checks. [#43972]
- Update dependencies. [#43785]
- Update package dependencies. [#44020] [#44148] [#44151] [#44356]

### Removed
- Utilities: Remove post editor fallback as we no longer need to ensure compatibility. [#44164]

## [0.3.3] - 2025-06-03
### Changed
- Update dependencies. [#42943]
- Update package dependencies. [#43326] [#43398] [#43400] [#43578] [#43712] [#43734]

## [0.3.2] - 2025-04-02
### Changed
- Update dependencies. [#41723]
- Update package dependencies. [#42163] [#42384] [#42511] [#42809]

### Fixed
- Utilities: Changing from Post Editor to Site Editor for better compatibility and preventing console warnings. [#42652]

## [0.3.1] - 2025-02-05
### Changed
- Updated package dependencies. [#40564] [#41099] [#41286] [#41491]

## [0.3.0] - 2024-12-04
### Added
- Add missing package dependencies. [#37141]
- Enable test coverage. [#39961]

### Changed
- Only include `wp-polyfill` as a script dependency when needed. [#39629]
- Updated package dependencies. [#35608] [#36095] [#36142] [#36325] [#36585] [#36760] [#37147] [#37379] [#37380] [#37669] [#37796] [#38132] [#38662] [#39004] [#39111] [#39176] [#39302] [#39594] [#39707] [#39999] [#40060] [#40288] [#40363]

### Removed
- General: Update minimum PHP version to 7.2. [#40147]

### Fixed
- Address React usage errors found by eslint. [#39214]

## [0.2.0] - 2024-02-07
### Changed
- The package now requires PHP >= 7.0. [#34192]
- Updated package dependencies.

## [0.1.2] - 2023-07-06
### Changed
- Updated package dependencies.

## [0.1.1] - 2023-05-01
### Added
- Add Jetpack Autoloader package suggestion. [#29988]

### Changed
- Updated package dependencies. [#29854] [#30019]

## 0.1.0 - 2023-04-03
### Added
- Generate initial package for Yoast promo components. [#29627]
- Initialize yoast promo package in jetpack plugin. [#29641]

[0.5.1]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.4.3...v0.5.0
[0.4.3]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.3.3...v0.4.0
[0.3.3]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.1.2...v0.2.0
[0.1.2]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/automattic/jetpack-yoast-promo/compare/v0.1.0...v0.1.1
