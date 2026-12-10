=== Jetpack Stats ===
Contributors: automattic
Tags: stats, jetpack stats, analytics, site stats, traffic, visitors
Requires at least: 7.1
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Simple, yet powerful stats to grow your site. See your traffic, referrers, and top content at a glance — no data science required.

== Description ==

With Jetpack Stats, you don't need to be a data scientist to see how your site is performing. Get a clear, privacy-friendly picture of your traffic right inside your WordPress dashboard.

Jetpack Stats is a standalone plugin — you can run it on its own, without installing the full Jetpack plugin.

**Tried and true visitor stats to help you understand your audience**

Explore real-time data on visitors, likes, and comments. Get detailed insights on the referrers that bring traffic to your site. Discover what countries your visitors are coming from. Measure link clicks, video plays, and file downloads within your site.

**See what's working with content performance metrics**

Discover your top performing posts & pages. See who is creating the most popular content on your team with our author metrics. Easily keep track of your content creation habits & trends over the years. View weekly and yearly trends with 7-day Highlights and Year in Review. Understand where your visitors are coming from with UTM tracking.

**Engage with your subscribers and view your social reach**

See your WordPress & Email subscribers, and follow them back to build your community. Connect Jetpack Social to popular social networks and see your total follower counts. See what popular social networks your content is being shared to the most.

**Third-party integrations to keep you growing**

Promote content to millions of WordPress and Tumblr users directly from Stats using Blaze. Easily see orders, refunds, shipping, and other product trends as a WooCommerce customer. Monitor ads displayed & keep track of earnings when using Jetpack Ads.

**Keeping personal data secure**

Jetpack Stats gives you a powerful WordPress analytics tool that respects your visitors' privacy, allowing you to gain valuable insights while maintaining GDPR compliance.

== Installation ==

= Automated installation =

1. Go to the Plugins screen in your WordPress admin and click "Add New".
2. Search for "Jetpack Stats" and click "Install Now".
3. Activate the plugin through the Plugins screen.
4. Connect your site to a WordPress.com account when the plugin asks you to. Stats cannot collect data before this step is complete.
5. Go to the Stats tab.

= Manual installation =

1. Upload the plugin files to the `/wp-content/plugins/jetpack-stats` directory, or install the .zip file through the Plugins screen in your WordPress admin.
2. Activate the plugin through the Plugins screen.
3. Connect your site to a WordPress.com account when the plugin asks you to.
4. Go to the Stats tab.

== Frequently Asked Questions ==

= How do I configure Jetpack Stats? =

Simply install the plugin and go to the Stats tab. It's that simple. If you need more help, check out [this support article](https://jetpack.com/support/jetpack-stats/).

= Do I need the full Jetpack plugin to use Jetpack Stats? =

No. Jetpack Stats is a standalone plugin and works on its own. If you already run the full Jetpack plugin, Stats works there too — you don't need both, and running both will not create duplicate menus.

= Does Jetpack Stats integrate with Google Analytics? =

Yes! You can use both on your WordPress installation. The benefit of using Jetpack Stats is that you can see a snapshot of your blog's activity directly from your dashboard. If you want to use another analytics service to give you additional in-depth information, you can certainly do so.

= With Stats, can I view visitors by country? =

Yes! Jetpack Stats will show you a heatmap of exactly where in the world your site has been receiving its visitors from.

= Does Stats honor DNT requests? =

Do Not Track (DNT) is a feature in web browsers and websites that asks advertisers and other web software providers not to track individuals' browsing habits. As a site owner, you can configure Jetpack Stats to honor requests from visitors who have DNT enabled, and prevent tracking of their activity (i.e., post and page views) with an easy-to-add snippet.

= Through Stats, can I see who viewed individual posts? =

No. Any piece of data explicitly identifying a specific user (IP address, WordPress.com ID, WordPress.com username, etc.) is not visible to the site owner when using Jetpack Stats, so you won't be able to see which specific users or accounts viewed a particular post.

= Can I download my site stats? =

You can click the title of each feature on your stats page, and scroll to the bottom of that feature to download your stats. Simply click on the "Download data as CSV" link, and download the file to your computer.

= What external services does Jetpack Stats use? =

This plugin relies on WordPress.com, a service operated by Automattic, to record visits and generate the reports shown in the Stats dashboard. The plugin does not work without it.

It connects to the following external services:

