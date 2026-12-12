import noEmptyCollections from '../../src/rules/no-empty-collections.js';
import { ruleTester, toJson } from '../ruleTester.js';

ruleTester.run( noEmptyCollections.meta.name, noEmptyCollections, {
	valid: [
		{
			name: 'Empty file',
			code: '{}',
		},
		{
			name: 'Non-empty collections',
			code: toJson( {
				bin: [ 'bin.js' ],
				config: {
					foo: {},
				},
				extra: null,
			} ),
		},
	],
	invalid: [
		{
			name: 'Empty collections in object',
			code: toJson( {
				keywords: [],
				autoload: {},
				'autoload-dev': {
					classmap: [],
				},
			} ),
			output: `{
			\t
			\t
				"autoload-dev": {
				\t
				}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'emptyCollection',
					data: { name: 'keywords' },
					line: 2,
					column: 2,
					endLine: 2,
					endColumn: 16,
				},
				{
					messageId: 'emptyCollection',
					data: { name: 'autoload' },
					line: 3,
					column: 2,
					endLine: 3,
					endColumn: 16,
				},
				{
					messageId: 'emptyCollection',
					data: { name: 'classmap' },
					line: 5,
					column: 3,
					endLine: 5,
					endColumn: 17,
				},
			],
		},
		{
			name: 'Empty collections in an array',
			options: [ { 'extra.1': true } ],
			code: `{
				"extra": [
					1,
					{},
					{},
					2
				]
			}`.replace( /^\t\t\t/gm, '' ),
			output: `{
				"extra": [
					1,
				\t
					{},
					2
				]
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'emptyCollection',
					data: { name: '1' },
					line: 4,
					column: 3,
					endLine: 4,
					endColumn: 5,
				},
			],
		},
		{
			name: 'Overrides',
			options: [ { keywords: false, autoload: false } ],
			code: toJson( {
				keywords: [],
				autoload: {},
				'autoload-dev': {
					classmap: [],
				},
			} ),
			output: `{
				"keywords": [],
				"autoload": {},
				"autoload-dev": {
				\t
				}
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'emptyCollection',
					data: { name: 'classmap' },
					line: 5,
					column: 3,
					endLine: 5,
					endColumn: 17,
				},
			],
		},
		{
			name: 'Config with []',
			options: [ { 'config.[]': true, 'extra.[]': true } ],
			code: `{
				"config": {
					"foo": {
					},
					"x": [ "x" ],
					"bar": [
					],
					"y": [ "y" ],
					"baz": [
					]
				},
				"extra": [
					{
					},
					[ "x" ],
					[
					],
					[ "y" ],
					[
					]
				]
			}`.replace( /^\t\t\t/gm, '' ),
			output: `{
				"config": {
				\t
					"x": [ "x" ],
				\t
					"y": [ "y" ]
				\t
				},
				"extra": [
				\t
					[ "x" ],
				\t
					[ "y" ]
				\t
				]
			}`.replace( /^\t\t\t/gm, '' ),
			errors: [
				{
					messageId: 'emptyCollection',
					data: { name: 'foo' },
					line: 3,
					column: 3,
					endLine: 4,
					endColumn: 4,
				},
				{
					messageId: 'emptyCollection',
					data: { name: 'bar' },
					line: 6,
					column: 3,
					endLine: 7,
					endColumn: 4,
				},
				{
					messageId: 'emptyCollection',
					data: { name: 'baz' },
					line: 9,
					column: 3,
					endLine: 10,
					endColumn: 4,
				},
				{
					messageId: 'emptyCollection',
					data: { name: '0' },
					line: 13,
					column: 3,
					endLine: 14,
					endColumn: 4,
				},
				{
					messageId: 'emptyCollection',
					data: { name: '2' },
					line: 16,
					column: 3,
					endLine: 17,
					endColumn: 4,
				},
				{
					messageId: 'emptyCollection',
					data: { name: '4' },
					line: 19,
					column: 3,
					endLine: 20,
					endColumn: 4,
				},
			],
		},
	],
} );
