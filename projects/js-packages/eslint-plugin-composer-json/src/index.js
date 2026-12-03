import json from '@eslint/json';
import pkg from '../package.json' with { type: 'json' };
import noEmptyCollections from './rules/no-empty-collections.js';
import orderProperties from './rules/order-properties.js';
import prohibitProperties from './rules/prohibit-properties.js';
import requireProperties from './rules/require-properties.js';
import sortCollections from './rules/sort-collections.js';
import uniqueDependencies from './rules/unique-dependencies.js';

const rules = [
	noEmptyCollections,
	orderProperties,
	sortCollections,
	uniqueDependencies,
	...requireProperties,
	...prohibitProperties,
];

const plugin = {
	meta: {
		name: pkg.name,
		version: pkg.version,
		namespace: 'composer-json',
	},
	configs: {
		recommended: {
			files: [ '**/composer.json' ],
			name: 'composer-json/recommended',
			language: 'json/json',
			plugins: {
				json,
			},
			rules: Object.fromEntries(
				rules
					.filter( rule => rule.meta.docs.recommended )
					.map( rule => [ `composer-json/${ rule.meta.name }`, 'error' ] )
			),
		},
	},
	rules: Object.fromEntries( rules.map( rule => [ rule.meta.name, rule ] ) ),
};
Object.assign( plugin.configs.recommended.plugins, { 'composer-json': plugin } );

export default plugin;
