# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.4.1] - 2026-12-28
### Fixed
- Podcast dashboard: Recognize existing shows configured with the older category setting. [#56619]
- Podcast Episode block: Stop lazy loading square cover art that shows near the top of the page. [#56564]
- Stats: Use UTC dates for all date-picker presets, labels, and selectable calendar days. [#56620]

## [2.4.0] - 2026-12-21
### Added
- Add a setting to redirect the podcast feed to a new host with an HTTP 301 redirect and an `<itunes:new-feed-url>` tag. [#56129]

### Changed
- Update package dependencies. [#56457]

## [2.3.3] - 2026-12-16
### Changed
- Distribution: Explain on the Pocket Casts row when show changes reach Pocket Casts and that there is no listing to claim. [#56138]
- Update package dependencies. [#55217]

### Fixed
- Feed: Keep episodes whose audio sits outside a Paid Content block. [#56238]
- Podcast Episode block: Show the linked title, author link, soundbites, alternate files, people, and metadata links in the editor preview to match the front end, and omit empty people lists. [#56113]

## [2.3.2] - 2026-12-11
### Changed
- Update dependencies. [#56025]

### Fixed
- Podcast Episode block: Keep episode text and links readable on dark themes. [#55690]

## [2.3.1] - 2026-12-09
### Fixed
- Feed: Leave episodes restricted to subscribers or paywalled out of the podcast feed.

## [2.3.0] - 2026-12-07
### Added
- Add a show type (episodic or serial) setting to Feed settings and output it as the itunes:type feed tag. [#55643]
- Mark podcast episodes with a "Podcast episode" label in the Posts list. [#55646]
- Podcast: Add iHeartRadio to the podcast directories you can submit your show to. [#55645]
- Tracks: Record an event when an episode is published in the podcast category without audio. [#55642]

### Changed
- Update package dependencies. [#55595] [#55619] [#55621]

### Fixed
- Episodes: Show the cover art set in an episode's Podcast Episode block instead of the show cover. [#55793]
- Podcast Episode block: Serve a sized cover image with srcset and dimensions for local attachments and keep the poster square. [#55705]
- Stop hiding podcast category posts without an audio block from Query block previews in the editor. [#55641]

## [2.2.9] - 2026-11-30
### Fixed
- Episodes: List only posts that have an audio or podcast episode block in the episode dashboard. [#55418]
- Feed: Make podcast apps pick up a new episode once its audio file is attached, instead of serving their cached feed. [#55381]

## [2.2.8] - 2026-11-23
### Changed
- Admin shell: Let Podcast join the shell on WordPress.com Simple sites too. [#55084]
- Admin shell: Record the dashboard view again when the shell shows the Podcast page again. [#55078]
- Dashboard: Load the media library when the cover image picker opens it, instead of on every page load. [#55122]
- Update dependencies. [#55058]

### Fixed
- Admin page: Reuse My Jetpack's lookup of the site's purchases instead of requesting the same list from WordPress.com a second time. [#55193]
- Dashboard: Stop logging a missing jetpackConfig error to the console on a full page load. [#55262]

## [2.2.7] - 2026-11-16
### Added
- Join the admin shell, so switching to and from other Jetpack dashboards skips the page load when the admin shell flag is on. [#54768]

### Changed
- Admin shell: Declare the page title and subtitle shown while the dashboard opens, when the admin shell flag is on. [#54945]
- Send usage stats without waiting for a response. [#54644]
- Update package dependencies. [#54703]

### Fixed
- Distribution: Warn about unlaunched sites and sites hidden from search engines. [#54663]
- Post-publish podcast promo: Keep the close button visible against the modal's header. [#54812]

## [2.2.6] - 2026-11-09
### Changed
- Update package dependencies. [#54391] [#54512]

## [2.2.5] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [2.2.4] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## [2.2.3] - 2026-10-26
### Changed
- Settings: Use the same cards, column width, and spacing as the other Jetpack settings screens. [#53608]

### Fixed
- Recognize Pro subscriptions and offer an available plan when Growth is retired. [#53854]
- Settings: Keep the newly picked category, explicit setting or cover image on screen while it saves, and go back to the saved one only if the save fails. [#53911]

## [2.2.2] - 2026-10-19
### Changed
- Update package dependencies. [#53004]

## [2.2.1] - 2026-10-14
### Fixed
- Load the dashboard's JavaScript translation catalogs so its strings are translated. [#53042]
- Stats: Give the downloads by location map an accessible name for screen readers. [#53516]

## [2.2.0] - 2026-10-12
### Added
- Podcast Episode block: Add a toggle to hide the episode author. [#53210]

## [2.1.7] - 2026-10-12
### Changed
- Update dependencies.

## [2.1.6] - 2026-10-05
### Changed
- Stats: Show the daily downloads chart tooltip on the shared chart tooltip surface. [#52850]
- Update package dependencies. [#52999]

## [2.1.5] - 2026-09-29
### Changed
- Internal updates.

## [2.1.4] - 2026-09-28
### Changed
- Use the shared wp-build-polyfills helper to order the screen-ID alias around wp-build's generated enqueue check. [#52583]

### Fixed
- Footer: Hide the "Products" and "Help" links when My Jetpack is unavailable. [#52557]
- Stats: Draw the daily downloads chart's gridlines at the same days as its labels. [#52588]

## [2.1.3] - 2026-09-21
### Changed
- Exclude source map files from the distributed package. [#52304]
- Update package dependencies. [#52187]

### Fixed
- Dashboard: Restore the admin screen ID after the wp-build enqueue check. [#52471]

## [2.1.2] - 2026-09-15
### Changed
- Hide the Podcast sidebar item when the Podcast module is not active. [#52156]
- Update dependencies. [#52269]

## [2.1.1] - 2026-09-09
### Changed
- Sidebar: Sort Jetpack menu items alphabetically, pinning My Jetpack to the top and external links and Settings to the bottom. [#52003]

### Deprecated
- Deprecate `Admin_Page::MENU_POSITION`; the Jetpack submenu now orders its internal pages alphabetically. [#52003]

## [2.1.0] - 2026-09-08
### Added
- Bump Mission Control stats for episode publishes, show launches, directory URL additions, and podcasting status changes on every host. [#51897]

### Changed
- Stats: Replace the date range picker with one built on the WordPress design system calendar. [#51902]
- Update package dependencies. [#51701]

### Fixed
- Stats: Open the date range calendar on the selected range. [#51951]

## [2.0.0] - 2026-09-01
### Changed
- Posts to Podcast: Scope the generated episodes list to the posts the current user can edit, matching the Posts screen. [#51816]
- Update package dependencies. [#51303] [#51802]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

## [1.5.1] - 2026-08-25
### Changed
- Update dependencies. [#51456]

## [1.5.0] - 2026-08-20
### Added
- Settings: Add an episode limit for the podcast feed. [#51247]

### Changed
- Distribution: Organize directories by automatic or manual submission, explain disabled actions, and link to live Pocket Casts shows. [#48917]
- Update dependencies. [#51190]
- Update package dependencies. [#51399]

### Fixed
- Feed: Resolve episode media in one batch so large podcast feeds render faster. [#51250]
- Feed: Speed up podcast feed generation on large catalogues. [#51211]

## [1.4.4] - 2026-08-10
### Changed
- Update package dependencies. [#50509]

## [1.4.3] - 2026-08-03
### Fixed
- Clarify that the dashboard sets up podcasting rather than enabling it a second time. [#51003]
- Fix the plan upgrade buttons linking to a checkout page the site owner cannot access. [#51006]
- Settings: Align setup checklist wording with the controls it points to. [#50862]
- Settings: Lock controls while a save is in progress so quick edits aren't lost. [#51004]

## [1.4.2] - 2026-07-27
### Changed
- Update dependencies. [#50719]
- Update package dependencies. [#50751]

## [1.4.1] - 2026-07-20
### Changed
- Update dependencies.

## [1.4.0] - 2026-07-16
### Added
- Podcast Episode: add editor controls for soundbites and alternate audio/video files, so the front-end seek buttons and Podcasting 2.0 feed tags that already render can now be authored.

### Changed
- Podcast: remove the unused `Episode_Block_Tags::render()` seam; production and tests compose `get_block_attrs()` + `render_from_attrs()` directly. No behavior change.
- Podcast Episode: the rich player is now a paid feature, gated in the editor for sites without a qualifying plan (an upgrade prompt on WordPress.com, hidden on self-hosted Jetpack like other paid blocks).
- Update package dependencies.

### Removed
- Podcast: drop the settings-saved analytics event.

### Fixed
- Podcast: count episodes published with the Podcast Episode block in publish telemetry.
- Podcast: derive the distribution feed URL from WordPress's canonical category-feed API so it stays valid on plain-permalink and no-trailing-slash sites instead of producing a malformed URL.
- Podcast: fix hardcoded upsell fallback URL to use the injected upgrade product.
- Podcast: preload the selected category so the settings picker shows it immediately instead of rendering blank while the category list loads.
- Podcast: show a clear message when episode play counts can't load, instead of quietly showing zero plays.
- Podcast feed: fixed missing episode details when the Podcast Episode block sits inside another block.
- Podcast feed: stop podcast feed pages from showing up short or empty.
- Podcast stats: fix time-window labels and show a loading state instead of stale numbers when switching periods.

## [1.3.2] - 2026-07-13
### Changed
- Stop exposing the `podcasting_*` options through core `/wp/v2/settings`; the dashboard now reads and writes them via the dedicated `wpcom/v2/podcast/settings` endpoint. [#50458]
- Update package dependencies. [#49272]
- Update README and MD files. [#50248]

### Fixed
- Distribution: Mirror the Pocket Casts submission verdict onto the local site options so the dashboard reflects show state on Jetpack/Atomic sites. [#50228]
- Episode: Render the full player in all contexts (including the RSS feed) so it shows in the WPCOM Reader on Atomic and Jetpack sites, with a linked title and a native media fallback link for clients that strip the player. [#50286]
- Feed: Emit a single `<enclosure>` per episode when a post has accumulated duplicate enclosure meta rows. [#50331]
- Include full episode show notes in the feed so podcast apps stop showing blank episodes. [#50312]
- Load the package whenever the module system initializes it, so self-hosted sites with the module active load the package correctly. [#50242]

## [1.3.1] - 2026-07-06
### Added
- Podcast Episode block: Render the full interactive player in the WordPress.com Reader. [#50057]

### Changed
- Update package dependencies. [#50097] [#50183]

### Fixed
- Dashboard: Improve spacing, CTA sizing, and menu placement. [#50059]
- Minify JS in production build. [#50130]
- Welcome screen: Confirm podcasting is included instead of showing an upgrade prompt when the site's plan already covers it. [#50062]

## [1.3.0] - 2026-06-29
### Changed
- Centralize podcatcher host allowlist in PHP script data and preload mount-time REST responses to drop first-render round-trips. [#49969]
- Show a "Connect Jetpack" prompt on Stats and Episodes when the site isn't connected, instead of an upsell or an error. [#49989]
- Resolve the premium gate over the Jetpack connection so self-hosted Growth sites unlock paid surfaces, and point the upsell at the Growth plan. [#49942]
- Update package dependencies. [#49271]

### Fixed
- Don't show the "Connect Jetpack" prompt on Simple and Atomic sites, which have no Jetpack site connection. [#50022]

## [1.2.0] - 2026-06-25
### Added
- Register the Podcast submenu under the Jetpack menu on self-hosted sites when the module is active. [#49918]

### Changed
- Defer podcast REST endpoint instantiation so the endpoint classes only load on REST API requests. [#49803]
- Update package dependencies. [#49831]

## [1.1.1] - 2026-06-22
### Changed
- Update the Apple Podcasts category list to match the current taxonomy, validate topic input, and recommend a subcategory when a broad category is selected. [#49789]

## [1.1.0] - 2026-06-18
### Added
- Add a persistent "Create episode" button to the `/podcast` page header and a server-side prefill that assigns the configured category (and, on Premium, inserts the Podcast Episode block) when `post-new.php?podcast_episode=1` is opened.
- Create AI Podcast: Limit the "from specific posts" selection to 25 posts and surface a hint indicating the cap.
- Allow the package to load on self-hosted Jetpack sites behind the default-off `jetpack_podcast_for_the_world` filter.
- Ignore a deleted podcast category and add a raw show image URL accessor.
- Episode block: Add email renderer for the WooCommerce Email Editor.

### Changed
- Add a dedicated wpcom/v2 REST endpoint for site settings and load/save them through it from the dashboard, reachable on Simple, WoA, and self-hosted from a single definition.
- Align the distribution readiness notices with their settings field labels so it's clear which field each one refers to.
- Drop stale references to the removed jetpack_podcast_untangle gate and at-pressable-podcasting bridge from package docs.
- Gate the Posts to Podcast sub-feature to WordPress.com Simple and WoA hosts so it does not load on self-hosted Jetpack once the rest of the package becomes available there.
- Simplify REST endpoint and settings internals by dropping singleton init guards and single-use constants. No functional change.
- Posts to Podcast: Make the Create AI Podcast page available to connected users.
- Update package dependencies.

### Removed
- Remove the jetpack_podcast_untangle gate now that the legacy podcasting stack and at-pressable-podcasting bridge are gone; the package owns the experience unconditionally.

### Fixed
- Add a TypeScript config so dashboard route files type-check correctly.
- Create AI Podcast: Register the Media submenu without an `is_admin()` guard so it appears in the Calypso nav, not just wp-admin.
- Create AI Podcast: Require a connected WordPress.com account.
- Fix the "Create episode" button hover state to match standard Jetpack primary buttons.
- Fix a podcast app creating a new listing when visiting your feed instead of just confirming the one you already started.
- Fix empty episode descriptions in the feed when no excerpt is set.
- Resolve the blog ID via `Connection_Manager::get_site_id()` for feed enclosure URLs and tracks events so Atomic sites use the correct WPCOM site ID instead of 1.

## [1.0.2] - 2026-05-20
### Changed
- Podcast: default jetpack_podcast_untangle to true. The new package now owns the experience on every Simple and Atomic site by default; the filter stays as an escape hatch for forcing the legacy stack back on.

### Fixed
- Podcast: surface a Show notes textarea in the Podcast Episode block (synced with the post Excerpt) so authors know where the episode description in Apple Podcasts / Spotify / Pocket Casts comes from. Strip non-podcast RSS chrome from the feed: drop content:encoded (full post body + image EXIF), media:content (avatar + post images), per-item categories, and the comments-link cluster.

## [1.0.1] - 2026-05-20
### Added
- Podcast feed: surface per-episode metadata (transcript, location, license, people, soundbites, alternate enclosures, episode/season numbers) from the Podcast Episode block.

### Changed
- Podcast: rename the Distribution "Live" state badge to "Submitted" — the underlying signal is a crawler hit, not directory publication.
- Podcast Episode: swap inline chapters editor for a chapters JSON file uploader; feed now emits podcast:chapters.

### Fixed
- Podcast: proxy stats and Pocket Casts submit through Jetpack REST routes so the dashboard works on Atomic.
- Podcast: stop leaking body content into the episode RSS description, and drop the broken chapters JSON upload button in favor of a URL-only field with a soft warning when the URL doesn't look like JSON.
- Podcast feed: skip items without an enclosure and restore episode descriptions.
- Podcast feed: strip the blavatar, site-icon, and rss-cloud channel tags from the podcast RSS feed so the output stays iTunes-compliant once the untangle filter is flipped globally.
- Podcast settings + block polish from the regression sweep: decode HTML entities in the episode block title preview, defer Podcast Topics saves until focus leaves the field, persist empty Summary values, and align the block's season/episode number inputs with the feed's positive-integer requirement.
- Reduce podcast setup to a single click when you create a new category from the setup modal.

## [1.0.0] - 2026-05-19
### Security
- Podcast: escape title overrides, descriptions, and iTunes category attribute values for the RSS feed to prevent malformed XML. [#48876]

### Added
- Add a Free and Premium plan card to the podcast welcome screen so users can see what podcasting includes per plan before they enable. [#48800]
- Add the Podcast Episode block. Embeds a single podcast episode from an audio or video file with Podcasting 2.0 metadata. Registration is gated behind the `jetpack_podcast_untangle` filter (default off). [#48546]
- Create AI Podcast: emit client-side tracks events for page view, generation request, episode plays, draft opens, pagination, and the quota banner / upgrade CTAs. [#48900]
- Dashboard: gate the Episodes tab on Premium product access, with a blurred locked-preview overlay for free users. [#48885]
- Default the untangle gate to enabled for A8C-proxied requests so Automatticians dogfood the new package on Simple and Atomic. [#48699]
- Distribution tab: show Pending/Live state badges next to each podcast directory. [#48915]
- Pocket Casts: replace the 3-step submit modal with a one-click Relay API flow that reflects pending/submitted state on the button and surfaces rejection reasons inline. [#48732]
- Podcast: add product-access gate (Podcast_Gate::has_product_access) and grandfather sticker constant. [#48702]
- Podcast Welcome: require a category when enabling podcasting. [#48825]
- Posts to Podcast: Add an editor modal inviting eligible sites to create a podcast episode after publishing a post. [#48902]
- Posts to Podcast: new Media > Create AI Podcast wp-admin page for generating podcast episode drafts from posts via the wpcom-side pipeline. Pick posts to include or use a recent-posts window, steer the output with a free-form prompt, watch a remaining-credits indicator backed by the quota-snapshot endpoint, and resume polling across page reloads. The page is plain PHP plus a vanilla-JS island — no React or wp-build chassis for this surface. Feature is wpcom-only; self-hosted Jetpack sites don't see the menu. [#48774]
- Stats tab: render show- and episode-level podcast download stats. [#48614]

### Changed
- Build: Run webpack and wp-build scripts concurrently. [#48794]
- Create AI Podcast: map 429 responses (including non-JSON edge rate-limit pages) to "Out of credits" and other non-JSON failures to "An unexpected error occurred." instead of "The response is not a valid JSON response."; decode HTML entities in the posts-picker titles so values like "&nbsp;" no longer render literally; add an "Experimental" badge to the intro banner; instrument the generation poller and post-publish promo with Tracks events for funnel analysis. [#48949]
- Create AI Podcast: visual polish, floating toast notices, dismissible notices, generated episodes list, server-side bootstrap, and credits panel with reset messaging. [#48900]
- Distribution: refresh Apple Podcasts, Spotify, YouTube Music, Amazon Music, and Podcast Index logos with current brand marks. Rename the YouTube directory to YouTube Music. Map matching slugs in the Stats "By app" and "Top app" labels. [#48879]
- Episodes stats: detect 402 responses from the episode stats endpoint as a Premium-required state. [#48703]
- Episode stats: dispatch the premium-required state on the `podcast_premium_required` error code instead of HTTP 402. [#48885]
- Exclude development files from production builds. [#47365]
- Podcast: grandfather Premium access by site registration date; drop the sticker-based grandfathering path. [#48894]
- Podcast: narrow grandfather rule to sites registered before the cutoff that are also on a paid plan. [#48905]
- Podcast: serve square cover art in the feed by center-cropping via Photon, regardless of source aspect ratio. [#48938]
- Podcast: visual polish on the Stats tab — keep horizontal padding at narrow widths, lighter card headers, and integer-only axis ticks on the Downloads chart. [#48722]
- Podcast dashboard: opt into the shared `jp-admin-page-tabs--minimal` modifier so the tab strip aligns with the page header and labels use the design-system font size. [#48908]
- Podcast dashboard: reorder tabs so Stats appears first, followed by Episodes, Distribution, and Settings. [#48789]
- Podcast Episode: enrich front-end schema.org markup and make chapter / soundbite list items click-to-seek in the audio player. [#48793]
- Podcast Episode block: delegate the untangle gate to Podcast::is_enabled() so the block honors the same default as the rest of the package. [#48907]
- Podcast Episodes: fall back to the show cover image when an episode has no featured image. [#48790]
- Podcast Episodes: open the episode stats drilldown from a play-count click in the Episodes tab. [#48792]
- Podcast Settings: create new categories inline without leaving the podcast dashboard. [#48791]
- Podcast stats: rebuild summary tiles and bar list rows on @wordpress/components primitives. [#48742]
- Podcast stats dashboard: replace period dropdown with Calypso Stats date range picker (presets, calendar, custom from/to). [#48742]
- Polish the podcast setup flow: pin the post-setup destination to Settings, add a lead-in to the category picker modal, and surface a "+ Create episode" CTA on the empty Episodes state. [#48882]
- Settings: Add a "Cover image" subheading above the cover image control and rename the "Podcast category" section to "Post category". [#48880]
- Stats: Use Studio Blue (#3858e9) for bar colors on every surface, matching Calypso defaults. [#48888]
- Stats tab: Align Top episodes, By app, and Locations cards with the WordPress.com Stats card module look (real border, larger header, and 24px padding). [#48761]
- Update welcome screen copy to lead with the blog and newsletter story, and refresh the feature boxes and how-it-works steps. [#48796]

### Fixed
- Always show the Disable podcasting card on the settings tab, and return the user to the welcome screen after disabling, so the back-out flow works before a category has been chosen. [#48797]
- Create AI Podcast: Clarify that free trial credits do not reset. [#48957]
- Create AI Podcast: serve the generated-episodes list directly from the site database so it works on Atomic installs. [#48900]
- Distribution: revert Podcast Index logo to previous version. [#48922]
- Podcast: enqueue WP media library so the cover image selector loads. [#48720]
- Podcast: skip rewriting the RSS enclosure URL through the stats endpoint when the URL does not resolve to a local attachment, so externally hosted enclosures stay playable. [#48878]
- Polish Podcast dashboard styles: match placeholder thumbnail size to populated thumbnails, and space out the Distribution tab's warning notice. [#48920]

## 0.1.0 - 2026-05-11
### Added
- Add initial package gated behind the `jetpack_podcast_untangle` filter. [#48556]
- Dashboard: Add an empty wp-build dashboard scaffold and the "Jetpack > Podcast" wp-admin entry. [#48557]
- Dashboard: Fill in the four tab panels: Welcome onboarding, Settings form, Episodes list, and Distribution submission flow. [#48667]
- Feed: Register `<itunes:*>` / `<googleplay:*>` channel and item tags, podcatcher detection, and stats-tracked enclosure URLs for the configured podcast category. [#48658]
- Settings: Register the `podcasting_*` option schema with REST exposure and Jetpack Sync opt-in. [#48597]
- Tracks: Record podcast publishing, media uploads, status changes, podcatcher show-URL submissions, and settings saves. [#48665]

### Changed
- Dashboard: Replace the wp-build placeholder with page chrome and tab navigation. [#48559]
- Dashboard: Slim down wp-build wiring to the Backup pattern. [#48600]

[2.4.1]: https://github.com/Automattic/jetpack-podcast/compare/v2.4.0...v2.4.1
[2.4.0]: https://github.com/Automattic/jetpack-podcast/compare/v2.3.3...v2.4.0
[2.3.3]: https://github.com/Automattic/jetpack-podcast/compare/v2.3.2...v2.3.3
[2.3.2]: https://github.com/Automattic/jetpack-podcast/compare/v2.3.1...v2.3.2
[2.3.1]: https://github.com/Automattic/jetpack-podcast/compare/v2.3.0...v2.3.1
[2.3.0]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.9...v2.3.0
[2.2.9]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.8...v2.2.9
[2.2.8]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.7...v2.2.8
[2.2.7]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.6...v2.2.7
[2.2.6]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.5...v2.2.6
[2.2.5]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.4...v2.2.5
[2.2.4]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.3...v2.2.4
[2.2.3]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.2...v2.2.3
[2.2.2]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.1...v2.2.2
[2.2.1]: https://github.com/Automattic/jetpack-podcast/compare/v2.2.0...v2.2.1
[2.2.0]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.7...v2.2.0
[2.1.7]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.6...v2.1.7
[2.1.6]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.5...v2.1.6
[2.1.5]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.4...v2.1.5
[2.1.4]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.3...v2.1.4
[2.1.3]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.2...v2.1.3
[2.1.2]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.1...v2.1.2
[2.1.1]: https://github.com/Automattic/jetpack-podcast/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/Automattic/jetpack-podcast/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/Automattic/jetpack-podcast/compare/v1.5.1...v2.0.0
[1.5.1]: https://github.com/Automattic/jetpack-podcast/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/Automattic/jetpack-podcast/compare/v1.4.4...v1.5.0
[1.4.4]: https://github.com/Automattic/jetpack-podcast/compare/v1.4.3...v1.4.4
[1.4.3]: https://github.com/Automattic/jetpack-podcast/compare/v1.4.2...v1.4.3
[1.4.2]: https://github.com/Automattic/jetpack-podcast/compare/v1.4.1...v1.4.2
[1.4.1]: https://github.com/Automattic/jetpack-podcast/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/Automattic/jetpack-podcast/compare/v1.3.2...v1.4.0
[1.3.2]: https://github.com/Automattic/jetpack-podcast/compare/v1.3.1...v1.3.2
[1.3.1]: https://github.com/Automattic/jetpack-podcast/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/Automattic/jetpack-podcast/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/Automattic/jetpack-podcast/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/Automattic/jetpack-podcast/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/Automattic/jetpack-podcast/compare/v1.0.2...v1.1.0
[1.0.2]: https://github.com/Automattic/jetpack-podcast/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/Automattic/jetpack-podcast/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/Automattic/jetpack-podcast/compare/v0.1.0...v1.0.0
