import { docUrl, getKey } from '../utils.js';

/**
 * All the rules are basically the same.
 *
 * @param {string}  property               - Property name.
 * @param {object}  options                - Options.
 * @param {boolean} [options.recommended]  - Whether the rule should be enabled in the recommended config.
 * @param {*}       [options.defaultValue] - Default value to fill in.
 * @return {object} Rule object.
 */
function makeRule( property, options ) {
	const name = `require-${ property }`;
	return {
		meta: {
			name,
			type: 'suggestion',
			fixable: 'code',
			docs: {
				description: `require the \`${ property }\` property be present.`,
				recommended: options.recommended,
				group: 'requireProperties',
				url: docUrl( name ),
			},
			messages: {
				missingProperty: 'Property `{{property}}` is required.',
			},
			languages: [ 'json/json' ],
			defaultOptions: [
				{
					defaultValue: options.defaultValue,
				},
			],
			schema: [
				{
					additionalProperties: false,
					properties: {
						defaultValue: {
							description: 'Add the property with this value if the property is missing.',
						},
						noFix: {
							type: 'boolean',
							description: 'Do not fix, even if a `defaultValue` is available.',
							default: false,
						},
					},
					type: 'object',
				},
			],
		},
		create( context ) {
			const { defaultValue = undefined, noFix = false } = context.options[ 0 ];

			return {
				Document( node ) {
					for ( const m of node.body.members ) {
						if ( getKey( m ) === property ) {
							return;
						}
					}
					context.report( {
						loc: { column: 0, line: 1 },
						messageId: 'missingProperty',
						data: { property },
						fix( fixer ) {
							if ( noFix || defaultValue === undefined ) {
								return [];
							}
							const offset = node.body.loc.start.offset;
							return [
								fixer.insertTextAfterRange(
									[ offset, offset + 1 ],
									`\n\t"${ property }": ${ JSON.stringify( defaultValue, null, '\t' ).replace( /\n/g, '\n\t' ) }` +
										( node.body.members.length > 0 ? ',' : '\n' )
								),
							];
						},
					} );
				},
			};
		},
	};
}

// Properties from https://getcomposer.org/doc/04-schema.md, omitting the ones marked deprecated, "do not set", or "recommended to omit", and omitting `_comment`.
// Most things that are an object or array, and where an empty one makes sense, default to an empty one; `keywords` is left out to encourage it to actually be filled in.
export const properties = {
	name: { recommended: true },
	description: { recommended: true },
	license: { recommended: true },
	type: {},
	abandoned: { defaultValue: false },
	'non-feature-branches': { defaultValue: [] },
	keywords: {},
	readme: {},
	time: {},
	authors: { recommended: true },
	homepage: {},
	support: {},
	funding: { defaultValue: [] },
	require: { defaultValue: {} },
	'require-dev': { defaultValue: {} },
	replace: { defaultValue: {} },
	conflict: { defaultValue: {} },
	provide: { defaultValue: {} },
	suggest: { defaultValue: {} },
	repositories: { defaultValue: [] },
	'minimum-stability': {},
	'prefer-stable': {},
	autoload: { defaultValue: {} },
	'autoload-dev': { defaultValue: {} },
	bin: { defaultValue: [] },
	archive: {},
	'php-ext': {},
	config: { defaultValue: {} },
	extra: { defaultValue: {} },
	scripts: { defaultValue: {} },
	'scripts-descriptions': { defaultValue: {} },
	'scripts-aliases': { defaultValue: {} },
};

const rules = Object.entries( properties ).map( e => makeRule( ...e ) );
export default rules;
