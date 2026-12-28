# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.31.0] - 2026-12-28
### Changed
- Admin menu: Keep the Plugins menu in wp-admin on WordPress.com sites. [#56516]

### Removed
- Admin menu: Remove Admin_Menu::add_plugins_menu(), Base_Admin_Menu::update_menu() and Base_Admin_Menu::has_visible_items(), as the Plugins menu stays in wp-admin. [#56516]

## [0.30.10] - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## [0.30.9] - 2026-12-16
### Changed
- Update package dependencies. [#55217]

### Removed
- Admin menu: Remove the jetpack_masterbar_upsell_nudge filter. [#55893]

## [0.30.8] - 2026-12-11
### Changed
- Update dependencies. [#56025]

## [0.30.7] - 2026-12-07
### Changed
- Update package dependencies. [#55595] [#55619] [#55623]

### Fixed
- Admin color schemes: Make the sidebar upsell nudge follow the core color scheme, including while picking one on the profile page. [#55707]

## [0.30.6] - 2026-11-30
### Removed
- Admin color schemes: Remove the Fresh admin bar overrides, so Fresh uses core's icon colors on WordPress 7.2. [#55373]

## [0.30.5] - 2026-11-23
### Changed
- Internal updates.

## [0.30.4] - 2026-11-16
### Changed
- Update package dependencies. [#54703]

## [0.30.3] - 2026-11-09
### Changed
- Update dependencies. [#54497]
- Update package dependencies. [#54512]

## [0.30.2] - 2026-11-02
### Changed
- Update package dependencies. [#53869] [#54382]

### Fixed
- Admin menu: Keep the open mobile menu above page headers such as WooCommerce's. [#54341]

## [0.30.1] - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## [0.30.0] - 2026-10-26
### Added
- Admin menu: Add the jetpack_masterbar_upsell_nudge filter so the rendered upsell nudge can be suppressed. [#51815]

## [0.29.5] - 2026-10-19
### Changed
- Update package dependencies. [#53004]

## [0.29.4] - 2026-10-14
### Changed
- Update dependencies.

## [0.29.3] - 2026-10-12
### Changed
- Internal updates.

## [0.29.2] - 2026-10-05
### Changed
- Update package dependencies. [#52999]

## [0.29.1] - 2026-09-29
### Changed
- Admin color schemes: Ask users who still use a WordPress.com-specific color scheme to switch. [#52793]
- Admin color schemes: Mark the WordPress.com-specific color schemes as deprecated and list them last on the profile page. [#52793]

## [0.29.0] - 2026-09-28
### Added
- DIFM Express: Show Posts, Media and Pages in wp-admin while a build is still awaiting the customer's content. [#52237]

## [0.28.3] - 2026-09-21
### Changed
- Admin menu: Restore the default "WooCommerce" label for the WooCommerce menu item on Commerce and Commerce-trial sites, reverting the "Store setup" relabel. [#52392]
- Update package dependencies. [#52187]

## [0.28.2] - 2026-09-15
### Changed
- Update dependencies. [#52269]

## [0.28.1] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [0.28.0] - 2026-09-01
### Removed
- Minimum supported PHP version is now 7.4. [#51515]

### Fixed
- Admin color schemes: Render the checked checkbox and radio marks in white, matching core. [#51774]

## [0.27.38] - 2026-08-25
### Fixed
- Admin color schemes: Stop labelling the Fresh scheme "Default", which duplicated the Default (Modern) entry on WordPress 7.0. [#51376]

## [0.27.37] - 2026-08-20
### Changed
- Update package dependencies. [#51008]

### Removed
- Remove a dead CSS rule for the Jetpack release post modal, which no longer exists. [#51402]

## [0.27.36] - 2026-08-03
### Changed
- Relabel the WooCommerce admin menu item to "Store setup" on Commerce and Commerce-trial sites. [#50203]

## [0.27.35] - 2026-07-27
### Changed
- Update dependencies. [#50719]
- Update package dependencies. [#50751] [#50753]

## [0.27.34] - 2026-07-20
### Changed
- Update dependencies. [#50551]
- Update package dependencies. [#50529]

## [0.27.33] - 2026-07-13
### Changed
- Update dependencies. [#50360]

### Fixed
- Fix the sidebar notice dismiss icon being invisible against the dark admin menu background. [#50381]

## [0.27.32] - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183]

## [0.27.31] - 2026-06-29
### Changed
- Update dependencies. [#50001]

## [0.27.30] - 2026-06-25
### Changed
- Update package dependencies. [#49831]

## [0.27.29] - 2026-06-22
### Changed
- Update package dependencies. [#49631] [#49691] [#49757]

## [0.27.28] - 2026-06-15
### Changed
- Update package dependencies. [#49273]

## [0.27.27] - 2026-06-08
### Changed
- Update dependencies. [#49354]

## [0.27.26] - 2026-05-25
### Changed
- Update package dependencies. [#48405]

## [0.27.25] - 2026-05-19
### Changed
- Update package dependencies. [#48695]

## [0.27.24] - 2026-05-11
### Changed
- Update dependencies.

## [0.27.23] - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## [0.27.22] - 2026-04-27
### Changed
- Update package dependencies. [#48302]

## [0.27.21] - 2026-04-20
### Changed
- Update package dependencies. [#48106]

## [0.27.20] - 2026-04-09
### Changed
- Update package dependencies. [#47890]

## [0.27.19] - 2026-04-06
### Changed
- Update dependencies.

## [0.27.18] - 2026-03-30
### Changed
- Update package dependencies. [#47818]

## [0.27.17] - 2026-03-23
### Changed
- Update package dependencies. [#47684]

## [0.27.16] - 2026-03-16
### Changed
- Update dependencies. [#47472]

## [0.27.15] - 2026-03-09
### Changed
- Update package dependencies. [#47496]

## [0.27.14] - 2026-02-26
### Changed
- Admin Menu: Move Upgrades menu registration to jetpack-mu-wpcom for all admin interfaces. [#47146]
- Update package dependencies. [#47288] [#47300]

### Fixed
- Fix admin menu upsell banner layout shift by rendering server-side instead of via AJAX. [#47268]

## [0.27.13] - 2026-02-23
### Changed
- Update package dependencies. [#47173]

## [0.27.12] - 2026-02-16
### Changed
- Update package dependencies. [#47099]

## [0.27.11] - 2026-02-10
### Changed
- Update package dependencies. [#46936] [#47002]

### Fixed
- Admin Menu: Fix passing JSON string instead of array to JITM `get_messages()`. [#46906]

## [0.27.10] - 2026-02-02
### Changed
- Update package dependencies. [#46854]

## [0.27.9] - 2026-01-26
### Changed
- Update dependencies.

## [0.27.8] - 2026-01-19
### Changed
- Update package dependencies. [#46552] [#46647]

## [0.27.7] - 2026-01-09
### Changed
- Update package dependencies. [#46456]

## [0.27.6] - 2025-12-22
### Changed
- Update dependencies. [#46381]

## [0.27.5] - 2025-12-15
### Changed
- Update dependencies. [#46271]

## [0.27.4] - 2025-12-08
### Fixed
- Ensure proper flags are used with `json_encode()`. [#46092]

## [0.27.3] - 2025-12-01
### Changed
- Update package dependencies. [#46143]

## [0.27.2] - 2025-11-18
### Changed
- Update package dependencies. [#45961]

## [0.27.1] - 2025-11-17
### Changed
- Update package dependencies. [#45915]

## [0.27.0] - 2025-11-03
### Changed
- Don't translate product names. [#43961]
- Update dependencies. [#45664]

## [0.26.0] - 2025-10-20
### Fixed
- Show Additional CSS nudges on both Simple and Atomic, independently of the admin interface. [#45458]

## [0.25.0] - 2025-10-10
### Removed
- Admin Menu: Remove `P2_Admin_Menu` class. [#45355]

## [0.24.0] - 2025-10-06
### Changed
- Admin Menu: Use original menu order for self-hosted Jetpack sites in Calypso. [#45336]
- Clean up the code for quick switcher after RDV. [#45353]
- Update package dependencies. [#45334]

### Removed
- Admin Menu: Remove unused menu registrations. [#45351]

## [0.23.3] - 2025-09-29
### Changed
- Internal updates.

## [0.23.2] - 2025-09-22
### Changed
- Update dependencies.

## [0.23.1] - 2025-09-19
### Changed
- Update package dependencies. [#45173] [#45229]

## [0.23.0] - 2025-09-15
### Changed
- Update package dependencies. [#45127] [#45128]

### Removed
- Admin Menu: Remove Settings > Newsletter. [#45041]

## [0.22.3] - 2025-09-08
### Changed
- Update package dependencies. [#45027]

## [0.22.2] - 2025-09-01
### Changed
- Internal updates.

## [0.22.1] - 2025-08-25
### Fixed
- Fix the target upsell plan for the Additional CSS feature (needed for WP Cloud Personal sites). [#44838]

## [0.22.0] - 2025-08-18
### Removed
- Admin Menu: Remove "Settings > Podcasting". [#44750]
- Admin Menu: Remove "Tools > Monetize". [#44748]
- Admin Menu: Remove "Users > Subscribers". [#44749]

## [0.21.0] - 2025-08-14
### Changed
- Admin Menu: Move Jetpack menu before Posts. [#44733]
- Update package dependencies. [#44701]

## [0.20.0] - 2025-08-11
### Changed
- Admin Menu: Move "Hosting > Marketing" to "Tools > Marketing". [#44663]
- Update dependencies. [#44673]
- Update package dependencies. [#44677]

### Deprecated
- Admin Menu: Deprecate "Settings > Newsletter". [#44630]

## [0.19.2] - 2025-08-04
### Removed
- Remove Dashboard link from Jetpack admin menu. [#44565]

## [0.19.1] - 2025-07-28
### Changed
- Internal updates.

## [0.19.0] - 2025-07-21
### Changed
- Update package dependencies. [#44356]

### Deprecated
- Admin Menu: Deprecate "Settings > Podcasting" menu. [#44367]
- Admin Menu: Deprecate "Tools > Monetize" menu. [#44216]
- Admin Menu: Deprecate "Users > Subscribers" menu. [#44302]

## [0.18.2] - 2025-07-14
### Changed
- Update dependencies. [#44229]

## [0.18.1] - 2025-07-07
### Changed
- Update package dependencies. [#44148] [#44151]

## [0.18.0] - 2025-06-30
### Changed
- Admin Menu: Show Jetpack > Stats to Calypso users. [#44090]

### Fixed
- Admin Menu: Add JITM upsells back to default admin interface. [#44125]
- Phan: Clean up error due to errant file reference. [#44031]

## [0.17.11] - 2025-06-23
### Changed
- Admin Menu: Consolidate "Dashboard" and "My Home" menus. [#43983]
- Update dependencies. [#44002]
- Update package dependencies. [#44020]

## [0.17.10] - 2025-06-16
### Changed
- Update package dependencies. [#43914]

## [0.17.9] - 2025-06-09
### Changed
- Forms: Update Feedback menu slug to point to forms inbox. [#43780]

## [0.17.8] - 2025-06-06
### Fixed
- Fix the Jetpack submenu order for WordPress.com sites that use Nav Unification. [#43781]

## [0.17.7] - 2025-06-05
### Changed
- Update dependencies. [#43785]

## [0.17.6] - 2025-06-03
### Changed
- Update package dependencies. [#43734]

## [0.17.5] - 2025-06-02
### Changed
- Update package dependencies. [#43710]

## [0.17.4] - 2025-05-26
### Changed
- Update package dependencies. [#43516] [#43578]

## [0.17.3] - 2025-05-19
### Changed
- Update package dependencies. [#43398]

## [0.17.2] - 2025-05-12
### Changed
- Update package dependencies. [#43400]

### Fixed
- Add "Additional CSS" in the Appearance menu for Atomic sites. [#43272]

## [0.17.1] - 2025-05-05
### Changed
- Update package dependencies. [#43326]

### Fixed
- Linting: Address final rules in WordPress Stylelint config. [#43296]
- Linting: Do additional stylesheet cleanup. [#43247]

## [0.17.0] - 2025-04-28
### Removed
- Remove unused Phan exception. [#43063]

### Fixed
- Code: Remove unneeded `data:` URI components. [#43227]
- Linting: Fix more Stylelint violations. [#43213]

## [0.16.1] - 2025-04-21
### Fixed
- Add translation context to Search menu item. [#43094]

## [0.16.0] - 2025-04-14
### Changed
- Admin Menu: Update the icon of WooCommerce for the Woo installation. [#43029]

### Removed
- Color Scheme: Clean up `*-rgb` CSS variables. [#42960]
- Remove the site card from the admin sidebar. [#42499]

### Fixed
- Linting: Clean up various Stylelint violations. [#43010]
- Linting: Format SCSS imports consistently. [#43018]
- Linting: Update stylesheets to use WordPress rules for fonts and colors. [#42920] [#42928]
- Linting: Use double colon notation for pseudo-element selectors. [#43019]

## [0.15.1] - 2025-04-07
### Changed
- Code: First pass of style coding standards. [#42734]

## [0.15.0] - 2025-04-04
### Changed
- Stop using RDV experiment assignment. [#42765]

## [0.14.4] - 2025-04-02
### Changed
- Update dependencies. [#42820]
- Update package dependencies. [#42809]

## [0.14.3] - 2025-03-31
### Changed
- Internal updates.

## [0.14.2] - 2025-03-24
### Changed
- Update dependencies. [#42564]

### Fixed
- Admin Color Scheme: Fix colors in the Aquatic color scheme. [#42632]
- Site Badge: Update styles of the Coming Soon badge. [#42496]

## [0.14.1] - 2025-03-18
### Changed
- Update package dependencies. [#42511]

## [0.14.0] - 2025-03-17
### Added
- Add subscribers in WP Admin boilerplate. [#42066]

### Fixed
- Upsell to correct plan in Additional CSS customizer menu when running the Global Styles experiment. [#42471]

## [0.13.2] - 2025-03-12
### Changed
- Internal updates.

## [0.13.1] - 2025-03-10
### Changed
- Internal updates.

## [0.13.0] - 2025-03-03
### Changed
- Admin Color Schemes: Update color schemes to match Calypso. [#40908]
- Update package dependencies. [#42163]

### Removed
- Masterbar: Remove My Mailboxes admin link. [#40885]

### Fixed
- Admin menu: do not display the dashboard switcher button twice. [#42068]

## [0.12.4] - 2025-02-24
### Changed
- Internal updates.

## [0.12.3] - 2025-02-17
### Fixed
- JITMs: Ensure we offer the same shortcircuit as in other elements where JITMs can be injected. [#41380]

## [0.12.2] - 2025-02-10
### Changed
- Update package dependencies. [#41491]

## [0.12.1] - 2025-02-03
### Changed
- Phan: Update baselines. [#41263]
- Update package dependencies. [#41286]

## [0.12.0] - 2025-01-27
### Added
- Hide the calypso based Performance menu item on wordpress.com, show page-optimize based Performance menu item on Atomic sites. [#41145]

### Removed
- Remove classic view admin notice from general settings (for Atomic sites). [#41155]

## [0.11.0] - 2025-01-20
### Changed
- Add watch command in the masterbar package. [#41066]
- Code: Use function-style exit() and die() with a default status code of 0. [#41167]
- Updated package dependencies. [#41099]

### Removed
- Removed Settings > Security menu item from wpcom atomic sites in the hold out experiment. [#41112]

## [0.10.6] - 2025-01-10
### Changed
- Fixes the self-hosted link when WooCommerce is installed alongside SSO. [#40840]

## [0.10.5] - 2025-01-06
### Changed
- Updated package dependencies. [#40784] [#40792] [#40831]

## [0.10.4] - 2024-12-23
### Fixed
- Exclude the wpcom_admin_interface from the admin_menu action. [#40669]

## [0.10.3] - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

## [0.10.2] - 2024-12-04
### Changed
- Updated package dependencies. [#40363]

## [0.10.1] - 2024-11-25
### Changed
- Updated dependencies. [#40286]
- Updated package dependencies. [#40258] [#40288]

## [0.10.0] - 2024-11-18
### Removed
- General: Update minimum PHP version to 7.2. [#40147]

### Fixed
- Update the upgrade nudge for Additional CSS with the correct plan names. [#40107]

## [0.9.9] - 2024-11-11
### Changed
- Updated package dependencies. [#39999] [#40060]

## [0.9.8] - 2024-11-04
### Added
- Enable test coverage. [#39961]

### Fixed
- Fix PHPUnit coverage warnings. [#39989]

## [0.9.7] - 2024-10-28
### Changed
- Updated package dependencies. [#39910]

## [0.9.6] - 2024-10-14
### Changed
- Updated package dependencies. [#39707]

### Fixed
- Admin bar: Clean up WPCOM_ADMIN_BAR_UNIFICATION feature flag. [#39692]

## [0.9.5] - 2024-10-07
### Changed
- Updated package dependencies. [#39594]
- Update Jetpack Scan link. [#39619]

## [0.9.4] - 2024-09-30
### Changed
- Remove user connection nudges where they aren't needed. Add user connection nudges where needed [#39533]

### Removed
- Masterbar: Remove User Info side-panel [#39546]

### Fixed
- Admin bar: don't enqueue obsolete Core CSS overrides for Default scheme [#39453]

## [0.9.3] - 2024-09-23
### Changed
- Update dependencies.

## [0.9.2] - 2024-09-16
### Fixed
- Admin bar: align colors with Calypso's [#39314]
- Help Center: Fix the icon color when previewing color scheme [#39371]

## [0.9.1] - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## [0.9.0] - 2024-09-09
### Added
- Admin menu: Add text-overflow ellipsis for the site title and domain. [#39224]

### Changed
- Enable Users -> Profile (profile.php) on all sites [#39181]
- Updated package dependencies. [#39176]

### Fixed
- Hosting Configuration: Make the menu title under the settings the same as the destination [#39183]

## [0.8.1] - 2024-08-30
### Changed
- Updated package dependencies. [#39111]

## [0.8.0] - 2024-08-23
### Changed
- Remove locale sync [#39009]
- Updated package dependencies. [#39004]

### Fixed
- Inconsistent Color Scheme when previewing on Simple Default [#39048]

## [0.7.0] - 2024-08-21
### Changed
- Site Level User Profile: expose all relevant fields on profile.php [#38949]

### Fixed
- Revert recent SVG image optimizations. [#38981]

## [0.6.1] - 2024-08-19
### Changed
- Updated package dependencies. [#38662]

### Fixed
- Lossless image optimization for images (should improve performance with no visible changes). [#38750]

## [0.6.0] - 2024-07-29
### Changed
- Remove Browse sites from sidebar as it's on WordPress logo in masterbar [#38547]

## [0.5.0] - 2024-07-22
### Added
- Add background color to address overlapping. [#38438]

### Changed
- Nav Redesign: Use Core admin bar for Simple and Atomic Default-view sites. [#38419]

## [0.4.0] - 2024-07-18
### Changed
- Admin Bar: Make it consistent between Calypso and WP Admin regardless of the value of Admin Interface Style [#38399]

### Fixed
- Masterbar: Fix undefined array key warning in Base_Admin_Menu::hide_parent_of_hidden_submenus [#38363]

## [0.3.1] - 2024-07-15
### Fixed
- Hide "My Mailboxes" link on P2 sites [#38232]

## [0.3.0] - 2024-07-08
### Changed
- As we've launched untangling & nav redesign, the wpcom_is_nav_redesign_enabled() function name is not relevant anymore and can be confusing for future developers, so we replace it with the equivalent get_option call. [#38197]
- Updated package dependencies. [#38132]

### Fixed
- Fixes scrollbar issue if upsell nudge is loaded in specific viewport. [#38170]

## [0.2.5] - 2024-06-28
### Changed
- Internal updates.

## [0.2.4] - 2024-06-26
### Changed
- Internal updates.

## [0.2.3] - 2024-06-26
### Fixed
- For sites with Classic view, don't load the masterbar package except the admin color schemes functionality. [#38020]

## [0.2.2] - 2024-06-25
### Fixed
- Masterbar: Fix missing private badge on admin menu for private WoA sites [#38026]

## [0.2.1] - 2024-06-25
### Fixed
- Profile: Restore profile fields on Classic interface [#38016]

## [0.2.0] - 2024-06-21
### Changed
- Masterbar: Require and use 'jetpack-masterbar' package in jetpack-mu-wpcom [#37812]

### Fixed
- Masterbar: Remove old fly panel [#37764]

## [0.1.1] - 2024-06-17
### Changed
- Updated package dependencies. [#37796]

### Fixed
- Color Schemes: Fix Sakura color issues on masterbar [#37806]

## 0.1.0 - 2024-06-10
### Added
- Initial version. [#37277]

### Changed
- Auto-labeling: label changes to the Masterbar feature in the Masterbar package. [#37309]
- Masterbar: Copy module code to package [#37342]
- Notifications: Change Icon [#37676]
- Updated package dependencies. [#37669] [#37706]

[0.31.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.10...v0.31.0
[0.30.10]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.9...v0.30.10
[0.30.9]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.8...v0.30.9
[0.30.8]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.7...v0.30.8
[0.30.7]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.6...v0.30.7
[0.30.6]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.5...v0.30.6
[0.30.5]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.4...v0.30.5
[0.30.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.3...v0.30.4
[0.30.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.2...v0.30.3
[0.30.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.1...v0.30.2
[0.30.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.30.0...v0.30.1
[0.30.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.29.5...v0.30.0
[0.29.5]: https://github.com/Automattic/jetpack-masterbar/compare/v0.29.4...v0.29.5
[0.29.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.29.3...v0.29.4
[0.29.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.29.2...v0.29.3
[0.29.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.29.1...v0.29.2
[0.29.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.29.0...v0.29.1
[0.29.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.28.3...v0.29.0
[0.28.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.28.2...v0.28.3
[0.28.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.28.1...v0.28.2
[0.28.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.28.0...v0.28.1
[0.28.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.38...v0.28.0
[0.27.38]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.37...v0.27.38
[0.27.37]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.36...v0.27.37
[0.27.36]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.35...v0.27.36
[0.27.35]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.34...v0.27.35
[0.27.34]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.33...v0.27.34
[0.27.33]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.32...v0.27.33
[0.27.32]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.31...v0.27.32
[0.27.31]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.30...v0.27.31
[0.27.30]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.29...v0.27.30
[0.27.29]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.28...v0.27.29
[0.27.28]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.27...v0.27.28
[0.27.27]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.26...v0.27.27
[0.27.26]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.25...v0.27.26
[0.27.25]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.24...v0.27.25
[0.27.24]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.23...v0.27.24
[0.27.23]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.22...v0.27.23
[0.27.22]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.21...v0.27.22
[0.27.21]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.20...v0.27.21
[0.27.20]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.19...v0.27.20
[0.27.19]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.18...v0.27.19
[0.27.18]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.17...v0.27.18
[0.27.17]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.16...v0.27.17
[0.27.16]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.15...v0.27.16
[0.27.15]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.14...v0.27.15
[0.27.14]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.13...v0.27.14
[0.27.13]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.12...v0.27.13
[0.27.12]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.11...v0.27.12
[0.27.11]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.10...v0.27.11
[0.27.10]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.9...v0.27.10
[0.27.9]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.8...v0.27.9
[0.27.8]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.7...v0.27.8
[0.27.7]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.6...v0.27.7
[0.27.6]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.5...v0.27.6
[0.27.5]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.4...v0.27.5
[0.27.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.3...v0.27.4
[0.27.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.2...v0.27.3
[0.27.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.1...v0.27.2
[0.27.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.27.0...v0.27.1
[0.27.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.26.0...v0.27.0
[0.26.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.25.0...v0.26.0
[0.25.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.24.0...v0.25.0
[0.24.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.23.3...v0.24.0
[0.23.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.23.2...v0.23.3
[0.23.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.23.1...v0.23.2
[0.23.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.23.0...v0.23.1
[0.23.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.22.3...v0.23.0
[0.22.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.22.2...v0.22.3
[0.22.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.22.1...v0.22.2
[0.22.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.22.0...v0.22.1
[0.22.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.21.0...v0.22.0
[0.21.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.20.0...v0.21.0
[0.20.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.19.2...v0.20.0
[0.19.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.19.1...v0.19.2
[0.19.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.19.0...v0.19.1
[0.19.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.18.2...v0.19.0
[0.18.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.18.1...v0.18.2
[0.18.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.18.0...v0.18.1
[0.18.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.11...v0.18.0
[0.17.11]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.10...v0.17.11
[0.17.10]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.9...v0.17.10
[0.17.9]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.8...v0.17.9
[0.17.8]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.7...v0.17.8
[0.17.7]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.6...v0.17.7
[0.17.6]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.5...v0.17.6
[0.17.5]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.4...v0.17.5
[0.17.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.3...v0.17.4
[0.17.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.2...v0.17.3
[0.17.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.1...v0.17.2
[0.17.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.17.0...v0.17.1
[0.17.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.16.1...v0.17.0
[0.16.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.16.0...v0.16.1
[0.16.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.15.1...v0.16.0
[0.15.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.15.0...v0.15.1
[0.15.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.14.4...v0.15.0
[0.14.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.14.3...v0.14.4
[0.14.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.14.2...v0.14.3
[0.14.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.14.1...v0.14.2
[0.14.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.14.0...v0.14.1
[0.14.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.13.2...v0.14.0
[0.13.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.13.1...v0.13.2
[0.13.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.13.0...v0.13.1
[0.13.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.12.4...v0.13.0
[0.12.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.12.3...v0.12.4
[0.12.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.12.2...v0.12.3
[0.12.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.12.1...v0.12.2
[0.12.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.12.0...v0.12.1
[0.12.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.11.0...v0.12.0
[0.11.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.10.6...v0.11.0
[0.10.6]: https://github.com/Automattic/jetpack-masterbar/compare/v0.10.5...v0.10.6
[0.10.5]: https://github.com/Automattic/jetpack-masterbar/compare/v0.10.4...v0.10.5
[0.10.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.10.3...v0.10.4
[0.10.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.10.2...v0.10.3
[0.10.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.10.1...v0.10.2
[0.10.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.10.0...v0.10.1
[0.10.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.9...v0.10.0
[0.9.9]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.8...v0.9.9
[0.9.8]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.7...v0.9.8
[0.9.7]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.6...v0.9.7
[0.9.6]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.5...v0.9.6
[0.9.5]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.4...v0.9.5
[0.9.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.3...v0.9.4
[0.9.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.2...v0.9.3
[0.9.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.1...v0.9.2
[0.9.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.9.0...v0.9.1
[0.9.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.8.1...v0.9.0
[0.8.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.8.0...v0.8.1
[0.8.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.6.1...v0.7.0
[0.6.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.6.0...v0.6.1
[0.6.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.3.1...v0.4.0
[0.3.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.2.5...v0.3.0
[0.2.5]: https://github.com/Automattic/jetpack-masterbar/compare/v0.2.4...v0.2.5
[0.2.4]: https://github.com/Automattic/jetpack-masterbar/compare/v0.2.3...v0.2.4
[0.2.3]: https://github.com/Automattic/jetpack-masterbar/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/Automattic/jetpack-masterbar/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/Automattic/jetpack-masterbar/compare/v0.1.1...v0.2.0
[0.1.1]: https://github.com/Automattic/jetpack-masterbar/compare/v0.1.0...v0.1.1
