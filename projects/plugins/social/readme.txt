=== Jetpack Social  ===
Contributors: automattic, pabline, siddarthan, gmjuhasz, manzoorwanijk
Tags: social media automation, social media scheduling, auto share, social sharing, social media marketing
Requires at least: 7.0
Requires PHP: 7.4
Tested up to: 7.1
Stable tag: 10.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Write once, publish everywhere. Reach your target audience by sharing your content with Jetpack Social!

== Description ==
### Write once, publish everywhere.

**Grow your following by sharing your content with Jetpack Social!**

It’s important to publish on both your website & social media in order to reach your whole audience. If you only publish on social media, you’re missing up to 60% of adults on a daily basis. Jetpack Social makes it easy to automatically share your site’s posts on popular social media channels such as Facebook and Tumblr. Increase your audience by engaging your site's viewers & your social followers.

**Manage all channels from a single hub to save time**

Don’t have the time to keep up with social media? Jetpack Social pushes your site’s posts and products to all your social media channels in one place, with just a few clicks.

**Set it and forget it!**

Jetpack Social has scheduling tools that allow you to set your posts to publish at the time and day that works for your plan. Schedule your posts in advance so you’re not chained to your desk and publish at the time of day your fans are most engaged on social media.

**Social Image Generator**

With the Jetpack Social plan, you can have engaging imagery created automatically using the Social Image Generator feature. You can overlay custom text onto your images and choose from a variety of styles to increase engagement on your social posts. Most importantly, you’ll save time by doing it all within the WordPress editor.

**Organic Content Sharing**

Boost your social media engagement with Jetpack Social's Organic Content Sharing feature. Research indicates that manually published posts receive 50% more interaction compared to shared links. Our feature allows you to select custom images, videos, and text to share your blog posts as native social media content, enhancing engagement and saving you time. This feature is available with the Jetpack Social plan.

== Installation ==

### Installation

The first option is to install Jetpack Social from within your WP Admin.

1. To begin, click on the Plugins link in the left hand sidebar, then click Add New.
2. Search for Jetpack Social. The latest version will be in the search results. Click the Install Now button.
3. Next, click the Activate button. After activating, you can navigate to "Jetpack → Social" in your admin area.

### Manual Alternatives

Alternatively, install Jetpack Social via the plugin directory, or upload the files manually to your server and follow the on-screen instructions.

### With 💚 by Jetpack

This is just the start!

We are working hard to bring more features and improvements to Jetpack Social. Let us know your thoughts and ideas!

== Frequently Asked Questions ==

= How do I connect to social networks? =

From your site’s WP Admin:

1. Navigate to Jetpack → Social.
2. Click on the "Connect an account" button.
3. Click Connect next to the social network you want to connect to.
4. Log in to that social network site and authorize the connection.

You can connect to any of the following networks:

* Facebook Pages
* Tumblr
* LinkedIn
* Mastodon
* Instagram Business
* Nextdoor
* Threads
* Bluesky

After you add a new connection, you have the option to mark the connection as shared, meaning it can also be used by any other users on your site who have the ability to publish posts.

To make the connection available to all users, check the box labeled "Mark the connection as shared".

= To which social media platforms can I post using Jetpack Social? =

You can post to Facebook, Bluesky, Threads, Instagram Business, Tumblr, Mastodon, Linkedin, and Nextdoor. We are working hard to increase our social share integrations.

= Is Jetpack Social free? =

Yes, and there is no limit on how many posts you can share. The free plan automatically shares your posts with their featured image to all your connected accounts. It also includes post previews, re-sharing and scheduling of published posts, and Social Notes.

The paid Jetpack Social plan lets you upload a custom image or video for each share, write a custom message for each network, and create images with the Social Image Generator.

= How do I share a post on social media using Jetpack Social? =

To configure the Social options when writing a new post, click the Jetpack/Social icon at top right of the edit sidebar.

You’ll then see the Social options under the **Share this post** section, where you can toggle social media connections, connect new services, and write a custom message to be used when your post is shared.

= How do I add a custom excerpt to my social posts? =

