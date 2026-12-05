import { docUrl } from '../utils.js';
import { parseCollmap, createCollectionSorter } from './sort-collections.js';

// The default ordering is derived from https://getcomposer.org/schema.json
const defaultOrder = [
	'name',
	'description',
	'license',
	'type',
	'abandoned',
	'version',
	'non-feature-branches',
	'keywords',
	'readme',
	'time',
	'authors',
	'homepage',
	'support',
	'funding',
	'source',
	'dist',
	'_comment',
	'require',
	'require-dev',
	'replace',
	'conflict',
	'provide',
	'suggest',
	'repositories',
	'minimum-stability',
	'prefer-stable',
	'autoload',
	'autoload-dev',
	'target-dir',
	'include-path',
	'bin',
	'archive',
	'php-ext',
	'config',
	'extra',
	'scripts',
	'scripts-descriptions',
	'scripts-aliases',
];

const name = 'order-properties';
const rule = {
	meta: {
		name,
		type: 'layout',
		fixable: 'code',
		docs: {
			description: 'enforce that package properties are declared in a consistent order.',
			recommended: true,
			url: docUrl( name ),
		},
		messages: {
			incorrectOrder: 'Top-level property `{{thisName}}` should come before `{{prevName}}`.',
		},
		languages: [ 'json/json' ],
		defaultOptions: [
			{
				order: defaultOrder,
			},
		],
		schema: [
			{
				additionalProperties: false,
				properties: {
					order: {
						items: {
							type: [ 'string' ],
						},
						type: [ 'array' ],
						uniqueItems: true,
						description:
							'Specifies the sorting order of top-level properties. Keys not listed are appended in lexicographical order.',
					},
				},
				type: 'object',
			},
		],
	},
	create( context ) {
		// Reuse the logic from sort-collections by processing the input as for a "root" property, then extract it.
		const collmap = parseCollmap( { root: context.options[ 0 ].order } );
		return createCollectionSorter( context, collmap.sub.root );
	},
};

export default rule;
