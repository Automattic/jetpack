import prohibitProperties, { properties } from '../../src/rules/prohibit-properties.js';
import { ruleTester, toJson } from '../ruleTester.js';

for ( const rule of prohibitProperties ) {
	const property = rule.meta.name.replace( /^prohibit-/, '' );
	const extra = properties[ property ]?.extra;
	const notFixable = ! ( properties[ property ]?.fixable ?? true );

	ruleTester.run( rule.meta.name, rule, {
		valid: [
			{
				name: 'Empty file',
				code: '{}',
			},
			{
				name: 'Property missing',
				code: toJson( {
					name: 'foobar',
					description: 'Foo the bars.',
				} ),
			},
		],
		invalid: [
			{
				name: 'Property present',
				code: toJson( {
					name: 'foobar',
					[ property ]: 'XXX',
					description: 'Foo the bars.',
				} ),
				output: notFixable
					? null
					: '{\n\t"name": "foobar",\n\t\n\t"description": "Foo the bars."\n}',
				errors: [
					{
						messageId: 'foundProperty',
						data: { property, extra },
						line: 3,
						column: 2,
					},
				],
			},
			{
				name: 'Property present (first)',
				code: toJson( {
					[ property ]: 'XXX',
					name: 'foobar',
					description: 'Foo the bars.',
				} ),
				output: notFixable
					? null
					: '{\n\t\n\t"name": "foobar",\n\t"description": "Foo the bars."\n}',
				errors: [
					{
						messageId: 'foundProperty',
						data: { property, extra },
						line: 2,
						column: 2,
					},
				],
			},
			{
				name: 'Property present (last)',
				code: toJson( {
					name: 'foobar',
					description: 'Foo the bars.',
					[ property ]: 'XXX',
				} ),
				output: notFixable
					? null
					: '{\n\t"name": "foobar",\n\t"description": "Foo the bars."\n\t\n}',
				errors: [
					{
						messageId: 'foundProperty',
						data: { property, extra },
						line: 4,
						column: 2,
					},
				],
			},
			{
				name: 'Property present (only)',
				code: toJson( {
					[ property ]: 'XXX',
				} ),
				output: notFixable ? null : '{\n\t\n}',
				errors: [
					{
						messageId: 'foundProperty',
						data: { property, extra },
						line: 2,
						column: 2,
					},
				],
			},
		],
	} );
}
