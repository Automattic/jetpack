import { renderHook } from '@testing-library/react';
import { useDispatch } from '@wordpress/data';
import { useSaveNotices } from '../use-save-notices';

jest.mock( '@wordpress/data', () => ( {
	...jest.requireActual( '@wordpress/data' ),
	useDispatch: jest.fn(),
} ) );

describe( 'useSaveNotices', () => {
	it.each( [
		[ 'onSaved', { modules: { likes: true } }, 'Likes turned on.' ],
		[ 'onSaved', { modules: { sharedaddy: false } }, 'Sharing buttons turned off.' ],
		[ 'onSaved', { comments: { greeting: 'Hi' } }, 'Comment form greeting saved.' ],
		[ 'onFailed', { modules: { comments: true } }, 'Comments could not be turned on. Try again.' ],
	] as const )( '%s %j says "%s"', ( handler, change, message ) => {
		const notice = jest.fn();
		( useDispatch as jest.Mock ).mockReturnValue( {
			createSuccessNotice: notice,
			createErrorNotice: notice,
		} );
		const { result } = renderHook( () => useSaveNotices() );

		result.current[ handler ]( change );

		expect( notice ).toHaveBeenCalledWith(
			message,
			expect.objectContaining( { type: 'snackbar' } )
		);
	} );
} );
