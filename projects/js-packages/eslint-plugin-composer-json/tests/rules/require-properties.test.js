import requireProperties, { properties } from '../../src/rules/require-properties.js';
import { ruleTester, toJson } from '../ruleTester.js';

for ( const rule of requireProperties ) {
	const property = rule.meta.name.replace( /^require-/, '' );
	const defaultValue = properties[ property ]?.defaultValue;

	ruleTester.run( rule.meta.name, rule, {
		valid: [
			{
				name: 'Property present',
				code: toJson( {
					[ property ]: null,
				} ),
			},
		],
		invalid: [
			{
				name: 'Empty file',
				code: '{}',
				output:
					defaultValue === undefined
						? null
						: toJson( {
								[ property ]: defaultValue,
							} ),
				errors: [
					{
						messageId: 'missingProperty',
						data: { property },
						line: 1,
						column: 0,
					},
				],
			},
			{
				name: 'Property missing',
				code: toJson( {
					foo: 'bar',
				} ),
				output:
					defaultValue === undefined
						? null
						: toJson( {
								[ property ]: defaultValue,
								foo: 'bar',
							} ),
				errors: [
					{
						messageId: 'missingProperty',
						data: { property },
						line: 1,
						column: 0,
					},
				],
			},
			{
				name: 'Custom default',
				options: [ { defaultValue: 'foo' } ],
				code: '{}',
				output: toJson( {
					[ property ]: 'foo',
				} ),
				errors: [
					{
						messageId: 'missingProperty',
						data: { property },
						line: 1,
						column: 0,
					},
				],
			},
			{
				name: 'Explicitly disable fixing',
				options: [ { noFix: true } ],
				code: '{}',
				errors: [
					{
						messageId: 'missingProperty',
						data: { property },
						line: 1,
						column: 0,
					},
				],
			},
		],
	} );
}
