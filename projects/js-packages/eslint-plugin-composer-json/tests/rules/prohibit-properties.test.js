import prohibitProperties from '../../src/rules/prohibit-properties.js';
import { ruleTester, toJson } from '../ruleTester.js';

ruleTester.run( prohibitProperties.meta.name, prohibitProperties, {
	valid: [
		{
			name: 'Empty file',
			code: '{}',
		},
		{
			name: 'Properties already missing',
			code: toJson( {
				name: 'foobar',
				description: 'Foo the bars.',
			} ),
		},
		{
			name: 'Overrides',
			options: [ { version: false } ],
			code: toJson( {
				name: 'foobar',
				version: '1.2.3',
				description: 'Foo the bars.',
			} ),
		},
	],
	invalid: [
		{
			name: 'Property present',
			code: toJson( {
				version: '1.2.3',
				name: 'foobar',
				source: 'somewhere',
				description: 'Foo the bars.',
				'default-branch': 'trunk',
			} ),
			output: `{
			\t
				"name": "foobar",
			\t
				"description": "Foo the bars."
			\t
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'fromVCS',
					data: { property: 'version' },
					line: 2,
					column: 2,
					endLine: 2,
					endColumn: 20,
				},
				{
					messageId: 'fromVCS',
					data: { property: 'source' },
					line: 4,
					column: 2,
					endLine: 4,
					endColumn: 23,
				},
				{
					messageId: 'fromVCS',
					data: { property: 'default-branch' },
					line: 6,
					column: 2,
					endLine: 6,
					endColumn: 27,
				},
			],
		},
		{
			name: 'Property present (only)',
			code: toJson( {
				version: '1.2.3',
			} ),
			output: '{\n\t\n}',
			errors: [
				{
					messageId: 'fromVCS',
					data: { property: 'version' },
					line: 2,
					column: 2,
					endLine: 2,
					endColumn: 20,
				},
			],
		},
		{
			name: 'Custom message',
			options: [
				{
					version: 'Property `{{property}}` should be omitted.',
				},
			],
			code: toJson( {
				version: '1.2.3',
			} ),
			output: '{\n\t\n}',
			errors: [
				{
					message: 'Property `version` should be omitted.',
					line: 2,
					column: 2,
					endLine: 2,
					endColumn: 20,
				},
			],
		},
		{
			name: 'Non-fixable properties',
			options: [
				{
					version: { fix: false, message: 'Property `{{property}}` should be omitted.' },
				},
			],
			code: toJson( {
				version: '1.2.3',
				'target-dir': 'somewhere',
			} ),
			errors: [
				{
					message: 'Property `version` should be omitted.',
					line: 2,
					column: 2,
					endLine: 2,
					endColumn: 20,
				},
				{
					messageId: 'deprecatedAutoloading',
					data: { property: 'target-dir' },
					line: 3,
					column: 2,
					endLine: 3,
					endColumn: 27,
				},
			],
		},

		{
			name: 'Array wildcard stuff',
			options: [
				{
					'config.arr.[].bar': 'Nope',
					'config.arr.1.bar': false,
				},
			],
			code: `{
				"config": {
					"arr": [
						{ "bar": 1 },
						{ "bar": 2 },
						{ "bar": 3 }
					]
				}
			}`.replace( /^\t\t\t/gm, '' ),
			output: `{
				"config": {
					"arr": [
						{  },
						{ "bar": 2 },
						{  }
					]
				}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					message: 'Nope',
					line: 4,
					column: 6,
					endLine: 4,
					endColumn: 14,
				},
				{
					message: 'Nope',
					line: 6,
					column: 6,
					endLine: 6,
					endColumn: 14,
				},
			],
		},
		{
			name: 'Object wildcard stuff',
			options: [
				{
					'config.obj.[].bar': 'Nope',
					'config.obj.b.bar': false,
				},
			],
			code: `{
				"config": {
					"obj": {
						"a": { "bar": 1 },
						"b": { "bar": 2 },
						"c": { "bar": 3 }
					}
				}
			}`.replace( /^\t\t\t/gm, '' ),
			output: `{
				"config": {
					"obj": {
						"a": {  },
						"b": { "bar": 2 },
						"c": {  }
					}
				}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					message: 'Nope',
					line: 4,
					column: 11,
					endLine: 4,
					endColumn: 19,
				},
				{
					message: 'Nope',
					line: 6,
					column: 11,
					endLine: 6,
					endColumn: 19,
				},
			],
		},

		{
			name: 'Weird edge case',
			options: [
				{
					'config.arr.1':
						"This doesn't really work right because eslint will iterate on the new item 1, but 🤷",
				},
			],
			code: `{
				"config": {
					"arr": [
						{ "bar": 1 },
						{ "bar": 2 },
						{ "bar": 3 }
					]
				}
			}`.replace( /^\t\t\t/gm, '' ),
			// We get this because the testing harness does just one iteration. IRL eslint will iterate, see that #3 is now at index 1, and delete that too.
			output: `{
				"config": {
					"arr": [
						{ "bar": 1 },
					\t
						{ "bar": 3 }
					]
				}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					message:
						"This doesn't really work right because eslint will iterate on the new item 1, but 🤷",
					line: 5,
					column: 4,
					endLine: 5,
					endColumn: 16,
				},
			],
		},
	],
} );
