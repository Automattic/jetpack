import { docUrl, getKey } from '../utils.js';

/**
 * All the rules are basically the same.
 *
 * @param {string}  property               - Property name.
 * @param {object}  options                - Options.
 * @param {string}  options.extra          - Extra text for the error message.
 * @param {boolean} [options.fixable=true] - Set false to disable fixing for the rule.
 * @return {object} Rule object.
 */
function makeRule( property, options ) {
	const name = `prohibit-${ property }`;
	const notFixable = ! ( options.fixable ?? true );
	return {
		meta: {
			name,
			type: 'suggestion',
			fixable: notFixable ? false : 'code',
			docs: {
				description: `require the \`${ property }\` property be omitted.`,
				recommended: true,
				group: 'prohibitProperties',
				url: docUrl( name ),
			},
			messages: {
				foundProperty: 'Property `{{property}}` is prohibited. {{extra}}',
			},
			languages: [ 'json/json' ],
			schema: [],
		},
		create( context ) {
			const { sourceCode } = context;
			return {
				Document( node ) {
					for ( const m of node.body.members ) {
						if ( getKey( m ) === property ) {
							context.report( {
								loc: m.loc,
								messageId: 'foundProperty',
								data: {
									property,
									extra: options.extra,
								},
								fix: notFixable
									? undefined
									: function* ( fixer ) {
											const t1 = sourceCode.getTokenAfter( m );
											const t2 = sourceCode.getTokenBefore( m );
											yield fixer.remove( m );
											if ( t1?.type === 'Comma' ) {
												yield fixer.remove( t1 );
											} else if ( t2?.type === 'Comma' ) {
												yield fixer.remove( t2 );
											}
										},
							} );
						}
					}
				},
			};
		},
	};
}

// Properties from https://getcomposer.org/doc/04-schema.md, that are marked deprecated, "do not set", or "recommended to omit".
export const properties = {
	version: { extra: 'Packagist derives the version number from the VCS.' },
	source: { extra: 'This is normally derived from the VCS.' },
	dist: { extra: 'This is normally derived from the VCS.' },
	'default-branch': { extra: 'This is derived from the VCS.' },

	// These aren't auto-fixable because the config probably needs moving into `autoload`, not just deleted.
	'include-path': { extra: 'Use autoloading instead.', fixable: false },
	'target-dir': { extra: 'Use autoloading instead.', fixable: false },
};

const rules = Object.entries( properties ).map( e => makeRule( ...e ) );
export default rules;
