import naturalCompare from 'natural-compare';
import { docUrl, getKey, getSourceKey } from '../utils.js';

// @see https://github.com/composer/composer/blob/c4899ab08f9e05c3a2d99843221704fcc71739b2/src/Composer/Repository/PlatformRepository.php#L39
const platformPackageRegex =
	/^(?:php(?:-64bit|-ipv6|-zts|-debug)?|hhvm|(?:ext|lib)-[a-z0-9]+(?:[_.-][a-z0-9]+)*|composer(?:-(?:plugin|runtime)-api)?)$/i;

/**
 * Composer's `sort-packages` option treats certain things specially.
 *
 * @see https://github.com/composer/composer/blob/c4899ab08f9e05c3a2d99843221704fcc71739b2/src/Composer/Json/JsonManipulator.php#L138-L157
 * @param {string} name - Package name.
 * @return {string} Prefixed name.
 */
function prefixPackageName( name ) {
	if ( ! name.match( platformPackageRegex ) ) {
		// Special handling of config patterns, arrange for any trailing `*` to be last.
		name = name.replace( /\*$/, '�' );
		return '5-' + name;
	}
	if ( name.startsWith( 'php' ) ) {
		return '0-' + name;
	}
	if ( name.startsWith( 'hhvm' ) ) {
		return '1-' + name;
	}
	if ( name.startsWith( 'ext' ) ) {
		return '2-' + name;
	}
	if ( name.startsWith( 'lib' ) ) {
		return '3-' + name;
	}
	if ( name.match( /^\D/ ) ) {
		return '4-' + name;
	}
	/* c8 ignore next -- Should never get here. */
	return name;
}

const sorters = {
	natural: naturalCompare,
	lexicographic: ( a, b ) => ( String( a ) < String( b ) ? -1 : String( a ) > String( b ) ? 1 : 0 ), // eslint-disable-line no-nested-ternary -- More idiomatic this way.
	packages: ( a, b ) => {
		return naturalCompare( prefixPackageName( a ), prefixPackageName( b ) );
	},
	none: () => 0,
};

export const defaultOptions = {
	archive: [ 'name', 'exclude' ],
	autoload: [ 'psr-4', 'psr-0', 'classmap', 'exclude-from-classmap', 'files' ],
	'autoload.psr-4': 'natural',
	'autoload.psr-0': 'natural',
	'autoload.exclude-from-classmap': 'natural',
	'autoload-dev': [ 'psr-4', 'psr-0', 'classmap', 'exclude-from-classmap', 'files' ],
	'autoload-dev.psr-4': 'natural',
	'autoload-dev.psr-0': 'natural',
	'autoload-dev.exclude-from-classmap': 'natural',
	bin: 'natural',
	config: 'natural',
	'config.allow-plugins': 'packages',
	'config.platform': 'packages',
	'config.policy': 'natural',
	'config.policy.[]': 'natural',
	'config.policy.[].[]': 'natural',
	'config.policy.[].ignore': 'packages',
	'config.policy.[].ignore.[]': [ 'constraint', 'on-audit', 'reason' ],
	'config.policy.[].sources.[]': [ 'type', 'url' ],
	'config.preferred-install': 'packages',
	conflict: 'packages',
	extra: 'natural',
	provide: 'packages',
	replace: 'packages',
	'repositories.[]': [ 'name', 'type', 'url', 'canonical', 'only', 'exclude', 'options' ],
	require: 'packages',
	'require-dev': 'packages',
	scripts: [
		// See https://getcomposer.org/doc/articles/scripts.md
		'pre-install-cmd',
		'post-install-cmd',
		'pre-update-cmd',
		'post-update-cmd',
		'pre-status-cmd',
		'post-status-cmd',
		'pre-archive-cmd',
		'post-archive-cmd',
		'pre-autoload-dump',
		'post-autoload-dump',
		'post-root-package-install',
		'post-create-project-cmd',
		'pre-operations-exec',
		'pre-package-install',
		'post-package-install',
		'pre-package-update',
		'post-package-update',
		'pre-package-uninstall',
		'post-package-uninstall',
		'init',
		'command',
		'pre-file-download',
		'post-file-download',
		'pre-command-run',
		'pre-pool-create',
	],
	'scripts-descriptions': 'natural',
	'scripts-aliases': 'natural',
	suggest: 'packages',
};

