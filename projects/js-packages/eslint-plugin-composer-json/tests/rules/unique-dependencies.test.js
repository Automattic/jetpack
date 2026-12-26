import uniqueDependencies from '../../src/rules/unique-dependencies.js';
import { ruleTester, toJson } from '../ruleTester.js';

ruleTester.run( uniqueDependencies.meta.name, uniqueDependencies, {
	valid: [
		{
			name: 'Empty file',
			code: '{}',
		},
		{
			name: 'Only require, no require-dev',
			code: toJson( {
				require: {
					'foo/bar': '*',
					'foo/baz': '*',
				},
			} ),
		},
		{
			name: 'Only require-dev, no require',
			code: toJson( {
				'require-dev': {
					'foo/bar': '*',
					'foo/baz': '*',
				},
			} ),
		},
		{
			name: 'No duplicates',
			code: toJson( {
				require: {
					'foo/bar': '*',
					'foo/baz': '*',
				},
				'require-dev': {
					'bar/foo': '*',
					'bar/baz': '*',
				},
			} ),
		},
		{
			name: 'Non-object',
			code: toJson( {
				require: [],
			} ),
		},
	],
	invalid: [
		{
			name: 'Duplicates',
			code: `{
				"require": {
					"foo/bar": "1",
					"foo/baz": "2",
					"foo/bar": "3"
				},
				"require-dev": {
					"bar/foo": "1",
					"bar/baz": "2",
					"bar/baz": "3"
				}
			}`.replace( /^\t\t\t/gm, '' ),
			output: `{
				"require": {
				\t
					"foo/baz": "2",
					"foo/bar": "3"
				},
				"require-dev": {
					"bar/foo": "1",
				\t
					"bar/baz": "3"
				}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'overridden',
					data: { name: 'foo/bar' },
					line: 3,
					column: 3,
					endLine: 3,
					endColumn: 12,
				},
				{
					messageId: 'overridden',
					data: { name: 'bar/baz' },
					line: 9,
					column: 3,
					endLine: 9,
					endColumn: 12,
				},
			],
		},
		{
			name: 'Dev and non-dev',
			code: `{
				"require": {
					"foo/a": "*",
					"foo/c": "*",
					"foo/e": "*"
				},
				"require-dev": {
					"foo/a": "*",
					"foo/b": "*",
					"foo/c": "*",
					"foo/d": "*",
					"foo/e": "*"
				}
			}`.replace( /^\t\t\t/gm, '' ),
			output: `{
				"require": {
					"foo/a": "*",
					"foo/c": "*",
					"foo/e": "*"
				},
				"require-dev": {
				\t
					"foo/b": "*",
				\t
					"foo/d": "*"
				\t
				}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'devAndNonDev',
					data: { name: 'foo/a' },
					line: 8,
					column: 3,
					endLine: 8,
					endColumn: 10,
				},
				{
					messageId: 'devAndNonDev',
					data: { name: 'foo/c' },
					line: 10,
					column: 3,
					endLine: 10,
					endColumn: 10,
				},
				{
					messageId: 'devAndNonDev',
					data: { name: 'foo/e' },
					line: 12,
					column: 3,
					endLine: 12,
					endColumn: 10,
				},
			],
		},
	],
} );
