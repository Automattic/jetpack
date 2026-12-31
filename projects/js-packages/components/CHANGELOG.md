# Changelog

### This is a list detailing changes for the Jetpack RNA Components package releases.

## [10.0.4] - 2026-12-28
### Changed
- Internal updates.

## [10.0.3] - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## [10.0.2] - 2026-12-17
### Changed
- Internal updates.

## [10.0.1] - 2026-12-17
### Changed
- Update dependencies.

## [10.0.0] - 2026-12-16
### Added
- Pricing table: Add a shared comparison for free, paid and bundle offers. [#56157]
- ProductPrice: Allow callers to provide a discount percentage calculated from unrounded prices. [#56154]

### Changed
- Update package dependencies. [#55217]

### Removed
- CheckboxCard: Replace the `previewUrl` and `onPreviewClick` props with an `actions` slot, so each consumer renders its own links under the title. [#55909]

### Fixed
- Pricing: Show consistent discounts and billing periods when comparing plans. [#56253]
- Pricing table: Place a header's only element at the bottom of the header, where a priced header puts its button. [#56015]

## [9.0.2] - 2026-12-10
### Changed
- Update dependencies.

## [9.0.1] - 2026-12-10
### Added
- HighlightBanner: Add an optional icon before the copy. [#53942]

## [9.0.0] - 2026-12-10
### Removed
- Remove the unused `BoostScoreGraph` and `Popover` components, the `isFirstMonthTrial` helper, and the unexported `getSiteAdminUrl` tool. Use `Popover` from `@wordpress/ui` instead of the removed `Popover`. [#55951]
- Remove the `AutomatticBylineLogo` export; the byline is now rendered directly by `JetpackFooter`. [#55952]

## [8.0.3] - 2026-12-07
### Changed
- Update dependencies.

## [8.0.2] - 2026-12-04
### Changed
- Update package dependencies. [#55619] [#55621]

### Fixed
- Pricing table: Line up the last feature row's name with its values. [#55688]

## [8.0.1] - 2026-12-01
### Changed
- Update package dependencies. [#55595]

## [8.0.0] - 2026-11-30
### Added
- Add an optional `closeOnClickOutsideExceptRef` prop to `IconTooltip`, for a caller's own field whose clicks shouldn't close the tooltip. Escape still closes the tooltip while focus is in that field. [#54943]
- Footer: Add a `showFeaturesLink` prop so a page that already links to Features can leave it out of the footer. [#55266]

### Removed
- Remove the unused `H2` heading component; use `Text` with `variant="headline-medium"` instead. [#55439]

### Fixed
- Media library: Skip the scripts and styles the page already loaded, even when they were concatenated. [#55349]

## [7.1.0] - 2026-11-23
### Added
- Add loadMediaLibrary(), which loads the WordPress media library when a dashboard first opens it. [#55120]

### Fixed
- JetpackFooter: Show the My Jetpack links on WordPress.com sites where the host shows My Jetpack. [#55174]
- JitmSlot: Take the JITM container back when the admin shell shows the slot's dashboard again. [#55075]

## [7.0.0] - 2026-11-17
### Removed
- Remove the deprecated `GlobalNotices` component, `useGlobalNotices` hook and `globalNoticesStore`; use `@wordpress/notices` directly. [#55007]

## [6.3.0] - 2026-11-16
### Added
- Add a HighlightBanner component: Jetpack's dark green banner with gradient orbs, previously copied into the Jetpack plugin and My Jetpack. [#54518]

### Changed
- Update package dependencies. [#54703]

## [6.2.1] - 2026-11-06
### Fixed
- Footer: Show the Features link to administrators only.

## [6.2.0] - 2026-11-04
### Added
- Add a SidebarFooter component for actions pinned to the bottom of a sidebar. [#54229]

### Changed
- Gravatar Hovercards: Update @gravatar-com/hovercards to 0.17.0, which adds defensive escaping of Gravatar profile data. [#54379]
- StatCard: Use the design system tooltip. [#54512]
- Update package dependencies. [#54512]

### Fixed
- JetpackFooter: Keep the footer styles in production builds. [#54512]

## [6.1.1] - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## [6.1.0] - 2026-10-28
### Added
- Add a PeriodSelector component: a dropdown of period presets with optional previous and next buttons. [#54149]
- Add a RadioCard component. [#54212]
- AdminPage: Add a `jp-admin-page__content` class to the content container. [#54105]
- PeriodSelector: Add a disabled prop. [#54202]
- Period Selector: Add a label that screen readers announce with the selected period. [#54209]

### Changed
- AutomatticIconLogo: Use the black Automattic symbol by default, without blue. [#54208]
- Update package dependencies. [#54118]

## [6.0.0] - 2026-10-26
### Added
- AdminPage: Add an ariaLabel prop that names the page region when the header shows breadcrumbs instead of a title. [#54055]
- AdminPage: Add a page action button that shows only its icon on screens 480px wide or narrower. [#53921]
- JetpackFooter: Add an entry without the stylesheet, and export the stylesheet on its own, so script-module builds can bundle the footer. [#53971]
- Support React 19. [#53882]

### Changed
- TermsOfService: Render with Text from @wordpress/ui. The `variant` prop now takes a @wordpress/ui Text variant, and the legacy Text spacing and `component` props are removed. [#53892]
- Update package dependencies. [#53951]

### Removed
- Remove the `NumberControl` component. Use `InputControl` from `@wordpress/ui` instead. [#54046]

### Fixed
- AdminPage: Stop clearing the shared REST API nonce and root when a page doesn't pass them. [#53397]

## [5.0.1] - 2026-10-20
### Changed
- Internal updates.

## [5.0.0] - 2026-10-19
### Added
- Add a CheckboxCard component. [#53733]
- AdminPage: Add a `globalControls` slot for Jetpack-wide controls, shown after the page actions in the header. [#53631]

### Changed
- Gravatar: Use the WordPress Design System neutral surface color token for the placeholder background. [#53800]
- Update package dependencies. [#53806]

### Removed
- Remove ProgressBar component. Use Progress or Meter from @wordpress/ui instead. [#53801]

## [4.0.4] - 2026-10-15
### Changed
- Update package dependencies. [#53004]

## [4.0.3] - 2026-10-14
### Changed
- Update dependencies.

## [4.0.2] - 2026-10-12
### Changed
- Internal updates.

## [4.0.1] - 2026-10-06
### Changed
- Jetpack Footer: Link to the My Jetpack Features tab instead of the retired Products tab. [#52778]

## [4.0.0] - 2026-10-05
### Changed
- Update package dependencies. [#52999]

### Removed
- Remove the Notice component; use Notice from @wordpress/ui instead. [#52932]
- Remove the unused ZendeskChat component. [#52074]

## [3.3.0] - 2026-09-28
### Added
- Add a `JitmSlot` component that renders the Jetpack in-dashboard message slot and keeps the message across route changes. [#52641]
- IconTooltip: Add a `label` prop to give the icon trigger an accessible name. [#52800]

### Changed
- IconTooltip: Keep focus on the trigger when a tooltip opens, and announce its content to screen readers. [#52736]
- IconTooltip: Show the trigger's focus ring the way other WordPress buttons do. [#52736]
- Use logical CSS properties so layouts mirror in right-to-left languages. [#52749]

### Deprecated
- Deprecate `GlobalNotices` and `useGlobalNotices`. Use `SnackbarNotices` from `@wordpress/notices` instead. [#52193]

### Fixed
- IconTooltip: Close a tooltip opened on hover when Escape is pressed, without moving focus. [#52799]

## [3.2.0] - 2026-09-23
### Added
- IconTooltip: Add a `trigger` prop that renders a text trigger in place of the icon, and a `closeOnClickOutside` prop to keep a tooltip open while the visitor works elsewhere on the page. [#52704]

### Fixed
- Tooltips: Open info tooltips with Enter or Space, close them with Escape, and keep hover tooltips from taking focus. [#52661]
- Tooltips: Resume tab order from the tooltip's trigger when focus leaves it. [#52661]

## [3.1.2] - 2026-09-23
### Fixed
- DiffViewer: Fix some inefficient regular expressions. [#52582]
- Footer: Hide Products and Help links when My Jetpack is unavailable. [#52557]

## [3.1.1] - 2026-09-21
### Changed
- Update dependencies.

## [3.1.0] - 2026-09-18
### Added
- IconTooltip: Add a `popoverClassName` prop to style the popover when it renders outside its wrapper. [#52465]

### Changed
- JetpackFooter: Link to the My Jetpack Features tab when it replaces the Products tab. [#52346]
- Update package dependencies. [#52187]

### Fixed
- Notice, PricingTable: Keep the icons colored now that @wordpress/icons 16 draws them as strokes. [#52187]

## [3.0.3] - 2026-09-15
### Changed
- Update package dependencies. [#52297]

## [3.0.2] - 2026-09-14
### Changed
- Update dependencies.

## [3.0.1] - 2026-09-09
### Changed
- Update dependencies.

## [3.0.0] - 2026-09-08
### Changed
- Update package dependencies. [#51701]

### Removed
- Remove the deprecated Chip component in favor of Badge from @wordpress/ui. [#51927]
- Remove unused components. [#51976]

### Fixed
- Admin page: Fix the page overlapping the admin menu in right-to-left languages. [#51963]

## [2.3.0] - 2026-09-01
### Added
- Upsell Banner: Add an optional dismiss button. [#51441]

### Changed
- Update package dependencies. [#51303] [#51802]

## [2.2.0] - 2026-08-19
### Added
- Gravatar: pick a stable Color Studio background color per email for initials identity avatars via bg_color [#50578]

## [2.1.1] - 2026-08-06
### Changed
- Update package dependencies. [#50509]

## [2.1.0] - 2026-08-03
### Changed
- Decorative card: Build on the shared Card component, inline the unlink glyph, and hide the card from assistive technology. [#50861]

## [2.0.1] - 2026-07-27
### Changed
- Update package dependencies. [#50751]

## [2.0.0] - 2026-07-22
### Removed
- Number Slider: remove the NumberSlider component. It wrapped the unmaintained react-slider dependency (which blocked React 19) and had a single consumer; use the WordPress RangeControl component from @wordpress/components directly instead. [#50289]

## [1.12.17] - 2026-07-20
### Changed
- PricingTable: Add optional `breakpoint` prop to control the viewport width at which offers switch from columns to stacked blocks (defaults to 'large'). [#50567]
- Update package dependencies. [#50510] [#50529]

### Fixed
- Jetpack Footer: Add explicit `display: flex` so the footer lays out horizontally on WordPress.com Simple sites instead of stacking vertically. [#50637]

## [1.12.16] - 2026-07-13
### Fixed
- Pricing table: Align the highlighted column's gradient background to the right edge of the card. [#50346]

## [1.12.15] - 2026-07-09
### Changed
- Update package dependencies. [#49272]
- Update WPDS design tokens to the @wordpress/theme 0.16/0.17 names (see https://github.com/WordPress/gutenberg/blob/trunk/packages/theme/CHANGELOG.md#0160-2026-06-24 ). [#49272]

## [1.12.14] - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183] [#50212]

## [1.12.13] - 2026-06-26
### Changed
- Internal updates.

## [1.12.12] - 2026-06-25
### Fixed
- Icon tooltip: Type `iconCode` as `ReactElement` so it matches the `@wordpress/icons` Icon and `@wordpress/ui` 0.15 type definitions. [#49795]

## [1.12.11] - 2026-06-24
### Removed
- Remove deprecated Spinner component. Use Spinner from @wordpress/components instead. [#49856]

## [1.12.10] - 2026-06-23
### Changed
- Update package dependencies. [#49831]

## [1.12.9] - 2026-06-22
### Changed
- Update package dependencies. [#49691] [#49757]

## [1.12.8] - 2026-06-15
### Changed
- Update package dependencies. [#49631]

## [1.12.7] - 2026-06-15
### Changed
- Internal updates.

## [1.12.6] - 2026-06-09
### Changed
- Update package dependencies. [#49273]

## [1.12.5] - 2026-06-08
### Fixed
- NavigatorModal: Keep the modal open when the control inside opens an external WP Modal. [#49389]

## [1.12.4] - 2026-06-08
### Changed
- Internal updates.

## [1.12.3] - 2026-06-03
### Changed
- Internal updates.

## [1.12.2] - 2026-06-02
### Changed
- AdminPage: Ensure Hello Dolly doesn't require per-page overrides. [#48472]

### Fixed
- Pricing table: Render feature tooltips as a portal so they are no longer hidden behind the admin sidebar. [#49318]

## [1.12.1] - 2026-06-01
### Changed
- Update package dependencies. [#48404]

### Fixed
- PricingCard: Render the CTA with the @wordpress/ui Button (solid variant) so it shows correct button styling instead of unstyled text. [#49197]

## [1.12.0] - 2026-05-25
### Added
- Add subpath exports for `Button`, `PricingTable`, and `ProductPrice` so they can be imported directly from bundles that cannot import the package barrel. [#49063]

### Changed
- Replace self-imports via package name with relative imports to remove circular-dep risk. [#49096]

### Fixed
- AdminPage: Update the header-height tab-shift rule so it keeps matching after `@wordpress/admin-ui` 2.1 changed the page header element from `<header>` to `<div>`. [#49101]
- AdminPage: Keep header height consistent across tabs so the tab strip no longer shifts vertically when switching tabs. [#49080]
- AdminPage: Update the SCSS module's `> header` selectors to `> :first-child` so they keep matching after `@wordpress/admin-ui` 2.1 changed the page header element from `<header>` to `<div>`. [#49018]

## [1.11.3] - 2026-05-21
### Changed
- Mark ContextualUpgradeTrigger as @deprecated. Use Notice from @wordpress/ui instead. The implementation is unchanged. [#48909]
- Update package dependencies. [#48405] [#49012]

## [1.11.2] - 2026-05-19
### Changed
- Deprecate Status; inline @wordpress/ui Text in consumers. [#48711]

## [1.11.1] - 2026-05-14
### Changed
- Update package dependencies. [#48696]

## [1.11.0] - 2026-05-11
### Added
- AdminPage: Add admin-page and jetpack-footer sub-path exports for use in wp-build dashboards. [#48510]
- Global Notices: Add global-notices sub-path export for use in wp-build dashboards. [#48586]
- Gravatar: Add a component with hovercard support at the `./gravatar` subpath, shared across products that render subscriber or response avatars. [#48581]

### Changed
- AdminPage: Update to @wordpress/admin-ui 2.0.0 and use the new `visual` prop to render the Jetpack logo alongside the page title. [#48410]
- Components: Use Link from `@wordpress/ui` instead of ExternalLink. [#48529]

### Removed
- Components: Remove Gridicon component. [#48537]

### Fixed
- AdminPage: Pass a stable `jp-admin-page__page` className to admin-ui's Page so layout overrides survive admin-ui 2.0.0's switch to CSS Modules; pin the header heading level to `<h2>` and center the new `visual` slot to keep the Jetpack logo aligned with the title. [#48410]

## [1.10.0] - 2026-05-04
### Added
- AdminPage: Add `unwrapped` prop to render children directly inside the admin-ui Page, skipping the default Container/Col grid wrap. Use for full-bleed pages (DataViews-based admin surfaces) that own their own scroll/layout model. [#48244]
- ToggleControl: Forward the `aria-label` prop to the underlying checkbox so consumers can label toggles that have no visible label. [#48277]

### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Remove "new" style variant from the Chip component. [#48174]

### Deprecated
- Mark the Spinner component as deprecated in favor of the WordPress Core Spinner from @wordpress/components. [#47451]

## [1.9.0] - 2026-04-27
### Deprecated
- Componentry: Deprecate the Chip component. Use Badge from @wordpress/ui instead — map type="new" to intent="stable". [#48162]

## [1.8.3] - 2026-04-20
### Changed
- AdminPage: Add a stable, non-hashed `jp-admin-page` class on the component root so shared SCSS mixins and global stylesheets can target AdminPage without coupling to the hashed CSS-Modules className. [#48109]
- Button, ToggleControl: Remove Jetpack color overrides on core WordPress components. [#47317]
- Update package dependencies. [#48106] [#48126] [#48141]

### Removed
- Remove internal Badge component in favor of @wordpress/ui. [#48156]

### Fixed
- Navigator modal: Allow overlay closing when users click it. [#48121]

## [1.8.2] - 2026-04-15
### Changed
- Update package dependencies. [#47907]

## [1.8.1] - 2026-04-09
### Changed
- Update package dependencies. [#47890]

## [1.8.0] - 2026-04-06
### Added
- Add onGoBack and onClose callback props to NavigatorModal Screen and Header components. [#47896]

### Changed
- JetpackFooter: Update footer design with Products and Help navigation links, removing About, Privacy, and Terms links and related props. [#47840]
- Remove padding from admin page header subtitle for consistent spacing. [#47418]
- Update network admin settings visually. [#47912]
- Update package dependencies. [#47870]

### Fixed
- JetpackFooter: Pin base font-size to design token to prevent page context from leaking into footer layout. [#47921]

## [1.7.0] - 2026-03-30
### Changed
- Remove double heading wrapper from AdminPage title, fixing header title sizing across all Jetpack admin pages. [#47696]
- Update legacy Node calls. [#47770]
- Update package dependencies. [#47799]

## [1.6.1] - 2026-03-23
### Changed
- Update package dependencies. [#47684] [#47719]

### Fixed
- Prevent content from overlapping the page header. [#47697]
- Prevent horizontal scroll on narrow viewports. [#47490]

## [1.6.0] - 2026-03-16
### Added
- Add support for X connection. [#47538]
- AdminPage: Add breadcrumbs prop passthrough to admin-ui Page component. [#47493]

### Changed
- Update dependencies. [#47472]

### Fixed
- Fix AdminPage footer Container causing horizontal scroll on narrow viewports by explicitly setting box-sizing: border-box. [#47570]

## [1.5.0] - 2026-03-09
### Added
- Add AdminHeader component wrapping @wordpress/admin-ui Page for unified admin page headers. [#47313]

### Changed
- AdminPage: Override admin-ui header position so it's not sticky. [#47313]
- AdminPage: Remove admin-ui header border via scoped CSS to support unified admin-ui Page layout. [#47313]
- AdminPage: Remove header border-bottom for a cleaner unified header appearance. [#47313]
- Remove padding from admin page header subtitle for consistent spacing. [#47417]
- Replace admin-ui CSS proxy file with direct import, now that webpack-config handles bundling centrally. [#47313]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Widen AdminPage subTitle prop type from string to ReactNode. [#47434]

### Fixed
- AdminPage: Fix aria-label attribute by passing a string value to the Page component. [#47461]
- Admin page: Fix Hello Dolly banner display and clear floats on Jetpack admin pages. [#47313]
- Admin Page: Restore border on header component. [#47425]

## [1.4.16] - 2026-02-26
### Changed
- Container: Adjust maximum width to 1040px. [#47308]
- Update package dependencies. [#47285] [#47300] [#47309]

### Fixed
- Button: Loosen `ref` type from `HTMLInputElement` to `HTMLElement`. [#47300]
- NavigatorModal: Guard against WordPress Modal dismisser mechanism to prevent the modal from being closed when an external modal (e.g. Image Studio) opens. [#47180]

## [1.4.15] - 2026-02-23
### Changed
- Update dependencies.

## [1.4.14] - 2026-02-18
### Changed
- Set `.repository.url` in `package.json` to the mirror repo rather than the monorepo. [#47149]
- Update package dependencies. [#47173]

## [1.4.13] - 2026-02-16
### Changed
- Update package dependencies. [#47099]

### Fixed
- Compatibility: Clean up deprecated CSS. [#47067]

## [1.4.12] - 2026-02-10
### Changed
- Update package dependencies. [#47002]

### Fixed
- RNA: Fix build folder extensions and copy SCSS assets. [#46938]

## [1.4.11] - 2026-02-04
### Changed
- NavigatorModal: Prevent scrolling for navigator screen for large content. [#46925]

## [1.4.10] - 2026-02-03
### Changed
- Update package dependencies. [#46905]

## [1.4.9] - 2026-02-02
### Added
- NavigatorModal: Allow passing all the props supported by underlying components. [#46856]

### Changed
- NavigatorModal: Allow customizing the modal via stable BEM class names. [#46818]
- Update package dependencies. [#46854]

## [1.4.8] - 2026-01-26
### Changed
- Update dependencies.

## [1.4.7] - 2026-01-23
### Changed
- Internal updates.

## [1.4.6] - 2026-01-19
### Changed
- Update package dependencies. [#46647]

## [1.4.5] - 2026-01-14
### Changed
- Internal updates.

## [1.4.4] - 2026-01-07
### Changed
- Update package dependencies. [#46456]

## [1.4.3] - 2025-12-22
### Added
- Added subpath export for jetpack-logo component. [#46206]
- NavigatorModal: Add support for dynamic footer actions. [#46279]

### Changed
- NavigatorModal: Improve modal height and z-index. [#46322]
- NavigatorModal: Make the modal full size by default. [#46366]
- Update package dependencies. [#46362] [#46363]

### Fixed
- NavigatorModal: Remove extra padding for screen component following recent Gutenberg changes. [#46334]

## [1.4.2] - 2025-12-15
### Added
- NavigatorModal: Add header icon support for Screen component. [#46265]

## [1.4.1] - 2025-12-11
### Changed
- Improve scrolling for navigator modal sidebar and content. [#46252]

## [1.4.0] - 2025-12-08
### Added
- Jetpack Logo: Add support for customized title in shared component. [#46162]

### Changed
- Make `NavigatorModal` responsive using container queries. [#46102]

## [1.3.13] - 2025-12-01
### Added
- Add NavigatorModal component. [#46101]

### Changed
- Update package dependencies. [#46143]

## [1.3.12] - 2025-11-20
### Changed
- Update package dependencies. [#46022]

## [1.3.11] - 2025-11-18
### Changed
- Update dependencies.

## [1.3.10] - 2025-11-17
### Changed
- Update package dependencies. [#45915] [#45958]

## [1.3.9] - 2025-11-10
### Changed
- Replace icons removed from @wordpress/icons with alternatives. [#45760]
- Update package dependencies. [#45737]

## [1.3.8] - 2025-11-03
### Added
- Add domains icon to the Gridicon component. [#45716]

## [1.3.7] - 2025-10-28
### Changed
- Update package dependencies. [#45652]

## [1.3.6] - 2025-10-13
### Changed
- Update dependencies.

## [1.3.5] - 2025-10-02
### Changed
- Update package dependencies. [#45334] [#45335]

## [1.3.4] - 2025-09-22
### Changed
- Update dependencies.

## [1.3.3] - 2025-09-19
### Changed
- Update package dependencies. [#45173] [#45229]

## [1.3.2] - 2025-09-08
### Changed
- Update package dependencies. [#45027] [#45097]

## [1.3.1] - 2025-09-01
### Changed
- My Jetpack: Add product interstitials state management. [#44772]

## [1.3.0] - 2025-08-25
### Changed
- Use PricingTable component for product interstitials. [#44801]

## [1.2.2] - 2025-08-25
### Changed
- Update dependencies.

## [1.2.1] - 2025-08-18
### Changed
- Update dependencies.

## [1.2.0] - 2025-08-14
### Added
- Add new Interstitial component. [#44665]

## [1.1.19] - 2025-08-13
### Changed
- Update package dependencies. [#44701]

## [1.1.18] - 2025-08-11
### Changed
- Update package dependencies. [#44677]

### Fixed
- I18n: Improve context hints in comments for translators. [#44686]

## [1.1.17] - 2025-08-04
### Changed
- Internal updates.

## [1.1.16] - 2025-07-30
### Changed
- Internal updates.

## [1.1.15] - 2025-07-23
### Changed
- Internal updates.

## [1.1.14] - 2025-07-21
### Changed
- Update package dependencies. [#44356]

## [1.1.13] - 2025-07-10
### Changed
- Update package dependencies. [#44219]

## [1.1.12] - 2025-07-08
### Changed
- Update dependencies.

## [1.1.11] - 2025-07-08
### Changed
- Update package dependencies. [#44217]

### Fixed
- Fix config to include all the TypeScript files for type checking. [#44177]

## [1.1.10] - 2025-07-07
### Changed
- Internal updates.

## [1.1.9] - 2025-07-03
### Changed
- Update package dependencies. [#44151]

## [1.1.8] - 2025-07-01
### Changed
- Internal updates.

## [1.1.7] - 2025-06-30
### Changed
- Update dependencies.

## [1.1.6] - 2025-06-24
### Changed
- Update dependencies.

## [1.1.5] - 2025-06-23
### Changed
- Update package dependencies. [#44020]

## [1.1.4] - 2025-06-19
### Changed
- Update dependencies.

## [1.1.3] - 2025-06-18
### Changed
- Internal updates.

## [1.1.2] - 2025-06-16
### Changed
- Update package dependencies. [#43951]

## [1.1.1] - 2025-06-10
### Changed
- Update dependencies.

## [1.1.0] - 2025-06-04
### Added
- Add functionality to correctly display database threats in the Protect UI. [#43663]

### Changed
- Update package dependencies. [#43766]

## [1.0.0] - 2025-06-03
### Changed
- Update package dependencies. [#43718] [#43734]

## [0.73.4] - 2025-06-02
### Added
- Added className prop to AdminPage component. [#43592]

### Changed
- sass: `@use` rather than `@import` for `@automattic/jetpack-base-styles/gutenberg-base-styles`. [#43607]

## [0.73.3] - 2025-05-26
### Changed
- Update package dependencies. [#43578]

## [0.73.2] - 2025-05-22
### Fixed
- Fixed Swipeable width being stale on window resize. [#43510]

## [0.73.1] - 2025-05-19
### Changed
- Update dependencies.

## [0.73.0] - 2025-05-12
### Changed
- Use `formatCurrency()` and `getCurrencyObject()` functions from the `@automattic/number-formatters` package. [#42796]

### Removed
- Remove the `numberFormat()` function. This is a breaking change; use the `@automattic/number-formatters` package instead. [#42864]

## [0.72.6] - 2025-05-05
### Changed
- Update package dependencies. [#43320] [#43326]

### Fixed
- JS Packages: Decrease CSS priority of global styles to prevent them from applying within the editor. [#43035]
- Linting: Address final rules in WordPress Stylelint config. [#43296]
- Linting: Do additional stylesheet cleanup. [#43247]

## [0.72.5] - 2025-04-28
### Changed
- Connection: Mark external links as external. [#43152]

### Fixed
- Code: Use modern font MIME types for inline fonts. [#43227]
- Linting: Fix more Stylelint violations. [#43213]
- My Jetpack: Fix TypeScript type checking and the corresponding errors. [#43205]

## [0.72.4] - 2025-04-14
### Changed
- Adjust relative imports in TypeScript sources to use correct extensions after enabling TypeScript's new `rewriteRelativeImportExtensions` option. [#42990]

### Fixed
- Linting: Update stylesheets to use WordPress rules for fonts and colors. [#42920] [#42928]
- Linting: Format SCSS imports consistently. [#43018]
- Linting: Use double colon notation for pseudo-element selectors. [#43019]

## [0.72.3] - 2025-04-07
### Changed
- Linting: First pass of style coding standards. [#42734]

### Fixed
- Fix TypeScript type checking in the monorepo. [#42817]

## [0.72.2] - 2025-04-01
### Changed
- Update package dependencies. [#42809]

## [0.72.1] - 2025-04-01
### Changed
- Update package dependencies. [#42762]

## [0.72.0] - 2025-03-31
### Added
- Add dot-page component. [#42625]

### Changed
- Implement a continuous loop in testimonial slider. [#42781]

### Fixed
- Components: Prevent deprecation notices by adding `__next40pxDefaultSize` to controls. [#42677]

## [0.71.0] - 2025-03-26
### Removed
- Remove threat components. [#41654]

### Fixed
- Split Button: Increase compatibility of components, preventing console warnings. [#42627]

## [0.70.1] - 2025-03-24
### Fixed
- Fix admin panel header component layout. [#42614]

## [0.70.0] - 2025-03-24
### Changed
- Update component that renders the terms of service to have a text-only version. [#42600]

## [0.69.1] - 2025-03-18
### Changed
- Update package dependencies. [#42509] [#42511]

## [0.69.0] - 2025-03-17
### Added
- Add build. [#41536]

## [0.68.2] - 2025-03-12
### Added
- Add role to Jetpack footer. [#42156]
- Provide connection data to footer component. [#42000]

## [0.68.1] - 2025-03-05
### Changed
- Update package dependencies. [#42162]

## [0.68.0] - 2025-03-03
### Added
- Stat Card: add hideValue prop. [#41454]

### Changed
- Update package dependencies. [#42081] [#42163]

## [0.67.1] - 2025-02-24
### Changed
- Update package dependencies. [#41955]

## [0.67.0] - 2025-02-17
### Added
- Use full import paths with JS extensions. [#41524]

## [0.66.1] - 2025-02-11
### Changed
- Internal updates.

## [0.66.0] - 2025-02-05
### Added
- jetpack-components: Export the getRedirectUrl function with subpath [#41078]

### Changed
- Updated package dependencies. [#41486] [#41491] [#41577]

## [0.65.5] - 2025-02-03
### Changed
- Updated package dependencies. [#41286]

## [0.65.4] - 2025-01-20
### Added
- Add an optional sandboxed tag to show if the current user is sandboxing their API. [#40971]
- Add option for additional custom footer elements. [#40943]

### Changed
- Updated package dependencies. [#41099]

## [0.65.3] - 2025-01-09
### Changed
- Updated social-logos import from default to named. [#40816]

## [0.65.2] - 2025-01-06
### Changed
- Updated package dependencies. [#40797] [#40798] [#40835] [#40841]

## [0.65.1] - 2024-12-23
### Changed
- Internal updates.

## [0.65.0] - 2024-12-16
### Changed
- Fixes ThreatsDataViews defaultLayouts. [#40598]
- Updated package dependencies. [#40564] [#40598]

### Fixed
- Fix ToggleControl's help text indent to align with label text. [#40510]

## [0.64.1] - 2024-12-09
### Removed
- Remove bulk action support from the ThreatsDataViews component. [#40483]

### Fixed
- Fixed threat type values and labels. [#40467]

## [0.64.0] - 2024-12-04
### Changed
- Changed text domain from 'jetpack' to 'jetpack-components'. [#40368]
- Minor enhancements to the ThreatsDataViews component [#40398]
- Updated package dependencies. [#40363]

## [0.63.0] - 2024-11-26
### Changed
- Updates ThreatModal flow [#40214]

## [0.62.0] - 2024-11-25
### Added
- Add Stats icon [#40236]
- Adds ThreatModal component and stories [#40197]

### Changed
- Updated package dependencies. [#40288]

## [0.61.0] - 2024-11-18
### Added
- Gridicon Component: Add support for help-outline icon. [#39867]

## [0.60.0] - 2024-11-14
### Added
- Adds tooltips for each ThreatFixerButton state [#40111]

### Fixed
- Fixes the loading placeholder that didn't disappear when the price loads. [#40157]

## [0.59.0] - 2024-11-11
### Added
- Add ThreatsDataViews component [#39754]
- Components: add ref for container component [#39850]
- IconTooltip: add support for showing tooltip on hover. [#39916]

### Changed
- Add ToggleGroupControl to ThreatsDataViews for easily toggling between Active and Historical threats [#39901]
- Updated package dependencies. [#39999] [#40000] [#40060]

## [0.58.1] - 2024-11-04
### Added
- Enable test coverage. [#39961]

### Fixed
- Fix tooltip behavior. [#39879]

## [0.58.0] - 2024-10-15
### Added
- Add DiffViewer component [#39672]
- Add ThreatSeverityBadge component [#39758]

## [0.57.0] - 2024-10-14
### Added
- Add JetpackProtectLogo component. [#39703]
- Add MarkedLines component. [#39674]

## [0.56.3] - 2024-10-10
### Changed
- Components - getRedirectUrl: use file extension on import for linter to find definitions
- Updated package dependencies.

## [0.56.2] - 2024-10-07
### Changed
- Updated package dependencies. [#39594]

## [0.56.1] - 2024-10-02
### Changed
- Updated package dependencies. [#39610]

## [0.56.0] - 2024-09-25
### Added
- Added StatCard component export [#35739]

## [0.55.17] - 2024-09-18
### Changed
- Internal updates.

## [0.55.16] - 2024-09-16
### Changed
- Updated package dependencies. [#39332]

## [0.55.15] - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## [0.55.14] - 2024-09-09
### Changed
- Updated package dependencies. [#39278]

## [0.55.13] - 2024-09-05
### Changed
- Internal updates.

## [0.55.12] - 2024-09-05
### Changed
- Updated package dependencies. [#39176]

### Fixed
- ToggleControl: Update styles for WordPress/gutenberg#63490. [#39176]

## [0.55.11] - 2024-08-29
### Changed
- Updated package dependencies. [#39111]

## [0.55.10] - 2024-08-23
### Changed
- Internal updates.

## [0.55.9] - 2024-08-21
### Fixed
- Revert recent SVG image optimizations. [#38981]

## [0.55.8] - 2024-08-19
### Changed
- Updated package dependencies. [#38893]

### Fixed
- Lossless image optimization for images (should improve performance with no visible changes). [#38750]

## [0.55.7] - 2024-08-15
### Changed
- Updated package dependencies. [#38665]

## [0.55.6] - 2024-08-09
### Removed
- Tests: Removed react-test-renderer. [#38755]

## [0.55.5] - 2024-08-05
### Fixed
- Fixed TS types for Notice components by marking optional props as such [#38686]

## [0.55.4] - 2024-08-01
### Added
- Update Welcome Banner and set async site-only connection [#38534]

## [0.55.3] - 2024-07-30
### Changed
- React: Changing global JSX namespace to React.JSX [#38585]

## [0.55.2] - 2024-07-26
### Added
- Export button props type to be used elsewhere [#38549]

## [0.55.1] - 2024-07-25
### Added
- Added `className` prop to `Alert` component [#38450]

### Changed
- React compatibility: Ensuring createRoot is not called more than once. [#38495]

## [0.55.0] - 2024-07-22
### Removed
- Remove compatibility with WordPress 6.4. [#38386]

## [0.54.4] - 2024-07-18
### Changed
- Internal updates.

## [0.54.3] - 2024-07-03
### Changed
- Updated package dependencies. [#38132]

## [0.54.2] - 2024-06-25
### Added
- Added social preview for Threads [#38003]

## [0.54.1] - 2024-06-24
### Fixed
- Updated threads icon color [#37977]

## [0.54.0] - 2024-06-21
### Added
- Added Chip component [#37916]

## [0.53.10] - 2024-06-12
### Changed
- Updated package dependencies. [#37796]

## [0.53.9] - 2024-06-11
### Changed
- Updated package dependencies. [#37779]

## [0.53.8] - 2024-06-10
### Changed
- Change codebase to use clsx instead of classnames. [#37708]

## [0.53.7] - 2024-06-05
### Changed
- Updated package dependencies. [#37669]

## [0.53.6] - 2024-05-30
### Changed
- Connection: Update connection ToS messaging slightly [#37536]

## [0.53.5] - 2024-05-23
### Changed
- Updated package dependencies. [#36964]

## [0.53.4] - 2024-05-22
### Changed
- Internal updates.

## [0.53.3] - 2024-05-16
### Added
- Social | Wired up confirmation UI with connect button [#37295]

### Changed
- Updated package dependencies. [#37379] [#37380] [#37382]

## [0.53.2] - 2024-05-13
### Added
- Added --jp-gray-5 as an alias of --jp-gray to the theme [#37327]

### Fixed
- Fixed notices z-index for global notices when modal is open [#37196]

## [0.53.1] - 2024-05-09
### Added
- Added GlobalNotices component and useGlobalNotices hook [#37286]

## [0.53.0] - 2024-05-08
### Added
- Social: Added add connection modal [#37211]

### Changed
- Jetpack Backup: Add a LoadingPlaceholder while waiting for Jetpack Backup price [#37238]

## [0.52.1] - 2024-05-06
### Changed
- Updated package dependencies. [#37147] [#37148] [#37160]

## [0.52.0] - 2024-04-11
### Added
- Added connected card to the A4A plugin. [#36747]
- Jetpack Components: add a new prop for custom classes for the ActionButton component [#36771]

## [0.51.0] - 2024-04-08
### Added
- Added AutomatticIconLogo and AutomatticForAgenciesLogo components. [#36664]

### Changed
- Jetpack Components: only display div that contains title if a title is passed. [#36711]
- Updated package dependencies. [#36756, #36760, #36761]

## [0.50.5] - 2024-03-29
### Changed
- Internal updates.

## [0.50.4] - 2024-03-27
### Changed
- Updated package dependencies. [#36539, #36585]

## [0.50.3] - 2024-03-25
### Added
- Annotations: Make it possible to interact with them [#36453]
- Create RadioControl component [#36532]

## [0.50.2] - 2024-03-14
### Added
- Add Bluesky color [#36181]

## [0.50.1] - 2024-03-12
### Added
- Social Logos: add new SMS icon. [#36176]

### Changed
- Updated package dependencies. [#36325]

## [0.50.0] - 2024-03-07
### Added
- Fix typescript errors [#35904]

## [0.49.2] - 2024-03-04
### Changed
- Updated package dependencies.

## [0.49.1] - 2024-03-01
### Changed
- Update ProgressBar styles. [#35968]

## [0.49.0] - 2024-02-27
### Added
- Components: add AI icon [#35965]

## [0.48.4] - 2024-02-22
### Added
- Adding accesible text for external links on connection page and footer [#35733]

### Changed
- Updated package dependencies. [#35793]

### Fixed
- Jetpack Logo: prevent VoiceOver on Safari from reading SVG content [#35752]

## [0.48.3] - 2024-02-19
### Added
- Added support for annotations in graph [#34978]

## [0.48.2] - 2024-02-13
### Changed
- Updated package dependencies. [#35608]

## [0.48.1] - 2024-02-05
### Changed
- Update clicking an icon tooltip to cause the tooltip to show/hide instead of always showing. [#35312]
- Updated package dependencies.

## [0.48.0] - 2024-01-29
### Changed
- Move the UpsellBanner component to js-packages/components [#35228]

### Fixed
- Fix TypeScript type for a Boost Score prop [#35273]

## [0.47.0] - 2024-01-18
### Added
- My Jetpack: add a Jetpack Manage banner. [#35078]

## [0.46.0] - 2024-01-18
### Changed
- Use blog ID for links instead of site slug. [#34950]

## [0.45.10] - 2024-01-04
### Changed
- Updated package dependencies. [#34815] [#34816]

### Fixed
- Added consistency for Jetpack footer links [#34787]

## [0.45.9] - 2024-01-02
### Changed
- Updated the design and fixed a11y for Quick Share buttons. [#34754]

## [0.45.8] - 2023-12-19
### Changed
- Updated package dependencies. [#34694, #34696]

## [0.45.7] - 2023-12-13
### Added
- Added `className` prop to RecordMeterBar component [#34182]

## [0.45.6] - 2023-12-11
### Fixed
- Fixed resizing of the performance history graph. [#34185]

## [0.45.5] - 2023-12-06
### Changed
- Updated package dependencies. [#34416]

## [0.45.4] - 2023-12-03
### Changed
- Updated package dependencies. [#34411] [#34427]

## [0.45.3] - 2023-11-21
### Fixed
- Fixed ActionPopover CSS variables. [#34226]

## [0.45.2] - 2023-11-20

## [0.45.1] - 2023-11-14
### Changed
- Updated package dependencies. [#34093]

## [0.45.0] - 2023-11-13
### Fixed
- Fixed React warnings in Boost Score Graph. [#34014]

## [0.44.4] - 2023-11-03
### Changed
- Updated package dependencies. [#33904]

## [0.44.3] - 2023-10-31
### Fixed
- Fix IconTooltip Popover styles. [#33856]

## [0.44.2] - 2023-10-30
### Changed
- Social: Update Nextdoor icon styling so it's round. [#33834]

## [0.44.1] - 2023-10-23
### Changed
- Use pointer-events: None on arrow icon so its click behavior falls back to the container/underlying component. [#33733]

## [0.44.0] - 2023-10-19
### Added
- Add a `ProgressBar` component. [#33054]
- Social: Add the Nextdoor connection toggle [#33663]

### Changed
- Updated package dependencies. [#33687]

## [0.43.4] - 2023-10-17
### Changed
- Updated package dependencies. [#33646]

## [0.43.3] - 2023-10-16
### Changed
- Replaced inline social icons with social-logos package. [#33613]
- Updated package dependencies. [#33584, #33429]

## [0.43.2] - 2023-10-11
### Changed
- Changed Twitter icon and label to X [#33445]

## [0.43.1] - 2023-10-10
### Changed
- Boost Score Graph: Show a straight line before the first data point. [#33133]
- Updated package dependencies. [#33428]

## [0.43.0] - 2023-10-03
### Added
- Added new sharing icon [#33244]

## [0.42.5] - 2023-09-25
### Added
- Added WhatsApp social icon. [#33074]
- Added CopyToClipboard component. [#33265]

## [0.42.4] - 2023-09-19

- Minor internal updates.

## [0.42.3] - 2023-09-13
### Changed
- Updated package dependencies. [#33001]

## [0.42.2] - 2023-09-11
### Changed
- Bump pkgs version [#32825]

## [0.42.1] - 2023-09-04
### Changed
- Updated package dependencies. [#32803] [#32804]

## [0.42.0] - 2023-09-01
### Added
- Popover: Added new component. [#32690]

### Changed
- Renamed pricing-slider to number-slider [#32780]

### Removed
- Remove unnecessary files from mirror repo and published package. [#32674]

## [0.41.2] - 2023-08-28
### Added
- Add uPlot library and boost score graph component [#32016]

### Changed
- UI: Improve discount elements for pricing section [#32545]
- Updated package dependencies. [#32016]

### Fixed
- BoostScoreGraph: add mock module to avoid the mobile editor importing incompatible web dependencies. [#32672]

## [0.41.1] - 2023-08-09
### Changed
- Updated package dependencies. [#32166]

## [0.41.0] - 2023-07-24
### Added
- Jetpack Footer: added generic links [#31627]

### Changed
- Updated package dependencies. [#31999]

## [0.40.4] - 2023-07-18
### Changed
- Use Connection initial state for fetching Calypso Env. [#31906]
- Code quality improvements. [#31684]

## [0.40.3] - 2023-07-17
### Changed
- Updated package dependencies. [#31872]

## [0.40.2] - 2023-07-11
### Changed
- Updated package dependencies. [#31785]

## [0.40.1] - 2023-07-05
### Changed
- Adjust component pricing slider border and box-shadow styling. [#31593]
- Updated package dependencies. [#31659] [#31661]
- Update storybook mdx to use `@storybook/blocks` directly rather than `@storybook/addon-docs`. [#31607]

### Fixed
- Add tagName prop to Col and Container [#31606]
- Fix Jetpack footer accessibility issues [#31417]

## [0.40.0] - 2023-06-26
### Added
- Add authentication to Zendesk chat. [#31339]

## [0.39.0] - 2023-06-23
### Added
- Add component Pricing Slider for Stat pricing page.
- Added config values to publish mirror repo
- Auto-publish jetpack-components package to npm

## 0.38.1 - 2023-06-21
### Changed
- Updated package dependencies. [#31468]

## 0.38.0 - 2023-06-15
### Added
- Add testimonial component and use it on the backup connect screen [#31221]

## 0.37.0 - 2023-06-06
### Changed
- Update connection module to have an RNA option that updates the design [#31201]
- Updated package dependencies. [#31129]
- Update pricing table tooltip to allow its position to be configurable from pricing table. [#31107]

## 0.36.0 - 2023-05-29
### Added
- Added the Instagram social icon [#30803]
- Updated icons from social-link block from @wordpress/block-library [#29803]

### Fixed
- Fixed the SIG feature check to disable the media picker [#30888]
- Fixed version [#29803]
- Fix ternary issue with translations that were failing builds [#30877]

## 0.35.0 - 2023-05-22
### Added
- Action Button: Add "Disabled" prop. [#30570]

## 0.34.0 - 2023-05-18
### Added
- Add a new component for the Boost Score Bar used in the Boost plugin and later, in the Jetpack plugin [#30037]

### Changed
- Update pricing table tooltip to allow its position to be configurable from pricing table. [#30751]

## 0.33.0 - 2023-05-02
### Added
- Added "wide" variant and styled unordered lists to icon tooltip content. [#30399]

### Changed
- Updated package dependencies.

### Removed
- Remove conditional rendering from zendesk chat widget component due to it being handled by an api endpoint now. [#29942]

## 0.32.1 - 2023-05-01
### Changed
- Minor internal updates.

## 0.32.0 - 2023-04-25
### Added
- Add a Toggle component. [#30166]
- Add Status component. [#30166]

### Fixed
- RNA: Fix button box-shadow radius on Linux build of Firefox [#30249]

## 0.31.6 - 2023-04-19
### Changed
- Updated package dependencies. [#30015]

### Removed
- Remove WordPress 6.0 backwards-compatibility code. [#30126]

## 0.31.5 - 2023-04-17
### Changed
- Updated package dependencies. [#30019]

### Fixed
- Set Term of service links whitespace to no wrap. [#29683]

## 0.31.4 - 2023-04-04
### Changed
- Updated package dependencies. [#29854]

## 0.31.3 - 2023-04-03
### Changed
- Minor internal updates.

## 0.31.2 - 2023-03-29
### Changed
- Minor internal updates.

## 0.31.1 - 2023-03-28
### Changed
- Minor internal updates.

## 0.31.0 - 2023-03-27
### Changed
- Added option for CUT component to have a tooltip [#29609]

## 0.30.2 - 2023-03-23
### Changed
- Updated package dependencies.

## 0.30.1 - 2023-03-20
### Changed
- RNA: tweak secondary button styling [#29475]
- Updated package dependencies. [#29471]

## 0.30.0 - 2023-03-13
### Added
- Add Zendesk chat module to My Jetpack page [#28712]

### Changed
- Updated pricing table component to allow a custom tooltip class. Will allow more flexibility over styling individual tooltips. [#29250]

## 0.29.0 - 2023-03-08
### Added
- Add loading placeholder component into js-packages [#29270]

### Changed
- Updated package dependencies. [#29216]

## 0.28.0 - 2023-02-28
### Added
- Added arrow-left and arrow-right icons to the Gridicon component [#28826]
- JS Components: add Mastodon icon [#28987]
- JS Components: add pricing-utils folder to store pricing-related helper functions. [#29139]

### Fixed
- Revise Jetpack connection agreement text to comply with our User Agreement [#28403]
- Update React peer dependencies to match updated dev dependencies. [#28924]

## 0.27.7 - 2023-02-20
### Fixed
- Changed wrong version [#28824]
- Use External Link icons for external links [#28922]

## 0.27.6 - 2023-02-15
### Changed
- Editing changelog for Jetpack 11.9-a.3 [#28971]

### Fixed
- Fixed a circular dependency reference [#28937]

## 0.27.5 - 2023-02-15
### Changed
- Update to React 18. [#28710]

## 0.27.4 - 2023-02-08
### Changed
- Updated package dependencies. [#28682, #28700]

## 0.27.3 - 2023-01-26
### Changed
- Use `flex-start` instead of `start` for better browser compatibility. [#28530]

## 0.27.2 - 2023-01-25
### Changed
- Minor internal updates.

## 0.27.1 - 2023-01-23
### Fixed
- Components: Fix usage of box-sizing across the elements [#28489]

## 0.27.0 - 2023-01-18
### Added
- Added Advanced Social plan to pricing table [#28258]

## 0.26.5 - 2023-01-11
### Changed
- Updated package dependencies.

## 0.26.4 - 2022-12-19
### Added
- Add Jetpack VaultPress Backup Logo [#27802]
- Add Jetpack VideoPress logo [#27807]

### Changed
- Update Backup, Anti-spam, and VideoPress logos [#27847]
- Updated package dependencies. [#27916]

## 0.26.3 - 2022-12-12
### Changed
- Updated package dependencies. [#27888]

## 0.26.2 - 2022-12-12
### Added
- RNA: Add props to ActionPopover related to link on action button [#27714]

## 0.26.1 - 2022-12-02
### Changed
- Updated package dependencies. [#27699]

## 0.26.0 - 2022-11-30
### Added
- RNA: Add ActionPopover component [#27656]

## 0.25.2 - 2022-11-28
### Changed
- Updated package dependencies. [#27576]

## 0.25.1 - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## 0.25.0 - 2022-11-17
### Added
- Added additional color studio colors to the ThemeProvider component for use in Jetpack Protect. [#26069]
- Added a new component for Admin Notices [#26736]

### Fixed
- Added support for falsey non-zero values for offPrice [#27456]
- RNA: Add aria-disabled property to Button when disabled [#27449]

## 0.24.5 - 2022-11-10
### Changed
- Updated package dependencies. [#27319]

## 0.24.4 - 2022-11-08
### Changed
- Updated package dependencies. [#27289]

## 0.24.3 - 2022-11-01
### Changed
- Updated package dependencies.

## 0.24.2 - 2022-10-25
### Changed
- Fix visual issues in the Product Price component in Jetpack plugin [#27032]

## 0.24.1 - 2022-10-19
### Changed
- RNA: move product labels next to `legend` text [#26877]
- Updated package dependencies. [#26883]

### Fixed
- Fixed the tooltips being cut of on PricingTable [#26666]

## 0.24.0 - 2022-10-17
### Changed
- Refactor IconTooltip with prop popoverAnchorStyle for alignment with Popover anchor. [#26851]

## 0.23.0 - 2022-10-13
### Changed
- Add shadowAnchor and forceShow for pure Popover displaying within parent wrapper. [#26790]
- Updated package dependencies. [#26791]

## 0.22.2 - 2022-10-11
### Changed
- Added types and adaptive coloring for the donut meter component [#26690]

### Fixed
- RNA: Fix styling issue on Button component due to Gutenberg component update [#26704]

## 0.22.1 - 2022-10-06
### Changed
- Do not open upgrade links from Jetpack Social in a new tab [#26649]
- Update ContextualUpgradeTrigger component styles [#26633]

## 0.22.0 - 2022-10-05
### Added
- Improve upon elements used within the PricingTable component [#26364]
- Introduce JetpackSearchLogo component [#26481]
- RNA: register jp-yellow-10 color in the ThemePrtovider [#26508]

### Changed
- Fix ProductPrice layout for long prices [#26595]
- IconTooltip: Use click instead of mouseover for summoning [#26457]
- Refactor props for structure consistency with JetpackLogo component. [#26510]
- Updated package dependencies. [#26568] [#26583]

### Fixed
- Components: fix the positio of TOS component of the PricingTable cmp [#26509]
- Fixed color and size per design for Indeterminate Progress Bar [#26458]
- RNA: Scope global CSS modification on IconTooltip component [#26584]

## 0.21.0 - 2022-09-27
### Added
- Added indeterminate progress bar [#26370]
- Add support for link variant and className to ContextualUpgradeTrigger component [#26115]
- JS Components: Add body-extra-small-bold variant to Text [#26295]

### Changed
- Changed design to latest design patterns. [#26253]
- DonutMeter: Expose DonutMeter to clients of the component library. [#26371]
- Modify components for usages in Upsell page [#26408]

### Fixed
- Fixed divider not appearing on small screens [#26443]

## 0.20.0 - 2022-09-20
### Added
- Introduce component IconTooltip [#26081]

### Changed
- JS Components: Use RNA button for ActionButton component [#23936]

### Fixed
- Fixed bug preventing Pricing Table from building properly. [#26214]
- JS Components: Add basic a11y support to donut meter. [#26129]

## 0.19.0 - 2022-09-08
### Added
- Components: apply Icon Button styles when icon and not-text properties are provided. [#25999]
- JS Components: add StatCard component. [#26037]
- JS Components: add title-medium-semi-bold variant to Text. [#26017]
- RecordMeterDonut: create RecordMeterDonut reusable component. [#25947]

### Changed
- JS Components: add options to numberFormat and format value as compact form on StatCard component. [#26065]

## 0.18.2 - 2022-08-31
### Changed
- Updated package dependencies. [#25856]

## 0.18.1 - 2022-08-25
### Added
- Components: Support forwardRef at Text [#25798]

### Changed
- Components: set background color for Button, secondary variant [#25810]
- Updated package dependencies. [#25814]

## 0.18.0 - 2022-08-23
### Added
- Add new PricingTable component [#25377]
- Components: add a couple of new black and gray colors [#25730]

### Changed
- Updated package dependencies. [#25338, #25339, #25339, #25762, #25764]

## 0.17.3 - 2022-08-09
### Changed
- JS Components: Convert AdminPage component to TypeScript [#25352]
- JS Components: Convert AdminSection and AdminSectionHero components to TypeScript [#25360]
- JS Components: Converted ThemeProvider component to TypeScript [#25353]
- JS Components: Convert utility functions to TypeScript [#25361]

## 0.17.2 - 2022-08-03
### Added
- JS Components: Add fullWidth prop to Button [#25357]
- JS Components: Add hidePriceFraction prop to ProductPrice [#25318]

### Changed
- JS Components: Converted Col and Container components to TypeScript [#25325]
- JS Components: Convert JetpackFooter component to TypeScript [#25295]
- JS Components: Convert ProductOffer component to TypeScript [#25294]

### Fixed
- JS Components: Fix price render on ProductPrice when price is 0 [#25318]

## 0.17.1 - 2022-07-29
### Changed
- JS Components: Converted AutomatticBylineLogo component to TypeScript
- JS Components: Converted DecorativeCard component to TypeScript
- JS Components: Converted icons to TypeScript
- JS Components: Convert Gridicon to TypeScript

## 0.17.0 - 2022-07-26
### Added
- Added missing color to ThemeProvider [#25147]

### Changed
- Converted PricingCard component to TypeScript [#24906]
- Updated package dependencies. [#25158]

## 0.16.8 - 2022-07-19
### Changed
- Updated package dependencies. [#24710]

### Fixed
- Gridicon: Change title to desc [#25081]

## 0.16.7 - 2022-07-12
### Changed
- JS Components: Converted ProductPrice component to TypeScript [#24931]
- Updated package dependencies. [#25048, #25055]

## 0.16.6 - 2022-07-07
### Removed
- JS Components: Removed unnecessary React imports in tests after using automatic runtime in jest config

## 0.16.5 - 2022-07-06
### Added
- Export Alert component [#24884]

### Changed
- Updated package dependencies. [#24923]

### Fixed
- AutomatticBylineLogo & JetpackLogo: Change title tag to desc [#24935]

## 0.16.4 - 2022-06-29
### Added
- Components: Introduce CUT component

## 0.16.3 - 2022-06-28
### Added
- Components: Add README docs for Layout related components [#24804]
- RecordMeterBar component: adds accessible content fallback table [#24748]

### Changed
- JS Components: Fix multiline visual issue in Alert component [#24788]
- Record meter: format the numbers for each entry. [#24811]

### Fixed
- Fix missing imports in `button` and `product-offer`. [#24792]

## 0.16.2 - 2022-06-21
### Changed
- Convert JetpackLogo component to TypeScript
- Convert JS Components SplitButton to TypeScript
- Updated package dependencies.

## 0.16.1 - 2022-06-14
### Changed
- Updated package dependencies. [#24722]

## 0.16.0 - 2022-06-08
### Added
- Add sortByCount prop to RecordMeterBar component [#24518]

### Changed
- JS Component: move Product offer placeholder above button [#24510]
- Reorder JS imports for `import/order` eslint rule. [#24601]
- Updated package dependencies. [#24596, #24597, #24598]

### Fixed
- Fixed lints in TS types for Text component [#24579]

## 0.15.1 - 2022-05-31
### Added
- Added an option to display a custom disclaimer below the product add button. [#24523]

## 0.15.0 - 2022-05-30
### Added
- added formatting prop to RecordMeterBar component legend
- JS Components: Add isCard prop to Dialog component
- JS Components: add isExternalLink button property

### Changed
- Added TS check to build process
- Converted QRCode component to TypeScript
- JS Components: fix ProductOffer icons size
- JS Components: remove deprecated external-link variant
- Layout: Support start/end props in Cols and use sass based structure
- Social: Updated the icon to the final design
- Updated package dependencies

### Removed
- JS Components: remove Dialog isCard property

### Fixed
- Fix styles defined by the ThemeProvider in the storybook stories

## 0.14.0 - 2022-05-24
### Added
- Icons: Added the Jetpack Social product icon [#24449]

## 0.13.0 - 2022-05-18
### Added
- Components: Add useBreakpointMach hook [#24263]
- Gridicon: added info-outline gridicon to the available subset of icons [#24328]
- JS Components: tweak and improve Dialog component [#24280]
- Replace CSS @media by using useBreakpointsMatch() hook in Dialog component [#24375]

### Changed
- Convert JS Components Button to TypeScript [#24267]
- JS Components: iterate over Dialog component [#24374]
- Moved SocialServiceIcon component from Jetpack Icons.js file to js-package/components. Updated it's ref in the Jetpack plugin directory [#23795]
- Protect: improve Dialog layout in medium viewport size [#24390]
- Updated package dependencies [#24361]

## 0.12.0 - 2022-05-10
### Changed
- Converted Text component to TypeScript [#24256]
- JS Components: re-write Alter component with TS [#24204]
- JS Components: typescriptify Dialog component [#24257]
- Updated package dependencies [#24276]

### Fixed
- JS Components: fix Warning when defining AdminPage header prop [#24236]

## 0.11.4 - 2022-05-04
### Added
- Add missing JavaScript dependencies. [#24096]
- JS Components: add getProductCheckoutUrl helper function [#24113]
- JS Components: Add Protect Icon [#24139]
- JS Components: add `weight` prop to Button component [#24219]

### Changed
- JS Components: Add className prop to Protect icon [#24142]
- JS Components: Introduce `header` prop to AdminPage component [#24232]
- Protect: update new version of icon [#24215]
- Remove use of `pnpx` in preparation for pnpm 7.0. [#24210]
- Updated package dependencies [#24198]

### Fixed
- JS Components: fix weird spinner issue [#24206]

## 0.11.3 - 2022-04-26
### Added
- Added RecordMeterBar component with stories and unit tests
- Expose and use IconsCard component
- JS Components: add `icon` property to ProductOffer component
- JS Components: Introduce Alert component. Add error to ProductOffer components
- JS Components: Update Alter level colors via ThemeProvider

### Changed
- JS Components: improve box-model composed by dialog and product-offer components
- Updated package dependencies
- Updated package dependencies.

### Fixed
- Components: Avoid reset global text components when usin Text

## 0.11.2 - 2022-04-19
### Added
- Added Gridicon component
- Added TypeScript support
- Protect: add ProductOffer component

### Changed
- Converted numberFormat to TypeScript
- JS Components: Add subTitle prop to ProductOffer component
- JS Components: Update loading state for Button
- RNA: Add buttonText property to the ProductOffer component

## 0.11.1 - 2022-04-12
### Added
- JS Components: Add Dialog component.
- JS Components: Add ProductDetailCard component.
- JS Components: Add ProductPrice component.

### Changed
- Updated package dependencies.

### Fixed
- Button: Fix export, external link target and padding.
- JS Components: fix className prop in Button component.
- RNA: fix ProductOffer button loading state issue.

## 0.11.0 - 2022-04-05
### Added
- Components: add Button component.
- JS Components: add spacing props to Text component.
- JS Components: add story doc to Text components.
- My Jetpack: improve Product and Interstitial components.

### Changed
- Updated package dependencies.

## 0.10.12 - 2022-03-29
### Added
- Jetpack components: Add ThemeProvider stories for typographies and colors
- JS Components: add H2, H3 and Title components

### Changed
- JS Components: Minor Product Icons story and doc improvements
- Moved in product icon components from My Jetpack
- Updated package dependencies.

## 0.10.11 - 2022-03-23
### Added
- Components: Add Text component
- Introduced SplitButton component

### Changed
- Updated package dependencies

## 0.10.10 - 2022-03-15
### Added
- My Jetpack: Add new values to ThemeProvider

### Changed
- Bump version
- Updated dependencies

## 0.10.9 - 2022-03-09
### Added
- RNA: Add ThemeProvider

## 0.10.8 - 2022-03-08
### Added
- Add optional link to the Module name in the JetpackFooter component
- Components: replace Spinner with the core one
- JS Components: Add QRPost component

### Changed
- Components: update attributes used within the Button component to match recent deprecations and changes.

## 0.10.7 - 2022-03-02
### Changed
- Updated package dependencies.

## 0.10.6 - 2022-02-22
### Added
- Components: Add showBackground prop

## 0.10.5 - 2022-02-09
### Changed
- Updated package dependencies

## 0.10.4 - 2022-02-02
### Added
- Re-organize stories of js-packages components by project and package name

### Changed
- RNA: Improve layout structure with Container and Col

## 0.10.3 - 2022-01-25
### Changed
- Do not style header elements from AdminSection component

## 0.10.2 - 2022-01-18
### Changed
- General: update required node version to v16.13.2

### Fixed
- fixed babel/preset-react dependency

## 0.10.1 - 2022-01-17

- Updated package dependencies.

## 0.10.0 - 2022-01-11
### Changed
- Move numberFormat component into components js package.
- Updated package dependencies.

### Removed
- Remove use of deprecated `~` in sass-loader imports.

## 0.9.1 - 2022-01-04
### Changed
- Updated package dependencies

### Fixed
- Fix styling conflict that occurs for ActionButton when Gutenberg plugin is used

## 0.9.0 - 2021-12-14
### Added
- Created Layout components.

## 0.8.0 - 2021-12-07
### Added
- Added JetpackAdminPage and JetpackAdminSection components

### Changed
- Updated package dependencies.

## 0.7.0 - 2021-11-30
### Changed
- Add a new DecorativeCard component to the components package.
- Colors: update Jetpack Primary color to match latest brand book.

## 0.6.3 - 2021-11-23
### Changed
- Import RNA styles from base styles package.
- Updated package dependencies

### Fixed
- Action button supports larger labels

## 0.6.2 - 2021-11-17
### Fixed
- Pricing Card: Fix case where price before and after match.

## 0.6.1 - 2021-11-16
### Changed
- Updated package dependencies

## 0.6.0 - 2021-11-09
### Added
- Add Spinner in RNA components.

## 0.5.0 - 2021-11-02
### Added
- Added docs and tests

### Changed
- Update PricingCard to accept children.

## 0.4.0 - 2021-10-26
### Added
- Add PricingCard in RNA components.
- New ActionButton component added

### Changed
- Updated package dependencies

### Removed
- Removing knobs from Storybook and using propTypes in components instead

## 0.3.2 - 2021-10-13
### Changed
- Updated package dependencies.

## 0.3.1 - 2021-09-28
### Added
- Set 'exports' in package.json.

### Changed
- Allow Node ^14.17.6 to be used in this project. This shouldn't change the behavior of the code itself.
- Updated package dependencies.

### Fixed
- Footer: provide number instead of string for JetpackLogo's height prop.

## 0.3.0 - 2021-08-31
### Added
- Added stories files for storybook
- Add the Spinner component.

### Changed
- Use Node 16.7.0 in tooling.

### Fixed
- Added accessibility label and fixed footer style per design.

## 0.2.1 - 2021-08-12
### Changed
- Updated package dependencies

### Fixed
- JetpackFooter: add default a8cLogoHref prop value

## 0.2.0 - 2021-07-27
### Added
- Added Jetpack Footer and `An Automattic Airline` SVG components.
- Init version 0.0.2.
- Moving the getRedirectUrl() function from Jetpack to the RNA Components package.

### Changed
- RNA: Changed Jetpack symbol in footer from font to SVG.

## 0.1.0 - 2021-06-29
### Added
- Add JetpackLogo component.

### Changed
- Update node version requirement to 14.16.1

[10.0.4]: https://github.com/Automattic/jetpack-components/compare/10.0.3...10.0.4
[10.0.3]: https://github.com/Automattic/jetpack-components/compare/10.0.2...10.0.3
[10.0.2]: https://github.com/Automattic/jetpack-components/compare/10.0.1...10.0.2
[10.0.1]: https://github.com/Automattic/jetpack-components/compare/10.0.0...10.0.1
[10.0.0]: https://github.com/Automattic/jetpack-components/compare/9.0.2...10.0.0
[9.0.2]: https://github.com/Automattic/jetpack-components/compare/9.0.1...9.0.2
[9.0.1]: https://github.com/Automattic/jetpack-components/compare/9.0.0...9.0.1
[9.0.0]: https://github.com/Automattic/jetpack-components/compare/8.0.3...9.0.0
[8.0.3]: https://github.com/Automattic/jetpack-components/compare/8.0.2...8.0.3
[8.0.2]: https://github.com/Automattic/jetpack-components/compare/8.0.1...8.0.2
[8.0.1]: https://github.com/Automattic/jetpack-components/compare/8.0.0...8.0.1
[8.0.0]: https://github.com/Automattic/jetpack-components/compare/7.1.0...8.0.0
[7.1.0]: https://github.com/Automattic/jetpack-components/compare/7.0.0...7.1.0
[7.0.0]: https://github.com/Automattic/jetpack-components/compare/6.3.0...7.0.0
[6.3.0]: https://github.com/Automattic/jetpack-components/compare/6.2.1...6.3.0
[6.2.1]: https://github.com/Automattic/jetpack-components/compare/6.2.0...6.2.1
[6.2.0]: https://github.com/Automattic/jetpack-components/compare/6.1.1...6.2.0
[6.1.1]: https://github.com/Automattic/jetpack-components/compare/6.1.0...6.1.1
[6.1.0]: https://github.com/Automattic/jetpack-components/compare/6.0.0...6.1.0
[6.0.0]: https://github.com/Automattic/jetpack-components/compare/5.0.1...6.0.0
[5.0.1]: https://github.com/Automattic/jetpack-components/compare/5.0.0...5.0.1
[5.0.0]: https://github.com/Automattic/jetpack-components/compare/4.0.4...5.0.0
[4.0.4]: https://github.com/Automattic/jetpack-components/compare/4.0.3...4.0.4
[4.0.3]: https://github.com/Automattic/jetpack-components/compare/4.0.2...4.0.3
[4.0.2]: https://github.com/Automattic/jetpack-components/compare/4.0.1...4.0.2
[4.0.1]: https://github.com/Automattic/jetpack-components/compare/4.0.0...4.0.1
[4.0.0]: https://github.com/Automattic/jetpack-components/compare/3.3.0...4.0.0
[3.3.0]: https://github.com/Automattic/jetpack-components/compare/3.2.0...3.3.0
[3.2.0]: https://github.com/Automattic/jetpack-components/compare/3.1.2...3.2.0
[3.1.2]: https://github.com/Automattic/jetpack-components/compare/3.1.1...3.1.2
[3.1.1]: https://github.com/Automattic/jetpack-components/compare/3.1.0...3.1.1
[3.1.0]: https://github.com/Automattic/jetpack-components/compare/3.0.3...3.1.0
[3.0.3]: https://github.com/Automattic/jetpack-components/compare/3.0.2...3.0.3
[3.0.2]: https://github.com/Automattic/jetpack-components/compare/3.0.1...3.0.2
[3.0.1]: https://github.com/Automattic/jetpack-components/compare/3.0.0...3.0.1
[3.0.0]: https://github.com/Automattic/jetpack-components/compare/2.3.0...3.0.0
[2.3.0]: https://github.com/Automattic/jetpack-components/compare/2.2.0...2.3.0
[2.2.0]: https://github.com/Automattic/jetpack-components/compare/2.1.1...2.2.0
[2.1.1]: https://github.com/Automattic/jetpack-components/compare/2.1.0...2.1.1
[2.1.0]: https://github.com/Automattic/jetpack-components/compare/2.0.1...2.1.0
[2.0.1]: https://github.com/Automattic/jetpack-components/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/Automattic/jetpack-components/compare/1.12.17...2.0.0
[1.12.17]: https://github.com/Automattic/jetpack-components/compare/1.12.16...1.12.17
[1.12.16]: https://github.com/Automattic/jetpack-components/compare/1.12.15...1.12.16
[1.12.15]: https://github.com/Automattic/jetpack-components/compare/1.12.14...1.12.15
[1.12.14]: https://github.com/Automattic/jetpack-components/compare/1.12.13...1.12.14
[1.12.13]: https://github.com/Automattic/jetpack-components/compare/1.12.12...1.12.13
[1.12.12]: https://github.com/Automattic/jetpack-components/compare/1.12.11...1.12.12
[1.12.11]: https://github.com/Automattic/jetpack-components/compare/1.12.10...1.12.11
[1.12.10]: https://github.com/Automattic/jetpack-components/compare/1.12.9...1.12.10
[1.12.9]: https://github.com/Automattic/jetpack-components/compare/1.12.8...1.12.9
[1.12.8]: https://github.com/Automattic/jetpack-components/compare/1.12.7...1.12.8
[1.12.7]: https://github.com/Automattic/jetpack-components/compare/1.12.6...1.12.7
[1.12.6]: https://github.com/Automattic/jetpack-components/compare/1.12.5...1.12.6
[1.12.5]: https://github.com/Automattic/jetpack-components/compare/1.12.4...1.12.5
[1.12.4]: https://github.com/Automattic/jetpack-components/compare/1.12.3...1.12.4
[1.12.3]: https://github.com/Automattic/jetpack-components/compare/1.12.2...1.12.3
[1.12.2]: https://github.com/Automattic/jetpack-components/compare/1.12.1...1.12.2
[1.12.1]: https://github.com/Automattic/jetpack-components/compare/1.12.0...1.12.1
[1.12.0]: https://github.com/Automattic/jetpack-components/compare/1.11.3...1.12.0
[1.11.3]: https://github.com/Automattic/jetpack-components/compare/1.11.2...1.11.3
[1.11.2]: https://github.com/Automattic/jetpack-components/compare/1.11.1...1.11.2
[1.11.1]: https://github.com/Automattic/jetpack-components/compare/1.11.0...1.11.1
[1.11.0]: https://github.com/Automattic/jetpack-components/compare/1.10.0...1.11.0
[1.10.0]: https://github.com/Automattic/jetpack-components/compare/1.9.0...1.10.0
[1.9.0]: https://github.com/Automattic/jetpack-components/compare/1.8.3...1.9.0
[1.8.3]: https://github.com/Automattic/jetpack-components/compare/1.8.2...1.8.3
[1.8.2]: https://github.com/Automattic/jetpack-components/compare/1.8.1...1.8.2
[1.8.1]: https://github.com/Automattic/jetpack-components/compare/1.8.0...1.8.1
[1.8.0]: https://github.com/Automattic/jetpack-components/compare/1.7.0...1.8.0
[1.7.0]: https://github.com/Automattic/jetpack-components/compare/1.6.1...1.7.0
[1.6.1]: https://github.com/Automattic/jetpack-components/compare/1.6.0...1.6.1
[1.6.0]: https://github.com/Automattic/jetpack-components/compare/1.5.0...1.6.0
[1.5.0]: https://github.com/Automattic/jetpack-components/compare/1.4.16...1.5.0
[1.4.16]: https://github.com/Automattic/jetpack-components/compare/1.4.15...1.4.16
[1.4.15]: https://github.com/Automattic/jetpack-components/compare/1.4.14...1.4.15
[1.4.14]: https://github.com/Automattic/jetpack-components/compare/1.4.13...1.4.14
[1.4.13]: https://github.com/Automattic/jetpack-components/compare/1.4.12...1.4.13
[1.4.12]: https://github.com/Automattic/jetpack-components/compare/1.4.11...1.4.12
[1.4.11]: https://github.com/Automattic/jetpack-components/compare/1.4.10...1.4.11
[1.4.10]: https://github.com/Automattic/jetpack-components/compare/1.4.9...1.4.10
[1.4.9]: https://github.com/Automattic/jetpack-components/compare/1.4.8...1.4.9
[1.4.8]: https://github.com/Automattic/jetpack-components/compare/1.4.7...1.4.8
[1.4.7]: https://github.com/Automattic/jetpack-components/compare/1.4.6...1.4.7
[1.4.6]: https://github.com/Automattic/jetpack-components/compare/1.4.5...1.4.6
[1.4.5]: https://github.com/Automattic/jetpack-components/compare/1.4.4...1.4.5
[1.4.4]: https://github.com/Automattic/jetpack-components/compare/1.4.3...1.4.4
[1.4.3]: https://github.com/Automattic/jetpack-components/compare/1.4.2...1.4.3
[1.4.2]: https://github.com/Automattic/jetpack-components/compare/1.4.1...1.4.2
[1.4.1]: https://github.com/Automattic/jetpack-components/compare/1.4.0...1.4.1
[1.4.0]: https://github.com/Automattic/jetpack-components/compare/1.3.13...1.4.0
[1.3.13]: https://github.com/Automattic/jetpack-components/compare/1.3.12...1.3.13
[1.3.12]: https://github.com/Automattic/jetpack-components/compare/1.3.11...1.3.12
[1.3.11]: https://github.com/Automattic/jetpack-components/compare/1.3.10...1.3.11
[1.3.10]: https://github.com/Automattic/jetpack-components/compare/1.3.9...1.3.10
[1.3.9]: https://github.com/Automattic/jetpack-components/compare/1.3.8...1.3.9
[1.3.8]: https://github.com/Automattic/jetpack-components/compare/1.3.7...1.3.8
[1.3.7]: https://github.com/Automattic/jetpack-components/compare/1.3.6...1.3.7
[1.3.6]: https://github.com/Automattic/jetpack-components/compare/1.3.5...1.3.6
[1.3.5]: https://github.com/Automattic/jetpack-components/compare/1.3.4...1.3.5
[1.3.4]: https://github.com/Automattic/jetpack-components/compare/1.3.3...1.3.4
[1.3.3]: https://github.com/Automattic/jetpack-components/compare/1.3.2...1.3.3
[1.3.2]: https://github.com/Automattic/jetpack-components/compare/1.3.1...1.3.2
[1.3.1]: https://github.com/Automattic/jetpack-components/compare/1.3.0...1.3.1
[1.3.0]: https://github.com/Automattic/jetpack-components/compare/1.2.2...1.3.0
[1.2.2]: https://github.com/Automattic/jetpack-components/compare/1.2.1...1.2.2
[1.2.1]: https://github.com/Automattic/jetpack-components/compare/1.2.0...1.2.1
[1.2.0]: https://github.com/Automattic/jetpack-components/compare/1.1.19...1.2.0
[1.1.19]: https://github.com/Automattic/jetpack-components/compare/1.1.18...1.1.19
[1.1.18]: https://github.com/Automattic/jetpack-components/compare/1.1.17...1.1.18
[1.1.17]: https://github.com/Automattic/jetpack-components/compare/1.1.16...1.1.17
[1.1.16]: https://github.com/Automattic/jetpack-components/compare/1.1.15...1.1.16
[1.1.15]: https://github.com/Automattic/jetpack-components/compare/1.1.14...1.1.15
[1.1.14]: https://github.com/Automattic/jetpack-components/compare/1.1.13...1.1.14
[1.1.13]: https://github.com/Automattic/jetpack-components/compare/1.1.12...1.1.13
[1.1.12]: https://github.com/Automattic/jetpack-components/compare/1.1.11...1.1.12
[1.1.11]: https://github.com/Automattic/jetpack-components/compare/1.1.10...1.1.11
[1.1.10]: https://github.com/Automattic/jetpack-components/compare/1.1.9...1.1.10
[1.1.9]: https://github.com/Automattic/jetpack-components/compare/1.1.8...1.1.9
[1.1.8]: https://github.com/Automattic/jetpack-components/compare/1.1.7...1.1.8
[1.1.7]: https://github.com/Automattic/jetpack-components/compare/1.1.6...1.1.7
[1.1.6]: https://github.com/Automattic/jetpack-components/compare/1.1.5...1.1.6
[1.1.5]: https://github.com/Automattic/jetpack-components/compare/1.1.4...1.1.5
[1.1.4]: https://github.com/Automattic/jetpack-components/compare/1.1.3...1.1.4
[1.1.3]: https://github.com/Automattic/jetpack-components/compare/1.1.2...1.1.3
[1.1.2]: https://github.com/Automattic/jetpack-components/compare/1.1.1...1.1.2
[1.1.1]: https://github.com/Automattic/jetpack-components/compare/1.1.0...1.1.1
[1.1.0]: https://github.com/Automattic/jetpack-components/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/Automattic/jetpack-components/compare/0.73.4...1.0.0
[0.73.4]: https://github.com/Automattic/jetpack-components/compare/0.73.3...0.73.4
[0.73.3]: https://github.com/Automattic/jetpack-components/compare/0.73.2...0.73.3
[0.73.2]: https://github.com/Automattic/jetpack-components/compare/0.73.1...0.73.2
[0.73.1]: https://github.com/Automattic/jetpack-components/compare/0.73.0...0.73.1
[0.73.0]: https://github.com/Automattic/jetpack-components/compare/0.72.6...0.73.0
[0.72.6]: https://github.com/Automattic/jetpack-components/compare/0.72.5...0.72.6
[0.72.5]: https://github.com/Automattic/jetpack-components/compare/0.72.4...0.72.5
[0.72.4]: https://github.com/Automattic/jetpack-components/compare/0.72.3...0.72.4
[0.72.3]: https://github.com/Automattic/jetpack-components/compare/0.72.2...0.72.3
[0.72.2]: https://github.com/Automattic/jetpack-components/compare/0.72.1...0.72.2
[0.72.1]: https://github.com/Automattic/jetpack-components/compare/0.72.0...0.72.1
[0.72.0]: https://github.com/Automattic/jetpack-components/compare/0.71.0...0.72.0
[0.71.0]: https://github.com/Automattic/jetpack-components/compare/0.70.1...0.71.0
[0.70.1]: https://github.com/Automattic/jetpack-components/compare/0.70.0...0.70.1
[0.70.0]: https://github.com/Automattic/jetpack-components/compare/0.69.1...0.70.0
[0.69.1]: https://github.com/Automattic/jetpack-components/compare/0.69.0...0.69.1
[0.69.0]: https://github.com/Automattic/jetpack-components/compare/0.68.2...0.69.0
[0.68.2]: https://github.com/Automattic/jetpack-components/compare/0.68.1...0.68.2
[0.68.1]: https://github.com/Automattic/jetpack-components/compare/0.68.0...0.68.1
[0.68.0]: https://github.com/Automattic/jetpack-components/compare/0.67.1...0.68.0
[0.67.1]: https://github.com/Automattic/jetpack-components/compare/0.67.0...0.67.1
[0.67.0]: https://github.com/Automattic/jetpack-components/compare/0.66.1...0.67.0
[0.66.1]: https://github.com/Automattic/jetpack-components/compare/0.66.0...0.66.1
[0.66.0]: https://github.com/Automattic/jetpack-components/compare/0.65.5...0.66.0
[0.65.5]: https://github.com/Automattic/jetpack-components/compare/0.65.4...0.65.5
[0.65.4]: https://github.com/Automattic/jetpack-components/compare/0.65.3...0.65.4
[0.65.3]: https://github.com/Automattic/jetpack-components/compare/0.65.2...0.65.3
[0.65.2]: https://github.com/Automattic/jetpack-components/compare/0.65.1...0.65.2
[0.65.1]: https://github.com/Automattic/jetpack-components/compare/0.65.0...0.65.1
[0.65.0]: https://github.com/Automattic/jetpack-components/compare/0.64.1...0.65.0
[0.64.1]: https://github.com/Automattic/jetpack-components/compare/0.64.0...0.64.1
[0.64.0]: https://github.com/Automattic/jetpack-components/compare/0.63.0...0.64.0
[0.63.0]: https://github.com/Automattic/jetpack-components/compare/0.62.0...0.63.0
[0.62.0]: https://github.com/Automattic/jetpack-components/compare/0.61.0...0.62.0
[0.61.0]: https://github.com/Automattic/jetpack-components/compare/0.60.0...0.61.0
[0.60.0]: https://github.com/Automattic/jetpack-components/compare/0.59.0...0.60.0
[0.59.0]: https://github.com/Automattic/jetpack-components/compare/0.58.1...0.59.0
[0.58.1]: https://github.com/Automattic/jetpack-components/compare/0.58.0...0.58.1
[0.58.0]: https://github.com/Automattic/jetpack-components/compare/0.57.0...0.58.0
[0.57.0]: https://github.com/Automattic/jetpack-components/compare/0.56.3...0.57.0
[0.56.3]: https://github.com/Automattic/jetpack-components/compare/0.56.2...0.56.3
[0.56.2]: https://github.com/Automattic/jetpack-components/compare/0.56.1...0.56.2
[0.56.1]: https://github.com/Automattic/jetpack-components/compare/0.56.0...0.56.1
[0.56.0]: https://github.com/Automattic/jetpack-components/compare/0.55.17...0.56.0
[0.55.17]: https://github.com/Automattic/jetpack-components/compare/0.55.16...0.55.17
[0.55.16]: https://github.com/Automattic/jetpack-components/compare/0.55.15...0.55.16
[0.55.15]: https://github.com/Automattic/jetpack-components/compare/0.55.14...0.55.15
[0.55.14]: https://github.com/Automattic/jetpack-components/compare/0.55.13...0.55.14
[0.55.13]: https://github.com/Automattic/jetpack-components/compare/0.55.12...0.55.13
[0.55.12]: https://github.com/Automattic/jetpack-components/compare/0.55.11...0.55.12
[0.55.11]: https://github.com/Automattic/jetpack-components/compare/0.55.10...0.55.11
[0.55.10]: https://github.com/Automattic/jetpack-components/compare/0.55.9...0.55.10
[0.55.9]: https://github.com/Automattic/jetpack-components/compare/0.55.8...0.55.9
[0.55.8]: https://github.com/Automattic/jetpack-components/compare/0.55.7...0.55.8
[0.55.7]: https://github.com/Automattic/jetpack-components/compare/0.55.6...0.55.7
[0.55.6]: https://github.com/Automattic/jetpack-components/compare/0.55.5...0.55.6
[0.55.5]: https://github.com/Automattic/jetpack-components/compare/0.55.4...0.55.5
[0.55.4]: https://github.com/Automattic/jetpack-components/compare/0.55.3...0.55.4
[0.55.3]: https://github.com/Automattic/jetpack-components/compare/0.55.2...0.55.3
[0.55.2]: https://github.com/Automattic/jetpack-components/compare/0.55.1...0.55.2
[0.55.1]: https://github.com/Automattic/jetpack-components/compare/0.55.0...0.55.1
[0.55.0]: https://github.com/Automattic/jetpack-components/compare/0.54.4...0.55.0
[0.54.4]: https://github.com/Automattic/jetpack-components/compare/0.54.3...0.54.4
[0.54.3]: https://github.com/Automattic/jetpack-components/compare/0.54.2...0.54.3
[0.54.2]: https://github.com/Automattic/jetpack-components/compare/0.54.1...0.54.2
[0.54.1]: https://github.com/Automattic/jetpack-components/compare/0.54.0...0.54.1
[0.54.0]: https://github.com/Automattic/jetpack-components/compare/0.53.10...0.54.0
[0.53.10]: https://github.com/Automattic/jetpack-components/compare/0.53.9...0.53.10
[0.53.9]: https://github.com/Automattic/jetpack-components/compare/0.53.8...0.53.9
[0.53.8]: https://github.com/Automattic/jetpack-components/compare/0.53.7...0.53.8
[0.53.7]: https://github.com/Automattic/jetpack-components/compare/0.53.6...0.53.7
[0.53.6]: https://github.com/Automattic/jetpack-components/compare/0.53.5...0.53.6
[0.53.5]: https://github.com/Automattic/jetpack-components/compare/0.53.4...0.53.5
[0.53.4]: https://github.com/Automattic/jetpack-components/compare/0.53.3...0.53.4
[0.53.3]: https://github.com/Automattic/jetpack-components/compare/0.53.2...0.53.3
[0.53.2]: https://github.com/Automattic/jetpack-components/compare/0.53.1...0.53.2
[0.53.1]: https://github.com/Automattic/jetpack-components/compare/0.53.0...0.53.1
[0.53.0]: https://github.com/Automattic/jetpack-components/compare/0.52.1...0.53.0
[0.52.1]: https://github.com/Automattic/jetpack-components/compare/0.52.0...0.52.1
[0.52.0]: https://github.com/Automattic/jetpack-components/compare/0.51.0...0.52.0
[0.51.0]: https://github.com/Automattic/jetpack-components/compare/0.50.5...0.51.0
[0.50.5]: https://github.com/Automattic/jetpack-components/compare/0.50.4...0.50.5
[0.50.4]: https://github.com/Automattic/jetpack-components/compare/0.50.3...0.50.4
[0.50.3]: https://github.com/Automattic/jetpack-components/compare/0.50.2...0.50.3
[0.50.2]: https://github.com/Automattic/jetpack-components/compare/0.50.1...0.50.2
[0.50.1]: https://github.com/Automattic/jetpack-components/compare/0.50.0...0.50.1
[0.50.0]: https://github.com/Automattic/jetpack-components/compare/0.49.2...0.50.0
[0.49.2]: https://github.com/Automattic/jetpack-components/compare/0.49.1...0.49.2
[0.49.1]: https://github.com/Automattic/jetpack-components/compare/0.49.0...0.49.1
[0.49.0]: https://github.com/Automattic/jetpack-components/compare/0.48.4...0.49.0
[0.48.4]: https://github.com/Automattic/jetpack-components/compare/0.48.3...0.48.4
[0.48.3]: https://github.com/Automattic/jetpack-components/compare/0.48.2...0.48.3
[0.48.2]: https://github.com/Automattic/jetpack-components/compare/0.48.1...0.48.2
[0.48.1]: https://github.com/Automattic/jetpack-components/compare/0.48.0...0.48.1
[0.48.0]: https://github.com/Automattic/jetpack-components/compare/0.47.0...0.48.0
[0.47.0]: https://github.com/Automattic/jetpack-components/compare/0.46.0...0.47.0
[0.46.0]: https://github.com/Automattic/jetpack-components/compare/0.45.10...0.46.0
[0.45.10]: https://github.com/Automattic/jetpack-components/compare/0.45.9...0.45.10
[0.45.9]: https://github.com/Automattic/jetpack-components/compare/0.45.8...0.45.9
[0.45.8]: https://github.com/Automattic/jetpack-components/compare/0.45.7...0.45.8
[0.45.7]: https://github.com/Automattic/jetpack-components/compare/0.45.6...0.45.7
[0.45.6]: https://github.com/Automattic/jetpack-components/compare/0.45.5...0.45.6
[0.45.5]: https://github.com/Automattic/jetpack-components/compare/0.45.4...0.45.5
[0.45.4]: https://github.com/Automattic/jetpack-components/compare/0.45.3...0.45.4
[0.45.3]: https://github.com/Automattic/jetpack-components/compare/0.45.2...0.45.3
[0.45.2]: https://github.com/Automattic/jetpack-components/compare/0.45.1...0.45.2
[0.45.1]: https://github.com/Automattic/jetpack-components/compare/0.45.0...0.45.1
[0.45.0]: https://github.com/Automattic/jetpack-components/compare/0.44.4...0.45.0
[0.44.4]: https://github.com/Automattic/jetpack-components/compare/0.44.3...0.44.4
[0.44.3]: https://github.com/Automattic/jetpack-components/compare/0.44.2...0.44.3
[0.44.2]: https://github.com/Automattic/jetpack-components/compare/0.44.1...0.44.2
[0.44.1]: https://github.com/Automattic/jetpack-components/compare/0.44.0...0.44.1
[0.44.0]: https://github.com/Automattic/jetpack-components/compare/0.43.4...0.44.0
[0.43.4]: https://github.com/Automattic/jetpack-components/compare/0.43.3...0.43.4
[0.43.3]: https://github.com/Automattic/jetpack-components/compare/0.43.2...0.43.3
[0.43.2]: https://github.com/Automattic/jetpack-components/compare/0.43.1...0.43.2
[0.43.1]: https://github.com/Automattic/jetpack-components/compare/0.43.0...0.43.1
[0.43.0]: https://github.com/Automattic/jetpack-components/compare/0.42.5...0.43.0
[0.42.5]: https://github.com/Automattic/jetpack-components/compare/0.42.4...0.42.5
[0.42.4]: https://github.com/Automattic/jetpack-components/compare/0.42.3...0.42.4
[0.42.3]: https://github.com/Automattic/jetpack-components/compare/0.42.2...0.42.3
[0.42.2]: https://github.com/Automattic/jetpack-components/compare/0.42.1...0.42.2
[0.42.1]: https://github.com/Automattic/jetpack-components/compare/0.42.0...0.42.1
[0.42.0]: https://github.com/Automattic/jetpack-components/compare/0.41.2...0.42.0
[0.41.2]: https://github.com/Automattic/jetpack-components/compare/0.41.1...0.41.2
[0.41.1]: https://github.com/Automattic/jetpack-components/compare/0.41.0...0.41.1
[0.41.0]: https://github.com/Automattic/jetpack-components/compare/0.40.4...0.41.0
[0.40.4]: https://github.com/Automattic/jetpack-components/compare/0.40.3...0.40.4
[0.40.3]: https://github.com/Automattic/jetpack-components/compare/0.40.2...0.40.3
[0.40.2]: https://github.com/Automattic/jetpack-components/compare/0.40.1...0.40.2
[0.40.1]: https://github.com/Automattic/jetpack-components/compare/0.40.0...0.40.1
[0.40.0]: https://github.com/Automattic/jetpack-components/compare/0.39.0...0.40.0
[0.39.0]: https://github.com/Automattic/jetpack-components/compare/0.38.1...0.39.0