**WordPress.com connection API (`https://jetpack.wordpress.com`)**

* What it does: registers your site with WordPress.com and links it to your WordPress.com account. The view tracking, the reporting API and the data sync do not work without it. The dashboard interface is the exception: it loads before the site is connected, so that the plugin can offer you the connection.
* Data sent: when the site is registered, its address, home address, name, language, time zone, the path of the WordPress installation on the server, the date the site was created, the Stats site ID if the site already has one, the versions of the bundled Jetpack packages, the version of the Jetpack plugin if the site has that plugin, the plugins that use the Jetpack connection, the email address and user ID of the administrator who starts the connection, one-time secrets that WordPress.com uses to check the request, and either the WordPress.com user ID of that administrator or, if they have no connected WordPress.com account, a random identifier that is also kept in a `tk_ai` cookie in their browser. To approve the connection, your browser goes to this host with your WordPress user name and email address, the name, address and icon of the site, and the role you connect with. Your site then exchanges an authorization code for the tokens that sign all later requests. Disconnecting the site, or removing a user from the connection, also sends a request to this host.
* When: when you connect the site, when you approve the connection with your WordPress.com account, when you disconnect the site or remove a user from the connection, and once a day when the plugin makes sure that it can still reach WordPress.com over a secure connection.

**WordPress.com view-tracking pixel (`https://pixel.wp.com/g.gif`)**

* What it does: records a page view each time a visitor loads a page on your site. Once a day, a scheduled task also uses this address to report the state of your site, so that WordPress.com can keep the service working with the software your site runs.
* Data sent: for a page view, the page viewed, the referring URL, the visitor's IP address, the user agent, and your site ID. For the daily report, your WordPress and PHP versions, whether the site is public, whether it is served over HTTPS, whether it can reach WordPress.com over a secure connection, the site language and character set, whether the site is part of a network, the names of the active plugins and must-use plugins, the size of the uploads folder, the first two groups of digits of the server IP address, the versions of the bundled Jetpack packages, the plugins that use the Jetpack connection, and whether the plugin found a problem with the connection. Your visitors are not part of the daily report.
* When: a page view is recorded on every front-end page view. The daily report is sent by a scheduled task, and not more than once every 23 hours.

**WordPress.com measurement script (`https://stats.wp.com/e-{year}.js`)**

* What it does: loads the small JavaScript file that sends the view-tracking request above from the visitor's browser.
* Data sent: no data is sent when the file is downloaded; it is a static script served from Automattic's CDN.
* When: on every front-end page view.

**WordPress.com reporting API (`https://public-api.wordpress.com`)**

* What it does: returns the aggregated statistics displayed in your Stats dashboard.
* Data sent: your site ID and the report parameters (date ranges, metric requested). Requires an authenticated WordPress.com connection.
* When: whenever you open the Stats dashboard or load a report.

**WordPress.com Sync (`https://public-api.wordpress.com`)**

* What it does: keeps a copy of your site's content and settings on WordPress.com. The reports need it to show post titles, authors and categories, and the service needs it to know how your site is set up. If your site cannot use this address, the same data goes to `https://jetpack.wordpress.com/xmlrpc.php` instead.
* Data sent: your posts, pages, other post types and media, with their text, authors, categories, tags and publication state; your comments, with the name, email address and website that the commenter gave; your users, with their user names, email addresses, display names, roles and permissions, but never their passwords; your site settings, menus and theme; and the list of plugins and themes on the site with their versions and available updates.
* When: continuously, as content and settings change, and in full when the site connects or when WordPress.com has to rebuild its copy.

**WordPress.com dashboard assets (`https://widgets.wp.com/odyssey-stats/`)**

* What it does: serves the JavaScript, styles, and icons that render the Stats dashboard interface in your WordPress admin.
* Data sent: no personal data; these are static front-end assets served from Automattic's CDN.
* When: whenever you open the Stats dashboard.

**WordPress.com Tracks (`https://stats.wp.com/w.js` and `https://pixel.wp.com/t.gif`)**

* What it does: records how people who can open the plugin screens use them, so that Automattic can improve the plugin. This is separate from your site statistics.
* Data sent: the name of the action taken, your site ID, your WordPress.com user ID and username, the browser user agent, the browser language, and the IP address of the request. If the person is not connected to a WordPress.com account, a random identifier is used in place of the user ID and username, and it is stored in a `tk_ai` cookie in their browser.
* When: only while a logged-in user with access to the plugin screens uses them in the WordPress admin. You control who has that access through the Stats settings. Nothing is recorded for your site visitors.

