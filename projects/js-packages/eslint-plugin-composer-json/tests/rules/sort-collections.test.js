import sortCollections from '../../src/rules/sort-collections.js';
import { ruleTester, toJson } from '../ruleTester.js';

ruleTester.run( sortCollections.meta.name, sortCollections, {
	valid: [
		{
			name: 'Empty file',
			code: '{}',
		},
		{
			name: 'Empty collections',
			code: toJson( {
				bin: [],
				config: {},
				extra: null,
			} ),
		},
		{
			name: 'Sorted collections',
			code: toJson( {
				autoload: {
					'psr-4': {},
					'psr-0': {},
					classmap: [],
					'exclude-from-classmap': [],
					files: [],
					xxx: null,
					yyy: null,
				},
				bin: [ 'bin/a.js', 'bin/b.js' ],
				config: {
					'preferred-install': {
						'foo/bar': 'source',
						'foo/*': 'dist',
						'*': 'auto',
					},
				},
				extra: {
					bar: 3,
					foo: 2,
				},
				require: {
					php: '^8.3',
					'php-64bit': '^8.3',
					'php-debug': '^8.3',
					hhvm: '^8.3',
					'ext-bar': '*',
					'ext-foo': '*',
					composer: '*',
					'composer-runtime-api': '*',
					'0-x/foo': '*',
					'foo/bar1': '*',
					'foo/bar2a': '*',
					'foo/bar2b': '*',
					'foo/bar10': '*',
					'foo/bar20': '*',
				},
				'require-dev': {
					'ext-baz': '*',
					'xyz/bar1': '*',
					'xyz/bar2': '*',
					'xyz/bar10': '*',
				},
				'require-x': {
					xyz: '*',
					php: '^8.3',
				},
			} ),
		},
	],
	invalid: [
		{
			name: 'Sorting by explicit order',
			code: toJson( {
				autoload: {
					'psr-0': {},
					'psr-4': {},
				},
				'autoload-dev': {
					aaa: null,
					classmap: [],
				},
			} ),
			output: toJson( {
				autoload: {
					'psr-4': {},
					'psr-0': {},
				},
				'autoload-dev': {
					classmap: [],
					aaa: null,
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'psr-4', prevName: 'psr-0' },
					line: 4,
					column: 3,
					endLine: 4,
					endColumn: 10,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'classmap', prevName: 'aaa' },
					line: 8,
					column: 3,
					endLine: 8,
					endColumn: 13,
				},
			],
		},
		{
			name: 'Sorting by natural order',
			code: toJson( {
				bin: [ 'bin/b.js', 'bin/a.js' ],
				extra: {
					foo: 2,
					bar: 3,
				},
			} ),
			output: toJson( {
				bin: [ 'bin/a.js', 'bin/b.js' ],
				extra: {
					bar: 3,
					foo: 2,
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'bin/a.js', prevName: 'bin/b.js' },
					line: 4,
					column: 3,
					endLine: 4,
					endColumn: 13,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'bar', prevName: 'foo' },
					line: 8,
					column: 3,
					endLine: 8,
					endColumn: 8,
				},
			],
		},
		{
			name: 'Sorting by package order - prefix ordering',
			code: toJson( {
				require: {
					hhvm: '*',
					php: '*',
					'ext-foo': '*',
				},
				'require-dev': {
					'composer-runtime-api': '*',
					'lib-composer': '*',
				},
			} ),
			output: toJson( {
				require: {
					php: '*',
					hhvm: '*',
					'ext-foo': '*',
				},
				'require-dev': {
					'lib-composer': '*',
					'composer-runtime-api': '*',
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'php', prevName: 'hhvm' },
					line: 4,
					column: 3,
					endLine: 4,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'lib-composer', prevName: 'composer-runtime-api' },
					line: 9,
					column: 3,
					endLine: 9,
					endColumn: 17,
				},
			],
		},
		{
			name: 'Sorting by package order - intra-prefix ordering',
			code: toJson( {
				require: {
					'php-debug': '*',
					php: '*',
					'ext-bar': '*',
					'ext-foo': '*',
					'ext-baz': '*',
				},
				'require-dev': {
					'foo/bar1': '*',
					'foo/bar10': '*',
					'foo/bar2a': '*',
					'foo/bar20': '*',
					'foo/bar2b': '*',
				},
				conflict: {
					'foo/baz': '*',
					'foo/bar': '*',
				},
				replace: {
					'foo/baz': '*',
					'foo/bar': '*',
				},
				provide: {
					'foo/baz': '*',
					'foo/bar': '*',
				},
				suggest: {
					'foo/baz': '*',
					'foo/bar': '*',
				},
			} ),
			output: toJson( {
				require: {
					php: '*',
					'php-debug': '*',
					'ext-bar': '*',
					'ext-baz': '*',
					'ext-foo': '*',
				},
				'require-dev': {
					'foo/bar1': '*',
					'foo/bar2a': '*',
					'foo/bar2b': '*',
					'foo/bar10': '*',
					'foo/bar20': '*',
				},
				conflict: {
					'foo/bar': '*',
					'foo/baz': '*',
				},
				replace: {
					'foo/bar': '*',
					'foo/baz': '*',
				},
				provide: {
					'foo/bar': '*',
					'foo/baz': '*',
				},
				suggest: {
					'foo/bar': '*',
					'foo/baz': '*',
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'php', prevName: 'php-debug' },
					line: 4,
					column: 3,
					endLine: 4,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'ext-baz', prevName: 'ext-foo' },
					line: 7,
					column: 3,
					endLine: 7,
					endColumn: 12,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/bar2a', prevName: 'foo/bar10' },
					line: 12,
					column: 3,
					endLine: 12,
					endColumn: 14,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/bar2b', prevName: 'foo/bar20' },
					line: 14,
					column: 3,
					endLine: 14,
					endColumn: 14,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/bar', prevName: 'foo/baz' },
					line: 18,
					column: 3,
					endLine: 18,
					endColumn: 12,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/bar', prevName: 'foo/baz' },
					line: 22,
					column: 3,
					endLine: 22,
					endColumn: 12,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/bar', prevName: 'foo/baz' },
					line: 26,
					column: 3,
					endLine: 26,
					endColumn: 12,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/bar', prevName: 'foo/baz' },
					line: 30,
					column: 3,
					endLine: 30,
					endColumn: 12,
				},
			],
		},
		{
			name: 'Sorting by package order - `*` suffix',
			code: toJson( {
				config: {
					'allow-plugins': {
						'foo/*': true,
						'foo/bar': false,
					},
					'preferred-install': {
						'*': 'auto',
						'foo/*': 'dist',
					},
				},
			} ),
			output: toJson( {
				config: {
					'allow-plugins': {
						'foo/bar': false,
						'foo/*': true,
					},
					'preferred-install': {
						'foo/*': 'dist',
						'*': 'auto',
					},
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/bar', prevName: 'foo/*' },
					line: 5,
					column: 4,
					endLine: 5,
					endColumn: 13,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo/*', prevName: '*' },
					line: 9,
					column: 4,
					endLine: 9,
					endColumn: 11,
				},
			],
		},

		{
			name: 'Custom sort rules',
			options: [
				{
					'extra.a': 'natural',
					'extra.b': 'lexicographic',
					'extra.c': { order: [ 'foo', 'bar' ], sort: 'lexicographic' },
				},
			],
			code: toJson( {
				bin: [ 'bin/b.js', 'bin/a.js' ],
				extra: {
					a: { q10: 'q', q2: 'w' },
					b: { x2: 'q', x10: 'w' },
					c: { bar: 1, foo: 2, aaa: 3, b2: 4, b10: 5 },
				},
			} ),
			output: toJson( {
				bin: [ 'bin/a.js', 'bin/b.js' ],
				extra: {
					a: { q2: 'w', q10: 'q' },
					b: { x10: 'w', x2: 'q' },
					c: { foo: 2, bar: 1, aaa: 3, b10: 5, b2: 4 },
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'bin/a.js', prevName: 'bin/b.js' },
					line: 4,
					column: 3,
					endLine: 4,
					endColumn: 13,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 9,
					column: 4,
					endLine: 9,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'x10', prevName: 'x2' },
					line: 13,
					column: 4,
					endLine: 13,
					endColumn: 9,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'foo', prevName: 'bar' },
					line: 17,
					column: 4,
					endLine: 17,
					endColumn: 9,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'b10', prevName: 'b2' },
					line: 20,
					column: 4,
					endLine: 20,
					endColumn: 9,
				},
			],
		},
		{
			name: 'Custom sort rules, disabling some defaults',
			options: [
				{
					bin: 'none',
					extra: 'none',
					'extra.foo': 'natural',
					'extra.bar': 'lexicographic',
				},
			],
			code: toJson( {
				bin: [ 'bin/b.js', 'bin/a.js' ],
				extra: {
					foo: { q10: 'q', q2: 'w' },
					bar: { x2: 'q', x10: 'w' },
				},
			} ),
			output: toJson( {
				bin: [ 'bin/b.js', 'bin/a.js' ],
				extra: {
					foo: { q2: 'w', q10: 'q' },
					bar: { x10: 'w', x2: 'q' },
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 9,
					column: 4,
					endLine: 9,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'x10', prevName: 'x2' },
					line: 13,
					column: 4,
					endLine: 13,
					endColumn: 9,
				},
			],
		},
		{
			name: 'Sort an object in an array',
			options: [
				{
					'extra.1': 'natural',
				},
			],
			code: toJson( {
				extra: [
					{ q10: 'q', q2: 'w' },
					{ q10: 'q', q2: 'w' },
					{ q10: 'q', q2: 'w' },
				],
			} ),
			output: toJson( {
				extra: [
					{ q10: 'q', q2: 'w' },
					{ q2: 'w', q10: 'q' },
					{ q10: 'q', q2: 'w' },
				],
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 9,
					column: 4,
					endLine: 9,
					endColumn: 8,
				},
			],
		},
		{
			name: 'Sort all objects in an object',
			options: [
				{
					'extra.[]': 'natural',
				},
			],
			code: toJson( {
				extra: {
					a: { q10: 'q', q2: 'w' },
					b: { q10: 'q', q2: 'w' },
					c: { q10: 'q', q2: 'w' },
				},
			} ),
			output: toJson( {
				extra: {
					a: { q2: 'w', q10: 'q' },
					b: { q2: 'w', q10: 'q' },
					c: { q2: 'w', q10: 'q' },
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 5,
					column: 4,
					endLine: 5,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 9,
					column: 4,
					endLine: 9,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 13,
					column: 4,
					endLine: 13,
					endColumn: 8,
				},
			],
		},
		{
			name: 'Sort all objects in an array',
			options: [ { 'extra.[]': 'natural' } ],
			code: toJson( {
				extra: [
					{ q10: 'q', q2: 'w' },
					{ q10: 'q', q2: 'w' },
					{ q10: 'q', q2: 'w' },
				],
			} ),
			output: toJson( {
				extra: [
					{ q2: 'w', q10: 'q' },
					{ q2: 'w', q10: 'q' },
					{ q2: 'w', q10: 'q' },
				],
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 5,
					column: 4,
					endLine: 5,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 9,
					column: 4,
					endLine: 9,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 13,
					column: 4,
					endLine: 13,
					endColumn: 8,
				},
			],
		},
		{
			name: 'Sort all objects in an array, overriding one',
			options: [ { 'extra.[]': 'natural', 'extra.1': 'lexicographic' } ],
			code: toJson( {
				extra: [
					{ q10: 'q', q2: 'w', q1: 'e' },
					{ q10: 'q', q2: 'w', q1: 'e' },
					{ q10: 'q', q2: 'w', q1: 'e' },
				],
			} ),
			output: toJson( {
				extra: [
					{ q1: 'e', q2: 'w', q10: 'q' },
					{ q1: 'e', q10: 'q', q2: 'w' },
					{ q1: 'e', q2: 'w', q10: 'q' },
				],
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 5,
					column: 4,
					endLine: 5,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q1', prevName: 'q2' },
					line: 6,
					column: 4,
					endLine: 6,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q1', prevName: 'q2' },
					line: 11,
					column: 4,
					endLine: 11,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q2', prevName: 'q10' },
					line: 15,
					column: 4,
					endLine: 15,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'q1', prevName: 'q2' },
					line: 16,
					column: 4,
					endLine: 16,
					endColumn: 8,
				},
			],
		},

		{
			name: "Sorting an array that's not all strings",
			options: [ { extra: 'none', 'extra.[]': 'natural' } ],
			code: toJson( {
				extra: {
					unsorted: [ 'foo', 'bar', 42, 'quux', 'baz' ],
					'sorted-ish': [ 'bar', 'foo', 42, 'baz', 'quux' ],
				},
			} ),
			output: toJson( {
				extra: {
					unsorted: [ 'bar', 'foo', 42, 'baz', 'quux' ],
					'sorted-ish': [ 'bar', 'foo', 42, 'baz', 'quux' ],
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'bar', prevName: 'foo' },
					line: 5,
					column: 4,
					endLine: 5,
					endColumn: 9,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'baz', prevName: 'quux' },
					line: 8,
					column: 4,
					endLine: 8,
					endColumn: 9,
				},
			],
		},
	],
} );
