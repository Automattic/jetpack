import { isSimpleSite } from '@automattic/jetpack-script-data';
import { act, render, screen, within } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import withMedia from '../with-media';

jest.mock( '@automattic/jetpack-script-data', () => ( { isSimpleSite: jest.fn() } ) );
jest.mock( '@wordpress/api-fetch' );
jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	withSelect: () => Component => props => (
		<Component { ...props } postId={ 1 } existingMedia={ [] } />
	),
} ) );
jest.mock( '../../media-service', () => ( { authenticateMediaSource: jest.fn() } ) );

const items = Array.from( { length: 25 }, ( _, i ) => ( {
	ID: `source-${ i }`,
	guid: { name: `image-${ i }.jpg`, url: `https://example.test/image-${ i }.jpg` },
} ) );
const copyResult = ( { guid } ) => ( { id: guid.name, url: guid.url } );
const copyBatch = ( { data } ) => Promise.resolve( data.media.map( copyResult ) );
const requestedItems = () => apiFetch.mock.calls.flatMap( ( [ { data } ] ) => data.external_ids );

let props;
const Inner = innerProps => {
	props = innerProps;
	return <div data-testid="copying">{ String( innerProps.isCopying ) }</div>;
};
const Source = withMedia( 'google_photos' )( Inner );

const renderSource = ( onSelect, onClose, options = {} ) =>
	render(
		<Source
			multiple
			externalSource={ { label: 'Google Photos' } }
			onSelect={ onSelect }
			onClose={ onClose }
			{ ...options }
		/>
	);

const copy = selection => act( () => props.copyMedia( selection, '/copy', 'google_photos' ) );
const errorNotice = text => within( screen.getByRole( 'dialog' ) ).getByText( text );

const mixedBatch = ( { data } ) =>
	Promise.resolve(
		data.media.map( ( item, index ) =>
			index === 2 ? { errors: { upload_error: [ 'Upload failed.' ] } } : copyResult( item )
		)
	);

describe( 'withMedia copyMedia', () => {
	beforeEach( () => {
		apiFetch.mockReset();
		isSimpleSite.mockReturnValue( false );
	} );

	it( 'copies items in batches and inserts all of them', async () => {
		apiFetch.mockImplementation( copyBatch );
		const onSelect = jest.fn();
		const onClose = jest.fn();
		renderSource( onSelect, onClose );
		await act( () =>
			Promise.all( [
				props.copyMedia( items, '/copy', 'google_photos' ),
				props.copyMedia( items, '/copy', 'google_photos' ),
			] )
		);

		expect( apiFetch.mock.calls.map( ( [ { data } ] ) => data.media.length ) ).toEqual( [
			10, 10, 5,
		] );
		expect( onClose ).toHaveBeenCalledTimes( 1 );
		expect( onSelect ).toHaveBeenCalledWith( items.map( copyResult ) );
	} );

	it.each( [
		[ 0, 9 ],
		[ 1, 19 ],
	] )(
		'counts mixed batch %i correctly and reuses the successful uploads',
		async ( successfulBatches, copiedCount ) => {
			for ( let i = 0; i < successfulBatches; i++ ) {
				apiFetch.mockImplementationOnce( copyBatch );
			}
			apiFetch.mockImplementationOnce( mixedBatch );
			const onSelect = jest.fn();
			const onClose = jest.fn();
			renderSource( onSelect, onClose );
			await copy( items );

			expect( apiFetch ).toHaveBeenCalledTimes( successfulBatches + 1 );
			expect( onSelect ).not.toHaveBeenCalled();
			expect( onClose ).not.toHaveBeenCalled();
			expect( errorNotice( 'Upload failed.' ) ).toBeInTheDocument();
			expect(
				errorNotice(
					`${ copiedCount } of 25 items were added to your media library before the import stopped.`
				)
			).toBeInTheDocument();
			expect( screen.getByTestId( 'copying' ) ).toHaveTextContent( 'false' );

			apiFetch.mockClear();
			apiFetch.mockImplementation( copyBatch );
			await copy( items );
			const failedIndex = successfulBatches * 10 + 2;
			expect( requestedItems() ).toEqual(
				[ items[ failedIndex ], ...items.slice( ( successfulBatches + 1 ) * 10 ) ].map(
					item => item.guid
				)
			);
			expect( onSelect ).toHaveBeenCalledWith( items.map( copyResult ) );
		}
	);

	it( 'reuses confirmed uploads when a later request fails and the selection changes', async () => {
		apiFetch
			.mockImplementationOnce( copyBatch )
			.mockRejectedValueOnce( { code: 'fetch_error', message: 'Upload failed.' } );
		const onSelect = jest.fn();
		const onClose = jest.fn();
		renderSource( onSelect, onClose );
		await copy( items );

		expect(
			errorNotice( '10 of 25 items were added to your media library before the import stopped.' )
		).toBeInTheDocument();
		expect(
			errorNotice(
				'The last request may have added more items. Check your media library before retrying.'
			)
		).toBeInTheDocument();
		apiFetch.mockClear();
		apiFetch.mockImplementation( copyBatch );
		const changedSelection = [ items[ 10 ], items[ 2 ], items[ 11 ] ];
		await copy( changedSelection );
		expect( requestedItems() ).toEqual( [ items[ 10 ].guid, items[ 11 ].guid ] );
		expect( onSelect ).toHaveBeenCalledWith( changedSelection.map( copyResult ) );
	} );

	it( 'copies Simple site items individually and retains confirmed results on retry', async () => {
		isSimpleSite.mockReturnValue( true );
		const simpleCopy = ( { data } ) =>
			Promise.resolve( {
				media: data.external_ids.map( guid => {
					const image = JSON.parse( guid );
					return { ID: image.name, URL: image.url };
				} ),
			} );
		apiFetch.mockImplementationOnce( simpleCopy ).mockResolvedValueOnce( {
			media: [],
			errors: [ { error: 'upload_error', message: 'Upload failed.' } ],
		} );
		const onSelect = jest.fn();
		const onClose = jest.fn();
		renderSource( onSelect, onClose );
		const selection = items
			.slice( 0, 3 )
			.map( item => ( { ...item, guid: JSON.stringify( item.guid ) } ) );
		await copy( selection );
		expect( apiFetch.mock.calls.map( ( [ { data } ] ) => data.media.length ) ).toEqual( [ 1, 1 ] );
		expect(
			errorNotice( '1 of 3 items were added to your media library before the import stopped.' )
		).toBeInTheDocument();

		apiFetch.mockClear();
		apiFetch.mockImplementation( simpleCopy );
		await copy( selection );
		expect( requestedItems() ).toEqual( selection.slice( 1 ).map( item => item.guid ) );
		expect( onSelect ).toHaveBeenCalledWith(
			items.slice( 0, 3 ).map( item => ( { ...copyResult( item ), type: 'image' } ) )
		);
	} );

	it( 'returns a single media object in single-select mode', async () => {
		apiFetch.mockImplementation( copyBatch );
		const onSelect = jest.fn();
		renderSource( onSelect, jest.fn(), { multiple: false } );
		await copy( items.slice( 0, 1 ) );
		expect( onSelect ).toHaveBeenCalledWith( copyResult( items[ 0 ] ) );
	} );
} );