This plugin requires a connection to a WordPress.com account. Until that connection is complete, no data is collected and no reports are available.

Service terms: [Terms of Service](https://automattic.com/tos/)
Service privacy policy: [Privacy Policy](https://automattic.com/privacy/)

= Where can I find the source code? =

Jetpack Stats is developed in the open. The plugin, every bundled `automattic/jetpack-*` package, and the build tools that produce the released package are all in the Jetpack monorepo:

* Plugin source: [Automattic/jetpack/projects/plugins/stats](https://github.com/Automattic/jetpack/tree/trunk/projects/plugins/stats)
* Stats collection and reporting: [projects/packages/stats](https://github.com/Automattic/jetpack/tree/trunk/projects/packages/stats)
* Stats dashboard integration: [projects/packages/stats-admin](https://github.com/Automattic/jetpack/tree/trunk/projects/packages/stats-admin)
* Monorepo and build tools: [Automattic/jetpack](https://github.com/Automattic/jetpack)

The dashboard interface itself is a React application called Odyssey Stats. It is served as a prebuilt bundle from `widgets.wp.com`, and its source is in a second public repository:

* Odyssey Stats application: [Automattic/wp-calypso/apps/odyssey-stats](https://github.com/Automattic/wp-calypso/tree/trunk/apps/odyssey-stats)
* Shared Stats interface it is built from: [Automattic/wp-calypso/client/my-sites/stats](https://github.com/Automattic/wp-calypso/tree/trunk/client/my-sites/stats)
* Repository and build tools: [Automattic/wp-calypso](https://github.com/Automattic/wp-calypso)

To build the plugin from source, follow the instructions in the monorepo [development guide](https://github.com/Automattic/jetpack/blob/trunk/docs/development-environment.md).

== Screenshots ==

1. The Traffic dashboard — views and visitors over time, with your most viewed posts & pages and top referrers.
2. A world heatmap showing where your visitors come from, plus UTM campaigns and link clicks.
3. Insights — all-time stats, your most popular day and hour, and a year of posting activity.
4. Stats for a single post — views, likes, and comments, with daily trends.

== Changelog ==
### 2.0.0 - 2026-12-10
#### Security
- Stats: Hide subscriber email addresses from users who can view Stats but are not admins, and commenter email addresses from those who also cannot moderate comments.
- Stats: Limit subscriber data to subscriber counts, so users who can view Stats cannot read the subscriber list.

#### Added
- Add Stats v2 and its WooCommerce section, off until the site opts in, as the Jetpack plugin does.
- Connection: Add a Connected view to the Users page listing users with a linked WordPress.com account.
- Connection: Note that moving a Jetpack plan is an additional step when transferring connection ownership, and link to the support doc on transferring a plan.
- Connection: Show connection errors on the Connectors card, and keep showing the connection owner when their account connection breaks.
- Connection: Tell administrators when the connection owner is no longer an administrator, and let them take over the connection where the site allows it.
- Connection: Transfer connection ownership to another administrator without leaving your site.
- Connection: Transfer connection ownership to another connected administrator from the Connectors page.
- My Jetpack: Add an Available filter to the Features list.
- My Jetpack: Add catalog-controlled Pro offers and preserve existing plan management.
- My Jetpack: Recognize Jetpack Pro subscriptions and licenses.
- Premium Analytics: Add a bar chart of views by device over time to the Devices widget, with the previous period's total beside each bar. Stacked bar tooltips, such as Requests by source, now end with a Total row. Chart tooltips in narrow cards now shorten their dates and stay inside the card instead of adding a scrollbar.
- Premium Analytics: Add a dismissible Upgrade to Parse.ly card at the foot of the Traffic tab.
- Premium Analytics: Add a Last 3 years period to the date menu, charted by years, so traffic can be compared year by year without picking a custom range.
- Premium Analytics: Add an Arrange tabs option to the Stats v2 page options menu, to reorder the tabs and choose the one that opens first.
- Premium Analytics: Add an Items sold widget to the WooCommerce analytics dashboard.
- Premium Analytics: Add a time-since-send control to the opens and clicks charts on the post page's email tabs: the first 24 hours by the hour, the first week or 30 days by the day, or all time by the month.
- Premium Analytics: Add a zoom-out button beside the date arrows that returns to the period a chart was zoomed in from.
- Premium Analytics: Add Download CSV to the Devices and Top platforms cards.
- Premium Analytics: Add Download CSV to the post, video and email detail cards.
- Premium Analytics: Add Download CSV to the Traffic summary card.
- Premium Analytics: Add Download CSV to the Views over years, Monthly posting activity and Subscriber summary cards.
- Premium Analytics: Add Items sold to the Store performance metrics.
- Premium Analytics: Add previous and next arrows beside the date range picker that step the range by its own length, as classic Stats does.
- Premium Analytics: Add Tags and Categories tabs to the Tags & categories report, and open the matching tab from the widget's View all.
- Premium Analytics: Let a click on a point or bar in the WooCommerce tab charts set the dashboard to that period, and open the previous period for a click on a previous-period point or bar in any chart.
- Premium Analytics: Let the Top tags & categories widget show only tags or only categories.
- Premium Analytics: Offer a quarterly interval in the Traffic summary and the WooCommerce tab on ranges of a year or longer.
- Premium Analytics: Offer a yearly chart interval on any date range that covers three calendar years.
- Premium Analytics: Open the WooCommerce tab on a disconnected store set to report from its own data.
- Premium Analytics: Reload the analytics dashboard once when part of it fails to load after an update, instead of showing an error. WordPress.com sites only.
- Site Health: Add Jetpack connection details to the Info tab and the copied site info report.

#### Changed
- Abilities: Make the Stats abilities available to AI agents by default. Return false from the jetpack_wp_abilities_enabled filter in an mu-plugin to turn them off.
- Connection: Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection.
- Connection: Link the connection owner's name on the Connectors card to their profile, and update the card without reloading the page when a non-owner disconnects their account.
- Connection: Offer to transfer ownership when deleting the connection owner from the Users screen.
- Connection: Show a clear message when connecting the site to WordPress.com from the Connectors card fails, instead of WordPress.com's raw error text.
- Connection: Use one wording across My Jetpack and the Connectors screen for the consent notice shown before connecting, for Offline Mode, and for the ownership lock.
- Connection: When disconnecting the site from the Connectors card, list the plugins that will stop working and link to help.
- Dashboard: Switch between My Jetpack and the Stats dashboard without a page load.
- Explain in the Visitor consent settings that views may drop once Stats follows visitor consent.
- General: Update minimum WordPress version to 7.1, tested up to 7.2.
- Hide the WooCommerce tab on self-hosted stores.
- Leave a bar chart column empty when its value is zero, instead of drawing a thin bar that looks like a small count.
- Load the Stats page faster.
- Make view counts easier to compare across the heatmaps, so quiet periods can be told apart instead of sharing one pale shade, and mark months the data does not yet fill.
- Mark the keyboard-selected bar in the My Jetpack stats chart with a focus ring that shows on any bar color.
- My Jetpack: Call the header's connection panel and its button "Jetpack Connection", without repeating it in the button's name during a connection error.
- My Jetpack: Connect a WordPress.com account from feature cards that need one. Show feature states through switches or buttons instead of redundant Active or Inactive badges, and show host restrictions below descriptions. Leave features out of Available when their only action is an install you cannot make.
- My Jetpack: Highlight expiring and expired plans in the account panel under your avatar, list them first with a renew link, and show other plans as active until their renewal date.
- My Jetpack: Keep focus on pricing tooltip icons when they open, announce their content to screen readers, and show a focus ring after clicking them.
- My Jetpack: Leave the recommendation to install or activate plugins included in a bundle plan out of the Jetpack menu notification badge.
- My Jetpack: Line up notices with the cards below them, and drop the grey background behind the Features grid and list buttons.
- My Jetpack: On sites with Jetpack Pro, replace "Purchase a plan" with "Upgrade to Complete", which goes straight to checkout.
- My Jetpack: On the Features tab, keep a plugin's switch busy until its card is up to date after a failed change, or after any change on sites that also run Jetpack.
- My Jetpack: Open supported Modules links in Features when Jetpack is active.
- My Jetpack: Open the Jetpack Connection details on the Connectors screen from the header's Manage connection link.
- My Jetpack: Refresh Pro availability while preserving existing offers.
- My Jetpack: Remember whether you last picked the grid or the list layout on the Features tab, and open the tab in that layout next time.
- My Jetpack: Remove the Features link from the footer, since the header already links to it.
- My Jetpack: Return to the license screen after you connect your account from "Activate a license", and show the WordPress.com connection screen made for your site's plugins.
- My Jetpack: Return to the page you were on after you connect your account or restore the connection from the header, and show the WordPress.com connection screen made for your site's plugins.
- My Jetpack: Show a Features tab in place of the Products tab.
- My Jetpack: Show product cards flat, without a drop shadow.
- My Jetpack: Show the avatar and connection status control in the header by default, with access to connection and plan details.
- My Jetpack: Show the Features page on sites in Offline Mode, without connecting to WordPress.com.
- My Jetpack: Show the stats chart tooltip on the dark WordPress design system tooltip surface.
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from the Features tab.
- My Jetpack: Stop asking to connect a WordPress.com account when nothing in use needs one.
- My Jetpack: Turn a module on once Install Jetpack or Activate Jetpack on its card finishes setup.
- My Jetpack: When deactivating features in bulk, name the plugins that were deactivated with them.
- Premium Analytics: Draw the text inside dashboard widgets at 14px, as classic Stats did, with headline figures in bold, so lists and figures are easier to read.
- Premium Analytics: Drop the "N more" count below the Latest subscribers list.
- Premium Analytics: Explain the mark beside a post published in the selected period in a Top pages tooltip.
- Premium Analytics: Hide the Subscribers tab in Stats v2, since its Newsletter feature needs the Jetpack plugin.
- Premium Analytics: Hide the WooCommerce tab on WooCommerce versions older than 7.5, which do not store the order dates the tab needs.
- Premium Analytics: Load Stats v2 sooner when it is opened from the admin menu.
- Premium Analytics: Load the All-time stats and Most popular day widgets faster by skipping the share counts they never show.
- Premium Analytics: Move the Stats v2 settings from a dashboard tab to their own page, reached from the page options menu.
- Premium Analytics: Name the post detail traffic tab and the highlights and views cards for the content type, such as Product traffic.
- Premium Analytics: Open a page's own report, /report/page/<id>, from the Top posts & pages card and the Posts & pages report.
- Premium Analytics: Open post and video reports on the date range of the page that linked to them.
- Premium Analytics: open the Top posts and the other Traffic lists tall enough to show ten entries by default.
- Premium Analytics: Remove the feedback banner and menu option from the new Stats once classic Stats is retired.
- Premium Analytics: Rename the Stats v2 page options menu to Stats options, and show it on the report, connect and upgrade pages so Settings can be reached from every page.
- Premium Analytics: Serve the author page from /report/author/<id>; the old /author/<id> address redirects.
- Premium Analytics: Show exact figures in single-figure widgets, shortening them only where they would be clipped.
- Premium Analytics: Show the first Stats v2 widgets sooner.
- Premium Analytics: Show the selected section tab in the design system colors instead of the admin theme color.
- Premium Analytics: Show the Stats v2 dashboard widgets sooner.
- Premium Analytics: Show the Top locations views as one-click toggles instead of a dropdown.
- Premium Analytics: Show the view options of Top pages, Top platforms, Latest emails sent, All-time traffic and Views over years as one-click toggles instead of a dropdown.
- Premium Analytics: Use the Stats script for WooCommerce store tracking on sites not hosted on WordPress.com, so a pageview no longer adds an uncached request to the site.
- Premium Analytics: Word the Stats welcome dialog and tour for sites that never used the old Stats.
- Replace the classic Stats page with the new Stats. The Stats menu and old Stats links now open the new Stats.
- Safe Mode: Show the Jetpack Safe Mode admin bar item while the choice is still pending, style it on the front end of the site too, and have it open My Jetpack from Jetpack pages that can't show the Safe Mode screen.
- Stats: Mark the jetpack-stats/update-settings ability as destructive, since it overwrites the saved Stats settings.
- Stats v2: Let the number of dashboard columns follow the width of the page, up to six.
- Stats widget: show a skeleton of the widget while it loads, in place of the spinner.
- Stop counting visitors who have not allowed statistics cookies on sites that run the WP Consent API.
- Update package dependencies.
- Update TOS links

#### Removed
- Settings: Remove the WordPress.com Reader "Show post views for this site" setting, which no longer has any effect.

#### Fixed
- Charts: Name a month the date range cuts by its days in the Post views, Video and Author performance tooltips.
- Charts: Name a whole month by its month and year in tooltips, not by its first day.
- Charts: Wait for a chart's size before drawing it, so charts and their legends no longer jump into place as a page loads.
- Connection: Explain why connecting the site failed instead of showing a raw or generic error.
- Connection: Fix reconnecting your WordPress.com account so it no longer disconnects other users and clears the broken-connection notice on the first attempt.
- Connection: Fix the Safe Mode window in My Jetpack opening empty, with no choices.
- Connection: Keep a Safe Mode screen left open, for example in another tab, from disconnecting a site that is no longer in Safe Mode.
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com.
- Connection: Keep the site's https URLs when they are reported to WordPress.com during command-line cron or WP-CLI runs.
- Connection: Let a second administrator fix a broken connection owner by connecting their own account, which makes them the new owner.
- Connection: Let users without admin access reconnect their own broken account from the connection error notice.
- Connection: Say a firewall or security plugin may be blocking the connect request when it answers with its own page, instead of suggesting to deactivate plugins.
- Connection: Show clearer messages when the connect request to your site fails, for example because its REST API is disabled or a PHP error broke the response.
- Connection: Show connection owner names containing characters like & correctly.
- Connection: Stop showing a connection error notice for a request signature mismatch, which reconnecting rarely fixes.
- Connection: Stop Site Health from showing spurious connection failures — remove the redundant outbound HTTP/HTTPS checks, and no longer prompt a reconnect when the WordPress.com connection test is inconclusive.
- Connection: Stop users who cannot set up the site connection from becoming the connection owner when the owner's connection is missing.
- Connection: Translate the Connectors card's text on sites that don't use English.
- Count visitors who allowed statistics when a performance plugin delays the WP Consent API script.
- Count visitors who have not made a consent choice on opt-out sites when a performance plugin delays the WP Consent API script.
- Declare support for the WP Consent API, so its Site Health check no longer lists Jetpack Stats as not conforming.
- Fix the Stats dashboard failing to load on WordPress 7.2.
- Footer: Show the Features link to administrators only.
- Format numbers in the site's full locale, so Traditional Chinese sites read 萬 instead of 万.
- Let the pointer take over from the arrow keys in the stats chart, instead of flickering between the hovered and selected bars.
- My Jetpack: Announce the same connection status on the header's account button as in its panel, and read that status first when the panel opens from the keyboard.
- My Jetpack: Ask for a user connection on the Overview connection card as soon as a plugin that needs one is switched on, without a reload.
- My Jetpack: Bring the first Features results into view after changing the filter or search while scrolled down.
- My Jetpack: Don't install a product's plugin when plugin installs are turned off or the user can't install plugins.
- My Jetpack: Explain why a Jetpack Pro license can't be activated on a site.
- My Jetpack: Fill checked checkboxes in the Features list with the selected filter's color, show their focus ring only for keyboard focus, and show one focus ring per control instead of two.
- My Jetpack: Fix a fatal error when activating Jetpack Stats beside an older Jetpack plugin.
- My Jetpack: Fix oversized text and buttons in notices.
- My Jetpack: Fix the layout of the connection screen for right-to-left languages.
- My Jetpack: Fix the Learn more, Manage and Connect buttons on recommendation cards, which did nothing.
- My Jetpack: Fix the Overview showing a product's old status after a feature is switched on or off on the Features tab.
- My Jetpack: Fix the Security and Growth filters on the Features tab showing no features.
- My Jetpack: Give each purchase page a heading for screen readers.
- My Jetpack: Give the connection screen a heading for screen readers.
- My Jetpack: Hide other plugins' notices while the setup screen is open, and stop the full-screen layout breaking when another plugin adds an admin body class first.
- My Jetpack: Keep the Help tab's cards inside their column on narrow screens.
- My Jetpack: Line up the last feature row's name with its values on upgrade pages.
- My Jetpack: Make the connection screen's Connect button and footer links reachable on shorter screens.
- My Jetpack: Open pricing tooltips with the keyboard and dismiss them with Escape.
- My Jetpack: Point users who cannot connect the site at an administrator, instead of an onboarding screen they cannot complete.
- My Jetpack: Report a broken connection on the connection card instead of claiming everything looks good, and show a break only the connection owner can repair as a warning to everyone else.
- My Jetpack: Return to the tab you came from with the back link on product upgrade screens.
- My Jetpack: Show the correct product status and use the active plugin copy when turning products on or off with both stable and Beta or development copies installed.
- My Jetpack: Show the highest-priority notice first when several are set at once.
- My Jetpack: Show the manual-install notice and disable the install buttons on product pricing pages when the site cannot install plugins.
- My Jetpack: Show what went wrong and let users retry when the onboarding connection to WordPress.com fails.
- My Jetpack: Stop asking for a user connection on the Overview connection card as soon as the plugin that needed one is switched off, without a reload.
- My Jetpack: Stop offering retired Security and Growth plans while preserving existing subscriptions.
- My Jetpack: Stop reporting an error when switching VideoPress off while the Jetpack plugin is inactive.
- My Jetpack: Stop showing $0.00 for paid plans on recommendation cards when prices cannot be loaded.
- My Jetpack: Stop showing an empty account avatar on the Overview connection card on sites without a connection owner when nothing in use needs a user connection.
- My Jetpack: Stop showing an empty account avatar on the Overview connection card when nothing in use needs a user connection.
- My Jetpack: stretch the tab content background to the full height of the page.
- Name each pie chart segment, so a screen reader reads the breakdown instead of an empty chart.
- Only load one post's email stats for a user who can open that post on the site.
- Only load one post's or video's stats for a user who can open that post on the site.
- Only show a post's details, and comments on a password-protected post, to users who can open them on the site.
- On sites running the WP Consent API, count AMP views only after the visitor allows statistics in an AMP consent banner. AMP pages without one, AMP pages not rendered by the AMP plugin, and Web Stories are no longer counted there.
- Premium Analytics: Draw the legend labels and values in breakdown charts such as Devices, and the links in a video's Used on posts & pages card, at the same 14px size as the rest of the widget text.
- Premium Analytics: Fix a chart crash when its data changes while a tooltip is open.
- Premium Analytics: Fix Jetpack icon alignment and spacing in page headers.
- Premium Analytics: Fix refunds in the WooCommerce reports going out of date after their order changes, and fix missing fulfillment statuses on WooCommerce 10.7 and later.
- Premium Analytics: Fix refund statuses in the WooCommerce reports, and include changes other plugins make to order stats, on WooCommerce 11.5 and later.
- Premium Analytics: Fix short figures such as 9.5 lakh showing as 9 lakh in Hindi and other locales with their own units.
- Premium Analytics: Fix the custom date range calendar crashing the dashboard in older browsers on sites set to a UTC offset.
- Premium Analytics: Fix the date arrows landing on a partial day, week or month after clicking today's chart bar.
- Premium Analytics: Fix WooCommerce order times that were an hour off for orders placed on the other side of a daylight saving change.
- Premium Analytics: Give each device in the Devices widget a fixed color, so it matches between the half ring and the bar chart.
- Premium Analytics: Improve page transitions between reports and detail views.
- Premium Analytics: Keep a video's Retention rate chart inside its plot when retention is above 100%.
- Premium Analytics: Keep Stats under My Home in the admin menu on WordPress.com, where it had dropped below Hosting and Upgrades.
- Premium Analytics: Keep the dashboard working when the custom range calendar fails to load, and show a message in its place.
- Premium Analytics: Keep the days, the Locations tab and the video an old Stats link names when it opens the dashboard.
- Premium Analytics: Keep the Download CSV action in place while a widget refreshes its data, so the Traffic summary chart no longer jumps when returning to the tab.
- Premium Analytics: Keep the Download CSV button on report pages while the report refreshes, so it no longer blinks or drops keyboard focus.
- Premium Analytics: Keep the month in month labels for Japanese, Chinese and Korean sites, which showed a day marker instead (2021年1日 rather than 2021年1月).
- Premium Analytics: Keep the place of a hidden Stats v2 tab when the tab order is saved.
- Premium Analytics: Keep the side padding on the longer option of a card's view toggle, such as Posts & pages on the Top pages card.
- Premium Analytics: Keep the widget title from being cut off beside a toggle, so the toggle folds into the widget controls menu at the same width whichever way the widget is resized.
- Premium Analytics: Keep Year in review and Subscriber highlights in columns after switching dashboard tabs.
- Premium Analytics: Load Stats report rows as the table scrolls, so a report with thousands of rows opens without freezing the browser.
- Premium Analytics: Load the Stats dashboard in fewer requests, which makes it much faster on sites served over HTTP/1.1, and keep a widget's numbers on screen when its comparison fails to load.
- Premium Analytics: Mark the posts and pages published in the selected period in Top pages, as classic Stats did.
- Premium Analytics: Move an old Year to date or All time link to today's window when its saved interval no longer fits, so the address bar matches the charts.
- Premium Analytics: Move a preset's dates to the new day when a page is left open past midnight, so the numbers and the date controls include today.
- Premium Analytics: Name an untitled post, author or video in the last breadcrumb of its page, as the header does.
- Premium Analytics: Open the dashboard for old Stats links on WordPress 7.2 instead of a page-not-found error.
- Premium Analytics: Open the matching report for old Stats links to a summary page, such as referrers or search terms, and today by the hour for the old hourly Traffic link, instead of the Traffic tab or the dashboard root.
- Premium Analytics: Read a preset as the window it names today in the date controls, the interval menu and the comparison, as the widgets do, so a bookmark with older dates no longer names last week in the date tooltip and the calendar, or compares this week against the wrong one.
- Premium Analytics: Retry loading the location map when Google's chart loader fails to download, instead of showing "Loading map" until the page is reloaded.
- Premium Analytics: Retry loading the site settings after a failed load, so the Homepage link in Posts & Pages and the Settings page can recover without reloading the page.
- Premium Analytics: Shorten the breadcrumb trail and hide the Customizing badge on phones, instead of letting them cover the header buttons.
- Premium Analytics: Show metric cards as a list when the card is too narrow for every metric to fit side by side, instead of cutting off the figures.
- Premium Analytics: Show the link to the live post for post types that are not in the REST API, also when the post page is opened directly.
- Premium Analytics: Show the loading state while offline instead of the previous period's data, its CSV download, or a false "No data found".
- Premium Analytics: Stop a hidden legend item, such as the previous period, from showing through chart tooltips.
- Premium Analytics: Stop a long post title from widening the page on desktop, so the header buttons stay in view.
- Premium Analytics: Stop long row names in cards such as Top UTM from running under the views count on hover.
- Premium Analytics: Stop screen readers from announcing widget content as dimmed outside edit mode.
- Premium Analytics: Stop the customize buttons covering the breadcrumb trail on a narrow screen.
- Premium Analytics: Stop the pinned report header from jumping when a trackpad scroll overshoots the end of a report.
- Premium Analytics: Use the locale's default date format when the site's Date Format setting lacks a day, month or year, so chart labels and the date selector stay unambiguous.
- Premium Analytics: Wrap long titles in the report tables so the other columns stay in view on narrow screens.
- Safe Mode: Check again whether the site still needs Safe Mode when an admin reopens it from the admin bar, and don't treat a later Safe Mode as already confirmed after an earlier one ended.
- Safe Mode: Don't end Safe Mode during a WP-CLI run that can't tell the site's address, on sites that build their address from the requested host name.
- Safe Mode: Show the WordPress.com address correctly instead of reversed after Safe Mode checks the connection again.
- Safe Mode: Stop showing the Safe Mode screen to non-admins once an admin has chosen to stay in Safe Mode.
- Show the upgrade page prices in your local currency when your WordPress.com account is not connected to the site.
- Show view counts in the Pages list, and any list with more than 100 posts, instead of leaving them blank.
- Stats: Link the Posts report's homepage row for readers who are not administrators.
- Stats: Open Stats v2 from old Stats links and stop offering to switch back to classic Stats once the classic Stats page is retired.
- Stats card: Announce the chart correctly to screen readers.
- Stats v2: Leave the plan usage card out of the Settings tab when the plan has no view limit, instead of saying usage isn't available.
- Stop showing free-plan paywalls in wp-admin on a site whose plan already includes those stats.
- Stop store money charts repeating y-axis labels, such as $1, $1, $2, when the store shows fewer decimals than its amounts carry.
- Stop the pricing grid from coming back for up to 5 minutes after choosing Start for free.
- Stop the upgrade screen from briefly offering Jetpack Complete before Jetpack Pro.
- WooCommerce: Keep report widgets loading while a new store's analytics data is prepared, instead of showing an error.

