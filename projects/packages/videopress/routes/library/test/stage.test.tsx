import analytics from '@automattic/jetpack-analytics';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { StrictMode } from 'react';
import { FREE_TIER_AT_LIMIT_MESSAGE } from '../../../src/dashboard/components/free-tier-notice/constants';
import { makeLibraryItem } from '../../../src/dashboard/test-utils/library-item';
import { makeVideoFile } from '../../../src/dashboard/test-utils/video-file';
import { stage as Stage } from '../stage';
import type { LibraryItem } from '../../../src/dashboard/types/library';
import type { View } from '@wordpress/dataviews';
import type { ReactNode } from 'react';

jest.mock( '../../../src/dashboard/hooks/use-available-license-count', () => ( {
	useAvailableLicenseCount: () => 0,
} ) );

jest.mock( '@automattic/jetpack-analytics', () => ( {
	__esModule: true,
	default: { tracks: { recordEvent: jest.fn() } },
} ) );
const recordEvent = analytics.tracks.recordEvent as jest.Mock;
const getRefusalEvents = () =>
	recordEvent.mock.calls.filter( ( [ event ] ) => event === 'jetpack_videopress_upload_refused' );

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const mockNavigate = jest.fn();
jest.mock( '@wordpress/route', () => ( {
	__esModule: true,
	useNavigate: () => mockNavigate,
} ) );

// The grid itself is not under test; a stand-in marks whether the listing owns
// the viewport and which rows it was handed.
jest.mock( '@wordpress/dataviews', () => ( {
	__esModule: true,
	...jest.requireActual( '@wordpress/dataviews' ),
	DataViews: ( {
		data,
		isLoading,
		view,
		onChangeView,
	}: {
		data: LibraryItem[];
		isLoading: boolean;
		view: View;
		onChangeView: ( next: View ) => void;
	} ) => (
		<>
			<button onClick={ () => onChangeView( { ...view, type: 'table' } ) }>Table view</button>
			<ul data-testid="dataviews" aria-busy={ isLoading }>
				{ data.map( item => (
					<li key={ item.id }>{ item.id }</li>
				) ) }
			</ul>
		</>
	),
} ) );

jest.mock( '../../../src/dashboard/components/dashboard-layout', () => ( {
	__esModule: true,
	default: ( { children, actions }: { children: ReactNode; actions?: ReactNode } ) => (
		<div>
			{ actions }
			{ children }
		</div>
	),
} ) );
jest.mock( '../../../src/dashboard/components/query-client-wrapper', () => ( {
	__esModule: true,
	default: ( { children }: { children: ReactNode } ) => <div>{ children }</div>,
} ) );
jest.mock( '../../../src/client/components/caption-manager-modal/lazy', () => ( {
	__esModule: true,
	default: () => null,
} ) );

let mockLibraryTotal = 3;
let mockItems: LibraryItem[] = [];
let mockIsLoading = false;
let mockIsTotalLoading = false;
let mockIsError = false;
let mockIsTotalError = false;
let mockIsPlaceholderData = false;
const mockUseLibrary = jest.fn();
jest.mock( '../../../src/dashboard/hooks/use-library', () => ( {
	LIBRARY_QUERY_KEY: 'videopress-library',
	isWholeLibraryView: jest.requireActual( '../../../src/dashboard/hooks/use-library' )
		.isWholeLibraryView,
	useLibrary: ( view: View, ...rest: unknown[] ) => {
		mockUseLibrary( view, ...rest );
		return {
			items: mockItems,
			isLoading: view.perPage === 1 ? mockIsTotalLoading : mockIsLoading,
			isPlaceholderData: view.perPage === 1 ? false : mockIsPlaceholderData,
			isError: view.perPage === 1 ? mockIsTotalError : mockIsError,
			error: null,
			paginationInfo: { totalItems: mockLibraryTotal, totalPages: mockLibraryTotal ? 1 : 0 },
			refetch: jest.fn(),
		};
	},
} ) );