The easiest way is to use the Custom Message option in the publishing options box prior to publishing your post.

== Screenshots ==

1. Social settings options
2. Social settings options
3. Connected social media accounts
4. Adding new social media accounts
5. Social media sharing options in the post editor
6. Managing Social media accounts in the post editor

== Changelog ==
### 10.1.0 - 2026-12-04
#### Added
- Add abilities that let AI agents list a post's share history and the site's scheduled shares.
- Block editor: Add a "Social preview" item to the Preview dropdown.
- Connection: Note that moving a Jetpack plan is an additional step when transferring connection ownership, and link to the support doc on transferring a plan.
- Connection: Show connection errors on the Connectors card, and keep showing the connection owner when their account connection breaks.
- Connection: Tell administrators when the connection owner is no longer an administrator, and let them take over the connection where the site allows it.
- Connection: Transfer connection ownership to another connected administrator from the Connectors page.
- My Jetpack: Add an Available filter to the Features list.
- My Jetpack: Add catalog-controlled Pro offers and preserve existing plan management.
- My Jetpack: Recognize Jetpack Pro subscriptions and licenses.
- Site Health: Add Jetpack connection details to the Info tab and the copied site info report.

#### Changed
- Abilities: Make the Jetpack Social abilities available to AI agents by default when sharing is on. Return false from the jetpack_wp_abilities_enabled filter to turn them off.
- Add a readme FAQ about the free plan and sharing limits.
- Connection: Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection.
- Connection: Link the connection owner's name on the Connectors card to their profile, and update the card without reloading the page when a non-owner disconnects their account.
- Connection: Offer to transfer ownership when deleting the connection owner from the Users screen.
- Connection: Show a clear message when connecting the site to WordPress.com from the Connectors card fails, instead of WordPress.com's raw error text.
- Connection: Use one wording across My Jetpack and the Connectors screen for the consent notice shown before connecting, for Offline Mode, and for the ownership lock.
- Connection: When disconnecting the site from the Connectors card, list the plugins that will stop working and link to help.
- Dashboard: Load the media library only when choosing a default image, so the dashboard loads less on each visit.
- Dashboard: Switch between My Jetpack and the Social dashboard without a page load.
- My Jetpack: Call the header's connection panel and its button "Jetpack Connection", without repeating it in the button's name during a connection error.
- My Jetpack: Connect a WordPress.com account from feature cards that need one. Show feature states through switches or buttons instead of redundant Active or Inactive badges, and show host restrictions below descriptions. Leave features out of Available when their only action is an install you cannot make.
- My Jetpack: Highlight expiring and expired plans in the account panel under your avatar, list them first with a renew link, and show other plans as active until their renewal date.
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
- My Jetpack: Show the avatar and connection status control in the header by default, with access to connection and plan details.
- My Jetpack: Show the Features page on sites in Offline Mode, without connecting to WordPress.com.
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from a product card.
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from the Features tab.
- My Jetpack: Turn a module on once Install Jetpack or Activate Jetpack on its card finishes setup.
- Overview: Replace the traffic chart's date range dropdown with a menu button.
- Safe Mode: Show the Jetpack Safe Mode admin bar item while the choice is still pending, style it on the front end of the site too, and have it open My Jetpack from Jetpack pages that can't show the Safe Mode screen.
- Social Image Generator: Allow WebP background images.
- Tighten the spacing between wrapped legend rows in the Overview traffic chart.
- Update package dependencies.

