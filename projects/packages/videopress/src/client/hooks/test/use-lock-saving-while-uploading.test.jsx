import { render, renderHook, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { applyFiltersAsync } from '@wordpress/hooks';
import useLockSavingWhileUploading, {
	UPLOAD_IN_PROGRESS_NOTICE_ID,
} from '../use-lock-saving-while-uploading';

const mockEditor = {
	lockPostSaving: jest.fn(),
	unlockPostSaving: jest.fn(),
	lockPostAutosaving: jest.fn(),
	unlockPostAutosaving: jest.fn(),
};
const mockNotices = { createWarningNotice: jest.fn(), removeNotice: jest.fn() };
let mockHasEditorStore = true;

jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );
jest.mock( '@wordpress/data', () => ( {
	useDispatch: store => {
		if ( store === 'core/editor' ) {
			return mockHasEditorStore ? mockEditor : undefined;
		}
		return mockNotices;
	},
	dispatch: () => mockNotices,
} ) );

// Async wrapper: with no filter registered, applyFiltersAsync returns the value synchronously.
const preSavePost = async options => applyFiltersAsync( 'editor.preSavePost', { id: 1 }, options );

// Mirrors core's header buttons, which saving lock marks aria-disabled rather than disabled.
// Clicking the label hits a child of the button.
const clickEditorButton = async ( className, { disabled = true } = {} ) => {
	const { unmount } = render(
		<button className={ className } aria-disabled={ disabled }>
			<span>Save</span>
		</button>
	);
	await userEvent.click( screen.getByText( 'Save' ) );
	unmount();
};
const clickPublishButton = () => clickEditorButton( 'editor-post-publish-button' );

describe( 'useLockSavingWhileUploading', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockHasEditorStore = true;
	} );

	it( 'locks saving and autosaving while uploading and unlocks when done', () => {
		const { rerender } = renderHook(
			( { uploading } ) => useLockSavingWhileUploading( uploading ),
			{
				initialProps: { uploading: true },
			}
		);
		const lockName = mockEditor.lockPostSaving.mock.calls[ 0 ][ 0 ];
		expect( mockEditor.lockPostAutosaving ).toHaveBeenCalledWith( lockName );

		rerender( { uploading: false } );
		expect( mockEditor.unlockPostSaving ).toHaveBeenCalledWith( lockName );
		expect( mockEditor.unlockPostAutosaving ).toHaveBeenCalledWith( lockName );
	} );

	it( 'does not show a notice just because an upload started', () => {
		renderHook( () => useLockSavingWhileUploading( true ) );
		expect( mockNotices.createWarningNotice ).not.toHaveBeenCalled();
	} );

	it( 'shows the notice when a publish button is clicked during the upload', async () => {
		const { unmount } = renderHook( () => useLockSavingWhileUploading( true ) );

		await clickPublishButton();
		expect( mockNotices.createWarningNotice ).toHaveBeenCalledWith( expect.any( String ), {
			id: UPLOAD_IN_PROGRESS_NOTICE_ID,
			isDismissible: false,
		} );

		unmount();
		expect( mockNotices.removeNotice ).toHaveBeenCalledWith( UPLOAD_IN_PROGRESS_NOTICE_ID );

		mockNotices.createWarningNotice.mockClear();
		await clickPublishButton();
		expect( mockNotices.createWarningNotice ).not.toHaveBeenCalled();
	} );

	it.each( [ 'editor-post-publish-panel__toggle', 'editor-post-save-draft' ] )(
		'shows the notice when the disabled %s button is clicked',
		async className => {
			renderHook( () => useLockSavingWhileUploading( true ) );
			await clickEditorButton( className );
			expect( mockNotices.createWarningNotice ).toHaveBeenCalledTimes( 1 );
		}
	);

	it( 'ignores clicks on save buttons that still work', async () => {
		// Older editors leave "Save draft" enabled; the pre-save filter explains that save.
		renderHook( () => useLockSavingWhileUploading( true ) );
		await clickEditorButton( 'editor-post-save-draft', { disabled: false } );
		expect( mockNotices.createWarningNotice ).not.toHaveBeenCalled();
	} );

	it( 'ignores clicks elsewhere in the editor', async () => {
		renderHook( () => useLockSavingWhileUploading( true ) );
		await userEvent.click( document.body );
		expect( mockNotices.createWarningNotice ).not.toHaveBeenCalled();
	} );

	it.each( [ 'Meta', 'Control' ] )( 'shows the notice on the save shortcut (%s+S)', async key => {
		renderHook( () => useLockSavingWhileUploading( true ) );

		await userEvent.keyboard( 's' );
		await userEvent.keyboard( `{${ key }>}{Shift>}s{/Shift}{/${ key }}` );
		expect( mockNotices.createWarningNotice ).not.toHaveBeenCalled();

		await userEvent.keyboard( `{${ key }>}s{/${ key }}` );
		expect( mockNotices.createWarningNotice ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'aborts manual saves but lets autosaves through during the upload', async () => {
		const { unmount } = renderHook( () => useLockSavingWhileUploading( true ) );

		await expect( preSavePost( {} ) ).rejects.toThrow( /finish your video upload/i );
		await expect( preSavePost( { isAutosave: true } ) ).resolves.toEqual( { id: 1 } );

		unmount();
		await expect( preSavePost( {} ) ).resolves.toEqual( { id: 1 } );
		// Clears core's failure notice for the save we blocked.
		expect( mockNotices.removeNotice ).toHaveBeenCalledWith( 'editor-save' );
	} );

	it( 'leaves core save notices alone when no save was blocked', () => {
		const { unmount } = renderHook( () => useLockSavingWhileUploading( true ) );
		unmount();
		expect( mockNotices.removeNotice ).not.toHaveBeenCalledWith( 'editor-save' );
	} );

	it( 'keeps watching save attempts until the last upload is released', async () => {
		const { unmount: unmountFirst } = renderHook( () => useLockSavingWhileUploading( true ) );
		const { unmount: unmountSecond } = renderHook( () => useLockSavingWhileUploading( true ) );
		const [ [ firstLock ], [ secondLock ] ] = mockEditor.lockPostSaving.mock.calls;
		expect( firstLock ).not.toBe( secondLock );

		unmountFirst();
		expect( mockEditor.unlockPostSaving ).toHaveBeenCalledWith( firstLock );
		expect( mockNotices.removeNotice ).not.toHaveBeenCalled();
		await expect( preSavePost( {} ) ).rejects.toThrow();
		await clickPublishButton();
		expect( mockNotices.createWarningNotice ).toHaveBeenCalled();

		unmountSecond();
		expect( mockNotices.removeNotice ).toHaveBeenCalledWith( UPLOAD_IN_PROGRESS_NOTICE_ID );
		await expect( preSavePost( {} ) ).resolves.toEqual( { id: 1 } );
	} );

	it( 'does nothing without the editor store', async () => {
		mockHasEditorStore = false;
		renderHook( () => useLockSavingWhileUploading( true ) );

		await clickPublishButton();
		expect( mockNotices.createWarningNotice ).not.toHaveBeenCalled();
		await expect( preSavePost( {} ) ).resolves.toEqual( { id: 1 } );
	} );
} );
