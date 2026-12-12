/**
 * Mock for `@wordpress/api-fetch` used in Jest tests.
 *
 * @package
 */
const apiFetch = Object.assign(
	jest.fn( () => Promise.resolve( {} ) ),
	{ use: jest.fn() }
);
module.exports = apiFetch;
