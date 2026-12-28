# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.4.9] - 2026-12-28
### Changed
- Internal updates.

## [0.4.8] - 2026-12-17
### Changed
- After a correct verification code, ask the user to log in again.

## [0.4.7] - 2026-12-16
### Fixed
- Fix the login verification page not being found when the WordPress Address and Site Address are different. [#56205]

## [0.4.6] - 2026-12-10
### Fixed
- Login verification: Accept the correct verification code on sites whose database cannot store the verification lock, and say when a code could not be checked instead of calling it wrong. [#55324]

## [0.4.5] - 2026-12-09
### Changed
- Run login checks after a correct verification code, and explain when one of them stops the login.

## [0.4.4] - 2026-11-30
### Fixed
- Handle various PHP deprecation notices. [#55168]

## [0.4.3] - 2026-11-16
### Changed
- Internal updates.

## [0.4.2] - 2026-10-26
### Changed
- Internal updates.

## [0.4.1] - 2026-10-12
### Changed
- Improve login verification. [#53240]
- Update the breached password notice so it no longer says the feature was activated automatically. [#52993]

## [0.4.0] - 2026-09-01
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.3.7] - 2026-07-20
### Fixed
- Default the login form password detection callback's password argument to null so other plugins hooking into the authenticate filter without a password do not trigger a fatal error. [#50539]

## [0.3.6] - 2026-07-13
### Added
- Add additional context to Verify your identity page to reduce user confusion. [#50338]

## [0.3.5] - 2026-06-25
### Changed
- Defer loading the password feature classes until the Account Protection module is active, reducing the per-request PHP/opcache footprint. [#49806]

## [0.3.4] - 2026-06-15
### Added
- Add `jetpack_account_protection_validation_min_length` and `jetpack_account_protection_validation_max_length` filters. [#49500]

## [0.3.3] - 2026-06-08
### Changed
- Internal updates.

## [0.3.2] - 2026-05-19
### Changed
- Internal updates.

## [0.3.1] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.3.0] - 2026-04-11
### Added
- Add `jetpack_account_protection_send_auth_email` filter to allow custom handling of the verification email. [#48003]

## [0.2.12] - 2026-02-23
### Changed
- Update dependencies.

## [0.2.11] - 2026-02-02
### Changed
- Update dependencies.

## [0.2.10] - 2025-12-15
### Changed
- Internal updates.

## [0.2.9] - 2025-12-08
### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]

## [0.2.8] - 2025-11-10
### Changed
- Tests: Ensure PHP 8.5 compatibility. [#45769]

## [0.2.7] - 2025-08-04
### Changed
- Internal updates.

## [0.2.6] - 2025-07-28
### Changed
- Internal updates.

## [0.2.5] - 2025-07-21
### Changed
- Internal updates.

## [0.2.4] - 2025-05-05
### Fixed
- Linting: Do additional stylesheet cleanup. [#43247]
- Prevent PHP error from errant third-party hook params. [#43352]

## [0.2.3] - 2025-04-28
### Fixed
- Fix an issue where authentication could fail when other authentication plugins are active. [#43240]
- Linting: Fix more Stylelint violations. [#43213]

## [0.2.2] - 2025-04-14
### Fixed
- Linting: Update stylesheets to use WordPress rules for fonts and colors. [#42920] [#42928]
- Fix: Improve compatibility with code using stdClass objects in `profile_update` hook. [#43045]

## [0.2.1] - 2025-04-07
### Changed
- Linting: First pass of style coding standards. [#42734]

## [0.2.0] - 2025-04-01
### Changed
- Add a default value for the error param in the `wp_login_failed` action callback. [#42819]
- Fix potential `wp_login_failed` action conflicts. [#42825]

## 0.1.0 - 2025-03-31
### Added
- Add initial account protection features. [#40925]
- Add a user requires protection filter. [#40925]
- Initial version. [#40923]
- Use jetpack-config package for Account Protection initialization. [#40925]
- Use jetpack-logo package for Account Protection logos. [#40925]

[0.4.9]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.8...v0.4.9
[0.4.8]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.7...v0.4.8
[0.4.7]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.6...v0.4.7
[0.4.6]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.5...v0.4.6
[0.4.5]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.4...v0.4.5
[0.4.4]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.3...v0.4.4
[0.4.3]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.2...v0.4.3
[0.4.2]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/Automattic/jetpack-account-protection/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.7...v0.4.0
[0.3.7]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.6...v0.3.7
[0.3.6]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.5...v0.3.6
[0.3.5]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.4...v0.3.5
[0.3.4]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.3...v0.3.4
[0.3.3]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-account-protection/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.12...v0.3.0
[0.2.12]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.11...v0.2.12
[0.2.11]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.10...v0.2.11
[0.2.10]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.9...v0.2.10
[0.2.9]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.8...v0.2.9
[0.2.8]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.7...v0.2.8
[0.2.7]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.6...v0.2.7
[0.2.6]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.5...v0.2.6
[0.2.5]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.4...v0.2.5
[0.2.4]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.3...v0.2.4
[0.2.3]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/Automattic/jetpack-account-protection/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-account-protection/compare/v0.1.0...v0.2.0
