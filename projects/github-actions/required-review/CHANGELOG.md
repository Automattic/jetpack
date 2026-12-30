# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [6.0.1] - 2026-12-01
### Changed
- Update package dependencies. [#53678] [#53806] [#54704]

## [6.0.0] - 2026-10-15
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Update package dependencies. [#49012] [#49634] [#49828] [#50684] [#50812] [#50813] [#51665] [#52297] [#52948]
- Yaml parsing is more strict, due to a dependency update to `js-yaml` v5. If you get errors that your requirements file is not valid, check your syntax. [#50812]

## [5.0.1] - 2026-04-13
### Changed
- Convert to ESM. This should not affect the operation of the action. [#46904]
- Update package dependencies. [#46620] [#47787] [#47799]

## [5.0.0] - 2026-01-12
### Added
- Action output: display the teams required for review in the action output. [#45392]

### Changed
- Update package dependencies. [#45940] [#45958]
- Use the node24 runner instead of the deprecated node20 runner. [#45903]

## [4.1.2] - 2025-09-08
### Changed
- Update package dependencies. [#44217]

## [4.1.1] - 2025-07-04
### Changed
- Update package dependencies. [#43407]

## [4.1.0] - 2025-04-02
### Added
- Add `is-author-or-reviewer` condition. [#41966]

### Changed
- Update package dependencies. [#41852]

### Fixed
- Fix check for empty team lists. [#41966]

## [4.0.2] - 2025-01-09
### Changed
- Update docs with permissions for GitHub Apps and fine-grained access tokens. [#40633]
- Updated package dependencies. [#40806]

### Fixed
- Avoid trying to request reviews from bot accounts. [#39895]

## [4.0.1] - 2024-08-29
### Changed
- Updated package dependencies. [#36757]

### Fixed
- Don't request review from the PR author. [#37653]

## [4.0.0] - 2024-02-07
### Added
- Added support for GitHub Enterprise by replacing github.com with a dynamic variable [#32974]

### Changed
- Updated package dependencies. [#33650]
- Use the node20 runner instead of the deprecated node16 runner. [#35262]

## [3.1.0] - 2023-07-06
### Added
- Added `consume` option for requirements. [#29317]
- Option to request review if requirement is not satisfied. [#30653]

### Changed
- Updated package dependencies. [#29855]

### Fixed
- Don't fail on case mismatch for `@singleuser` pseudo-teams. [#29322]

## [3.0.2] - 2023-02-07
### Changed
- Minor internal updates.

## [3.0.1] - 2022-10-28
### Added
- Add optional input which fails review required status checks instead of leaving them pending. [#25091]
- Tooling: enable automatic GitHub releases when a new version of the action is tagged, so the new version can be made available in the GitHub Actions marketplace. [#25935]

### Changed
- Updated package dependencies.

### Fixed
- Ignore reviews with state "COMMENTED" when determining whether a reviewer has approved or not [#26249]

## [3.0.0] - 2022-07-06
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]
- The `token` parameter was effectively required, as the default `GITHUB_TOKEN` lacks the ability to read team membership. The parameter is now explicitly required. [#23995]
- Updated package dependencies. [#24045, #24573]
- Use the node16 runner instead of the deprecated node12 runner. [#23389]

### Fixed
- Fix handling of re-reviews, only look at the latest review per user. [#24000]

## [2.2.2] - 2022-02-09
### Changed
- Core: update description and metadata before to publish to marketplace.
- General: update required node version to v16.13.2

## [2.2.1] - 2021-11-02
### Changed
- Allow Node ^14.17.6 to be used in this project. This shouldn't change the behavior of the code itself.
- Updated package dependencies.
- Use Node 16.7.0 in tooling. This shouldn't change the behavior of the code itself.

## [2.2.0] - 2021-08-20
### Fixed
- A negated pattern (other than the first) now removes previously-matched paths, rather than unexpectedly adding _all_ the paths that don't match the pattern.

## [2.1.0] - 2021-08-12
### Added
- Added autotagger action to simplify releases
- Added support for naming individual users as required reviewers
- Created a changelog from the git history with help from [auto-changelog](https://www.npmjs.com/package/auto-changelog).

### Changed
- Updated package dependencies
- Updated `@actions/github` with attendent code adjustments.
- Update node version requirement to 14.16.1

## [2.0.0] - 2021-02-03

- Rewrite required-review action to add path-based requirements

## 1.0.0 - 2020-04-17

- Initial release

[6.0.1]: https://github.com/Automattic/action-required-review/compare/v6.0.0...v6.0.1
[6.0.0]: https://github.com/Automattic/action-required-review/compare/v5.0.1...v6.0.0
[5.0.1]: https://github.com/Automattic/action-required-review/compare/v5.0.0...v5.0.1
[5.0.0]: https://github.com/Automattic/action-required-review/compare/v4.1.2...v5.0.0
[4.1.2]: https://github.com/Automattic/action-required-review/compare/v4.1.1...v4.1.2
[4.1.1]: https://github.com/Automattic/action-required-review/compare/v4.1.0...v4.1.1
[4.1.0]: https://github.com/Automattic/action-required-review/compare/v4.0.2...v4.1.0
[4.0.2]: https://github.com/Automattic/action-required-review/compare/v4.0.1...v4.0.2
[4.0.1]: https://github.com/Automattic/action-required-review/compare/v4.0.0...v4.0.1
[4.0.0]: https://github.com/Automattic/action-required-review/compare/v3.1.0...v4.0.0
[3.1.0]: https://github.com/Automattic/action-required-review/compare/v3.0.2...v3.1.0
[3.0.2]: https://github.com/Automattic/action-required-review/compare/v3.0.1...v3.0.2
[3.0.1]: https://github.com/Automattic/action-required-review/compare/v3.0.0...v3.0.1
[3.0.0]: https://github.com/Automattic/action-required-review/compare/v2.2.2...v3.0.0
[2.2.2]: https://github.com/Automattic/action-required-review/compare/v2.2.1...v2.2.2
[2.2.1]: https://github.com/Automattic/action-required-review/compare/v2.2.0...v2.2.1
[2.2.0]: https://github.com/Automattic/action-required-review/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/Automattic/action-required-review/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/Automattic/action-required-review/compare/v1...v2.0.0
