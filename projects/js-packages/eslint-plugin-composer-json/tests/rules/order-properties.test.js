import { readFileSync } from 'node:fs';
import path from 'node:path';
import orderProperties from '../../src/rules/order-properties.js';
import { ruleTester, toJson } from '../ruleTester.js';

ruleTester.run( orderProperties.meta.name, orderProperties, {
	valid: [
		{
			name: 'Sorted file',
			code: readFileSync( path.join( import.meta.dirname, '../../composer.json' ), 'utf8' ),
		},
		{
			name: 'Empty file',
			code: '{}',
		},
		{
			name: 'Unknown keys',
			code: toJson( {
				name: 'name',
				description: 'description',
				AAA: 'ZZZ',
				BBB1: 'YYY',
				BBB2: 'YYY',
				BBB10: 'YYY',
			} ),
		},
		{
			name: 'Custom order',
			options: [
				{
					order: [ 'B', 'A', 'C' ],
				},
			],
			code: toJson( {
				B: 66,
				A: 65,
				C: 67,
				name: 88,
			} ),
		},
	],
	invalid: [
		{
			name: 'Unsorted file',
			code: toJson( {
				description: 'Rules for consistent composer.json formatting.',
				name: 'automattic/eslint-plugin-composer-json',
				scripts: {
					foo: 'true',
					bar: 'false',
				},
				extra: {
					foo: 1,
					bar: 0,
				},
				type: 'library',
			} ),
			output: toJson( {
				name: 'automattic/eslint-plugin-composer-json',
				description: 'Rules for consistent composer.json formatting.',
				type: 'library',
				extra: {
					foo: 1,
					bar: 0,
				},
				scripts: {
					foo: 'true',
					bar: 'false',
				},
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'name', prevName: 'description' },
					line: 3,
					column: 2,
					endLine: 3,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'extra', prevName: 'scripts' },
					line: 8,
					column: 2,
					endLine: 8,
					endColumn: 9,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'type', prevName: 'extra' },
					line: 12,
					column: 2,
					endLine: 12,
					endColumn: 8,
				},
			],
		},
		{
			name: 'Known and unknown keys',
			code: toJson( {
				BBB: 'YYYY',
				AAA: 'AAAA',
				type: 'library',
				X1: 'ZZZZ',
				X10: 'ZZZZ',
				X2: 'ZZZZ',
			} ),
			output: toJson( {
				type: 'library',
				AAA: 'AAAA',
				BBB: 'YYYY',
				X1: 'ZZZZ',
				X2: 'ZZZZ',
				X10: 'ZZZZ',
			} ),
			errors: [
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'AAA', prevName: 'BBB' },
					line: 3,
					column: 2,
					endLine: 3,
					endColumn: 7,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'type', prevName: 'AAA' },
					line: 4,
					column: 2,
					endLine: 4,
					endColumn: 8,
				},
				{
					messageId: 'incorrectOrder',
					data: { thisName: 'X2', prevName: 'X10' },
					line: 7,
					column: 2,
					endLine: 7,
					endColumn: 6,
				},
			],
		},
	],
} );