#### Fixed
- Allow AI agents to share a post when no connections are skipped.
- Avoid duplicate Open Graph tags when the OG plugin is active.
- Charts: Wait for a chart's size before drawing it, so charts and their legends no longer jump into place as a page loads.
- Connection: Explain why connecting the site failed instead of showing a raw or generic error.
- Connection: Fix the connect button staying busy after the connection to WordPress.com fails to start.
- Connection: Fix the Safe Mode window in My Jetpack opening empty, with no choices.
- Connection: Keep a Safe Mode screen left open, for example in another tab, from disconnecting a site that is no longer in Safe Mode.
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com.
- Connection: Keep the site's https URLs when they are reported to WordPress.com during command-line cron or WP-CLI runs.
- Connection: Let a second administrator fix a broken connection owner by connecting their own account, which makes them the new owner.
- Connection: Say a firewall or security plugin may be blocking the connect request when it answers with its own page, instead of suggesting to deactivate plugins.
- Connection: Show clearer messages when the connect request to your site fails, for example because its REST API is disabled or a PHP error broke the response.
- Connection: Show connection owner names containing characters like & correctly.
- Connection: Stop showing a connection error notice for a request signature mismatch, which reconnecting rarely fixes.
- Dashboard: Center notifications at the bottom of the screen over the page content, not under the admin menu edge.
- Fix a false "File too big" warning that disabled sharing when media had no recorded file size or a generated image was attached.
- Fix the missing icon on the remove button of the default image picker.
- Footer: Show the Features link to administrators only.
- Format numbers in the site's full locale, so Traditional Chinese sites read 萬 instead of 万.
- Keep untouched share messages in sync with message templates, and add a link to reset an edited message to its template.
- My Jetpack: Announce the same connection status on the header's account button as in its panel, and read that status first when the panel opens from the keyboard.
- My Jetpack: Bring the first Features results into view after changing the filter or search while scrolled down.
- My Jetpack: Don't install a product's plugin when plugin installs are turned off or the user can't install plugins.
- My Jetpack: Explain why a Jetpack Pro license can't be activated on a site.
- My Jetpack: Fill checked checkboxes in the Features list with the selected filter's color, show their focus ring only for keyboard focus, and show one focus ring per control instead of two.
- My Jetpack: Fix oversized text and buttons in notices.
- My Jetpack: Fix the Learn more, Manage and Connect buttons on recommendation cards, which did nothing.
- My Jetpack: Fix the Overview showing a product's old status after a feature is switched on or off on the Features tab.
- My Jetpack: Fix the Security and Growth filters on the Features tab showing no features.
- My Jetpack: Give each purchase page a heading for screen readers.
- My Jetpack: Give the connection screen a heading for screen readers.
- My Jetpack: Hide other plugins' notices while the setup screen is open, and stop the full-screen layout breaking when another plugin adds an admin body class first.
- My Jetpack: Keep Connect disabled in Social's details while Social is being turned on or off.
- My Jetpack: Keep the Help tab's cards inside their column on narrow screens.
- My Jetpack: Line up the last feature row's name with its values on upgrade pages.
- My Jetpack: Make the connection screen's Connect button and footer links reachable on shorter screens.
- My Jetpack: Return to the tab you came from with the back link on product upgrade screens.
- My Jetpack: Show the correct product status and use the active plugin copy when turning products on or off with both stable and Beta or development copies installed.
- My Jetpack: Show the manual-install notice and disable the install buttons on product pricing pages when the site cannot install plugins.
- My Jetpack: Stop offering retired Security and Growth plans while preserving existing subscriptions.
- My Jetpack: Stop showing $0.00 for paid plans on recommendation cards when prices cannot be loaded.
- Safe Mode: Check again whether the site still needs Safe Mode when an admin reopens it from the admin bar, and don't treat a later Safe Mode as already confirmed after an earlier one ended.
- Safe Mode: Don't end Safe Mode during a WP-CLI run that can't tell the site's address, on sites that build their address from the requested host name.
- Safe Mode: Show the WordPress.com address correctly instead of reversed after Safe Mode checks the connection again.
- Safe Mode: Stop showing the Safe Mode screen to non-admins once an admin has chosen to stay in Safe Mode.
- Sharing activity: Focus Cancel first in the Delete confirmation for a scheduled share, so pressing Enter no longer deletes it.
- Show the Classic editor custom message placeholder as an example when connection templates apply.
- Stop the upgrade screen from briefly offering Jetpack Complete before Jetpack Pro.
- Use connection templates when the Classic editor's custom share message is left empty.

== Upgrade Notice ==

= 3.0.0 =
Required for compatibility with Jetpack 12.9 and later.
