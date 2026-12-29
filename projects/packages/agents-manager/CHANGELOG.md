# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.14.0] - 2026-12-28
### Added
- Add the `agents_manager_should_pre_render_sidebar` filter, so an integration whose variant mounts no app can skip the pre-rendered open sidebar, and make `passes_admin_checks()` and `is_block_editor()` public. [#56245]

## [0.13.1] - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## [0.13.0] - 2026-12-16
### Added
- Pass on whether the user turned off the site tools for AI agents. A failed request for the state now returns an error instead of the defaults. [#56200]

### Changed
- Update package dependencies. [#55217]

## [0.12.15] - 2026-12-10
### Changed
- Update dependencies. [#56025]

## [0.12.14] - 2026-12-07
### Changed
- Update package dependencies. [#55595] [#55619]

## [0.12.13] - 2026-11-23
### Fixed
- Atomic: Read the WordPress.com blog ID through Jetpack_Options, so that a migrated site gets its own ID. [#54739]

## [0.12.12] - 2026-11-16
### Changed
- Update package dependencies. [#54703]

## [0.12.11] - 2026-11-09
### Changed
- Update package dependencies. [#54391] [#54512]

## [0.12.10] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [0.12.9] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

### Removed
- Remove the unused router history and last activity preferences. [#54157]

## [0.12.8] - 2026-10-26
### Changed
- Internal updates.

## [0.12.7] - 2026-10-19
### Changed
- Update package dependencies. [#53004] [#53806]

## [0.12.6] - 2026-10-14
### Changed
- Update dependencies.

## [0.12.5] - 2026-10-12
### Changed
- Internal updates.

## [0.12.4] - 2026-10-05
### Changed
- Update package dependencies. [#52999]

## [0.12.3] - 2026-09-23
### Changed
- Remove obsolete CIAB and unified experience integration paths. [#52484]

### Fixed
- Exclude `src/js/` from published package. [#52650]

## [0.12.2] - 2026-09-21
### Changed
- Update package dependencies. [#52187]

## [0.12.1] - 2026-09-15
### Changed
- Update dependencies. [#52269]
- Update package dependencies. [#52297]

## [0.12.0] - 2026-09-08
### Added
- Expose the deployed build version to the frontend as `agentsManagerData.version`. [#51658]

### Changed
- Admin bar nodes: Send the icon name in `meta.icon` instead of SVG markup, so REST consumers resolve it against their own icon set. [#51883]
- Name the admin bar's AI chat button “Agent”, render an “Agent” label beside its icon while the chat is hidden, and rename its `meta.icon` key from `ask-ai` to `sparkle`. [#51926]
- Update package dependencies. [#51701]

## [0.11.0] - 2026-09-01
### Changed
- Make the help and Ask AI admin bar nodes available from the admin-bar REST endpoints, with the label, icon and destination a client needs. [#51657]

### Deprecated
- Deprecate `WP_REST_Jetpack_AI_JWT` in favor of `Automattic\Jetpack\Connection\REST_Jetpack_AI_JWT`; the route now lives in the Connection package. [#51629]

## [0.10.0] - 2026-08-26
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.9.5] - 2026-08-19
### Changed
- Update package dependencies. [#51399]

## [0.9.4] - 2026-08-14
### Added
- Expose the Automattician tracking signal to the Agents Manager frontend. [#51217]

## [0.9.3] - 2026-08-11
### Fixed
- Agents Manager: skip the sidebar pre-render when the user has no WordPress.com connection, so a stale cached open state no longer flashes a shell the app never mounts into after disconnecting. [#51158]

## [0.9.2] - 2026-08-10
### Added
- Expose `isWpcomPlatform` in the `agentsManagerData` inline data so the frontend can gate WordPress.com-only menu items. [#51067]

## [0.9.1] - 2026-08-06
### Fixed
- Allow integrations to request the full Agents Manager shell without taking over the Help Center. [#50922]

## [0.9.0] - 2026-08-03
### Changed
- Dock the AI sidebar on shorter screens instead of floating it over the page content. [#50999]

### Fixed
- Fix missing AI entry points in the editor admin bar on sites running Gutenberg 23.5 or later. [#50905]
- Prevent Agents Manager from loading a second time inside plugin information modals. [#50921]

## [0.8.4] - 2026-07-27
### Changed
- Update package dependencies. [#50751]

## [0.8.3] - 2026-07-22
### Changed
- Internal updates.

## [0.8.2] - 2026-07-20
### Changed
- Update package dependencies. [#50510] [#50529]

## [0.8.1] - 2026-07-13
### Changed
- Update dependencies.

## [0.8.0] - 2026-07-09
### Changed
- Site Editor: Restore the AI chat on the navigation view. [#50273]

## [0.7.0] - 2026-07-06
### Added
- Load translation files for the UI so it can be displayed in the user's language. [#50069]

### Changed
- Show the editor Ask AI button whenever manager is enabled, instead of only in dev contexts. [#50075]
- Update package dependencies. [#50097] [#50183]

### Fixed
- Site Editor: Skip the docked-sidebar pre-render on the navigation view, where the chat can't dock — only the editing canvas (`?canvas=edit`) docks the chat. [#50120]

## [0.6.0] - 2026-06-29
### Added
- Add Ask AI and Help entry points to the block editor omnibar. [#49967]

## [0.5.3] - 2026-06-26
### Changed
- Internal updates.

## [0.5.2] - 2026-06-23
### Changed
- Update package dependencies. [#49831]

## [0.5.1] - 2026-06-22
### Changed
- Update package dependencies. [#49691] [#49757]

### Fixed
- Dequeue Help Center only in the block editor when the full unified experience is active, so Help Center stays available in block-editor-only mode. [#49750]

## [0.5.0] - 2026-06-15
### Changed
- Update package dependencies. [#49631]

### Fixed
- Agents Manager: Bootstrap hooks exactly once even if multiple versions of the class are shipped. [#49636]
- Agents Manager: drive the sidebar pre-render from the persisted open state (cached in a transient) instead of a path-scoped cookie, and only pre-render where the app is actually loaded, so closing the assistant on another domain no longer leaves a stale sidebar shell behind. [#49439]

## [0.4.0] - 2026-06-15
### Added
- Add a standalone AI chat button to the admin bar. [#49455]
- Persist the Agents Manager minimized and last-activity state via the open-state endpoint. [#49565]

## [0.3.2] - 2026-06-10
### Changed
- Update package dependencies. [#49273] [#49492]

## [0.3.1] - 2026-06-08
### Changed
- Internal updates.

## [0.3.0] - 2026-06-05
### Added
- Agents Manager: Add the jetpack-ai-jwt REST endpoint, moved from the My Jetpack package. [#49415]

## [0.2.1] - 2026-06-03
### Fixed
- Agents Manager: Include build folder when pushing changes to mirror repo. [#49383]

## [0.2.0] - 2026-06-03
### Added
- Agents Manager: Ensure sidebar preserves open state on load. [#49325]

## 0.1.0 - 2026-06-02
### Added
- Agents Manager: Allow overriding variant and sectionName through filters [#49283]
- Initial version, extracted from Jetpack MU WPCOM to its own package for external consumption. [#49202]

[0.14.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.13.1...v0.14.0
[0.13.1]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.15...v0.13.0
[0.12.15]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.14...v0.12.15
[0.12.14]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.13...v0.12.14
[0.12.13]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.12...v0.12.13
[0.12.12]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.11...v0.12.12
[0.12.11]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.10...v0.12.11
[0.12.10]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.9...v0.12.10
[0.12.9]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.8...v0.12.9
[0.12.8]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.7...v0.12.8
[0.12.7]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.6...v0.12.7
[0.12.6]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.5...v0.12.6
[0.12.5]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.4...v0.12.5
[0.12.4]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.3...v0.12.4
[0.12.3]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.2...v0.12.3
[0.12.2]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.1...v0.12.2
[0.12.1]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.12.0...v0.12.1
[0.12.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.11.0...v0.12.0
[0.11.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.9.5...v0.10.0
[0.9.5]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.9.4...v0.9.5
[0.9.4]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.9.3...v0.9.4
[0.9.3]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.9.2...v0.9.3
[0.9.2]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.9.1...v0.9.2
[0.9.1]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.9.0...v0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.8.4...v0.9.0
[0.8.4]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.8.3...v0.8.4
[0.8.3]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.5.3...v0.6.0
[0.5.3]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.3.2...v0.4.0
[0.3.2]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-agents-manager/compare/v0.1.0...v0.2.0
