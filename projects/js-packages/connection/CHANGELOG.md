# Changelog

### This is a list detailing changes for the Jetpack RNA Connection Component releases.

## [2.24.1] - 2026-12-28
### Added
- Add the connect source for the notice about demoting the connection owner. [#56373]

## [2.24.0] - 2026-12-21
### Added
- Add a disconnectSite store action that records a site disconnect in the connection store, and use it in DisconnectDialog. [#55911]
- Add product_card, onboarding, product_interstitial and connection_screen placements for registration failure events, and pass the tracking options through ConnectScreen. [#56149]
- Product checkout: Let callers set where checkout's Back button goes. [#56183]

## [2.23.2] - 2026-12-17
### Changed
- Update dependencies.

## [2.23.1] - 2026-12-17
### Changed
- Update dependencies.

## [2.23.0] - 2026-12-16
### Added
- Add a connection entry-point name for the newsletter Email Design screen. [#56167]
- Track site registration and connection hand-off failures by page, placement and error code. [#55653]

### Changed
- Manage connection dialog: Offer the ownership transfer to any connected administrator the site allows, not only the owner. [#55900]
- Update package dependencies. [#55217]

### Fixed
- Pricing: Show the introductory period and renewal price when connecting a site. [#56253]

## [2.22.2] - 2026-12-10
### Changed
- Update dependencies.

## [2.22.1] - 2026-12-10
### Changed
- Update dependencies.

## [2.22.0] - 2026-12-10
### Added
- Add jetpack_protect_dashboard_monitor to CONNECTION_FROM. [#55797]

### Removed
- Remove the deprecated `runConnectionHealthCheck` action. [#55555]

## [2.21.3] - 2026-12-07
### Added
- Add jetpack_ai_hub_mcp, jetpack_ai_hub_notice_user, jetpack_ai_hub_notice_site and jetpack_ai_hub_notice_reconnect to CONNECTION_FROM. [#55796]

### Fixed
- Checkout workflow: Stop the purchase button staying busy when a product availability check throws instead of rejecting. [#55836]

## [2.21.2] - 2026-12-04
### Changed
- Update package dependencies. [#55619] [#55621]

### Deprecated
- ManageConnectionDialog: Deprecate the `connectedUser` prop; the dialog reads the viewer from the connection store. [#55805]

### Fixed
- Ownership transfer: Show the right copy to an administrator who is not the connection owner, including one who transfers ownership to themselves. [#55637]
- Safe Mode: Say that the site is no longer in Safe Mode when an admin chooses to stay in Safe Mode after it ended. [#55556]
- Tell a firewall or security plugin's block page apart from extra output when a request to the site fails, instead of suggesting to deactivate plugins. [#55634]

## [2.21.1] - 2026-12-01
### Changed
- Update dependencies.

## [2.21.0] - 2026-11-30
### Added
- Safe Mode: Add a step-by-step guide to the new Safe Mode screen, for administrators who are not sure which answer fits. [#55389]
- Safe Mode: Add the "Another address for this same site" answer and its result to the new Safe Mode screen. [#55182]
- Safe Mode: Record Tracks events when the new Safe Mode screen is seen, when its questions and step-by-step guide are used, and when its actions start, succeed, or fail. [#55183]
- Safe Mode: Tell the admin when a failed fresh connection has left the site disconnected. [#55384]
- Safe Mode screen: Leave or reload the page after an action by default, and export `onIdentityCrisisActionSuccess` for hosts that change one action. [#55181]

### Changed
- Safe Mode: Improve the design of the new screen, behind a feature flag, and disable a host's own actions while an action runs. [#55460]
- Share one set of messages for failed requests to the site’s REST API between the connect screen and Safe Mode, worded to fit any request. [#55435]

### Fixed
- Safe Mode: On the new screen, behind the `connection-idc-screen` flag, keep offering only Try again once a failed fresh connection has disconnected the site, also after a later failure or reopening the screen, and only Reload once the site has left Safe Mode in another tab. [#55402]

## [2.20.0] - 2026-11-23
### Added
- Add a getIdentityCrisis selector for the Safe Mode state. [#55014]
- Add a `from` option to useIdentityCrisisActions(), and connection_safe_mode_notice and my_jetpack_safe_mode to CONNECTION_FROM. [#55099]
- Add the building blocks for the new Safe Mode screen: an actions hook, a layout, an address diagram, migrated and non-admin views, and error messages that name the cause. [#55022]
- Safe Mode: Add the question flow to the new Safe Mode screen. [#55143]
- Safe Mode: Let the new Safe Mode screen run on the Connectors card, including on a site where Safe Mode is already confirmed. [#55167]

## [2.19.1] - 2026-11-17
### Changed
- Update dependencies.

## [2.19.0] - 2026-11-16
### Added
- Add a connection name for the Monetize dashboard, and export the connection names on their own. [#54684]
- Add a connection name for the Monetize Settings tab. [#54662]

### Changed
- Update package dependencies. [#54703]

### Fixed
- Connect prompt: Only offer to make the viewer the connection owner when connecting would do so. [#54469]
- Fix the connect button getting stuck when the authorization URL fails to load, and show the error on the shared connect screens. [#54613]
- Restore Connection: Keep the progress indicator on screen until the redirect to WordPress.com. [#54744]
- Send connection requests to the site's REST API even before a connection component has rendered. [#54655]

## [2.18.0] - 2026-11-06
### Added
- Transfer connection ownership: Note that moving a Jetpack plan is an additional step, and link to the support doc on transferring a plan.

## [2.17.0] - 2026-11-04
### Added
- Add CONNECTION_FROM entry-point names with isStandardEntryPoint() and isUnifiedConnectionFlow(), and warn in development when a connect link has no `from`, a legacy `from`, or no return URL. [#54498]

### Changed
- Update package dependencies. [#54512]

## [2.16.0] - 2026-11-02
### Changed
- Tracking: Send a null context instead of `jetpack-dashboard` when the connection dialogs get none, and add a ConnectionPlacement placement option to the dialogs, the ownership transfer and the error notice. [#54214]
- Update package dependencies. [#53869]

### Fixed
- Show connection owner and administrator names containing characters like & correctly. [#54197]

## [2.15.0] - 2026-10-28
### Added
- Add a refreshConnectionStatus() store action that reads the site's connection status from the server again. [#53941]
- Tracking: Add trackConnectionEvent() and bumpConnectionStat() helpers, and record Tracks events from the ownership transfer, owner disconnect and protected owner dialogs. [#54059]

### Fixed
- Record the offline mode that setIsOfflineMode() is given. [#53941]

## [2.14.0] - 2026-10-26
### Added
- Add a get-calypso-origin subpath export, so a bundle can get the Calypso origin without loading the connection store. [#53721]
- Add `getTracksIdentity()` and `initializeTracksIdentity()` helpers that identify the viewer to Tracks by their WordPress.com account. [#53861]
- Ask for confirmation before disconnecting your user account, and offer to transfer ownership first when you own the connection. [#53865]
- Connection error notice: Add a ConnectionErrorView component that renders an existing useConnectionErrorNotice() result, and let the reconnect flow return to a chosen page via `reconnectRedirectUrl` and `reconnectFrom`. [#53596]
- Connect screen and ConnectButton: Show clear messages for every registration failure (WordPress.com rejected or couldn't verify the site, the site's own REST request failed, or the site couldn't reach WordPress.com), with the underlying cause underneath when it helps (for example the network error). [#53289]
- Support React 19. [#53882]

### Changed
- Describe the ownership lock from one place, so a badge and the confirmation dialog cannot say it differently, and name the owner disconnect dialog in sentence case. [#54034]
- Update package dependencies. [#53951]

## [2.13.2] - 2026-10-20
### Changed
- Add `isInSafeMode` to the connection status type and the local `displayName` and `email` to the current user type. [#53785]

## [2.13.1] - 2026-10-19
### Changed
- Update package dependencies. [#53806]

## [2.13.0] - 2026-10-15
### Added
- Transfer connection ownership to another connected administrator from the Connectors page. [#53581]

## [2.12.1] - 2026-10-15
### Changed
- Update package dependencies. [#53004]

## [2.12.0] - 2026-10-14
### Added
- Add a component for transferring connection ownership, and offer it from the manage connection dialog instead of linking out to WordPress.com. The connection owner can now be updated in the store, so surfaces reflect a transfer without a page reload. [#53359]
- Add the registration failure reason to the connection status type. [#51177]

## [2.11.1] - 2026-10-12
### Changed
- Update dependencies.

## [2.11.0] - 2026-10-06
### Fixed
- Checkout workflow: Stop the busy state and return a checkoutError when site registration or the product lookup fails, and show an error on the Required Plan connect screen. [#53069]

## [2.10.0] - 2026-10-05
### Added
- Add a confirmation dialog an administrator uses to become the protected owner. [#52980]
- Add a dialog for the confirmed owner to release protected ownership of a site. [#53028]

### Deprecated
- Deprecate `runConnectionHealthCheck`, which is now a no-op. [#52977]

### Removed
- Remove the `includeHealthErrors` option from `useConnectionErrorNotice` and `ConnectionError`, along with the connection health-check store state and selector. [#52977]

## [2.9.0] - 2026-09-29
### Added
- Add protected owner selectors and types to the connection store. [#52861]

## [2.8.0] - 2026-09-28
### Added
- Disconnect dialog: Ask for optional feedback when deactivating Jetpack from the Plugins page. [#52828]
- Export `getUserConnectionUrl` from a subpath that bundlers without SCSS support can import. [#52810]

### Changed
- Use logical CSS properties so layouts mirror in right-to-left languages. [#52749]

### Fixed
- Show restore failures in connection error notices without the "ApiError:" prefix. [#52718]

## [2.7.0] - 2026-09-23
### Added
- Add `ConnectionErrorDetails`, for describing a connection error outside a notice, and rate each error for the viewer so the connection error notice shows a break only the connection owner can repair as a warning. [#52130]

### Fixed
- Explain what to do when the connection store is registered more than once. [#51731]

## [2.6.0] - 2026-09-23
### Added
- Track clicks on the reconnect CTA and the Site Health and support links in the connection error notice. [#52617]

## [2.5.3] - 2026-09-21
### Changed
- Update dependencies.

## [2.5.2] - 2026-09-18
### Changed
- Update package dependencies. [#52187]

## [2.5.1] - 2026-09-15
### Changed
- Disconnect dialog: Load the illustrations from the Connection PHP package. [#52204]
- Update package dependencies. [#52297]

## [2.5.0] - 2026-09-14
### Added
- Connection errors: Derive the notice title, the grouped messages, their scope lines and any Site Health link in the package, so every consumer renders the same detail. [#51504]

## [2.4.2] - 2026-09-09
### Changed
- Update dependencies.

## [2.4.1] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

## [2.4.0] - 2026-09-01
### Changed
- Type the connection script data's `wpcomUser` with the fields WordPress.com actually returns, including `ID` and `login`. [#51673]
- Update package dependencies. [#51303] [#51802]

## [2.3.2] - 2026-08-20
### Changed
- Internal updates. [#51360]

## [2.3.1] - 2026-08-19
### Changed
- Update dependencies.

## [2.3.0] - 2026-08-13
### Added
- Connection: Expose the connection owner's identity so consumers can name the owner when their token is broken. [#51034]
- Connection: Report whose account a connection error names as a single answer, so an error that cannot be placed is never treated as another user's. [#51034]

### Fixed
- Connection: Never take the connection error notice's CTA from another user's broken token, which reconnecting would not restore. [#51034]
- Connection: Take the connection error notice's message and CTA from an error the viewer can resolve, so an informational error no longer hides a working button. [#51034]

## [2.2.3] - 2026-08-06
### Changed
- Modernise the disconnect-confirm and thank-you step components. [#50864]
- Update package dependencies. [#50509]

## [2.2.2] - 2026-08-03
### Changed
- Update dependencies.

## [2.2.1] - 2026-07-31
### Changed
- Connection UI: Make the disconnect survey a real radio group, drop the decorative arrow the options no longer need, and build the option cards on the shared Card component.

## [2.2.0] - 2026-07-27
### Added
- Add a `./state/store-id` subpath export so `CONNECTION_STORE_ID` can be imported without pulling the package barrel. [#50714]
- Render connection error notices without a reconnect button when the error's action is `none`. [#50662]

## [2.1.0] - 2026-07-22
### Removed
- Connection UI: Unify error handling across Basic and Required Plan screens, modernize components, and remove the unused `ConnectUser` component. [#50663]

## [2.0.2] - 2026-07-20
### Changed
- UI: Convert component files to TSX and update components. [#50370] [#50543]
- UI: Convert remaining component files to TS / TSX. [#50620]
- Update package dependencies. [#50510] [#50529]

## [2.0.1] - 2026-07-13
### Fixed
- Disconnect UI: Fix owner disconnect dialog heading labeling and improve disconnect survey reliability. [#50284]

## [2.0.0] - 2026-07-09
### Added
- Add a connection health-check thunk that surfaces broken-connection errors through the shared connection-error notice. [#50169]
- Add an optional context prop to the connection error notice so consumers can name the affected feature above the shared cause and action. [#50169]

### Changed
- Update package dependencies. [#49272]

### Removed
- Remove the deprecated InPlaceConnection component and its export. [#50321]

## [1.5.0] - 2026-07-06
### Changed
- Make `useConnectionErrorNotice` own CTA and action resolution and return resolved actions, so consumers no longer re-derive copy and handlers from `error_data`. [#50081]
- Update package dependencies. [#50097] [#50183] [#50212]

## [1.4.66] - 2026-06-26
### Changed
- Internal updates.

## [1.4.65] - 2026-06-25
### Fixed
- Connect screen: Accept React synthetic events on the connect button click handler to satisfy the `@wordpress/ui` 0.15 Button `onClick` type. [#49795]

## [1.4.64] - 2026-06-24
### Changed
- Internal updates.

## [1.4.63] - 2026-06-23
### Changed
- Update dependencies.

## [1.4.62] - 2026-06-22
### Changed
- Update package dependencies. [#49691] [#49757]

## [1.4.61] - 2026-06-15
### Changed
- Update package dependencies. [#49631]

## [1.4.60] - 2026-06-15
### Changed
- Internal updates.

## [1.4.59] - 2026-06-09
### Changed
- Update package dependencies. [#49273]

## [1.4.58] - 2026-06-08
### Changed
- Update dependencies.

## [1.4.57] - 2026-06-08
### Changed
- Internal updates.

## [1.4.56] - 2026-06-03
### Changed
- Internal updates.

## [1.4.55] - 2026-06-02
### Changed
- Update dependencies.

## [1.4.54] - 2026-06-01
### Changed
- Connection: Migrate ActionButton, Button, and Text consumers off @automattic/jetpack-components to @wordpress/ui equivalents. [#49099]
- Update package dependencies. [#48404]

## [1.4.53] - 2026-05-25
### Added
- Add direct `useProductCheckoutWorkflow` hook export. [#49032]
- Expose the `useConnectionErrorNotice` hook and `ConnectionError` component via a dedicated sub-path so consumers can opt out of the full package barrel. [#48829]

## [1.4.52] - 2026-05-21
### Changed
- Update package dependencies. [#48405] [#49012]

## [1.4.51] - 2026-05-19
### Changed
- Internal updates.

## [1.4.50] - 2026-05-14
### Changed
- Update package dependencies. [#48696]

## [1.4.49] - 2026-05-11
### Changed
- Components: Use Link from `@wordpress/ui` instead of ExternalLink. [#48529]

## [1.4.48] - 2026-05-04
### Changed
- ConnectScreen: Rewrite the private-network error message to reference WordPress.com (the connection target) instead of Jetpack, so the copy reads consistently for any plugin that uses the connection package. [#48263]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Replace deprecated jetpack-components Spinner with WordPress Core Spinner. [#47451]

## [1.4.47] - 2026-04-27
### Changed
- Update dependencies.

## [1.4.46] - 2026-04-20
### Changed
- Update package dependencies. [#48106] [#48126] [#48141]

## [1.4.45] - 2026-04-15
### Changed
- Update package dependencies. [#47907]

## [1.4.44] - 2026-04-09
### Changed
- Update package dependencies. [#47890]

## [1.4.43] - 2026-04-06
### Changed
- Update package dependencies. [#47870]

## [1.4.42] - 2026-03-30
### Changed
- Update package dependencies. [#47799]

## [1.4.41] - 2026-03-23
### Changed
- Update package dependencies. [#47684] [#47719]

## [1.4.40] - 2026-03-16
### Changed
- Update dependencies. [#47472]

## [1.4.39] - 2026-03-09
### Changed
- Switch to Native TypeScript compiler based on Go. [#47375]

### Fixed
- Fix TS errors detected by tsgo. [#47409]

## [1.4.38] - 2026-03-02
### Changed
- Convert `useConnection` hook to TypeScript. [#47380]

## [1.4.37] - 2026-02-26
### Changed
- Update package dependencies. [#47285] [#47300] [#47309]

## [1.4.36] - 2026-02-23
### Changed
- Update dependencies.

## [1.4.35] - 2026-02-18
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. [#47149]

## [1.4.34] - 2026-02-16
### Changed
- Update package dependencies. [#47099]

### Fixed
- Compatibility: Clean up deprecated CSS. [#47067]

## [1.4.33] - 2026-02-10
### Changed
- Connection: Add separate use-connection export. [#46938]

## [1.4.32] - 2026-02-04
### Changed
- Update dependencies.

## [1.4.31] - 2026-02-03
### Changed
- Update package dependencies. [#46905]

## [1.4.30] - 2026-02-02
### Changed
- Update package dependencies. [#46854]

## [1.4.29] - 2026-01-26
### Changed
- Update dependencies.

## [1.4.28] - 2026-01-23
### Changed
- Internal updates.

## [1.4.27] - 2026-01-19
### Changed
- Update package dependencies. [#46647]

## [1.4.26] - 2026-01-14
### Changed
- Internal updates.

## [1.4.25] - 2026-01-07
### Changed
- Update package dependencies. [#46456]

## [1.4.24] - 2025-12-22
### Changed
- Update package dependencies. [#46362]

## [1.4.23] - 2025-12-15
### Changed
- Update dependencies.

## [1.4.22] - 2025-12-11
### Changed
- Update package dependencies. [#46244]

## [1.4.21] - 2025-12-08
### Changed
- Internal updates.

## [1.4.20] - 2025-12-01
### Changed
- Update package dependencies. [#46143]

## [1.4.19] - 2025-11-20
### Changed
- Update package dependencies. [#46022]

## [1.4.18] - 2025-11-18
### Changed
- Update dependencies.

## [1.4.17] - 2025-11-17
### Changed
- Update package dependencies. [#45915] [#45958]

## [1.4.16] - 2025-11-10
### Changed
- Update package dependencies. [#45737]

## [1.4.15] - 2025-11-03
### Changed
- Update dependencies.

## [1.4.14] - 2025-10-28
### Changed
- Update package dependencies. [#45652]

## [1.4.13] - 2025-10-13
### Changed
- Update dependencies.

## [1.4.12] - 2025-10-02
### Changed
- Update package dependencies. [#45334] [#45335]

## [1.4.11] - 2025-09-22
### Changed
- Update dependencies.

## [1.4.10] - 2025-09-19
### Changed
- Update package dependencies. [#45229]

## [1.4.9] - 2025-09-15
### Changed
- Internal updates.

## [1.4.8] - 2025-09-08
### Changed
- Update package dependencies. [#45027] [#45097]

## [1.4.7] - 2025-09-01
### Changed
- Update dependencies.

## [1.4.6] - 2025-08-25
### Changed
- Update dependencies.

## [1.4.5] - 2025-08-25
### Changed
- Update dependencies.

## [1.4.4] - 2025-08-18
### Added
- Add `typecheck` script to ensure that TypeScript files are type-checked. [#44795]

## [1.4.3] - 2025-08-14
### Changed
- Update dependencies.

## [1.4.2] - 2025-08-13
### Changed
- Update package dependencies. [#44701]

## [1.4.1] - 2025-08-11
### Changed
- Update package dependencies. [#44677]

### Fixed
- I18n: Improve context hints in comments for translators. [#44686]

## [1.4.0] - 2025-08-04
### Added
- Add "from" argument to user connection url. [#44587]

### Changed
- My Jetpack: Unify the user connection flow with a unified screen. [#44469]

## [1.3.2] - 2025-07-30
### Changed
- Update dependencies.

## [1.3.1] - 2025-07-28
### Changed
- Internal updates.

## [1.3.0] - 2025-07-23
### Changed
- Connection: Remove hard-coded custom errors and added support for dynamic errors. [#44281]

## [1.2.14] - 2025-07-21
### Changed
- Update package dependencies. [#44356]

## [1.2.13] - 2025-07-10
### Changed
- Update package dependencies. [#44219]

## [1.2.12] - 2025-07-08
### Changed
- Update dependencies.

## [1.2.11] - 2025-07-08
### Changed
- Update package dependencies. [#44217]

## [1.2.10] - 2025-07-07
### Changed
- Update dependencies.

## [1.2.9] - 2025-07-03
### Changed
- Update package dependencies. [#44151]

## [1.2.8] - 2025-07-01
### Changed
- Internal updates.

## [1.2.7] - 2025-06-30
### Changed
- Update dependencies.

## [1.2.6] - 2025-06-24
### Changed
- Update dependencies.

## [1.2.5] - 2025-06-23
### Changed
- Update package dependencies. [#44020]

## [1.2.4] - 2025-06-19
### Changed
- Update dependencies.

## [1.2.3] - 2025-06-18
### Changed
- Internal updates.

## [1.2.2] - 2025-06-16
### Changed
- Update dependencies.

## [1.2.1] - 2025-06-10
### Changed
- Update dependencies.

## [1.2.0] - 2025-06-05
### Changed
- Connection: Display connection info on WoA sites. [#43777]

## [1.1.0] - 2025-06-04
### Added
- Improve error handling for protected owner on WordPress.com. [#43593]

## [1.0.0] - 2025-06-03
### Changed
- Update package dependencies. [#43718] [#43734]

## [0.39.18] - 2025-06-02
### Changed
- sass: `@use` rather than `@import` for `@wordpress/base-styles`. [#43607]
- Update package dependencies. [#43711]

## [0.39.17] - 2025-05-26
### Changed
- Update package dependencies. [#43578]

## [0.39.16] - 2025-05-22
### Changed
- Update dependencies.

## [0.39.15] - 2025-05-19
### Changed
- Update dependencies.

## [0.39.14] - 2025-05-12
### Changed
- Update dependencies.

## [0.39.13] - 2025-05-05
### Changed
- Update package dependencies. [#43326]

### Fixed
- Linting: Address final rules in WordPress Stylelint config. [#43296]
- Linting: Do additional stylesheet cleanup. [#43247]

## [0.39.12] - 2025-04-28
### Changed
- Mark external links with extra markup. [#43152]

### Fixed
- Linting: Fix more Stylelint violations. [#43213]
- Linting: Remove outdated vendor prefixes in stylesheets. [#43219]
- My Jetpack: Fix TS type checking and the corresponding errors [#43205]

## [0.39.11] - 2025-04-14
### Fixed
- Linting: Update stylesheets to use WordPress rules for fonts and colors. [#42920] [#42928]
- Linting: Clean up various Stylelint violations. [#43010]
- Linting: Use double colon notation for pseudo-element selectors. [#43019]

## [0.39.10] - 2025-04-07
### Changed
- Linting: First pass of style coding standards. [#42734]

## [0.39.9] - 2025-04-01
### Changed
- Update package dependencies. [#42809]

## [0.39.8] - 2025-04-01
### Fixed
- Fix TypeScript configuration. [#42762]

## [0.39.7] - 2025-03-31
### Changed
- Update dependencies.

## [0.39.6] - 2025-03-26
### Changed
- Update dependencies.

## [0.39.5] - 2025-03-24
### Changed
- Update dependencies.

## [0.39.4] - 2025-03-24
### Changed
- Update dependencies.

## [0.39.3] - 2025-03-18
### Changed
- Update package dependencies. [#42509] [#42511]

## [0.39.2] - 2025-03-17
### Changed
- Update dependencies.

## [0.39.1] - 2025-03-12
### Changed
- Update dependencies.

## [0.39.0] - 2025-03-05
### Added
- Enable connection owner disconnection in Dashboard. [#42074]

## [0.38.0] - 2025-03-03
### Changed
- Update package dependencies. [#42163]

### Removed
- Remove register_nonce from site connection. [#42076]

### Fixed
- Improve connection owner unlink modal responsiveness. [#41998]

## [0.37.0] - 2025-02-24
### Added
- Warn that disconnecting owner account will disconnect all other users first. [#41923]

### Changed
- Move the API endpoint for unlinking the user to the automattic/jetpack-connection package. [#41398]
- Update package dependencies. [#41955]

## [0.36.7] - 2025-02-17
### Changed
- Update dependencies.

## [0.36.6] - 2025-02-11
### Changed
- Update dependencies.

## [0.36.5] - 2025-02-05
### Changed
- Updated package dependencies. [#41491] [#41577]

## [0.36.4] - 2025-01-20
### Changed
- Updated package dependencies. [#41099]

## [0.36.3] - 2025-01-06
### Changed
- Updated package dependencies. [#40797] [#40798] [#40810] [#40841]

## [0.36.2] - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

## [0.36.1] - 2024-12-09
### Changed
- Internal updates.

## [0.36.0] - 2024-12-04
### Changed
- Changed text domain from 'jetpack' to 'jetpack-connection-js'. [#40368]
- Updated package dependencies. [#40363]

## [0.35.20] - 2024-11-26
### Changed
- Update dependencies.

## [0.35.19] - 2024-11-25
### Changed
- Updated package dependencies. [#40288]

## [0.35.18] - 2024-11-18
### Changed
- Update dependencies.

## [0.35.17] - 2024-11-14
### Changed
- Update dependencies.

## [0.35.16] - 2024-11-11
### Changed
- Updated package dependencies. [#39999] [#40000] [#40060]

## [0.35.15] - 2024-11-04
### Added
- Enable test coverage. [#39961]

### Changed
- Skip pricing page when connecting via block editor. [#39865]

## [0.35.14] - 2024-10-15
### Changed
- Update dependencies.

## [0.35.13] - 2024-10-14
### Changed
- Internal updates.

## [0.35.12] - 2024-10-10
### Changed
- Updated package dependencies.

## [0.35.11] - 2024-10-07
### Changed
- Updated package dependencies. [#39594]

## [0.35.10] - 2024-09-30
### Changed
- Fetch adminUrl current value on function run [#39578]

## [0.35.9] - 2024-09-25
### Changed
- Update dependencies.

## [0.35.8] - 2024-09-16
### Changed
- Updated package dependencies. [#39332]

## [0.35.7] - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## [0.35.6] - 2024-09-09
### Changed
- Updated package dependencies. [#39278]

## [0.35.5] - 2024-09-05
### Changed
- Internal updates.

## [0.35.4] - 2024-09-05
### Changed
- Updated package dependencies. [#39176]

## [0.35.3] - 2024-08-21
### Changed
- Internal updates.

## [0.35.2] - 2024-08-19
### Changed
- Updated package dependencies. [#38893]

### Fixed
- Lossless image optimization for images (should improve performance with no visible changes). [#38750]

## [0.35.1] - 2024-08-15
### Changed
- Updated package dependencies. [#38665]

## [0.35.0] - 2024-08-13
### Added
- Updated the connection initial state to fallback on the new consolidated Jetpack script data [#38825]

## [0.34.2] - 2024-08-09
### Added
- React 19 compatibility: Making sure useRef includes an argument. [#38765]

### Removed
- Tests: Removed react-test-renderer. [#38755]

## [0.34.1] - 2024-07-22
### Added
- Display the proper error message for suspended sites on site registration. [#38359]

## [0.34.0] - 2024-07-18
### Changed
- Connection Screen: remove mention of Stats from the list of available free features. [#38328]

## [0.33.19] - 2024-07-03
### Changed
- Updated package dependencies. [#38132]

## [0.33.18] - 2024-06-21
### Changed
- Update dependencies.

## [0.33.17] - 2024-06-17
### Changed
- Update type to enable JSX use [#37802]

## [0.33.16] - 2024-06-12
### Changed
- Updated package dependencies. [#37796]

## [0.33.15] - 2024-06-11
### Changed
- Updated package dependencies. [#37779]

## [0.33.14] - 2024-06-10
### Changed
- Change codebase to use clsx instead of classnames. [#37708]

## [0.33.13] - 2024-06-05
### Changed
- Updated package dependencies. [#37669]

## [0.33.12] - 2024-06-03
### Changed
- Connection: Update connection ToS messaging. [#37536]

## [0.33.11] - 2024-05-20
### Changed
- Updated package dependencies. [#37379] [#37380] [#37382]

## [0.33.10] - 2024-05-08
### Changed
- Update dependencies.

## [0.33.9] - 2024-05-06
### Changed
- Updated package dependencies. [#37147] [#37148] [#37160]

## [0.33.8] - 2024-04-11
### Changed
- Update dependencies.

## [0.33.7] - 2024-04-08
### Added
- Add 'from' property to connection call to WP.com. [#36741]

## [0.33.6] - 2024-04-08
### Changed
- Updated package dependencies. [#36756, #36760, #36761]

## [0.33.5] - 2024-03-27
### Changed
- Updated package dependencies. [#36539, #36585]

### Fixed
- Fixes some pricing showing twice by connecting sites that select a free option [#36533]

## [0.33.4] - 2024-03-25
### Fixed
- Fix some redirect after purchase behavior when site is not connected [#36448]

## [0.33.3] - 2024-03-12
### Changed
- Updated package dependencies. [#36325]

## [0.33.2] - 2024-03-07
### Changed
- Update dependencies.

## [0.33.1] - 2024-03-04
### Changed
- Updated package dependencies.

## [0.33.0] - 2024-03-01
### Changed
- allow post-checkout URL to be updated as run-time [#35908]

## [0.32.4] - 2024-02-27
### Changed
- Update dependencies.

## [0.32.3] - 2024-02-22
### Changed
- Updated package dependencies. [#35793]

## [0.32.2] - 2024-02-19
### Added
- Add connection indicator for screen readers [#35714]

## [0.32.1] - 2024-02-13
### Changed
- Updated package dependencies. [#35608]

## [0.32.0] - 2024-02-05
### Changed
- Allow using blog ID instead of site suffix in checkout URL. [#34996] [#35004]
- Updated package dependencies.

## [0.31.2] - 2024-01-29
### Changed
- Update dependencies.

## [0.31.1] - 2024-01-18
### Changed
- Update dependencies.

## [0.31.0] - 2024-01-18
### Changed
- Allow using blog ID instead of site suffix in checkout URL. [#34976]

## [0.30.12] - 2024-01-04
### Changed
- Updated package dependencies. [#34815] [#34816]

## [0.30.11] - 2023-12-19
### Changed
- Updated package dependencies. [#34694, #34696]

## [0.30.10] - 2023-12-06
### Changed
- Updated package dependencies. [#34416]

## [0.30.9] - 2023-12-03
### Changed
- Updated package dependencies. [#34411] [#34427]

## [0.30.8] - 2023-11-20
### Added
- Add optional quantity to product checkout workflow hook. [#34177]

## [0.30.7] - 2023-11-14
### Changed
- Updated package dependencies. [#34093]

## [0.30.6] - 2023-11-13
### Changed
- Updated dependencies.

## [0.30.5] - 2023-10-23
### Added
- Added getCalypsoOrigin() helper function. [#33257]

## [0.30.4] - 2023-10-19
### Changed
- Updated package dependencies. [#33687]

## [0.30.3] - 2023-10-17
### Changed
- Updated package dependencies. [#33646]

## [0.30.2] - 2023-10-16
### Changed
- Updated package dependencies. [#33429, #33584]

## [0.30.1] - 2023-10-10
### Changed
- Updated package dependencies. [#33428]

## [0.30.0] - 2023-09-25
### Added
- Handle connection error codes and display proper error messages. Enabled for the "private network" error only at the moment. [#32898]

## [0.29.10] - 2023-09-13
### Changed
- Updated package dependencies. [#33001]

## [0.29.9] - 2023-09-04
### Changed
- Updated package dependencies. [#32803] [#32804]

## [0.29.8] - 2023-08-21
### Added
- Better way to render initial state. [#32499]
- Publish package to npmjs.com. [#32515]

## 0.29.7 - 2023-08-09
### Changed
- Updated package dependencies. [#32166]

## 0.29.6 - 2023-07-25
### Changed
- Updated package dependencies. [#31999]

## 0.29.5 - 2023-07-18
### Fixed
- Minor internal updates. [#31684]

## 0.29.4 - 2023-07-17
### Changed
- Updated package dependencies. [#31872]

### Fixed
- Reset connection errors upon successful Restore request. [#31618]

## 0.29.3 - 2023-07-11
### Changed
- Updated package dependencies. [#31785]

## 0.29.2 - 2023-07-05
### Changed
- Updated package dependencies. [#31659]

## 0.29.1 - 2023-06-21
### Changed
- Updated package dependencies. [#31468]

## 0.29.0 - 2023-06-15
### Changed
- Connection: always display connection button on connection screen. [#31196]

## 0.28.0 - 2023-06-06
### Changed
- Update connection module to have an RNA option that updates the design [#31201]
- Updated package dependencies. [#31129]

## 0.27.1 - 2023-05-29
### Added
- Add logo prop to `ConnectScreen` and `ConnectScreenVisual` so we could use produucts logos similar to `ConnectScreenRequiredPlan` component. [#30886]

## 0.27.0 - 2023-05-22
### Added
- Offline Mode handling. [#30570]

## 0.26.6 - 2023-05-02
### Changed
- Updated package dependencies.

### Fixed
- Bring back accidentally removed auto-trigger for connection screen. [#30373]

## 0.26.5 - 2023-04-25
### Changed
- Updated package dependencies. [#30015]

## 0.26.4 - 2023-04-17
### Changed
- Updated package dependencies. [#30019]

## 0.26.3 - 2023-04-04
### Changed
- Updated package dependencies. [#29854]

## 0.26.2 - 2023-03-29
### Changed
- Minor internal updates.

## 0.26.1 - 2023-03-28
### Changed
- Minor internal updates.

## 0.26.0 - 2023-03-27
### Added
- Clarified when license activation fails that a user connection is required, added a link to complete the connection, and added functionality to redirect back to license activation when the connection is done. [#29443]

## 0.25.5 - 2023-03-23
### Changed
- Updated package dependencies.

## 0.25.4 - 2023-03-20

- Minor internal updates.

## 0.25.3 - 2023-03-08
### Changed
- Updated package dependencies. [#29216]

## 0.25.2 - 2023-02-28
### Fixed
- Revise Jetpack connection agreement text to comply with our User Agreement [#28403]
- Update React peer dependencies to match updated dev dependencies. [#28924]

## 0.25.1 - 2023-02-20
### Fixed
- Add External link icon to links at the bottom of the disconnect modal. [#28922]

## 0.25.0 - 2023-02-15
### Added
- Export ConnectScreenLayout component [#28770]

### Changed
- Update to React 18. [#28710]

## 0.24.9 - 2023-02-08
### Changed
- Updated package dependencies. [#28682, #28700]

## 0.24.8 - 2023-01-26
### Changed
- Use `flex-start` instead of `start` for better browser compatibility. [#28530]

## 0.24.7 - 2023-01-25
### Changed
- Minor internal updates.

## 0.24.6 - 2023-01-18
### Fixed
- Clean up JavaScript eslint issues. [#28441]

## 0.24.5 - 2023-01-11
### Changed
- Updated package dependencies.

### Fixed
- Connection: Metro JS is unable to build the component SCSS files. Adding a native index file to only export the modules required for the mobile editor build. [#28154]

## 0.24.4 - 2023-01-02
### Fixed
- Connection: Fix box-sizing layout issue on Manage Connection modal [#28101]

## 0.24.3 - 2022-12-27
### Fixed
- Avoid warnings when disconnecting a site from WordPress.com. [#28003]

## 0.24.2 - 2022-12-19
### Added
- Allow passing the custom logo and icon to connection screen [#27802]

### Changed
- Updated package dependencies. [#27916]

## 0.24.1 - 2022-12-12
### Changed
- Updated package dependencies. [#27888]

## 0.24.0 - 2022-12-05
### Changed
- Improve design of the connection error notice. [#27340]

## 0.23.0 - 2022-12-02
### Added
- Connection: hide the "Manage Connection" modal on "Escape" press. [#27643]

### Changed
- Updated package dependencies. [#27697]

## 0.22.11 - 2022-11-28
### Changed
- My Jetpack: move connection status card out of connection package. [#26967]
- Updated package dependencies. [#27576]

## 0.22.10 - 2022-11-22
### Added
- Add Manage Connection dialog to My Jetpack [#27476]

### Changed
- Updated package dependencies. [#27043]

## 0.22.9 - 2022-11-17
### Changed
- Updated package dependencies. [#26736]

## 0.22.8 - 2022-11-10
### Changed
- Updated package dependencies. [#27319]

## 0.22.7 - 2022-11-08
### Changed
- Updated package dependencies. [#27289]

## 0.22.6 - 2022-11-01
### Changed
- Updated package dependencies. [#27196]

## 0.22.5 - 2022-10-25
### Added
- Connection: add getWpcomUser() and getBlogId() selectors. [#26978]

## 0.22.4 - 2022-10-19
### Changed
- Updated package dependencies. [#26883]

## 0.22.3 - 2022-10-17
### Changed
- Updated package dependencies. [#26851]

## 0.22.2 - 2022-10-13
### Changed
- Updated package dependencies. [#26790]

## 0.22.1 - 2022-10-11
### Changed
- Updated package dependencies.

## 0.22.0 - 2022-10-05
### Added
- Trigger restore connection flow. [#26489]

### Changed
- Updated package dependencies. [#26457]

## 0.21.0 - 2022-09-27
### Added
- Added connection hook useConnectionErrorNotice to more-easily integrate the ConnectionErrorNotice component with minimal processing logic at the point of integration. [#26400]

### Changed
- Updated package dependencies.
- Updated the ConnectionErrorNotice react component to use a required message property. [#26305]

### Removed
- Removed connection-ui package dependency [#26381]

### Fixed
- Disconnect Dialog: Fixed the prop types to avoid warnings from React [#26340]

## 0.20.0 - 2022-09-20
### Added
- Added the ConnectionErrorNotice React component. [#26259]
- Add Restore Connection functionality extracted from Jetpack. [#26034]

### Changed
- Updated package dependencies. [#26081]

## 0.19.0 - 2022-09-08
### Added
- Add React variables as part of the project to have consistent connection errors across monorepo projects. [#25934]

### Changed
- Updated package dependencies.

## 0.18.12 - 2022-08-25
### Changed
- Updated package dependencies. [#25814]

## 0.18.11 - 2022-08-23
### Changed
- Updated package dependencies. [#25338, #25339, #25377, #25762, #25764]

## 0.18.10 - 2022-07-26
### Changed
- Updated package dependencies. [#25147]

## 0.18.9 - 2022-07-12
### Changed
- Updated package dependencies. [#25048, #25055]

## 0.18.8 - 2022-07-06
### Changed
- Updated package dependencies. [#24923]

## 0.18.7 - 2022-06-28
### Fixed
- Fix include loop between state/store and state/controls + state/resolvers. [#24777]

## 0.18.6 - 2022-06-21
### Added
- JS Connection: return a Promise when registering site [#24238]

## 0.18.5 - 2022-06-14
### Changed
- Updated package dependencies. [#24722]

## 0.18.4 - 2022-06-08
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]
- Updated package dependencies. [#24510]

## 0.18.3 - 2022-05-30
### Added
- Add option to use the checkout workflow from the ConnectionScreenRequirePlan component

### Changed
- Updated package dependencies

## 0.18.2 - 2022-05-24
### Changed
- Updated package dependencies. [#24449]

## 0.18.1 - 2022-05-18
### Changed
- Updated package dependencies. [#23795]

## 0.18.0 - 2022-05-10
### Changed
- Do not hard disconnect Jetpack on deactivation [#24272]
- Updated package dependencies. [#24204]
- Updated references to old licensing activation UI to licensing activation UI in My Jetpack [#24189]
- Update tests for updated `@testing-library/user-event`. [#24276]

## 0.17.12 - 2022-05-04
### Added
- Add missing JavaScript dependencies. [#24096]
- JS Connection: introduce useProductCheckoutWorkflow() custom hook [#24122]

### Changed
- JS Connection: use connection global state as a fallback to be used by the useProductCheckoutWorkflow() custom hook [#24137]
- Remove use of `pnpx` in preparation for pnpm 7.0. [#24210]
- Updated package dependencies [#24198]

### Fixed
- JS Connection: fix builinfg the product checkout URL in useProductCheckoutWorkflow() custom hook [#24191]

## 0.17.11 - 2022-05-03
### Removed
- Connection: Allowing hard disconnection on deactivation.

## 0.17.10 - 2022-04-26
### Changed
- JS Connection: add default connection arguments for the useConnection() hook
- Updated package dependencies.

### Fixed
- Disconnect Modal: Fix react warning

## 0.17.9 - 2022-04-19
### Added
- Add connected plugins list to the initial state and add action to update it when needed
- Allow secondary users to connect from My Jetpack

### Changed
- Do not hard disconnect Jetpack on deactivation

### Fixed
- Avoid Warning in React PropTypes
- do not display warning for secondary users if connection has an owner

## 0.17.8 - 2022-04-12
### Changed
- Updated package dependencies.

## 0.17.7 - 2022-04-05
### Added
- Add skipUserConnection option to connectScreen component

### Changed
- Updated package dependencies.

## 0.17.6 - 2022-03-31
### Changed
- My Jetpack: tweak connection card styles and wording

## 0.17.5 - 2022-03-29
### Added
- Connection: Use heading components to render status card cmp

### Changed
- Updated package dependencies.

### Fixed
- Fixed minor react warnings

## 0.17.4 - 2022-03-23
### Changed
- Updated package dependencies

## 0.17.3 - 2022-03-15

## 0.17.2 - 2022-03-09
### Changed
- Updated package dependencies.

## 0.17.1 - 2022-03-08
### Added
- Connection: Add footer prop for ConnectScreen

### Changed
- Components: update attributes used within the Button component to match recent deprecations and changes.

### Fixed
- Updated link-button label from "Log In" to "Log In to get started"

## 0.17.0 - 2022-03-02
### Added
- Connection: Adds requiresUserConnection prop and makes error message show only when hasConnectedOwner and requiresUserConnection are both true.

### Changed
- Moved site benefits request out of PHP to React, and guard against no connected plugins.
- Updated package dependencies.

## 0.16.1 - 2022-02-25
### Fixed
- Fix broken Jetpack Partner Coupon redeem flow for sites without a user connection

## 0.16.0 - 2022-02-22
### Changed
- Bump package version.
- Connection: Update ConnectionStatusCard to match figma
- Disconnect dialog changes to cope with asynchronous data loading
- Updated package dependencies.

### Fixed
- Connection: Fix ConnectionStatusCard prop

## 0.15.1 - 2022-02-09
### Added
- Connection: Expose hasConnectedOwner in useConnection hook
- Re organize components stories by project/name

### Changed
- Updated package dependencies

## 0.15.0 - 2022-02-02
### Added
- Added user click tracking to disconnect dialog modal.

### Changed
- Updated package dependencies.

### Fixed
- Fix access to display_name property in connection status card.

## 0.14.0 - 2022-01-25
### Changed
- Enforces the usage of initial state
- Update h3 style for connection status card

### Fixed
- Fix Wrong spelling of propTypes in ConnectedPlugins
- Make redirectUri property not be required in ConnectionStatusCard

## 0.13.2 - 2022-01-18
### Changed
- General: update required node version to v16.13.2

### Fixed
- fixed babel/preset-react dependency

## 0.13.1 - 2022-01-17
### Changed
- Updated package dependencies.

### Fixed
- Fixed styling on Required Plan button and Login link.

## 0.13.0 - 2022-01-13
### Changed
- Added user data to initial state

## 0.12.1 - 2022-01-11
### Removed
- Remove use of deprecated `~` in sass-loader imports.

## 0.12.0 - 2022-01-04
### Changed
- Changed min-width of log in link
- Connection: Extract connection logic for custom hook
- Drop isRegistered and isUserConnected params from ConnectionStatusCard component
- Updated package dependencies.

## 0.11.3 - 2021-12-14
### Fixed
- Fix JavaScript i18n strings.

## 0.11.2 - 2021-12-07
### Changed
- Updated package dependencies.

## 0.11.1 - 2021-12-06
### Fixed
- Style updates to improve disconnect flow appearance when Gutenberg plugin is active

## 0.11.0 - 2021-11-30
### Added
- Added a ContextualizedConnection component to display a connection screen that can be used to give context to the user why Jetpack would benefit them.
- Fetches the initial state from the global variable provided by the connection package

### Changed
- Extend functionality of the disconnect modal to allow it to be used in more contexts
- moved the registerSite logic into the store
- Updated package dependencies.

### Fixed
- ConnectScreen: Fix custom grid and background color.
- ConnectScreen: make button full width on small viewports

## 0.10.2 - 2021-11-23
### Changed
- Import RNA styles from base styles package.
- Updated package dependencies

### Fixed
- revert button width change in favor of the fix in the visual element

## 0.10.1 - 2021-11-17
### Changed
- Updated package dependencies.

## 0.10.0 - 2021-11-16
### Added
- Remove the withConnectionStatus HOC, export the store.

### Changed
- Updated package dependencies

### Fixed
- Button styles: ensure the button can accomodate longer text.

## 0.9.1 - 2021-11-09
### Changed
- Updated package dependencies.

## 0.9.0 - 2021-11-02
### Added
- Add ConnectScreenRequiredPlan component.

### Changed
- Updated package dependencies.

## 0.8.0 - 2021-10-26
### Changed
- ConnectButton now uses ActionButton component
- Package version bump.
- Updated package dependencies

## 0.7.2 - 2021-10-19
### Changed
- Bump the RNA API version.

## 0.7.1 - 2021-10-13
### Changed
- Updated package dependencies.

## 0.7.0 - 2021-10-12
### Changed
- Bump the RNA API version.

### Removed
- Connection Screen component no longer pulls conneciton status from the API, it only relies on the properties. Use WithConnectionStatus HOC instead.

## 0.6.1 - 2021-09-28
### Added
- Set 'exports' in package.json.

### Changed
- Allow Node ^14.17.6 to be used in this project. This shouldn't change the behavior of the code itself.
- Updated package dependencies.

### Fixed
- Display an error message on site registration failure.

## 0.6.0 - 2021-08-31
### Added
- Add the spinner to the connection button.

### Changed
- Bump version number
- Extract connection status fetching into a higher order component.
- Make redirect URI optional for connection screen and button components.
- Updated package dependencies.
- Use Node 16.7.0 in tooling.

## 0.5.1 - 2021-08-12
### Changed
- Move API calls to jetpack-api package
- Updated package dependencies

### Fixed
- Fix minor styling issues on the connection screen.

## 0.5.0 - 2021-07-27
### Added
- Add Connection Status Card component.
- Add DisconnectDialog RNA component.
- Added the connection screen components, moved connection status callback to properties.

### Changed
- Mark assetBaseUrl as optional for ImageSlider.

## 0.4.0 - 2021-06-29
### Changed
- Remove In-Place Connection flow from the package.
- Rename 'Main' component into 'ConnectButton'
- Update node version requirement to 14.16.1

## 0.3.0 - 2021-06-15
### Added
- Added dev dependency on react (in addition to existing peer dep) for tests to run.
- Added missing dependencies.

### Changed
- Getting rid of the 'authorizeUrl' parameter, retrieving the value via REST API, and extrating the user connection functionality into a separate 'ConnectUser' component.

## 0.2.0 - 2021-05-25
### Added
- Add connection components.

### Changed
- Updated package dependencies.

## 0.1.0 - 2021-04-27
### Added
- `InPlaceConnection` component added.

## 0.2.0 - 2021-05-18

- `Main` and `ConnectUser` components added.
- `JetpackRestApiClient` API client added.

[2.24.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.24.0...v2.24.1
[2.24.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.23.2...v2.24.0
[2.23.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.23.1...v2.23.2
[2.23.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.23.0...v2.23.1
[2.23.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.22.2...v2.23.0
[2.22.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.22.1...v2.22.2
[2.22.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.22.0...v2.22.1
[2.22.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.21.3...v2.22.0
[2.21.3]: https://github.com/Automattic/jetpack-connection-js/compare/v2.21.2...v2.21.3
[2.21.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.21.1...v2.21.2
[2.21.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.21.0...v2.21.1
[2.21.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.20.0...v2.21.0
[2.20.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.19.1...v2.20.0
[2.19.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.19.0...v2.19.1
[2.19.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.18.0...v2.19.0
[2.18.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.17.0...v2.18.0
[2.17.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.16.0...v2.17.0
[2.16.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.15.0...v2.16.0
[2.15.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.14.0...v2.15.0
[2.14.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.13.2...v2.14.0
[2.13.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.13.1...v2.13.2
[2.13.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.13.0...v2.13.1
[2.13.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.12.1...v2.13.0
[2.12.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.12.0...v2.12.1
[2.12.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.11.1...v2.12.0
[2.11.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.11.0...v2.11.1
[2.11.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.10.0...v2.11.0
[2.10.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.9.0...v2.10.0
[2.9.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.8.0...v2.9.0
[2.8.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.7.0...v2.8.0
[2.7.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.6.0...v2.7.0
[2.6.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.5.3...v2.6.0
[2.5.3]: https://github.com/Automattic/jetpack-connection-js/compare/v2.5.2...v2.5.3
[2.5.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.5.1...v2.5.2
[2.5.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.5.0...v2.5.1
[2.5.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.4.2...v2.5.0
[2.4.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.4.1...v2.4.2
[2.4.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.4.0...v2.4.1
[2.4.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.3.2...v2.4.0
[2.3.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.3.1...v2.3.2
[2.3.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.3.0...v2.3.1
[2.3.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.2.3...v2.3.0
[2.2.3]: https://github.com/Automattic/jetpack-connection-js/compare/v2.2.2...v2.2.3
[2.2.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.2.1...v2.2.2
[2.2.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.2.0...v2.2.1
[2.2.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/Automattic/jetpack-connection-js/compare/v2.0.2...v2.1.0
[2.0.2]: https://github.com/Automattic/jetpack-connection-js/compare/v2.0.1...v2.0.2
[2.0.1]: https://github.com/Automattic/jetpack-connection-js/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/Automattic/jetpack-connection-js/compare/v1.5.0...v2.0.0
[1.5.0]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.66...v1.5.0
[1.4.66]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.65...v1.4.66
[1.4.65]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.64...v1.4.65
[1.4.64]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.63...v1.4.64
[1.4.63]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.62...v1.4.63
[1.4.62]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.61...v1.4.62
[1.4.61]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.60...v1.4.61
[1.4.60]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.59...v1.4.60
[1.4.59]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.58...v1.4.59
[1.4.58]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.57...v1.4.58
[1.4.57]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.56...v1.4.57
[1.4.56]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.55...v1.4.56
[1.4.55]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.54...v1.4.55
[1.4.54]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.53...v1.4.54
[1.4.53]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.52...v1.4.53
[1.4.52]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.51...v1.4.52
[1.4.51]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.50...v1.4.51
[1.4.50]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.49...v1.4.50
[1.4.49]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.48...v1.4.49
[1.4.48]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.47...v1.4.48
[1.4.47]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.46...v1.4.47
[1.4.46]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.45...v1.4.46
[1.4.45]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.44...v1.4.45
[1.4.44]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.43...v1.4.44
[1.4.43]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.42...v1.4.43
[1.4.42]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.41...v1.4.42
[1.4.41]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.40...v1.4.41
[1.4.40]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.39...v1.4.40
[1.4.39]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.38...v1.4.39
[1.4.38]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.37...v1.4.38
[1.4.37]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.36...v1.4.37
[1.4.36]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.35...v1.4.36
[1.4.35]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.34...v1.4.35
[1.4.34]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.33...v1.4.34
[1.4.33]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.32...v1.4.33
[1.4.32]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.31...v1.4.32
[1.4.31]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.30...v1.4.31
[1.4.30]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.29...v1.4.30
[1.4.29]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.28...v1.4.29
[1.4.28]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.27...v1.4.28
[1.4.27]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.26...v1.4.27
[1.4.26]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.25...v1.4.26
[1.4.25]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.24...v1.4.25
[1.4.24]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.23...v1.4.24
[1.4.23]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.22...v1.4.23
[1.4.22]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.21...v1.4.22
[1.4.21]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.20...v1.4.21
[1.4.20]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.19...v1.4.20
[1.4.19]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.18...v1.4.19
[1.4.18]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.17...v1.4.18
[1.4.17]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.16...v1.4.17
[1.4.16]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.15...v1.4.16
[1.4.15]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.14...v1.4.15
[1.4.14]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.13...v1.4.14
[1.4.13]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.12...v1.4.13
[1.4.12]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.11...v1.4.12
[1.4.11]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.10...v1.4.11
[1.4.10]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.9...v1.4.10
[1.4.9]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.8...v1.4.9
[1.4.8]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.7...v1.4.8
[1.4.7]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.6...v1.4.7
[1.4.6]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.5...v1.4.6
[1.4.5]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.4...v1.4.5
[1.4.4]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.3...v1.4.4
[1.4.3]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.2...v1.4.3
[1.4.2]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.1...v1.4.2
[1.4.1]: https://github.com/Automattic/jetpack-connection-js/compare/v1.4.0...v1.4.1
[1.4.0]: https://github.com/Automattic/jetpack-connection-js/compare/v1.3.2...v1.4.0
[1.3.2]: https://github.com/Automattic/jetpack-connection-js/compare/v1.3.1...v1.3.2
[1.3.1]: https://github.com/Automattic/jetpack-connection-js/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.14...v1.3.0
[1.2.14]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.13...v1.2.14
[1.2.13]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.12...v1.2.13
[1.2.12]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.11...v1.2.12
[1.2.11]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.10...v1.2.11
[1.2.10]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.9...v1.2.10
[1.2.9]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.8...v1.2.9
[1.2.8]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.7...v1.2.8
[1.2.7]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.6...v1.2.7
[1.2.6]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.5...v1.2.6
[1.2.5]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.4...v1.2.5
[1.2.4]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.3...v1.2.4
[1.2.3]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/Automattic/jetpack-connection-js/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/Automattic/jetpack-connection-js/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/Automattic/jetpack-connection-js/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.18...v1.0.0
[0.39.18]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.17...v0.39.18
[0.39.17]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.16...v0.39.17
[0.39.16]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.15...v0.39.16
[0.39.15]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.14...v0.39.15
[0.39.14]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.13...v0.39.14
[0.39.13]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.12...v0.39.13
[0.39.12]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.11...v0.39.12
[0.39.11]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.10...v0.39.11
[0.39.10]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.9...v0.39.10
[0.39.9]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.8...v0.39.9
[0.39.8]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.7...v0.39.8
[0.39.7]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.6...v0.39.7
[0.39.6]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.5...v0.39.6
[0.39.5]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.4...v0.39.5
[0.39.4]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.3...v0.39.4
[0.39.3]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.2...v0.39.3
[0.39.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.1...v0.39.2
[0.39.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.39.0...v0.39.1
[0.39.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.38.0...v0.39.0
[0.38.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.37.0...v0.38.0
[0.37.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.7...v0.37.0
[0.36.7]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.6...v0.36.7
[0.36.6]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.5...v0.36.6
[0.36.5]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.4...v0.36.5
[0.36.4]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.3...v0.36.4
[0.36.3]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.2...v0.36.3
[0.36.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.1...v0.36.2
[0.36.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.36.0...v0.36.1
[0.36.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.20...v0.36.0
[0.35.20]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.19...v0.35.20
[0.35.19]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.18...v0.35.19
[0.35.18]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.17...v0.35.18
[0.35.17]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.16...v0.35.17
[0.35.16]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.15...v0.35.16
[0.35.15]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.14...v0.35.15
[0.35.14]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.13...v0.35.14
[0.35.13]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.12...v0.35.13
[0.35.12]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.11...v0.35.12
[0.35.11]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.10...v0.35.11
[0.35.10]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.9...v0.35.10
[0.35.9]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.8...v0.35.9
[0.35.8]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.7...v0.35.8
[0.35.7]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.6...v0.35.7
[0.35.6]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.5...v0.35.6
[0.35.5]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.4...v0.35.5
[0.35.4]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.3...v0.35.4
[0.35.3]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.2...v0.35.3
[0.35.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.1...v0.35.2
[0.35.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.35.0...v0.35.1
[0.35.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.34.2...v0.35.0
[0.34.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.34.1...v0.34.2
[0.34.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.34.0...v0.34.1
[0.34.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.19...v0.34.0
[0.33.19]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.18...v0.33.19
[0.33.18]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.17...v0.33.18
[0.33.17]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.16...v0.33.17
[0.33.16]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.15...v0.33.16
[0.33.15]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.14...v0.33.15
[0.33.14]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.13...v0.33.14
[0.33.13]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.12...v0.33.13
[0.33.12]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.11...v0.33.12
[0.33.11]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.10...v0.33.11
[0.33.10]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.9...v0.33.10
[0.33.9]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.8...v0.33.9
[0.33.8]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.7...v0.33.8
[0.33.7]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.6...v0.33.7
[0.33.6]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.5...v0.33.6
[0.33.5]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.4...v0.33.5
[0.33.4]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.3...v0.33.4
[0.33.3]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.2...v0.33.3
[0.33.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.1...v0.33.2
[0.33.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.33.0...v0.33.1
[0.33.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.32.4...v0.33.0
[0.32.4]: https://github.com/Automattic/jetpack-connection-js/compare/v0.32.3...v0.32.4
[0.32.3]: https://github.com/Automattic/jetpack-connection-js/compare/v0.32.2...v0.32.3
[0.32.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.32.1...v0.32.2
[0.32.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.32.0...v0.32.1
[0.32.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.31.2...v0.32.0
[0.31.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.31.1...v0.31.2
[0.31.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.31.0...v0.31.1
[0.31.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.12...v0.31.0
[0.30.12]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.11...v0.30.12
[0.30.11]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.10...v0.30.11
[0.30.10]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.9...v0.30.10
[0.30.9]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.8...v0.30.9
[0.30.8]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.7...v0.30.8
[0.30.7]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.6...v0.30.7
[0.30.6]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.5...v0.30.6
[0.30.5]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.4...v0.30.5
[0.30.4]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.3...v0.30.4
[0.30.3]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.2...v0.30.3
[0.30.2]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.1...v0.30.2
[0.30.1]: https://github.com/Automattic/jetpack-connection-js/compare/v0.30.0...v0.30.1
[0.30.0]: https://github.com/Automattic/jetpack-connection-js/compare/v0.29.10...v0.30.0
[0.29.10]: https://github.com/Automattic/jetpack-connection-js/compare/v0.29.9...v0.29.10
[0.29.9]: https://github.com/Automattic/jetpack-connection-js/compare/v0.29.8...v0.29.9
[0.29.8]: https://github.com/Automattic/jetpack-connection-js/compare/v0.29.7...v0.29.8