const name = 'sort-collections';
const rule = {
	meta: {
		name,
		type: 'layout',
		fixable: 'code',
		docs: {
			description: 'require that various collections are sorted.',
			recommended: true,
			url: docUrl( name ),
		},
		messages: {
			incorrectOrder: 'Item `{{thisName}}` should come before `{{prevName}}`.',
		},
		languages: [ 'json/json' ],
		defaultOptions: [ defaultOptions ],
		schema: [
			{
				description: 'Collections to sort.',
				additionalProperties: false,
				patternProperties: {
					'^[^.]+(?:\\.[^.]+)*$': {
						description:
							'Set the sorting for a collection at a (dot-separated) path within the file.',
						anyOf: [
							{
								description:
									"Method for comparing strings: `natural` uses a natural sorting algorithm; `lexicographic` uses Unicode codepoint ordering; `packages` uses the algorithm Composer's `sort-packages` configuration uses; and `none` disables sorting.",
								enum: Object.keys( sorters ),
							},
							{
								description:
									'Explicit ordering of items in the collection. Any unlisted strings will be sorted after by the `natural` method.',
								items: {
									type: 'string',
								},
								type: 'array',
								uniqueItems: true,
							},
							{
								description:
									'Supply both an explicit ordering of items and a fallback sorting method.',
								properties: {
									order: {
										description: 'Explicit ordering of items in the collection.',
										items: {
											type: 'string',
										},
										type: 'array',
										uniqueItems: true,
									},
									sort: {
										description: 'Method for comparing unlisted strings',
										enum: Object.keys( sorters ),
									},
								},
								required: [ 'order', 'sort' ],
								type: 'object',
							},
						],
					},
				},
				type: 'object',
			},
		],
	},
	create( context ) {
		const collmap = parseCollmap( context.options[ 0 ] );
		return createCollectionSorter( context, collmap );
	},
};

/**
 * Parse the options to a collmap object.
 *
 * @param {object} options - Options object. See schema.
 * @return {object} - Collmap object.
 */
export function parseCollmap( options ) {
	const collmap = { sub: {}, compare: sorters.none };

	for ( const [ key, val ] of Object.entries( options ) ) {
		let sorter, order;
		if ( typeof val === 'string' ) {
			sorter = sorters[ val ];
			order = [];
		} else if ( Array.isArray( val ) ) {
			sorter = sorters.natural;
			order = val;
		} else {
			sorter = sorters[ val.sort ];
			order = val.order;
		}
		let collsub = collmap;
		for ( const k of key.split( '.' ) ) {
			collsub.sub[ k ] ??= { sub: {}, compare: sorters.none };
			collsub = collsub.sub[ k ];
		}
		if ( order.length ) {
			const orderMap = Object.fromEntries( order.map( ( v, k ) => [ v, k ] ) );
			collsub.compare = ( a, b ) => {
				const aIdx = orderMap[ a ] ?? order.length;
				const bIdx = orderMap[ b ] ?? order.length;
				return aIdx !== bIdx ? aIdx - bIdx : sorter( a, b );
			};
		} else {
			collsub.compare = sorter;
		}
	}

	return collmap;
}

/**
 * Create the rule visitor.
 *
 * @param {import("eslint").Rule.RuleContext} context - Eslint context object.
 * @param {object}                            collmap - Collmap object.
 * @return {import("eslint").Rule.RuleListener} - Rule listener.
 */
