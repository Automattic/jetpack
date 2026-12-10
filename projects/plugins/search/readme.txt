=== Jetpack Search ===
Contributors: automattic, annamcphee, bluefuton, kangzj, jsnmoon, robfelty, gibrown, trakos, dognose24, a8ck3n
Tags: search, filter, woocommerce search, ajax search, product search, free cloud-based search
Requires at least: 7.1
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 9.0.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Easily add cloud-powered instant search and filters to your website or WooCommerce store with advanced algorithms that boost your search results based on traffic to your site. Try it out for FREE!
== Description ==

Incredibly powerful and customizable, Jetpack Search helps your visitors instantly find the right content – right when they need it.

Jetpack Search is an easy-to-use WordPress search plugin that enhances the default site search functionality provided by the CMS. Thanks to advanced site search tools, your visitors will experience the best search experience you can offer.

From real-time search filtering and faceting, to instant search results, Jetpack Search has all the features and options for best site search usability and results.

Note: Jetpack Search is free to use for sites with up to 5000 documents and 500 search requests per month. Beyond that, a Jetpack Search subscription, or a Jetpack plan subscription that includes Search is required to use this plugin.

**LESS DIGGING, MORE FINDING**

Do you have a WordPress site with thousands of posts, pages, and products? No problem. Thanks to a powerful search engine, Jetpack Search helps visitors find exactly what they’re looking for — fast.

**KEEP PEOPLE READING & BUYING**

Give your visitors instant search results and advanced filtering to help them find what they need and stay longer on your site.

People on eCommerce sites are 2x more likely to purchase something when they search.

**FINELY-TUNED SEARCH FOR YOUR SITE**

Jetpack Search is a completely customizable WordPress site search plugin, so your visitors get a search experience that blends in seamlessly with your site design.

**WHY CHOOSE JETPACK SEARCH?**

* Highly relevant search results organized by modern ranking algorithms
* Boosted and prioritized results based on your site’s search stats
* Instant search and filtering without reloading the page
* Site search filters and facets (by categories, tags, dates, custom taxonomies, and post types)
* Improved theme compatibility for both mobile and desktop
* Real-time indexing, so your search index is updated within minutes of changes to your site
* Integrates seamlessly with WooCommerce
* Support for all languages, and advanced language analysis for 38 languages
* Highlighted search terms on comments and post content
* Fast and accurate spelling correction

**WITH 💚 BY JETPACK**
This is just the start!

We are working hard to bring more features and improvements to Jetpack Search. Let us know your thoughts and ideas!

== Installation ==

There’s nothing to configure – the setup process is as easy as:
Install the plugin
Activate Jetpack Connection

Note: A Jetpack Search subscription, or a Jetpack plan subscription that includes Search is required to use this plugin. If you want to try it out for free, simply choose the free option during the subscription checkout process.

== Frequently Asked Questions ==

= Why do I need site search on WordPress? =

Site search enables visitors to quickly find what they are looking for from your site or eCommerce store, keeping them engaged for longer. People on eCommerce sites are 2x more likely to purchase something when they search.

= How do I enable Jetpack Search? =

Simply install the plugin and connect your site. If you already have a subscription that includes Jetpack Search it will work automatically, otherwise you can sign up for a subscription through the plugin.

= Is there a free version? =

