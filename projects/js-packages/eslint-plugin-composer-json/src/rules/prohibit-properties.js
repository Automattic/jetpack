import { docUrl, getKey, getSourceKey, removeObjectMember } from '../utils.js';

const messageIds = {
	fromVCS: 'Property `{{property}}` is prohibited. This is normally derived from the VCS.',
	deprecatedAutoloading: 'Property `{{property}}` is prohibited. Use autoloading instead.',
};

// Properties from https://getcomposer.org/doc/04-schema.md, that are marked deprecated, "do not set", or "recommended to omit".
const realDefaultOptions = {
	version: { messageId: 'fromVCS' },
	source: { messageId: 'fromVCS' },
	dist: { messageId: 'fromVCS' },
	'default-branch': { messageId: 'fromVCS' },

	'include-path': { fix: false, messageId: 'deprecatedAutoloading' },
	'target-dir': { fix: false, messageId: 'deprecatedAutoloading' },
};

// We munge the above for the docs, because documenting the message IDs makes little sense.
export const defaultOptions = Object.fromEntries(
	Object.entries( realDefaultOptions ).map( ( [ k, v ] ) => [
		k,
		{ ...v, messageId: undefined, message: messageIds[ v.messageId ] },
	] )
);

const name = `prohibit-properties`;
const rule = {
	meta: {
		name,
		type: 'suggestion',
		fixable: 'code',
		docs: {
			description: `require that properties be omitted.`,
			recommended: true,
			url: docUrl( name ),
		},
		messages: messageIds,
		languages: [ 'json/json' ],
		defaultOptions: [ realDefaultOptions ],
		schema: [
			{
				description: 'Properties to prohibit.',
				additionalProperties: false,
				patternProperties: {
					'^[^.]+(?:\\.[^.]+)*$': {
						description:
							'Prohibit the property at a (dot-separated) path within the file. Value is a string or an object.',
						anyOf: [
							{
								description: 'Do not omit the property.',
								type: 'boolean',
								enum: [ false ],
							},
							{
								description: 'Message to emit when the property is present.',
								type: 'string',
							},
							{
								additionalProperties: false,
								properties: {
									message: {
										description: 'Message to emit when the property is present.',
										type: 'string',
									},
									messageId: {
										type: 'string',
									},
									fix: {
										description: 'Whether to remove the property with `--fix`. Default true.',
										type: 'boolean',
									},
								},
								type: 'object',
								anyOf: [
									{
										required: [ 'message' ],
									},
									{
										required: [ 'messageId' ],
									},
								],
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

		const collmap = { sub: {}, check: false };
		for ( const [ key, val ] of Object.entries( context.options[ 0 ] ) ) {
			let collsub = collmap;
			for ( const k of key.split( '.' ) ) {
				collsub.sub[ k ] ??= { sub: {}, check: false };
				collsub = collsub.sub[ k ];
			}
			collsub.check = typeof val === 'string' ? { message: val, fix: true } : val;
		}

		const doSub = ( nodename, node, value, collsub ) => {
			if ( collsub.check ) {
				doRm( collsub.check, nodename, node );
			} else if ( value.type === 'Object' ) {
				checkObject( value, collsub );
			} else if ( value.type === 'Array' ) {
				checkArray( value, collsub );
			}
		};

		const doRm = ( cfg, nodename, node ) => {
			const message = cfg.message ? { message: cfg.message } : { messageId: cfg.messageId };
			context.report( {
				loc: node.loc,
				...message,
				data: {
					property: nodename,
				},
				fix: cfg.fix === false ? undefined : fixer => removeObjectMember( fixer, sourceCode, node ),
			} );
		};

		const checkArray = ( node, collsub ) => {
			for ( let i = 0, l = node.elements.length; i < l; i++ ) {
				if ( collsub.sub[ i ] ) {
					doSub( i, node.elements[ i ].value, node.elements[ i ].value, collsub.sub[ i ] );
				} else if ( collsub.sub[ '[]' ] ) {
					doSub( i, node.elements[ i ].value, node.elements[ i ].value, collsub.sub[ '[]' ] );
				}
			}
		};

		const checkObject = ( node, collsub ) => {
			for ( const cur of node.members ) {
				const curName = getKey( cur );
				if ( collsub.sub[ curName ] ) {
					doSub( getSourceKey( cur, sourceCode ), cur, cur.value, collsub.sub[ curName ] );
				} else if ( collsub.sub[ '[]' ] ) {
					doSub( getSourceKey( cur, sourceCode ), cur, cur.value, collsub.sub[ '[]' ] );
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
