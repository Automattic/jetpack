/* exported __webpack_public_path__ */
/* global __webpack_public_path__ */

/**
 * Set Webpack's publicPath, so that code loaded on demand is found when JS concatenation
 * on WordPress.com Simple serves this script from another URL.
 * @see https://webpack.js.org/guides/public-path/#on-the-fly
 */
if ( typeof window === 'object' && window.JetpackExternalMediaData?.assetsUrl ) {
	// eslint-disable-next-line no-global-assign
	__webpack_public_path__ = window.JetpackExternalMediaData.assetsUrl;
}
