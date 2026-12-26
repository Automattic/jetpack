import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import VideoPressEdit from '../edit';

jest.mock( '..', () => ( { title: 'VideoPress', description: 'Video' } ) );
jest.mock( '@automattic/jetpack-connection', () => ( {} ) );
jest.mock( '@automattic/jetpack-shared-extension-utils', () => ( {
	useAnalytics: () => ( { tracks: {} } ),
} ) );
jest.mock( '../../../../lib/connection', () => ( {
	isStandaloneActive: () => true,
	isSiteConnected: () => true,
	isVideoPressActive: () => true,
	isVideoPressModuleActive: () => true,
} ) );
jest.mock( '@wordpress/block-editor', () => ( {
	store: 'block-editor',
	useBlockProps: () => ( {} ),
	BlockControls: ( { children } ) => children,
	BlockIcon: () => null,
	InspectorControls: ( { children } ) => children,
} ) );
jest.mock( '@wordpress/blocks', () => ( {} ) );
jest.mock( '@wordpress/components', () => ( {
	withNotices: component => component,
	Placeholder: ( { children } ) => <div>{ children }</div>,
	Spinner: () => null,
	ToolbarButton: ( { label, onClick } ) => <button onClick={ onClick }>{ label }</button>,
	PanelBody: () => null,
	ToggleControl: () => null,
} ) );
const mockInvalidateResolution = jest.fn();
jest.mock( '@wordpress/data', () => ( {
	useDispatch: () => ( { invalidateResolution: mockInvalidateResolution } ),
} ) );
jest.mock( '@wordpress/core-data', () => ( { store: 'core' } ) );
let mockPreviewHtml: string | null = '<iframe />';
jest.mock( '../../../hooks/use-preview', () => ( {
	usePreview: () => ( { preview: { html: mockPreviewHtml }, isRequestingEmbedPreview: false } ),
} ) );
const mockSetAttributesToSync = jest.fn();
const mockForceInitialState = jest.fn();
let mockSharing = {};
jest.mock( '../../../hooks/use-sync-media', () => ( {
	useSyncMedia: () => ( {
		videoData: {},
		setAttributesToSync: mockSetAttributesToSync,
		chaptersDescription: 'Loaded',
		forceInitialState: mockForceInitialState,
		...mockSharing,
	} ),
} ) );
jest.mock( '../components/banner/connect-banner', () => () => null );
jest.mock( '../components/chapters-control', () => ( { setAttributes, description } ) => (
	<button onClick={ () => setAttributes( { description: 'Saved' } ) }>
		{ `Manage chapters from ${ description }` }
	</button>
) );
jest.mock( '../components/color-panel', () => () => null );
jest.mock( '../components/details-panel', () => ( { setAttributes } ) => (
	<button onClick={ () => setAttributes( { title: 'Typed' } ) }>Details</button>
) );
jest.mock( '../components/playback-panel', () => () => null );
jest.mock( '../components/poster-image-block-control', () => () => null );
jest.mock( '../components/poster-panel', () => () => null );
jest.mock( '../components/privacy-and-rating-panel', () => ( { setAttributes } ) => (
	<button onClick={ () => setAttributes( { rating: 'G' } ) }>Privacy and rating</button>
) );
jest.mock( '../components/replace-control', () => () => null );
jest.mock( '../components/tracks-control', () => () => null );
jest.mock( '../components/videopress-uploader', () => () => <p>Video uploader</p> );
jest.mock( '../../../../components/trim-cut-modal/lazy', () => ( {
	__esModule: true,
	default: ( { onProcessed } ) => <button onClick={ onProcessed }>Finish processing</button>,
} ) );
jest.mock( '../components/player', () => ( {
	__esModule: true,
	default: () => <iframe title="Video preview" />,
} ) );

afterEach( () => {
	mockSetAttributesToSync.mockClear();
	mockForceInitialState.mockClear();
	delete window.videoPressEditorState;
	mockPreviewHtml = '<iframe />';
	mockSharing = {};
	mockInvalidateResolution.mockClear();
	jest.useRealTimers();
} );

