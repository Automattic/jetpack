import { renderHook } from '@testing-library/react';
import { useStatsSettings } from '../use-stats-settings';

type Site = {
	stats_options?: { admin_bar?: boolean; roles?: string[]; count_roles?: string[] };
	jetpack_premium_analytics_ai_tab?: boolean;
};

const mockSite: {
	stored: Site;
	edits: Site;
	saves: { record: Site; resolve: () => void; reject: ( error: Error ) => void }[];
} = { stored: {}, edits: {}, saves: [] };

/**
 * The site settings with the unsaved edits applied, as core-data's edited record.
 *
 * @return The edited settings.
 */
function mockEdited(): Site {
	return { ...mockSite.stored, ...mockSite.edits };
}

/**
 * Record an edit, as core-data's `editEntityRecord` does.
 *
 * @param patch - The edited settings.
 */
function mockEdit( patch: Site ): void {
	mockSite.edits = { ...mockSite.edits, ...patch };
}

/**
 * Let the queued saves that are free to go reach the site.
 *
 * @return Resolves once they are sent.
 */
function sent(): Promise< void > {
	return new Promise( resolve => setTimeout( resolve ) );
}

jest.mock( '@wordpress/core-data', () => ( {
	store: 'core',
	useEntityRecord: () => ( {
		record: mockSite.stored,
		editedRecord: mockEdited(),
		edit: mockEdit,
		status: 'SUCCESS',
		hasResolved: true,
	} ),
} ) );

jest.mock( '@wordpress/data', () => ( {
	useDispatch: () => ( {
		saveEntityRecord: ( _kind: string, _name: string, record: Site ) =>
			new Promise< void >( ( resolve, reject ) =>
				mockSite.saves.push( { record, resolve, reject } )
			),
	} ),
	useRegistry: () => ( {
		select: () => ( {
			getEntityRecord: () => mockSite.stored,
			getEditedEntityRecord: mockEdited,
		} ),
	} ),
} ) );

describe( 'useStatsSettings', () => {
	beforeEach( () => {
		mockSite.stored = {
			stats_options: { admin_bar: true, roles: [ 'administrator' ], count_roles: [] },
		};
		mockSite.edits = {};
		mockSite.saves = [];
	} );

	it.each( [
		[
			'loads the admin bar setting alone when the site offers only it',
			{ stats_options: { admin_bar: false } },
			[ 'admin_bar' ] as const,
			false,
		],
		[
			'reports an error when the site leaves out a setting it offers',
			{ stats_options: { admin_bar: false } },
			undefined,
			true,
		],
	] )( '%s', ( _title, stored, offered, isError ) => {
		mockSite.stored = stored;

		const { result } = renderHook( () => useStatsSettings( offered ) );

		expect( result.current.isError ).toBe( isError );
	} );

	it( 'reads and saves the AI tab through its own option, outside `stats_options`', async () => {
		mockSite.stored = { ...mockSite.stored, jetpack_premium_analytics_ai_tab: true };
		const { result } = renderHook( () => useStatsSettings( [ 'admin_bar', 'ai_tab' ] ) );
		expect( result.current.settings?.ai_tab ).toBe( true );

		const save = result.current.saveChange( { ai_tab: false } );
		await sent();

		expect( mockSite.saves[ 0 ].record ).toEqual( { jetpack_premium_analytics_ai_tab: false } );
		mockSite.saves[ 0 ].resolve();
		await save;
	} );

	it( 'saves a setting changed back to its stored value while its first save is pending', async () => {
		const { result } = renderHook( () => useStatsSettings() );

		const first = result.current.saveChange( { admin_bar: false } );
		const second = result.current.saveChange( { admin_bar: true } );
		await sent();
		expect( mockSite.saves ).toHaveLength( 1 );
		// The first save's answer becomes the stored settings and drops the edits.
		mockSite.stored = { ...mockSite.stored, ...mockSite.saves[ 0 ].record };
		mockSite.edits = {};
		mockSite.saves[ 0 ].resolve();
		await first;

		expect( mockSite.saves[ 1 ].record.stats_options?.admin_bar ).toBe( true );
		expect( mockEdited().stats_options?.admin_bar ).toBe( true );
		mockSite.saves[ 1 ].resolve();
		await second;
	} );

	it( 'keeps a newer pending edit to the same setting when an earlier save fails', async () => {
		const { result } = renderHook( () => useStatsSettings() );

		const first = result.current.saveChange( { roles: [ 'administrator', 'editor' ] } );
		result.current.saveChange( { roles: [ 'administrator', 'editor', 'author' ] } );
		await sent();
		mockSite.saves[ 0 ].reject( new Error( 'refused' ) );
		await expect( first ).rejects.toThrow( 'refused' );

		expect( mockEdited().stats_options?.roles ).toEqual( [ 'administrator', 'editor', 'author' ] );
	} );

	it( 'waits for a save queued while it waits, past one the site refuses', async () => {
		const { result } = renderHook( () => useStatsSettings() );
		let settled = false;

		result.current.saveChange( { admin_bar: false } ).catch( () => undefined );
		result.current.waitForSaves().then( () => ( settled = true ) );
		result.current.saveChange( { roles: [ 'administrator', 'editor' ] } );
		await sent();
		mockSite.saves[ 0 ].reject( new Error( 'refused' ) );
		await sent();
		expect( settled ).toBe( false );

		mockSite.saves[ 1 ].resolve();
		await sent();
		expect( settled ).toBe( true );
	} );

	it( 'puts back the stored value of a change the site refuses', async () => {
		const { result } = renderHook( () => useStatsSettings() );

		const save = result.current.saveChange( { admin_bar: false } );
		await sent();
		mockSite.saves[ 0 ].reject( new Error( 'refused' ) );
		await expect( save ).rejects.toThrow( 'refused' );

		expect( mockEdited().stats_options?.admin_bar ).toBe( true );
	} );
} );
