import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import InterruptedUploads from '..';
import { forgetUploadsOfFile } from '../../../utils/interrupted-uploads';

const mockCreateErrorNotice = jest.fn();
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useDispatch: () => ( { createErrorNotice: mockCreateErrorNotice } ),
} ) );

const win = window as unknown as { JPVIDEOPRESS_INITIAL_STATE?: unknown };
const HOUR = 60 * 60 * 1000;

const makeFile = ( name = 'harbour.mp4', content = 'video' ) =>
	new File( [ content ], name, { type: 'video/mp4', lastModified: 1000 } );

const store = ( file: File, { hoursAgo = 1, siteId = 7, id = 1 } = {} ) => {
	const endpoint = `https://public-api.wordpress.com/rest/v1.1/video-uploads/${ siteId }/`;
	const fingerprint = [ 'tus-br', file.name, file.type, file.size, file.lastModified, endpoint ];
	const key = `tus::${ fingerprint.join( '-' ) }::${ id }`;
	window.localStorage.setItem(
		key,
		JSON.stringify( {
			size: file.size,
			metadata: { filename: file.name, filetype: file.type },
			creationTime: new Date( Date.now() - hoursAgo * HOUR ).toString(),
			uploadUrl: `${ endpoint }some-key`,
		} )
	);
	return key;
};

const choose = async ( file: File ) => {
	await userEvent.click( screen.getByRole( 'button', { name: 'Choose file' } ) );
	await userEvent.upload( screen.getByLabelText( 'Choose the video to resume' ), file );
};

beforeEach( () => {
	window.localStorage.clear();
	win.JPVIDEOPRESS_INITIAL_STATE = { siteData: { id: 7 } };
} );
afterEach( () => {
	delete win.JPVIDEOPRESS_INITIAL_STATE;
	jest.clearAllMocks();
} );

describe( 'InterruptedUploads', () => {
	it( 'names the interrupted upload and resumes it with the same file', async () => {
		store( makeFile() );
		const onResume = jest.fn();
		render( <InterruptedUploads activeFiles={ [] } onResume={ onResume } /> );

		expect( screen.getByText( '“harbour.mp4” didn’t finish uploading' ) ).toBeVisible();
		const file = makeFile();
		await choose( file );
		expect( onResume ).toHaveBeenCalledWith( file );
	} );

	it( 'does not upload a different file by mistake', async () => {
		store( makeFile() );
		const onResume = jest.fn();
		render( <InterruptedUploads activeFiles={ [] } onResume={ onResume } /> );

		await choose( makeFile( 'harbour.mp4', 'another cut' ) );
		expect( onResume ).not.toHaveBeenCalled();
		expect( mockCreateErrorNotice ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'forgets a dismissed upload', async () => {
		const key = store( makeFile() );
		render( <InterruptedUploads activeFiles={ [] } onResume={ jest.fn() } /> );

		await userEvent.click(
			screen.getByRole( 'button', { name: 'Forget the upload of “harbour.mp4”' } )
		);
		expect( screen.queryByText( /didn’t finish/ ) ).not.toBeInTheDocument();
		expect( window.localStorage.getItem( key ) ).toBeNull();
	} );

	it( 'leaves out uploads in progress, of another site, and too old to resume', () => {
		store( makeFile( 'active.mp4' ) );
		store( makeFile( 'other-site.mp4' ), { siteId: 71 } );
		store( makeFile( 'old.mp4' ), { hoursAgo: 13 } );
		window.localStorage.setItem( 'tus::tus-br-broken', '{' );
		const { container } = render(
			<InterruptedUploads activeFiles={ [ makeFile( 'active.mp4' ) ] } onResume={ jest.fn() } />
		);
		expect( container ).toBeEmptyDOMElement();
	} );
} );

it( 'forgets the uploads of one file only', () => {
	const gone = store( makeFile() );
	const kept = store( makeFile( 'other.mp4' ) );
	forgetUploadsOfFile( makeFile() );
	expect( window.localStorage.getItem( gone ) ).toBeNull();
	expect( window.localStorage.getItem( kept ) ).not.toBeNull();
} );