YES! You can use Jetpack Search for free for sites up to 5000 records or 500 search requests per month. You will still need to sign up for a subscription; simply choose the free option.  You can sign up for a free Jetpack Search subscription directly through this plugin or via the [Jetpack website](https://jetpack.com/search/).

= What languages does Jetpack Search support? =

We provide support for all languages, and advanced language analysis for 38 languages.

= Does Jetpack Search support eCommerce stores and products? =

Yes, eCommerce stores and products work seamlessly with Jetpack Search, no additional configuration required.

= Is this plugin compatible with WooCommerce? =

Yes, Jetpack Search works seamlessly with WooCommerce product search.

= Can I customize how the search results look? =

Yes, Jetpack Search is completely customizable so your visitors get a search experience that blends in seamlessly with your site design.

= Does Jetpack Search work on mobile? =

Yes, Jetpack Search is optimized for site visitors from mobile devices.

= Will this plugin work with my theme? =

This plugin works seamlessly with any WordPress theme.

= Does Jetpack Search allow visitors to filter the search results? =

Yes, visitors can filter search results by tags, categories, dates, custom taxonomies, and post types.

= Where can I get a Jetpack Search subscription? =

You can purchase a Search subscription directly through this plugin or via the [Jetpack website](https://jetpack.com/search/).

= How do I get rid of the "Powered by Jetpack" message in the overlay? =

If you are using the Jetpack Search free option, you cannot disable the "Powered by Jetpack" message. You will need to upgrade to a paid plan.

= What happens if I go over the records or requests limit? =

If you are using the Jetpack Search free option, and you have more than 5000 records (posts, pages, etc. ) on your site, or more than 500 search requests per month, we will ask you to upgrade to a paid subscription at the appropriate tier at your next renewal period. If your usage is above the threshold for three months or more, we will disable the plan, and your site visitors will see the default WordPress search experience instead. Note that we base the number of requests on the median of the past three months, so an unusual spike in search traffic will not automatically force you into the next tier.

== Screenshots ==

1. Configuring and customizing Jetpack Search is a breeze.
2. Lots of customization options to make Search match your site design.
3. Clear, easy-to-read search results.
4. Easy to filter results and smart spelling mistake handling.
5. Manage all of your Jetpack products, including Search, in a single place.

== Changelog ==
### 9.0.0 - 2026-12-10
#### Security
- Classic and Inline Search: Only search post types that are searchable when a search is filtered by post type.

#### Added
- Add abilities that let AI agents read and change the Search settings.
- Connection: Note that moving a Jetpack plan is an additional step when transferring connection ownership, and link to the support doc on transferring a plan.
- Connection: Tell administrators when the connection owner is no longer an administrator, and let them take over the connection where the site allows it.
- Site Health: Add Jetpack connection details to the Info tab and the copied site info report.

#### Changed
- Abilities: Make the Stats abilities available to AI agents by default. Return false from the jetpack_wp_abilities_enabled filter in an mu-plugin to turn them off.
- Connection: Offer to transfer ownership when deleting the connection owner from the Users screen.
- Dashboard: Switch between My Jetpack and the Search dashboard without a page load.
- General: Update minimum WordPress version to 7.1, tested up to 7.2.
- My Jetpack: Call the header's connection panel and its button "Jetpack Connection", without repeating it in the button's name during a connection error.
- My Jetpack: Highlight expiring and expired plans in the account panel under your avatar, list them first with a renew link, and show other plans as active until their renewal date.
- My Jetpack: On sites with Jetpack Pro, replace "Purchase a plan" with "Upgrade to Complete", which goes straight to checkout.
- My Jetpack: Remember whether you last picked the grid or the list layout on the Features tab, and open the tab in that layout next time.
- My Jetpack: Remove the Features link from the footer, since the header already links to it.
- My Jetpack: Return to the license screen after you connect your account from "Activate a license", and show the WordPress.com connection screen made for your site's plugins.
- My Jetpack: Return to the page you were on after you connect your account or restore the connection from the header, and show the WordPress.com connection screen made for your site's plugins.
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from a product card.
- My Jetpack: Show the WordPress.com connection screen made for your site's plugins when you connect your account from the Features tab.
- My Jetpack: When deactivating features in bulk, name the plugins that were deactivated with them.
- Reduce database queries when loading Instant Search on sites without a persistent object cache.
- Safe Mode: Show the Jetpack Safe Mode admin bar item while the choice is still pending, style it on the front end of the site too, and have it open My Jetpack from Jetpack pages that can't show the Safe Mode screen.
- Stats: Mark the jetpack-stats/update-settings ability as destructive, since it overwrites the saved Stats settings.
- Update package dependencies.

#### Fixed
- Activity Log: Fix a loop that could flood the database with writes when the Activity Log is first switched on.
- Activity Log: On the free plan, explain why search, filters and the date picker are locked.
- Connection: Keep a Safe Mode screen left open, for example in another tab, from disconnecting a site that is no longer in Safe Mode.
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com.
- Connection: Keep the site's https URLs when they are reported to WordPress.com during command-line cron or WP-CLI runs.
- Connection: Let a second administrator fix a broken connection owner by connecting their own account, which makes them the new owner.
- Connection: Say a firewall or security plugin may be blocking the connect request when it answers with its own page, instead of suggesting to deactivate plugins.
- Connection: Show clearer messages when the connect request to your site fails, for example because its REST API is disabled or a PHP error broke the response.
- Connection: Stop showing a connection error notice for a request signature mismatch, which reconnecting rarely fixes.
- Customizer: Save the Excluded Post Types checkboxes when they change, and open the search overlay in the preview again.
- Footer: Show the Features link to administrators only.
- Format numbers in the site's full locale, so Traditional Chinese sites read 萬 instead of 万.
- Hide the "Use license key" link where it can't be used, such as in Offline Mode.
- Load the post counts for pricing and the dashboard much faster on sites with many posts.
- Load the Search block styles only on pages that show the blocks, on sites that turn off on-demand block assets.
- My Jetpack: Announce the same connection status on the header's account button as in its panel, and read that status first when the panel opens from the keyboard.
- My Jetpack: Don't install a product's plugin when plugin installs are turned off or the user can't install plugins.
- My Jetpack: Explain why a Jetpack Pro license can't be activated on a site.
- My Jetpack: Fill checked checkboxes in the Features list with the selected filter's color, show their focus ring only for keyboard focus, and show one focus ring per control instead of two.
- My Jetpack: Fix oversized text and buttons in notices.
- My Jetpack: Fix the Learn more, Manage and Connect buttons on recommendation cards, which did nothing.
- My Jetpack: Fix the Overview showing a product's old status after a feature is switched on or off on the Features tab.
- My Jetpack: Fix the Security and Growth filters on the Features tab showing no features.
- My Jetpack: Give each purchase page a heading for screen readers.
- My Jetpack: Give the connection screen a heading for screen readers.
- My Jetpack: Keep the purchase buttons in line on the Search upgrade page when prices cannot be loaded.
- My Jetpack: Show the manual-install notice and disable the install buttons on product pricing pages when the site cannot install plugins.
- My Jetpack: Show what went wrong and let users retry when the onboarding connection to WordPress.com fails.
- Pricing page: Line up the last feature row's name with its values.
- Safe Mode: Check again whether the site still needs Safe Mode when an admin reopens it from the admin bar, and don't treat a later Safe Mode as already confirmed after an earlier one ended.
- Safe Mode: Don't end Safe Mode during a WP-CLI run that can't tell the site's address, on sites that build their address from the requested host name.
- Safe Mode: Show the WordPress.com address correctly instead of reversed after Safe Mode checks the connection again.
- Safe Mode: Stop showing the Safe Mode screen to non-admins once an admin has chosen to stay in Safe Mode.
- Stats: Count visitors who allowed statistics when a performance plugin delays the WP Consent API script.
- Stats: Count visitors who have not made a consent choice on opt-out sites when a performance plugin delays the WP Consent API script.
- Stats: On sites running the WP Consent API, count AMP views only after the visitor allows statistics in an AMP consent banner. AMP pages without one, AMP pages not rendered by the AMP plugin, and Web Stories are no longer counted there.
- Stop the upgrade screen from briefly offering Jetpack Complete before Jetpack Pro.
- Suggestions: Only show and follow search suggestions that link to an http(s) URL.

== Testimonials ==

“I like having a search experience that is sortable, filterable, and feels like it's integrated natively into the site. Jetpack Search does all of this, but most importantly, it returns great results without heavy configuration.” - Chris Coyier, Web Design Expert (codepen.io / ShopTalk Show)

“If people can get the answers they want quickly without having to email me, it’s pure gold and it makes my job easier. I’m advertising it in my client consultations and telling people to use it because it actually works.” - Kylie Mawdsley, Interior Design Consultant (Kylie M. Interiors)