let mockQueue: Array< {
	id: string;
	status: string;
	progress: number;
	file: File;
	mediaId?: string;
	detailsError?: boolean;
	isSavingDetails?: boolean;
} > = [];
const mockStartUpload = jest.fn();
jest.mock( '../../../src/dashboard/hooks/use-upload', () => ( {
	useUpload: () => ( {
		uploadQueue: mockQueue,
		startUpload: ( ...args: unknown[] ) => mockStartUpload( ...args ),
		retryUpload: jest.fn(),
		cancelUpload: jest.fn(),
		acknowledgeUpload: jest.fn(),
	} ),
} ) );

jest.mock( '../../../src/dashboard/hooks/use-delete-video', () => ( {
	...jest.requireActual( '../../../src/dashboard/hooks/use-delete-video' ),
	useDeleteVideo: () => ( { mutateAsync: jest.fn() } ),
} ) );
let mockFreeTier: {
	isAtLimit: boolean;
	isIneligible?: boolean;
	isFree: boolean;
	isUnlimited: boolean;
	videoCount: number;
	limit: number;
} = {
	isAtLimit: false,
	isFree: false,
	isUnlimited: true,
	videoCount: 0,
	limit: 1,
};
jest.mock( '../../../src/dashboard/hooks/use-free-tier', () => ( {
	useFreeTier: () => mockFreeTier,
} ) );
jest.mock( '../../../src/dashboard/hooks/use-set-privacy', () => ( {
	useSetPrivacy: () => ( { mutateAsync: jest.fn() } ),
} ) );
jest.mock( '../../../src/dashboard/hooks/use-upload-from-library', () => ( {
	useUploadFromLibrary: () => ( { mutateAsync: jest.fn() } ),
} ) );
const mockUpgradeLocation = jest.fn();
jest.mock( '../../../src/dashboard/hooks/use-videopress-upgrade', () => ( {
	useVideoPressUpgrade: ( location: string ) => () => mockUpgradeLocation( location ),
} ) );
let mockViewSearch = '';
jest.mock( '../../../src/dashboard/hooks/use-persisted-view', () => ( {
	usePersistedView: ( fallback: View ) => [
		mockViewSearch ? { ...fallback, search: mockViewSearch } : fallback,
		jest.fn(),
	],
} ) );
jest.mock( '@automattic/jetpack-connection/use-connection-error-notice', () => ( {
	__esModule: true,
	default: () => ( { hasConnectionError: false } ),
	ConnectionError: () => null,
} ) );

jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );
jest.mock( '@wordpress/data', () => ( {
	combineReducers: jest.fn( reducers => reducers ),
	createReduxStore: jest.fn( () => ( { name: 'mock-store' } ) ),
	createSelector: jest.fn( selector => selector ),
	register: jest.fn(),
	select: jest.fn( () => ( {} ) ),
	dispatch: jest.fn( () => ( {} ) ),
	useSelect: jest.fn( () => ( {} ) ),
	useRegistry: jest.fn( () => ( { select: jest.fn(), dispatch: jest.fn() } ) ),
	useDispatch: () => ( {
		createSuccessNotice: jest.fn(),
		createErrorNotice: jest.fn(),
		createInfoNotice: jest.fn(),
	} ),
} ) );

