# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.5.4] - 2026-12-28
### Fixed
- Payments: Warn in the Stripe disconnect dialog that paid posts stay locked and explain how to unlock them. [#56510]

## [0.5.3] - 2026-12-21
### Changed
- Update dependencies. [#56335]

### Fixed
- Hide the transaction fee notice on WordPress.com staging sites. [#56426]

## [0.5.2] - 2026-12-16
### Changed
- Payments: Explain in the Add a newsletter tier dialog that saving makes the tier live to visitors right away. [#56224]
- Update package dependencies. [#55217]

### Fixed
- Payments: Explain on the Monetize page that only paid newsletter tiers unlock paid posts. [#56222]

## [0.5.1] - 2026-12-11
### Changed
- Stop adding an unused purchase token to the upgrade link. [#55947]

## [0.5.0] - 2026-12-07
### Changed
- Turn ads on from the Ads tab, offer Jetpack Pro in upgrade links, open the Payments tab from Newsletter's paid plan buttons, and polish copy, layout and dialogs based on testing feedback. [#55612]
- Turn on the Monetize page by default. [#55422]
- Update package dependencies. [#55619] [#55621]
- Use a 1120px column on every tab but Settings, turn ads on and off from the Ads tab, and tidy the Stripe, payment plan, ads and Overview layouts based on design feedback. [#55721]

### Fixed
- Ads: Keep the "logged-out visitors only" choice when ads are turned off and back on, on WordPress.com sites. [#55814]
- Ads: Show the unsafe-site and lapsed-plan notices on sites not hosted on WordPress.com Simple. [#55730]

## [0.4.0] - 2026-11-30
### Added
- Open Monetize from other Jetpack dashboards without a page load while the admin shell is on. [#55468]

### Changed
- Confirm finished actions with a notice, let Simple sites join WordAds from Settings, and return to the same tab after connecting. [#55319]
- Polish the Monetize dashboard: clearer headings and card names, retry buttons for failed loads, rounded annual prices, decoded subscriber names, and turning ads on no longer waits on WordPress.com. [#55415]

### Fixed
- Fix the Monetize page for WoA admins without a WordPress.com account, the Overview Ads card after switching ads, the PayPal path for owed earnings without a plan, the Stripe return notice, and a double save in the free tier dialog. [#55364]

## [0.3.0] - 2026-11-23
### Added
- Add and edit coupons in Payments. [#55102]
- Add the Ads tab, with ad eligibility, earnings and payouts. [#55105]
- List and delete coupons in Payments. [#55001]
- Paid subscribers: List paid subscribers, view their details, and cancel their payments. [#55155]
- Payments: Add and edit payment plans, including newsletter tiers. [#54996]
- Show the Ads settings on WordPress.com Simple sites, with their sidebar ad and an option to show ads only to logged-out visitors, and show there whether ads are on. [#55270]

### Changed
- Name the right plans on WordPress.com sites, record usage on Simple, and skip a plan check Simple cannot answer. [#55257]

### Fixed
- Payments: Warn when the connected Stripe account can't accept charges. [#54998]

## [0.2.0] - 2026-11-16
### Added
- Add a Settings tab with the Ads settings, behind the Monetize dashboard flag. [#54662]
- Add the Overview tab, with what the site has earned and the ways it can earn. [#54897]
- Add the Payments tab, with the Stripe connection, payment plans and the free newsletter tier. [#54932]
- Add the routes and client the dashboard uses to reach WordPress.com, and a prompt to connect a WordPress.com account. [#54684]
- Settings: Add a Payouts card for the PayPal address that ad earnings are paid to, and keep WordPress.com up to date with the Ads settings. [#54747]

### Changed
- Update package dependencies. [#54703]

## 0.1.0 - 2026-11-09
### Added
- Initial version. [#54433]

[0.5.4]: https://github.com/Automattic/jetpack-monetize/compare/v0.5.3...v0.5.4
[0.5.3]: https://github.com/Automattic/jetpack-monetize/compare/v0.5.2...v0.5.3
[0.5.2]: https://github.com/Automattic/jetpack-monetize/compare/v0.5.1...v0.5.2
[0.5.1]: https://github.com/Automattic/jetpack-monetize/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/Automattic/jetpack-monetize/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/Automattic/jetpack-monetize/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/Automattic/jetpack-monetize/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/Automattic/jetpack-monetize/compare/v0.1.0...v0.2.0
