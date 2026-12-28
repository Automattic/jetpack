/* exported __webpack_public_path__ */
/* global __webpack_public_path__ */

/**
 * Set Webpack's publicPath from the localized global so code loaded on demand
 * resolves against the package build dir. The `'auto'` fallback is unreliable
 * on WordPress.com Simple, where JS concatenation rewrites the script URL that
 * auto-detection reads, so nothing loaded on demand would be found.
 *
 * Imported first from index.tsx.
 * @see https://webpack.js.org/guides/public-path/#on-the-fly
 */
if ( typeof window === 'object' && window.jetpackFormsEditor?.assetsUrl ) {
	// @ts-expect-error: __webpack_public_path__ is set globally by webpack, ignore TS2304
	// eslint-disable-next-line no-global-assign
	__webpack_public_path__ = window.jetpackFormsEditor.assetsUrl;
}
