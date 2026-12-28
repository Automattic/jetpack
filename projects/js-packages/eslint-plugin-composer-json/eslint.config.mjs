import eslintPlugin from 'eslint-plugin-eslint-plugin';
import { makeBaseConfig, defineConfig, javascriptFiles } from 'jetpack-js-tools/eslintrc/base.mjs';

export default defineConfig( makeBaseConfig( import.meta.url, { envs: [ 'node' ] } ), {
	files: javascriptFiles,
	extends: [ eslintPlugin.configs.recommended ],
	rules: {
		'eslint-plugin/require-meta-docs-description': 'error',
		'eslint-plugin/require-meta-docs-url': 'error',
		'eslint-plugin/require-meta-schema': 'error',
	},
} );
