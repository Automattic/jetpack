# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.12.0 - 2026-12-17
### Changed
- Connection: Let any connected administrator transfer connection ownership, not only the current owner. [#55900]
- Update dependencies. [#56045]
- Update package dependencies. [#55217]

### Fixed
- Connection: Improve the security of requests to WordPress.com. [#56328]

## 0.11.0 - 2026-12-10
### Added
- Connection: Show connection errors on the Connectors card, and keep showing the connection owner when their account connection breaks. [#53596]
- Connection: Transfer connection ownership to another connected administrator from the Connectors page. [#53581]
- Site Health: Add Jetpack connection details to the Info tab and the copied site info report. [#54269]

### Changed
- Connection: Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection. [#53865]
- Connection: Link the connection owner's name on the Connectors card to their profile, and update the card without reloading the page when a non-owner disconnects their account. [#53785]
- Connection: Offer to transfer ownership when deleting the connection owner from the Users screen. [#55637]
- Connection: Show a clear message when connecting the site to WordPress.com from the Connectors card fails, instead of WordPress.com's raw error text. [#54035]
- Connection: Use one wording on the Connectors screen for the consent notice shown before connecting, for Offline Mode, and for the ownership lock. [#54034]
- Connection: When disconnecting the site from the Connectors card, list the plugins that will stop working and link to help. [#53861]
- General: Update minimum WordPress version to 7.1, tested up to 7.2. [#55960]
- Safe Mode: Show the Jetpack Safe Mode admin bar item while the choice is still pending, and style it on the front end of the site too. [#55024]
- Show the Automattic symbol without blue: in white on the settings page, and in black on the Connectors screen and in the Users list. [#54208]
- Update package dependencies. [#53004] [#53448] [#53806] [#53869] [#54117] [#54118] [#54391] [#54512] [#54557] [#54666] [#54703] [#54706] [#55595] [#55619] [#55621] [#55889]
- Update TOS links [#52790]

### Fixed
- Connection: Explain why connecting the site failed instead of showing a raw or generic error. [#53289]
- Connection: Keep a Safe Mode screen left open, for example in another tab, from disconnecting a site that is no longer in Safe Mode. [#55402]
- Connection: Keep the progress indicator on screen after clicking Restore Connection until the redirect to WordPress.com. [#54744]
- Connection: Keep the site's https URLs when they are reported to WordPress.com during command-line cron or WP-CLI runs. [#55355]
- Connection: Restore the connect button and explain what went wrong when the connection to WordPress.com fails to start. [#54613]
- Connection: Say a firewall or security plugin may be blocking the connect request when it answers with its own page, instead of suggesting to deactivate plugins. [#55634]
- Connection: Show clearer messages when the connect request to your site fails, for example because its REST API is disabled or a PHP error broke the response. [#55435]
- Connection: Show connection owner names containing characters like & correctly. [#54197]
- Safe Mode: Check again whether the site still needs Safe Mode when an admin reopens it from the admin bar, and don't treat a later Safe Mode as already confirmed after an earlier one ended. [#55556]
- Safe Mode: Don't end Safe Mode during a WP-CLI run that can't tell the site's address, on sites that build their address from the requested host name. [#55556]
- Safe Mode: Show the WordPress.com address correctly instead of reversed after Safe Mode checks the connection again. [#55142]
- Safe Mode: Stop showing the Safe Mode screen to non-admins once an admin has chosen to stay in Safe Mode. [#55015]

## 0.10.0 - 2026-10-14
### Added
- Connection: Add a Connected view to the Users page listing users with a linked WordPress.com account. [#53150]

### Changed
- General: Update minimum WordPress version to 7.0. [#51370]
- Tested up to WordPress 7.1. [#51370]
- Update package dependencies. [#51303] [#51399] [#51701] [#51802] [#52028] [#52187] [#52297] [#52999]

### Removed
- Updated PHP version requirements to PHP 7.4 or newer. [#51515]

### Fixed
- Connection: Fix a stale connection error state that could persist on healthy sites. [#52264]
- Connection: Translate the Connectors card's text on sites that don't use English. [#53179]
- Status: Detect a site served on any 127.0.0.0/8 loopback address, or on 0.0.0.0, as a local site. [#51311]

## 0.9.0 - 2026-08-14
### Changed
- Components: Use Link from `@wordpress/ui` instead of ExternalLink. [#48529]
- General: Update minimum WordPress version to 6.9. [#49021]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Remove unneeded development and documentation files from the published plugin. [#49014]
- Replace deprecated jetpack-components Spinner with WordPress Core Spinner. [#47451]
- Tested up to WordPress 7.0. [#48114]
- Updated package dependencies. [#48064] [#48106] [#48404] [#48405] [#48683] [#48735] [#49012] [#49218] [#49272] [#49273] [#49448] [#49492] [#49631] [#49691] [#49757] [#49831] [#50097] [#50183] [#50436] [#50509] [#50529] [#50751]

## 0.8.0 - 2026-04-11
### Added
- IDC: Add revalidation for IDCs. [#46268]

### Changed
- Dependencies: Update lock file to keep root requirements in sync. [#47418]
- Remove header border-bottom from the admin page for a cleaner unified header appearance. [#47313]
- Update dependencies. [#47472]
- Update design of the sidebar upsell. [#47909]
- Update package dependencies. [#46143] [#46456] [#46552] [#46647] [#46785] [#46854] [#47002] [#47021] [#47099] [#47173] [#47300] [#47371] [#47496] [#47505] [#47684] [#47799] [#47825] [#47890] [#47998]

### Removed
- General: Update minimum WordPress version to 6.8. [#46801]

### Fixed
- Admin Page: Restore border on header component. [#47425]
- Ensure proper flags are used with `json_encode()`. [#46117]

## 0.7.2 - 2025-11-20
### Added
- Tested up to WordPress 6.9. [#45571]

### Changed
- Update dependencies. [#45488]
- Update package dependencies. [#45478] [#45676] [#45756] [#45915] [#45958]

## 0.7.1 - 2025-10-09
### Changed
- Update package dependencies. [#44677] [#44701] [#44725] [#45027] [#45096] [#45173] [#45200] [#45229] [#45298] [#45299] [#45334]

## 0.7.0 - 2025-08-06
### Changed
- My Jetpack: Unify the user connection flow with a unified screen. [#44469]
- Sync: Ignore the ActivityPub Outbox CPT. [#44222]
- Update dependencies. [#43796]
- Update package dependencies. [#43839] [#44020] [#44148] [#44151] [#44206] [#44217] [#44356]

## 0.6.0 - 2025-06-04
### Changed
- Code: First pass of style coding standards. [#42734]
- Dashboard: Mark external link as external. [#43167]
- E2E Tests: Update config file encryption algorithm. [#43523]
- Update package dependencies. [#43071] [#43085] [#43320] [#43326] [#43398] [#43400] [#43425] [#43578] [#43734]

### Removed
- General: Update minimum WordPress version to 6.7. [#43192]

### Fixed
- Block editor: Fix layout issues with the Media Library modal buttons. [#43035]
- Code: Update stylesheets to use hex instead of named colors. [#42920]
- Linting: Do additional stylesheet cleanup. [#43247]
- Resolve parsing error that was resulting in a blank page. [#43221]

## 0.5.0 - 2025-04-03
### Added
- Add Account Protection initialization. [#40925]
- Connection: Disconnect all other users before disconnecting connection owner account. [#41923]
- Components: Export the `getRedirectUrl` function with subpath. [#41078]

### Changed
- Code: Use function-style `exit()` and `die()` with a default status code of 0. [#41167]
- Connection: Allow pre-selected login providers. [#42662]
- Connection: Display connection status on Users page independent of the SSO module. [#41794]
- General: Indicate compatibility with WordPress 6.8. [#42701]
- Update dependencies. [#42564]
- Updated package dependencies. [#40980] [#41099] [#41286] [#41491] [#41577] [#41659] [#42163] [#42180] [#42384] [#42511] [#42809] [#42815]

## 0.4.0 - 2025-01-09
### Changed
- Updated dependencies. [#40286]
- Updated package dependencies. [#40116] [#40258] [#40288] [#40363] [#40515] [#40564] [#40693] [#40792] [#40815]

### Removed
- General: Update minimum PHP version to 7.2. [#40147]
- General: Update minimum WordPress version to 6.6. [#40146]

### Fixed
- E2E Tests: Only install single browser used by Playwright. [#40827]

## 0.3.0 - 2024-11-11
### Added
- Enable test coverage. [#39961]

### Changed
- General: Indicate compatibility with the upcoming version of WordPress - 6.6. [#37962]
- General: Indicate compatibility with the upcoming version of WordPress - 6.7. [#39786]
- Only include `wp-polyfill` as a script dependency when needed. [#39629]
- Updated package dependencies. [#38132] [#38228] [#38235] [#38662] [#38822] [#39004] [#39111] [#39176] [#39278] [#39288] [#39302] [#39332] [#39594] [#39653] [#39707] [#39999] [#40060]

### Removed
- Connection: Removed deprecated method features_available [#39442]
- Connection: Removed features_enabled deprecated method [#39475]
- General: Update WordPress version requirements to WordPress 6.5. [#38382]

### Fixed
- Lossless image optimization of images in projects/plugins [subdirectories from a* through social] [#38573]

## 0.2.1 - 2024-06-12
### Changed
- Dashboard: Switch to a smaller and faster dependency (`clsx`) to handle class names. [#37708]
- Dashboard: Update the connection screen's messaging to make our Terms of Service clearer. [#37536]
- Dependencies: Remove the 'jetpack-identity-crisis' dependency. [#36968]
- Dependencies: Update multiple dependencies. [#37669] [#37767] [#37776] [#37796]

## 0.2.0 - 2024-05-28
### Added
- Add autotagger and autorelease to composer.json to enable auto-tagging and auto-release actions [#37143]

### Changed
- Updated package dependencies. [#37147]

### Removed
- Remove the Plugin Installer package dependency. [#37430]

## 0.1.0 - 2024-04-30
### Added
- Added connected state content and site disconnection flow. [#36747]
- Added connection card [#36664]
- Added details about sharing information with Automattic to the connection card. [#36729]
- Added reconnection flow to the A4A client plugin. [#37036]
- Add Woocommerce event remove_order_items to Jetpack Sync [#33748]
- General: add first version of the plugin's readme and assets. [#36796]
- General: add modal displayed when deactivating the plugin. [#36523]
- Initial commit for the plugin’s infrastructure. [#36353]
- Packages: add version tracking for identity-crisis package. [#36635]

### Changed
- General: update WordPress version requirements to WordPress 6.4. [#37047]
- General: use wp_admin_notice function introduced in WP 6.4 to display notices. [#37051]
- Updated details about sharing data with WordPress.com [#37039]
- Updated package dependencies. [#36585] [#36760] [#36775] [#36788]

### Removed
- Removed the Jetpack-branded header and footer from the plugin. [#36930]

### Fixed
- Fix post-connection redirect URL. [#36960]