describe( 'library stage empty state', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockItems = [];
		mockQueue = [];
		mockLibraryTotal = 3;
		mockIsLoading = false;
		mockIsTotalLoading = false;
		mockIsError = false;
		mockIsTotalError = false;
		mockIsPlaceholderData = false;
		mockViewSearch = '';
		mockFreeTier = { isAtLimit: false, isFree: false, isUnlimited: true, videoCount: 0, limit: 1 };
	} );

	it( 'records an actual view change once without tracking initial render or repeated selection', async () => {
		const user = userEvent.setup();
		render(
			<StrictMode>
				<Stage />
			</StrictMode>
		);
		expect( analytics.tracks.recordEvent ).not.toHaveBeenCalled();
		await user.click( screen.getByRole( 'button', { name: 'Table view' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Table view' } ) );
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledTimes( 1 );
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_videopress_library_interaction',
			{ interaction: 'view', view_type: 'table' }
		);
	} );

	it.each( [
		[ 'both requests are pending', true, true ],
		[ 'the count finishes first', true, false ],
		[ 'the listing finishes first', false, true ],
	] )( 'keeps a searched view loading when %s', ( _label, listingLoading, countLoading ) => {
		mockViewSearch = 'cat';
		mockLibraryTotal = 0;
		mockIsLoading = listingLoading;
		mockIsTotalLoading = countLoading;

		const { rerender } = render( <Stage /> );

		expect( screen.getByTestId( 'dataviews' ) ).toHaveAttribute( 'aria-busy', 'true' );
		expect( screen.queryByText( 'Upload your first video' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Upload video' } ) ).toBeInTheDocument();

		mockIsLoading = false;
		mockIsTotalLoading = false;
		rerender( <Stage /> );

		expect( screen.getByText( 'Upload your first video' ) ).toBeInTheDocument();
	} );

	it( 'shows fetched videos without waiting for the count', () => {
		mockViewSearch = 'cat';
		mockLibraryTotal = 0;
		mockIsTotalLoading = true;
		mockItems = [ makeLibraryItem() ];

		render( <Stage /> );

		expect( screen.getByTestId( 'dataviews' ) ).toHaveAttribute( 'aria-busy', 'false' );
		expect( screen.queryByText( 'Upload your first video' ) ).not.toBeInTheDocument();
	} );

	it( 'does not treat a failed count as an empty library', () => {
		mockViewSearch = 'cat';
		mockLibraryTotal = 0;
		mockIsTotalError = true;

		render( <Stage /> );

		expect( screen.getByTestId( 'dataviews' ) ).toHaveAttribute( 'aria-busy', 'false' );
		expect( screen.queryByText( 'Upload your first video' ) ).not.toBeInTheDocument();
	} );

	it.each( [
		[ 'skips the count request for an unfiltered view', '', false ],
		[ 'requests the count for a searched view', 'cat', true ],
	] )( '%s', ( _label, search, countEnabled ) => {
		mockViewSearch = search;

		render( <Stage /> );

		expect( mockUseLibrary ).toHaveBeenCalledWith( expect.objectContaining( { perPage: 1 } ), {
			poll: false,
			enabled: countEnabled,
		} );
	} );

	it( 'keeps the listing while a placeholder still holds the previous view’s empty total', () => {
		mockLibraryTotal = 0;
		mockIsPlaceholderData = true;

		render( <Stage /> );

		expect( screen.queryByText( 'Upload your first video' ) ).not.toBeInTheDocument();
		expect( screen.getByTestId( 'dataviews' ) ).toHaveAttribute( 'aria-busy', 'true' );
	} );

	it( 'renders the upload dropzone instead of the grid when the library is empty', () => {
		mockLibraryTotal = 0;

		render( <Stage /> );

		expect( screen.getByText( 'Upload your first video' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Drag and drop your videos here' ) ).toBeInTheDocument();
		expect( screen.queryByTestId( 'dataviews' ) ).not.toBeInTheDocument();
		// The dropzone is the upload affordance here; the header must not
		// offer a second button for the same action.
		expect( screen.queryByRole( 'button', { name: 'Upload video' } ) ).not.toBeInTheDocument();
	} );

	it( 'keeps the listing while videos exist', () => {
		render( <Stage /> );

		expect( screen.queryByText( 'Upload your first video' ) ).not.toBeInTheDocument();
		expect( screen.getByTestId( 'dataviews' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Upload video' } ) ).toBeInTheDocument();
	} );

	it( 'hands the surface to the listing the moment an upload is queued', () => {
		// The listing splices in-flight queue rows in at the top, so it owns
		// the viewport as soon as anything is uploading — even though the
		// persisted count still reads zero.
		mockLibraryTotal = 0;
		mockQueue = [
			{ id: 'q1', status: 'uploading', progress: 0.4, file: makeVideoFile( 'a.mp4' ) },
		];

		render( <Stage /> );

		expect( screen.queryByText( 'Upload your first video' ) ).not.toBeInTheDocument();
		expect( screen.getByTestId( 'dataviews' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Upload video' } ) ).toBeInTheDocument();
	} );

	it( 'never masks a failed listing request with the empty state', () => {
		// A failed count/listing read is indistinguishable from an empty
		// library by numbers alone; the error surface must win.
		mockLibraryTotal = 0;
		mockIsError = true;

		render( <Stage /> );

		expect( screen.queryByText( 'Upload your first video' ) ).not.toBeInTheDocument();
		expect( screen.getByText( 'We couldn’t load your video library.' ) ).toBeInTheDocument();
	} );

	it( 'offers a single-file picker on the capped free tier', () => {
		mockLibraryTotal = 0;
		mockFreeTier = { isAtLimit: false, isFree: true, isUnlimited: false, videoCount: 0, limit: 1 };

		render( <Stage /> );

		// The dropzone's copy follows `allowMultiple`, which follows the plan.
		expect( screen.getByText( 'Drag and drop your video here' ) ).toBeInTheDocument();
	} );

	it( 'offers a multi-file picker on a free tier that hosts several videos', () => {
		mockLibraryTotal = 0;
		mockFreeTier = { isAtLimit: false, isFree: true, isUnlimited: false, videoCount: 0, limit: 5 };

		render( <Stage /> );

		expect( screen.getByText( 'Drag and drop your videos here' ) ).toBeInTheDocument();
		expect( screen.queryByText( /^Add one video\./ ) ).not.toBeInTheDocument();
	} );

	it( 'says the plan lacks VideoPress, not the free limit, on an ineligible empty library', async () => {
		mockLibraryTotal = 0;
		mockFreeTier = {
			isAtLimit: false,
			isIneligible: true,
			isFree: true,
			isUnlimited: false,
			videoCount: 0,
			limit: 5,
		};
		render( <Stage /> );
		expect(
			screen.getByText( 'VideoPress isn’t included in your plan. Upgrade to add videos.' )
		).toBeInTheDocument();
		expect( screen.queryByText( FREE_TIER_AT_LIMIT_MESSAGE ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Select videos to upload' } ) ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
	} );

	it( 'attributes the at-limit library notice to the library', async () => {
		const user = userEvent.setup();
		mockFreeTier = { isAtLimit: true, isFree: true, isUnlimited: false, videoCount: 1, limit: 1 };
		render( <Stage /> );
		await user.click( screen.getByRole( 'link', { name: 'Upgrade' } ) );
		expect( mockUpgradeLocation ).toHaveBeenCalledTimes( 1 );
		expect( mockUpgradeLocation ).toHaveBeenCalledWith( 'library_at_limit' );
	} );

	it( 'records an empty-library picker refusal once without claiming selected files', async () => {
		mockLibraryTotal = 0;
		mockFreeTier = { isAtLimit: true, isFree: true, isUnlimited: false, videoCount: 1, limit: 1 };
		render( <Stage /> );
		await userEvent.click( screen.getByRole( 'button', { name: 'Select a video to upload' } ) );
		expect( getRefusalEvents() ).toEqual( [
			[
				'jetpack_videopress_upload_refused',
				{
					location: 'library_dropzone',
					reason: 'plan_limit',
					files_known: false,
				},
			],
		] );
		expect( mockStartUpload ).not.toHaveBeenCalled();
	} );

	it( 'records a rejected empty-library drop without passing it to intake', async () => {
		mockLibraryTotal = 0;
		mockFreeTier = { isAtLimit: true, isFree: true, isUnlimited: false, videoCount: 1, limit: 1 };
		render( <Stage /> );
		fireEvent.drop( screen.getByText( 'Drag and drop your video here' ), {
			dataTransfer: { files: [ makeVideoFile( 'a.mp4' ) ] },
		} );
		await waitFor( () =>
			expect( getRefusalEvents() ).toEqual( [
				[
					'jetpack_videopress_upload_refused',
					{
						location: 'library_dropzone',
						reason: 'plan_limit',
						files_known: true,
						attempted_files: 1,
						skipped_files: 1,
					},
				],
			] )
		);
		expect( mockStartUpload ).not.toHaveBeenCalled();
	} );
} );

describe( 'library stage upload hand-off', () => {
	const renderedRowIds = () =>
		within( screen.getByTestId( 'dataviews' ) )
			.queryAllByRole( 'listitem' )
			.map( row => row.textContent );

	beforeEach( () => {
		jest.clearAllMocks();
		mockLibraryTotal = 1;
		mockIsLoading = false;
		mockIsTotalLoading = false;
		mockIsError = false;
		mockIsTotalError = false;
		mockItems = [ makeLibraryItem( { id: '7' } ) ];
		mockQueue = [];
		mockFreeTier = { isAtLimit: false, isFree: false, isUnlimited: true, videoCount: 0, limit: 1 };
	} );

	it.each( [ 1, 2 ] )(
		'handles a selection of %d videos without stealing focus for a batch',
		async count => {
			mockStartUpload.mockImplementation( ( file: File ) => `upload-${ file.name }` );
			render( <Stage /> );
			const files = Array.from( { length: count }, ( _, index ) =>
				makeVideoFile( `${ index }.mp4` )
			);
			await userEvent.upload( screen.getByLabelText( 'Choose videos' ), files );
			expect( mockStartUpload ).toHaveBeenCalledTimes( count );
			expect( mockNavigate.mock.calls ).toEqual(
				count === 1 ? [ [ { href: '/video/upload-0.mp4' } ] ] : []
			);
		}
	);

	it( 'queues every video dropped onto an empty library without navigating away', async () => {
		mockLibraryTotal = 0;
		mockItems = [];
		render( <Stage /> );
		const files = [ makeVideoFile( 'a.mp4' ), makeVideoFile( 'b.mp4' ) ];
		fireEvent.drop( screen.getByText( 'Drag and drop your videos here' ), {
			dataTransfer: { files },
		} );
		await waitFor( () => expect( mockStartUpload ).toHaveBeenCalledTimes( 2 ) );
		expect( mockStartUpload.mock.calls ).toEqual( [
			[ files[ 0 ], { isFree: false, videoCountBefore: undefined } ],
			[ files[ 1 ], { isFree: false, videoCountBefore: undefined } ],
		] );
		expect( mockNavigate ).not.toHaveBeenCalled();
	} );

	it( 'keeps a details-save failure visible when the attachment reaches the library', () => {
		mockQueue = [
			{
				id: 'upload-draft',
				status: 'success',
				progress: 1,
				mediaId: '101',
				file: makeVideoFile( 'a.mp4' ),
				detailsError: true,
			},
		];
		mockItems = [ makeLibraryItem( { id: '101' } ) ];
		render( <Stage /> );
		expect( renderedRowIds() ).toEqual( [ 'upload-draft' ] );
	} );

	it.each( [
		[ 'keeps polling while bytes are still being sent', 0.5, true ],
		[ 'holds off polling once every byte is sent and the server is finishing up', 1, false ],
	] )( '%s', ( _label, progress, poll ) => {
		mockQueue = [ { id: 'q1', status: 'uploading', progress, file: makeVideoFile( 'a.mp4' ) } ];

		render( <Stage /> );

		expect( mockUseLibrary ).toHaveBeenCalledWith( expect.objectContaining( { perPage: 12 } ), {
			poll,
		} );
	} );

	it( 'keeps a finished upload’s row until the listing has its attachment, then shows only that', () => {
		mockQueue = [
			{
				id: 'q1',
				status: 'success',
				progress: 1,
				mediaId: '101',
				file: makeVideoFile( 'a.mp4' ),
			},
		];

		const { rerender } = render( <Stage /> );
		expect( renderedRowIds() ).toEqual( [ 'q1', '7' ] );

		mockItems = [ makeLibraryItem( { id: '101', isProcessing: true } ), ...mockItems ];
		rerender( <Stage /> );
		expect( renderedRowIds() ).toEqual( [ '101', '7' ] );
	} );
} );
