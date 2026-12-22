import { makeBaseConfig, defineConfig } from 'jetpack-js-tools/eslintrc/base.mjs';

export default defineConfig(
	makeBaseConfig( import.meta.url, { envs: [ 'node' ] } ),
	{
		rules: {
			'no-console': 'off',
			'n/no-process-exit': 'off',
		},
	},
	{
		files: [ 'files/coverage-munger/composer.json' ],
		rules: {
			// No need for a name, this isn't published.
			'composer-json/require-properties': [ 'error', { name: false, authors: false } ],
		},
	}
);
