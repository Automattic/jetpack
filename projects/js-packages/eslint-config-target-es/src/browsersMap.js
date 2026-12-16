// Map from browserslist browser codes to MDN browser codes.
// Runtimes browserslist lacks, such as Deno and Bun, are passed via the `browsers` option of `getRules` instead.
// @see https://github.com/browserslist/browserslist#browsers
// @see https://github.com/mdn/browser-compat-data/blob/main/schemas/compat-data-schema.md#browser-identifiers
module.exports = {
	and_chr: 'chrome_android',
	and_ff: 'firefox_android',
	and_qq: null,
	android: 'webview_android',
	and_uc: null,
	baidu: null,
	bb: null,
	chrome: 'chrome',
	edge: 'edge',
	firefox: 'firefox',
	ie: 'ie',
	ie_mob: null,
	ios_saf: 'safari_ios',
	kaios: null,
	node: 'nodejs',
	opera: 'opera',
	op_mini: null,
	op_mob: 'opera_android',
	safari: 'safari',
	samsung: 'samsunginternet_android',
};