export function createCollectionSorter( context, collmap ) {
	const doSub = ( value, collsub ) => {
		if ( value.type === 'Object' ) {
			sortObject( value, collsub );
		} else if ( value.type === 'Array' ) {
			sortArray( value, collsub );
		}
	};

	const { sourceCode } = context;

	const sortArray = ( node, collsub ) => {
		let makeFixer;
		if ( node.elements.every( e => e.value.type === 'String' ) ) {
			// It's all strings. We can sort the whole array in one fix.
			const doFix = function* ( fixer ) {
				const sorted = Array.from( node.elements ).sort( ( a, b ) =>
					collsub.compare( a.value.value, b.value.value )
				);

				for ( let i = 0, l = sorted.length; i < l; i++ ) {
					if ( node.elements[ i ] !== sorted[ i ] ) {
						yield fixer.replaceText(
							node.elements[ i ].value,
							sourceCode.getText( sorted[ i ].value )
						);
					}
				}

				// Extend range of the fix to the whole collection.
				yield fixer.insertTextBefore( node, '' );
				yield fixer.insertTextAfter( node, '' );
			};
			makeFixer = () => doFix;
		} else {
			// Fall back to bubble sorting, which will handle non-strings properly.
			makeFixer = ( cur, prev ) => fixer => {
				return [
					fixer.replaceText( cur.value, sourceCode.getText( prev.value ) ),
					fixer.replaceText( prev.value, sourceCode.getText( cur.value ) ),
				];
			};
		}

		for ( let i = 0, l = node.elements.length; i < l; i++ ) {
			if (
				i > 0 &&
				node.elements[ i ].value.type === 'String' &&
				node.elements[ i - 1 ].value.type === 'String' &&
				collsub.compare( node.elements[ i ].value.value, node.elements[ i - 1 ].value.value ) < 0
			) {
				context.report( {
					loc: node.elements[ i ].loc,
					messageId: 'incorrectOrder',
					data: {
						thisName: sourceCode.getText( node.elements[ i ].value, -1, -1 ),
						prevName: sourceCode.getText( node.elements[ i - 1 ].value, -1, -1 ),
					},
					fix: makeFixer( node.elements[ i ], node.elements[ i - 1 ] ),
				} );
			} else if ( collsub.sub[ i ] ) {
				doSub( node.elements[ i ].value, collsub.sub[ i ] );
			} else if ( collsub.sub[ '[]' ] ) {
				doSub( node.elements[ i ].value, collsub.sub[ '[]' ] );
			}
		}
	};

	const sortObject = ( node, collsub ) => {
		let prev, prevName;

		for ( const cur of node.members ) {
			const curName = getKey( cur );

			if ( prev && collsub.compare( curName, prevName ) < 0 ) {
				context.report( {
					loc: cur.name.loc,
					messageId: 'incorrectOrder',
					data: {
						thisName: getSourceKey( cur, sourceCode ),
						prevName: getSourceKey( prev, sourceCode ),
					},
					fix: function* ( fixer ) {
						// Fix the whole collection at once. This will probably cause lots of conflicts, but eslint should handle that ok.
						const sorted = Array.from( node.members, m => ( { name: getKey( m ), m } ) ).sort(
							( a, b ) => collsub.compare( a.name, b.name )
						);

						for ( let i = 0, l = sorted.length; i < l; i++ ) {
							if ( node.members[ i ] !== sorted[ i ].m ) {
								yield fixer.replaceText( node.members[ i ], sourceCode.getText( sorted[ i ].m ) );
							}
						}

						// Extend range of the fix to the whole collection.
						yield fixer.insertTextBefore( node, '' );
						yield fixer.insertTextAfter( node, '' );
					},
				} );
			} else if ( collsub.sub[ curName ] ) {
				doSub( cur.value, collsub.sub[ curName ] );
			} else if ( collsub.sub[ '[]' ] ) {
				doSub( cur.value, collsub.sub[ '[]' ] );
			}

			prev = cur;
			prevName = curName;
		}
	};

	return {
		Document( node ) {
			sortObject( node.body, collmap );
		},
	};
}

export default rule;
