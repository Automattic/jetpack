/**
 * Webpack configuration for the Code block's front-end highlighter.
 *
 * Unlike the other script modules, it splits each language into its own chunk so a page loads only the languages it uses.
 */
const path = require( 'path' );
const jetpackWebpackConfig = require( '@automattic/jetpack-webpack-config/webpack' );

const { mode, devtool, output, optimization, resolve } = jetpackWebpackConfig;

/** @type {import('webpack').Configuration} */
module.exports = {
	mode,
	devtool,
	optimization,
	resolve,
	node: false,
	name: 'jetpack-mu-wpcom/code-highlight',
	entry: {
		'wpcom-blocks-code-highlight':
			'./src/features/wpcom-blocks/code/block-highlight/block-highlight.ts',
	},
	output: {
		...output,
		filename: '[name]/[name].js',
		chunkFilename: 'wpcom-blocks-code-highlight/chunks/[name].js?minify=false&ver=[contenthash]',
		path: path.resolve( __dirname, 'src/build-module' ),
		module: true,
		chunkFormat: 'module',
		chunkLoading: 'import',
		environment: { module: true, dynamicImport: true },
		library: { type: 'module' },
	},
	plugins: [
		...jetpackWebpackConfig.StandardPlugins( {
			I18nLoaderPlugin: false,
			I18nCheckPlugin: false,
		} ),
	],
	module: {
		strictExportPresence: true,
		rules: [
			jetpackWebpackConfig.TranspileRule( {
				exclude: /node_modules\//,
			} ),
			{
				test: /\.grammar(\.parser|\.terms)?$/,
				use: path.resolve( __dirname, 'lezer-loader.js' ),
			},
		],
	},
};