it( 'reloads the player after processing even when the GUID and embed markup have not changed', async () => {
	window.videoPressEditorState = { trimCutEnabled: true } as Window[ 'videoPressEditorState' ];
	const user = userEvent.setup();
	const setAttributes = jest.fn();
	render(
		<VideoPressEdit
			attributes={ {
				guid: 'clip123',
				id: 42,
				cacheHtml: '<iframe />',
				posterData: { previewOnHover: true },
			} }
			setAttributes={ setAttributes }
			isSelected
			clientId="video-block"
		/>
	);
	const originalPlayer = screen.getByTitle( 'Video preview' );
	await user.click( screen.getByRole( 'button', { name: 'Trim & cut' } ) );
	expect( screen.getByTitle( 'Video preview' ) ).toBe( originalPlayer );
	await user.click( screen.getByRole( 'button', { name: 'Finish processing' } ) );
	expect( screen.getByTitle( 'Video preview' ) ).not.toBe( originalPlayer );
	expect( originalPlayer ).not.toBeInTheDocument();
	expect( mockInvalidateResolution ).toHaveBeenCalledWith( 'getEmbedPreview', [
		expect.stringContaining( 'autoPlay=true' ),
	] );
	expect( setAttributes ).not.toHaveBeenCalled();
} );

it( 'restarts the preview attempts on Try again and returns to the uploader on Choose another video', async () => {
	jest.useFakeTimers();
	mockPreviewHtml = null;
	const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
	const setAttributes = jest.fn();
	render(
		<VideoPressEdit
			attributes={ { guid: 'clip123', id: 42, posterData: {} } }
			setAttributes={ setAttributes }
			isSelected
			clientId="video-block"
		/>
	);
	const exhaustAttempts = async () => {
		for ( let i = 0; i < 10; i++ ) {
			await act( async () => jest.advanceTimersByTime( 2000 ) );
		}
	};

	await exhaustAttempts();
	await user.click( screen.getByRole( 'button', { name: 'Try again' } ) );
	expect( screen.getByText( 'Generating preview…' ) ).toBeInTheDocument();

	await exhaustAttempts();
	await user.click( screen.getByRole( 'button', { name: 'Choose another video' } ) );
	expect( screen.getByText( 'Video uploader' ) ).toBeInTheDocument();
	expect( setAttributes ).toHaveBeenCalledWith( expect.objectContaining( { guid: undefined } ) );
} );

describe( 'a video without a preview', () => {
	const renderAndWait = async () => {
		jest.useFakeTimers();
		mockPreviewHtml = null;
		render(
			<VideoPressEdit
				attributes={ { guid: 'clip123', posterData: {} } }
				setAttributes={ jest.fn() }
				isSelected
				clientId="video-block"
			/>
		);
		await act( async () => jest.advanceTimersByTime( 2000 ) );
	};

	it( 'says sharing is off when another site’s video has it off, and stops asking', async () => {
		mockSharing = { videoData: { display_embed: false }, videoBelongToSite: false };
		await renderAndWait();

		expect( screen.getByText( 'Sharing is turned off for this video' ) ).toBeInTheDocument();
		expect( mockInvalidateResolution ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'the video is from this site', { display_embed: false }, true ],
		[ 'the owner is not known', { display_embed: false }, null ],
		[ 'sharing is on', { display_embed: true }, false ],
		[ 'its details have not arrived', {}, false ],
	] )( 'keeps asking when %s', async ( _, videoData, videoBelongToSite ) => {
		mockSharing = { videoData, videoBelongToSite };
		await renderAndWait();

		expect( screen.getByText( 'Generating preview…' ) ).toBeInTheDocument();
		expect( mockInvalidateResolution ).toHaveBeenCalled();
	} );
} );

it.each( [ 'Details', 'Privacy and rating' ] )(
	'routes %s panel edits through the save sync',
	async panel => {
		const setAttributes = jest.fn();
		render(
			<VideoPressEdit
				attributes={ { guid: 'clip123', id: 42, cacheHtml: '<iframe />', posterData: {} } }
				setAttributes={ setAttributes }
				isSelected
				clientId="video-block"
			/>
		);

		await userEvent.click( screen.getByRole( 'button', { name: panel } ) );

		expect( mockSetAttributesToSync ).toHaveBeenCalledTimes( 1 );
		expect( setAttributes ).not.toHaveBeenCalled();
	}
);

it( 'starts the chapter manager from the save sync description and keeps its save as loaded', async () => {
	const setAttributes = jest.fn();
	render(
		<VideoPressEdit
			attributes={ { guid: 'clip123', id: 42, cacheHtml: '<iframe />', posterData: {} } }
			setAttributes={ setAttributes }
			isSelected
			clientId="video-block"
		/>
	);

	await userEvent.click( screen.getByRole( 'button', { name: 'Manage chapters from Loaded' } ) );

	expect( setAttributes ).toHaveBeenCalledWith( { description: 'Saved' } );
	expect( mockForceInitialState ).toHaveBeenCalledWith( { description: 'Saved' } );
} );
