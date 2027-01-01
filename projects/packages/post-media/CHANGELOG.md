# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.3.10] - 2026-12-28
### Fixed
- Fix the gallery URL filter staying attached after looking up gallery images, which made get_post_gallery() return empty HTML. [#54807]

## [0.3.9] - 2026-12-18
### Changed
- Update dependencies.

## [0.3.8] - 2026-12-16
### Changed
- Update dependencies.

## [0.3.7] - 2026-12-10
### Changed
- Update dependencies. [#56033]

## [0.3.6] - 2026-12-09
### Fixed
- Images: Offer only the featured image of a post whose content is restricted to subscribers or paywalled.
- Shortcodes: Ignore non-string query values when extracting YouTube IDs.

## [0.3.5] - 2026-12-04
### Fixed
- Twitter Cards: Send X a 1200px wide image instead of 640px, so large summary cards are no longer blurry. [#55654]

## [0.3.4] - 2026-11-16
### Fixed
- X cards: Use the Open Graph fallback image and skip SVG site icons. [#54729]

## [0.3.3] - 2026-10-26
### Changed
- Internal updates.

## [0.3.2] - 2026-10-14
### Fixed
- Recognize YouTube live links (youtube.com/live/...) when extracting a video ID. [#53564]

## [0.3.1] - 2026-10-05
### Fixed
- Catch PHP warnings when data doesn't match expected shape. [#53057]

## [0.3.0] - 2026-09-28
### Deprecated
- Twitter Cards: Deprecate the Twitter Site Tag settings field methods, which no longer render or save anything now that Settings > Sharing owns that setting. [#52727]

## [0.2.0] - 2026-09-01
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [0.1.6] - 2026-06-15
### Changed
- Internal updates.

## [0.1.5] - 2026-06-08
### Changed
- Internal updates.

## [0.1.4] - 2026-06-01
### Fixed
- WooCommerce: Include product gallery images when extracting post media. [#49170]

## [0.1.3] - 2026-05-19
### Changed
- Internal updates.

## [0.1.2] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.1.1] - 2026-02-26
### Changed
- Use the new `Images` class instead of `Jetpack_PostImages` in Twitter Cards. [#47249]

## 0.1.0 - 2026-02-23
### Added
- Add `Images` class (copy of `Jetpack_PostImages`) for extracting images from WordPress posts. [#47208]
- Add `Shortcodes` class with methods to extract media identifiers from shortcode attributes (YouTube, Vimeo, TED, VideoPress, Hulu, Archive.org). [#47200]
- Initial version. [#47164]
- Twitter Cards: Add `Twitter_Cards` class with methods for generating Twitter Card meta tags. [#47169]

[0.3.10]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.9...v0.3.10
[0.3.9]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.8...v0.3.9
[0.3.8]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.7...v0.3.8
[0.3.7]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.6...v0.3.7
[0.3.6]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.5...v0.3.6
[0.3.5]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.4...v0.3.5
[0.3.4]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.3...v0.3.4
[0.3.3]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.2...v0.3.3
[0.3.2]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-post-media/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-post-media/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-post-media/compare/v0.1.6...v0.2.0
[0.1.6]: https://github.com/Automattic/jetpack-post-media/compare/v0.1.5...v0.1.6
[0.1.5]: https://github.com/Automattic/jetpack-post-media/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/Automattic/jetpack-post-media/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/Automattic/jetpack-post-media/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/Automattic/jetpack-post-media/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/Automattic/jetpack-post-media/compare/v0.1.0...v0.1.1
