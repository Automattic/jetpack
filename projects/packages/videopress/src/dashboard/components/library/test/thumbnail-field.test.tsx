import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
	useIsVideoUnavailable,
	useProcessingProgress,
} from '../../../hooks/use-processing-progress';
import { makeLibraryItem as item } from '../../../test-utils/library-item';
import { setSimpleSite, unsetSimpleSite } from '../../../test-utils/simple-site';
import { libraryFields } from '../fields';
import ThumbnailField from '../thumbnail-field';
import { UploadActionsProvider, type UploadActions } from '../upload-actions-context';
import type { LibraryItem } from '../../../types/library';
import type { Field } from '@wordpress/dataviews';

// Avoid the react-query/apiFetch poster request; the poster URL is irrelevant here.
jest.mock( '../../../hooks/use-poster-url', () => ( {
	usePosterUrl: jest.fn( () => null ),
} ) );

// Avoid the socket.io connection; tests drive the returned value directly.
jest.mock( '../../../hooks/use-processing-progress', () => ( {
	useProcessingProgress: jest.fn( () => null ),
	useIsVideoUnavailable: jest.fn( () => false ),
} ) );

const makeActions = ( overrides: Partial< UploadActions > = {} ): UploadActions => ( {
	promoteLocal: jest.fn(),
	cancelUpload: jest.fn(),
	retryUpload: jest.fn(),
	openVideoDetails: jest.fn(),
	...overrides,
} );

const renderField = ( ui: React.ReactNode, actions: UploadActions ) =>
	render( <UploadActionsProvider value={ actions }>{ ui }</UploadActionsProvider> );

// The cell renders are whatever the exported field declarations provide.
const TitleCellRender = ( libraryFields.find( f => f.id === 'title' ) as Field< LibraryItem > )
	.render as ( args: { item: LibraryItem } ) => React.ReactNode;
const FilenameRender = ( libraryFields.find( f => f.id === 'filename' ) as Field< LibraryItem > )
	.render as ( args: { item: LibraryItem } ) => React.ReactNode;

