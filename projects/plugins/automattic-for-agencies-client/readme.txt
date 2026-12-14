=== Automattic For Agencies Client ===
Contributors: automattic, jeherve, njweller, rcanepa
Tags: agency, dashboard, management, sites, monitoring
Requires at least: 7.1
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 0.11.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Securely connect your clients’ sites to the Automattic for Agencies Sites Dashboard. Manage your sites from one place and see what needs attention.

== Description ==

Automattic for Agencies is a new agency program that combines the best of Woo, WordPress.com, Jetpack, and Pressable under one roof. [Learn more about Automattic for Agencies](https://automattic.com/for-agencies/).

This lightweight plugin securely connects your clients’ sites to the Automattic for Agencies Sites Dashboard, enabling you to manage them from one place and to be notified immediately if any site is experiencing security or performance issues.

This plugin will also enhance the overall Automattic for Agencies portal experience:


- With plugin updates across the sites you manage in just a few clicks.
- Downtime monitoring so you’ll instantly know if a client’s site needs attention.
- And more to come.

Like other Automattic products, this plugin connects to WordPress.com’s servers to provide the best end-user experience. We only sync what’s absolutely necessary to provide our program experience. When connecting your site to the Automattic for Agencies Sites Dashboard, you agree to [our Terms of Service](https://automattic.com/tos/).

== Installation ==

Install & activate this plugin on all your WordPress sites that you want to manage directly from the Sites Dashboard within Automattic for Agencies.

Once the plugin is activated, you will be brought through the site connection process, which utilizes a WordPress.com account to form a bridge between your site and Automattic for Agencies. Ensure you connect this plugin using the primary account you used when you signed up for Automattic for Agencies.

Once connected, your site will display within Automattic for Agencies.

**To remove a site from Automattic for Agencies:**

- To remove a site from Automattic for Agencies, simply navigate to Plugins > Installed Plugins, within wp-admin for the site you want to remove.
- Find the Automattic for Agencies plugin and click “Deactivate.”
- You’ll be prompted to confirm. Once deactivated, your site will be removed from Automattic for Agencies.

== Screenshots ==

1. Manage your connection to the agency dashboard from the Settings screen in your WordPress dashboard.

== Changelog ==
### 0.11.0 - 2026-12-10
#### Added
- Connection: Show connection errors on the Connectors card, and keep showing the connection owner when their account connection breaks.
- Connection: Transfer connection ownership to another connected administrator from the Connectors page.
- Site Health: Add Jetpack connection details to the Info tab and the copied site info report.

#### Changed
- Connection: Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection.
- Connection: Link the connection owner's name on the Connectors card to their profile, and update the card without reloading the page when a non-owner disconnects their account.
- Connection: Offer to transfer ownership when deleting the connection owner from the Users screen.
- Connection: Show a clear message when connecting the site to WordPress.com from the Connectors card fails, instead of WordPress.com's raw error text.
- Connection: Use one wording on the Connectors screen for the consent notice shown before connecting, for Offline Mode, and for the ownership lock.
- Connection: When disconnecting the site from the Connectors card, list the plugins that will stop working and link to help.
- General: Update minimum WordPress version to 7.1, tested up to 7.2.
- Safe Mode: Show the Jetpack Safe Mode admin bar item while the choice is still pending, and style it on the front end of the site too.
- Show the Automattic symbol without blue: in white on the settings page, and in black on the Connectors screen and in the Users list.
- Update package dependencies.
- Update TOS links

#### Fixed
- Connection: Explain why connecting the site failed instead of showing a raw or generic error.
- Connection: Keep a Safe Mode screen left open, for example in another tab, from disconnecting a site that is no longer in Safe Mode.
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com.
- Connection: Keep the site's https URLs when they are reported to WordPress.com during command-line cron or WP-CLI runs.
- Connection: Restore the connect button and explain what went wrong when the connection to WordPress.com fails to start.
- Connection: Say a firewall or security plugin may be blocking the connect request when it answers with its own page, instead of suggesting to deactivate plugins.
- Connection: Show clearer messages when the connect request to your site fails, for example because its REST API is disabled or a PHP error broke the response.
- Connection: Show connection owner names containing characters like & correctly.
- Safe Mode: Check again whether the site still needs Safe Mode when an admin reopens it from the admin bar, and don't treat a later Safe Mode as already confirmed after an earlier one ended.
- Safe Mode: Don't end Safe Mode during a WP-CLI run that can't tell the site's address, on sites that build their address from the requested host name.
- Safe Mode: Show the WordPress.com address correctly instead of reversed after Safe Mode checks the connection again.
- Safe Mode: Stop showing the Safe Mode screen to non-admins once an admin has chosen to stay in Safe Mode.

