# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.2.0 - 2026-12-10
### Added
- Connection: Show connection errors on the Connectors card, and keep showing the connection owner when their account connection breaks. [#53596]
- Site Health: Add Jetpack connection details to the Info tab and the copied site info report. [#54269]

### Changed
- Connection: Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection. [#53865]
- Connection: Link the connection owner's name on the Connectors card to their profile, and update the card without reloading the page when a non-owner disconnects their account. [#53785]
- Connection: Show a clear message when connecting the site to WordPress.com from the Connectors card fails, instead of WordPress.com's raw error text. [#54035]
- Connection: Use one wording on the Connectors screen for the consent notice shown before connecting, for Offline Mode, and for the ownership lock. [#54034]
- Connection: When disconnecting the site from the Connectors card, list the plugins that will stop working and link to help. [#53861]
- General: Update minimum WordPress version to 7.1, tested up to 7.2. [#55960]
- Refer to Secure Sign On as "WordPress.com login" in its settings section and on the Users and Add New User screens. [#54592]
- Update package dependencies. [#54666]

### Fixed
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com. [#54744]
- Connection: Keep the site's https URLs when they are reported to WordPress.com during command-line cron or WP-CLI runs. [#55355]
- Connection: Show connection owner names containing characters like & correctly. [#54197]
- Fix the hidden code field on the Two-Factor plugin's login step. [#55892]
- Show the login form instead of a fatal error when the login URL carries a malformed `redirect_to` parameter. [#53765]

## 0.1.0 - 2026-10-15
### Added
- Add autoloader check to prevent fatal errors when plugin is activated before composer install. [#46489]
- Connection: Add a Connected view to the Users page listing users with a linked WordPress.com account. [#53150]
- Connection: Transfer connection ownership to another connected administrator from the Connectors page. [#53581]
- IDC: Add revalidation for IDCs. [#46268]
- Initial version. [#45511]

### Changed
- General: Update minimum WordPress version to 7.0. [#46801] [#49021] [#51370]
- Updated PHP version requirements to PHP 7.4 or newer. [#51515]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Remove header border-bottom from the admin page for a cleaner unified header appearance. [#47313]
- Remove unneeded development and documentation files from the published plugin. [#49014]
- Tested up to WordPress 7.1. [#48114] [#51370]
- Update design of the sidebar upsell. [#47909]
- Updated package dependencies. [#46785] [#47021] [#47505] [#48064] [#48735]
- Update Sync settings to include users and dataset required by A4A. [#45685]

### Fixed
- Admin Page: Restore border on header component. [#47425]
- Connection: Translate the Connectors card's text on sites that don't use English. [#53179]
