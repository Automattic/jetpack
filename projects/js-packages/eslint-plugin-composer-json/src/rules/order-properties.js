import naturalCompare from 'natural-compare';
import { docUrl, getKey, getSourceKey } from '../utils.js';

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
		const { sourceCode } = context;
		const { order = defaultOrder } = context.options[ 0 ];
		const orderMap = Object.fromEntries( order.map( ( v, k ) => [ v, k ] ) );

		return {
			Document( node ) {
				let prev, prevName, prevIdx;

				for ( const cur of node.body.members ) {
					const curName = getKey( cur );
					const curIdx = orderMap[ curName ] ?? order.length;

					if (
						prev &&
						( curIdx < prevIdx ||
							( curIdx === prevIdx && naturalCompare( curName, prevName ) < 0 ) )
					) {
						context.report( {
							loc: cur.name.loc,
							messageId: 'incorrectOrder',
							data: {
								thisName: getSourceKey( cur, sourceCode ),
								prevName: getSourceKey( prev, sourceCode ),
							},
							fix: function* ( fixer ) {
								// Fix the whole file at once. This will probably cause lots of conflicts, but eslint should handle that ok.
								const sorted = Array.from( node.body.members, m => {
									const mname = getKey( m );
									const idx = orderMap[ mname ] ?? order.length;
									return { idx, name: mname, m };
								} ).sort( ( a, b ) => a.idx - b.idx || naturalCompare( a.name, b.name ) );

								for ( let i = 0, l = sorted.length; i < l; i++ ) {
									if ( node.body.members[ i ] !== sorted[ i ].m ) {
										yield fixer.replaceText(
											node.body.members[ i ],
											sourceCode.getText( sorted[ i ].m )
										);
									}
								}

								// Extend range of the fix to the whole file-node.
								yield fixer.insertTextBefore( node.body, '' );
								yield fixer.insertTextAfter( node.body, '' );
							},
						} );
					}

					prev = cur;
					prevName = curName;
					prevIdx = curIdx;
				}
			},
		};
	},
};

export default rule;
