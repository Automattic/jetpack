const [ babelJest, babelOptions ] = require( 'jetpack-js-tools/jest/babel-jest-config-factory.js' )(
	require.resolve
);
const baseConfig = require( 'jetpack-js-tools/jest/config.base.js' );

module.exports = {
	...baseConfig,
	roots: [ '<rootDir>/_inc', '<rootDir>/routes', '<rootDir>/packages/init/src' ],
	setupFiles: [ ...baseConfig.setupFiles, '<rootDir>/jest-globals.js' ],
	transform: {
		...baseConfig.transform,
		'\\.m?[jt]sx?$': [
			babelJest,
			{
				...babelOptions,
				// The init module reads `import.meta.url`, which Jest's CommonJS runtime cannot parse.
				overrides: [
					{
						test: require.resolve( './packages/init/src/index.ts' ),
						plugins: [ require.resolve( './tests/babel-plugin-import-meta-url.cjs' ) ],
					},
				],
			},
		],
	},
	collectCoverageFrom: [
		'<rootDir>/_inc/**/*.{js,mjs,cjs,jsx,ts,tsx,mts,cts}',
		...baseConfig.collectCoverageFrom,
	],
};