describe( 'ThumbnailField — grid Details access', () => {
	it( 'opens an uploading video from either its title or its thumbnail', async () => {
		const actions = makeActions();
		const upload = item( {
			id: 'upload-1',
			type: 'local',
			title: 'Draft',
			upload: { status: 'uploading', progress: 40 },
		} );
		renderField(
			<>
				<ThumbnailField item={ upload } />
				<TitleCellRender item={ upload } />
			</>,
			actions
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Edit details for Draft' } ) );
		await userEvent.click( screen.getByRole( 'button', { name: 'Draft' } ) );
		expect( jest.mocked( actions.openVideoDetails ).mock.calls ).toEqual( [
			[ 'upload-1' ],
			[ 'upload-1' ],
		] );
		expect( screen.getByText( '40%' ) ).toBeInTheDocument();
	} );

	it( 'renders an "Edit details" button that opens details for an idle VideoPress video', async () => {
		const actions = makeActions();
		renderField( <ThumbnailField item={ item( { id: '7', title: 'Holiday' } ) } />, actions );

		const button = screen.getByRole( 'button', { name: 'Edit details for Holiday' } );
		await userEvent.click( button );

		expect( actions.openVideoDetails ).toHaveBeenCalledWith( '7' );
		expect( actions.openVideoDetails ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows a duration badge when the idle VideoPress video has a duration', () => {
		renderField( <ThumbnailField item={ item( { durationSeconds: 75 } ) } />, makeActions() );
		expect( screen.getByText( '01:15' ) ).toBeInTheDocument();
	} );

	it( 'does not render the open-details button for a local video, and offers Upload on every host', async () => {
		const actions = makeActions();
		const { unmount } = renderField(
			<ThumbnailField item={ item( { id: '9', type: 'local' } ) } />,
			actions
		);

		expect( screen.queryByRole( 'button', { name: /Edit details/ } ) ).not.toBeInTheDocument();

		await userEvent.click( screen.getByRole( 'button', { name: 'Upload to VideoPress' } ) );
		expect( actions.promoteLocal ).toHaveBeenCalledWith( '9' );
		unmount();

		// On WordPress.com Simple too: the button used to be gated off there
		// while only the unreachable videopress/v1 walker existed (VIDP-300).
		setSimpleSite();
		try {
			renderField( <ThumbnailField item={ item( { id: '9', type: 'local' } ) } />, actions );
			await userEvent.click( screen.getByRole( 'button', { name: 'Upload to VideoPress' } ) );
			expect( actions.promoteLocal ).toHaveBeenCalledTimes( 2 );
		} finally {
			unsetSimpleSite();
		}
	} );

	it( 'cancels an upload that is still sending bytes, but not one that is finishing', async () => {
		const actions = makeActions();
		const { unmount } = renderField(
			<ThumbnailField
				item={ item( {
					id: 'upload-9',
					type: 'local',
					upload: { status: 'uploading', progress: 30 },
				} ) }
			/>,
			actions
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
		expect( actions.cancelUpload ).toHaveBeenCalledWith( 'upload-9' );
		unmount();

		renderField(
			<ThumbnailField
				item={ item( {
					id: 'upload-10',
					type: 'local',
					upload: { status: 'uploading', progress: 100 },
				} ) }
			/>,
			actions
		);
		expect( screen.queryByRole( 'button', { name: 'Cancel' } ) ).not.toBeInTheDocument();
	} );

	it( 'offers Retry for a failed upload', async () => {
		const actions = makeActions();
		renderField(
			<ThumbnailField
				item={ item( { id: '5', type: 'local', upload: { status: 'failed', progress: 0 } } ) }
			/>,
			actions
		);

		await userEvent.click( screen.getByRole( 'button', { name: 'Retry' } ) );
		expect( actions.retryUpload ).toHaveBeenCalledWith( '5' );
	} );

	it( 'shows the Jetpack connection cause alongside the failure summary', () => {
		renderField(
			<ThumbnailField
				item={ item( {
					type: 'local',
					upload: { status: 'failed', progress: 0, failureReason: 'connection' },
				} ) }
			/>,
			makeActions()
		);

		expect( screen.getByText( 'Upload failed' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Jetpack connection issue' ) ).toBeInTheDocument();
	} );

	it( 'offers a details retry without claiming the video upload failed', async () => {
		const actions = makeActions();
		renderField(
			<ThumbnailField
				item={ item( {
					id: 'upload-1',
					type: 'local',
					upload: { status: 'failed', progress: 100, failureReason: 'details' },
				} ) }
			/>,
			actions
		);

		expect( screen.getByText( 'Details weren’t saved' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Upload failed' ) ).not.toBeInTheDocument();
		await userEvent.setup().click( screen.getByRole( 'button', { name: 'Retry' } ) );
		expect( actions.retryUpload ).toHaveBeenCalledWith( 'upload-1' );
	} );

	it( 'leaves the summary alone for a failure attributed to nothing in particular', () => {
		renderField(
			<ThumbnailField
				item={ item( {
					type: 'local',
					upload: { status: 'failed', progress: 0, failureReason: 'other' },
				} ) }
			/>,
			makeActions()
		);

		expect( screen.getByText( 'Upload failed' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'Jetpack connection issue' ) ).not.toBeInTheDocument();
	} );

	it( 'does not render the open-details button while uploading', () => {
		renderField(
			<ThumbnailField item={ item( { upload: { status: 'uploading', progress: 40 } } ) } />,
			makeActions()
		);
		expect( screen.queryByRole( 'button', { name: /Edit details/ } ) ).not.toBeInTheDocument();
		expect( screen.getByText( '40%' ) ).toBeInTheDocument();
	} );

	it( 'shows live upload progress while promoting a local video to VideoPress', () => {
		renderField(
			<ThumbnailField
				item={ item( { type: 'local', upload: { status: 'promoting', progress: 60 } } ) }
			/>,
			makeActions()
		);
		expect( screen.getByText( '60%' ) ).toBeInTheDocument();
		expect(
			screen.queryByRole( 'button', { name: 'Upload to VideoPress' } )
		).not.toBeInTheDocument();
	} );

	it( 'shows a Deleting… overlay and removes the open-details button while deleting', () => {
		renderField(
			<ThumbnailField item={ item( { upload: { status: 'deleting', progress: 0 } } ) } />,
			makeActions()
		);
		expect( screen.getByText( 'Deleting…' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: /Edit details/ } ) ).not.toBeInTheDocument();
	} );
} );

describe( 'ThumbnailField — processing overlay', () => {
	const mockedUseProcessingProgress = useProcessingProgress as jest.Mock;

	afterEach( () => {
		mockedUseProcessingProgress.mockReturnValue( null );
	} );

	it( 'subscribes to progress for a processing VideoPress video', () => {
		renderField(
			<ThumbnailField item={ item( { guid: 'abc123', isProcessing: true } ) } />,
			makeActions()
		);
		expect( mockedUseProcessingProgress ).toHaveBeenCalledWith( 'abc123', false, true );
	} );

	it( 'shows the plain Processing label before the first progress event', () => {
		renderField( <ThumbnailField item={ item( { isProcessing: true } ) } />, makeActions() );
		expect( screen.getByText( 'Processing' ) ).toBeInTheDocument();
	} );

	it( 'shows the live transcoding percentage once progress is known', () => {
		mockedUseProcessingProgress.mockReturnValue( 42 );
		renderField( <ThumbnailField item={ item( { isProcessing: true } ) } />, makeActions() );
		expect( screen.getByText( 'Processing 42%' ) ).toBeInTheDocument();
	} );
} );

describe( 'TitleCell — promoting pill', () => {
	it( 'shows the live upload percentage while promoting a local video', () => {
		renderField(
			<TitleCellRender
				item={ item( {
					type: 'local',
					title: 'Raw Footage',
					upload: { status: 'promoting', progress: 33 },
				} ) }
			/>,
			makeActions()
		);
		expect( screen.getByText( 'Uploading 33%' ) ).toBeInTheDocument();
	} );
} );

describe( 'TitleCell — processing pill', () => {
	const mockedUseProcessingProgress = useProcessingProgress as jest.Mock;

	afterEach( () => {
		mockedUseProcessingProgress.mockReturnValue( null );
	} );

	it( 'shows the live transcoding percentage in the status pill', () => {
		mockedUseProcessingProgress.mockReturnValue( 87 );
		renderField(
			<TitleCellRender item={ item( { title: 'Fresh upload', isProcessing: true } ) } />,
			makeActions()
		);
		expect( screen.getByText( 'Processing 87%' ) ).toBeInTheDocument();
	} );

	it( 'falls back to the plain Processing pill before the first progress event', () => {
		renderField(
			<TitleCellRender item={ item( { title: 'Fresh upload', isProcessing: true } ) } />,
			makeActions()
		);
		expect( screen.getByText( 'Processing' ) ).toBeInTheDocument();
	} );
} );

describe( 'TitleCell — grid Details access', () => {
	it( 'renders the title as a button that opens details for an idle VideoPress video', async () => {
		const actions = makeActions();
		renderField( <TitleCellRender item={ item( { id: '3', title: 'Launch' } ) } />, actions );

		await userEvent.click( screen.getByRole( 'button', { name: 'Launch' } ) );
		expect( actions.openVideoDetails ).toHaveBeenCalledWith( '3' );
	} );

	it( 'renders the title as plain text (no button) for a local video', () => {
		renderField(
			<TitleCellRender item={ item( { type: 'local', title: 'Raw Footage' } ) } />,
			makeActions()
		);
		expect( screen.getByText( 'Raw Footage' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Raw Footage' } ) ).not.toBeInTheDocument();
	} );

	it( 'renders a Deleting… pill and a non-interactive title while deleting', () => {
		renderField(
			<TitleCellRender
				item={ item( { title: 'Doomed', upload: { status: 'deleting', progress: 0 } } ) }
			/>,
			makeActions()
		);
		expect( screen.getByText( 'Deleting…' ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Doomed' } ) ).not.toBeInTheDocument();
	} );

	it( 'exposes the full title via a title attribute on the clickable variant', () => {
		const longTitle = 'A very long recording title that will be truncated with an ellipsis';
		renderField( <TitleCellRender item={ item( { title: longTitle } ) } />, makeActions() );
		expect( screen.getByRole( 'button', { name: longTitle } ) ).toHaveAttribute(
			'title',
			longTitle
		);
	} );

	it( 'exposes the full title via a title attribute on the plain-text variant', () => {
		const longTitle = 'A very long recording title that will be truncated with an ellipsis';
		renderField(
			<TitleCellRender item={ item( { type: 'local', title: longTitle } ) } />,
			makeActions()
		);
		expect( screen.getByText( longTitle, { selector: 'span' } ) ).toHaveAttribute(
			'title',
			longTitle
		);
	} );

	it( 'exposes the full filename via a title attribute (forwarded through the Text component)', () => {
		const longName = 'a-very-long-filename-that-needs-truncation-in-the-table-layout.mov';
		renderField( <FilenameRender item={ item( { filename: longName } ) } />, makeActions() );
		expect( screen.getByText( longName ) ).toHaveAttribute( 'title', longName );
	} );
} );

it( 'shows failed conversion guidance without an upload retry button', () => {
	renderField(
		<ThumbnailField item={ item( { conversionFailed: true, isProcessing: false } ) } />,
		makeActions()
	);
	expect( screen.getByText( 'Conversion failed' ) ).toBeInTheDocument();
	expect( screen.getByText( 'Delete this video and upload it again.' ) ).toBeInTheDocument();
	expect( screen.queryByRole( 'button', { name: 'Retry' } ) ).not.toBeInTheDocument();
	expect( screen.queryByRole( 'progressbar' ) ).not.toBeInTheDocument();
} );

describe( 'unavailable videos', () => {
	it( 'says so in the thumbnail and the title instead of "Processing"', () => {
		jest.mocked( useIsVideoUnavailable ).mockReturnValue( true );
		const orphan = item( { isProcessing: true } );
		renderField(
			<>
				<ThumbnailField item={ orphan } />
				<TitleCellRender item={ orphan } />
			</>,
			makeActions()
		);
		jest.mocked( useIsVideoUnavailable ).mockReturnValue( false );

		expect( screen.getAllByText( 'Video unavailable' ) ).toHaveLength( 2 );
		expect( screen.queryByText( 'Processing' ) ).not.toBeInTheDocument();
	} );
} );
