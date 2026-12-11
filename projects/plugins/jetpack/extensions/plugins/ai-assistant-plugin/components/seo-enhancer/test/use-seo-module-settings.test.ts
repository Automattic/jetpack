import { isSimpleSite } from '@automattic/jetpack-script-data';
import { act, renderHook } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { dispatch, select } from '@wordpress/data';
import { store as noticesStore } from '@wordpress/notices';
import { store } from '../store';
import { useSeoModuleSettings } from '../use-seo-module-settings';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

jest.mock( '@automattic/jetpack-script-data', () => ( {
	isSimpleSite: jest.fn(),
} ) );

jest.mock( '@automattic/jetpack-shared-extension-utils', () => {
	const analytics = { tracks: { recordEvent: jest.fn() } };
	return { useAnalytics: () => analytics };
} );

describe( 'useSeoModuleSettings', () => {
	beforeEach( () => {
		( apiFetch as unknown as jest.Mock ).mockReset();
		dispatch( store ).setIsAutoEnhanceEnabled( false );
	} );

	it.each( [
		[ 'WordPress settings on Simple', true, '/wp/v2/settings', { ai_seo_enhancer_enabled: true } ],
		[ 'the Jetpack module elsewhere', false, 'jetpack/v4/module/seo-tools', { code: 'success' } ],
	] )( 'saves the toggle through %s', async ( _label, isSimple, path, response ) => {
		( isSimpleSite as jest.Mock ).mockReturnValue( isSimple );
		( apiFetch as unknown as jest.Mock ).mockResolvedValue( response );
		const { result } = renderHook( () => useSeoModuleSettings() );

		await act( () => result.current.toggleEnhancer( { placement: 'jetpack-sidebar' } ) );

		expect( apiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( { path, data: { ai_seo_enhancer_enabled: true } } )
		);
		expect( result.current.isEnabled ).toBe( true );
		expect( select( noticesStore ).getNotices() ).toEqual( [
			expect.objectContaining( {
				status: 'success',
				content: 'Auto Generate is on for every post.',
			} ),
		] );
	} );

	it.each( [
		[ 'WordPress settings on Simple ignore the setting', true, () => Promise.resolve( {} ) ],
		[ 'the save fails', false, () => Promise.reject( new Error( 'offline' ) ) ],
	] )( 'puts the setting back and says so when %s', async ( _label, isSimple, respond ) => {
		( isSimpleSite as jest.Mock ).mockReturnValue( isSimple );
		( apiFetch as unknown as jest.Mock ).mockImplementation( respond );
		const { result } = renderHook( () => useSeoModuleSettings() );

		await act( () => result.current.toggleEnhancer( { placement: 'jetpack-sidebar' } ) );

		expect( result.current.isEnabled ).toBe( false );
		expect( select( noticesStore ).getNotices() ).toEqual(
			expect.arrayContaining( [
				expect.objectContaining( {
					status: 'error',
					content: 'Couldn’t change Auto Generate. Please try again.',
				} ),
			] )
		);
	} );

	it( 'shows the new setting while the save is still on its way', async () => {
		( isSimpleSite as jest.Mock ).mockReturnValue( false );
		let finishSave: ( value: unknown ) => void;
		( apiFetch as unknown as jest.Mock ).mockReturnValue(
			new Promise( resolve => ( finishSave = resolve ) )
		);
		const { result } = renderHook( () => useSeoModuleSettings() );

		let saving: Promise< boolean >;
		act( () => {
			saving = result.current.toggleEnhancer( { placement: 'jetpack-sidebar' } );
		} );
		expect( result.current.isEnabled ).toBe( true );

		await act( async () => {
			finishSave( { code: 'success' } );
			await saving;
		} );
		expect( result.current.isEnabled ).toBe( true );
	} );
} );
