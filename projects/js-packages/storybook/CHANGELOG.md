# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 2.0.2 - 2026-12-11
### Changed
- Add a "Widget sizes" toolbar control that the Premium Analytics widget stories follow.
- Remove the admin color override now that the WordPress packages default to the modern admin color scheme (blueberry).
- Resolve the Premium Analytics SDK to its facade source so other plugins' widgets can have stories, and offer the widget sizes control on them.
- Scan the Premium Analytics routes for stories.
- Update package dependencies.

## 2.0.1 - 2026-10-15
### Added
- Add a Premium Analytics Average items per order widget story. [#49505]
- Add a Premium Analytics Bookings by device widget story. [#49701]
- Add premium-analytics internal packages stories [#49224]
- Premium Analytics: Add sales by UTM channel widget story. [#49721]
- Premium Analytics: Add sales by UTM source widget story. [#49723]
- Premium Analytics: Add visitors over time widget story. [#49731]

### Changed
- Add a Vite alias resolving `@jetpack-premium-analytics/*` internal package imports so Premium Analytics ui package stories build. [#49360]
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]
- Storybook Vite plugin: resolve bare `store` and `store/` imports for search dashboard stories. [#48624]
- Update dependencies. [#48112]
- Update package dependencies. [#48106] [#48126] [#48405] [#48696] [#49012] [#49218] [#49272] [#49273] [#49633] [#49663] [#49691] [#50097] [#50183] [#50212] [#50509] [#50510] [#50529] [#50745] [#51303] [#51701] [#51802] [#52106] [#52187] [#52297] [#53004]
- vitest addon: Disable isolation per FAQ. [#48326]

### Fixed
- Premium Analytics: Resolve Storybook internal package imports from source. [#50049]
- Resolve @wordpress/data and @wordpress/notices to a single copy, so stores register and select against the same registry regardless of how pnpm lays out peer instantiations. [#51303]
- Use the modern WordPress admin color scheme (blueberry) as the default admin theme color in stories. [#52849]

## 2.0.0 - 2026-04-13
### Added
- Add @wordpress/theme 0.6.0 design tokens for charts library Storybook previews. [#46846]

### Changed
- Change from `@storybook/test-runner` to `@storybook/addon-vitest`, which also requires switching from webpack to vite for building the storybook. [#47802]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update dependencies. [#47472]
- Update legacy Node calls. [#47770]
- Update package dependencies. [#46552] [#46647] [#46854] [#46905] [#47002] [#47043] [#47099] [#47101] [#47173] [#47285] [#47300] [#47309] [#47371] [#47496] [#47684] [#47693] [#47719] [#47799] [#47870] [#47890] [#47958]
- Update story path for publicize components. [#46516]

### Fixed
- Add missing `await` in vitest config, which may be causing intermittent CI errors. [#48029]
- Add NodePackageImporter to Vite SCSS config to support pkg: imports. [#47840]
- Fix storybook build failure caused by postcss-import not resolving package.json exports for @wordpress/theme/design-tokens.css. [#46973]

## 1.1.2 - 2026-01-12
### Changed
- Update package dependencies. [#45652] [#45737] [#45915] [#45958] [#46022] [#46143] [#46362] [#46363] [#46375] [#46456]

## 1.1.1 - 2025-10-13
### Changed
- Update package dependencies. [#44677] [#44701] [#45027] [#45097] [#45127] [#45128] [#45173] [#45200] [#45229] [#45298] [#45299] [#45334] [#45335]

## 1.1.0 - 2025-08-06
### Added
- Charts: Add custom ordering. [#44427]

### Changed
- Update package dependencies. [#43766] [#44020] [#44148] [#44151] [#44217] [#44218] [#44219] [#44356]

## 1.0.0 - 2025-06-03
### Added
- Add Scan package to storybook. [#42806]

### Changed
- Code: First pass of style coding standards. [#42734]
- Import built CSS for `@wordpress/*` packages instead of rebuilding from Sass sources. [#43670]
- Remove extensionAliases from webpack config after enabling TypeScript's `rewriteRelativeImportExtensions` option. [#42990]
- sass: `@use` rather than `@import` for `@wordpress/base-styles` where possible. [#43607]
- Update package dependencies. [#43071] [#43326] [#43349] [#43398] [#43400] [#43516] [#43578] [#43718] [#43734]

### Fixed
- Linting: Format SCSS imports consistently. [#43018]

## 0.6.1 - 2025-04-02
### Added
- Publicize Components: Add Storybook support [#42167]

### Changed
- Added .jsx extension alias support. [#41524]
- Update dependencies. [#41723]
- Update package dependencies. [#41819] [#41955] [#42163] [#42384] [#42509] [#42511] [#42762] [#42809]

## 0.6.0 - 2025-02-05
### Added
- Charts: adds Barchart functionality and storybook item [#40353]
- Storybook: Improve launch instructions [#41115]

### Changed
- Storybook: Change target to esnext [#41078]
- Updated package dependencies. [#40564] [#40693] [#40797] [#40841] [#41099] [#41286] [#41491]

## 0.5.1 - 2024-12-04
### Changed
- Updated package dependencies. [#39176] [#39302] [#39594] [#39669] [#39707] [#39910] [#39999] [#40060] [#40288] [#40363]

### Fixed
- Update Storybook FAQ reference. [#40199]

## 0.5.0 - 2024-08-29
### Added
- Add jetpack as project [#37216]
- add social logos [#38036]

### Changed
- Add webpack resolve.extensionAlias for tsc compat. [#35453]
- Don't minify in dev builds. [#35919]
- Try adding support for `@storybook/test-runner`. [#35919]
- Updated package dependencies.
- Use `jetpack:src` condition when building, so all deps don't have to be built first. [#35919]

### Removed
- Remove unused JS deps on `autoprefixer`, `postcss-custom-properties`. [#35695]

### Fixed
- Lossless image optimization for images (should improve performance with no visible changes). [#38750]

## 0.4.1 - 2024-02-07
### Added
- Add AI Client icon components [#32079]
- Added boost back to storybook [#34180]
- Storybook: register ./extensions folder of the Jetpack plugin project [#33771]

### Changed
- Boost: Updated storybook configuration to allow scss imports in boost stories. [#32690]
- Jetpack Boost: Remove Jetpack Boost stories while in the React refactor [#34103]
- Updated package dependencies.

### Fixed
- Storybook: remove Jetpack plugin from deps to fix builds in trunk [#33784]

## 0.4.0 - 2023-07-06
### Added
- Import root styles from js-packages to load root variables used by components [#30037]

### Changed
- Updated package dependencies.

### Fixed
- Update config to work around some bugs so `NODE_PATH` is no longer needed when running storybook. [#31607]

## 0.3.2 - 2023-04-07
### Added
- Include VideoPress block editor folder to the stories

### Changed
- Update to React 18.

## 0.3.1 - 2023-01-11
### Changed
- Updated package dependencies.

## 0.3.0 - 2022-11-01
### Added
- Added support for scanning the dashboard project from the Search package
- Add VideoPress package folder to projects
- VideoPress: Support selecting poster by frame

### Fixed
- StoryBook: fix unexistent package bug

## 0.2.0 - 2022-07-06
### Added
- Add 'Jetpack Dashboard' background color. [#22597]
- Added TypeScript support. [#23522]
- Add missing JavaScript dependencies. [#24096]
- Add missing JS peer dependencies. [#23456]
- Declare cross-project build dependencies to ensure that the storybook is rebuilt when those are changed. [#22718]
- Storybook: Add protect into storybook projects list. [#23780]
- Test that projects in `storybook/projects.js` are listed as extra build dependencies in composer.json. [#24188]
- Try using `storybook-addon-turbo-build` to speed up the build. [#22774]

### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]
- Storybook: Remove base-styles in favor of ThemeProvider [#23386]
- Update package.json metadata. [#23990]
- Updated package dependencies.

### Removed
- Disable generation of sourcemaps. [#22743]
- Remove unneeded dependencies. [#23391]

### Fixed
- Fix styles defined by the ThemeProvider in the storybook stories [#24527]

## 0.1.0 - 2022-02-01
### Added
- Added addons-essentials to the dependencies
- Added storybook package for generating component previews
- Add Gutenberg components tree to the storybook
- Add jetpack-connection package to Storybook config.
- Add support for base-style stories
- Add support for the IDC package stories.
- Storybook: Expose my-jetpack components

### Changed
- Allow Node ^14.17.6 to be used in this project. This shouldn't change the behavior of the code itself.
- General: update required node version to v16.13.2
- Publish to a mirror repo rather than the `gh-pages` branch.
- Tests: update PHPUnit polyfills dependency (yoast/phpunit-polyfills).
- Updated package dependencies.
- Update webpack version to match other monorepo packages
- Use Node 16.7.0 in tooling. This shouldn't change the behavior of the code itself.

### Removed
- removed knobs dependency
- Remove use of deprecated `~` in sass-loader imports.

### Fixed
- fixed babel/preset-react dependency
- GH only allows pages to be in `/` or `/docs`, so build to `/docs`.
