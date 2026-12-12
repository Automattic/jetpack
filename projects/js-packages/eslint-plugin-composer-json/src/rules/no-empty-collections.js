import { docUrl, getKey, getSourceKey, removeObjectMember } from '../utils.js';

export const defaultOptions = {
	archive: true,
	authors: false, // Excluding `authors` because `composer-json/require-properties` requires it by default.
	autoload: true,
	'autoload.psr-4': true,
	'autoload.psr-0': true,
	'autoload.classmap': true,
	'autoload.files': true,
	'autoload.exclude-from-classmap': true,
	'autoload-dev': true,
	'autoload-dev.psr-4': true,
	'autoload-dev.psr-0': true,
	'autoload-dev.classmap': true,
	'autoload-dev.files': true,
	'autoload-dev.exclude-from-classmap': true,
	bin: true,
	config: true,
	'config.allow-plugins': true,
	'config.platform': true,
	'config.policy': true,
	'config.policy.[]': true,
	'config.policy.[].[]': true,
	'config.policy.[].ignore': true,
	'config.policy.[].ignore.[]': true,
	'config.policy.[].sources.[]': true,
	'config.preferred-install': true,
	conflict: true,
	extra: true,
	funding: true,
	keywords: true,
	'non-feature-branches': true,
	provide: true,
	replace: true,
	repositories: true,
	require: true,
	'require-dev': true,
	scripts: true,
	'scripts-descriptions': true,
	'scripts-aliases': true,
	suggest: true,
	support: true,
};

const name = 'no-empty-collections';
const rule = {
	meta: {
		name,
		type: 'suggestion',
		fixable: 'code',
		docs: {
			description: 'disallow empty collections.',
			recommended: true,
			url: docUrl( name ),
		},
		messages: {
			emptyCollection: 'Collection `{{name}}` is empty and should be removed (or filled in).',
		},
		languages: [ 'json/json' ],
		defaultOptions: [ defaultOptions ],
		schema: [
			{
				description: 'Collections to check.',
				additionalProperties: false,
				patternProperties: {
					'^[^.]+(?:\\.[^.]+)*$': {
						description: 'Whether to check a collection at a (dot-separated) path within the file.',
						type: 'boolean',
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
			if ( ! val ) {
				continue;
			}
			let collsub = collmap;
			for ( const k of key.split( '.' ) ) {
				collsub.sub[ k ] ??= { sub: {}, check: false };
				collsub = collsub.sub[ k ];
			}
			collsub.check = true;
		}

		const doSub = ( nodename, node, value, collsub ) => {
			if ( value.type === 'Object' ) {
				checkObject( nodename, node, value, collsub );
			} else if ( value.type === 'Array' ) {
				checkArray( nodename, node, value, collsub );
			}
		};

		const doRm = ( nodename, node ) => {
			context.report( {
				loc: node.loc,
				messageId: 'emptyCollection',
				data: {
					name: nodename,
				},
				fix: function* ( fixer ) {
					yield* removeObjectMember( fixer, sourceCode, node );
				},
			} );
		};

		const checkArray = ( nodename, cnode, node, collsub ) => {
			if ( collsub.check && node.elements.length === 0 ) {
				doRm( nodename, cnode );
				return;
			}

			for ( let i = 0, l = node.elements.length; i < l; i++ ) {
				if ( collsub.sub[ i ] ) {
					doSub( i, node.elements[ i ].value, node.elements[ i ].value, collsub.sub[ i ] );
				} else if ( collsub.sub[ '[]' ] ) {
					doSub( i, node.elements[ i ].value, node.elements[ i ].value, collsub.sub[ '[]' ] );
				}
			}
		};

		const checkObject = ( nodename, cnode, node, collsub ) => {
			if ( collsub.check && node.members.length === 0 ) {
				doRm( nodename, cnode );
				return;
			}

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
				checkObject( '', node.body, node.body, collmap );
			},
		};
	},
};

export default rule;
