# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.6.0] - 2026-12-01
### Added
- Support xUnit XML reports in Slack test result notifications. [#50912]

### Changed
- Update package dependencies. [#53678] [#53806] [#54082] [#54382] [#54383] [#54704] [#55623]

### Fixed
- Harden Slack markdown handling. [#55683]
- Support workflow_dispatch events without grouping unrelated manual runs. [#50649]

## [0.5.2] - 2026-10-15
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Update package dependencies. [#48118] [#49012] [#49755] [#49828] [#51009] [#51400] [#51665] [#52297] [#52893]

## [0.5.1] - 2026-04-13
### Changed
- Convert to ESM. This should not affect the operation of the action. [#46995]
- Update package dependencies. [#46609] [#46620] [#46936] [#47217] [#47373] [#47593] [#47799] [#47818]

## [0.5.0] - 2026-01-12
### Changed
- Update package dependencies. [#45753] [#45958] [#45961] [#46080]
- Use the node24 runner instead of the deprecated node20 runner. [#45903]

## [0.4.2] - 2025-09-08
### Changed
- Update package dependencies. [#44217]

### Fixed
- Do not consider "skipped" jobs as a failure. [#44520]

## [0.4.1] - 2025-07-04
### Changed
- Update package dependencies. [#43407] [#43478] [#43914]

## [0.4.0] - 2025-05-13
### Changed
- Slack API: update file upload logic in preparation for files.upload deprecation [#43196]
- Update package dependencies. [#41852] [#43348]

## [0.3.3] - 2025-02-05
### Changed
- Update docs with permissions for GitHub Apps and fine-grained access tokens. [#40633]
- Updated package dependencies. [#40831] [#41233]

## [0.3.2] - 2024-12-04
### Added
- Document required Slack scopes. [#39359]
- Enable test coverage. [#39961]

## [0.3.1] - 2024-08-29
### Changed
- Updated package dependencies. [#36097] [#36757] [#37706] [#38864]

### Fixed
- Lossless image optimization for images (should improve performance with no visible changes). [#38750]
- Update version of `actions/download-artifact` in documentation. [#36949]

## [0.3.0] - 2024-02-07
### Changed
- Update doc example to use `actions/upload-artifact@v4`. [#34997]
- Updated package dependencies. [#33650] [#34193] [#34427] [#35385]
- Use the node20 runner instead of the deprecated node16 runner. [#35262]

## [0.2.1] - 2023-04-07
### Changed
- Updated package dependencies.

### Fixed
- Clean up JavaScript eslint issues.

## [0.2.0] - 2023-01-11
### Added
- Added support for repository_dispatch event

### Changed
- Notification rules for suites: match a partial suite name

## 0.1.0 - 2022-11-01
### Added
- Add failure details from Playwright test runner JSON report
- Add rules configuration
- Add suite name option
- Add tests
- Initial release
- Tooling: enable automatic GitHub releases when a new version of the action is tagged, so the new version can be made available in the GitHub Actions marketplace.
- Upload screenshots from Playwright
- Use glob pattern to define refs in notification rules

### Changed
- Group notifications
- Improved tests
- Only send notifications for failures
- Style notifications
- Truncate long commit messages
- Updated package dependencies.

### Fixed
- Fixed missing commit url for workflow_run event
- Fixed notifications for event of type schedule
- Fixed notifications for schedule event
- Fix empty blocks for unsupported events. Add support for workflow_run event.
- Remove duplicated last run button for scheduled event notification
- Remove duplicated last run button for workflow_run events

[0.6.0]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.5.2...v0.6.0
[0.5.2]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.4.2...v0.5.0
[0.4.2]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.4.1...v0.4.2
[0.4.1]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.3.3...v0.4.0
[0.3.3]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/action-test-results-to-slack/compare/v0.1.0...v0.2.0
