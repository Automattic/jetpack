import { describe, it } from 'node:test';
import json from '@eslint/json';
import { RuleTester } from 'eslint';
export { RuleTester } from 'eslint';

RuleTester.describe = describe;
RuleTester.it = it;
RuleTester.setDefaultConfig( {
	// Must use at least ecmaVersion 2015 because that's when `const` variables were introduced.
	languageOptions: { ecmaVersion: 2015 },
	plugins: { json },
} );

export const ruleTester = new RuleTester();

const originalRun = ruleTester.run;

const defaultProps = {
	filename: 'composer.json',
	language: 'json/json',
};
ruleTester.run = ( name, rule, tests ) => {
	originalRun.call( ruleTester, name, rule, {
		assertionOptions: {
			requireData: true,
			requireMessage: true,
		},
		invalid: tests.invalid?.map( test => ( {
			...defaultProps,
			...test,
		} ) ),
		valid: tests.valid?.map( test => ( {
			...defaultProps,
			...test,
		} ) ),
	} );
};

/**
 * Wrapper for `JSON.stringify`.
 *
 * @param {*} value - The value to convert to a JSON string.
 * @return {string} JSON string, pretty-printed with tabs.
 */
export function toJson( value ) {
	return JSON.stringify( value, null, '\t' );
}
