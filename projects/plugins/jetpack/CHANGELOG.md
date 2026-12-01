# Changelog

### This is a list detailing changes for all Jetpack releases.

## 16.5-a.7 - 2026-11-30
### Enhancements
- Blogroll: Publish the blogroll as an OPML file, so feed readers can subscribe to all its sites. [#54871]
- My Jetpack: Call the header's connection panel and its button "Jetpack Connection", without repeating it in the button's name during a connection error. [#55434]
- My Jetpack: Remove the Features link from the footer, since the header already links to it. [#55266]
- Newsletter: Let WordPress.com sites that run a block theme edit their newsletter email design, and keep that access after a switch to a classic theme. [#55354]
- Premium Analytics: Add a bar chart of views by device over time to the Devices widget, with the previous period's total beside each bar. Stacked bar tooltips, such as Requests by source, now end with a Total row. Chart tooltips in narrow cards now shorten their dates and stay inside the card instead of adding a scrollbar. [#54776]
- Premium Analytics: Add Items sold to the Store performance metrics. [#55225]
- Premium Analytics: Add Tags and Categories tabs to the Tags & categories report, and open the matching tab from the widget's View all. [#55537]
- Premium Analytics: Drop the "N more" count below the Latest subscribers list. [#55374]
- Premium Analytics: Let the Top tags & categories widget show only tags or only categories. [#55481]
- Premium Analytics: Open a page's own report, /report/page/<id>, from the Top posts & pages card and the Posts & pages report. [#55098]
- Premium Analytics: Open the WooCommerce tab on a disconnected store set to report from its own data. [#55289]
- Premium Analytics: Use the Stats script for WooCommerce store tracking on sites not hosted on WordPress.com, so a pageview no longer adds an uncached request to the site. [#55428]
- SEO: Add an SEO switch to My Jetpack that turns the SEO page, SEO Tools, Sitemaps, Canonical URLs, and Site Verification on or off together, keeping each feature's own setting. [#55276]
- SEO: Add an SEO tools switch to SEO › Settings, so sitemap, site verification, and canonical URL settings work without SEO tools. [#55276]
- SEO: Allow custom post types to use Article schema by default. [#54949]
- SEO: Allow plugins to credit guest authors and co-authors in Article schema. [#54950]
- SEO: Remove the separate SEO Tools, Sitemaps, Canonical URLs, and Site Verification switches from My Jetpack, now that the SEO card turns SEO on or off. Each one stays in Jetpack › SEO › Settings. [#55368]
- Settings: Move settings from Jetpack › Settings to My Jetpack › Features and to each feature's own page, and hide Jetpack › Settings once nothing is left on it. [#55325]
- VideoPress: Always show the Upload to VideoPress button on local videos in the Library. [#55394]
- VideoPress: Show a notice in the dashboard while only logged-in users can play your videos. [#55392]

### Improved compatibility
- Notifications: Use the WordPress 7.2 bell icon in the admin bar. [#55573]
- Premium Analytics: Hide the WooCommerce tab on WooCommerce versions older than 7.5, which do not store the order dates the tab needs. [#55535]

### Bug fixes
- Connection: Keep a Safe Mode screen left open, for example in another tab, from disconnecting a site that is no longer in Safe Mode. [#55402]
- Connection: Show clearer messages when the connect request to your site fails, for example because its REST API is disabled or a PHP error broke the response. [#55435]
- Cookie Consent: Fix banner previews in Page Editor templates. [#55403]
- Dashboards: Center notifications at the bottom of the screen over the page content, not under the admin menu edge. [#55387]
- MCP: Mark tools that require individual approval and keep their settings when using "Enable all". [#55048]
- My Jetpack: Announce the same connection status on the header's account button as in its panel, and read that status first when the panel opens from the keyboard. [#55431]
- My Jetpack: Explain why a Jetpack Pro license can't be activated on a site. [#55383]
- My Jetpack: Keep Connect disabled in a feature's details while the feature is being turned on or off. [#55465]
- My Jetpack: Keep the "Scan found threats" notice and the Protect card warning when refreshing the Scan status fails. [#55504]
- My Jetpack: Match the Protect card's threat counts to the Protect page after the site fixes a threat, before the next scan. [#55445]
- My Jetpack: Show Newsletter as included on WordPress.com plans instead of offering Jetpack Pro, and leave out the Jetpack fees there. [#55513]
- My Jetpack: Show Social in the Jetpack menu, and stop offering upgrades on paid plans, on WordPress.com Simple sites. [#55343]
- My Jetpack: Show the manual-install notice and disable the install buttons on product pricing pages when the site cannot install plugins. [#54825]
- My Jetpack: Stop counting threats the site has fixed since the last scan in the "Scan found threats" notice and the Protect card, so they turn from an error to a warning once the critical ones are fixed, and go away once all are. [#55499]
- My Jetpack: Stop naming Jetpack plans in feature details on WordPress.com sites. [#55512]
- My Jetpack: Stop offering an Anti-spam upgrade on WordPress.com plans, which already include Akismet. [#55391]
- My Jetpack: Stop offering an upgrade for Podcast and Forms file uploads on WordPress.com plans that already include them. [#55252]
- Newsletter: Avoid repeated database queries on every request when the Subscribe and Subscriber Login block placements were never configured. [#53102]
- Premium Analytics: Keep the Download CSV action in place while a widget refreshes its data, so the Traffic summary chart no longer jumps when returning to the tab. [#55489]
- Premium Analytics: Keep the Download CSV button on report pages while the report refreshes, so it no longer blinks or drops keyboard focus. [#55490]
- Premium Analytics: Load Stats report rows as the table scrolls, so a report with thousands of rows opens without freezing the browser. [#55480]
- Premium Analytics: Name a month the date range cuts by its days in the Post views, Video and Author performance chart tooltips. [#55339]
- Premium Analytics: Retry loading the site settings after a failed load, so the Homepage link in Posts & Pages and the Settings page can recover without reloading the page. [#55486]
- Premium Analytics: Stop a hidden legend item, such as the previous period, from showing through chart tooltips. [#55532]
- Premium Analytics: Stop the pinned report header from jumping when a trackpad scroll overshoots the end of a report. [#55491]
- Premium Analytics: Stop WooCommerce Analytics store tracking when the Jetpack WooCommerce Analytics module is turned off. [#55336]
- Premium Analytics: Wrap long titles in the report tables so the other columns stay in view on narrow screens. [#55283]
- SEO: Make the dashboard available to existing sites without a separate opt-in. [#54780]
- Settings: Send the Ads and Google Analytics upgrades on WordPress.com sites to the WordPress.com plans that include them, and show Google Analytics in a Settings search only when the search names it. [#55514]
- Sharing: Keep the Pinterest button aligned with the other official sharing buttons. [#55271]
- Sitemaps: Keep News sitemaps within the publication window as cached articles age. [#55401]
- Stats, My Jetpack: Format numbers in the site's full locale, so Traditional Chinese sites read 萬 instead of 万. [#55479]
- Stats: Limit subscriber data to subscriber counts, so users who can view Stats cannot read the subscriber list. [#55502]
- Subscribe block: Stop screen readers announcing the empty email field as invalid before the visitor submits. [#55277]
- Subscriptions: Cache subscriber counts for the Dashboard, the Subscribe block, the legacy widget, and the `/subscribers/count` endpoint. [#55437]
- Tiled Gallery: Fit every gallery style to the width of newsletter emails, including in Outlook, and stop cropping Mosaic images to one height. [#55404]
- Video block: Stop showing the premium block upgrade banner over videos that already play on free plans; the nudge now appears only for uploads. [#55396]
- VideoPress: Editing a VideoPress shortcode's settings in the Classic editor now updates that video instead of adding a second one, and keeps the shortcode's other attributes. [#55447]
- VideoPress: Keep the "pixels" and "seconds" units in the Classic editor's shortcode settings dialog from overlapping their fields. [#55447]
- VideoPress: Keep the post from being saved or published while a video is still uploading in the VideoPress block, so the video is not lost. [#55492]
- VideoPress: Play private videos placed in a site template on pages without a post, such as a 404 page. [#55496]
- VideoPress: Show one upgrade notice on the dashboard, with an option to activate an unused license, instead of two separate banners. [#55397]
- VideoPress: Tell an administrator whose own WordPress.com account is not connected that only their account is missing, instead of asking them to set up VideoPress. [#55393]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin shell: Decide whether the AI and Settings pages join the shell with the same checks that register them. [#55310]
- Admin shell: Let Jetpack AI join the shell on WordPress.com Simple sites, where mu-wpcom registers it. [#55522]
- Handle various PHP deprecation notices. [#55168]
- Monetize: Load the Ads settings when Monetize opens from another dashboard without a page load. [#55468]
- Update package dependencies. [#55526] [#55538]

## 16.5-a.5 - 2026-11-23
### Major Enhancements
- Stats: Replace the classic Stats page with the new Stats. The Stats menu and old Stats links now open the new Stats. [#55286]

### Enhancements
- Abilities: Make Jetpack's abilities available to AI agents by default, including Stats, Backup, Newsletter, Monitor, Social, modules and connection status. Return false from the jetpack_wp_abilities_enabled filter to turn them off. [#53563]
- Backup: Load the Backup page faster on return visits by caching the storage figures and plan check for five minutes. [#55207]
- My Jetpack: Let a host, such as WordPress.com, send the plan purchase and manage links to its own plans, or hide either link. [#55176]
- My Jetpack: Link the Help tab to WordPress.com support on WordPress.com sites. [#55173]
- My Jetpack: Offer to turn a switched-off feature back on when its page is opened, instead of showing an error. [#55037]
- My Jetpack: Say which parts of Forms need a WordPress.com connection on an offline site. [#55154]
- Newsletter: Add an Email Design screen under Appearance for editing how newsletter emails look. [#54826]
- Newsletter: Explain why the Email Design screen can't open, rather than asking for a reload, when the site isn't offered it or your WordPress.com account isn't connected. [#55206]
- Podcast: Load the media library only when choosing a cover image, so the dashboard loads less on each visit. [#55122]
- Premium Analytics: Add an Items sold widget to the WooCommerce analytics dashboard. [#55140]
- Premium Analytics: Add a time-since-send control to the opens and clicks charts on the post page's email tabs: the first 24 hours by the hour, the first week or 30 days by the day, or all time by the month. [#54835]
- Premium Analytics: Add a zoom-out button beside the date arrows that returns to the period a chart was zoomed in from. [#54774]
- Premium Analytics: Reload the analytics dashboard once when part of it fails to load after an update, instead of showing an error. WordPress.com sites only. [#54669]
- Premium Analytics: Rename the Stats v2 page options menu to Stats options, and show it on the report, connect and upgrade pages so Settings can be reached from every page. [#55086]
- Protect: Clarify the advice for a vulnerability whose report names no fixed version, and suggest contacting the developer about a suspected false positive. [#54941]
- Safe Mode: Show the Jetpack Safe Mode admin bar item while the choice is still pending, style it on the front end of the site too, and have it open My Jetpack from Jetpack pages that can't show the Safe Mode screen. [#55024]
- Search: Reduce database queries when loading Instant Search on sites without a persistent object cache. [#55053]
- SEO: Add a filter to change how many items llms.txt lists per content type. [#55090]
- SEO: Add automatic search engine notifications for content changes. [#54970]
- SEO: Improve access to SEO settings. [#54759]
- SEO: Make manual SEO settings and output available on WordPress.com sites without a paid plan. [#54754]
- SEO: Reduce storage used by pending search engine notifications. [#54967]
- Settings: Reuse the site's purchases already loaded for other Jetpack pages instead of asking WordPress.com for them again. [#55213]
- Social: Load the media library only when choosing a default image, so the dashboard loads less on each visit. [#55123]
- Stats: Load the Stats page faster. [#55211]
- Stats: Remove the WordPress.com Reader "Show post views for this site" setting, which no longer has any effect. [#54987]
- VideoPress: Load the Library page with fewer requests. [#55210]
- VideoPress: Load the media library only when uploading a video thumbnail, so the dashboard loads less on each visit. [#55121]
- VideoPress: Show portrait videos in a tall player on the video details page instead of a small letterboxed one. [#55298]
- VideoPress: Turn on the VideoPress module instead of installing the VideoPress plugin when you start for free in My Jetpack. [#55346]

### Bug fixes
- About page: Fetch the page's data only when the About page loads, not on other admin pages. [#55209]
- Admin menu: Keep links to the WordPress.com dashboard in the WordPress.com sidebar instead of dropping them. [#55038]
- Admin pages: Show the footer's Features and Help links on WordPress.com sites that have My Jetpack, and stop linking the header to My Jetpack on sites that hide it. [#55174]
- AI: Make the MCP Read and Write "Enable all" switch also turn site-published abilities on or off. [#55242]
- AI: Show a site's own abilities on the MCP Read and Write views on WordPress.com sites with plugins, as WordPress.com does. [#55274]
- Blogging Prompts: Fix prompts starting a day off when requesting a specific year with a month-and-day start date. [#54939]
- Carousel: Hide decorative overlay icons from screen readers so accessibility checkers no longer report them as missing alternative text. [#54707]
- Custom Content Types: Show the description and Learn More link in Settings > Writing. [#54831]
- Don't install a plugin for a user who can't install plugins, such as when plugin installs are turned off. [#55295]
- Forms: Link required checkbox, radio, rating and image choice groups to their error message for screen readers. [#55044]
- Forms: Match the whole email address when exporting or erasing personal data, so addresses that only share a prefix are no longer included. [#55109]
- Forms: Open the Responses tab without a delay when switching from the Forms tab, and the other way around. [#55036]
- Forms: Return focus to the phone field's country selector when its dropdown is closed with Escape. [#55062]
- Infinite Scroll: Keep duotone filters on images in posts loaded as you scroll. [#55323]
- Jetpack AI: Hide SEO suggestions and settings when metadata generation is unavailable. [#55133]
- Jetpack AI: Keep the "Improve with AI" tools for people who cannot turn on the WordPress Agent, instead of linking them to a page they cannot open. [#55033]
- JSON API: Fix missing footnotes and other blocks that require post context in rendered posts. [#54896]
- Markdown: Keep Markdown for posts off after a Jetpack update when it was turned off. [#54940]
- Markdown block: Fit tables and code blocks to the width of a subscription email, so they no longer make it scroll sideways. Tables now span the full width with equal columns. [#54818]
- Memberships: Avoid an extra database query on capability checks for comments, users and terms. [#55070]
- My Jetpack: Fix the Learn more, Manage and Connect buttons on recommendation cards, which did nothing. [#55177]
- My Jetpack: Show the same threat count on the Protect card as the Protect page, one per vulnerable plugin or theme. [#55248]
- Newsletter: Show subscriber-only posts to readers already logged in to WordPress.com on sites with a custom domain, without a click. [#54956]
- Newsletter: Show the automatically added Subscribe and Subscriber Login blocks in the Site Editor on WordPress.com sites with plugins. [#54994]
- Premium Analytics: Draw all 24 hours when today's bar is opened from the Traffic chart, as classic Stats did. [#55072]
- Premium Analytics: Draw the legend labels and values in breakdown charts such as Devices, and the links in a video's Used on posts & pages card, at the same 14px size as the rest of the widget text. [#55235]
- Premium Analytics: Fix short figures such as 9.5 lakh showing as 9 lakh in Hindi and other locales with their own units. [#55288]
- Premium Analytics: Fix the date arrows landing on a partial day, week or month after clicking today's chart bar. [#54777]
- Premium Analytics: Keep the days, the Locations tab and the video an old Stats link names when it opens the dashboard. [#54981]
- Premium Analytics: Mark the posts and pages published in the selected period in Top pages, as classic Stats did. [#55166]
- Premium Analytics: Name a whole month by its month and year in chart tooltips, not by its first day. [#55330]
- Premium Analytics: Open the matching report for old Stats links to a summary page, such as referrers or search terms, and today by the hour for the old hourly Traffic link, instead of the Traffic tab or the dashboard root. [#54935]
- Premium Analytics: Stop the customize buttons covering the breadcrumb trail on a narrow screen. [#55138]
- Reader: Explain failed repost embeds and add source links when the editor allows replacement. [#54908]
- REST API: Switching the site language to English through the settings endpoint now returns the normal settings response and saves the other settings sent with it. [#55265]
- Safe Mode: Show the WordPress.com address correctly instead of reversed after Safe Mode checks the connection again. [#55142]
- Safe Mode: Stop showing the Safe Mode screen to non-admins once an admin has chosen to stay in Safe Mode. [#55015]
- Search: Hide the "Use license key" link where it can't be used, such as in Offline Mode. [#55240]
- Search: Load the Search block styles only on pages that show the blocks, on sites that turn off on-demand block assets. [#54912]
- SEO: Allow posts and supported custom post types to be marked for inclusion in llms.txt. [#54961]
- SEO: Detect static files when WordPress is installed in a subdirectory. [#54972]
- SEO: Fix console errors when switching between dashboard tabs. [#54973]
- SEO: Fix IndexNow verification and delivery when a site's address resolves as HTTP or HTTPS. [#55234]
- SEO: Identify the active SEO plugin before enabling SEO tools. [#54969]
- SEO: Keep `llms.txt` from redirecting to posts, including before generation is enabled. [#55200]
- SEO: Manage WordPress.com third-party sharing preferences from SEO settings. [#55236]
- SEO: Stop including Query Loop block text in meta descriptions when Open Graph tags are off. [#54890]
- SEO: Stop including Query Loop block text in the Article structured data description when Open Graph tags are off. [#54889]
- SEO: Support automatic Google verification through the hosting platform when available. [#54920]
- SEO: Warn when site visibility restricts search indexing in Settings and the SEO dashboard. [#54782]
- Settings: Fix the admin menu showing as an empty dark panel when opened on phones. [#55229]
- Settings: Hide the Security tab when the Jetpack Protect plugin shows the Protect page. [#55067]
- Settings: Load the privacy and custom content type settings once when the page opens, instead of up to three times. [#55192]
- Settings: Stop errors in the browser console when the Settings page loads. [#55263]
- Sharing: Tell screen readers that the More button is a button and whether its panel is open. [#55231]
- Site Chat: Pass the site language to the chat so its opening text and starter questions can be shown in that language. [#55101]
- Stats: Show the upgrade page prices in your local currency when your WordPress.com account is not connected to the site. [#55296]
- Subscribe overlay: Keep the form reachable on wide and short screens by capping the top margin and letting the overlay scroll. [#55056]
- Subscriptions: Avoid adding a duplicate Subscribe block to navigation menus. [#54735]
- VideoPress: Apply the post's password check to private video access. [#55287]
- VideoPress: Fix bulk-deleting many videos from the Media Library timing out; deletion now shows progress and lists any item that could not be deleted. [#55197]
- VideoPress: Stop legacy VideoPress video blocks from marking templates and posts as changed every time the editor loads. [#55151]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Abilities: Mark abilities as public with the `meta.public` flag. [#55104]
- Address various PHP deprecation warnings. [#55218]
- Admin shell: Record one page view, not two, when the shell reopens Settings or Jetpack AI at another route. [#55089]
- Admin shell: Record the Settings and AI page views again when the shell shows those pages again. [#55078]
- AI: Stop the AI page from adding REST request settings that also applied to other Jetpack pages loaded alongside it. [#55125]
- Monetize: Offer the in-development Monetize module on WordPress.com sites that run the Jetpack plugin. [#55257]
- Settings: Stop saving Sharing, Monitor and Post by Email values when the admin shell readies the page on a menu hover. [#55132]
- Site settings: Remove the unused in_site_migration_flow setting. WordPress.com stopped using it in 2024. [#55190]
- Update package dependencies. [#54547]

## 16.5-a.3 - 2026-11-16
### Enhancements
- Blogroll: Add a feed URL setting to each blogroll item. [#54746]
- Forms: Add a `wp jetpack-forms export` command that exports form responses to CSV. [#54219]
- Forms: Show a progress indicator and a notice while exporting responses. [#54219]
- Jetpack Manage: Remove the sidebar link. The agency dashboard is reached through Automattic for Agencies. [#54381]
- My Jetpack: Highlight expiring and expired plans in the account panel under your avatar, list them first with a renew link, and show other plans as active until their renewal date. [#54781]
- My Jetpack: On sites with Jetpack Pro, replace "Purchase a plan" with "Upgrade to Complete", which goes straight to checkout. [#54862]
- My Jetpack: Remember whether you last picked the grid or the list layout on the Features tab, and open the tab in that layout next time. [#54925]
- My Jetpack: Return to the license screen after you connect your account from "Activate a license", and show the WordPress.com connection screen made for your site's plugins. [#54697]
- My Jetpack: Return to the page you were on after you connect your account or restore the connection from the header, and show the WordPress.com connection screen made for your site's plugins. [#54748]
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from a product card or a recommendation. [#54615]
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from the Features tab. [#54867]
- Newsletter: Add Remove all and Remove matching to the Subscribers screen, which remove subscribers in the background after saving a backup. [#54799]
- PayPal Payment Buttons: Add Edit and Change item to a saved payment button's block toolbar, next to Delete. [#54959]
- PayPal Payment Buttons: Add product images to a payment button, shown on the PayPal checkout page. [#54529]
- PayPal Payment Buttons: Show the discount on the button card, with the original price struck through and a discount tag. [#54960]
- Premium Analytics: Add a Last 3 years period to the date menu, charted by years, so traffic can be compared year by year without picking a custom range. [#54667]
- Premium Analytics: Add an Arrange tabs option to the Stats v2 page options menu, to reorder the tabs and choose the one that opens first. [#54806]
- Premium Analytics: Add Download CSV to the Devices and Top platforms cards. [#54843]
- Premium Analytics: Add Download CSV to the post, video and email detail cards. [#54849]
- Premium Analytics: Add Download CSV to the Traffic summary card. [#54842]
- Premium Analytics: Add Download CSV to the Views over years, Monthly posting activity and Subscriber summary cards. [#54848]
- Premium Analytics: Draw the text inside dashboard widgets at 14px, as classic Stats did, with headline figures in bold, so lists and figures are easier to read. [#54977]
- Premium Analytics: Let a click on a point or bar in the WooCommerce tab charts set the dashboard to that period, and open the previous period for a click on a previous-period point or bar in any chart. [#54573]
- Premium Analytics: Load Stats v2 sooner when it is opened from the admin menu. [#54775]
- Premium Analytics: Make view counts easier to compare across the heatmaps, so quiet periods can be told apart instead of sharing one pale shade, and mark months the data does not yet fill. [#54838]
- Premium Analytics: Move the Stats v2 settings from a dashboard tab to their own page, reached from the page options menu. [#54801]
- Premium Analytics: Offer a yearly chart interval on any date range that covers three calendar years. [#54667]
- Premium Analytics: Open post and video reports on the date range of the page that linked to them. [#54783]
- Premium Analytics: Serve the author page from /report/author/<id>; the old /author/<id> address redirects. [#54184]
- Premium Analytics: Serve the post page from /report/post/<id>; the old /post/<id> address redirects. [#54183]
- Premium Analytics: Show the first Stats v2 widgets sooner. [#54730]
- Premium Analytics: Show the Stats v2 dashboard widgets sooner. [#54784]
- Premium Analytics: Show the Top locations views as one-click toggles instead of a dropdown. [#54803]
- Premium Analytics: Show the view options of Top pages, Top platforms, Latest emails sent, All-time traffic and Views over years as one-click toggles instead of a dropdown. [#54927]
- Protect: Let sites without Scan turn off the daily vulnerability check from Settings. [#54600]
- Protect: Show the Scan site button in the page header as a primary button. [#54507]
- SEO: Add a default share image setting and fix blank or unsupported sharing images. [#54729]
- SEO: Add an "Always include in llms.txt" switch for pages, which lists a page first in llms.txt even when it is not in a menu. [#54550]
- SEO: Add a `jetpack_seo_llms_txt` filter so themes and plugins can add their own sections to llms.txt. [#54828]
- SEO: Add the `jetpack_seo_llms_txt_cleared` action so hosts and cache plugins can purge their cached copies when llms.txt changes. [#54773]
- SEO: Let personal sites identify a person as their publisher in structured data. [#50875]
- SEO: Serve a stored copy of llms.txt that is rebuilt only after content or settings change, and let caches keep it for up to 15 minutes. [#54564]
- Site Chat: Add the jetpack_site_chat_query_filter filter so site owners can limit which content Site Chat uses. [#54612]
- Site Chat: Load the chat only once a visitor interacts with the page, so it no longer slows down page loads. [#54588]
- Social: Add a "Social preview" item to the editor's Preview dropdown. [#54636]
- Social: Allow WebP background images in Social Image Generator. [#54733]
- Stats: Leave a bar chart column empty when its value is zero, instead of drawing a thin bar that looks like a small count. [#54850]
- VideoPress: Channel search finds words spoken in videos and opens them at the matching moment. [#54642]
- VideoPress: Style the Latest Videos Playlist search, sort and length controls to match the playlist and the theme. [#54738]
- VideoPress: Switch the Library and Playlists between grid and table in one click. [#54990]

### Improved compatibility
- Random Redirect: Defer to WordPress core's random content redirects on WordPress 7.2 and later. [#54665]
- Twenty Fourteen: Stop the Ephemera widget from adding a second Related Posts section to single posts. [#54628]

### Bug fixes
- Brute Force Protection: Allow the feature to turn on when the configured trusted IP header is empty or holds no valid address. [#54649]
- Charts: Wait for a chart's size before drawing it, so charts and their legends no longer jump into place as a page loads. [#54720]
- Coming Soon: Show the Coming Soon newsletter and SEO notices on sites in the private Coming Soon mode. [#54734]
- Comments: Fix the comment editor's leftover placeholder on empty lines, doubled focus ring, missing caret after Reply, and gaps from empty paragraphs, and stop the page jumping as the form loads and the editor opens. [#54589]
- Comments: Show apostrophes and ampersands in the site name as written in the comment dialog's title and subscribe option. [#54859]
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com. [#54744]
- Connection: Let a second administrator fix a broken connection owner by connecting their own account, which makes them the new owner. [#54469]
- Connection: Restore the connect button and explain what went wrong when the connection to WordPress.com fails to start. [#54613]
- Connection: Stop showing a connection error notice for a request signature mismatch, which reconnecting rarely fixes. [#54469]
- Donations Form: Fix Tips blocks and Pop-up forms opening a checkout with no payment plan, including forms that were already published. [#54539]
- Forms: Apply Global Styles label settings to form labels, including the group label on multiple-choice fields. The Outlined and Animated styles keep their own label weight. [#51905]
- Forms: Fix exporting to Google Sheets when a response has a very long value, and say when an export is too large for Google Sheets. [#54219]
- Forms: Fix running out of memory when exporting a large number of responses to CSV or Google Drive. [#54219]
- Forms: Keep text typed with a Japanese, Chinese, or Korean input method in a choice option when Enter confirms the conversion. [#54691]
- Forms: Show "Anonymous" for responses with no author details, and hide the IP address row when no IP was recorded. [#53925]
- Infinite Scroll: Load block styles, including layout and spacing, for posts loaded by scrolling. [#54653]
- Infinite Scroll: Respect the "Load more posts with a button" setting saved from Jetpack settings. [#54765]
- JSON API: Fix a fatal error on PHP 8 when an endpoint documents a field without a type. [#54629]
- JSON API: Ignore the `fields` query parameter when it is passed as an array, instead of causing a fatal error. [#54858]
- Markdown: Avoid a fatal error on WordPress 7.2 when another plugin runs kses on translated strings. [#54930]
- Memberships: Enforce post ownership on membership plans and coupons so users cannot edit ones owned by others. [#54910]
- My Jetpack: Fill checked checkboxes in the Features list with the selected filter's color, show their focus ring only for keyboard focus, and show one focus ring per control instead of two. [#54608]
- My Jetpack: Keep the Jetpack Pro upgrade card inside narrow columns and phone screens. [#54841]
- My Jetpack: Show a lapsed Scan purchase as Expired, with a link to resume it and an expired-plan notice, instead of offering an upgrade. [#54698]
- My Jetpack: Stop upgrade screens from briefly offering Jetpack Security before Jetpack Pro. [#54839]
- Newsletter: Clarify that the subscriber sent count includes only newsletters and keep its label readable on narrow screens. [#54899]
- Newsletter: Harden the Subscribers list against a numeric display name in the API response. [#54700]
- Open Graph Meta tags: Add video tags for posts that use a VideoPress or Video block, so shared links can play the video. [#54635]
- Podcast: Warn about unlaunched sites and sites hidden from search engines. [#54663]
- Premium Analytics: Fix the Stats dashboard failing to load on WordPress 7.2. [#54834]
- Premium Analytics: Improve page transitions between reports and detail views. [#54614]
- Premium Analytics: Keep a video's Retention rate chart inside its plot when retention is above 100%. [#54937]
- Premium Analytics: Keep the month in month labels for Japanese, Chinese and Korean sites, which showed a day marker instead (2021年1日 rather than 2021年1月). [#54793]
- Premium Analytics: Keep the place of a hidden Stats v2 tab when the tab order is saved. [#54868]
- Premium Analytics: Keep the side padding on the longer option of a card's view toggle, such as Posts & pages on the Top pages card. [#54942]
- Premium Analytics: Keep the widget title from being cut off beside a toggle, so the toggle folds into the widget controls menu at the same width whichever way the widget is resized. [#54927]
- Premium Analytics: Move an old Year to date or All time link to today's window when its saved interval no longer fits, so the address bar matches the charts. [#54722]
- Premium Analytics: Move a preset's dates to the new day when a page is left open past midnight, so the numbers and the date controls include today. [#54721]
- Premium Analytics: Name an untitled post, author or video in the last breadcrumb of its page, as the header does. [#54928]
- Premium Analytics: Open the dashboard for old Stats links on WordPress 7.2 instead of a page-not-found error. [#54800]
- Premium Analytics: Shorten the breadcrumb trail and hide the Customizing badge on phones, instead of letting them cover the header buttons. [#54844]
- Premium Analytics: Show metric cards as a list when the card is too narrow for every metric to fit side by side, instead of cutting off the figures. [#54923]
- Premium Analytics: Stop a long post title from widening the page on desktop, so the header buttons stay in view. [#54847]
- Premium Analytics: Use the locale's default date format when the site's Date Format setting lacks a day, month or year, so chart labels and the date selector stay unambiguous. [#54793]
- SEO: Group the AI crawler toggles so screen readers announce each group and its description. [#54712]
- SEO: List pages from the main menu first in llms.txt, so they are not cut on sites with more than 50 pages. [#54549]
- SEO: Omit separate first and last profile names from structured data and Open Graph metadata. [#54726]
- SEO: Show apostrophes, quotes, and ampersands as characters instead of HTML entities in schema markup. [#54717]
- SEO: Show site names, titles, and summaries in llms.txt as plain characters instead of HTML entities. [#54716]
- SEO: Stop listing theme and page builder layout post types, such as Kadence Elements, in llms.txt, the SEO page and the SEO columns on post lists. [#54713]
- SEO: Use each post's SEO description for its llms.txt link summary when one is set. [#54714]
- SEO: Use the posts page's own SEO description, excerpt, and title in its meta and Open Graph tags. [#54718]
- SEO: Use the posts page's own SEO title, or the Pages title format, in its title and Open Graph title. [#54752]
- Settings: Tidy the Post by Email card layout. [#54885]
- Site Chat: Skip post context on restricted posts. [#54955]
- Sitemaps: Keep a working sitemap available while the first Jetpack index is generated. [#54728]
- Social: Fix the missing icon on the remove button of the default image picker. [#54743]
- Social: Keep posts published through Post by Email or the WordPress.com API with sharing turned off from being shared. [#54651]
- Social: Share posts published through the WordPress.com API with a list of services only to those services. [#54693]
- Stats: Count visitors who have not made a consent choice on opt-out sites when a performance plugin delays the WP Consent API script. [#54675]
- Stats: Keep Year in review and Subscriber highlights in columns after switching dashboard tabs. [#54683]
- Stats: On sites running the WP Consent API, count AMP views only after the visitor allows statistics in an AMP consent banner. AMP pages without one, AMP pages not rendered by the AMP plugin, and Web Stories are no longer counted there. [#54671]
- VideoPress: Show an error when a video details or privacy change is not saved, instead of reporting success. [#54929]
- WordPress.com Reader: Stop marking every item of a custom feed template with the same post ID. [#54869]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Abilities: Fix the Newsletter end-of-post subscribe setting, which changed the comment form's follow-blog checkbox instead. [#53557]
- Abilities: Require administrator access to change Monitor notifications, matching the Jetpack settings screen. [#53556]
- Admin shell: Declare the page title and subtitle shown while the dashboard opens, when the admin shell flag is on. [#54945]
- Blocks: Store the empty list of excluded blocks so sites without a persistent object cache skip a database query on every page load. [#54650]
- Jetpack AI: Use the shared HighlightBanner from Jetpack components for the dark green banners. [#54518]
- Jetpack Social: Only register the deprecated connection test results REST endpoint when Jetpack Social is available. [#54627]
- Modules: Improve performance by gating memory-intensive processes. [#54709]
- Monetize: Add the Ads settings to a Settings tab on the Monetize page, behind the Monetize dashboard flag. [#54662]
- My Jetpack: Add Google Analytics to Features on WordPress.com plans that include it, behind the settings consolidation flag. [#54823]
- Newsletter: update the email editor package to 2.6.0. [#54876]
- Payments: Accept the Monetize dashboard as a source when connecting Stripe. [#54932]
- Remove the unused, hidden Scan admin page package. [#54591]
- Sites API: Report no setup guidance for WordPress.com sites created after the no-guidance cutoff. [#54681]
- Site settings API: Let `wpcom_ai_launchpad_enabled` be turned on, so a signup flow can give a new site the AI Launchpad after checkout. [#54794]
- Stats: Mark the jetpack-stats/update-settings ability as destructive, since it overwrites the saved Stats settings. [#54724]
- Update package dependencies. [#54666] [#54703] [#54706] [#54810]
- VideoPress: Start the transcript index on WordPress.com as well. [#54641]
- WPCOM JSON API: Load post meta for a media list page in a single cache request. [#54749]

## 16.5-a.1 - 2026-11-09
### Enhancements
- AI, VideoPress: Use the design system progress bar for the usage and storage meters. [#54512]
- Backup: Link the failed download screen to a guide on how to fix it. [#54500]
- Backup: Use the design system progress bar for the backup, restore, download and storage meters. [#54512]
- Connection: Note that moving a Jetpack plan is an additional step when transferring connection ownership, and link to the support doc on transferring a plan. [#54527]
- Content Guidelines AI: Describe the locked buttons to screen readers. [#54512]
- Facebook Page Plugin widget: Add a setting to link the widget title to the Facebook Page, off by default for new widgets. [#54630]
- Forms, Content Guidelines AI: Use the design system tooltip. [#54512]
- Jetpack AI: Add a card for connecting external AI agents to the MCP and Connectors tab, and fix the Continue config in the manual setup view. [#54478]
- My Jetpack: On WordPress.com sites without the Protect page, open Scan threats in the WordPress.com dashboard instead of Jetpack Cloud. [#54243]
- My Jetpack: Return to My Jetpack after connecting your account from the connection screen, instead of showing the plans page. [#54572]
- My Jetpack: Show the firewall, login protection and other Protect modules under the Security filter on the Features tab. [#54677]
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from a missing connection or connection error notice. [#54580]
- PayPal Payment Buttons: Add a Create payment button action to the block settings form, so a payment button is created or saved without saving the post. [#54574]
- PayPal Payment Buttons: Show a saved payment link's details below the style controls instead of above them. [#54505]
- Premium Analytics: Add previous and next arrows beside the date range picker that step the range by its own length, as classic Stats does. [#54327]
- Premium Analytics: Explain in the Visitor consent settings that views may drop once Stats follows visitor consent. [#54398]
- Premium Analytics: Give the metric cards the design system’s hover, selected and focus states. [#54468]
- Premium Analytics: Let the number of dashboard columns follow the width of the page, up to six. [#54427]
- Premium Analytics: Load the All-time stats and Most popular day widgets faster by skipping the share counts they never show. [#54528]
- Premium Analytics: Name the post detail traffic tab and the highlights and views cards for the content type, such as Product traffic. [#54395]
- Premium Analytics: Offer a quarterly interval in the Traffic summary and the WooCommerce tab on ranges of a year or longer. [#54455]
- Premium Analytics: Open the UTM Build URL dialog from a post row in the Top UTM card and on the UTM report page, with the post URL and the row's UTM values already filled in. [#54254]
- Premium Analytics: Save the chart type the Traffic summary switches to where Stats v1 saved it, so the Stats widget on the wp-admin dashboard draws bars or lines as that chart does. [#54456]
- Premium Analytics: Serve the video page from /report/video/<id>; the old /video/<id> address redirects. [#54173]
- Premium Analytics: When a date range allows only one chart interval, open its menu anyway and say how a longer range adds more. [#54020]
- Protect: Improve the Protect page. View the whole file a Scan threat was found in, then delete a stray file or restore a changed WordPress core file. The redesigned Firewall card shows 30-day and all-time block counts that refresh without a reload. Scan now says when a scan didn't complete or hasn't run yet, here and on the My Jetpack Protect card, drops a vulnerability once its plugin or theme is updated to the fixed version, and gives clearer advice and actions for each threat. The Firewall now honors CIDR ranges on the brute force protection IP allow list, and `wp jetpack-waf teardown` and `wp jetpack-waf setup` turn the Firewall module off and on. [#54570]
- Protect: Rename security features to match the Protect page: Login protection, Downtime monitoring, WordPress.com login, Account protection and Firewall. [#54592]
- SEO: Add more AI crawlers to the GEO tab, block every robots.txt name each one uses, and show those names under each toggle. [#54321]
- SEO: Turn SEO tools on for new sites, turn it off from My Jetpack only, and hide the SEO menu while it is off. [#54235]
- Settings: Note in the Security tab that Jetpack's Protect page is off while the Jetpack Protect plugin is active. [#54593]
- Site Health: List the plugins using the connection, and their package versions, in the Jetpack Connection section of the Info tab. [#54269]
- Stats: open the Top posts and the other Traffic lists tall enough to show ten entries by default. [#54603]
- VideoPress: Add a Playlists tab to the dashboard to create, edit, publish and delete your video playlists. [#54504]
- Zoom Scheduler block: Update the sign-up and help links, and add wide and full alignment options. [#53986]

### Improved compatibility
- Deprecate the jetpack_protect_global_whitelist settings REST API key in favor of jetpack_waf_ip_allow_list; saving an invalid IP address under it now returns an error. Deprecate the unused Jetpack_Stats_Dashboard_Widget::render_widget(), Jetpack_Stats_Dashboard_Widget::render_footer() and stats_jetpack_dashboard_widget(). [#54570]

### Bug fixes
- Comments: Find the comment editor's Embed block by provider name, such as YouTube, in the block inserter. [#54664]
- Custom Content Types: Show the Testimonials and Portfolio toggles on the Settings page again. [#54494]
- Footer: Show the Features link to administrators only. [#54541]
- Forms: Label the embed code and shortcode snippets in the form editor sidebar for screen readers and add usage hints. [#54353]
- My Jetpack: Fix the Overview showing a product's old status after a feature is switched on or off on the Features tab. [#54311]
- My Jetpack: Fix the Security and Growth filters on the Features tab showing no features. [#54496]
- My Jetpack: Stop showing $0 and NaN for paid plans on the Boost, Protect and Jetpack AI upgrade pages, and $0.00 on recommendation cards, when prices cannot be loaded. [#54458]
- Newsletter: Restore the subscriber wording in the Subscribers list footer. [#54512]
- Premium Analytics: Fix Jetpack icon alignment and spacing in page headers. [#54610]
- Premium Analytics: Keep Stats under My Home in the admin menu on WordPress.com, where it had dropped below Hosting and Upgrades. [#54626]
- Premium Analytics: Keep WooCommerce report widgets loading while a new store's analytics data is prepared, instead of showing an error. [#54524]
- Premium Analytics: Name each pie chart segment, so a screen reader reads the breakdown instead of an empty chart. [#54599]
- Premium Analytics: Read a preset as the window it names today in the date controls, the interval menu and the comparison, as the widgets do, so a bookmark with older dates no longer names last week in the date tooltip and the calendar, or compares this week against the wrong one. [#54545]
- Premium Analytics: Remove the grey box that appears inside a metric card on hover when a newer version of the WordPress UI library is loaded. [#54385]
- Premium Analytics: Reopen a date control on the calendar when the applied range is custom. [#54173]
- Premium Analytics: Stop long row names in cards such as Top UTM from running under the views count on hover. [#54511]
- Premium Analytics: Stop screen readers from announcing widget content as dimmed outside edit mode. [#54512]
- Premium Analytics: Stop store money charts repeating y-axis labels, such as $1, $1, $2, when the store shows fewer decimals than its amounts carry. [#54399]
- Protect: Ask for confirmation before Auto-fix updates a plugin or theme, naming the version it updates to. [#54443]
- Protect: Don't label vulnerabilities from the free check as Low severity when their severity is unknown. [#54442]
- Protect: List a vulnerability with no severity rating just above Low threats instead of below them. [#54596]
- Protect: Offer a first scan instead of showing "Scanning…" forever when no scan has run yet. [#54439]
- Protect: Require a connected WordPress.com account before downtime monitoring can be turned on. [#54441]
- Protect: Show a dash instead of an empty "Detected on" cell on sites without Scan. [#54437]
- Protect: Stop showing an error after a slow ignore or unignore that went through, and update the ignored threats count straight away. [#54444]
- Settings: Disable the Account protection toggle in Offline Mode, where the feature cannot run. [#54491]
- Settings: Fix a blank page when non-admins open Settings from the menu. [#54540]
- Settings: Fix the Jetpack Stats link in the Google Analytics card. [#54577]
- Shortcodes: Remove the side margins around the recipe shortcode so it lines up with the rest of the post content. [#54631]
- SSO: Lock the "Match accounts using email addresses" setting and explain why when site code controls it. [#54648]
- SSO: Show the login form instead of a fatal error when the login URL carries a malformed `redirect_to` parameter. [#53765]
- Stats: Count visitors who allowed statistics when a performance plugin delays the WP Consent API script. [#54520]
- Stats: List Stats v2 in the WordPress.com sidebar, and once the classic Stats page is retired, open Stats v2 from old Stats links and stop offering to switch back to classic Stats. [#54451]
- Tracking: Avoid premature authentication on connected sites. [#54531]
- VideoPress: Explain camera and microphone errors when recording a video, with steps to fix them. [#54509]
- VideoPress: Fix a warning and incorrect poster loading when a video has no saved privacy setting. [#54620]
- VideoPress: Report upload initialization failures and prevent canceled editor uploads from starting later. [#54475]
- VideoPress: Show the upload error message in the media library when the server rejects a file, instead of leaving the upload stuck. [#54632]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- JSON API: Correct the post endpoint documentation for which metadata keys a request can read or change. [#54638]
- MCP: Remove references to the retired Jetpack Search + Voice tool. [#54377]
- Monetize: Add a feature-flagged module for the upcoming Monetize dashboard. [#54433]
- Settings: Point the Carousel card to its settings panel in My Jetpack, behind the settings consolidation flag. [#54499]
- Settings: Point the Infinite Scroll card to its settings panel in My Jetpack, behind the settings consolidation flag. [#54546]
- Settings: Point the Post by Email card to its settings panel in My Jetpack, behind the settings consolidation flag. [#54543]
- Settings: Replace the Related Posts card with a pointer to its new panel, behind the settings flag. [#54435]
- Stats: Remove the feedback banner and menu option from the new Stats once classic Stats is retired. [#54678]
- Update package dependencies. [#54391] [#54512] [#54557]

## 16.4 - 2026-11-03
### Enhancements
- Account Protection: Stop turning the feature on automatically for new connections and upgrades from versions before 14.5. Sites where it is already on keep it on. [#52715]
- AI: Add a remote abilities allowlist to the MCP Read and Write views on self-hosted sites. [#53991]
- AI: Add search and copyable per-tool links to the MCP Read and Write views. [#53957]
- AI: Keep the MCP Read and Write toolbar pinned while the tool groups scroll. [#53981]
- AI: Open the Activity log filtered to actions AI agents took, and link Simple sites to the WordPress.com Activity log. [#52895]
- AI: Send the editor's and Jetpack Settings' AI links to the Jetpack AI Hub where it is available, and to jetpack.com for users who cannot manage the site. [#53519]
- AI: Show the Overview and AI Features views on WordPress VIP sites. [#52962]
- Backup: Link backups in the Activity Log to that backup in the Backup dashboard, which now opens any backup from a link, not only those on the activity page it shows. Backups that finished with warnings can now be opened and restored there too. [#53929]
- Backup: On sites hosted on WordPress.com, warn before restoring a backup with known security threats, and mark such backups in the backup list and the Activity Log. "Restore backup" in the Activity Log now opens the restore screen in wp-admin. [#53755]
- Backup: Show the Backup menu only on sites whose plan includes Backup, or did before it expired, and show in My Jetpack whether the plan runs backups, offering an upgrade when it does not. [#53726]
- Backup: Switch to the redesigned dashboard, where you can browse each backup's files, restore or download a backup, and change when backups run and how long they are kept. [#53443]
- Block editor: Explain why a Jetpack block is unavailable when Jetpack Blocks or a required feature is turned off, or when Jetpack is not connected. [#53257]
- Blocks: Use WordPress Design System colors in the editor. [#53024]
- Comments: Replace the Verbum comment form with Jetpack Comments and remove the Color scheme setting. [#53525]
- Connection: Add a Connected view to the Users page listing users with a linked WordPress.com account. [#53150]
- Connection: Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection. [#53865]
- Connection: Link the connection owner's name on the Connectors card to their profile, and update the card without reloading the page when a non-owner disconnects their account. [#53785]
- Connection: Show a clear message when connecting the site to WordPress.com from the Connectors card fails, instead of WordPress.com's raw error text. [#54035]
- Connection: Show connection errors on the Connectors card, and keep showing the connection owner when their account connection breaks. [#53596]
- Connection: Skip site registration in offline mode, and stop retrying it on every page load after an error that retrying cannot fix. [#51177]
- Connection: Transfer connection ownership to another administrator without leaving your site. [#53359]
- Connection: Transfer connection ownership to another connected administrator from the Connectors page. [#53581]
- Connection: When disconnecting the site from the Connectors card, list the plugins that will stop working and link to help. [#53861]
- Debugging Center: Add links to troubleshooting guides and clarify the troubleshooting steps. [#53544]
- Editor: Let writers know when the featured image is also in the post, and hide it on the post where the theme supports that. [#53332]
- Email design: Follow the Styles panel's text size for image captions in the editor canvas. [#53939]
- Firewall: Explain to a visitor blocked by the IP block list what happened and that site managers can log in for more information. [#54124]
- Forms: Open the Forms dashboard faster by skipping a redirect. [#53752]
- Jetpack AI: Link self-hosted sites to the Jetpack ChatGPT plugin. [#53694]
- Jetpack AI: Use the same cards and spacing on AI Features and MCP and Connectors as the other Jetpack settings screens. [#53609]
- Knowledge: Add storage and REST APIs without requiring the Gutenberg experiment. [#53553]
- Likes: Show how many more people liked a post at the end of the likes popover, which lists up to 90 people. [#54031]
- My Jetpack: Add catalog-controlled Pro offers and preserve existing plan management. [#53421]
- My Jetpack: Connect a WordPress.com account from feature cards that need one. Show feature states through switches or buttons instead of redundant Active or Inactive badges, and show host restrictions below descriptions. Leave features out of Available when their only action is an install you cannot make. [#53990]
- My Jetpack: Keep a plugin's switch on the Features tab busy until its card has refreshed after turning the plugin on or off, and show the success message once the card is up to date. [#54156]
- My Jetpack: Leave the recommendation to install or activate plugins included in a bundle plan out of the Jetpack menu notification badge. [#54355]
- My Jetpack: Line up notices with the cards below them, and drop the grey background behind the Features grid and list buttons. [#53759]
- My Jetpack: List VaultPress Backup among the plans that include Activity Log history, simplify the Search paid-plan wording, and show the ad-free, customizable VideoPress player as included in the free plan. [#53181]
- My Jetpack: Open My Jetpack instead of Settings for administrators on sites in Offline Mode, without connecting to WordPress.com. [#54216]
- My Jetpack: Open supported Modules links in Features. [#53992]
- My Jetpack: Open the Jetpack Connection details on the Connectors screen from the header's Manage connection link. [#54276]
- My Jetpack: Recognize Jetpack Pro subscriptions and licenses. [#53424]
- My Jetpack: Refresh Pro availability while preserving existing offers. [#53425]
- My Jetpack: Remove the Products page and open Features from links to it. Point the footer's Modules link and Help's All Jetpack modules link back to the Modules page. [#52778]
- My Jetpack: Show a connection error on the Overview connection card while your account is still to be connected, instead of only asking you to connect it. [#53409]
- My Jetpack: Show the avatar and connection status control in the header by default, with access to connection and plan details. [#54225]
- My Jetpack: Show unavailable features with their reasons and add an Available filter. [#53308]
- My Jetpack: Speed up page load by removing duplicate product and plan requests. [#53946]
- Newsletter: Add a Newsletter overview panel to the editor that explains who gets the post by email and who can read it on the site. [#52947]
- Newsletter: Add an Overview tab with an onboarding checklist that guides you through setting up your newsletter. [#53466]
- Newsletter: Add a subscribers proxy route for sending a confirmation email to bounced subscribers. [#53395]
- Newsletter: Describe the post audience, paid tier and email settings in the REST API schema, so AI agents and other API clients know which values to send. [#53736]
- Newsletter: Download as CSV on the Subscribers screen now exports the subscribers you have filtered or searched for, in the order the table shows them. [#53799]
- Newsletter: Open the email design screen in the same tab from the email preview, with a way back to the post. [#54125]
- Newsletter: pick a readable text color to go with the email button background you choose. [#53125]
- Newsletter: Remove the block inserter and List View from the email design screen, where neither had anything to show. [#54064]
- Newsletter: Say in the email design Styles panel that text with its own size or font in the post has to be changed there instead. [#53888]
- Newsletter: Show the "Preview email" and "Send test email" actions even when emails are turned off for a post. [#53955]
- Newsletter: Space the settings cards 16px apart, matching the other Jetpack settings screens. [#53692]
- Newsletter: Use the same status icons as the AI launchpad checklist. [#54084]
- Omnibar: Return the Reader, Notifications, and Launch site nodes from the admin-bar endpoint. [#53096]
- PayPal Payment Buttons: Call a PayPal payment a payment button everywhere, and payment links and buttons where both are meant. The admin page is now PayPal Payment Buttons. [#53667]
- PayPal Payment Buttons: Gray the preview button in the Create new form until the link is created. [#53572]
- PayPal Payment Buttons: List the posts and pages using a payment button on its admin detail view, drafts included, with edit and view links. [#53665]
- PayPal Payment Buttons: Move the connection panel's actions into the menus, drop the unused connect Success step, and show Sandbox under Log out for sandbox accounts. [#53639]
- PayPal Payment Buttons: Show the PayPal logo and a clearer connect message in the block's placeholder before PayPal is connected. [#53689]
- PayPal Payment Buttons: Show the style controls under a saved payment link's details instead of in a Styles tab. [#53638]
- Podcast: Add a toggle to hide the author in the Podcast Episode block. [#53210]
- Podcast: Use the same cards, column width, and spacing as the other Jetpack settings screens. [#53608]
- Premium Analytics: Add a "View in new tab" row action that opens the live post, page or email from the Posts & pages and Emails reports. [#54058]
- Premium Analytics: Add a line or bar chart type control to the WooCommerce report widgets. [#53313]
- Premium Analytics: Add All time to the report date menu, covering everything since the site's stats began. [#53275]
- Premium Analytics: Add a Mark as spam action, with Undo, to the Referrers report. [#53277]
- Premium Analytics: Add an upgrade page with a pricing slider to pick a Stats tier. [#53724]
- Premium Analytics: Add a Settings tab to the dashboard, where site owners can see their plan usage and change the Stats settings, and open it from the "Manage Stats settings" link in Settings › Traffic when Stats v2 is on. [#53357]
- Premium Analytics: Add column headers naming the rows and the metric to the Insights lists, Top tags & categories, Email breakdown and Top viewed posts. [#53698]
- Premium Analytics: Add likes, comments and an all-time traffic table to the author detail page, and count an author's views even when they rank below the top 20 authors. [#53292]
- Premium Analytics: Add video thumbnails to the VideoPress widget, and link the Videos report thumbnails to the video detail page. [#53011]
- Premium Analytics: Always offer adding and removing widgets on the dashboard. [#53646]
- Premium Analytics: Cap the cards on report pages at a centered 1440px column on wide screens, so each row's label and numbers stay close enough to read together. [#53139]
- Premium Analytics: Compare the dashboard with the previous period by default. [#53273]
- Premium Analytics: Draw negative values below zero in ranked bar charts, show the right direction of change when the previous value was negative, and size list bars to the current period when comparing. [#54251]
- Premium Analytics: Draw tabbed metric charts in the admin color, with the metric paired in the Traffic summary in a darker shade, instead of a different color per metric. [#53453]
- Premium Analytics: Draw the previous period in the Traffic summary only when it is switched on from the chart legend. [#54249]
- Premium Analytics: Draw today's WordAds bucket as not yet counted for Ads Served and Revenue, as for CPM, and say so in the tooltip. [#53229]
- Premium Analytics: Draw visitors inside the views bar in the Traffic summary's bar chart, as Jetpack Stats v1 does. [#53836]
- Premium Analytics: Explain what Tags & categories shows when the plan locks it. [#53641]
- Premium Analytics: Hide Stats CSV exports on plans that do not include them, and lock a post's all-time traffic on free plans. [#53766]
- Premium Analytics: Introduce the WooCommerce tab in the Stats onboarding for store owners. [#53660]
- Premium Analytics: Keep the reports and post stats pages opened from the Traffic tab within the plan's dates. [#53767]
- Premium Analytics: Label WooCommerce visitor counts as Store visitors, so they aren't confused with Jetpack Stats visitors. [#53345]
- Premium Analytics: Let free WordPress.com sites resize the Traffic views chart with Customize. [#53963]
- Premium Analytics: Let shop managers open the dashboard to read the store reports. [#53290]
- Premium Analytics: Let Store performance pick its metrics in the widget header. [#53586]
- Premium Analytics: Let Store performance switch between a line and a bar chart in the widget header. [#54018]
- Premium Analytics: Lighten heatmap colors in cards such as Posting activity and Views over years, while keeping low values distinct from empty cells. [#53450]
- Premium Analytics: Limit the Traffic tab's dates and chart grouping to what the site's plan includes, such as the last 7 days on a free plan. [#53695]
- Premium Analytics: Link author names in Popular authors and the Authors report to the author's page. [#53455]
- Premium Analytics: Link each Top performing products and bookings row to its product. [#54017]
- Premium Analytics: Link locked Stats features to WordPress.com support pages in the user's language. [#53643]
- Premium Analytics: Make the days in Monthly posting activity larger, growing with the card and wrapping the months onto two rows in the default layout. [#53341]
- Premium Analytics: Mark the Comments Subscribers and File downloads report links as opening in a new tab. [#53136]
- Premium Analytics: Move a Top tags & categories tile a reader placed on a customized Insights layout to their Traffic layout, once. [#53381]
- Premium Analytics: Move the Top tags & categories widget to the Traffic tab, where it and its report follow the date picker. [#53299]
- Premium Analytics: Move the Traffic summary's grouping control (by days, weeks or months) into the chart itself, which remembers your choice. [#53140]
- Premium Analytics: Name each metric's comparison period in line and bar chart legends, such as "Views (Prev. 30 days)". [#53457]
- Premium Analytics: Name the rows and what the values count above the Traffic tab lists, following the selected view and each drill-down level. [#53697]
- Premium Analytics: Name the selected chart interval in the dashboard header instead of showing a bar chart icon. [#54016]
- Premium Analytics: Offer "Mark as spam" from the Top referrers widget rows, as the Referrers report does. [#54190]
- Premium Analytics: Offer a Create post action in empty Traffic and Popular post widgets when the site has no published posts. [#53414]
- Premium Analytics: Offer a paid Stats plan to free sites 30 days after their first visit. [#53647]
- Premium Analytics: Offer a referrer's site from a "View in new tab" action beside its name in the Top referrers widget, instead of linking the whole row out. [#54163]
- Premium Analytics: Offer a URL builder when the selected UTM report has no visits. [#53458]
- Premium Analytics: Offer a yearly interval in the Traffic summary on ranges of three years or longer, and label a first or last month or year that the range cuts by its days. [#53965]
- Premium Analytics: Offer daily intervals on long date ranges in the Traffic summary line chart. [#53966]
- Premium Analytics: Offer switching the dashboard off only while the site still has a classic Stats page to return to. [#53792]
- Premium Analytics: Offer the sales, orders and visitors over time widgets in the WooCommerce tab's inserter. [#53720]
- Premium Analytics: Offer the UTM Build URL dialog in the Top UTM card footer and on the UTM report page, so sites with UTM visits can open it too. [#54135]
- Premium Analytics: Open on the last 7 days, or on the range you last picked in Stats, and remember a range you apply. [#53276]
- Premium Analytics: Open the dashboard from the admin bar Stats links when it is enabled. [#52905]
- Premium Analytics: Open the dashboard on the WooCommerce tab when WooCommerce is active. [#53432]
- Premium Analytics: Open the live post, page or email in a new tab from its row in a Stats widget, beside the title that opens its stats. [#53996]
- Premium Analytics: Play the video on its stats report. [#54291]
- Premium Analytics: Rearrange the WooCommerce tab's default layout, which no longer includes the sales, orders and visitors over time widgets. [#53654]
- Premium Analytics: Remember your Compare choice, including No comparison, the next time you open Stats. [#53591]
- Premium Analytics: Remove the region toggle from Store visitors by location, which now lists countries worldwide. [#53653]
- Premium Analytics: Rename the Store tab to WooCommerce, including its URL. [#53157]
- Premium Analytics: Rename the Videos, Clicks, Authors and Locations report CSV headers to match the table columns. [#53271]
- Premium Analytics: Reports: fold the Archives tab like the other drilldown reports, with a chevron on each archive type and every row at one weight. [#53731]
- Premium Analytics: Say that nothing is recorded yet in eight empty Traffic widgets when the site has no views at all, and in Top tags & categories when no post is published, instead of the text about the selected period. [#53542]
- Premium Analytics: Say when the site has no subscribers yet in the empty Subscriber summary widget, with a Learn more link. [#53541]
- Premium Analytics: Show a notice when the site nears or passes its plan's monthly views limit. [#53401]
- Premium Analytics: Show an upload link in Top videos when the site has no VideoPress videos. [#53469]
- Premium Analytics: Show chart tooltips with dark text on a light background. [#53184]
- Premium Analytics: Show every row on Stats report pages on one page, instead of splitting them into pages of 10. [#53964]
- Premium Analytics: Show exact figures in single-figure Stats widgets, shortening them only where they would be clipped. [#54337]
- Premium Analytics: Show highlight metric notes in a styled tooltip that also opens on keyboard focus. [#54011]
- Premium Analytics: Show hours watched and retention rate on the Videos report, and name the Videos, Clicks, Authors and Locations columns as in Stats. [#53205]
- Premium Analytics: Show one upgrade prompt in place of Insights, and of Traffic below the chart, on free WordPress.com sites. [#53709]
- Premium Analytics: Show paid Stats features as locked, with an upgrade link, on plans that do not include them. [#53584]
- Premium Analytics: Show plan usage on the Settings tab in a taller, brand-colored meter. [#53706]
- Premium Analytics: Show the Bookings metric of Store performance only on stores running WooCommerce Bookings. [#53599]
- Premium Analytics: Show the chart groupings the site's plan locks in the chart interval menu, with an upgrade link. [#53769]
- Premium Analytics: Show the date once in chart tooltips, read each row as value then metric, and list the comparison period in a second column. [#53147]
- Premium Analytics: Show the empty-cell color at the start of heatmap legends such as Posting activity. [#53338]
- Premium Analytics: Show the Jetpack footer at the bottom of every Stats page, like other Jetpack screens. [#53969]
- Premium Analytics: Show the notice about a failed refresh at the top of the section, instead of inside the sticky header. [#54139]
- Premium Analytics: Show the Personal plan's monthly price in the upgrade prompt that replaces a free WordPress.com site's Insights and Traffic sections. [#54136]
- Premium Analytics: Show the same search icon in every widget empty state, including the post, email, video and author pages, and reword the empty text of several widgets and the Ads earnings history. [#53520]
- Premium Analytics: Show the selected section tab in the design system colors instead of the admin theme color. [#54384]
- Premium Analytics: Show the Stats plan choice on a site that is not connected yet, and connect the site from it. [#53941]
- Premium Analytics: Show the Top performing products rows before their thumbnails load. [#53589]
- Premium Analytics: Show the widgets' View all link and CSV download in the card footer. [#53881]
- Premium Analytics: Show the WooCommerce tab on sites running WooCommerce. [#53588]
- Premium Analytics: Show what the values count above Top pages and Latest emails sent, and the unit in the tooltip of an abbreviated value. [#53696]
- Premium Analytics: Stop the tour from offering period comparison on a free plan, which covers only the last 7 days. [#53832]
- Premium Analytics: Tell store owners on the WooCommerce tab when the store has no orders yet. [#53602]
- Premium Analytics: Thank the reader for their Stats purchase when checkout returns to the dashboard. [#53642]
- Premium Analytics: Upload a first video from the Top videos widget and follow it while it processes. [#53887]
- Premium Analytics: Use a 2px corner radius on chart bars. [#53132]
- Premium Analytics: Use the dashboard's generic empty state in the WooCommerce widgets for a period with no data. [#53426]
- Protect: Add a Protect page for Scan, Firewall, Login protection and Downtime monitoring, with threat details and fixes, scan history, blocked-request stats, uptime and their settings. It's on by default for connected sites, except those that also run the Jetpack Protect plugin, and replaces the Security tab in Jetpack > Settings. The admin bar and Jetpack menu show threat counts that link to it. [#53182]
- Protect: Refuse to save a firewall block list that includes your own IP address. [#54122]
- Related Posts: Expose the "Show related content after posts" on/off toggle in Settings > Reading by default so users can disable the feature, including on Portfolio custom post type pages. [#53567]
- Scan: Stop showing threat alerts in the admin menu, admin bar, and My Jetpack on WordPress.com-hosted (Atomic) sites. [#53983]
- SEO: Add an SEO page under Jetpack that brings search visibility, titles and descriptions, sitemaps, site verification, structured data, and AI crawler settings together in one place. [#51318] [#53549] [#53622] [#53623] [#53670]
- Settings: Match the page header, tabs, and cards of the other Jetpack settings screens. [#53568]
- Sharing: Add a link to configure Like buttons in Jetpack > Settings > Sharing, and on block themes, point the Sharing and Like buttons settings in Jetpack and My Jetpack to Settings > Sharing instead of the Site Editor. [#54303]
- Sharing: Replace the Settings > Sharing screen with a redesigned version. [#54278]
- Sharing Buttons: Add a WordPress button so readers can repost a post on their own site, through WordPress.com or by entering their site's address. [#54248]
- Sharing Buttons: When the block is added to your templates automatically, start it on X, Facebook and Mastodon, and keep a legacy Press This button as the WordPress button. [#54346]
- Sharing Buttons block: List the buttons in the block sidebar, with a button to add more, as core does for the Buttons and Social Icons blocks. [#54359]
- Social: Replace the Overview traffic chart's date range dropdown with a menu button. [#54203]
- Social: Tighten the spacing between wrapped legend rows in the Overview traffic chart. [#53704]
- SSO: When a site requires two-step authentication and your WordPress.com account doesn't have it, the login screen now names your account and links straight to two-step setup. [#52403]
- Stats: Invite sites whose cookie banner Stats cannot read yet to finish the Visitor consent setup in the Stats v2 Settings tab. [#54195]
- Stats: Mark the keyboard-selected bar in stats bar charts with a focus ring that shows on any bar color. [#53830]
- Stats: Show location map tooltips in Premium Analytics and Podcast stats on the same dark surface, and at the same distance from the cursor, as the other chart tooltips. [#53515]
- Stats: Stop counting visitors who have not allowed statistics cookies on sites that run the WP Consent API, and add a Visitor consent card to the Stats v2 Settings tab that helps set it up. [#54187]
- Stats widget: show a skeleton of the widget while it loads, in place of the spinner. [#54257]
- Subscriptions: Add a filter to customize the format of the subscriber count. [#53926]
- VideoPress: Add a Channel Details block to channel sites, with the channel's handle, subscribers, videos, playlists, views and start date. [#53506]
- VideoPress: Add an Episode Navigation block. [#53509]
- VideoPress: Add an introductory video to the first-run welcome modal. [#53208]
- VideoPress: Add a page per playlist on channel sites, with All Playlists cards linking to it and a Video Playlist block option to show the playlist being viewed. [#53504]
- VideoPress: Add a Playlist Details block. [#53508]
- VideoPress: Add a Video Details block, and let the VideoPress Video block play the newest upload. [#53507]
- VideoPress: Add camera recording with selectable filters, animated controls, mirrored preview, and trim-and-cut editing before uploading from the dashboard and VideoPress block. [#54233]
- VideoPress: Add trim and cut editing to the video block toolbar and clarify the editor tool icons. [#53100]
- VideoPress: Let channel blocks show authors a call to action while a channel has no videos or playlists. [#53510]
- VideoPress: Let the Latest Videos Playlist block sort, search, filter by length and paginate, and show view counts. [#53505]
- VideoPress: Let the Video Playlist block show a playlist published on the site, and let the All Playlists block sort by last update and show each playlist's last update and length. [#53657]
- VideoPress: Make the Overview date range picker keyboard-navigable with arrow keys. [#54200]
- VideoPress: Make the Trim & cut editor available in the video dashboard and block editor. [#54053]
- VideoPress: Match the card spacing and top margin of the other Jetpack settings screens. [#53607]
- VideoPress: Open this site's video pages from a Video Playlist in the same tab, and mark the video being viewed. [#53502]

### Bug fixes
- Account Protection: Update the module description to reflect what the feature does. [#53987]
- Activity Log: Show an empty date picker on the free plan, instead of a date range it does not apply. [#53982]
- Admin Bar: Fix a fatal error in the admin bar endpoint when a plugin adds a menu page outside the admin_menu hook. [#53989]
- Admin menu: Make the top-level Jetpack menu link open My Jetpack instead of Akismet Anti-spam. [#53943]
- Admin pages: Keep administrators signed in on the Settings and Modules pages when another plugin's REST authentication filter returns an empty value such as null or false. [#53849]
- AI Assistant: Keep the Excerpt field in the post editor when the AI excerpt panel cannot be loaded. [#53050]
- Backup: Keep the dashboard available after a Jetpack Pro plan expires. [#54108]
- Backup: Show a finished backup in the list without a page reload, even when WordPress.com is slow to list it, and add a "Backup complete" notice that stays until it is dismissed. [#53999]
- Backup: Show that Backup is unavailable in Offline Mode instead of the dashboard, so a local copy of a site can't act on the live site's backups. [#54070]
- Backup: Stop the Get VaultPress Backup button from staying busy when setup fails. [#53069]
- Backup: Underline the "Get in touch with us", "Learn more" and "Modify" links, so they stand out from the sentence around them without relying on color. [#54290]
- Blogroll block: Stop asking to save Blogroll Recommendations when nothing in the block changed. [#53938]
- Brute Force Protection: Fix correct logins being rejected after the math challenge, and keep the username and login destination when the password must be entered again. [#50681]
- Brute Force Protection: Let new users set their password from a blocked IP, and stop sending recovery emails to accounts that have not set one yet. [#53323]
- Carousel: Remove the hidden "Loading Comments..." text from pages when the carousel comments area is turned off. [#53084]
- Charts: Announce line, area and bar charts correctly to screen readers. [#53202]
- CLI: Make `wp jetpack protect allow` read the current IP allow list, so adding an IP no longer replaces the existing entries. [#53315]
- Comments: Only redirect to safe URLs after a comment is posted. [#54411]
- Comments: Show the default avatar instead of a broken image on old comments left with an X (Twitter) login. [#53761]
- Comments API: Hide Fediverse likes, reposts, and quotes from comment lists unless the request asks for a type. [#53915]
- Connection: Explain why connecting the site failed instead of showing a raw or generic error. [#53289]
- Connection: Fix the Safe Mode window in My Jetpack opening empty, with no choices. [#54030]
- Connection: Show connection owner names containing characters like & correctly. [#54197]
- Connection: Translate the Connectors card's text on sites that don't use English. [#53179]
- Cookie Consent: Apply the block's Custom CSS to the banner. [#53931]
- Decode HTML entities in recent post titles on the Overview page. [#53973]
- Email design: Keep the saved design on screen while resetting it to the defaults. [#54306]
- Email Design: stop the screen offering the site's Styles panel, which changed the site's design rather than the email's. [#54169]
- External Media: Prevent a fatal error when the copy endpoint receives a malformed media parameter.
- Forms, Newsletter, SEO: Show the details sidebar at full width on medium-sized screens. [#54296]
- Forms: Add labels and usage hints to the embed code and shortcode fields in the "add it to a page" dialog. [#53664]
- Forms: Fix a PHP warning and broken form when a contact form shortcode is nested inside another one. [#53603]
- Forms: Fix error notices shown after deleting or trashing a form, even though it succeeded. [#53164]
- Forms: Fix the class attribute on field wrappers that use the inset label layout. [#54426]
- Forms: Keep brackets in submitted values escaped, so they cannot run shortcodes, on WordPress versions with the new HTML sanitizer. [#53335]
- Gist: Preserve formatting when embedding a GitHub Gist URL on its own line in post content. [#54094]
- Google Photos: Show a reconnect prompt when the Google connection is rejected, explain when the Google account has no Google Photos set up, and start a new picker session when the saved one no longer exists. [#53303]
- Hide the WordPress Agent and its notice on WordPress.com sites that no longer have a plan granting Big Sky. [#54005]
- Jetpack AI: Show the Jetpack AI box on My Jetpack as turned off, with its switch locked, when the host or custom code has turned AI off. [#53573]
- Keep hidden Jetpack menu items out of the remote dashboard menu. [#54220]
- Likes: In the likes popover, link a liker who has no Gravatar profile to their site instead of a Gravatar page that does not exist. [#54386]
- Likes: Keep Like buttons on custom post types on new sites until you choose where buttons appear. [#53278]
- Map block: Preserve saved locations when opening or resizing the editor and prevent stale address lookups from overwriting newer edits. Center maps after marker changes, keep deleted markers removed, and show address lookup failures. [#53389]
- Modules: Fix a fatal error on the Modules screen when the tag filter in the address is not plain text. [#53848]
- Modules: Fix a fatal error when the module information link in the address is not plain text. [#53998]
- Monitor: Show each user their own downtime email setting instead of the one another admin saved last. [#53384]
- My Jetpack, Newsletter, Settings: Fix "Something went wrong!" on WordPress 7.1 when the site data request fails. [#54396]
- My Jetpack: Bring the first Features results into view after changing the filter or search while scrolled down. [#54201]
- My Jetpack: Fetch a new speed score when the saved one is incomplete, instead of showing an empty score. [#53918]
- My Jetpack: Fix a fatal error when activating Jetpack beside an older standalone Jetpack plugin. [#54012]
- My Jetpack: Hide other plugins' notices while the setup screen is open, and stop the full-screen layout breaking when another plugin adds an admin body class first. [#52765]
- My Jetpack: Hide the legacy Custom Content Types module from Features. [#53402]
- My Jetpack: Keep the Help tab's cards inside their column on narrow screens. [#53847]
- My Jetpack: Let administrators who can manage modules but not plugins switch modules on and off in bulk from the Features list. [#54033]
- My Jetpack: Make the connection screen's Connect button and footer links reachable on shorter screens. [#53402]
- My Jetpack: Measure the home page's speed score when WordPress lives in a subdirectory. [#54347]
- My Jetpack: On WordPress.com, show Personal and Premium sites the vulnerability report and the Scan upgrade on the Protect card, since their plans don't include Scan. [#54071]
- My Jetpack: Retry loading the Features list after a rate-limited or unreadable response, and say the list is incomplete when it cannot be loaded. [#53988]
- My Jetpack: Return to the tab you came from with the back link on product upgrade screens. [#54101]
- My Jetpack: Show the correct product status and use the active plugin copy when turning products on or off with both stable and Beta or development copies installed. [#53994]
- My Jetpack: Show the firewall as on in the Protect card whenever it is running, matching the Protect page. [#54055]
- My Jetpack: Show the highest-priority notice first when several are set at once. [#53400]
- My Jetpack: Stop offering retired Security and Growth plans while preserving existing subscriptions. [#53854]
- My Jetpack: Stop showing an empty account avatar on the Overview connection card when nothing in use needs a user connection. [#53247]
- Newsletter: Allow comping subscribers who don't have a WordPress.com account. [#53379]
- Newsletter: Always use the logged-out version of a post when the ActivityPub plugin shares it to the Fediverse. [#53490]
- Newsletter: Ask before leaving the settings page while a section has unsaved changes. [#53902]
- Newsletter: Ask before switching dashboard tabs with unsaved settings changes. [#54093]
- Newsletter: Avoid a fatal error when an older copy of the Newsletter package is loaded during an update. [#53256]
- Newsletter: Correct the email design Styles panel descriptions to match which parts of the email each control actually changes. [#53677]
- Newsletter: Detect paid newsletter plans by their tier type as well as the mailing list setting. [#53188]
- Newsletter: Focus “Not now” first in the paid subscription setup dialog, so pressing Enter no longer leaves the editor. [#54410]
- Newsletter: Keep the email preview's device highlight on the selected device when the window is resized. [#53900]
- Newsletter: Keep the email preview at a width the device selector still offers when the editor window narrows. [#53805]
- Newsletter: Label the top of the subscribers chart in the dashboard widget, so the line never runs past the last label. [#53899]
- Newsletter: Let paid posts target a single tier or all paid subscribers, with subscriber counts for each. [#53751]
- Newsletter: Preview the post you came from when opening Email Design from a post's email preview. [#53690]
- Newsletter: Reject unknown post audience values sent through the REST API instead of publishing the post to everyone. [#54131]
- Newsletter: Remember the chosen number of subscribers per page on the Subscribers screen. [#53903]
- Newsletter: Send test emails even when emails are turned off for a post. [#53956]
- Newsletter: Show every active comped plan in the Subscribers list, including comps held alongside a paid plan, and leave out expired plans. [#53901]
- Newsletter: Stop showing two "Please connect your user account" errors in the post editor to users who haven't connected their own WordPress.com account. [#54083]
- Only show published posts in the Overview's Recent posts card. [#53974]
- PayPal Payment Buttons: Collect the shipping address without a shipping fee, from a new "Shipping address" toggle. Tax or shipping from PayPal settings now shows an error until the address is on. [#53500]
- PayPal Payment Buttons: Keep the fields of a payment link that the block does not edit when the block is saved. [#53776]
- PayPal Payment Buttons: Save a payment button with unpriced variants again. [#54265]
- PayPal Payment Buttons: Stop telling editors and authors that PayPal is disconnected when they simply do not manage the connection, and stop offering them a reconnect flow they cannot complete. [#53793]
- Paywall block: Show Paid subscribers as unavailable in the toolbar, with a link to set up payments, matching the Content access panel. [#53856]
- Podcast: Give the downloads by location map an accessible name for screen readers. [#53516]
- Podcast: Keep a newly picked category, explicit setting or cover image on screen while it saves, instead of showing the old one until the save finishes. [#53911]
- Podcast: Recognize Pro subscriptions and replace retired Growth purchase offers with an available plan. [#53854]
- Podcast: Translate the dashboard's interface strings. [#53042]
- Post by Email: Forget a user's saved address when they disconnect from WordPress.com, so reconnecting with a different account no longer shows the old one. [#53440]
- Post List: Update the module description to reflect what the feature does. [#52921]
- Premium Analytics: Compare each week, month or year in the Traffic summary and the WooCommerce tab's charts with the one covering the same days in the comparison period, instead of the one in the same position. [#53965]
- Premium Analytics: Compare Last 30 days and custom ranges starting mid-month with the same number of days right before them. [#53272]
- Premium Analytics: Delay order analytics sync until the store's analytics full sync starts. [#53282]
- Premium Analytics: Draw attention to the date control when a click on the Traffic summary chart sets the period. [#53142]
- Premium Analytics: Drop the URL column from the comment authors CSV, since its links only worked on the site and could expose guest commenters' email addresses. [#53138]
- Premium Analytics: Fix chart tooltips wrapping into a narrow column on WordPress.com, and metric tab text showing through a tooltip. [#53135]
- Premium Analytics: Fix hourly Traffic chart times that were an hour off on daylight saving days. [#54015]
- Premium Analytics: Fix post, video and author stats pages that could crash with "Something went wrong" right after opening. [#53834]
- Premium Analytics: Fix Returns in the WooCommerce reports for a full refund after a partial refund, and for refunds of orders that were never paid. [#53159]
- Premium Analytics: Fix the center total of donut and semi-circle charts showing through the chart tooltip. [#53449]
- Premium Analytics: Fix value axis labels piling up at the left edge of a summary bar chart resized to one row. [#53203]
- Premium Analytics: Follow the WooCommerce Analytics date type setting in store reports instead of always using the order creation date. [#53347]
- Premium Analytics: Give map, leaderboard and conversion funnel charts an accessible name and role for screen readers. [#53516]
- Premium Analytics: Hide redundant labels from single-metric widgets whose titles already identify the metric. [#53719]
- Premium Analytics: Hide Stats v2 from users who cannot connect the site until it is connected, as the Stats menu does, and send them to the Dashboard if they reload the page. [#54103]
- Premium Analytics: Keep a deep link's day interval and date label when its ISO offsets were pasted with an unencoded plus, which the querystring reads as a space. [#53580]
- Premium Analytics: Keep conversion funnel bars and empty-state messages visible in one-row widgets. [#53554]
- Premium Analytics: Keep long figures in the metric cards above the charts from being cut off, spread the cards evenly over their rows, and show full figures when the cards collapse into a dropdown. [#53708]
- Premium Analytics: Label a partial first or last week on the Traffic, Subscribers, and ads charts with the selected range's own start or end date. [#53137]
- Premium Analytics: Leave hidden series out of a line chart's tooltip when you move through the chart with the arrow keys. [#53910]
- Premium Analytics: Leave the plan usage card out of the Settings tab when the plan has no view limit, as on WordPress.com, instead of saying usage isn't available. [#54258]
- Premium Analytics: Let one-row summary charts, such as the default Store performance tile, show their tooltip by drawing them as sparklines without axes. [#53206]
- Premium Analytics: Line up the column header above leaderboard rows with the row text. [#54193]
- Premium Analytics: Line up the values and the change badges in their own columns in the Stats list widgets when a comparison is on. [#54162]
- Premium Analytics: Load the author page on sites that block the WordPress users endpoint. [#53473]
- Premium Analytics: Make donut and semi-circle chart widgets such as Devices reachable by keyboard, and name them for screen readers. [#53274]
- Premium Analytics: Make low values in heatmaps such as Posting activity easier to tell apart from empty cells, and show zero counts as empty. [#53085]
- Premium Analytics: Make widget titles, descriptions, help notes and settings labels translatable. [#53850]
- Premium Analytics: Match the Jetpack logo position and header height on Stats pages to the other Jetpack pages. [#54021]
- Premium Analytics: Move between conversion funnel steps with the arrow keys, show each step's tooltip as soon as it takes keyboard focus, have screen readers read that tooltip, and label the tooltip's rate "Conversion rate". [#53637]
- Premium Analytics: Name each widget chart after its widget, so screen readers can tell the charts on a dashboard apart. [#53333]
- Premium Analytics: Pair each week with its matching week in a year-ago weekly comparison, and show the days each week covers in the Traffic and ads chart tooltips. [#53207]
- Premium Analytics: Recognize the Stats views included in Jetpack Pro on the upgrade page. [#54108]
- Premium Analytics: Reports: show the Referrers, Clicks, Authors and UTM tables at one weight on every row, so the chevron alone marks a row that expands. [#53306]
- Premium Analytics: Resend order history once on stores that synced it through the WooCommerce Analytics plugin, so product, tax and coupon reports include past orders. [#53728]
- Premium Analytics: Scroll the Jetpack footer with the page, instead of keeping it pinned to the bottom of the screen. [#54206]
- Premium Analytics: Set wrapped chart legend rows closer together, and space legend items the same way in every chart. [#53703]
- Premium Analytics: Show a focus ring on conversion funnel steps when you move to them with the keyboard. [#53522]
- Premium Analytics: Show a video watched for a few minutes as "< 0.1" hours, not 0.0, on the Videos report and video detail page. [#53269]
- Premium Analytics: Show no value, rather than 0 with a -100% change, for store averages and conversion rate over a period with no orders or sessions. [#53707]
- Premium Analytics: Show store money with the store's number of decimals setting, as WooCommerce Analytics does. [#54141]
- Premium Analytics: Show store revenue and other money values in the store's currency instead of always US dollars. [#53350]
- Premium Analytics: Show the author's name in the author page breadcrumb. [#53468]
- Premium Analytics: Show the empty state in the WooCommerce report charts when the period and its comparison have no activity, instead of a flat line at zero. [#53590]
- Premium Analytics: Show the new Stats plan and views limit on the first load after a Jetpack Stats purchase, instead of the old ones for up to five minutes. [#53644]
- Premium Analytics: Show the values for the selected date in chart tooltips when you move through a chart with the arrow keys. [#54132]
- Premium Analytics: Stop showing zeros in the WooCommerce tab for a few minutes after a store's first sync finishes. [#53649]
- Premium Analytics: Stop the WooCommerce tab from reporting a sync error for stores whose data already finished syncing. [#53650]
- Protect: Send WordPress.com-hosted sites to WordPress.com to manage Scan, and hide the server credentials link there. [#54270]
- Protect: Update the menu badge and the "Threats found" admin bar notice as soon as threats are fixed, ignored, or deleted. [#54253]
- REST API: Limit the response data kept in memory when resolving redirects. [#54418]
- Scan: Stop toolbar status requests and sidebar Scan and Rewind cache refreshes while the site is in offline mode. [#53410]
- Search: Activate free Search in place from "Start for free" instead of falling back to the $0 checkout. [#53397]
- Search: Avoid requesting the Search plan in offline mode. [#53241]
- Search: Open the Instant Search filters panel below the results header on small screens, so the Filters toggle stays visible. [#53474]
- Search: Show the fallback starting price per month, billed yearly, instead of $100 a month on the Search upgrade page when prices cannot be loaded. [#54024]
- SEO: Generate alt text for newly inserted images when "Auto-generate metadata" is on, even if "Image alt text" was unticked earlier. [#53895]
- SEO Tools: Fix the homepage and archive pages being hidden from search engines when their newest post is. [#53575]
- Settings: Return the Akismet key only to users who can manage options. [#54417]
- Settings: Show the classic Modules list when the REST API rejects authentication. [#53406]
- Sharing: Improve how the Mastodon button handles the server address readers enter. [#54349]
- Sharing: Include the post image in the Pinterest button on AMP pages, so Pinterest no longer asks visitors to upload one. [#53574]
- Sharing: Keep backslashes in the sharing label when changing sharing settings from WordPress.com or the Jetpack dashboard. [#53278]
- Sharing: Offer a single X button when adding sharing services. Sites that already use the older X (Twitter) button keep it. [#54360]
- Sharing: Stop Settings > Sharing from resetting sharing links to open in the same window. [#53099]
- Sharing Buttons block: Avoid duplicate ids when the block appears more than once on a page. [#53837]
- Sharing Buttons block: Keep the buttons as close together on the site as in the editor, instead of spacing them with the theme's default block gap. [#54362]
- Sharing Buttons block: Show a preview of each service when hovering it in the block inserter. [#54370]
- Shortcodes: Add a title to YouTube embed iframes so screen readers can announce them. [#54267]
- Shortcodes: Recognize YouTube live links so livestreams embed and show a thumbnail, including private and unlisted streams. [#53564]
- Show a dash instead of 0% for a post's open and click rates until it has recorded sends. [#53975]
- Site Accelerator: Fix some images hosted on other sites failing to load when their file name ends in a size like -600x400. [#54204]
- Sitemaps: Fix one URL from the other URLs filter being skipped after every 50. [#53626]
- Slideshow and Story blocks: Keep every file when uploading several at once with client-side media processing enabled. Slideshow and Tiled Gallery blocks: Hide the upload button from users who cannot upload. [#54127]
- Slideshow block: Keep slides exposed as list items to screen readers, fixing an accessibility audit error. [#53597]
- Social: Fix low-contrast placeholder chips in the share message help text and the available placeholders list. [#53615]
- Social: Focus Cancel first in the Delete confirmation for a scheduled share, so pressing Enter no longer deletes it. [#54408]
- Social: Respect the connections chosen for sharing when a post is published through the API. [#54260]
- Stats: Fix the Stats v2 Settings link for switching Stats off on WordPress.com Personal and Premium sites, which led back to Stats. [#54196]
- Stats: Show country names instead of country codes in the WooCommerce Store visitors by location widget and its CSV export. [#54107]
- Stats: Show view counts in the Pages list, and any list with more than 100 posts, instead of leaving them blank. [#53045]
- Stop showing upgrade suggestions to Jetpack Pro sites on the classic Stats page. [#54413]
- Subscriptions: Give the subscribe pop-up the site's page background from Global Styles so its text stays readable on dark styles. [#54091]
- Subscriptions: Hide the subscribe modal, overlay, and floating button from readers awaiting subscription confirmation. [#54090]
- Subscriptions: Make the subscribe pop-up a labelled dialog that takes keyboard focus and keeps Tab inside it until it closes. [#53906]
- Subscriptions: Treat readers who follow a WordPress.com site in the Reader as subscribed in the Subscriptions widget, instead of showing them the subscribe form. [#53855]
- Tiled Gallery: Keep every image when uploading several at once with client-side media processing enabled. [#53339]
- VideoPress: Attach newly uploaded videos to the post or page being edited. [#54044]
- VideoPress: Fix incorrect video statistics on sites configured to use HTML query separators. [#54262]
- VideoPress: Fix local video uploads reporting an error instead of inserting the Video block. [#54143]
- VideoPress: Fix the All Playlists block showing its empty state on WordPress.com sites that have playlists. [#54065]
- VideoPress: Keep the editing preview on retained footage when playback reaches a trim or trailing cut. [#53219]
- VideoPress: Keep the playhead in place when adjusting trim handles. [#54045]
- VideoPress: Only open a channel video page for a video uploaded to this site. [#53501]
- VideoPress: Prevent new uploads from reusing video attachment IDs after a site restore. [#53791]
- VideoPress: Prevent timeline handles from jumping after releasing a drag outside the timeline. [#54049]
- VideoPress: Remove legacy Flash player support so videos using the `flashonly` shortcode option display again. [#53259]
- VideoPress: Scroll the timeline while dragging cuts beyond the visible area. [#53218]
- VideoPress: Show an error and stop the Get VideoPress button from staying busy when checkout cannot start. [#53069]
- VideoPress: Show failed conversions with delete and re-upload guidance, and retry locked resumable uploads. [#53614]
- VideoPress: Show Video Playlist and Latest Videos Playlist blocks in newsletter emails as the first video plus a grid of thumbnails linking to the post. [#54261]
- VideoPress: Start new cuts at the playhead, or end there when it is at the end of the video, and keep a gap from existing cuts. [#53216]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Abilities: Report whether a filter or the host forces a module on or off in the modules list. [#53257]
- Account Protection: Update the breached password notice so it no longer says the feature was activated automatically. [#52993]
- Admin bar: Return the WordPress.com free domain upsell chip from the site admin-bar endpoint so the omnibar renders it. [#51815]
- AI: Share the group card and toolbar between the MCP Read and Write views. [#53862]
- API: Prevent errors when handling malformed data. [#54245]
- Blogroll Block: Prevent PHP warning when config is incomplete. [#53561]
- Carousel: Guard against malformed data. [#54246]
- CI: Enable autotagger, autorelease, and SVN autopublish. [#53797]
- Comments: Stop loading the subscribe modal on Atomic sites that use the new comment form, which never opens it. [#53680]
- Connection: Use one wording across the Jetpack settings page, My Jetpack and the Connectors screen for the consent notice shown before connecting, for Offline Mode, and for the ownership lock. [#54034]
- Google Photos: Remove dead code. [#54046]
- Jetpack AI: Give the AI Hub's Claude links on self-hosted sites their own redirects, so their destination can change without a plugin update. [#53764]
- Jetpack Search: Remove the AI Agent Access setting and stop registering and syncing the `jetpack_ai_agents_enabled` option. [#53734]
- JSON API: Save the brute force protection allow list sent to the site settings endpoint. [#53316]
- Media: Prevent warnings when a large number of shortcodes are registered. [#54171]
- Memberships: Fix clearing the cached paywall checks for a single user. [#54092]
- Monitor: Move the module's logic into the new Monitor package. [#53691]
- Newsletter: add the REST proxy the Newsletter checklist needs to read its task list and complete tasks. [#53168]
- Newsletter: Open the email design screen to proxied Automatticians on Atomic sites, alongside the site sticker. [#54002]
- Newsletter: Record each dashboard widget view once. [#53672]
- Newsletter: Record how creators use the email design screen. [#54167]
- Newsletter: Show the send icon before the Send button label in the test email modal. [#53300]
- Newsletter: update the email editor package to 2.5.0. [#53433]
- Newsletter: update the email editor package to 2.5.1. [#54004]
- Omnibar: Return the Stats chart node from the admin-bar REST endpoint, and the admin bar to every role on the site rather than administrators only. [#53082]
- Prevent PHP errors by limiting direct access to files. [#54244]
- Protect: Make the Protect page module available on WordPress.com sites with Atomic hosting whose plan includes Scan. [#53952]
- Reprint export: Accept public-key signed export requests and update Reprint to 0.11.2. [#53537]
- Scan: Remove the dashboard's unused scan status code. [#53983]
- Settings: Remove the legacy Settings page and its jetpack-settings-wp-build feature flag. [#52667]
- Settings: Stop adding the `origin_site_id` parameter to the Reader link. [#53920]
- Sharing: Prevent PHP warnings when handling malformed data. [#54271]
- Shortcodes, widgets: Use apply_shortcodes() instead of do_shortcode(). [#53543]
- Stats: Add a feature flag that retires the classic Stats page in favor of Stats v2. [#53914]
- Stats: Load the admin bar views chart independently of the Stats page. [#53831]
- Update bundle recommendations in the plugin description for the Jetpack Pro launch. [#53978]
- Update package dependencies. [#53004] [#53032] [#53448] [#53528] [#53675] [#53806] [#53867] [#53869] [#53909] [#53913] [#54001] [#54117] [#54118] [#54382] [#54390]
- Use apply_shortcodes() terminology instead of do_shortcode(). [#53552]
- VideoPress: Remove the legacy VideoPress dashboard. Sites that turned off the modern dashboard no longer get a Jetpack > VideoPress menu. [#53068]

## 16.3.1 - 2026-10-12
### Bug fixes
- Forms: Restore scrolling on the standalone single response page so long responses are no longer cut off. [#53365]

## 16.3 - 2026-10-06
### Major Enhancements
- Dashboard: Remove the legacy At a Glance dashboard and Recommendations assistant. [#52513]

### Enhancements
- Activity Log: Make Activity Log a Jetpack module so it can be turned on and off from My Jetpack, hiding the sidebar entry when off. [#49591]
- Activity Log: Show the connection error notice only when a connection error has been recorded. [#52977]
- Admin Menu: Hide feature menu items from sidebar when features are turned off. [#52156]
- AI: Add a "How it works" guide to the top of the MCP and Connectors tab. [#52524]
- AI: Add ChatGPT and Codex setup instructions to the MCP agent setup page. [#51911]
- AI: Hide the legacy AI panel once a site is eligible to turn on the WordPress Agent, and offer to open or enable the Agent in its place. [#51819]
- AI: Load the "Scheduled tasks" tab only when it is opened, so the AI page loads less code. [#51969]
- AI: Point the Cursor setup instructions on the MCP agent setup page at the WordPress.com plugin on the Cursor Marketplace. [#52375]
- AI: Point the disconnected-site notice at documentation instead of a connect link when the current user cannot connect the site, as on VIP and multisite. [#52536]
- AI: Serve the Jetpack AI page through the standard Jetpack admin frame. [#52411]
- AI: Show one notice explaining why Jetpack AI is unavailable, worded the same on the Overview and AI Features tabs. [#52260]
- AI: Use WordPress Design System colors in the AI admin, assistant, and image generator. [#53022]
- Backup: Show the VaultPress Backup dashboard in wp-admin, instead of linking out to Jetpack Cloud. [#52495] [#52937]
- Charts: Show Stats, Newsletter, Social, Podcast and VideoPress chart tooltips on the dark WordPress design system tooltip surface. [#52850]
- Connection: Show an admin notice and a clearer Site Health result when WordPress.com cannot verify the site's SSL certificate. [#52035]
- Connection: Show every connection error in one notice, each with the account it affects, and link to Site Health when a firewall is blocking WordPress.com. [#51504]
- Daily Writing Prompt: Stop offering the Write editor after a switch to the Block editor. [#52230]
- Donations Form: Replace the "Accept Donations with Stripe" modal with a link to Stripe's donation requirements. [#52313]
- External Media: Update the Pexels logo in the media source menu. [#52890]
- Forms: Make the Delete spam button act on selected responses or the current filter, show how many responses will be deleted, and empty large spam or trash folders in chunks with progress. [#48130]
- Forms: Reopen the dashboard on the last tab used instead of always the default. [#52249]
- Forms: Show or hide a field based on the answer to another field, on WordPress.com Business plans and higher. [#52347] [#52783]
- Likes: Give Comment Likes their own section on Settings > Sharing, and suggest the Like block on block themes even when Comment Likes are on. [#52796]
- Likes: Guide block-theme users from legacy Like buttons to the Like block in Jetpack Settings and My Jetpack. [#52198] [#52205]
- My Jetpack: Answer module switch clicks immediately, and explain what happened when a change fails. [#52494]
- My Jetpack: Show product cards flat, without a drop shadow. [#52988]
- My Jetpack: Show the dashboard in the new rounded admin page frame. [#52446] [#52494] [#52749]
- My Jetpack: Show the Features tab in place of the Products tab, and link the footer's modules links to its list view. [#52346] [#52785]
- My Jetpack: Show the Jetpack menu notification badge when a connection error is detected. [#52332]
- Newsletter: Add a "Freshly Pressed" tab to the Daily Writing Prompt dashboard widget, listing the posts WordPress.com is currently featuring. [#52077]
- Newsletter: Format stats metrics and open/click rates with locale-aware number formatters. [#52817]
- Newsletter: List the enabled pop-up, overlay, and floating button below the footer when editing a template in the Site Editor. [#52818] [#53029]
- Newsletter: Redesign the Jetpack Newsletter sidebar with Email, Newsletter categories, and Audience panels. [#52917]
- Newsletter: Sync the active theme's colors and typography so post emails can match the site's design. [#52651] [#52933]
- Notices: Render Jetpack admin and My Jetpack dashboard notices with the WordPress design system Notice component. [#52015] [#52290]
- Partner Coupons: Move coupon redemption from the legacy dashboard to My Jetpack. [#52514]
- PayPal Payment Buttons: Use PayPal's official logos, unmodified, and match the connect wizard to the design. [#53118]
- Plugins page: Ask for optional feedback when deactivating Jetpack. [#52828]
- Search: Show each of the No Results block's empty-state messages as it will appear to visitors while editing, and tell the messages apart by name when browsing the page structure. [#51530]
- Search: Show the dashboard in the new rounded admin page frame. [#52506]
- Search: Skip the $0 checkout when activating the free Search plan. [#52655]
- Settings: Move the Settings page to its own admin page in the new Jetpack admin frame; existing links redirect there. [#52589] [#52619] [#52664] [#52713] [#52816]
- Settings: Open support links as WordPress.com support docs inside the Help Center on WordPress.com sites. [#52436] [#52560]
- Sharing: Group "Disable CSS and JS" with the sharing button settings, and hide it while sharing buttons are off. [#52727]
- Sharing settings: Give "Show buttons on" a section of its own. [#52407]
- Sharing settings: Keep the sharing buttons configuration available on block themes, alongside the recommendation to use the Sharing Buttons block. [#52407]
- Sharing settings: Show the Sharing and Like buttons sections whichever features are active, each with its own save button. [#52407]
- Stats: Hide WordPress admin notices on the Stats dashboard, and let hosts show or hide the Stats sidebar entry. [#52351]
- Stats: Move the Stats settings to a new Settings tab in the Stats dashboard, and link to it from Jetpack Settings. [#52540]
- Stats: Recognize the standalone Jetpack Stats plugin in My Jetpack, and install it when Stats is activated there. [#51083]
- Tooltips: Keep focus on information icons when their tooltips open, and announce the content to screen readers. [#52736]
- Tooltips: Show a focus ring on information icons after clicking them. [#52736]
- VideoPress: Add a "Learn more" support link to the admin page. [#52111] [#52907]
- VideoPress: Add a "Show player" setting to the playlist blocks; when off, clicking a video opens it on VideoPress. [#52808]
- VideoPress: Add a Latest Videos Playlist block that plays the site's newest VideoPress videos, with the number of videos set in the block settings. [#52665]
- VideoPress: Add an All Playlists block that lists every Video Playlist published on the site as a grid or a list. [#52724]
- VideoPress: Add a setting to render players from one shared player script instead of one frame per video. [#52011] [#52052] [#52244] [#52574]
- VideoPress: Add a setting to turn off sharing for every video on the site. [#52991]
- VideoPress: Add support for editing video details while uploads are in progress. [#53030]
- VideoPress: Add title and description settings to the Video Playlist block. [#52729]
- VideoPress: Give every video its own page for themes that support it, and add a "Show the video being viewed" option to the video block. [#52666]
- VideoPress: Show the Video Playlist block's title as an editable heading above the playlist, with a setting to turn it off. [#52825]
- VideoPress: Show video library thumbnails in a 16:9 aspect ratio. [#52318]
- VideoPress: Use the shared in-page player on sites that return `false` from the `jetpack_videopress_player_use_iframe` filter, instead of one inline script per video. [#52242]
- VideoPress: Warn in the caption manager when a private video's preview may not play. [#53066]
- Zoom Scheduler: Add a block that embeds Zoom Scheduler booking pages, available on all plans. [#50043]

### Bug fixes
- Admin: Hide default WordPress admin notices and load design tokens on Jetpack pages that non-admin users open before the site is connected or while it is in offline mode. [#52622]
- Admin: Hide masthead links when My Jetpack is unavailable. [#52606]
- Admin: Match the Jetpack menu logo's first paint to the active admin color scheme. [#52086] [#52303]
- AI: Avoid an unnecessary request when loading the editor. [#52615]
- AI: Disable feature toggles when custom code forces AI off. [#52595]
- AI: Hide feature links when code turns AI features off, as when the site owner turns them off. [#52967]
- AI: Show the "Learn more" link when SEO settings are unavailable. [#52593]
- AI: Turn off AI SEO and Search AI Answers when the `jetpack_ai_enabled` filter returns false. [#52748]
- AI blocks: Show a consistent placeholder in the editor when Jetpack AI is turned off. [#51971]
- Blocks: Align the premium block upgrade banner with its text on narrow screens. [#52823]
- Blocks: Show the selected style in the Calendly and Eventbrite style pickers. [#52843]
- Blocks: Show upgrade nudges for paid blocks and SEO settings in the editor's brand colors instead of pink. [#52974]
- Calendly: Make the block preview interactive in the editor once the block is selected. [#52914]
- Charts: Fix keyboard focus and tooltip selection. [#50140] [#52234] [#52284]
- Charts: Fix unreadable axis labels in high-contrast (forced colors) mode. [#52268]
- Charts: Stop the first and last dates on a chart's horizontal axis from being cut off. [#52112]
- Comments API: Return the real total in `found` when a post's comments are filtered by type or date, instead of -1. [#52959]
- Connection: Fix a stale connection error notice that could persist on healthy sites. [#52264]
- Connection: Hide connection error notices from users who cannot fix the connection. [#52049]
- Connection: Let users without admin access reconnect their own broken account from the connection error notice. [#52718]
- Connection: Limit the data returned by the site data endpoint.
- Connection: Reconnect only the owner's account instead of disconnecting every user, and clear the broken-connection notice on the first attempt. [#52851]
- Connection: Report a broken connection on My Jetpack's connection card instead of claiming everything looks good. [#52130]
- Connection: Show a connection break only its owner can repair as a warning to other users, not an error. [#52130]
- Connection: Stop Site Health from reporting false connection failures, and stop prompting a reconnect when the WordPress.com connection test is inconclusive. [#52916]
- Connection: Stop users who cannot set up the site connection from becoming the connection owner when the owner's connection is missing. [#52880]
- Content Guidelines: Fix the AI button alignment and the loading shimmer after recent Gutenberg changes. [#52764]
- Copy Post: Fix footnotes containing links being lost when duplicating a post. [#52878]
- CRM: Keep the site owner on My Jetpack after activating Jetpack CRM, instead of sending them to CRM's full-screen setup wizard. [#52654]
- Dashboards: Show Jetpack in-dashboard messages on the modernized product dashboards again. [#52641]
- Dashboards: Stop the frame from flashing while loading and when switching admin pages. [#52235]
- Donations: Fix the donate button rendering as a cross shape on themes that apply block-level styles to `.wp-block-button__link`. [#52623]
- Editor: Stop offering to activate the legacy Likes and Sharing buttons modules on block themes, where the corresponding blocks should be added to a template instead. [#52182]
- External Media: Fix the width of the Select Media button in narrow block placeholders, such as the Media & Text block. [#52631]
- External Media: Improve validation of imported media URLs.
- External Media: Make the featured image picker fill the sidebar width. [#52888]
- Firewall: Avoid a fatal error for visitors on the IP block list when the firewall runs before WordPress. [#52682]
- Firewall: Fix blank Jetpack admin pages when the standalone mode bootstrap loads from an older copy of the plugin. [#52539]
- Fix Jetpack admin pages and Jetpack blocks in the editor failing to load on WordPress.com-hosted sites. [#52362]
- Footer: Hide the "Products" and "Help" links when My Jetpack is unavailable. [#52557]
- Forms: Cap the rating scale when rendering a form or a response so a malformed value cannot exhaust memory. [#52007]
- Forms: Detect Jetpack CRM installs that use a custom plugin folder or file name. [#52725]
- Forms: Improve sanitization of submitted values and escaping of form attributes.
- Forms: Open the Forms tab when it is requested directly instead of falling back to Responses. [#52249]
- Forms: Prevent extra forms from being created when the block placeholder is clicked more than once. [#52099]
- Forms: Start the Delete permanently and Mark as spam confirmations on Cancel, so pressing Enter no longer permanently deletes a form or marks a response as spam. [#53027]
- Forms: Start the Empty trash and Delete spam confirmations on Cancel and show Delete in red, so pressing Enter no longer permanently deletes every response in that folder. [#52979]
- Goodreads: Fix the block rendering empty on the front end of WordPress.com Simple sites. [#52228]
- Google Fonts: Detect fonts followed by fallback families so selected fonts render on the front end. [#52586]
- Google Fonts: Preserve theme and user font sources and process only needed catalog font faces on the front end. [#52653]
- Google Photos: Show an error with a retry option when the picker cannot be opened, instead of loading indefinitely. [#53076]
- Gravatar Hovercards: Display extra profile details as plain text.
- Heartbeat: Prevent fatal errors when another plugin loads an older Connection package. [#52390]
- Jetpack Manage: Only show the sidebar link to agency accounts. [#52336]
- Likes: Hide the "Loading…" placeholder from the widget itself, so it disappears even when the Likes stylesheet fails to load. [#52154]
- Likes: Let Comment Likes be turned on for a single post in the block editor while Like buttons are off. [#53039]
- Likes: Load like buttons that a late page reflow brings into view, instead of waiting for the reader to scroll. [#52144]
- Mailchimp: Save the chosen audience right away, so the block works without also saving the Writing settings. [#52956]
- Mailchimp: Show progress and explain what is missing when re-checking the connection from the block. [#52891]
- Media API: Improve validation of requested media items.
- Memberships: Improve access checks for tier-restricted content.
- Modules: Report an error instead of success when WP-CLI or the REST API switches a module the host or site administrator has forced on or off. [#52505]
- Modules: Show other plugins' admin notices above the module list instead of inside it. [#52300]
- My Jetpack: Fix overlapping and misaligned stats on the Protect card. [#52988]
- My Jetpack: Fix the page failing to load for users who can edit posts but have no Jetpack menu, such as editors on unconnected sites. [#52614]
- My Jetpack: Offer to activate Search, rather than to buy a plan, when the site already owns it and the module is switched off. [#52008]
- My Jetpack: Point users who cannot connect the site at an administrator, instead of an onboarding screen they cannot complete. [#52614]
- My Jetpack: Restore the link from the stats card heading and chart to the Stats page. [#52121]
- My Jetpack: Show switches instead of purchase links for owned products whose modules are turned off. [#52937]
- My Jetpack: Stretch the tab content background to the full height of the page. [#52633]
- Newsletter: Fix the "Send a test email" modal stacking its address field above the Send button. [#53049]
- Newsletter: Open settings links on the Settings tab. [#52990]
- Newsletter: Restrict posts to subscribers when a Paywall block is saved outside the block editor. [#52734]
- Newsletter: Show an error with a retry button when subscriber details fail to load. [#53065]
- Newsletter: Show the earliest subscription date for subscribers with both an email and a WordPress.com subscription. [#52576]
- Newsletter: Show the warning when no site owner is connected to WordPress.com. [#52810]
- PayPal Payment Buttons: Spell "PayPal" with its own capitalization in the connect wizard headings and the wordmark's alt text. [#53090]
- Podcast: Draw the daily downloads chart's gridlines at the same days as its labels. [#52588]
- Reader: Show the body of a reposted comment instead of an empty quote. [#51903]
- Search: Fix AI Search errors showing a generic server error instead of the real cause. [#52274]
- Search: Fix a leaked scroll handler in Instant Search that could trigger stray page loads after several searches. [#51913]
- Search: Keep the AI Answers preview hidden when answers are turned off. [#52753]
- Search: Require a paid Search plan to enable and display Site Chat. [#52386]
- Search: Show an upgrade prompt when editing the AI Search block on sites without a paid Search plan. [#52274]
- Search: Show the AI Answer disabled notice when the host turns off AI, and hide the block from the inserter whenever Jetpack AI is off. [#51971]
- Search: Show the connection error at the top of the dashboard on every tab. [#52820]
- Search: Start the experience switch and Restore default confirmations on Cancel, so pressing Enter no longer switches the search experience or deletes a customized template. [#53033]
- Search: Stop offering Search blocks in the Overlay search sidebar's widget inserter, and flag any already there. [#52670]
- Security: Improve handling of request parameters in Infinite Scroll.
- Security: Improve login verification in Account Protection.
- Security: Improve validation of stored block attributes.
- SEO: Fix Sitemap and Canonical URLs status to reflect the active modules. [#52516]
- SEO: Fix the Settings tab failing to load after a page title structure was cleared from WordPress.com. [#52100]
- SEO: Respect excerpt filters in generated `llms.txt` summaries. [#52414]
- Sharing: Open the post template instead of the template list when linking to the Site Editor. [#52203]
- Sharing Buttons block: Use an unpredictable name for share popups, matching the classic sharing buttons. [#52292]
- Simple Payments: Improve permission checks for orders.
- Site Verification: Reject invalid verification codes instead of reporting a successful save. [#52238]
- Slideshow: Render slide captions as plain text.
- Social: Fix publishing failing with a share message database error, which also prevented newsletters and social shares from being sent. [#52910]
- Social: Let a Facebook or Instagram connection with no Page or account saved pick one when reconnecting. [#52963]
- Social: Pre-fill the Bluesky handle field when reconnecting an account. [#52187]
- Social: Show contextual messages on the dashboard again. [#52471]
- Social: Show each number on the traffic chart's value axis once when visit counts are small. [#52588]
- Stats: Draw the My Jetpack stats chart's gridlines only at whole numbers when counts are small. [#52588]
- Stats: Prevent bar charts from flickering between the hovered bar and the keyboard-selected bar. [#52821]
- Stats: Stop showing free-plan paywalls in wp-admin on sites whose plans already include those stats. [#52098]
- Stats: Stop the pricing grid from coming back after choosing "Start for free". [#52599]
- Tooltips: Make information tooltips open from the keyboard and close on Escape. [#52661]
- VideoPress: Ask before deleting videos, and warn before leaving the page while an upload is running. [#52815]
- VideoPress: Fix a just-uploaded video briefly showing up a second time as a local video in the Library. [#52822]
- VideoPress: Fix private video playback on sites using WPML. [#52659]
- VideoPress: Fix selecting thumbnail frames from private videos and prefer browser-compatible video renditions. [#52158]
- VideoPress: Fix upgrades on WordPress.com sites by offering the Business plan. [#52923]
- VideoPress: Keep the dashboard views trend chart's comparison lines distinguishable, including for color-blind viewers. [#52680]
- VideoPress: Keep the video editor footer at the bottom of the page. [#52489]
- VideoPress: Offer an upgrade action in the video block when uploads require a paid plan. [#52983]
- VideoPress: Prevent the empty library prompt from appearing while videos are loading. [#52819]
- VideoPress: Show specific validation messages for chapters entered in video descriptions. [#52488]
- VideoPress: Strengthen authorization for private video playback.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI: Link the AI Answers row to the Search settings page where it is available, and to the docs otherwise. [#52679]
- AI: Show Jetpack's in-dashboard messages on the AI page. [#52812]
- Carousel: Prefetch the Swiper library so the first click on a gallery image does not wait for it. [#50829]
- Carousel: Request the zoom-resolution image only when the visitor zooms. [#50833]
- Carousel: Shorten the slide transition, and disable it entirely under `prefers-reduced-motion`. [#50828]
- Carousel: Stop fetching comments on every slide change; fetch them when the comments panel is opened. [#50831]
- Carousel: Stop serializing empty EXIF values into every gallery image. [#50832]
- Comments: Add a setting to turn blocks in comments on or off, on the Discussion settings page and in Jetpack settings. [#53031]
- Expose the `wpcom_ai_launchpad_no_guidance` site option in the `/sites` endpoint. [#52930]
- Forms: Deprecate the `jetpack_forms_alpha` filter, which no longer selects anything. [#51395]
- Help Center: Return the Help Center entry point in the site's admin bar data for WordPress.com. [#52226]
- Likes: Deprecate the legacy Settings > Sharing methods in `Jetpack_Likes_Settings`. [#52758]
- Map block: Clean up unused attributes and provide fallback for invalid color values. [#52577]
- Map block: Ensure the WordPress.com Mapbox key load tracking event is recorded on Simple sites. [#52122]
- Modules: Honor the `jetpack_feature_policy` filter when detecting forced modules and choosing default modules. [#52587]
- Modules: Keep a module's name and description when no translation entry exists for it. [#52469]
- Newsletter: Add an Overview dashboard for getting started and finding guides, behind a feature flag. [#52119] [#52925]
- Newsletter: Add the email design screen behind a feature flag. [#52055] [#52147] [#52164] [#52283] [#52710] [#52732] [#52771] [#52879] [#52887] [#53109]
- PayPal Payment Buttons: Add "Single button", "Stacked buttons", "QR code" and "Link" formats, with a live editor preview and a new "Styles" tab. [#51656] [#52210] [#52512] [#52668]
- PayPal Payment Buttons: Add a menu to duplicate or delete a link from the existing links list. [#52543]
- PayPal Payment Buttons: Add a menu to switch a saved button to another of the account's payment links. [#52534]
- PayPal Payment Buttons: Add a PayPal account menu to the top of the block settings sidebar. [#52509] [#53091]
- PayPal Payment Buttons: Add API-managed payment buttons behind a feature flag that is not yet enabled. [#52210]
- PayPal Payment Buttons: Add a Product ID field, shipping and handling fees, a discount, and flat-amount tax to payment links. [#52301] [#53092]
- PayPal Payment Buttons: Add payment links that sync with PayPal when the post is saved. [#51656] [#52224] [#52302] [#52329] [#52372] [#52418] [#52463] [#52464] [#52550] [#52553] [#52668] [#52740] [#52744] [#52774] [#53021] [#53054] [#53093]
- PayPal Payment Buttons: Add PayPal account connection to the block settings sidebar, routed through WordPress.com so no API credentials are stored on the site. [#51656] [#52334] [#52873] [#53089] [#53103] [#53113] [#53151] [#53152]
- PayPal Payment Buttons: Add per-option prices, and allow only whole-number prices for currencies that require them. [#51656] [#52743]
- Premium Analytics: Add a Download CSV action to more widgets that saves the full report for the selected dates. [#52969] [#53017] [#53019] [#53079]
- Premium Analytics: Add a map of views by location to the Locations report, with an option to hide it. [#51808]
- Premium Analytics: Add an Ads earnings history report and a fuller Ads chart tooltip. [#52262] [#52323] [#52510]
- Premium Analytics: Add comparison options for the same weekdays of the previous period and the previous year. [#52598]
- Premium Analytics: Add drill-down from a region to its cities in Top locations. [#52911]
- Premium Analytics: Add post thumbnails to the Posts & Pages report, and show opens and clicks beside their rates in Latest emails sent. [#52256] [#52384]
- Premium Analytics: Add the Subscribers tab to the customer preview, and the Ads tab on sites that use WordAds. [#52768] [#52864]
- Premium Analytics: Add the weekly chart interval to year-long date ranges such as Last 12 months. [#52978]
- Premium Analytics: Add video thumbnails to the Videos report, drop "report" from report headings, and label the export button "Download CSV". [#52908] [#52958]
- Premium Analytics: Call the preview the new Stats in its welcome, feedback and switch-off copy. [#52722]
- Premium Analytics: Collect feedback on the new Traffic tab preview and improve the onboarding tour. [#52107] [#52109] [#52140] [#52186] [#52325]
- Premium Analytics: Draw disputed borders on the Locations map as the viewer's country shows them. [#52805]
- Premium Analytics: Expand the Earnings history report with payment status, sponsored content and adjustment earnings, and link the Earnings History widget to it. [#52327] [#52389] [#52420] [#52437]
- Premium Analytics: Fix the Latest comments widget counting pingbacks and trackbacks in its remaining comments count. [#52964]
- Premium Analytics: Fix the post comments count, the most popular time, and unnamed countries showing wrong values when Stats has no data for them. [#52902]
- Premium Analytics: Group the WordAds chart by the selected period, add a line or bar chart toggle, and rename the WordAds widgets. [#52421] [#52483] [#52511]
- Premium Analytics: Improve highlight tile layout, number formatting and card labels. [#52085] [#52177] [#52219] [#52254] [#52258] [#52306]
- Premium Analytics: Improve post detail navigation, and draw attention to the date control when a card or table cell sets the period. [#52255] [#52320] [#52430]
- Premium Analytics: Keep the dialog focus ring from being clipped by the dialog footer. [#52110]
- Premium Analytics: Keep the numbers inside traffic heatmap cells readable on mid-tone colors. [#52968]
- Premium Analytics: Keep the onboarding welcome modal open on a click outside it, so the tour can still be started. [#52095]
- Premium Analytics: Keep the same calendar dates when comparing a range starting on the 1st with the previous year, so "Year to date" in a leap year starts on 1 January rather than 31 December. [#52215]
- Premium Analytics: Keep Top locations on screen while drilling into a country or region. [#53083]
- Premium Analytics: Leave Average CPM empty in the Ads chart for periods with no ads served. [#52690]
- Premium Analytics: Leave the months before a site launched empty in the Subscriber summary chart. [#52523]
- Premium Analytics: Let hosts show or hide the Analytics sidebar entry. [#52351]
- Premium Analytics: Link the Latest subscribers widget and each subscriber in it to the Newsletter subscribers screen. [#52604] [#52848]
- Premium Analytics: Make the Top pages widget download the full report instead of the rows on screen, and add the download to its Archives view. [#52966]
- Premium Analytics: Move "Customize" into the page options menu and hide the date controls while customizing. [#52176] [#52192]
- Premium Analytics: Move the Subscribers date range control onto the Subscriber summary chart, and rework the Subscriber highlights card. [#52310] [#52413] [#52421]
- Premium Analytics: Offer adding and removing widgets on the dashboard. [#52826]
- Premium Analytics: On the post, page and video detail pages, offer every period the dashboard's date picker does, plus a custom range. [#52087]
- Premium Analytics: Open post and video details on All time, return to the previous date range from the breadcrumbs, and rearrange the Email clicks tab to match the design. [#52960]
- Premium Analytics: Open the date menus on the applied option instead of the first one. [#53081]
- Premium Analytics: Refine chart tooltips, legends and series colors. [#52423] [#52527] [#52680] [#52683]
- Premium Analytics: Refine the All-time stats, leaderboard and Year in review cards. [#52253] [#52261] [#52307] [#52308]
- Premium Analytics: Refine the date range and comparison controls in widget headers. [#52500] [#52751]
- Premium Analytics: Refine the Insights post cards and the leaderboard row labels. [#52317] [#52319]
- Premium Analytics: Refresh Stats data automatically every 30 minutes while the tab stays open, except for date ranges that ended before today. [#52898]
- Premium Analytics: Register the Ads tab from the WordAds module and its widgets from the Ads package. [#52455] [#52635]
- Premium Analytics: Replace the daily heatmap on the Insights tab with a Views over years table, and refine heatmap styling and keyboard navigation. [#52217] [#52259] [#52309] [#52364] [#52369]
- Premium Analytics: Replace the post detail heatmap with an "All-time traffic" card, and update the post and video detail pages. [#52118] [#52127] [#52137] [#52174] [#52190]
- Premium Analytics: Return the Stats breadcrumb to the tab a report was opened from. [#52862]
- Premium Analytics: Show 0% rates for unopened emails, and readable link names in an email's Top links list. [#52684] [#52685]
- Premium Analytics: Show calendar heatmap weekday, month and tooltip labels in the site's language. [#52115]
- Premium Analytics: Show every amount on the All-time balance card. [#52700]
- Premium Analytics: Show load errors and missing items on author, post, and video details in a notice, and stop offering Retry when access is denied. [#53086] [#53141]
- Premium Analytics: Show one no-results state in widgets and reports with no data for the selected period. [#52791] [#52792] [#52794] [#52900]
- Premium Analytics: Show payment status badges and an adjustments note in the Earnings History widget. [#52526] [#52565] [#52752]
- Premium Analytics: Show Posting activity's last 12 months as one mini calendar per month. [#52265]
- Premium Analytics: Show report load errors in a notice across the report, without Retry when access is denied. [#53141]
- Premium Analytics: Show the change since 30 days ago in Subscriber highlights, with descriptions for screen readers. [#52741] [#52747]
- Premium Analytics: Show the Email opens and Email clicks tabs for every post. [#52801]
- Premium Analytics: Show the Insights tab beside Traffic while the site is running the Stats preview. [#52525]
- Premium Analytics: Show the traffic chart with the type chosen in the previous Stats, or as bars by default. [#52899]
- Premium Analytics: Show views per visitor and the number of posts published in the Traffic chart tooltip. [#52957]
- Premium Analytics: Show Visitors on the Traffic summary chart alongside Views by default. [#52896]
- Premium Analytics: Show zeros or placeholders in highlight and Insights widgets instead of an empty message. [#52795]
- Premium Analytics: Simplify the date picker, with "Month to date" and "Year to date" periods and a new custom range calendar. [#52088] [#52090] [#52108] [#52116] [#52124]
- Premium Analytics: Start value axes at zero, and draw bars for a value that stays constant. [#52522] [#52588] [#52597] [#52600]
- Premium Analytics: Stop listing an author's post that only appears in the comparison period as 0 (-100%). [#52678]
- Premium Analytics: Sync store analytics whether or not WooCommerce Analytics or order attribution is enabled. [#50851] [#52681]
- Premium Analytics: Title the Ads tab "Ads performance" and reword the WordAds widget tips. [#52714]
- Premium Analytics: Update the default Insights, Ads and Subscribers layouts, and rename Insights to "Site insights". [#52175] [#52216] [#52231] [#52232] [#52253] [#52314]
- Premium Analytics: Use the default chart interval when switching to a different date preset, instead of keeping the previous preset's. [#52897]
- SEO: Return saved site verification codes from the site settings API. [#52089]
- Sharing & Likes: Deprecate the `jetpack_post_likes_*` and `jetpack_post_sharing_*` REST field functions in favor of the `Post_Likes_Switch` and `Post_Sharing_Switch` classes. [#53039]
- Sharing settings: Stop showing Jetpack Social connection errors on the Settings > Sharing screen. [#52658]
- Sites: Expose `is_legacy_gating_site` so clients can tell whether a plan change would move the site off the pre-2026 feature gating. [#52467]
- Sites API: Return the "Require two-step authentication" SSO setting as the `jetpack_sso_require_two_step` site option. [#52570]
- Stats: Load the admin bar chart and Stats link from the Stats Admin package, and deprecate the matching functions in the Stats module. [#52528]
- Tools: Replace `@wordpress/jest-console` with a simple set of mocks. [#52737]
- Update package dependencies. [#49934] [#52187] [#52297] [#52401] [#52402] [#52757] [#52949] [#52999]
- Use default WordPress snackbar notice placement across Jetpack admin screens. [#52193]
- Use logical CSS properties in Settings, Dashboard, and Jetpack AI styles so layouts mirror in right-to-left languages. [#52750]
- VideoPress: Add a trim and cut editor with preview, undo and original video restoration, behind the `jetpack_videopress_trim_cut` filter. [#52857]
- VideoPress: Refine the welcome modal and empty-library dropzone text, and drop the duplicate header Upload button while the dropzone is showing. [#52061]
- VideoPress: Register the Top videos widget of the Premium Analytics dashboard from the VideoPress package. [#52909]
- Widgets: Catch various PHP warnings when params are incomplete. [#53061]
- WordPress.com /sites endpoint: Report the AI Launchpad state from site settings only, and treat a skipped AI Launchpad as no guidance. [#52931]

## 16.2 - 2026-09-10
### Enhancements
- AI: Add an AI SEO control to the AI settings page. The AI sidebar's SEO suggestions follow it, separately from the automatic-generation setting. [#51380]
- AI: Add a site-wide switch for Jetpack AI on self-hosted sites, preserving explicit opt-outs. [#50718]
- AI: Add a welcome banner to the Overview tab, keep the tab navigation and a back link on MCP sub-pages, and name the MCP connect row by its action for screen readers. [#51783]
- AI: Add Quick start links for connecting Claude and ChatGPT to the AI Hub Overview. [#51691]
- AI: Hide the AI sidebar when the writing assistant and SEO enhancer toggles are both off. [#50778]
- AI: Hide the Overview and AI Features views on WordPress VIP sites. [#52006]
- AI: Make the AI toolbar button follow the writing assistant toggle. [#50778]
- AI: Make the editor and automatic-generation toggles follow the AI SEO control, preserving saved choices when it is switched off and back on. [#51415]
- AI: Make the Overview and AI Features tabs available on self-hosted sites and apply their controls. [#51909]
- AI: Only show the AI SEO control on sites where the feature it turns on can run. [#51918]
- AI: On sites with the WordPress Agent, replace the "Improve with AI" panel with a dismissible notice pointing to it. [#51388]
- AI: Rename the admin page and menu item to Jetpack AI, update the page description, and point the "turned off" notice at Jetpack Products. [#51604]
- AI: Return to the Jetpack AI Hub after upgrading from it, and point My Jetpack's AI links at the Hub. [#51756]
- AI: Show a connect-account card on the MCP settings page when the current user is not connected to WordPress.com. [#51822]
- AI: Show the Learn more link for the Writing Assistant instead of the editor link. [#51703]
- AI: Support the AI Hub on WordPress.com Simple sites. [#51661]
- AI Assistant: Add feature settings controls for Jetpack AI tools. [#50287]
- AI Features: Group the feature toggles into a single Agent capabilities card. [#51167]
- AI settings: Make the Try it out links pre-open their target — the AI Assistant sidebar in the editor, and Image Studio's generate mode in the Media Library. [#50797]
- Akismet: Link the settings page header logo and title to the Akismet settings page. [#51449]
- Blogging Prompts: Mark a post as a prompt answer when it is created through the REST API, so answers written in the Write editor keep their prompt tags and roundup link. [#51671]
- Boost: Wait up to four minutes for slow speed tests in My Jetpack and At a Glance instead of timing out after two. [#51605]
- Charts: Follow the WordPress admin color scheme for chart series colors. [#51535]
- Charts: Update chart grid, axis and label colors immediately when the theme changes. [#51687]
- Connection: Cache the WordPress.com site record briefly so the Jetpack dashboard does not make a request per view. [#51146]
- Content Guidelines AI: Enable AI guideline suggestions on WordPress VIP sites. [#51391]
- Forms: Add a guide to the form editor for people new to the block editor. [#51039]
- Forms: Add a Print action to form responses. [#51368]
- Forms: Add form fill duration to feedback entries. [#45786]
- Forms: Add help text to form fields and show the date field's expected format below its input. [#51122]
- Forms: Allow a file upload field to accept more than one file. [#51551]
- Forms: Make form navigation actions real links so they can be opened in a new tab. [#51563]
- Forms: On small screens, show only the response and its actions instead of a table that scrolls sideways. [#51448]
- Forms: On small screens, the View action now opens a response the same way tapping its title does. [#51486]
- Forms: Remember which response columns are shown, and their order, for each form. [#51615]
- Forms: Rewrite the missing forms modal to reassure people that forms already on their pages keep working, and spell out the steps to add them to the list. [#47568]
- Forms: Show each form field as a column when viewing a single form's responses. [#51448]
- Forms: Show progress while a new form's editor opens, and report it when creating a form fails. [#51371]
- Map Block: Add support for wide and full width alignments. [#50818]
- My Jetpack: Allow the Automattic for Agencies banner to be dismissed. [#51441]
- Newsletter: Explain why the Everyone audience is unavailable when a post has a paywall block, instead of linking to the block. [#51394]
- Newsletter: Let editors preview email with only a site connection while continuing to require a user connection for test emails. [#50777]
- Newsletter: Rename the Access panel to Audience, describe who can read each post, and link out to set up paid subscribers. [#51262]
- Podcast: Add a setting for how many episodes the podcast feed includes. [#51247]
- Podcast: Replace the stats date range picker with one built on the WordPress design system calendar. [#51902]
- Podcast: Split the Distribution directories into Automatic and Manual submission, explain why a disabled button is disabled, and link to your Pocket Casts show once it is live. [#48917]
- Search: Preserve the saved AI Answers choice while site-wide AI is off, disable unavailable controls, and honor the host AI opt-out in the AI Answer block. Require Instant Search to enable AI Answers. [#51538]
- Search Blocks: Add a customizable No Results block while continuing to render existing Results List messages. [#51164]
- Sidebar: Sort Jetpack menu items alphabetically, pinning My Jetpack to the top and external links and Settings to the bottom. [#52003]
- Sitemaps: Speed up sitemap generation and reduce its memory use on sites with many posts and images. [#49498]
- Stats: Show the Stats dashboard before the site is connected to WordPress.com, so a plan can be picked and the site connected from there. [#51200]
- Subscriptions: Remove the transitional Subscribers announcement page and redirect its URL to Newsletter. [#51906]
- VideoPress: Add a first-run welcome modal to the dashboard. [#51520]
- VideoPress: Add a site-wide setting to turn off player preloading for every embed. [#51991]
- VideoPress: Invite the first upload with a dropzone when the video library is empty. [#51717]
- VideoPress: Open the file picker directly from the dashboard welcome modal's Upload a video button, then land on the Library to follow the upload's progress. [#51791]
- VideoPress: Redesign the video details page with grouped details, a wider layout, side-by-side player and settings, thumbnail tiles, collapsible sections, and an Add to content action. [#51480]

### Improved compatibility
- CSV import and export in Forms and Stats now process data containing backslashed quotation marks as specified in the relevant standard. [#51572]
- Tested up to WordPress 7.1. [#51370]
- Update minimum PHP version to 7.4. [#51515]
- Update minimum WordPress version to 7.0. [#51370]

### Bug fixes
- Activity Log: Ensure table content wraps neatly onto a new line if long. [#51600]
- Admin bar: Fix a fatal error when the endpoint's global `$wp_admin_bar` is null. [#51720]
- Admin dashboards: Continue the wp-admin menu color behind the page frame on WordPress.com and third-party admin color schemes. [#51619]
- Admin dashboards: Keep the page header and content in view when the wp-admin menu is taller than the window. [#51696]
- Admin pages: Fix Jetpack dashboards overlapping the admin menu in right-to-left languages. [#51963]
- AI: Auto-activate the AI module on sites running a 16.2 prerelease build. [#51528]
- AI: Keep the editor working when another plugin loads an older copy of the Status package. [#51494]
- AI: Prevent saving the General Settings page from turning off Jetpack AI features. [#51833]
- AI: Show connection notices instead of raw connection errors on the MCP settings page when the site or the current user is not connected to WordPress.com. [#51760]
- AI Assistant: Scroll the Form block's AI prompt into view when it opens, so it no longer sits over the form. [#51079]
- At a Glance: Stop requesting a new speed score on sites that already have Boost. [#51711]
- Backup: Fix the backup overview ability reporting no storage usage, storage limit or backup time. [#51684]
- Backup: Show a failure message when your backup status cannot be read, rather than the screen that says your first backup is on its way, and let the "Back up now" button recover when a backup could not be queued. [#51625]
- Backup: Show storage usage and the plan limit the right way round when the interface is translated. [#51664]
- Blocks: Keep blocks that load outside the post editor available in front-end block editors such as P2, by never deferring their registration. [#49926]
- Blocks: Treat WordPress.com public API requests as a block-editor context so editor-only extensions load, restoring block plan availability (such as the core/video upgrade nudge) in the mobile editor. [#50819]
- Blogging Prompts: Prevent prompt rendering from interfering with other page content. [#51794]
- Boost: Stop At a Glance re-testing the site speed when a recent score is already stored for the site's URL. [#51709]
- Carousel: Keep the loading overlay hidden when the module stylesheet is missing. [#51546]
- Charts: Draw labels at the design system's font weight and size. [#51452]
- Charts: Keep chart tooltips under sticky and fixed page elements. [#51640]
- Charts: Use the site's time zone and locale for line and area chart date ticks, hourly labels, and tooltips. [#51813]
- Comments: Improve security in social comment avatar rendering. [#51824]
- Connection: Show the reason a site registration failed, in cases where the notice was incomplete or did not appear at all. [#51894]
- Connection: Stop showing a duplicate account notice when your WordPress.com email differs from your site email only in letter case. [#51285]
- Connection: Update wording for some connection error notices. [#51360]
- Contact Form: Bind the posted form id to the signed form when validating a token-authenticated submission. [#51510]
- Contact Form: Remove the classic-theme editor margin between a field's label and its input. [#51527]
- Content Guidelines AI: Keep the empty-state banner from painting over the sticky page header while scrolling. [#51137]
- Editor: Refresh the cached plan when returning from a plan purchase so paid blocks (such as the Forms file upload field) stop showing their upgrade nudge once the plan is active. [#50324]
- Editor: Restore active module state for module-dependent features. [#51888]
- External Media: Improve validation for media copy requests.
- Fix the premium block upgrade banner rendering collapsed and too narrow on the site frontend. [#50873]
- Forms: Allow a single response to scroll when it is taller than the screen. [#51486]
- Forms: Apply the name typed when creating a form, and stop a dismissed save from reporting into a reopened dialog. [#51371]
- Forms: Cancel in-flight uploads and release previews when a form containing a file upload field is reset. [#51183]
- Forms: Fix checkbox and consent field alignment in the editor on classic themes. [#51560]
- Forms: Fix several problems with adding more than one file at once to the file upload field, and with uploads that stall or fail. [#51549]
- Forms: Fix the first change made to a form after opening a page being discarded when saving. [#51393]
- Forms: Fix the form editor welcome guide artwork not loading on WordPress.com Simple sites. [#51682]
- Forms: Improve accessibility of image options in the form submission summary. [#51781]
- Forms: Keep an option's label when switching it to the "Other" option. [#51628]
- Forms: Keep one column per form field on a form's responses when a field is moved, and read every answer from the field it belongs to. [#51615]
- Forms: Keep prev/next working on a single response after marking it as spam or trash, open responses instantly from the list, and add keyboard shortcuts for triaging responses. [#51670]
- Forms: Keep response field icons and formatting after marking a response as spam. [#51288]
- Forms: Keep the remaining files when a folder or dragged text is included in a multi-file drop on the file upload field. [#51183]
- Forms: Let screen readers announce a date field's own label instead of the date picker instructions. [#51406]
- Forms: Make Group and Columns blocks fill the form width so nested fields render full-width. [#51266]
- Forms: Preserve line breaks in multi-line answers in the responses dashboard. [#51369]
- Forms: Prevent an error that could stop responses from loading when a file upload field was stored without any file data. [#51485]
- Forms: Prevent a new choice option from inheriting the previous option's label when pressing Enter. [#51628]
- Forms: Remove an uploaded file from the form immediately instead of waiting for the server, so a slow connection no longer leaves the file upload field looking stuck. [#51183]
- Forms: Restore multi-page printing of a single response. [#52096]
- Forms: Restore the Integrations button in the Form block toolbar when the settings sidebar is closed. [#51630]
- Forms: Scroll a single response from the page edge instead of from inside the reading column. [#52096]
- Forms: Show an empty checkbox icon next to checkbox fields the respondent left unchecked, instead of always showing a ticked one. [#51293]
- Forms: Show a selected response beside the responses list again instead of below it. Also fixes the same sidebar layout on the Newsletter and SEO dashboards. [#52096]
- Forms: Space out the files listed on a response and line their download buttons up on one edge. [#51734]
- Forms: Stop uploading a file that was removed while its upload was still being prepared. [#51183]
- Forms: Validate a required phone field with a default country against what the input actually shows, so it can no longer be submitted empty. [#51183]
- Heartbeat: Restore identity crisis reporting in the WP-CLI status command. [#51196]
- Likes: Fix Like buttons sometimes getting stuck on "Loading…" and never appearing. [#51113]
- Likes: Include public custom post types in default visibility settings so Likes and Comment Likes render on CPTs without requiring manual configuration. [#49299]
- Likes: Keep Settings > Sharing available when sharing buttons are turned off, so the Likes and Comment Likes settings stay reachable. [#51335]
- Likes: Rename the settings heading on Settings > Sharing to reflect what it holds when sharing buttons are off. [#51335]
- Map Block: Remove the duplicate alignment toolbar in the editor. [#51429]
- Media API: Restrict the edit endpoints to attachments, so they no longer accept ordinary post IDs. [#51192]
- My Jetpack: Always label the license activation link "Activate a license", including on sites with a plan but no activated licenses. [#51283]
- My Jetpack: Keep the Automattic for Agencies banner hidden after dismissing it and switching tabs. [#51441]
- My Jetpack: Show the right product status as soon as fresher plan data is available, instead of reusing an earlier lookup. [#52009]
- My Jetpack: Stop repeating the partner lookup request on every page load. [#51441]
- My Jetpack: Stop the Stats dashboard from asking which plan you want again after Start for Free was already chosen. [#51413]
- Newsletter: Hide the "View delivery details" stats link in the publish panels when the Stats module is disabled, so the copy no longer points to an unavailable page. [#51552]
- Newsletter: Make the post-publish email confirmation more visible. [#51053]
- Newsletter: Prevent unsupported date filtering on the Subscribers page. [#51782]
- Newsletter: Round the dashboard widget footer so it stops covering the rounded bottom corner of the WP Admin box. [#50869]
- Newsletter: Save the post before generating an email preview, so the preview reflects the latest saved content (e.g. a newly-set featured image). [#51061]
- Newsletter: Send the test email when pressing Enter, and show send errors as a proper error notice. [#51042]
- Omnibar: Return admin bar nodes translated in the user's locale. [#51215]
- Paywall Block: Preserve paid post access after reloading the editor. [#51334]
- Podcast: Scope the generated episodes list to the posts the current user can edit, matching the Posts screen. [#51816]
- Podcast Player: Keep showing the most recent episodes when a podcast feed becomes slow or unreachable, instead of failing to load. [#51212]
- Podcast Player: Stop preloading episode audio before playback to avoid inflating podcast download metrics. [#51313]
- Premium Content: Keep subscription login available when a WordPress session lacks a subscription token. [#50984]
- Premium Content: Restore the local account link from a verified magic-link token so subscription access persists. [#50985]
- Related Posts: Improve handling of protected content.
- Search: Fix a crash on mount when the localized widget configuration is missing or incomplete, which could leave the whole page blank. [#51511]
- Search: Prevent General Settings from disabling Site Chat and WordPress Agent access. [#51844]
- SEO: Hide the post list SEO columns for people who had customized Screen Options before those columns existed. [#51071]
- SEO: Improve handling of protected content in generated metadata.
- SEO: Move the dashboard's toast notices back to the top right. [#52096]
- SEO: Stop the search-engine indexing toggle from publishing a private or coming-soon site. [#51778]
- SEO Tools: Fix og:description leaking the first post's custom SEO description on archive and latest-posts homepage views. [#50911]
- Settings: Dismiss success notices automatically instead of leaving them on screen. [#52054]
- Sharing: Use an unpredictable name for share and Press This popups so another page cannot pre-register the same window name. [#51226]
- Sitemaps: Avoid a PHP notice when a sitemap query returns no posts. [#51370]
- Stats: Fix access for users whose allowed role is not their first assigned role. [#51514]
- Stats: Fix traffic charts that could keep loading when a site's connection needs attention. [#51998]
- Stats: Keep excluding a visitor IP address from tracking when it is written in another form. [#51349]
- Stats: Limit Top Posts & Pages processing to the number of posts requested. [#51105]
- Stats: Report the same visitor address the rest of Jetpack resolves on sites with a trusted IP header configured. [#51349]
- Stats: Return a validation error when the role settings are submitted in the wrong format. [#51775]
- Stats: Stop recording a malformed visitor IP address. [#51349]
- Status: Detect sites using any address in the `127.0.0.0/8` loopback range or `0.0.0.0` as local sites. [#51311]
- Subscribers: Restore the option to assign imported subscribers to specific newsletter categories on CSV upload and manual add. [#51007]
- Subscriptions: Fix subscribe prompts and paywalled content incorrectly showing or blocking for readers who follow the site but have no active email subscription. [#51327]
- Subscriptions: Recognize subscriber sessions in the Subscriber Login and Premium Content blocks. [#52051]
- Tiled Gallery: Fix the gallery growing without bound inside a vertical Group or Stack, and keep its width in step with the space available when a surrounding block is resized or re-aligned. [#51620]
- Tiled Gallery: Keep VIP gallery images off the external Photon domain and add the `jetpack_skip_photon_domain` filter. [#50426]
- Tiled Gallery: Remove the forced gray background on images that made transparent areas appear gray. [#49196]
- VideoPress: Avoid incorrect limits and upgrade prompts when site features cannot be loaded. [#52050]
- VideoPress: Fix "Add to a post or page" opening an empty editor instead of inserting the selected video block. [#51996]
- VideoPress: Fix a timeout error when updating a video poster from the media library. [#51479]
- VideoPress: Fix playlist block video titles overlapping when long, and apostrophes rendering as HTML entities. [#51849]
- VideoPress: Fix private video playback authorization for videos embedded through synced patterns and Video Playlist blocks, let private videos preview in the block editor canvas, load live metadata for private playlist entries for authorized viewers, and show a lock placeholder on playlist thumbnails of private videos the viewer cannot access. [#51569]
- VideoPress: Fix the dashboard rendering blank on WordPress 7.0.x. [#51847]
- VideoPress: Register the Video Playlist block from the Jetpack plugin when the VideoPress module is active. [#52013]
- VideoPress: Say when a video upload failed because of a Jetpack connection problem, instead of only "Upload failed". [#51541]
- VideoPress: Say when a video upload from the Video block failed because of a Jetpack connection problem, instead of only "Failed to upload your video". [#51541]
- VideoPress: Show the Jetpack connection error notice on the VideoPress dashboard again. [#51541]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Bar: Expose the command palette node through the admin bar endpoint. [#51026]
- Admin Page: Remove the release post update modal, which has had no content published for it since 2023. [#51402]
- Agents Manager: Show an “Agent” label beside the admin bar's AI chat icon while the chat is hidden. [#51926]
- AI: Rename the AI Search row to AI Answers, and drop the Preview label from the Search dashboard. [#51891]
- AI: Send VIP sites to the Jetpack user connection screen from the MCP connect card. [#52039]
- AI: Stop showing the AI sidebar when the SEO Enhancer is the only feature switched on and SEO tools are off. [#51169]
- AI Assistant: Update the WordPress Agent notice to point at the "Agent" button. [#52027]
- AI Features: Point the AI Search "Open Search Settings" link at the AI tab of the Search dashboard. [#51689]
- AI Hub: Show the Overview connection notices without a surrounding card, matching the WordPress Agent tab. [#51692]
- Button block: Add a filter for the default HTML element the block falls back to when it does not specify one. [#51046]
- Connection: Deprecate `Jetpack::get_stat_data()` and `Jetpack::check_identity_crisis()` in favor of their package equivalents. [#51196]
- Connection: Move the site data endpoint into the Connection package and deprecate `Jetpack_Core_Json_Api_Endpoints::site_data()` and `Jetpack_Core_Json_Api_Endpoints::get_site_data()`. [#51057]
- Deprecate `jetpack_shim_setcookie()` function. PHP 7.4+'s `setcookie()` can be used directly. [#51575]
- Newsletter: Add an endpoint serving the email design editor's data. [#51525]
- Newsletter: Sandbox the email preview iframe for defense in depth. [#51329]
- Register the jetpack-ai-jwt REST route through the shared Connection controller so the route is only registered once. [#51761]
- Related Posts: Harden rendering JavaScript. [#52041]
- Reprint export: Serve a site export from Jetpack on Pressable and WordPress.com Atomic sites. [#51430]
- REST API: Add the `atomic_email_block` field to the site endpoint response. [#51038]
- Sharing: Reduce the inline JavaScript on posts with sharing buttons by opening every share popup from one shared click handler. [#51299]
- Sitemaps: Add a `jetpack_sitemap_flat_master_index` filter that makes `sitemap.xml` list individual sitemap files instead of nesting sitemap index files. [#51980]
- Update lock file. [#50855]
- Update package dependencies. [#50509] [#51008] [#51125] [#51303] [#51331] [#51399] [#51701] [#51802] [#52028]

## 16.1.3 - 2026-09-01
### Bug fixes
- Import: Harden post meta handling so imported values are only restored as plain data.
- Media API: Check permissions on the target post before attaching a media item to it.
- Reader: Sanitize repost data taken from the URL before it is inserted into the editor.

## 16.1.2 - 2026-08-20
### Bug fixes
- Newsletter: Fix a fatal error on the settings page caused by Gutenberg removing a private API that DataViews toggle and radio fields relied on. [#51363]

## 16.1.1 - 2026-08-11
### Bug fixes
- Error Handler: Prevent a fatal error when a request runs during a plugin update and an older version of the Error_Handler class is already loaded.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Remove Reprint full-site export support and its `jetpack/v4` REST routes. [#51179]

## 16.1 - 2026-08-10
### Enhancements
- Account Protection: Add additional context to Verify your identity page to reduce user confusion. [#50338]
- Add aria-label to hidden Carousel download link for better accessibility. [#50181]
- Admin menu: Surface notification counts from the central menu-badges registry in the admin-menu REST endpoint. [#50190]
- AI Sidebar: Add Jetpack AI abilities in the page and site editors. [#49979]
- AI Sidebar: Align Editorial Review enablement with the other writing-assistance features. [#50901]
- AI Sidebar: Enable writing and SEO suggestions, the block toolbar button, and page and site editor support for all eligible users. [#50901]
- Change empty h2 and h3 tags in Carousel to div tags to fix SEO and accessibility warnings. [#50199]
- Content Guidelines: Add a Read more support link to the page description. [#50574]
- Content Guidelines AI: Make AI guideline suggestions available on WordPress.com Simple and Atomic sites, with a paid Jetpack AI or Complete plan required to generate guidelines. [#49933]
- Content Guidelines AI: Show AI buttons in the correct locked/unlocked state on first paint, omitting the AI UI for that load when the plan lookup fails. [#50494]
- Content Guidelines AI: Show the Generate/Improve buttons in a locked state for sites without an AI plan, and open the upgrade notice when clicked (even after dismissal). Prevent the AI buttons from briefly appearing unlocked while the feature check resolves. [#50224]
- Expose the AI Launchpad state options (enabled, dismissed, completed) in the /sites endpoint options. [#50455]
- Memberships: Add support for the Malaysian ringgit (MYR) currency. [#50741]
- Modules: Debounce the modules page search so results update smoothly while typing. [#50927]
- Modules: Hide the legacy VaultPress module row from the modules page, as it is permanently unavailable and superseded by the VaultPress Backup product. [#50927]
- Modules: In Offline Mode, surface the Modules page as the first Jetpack menu item so it loads by default, add an Offline Mode breadcrumb and explanatory notice, and add an "Available in offline mode" filter. [#50927]
- Modules: Refresh the modules page with a modern, core-UI look. [#50927]
- Modules: Update the tag filter counts on the modules page to reflect the currently-applied filters, and grey out tags with no matching modules. [#50927]
- Newsletter: Allow sending the test email to a chosen address, gated by the same abuse checks used when adding a subscriber. [#50969]
- Newsletter: Enable the modernized wp-admin dashboard and subscriber management for all sites by default. [#50091]
- Podcast: Release Podcast to self-hosted sites, enabled by default on new installations and available but disabled on existing installations. [#50447]
- Random Redirect: Restore module previously removed in Jetpack 13.6. [#50940]
- Reprint: Add full-site export support for Pressable and WordPress.com (Atomic) sites, so an authenticated client can pull a complete copy of a site. [#50369]
- REST API: Defer loading of WPCOM REST endpoint files to REST requests, saving execution time on every non-REST page load. [#48363]
- SEO: Add AI crawler management — free per-bot allow/block toggles (answer and mixed-use crawlers allowed, training crawlers blocked by default) that write robots.txt directives. [#50186]
- SEO: Add custom post type support and llms.txt generation. [#50185]
- SEO: Honor the per-site WordPress.com feature flag in plugin search suggestions. [#50899]
- Site Chat: Rename the public feature text from Reader Chat to Site Chat. [#50854]
- Site endpoint: Return `hosting_provider_guess` and `environment_type` from the single-site endpoint when explicitly requested via the `fields` parameter, matching `/me/sites`. [#50226]
- Social: Enable or disable the Social module directly from the Social dashboard, so it can be turned back on in environments where Jetpack Settings is unreachable. [#50376]
- Social: Surface a visible error when fetching the keyring result fails during a connection, instead of failing silently. [#50822]
- Social: The block editor sidebar now uses the same connection management UI as the Social admin page. [#50731]
- Stats: Add a link to the site-name admin bar menu. [#50264]
- Stats v2: Add a separate menu instead of replacing the existing Stats menu. [#50915]
- Update the license activation screen to use @wordpress/ui components. [#50348]
- VideoPress: Keep the VideoPress item under the Jetpack menu when the module is not active, linking to the My Jetpack page to activate it. [#50740]
- VideoPress: Upload videos added via the classic media-new.php uploader directly to VideoPress, matching the Media Library behavior. [#50700]

### Improved compatibility
- Content Guidelines AI: Restore compatibility with the Gutenberg 23.6 Guidelines page by reading section drafts from the page DOM instead of the removed core/guidelines store. [#50658]
- Notifications: Show the notification bell in the admin bar on the Post editor and Site editor. [#50686]

### Bug fixes
- Blocks: Fix an infinite refresh loop in the Goodreads block editor that regenerated the widget ID on every re-render and hammered the REST API.
- Blocks: Restrict Goodreads scripts to the expected Goodreads widget endpoints.
- Bundle @wordpress/theme and @wordpress/private-apis into the admin build so the Jetpack dashboard script still loads on WordPress versions that do not register those script handles. [#50348]
- Calendly: Fix Button style rendering as inline calendar on Premium+ plans. [#49161]
- Carousel: Fix images not rendering in portrait orientation on mobile when a gallery image has no data-large-file attribute. [#50415]
- Carousel: Fix inconsistent behavior between keyboard and mouse for images linked to an attachment page. [#50220]
- Carousel: Show the already-loaded thumbnail while the full-size image downloads, so slides are no longer blank when moving quickly through a gallery. [#50760]
- Carousel: Stop adding a duplicate set of image data attributes to galleries. [#50981]
- Change EXIF data rendering to be dynamic via JavaScript to resolve empty list accessibility warning. [#50201]
- Content Guidelines AI: Read the banner-dismissed flag from user meta directly when preloading, so the empty-state banner and upgrade notice are no longer permanently suppressed on WordPress.com Simple sites. [#50223]
- Display WordPress Posts widget: Escape remote site data before output.
- Escape the Premium Content block login button label on output.
- Forms: Prevent duplicate field Name/IDs (from duplicating or copy/pasting a field) from collapsing into one another, which dropped fields from stored responses and email notifications. [#50247]
- Harden the subscriber authentication endpoint so it only redirects within the current site.
- Jetpack AI: Fix content guidelines generation failing on private sites. [#50933]
- Jetpack AI: Skip the AI sidebar bundle, provider registration, and toolbar button for users without a connected WordPress.com account. [#50898]
- Likes: Do not show the Like button on password-protected posts, even for viewers who can read the post (owners, admins, or after unlocking). [#50670]
- Likes: Restore the per-post Likes toggle in the block editor, which failed to register when withSelect returned a memo object. [#50495]
- Memberships: Ensure the configured post access level is evaluated correctly before authorizing access to paywalled content.
- Newsletter: Show a connect prompt when a WordPress.com user connection is required for email preview and test emails, and disable the "Send" button until connected. [#50767]
- Newsletter: Show which newsletter categories a subscriber receives emails for in the subscriber details panel. [#50877]
- Normalize the size, weight, centering, and alignment of block inserter icons across Jetpack monetize blocks (Donations, Tips, Payment Button, Paid Content, Tock, WhatsApp Button, and others) so they render consistently. [#50528]
- Paid Content: Expire subscription access at the end of the `end_date` day (UTC) rather than the exact purchase timestamp, so a same-day auto-renewal completes before access is cut. [#50460]
- Paid content: Preserve non-ASCII characters (emoji, Chinese, etc.) in the post URL when a subscriber logs in via "Already a paid subscriber?", so they are redirected back to the correct post instead of a 404. [#50244]
- Random Redirect: Avoid a fatal error when a theme or plugin already declares the module's redirect function. [#51037]
- Related Posts: Enqueue the block stylesheet whenever the block renders, so it is styled on pages and classic themes where the module's front-end asset gate does not run. [#50420]
- Reprint: Avoid a fatal error when another plugin loads an older version of the Status package. [#51028]
- Require a Jetpack site (blog) token for JSON API endpoints that declare no capabilities, such as the Backup helper script endpoints, and reject user tokens regardless of privilege.
- Resolve Redirect endpoint: Validate every redirect hop, and return a 400 error when a URL cannot be fetched, is blocked, or exceeds the redirect limit, instead of a 200 response with an empty URL.
- REST API: Require the admin capability for all settings in a request that also updates Post by Email.
- Security: Enforce per-item permission checks when editing media through the JSON API.
- Security: External Media: Ensure imported files are always saved under a safe file name.
- Security: Verify attachment ownership before removing an uploaded package in the plugin and theme install endpoints.
- SEO: Fix custom per-page SEO title being ignored when the page is set as the site's homepage and the Front Page title format in Jetpack Settings is blank. [#50845]
- SEO: Preserve legacy homepage description storage and length limits when saving dashboard settings. [#50808]
- SEO: Preserve Sitemaps and Canonical URLs settings when runtime filters temporarily suppress their modules. [#50781]
- Sharing: Escape Tumblr share title, URL, and button label in official button output.
- Sharing: Guide block-theme users from legacy sharing buttons to the Sharing Buttons block. [#50355]
- Subscriptions: Fix `wp_maybe_inline_styles` notice for the `jetpack-subscriptions` stylesheet by registering a filesystem path instead of a URL. [#47988]
- Subscriptions: Stop the site settings endpoint from saving unchanged subscription message defaults; translate the default subscription options using the user locale. [#50909]
- Tiled Gallery: Fix images collapsing to ~105px in the editor when the canvas is not iframed. [#50682]
- Tiled Gallery: Fix rows rendering at partial width after an alignment change, and correct the srcset on published galleries. [#50981]
- VideoPress: Fix legacy video block previews in the editor. [#50651]
- WAF: Restrict firewall settings to administrators.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add testing instructions for the Jetpack 16.1 release. [#50910]
- AI Launchpad: Enable on all sites of a user in the ai_launchpad experiment variation, matching wp-admin. [#50838]
- AI Sidebar: Add an internal Proofreader (spelling and grammar) feature flag, gated to internal testing environments. [#49825]
- Blaze: Point the settings card link to the new Blaze Ads menu location under admin.php. [#49584]
- Carousel: Run the overlay fade as a CSS transition instead of a main-thread animation loop, and honour prefers-reduced-motion. [#50827]
- Connection: Ensure Jetpack dashboard connection components styles do not conflict with Connection package styles. [#50370]
- Connection: Render informational-only connection error notices (no reconnect button) in the dashboard when an error's action is "none". [#50662]
- Don't load the editor's AI image and media tools for users who have not connected their WordPress.com account, so they are no longer offered tools that would only error out. [#50079]
- Heartbeat: Site environment stats are now provided by the Connection package. [#50006]
- JSON API: Support path-parameter endpoints over the REST transport, so single-item and action routes can migrate off XML-RPC. [#50400]
- Keep the Reprint exporter's bundled `psr/log` out of the global class map so it does not conflict with other `psr/log` copies (e.g. on WordPress.com). [#50369]
- Podcast: Make the module active-state the single load gate, so the podcast feed keeps serving even while disconnected. [#50242]
- Prefix --color-* variables into --jetpack-social-logo-color-* CSS variables to avoid name collisions. [#50413]
- Premium Analytics: Bundle the package behind the `jetpack_premium_analytics_enabled` flag; when enabled it replaces the Stats wp-admin UI. [#50768]
- Reprint exporter: Exclude the unused URL-parsing dependencies (`rowbot`, `brick/math`, `psr/log`) from the production build, trimming ~1.2 MB the export path never loads. [#50369]
- Update package dependencies. [#49272] [#49864] [#50248] [#50407] [#50436] [#50510] [#50529] [#50751] [#50753] [#50792] [#50825]
- Update react-redux to 9.3.0, redux to 5.0.1, and redux-thunk to 3.1.0. [#50246]
- Update the @react-spring/web dependency to v10 for React 19 compatibility. [#50288]
- Update WPDS design tokens to the @wordpress/theme 0.16/0.17 names (see https://github.com/WordPress/gutenberg/blob/trunk/packages/theme/CHANGELOG.md#0160-2026-06-24 ). [#49272]

## 16.0.1 - 2026-07-15
### Bug fixes
- Fix the Forms and VideoPress admin dashboards rendering a blank "Something went wrong!" error on WordPress 6.9. [#50515]
- My Jetpack: Fix route changes in Chrome when scroll APIs return promises. [#50465]
- Poll shortcode: Require HTTPS and an exact script path when loading the poll script.

## 16.0 - 2026-07-07
### Enhancements
- Add AI-powered "Generate/Improve with Jetpack" buttons to the Content Guidelines admin page. [#47959]
- AI: Surface SEO Enhancer suggestions (SEO title and meta description) in the AI sidebar. [#50042]
- AI Admin: Restructure MCP settings Read/Write pages to group tools by display group with collapsible per-group tool lists and a page-level Enable all toggle. [#50045]
- AI Sidebar: Enable Optimize Title suggestions. [#49722]
- Daily Writing Prompt: Load the Dashboard widget on connected self-hosted Jetpack sites. [#49491]
- Donations Block: Render the block in emails with email-friendly CTA buttons. [#49963]
- Forms: Warn admins and editors when a form isn't collecting responses (email and saving both off, no integration). [#49808]
- Newsletter: Allow setting a custom description for the free tier and hiding it from the subscriber plan selector. [#49585]
- Newsletter: Link to the site visibility settings from the Coming Soon notice in the pre-publish panel. [#50073]
- Render the unified Jetpack admin header and footer on Akismet's admin pages. [#49593]
- Subscriptions: Replace the Subscribers menu link with a transitional announcement page when the Newsletter modernization filter is enabled. [#49496]
- Subscriptions Block: Customize the Subscribe modal heading site-wide via a new Newsletter setting. [#49171]
- VideoPress: Add presentation to the player iframe allow list to enable casting from embeds. [#50215]
- VideoPress: Make the VideoPress admin dashboard available in the Jetpack plugin (previously only in the standalone Jetpack VideoPress plugin). [#49696]

### Bug fixes
- AI Agent Access: Correct module references in Shortlinks and Related Posts ability descriptions. [#49957]
- AI Assistant: Hide legacy block toolbar controls when Jetpack AI Sidebar content editing is enabled. [#49219]
- AI Chat block: Stop prompting to enable Jetpack Search when the Search module is active in a non-Instant Search experience (Theme, Inline, or Embedded). [#49870]
- Akismet: Hide the empty `#screen-meta-links` container so it no longer reserves a blank slot above the Jetpack header (notably on WordPress.com Simple sites). [#49658]
- Akismet: Show the Akismet logo (instead of the Jetpack logo) in the unified admin header. [#49837]
- Archives shortcode: Cap the `postbypost` type with a filterable default limit to prevent memory exhaustion on large sites. [#49927]
- Blaze: Warn users with active campaigns before disabling the Blaze module. [#49610]
- Content Guidelines AI: Place the suggestion badge to the left of the section chevron so chevrons stay aligned across sections with and without a badge. [#50083]
- Content Guidelines AI: Wrap the per-section Save/Clear/Generate button row so the buttons no longer overlap on narrow screens. [#50101]
- Crowdsignal shortcode: Render rating settings as data rather than building markup from them.
- Daily Writing Prompt: Defer the connection-readiness check to Dashboard setup to avoid a fatal error on Atomic sites. [#49525]
- Donations Form: Prevent the editor from flickering when hovering the block as an inserter preview. [#49792]
- Fix fatal error on My Jetpack when the current stable Jetpack plugin is active along with other Jetpack standalone plugins. [#49994]
- Forms: Sign file download links with an expiring token so they work for any logged-in editor. [#49868]
- JSON API: Ensure error responses always serialize an HTTP error status (>= 400), never a non-integer or a 2xx that clients could interpret as success. [#50077]
- JSON API: Only default a missing or invalid error status to 400, and stop overwriting valid HTTP status codes below 400 that callers return via `WP_Error`. [#50173]
- Memberships: Delegate the Payment Request API to the checkout iframe so Apple Pay, Google Pay, and Stripe Link can load and complete payments. [#49622]
- Newsletter: Default the post access level to "everybody" when the stored meta is not a string, and sanitize non-string writes, so corrupt values can no longer cause a fatal error when rendering a post. [#50090]
- Newsletter: Fix "Sorry, you are not allowed to do this" error for Contributors on the first Submit for Review when the Subscriptions module is active. [#49813]
- Newsletter: When setting up paid subscriptions, only prompt for the steps that are actually missing (Stripe connection and/or a newsletter tier). [#49673]
- Paid Content: Ensure paid subscribers on Atomic-hosted sites retain access to gated content. [#48857]
- Paid Content Block: Prevent lockout after a subscription renewal. [#48008]
- Podcast: Load the package outside Jetpack's connection-gated module loader so the podcast feed and dashboard keep working when the site is disconnected. [#49989]
- Prevent Slideshow block crash when converting from Gallery. [#50035]
- Social: Prevent errors in the post-publish sharing status panel from crashing the editor. [#49823]
- Subscriptions: Prevent a duplicate Subscribers menu entry on WordPress.com (Atomic) sites. [#49675]
- Tiled Gallery: Fix an infinite resize loop when the block is inside a Row or Stack block. [#50016]
- Tiled Gallery: Keep the mosaic layout stable and split rows evenly between galleries when the block is inside a Row or Stack. [#50016]
- Tiled Gallery: Prevent editor crash when transforming a core gallery block. [#50025]
- Top Posts & Pages: Use the live post permalink so links reflect the current site URL. [#49802]
- VideoPress: Fix the player overflowing the page on the non-iframe embed path. [#49716]
- VideoPress: Load player scripts only once when a page contains multiple videos. [#49716]
- WhatsApp Button block: Fix icon and text overlapping in RTL languages. [#49983]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Sidebar: Gate the Generate Feedback suggestion behind the preview feature flag. [#49437]
- AI Sidebar: Load the Agents Manager through the `jetpack-agents-manager` Composer package instead of a self-contained CDN loader. [#49603]
- AI Sidebar: Source the AI Editorial Review flag only from `features.aiEditorialReview`; drop the redundant top-level `aiEditorialReviewEnabled` field. [#49971]
- Akismet: Make the admin header/footer chrome registration idempotent so it can't render twice if wired from more than one entry point. [#49658]
- Content Guidelines: Align the empty-state banner orbs on the same axis and reduce their size. [#49760]
- Content Guidelines AI: Fix the AI controls not appearing after recent Gutenberg Guidelines markup changes. [#47959]
- Content Guidelines AI: Persist the empty-state dismissal (banner and upgrade notice) per-user across devices instead of in browser `localStorage`, and allow dismissing the upgrade notice from its close icon. [#49392]
- Defer loading Boost Speed Score classes until a REST request or Boost lifecycle action fires, reducing the per-request PHP/opcache footprint. [#49806]
- Defer the `wpcom/v2` Search and AI REST endpoint wrappers from loading their controller and helper classes until `rest_api_init`, so those classes are not loaded on front-end, cron, and login requests. [#49805]
- Donations block: Update location of earnings link. [#50177]
- Editor: Load the shared data stores through the externalized `jetpack-shared-stores` bundle to avoid duplicate store registration warnings. [#49494]
- Fix `@wordpress/ui` 0.15 type errors in the mobile-app recommendation and the AI Assistant message icon. [#49800]
- Heartbeat: Provide connection owner and XML-RPC error stats from the Connection package. [#49922]
- Image Studio: Share the translation script handle with the Agents Manager package to avoid enqueuing the same file twice. [#50069]
- JSON API: Require Jetpack 15.9 or later to dispatch the posts, users, site, and plugins endpoints over REST. [#49819]
- Load block render code only when a block is present, and skip editor-only extensions on front-end requests, to reduce per-request PHP/opcache footprint. [#49807]
- Media Summary: Allow callers to opt out of URL stripping via a new `preserve_urls` argument. [#49397]
- Newsletter: Begin a staged rollout of the modernized Newsletter dashboard and WP Admin subscriber management, off by default. Opt in or out with the `rsm_jetpack_ui_modernization_newsletter` and `jetpack_wp_admin_subscriber_management_enabled` filters. [#49036]
- Newsletter: Register the `description` field for the memberships endpoint to support paid tier descriptions. [#49413]
- Newsletter widget: Stop building the bundle twice, keeping only the build that is actually loaded. [#50087]
- Notifications: Let users opt into the v3 notifications panel via the `notifications=v3` query parameter. [#49514]
- Performance: Reduce front-end PHP loaded for My Jetpack and Import on page views where they are not used. [#49936]
- Performance: Register pure display blocks lazily on first render instead of on every front-end request, to reduce per-request PHP/opcache footprint. [#49840]
- Performance: Skip loading the Stats and Stats Admin packages on plain front-end page views when the Stats module is off, to reduce the per-request PHP footprint. [#49839]
- Podcast: Add a Jetpack module that loads the Podcast package, gated behind the default-off `jetpack_podcast_for_the_world` filter. [#49790]
- Sync: Add test coverage for refreshing the plugin list callable when a plugin is deleted. [#49913]
- Sync: Append an order's total (total, currency) to the synced `woocommerce_new_order` and `woocommerce_order_status_changed` actions when the order reaches a paid status, so WordPress.com can aggregate revenue. [#49689]
- Update composer.lock for the Podcast package's new `jetpack-admin-ui` dependency. [#49918]
- Update package dependencies. [#49273] [#49448] [#49492] [#49631] [#49638] [#49639] [#49691] [#49757] [#49793] [#49831] [#50097] [#50183]
- Update the WooCommerce Analytics package to version 0.16.6. [#49686]

## 15.9.1 - 2026-06-24
### Bug fixes
- Fix the Social admin page rendering blank, and restore the editor sharing panel, on WordPress 6.9. [#49859]

## 15.9 - 2026-06-09
### Enhancements
- Abilities API: Register Shortlinks support for the WP.me Shortlinks module on WordPress 6.9+. [#48334]
- Admin Menu: Add sidebar redesign fields, group metadata, and saved layout data to the `/wpcom/v2/admin-menu` endpoint when the public `wp-admin-sidebar` plugin is loaded. [#48715]
- AI Assistant: Add an AI Agent Access toggle in the Jetpack Search dashboard, allowing site owners to opt in to letting AI assistants answer reader questions using the blog's content. [#48362]
- AI Page: Ensure the layout matches the rest of the Jetpack admin pages that use the AdminPage component. [#48471]
- Components: Replace Gridicon with Icon and named icon exports from `@wordpress/icons`. [#48537]
- Donations Block: Add a "Tips" variation with coffee-themed defaults for creatives. [#48584]
- Donations Block: Add admin controls for hiding the One-Time interval, choosing the default frequency, setting a per-frequency default donation amount, and configuring the suggested custom amount. At least one frequency must remain enabled. [#48799]
- Donations Block: Add Gutenberg style settings (border, color, typography, spacing) and custom controls for active tab and selected amount colors. [#48415]
- Donations Block: Add modal display mode with trigger button, configurable icon, and animated overlay. [#48539]
- Donations Block: Add Security inspector panel with configurable minimum and maximum donation amounts to help prevent fraudulent transactions. [#48492]
- Donations Block: Inherit colors and typography from the active theme, and let the Donate button pick up theme button styles. [#48415]
- Donations Block: Record Tracks events for admin-side block adoption. [#48847]
- Enqueue the shared WPDS design tokens stylesheet on Jetpack admin pages. [#49345]
- Image Studio: Expose a video clip generation capability flag (`canGenerateVideoClips`) on the localized data so the client can hide the entry point on WordPress.com sites that cannot upload videos. [#48486]
- Image Studio: Only allow video clip generation on sites where Image Studio is enabled and the plan supports video uploads. [#48712]
- Image Studio: Register a `_jetpack_feature_clip_id` post meta that links a generated video clip to its post. Stored as the attachment ID, exposed over REST so the post editor can read/write it. [#48640]
- Jetpack AI Sidebar: Allow AI Editorial Review through the sidebar preview. [#48961]
- Newsletter: Enable the subscriptions module by default for all sites. [#49034]
- Performance settings: Simplify the Search section and link to the Search dashboard so experience selection happens in one place. [#48773]
- Reader Chat: Use Jetpack Search plan eligibility for the public opt-in loader. [#48890]
- Related Posts: Add configurable result limits for related-post agent requests. [#48335]
- Related Posts: Register WordPress Abilities API support for fetching related posts. [#48335]
- Search: Add an auto-complete feature that suggests search queries as users type. [#48473]
- Search: Register the AI Agents Access opt-in setting for regular site owners. [#49103]
- SEO: Create an Overview screen with a Site visibility card. [#49203]
- SEO: Scaffold the new `jetpack-seo` package and mount its admin page. [#49203]
- Shortlinks: Require edit-posts access for Shortlinks ability requests. [#48334]

### Improved compatibility
- ActivityPub: Allow Jetpack-signed admin requests to reach the inbox, proxy, and outbox client-to-server endpoints used by the connected site's WordPress.com Reader, without an OAuth bearer. [#48812]
- General: Update minimum WordPress version to 6.9. [#49021]
- Migrate Status indicator to @wordpress/ui Text. [#48711]
- Resolve WPDS design tokens in the legacy settings dashboard CSS. [#48750]
- Settings and AI Pages: Replace the `.admin-ui-page` selector hook with the stable `.jp-admin-page__page` className passed through by AdminPage, restoring page-specific layout overrides. [#48410]

### Bug fixes
- AI: Fix broken external links (Claude settings and agent documentation) in the MCP quick setup. [#49453]
- AI Page: Update the layout-mixin selector to match the renamed `jetpack-ai` body class so the page layout applies again. [#48668]
- Carousel: Stop adding EXIF image metadata to the page markup when the option to display it is disabled. [#49433]
- Copy Post: Fix backslash characters being stripped from post content, title, and excerpt when duplicating a post. [#48870]
- Forms: Address `Uncaught TypeError` message in the editor. [#48979]
- Jetpack AI: Improve MCP settings UI navigation, setup-list formatting, label alignment, and toggle spacing. [#48524]
- Jetpack AI: Send non-WordPress.com hosts through the standard checkout workflow for the MCP "Upgrade plan" CTA, and remove WordPress.com-specific upsell copy. [#48661]
- Jetpack AI Sidebar: Fix block editing when another agent provider is present. [#48961]
- JSON API: Guard media metadata access to avoid PHP warnings when attachment metadata is missing or incomplete. [#49332]
- JSON API: Honor the `fields` parameter on REST-dispatched responses so they return the same keys as the XML-RPC transport. [#49396]
- JSON API: Stop emitting "Unknown user" PHP warnings from `get_author()` for the expected case of an unresolvable author. [#49339]
- Network Admin: Pin the Sites and Settings footers to the bottom and remove core admin notices on modernized pages. [#49344]
- Newsletter: Prevent a fatal error when loading WP Admin with the modernization filter unavailable. [#49319]
- Newsletter Categories: Stop returning a 400 response when saving the same category selection that's already stored. [#48865]
- Reader Chat: Prevent the frontend widget from loading on Coming Soon or unlaunched sites. [#48890]
- Search: Bundle @wordpress/theme and @wordpress/private-apis inline in the dashboard build so it does not silently fail to load when those packages are not registered as WP script handles. [#48550]
- Settings REST API: Load the Monitor and Post by Email module classes on demand when updating their options, preventing a fatal on bulk settings updates while the module is inactive. [#49454]
- Sharing: Fix the Pinterest sharing button leading to a blank Pinterest page by using Pinterest's direct link sharing endpoint. [#49363]
- Shortcode embeds: Ensure the SoundCloud player iFrame is always correctly escaped. [#49315]
- Shortcodes: Fix query parameters such as playlist, autoplay, and poster to produce valid Archive.org embed URLs. [#49195]
- Shortcodes: Google Maps shortcode now preserves URL-encoded and HTML-encoded characters inside place names. [#48468] [#48495]
- Shortcodes: Prevent PHP warning when Mailchimp embed is malformed. [#48872]
- Social: Fall back to the site-wide social message template when no per-post share message is set. [#48606]
- Social: Fix PHP warnings on the front end of posts shared with the no link sharing option. [#49372]
- VideoPress: Fix admin page crash on video upload/delete when the free-plan upgrade nudge is shown. [#49340]
- VideoPress: Fix the "Add new video" button disappearing on the admin dashboard after the first video is uploaded. [#48690]
- VideoPress: Fix the post-connection redirect so the modernized dashboard returns users to the VideoPress page instead of a 404. [#49168]
- XML-RPC: Guard JSON API request parsing to avoid PHP warnings on non-scalar post bodies and failed signature verification. [#49334]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Abilities: Opt the Shortlinks, Sitemaps, and Newsletter abilities into the MCP tool surface (meta.mcp public tool). [#49113]
- Abilities: Register abilities under the WordPress core site ability category instead of plugin-scoped. [#48284]
- Abilities: Register `jetpack-monitor/get-monitor-status` and `jetpack-monitor/set-notifications` for WP 6.9+. [#48284]
- Abilities API: Register sitemaps reads and rebuild dispatch. [#48767]
- Abilities API: Register the `jetpack/get-connection-status` read ability from the Jetpack plugin. [#48735]
- Agents Manager: Extract into its own package from jetpack-mu-wpcom. [#49202]
- AI Sidebar: Surface a Review Mediator UI feature flag and an extension filter for the agentsManagerData payload. [#48409]
- Components: Use Link from `@wordpress/ui` instead of ExternalLink. [#48529]
- Composer: drop the automattic/jetpack-podcast dependency. The package is only consumed via jetpack-mu-wpcom and was never initialized from the Jetpack plugin. [#48907]
- Connection: Migrate connection test REST endpoints to the Connection package. [#49198]
- Dashboard: Remove translation wrappers from "Boost" and "CRM" product names in the at-a-glance dashboard. [#48520]
- E2E tests: Improve Sync cleanup and isolation. [#49346]
- E2E tests: Update encryption key. [#49115]
- Email Preview: Move the Akismet-based spam check outside Jetpack via the `jetpack_before_send_email_preview` action. [#49222]
- General: update composer.lock files. [#48743]
- Hello Dolly: Retire the legacy per-page `#dolly` color rules and normalize `.jetpack-admin-page #dolly` WPDS design token across admin pages. [#49402]
- Image Studio: Add site context to tracking data. [#49186]
- Infinite Scroll: Address PHP warnings. [#48868]
- Instagram Gallery Block: Prevent PHP warnings when cached object is malformed. [#49236]
- Internal: regenerate composer.lock to pick up the podcast package's new automattic/jetpack-connection dependency. [#48774]
- Jetpack Connection Health: Migrate tests from Jetpack plugin to Connection package. [#47837]
- JSON API: Add a REST-vs-XML-RPC body parity test helper plus an auto-discovering coverage test for REST-enabled GET endpoints, and a `context=edit` lock for `/posts`. [#49163]
- JSON API: Add unit tests for the REST-live `/sites/%s/users` endpoint, covering `callback()` shape, filtering/pagination, authorization, and REST-vs-XML-RPC param parity. [#49191]
- Modules abilities: Align the `jetpack` ability-category description and textdomain with the Connection package so the shared category definition does not drift between registrars. [#48735]
- Phan: Address `PhanPluginDuplicateConditionalNullCoalescing` violations. [#48887]
- Pinterest Block: Prevent PHP warning when block attributes are malformed. [#49290]
- Podcast: Add the new Jetpack Podcast package as a dependency. [#48556]
- Podcast Dashboard: Pull in the wp-build dashboard scaffold from the jetpack-podcast package. [#48557]
- Reader Chat: Mount the Agents Manager chat UI on public blog frontends, gated by the `jetpack_reader_chat_has_ai_features` filter. Adds a `reader_chat` site option exposed over REST so it can be toggled from wp-admin. [#48144]
- Reader Chat: Skip asset-cache unit tests when SCRIPT_DEBUG is enabled. [#49165]
- Remove redundant development and documentation files from the published plugin. [#49014]
- Scan: Register the new Scan wp-admin page package. No user-visible behavior change yet. [#48458]
- Search: Point the Performance page's "Manage Search settings" link at the Search dashboard's new `#/settings` hash route. [#49042]
- Sitemaps abilities: Simplify get-status output to reflect the child sitemaps actually present in the served `sitemap.xml`. [#48767]
- Sitemaps abilities: Use the core site ability category. [#48767]
- Story Block: Prevent PHP warning when handling an invalid media type. [#49294]
- Sync: Add test coverage for the newly synced Jetpack Search options. [#48945]
- Sync: Whitelist the `jetpack_social_message_template` and `jetpack_search_experience` options so they propagate to WordPress.com. [#48540] [#48638]
- Tests: cover the Search options that ship with the Search sync module's default-option whitelist. [#48745]
- Tests: drop a Related Posts ability assertion that fails on CI. [#48335]
- Update composer.lock files. [#49415]
- Updated WooCommerce Analytics package to version 0.16.5. [#49329]
- Update package dependencies. [#48329] [#48404] [#48405] [#48683] [#48689] [#48695] [#49012] [#49218] [#49379] [#49425]
- Verification Tools: remove trailing slash from meta void elements to conform with the HTML spec. [#48869]
- Widgets: Prevent a PHP error when Display Posts data is malformed. [#49295]

## 15.8 - 2026-05-05
### Enhancements
- Activity Log: Replace the external sidebar redirect with a native WP Admin page — search, activity type filter, sort, pagination, and a date-range picker. [#48244]
- Activity Log: Default the page to the Table layout, fix the free-tier upsell callout layout, and surface the disabled toolbar + disabled date-range picker on the free tier with upgrade tooltips. [#48418]
- Add MCP settings admin page and REST endpoint for managing external AI agent access to Jetpack AI. [#48048]
- Forms: Add `jetpack_forms_email_show_actions` filter to hide action buttons in notification emails. [#48262]
- Forms: Support granular date filter in inbox. [#46760]
- Make phone numbers in the Contact Info widget clickable on all devices, not just mobile. [#48374]
- Newsletter: Register Abilities API surface for module settings and subscriber stats on WP 6.9+. [#48356]
- Omnibar: Add wpcom/v2/admin-bar endpoint to fetch site's admin bar nodes. [#48320]
- Performance: Add early-return guard conditions to skip loading scripts and styles on pages where they are not needed. [#47495]
- REST API: Add `/sites/%s/plugins/replace` and `/sites/%s/themes/replace` endpoints for installing or overwriting a plugin/theme via zip upload. [#48293]
- Search: Add fallback image capability in expanded search. [#44657]
- Settings: Replace custom tab navigation with @wordpress/ui Tabs component for proper ARIA semantics, built-in overflow handling, and animated indicator. [#47940]
- Sites endpoint: Expose `jetpack_recovery_mode_status` option so callers can read recovery-mode state from WordPress.com. [#48254]
- Stats: Register abilities. [#48286]
- Subscriptions: Check email preview content with Akismet before sending to protect the mailer pipeline. [#48241]
- Top Posts block: Add `jetpack_top_posts_item_title` filter allowing customization of the posts' titles in the block. [#48209]

### Improved compatibility
- AI settings: Bundle WordPress private-apis and theme packages in the admin script so dependencies enqueue reliably on all hosts. [#48048]
- Componentry: Use WordPress admin theme color variable instead of hardcoded color for text input focus state. [#47317]
- Tested up to WordPress 7.0. [#48114]
- Update purchases endpoint from v1.1 `/sites/$site/purchases` to v1.2 `/upgrades?site=$site`. [#48035]

### Bug fixes
- AI: Change admin page slug from 'ai' to 'jetpack-ai' to avoid conflicts with the WordPress core AI plugin. [#48483]
- AI Site Logo extension: Fix static import of @wordpress/edit-post that was breaking the P2 frontend block inserter. [#47987]
- Fix taxonomies endpoint returning error when number parameter exceeds 1000. [#48070]
- Forms: Fix the Form block not being usable when the Blocks module is inactive. [#48037]
- Newsletter: Fail silently on email stats fetch errors in the editor and skip the fetch for drafts so timeouts no longer flash as errors in Gutenberg. [#48002]
- oEmbed: Prevent PHP warnings when a registered provider is malformed. [#48077]
- PayPal Payments Button: Fix escaping issue for stacked payments buttons. [#47761]
- Paywall: Subscribers can now access tier-gated posts regardless of plan price. [#48373]
- Settings: Show an empty state when search returns no matching settings. [#48102]
- Subscriptions: Avoid conflicts in the block editor when editing custom post types. [#47876]
- Subscriptions: Prevent warning when $post global is malformed. [#48074]
- Sync: Increase lock time tolerance in tests. [#48078]
- WordAds: Prevent PHP warning when headers are already sent. [#48073]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Abilities API: Register `jetpack/get-modules` and `jetpack/set-module-status` for WP 6.9+. [#48278]
- Adopt the shared Jetpack `admin-page-layout` on the Jetpack Network Admin pages (Sites and Settings). [#48109]
- AI Assistant: Add an "Update on Write Brief (Beta)" link in the sidebar when Write Brief is disabled. [#47947]
- AI Assistant: Disable the "Correct spelling and grammar" toolbar option by default. It can be re-enabled via the `ai_correct_spelling_enabled` filter. [#47916]
- AI Assistant: Add Jetpack AI sidebar that loads Agents Manager from the widgets.wp.com CDN (gated by the `jetpack_ai_sidebar_enabled` filter that defaults to false). [#47730]
- AI MCP settings: Add activity log link and Tracks analytics events (jp_mcp_settings_viewed, jp_mcp_enabled_toggled, jp_mcp_allowlist_updated). [#48298]
- Componentry: Replace Chip and custom Recommendations "New" pill with Badge from @wordpress/ui. [#48162]
- Discussion Settings: Import ToggleControl directly from @wordpress/components. [#48190]
- Email Preview: Avoid unconditional require_once and file loading in the REST API endpoint to prevent unnecessary file loading and hook registration on every request. [#48316]
- Google Fonts: Update module description to note native WordPress support. [#48216]
- Guidelines CPT: Whitelist _guideline_ meta keys for use on WordPress.com sites. [#48212]
- Image Studio: Add isDevMode property to imageStudioData for dev/test environment detection. [#48084]
- Improve author Gravatar URLs by converting email-based or no-login URLs to hashed versions. [#48309]
- Internal: Migrate the connection banner Notice to @wordpress/ui. [#48173]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- ModuleToggle: Import ToggleControl from @wordpress/components instead of @automattic/jetpack-components. [#48197]
- Monetize settings: Import ToggleControl from @wordpress/components instead of @automattic/jetpack-components. [#48207]
- Newsletter: Remove the old Jetpack Settings newsletter UI and redirect old route to the new Jetpack > Newsletter settings page. [#48092]
- Omnibar: Do not send response buffer from the admin-bar endpoint. [#48342]
- Omnibar: Preserve original node ordering. [#48354]
- Plugin Search Hints: Use Core colors. [#48470]
- Remove New badges from the writing settings and recommendations screens. [#48174]
- Remove the unused Title_Optimization_Ability stub. [#47730]
- REST API: Defer loading of helper classes in Top Posts, Podcast Player, and Instagram Gallery endpoints until callbacks are invoked, reducing overhead on unrelated REST requests. [#48327]
- REST API: Expose `apm_enabled` via the GET site endpoint's `?options=` query param. [#48366]
- SAL: Add `has_password` field to post API response. [#47938]
- Settings: Import RadioControl and ToggleControl directly from @wordpress/components. [#48170] [#48177] [#48179] [#48186] [#48189]
- Unify loading indicators to use the WordPress Core Spinner across all contexts. [#47451]
- Update dependencies. [#48138]
- Update Forms e2e test to use explicit inner blocks for compatibility with Central Forms Management. [#47826]
- Update package dependencies. [#47102] [#47890] [#47907] [#47998] [#48064] [#48106] [#48141] [#48302]
- VideoPress storage meters: Replace custom Jetpack ProgressBar with @wordpress/components ProgressBar. [#48191]

## 15.7 - 2026-04-08
### Major Enhancements
- Jetpack AI Image Generation & Editing: Evolve & enhance Jetpack AI Image Generation. [#47829]

### Enhancements
- Admin Menu: Add Upgrade Jetpack menu item for free users. [#47418]
- Admin Menu: Reorder menu items so that links opening in new windows appear last. [#47417]
- Forms: Add logged-in user display name and ID to form submission emails and response sidebar. [#47652]
- Network Admin: Update UI. [#47912]
- Newsletter: Add "Send newsletter by default" setting. [#47564] [#47565]
- Newsletter: Hide settings tab and redirect to new settings page when WP Admin newsletter settings are enabled. [#47347]
- QR Post Code: Use site icon (favicon) instead of site logo for better rendering in the QR code center area. [#47433]
- SEO: Add Canonical URLs toggle to the Traffic settings page. [#47364]
- Settings: Modernize page UI. [#47490] [#47656] [#47942]
- Sync: Improve checksum performance for meta tables. [#47579]
- Update admin page footer with Products and Help navigation links. [#47840]

### Improved compatibility
- Comments: Remove resource hints for outdated gravatar domains and use secure.gravatar.com instead. [#47695]
- External Media: Ensure that the new WordPress "Embed video from URL" option appears in the Cover block options alongside Jetpack's External Media options. [#47819]

### Bug fixes
- AI Assistant: Prevent modal shaking from when content streams in. [#47616]
- Canonical URLs: Fix flaky author archive canonical URL resolution on WordPress trunk. [#47384]
- Forms: Ensure number field min and max values display in the UI after page reload. [#47511]
- Forms: Only show form blocks under the "Forms" category of the block inserter. [#47614]
- Google Search Preview: Ensure site icon is shown on all sites. [#47551]
- Image Compare Block: Fix disappearing link toolbar when highlighting caption text to add a hyperlink. [#47197]
- Map block: Fix markers displaying as bullet points on Simple sites. [#47586]
- Newsletter: Fix "email sent" confirmation to show "all subscribers" when post had paywall block and was emailed to everyone. [#47629]
- Newsletter Email Status: Add per-post access control to the newsletter email sent status endpoint. [#47778]
- SEO: Prevent PHP warnings when handling malformed data. [#47804]
- SEO: Restore the Optimize SEO panel to the Jetpack sidebar alongside document settings. [#47318]
- Settings: Add bottom border to the masthead header. [#47425]
- Sharing: Prevent warning when handling malformed data. [#47805]
- Social: Fix slow page loads due to Social Image generation. [#45863]
- Sync: Prevent incremental sync for posts with unregistered post types. [#47580]
- Update AI form assistant to detect and create `core/button` blocks instead of `jetpack/button`. [#47438]
- WAF: Fix issue that potentially allowed bypassing WAF rules. [#47692]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add memberships_gift_is_sandboxed to the Jetpack sync post meta whitelist so gifting works on self-hosted Jetpack sites. [#47715]
- Add missing newsletter post metas to sync whitelist. [#47560]
- Admin Page: Restore border on header component. [#47425]
- AI Assistant: Disable the Write Brief (Breve) proofreading feature by default. It can be re-enabled via the 'breve_enabled' filter. [#47914]
- API: Allow `is_garden` and `garden_name` fields to be returned by /me/sites requests by non-member users. [#47211]
- Application Passwords: Allow authenticating VideoPress AJAX actions via application passwords. [#45220]
- Backup: Use core components for storage popover. [#47448]
- Block Notes: Add Block Notes as a standalone Jetpack extension plugin. [#47296]
- Block Notes: Temporarily disable feature to prevent expensive API calls on every Gutenberg page load. [#47976]
- Block Notes: Update enablement logic to use AI feature checks and gate feature behind a paid Jetpack AI plan. [#47810]
- Brute Force Protection: Update error when module can't be activated. [#47660]
- Build: Sync Social Logos font from @automattic/social-logos. [#47753]
- Display MCP client actor on backup undo card and backup card attribution. [#47429]
- Donations: Use the core WordPress spinner component. [#47467]
- Editor: Fix plan upgrade notice for Simple sites. [#47543]
- Enable Image Studio for Big Sky and CIAB sites regardless of Jetpack AI enabled status. [#47572]
- Extract the Onboarding E2E utility for re-usability. [#47407]
- Fix flakiness in tests. [#47410]
- Fix PHPDoc type for deprecated `videopress_prepare_attachment_for_js` wrapper. [#47358]
- Fix TypeScript errors detected by `tsgo`. [#47423] [#47426]
- Fix upgrade menu item color on problematic admin color schemes. [#47903]
- Forms: Fix admin page header CSS specificity to prevent style conflicts. [#47313]
- Forms: Use title header on top-level dashboard pages. [#47446]
- Image Studio: Enable if BigSky is enabled. [#47533]
- Improve disabled newsletter notice copy for private sites not set for coming soon. [#47583]
- Improve string output handling. [#47636]
- Mark all methods in the `Jetpack_PostImages` class as deprecated in favor of the Post_Media package's `Images` class. [#47376]
- Migrate Settings page header to unified header pattern and left-align navigation tabs. [#47313]
- Module list: Ensure capitalization is consistent. [#47843]
- Newsletter: Default the jetpack_wp_admin_newsletter_settings_enabled filter to true and hide the old settings tab when the new settings page is active. [#47750]
- Newsletter editor panel: Update to reflect previous email sends and update copies. [#47301]
- Remove header border-bottom from the admin page for a cleaner unified header appearance. [#47313]
- Remove memberships_gift CPT, replaced by COMPS on WordPress.com. [#47859]
- REST API: Add big_sky_enabled field to the site endpoint response. [#47690]
- Social: Remove post publish review prompt. [#47650]
- Subscriptions: Update panel name to include Jetpack branding. [#47857]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Sync: Add unit test. [#47634]
- Sync: Add 'note' to the default whitelisted comment types. [#47746]
- Update dependencies. [#47472]
- Update design of the sidebar upsell. [#47909]
- Update package dependencies. [#47496] [#47499] [#47505] [#47684] [#47799] [#47818] [#47825] [#47899]
- Update subscribers affirmation copies for newsletters "will send to" message to better include access and categories both, and remove misrepresentative numbers. [#47605]
- Update sync user test assertion to expect 0 instead of false for reassigned user ID, matching the $reassign hook parameter now used directly. [#47658]

## 15.6 - 2026-03-03
### Enhancements
- AI Assistant: Add `jetpack_ai_assistant_generation_complete` action hook for cross-package communication. [#47267]
- AI Sidebar: Add `jetpack.ai.imageGenerationHandler` filter to allow external plugins (e.g. Image Studio) to replace the built-in AI image generation flow for the "Get Featured Image" entry point. [#47124]
- Block Editor: Make Jetpack logo display behavior consistent across SEO and AI panels. Logo now appears in global contexts (document settings, pre-publish, post-publish) but not in the Jetpack sidebar. [#47094]
- Form Notifications: Add new HTML email template design with respondent info header, metadata section, and improved action buttons. [#47022]
- Forms: Allow Accordion, Details, and Icon blocks in forms, and Icon block to be added inside the file upload dropzone. [#47121]
- Forms: Allow customizing other option in radio field. [#46461]
- Forms: Allow filtering Forms dashboard URL. [#47039]
- Forms: Create new forms in same tab. [#47098]
- Forms: Render images from image select fields on email notifications. [#47160]
- Forms: Replace dashicon with SVG icon and add tooltip to admin bar "Form Responses" link. [#47120]
- Forms: Update response sidebar styles. [#46929]
- Forms: Use integer format for response count in dataviews. [#47381]
- Image Studio: Add Image Studio plugin support to block editor and media library. [#47063]
- Post Images: Add `jetpack-ignore-thumbnail` CSS class and `jetpack_postimages_exclude_image` filter to exclude specific images from post image discovery. [#47183]
- Reader: Add Discover card to Reader settings page to highlight feature benefits. [#47089]
- SEO: Add Canonical URLs module for archive pages to prevent duplicate content in search engines. [#47234]
- SEO: Add social link previews to the SEO tools UI. [#47142]
- Site: Ensure `is_garden` is included in default site fields for server-side rendering. [#47123]
- Social: Add visual dot to active connection in preview modal. [#47218]
- Sync: Add `clear-queue` REST endpoint to allow clearing a Sync queue. [#47303]
- Update external menu links to display an arrow indicator for improved performance and a more modern appearance. [#47076]
- VideoPress: Accept SRT subtitle files for upload alongside VTT. [#46978]
- WordPress.com Reader: Add new option to show a link to the WordPress.com Reader in the admin bar. [#46781]
- WordPress.com Reader: Automatically enable the admin bar link on sites newly connected to WordPress.com. [#47033]

### Bug fixes
- AI Assistant: Restore Jetpack logo in pre-publish panel where branding is not otherwise apparent. [#47081]
- Block Editor Assets: Fix Gutenberg asset detection when assets are served from a CDN. [#47072]
- Forms: Create new form pages without a placeholder title. [#47383]
- Forms: Fix duplicate title in plain text form submission notification emails. [#47291]
- Forms: Fix extra margin on badges in the forms dashboard. [#47377]
- Forms: Fix IP address lookup link in response inspector. [#46969]
- Forms: Prevent fatal error when rendering image-select fields with invalid image payloads. [#47236]
- Full Sync: Fix chunk size adjustment when sync is stuck to correctly preserve adjusted chunk size and stuck count across invocations. [#47293]
- Image Studio: Fix console warnings. [#47353]
- Sharing: Fix LinkedIn sharing by updating to the current share URL endpoint. [#47008]
- Sharing: Remove Pocket sharing button. [#46879]
- Shortcode embeds: Improve handling of YouTube shorts in embeds. [#47156]
- Slideshow: Fix an issue with sizing when images are lazily loaded. [#46924]
- Slideshow: Fix doubled navigation arrows. [#47262]
- Slideshow block: Fix further issues with aspect ratio. [#47225]
- Social: Fix Threads social preview for posts with gallery. [#47322]
- Social: Fix Tumblr preview to prioritize custom message when it is set. [#47075]
- Social: Refresh plan features on post-checkout redirect. [#46961]
- Social Icons: Update documentation links for available icons. [#46391]
- Subscriptions: Stop appending the “View post … subscribe” message to post excerpts in subscription emails. [#47311]
- Subscriptions Block: Make excerpt filter more broad. [#46599]
- Sync: Fix sync health check to verify queue size and lag before allowing status to be set to `in_sync`. [#47323]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin: Remove default WordPress footer on Jetpack admin pages. [#46876]
- Admin dashboard: add new "Reader" section. [#46779]
- Admin Menu: Add `inlineIcon` support to the admin-menu REST endpoint. [#47146]
- AI: Remove Chrome AI built-in API experiment code. [#46896]
- AI Assistant: Remove Jetpack logo from Improve with AI panel in the Page sidebar. [#47040]
- Compatibility: Clean up deprecated CSS. [#47067]
- Cover RESTful JSON API with unit tests. [#46940]
- Cover the JSON API posts endpoint with unit tests. [#46939]
- Hide backup and restore messaging on non-Business WPCom plans. [#47227]
- Image Studio: Enqueue string translations for non-English locales. [#47215]
- Image Studio: Only enable when AI features are available. [#47315]
- Internal: Add unit tests for MCP actor fields in sync listener. [#47244]
- Janitorial: Clean up to-test.md. [#46943]
- Move IDC stats from Jetpack plugin to connection package. [#46967]
- Newsletters: Add JP branding to dashboard widget. [#47387]
- Recommendations: Drop redundant PNG fallback images in favor of WebP, reducing plugin zip size by ~7 MB. [#47071]
- Reduce plugin zip size by converting vendored package images from PNG to WebP. [#47083]
- Remove Jetpack header from Settings => Sharing on WPCom sites. [#47221]
- Remove Summer Special references and clean up code. [#46850]
- Remove `baseUrl` from `tsconfig` for `tsgo` migration. [#47374]
- Replace `Jetpack_PostImages` usage with the new `Post_Media` `Images` class. [#47249]
- SEO: Move the Optimize SEO panel from the Jetpack sidebar to the document settings panel. [#47045]
- Sync: Add per-request in-memory cache in the Listener to reduce `get_transient` calls during action queue checks. [#47282]
- Sync: Store `last_item` in status to improve Full Sync performance. [#47292]
- Twitter Cards: Deprecate `Jetpack_Twitter_Cards` class in favor of `Automattic\Jetpack\Post_Media\Twitter_Cards`. [#47169]
- Update package dependencies. [#46936] [#47002] [#47021] [#47099] [#47131] [#47173] [#47247] [#47285] [#47288] [#47300] [#47371]
- VideoPress: Improve attachment details display with proper i18n support and WordPress core styling. [#46458]
- WordPress.com Reader: Load feature in new module. [#46783]

## 15.5 - 2026-02-03
### Major Enhancements
- General: Update minimum WordPress version to 6.8. [#46801]

### Enhancements
- Add Jetpack Protect details page for users without the dedicated Jetpack Protect plugin. [#46630]
- Command Palette: Add site switcher command to quickly switch between WordPress.com connected sites. [#46342]
- Forms: Add form editor. [#46444]
- Forms: Add ref attribute support for the form block. [#46555]
- Forms: Add single forms screen. [#46767]
- Forms: Allow merging two options together with backspace. [#46507]
- Forms: Display star and heart rating icons on form submission confirmation page. [#46679]
- Forms: Make form webhooks generally available. [#46422]
- Forms: Update DataViews header and filters. [#46732]
- IDC: Add revalidation of IDC. [#46268]
- Instant Search: Show WooCommerce product filters in filter widget. [#46373]
- Likes: Add minified build for CSS. [#46750]
- Likes: Display a notice to block theme users explaining they can add the Like block directly in the site editor instead of enabling the legacy feature. [#46726]
- Likes: Enable CSS inlining. [#46745]
- My Jetpack: Check red bubble notifications async when cache is not available. [#46396]
- Sharing: Improve accessibility of sharing button texts by removing "Click to" prefix. [#46583]
- Social: Gate per-network customization behind paid features. [#46740]
- Social: Mark new connections as shared by default for privileged users. [#46796]
- Social: Refactor share status UI to use Notice component. [#46673]
- Social: Show a snackbar while sharing is in progress. [#46672]
- Social: Use fallback avatar for Jetpack Social connection icons. [#46677]

### Bug fixes
- About Page: Fix plugin icon positioning and sizing. [#46610]
- AI Assistant: Fix markdown rendering in feedback sidebar to properly display bold text, lists, and other formatting. [#46718]
- AI Search: Prevent AI Search from disappearing when returning certain responses. [#46476]
- Contact Form: Fix checkbox field value not being properly output in the classic editor form builder. [#46354]
- Copy Post: Copy Gutenberg Footnotes block content when duplicating posts. [#46715]
- Forms: Fix date exports. [#46445]
- Forms: Improve VoiceOver for form submissions. [#46707]
- Google Fonts: Prevent Gutenberg 22.4+ from printing all registered fonts. [#46734]
- Shortcode: Fix broken YouTube URL on the classic editor. [#46433]
- Site Switcher: Fix partial keyword matching so typing 'swit' shows 'Switch to...' results in the command palette. [#46766]
- Slideshow: Ensure slideshows do not stretch to parent container width on mobile if no list height is set. [#46450]
- Social Previews: Use fallback image when social preview profile picture fails. [#46674]
- UI: Prevent social modals in editor from stretching too wide on large screens. [#46400]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Comments API: Use end-user's IP-address for JSON API requests. [#46494]
- Disable buttons on VideoPress block renders that require an upgrade to function. [#46822]
- E2E: pre-build number-formatter package in E2E run. [#46586]
- Forms: Fix block styles not loading in CIAB environment. [#46643]
- Forms: Update E2E test to match new form submission confirmation heading. [#46521]
- Gate donations block behind conditional features. [#46499]
- Gate payment buttons block behind conditional features. [#46513]
- Gate PayPal payment buttons block behind conditional features. [#46536]
- Newsletter: Work on new UI, not available yet. [#46470]
- Newsletters: More work on the WIP new settings screen. [#46471]
- Podcast player email rendering: Use audio block rendering and link to post. [#46768]
- Reader: Fix post embed previews not displaying correctly when reposting from Reader. [#46522]
- Remove experimental Math (LaTeX) block. [#45746]
- Render slideshow block as core gallery block in emails. [#46624]
- Social: Update social post preview modal height. [#46882]
- Switch Site command: Disable for now - note this was never included in a jetpack-plugin release. [#46855]
- Tests: Add coverage for modules added to sync configuration mid-progress. [#46475]
- Update composer lock following Publicize changes. [#46516]
- Update dependencies. [#46456] [#46467] [#46489] [#46512]
- Update package dependencies. [#46647] [#46691] [#46716] [#46785] [#46854]

## 15.4 - 2026-01-06
### Enhancements
- External media: Add replace flow support. [#45841]
- Forms: Add filter to hide integration icons. [#46188]
- Forms: Add integrations display filters. [#46156]
- Forms: add list view sidebar for easier field management. [#46403]
- Forms: support Math and Code blocks inside forms. [#46421]
- Forms: Use entire button area for selecting multi-select options. [#46263]
- Social: Improve social preview for LinkedIn and Tumblr. [#46364]
- Social: Reuse AI image generation in media section. [#46147]

### Bug fixes
- AI Assistant: disabled Write Brief functionality for non-English sites. [#46390]
- AI Assistant: Fix product page URL for Simple sites to use jetpack.com instead of My Jetpack. [#46358]
- Forms: Ensure submission summary is contained within 100% width. [#46264]
- Forms: Fix validation accessibility. [#46275]
- Forms: Remove the classic Admin initialization call. [#46254]
- Forms: Strip HTML from styled labels in error summary. [#46319]
- Jetpack settings: Avoid deprecation notices when loading Settings screen or Debugger screen. [#46283]
- Scan: Replace inline onclick handler with target="_blank" for CSP compliance in admin bar notice. [#46340]
- Social: Fix connections management modal not opening from pre-publish panel. [#46316]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add or remove features to plans for a future experiment. [#46285]
- Add the new media selection UI for Social. [#46085]
- Allow uploads without VideoPress enabled [#46425]
- Clean up the logic for admin page access for Social as the settings page is now widely available. [#46386]
- Development Mode: Remove references to previously removed code. [#46231]
- Ensure proper flags are used with `json_encode()`. [#46117]
- General: Replace uses of confusing `esc_js()` function with clearer code. [#46229]
- Hides some SEO features for WPCOM users without the correct plan [#46357]
- Janitorial: emptied out to-test.md. [#46221]
- JSON API: Add an error check in taxonomy update endpoint. [#46359]
- OG tags: use media-only Jetpack_Media_Summary::get [#46094]
- Tests: Check the publish post action exists, but is not necessarily the last action. [#46105]
- Tests: Update sync tests to allow for actions occurring after post publish. [#46236]
- Update package dependencies. [#46244]
- Update the @automattic/social-previews dependency source to the monorepo. [#46313]
- Update the URL for Instagram support article. [#46405]

## 15.3.1 - 2025-12-04

- Forms: Use the correct case on cipher names. [#46189]

## 15.3 - 2025-12-03
### Enhancements
- Forms: Add browser info to the form response email notification. [#45710]
- Forms: Add form response webhook support. [#46059]
- Forms: Add integrations to dashboard mobile menu. [#45744]
- Forms: Add keyboard navigation to go through reponses quickly. [#45811]
- Forms: Add WordPress Abilities API integration for form submissions management and integrations access. [#45998]
- Forms: Change integrations modal width. [#45855]
- Forms: Improve MailPoet subscriber handling. [#45905]
- Forms: Improve name variation handling. [#46054]
- Forms: Remove related-posts from API calls. [#45928]
- Forms: Update dashboard header buttons. [#45983]
- Forms: Use core WP colors for basic primitive components such as buttons at Forms dashboard. [#45845]
- Forms: Use first/last name for author. [#45944]
- Premium Content Block: Added email rendering callback. [#46006]
- Social: Improve auto-share UI in the editor by streamlining the notices and descriptions. [#45970]
- Social: Improve the sidebar by making titles more descriptive and combining sections. [#46007]
- Social: Update the connections list in the editor to a vertical toggle list with labels and icons. [#45939]

### Improved compatibility
- Replace icons removed from @wordpress/icons with alternatives. [#45760]

### Bug fixes
- Cookies & Consents Banner Widget: ensure form headings are properly displayed. [#46144]
- Fix a compatibility bug with the Gutenberg plugin. [#45967]
- Forms: Do not link to empty source link. [#46133]
- Forms: Ensure we show duplicate form field values on export. [#45809]
- Forms: Fix integrations modal flash. [#45775]
- Forms: Fix name variation isActive setting. [#46028]
- Forms: Fix the flickering between the sidebar loading on different browser widths.
- Forms: Reject form submissions when the parent post/page with the form has been deleted or is no longer published. [#46103]
- Forms: Remove clashing between meta dn field names on export. [#46130]
- GifBlock: Ensure url is not reset when publishing post. [#45900]
- Google Docs: Ensure that slides/sheets embeds render on the front-end. [#45776]
- GSheets embed: Give time for the iframe to finish before showing an error. [#46109]
- My Jetpack: Fix expiring renewal prompt to show all products. [#45995]
- Remove `getIconColor` functions for block icons. [#45992]
- Restrict inline file preview to only image formats and PDFs, force download for other file types for security.
- Social: Fix connection icon not reflecting the change when profile picture is updated. [#45937]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- About page: Remove Co-Authors Plus from and add ActivityPub to list of featured plugins. [#45792]
- Blocks: Add filter to disable Jetpack block collection in editor. [#46077]
- Editor assets endpoint: Filter returned assets with exclude query parameter. [#45715]
- Editor assets endpoint: Mitigate hook errors originating from plugins referencing conditionally defined functions via `is_admin()`, which is false for the REST API. [#45924]
- Editor assets endpoint: Refactor to reduce complexity. [#45714]
- Improve PHP 8.5 compatibility. [#45771]
- Jetpack AI: Remove tooltip for reading grade score. [#45847]
- Likes: Update filter docblock formatting. [#46009]
- Media Summary: Allow skipping excerpt and text counts. [#46091]
- Newsletters: Add skeleton for new settings screen. [#46049]
- Phan: Address PhanPossiblyUndeclaredVariable violations. [#45911]
- Podcasts block: Prevent warnings when podcast content is malformed. [#46083]
- Shortcodes: Extract the jmpress.js dependency into pnpm. [#45707]
- Tests: Ensure PHP 8.5 compatibility. [#45769]
- Updated Jetpack sidebar labels for post editor sidebar. [#46098]
- Update Jetpack notifications script tag to use wp_print_inline_script_tag. This allows for injection of a nonce attribute and CSP compatibility. [#45878]
- Update package dependencies. [#45737] [#45756] [#45758] [#45915] [#45958] [#45961] [#46072] [#46079] [#46143]
- Update Social preview to show title as well with the preview. [#45938]
- Update to-test.md file. [#46042]

## 15.2 - 2025-11-04
### Enhancements
- Forms: Add browser info to form responses exports. [#45709]
- Forms: Add emoji flag to the response email next to the IP address. [#45645]
- Forms: Add first and last name variations. [#45517]
- Forms: Add flag next to the IP Address. [#45643]
- Forms: Add integrations store. [#45372] [#45432]
- Forms: Add new integrations list component. [#45648]
- Forms: Add notification settings panel. [#45396]
- Forms: Add read and unread state for new form responses. [#45350]
- Forms: Add required indicator settings and make forms with a single input required by default. [#45300]
- Forms: Add shared ConsentToggle component. [#45556]
- Forms: Add the IP address as the default field in the responses dashboard. [#45704]
- Forms: Add time field. [#45665]
- Forms: Avoid typographic orphans in Forms panels in editor. [#45455]
- Forms: Disable Jetpack CRM integration by default. [#45667]
- Forms: Enable forms push notifications functionality. [#45682]
- Forms: Hide Google export card if disabled. [#45375]
- Forms: Improve the performance of loading the form responses. [#45565]
- Forms: Link IP to lookup service. [#45653]
- Forms: merged email and push notification settings panels. [#45548]
- Forms: Release Image Select Field to production. [#45577]
- Forms: Remove Inbox view action for desktop and leave it just for mobile. [#45444]
- Forms: Reorganize settings to a single panel for rating, slider and phone fields. [#45196]
- Forms: Start storing the country_code based on the IP with the form responses. [#45599]
- Forms: Update "Action after submit" sidebar section. [#45502]
- Forms: Update Inbox empty state notices. [#45421]
- Instant Search: Add global WooCommerce Product Attributes as filter options. [#45416]
- Instant Search: Fix issue where Safari's 'Use advanced tracking and fingerprinting protection' setting breaks Search. [#45588]
- Don't translate product names. [#43961]
- Sharing Buttons block: Update Reddit logo to match updated design. [#45484]
- Sitemaps: Use XMLWriter by default for more performant sitemap generation. [#45527]
- Subscription forms: Provide autocomplete attribute for email fields, to help with filling in email addresses. [#44929]

### Improved compatibility
- Custom post types: Ensure features remain available when theme support is added. [#45407]
- Forms: Remove Creative Mail promotion. [#45524]
- Tested up to WordPress 6.9. [#45571]

### Bug fixes
- Forms: Fix a bug where ther responsive modal is not able to be closed. [#45541] [#45557]
- Forms: Fix textarea submission on enter. [#45602]
- Forms: Fix where notices show up so they don't overlap the bottom action bar. [#45616]
- Forms: Prevent the required text from being removed from required fields when creating a form from a pattern. [#45495]
- Forms: Reset the selection on tab switch in dashboard. [#45543]
- Forms: Send emails to the author of the form only if they are able to edit it. [#45515]
- Forms: Simplify the selection on the responses dashboard so that it changes every time to only the valid set of items. [#45618]
- Forms: Stop preloading the integrations endpoint. [#45558]
- Forms: Store the feedback source info with more context. [#45231]
- Instant Search: Handle browser privacy settings stripping out the search query value. [#45533]
- Maps Block: Fix compatibility with MapKit JS version 5.80.0+. [#45476]
- My Jetpack page: Fix visual compatibility issue with Hello Dolly plugin. [#45474]
- Newsletter: Update wording to clarify how the reply-to settings can be used. [#45368]
- Podcast feed: Prevent fatals when content is empty. [#45498]
- Related Posts: Prevent PHP errors when settings are malformed. [#45538]
- Slideshow block: Ensure image size selection is correctly reflected in editor at all times. [#45500]
- Stats: Prevent fatal when chart response is invalid. [#45496]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- API: Ensure API root is set prior to usage. [#45708]
- Blaze: Hide module toggle on WordPress.com sites. [#45499]
- Calendar Reader: Remove debugging statement added to bypass caching. [#45671]
- Comment likes: Prevent PHP warnings if site URL is invalid. [#45420]
- Editor assets endpoint: Mock current screen to avoid fatal errors from plugins/themes. [#45617]
- External media: Prevent site editor performance issues by bringing back previous script enqueue approach. [#45546]
- Fix duplicate tracking event for carousel. [#45720]
- Flex sites: Return the `is_wpcom_flex` flag from the sites API for deleted sites. [#45719]
- Flex sites: Return the `is_wpcom_flex` flag from the sites API. [#45395]
- Forms: Add browser info to form responses detail view. [#45674]
- Forms: Fix plugin activation state. [#45471]
- Forms: Remove unused `hasAI` from config. [#45522]
- Forms: Remove unused `useFormsConfig` hook. [#45554]
- Forms: Strip period from Terms submission label on the post-submission page. [#45509]
- Phan: Address PhanRedundantCondition, PhanRedundantArrayValuesCall, and PhanPluginRedundantAssignment violations. [#45681]
- Post Images: Ensure type is WP_Post before treating it as a post. [#45623]
- Prevent PHP error when handling malformed style source. [#45621]
- Remove incorrect comment. [#45724]
- Shortcodes: Fix JS error in presentation shortcode. [#45701]
- Slideshow block: Fix sizing for lazy-loaded images. [#45164]
- Sync: Handle lazy-loading of `WP_User` object properties. [#45450]
- Tests: Update WooCommerce sync related tests to account for whitelisting order item meta. [#45684]
- Update package dependencies. [#45478] [#45652] [#45676] [#45677]

## 15.1.1 - 2025-10-10
### Bug fixes
- Asset CDN: avoid errors when we do not receive valid information about a plugin from WordPress.org. [#45387]

## 15.1 - 2025-10-08

- Testimonials: Prevent warning when custom post type is not registered.

### Enhancements
- Forms: Add hidden field. [#45104]
- Forms: Add hidden input field block. [#44079]
- Forms: Add integrations permissions check. [#45063]
- Forms: Add new block toggle to skip saving form submisions on WP Admin. [#45072]
- Forms: Add preloaded config endpoint. [#45091]
- Forms: Add scheduled deletion for submissions that skip the submission's inbox and are stored as temporary feedback. [#45178]
- Forms: Add setting to enable or disable email notifications for form submissions. [#45230]
- Forms: Allow enabling integration by default. [#45201]
- Forms: Improve preloading for endpoints. [#45362]
- Forms: Improve supported integrations filter. [#45123]
- Forms: Make rating and slider fields available to self-hosted users. [#45094]
- Forms: Phone field can now contain a country selector combobox. [#45120]
- Forms: Rename 'Manage responses' forms sidebar block panel to 'Responses storage'. [#45228]
- Forms: Return integration titles from endpoint. [#45151]
- Forms: Use localized number format for number of responses shown. [#45326]

### Improved compatibility
- Change the location of the Jetpack -> Stats submenu item to a new top-level admin menu item called "Stats". [#44524]
- Cookie Consent Block: Ensure we always have a default set of colors to style the block when theme colors are not available. [#45287]
- Forms: Add integrations feature flag. [#45037]
- Site Accelerator (Image CDN): Add support for images added via Breakdance blocks. [#45059]

### Bug fixes
- AI Assistant: Fix spacing on Forms block. [#45143]
- Cookie Consent Widget: Ensure the default widget text can be translated. [#45367]
- Forms: Don't override field labels on transforms. [#45281]
- Forms: Fix MailPoet string warning. [#45114]
- Forms: Fix missing REST attributes. [#45274]
- Forms: Fix slider min/max editing. [#45219]
- Forms: Fix slider value position. [#45218]
- Resolve conflict with WordPress 6.7.3. [#45320]
- Sharing: Fix Facebook sharing URL. [#45083]
- Widget Visibility: Prevent PHP error under specific block conditions. [#45087]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add MCP abilities title to site settings. [#45064]
- Admin Menu: Show `wp-admin` menu of self-hosted Jetpack sites in Calypso. [#45336]
- Block editor: Update allowed block types for the mobile editor. [#45039]
- Editor assets endpoint: Allow all `jetpack/contact-info` inner blocks. [#45252]
- Editor assets endpoint: Enforce absolute URLs to mitigate failed requests from client origins. [#45319]
- Editor assets endpoint: Optimize URL processing. [#45358]
- Forms: Track form submission failure. [#45090]
- Garden Sites: Exposes the `garden_is_provisioned` flag on the site endpoint. [#45321]
- Garden Sites: Expose the Garden flags and information on the site endpoint. [#45107]
- Integrate calls to add and remove the proxy speed module in Jetpack plugin initialization and deactivation processes. [#45243]
- Internal updates.
- Prevent a PHP error when fetching a non-existing menu in JSON API. [#45147]
- Sharing: Prevent PHP warnings when dealing with unexpected data. [#45165]
- Shortcodes: Load Recipe dependency via PNPM. [#45089] [#45134] [#45140]
- Show all sharing settings on WordPress.com Simple sites even when using a block theme so that the sharing buttons filter can be disabled. [#45176]
- Subscribe and Button blocks: Add email rendering for the WooCommerce Email Editor. [#45006]
- Subscriptions: Always link to WP Admin in Newsletter widget. [#45180]
- Tiled Gallery: Improve editor animation performance by removing loading animations when possible. [#45344]
- Update package dependencies. [#45027] [#45096] [#45097] [#45127] [#45128] [#45173] [#45200] [#45229] [#45298] [#45299] [#45334] [#45335]
- Widgets: Prevent PHP warnings. [#45185] [#45327]
- Wrap upgrade nudge with span due to an ongoing Gutenberg issue where link clicks are not captured unless wrapped. [#45288]
- Writing Settings: Add Mailchimp connection. [#44999]

## 15.0 - 2025-09-04
### Enhancements
- Add LaTeX block (Beta) to render mathematical formula. [#44895]
- Blocks: Update JavaScript to be non-render blocking. [#44791]
- Carousel: Fix crashes on large galleries and reduce server requests by preloading only adjacent images instead of all at once. [#44612]
- Disallow inserting Simple Payments block via inserter. [#44724]
- Enable Settings > Sharing WP Admin page and ensure all relevant links point to this page. [#44706]
- Forms: Add MailPoet integration. [#44831] [#44930]
- Forms: Add new Time field. [#44272]
- Forms: Add `has_field_type` method to Feedback. [#44759]
- Forms: Defer JavaScript loading for more responsive page loading. [#44752]
- Forms: Improve the checkbox style. [#44743]
- Forms: Preserve HTML IDs when processing feedback. [#44760]
- Forms: Save feedback entries in a new format. [#44821]
- Forms: Show trash action alongside view action in inbox. [#44882]
- Related Posts block: Update placeholder text for the site editor, and update the demo date. [#44937]
- Remove CRM installation nudge for Complete plan users. [#45026]
- Shortcodes: Update embed reversal code to only run when content is inserted in the admin. [#44741]
- Site Accelerator: Ignore images from openlibrary.org. [#44627]
- Sitemaps: Add filter to allow suspending object cache addition during generation. [#44732]
- Social: Add font option for Social Image Generator. [#44514]
- Subscription block: Defer JavaScript loading. [#44734]

### Improved compatibility
- Open Graph Meta tags: Add new filter allowing one to define a custom site representative image. [#44708]

### Bug fixes
- Carousel: Improve image size processing to return higher quality images in additional situations. [#44900]
- Crowdsignal: Improve escaping.
- Forms: Fix default checkboxes styles, and allow for "browser" styles as a choice. [#44408]
- Forms: Fix error wrapper when placing button inside a group block. [#44939]
- Forms: Fix phone validation for responses. [#44806]
- Forms: Improve checkbox validation for older checkboxes. [#44931]
- Forms: Show the form variation picker if you only have the submit button. [#42479]
- Image CDN: Prevent errors attempting to filter null. [#44874]
- Improve escaping for recurring payment buttons.
- Infinite Scroll: Prevent PHP warnings in various edge cases. [#44642]
- My Jetpack: Fix multisite availability check for restricted products and modules. [#44710]
- Prevent PHP fatals when handling unexpected data types. [#44765]
- Search: Ensure images are loaded efficiently when on https sites. [#44851]
- SEO settings: Update the default Open Graph image tag to match the one in use on the site. [#44800]
- Shortcodes: Improve embed detection.
- Sitemaps: Fix PHP warning during generation if there are no posts or pages on the website. [#44656]
- Social: Allow default image to be cleared. [#44994]
- Social: Fix image generator token reset on save resulting in font not being saved. [#44634]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add MCP settings to settings endpoint. [#44921]
- AI Assistant: Track generation time on suggestion request. [#44716]
- AI Excerpt: Add tracking event on generation request. [#44668]
- E2E: Add typecheck support. [#44788]
- E2E: Fix broken tests. [#44727]
- E2E: Fix onboarding tests. [#44745]
- Editor assets endpoint: Disallow the VideoPress block type. [#44848]
- Editor assets endpoint: Expand allowed block types. [#44616]
- Fix JavaScript in one-image Slideshow shortcodes. [#44643]
- Fix LaTeX Block selector. [#44920]
- I18n: Improve context hints in comments for translators. [#44686]
- Image CDN: Prevent PHP warnings when handling malformed data. [#45015]
- Memberships: Fix JSON parsing error. [#44812]
- My Jetpack: Prevent PHP error when using WP-CLI. [#45045]
- Open Help Center modal for WordPress.com sites and update the support link. [#44774]
- Podcast player block: Add email rendering. [#45003]
- Prevent PHP errors when directly accessing various files. [#44646]
- Prevent PHP error when checking for available Gutenberg extensions. [#45046]
- Prevent PHP warnings when constants are already defined. [#44957]
- Prevent PHP warnings when handling unexpected data types. [#44804]
- Related Posts: Prevent PHP warnings when handling malformed data. [#44946]
- Resolve `PhanImpossibleCondition` violations. [#44869]
- Send JSON with built-in WordPress functions. [#45002]
- Shortcodes: Move Slideshow dependencies into pnpm. [#44685]
- Slideshow block: Add additional sanitization and validation. [#44917]
- Slideshow block: Add email rendering. [#44835]
- Tiled Gallery: Add initial state tests. [#44591]
- Tiled gallery block: Add email rendering. [#44943]
- Update package dependencies. [#44677] [#44701] [#44725] [#44870] [#44894] [#44899] [#44948]
- Use `wp_rand()` instead of `rand()` and `mt_rand()`. [#44964]
- Writing Settings: Add Instagram connection. [#44936]

## 14.9.1 - 2025-08-06
### Bug fixes
- Open Graph Meta tags: Do not attempt to generate a fallback image when the site is not connected to WordPress.com. [#44661]

## 14.9 - 2025-08-05
### Enhancements
- Add new PayPal Payment block (beta). [#43932]
- Forms: Add "Empty trash" button. [#44225]
- Forms: Add Gravatars in form responses. [#44270]
- Forms: Add link to disconnect Google. [#44253]
- Forms: Add slider field block. [#44150]
- Forms: Add tip that spam will automatically be deleted after 15 days. [#44226]
- Forms: Improve email copy-to-clipboard visually and make it less hidden. [#44264]
- Forms: Make phone fields clickable [#44291]
- Forms: Refresh look of responses in dashboard. [#44262]
- Forms: Submit forms without page reload. [#44422]
- Forms: Update integration links. [#44255]
- Forms: Update the date picker to remove jQuery and add a more performant version with keyboard navigation. [#43939]
- Forms: Use sentence case in default consent text. [#44078]
- My Jetpack: Enable access to My Jetpack on WP Multisite. [#44260]
- My Jetpack: Unify the user connection flow with a unified screen. [#44469]
- Open Graph Meta tags: Add a new fallback image to display on the home page. [#44336]
- Open Graph meta tags: Support site logos when generating fallback Image Meta tags. [#44473]
- Performance: Improve processing of blocks with the Blogging Prompt feature. [#44519]
- Podcast player block: Improve page load performance by removing use of `lodash`. [#44319]
- Sitemap: Reduce memory usage when generating sitemaps. [#44453]
- Social: Improve performance when sanitizing OpenGraph tags. [#44569]
- Social: Improve performance when selecting images for OpenGraph tags. [#44567]
- Story block: Improve page load performance by removing use of `lodash`. [#44319]
- Subscriptions: Improve performance of the legacy Subscriptions widget. [#44546]
- Update PayPal Payment Buttons block to support rendering previews. [#44359]
- Use the `view_stats` cap for the Jetpack Stats menu item instead of `manage_options`. [#44194]
- Widget Conditions Module: Improve performance of block processing during conditional checking. [#44575]
- WooCommerce Analytics Module: Improve performance of block processing during Analytics gathering. [#44544]

### Improved compatibility
- Blocks: Prevent PHP errors when `jetpack_set_available_extensions` filter returns an unexpected data type. [#44166]
- Sync: Ignore the ActivityPub Outbox CPT. [#44222]

### Bug fixes
- Accessibility: Remove deprecated `clip` property from screen reader text with `clip-path`. [#44027]
- Blocks: Return an error when a filter returns a non-array. [#44144]
- Carousel: Fix disabling all photon args when opening an image in a lightbox. [#44396]
- Clear PayPal Payment button block parameters when changing block type. [#44388]
- Dashboard: Use UTC for Jetpack Stats chart. [#44380]
- Forms: Enqueue view script only when the form is rendered. [#44460]
- Forms: Fix padding on input and textarea fields. [#44401]
- Forms: Fix the way forms are submitted. [#44360] [#44399]
- JITM: Remove jQuery dependency. [#43783]
- Mailchimp block: Fix links to accommodate for a bug in Gutenberg. [#44474]
- My Jetpack: Fix footer alignment for disconnected accounts. [#44468]
- My Jetpack: Prevent expiration alerts for products covered by active bundles. [#44586]
- My Jetpack: Restore plan purchase link. [#44535]
- Newsletter: Fix bug in category settings. [#44537]
- Related Posts: Ensure results are available via REST API directly. [#44371]
- Sharing: Display correct Open Graph meta tags when a page uses a Query Loop block. [#44155]
- Social: Fix image validation when images sizes are customised. [#44368]
- Social Image Generator: Do not use the latest post's Social Image as Open Graph Image tag on the home page. [#44377]
- Subscriptions: Avoid enqueuing the legacy widget's stylesheet in block-based themes. [#44555]
- Subscriptions: Display floating subscription button on mobile devices as well when enabled. [#44415]
- VideoPress: Fix video row action button clickability by properly hiding stats on hover. [#44167]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add promotional sticker to `/sites` endpoint. [#44492]
- AI Assistant: Fix Jetpack AI links on block editor. [#44405]
- Autoupdate: Prevent warnings when data is malformed. [#44420]
- Block editor: Ensure editor assets endpoint excludes disallowed plugin assets. [#44093]
- Catch PHP warnings if theme font definitions are in non-standard format. [#44235]
- Code Modernization: Replace usage of certain `preg_match()` checks with `str_contains()`. [#44324]
- Comment Subscription Popup Modal: Fix PHP warning. [#44278]
- Compatibility: Remove utility and selector import fallbacks as we no longer need to ensure compatibility in those cases. [#44164]
- Connection: Remove hard-coded custom errors and added support for dynamic errors. [#44281]
- Dashboard: Prevent failure if stats endpoint returns an error. [#44417]
- Dashboard: Remove hosting information from initial state, as it is now retrieved via site utility functions. [#44133]
- E2E tests: Remove redundant logic in test fixture and converted the fixture to Typscript. [#44327]
- Editor assets endpoint: Reinstate missing Jetpack assets via handle-based exclusion logic. [#44274]
- Forms: Change test script and add component tests. [#44225]
- Forms: Enable Jetpack AI to generate multistep forms. [#44452]
- Forms: Update the way that the form id is being created for consistency and fix bugs. [#44501]
- Infinite Scroll: Prevent PHP warnings when settings are malformed. [#44525]
- Media: Prevent warnings in logs by checking for a directory before attempting to create a new file. [#44231]
- Memberships: Add validation for newsletter plan tiers. [#44436]
- Newsletter: Fix bug in settings. [#44152]
- Prevent PHP errors when directly accessing various files. [#44574]
- Remove Dashboard link from Jetpack admin menu. [#44565]
- Remove redundant setting of no-store directive on Cache-Control response header on Jetpack admin screen. [#44322]
- SAL: Ensure that we don't check for properties on null. [#44195]
- SEO tags: Do not use Open Graph utility function to strip query blocks when Open Graph functions are not availabe. [#44178]
- Simple Payments: Move Simple Payments block to PayPal Payments package. [#43413]
- Site Abstraction Layer: Prevent PHP warnings by ensuring we use variables in the correct format. [#44413]
- Slideshow block: Ensure image shows in editor when only one image is present. [#44457]
- Social: Hide Social admin page if the site is not connected. [#44168]
- Subscriptions: Disable option to add featured image to emails on private sites. [#44182]
- Subscriptions Widget: Add fallback values. [#44265]
- Support: Open the Jetpack Dashboard support link in the Help Center instead of redirecting to a new page. [#44172]
- Testing: Add instructions for Jetpack 14.9. [#44497]
- Top Post and Pages Block: Style fixes for block placeholder. [#44572]
- Update composer.lock [#44170]
- Update dependencies. [#44099]
- Update package dependencies. [#44148] [#44151] [#44206] [#44217] [#44356]
- Widgets: Prevent PHP warning on legacy Twitter Timeline widget. [#44317]
- WordAds: Remove usage of `is_singular_post` to highlight that current page is available for inline ads. [#44186]

## 14.8 - 2025-07-01
### Enhancements
- Add archives endpoint support. [#44028]
- AI Assistant: Add support for file upload field on Forms extension. [#43916]
- Forms: Improve the error validation animation. [#43968]
- Forms: Add "undo" to all post-action alerts in Inbox. [#43787]
- Forms: Add Akismet refresh status button. [#43937]
- Forms: Add MailPoet integrations nudge. [#44115]
- Forms: Make emails clickable in Inbox. [#43771]
- Forms: Make it possible to preview file by visiting the URL. [#43730]
- Forms: Release new file uploads field. [#43846]
- Forms: Show central integrations dashboard. [#43936]
- Forms: Stop translate product name in the sidebar. [#43925]
- Forms: Use interactivity API for form validation. [#43893]
- My Jetpack: Update Stats card to include a chart for better analytics. [#43870]
- Sharing: Add ability to count sharing events on sharing buttons blocks. [#44039]
- Sharing: Improve the performance of Open Graph Meta Image tags. [#43662]
- Write Brief: Enhance local custom dictionary with more known terms. [#44017]
- Write Brief: Enhance typo detection dictionary. [#44034]

### Improved compatibility
- Search: Replace the Core Search widget instead of adding a new widget to the main sidebar in classic themes. [#43450]
- Tiled Gallery: Ensure accessibility properties are added only when needed, as well as preventing block validation errors. [#43345]

### Bug fixes
- Connection: Redirect to the proper place when clicking the block "Connect" banner on Multisites. [#43594]
- Display Critical CSS status correctly on the WordPress.com Complete plan. [#43803]
- Endpoints: Prevent warnings in logs when attempting to add external media from some sources. [#43907]
- Flickr shortcode: Prevent errors in logs when requested data does not exist. [#43927]
- Forms: Fix an error with poorly-formatted POST data. [#43835]
- Forms: Fix dropdown field background color on Windows. [#43848]
- Forms: Hide legacy Feedback menu from newly-connected sites. [#44060]
- Forms: Remove the broken step transformation. [#44083]
- Jetpack Media Library: Prevent PHP warnings related to unexpected array offsets and undefined array keys in some cases. [#43641]
- JITM: Fix ineffective caching due to expired plugin sync transient. [#44117]
- Likes: Do not register the Like block when a site is not connected to WordPress.com. [#44124]
- Newsletter: Ensure subscriber stats links are correct in the dashboard widget, even when you do not use Stats feature. [#44037]
- Prevent JavaScript errors when using the editor. [#44070]
- Prevent non-string currentday parameters from causing errors in infinite scroll AJAX requests. [#44008]
- Recipe shortcode: Prevent errors in logs due to checking for theme color properties that may not exist. [#43904]
- Security: Prevent errors with array-type parameters in carousel comment submissions. [#43991] [#44015]
- Settings: Show Backup and Account Protection modules only with relevant search terms. [#44097]
- Slideshow block: Reduce layout shifts during page load. [#43689]
- Social Previews: Prevent text overflow issues with Mastodon. [#44019]
- Update `Jetpack_Newsletter_Dashboard_Widget` to not be added with an anonymous function. [#43973]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add label, input, option, and options blocks for improving form fields. [#43765]
- Address `body_class` filter fatal in older versions of the Blaskan theme. [#43797]
- AI Assistant: Change sidebar title and remove helper text. [#44035]
- Block editor: Refactor editor assets endpoint for readability. [#44047]
- Block editor: Repair editor assets endpoint for Atomic sites. [#44032]
- Clear out to-test.md in preparation for Jetpack 14.8 release cycle. [#43786]
- Comments: Prevent PHP error on malformed submissions. [#43832]
- Compatibility: Use modern JSX transform when building React interfaces. [#44128]
- Connection: Improve error handling for protected owner on WordPress.com. [#43593]
- Dashboard: Added connection info on WoA sites. [#43876]
- Dashboard: Update host function checks. [#43824]
- Fix Chrome ai experiment async call. [#44026]
- Fix Chrome experiment assignment group. [#44018]
- Forms: Update redirect URL when Creative Mail installation fails. [#43779]
- Invert flag check on Chrome experiment. [#44011]
- Markdown: Ensure XML-RPC message responses are in the correct format before trying to parse information. [#43899]
- Move Chrome Gemini tests flag to production. [#44006]
- Newsletters:  Use `total_subscribers` field while displaying all subscribers. [#43801]
- PHPUnit: Resolve tests warnings. [#43815]
- Post Editor: Open WP.com support articles in Help Center. [#43883]
- Prevent PHP warning in Gallery block. [#43890]
- Prevent PHP warning when block content is malformed. [#43889]
- Scripts: Add host information to front-end `JetpackScriptData` script. [#44072]
- Scripts: Change imports for hosting checks. [#43972]
- Subscriptions: Adjust display of the number of subscribers in the Newsletter panels of the block editor. [#43193]
- Switch to `Request::is_frontend()` method from Jetpack Status package. [#43873]
- Tests: Add instructions for Jetpack 14.8. [#44058]
- Tests: Ensure method param count matches PHPUnit data providers. [#43828]
- Update package dependencies. [#43718] [#43734] [#43766] [#43839] [#43892] [#43914] [#43951] [#44020] [#44040]
- Update the name for Downtime Monitor module. [#44156]
- WordAds: Support Gutenberg Ad block for Aditude. [#43476]

## 14.7 - 2025-06-03
### Enhancements
- Forms: Add 33% width option to fields and buttons. [#43417]
- Forms: Add Google Drive to integrations modal. [#43479]
- Forms: Add Google to form integrations endpoint. [#43453]
- Forms: Add Integration screen content. [#43530]
- Forms: Move responses menu item from Feedback > Forms to Jetpack > Forms. [#43705]
- Forms: Move Salesforce to block modal. [#43297]
- Forms: Remove Salesforce Form variation. [#43419]
- Forms: Replace Landing page with About page. [#43361]
- Forms: Update form responses tabs. [#43358]
- Forms: Update the email template for feedback responses. [#43323]
- My Jetpack: Optimize the images for onboarding slider for faster page load. [#43473]
- Search: Highlight search term in returned search results. [#43110]
- Social: Add option to add default image to Social Image Generator. [#43461]

### Improved compatibility
- Blocks: Update `useResizeObserver` hook usage to meet new API expectations. [#43334]
- Crowdsignal: Prevent warnings in error logs when viewing ratings via legacy shortcodes on archive pages. [#43596]
- Endpoints: Add checks within the v1.1 post update endpoint to ensure values are defined. [#43513]
- Remove Skype since the service no longer exists. [#43375]
- Sharing buttons: Prevent PHP warnings in some scenarios, ensuring we only check the post title and ID if posts exist. [#43539]
- Sharing service: Prevent warnings in error logs when certain keys are not set. [#43599]
- Sitemaps: Disable XMLWriter by default unless enabled by a filter. [#43384]

### Bug fixes
- AI Chat & Donations blocks: Ensure that all metadata is properly attached to the blocks in the block editor. [#43535]
- Carousel: Do not display comment form when comments are closed for a specific media attachment. [#43379]
- Fix text wrapping on the stats column heading in non-English languages. [#43630]
- Forms: Fix a bug preventing responses dashboard from loading (blank screen). [#43460]
- Forms: Fix Akismet spam URL. [#43542]
- Forms: Fix double scrollbars for responses. [#43462]
- Forms: Preserve responses query parameters. [#43372]
- Forms: Show upload progress in File Upload field when reduced motion is enabled. [#43628]
- Jetpack: Fix redirect URL on frontend for upgrade nudge. [#43562]
- My Jetpack: Fix Onboarding UI responsiveness at 600px. [#43533]
- My Jetpack: Fix readability of license activation button on hover. [#43550]
- My Jetpack: Hide backup failure notice when backups are deactivated. [#43568]
- Open Graph: Prevent PHP warnings when embedding some Vimeo videos. [#43458]
- Social: Ensure images load in connections management when concatenating JS. [#43655]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added wordpress/base-styles dependency. [#43576]
- Add `getCurrencyDefaults()` method to allow removal of the `@automattic/format-currency` dependency. [#42456]
- AI Assistant: Add tracking events to know when we're using built-in AI models in some requests and adapted to Chrome AI API changes. [#43495]
- AI Assistant: Retrieve Chrome AI tokens from the backend. [#43442]
- AI Assistant: Track model used in toolbar extension and AI excerpt features. [#43390]
- Blank to-test.md for 14.7 release cycle. [#43436]
- Blocks: Ensure there is enough time for styles to load, preventing console warnings. [#43003]
- Blogging prompt: Make sure the block is registered before inserting. [#43603]
- Blogging prompts: Fix for Simple sites. [#43597]
- Dashboard: Ensure links labeled as external links open in a new tab. [#43685]
- Donations block: Bring back `@automattic/format-currency` temporarily. [#43405]
- Donations block: Ensure links in modal use the External Link indicator. [#43402]
- E2E: Update onboarding tests. [#43592]
- E2E Tests: Update config file encryption algorithm. [#43523]
- Endpoints: Prevent PHP warnings when using the update post endpoint without keys. [#43404]
- Endpoints: Prevent warnings in error logs due to undefined values. [#43570]
- Featured Content: Prevent error if invalid taxonomy data is provided. [#43553]
- Fix My Jetpack onboarding E2E tests. [#43370]
- Forms: Improve Success and Email messages. [#43380]
- Forms: Update dependency on packages/admin_ui. [#43295]
- Janitorial: Ensure functionality related to WoA site checking is clearer. [#43481]
- Load a script that injects the tokens needed to enable Chrome's built-in AI API. [#43682]
- Migrate `numberFormat()` to `number-formatters` package. [#42864]
- Mitigate bug with certain P2 themes. [#43503]
- Newsletter: Update "Set Up" button to show "Add Plans" or "Manage Plans" depending on the plans configuration. [#43694]
- Post Images: Prevent undefined variable and key warnings. [#43548]
- Protect against improper calls to `the_title()` filter. [#43511]
- Reader: Fix paywall styling on Reader and improve few other styles. [#43642]
- Reader: Update paywall messages for restricted content. [#43637]
- Repeat Visitor block: Use stabilized role attribute in test file. [#43472]
- Shortcodes: Prevent malformed gist URLs. [#43753]
- Site Logo: Prevent PHP fatal when third-party code passes unexpected content to `option_site_logo` filter. [#43432]
- Stable release management: Do not ship source files. [#43310]
- Stats: Remove deprecated `stats_update_blog` method. [#43493]
- Subscriptions: Fix newsletter JavaScript string extraction. [#43403]
- Subscriptions: Load newsletter JavaScript translations. [#43423]
- Theme Compatibility: Prevent warning when custom color value isn't set. [#43520]
- Update color on Upsell button to WordPress Blue. [#43406]
- Updated default cookie expiration from 30000000 to YEAR_IN_SECONDS to match recent WordPress Core changes. [#43715]
- Update package dependencies. [#43398] [#43400] [#43425] [#43516] [#43557] [#43572] [#43578] [#43710] [#43711] [#43712]
- Update to-test.md for Jetpack 14.7. [#43621]
- Use `formatCurrency()` and `getCurrencyObject()` functions from the `@automattic/number-formatters` package. [#42796]

## 14.6 - 2025-05-06
### Major Enhancements
- General: Update minimum WordPress version to 6.7. [#43192]

### Enhancements
- Add My Jetpack tour. [#42880]
- Admin Menu: Update the icon of WooCommerce for the Woo installation. [#43029]
- Button block: Add support for border width, style, and color. [#41147]
- Featured Content: Add messaging to clarify that the tag name is case sensitive. [#43165]
- Forms: Add custom hooks for integrations. [#42822]
- Forms: Add endpoint for all integrations. [#42878]
- Forms: Add new integrations setup modal. [#43057]
- Forms: Add tabs to forms dashboard. [#43280]
- Forms: Close block panels by default. [#42953]
- Forms: Reduce default padding in form patterns. [#43124]
- Forms: Update default forms view to dataviews. [#42329]
- Forms: Update the email notification template. [#43093]
- My Jetpack: Update the onboarding UI to show a single button on initial page. [#43203]
- Newsletter Widget: Improve the display of links in the Newsletter widget. [#42645]
- Replace video embed with VideoPress block in Media & Text block. [#42522]
- Sharing buttons: Update legacy Twitter logos to use the X logo. [#42813]
- Shortcode: Convert an embed code from Facebook.com to an oEmbeddable URL. [#43132]
- Sitemaps: Use XMLWriter for a more performant sitemap generation when available. [#42767]
- User: Allow user to delete themselves through the endpoint. [#43065]

### Improved compatibility
- Add Share status support for WordPress.com sites. [#42593]
- Blocks: Ensure all child blocks use the latest version of the Blocks API. [#42929]
- Enable the Top Posts block in WP Admin for Simple Sites. [#43275]
- Forms: Ensure styles are loaded when expected, preventing console warnings. [#42751]
- Sharing: Remove deprecated Skype sharing button. [#43311]

### Bug fixes
- Add translation context to Search menu item. [#43094]
- Block editor: Hide blocks from non-admins when feature is not active. [#40209]
- Blogroll block: Prevent console warnings and block validation issues when adding new items to the blogroll. [#43042]
- Dashboard: Avoid layout issues with "Apply" button on sites using a localized version of WordPress. [#42950]
- Forms: Ensure `render_field` returns string. [#43011]
- Forms: Update form responses link on editor sidebar. [#43143]
- Image Compare block: Ensure block does not overlap navigation submenu items. [#43302]
- Image Compare block: Ensure sticky menus hide the compare line. [#43187]
- JS Packages: Decrease CSS priority of global styles to prevent them from applying within the editor. [#43035]
- My Jetpack: Prevent social login from getting stuck when email input is not empty. [#43158]
- Open Graph: Ensure scaled images are used when specific registered image files exist on a site. [#43026]
- Related Posts: Ensure the block is properly displayed in the editor regardless of user role. [#42967]
- Reset access level of the post to everyone when a paywall is removed. [#42788]
- Slideshow: Prevent images from appearing stuck to the mouse in block-based themes. [#42778]
- Slideshow block: Ensure block preview doesn't generate an invalid API request. [#43083]
- Social: Do not load in the Classic editor if module is off. [#43006]
- Social: Fix "Start for free" not working when module is OFF. [#43331]
- Star Rating: Fix padding and improve panel copy. [#42601]
- Stats: Fix PHP TypeError. [#43072]
- Subscriptions: Only display the dashboard widget to site admins when the Subscriptions feature is active. [#42951] [#42964]
- VideoPress: Avoid suggesting transforming unsupported Video blocks into VideoPress blocks. [#43161]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add more error logging. [#42959]
- Avoid an error on some invalid REST API requests when using PHP 8. [#41662]
- Block editor: Add REST API endpoint for retrieving editor scripts and stylesheets. [#42314]
- Block Editor: Use allow list in assets endpoint to control the allowed blocks types and assets enqueued. [#42835]
- Blog Stats block: Support WordPress.com simple sites. [#43000]
- Button Block: Prevent TypeError when handling border attributes. [#42987]
- Code: Remove unneeded `data:` URI components. [#43227]
- Color Scheme: Clean up `*-rgb` CSS variables. [#42960]
- Compatibility: Replace a deprecated function to check user capabilities. [#43246]
- Dashboard: Update WordPress logo color. [#42811]
- E2E: Fix Jetpack editor smoke test. [#43103]
- E2E: Fix tests following WP 6.8 release. [#43105]
- Fix accessibility of sharing buttons. [#42824]
- Fix type checking in the monorepo. [#42817]
- Forms: Change path and return for form integrations endpoint. [#42826]
- Forms: Remove unused integrations code. [#43211]
- Full Sync: Update tests related to changes in the Sync package. [#43287]
- Geolocation: Remove module requirement. [#43159]
- Infinite Scroll: Catch an obscure PHP error when AMP is enabled. [#43022]
- Jetpack Forms: Add field-file to beta blocks variation. [#43177]
- Jetpack SEO: Change title and description for textarea placeholder and update over-limit message. [#42925]
- Jetpack SEO: Fix bug where auto-generation would only trigger the last enabled features set by user on manual mode. [#42907]
- Jetpack SEO: Remove all SEO Assistant Wizard code and feature filters. [#42991]
- Jetpack SEO Enhancer: Cancel meta and alt-text edits if auto-generation requests come back and the post status is publish(ed). [#42955]
- Jetpack SEO Enhancer: Cancel metas/alt-text updates if the post has been published. [#42904]
- Jetpack SEO Enhancer: Ensure more performant practices when getting enabled features. [#43031] [#43109]
- Jetpack SEO Enhancer: List only remaining tasks in the to-do list for the auto-generation feature. [#42805]
- Jetpack SEO Enhancer: Move feature to production. [#42947]
- Jetpack SEO Enhancer: Remove post publish panel loading status and fix summaries and styles. [#42899]
- Jetpack SEO Enhancer: Trigger the auto-generation process when enabling the toggle on PrePublish sidebar. [#42797]
- Likes: Remove unused liked/like CSS class. [#42936]
- Likes: Unify `likes-master` rendering between WordPress.com and Jetpack. [#42912]
- Linting: Address final rules in WordPress Stylelint config. [#43296]
- Linting: Clean up various Stylelint violations. [#43010]
- Linting: Do additional stylesheet cleanup. [#43247]
- Linting: First pass of style coding standards. [#42734]
- Linting: Fix more Stylelint violations. [#43213]
- Linting: Format SCSS imports consistently. [#43018]
- Linting: Remove outdated vendor prefixes in stylesheets. [#43219]
- Linting: Update stylesheets to use WordPress rules for fonts and colors. [#42920] [#42928]
- Linting: Use double colon notation for pseudo-element selectors. [#43019]
- My Jetpack: Add E2E tests for onboarding. [#43305]
- Newsletter: Remove extra `admin_init` function from `Jetpack_Newsletter_Dashboard_Widget` class. [#43085]
- Newsletter: Update learn more link for self hosted websites. [#43212]
- Newsletters: Fix editor crash for contributors when using categories for newsletters. [#43137]
- Newsletters: Fix selector name typo. [#42841]
- Newsletter settings: Default featured image in email to true for new sites. [#43024]
- Remove the Jetpack submenu item. [#43012]
- Remove the Jetpack submenu only if My-Jetpack is present. [#43282]
- Reset to-test.md for Jetpack 14.6. [#42871]
- Resolve PHP warnings when the thumbnail is really close to 1200px (e.g. 1201px). [#43095]
- Return site slug in the REST /sites/%s endpoint. [#43308]
- SAL: Cast `gmt_offset` to float when retrieving offset from option to prevent type errors. [#43123]
- SAL_Site: Remove unused `view_hosting` field. [#43237]
- Shortcodes: Prevent redeclared function names with YouTube shortcode. [#43351]
- Show the Google Analytics settings form inline under Jetpack -> Settings -> Traffic -> Google Analytics. [#43210]
- Sitemap: Prevent PHP notice when generating sitemaps for videos. [#43333]
- Sitemap: Reduce default limit of items per sitemap to 1000, previously 2000. [#43289]
- Social: Remove the unused endpoint for connections post field. [#43061]
- Social: Remove the unused share status endpoint. [#42963]
- Story block will use a placeholder if used outside the loop. [#41135]
- Subscribe block: Match the frontend wrapping behavior when editing. [#42869]
- Subscriptions: Set the featured image in email option to true on module activation. [#42844]
- Subscriptions block: Improve check for email-specific context to render the email version when actually in an email. [#42989]
- Testing: Add more testing instructions for Jetpack 14.6. [#43273]
- Testing: Add testing instructions prior to 14.6 release. [#43249]
- Tests: Prevent warning when asset file doesn't exist. [#42875]
- Theme compat: Remove duplicated code that is now served by the Classic Theme Helper package. [#43062]
- Update package dependencies. [#42762] [#42809] [#42815] [#43071] [#43314] [#43320] [#43326] [#43347] [#43350] [#43355]
- Widgets: Deprecate the Flickr widget, as Flickr no longer supports fetching recent images from an RSS feed. [#43138]
- Widgets: Fix warning in Upcoming Events wiget when `$event['SUMMARY']` does not exist. [#43111]
- WPCOM_JSON_API_Update_Post_v1_1_Endpoint: Fix warning when `$input['type']` does not exist. [#43180]
- Write Brief: Fix Harper integration for complex blocks. [#42975]
- Write Brief: Initial Harper linting. [#42905]
- Write Brief: Remove partial Harper integration. [#43089]

## 14.5 - 2025-04-02
### Enhancements
- Add page view count in the post and page list. [#42218]
- Add the Account Protection module toggle. [#40925]
- AI Assistant: Add image block extension with alt text and caption generation. [#42160]
- AI Assistant: Use base64 on image extension requests. [#42211]
- Connection: Add modal for disconnecting owner account in Dashboard. [#42074]
- Connection: Allow pre-selected login providers. [#42662]
- Feature suggestions: Improve the design of cards to better match WordPress Core's design. [#42301]
- Forms: Add Akismet panel to Form Block. [#41826]
- Forms: Add block integrations modal with feature flag. [#42747]
- Forms: Add quick link in the admin bar for form entries. [#42474]
- Forms: Add third-party integration endpoint. [#42730]
- Improve the onboarding experience of Jetpack. [#42757]
- My Jetpack: Introduce a new onboarding screen to provide clear, step-by-step instructions for new users connecting to Jetpack. [#42523]
- Newsletter Dashboard Widget: Remove feature flag and enable widget. [#42276]
- Publicize Components: Add a schedule button. [#42313]
- Sharing block: Improve the description of the "Native Share" feature. [#42336]
- Social: Add "Schedule" functionality to the Share Post modal. [#42376]
- Social: Move resharing into the Share Post modal. [#42224]

### Improved compatibility
- AI Assistant: Improve performance by optimizing state management in the AI feature hook. [#42536]
- Carousel: Enable core lightbox on single image blocks. [#42089]
- Components: Prevent deprecation notices by adding `__next40pxDefaultSize` to controls. [#42576]
- Components: Update controls to prevent more deprecation notices. [#42677]
- VideoPress: Add block sidebar notice to transform embed into a block. [#42443]

### Bug fixes
- Add a default value for the error param in the `wp_login_failed` action callback. [#42819]
- Admin Color Scheme: Fix colors in the Aquatic color scheme. [#42632]
- Button: Fix contrast checker for user-specified colors. [#41294]
- Fix display name when listing gravatar accounts. [#42791]
- Fix error with videos uploaded through the Video block. [#42400]
- Fix potential `wp_login_failed` action conflicts. [#42825]
- Forms: Add a default label for textarea fields. [#42480]
- Forms: Fix core list bullets not showing. [#42440]
- Forms: Remove default padding around form block. [#42340]
- Forms: Remove Google Drive beta badge. [#42481]
- Forms: Remove Salesforce beta badge. [#42482]
- Forms: Update the variation previews to match the current structures. [#42366]
- Map block: Increase compatibility of components, preventing console warnings. [#42627]
- Newsletter: Ensure aria-label attribute on dashboard welcome message section is correctly spelled. [#42727]
- Newsletter: Ensure external links are marked as such in the Newsletter widget. [#42571]
- Search: Ensure the count of returned results is shown after searching. [#42570]
- Site Badge: Update styles of the Coming Soon badge. [#42496]
- Site Verification: Fix auto-verification via Google when Social is disabled. [#42604]
- Slideshow: Fix misaligned controls in site editor. [#42370]
- Social: Resolve connection issues with LinkedIn company pages and Tumblr additional blogs. [#42352]
- Stats: Ensure the Stats widget is automatically disabled when the Stats module is disabled. [#42603]
- Stats: Fix date processing for "At a Glance" chart. [#42711]
- Story block: Avoid PHP warnings when using video files. [#42783]
- Twitter Timeline Widget: Prevent broken links when using Twitter's deprecated data-widget-id approach. [#42398]
- Video: Fix auto-reload after upload completes. [#42655]
- VideoPress Block: Fix broken undo functionality. [#42332]
- VideoPress Block: Fix error in the core Video block. [#42216]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add subscribers in WP Admin starting page. [#42066]
- AI Assistant: Add image index information on caption generation request. [#42274]
- AI Assistant: Remove image data from contextual content for image extension features. [#42269]
- AI Controls: Prevent console warnings by increasing compatibility of buttons. [#42636]
- Allow API authorization with Jetpack token. [#42300]
- Autofill logged-in email. [#42626]
- Backup: Prevent PHP warnings by moving admin menu addition to a function hooked into `admin_menu`. [#42396]
- Changes to File Field block (in beta). [#42695]
- Check for user currency when getting currency code in Dashboard products. [#42189]
- Clean up the remnants of the registration nonce we no longer use. [#42552]
- Compatibility: Ensuring performance best practices and reducing console warnings. [#42435]
- Components: Add margins to elements which had spacing issues due to the __nextHasNoMarginBottom property. [#42075]
- Display proper Offline Mode notices if enabled via DB option. [#42630]
- Donation block: Add additional information about accepting donations. [#42214]
- E2E Tests: Add test coverage for Account Protection features. [#40925]
- Fix bug where subscription was showing incorrectly as expired in certain timezones. [#42240]
- Fix bug with blogging prompt. [#42539]
- Fix Publicize unit test. [#42451]
- General: Indicate compatibility with WordPress 6.8. [#42701]
- Handle singular/plural forms of labels. [#42319]
- Jetpack AI: Handle image URL errors on AI vision requests and notify the user about the error. [#42191]
- Jetpack SEO: Add action trigger when toggle is off. [#42331]
- Jetpack SEO: Add first draft for SEO enhancer on Jetpack sidebar and pre-publish. [#42310]
- Jetpack SEO: Add settings toggle for automated SEO props generation. [#42350]
- Jetpack SEO: Revert filter `ai_seo_assistant_enabled` default state back to false. [#42238]
- Jetpack SEO Enhancer: Add Business plan restriction. [#42731]
- Jetpack SEO Enhancer: Add global setting toggle on the sidebar.
- Jetpack SEO Enhancer: Add placement prop for component and track event/ [#42768]
- Jetpack SEO Enhancer: Hide trigger button when auto-generate toggle is on. [#42653]
- Jetpack SEO Enhancer: Normalize vertical spacing throughout Jetpack sidebar, pre and post publish panels. [#42686]
- Jetpack SEO Enhancer: Track settings change and triggers. [#42682]
- JSON API: Activate REST for posts fetching endpoint. [#42311]
- JSON API: Add REST support for `/users` endpoint. [#42475]
- JSON API: Add REST support to `site` endpoint. [#42382]
- JSON API: Fix post encoding. [#42377]
- Like Block: Fix layout shift when loading. [#42361]
- Likes: Do not set display:block style on the placeholder when unloading. [#42739]
- Likes: Fix compatibility with WP.com locales. [#42668]
- Likes: Make module compatible with WordPress.com Simple sites. [#42515]
- Move donation modal links to Jetpack redirect service. [#42680]
- Move `useUpgradeFlow` hook to shared-extension-utils package. [#41836]
- Newsletter: Add spacing to settings. [#42373]
- Newsletter Dashboard Widget: Update href to import subscribers. [#42239]
- Newsletter Widget: Add Tracks events. [#42660]
- Newsletter Widget: Fix type imports. [#42277]
- Newsletter Widget: Update newsletter widget default placement in Dashboard. [#42304]
- Notifications: Update link URL to wordpress.com. [#42295]
- OpenTable block: Remove the ability to search restaurants by name. [#41162]
- Provide connection data to footer component. [#42000]
- Reader: Add repost functionality to Jetpack editor extension.
- Rename the JITM endpoint from v2, which already exists, to v3, which is new. [#42568]
- SEO Enhancer: Add post-publish summary. [#42557]
- SEO Enhancer: Add SEO requests. [#42383]
- SEO Enhancer: Auto-generate alt text for images if enabled. [#42445]
- SEO Enhancer: Auto-run on pre-publish if enabled. [#42407]
- SEO Enhancer: Count requests for image alt text. [#42659]
- SEO Enhancer: Disable auto-enhance and toggle on WordPress.com Simple sites. [#42597]
- SEO Enhancer: Do not request Jetpack modules data on WordPress.com Simple sites. [#42650]
- SEO Enhancer: Enable SEO summary when auto-enhance is disabled. [#42709]
- SEO Enhancer: Fix function call on P2. [#42431]
- SEO Enhancer: Persist features on store and update UI. [#42491]
- SEO Enhancer: Respect alt text feature toggle and only request alt text on URL change. [#42518]
- SEO Enhancer: Update UI. [#42347]
- Shortcodes: Proxy Twitter/X oEmbed through WordPress.com to minimize 404 errors. [#42315]
- Social: Move JS editor code from Jetpack and Social to Publicize package. [#41836]
- Social: Move share post endpoint from Jetpack to Publicize package. [#42179]
- Social: Move the URL query param handling for opening sidebar to Publicize package. [#42364]
- Social: Remove the old unused initial state. [#42390]
- Social: Replace the Social UI in Sharing settings with a link to the Social admin page. [#42761]
- Social: Update recommendation CTAs to point to social admin page. [#42690]
- Testing: Add instructions prior to Jetpack 14.5 release. [#42679]
- Tiled Gallery: Ensure custom links aren't restricted to just URLs - allows anchor links as well. [#42363]
- Tweak subscribers counts endpoint to return aggregated data based on a query param. [#42103]
- Update dependencies. [#42564]
- Update package dependencies. [#42384] [#42511]
- Use jetpack-config package for Account Protection initialization. [#40925]
- Use jetpack-logo package for Account Protection logos. [#40925]
- Use `wpcom/v2/jitm` endpoint as a consistent way to fetch JITMs from the WordPress.com public API. [#41993]
- Utilities: Change from Post Editor to Site Editor for better compatibility and to prevent console warnings. [#42652]

## 14.4.1 - 2025-03-12
### Bug fixes
- Prevent errant message on General Settings page when saving.

## 14.4 - 2025-03-04
### Enhancements
- Connection: Disconnect all other users before disconnecting connection owner account. [#41923]
- Connection: Display connection status on Users page independent of the SSO module. [#41794]
- Custom Post Types: do not display testimonials and portfolios on block themes where they are not in use. [#41714]
- Dashboard: Display connection owner to all users. [#41606]
- External Media: Add external media modal on the Media Import page. [#41282]
- Forms: Add support for having multiple forms accross paginated pages. [#41407]
- Forms: Update field and button blocks to support contentOnly editing. [#41411]
- Forms block: Add number input. [#40962]
- Media Page: Enable the "Untangle Calypso" feature. [#41628]
- My Jetpack: Update the unowned section from a product grid to a product list. [#41312]
- Newsletter: Add footer widget section. [#42048]
- Newsletter: Add new newsletter widget. [#41807]
- Newsletter: Add newsletter widget header row behind a feature flag. [#42060]
- Newsletter: Add setting to hide category selection modal. [#41552]
- Post actions: Rename Copy action to Duplicate, which is clearer. [#34844]
- Social: Update the admin page to be used by Editors and Authors. [#41859]
- Subscriptions: Pre-select newsletter categories. [#41567]
- Tiled Gallery block: Add ability to link to custom URLs from each image. [#41471]
- VideoPress: Add title to the attachment details view. [#42023]

### Improved compatibility
- Custom Content Types: Ensure feature works on Jetpack settings page without using module functionality. [#41349]

### Bug fixes
- External Media: Fix the button size in the editor for Gutenberg 18 or below. [#41619]
- Fix Social toggles. [#41912]
- Forms: Ensure non-rendering fields to not trigger validation or show value in form submission response. [#41979]
- Forms: Fix 404 error when a user submits an invalid form with JavaScript disabled. [#41947]
- Forms: Fix block style variations not showing in the editor. [#41457]
- Forms: Fix invalid html IDs. [#41564]
- Forms: Hide fields without options. [#41443]
- Forms: Improve the styling of the separator block when placed inside the form block. [#40967]
- Geo Location: Remove support from default themes to prevent deprecation notice. [#41773]
- Gravatar Widget: Fix linked accounts not showing. [#42056]
- Newsletter: Fix post placement not displaying on certain block themes. [#41870]
- Publicize: Fix disconnect command not working. [#41906]
- Related Posts: Ensure images using the AVIF format are properly displayed. [#41760]
- Sharing: Fix possible warnings related to plugin compatibility. [#41600]
- Social Previews: Fix distorted image for Tumblr preview. [#41844]
- Stats: Fix a problem where count roles weren't able to be updated. [#41530]
- Widget Visibility: Fix possible fatal errors for widgets using anonymous functions as callbacks. [#41873]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add REST support for jsonAPI endpoints. [#39432]
- AI Assistant: Add alt text generation to image extension. [#42016]
- AI Assistant: Add image caption generation to image extension. [#42127]
- AI Assistant: Add image extension with feature flag. [#41971]
- AI Assistant: Adding support to use Chrome AI bult-in API. [#41922]
- AI Assistant: Add missing pre-defined prompt value to the tracking event. [#41670]
- AI Assistant: Count request for image extension features. [#42158]
- AI Assistant: Update usage of usePostContent for only when necessary. [#42149]
- API: Add a new site setting to hide the Action Bar in the REST API endpoint. [#41123]
- API: Added caching to JSON API requests for comments. [#41545]
- Code: Prevent dynamic class properties. [#41857]
- Code Quality: Update deprecated block editor APU usage. [#41176]
- Ensure Viewers are searchable by username and email. [#41447]
- External Media: Move the GooglePhotosMedia, OpenverseMedia, PexelsMedia to @automattic/jetpack-shared-extension-utils. [#41078]
- External Media: Update styles of the external media modal. [#41303]
- Fix subscribe button width in editor. [#42012]
- Fix the user connection link in Post-by-Email module. [#42132]
- General: Prevent deprecation notices on PHP 8. [#41733]
- General: Remove unused setting. [#41658]
- Gravatar Widget: Fix PHP warning for some linked accounts. [#42142]
- Jetpack AI: Adding translation support using Chrome's Gemini AI mini. [#41724]
- Jetpack AI: Fix some styles and deprecation props. [#41814]
- Jetpack AI: Prevent Chrome AI requests from incrementing request count. [#41900]
- Jetpack button: fix width and alignment. [#41139]
- Jetpack SEO: Add assisstant flow state to better handle navigation transitions and effects. [#41686]
- Jetpack SEO: Add box-shadow as in BigSky. [#41791]
- Jetpack SEO: add completion summary step. [#41585]
- Jetpack SEO: Add image alt text step. [#41897]
- Jetpack SEO: add request mocking function for development. [#41640]
- Jetpack SEO: Add tracking events on significant actions. [#41697]
- Jetpack SEO: Allow editLastMessage to append new content instead of replacing. Simplifies message flow editing. [#41690]
- Jetpack SEO: assistant option bubbles border design. [#41557]
- Jetpack SEO: Change AI feature request name. [#41762]
- Jetpack SEO: Change copy on the completion step. [#41798]
- Jetpack SEO: fix gap/spacing between chat bubbles and options. [#41616]
- Jetpack SEO: fix state inconsistencies, change effects and use global isBusy suspense flag. [#41546]
- Jetpack SEO: Move steps upwards so we can establish the assistant as a generic component and provide steps dynamically. [#41768]
- Jetpack SEO: Remove code from the first attempt of the trigger, placed on AI panel of the Jetpack sidebar. [#41721]
- Jetpack SEO: Rename CSS classes and events for consistency and alignment with event requirements. [#41800]
- Jetpack SEO: switch mockRequests flag to false so it defaults to make requests to backend. [#41645]
- Jetpack SEO: Turn default filter value to true so to enable the SEO assistant by default. It remains as BETA though. [#41767]
- Jetpack SEO: Wee CSS fix on message width. [#41676]
- Jetpack SEO Assistant: keep both raw and formatted value on keywords step, thus allowing for consistency on messages but also on provided value for later steps. [#41641]
- Jetpack SEO assistant: persist selected options if they haven't changed. [#41637]
- Jetpack Sync: Fixed extracting UTF-8 characters from image alt-text. [#41451]
- Just a copy change. [#39882]
- Mailchimp Block: Prevent vertical stretch in button. [#41790]
- Map block: Catch error if content is empty. [#41583]
- Move the API endpoint for unlinking the user to the automattic/jetpack-connection package. [#41398]
- Newsletter: Move Subscribe button to new line if width set to 100%. [#42024]
- Newsletter Dashboard Widget: Add translations. [#42152]
- Newsletter Dashboard Widget: Update footer links behind feature flag. [#42070]
- Newsletter settings: Update copy. [#41884]
- Prevent PHP error when error log retrieved from database is an unexpected type. [#41584]
- Reader: Update url from /read to /reader. [#41477]
- Recipe Block: Switch to strings for all block descriptions. [#41431]
- Remove feature flag for new Like widget layout and code for old avatar popup. [#41849]
- Remove the Jetpack_Keyring_Service_Helper class in favour of the one in the Publicize package. [#41460]
- Reset to-test.md for Jetpack 14.4 release cycle. [#41555]
- SEO Assistant: Add actual requests. [#41612]
- SEO Assistant: Add error handling to meta description step. [#41757]
- SEO Assistant: Add initial error handling to title generation. [#41649]
- SEO Assistant: Add store to keep assistant open when sidebar is closed. [#41816]
- SEO Assistant: UX tweaks. [#41823]
- Sharing: Reduce width of Likes column on posts page to better accommodate other columns. [#42052]
- Sitemaps: Include line breaks for easier debugging. [#33962]
- Social: Deprecate unused publicize endpoints. [#42020]
- Social: Fix PHP warnings on WordPress.com. [#41869]
- Social: Move the publicize/services endpoint to publicize package. [#42019]
- Social: Update classic editor logic to use the new connections schema. [#41778]
- Social: Update social activation link in the editor to point to the new Social admin page. [#41741]
- Stats: Temporarily show the widget to administrators for Simple sites. [#41549]
- Subscribe Block: Fix double border on "Set up a paid plan" toolbar button. [#41784]
- Subscriptions Block: Unset invalid newsletter categories from attributes. [#41774]
- Sync: Full-sync chunking logic dynamic for Woo modules. [#41433]
- Sync: Full sync for posts not sending term relationships. [#41597]
- Theme tools: Load theme compat functionality relevant to features in Classic Theme Helper package from this package. [#41598]
- The page-optimize plugin link shown to Atomic sites only is no longer required and has been removed. [#42091]
- Update composer.lock. [#40863]
- Updated package dependencies. [#41491] [#41577] [#41659] [#42163] [#42180]

## 14.3 - 2025-02-04
### Enhancements
- Blocks: Improve performance. [#39734]
- Forms: Add Checkbox and Consent field enter action to create a new block. [#41297]
- Forms: Allow HTML block within forms. [#41040]
- Show Infinite Scroll options in Simple Classic. [#41144]
- Social: Enable Social post UI for WordPress.com sites. [#41219]
- Social: Post character limits are now dynamic based on selected connections. [#41429]

### Improved compatibility
- Nova Restaurant: ensure that the custom post type is now loaded via the Classic Theme Helper package. [#40782]
- Open Graph Meta Tags: Do not display Jetpack's tags when the SEOPress plugin is active. [#41331]
- Social: Remove "Your post" section from previews in favor of newer Social Post UI. [#41329]

### Bug fixes
- Authors widget: Fix saving of unchecked "Display all authors" checkbox in the legacy widget editor. [#40878]
- Copy Post: Ensure Copy option is still available on all CPTs after quick edit in post list. [#41339]
- Fix: Newsletter toggle in editor sidebar has a visually broken active state. [#41036]
- Forms: Fix datepicker appearance on dark themes. [#41342]
- Forms: Fix dropdown icon style. [#41074]
- Forms: Fix field spacing and widths. [#41415]
- Forms: Fix permanent deletion of form reponses via quicklinks. [#41321]
- Forms: Hide empty radio fields. [#41379]
- Forms: Keep content as-is when switching Feedback status between spam and publish. [#41359]
- Forms: Make the icons show up as expected in the style editor. [#41314]
- Forms: Prevent error in block placeholder when the Forms module is disabled. [#41382]
- Pages and Posts: Fix the layout on mobile when details are open. [#40872]
- Photon: Fix double encoding image urls. [#40886]
- Sharing: Fix the location of the sharing dialog so it is not always the first sharing element on the page. [#41002]
- Sitemaps: Ensure a valid news sitemap is present even if no posts are eligible. [#40893]
- Social: Fix profile links for LinkedIn connections. [#40873]
- Social: Fix Publicize error in the editor due to malformed connections data. [#40679]
- Social: Fix wordpress.com login error when connecting Social accounts. [#41149]
- Stats: Fix saving of custom roles settings. [#40853]
- Testimonials: Fix shortcode-related bug. [#40896]
- Tiled Gallery block: Ensure icons are visible when selecting image in editor. [#40779]
- VideoPress: Fix issue with VideoPress block with zero height and width. [#41319]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Code: Remove extra params on function calls. [#41263]
- Code: Use function-style exit() and die() with a default status code of 0. [#41167]
- Comments API: Add wpcom_id and wpcom_login fields to comment author responses when requested via author_wpcom_data parameter. [#41254]
- Embeds: Fix the Descript block variation icon SVG path. [#41017]
- Forms: Fix default editor stying for textarea. [#41229]
- Forms: Remove wrapping <div> element from form block. [#41274]
- Forms: Rename contact form module to "Forms". [#41384]
- Full Sync: Send context on initial sync action. [#40930]
- General: Deprecate Jetpack geo location module. [#41193]
- General: Fix the rendering of Jetpack Google Fonts font faces for classic themes. [#41190]
- Hide related posts options for block themes. [#41075]
- Jetpack AI: Add message that displays when a post has no content. [#41161]
- Jetpack AI: Add PoC for SEO assistant (hardcoded and no actionables yet). [#40802]
- Jetpack AI: Buttons now have 100% width and are 40px tall. [#41161]
- Jetpack AI: Changed color of some text. [#41161]
- Jetpack AI: Enable ratings feedback thumbs for all. [#40772]
- Jetpack AI: Prevent error when generating a featured image while quota is exceeded. [#41551]
- Jetpack AI: Updated text and spacing in various places. [#41161]
- Jetpack AI: Use the PluginDocumentSettingPanel slotfill for compatibility with site and post editor in the Excerpt panel. [#41251]
- Jetpack AI: Write Brief checkboxes are hidden by toggle now. [#41161]
- Jetpack button: Implement outline style. [#41194]
- Move WPCOM_REST_API_Proxy_Request trait to the connection package. [#41023]
- Newsletter: Update category settings to clarify that one or more categories must be selected to allow people to subscribe. [#40727]
- Notifications: Support three-letter language code translations. [#40973]
- Pexels: Update title of option to be sentence case. [#41024]
- Post List: Add a Copy Link Quick Action. [#41305]
- Post list: Ensure copy quick link is added after quick edit. [#40889]
- Related Posts: Revert "Hide settings in block themes." [#41203]
- SEO Assistant: Adjust step flow in wizard. [#41268]
- SEO Assistant: Implement completion step and review copy edits. [#41469]
- SEO Assistant: Improve assistant flow by letting steps depend on previous steps. [#41341]
- SEO Assistant: Tweak design CSS. [#41473] [#41506]
- Social Image Generator: Change description for toggle. [#40991]
- Stats: Load the adminbar stats graph lazily. [#40865]
- Stats: Remove legacy Stats widget loader. [#40839]
- Subscriptions block: Fix button width when not on a new line. [#41156]
- Sync: Full Sync comments now send dynamic chunks if chunk size default is too big. [#41350]
- Testing: Add manual testing instructions. [#41364]
- Theme compat: Wrap relevant functions in a `function_exists` check to prevent collisions with Classic Theme Helper package. [#41394]
- Update composer.lock files. [#41066]
- Updated dependencies. [#40773]
- Updated package dependencies. [#40980] [#41099] [#41286]
- Update settings endpoint to return the updated toggle state in the success response. [#41461]
- Update social-logos import from default to named. [#40816]
- Update text copies based on whether the site is public. [#41387]

## 14.2.1 - 2025-01-09
### Bug fixes
- WC Analytics: Temporarily disable setcookie to avoid caching issues. [#40937]

## 14.2 - 2025-01-07
### Enhancements
- Social: Improve Jetpack Likes behavior for better theme integration if the post has likes. [#40544]
- Stats: Allow programatically fetching stats for specific sites when using Jetpack's tools. [#40441]
- Stats: Enable sparkline chart in the WP Admin bar. [#40456]
- Stats: Sunset Legacy Stats experience. [#40384]

### Improved compatibility
- Google Photos Picker: Update UX opening picker right after pressing "change selection" CTA. [#40410]
- Jetpack Testimonials: Ensure feature loads via the Classic Theme Helper package instead of the module. [#40388]
- SEO: Ensure support for adding an SEO title and description for custom post types. [#40334]
- WordPress 6.7 Compatibility: Fix notices caused by translation calls happening too early in the load order. [#40474]

### Bug fixes
- Facebook Embeds: Add a white background to embeds to avoid transparent background interfering with readability. [#40547]
- Form Block: Fix validation of URL input types to allow query strings. [#40490]
- Google Fonts: Clean up the Google Fonts data if either the Google Fonts module is disabled or Jetpack is disabled. [#40440]
- Import: Set WP_IMPORTING constant correctly when doing an import. [#40563]
- SEO: Ensure that SEO fields are not visible when another SEO plugin is active. [#40567]
- Shortcode embeds: Ensure Instagram reels are properly displayed in AMP views. [#40682]
- Shortcodes: Prevent conflict with third-party SoundCloud shortcodes. [#40789]
- Slideshow block: Fix block display when added within a Stack block. [#40383]
- WooCommerce Analytics: Fix fatal error when WooCommerce cart object is not available. [#40729]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add testing instructions for Jetpack 14.2. [#40752]
- AI Assistant: Add disclaimer to image generation modals. [#40397]
- AI Assistant: Add feature flag for AI feedback feature. [#40418]
- AI Assistant: Add thumbs feedback for list-to-table feature. [#40755]
- AI Assistant: Enhance thumbs feedback on AI Assistant and extensions. [#40746]
- AI Assistant: Fix block inserter position for Form block with AI extension. [#40834]
- API Endpoints: Disable Bloganuary for 2025 and beyond. [#40491]
- API Endpoints: Make sure manual plugin updates applied when auto update is disabled. [#40534]
- Block Editor: Avoid crashes when the media property does not exist. [#40588]
- Blocks: Fix path validation notices. [#40450]
- Carousel: Avoid null requests when loading an image. [#40535]
- Comments: Make list of allowable comment types filterable so custom types can be returned if needed. [#40530]
- Custom Post Types: Ensure Restaurant Menu mail class does not conflict with newly moved files in Classic Theme Helper package. [#40668]
- E2E Tests: Only install single browser used by Playwright. [#40827]
- External media: Add logic to persist session in cookie. [#40382]
- Filters: Prevent error when `http_request_timeout` filter is used incorrectly. [#40791]
- General: Fix lints following ESLint rule changes for TypeScript. [#40584]
- General: Remove deprecated hooks and methods on Jetpack admin pages. [#40457]
- Google Photos Picker: Cover case with connection transition from Google Photos to Google Photos Picker. [#40416]
- Infinite Scroll: Remove deprecated code. [#40528]
- Jetpack AI: Add AI feedback component and implementing it on the image carousel. [#40488]
- Jetpack AI: Adding AI feedback to Write Brief features. [#40756]
- Jetpack AI: Add thumbs up/down component to AI logo generator. [#40610]
- Jetpack AI: Add tooltips to AI feedback component. [#40506]
- Jetpack AI: Add tracking to the thumbs up/down component, saving the component and rating to Tracks. [#40553]
- Jetpack AI: Change placeholders on image generation modals to try and improve styles discoverability. [#40504]
- Jetpack AI: Do not trigger featured image generation if title or content are just empty spaces. [#40858]
- Jetpack AI: Introduce new beta feature ai-seo-assistant. [#40744]
- Jetpack AI: Move AI Response Feedback feature out of beta. [#40859]
- Jetpack AI: Remove dead and deprecated code. [#40172]
- Jetpack AI: Show current featured image in Featured Image Generator modal if present. [#40631]
- Jetpack API: Fixed a bug where invalid upload input caused a fatal error. [#40726]
- Jetpack API: Move `wpcom/v2/publicize/connections` endpoint to publicize package. [#40607]
- Map block: Improve inspector control UI. [#40837]
- Metadata: Always return internal '_jetpack_dont_email_post_to_subs' meta. [#40723]
- Newsletter: Fix no space under the sidebar toggle. [#40376]
- Photon: Ensure VIP sites are correctly identified to prevent unnecessary early Photonization of URLs. [#39941]
- Premium Content: Fix editor and display CSS for Premium Content buttons. [#40638]
- Restaurant Menu CPT: Convert much of the jQuery usage to JavaScript. [#40645]
- Site Migration: Add new option to site options API. [#40552]
- Sync: Synchronize Holiday snow option. [#40478]
- Testing: Remove old instructions. [#40444]
- Tests: Use updated theme in tests. [#40634]
- Updated package dependencies. [#40363] [#40515] [#40564] [#40693] [#40784] [#40792] [#40798] [#40800] [#40810] [#40811] [#40813] [#40815] [#40830] [#40831] [#40844]
- VideoPress: Catch TypeError when theme specifies $content_width as a string. [#40790]
- WordAds: Migration of ad formats from IPONWEB to WATL. [#40308]

## 14.1 - 2024-12-03
### Enhancements
- Image CDN: Use preconnect resource hints instead of dns-prefetch to improve performance. [#39883]
- Likes Block: Allow hiding avatars. [#40282]
- My Jetpack: Update the recommendations section in My Jetpack to include a slider interaction for the cards. [#39850]
- Social: Add a new toggle for Social UTM tracking. [#39998]
- Social: Add permissions warning for LinkedIn connections. [#40220]
- Social: Post share status in the editor is now immediately available on page load. [#40301]
- Subscriptions: Don't load editor functionality when the module is disabled. [#39802]
- Use wp_register_block_metadata_collection() on WordPress 6.7+ to improve block registration performance by reducing filesystem operations. (See https://core.trac.wordpress.org/changeset/59132) [#40064]

### Improved compatibility
- Components: Update Shortlink and Toolbar related components to ensure compatibility. [#39960]
- Dashboard: Fix toggle component to prevent console warnings. [#40164]
- General: Update minimum PHP version to 7.2. [#40147]
- General: Update minimum WordPress version to 6.6. [#40146]
- Tiled Gallery: Increase accessibility by ensuring images are not classified as interactive when they shouldn't be. [#40241]

### Bug fixes
- AI Assistant: Fix bug with error message when user is not over requests limit. [#40235]
- Comments: Fix reload after posting. [#40140]
- Forms: Improve compatibility with third-party integrations. [#40126] [#40183]
- Licensing: Resolve an issue where revoked licenses were incorrectly treated as unattached. [#40215]
- Social: Fix bug with scheduled resharing when sharing another admin's posts. [#40048]
- Social: Make resharing async in classic editor to fix timeout issues. [#40302]
- Subscribe block: Fix block error when editing. [#40355]
- Subscriptions: Fix template preview and edit links for three toggle settings. [#40142]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Actions: Ensure Deprecations class loads after translations to prevent errors. [#40085]
- Admin: Update deprecation notices. [#39567]
- AI Assistant: Add feature flag for list-to-table transform. [#40078]
- AI Assistant: Add hotfix for input disabled bug (https://github.com/Automattic/wp-calypso/issues/96430). [#40198]
- AI Assistant: Add styles support for featured image AI modal. [#40113]
- AI Assistant: Add "transform list into table" functionality back to AI Assistant. [#40148]
- AI Assistant: Ensure we validate that the transform option exists. [#40186]
- AI Assistant: Fix image generation modal issues. [#40094]
- AI Assistant: Display "turn list into table" menu item only for top-level lists. [#40177]
- Backup: Add "next daily backup" schedule time on admin page. [#39914]
- Bundles: Add growth icon to recommendation upsell. [#40347]
- Classic Theme Helper: Add Testimonial custom post type content. [#40295]
- Dashboard: Fix bug with connection cards in "promotions disabled" mode. [#40179]
- Dashboard: Replace Creator recommendation with Growth. [#40212]
- Deprecation notices: Ensure URLs are correctly generated. [#40093]
- Docs: Update lists of social networks supported by Publicize, to include all the newer networks. [#40248]
- Extra Sidebar Widgets: Update asset enqueuing strategy to ensure compatibility with the Elementor plugin. [#39820]
- General: Add to-test changes for Jetpack 14.1. [#40331]
- General: Fix TS errors following @wordpress/editor update. [#40291]
- Google Photos Picker: Add Google Photos Picker flow backend API endpoints support. [#40242]
- Google Photos Picker: Update Google Photos external media to support Google Photos Picker API. [#40087]
- Jetpack AI: Check module availability for mapped blocks. [#40336]
- Jetpack AI: Enable transform list to table functionality for all. [#40287]
- Jetpack AI: Image generator modals now properly enable prompt input separately from action button. [#40210]
- Jetpack AI: Increase response cache TTL, add error response caching and increase request timeout. [#40171]
- Jetpack AI: Move transform list to table prompt to backend. [#40237]
- Jetpack AI: Use the right feature control to pick the styles from. [#40265]
- Likes Block: Add a filter to the iframe url to enable future expansion and modularity. [#40276]
- Newsletter: Update form labels for welcome message in Settings. [#40254]
- OpenGraph: Minor bug fixing. [#39749]
- Plans: Add Jetpack Growth constants to prevent error on My Plan section. [#40176]
- Podcast Player Block: Fix "Uncaught TypeError" error. [#40121]
- Search: Add ability to customize order of results. [#36378]
- Sharing: Fix infinite reload issue on Jetpack Sharing settings. [#40089]
- Sharing: Optimize the Sharing module hook callback. [#40128]
- Slideshow Block: Fix width when used inside a Row block. [#40041]
- Social: Add UTM option to sync. [#40144]
- Social: Change "Activate" button in the editor to link. [#40390]
- Social: Change My Jetpack CTA from "Learn more" to "Activate". [#40359]
- Social: Fix undefined index error on specific WordPress.com environments. [#40337]
- Subscriptions: Ensure site URL is correctly detected when handling the comment subscription modal. [#40129]
- Sync: Add test to ensure Full Sync order  matches config. [#40100]
- Themes: Fix race condition when loading theme compatibility files. [#40075]
- Update @wordpress/editor to the latest version. [#40373]
- Updated composer.lock file. [#40032]
- Updated dependencies. [#40286]
- Updated package dependencies. [#39999] [#40000] [#40060] [#40116] [#40232] [#40288]
- Update feature for stats in growth to 10K instead of 100K. [#40312]
- Widgets: Remove old migration code. [#40073]
- Write Brief: Add alternative apostrophe char to spelling mistakes regex. [#40395]

## 14.0 - 2024-11-07
### Major enhancements
- Newsletters: Add email previews and a floating subscribe button. [#37722] [#39782]
- Social: Add support for Bluesky. [#39561] [#39659]

### Enhancements
- Newsletters: Allow skipping newsletter modals with the "jetpack_skip_subscription_popup" URL query param. [#39644]
- Newsletters: Update the default "reply to" setting value from not allowed to replies being posted as public comments. [#39657]
- Performance: Optimize CSS for better page load performance and improve sitemap write efficiency. [#39518] [#39572]

### Improved compatibility
- Embed Blocks: Append 'Embed' to Facebook and Instagram embed blocks' titles. [#39970]
- Filters: Update "plugin_action_links" filter parameter to avoid conflicts with other plugins. [#39681]
- General: Ensure correct display of notices when running an old version of WordPress. [#39745]
- General: Indicate compatibility with WordPress 6.7. [#39786] [#39877]
- Image Block: Make the external media picker button consistent with other Image Block buttons. [#39985]
- Image CDN: URL encode image path parts for RSS feed compatibility. [#39560]
- Related Posts: Allow Related Posts on non-post CPTs where the block is already able to be used. [#39730]

### Bug fixes
- AI Assistant: Fix false-positive spelling errors in Write Brief. [#39735] [#39880]
- Carousel: Further improve accessibility by being more selective over which images to apply attributes to. [#39913]
- Contact Form: Ensure that submitted forms can only be accessed by logged in users allowed to view form submissions. [#39759]
- General: Include `wp-polyfill` as a script dependency only when needed. [#39629]
- Goodreads Block: Avoid PHP warnings caused by missing attributes when rendering. [#39713]
- Google Fonts: Fix module not fully loading in certain scenarios. [#39977]
- Map Block: Prevent overlap with other blocks placed below. [#39744]
- Newsletters: Fix "Enable featured image on your new post emails" and "Use excerpt" settings. [#39700] [#39815]
- Sharing: Ensure the sharing settings can be accessed even when the user is not connected to WordPress.com. [#39677]
- Slideshow Block: Ensure the block renders correctly inside an iframe editor. [#39551]
- Social: Fix the maximum video length for Instagram Business reels. [#39930]
- Social: Prevent share status styles from causing text overflow or affecting other elements on the page. [#39599] [#39991]
- Stats: Fix top post card on the Insights page. [#39691]
- Subscribe Block: Fix styling for the number of subscribers in the post editor sidebar. [#39929]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Menu: Adding tests to check for 'current' class when menu item selected. [#39374]
- Blocks: Initialize connection assets in Story block. [#39870]
- Blogging Prompt: Preserve language on answers link. [#36730]
- Code: Add missing deps in calls to the `useSelect` React hook. [#39421]
- Code: Add null check to SAL_Site::posts_status_obj to avoid warnings. [#39727]
- Code: Add siteFragment to JP initial state definition, avoid linter warnings. [#39589]
- Code: Enable test coverage. [#39961]
- Code: Fix PHPUnit coverage warnings. [#39989]
- Code: Run coverage tests in parallel. [#39988]
- Code: Updated package dependencies. [#39594] [#39639] [#39649] [#39653] [#39707]
- Code: Update testing instructions for Jetpack 14.0. [#39957]
- Code: Use React setState instead of directly modifying state. [#39421]
- Connection: Add connection nudge for blocks that are missing it. [#39647]
- Connection: Add tracks to connection banner. [#39732]
- Connection: Fix issue where connection banner was showing for simple sites. [#39687]
- Connection: Show connection nudge instead of error if user is not connected on blogroll block. [#39638]
- Connection: Unify connection nudge design on Jetpack Settings. [#39591]
- Connection: Unify connection related CTAs on At A Glance. [#39585]
- Contact Info: Change block registration code. [#39892]
- Email preview modal: Improve error state visuals. [#39476]
- General: Skip pricing page when connecting from editor blocks. [#39865]
- General: Updated package dependencies. [#39910]
- Hooks: Change several action priorities to ensure translation loading is not triggered too early. [#39841]
- Infinite Scroll: Add isset checks to validate input data. [#39618]
- Jetpack AI: Add instructions to general image generation with styles to to-test file. [#39954]
- Jetpack AI: Add styles dropdown on AI image generator modal. [#39917]
- Jetpack AI: Add testing instructions to to-test.md. [#39866]
- Jetpack AI: Change constant value for fair usage, accept both values on type definitions. [#39705]
- Jetpack AI: Remove reload handler for logo generator modal call. [#39848]
- Jetpack AI: Use new exported component for AI generation modal on GP image generation. [#39864]
- JSON Endpoints: Handle null input for update post endpoint. [#39676]
- Map Block: Display a static map image when the block is rendered in a pattern preview. [#39768]
- Map Block: Remove preview attribute. [#39768]
- Modules: Update any instances where functions are hooked into plugins_loaded, to use a later hook if needed. [#39993]
- Newsletters: Fix 'class Jetpack_Subscriptions_Widget not found' fatal error during REST API. [#39765]
- Related Posts: refine how related posts are made available on singular views in block themes. [#39784]
- REST API: Add site_partner_bundle option to Sites API response. [#39905]
- REST API: Fix upload media endpoint fatals coming from uploads with invalid media type. [#39858]
- Scan: Update Jetpack Scan link in the WP Admin menu. [#39619]
- Slideshow Block: Fix console warning related to images with the same key. [#39821]
- Social: Change order of jetpack social connections. [#40020]
- Social: Optimize the 'admin_init' hook callback for Sharing module. [#39737]
- Stats: Optimize the Stats Admin Bar hook by narrowing down the callback. [#39857]
- Story Block: Avoid error when previewing block styles in development version of the Gutenberg plugin. [#39807]
- Story Block: Fix console warning related to 'key' not being a prop. [#39822]
- Subscribe Block: adjust margin of the notice appearing in the block sidebar. [#39962]
- Subscriptions: Add source attribute for stats to the floating subscribe button. [#39860]
- Tests: Fix unit tests. [#39799]
- Theme Tools: Ensure theme-compat files are still loaded when a compatible theme is used. [#39992]
- Theme Tools: Fix race condition when loading theme compatibility files. [#40075]
- Update "My Plan" page to only show Google Analytics for WoA sites. [#40044]
- Verbum Comments: Update resize logic. [#39791]
- VideoPress: Update VideoPress notice URL on Media Library. [#39731]
- Widget Visibility: Add check to ensure post exists before accesing post_author. [#39746]
- Write Brief: Load unconfident words from backend and update caching. [#39975]

## 13.9.1 - 2024-10-14
### Bug fixes
- Contact Form: Ensure that submitted forms can only be accessed by logged in users allowed to view form submissions. [#39759]

## 13.9 - 2024-10-01
### Major Enhancements
- Jetpack plugin: Remove the 'WordPress.com Toolbar' module. [#39406]

### Enhancements
- Blocks: Transition from an option to a module to improve caching. [#39449]
- Jetpack AI: Add AI SEO title optimization. [#39363]
- Jetpack Stats: Do not check for capabilities if the user is not signed in when deciding whether to show the admin bar widget. [#39402]
- My Jetpack: Visual update to the GlobalNotice component for better mobile presentation. [#39537]
- Performance: Set the concatenated CSS to off by default. The era where this was helpful is passing. [#39486]
- SSO: Remove legacy codebase in favor of the newer SSO codebase introduced in Jetpack 13.5. [#39327]

### Improved compatibility
- Dashboard: Disable portfolio toggle if theme supports portfolio for specific environments. [#39508]

### Bug fixes
- Ai Assistant: Do not show Jetpack AI excerpt UI outside of correct context. [#39248]
- AI Assistant: Fix Write Brief highlight position on spelling mistake following ignored special word. [#39282]
- AI Assistant: Remove autofocus on extended blocks while previewing. [#39216]
- AI Content Lens: Fix the feature of the AI Content Lens is gone. [#39292]
- Blocks: Prevent Memberships blocks from being registered when the site is not connected to Jetpack. [#39390]
- Dashboard: Display the yearly Stats plan in the Jetpack dashboard immediately after you've purchased the plan. [#39326]
- Help Center: Fix the icon color when previewing color scheme. [#39371]
- Hosting Configuration: Make the menu title under the settings the same as the destination. [#39183]
- Jetpack REST API: Fix missing requirement in admin-menu endpoint. [#39256]
- Shortcode: Fix the YouTube URL embedding failure due to the trailing question mark of the ID. [#39309]
- Shortcode: Fix the YouTube URL for the private videos. [#39454]
- Shortcode: Fix the YouTube URL for the `/embed` type. [#39502]
- Sidebar: Show correct product name for "VaultPress Backup". [#39203]
- Social: Fix social previews button sometimes not fitting all the text. [#39430]
- Subscriptions: Fix added slashes in the Follow Blog widget. [#39433]
- WooCommerce Analytics: Check whether a constant is defined before attempting to use it, for compatibility with WooCommerce <8.4.0. [#39306]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- A4A: Add `is_a4a_dev_site` to `jetpack_response_field_additions`. [#39373]
- AI Assistant: Optimize repeated requests for unavailable WPCOM. [#39218]
- AI Assistant: Remove dead code from transformative extensions. [#39245]
- AI Assistant: Update empty help text for Write Brief. [#39204]
- Akismet/Anti-spam: Always use Akismet logo in plugin header. [#39047]
- Blocks: Fix 'Division by zero' fatal error in the Story block. [#39577]
- Blocks: Get active element or selection from target element's document instead of the global `document`. [#39364]
- Build: Do not ship TypeScript files in the production version of Jetpack. [#39428]
- Connection: Move features enabled rest endpoint into the Jetpack plugin. [#39475]
- Content Options: Ensure the feature is loaded via the Classic Theme Helper package instead of Jetpack module. [#39210]
- Custom Content Types: Require feature along with portfolios from the Classic Theme Helper package. [#39268]
- Custom CSS: Remove outdated link from admin menu. [#39169]
- Dashboard: Add icons for all product cards. [#39513]
- Dashboard: Clean and deprecate unused functionality on Jetpack admin pages. [#39547]
- Dashboard: Enable Users -> Profile on all sites. [#39181]
- Dashboard: Make dashboard gracefully fail when user data fetch failed. [#39179]
- Dashboard: Only display the Jetpack menu for contributor roles and above. [#39081]
- Dashboard: Remove deprecated IDC flag from admin pages. [#39531]
- Dashboard: Remove user connection nudges where they aren't needed. Add user connection nudges where needed. [#39533]
- Deprecated Jetpack Onboarding system. [#39229]
- Email preview: Fix disabling pointer events preventing scroll in Firefox. [#39457]
- General: Added test instructions for Jetpack 13.9. [#39481]
- General: Create the 'features/available' REST endpoint. [#39442]
- General: Move leading and trailing spaces out of i18n messages. Use en-dash for numeric ranges in i18n messages. [#39305]
- General: Replace error triggering with thrown exceptions for PHP 8.4 compatibility. [#39187]
- General: Send non-connected users to a "connect after checkout" flow. [#39444]
- General: Updated connection js to load its bundle via connection package. [#38877]
- General: Use React properties rather than pass-throughs (e.g. `className` rather than `class`). [#39414]
- Infinite scroll: Remove unused code. [#39570]
- Jetpack AI: Add the beta flag to support styles dropdown on the logo generator. [#39510]
- Jetpack AI: Fix checkout URL redirect to the right yearly product. [#39323]
- Jetpack AI: Pass prop/flag to `showStyleSelector` on the logo generator modal. [#39530]
- Jetpack AI: Point upgrade links and buttons to checkout instead of product interstitial. [#39469]
- Jetpack AI: Remove ai-image and ai-paragraph block code since they are not used and never made it to an actual functional block. [#39304]
- Jetpack AI: Remove style parameter from image generation requests until we mean it. [#39494]
- Jetpack AI: Show button label on logo block toolbar if site's logo is empty. [#39550]
- Jetpack AI: Use custom placeholders on the Jetpack Form AI extension input component. [#39482]
- Jetpack sync: Gutenberg footnotes meta. [#38878]
- Jetpack WAF: Removed deprecation notice as the firewall feature will not be removed in the next release. [#39568]
- Launchpad: Support Launchpad experiment. [#39237]
- Newsletters: UI changes to a not yet released feature. [#39079]
- Premium Content: Remove checks for deprecated function. [#39319]
- Removed launchpad-save-modal. [#39429]
- REST API: Added social share status endpoint for WPCOM. [#39490]
- SEO: Open SEO upsell post in help center. [#39339]
- Site Settings API: Include is_fully_managed_agency_site site option in the response, and allow for its modification. [#39223]
- Social: Added a way to reshare in an asynchronous way. [#39227]
- Social: Cleaned up media auto-conversion backend logic. [#38587]
- Social: Migrated useAdminUiV1 feature flag to new script data. [#39137]
- Social: Remove excessive hook from social logos and genericons. [#39564]
- Stats: Fix the 'invalid date' error on new site stats. [#39284]
- Stats: Remove user connection nudge from Stats module on the dashboard. [#39496]
- Styles: Update styling for external links. [#39337]
- SubscribeBlock: Fix white-space issues. [#39478]
- Subscriptions: Fix Subscribe Modal spacing. [#39199]
- Subscriptions: Hook the Subscribe block only after single post content. [#39188]
- Subscriptions: Make Subscription overlay dismiss cookie a session cookie. [#39097]
- Subscription widget: Fix PHP warnings. [#39458]
- Terms of Service: optimize initialization. [#39286]
- Title Optimization: Handle enter/return key to trigger a generation when they are pressed. [#39399]
- Title Optimization: improve button behaviors when handling errors. [#39554]
- Title Optimization: Properly handle errors and show the correct UI for each. [#39340]
- Updated package dependencies. [#39176] [#39278] [#39288] [#39302] [#39332]
- Updated to not check for onboarding option from the frontend. [#39246]
- WP.com: Ensure portfolios are enabled and working properly on themes that support portfolios. [#39431]
- Write Brief: Turn spelling mistakes and long sentences on by default when the tool is enabled. [#39495]

## 13.8.1 - 2024-09-10
### Bug fixes
- Contact Form: Prevent unexpected payload contents from causing fatal errors. [#39271]
- General: Silence noisy warnings. [#39270] [#39272]
- Jetpack AI: Update default_content filter to not enforce the second parameter type to prevent fatal errors. [#39276]
- REST API: Fix missing requirement in admin-menu endpoint which could lead to a broken admin menu. [#39256]
- Web Application Firewall: Prevent incorrect parsing of unsupported HTTP content types. [#39262]

## 13.8 - 2024-09-04
### Major enhancements
- Custom CSS: Remove feature in favor of WordPress core implementation. [#38865]
- Embeds: Remove YouTube and Vimeo embeds in favor of WordPress core implementation. [#39096]
- WordPress.com Toolbar: The feature has been removed. [#38804]

### Enhancements
- Admin Menu: Update order of Jetpack sub-menu items. [#39095]
- AI Assistant: Add spelling mistakes check for English language. [#39174]
- Newsletters: Add the plugin icon to the Block Editor header, with a dedicated sidebar with an email preview feature. [#39039]
- Social: Display Fediverse creator meta tag when a post has an active Mastodon connection. [#38809]

### Improved compatibility
- Sharing Block: Improve performance when hooking the block into single post templates. [#38727]
- Tiled Galleries: Defer loading of the Tiled Gallery script for improved performance. [#38928]

### Bug fixes
- AI Assistant: Disable Write Brief for free plan users when AI Assistant block is disabled. [#38743]
- AMP: Avoid fatal errors when using Jetpack's classic slideshows on a site where Jetpack blocks are disabled. [#38744]
- Blocks: Ensure the stylesheets for Contact Info and Payment Button blocks are loaded correctly. [#39018]
- Blocks: Fix the editor freeze after inserting a pattern with the Donations block. [#38961]
- Mailchimp Block: Do not attempt to fetch groups when a site is not connected to Mailchimp yet. [#38901]
- REST API: Avoid PHP warnings in the comment endpoint when the parent comment does not exist. [#39102]
- Social Icons Widget: Ensure the social network icons display correctly. [#38965] [#38966]
- Subscriptions: Prevent the subscribe modal from automatically turning on when discussion settings are saved. [#38805]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- A4A: Add a4a_is_dev_site attribute to Sites API response. [#38964]
- AI Assistant: Accept Write Brief typo suggestions. [#39008]
- AI Assistant: Add A8c dictionary. [#39105]
- AI Assistant: Add AI Guidelines link to the AI Assistant sidebar panel. [#39094]
- AI Assistant: Add FeatureControl to Write Brief. [#39168]
- AI Assistant: Add flag for Write Brief typo detection support. [#38895]
- AI Assistant: Add general improvements in Breve UX. [#38856]
- AI Assistant: Add namespace to Write Brief CSS classes. [#38795]
- AI Assistant: Add option to add word to spelling dictionary. [#39046]
- AI Assistant: Add retry event for Write Brief. [#39082]
- AI Assistant: Add retry for Write Brief. [#38998]
- AI Assistant: Add spelling mistake detection to Write Brief. [#38923]
- AI Assistant: Allow dismiss suggestion in all states. [#38848]
- AI Assistant: Change Write Brief type markup and restrict types. [#38867]
- AI Assistant: Do not mark words starting with special characters as spelling mistakes. [#39044]
- AI Assistant: Fix flickering when adding word to Write Brief dictionary. [#39087]
- AI Assistant: Limit popover height and fix anchorless popover. [#39109]
- AI Assistant: Load dictionaries from CDN. [#38943]
- AI Assistant: Recompute Write Brief highlights when dictionary is loaded. [#38999]
- AI Assistant: Remove dead Write Brief code. [#39089]
- AI Assistant: Remove unique-id sass function call from animation name. [#38922]
- AI Assistant: Remove Write Brief highlight popover when feature is disabled. [#38814]
- AI Assistant: Update connection button text. [#39031]
- Blocks: Ensure function is loaded even if blocks aren't enabled. [#39070]
- Blocks: Update the button block to v3 API. [#38916]
- Classic Theme Helper: Adding Portfolio custom post type content. [#39134]
- Code: Cleaning up usage of 'javascript:' in URLs. [#38783]
- Code: Making sure useRef includes an argument. [#38765]
- Components: React cleanup for React 19 compatibility. [#38762]
- Contact Form: Prevent direct file access. [#38982]
- Contact Form: Remove deprecated functionality. [#38786]
- Content Options: Moving content to Classic Theme Helper package. [#39028]
- Dashboard: Remove extra link in banner to invite admins to activate stats. [#39026]
- Email preview: Ensure the email is visible. [#38934]
- General: Adds to-test.md contents for Jetpack 13.8. [#39071]
- General: Adds tracks to featured flagged feature. [#39032]
- General: Fix incorrect case fall-through in `_inc/client/state/site/reducer.js`. [#39000]
- General: Updated package dependencies. [#39004]
- Google Analytics: Delete the Google Analytics removal notices. [#38882]
- Jetpack AI: Add usage policy link and renewal date to fair usage messaging. [#39085]
- Jetpack AI: Fix bug that showed extra spacing on the AI Assistant block inspector area. [#39142]
- Jetpack AI: Handle fair usage limit messaging on the UI. [#39043]
- Jetpack AI: Hide usagepanel when tier plans are disabled. Show QuotaExceededMessage instead of nudges. [#39090]
- Jetpack AI: Register the ai-title-optimization-keywords-support beta flag. [#38891]
- Jetpack AI: Remove hardcoded limit on image generation, it's handled by backend. [#39126]
- Jetpack AI: Support fair usage messaging on the Extension AI Control component. [#39103]
- Jetpack AI: Update fair usage messaging on the sidebar. [#39122]
- Jetpack Color & Tonesque: Add deprecation warning in the codebase. [#38338]
- Legacy Widgets: Ensure widgets are available for Simple sites until the block API is fixed. [#38610]
- Likes Block: Add keywords. [#38778]
- Map Block: Allow maps on WordPress.com to be selectable. [#38956]
- Media: Support video and audio shortcodes in Media Extractor. [#38556]
- Monetize: Support more currencies. [#38968]
- Newsletters: Don't prompt for connection on Simple sites. [#39064]
- Newsletters: Fix redirecting after comment when subscription modal is disabled. [#39027]
- Newsletters: Improve Sender Name and Reply-to settings. [#38833]
- Newsletters: Make preview non-clickable. [#39035]
- Notifications: Use profile locale to match menu language. [#38871]
- Open Graph Meta Tags: Check if the Open Graph integration in the ActivityPub plugin is active instead of checking for the class. [#38875]
- Open Graph Meta Tags: Do not display Fediverse tag on WordPress.com Simple. [#38874]
- Paywall Block: Improve styles. [#38837]
- Protect: Make allow list settings always accessible. [#38886]
- Publicize: Fixed a warning with undefined variables. [#38781]
- REST API: Add a /wpcom/v2/profile endpoint that returns user profile, admin color and locale. [#38879]
- Security Settings: Redirect to Protect dashboard for Firewall settings, when available. [#38655] [#38741]
- Sharing: Remove functions that were deprecated in Jetpack 11.0. [#38991]
- Site Breadcrumbs: Requiring the feature from the Classic Theme Helper package. [#38931]
- Site Breadcrumbs: Wrapping functions in function_exists as part of functionality move to package. [#38880]
- Slideshow Shortcode: Remove deprecated JS functionality and remove majority of jQuery. [#39050]
- Social: Moved PostPublishPanels component to publicize-coomponents package. [#39049]
- Social: Updated intial state logic to use the new consolidated initial state. [#38606]
- Social: Updated the share status modal to render it globally. [#39116]
- Social Links: Requiring feature from Classic Theme Helper package instead of Jetpack module. [#38730]
- Social Menus: Switch to more appropriate method of calling the SVG icon file. [#39136]
- Stats: Moved stats to the top of the Jetpack menu. [#39061]
- Subscribe Block: p tag styles leaking in from theme. [#38840]
- Subscriptions: Render the close button lower than the marketing bar. [#39065]
- SVG Optimizations: Revert recent SVG image optimizations. [#38981]
- Sync: Add a new callable for Sync Active Modules. [#38831]
- Tests: Fixed CSSTidy loading in tests. [#37859]
- Tests: Removed react-test-renderer as not in use. [#38755]
- Title Optimization: Add keywords section to UI and make it send the keywords on the request. [#38921]
- Title Optimization: Change UI labels when keywords beta flag is enabled. [#38911]
- Title Optimization: Include feedback link on the footer. [#38940]
- Top Posts & Pages Block: Ensure deleted content does not display. [#37251]
- Updated package dependencies. [#38662] [#38665] [#38745] [#38822] [#39111]
- Update Quick Start instructions. [#39059]
- WP.com: Hide the Customizer link on WP.com sites. [#38852]

## 13.7 - 2024-08-06
### Enhancements
- AI Assistant: Add feedback link to the sidebar. [#38528]
- AI Assistant: Breve UI enhancements. [#38545]
- AI Assistant: Disable first Breve hover on mobile. [#38527]
- AI Assistant: Disable long sentences Breve feature by default. [#38508]
- AI Assistant: Enable Breve for 10% of production sites. [#38465]
- AI Assistant: Enable Breve for 20% of production sites. [#38572]
- AI Assistant: Make Jetpack Breve available to general public. [#38697]
- AI Assistant: The general purpose image generator is now available to all users. [#38203]
- Blocks: Add the EventCoutdown block. [#38250]
- Blocks: Add the Timeline block. [#38255]
- Dashboard: Add a dashboard card for AI Assistant. [#38413]
- General: Losslessly optimized PNG images. [#38398]
- Jetpack: Port additional Full Site Editing features from WP Cloud. [#38212]
- Jetpack AI: Enable the AI Logo generator extension. [#38696]
- Jetpack Newsletter: Add Jetpack Newsletter menu with preview option. [#38675]
- Newsletter: Improve the modal overlay. [#38266]
- Security: Add separate IP allow and block list toggles in Web Application Firewall settings. [#38267]
- Settings: Add a link to the AI assistant product page. [#38414]
- Site Editor: Remove extra site editor notices in favor of the ones provided by WordPress directly. [#38459]
- Social: Added recommendation steps for the Social plan. [#38219]
- Subscriptions: Add command palette commands for quickly changing post access. [#37716]
- Subscriptions: Implemented a more dynamic approach to displaying the modal. [#38079]
- Subscriptions: Improve the Subscribe block loading animation. [#38174]

### Improved compatibility
- Blocks: Changed the use of default parameters in the Map block for React 19 compatibility. [#38274]
- Contact Form: Ensure checkboxes are properly displayed when using the Twenty Twenty or the Twenty Twenty One theme. [#38407]
- General: Remove code for compatibility with WordPress versions before 6.5. [#38386]
- General: Update WordPress version requirements to WordPress 6.5. [#38382]
- Masterbar: Always show the notification bell. [#38494]

### Bug fixes
- Blocks: Check if the fontFamily block attribute is a string before trying to format. [#38321]
- Donations Block: Fix undefined array key warnings with old/malformed blocks. [#38281]
- Jetpack Comments: Fix replying to comments in Chrome when logged in to both WordPress.com and Jetpack. [#38554]
- Like block: Fix warning displayed when trying to load the Like block on unsupported pages. [#38199]
- Sharing: Do not include Gravatar images in Open Graph Meta tags. [#38692]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin: Redirect Jetpack pages. [#38148]
- Admin bar: Help center and notification icons now follow color scheme. [#38672]
- Admin page: Remove propTypes and defaultProps from code due to React legacy code warnings. [#38546]
- AI Assistant: Add ambiguous words to proofread features list. [#38292]
- AI Assistant: Add animation on loading for AI Proofread. [#38541]
- AI Assistant: Add events for Breve. [#38481]
- AI Assistant: Add feature to tracks event. [#38207]
- AI Assistant: Add ignore button for AI Proofread. [#38517]
- AI Assistant: Add long sentences feature to proofread. [#38314]
- AI Assistant: Add Popover content for AI Proofread. [#38290]
- AI Assistant: Breve UI and text enhancements. [#38553]
- AI Assistant: Change Breve readability score text. [#38620]
- AI Assistant: Disable AI Proofread by default. [#38715]
- AI Assistant: Display AI sidebar on first highlight hover. [#38468]
- AI Assistant: Fix block inserter behavior when Breve is enabled. [#38483]
- AI Assistant: Fix blocks content definition. [#38270]
- AI Assistant: Fix highlight not working on formatted texts. [#38540]
- AI Assistant: Integrate AI Proofread toggle with code. [#38280]
- AI Assistant: Release Breve for 50% of sites. [#38604]
- AI Assistant: Remove Breve readability star. [#38524]
- AI Assistant: Remove slash highlights on Breve. [#38700]
- AI Assistant: Rename Breve and proofread entries on sidebar [#38456]
- AI Assistant: Update Breve implementation to React. [#38125]
- AI Assistant: Update Breve toggle location. [#38157]
- AI Breve: Update highlight. [#38189]
- AI Logo Generator: Extend the site logo block to include an AI button on the toolbar. [#38439]
- AI Logo Generator: Fix the retry button when a feature request fails. [#38630]
- AI Logo Generator: Only extend the logo block when the AI Assistant is available and not hidden on the editor. [#38603]
- AI Logo Generator: Release site logo extension to 10% of sites. [#38646]
- AI Logo Generator: Support saving the logo and the icon when an image is ready. [#38552]
- AI Proofread: Add long sentences and unconfident word checks. [#38443]
- AI Proofread: Add suggestions handling on AI Proofread. [#38344]
- AI Proofread: Change Breve request endpoint. [#38149]
- AI Proofread: Improve Popover UX on AI Proofread. [#38342]
- AI Proofread: Invalidate Suggestions on AI Proofread based on actions. [#38434]
- AI Proofread: Move prompts to the backend. [#38182]
- AI Proofread: Target specific term occurrence. [#38397]
- AI Proofread: Toggle specific feature. [#38286]
- AI Proofread: Update hover events. [#38261]
- AI Proofread: Update sidebar layout. [#38289]
- AI Proofread: Wrap suggestion text. [#38431]
- Blocks: Honor the `$symbol` arg when passed an unknown currency. [#38281]
- Calypsoify: Removing functionality from Jetpack. [#38259]
- Carousel: Updating event listener to remove unnecessary default event prevention function call. [#38143]
- Classic Theme Helper: Require Responsive Videos and Featured Content files. [#37969]
- Connection Screen: Remove mention of Stats from the list of available free features. [#38328]
- Custom Post Types: Remove Comic post type. [#38307] [#38309]
- Featured Content: Don't call setup for wpcom platform since jetpack-mu-wpcom already takes care of that. [#38215]
- Fix suggestion invalidation on different features. [#38633]
- General: Changing global JSX namespace to React.JSX. [#38585]
- General: Changing ReactDOM.render usage to be via ReactDOM.createRoot. [#38649]
- General: Fix redirect for comments pending approval. [#38301]
- General: Modify the Google Analytics notice to notify of the feature removal. [#38701]
- Google Analytics: Remove the module and its remnants. [#37960]
- Google Fonts: Added an optional filter to short circuit fetching google font data. [#38343]
- Internal updates.
- Jetpack AI: Add action links on sidebar for feature discoverability. [#38531]
- Jetpack AI: Add beta flag to control logo generator extension. [#38322]
- Jetpack AI: Add logo generator codebase to ai-client package and solve issues. [#38391]
- Jetpack AI: Apply text-wrap: pretty to AI assistant sidebar sections. [#38653]
- Jetpack AI: Connect the site logo block extension to AI Logo Generator modal. [#38491]
- Jetpack AI: Fix event tracking of logo generator to inform the proper placement. [#38574]
- Jetpack AI: Remove unused ai-assistant-panel component. [#38489]
- Jetpack AI: useExperiment note. [#38602]
- Jetpack AI Breve: Disable feature toggles on main toggle. [#38678]
- Jetpack AI Breve: Fix popover font and css classnames. [#38161]
- Jetpack AI Image: Include new entrypoint as a button on the image/gallery/slideshow block. [#38123]
- Jetpack AI Image: Trigger featured image auto generation when there is content on the post. [#38262]
- Jetpack AI Image: Use better names when saving images. [#38179]
- Jetpack Blocks: Update Podcast Player blockt to be compatible with React 19. [#38619]
- Jetpack Color and Tonesque: Add existence guard. [#38341]
- Jetpack Dashboard: use flex-start alignment for dash item cards for more consistent header-content spacing. [#38371]
- Jetpack Editor State: Add is_my_jetpack_available to initial state. [#38500]
- Jetpack Social: Added feature flag management. [#38669]
- Jetpack Social: Removed the media auto-conversion UI. [#38497]
- Jetpack Stats: Disable blog stats block for simple sites. [#38564]
- JSON API: Fix Warnings in post endpoints. [#38365]
- Masterbar: Deprecate module files. [#38109]
- MU WPCOM: Move countdown and timeline blocks from jetpack to jetpack-mu-wpcom. [#38298]
- Newsletter: Add source for the paid importer. [#38679]
- Newsletter: Byline settings return the correct default value. [#38435]
- Newsletter: Set all settings on the page disabled when module is disabled. [#38716]
- Newsletter Settings: Fix default value for Full text vs Excerpt. [#38256]
- Newsletter settings: fix reply to example email when comment reply chosen. [#38151]
- Popover: Refactor some code to use refs, adding in tests to future proof. [#38339]
- Premium Content Block: Only show it as a transformation option if group or columns blocks are selected or if multiple blocks are selected. [#38569]
- Random Redirect: Remove module. [#38310]
- Remove Browse sites from sidebar as it's on WordPress logo in masterbar. [#38547]
- Search: Update search close button behaviour. [#38204]
- Security: Remove "new" badge from Jetpack Firewall settings card. [#38415]
- Shortcode: Fix the test-class.gravatar.php tests. [#38582]
- Social Links: Adding a function_exists check within the social-links.php file, to prevent conflicts with package version. [#38593]
- Social Menus: Requiring the feature from the Classic Theme Helper package. [#38297]
- Stats: Ensure Jetpack posts stats link points to WP Admin stats. [#38376]
- Subscriptions: Update Newsletter module toggle label. [#38373]
- Tests: Removing test_sync_maybe_update_core test skip as core bug now fixed. [#38583]
- Tests: Skipping test_sync_maybe_update_core test due to core bug. [#38476]
- Theme tools: Add social menu to Classic Theme Helper package. [#38243]
- Updated package dependencies. [#38132] [#38228] [#38235]
- WooCommerce Analytics: Initialize the module only if is not initialized in WooCommerce core. [#38236]
- WordPress.com REST API: Expose is_a4a_client attribute with sites API response. [#38403]
- WP.com API: Include errors listed for broken themes. [#38642]
- WPCOM API: Return actual value instead of bool for some settings after update. [#38498]
- WPCOM API: Return list of newsletter category IDs after saving. [#38560]
- WPCOM Block Editor: Removing functionality from Jetpack. [#38299]
- WPCOM Connection test: use better ciphers than RC4, which is no longer available on many hosts. [#38393]
- WPCOM Settings API: Add synced options from Jetpack WAF. [#37957]

## 13.6 - 2024-07-02
### Enhancements
- AI Assistant: Hide input when user types on extended block. [#37801]
- Goodreads Block: provide support for additional profile URLs. [#37939]
- Newsletter: Add ability to manage the newsletter byline appearance. [#37997]
- Newsletter: Adding a new toggle to control the newsletter author line. [#37916]
- Newsletter: Email replies can become comments on your blog. [#37995]
- Social: Add Threads preview to Social Previews. [#38003]
- Tiled Gallery: Increase accessibility of Tiled Gallery carousel images. [#37792]

### Improved compatibility
- Block Editor: Ensure that no Jetpack features are displayed in the site editor's sidebar when not necessary. [#37949]
- General: indicate compatibility with the upcoming version of WordPress - 6.6. [#37962]
- Offline Mode: do not display Jetpack's outbound SSL notice when in Offline mode. [#38113]

### Bug fixes
- AI Assistant: Disable extensions when AI Assistant block is hidden. [#38105]
- External Media: Do not display External Media options in the Caption edit field. [#37987]
- External media: Ensure connect URL has the correct blog ID and verification values. [#37689]
- Like block: Fix editor styling. [#37719]
- Publicize: Fix a race condition with refreshing the active social connections. [#38080]
- Slideshow: Ensure whole block is selectable in the editor. [#37683]
- User Content Link Tracking: Check domain before redirecting to subscribe.wordpress.com. [#37798]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added ability to test Jetpack together with wpcomsh. [#37737]
- Add onboarding_segment to site endpoint. [#37751]
- Add placement on Proofread tracking. [#37763]
- Add support for custom behavior on AI Inline Extensions. [#37589]
- Admin menu: Add link to Customizer in sites with block-based theme and custom CSS. [#37761]
- AI Assistant: Add Breve proofread feature flag. [#37986]
- AI Assistant: Add Breve under feature flag. [#38019]
- AI Assistant: Add general image type, cost and feature. [#38042]
- AI Assistant: Avoid auto-starting featured image creation. [#38098]
- AI Assistant: Do not extend Form twice. [#38067]
- AI Assistant: Extract AI Image logic to its own hook. [#37956]
- AI Assistant: Extract the Google Analytics API into a package. [#37358]
- AI Assistant: Introduce AI Image Modal. [#37959]
- AI Assistant: Specific placeholder instruction for featured and general image. [#38008]
- AI Assistant: Update General Image to reuse modal and hooks with expected behavior. [#37991]
- AI Assistant: Update loading state of AI Image. [#38062]
- AI Featured Image: Let the backend decide the model for the image generation. [#37668]
- Blocks: Update blogroll item styling. [#37976]
- Bump Jetpack lock file. [#37870]
- Calypsoify: Deprecating functions and the class. [#37453]
- Carousel: Add empty state for AI Image carousel. [#38004]
- Carousel: Ensure event listeners target relevant Tiled Gallery classes for accessibility fixes. [#37978]
- Change codebase to use clsx instead of classnames. [#37708]
- Classic Theme Helper: Move code from module to package. [#37260]
- Color Schemes: Fix Sakura color issues on masterbar. [#37806]
- Comics CPT: Add deprecation warning. [#37605]
- Custom CSS: Add deprecation warning for Start Fresh option. [#37193]
- Custom CSS: Prevent loading module multiple times. [#37794]
- EU Cookie Law widget: add id attribute to consent form. [#37839]
- External Media: Remove unneeded return value. [#37703]
- Fixed E2E tests navigating to block editor. [#37875]
- Fixed missing CSS vars for SSO modal [#37924]
- Fixed PHP Unit tests for WP trunk. [#37785]
- Fixed Uncaught TypeError in for recommendations CTA. [#37808]
- Fix scroll on typing inside inline extensions. [#37753]
- General: Deprecate jetpack-abtest package. [#37994]
- General: Load dashicon list from 'jetpack-masterbar' package for the admin-menu API endpoint. [#38025]
- General: Remove use of `gutenberg_can_edit_post_type()`. Its replacement has been in WP Core since 6.1. [#38015]
- General: Remove use of `gutenberg_get_block_template()`. Its replacement has been in WP Core since 5.8. [#38015]
- General: Updated dependencies. [#38138]
- Google Analytics: Add deprecation notice for non-Jetpack admin pages. [#38078]
- Google Fonts: Remove code that is no longer needed for WordPress 6.4+. [#38063]
- Infinite Scroll: Ensure missing assets are loaded [#37971]
- Infinite Scroll: Fixed a fatal error from uninitialized Sharing module. [#38114]
- Jetpack admin-menu endpoint: Require masterbar menu load file only on self-hosted sites. [#37891]
- Jetpack AI: Expose the upgrade URL on the feature endpoint, considering current plan and site type. [#37721]
- Jetpack AI: register ai-general-purpose-image-generator beta flag to control the changes we are doing to the image generation tool. [#37749]
- Jetpack AI Image: create first draft of the General Purpose image generator. [#37782]
- Jetpack AI Image: make the general purpose generator set the image on the image block. [#37834]
- Jetpack AI Image: Show notice when image gets saved to the media library. [#38077]
- Jetpack AI Image: Trigger an image generation on Enter keypress. [#38103]
- Jetpack AI Image: Use error notice instead of warning for the upgrade nudge. [#38050]
- Map Block: Handle React's Strict Mode correctly for Mapbox maps. [#37918]
- Masterbar: Remove the old fly panel. [#37764]
- Memberships: Fix paid content access in some cases of mixed products. [#37527]
- Move AI Form inline extensions version to production. [#37754]
- Move AI Form to inline extension. [#37589]
- Newsletters: Adds tracks to subscription source. [#38060]
- Newsletters: Make the welcome form more editable. [#37996]
- Payments Block: Localize block variations. [#37661]
- Random Redirect: Add deprecation warning. [#37609]
- Return site_goals option for a site. [#37809]
- Social: Fixed broken connections reconnect link to point it to new connections UI. [#37869]
- SSO: Disabled Two-Step checkbox when jetpack_sso_require_two_step filter is on. [#37907]
- Stats: Point post stats icon to wp-admin. [#38013]
- Subscribe overlay: Use home URL in skip link. [#37711]
- Top Posts & Pages Block: Require that one content type is always set to display. [#36305]
- Updated package dependencies. [#37669] [#37706] [#37767] [#37776] [#37795] [#37796]
- Updated recommendation links for Social. [#37693]
- Updated recommendations section links for Social. [#37678]
- Use correct const to check for inline extensions availability. [#37758]
- Widgets: Minor Subscription widget copy change based on user feedback. [#38040]
- Wordpress.com: Make Jetpack Scan link visible on atomic sites that defaults to wp-admin. [#37724]
- WordPress.com API: Add export and import capabilities to the sites endpoint response. [#34539]
- WPCOM Block Editor: Deprecated functionality and moved it to mu-wpcom. [#37324]

## 13.5 - 2024-06-04
### Enhancements
- AI Assistant: Add AI Assistant to Paragraph, Heading, List, and List Item blocks. [#37386] [#37495] [#37613]
- Newsletters: Add "From" and "Reply to" name settings. [#37362] [#37502]
- Social: Add connection management to editor. [#37405]
- Social: Add the new Jetpack Social plan. [#37619]
- Subscribe Block: Add button-only style. [#37341]
- Subscribe Block: Allow to be placed inside the Navigation block. [#37439]
- Subscriptions: Add a toggle to automatically add Subscribe block to site navigation. [#37464]
- WordAds: Allow inline ads to be added within post content. [#37170]

### Improved compatibility
- Notifications: Update notification icon to match WordPress.com. [#37625]
- SSO: Improve accessibility of tooltips on WP Admin users page. [#37302]
- Stats: Deprecate old Stats experience. [#37591]

### Bug fixes
- Slideshow: Ensure autoplay works correctly. [#37378]
- WordAds: Prevent fatal error when post content is null. [#37384]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add behavior support on AI inline extensions. [#37624]
- Add some missing abstract methods to SAL_Site, and implement in Jetpack_Site. [#37344]
- Add support for custom behavior on AI inline extensions. [#37634]
- AI Assistant: Add auto-scroll to inline extension. [#37481]
- AI Assistant: Add chat history to inline extension [#37429]
- AI Assistant: Add events to inline extensions. [#37297]
- AI Assistant: Add List and List Item inline extensions. [#37564]
- AI Assistant: Add messages to inline extensions. [#37224]
- AI Assistant: Add paragraph inline extension. [#37461]
- AI Assistant: Change way messages are built for inline extensions. [#37245]
- AI Assistant: Fallback to transformation when multiple blocks are selected. [#37632]
- AI Assistant: Fix inline extension styles on P2 and some themes. [#37336]
- AI Assistant: Fix input z-index on moving block with inline extension. [#37322]
- AI Assistant: Fix selected block while using the AI Assistant extension on a nested block. [#37519]
- AI Assistant: Fix try again behavior on inline extensions. [#37250]
- AI Assistant: Inline extension testing feedback changes. [#37365]
- AI Assistant: Toggle inline AI input on Ask AI Assistant button. [#37480]
- AI Featured Image: Add site type and image model to events being tracked on the tool. [#37474]
- AI Featured Image: add support to Stable Diffusion image generation. [#37413]
- Blocks: Remove External Link icon styling fix now that the change has been made in WordPress itself. [#37394]
- Blocks: When outputting JSON data in inline script tags, only use `JSON_UNESCAPED_UNICODE` when the blog charset is UTF-8. [#37285]
- Carousel: Adjust logic when fetching info about attachment. [#37580]
- Connection: Update connection ToS messaging. [#37536]
- Correctly highlight Dashboard and Settings submenu in WoA sites that show My Jetpack. [#37572]
- Custom CSS: Add deprecation warning in codebase. [#37163]
- Deprecated Errors class. [#37451]
- External Media: support editor changes in WordPress 6.5. [#36188]
- Extract Google Analytics tests into the package. [#37246]
- Fix an occasional PHP warning when iterating over menu items in the masterbar module. [#37315]
- Fixed a warning thrown by the gravatar profile widget. [#37313]
- Fixed TS compile error for image imports in js-packages. [#37211]
- Fix looping API bug on Posts page [#37635]
- Fix settings endpoint when subscription_options is not modified. [#37190]
- Fix `SAL_Token::is_global()`. [#37344]
- Google Analytics: switch the module to use the package. [#37189]
- Improve performance of `get_revisions` function [#37651]
- Jetpack AI: Change upgrade prompt click target to new tab. [#37460]
- Jetpack AI: Open AI Control upgrade links in a new tab. [#37629]
- Jetpack AI: Open upgrade paths in new tab on every upgrade entry point. [#37457]
- Jetpack AI: Open upgrade prompt from pre-publish in a new tab. [#37630]
- Jetpack AI: Update copy of proofread/feedback tool. [#37611]
- Jetpack Menu: Add Scan submenu to Jetpack to show history scans. [#37459]
- Jetpack_Currencies: Fix PHP8 fatal error in format_price when passing a string in number_format [#37530]
- Minor typos [#37387]
- Monetize: correctly updates and delete paid content meta. [#37346]
- Move title optimization to production. [#37334]
- Newsletters: Add tracks to email settings. [#37121]
- Newsletters: Improvements to prepublish panel. [#37247]
- Notifications: Ensures cache buster is available for wpcom-notes-admin-bar script. [#37215]
- Pass suggestion from AI inline extensions to `onBlockDone`. [#37636]
- Pay with PayPal: Ensure prices are correctly formatted. [#37534]
- Prevent JS error when subscription module is not enabled. [#36276]
- Remove the `jetpack-identity-crisis` dependency. [#36968]
- Remove wp-windows8 gallery shortcode special case in WPCOM API post endpoint. [#37243]
- Remove `jetpack_server_sandbox()` and `jetpack_server_sandbox_request_parameters()`. [#37344]
- Remove `Jetpack_User_Agent_Info::is_OperaMobile()`. [#37344]
- Rendered GlobalNotices component. [#37237]
- Sanitize the preload value for video shortcodes and blocks. [#37271]
- Sharing button: Increase performance on p2020 theme. [#37497]
- Social: Add width to connection management container. [#37490]
- Social: Change how Jetpack social connections are stored on the local site. [#37500]
- Social: Modify initial state. [#37644]
- Social: Update the initial state fields for WP.com. [#37532]
- Social: Update upgrade nudges to use the new plan. [#37638]
- SSO: Fix tooltip display on view all users page. [#37257]
- SSO: Switch to loading feature from the Connection package. [#37153]
- Stats: Deprecate old stats experience. [#37614]
- Subscription paywall: Simplify paid access question for logged out subscribers. [#37434]
- Subscriptions: Add comment as a subscription reply to type only availave for simple sites now. [#37244]
- Subscriptions: Add name to the overlay group block. [#37574]
- Subscriptions: Add setting headings to divide toggles into groups. [#37576]
- Subscriptions: Add Subscribe Overlay toggle. [#37433]
- Subscriptions: Add Welcome Overlay behind the feature flag. [#37372]
- Subscriptions: Do not clear the subscriber email when current user is empty. [#37485]
- Subscriptions: Fix class Abstract_Token_Subscription_Service not found error. [#37206]
- Subscriptions: Release subscription overlay and Subscribe block navigation placement. [#37594]
- Subscriptions: Remove extraneous "support info" bubble in settings. [#37281]
- Subscriptions: Subscribe Overlay default tagline. [#37446]
- Subscriptions: Subscription overlay fixes. [#37503]
- Tiled Gallery: Fix view rendering issues. [#37213]
- Tiled Gallery: Force image aspect ratio for square and circle styles. [#37627]
- Updated package dependencies. [#36964] [#37348] [#37379] [#37380] [#37382]
- Updated phan baseline files. [#37151]
- Update invite user error response logging. [#37144]
- Update sizes and spacings on Title Optimization. [#37333]
- WordPress.com Toolbar: Remove "My Sites" text and only display icon. [#37314]

## 13.4.3 - 2024-05-16
### Bug fixes
- Social: Prevent multiple uncached requests for images during frontend requests. [#37368] [#37411]

## 13.4.2 - 2024-05-13
### Bug fixes
- Tiled Gallery: Fix view rendering issues. [#37213]

## 13.4.1 - 2024-05-10
### Bug fixes
- Contact Form: Unhook the jetpack_form_register_pattern function to prevent unwanted deprecation notices. [#37278]

## 13.4 - 2024-05-07
### Enhancements
- Jetpack AI: Add an AI Featured Image Generator. [#36709] [#36806] [#36812] [#36822] [#36831] [#36863] [#36865] [#36868] [#36899] [#36926] [#36963] [#36965] [#37086] [#37166] [#37209] [#37219]
- Newsletters: Manage subscribers in Jetpack Cloud. [#37155]
- Newsletters: Add a "Reply-to" setting for newsletter emails. [#37011]
- Newsletters: Add filters for controlling the Subscribe Modal load time and the edit capability for the Newsletter Block Meta. [#36374] [#36909]
- Paid Content Block: Use a login flow matching the Subscribe Block. [#37178]
- WordAds: Ensure that ads.txt works on subdirectory websites. [#36887]

### Improved compatibility
- General: WordPress 6.4 is now the minimum required version. [#37047] [#37049]
- Theme Tools: Site-logo and devicepx are deprecated. Use WordPress Core's custom-logo or logo block instead. [#37109] [#37116]
- WordPress.com Toolbar: Avoid fatal errors when using other menu management plugins while the WordPress.com Toolbar feature is active. [#36783]

### Bug fixes
- Google Fonts: Avoid theme fonts overriding the default fonts so fonts with a specific font weight that are not supported by the provided theme can be rendered correctly. [#37050]
- Secure Sign-On: Disable the WordPress.com invitation setup on Multisite. [#36690]
- Sidebar: Fix double arrows being shown on active menu items in RTL mode. [#37204]
- Theme Tools: Fix deprecation notices in the color management library. [#36789]
- VideoPress: Fix an XSS vulnerability in VideoPress shortcodes. [#37271]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: Add acceptance for title optimization. [#37078]
- AI Assistant: Add cancel action for title optimization. [#37080]
- AI Assistant: Add error handling on Title Optimization. [#37195]
- AI Assistant: Add inline extensions feature flag. [#37082]
- AI Assistant: Add partial heading inline extension. [#37087]
- AI Assistant: Add title optimization as beta [#37001]
- AI Assistant: Add title optimization Jetpack sidebar entry. [#37002]
- AI Assistant: Add title optimization modal content. [#37003]
- AI Assistant: Add tracks and new entries for title optimization. [#37180]
- AI Assistant: Add undo functionality and fix input with iframe. [#37200]
- AI Assistant: Extract Markdown and HTML conversions to AI Client. [#36906]
- AI Assistant: Fix AI Control positioning on inline extension. [#37145]
- AI Assistant: Link toolbar actions to requests on inline extensions. [#37168]
- AI Assistant: Remove AI Playground. [#36808]
- AI Assistant: Remove old deadcode from image modal. [#36683]
- AI Assistant: Rename useSuggestionsFromOpenAI to useAIAssistant and deduplicate suggestion logic. [#36869]
- AI Assistant: Scroll to bottom of current block as suggestions keep coming. [#36569]
- AI Assistant: Separate toolbar dropdown logic and UI. [#37016]
- AI Assistant: Update AIControl imports. [#36967]
- AI Featured Image: Add request counter to UI. [#36744]
- API Docs: Fix example request for media add and update endpoints. [#37072]
- Block Editor: Avoid relying on the Jetpack class. [#37074]
- Block Editor: Fix auto scroll on iframe editor. [#36726]
- Block Editor: Update button props to match latest changes in WordPress 6.5. [#36318]
- Block Editor: Update blocks to use API version 3. [#36701] [#36742] [#36827] [#36852] [#36854] [#36858] [#36859] [#36864]
- Block Scaffolding: Update API version in template. [#36955]
- Blocks: Move localizable strings out of the metadata attributes field. [#36724]
- Business Hours Block: Refactor Edit component and fix time formatting in preview mode. [#36785] [#36786]
- CLI: Make `wp jetpack publicize` work again. [#36988]
- Carousel: Add extra isset check to avoid warnings. [#36681]
- Carousel: Ensure that disabling the feature on WordPress.com Simple brings back Core's Lightbox back. [#36914]
- CloudFlare Analytics: deprecate feature and move to mu-wpcom. [#37061]
- Contact Form: Removing code and renaming relevant references to ensure we use the package version of the contact form. [#37157]
- Cookie Consent: Localize default text. [#37012]
- Donations Block: Fix non-localized strings. [#36951]
- Donations Block: Show Stripe nudge if not connected. [#36841]
- Enhanced Distribution: Remove deprecated module file. [#37032]
- Eventbrite Block: Refactor Edit component to function. [#36739]
- Featured Image: Add 'Carousel' to 'Featured Image'. [#36834]
- Google Docs Embed: Fix non localized strings. [#36993]
- Google Fonts: Add filter to conditionally skip loading. [#36980]
- I18n: Fix translation issues for default attributes. [#36695]
- Janitorial: Deprecate methods in Jetpack class in favor of methods from the Connection package. [#36989]
- Janitorial: Remove unnecessary react imports. [#36904]
- Janitorial: Update interface of Usage Counter on Jetpack Plugin. [#37216]
- Janitorial: Use wp_admin_notice function introduced in WP 6.4 to display notices. [#37051]
- MailChimp Block: Refactor Edit component to function. [#36746]
- Map Block: Refactor Edit component to function. [#36795]
- Markdown Block: Refactor Edit component to function. [#36758]
- Memberships: A minor performance improvement on memberships. [#36821]
- Memberships: Adds a jp_memberships_is_sandboxed item for sync. [#37088]
- Memberships: Improve performance of memberships checks. [#36798]
- Memberships: Make the representation of the end date consistent in membership subscription abbreviation. [#36838]
- Monetize: Move menu item under Jetpack menu for all Classic interface users. [#36995]
- Navigation: Add the 'All Sites' menu. [#36632]
- Navigation: Fix sidebar upsells on Default color scheme to follow Core's. [#37064]
- Navigation: Fixed SIG not visible in Jetpack sidebar. [#36895]
- Navigation: Moved "Theme Showcase" menu registration to jetpack-mu-wpcom package. [#36851]
- Navigation: Specific styles for sidebar upsells are now maintained in separate files for each color scheme. [#37022]
- Navigation: Sync AI plugin content across settings and jetpack sidebar. [#37220]
- Newsletters: Add "Paid newsletter" section to the Newsletter settings [#36975]
- Newsletters: Add Subscriber Login block navigation placement setting to Dotcom Site Settings API. [#37000]
- Newsletters: Add Subscriber Login block navigation placement setting to Sync and Dotcom API. [#36737]
- Newsletters: Add a method to find all plans that are valid for a given newsletter tier. [#37084]
- Newsletters: Add back missing HTML for paywall in emails. [#37117]
- Newsletters: Disable Paid Newsletter settings section when user is not connected to WP.com. [#37149]
- Newsletters: Ensure that the paid subscriber cache is unique to the parameters it consumes. [#36925]
- Newsletters: Fix Subscribed button alignment. [#37066]
- Newsletters: Fix registering block hooks for REST API calls. [#37123]
- Newsletters: Hide subscriber count for already subscribed users. [#37073]
- Newsletters: Link "Subscribed" button to individual subscription page [#37021]
- Newsletters: Move the Newsletter module main toggle to separate section in Newsletter settings. [#37152]
- Newsletters: Only check newsletter plans when inside WP Admin. [#36928]
- Newsletters: The in_site_migration_flow show be a string to allow us to redirect to various flows. [#37099]
- Newsletters: Track "Set up" button clicks. [#37053]
- PHP 8.1: Fix an error trying to run preg_split on array. [#36699]
- Post endpoint: Return a 404 if a post is being trashed but does not exist. [#36768]
- Publicize: Enable SIG even if publicize is disabled. [#36911]
- REST API: Add update_plugins capability to the /sites/%s endpoint. [#36280]
- REST API: Add the ability to filter users in the WPCOM_JSON_API_List_Users_Endpoint endpoint by capability. [#36893]
- REST API: Correctly report Publicize when applicable in `/jetpack/v4/site/benefits` endpoint. [#36988]
- REST API: Create /wpcom/v2/admin-color endpoint that returns admin color scheme. [#36749]
- REST API: Exposed is_deleted attribute with sites API response. [#37142]
- Repeat Visitor Block: Refactor Edit component to function. [#36762]
- SSO: Deprecate in-plugin methods in favor of methods from the Connection package. [#36924]
- Scheduled Updates: Add scheduled updates sync option. [#36877]
- Sharing block: Make sharing options translatable. [#36642]
- Simple Payments Block: Refactor Edit component to a function. [#36809]
- Site Migration: Add handler for the migration_source_site_domain option. [#37100]
- Site Migration: Add in_site_migration_flow to the list of available site options to update and retrieve. This will be used as part of the Site Migration on-boarding flow. [#36974]
- Site Migration: Add migration_source_site_domain to the list of available site options to update and retrieve. This will be used as part of the Site Migration on-boarding flow. [#37060]
- Sitemaps: Ensured that the last modification date from the jetpack_page_sitemap_other_urls filter is considered for the last modification date of the generated sitemap. [#36991]
- Slideshow Block: Refactor Edit component to a function. [#36805]
- Social: Add the userConnectionUrl to initial state to use in Social sidebar. [#36976]
- Social: Added feature flag for social admin UI. [#37134]
- Social: Simplified social network selection for post sharing. [#36734]
- Subscription Site: Release the Subscriber Login navigation placement toggle. [#36717]
- Subscription Widget: Remove "follow" term from confirmation message. [#37135]
- Sync: Add Woocommerce event remove_order_items to Jetpack Sync. [#33748]
- Testimonials: Update Testimonials CPT priority so it always appears below Portfolio Projects. [#36866]
- Theme tools: Use integer casting method that doesn't cause deprecation notices. [#36680]
- Tiled Gallery Block: Don't use image CDN on private WordPress.com simple sites. [#36876]
- Tiled Gallery Block: Refactor Edit component to a function. [#36804]
- Tiled Gallery: Fix round corners style. [#36952]
- Updated package dependencies. [#36760] [#36761] [#36775] [#36788] [#36874] [#37147] [#37148]

## 13.3.1 - 2024-04-10

- Protect: Improved handling of request URLs. [#36833]

## [13.3] - 2024-04-03
### Enhancements
- AI Assistant: Provide per-block quick actions to make them more relevant. [#36393]
- Blocks: "Earn" category renamed to "Monetize". [#36480]
- General: Only show installation errors on Plugins page. [#36390]
- Jetpack AI: When the response includes a title and post title is empty, use provided title as post title. [#36500]
- Member login block: Add ability to hide manage subscription link. [#36602]
- My Jetpack: Trigger red bubble notification when a broken installation is detected. [#36449]
- Newsletters: Display Email settings on Newsletter settings page. [#36290]
- Newsletters: Ensure blog stats and top posts blocks do not render in email newsletters. [#36372]
- Newsletters: Reorder settings cards to improve hierarchy. [#36465]
- Newsletters: Use radio buttons instead of toggles on Email Settings. [#36532]
- Sharing: Add a Bluesky sharing button. [#36181]
- Sharing: add a Threads sharing button and a Threads sharing button block. [#36220]
- Sharing: Add Native (Web Share) button to Sharing Buttons block. [#35967]
- Sharing: Remove Like button from master bar. [#36456]
- Social: Add support for an SMS button. [#36176]

### Improved compatibility
- Carousel: disable WordPress' lightbox option when Jetpack's Carousel feature is activated. [#36565]
- General: Remove methods that were deprecated before the release of Jetpack 10.0, in 2021. [#36157]
- SEO Tools: make the feature available on non-connected sites. [#36528]
- Subscriptions: Remove subscription settings from reading options page. [#36314]

### Bug fixes
- Dashboard: Update the sharing button settings to clarify the available options (block or legacy sharing buttons). [#36473]
- Enhanced Distribution: begin deprecation process as the Firehose is winding down. [#36168]
- Paid Content Block: Fix subscriber view content not rendering in WordPress.com reader. [#36512]
- Sharing: avoid PHP warnings when using custom post types. [#36315]
- Sharing: fix the display of the sharing block in some classic themes. [#36283]
- SSO: Disable WordPress.com invitation functionality for non-connected users. [#36572]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add a function to clear the static cache for Jetpack_Memberships. [#36545]
- Added the possibility of stating if a new invited user is a contractor. [#36479]
- Add function exists check for wp_admin_notice [#36511]
- Add instructions to test the new AI interstitial and product page. [#36566]
- Add metadata to the post to better diagnose need for Reader and Firehose. [#36254]
- Add my home menu to atomic sites in classic view using nav unification. [#36431]
- Add Phan stub for wordpress functions. [#36627]
- Add share debug data toggle on WAF settings [#36377]
- Add site migration endpoint. [#36253]
- Add sso survey modal for users that disable the module [#36387]
- Add tracking to Jetpack review link on plugins page [#36348]
- Add Verbum options to site settings endpoint. [#36505]
- AI Assistant: Register ai-assistant-form-support beta flag to control the form extension we are working on. [#36413]
- AI Assistant: remove "Experimental" label on block name. [#36535]
- AI Assistant: Remove dead code from the suggestions hook. [#36625]
- AI Assistant: Remove unused code [#36621]
- AI Assistant: store function typo fix Aync -> Async. [#36544]
- AI Featured Image: Add sidebar entry [#36414]
- AI Featured Image: Connect the image generation hook to the UI. [#36620]
- AI Featured Image: Disable if requires upgrade or no post content. [#36653]
- AI Featured Image: Improve UX. [#36643]
- AI Featured Image: Save image to library and set as featured. [#36626]
- AI Featured Image: Track events for generating, regenerating and using images. [#36638]
- AI Plugin: Add modal and featured image usage. [#36613]
- AI Proofread: improve upgrade prompt format and translation according to current tier. [#36542]
- Backup: change some error messages to not trigger security scanners [#36496]
- Compile TypeScript extensions in Jetpack. [#35904]
- Contact Form: Add deprecation warnings to Contact Form module codebase. [#36040]
- Contact Form: refactor admin to use forms package [#36224]
- Contact Form: Refactor editor to use Forms package. [#36089]
- Contact Form: Refactor endpoints to use Forms package. [#36087]
- Contact Form: refactor field to use forms package [#36138]
- Contact Form: refactor form to use forms package [#36137]
- Contact Form: refactor plugin to use forms package [#36092]
- Contact Form: refactor shortcode to use forms package [#36135]
- Display Subscribers menu on wp-admin and update links to Jetpack Manage [#36510]
- Editor: Update to the most recent version of the @automattic/calypso-color-schemes package. [#36227]
- Fixed Jetpack Creator going to the wrong screen when the free version is selected. [#36547]
- Fix minor UI issues in premium-content block editor [#36398]
- General: Update to the most recent version of @automattic/calypso-color-schemes. [#36187]
- GitHub Deployments: remove feature flag [#36469]
- Google Embed blocks: Make proportion values translatable. [#36641]
- Jetpack_Portfolio: Prevent a division by 0 fatal when a user uses the shortcode with columns=0 [#36433]
- Login block: Link to subscription management page with site URL as search query.
- Map Block: Fix styling in Row and Stack layout. [#36447]
- Member login block: link to individual subscription management page. [#36200]
- minor change the the menu for selecting images [#36293]
- Newsletter settings: update section title to "subscriptions" [#36343]
- Packages: Add version tracking for identity-crisis package. [#36635]
- Pass API parameter to indicate when deleting a memberships product should cancel subscriptions. [#35735]
- Paywall: Switching accounts URL fix [#36337]
- Paywall: Use Subscriber Login block for the login link. [#36308]
- Pinterest Block: deprecate in favor of the Core Pinterest embed block. [#36075]
- Publicize: prevent panel from jumping after activation [#36362]
- Recipe Block: Make default texts translatable. [#36624]
- Refactor user_is_paid_subscriber to compare against tiers. [#35587]
- Register Sharing settings menu page in offline mode or when Classic wp-admin is enabled. [#36490]
- Removed the feature flag for newsletter categories settings. [#36073]
- RNMobile: Remove code associated with Story block for the mobile native version. [#36151]
- Sharing Block: Remove extra margin previously added to the first button. [#36386]
- Show Browse sites when wp-admin interface is selected and using nav unification. [#36198]
- Social: Ensure the Settings panel is rendered during pre/post publish. [#36654]
- SSO: Add error log on SSO invite. [#36416]
- SSO: add filter allowing one to disable the WordPress.com invite interface. [#36572]
- SSO: fix PHP notices and remove unnecessary PHPCS ignores. [#36589]
- SSO: only enable WordPress.com invite emails by default on the WordPress.com platform. [#36558]
- SSO: Remove jQuery dependency for improved performance. [#36605]
- SSO: simplify the logic when inviting new users to WordPress.com. [#36498]
- SSO: Update copy when inviting users. [#36385]
- SSO: Updated user invitation logic if WooCommerce plugin is activated. [#36140]
- Subscriber Login: Prevent the HTTP 301 redirection for Atomic sites. [#36311]
- Subscriber Login: Remove the premium content cookie specified for the blog on logging out. [#35441]
- Subscription login block: Switch to singular "manage subscription". [#36603]
- Subscriptions: Add missing padding param to the Subscriber popup markup. [#36619]
- Subscriptions: Add Subscribe block post end placement setting to Sync [#36381]
- Subscriptions: Apply the subscriber logout function globally [#36441]
- Subscriptions: Fix empty email for pending confirm paywall on .com. [#36321]
- Subscriptions: Fix Subscribe block invalid content. [#36617]
- Subscriptions: Fix the Subscribe block insertion toggle label [#36384]
- Subscriptions: Track newsletter category creation. [#36326]
- Subscriptions: update the settings screen URL. [#36323]
- Subscription Site: Hook Subscriber Login block into the navigation. [#36487]
- Subscription Site: Polishing Newsletter settings. [#36218]
- Subscription Site: Polishing stuff before the release [#36240]
- Subscription Site: Polishing the Subscribe block toggle. [#36177]
- Subscription Site: Release the Subscribe block after the post placement toggle [#36368]
- Subscription Site: Update Subscribe block after the post nudge. [#36107]
- Untangle: explicitly use Core admin bar color in Calypso color schemes [#36341]
- Untangling: return untangled admin menu from wpcom/v2/admin-menu endpoint for early classic view. [#36601]
- Update code references in docs and comments. [#36234]
- Updated package dependencies. [#36309] [#36325] [#36401] [#36585]
- Update lockfiles. [#36195]
- Update notification icon in top bar [#36297]
- Use correct links in Settings -> Traffic -> GA when admin interface is wp-admin [#36493]
- Use JS and CSS tooltips instead of HTML title. [#36222]
- Voice to Content: Fix file upload file type selection for iOS devices, listing all the extensions allowed. [#36165]
- Voice to Content: restrict block to internal P2 sites and open it to non-proxied connections. [#36163]
- WooCommerce Anlytics: require package instead of using the classes that ship with the Jetpack plugin. [#35758]
- WPCOM API: avoid PHP warnings when variables are not set. [#36455]
- WPCOM_JSON_API_List_Comments_Endpoint: Do not prefetch comment meta for large hierarchical threads [#36460]
- WPCOM_JSON_API_List_Comments_Endpoint: Remove update_comment_cache() that is no longer needed [#36363]
- WPCOM_JSON_API_Upload_Media_v1_1_Endpoint: Fix errors on invalid post data. [#36291]

## 13.2.2 - 2024-03-22
### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add function exists check for wp_admin_notice [#36511]

## 13.2.1 - 2024-03-12
### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Subscriptions: improve security checks when displaying a Subscription form via a shortcode. [#36347]
- WPcom API: fixes a minor bug in a recently shipped endpoint that makes it work more like expected. [#36262]

## [13.2] - 2024-03-05
### Enhancements
- Blog Stats block: Add message on the frontend when the Stats module is disabled. [#36108]
- Dashboard: link to Odyssey Stats for Atomic sites [#36049]
- Goodreads Block: Add transform from Legacy Widget. [#36061]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adding tracking for user management events [#35773]
- Better handle categories input click/focus. [#35916]
- Blog Stats block: fix translation string format. [#36127]
- Goodreads Block: Fix block inheriting styles from Legacy Widget. [#36059]
- Google Fonts: Update the implement of print_font_faces as the value of WP_Font_Face_Resolver::get_fonts_from_theme_json may be an indexed array [#35986]
- Hides the Customizer menu items for block themes [#36017]
- Jetpack Comments: Wrap iframe related script in IIFE to prevent declaration of global variables [#36123]
- Lazy Images: remove module now that it has been deprecated for a few releases. [#36155]
- Move blocks from beta to production: blog-stats, top-posts, goodreads [#36057]
- Move Jetpack_Boost_Modules class to the boost-score-api package. [#36080]
- RNMobile: Ensure playsInline setting always conforms to Video block schema. [#35981]
- RNMobile: Revert change to the way playsInline attribute is saved, prevent regression on web. [#36030]
- Sal: add is_commercial_reasons to options [#36006]
- Scheduled updates: Introduced a new body parameter `scheduled_update` to the `POST /sites/%s/plugins/%s` endpoint.
- Setup state for handling backup preflight checks [#36044]
- Stats: enable Odyssey Stats for WoA sites [#35528]
- Stats: link to Odyssey Stats from admin bar [#36050]
- Subscription Site: Allow to add add Subscribe block at the end of each post [#35458]
- Subscription Site: Prevent the Subscribe block from rendering when the Paywall block is visible [#36045]
- Sync:Add feature flag for enabling the use of rest api for sending the sync data [#36118]
- The features in Customizer should appear when users directly visit the Customizer link [#36146]
- Untangle: add site option wpcom_classic_early_release [#36111]
- Untangle: always use the wpcom_is_nav_redesign_enabled() function as release toggle [#35894]
- Updated package dependencies.
- Update VideoPress card styles. [#35968]
- Voice to Content: Cancel transcription on modal close and disable close on click outside [#36082]
- Voice to Content: change the way the processing and error states are handled, and ensure proper error handling. [#36001]
- Voice to Content: Clear preceding empty paragraph when transcription is ready [#36132]
- Voice to Content: Fix transcription check on post-processing failure [#36002]
- Voice to Content: include validation and validation state when an audio is recorded or uploaded. [#36043]
- Voice to Content: move transcription to a dedicated hook so the block code becomes more simple [#36033]
- Voice to Content: Track transcription started event. [#36094]
- When `POST /sites/%s/plugins/%s` endpoint is called with the `scheduled_update` parameter, we validate the request and modify the auto update plugins allowed list to include the ones in the scheduled updates option. [#35941]

## 13.2-a.11 - 2024-02-27
### Enhancements
- Real time backups: Add endpoints orders to be used in real-time backups jetpack [#35649]

### Bug fixes
- Atomic i18n: Fix mixed translations after WordPress.com user locale switch [#35750]
- Goodreads Block: fix error when adding multiple blocks to the same page. [#35876]
- Revert 35890 to resolve the font display issue [#35983]
- Sharing: only enqueue extra JavaScript when a Sharing Block is inserted on the page. [#35955]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add slide up/down animation to categories. [#35887]
- Copy Post: Add Jetpack Logo to row action link [#35552]
- RNMobile: Detect and avoid invalid media URLs in VideoPress v5 block [#35961]
- RNMobile: Fix edge case where block could sometimes mistakenly appear empty. [#35957]
- Voice to Content: refactor hook usage and handle request canceling [#35923]

## 13.2-a.9 - 2024-02-26
### Enhancements
- Ads Settings: Include option to toggle GDPR Consent Banner [#35205]
- Blaze: Enable the Dashboard behind the feature flag [#35724]
- Blog Stats Block: Remove check that prevented testing on WP.com sites. [#35751]
- Improve SSO send invite hover copy [#35879]
- Privacy: Add preliminary support for WordAds Consent Management Provider [#35165]
- Sharing: automatically add the Sharing Buttons block to the single post and page templates on sites using a block-based theme. [#35542]
- WordAds: Add additional states to US Privacy law opt-out [#35765]

### Improved compatibility
- General: the plugin is now compatible with the upcoming WordPress release, version 6.5. [#35820]

### Bug fixes
- Carousel: don't open if no images are found in the gallery. [#35788]
- Subscribe block: improve disabled placeholder state theme colour compatibility [#35813]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add a button to allow admins to re-send invites [#35833]
- Add checkbox for opting out of inviting users to WordPress [#35902]
- Add link to newsletter settings, still under feature flag. [#35825]
- Add save button to newsletter settings. Still under feature flag. [#35861]
- Add upgrade message for free tier [#35794]
- Changed SSO heading tooltip [#35948]
- Changes newsletter paid subscriber label to nowrap [#35690]
- Connection flow: remove deprecated files, functions, and images that are not needed anymore now that we do not display connection banners outside of the Jetpack connection screen. [#35873]
- Connection Screen: make VoiceOver announce lists as such [#35736]
- Contact Form: deprecate temporary tmp_grunion_allow_editor_view filter. [#35584]
- ESlint: disable redundant role rule [#35800]
- Extracted Subscription Welcome Email into its own component [#35774]
- Fix a bug in showing custom columns in the users table [#35882]
- Fix spelling error on validation message. [#35909]
- Google Fonts: Update the implement of print_font_faces as the value of WP_Font_Face_Resolver::get_fonts_from_theme_json may be an indexed array [#35890]
- Improve SSO invite user error handling [#35850]
- Interaction on newsletter categories. Work in progress under feature flag. [#35799]
- Remove Settings > Sharing menu item registered by Publicize, and Likes. [#35810]
- Remove unstable post editor check in AI Excerpt [#35875]
- RNMobile: Enable support for editing v5 of the VideoPress block in the Jetpack app. [#35637]
- Security Monitor: remove link to notifications and add link to wordpress account [#35769]
- Sharing Block: only hook block on WordPress 6.5+ [#35905]
- Social: Changed name of the social settings card [#35812]
- SSO user invitation checkbox css change [#35907]
- Stats: switch our stats fetching methods to use data conversion method from package. [#35865]
- Subscriptions: Prevents the HTTP 301 redirection in Paywall block [#35852]
- Top Posts Block: make available on WordPress.com Simple. [#35866]
- TreeSelector: Added tree selector component. [#35749]
- Update SSO users table pending invite icon styling [#35878]
- Voice to Content: Add hook to handle transcription insertion into the editor. [#35761]
- Voice to Content: avoid replacing blocks when inserting transcription into editor. [#35790]
- Voice to Content: Make transcriptions cancelable and link upload button to processing state [#35737]
- Voice to Content: refactor ActionButtons component to not handle logic on it, relying just on state and events [#35914]
- Voice to Content: Update oscilloscope component [#35877]
- WordAds: ensure the new CMP banner can be loaded in production environments. [#35791]
- Wordpress.com Tools Menu: Update Github Deployments submenu copy [#35759]

## 13.1.3 - 2024-02-20
### Bug fixes
- Backup: write helper script to ABSPATH by default to avoid backup failures. [#35508]

## 13.2-a.7 - 2024-02-19
### Enhancements
- Added custom message textarea to send a message via email when adding new users [#35277]
- Add images while publishing on the web via the jetpack app [#35583]
- Add some extra margin around Stats settings toggles [#35720]
- Add support for Email stats [#35703]
- Comment: Add Goodreads embed block in Gutenberg. [#33395]
- SSO: Add user invite revoke row action in users table [#35277]
- SSO: improve messaging and account binding between local and wp.com users [#35277]
- SSO: Updated column heading and row background color when invitation is pending. [#35277]
- SSO: When creating a new users, mail the users with an invitation to WPCom. [#35277]
- We added the Welcome Email Message setting to Newsletter settings [#35621]

### Improved compatibility
- Add 'if_not_modified_since' to the update post endpoints this will help clients fails if the post has been updated since last retrieved [#35526]
- Add support for WP Super Cache and Boost Cache [#35598]

### Bug fixes
- Jetpack Google Fonts: Fix some Google fonts aren't displayed correctly on front end [#35706]
- Scan: ensure the Admin notice resources are always properly loaded. [#35648]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add caching for user invites [#35277]
- Added price in blaze/posts endpoint [#35066]
- Add jetpack_newsletters_publishing_default_frequency to Sync [#35672]
- Adds a standalone mode indicator to the Firewall settings [#34854]
- Blaze: display post links for products. [#35730]
- Email notifications: update from "follows" to "subscribes" [#35755]
- Fix message translation content [#35277]
- Improve column by renaming and adding icon [#35277]
- Jetpack AI: Add transcription post-processing example to Voice-to-Content block. [#35734]
- Jetpack AI: include audio transcription usage example to Voice-to-Content block. [#35691]
- Jetpack AI Voice to content: Update to modal UI [#35698]
- Move user customization to separate file [#35277]
- Persist user-new.php custom message form field after submission with errors [#35277]
- Related Posts: remove duplicated HTML attributes [#35686]
- Rename status column to sso status and add tooltip [#35277]
- Replace question mark icon [#35277]
- SSO: revoke invites sent to users upon users deletion [#35277]
- Trigger user invitation for new users [#35277]
- update readme [#35671]
- Update users table ssorow background colors [#35277]
- Voice to Content: Add states and refactor duration calculation [#35717]

## 13.1.2 - 2024-02-19
### Security Improvements
- Like block: fix XSS vulnerability in avatar URL encoding. [#35747]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Jetpack: readme.txt tweaks. [#35727]
- Jetpack: redirect to the Jetpack page after multisite activation. [#35559]

## 13.2-a.5 - 2024-02-14
### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adds error messaging to endpoint when connected account for memberships cannot be loaded. [#35564]
- Like block: Update block's Learn more link logic [#35641]
- Make Jetpack redirect to the Jetpack page after multisite activation. [#35559]

## 13.2-a.3 - 2024-02-13
### Enhancements
- Blaze: remove "Promote with Blaze" links appearing in the Posts list when the Blaze feature is enabled. You can still go to Tools > Advertising to create and manage Blaze campaigns on your site. [#35586]

### Bug fixes
- Disable scroll to top when memberships subscribe popup is opened. [#35553]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Create with voice: Rename feature to Voice to content [#35645]
- Jetpack AI Voice to content: Enable on P2 [#35610]
- Related Posts: fix too few arguments error [#35646]
- Update "Earn" to "Monetize" navigation item  on Jetpack sites managed in Calypso/WP.com. [#35633]
- Updated package dependencies.

## 13.2-a.1 - 2024-02-12
### Enhancements
- Additional CSS: Use the correct plan name in the WordPress.com nudge. [#35495]
- Admin Bar: link Stats item to WordPress.com. [#35435]
- Blog Stats Block: allow displaying site's number of visitors. [#35427]
- Change editor layout for social notes [#35536]
- Remove Support link from Jetpack on plugins page [#35523]
- Remove the My Mailboxes menu from the classic view [#35217]

### Bug fixes
- Don't include Dash cards on Admin UI if module is not available, which fixes positioning. [#35450]
- Small adjustments to default Sharing Buttons styles [#35521]
- WooCommerce Analytics: avoid error when trying to pay for a deleted product. [#35566]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add new option to sync allowlist [#35509]
- Allowing multiple Sharing Buttons blocks on a page. [#35579]
- Feature Hints: add the sharing block to the list of suggested features when the site uses a block-based theme. [#35577]
- Fix blogroll item image size and fix blogroll appender result image placeholder [#35494]
- Fixed various PHP warnings for PHP 8.1+ [#35551]
- Jetpack Sync: Avoid detecting invalid image size [#35532]
- Related Posts: allow author to set headline level [#35353]
- Related Posts: fix SVG notice in block. [#35459]
- Remove Settings > Performance for the classic admin interface, and added Page Optimizer link in Jetpack > Settings > Performance for Atomic sites. [#35439]
- Revert: Untangle: Do not add the dashboard switcher for the wp-admin interface [#35563]
- Shortcodes: Get rid of warnings when given invalid input to parsing youtube urls [#35512]
- Untangle Calypso: Users > My Profile to default wp-admin users profile. [#35235]
- Updated package dependencies. [#35468]
- Write helper script to ABSPATH by default, just like we did before [#35508]

## 13.1.1 - 2024-02-06
### Bug fixes
- WooCommerce Analytics: resolve warning when enqueuing analytics script. [#35471]

## [13.1] - 2024-02-06
### Enhancements
- Like block: the existing Jetpack Like & Reblog button features are now available as a block! With the new Like block, users are be able to add the Like & Reblog features not just to posts and pages, but also to block templates and block patterns. You can give the new Like block a try by adding it from within the editor just like any other block.
- Sharing Buttons block: similar to the Like block mentioned above, the existing Jetpack Sharing Buttons feature is now available as a block.

### Improved compatibility
- GIF block: accept Giphy shortlinks as a valid embed. [#34786]
- Performance: improve script enqueuing strategies to rely on methods introduced in WordPress 6.3. [#34072]
- Sitemaps: use wp_loaded filter hook instead of init hook to load the permalinks for the sitemaps, which allows plugins and other hooks to load. [#34269]

### Bug fixes
- Related Posts block: get related posts only when the option is turned on and the current post contains a Related Posts block. [#34958]
- Spotify shortcode: prevent a fatal error in PHP 8.1 if no attributes are passed. [#34891]
- Theme Tools: ensure that Content Options does not override the Featured Images options set within blocks. [#34805]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Reference the Jetpack 13.1 milestone for all closed issues being included in the 13.1 release: https://github.com/Automattic/jetpack/milestone/385?closed=1
- AI Assistant: various fixes and improvements.
- Blog Stats block: add new block to beta blocks.
- Contact Form: fix source for concatenated stylesheet. [#35091]
- GIF block: fix styling of the search bar input. [#34779]
- iCalendarReader: support BYDAY recurrence rules for last, second-to-last, or third-to-last weekdays. [#35050]
- Post Images: avoid PHP warnings on sites using PHP 8.1+, when a post image has a malformed URL. [#34926]
- Related Posts block: address accessibility issues. [#34925]
- REST API: fixed the way we treat 0 and 1 integers in boolean context. [#35190]
- Subscriber Login block: add new block to beta blocks.
- Subscriptions: various fixes and improvements.
- Sync: make media extraction more consistent with regards to getting alt text and image size information. [#35369]
- Tiled gallery: fix PHP warnings from nested arrays in image meta. [#35317]
- Top Posts & Pages block: add new block to beta blocks.
- Woo: add support for WooCommerce HPOS to the Google Analytics module. [#33152]
- WPcom: avoid fatal error when receiving error in WPcom API response. [#35389]
- WPcom: enhanced WordPress.com API compatibility with third party plugin data. [#34770]
- YouTube shortcode: handle being given an array with a 'url' key insteadad of the URL as a string. [#35181]

## 13.1-a.9 - 2024-01-29
### Enhancements
- Subject: A new way to upload media via the Jetpack App [#34179]

### Improved compatibility
- RNMobile: Disable Story block [#35202]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adding serivce to a feature which is not live for the users yet. [#35183]
- AI Assistant: add accept event on title suggestion request [#35281]
- AI Assistant: add events on block control [#35254]
- AI Assistant: add menu show events on both control and extension (form) [#35256]
- AI Assistant: change tool property on event [#35280]
- AI Content Lens (excerpt): add events on generate, discard and accept [#35251]
- AI Forms Extension: add events on ai actions [#35257]
- Feature is not yet released. [#35184]
- Jetpack_PostImages::from_attachment: Prevent warning when $thumb_post_data cannot be found [#35264]
- Move Jetpack to the same menu position as standalone Jetpack site. [#35154]
- Remove the dashboard swither for the wp-admin interface. [#35210]
- Remove the dotcom warning for wp-admin in Writing and Discussion settings page [#35241]
- Sharing Buttons Block: Add size controls to the block [#35267]
- youtube-shortcode: Handle being given an array with a 'url' key insteadad of the URL as a string [#35181]

## 13.1-a.7 - 2024-01-25
### Enhancements
- Jetpack Search: Add 'price' as the default sorting option. [#35167]
- Subscribe Block: Don't include social followers on counts by default. [#34617]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: add UI events when menus are displayed [#35203]
- AI Assistant: fix discard handler so we don't need to call discard + accept [#35236]
- Like block: Remove block rendering in contexts different from front-end [#35226]
- Not showing sharing buttons in notifications, emails, etc. [#35206]
- REST API: fixed the way we treat 0 and 1 integers in boolean context. [#35190]
- Subscriber Login: Add icon, description and redirect to home page by default [#35221]
- Subscriber Login: Allow custom link labels [#35179]
- Untangle Calypso from Themes & new sub-menu to Marketplace [#35145]

## 13.1-a.5 - 2024-01-23
### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Jetpack AI: Expose Jetpack AI cost of features on the feature endpoint. [#35178]
- Subscribe block: simplify access panel CSS [#35163]
- There was a problem with likers without avatar images not appearing in the likers popup. Now they appear with their default avatar images. [#35123]
- WPCOM_JSON_API_Endpoint document(): Prevent warning when fetching the rest_api_documentation row returns no results [#35173]

## 13.1-a.3 - 2024-01-22
### Enhancements
- Add support for WooCommerce HPOS to the Google Analytics module. [#33152]
- Changed dismissed notices endpoint to be a core endpoint [#34544]
- Like block: Move the block from beta to production [#34930]
- Related Posts: Get the related posts only when the option is turned on and the current post contains a Related Posts block [#34958]
- Subscribe block: add buttons transform [#35115]

### Improved compatibility
- Likes: Flip likers popup when overflowing viewport. [#35065]

### Bug fixes
- Enhanced WordPress.com API compatibility with third party plugin data. [#34770]
- iCalendarReader: Support BYDAY recurrence rules for last, second-to-last, or third-to-last weekdays [#35050]
- Subscribe block: fix spacing of "pending email confirmation" message in some themes [#35133]
- Subscriptions: Fix subscribtion modal appear right after subscribing [#35128]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: add contact us event for upgrades over 1000 [#35136]
- AI Assistant: move usePlanType to shared directory [#35093]
- AI Assistant: rename upgrade event name, provide placement prop for metrics [#35116]
- AI Assistant: trigger event on panel uncollapse [#35124]
- Blogroll block: avoid PHP notices on specific sites. [#35125]
- Contact Form: add frontend tests [#35074]
- Contact Form: fix source for concatenated stylesheet [#35091]
- Content Options: Add new class to post when using the featured images fallback. [#35073]
- Content Options: Allow themes to hide the default avatar (when author has no custom Gravatar) via `'avatar-default' => false`. [#35073]
- Filters out deprecated jetpack-google-fonts provider when reading the theme's theme.json. [#35029]
- In the tracking user link url, the parent of the iframe only listens one redirection post message from its child [#35090]
- Jetpack Debug: Update Sync related debugging info [#35060]
- Jetpack plugin: Add 5-star review link in the Jetpack Plugin meta, in the plugins list table (on the plugins page). [#34998]
- Jetpack_Upcoming_Events_Widget: Return early if no feed url set [#35041]
- Memberships: Adds translation to paid content modal. [#35092]
- Payment blocks: Fix cover block alignments on free sites [#35028]
- Recreate purchase form dialog on openModal(). [#35077]
- Related Posts: fix accessibility issues [#34925]
- Subscriber Login: Add styling support to the Subscriber Login block [#35085]
- Subscriber Login: Allow to transform it to/from core Login/out block [#35161]
- Subscriber Login: Check also the premium content cookie to determine if user is logged in or not [#35113]
- Subscriptions: Add Subscriber Login block [#34981]
- Subscriptions: Fix Newsletter column width [#35101]
- Update Subscription Modal on comment to use Subscribe Block [#35051]

## 13.1-a.1 - 2024-01-15
### Enhancements
- GIF Block: Accept Giphy shortlinks as a valid embed. [#34786]
- GIF Block: fix styling of the search bar input. [#34779]
- Subscribe block: don't allow editing the email for subscribing for logged-in members. [#34982]

### Improved compatibility
- Post Images: avoid PHP warnings on sites using PHP 8.1+, when a post image has a malformed URL. [#34926]

### Bug fixes
- AI Assistant: avoid deprecation notices when using a development version of WordPress. [#34921]
- AI Assistant: do not attempt to display the AI Excerpt assistant in the site editor and the widget editor. [#34970]
- Fixes recurring payments buttons multiple plan support. [#34928]
- Subscribe modal: Don't show in Elementor editor [#34955]
- Subscriptions: do not display subscription checkboxes in comment forms displayed on Custom Post Type pages. [#34912]
- Subscriptions: Fix broken subscribe button in email [#34966]
- Subscriptions: Fix page scrolling up after the subscription modal is dismissed [#34963]
- Theme Tools: Ensure that Content Options does not override the Featured Images options set within blocks. [#34805]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Action Bar: remove experimental module. [#34939]
- add label to prompt blog for bloganuary [#34913]
- AI Assistant: compose ConnectPrompt and UpgradePrompt and pass it as bannerComponent prop to AI Client [#34918]
- cast_and_filter_item: Do not cast an array to a string [#34942]
- Extensions: auto-generate public path [#34923]
- Extensions: Don't auto-generate public path after all. But improve the way the manual path is being set. [#34969]
- External media: provide default numerical post id for uploads. [#34795]
- Jetpack AI: include feature name as a parameter on the content feedback tool. [#34972]
- Like block: Set index.html version based on the current Jetpack version [#34920]
- Newsletter settings: update copy for subscription pop-up toggle [#34959]
- Recommendations: update link in summary upsell [#34898]
- Sharing: be more defensive when fetching sharing service to avoid errors. [#34991]
- Spotify shortcode: Prevent a fatal error in PHP 8.1 if no attributes are passed. [#34891]
- Subscriptions: Fix subscriber pop-up button text color [#34915]
- Subscriptions: Fix subscriber popup background scrolling [#34933]
- Subscriptions: Format subscribers reach numbers [#34887]
- Subscriptions: Show subscription numbers more elegantly [#34919]
- Sync: synchronize block status option. [#34989]
- Track store managers actions in WooCommerce analytics. [#34827]

## [13.0] - 2024-01-10
### Enhancements
- Subscription Modal: Display thesubscription modal when a user makes a comment. [#34659]

### Bug fixes
- Likes Widget: Fix accessibility on likes popover. [#34800]
- Likes Widget: Make likes widget accessibility compatible across themes. [#34857]
- Payments: Fix recurring payments buttons not working with multiple plans.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: compose ConnectPrompt and UpgradePrompt and pass it as bannerComponent prop to AI Client [#34918]
- AI Excerpt: remove GPT model selector since it's not possible to change models anymore. [#34855]
- Backup: Add namespace versioning to Helper_Script_Manager and other classes. [#34739]
- Fix the sidebar toggle on mobile displays. [#34807]
- Like Widget: Fix caching issue. [#34860]
- Updated package dependencies. [#34882]
- Use useModuleStatus hook instead of direct call of store selectors. [#34856]

## 13.0-a.13 - 2024-01-04
### Bug fixes
- Jetpack footer links are now consistent within different pages. [#34787]
- Notification Accessibility: THe notification icon is not a link. [#34810]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added the "reblog" query param to the iframe in the Like Block when the reblog button is enabled in the block. [#34838]
- Fix failing E2E tests [#34796]
- In editor view, the Like block now shows or hides the reblog button according to sidebar config [#34831]
- Social: Removed obsolete code for Tweetstorms [#34330]
- Updated package dependencies. [#34815] [#34816]

## 13.0-a.11 - 2024-01-02
### Bug fixes
- Editor: Fixed missing fonts issue inside the block editor. [#34776]
- Subscriptions Block: Added compatibility for the latest Gutenberg. [#34809]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Use default store value pased from backend. [#34794]
- Subscribe Block: Adjusted how cookies are set. [#34634]
- Blogroll: Use blogroll item url as name if name does not exist. [#34693]
- Removed Jetpack connection banners from WP dashboard and plugins page. [#34768]
- Updated the design for Quick Share buttons and fixed its a11y. [#34754]

## 13.0-a.9 - 2023-12-25
### Enhancements
- Added description and link inviting to disable legacy sharing module if block is available [#34759]
- Social Menu & Social Media Icons: Add support for the Bluesky service. [#34738]

### Bug fixes
- Subscribe Modal: Fix fatal under exceptional conditions [#34758]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Page: remove alt attribute from decorative icon. [#34715]
- On wpcom sites if SEO tools not supported by current plan we show upsell message. [#34725]
- Remove the recommendations banner from non-jetpack wp-admin pages [#34769]

## 13.0-a.7 - 2023-12-20
### Enhancements
- Sharing Buttons Block: update the admin's setting screen when the sharing block is available. [#34673]

### Improved compatibility
- Sharing Buttons: add the official X button to the list of supported services. [#34719]

### Bug fixes
- My Plan: Fix JS errors due to nested anchor tags. [#34707]
- Payments Block: show an error message when unable to render payment button. [#34380]
- Subscribers: fix the subscriber count display if above 1000 subscribers. [#34689]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add wpcom_ai_site_prompt option to the site settings endpoint [#34709]
- AI Assistant: handle new AI Control UI/UX improvements, fix DOM manipulation, remove "Try Again" toolbar button [#34383]
- Carousel: fix unresponsive navigation [#34678]
- Dashboard: avoid React warning when loading the VideoPress card. [#34713]
- Jetpack Google Fonts: Don't print font definition if the font is provided by the active theme. [#34608]
- Remove like block dependency on Like module and insert iframe once. [#34664]
- Small refactor Subscription services [#34635]
- Subscriptions: localize number format in access panel [#34691]
- Subscriptions: update "verify your email" wall copy [#34716]
- Updated package dependencies. [#34694]
- update feature not released yet [#34724]

## 13.0-a.5 - 2023-12-15
### Enhancements
- Subscriptions: adds toggle to disable email sending. [#34592]

### Bug fixes
- Subscribers: pre/post-publish panel, show correct subscription count when using paywall. [#34643]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add a flag for sites that have upgraded from the ecommerce trial. [#34597]
- Like block (beta): Make sure the block is not available when the Likes module or Likes / Reblog site options are disabled. [#34639]
- Like block (beta): remove the condition that decided whether to display Like block or Like widget. [#34650]
- Newsletter post-publish panel: closed initially [#34663]
- Refactor checkout modal to be more performant. [#34412]

## 13.0-a.3 - 2023-12-14
### Improved compatibility
- Contact Form: avoid PHP warnings in the WordPress dashboard when used alongside other plugins making changes to admin pages. [#34576]

### Bug fixes
- Widgets: Fix console JS error in EU Cookie Widget. [#34591]
- Paywall: Fix stuck pending subscription state when email isn't verified. [#34543]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add page view tracking for WooCommerce Checkout Flow. [#34065]
- AI Assistant: Register ai-logo-generator beta flag. [#34641]
- Backup: Bug fixes in helper script installation class. [#34297]
- Ensure block use, shortcode use, and additional blocks in use are tracked correctly on classic themes. [#34065]
- Fix fatal in Simple. [#34602]
- Like block (beta): Handle Reblog toggle change. [#34572]
- Like block (beta): Temporarily hide the Reblog setting toggle. [#34646]
- Like block: Add Learn more link to the Like block inspector. [#34625]
- OpenTable: Keep input form at a constant width so button doesn't jump out from under the cursor. [#34654]
- Subscriptions: consolidate pre/post panel copy to a component [#34631]
- Updated package dependencies. [#34559]

## 13.0-a.1 - 2023-12-11
### Enhancements
- AI Usage panel: Added yellow color to indicate going over the soft limit. [#34555]
- Gutenberg: Added Top Posts & Pages block. [#34153]

### Improved compatibility
- Sharing Buttons Block: Improved consistency for how the button icons are rendered on different pages. [#34527]
- Patreon: Updated Patreon icon to match the updated Patreon branding guidelines. [#34570]

### Bug fixes
- Newsletter: Updated post-publish panel text for scheduled posts. [#34310]
- Calendly Block: Fixed custom colours being stripped. [#34474]
- Dashboard: Disabled VideoPress card in offline mode. [#34465]
- Likes: Fixed popover closing area. [#34430]
- Launchpad: Fixed the save modal not showing after saving changes in the editor. [#34449]
- WoA: Updated SEO Tools on Atomic sites to show only for Business plan and higher. [#34546]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Top Posts and Pages Block: Refactored endpoint to use helper. [#34479]
- Top Posts and Pages Block: Set aspect ratio for thumbnail images. [#34558]
- Top Posts and Pages Block: Tidied up display of titles. [#34510]
- Social: Refactored storing of feature options to use core functions. [#34113]
- Like: Added iframe to the new Like block (beta). [#34450]
- Like block (beta): Added Reblog setting. [#34514]
- Added force_year param to individual get for blogging prompt. Added bloganuary tags for prompts in january. [#34041]
- Added controls for Sharing Buttons Block. [#34414]
- Jetpack AI: Added event tracking on the usage panel button. [#34442]
- Consolidated WPCOM/Jetpack Token Subscription Service classes. [#34299]
- Google Fonts Module: Fixed the error when parsing a font family that has a reference to a path. [#34560]
- Jetpack AI: Added feedback control to display a feedback request on the AI Assistant block inspector. [#34525]
- Jetpack AI: Changed line splitting on upgrade prompt to reduce the chance of orphan words. [#34495]
- Jetpack AI: Fixed element spacing on usage panel when it's on the block inspector. [#34494]
- Jetpack AI: Forced button from upgrade nudge to use black and white styles. [#34552]
- Jetpack AI: Moved feedback control below usage panel to obey relevance ordering. [#34578]
- Like block (beta): Escaped block output attributes. [#34536]
- Removed Blogroll block "beta" text. [#34485]
- Removed like avatar border inside the popup. [#34440]
- Updated package dependencies. [#34416]
- Sync: Added limit for full sync uploads. [#34390]

## 12.9.1 - 2023-12-18
### Bug fixes
- Carousel: fix unresponsive navigation on Chrome browsers. [#34678]

## [12.9] - 2023-12-05
### Enhancements
- Likes: Updated the likes popover design and added RTL support. [#34396]
- My Jetpack: Added Creator to My Jetpack overview. [#34307]
- Paid Content Block: Added support for selecting multiple plans. [#33903]

### Improved compatibility
- Block Editor: Dequeued editor assets when they aren't in use. [#34268]
- Google Fonts: Resolved occasional bug resulting in fatal errors on PHP 8 with latest Gutenberg. [#34382]

### Bug fixes
- Block Editor: Fixed console errors being thrown for Jetpack blocks inside the Full Site Editor. [#34305]
- Dashboard: Fixed the display of Subscriptions and WordPress.com Toolbar controls when the user is not connected to WordPress.com. [#34358]
- Dashboard: Fixed the display of the Auto-sharing feature toggle when the user is not connected to WordPress.com. [#34203]
- EU Cookie Widget: Moved away from deprecated jQuery methods. [#34363]

## 12.9-beta - 2023-12-03
### Enhancements
- My Jetpack: Added Creator to My Jetpack overview. [#34307]
- Paid Content Block: Added support for selecting multiple plans. [#33903]
- Likes: Updated the likes popover design and added RTL support. [#34396]

### Improved compatibility
- Google Fonts: Resolved occasional bug resulting in fatal errors on PHP 8 with latest Gutenberg. [#34382]
- Block Editor: Dequeued editor assets when they aren't in use. [#34268]

### Bug fixes
- Dashboard: Fixed the display of the Auto-sharing feature toggle when the user is not connected to WordPress.com. [#34203]
- Dashboard: Fixed the display of Subscriptions and WordPress.com Toolbar controls when the user is not connected to WordPress.com. [#34358]
- Monetize: Updated the link to the plans page. [#34316]
- EU Cookie Widget: Moved away from deprecated jQuery methods. [#34363]
- Block Editor: Fixed console errors being thrown for Jetpack blocks inside the Full Site Editor. [#34305]
- Fixed sending email preview when content in the editor is different from the latest version in the database. [#34419]
- Fixed wrong like count in the like dialog after liking. [#34393]
- Google Fonts: Added filtering for old google fonts data in the user's global styles. [#34388]
- Monetize: Fixed membership products resolver not filtering tiers correctly. [#34107]
- Related Posts Block: Fixed thumbnails opening in the same tab. [#34410]
- Subscribe Widget: Fixed nonce validation. [#34369]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added the Like Button Block (Beta). [#34340]
- Added a product upsell for Creator to the Newsletter recommendation card. [#34350]
- Enhanced Sharing Buttons UI to match Social Icons behavior. [#34181]
- Exposed post retrieval from WPCOM_JSON_API_Get_Post_v1_1_Endpoint via a code API. [#34290]
- Likes: Added RTL support to the likes popover. [#34308]
- Likes: Updated the likes popover design. [#34308]
- Ensures an array key is set before usage. [#34402]
- Fixed the issue of publicize remaining ON after the post is published. [#34289]
- Jetpack AI: Add Usage Panel to the block settings sidebar. [#34341]
- Moves the REST request `source` escaping from WPCOM to the Jetpack Memberships plugin for clarity. [#34349]
- Refactor isOverLimit and how to reduce requireUpgrade. [#34287]
- Rename hasNewsletterPlans to hasTierPlans for memberships. [#34286]
- Tonesque: Avoid errors when called against a non-image. [#34164]
- Updated package dependencies. [#34411] [#34427]

## 12.9-a.11 - 2023-11-24
### Enhancements
- Blogroll: Allowed non-WP.com sites to be suggested. [#34112]
- Added subscribers count to pre- and post- publish panels when publishing posts in Newsletter Categories. [#34267]
- Subscribe Modal: The modal is not shown at all after being dismissed, not just limited to the post it was dismissed on. [#34245]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: Adjusted UpgradeNudge for tier plans. [#34254]
- Prevented caching paywalled content. [#34242]
- Fixed block name usage when unregistering Paywall block. [#34274]
- Mobile: Reverted setting default for video blocks added on mobile. [#34271]
- Added a feature flag for the new like widget layout. [#34264]
- Added jetpack_verbum_subscription_modal setting to manage subscription modal show/hide on Verbum. [#34258]
- Added the latest tier plans for 750 and 1000 requests. [#34270]
- Added tier enabled filter status to the ai-feature payload. Include on the ai-assistant data store. [#34260]
- Blocks: Remove Beta Amazon block. [#34228]
- Code Modernization: Replaced usage of strpos() with str_contains() [#34137]
- Code modernization: Replaced usage of substr() with str_starts_with() and str_ends_with(). [#34207]
- Fixed paywall switch account on simple sites. [#34250]
- Introduced enable-tier-plans-ui beta flag. [#34221]
- Jetpack AI: Fixed the Usage Panel upgrade button text to change depending on the next tier available. [#34251]
- Jetpack AI: Handle Contact Us button on the Usage Panel when the site is a Simple or Atomic site. [#34273]
- Odyssey Stats widget: Only loading scripts when the widget is visible. [#34284]
- Reuse email on memberships checkout form when recently subscribed but not logged in. [#34084]

## 12.9-a.9 - 2023-11-21
### Bug fixes
- Fixed all Google font definitions being printed in the head, instead only printing fonts that are used in global styles or required by block settings. [#34157]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Replaced nested `dirname` with use of the php 7.0+ `$levels` parameter. No change in functionality. [#34218]
- Subscriber Button: Added pointer cursor on hover. [#34190]
- Jetpack AI: Added support for tiered plans on the usage panel. [#34195]

## 12.9-a.7 - 2023-11-20
### Enhancements
- Subscribe Modal: Added a subscribe modal toggle to the Newsletter settings. [#33909]
- CSS Concatenation: Avoid optimizing CSS loading when less than 2 modules that require it are active. [#34110]
- Jetpack AI: Enabled the AI Assistant usage panel. [#34122]

### Improved compatibility
- Updated PHP version requirements to PHP 7.0 or newer. [#34126]
- Updated WordPress version requirements to WordPress 6.3. [#34127]

### Bug fixes
- Added missing BLOCK_NAME constant to SimplePayments block. [#34143]
- Contact Form: Prevented errors when a saved submitted contact form is requested but does not exist anymore. [#34129]
- WoA: Restored Woo Express free trial upgrade JITM. [#34167]
- Mobile: Ensured text is always visible in Contact Info block on mobile. [#33873]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Jetpack AI: Compute if the site requires an upgrade depending on the current tier. [#34083]
- Jetpack AI: Stopped requesting AI Assistant feature data from the backend. [#34132]
- Jetpack AI: Ensured the client performs the AI data feature request at least once. [#34109]
- Jetpack AI: Updated logic for the require upgrade field to also work for tiered sites. [#34170]
- Jetpack AI: Use the Usage Helper to set fields on the ai-assistant-feature endpoint. [#34151]
- Use new async flow to get isOverLimit from useAiFeature. [#34156]
- Blocks: Updated block support from __experimentalLayout to layout. [#34128]
- Subscribe Modal: Updated wording. [#34130]
- Replaced usage of strpos() with str_starts_with(). [#34135]
- Dashboard: Ensured the menu item focus supports the new "activity log" menu item. [#34174]
- Partnerships: Stopped initializing the Partner package in the Jetpack plugin, it is now done directly in the Connection package. [#33832]
- Rearranged the code for readability and made use of specific calls on different contexts. [#34176]
- Removed the 'jetpack/publicize' store. [#34111]
- Subscribe Block: Link to https://wordpress.com/email-subscriptions when subscribed. [#34148]
- Updated package dependencies. [#34119]
- Use the same value as in backend for unlimited plan limit (needed for int comparisons), 999.999.999 (almost a billion), as a constant. [#34169]

## 12.9-a.5 - 2023-11-14
### Enhancements
- Subscribe Block: Improved the redirect logic after confirming a subscriptions. [#34086]

### Bug fixes
- Subscribe Block: Fixed the button in a new line option not working. [#34075]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- CLI Tools: Updated block scaffolding CLI tool to use block.json to register blocks. [#33883]
- E2E Tests: Removed block tests. [#34016]
- Updated package dependencies. [#34087] [#34093]
- Sharing Block: Cleaned up code & copy. [#34085]
- Jetpack Form: Updated handling of AI requests counter when asking AI for suggestions. [#34096]
- AI Excerpt: Added dequeueing for AI feature async requests when asking for new suggestions. [#34094]

## 12.9-a.3 - 2023-11-13
### Enhancements
- Blocks: Added the Jetpack Sharing Buttons block. [#27243]
- AI Assistant: Updated AI Assistant to display an upgrade banner when the feature endpoint returns with 'quota exceeded'. [#34057]
- AI Assistant: Updated the AI Assistant block to display the upgrade banner only once a block is selected. [#34081]
- Blocks: Added capability for editing Subscription block placeholder text and button label. [#33938]
- WoA: Added "Subscribers" and "My profile" under the "Users" menu in the Calypso sidebar. [#33988]
- Newsletters: Updated the pre-publish and post-publish panels to display the newsletter categories that the post will be sent to. [#33917]

### Improved compatibility
- Blocks: Fixed lack of spacing for the Paywall block in some themes. [#34040]
- Improved the consistency of the "Users" admin menu across all environments. [#34008]
- Subscribe Modal: Fixed lack of spacing in the modal for some themes. [#34032]

### Bug fixes
- AI Assistant: Fixed an AI error sometimes being rendered for prompts marked unclear. [#34051]
- Media: Fixed VideoPress videos and media length not being displayed when available. [#34002]
- Custom-CSS: Disabled loading `@import` directives from the filesystem. `@import` of CSS from URLs can still be done. [#33959]
- Fixed a PHP Warning triggered when WooCommerce templates were not found due to a name change. [#34030]
- Fixed fatal error triggered by not checking get_product_list() result correctly. [#34059]
- Mobile: Prevented converted video blocks from displaying empty thumbnails on mobile. [#34073]
- Shortcode embeds: Fixed and updated the display of Gravatars and Gravatar profiles. [#34012]
- Subscribe Block: Fix display in the editor. [#34023]
- Subscribe Block: Fixed incorrect redirects from the block when shown outside of a post page. [#33932]
- Subscribe Modal: Fixed the issue with the block being shown to subscribers. [#34039]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Updated 'useModuleStatus' to use the new Jetpack modules store. [#33397]
- Added a Bloganuary date field to blogging prompts API. This field will be used for the Bloganuary promotion. [#33852]
- AI Assistant: Connected the 'useAiFeature' hook with the plans store. [#34001]
- AI Assistant: Updated the requests counter to optimistically increase the request count for the usage period. [#34029] [#34048] [#34082]
- AI Assistant: Added an action for increasing the requests counter value. [#34019]
- AI Assistant: Updated the way in which AI feature data is fetched from the API in order to prevent unnecessary requests. [#34060]
- AI Assistant: Updated TS types for the AI Assistant feature data. [#34038]
- AI Assistant: Moved the initial state from 'useAiFeature' hook to the 'wordpress-com/plans' store. [#34080]
- AI Assistant: Simplified the code for rendering the upgrade banner inside the AI Assistant block. [#34069]
- Blocks: Imporved Contact Form block performance. [#34049]
- Blocks: Refactored payment-related blocks registration. [#33941]
- AI Assistant: Updated the paths used to require OpenAI classes. [#34056]
- Add next-tier prop to the AI assistant feature endpoint response. Add the prop to hooks and state. [#34028]
- Change Creator product constants to be a product rather than a plan. [#33998]
- Fixed Subscribe block alignment. [#34003]
- Added a new wpcom_api_pre_get_active_blog_author filter. [#33980]
- Improved the Subscribe block on simple sites. [#34070]
- Introduced tier types and props for current and next tier. [#34046]
- Passed block type attributes along to the memberships checkout form. [#33963]
- Switched to the new methods on the WPCOM helper to build the AI assistant feature payload. [#33990]

## 12.9-a.1 - 2023-11-08
### Enhancements
- VideoPress: Added support for gated content. [#32154]
- Subscribe modal: Updated the modal to not show when previewing post or theme. [#33967]
- WoA: Updated the wording on the profile menu for WoA sites using the classic style. [#33982]

### Improved compatibility
- Added a check for connected plugins before cleaning up plugin options or uninstalling Jetpack. [#33920]

### Bug fixes
- WoA: Added back the "Stats" menu item for WoA sites in Calypso. [#33974]
- Dashboard: Fixed the display of the settings for Markdown for comments. [#33880]
- VaultPress: Fixed an issue with the VaultPress submenu not being registered when the standalone plugin is inactive and the product is active. [#33955]
- Font Library: Fixed PHP warnings that happen when the font name is not defined. [#34005]
- Related Posts: Ensured the Related Posts Block can be displayed properly. [#33994]
- Mobile: Fix a regression preventing correct block registration on mobile. [#33890]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: Added loading state to the usage panel. [#33942]
- AI Assistant: Created a map for the AI Assistant feature data. [#33993]
- AI Assistant: Registered 'isFetching' state in the plans store. [#33996]
- Decouple tiers from subscribe_as_site_subscriber parameter. [#33773]
- Jetpack: Reduxified AI Assistant feature. [#33985]
- Jetpack Plans: Addressed TS issues with AI Assistant feature data. [#33986]
- Plans: Introduced `plans` prop to plans store. [#33971]
- Plans: Minor code refactoring for wordpress-com/plans store. [#33919]
- Refactor Instagram Gallery block registration. [#33884]
- Fixed a misspelled variable. [#33991]
- Removed scssc 0.0.12 and replaced it with with ScssPhp 1.1.11. [#33928]
- Rollback change. [#33973]

## [12.8] - 2023-11-06
### Enhancements
- Added a notice for wp-admin settings pages when the wpcom_admin_interface option is set to wp-admin. [#33933]
- Added nextdoor block to production blocks. [#33950]
- AI Tiered Plans: Pick and expose tier plan data. [#33901]
- Always links 'My Sites' to the Sites page when 'wp-admin' is the admin interface. [#33951]
- Cache the remote google fonts JSON data. [#33930]
- Change WordAds and Simple Payments upsell CTAs to JP Creator redirect. [#33893]
- Display SSO form for user who has wpcom-admin-interface setting set to wp-admin (fall back to the original WordPress menu). [#33940]
- Jetpack AI: Temporarely remove performance sensitive function calls to solve loading issue. [#33915]
- Jetpack AI: Use Jetpack AI Usage Helper to set current plan tier information on feature endpoint. [#33894]
- Subscribe Block: Add subscribed status. [#33897]
- Subscriptions: Add blog_id param to login link. [#33900]
- Update classic Jetpack widget to not show up if user is subscribed. [#33785]

### Improved compatibility
- Nextdoor: Fix the embed resizing. [#33931]

### Bug fixes
- Comments: Improve compatibility with WordPress 6.4 and drop IE support. [#33709]
- Fix Assistant not showing Jetpack header on some Assistant routes. [#33896]
- Fixed an issue where initial state is not in sync
- Prevent a PHP Warning when accessing inner blocks on cart and checkout pages.
- Respect the user's view setting when wpcom_admin_interface is wp-admin. [#33945]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added Nextdoor to Social Previews. [#33907]
- Add tier-plans on ai-assistant-feature endpoint payload containing the collection of available tiered plans. [#33939]
- Subscribe block: Refactor block rendering into a single function. [#33865]
- Updated package dependencies. [#33904]

## 12.8-a.11 - 2023-10-31
### Enhancements
- Add a new block for supporting Nextdoor embeds. [#33751]
- AI Assistant: Expose current period start in the ai-assistant-feature endpoint. [#33843]
- Newsletters: Add level for all paid subscribers. [#33841]
- Refactor blocks registration [#33682] [#33689] [#33694] [#33840]
- Subscribe block: Change "followers" term to "subscribers". [#33860]

### Improved compatibility
- Add NL tier type. [#33757]

### Bug fixes
- Fix Cookie Consent block icon. [#33869]
- Fixes style for multiple choice checkbox in Froms block. [#33827]
- Fix issue in tier selector when tier is null. [#33879]
- Fix unresponsive Simple Payment block. [#33889]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- custom-css: Upgrades for PHP 8. [#33816]
- Plugin assets: Add mag-16 language versions of our banners. [#33850]

## 12.8-a.9 - 2023-10-30
### Enhancements
- Earn: Rename Earn to Monetize. [#33741]
- Jetpack AI: Cache the AI assistant feature data for Jetpack sites. [#33391]
- Jetpack AI: Expose current plan tier information on feature endpoint. [#33820]
- Jetpack Dashboard: improve Akismet tooltip. [#33547]
- Paywall: Improve already subscriber experience. [#33763]
- Subscription block: Improve wording to get access to content. [#33835]
- Utilize the Jetpack Admin UI package for handling the Akismet menu. [#33559]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add subscribers auth endpoint. [#33815]
- Dashboard / My Plan: update the link to licensing management for a better UX in the My Plan header. [#33813]
- Dashboard: Remove link to "My Jetpack". [#33811]
- Fix bug tier selector. [#33838]
- Updated package dependencies. [#33821] [#33826]
- Update lockfile. [#33607]
- scssphp: Upgrade from 0.0.9 to 0.0.12. [#33822]

## 12.8-a.7 - 2023-10-26
### Enhancements
- Add a filter that allows disabling Scan module. [#33764]
- AI Assistant: Add Upgrade button component on the UsagePanel. [#33720]
- AI Assistant: Connect real usage data on the UsagePanel. [#33714]
- AI Extension: Consolidate upgrade section of proofread and usage sections. [#33804]
- AI Extension: Implement usage message in the UsageBar component. [#33794]
- Alter the admin toolbar when the wpcom-admin-interface setting is set to wp-admin (fall back to the original WordPress menu). [#33707]
- Change links for 'Appearance > Themes' on Atomic sites with wpcom_admin_interface option set to wp-admin to point to WP.com Marketplace. [#33772]
- Jetpack: Add UsagePanel story. [#33771]
- Jetpack: Improve process to extend paid blocks with upgrade banner. [#33752]
- Jetpack AI: Expose current period usage data on feature endpoint. [#33623]
- Link plugins to WP.com Marketplace on Atomic sites. [#33758]
- Metered billing: Hide usage bar when site has AI plan. [#33770]
- Register WordAds block earlier to make it more discoverable. [#33700]
- Remove Jetpack option jetpack-memberships-connected-account-id. [#32354]

### Improved compatibility
- Donations Block: Update to be compatible with the upcoming version of WordPress, 6.4. [#33778]
- General: Indicate full compatibility with the latest version of WordPress, 6.4. [#33776]
- Lazy Images: Remove the feature from the plugin. You can now rely on WordPress' own Lazy Image features on your site. [#33782]

### Bug fixes
- Carousel: Resolve warning with AMP plugin. [#33738]
- Fix block paid icon rendering error on simple sites. [#33807]
- Fix the google fonts module is not loaded after the late initialization. [#33795]
- Newsletter: If site has no plan, downgrade post access to subscribers-only. [#33750]
- Prevent issue on jetpack proxy when tier is added. [#33788]
- Require login on wpcom for paid content access without cookie or token. [#33761]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Refactor blocks registration. [#33086] [#33573] [#33604]

## 12.8-a.5 - 2023-10-24
### Enhancements
- Jetpack: Add @wordpress/wordcount dependency. [#33745]

### Bug fixes
- Do not list one-time interval payment plans as newsletter plans. [#33716]
- REST API: Fix GA settings field, wga, for settings endpoints on API version 1.3 and 1.4. [#33753]

## 12.8-a.3 - 2023-10-23
### Enhancements
- Adds new modifications for the admin menu on Atomic sites that ensures that all links go to wp-admin except those that are only available in Calypso. [#33631]
- Add support for welcome message inside WP Admin. [#33677]
- AI Assistant: Add scaffolding for the Usage Panel. [#33671]
- AI Assistant: Add strikethrough Markdown syntax to Markdown generator. [#33647]
- AI Assistant: Add UsageBar component and add a sample of it to the Usage Panel. [#33696]
- AI Assistant: Enable backend prompts for 100% of production sites. [#33632]
- AI Assistant: Enhance toolbar UX. [#33717]
- AI Assistant: Register ai-assistant-usage-panel beta extension. [#33666]
- AI Extension: Change the filter to populate the Jetpack Form block with AI components. [#33629]
- AI Extension: Do not skip React hook instances. [#33628]
- AI Extension: Enable Form extension inside query loops. [#33670]
- AI Extension: Improve info message when selected blocks don't have content to modify. [#33731]
- AI Extension: Show "no content" notice when the extended block content is empty. [#33693]
- AI Extension: Use registerBlockType filter to extend Jetpack Form / children block instances. [#33636]
- AI Extension: Use registerBlockType to connect components with AI Data and UI Handler. [#33638]
- Allow users to retrieve subscriptions on self-hosted. [#33705]
- Jetpack: Handle Proofread feature availability via jetpack_ai_enabled filter. [#33676]
- SEO Title & Description - Display the current nucount of characters, even when over the suggested limit. [#33609]
- Subscribers: Allow admins to see subscribe modal. [#33622]

### Improved compatibility
- Connection: added protection for wpcom urls stored in the database during identity crisis. [#33412]
- Make the jetpack_ai_enabled filter decide whether to register AI editor extensions. [#33618]
- Social: Remove the tweetstorm editor components. [#33723]
- Memberships: Prevent data to be retrieved from cache sites on WP.com. [#33502]

### Bug fixes
- AI Assistant: Fix issue when getting AI assistant block instance. [#33690]
- AI Extension: Fix undefined 'disabled' I18nMenuDropdown prop bug. [#33742]
- AI Extension: Improve performance bug when extending blocks with AI Assistant. [#33681]
- Block Editor: Disable some of Twitter's Thread publishing tools since the feature is no longer accessible. [#33641]
- Fixed a bug that prevent customers from downloading invoices from the my account page in WooCommerce. [#33686]
- Fix issue when email was double encoded. [#33664]
- Fix Map block not rendering. [#33606]
- Fix missing block translations. [#33546]
- Jetpack: Fix performance issues by not calling useAnalytics hook for all paragraphs. [#33725]
- REST API settings endpoint: Fix google analytics option handling for Jetpack sites. [#33730]
- Subscribe modal: Match block markup with params. [#33634]
- The Google Photos media inserter only checks for the connection status when needed. [#33674]
- VideoPress: Avoid performance issues by calling useEffect for every block on typing. [#33724]
- YouTube embeds: Avoid errors when opening YouTube in a new window from a YouTube embed. [#33601]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add additional properties to WooCommerce analytics events. [#33544]
- Add parameter to method. [#33659]
- Add support for welcome message in subscription_options. [#33639]
- Add WooCommerce to env setup for CI tests. [#32208]
- Check for post access first then do tracking action. [#33620]
- CSS fix. [#33691]
- Fix some possible undefined variable warnings. [#33668]
- General: Update Facebook color code to match newer brand colors. [#33633]
- General: Update mentions of the old Jetpack color code. [#33583]
- Google Fonts: Integrate the google fonts with the new font library. [#33203]
- Replace Calypso progress bar with one from VideoPress. [#33054]
- Social Logos: Update logos with the most recent version of the package, including bug fixes for the Threads and X logos, as well as an updated X logo to match updated X branding guidelines. [#33591]
- Subscribe modal: Simplify URL construction. [#33653]
- Updated package dependencies. [#33646] [#33687]
- WordPress.com Navigation: Ensure that the stats menu is properly registered. [#33702]

## 12.8-a.1 - 2023-10-16
### Enhancements
- AI Assistant: Enable backend prompts for 50% of production sites. [#33514]
- Sitemaps: Update the colors used on the sitemap page to match updated Jetpack branding colors. [#33582]
- Subscriptions: Do not display token in URL. [#33561]

### Bug fixes
- Blogging prompts block: Add default gravatar attribute to prevent js error. [#33572]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Convert Twitter to X. [#33574]
- Remove newsletter categories from the subscriber block. [#33579]
- Sync unit test: Fixes sync unit test to Aaccount for new post type properties. [#33553]
- Unit tests: Updated Sync related unit tests. [#33384]
- Update "social-logos" to the latest version. [#33613]
- Updated package dependencies. [#33429, #33498]

## [12.7] - 2023-10-12
### Enhancements
- Blogroll: move blogroll and blogroll-items blocks from beta to production, along with various improvements. [#33475] [#33483]
- Newsletter: launch the ability to create tiered newsletter plans. [#32710]

### Improved compatibility
- AI Chat block: fix icon color in block selector. [#33478]

### Bug fixes
- AI Assistant: do not register the editor plugin if the site is not connected to WordPress.com. [#33408]
- AI Chat block: fix text wrapping in button for Firefox. [#33519]
- Block Editor: update the Likes and Sharing copy in the Jetpack menu to address grammatical mistake. [#33509]
- Subscriptions module: fix fatal error caused by undefined constant. [#33473]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add conditional rendering for newsletter categories based on the wpcom_newsletter_categories_location filter [#33376]
- Add jetpack_memberships_product_id to the list of post meta to sync. [#33323]
- AI Excerpt: set support document link depending on site type [#33499]
- Incorrect typing for a meta field [#33515]
- Paywall: login paragraph to use theme text colour [#33532]
- Paywall block: remove "beta" from the name in block.json [#33527]
- Removed WPCOM-specific references from site settings endpoint. [#33466]
- Sharing: improve the display of the official X button. [#33474]
- Sites API: add was_hosting_trial flag to data returned for site details. [#33487]
- Updated package dependencies. [#33455]

## 12.7-a.7 - 2023-10-04
### Improved compatibility
- Notifications: temporarily disable the notifications admin bar menu on any block editor page to allow for Gutenberg 16.7 compatability. [#33458]

## 12.7-a.5 - 2023-10-03
### Enhancements
- AI Chat: Enhanced error presentation and UX improvements. [#33387] [#33401]
- AI Search Block: release the Jetpack AI Search Block. [#33432]
- Block Editor: add a new post publish panel for quick sharing. [#33244]
- Block Editor: display the SEO and Sharing editor panels in the block editor under the Jetpack side menu. [#33226] [#33258]
- Blogroll Block: Update blogroll appender styling and functionality. [#33328]
- Sharing: add X sharing button. [#33134]
- Social Menu & Social Media Icons: Add support for the X icon. [#33118]
- SSO: offer ability to force a site to use Jetpack SSO with Two-Factor Authentication for certain roles. [#33259]
- Subscription block: drop unnecessary .0 from big subscriber counts. [#33430]

### Bug fixes
- AI Excerpts: avoid errors on Custom Post Types that do not support excerpts. [#33439]
- Carousel: avoid invalid markup notices in Google Pagespeed insights. [#33413]
- External Media: do not surface the endpoint to contributors, are unable to upload media anyway. [#33451]
- Google Doc block: fix Google Doc blocks not rendering in the editor. [#33441]
- Shortcodes: improve validation of attributes dislayed with the Crowdsignal shortcode. [#33450]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: Enable backend prompts for 10% of production sites. [#33356]
- Add user content link tracking and redirection for links coming from emails. [#32832]
- Blocks: change the way Social Previews are registered, from a block to a plugin. [#33238]
- Fix block view scripts being loaded twice. [#33406]
- Fix description for jetpack_sitemap_video_skip_post. [#33379]
- Subscriptions: fix broken Paywall login link for custom domains [#33363]
- Likes: move editor plugin to the plugins' directory. [#33241]
- Plugin assets: add spanish version of our banners. [#33436]
- SEO Tools: move editor plugin to the plugins' directory, since this is not a block. [#33240]
- Standardize block description phrasing. [#33382]

## 12.7-a.3 - 2023-09-28
### Enhancements
- AI Excerpt: Add `Beta` label to sidebar panel. [#33302]
- AI Excerpt: disable `Generate` button when there's no post content. [#33304]
- AI Extension: Add keyboard shortcut to stop action on forms. [#33271]
- Blogroll: Disable blogroll appender sites that have been added to blogroll block. [#33327]
- Fix styling of multiple elements in the ai-chat block. [#33352]
- Improves the blogroll subscribe form alignment. [#33344]
- Jetpack Likes: display the Likes editor panel with an invitation to activate the feature when it is disabled. [#33298]
- Paywall: add a filter to define a custom paywall. [#33077]

### Improved compatibility
- Admin menu: Update view capabilities for Home & Stats to be independant from edit_posts. [#33255]
- Lazy Images: prepare feature for its deprecation, coming in November. You will be able to rely on Lazy loading features provided by WordPress itself. [#33208]

### Bug fixes
- Dashboard: avoid errors when dashboard is accessed by WordPress users with a custom non-admin role. [#33264]
- Dashboard: do not display Apps and Support cards to users who do not need that information. [#33264]
- Site Editor: Fix block exception error in Site Editor. [#33350]
- Subscriptions: Fix conditions for showing modal. [#33314]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Excerpt: move content-lens feature to prod. [#32969]
- AI Excerpt: update label and help of "words" control. [#33341]
- AI Excerpt: do not extend when the AI Assistant feature is not supported. [#33380]
- AI Excerpt: do not save the post before requesting the excerpt content. [#33377]
- AI Chat: delegate adding the beta suffix to filter. [#33348]
- Add an action to facilitate tracking paywalled post views by subscribers [#33290]
- Adds an action when subscription tokens are authed. [#33294]
- copy change [#33369]
- Jetpack Sync: fix unit tests to be compatible with the new WordPress Core revision saving mechanism. [#33354]
- Remove some left-over PHP 5.2 compatibility code. [#33288]
- Subscribe modal: enable for Jetpack sites. [#33235]
- Use WordPress `str_starts_with`, `str_ends_with`, and `str_contains` polyfills. [#33288]

## 12.7-a.1 - 2023-09-25
### Enhancements
- Added a new post publish panel for quick sharing. [#33231]
- AI Assistant: Modify language reminder for toolbar options. [#33211]
- AI Assistant: Start using backend to generate the prompts. [#33018]
- AI Assistant: Update block description. [#33218]
- AI Chat: Fix feedback section styles and include svg for icons. [#33187]
- AI Chat: Show guideline message. [#33180]
- AI Extension: Show AI Form extension with connection nudge for disconnected users. [#33186]
- Blogroll: Add blog appender site searching. [#33060]
- Blogroll: Fix blogroll block typography editor styling. [#33209]
- Blogroll: Update blogroll appender height, max lines of text, and container scrolling. [#33245]
- Blogroll: Update CSS styling to allow blogroll block color styling customizations. [#33214]
- Blogroll Block: Add the ability to subscribe to recommended blogs. [#33199]
- Paywall Block: Update description. [#33274]
- Sidebar: Rename the "Inbox" menu to "My Mailboxes" for domain-only sites. [#33239]
- Update Blogroll appender accessibility. [#33269]

### Improved compatibility
- Improve color handling for the newsletter categories. [#33206]

### Bug fixes
- AI Chat: Remove extra request in $search->is_active() and only load initial state in editor. [#33195]
- AI Extension: Revert PR causing stream rendering issue on Firefox. [#33223]
- Dashboard: Avoid errors when dashboard is accessed by WordPress users with a custom non-admin role. [#33263]
- Fix menu focus state without My Jetpack. [#33251]
- Fix subscribe block button not showing on newline. [#33260]
- Hide launchpad modal on first post for bloggers. [#33098]
- Skip video file addition to upload queue if it fails the space/allowance check. [#33212]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adds legacy contact and locked mode options for 100-year plan. [#33081]
- Adjust styling in AI chat button. [#33213]
- Site Settings Endpoint: Allow for updating and retrieving of the wpcom_newsletter_categories site option via the endpoint. [#33234]
- Subscriptions Block: Do not append newsletter category exclusions to subscribe url when none categories were checked. [#33181]

## 12.6.2 - 2023-09-27
### Bug fixes
- Fix erroneous path check in Jetpack_Gutenberg class [#33318]
- Fix warning about Dashboard being unset in WooCommerce analytics class [#33343]

## 12.6.1 - 2023-09-21
### Bug Fixes
- WooCommerce Analytics: fix a fatal error that can occur with WooCommerce enabled.

## [12.6] - 2023-09-19
### Enhancements
- AI Assistant: add prompts for correct feature configuration. [#33064]
- AI Assistant: proof-of-concept for expandable messages on the backend using form generation prompt. [#32679]
- AI Assistant: proof-of-concept for server-side prompts, starting with form generation prompts. [#32495]
- AI Excerpt: add the Accept button. [#32889]
- AI Excerpt: add the Discard button to the panel. [#32890]
- AI Excerpt: ensure to save the post before asking a suggestion. [#32891]
- AI Excerpt: show upgrade banner when site achieves requests limit. [#32895]
- AI Extension: add create-with-voice beta extension. [#32742]
- AI Extension: enhance blocks parsing flickering with child blocks. [#32635]
- AI Extension: introduce Create with voice jetpack block - initial implementation. [#32750]
- AI Extension: use new AIControl component from AI package and remove local implementation. [#32682]
- AI-chat Block: add ability to chat with the site. [#32741]
- Business Hours Block: refactor block registration to avoid duplication. [#32698]
- Classic Editor Markdown: add support for double-tilde strikethrough, e.g. `~~strikethrough~~`. [#33057]
- Connection UI: use Redux state to pass the "from" property. [#32600]
- Content Lens: connect excerpt panel with AI Assistant. [#32846]
- Create with voice: connect block with useMediaRecording() hook. [#32769]
- Create with voice: introduce Done button. [#32792]
- Create with voice: set block properties by using useBlockProps() custom hook. [#32782]
- Create with voice: show audio duration when recording audio. [#32827]
- Featured Blogs: add item block. [#32746]
- Gravatar profile widget: add srcset. [#32662]
- Jetpack Assistant: add placeholder UX for the prompt input. [#33080]
- Jetpack Social: display the Social editor panel with an invitation to activate the feature when it is disabled. [#33149]
- Launchpad save modal: persist the user option when they opt to hide the modal. [#32567]
- Newsletters: add support for newsletter categories. [#32666]
- Newsletters: improve flows around access and paywall. [#32615]
- Paywall Block: add toolbar options. [#32659]
- Paywall Block: disable Paid subscribers button if plans are not set up. [#32663]
- Paywall Block: improve excerpts handling. [#32809]
- Paywall Block: improved settings panel. [#32801]
- Paywall Block: improved toolbar. [#32765]
- Paywall Block: redesign visuals for the mobile editor. [#32672]
- Paywall Block: release to WP.com and Jetpack. [#32625]
- Paywall: better content for when waiting for email validation. [#32800]
- Related Posts: make the block available even when the feature has not been activated yet. [#32930]
- Security: Blocks: avoid saving invalid block attributes that may appear to other editors on the site. [#33184]
- Sidebar: rename the "Inbox" menu to "My Mailboxes". [#32992]
- Site Editor: point the Site Editor's `<` link to the theme showcase when previewing a theme. [#32913]
- Social: add the change setting for the auto conversion feature. [#32712]
- Social: add the new auto-conversion toggle. [#32597]
- Subscribe modal: bump modal Z-index up. [#32621]
- Subscription Block: add newsletter categories to the content view. [#32756]
- Subscriptions Block: render in emails. [#32409]
- Subscriptions: add edit link for subscribe modal. [#32722]
- Subscriptions: add number formatting for subscriber count in newsletter module. [#32646]
- Subscriptions: remove newsletter flow+theme and FSE theme check for the subscribe modal. Leave WP.com check. [#32607]
- Tiled gallery module: add srcset to images. [#32598]
- WordPress.com Toolbar: add site monitoring menu and remove site logs. [#32458]

### Improved compatibility
- Carousel: add new hook allowing third-parties to customize the metadata displayed within the Carousel modal. [#32749]
- General: Jetpack now requires WordPress version 6.2. [#32762]
- General: remove WP 6.1 backwards compatibility checks. [#32772]
- Lazy Images: discourage enabling of Lazy loading images as now 90% of browser support the feature natively and this version in Jetpack can conflict with the upcoming WordPress interactivity API. [#33030]
- Shortcodes: exclude images with broken URL from galleries. [#32556]
- Subscriptions: change the text color of selected newsletter categories to be more easily readable. [#33104]
- Theme fields: only add is_block_theme to theme response when WordPress version is < 6.3 [#31660]
- WC Analytics: ensure correct values are tracked for cart/checkout block/template tracking when using WC Blocks cart and checkout templates. [#32715]

### Bug fixes
- AI Chat: fix block styles not loading. [#33090]
- AI Chat: fix styles not loading in the editor. [#33120]
- AI Extension: remove HTML fragments from AI-generated forms on site editor. [#32798]
- Admin Menu: display Newsletter settings submenu item for Jetpack connected sites. [#33065]
- Blocks: fix block icons for display on wp.org. [#32754]
- Blocks: use custom Facebook and Instagram icons in Jetpack's Facebook and Instagram blocks to avoid issues in accessibility inspector. [#32705]
- Comments: remove mention of Twitter as a log in option since it is no longer available. [#32717]
- Comments: remove the Twitter service as a login provider. [#30273]
- Cookie Consent Block: fix block positioning in the editor. [#32622]
- Donation Block: fix issue with Danish Krone. [#33072]
- Featured images fallback: fix undefined variable warnings. [#33179]
- Fixed a Global Styles UI performance issue in the Site Editor. [#32641]
- Launchpad modal: reduce API calls for modal dismiss flag. [#32751]
- Load the Jetpack block assets in the iframe directly in WP-Admin and keep the existing behavior on the front-end, for compatibility reasons. [#32706]
- My Plans: allow two year plans to show on the page. [#32904]
- Nav Unification: flips order of tags and categories submenu of posts. [#32619]
- Newsletters: allow Newsletter plans in the Premium Content and Recurring Payment blocks again. [#32850]
- Paywall block: avoid undefined variable warning. [#32578]
- Paywall block: fix autosave before redirecting the user. [#33033]
- Paywall block: fix default plan being selected in payment block. [#32640]
- Remove use of `Jetpack_Membership::get_connected_account_id()`. [#32620]
- Subscription Block: fix blog appearance. [#33144]
- Subscriptions: add subscribe modal mobile padding. [#32725]
- Subscriptions: email subscribers now receive full posts. [#32647]
- Subscriptions: hide modal if paywall block exists. [#32757]
- Subscriptions: hide modal if post is subscribers-only. [#32867]
- Subscriptions: tweak subscribe modal text/spacing. [#32724]
- VideoPress Block: Check if VideoPress module is active in order to register the VideoPress video block. [#32680]
- Widgets: fix an issue that caused the notice displayed when updating widgets to overlap the admin menu. [#32921]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin: load the Jetpack block assets in the iframe directly to the WordPress.com reader instead of opening a popout menu. [#32763]
- AI Assistant: add error handling when request is too long. [#33157]
- AI Assistant: add language reminder to action prompts. [#32814]
- AI Assistant: change conditions to show AI guidelines on input. [#33084]
- AI Assistant: register ai-assistant-backend-prompts beta extension. [#33017]
- AI Assistant: remove upgrade button when user is not administrator. [#33015]
- AI Assistant: use backend prompts for the "Generate feedback" feature. [#33052]
- AI Chat: Basic error handling and minor refactor into components. [#32989]
- AI Chat: add customizable placeholder text. [#33087]
- AI Chat: add prompt override for the chat-with-a-blog feature. [#32994]
- AI Chat: introduce WPCOM compatibility for AI-Chat. [#32972]
- AI Excerpt: add AI Settings toggle button to control. [#32970]
- AI Excerpt: add a fallback for ToggleGroupControl components. [#33115]
- AI Excerpt: add language and tone to AI setting toggle control. [#33111]
- AI Excerpt: connect UI with data layer. [#32875]
- AI Excerpt: disable Generate button on completed requests. [#32924]
- AI Excerpt: do not disable Generate button when there is a request error. [#32927]
- AI Excerpt: pick and pass raw post content to the server side. [#32939]
- AI Excerpt: re-enable AI Excerpt panel. [#32993]
- AI Excerpt: re-enable generate button when options change. [#32943]
- AI Excerpt: remove core Excerpt panel when registering the AI Excerpt one. [#32997]
- AI Excerpt: show a notice when request fails. [#32917]
- AI Excerpt: show the number of words in an excerpt. [#32881]
- AI Excerpt: stop and reset suggestions request once the panel gets hidden. [#33008]
- AI Excerpt: the extension isn't properly supported by P2 sites. Disable for now. [#32977]
- AI Extension: avoid empty form state after AI request. [#33183]
- AI Extension: extend only Jetpack Form blocks with AI Data. [#33026]
- AI Extension: import libraries from @wordpress/element package. [#33005]
- AI Extension: only show input automatically for empty forms. [#32986]
- Add META_NAME_FOR_POST_TIER_ID_SETTINGS const for later developments. [#32677]
- Add tracking to my account page in WooCommerce [#33145]
- Add wpcom_newsletter_categories_enabled site option. [#32569]
- Added a test for the WooCommerce HPOS option that is now synced. [#32530]
- Added to-test.md entries for 12.6. [#32987]
- Adding test for default whitelist option. [#32632]
- Adjust styling and UX of changing the block label. Stop triggering the search from Gutenberg. [#33178]
- Akismet: updated spelling of the Akismet product. [#32908]
- Akismet: utilize the Jetpack Admin UI package for handling the Akismet menu. [#32911]
- Blogroll: WIP block. [#32967]
- Blogroll: added a beta block under construction. [#32848]
- Blogroll: fix block icon. [#33076]
- Blogroll: rename Author Recommendations to Blogroll. [#32624]
- Calypsoify module: remove styles that conflict with WordPress.com. [#32919]
- Connected Account: update membership product type comment. [#32678]
- Content Lens: add the "ai-content-lens" beta extension. [#32847]
- Content Lens: pass post content when requesting post excerpt. [#32920]
- Content Lens: replace core post excerpt with AI Post Excerpt. [#32845]
- Dashboard: update the way we fetch the current theme's stylesheet to build site editor link. [#32744]
- Enable block registration by specifying block.json path. [#32697]
- Featured images fallback: add srcset. [#32824]
- Masterbar: removes submenu items of Reader link in the masterbar. This makes the Reader link
- Other: fix a potential bug. [#32768]
- Other: fix copy. [#32813]
- Other: fix link. [#32887]
- Other: link styles and scripts to block.json automatically. [#32720]
- Other: minor copy change. [#32797]
- Other: move block registration when plugin activated. [#33050]
- Other: move the feature of changing backlink into mu-wpcom. [#33024]
- Other: refactor experimental blocks registration. [#33073]
- Other: register beta blocks by specifying path to block.json. [#32815]
- Other: resolves an undefined key error on sites with uploaded media without file extensions. [#32961]
- Other: restore some Requests library v1 back-compat code, apparently WordPress.com Simple skipped that part of their update to WP 6.2. [#32894]
- Other: updated package dependencies. [#32605], [#32803], [#32804], [#32966], [#33001], [#33043]
- Payment Button Block: remove "Mark this payment plan as a donation" toggle. [#32529]
- Paywall: add login link. [#32849]
- Paywall: add tracks to emails. [#32713]
- Paywall: magic link to all users. [#32941]
- Paywall: register block for native mobile editor behind the dev flag. [#32553]
- Paywall: remove fill properties from block SVG icon. [#32638]
- SAL: prevent a potential undefined function error. [#32962]
- Site endpoint: added is_commercial to site options. [#32595]
- Social: fix video previews for Social Previews. [#33132]
- Stats: add sticker tests to override `is_commercial`. [#32758]
- Stats: utilize the modern Admin_UI package so the Jetpack submenu can be alpha-sorted. [#32958]
- Subscriptions: cleans up the memberships class to make it more DRY. [#32571]
- Subscriptions: nicer subscribers number. [#32651]
- Track store admin actions in WooCommerce analytics. Add a store_admin property to all WooCommerce analytics events. [#32692]
- WooCommerce: only allow administrators the ability to modify products. [#32699]

## [12.5] - 2023-08-23
### Enhancements
- AI Assistant: various backend improvements.
- AI Extension: various improvements AI Assistant, update styles, and bug fixes.
- AI Extension: launch Jetpack AI support for Form blocks.
- Dashboard: add Social Image Generator options to Jetpack Social settings. [#32475]
- Mailchimp block: allow transforming to subscribe block. [#32482]
- Paywall Block: add a notice explaining what the Paywall block does in relationship to newsletters. [#32320]
- Paywall Block: improve paywall rendering on emails. [#32340]
- Paywall block: various improvements to UX and styles.
- Social: update social connection toggles to be button switches. [#32305]
- Subscribe Modal: make subscribe modal editable. [#32522]

### Improved compatibility
- Blocks: add block.json metadata.

### Bug fixes
- Blocks: ensure the Markdown and Repeat Visitor blocks use clear contrasting colors when using a dark theme. [#32464]
- Publicize: prevent metadata updates for published posts [#32301]
- Shortcode embeds: avoid errors when a request to Flickr fails. [#32531]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add Woocommerce product post type to sitemaps if WooCommerce is present [#32570]
- AI Assistant: Specify input background color [#32527]
- AI Assistant: Update example copyright [#32491]
- AI Extension: Add extension toolbar click event [#32489]
- AI Extension: be able to show AI Assistant from children Jetpack Form blocks [#32540]
- AI Extension: Change event parameter name [#32493]
- AI Extension: check missing blocks when parsing Jetpack Form blocks in the AI generation process [#32576]
- AI Extension: clean the AI Assistant bar input once the suggestion is done [#32547]
- AI Extension: consolidate Block Toolbar button style [#32584]
- AI Extension: do not extend Jetpack Form when it's inside of a query loop [#32555]
- AI Extension: do not send request when AI assistant input is empty [#32590]
- AI Extension: fix bug when focusing on the input element when component mount [#32575]
- AI Extension: handle Jetpack Form button instances when composing via AI assistant [#32581]
- AI Extension: Move extension to production. [#32403]
- AI Extension: Start sending ai-assistant as the default feature name for the AI Assistant on the completion request [#32592]
- Blocks: add "Beta" suffix to Beta blocks' descriptions in block.json file. [#32536]
- Cookie Consent Block: avoid PHP notice [#32488]
- Created V2 edit and delete endpoints for memberships products. [#32412]
- Remove jetpack option jetpack-memberships-connected-account-id. [#32125]
- Subscribe modal: don't use template parts [#32480]
- Settings menu in WP.com: add newsletter and podcasting sections. [#32146]
- Subscribe modal: update toggle copy. [#32512]
- Supports Jetpack AI Yearly offering. [#32130]
- Update icons of Jetpack blocks. [#32568]
- Use the new method to render Connection initial state. [#32499]

## 12.5-a.11 - 2023-08-15
### Enhancements
- Subscriptions: add a Subscribers menu to the Jetpack dashboard navigation. [#31718]

### Improved compatibility
- Infinite Scroll: avoid PHP notices when using the latest version of WordPress, 6.3. [#32454]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Remove unused blocks from block index [#32426]
- Copy block.json files in Jetpack extensions build [#32431]

## 12.5-a.9 - 2023-08-14
### Enhancements
- AI Assistant: various stylistic and back-end enhancements to the Jetpack AI Assistant.
- AI Assistant: tweaks assistant bar in narrow spaces [#32416]
- AI Extension: allow AI response generation to be stopped. [#32382]
- Dashboard: make My Jetpack the default WP-Admin page for Jetpack. [#32385]
- Newsletter: move Newsletter settings to their own section. [#32302]
- Subscriptions: a membership product can be created without a prior connected account [#31749]

### Bug fixes
- AI Extension: fix visual issue of AI toolbar when editor sidebar is opened [#32395]
- Subscriptions: adds more accurate check for when to show the subscribe modal [#32356]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Extension: check the AI quota exceeded from the AI context [#32430]
- AI Extension: clean up unusable remnant code [#32402]
- AI Extension: consolidate assistant bar implementation [#32425]
- AI Extension: fcus on input after suggestions [#32400]
- AI Extension: improve show/hide assistant bar when fixed [#32414]
- AI Extension: move from popover to portal [#32419]
- AI Extension: move isFixed logic to AI Assistant bar component [#32444]
- AI Extension: move out of popover in large screens [#32376]
- AI Extension: remove unneeded AI component styles [#32396]
- AI Extension: set role and aria-label for the assistant bar [#32457]
- AI Extension: tweak styles in AI Assistant Anchor [#32421]
- AI Extension: tweak the AI assistant message text styles [#32434]
- AI Extension: update proofread with the AI Status Indicator component [#32397]
- AI Form Extension: remove error notice on new request [#32405]
- API: add backup undo feature [#32442]
- Dashboard: update link to Subscribers to always point to WordPress.com. [#32393]
- Internet Defense League Widget: remove campaign management and load images locally. [#32196]
- Make the AI Assistant input to receive focus on first render for forms variations [#32447]
- Remove extensions/blocks/contact-form directory, it is now handled by packages/forms [#32440]
- Update testing instructions [#32460]

## 12.5-a.7 - 2023-08-09
### Enhancements
- AI Extension: fix AI Assistant bar position in the Top toolbar mode. [#32374]
- AI Extension: update view of AI assistant bar on mobile. [#32377]
- SSO: enable "Match by Email" by default. [#32370]

## 12.5-a.5 - 2023-08-09
### Enhancements
- AI Assistant: change tracked event to English instead of translated value and track language and tone change [#32291]
- AI Assistant: fix grammar and typos on Proofread feature [#32321]
- AI Extension: fix visual issue in Assistant bar when switching viewport size. [#32330] [#32344]
- AI Extension: Introduce AI Assistant bar. [#32359]
- Paywall block: add transforms for "more" and "nextpage" core blocks. [#32338]

### Bug fixes
- Add subscribe button on premium content block on self-hosted [#32318]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blocks: avoid hardcoding the version number when creating a new block via the CLI command [#32110]
- AI Control: clean up props [#32360]
- AI Extension: add UpgradePrompt if upgrade is required. [#32326]
- AI Plugin: Add upgrade path. [#32327]
- Move out of api.js [#32273]
- Updated package dependencies. [#32307]

## 12.5-a.3 - 2023-08-07
### Enhancements
- Added SIG modal ui [#31665]
- Add Inspector Panel with Newsletter visibility options to Paywall Block [#32263]
- AI Assistant: Add requirement for one button in forms [#32234]
- AI Assistant: Auto open AI control in form assistant [#32271]
- AI Assistant: Fix form popover after changing viewport [#32247]
- AI Assistant: Fix incomplete HTML tags and allow columns on forms [#32276]
- AI Assistant: Render response from the AI [#32209]
- AI Extension: Connect AI Control component on popover placement. [#32210]
- AI Extension: Connect AI Data context with components [#32197]
- AI Extension: handle AI assistant component in mobile [#32242]
- AI Extension: Improve undo action behavior by controlling the way received valid blocks are rendered. [#32277]
- AI Extension: increase the page height when AI Assistant bar is visible [#32252]
- AI Extension: relocate the Assistant component for the Jetpack From block [#32194]
- AI Extension: select Form when selecting child block [#32212]
- AI Extension: Send custom feature name for requesting form completions so they can be handled differently on the backend. [#32303]
- AI Extension: show AiStatusIndicator into the assistant bar [#32272]
- AI Extension: show a Notice when AI needs to provide feedback [#32222]
- AI Extension: stop suggestion when form block is deleted [#32241]
- AI Extension: Update placeholder copyright [#32300]
- AI Extension: use assistant to edit Jetpack Format content [#32217]
- AI Plugin: Add track for get feedback feature [#32319]
- Better Paywall Block styles [#32308]
- Fix small regression on Newsletter panels [#32270]
- Jetpack editor extensions: use shared component for the logo. [#32257]
- Make 'My Jetpack' the first sub-menu item, above 'Dashboard'. [#32240]
- Memberships: Ensure endpoint handles source param [#32071]
- Newsletters: update the appearance of "subscribers only" and "paid subscribers only" content wall [#31880]
- paywall dynamic copy [#32201]
- Subscription modal: adjust modal template markup and styles for easier modification and mobile friendliness. [#32230]

### Bug fixes
- AI Extension: Stop handling popover close event to prevent the AI Control from hiding when it loses focus. [#32246]
- Social: Fix race condition in mobile app's post request [#32287]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- minor copy change [#32261]
- Refactored subscriber count data to come from store instead of props. [#32095]

## 12.5-a.1 - 2023-08-01
### Enhancements
- AI Assistant: various backend improvements.
- AI Assistant: disable feedback button if post is empty [#32122]
- Block editor: add Google Photo integration to Gutenberg's Media Sidebar for Jetpack connected sites. [#32047]
- Dashboard: update the SEO hide page control from a checkbox to a toggle. [#32059]
- Donation block: display the default Stripe currency in the Donation block and add a "check" icon next to the selected currency in the currency dropdown [#31795]
- Dashboard: update the likes and sharing button controls in the Jetpack sidebar from checkboxes to toggles. [#32060]
- Paywall block: update the block styles. [#32101]

### Bug fixes
- Dashboard: do not allow toggling the Subscriptions feature on or off when not connected to Jetpack. [#32179]
- Donation block: fix issue where an invalid amount entered would persist when switching tabs in the block editor. [#32098]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Remove feature flag for subscriptions newsletter. [#32045]
- Add track events to monitor which media sources get inserted through the Media Inserter [#32103]
- Add Paywall block scaffold [#32093]
- Add paywall logic to newsletters [#32119]
- AI Assistant: do not pass postId to suggestions hook. It isn't required. [#32104]
- AI Assistant: Register ai-assistant-form-support beta flag to control the form extension we are working on. [#32162]
- AI Assistant: remove unused code from AI Extension [#32035]
- AI Assistant: import Icons from AI Client pkg [#32173]
- AI Assistant: show/hide assistant container for Jetpack Form block [#32189]
- AI Assistant: use AI Client suggestion hook. Clean the internal hook. [#32077]
- AI Extension: introduce UI Handler context for the Jetpack Form AI Assistant feature [#32186]
- AI Extension: start to extend Jetpack From block [#32181]
- AI Assistant: Add custom form prompt [#32165]
- AI Assistant: Add function calling feature [#32161]
- Jetpack AI: Add support for different limits of free requests and different upgrade prompts. [#32096]
- Paywall block: limit to post level, add icon [#32137]
- Performance settings: update position in wpcom menu [#32149]
- Related posts block: add srcset to thumbnails [#32026]
- Social: add upsell links in the sharing section of the Jetpack plugin. [#32032]
- Subcribe modal: add conditions for display. [#32043]
- Subscriptions: Remove subscribe modal feature flag. [#32002]
- The media inserter Google Photos service is now aware of the connection status of the service [#32058]
- Update SEO tools textarea in editor plugin container to be 100% wide [#32056]
- We hide the search input for the Google Photos Sidebar Media integration since it is not searchable [#32108]
- WooCommerce Analytics events: Introduce 'jetpack_woocommerce_analytics_event_props' filter [#32052]

## [12.4] - 2023-08-01
### Enhancements
- Added Pexels integrations to the Media Sidebar of the block editor. [#31914]
- AI Assistant: improved the upgrade prompt logic when requesting suggestions. [#31949]
- AI Assistant: introduce sidebar and proofread components. [#32001]
- AI Assistant: release the Get Feedback feature. [#32041]
- AI Assistant: update upgrade prompt message with new wording and formatting. [#32014]
- Dashboard: highlight Jetpack Newsletter in recommendations flow. [#31940]
- Dashboard: update link to configure Related Posts when you use a Block theme on your site. [#31847]
- Newsletter: Only display the "NL access" column if we have published one paid-newsletter. [#31960]

### Improved compatibility
- General: indicate full compatibility with the latest version of WordPress, 6.3. [#31910]

### Bug fixes
- Fix issue with Paid-content block on self-hosted env by enabling sub-blocks [#32180]
- Payments Block: update link to support documentation. [#31986]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added a "to test" draft for Jetpack 12.4. [#32048]
- Added things to the to-test file to amend for the latest release. [#32054]
- AI Assistant: Connect logic with get feedback sidebar. [#32018]
- AI Assistant: import and use askQuestion() from AI Client pkg. [#31964]
- AI Assistant: import and use SuggestionsEventSource() from AI Client package. [#31944]
- AI Assistant: use AI Client package to get jwt token. [#31924]
- AI Extension: remove multiple-blocks-edition obsolete implementation. [#32023]
- Blaze: add missing Advertising menu in Calypso, for self-hosted sites. [#32109]
- Comments: add filter allowing customizing the heading tag used in comment reply title. [#31930]
- Dashboard: only display Earn section in search results when appropriate. [#31937]
- Fix some `require` paths to not uselessly call `plugin_basename()`. [#31997]
- Fix typo [#31977]
- Sites API: add was_migration_trial flag to data returned for site details. [#31907]
- Transferred 'get_calypso_env()' method from Jetpack class to the Status package. [#31906]
- Updated package dependencies. [#31923] [#32040]
- Update props passed to JetpackFooter [#31627]
- Whitelist jetpack_memberships_site_subscriber post meta to allow for syncing to WordPress.com [#31956]
- Widget Visibility: add new filter to allow third-parties to add Widget Visibility support to their own blocks. [#31928]

## 12.4-a.7 - 2023-07-18
### Bug fixes
- Sharing: fix icon font display following the addition of the Threads icon. [#31932]

## 12.4-a.5 - 2023-07-17
### Enhancements
- AI Assistant: various improvements to syntax parsing, formatting, and other backend enhancements.
- AI Extension: transform block to AI Assistant when using an AI Extension suggestion. [#31603]
- Akismet: show correct logo for all Jetpack plans that include Akismet. [#31826]
- Dashboard: add a new "Earn" section to the settings. [#31696]
- Newsletters: add frontend subscriber modal. [#31393]
- Social Menu & Social Media Icons: add support for the Threads service. [#31873]
- Stats: show stats products in My Plan. [#31732]
- Subscriptions: link to new Subscription management page from the Jetpack dashboard. [#31720]

### Improved compatibility
- Customizer: make the testimonial, featured content, portfolio, and related post customizer sections be shown only if current theme is not a block theme. [#31730] [#31754] [#31755] [#31779]
- Social Links: prevent social links foom being used in block themes. [#31838]
- WordPress.com REST API: avoid PHP notice when using PHP 8.2. [#31909]

### Bug fixes
- AI Assistant: fix crash when transforming to AI Assistant. [#31813]
- API: fix PHP warning in list posts endpoint. [#31837]
- Contact Form: avoid fatal errors when exporting form data to CSV. [#31858]
- Forms: fix Forms dropdown required validation. [#31894]
- Related Posts: do not display related posts in emails and outside of WordPress context. [#31861]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Follow-up fix for Automattic/jetpack/pull/31861. [#31871]
- Updated package dependencies. [#31769]
- Top posts widget: add srcset to thumbnails. [#31869]
- AI Assistant: add Gutenberg syntax parsing. [#31766]
- AI Assistant: display upgrade prompt for Simple and Atomic sites. [#31643]
- AI Assistant: do not pre-populate inner blocks if Gutenberg syntax is not enabled. [#31822]
- AI Assistant: extend blocks when upgrade is required. [#31814]
- AI Assistant: extend list block and enhance content parsing. [#31901]
- AI Assistant: fix transform issue when content has formatted text. [#31790]
- AI Assistant: update AI Assistant request to be POST based. [#31128]
- AI Assistant: introduce `ghostwriter` into AI Assistant block prompt. [#31806]
- AI Extension: fix transform issue when Ask AI Assistant option. [#31842]
- Sync: add cache check when trying to spawn dedicated sync or update JETPACK\_\_VERSION to avoid additional requests to the DB. [#31645]

## 12.4-a.3 - 2023-07-10
### Enhancements
- AI Assistant: add dev playground panel [#31762]
- AI Assistant: Add GPT4 endpoint parameter [#31763]
- AI Assistant: Enable custom prompt if provided [#31764]
- Akismet: use Akismet logo instead of Jetpack logo in masthead [#31464]

### Improved compatibility
- Sharing: deprecate the Skype sharing button, as Skype ddoes not support those buttons anymore. [#31636]

### Bug fixes
- AI Assistant: Only append flag if no error [#31767]
- Fixed users menu item pointing to wp-admin on Atomic sites. [#31699]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: Add playground flag in initial state [#31757]

## 12.4-a.1 - 2023-07-05
### Enhancements
- AI Assistant: Keep original content when trying again after transforming a paragraph using the "Ask AI Assistant" button. [#31597]
- Contact Forms: remove the default title ("You got a new response!") added to emails sent for new feedback received. [#31667]
- Cookie Consent Block: Persist markup and ensure it is rendered in the footer. [#31511]
- Custom CSS: Display a notice to recommend the use of Global Styles when you use a Block theme on your site. [#31413]
- Subscribers page: Add subscribers page to menu. [#31567]

### Improved compatibility
- Tiled Galleries: Fix deprecation notices that may appear in logs when using PHP 8.2. [#31640]

### Bug fixes
- Dashboard: Fix Jetpack footer accessibility issues. [#31417]
- Search: when using a block theme, display a link to add a Search Block instead of a Search Widget in the Jetpack dashboard. [#31614]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add wpcom_site_setup property to /sites/{siteId} endpoint [#31664]
- Dashboard: update wording for Custom CSS section when using a Block theme. [#31634]
- Sync wpcom_site_setup site option [#31662]
- Updated package dependencies. [#31659] [#31661]
- WordPress.com Toolbar: only add Blaze Dashboard link once. [#31617]

## [12.3] - 2023-07-05
### Enhancements
- AI Assistant: extend AI features to select core blocks.
- AI Extension: add ask assistant menu option. [#31568]
- Blocks: add a new Tock block. [#31303]
- Newsletters: add an Email Preview feature. [#31021]
- Sharing Buttons: add a Nextdoor sharing button. [#31537]

### Improved compatibility
- Blocks: introduce standardized messaging system to display notices when a block is no longer supported on a site. [#31463]
- Blocks: remove retired Revue Block. [#31463]

### Bug fixes
- AI Assistant: close event stream of completions when the block gets deleted. [#31447]
- AI Assistant: fix empty content on P2. [#31561]
- AI Extension: extend the block when the edit post store is undefined (P2). [#31563]
- AI Extension: use ID on error notices to prevent stacking multiple notices. [#31584]
- Customizer: fix an issue which was preventing the Customize menu from appearing for plugins that still require it to be present. [#31452]
- Newsletters: properly gate newsletters based on the correct subscription product. [#31450]
- Sharing Buttons: remove Reddit's official iframe sharing button, it is no longer working. Use icon+text sharing button instead. [#31666]
- Social Review Prompt: fix the state so it is shown when Jetpack is also active. [#31456]
- Subscriptions: avoid fatal error when site is connected to WordPress.com, but user account is not. [#31635]
- Subscriptions: fix visibility misalignment. [#31544]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI Assistant: add a specific delimiter for content in the prompts. [#31515]
- AI Assistant: add transform from core to AI Assistant block. [#31442]
- AI Assistant: change delimiter and remove it from responses. [#31518]
- AI Assistant: disable toolbar tooltip when streaming suggestion. [#31581]
- AI Assistant: remove page content from prompt. [#31465]
- AI Assistant: replace imported store constants with strings. [#31585]
- AI Extension: disable the AI toolbar button when the block doesn't have content. [#31559]
- AI Extension: dispatch action to update extended block attributes. [#31437]
- AI Extension: do not extend block sidebar. [#31476]
- AI Extension: do not extend core blocks when the user decided to hide the AI Assistant block. [#31557]
- AI Extension: extend core list item core block. [#31496]
- AI Extension: handle errors from extended blocks actions. [#31497]
- AI Extension: handle multiple blocks editing. [#31491]
- AI Extension: improve block transform process. [#31481]
- AI Extension: improve block transform process for Heading core block type. [#31571]
- AI Extension: improve prompt when using the AI Assistant in extended blocks. [#31449]
- AI Extension: iterate over prompt to try to keep the lang of the content. [#31482]
- AI Extension: iterate over spelling and grammar prompt item. [#31509]
- AI Extension: move feature from beta to production. [#31574]
- AI Extension: populate the prompt with previous messages. [#31470]
- AI Extension: reorganize prompt items for the AI extension. [#31514]
- AI Extension: tweak the tone prompt. [#31466]
- AI Extension: winking toolbar color when requesting. [#31474]
- Blaze: introduce module, instead of automatically initializing the feature. [#31479]
- Connection: update visual used in banner. [#31440]
- Dependency update. [#31394]
- General: added a new callable to a list of default callables. [#31333]
- Newsletters: add tests for newsletter loop. [#31483]
- Newsletters: add tracks to email preview feature. [#31566]
- Tock Block: avoid PHP warning when restaurant name isn't set. [#31577]
- Updated package dependencies.
- Upudate to-test.md for 12.3 [#31586]
- Zendesk Chat Widget: add authentication to the widget. [#31339]

## 12.3-a.7 - 2023-06-19
### Enhancements
- AI Assistant: add and use ImproveToolbarDropdownMenu in block toolbar. [#31346]
- AI Assistant: add Expand option into AI Assistant dropdown menu. [#31363]
- AI Assistant: add Summarize option to the AI Assistant dropdown menu. [#31364]
- AI Assistant: add tone into AI Assistant dropdown menu. [#31359]
- AI Assistant: add translate option in extensions. [#31384]
- AI Assistant: build prompt from AI Assistant toolbar menu. [#31366]
- AI Assistant: collect, store and send prompt history. [#31416]
- AI Assistant: create function to build the post data prompt. [#31403]
- AI Assistant: extend blocks toolbar. [#31354]
- AI Assistant: extract and use block content utils. [#31409]
- AI Assistant: introduce function to create the initial system prompt. [#31398]
- AI Assistant: introduce jetpack/ai supports. [#30908]
- AI Assistant: iterate over custom hook to request suggestions. [#31389]
- AI Assistant: register ai-assistant-support beta extension. [#31335]
- AI Assistant: separate prompt text from relevant content for extensions. [#31401]
- AI Assistant: do not extend if the AI Assistant block is not registered. [#31350]
- AI Assistant: fix generating prompt when requesting suggestion. [#31387]
- AI Assistant: update block content once AI response is ready. [#31378]
- Customizer: hide the customizer submenu for block based themes. [#31353, #31376]
- Newsletters: silence creation of the default membership product in a newsletter context. [#30940]
- Newsletters: update Paid newsletter panel designs. [#31224]
- Related Posts: add srcset for the thumbnails. [#31432]
- Social Logos: update to include a Nextdoor and a Fediverse logo. [#31404]
- Subscribers: add menu item to Calypso interface. [#31170]
- Tock Block: update the block settings interface. [#31355]

### Improved compatibility
- Tiled Galleries: avoid PHP deprecation notices on sites using PHP 8.2. [#31296]
- WordPress.com Toolbar: avoid PHP warnings with PHP 8.2. [#31438]

### Bug fixes
- Newsletters: remove Newsletter column on products post type. [#31374]
- Tock Block: fix the embed rendering on WordPress.com sites. [#31385]
- WPcom: fix output of static script path on WordPress.com sites. [#31402]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Plans: switch to using the Plans package to detect feature support. [#31213]

## 12.3-a.5 - 2023-06-12
### Enhancements
- AI Assistant: add keyboard shortcuts. [#31264]
- AI Assistant: change icon on AI disclaimer message. [#31320]
- AI Assistant: move caret to end of generated content when accepting. [#31286]
- AI Assistant: show message when content generated. [#31271]
- AI Assistant: tidy some block components. [#31222]
- AI Assistant: tweak content generated message. [#31298]
- AI Assistant: remove shortcuts labels from block area. [#31278]
- Backup: add video section to Backup connect page. [#31260]
- Blocks: add new Tock block to beta blocks. [#31303]
- Blocks: load block stylesheets inline when possible for improved performance. [#31214]

### Improved compatibility
- PHP8 compatibility updates. [#31240, #31242, #31243, #31250]

### Bug fixes
- AI Assistant: block query requests when upgrade required. [#31282]
- AI Assistant: check if the block is in the block editor context before enabling accept title action. [#31255]
- AI Assistant: fix translation feature. [#31300]
- AI Assistant: request completion JWT token as the user, not the blog. [#31262]
- AI Assistant: show Jetpack AI product in the plan products list. [#31291]
- Connection: fix redirecting users who click back button before approving connection to Jetpack Dashboard. [#31212]
- Dashboard: display an external icon next to the link to the Subscribers list. [#31159]
- Memberships: correctly gate posts rendered on pages. [#31254]
- Memberships: fix an issue where Jetpack_Memberships::user_can_view_post would cache the wrong value. [#31249]
- Markdown Block: render single and double quotes as smart quotes. [#31187]
- Newsletters: do not display Newsletter plans in the Premium Content and Recurring Payment blocks. [#31200]
- Newsletters: make the subscribers reach sentence future-tense for scheduled posts. [#31215]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blocks: update documentation. [#31206]
- Jetpack: jsdoc improvements in reducer file. [#31290]

## 12.3-a.3 - 2023-06-08
### Bug fixes
- Memberships: fix potential class not found error. [#31268]

## 12.3-a.1 - 2023-06-06
### Enhancements
- AI Assistant: improve the process of getting post content. [#31211]
- AI Assistant: replace tone button icon for clarity. [#31152]
- Stats: display the links to a post's stats in the Posts list as soon as the user has access to stats. [#31025]

### Bug fixes
- Newsletters: verify the access level should be gated before checking subscriptions. [#30807]
- Newsletters: show paid subscriber reach numbers in the past tense when the post has been already been published. [#30883]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added comments to the LaunchpadSaveModal code for future reference. [#31149]
- Remove Anchor.fm extension. [#31117]
- RNA: update connection module to have an RNA option that updates the design [#31201]
- Updated package dependencies.
- WPcom: add send email preview endpoint. [#31028]

## 12.2.1 - 2023-06-14
### Bug fixes
- Newsletters: fix sidebar panel in WordPress 6.1. [#31386]
- Newsletters: show paid Newsletter subscriber reach numbers in the past tense when the post has already been published. [#30883]

## [12.2] - 2023-06-06
### Major Enhancements
- New AI Assistant block: harness AI power directly from your editor.
- Donations, Paid Content and Payment Buttons blocks are now available with all Jetpack plans. A commission is charged for free plans.
- Social: automatically share your new posts to Mastodon.

### Enhancements
- Author Recommendations: Connected block with backend and added `remove_user_blogs` option. [#30639]
- Blocks: Rename "Premium Content" block to "Paid Content" block. [#30775]
- Contact Form: Improve spam filtering. [#30755]
- Dashboard: Add Jetpack Boost module. [#30877]
- Forms: Improve styling of response emails. [#30088]
- Forms: Introduce Multiple Choice and Single Choice style variations. [#30319]
- Forms: Update pattern modal default view to Grid. [#28906]
- Image CDN: Replace Photon implementation with the image-cdn package. [#30050]
- Maps: Add Mapkit maps. [#29098]
- Modules list: Update to current styles. Visual refresh, if you will. [#30282]
- My Plan: Display the correct plan for Jetpack Security and Backup 2-year plans. [#31013]
- My Plan: Hide the "My Plan" on My Plan page if user has a paid product and a free plan. [#30804]
- My Plan: Properly display plans with no expiration date. [#30519]
- Newsletters: Add misconfiguration warning functionality and improve design. [#30446]
- Newsletters: Add newsletter access level to the post edit page. [#30172]
- Newsletters: Add Post Publish Panel. [#30668]
- Newsletters: Enable on self-hosted environments. [#30952]
- Newsletters: Refactor and update Paid Newsletter user experience. [#30446]
- Publicize: Changed the way we skip a post from being publicized. [#30479]
- Reading Settings: Add a toggle for showing post views in the WordPress.com Reader. [#30800]
- Recommendations: Change CTA on backup recommendation card to inform about first year discount. [#30895]
- Related Posts: Add "Display author" toggle to block. [#30750]
- Related Posts: Add per-block header support. [#30897]
- Related Posts: Reorganize sidebar into layout and metadata. [#31024]
- Related Posts: Update labels for consistency with core. [#30425]
- Social: Add a notice to let users know Instagram is available. [#30777]
- Social: Use `connection_id` as the uninque identifier of the editor elements on the sidebar. [#30492]
- Social Previews: Add Instagram preview. [#30929]
- Social Previews: Add Mastodon post preview. [#30919]
- Starter: Add post-purchase flow to recommendations. [#30680]
- Subscriptions: Make free subscribers confirm email before viewing content. [#31054]
- Theme Tools: Remove jQuery dependency from responsive-videos script. [#30420]
- WordPress.com: Adds a 'Staging' badge to the wp-admin nav menu when the site is a WordPress.com staging site. [#30296]

### Improved compatibility
- ActivityPub: Allow disabling Jetpack's Image CDN in requests made for the ActivityPub plugin. [#30298]
- Bit.ly: Avoid errors when using non-official Bit.ly plugins alongside Jetpack. [#30415]
- Earn: Add "Read me" links to Stripe connection banners in blocks. [#31099]
- Filters: `jetpack_set_available_blocks` and `jetpack_set_available_plugins`, deprecated since Jetpack 7.0, have been removed. [#30875]
- Full-Site Editing: Use modern `wp_is_block_theme` instead of `gutenberg_is_fse_theme`. [#30806]
- General: PHP 8 compatibility updates.
- Internationalization: Add necessary context to the word "Trash" in the Contact Form interface. [#30507]
- Security: Ensure blocks are always fully displayed on your site, even when using a caching plugin. [#30413]
- Sharing / Likes / Related Posts: Do not display them in JSON requests available when using the ActivityPub plugin. [#29452]
- Social: Flag unsupported connections in the editor UI. [#30280]
- WooCommerce: Avoid fatal errors when other plugins make changes to WooCommerce Products or Orders. [#30712]

### Bug fixes
- API: Add a `WP_User` check in `get_author` method. [#30902]
- API: Fix race condition bug in the Plugin update endpoint. [#30770]
- API: Use default values in settings API, when set. [#31123]
- At-a-Glance: Fix styling for Stats banner. [#30403]
- Carousel: Stop auto-scrolling to top when advancing slides. [#30964]
- Dashboard: Use the correct file path for all images in the "My Plan" screen. [#30685]
- Donations Block: Ensure the tab colors are correct in all themes. [#30864]
- Donations Block: Fix crash on currency change. [#30530]
- Donations Block: Make the "Connect" link the primary color. [#30320]
- Forms: Fix Forms hash generation. [#30764]
- Identity Crisis: Fix Jetpack Dashboard for broken connection. [#31183]
- Maps: Fix zoom being reset when changing map marker color. [#30482]
- Newsletters: Return early when possible to prevent spamming the database. [#30355]
- Related Posts: Fix context for use in block editor. [#30682]
- Security: WordPress.com REST API: Ensure that files uploaded via the API are properly validated. [#31072]
- SEO Tools: Suggest a specific SEO description maximum length. [#30890]
- Settings: Add loading indicator when fetching rewind state. [#30702]
- Settings: Fixed the site preview in SEO settings. [#30973]
- Social: Add username to publicize connection test results. [#30987]
- Subscriptions: Change the "Add payments" text to "Set up a paid plan". [#30671]
- Subscriptions: Fix display of number of paid subscribers. [#31141]
- Subscriptions: Do not remove bulk-editing checkboxes from the posts list. [#30747]
- Users: Display "Super Admin" badge in edit user form. [#30496]
- VideoPress: Add tracks to attributes definition. [#30743]
- WAF: Fix IP allow list updates. [#30487]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add initial scaffold for new blogroll block. [#30363]
- Add Offline Mode flag into Site Health debugging info. [#30570]
- Add some documention to `getPaidPlanLink()` [#31027]
- Admin dashboard: Fix typo in file path. [#30401]
- Block Editor: Add current connected user's email address to the data available in the editor. [#30990]
- Blocks: Remove unused files. [#30462]
- Call `Speed_Score` identifying where the request was made from, using the new `$client` argument in the `Speed_Score` class [#31012]
- Delete implementation of `is_wpcom_staging_site()` as we are moving it to trait. [#30418]
- Fixed Social Previews modal styling. [#29803]
- Fixes a bug on WP.com Simple, which is not fully updated to 6.2 yet. [#30485]
- Forms: Use implementation from automattic/jetpack-forms package by default. [#28791]
- Image CDN: Remove unused method used to update images in Open Graph Meta tags. [#30338]
- Optimize `Jetpack_Gutenberg` initialization. [#30875]
- QR Code panel: Remove Jetpack logo. [#30139]
- Story Block: Remove custom spinner styles. [#30494]
- Tweet shortcode: Remove the special treatment for WordPress.com sites. This removes the need for Twitter API access when using this shortcode. [#30291]
- Updated icons from social-link block from @wordpress/block-library. [#29803]
- Updated package dependencies.
- Updating readme for features and new wordings. [#30845]
- Various updates around Twitter functionality changes [#30272]
- wpcom/v3/blogging-prompts endpoint: Add param to force prompt dates to be a specific year [#30255]
- Zendesk chat widget: Remove conditional rendering from component due to it being handled by an api endpoint now. [#29942]

## [12.1] - 2023-05-02
### Enhancements
- Dashboard: added Jetpack Starter bundle post-activation screen and plan header. [#30368]
- Dashboard: add link to renew expired subscription. [#30357]
- Dashboard: Remove a confusing "Click to view" link from the stats call to action screen. [#30343]
- Jetpack Visual Refresh: "At A Glance" Dashboard adjustments. [#30324]

### Improved compatibility
- Security: ensure blocks are always fully displayed on your site, even when using a caching plugin.

### Bug fixes
- Dashboard: fix a link on the stats chart. [#30341]
- Dashboard: improve contrast for the Stats chart tooltip. [#30321]
- Jetpack Social: Render Social Image Generator panel even when its default one is disabled. [#30358]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Connection banner: support existing filter to disable dismisasals. [#30334]
- Dashboard: fix CSS styles for visual refresh project. [#30293]
- Dashboard: hide Akismet 'learn more' link for Atomic sites. [#30326]
- Dashboard: link user to Calypso for atomic sites. [#30322]
- Dashboard: update styles in At A Glance cards. [#30336]
- Minor changes on the Jetpack debugger page content. [#30360]
- Minor CSS updates for visual refresh project. [#30359]

## 12.1-beta - 2023-04-25
### Enhancements
- Block editor: collapse Jetpack feature panels by default. [#30140]
- Dashboard: align Protect information display with Akismet. [#30222]
- Dashboard: improve the general appearance. [#30166]
- Dashboard: redesign the At a Glance page. [#30166]
- Dashboard: visually refresh the Debug page. [#30166]
- Markdown Block: add support for footnotes. [#30149]
- Publicize: improve page metadata by using attached media for the OpenGraph image. [#30162]
- Stats Widget: improve appearance of footer buttons. [#30173]
- Stats Widget: make frame sections balanced with long titles. [#30106]
- Stats Widget: make the new version of the widget available to general audience. [#30174]
- Subscriptions: add counts in the newsletter panel to show the newsletter reach. [#29230]

### Improved compatibility
- General: remove WordPress 6.0 backwards-compatibility code, now that Jetpack requires WordPress 6.1. [#30126]

### Bug fixes
- 3rd-party plugin support code: improve loading performance. [#30060]
- Payment Block: update the visibility setting of inner blocks on click to ensure that the inner block renders. [#30095]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add is_block_theme field to the wp/v2/themes endpoint to indicate it the theme is a block-based theme. [#30144]
- Changelog editorial. [#30133]
- Connection: update the full-screen connection banner to the new design. [#29566]
- Fix firefox not detecting the collapsed state of the sidebar properly. [#30240]
- Make sure the hook receives an array before attempting any process. [#30192]
- Remove rewriting the Site Editor to Calypso's iframed `/site-editor/SITE_SLUG` route. [#30072]
- SEO: update panel name in block editor. [#30138]
- Shows convert to audio CTA based on the value of a filter that defaults to the current sunsetting date. [#30239]

## 12.1-a.7 - 2023-04-17
### Enhancements
- Dashboard: update the links to the Mobile apps to allow opening links in the appropriate app store right away. [#30063]
- Forms: Update Forms child blocks to allow any transformation between the blocks. [#29978]

### Improved compatibility
- General: Jetpack now requires WordPress version 6.1. [#30120]

### Bug fixes
- Button Block: ensure no borders are added by default browser styles. [#24646]
- Forms: Fix Forms styles when inside Cover blocks. [#30075]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AI: added an experimental AI chat block. [#30077]
- Blocks: update block cli structure to only use strings in descriptions. [#30079]
- Dashboard: header and navigation visual refresh. [#29980]
- In `Jetpack::configure()`, only check `is_connection_ready()` once. [#30068]
- Jetpack_debugger_enqueue_site_health_scripts(): Only load full-sync Module on site-health.php. [#30070]
- Move i18n of module tags closer to the output. [#30067]
- My Jetpack: add missing TOS in Jetpack interstitial. [#29683]
- Only shows convert to audio cta after publishing a post in blogs that are connected to Anchor.fm. [#30084]
- Site Settings API: Fixed updating `subscription_options` for non-standard cases. [#30026]
- Switches `is_wpcom_staging_site()` to our custom function instead of a blog sticker. [#30093]
- Update Jetpack code to use WPCOM trait for handling production-staging relation. [#29981]

## 12.1-a.5 - 2023-04-10
### Enhancements
- Search: implemented a "tabbed" variation for static filters, adding tabs on top of the results for each filter group. [#29811]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adds Odyssey Widget behind odyssey_widget=1 for WP Dashboard [#29929]

## 12.1-a.3 - 2023-04-05
### Bug fixes
- Assets: avoid fatal errors with plugins that use outdated Jetpack package versions. [#29947]

## 12.1-a.1 - 2023-04-04
### Enhancements
- Dashboard: use the latest version of the Jetpack logo. [#29418]
- Newsletters: display the correct locked content text for newsletters when Stripe is disconnected. [#29880]
- Newsletters: display the correct locked content text for paid newsletters. [#29860]

### Bug fixes
- Dashboard: improve upgrade description for users with Akismet already installed and active. [#29827]
- Newsletters: properly gate the feature based on the configuration of the site. [#29860]
- Cookie Consent Block: return fresh HTML when the user revists after accepting cookies. [#29831]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Page: simplify Akismet logic to fix display issue. [#29866]
- Akismet: use product interstitial for upgrades [#29598]
- Fix an issue where Subscribe block on homepage would return as paid if the first blog post was a paid blog (because it is looping) [#29860]
- Fix fatal error with Token_Subscription_Service [#29885]
- Stats: remove deprecated Stats functions. [#29780]
- Updated package dependencies. [#29565, #29854, #29856, #29857]

## [12.0] - 2023-04-04
### Enhancements
- Forms: display carriage returns in user response text to properly display multiline text. [#29698]
- Protect: remove account connection requirement to use the brute force protection feature. [#28401]
- Protect: share IP allow list between the Jetpack Firewall and Brute Force Protection modules. [#28401]
- Stats: update visuals for the wp-admin dashboard Stats widget. [#29600]
- Subscriptions: make the Subscribe Block available, even when the Subscriptions module is off, so Subscriptions can be easily enabled. [#29044]

### Improved compatibility
- Blocks: avoid conflicts with Better Click To Tweet plugin. [#29681]
- Image CDN: do not process Flickr-hosted images with Jetpack's Image CDN. [#29649]
- SEO Tools: add message to settings screen when The SEO Framework plugin is active. [#29728]
- WordPress 6.2 compatibility: ensure that the block editor's External Media functionality and Jetpack's Twitter features in the block editor stays compatible with the upcoming version of WordPress. [#29542]

### Bug fixes
- Dashboard: avoid errors in the Recommendations dashboard. [#29798]
- Forms: fix a PHP warning on Feedback->Response Forms when looking at old responses. [#29699]
- Stats Widget: Fix incorrect invocation of module-restricted functions [#29783]
- Subscriptions: ensure the block's settings are displayed properly, even when using a block theme. [#29631]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add Golden Ticket plan support for the My Plan page. [#29673]
- Amended the to-test.md file for non-a11n testers. [#29814]
- Blaze: add can_blaze property to application API for enhanced admin user exprience. [#29614]
- Editor: add a promotional banner into a pre-publication block. [#29641]
- Forms: add a check for array on $attributes before trying to set an item on it. [#29557]
- Forms: add all source post IDs on forms/responses endpoint. [#29428]
- Forms: add search input and styles. [#29397]
- Forms: change "message sent" tracking from Tracks to bump stat. [#29383]
- Forms: change default entries per page on responses inbox. [#29406]
- Forms: json_encode form responses instead of using print_r. [#29664]
- Forms: use Contact_Form_Plugin::init instead of requiring the old module file. [#29648]
- General: do not load the Yoast banner. [#29725]
- General: remove a deprecated Core function in favor of direct WP Query. [#29460]
- Launchpad: update modal content for newsletter flow. [#29484]
- Masterbar: remove Upgrades and Inbox menus for staging sites [#29355]
- Protect: move the brute force protection logic into the WAF package. [#28401]
- Protect: move the brute force protection transient cleanup and shared functions to dedicated namespaced classes. [#28401]
- Protect: update documentation for filter. [#29731]
- Redirect: refactor redirect URL to use a dynamic path variable. [#29422]
- SEO: add Yoast promo in SEO settings banner. [#29643]
- Social: add a toggle to enable image generator and choose a default template. [#29722]
- Social: enable Social Image Generator by default when it is available. [#29742]
- Stats: change Calypso Stats to Odyssey Stats. [#29679]
- Stats: consolidate stats widget code and improve form submission handling. [#29524]
- Updated composer.lock. [#29762]
- Updated the changelog and readme.txt [#29784]
- VideoPress: enable the video frame poster extension for all site plans. [#29692]
- VideoPress: register the v6-video-frame-poster beta extension. [#29678]
- WordPress.com Toolbar: gate Site Logs menu item behind constant [#29606]

## 12.0-a.7 - 2023-03-20
### Enhancements
- Blocks: the cookie consent block is now available to general audience. [#29462]
- Blocks: the VideoPress block is now available to general audience. [#29459]
- Blocks: the writing prompts block is now available to general audience. [#29433]
- Notifications: remove all library dependencies for improved performance and lower footprint. [#29510]
- Paid newsletter block: improve logic for showing the UI based on site configuration. [#29262]

### Improved compatibility
- Blocks: ensure the Pinterest block does not trigger errors when using WordPress 6.2. [#29505]
- Connection: improve the connection flow that happens after plugin activation. [#29526]

### Bug fixes
- Blocks: avoid warnings in the block editor because of invalid categories for some blocks. [#29513]
- Blocks: fix the VideoPress preload behavior when "none" is chosen. [#29563]
- Forms: avoid PHP notices when using a form with a dropdown field. [#29512]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adds the `is_wpcom_staging_site` attribute in a few more contexts. [#29453]
- Blocks: update deprecated block editor selector. [#29420]
- Blocks: update deprecated component prop. [#29463]
- Firewall: add updateWafSettings method. [#29299]
- Jetpack Forms: add tracking of Google Sheets exports. [#29225]
- Paid newsletters: add the launchpad source to memberships status endpoint. [#29468]
- Send individual plugin upgrade buttons to My Jetpack insterstitial [#29138]
- Sites API: add was_ecommerce_trial flag to data returned for site details. [#29423]
- Small change to unreleased block. [#29501]
- Stats Widget: minor cleanup of Akismet section. [#29347]
- Updated package dependencies. [#29471]

## 12.0-a.5 - 2023-03-15
### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Changelog edits. [#29445]
- Updated package dependencies.

## 12.0-a.3 - 2023-03-13
### Enhancements
- Newsletter: improve UI around newsletter visibility and add a help link in the post editor sidebar. [#29042]
- Forms: redesign the Multiple Choice and Single Choice fields [#29290]

### Improved compatibility
- General: indicate full compatibility with the latest version of WordPress, 6.2. [#29341]

### Bug fixes
- Blogging Prompts: avoid PHP notices with non-existing REST query paarameters. [#29393]
- Subscribe Block: don't show "Include social followers in count" when "Show subscribers count" is off, or Publicize is disabled. [#28944]
- Slideshow Block: make slideshow block's play and pause icons visible. [#29330]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Stats: Add image to upgrade nudge in new stats view [#29273]
- Dashboard: post-purchase recommendations for customizing search now points to the search customizer instead of Jetpack Cloud [#29375]
- Add additonal valid parameter to membership status endpoint for paid newsletters [#29351]
- AI block: Use chatGPT API endpoint [#29332]
- Added tracking of Jetpack Forms exports to CSV files. [#29102]
- Adding better error handling to Writing Prompt block [#29348]
- Better handling for loading state and empty results [#29387]
- Fix writing prompt post meta not saving when post immediately published [#29349]
- Move action bar components out of inbox [#29360]
- Move BulkActionsMenu component inside Inbox, too tailored to be reused [#29386]
- Readme fixup. [#29364]
- Updated package dependencies. [#29434]
- Writing Prompt block: prevent multiple requests when fetching prompt or tags [#29373]

## 12.0-a.1 - 2023-03-08
### Enhancements
- Admin: fix submenu positioning in admin menu. [#28355]
- Blocks (beta): add a new beta Cookie Consent block to display a GDPR-compliant cookie consent widget on your site for your visitors. [#29197]
- SSO: add message to logout notice when SSO is enabled that gives a heads up to also log out of WordPress.com if they are on a shared computer. [#29235]
- Stats: updates the layout of the loading and some sections on the Stats page. [#29221]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Allow getting posts by ids in GET /posts response using include array [#29149]
- Blocks: register VideoPress video block based on the filtered extensions [#29207]
- Forms: move search into state, fix double fetch on search and paging [#29336]
- Forms: add form responses app and state into package [#29007]
- Pre-escape the ampersand in the default content of the cookie consent block [#29251]
- Adds basic ui to beta blogging-prompt block [#29189]
- Jetpack Forms: Added week/monthly props to sent message tracking [#28999]
- media summary: write to memo when no images found [#29326]
- Paid newsletters access panel would disappear on posts that have been previously published. This fixes the issue. [#29247]
- Removes unused conversation and dialogue blocks that never left beta [#29210]
- Sharing: remove unused variable [#29275]
- Shortcodes: removed jQuery dependency from Crowdsignal shortcodes [#29307]
- Temp disable Gutenberg subscribe block test until #29113 is fixed [#29280]
- Updated package dependencies. [#29216]
- VideoPress: pick and convert core/video VideoPress instances also from inner blocks [#29339]
- Writing prompts: marks prompt as answered when using a writing prompt block [#29214]

## 11.9.1 - 2023-03-14
### Bug fixes
- Forms: fix fatal error on sites using old AMP versions [#29444]
- Forms: fix issue with exported form data column and fields being incorrect [#29448]
- Sharing: ensure the sharing icons can appear when using a CDN to serve static assets on your site. [#29441]

## [11.9] - 2023-03-07
### Enhancements
- Assistant: add new card to highlight VaultPress Backup. [#28741]
- Form block: add form field style synchronization for input fields. [#28988]
- Related Posts: add support for font family in Related Posts block. [#29097]
- Sharing: add Mastodon sharing button. [#28694]
- Stats: show new Jetpack Stats dashboard design by default.

### Improved compatibility
- Sharing: add spacebar as an option to open the "More" button overlay. [#29232]
- VideoPress: add support for the `preload` or `preloadcontent` attribute to the VideoPress shortcode. [#28865]

### Bug fixes
- Connection: revise Jetpack connection agreement text to comply with our User Agreement. [#28403]
- Custom CSS: ensure the link to enable Custom CSS works in all languages. [#29202]
- Sharing: fix broken Tumblr button inside "More" button overlay. [#29231]
- Sharing: fix a JS error and adjust margin on Pinterest official button. [#29279]
- Form block: increase form fields padding based on user-defined border-radius. [#28820]
- Form block: improve multiple choice field styles for the Twenty Twenty theme. [#29325]
- Form block: move field width settings, and remove placeholder field from multiple and single choice fields. [#29292]
- Form block: remove body font normalization in contact-form module and package. [#29166]
- Form block: set defaults for Jetpack Forms CSS variables. [#29236]
- Form block: update form-styles script to run in the context of the Form block. [#29178]
- Presentation shortcode: always add presentation container. [#29073]
- Recommendations: avoid applying coupon codes from the Assistant on products with trial prices. [#29139]
- Sharing buttons: fix display issues when choosing the icon-only option. [#29090]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Page: update link in Jetpack App card to include external link icon. [#29048]
- Admin Page: use external icons for external links in support card. [#29050]
- API: add wpcom/v2/form-responses endpoint, mapped from .com [#29043]
- API: fix a bug in list user endpoint when include_viewers is true. [#29068]
- Blocks: update scaffolding. [#29201]
- Social: add groundwork for Social Image Generator. [#28737]
- Social: show Jetpack Social Advanced products under My Plan. [#29276]
- Stats: moved new stats toggle logic to stats-admin. [#29064]
- Tests: adapted the Sync test to WordPress Core changes in post deletion mechanics. [#29154]
- Updated package dependencies. [#29117]
- VideoPress: log event when converting video block to the new VideoPress video block. [#29071]
- VideoPress: tidy registering VideoPress video block. [#29084]
- Widget Visibility: switch to shared Analytics implementation. [#29181]
- WPcom: add `is_wpcom_staging_site`, `wpcom_production_blog_id`, and `wpcom_staging_blog_ids` attributes to the site object. [#29192]
- WPcom: add wpcom/v3/blogging-prompts endpoint to support the upcoming writing prompts block. [#29182]
- WPcom: consolidate selector logic in the launchpad save modal. [#29134]
- WPcom: make sure the email field in the subscribe block is required. [#28995]
- WPcom: prevent launchpad modal from rendering on top of the first post published modal. [#28989]

## 11.9-a.5 - 2023-02-20
### Enhancements
- Import: add new `automattic/jetpack-import` package. [#28824]
- Jetpack: improve design of MediaButton component. [#29027]
- Sharing: update look and feel of sharing buttons when in "official" mode. [#28961]

### Improved compatibility
- Stats: adjust margin for WordPress.com stats link in Jetpack dashboard. [#28976]
- VideoPress: extend media button for VideoPress video block. [#29032]
- VideoPress: restore v5/v6 transform for all platforms. [#28986]

### Bug fixes
- Form block: update form-styles script to prevent blurred forms on slow loading pages. [#28973]
- Story block: remove dependency on wp-components from the frontend code. [#28743]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- General: use external link icons for external links. [#28922]
- Remove `ci.targets` from package.json. Better scoping of e2e tests. [#28913]
- Writing Prompts (beta): adds initial scaffolding for block. [#29013]
- WPcom: adjust paid-newsletters UI, add regression tests. [#28690, #28966]
- WPcom: adjust prompt for AI paragraph block. [#28565]

## 11.9-a.3 - 2023-02-15
### Enhancements
- Site editor: display location-aware snackbar in edit mode. [#28810]
- Stats: adds filter to hide stats widget based on user capability. [#28833]
- Stats: added a notice with a link to a survey when the new stats interface is disabled. [#28823]
- Subscriptions: updated submit messages text for subscriptions. [#26593]
- Social: visual update to social buttons. [#28874]

### Improved compatibility
- Social: update icon font to remove support for older browsers (IE11-). [#28849]
- Themes: ensure redesigned sharing buttons look good in default themes (Twenty Nineteen, Twenty Sixteen). [#28876]

### Bug fixes
- Forms block: add filter to prevent contact-form-styles script from being concatenated. [#28905]
- Forms block: add new method to parse the form fields, fallback to old method. [#28815]
- Forms block: prevent blur effect on AMP pages. [#28926]
- Subscriptions: fix premium content block where it would only allow access to site subscribers. [#28912]
- Subscriptions: fix subscribe-block button to behave the same as in the fronted. [#28925]
- Widgets: fix GoodReads custom widget not finding the target HTML element and appending another after its script tag. [#28946]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin: make the links under the Recommendation section more apparent. [#28950]
- Jetpack: convert v6 to v5 in case it is not registered. [#28949]
- Map block: reimplemented the frontend in vanilla JS. [#28782]
- Membership: user_can_view_post: Memoize results [#28878]
- Move dialogue and conversation editor extensions back to beta, as they were not released to wordpress.com users [#28842]
- Remove `jetpack_require_lib` and `jetpack_require_lib_dir`, which has been issuing deprecation warnings since 11.6. [#28866]
- Sharing: update Social Logos with new logos (Google, Link, Mastodon, Medium, Patreon, Tiktok, WooCommerce) [#28849]
- Stats: make the Stats dashboard widget link to Odyssey stats if enabled. [#28855]
- Stats: added new stats options to store the timestamp when Odyssey is enabled and disabled [#28794]
- Subscriptions: fix a bug where comments would be open under pages [#28894]
- Update to React 18. [#28710]

## 11.8.4 - 2023-02-15
### Bug fixes
- Blaze: prevent error on frontend-loaded Gutenberg, and bail early if Jetpack is not connected. [#28955]
- WAF: fix PHP fatal when the jetpack-waf directory has been deleted from the wp-content folder. [#28760]

## 11.9-a.1 - 2023-02-08
### Enhancements
- Contact form: add a blur effect while the form is loading the styles. [#28212]
- Form block: add two new style variations. [#28212]
- Contact form: reorder export columns in 3 groups: response meta, response field values, and response extra. [#28678]
- VideoPress: add transform control from video block to videopress/video block. [#28691]

### Improved compatibility
- Donations block: remove dependencies on lodash and @wordpress/keycodes [#28667]
- Podcast player block: remove dependency on wp-components from the frontend code [#28740]
- Slideshow block: remove dependency on Lodash [#28665]
- Subscriptions: update subscribe block description. [#28742]

### Bug fixes
- Subscriptions: fix rendering of subscriber email on WPcom. [#28761]
- Custom CSS: scope Additional CSS submenus to site with a connected owner. [#28757]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin: add New badge for Odyssey Stats toggle. [#28662]
- WPcom: AI Block display backend user error. [#28617]
- API: added a new `site_source_slug` option to help resuming on copy site feature. [#28768]
- API: Fix PHP warning [#28750] [#28806]
- Contact form: put legacy contact-form blocks registration behind a flag. [#28630]
- Forms block: add "watch" entries for both composer and package .json files. [#28704]
- Forms block: add tooling for building the Jetpack Forms Dashboard. [#28689]
- Build: Check blocks' view scripts for unexpected dependencies. [#28626]
- General: update wrong return types. [#28744]
- Masterbar: Fix PHP warning [#28799]
- Protect: update wording in error message. [#28554]
- Social Logos: update dependency [#28685]
- Subscriptions: update paywall placeholder design for Subscriptions. [#28813]
- Update composer lockfile. [#28733]
- Updated package dependencies. [#28682]
- WordPress.com REST API: fix notice. [#28745]

## [11.8] - 2023-02-07
### Enhancements
- Form block: add styling of input fields. [#27837]

### Improved compatibility
- General: migrated to new Web Fonts API from Gutenberg. [#28054]
- Revue block: add a direct link to the WordPress.com subscriber import page. [#28538]

### Bug fixes
- Backup: fix Backup submenu item not visible when the site has a VaultPress Backup plan but the VaultPress Backup plugin is not active. [#28650]
- Dashboard: do not register the VaultPress and Scan submenu items without having Backups/Scan state. [#28711]
- Slideshow: fix slideshow loading excessive dependencies on every page view. [#28562]
- Twitter Timeline shortcode: remove jQuery dependency for non-admin pages, and add it for admin pages. [#28643]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Contact Form: fix a PHP warning. [#28640]
- Dashboard: remove border around counts for anti-spam/protect. [#28746]
- JSON API: fix the response format for '/sites/$site/dropdown-pages/', the endpoint is not used in production yet. [#28586]
- Masterbar: avoid PHP fatal on WoA sites due to a bad filter return. [#28622]
- Reading settings: add 'Reading' link to the menu in Calypso for self-hosted Jetpack sites. [#28616]
- Shortcodes: fix a PHP warning. [#28644]
- Subscriptions: fix warnings from the global reading of '$post'. [#28639]
- Tools: remove Webpack config for no-longer-used `build-color-schemes-wpcom` script. [#28601]
- Widgets: make sure array is passed to 'sidebars_widgets'. [#28624]

## 11.8-a.13 - 2023-01-27
### Bug fixes
- Subscriptions: add a null check to a $post reference. [#28621]

## 11.8-a.11 - 2023-01-26
### Enhancements
- Form block: update form block variation icons. [#28428]
- WAF: various updates to the WAF package. [#27726]

### Improved compatibility
- Use `flex-start` instead of `start` for better browser compatibility. [#28530]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Menu: route to new Reading Settings page (internal ATM - behind a feature flag). [#28430]
- Common Mappings: add a mapping for `options-reading.php` based on a `calypso_use_modernized_reading_settings` feature flag. [#28549]
- E2E tests: update encryption. [#28537]
- WPcom: add support for all Launchpad flows for the on save post editor modal. [#28555]
- WPcom: make available Jetpack AI to WPcom Simple and Atomic users. [#28552]
- WPcom: various updates for the Jetpack AI blocks (beta). [#28583, #28483, #28604, #28487]

## 11.8-a.9 - 2023-01-23
### Enhancements
- Contact Form: improve file naming when exporting form responses. [#28413]
- Contact Form: update column names when exporting Contact Form responses to CSV for clarity. [#28425]
- VideoPress: show VideoPress block availability based on site plan. [#28391]

### Improved compatibility
- Use `wp_theme_has_theme_json` instead of `WP_Theme_JSON_Resolver::theme_has_support` when available for WordPress 6.2 compat. [#28434]
- VideoPress: do not add block transform to v6 when video is not a VideoPress video. [#28477]

### Bug fixes
- Dashboard: fix the price display and description for products with intro offers for the first month. [#28424]
- Dashboard: show Boost in My Plans dashboard when added to a site. [#28336]
- Infinite Scroll: fix an AMP related bug. [#28466]
- Related Posts: fix Related Posts options saving. [#28435]
- Sharing: do not include the sharing buttons in REST API responses. [#28412]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add a new endpoint 'template-loader' to resolve the correct template by its type. [#28158]
- Blocks: sunset existing methods in favor of new `JETPACK_BLOCKS_VARIATION` constant for bundling. [#28390]
- Blocks: move away from deprecated methods in multiple blocks. [#28415]
- Carousel: verify array type to avoid PHP warnings. [#28388]
- General: cleanup PHP deprecated error notices from logs. [#28508]
- General: cleanup JavaScript eslint issues. [#28441]
- General: remove handling for an error code that no longer exists. [#28436]
- Jetpack: add dependency 'automattic/jetpack-forms'. [#28416]
- SAL: remove SAL user error writing. [#28442]
- Settings API: allow to unassign 'page_for_posts' and 'page_on_front' options. [#28379]
- Status: start using utilities from Status package to detect whether a site is private or "coming-soon" (unlaunched). [#28328]
- VideoPress: add test for generated embed code. [#28358]
- Widgets: add missing Jetpack config external for widgets visibility. [#28402]
- WPcom: add an 'include_viewer' parameter to the '/sites/$site_id/users' endpoint. [#28317]
- WPcom: add 'default_option_subscription_options' filter for Reading Settings. [#28320]
- WPcom: introduce Paid Newsletter functionality. [#28170]
- WPcom: remove placeholder writing prompt and setting. [#28387]
- WPcom: various changes for AI Image block (beta). [#28380, #28351, #28488]

## 11.8-a.7 - 2023-01-17
### Changed
- Updated package dependencies.

## 11.8-a.5 - 2023-01-16
### Improved compatibility
- Blaze: update logic for showing the Advertising menu on Jetpack sites. [#28088]
- Connection: add support for 'connection_disabled' error code. [#28334]

### Bug fixes
- VideoPress: fix the fullscreen control when using VideoPress shortcodes. [#28342]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin: make URL acceptance more liberal in admin menus. [#28301]
- Docs: mention `jetpack_blocks_variation` filter in Beta Extensions doc. [#28382]
- E2E tests: add test for Subscribe block. [#28289]
- JSON Endpoint: introduce new '/sites/%s/dropdown-pages/' endpoint. [#28132]
- Masterbar: update Blaze conditions to rely on the existing method from the package. [#28340]
- Site Settings API: expose Jetpack's related posts 'show_date' and 'show_context' options. [#28305]
- Tests: add user stories for Earn features for ease of testing. [#28283]
- Updated package dependencies.
- WPcom: add groundwork for AI Image block (beta). [#28339, #28338, #28321]

## 11.8-a.3 - 2023-01-12
### Bug fixes
- Reverts PR #27958 as it conflicts with the way WooCommerce updates submenus. [#28312]

## 11.8-a.1 - 2023-01-11
### Enhancements
- Contact form: UI improvements for the dropdown field. [#28010]
- Form block: add relevant keywords to the 'Newsletter Sign-up' block variation. [#28204]
- Widgets: add Mastodon to Social Icons Widget and Social Menu. [#28175]

### Improved compatibility
- oEmbeds: add new URL scheme for iCloud Keynote embeds. [#28067]

### Bug fixes
- Modules: allow for deactivating multiple plugins when activating a module. [#28181]
- Widgets: avoid errors with the Top Posts Widget when activating Offline mode on a site. [#28169]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add subscription_options to the site settings endpoint. [#28036]
- Blaze: remove extension from extension list. [#28174]
- Calendar library: various bug fixes. [#28274]
- General: switch to shared method for getting a WordPress.com blog ID. [#28208]
- Add groundwork for AI-powered blocks for WordPress.com customers. [#28043]
- VideoPress: do not register video chapters block. [#28206]
- Publicize: prepare for validation of videos. [#27840]
- Remove Jetpack Blocks section on At a Glance page. [#28153]
- Site Settings API: expose `page_for_posts` option. [#28096]
- Social Menu Theme Tool: allow specifying a regex instead of a simple host name for services that have logos. [#28172]
- Updated package dependencies.
- Update Playwright version. [#28094]
- WoA: disabled Odyssey Stats for Atomic sites. [#28180]

## 11.7.1 - 2023-01-16
### Bug fixes
- VideoPress: fix the fullscreen control when using VideoPress shortcodes. [#28342]

## [11.7] - 2023-01-10
### Enhancements
- Contact form: update the description on the response data export modal under CSV section, on the Feedback page. [#28214]
- Contact form: add a polling function to ensure a successful Google Drive connection, resulting in a usable 'Export' button on the Feedback page. [#28177]
- Stats: make the toggle for enabling Odyssey Stats visible for all users. [#28105]
- VideoPress: fix cover attribute on player and add muted attribute on video shortcode. [#28083]

### Bug fixes
- Form block: fix extra colon for form fields without label. [#28230]
- Dashboard: fix icon allignment on at a glance page. [#28222]
- Contact form: fix redirect for "Connect Google Drive" export modal's link on the Feedback page, leading directly to the site's marketing/connections page. [#28147]
- Contact form: use separate nonce names for export options to ensure modal buttons work as expected.[#28152]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Calendar Library: cosmetic changes and functional cleanup
- Tonesque: cosmetic changes and functional cleanup
- Updating testing instructions for 11.7 [#28098]

## 11.7-a.11 - 2022-12-29
### Bug fixes
- Premium subscriptions / paid newsletters: Reverting previously merged changes which caused fatal errors in production. [#28102]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Updating changelog entries for the Jetpack plugin [#28089]

## 11.7-a.9 - 2022-12-27
### Major Enhancements
- Blocks: add launchpad on save modal. [#27976]
- Revue block: remove functionality due to Revue shutting down, add placeholder messaging instead. [#27961]

### Enhancements
- Contact form: move responses export to a modal triggered by a single "Export" button. [#27821]
- Dashboard: use minimized CSS for the stats widget. [#27788]
- Global Styles: add new fonts for better i18n. [#27854]
- Form block: adjust Form placeholder icon and link colors for better consistency. [#28044]
- Form block: update Form child blocks icons. [#28047]
- Slideshow block: reduce bullet size and change the CSS justify-content to flex-start. [#28002]
- Slideshow block: replace pencil icon with edit text. [#28004]
- Subscription / Premium Content block: restrict posts to either paid subscribers or email subscribers (available with a Beta filter only), and add option for subscribers to pay while subscribing via the Subscription block, if the site owner creates one or more "newsletter" paid plans. [#26417]
- VideoPress: do not convert core/embed to videopress/video on-the-fly (WordPress.com sites). [#27942]

### Improved compatibility
- VideoPress: make sure the Videopress shortcode is not registered if standalone VideoPress plugin already registered it. [#27842]

### Bug fixes
- Form block: adjust Form placeholder footer links style to prevent theme clashes. [#28008]
- Internationalization: fix context for translated product name. [#28035]
- Payment block: fix the upgrade nudge for Payment blocks in the Site Editor on WordPress.com sites. [#27909]
- Premium Content block: fix bug in JWT library encode() method. [#26417]
- Shortcodes: update the Mixcloud oEmbed API Endpoint to the new version. [#28061]
- Subscription block: ensure custom button spacing is correct when the button is on its own line. [#28057]
- Writing Prompts: do not display within mobile app. [#28023]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blaze: changing Promote Post package reference to new name: Blaze. [#28073]
- Blaze: move out of the plugin, and into a package. [#28062]
- Blaze: update the look of the Blaze button on the post-publish button. [#27960]
- Blocks: switch to using the new, shared and extracted version of Tracks. [#27940]
- Gift subscription: update wpcom_gifting_subscription default value based on plan expiration. [#27987]
- Reading Settings API: expose `show_on_front` and `page_on_front` options. [#28042]
- Scripts: support git merge strategy for changelog. [#27881]
- Updating changelog entries. [#28006]
- WAF: move WoA checks for the WAF to the WAF package. [#27939]

## 11.7-a.7 - 2022-12-19
### Enhancements
- Assistant: update Akismet and Backup names. [#27844]
- Block editor: add a new panel that gives the ability to promote posts after publishing them. [#27928]
- Dashboard: hide agencies module on Jetpack dashboard if site is WoA. [#27966]
- Dashboard: update Backup, Anti-spam, and VideoPress logos. [#27847]
- Form block: allow the required field text to be changed. [#27913]
- Form block: update the default labels logic to allow fields without any label. [#27628]
- Form block: update block placeholder styles and update form fields styles to comply with WYSIWYG. [#27855, #27967]
- Google fonts: add new fonts to Global Style options. [#27441]
- Slideshow block: implement pagination styles when a gallery has more than five images. [#27936]
- Slideshow block: update block description. [#27899]
- Writing prompts: add context to blogging prompt placeholder. [#27895]

### Improved compatibility
- Launchpad: Sync Launchpad-related options: `launchpad_screen` and `launchpad_checklist_tasks_statuses`. [#27843]
- Styling: Replaced custom maybe_inline_style() with wp_maybe_inline_styles() which is available in WP core since 5.8.0. [#27965, #27983]
- Writing prompts: hide placeholder prompts by default. [#27919]

### Bug fixes
- Dashboard: add translation context to Security product name. [#27920]
- Form block: fix email formatting for contact form submissions. [#27929]
- General: Fix deprecation warnings when running with PHP 8.2. [#27968]
- Hovercards: fix minor Hovercards & AMP compatibility bug [#27828]
- Subscription block: fix PHP Warning. [#27884]
- WAF: fix the initialization of the firewall. [#27846]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin page: avoid blank connection screen. [#28001]
- Blocks: add missing Jetpack config external, and enqueue connection data in post editor, to be used by blocks. [#27978, #27937]
- Contact form: add export to Google Drive feature on form responses table. [#27690]
- E2E tests: add a new tests for Form block. [#27933]
- Extensions: use isCurrentUserConnected from package instead of from internally shared function. [#27924]
- Options: Update featured_image_email_enabled option name to wpcom_featured_image_in_email. [#27955]
- Options: Added new site option of 'wpcom-subscription-emails-use-excerpt'. [#27908]
- PayPal block: improve stability of Pay with Paypal test. [#27951]
- Slideshow block: change the labels for Image Size and Transition Effect options. [#27898]
- Slideshow block: change the arrow's style to match the gallery current style. [#27907]
- Stats: fix stats chart in masterbar when new experience is turned on. [#27825]
- Stats Admin: update dependencies. [#27948]
- Tools: remove dead static-site-generator-webpack-plugin dep, copy a cleaned-up version into the repo. [#27889]
- Updated package dependencies. [#27874, #27887, #27916]
- Updating changelog entries. [#27886, #28000]

## 11.7-a.5 - 2022-12-19
### Enhancements
- Assistant: update Akismet and Backup names. [#27844]
- Block editor: add a new panel that gives the ability to promote posts after publishing them. [#27928]
- Dashboard: activate license key dropdown selector in the main Jetpack dashboard licenses activation page. [#27974]
- Dashboard: hide agencies module on Jetpack dashboard if site is WoA. [#27966]
- Dashboard: update Backup, Anti-spam, and VideoPress logos. [#27847]
- Form block: allow the required field text to be changed. [#27913]
- Form block: update the default labels logic to allow fields without any label. [#27628]
- Form block: update block placeholder styles and update form fields styles to comply with WYSIWYG. [#27855, #27967]
- Google fonts: add new fonts to Global Style options. [#27441]
- Slideshow block: implement pagination styles when a gallery has more than five images. [#27936]
- Slideshow block: update block description. [#27899]
- Writing prompts: add context to blogging prompt placeholder. [#27895]

### Improved compatibility
- Launchpad: Sync Launchpad-related options: `launchpad_screen` and `launchpad_checklist_tasks_statuses`. [#27843]
- Styling: Replaced custom maybe_inline_style() with wp_maybe_inline_styles() which is available in WP core since 5.8.0. [#27965, #27983]
- Writing prompts: hide placeholder prompts by default. [#27919]

### Bug fixes
- Dashboard: add translation context to Security product name. [#27920]
- Form block: fix email formatting for contact form submissions. [#27929]
- General: Fix deprecation warnings when running with PHP 8.2. [#27968]
- Hovercards: fix minor Hovercards & AMP compatibility bug [#27828]
- Subscription block: fix PHP Warning. [#27884]
- WAF: fix the initialization of the firewall. [#27846]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blocks: add missing Jetpack config external, and enqueue connection data in post editor, to be used by blocks. [#27978, #27937]
- Contact form: add export to Google Drive feature on form responses table. [#27690]
- E2E tests: add a new tests for Form block. [#27933]
- Extensions: use isCurrentUserConnected from package instead of from internally shared function. [#27924]
- Options: Update featured_image_email_enabled option name to wpcom_featured_image_in_email. [#27955]
- Options: Added new site option of 'wpcom-subscription-emails-use-excerpt'. [#27908]
- PayPal block: improve stability of Pay with Paypal test. [#27951]
- Slideshow block: change the labels for Image Size and Transition Effect options. [#27898]
- Slideshow block: change the arrow's style to match the gallery current style. [#27907]
- Stats: fix stats chart in masterbar when new experience is turned on. [#27825]
- Stats Admin: update dependencies. [#27948]
- Tools: remove dead static-site-generator-webpack-plugin dep, copy a cleaned-up version into the repo. [#27889]
- Updated package dependencies. [#27874, #27887, #27916]
- Updating changelog entries. [#27886]

## 11.7-a.3 - 2022-12-12
### Enhancements
- Form block: update Form blocks descriptions. [#27819]
- Form block: simplify Form block sidebar to make the UI easier to use. [#27820]
- Subscriptions block: change the label "email subscribers" to "subscribers" in the pre/post publish panel, as it also includes followers. [#27879]
- Writing prompts: add filter for whether prompts are enabled or not [#27778]

### Bug fixes
- Admin Page: avoid querying for WAF settings when the feature is not active. [#27777]
- VideoPress block: fix video player issue in some VideoMaker theme patterns. [#27859]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Backport changelog and readme. [#27776]
- Google fonts: Update composer with latest version of google-fonts-provider package. [#27719]
- Stats: use config package to init stats admin. [#27565]
- Updating changelog entries. [#27774]
- VideoPress block: convert on-the-fly video block instances on WordPress.com. [#27831]
- VideoPress block: convert core/embed block, videopress variation, to VideoPress video block, on the fly. Only relevant for WordPress.com sites. [#27857]
- VideoPress block: remove video block transform to/from videopress/video for WordPress.com sites. [#27834]

## 11.7-a.1 - 2022-12-06
### Enhancements
- Form block: change form placeholder background color to prevent styling issues on colored backgrounds. [#27629]
- Form block: move contact-form/salesforce-lead-form out of beta blocks and into production. Add beta badge on settings. [#27613]
- Subscription block: add a checkbox to include/exclude social followers. [#27443]
- Writing prompts: add a writing setting to disable showing prompts when starting a new post. [#27746]

### Improved compatibility
- Site Editor: dashboard link points to wordpress.com. [#27601]

### Bug fixes
- Form block: add line breaks back to plain text email submissions. [#27723]
- Form block: fix patterns modal scrollbar behavior. [#27692]
- Form block: fix contact form view responses URL. [#27707]
- Form block: update form patterns modal filter query. [#27703]
- WAF: fix WPA click tracking in Agencies card. [#27503]
- WAF: fix Jetpack Settings WAF module plan check. [#27600]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- PHPCS: decode single-quote HTML entities in various places, and use a Unicode Replacement Character rather than empty string for invalid characters. [#27753]
- Remove references to obsolete $include_publicized_followers. [#27749]
- Search: change Search menu in Calypso menu link to Search Dashboard in WP Admin. [#27664]
- SEO: exclude posts with meta jetpack_seo_noindex set true from Jetpack news sitemap. [#27742]
- Stats: initialize the Stats Admin package. [#27604]
- Updated package dependencies. [#27340, #27688, #27696, #27698]
- WAF: update WAF package version in composer.lock [#27528]
- WordAds: fix syntax in wordards-ccpa.js causing it to be included in all merge commits. [#27667]

## [11.6] - 2022-12-06
### Enhancements
- Editor: adds an experimental editor extension that displays a placeholder blogging prompt when starting a new post. [#26680]
- Form Block: fix form placeholder background color. [#27629]
- Form Block: add a new form variation and template for a Salesforce Lead form. [#26903]
- Form Block: enable editing placeholders on form input fields. [#27514]
- Form Block: feedback export function is now integrated with the feedback table filters [#27427]
- Form Block: improve the styling and formatting of the form submission page after a form block is submitted. [#27392]
- Form Block: move the 'check for spam' buttont to below the responses table on the feedback page in WP Admin. [#27562]
- Form Block: update design for Feedback table in WP Admin. [#27368]
- Form Block: updates Form block placeholder to include pattern selection modal [#27337]
- Form Block: updates Form block to allow layout blocks [#27410]
- Form Block: updates URL validitity check [#27138]
- Pre-Publish Panel: split out the email subscribers & social followers count in the pre-publish panel. [#27436]
- SEO: add a 'noindex' checkbox for posts and pages. [#27409]
- SEO: add a per post/page HTML title option. [#27236]
- Stats: add stats option `enable_calypso_stats` to allow users to enable the new Calypso Stats experience [#27431]
- Stats: conditionally load the new Calypso Stats package [#27247]
- VideoPress: adds VideoPress feedback link to the VideoPress block. [#27450]
- VideoPress: detect if the video has a vtt chapters file [#27544]
- WordAds: add US Privacy support for additional states (Colorado, Connecticut, Utah, and Virginia). [#27045]

### Improved compatibility
- Improves compatibility with the Jetpack Protect standalone plugin. [#26069]

### Bug fixes
- Dashboard: fixes issue where default icon would be empty [#27511]
- Form block: fix form patterns modal scrollbar behavior [#27692]
- Form block: fix contact Form view responses URL [#27707]
- Form block: add line breaks back to plain text email submissions. [#27723]
- Provide a fix for WPA click tracking in Agencies card [#27503]
- SSO: fix setting toggle inconsistency. [#27481]
- Stats: stop stats loading indefinitely when a hashtag exists [#27539]
- Widget Visibility: fix error with WooCommerce Product Categories block [#27542]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Custom CSS: Removing compatibility checks and files for sites running WordPress versions < 4.7. [#27187]
- Dashboard: Fix React javascscript:void console errors. [#27052]
- Decouple the Jetpack subscription block rendering logic from Jetpack Subscription Widget shortcode [#26947]
- Init 11.6-a.6 [#27403]
- Remove CSS from main plugin file [#27594]
- Removes old save() implementation for the subscription block. Doesn't impact user experience as the block is already dynamic. [#27519]
- SEO: exclude posts with meta jetpack_seo_noindex set true from Jetpack news sitemap. [#27742]
- Stats: take off new Stats backend for security concerns [#27589]
- Sync: Add unit tests [#27606]
- Tests: Clean up wpcom-compat functions no longer needed post-de-Fusioning. [#27407]
- Updated package dependencies. [#26069]
- Update how wpcom_gifting_subscription is saved so an option value of false can be created [#27507]
- Update Form patterns modal filter query [#27703]
- Updating testing instructions [#27642]

## 11.6-a.5 - 2022-11-14
### Enhancements
- Form Block: add block alignment control for the form wrapper: center, wide and full [#27151]
- Form Block: remove connection button from the Form block toolbar [#27301]

### Improved compatibility
- Sitemaps: improve compatibility with recent Google Image Sitemap changes. [#24341]

### Bug fixes
- Dashboard: prevent scrolling to the active settings menu item on page load. [#27347]
- VideoPress: fix issue with uploading VideoPress videos in the Full Site Editor. [#27339]
- Shortcodes: fix content_width handling for various shortcodes. [#27276]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Action Bar: disable experimental feature for now until the team returns to work on it. [#27358]
- Dashboard: removing the user license activation notice. [#27329]
- Updated package dependencies. [#26930]
- Update the default value of subscription gifting option. [#27374]

## 11.6-a.3 - 2022-11-07
### Enhancements
- Form block: add support links to form type selector. [#27134]
- Form block: register Jetpack forms in the pattern inserter. [#27030]

### Improved compatibility
- Form block: update Form child blocks to show the "Manage Responses" section on the Sidebar. [#27127]
- VideoPress (beta): introduce Video Chapters beta block. [#27241]

### Bug fixes
- Customizer: make sure the menu item is shown for block themes. [#27238]
- Image Editor: fix issue where users are not able to edit/crop and restore images. [#27224]
- Related Posts Block: when 3 posts are output, increase the width closer to 100%. [#27228]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Deprecation warnings are now issued for `jetpack_require_lib()`, `jetpack_require_lib_dir()`, and the `jetpack_require_lib_dir` filter. [#27273]
- Endpoints: add a missing break statement in the site API endpoint. [#27225]
- Featured image email template toggle: add missing 'featured_image_email_enabled' option update. [#27049]
- Form block: rename child blocks names to be more meaningful. [#27131]
- JSON API: add 1.4 versions to dev in order to browse in https://developer.wordpress.com/docs/api/console/ [#27239]
- Remove include of `functions.is-mobile.php` from `class.jetpack-user-agent.php` to restore status quo. [#27217]
- Remove nonexistent site editor styles entry point. [#27263]
- Updated package dependencies.
- WPcom: sync endpoint file. [#27258]

## 11.6-a.1 - 2022-11-01
### Enhancements
- Form block: update contact-form icon [#27010]
- Form block: update Contact Form Sidebar to include Manage Responses section and split Form Settings section into more specific sections [#26970]
- Form block: update Contact Form Toolbar to include a form settings dropdown [#27105]
- Stats: update mentions of "Site Stats" to "Jetpack Stats" [#27069]

### Bug fixes
- SSO: properly disable "match by email" by default. [#27102]
- WordPress.com REST API: Fix fatal error in site ID endpoint. [#27059]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added wpcom_gifting_subscription for syncing [#27116]
- Dashboard: Fixed the Related Posts card link to the block editor support doc. [#27112]
- E2E tests: disabled update plugin e2e test [#27124]
- Gifting subscription: Add wpcom_gifting_subscription option to the site settings endpoint [#27137]
- Gifting subscription: Update wpcom_gifting_subscription option default value [#27204]
- Infinite Scroll: Bring in some JS fixes from wpcom. [#27065]
- Init cycle [#27053]
- Likes: Delete wpcom code paths. Things are just too different to de-Fusion. [#27062]
- Remove remaining calls to `jetpack_require_lib()`, mainly for non-Fusioned stuff. [#27094]
- Sync endpoint with wpcom [#27097]
- Sync sites endpoints from wpcom. [#27059]
- Updated package dependencies. [#27089]

## [11.5] - 2022-11-01
### Enhancements
- Dashboard: add connection widget for unconnected sites. [#26596]
- Dashboard: add Jetpack Search Free and Jetpack Social to My Products. [#27007, #26990]
- Form block: add Contact Form child blocks to the Block Library. [#26937]
- Form block: add default spacing attributes on all form variations. [#26916]
- Form block: change layout flex styles. [#26914]
- Form block: move Contact Form child blocks to a new category and remove some Core blocks from the child blocks list. [#26896]
- Form block: remove duplicated contact form settings from the Contact Form block's toolbar in favor of the sidebar. [#26911]
- Jetpack Social: display broken connections to user in editor. [#25803]
- Subscription block: revert the subscription block subscriber count change. [#27082]

### Bug fixes
- Form block: include spacing between Contact Form blocks to allow the block inserter to be shown on mouse hover. [#26818]
- Form block: prevent contact form from escaping valid URL characters in the redirect URL [#27141]
- Publicize Components: Fix the panel component refactor [#27095]
- Social: Ensure we have a user connection when loading the module [#27061]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add post-purchase onboardings to Recommendation flows [#26484]
- Bring media-v1-1-endpoint in sync with wpcom [#27004]
- Comment: Added featured_image_email_enabled for syncing [#27009]
- Compatibility: WordPress 6.1 compatibility [#27084]
- CSSTidy: adding margin-block as valid CSS properties [#26961]
- Fix broken `@covers` in tests, and reconfigure coverage directives to not scan ridiculous numbers of files. [#26931]
- Fix visual issues of the Product Price component in the Jetpack plugin [#27032]
- Log and readme cleanup for 11.5-beta [#27055]
- Search: updated documentation as Search now supports 38 languages [#27025]
- Search: use search dashboard CTA instead of product page which wasn't detecting if free plan is active correctly. [#27016]
- Social: Refactored the resharing UI and moved some additional components to publicize-components [#25993]
- Updated package dependencies. [#25993, #26705, #26980]
- Update `jetpack_is_mobile()` and `Jetpack_User_Agent_Info` for sync to wpcom. [#26971]

## 11.5-a.9 - 2022-10-19
### Bug fixes
- Contact Form: display consent form field result in notification emails and feedback views. [#26878]
- Contact Form: remove overlay causing issues with the block inserter hover behavior. [#26910]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add $all_values param to contact_form_to filter [#26810]
- Copy wpcom hack from D17161 [#26891]
- Featured image: Add featured_image_email_enabled option to the site settings endpoint [#26696]
- Init 11.5-a.8 [#26879]
- Remove an obsolete hack in class.wpcom-json-api-render-endpoint.php [#26893]
- Sharing: Add caching for DB queries. [#26933]
- Updated package dependencies. [#26808]
- Update jetpack_require_lib to require_once [#26804]
- WordPress.com REST API: exposed P2 design elements in API response [#26863]

## 11.5-a.7 - 2022-10-17
### Enhancements
- Dashboard: ensure Apps card is always displayed, regardless of whether promotions are active. [#26659]
- Form block: improve parent block selection when inner block is already selected. [#26687]
- Subscription block: don't include Jetpack Social connections in subscriber count. [#26751]

### Bug fixes
- Payment Buttons block: fix payment-buttons font sizes taking precedence over the font sizes of contained button blocks. [#26839]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Manually sync site settings endpoint files with their WPCOM counterparts [#26747]
- Search: changed Search CTA link to Search upsell page of the search package [#26807]
- Updated package dependencies. [#26826, #26828, #26851]

## 11.5-a.5 - 2022-10-13
### Enhancements
- VideoPress: move videopress/video transfrom from VideoPress plugin to Jetpack plugin [#26799]

### Bug fixes
- CRM: Fix unmounted state updates in Form CRM integration [#26688]
- Get Apps card: Iterate on link to jetpack.com/apps to ensure backwards compatibility and click-tracking [#26668]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- init cycle [#26754]
- Dashboard: fix dashboard backup link for Atomic sites. [#26766]
- Replace usages of stats_get_from_restapi with corresponding methods from Stats package, WPCOM_Stats [#26719]
- Updated jetpack_require_lib to require_once for Instagram class [#26802]
- Updated package dependencies. [#26545]
- Update to Typescript to reap the benefits (such as added safety and automation) [#26644]
- Updating changelog and readme [#26755]

## 11.5-a.3 - 2022-10-11
### Enhancements
- Payment Buttons block: add typography controls. [#26580]
- Social: show pre-publish panel if the site has connections enabled. [#26663]

### Improved compatibility
- Contact Form Block: removed compatibility checks involving automatic deactivation of contact form functionality. [#26714]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Bump version to 11.5-a.2 [#26646]
- Changelog [#26647]
- Fixed versions [#26750]
- Integrate Stats package in Jetpack plugin. [#26640]
- Jetpack_PostImages::get_image now returns null, not empty array, on failure to find an image. [#26670]
- Shortcodes: fix wufoo shortcode output. [#26671]
- Updated package dependencies. [#26633, #26640, #26683, #26726]
- Update js-packages/licensing dependency version. [#25973]

## 11.5-a.1 - 2022-10-05
### Enhancements
- Dashboard: add a new illustration for WooCommerce recommendation. [#26492]
- Stats: change mentions of "Site Stats" with "Jetpack Stats". [#26566]
- VideoPress: change the toolbar text for the "Edit video" button on the VideoPress block to "Replace" to match the core video block's toolbar. [#26513]
- Payment Button block: support a wider varity of layout options. [#26134]
- Publicize: make the pre-publish panel initially closed by default. [#26512]
- Subscriptions: bold the display reader numbers in subscriptions panel instead of underlined. [#26507]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- masterbar: Remove wpcom-specific references to de-Fusioned stubs. [#26447]
- Require components lib directly instead of using deprecated `jetpack_require_lib()`. [#26321]
- Revert previously added Backup UI initialization. [#26617]
- Updated package dependencies. [#26457]
- WordPress.com REST API: Adds difm_lite_site_options key to get site API response. [#26217]
- Unit Tests: add check for removing the WAF module from sites hosted on the Atomic platform. [#26452]

## [11.4] - 2022-10-04
### Enhancements
- Editor: update icon sizing in the Jetpack sidebar for consistency. [#26281]
- Recommendations: update assistant with question for agency managed sites. [#26302]

### Bug fixes
- Admin: fix JavaScript errors related to the Jetpack disconnect option on multisite networks. [#26308]
- Backup: update initialization of UI menu. [#23532]
- Payments block: make filtering patterns used for the payments intro more robust. [#26465]
- Social: prevent the package being initialized without a user connection. [#26543]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Account Connection Card: remove magic mobile link. [#26311]
- Dashboard: update display of Jetpack app offering. [#26276]
- Disconnect Dialog: fix prop types to avoid warnings from React. [#26340]
- E2E tests: use CI build artifacts in e2e tests. [#26278]
- Masterbar: always load CSS from Jetpack, not Fusioned paths, in preparation for de-Fusioning. [#26444]
- Mock update API response in sync test. [#26389]
- Register `pcast.pocketcasts.net` for oEmbed even with WordPress 6.1, they only register `pca.st`. [#26324]
- Removed connection-ui package dependency. [#26381]
- SEO: refactor editor sidebar panel to share code. [#26288]
- Site Accelerator: update image used for site accelerator recommendation. [#26335]
- Social: align Jetpack and Social to use the connection-test-results endpoint in the block editor. [#26274]
- Social: move the share limits logic to the social package. [#26294]
- Sync changes to modules/masterbar/nudges/additional-css/ from wpcom. [#26362]
- Updated package dependencies.
- WPcom: always disable WAF on WoA sites. [#26401]
- WPcom: apply Calypso 'Add new site' styles to wp-admin. [#26290]

## 11.4-a.7 - 2022-09-22
### Improved compatibility
- WC Pay: resolves issue for WooCommerce Payments that could result in a fatal for some sites on PHP 8+. [#26304]

## 11.3.2 - 2022-09-22
### Improved compatibility
- WC Pay: resolves issue for WooCommerce Payments that could result in a fatal for some sites on PHP 8+. [#26304]

## 11.4-a.5 - 2022-09-20
### Enhancements
- Payment Blocks: add core typography settings to the buttons. [#26108]
- VideoPress Block (beta): various enhancements and fixes for styling, vtt files, and block settings. [#26266, #26182, #26201, #26269, #26286, #26270, #26264, #26225, #26260, #26238, #26209, #26285, #26283]

### Bug fixes
- Fonts: set the `Automattic\Jetpack\Fonts\Introspectors\Global_Styles::enqueue_global_styles_fonts` callback priority in the `init` hook to 22 to prevent it from causing style issues with sites that have Gutenberg > 13.5 activated. [#26193]
- Jetpack: fix a typo when selecting the VideoPress attachment info description field. [#26233]
- Subscriptions: add clearer messaging for past-published posts. [#26085]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Connection: extract Restore Connection functionality into the JS package. [#26034]
- E2E tests: removed deprecated Slack notification code. [#26215]
- General: show Jetpack icon in the post publish audio panel. [#26257]
- Publicize: add `is-healthy` endpoint to post field. [#26216]
- Updated package dependencies.
- WAF: add loading of the WAF from Jetpack to avoid use of actions.php [#24730]
- WPcom: add context-sensitive menu items to sidebar for domain-only sites. [#26102]
- WPcom: prevent upgrade nudge of paid blocks from being visible on the block list view. [#26237]

## 11.4-a.3 - 2022-09-13
### Enhancements
- VideoPress block (beta): register the video-chapters beta feature with basic controls. [#26177]

### Improved compatibility
- Jetpack: update styling for Jetpack logo shown in pre-publish panels for Jetpack and Jetpack Social plugins. [#26101, #26162]
- Pay with PayPal block: the `postLinkUrl` attribute now uses the immutable post GUID to ensure correct editor state. [#26063]
- Subscriptions: do not load Subscriptions block while using Jetpack Offline Mode. [#26179]
- VideoPress: move jetpack_videopress_guid REST custom field to VideoPress package. [#26140]

### Bug fixes
- Widgets: add source check for broken image. [#26110]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- SEO Tools: fix a couple of unique key prop warnings. [#26082]
- QR Post: update post-publish panel to show Jetpack logo. [#26163]
- Tests: fix factory method calls. [#26109]
- Updated package dependencies.
- WordPress.com REST API: expose user interactions attribute within sites API response. [#26130]

## 11.4-a.1 - 2022-09-08
### Enhancements
- Blocks: add "BETA" labels for beta extensions used in the block editor context. [#25852, #25938]
- Jetpack: brand Jetpack features in publishing flows. [#26044, #26064]
- Payment Buttons: add support for vertical dimensions controls. [#26058]
- QR Post: remove redundant buttons from the opened modal. [#25929]
- VideoPress Block (beta): allow editing of some block settings while uploading. [#24556]

### Bug fixes
- Post Images: avoid PHP notices when fetching images from posts with missing metadata. [#25829]
- Donations Block: avoid race condition when updating currency. [#26061]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added E2E tests for the Jetpack WAF. [#25643]
- Fix an undefined array key access in `WPCOM_JSON_API_List_Post_Formats_Endpoint`. [#25991]
- Jetpack: add Social Previews components to separate package. [#25931]
- Jetpack: implement a temporary solution to register VideoPress block v6 in dotcom. [#25902]
- Jetpack: remove VideoPress v6 block from Jetpack plugin. [#25873]
- Publicize Connections Post Field: fix tests. [#26084]
- Related Posts: append original user agent to API requests. [#25946]
- Remove usage of jetpack_require_lib() for class-jetpack-mapbox-helper. [#25958]
- Updated package dependencies.
- VideoPress: migrate pluging features to separate package. [#25877]
- VideoPress: moved jetpack_videopress_guid REST custom field to VideoPress package. [#26043]
- WordPress.com toolbar: allow enabling an "Advertising" menu item via a new filter. [#25874]

## 11.3.1 - 2022-09-08
### Improved compatibility
- Notifications: improve third-party cookie check to work with modsecurity rules. [#26122]

## [11.3] - 2022-09-06
### Enhancements
- General: enable the Post List package in Jetpack to display extra information alongside each post in wp-admin dashboard Posts screen. [#25301]

### Improved compatibility
- Jetpack: register VideoPress Video block from Jetpack plugin. [#25429]
- Publicize: replace Publicize with Jetpack Social. [#25787]
- VideoPress: rely on videopress package for XMLRPC initialization. [#25863]

### Bug fixes
- Carousel: ensure carousel still opens when clicking on a gallery image that has a figcaption with a link inside. [#26032]
- Subscriptions Block: fix input and submit button coupling for Safari when split style is selected. [#25805]
- Subscriptions Block: remove inline styles from subscription notification. [#25793]
- Tiled Gallery: ensure the link to the original image URL is used when linking to media files. [#25655]
- VideoPress: fix a js error when closing a non-VideoPress video modal in the Media Library. [#25834]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added tracks to record when the new recommendations bubble is visible and when the user clicks on it [#25728]
- Compat: wp_startswith should only pass to strpos if string is passed. [#25797]
- Moved the permission check for the Tweetstorm endpoint into a helper class. [#26062]
- Update 'View Summary' button to 'View recommendations' to clear up where it goes [#25986]
- Updated copy and links in recommendations [#25967]
- Deprecated `jetpack_require_lib` and `jetpack_require_lib_dir`. No `_deprecated_function` calls yet, that will come after we've removed internal uses. [#25886]
- Enhancement: Update security plan recommendation to promote Jetpack Protect to increase installs [#25391]
- Fixed the criteria for showing VideoPress upsells in the Jetpack Dashboard [#25691]
- Fix JS error when installing boost plugin from recommendations [#25835]
- Fix some linting issues in tiled-gallery and remove files from the linter exclude list [#25784]
- Include custom post types items inside the calypso admin menu [#25670]
- Jetpack: update to the lastest changes of the VideoPress pkg API [#25844]
- Leverage placeholder attribute when rendering the shortcode in wpcom [#25923]
- Updated management of installing state for recommended features [#25451]
- Updated package dependencies.

## 11.3-a.11 - 2022-08-23
### Bug fixes
- Carousel: remove errant '<' character being displayed. [#25795]

## 11.3-a.9 - 2022-08-23
### Enhancements
- Payments block: add new container block to support using multiple inline Payment Button blocks. [#25297]
- VideoPress block (beta): add support to pause/resume video upload. [#25392]

### Improved compatibility
- Podcast Player block: set default RSS feed cache timeout for podcasts to 1 hour. [#25709]

### Bug fixes
- Carousel: ensure that clicks on rounded images in galleries will load a custom URL when it is specified. [#25410]
- Carousel: improve the logic for adding carousel data so we can handle reusable blocks correctly. [#25441]
- Dashboard Widget: do not show the stats configuration links when the feature is inactive. [#25653]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blocks: add Pocket Casts as oEmbed provider. [#25696]
- Doc update: add information about block deprecation. [#25735]
- E2E tests: bump dependencies. [#25725]
- JITMs added to My Jetpack [#22452]
- Licenses: fix issue in the license activation notice banner that appears even after being dismissed. [#25269]
- Recommendations: add a new recommendation for backups. [#25446]
- Recommendations: add a recommendation for Jetpack Boost. [#25431]
- SAL: bring Jetpack files in sync with WordPress.com files. [#25639]
- Admin: sync class-wpcom-admin-menu file. [#25726]
- Updated package dependencies. [#25338]
- VideoPress: ensure that the player's resources are only loaded when necessary, when a video was added to the page. [#24985]
- VideoPress: fix VideoPress pkg version. [#25683]

## 11.3-a.7 - 2022-08-17
### Bug fixes
- VideoPress: remove inclusion of modules/videopress/utility-functions.php from Jetpack shortcodes module to prevent errors. [#25660]

## 11.3-a.5 - 2022-08-16
### Enhancements
- Payments block: add a new `useWidth` hook to control the width settings of a block. [#25394]
- Google Analytics: add support for the DNT sent by the browser. [#25423]
- Dashboard: add new card to highlight options available to WordPress agencies. [#25041]

### Improved compatibility
- VideoPress: minify videopress-token-bridge. [#25354]
- Notifications: do not attempt to display the Notifications panel when 3rd-party cookies are disabled in the browser. [#25448]

### Bug fixes
- Carousel: resolve a PHP warning when non-attachments are processed. [#25400]
- Dashboard: avoid displaying a blank dashboard page for editors when the site owner has an unused license. [#25395]
- Calendly block: update the embed options link. [#25442]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- P2: Hide Jetpack menu for all p2 spaces/hubs. [#25405]
- VideoPress: migrate code from the plugin to the package. [#25412]
- VideoPress: move dependencies to the package. [#25398]
- Updated package dependencies. [#25433]

## 11.3-a.3 - 2022-08-09
### Enhancements
- Payments block: use Block API v2 to simplify the overall markup. [#25384]
- Payments block: ensure the plan name field will update according to the other options selected, unless it's already been modified. [#25397]

### Improved compatibility
- Backup: add disclaimer text and link to the backup product card that links to an FAQ on the Pricing page. [#25265]

### Bug fixes
- WordPress.com REST API: add missing site owner id to single site REST API response. [#25367]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Dashboard: do not show a VideoPress upgrade banner on paid WoA sites. [#25368]
- Latest Instagram Posts Block: update Instagram gallery endpoint to use access token id as an integer. [#25337]
- Nav Unification: improve performance when fetching user information. [#25333]
- Updated package dependencies. [#24477, #25265, #25334]

## 11.3-a.1 - 2022-08-03
### Enhancements
- GSuite blocks (beta): add blocks for Google document embeds. Currently a JETPACK_BETA_BLOCKS feature. [#24628]
- Payments Block: include 'earn' patterns in the block UI. [#24914]
- VideoPress Block (beta): add support to pause/resume upload. [#25350]

### Improved compatibility
- Jetpack: register VideoPress block from its editor.js file. [#25349]
- VideoPress Block (beta): move VideoPress REST endpoint to package. [#25042]
- Podcast Player: add support for podcast player to have per-feed cache timeouts. [#24966]
- SEO Tools: avoid conflicts with SEOPress and SEOKEY plugins. [#25277]

### Bug fixes
- Subscriptions Block: fix subscriber count display when padding dimension is added. [#25262]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Contact Form Block: use a less strict comparison for Atomic compat. [#25278]
- Tooling: disable postcss deprecation notices for build. [#25296]
- E2E tests: only retry failed tests in CI. [#25273]
- Google Docs Embed Block (beta): switch to a stricter check for Google Docs URLs. [#25345]
- Masterbar: bugfix removing empty space between folded adminbar and editor [#25331]
- Admin: calipsoify the `site-editor.php` route so that it opens the Site Editor from the Gutenframe to comply with deprecations in Gutenberg 13.7. [#25281]

## [11.2] - 2022-08-02
### Enhancements
- Native Block Inserter: only display blocks under a Jetpack heading if the host app is WordPress. [#25155]
- VideoPress Block (beta): add block transforms for the VideoPress block. [#25154]

### Bug fixes
- Admin menu: display the translations for the plan name. [#25169]
- Comments: avoid PHP Notice when using Jetpack's Comment form feature when your site is no longer properly connected to WordPress.com. [#25127]
- Connection: fix Jetpack redirect after registration. [#25135]
- Masterbar: ensure that the WordPress.com Add Ons menu item doesn't display on Jetpack-connected sites. [#25085]
- Sharing: ensure that sharing buttons are not displayed for excerpts. [#24896]
- Sharing: hide button information in Blog Posts block in editor. [#25346]
- Slideshow Block: support wide and full alignment options. [#25107]
- Subscribe Block: fix support for allowed HTML tags in submit button. [#25114]
- VideoPress: avoid PHP notices when inserting videos that miss some metadata. [#25129]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add last_updated API field to the sites endpoint. [#25116]
- Cleanup old videopress player code (D75134-code). [#23384]
- E2E tests: cancel partner plan when resetting test environment. [#25264]
- Init 11.2-a.6 cycle. [#25126]
- Jetpack 11.2 changelog editorial [#25276]
- Jetpack 11.2-a.5 changelog editorial. [#25128]
- Publicize: Remove folder from modules. [#25049]
- Search: remove Calypso search page link in admin menu for simple sites. [#25149]
- Update analytics. [#25257]
- Updated package dependencies. [#24929]
- Updating composer.lock. [#25142]
- VideoPress Block (beta): under the hood improvements such as emit events to window where bridge runs. [#25148]
- WordPress.com REST API: remove default for 'dont_change_homepage' in the '/sites/%s/themes/mine' endpoint. [#25141]

## 11.2-a.5 - 2022-07-19
### Enhancements
- Blocks: enable Jetpack block collection for the native editor block inserter (on self hosted Jetpack sites). [#25092]
- Connection: make sure pre-existing settings are respected on plugin activation. [#24980]
- VideoPress: add UX improvements including fallback thumbnail replaced by loading element, and better error messaging (in Beta only). [#25088, #25064]

### Improved compatibility
- Admin UI: add h1 page headings for better screen reader navigation. [#24930]
- Custom Post Types: change Nova functions to public to re-allow hooking. [#25084]

### Bug fixes
- Form block: fix Checkbox Group option color. [#24932]
- Masterbar: fix All Posts dashboard redirect issue when switching between classic and default editor views. [#25074]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- E2E tests: remove the search package build step. [#25080]
- Rewrite to drop dependency on experimental BlockVariationPicker from Gutenberg. [#24909]
- Updated package dependencies. [#24710, #24836, #24998, #25086]
- VideoPress: under the hood improvements including using core components, migrating features to the VideoPress package, removing unused attributes and better handling of the block loading state. [#25095, #25062, #25069, #25096, #24997, #25047]
- WordPress.com REST API: allow an extra endpoint to a themed WordPress.com endpoint. [#25070]

## 11.2-a.3 - 2022-07-12
### Enhancements
- Podcast Player: add new actions to make it possible for users to set up code that runs for podcast fetches. [#25046]
- VideoPress Block: add enhancements such as an upload progress bar, improved UX, and limited preview attempts (available in Beta only). [#24953, #24891, #24963, #24897]

### Bug fixes
- Form block: preserve line breaks in form submissions. [#25040]
- Gathering Twitter Threads: ensure that only contributors can access the endpoint to unroll threads. [#25005]
- Stats: fix dashboard widget form name to allow form choices to be saved. [#25039]
- Subscriptions: format the number of subscribers displayed in the block editor's controls. [#25063]
- Fix Netowrk Admin connection status for sites that use Jetpack in MU-Plugins

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- E2E tests: fixed pretest cleanup script not running. [#25051]
- Editor: Only add `x-wp-api-fetch-from-editor` header on non-CORS requests. [#25052]
- Rename hasActiveSiteFeature -> siteHasFeature. [#25044]
- Updated package dependencies. [#24823, #25048, #25055]
- Use JS built-in `URLSearchParams` instead of `query-string` package. [#24994]
- VideoPress: under the hood improvements such as adding new components. [#24974, #25058]
- VideoPress: add videopress package as dependency. [#25045]

## 11.2-a.1 - 2022-07-06
### Enhancements
- Contact Form Block: add a lock to the contact form submit button. [#24838]
- VideoPress: add an overlay to VideoPress Block to improve the UX when selecting the video player. [#24899]
- VideoPress: allow caption style attribute to be edited and applied. [#24902]
- VideoPress: improve VideoPress block preview behavior. [#24869] [#24890]
- VideoPress: improve VideoPress block layout markup and styles. [#24939]
- VideoPress: add upload error message. [#24894]

### Bug fixes
- Contact Form Block: prevent error notice when processing submission from 404 page. [#24870]
- Product Descriptions: fix search price on Search Product Description by accounting for sale coupons and ensuring the correct JP Search tier is shown. [#24901]
- Related Posts: avoid PHP warnings when visiting AMP post views. [#24938]
- Slideshow Block: override container display to prevent a gap between slideshow and contents. [#24961]
- Stats: allow custom user role stats settings to be properly recognized and saved. [#24887]
- VideoPress: fix bug when getting the video preview of the VideoPress block. [#24936]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin dashboard: update text and add link to the Backup aag card. [#24919]
- At-a-glance: replace obsolete `javascript:void(0)` hrefs. [#24915]
- E2E tests: improvements to E2E and dedicated sync tests. [#24882] [#24934]
- E2E tests: regroup specs. [#24889]
- Publicize: synced changes made to Publicize package files. [#24941] [#24943]
- Tests: fix incorrect React prop type in select-dropdown/item. [#24915]
- Updated package dependencies. [#24923]
- VideoPress: under the hood improvements including moving to a VideoPressPlayer component, uploading progress handler function and saving custom sizes [#24858] [#24883] [#24893]
- VideoPress: save video player attributes of the VideoPress block. [#24888]
- VideoPress: add VideoPressUploader component. [#24920]
- VideoPress: include private videos URL in VideoPress block (v6) GUID parse. [#24918]
- WordPress.com tests: mark AMP-related tests as skipped when running in WP.com. [#24855]

## [11.1] - 2022-07-05
### Enhancements
- Dashboard: add "Getting started with Jetpack Backup" video to Assistant and "At a glance" dashboard. [#24774]
- VideoPress: introduce VideoPress block currently in beta status. [#24821, #24844, #24848]

### Improved compatibility
- Connection: update connection banner to use updated Emerald styling. [#24501]
- VideoPress: update non-iframe player to latest version for sites using the `jetpack_videopress_player_use_iframe` filter. [#24846]

### Bug fixes
- CLI: avoid PHP notice when running connection tests. [#24802]
- Contact Form: ensure the forms are always properly displayed. [#24857]
- Dashboard: fix the link to Anti-spam stats. [#24880]
- Form Block: radio, select, and multiple checkbox fields can now have option with a value of '0'. [#24926]
- Payments Block: only add PayPal email meta to Payment posts. [#24806]
- Payments Block: remove hardcoded recurring-payments button color. [#24801]
- Subscribe Block: fix double-quote breaking the Subscribe block button. [#24763]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add integration tests for Sync checksums. [#24772]
- E2E tests: improve sync tests. [#24798]
- E2E tests: retry failing tests. [#24809]
- Minor phpcs fixes to bring things in sync with dotcom. [#24608]
- Remove autounit annotation. [#24845]
- Updated package dependencies. [#24794, #24827, #24831]
- WordPress.com REST API: add new action allowing you to trigger an action right before we switch themes via the API. [#24818]
- WordPress.com REST API: add new AMP deprecation field to the site settings. [#24814]

## 11.1-a.5 - 2022-06-21
### Enhancements
- VideoPress: enable blocks with VideoPress markdown to be previewed within the mobile app. [#24548]

### Bug fixes
- Contact Form Block: display expected success message when used in FSE header or footer. [#24727]
- Photon: do not return Photonized URLs to the block editor in WordPress 6.0. [#24769]
- Search: avoid broken images in search results by preferring the \_jetpack_featured_media_url postmeta over the GUID. [#24718]
- SEO Tools: allow WooCommerce to use custom SEO description for the shop page. [#24726]
- Sharing: avoid fatal errors when email sharing process is called without clicking on the button. [#24776]
- VideoPress: fix embeds in classic editor when theme has no $content_width set. [#24756]
- VideoPress Block: fix Cancel button on block and provide better error message when video format is not supported. [#24757]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- E2E tests: bump @playwright/test and allure-playwright versions. [#24749]
- Fix a React warning in contact-info/address block. [#24700]
- Fix inconsistent Sync Delays test. [#24746]
- Renaming master to trunk. [#24661]
- Updated package dependencies.
- WPcom: make required plan for memberships conditional. [#24741]

## 11.1-a.3 - 2022-06-14
### Bug fixes
- Connection: move the connection_url_redirect action handling to the connection package. [#24529]
- Dashboard: format anti-spam stats properly, including in languages using a space as thousands separator. [#24676]
- Mailchimp Block: center spinner during loading block content. [#24694]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Modified gendered language in code comments to be inclusive. [#24716]
- Updated package dependencies. [#23871]
- WPcom: fix crashing of server-side rendered blocks. [#24720]

## 11.1-a.1 - 2022-06-08
### Enhancements
- Recipe Block (beta): introduce a new Recipe block to display an easy to read recipe anywhere on your site. Currently a JETPACK_BETA_BLOCKS feature. [#24343]
- WAF: update messaging around sites without latest firewall rules access. [#24642]
- WAF: add links to support documentation. [#24641]

### Improved compatibility
- Blocks: add Jetpack block elements to WPML configuration so they can be translated. [#24651]
- Publicize: configure Publicize only when the module is active. [#24557]

### Bug fixes
- Contact Form: support saving array of data, such as multiple checkboxes. [#24645]
- Payment Block: fix issue preventing images in payment buttons. [#24667]
- VideoPress: fix average color parameter for seekbar. [#24606]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Dashboard: update link to Protect features in disconnect modal. [#24618]
- P2: display integration tools menu item for P2 hub sites. [#24663]
- PHPCS: contact form cleanup. [#24450]
- PHPCS: remaining cleanup for class.jetpack.php file. [#24531]
- Related Posts: avoid fatal errors when calling related posts with multiple exclusions. [#24629]
- Reorder JS imports for `import/order` eslint rule. [#24601]
- Updated package dependencies. [#24510, #24576, #24596]
- VideoPress: add "allow='clipboard-write'" in iframe for embed in order to fix the Clipboard API on Chrome. [#24616]
- VideoPress: make sure "false" will be casted as false for useaveragecolor. [#24615]
- WoA: add check to prevent duplicate Custom CSS menu item on plan-less sites. [#24631]
- WPcom: add support for WordPress.com Starter plan. [#24496]
- WPcom: deprecate jetpack_api_exclude_comment_types_count filter in favor of jetpack_api_include_comment_types_count for more accurate comment counts. [#24512]

## [11.0] - 2022-05-31
### Enhancements
- Publicize: load Publicize only if the Publicize module is active. [#24557]
- Sharing: update the email sharing button to use mailto links instead of server submissions. [#24040]

### Bug fixes
- Comments: update UI to reflect that Google accounts are no longer a sign-in option. [#24528]
- VideoPress: remove strict comparison to fix average color parameter. [#24606]
- Stats: ensure the Stats column can always be displayed, even when the post type does not support comments. [#24482]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add Jetpack Backup 1GB to several lists/components of supported products [#24541]
- Admin: update products icons. [#24559]
- Added TS check to build process [#24329]
- Changed logic to initialize Publicize classes. [#24451]
- E2E tests: fix broken Mailchimp test [#24534]
- Fix changelog and readme [#24488]
- Init 11.0-a.12 [#24487]
- Infinite scroll: update support for Google Analytics feature to track infinite scroll. [#24533]
- Nonce fix for some phpcs likes cleanup [#24490]
- Number format the number of subscribers in the subscribers panel when publishing a post [#24544]
- phpcs changes for likes [#24368]
- Publicize Components: Move the remaining components and hooks required for Jetpack Social [#24464]
- Refactor to use hasActiveSiteFeature to centralize the source of truth to WPCOM_Features. [#24152]
- Sync: Add '\_jetpack_blogging_prompt_key' to rest api public metadata via the rest_api_allowed_public_metadata filter [#24515]
- Jetpack: correct prices in product descriptions [#24461]
- Updated package dependencies. [#24432]
- Use correct `COOKIEPATH` constant. [#24516]

## 11.0-a.11 - 2022-05-24
### Bug fixes
- Assistant: fix unclickable banner dismiss button. [#24459]
- Widget Visibility: avoid PHP warnings when loading widgets in some scenarios. [#24460]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blocks: remove PocketCasts embed block variation. [#24463]
- General: improve consistency of available modules. [#24454]
- Moved some of the Publicize editor plugin components to the publicize-components package. [#24408]
- PHPCS: cleanup SAL files. [#23787] [#24388]
- Publicize: add the post field to the Publicize package. [#24324]
- Sharing: fix all PHPCS errors. [#24412]
- Sync callables whitelist: remove 'active_modules' since Sync adds them anyway. [#24453]
- Unit Tests: fix all PHPCS errors. [#24416]
- Updated package dependencies. [#24396] [#24449] [#24453] [#24468]

## 11.0-a.9 - 2022-05-19
### Improved compatibility
- Stats: remove unnecessary type attribute from style element. [#24427]

### Bug fixes
- VideoPress: fix validation errors for core video block usage. [#24422]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Disable whitespace optimization as it can cause invalidation errors with Gutenberg blocks that use inline CSS. [#24069]
- Update changelog and readme files [#24395] [#24399] [#24414] [#24419]

## 11.0-a.7 - 2022-05-18
### Enhancements
- Email subscriptions: update the default body of the "Confirmation request" email. [#24389]
- Payments Blocks: refactor the product memberships store to reduce complexity and improve speed. [#24333]
- VideoPress: add support for automatic seekbar color. [#24330]

### Improved compatibility
- General: improve the connection sharing between Jetpack and standalone plugins. [#24309]

### Bug fixes
- WAF: add activation/deactivation hooks for WAF feature. [#24153]
- Publicize: add logic to allow sharing via ajax requests. [#24387]
- Payment Block: ensure payment block can only auto-select an existing product. [#24407]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Moved SocialServiceIcon component from Jetpack Icons.js file to js-package/components. Updated it's ref in the Jetpack plugin directory [#23795]
- Added jetpack v4 publicize end-point. [#24293]
- Admin Menu: Refactor upsell nudge to be async [#24304]
- Dashboard: adapt support message wording based on the platform where it is displayed. [#24332]
- Updated Jetpack Scan feature list. [#23863]
- Fix new PHPCS sniffs. [#24366]
- JSON API: update the theme endpoint with information concerning pending updates. [#24392]
- PHPCS: cleanup VideoPress module files, fixes for infinite scroll and tiled gallery. [#24342] [#24351] [#24352]
- Remove unused JS client components. [#24319]
- Remove search widget CTA on uneligible themes [#24386]
- Updated package dependencies.

## 11.0-a.5 - 2022-05-10
### Other changes
- Publicize: Fix namespacing. [#24317]

## 11.0-a.3 - 2022-05-10
### Enhancements
- Custom CSS: add support for CSS properties: accent-color, aspect-ratio, gap, text-underline-offset. [#24057]
- Latest Instagram Posts Block: improve performance of the block by adding lazy load for the images. [#24279]
- Payment Blocks: reset form data to default values after creating a subscription. [#24175]
- VideoPress: improve Extensibility of Privacy Setting filter by adding the embedded post id. [#23949]
- VideoPress: improve help message of VideoPress Privacy Setting at the block level. [#24184]

### Improved compatibility
- General: improve connection sharing between Jetpack and Jetpack standalone plugins. [#24272]

### Bug fixes
- Custom CSS: ensure the Additional CSS sub-menu link displays correctly. [#23670]
- Subscriptions: fix typo in confirmation message. [#24291]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Custom Content Types: fix PHPCS errors with Nova restaurant menu management. [#24212]
- Fix the changelog and readme [#24246]
- Init for 11.0-a.1 [#24245]
- PHPCS: fix linting errors in the Comic CPT file. [#24186]
- Publicize filter comment edited to move the relevant @since tag to the top [#24242]
- Remove use of `node-polyfill-webpack-plugin`. [#24233]
- Replace Akismet plan check with feature check [#24211]
- Updated package dependencies. [#24167]
- Use browser URL API instead of polyfills. [#24234]
- Added unit tests for membership product store [#23873]
- Assistant: Update illustrations [#24061]
- Updates entrypoints in to My Jetpack licensing activation [#24189]
- Removed keepPlaceholderOnFocus property from donations form and dialogue blocks since the property was removed from Gutenberg. [#24269]

## 11.0-a.1 - 2022-05-04
### Enhancements
- WAF: add settings UI for Jetpack Firewall [#23769]
- Google Fonts: add additional fonts to the list of available fonts. [#24098]
- Payment Block: refactors the donation block by unifying Stripe Nudge component. [#24177]

### Improved compatibility
- Contact Form: ensure the option to export forms to a csv file works with the upcoming version of WordPress, 6.0. [#24173]
- General: Jetpack is now fully compatible with the upcoming version of WordPress, 6.0. [#24083]
- General: Jetpack now requires a more recent version of WordPress (5.9), since a new version of WordPress (6.0) will be available soon. [#24083]
- General: remove backwards compatibility code now that Jetpack requires WordPress 5.9. [#24086]

### Bug fixes
- Custom CSS: avoid PHP notice when using the Sass preprocessor on PHP 7.4+. [#24135]
- VaultPress: fixes a bug that caused certain cards in the Dashboard to flicker in some circumstances when VaultPress is active. [#24194]

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Activity: Removed commented-out code [#24126]
- Add missing JavaScript dependencies. [#24096]
- Client: Removed unused planClass props [#24195]
- Custom Content Types: bring changes from WordPress.com to Jetpack to keep the files in sync. [#24150]
- Custom Content Types: fix PHPCS linting errors in CPT module files, part 2 [#24154]
- Custom Content Types: solve PHPCS errors for Portfolios. [#23848]
- Init 11.0-a.0 [#24087]
- Moved the Options class to Connection package. [#24095]
- My Plan: Use feature check for search card [#24166]
- One Click Restores: Uses feature checks to determine backup type [#24131]
- Performance-Search: Converts plan checks to feature checks [#24162]
- PHPCS: changes for endpoints, root functions [#24029]
- Recommendations: Use feature check for one-click restores [#24165]
- Remove use of `pnpx` in preparation for pnpm 7.0. [#24210]
- Renaming class file to comply with class naming rules in phpcs. [#24136]
- Replace uses of `create-react-class` with modern syntax. [#24055]
- Rewind: Remove unused sitePlan information [#24128]
- Search: Converted At a Glance search box to using feature checks. [#24127]
- Security Settings: Use feature checks for backup and scan [#24163]
- Settings: Display upsells using feature checks [#24180]
- Updated package dependencies. [#24095]
- Updating 10.9 beta changelog and readme [#24091]
- Updating to-test.md [#24088]
- Updated Backups box in At a Glance to use feature checks [#24121]
- We now lock the execution of get products in a non blocking way for the execution thread. [#24140]

## 10.9.1 - 2022-05-19
### Improved compatibility
- Contact Form: ensure the option to export forms to a CSV file works with the upcoming version of WordPress, 6.0. [#24173]
- General: Jetpack is now fully compatible with the upcoming version of WordPress, 6.0. [#24083]
- General: Jetpack now requires a more recent version of WordPress (5.9). [#24083]
- General: remove backwards compatibility code now that Jetpack requires WordPress 5.9. [#24086]

### Bug fixes
- Publicize: ensure that Publicize works when publishing posts via AJAX requests, like when using the Elementor plugin. [#24387]
- Secure Sign On: add the secure and httponly attribute to cookie used to log in. [#24418]

## [10.9] - 2022-05-03
### Enhancements
- Dashboard: update the recommendation flow to include recommendations for VideoPress as well as discounts.
- Google Fonts: update the Google Fonts module to be compatible with the most recent version of the WP_Webfonts API.
- Payments Block: add additional features to the payment management control block (ability to mark as donation, and enabling customers to pick own amount).
- Payments Block: add new property that establishes if the membership is editable by the site editor.
- VideoPress: improve upload spreed, by increasing chunk size to 10Mb for resumable uploads.

### Bug fixes
- Assistant: style and CTA changes plus introductory offer fixes.
- Payments Block: change the sidebar display when clicking 'add new subscription', as well as using an external link in the Customizer.
- Payments Block: remove the dropdown icon from the product management control subscription selector.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add checks to eliminate warnings in PHP log.
- Added analytics events for enabling condtional recommendations and viewing conditional recommendations.
- Converted BackupUpgrade and BarChart to TypeScript.
- E2E tests: add extra checks in connection tests.
- E2E tests: improve connection tests.
- Fix failing tests because of an editor type mismatch caused by imported packages side-effects.
- Init 10.9-a.8
- Load block editor styles inline for iframed editors on WoA sites.
- Move RecordMeterBar to js-packages.
- My Jetpack: Updated to require licensing package when licensing UI enabled.
- Nav-unification: Update nudge to support Pro plan.
- Payments Block: Display the product manager on free plan sites connected to Stripe.
- Premium Content blocks: subscription button from emails and notifications opens the checkout dialog (WordPress.com specific).
- Remove code in native files that was causing the rnmobile build to fail.
- Revert Jetpack not hard disconnecting on deactivation
- Updated package dependencies.
- Update package.json metadata.
- Updating changelog and readme for 10.9-a.7
- VideoPress: Fixing issue in apiFetch middleware where request bodies were assumed to always be objects with a "file" property; this is only true for requests to the media endpoint.

## 10.9-a.7 - 2022-04-19
### Enhancements
- Connection: Preventing other Jeptpack-connected plugins from disconnecting when deactivating Jetpack from the plugins screen.
- Recommendations: Add recommendation for anti-spam.

### Improved compatibility
- WordAds: Remove the suggestion to use the ad widget from the dashboard.
- WordAds: Change Jetpack Ads wording to be WordAds.

### Bug fixes
- Publicize: Ensure bulk publishing posts won’t publicize those posts.
- Random Redirect: Fixes 'set author name' functionality on author archives.
- VideoPress: Fixes issue adding video descriptions and metadata via the WordPress.com dashboard.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added TypeScript support.
- Dashboard: Update copy to reflect new WordPress.com Pro plan.
- Jetpack Connection: Remove any remaining in-place flows.
- Moved licensing endpoints from the Jetpack plugin to the Licensing package.
- Moved enhanced-open-graph.php out of the Publicize module.
- Moved gutenberg-base-styles.scss file to js-packages/base-styles and updated its imports in the Jetpack plugin directory.
- Moved images that are used for licensing components to licensing package to minimize external dependencies.
- Refactor Jetpack class to move some functions into Modules and File packages.
- Security Settings: convert plan checks to be feature checks.
- Stats: Add individual filters for JS and AMP stat footer data.
- Updated jetpack-waf package version.
- Updated package dependencies.
- Updated Sync tests.
- Various PHPCS changes.

## 10.9-a.5 - 2022-04-14
### Bug fixes
- Comments: Checking that Jetpack comments are supported before requiring nonce verification.

## 10.9-a.3 - 2022-04-12
### Major Enhancements
- VideoPress: add settings for controlling VideoPress video privacy.

### Enhancements
- Dashboard: Various improvements to recommendations.
- Payments block: Improves block selection behavior.
- Protect: Renamed to "Brute Force Protection" in the UI.
- VideoPress: Enable the resumable uploader.

### Improved compatibility
- Custom CSS: Improve saving for legacy Custom CSS.
- Improvements to backwards compatibility with other Jetpack plugins.

### Bug fixes
- Button block: Removes default CSS that would overwrite core and theme styles.
- Payments block: Makes the ‘one time’ subscription recurrence always available.
- Payments block: Fixes bug regarding creation of new Payment blocks.
- Pay with PayPal: Fixes issue with saving widget in Customizer.
- Slideshow block: Fix grid blowout when Slideshow block is inserted inside a Layout Grid block (in editor).
- Top Posts Widget: ensure hooks retain existing behavior when adding extra data before or after each post.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Assistant: add timed discount card.
- Build sass files with Webpack.
- Customizer messages: adjust messaging for new plan.
- Fix an invalid JavaScript `typeof` check.
- Fix e2e tests.
- Init 10.9-a.2
- Minifiy non-sass css with Webpack.
- Move and update postcss config.
- PHPCS changes for JSON endpoint.
- Remove indirect dependency on an obselete version of the `core-js` package.
- Remove use of `gulp` for the build.
- Updated a composer package version.
- Updated package dependencies.

## 10.9-a.1 - 2022-04-06
### Enhancements
- Payments Block: Re-loading the page will not cause payment form to open again.

### Improved compatibility
- Dashboard: Display block settings even when the Classic Editor plugin is active.
- Mailchimp Popup widget: Widget deprecation.

### Bug fixes
- Contact Form: Ensure the form's input fields inherit a default font size.
- Subscribe Block: Fix default styles block setting selection to "Split".

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blocks: Add Pocket Casts dev block (for internal use only).
- Creating and verifying a nonce for the Jetpack comments form.
- E2E tests - bumped dependencies versions.
- E2E tests: added custom error messages to the expect functions.
- Janitorial: Refactor classes into shared package.
- Re-added the jetpack-waf package to update the autoloader files in the composer.lock.
- Removed eslint dependency which will now be loaded from root directory.
- Updated package dependencies.
- PHPCS updates to bring in line with WordPress standards. Files affected include SAL, lib, Custom CSS, JSON endpoints.
- SEO Tools: Use the new feature eligibility checks for WordPress.com sites.
- Made changes updating WordPress.com Personal plans to Pro.

## [10.8] - 2022-04-05
### Enhancements
- Blocks: make settings discoverable and toggleable, and add a card to highlight the blocks available from Jetpack on the dashboard.
- Form Block: offer option to install/activate the Jetpack CRM plugin from the Form block settings panel.
- Payments Block: introduce new post-publish panel to highlight the options available with Payments blocks.
- VideoPress: added support for the `muted`, `controls` and `playsinline` properties on the 'wpvideo' and VideoPress shortcodes.

### Improved compatibility
- Shortcodes: adds the Jetpack namespace to slideshow shortcode CSS class names.

### Bug fixes
- Carousel: fix nonce check issue with Carousel comments
- Form Block: do not display the CRM integration option to non-admins.
- Subscribe Block: ensure subscription panels are not shown in the page editor, or when the site is private.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adding language attributes to code blocks.
- Add support for WordPress.com Pro plan.
- Add uloggedin parameter for reporting.
- Assistant: make call-to-actions point to checkout page.
- Block Form: update required Jetpack CRM version.
- Documented the `rna` prop of the Button component.
- E2E tests: improve assertions for sync tests.
- Fix ProductManagementControls not being able to open the block settings sidebar on site and widgets editor.
- Fix VS Code ESLint and prettier config.
- Google Fonts: mark the feature as Beta, and remove toggle from dashboard.
- Jetpack CRM: adjust banner's wording.
- Payment Blocks: Added links to manage subscriptions and fees to the Product Management controls.
- Payments Block: use the product management controls to manage subscriptions. Migrated the Payments Block to a functional component and cleaned up code.
- Payments Block: we now provide a way in which we can propagate the controls to the child blocks.
- Payments Button Block: add back the upgrade nudge.
- Removed unneeded calls to Atomic_Plan_Manager.
- Search: Add search feature to benefits API.
- Search: removed migrated tests.
- Subscriptions Block: make the block messages clearer.
- Updated package dependencies.
- Various PHPCS updates.
- WordPress.com Toolbar: avoid PHP notices when locale is not defined.
- WordPress.com Toolbar: check if function exists before use.

## 10.8-a.11 - 2022-03-25

## 10.8-a.9 - 2022-03-23
### Major Enhancements
- QR Post: add new feature which automatically generates QR codes for published posts. When scanned, the QR code will link visitors to the post. If a site has a custom logo set, it will be shown in the generated QR code image.

### Enhancements
- External Media: add Openverse as an external Media provider.
- Payment Block: clicking on payment links from email or WordPress.com Notifications/Reader will correctly open the corresponding payment form.
- Dashboard: show Search benefits on the Jetpack disconnection screen.

### Improved compatibility
- Sharing: avoid warnings when the feature is not active on a site that uses the AMP plugin.

### Bug fixes
- Calendly Block: ensure it can be displayed inline when using a block enabled theme.
- VideoPress: fix broken styles on resumable uploader component.
- Pay with Paypal Block: fix inconsistent currency formatting.
- WordAds: fix defaulting to "house ad" mode for new activations.
- Publicize: prevent newlines from being stripped from a custom Publicize message in the classic editor.
- QR Post: improve the inner logo sizing.
- Shortlinks: display the shortlinks interface in the block editor for all post types that support shortlinks.
- Top Posts Widget: display a fallback list of posts to admins when there are no popular posts to display.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AAG: add Backup storage info.
- Added tracking for backup storage info bar chart.
- Connection: Jetpack now relies on the Connection package webhooks for 'authorize' and 'authorize_redirect' actions.
- E2E tests: move search tests into search plugin folder
- PHPCS changes for the related posts module.
- Remove use of `strptime`, which was only used in a branch for compatibility with PHP before 5.3.
- Search: use config package to initialize the search package.
- Licenses: show the product name if there is only one user license to be activated.
- Unit tests: Update Sync related unit test.
- Updated package dependencies.
- WP API endpoints: fix PHPCS linting errors, part 1.
- Moved plan-utils.js file from Jetpack folder to shared-extension-utils. Also moved requiresPaidPlan from register-jetpack-block to plan-utils.
- Payments: move the Stripe Connect toolbar button into a shared component, and add event tracking on it.
- Premium Content Block: move the product management system to a shared component.
- WPcom: hijack feature eligibility checks on WP.com sites, since they use an independent gateway system.
- WPcom: optimize user blog counting on admin menu for better performance.
- WPcom: sync class.json-api-endpoints.php changes from D76475.
- Premium Content Block: fix a Redux store middleware regression on older Gutenberg versions.

## 10.8-a.7 - 2022-03-15
### Enhancements
- Dashboard: add toggle to enable new Google Fonts feature.
- Jetpack: add QRPost feature which generates QR codes for published posts. Currently a JETPACK_BETA_BLOCKS feature.
- Premium Content block: use a drop down menu rather than two buttons to switch between the guest/subscriber views.
- VideoPress: updated design of resumable uploader block.

### Improved compatibility
- General: clean up use of deprecated FILTER_SANITIZE_STRING constant. Also mark WPCom_Markdown::get_post_screen_post_type as deprecated due to lack of use.

### Bug fixes
- Google Analytics: fix showing an upgrade button with the latest Jetpack security plans.
- Jetpack: fix missing "Connect User" button after restoring a connection.
- Pay with PayPal widget: enable widget to work in block-based widget editor and full site editor.
- SEO Tools: ensure Twitter cards get correct description when a site has a blank tagline.
- Payments: swap JETPACK_VERSION for the correct JETPACK\_\_VERSION.
- Premium Content block: when a visitor subscribes, they now see the premium content without needing to reload the page.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Page: use a dynamic version in cache buster on dev environment.
- Admin Page: remove wp_kses() as it's not needed for static.html.
- Fix Sync related flaky test.
- Google Fonts: update the method used to preconnect Fonts source domain.
- If the mapbox API call returns a completely invalid response, treat it as a failure rather than a success.
- Moved with-has-warning-is-interactive-class-names folder to js-package/shared-extension-utils and updated imports.
- PHPCS changes for the Pay with Paypal feature.
- Search: improve Search E2E tests stability.
- Search: moved globals to a class for sake of autoloading correctly.
- Updated package dependencies.

## 10.8-a.5 - 2022-03-08
### Bug Fixes
- Fixes an issue preventing WooCommerce from upgrading to 6.3.0.

## 10.8-a.3 - 2022-03-08
### Enhancements
- Jetpack: assistant style updates and other improvements.
- Jetpack: using the new Webfont API in Gutenberg, registers a selection of Google fonts for use with block and Global styles.
- Markdown block: add default spacing controls.
- Masterbar: make the Desktop Switcher look the same between Calypso and wp-admin.
- Payments Block: adds a link to the support reference page on the block configuration panel.
- Payment Button Block: make Stripe connection button visible from child block elements.

### Improved compatibility
- Premium Content Block: prevent block from being nested inside itself.
- Various Blocks: remove deprecated attributes from Button components.
- CLI Tools: ensure WP CLI is present before extending the class.

### Bug fixes
- Jetpack: remove the duplicated `jetpack_relatedposts_returned_results filter`.
- Premium Content Block: login button now redirects to the correct post instead of to a 404 page when the URL contains characters that have been previously encoded.
- Payment Blocks: fixes an issue with the upgrade banner being obscured from all payment blocks.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Jetpack: added jetpack_upload_handler_can_upload filter for blocking specific file uploads.
- Admin pages: reverting code added in #23219 to fix a bug.
- Fix newly-detected PHPCS sniffs in some tests. Also fix a test mock that was returning false rather than null like the class it's mocking would.
- PHPCS errors and notices fixed for admin pages
- Protect: simplify the transient clean up process preparation.
- QR Plugin: update registration
- Refactor ExternalLink to use core package
- Search: Move customizer integration into search package
- Stats: improve accessibility and performance for the admin dashboard widget.
- Update `@size-limit/preset-app` dependency to match `size-limit`.
- Jetpack: add post-publish-qr-post-panel block editor plugin.

## 10.8-a.1 - 2022-03-02
### Enhancements
- Payment Blocks: add a unified introduction to payment blocks to make it easier to select the correct one.
- Payment Blocks: add more keywords to payments blocks so they're easier to find.
- Subscribe Block: add pre/post-publish notices.
- Subscribe Block: block setting updates including name change, display of current subscribers, and a new style option.
- Tiled Gallery: add background color block setting.
- Various Blocks: update Contact Info, Markdown, and Tiled Gallery blocks to include margin design tools.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- E2E: add tests for clicking link to open overlay.
- E2E: restore plugin update test.
- WAF: include the dependency of the WAF package in the plugin zip.
- Moved site benefits request out of PHP to React, and guard against no connected plugins.
- My Jetpack: do not add My Jetpack action link to plugins page.
- Search E2E: support block themes.
- Sync: changes added to wpcom to Jetpack.
- Sync: integration tests optimization.
- Updated package dependencies.
- WoA: add missing plugins sidebar menu for Atomic site with unsupported plan.

## [10.7] - 2022-02-28
### Enhancements
- Dashboard: improve performance of plugins page.
- Subscribe block: various changes, including a name change, how the display for current subscribers is shown, and new styling options and enhancements.

### Improved compatibility
- Performance: improve performance of Jetpack dashboard for sites without VideoPress enabled.

### Bug fixes
- Dashboard: show Jetpack stats Screen Options label properly.
- Publicize: fixed bugs when using Publicize with the Classic Editor.
- Subscribe block: address front-end rendering issues.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add Sync related unit tests.
- Bump package versions.
- Dashboard: remove marketplace related add plugins menu redirect.
- E2E tests: update readme.
- Fix double escaping of connections in Classic Editor.
- Fix fatal error in the WP.com customizer while in sandbox mode.
- Fix PHPCS violations for the Publicize module.
- Fix WPCOM-specific linting errors.
- Init 10.7-a.6 cycle.
- Memoize calls to store_subscription when setting available features for site in order to reduce duplicate uncached queries.
- PHPCS Changes for json-get endpoint files.
- Re-introduce CRM card on At A Glance page for Jetpack.
- Remove Jetpack settings submenu from general settings menu when site doesn't have atomic supported plan.
- Subscribe block: Fix color serialization.
- Take pre_update_option filter into account when firing active module hooks
- Updated package dependencies.
- Update to-test.md.
- WordPress.com REST API: avoid errors when restoring the previous version of an image from the WordPress.com dashboard.
- WordPress.com REST API: avoid PHP warnings when accessing videos from the WordPress.com dashboard.

## 10.7-a.5 - 2022-02-16
### Enhancements
- Blocks: add support for color and spacing block options for Form, Mailchimp, Podcast Player, and Related Posts blocks.
- Blocks: add alignment block option for Form, Mailchimp, Podcast Player, Related Posts, and Repeat Visitor blocks.
- Dashboard: update the Free plan description to consider the currently active products.

### Improved compatibility
- Image CDN: ensure that SVG images added to posts thanks to the SVG Support plugin can be displayed even when Jetpack's Image CDN is active.
- Search: Add deprecated class to prevent third-party integrations from failing after 10.6 updates.

### Bug fixes
- Blocks: cron requests are now considered frontend requests, so blocks will no longer be rendered as fallbacks on those.
- Form Block: custom CSS classes added to the block are now applied on the frontend.
- Media Buttons: Fix issue where external medial modal cannot be closed.
- Search: Make debug bar more reliable.
- SSO: fix a bug with SSO not cleaning up wpcom_user_id.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add note for translators.
- Add executing the WAF as part of the Jetpack plugin.
- Init 10.7-a.4 cycle
- PHPCS Changes for the first handful of JSON endpoints.
- PHPCS: Gravatar Hovercards
- Premium Content Block: restrict registration to WPcom.
- Premium Content Block: add a "Remove block and keep content" settings menu item and fixed transformations to groups.
- Premium Content Block: don't allow core markup blocks to be transformed to Premium Content block (e.g. core/nextpage, core/spacer).
- Premium Content Block: when content within a premium-content view is selected in the editor, switch to that view.
- Premium Content Block: fix accidental inversion of the block tabs.
- Remove the unused can_connect_service method
- Reworked the redeem partner coupon component implementation to match latest requirements for post-connection display
- Unroll Twitter Threads: revert endpoint to public.
- Update the path to the extension-availability util function on native mobile, after it has been updated for the web.
- About page: only fetch a11n data when page is active.

## 10.7-a.3 - 2022-02-09
### Enhancements
- Dashboard: the Backup banner CTA on the At-a-Glance page will now be replaced with a "Redeem Coupon" CTA when a partner coupon is detected.
- Dashboard: updated the logic for "Activate a Product" button in "My Plan" to be always visible.
- Payment Block: updated the Payment block Upgrade nudge description to include the plan name that's required to use the block.
- Premium Content Block: remove option to transform a premium content block to a premium content block.
- Premium Content Block: use 'Guest' rather than visitor/Logged-out.

### Improved compatibility
- Internet Defense League widget: Widget deprecation.
- VideoPress: Added title and aria-label to VideoPress iframe embeds for better screen reader support.
- WordAds: deprecate the legacy Ad Widget in favor of the Ad Block when adding new Ad Widgets via the block-based widget editor.

### Bug fixes
- Block Editor: cast selectedPlanId to boolean to remove a "0" character after block upgrade nudge.
- Contact Form: ensure form validation uses the correct variable types.
- Dashboard: fix broken image in plan loading placeholder in "My Plan"
- Tiled Gallery Block: Fix performance issue affecting page views that use the Tiled Gallery.
- Unroll Twitter Threads: ensure that only contributors can access the endpoint to unroll threads.
- Widget Visibility: update to match new user query parameter introduced in WordPress 5.9.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added Jetpack Partner Coupon banner on My Plan page
- Blocks: move plugin registering utility to standalone package.
- Blocks: remove BlockIcon wrapper for multiple blocks.
- Changes the default for the `Match video` setting to `true` for VideoPress videos.
- Dashboard: hide the Scan card on Atomic sites.
- E2E tests: merged Github workflows
- E2E tests: update eslint configuration
- Fixed some new PHPCS warnings.
- Fix potential use of unexisting "allow_download" property in VideoPress media modal
- Init Jetpack 10.7-a.2 cycle
- Moved get-jetpack-data file to js-package/shared-extension-utils and updated imports
- Moved get-jetpack-extension-availability file to js-package/shared-extension-utils and updated imports
- Moved get-site-fragment file to js-package/shared-extension-utils and updated imports
- Moved site-tyoe-utils file to js-package/shared-extension-utils and updated imports
- Removed separate pnpm workspace for e2e tests.
- Removed duplicate docblock for jetpack_relatedposts_returned_results filter and updated $post_id type to int
- Search: move search widget to the search pacakge
- Updated package dependencies.
- Update lock file
- Widget Visibility: switch to using shared js package utility instead of built-in site type check.
- Added a new method to inline styles in the site editor.

## 10.7-a.1 - 2022-02-02
### Enhancements
- Add an AMP-compatible version of the email share button.
- Add transformation from core/buttons to jetpack/recurring-payments block (requires gutenberg >= 11.5.0).
- Business Hours: Add support for color & spacing design tool.
- Changed the plan description for invalid plans and added a Warning message for Premium content blocks with invalid plans.
- Dashboard: update the links used to purchase plans when in Jetpack settings.

### Improved compatibility
- My Community widget: Hide widget from the block inserter and Legacy widget block drop-down menu

### Bug fixes
- Fixed several React warnings shown on the console when SCRIPT_DEBUG is active
- Search: avoid PHP warning when using Search widget.
- Widget Visibility: ensure role and logged in features are available.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added 'jetpack_related_posts_display_markup' filter to update the output HTML of Related Posts module
- Extract Jetpack_Plugins class to its own package
- Blocks: Update block fixture docs for running phpunit tests.
- Build: remove unneeded files from production build.
- Payments Block: remove wrapper around icons.
- Updated package dependencies
- Reduced the data set for the Search Sync tests to speed up the process.
- Update internal logic for rendering Dashboard sections.

## [10.6] - 2022-02-01
### Enhancements
- Contact Info and Markdown Blocks: add color, typography and spacing features.
- Dashboard: support Beta versions of Automattic plugins in plugin cards.
- Search: improve accessibility via headings hierarchy and aria roles.
- Tiled Gallery Block: improve the block so it can be used within the mobile applications.

### Improved compatibility
- Instant Search: synchronize more meta data so the search feature can be used with more third-party plugins.
- Sharing / AMP plugin: avoid adding sharing's CSS on AMP pages when the sharing feature is not active.

### Bug fixes
- Backups: hide backup preparation message for sites without backup.
- Connection: correctly request list of active features so they can be activated on a reconnection.
- Pay with Paypal Block: properly display the card icons below the button.
- Scan: avoid PHP notice when non-admin users access the dashboard.
- Search: Initialize debug bar using correct class
- Widget Visibility: ensure it remains possible to edit visibility for legacy widgets in the block-based widget editor.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add a comment to explain the reasoning behind an empty scss file.
- Change usage of filter_var to filter_input in markdown file.
- Comment: phpcs linting cleanup.
- Cover block: avoid the block's placeholder rendering on top of other blocks.
- Dashboard: update CTAs (wording, layout) in the At A Glance section.
- Fixed development mode prop type warning in UserLicenseActivationNotice component.
- Fix PHPCS sniffs in root classes.
- PHPCS fixes for site verification tools.
- phpcs fixes for the markdown module
- Search: add E2E tests for Customberg
- Search: added E2E tests for the search dashboard
- Updated package dependencies.
- Use new Visitor class for determining IP address.

## 10.6-a.3 - 2022-01-18
### Enhancements
- Embeds: add support for Descript.com embeds.
- Image Compare Block: Add `wide` and `full` alignment options
- Pay with PayPal Block: do not display the block on the frontend if PayPal is misconfigured.
- Stats: add new filter allowing site owners to exclude IP addresses from being tracked in stats.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adds WooCommerce settings to the /v1.4/sites/$site/settings endpoint.
- Changes the default value of woocommerce_onboarding_profile from array( 0 => false ) to array()
- Fix various PHPCS warnings and errors in root classes.
- General: update required node version to v16.13.2
- Subscription Form block: hide custom success message setting for WordPress.com simple sites.
- Update composer.lock
- Update package dependencies

## 10.6-a.1 - 2022-01-11
### Improved compatibility
- Subscription form: update the placeholder color to be the same as the text color of the site.

### Bug fixes
- Donations block: add a missing closing div for the front-end rendering.
- Donations block: don't display the donations block to visitors unless Stripe is connected.
- Donations block: fixed an issue which was invalidating existing blocks if they were edited by non-plan owners.
- Donations block: tweak currency display for the edit control.
- Protect: fixed math fallback's input accessibility and display.
- Subscription form: adding a default line-height to avoid differences using different font-faces on input and button elements

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Dashboard: update the links to different Jetpack features in the dashboard.
- Moved numberFormat component into components js package.
- Refactor PluginDashItem component to be functional and add README.
- Remove use of deprecated `~` in sass-loader imports.
- Search: migrate Classic and Instant Search code to Search package.
- Search: move search dashboard to the search package.
- Social Menu: remove role navigation attribute from nav item.
- VideoPress: change allow_download data path from API (wpcom compat).

## 10.5.1 - 2022-01-24
### Bug fixes
- General: avoid Fatal Errors that may happen during the plugin update process.

## [10.5] - 2022-01-11
### Enhancements
- Print Styles: additional interactive elements are now hidden when printing posts (e.g. Likes, Recommended Posts, Share this).
- VideoPress: add "allow download" option on videos to allow viewers to download the video.
- WordAds: add hook for header ad placement, and allow 'leaderboard' size when displaying an ad widget.

### Improved compatibility
- General: update WordPress version requirements to WordPress 5.8.
- Pay with PayPal: update the name of the script enqueued when using the Pay with PayPal button as to avoid conflicts with other plugins that may use a similar script tag.
- Stats: remove legacy option to display a Smiley face used for the tracking pixel since the pixel is hidden by default.
- VideoPress: classic block embeds with old flash URLs can now be properly converted to VideoPress blocks.
- VideoPress: hide the dedicated VideoPress embed block in favor of Video block.

### Bug fixes
- Cookies & Consents Banner: fix preview in Customizer and block widget editor.
- Dashboard: fix logic that blocked one from enabling searchable features from the Jetpack settings.
- General: prevent an E_NOTICE when running in non-web context.
- Instant Search: ensure the hidden overlay doesn't add whitespace to printed pages.
- Jetpack: activate the default modules when the site has already been connected before plugin activation.
- Jetpack: do not display recommendations during an identity crisis.
- Search: fix styling conflict for Blank Canvas theme.
- Security: PDF embeds now only display a link, to avoid issues with malicious PDFss that may run arbitrary code.
- Settings menu: add Jetpack item for sites with Scan product.
- Sharing Buttons: rely on official sharing buttons only for Facebook share counts.
- Stats: do not trigger views when post is embedded into another site.
- VideoPress: reload embed preview on creation until the video size is known.
- Vimeo Embeds: support more URL formats, such as videos in playlists.
- WhatsApp block: fix country code for Cyprus.
- Widget Visibility: fix "Match All" setting being overwritten on save in the block widget editor.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- AAG upgrade banner: do not display on WoA sites
- Add get_current_plan() to the WPcom_Admin_Menu.
- Admin Page: remove CRM card for now.
- Dashboard: add Jetpack Security Bundle upsell to AAG.
- Dashboard: add new cards to AAG Dashboard for Boost and CRM plugins.
- Dashboard: updates the Apps card on the At a Glance page to display links to the Jetpack mobile apps.
- E2E tests: update readme docs.
- E2E tests renovate: bump dependencies.
- Fix a legacy sync test in PHPUnit 9.5.
- Fix modules using `this` to mean `window`.
- Hide irrelevant menu items for P2 sites
- Instant Search: Add missing translator comments and use ordered placeholders in JS sprintf.
- Janitorial: fix phpcs warnings in multiple widget files.
- Jetpack: provide recommendation step parameter to external package.
- Load the Composer package assets i18n map.
- Switch to pcov for code coverage.
- Sync some E2E deps with the rest of the monorepo to avoid breaking eslint tests.
- Updated package dependencies
- Updated package dependencies.
- Use `@automattic/i18n-loader-webpack-plugin` to remove the hack for Instant Search's lazy-loaded bundle.
- VideoPress: add support for old v.wordpress.com URLs in VideoPress embed block.
- Vimeo: tweak the regex used to fetch the Vimeo videos.
- WordPress.com: identify admin menu dashicons that won't be rendered in Calypso and provide a default icon for them.
- WordPress.com: provide a different support link for sites on the Atomic platform.

## 10.5-a.3 - 2021-12-14
### Enhancements
- Secure Sign On: add filters for the error text when a local user cannot be found for a given WP.com account and for when SSO is disallowed when on a staging site.
- Subscription Block: add 'Success Message Text' to the block settings.

### Improved compatibility
- General: ensure Jetpack options are properly deleted when the plugin is deactivated.
- Media Extractor: add support for alt_text in extract.
- Notifications: remove legacy code supporting IE versions older than 9.
- Pay with PayPal Widget: hide widget from Legacy Widget block.

### Bug fixes
- Contact Form: avoid PHP notices in submitted forms in some cases.
- Internationalization: ensure that all text, including text added via JavaScript, can be translated.
- Milestone widget: fix issue that prevented styles from loading until the widget is saved.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Admin Menu: add support for WPML menu structure.
- ConnectionBanner: allow "icon" prop type to be an element.
- JITM: allow sidebar JITMs marked as dismissible to be dismissed.
- Nav-unification: add a CSS class to the HTML body when nav-unification is enabled.
- Update introductory discount percentages from 40% to 50%, to reflect new pricing structure..
- Use `automattic/jetpack-composer-plugin` to move Jetpack libraries from `vendor/` to `jetpack_vendor/` for i18n.
- [WP.com sites only) Exposes the My Home menu item to all roles

## 10.5-a.1 - 2021-12-07
### Enhancements
- Sharing: hide sharing buttons when printing a post or page.
- VideoPress Block: add adaptive progress bar color settings

### Improved compatibility
- Twitter Timeline widget: Hide widget from the block inserter and Legacy widget block drop-down menu (WPCOM)

### Bug fixes
- Dashboard: hide licensing interface from users who did not link their account to WordPress.com yet, or who are not the main Jetpack connection owner.
- VideoPress: avoid errors when copying and pasting empty video blocks.
- VideoPress Block: maintain the state of different settings panels when reloading the video preview.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Added Jetpack Installer package.
- Atomic Menu: prevent notice for users without access to the plugins menu item.
- Blog Subscription widget: Fix the comment block on the `hide_widget_in_block_editor()` to follow the DocBlock standards
- Build modules with Webpack, so they benefit from our toolchain improvements.
- DIFM: Conditionally hide admin menu and expose is_difm_lite_in_progress in the get site API
- Fix the comment block on the `hide_widget_in_block_editor()` to follow the DocBlock standards
- Rewrote tracks-events.js without jQuery.
- Start an initial full sync if the site is connected when Jetpack is activated.
- Start new Jetpack cycle 10.5-a.0
- Switched Jetpack plugin to always use `s0.wp.com` and `i0.wp.com` for external resources
- Updated package dependencies.

## [10.4] - 2021-12-07
### Enhancements
- Connection: additional messaging for both connection and disconnection flows.
- Dashboard: add option to add Jetpack product using a license key.
- Publicize: enable the RePublicize UI in the block editor.
- VideoPress: add captions and subtitle support.

### Bug fixes
- Custom CSS: disable CSSTidy shorthand optimizations to prevent block validation issues.
- Dashboard: hide license activation route if user is not linked and connection owner.
- Search: avoid fatal errors when the feature is inactive, but Extra Sidebar Widgets are active.
- Sharing: ask search engines to not index pages with sharing query string.
- VideoPress: fix various validation errors.
- VideoPress: keep expanded/collapsed state of settings panel when reloading video preview.
- Widgets: allow customizer preview to show widget visibility rules properly.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Avoid generating unused assets in the static-site-generator builds.
- Build: remove obsolete package gulp task.
- Bump stat on plugin installs.
- Colors: update Jetpack Primary color reference to match latest brand book.
- E2E tests: Migrate from Jest to Playwright test runner.
- Expose site intent from get site API to show different content in the future.
- Fixed an issue with the mobile nav unification menu caused by fixing the collapse.
- Fixed nav-unification on lower resolutions for wp-admin.
- Fixes the URL of JITMs rendered in the unified sidebar when an absolute URL is given. This only affects WP.com sites.
- JITM: Add ability to sideload Jetpack Boost and Backup plugins.
- Made admin menu API tests compatible with WPCOM environment.
- Refresh the site's modules and settings after successful product activation.
- Search: forward wpcom/v2/search request to search package rest controller.
- Search: Migrate more helper classes to package.
- Search: update jetpack-search and search package versions
- Sharing: update to use Recaptcha's modern key names.
- Switched external media API tests to short-circuit API calls before they're being dispatched.
- Updated package dependencies.
- Update filenames of Webpack-built files.
- Use correct user capability for the Inbox menu item in Nav Unification
- Uses the Connection Initial State for the React app

## 10.4-a.9 - 2021-11-23
### Enhancements
- Dashboard: add option to add a license key via the Jetpack dashboard.
- Verification tools: remove old interface in the Tools menu, in favor of the newer settings in the Jetpack dashboard.

### Bug fixes
- Stats: remove ASCII art from the tracking pixel's alt attribute, to improve accessibility.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add consumer_slug config to webpack
- Ensure that a new object references are created after the API request.
- Fixed admin menu tests on WP.com
- Gist unit tests: refactor to simplify and make future maintenance easier.
- Manually dismiss license activation notice when license activated.
- Remove the Connection UI activation.
- REST API Return user ID for comment author if present
- Skips redirect tests for admin menu in wpcom environment.
- Updated package dependencies.

## 10.4-a.7 - 2021-11-17
### Enhancements
- Podcast Player block: add 'jetpack_podcast_helper_tracks_quantity' filter to control number of tracks fetched. Deprecate the 'jetpack_podcast_helper_list_quantity' filter.

### Bug fixes
- VideoPress: fix VideoPress load for old videos in Gutenberg
- SSO: fix button content alignment for small screens

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adding My Jetpack
- Update phpunit tests so they can be executed again on wpcom without fatal errors.

## 10.4-a.5 - 2021-11-16
### Enhancements
- Dashboard: display a notice when you have unactivated product licence keys linked to your WordPress.com account.
- Likes: refactor Likes in posts to improve performance and avoid loading additional libraries.
- VideoPress: add handles to resize the Video Block in the editor.

### Bug fixes
- Dashboard: fix some layout and display issues in the Recommendations panel.
- Dashboard: ensure plan information is properly displayed when using Backup and Security plans.
- Instant Search: restore filter query string functionality.
- VideoPress: reload block when updating video rating in the editor, and ensure rating meta data is updated.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Allow /sites/$site/external-media/copy/pexels to insert post meta data
- Change the way we interact with RNA Connection Screen.
- Don't set Webpack's `output.pathinfo` in production builds.
- Fix some code where the minifier loses the translator comments.
- Nav Unification: map new Site Editor location from Gutenberg 11.9 to Calypso
- Nav Unification: Display the stats sparkline on WP Admin for Atomic sites. This fix only affects WP.com sites.
- Updated package dependencies.
- Update link for Backup and Security product cards to point to checkout for new real-time products
- Use monorepo `validate-es` script to validate Webpack builds.

## 10.4-a.3 - 2021-11-09
### Enhancements
- Publicize: always add an Open Graph image alt text if an Open Graph image is present.
- VideoPress: do not display thumbnails in the media library, in the WordPress.com dashboard.

### Improved compatibility
- Contact Info and Map widget: hide widget from the block inserter and Legacy widget block drop-down menu.

### Bug fixes
- Block Editor: avoid issues when searching for free Pexels images via Jetpack's External Media feature.
- Contact Form: prevent multiple button clicks from submitting multiple form submissions.
- VideoPress: display "File Name" in the Media Library.
- VideoPress: display all video meta immediately after upload. A page refresh is no longer needed to view VideoPress-specific fields.
- VideoPress: no longer play videos in the background when the Media Item modal is closed in the media library.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Display Nav Unification Quick switcher in edit.php?post_type=post page for sites with Nav unification enabled.
- E2E tests: cleaned up some unused dependencies
- E2E tests: remove jest setup in favor of e2e-commons setup file
- E2E tests: update docs
- Fixed Jetpack Dashboard submenu highlight for the Settings page for sites with Nav unification enabled.
- Fix PHP 8.1 deprecation warnings.
- Nav Unification: Removes the `preferred-view` param from the URL after changing the preferred view. This fix only affects WP.com sites.
- Nav Unification: Replaces the AJAX request for changing the preferred view with a direct server request to bypass security restrictions enforced by some browsers. This fix only affects WP.com sites.
- P2: Hide Inbox admin menu link on all P2s.
- Publicize: handle plan upgrade considering feature availability, whether the nudge is enable, and post status
- Search: Migrate helper classes to Search package
- Unit Tests : Update Full Sync tests to align with limitation on users that are synced.
- Updated package dependencies
- Update webpack build config.

## 10.4-a.1 - 2021-11-02
### Enhancements
- Publicize: update the interface and include a profile picture for each service.

### Bug fixes
- Image CDN: ensure that Wikipedia URLs are not served via our image CDN.
- Publicize: make the default publicize social media message blank.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Allow /wp/v2/sites/1234/batch endpoint to process widget updates
- E2E tests: update pnpm commands to use new tunnel wrapper script
- Fix `@covers` directives in various tests.
- Publicize: check feature chen hitting publicize endpoint
- Publicize: show/hide main toggle control depending on post state (published)
- Search: hide Calypso Jetpack Search menu item for Atomic sites.
- Set `convertDeprecationsToExceptions` true in PHPUnit config.
- Updated package dependencies.

## [10.3] - 2021-11-02
### Enhancements
- Dashboard: add a new screen to provide more information about the VideoPress feature.
- Dashboard: optimize the size of all product images displayed in the dashboard, to improve overall performance.
- Instagram Widget: improve the connection flow when the widget has not been connected to WordPress.com yet.
- Map Block: Add address attribute to the block.
- Social Icons Widget: Added Strava icon to Social Icons Widget.
- Stats: add information about the VideoPress feature at the bottom of the page.
- VideoPress: add tooltips to video block settings in the block editor.
- VideoPress: remove X-18 rating from the block settings.

### Improved compatibility
- Contact Info & Map widget: allow transforming this widget into a block in Block-based widget editor.
- General: ensure that no notices are output when Jetpack is used alongside plugins that modify the output of core comments.
- VideoPress: improve handling of Video files when using a third-party video player.

### Bug fixes
- Dashboard: ensure feature cards display the right information when the site uses Jetpack's Offline mode.
- Dashboard: fix the display of currencies to be based on user WordPress.com preferences.
- Markdown: add title attributes to footnotes to improve accessibility.
- Publicize: fix visual issue when the panel shows in the pre publish step of the post.
- Stats: remove extra request to WordPress.com that occurs when the stats feature is first activated.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add Tracks events when clicking or viewing upgrade buttons on the At a Glance page
- Adjust test which relies on the "remoteRegister" XMLRPC method now being registered by the Connection package
- Changed the class variable to a const
- Deprecate `jetpack_is_atomic` for the new Automattic\Jetpack\Status\Host->is_woa_site() function.
- Displays realtime backups in AAG for tiered backup products (Not yet user facing)
- E2E tests: renamed test
- Make the Backups only settings card show for tiered backup products (not yet user facing)
- Moves Add New (plugin) submenu to the top (valid only for Atomic sites).
- PHPUnit tests will now catch `exit` calls, instead of exiting PHPUnit.
- Publicize: add useSharePost() hook
- Publicize: clean and tidy code
- Publicize: do not disable message text control when RePublicize is enabled
- Publicize: Handle properly error handling when publizicing
- Removed filters from Jetpack that were used to test the Inbox menu prior to its official release.
- RePublicize: add Share Post button
- RePublicize: enable/disable feature according to the site plan
- Update "Appearance > Widgets" and "Appearance > Menus" links back to classic wp-admin destination for Atomic and Simple sites.
- Updated package dependencies
- Updates the display of Jetpack Backup storage amounts. (Not yet user facing.)

## 10.3-a.3 - 2021-10-19
### Enhancements
- Dashboard: add a new view that shortly summarizes available Jetpack products and facilitates the purchase process.
- Publicize editor settings: refactor, improve layout and wording in preparation for the addition of RePublicize.
- Stats: remove some upgrade notifications.
- Subscriptions: add an option to transform the Legacy Subscription Widget into a Subscription Block in the new block-based Widget editor.
- WordAds: update handling and setting CCPA related cookies.

### Improved compatibility
- VideoPress: avoid video upload issues when other plugins modify WordPress' API fetching features in the block editor.

### Bug fixes
- Dashboard: fix the connection flow for non-admin users.
- External Media block options: fix a bug where the external media modal collapsed on larger screens and did not leave enough whitespace.
- Instant Search: fix translations not available for minified Instant Search Modal assets.
- Widgets: fix styles of the Milestone widget fields.
- VideoPress: add a "cover" option to the VideoPress iframe and shortcode to handle video resizing to its container.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Blocks: update how block editor plugins are loaded.
- Build: do not include Instant Search Settings raw files in production build
- E2E tests: move search helpers from e2e-commons to plugin e2e checks project
- E2E tests: named exports for pages
- Fix spelling of 'deprecated' in pnpm tasks
- Flag for weekly Atomic releases ("dev-releases" in composer.json).
- General: remove numerous long-deprecated functions.
- Improve e2e tooling for better support from other plugins making use of the Jetpack e2e framework
- Masterbar: update default link in Upgrades > Plans to "Plans" instead of "My Plan".
- Remove "download" mentions from the VideoPress share option
- Sharing: hide sharing buttons on password protected posts unless password provided.
- Updated package dependencies.
- WordPress.com API: add site_owner to sites API endpoint.

## 10.2.1 - 2021-10-19
### Enhancements
- VideoPress: improve the display of upload errors in the Media Library and the block editor.

### Improved compatibility
- VideoPress: avoid video upload issues when other plugins modify WordPress' API fetching features in the block editor.

### Bug fixes
- Dashboard: fix the connection flow for non-admin users.
- Instant Search: fix translations not available for minified Instant Search Modal assets.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Init the identity-crisis package using the Config package
- Update Sync Unit Tests to reset settings modified during tests.

## 10.3-a.1 - 2021-10-12
### Enhancements
- Instant Search: always show the save button on the mobile view of the Search Settings dashboard.
- Secure Sign On: add new filter allowing one to customize the explanation displayed next to the SSO button.
- VideoPress: improve the display of upload errors in the Media Library and the block editor.

### Improved compatibility
- Jetpack Backup: improve the display of the different plugin menus when using both Jetpack and Jetpack Backup.
- Social Icons Widget: deprecate widget and offer the option to transform into a Social Links block.

### Bug fixes
- Calendly block: fix the preview in the block inserter.
- Eventbrite Block: improve the event URL detection and avoid errors when using links without an event ID.
- General: avoid PHP notices that may happen when installing the plugin.
- Instant Search: fix the display of filters when there are no results to display for a query.
- Instant Search: fix the preview of the infinite scroll option in the Search Settings dashboard.
- Instant Search: reduce browser history noise as search is being typed in the form.
- Publicize: refresh connections only when the post publishes.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add Publicize Share POST endpoint
- Open Jetpack plugin sidebar by default when URL includes query param.
- Correct AMP validation errors.
- Publicize: use post metadata to store publicize data
- Add a wpcom menu item linking to wordpess.com/woocommerce-installation/
- Add click tracking for Widget Visibility
- Added an admin notice to media-new.php notifying the user that videos uploaded here will not be sent to VideoPress.
- Allow empty string in message parameter.
- Bump the RNA API version.
- E2E tests: extract shared e2e tools
- E2E tests: updated dependencies
- Embed block: Add native version of index file to control the available variations.
- Exclude `vendor/` from code coverage.
- Init Jetpack 10.3 release cycle.
- Init the identity-crisis package using the Config package
- Nav Unification feature flag check. It only affects WPCOM Atomic sites.
- P2: Conditionally hide Pattern admin menu items for hubs/spaces
- Remove "beta testing" item from the menu for all users
- Updated package dependencies
- Update Jetpack 10.2 to-test.md
- Update Sync Unit Tests to reset settings modified during tests.

## [10.2] - 2021-10-05
### Enhancements
- Contact Form: add filter to allow customizing email headers.
- Contact Form: add two filters to improve anti-spam functionality.
- Related Posts: enable lazy loading for images.
- Search: improve filter label formatting for longer text entries.
- Search: title customization improvements.
- SEO Tools: add "Archive Title" option for custom archive page titles.
- SmartFrame Embeds: add support for SmartFrame embed using URLs, embed code, and shortcodes.
- VideoPress: add new VideoPress product and enables VideoPress to be used for free for 1 video upload.
- Widgets: add visibility settings to widgets using the block editor, under the advanced section of the sidebar.

### Improved compatibility
- External Media: update verbiage around Google Photos to improve compatibility with their UX guidelines.
- Instagram Widget: remove from Legacy Widget block.
- Publicize: replace native text-area with custom/core-based component.
- Search: as IE11 support was removed in Jetpack 10.1, remove an IE11 polyfill.
- VideoPress: file url field now displays the HLS playlist if one was generated. The fragmented mp4 file is not meant to be played on its own. MP4 file will only be displayed as the video url if it was created prior to the HLS update.

### Bug fixes
- Contact Form: make sure the set height of the Spacer block nested inside a Contact Form block is respected.
- Custom Content Type: improve the performance of the Testimonial CPT.
- Dashboard: improve the performance of the query used to display Anti-spam stats.
- Embeds: add allow-popups permission to Google Calendar embed so that links internal to the iFrame will open.
- Publicize: ensure the custom excerpt is used when sharing to Facebook.
- Publicize: improve refreshing connections list.
- Related Posts: avoid errors if main div is not in the DOM.
- Search: ensure Safari input clear button is hidden.
- Search: ensure translations are available for lazy-loaded payloads.
- Search: fix dashboard buttons too big on Safari.
- Sharing: fix the icon position in icon-only button style.
- Shortcodes: remove Hulu from available embeds.
- Slideshow: fix fade transition background.
- Theme Tools: remove unnecessary extra Social Menu added in the Twenty Twenty theme.
- VideoPress: fix a bug related to deleting VideoPress videos.
- Widgets: fix a conflict between various Jetpack blocks and some WordPress core legacy widgets.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add back skipped tests checking the Screen Options functionality of Nav Unification.
- Add wp-block-button\_\_link to the button on the subscription widget.
- Admin menu: improve security by sanitizing return value of get_current_screen function.
- Dashboard: do not display Jetpack version on WoA sites.
- Dashboard: show the Connect button on the Media card in site-only mode.
- Disable webpack's concatenateModules optimization, it can break WordPress's translation extraction.
- E2e tests: fixed logged Jetpack version.
- E2E tests: fixed stacktrace sometimes missing from Slack notification.
- E2E tests: generate application password at environment start.
- E2E tests: include Github commit SHA in Jetpack version for local dev sites.
- E2E tests: make sure videos are saved for all opened tabs.
- E2E tests: support user mentions in Slack based on report name and branch name.
- Fix failing phpunit test on multisite installation.
- Fix tests after WordPress backported polyfill stuff to WP 5.7 and 5.8.
- Fix typo in Jetpack ad banner.
- Improve Mailchimp test stability.
- Move analytics library into a package.
- Move the Jetpack stats widget for the WordPress dashboard into its own class.
- Multisite settings: remove old commented out code and fix PHPCS linting errors.
- Publicize: plugin to the proper extension folder.
- Publicize: re-implement main form, add React hooks.
- Refactor extract() usage used in the monorepo.
- Remove ajax callback for Tracks within the Jetpack plugin since it is set up in jetpack-tracking library.
- Remove Custom CSS placeholder text to stay in sync with wpcom. The placeholder was only displaying on Simple Sites.
- Replace `page` library with equivalent plain JavaScript.
- Search: remove @wordpress/interface dependency for new configurator.
- Sharing: refactor sharing plugin, replace HOC with hooks.
- Skip test_get_user_connection_data_with_connected_user for multisite.
- Updated Google Photos logo and icon.
- Updated package dependencies.
- Updated scss files for sass division deprecation.
- Update `copy-webpack-plugin` dep.
- Use `[contenthash]` in Webpack chunk names for better long-term caching.
- VideoPress: can now be managed on the Modules page for any plan type.
- VideoPress: update the edit icon design in the VideoPress block toolbar.
- Widget Visibility: Restrict to top level blocks in each widget.
- WPcom: added a new "Inbox" menu item in the left side menu, just after Upgrades item. Only visible for wpcom and atomic sites.
- WPcom: fix various shortcode rendering in notifications.

## [10.1] - 2021-09-07
### Major Enhancements
- Search: add a Gutenberg powered customization interface.

### Enhancements
- Carousel: photo info and comment sections stay open once toggled on.
- Carousel: show image info icon even if Exif metadata option is off.
- Carousel: use photo description as caption if caption and title fields are blank.
- Form Block: scroll to subscription message after submitting the form.
- Jetpack Assistant: introduce a new "Product Suggestion" step to inform new users of relevant Jetpack services.
- Search: greater theme compatibility, including label coloring and custom checkbox margins.
- Search: improves handling of breadcrumb display.
- Search: visual, functional, and accessibility improvements to new wp-admin section and customization interface.
- Secure Sign On: remove additional redirect during sign in process.
- Shortcodes: allow wrapping quizzes together with the Quiz shortcode.
- Spotify Shortcode: add lazy loading support.
- Stats: add the ability to collapse the nudges UI.
- Tiled Gallery Block: ensure it can be used when in Offline Mode.
- Widget Visibility: rename taxonomy label "All Pages" in dropdown.

### Improved compatibility
- Browser Compatibility: allow use of new JavaScript features not supported by Internet Explorer 11.
- Image CDN: added support for the WEBP format.
- Mailchimp Block: updates terminology to use "Audience" instead of "Lists".
- Media: allow ZIP files to be uploaded to sites via WordPress.com.
- Related Posts: allow shortcodes in Related Posts titles.

### Bug fixes
- Blocks: fix HTML markup of buttons added to blocks.
- Carousel: fix a bug that changes the cursor to a pointer over all nested blocks.
- Carousel: fix bug preventing user from swiping in gallery when images are configured to link to Attachment Page.
- Carousel: hide UI controls in the carousel for single images.
- Contact Form: disable the Block Editor for contact form submissions.
- Custom CSS: ensure that short CSS is added inline instead of via an external file.
- Dashboard: add a new message to the backup card if the site is too new to have an accurate status.
- Dashboard: ensure that the image CDN does not get enabled by default when using the Site Accelerator toggle while in Offline mode.
- Facebook Page Widget: fix a bug that prevented widget from being added in the wp-admin widget editor.
- Form Block: fix form button alignment in editor.
- Instant Search: ensure box-shadow and text-shadow aren't applied to search buttons.
- Search: fix search widgets not saving in block widget editor.
- Search: fix various issues with scrolling on both desktop and mobile devices.
- Search: fix wrapping issue on super wide screens.
- Search: hide search sub menu on site disconnection.
- Search: improve style specificity for result highlights in Customberg.
- Slideshow Block: fix intermittent issue where next/prev buttons sometimes don't respond to clicks.
- Social Icons: fix being unable to remove icons from widget.
- Social Icons Widget: fix issue in wp-admin widget editor where icons don't save on refresh.
- Stats: allow better translations of page view counts in the Stats widget.
- Video Block: fix resizing so that video block doesn't display black bars on the sides.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Adapt the test to recent changes to connection banner.
- Add additional event properties to woocommerceanalytics_product_checkout and woocommerceanalytics_product_purchase events.
- Adds a navigation link to Beta Testing page for WPCOM sites.
- Add wordpress/babel-preset-default package for use by Instant Search customization.
- Add `wpcom_is_fse_activated` to sync list.
- Blocks: fixes previews in block editor by working around incorrect Calypso build configuration
- Bump changelogger version.
- Carousel: Replace color CSS with CSS variables to simplify theming.
- Classic views are now forced for Customizer screens (WP.com only).
- Connection: remove in-place connection for secondary flows.
- Correct REQUEST_URI checking to work for wp.com as well as .org endpoints.
- E2E tests: add option to pass test report name in Slack notifications.
- E2E tests: add tests prerequisites abstraction.
- E2E tests: clean-up wp-env leftovers.
- E2E tests: don't throw when get debug log from docker fails.
- E2E tests: Expect `jetpack docker exec` to pass through exit statuses.
- E2E tests: fix mailchimp tests failing after a button label change.
- E2E tests: fix missing action for e2e on atomic workflow.
- E2E tests: fix PayPal block fields not getting filled.
- E2E tests: fix selector for block editor search field.
- E2E tests: optimize specs prerequisites.
- E2E tests: run tests against an arbitrary site.
- E2E tests: scheduled test runs on atomic test site.
- E2E tests: send report name for atomic test runs.
- E2E Tests: switch to Jetpack Docker.
- E2E tests: temporarily disable plugin updater test.
- E2E tests: use Allure test steps for better reporting.
- Fix broken SSO sync test.
- Fix Mailchimp test.
- Fix some issues in Docker cli.
- Fix submenu positioning issue for Nav-Unification in WP-Admin.
- Improve test robustness and tooling for extensions.
- Init Jetpack 10.1 release cycle.
- Integrate RNA connection screen into the main connection flow.
- Jetpack 10.0: update beta testing instructions.
- Masterbar: show Beta Testing link on Atomic Sites and hide it on P2.
- Move API calls to jetpack-api package.
- Move a test out of Jetpack's test init.
- Move Jetpack-specific JS test init into Jetpack's test init.
- Multi-site: list sites will show based on current network id.
- Related Posts: Fix issue with dequeueing scripts and styles.
- Rename a generated js file to avoid triggering an outdated minifier on WordPress.com's cdn.
- Responsive Videos: account for newer embed block format when detecting videos in post content.
- Search: Backports Customberg babel configuration from WordPress.com.
- Search: Fix search E2E test failure caused by new block widgets in WP 5.8.
- Updated package dependencies
- Updated product slugs for new/imminent real-time Backup and Security products.
- Update Jest dependencies to fix Jetpack JS tests.
- Update to latest webpack, webpack-cli and calypso-build.
- Upgrade to Webpack 5.
- Use Node 16.7.0 in tooling.
- Widget Visibility: fix undefined property reference.
- WordPress.com REST API: Add new field to comment endpoint response.

## [10.0] - 2021-08-03
### Enhancements
- Carousel: add JS-based smooth scroll behavior for the footer buttons.
- Carousel: on image zoom, fade out controls. Fade them back in when sized back to original, or the slide is advanced.

### Improved compatibility
- Carousel: add a Swiper JS param to prevent interaction on the carousel while transitioning between slides.
- Map Block: ensure theme styles do not override map button background colors.
- Search: remove required attribute from search inputs.

### Bug fixes
- Carousel: fix carousel title formatting to prevent issues with quote conversion.
- Comments: fix subsequent commenting when using a social profile.
- Contact Form Block: remove specific form colors to prevent theme style clash.
- Instant Search: fix visual glitch on breadcrumb in Firefox.
- Instant Search: make sure ?s= is set when using filter links.
- Like Button: add title and aria-hidden attributes to the Like button iframe.
- OpenTable Block: fix input width when used in block editor.
- Publicize: avoid PHP notices in edge-cases where no info about a post can be found.
- Search: fix notice issue with WP 5.8's widget editor.
- Select Dropdown Component: add content-box box sizing to prevent global box-sizing conflict.
- SEO Tools: ensure functions are loaded before API endpoint attempts to use them.
- Tiled Gallery: fix blurry display of images much wider than they are high.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add admin / frontend CSS files to the build watcher.
- Add event tracking for the Dashboard Quick Switcher.
- Add field for Zendesk meta in /sites/id for Jetpack sites.
- Add jetpack_connection_active_plugins option in JSON API site endpoint response options.
- Add tracks event when the Stats page upgrade nudges are displayed.
- Add upgrade nudges to the Site Stats page.
- Admin menu: move site editor menu item and add beta badge.
- Comments: refactor jQuery usage.
- Development: soft-fail if Jetpack is not built.
- Dev Tools: add list items to the Dev Tools card for new Backup and Security products.
- E2E tests: add listeners for page errors and request failed.
- E2E tests: require local node to match one defined in package.json file.
- Fail build if the php:module-headings step fails.
- Heartbeat: calculate media library size.
- Init 10.0 release cycle.
- Modules: include all module info in the module-headings.php file during the build step.
- Move connection/data endpoint to Connection package.
- Move site disconnection endpoint to Connection package.
- My Plan: recognize and display new Backup, Security plans.
- Nav Unification: ensure on pageload that the active menu item is keyboard focused in nav unification so its consistent with Calypso.
- Nav Unification: fix the condition that disables Nav-unification when SSO is disabled and the admin-menu class is overridden in jetpack_admin_menu_class filter.
- Plans: add slugs for new real-time Backup and Security offerings.
- Search: add footer for search dashboard.
- Search: add instant search upsell nudge for Business plan.
- Search: add mocked legacy search interface for admin page.
- Search: add scaffolding for Gutenberg-enabled Customizer (Customberg).
- Search: add search setting dashboard with toggle controls.
- Search: add widgets editor and search customizer buttons for search admin page.
- Support coming soon v2 sites with the coming soon badge in the admin menu.
- Update contributor list.
- Update package dependencies.
- WoA: add security nav item to the Atomic admin menu only if the site has the security-settings feature.
- WoA: fix My Sites navigation in WP-Admin for Atomic sites with SSO disabled (and nav-unification disabled).
- WoA: force Calypso interfaces for Atomic sites that have Jetpack SSO disabled.

## 9.9.1 - 2021-07-20
### Enhancements
- Carousel: improve carousel icons.

### Improved compatibility
- Carousel: ensure that arrows look and work correctly in right-to-left languages.

### Bug fixes
- Carousel: prevent comments indicator from bumping icon width of comments button.
- Carousel: CSS tweaks to ensure text and comment loader spinners dislay correctly in dark and light theme views.
- Carousel: ensures caption is shown in carousel images.
- Carousel: ensure carousel CSS doesn't override other non-Jetpack carousel styling.
- Widgets: allow the use of widget visibility conditions in gutenberg based widget editing.
- Widgets: ensure block previews display in customizer for multiple blocks.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Updated package dependencies.
- Compatibility: adds support for block_editor_settings_all when running WordPress 5.8 or higher.
- WordPress.com Block Editor: do not use in the upcoming Block-based Widgets Editor
- Nav Unification: stores the preferred view after a page switch using the new WP.com quick switcher
- Symc: update Sync tests to include case for jetpack_sync_settings options.

## [9.9] - 2021-07-06
### Major Enhancements
- Carousel: improve carousel usability, performance, accessibility, mobile friendliness.
- Carousel: improve stability, fixes multiple bugs.

### Enhancements
- Blocks: additional automated tests to improve reliability.
- Carousel: Add comment indicator icon to carousel comments icon.
- Dashboard: provide more useful information and an option to contact support when there are display issues in the Jetpack dashboard.
- Editor: added Social Preview panel to the pre-publish sidebar to increase visibility.
- Instant Search: improve modal animation and transition speed.

### Improved compatibility
- Blocks: make sure connection notices in blocks work with the widget and customizer block editors.
- Carousel: Ensure refactored carousel is compatible with Twenty Nineteen theme styles.
- Full Site Editing: disable admin bar in Jetpack notifications to prevent keystroke hijacking in the Site Editor.
- Podcast Block: Ensure compatability with latest version of Gutenberg plugin and WordPress 5.8.
- Search: improve Search Widget compatibility with WordPress 5.8 widget editor.
- Shortcode Embeds: enable compatibility with WordPress' "Lazy Loading".
- Site Logo: improve compatibility with WordPress 5.8's new Site Logo block.
- Slideshow Block: update icon.

### Bug fixes
- AMP: Fix top AMP ad unit from being cropped on mobile devices
- Blocks: GIF block supports the widget editor and customizer preview pane.
- Carousel: Fix intermittent issue with unresponsive prev button.
- Carousel: Fix image quality on carousel zoom.
- Carousel: Set pagination font weight to normal to avoid conflicts with theme styles.
- Carousel: disable transitions on prev/next images to prevent flash effect on pinch, zoom and swipe.
- Custom CSS: allow leading decimal zeros.
- Inline PDFs: Fix height of PDF embeds for greater theme compatability.
- Instant Search: ensure alt text does not contain mark element.
- Instant Search: fix render-breaking typo for Expanded search results.
- Instant Search: prevent overlay from opening when composing text using an input method editor for Chinese, Japanese, Korean, and Indic languages.
- Instant Search: prevent theme from overriding modal close button styles.
- Instant Search: show correct count for paginated results.
- Payments Block: prevent hiding block configuration instructions when block is nested.
- Shortcode Embeds: correctly handle YouTube URLs that include a start time.
- Story Block: improve navigation, fix issues with long press to pause and exiting story on last tap.
- Widgets: avoid PHP notice when using the Milestone Widget within the upcoming widget management screen in WordPress 5.8.
- WordPress.com API: properly allow requests to upgrade a plugin outside of autoupdates.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add 'purchasetoken' query param to all url's leading to checkout for allowing logged out purchases on WordPress.com.
- Added a Dashboard Switcher in screen options so that WordPress.com users can switch between WP Admin & WordPress.com screens.
- Added a nudge for Atomic and WPCOM that is loaded in Customizer's "Additional CSS" section.
- Added display_embed and rating properties from VideoPress in the update and get media API endpoints.
- Add support for choosing a preferred view on individual screens accessed from the WP.com sidebar menu
- Add support for multi site search results for p2 theme.
- Add Sync Unit Tests.
- Add two jetpack/v4 endpoints to retrieve and delete a site's purchase token.
- Admin menu: Register Calypso settings pages as independent submenus
- Admin Page: Modularize Redux initialization into a separate helper class.
- Bump jetpack-backup package version.
- Business Hours Block: refactor PHP server-rendered fixture test to use parent class.
- Change redirect library to accept any parameter.
- Change the main connection flow and choose between in-place or Calypso flows only after the site registration.
- E2E test reports: send more information about PR to test reporter.
- E2E tests: add missing direct dependencies, and remove a few unnecessary ones.
- E2E tests: add test report in Slack notification.
- E2E tests: attach video recordings to test reports.
- E2E tests: change build and E2E tests to use pnpm rather than yarn.
- E2E tests: do no save videos for passed tests.
- E2E tests: fix tunnel log not being written.
- E2E tests: remove call to missing function.
- E2E tests: trigger workflow dispatch to generate test reports.
- E2E tests: updated readme with reporting info.
- E2E tests reports: send PR number to test reporter.
- Edit User: hide profile fields ( First Name, Last Name, Display Name, About, Email, Website ) for WordPress.com users. These fields can be edited in WordPress.com from user account settings.
- Extract JetpackLogo component into RNA Components package.
- Fix building with calypso-build 6.5.0.
- Fix the Jetpack menu settings link on Atomic sites.
- Handle blavatar_url case for story playback site icon.
- Identity Crisis: Replace the usage of Jetpack_IDC with Identity_Crisis.
- Init 9.9 release cycle.
- Instant Search: prevent standard sidebar widgets showing in the search modal sidebar when switching themes for WPCOM sites.
- Instant Search: support for searching by group id
- Migrate identity-crisis/migrate and identity-crisis/confirm-safe-mode endpoints to Identity Crisis package.
- Modified swiper to use svg icons on carousel instead of font icons
- Move connection/owner endpoint to Connection package.
- New "disconnect" route to open the "Disconnect" modal.
- P2: Conditionally hide admin menu items for hubs/spaces.
- Plugins Modify endpoint now supports per plugin locks.
- Publicly includes whether the site is a WP.com Atomic one as part of the Sites API.
- Remove jetpack_idc_disconnect hook as functionality has been migrated to packages.
- Remove premium theme info.
- Removes dashboard switcher from index.php to improve parity with Calypso.
- Remove unneeded "test-spelling" script with a vulnerable dependency.
- Repeat Visitor Block: Add JS and PHP block fixture tests.
- Replace hardcoded redirect link to use the library instead.
- Search: Modularize Customizer and DOM integration.
- Search: Prepare application for Gutenberg customization.
- Search: Use aliased Preact imports.
- Story block: Fix (server-side) rendering of external stories.
- Sync tests for get_objects_by_id implementation for themes.
- Sync Unit Test for options get_objects_by_id.
- Sync unit tests for get_object_by_id methods in Updates module.
- Temp: Remove sync tests to unblock dev.
- Unit Tests for Sync constants.
- Update lock file.
- Update package dependencies.
- Updates To Test file for 9.9 beta
- Update Sync test_get_post_types_method test.
- Update the webpack configuration for extensions to prevent JS conflicts with other plugins.
- VideoPress: do not allow video files in WoA sites with Free plan.

### General
- Jetpack now requires WordPress 5.7 in anticipation of WordPress 5.8 coming later this month.

## 9.8.1 - 2021-06-08
### Bug fixes
- Carousel: avoid JavaScript errors when trying to load the Carousel view when logged out of your WordPress site.
- Related Posts: avoid squished images when image height isn't defined.
- Story Block: allow multiple stories per post.
- Story Block: allow selecting additional media items in media picker instead of only replacing the existing selection.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Obtain lock before performing autoupdates.

## [9.8] - 2021-06-01
### Enhancements
- Contact Form: the "Feedback > Export CSV" submenu entry has been removed. The export functionality is still available in "Feedback > Form Responses".
- Form block: allow replacing the "Message Sent" heading with custom phrase.
- Instagram Reel: add oEmbed support for Instagram Reel posts.
- Instant Search: add 'open when visitor submits the form' overlay trigger.
- Instant Search: apply configured highlight color to text highlights.
- Site Verification Tools: adds an option for Facebook domain verification.
- Story Block: add new block that enables you to use photos and videos to create engaging and tappable fullscreen slideshows.

### Improved compatibility
- Blocks: ensure blocks are compatible with upcoming Full Site Editor feature.
- Blocks: ensure tiled gallery and slideshow blocks do not output invalid CSS when used with AMP plugin.
- Dashboard: hide Settings page for non-admin users when in site-only connection.
- Instant Search: ensure search input is the correct width if an input max-width has been specified in the theme.
- Related Posts: add height attribute to post images for better compatibility with page performance analysis tools.
- Related Posts: avoid Fatal Errors when using plugins that may interact with WordPress' customizer in specific ways.
- SEO Tools: ensure Jetpack SEO does not conflict with SEOPress.
- Story Block: Improve accessibility and resolve z-index issues when playing in fullscreen.

### Bug fixes
- Carousel: harden fetching comments in Carousel view.
- Contact Form: remove double quotes from names in email headers to improve compatibility with different emailing solutions for WordPress.
- Dashboard: display the Sharing settings tab when editors only need to customize Publicize settings for their own account.
- Dashboard: do not display Protect card for non-admin users while in site-only connection.
- Dashboard: do not show multiple connection prompts in the Publicize settings card.
- Dashboard: ensure connected user details properly displayed.
- Dashboard: ensure that the Jetpack settings page can be accessed when using Jetpack's Offline mode.
- Fixed regression introduced in posts page icon notification WP-Admin edit.php page.
- General: ensures that the send_auth_cookies filter is respected.
- Instant Search: don't photon-ize SVG images as they're not supported by Photon
- Instant Search: fixes for design conflicts.
- Instant Search: prevent standard sidebar widgets ending up in the search modal sidebar when switching themes.
- Social Previews: don't show duplicate buttons when a featured image is selected.
- Stats: fixes the date used to fetch the Top posts in the Top posts dashboard widget.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Add an API function to get hub a P2 hub id.
- Add a way to connect E2E sites headlessly
- Add REST API v2 endpoint for editing transients.
- Adds Advanced General menu item that points to WP Admin regardless of whether the Advanced Dashboard toggle is enabled or not.
- Add upsell nudges in sidebar for WordPress.com users.
- Add userless and classic connection tests
- Admin Pages: prompt connect instead of upgrade when WordPress.com account is not connected
- Business Hours Block: Add server rendered PHP fixtures test.
- Calendly block: add target existence check before running init scripts
- Changing the WPCOM subscription email control type from 'text' to 'email'.
- Clicking the Write button in masterbar will now use WP Admin block editor.
- Comment: Story block: Add more media options to choose from in the editor
- Comment: Story Block: Improve rendering in email notifications
- Comment: Story Block: Use CSS scale3d() instead of scale()
- Connection package independence: Filters the remote_register XMLRPC endpoint redirect URI
- Connection package independence: Move a Jetpack specfic connection routine out of the package and into the plugin
- Disabled editing and deleting pages in WP-Admin Pages list screen for the page that is configured as a Posts page.
- E2E: Fix wp-config setup script to match latest core changes
- E2E tests: Change the timeout to wait for loading animation in connection frame, before the approve button is displayed.
- E2E tests: fixed typo in help of infrastructure script
- E2E tests: fix for failing test when Mailchimp is already set up
- E2E tests: fix Slack notification for scheduled jobs
- E2E tests: generate Allure results
- E2E tests: group test runs in CI
- E2E tests: improved Slack notifications
- E2E tests: Increase timeout for loading animation on connection flow
- E2E tests: runner groups
- E2E tests: use github object to get context info for slack notification
- Enable the Plans tab for unlinked users
- Ensure that the WPCOM toolbar remains enabled with AMP in wp-admin
- Ensure video/videopress mime type is set on attachments when a videopress update xmlrpc call is received
- Fixed compatibility issue with Page Optimize plugin for RTL layouts for jetpack-admin-menu and colors stylesheets
- Fixed new PHPCS errors.
- Fixed the Upgrades, Jetpack and Settings menu item slugs in WP-Admin
- Fix LEGACY_META_OPTION handling for WPcom simple sites
- Fix Notice: Undefined variable: poster_url
- Fix plan name display in Upgrades menu entry for translations with spaces or non-Latin characters
- Fix the height of the User Authentication Dialog on the dashboard
- For users that are able to update the `LEGACY_META_OPTION` option, avoid trying to update `TITLE_FORMATS_OPTION` which would display an 403 in Calypso.
- Hide plan links for P2 sites that can't have plans
- Hide plan link to email plan for P2 sites
- Hide the FAB icon on Yoast admin pages to avoid overlap with the Yoast help icon.
- Hook into the Connection package remote_connect to perform Jetpack specific routines
- Increase the priority of the Subscriptions block
- jetpack disconnect CLI command: Add support to delete the connection owner and improve error message
- JITM: remove unnecessary add_filter calls for the JITM filters.
- jp-tracks-functions script moved to Tracking package.
- No changelog needed, this is a fix for a Calypso feature that has not been enabled yet
- Offer features depending on the current plan of the site rather on the current platform of the site.
- Paid blocks: Remove nested upgrade nudges on the frontend.
- Premium Content blocks: Fix parent block selector button when premium content blocks are nested within other blocks.
- Refactored to improve testability. No functionality is affected.
- Remove "user-less" jargon from code
- Remove CodeClimate
- Removed the carousel reblog functionality (unused in Jetpack).
- Removed use of experimental feature and replaced with new `useBlockProps` hook to ensure video block continues to function correctly
- Remove onboarding_token logic in the Remote provision XMLRPC method from the Connection package and add it to the Jetpack plugin
- Replace user locale with WordPress.com user locale on Atomic.
- Search: added search happy route E2E tests
- Simplify wpcom/v2 delete transient endpoint logic.
- Standardize wording for connecting the user.
- Story block: address minor display issues
- Story block: fix edit button in the block's toolbar to use the pencil icon instead of Select Media text
- Story Block: Fix syncing muted state
- Story Block: Fix video not loading on safari and Chrome iOS
- Turns off css tidy shorthand optimization to prevent clashes with gutenberg block validation
- Updated Jetpack_Google_Analytics to use static property $analytics
- Updated package dependencies
- update jetpack-redirect dependency
- Update logic for showing a Redirect flag in the sidebar
- Update Sync Connection Tests to utilize fix nomenclature
- Update Sync unit tests to align with new return format of get_object_by_id.
- Update the priority for overriding unified nav styles.
- Update the required version of "connection-ui" package.
- WordPress.com API: allow switching from locale variant to primary in Site Settings endpoint.

## [9.7] - 2021-05-04
### Enhancements
- Blocks: improve test coverage for better reliability of each one of Jetpack's blocks.
- Carousel: improve general performance.
- Dashboard: add explanation when a feature is unavailable.
- Dashboard: improve the display of buttons in the update modal.
- Jetpack Videos: add "Play Inline" setting to play a video inline instead of full-screen on mobile devices when enabled.
- SEO Tools: improve usability of settings interface.
- Widgets: improve message displayed in Blog Stats Widget when there are no stats to display.
- WordAds: add Global Privacy Control (GPC) support to CCPA.

### Improved compatibility
- Blocks: continous work to ensure full compatibility between Jetpack's Blocks and WordPress' upcoming Full Site Editing feature.
- Featured Content: avoid PHP warnings when terms are fetched without a taxonomy to filter by.
- Feature Hints: avoid Fatal errors when other plugins filter the plugin list.
- General: improvements to bring multiple features up to WordPress coding standards.
- Publicize: update Twitter text processing library to avoid errors when using PHP 8.
- Sharing: avoid broken sharing icons when using IE11 and the legacy AMP plugin's theme.

### Bug fixes
- Image CDN: correct image URLs in srcset in certain cases.
- Instant Search: enable link filtering on built-in WordPress taxonomies.
- Instant Search: fix handling of customizer controls using refresh.
- Instant Search: fix race condition for API responses.
- Instant Search: improve settings interface usability.
- Instant Search: prevent excluding all post types.
- Instant Search: set the number of returned posts using the query's `posts_per_page` value.
- Markdown: fix regression that broke links with single-quoted href attributes.
- Sharing / Publicize: properly encode URLs in Open Graph tags.

### Other changes <!-- Non-user-facing changes go here. This section will not be copied to readme.txt. -->
- Account for Categories and Tags in nav unification
- Add e2e test to cover Jetpack Assistant's (Recommendations) main flow
- Add field for zendesk meta in /me/sites API for mobile apps
- Add REST API v2 endpoint for editing transients.
- Adds segmentation "from" parameter to the registration request
- Add unit tests to cover the functionality of each step of the assistant
- Always use WP Admin for comments in Atomic sites.
- Autoloader: Use a different suffix for each release to fix #19472.
- Avoid PHP Notices in jetpack_blog_display_custom_excerpt() when run outside of the loop / without post context.
- Calypso's Tool -> Export menu now honors the 'Show advanced dashboard pages' setting
- Change copy on in-place connection title to match user-less behavior
- Changelog: update with latest changes that were cherry-picked to 9.6 during Beta period.
- Change the command to build Jetpack in E2E tests Github action workflow
- Connection: moving the registration REST endpoint to the Connection package.
- Docs: fix typos in E2E README
- Do not display Protect card for non-admin users while in site-only connection
- Do not load modules that require a user when in user-less state
- Do not show multiple connection prompts in the Publicize settings card.
- E2E tests: fixed hover action
- E2E tests: publish Testspace results in folders
- Fixed the Upgrades, Jetpack and Settings menu item slugs in WP-Admin
- Fix the height of the User Authentication Dialog on the dashboard
- Enable the Plans tab for unlinked users
- Hide Settings page for non-admin users when in site-only connection
- In-Place Connection: partially replace the secondary users connection flow with `InPlaceConnection` component from `@automattic/jetpack-connection` package.
- Jetpack Assistant: Add the product slug to the events dispatched when users see and click the product being upsold
- Licenses: hide the Recommendations banner when the Connection banner is visible.
- Licenses: show the license-aware version of the Connection banner when there is a userless connection established and there are stored licenses.
- Move JITM's REST API endpoints into the package
- Nav Unification: Always show the Theme Showcase (wordpress.com/themes) to WP.com free sites.
- Nav Unification: Remove Sharing submenu option from settings menu for wpcom sites.
- Nav Unification: remove the box-shadow at the top of the Sidebar.
- Nav unification: sync sidebar collapsed state with wpcom.
- Nav unification: updated the Jetpack admin menu logo SVG for increased compatibility with colour schemes
- Reassign $submenu_file value as null for theme-install.php so correct menu item Add New Theme is highlighted in admin menu.
- Record stat of the first time the site is registered
- Refactored the menu and submenu items replacement for nav unification
- Remove broken link to Scan details on Atomic sites
- Removing the password-checker package from the Jetpack plugin composer.json file.
- Replaced the string "Add new site" to "Add new site" on masterbar and corrected the unit tests.
- Replace fragile element selectors with a more robust version of themselves
- REST API: Add list modules v1.2 endpoint.
- REST API: Allow site-level authentication on plugins, themes, modules endpoints
- Sanitize the hookname used to generate menu item IDs
- Show current WPCOM plan in sidebar menu item "Upgrades" when nav unification is enabled.
- Standardize wording for connecting the user.
- Updated package dependencies.
- Update prepare_menu_item_url in admin menu API to replace special characters in URLs with their HTML entities such as ampersand (e.g. convert &amp; to &).
- WordAds: add translated text for use with inline and sticky slots
- WordAds: use WPCOM hosting type for Atomic sites

## 9.6.1 - 2021-04-13
### Bug fixes
- Connection tools: safeguard cleanup tool against accidental option removal.
- Dashboard: fix loading indicator styles by deprecating our custom solution in favor of WordPress Core's Spinner.
- Instant Search: fix Customizer and styling bugs introduced in 9.6.
- Instant Search: Handle pagination edge-case with excluded post types.
- Sharing: ensure the feature can be used when Jetpack is used in Offline mode.
- Stats: Fix time period selection on the stats page.

### Other
- Admin Menu: Centralize class loading in Jetpack codebase.
- Admin Menu: Fix the display of the Links Manager.
- Cover block: fix paid-block-media-placeholder interference with flex positioning.
- Remove outdated reference to SEO as a paid feature in readme.txt.

## [9.6] - 2021-04-06
### Enhancements
- Beautiful Math: remove title attribute from generated image.
- Blocks: add width option to buttons in Subscriptions, Revue, Form, Calendly, and Payments blocks.
- Blocks: improve reliability of all blocks via unit tests.
- Dashboard: add new options to customize SEO settings.
- Dashboard: add new option to input license key.
- Dashboard: update recommmendations notice to improve accessibility.
- General: allow the use of some Jetpack features without connecting to a WordPress.com account.
- Instant Search: add a new result format layout, for sites using WooCommerce.
- Instant Search: improve performance thanks to lazily loading.
- Instant Search: only use site accelerator for displaying images if it is enabled on the site.
- Instant Search: update the search modal design.
- Jetpack Videos: improve the display of transcoding status for newly uploaded videos.
- Podcast Player Block: improve fetching of the podcast description.
- Syncrhonization: add new sync/health endpoint to allow update of the sync health options.

### Improved compatibility
- Auto-updates: respect auto-update constant/filters in plugin API endpoints.
- Autoloader: fix uninstallation fatal.
- General: update colors to match dashboard color changes in WordPress 5.7.
- Gravatar Hovercards: fix compatibility with the AMP plugin for Pingbacks and Trackbacks.
- Latest Instagram Posts Block: improve compatibility with Gutenberg 10.1.0.
- Markdown: avoid processing URLs that may include Markdown syntax.
- Opentable Block: improve compatibility with Gutenberg 10.1.0.
- Podcast Player Block: fix compatibility with the AMP plugin in the Customizer preview.
- Podcast Player Block: improve compatibility with Gutenberg 10.1.0.
- Synchronization: avoid issues with themes or plugins using anonymous functions within hooks.

### Bug fixes
- Connection Flow: resolve issue that prevented connections from the Opera browser.
- Custom Content Types: fix inline quick editing of Restaurant menu items.
- Instant Search: ensure Escape key always closes search modal.
- Instant Search: fix an issue that led to a PHP notice for undefined index.
- Instant Search: Fix modal opening bug within the Customizer.
- Instant Search: fix handling of Customizer controls using refresh.
- Instant Search: fix visibility of filter checkboxes in Safari on Twenty Twenty and Twenty Twenty One themes.
- Instant Search: hide "filters" menu on mobile if there are no filters to display.
- Instant Search: prevent IE11 from spawning overlay on load.
- Publicize: avoid notices as embeds are added to a post.
- Recommendations: when enabling Site Accelerator, also enable Tiled Galleries.
- Sharing: omit Open Graph description tag from posts with Premium Content.
- Site Logo: fix issues when updating logo in the Customizer.
- Star Rating Block: allow 0 stars to be selected.
- Subscriptions Block: allow block to override color styles, falling back to theme defaults.
- Tiled Gallery: prevent block validation errors for mosaic and column layouts.
- Video Block: display fallback when fetching videos that have been deleted.
- WordPress.com Block Editor: disable if all Jetpack blocks are disabled via a filter.
- WordPress.com REST API: make sure post metadata is always an array.

### Other
- Admin Page: Do not show an error message with JSONP is disabled. The admin page does not use it.
- Readme: update link to changelog file. No changelog entry necessary.

## 9.5.2 - 2021-03-16
### Improved compatibility
- Block Editor: avoid conflicts between multiple Jetpack blocks and Gutenberg version 10.1.0.

### Bug fixes
- Instant Search: prevent IE11 from spawning overlay on load.
- WordPress.com Toolbar and customizations: fix multiple issues causing navigation panel discrepancies between the WP-Admin dashboard and the WordPress.com dashboard.

## 9.5.1 - 2021-03-04
### Bug fixes
- Sharing: avoid potential conflicts with the Blog Posts Block from Newspack.
- Subscriptions Block: avoid validation errors when customizing font size on a site using the Gutenberg plugin.

## [9.5] - 2021-03-02
### Enhancements
- Carousel: improve the experience on mobile devices by allowing touch events (pinch, zoom).
- Instant Search: improve the design of the Search modal.
- Instant Search: open search result links in the current window rather than opening a new one.
- Podcast Player Block: allow filtering the number of tracks returned when fetching new podcast episodes.
- Podcast Player Block: add publication date to the data returned when fetching new podcast episodes.
- Recommendations: add a dashboard banner to help users discover the best Jetpack features.
- Related Posts: improve performance by removing jQuery dependency.
- SEO Tools: make the feature available for all sites.
- Social Icons Widget: add new icons.
- Social Menu: add new icons.
- Synchronization: improve reliability of data by excluding blocked taxonomies.
- Tiled Galleries: improve performance by removing jQuery dependency.
- Video Block: add support for custom video player progress bar colors.
- Widgets: display notice in the customizer when one needs to connect their account before using the Instagram widget.

### Improved compatibility
- Block Editor: update all blocks to be fully compatible with WordPress 5.7.
- General: Jetpack now requires WordPress 5.6, and is fully compatible with WordPress 5.7.
- Protect: ensure that the blocked login page is fully compatible with the Robots API changes introduced in WordPress 5.7.

### Bug fixes
- Autoloader: prevent transitive plugin execution.
- Carousel: ensure that the Carousel view is available regardless of your gallery's link settings.
- Comments: improve respect for the Core moderation option in particular cases.
- Connection flow: ensuring Jetpack Dashboard successfully loads after reconnect.
- Cookies & Consent Widget: ensure the widget can be edited from the new block-based widget editor.
- Custom Content Types: allow Newspack's Blog Posts block to display Testimonial and Portfolio posts.
- Dashboard: improve performance by reducing excessive API calls.
- Dashboard: improve product upgrade flow for non-connected Jetpack users.
- Instant Search: fix closing of the overlay using the Escape key in IE11.
- Instant Search: improve compatibility with browser forward/back navigation.
- Instant Search: avoid issues when changes made in customizer would not immediately appear in preview.
- Jetpack Videos: fix responsiveness of Video poster images.
- Map Block: avoid issues when resize event listener was not removed when the component was unmounted.
- Markdown: avoid filters loading too early when creating a new site within a Multisite network.
- Payments Block: avoid layout issues when setting up a new payment plan.
- Pay With Paypal Block: ensure that line breaks can be used in product description.
- Secure Sign On: improve the connection flow when users first log in via SSO.
- Sharing: avoid displaying block content in Open Graph Meta tags when not needed.
- Sharing: ensure that sharing popup opens properly in Firefox.
- Shortcodes: use arguments provided by shortcode attributes for the Instagram embeds.
- Video Block: avoid potential PHP notice when working with Jetpack Videos.
- WhatsApp block: adjust width of block options toolbar.

## 9.4.1 - 2021-02-16
### Bug fixes
- Carousel: ensure that the Carousel view is available regardless of your gallery's link settings.
- Dashboard: improve performance by reducing excessive API calls.
- Payments Block: avoid layout issues when setting up a new payment plan.

## [9.4] - 2021-02-02
### Enhancements
- Dashboard: add new Recommendations page to help you get started with recommended features of Jetpack.
- Dashboard: change the development notice link to an external link.
- Podcast Player Block: add skip back/forward buttons.
- Podcast Player Block: improve RSS feed detection.
- Sharing: remove jQuery dependency to improve performance of the sharing buttons.
- Sharing: improve performance of the Email Sharing button by lazy-loading the Google reCAPTCHA when necessary.
- Social Menu: add Patreon icon.
- Synchronization with WordPress.com: improve the validation of field names when calculating checksums on tables.
- Synchronization Performance: reduce concurrency of requests by implementation of Retry-After for concurrent requests.
- Widgets: add Patreon icon to Social Icons Widget.
- WordPress.com REST API: add new Cloudflare Analytics field option.

### Improved compatibility
- Form Block: avoid display issues when submitting a form within an AMP view.
- Instant Search: improve support for older browsers such as Internet Explorer 11.
- Secure Sign On: support custom login page plugins such as WPS Hide Login.
- Tiled Gallery Block: add additional CSS classes to improve compatibility with the Core Gallery block.

### Bug fixes
- Autoloader: resolve inconsistencies when including a cache supporting autoloader from one without cache support.
- Contact Form: prevent post status transition actions from firing twice when the post status is changed.
- Crowdsignal: avoid issues when using a Crowdsignal shortcode in the block editor.
- Jetpack Video Block: avoid block validation errors when editing existing content.
- Jetpack Video Block: add missing alignment classes.
- Publicize: allow clearing Publicize custom message if a post title has been set.
- Stats: update dashboard widget to respect new dashboard widget markup.
- Subcriptions Block: avoid errors when displayed within a Disabled context, such as a block or pattern preview.
- Synchronization with WordPress.com: avoid PHP warnings.
- Synchronization with WordPress.com: fix potential PHP notices when making XMLRPC requests.
- WordPress.com REST API: fix PHP notice when fetching user connection data without a connection owner.

## 9.3.1 - 2021-01-14
### Bug fixes
- Multisite: avoid Fatals on sites using the WPMUDEV domain mapping plugin.
- SEO Tools: prevent a PHP notice in some situations involving taxonomy or author pages.

## [9.3] - 2021-01-12
### Enhancements
- Autoloader: improve performance by caching known plugins.
- Instant Search: improve compatibility with IE11.
- Related Posts: use the semantic time element when displaying dates.
- Sharing: defer loading of the reCAPTCHA library by default.

### Improved compatibility
- AMP: avoid PHP notice on sites using legacy versions of the AMP plugin.
- Dashboard: avoid errors on sites using PHP 8.
- General: use modern JavaScript best practices for loading scripts.
- Infinite Scroll: add compatibility for the TwentyTwentyOne theme.
- Search: improve styling for the TwentyTwenty theme.
- Synchronization: improve integrity of synchronization between your site and WordPress.com.
- WordPress.com Toolbar: iterate on the design and functionality of the toolbar to match the toolbar in use on WordPress.com.

### Bug fixes
- Autoloader: resolve symbolic links in active plugin paths.
- Autoloader: ensure deactivating plugins aren't cached.
- Blocks: improve sidebar display in non-fullscreen mode.
- Content Options: do not output CSS when it is not needed.
- Instant Search: improve display of tags and categories in search results.
- Lazy Images: attempt to load all images when printing a post, and inform the user when printing if images haven't been loaded.
- Podcast Player Block: avoid PHP notices in some scenarios.
- Search: limit number of filters automatically set up.
- Slideshow Block: ensure that image captions are always shown, regardless of the theme you're using.
- Subscription Block: display the correct default placeholder and button text strings in the post editor.
- Subscriptions: fix the behavior of the toggle switches for the comment subscription settings.
- Twitter Threads: improve how Twitter Cards are generated for embeds in the thread preview.
- VideoPress: detect aspect ratios rounding to both 1.77 and 1.78 as 16:9.
- Widgets: avoid JavaScript errors when displaying the Cookies & Consent Widget.
- WordPress.com REST API: avoid fatal errors in some scenarios, when updating a post's metadata.

## 9.2.1 - 2020-12-10
### Improved compatibility
- Site Health Tools: improve PHP 8 compatibility.
- Twenty Twenty One: add support for Jetpack's Content Options.

### Bug fixes
- Instant Search: fix layout issues with filtering checkboxes with some themes.
- WordPress.com Toolbar: avoid Fatal errors when the feature is not active.
- WordPress.com Toolbar: avoid 404 errors when loading the toolbar.

## [9.2] - 2020-12-01
### Enhancements
- Connection Flow: clarify error message when the options table is not writable.
- Contact Form Block: display fallback link when the block is rendered in non-WordPress contexts, such as subscription emails.
- Contact Form Block: display the correct default email address and subject in the form block settings.
- Dashboard: clarify language around support options.
- Instagram Embeds: add support for embed parameters supported by Instagram.
- Payments Block: move unreadable notice to the sidebar.
- Pinterest Block: ensure that Pinterest embeds are displayed nicely in non-WordPress contexts, such as subscription emails.
- Podcast Block: display fallback link when the block is rendered in non-WordPress contexts, such as RSS feeds.
- Search: improve URL formatting for the expanded search layout.
- Sharing: ensure the first suitable image found in a post is always the one used in Open Graph Image meta tags.
- Site Health Tools: update description of Synchronization issues for better usability.
- Slideshow Block: ensure that slideshows are displayed nicely in subscription emails.
- Status: improve detection of staging servers.
- Story Block: improve display of the block.
- Synchronization: improve synchronization of comment status, taxononmies, and terms between your site and WordPress.com.
- Tiled Gallery Block: improve rendering when the block is rendered in non-WordPress contexts, such as subscription emails.
- WhatsApp button Block: improve text alignment on mobile devices.
- WordPress.com Toolbar: include admin color in user's REST API output.

### Improved compatibility
- Autoloader: support Composer 2.0.7.
- General: continued work towards ensuring that Jetpack is fully compatible with the upcoming version of PHP, PHP 8.
- General: ensure Jetpack's full compatibility with the upcoming WordPress 5.6 release.
- General: update Jetpack's minimum required WordPress version to 5.5, in anticipation of the upcoming WordPress 5.6 release.
- Sharing: disable Open Graph Meta tags added by the Web Stories plugin when Jetpack's tags are active.
- Stats: support Web Stories plugin.
- Synchronization: ensure better synchronization of post meta data (used by Publicize, Subscriptions, Search) in WordPress 5.6.

### Bug fixes
- Connection: handle XMLRPC requests when SERVER_PORT is not defined.
- External Media: fix a conflict with CoBlock's image replace feature.
- Dashboard: fix incorrect links to Jetpack credentials form.
- Google Analytics: ensure compatibility with Google Analytics 4 (GA4).
- Sitemaps: ensure that the Home URL is slashed on subdirectory websites.
- Social Icons widget: display only one icon when a URL matches both a domain and the feed URL match.
- Sync: avoid trying to sync when something else disabled syncing a request.
- Whatsapp Button Block: fix Guyana country code metadata.
- WordPress.com REST API: restore post comments when untrashing a post, such as via the mobile apps.

## [9.1] - 2020-11-10
### Enhancements
- Button Block: add a center alignment option to all Jetpack button blocks.
- Content Options: add new filter to allow theme and plugin authors to disable featured image removal for their Custom Post Types.
- Dashboard: improve the display of dates in the Jetpack Plan screen and in the Stats graph.
- Dashboard: improve the display of numbers in all languages.
- Donations Block: improve the display of the block outside WordPress (in subscription emails, for example).
- Embeds: update Loom logo.
- External Media: add feature to the Cover block.
- Google Calendar Block: improve the display of the block in the editor.
- Image Compare Block: accessibility improvements.
- Instant Search: improve accessibility of the Search modal.
- Likes: remove jQuery dependency where possible.
- Pay with PayPal Block: improve the styling of the buttons in subscription emails.
- Pay with PayPal Block: improve the display of currencies.
- Podcast Player Block: add option to hide the episode title.
- Podcast Player Block: display more helpful error messages when a podcast cannot be embedded.
- Publicize: improve the usability of the Twitter thread options.
- REST API: support needed capabilities in Jetpack REST API endpoints that allow site based authentication.
- Social Menu & Social Media Icons: add support for Telegram profiles.
- Synchronization: improve reliability of synchronization of theme changes.
- WhatsApp Block: add option to change the alignment of the button.
- Widget Visibility: improve performance on sites with a large number of pages.
- WordPress.com Block Editor: add option to add metadata to a post indicating the last editor used.
- WordPress.com REST API: remove outdated code that allowed non-secure requests to the API, as such requests are no longer accepted.

### Improved compatibility
- Comments: avoid AMP validation errors when using Jetpack's Comments feature and the AMP plugin.
- Dashboard: better support all states available when using one of Jetpack's Security solutions.
- Embeds: improve compatibility between Jetpack's Instagram embed and WordPress' own embed.
- Embeds: ensure Facebook Embeds work well with the AMP plugin.
- External Media: update iconography and improve forward compatibility.
- General: better detect local development environments.
- Google Analytics: add support for the AMP plugin to track WooCommerce events.
- OpenTable Block: ensure full compatibility with the AMP plugin.
- Pay with PayPal Block: ensure full compatibility with the AMP plugin.
- Sharing: add support for the Google Web Stories plugin.
- Slideshow Block: ensure that the block can be displayed using the Full Width alignment setting when using the Gutenberg plugin.
- Widget Visibility: avoid performance impact it may have on the block editor when used with the Gutenberg plugin.
- YouTube embeds: ensure that all YouTube video embeds work well when using the AMP plugin.

### Bug fixes
- Calendly and Eventbrite Blocks: fix layout issue when selecting block styles in the editor.
- Contact Form: selection widgets, radio buttons, and checkboxes can now use commas, brackets, and backslashes in the labels and values without breaking the form.
- Donations / Payments Block: fix visual bug in Stripe connection banner.
- Embeds: ensure Facebook videos are centered properly with the Twenty Twenty theme.
- Google Analytics: support updated Google Analytics 4 properties.
- Image CDN: the CDN will now ignore attempts to specify percentages for width or height in an image tag.
- Infinite Scroll: ensure the number of posts loaded when using Infinite Scroll respects posts per page settings.
- Latest Instagram Posts Block: avoid PHP warning when no images can be retrieved from Instagram.
- Lazy Images: attempt to load all images when printing a post, and inform the user when printing if images haven't been loaded.
- Pay with PayPal Block: add default price value.
- Pay with PayPal Block: ensure currencies are displayed properly in the editor.
- Protect: fix handling of IPv6 addresses.
- Publicize: ensure that custom messages can be saved when using the Portfolio Custom Post Type.
- Publicize: ensure that tweets consisting only of whitespace aren't added to Twitter threads.
- Publicize: when generating Twitter threads, allow text to be split at line breaks where appropriate.
- Security / Contact Form: add additional checks before checking submitted forms for spam.
- Security / WordPress.com REST API: improve authentication checks when making proxied requests to a site's API endpoints.
- Slideshow Block: fix a bug that prevented the first and last images from displaying when the slideshow loops.
- Stats: no longer incorrectly report a term ID as a post ID in some rare cases.
- Videos: ensure Jetpack videos use the correct aspect ratio in both the editor and the frontend, even when used within column blocks.
- WhatsApp Block: fix issue when the text color would not be correct.

## 9.0.2 - 2020-10-09
### Enhancements
- Publicize: improve handling of URLs when generating Twitter threads.

### Bug fixes
- Instagram Embeds: ensure that Instagram URLs with additional URL parameters can be embedded as well.
- Media Extractor: prevent PHP notice for some URLs.
- Publicize: avoid block editor errors when no Publicize connections are available.
- Synchronization flow: avoid potential fatal errors when updating the plugin from the Dashboard > Updates screen.
- Sharing: avoid PHP notices when a post object is invalid.
- WordPress.com REST API: avoid errors when uploading images from a URL.

## 9.0.1 - 2020-10-06
### Bug fixes
- General: remove a database optimization task that could potentially cause database issues.

## [9.0] - 2020-10-06
### Major Enhancements
- Publicize: add the ability to publish the entire content of posts to Twitter as threads.

### Enhancements
- Blocks: update icon color for all blocks provided by Jetpack.
- Custom CSS: add support for the `clip-path` property.
- Custom CSS: add rebeccapurple color to the list of colors that can be processed by the SCSS and LESS preprocessors.
- Dashboard: clarify Backup & Scan settings and alerts.
- Dashboard: improve the reconnecting process for site owners willing to disconnect and then reconnect Jetpack to WordPress.com.
- Dashboard: do not display option to purchase a plan when in Offline mode.
- Embeds: add Loom.com as a new embed option.
- Embeds: update song.link oEmbed to support more formats.
- Embeds: allow Instagram embeds to keep working via the WordPress.com REST API.
- Google Analytics: move the legacy variant from the HTML body to head.
- Instant Search: optimize images displayed in Search results thanks to Jetpack's Image CDN.
- Instant Search: improve layout of search results on mobile devices.
- Instant Search: trigger the search overlay upon typing into the search input.
- Pay with PayPal Block: display more helpful content in subscription emails.
- OpenTable Block: display wide style widget as standard on mobile.
- Site Health: add new test for testing blog and current user's token health.
- Site Health: refine information shared when using the "Copy site info to clipboard" button.
- Site Health: offer more information and help in failing tests.
- Slideshow Block: remove the default background color.
- Synchronization: improve performance of synchronization of term changes.

### Improved compatibility
- Autoloader: add support for non-optimized PSR-4 namespace loading.
- Autoloader: add PSR-0 support.
- Autoloader: add handling for filtered `active_plugins` options that would otherwise have left classes out.
- Contact Form: add more integration settings for a better compatibility with Jetpack CRM.
- Contact Form: ensure that forms are displayed correctly in legacy AMP Reader views.
- Dashboard: remove plugin autoupdate settings from the dashboard now that WordPress itself handles this feature.
- Embeds: ensure that Instagram and Facebook embeds are always available, to avoid breaking embeds on existing posts.
- Embeds: solve PHP 8 compatibility issues with Crowdsignal embeds.
- EventBrite Block: ensure full compatibility with the AMP plugin.
- Google Calendar Block: ensure full compatibility with the AMP plugin.
- Image Compare Block: improve display on AMP views.
- Infinite Scroll: ensure Infinite Scroll works on AMP views as well for the Twenty Nineteen and Twenty Twenty themes.
- Infinite Scroll: add tools allowing theme authors to implement Infinite Scroll on AMP views in their own theme.
- Pinterest Block: ensure full compatibility with the AMP plugin.
- Security Scanning: avoid validation issues when using the AMP plugin and when notified of a security threat on your site.
- Slideshow Block: ensure images are displayed properly when using the Swell theme.
- Synchronization: ensure review comments are properly synchronized with WordPress.com.
- Twitter Threads Block: add support for unrolling threads when Gutenberg 8.8+ is activated.
- WordPress.com REST API: improved PHP 8.0 support.

### Bug fixes
- Activity Log: avoid potential duplicate entries.
- Beautiful Math: resolve incorrectly rendered LaTeX images cached during a server migration.
- Connection Flow: resolve conflicts where "staging" connection errors were wrongly detected for some sites.
- Copy Post: ensure categories can be copied properly on sites using an old database schema.
- Donations / Payments: fix link to WordPress.com on sites where WordPress is installed in a subdirectory.
- Image CDN: ensure Wikimedia-hosted images are correctly handled by the CDN.
- Infinity Scroll: remove the loading spinner when loading an extra set of posts and receiving an empty response.
- Stats: do not track visits when site is in staging mode.
- Synchronization: ensure theme information is correctly synchronized with WordPress.com.
- WordPress.com Block Editor: ensure that "Code Editor" menu item is available on mobile devices.
- WordPress.com REST API: improve messaging when uploading a media file via the API fails.

## 8.9.1 - 2020-09-16
### Enhancements
- Jetpack Dashboard: add support for new Jetpack plans.

### Bug fixes
- General: avoid deprecation PHP notices when used with WooCommerce 4.4+.
- Image CDN: avoid PHP warning when replacing URLs by their image CDN equivalent.
- REST API: avoid authentication issues when using a third-party plugin also using the REST API.
- Search: fix a bug where no results appear when using Jetpack's Instant Search interface.
- Site Health Tools: skip a connection status test when in offline mode.

## [8.9] - 2020-09-01
### Major Enhancements
- The new Donations Block allows you to easily accept and process donations on your site.
- You can now preview how your posts will look on Facebook, Twitter, and Google Search Results even before you hit the Publish button.

### Enhancements
- Blocks: add "Edit" button to the Calendly block toolbar.
- Blocks: add new "Consent" field option to the Form block.
- Connection: improve the reconnection process when your site is not properly connected to WordPress.com anymore.
- Connection: improve messaging offered and displayed in the dashboard when there are connection issues between your site and WordPress.com.
- Contact Form: put feedback that matches the disallowed list in trash.
- Dashboard: improved legibility across all Jetpack interfaces.
- External Media: improve keyboard navigation in the media modal.
- External Media: offer a way to disconnect Google Photos accounts from within the media modal.
- Sharing: add spacing around customization link.
- Search: improve styling of expanded results in the Instant Search interface.
- Shortcodes: remove jQuery dependency from Gist shortcode.

### Improved compatibility
- Anti-Spam: better handle globally-configured Akismet API keys in the Jetpack dashboard.
- Blocks: update to use latest colors defined by WordPress.
- Blocks: ensure our External Media option is compatible with other plugins that also make changes to the Media Library options in the block editor.
- Connection: ensure better compatibility of the Monitor, Protect, Secure Sign In, Stats, and Subscription features with your site's connection to WordPress.com.
- General: remove references to pre-PHP 5.6 code.
- Sharing: improve accessibility of the sharing butttons in AMP views.
- Shortcode Embeds: ensure compatibility of the Instagram embeds with upcoming Instagram API changes.
- Third-party plugin compatibility: add new compatibility file for the Creative Mail plugin.
- Third-party plugin compatibility: add Slim SEO to the list of plugins compatible with Jetpack's Open Graph and Twitter Cards Meta tags.

### Bug fixes
- Autoloader: avoid issues when updating plugins using the Autoloader in environments using OPCache.
- Autoloader: remove the map regeneration that occurs after a plugin update.
- Activity Log: ensure that theme changes are mentioned in the Activity Log.
- Blocks: ensure alignment options are respected for the Video block in the editor.
- Blocks: avoid accidental disconnections of the Payments block in the editor.
- Blocks: bug fixes and improvement of consistency of block style implementation in the OpenTable block.
- Blocks: avoid duplicate navigation arrows in the Slideshow block.
- CLI tools: avoid notices when using Synchronization CLI tools.
- Connection: ensure that secondary users can connect their own account to their WordPress.com account.
- Dashboard: fix missing card for Backups in some error cases.
- Protect: avoid displaying HTML markup on blocked login screen.
- Protect: avoid Fatal errors when trying to update Protect options from the REST API.
- Search: ensure that Instant Search options are properly saved in the Customizer.
- Search: avoid errors when searching for a term and including the "%" symbol.
- Shortcodes: avoid Fatal errors when receiving unexpected response from Flickr.
- Theme Tools: resolve a PHP notice in PHP 7.4.
- Video: ensure that videos uploaded with Jetpack Videos are assigned to the correct author.
- Widgets: ensure that the Instagram Widget is properly styled when previewed in the customizer.
- Widgets: do not hide accepted cookie widget to allow visual customization in the Customizer.

## 8.8.2 - 2020-08-17
### Bug fixes
- Infinite Scroll: avoid loading issues with some themes using Infinite Scroll.

## 8.8.1 - 2020-08-10
### Improved compatibility
- WordPress 5.5: ensure that Jetpack's Autoupdate feature is fully compatible with the autoupdate feature introduced in the new version of WordPress.

### Bug fixes
- Admin Page: avoid blank dashboard when some specific notices (such as Offline mode) are displayed.
- Synchronization with WordPress.com: resolve errors triggered from not properly sanitizing/verifying inputs.

## [8.8] - 2020-08-04
### Enhancements
- Blocks: update categories to improve discoverability.
- Connection Flow: improve experience of any additional users of your site that may want to link their WordPress.com account.
- Dashboard: add Jetpack Anti-spam to the product list in the dashboard.
- External Media: add ability to show google photos for a specific month or year.
- Infinite Scroll: improve accessibility of the "Load More" behavior.
- Instant Search: add support for excluding certain post types from search results.
- Mailchimp Block: show error message on email validation error.
- Markdown block: improve handling of long links with custom characters, as well as em- and en- dashes.
- Payments block: add extra customization options to the Submit button.
- Performance: use WordPress-provided wp_resource_hints for DNS prefetching.
- Podcast Player block: start saving content in post content for better compatibility with non-WordPress tools.
- Sharing: add direct link to share button customization for logged-in admins.
- Widgets: introduce new Instagram Widget.
- Widgets: add additional options to the Twitter Timeline widget.
- Widgets: add the rel attribute to links with target=”\_blank” in the Social Icons widget.
- WordAds: update ad units to be more flexible and dynamic.

### Improved compatibility
- Blocks: add default text color to all buttons in AMP mode.
- Connection Flow: improve the display of any connection errors, and provide more tools to help fix those connection errors.
- Contact Form: updates based on language improvements in WordPress 5.5.
- Deprecated hooks: Use native WordPress functionality for deprecated hooks.
- Deprecation Notices: provide more information about deprecated files and functions.
- General: ensure Jetpack's full compatibility with the upcoming WordPress 5.5 release.
- General: update Jetpack's minimum required WordPress version to 5.4, in anticipation of the upcoming WordPress 5.5 release.
- General: update Jetpack to support new environment type features introduced in WordPress 5.5.
- Infinite Scroll: fix layout issue when used with the P2 theme.
- Latest Instagram Posts block: fix layout when used with the AMP plugin.
- Synchronization: improve stability of the connection between your site and WordPress.com.
- WordPress.com REST API: adjust API response based on language improvements in WordPress 5.5.

### Bug fixes
- Asset CDN: avoid returning a directory when setting the local path for translation files.
- Carousel: ensure jQuery is loaded when using the Carousel feature.
- Contact Form: fix alignment of radio and checkbox items.
- External Media: ensure that images inserted from Pexels or Google Photos are attached to the post you're composing.
- General: avoid issues on sites hosted on a Windows server environment.
- General: avoid PHP notices when managing your site via the WordPress Desktop app.
- Gathering Tweetstorms: don't enable the Unroll button until after a Twitter URL has been entered and verified.
- Latest Instagram Posts block: stop showing cached galleries after the Instagram connection has been deleted.
- Likes: resolve a potential PHP notice.
- Media Tools: resolve potential PHP notice.
- OpenTable block: ensure additional CSS classes are populated correctly.
- Subscriptions block: Stop saving localized attributes defaults in the block content.
- Tiled Gallery block: do not load the block when your site is not connected to WordPress.com.
- Twitter Cards: resolve potential PHP notice.

## 8.7.1 - 2020-07-14
### Bug fixes
- Autoloader: avoid PHP warning on sites with an invalid `active_plugins` option.
- Backwards Compatibility: Prevent fatal errors on themes relying on a deprecated static method.
- Blocks: show a loading spinner when unrolling Twitter threads on WordPress 5.3.
- General: prevent PHP notices with the Contact Form feature, Sharing feature, and the Latest Instagram Galleries block.
- Sharing: create proper Open Graph Description tag when a post starts with an image.

## [8.7] - 2020-07-07
### Major Enhancements
- When inserting images into your posts, you can now choose images from your Google Photos account, or from the Pexels Free Photos library.
- WhatsApp block: this new block adds a button so your site's visitors can contact you via WhatsApp with the tap of a button.
- You can now import Twitter threads into a post with the click of a button.
- Jetpack Search now includes more options to customize the look of the Search overlay: you can choose between minimal and expanded results, you can hide the Sort option, or change the default sorting option.
- Jetpack Ads: you can now enable a "Do Not Sell My Personal Information" link as specified in the California Consumer Privacy Act (CCPA) for California site visitors to opt-out of targeted advertising.

### Enhancements
- Blocks: add more options to customize the look of the Payments block.
- Blocks: allowing playing a Jetpack video in the block editor.
- Blocks: add episode link and improve the look of the Podcast player when displaying only one episode.
- Blocks: add more customization options to the buttons offered by the following blocks: Calendly, Mailchimp, Eventbrite.
- Blocks: rename "Earn" blocks: "Simple Payments" becomes "Pay with Paypal"; "Recurring Payments" becomes "Payments".
- Connection Flow: improve the display of connection errors when a site cannot be connected to WordPress.com.
- Contact Form: improve the "Empty Spam" process to better handle large amount of Spam.
- Jetpack Search: use the full width of the browser when the site does not use any Jetpack Search Sidebar.
- Performance: switch from JavaScript library to CSS animations to display loading spinners.
- Related Posts: improve accessibility of the titles of each Related Post.
- Site Stats: improve accessibility of the Stats dashboard.
- Social Logos: update Facebook Logo design.
- Widgets: improve accessibility of the Contact Info Widget as well as the Blog Stats Widget.
- Widgets: improve performance of the Display Posts widget by fetching less data.

### Improved compatibility
- Autoloader: improve the way Jetpack librairies are loaded when used in multiple plugins.
- Blocks: improve the display of the Tiled Gallery block when used with the AMP plugin.
- Custom Content Types: ensure that the Comic Post Type is compatible with the AMP plugin.
- Custom Content Types: allow third-party themes to enqueue their own Portfolio styles.
- Gravatar Hovercards: avoid validation errors when used with the AMP plugin.
- Open Graph Meta Tags: avoid displaying Jetpack's Tags when the Rank Math plugin is active.
- Shortcodes / Embeds: ensure better compatibility of multiple embeds with the AMP plugin.
- Sharing: ensure that all button styles can be used with the AMP plugin.
- Sitemaps: avoid conflicts with the Sitemap option that will be available in the upcoming version of WordPress.
- WordPress.com Toolbar: ensure it is accessible when using the Twenty Twenty theme.
- WooCommerce: avoid broken resources when using the WooCommerce plugin alongside Jetpack.

### Bug fixes
- Blocks: avoid layout issues when using the Image Compare block alongside older themes.
- Blocks: ensure the Eventbrite button can be centered.
- Blocks: ensure the Podcast block can be loaded when the page is loaded via Infinite Scroll.
- Blocks: do not render the Slideshow block's markup when no images have been added to the block.
- Blocks: avoid errors when one adds and edits 2 Image Compare Blocks in a single post.
- Blocks: fix Form block issues with checkbox fields not being checked by default when the option is selected.
- Blocks: add missing "Required" option to the Form block's Checkbox field settings.
- Blocks: avoid caching results from the Latest Instagram Posts block when there are errors with the fetched data.
- Forms: improve accessibility of the "Required" text used in form fields.
- Image CDN: avoid using CDN image URL when inserting an image using the image block.
- Jetpack Search: load translations in the Search overlay on International sites.
- Publicize: avoid layout issues when displaying broken connections in the Publicize block toolbar.
- Sharing: avoid relying on jQuery for the official Facebook button.
- Shortcodes / Embeds: fix the Twitch embed according to new Twitch embed requirements.
- SEO Tools / Open Graph: improve cleaning up of description meta tags.

## 8.6.1 - 2020-06-02
### Bug Fixes
- Resolves PHP notice when generating Twitter Cards for posts with images without saved size information.
- Resolves an issue that can lead to excessive SQL queries.

## [8.6] - 2020-06-02
### Major Enhancements
- Image Compare Block: show off your before / after pictures! This new block allows you to easily compare two images with a slider.
- Latest Instagram Posts Block: this new block allows you to insert lists of the latest posts from your Instagram feed, on any post or page of your site.

### Enhancements
- Blocks: add new RSVP, Registration, Appointment, and Feedback form options to the existing Form block.
- Blocks: add new width option to Form block fields.
- Blocks: add more customization options to the Subscriptions block.
- Blocks: use the Mailchimp logo for the Mailchimp block icon.
- Blocks: add Schema.org metadata to the Star Rating block.
- Blocks: add alignment options to the Revue block's button.
- Blocks: add an example usage of the Podcast Player Block.
- Carousel: new option to remove the Comment form area from the Carousel view.
- Connection Flow: add new tools allowing for a better Jetpack onboarding for new Jetpack site owners.
- Connection Flow: ensure connection can happen on sites that can be a bit slower.
- Dashboard: add new sections for the upcoming Scan feature.
- Dashboard: allow for easy copying of Sitemap URLs from within the dashboard.
- Infinite Scroll: add support for running inline scripts.
- Performance: improve autoloading of Jetpack options.
- Twitter Cards: use additional post-specific media for Twitter card tags.
- Synchronization: new experimental feature aiming to minimize the impact of Sync on servers, by having Synchronization actions processed by WordPress.com asynchronously.
- WordPress.com Toolbar: remove retired "Recommendations" link.
- WordPress.com Block Editor: offer an option to "Switch to Classic Editor".

### Improved compatibility
- Blocks: ensure that the Video block can still be used to upload videos with the latest version of the Gutenberg plugin.
- Connection tools: ensure better compatibility with other plugins that may rely on a Jetpack connection.
- Contact Form: improve compatibility with the Akismet service.
- Google Analytics: ensure compatibility with the AMP plugin.
- Shortcodes & Embeds: ensure that the slideshow and TED shortcodes are compatible with the AMP plugin.
- SSO: allow third-party plugins to hook into Jetpack's Secure Sign On login form.
- Widgets: ensure that the Cookies & Consent widget is compatible with the AMP plugin.
- WordPress.com REST API: improve compatibility with the block editor.

### Bug fixes
- Blocks: avoid layout issues with the OpenTable block's button.
- Blocks: fix SVG attributes naming.
- Blocks: fix infinite scroll compatibility.
- Blocks: improve the display of currencies in Recurring Payments block.
- Blocks: ensure Podcast Player icons are always visible, even on sites where WordPress lives in a subdirectory.
- Dashboard: avoid broken profile image in the Jetpack Dashboard.
- Embeds: stop using deprecated WordPress option.
- Embeds: ensure that all valid Spotify embeds are being rendered.
- Infinite Scroll: fix issues with sites that may customize post queries.
- Related posts: avoid making requests for Related posts in embedded posts.
- Search: fix issues with the Instant Search layout when the number of posts per page is set to more than 20.
- Site Accelerator: avoid breaking links when linking to Wikimedia images.
- Site Health Tools: correct issue that prevented the WordPress Site Health area from completing all checks.
- Synchronization: ensure data is properly handled when customizing the Sync experience.
- Theme Tools: add correct schema.org value for Jetpack Breadcrumbs.

## [8.5] - 2020-05-05
### Major Enhancements
- Podcast Player: you can now embed and play recent podcast episodes in any post or page.

### Enhancements
- Comments: update how comment types are stored to be fully compatible with upcoming WordPress Core changes.
- OpenTable Block: add a warning notice when their selected combination of style and align options may cause display issues.
- Publicize: allow site owners to set a filter to enable embedding media directly into Twitter embeds.
- Revue Block: add new customization options.
- Search: add new option to configure the Instant Search overlay.
- Sync: improve performance of the synchronization process on sites with plugins generating an important amount of posts.

### Improved compatibility
- Ad Block: ensure full compatibility of the feature with the AMP plugin.
- Carousel: ensure full compatibility of the feature with the AMP plugin.
- Embeds: ensure that all recipes, as well as Google Maps embeds and Scribd embeds, can be viewed with no errors in AMP views.
- General: when using a beta version of Jetpack via the Jetpack Beta Plugin, allow Multisite connections to be managed in Network Admin.
- Shortcodes: improve behavior of the Archives shortcode in AMP views.
- Widgets: ensure that the Twitter Timeline and Internet Defense League widgets are compatible with the AMP plugin.

### Bug fixes
- Dashboard: fix layout issue when using the monthly / yearly toggle in the Jetpack dashboard.
- Contact Form: avoid making unnecessary requests to the Akismet API.
- Crowdsignal: fix survey embeds when posts are loaded via Infinite Scroll.
- Embeds: provide helpful feedback when inline PDFs cannot be displayed in mobile browsers.
- General: fix comment notification overrides that direct moderation links to the WordPress.com interface.
- General: improve deprecated hook notices to handle anonymous functions.
- Site Health Tools: reduce false positives in Jetpack connection tests.
- Slideshow Block: avoid layout issues when a block is added to a column block.
- Subscriptions Block: fix layout issue in email input box.
- Sync: improve performance of the synchronization process when processing a large amount of Akismet feedback.

## 8.4.2 - 2020-04-14
### Bug Fixes
- General: avoid conflicts with other plugins interacting with the AMP plugin and the admin bar.
- Infinite Scroll: avoid breaking functionality on sites without any footer.
- Infinite Scroll: avoid any conflict that may cause some posts to be missing from Infinite Scroll load.
- Site Health Tools: improve messaging to make translations easier.
- Contact Info Widget: avoid the display of notices in the widget settings when an API key is set via a filter.
- Top Posts Widget: provide default for newly added parameter to avoid errors when using third-party plugins interacting with stats.

## 8.4.1 - 2020-04-07
### Bug Fixes
- Secure Sign On: fix conflict that would block one from logging in to their site via the Secure Sign On option.

## [8.4] - 2020-04-07
### Major Enhancements
- Search: our new Instant search experience will allow your visitors to get search results as soon as they start typing.

### Enhancements
- Autoloader: improve performance when loading a large number of files.
- Blocks: improve discoverability of multiple blocks by reviewing keywords used in the block search.
- Blocks: improve the display of error notices in Jetpack's embed blocks.
- Blocks: better differentiate paid blocks from free ones.
- Blocks: improve layout of block style previews.
- Calendly block: display an error when the embed URL is not found.
- Comment Likes: improve performance by removing dependency on Noticons.
- Contact Info Widget: improve the display of Map API key notices.
- Custom CSS: add support for more CSS 3.0 properties: mask , scroll, and object-fit.
- Dashboard notices: allow the use of different Jetpack logos.
- Embeds: enable inline PDF previews.
- Eventbrite Block: offer additional alignment options.
- Facebook Embeds and Facebook Page Plugin Widget: improve performance and compatibility with caching plugins.
- Facebook Page Plugin Widget: add new layout options (Cover Photo and Call To Action).
- Gravatar Hovercards: avoid loading Gravatar assets when not needed on the page.
- Gravatar Hovercards: improve performance of the feature by avoiding the use of jQuery.
- Infinite Scroll: improve performance of the feature by avoiding the use of jQuery.
- Jetpack Videos: improve performance of Video queries with better caching.
- Lazy Images: improve performance of the feature by avoiding the use of jQuery.
- Likes: improve performance when loading resources used by the Likes feature on the front-end of your site.
- Map Block: slightly decrease Zoom on maps with multiple points.
- Map Block: improve the look of the map style picker.
- Protect: improve detection of IP on servers using custom IP Headers.
- Revue Block: update the layout of the default placeholder appearing when you first insert the block.
- Site Health: add new card informing you of your site's synchronization status with WordPress.com.
- Social Menus: add Ravelry support.
- Widgets: add Ravelry support to Social Icons widget.
- Widgets: improve performance of the Search and Milestone widgets.
- WooCommerce Analytics: add additional information to events (plugin version, information about blocks and shortcodes).
- WordAds Block: update "hide on mobile" toggle layout.
- WordAds: update ad loader support for Google Chrome.
- WordAds: improve performance of the display of all ads.
- WordPress.com Toolbar: log user out of WordPress.com when attempting to log out from the site.

### Improved compatibility
- Blocks: ensure that all blocks are displayed nicely, even when using the latest version of the Gutenberg plugin.
- Blocks on International sites: ensure that blocks can be translated when using Jetpack's Site Accelerator feature.
- Comment Likes / AMP Plugin: avoid loading Likes on AMP views.
- General: Jetpack now requires WordPress 5.3 and newer.
- Multisite Networks: better detect the main site of a network when synchronizing data with WordPress.com.
- Recurring Payments Block: implement AMP view for full compatibility with the AMP plugin.

### Bug fixes
- Connection: ensure that the "Disconnect" button is easily accessible on mobile.
- Connection: fix connection issues for sites with a plan in a "pending" state.
- Connection: improve connection flow when starting to connect your site from the WordPress.com dashboard.
- Dashboard: clarify wording and display of the Backup & Scan cards.
- Dashboard: fix layout issues within the Stats Widget in the dashboard.
- Form Block: fix button colors not saving correctly.
- Google Calendar Block: ensure calendars are properly displayed regardless of the width option picked in block styles.
- Publicize Block: update wording in custom message field to clarify how the feature works.
- Pinterest Block: check for valid Pinterest URLs when embedding them into a new block.
- OpenTable Block: fix layout issue when using Wide and Full-width sizes.
- OpenTable Block: fix PHP warning occuring when a block is created but not configured.
- Recurring Payments Block: ensure that the minimum payment option respects the chosen currency for the button.
- Shortcodes: Fix Crowdsignal poll embeds when using the P2 theme.
- Simple Payments Block: avoid issues when pasting email addresses into the email field.
- Site Logo: avoid PHP notices in the Customizer, when no logo is set yet.
- Widgets: fix conflicts between some themes and the live countdown feature in the Milestone Widget.
- Widgets: avoid display issues in the Top Posts Widget, when displaying posts from Custom Post Types.

## [8.3] - 2020-03-03
### Major Enhancements
- Google Calendar Block: a simple way to embed Google Calendars into your posts.
- Revue Block: allow your readers to subscribe to your Revue newsletter right from your site.

### Enhancements
- Dashboard widget: clarify wording in Anti-spam and Protect sections.
- Dashboard notices: allow permanent notices.
- Dashboard notices: add option to provide action button for a notice.
- Map block: add the ability to set the size of the map.
- Map block: add a zoom control to the block sidebar.
- Map block: add a fullscreen option.
- Map block: add an option for toggling zoom to scroll behaviour in the published post.
- Mobile Theme: sunset feature. We originally created the mobile theme feature as a fall-back when the regular theme did not include a mobile view. Most themes include a mobile view by default now, so the feature is no longer necessary.
- OpenTable block: offer more embedding options.
- Search: improvements to layout options when using the Search widget.
- Security Scanning tool: improve message about threats found in dashboard.
- Sharing: improve Open Graph Meta Tags on search result pages.
- Shortcodes: improve accessibility of navigation buttons for the Slideshow shortcode.
- Site Health Tests: improve ability to add additional tests.
- Site Health Tests: Update Connection test with detailed descriptions and actions to resolve failing tests.
- Synchronization: increase reliability of sync by not sending wp-rest-api-log posts.
- Synchronization: increase reliability when synchronizing term IDs.
- Tiled Gallery block: add a Rounded Corners option.
- Tiled Gallery block: add an option to easily rearrange images within a gallery.
- Cookies & Consents Banner widget: improve performance by removing reliance on jQuery.
- Twitter widget: remove deprecated link color parameter.

### Improved compatibility
- Autoloader: avoid conflicts when other plugins rely on the Autoloader to load Jetpack packages.
- Beautiful Math: avoid layout issues with inline images when using the Twenty Twenty theme.
- Blocks: improve compatibility with theme colors for block buttons.
- Blocks: improve the layout of the blocks' placeholders when using the Gutenberg plugin.
- Blocks: allow defining a minimum WordPress version or minimum Gutenberg plugin version when registering a block.
- Lazy Images: add option to skip images with the `data-skip-lazy` attribute.
- SSO: Add error argument for compatibility with a WordPress 5.4 hook change.

### Bug fixes
- Blocks: fix layout issues with previews in block sidebar.
- Blocks: fix layout issues when using a custom CSS class for a block using the option in the block sidebar.
- Calendly block: fix overlay to render properly in the editor.
- Dashboard: remove Backups information from the Jetpack dashboard when on a Multisite network. Those do not support the Backup feature at this point.
- Map block: only show the Add Marker UI if there are no markers.
- Map block: prevent an unselected block from accidentally capturing scrolling.
- Map block: fix the styling of the map theme buttons.
- Mobile Apps: remove the edit post link when in app.
- OpenTable block: avoid error when inserting some specific embed codes.
- OpenTable block: fix alignment issues when center-aligning the block.
- Secure Sign On: do not display feature message when logging in to WordPress.com's central dashboard.
- Stats: hide Stats smiley in post embeds.
- WooCommerce Analytics: improve product checks to avoid errors on order pages.
- Wufoo shortcode: Security fix return early when invalid parameters.

## 8.2.3 - 2020-02-20

- General: fix compatibility issues with other plugins relying on the REST API to communicate with Jetpack, or on the Jetpack registration process.
- Multisite: resolve issue with Jetpack's loading sequence that would fatal subsites that did not have any individually activated plugins.

## 8.2.1 - 2020-02-17
### Bug fixes
- Block Editor: avoid errors when uploading additional media to the Slideshow, Tiled Gallery, and Video blocks.
- Synchronization: address issues that would cause delayed synchronization of your posts to WordPress.com.

## [8.2] - 2020-02-11
### Major Enhancements
- Calendly Block: a useful tool for all coaches, consultants, therapists… Add the block to a post or page and anyone can then book appointments, meetings, and classes right from your website.
- EventBrite Block: allow your visitors to register to events right from your site with this new block.
- OpenTable Block: restaurant owners, you can now add a reservation form to your site to make it easy for anyone to book a table online, via your site.

### Enhancements
- Contact Form: add IP and Feedback date to data that can be exported via the CSV tool.
- Dashboard: display a notice when a site uses conflicting plans.
- Map Block: improve the calculation and persistence of maps' center points.
- Map Block: improve the generation of an access token on WordPress.com sites.
- Map Block: update Mapbox GL library to opt into map load based billing.
- Shortcodes: add new Vimeo shortcode format.
- Subscriptions: display a clear error message when you try to subscribe to a site where you've already subscribed but did not validate your subscription.
- Subscriptions: display a clear message when an email having many pending confirmations tries to subscribe to a site.
- Synchronization: improve performance of data synchronization with WordPress.com.

### Improved compatibility
- Connnection Flow: ongoing work to improve the reliability of the connection between your site and WordPress.com.
- Connection Flow: improve detection of hosting environments for better communication with WordPress.com.
- General: avoid any login issues when using other plugins that may interact with cookies on your site.
- Gutenberg: avoid any layout issues that may appear in the block editor when using the latest version of the Gutenberg plugin.
- Related Posts: ensure that any filters customizing the display of Related Posts also apply to posts displayed with the AMP plugin.
- Sharing: do not output Jetpack's Open Graph Meta Tags if the Complete Open Graph plugin is present on your site.

### Bug fixes
- Blocks / Dashboard: ensure that blocks as well as Jetpack's dashboard can be used even in older browsers such as Internet Explorer 11.
- Contact Info Block: ensure that Google's Structured Data tool can recognize phone numbers added to the block.
- Copy Post: ensure correct sharing and like settings are copied when posts are duplicated.
- Subscriptions: maintain email subscription settings when deactivating and reactivating the feature.
- WordPress.com REST API: avoid PHP notices when a media file is edited via the API.
- WordPress.com REST API: ensure that image URLs are currently set when uploading an image multiple times.

## [8.1.1] - 2020-01-23
### Bug fixes
- Dashboard: ensure that connection issues with WordPress.com are displayed in the Jetpack dashboard.
- Block Editor: ensure that the Jetpack block sidebar icon is properly displayed, even with the latest version of the Gutenberg plugin.
- WordPress.com Block Editor: fix compatibility issues with Chrome's upcoming cross-site cookie changes.

## [8.1] - 2020-01-14
### Enhancements
- Dashboard: preload connection flow script to improve performance.
- Dashboard: improvements to backup interface.
- Mobile Theme: allow one to temporary disable Jetpack's Mobile Theme for testing.
- Mobile Theme: disable settings when feature is inactive.
- Site Accelerator: disable a helper library by default and allow themes to enable it when required.
- Subscriptions: add a wp-admin setting to alert the admin when someone follows the blog.
- WordPress.com REST API: add flag to determine site eligibility for Full Site Editing.
- WordPress.com synchronization: improve the reliability of the synchronization events triggered to keep your site up to date with WordPress.com.
- WordPress.com Toolbar: update the link directing to the WordPress.com Reader.
- WordPress.com Toolbar: add "My Home" link to the toolbar.

### Improved compatibility
- General: improvements to Coding Standards for plugin compatibility files.
- Notifications: avoid conflicts with Twenty Twenty's instrinsic video resizes.
- PHP 7.4: fix PHP warnings that may appear on sites running PHP 7.4.
- Sharing: avoid errors when using the Thrive Architect plugin.
- Tiled Galleries: fix layout when using a gallery inside a Classic block with the Twenty Twenty theme.
- Twenty Twenty: improve the display of the Authors and Flickr widget.
- Twenty Twenty: add Content Options to the Customizer.
- Twenty Twenty: ensure that Infinite Scroll does not suppress the display of footer widgets.
- Videos: automatically convert old Flash Jetpack Video embeds so they can use the new player.
- WooCommerce Services: avoid issues when installing plugin from notification message.

### Bug fixes
- CLI: prevent a PHP notice when running some Jetpack CLI commands.
- Map Block: fix layout issue when selecting a marker in a map and then scrolling down.
- Map Block: avoid errors when adding more than 2 points on a map.
- REST API: correctly validate on/off values for booleans.
- Star Rating Block: translate block title.
- Widget Visibility: ensure that the visibility options always appear on old Widgets Options screen.
- WordAds: ensure that the ads.txt file created by the feature returns a correct HTTP response code.
- WordPress.com Block Editor: exclude WordPress.com features from Jetpack sites.

## [8.0] - 2019-12-03
### Major enhancements
- Block Editor: new Pinterest block allowing you to easily embed boards, profiles, and pins.
- Block Editor: new Ratings block allowing you to add star ratings any post or page.
- Mailchimp block: you can now create forms for a subset (group) of your Mailchimp list, and add a field to track which form the signups are coming from.

### Enhancements
- Blocks: start using the @wordpress/block-editor package introduced in WordPress 5.2.
- Contact Form: make the Form block reusable on a single post / page.
- Dashboard: add support for Jetpack Backup display.
- Image CDN: expand number of images using the new subdomain determination function.
- Recurring Payments block: improve display of buttons inside the block in the editor.
- Shortcodes: add new customization options and improve Schema.org markup of the Recipe shortcode.
- Shortcodes: add AMP views for 5 shortcodes: `vimeo`, `instagram`, `dailymotion`, `tweet`, and `soundcloud`.
- Support Tools: improve the reliability of the tools on slower sites.

### Improved compatibility
- AMP: improve display of the Map block on AMP views.
- General: As WordPress 5.3 is now available, Jetpack now requires WordPress 5.2.
- Shortcodes: ensure Vimeo videos can be displayed properly when using the AMP plugin.

### Bug fixes
- Connection: fix communication between Jetpack sites and WordPress.com for some sites hosted on non-standard ports.
- Connection management: fix issue that prevented the Connection transfer banner from appearing in some situations.
- Feature Hints: disable when plugins cannot be installed on site.
- Image CDN: avoid blurry images when using Jetpack's Image CDN alongside other image-focussed blocks.
- SEO Tools: do not display any HTML tags in title meta tags.
- Sharing: improve accessibility of the sharing buttons by updating the buttons' color.
- Sync: avoid conflicts when two processes are synchronized to WordPress.com at the same time.
- WordPress.com Block Editor: ensure that the Justify button works well on any paragraph using that button.

## [7.9.1] - 2019-11-19
### Bug fixes
- Security: fix vulnerability in the way Jetpack processes embed codes.
- Verification Tools: avoid PHP warnings when using plugins to modify the WordPress admin menu.
- Widgets: ensure opening hours can be displayed properly in the Contact Info Widget.

### Improved compatibility
- Twenty Twenty: ensure that Related Posts and Jetpack Blocks are displayed nicely in the new default theme.

## [7.9] - 2019-11-05
### Major enhancements
- Block Editor: allow authors to upload videos to our Jetpack Videos service from the Video Block.
- Block Editor: add new post-submission settings to the Form block.
- Twenty Twenty: Ensure full compatibility with the upcoming default theme.

### Enhancements
- Admin Page: update icons for security settings.
- Backup: support for Jetpack Backup functionality with simpler configuration.
- Block Editor: provide block previews for Jetpack blocks.
- Block Editor: add image size option to the Slideshow block.
- Block Editor: improve the display of opening hours when using the Business Hours block.
- CLI: no longer return exit code 1 if trying to disconnect a site that's already disconnected.
- Connection flow: update connect buttons on main dashboard page and plugins page to use the new connection flow.
- Connection flow: add plan billing period toggle.
- Contact Form: synchronize form data with WordPress.com when submitting a form via the Form block.
- Dashboard: update styles for visual parity with the WordPress.com dashboard.
- Dashboard: improve performance of the Jetpack dashboard when the plugin is not connected to WordPress.com yet.
- Dashboard: add new plans' information to Plans pages.
- Dashboard: update design to better integrate with the updated design of the WordPress dashboard in WordPress 5.3.
- Dashboard: improve experience for site owners looking to disconnect their site from WordPress.com.
- Debug: provide additional information in Tools > Site Health when a site's connection to WordPress.com is broken.
- Performance: modernize various parts of the code to use PHP 5.6+ functionality.
- Progressive Web Apps: sunset feature. If you wish to continue to use that feature on your site, we recommend installing another plugin that offers the functionality you need.
- Related Posts: remove nofollow attribute from links.
- Related Posts: add Posts to the REST API response for all post types that support them.
- Search: add new filter allowing one to adjuct Jetpack Search's ES query languages.
- Search: continued work on upcoming Instant Search features.
- Shortcodes: add support for tab sizing to Gist shortcodes and embeds.
- Social Networks: update Facebook logo to match new color.
- Sync: improve reliability of the information synchronized back to your site when connecting to WordPress.com.
- Tiled Galleries: ensure that color profile information is retained for all images in Tiled Galleries.
- Widgets: add aria-current attribute to links when on same page.
- WordAds: improve speed & resource use of Ads' loading scripts.

### Improved compatibility
- AMP: ensure that one can use the Slideshow and the MailChimp blocks when using the AMP plugin.
- AMP: support the new Dev mode for Notifications and Stats features.
- Admin Page: improve compatibility with themes and plugins that insert CSS in the dashboard.
- Blocks: ensure that all blocks display well in the editor when using WordPress 5.3.
- Carousel: ensure that the feature works with the new gallery markup introduced in WordPress 5.3.
- Dashboard Notices: ensure that all notices redirect to the right page, including on WooCommerce dashboard pages.
- General: use new functionality available in WordPress 5.3.
- PHP: resolve deprecation warnings in anticipation of PHP 7.4.
- Related Posts: avoid conflicts with other plugins adding elements below the post content, especially when the AMP plugin is active on the site.
- SSO: ensure that the Secure Sign In Form is displayed properly when using WordPress 5.3.
- Widgets: update deprecated option in the Facebook Page Plugin widget.
- WordPress.com REST API: ensure compatibility with WordPress 5.3.

### Bug fixes
- Admin Page: remove Jetpack dashboard link for registered users (non admins) when the site is not connected to WordPress.com.
- Admin Page: translate empty Stats chart's message.
- Admin Page: change default settings tab depending on your role.
- Admin Page: do not display Composing header for editors.
- Block Editor: ensure that the Ad block is compatible with dark themes.
- Contact Form: revise the email validation function to include length limit.
- Debug: reduce instances when an inconclusive response would result in an error.
- Geo-Location: fix spacing for RSS geo-location namespaces.
- Image CDN: remove wp-dom-ready dependency to improve performance on the frontend.
- Search: add hooks for when Search falls back to using the local database.
- Site Logo: ensure that the right stylesheet is loaded depending on your site's language.
- Site Verification Tools: ensure that you can connect your site to Google Search Console even when Publicize is disabled.
- Sync: prevent a PHP Notice in some cases where a post isn't actually a post.
- Widgets: ensure that the Google Maps API key in the Contact Info widget can be set to only work on your domain.
- Widgets: fix timeout issues that may sometimes occur in the GoodReads widget when user has added lots of books to their account.
- WordPress.com REST API: better site preview support for sites using WordPress in a subdirectory.

## [7.8] - 2019-10-01
### Enhancements
- Connection flow: remove some of the text from the connection prompt.
- Dashboard: remove custom About menu page ordering.
- Dashboard: review and remove unnecessary queries.
- General: remove files that were deprecated in Jetpack 7.5.
- General: remove outdated pre-PHP 5.6 era code.
- Image CDN: check for local file upload before processing post images.
- Markdown Block: display in the block picker even if the classic Markdown feature is disabled.
- Recurring Payments: add an alignment option to the button.
- Recurring Payments: improve the display of connection notifications.
- Tiled Galleries: the block is now available even if you've disable the "Image Accelerator" feature.
- WordPress.com REST API: improve detection of the Full Site Editing feature.

### Improved compatibility
- AMP / Sharing: include Open Graph metadata to AMP Story posts.
- General: avoid conflicts when using Jetpack alongside other plugins or services that rely on an Autoloader.

### Bug fixes
- Activity Log: avoid displaying events from the Action Scheduler.
- Ads Block: avoid PHP errors when loading posts via the WordPress.com interface.
- Blocks: ensure that all blocks are properly translated when a translation is available.
- Dashboard: do not display Plans page to non-connected admins.
- Post Images: look for representative images in inner blocks as well.
- Shortcodes: add title attribute to Archive.org and Archive.org Book embeds.
- Sync: avoid issues when using deprecated Sync functions.
- WordPress.com dashboard styles: fix layout on Plugins > Add New Page, on mobile devices.

## 7.7.2 - 2019-09-23
### Bug fixes
- General: fix connection issues when attempting to install and connect Jetpack from a mobile app.

## 7.7.1 - 2019-09-06
### Bug fixes
- Connection Flow: avoid any errors linked to browser cookie policies during connection request.
- General: additional check to avoid warnings on plugin update.
- SSO: avoid Fatal errors happening during some log in attempts.
- Sync: check if IXR client exists to prevent errors when updating the plugin.

## [7.7] - 2019-09-03
### Major Enhancements
- This release brings in multiple improvements to the WordPress.com connection process, to fix issues site owners may experience when first connecting their site to WordPress.com.

### Enhancements
- Anti-spam: improve the flow to configure Akismet from Jetpack's Dashboard.
- Blocks: add new utility to get all CSS classes for a given block.
- Bruteforce Login Protection: improve Network Activation detection on Multisite networks.
- Dashboard: update all illustrations to use new color scheme.
- General: log XML-RPC communication errors between the site and WordPress.com.
- General: use HTTPS URLs when linking to external sites when possible.
- General: warn admins when about to delete another admin user that happens to be the main Jetpack admin on the site.
- Sharing / Publicize: add Open Graph Meta Tags to archive pages.
- Sitemaps: reduce sitemap cache duration when using Jetpack's Development mode.
- Social menus: replace the outdated Medium icon with updated logo.
- Stats: improve method used to enqueue JavaScript when the feature is active.
- Videos: Add video settings to Jetpack's enhanced video block.
- Widgets: improve the creation process and display of maps inside the Contact Info Widget.
- Widgets: add more RSS feed patterns to the Social Icons Widget.
- Widgets: add new `jetpack_widget_authors_params` filter to the Authors widget, to allow site owners to customize the list of authors.
- WordPress.com API: add option to manage Full Site Editing.
- WordPress.com Interface: allow language to be changed even if `WPLANG` constant is defined.
- WooCommerce Analytics: use core WordPress function to enqueue script asynchronously.

### Improved compatibility
- Ads: make sure the Ad block generates ads that are compatible with the AMP plugin.
- Image CDN: update the size of images used in AMP Stories when using the AMP plugin.
- Responsive Videos: improve compatibility and avoid validation errors when using the AMP plugin.
- WordPress.com API: avoid errors when used in combination with the Polylang plugin.
- WordPress.com API: improve compatibility with plugins that alter the behavior of search queries.

### Bug fixes
- Bruteforce Login Protection: fix the display of the admin notice displayed on Multisite networks.
- Contact Form: update the feedback post type capability to a valid value.
- Dashboard: improve the layout of the Connection modal on mobile devices.
- General: do not redirect during automatic upgrades.
- Image CDN: support the `medium_large` image sizes.
- Related Posts: ensure Related Posts can be displayed when using the AMP plugin and Jetpack's Sharing feature.
- Search: authenticated search requests will now display non-public content.
- Sitemaps: improve the display of descriptions in video sitemaps, when they include HTML content.
- Stats: load RTL stylesheet for dashboard widget, to fix layout issues on RTL language sites.
- WordPress.com API: fix API responses which contain malformed (non-UTF-8) data.
- WordPress.com Toolbar: limit access to Stats and Plan menu items.

## [7.6] - 2019-08-06
### Enhancements
- Backups: add ability to send SSH credentials.
- Blocks: allow the insertion and preview of any Jetpack block in the editor, even when the block is only available via a Paid plan.
- Carousel: use a pointer cursor when hovering over galleries that utilise the Carousel feature.
- Dashboard: improve the display of the feature cards in the main Jetpack dashboard.
- General: hide edit post link on your site when viewing it via the WordPress mobile app.
- oEmbeds: add support for Song.link service.
- Stats: improve performance of the Stats tracking pixel by eliminating blocking JavaScript.
- Stats: improve Cache performance by switching from the WordPress Options API to the WordPress Transient API.
- Support links: use the Beta support form when on a development version.
- Sync: add a term taxonomy blacklist option, and start blacklisting taxonomies that do not need to be synchronized with WordPress.com.
- Sync: improve reliability of the synchronization of taxonomies.
- Videos: ensure any deprecations added in the core video block are not overwritten.
- Widgets: allow the customization of avatar image options in the Top Posts Widget, via a filter.
- Widgets: add option to open Flickr gallery images in a new tab.
- WordPress.com Activity Log: avoid display issues with WooCommerce Product Reviews.

### Improved compatibility
- AMP: ensure CSS compatibility with the Sharing buttons.
- AMP: ensure full compatibility with Jetpack's Image CDN.
- Dashboard: fix layout issues when viewing the dashboard on WordPress.com Business sites.
- Compatibility suite for shared libraries: fix PHP notice when running suite.
- Contact Form: ensure the Date picker field does not cause any AMP validation errors.

### Bug fixes
- Admin Page: fix the behaviour of the Jetpack Videos button in the "My Plan" tab.
- Admin Page: fix a typo in the Magic Links modal.
- Connection process: bring back the ability to connect to WordPress.com via XML-RPC or REST API.
- Custom CSS: fix Media Width label layout issue in Firefox.
- Dashboard Notices: fix layout issues on sites using an RTL language.
- Sync: fix home and Site URL synchronization issues on sites with custom Cron implementations.
- WordPress.com Activity Log: add Action Scheduler to the list of blacklisted post types

## [7.5.3] - 2019-07-17
### Bug fixes
- General: Fixes plugin activation/deactivation hooks that were accidentally disabled.
- General: Fixes fatal errors that were possible when using pre-7.5 Jetpack internal API.

## [7.5.2] - 2019-07-04
### Bug fixes
- General: Fixes an error when a site's connection to WordPress.com is set to "Safe Mode".

## [7.5.1] - 2019-07-02
### Bug fixes
- General: Fixes an error when trying to delete the Jetpack plugin.
- General: Fixes supported PHP version declaration.

## [7.5] - 2019-07-02
### Enhancements
- Admin Page: add an option to send a magic link that will help you log in to the mobile apps in one click.
- Admin Page: improve style and wording of many different sections of the dashboard to clarify the role of each feature.
- Admin Page: remove feature that would offer you to activate a list of recommended features upon connecting your site to WordPress.com.
- Backups: include updates to term relationships when backing up Post object changes.
- Backups: synchronize ABSPATH value to help setting up SSH credentials when using Jetpack Backups.
- Faceboook Embeds: support new video URL format.
- Lazy Load: allow adding event handlers to images.
- Recurring Payments Block: improve the display of the block in the editor.
- WordAds: update link to daily earnings stats on WordPress.com.
- WordAds: provide additional details for custom ads.txt entries in the Jetpack dashboard.
- WordPress.com Toolbar: add colors to Recovery Mode button.

### Improved compatibility
- Admin Page: improve display of the Jetpack Dashboard in IE11.
- Sharing: avoid displaying extra list items below the sharing buttons when using the AMP plugin.
- Staging enviroments: add staging enviroment detection for DreamPress sites.

### Bug fixes
- Admin Page: fix display of backup details in the Jetpack dashboard.
- Admin Page: do not disable Widget Visibility and Widgets toggles in Development mode.
- Sitemaps: ensure links to sitemaps appear in robots.txt
- Slideshow Block: fix CSS class name.
- Videos: ensure that Video Poster images are always displayed properly.

## [7.4.1] - 2019-06-17
### Bug fix
- Contact Form Block: avoid errors when trying to edit a form block, when using the Gutenberg plugin.

## [7.4] - 2019-06-04
### Enhancements
- About Page: remove submenu and add link to page in the footer of Jetpack's dashboard.
- Admin Page: remove Themes card on Plans tab.
- Admin Page: consolidate the look of the different discussion settings.
- Admin Page: add Security Checklist information.
- Business Hours Block: improve the display of Business Hours.
- Business Hours Block: Simplify hours format.
- Comment Form: use HTTP 4xx status codes for comment errors.
- Contact Form Block: improve styles for better display on mobile devices.
- General: introduce a new Jetpack Logo package, to make it easier to share and re-use.
- Multisite: Use modern `wp_initialize_site` hook when automatically connecting new sites.
- Recurring Payments Block: automatically add button to the post content once you create it.
- Recurring Payments Block: improve the display of the renewal frequency in button list.
- Recurring Payments Block: require a paid plan to use the button.
- Recurring Payments Block: improve the look of the payment modal on mobile devices.
- Search: add new option for cross-site search permissions.
- Sharing: update default sharing settings to include buttons.
- Sitemaps: rename the `jetpack_sitemap_generate` and `jetpack_news_sitemap_generate` filters to the more accurate `jetpack_sitemap_include_in_robotstxt` and `jetpack_news_sitemap_include_in_robotstxt`.
- Slideshow Block: depending on viewport, display prev/next arrows.
- Slideshow Block: remove outline when focussing on the block.
- Sync: offer posts, comments, and comment meta checksums when providing sync status.
- Tiled Galleries: add `srcset` in the editor for an improved editing experience.
- WordPress.com Block Editor: allow managing reusable blocks in the WordPress.com interface.
- WordPress.com Toolbar: display hamburger icon in toolbar when in the block editor.
- WordPress.com Toolbar: display a link to exit recovery mode when it is active on the site.

### Improved compatibility
- Display Posts Widget: remove overly opinionated CSS.
- General: Jetpack now requires PHP 5.3.2, and will display a notice if your site uses an older version of PHP.
- General: display a notice and log an error if your version of WordPress is not supported by Jetpack.
- General: Update `Jetpack::get_content_width()` to ensure that only numeric values are used.
- GIF Block: improve compatibility with the AMP plugin.
- Shortcodes: bring more of our shortcodes to meet current WordPress Coding Standards to help us maintain these features in the future.
- Site Health: improve Jetpack errors' messaging in WordPress' new Site Health tools.

### Bug fixes
- Admin Page: make sure the Jetpack Dashboard is displayed properly in IE11.
- Admin Page: do not show Plugin Autoupdates card on admin searches.
- Carousel: avoid scrolling back to the top of the page when you close the Carousel view.
- Connect Flow: sanitize from parameter when building connection URL.
- Mobile Themes: fix "View Full Site" and "View Mobile Site" links when WordPress lives in a subdirectory.
- Recurring Payments Block: avoid invalid subscription amounts.
- Recurring Payments Block: allow line breaks in the payment button.
- Related Posts: do not add markup to attachment pages by default.
- SEO Tools: support taxonomy archive pages in page titles.
- Sharing: make sure the Whatsapp button works well in all browsers, including Firefox on desktop.
- Shortcodes: update embed type detection for Medium Collections.
- Social Icons SVG: switch to the presentation role for better accessibility.
- Subscriptions: display checkboxes above the comment submit button.
- Sync: add new WP Cli commands to help in monitoring and updating sync settings.
- Tracks: limit the length of the strings saved for feature searches.
- Unit Tests: add support for testing using VVV 3.0.
- Verification Tools: make sure the feature can be disabled by override.
- WooCommerce Analytics: remove duplicate self-executing anonymous function.
- WordPress.com Interface: make sure navigation menu items match the one available in the WordPress.com interface.
- WordPress.com Toolbar: restore the previous layout.
- WordPress.com Toolbar: ensure you are properly logged out of your WordPress.com account when you sign out of your site using the toolbar.
- WP Cli: ensure that WP Cli commands added by Jetpack include translator comments when necessary, to help with translations.

## [7.3.1] - 2019-05-14
### Bug fixes
- Admin Experience: Correct underline location under a dollar sign.
- Deprecated Hooks: Do not offer a replacement for jetpack_json_manage_api_enabled since there isn't an equal replacement.
- Debugger: Clarify labels in the Site Health Info section.
- Likes and Sharing: Remove duplicate control in the block editor for Likes/Sharing. We added a native block editor plugin, but left the old fallback.
- WordPress.com Editor: Redirect to a login page when logging out from the block editor on WordPress.com.
- WordPress.com Toolbar: Add menu icon for smaller screen widths to restore wp-admin navigation menu.

## [7.3] - 2019-05-07
### Major Enhancements
- We streamlined the default features of Jetpack to make the "out of the box" experience better.
- WordPress 5.2 will add a new Site Health section to your dashboard. Jetpack already integrates with it, letting you know that your Jetpack features are working!

### Enhancements
- Admin Experience: Improve our "just in time messages" and "Recommended Features" for new sites setting up Jetpack for the first time.
- Admin Experience: Add an "About Jetpack" page to let folks know more about Automattic, the company behind WordPress.com and Jetpack.
- Admin Experience: Add a link to the full list of Jetpack features in the footer of Jetpack dashboard pages.
- Backups: Add SSH CLI command for hosting integration support.
- Block Editor: Compose posts with the Block Editor posts via WordPress.com for their Jetpack sites!
- Block Editor: Transform core images to Tiled Galleries or Slideshow blocks and back!
- Block Editor: Provide an option to disable particular extensions.
- Contact Form: Add a "grunion_after_message_sent" hook for after a form submission is e-mailed. Thanks Tim Nolte for contributing to Jetpack!
- Contact Form: Do not prefill for administrators on their own sites.
- Grammar and Spelling: Remove from Jetpack. We've chekced the spelling alot over the years, but now time to retire.
- Membership Block: Add a new block behind the JETPACK_BETA_BLOCKS constant. Stay tuned!
- Photon: Remove jQuery dependency for photon.js. Same Image CDN awesomeness with less overhead.
- Portfolios: Remove the "Portfolio Items" description that would display on some themes.
- Sharing: Add a "sharing_ajax_action" to to allow other plugins and scripts to render sharing buttons. Thanks Darren Cooney!
- Social Icons: Add Stack Overflow support. Welcome to the Jetpack contributor ranks Muhammad Osama Arshad!
- Sync: Report details on what is queued up to sync on the status endpoint.
- Sync: Improve importer detection so we can better handle cases of imported content.
- Sync: Add an option to disable sync for an entire network.
- Sync: Adds new WP-CLI Jetpack Sync commands: settings, enable, disable, reset.
- Testimonials: Sort by menu order to give site owners more flexibility for display. Thanks Felipe Elia!
- Tiled Galleries: Add improved layout for when images are in the process of uploading.
- Tiled Galleries: Add responsive imaging (srcset) support to the Tiled Gallery block.
- WordAds: Add location id (e.g. under the post) to the ad calls.
- WordPress.com API: Add behind the scene improvements to support the WordPress.com site management experience.
- WordPress.com API: Add the public property to the Post Types endpoint response.
- WordPress.com Menu Bar: Redesign to direct navigation items to WordPress.com instead of duplicating experiences.

### Improved compatibility
- Blocks: Use the Editor's "BlockIcon" for native placeholder icons instead of custom CSS.
- Blocks: Drop i18n wrapper, use @wordpress/i18n directly. This means it will be easier and faster to provide translated bits of text.
- Blocks: Move block development to the Jetpack repo. You shouldn't see any changes, but this helps us make Jetpack Blocks better faster.
- Block Editor: Improve the experience of using the Block Editor via the WordPress.com dashboard.
- Browser Compatibility: Remove legacy code for Internet Explorer 10.
- Coding Standards: Update our code to match the latest WordPress coding standards in various places.
- Likes and Sharing: Add Likes and Sharing settings as a Block Editor extension.
- Related Posts: Improve the internationalization of the "in X category" text.
- Simple Payments: Easily convert old shortcode-style Simple Payment buttons to a block.

### Bug fixes
- Admin Dashboard: Improve headings when searching for Jetpack features.
- Admin Dashboard: Remove legacy views no longer used in Jetpack.
- Blocks: Fix some design oddities in Form and Contact Info blocks.
- Carousel: Allow any title to be displayed. We used to try to be smart about default file names, but that caused some problems.
- Development Mode: Display fewer sections of the Admin Dashboard. Some simply don't apply in Development Mode.
- Google Plus: Remove from Social Icons and Sharing since the service has retired.
- Internationalization: Translate various sections missed, such as "just in time messages" and block search keywords.
- Manage: Remove Manage as an independent module. These features have been fully integrated for a few versions now.
- Multisite: Restore ability to connect subsites via the Network Admin.
- Open Graph Tags: Prevent a PHP notice on some author pages.
- Sharing: Improve accessibility of sharing buttons by increasing contrast ratio. Props https://titan.as
- Sharing: Fix the alignment of the official buttons for LinkedIn and Pinterest.
- Shortcodes: Retire the Google Video, Jetpack Subscribe, and Digg shortcodes.
- Slideshow: Fix a JavaScript error that occurs when block is first added.
- Slideshow: Add slideshow images to Open Graph tags when using the Slideshow block.
- Social Icons: Remove Google+, uses the generic Google now.
- Subscriptions: Correct conflicts that were possible with the checkboxes after a comment submission form.
- Theme Tools: Ensure Featured Content tag is retained on a post after saving. Thanks Anis Ladram, you're a Jetpack contributor now!
- Uninstalling Jetpack: Prevent notice about JETPACK\_\_PLUGIN_DIR already being defined when programmatically uninstalling Jetpack. (But why would you uninstall?)
- Widgets: Remove the Cookies & Consents Banner (not just hide it) after consenting. Thanks Tony Tettinger!

## [7.2.1] - 2019-04-04

- Feature Hints: display suggestions only for features available under the site's current plan.
- Feature Hints: improve visual display to make more distinct from search results.
- Feature Hints: disable hints once administrators have dismissed three hints.
- Slideshow Block: resolve an issue that broke navigating between images.

## [7.2] - 2019-04-02
### Major Enhancements
- Adds a Repeat Visitor block that controls block visibility based on how often a visitor has viewed the page.
- New option to disable Ads blocks for visitors on mobile devices.

### Enhancements
- Admin Dashboard: improve text and design to make your administration experience all the better.
- Jumpstart: streamline what features are suggested to be activated when setting up Jetpack for the first time.
- Password Checker: adds a password checker class that will help Jetpack let you know if you're using a weak password. More about this coming in a future release!
- Plans: refactor how Jetpack Plans are coded within Jetpack to improve performance and help prevent any future bugs.
- Post Images: provide the image itself when requesting an attachment's post image.
- REST API: Enable Likes and Sharing meta field for all post types.
- Related Posts: improve HTML markup for related posts, with emphasis on accessibility.
- Search: add an easy way to see the raw Jetpack Search query results in the search page's source code.
- Shortcodes: allow links in Quiz shortcode explanations.
- Widgets: improve the text for the Blog Stats widget when stats data cannot be retrieved from WordPress.com.

### Improved compatibility
- General: require WordPress 5.0! To celebrate, we cleaned out some compatibility code that supported older versions. We know how to party.
- General: update various parts of Jetpack to fully align with WordPress coding standards to make developing Jetpack easier!
- Connection: notify site owners when a plugin or theme is double-encoding URL redirects.
- Shortcodes: update the Ustream shortcode to use the HTML5 player for a better experience on all browsers.
- Shortcodes: add AMP support for Crowdsignal polls and shortcodes.
- Sitemaps: add thumbnails to video sitemaps to improve compatibility with Google Search Console. Props Adam Heckler!
- Sync: improve performance when using the VIP Legacy Redirect plugin.
- Twenty Nineteen Compatibility: prevent sharing buttons overlapping with the Like button. Props Torres!
- VideoPress: update right-to-left language CSS to remove extra styles only used on browsers no longer supported.
- Widgets: improve rendering of Contact Info widget map when using the AMP plugin.

### Bug fixes
- Admin Dashboard: fix an error that you'd see in the console when changing your Carousel settings.
- Blocks: fix an issue where sometimes we would attempt to register a particular block twice. I'm looking at you, Related Posts.
- Blocks: display all Business Hours details, even if they're the default set.
- Blocks: fix an error that occurred when loading some translations in the Block Editor.
- Blocks: resolve a conflict between the Ads block and infinite scroll that would cause new posts to sometimes not load.
- General: ensure the proper Jetpack plan is reflected throughout Jetpack and the administrative dashboard.
- Plugin Search: display Akismet and VaultPress plugin cards when WordPress.org suggests them.
- Publicize: remove unused assets, like images and JavaScript that aren't needed anymore.
- Related Posts: restore use of the jetpack_relatedposts_filter_options filter.
- Security: Improvements to the Likes feature and the Slideshow block.
- Sharing: update WhatsApp to be more consistent with the other sharing buttons.
- Shortcodes: remove Lytro service, which closed in March.
- Stats: properly handle an error from the REST API that sometimes caused issues with the Stats Dashboard.
- Widgets: display all characters in an address from Contact Info correctly when sometimes we encoded those that we'd expect in an URL.
- Widgets: improve the performance of the Contact Info widget by eliminating unused JavaScript.

## [7.1.1] - 2019-03-06
### Bug fixes
- General: avoid conflicting with other plugins when suggesting Jetpack features on the Plugins screen.
- Publicize: avoid errors when the feature is not active on a site.
- Widgets: improve performance of the Top Posts and the Blog Stats widgets on high-traffic sites.
- Subscriptions: fix an issue that prevented displaying subscribers count in the subscription forms.
- Tiled Galleries / Slideshows: ensure they can be displayed properly in Internet Explorer 11.

## [7.1] - 2019-03-05
### Major Enhancements
- Block Editor: this release introduces 6 new blocks:
  - the Ads block allows you to insert different ads from [our WordAds program](https://jetpack.com/support/ads/) within your posts and pages.
  - the Mailchimp block allows your readers to easily subscribe to your Mailchimp newsletter.
  - the Video block supports VideoPress videos if you've purchased our Premium or Professional plan.
  - the Slideshow block allows you to insert beautiful slideshows in your posts and pages.
  - The Business Hours blocks is useful for companies who want to display their business's Opening Hours on their site.
  - The Contact Info block is useful for any business who may want to display useful information on a post or page.

### Enhancements
- Admin Page: move Carousel settings from Performance to Writing section.
- Ads: include search results pages under the `Archive` toggle.
- Block Editor: improve block registration structure for better management of block availability.
- General: remove IE8 support fallbacks.
- General: add feature suggestions to the plugin search screen.
- Image CDN: add new mode that disables the creation of resized images, thus saving disk space.
- Instagram: update embed to support Instagram TV URLs.
- Post Images detection: add support for alt text.
- Plans: clarify upgrade prompts in the Jetpack dashboard's Plans page.
- Publicize: remove the Google+ interface as the Social Network is now deprecated.
- Related Posts: update block to allow for up to 6 related posts.
- Social Menus & Icons: add Discord Support.
- Support: add additional tests to check when Jetpack isn't working as expected and ensures all current debugging platforms use the same testing list.
- Simple Payments: add generic currency fallback symbol.
- Sync: further performance improvements in PHP 7+ environments.
- Woocommerce Analytics: include product type with analytics data.

### Improved compatibility
- General: replace all .dev TLD references by .test as the .dev TLD will soon become available for registration.
- PHP 7.3: introduce automated testing for PHP 7.3.
- Site Accelerator: ensure compatibility with the AMP plugin.
- Twenty Nineteen: fix Top Posts and Pages Widget image list margins.
- WordPress 5.1 Compatibility: update usage of `wp_schedule_single_event` to match changes in WordPress.

### Bug fixes
- Copy Post: ensure the feature can be used when using non-standard post formats.
- Infinite Scroll: fix vertical spacing for new posts loaded with Infinite Scroll.
- Internationalization: fix minor problem affecting translations in the block editor.
- Mobile Theme: fix PHP notices when trying to display gallery images.
- Mobile Theme: fix redirection issues when clicking on the "Desktop version" links.
- Photon: add paypalobjects.com to the list of banned domains, as this domain already relies on a CDN.
- Publicize / Subscriptions: do not show message at the top of the editor when creating a private post.
- Spelling / Grammar: fix error when spellchecking the contents of a Classic block in the block editor.
- Top Posts: allow fetching posts from a long timeframe when using the `jetpack_top_posts_days` filter.
- Related Posts: avoid display a dulplicated set of related posts when using the Related Posts block.
- REST API: fix a bug causing Likes settings on a post to sometimes be flipped.
- Security: fix an XSS vulnerability in the "My Community" widget.
- Security: avoid bypassing Protect's Math Fallback challenge.
- Site Stats: do not show the Jetpack logo in the Stats dashboard widget title in the Screen Options tab.
- Theme Tools: support alternative Pinterest domain extensions in the Social Menus tool.
- Widgets: support alternative Pinterest domain extensions in the Social Icons Widget.
- Widgets: update the Cookies & Consents Banner to be fully accessible on mobile devices.

## [7.0.1] - 2019-02-14
### Improved compatibility
- Publicize: update LinkedIn connections to use newer API, anticipating changes with LinkedIn's API v1 on March 1st.
- Publicize: display a message inviting site owners to reconnect their site to their LinkedIn profile.
- Publicize: remove section in Settings > Sharing in the dashboard.

### Bug fixes
- Tiled Galleries: avoid errors when converting a tiled gallery into a block.
- Security: ensure json_encode()d data safely output to the page.
- Shortlinks: do not show Jetpack Sidebar in the block editor if Shortlinks are not available.
- Sync: avoid errors in WordPress' code editor, for sites using PHP 7 with `fastcgi_finish_request` enabled.

## [7.0] - 2019-02-05
### Major Enhancements
- Block Editor: introduce a new Gif block to help you quickly search and add Gif images to your posts.
- Copy Post: this new feature allows you to quickly create a new draft based on a post that's already published.

### Enhancements
- Block Editor: update the way we check for available blocks and extensions.
- Connection flow: display a notice upon connection when the site is suspended.
- Contact Form: add more options to customize the look of the submit button.
- Likes / Publicize: in the Jetpack Dashboard, add explanation to clarify the role of the features.
- REST API: add likes and sharing settings to the REST API Post response.
- Sharing: deprecate the Google+ sharing Button.
- Sharing: deprecate the Google+ embed shortcode.
- Shortcodes: rely on WordPress Core to handle SlideShare slideshow embeds.
- Shortcodes: cache the output of the Twitter shortcode.
- Subscriptions: remove obsolete polyfill JavaScript from the Subscriptions form.
- Subscriptions: allow more customization of the subscription form's submit button.
- Sync: improvements to the synchronization of plugin and theme updates.
- Sync: improve performance for sites using PHP 7, with `fastcgi_finish_request` enabled.
- Sync: synchronize plugin and theme fatal errors reported by WordPress 5.1.
- Widgets: deprecate the Google+ widgets.
- WordPress.com: allow the display of plugin action links in the WordPress.com plugins' interface.

### Improved compatibility
- Lazy Images: fix a compatibility issue with themes that overwrite classes on html.
- Contact Form: ensure contact form submissions with long words do not break the site layout, regardless of the theme.
- Publicize: remove the option to connect your site to a Google+ account, in anticipation of the service's shutdown.

### Bug fixes
- Admin Page: avoid PHP notices when looking at non-Jetpack admin pages.
- Carousel: fix display issue when viewing images with long captions.
- Carousel: avoid errors when fetching comments in the Carousel modal.
- CSS: fix the behavior of the CSS concatenation filter.
- Multisite: fix the display of the main connection banner.
- Protect: ensure the Math fallback is displayed when necessary.
- Publicize: avoid Fatal Errors on sites using Development Mode.
- Responsive videos: do not apply for videos that benefit from WordPress' own Responsive Embeds solution.
- Shortcodes: only load Mailchimp CSS when needed.
- Subscriptions: display subscription options below the comment form, even when you are logged in to your WordPress account.
- WordPress.com REST API: add new endpoint to allow the creation of a WooCommerce connection via the API.

## [6.9] - 2019-01-10
### Major Enhancements
- Block Editor: this release introduces new blocks: a Subcription form block, a Tiled Gallery block, and a Related Posts block.

### Enhancements
- Admin Page: several changes to improve navigation and connection flows for new and existing Jetpack site owners.
- Admin Page: make the Jetpack dashboard wider on large screens for a better experience.
- Affiliate tools: offer options for affiliate partners to manage affiliation links on their site.
- Carousel: add support for the new Tiled Gallery block.
- Contact Form: use the comment blacklist to filter contact form submissions.
- Dashboard notices: automatically dismiss notices once a feature has been activated.
- Dashboard notices: fix styling to work better with the Hello Dolly plugin.
- Internationalization: add new locales, ensure existing ones are up to date.
- REST API: new endpoint to expose Gutenberg block and plugin availabilty.
- Search: add hook to get_filters() to allow the use of custom filters.
- Shortcodes: add new Mailchimp shortcode to insert Mailchimp subscription forms anywhere in your posts and pages.
- SSO: offer message introducing the feature to new users.
- Stats: improve the design of the Stats dashboard widget.
- Widgets: add filter to set DoNotTrack in Twitter Timeline widget.
- WordPress.com REST API: add new option to set sites to private.

### Improved compatibility
- AMP: ensure that all Jetpack features are compatible with the latest version of the AMP plugin. Solves issues previously encountered with sharing buttons and stats.
- Images: ensure that images inserted with new block editor can be used in Open Graph Meta tags, Related Posts, and Publicized posts.
- PHP 7.3: avoid PHP warnings so the plugin can be fully compatible with the latest version of PHP.
- Sharing: do not add Jetpack's Twitter Meta Tags when the WP To Twitter plugin is active.
- Twenty Nineteen: additional style adjustments to make sure all Jetpack widgets look good with the theme.
- WooCommerce: do not include product reviews in comment counts in the WordPress.com REST API.

### Bug fixes
- Admin Page: update feature limits mentioned when disconnecting Jetpack from WordPress.com
- Block Editor: fix loading of translations in the editor when Jetpack's Site Accelerator feature is active.
- Carousel: ensure that Carousel works well with the Gallery block in the new block editor.
- Carousel: do not open modal when clicking on a link in a caption
- Publicize: improve synchronization of sharing settings with WordPress.com.
- Publicize: only display Gutenberg Publicize UI to users with the correct permissions.
- Responsive videos: don't load if theme supports core responsive embeds.
- Search: fix fatal error when the Search Widget is enabled while the site is in Development Mode.
- Sharing: update Tumblr official sharing button.
- Shortcodes: update YouTube shortcode to support more video link formats.
- Shortlinks: add the option to view shortlinks in the block editor.
- Simple Payments: only register block when all needed data is available.
- Widgets: only load Social Icons widget scripts and styles when necessary.
- WooCommerce Analytics: avoid Fatal Errors in some specific site setups.
- WooCommerce Analytics: improve performance by avoiding unnecessary calls to the feature when it is not needed.

## [6.8.1] - 2018-12-06
### Bug fixes
- Contact Form: security changes to improve the display of success messages after submitting a form.
- Publicize: avoid Fatal errors when trying to create or edit posts from a Custom Post Type that supports Publicize.
- Sync: improve synchronization of WooCommerce events.
- WordPress.com REST API: handle WooCommerce Product reviews for a better display in apps that use the API.

## [6.8] - 2018-11-27
### Major Enhancements
- This release introduces the first wave of Jetpack blocks built for the new block editor, available in WordPress 5.0.

### Enhancements
- General: improve ability to create and troubleshoot Jetpack connections.
- REST API: new endpoint for testing the Jetpack connection.

### Improved compatibility
- Akismet: improve caching of all queries for Akismet status.
- Spellcheck / Grammar: we've made sure the Jetpack feature did not create any error when using the block editor.
- Twenty Nineteen: ensure compatibility with Jetpack's widgets.

### Bug fixes
- Asset CDN: do not try to serve assets from non-public versions.
- Carousel: handle galleries created via the Gallery block in the new block editor.
- Photon: make sure our image CDN is fully compatible with the block editor.

## [6.7] - 2018-11-06
### Major Enhancements
- Site acceleration: new toggle to serve both your images and static files (like CSS and JavaScript) from our CDN.
- Activity: update Jetpack dashboard to include links to our Activity page, where you can view a record of every change and update on your site.

### Enhancements
- Admin page: add site Activity card.
- Blocks: provide a mechanism so editor blocks can be translated.
- Blocks: enqueue Jetpack blocks in the block editor when blocks are available.
- Debug tools: add information about missing XML extension in self-help tools.
- REST API: introduce endpoint for retrieving related posts of a particular post.
- Search: add an advanced `excess_boost` param which can be adjusted with filters to fine tune query scoring.
- Sharing / Publicize: change the icons used in the Jetpack dashboard to clarify where the configuration links lead.
- Secure Sign On: update wording on admin pages to avoid confusion.
- Shortcodes: update the Polldaddy shortcode to use the new brand, Crowdsignal.
- Sitemaps: coding standards changes.
- Site Verification Tools: improve display of the tool's description on mobile devices.
- Unit Tests: improve process for faster tests.

### Improved compatibility
- Themes: ensure compatibility between Jetpack features and the new WordPress default theme, Twenty Nineteen.
- AMP: add support for GitHub's Gist shortcodes.
- PHP 7.3: update Infinite Scroll to avoid PHP warnings when using the latest version of PHP.
- Protect: fix output of Protect's Math challenge on login forms created by third-party plugins.
- Plugins: add a WordPress.com themed plugins page for users managing their plugins via the WordPress.com interface.
- Site Verification Tools: do not enable Google's Auto-verification option when a site using a maintenance / coming soon plugin.

### Bug fixes
- Blocks: update the VR block to be fully compatible with the latest version of WordPress and Gutenberg.
- Comment Likes: only prefetch domains used by the feature.
- CSS Concatenation: make sure all concatenated CSS is up to date.
- Featured Content: no longer hides the "featured" tag from the WordPress.com Editor or the mobile apps.
- Geolocation: avoid a PHP notice when setting location for a post in the WordPress.com post editor.
- Likes: ensure that the Likes column is accessible.
- REST API: Ensure only strings as escaped as URLs.
- Search: avoid PHP warning with Search widget.
- Sharing: improve accessibility of email sharing button.
- Simple Payments / Widget Visibility: avoid potential Fatal errors on some specific server configurations when updating Jetpack.
- Sitemaps: remove double encoding of site name in news sitemap.
- Sitemaps: ensure homepage is only included once.
- Sitemaps: provide richer "not found" message to site admins.
- Sitemaps: ensure sitemap is refreshed faster after upgrading Jetpack.
- Sitemaps: avoid protocol mismatches between the sitemaps and the site.
- Site Verification Tools: make sure we validate meta tags when saving.

## [6.6.1] - 2018-10-10
### Bug fixes
- Sitemaps: improve initial sitemap creation process.
- Widgets: fix missing CSS for the Social Icons Widgets.

## [6.6] - 2018-10-09
### Major Enhancements
- Verification Tools: enable one-click site verification and sitemap.xml registration with Google.

### Enhancements
- Admin Interface: update all Jetpack settings screens to use a similar design.
- API: add flags to determine if Jetpack Search is enabled and supported.
- CDN: First Beta version of the Photon CDN -- Speed up sites and increase max concurrent connections through Photon by cloud-hosting Jetpack and WordPress Core scripts, styles, and assets.
- Contact Form: add filters to allow customizing the class attributes of inputs and buttons.
- General: add more constants to error log for the Jetpack test suite.
- Gutenberg: add infrastructure necessary to add new blocks via Jetpack.
- Lazy Images: load the placeholder via the `srcset` attribute instead of the `src` attribute.
- Masterbar: add link to Activity Log.
- Publicize: the Path Social Network is closing in October. The option has consequently been removed from the Publicize interface.
- Search: improve the feature activation process.
- Search: update the admin interface to give more information about what the feature does and how it can be used.
- Simple Payments: update all mentions of the product for a more consistent naming convention and less confusion for both site owners and translators.
- Sync: log action when an attachment is added to a post for the first time.
- Sync: add URL details to synchronization requests.
- Sync: detect if a post is saved via Gutenberg when synchronizing post events.

### Improved compatibility
- Shortcodes: update Mailchimp shortcode to match the new format offered by Mailchimp.

### Bug fixes
- CSS Concatenation: add Authors and Social Icons widgets to concatenated styles.
- Featured Content: avoid registering duplicate Post Types.
- Geo Location: only enqueue Dashicons when necessary.
- Google Analytics: do not output tracking code when the "Enhanced eCommerce" option is active, but the WooCommerce plugin is not.
- Infinite Scroll: add a Privacy Link to the site's footer if a Privacy Policy was set up via WordPress's privacy options.
- Infinite Scroll: fix video playback of VideoPress videos loaded via Infinite Scroll.
- Protect: fix layout of legend that prompts the user to solve the math fallback so it works better in all languages.
- Responsive Videos: avoid PHP notice.
- Sharing: do not record stats if the stats module is disabled.
- Sharing: allow saving sharing button options on media edit page as well.
- Shortcodes: ensure we build minified and RTL stylesheets for slideshows.
- Simple Payments: Stop contributors from creating inaccessible buttons with a "pending" post status.
- Sitemaps: no longer add images attached to non-published posts to the image sitemap.
- Slideshows: ensure arrows point in the right direction for RTL Languages.
- Sync: avoid PHP notices when synchronizing user information.
- VideoPress: avoid duplicate rel attributes in links.
- VideoPress: do not block access to the Video settings for our customers using a 2-year plan.

## [6.5] - 2018-09-04
### Major Enhancements
- WordAds: Added ability to include custom ads.txt entries in the ads module.

### Enhancements
- Admin Page: Added ability to disable backups UI by filter when VaultPress is not activated.
- Comments: Moved the Subscription checkboxes on a comment form from after the submit button to before the submit button.
- General: Removed the outdated "Site Verification Services" card in Tools.
- General: Removed jetpack_enable_site_verification filter. We recommend filtering access to verification tools using jetpack_get_available_modules instead.
- General: Simplified the logic of Jetpack's signed HTTP requests code.
- Lazy Images: Updated lazy images to use a default base64 encoded transparent to reduce a network request.

### Improved compatibility
- Geo Location: Fixed a compatibility issue with other plugins that added meta attributes to site feeds with the `rss2_ns`, `atom_ns` or `rdf_ns` filters.

### Bug fixes
- AMP: Fix PHP notice when rendering AMP images with unknown width and height.
- Contact Forms: We fixed an issue where personal data eraser requests didn't erase all requested feedback.
- General: Improves compatibility with the upcoming PHP 7.3.
- General: Updated input validation for meta tags given in site verification.
- Lazy Images: Deprecated jetpack_lazy_images_skip_image_with_atttributes filter in favor of jetpack_lazy_images_skip_image_with_attributes to address typo.
- Sharing: Fixed duplicate rel tags on Sharing links.
- Search: Fixed an issue where a CSS and JavaScript file could be enqueued unnecessarily if the Search module was activated and if the site was using the Query Monitor plugin.
- Shortcodes: Updated Wufoo Shortcode to always load over https and use async form embed.
- Widgets: Fixed excessive logging issue with Twitter Timeline widget.
- Widgets: Removed cutoff date check for Twitter Timeline widget as it is no longer necessary.
- Widgets: Added decimal precision validator to Simple Payments Widget price field on the Customizer for supporting Japanese Yen.

## [6.4.2] - 2018-08-10
### Bug fixes
- Comments: We fixed an error that broke functionality of Social Login for comments.

## [6.4.1] - 2018-08-08
### Bug fixes
- Comments: We fixed an error that broke functionality of nested comments.

## [6.4] - 2018-08-07
### Enhancements
- Connection: Updated connect splash screen with new content.
- Sharing: Sharing section in wp-admin will now redirect to Calypso instead.
- Docs: Added documentation for retrieving provision status of a site.
- Shortcodes: Added oEmbed support for flat.io.
- Widgets: Added `jetpack_top_posts_widget_layout` filter that allows you to create a custom display layout for the Top posts widget.
- Privacy tools: Identify the data export/erasure callbacks for Feedback posts using associative keys, to better match the convention in Core.
- Privacy tools: Added the `grunion_contact_form_delete_feedback_post` filter hook to allow specific Feedback posts to be bypassed during data erasure requests, similar to the `wp_anonymize_comment` filter in Core.
- Contact Fork: Disabled random table optimizations on core tables.

### Improved compatibility
- AMP: Improved AMP compatibility for Comments iframe.
- General: The SEO Framework is no longer a conflicting Open Graph plugin and is now better compatible with Jetpack.

### Bug fixes
- Shortcodes: Removed extra black bars from YouTube embeds as controls are inside the container now.
- Simple Payments: Fixed the custom post type bug that affected Simple Payments widget for 2 year subscriptions.
- Simple Payments: Fixed site failure which happens on Multisite installation with Simple Payments widget.
- Simple Payments: Fixed syntax and misc compatibility issues with Simple Payments widget on PHP 5.2.
- Simple Payments: Added warning for admin users if Simple Payments is not enabled but there are products published on pages/posts as a widget.
- Lazy Images: Fixed an issue with images not loading while updating quantity in WooCommerce shopping cart.
- Lazy Images: Fixed centered images that do not crop properly when no JavaScript is enabled.
- General: Fixed auto scrolling to top when following the Quick Tour buttons.
- General: Removed ability to set custom name for Site Identity section.
- General: Added advanced control capabilities to image extraction from posts.

## [6.3.3] - 2018-07-30
### Facebook API Maintenance
- On the 1st of August, 2018 Facebook sunsets its API allowing to post updates to your Profile Page. Only the API allowing to post to Facebook Pages will remain. This required several changes to Jetpack that we are presenting in this release:
  - Publicize: making sure we are handling existing connections gracefully.
  - Publicize: using logo font instead of images to make the UI up to date and mobile ready.
  - Publicize: removing the ability to select Facebook Profile connections in the UI.

### Bug fixes
- General: properly handle Jetpack connection owner transition process.

## [6.3.2] - 2018-07-04
### Bug fixes
- Simple Payment: Fix compatibility issues with PHP versions 5.3 and below

## [6.3] - 2018-07-03
### Major Enhancements
- Simple Payment: Added Simple Payment Products as Widgets, with the option to manage them via the Customizer.

### Enhancements
- Connection: Added a new connect splash screen content.
- Jetpack Dashboard: We removed the labels reading 'PAID' in order to introduce a better way to remark paid features.
- General: Added support to display geo-location data added to posts and pages with Calypso.

### Improved compatibility
- Protect: We solved an issue related to interaction with bbPress when trying to log in via a bbPress login widget. You would get redirected a few times to log in again after solving the math puzzle.

### Bug fixes
- Comments: Implemented Core WordPress' Comment Cookie Consent Checkbox in Jetpack Comments.
- General: We solved an issue that arised when using the Front End Editor feature plugin. A fatal error wass thrown due to us assuming the `enter_title_here` filter would only run within wp-admin.
- General: Fixed a compatibility problem between WordPress TinyMCE and Jetpack Markdown when visiting the WordPress Dashboard.
- Lazy Images: Fixed behavior for when JavaScript is disabled.
- Markdown: We fixed the naming of the class used for code blocks that specify a language.
- Simple Payments: Fixed an error when the user had published Simple Payment Products but their Professional Subscription had expired.
- Sitemap: We fixed the format of the date shown for videos on the video sitemap.
- Stats: We fixed the width of the Stats page for wide screens.

## [6.2.1] - 2018-06-08
### Bug fixes
- AMP: We fixed the rendering of the stats pixel for legacy, non-paired, non-canonical AMP pages.
- Shortcodes: Fixed a fatal coming form the VR shortcode when using the Gutenberg editor in the frontend.

## [6.2] - 2018-06-05
### Major Enhancements
- Shortcodes: Added Gutenberg block for the [vr] shortcode.

### Enhancements
- AMP: Allow Jetpack features to work on AMP pages, and prevent Jetpack features from rendering to the front end at all.
- Content Options: We now exclude Custom Post Types like Portfolio and Testimonial when we toggle content/excerpt via the Blog Display option in the customizer.
- Cookies & Consent Widget: Added a "top" option for the cookie widget position. The existing bottom of the screen position is the default.
- Tiled Galleries: use Photon if active when a Tiled Gallery links to media file.

### Improved compatibility
- Widgets: Deprecated the use of Widget IDs in the Twitter Timeline Widget given that Twitter deprecates Widget IDs on July, 27th 2018.

### Bug fixes
- Contact Form: Fixed an issue with undefined variables and a warning being logged when submitting the Contact Form.
- Contact Form: Fixed scrolling/height for very large contact forms.
- Widgets: Fixed Cookies & Consent Widget's bottom margin for themes that set a specific margin for forms.
- Related Posts: Made it not try to fetch related posts for an unpublished post.
- Sharing: Fixed an issue that resulted in wrong URLs for sharing on WhatsApp.
- Sharing: Fixed the way we check if Akismet is active and has a valid key by caching the result of the verification.
- Shortcodes: Fixed the Facebook shortcode in wp-admin.
- Widget Visibility: Fixed styling for MS Edge.
- Widgets: Removed .widget class from Cookies and Consent widget styles since .widget is not used in every theme.

## [6.1.1] - 2018-05-22
### Enhancements
- Ads: Added new setting for Banner consent expiration. Added new filter jetpack_disable_eu_cookie_law_widget, which can be used to disable the banner.
- Ads: Added a new personalized-ads-consent cookie for ads-enabled sites.
- Ads: Added requirement and notice, and button-click opt-in for ads module users.
- Ads: When a user site has a Privacy Policy page set (introduced in 4.9.6), we now default to using that privacy policy as a custom policy URL.
- GDPR: A new warning is displayed while configuring an instance of the EU Cookie Law widget: "Caution: The default policy URL only covers cookies set by Jetpack. If you're running other plugins, custom cookies, or third-party tracking technologies, you should create and link to your own cookie statement."
- GDPR: Added Feedback data (i.e., Contact Form Submissions) to the Personal Data exported and/or erased by the latest version of WordPress core.

### Bug fixes
- Ads: We updated Ads behavior to not show unless the visitor is on the main query within the loop.
- General: We fixed a bug that resulted in an alert box showing for sites set to languages deriving from main ones.
- Lazy Images: Fixed a bug where images would disappear when scrolling.
- Sharing: make sure JS files can be loaded on development sites.
- Sharing: Added check for validating Akismet key before allowing sharing by email.
- WooCommerce Analytics: Fixed PHP warning when attemping to get a list of plugins.

## [6.1] - 2018-05-01
### Major Enhancements
- WordAds: Introduced shortcode for inline Ad placement.
- WordAds: Added support for the ads.txt file.

### Enhancements
- Dashboard: We improved the styles of status numbers so it doesn't look like floating.
- JSON API: Added support for Google My Business integration available on WordPress.com.
- Masterbar: We removed the Next Steps link from the Account sidebar.
- Publicize: Let the user know that we are going to send emails to subscribers and publicize to the different accounts.
- Settings: Added "Privacy Information" links to each Jetpack module/feature card.
- Shortcodes: Mixcloud shortcode now uses oEmbed.
- Stats: Added a new filter jetpack_honor_dnt_header_for_stats, which if enabled would not track stats for visitors with DNT enabled.
- Sync: Removed requirement for gzencode.
- Widgets: always load script via HTTPS for Gravatar Hovercards.

### Improved compatibility
- Social Icons Widget: Improved support on screen reader text for themes that do not provide support out of the box.
- Sharing: Removed the sharing and like display functionality from Cart, Checkout, and Account WooCommerce pages.

### Bug fixes
- Admin Page: We fixed the internationalization of the plans page.
- Ads: We fixed a problem that impeded Premium Plan customers to activate Google Analytics.
- Auto Updates: We fixed a warning being thrown due to a bad concatenation of strings.
- General: Fixed a warning that was being logged due to attempting to use in_array() over a variable that didn't always contain an array.
- General: Fixed Warning: count(): Parameter must be an array or an object that implements Countable showing on PHP 7.x.
- JSON API: Fixed internationalization on embed endpoint.
- Theme Tools: Show featured images in WooCommerce pages when Display on blog and archives is turned off for Themes that support this feature.
- Publicize: Avoid adding Publicize post meta when a post transitions to publish and it is not a publicize-able post type.
- Settings: Fixed the icon representing the minimum plan needed for SEO and Google Analytics features.
- Slideshow: Fixed an invalid argument supplied for foreach() warning.
- SSO: We fixed the name of a filter which contained a typo before. The filter is now named: `jetpack_sso_auth_cookie_expiration`.
- SSO: Fixed some cases where we were not handling secure cookies for sites running over https.
- Sync: Fixed Warning: Invalid argument supplied for foreach().
- Sync: Fixed Warning: Warning: json_encode(): recursion detected.
- WooCommerce Analytics: fixed broken Remove From Cart link.

## [6.0] - 2018-04-03
### Major Enhancements
- Admin Page: Introduced a new Privacy admin page linked at the bottom of the Jetpack dashboard.
- Admin Page: Introduced a Privacy toggle that allows the user to disable event tracking.
- Widgets: Added new Social Icons widget and deprecated old Social Media Icons widget.

### Enhancements
- Activity Log: Started syncing comment untrashed and comment unspammed events.
- Admin Page: Added inline module settings for plan welcome page.
- Admin Page: Removed Javascript patterns previously used in the Admin Page that should improve performance lightly (bind pattern).
- Admin Page: Made Jetpack Monitor setting management easier by adding a simple toggle.
- Admin Page: Moved the button for closing the Jumpstart modal closer to the dialog so it's more visible.
- Admin Page: Updated the "install and activate" link in the Backups card to be a functional link matching the "Set up" button.
- Admin Page: Updated notices style to be more accessible.
- Admin Page: We now show a link to see all plans on small screens.
- Admin Page: Settings in Jetpack dashboard now feature contextual help and a link to learn more about it.
- Ads: Added site id to head meta.
- Comments: Improved accessibility of comments form by adding title attributes.
- Connect: Removed account creation links from below the Set Up Jetpack buttons.
- General: Show correct available status in Jetpack modules list if module is not supported by current plan.
- General: Removed holiday snow module.
- General: Return error in wp-cli if activating a module that is not supported by the current plan.
- Google Translate Widget: Made sure the widget is responsive by default.
- JITM: We now allow specifying that a jitm can be opened in a new window, or the same window.
- JITM: We now don't use all caps for buttons text.
- Likes: Removed Likes from Jumpstart.
- Likes/Sharing: Moved metabox in post editor to the right side for a better fit.
- Masterbar: Made the Sign Out link in the Master always log you out from WordPress.com.
- Publicize: Made styling of Publicize more consistent with wp-admin.
- Protect: Started blocking XML RPC requests when they get marked as blocked by Protect.
- Search: Made the Search widget available whether or not Extra Sidebar Widgets is enabled.
- SEO Tools: Removed SEO Tools from Jumpstart
- Shortcodes: We now load Twitters widget.js over https.
- Subscriptions: We've made it a better experience if you try to subscribe to a site you are already subscribed to.
- Sync: Stopped syncing personal data coming from WooCommerce orders.
- VideoPress: Default to grid view when linking to upload videos
- Warm Welcome: Added Search to the features listed on the Warm Welcome dialog for Professional Plan.
- Widgets: Added rel=noopener attribute to links in the Display WordPress Posts widget if set to open in a new window.

### Improved compatibility
- bbPress: Markdown support added for bbPress CPTs.
- PHP 7.1: Fixed an error coming from one of our json-api endpoints.

### Bug fixes
- Admin Page: Fixed Dashboard connection card from showing text that overflows the card.
- Admin Page: Fixed directory separator character used when displaying the site URL on the disconnect dialog.
- Admin Page: Fixed an issue by which clicking the back button on a page visited after the Admin Page would result in the Admin Page being rendered with cached data.
- Admin Page: Don't show a Set Up button when searching for modules that are inactive in Jetpack Settings page. The Set Up button is meant for paid features coming from plugins.
- Admin Page: Make it clear when tracking begins in the connetion dialog.
- Admin Page: Hide the date range tabs when the initial dialog is shown.
- Admin Page: Fixed the positioning of popovers in the Jetpack Settings page.
- Admin Page: Fixed a bug with the Ads settings toggle.
- Admin Page: Fixed a display issue for the custom user capability "jetpack_connect".
- Admin Page: Made sure translations are properly applied to several phrases.
- Connection Banner: Updated style to better fit wide screens.
- Connection Banner: Added illustration SVGs.
- Contact Form: Fixed width style of input for Website address.
- Google Analytics: fix PHP notice on search pages.
- Infinite Scroll: Fixed issues where the first was being duplicated on scroll.
- Likes: Made manually enabled likes remain being likeable if Likes are enabled for all posts
- Masterbar: Fixed a javascript error that would pop up with the Grammarly extension enabled on Chrome macOS.
- Search: Added default values for the Search widget so it can be added from the Customizer.
- Settings: Fixed overflow/overlap when there are many ignored phrases in spelling options.
- Settings: Updated SEO/analytics links to avoid unnecessary redirects.
- Stats: Fixed column spacing styling issues in WP Dashboard box for Jetpack stats.
- VaultPress: Remove menu item that links nowhere when Rewind is enabled.
- Widgets: Fixed issue with custom URL choice and selective refresh in the EU Cookie Law widget.
- WooCommerce Analytics: Fixed PHP warning coming from str_replace usage.
- WooCommerce Analytics: Started tracking all possible ways to add a product to a cart.

## [5.9] - 2018-03-06
### Major Enhancements
- WooCommerce Analytics: Added a new module for WooCommerce analytics that will use Jetpack's analytics functionality to help you track activity on your WooCommerce store.
- Custom Content Types: Added support for excerpts on Testimonial and Portfolio.

### Enhancements
- Activity Log: Improved the way we show failed login attempts in Jetpack's Activity Log.
- Admin Page: We now hide settings for Lazy Images and Photon in the Admin page when the modules are not enabled due to being filtered out by jetpack_get_available_modules.
- Admin Page: Now we only show the dismissal button in Apps card of the Jetpack Dashboard for admin users.
- Build: Added a pre-commit hook for linting the Jetpack Admin Page source code. This aids in finding common syntax and style problems before having to wait for automated tests to run.
- JSON API: We removed an obsolete endpoint for updating invites.
- Onboarding: Added the ability to configure the country for a business address the using the Onboarding functionality of Jetpack.
- Onboarding: Added the ability to enable the stats module when using the Onboarding functionality.
- Onboarding: We now delete the onboarding token when the site gets connected.
- Jetpack Start: Updated scripts for partners allowing to pass a tracking ID when provisioning or cancelling a plan which will help in debugging.
- Jetpack Start: Improved the documentation for partners so they're now able to get them right on the Jetpack's Github repository under the docs/partners directory.
- Plans: Correctly forward the client IP address for currency localization.
- Plans: Updated the copy-text on Jetpack's Admin page for plans to be more concise on the features of each plan.
- REST API: Added a plans endpoint to Jetpack's REST API to better handle the features of each Jetpack plan internally.
- Search Implicitly activate Jetpack Search when attempting to add the Jetpack Search widget.
- Search: Updated the Jetpack Search settings card to be more helpful in setting up the widget.
- Search: We made the "Add Jetpack Search Widget" link in the Search module settings card open the widgets section of the customizer.
- Search: Move any active search widgets to the inactive list if you disable the search module.
- Search: Only log mysql and ES query times that are less than 60 seconds. There are some outliers that mess up our stats.
- Sync: Improved the way widget titles are synchronized to WordPress.com servers when widgets are saved or updated.
- Twitter Cards: Added new jetpack_twitter_image_default filter to allow themes and plugins to customize twitter:image when no suitable image is found automatically.
- We updated the way we handle Jetpack's green color in out stylesheets for better compatibility with Jetpack's new logo.

### Improved compatibility
- Admin Page: Jetpack's Admin Page javascript code is now fully compatible with React 16.
- JSON API: Updated the modules endpoint Jetpack's JSON API to reply with a new property `override` that indicates if a module was either enabled or disabled by a filter.
- Lazy Images: Updated the library used as IntersectionObserver for Lazy Images. We now use the W3C IntersectionObserver polyfill.
- Lazy Images: Jetpack now allows the lazy images module to skip images with the skip-lazy css class or any given class of your choice by using the jetpack_lazy_images_blacklisted_classes filter.
- Masterbar: Updated the sign out button behavior of the Masterbar to not sign you out of WordPress.com when you sign out of your site for regular Jetpack sites.
- REST API: Updated the modules endpoint in Jetpack's REST API to be aware of modules that have been filtered through option_jetpack_active_modules allowing for better compatibility with custom Jetpack installation where the administrator decides to filter out specific Jetpack modules.
- Sync: Added the jetpack_sync_action_before_enqueue action that's done when anything gets enqueued before being synchronized to WordPress.com servers.

### Bug fixes
- Admin Page: Removed all linting warnings for the JS code of the Admin page. These were only shown in development builds.
- Connect: Fixed an issue that sometimes resulted in a notice being shown about another user already having connected a Jetpack site when attempting to connect your site to WordPress.com
- General: Added suppress_filters param to get_posts / get_children function calls.
- Markdown: Updated WordAds code to not use create_function which is getting deprecated in PHP 7.2.
- Sync: Fixed a problem in Jetpack Sync code when trying to get property of non-object in the post syncing file.
- Sync: Stopped synchronizing the sitemap post types to WordPress.com servers as it was an issue given the size of these.
- Tracks events: Track events are logged now only if the user has accepted ToS and not just if Jetpack is connected.
- Widget Visibility: Added a decodeEntities function in widget-conditions.js to handle entity decoding for the minor conditions dropdown.
- WordAds: Updated WordAds code to not use create_function which is getting deprecated in PHP 7.2.

## [5.8] - 2018-02-06
### Major Enhancements
- [Lazy Images](https://jetpack.com/support/lazy-images/): after a Beta
  period, you can now enable this new feature from Jetpack > Settings in your
  dashboard.
- [Elasticsearch-powered search](https://jetpack.com/features/design/elasticsearch-powered-search/):
  also out of Beta! We've improved the way data is indexed behind the scenes,
  and made changes to the Search widget and its filters. (Elasticsearch is a
  trademark of Elasticsearch BV, registered in the U.S. and in other countries.)

### Enhancements
- Comment moderation tools: moderation emails now point to WordPress.com when
  using the `edit_links_calypso_redirect` option.
- Custom CSS: add CSS Grid Layout support.
- Dashboard: update list of features available in Paid plans.
- Dashboard: improve the display of notices inside the Jetpack dashboard.
- Dashboard: update content displayed in the Jetpack dashboard when not
  connected to WordPress.com.
- Development mode: improve the display of the development notice.
- General: add a new filter, `jetpack_active_modules`, allowing site owners to
  filter the list of active modules.
- Notices: add rel tags to notice links to avoid issues when links open in a
  new window.
- Onboarding: add functionality for saving Business Address in the Contact
  Info widget.
- Onboarding: save site type during site setup process.
- Onboarding: enable loading of specific modules when using the Onboarding
  process.
- Post Images: allow passing size when searching for images in HTML.
- REST API: update the plugin installation process to use a new library.
- REST API: allow changing the number of posts displayed in the RSS feed, and
  whether feeds display full text or a summary.
- REST API: simplify our invites endpoint.
- Sharing: make sure the Whatsapp button works on mobile and on desktop.
- Sharing: add new filter, `wp_sharing_email_send_post_subject`, to allow
  modifying the email sharing subject line.
- Shortcodes: update the GettyImages shortcode to use the new format required
  by GettyImages.
- Site Settings: add support for site language and timezone settings.
- Sync: improve synchronization of user actions, theme and plugin edits /
  updates, post status, updates on Multisite networks, Protect events, and
  WooCommerce's meta data.
- WordAds: enable the Ads in the header by default.
- WordAds: add filters so site owners can control the display of the ads via
  code as well.

### Improved compatibility
- Lazy Images: fix issues with the Gazette theme.
- Open Graph: add Open Graph Metabox to the list of conflicting plugins.
- Masterbar: fix incompatibility with BeaverBuilder plugin.
- PHP 7.2: fix issues when running Jetpack with PHP 7.2.

### Bug fixes
- Carousel: fix PHP Notice with images using custom meta.
- Dashboard: make sure all links to WordPress.com point to the right site's
  settings on WordPress.com.
- Dashboard: update links to the plugin interface on WordPress.com to load the
  full plugin management page.
- General: fix images shown in the dashboard when Jetpack is installed in a
  directory different than `jetpack`.
- Lazy Images: make sure Lazy Load can be triggered even when images are added
  to the content very late.
- Stats: make sure the Stats script is XHTML compliant.
- Widgets: Mailchimp - avoid conflicts with jQuery UI.

## [5.7.1] - 2018-01-16
### Bug Fixes
- Protect: Fixed the math problem fallback for logging into Multisite installations.
- Settings: Made sure that the Security tab is no longer constantly updating the displayed information.

## [5.7] - 2018-01-02
### Enhancements
- Added ability to create revisions of Portfolio Projects.
- Users hosting their sites with our Pressable partner who have Rewind access can now jump from the new Activity card in the Jetpack dashboard to the Activity Log in WordPress.com and restore or download backups for the site.
- Comments: Edit links for comments in the frontend can redirect to calypso if the Jetpack option `edit_links_calypso_redirect` is enabled.
- Protect: Updated the styling of the Protect page for recovering access to your site when you're locked out of it.
- Search: Improved the UI for customizing the Search widget.

### Improved compatibility
- Comments: Updated our filtering behavior for Jetpack comments so other plugins appending html to the comments section are able to do it instead of being filtered out by Jetpack.
- Widgets: We updated Goodreads URLs to support https schema.
- Masterbar: We now hide the Masterbar settings card in Jetpack’s Admin Page for sites that are set to always show the Masterbar.
- Lazy Images: Added a callback for processing image attributes array when attempting to lazy load images are loaded via `wp_get_attachment_image`.
- Search: Added hooks to the search filters widget so that other plugins/themes can hook in and change its output.

### Bug fixes
- REST API: Added a check for avoiding a fatal error when attempting to include Akismet class files in case the Akismet plugin files are present but the permissions on the files there are set to be not readable
- Markdown: Fixed bug where code inside shortcodes wasn't correctly restored from the hash.
- Search: Fixed the link that acts as a month and year filter removal toggle.

## [5.6.1] - 2017-12-14
### Security Improvements
- Contact Forms: Hardened security in Contact Form processing.

### Enhancements
- Sharing: Bumped the character limit to 280 when sharing a post to Twitter.

### Bug fixes
- Widget Visibility: Fixed a bug that disabled "saving" the widget when removing a Widget Visibility rule.

## [5.6] - 2017-12-05
### Major Enhancements
- Google Analytics: Add support for universal analytics for WooCommerce.
- Performance: minify all JavaScript files used in the plugin.
- Performance: add new Lazy Images module.
- Protect: add new mechanism allowing you to send yourself an email with a
  link to the form when you are locked out of your site.

### Enhancements
- Custom CSS: add new set of font properties that can be used in the CSS
  editor.
- Photon: do not remove `width` and `height` attributes from image tags when
  known.
- Sitemaps: add CLI commands to purge and built the sitemaps.
- Sitemaps: only display the reporter log success messages if
  `JETPACK_DEV_DEBUG` is defined.
- WordPress.com API: add new endpoints to allow for better comment management
  in third party interfaces like WordPress.com.
- WordPress.com Toolbar: prevent dns prefetching for logged out users.

### Improved compatibility
- Stats: remove function deprecated in PHP 7.2.

### Bug fixes
- Comment Likes: make sure Like text is properly translated.
- General: only load stats code when necessary.
- Related Posts: allow site owners to exclude multiple blog posts from the
  list of Related Posts.
- Sharing: remove inline JavaScript used in the email sharing form.
- Search: Maintain ordering of the search filters in the widget.
- Sync: avoid PHP notices during the synchronization process.

## [5.5.1] - 2017-11-21
### Bug fixes
- In Jetpack 5.5 we made some changes that created errors if you were using other plugins that added custom links to the Plugins menu. This is now fixed.
- We have fixed a problem that did not allow to upload plugins using API requests.
- Open Graph links in post headers are no longer invalid in some special cases.
- We fixed warnings happening when syncing users with WordPress.com.
- We updated the way the Google+ button is loaded to match changes made by Google, to ensure the button is always displayed properly.
- We fixed conflicts between Jetpack's Responsive Videos and the updates made to Video players in WordPress 4.9.
- We updated Publicize's message length to match Twitter's new 280 character limit.

## [5.5] - 2017-11-07
### Major Enhancements
- Jetpack is now fully compatible with WordPress's [new Gallery Widget](https://make.wordpress.org/core/2017/09/25/introducing-the-gallery-widget/). Your old Gallery widgets powered by Jetpack will switch to the new Widget when you update to WordPress 4.9.

### Enhancements
- We have improved the performance when loading the Jetpack Settings in the dashboard by optimizing the number of calls made when loading the page.
- We have updated the plugin to do a better job of cleaning up after itself whenever you decide to remove Jetpack from your site.
- We made some changes to reduce the number of connection issues that may happen on a site when switching from HTTP to HTTPs.
- We made some performance improvements to the Jetpack dashboard interface, to make sure your options and settings are loaded faster there.
- Error messages are also better in the Jetpack Dashboard; whenever you can't update settings, Jetpack will provide you with more information about why.
- We improved the Jetpack update process to make sure updating Jetpack does not stress your database during it, even on high-traffic sites.
- The next version of WordPress, 4.9, will be released very soon and will include [a lot of changes to its code editors](https://make.wordpress.org/core/2017/10/22/code-editing-improvements-in-wordpress-4-9/). Jetpack's Custom CSS will be fully compatible with the new editors and their syntax highlighting feature.
- We also made changes to make sure Jetpack was fully compatible with the [role and capability changes](https://make.wordpress.org/core/2017/10/15/improvements-for-roles-and-capabilities-in-4-9/) in WordPress 4.9.
- We have made some performance improvements to the Carousel feature.
- Contact Form: do not process shortcodes in widgets when WordPress itself does, starting in 4.9.
- Contact Form: we have improved the "website" field to display better error messages when you don't supply a URL. We have also improved the look of the date picker for the date field.
- Contact Form: avoid duplicate slashes when loading editor style.
- Masterbar: update the "Plugins" menu item to match the updated design on WordPress.com.
- Open Graph: do not display images smaller than Facebook's required size.
- Sharing: use Google's minified libraries to improve performance when loading Google buttons.
- Sharing: update Open Graph Image tags appearing on the home page to offer better alternatives based on your site settings in Appearance > Customize.
- We improved the way sitemaps are built so they do not consume too much memory when they are generated.
- WP.me Shorlinks: those links will now always use HTTPS.
- Spellchecker: we improved the admin interface to make it more clear when adding ignored phrases and saving them.
- Subscriptions: we added a filter so third party developers can track comment subscription activations.
- Sync: synchronize plugin action links to add that information to WordPress.com.
- Sync: improvements to better track theme and widget changes.
- VideoPress: we removed Jetpack version locking for directly embedded VideoPress videos to ensure all users receive the newest version of the player.
- We added a new filter (`jetpack_google_translate_widget_layout`) to the Google Translate Widget to allow you to change its layout.
- WordPress.com REST API: improve comment management for all roles, including post authors.
- WordPress.com REST API: allow site owners to manage comments on attachment pages from WordPress.com.
- WordPress.com REST API: improve the response from the API when WordPress' autoupdates are disabled.

### Improved compatibility
- You can now use Jetpack's contact form and Yoast SEO's Focus keywords on the same page without any issues in the editor.
- Top Posts Widget: avoid Fatal Errors when the widget is used on a site using WPML, and when a popular post cannot be found by WPML.
- Sync: add more Custom Post Types from third-party plugins to the list of things we do not synchronize with WordPress.com, to improve sync performance.
- Sharing: since [Press This is now a plugin and not part of WordPress itself](https://make.wordpress.org/core/2017/11/02/press-this-in-4-9/), we removed the Press This sharing button if you are not using the plugin.

### Bug fixes
- We now avoid displaying notices to user roles that cannot benefit or act based on the info in the notices.
- Gravatar Hovercards: avoid PHP Notices when the user info is an object.
- Infinite Scroll: avoid PHP notices when a site customizes galleries thanks to the `post_gallery` filter.
- Mailchimp: make sure subscription forms can still be embedded in posts and pages.
- Mailchimp: do not require the use of the shortcodes feature to use the Mailchimp widget.
- Mailchimp: fix issue where Mailchimp form code could not be added to the Mailchimp widget.
- Masterbar: avoid JavaScript errors by always loading jQuery.
- Post By Email: do not display any content in the email address field if no email address has ever been set before.
- Publicize: avoid errors when DOMDocument is not available.
- Publicize: we now hide the feature activation toggle if you are not allowed to manage Jetpack features.
- Search: make sure module cannot be activated when the site does not use a Plan.
- SEO Tools: do not output any custom meta tags if another SEO plugin is already active.
- Sharing: make sure Twitter Cards can be displayed even when a post does not include a title.
- Sharing: fix alignment of sharing buttons in the admin preview when using custom sharing buttons.
- Sitemaps: wait a minute before to generate sitemaps when the feature is activated, to avoid performance issues.
- Sync: avoid synchronization issues on Multisite networks using custom domains.
- Top Posts Widget: display the default title when it is set to empty.
- Milestone Widget: make sure the widget is displayed properly and can easily be translated into other languages.
- Verification Tools: avoid notices when saving changes on a Multisite network admin page.
- VideoPress: avoid missing file warning in the editor when using an RTL language.
- Upcoming events Widget: avoid PHP notices on sites using a custom timezone setting.
- WordPress.com REST API: avoid errors when installing plugins via the WordPress.com API.

## [5.4] - 2017-10-03
### Major Enhancements
- Multiple improvements to the connection process, to allow more people to use the Jetpack plugin, even on very specific server configurations.
- Add a new Welcome screen to guide site owners after they have purchased a Jetpack plan.

### Enhancements
- Add Schema.org markup to the Contact Info Widget.
- Add a new "Date" field to the Contact Form.
- Do not show any update notices when in [development mode](http://jetpack.com/support/development-mode).
- Improve our documentation to help contributors set up a unit testing environment.
- Avoid conflicts between Jetpack's Infinite Scroll and other Infinite Scroll plugins.
- Improvements to the WordPress.com REST API to avoid issues when interacting with your site's categories and tags on WordPress.com.
- Allow third party plugin and theme authors to add new menu items to the WordPress.com toolbar.
- Improve the Content Options panel displayed in the Customizer with certain themes.
- Add architecture for the Jetpack Search feature, available for Jetpack Professional users.
- Simple Payments: improve the display of the payment items when used on your site.
- Ensure a proper display of the Recipe shortcode on sites using an RTL language.
- Improve the display of the Facebook posts, images, and all other Facebook embeds in your posts.
- Synchronize the author information for all published posts.
- Record how Jetpack was discovered and activated to better understand how site owners first discover Jetpack.
- Improve the display and options offered with the Milestone Widget.

### Bug fixes
- We fixed layout issues appearing in the admin interface for IE11 users.
- Comment Form: avoid whitespace sometimes appearing below the form with some themes.
- Contact Form: avoid errors in the post editor on sites using RTL languages.
- Toolbar: always display the Toolbar when it's active, regardless of other admin bar settings.
- Widget Visibility: make sure rules are correctly migrated from the old Jetpack image widget to the new WordPress Image Widget.
- Avoid errors showing that Jetpack is out of date on WordPress.com, when running a Multisite network.
- WP CLI: avoid warnings when using the `wp jetpack protect whitelist list` command to list the whitelisted IP addresses in the Protect feature.
- Avoid displaying raw HTML in the Stats Configuration screen.
- Comment edits are reflected properly in wordpress.com.

## [5.3] - 2017-09-05
### Major Enhancements
- Full PHP 7.1 compatibility.
- It's now possible to preview your site within WordPress.com.

### Enhancements
- The Ads feature now gives you more options and control over the ads displayed on your site.
- Increased performance in the admin by cutting back on unnecessary requests.
- Loading comment avatars from Facebook and Twitter through a more secure https.
- Admin UI is much friendlier on initial activation when there are no stats to display.
- You're now able to stop VideoPress from looping a video during autoplay through the shortcode.
- Made some optimizations to the Jetpack connection process which means connecting your site more is more reliable.
- The EU Cookie Law widget got some styling improvements and looks better in any theme.
- There's a new Jetpack CLI command to allow testing of the Jetpack connection.
- Added the Likes and Monitor features to our recommended features list, making it easier to activate for new sites.
- Improvements made that makes sure we have the most up-to-date version of your site when managing from WordPress.com.
- Added a link to view your Comments in the WordPress.com toolbar.
- Lots of minor design improvements to the Jetpack admin area.
- We've found a few places where we were able to optimize the loading of css files.
- Removed the Omnisearch feature.

### Bug fixes
- Fixed compatibility issues with plugins using TinyMCE.
- Contact Form submission emails have been fixed for sites hosted on SiteGround.
- Updating WordPress.com themes will no longer have any problems.
- The Sitemaps feature will no longer error with posts/images with special characters in the title.
- There are no more conflicts with the ACF plugin when adding a new custom field.
- Fixed a bug that would cause some plugins to throw warnings with the Shortcode feature.
- We're no longer loading a font on the front-end for the Likes feature, which will also have some performance benefits.
- The Jetpack admin UI had some bugs that were causing some features to not display the correct active status, which are squashed now.
- Cleaned up our markup to avoid XHTML validation errors.
- Brought back a filter for the Widget Visibility feature that was accidentally removed.
- Managing your comments and comment authors more reliable from WordPress.com.

## [5.2.1] - 2017-08-02
### Bug fixes
- Solves an issue that caused widgets to lose their content when saved in WP Admin or Customizer.

## [5.2] - 2017-08-01
### Major Enhancements
- Contact Forms now sports a fancy new interface that allows you to visually compose your form in the editor.
- We have a new and slick way to showcase and explain the features we recommend to activate to new users.

### Enhancements
- Reduced 500kb from plugin zip file, which means faster updates.
- Refactored and reduced code for Comment Likes so it's faster and lighter.

### Bug fixes
- An inconsistency experienced in WordPress.com dashboard when Related Posts settings were set in the local site's WP Admin is now fixed.
- Fixed a 404 when loading Open Sans font from a stylesheet plus now it's only enqueued if it will be used.
- Solve PHP warnings when Image widget wasn't migrated.

## [5.1] - 2017-07-05
### Major Enhancements
- You and your readers can now show appreciation to particularly clever comments with the new Comment Likes feature.

### Enhancements
- Quickly visit your current site's front-end directly from the Masterbar's new "View Site" item.
- Site data fetch from /me/sites REST API endpoint now includes `blog_public` in the list of returned options.
- The Flickr widget now automatically displays images in a grid if there's enough room.
- E-mail sharing is now disabled by default unless it's explicitly enabled by a filter or Akismet is active.

### Compatibility Improvements
- Updated instructions in Flickr widget to reflect recent changes to the Flickr UI.

### Bug fixes
- EU Cookie Law Banner cookie no longer cached.
- WP Admin menu can now be accessed in mobile when Masterbar is displayed.
- We now sync the `order_id` for `order_items` in older WooCommerce versions.
- UI now handles VaultPress connection or registration problems gracefully.
- Photon now works correctly with images uploaded before WordPress 2.7.

## [5.0] - 2017-06-06
### Enhancements
- Several changes to the Jetpack dashboard and notices: alignment tweaks, code refactor, text simplification, and more.
- Changes to the communication layer between your site and WordPress.com, to improve performance and allow you to do more to manage your site from WordPress.com.
- Social menu gets icons for Etsy, Meetup, 500px, and Goodreads.
- Jetpack data sync now better supports WordPress updates, themes changes, widgets, and multisite networks.
- Video is updated to be fully compatible with the upcoming Media Widget.
- Force secure WordPress.com API requests for request body, remove deprecated stats methods, and add new endpoints for post listing and user invitations.
- Jetpack's Command Line tools can now output information about the primary Jetpack site owner. Try `wp jetpack status`!
- Custom CSS now supports the `animation-fill-mode`, `fill`, and `stroke` properties.
- Remove the "Menus" item from the WordPress.com toolbar for parity with the toolbar on WordPress.com.
- Improve the display of the Omnisearch results page on sites using an RTL language.
- Trim any white space when adding new email address in the Contact Info Widget.
- Improve the look of your recipes in search engine result pages, when you use the Recipe shortcode.

### Compatibility Improvements
- Improve the connection process for end users and hosts.
- Improve compatibility of Jetpack data sync with WooCommerce and Pet Manager plugins.
- Make sure Jetpack's SEO Tools don't conflict with other SEO plugins that may already be active on the site, like Yoast SEO or All In One SEO Pack.

### Bug Fixes
- Add a "Set Up" button when a Personal plan is purchased, but VaultPress isn't active yet.
- When the Ads feature is active, do not display Ads in RSS feeds.
- Comments do not use Photon for Facebook and Twitter avatars and now avoid non-secure warnings when submitting comments on a HTTP site in Safari.
- Contact form emails are now sent in a way that ensures they are correctly rendered as HTML.
- Properly print the full list of modules when using the sync command in Jetpack's Command Line Interface (CLI).
- Avoid errors when reordering a lot of Restaurant menu items at once.
- Add a mechanism to detect broken connection states and resolve them.
- Autosaves can now be restored as Markdown.
- Photon no longer conflicts with Facebook's CDN, local images, and plugins that customize reponsive images.
- Avoid potential PHP notice in Publicize.
- Fix bad jQuery selector in Presentations shortcode.
- Avoid fatal errors for Social Links on sites running PHP 7.1.
- Properly escape button attribute in spellchecker.
- Avoid PHP notices for stats on some sites when user roles are not attributed properly.
- No longer attempt to sync options that do not exist and avoid fatal errors when de/activating plugins.
- Avoid errors when Social Menu functions have already been defined in the theme or in another plugin.
- VideoPress media items now always return their unique ID, and do not trigger any PHP notice.
- Fix style of the EU Cookie Law Widget on themes with specific positioning.
- Use correct time constant to define an hour in Upcoming Events Widget.
- Avoid HTML encoding issues in sitemaps.

## [4.9] - 2017-05-02
### Major Enhancements
- New "EU Cookie Law Banner", Flickr, and "Internet Defense League" widgets.

### Slightly Less Exciting Enhancements
- Success notices are automatically dismissed after a short period.
- Removed unused code from "My Jetpack" interface and deprecated an XML-RPC method.
- Contact Form now adds display names to email addresses in the `To` header.
- Added an updated multiple unit tests increasing code coverage.
- Development mode now also shows module list.
- Updated the list of locales available in Jetpack.
- Plugin auto-updates only triggered from WordPress.com and now trigger WordPress' maintenance mode.

### Performance Improvements
- Record comment content modifications and moderation events to make sure comments are always up to date on WordPress.com.
- Sync post deletions, changes to sidebar, user events (addition, removal, and update) and theme installation.
- We now distinguish between a new and an updated attachment.
- Sync plugin and theme names when a related event is triggered including theme updates.

### Compatibility Improvements
- Protect avoid conflicts with other plugins hooking into the log in form.
- Contact Form not auto-activated when Ninja Forms is active.
- WordPess.com REST API now allows `HTTP PUT` requests.

### Bug Fixes
- Fixed wording in Post By Email button when no email address has been generated.
- Fixed a notice in the subscription widget in PHP 7.1
- Properly display VaultPress notices in the Jetpack dashboard.
- VideoPress now included in search results for "video" and fixed positioning of search icon on mobile screens.
- Protect supports IPv6 addresses properly.
- Dashboard avoids API requests being cached on some hosts and avoids errors when Spellchecker is inactive.
- Contact Form message content type is now set properly to restore compatibility with email plugins.
- Ads not displayed in the portfolio projects custom content type.
- Display all sites available in a network, even on large multisite installations.
- Featured Image is always used in tweets posted via Publicize.
- Avoid fatal errors when the exclusion parameter in Related Posts is not a string.
- Allow the removal of all custom title settings in the SEO feature.
- Make sure images are not distorted when Tiled Galleries uses Photon.
- Avoid PHP warnings and errors in the Stats dashboard on Multisite.
- Avoid errors when the Jetpack plugin is deleted.

## [4.8.2] - 2017-04-07
### Bug Fixes
- Fixed a bug that prevented activating/deactivating of some features in PHP versions below 5.4.
- Removed an unused function that was also incompatible with PHP versions below 5.4.
- Fixed a bug that was causing a blank Jetpack admin area.

## [4.8.1] - 2017-04-05
### Bug Fixes
- An incompatibility with PHP versions lower than 5.4 was introduced in the last release, causing a fatal error and we've immediately fixed this.
- Sitemaps: Some plugins were relying on a function that was removed in the last release, which has been fixed.
- General: Clicking on the info icon in the settings area will no longer jump to the top of the page.
- General: The Anti-spam card will always display the correct status in the Jetpack dashboard.

## [4.8] - 2017-04-04
### Major Enhancements
- Easier to navigate Jetpack's feature settings in your dashboard and WordPress.com.
- New WordPress.com Toolbar provides quick access to site management, stats, and other services.
- New MailChimp Subscribe Popup widget.
- Sitemaps are faster and now support sites with a very large amount of posts.
- Contact Form now has a plain-text alternative and better avoids spam filters.
- Debug form includes extra information to better prioritize your support requests.
- Photon can now be used within the dashboard, and supports bbPress topics and replies.

### Slightly Less Exciting Enhancements
- Improved previously confusing wording in Stats dashboard, and Featured Content options.
- You can now embed Apple Keynotes straight from icloud.com in your posts and pages.
- Changed Infinite Scroll button text on taxonomy page and added a new filter to short-circuit the `is_last_batch()` method.
- Open Graph now uses transients to save image IDs.
- You can now use full URLs in the Social Media Icons widget.
- Milestone widget now allows custom links to open in a new window.
- VideoPress videos can be used as headers in themes that support it, like Twenty Seventeen.
- Extracted the timezone offset method from the Upcoming Events widget so it can be used by other features.

### Performance Improvements
- Database load is reduced during updates on large sites with multiple servers by retaining hashes for current and current-1 versions.
- Disk storage is reduced on large multisite networks by storing the `jetpack_file_data` option in the `wp_sitemeta` table.
- Jetpack plan data now uses the WordPress.com REST API.
- Slovakian language files now rely on WordPress.org's language packs.

### Accessibility Improvements
- Improved post details clipping for better screen reader support.
- Updated custom language packs for multiple languages.

### Security Improvements
- We now avoid path disclosure via cookies in PHP error messages.

### Compatibility Improvements
- Removed deprecated functions `get_theme` and `get_current_theme`.
- Publicize now works with third-party plugins like WP Recipe Maker.
- Open Graph Meta Tags are now enabled when you use the "Head, Footer and Post Injections" plugin.
- Better support for WooCommerce data sync and backup.
- We now also sync the `sync_via_cron` setting, the user's chosen language, and WP Super Cache's globals and constants.
- We no longer sync post types from the WordPress Automatic Plugin and RSS AutoPilot to avoid synchronization issues.
- Sync settings can now be edited from the WordPress.com REST API to better troubleshoot sync issues.

### Bug Fixes
- Gravatar is always displayed in Settings.
- Submenu items always use relative links.
- Contact Form avoids PHP notices when using the form in a Text widget.
- Content Options now correctly displays single characters word count on sites with multibyte languages.
- Administrator area translations fixed for several languages.
- Added proper support for Formal/Informal translation versions for languages that support them.
- Site Icons are always used as fallback Open Graph Image tags.
- Protect removes port number when server returns a port alongside a stored IP address.
- Filters ensure that more than 1,024 posts can be excluded from Related Posts.
- When the email is already subscribed we now show the correct notification in the subscription form.
- When using the Email sharing button, we now avoid syntax errors due to unexpected characters in the from name.
- Remove deprecated `jetpack_publicize_post` action.
- VideoPress now avoids PHP Notices when fetching video information.
- Instagram base URL now uses `www` in the Social Media Icons widget.
- All values entered in Facebook Page Plugin widget settings are now escaped.
- Widget Visibility now avoids memory issues on sites with a lot of registered users.

## [4.7.1] - 2017-03-14
### Bug Fixes
- Carousel: avoid javascript errors that may cause issues with Slideshows or Tiled Galleries.
- Markdown: always enable Markdown for posts whenever the module is active.
- Sharing: make sure that sharing buttons open in a small pop-up instead of a separate window.
- SSO: Avoid token or nonce errors when trying to log in to your site via the Secure Sign On option.
- VideoPress: add in the ability to get video thumbnails from the WordPress.com REST API.
- Widgets: improve rendering of the Image Widget via Photon.
- Widget Visibility: avoid empty widget visibility rules after updating to Jetpack 4.7.
- Widget Visibility: restore the option to make widgets appear on archive pages of different Custom Post Types.
- Widget Visibility: migrate widget visibility settings to the new major Page rule for Custom Post Types.
- Widget Visibility: add missing CSS for widget visibility settings on sites using an RTL language.

## [4.7] - 2017-03-07
### Enhancements
- Quickly jump to post specific stats on WordPress.com with a new link.
- We've added more information to our debug tools to improve your support experience.
- New HTML5 versions of our house ads are out.
- Display custom copyright EXIF information in the Carousel with this new filter.
- We've highlighted the ability to export Contact Form feedback as it was being overlooked.
- If you have images on WordPress.com we're going to skip using Photon when the images include resize parameters.
- It is now possible to use the Sharing filter to customize the emails sent from the Email Sharing button.
- We've updated the library powering the Print link in the Recipe shortcode.
- Customize the speed and display of your slideshows with new Slideshow shortcode filters.
- The Twitch.tv shortcode now uses Twitch's new embedded player.
- Social Menus now come with the option to use SVG icons.
- Customize the content of the Display Posts Widget with a new filter.
- We've added a new email field to the Contact Info Widget.
- The Image and the Text widgets now use Photon if it is enabled.
- The WordPress.com REST API got several updates including using `register_rest_route()` consistently for registering, new date and time format settings, a filter for theme info results, new links and endpoints, and more.
- We cleaned up the Google+ Shortcode JS library and added a way to filter the SlideShare shortcode.

### Performance Improvements
- Experience better performance with single page load caching of the media summary.
- We made some improvements to avoid slow queries on sites with thousands of images.
- The Top Posts widget now utilizes an endpoint from the WP.com REST API improving performance.
- Improve development mode performance by only calling `site_url()` once.
- We rewrote the way major/minor rules lists are generated to save bandwidth, and memory for sites using Widget Visibility.
- We've removed sync options that weren't needed to save memory during the sync process.

### Accessibility
- We've improved the highlight of the stats range for a better visual experience and to make it consistent with other areas of the dashboard.
- Added a missing label to one of the fields in the Email sharing dialog.
- We've enabled keyboard focus styling in the new admin interface.
- Increased padding to sharing buttons on mobile to avoid usability issues.
- We've replaced Widget Visibility text labels with icons to improve usability on smaller devices.

### Slightly Less Exciting Enhancements
- We've added a filter to allow you to remove the Comment Form title.
- The Development Mode notice got an update to include all possible options to activate Development mode.
- Jetpack registration function got an update and cleanup.
- A notice displayed to WooCommerce store owners now detects when WooCommerce Services is installed, but not active.
- We've removed the Holiday Snow settings until you need them.
- Improved Infinite Scroll settings to reduce confusion.
- The HTML classes `infinite-scroll` and `neverending` are now applied using JS instead of PHP.
- We've updated the support link appearing when you're locked out of your site.
- New Unit Tests were added to make sure Publicize doesn't break when making changes to the Publicize process.
- We've added a sync filter to allow customizing timeout.
- The Top Posts widget now supports non-square image sizes.
- Added the Video GUID to the media API endpoint.

### Improved Compatibility
- Fixed some W3C validation errors in Comments.
- Infinite Scroll now works beautifully with the Twenty Seventeen Theme.
- Translate new terms easier with an improvement to the translator comments.
- We switched to use Core functions to retrieve the list of sites in a multisite network for more accurate results.
- We added Product visibility to post meta whitelist, for better control of products displayed in Related Posts.
- We no longer sync specific post meta data added by Postman or WP RSS Multi Importer to avoid performance issues during the sync process.
- We're now avoiding conflicts with plugins adding the core Video upload library to the post editor.
- Removed deprecated compatibility code for older versions of WordPress.
- We had some Shortcode conflicts with WordPress Post embeds, but that's been fixed.

### Bug Fixes
- The Carousel `jp_carousel_load_for_images_linked_to_file` filter wasn't working well with Photon, this has been fixed.
- Carousel is now working well when loaded from infinite scroll.
- We removed double slashes from file paths in the Contact Form to avoid errors in specific server environments.
- Fixed a problem where CSS was being stripped when migrating from Jetpack's Custom CSS to Core's CSS editor.
- Our Debug Tool is now reporting the correct URL when WordPress lives in a subdirectory.
- Found and fixed a PHP error when uninstalling Jetpack.
- Infinite Scroll is no longer buggy when displaying the last page, and is more compatible with certain themes that were returning posts when there were none left to show.
- We're now skipping Photon for .ashx files.
- The Twitter character counter in Publicize got a fix to display info correctly.
- Related Posts are now displaying correctly for everyone, and we brought back the `jetpack_sharing_headline_html` filter.
- We've improved Sharing to render custom sharing services correctly, include Open Graph Meta Tags, and avoid JavaScript errors when jQuery is enqueued in the footer.
- Synchronization scheduling issues have been resolved.
- We're now trimming spaces in URLs for Image and Display Posts Widgets.
- Widget Visibility wasn't playing nice on taxonomy pages, this is no longer the case.
- The WordPress.com REST API received a couple of fixes to remove PHP errors when editing via the WordPress.com interface, authentication errors when using third-party apps, and permission errors when trying to preview edited posts in the WordPress.com editor.

## [4.6] - 2017-02-07
### New Features and Improvements
- Enable Google Analytics without touching a line of code with this new Jetpack feature.

### Performance Improvements
- We've updated all outbound links to use HTTPS to improve performance and security.
- Photon now leverages a new WordPress core function to improve performance a bit.

### Enhancements
- Keep an eye out for a note from WooCommerce on how your e-commerce store may benefit from our new USPS and CanadaPost shipping functionality.
- We've added an error message if Publicize isn't functioning as it should be.
- The Twitter Widget timeline now displays the tweet limit count as 20, prior to this it appeared to have no limit.

### Slightly Less Exciting Enhancements
- In an effort to help us better understand features that are being used, Twitter's timeline widget and Twitter's shortcodes now pass Jetpack's partner ID.
- We've added new API endpoints allowing us to enable translation auto-updates and pull post rows and metadata for backups.
- We're now retrieving all feature settings in the readable `/settings` endpoint.

### Improved Compatibility
- We've eliminated some notices and warnings when using Jetpack on a server running PHP 7.1 or on servers where `print_r()` is disabled.
- Photon now avoids PHP notices when your site is using plugins that do srcset CDN replacement.
- When the sharing options appear to be incorrect due to site configuration issues we force it to retrieve the right options avoiding potential fatal errors.
- We've added some shortcode CSS and widget class names prefixes to avoid conflicts with other plugins.

### Bug Fixes
- Some sites were using illegal multibyte characters and failing to sync posts, this has been fixed.
- IE11 was giving our admin layout a bit of a problem but we rectified that.
- There were some PHP notices popping up when a site has no posts so we got rid of them.
- The new Jetpack Ads feature will auto disable itself if your Jetpack plan doesn't support the feature.
- We fixed a few PHP notices and warnings related to the Custom CSS feature.
- The connection banner's "dismiss" icon was giving us a little trouble, but we got it fixed right up.
- The Likes feature was showing a PHP notice when there was no $post object, this has been fixed.
- We've brought back the Twitter Widget "noscrollbar" option.
- We're now forcing only Photon URLs to HTTPS as your custom CDN URLs may use a different protocol.
- If a Publicize connection is not shared with all users on the site, do not trigger Publicize for the other users.
- Publicize was having trouble working with scheduled posts, this should be fixed now.
- SSO may not have been displaying the login form when using JSON API authorization. Sorry about that, we've fixed it.
- We've eliminated some PHP notices that were showing with some Shortcodes.
- There was a Top Posts Widget image size issue when using list layouts, but is no longer causing issues.
- We fixed some notices and warnings when updating data from the WordPress.com central interface.

## [4.5] - 2017-01-17

This release introduces a brand-new module, Jetpack Ads, a brand-new VideoPress feature, and a lot of new shortcodes and widgets.

### Exciting New Features and Improvements
- Generate revenue from your site with an all-new WordAds feature, which when enabled displays high-quality ads for your visitors.
- Today we are proud to release a fully redesigned VideoPress interface for easy uploading, management, and add-free playback of your fantastic videos now fully integrated with your Jetpack Premium or Professional plans.
- Spice up your sidebar with new widgets that display blog stats, author info, "Follow my blog" buttons, and even an event countdown.
- Embed your amazing 360° photos with the VR shortcode
- Link your visitors to your Tumblr or Twitch pages using the new icons in the Social Media Icons Widget.

### Enhancements
- Use the beautiful Jetpack carousel feature to display single images.
- Turn on and update Related Posts right from the Customizer.
- Customize the output of the Related Posts headline using a new filter.

### Performance and Security Improvements
- Your Custom CSS will now be served in a separate stylesheet when it is more than 2,000 characters.
- Your Stats queries are now always being made over HTTPS.
- Holiday Snow files now load in the footer, but rest assured the snow still falls from above.
- We have improved Jetpack's synchronization process to support more plugins and use less resources.
- The jQuery Cycle script used by slideshow galleries is now minified, resulting in faster loading times.

### Slightly Less Exciting Enhancements
- The JSON API now allows updating translations and alternative theme installation methods.
- Public Custom Post Types are now automatically available via the WordPress.com REST API.
- We've added a token-based authentication mechanism to the REST API in order for the site to be able to receive authenticated requests from WordPress.com.
- Use `sync` commands in Jetpack's WP CLI.
- You can now set the value for options directly in the Contact Form shortcode.
- Updated some verbiage around IP Whitelisting on the Protect settings screen.
- Custom sharing buttons got some new variables.
- RIP blip.tv — we've removed your shortcode.
- Improved Image and Display Posts Widget settings to provide more explanation and better error messages.
- We've added a few new Content Options to the Customizer for supported themes.
- Improved the Facebook Widget to avoid confusion when editing width and height settings.
- Added and improved a few shortcodes.

### Improved Compatibility
- If your server is misconfigured and we can't get an IP address we're going to deactivate Protect and send you a notice so you're in the loop.
- The WPML compatibility file wasn't loading at the right time, but we've fixed that.
- We've improved compatibility with tools like Cavalcade to avoid stuck Cron jobs.
- Some selected WooCommerce data (order items and order item meta) are now syncing to WordPress.com.

### Bug Fixes
- You'll notice numerous design improvements to the Jetpack UI.
- Accessibility is important to us so we've made some improvements there.
- Missing attachments in the Carousel were causing an infinite loop, but we've corrected that.
- Eliminated a PHP Notice when running the CLI `wp jetpack` command.
- PHP warnings in the Restaurant Menu Post type have seen their last day with us.
- Fixed a bug that displayed the wrong connected user for up to 24 hours after they disconnected.
- Removed a deprecated function to prevent notices when using Infinite Scroll in the Customizer.
- Long titles in Jetpack widgets weren't looking so great, so we cleaned them up.
- Before now you weren't able to create a child category from WordPress.com. Now you can!
- Rogue colons were showing up in the related posts area on sites with the Twenty Fourteen and Twenty Sixteen themes.
- Fixed a ReCaptcha error on the Email sharing button.
- Confirmed Instagram embeds actually load when using Infinite Scroll.
- Site Icons now display on the WordPress.com site management interface.
- Set a default time limit of 30 seconds when sending sync requests via Cron.
- Synchronized supported shortcodes on a site.
- Fixed an issue where empty categories weren't showing with the Widget Visibility feature dropdown.
- Fixed various little bugs when working with multiple widgets in the Customizer and in the Widgets admin screen.
- Added a Translate Widget default title in case you haven't defined one.
- The Top Posts Widget now avoids layout issues when using the Grid layout while displaying a post without an image.

## [4.4.2] - 2016-12-06

This release improves Jetpack compatibility with WordPress 4.7.

### Compatibility changes
- Custom CSS: Made the Custom CSS feature of Jetpack compatible with the CSS Customizer editor in WordPress 4.7.
- Sync: improved compatibility with the wp-missed-schedule plugin.

### Bug fixes
- Featured Content: made sure there is no infinite loop when removing the featured tag from the tag list.
- Admin: made sure help tabs are not being hidden.
- Admin: made At a Glance page work nicely when there is no backup data yet.
- Sync: now making sure that needed classes are loaded, preventing errors.
- Sync: cleared out unneeded scheduled jobs.

## [4.4.1] - 2016-11-22
### Bug Fixes
- Fixed an issue where some users with slower servers would get an error on
  the Jetpack dashboard when `WP_DEBUG` was enabled.
- Fixed an issue where users on a Jetpack Professional plan who were paying
  monthly (as opposed to annually) wouldn’t be able to enable SEO Tools.

## [4.4] - 2016-11-21
### Enhancements
- Additional unit tests have been added to improve Jetpack's development process and stability.
- Custom post types have been added to the WP REST API output.
- Many of the screenshots throughout the plugin have been replaced by SVGs in order to make Jetpack smaller.
- New endpoints have been added to allow the installation of plugin and theme zip files via the API.
- Twelve new filters to make Jetpack more extensible! See: http://wp.me/p5U9nj-2Ow.
- New widget: "Google Translate" to allow users to translate your site into their own language.
- New widget: "My Community" where you can see who recently interacted with your site.
- One of the biggest issues facing Jetpack users for years now has been difficulties in moving sites from one domain name to another. This update makes strides towards improving that process.
- Photon now uses HTTPS by default. Secure all the things!
- There are now helpful hints throughout the admin interface to make Jetpack easier to use.
- We now allow you to embed pins, boards and profiles from Pinterest.
- We've added a new feature: SEO Tools, available to Jetpack Professional subscribers. You can read more about our plans here: https://jetpack.com/features/
- We've made numerous improvements to the data sync process.

### Bug Fixes
- Fixed link to Akismet settings.
- Improved compatibility between Infinite Scroll and WPML.
- Move email notification settings back with the other email settings in the Discussion Settings.
- Various minor performance/compatibility fixes.

## 4.3.2 - 2016-10-13
### Enhancements
- Unsaved changes were getting lost when users were navigating away from settings so we put in a confirmation message to prevent this from happening.
- We've stopped counting carousel views in stats by default, you can use the `jetpack_enable_carousel_stats` filter to enable counting them again.
- Stats are now responding faster.
- There were several improvements and repairs made to sync including additional endpoints, performance enhancements, whitelisted data, better decision making around when to sync information, and more.
- Markdown now has a CSS class on footnotes.

### Improved Compatibility
- We've improved compatibility with Kinsta by automatically turning on Staging Mode for Jetpack when in a staging environment.

### Bug Fixes
- Several fixes have been made to sync to repair issues with Publicize, Notifications, and Subscriptions.
- We removed PHP warnings by checking to make sure json language files like jetpack-en_US.json are readable before we load them.
- We found an unused option in Gravatar Hovercard settings and removed it.
- The correct support link is now being used to make it easier for you to connect with the Jetpack team if you need us.
- The permissions check for plugin information retrieval was fixed as well.
- Some plugins were adding content on outbound http requests causing an infinite loop we fixed this right up.
- We removed some warnings that were occurring when translations didn't exist by adding a fallback.
- We've added Moroccan Arabic translations, and switched to language packs for Croatian, Spanish (Chile) and Greek.
- Sync was running into issues so we've limited dequeue time to 1/3 of PHP's max execution time, which has unclogged the problem.
- We're now sending full and incremental queues separately so that a failure in one doesn't block the other.
- There was a JavaScript enqueuing error with our Sharing feature that has been repaired.
- The Top Posts widget now includes the ability to list attachment (media) pages.
- We weren't building CPT links correctly resulting in bad navigation, which is now fixed.
- We removed the form legend for default Tiled Gallery settings as it doesn't relate.
- With shortcodes we now return early from processing them if no string is passed, as they are required.

## 4.3.1 - 2016-09-08
### Support Enhancements
- We're now syncing data about hosts so that we can provide better support
  when needed.
- Minor update to inline docs to match version numbers.

### Bug Fixes
- Admin Page: fix error when Admin Page resources could not be fetched with
  `wp_remote_get` due to unique host configurations.
- Admin Page: fix error when Post By Email could not be enabled when the
  browser's dev console was enabled.
- Admin Page: make sure all translated strings are encoded properly.
- Admin Page: only use POST requests for updating the state of Jetpack, to
  avoid issues on servers not allowing PUT requests.
- Admin Page: search icon no longer overlaps the global notices.
- Admin Page: make sure that non-admins can also modify Spellchecking
  settings.
- Admin Page: check that a json language file like jetpack-en_US.json is
  readable before loading its contents and thus avoid a PHP warning.
- General: Improve random number generation for compatibility with more hosts.
- General: Add deprecated PHP file (class.jetpack-landing-page.php) back as an
  empty file, to avoid generating fatal errors on sites with aggressive caching.
- General: Ensure concatenated CSS is generated for RTL languages.
- Security: Ensure that all options are included on the security tab.
- Stats: fix display for sites with pretty permalinks disabled.
- Subscriptions: ensure that no email is sent when updating a published post.
- Sync: To improve performance, add snapTW to the list of post meta data that
  won't be synchronized for each post.
- Sync: do not schedule a full sync after each import.
- Verification Tools: in the Settings card, use appropriate link for each
  service.

## 4.3 - 2016-09-06
### Exciting Performance and UI Improvements
- We have launched the all new React powered interface, a year in the making,
  designed to give you better control of your favorite Jetpack features.

## 4.2.2 - 2016-08-19
### Bug Fixes
- We fixed the code which displays the Facebook share count to accomodate
  Facebook's new data structure.
- We fixed an issue which caused PHP notices to get logged for users of the
  Twenty Fourteen theme.
- We fixed an issue with the Minileven mobile theme which was preventing it
  from loading.
- Improved Sync performance.
- Increase security by sanitizing a URL used in the SSO process.

## 4.2.1 - 2016-08-17
### Bug Fixes
- We fixed a conflict between Jetpack and W3 Total Cache.
- We fixed some issues with Publicize and Custom Post Types.
- Very large Multisite networks with lots of users can now be synchronized
  with WordPress.com.
- We improved the synchronization process between your site and WordPress.com.

## 4.2 - 2016-08-10
### Performance Enhancements
- We’ve improved Jetpack’s performance by making calls to the database more
  efficient; essentially, Jetpack is doing less on each page load, making things
  faster. #4281, #4316
- We’ve ensured that every feature uses information that is up to date by
  completely refactoring the way information was synchronized between your site
  and WordPress.com.
- We've improved the way Jetpack queries for information about features, which
  results in less overall queries.

### Exciting Feature and UI Improvements
- We now track your visitor views of Carousel images in stats.
- You can now customize advanced typographic settings like ligatures in the
  Custom CSS editor with new support for the `font-feature-settings` property.
- We’ve improved the experience when you don’t actually have enough posts to
  Infinitely Scroll.
- Our Contact Info Widget allows you to enter a Google Maps API Key which is
  now required by Google if you want to display a map.

### Security
- We’re continuing our efforts to harden Jetpack security, by implementing the
  `hash_equals()` function to avoid timing attacks when comparing strings. We
  also improved security on CSVs exported from your contact form.

### Slightly Less Exciting Feature Improvements
- The Cartodb shortcode has been changed to match the new product name, Carto.
- The YouTube shortcode now uses the content width defined by the theme when
  available, even if an embed size was defined in an old version of WordPress.
- Breadcrumbs now support hierarchical post types and taxonomies.
- We’ve added the Portfolio Post Type to the WordPress.com REST API whitelist.
- There are a few new parameters for the Dailymotion shortcode.

### Improved Compatibility
- We now work well with WP Stagecoach staging sites, so you should not see any
  future impact on production sites.
- We had some PHP notices popping up in the WooCommerce plugin wizard screen,
  these are gone.

### Bug Fixes
- We stopped loading compatibility stylesheets on the default theme's singular
  views for Infinite Scroll.
- Debug tests forwarded through the contact form in the Jetpack Debug menu are
  now successfully sent to the support team.
- We’ve removed the PHP notices you might have seen when moderating comments.
- There are no longer PHP notices cropping up when publishing via Cron.
- We’ve fixed the official Sharing buttons so they now line up just right.
- The PHP warnings of Sitemaps stylesheets have been eliminated.
- We’ve done away with the warnings that appeared when Tonesque processes a
  file which claims to be one filetype, but is actually another.
- We’ve exterminated PHP notices that appeared when using Random Redirect, as
  well as when the author wasn't set.

## 4.1.1 - 2016-07-07
### Bug Fixes
- SSO: Use high-resolution Gravatar images on the log-in form on Retina
  devices.
- Publicize: improve reliability of Publicize when publishing new posts.

## [4.1] - 2016-07-06
### Performance Enhancements
- Carousel no longer loads full-size images in the previous and next previews,
  increasing the speed and performance of slideshows.
- We’ve improved Jetpack’s performance by making calls to the database more
  efficient; essentially, Jetpack is doing less on each page load, making things
  faster.
- We’ve improved Photon dev mode, eliminating unnecessary attempts to sync
  images.

### Exciting Feature and UI Improvements
- A new look: SSO, redesigned and refactored, provides a new and improved
  experience.
- Tracking made simple: quickly view the number of unread feedback submissions
  in your sidebar.
- Getting support just got easier! Access improved self-help tools in the
  Jetpack Debug menu.
- Greater control over Infinite Scroll: pause and resume Infinite Scroll with
  two new JavaScript methods.
- Improved Sharing: we’ve swapped image icons for icon fonts and added
  Telegram and WhatsApp buttons.
- Untappd shortcode: now you can sip and share your favorite craft brews.
  Cheers!
- Recipes, revamped: we’ve added new recipe shortcodes and options to create
  more detailed recipes.
- Improved Gallery Widgets now use Photon to resize and serve images.

### Security
- We’re continuing our efforts to harden Jetpack security by implementing the
  `hash_equals()` function in an effort to avoid timing attacks when comparing
  strings.
- We’ve made it easier to use SSL connections on ports `80` and `443`,
  improving our ability to communicate with an increased number of secure
  websites.
- You will now receive a warning for any failed attempts when connecting your
  website via SSL.

### Slightly Less Exciting Feature Improvements
- Updated the Infinite Scroll settings verbiage, which was a bit confusing.
- Removed Jetpack Audio Shortcode, which is no longer in use.
- Redesigned Jetpack banner notices to match core notification styles.
- Added an icon on a connected Jetpack user’s profile page, next to their
  name.
- Added the ability to edit Portfolio custom-post-type options in the
  Customizer.
- Added a new filter called `jetpack_publicize_capability` which allows you to
  override user role restrictions for Publicize.
- Improved the connection process between Jetpack and WordPress.com making it
  easier to start using Manage.
- Updated the Top Posts Widget so you can use and display posts that are older
  than 10 days.
- Updated the Twitter Timeline Widget to support updates made by Twitter.
- Improved the VideoPress Shortcode modal.
- Updated VideoPress, which now defaults to HTML5 videos when the `freedom`
  shortcode parameter is in use.
- Improved how Jetpack syncs by removing mock options.
- Updated the naming convention for feedback posts.
- Updated several JSON API endpoints to match WordPress.com endpoints, added
  support for custom taxonomies, and enabled trash as a valid status for the
  post update endpoint.

### Improved Compatibility
- A community member found and fixed a compatibility issue with our Open Graph
  Meta Tags and Bitly’s older plugin -- we now check to make sure we don’t
  create conflicts.
- We’ve fixed a rare scenario where an error would occur when other plugins or
  sites were using the `JETPACK__GLOTPRESS_LOCALES_PATH` constant.

### Bug Fixes
- Comment avatars are now retrieved in a manner more consistent with the login
  avatar, improving consistency and eliminating the possibility of a future bug.
- We eliminated PHP notices that were appearing when Custom Content Types were
  defined without labels or sections.
- PHP memory limits were reached in rare cases when a website had thousands of
  revisions of their Custom CSS. The issue is fixed -- happy editing!
- jQuery deprecated the `size()` function -- as a result, we’ve stopped using
  it as well.
- A PHP notice popped up when plugins were updated from the WordPress.com
  plugin management interface -- these notices will no longer appear.
- We fixed a bug where Photon wasn’t providing the original size for images
  that were being used outside of the post content.
- We eliminated the PHP notices that displayed when posts with slideshows were
  added to a sitemap.
- We fixed an error that was showing up in Sitemaps when a website permalink
  structure used `index.php`.
- We eliminated JavaScript errors that displayed when tiled galleries were
  viewed.
- We fixed an issue where image dimensions weren’t properly saved when added
  to a new widget.
- Since Google Maps API keys are now required to use maps, we’ve updated the
  Contact Info Widget to allow site owners to set up their keys.
- We fixed a bug where multiple `display` properties weren’t able to be saved
  in Custom CSS.

## [4.0.4] - 2016-06-20
### Security
- Post By Email: Added an additional layer of security to prevent unauthorized
  changes to Post By Email settings.
- Likes: Fixed an XSS vulnerability in the Likes module.
- REST API/Contact Form: We've eliminated unauthenticated access to Feedback
  posts.

### Feature Improvements
- Customizing Protect: We've increased Protect’s response time and added a new
  filter, `jetpack_protect_connect_timeout`, reducing the likelihood of seeing
  the fall back form.
- Connection Process: Your site url and icon are displayed on the Jetpack
  connection screens to help improve communication.
- Jetpack for Multisite: It’s now easier to manage your Jetpack connections on
  the network admin screen.
- Photon Responsive Image Improvements: We’re now auto-generating new scrset
  options, improving how images served from Photon are handled.
- Developing on Kinsta: A new constant has been added to improve developing
  with Jetpack on a staging environment hosted with Kinsta.

### Jetpack UI Improvements
- Better Access to Our Support Team: We wanted to make it easier for you to
  get help so we added a contact form in the admin that links directly to our
  Jetpack Support Team.

### Improved Compatibility
- We’ve stopped adding Open Graph Meta tags if you’re using the SEO Framework
  plugin.
- Having both GlotPress and Jetpack active at the same time was causing
  errors, we’ve eliminated them.

### Bug Fixes
- Fixed the handling of special characters like ampersands in Carousel Titles
  and Descriptions.
- When visitors tried to view a Carousel image with a hash in the URL, a
  JavaScript error would occur; we’ve fixed that.
- Jetpack Comment form fields now use the default language you’ve set for
  WordPress, previously the verbiage was always in English.
- Custom CSS wasn’t handling slashes and quotes properly; we’ve squashed that
  bug.
- There were some rare cases where PHP notices were popping up when a Contact
  Form was submitted. These instances have been identified and eliminated.
- We’ve replaced a bit of code with a Jetpack native function to fix a bug
  that was breaking things during an API request for available updates.
- We accidentally removed the ability for Open Graph to select images from
  slideshows, it’s up and running again.
- There was an issue where Open Graph meta tags weren’t being set when your
  homepage is a “Static Front Page”, it’s working again.
- In rare cases when developers were customizing Photon they were seeing a PHP
  notice when arguments were passed as a string rather than an array. This has
  been fixed.
- We’ve fixed an issue where Protect’s backup math form wasn’t showing on
  custom front end login forms.
- When setting up WooCommerce you might have seen a Related Posts notice which
  didn’t belong. We’ve eliminated them.
- If you’ve been using our sharing tool with unofficial sharing buttons you
  might have noticed your sharing numbers were missing. They’re now back.
- In unique situations where special characters were used in sitemap
  stylesheets an error would occur; that has been remedied.
- We’ve fixed a problem with mismatching HTML tags in our Spelling and Grammar
  feature.
- We’ve ensured that the `jetpack_disable_twitter_cards` filter actually
  removes Twitter cards.
- We’ve fixed some JavaScript errors that would crop up if you were editing a
  custom-post-type post that didn’t support the core media editor — say that 10
  times fast.
- We had some JavaScript errors when you were using the customizer to modify
  widgets. They are no longer with us.

## [4.0.3] - 2016-05-26

- Important security update. Please upgrade immediately.

## 4.0.2 - 2016-04-21
### Bug Fix
- Addresses an issue where Jetpack 4.0 caused a fatal error on sites with
  specific configurations.

## [4.0] - 2016-04-20
### Performance Enhancements
- Protect: the routine that verifies your site is protected from brute-force
  attacks got some love and is more efficient.
- Contact Forms: cleaning the database of spam form submission records is more
  efficient.

### Feature Improvements
- VideoPress: edit your VideoPress shortcode in the editor with a fancy new
  modal options window.
- Custom Content Types are now classier: a new CSS class on Testimonial
  featured images — has-testimonial-thumbnail — allows you to customize Jetpack
  custom post types as you see fit.
- Sharing: social icons are now placed under the "add to cart” singular
  product views in WooCommerce, making it easier for customers to share your
  products on social media.
- Theme Tools: search engines will now have an easier time knowing what page
  they are on, and how that page relates to the other pages in your site
  hierarchy with improved schema.org microdata for breadcrumbs.
- Widget Visibility: now you can select widgets and when to show or hide them
  right from custom post type single and archive views.

### Jetpack UI Improvements
- What’s in it for me? We’ve done a better job explaining the benefits of
  Jetpack and connecting it to WordPress.com.
- Shortcodes: handy links to shortcode documentation convey the types of media
  you can quickly and safely embed.
- Widgets: As of WordPress 4.5, Jetpack widgets now refresh in the customizer
  without making you refresh the entire page. Live previews, yes indeed.

### Bug Fixes
- Comments: we fixed a mistake where a comment subscription checkbox appeared
  on custom post types — despite the fact you couldn’t actually subscribe to
  those types of comments. Our bad.
- Contact Forms: we fixed a bug where the telephone field (which can only be
  added manually) rendered incorrectly — breaking some forms in the process.
- General: we blocked direct access to the Jetpack_IXR_Client class which
  caused fatal PHP errors in some server setups.
- Shortcodes: we removed the frameborder attribute in the YouTube embed code.
  It was deprecated in HTML 5.
- Unminified responsive-videos.min.js in order to address a false positive
  virus alert in ClamAV. Expect it to be re-minified in 4.0.3 once we resolve
  the issue with ClamAV.

## [3.9.6] - 2016-03-31

Bug fix: Shortcodes: fixed incorrect Vimeo embed logic.

## [3.9.5] - 2016-03-31

This release features several WordPress 4.5 compatibility changes that make
several Jetpack features work properly in the Customizer view. Big thanks to
@westonruter for contributing the code!

### Other enhancements and bug fixes
- Contact Form: no longer calling the datepicker method if it's not available.
- SSO: settings checkboxes now honor filters and constants that restrict
  certain sign-in modes.
- Shortcodes: fixed a problem with Gist fetching.
- Shortcodes: fixed invalid HTML5 markup in YouTube embed code.
- Shortcodes: made the Vimeo links work properly in case of multiple mixed
  uses in one post.

## [3.9.4] - 2016-03-10

Bug fix: Shortcodes: Addresses an issue with embedded Vimeo content

## [3.9.3] - 2016-03-09
### Featured
- Site Logo now supports Custom Logo - a theme tool to be introduced in
  WordPress 4.5.

### Enhancements
- Carousel: Made the full size image URL use a Photon URL if enabled.
- Comments: Removed an unnecessary redirect by always connecting via HTTPS.
- General: Added new actions that fire before automatic updates.
- Infinite Scroll: Introduced a later filter for settings.
- Infinite Scroll: Removed code that is now redundant due to WordPress Core.
- Markdown: Removed deprecated markup from the output.
- Publicize: Improved handling of featured images in posts.
- Shortcodes: Added houzz.com support.
- Sitemaps: Added a language attribute to the news sitemap.
- Sitemaps: Improved the image retrieval mechanism for posts.
- Widgets: Added new filters in the Top Posts Widget code.
- Widgets: Cleaned up the CSS for the Subscription widget.

### Bug Fixes
- Comments: No longer reloading the page on clicking the reply button.
- Contact Forms: Fixed a fatal error on missing metadata.
- Contact Forms: Fixed message formatting for plaintext email clients.
- Shortcodes: Fixed dimensions of Vimeo embeds in certain cases.
- Shortcodes: Fixed warnings and allowed shorter style Vimeo embeds.
- Shortcodes: Removed alignment markup from feeds for YouTube embeds.
- Sitemaps: Made URLs display properly according to the permalink structure.
- Stats: Fixed non-XHTML-valid markup.
- Widgets: No longer showing errors when adding new instances of the Display
  Post Widget.

## [3.9.2] - 2016-02-25

Maintenance and Security Release

### Featured
- Beautiful Math: fix XSS vulnerability when parsing LaTeX markup within HTML
  elements.
- Contact Form: do not save private site credentials in post meta. Thanks to
  @visualdatasolutions.

### Enhancements
- Contact Info: Added two hooks for adding arbitrary information to the
  widget.
- Development: Added new possibilities for REST API debugging.
- Embeds: Added Codepen embeds support.
- Embeds: Added Sketchfab embeds support.
- I18n: Added support for translation packages for the Finnish language.
- Markdown: Added a filter to enable skipping processing of developer supplied
  patterns.
- Related Posts: Added a filter to change heading markup.
- Staging: Added a constant to force staging mode.
- Staging: Added a notice to make staging mode more obvious.
- Top Posts Widget: Added a new `[jetpack_top_posts_widget]` shortcode.

### Bug Fixes
- Custom Post Types: Nova: Fixed a JavaScript bug on adding multiple items.
- Embeds: Allowing embeds from Instagram with a www in an URL.
- General: Fixed untranslated module names on the Settings screen.
- General: Improved module descriptions and fixed misleading or broken links
  in descriptions.
- General: No more notices on module deprecation on older installations.
- General: Only showing one prompt to enable Photon when uploading several new
  images.
- Multisite: Fixed a problem with site lists for older WordPress
  installations.
- OpenGraph: Fixed a bug to properly fallback to a WordPress Site Icon image.
- Photon: Improve performance for images over a secure connection.
- Photon: No longer including links from data attributes.
- Publicize: Fixed problems for en_AU and en_CA locales with Facebook.
- Related Posts: Fixed a notice on certain requests.
- Site Logo: It's no longer possible to choose a non-image.
- Widget Visibility: No longer confusing page IDs and titles in certain cases.

## 3.9.1 - 2016-01-21
### Bug Fixes
- General: Addresses a namespacing issue which was causing conflicts on some
  hosting providers.
- Sitemaps: Added MSM-Sitemap to the list of plugins which, if installed, will
  prevent Jetpack Sitemaps from being used

## [3.9] - 2016-01-20
### Featured
- New sharing button: let users share your content using Skype.
- New "Social Menu" theme tool that uses Genericons to display Social Links.
- Sitemap support for better search engine indexing.

### Enhancements
- Contact Form: Added a new filter that allows you to change the "Required"
  text.
- General: Hidden archived sites in multisite site list.
- General: Removed several function calls that would be deprecated in
  WordPress 4.5.
- Infinite Scroll: Added a new filter to check if Infinite Scroll has been
  triggered.
- Likes: Added a conditional to ensure WordPress 4.5 compatibility.
- Photon: Improved compatibility with responsive images feature added in
  WordPress 4.4.
- Photon: Now enabled by default on sites using HTTPS.
- REST API: Extended the ability to manage users from WordPress.com.
- REST API: Increased the performance of the plugin update endpoint.
- Responsive Videos: Centering videos when they are wrapped in a centered
  paragraph.
- Sharing: Added a new filter to customize the default OpenGraph description.
- Shortcodes: Added Wistia oEmbed support.
- Shortcodes: Bandcamp: Added support for new attributes for tracks approved
  by artists.
- Shortcodes: Improved Medium path format recognition.
- Slideshow: Improved compatibility with older IE versions.
- Staging: Improved staging environment detection.
- Widgets: Added "width" option to the Facebook Page widget.
- Widgets: Added size parameters to tags in Top Posts to avoid warnings.
- Widgets: Introduced major performance and stability improvements to the
  Display Posts Widget.
- Widgets: Refactored to remove deprecated code patterns.

### Bug Fixes
- AtD: Fixed replacing emojis with images in the text editor in Chrome.
- AtD: Made pre tags be excluded from spell-checking.
- CPT: Not registering Nova if it is already registered.
- Carousel: Fixed a bug where full size images were not always served by
  Photon.
- Carousel: Reverted a change that broke direct link to carousel image.
- Contact Form: Fixed a CSV export bug with multiple choice questions.
- Contact Form: Fixed notices when creating feedback entries without a contact
  form.
- General: Fixed a scrolling bug on modal window closing.
- Infinite Scroll: Disabled in the Customizer when previewing a non-active
  theme.
- Publicize: Fixed notices appearing with bbPress or BuddyPress installed.
- Publicize: Showing options only to users that can change them.
- Related Posts: Fixed incorrect URLs generated for posts.
- Responsive Videos: Fixed warnings in debug mode.
- Shortcodes: Bandcamp: Fixed a problem with large track IDs.
- Shortcodes: Fixed a problem with dynamic Gist embeds.
- Stats: Fixed dashboard widget resize problem.
- Widgets: Added a fallback to English US when a locale isn't supported by
  Facebook.
- Widgets: Fixed layout for Twenty Sixteen.

## [3.8.2] - 2015-12-17

Jetpack 3.8.2 is here to squash a few annoying bugs.

### Bug Fixes
- Photon: Fixed a bug where some custom thumbnail image sizes weren't being
  sized properly.
- Shortcodes: Fixed an incompatibility with how WordPress renders the YouTube
  shortcode.
- Shortcodes: Tightened up security in the Wufoo shortcode.
- Image Widget: Now shows the caption.
- Fixed typos in inline docs.
- Very minor fixes to: Carousel, Publicize, Google+, and Infinite Scroll.

## [3.8.1] - 2015-12-01

Jetpack 3.8.1 is here and is fully compatible with WordPress 4.4.

### Featured
- Photon + Responsive Images FTW.
- Fully compatible with Twenty Sixteen.
- More accessibility enhancements.
- Dropped some weight by optimizing Jetpack's plugin images.

### Enhancements
- Comments: filter to allow disabling comments per post type.

### Bug Fixes
- Carousel: Stop page from scrolling to top when Carousel is closed.
- Carousel: Browser compatibility fixes with older version of IE.
- Markdown: Fixed a bug that would strip markdown when saving in "Quick Edit"
  mode.
- Single Sign On: Fixed login always redirecting to the admin dashboard.
- Subscriptions: Filter to allow per-post emails fixed for use in themes.

## [3.8.0] - 2015-11-04

We're happy to introduce Jetpack 3.8, which has significant contributions from
the Jetpack community. Read more about it here: http://wp.me/p1moTy-1VN

### Feature enhancements
- New Google+ Badge Widget. Display your profile, page, or community Google+
  badge.
- New twitch.tv shortcode embeds. Display a Twitch.tv stream in your posts.
- Accessibility enhancements.
- A handful of new filters to allow further customization of Jetpack.

### Other enhancements
- Carousel: Added support to retrieve image dimensions from an image url.
- Carousel: Simpler algorithm to detect shutter speeds.
- Contact Form: New "Checkbox with Multiple Items" field available in the
  Contact Form.
- Contact Form: Allow pre-filling form fields with URL parameters.
- Contact Form: Better styling of the emailed form responses.
- Performance: Replaced some custom-built functions with core's native
  functions.
- Related Posts: New filter to add post classes to post's container class.
- Sharing: New filter to choose if sharing meta box should be shown.
- Sharing: New filter to allow sharing button markup to be editable.
- Sharing: New filter to allow you to specify a custom Facebook app ID.
- Social Media Icons Widget: Added option for YouTube username as well as
  Channel ID.
- Social Media Icons Widget: Added Google+ icon.
- Social Media Icons Widget: New filter to allow you to add your own social
  media icons and links.
- Subscriptions: Better errors to your visitors if their subscription sign-up
  fails.
- Subscriptions: Removed "widget" class from Subs shortcode form.

### Bug fixes
- Carousel: Fixed browser back/forward button behavior.
- Contact Form: Allow the email field to be set to empty when building form in
  post editor.
- Facebook Likebox Widget: Fixed an issue where some languages were not
  translating.
- Facebook Likebox Widget: Return a language when none found.
- General: Fixed some minor styling issues in the Jetpack admin areas.
- General: Add missing parameter to the_title filter call.
- General: Prevent scrolling of body when the Jetpack admin modals are opened.
- General: Update doc to reflect that Open Graph filter
  jetpack_enable_opengraph has been deprecated in favor of
  jetpack_enable_open_graph.
- Infinite Scroll: Fixed an error that sometimes occurred that would stop
  posts from loading.
- JSON API: Fixed some undefined notices when publishing a post with the API.
- Open Graph: Fixed bug where facebook description content was sometimes being
  polluted by a filter.
- Sharing: Use full SSL Pinterest url instead of protocol relative.
- Sharing: Fixed plus signs appearing in tweets shared from iOS.
- Shortcodes: Prefer HTTPS for video embeds to avoid mixed content warnings.
- Subscriptions Widget: Fix HTML Validation error.
- Theme Tools: Check oEmbeds for the presence of a video before adding the
  responsive videos filter.
- Tiled Galleries: Add image alt attribute if there is a title set. This was
  breaking some screen reader functionality.

## [3.7.2] - 2015-09-29

- Bug Fix: REST API: Fixed an error when saving drafts and publishing posts

## [3.7.1] - 2015-09-28

- Enhancement: General: Added inline documentation for various filters and
  functions
- Enhancement: General: Added custom capabilities for module management on
  multi-site installs
- Enhancement: General: Cleaned up old changelog entries from readme
- Enhancement: General: Cleaned up unused i18n textdomains
- Enhancement: General: Updated the new settings page to look better in
  various translations
- Enhancement: REST API: Added new endpoints to manage users
- Enhancement: Sharing: Updated the Google logo
- Bug Fix: Carousel: Page scroll no longer disappears after closing the
  carousel
- Bug Fix: Contact Form: Fields are sent and displayed in the correct order
- Bug Fix: Contact Form: No longer showing a notice on AJAX actions in
  feedback lists
- Bug Fix: Contact Form: Made using more than two notification emails possible
- Bug Fix: Contact Form: Mitigate a potential stored XSS vulnerability. Thanks
  to Marc-Alexandre Montpas (Sucuri)
- Bug Fix: General: Mitigate a potential information disclosure. Thanks to
  Jaime Delgado Horna
- Bug Fix: General: Fixed a locale error in the notifications popout
- Bug Fix: General: Fixed a possible fatal error in the client area
- Bug Fix: General: Fixed compatibility issues with certain use cases
- Bug Fix: General: Disabled connection warnings for multisites with domain
  mapping
- Bug Fix: General: Updated translations for correct link display in admin
  notices
- Bug Fix: REST API: Fixed a fatal error in one of the endpoints
- Bug Fix: Sharing: Fixed OpenGraph tags for Instagram embeds
- Bug Fix: Sharing: Fixed compatibility issues with bbPress
- Bug Fix: Widget Visibility: Fixed a fatal error in case of a missing tag

## [3.7.0] - 2015-09-09
### Feature Enhancements
- New admin page interface to easily configure Jetpack
- Added staging site support for testing a connected Jetpack site

### Additional changes
- Enhancement: CLI: Added a possibility to change all options with
  confirmation for some of them
- Enhancement: Gallery: Added filters to allow new gallery types to be
  declared
- Enhancement: General: Added inline documentation for actions, filters, etc.
- Enhancement: General: Changed class variable declarations keyword from var
  to public
- Enhancement: General: Made the Settings page module toggle buttons more
  accessible
- Enhancement: General: The admin bar now loads new notifications popout
- Enhancement: General: Renamed some modules to avoid redundant prefixes
- Enhancement: General: Switched to the WordPress Core's spinner image
- Enhancement: General: Updated the bot list
- Enhancement: Manage: Added the ability to activate a network-wide plugin on
  a single site from WordPress.com
- Enhancement: Photon: Added a way to check image URLs against custom domains
- Enhancement: Photon: Added prompts on the media upload page telling the user
  about Photon
- Enhancement: Publicize: Added width and height values to OpenGraph tags for
  default images
- Enhancement: Related Posts: Added a filter to allow disabling nofollow
- Enhancement: REST API: Added new API endpoints to extend API functionality
- Enhancement: REST API: Added new fields to existing API endpoints
- Enhancement: Sharing: Added a possibility to opt-out of sharing for a single
  post
- Enhancement: Sharing: Added bbPress support
- Enhancement: Sharing: Added more configuration to the Likes modal
- Enhancement: Sharing: Made the reddit button open a new tab
- Enhancement: Sharing: Removed unused files
- Enhancement: Shortcodes: Added auto embed option inside comments
- Enhancement: Shortcodes: Added autohide parameter to the YouTube shortcode
- Enhancement: Subscriptions: added an action that triggers at the end of the
  subscription process
- Enhancement: VideoPress: Videos are now embedded using a new player
- Enhancement: Widget Visibility: Added parent page logic
- Enhancement: Widget Visibility: Added support for split terms
- Enhancement: Widgets: Added actions to the Social Media widget
- Enhancement: Widgets: Switched the Display Posts widget to the new API
  version
- Bug Fix: General: Fixed scrolling to top after modal window closing
- Bug Fix: Infinite Scroll: Added a check for cases when output buffering is
  disabled
- Bug Fix: Infinite Scroll: Added translation to the copyright message
- Bug Fix: Manage: Fixed automatic update synchronization on WordPress
  multisite network admin
- Bug Fix: Manage: Redirects back to WordPress.com are allowed from the
  customizer view
- Bug Fix: Media: Fixed duplicate images bug in the Media Extractor
- Bug Fix: Publicize: Made it possible to remove previously set message
- Bug Fix: Sharing: Added a thumbnail image to OpenGraph tags on pages with
  DailyMotion embeds
- Bug Fix: Sharing: Fixed Twitter Cards tags escaping
- Bug Fix: Sharing: Made OpenGraph tags for title and description use proper
  punctuation
- Bug Fix: Sharing: Made sure Likes can be disabled on the front page
- Bug Fix: Shortcodes: Fixed Facebook embeds by placing the scipt in the
  footer
- Bug Fix: Shortcodes: Fixed PollDaddy shortcode issues over SSL connections
- Bug Fix: Shortcodes: Made responsive video wrappers only wrap video embeds
- Bug Fix: Shortcodes: Made SoundCloud accept percents for dimensions
- Bug Fix: Social Links: Fixed a possible conflict with another class
- Bug Fix: Stats: Made sure the Stats URL is always escaped properly

## 3.6.1 - 2015-07-24

- Enhancement: Fully compatible with upcoming WordPress 4.3
- Enhancement: Site Icon: Start to deprecate Site Icon in favor of Core's
  version (if available)
- Bug Fix: Subscriptions: You can now use more than one Subscription form on a
  single page
- Bug Fix: Quieted PHP notices and warnings with the JSON API, Display Posts
  Widget and Gallery Widget (slideshow mode)
- Bug Fix: Correct permissions check for connection panel
- Hardening: Increase permissions checks

## [3.6] - 2015-07-06
### Feature Enhancements
- CLI: Add a number of Jetpack CLI improvements: see
  http://jetpack.com/support/jetpack-cli
- New Jetpack admin page for connection management
- New Social Media Icons widget
- FB Like Box: A visual refresh of the Facebook likebox widget
- Protect: When your IP is blocked, use a math captcha as a fallback instead
  of a complete block

### Additional changes
- Enhancement: Custom CSS: Add more Flexbox support and other enhancements
- Enhancement: Extra Sidebar Widgets: Top Posts Widget: Choose what Post Types
  to display
- Enhancement: General: Save on some requests! print CSS inline when there
  isn't much of it
- Enhancement: Likes: Likes can now be shown on all post types
- Enhancement: Minileven: Add Featured Image to Gallery Post Format and Pages
- Enhancement: Mobile Theme: Add div wrapping View Mobile Site link to allow
  for easier CSS customizations
- Enhancement: Omnisearch: Link to edit post in titles
- Enhancement: Protect: Learn Trusted Headers locally and cache blocks
  properly
- Enhancement: REST API: Add locale support
- Enhancement: Sharing: Retire StumbleUpon
- Enhancement: Sharing: Upgrade to reCAPTCHA 2.0 for Email Sharing
- Enhancement: Shortcode Embeds: Add Mesh oembed support
- Enhancement: Shortcode Embeds: New Wufoo Shortcode from WordPress.com
- Enhancement: Shortcode Embeds: Mixcloud: handle accented characters in URLs
- Enhancement: Site Logo: Adding itemprops to support logo schema.
- Enhancement: Slideshow Gallery: New parameters _size_ and _autostart_
- Enhancement: Slideshow Gallery: Use more reliable CSS for resizing instead
  of js
- Enhancement: Stats: No longer track stats for preview pages
- Enhancement: Tiled Gallery: Improve the shapes and distributions of shapes
  in the Tiled Gallery, based on observations for its usage.
- Enhancement: Protect: Whitelist for multisite globally and locally
- Enhancement: Sharing: LinkedIn always uses https for share counts. (saved
  extra http request)
- Bug Fix: Carousel: Jetpack Carousel now supports HTML5 gallery
- Bug Fix: Extra Sidebar Widgets: Choose Images button works in accessibility
  mode
- Bug Fix: General: Fix: Cannot remove hooks from filter
  'jetpack_get_available_modules'
- Bug Fix: Infinite Scroll: Check that search terms exist before matching
  against post title. fixes #2075
- Bug Fix: Likes: Never double show on search results
- Bug Fix: Notifications: Notifications didn't load on wp-admin/network pages
- Bug Fix: Sharing: Fix Facebook share button not showing for Australian &
  Canadian locale
- Bug Fix: Shortcode Embed: Slideshare Shortcode now fixed
- Bug Fix: SSO: Hide login no matter what when using the filter to do so
- Bug Fix: Subs Widget: Don't hide email input if submit failed
- Bug Fix: Tiled Gallery: Show columns setting for Thumbnail Grid when Tiled
  Mosaic galleries are the default
- Bug Fix: Twitter Cards: Remove deprecated card types

## 3.5.3 - 2015-05-06

- Security Hardening: Remove Genericons example.html file.

## 3.5.2 - 2015-05-05

- Bug Fix: Sharing: Changes Facebook share count endpoint

## 3.5.1 - 2015-05-05

- Enhancement: Sharing: Changes Facebook share count method per Facebook API
  change
- Enhancement: General: Remove .po files to reduce plugin size
- Bug Fix: General: Remove identity crisis notification
- Bug Fix: Subscriptions: Correct required input validation
- Security hardening

## [3.5] - 2015-04-23

Jetpack 3.5 introduces the ability to manage your site's menus directly from
WordPress.com and several bug fixes and enhancements. This upgrade is
recommended for all users.

- Enhancement: General: Change security reporting to use a transient instead
  of option to reduce backup load
- Enhancement: General: Improve module search
- Enhancement: JSON API: Allow users to manage menus through WordPress.com
- Enhancement: Sharing: Reduce spam through email sharing
- Bug Fix: Custom CSS: Improve recall of CSS revisions
- Bug Fix: Extra Sidebar Widgets: Change class name for Contact Info widget
- Bug Fix: Extra Sidebar Widgets: Fix errors when adding widgets via the
  customizer
- Bug Fix: Extra Sidebar Widgets: Fix PHP notices in RSS widget
- Bug Fix: General: Fix redirect loop on activation
- Bug Fix: General: Styling fixes
- Bug Fix: Protect: Add IP translation fallback when inet_pton is not
  available
- Bug Fix: Protect: Always allow login from local IDs
- Bug Fix: Protect: Sanitize displayed IP after block
- Bug Fix: Publicize: Prevent generating Facebook profile links for app-scoped
  user IDs
- Bug Fix: Subscriptions: Improve error handling
- Bug Fix: Theme Tools: Include breadcrumb code
- Misc: Extra Sidebar Widgets: Remove Readmill Widget

## [3.4.3] - 2015-04-20

- Security hardening.

## [3.4.2] - 2015-04-19

- Bug Fix: Contact info widget namespacing
- Bug Fix: Javascript errors on wp-admin due to stats display code
- Bug Fix: Potential fatal error from improperly called function
- Bug Fix: Potential fatal error when protect servers are unreachable for
  WordPress Multisite

## 3.4.1 - 2015-03-19

- Bug Fix: General: Modules not displaying properly in non-English installs
- Bug Fix: Manage: Some installs showing a transient fatal error
- Bug Fix: Protect: Protect module not auto-activating for users who upgrade
- Bug Fix: Omnisearch: Some installs not properly reporting WP version number,
  causing Omnisearch error
- Bug Fix: Stats: Top posts/pages widget not loading
- Bug Fix: Contact Info Widget: Fix conflict with Avada theme

## [3.4] - 2015-03-18

- Enhancement: Config Settings: provide a notification for users that update
  features settings
- Enhancement: Contact Form: Use the predefined $title variable in the anchor
  tag in grunion contact form button
- Enhancement: Contact Form: Use the predefined $title variable in the anchor
  tag in the button on admin
- Enhancement: Custom Content Type: Add all Custom Post Types to Omnisearch
- Enhancement: Custom Content Type: Add option to add Testimonial Custom
  Content Type in admin
- Enhancement: Custom Content Type: bring consistency between the portfolio
  and testimonial shared codebase
- Enhancement: Custom Content Type: code cleanup
- Enhancement: Custom Content Type: register namespaced 'jetpack_portfolio'
  shortcode/use a prefix for shortcode for Portfolio
- Enhancement: Custom Content Type: set shortcode image size to 'large' and
  add jetpack_portfolio_thumbnail_size filter to allow themes to set their own
  size for Portfolio
- Enhancement: Custom Content Type: testimonial shortcode enhancement
- Enhancement: Extra Sidebar Widgets: Add subscription widget wildcard
- Enhancement: Extra Sidebar Widgets: Likes and Sharing Shortcodes
- Enhancement: Extra Sidebar Widgets: Minor fixes to Facebook widget plugin
  for SSL
- Enhancement: Fix/update jetpack version
- Enhancement: General: Add DNS Prefetching
- Enhancement: General: Add Jetpack admin dashboard widget
- Enhancement: GlotPress: Update GP_Locales and GP_Locale classes
- Enhancement: Improved control over Nova Theme Menu output markup
- Enhancement: Infinite Scroll: Adds a `button` wrapper for the infinity
  handle.
- Enhancement: Infinite Scroll: Check for response.html before using indexOf
- Enhancement: Integrate BruteProtect for protection against Brute Force
  attacks
- Enhancement: JSON API Manage: Added Mock Jetpack Option to Sync options that
  don't have to live in the Database
- Enhancement: JSON API: Add/empty trash days option to sync
- Enhancement: Jump Start: Add "Jump Start" interface for new users
- Enhancement: Manage: Add "modified_before" and "modified_after" parameters
  to /sites/%s/posts/ via JSON API
- Enhancement: Mobile Theme: Add filter for choosing mobile theme menu
- Enhancement: Notifications: Changes to load the new notifications client.
- Enhancement: Protect: Add a filter so that user can add thier own bots
- Enhancement: Protect: Add security reporting
- Enhancement: Protect: Add/whitelist endpoints via JSON API for Jetpack
  Protect
- Enhancement: Publicize: update connection confirmation message
- Enhancement: Sharing: Add custom service name as a class
- Enhancement: Sharing: display name of custom service in link title
- Enhancement: Sharing: Remove default post types for showing share links
- Enhancement: Sharing: use Jetpack version number when enqueing sharing.js
- Enhancement: Shortcodes Team Partnerships: Backport fixes from SoundCloud
  2.3.1 through 3.0.2
- Enhancement: Shortlinks: use HTTPS when possible
- Enhancement: Stats: Make loading of stats async
- Enhancement: Subscriptions: Added settings field for comment sub text
- Enhancement: Subscriptions: Hide Form After Submit
- Enhancement: Subscriptions: remove label from widget title
- Enhancement: Subscriptions: Update subscriptions.php
- Bug Fix: Contact form: Increase CSS specificity for Contact Forms in widgets
- Bug Fix: Custom Content Type: Testimonial Custom Content Type: use core
  `WP_Customize_Image_Control` instead of custom...
- Bug Fix: Extra Sidebar Widgets: add missing & to if statement for widget
  visibility
- Bug Fix: Extra Sidebar Widgets: Don't require height/width values in the
  Twitter Timeline widget
- Bug Fix: Extra Sidebar Widgets: Upload images from the customizer/Extra
  Sidebar Widgets Tiled Galleries for Gallery Widget
- Bug Fix: General: Fix bug that was preventing modules from displaying
  properly
- Bug Fix: Manage: When calling /sites/%s/posts/ include all attachments not
  just the first five via JSON API
- Bug Fix: Mobile Theme: Minileven; Start after DOM ready
- Bug Fix: Sharing: Open sharing in same window
- Bug Fix: Stats language
- Bug Fix: Subscritpions: fix invalid field when no email address

## 3.3.2 - 2015-02-19

- Enhancement: Updated translation files.
- Enhancement: Heartbeat: Correctly stat new datasets.
- Bug Fix: Widget Visibility: Correct some caching of visibility results that
  may get evaluated too soon.
- Bug Fix: Contact Form: Hardening.
- Bug Fix: Photon: Make sure our gallery filter can parse array inputs as well
  as the default html.

## 3.3.1 - 2015-02-11

- Bug Fix: JSON API: Minor versioning data.
- Bug Fix: Markdown: Re-run KSES after processing to account for syntax
  changes.
- Bug Fix: Media Extractor: Don't call a gallery a gallery if it hasn't got
  any pictures!
- Bug Fix: Module Management: Handle a core api change for folks running
  trunk.
- Bug Fix: Related Posts: CSS -- better clear rows.
- Bug Fix: Sharing: Including sharing account on Pinterest unofficial buttons
  as well.
- Bug Fix: Sharing: Properly version external assets by Jetpack release
  version.
- Bug Fix: Shortcodes: Soundcloud: Backport API compatibility fixes.
- Bug Fix: Shortcodes: Flickr: Tidy up our regex url pattern matching.
- Bug Fix: Subscriptions: Don't add 'Email Address' as the value -- we have
  placeholders!
- Bug Fix: Widgets: Gallery Widget: Allow folks to upload images from the
  widget area in the customizer.

## [3.3] - 2014-12-15

- Enhancement: Adds responsive video support to BuddyPress.
- Enhancement: Custom Content Types: Added 'order' and 'orderby' options to
  portfolio shortcode.
- Enhancement: Display notice when Jetpack Development Mode is on.
- Enhancement: General: Update compatibility with Twenty Fifteen.
- Enhancement: Image URL can now be overwritten with the
  `jetpack_images_fit_image_url_override` filter after dimensions are set by
  Photon.
- Enhancement: JSON API: Add Endpoint for trigger Plugin Autoupdates.
- Enhancement: JSON API: General Improvements. Documentation on
  http://developer.wordpress.com/
- Enhancement: Likes: Updated the code to accept arbitrary CPTs.
- Enhancement: Related Posts: Allow filter by `post_format`.
- Enhancement: Sharing: add new `jetpack_sharing_counts` filter for option to
  turn off sharing counts.
- Enhancement: Sharing: Use the Site Logo Theme Tool and the Site Icon as
  fallbacks for image tags.
- Enhancement: Shortcodes: Made the code more readable by using output buffers
  instead of string concatenation.
- Enhancement: Site Logo: Add alias functions to provide backward
  compatibility for themes expecting the old function calls.
- Enhancement: Slideshow: Add title and alt text to images.
- Enhancement: Subscription Form: Do not display the logged in user's email
  address by default.
- Enhancement: Top Posts Widget: Refactor to allow conditional loading of the
  css.
- Enhancement: Top Posts: Add `jetpack_top_posts_widget_count` filter to
  control number of displayed posts.
- Bug Fix: Change subscribe_text from `p` to `div` so that it can contain
  block-level elements.
- Bug Fix: Fonts: Change path to look for the svg in the right directory.
- Bug Fix: Increase CSS specificity for Contact Forms in widgets.
- Bug Fix: JSON API: Plugins Update: Make sure the plugin doesn't get
  deactivated.
- Bug Fix: Likes: Fixes issues where likes don't load, load master iframe
  after scripts are loaded.
- Bug Fix: Notes Module: Avoid a PHP Notice in cli scripts when the request
  doesn't contain a User-Agent header.
- Bug Fix: Nova Menu CPT: fix notice when we have no taxonomies.
- Bug Fix: Nova Menus: Use current instance to maintain object context.
- Bug Fix: Related Posts: Add filter for `_enabled_for_request()`.
- Bug Fix: Sharing: Prevent duplicate @ in shared Tweets.
- Bug Fix: Site Logo: `get_site_logo()` now properly returns the site logo ID
  when provided in the `$show` argument.
- Bug Fix: Site Logo: Correct evaluation of the Display Header Text in
  Customizer preview.

## 3.2.1 - 2014-11-14

- Enhancement: Updated translation files.
- Enhancement: JSON API: More object vars passed back to some queries.
  Documentation on http://developer.wordpress.com/
- Bug Fix: JSON API: Pass back correct author in `me/posts` data.
- Bug Fix: JSON API: Don't check if a post is freshly pressed on remote
  Jetpack sites where the function doesn't exist.
- Bug Fix: Site Logo: Add backward-compatible template tags to match the
  standalone release.
- Bug Fix: Don't use `__DIR__` -- it's 5.3+ only, and WordPress supports back to
  5.2.
- Bug Fix: Retool how we remove the source styles when using the concatenated
  version.
- Bug Fix: Shortcodes: TED: Correct default language code from `eng` to `en`.
- Bug Fix: Gallery Widget: Add a default background color.
- Bug Fix: Subscription Notifications: Remove the label.
- Bug Fix: Sharing: enqueue Genericons on static front page as well if
  selected.

## [3.2] - 2014-10-29

- Enhancement: Speed Improvements (woohoo!).
- Enhancement: Add site icons: an avatar for your blog.
- Enhancement: Improvements to API endpoints.
- Enhancement: Add oEmbed sources (Twitter, SoundCloud, Instagram,
  DailyMotion, Vine).
- Enhancement: Add indicators to make it easier to see which modules are
  active.
- Enhancement: Improve debug tool.
- Enhancement: Add new 'Site Logos' code to theme tools, for themes that opt
  in to support it.
- Enhancement: Improved caching for related posts.
- Enhancement: Added "Remember Me" functionality to Single Sign On.
- Enhancement: Improved accessibility.
- Enhancement: Added additional filters to Widget Visibility.
- Bug Fix: Fixed PHP Notice errors for Likes, Widget Visibility.
- Bug Fix: Improvements to the testimonials CPT.
- Bug Fix: Improved RTL on VideoPress admin.
- Bug Fix: Removed Google+ Authorship module (discontinued by Google).
- Bug Fix: Fixed use of deprecated function in mobile theme.
- Bug Fix: Various fixes to Tiled Galleries.
- Bug Fix: Various fixes to Contact Form.
- Bug Fix: Various fixes to oEmbed.
- Bug Fix: Various fixes to Single Sign On.
- Bug Fix: Fixed styles in ShareDaddy.
- Bug Fix: Better match protocols (http/https) to the site.

## 3.1.1 - 2014-08-07

- Enhancement: Update translation files for strings that had been
  submitted/approved since release.
- Bug Fix: Social Links: Add a function check to better degrade if Publicize
  isn't around.
- Bug Fix: Open Graph: Add WordPress SEO back to the blacklist, until they
  update how they opt us out.
- Bug Fix: Asset Minification: Add another caveat ( empty $plugin ) to short
  out on.
- Bug Fix: Deprecated Hooks: Fixing our expectations where something that
  should be an array occasionally wasn't.
- Bug Fix: Custom CSS: Add extra whitelist rule for -o-keyframe rules.

## [3.1] - 2014-07-31

- Enhancement: New Custom Content Types module.
- Enhancement: New Jetpack Logo.
- Enhancement: New optional JSON API endpoints for viewing updates and
  managing plugins and themes.
- Enhancement: New Custom Post Type: Portfolio!
- Enhancement: Rearranged buttons on the modules modals for easier management.
- Enhancement: Jetpack Settings have improved keyboard accessibility.
- Enhancement: Improved RTL support for After the Deadline, Carousel, Contact
  Form, Comics CPT, Custom CSS, Omnisearch, Publicize, Related Posts, Slideshow
  short code, Tiled Gallery, Widget-Visibility and Widgets Gallery.
- Enhancement: Contact Form: Add an "Empty Spam" option.
- Enhancement: i18n: Change the priority of where plugin_textdomain is hooked
  so that the plugins can better translate Jetpack.
- Enhancement: Monitor: Displays how often the site is checked for downtime.
- Enhancement: Shortcode: Added Mixcloud shortcode and oEmbed support.
- Enhancement: Social Links: Improved handling of customizer hooks in
  non-admin context.
- Enhancement: Stats: The smiley image is gone by default.
- Enhancement: Stats: Added link to the configure page for stats so that the
  stats settings page is easier to find.
- Enhancement: Theme Tools: Added the responsive videos to theme tools so that
  themes can support responsive videos more easily.
- Update: Updated Genericons to version 3.1, new icons for website, ellipsis,
  foursquare, x-post, sitemap, hierarchy and paintbrush.
- Bug Fix: Contact Form: Prefix function to avoid conflicts with other
  plugins.
- Bug Fix: Custom CSS: Admin UI has a responsive layout.
- Bug Fix: Custom CSS: Custom $content_width value doesn't overwrite theme's
  $content_width.
- Bug Fix: Contact Form: Feedback link takes you to the form page.
- Bug Fix: Carousel: Confirms an avatar is returned by get_avatar before
  displaying.
- Bug Fix: Featured Content: Don't remove setting validation.
- Bug Fix: Infinite Scroll: Google Universal Analytics support added.
- Bug Fix: Multisite: Add message when updating multisite settings.
- Bug Fix: Photon: Photon will no longer upscale images larger than the
  original size.
- Bug Fix: Photon: Check that the image exists before rewriting the image URL
  to utilize Photon.
- Bug Fix: Sharing: Pinterest adds attribute to display share count.
- Bug Fix: Sharing: Respect an empty sharing title.
- Bug Fix: Sharing: Share buttons now appear in the bbPress forms.
- Bug Fix: Sharing: Support for multiple meta html tag og:image values.
- Bug Fix: Single Sign On: Logout allows override of forcing Single Sign On.
- Bug Fix: Single Sign On: Remove the lost password link on auto-forward
  logout.
- Bug Fix: Social Links: Do not use anonymous function for compatibility with
  PHP 5.2.
- Bug Fix: Tiled Galleries: Update jQuery mouseover caption effect to reduce
  flickering.
- Bug Fix: Widgets Visibility: Works better in the customizer admin view.

## 3.0.2 - 2014-06-17

- Enhancement: General: Make module categories filter more visible when
  active.
- Enhancement: General: Updated translation files with more strings added
  since the last release.
- Enhancement: General: Allow deep-linking to the Contact Support form.
- Bug Fix: General: RTL Jetpack Admin UI looks better.
- Bug Fix: General: Fixed PHP warning when bulk deactivating modules.
- Bug Fix: General: Removed an unnecessary description.
- Bug Fix: General: Resolved an SSL error on Jetpack Admin UI.
- Bug Fix: General: Fix error comparing signatures when the WordPress
  installation is using site_url filters (applied mostly to WPEngine sites).
- Bug Fix: General: Resolved PHP strict error on the mobile menu.
- Bug Fix: General: Fix timing of conditional checks, so that calling
  developer mode via a plugin works again.
- Bug Fix: General: Main page categories tab now properly translates module
  names.
- Bug Fix: Related Posts: Fix a typo, the "more info" link now works.
- Bug Fix: Likes: Improve button styling.
- Bug Fix: Likes: Remove unused UI for Reblog settings on social settings
  page.
- Bug Fix: Contact Form: Updated to no longer use a deprecated Akismet
  function.
- Bug Fix: Contact Form: Sends email to the administrator that is not marked
  as spam again.
- Bug Fix: Open Graph: Resolved PHP warning on open graph gallery pages when
  the gallery is empty.

## 3.0.1 - 2014-05-22

- Bug Fix: AtD: A wpcom-only function got synced by mistake and caused a few
  errors. Fixed.
- Bug Fix: Post By Email: Add static keyword to a function.
- Bug Fix: ShareDaddy: In the admin-side configuration of sharing links, we
  used a Path icon instead of Pinterest. Oops!
- Bug Fix: ShareDaddy: We inadvertently appended `via @jetpack` to some
  twitter shares. This is no longer the case.
- Bug Fix: Related Posts: Tidying up and relocation of the `resync` button
  formerly on the more info modal.
- Bug Fix: Infinite Scroll: Work better with core's MediaElement.js
- Bug Fix: Heartbeat: Undeclared variable fixed.

## [3.0] - 2014-05-20

- New User Interface for managing modules and settings
- New Module: Verfication Tools
- Enhancement: New look for the Sharing module
- Enhancement: Multiple improvements on which Twitter handle a Twitter card
  will display
- Enhancement: Add option to hide Google+ Authorship banner while still
  receiving the benefits
- Enhancement: Many Infinite Scroll enhancements to improve performance
- Enhancement: Infinite Scroll will use your CPT's display name instead of
  "Older Posts"
- Enhancement: JSON API added /media/new endpoint
- Enhancement: Added filter to assign new default image for Open Graph tags
- Enhancement: New [jetpack-related-posts] shortcode to add Related Posts to
  page instead of default placement
- Enhancement: Added SSO option to turn off login form completely, to use
  WordPress.com login exclusively
- Enhancement: The [googlemaps] shortcode allows for Google Maps Engine
- Enhancement: YouTube shortcode allows HD playback
- Enhancement: Smoother, Faster Tiled Galleries!
- Enhancement: New languages! Use Jetpack in Irish, Fulah, and Tigrinya
- Bug Fix: Use your browser's Back and Forward buttons when naviagating a
  Carousel
- Bug Fix: Various Related Posts fixes and improvements for added flexibility
- Bug Fix: WordPress 3.9: Restores ability to edit Contact Forms
- Bug Fix: WordPress 3.9: Restores Gallery Widget compatability
- Bug Fix: Ensure Markdown is kept when Bulk Editing posts
- Bug Fix: Improved Jetpack's Multisite Network Admin page for networks with a
  large number of sites
- Bug Fix: Ensure Sharing settings persist when Bulk Editing a post
- Bug Fix: Various other shortcode improvements

## [2.9.3] - 2014-04-10

- Important security update. CVE-2014-0173

## 2.9.2 - 2014-03-17

- Bug Fix: Publicize: When publishing from a mobile app or third-party client,
  Publicize now works again.

## 2.9.1 - 2014-03-06

- Bug Fix: After the Deadline: Fix a Javascript glitch that could prevent
  publishing of posts.
- Bug Fix: SSO: Disable the implementation of an option that had been removed
  before release. This would have only been an issue if a site administrator
  had enabled the module during an early beta of 2.9.

## [2.9] - 2014-02-26

- Added Multisite network functionality
- New Module: Related Posts
- Enhancement: Single Sign On
- Enhancement: Mixcloud shortcode and oEmbed
- Enhancement: Gist shortcode and oEmbed
- Enhancement: Modify Facebook Like Box widget to support new Facebook
  parameters
- Enhancement: Rolled the Push Notifications module into the Notes module
- Enhancement: Update kses with Markdown
- Enhancement: Adding keyboard accessibility to sharing buttons config page
- Enhancement: Pull WordPress testing bits from the new official git mirror at
  WordPress.org
- Bug Fix: Widget Visibility
- Bug Fix: Revisions box in Custom CSS
- Bug Fix: Fix several bugs in the WordPress Posts Widget so that it correctly
  updates
- Bug Fix: Limit Login Attempts no longer generates false positives from
  xmlrpc.
- Bug Fix: Clear max_posts transient on theme switch.
- Bug Fix: Lower priority of sync to allow all CPTs to be registered.
- Bug Fix: Contact form fields emailed in correct order.

Other bugfixes and enhancements at https://github.com/Automattic/jetpack/commits/2.9

## [2.8] - 2014-01-31

- New Module: Markdown
- Module Update: Jetpack Monitor
- Enhancement: Infinite Scroll: Keep track of $current_day between requests so
  the_date() works well.
- Enhancement: Embeds: New filter to turn off embeds in comments.
- Enhancement: Contact Form: Add placeholder support.
- Enhancement: Widget: Gravatar Profile: Added filters to allow users to
  customize headings and fixed output of personal links.
- Enhancement: Facebook OG Tags: Add `published_time`, `modified_time`, and
  `author` if the post type supports it.
- Enhancement: Sharing: Display buttons on CPT archive pages.
- Enhancement: Sharing: Add `get_share_title` function and filter.
- Enhancement: Sharing: Add filter `sharing_display_link`.
- Enhancement: Twitter Timeline: Flesh out tweet limit option.
- Enhancement: Social Links: Add Google+ to the list of supported services.
- Enhancement: Stats: Improve dashboard styles in 3.8.
- Enhancement: Stats: No longer use Quantcast.
- Enhancement: Top Posts: Add `jetpack_top_posts_days` filter.
- Enhancement: AtD: Add TinyMCE 4 compatibility for its pending arrival in
  WordPress 3.9
- Enhancement: Genericons: Update to v3.0.3
- Enhancement: Tiled Galleries: Add alt attributes to images.
- Enhancement: Shortcode: YouTube: Accept protocol-relative URLs.
- Enhancement: Shortcode: Slideshow: Add white background option.
- Enhancement: Shortcode: YouTube: Add support for the two closed-caption
  arguments.
- Enhancement: Shortcode: Vimeo: Update the regex to support the new embed
  code.
- Enhancement: Shortcode: Google Maps: Update the regex to handle new format
  for embeds.
- Enhancement: Likes: Avoid a PHP Notice when $\_POST['post_type'] is not set
  in meta_box_save.
- Enhancement: Smush images to save on file size.
- Enhancement: Publicize: Enable opt-in publicizing of custom post types.
- Bug Fix: Random Redirect: Further namespace to avoid conflicts.
- Bug Fix: Twitter Timeline: Resolve undefined index notice.
- Bug Fix: Featured Content: Add extra class_exists() check to be extra
  careful.
- Bug Fix: Facebook OG Tags: Change OG type of Home and Front Page to
  'website'
- Bug Fix: Widget Visibility: Add support for old-style single use widgets.
- Bug Fix: Google Authorship: Support apostrophe in author names.
- Bug Fix: Media Extractor: Assorted graceful failure caveats.
- Bug Fix: Carousel: 'Link to None' bug fixed.
- Bug Fix: Embeds: Bandcamp: Switch escaping function for album and track IDs
  to handle (int)s greater than PHP_INT_MAX
- Bug Fix: Some plugins trying to catch brute-force attacks mistakenly flagged
  the Jetpack connection as one.

## [2.7] - 2013-12-11

- Enhancement: Google+ Publicize
- Enhancement: Add Cloudup as an oEmbed provider
- Enhancement: Subscriptions: Add subscribe_field_id filter to allow updated
  ids when using multiple widgets
- Enhancement: Infinite Scroll: TwentyFourteen Support
- Bug Fix: Contact Form: Fix warning when form is called outside the loop
- Bug Fix: Featured Content: Moving Settings to Customizer, provide option to
  set default tag as fallback, specify all supported post-types rather than just
  additional ones. Description Updates
- Bug Fix: Featured Content: Compat with 'additional_post_types' theme support
  argument. Comment updates
- Bug Fix: Featured Content: Make sure $term is an object before we treat it
  as one
- Bug Fix: GlotPress: Merge with latest GlotPress
- Bug Fix: Infinite Scroll: prevent Undefined index notice that can cause IS
  to fail when user has WP_DEBUG set to true
- Bug Fix: Infinite Scroll: Improved compatibility with Carousel, Tiled
  Galleries, VideoPress, and the `[audio]` and `[video]` shortcodes
- Bug Fix: Likes: Stop manually including version.php and trust the global.
  Some whitespace fixes, and if it's an attachment, follow the post_status of
  the parent post
- Bug Fix: Mobile Theme: Display password field for Gallery format protected
  posts
- Bug Fix: Sharing: Add new translation width for share button, and Google
  Plus icons
- Bug Fix: Shortcodes: Support Ineternational Google domains for maps
- Bug Fix: Shortcodes: Facebook Embeds: Register alternate permalink.php URL
  for posts
- Bug Fix: Subscriptions: Moved inline styles from widget email input to
  separate css file
- Bug Fix: Theme Tools: Fix glitch where random-redirect.php also showed as a
  plugin being deleted if you were deleting Jetpack
- Bug Fix: Misc: Internationalization & RTL updates
- Bug Fix: Misc: Prevent collisions with 'Facebook Featured Image & OG Meta
  Tags' plugin

## 2.6.1 - 2013-12-03

- Bug Fix: minor styling fix in pre- and post-MP6/3.8 UI changes.
- Bug Fix: Stats: spinner gif url fix when the user is viewing it over https.
- Bug Fix: Stats: Switch to esc_html from htmlspecialchars in error message --
  better to be native
- Bug Fix: Media Extractor: some hosts don't compile unicode for
  preg_match_all, so we temporarily removed the block that depended on it.
- Bug Fix: Media Extractor: Add in some error handling for malformed URLs.
- Bug Fix: Twitter Cards: treat single-image galleries as a photo-type.
- Bug Fix: Update conflicting plugins for OG tags and Twitter Cards.
- Bug Fix: Correct max supported version number -- had been 3.6, update to
  3.7.1

## [2.6] - 2013-11-28

- Enhancement: WPCC / now called [SSO](http://jetpack.com/support/sso/):
  refactored.
- Enhancement: Monitor: new module which will notify you if your site goes
  down(http://jetpack.com/support/monitor/).
- Enhancement: Custom CSS: replace Ace editor with Codemirror.
- Enhancement: Widgets: new “Display Posts” widget.
- Enhancement: WP-CLI: add commands to disconnect a site and manage modules.
- Enhancement: Contact Form: new filters, `grunion_contact_form_field_html`
  and `grunion_should_send_email`.
- Enhancement: Custom Post Types: new restaurant post type.
- Enhancement: Genericons: update to version 3.0.2.
- Enhancement: Infinite Scroll: many improvements and fixes.
- Enhancement: Likes: performance improvements.
- Enhancement: MP6: Jetpack icons are now compatible with WordPress 3.8.
- Enhancement: Open Graph: better descriptions, fallback images, and media
  extraction from video posts.
- Enhancement: Publicize: new background token tests for connected publicize
  services and display problems on settings sharing and add new post.
- Enhancement: Shortcodes: updated Bandcamp shortcode to support the
  `tracklist` and `minimal` attributes, as well as more `artwork` attribute
  values.
- Enhancement: Shortlinks: add Custom Post Type support.
- Enhancement: Subscriptions: add more ways to customize the subscriptions
  widget.
- Enhancement: Twitter Cards: better media management and card type detection,
  and better handling of conflicts with other Twitter Cards plugins.
- Enhancement: better handling of conflicts with other plugins.
- Bug Fix: After the Deadline: add a typeof check for `tinyMCEPreInit.mceInit`
  to prevent js errors.
- Bug Fix: Carousel: speed improvements and several bugfixes.
- Bug Fix: Contact Form: remove nonce creating issues with caching plugins.
- Bug Fix: Custom Post Types: Testimonials: return if featured image is empty
  so it can be removed after it’s been set.
- Bug Fix: Featured Content: add additional post type support through the
  `additional_post_types` argument.
- Bug Fix: Google Authorship: support apostrophes in Google+ profiles.
- Bug Fix: Google Authorship: use a regexp Instead of using
  `mb_convert_encoding`, which doesn’t enjoy universal support.
- Bug Fix: Heartbeat: ensure that it never triggers more than once per week.
- Bug Fix: JSON API: add new `?meta=` parameter that allows you to expand the
  data found in the `meta->links` responses.
- Bug Fix: JSON API: add new `is_private` response to the sites endpoint and
  `global_ID` response to the reader and post endpoints.
- Bug Fix: Mobile Theme: allow small images to display inline.
- Bug Fix: Mobile Theme: fix fatal errors for missing `minileven_header`
  function.
- Bug Fix: Photon: fix errors when an image is not uploaded properly.
- Bug Fix: Shortcodes: improvements to Archives, Google+, Presentations, Vine
  and Youtube.
- Bug Fix: Tiled Galleries: improve display of panoramic images and fix errors
  when an image is not uploaded properly.

## [2.5] - 2013-09-19

- Enhancement: Connect your Google+ profile and WordPress site to prove
  authorship of posts.
- Enhancement: Improved sharing buttons display.
- Enhancement: Comment on your posts using Google+ to signin.
- Enhancement: Embed Google+ posts into your posts.
- Enhancement: Added event logging capabilities for debugging
- Enhancement: LaTeX is now available in dev mode
- Enhancement: Introduced gallery widget
- Enhancement: Added new module: VideoPress
- Enhancement: Updated identity crisis checker
- Enhancement: Tiled Gallery widget added
- Enhancement: Google +1 button changed to Google+ Share button, to avoid
  confusion
- Enhancement: Added check to ensure Google+ authorship accounts have
  disconnected properly
- Enhancement: Added the ability to embed Facebook posts
- Bug Fix: Redirect issue with G+ authorship when WordPress is not in the root
  directory
- Enhancement: Better security if carousel to prevent self-XSS
- Enhancement: Better handling of cookies for subsites on multisite installs
- Bug Fix: Check for post in G+ authorship before accessing it

## 2.4.2 - 2013-09-05

- Enhancement: Converted to module headers to detect Auto-Activating modules.
- Enhancement: WPCC: Added 'Close' link to deactivate WPCC in the admin nag.
- Enhancement: JSON API: Add User Nicename to the user data.
- Bug Fix: Contact Form: Stopped using a short tag.
- Bug Fix: Changed CSS selector to catch MP6 stylings.
- Bug Fix: Dropped `__FILE__` references in class.jetpack.php in favor of
  JETPACK\_\_PLUGIN_DIR constant, now code that deactivates the plugin from the
  connect nag works again.
- Bug Fix: Random Redirect: Add random-redirect to the plugins overriden list,
  in case someone is using Matt's Random Redirect plugin.
- Bug Fix: Tiled Gallery: Revert r757178 relating to tiled gallery defaults.
- Bug Fix: Return false, not zero, if $GLOBALS['content_width'] isn't defined.
- Bug Fix: WPCC: Don't call wp_login_url() in the constructor -- if someone is
  running a custom login page, that can break things if their plugin runs
  get_permalink as a filter before init.
- Bug Fix: Tiled Gallery: Add fallback if post_parent == 0 due to
  infinite_scroll_load_other_plugins_scripts.
- Bug Fix: Custom CSS: Set the ACE gutter z-index to 1.
- Bug Fix: Custom Post Types: Switch from wp_redirect() to wp_safe_redirect().
- Bug Fix: Likes: Set overflow:hidden; on the likes adminbar item.
- Bug Fix: Mobile Theme: Migrate where/when the custom header stuff is
  included.
- Bug Fix: Slideshow Shortcode: Add a height of 410px.

## 2.4.1 - 2013-09-04

- Enhancement: Don't auto-activate WPCC.

## [2.4] - 2013-08-30

- Enhancement: WordPress.com Connect (WPCC): New Module.
- Enhancement: Widget Visibility: New Module.
- Enhancement: Shortcode: Addition of new Twitter Timeline shortcode.
- Enhancement: Shortcode: Addition of new Presentation shortcode.
- Enhancement: Shortcode: Addition of new Vine shortcode.
- Enhancement: Custom Post Types: CPTs are available.
- Enhancement: Subscriptions: Add 'jetpack_is_post_mailable' filter.
- Enhancement: OpenGraph: Add Twitter Cards meta tags as well.
- Enhancement: Custom CSS: Update lessc and scssc preprocessors to 0.4.0 and
  0.0.7 respectively.
- Enhancement: Omnisearch: Add Media results.
- Enhancement: Likes: Use a protocol-agnostic iframe, instead of forced HTTPS.
- Enhancement: Top Posts: Increase post limit.
- Enhancement: Publicize: Updated JS and UI.
- Enhancement: Photon: New filter to let site admins/owners enable photon for
  HTTPS urls.
- Enhancement: New jetpack_get_available_modules filter.
- Enhancement: Subscriptions: Antispam measures.
- Bug Fix: Add inline style to keep plugins/themes from inadvertently hiding
  the Connect box.
- Bug Fix: Custom CSS: Respect the new wp_revisions_to_keep filter.
- Bug Fix: Photon: Only hook jetpack_photon_url into the filter if the user
  has Photon active.
- Bug Fix: Heartbeat: Used wrong object, occasinally fatal-erroring out for
  the cron.
- Bug Fix: Add an empty debug.php file to the /modules/ folder, to solve some
  update issues where it never got deleted.

## [2.3.5] - 2013-08-12

- Enhancement: Added Path support to Publicize.

## [2.3.4] - 2013-08-06

- Bug Fix: Correct when output occurs with CSV export for feedback.
- Bug Fix: Tidy up the Heartbeat API.
- Enhancement: User Agent: Improve detecting of bots.
- Enhancement: Genericons: Make sure we're pulling the freshest version from
  genericons.com on each release.
- Enhancement: JSON API: Open up replies/new endpoints so that users can
  comment on blogs that are not in their access token.
- Enhancement: Photon: Apply to `get_post_gallery()` function as well.
- Enhancement: Tiled Galleries: Add a default bottom margin to be more robust
  out of the box.
- Translations: Adding in fresher translation files.
- Deprecation: Removing the retinization code for 3.4, as it was included in
  WordPress trunk from 3.5 onwards.

## [2.3.3] - 2013-07-26

- Bug Fix: We were inadvertently overwriting cron schedules with our Jetpack
  heartbeat. This should now be fixed.
- Enhancement: New Facebook Sharing icons.
- Enhancement: Minor update to the Minileven stylesheet.

## [2.3.2] - 2013-07-25

- Bug Fix: Fixed an issue where Facebook Pages were not available when
  connecting a Publicize account.
- Bug Fix: For some web hosts, fixed an issue where 'Jetpack ID' error would
  occur consistently on connecting to WordPress.com.
- Enhancement: Adding some new stats and heartbeat checking to Jetpack.

## [2.3.1] - 2013-07-02

- Enhancement: Social Links: Retooling the class for better consistency and
  performance behind the scenes.
- Enhancement: Omnisearch: Make it easier to search Custom Post Types. No
  longer need to extend the class, if all you want is a basic display. Just
  call `new Jetpack_Omnisearch_Posts( 'cpt' );`
- Enhancement: Sharing Buttons: LinkedIn: Use the official button's sharing
  link on the Jetpack implementation for a more consistent sharing experience
  and produce better results on LinkedIn's end.
- Enhancement: Debug / Connection: Better logic in determining whether the
  server can use SSL to connect to WPCOM servers.
- Enhancement: Sharing: Twitter: Calculate the size of the Tweet based on the
  short URL rather than the full URL size.
- Enhancement: Debug: More readable and understandable messages.
- Enhancement: Likes: Including some MP6 styles.
- Enhancement: Comments: Add new core classes to comment form. See
  http://core.trac.wordpress.org/changeset/24525
- Bug Fix: Omnisearch: Don't load everything initially, run the providers off
  admin_init, and then issue an action for folks to hook into.
- Bug Fix: Omnisearch: Modify some child class functions to match the parent's
  parameters and avoid strict notices in newer versions of PHP.
- Bug Fix: Omnisearch: Hide the search form in the module description if the
  current user can't use it.
- Bug Fix: Comment Form: Use edit_pages, not edit_page (fixes glitch in
  previous beta, never publicly released).
- Bug Fix: Twitter Timeline Widget: Additional testing of values and casting
  to default if they are nonconforming.
- Bug Fix: Sharing: Pinterest: Make the button wider if there's a count to
  avoid overlapping with others.
- Bug Fix: Post By Email: Change configuration_redirect to static.
- Bug Fix: Likes: Don't call configuration_redirect as a static, do it as a
  method.
- Bug Fix: Add some further security measures to module activation.

## [2.3] - 2013-06-19

- Enhancement: Omnisearch: Search once, get results from everything!
  Omnisearch is a single search box that lets you search many different things
- Enhancement: Debugger: this module helps you debug connection issues right
  from your dashboard, and contact the Jetpack support team if needed
- Enhancement: Social Links: this module is a canonical source, based on
  Publicize, that themes can use to let users specify where social icons should
  link to
- Enhancement: It’s now easier to find out if a module is active or note,
  thanks to the new Jetpack::is_module_active()
- Enhancement: Contact Form: You are now able to customize the submit button
  text thanks to the submit_button_text parameter
- Enhancement: Comments: We've added a filter to let users customize the
  Comment Reply label, and users can now also customize the prompt on the
  comment form again.
- Enhancement: Mobile Theme: Add genericons.css and registering it so it’s
  easily accessible to other modules that may want it
- Enhancement: Tiled Galleries: You can now customize the captions, thanks to
  the jetpack_slideshow_slide_caption filter
- Enhancement: Widgets: Twitter Timeline: Add the noscrollbar option
- Enhancement: Widgets: Facebook Like Box Widget: add a show_border attribute
- Enhancement: Widgets: FB Like Box: let Jetpack users override the iframe
  background color set in an inline style attribute by using the
  jetpack_fb_likebox_bg filter
- Bug Fix: Carousel: Fix a bug where double-clicking a gallery thumbnail broke
  the carousel functionality
- Bug Fix: Comments: Change “must-log-in” to class from ID
- Bug Fix: Contact Form: Make the Add Contact Form link a button, ala Add
  Media in core
- Bug Fix: Contact Form: Fix encoding of field labels
- Bug Fix: Contact Form: Remove references to missing images
- Bug Fix: Fix 2 XSS vulnerabilities
- Bug Fix: JSON API: Minor fixes for bbPress compatibility
- Bug Fix: JSON API: Fix metadata bugs
- Bug Fix: JSON API: Add a new hook that is fired when a post is posted using
  the API
- Bug Fix: JSON API: Prefork/REST: update path normalizer to accept versions
  other than 1
- Bug Fix: JSON API: Remove extra parenthesis in CSS
- Bug Fix: Custom CSS: Move content width filters higher up so that they’re
  active for all users, not just logged-in admins.
- Bug Fix: Custom CSS: All CSS properties that accept images as values need to
  be allowed to be declared multiple times so that cross-browser gradients work
- Bug Fix: Infinite Scroll: Allow themes to define a custom function to render
  the IS footer
- Bug Fix: Infinite Scroll: Fix up Twenty Thirteen styles for RTL and small
  viewports.
- Bug Fix: Likes: Fix ‘Call to undefined function’
- Bug Fix: Likes: Add scrolling no to iframe to make sure that like button in
  admin bar does not show scrollbars
- Bug Fix: Likes: Remove setInterval( JetpackLikesWidgetQueueHandler, 250 )
  call that was causing heavy CPU load
- Bug Fix: Mobile Theme: Remove unused variable & function call
- Bug Fix: Publicize: Fix LinkedIn profile URL generation
- Bug Fix: Publicize: Better refresh handling for services such as LinkedIn
  and Facebook
- Bug Fix: Shortcodes: Audio shortcode: Treat src as element 0. Fixes audio
  shortcodes created by wp_embed_register_handler when an audio url is on a line
  by itself
- Bug Fix: Bandcamp: Updates to the Bandcamp shortcode
- Bug Fix: Stats: Fix missing function get_editable_roles on non-admin page
  loads
- Bug Fix: Widgets: Twitter Timeline: Fix HTML links in admin; set default
  values for width/height; change some of the sanitization functions
- Bug Fix: Widgets: Top Posts Widget: Exclude attachments
- Bug Fix: Widgets: Top Posts Widget: fix data validation for number of posts
- Bug Fix: Fix PHP warnings non-static method called dynamically
- Bug Fix: Fixed an issue in image extraction from HTML content
- Bug Fix: Open Graph: Change default minimum size for og:image too 200×200
- Note: The old Twitter widget was removed in favour of Twitter Timeline
  widget
- Note: Add is_module_active() to make it easier to detect what is and what
  isn’t
- Note: Compressing images via lossless methods
- Note: Tidying up jetpack’s CSS
- Note: Set the max DB version for our retina overrides that were meant to
  stop for WordPress 3.5
- Note: Updating spin.js to the current version, and shifting to the canonical
  jquery.spin.js library
- Note: Adding Jetpack_Options class, and abstracting out options functions to
  it

## [2.2.5] - 2013-05-01

- Enhancement: Stats: Counting of registered users' views can now be enabled
  for specific roles
- Bug Fix: Security tightening for metadata support in the REST API
- Bug Fix: Update the method for checking Twitter Timeline widget_id and
  update coding standards
- Bug Fix: Custom CSS: Allow the content width setting to be larger than the
  theme's content width
- Bug Fix: Custom CSS: Fix possible missing argument warning.

## [2.2.4] - 2013-04-26

- Bug Fix: JSON API compat file include was not assigning a variable
  correctly, thus throwing errors. This has been resolved.

## [2.2.3] - 2013-04-26

- Enhancement: Comments - Add the reply-title H3 to the comment form so that
  themes or user CSS can style it
- Enhancement: Custom CSS - Support for the CSS @viewport
- Enhancement: JSON API - Support for i_like, is_following, and is_reblogged
- Enhancement: JSON API: Custom Post Type Support
- Enhancement: JSON API: Meta Data Support
- Enhancement: JSON API: Bundled Support for bbPress
- Enhancement: JSON API: Additions of following, reblog, and like status for
  post endpoints.
- Enhancement: Shortcodes - Add Bandcamp shortcode
- Enhancement: Tiled Galleries - Add code to get blog_id
- Bug Fix: Carousel - Support relative image paths incase a plugin is
  filtering attachment URLs to be relative instead of absolute
- Bug Fix: Carousel - Add likes widget to images / Respect comment settings
  for name/email
- Bug Fix: Carousel - Make name and email optional if the setting in the admin
  area says they are
- Bug Fix: Contact Form - Bug fixes, including a fix for WP-CLI
- Bug Fix: Contact Form - Remove deprecated .live calls, delegate lazily to
  jQuery(document) since it's all in an iframe modal
- Bug Fix: Contact Form - RTL styles
- Bug Fix: Contact Form - Better handle MP6 icons
- Bug Fix: Custom CSS - array_shift() took a variable by reference, so avoid
  passing it the result of a function
- Bug Fix: Custom CSS - Allow case-insensitive CSS properties (<a
  href="https://wordpress.org/support/topic/two-issues-with-jetpack-css-module?replies=9">ref</a>)
- Bug Fix: Infinite Scroll - Maintain main query's `post__not_in` values when
  querying posts for IS
- Bug Fix: Infinite Scroll - Ensure that IS's `pre_get_posts` method isn't
  applied in the admin. Also fixes an incorrect use of `add_filter()` where
  `add_action()` was meant. Fixes #1696-plugins
- Bug Fix: Infinite Scroll - CSS update - IS footer was too large in Firefox
- Bug Fix: Infinite Scroll - Add bundled support for Twenty Thirteen default
  theme
- Bug Fix: Infinite Scroll - Include posts table's prefix when modifying the
  SQL WordPress generates to retrieve posts for Infinite Scroll
- Bug Fix: JSON API - Use wp_set_comment_status to change the comment status,
  to make sure actions are run where needed
- Bug Fix: Likes - Update style and logic for matching id's
- Bug Fix: Mobile Theme - Ensure that
  <code>minileven_actual_current_theme()</code> is child-theme compatible +
  other updates
- Bug Fix: Mobile Theme - Update method for finding currently active theme.
- Bug Fix: Notifications - Remove the postmessage.js enqueue since this
  feature solely supports native postMessage
- Bug Fix: Notifications - Clean up script enqueues and use core versions of
  underscore and backbone on wpcom as fallbacks
- Bug Fix: Notifications - Enqueue v2 scripts and style
- Bug Fix: Notifications - Prefix module-specific scripts and style to prevent
  collision
- Bug Fix: Notifications - Include lang and dir attributes on
  #wpnt-notes-panel so the notifications iframe can use these to display
  correctly
- Bug Fix: Open Graph: Use the profile OG type instead of author. Add tags for
  first/last names
- Bug Fix: Publicize - Remove the Yahoo! service because they stopped
  supporting that API entirely
- Bug Fix: Publicize - fix fatal errors caused by using a method on a
  non-object. Props @ipstenu
- Bug Fix: Sharing - Adding 2x graphics for Pocket sharing service
- Bug Fix: Sharing - Bug fixes, and a new filter
- Bug Fix: Shortcodes - Audio: make sure that the Jetpack audion shortcode
  does not override the 3.6 core audio shortcode. Also, we need to filter the
  old Jetpack-style shortcode to properly set the params for the Core audio
  shortcode.
- Bug Fix: Shortcodes - Audio: Re-enable the flash player
- Bug Fix: Shortcodes - Slideshow: RTL styling update
- Bug Fix: Tiled Galleries - Fix IE8 display bug where it doesn't honor inline
  CSS for width on images
- Bug Fix: Tiled Galleries - Remove depreacted hover call, use mouseenter
  mouseleave instead
- Enhancement: Twitter Timeline Widget: New JavaScript based widget. Old one
  will discontinue May 7th.

## 2.2.2 - 2013-04-05

- Enhancement: Mobile Theme: Add controls for custom CSS.
- Enhancement: Sharing: Add Pocket to the available services.
- Bug Fix: Custom CSS: Update the method for generating content width setting.
- Bug Fix: JSON API: Security updates.
- Bug Fix: Likes: Add settings for email notifications and misc style updates.
- Bug Fix: Notifications: Add the post types to sync after init.
- Bug Fix: Publicize: RTL styling.
- Bug Fix: Shortcodes: security fixes and function prefixing.
- Bug Fix: Widgets: Update wording on the Top Posts widget for clarity.
- Bug Fix: Jetpack Post Images security fixes.

## [2.2.1] - 2013-03-28

- Enhancement: Development Mode: Define the `JETPACK_DEV_DEBUG` constant to
  `true` to enable an offline mode for localhost development. Only modules that
  don't require a WordPress.com connection can be enabled in this mode.
- Enhancement: Likes: Added the number of likes to the wp-admin/edit.php
  screens.
- Enhancement: Mobile Theme - design refresh
- Enhancement: Shortcodes - Add a filter to the shortcode loading section so
  that a plugin can override what Jetpack loads for shortcodes
- Enhancement: Widgets - Filter Jetpack's widgets so that a plugin can control
  which widgets get loaded
- Bug Fix: Comments - Add in a wrapper div with id='commentform'
- Bug Fix: Contact Form - Added date field with datepicker
- Bug Fix: Contact Form - Allowed non-text widgets to use contact forms by
  running their output through the widget_text filter
- Bug Fix: Custom CSS - Allowing color values to be defined multiple times
- Bug Fix: Custom CSS - Dynamically loading the correct CSS/LESS/SCSS mode for
  the CSS editor if the user changes the preprocessor
- Bug Fix: Custom CSS - Using the unminified worker CSS
- Bug Fix: Custom CSS - Added rule: reminder about using .custom-background on
  body selector
- Bug Fix: Custom CSS - Modified rule: Removed portion of overqualification
  rule that deems 'a.foo' overqualified if there are no other 'a' rules
- Bug Fix: Custom CSS - Ensuring that the editor and the textarea behind it
  are using the same font so that the cursor appears in the correct location
- Bug Fix: Custom CSS - Fix a bug that caused some sites to always ignore the
  base theme's CSS when in preview mode
- Bug Fix: Custom CSS - Run stripslashes() before passing CSS to save()
- Bug Fix: Custom CSS - Moving inline CSS and JavaScript into external files
- Bug Fix: Infinite Scroll - Use the `is_main_query()` function and query
  method
- Bug Fix: Infinite Scroll - Remove unused styles and an unnecessary margin
  setting
- Bug Fix: Infinite Scroll - Allow the query used with IS to be filtered, so
  IS can be applied to a new query within a page template
- Bug Fix: JSON API - Catch the 'User cannot view password protected post'
  error from can_view_post and bypass it for likes actions if the user has the
  password entered
- Bug Fix: Likes - Bump cache buster, Don't show likes for password protected
  posts
- Bug Fix: Notifications - Remove a redundant span closing tag
- Bug Fix: Photon - If an image is already served from Photon but the anchor
  tag that surrounds it hasn't had its `href` value rewritten to use Photon, do
  so. Accounts for WP galleries whose individual items are linked to the
  original image files
- Bug Fix: Publicize - Allows GLOBAL_CAP to be filtered, Adds an AYS to
  connection deletion, UI improvement for MP6 (and in general)
- Bug Fix: Sharedaddy - Fire the sharing redirect earlier for increased plugin
  compatibility
- Bug Fix: Stats - Move the display:none CSS output to wp_head so it gets
  written inside the HEAD tag if the option to hide the stats smilie is active
- Bug Fix: Tiled Galleries - A more descriptive name for the default gallery
  type
- Bug Fix: Tiled Galleries - Hide the Columns setting for gallery types that
  don't support it
- Bug Fix: Run the admin_menu action late so that plugins hooking into it get
  a chance to run
- Bug Fix: Prophylactic strict equality check

## [2.2] - 2013-02-26

- Enhancement: Likes: Allow your readers to show their appreciation of your
  posts.
- Enhancement: Shortcodes: SoundCloud: Update to version 2.3 of the SoundCloud
  plugin (HTML5 default player, various fixes).
- Enhancement: Shortcodes: Subscriptions: Add a shortcode to enable placement
  of a subscription signup form in a post or page.
- Enhancement: Sharedaddy: Allow selecting multiple images from a post using
  the Pinterest share button.
- Enhancement: Contact Form: Allow feedbacks to be marked spam in bulk.
- Enhancement: Widgets: Readmill Widget: Give your visitors a link to send
  your book to their Readmill library.
- Note: Notifications: Discontinue support for Internet Explorer 7 and below.
- Bug Fix: JSON API: Fix authorization problems that some users were
  experiencing.
- Bug Fix: JSON API: Sticky posts were not being sorted correctly in /posts
  requests.
- Bug Fix: Stats: sync stats_options so server has roles array needed for
  view_stats cap check.
- Bug Fix: Infinite Scroll: Display improvements.
- Bug Fix: Infinite Scroll: WordPress compatibility fixes.
- Bug Fix: Photon: Only rewrite iamge urls if the URL is compatible with
  Photon.
- Bug Fix: Photon: Account for registered image sizes with one or more
  dimesions set to zero.
- Bug Fix: Subscriptions: Make HTML markup more valid.
- Bug Fix: Subscriptions: Fixed notices displayed in debug mode.
- Bug Fix: Custom CSS: CSS warnings and errors should now work in environments
  where JavaScript is concatenated or otherwise modified before being served.
- Bug Fix: Hovercards: WordPress compatibility fixes.
- Bug Fix: Improved image handling for the Sharing and Publicize modules.
- Bug Fix: Carousel: Display and Scrollbar fixes.
- Bug Fix: Tiled Galleries: Restrict images in tiled galleries from being set
  larger than their containers.
- Bug Fix: Widgets: Gravatar Profile: CSS fixes.
- Bug Fix: Publicize: Strip HTML comments from the data we send to the third
  party services.
- Bug Fix: Notifications: Dropped support for IE7 and below in the
  notifications menu.
- Bug Fix: Custom CSS Editor: Allow custom themes to save CSS more easily.
- Bug Fix: Infinite Scroll: Waits until the DOM is ready before loading the
  scrolling code.
- Bug Fix: Mobile Theme: If the user has disabled the custom header text
  color, show the default black header text color.
- Bug Fix: Mobile Theme: Fix for the "View Full Site" link.
- Bug Fix: Mobile Theme: Use a filter to modify the output of wp_title().
- Bug Fix: Publicize: Twitter: Re-enable character count turning red when more
  than 140 characters are typed.

## 2.1.2 - 2013-02-05

- Enhancement: Infinite Scroll: Introduce filters for Infinite Scroll.
- Enhancement: Shortcodes: TED shortcode.
- Bug Fix: Carousel: Make sure to use large image sizes.
- Bug Fix: Carousel: Clicking the back button in your browser after exiting a
  carousel gallery brings you back to the gallery.
- Bug Fix: Carousel: Fix a scrollbar issue.
- Bug Fix: Comments: Move the get_avatar() function out of the base class.
- Bug Fix: Contact Form: Prevent the form from displaying i18n characters.
- Bug Fix: Contact Form: Remove the !important CSS rule.
- Bug Fix: Infinite Scroll: Main query arguments are not respected when using
  default permalink.
- Bug Fix: JSON API: Trap 'wp_die' for new comments and image uploads.
- Bug Fix: JSON API: Use a better array key for the user_ID.
- Bug Fix: JSON API: Make the class instantiable only once, but multi-use.
- Bug Fix: JSON API: Fix lookup of pages by page slug.
- Bug Fix: JSON API: Updates for post likes.
- Bug Fix: Mobile Theme: Remove Android download link for BB10 and Playbook.
- Bug Fix: Open Graph: Stop using Loop functions to get post data for meta
  tags.
- Bug Fix: Photon: Suppress and check for warnings when pasing_url and using
  it.
- Bug Fix: Photon: Ensure full image size can be used.
- Bug Fix: Photon: Resolve Photon / YouTube embed conflict.
- Bug Fix: Photon: Fix dimension parsing from URLs.
- Bug Fix: Photon: Make sure that width/height atts are greater than zero.
- Bug Fix: Sharedaddy: Layout fixes for share buttons.
- Bug Fix: Sharedaddy: Always send Facebook a language locale.
- Bug Fix: Sharedaddy: Don't look up share counts for empty URLs.
- Bug Fix: Shortcodes: Ensure that images don't overflow their containers in
  the slideshow shortcode.
- Bug Fix: Shortcodes: only enqueue jquery if archive supports Infinite Scroll
  in the Audio Shortcode.
- Bug Fix: Tiled Galleries: Use a more specific class for gallery item size to
  avoid conflicts.
- Bug Fix: Tiled Galleries: Fixing scrolling issue when tapping on a Tiled
  Gallery on Android.
- Bug Fix: Widgets: Gravatar profile widget typo.
- Bug Fix: Widgets: Add (Jetpack) to widget titles.
- Bug Fix: Widgets: Twitter wasn't wrapping links in the t.co shortener.
- Bug Fix: Widgets: Facebook Likebox updates to handling the language locale.
- Bug Fix: Widgets: Top Posts: Fixed a WP_DEBUG notice.
- Bug Fix: Widgets: Gravatar Profile Widget: transient names must be less than
  45 characters long.
- Bug Fix: typo in delete_post_action function.
- Bug Fix: Load rendered LaTeX image on same protocol as its page.

## [2.1.1] - 2013-01-05

- Bug Fix: Fix for an error appearing for blogs updating from Jetpack 1.9.2 or
  earlier to 2.1.

## [2.1] - 2013-01-04

- Enhancement: Tiled Galleries: Show off your photos with cool mosaic
  galleries.
- Enhancement: Slideshow gallery type: Display any gallery as a slideshow.
- Enhancement: Custom CSS: Allow zoom property.
- Enhancement: Stats: Show WordPress.com subscribers in stats.
- Bug Fix: Fix errors shown after connecting Jetpack to WordPress.com.
- Bug Fix: Photon: Fix bug causing errors to be shown in some posts.
- Bug Fix: Photon: Convert all images in posts when Photon is active.
- Bug Fix: Infinite Scroll: Improved compatibility with the other modules.
- Bug Fix: Custom CSS: Updated editor to fix missing file errors.
- Bug Fix: Publicize: Don't show the Facebook profile option if this is a
  Page-only account.
- Bug Fix: Photon: A fix for photos appearing shrunken if they didn't load
  quickly enough.
- Bug Fix: Sharing: A compatibility fix for posts that only have partial
  featured image data.
- Bug Fix: Publicize/Sharing: For sites without a static homepage, don't set
  the OpenGraph url value to the first post permalink.
- Bug Fix: Mobile Theme: Better compatibility with the customizer on mobile
  devices.
- Bug Fix: Sharing: Don't show sharing options on front page if that option is
  turned off.
- Bug Fix: Contact Form: Fix PHP warning shown when adding a Contact Form in
  WordPress 3.5.
- Bug Fix: Photon: Handle images with relative paths.
- Bug Fix: Contact Form: Fix compatibility with the Shortcode Embeds module.

## [2.0.4] - 2012-12-14

- Bug Fix: Open Graph: Correct a bug that prevents Jetpack from being
  activated if the SharePress plugin isn't installed.

## [2.0.3] - 2012-12-14

- Enhancement: Infinite Scroll: support
  [VideoPress](https://wordpress.org/plugins/video/) plugin.
- Enhancement: Photon: Apply to all images retrieved from the Media Library.
- Enhancement: Photon: Retina image support.
- Enhancement: Custom CSS: Refined editor interface.
- Enhancement: Custom CSS: Support [Sass](http://sass-lang.com/) and
  [LESS](http://lesscss.org/) with built-in preprocessors.
- Enhancement: Open Graph: Better checks for other plugins that may be loading
  Open Graph tags to prevent Jetpack from doubling meta tag output.
- Bug Fix: Infinite Scroll: Respect relative image dimensions.
- Bug Fix: Photon: Detect custom-cropped images and use those with Photon,
  rather than trying to use the original.
- Bug Fix: Custom CSS: Fix for bug preventing @import from working with
  url()-style URLs.

## [2.0.2] - 2012-11-21

- Bug Fix: Remove an erroneous PHP short open tag with the full tag to correct
  fatal errors under certain PHP configurations.

## [2.0.1] - 2012-11-21

- Enhancement: Photon: Support for the [Lazy
  Load](https://wordpress.org/plugins/lazy-load/) plugin.
- Bug Fix: Photon: Fix warped images with un- or under-specified dimensions.
- Bug Fix: Photon: Fix warped images with pre-photonized URLs; don't try to
  photonize them twice.
- Bug Fix: Infinite Scroll: Check a child theme's parent theme for infinite
  scroll support.
- Bug Fix: Infinite Scroll: Correct a bug with archives that resulted in posts
  appearing on archives that they didn't belong on.
- Bug Fix: Publicize: Send the correct shortlink to Twitter (et al.) if your
  site uses a shortener other than wp.me.
- Bug Fix: Sharing: Improved theme compatibility for the Google+ button.
- Bug Fix: Notifications: Use locally-installed Javascript libraries if
  available.

## [2.0] - 2012-11-08

- Enhancement: Publicize: Connect your site to popular social networks and
  automatically share new posts with your friends.
- Enhancement: Post By Email: Publish posts to your blog directly from your
  personal email account.
- Enhancement: Photon: Images served through the global WordPress.com cloud.
- Enhancement: Infinite Scroll: Better/faster browsing by pulling the next set
  of posts into view automatically when the reader approaches the bottom of the
  page.
- Enhancement: Open Graph: Provides more detailed information about your posts
  to social networks.
- Enhancement: JSON API: New parameters for creating and viewing posts.
- Enhancement: Improved compatibility for the upcoming WordPress 3.5.
- Bug Fix: Sharing: When you set your sharing buttons to use icon, text, or
  icon + text mode, the Google+ button will display accordingly.
- Bug Fix: Gravatar Profile Widget: Allow basic HTML to be displayed.
- Bug Fix: Twitter Widget: Error handling fixes.
- Bug Fix: Sharing: Improved theme compatibility
- Bug Fix: JSON API: Fixed error when creating some posts in some versions of
  PHP.

## 1.9.2 - 2012-10-29

- Bug Fix: Only sync options on upgrade once.

## [1.9.1] - 2012-10-29

- Enhancement: Notifications feature is enabled for logged-out users when the
  module is active & the toolbar is shown by another plugin.
- Bug Fix: Use proper CDN addresses to avoid SSL cert issues.
- Bug Fix: Prioritize syncing comments over deleting comments on
  WordPress.com. Fixes comment notifications marked as spam appearing to be
  trashed.

## [1.9] - 2012-10-26

- Enhancement: Notifications: Display Notifications in the toolbar and support
  reply/moderation of comment notifications.
- Enhancement: Mobile Push Notifications: Added support for mobile push
  notifications of new comments for users that linked their accounts to
  WordPress.com accounts.
- Enhancement: JSON API: Allows applications to send API requests via
  WordPress.com (see [the docs](http://developer.wordpress.com/docs/api/) )
- Enhancement: Sync: Modules (that require the data) sync full Post/Comment to
  ensure consistent data on WP.com (eg Stats)
- Enhancement: Sync: Improve syncing of site options to WP.com
- Enhancement: Sync: Sync attachment parents to WP.com
- Enhancement: Sync: Add signing of WP.com user ids for Jetpack Comments
- Enhancement: Sync: Mark and obfuscate private posts.
- Enhancement: Privacy: Default disable enhanced-distribution and json-api
  modules if site appears to be private.
- Enhancement: Custom CSS: allow applying Custom CSS to mobile theme.
- Enhancement: Sharing: On HTTPS pageloads, load as much of the sharing embeds
  as possible from HTTPS URLs.
- Enhancement: Contact Form: Overhaul of the contact form code to fix
  incompatibilites with other plugins.
- Bug Fix: Only allow users with manage_options permission to enable/disable
  modules
- Bug Fix: Custom CSS: allow '/' in media query units; e.g.
  (-o-min-device-pixel-ratio: 3/2)
- Bug Fix: Custom CSS: leave comments alone in CSS when editing but minify on
  the front end
- Bug Fix: Sharing: Keep "more" pane open so Google+ Button isn't obscured
- Bug Fix: Carousel: Make sure the original size is used, even when it is
  exceedingly large.
- Bug Fix: Exclude iPad from Twitter on iPhone mobile browsing
- Bug Fix: Sync: On .org user role changes synchronize the change to .com
- Bug Fix: Contact Form: Fix a bug where some web hosts would reject mail from
  the contact form due to email address spoofing.

## 1.8.3 - 2012-10-23

- Bug Fix: Subscriptions: Fix a bug where subscriptions were not being sent
  from the blog.
- Bug Fix: Twitter: Fix a bug where the Twitter username was being saved as
  blank.
- Bug Fix: Fix a bug where Contact Form notification emails were not being
  sent.

## [1.8.2] - 2012-10-04

- Bug Fix: Subscriptions: Fix a bug where subscriptions were not sent for
  posts and comments written by some authors.
- Bug Fix: Widgets: Fix CSS that was uglifying some themes (like P2).
- Bug Fix: Widgets: Improve Top Posts and Pages styling.
- Bug Fix: Custom CSS: Make the default "Welcome" message translatable.
- Bug Fix: Fix Lithuanian translation.

## [1.8.1] - 2012-09-28

- Bug Fix: Stats: Fixed a bug preventing some users from viewing stats.
- Bug Fix: Mobile Theme: Fixed some disabled toolbar buttons.
- Bug Fix: Top Posts widget: Fixed a bug preventing the usage of the Top Posts
  widget.
- Bug Fix: Mobile Theme: Fixed a bug that broke some sites when the
  Subscriptions module was not enabled and the Mobile Theme module was enabled.
- Bug Fix: Mobile Theme: Made mobile app promos in the Mobile Theme footer
  opt-in.
- Bug Fix: Twitter Widget: A fix to prevent malware warnings.
- Bug Fix: Mobile Theme: Fixed a bug that caused errors for some users with
  custom header images.

## [1.8] - 2012-09-27

- Enhancement: Mobile Theme: Automatically serve a slimmed down version of
  your site to users on mobile devices.
- Enhancement: Multiuser: Allow multiple users to link their accounts to
  WordPress.com accounts.
- Enhancement: Custom CSS: Added support for object-fit, object-position,
  transition, and filter properties.
- Enhancement: Twitter Widget: Added Follow button
- Enhancement: Widgets: Added Top Posts and Pages widget
- Enhancement: Mobile Push Notifications: Added support for mobile push
  notifications on new comments.
- Enhancement: VideoPress: Shortcodes now support the HD option, for default
  HD playback.
- Bug Fix: Twitter Widget: Fixed tweet permalinks in the Twitter widget
- Bug Fix: Custom CSS: @import rules and external images are no longer
  stripped out of custom CSS
- Bug Fix: Custom CSS: Fixed warnings and notices displayed in debug mode
- Bug Fix: Sharing: Fixed double-encoding of image URLs
- Bug Fix: Sharing: Fix Google +1 button HTML validation issues (again :))
- Bug Fix: Gravatar Profile Widget: Reduce size of header margins

## [1.7] - 2012-08-23

- Enhancement: CSS Editor: Customize your site's design without modifying your
  theme.
- Enhancement: Comments: Submit the comment within the iframe. No more full
  page load to jetpack.wordpress.com.
- Enhancement: Sharing: Share counts for Twitter, Facebook, LinkedIn
- Enhancement: Sharing: Improve styling
- Enhancement: Sharing: Add support for ReCaptcha
- Enhancement: Sharing: Better extensability through filters
- Enhancement: Widgets: Twitter: Attempt to reduce errors by storing a long
  lasting copy of the data. Thanks, kareldonk :)
- Regression Fix: Sharing: Properly store and display the sharing label
  option's default value.
- Bug Fix: Contact Form: remove worse-than-useless nonce.
- Bug Fix: Subscriptions: remove worse-than-useless nonce.
- Bug Fix: Sharing: Don't show sharing buttons twice on attachment pages.
- Bug Fix: Sharing: Increase width of Spanish Like button for Facebook.
- Bug Fix: Sharing: Use the correct URL to the throbber.
- Bug Fix: Stats: Fix notice about undefined variable $alt
- Bug Fix: Subscriptions: Make Subscriptions module obey the settings of the
  Settngs -> Discussion checkboxes for Follow Blog/Comments
- Bug Fix: Shortcodes: VideoPress: Compatibility with the latest version of
  VideoPress
- Bug Fix: Shortcodes: Audio: Include JS File for HTML5 audio player
- Bug Fix: Hovercards: Improve cache handling.
- Bug Fix: Widgets: Gravatar Profle: Correctly display service icons in edge
  cases.
- Bug Fix: Widgets: Gravatar Profle: Prevent ugly "flash" of too-large image
  when page first loads on some sites
- Bug Fix: Carousel: CSS Compatibility with more themes.

## 1.6.1 - 2012-08-04

- Bug Fix: Prevent Fatal error under certain conditions in sharing module
- Bug Fix: Add cachebuster to sharing.css
- Bug Fix: Disable via for Twitter until more robust code is in place

## [1.6] - 2012-08-02

- Enhancement: Carousel: Better image resolution selection based on available
  width/height.
- Enhancement: Carousel: Load image caption, metadata, comments, et alii when
  a slide is clicked to switch to instead of waiting.
- Enhancement: Carousel: Added a "Comment" button and handling to scroll to
  and focus on comment textarea.
- Enhancement: Widgets: Facebook Likebox now supports a height parameter and a
  better width parameter.
- Enhancement: Widgets: Better feedback when widgets are not set up properly.
- Enhancement: Shortcodes: Google Maps shortcode now supports percentages in
  the width.
- Enhancement: Shortcodes: Update Polldaddy shortcode for more efficient
  Javascript libraries.
- Enhancement: Shortcodes: Youtube shortcode now has playlist support.
- Enhancement: Add Gravatar Profile widget.
- Enhancement: Update Sharedaddy to latest version, including Pinterest
  support.
- Enhancement: Retinize Jetpack and much of WordPress.
- Bug Fix: Shortcodes: Fix Audio shortcode color parameter and rename encoding
  function.
- Bug Fix: Shortcodes: Don't output HTML 5 version of the Audio shortcode
  because of a bug with Google Reader.
- Bug Fix: Jetpack Comments: Don't overlead the addComments object if it
  doesn't exist. Fixes spacing issue with comment form.
- Bug Fix: Contact Form: If send_to_editor() exists, use it. Fixes an IE9 text
  area issue.

## [1.5] - 2012-07-31

- Enhancement: Add Gallery Carousel feature
- Note: the Carousel module bundles http://fgnass.github.com/spin.js/ (MIT
  license)

## 1.4.2 - 2012-06-20

- Bug Fix: Jetpack Comments: Add alternative Javascript event listener for
  Internet 8 users.
- Enhancement: Remove more PHP 4 backwards-compatible code (WordPress
  andJetpack only support PHP 5).
- Enhancement: Remove more WordPress 3.1 and under backwards-compatible code.

## 1.4.1 - 2012-06-15

- Bug Fix: Jetpack Comments / Subscriptions: Add checkboxes and logic control
  for the Subscription checkboxes.

## [1.4] - 2012-06-14

- Enhancement: Add Jetpack Comments feature.
- Bug Fix: Sharing: Make the sharing_label translatable.
- Bug Fix: Sharing: Fixed the file type on the LinkedIn graphic.
- Bug Fix: Sharing: Fixes for the Faceboox Like button language locales.
- Bug Fix: Sharing: Updates for the "more" button when used with touch screen
  devices.
- Bug Fix: Sharing: Properly scope the More button so that multiple More
  buttons on a page behave properly.
- Bug Fix: Shortcodes: Update the YouTube and Audio shortcodes to better
  handle spaces in the URLs.
- Bug Fix: Shortcodes: Make the YouTube shortcode respect embed settings in
  Settings -> Media when appropriate.
- Bug Fix: Shortcodes: Removed the Slide.com shortcode; Slide.com no longer
  exists.
- Bug Fix: Shortcodes: Match both http and https links in the [googlemaps]
  shortcode.
- Bug Fix: After the Deadline: Code clean up and removal of inconsistencies.

## 1.3.4 - 2012-05-24

- Bug Fix: Revert changes to the top level menu that are causing problems.

## 1.3.3 - 2012-05-22

- Bug Fix: Fix notices caused by last update

## 1.3.2 - 2012-05-22

- Bug Fix: Fix Jetpack menu so that Akismet and VaultPress submenus show up.

## 1.3.1 - 2012-05-22

- Enhancement: Add a new widget, the Facebook Likebox
- Bug Fix: Sharing: Sharing buttons can now be used on custom post types.
- Bug Fix: Contact Forms: Make Contact Forms widget shortcode less aggressive
  about the shortcodes it converts.
- Bug Fix: Ensure contact forms are parsed correctly in text widgets.
- Bug Fix: Connection notices now only appear on the Dashboard and plugin
  page.
- Bug Fix: Connection notices are now dismissable if Jetpack is not network
  activated.
- Bug Fix: Subscriptions: Fix an issue that was causing errors with new
  BuddyPress forum posts.

## [1.3] - 2012-04-25

- Enhancement: Add Contact Forms feature. Formerly Grunion Contact Forms.
- Bug Fix: Tweak YouTube autoembedder to catch more YouTube URLs.
- Bug Fix: Correctly load the Sharing CSS files.

## 1.2.4 - 2012-04-06

- Bug Fix: Fix rare bug with static front pages

## [1.2.3] - 2012-04-05

- Enhancement: Twitter Widget: Expand t.co URLs
- Bug Fix: Various PHP Notices.
- Bug Fix: WordPress Deprecated `add_contextual_help()` notices
- Bug Fix: Don't display unimportant DB errors when processing Jetpack nonces
- Bug Fix: Correctly sync data during certain MultiSite cases.
- Bug Fix: Stats: Allow sparkline img to load even when there is a DB upgrade.
- Bug Fix: Stats: Replace "loading title" with post title regardless of type
  and status.
- Bug Fix: Stats: Avoid edge case infinite redirect for `show_on_front=page`
  sites where the `home_url()` conatins uppercase letters.
- Bug Fix: Subscriptions: Don't send subscriptions if the feature is turned
  off in Jetpack.
- Bug Fix: Subscriptions: Fix pagination of subscribers.
- Bug Fix: Subscriptions: Sync data about categories/tags as well to improve
  subscription emails.
- Bug Fix: Subscriptions: Better styling for the subscription success message.
- Bug Fix: Shortcodes: Support for multiple Google Maps in one post. Support
  for all Google Maps URLs.
- Bug Fix: Shortcodes: Improved support for youtu.be URLs
- Bug Fix: Shortcodes: Improved Vimeo embeds.
- Bug Fix: Sharing: Switch to the 20px version of Google's +1 button for
  consistency.
- Bug Fix: Sharing: Fix Google +1 button HTML validation issues.
- Bug Fix: Sharing: Disable sharing buttons during preview.
- Bug Fix: Spelling and Grammar: Properly handle proofreading settings.
- Bug Fix: Spelling and Grammar: Don't prevent post save when proofreading
  service is unavailable.

## [1.2.2] - 2011-12-06

- Bug Fix: Ensure expected modules get reactivated correctly during upgrade.
- Bug Fix: Don't send subscription request during spam comment submission.
- Bug Fix: Increased theme compatibility for subscriptions.
- Bug Fix: Remove reference to unused background image.

## [1.2.1] - 2011-11-18

- Bug Fix: Ensure Site Stats menu item is accessible.
- Bug Fix: Fixed errors displayed during some upgrades.
- Bug Fix: Fix inaccurate new modules "bubble" in menu for some upgrades.
- Bug Fix: Fix VaultPress detection.
- Bug Fix: Fix link to http://jetpack.com/faq/

## [1.2] - 2011-11-17

- Enhancement: Add Subscriptions: Subscribe to site's posts and posts'
  comments.
- Enhancement: Add Google Maps shortcode.
- Enhancement: Add Image Widget.
- Enhancement: Add RSS Links Widget.
- Enhancement: Stats: More responsive stats dashboard.
- Enhancement: Shortcodes: Google Maps, VideoPress
- Enhancement: Sharing: Google+, LinkedIn
- Enhancement: Enhanced Distribution: Added Jetpack blogs to
  https://en.wordpress.com/firehose/
- Bug Fix: Spelling and Grammar: WordPress 3.3 compatibility.
- Bug Fix: Translatable module names/descriptinos.
- Bug Fix: Correctly detect host's ability to make outgoing HTTPS requests.

## [1.1.3] - 2011-07-19

- Bug Fix: Increase compatibility with WordPress 3.2's new
  `wp_remote_request()` API.
- Bug Fix: Increase compatibility with Admin Bar.
- Bug Fix: Stats: Improved performance when creating new posts.
- Bug Fix: Twitter Widget: Fix PHP Notice.
- Bug Fix: Sharedaddy: Fix PHP Warning.
- Enhancement: AtD: Add spellcheck button to Distraction Free Writing screen.
- Translations: Added: Bosnian, Danish, German, Finnish, Galician, Croatian,
  Indonesian, Macedonian, Norwegian (Bokmål), Russian, Slovak, Serbian, Swedish
- Translations: Updated: Spanish, French, Italian, Japanese, Brazilian
  Portuguese, Portuguese

## [1.1.2] - 2011-07-06

- Bug Fix: Note, store, and keep fresh the time difference between the Jetpack
  site's host and the Jetpack servers at WordPress.com. Should fix all
  "timestamp is too old" errors.
- Bug Fix: Improve experience on hosts capable of making outgoing HTTPS
  requests but incapable of verifying SSL certificates. Fixes some
  "register_http_request_failed", "error setting certificate verify locations",
  and "error:14090086:lib(20):func(144):reason(134)" errors.
- Bug Fix: Better fallback when WordPress.com is experiencing problems.
- Bug Fix: It's Jetpack, not JetPack :)
- Bug Fix: Remove PHP Warnings/Notices.
- Bug Fix: AtD: JS based XSS bug. Props markjaquith.
- Bug Fix: AtD: Prevent stored configuration options from becoming corrupted.
- Bug Fix: Stats: Prevent missing old stats for some blogs.
- Bug Fix: Twitter Widget: Fix formatting of dates/times in PHP4.
- Bug Fix: Twitter Widget: Cache the response from Twitter to prevent "Twitter
  did not respond. Please wait a few minutes and refresh this page." errors.
- Enhancement: Slightly improved RTL experience. Jetpack 1.2 should include a
  much better fix.
- Enhancement: Sharedaddy: Improve localization for Facebook Like button.
- Enhancement: Gravatar Hovercards: Improved experience for Windows browsers.

## [1.1.1] - 2011-03-19

- Bug Fix: Improve experience on hosts capable of making outgoing HTTPS
  requests but incapable of verifying SSL certificates. Fixes most "Your Jetpack
  has a glitch. Connecting this site with WordPress.com is not possible. This
  usually means your site is not publicly accessible (localhost)." errors.
- Bug Fix: Sharedaddy: Fatal error under PHP4. Disable on PHP4 hosts.
- Bug Fix: Stats: Fatal error under PHP4. Rewrite to be PHP4 compatible.
- Bug Fix: Stats: Fatal error on some sites modifying/removing core WordPress
  user roles. Add sanity check.
- Bug Fix: Stats: Replace debug output with error message in dashboard widget.
- Bug Fix: Stats: Rework hook priorities so that stats views are always
  counted even if a plugin (such as Paginated Comments) bails early on
  template_redirect.
- Bug Fix: Identify the module that connot be activated to fatal error during
  single module activation.
- Bug Fix: `glob()` is not always available. Use `opendir()`, `readdir()`,
  `closedir()`.
- Bug Fix: Send permalink options to Stats Server for improved per post
  permalink calculation.
- Bug Fix: Do not hide Screen Options and Help links during Jetpack call to
  connect.
- Bug Fix: Improve readablitiy of text.
- Bug Fix: AtD: Correctly store/display options.
- Enhancement: Output more informative error messages.
- Enhancement: Improve CSS styling.
- Enhancement: Stats: Query all post types and statuses when getting posts for
  stats reports.
- Enhancement: Improve performance of LaTeX URLs be using cookieless CDN.

## [1.1] - 2011-03-09

- Initial release

[13.3]: https://wp.me/p1moTy-19qu
[13.2]: https://wp.me/p1moTy-15UC
[13.1]: https://wp.me/p1moTy-12e0
[13.0]: https://wp.me/p1moTy-10Xp
[12.9]: https://wp.me/p1moTy-YJA
[12.8]: https://wp.me/p1moTy-Xdz
[12.7]: https://wp.me/p1moTy-Wfx
[12.6]: https://wp.me/p1moTy-VLL
[12.5]: https://wp.me/p1moTy-Vab
[12.4]: https://wp.me/p1moTy-UQY
[12.3]: https://wp.me/p1moTy-Uk3
[12.2]: https://wp.me/p1moTy-Tzw
[12.1]: https://wp.me/p1moTy-TA2
[12.0]: https://wp.me/p1moTy-RGw
[11.9]: https://wp.me/p1moTy-RdX
[11.8]: https://wp.me/p1moTy-QEM
[11.7]: https://wp.me/p1moTy-Q9t
[11.6]: https://wp.me/p1moTy-PLI
[11.5]: https://wp.me/p1moTy-Ppq
[11.4]: https://wp.me/p1moTy-O5I
[11.3]: https://wp.me/p1moTy-M5i
[11.2]: https://wp.me/p1moTy-JYL
[11.1]: https://wp.me/p1moTy-Juo
[11.0]: https://wp.me/p1moTy-IbF
[10.9]: https://wp.me/p1moTy-EHd
[10.8]: https://wp.me/p1moTy-CTQ
[10.7]: https://wp.me/p1moTy-AMD
[10.6]: https://wp.me/p1moTy-AES
[10.5]: https://wp.me/p1moTy-Ax4
[10.4]: https://wp.me/p1moTy-AmR
[10.3]: https://wp.me/p1moTy-z9b
[10.2]: https://wp.me/p1moTy-yvR
[10.1]: https://wp.me/p1moTy-xYy
[10.0]: https://wp.me/p1moTy-xFA
[9.9]: https://wp.me/p1moTy-xc9
[9.8]: https://wp.me/p1moTy-vGp
[9.7]: https://wp.me/p1moTy-vpN
[9.6]: https://wp.me/p1moTy-vdU
[9.5]: https://wp.me/p1moTy-uSv
[9.4]: https://wp.me/p1moTy-tOv
[9.3]: https://wp.me/p1moTy-sgZ
[9.2]: https://wp.me/p1moTy-scn
[9.1]: https://wp.me/p1moTy-s0E
[9.0]: https://wp.me/p1moTy-rLy
[8.9]: https://wp.me/p1moTy-rAs
[8.8]: https://wp.me/p1moTy-rs2
[8.7]: https://wp.me/p1moTy-qiH
[8.6]: https://wp.me/p1moTy-pb1
[8.5]: https://wp.me/p1moTy-p00
[8.4]: https://wp.me/p1moTy-oPp
[8.3]: https://wp.me/p1moTy-nZT
[8.2]: https://wp.me/p1moTy-mVu
[8.1.1]: https://wp.me/p1moTy-lJT
[8.1]: https://wp.me/p1moTy-lJT
[8.0]: https://wp.me/p1moTy-lGH
[7.9.1]: https://wp.me/p1moTy-lHA
[7.9]: https://wp.me/p1moTy-lzt
[7.8]: https://wp.me/p1moTy-lvE
[7.7]: https://wp.me/p1moTy-log
[7.6]: https://wp.me/p1moTy-ljs
[7.5.3]: https://wp.me/p1moTy-k9A
[7.5.2]: https://wp.me/p1moTy-k9A
[7.5.1]: https://wp.me/p1moTy-k9A
[7.5]: https://wp.me/p1moTy-k9A
[7.4.1]: https://wp.me/p1moTy-kvz
[7.4]: https://wp.me/p1moTy-jgZ
[7.3.1]: https://wp.me/p1moTy-jgO
[7.3]: https://wp.me/p1moTy-ipR
[7.2.1]: https://wp.me/p1moTy-h7o
[7.2]: https://wp.me/p1moTy-foe
[7.1.1]: https://wp.me/p1moTy-foJ
[7.1]: https://wp.me/p1moTy-e9x
[7.0.1]: https://wp.me/p1moTy-eFX
[7.0]: https://wp.me/p1moTy-dqO
[6.9]: https://wp.me/p1moTy-cEZ
[6.8.1]: https://wp.me/p1moTy-d3t
[6.8]: https://wp.me/p1moTy-cee
[6.7]: https://wp.me/p1moTy-aEq
[6.6.1]: https://wp.me/p1moTy-aEt
[6.6]: https://wp.me/p1moTy-aa1
[6.5]: https://wp.me/p1moTy-a7U
[6.4.2]: https://wp.me/p1moTy-9pL
[6.4.1]: https://wp.me/p1moTy-9pc
[6.4]: https://wp.me/p1moTy-9md
[6.3.3]: https://wp.me/p1moTy-9n0
[6.3.2]: https://wp.me/p1moTy-96E
[6.3]: https://wp.me/p1moTy-8ag
[6.2.1]: https://wp.me/p1moTy-8am
[6.2]: https://wp.me/p1moTy-88v
[6.1.1]: https://wp.me/p1moTy-85t
[6.1]: https://wp.me/p1moTy-7Sj
[6.0]: https://wp.me/p1moTy-7xM
[5.9]: https://wp.me/p1moTy-7mW
[5.8]: https://wp.me/p1moTy-731
[5.7.1]: https://wp.me/p1moTy-7aS
[5.7]: https://wp.me/p1moTy-6FR
[5.6.1]: https://wp.me/p1moTy-6Jk
[5.6]: https://wp.me/p1moTy-6zt
[5.5.1]: https://wp.me/p1moTy-6Bd
[5.5]: https://wp.me/p1moTy-6rk
[5.4]: http://wp.me/p1moTy-67V
[5.3]: http://wp.me/p1moTy-5Xv
[5.2.1]: https://jetpack.com/?p=22686
[5.2]: https://jetpack.com/?p=22509
[5.1]: https://jetpack.com/?p=20888
[5.0]: http://wp.me/p1moTy-5hK
[4.9]: http://wp.me/p1moTy-4Rl
[4.8.2]: http://wp.me/p1moTy-4P0
[4.8.1]: http://wp.me/p1moTy-4N5
[4.8]: http://wp.me/p1moTy-4gA
[4.7.1]: http://wp.me/p1moTy-48Y
[4.7]: http://wp.me/p1moTy-46L
[4.6]: http://wp.me/p1moTy-40g
[4.5]: http://wp.me/p1moTy-3Kc
[4.4.2]: http://wp.me/p1moTy-3JR
[4.4.1]: http://wp.me/p1moTy-3JR
[4.4]: http://wp.me/p5U9nj-2Ow
[4.1]: http://wp.me/p1moTy-3jd
[4.0.4]: http://wp.me/p1moTy-3eT
[4.0.3]: http://wp.me/p1moTy-3hm
[4.0]: http://wp.me/p1moTy-3dL
[3.9.6]: http://wp.me/p1moTy-3bz
[3.9.5]: http://wp.me/p1moTy-3bz
[3.9.4]: http://wp.me/p1moTy-396
[3.9.3]: http://wp.me/p1moTy-396
[3.9.2]: http://wp.me/p1moTy-2Ei
[3.9]: http://wp.me/p1moTy-29R
[3.8.2]: http://wp.me/p1moTy-26v
[3.8.1]: http://wp.me/p1moTy-23V
[3.8.0]: http://wp.me/p1moTy-1VN
[3.7.2]: http://wp.me/p1moTy-1LB
[3.7.1]: http://wp.me/p1moTy-1LB
[3.7.0]: http://wp.me/p1moTy-1JB
[3.6]: http://wp.me/p1moTy-1ua
[3.5]: http://wp.me/p1moTy-1jF
[3.4.3]: http://wp.me/p1moTy-1jb
[3.4.2]: http://wp.me/p1moTy-1j6
[3.4]: http://wp.me/p1moTy-1fU
[3.3]: http://wp.me/p1moTy-1aF
[3.2]: http://wp.me/p1moTy-181
[3.1]: http://wp.me/p1moTy-129
[3.0]: http://wp.me/p1moTy-Wi
[2.9.3]: http://wp.me/p1moTy-U2
[2.9]: http://wp.me/p1moTy-RN
[2.8]: http://wp.me/p1moTy-Pd
[2.7]: http://wp.me/p1moTy-Mk
[2.6]: http://wp.me/p1moTy-KE
[2.5]: http://wp.me/p1moTy-xS
[2.4]: http://wp.me/p1moTy-wv
[2.3.5]: http://wp.me/p1moTy-vf
[2.3.4]: http://wp.me/p1moTy-uL
[2.3.3]: http://wp.me/p1moTy-uv
[2.3.2]: http://wp.me/p1moTy-uv
[2.3.1]: http://wp.me/p1moTy-t9
[2.3]: http://wp.me/p1moTy-rX
[2.2.5]: http://wp.me/p1moTy-p8
[2.2.4]: http://wp.me/p1moTy-oU
[2.2.3]: http://wp.me/p1moTy-oR
[2.2.1]: http://wp.me/p1moTy-ob
[2.2]: http://wp.me/p1moTy-ns
[2.1.1]: http://wp.me/p1moTy-ng
[2.1]: http://wp.me/p1moTy-m3
[2.0.4]: http://wp.me/p1moTy-lT
[2.0.3]: http://wp.me/p1moTy-lJ
[2.0.2]: http://wp.me/p1moTy-lu
[2.0.1]: http://wp.me/p1moTy-lc
[2.0]: http://wp.me/p1moTy-jg
[1.9.1]: http://wp.me/p1moTy-iC
[1.9]: http://wp.me/p1moTy-hC
[1.8.2]: http://wp.me/p1moTy-gI
[1.8.1]: http://wp.me/p1moTy-gx
[1.8]: http://wp.me/p1moTy-fV
[1.7]: http://wp.me/p1moTy-eq
[1.6]: http://wp.me/p1moTy-e0
[1.5]: http://wp.me/p1moTy-d7
[1.4]: http://wp.me/p1moTy-cz
[1.3]: http://wp.me/p1moTy-bq
[1.2.3]: http://wp.me/p1moTy-b4
[1.2.2]: http://wp.me/p1moTy-ax
[1.2.1]: http://wp.me/p1moTy-9H
[1.2]: http://wp.me/p1moTy-8x
[1.1.3]: http://wp.me/p1moTy-90
[1.1.2]: http://wp.me/p1moTy-8B
[1.1.1]: http://wp.me/p1moTy-8i
[1.1]: http://wp.me/p1moTy-7R
