/// <reference types="node" />
import { readFileSync } from 'node:fs';
import lightningcssDsTokenFallbacks from '@wordpress/theme-build-tools/lightningcss-plugins/lightningcss-ds-token-fallbacks';
import { defineConfig, type UserConfig } from 'tsdown';
import { assertChartsScopeEmitted } from './tools/assert-charts-scope-emitted.ts';
import { assertNoDynamicRequire } from './tools/assert-no-dynamic-require.ts';
import { filterCssOutput } from './tools/filter-css-output.ts';
import { removeDataTestId } from './tools/remove-data-testid.ts';

const pkg = JSON.parse( readFileSync( new URL( './package.json', import.meta.url ), 'utf8' ) ) as {
	exports: Record< string, string | Record< string, string > >;
};

// JS/TS entries from package exports; skip non-JS paths like `./style.css`.
const entry = Object.values( pkg.exports )
	.map( $export => ( typeof $export === 'object' ? $export[ 'jetpack:src' ] : '' ) )
	.filter( ( path ): path is string => Boolean( path ) && /\.[cm]?[jt]sx?$/.test( path ) );

const shared: UserConfig = {
	entry,
	clean: true,
	outDir: 'dist',
	platform: 'browser',
	// Preserve the reference so 'browser' doesn't fold it to the dev branch.
	define: { 'process.env.NODE_ENV': 'process.env.NODE_ENV' },
	loader: {
		'.jpg': 'asset',
		'.gif': 'asset',
		'.svg': 'asset',
		'.png': 'asset',
	},
	deps: {
		alwaysBundle: [ /^fast-deep-equal/ ],
	},
	css: {
		fileName: 'index.css',
		splitting: false,
		modules: {
			generateScopedName: 'a8ccharts-[hash]-[local]',
		},
		lightningcss: {
			visitor: lightningcssDsTokenFallbacks,
		},
	},
};

export default defineConfig( [
	// One file per source module, so consumers only bundle the charts they import.
	{
		...shared,
		unbundle: true,
		sourcemap: true,
		dts: true,
		format: [ 'esm', 'cjs' ],
		// ESM `.js` + CJS `.cjs`, matching `exports`/`typesVersions`.
		fixedExtension: false,
		// Bundled deps live outside `root`, so `unbundle` would mirror their pnpm store path into dist.
		outputOptions( options ) {
			const entryFileNames = options.entryFileNames;
			options.entryFileNames = chunk => {
				const fileName =
					typeof entryFileNames === 'function' ? entryFileNames( chunk ) : ( entryFileNames ?? '' );
				const [ , vendored ] = chunk.name.split( /.*node_modules\// );
				return vendored ? fileName.replace( '[name]', `vendor/${ vendored }` ) : fileName;
			};
			return options;
		},
		plugins: [ removeDataTestId(), filterCssOutput( false ) ],
		onSuccess() {
			assertNoDynamicRequire( 'dist' );
		},
	},
	// `index.css` comes from a bundled build: unbundled, `@tsdown/css` merges it in a random order (rolldown/tsdown#1086).
	{
		...shared,
		format: 'esm',
		plugins: [ removeDataTestId(), filterCssOutput( true ) ],
		onSuccess() {
			assertChartsScopeEmitted( 'dist' );
		},
	},
] );
