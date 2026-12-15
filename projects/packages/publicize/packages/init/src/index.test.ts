import apiFetch from '@wordpress/api-fetch';
import { init } from './index';

jest.mock( '@wordpress/api-fetch', () => jest.fn().mockResolvedValue( {} ) );
jest.mock( '@automattic/jetpack-wp-build-polyfills/src/js/load-i18n-catalogs', () => ( {
	loadI18nCatalogs: jest.fn(),
} ) );

const originalScriptData = window.JetpackScriptData;

afterEach( () => {
	window.JetpackScriptData = originalScriptData;
	jest.clearAllMocks();
} );

it.each( [
	{
		name: 'fetches script data when another dashboard prints an empty array',
		social: [],
		calls: [ [ { path: '/wpcom/v2/publicize/script-data' } ] ],
	},
	{
		name: 'skips the script data request when Social is unavailable',
		social: { unavailable: 'private' },
		calls: [],
	},
] )( '$name', async ( { social, calls } ) => {
	window.JetpackScriptData = { social } as typeof window.JetpackScriptData;

	await init();

	expect( jest.mocked( apiFetch ).mock.calls ).toEqual( calls );
} );
