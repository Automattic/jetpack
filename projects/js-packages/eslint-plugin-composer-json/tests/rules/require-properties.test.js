import requireProperties from '../../src/rules/require-properties.js';
import { ruleTester, toJson } from '../ruleTester.js';

const disableAll = { name: false, description: false, license: false, authors: false };

ruleTester.run( requireProperties.meta.name, requireProperties, {
	valid: [
		{
			name: 'Properties present',
			code: toJson( {
				name: '',
				description: '',
				license: '',
				authors: [],
			} ),
		},
		{
			name: 'Overrides',
			options: [ { authors: false, foobar: true } ],
			code: toJson( {
				name: '',
				description: '',
				license: '',
				foobar: null,
			} ),
		},
		{
			name: "Intentionally doesn't complain about a parent object that's not declared for checking",
			options: [
				{
					...disableAll,
					'config.foo': true,
				},
			],
			code: '{}',
		},
	],
	invalid: [
		{
			name: 'Empty file',
			code: '{}',
			errors: [
				{
					messageId: 'missingProperty',
					data: { property: 'name' },
					line: 1,
					column: 1,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'description' },
					line: 1,
					column: 1,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'license' },
					line: 1,
					column: 1,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'authors' },
					line: 1,
					column: 1,
				},
			],
		},
		{
			name: 'Custom missing message',
			options: [
				{
					...disableAll,
					name: { missingMessage: 'Name is missing' },
					description: { missingMessage: 'Description is missing' },
				},
			],
			code: '{}',
			errors: [
				{
					message: 'Name is missing',
					line: 1,
					column: 1,
				},
				{
					message: 'Description is missing',
					line: 1,
					column: 1,
				},
			],
		},
		{
			name: 'Overrides',
			options: [
				{
					...disableAll,
					'config.foo': true,
					'config.bar': true,
					'config.arr.[].baz': true,
				},
			],
			code: toJson( {
				config: {
					foo: false,
					arr: [ { baz: 1 }, { baz: 2 }, { bazz: 3 } ],
				},
			} ),
			errors: [
				{
					messageId: 'missingProperty',
					data: { property: 'bar' },
					line: 2,
					column: 12,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'baz' },
					line: 11,
					column: 4,
				},
			],
		},
		{
			name: 'Default values',
			options: [
				{
					...disableAll,
					'config.foo': { defaultValue: 'xxx' },
					'config.bar': { defaultValue: 'value' },
					'config.arr.[].baz': { defaultValue: null },
				},
			],
			code: toJson( {
				config: {
					foo: false,
					arr: [ { baz: 1 }, {}, { bazz: 3 } ],
				},
			} ),
			output: toJson( {
				config: {
					bar: 'value',
					foo: false,
					arr: [ { baz: 1 }, { baz: null }, { baz: null, bazz: 3 } ],
				},
			} ),
			errors: [
				{
					messageId: 'missingProperty',
					data: { property: 'bar' },
					line: 2,
					column: 12,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'baz' },
					line: 8,
					column: 4,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'baz' },
					line: 9,
					column: 4,
				},
			],
		},
		{
			name: 'Suggestions',
			options: [
				{
					...disableAll,
					'config.foo': { suggestValues: [ { desc: 'XXX', value: 'xxx' } ] },
					'config.bar': { suggestValues: [ { desc: 'Recommended value', value: {} } ] },
					'config.arr.[].baz': {
						suggestValues: [
							{ desc: 'Set true', value: true },
							{ desc: 'Set false', value: false },
						],
					},
				},
			],
			code: toJson( {
				config: {
					foo: false,
					arr: [ { baz: 1 }, { baz: 2 }, { bazz: 3 } ],
				},
			} ),
			errors: [
				{
					messageId: 'missingProperty',
					data: { property: 'bar' },
					line: 2,
					column: 12,
					suggestions: [
						{
							desc: 'Recommended value',
							output: toJson( {
								config: {
									bar: {},
									foo: false,
									arr: [ { baz: 1 }, { baz: 2 }, { bazz: 3 } ],
								},
							} ),
						},
					],
				},
				{
					messageId: 'missingProperty',
					data: { property: 'baz' },
					line: 11,
					column: 4,
					suggestions: [
						{
							desc: 'Set true',
							output: toJson( {
								config: {
									foo: false,
									arr: [ { baz: 1 }, { baz: 2 }, { baz: true, bazz: 3 } ],
								},
							} ),
						},
						{
							desc: 'Set false',
							output: toJson( {
								config: {
									foo: false,
									arr: [ { baz: 1 }, { baz: 2 }, { baz: false, bazz: 3 } ],
								},
							} ),
						},
					],
				},
			],
		},
		{
			name: 'Require values',
			options: [
				{
					...disableAll,
					foo: { requireValue: 'FOO' },
					foo2: { requireValue: 'FOO2', badValueMessage: 'Value is incorrect' },
					bar: { requireValue: { x: 23 } },
					baz: { requireValue: { x: 42 } },
				},
			],
			code: `{
				"foo": "foo",
				"foo2": "foo",
				"bar": true,
				"baz": {
					"x": 42,
					"y": 43
				}
			}`.replace( /^\t\t\t/gm, '' ),
			output: `{
				"foo": "FOO",
				"foo2": "FOO2",
				"bar": {"x":23},
				"baz": {"x":42}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'badValue',
					data: { property: 'foo', value: '"FOO"' },
					line: 2,
					column: 9,
					endLine: 2,
					endColumn: 14,
				},
				{
					message: 'Value is incorrect',
					line: 3,
					column: 10,
					endLine: 3,
					endColumn: 15,
				},
				{
					messageId: 'badValue',
					data: { property: 'bar', value: '{"x":23}' },
					line: 4,
					column: 9,
					endLine: 4,
					endColumn: 13,
				},
				{
					messageId: 'badValue',
					data: { property: 'baz', value: '{"x":42}' },
					line: 5,
					column: 9,
					endLine: 8,
					endColumn: 3,
				},
			],
		},

		{
			name: 'Array wildcard stuff',
			options: [
				{
					...disableAll,
					'config.arr.[].bar': true,
					'config.arr.1.bar': false,
					'config.arr.99.bottles': true,
				},
			],
			code: toJson( {
				config: {
					arr: [ {}, {}, {} ],
				},
			} ),
			errors: [
				{
					messageId: 'missingProperty',
					data: { property: 'bar' },
					line: 4,
					column: 4,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'bar' },
					line: 6,
					column: 4,
				},
			],
		},
		{
			name: 'Object wildcard stuff',
			options: [
				{
					...disableAll,
					'config.obj.[].bar': true,
					'config.obj.b.bar': false,
					'config.obj.z.bottles': true,
				},
			],
			code: toJson( {
				config: {
					obj: {
						a: {},
						b: {},
						c: {},
					},
				},
			} ),
			errors: [
				{
					messageId: 'missingProperty',
					data: { property: 'bar' },
					line: 4,
					column: 9,
				},
				{
					messageId: 'missingProperty',
					data: { property: 'bar' },
					line: 6,
					column: 9,
				},
			],
		},
	],
} );
