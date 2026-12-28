# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 6.0.3 - 2026-12-28
### Changed
- Internal updates.

## 6.0.2 - 2026-12-21
### Changed
- Update package dependencies. [#56457]

## 6.0.1 - 2026-12-16
### Changed
- Update package dependencies. [#55217]

## 6.0.0 - 2026-12-10
### Changed
- Update babel/wp-polyfill-modules.json for WP 7.2, dropping 7.0. [#55960]

## 5.0.4 - 2026-12-04
### Changed
- Update package dependencies. [#55735] [#55736]

## 5.0.3 - 2026-12-02
### Changed
- Update package dependencies. [#55619]

## 5.0.2 - 2026-12-01
### Changed
- Update package dependencies. [#55595]

## 5.0.1 - 2026-11-23
### Fixed
- Use the compilation's `webpack` instance in internal plugins, rather than requiring our own copy. This reduces the risk of duplicate classes and such with pnpm-style peer dependencies. [#54066]

## 5.0.0 - 2026-11-16
### Changed
- Replace `TerserPlugin` and `CssMinimizerPlugin` with `MinimizerPlugin`, following corresponding changes to the upstream packages. [#54895]
- Update package dependencies. [#54703]

## 4.3.4 - 2026-11-04
### Changed
- Update package dependencies. [#54512]

## 4.3.3 - 2026-11-03
### Changed
- Update package dependencies. [#54391]

## 4.3.2 - 2026-11-02
### Changed
- Update package dependencies. [#53869]

## 4.3.1 - 2026-10-28
### Changed
- Update package dependencies. [#54118]

## 4.3.0 - 2026-10-26
### Changed
- Babel preset: Only add a dependency on `wp-polyfill` for polyfills that the supported WordPress releases include in it. This replaces the previously hardcoded default `autoWpPolyfill.exclude` list, which is now empty. [#53613]

## 4.2.6 - 2026-10-20
### Changed
- Update dependencies.

## 4.2.5 - 2026-10-19
### Changed
- Update dependencies.

## 4.2.4 - 2026-10-15
### Changed
- Update package dependencies. [#53004]

## 4.2.3 - 2026-10-14
### Changed
- Internal updates.

## 4.2.2 - 2026-10-12
### Changed
- Internal updates.

## 4.2.1 - 2026-10-05
### Changed
- Update package dependencies. [#52999]

## 4.2.0 - 2026-09-18
### Added
- DependencyExtractionPlugin: Add a `bundleWpUiDeps` option to bundle `@wordpress/theme` and `@wordpress/private-apis`. [#52207]

### Changed
- Update package dependencies. [#52187]

## 4.1.6 - 2026-09-15
### Changed
- Update dependencies.

## 4.1.5 - 2026-09-14
### Changed
- Update package dependencies. [#52162]

## 4.1.4 - 2026-09-04
### Changed
- Update package dependencies. [#51701] [#51853]

### Fixed
- Bundled WP packages: rewrite the text domain of `@wordpress/admin-ui` i18n calls too, so webpack builds that bundle it pass the i18n check. [#51701]

## 4.1.3 - 2026-09-01
### Changed
- Update package dependencies. [#51724] [#51727]

### Fixed
- Update @wordpress/dependency-extraction-webpack-plugin, which bundles @wordpress/kebab-case instead of externalizing it to a script handle WordPress does not register. [#51303]

## 4.1.2 - 2026-08-06
### Changed
- Update dependencies.

## 4.1.1 - 2026-07-31
### Changed
- Update dependencies.

## 4.1.0 - 2026-07-27
### Added
- Add `PnpmDeterministicChunkIds` plugin. [#50758]

### Changed
- Update package dependencies. [#50751]

## 4.0.1 - 2026-07-22
### Changed
- Update package dependencies. [#50683]

## 4.0.0 - 2026-07-20
### Changed
- Update package dependencies. [#50529]

### Removed
- Remove ForkTSCheckerPlugin and the fork-ts-checker-webpack-plugin dependency. Use tsgo or tsdown to build TypeScript packages instead. [#50526]

## 3.11.4 - 2026-07-15
### Changed
- Update package dependencies. [#50510]

## 3.11.3 - 2026-07-13
### Changed
- Internal updates.

## 3.11.2 - 2026-07-09
### Changed
- Update package dependencies. [#50236]

## 3.11.1 - 2026-07-06
### Changed
- Update package dependencies. [#50097] [#50183]

## 3.11.0 - 2026-06-26
### Added
- Add `/targets` entry point, which returns the configured browserslist targets, defaulting to `@wordpress/browserslist-config` rather than browserslist's own defaults. [#49977]

### Changed
- Update babel configurations in preparation for v8. The biggest visible change is that consumers should be sure to set `targets` at the top level of their config if not configuring `browserslist` already. [#49977]

## 3.10.1 - 2026-06-23
### Changed
- Update package dependencies. [#49831]

## 3.10.0 - 2026-06-22
### Added
- Add webpack cache setup function. [#49174]
- Externalize the `jetpack-shared-stores` package so the shared data stores resolve to a single bundle. [#49494]

### Changed
- Update package dependencies. [#49691] [#49732] [#49757]

## 3.9.4 - 2026-06-15
### Changed
- Update package dependencies. [#49631]

## 3.9.3 - 2026-06-09
### Changed
- Update package dependencies. [#49273]

## 3.9.2 - 2026-06-08
### Changed
- Update dependencies.

## 3.9.1 - 2026-06-03
### Changed
- Update dependencies.

## 3.9.0 - 2026-06-02
### Changed
- Remove use of `.npmrc` environment variable for setting condition names. The "jetpack:src" condition is now always added. [#49314]

## 3.8.7 - 2026-05-21
### Changed
- Update package dependencies. [#48405]

## 3.8.6 - 2026-05-19
### Changed
- Update package dependencies. [#48910]

## 3.8.5 - 2026-05-13
### Changed
- Remove the generateI18nVariants helper from replace-textdomain Babel config. [#48355]

## 3.8.4 - 2026-05-11
### Changed
- Build: Remove the @wordpress/admin-ui CSS bundle workaround from the default request map. [#48410]

## 3.8.3 - 2026-05-04
### Changed
- Internal: No longer require automattic/jetpack-changelogger as a per-project dev dependency. [#48225]

## 3.8.2 - 2026-04-20
### Changed
- Update package dependencies. [#48106]

## 3.8.1 - 2026-04-09
### Changed
- Update package dependencies. [#47890] [#47998]

## 3.8.0 - 2026-04-06
### Added
- Add `BundledWpPkgsTranspileRules` to centralize the hacks needed for non-extracted `@wordpress/*` packages. [#47840]

### Changed
- Update package dependencies. [#47941]

## 3.7.30 - 2026-03-30
### Changed
- Update dependencies.

## 3.7.29 - 2026-03-23
### Changed
- Update package dependencies. [#47684]

## 3.7.28 - 2026-03-16
### Changed
- Update dependencies. [#47472]

## 3.7.27 - 2026-03-09
### Changed
- Centralize admin-ui CSS bundling: add subpath to defaultRequestMap and mark CSS imports as sideEffects to prevent incorrect externalization and tree-shaking. [#47313]
- Switch to Native TypeScript compiler based on Go. [#47375]
- Update package dependencies. [#47497] [#47500]

## 3.7.26 - 2026-02-26
### Changed
- Update package dependencies. [#47300]

## 3.7.25 - 2026-02-18
### Changed
- Add WebP to default file extensions handled by `FileRule`. [#47085]
- Update package dependencies. [#47173]

## 3.7.24 - 2026-02-16
### Changed
- Update package dependencies. [#47130]

## 3.7.23 - 2026-02-12
### Changed
- Added WebP to default file extensions handled by FileRule. [#47082]
- Update package dependencies. [#47095] [#47099] [#47101]

## 3.7.22 - 2026-02-10
### Changed
- Update package dependencies. [#47002]

## 3.7.21 - 2026-02-02
### Changed
- Update package dependencies. [#46854]

## 3.7.20 - 2026-01-26
### Added
- Add HMR support by setting up dev server. [#46686]

## 3.7.19 - 2026-01-19
### Changed
- Remove unused `wp-theme-slug` fallback. It can be added back (everywhere in monorepo tooling) if we ever do have themes in the monorepo. [#46601]
- Use `beta-plugin-slug` as a fallback for plugin textdomains if `wp-plugin-slug` isn't set. [#46601]
- Update package dependencies. [#46647]

## 3.7.18 - 2026-01-07
### Changed
- Update package dependencies. [#46456]

## 3.7.17 - 2025-12-22
### Added
- Add local name for css module classes for development for easier debugging. [#46300]

## 3.7.16 - 2025-12-11
### Changed
- Update package dependencies. [#46246] [#46248]

### Fixed
- Pass correct targets to `@babel/helper-compilation-targets`. [#46248]

## 3.7.15 - 2025-12-08
### Changed
- Internal updates.

## 3.7.14 - 2025-12-01
### Changed
- Update package dependencies. [#46143]

## 3.7.13 - 2025-11-17
### Changed
- Update package dependencies. [#45915]

## 3.7.12 - 2025-10-28
### Changed
- Update package dependencies. [#45652]

## 3.7.11 - 2025-10-02
### Changed
- Update package dependencies. [#45334]

## 3.7.10 - 2025-09-22

Add `watchOptions` to shared config. [#45235]

## 3.7.9 - 2025-09-19
### Changed
- Update package dependencies. [#45240]

## 3.7.8 - 2025-09-19
### Changed
- Update package dependencies. [#45173] [#45229]

## 3.7.7 - 2025-09-08
### Changed
- Update package dependencies. [#45027] [#45097]

## 3.7.6 - 2025-08-13
### Changed
- Update package dependencies. [#44701]

## 3.7.5 - 2025-08-11
### Changed
- Update package dependencies. [#44677]

## 3.7.4 - 2025-08-01
### Changed
- Internal updates.

## 3.7.3 - 2025-07-21
### Changed
- Update package dependencies. [#44356]

## 3.7.2 - 2025-07-08
### Changed
- Update dependencies.

## 3.7.1 - 2025-07-03
### Changed
- Update package dependencies. [#44151]

## 3.7.0 - 2025-06-30
### Changed
- Default for babel preset `presetReact` option is now `{ runtime: 'automatic' }`. [#44128]

## 3.6.19 - 2025-06-23
### Changed
- Update package dependencies. [#44020]

## 3.6.18 - 2025-06-18
### Changed
- Internal updates.

## 3.6.17 - 2025-06-04
### Changed
- Update package dependencies. [#43766]

## 3.6.16 - 2025-06-03
### Changed
- Update package dependencies. [#43734]

## 3.6.15 - 2025-06-02
### Changed
- Update package dependencies. [#43625]

## 3.6.14 - 2025-05-26
### Changed
- Update package dependencies. [#43578]

## 3.6.13 - 2025-05-22
### Changed
- Update package dependencies. [#43556]

## 3.6.12 - 2025-05-05
### Changed
- Update package dependencies. [#43326] [#43349]

## 3.6.11 - 2025-04-14
### Changed
- Remove extensionAliases from webpack config after enabling TypeScript's `rewriteRelativeImportExtensions` option. [#42990]

## 3.6.10 - 2025-04-10
### Changed
- Update dependencies.

## 3.6.9 - 2025-04-01
### Changed
- Update package dependencies. [#42809]

## 3.6.8 - 2025-04-01
### Changed
- Update package dependencies. [#42762]

## 3.6.7 - 2025-03-18
### Changed
- Update package dependencies. [#42511]

## 3.6.6 - 2025-03-12
### Changed
- Update package dependencies. [#42384]

## 3.6.5 - 2025-03-03
### Changed
- Update package dependencies. [#42163]

## 3.6.4 - 2025-02-24
### Changed
- Update dependencies.

## 3.6.3 - 2025-02-17
### Changed
- Add .jsx extension alias support. [#41524]

## 3.6.2 - 2025-02-04
### Changed
- Update package dependencies. [#41491]

## 3.6.1 - 2025-01-31
### Changed
- Update package dependencies. [#41286]

## 3.6.0 - 2025-01-27
### Added
- Set `output.uniqueName` by default. Note this may change output for things setting `output.library.name`. [#41315]

## 3.5.7 - 2025-01-20
### Changed
- Updated package dependencies. [#41099]

## 3.5.6 - 2025-01-06
### Changed
- Updated package dependencies. [#40797] [#40809]

## 3.5.5 - 2024-12-16
### Changed
- Updated package dependencies. [#40564]

## 3.5.4 - 2024-12-04
### Changed
- Updated package dependencies. [#40363]

## 3.5.3 - 2024-11-25
### Changed
- Updated package dependencies. [#40288]

## 3.5.2 - 2024-11-14
### Changed
- Update dependencies.

## 3.5.1 - 2024-11-11
### Changed
- Updated package dependencies. [#39999] [#40060]

## 3.5.0 - 2024-10-14
### Added
- Babel preset: Add default for base `targets` option, replacing default `.presetEnv.targets`. [#39629]
- Babel preset: Add `autoWpPolyfill` option. [#39629]

### Fixed
- Babel preset: Fix `pluginPreserveI18n` option. [#39629]
- Update documentation for `DependencyExtractionPlugin` after #38877 and #38430. [#39629]

## 3.4.4 - 2024-10-10
### Changed
- Updated package dependencies.

## 3.4.3 - 2024-10-07
### Changed
- Updated package dependencies. [#39594]

## 3.4.2 - 2024-09-26
### Changed
- Updated package dependencies. [#39534]

## 3.4.1 - 2024-09-10
### Changed
- Updated package dependencies. [#39302]

## 3.4.0 - 2024-09-05
### Changed
- Updated connection js to load its bundle via connection package [#38877]
- Updated package dependencies. [#39176]

## 3.3.3 - 2024-08-29
### Changed
- Updated package dependencies. [#39111]

## 3.3.2 - 2024-08-21
### Changed
- Internal updates.

## 3.3.1 - 2024-08-15
### Changed
- Updated package dependencies. [#38662]

## 3.3.0 - 2024-08-08
### Added
- Added jetpack-initial-state package to consolidate the logic for Initial state [#38430]

## 3.2.11 - 2024-07-24
### Added
- Pass default Babel options to I18nCheckWebpackPlugin if none are supplied, as we already do for TranspileRule. [#38482]

## 3.2.10 - 2024-07-03
### Changed
- Updated package dependencies. [#38132]

## 3.2.9 - 2024-06-13
### Changed
- Updated package dependencies. [#37822]

## 3.2.8 - 2024-06-12
### Changed
- Updated package dependencies. [#37796]

## 3.2.7 - 2024-06-05
### Changed
- Updated package dependencies. [#37669]

## 3.2.6 - 2024-05-16
### Changed
- Updated package dependencies. [#37379]

## 3.2.5 - 2024-05-06
### Changed
- Updated package dependencies. [#37147]

## 3.2.4 - 2024-04-08
### Changed
- Updated package dependencies. [#36760]

## 3.2.3 - 2024-03-27
### Changed
- Updated package dependencies. [#36585]

## 3.2.2 - 2024-03-12
### Changed
- Updated package dependencies. [#36325]

## 3.2.1 - 2024-03-04
### Changed
- Updated package dependencies.

## 3.2.0 - 2024-02-19
### Added
- Add an option to include `fork-ts-checker-webpack-plugin`. As this requires `typescript` as a peer dep, it needs to be explicitly enabled. [#35476]
- Add `resolve.extensionAlias` with entries for tsc compatibility. [#35453]

### Changed
- Sort plugins in documentation and code. [#35476]

## 3.1.2 - 2024-02-13
### Changed
- Updated package dependencies. [#35608]

## 3.1.1 - 2024-02-05
### Changed
- Updated package dependencies. [#35384]

## 3.1.0 - 2024-01-25
### Added
- Automatically determine text domain for `I18nLoaderPlugin` as is done for `I18nCheckPlugin`. [#35231]

## 3.0.5 - 2024-01-04
### Changed
- Updated package dependencies. [#34815]

## 3.0.4 - 2023-12-06
### Changed
- Updated package dependencies. [#34416]

## 3.0.3 - 2023-12-03
### Changed
- Updated package dependencies. [#34411]

## 3.0.2 - 2023-11-20

## 3.0.1 - 2023-11-14
### Changed
- Updated package dependencies. [#34093]

## 3.0.0 - 2023-11-03
### Changed
- Default devtool in development mode is now 'source-map'. This is technically a breaking change, as now `.map` files will be generated in development mode. [#33924]

## 2.0.4 - 2023-10-19
### Changed
- Updated package dependencies. [#33687]

## 2.0.3 - 2023-10-17
### Changed
- Updated package dependencies. [#33646]

## 2.0.2 - 2023-10-16
### Changed
- Updated package dependencies. [#33429, #33600]

## 2.0.1 - 2023-10-10
### Changed
- Updated package dependencies. [#33428]

## 2.0.0 - 2023-10-03
### Added
- Document PnpmDeterministicModuleIdsPlugin that was added way back in 1.2.0. [#33392]

### Changed
- Disable `optimization.mangleExports` in production mode in favor of the `I18nSafeMangleExportsPlugin` from `@automattic/i18n-check-webpack-plugin`. This is technically a breaking change, as if someone had been disabling `mangleExports` for other reasons this will effectively re-enable it. [#33392]

## 1.6.0 - 2023-09-13
### Changed
- Updated package dependencies. [#33001]

### Removed
- Remove deprecated `@babel/plugin-proposal-class-properties`; `@babel/plugin-transform-class-properties` is already in `@babel/preset-env`. [#33001]

## 1.5.9 - 2023-09-04
### Changed
- Updated package dependencies. [#32803] [#32804]

## 1.5.8 - 2023-08-09
### Changed
- Updated package dependencies. [#32166]

## 1.5.7 - 2023-07-18
### Changed
- Updated package dependencies. [#31922]

## 1.5.6 - 2023-07-17
### Changed
- Updated package dependencies. [#31872]

## 1.5.5 - 2023-07-11
### Changed
- Updated package dependencies. [#31785]

## 1.5.4 - 2023-07-05
### Changed
- Updated package dependencies. [#31659]

## 1.5.3 - 2023-06-26
### Changed
- Updated package dependencies. [#31524]

## 1.5.2 - 2023-06-21
### Changed
- Updated package dependencies. [#31468]

## 1.5.1 - 2023-06-06
### Changed
- Updated package dependencies. [#31129]

## 1.5.0 - 2023-05-02
### Added
- Webpack's `.resolve.conditionNames` may now be set from `.npmrc` or the corresponding environment variable. [#30313]

### Changed
- Updated package dependencies.

## 1.4.5 - 2023-04-25
### Changed
- Updated package dependencies. [#30246]

## 1.4.4 - 2023-04-17
### Changed
- Updated package dependencies. [#30019]

## 1.4.3 - 2023-04-04
### Changed
- Updated package dependencies. [#29854]

## 1.4.2 - 2023-03-29
### Changed
- Minor internal updates.

## 1.4.1 - 2023-03-28
### Changed
- Minor internal updates.

## 1.4.0 - 2023-03-27
### Added
- Adds compatibility with @svgr/webpack library for loading svg files as react components [#29544]

## 1.3.27 - 2023-03-23
### Changed
- Updated package dependencies.

## 1.3.26 - 2023-03-20
### Changed
- Updated package dependencies. [#29471]

## 1.3.25 - 2023-03-08
### Changed
- Updated package dependencies. [#29216]

## 1.3.24 - 2023-02-15
### Changed
- Update to React 18. [#28710]

## 1.3.23 - 2023-02-06
### Changed
- Updated package dependencies.

## 1.3.22 - 2023-01-25
### Changed
- Minor internal updates.

## 1.3.21 - 2023-01-23
### Changed
- Replace `duplicate-package-checker-webpack-plugin` with `@cerner/duplicate-package-checker-webpack-plugin`. [#28518]

## 1.3.20 - 2023-01-11
### Changed
- Updated package dependencies.

## 1.3.19 - 2022-12-02
### Changed
- Updated package dependencies. [#27697]

## 1.3.18 - 2022-11-22
### Changed
- Updated package dependencies. [#27043]

## 1.3.17 - 2022-11-10
### Changed
- Updated package dependencies. [#27319]

## 1.3.16 - 2022-11-08
### Changed
- Updated package dependencies. [#27289]

## 1.3.15 - 2022-11-01
### Changed
- Updated package dependencies.

## 1.3.14 - 2022-10-13
### Changed
- Updated package dependencies. [#26791]

## 1.3.13 - 2022-10-05
### Changed
- Updated package dependencies. [#26568]

## 1.3.12 - 2022-09-13
### Changed
- Updated package dependencies. [#26072]

## 1.3.11 - 2022-09-08
### Changed
- Updated package dependencies.

## 1.3.10 - 2022-08-25
### Changed
- Updated package dependencies. [#25814]

## 1.3.9 - 2022-08-23
### Changed
- Updated package dependencies. [#25338, #25339, #25762]

## 1.3.8 - 2022-07-26
### Changed
- Updated package dependencies. [#25158]

## 1.3.7 - 2022-07-12
### Changed
- Updated package dependencies.

## 1.3.6 - 2022-07-06
### Changed
- Updated package dependencies. [#24923]

## 1.3.5 - 2022-06-28
### Removed
- Remove unused testing infrastructure.

## 1.3.4 - 2022-06-21
### Changed
- Updated package dependencies.

## 1.3.3 - 2022-06-14
### Changed
- Updated package dependencies. [#24724]

## 1.3.2 - 2022-06-08
### Changed
- Reorder JS imports for `import/order` eslint rule. [#24601]

## 1.3.1 - 2022-05-30
### Changed
- Updated package dependencies

## 1.3.0 - 2022-05-18
### Changed
- Updated package dependencies [#24372]
- Update PnpmDeterministicModuleIdsPlugin for Webpack 5.67.0. [#24372]

## 1.2.0 - 2022-05-10
### Changed
- Updated package dependencies [#24296]

### Fixed
- Add a plugin to make module IDs more deterministic with pnpm. [#24302]

## 1.1.10 - 2022-05-04
### Added
- Add missing JavaScript dependencies. [#24096]

### Changed
- Remove use of `pnpx` in preparation for pnpm 7.0. [#24210]
- Updated package dependencies [#24208]
- Use the local copy of `@babel/runtime` rather than any that might be installed in the project. [#24096]

## 1.1.9 - 2022-04-26
### Changed
- Update package.json metadata.

## 1.1.8 - 2022-04-12
### Changed
- Updated package dependencies.

## 1.1.7 - 2022-04-05
### Changed
- Updated package dependencies

## 1.1.6 - 2022-03-29
### Changed
- Updated package dependencies.

## 1.1.5 - 2022-03-23
### Changed
- Updated package dependencies.

## 1.1.4 - 2022-03-02
### Changed
- Updated package dependencies

## 1.1.3 - 2022-02-16
### Changed
- Updated package dependencies.

## 1.1.2 - 2022-02-09
### Changed
- Updated package dependencies

## 1.1.1 - 2022-01-27
### Changed
- Updated package dependencies.

## 1.1.0 - 2022-01-25
### Added
- Add missing dev dependency on `nyc` for code coverage.

### Changed
- Updated package dependencies. Major version bump for i18n-loader-webpack-plugin.

## 1.0.2 - 2022-01-18
### Changed
- General: update required node version to v16.13.2
- Updated package dependencies.

## 1.0.1 - 2022-01-04
### Changed
- Updated package dependencies

## 1.0.0 - 2021-12-22
### Added
- Add `@automattic/i18n-loader-webpack-plugin`. This may break some builds.
- Set i18n-check-webpack-plugin's `expectDomain` based on composer.json.

### Changed
- Updated package dependencies.

## 0.5.0 - 2021-12-14
### Added
- Added `@automattic/babel-plugin-replace-textdomain` as an option for the Babel preset.
- Include `@automattic/i18n-check-webpack-plugin` in default configuration in production mode.

### Changed
- Use Webpack's provided `validateSchema` instead of requiring `schema-utils` ourself.

## 0.4.0 - 2021-11-30
### Changed
- Change default output filenames: remove `.min`, move hashes to chunk query strings, and add `minify=false` to chunk query strings.

## 0.3.0 - 2021-11-22
### Added
- Added a `CssRule` in place of making everyone construct their own from a bunch of loaders.

### Removed
- Removed the `CssCacheLoader` loader (turns out `cache-loader` is deprecated), and moved the other CSS loaders to sub-properties of `CssRule`.

## 0.2.0 - 2021-11-16
### Added
- Forked calypso-build's mini-css-with-rtl plugin and cleaned it up.

### Changed
- Updated package dependencies
- Use `@automattic/babel-plugin-preserve-i18n` now that it has been split from calypso-build.

### Fixed
- Fix browserslist defaulting to `@wordpress/browserslist-config`.
- Reconfigure terser to preserve "translators" comments, and upgrade css-minimizer.

## 0.1.0 - 2021-11-09
### Added
- Initial release.

### Changed
- Updated package dependencies.
