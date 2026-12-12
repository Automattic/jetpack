import { docUrl, getKey, getSourceKey, removeObjectMember } from '../utils.js';

const name = 'unique-dependencies';
const rule = {
	meta: {
		name,
		type: 'problem',
		fixable: 'code',
		docs: {
			description: "requires that dependencies aren't listed in both `require` and `require-dev`.",
			recommended: true,
			url: docUrl( name ),
		},
		messages: {
			devAndNonDev: 'Dependency `{{name}}` is also listed in `require` and is redundant.',
			overridden: 'Dependency `{{name}}` is overridden by a duplicate entry later on.',
		},
		languages: [ 'json/json' ],
		schema: [],
	},
	create( context ) {
		const { sourceCode } = context;

		/**
		 * Collect dependencies.
		 *
		 * @param {import('@eslint/json').ObjectNode} node - Collection to process.
		 * @return {object} - Mapping of dependency names to member nodes.
		 */
		function collectDeps( node ) {
			const ret = {};

			for ( const m of node.members ) {
				const key = getKey( m );

				if ( ret[ key ] ) {
					const old = ret[ key ];
					context.report( {
						loc: old.name.loc,
						messageId: 'overridden',
						data: {
							name: getSourceKey( old, sourceCode ),
						},
						fix: function* ( fixer ) {
							yield* removeObjectMember( fixer, sourceCode, old );
						},
					} );
				}

				ret[ key ] = m;
			}

			return ret;
		}

		return {
			Document( node ) {
				let require, requireDev;

				for ( const m of node.body.members ) {
					if ( m.value.type !== 'Object' ) {
						continue;
					}

					const key = getKey( m );
					if ( key === 'require' ) {
						require = collectDeps( m.value );
					} else if ( key === 'require-dev' ) {
						requireDev = collectDeps( m.value );
					}
				}

				if ( require && requireDev ) {
					for ( const key of Object.keys( requireDev ) ) {
						if ( require[ key ] ) {
							const rm = requireDev[ key ];
							context.report( {
								loc: rm.name.loc,
								messageId: 'devAndNonDev',
								data: {
									name: getSourceKey( rm, sourceCode ),
								},
								fix: function* ( fixer ) {
									yield* removeObjectMember( fixer, sourceCode, rm );
								},
							} );
						}
					}
				}
			},
		};
	},
};

export default rule;
