# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.22.0] - 2026-12-28
### Added
- Add a Paywall rules card to manage subscriber access by category or tag. [#56525]
- Add REST endpoints for confirming a custom reply-to address with WordPress.com. [#55824]
- Settings: Add an Email tracking toggle to send newsletter emails without open and click tracking. [#56303]
- Settings: Suggest a domain or mailbox under a confirmed custom reply-to address on WordPress.com sites. [#55855]
- Subscribers: Add a "Send a welcome email" option when adding or importing subscribers, off by default on private, Coming Soon, and staging sites. [#56486]

### Changed
- Settings: Clarify the Reply-to options, link to the support guide, and add a feature flag for a custom reply-to address. [#55849]
- Settings: Show the reply-to domain and mailbox suggestion on its own line, without custom styles. [#56630]
- Subscribers: Show the "Send a welcome email" option as a toggle, matching the categories toggle. [#56538]

### Fixed
- Fix the newsletter categories description, which said posts outside the selected categories are not emailed. [#56578]
- Scroll to the matching paywall rule when an author follows the View rule link from the editor. [#56527]
- Settings: Add a #welcome-email anchor to the Welcome email message card. [#56613]
- Settings: Keep other edits when a setting fails to save, and save quick changes in order. [#56561]
- Show the "Newsletter is off" screen instead of a blank page when Newsletter is turned off. [#56562]
- Subscribers: Clarify the manual-review message in the Add Subscribers window. [#56563]
- Subscribers: Show the site's categories as soon as you click the Categories field in Add subscribers. [#56529]

## [0.21.1] - 2026-12-21
### Changed
- Settings: Show "Edit rules" links by default for the subscription overlay, pop-up and floating button. [#56217]
- Update package dependencies. [#56457]

### Fixed
- Settings: Clarify how to clear category and tag rules for the subscription pop-up and floating button. [#56220]
- Show "Tracking off" instead of 0% for open and click rates on newsletter posts sent with email tracking disabled, and exclude untracked sends from aggregate rates. [#56304]
- Subscribers: Fix wide empty gap between the selection checkbox and Name column when newer Gutenberg table styles load on the page. [#56417]
- Subscribers: Prevent subscriber avatars from shrinking on rows with long email addresses. [#56430]

## [0.21.0] - 2026-12-16
### Added
- Add a toggle under Comments to enable or disable the post-comment subscription pop-up. [#56106]
- Settings: Add an "Edit rules" dialog for the floating subscribe button, behind the `newsletter-form-rules` feature flag, which is off by default, and record when a form's rules are saved. [#55912]
- Settings: Add an "Edit rules" dialog for the homepage subscription overlay, behind the `newsletter-form-rules` feature flag, which is off by default. [#55791]
- Settings: Add an option to keep the floating Subscribe button on the homepage, pages and archives when limiting it to selected posts. [#56218]
- Settings: Add the subscription pop-up to the "Edit rules" dialog, behind the `newsletter-form-rules` feature flag, which is off by default. [#55910]
- Settings: Let the Edit rules dialog include or exclude categories, tags and other taxonomies on posts, for forms that take them. No form uses it yet. [#55912]
- Subscribers: Add an Imported filter, so you can find and remove only imported subscribers. [#55966]

### Changed
- Action Bar: Remove the duplicate subscription confirmation notice now handled by the confirmation toast. [#56110]
- Settings: Show "Preview and edit" for the homepage overlay, pop-up and floating button as soon as they are ticked, opening it in a new tab while there are unsaved changes. [#55909]
- Subscribers: Simplify the CSV link in the bulk remove dialog, and give the notices above the subscriber list the page's side and top spacing. [#55965]
- Update package dependencies. [#55217]

### Fixed
- Settings: Distinguish categories with the same name in subscription pop-up and floating button rules. [#56199]
- Settings: Explain that the subscription forms under "Homepage and posts" can only be edited with a block theme. [#55928]
- Settings: Open Plans for the current site when upgrading from subscription form rules. [#56191]
- Subscribers: Stop polling a stalled bulk removal, and tidy the bulk remove code. [#56022]

## [0.20.0] - 2026-12-07
### Added
- Add a `jetpack_newsletter_payment_plans_url` filter for where the Paid newsletter card's plan buttons go, and open the new-tier form from "Add plans". [#55612]
- Show a notice on the Subscribers and Settings tabs when the site owner's unconfirmed account email is blocking new subscribers. [#55686]

### Changed
- Subscribers: Tell owners that paid subscribers are not refunded in the bulk remove dialog. [#55869]
- Update package dependencies. [#55595] [#55619] [#55621]

### Fixed
- Subscribers: Fix bulk remove restart advice, stalled job handling, and the typed count confirmation. [#55804]
- Subscribers: Inset the bulk remove notice and give its progress bar a visible height. [#55868]

## [0.19.2] - 2026-11-30
### Changed
- Admin shell: Decide whether the dashboard joins the shell with the same check that registers its page. [#55310]

### Fixed
- Subscribers: Show "Remove subscribers" on the bulk removal button until the count loads, say why a click before then does nothing, and stop retrying a removal status check that cannot succeed. [#54992]

## [0.19.1] - 2026-11-23
### Changed
- Admin shell: Let Newsletter join the shell on WordPress.com Simple sites too. [#55085]
- Admin shell: Record one tab view, not two, when the shell reopens Newsletter at another tab. [#55089]
- Admin shell: Record the tab view again when the shell shows the Newsletter page again. [#55078]

### Fixed
- Action Bar: Show an Undo notice after unsubscribing, ignore repeat clicks while a request is in flight, and switch the button to Subscribed once a subscribe goes through. [#54999]
- Admin shell: Don't ask a second time about unsaved settings when the shell already asked before loading the page. [#55111]

## [0.19.0] - 2026-11-16
### Added
- Join the admin shell, so switching to and from other Jetpack dashboards skips the page load when the admin shell flag is on. [#54768]
- Subscribers: Add Remove all and Remove matching, which remove subscribers in the background after saving a backup. [#54799]

### Changed
- Admin shell: Declare the page title and subtitle shown while the dashboard opens, when the admin shell flag is on. [#54945]
- Update package dependencies. [#54703]

### Fixed
- Clarify that the subscriber sent count includes only newsletters and keep its label readable on narrow screens. [#54899]
- Settings: Ask before the Jetpack admin shell opens Newsletter at another tab while settings are unsaved. [#54951]
- Subscribers: Keep the list working when the API returns a display name as a number. [#54700]

## [0.18.5] - 2026-11-09
### Changed
- Update package dependencies. [#54391] [#54512]

### Fixed
- Subscribers: Restore the subscriber wording in the list footer. [#54512]

## [0.18.4] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

### Fixed
- Dashboard: Fix "Something went wrong!" on WordPress 7.1 when the site data request fails. [#54396]

## [0.18.3] - 2026-10-28
### Changed
- Email design: Tell the design screen which link brought the creator there. [#54167]
- Overview: Use the same status icons as the AI launchpad checklist. [#54084]
- Update package dependencies. [#54118]

### Fixed
- Dashboard: Attribute activity to the correct site on Atomic and Jetpack sites. [#54089]
- Settings: Ask before switching dashboard tabs with unsaved changes. [#54093]
- Subscribers: Show a badge for every active comped plan, including comps held alongside a paid plan, and none for expired plans. [#53901]

## [0.18.2] - 2026-10-26
### Changed
- Settings: Space the settings cards 16px apart, matching the other Jetpack settings screens. [#53692]
- Subscribers: Download as CSV exports the subscribers the table shows, using its current filters, search and sort order. [#53799]

### Removed
- Reader: Stop adding the `origin_site_id` parameter to Reader links. [#53920]

### Fixed
- Decode HTML entities in recent post titles on the Overview page. [#53973]
- Only show published posts in the Overview's Recent posts card. [#53974]
- Settings: Ask before leaving the page while a section has unsaved changes. [#53902]
- Show a dash instead of 0% for a post's open and click rates until it has recorded sends. [#53975]
- Subscribers: Remember the chosen number of subscribers per page. [#53903]

## [0.18.1] - 2026-10-19
### Changed
- Overview: Title the intro card "Jetpack Newsletter", adding "on WordPress.com" only on WordPress.com sites. [#53600]
- Settings: Use the shared CheckboxCard component for subscription placements. [#53733]
- Update package dependencies. [#53004] [#53806]

## [0.18.0] - 2026-10-12
### Added
- Action bar: Pass the post stats link through the jetpack_stats_url filter. [#52905]
- Add a link from Settings to the email design editor. [#53328]
- Enable the Overview tab, with its onboarding checklist, by default. [#53466]
- Subscribers: Add a "Send confirmation email" action for bounced subscribers. [#53395]

### Fixed
- Reader Link: Register the admin bar node even when the admin bar is hidden, so the admin-bar REST endpoint returns it. [#53096]
- Subscribers: Allow comping subscribers who don't have a WordPress.com account. [#53379]

## [0.17.3] - 2026-10-12
### Changed
- Update dependencies.

## [0.17.2] - 2026-10-05
### Added
- Add a Days, Weeks, Months, and Years control to the subscribers chart, with arrows to move through earlier periods. [#52925]

### Changed
- Action Bar: Only show the Subscribe button once the site has published at least two posts. [#52940]
- Update package dependencies. [#52999]

### Fixed
- Action Bar: Keep the Subscribe button when a subscribe attempt is blocked for too many pending subscriptions. [#53127]
- Open the newsletter settings URL on the Settings tab. [#52990]
- Subscribers: Show an error with a retry button when subscriber details fail to load, instead of a spinner that never ends. [#53065]

## [0.17.1] - 2026-09-29
### Changed
- Use core SnackbarNotices instead of Jetpack GlobalNotices. [#52193]

### Fixed
- Dashboard: Stop logging a console error about missing Jetpack configuration. [#52809]

## [0.17.0] - 2026-09-28
### Added
- Action Bar: Add the WordPress.com front-end Action Bar, loading on WordPress.com Simple sites only. [#52201] [#52818]
- Add the Subscribers tab URL to the admin script data, or `null` when the current user cannot open it. [#52604]
- Subscribers: Label "Not sending" subscribers as "Bounced" or "Emails paused", with the reason in a tooltip. [#52676]

### Changed
- Daily Writing Prompt: Send an answer straight to the Block editor when this browser has opted out of Write, whichever surface the answer came from. [#52380]
- Format stats metrics and open/click rates with locale-aware number formatters. [#52817]
- Use the shared wp-build-polyfills helper to order the screen-ID alias around wp-build's generated enqueue check. [#52583]

### Removed
- Subscribers: Remove the temporary subscriber count notice on WordPress.com sites. [#52763]

### Fixed
- Clarify failed subscriber import guidance when no confirmation email arrives. [#52831]
- Footer: Hide Products and Help links when My Jetpack is unavailable. [#52557]
- Settings: Warn when no site owner is connected to WordPress.com, and disable the form. [#52810]
- Show Jetpack in-dashboard messages on the dashboard again. [#52641]
- Subscribers: Show the earliest subscription date for subscribers with both an email and a WordPress.com subscription. [#52576]

## [0.16.0] - 2026-09-21
### Changed
- Daily Writing Prompt: Stop offering the Write editor after a switch to the Block editor. [#52230]
- Exclude source map files from the distributed package. [#52304]
- Update package dependencies. [#52187]

### Fixed
- Dashboard: Restore the admin screen ID after the wp-build enqueue check. [#52471]

## [0.15.0] - 2026-09-15
### Added
- Daily Writing Prompt: Add a "Freshly Pressed" tab listing the posts WordPress.com is currently featuring. [#52077]
- Subscribers: Show a dismissible notice on WordPress.com sites explaining why subscriber counts may have changed. [#52233]
- Subscriptions: Add an Action Bar visibility toggle on WordPress.com Simple sites. [#52136]

### Changed
- Hide the Newsletter sidebar item when Newsletter is not active. [#52156]
- Update package dependencies. [#52200] [#52297]

## [0.14.1] - 2026-09-09
### Changed
- Sidebar: Sort Jetpack menu items alphabetically, pinning My Jetpack to the top and external links and Settings to the bottom. [#52003]

## [0.14.0] - 2026-09-08
### Changed
- Update package dependencies. [#51701]
- Writing Prompt: Open the Write editor to answer a prompt on WordPress.com sites. [#51671]

### Removed
- Remove the transitional Subscribers announcement page and redirect its URL to Newsletter. [#51906]

## [0.13.0] - 2026-09-01
### Changed
- Make writing-prompt, paid-plan, and subscribers-announcement actions real links. [#51558]
- Update package dependencies. [#51303] [#51802]

### Removed
- Minimum supported PHP version is now 7.4. [#51515]

### Fixed
- Prevent unsupported date filtering on the Subscribers page. [#51782]

## [0.12.7] - 2026-08-25
### Changed
- Update dependencies.

## [0.12.6] - 2026-08-20
### Changed
- Update dependencies.

## [0.12.5] - 2026-08-20
### Changed
- Update package dependencies. [#51190] [#51399]

### Fixed
- Make newsletter settings save feedback consistent and allow sender settings to save with Enter. [#51261]
- Newsletter: Fix a fatal error on the settings page caused by Gutenberg removing a private API that DataViews toggle and radio fields relied on. [#51363]
- Normalize spacing in Newsletter settings cards. [#51264]

## [0.12.4] - 2026-08-10
### Changed
- Update package dependencies. [#50509] [#51008]

### Fixed
- Fix the settings page rendering blank on WordPress 6.9. [#50509]
- Subscribers: Remove the misleading "Joined" field from the subscriber profile, which showed the site's creation date rather than a per-subscriber date. [#51054]
- Subscribers: Restore the option to assign imported subscribers to specific newsletter categories on CSV upload and manual add. [#51007]
- Subscribers: Show your own subscription in the list instead of an empty state when you are the only subscriber, with a prompt pointing at the Add subscribers button. [#50923]

## [0.12.3] - 2026-08-03
### Changed
- Categories: Deep-link the subscribe block help text to the "Subscribe to specific categories" section. [#50937]

### Fixed
- Categories: Add categories inline instead of linking out to wp-admin, so a new category appears and is selected without a page refresh. [#50878]
- Load JS translation catalogs and stamp the package text domain on the wp-build dashboard bundles. [#50762]
- Only show the Subscribers announcement page on sites that predate the Subscribers move. [#50874]
- Remove the Subscribers announcement page entirely on sites that postdate the Subscribers move, instead of leaving an unstyled fallback page behind. [#50874]
- Subscribe modal heading: Remove the duplicated "Button only" note from the card description. [#50974]
- Subscribers: Show the newsletter categories a subscriber receives emails for, and restore the missing subscription date, in the subscriber details panel. [#50877]

## [0.12.2] - 2026-07-27
### Changed
- Update package dependencies. [#50751] [#50753]

### Fixed
- Register wp-build polyfills on the legacy settings page so the admin bundle loads when the wp-theme script handle isn't registered. [#50587]
- Subscribers dashboard: Refresh the subscriber list automatically once an import finishes and show a success or failure notice, without requiring a page reload. [#50756]

## [0.12.1] - 2026-07-20
### Changed
- Refresh the Daily Writing Prompt widget layout and fix its styling on self-hosted Jetpack. [#50500]
- Update package dependencies. [#50510] [#50529] [#50582]

### Fixed
- Fix an intermittent flash of unstyled content on the Newsletter dashboard in Firefox. [#50558]

## [0.12.0] - 2026-07-13
### Changed
- Enable the modernized dashboard for all sites by default. [#50091]
- Update package dependencies. [#49272]
- Update WPDS design tokens to the @wordpress/theme 0.16/0.17 names (see https://github.com/WordPress/gutenberg/blob/trunk/packages/theme/CHANGELOG.md#0160-2026-06-24 ). [#49272]

### Fixed
- Daily Writing Prompt: Decode HTML entities so quotation marks render correctly instead of showing entity names like `&quot;`. [#50405]
- Subscribers: Show the styled "Subscribers moved" announcement page instead of the bare fallback. [#50349]

## [0.11.2] - 2026-07-06
### Changed
- Settings: Space the Email content private-site notice from the form with a Stack gap instead of a custom CSS margin rule. [#50085]
- Update package dependencies. [#50097] [#50183]

### Fixed
- Daily Writing Prompt: Show a branded fallback with a Reader link when no prompt is available or the request fails, instead of rendering a blank widget. [#50119]
- Settings: Add bottom margin to the Email content private-site notice so it no longer collides with the featured image toggle. [#50072]

## [0.11.1] - 2026-06-29
### Changed
- Settings: Link the "Button only" style hint to platform-appropriate support documentation. [#50009]
- Update package dependencies. [#49271]

## [0.11.0] - 2026-06-25
### Changed
- Introduce the modernized dashboard and WP Admin subscriber management behind the `rsm_jetpack_ui_modernization_newsletter` and `jetpack_wp_admin_subscriber_management_enabled` filters, off by default. [#49036]
- Update package dependencies. [#49831]

### Fixed
- Align the settings DataForm field `Edit` controls, the import-subscribers notice `ActionLink`, and the dashboard tab panels with the `@wordpress/dataviews` 16 and `@wordpress/ui` 0.15 type APIs. [#49801]

## [0.10.0] - 2026-06-22
### Added
- Add a transitional Subscribers announcement page (wp-build) shown in place of the legacy Subscribers menu link when the Newsletter modernization filter is enabled. [#49496]
- Register the transitional Subscribers announcement page directly under the Jetpack menu on WordPress.com sites. [#49675]

### Changed
- Subscribers: Link the Substack importer button to the WordPress.com site-setup importer flow. [#49538]
- Update package dependencies. [#49631] [#49691] [#49757]

### Fixed
- Close the subscriber detail panel when its subscriber is removed instead of leaving it open with stale data. [#49598]

## [0.9.1] - 2026-06-15
### Added
- Add a setting for the Subscribe modal heading shown by Subscribe blocks using the Button-only style. [#49171]
- Daily Writing Prompt: Record Tracks events when interacting with the widget's actions. [#49534]

### Changed
- Daily Writing Prompt: Link to the WordPress.com Reader and move the responses button next to the Post Answer button. [#49462]
- Label the subscription placement options with a "Homepage and posts" section header. [#49466]
- Update package dependencies. [#49273] [#49492]

### Fixed
- Daily Writing Prompt: Defer the connection-readiness check to Dashboard setup to avoid a fatal error on Atomic sites. [#49525]
- Fix the "Add plans" link for WordPress installs in a subdirectory. [#49553]
- Keep the Subscribers/Settings tab bar pinned while scrolling the modernized Settings tab. [#49460]
- Only show the subscription placement "Preview and edit" link once the placement is enabled and saved. [#49532]
- Render the same initials avatar in the subscriber row and detail panel when a subscriber has no Gravatar. [#49581]
- Stop the modernized Settings tab from flashing a full-page loading spinner on every visit. [#49530]
- Subscribers: Hide the "Comp a subscription" action when the site has no paid newsletter plans. [#49531]

## [0.9.0] - 2026-06-08
### Added
- Add Jetpack branding to the Daily Writing Prompt dashboard widget. [#49438]
- Add the Daily Writing Prompt dashboard widget, moved here from the jetpack-mu-wpcom package. [#49425]

### Changed
- Remove the per-page Hello Dolly rule, as it is now handled by `@automattic/jetpack-components`'s AdminPage component. [#48472]

### Fixed
- Include the routes directory in the TypeScript config so dashboard route files type-check correctly. [#49368]
- Hide the WordPress.com connection prompt on Simple sites, which are already connected. [#49365]
- Restore body padding by wrapping content in Dialog.Content in Add subscribers and Comp modals. [#49327]
- Subscribers Dashboard: Fix several Comp modal issues. [#49441]
- Subscribers Dashboard: Show the empty state when the site owner is the only subscriber, and point the empty-state copy at the subscription form documentation. [#49410]

## [0.8.10] - 2026-06-01
### Changed
- Update package dependencies. [#48404] [#49152]

### Fixed
- Record a `jetpack_newsletter_tab_view` Tracks event on initial page load in Newsletter dashboard (matching its tab-switch behavior). [#49243]

## [0.8.9] - 2026-05-25
### Changed
- Normalize page tabs onto the shared minimal variant and `jp-admin-page-tabs--minimal` wrapper modifier. [#48964]
- Update package dependencies. [#48405] [#49012]

### Fixed
- Drop dead `@wordpress/admin-ui` build-style import that no longer exists in 2.x. [#49007]
- Fix Settings tab toggles that controlled the wrong setting due to duplicate element IDs. [#49102]

## [0.8.8] - 2026-05-19
### Changed
- Build: Run webpack and wp-build scripts concurrently. [#48794]
- Exclude development files from production builds. [#47365]

### Fixed
- Fix saving settings on the Newsletter admin page on Atomic and self-hosted sites. [#48813]

## [0.8.7] - 2026-05-11
### Changed
- Components: Use Link from `@wordpress/ui` instead of ExternalLink. [#48529]

## [0.8.6] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.8.5] - 2026-04-27
### Fixed
- Reader Link: Only enqueue styles when the admin bar is visible. [#48145]

## [0.8.4] - 2026-04-20
### Changed
- Adopt the shared Jetpack admin-page-layout mixin on the Newsletter admin page: pinned header, scrolling middle, pinned footer, no window-level scroll. [#48109]
- Update package dependencies. [#48106] [#48141]

### Removed
- Remove the jetpack_wp_admin_newsletter_settings_enabled filter; the wp-admin newsletter settings page is now always enabled. [#48092]

## [0.8.3] - 2026-04-15
### Changed
- Update package dependencies. [#47907]

## [0.8.2] - 2026-04-10
### Changed
- Update dependencies. [#48049]

## [0.8.1] - 2026-04-09
### Changed
- Update package dependencies. [#47890] [#47998]

### Fixed
- Defer is_connected() check from init to admin_menu callback to avoid caching a false result before External Storage providers are registered. [#48005]

## [0.8.0] - 2026-04-06
### Added
- Newsletter settings: Disable settings and show a connection notice when the site has no connected owner. [#47927]

### Fixed
- Admin menu: Hide when a site is not connected to WordPress.com yet. [#47927]

## [0.7.0] - 2026-03-30
### Changed
- Enable WP Admin newsletter settings by default. [#47750]
- Update DataViews dependency. [#46973]
- Update legacy Node calls. [#47770]
- Update package dependencies. [#47799]

### Fixed
- Fix spacing between the send-default toggle description and the "Manage all subscribers" link in the Newsletter settings card. [#47830]
- Move admin notices and JITMs below the page header. [#47714]
- Reader Link: Add compatibility check for Urls::maybe_add_origin_site_id() to prevent fatal errors with older connection package versions. [#47808]
- Settings: Avoid fatals for disconnected jetpack errors. [#47782]

## [0.6.2] - 2026-03-23
### Changed
- Add "Send newsletter by default" toggle to Newsletter settings section. [#47565]
- Update newsletter settings max width to 660px to match MSD and future settings pages. [#47626]
- Update package dependencies. [#47684]

### Fixed
- Fix translator comment concatenation caused by dataviews function aliasing. [#47602]

## [0.6.1] - 2026-03-16
### Added
- Settings: Add privacy information link. [#47587]

### Changed
- Settings: Fix inconsistent punctuation and casing on labels. [#47559]
- Settings: Link to WordPress.com for all WordPress.com sites. [#47578]
- Update dependencies. [#47472]

### Fixed
- Add spacing below warning notice in Email content settings section. [#47516]
- Subscriptions: Fix mobile alignment of Preview and edit links in settings. [#47561]
- Ensure module configure URL points to the new newsletter settings page. [#47584]

## [0.6.0] - 2026-03-09
### Added
- Add `jetpack_show_newsletter_menu_item` filter to show menu regardless of subscriptions module state. [#47347]

### Changed
- Migrate admin page header to use unified header pattern. [#47313]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update newsletter sections to use new component patterns. [#47406]
- Update package dependencies. [#47496]

### Fixed
- Settings: Fix Hello Dolly banner display and box-sizing on the newsletter settings page. [#47313]

## [0.5.2] - 2026-03-02
### Changed
- Update dependencies.

## [0.5.1] - 2026-02-26
### Added
- Add clarifying note to Reading settings page linking to Newsletter settings for email content control. [#47299]

### Changed
- Refactor settings to use `@automattic/jetpack-script-data` utilities for site info and admin URLs. [#47259]
- Update package dependencies. [#47285] [#47300]
- Use `Status` class methods for `isSitePublic` check (filterable and handles coming soon state). [#47321]

## [0.5.0] - 2026-02-23
### Added
- Add Tracks analytics to track user interactions on the newsletter settings page. [#47100]

### Changed
- Reader Link: Open the Reader in a different tab on self-hosted sites. [#47246]
- Settings: Wrap page with `AdminPage` component for consistency with other Jetpack pages. [#47086]
- Update package dependencies. [#47173]

## [0.4.0] - 2026-02-16
### Added
- Automatically enable the admin bar link on sites newly connected to WordPress.com. [#47033]
- WordPress.com Reader: Add new class to render a new navigation menu in the admin bar. [#46783]

### Changed
- Update package dependencies. [#47099]

### Fixed
- Settings: Improve feedback with toast notifications for save success/error and inline error for category load failures. [#46987]

## [0.3.2] - 2026-02-10
### Changed
- CSS: Ensure dataforms css is loaded. [#46877]
- Update dependencies. [#46931] [#47002]

### Fixed
- Fix settings and categories API endpoints on WordPress.com Simple sites. [#46930]

## [0.3.1] - 2026-02-02
### Added
- Add a newsletter categories section to the settings screen. [#46708]
- Add settings sections: subscriptions, paid newsletter, and welcome message. [#46473]

### Changed
- Update package dependencies. [#46430] [#46853] [#46854]

## [0.3.0] - 2026-01-26
### Added
- Add newsletter settings to the new screen. [#46471]

## [0.2.0] - 2026-01-19
### Added
- Implement bits of infrastructure for newsletter settings UI. [#46470]

### Changed
- Update package dependencies. [#46552] [#46647]

## [0.1.4] - 2026-01-12
### Changed
- Update package dependencies. [#46456]

## [0.1.3] - 2025-12-22
### Changed
- Update dependencies. [#46381]

## [0.1.2] - 2025-12-15
### Changed
- Update package dependencies. [#46244]

## [0.1.1] - 2025-12-08
### Changed
- Update package dependencies. [#45914]

## 0.1.0 - 2025-12-01
### Added
- Initial version. [#46049]

### Changed
- Update package dependencies. [#46143]

[0.22.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.21.1...v0.22.0
[0.21.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.21.0...v0.21.1
[0.21.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.20.0...v0.21.0
[0.20.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.19.2...v0.20.0
[0.19.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.19.1...v0.19.2
[0.19.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.19.0...v0.19.1
[0.19.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.18.5...v0.19.0
[0.18.5]: https://github.com/Automattic/jetpack-newsletter/compare/v0.18.4...v0.18.5
[0.18.4]: https://github.com/Automattic/jetpack-newsletter/compare/v0.18.3...v0.18.4
[0.18.3]: https://github.com/Automattic/jetpack-newsletter/compare/v0.18.2...v0.18.3
[0.18.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.18.1...v0.18.2
[0.18.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.18.0...v0.18.1
[0.18.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.17.3...v0.18.0
[0.17.3]: https://github.com/Automattic/jetpack-newsletter/compare/v0.17.2...v0.17.3
[0.17.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.17.1...v0.17.2
[0.17.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.17.0...v0.17.1
[0.17.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.16.0...v0.17.0
[0.16.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.15.0...v0.16.0
[0.15.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.14.1...v0.15.0
[0.14.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.14.0...v0.14.1
[0.14.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.13.0...v0.14.0
[0.13.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.7...v0.13.0
[0.12.7]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.6...v0.12.7
[0.12.6]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.5...v0.12.6
[0.12.5]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.4...v0.12.5
[0.12.4]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.3...v0.12.4
[0.12.3]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.2...v0.12.3
[0.12.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.1...v0.12.2
[0.12.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.12.0...v0.12.1
[0.12.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.11.2...v0.12.0
[0.11.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.11.1...v0.11.2
[0.11.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.11.0...v0.11.1
[0.11.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.10.0...v0.11.0
[0.10.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.9.1...v0.10.0
[0.9.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.9.0...v0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.10...v0.9.0
[0.8.10]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.9...v0.8.10
[0.8.9]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.8...v0.8.9
[0.8.8]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.7...v0.8.8
[0.8.7]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.6...v0.8.7
[0.8.6]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.5...v0.8.6
[0.8.5]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.4...v0.8.5
[0.8.4]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.3...v0.8.4
[0.8.3]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.2...v0.8.3
[0.8.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.1...v0.8.2
[0.8.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.6.2...v0.7.0
[0.6.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.6.1...v0.6.2
[0.6.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.5.2...v0.6.0
[0.5.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.3.2...v0.4.0
[0.3.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-newsletter/compare/v0.1.4...v0.2.0
[0.1.4]: https://github.com/Automattic/jetpack-newsletter/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/Automattic/jetpack-newsletter/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/Automattic/jetpack-newsletter/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/Automattic/jetpack-newsletter/compare/v0.1.0...v0.1.1
