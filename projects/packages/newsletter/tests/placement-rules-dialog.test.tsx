/* eslint-disable testing-library/prefer-user-event -- user-event is not a dependency of this package. */
import { fireEvent, render, screen } from '@testing-library/react';
import { DEFAULT_RULES } from '../src/settings/sections/placement-rules';
import PlacementRulesDialog from '../src/settings/sections/placement-rules-dialog';

const mockGetSiteData = jest.fn();
jest.mock( '@automattic/jetpack-script-data', () => ( {
	getSiteData: () => mockGetSiteData(),
} ) );

describe( 'PlacementRulesDialog', () => {
	afterEach( () => {
		jest.restoreAllMocks();
	} );

	it.each( [
		[ 'overlay', { suffix: 'example.com', wpcom: { blog_id: 123 } }, 'example.com' ],
		[ 'modal', { suffix: 'example.com::blog' }, 'example.com::blog' ],
		[ 'floating_button', { suffix: '', wpcom: { blog_id: 456 } }, '456' ],
		[ 'floating_button', { wpcom: { blog_id: 0 } }, '' ],
		[ 'floating_button', undefined, '' ],
	] as const )( 'opens Plans from %s with site data %j', async ( placement, site, expected ) => {
		mockGetSiteData.mockReturnValue( site );
		const open = jest.spyOn( window, 'open' ).mockReturnValue( null );
		render(
			<PlacementRulesDialog
				placement={ placement }
				rules={ DEFAULT_RULES[ placement ] }
				taxonomies={ [] }
				onSave={ jest.fn() }
				onClose={ jest.fn() }
				readOnly
			/>
		);

		fireEvent.click( await screen.findByRole( 'button', { name: 'Upgrade to Business' } ) );
		expect( open ).toHaveBeenCalledWith( `https://wordpress.com/plans/${ expected }`, '_blank' );
	} );
} );
