import { deepStrictEqual } from 'node:assert';
import { docUrl, getKey } from '../utils.js';

// Properties that are documented as required or highly recommended at https://getcomposer.org/doc/04-schema.md
export const defaultOptions = {
	name: true,
	description: true,
	license: true,
	authors: true,
};

const name = 'require-properties';
const rule = {
	meta: {
		name,
		type: 'suggestion',
		fixable: 'code',
		hasSuggestions: true,
		docs: {
			description: 'require that properties be present.',
			recommended: true,
			url: docUrl( name ),
		},
		messages: {
			missingProperty: 'Property `{{property}}` is required.',
			badValue: 'Property `{{property}}` is required to have value `{{value}}`.',
		},
		languages: [ 'json/json' ],
		defaultOptions: [ defaultOptions ],
		schema: [
			{
				description: 'Properties to require.',
				additionalProperties: false,
				patternProperties: {
					'^[^.]+(?:\\.[^.]+)*$': {
						description:
							'Require the property at a (dot-separated) path within the file. Value is a boolean or an object configuring the fix.',
						anyOf: [
							{
								type: 'boolean',
							},
							{
								properties: {
									defaultValue: {
										description:
											"With `--fix`, add the property with this as the value if it's missing.",
									},
									suggestValues: {
										description: "Provide these suggested values if it's missing.",
										items: {
											properties: {
												desc: {
													description: 'Suggestion description.',
													type: 'string',
												},
												value: {
													description: 'Suggested value.',
												},
											},
											required: [ 'desc', 'value' ],
											type: 'object',
										},
										type: 'array',
									},
									requireValue: {
										description: 'Require that the property, if present, has this value.',
									},
									missingMessage: {
										description: 'Custom message to emit when the property is missing.',
										type: 'string',
									},
									badValueMessage: {
										description: 'Custom message to emit when the property has the wrong value.',
										type: 'string',
									},
								},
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
		const { sourceCode } = context;

		const collmap = { sub: {}, depth: 0, check: false };
		for ( const [ key, val ] of Object.entries( context.options[ 0 ] ) ) {
			let collsub = collmap;
			let depth = 0;
			for ( const k of key.split( '.' ) ) {
				depth++;
				collsub.sub[ k ] ??= { sub: {}, depth, check: false };
				collsub = collsub.sub[ k ];
			}
			collsub.check = val === true ? {} : val;
		}

		const doSub = ( value, collsub ) => {
			if ( value.type === 'Object' ) {
				checkObject( value, collsub );
			} else if ( value.type === 'Array' ) {
				checkArray( value, collsub );
			}
		};

		const checkArray = ( node, collsub ) => {
			for ( let i = 0, l = node.elements.length; i < l; i++ ) {
				if ( collsub.sub[ i ] ) {
					doSub( node.elements[ i ].value, collsub.sub[ i ] );
				} else if ( collsub.sub[ '[]' ] ) {
					doSub( node.elements[ i ].value, collsub.sub[ '[]' ] );
				}
			}
		};

		const makeInsertFixer = ( node, depth, k, v ) => fixer => {
			const offset = node.loc.start.offset;
			return fixer.insertTextAfterRange(
				[ offset, offset + 1 ],
				'\n' +
					'\t'.repeat( depth ) +
					JSON.stringify( k ) +
					': ' +
					JSON.stringify( v ) +
					( node.members.length === 0 ? '\n' + '\t'.repeat( depth - 1 ) : ',' )
			);
		};

		const checkObject = ( node, collsub ) => {
			const props = {};
			for ( const cur of node.members ) {
				const curName = getKey( cur );
				props[ curName ] = cur;
				if ( collsub.sub[ curName ] ) {
					doSub( cur.value, collsub.sub[ curName ] );
				} else if ( collsub.sub[ '[]' ] ) {
					doSub( cur.value, collsub.sub[ '[]' ] );
				}
			}

			for ( const [ k, v ] of Object.entries( collsub.sub ) ) {
				if ( ! v.check ) {
					continue;
				}

				if ( ! Object.hasOwn( props, k ) ) {
					let fix;
					let suggest;
					const message = v.check.missingMessage
						? { message: v.check.missingMessage }
						: { messageId: 'missingProperty' };

					if ( Object.hasOwn( v.check, 'defaultValue' ) ) {
						fix = makeInsertFixer( node, v.depth, k, v.check.defaultValue );
					}
					if ( Object.hasOwn( v.check, 'suggestValues' ) ) {
						suggest = v.check.suggestValues.map( s => ( {
							desc: s.desc,
							fix: makeInsertFixer( node, v.depth, k, s.value ),
						} ) );
					}

					context.report( {
						loc: node.loc.start,
						...message,
						data: { property: k },
						fix,
						suggest,
					} );
				} else if ( Object.hasOwn( v.check, 'requireValue' ) ) {
					const curValue = JSON.parse( sourceCode.getText( props[ k ].value ) );
					const requireValue = v.check.requireValue;
					try {
						deepStrictEqual( curValue, requireValue );
					} catch {
						const message = v.check.badValueMessage
							? { message: v.check.badValueMessage }
							: { messageId: 'badValue' };
						const rmnode = props[ k ].value;
						context.report( {
							loc: rmnode.loc,
							...message,
							data: {
								property: k,
								value: JSON.stringify( requireValue ),
							},
							fix( fixer ) {
								return fixer.replaceText( rmnode, JSON.stringify( requireValue ) );
							},
						} );
					}
				}
			}
		};

		return {
			Document( node ) {
				checkObject( node.body, collmap );
			},
		};
	},
};

export default rule;
