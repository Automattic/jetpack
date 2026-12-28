# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.18.2] - 2026-12-28
### Changed
- Align the overview cards with the Protect dashboard. [#56490]

## [0.18.1] - 2026-12-21
### Changed
- Update dependencies.

## [0.18.0] - 2026-12-18
### Added
- Add an optional Person identifier that several sites can share. [#56008]

## [0.17.0] - 2026-12-16
### Added
- Add a check for whether a media file outside a post's Paid Content blocks is public. [#56238]

### Changed
- Update package dependencies. [#55217]

### Fixed
- Overview: Show a verification code saved in Settings as set without a page reload. [#56169]

## [0.16.1] - 2026-12-10
### Changed
- Update dependencies. [#56045]

## [0.16.0] - 2026-12-10
### Added
- Schema: Add a Person image setting, used in place of the Site Logo or Site Icon. [#55959]

### Fixed
- Fix the default share image picker not opening when you reach SEO from another Jetpack page. [#55959]
- Schema: Include the Organization details on posts and author archives that reference them, so they pass the Schema.org validator. [#55967]

## [0.15.1] - 2026-12-09
### Fixed
- Improve gated content detection.

## [0.15.0] - 2026-12-07
### Added
- Site verification: Add a Connect Bing button that verifies the site with Bing Webmaster Tools. [#55360]

### Changed
- Update package dependencies. [#55619] [#55621]

### Fixed
- Improve keyboard navigation and accessible labels across the SEO dashboard. [#55278]
- Settings: Keep the "Notify search engines when content changes" toggle in step with the saved setting when you switch tabs during a save. [#55608]
- Settings: Show the "Notify search engines when content changes" toggle right away instead of a loading message. [#55477]
- Site verification: Ask users to try again in a few minutes when Bing or Google is too busy to return a verification code, instead of suggesting another account. [#55715]

## [0.14.0] - 2026-11-30
### Added
- Add a `jetpack_seo_default_schema_type` filter so custom post types can default to Article schema. [#54949]
- Add a `jetpack_seo_schema_article_authors` filter so plugins can credit more than one author, or a guest author, in the Article schema. [#54950]
- Settings: Add an SEO tools switch, and keep sitemap, site verification, and canonical URL settings available while SEO tools are off. [#55276]

### Changed
- Show the SEO page and run its features only while SEO is turned on in My Jetpack. [#55276]

### Fixed
- Make the dashboard available to existing sites without a separate opt-in. [#54780]

## [0.13.0] - 2026-11-23
### Added
- Add automatic search engine notifications for content changes. [#54970]
- llms.txt: Add a filter to change how many items are listed per content type. [#55090]

### Changed
- Admin shell: Let SEO join the shell on WordPress.com Simple sites too. [#55084]
- Admin shell: Record the page view again when the shell shows the SEO page again. [#55079]
- Improve access to SEO settings. [#54759]
- Make manual SEO settings and output available on WordPress.com sites without a paid plan. [#54754]
- Reduce storage used by pending search engine notifications. [#54967]

### Fixed
- Clarify site-wide search indexing restrictions and per-item preferences. [#54782]
- Content: Allow posts and supported custom post types to be marked for inclusion in llms.txt. [#54961]
- Dashboard: Fix console errors when switching between tabs. [#54973]
- Detect static SEO files when WordPress is installed in a subdirectory. [#54972]
- Fix IndexNow verification and delivery when a site's address resolves as HTTP or HTTPS. [#55234]
- Hide AI SEO controls when metadata generation is unavailable. [#55133]
- Identify the active SEO plugin before enabling SEO tools. [#54969]
- Keep `llms.txt` from redirecting to posts, including before generation is enabled. [#55200]
- Manage WordPress.com third-party sharing preferences from SEO settings. [#55236]
- Schema: Stop including Query Loop block text in the Article description when Open Graph tags are off. [#54889]
- Support automatic Google verification through the hosting platform when available. [#54920]

## [0.12.0] - 2026-11-16
### Added
- Add a default share image setting and update social previews when it changes. [#54729]
- Add a `jetpack_seo_llms_txt` filter so themes and plugins can add their own sections to llms.txt. [#54828]
- Admin shell: Switch to and from the SEO page without a page load when the shell is on. [#54832]
- Content: Add an "Always include in llms.txt" switch for pages, which lists a page first in llms.txt even when it is not in a menu. [#54550]
- Let personal sites identify a person as their publisher in structured data. [#50875]
- llms.txt: Add the `jetpack_seo_llms_txt_cleared` action so hosts and cache plugins can purge their cached copies when llms.txt changes. [#54773]

### Changed
- Admin shell: Declare the page title and subtitle shown while the dashboard opens, when the admin shell flag is on. [#54945]
- llms.txt: Serve a stored copy that is rebuilt only after content or settings change, and let caches keep it for up to 15 minutes. [#54564]
- Update package dependencies. [#54703]

### Fixed
- GEO tab: Group the AI crawler toggles so screen readers announce each group and its description. [#54712]
- llms.txt: List pages from the main menu first, so they are not cut on sites with more than 50 pages. [#54549]
- Omit separate first and last profile names from author structured data. [#54726]
- Show apostrophes, quotes, and ampersands as characters instead of HTML entities in schema markup. [#54717]
- Show site names, titles, and summaries in llms.txt as plain characters instead of HTML entities. [#54716]
- Show the XML sitemap switch turned on for WordPress.com Simple sites that search engines can index. [#54715]
- Stop listing theme and page builder layout post types, such as Kadence Elements, in llms.txt, the SEO page and the SEO columns on post lists. [#54713]
- Use each post's SEO description for its llms.txt link summary when one is set. [#54714]

## [0.11.0] - 2026-11-09
### Added
- GEO: Add more AI crawlers, block every robots.txt name each one uses, and show those names under each toggle. [#54321]

### Changed
- SEO: Show an "Incomplete" badge instead of "In progress" when the Schema section is only partly filled in. [#54584]
- Turn SEO tools off from My Jetpack only, and hide the SEO menu while it is off. [#54235]
- Update package dependencies. [#54512]

## [0.10.3] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [0.10.2] - 2026-10-28
### Changed
- Internal updates.

## [0.10.1] - 2026-10-26
### Fixed
- Breadcrumb schema: Stop adding the current post, or the first post of an archive, as an ancestor when the site has a static front page and no Posts page. [#53549]

## [0.10.0] - 2026-10-19
### Added
- Dashboard: Record Tracks events for screen views, settings changes, the SEO tools switch and the GEO tab's llms.txt and AI crawler controls, on sites that allow tracking. [#50586]
- Settings: Show a working Canonical URLs switch on WordPress.com Simple sites that adds canonical tags to archive pages. [#53569]

### Changed
- Update package dependencies. [#53004] [#53806]

### Fixed
- Dashboard: Line up the Enable SEO tools card on the Settings, Content, and GEO tabs with the Overview tab. [#53623]
- Fix saving SEO settings, clearing front-page descriptions, and switching sitemaps off on private sites. Preserve unsaved title structure edits when saving another row. Explain when sitemap generation is managed by the hosting platform. Hide unsupported canonical URL controls. [#51318]
- Keep disabled GEO settings off after reloading. Detect static robots.txt and llms.txt files on supported managed hosting. Hide the Site visibility progress badge on private sites. [#51318]

## [0.9.10] - 2026-10-12
### Changed
- Internal updates.

## [0.9.9] - 2026-10-12
### Changed
- Update dependencies.

## [0.9.8] - 2026-10-05
### Changed
- Update dependencies.

## [0.9.7] - 2026-09-29
### Changed
- Use core snackbar notice placement instead of overriding boot styles. [#52193]

## [0.9.6] - 2026-09-28
### Changed
- Use the shared wp-build-polyfills helper to order the screen-ID alias around wp-build's generated enqueue check. [#52583]

### Fixed
- Footer: Hide the "Products" and "Help" links when My Jetpack is unavailable. [#52557]
- Respect excerpt filters in generated `llms.txt` summaries. [#52414]
- Settings: Fix Sitemap and Canonical URLs status to reflect the active modules. [#52516]

## [0.9.5] - 2026-09-21
### Changed
- Exclude source map files from the distributed package. [#52304]
- Update package dependencies. [#52187]

### Fixed
- Dashboard: Restore the admin screen ID after the wp-build enqueue check. [#52471]
- Ensure the author schema describes the correct user on sites that use a third-party author plugin. [#52379]
- Ensure the Settings tab no longer fails to load on sites where a page title structure had been cleared from WordPress.com. [#52100]

## [0.9.4] - 2026-09-15
### Changed
- Hide the SEO sidebar item when the SEO Tools module is not active. [#52156]
- Update dependencies. [#52269]
- Update package dependencies. [#52297]

## [0.9.3] - 2026-09-09
### Changed
- Sidebar: Sort Jetpack menu items alphabetically, pinning My Jetpack to the top and external links and Settings to the bottom. [#52003]

## [0.9.2] - 2026-09-09
### Fixed
- Improve handling of protected content in generated metadata.
- Move the dashboard's toast notices back to the top right. [#52096]

## [0.9.1] - 2026-09-08
### Changed
- AI SEO: Only offer the AI SEO control where a surface it governs can actually run. [#51918]
- Update package dependencies. [#51701]

## [0.9.0] - 2026-09-01
### Changed
- Disable the SEO dashboard's AI SEO Enhancer toggle, and explain why, while AI SEO is turned off. [#51415]
- Follow the site's SEO entitlement when reporting whether AI SEO is available. [#51380]
- Update package dependencies. [#51303] [#51802]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

### Fixed
- Stop the search-engine indexing toggle from publishing a private or coming-soon site. [#51778]

## [0.8.3] - 2026-08-25
### Changed
- Update dependencies.

## [0.8.2] - 2026-08-20
### Added
- Add a shared gate for the AI SEO Enhancer's availability, so the surfaces that offer it can stop each deriving their own answer. [#51169]

### Changed
- Update dependencies. [#51190]

## [0.8.1] - 2026-08-10
### Changed
- Update package dependencies. [#50509]

## [0.8.0] - 2026-08-03
### Changed
- Add icon chips and completion statuses to each Settings module, clarify the help text, and preview the title every page type produces. [#50883]
- Allow Jetpack SEO to be enabled per site through a WordPress.com feature flag. [#50899]
- Combine the Breadcrumbs, Organization, and Local business settings into one Schema module with a single Save button, and clarify their labels and help text. [#50918]
- Move the option to turn off SEO tools into an Advanced section at the bottom of Settings, with an explanation of what stops when you do. [#50947]
- Refresh the GEO tab: an icon chip on every module title, headings you can navigate to, an explanation of what GEO means, and clearer state tags. [#50913]
- Rewrite the SEO page subtitle around what the tools do for you, and sharpen the Overview cards: shorter Site visibility, a globe icon on both Site verification cards, llms.txt reported alongside AI access, and only the verification services most sites use. [#50934]
- Polish the Overview tab — card-title icons, primary action buttons, and interactive coverage rings that deep-link to the Content tab filtered to the posts still missing that field. [#50842]
- Settings: Make text styles consistent across modules, so descriptions are easier to read and every field label looks the same. [#50953]
- Show save toasts in the top-right, matching the rest of Jetpack, and render the title-structure preview with its parts as chips so the shape of the title is legible. [#50972]

### Fixed
- Keep the Schema module's completion status accurate when a name or description field contains only spaces. [#50944]
- Preserve SEO settings and keep dashboard previews and verification states aligned with site output. [#50808]
- Return the Breadcrumbs toggle in Schema settings to its previous position when the save fails, instead of leaving it showing a change that was not saved. [#50918]
- Fix the sitemap control in Settings — show the View sitemap link as soon as the sitemap is enabled instead of getting stuck on "Generating…", and make turning it off remove the site's sitemap entirely (a proper 404) rather than falling back to WordPress core's. [#50880]

## [0.7.0] - 2026-07-27
### Added
- Add AI crawler management — free per-bot allow/block toggles (answer and mixed-use crawlers allowed, training crawlers blocked by default) that write robots.txt directives. [#50186]
- Add custom post type support and llms.txt generation. [#50185]
- Gate the dashboard to a free subset (Overview + Settings visibility/verification) with an upsell banner on below-Premium WordPress.com sites, and stop serving llms.txt and AI-crawler robots.txt directives there; self-hosted is never gated. Behind the `rsm_jetpack_seo` feature flag. [#50546]

### Changed
- Rename the AI dashboard tab to GEO (Generative Engine Optimization). [#50512]
- Simplify the AI crawler controls to two groups, label each crawler by its robots.txt token, and keep the controls visible-but-disabled (with a link to the setting) when third-party sharing is off. [#50186]
- Use the site's real name and tagline in the title-structure preview instead of placeholder samples. [#50182]
- Split the `Initializer` class into `Admin_Page`, `Content_Coverage`, `Dashboard_Data` and `Surface_Visibility`. [#50571]

### Fixed
- Hide the "Disable SEO tools" option on WordPress.com Simple sites, where SEO tools are always active and cannot be disabled. [#50184]

## [0.6.0] - 2026-07-20
### Added
- Add configurable BreadcrumbList schema across supported site pages. [#50499]
- Add LocalBusiness details to the site Organization schema, with settings and a local-business toggle. [#50363]

### Changed
- Improve the organization and local business schema settings layout. [#50541]
- Update package dependencies. [#50510] [#50529]

### Fixed
- Content tab: Make the search box match titles, SEO titles and meta descriptions instead of returning no results. [#50411]
- Content tab: Page through posts and pages instead of silently capping the list at 100 of each. [#50411]
- Fix the FAQ schema so FAQPage JSON-LD emits from editor-saved Details blocks. [#50565]
- Overview: Cache the content-coverage counts and compute them in a single query. [#50508]

## [0.5.0] - 2026-07-13
### Added
- Add Person and ProfilePage structured data for authors, with an author profile form in the Schema settings. [#50225]

### Changed
- Update package dependencies. [#49272]
- Update WPDS design tokens to the @wordpress/theme 0.16/0.17 names (see https://github.com/WordPress/gutenberg/blob/trunk/packages/theme/CHANGELOG.md#0160-2026-06-24 ). [#49272]

### Fixed
- Clarify Google site verification actions and configured-code labels. [#50227]
- Content tab: Rename the row action column from "Actions" to "Edit SEO". [#50332]
- Inspector: Report failed saves, block saving over unloaded meta, and keep edits scoped to their post. [#50319]
- Validate schema profile URLs without DNS lookups, so front-end rendering never blocks on name resolution and well-formed URLs on unresolvable hosts are kept. [#50225]

## [0.4.0] - 2026-07-06
### Added
- Add a collapsible Schema settings section to SEO > Settings, below Site verification, as the container for upcoming site-level schema controls. [#50071]
- Add an Organization schema settings form that persists social profiles and overrides into the site's JSON-LD. [#50111]
- Add a site-level Organization node and output schema as a multi-node @graph. [#50080]
- Add a site-level WebSite schema node with a SearchAction. [#50165]

### Changed
- Emit the site Organization schema on the home page only; posts reference it by id. [#50111]
- Update package dependencies. [#50097] [#50183]

### Fixed
- Make the SEO dashboard's Overview, Settings, and AI tabs fetch their data when the preloaded snapshot is missing or stale (with a loading state and retry), instead of failing with an "Unable to load" error. [#50027]

## [0.3.1] - 2026-06-29
### Changed
- Update package dependencies. [#49271]

## [0.3.0] - 2026-06-25
### Added
- Expose `seo.surface_visible` on the admin script data so the legacy Traffic page can hide its SEO/Sitemaps sections for sites on the new SEO experience. [#49697]

### Changed
- Gate the Settings, Content, and AI tabs behind the enable-SEO-tools card when the SEO Tools module is off. [#49844]
- Improve contrast on the SEO admin pages so content cards and the social link preview stand out. [#49874]
- Show completion rings for all four Content SEO settings instead of only schema and meta description. [#49847]
- Simplify the search/social preview cards on the SEO Settings tab. [#49846]
- Use explicit Save buttons for the SEO Settings text-heavy sections instead of auto-saving on blur. [#49845]

### Fixed
- Fix a `@wordpress/ui` 0.15 type error in the title-structure field. [#49800]
- Keep the SEO dashboard tab strip pinned while scrolling. [#49874]
- Lay out the Content SEO coverage rings in a responsive grid. [#49865]
- SEO Settings: Add a "View sitemap" link once the sitemap is generated, and disable the sitemap toggle while search engines are blocked. [#49799]
- Stop shipping megabytes of unminified JS as part of the package. [#49699]

## [0.2.0] - 2026-06-22
### Added
- Add a Canonical URLs toggle to the Settings tab that adds `rel="canonical"` tags to archive pages. [#49463]
- Add a Content tab for editing per-post SEO with a live SERP preview, Content SEO coverage card to the Overview, and front-end JSON-LD schema for articles and FAQs. [#49351]
- Add an AI tab to the SEO dashboard and move the AI SEO Enhancer toggle onto it. [#49408]
- Add Google site auto-verification to the Settings tab, with manual meta-tag entry as a fallback. [#49412]
- Show the SEO admin menu automatically on WordPress.com and fresh installs; existing installs can opt in, and the menu stays available even when the SEO Tools module is off. [#49672]
- Add a search & social previews card to the Settings tab, previewing the home page in Google results and when shared on Facebook and X. [#49592]
- Customize the title structure for all page types from the Settings tab, not just posts. [#49587]

### Changed
- Read the canonical-URLs enabled state from the durable `jetpack_seo_canonical_urls_enabled` option (falling back to the live module state when unset). [#49407]
- Read the sitemap enabled state from the durable `jetpack_seo_sitemap_enabled` option (falling back to the live module state when unset). [#49407]
- Split the SEO dashboard into per-route wp-build stages (Overview, Settings, AI) with route-based navigation. [#49628]
- Update package dependencies. [#49631] [#49691] [#49757]

### Fixed
- Persist Settings and AI tab values across tab navigation, so a saved change shows when you return to the tab without a page reload. [#49351]

## [0.1.1] - 2026-06-15
### Changed
- Update package dependencies. [#49273]

### Fixed
- Remove the package's duplicate snackbar list. [#49470]

## 0.1.0 - 2026-06-08
### Added
- Create an Overview screen with a Site visibility card. [#49203]
- Create a Settings screen with site visibility, post title structure, front-page description, and site verification. [#49256]
- Scaffold the new `jetpack-seo` package and mount its admin page. [#49203]

[0.18.2]: https://github.com/Automattic/jetpack-seo/compare/0.18.1...0.18.2
[0.18.1]: https://github.com/Automattic/jetpack-seo/compare/0.18.0...0.18.1
[0.18.0]: https://github.com/Automattic/jetpack-seo/compare/0.17.0...0.18.0
[0.17.0]: https://github.com/Automattic/jetpack-seo/compare/0.16.1...0.17.0
[0.16.1]: https://github.com/Automattic/jetpack-seo/compare/0.16.0...0.16.1
[0.16.0]: https://github.com/Automattic/jetpack-seo/compare/0.15.1...0.16.0
[0.15.1]: https://github.com/Automattic/jetpack-seo/compare/0.15.0...0.15.1
[0.15.0]: https://github.com/Automattic/jetpack-seo/compare/0.14.0...0.15.0
[0.14.0]: https://github.com/Automattic/jetpack-seo/compare/0.13.0...0.14.0
[0.13.0]: https://github.com/Automattic/jetpack-seo/compare/0.12.0...0.13.0
[0.12.0]: https://github.com/Automattic/jetpack-seo/compare/0.11.0...0.12.0
[0.11.0]: https://github.com/Automattic/jetpack-seo/compare/0.10.3...0.11.0
[0.10.3]: https://github.com/Automattic/jetpack-seo/compare/0.10.2...0.10.3
[0.10.2]: https://github.com/Automattic/jetpack-seo/compare/0.10.1...0.10.2
[0.10.1]: https://github.com/Automattic/jetpack-seo/compare/0.10.0...0.10.1
[0.10.0]: https://github.com/Automattic/jetpack-seo/compare/0.9.10...0.10.0
[0.9.10]: https://github.com/Automattic/jetpack-seo/compare/0.9.9...0.9.10
[0.9.9]: https://github.com/Automattic/jetpack-seo/compare/0.9.8...0.9.9
[0.9.8]: https://github.com/Automattic/jetpack-seo/compare/0.9.7...0.9.8
[0.9.7]: https://github.com/Automattic/jetpack-seo/compare/0.9.6...0.9.7
[0.9.6]: https://github.com/Automattic/jetpack-seo/compare/0.9.5...0.9.6
[0.9.5]: https://github.com/Automattic/jetpack-seo/compare/0.9.4...0.9.5
[0.9.4]: https://github.com/Automattic/jetpack-seo/compare/0.9.3...0.9.4
[0.9.3]: https://github.com/Automattic/jetpack-seo/compare/0.9.2...0.9.3
[0.9.2]: https://github.com/Automattic/jetpack-seo/compare/0.9.1...0.9.2
[0.9.1]: https://github.com/Automattic/jetpack-seo/compare/0.9.0...0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-seo/compare/0.8.3...0.9.0
[0.8.3]: https://github.com/Automattic/jetpack-seo/compare/0.8.2...0.8.3
[0.8.2]: https://github.com/Automattic/jetpack-seo/compare/0.8.1...0.8.2
[0.8.1]: https://github.com/Automattic/jetpack-seo/compare/0.8.0...0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-seo/compare/0.7.0...0.8.0
[0.7.0]: https://github.com/Automattic/jetpack-seo/compare/0.6.0...0.7.0
[0.6.0]: https://github.com/Automattic/jetpack-seo/compare/0.5.0...0.6.0
[0.5.0]: https://github.com/Automattic/jetpack-seo/compare/0.4.0...0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-seo/compare/0.3.1...0.4.0
[0.3.1]: https://github.com/Automattic/jetpack-seo/compare/0.3.0...0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-seo/compare/0.2.0...0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-seo/compare/0.1.1...0.2.0
[0.1.1]: https://github.com/Automattic/jetpack-seo/compare/0.1.0...0.1.1
