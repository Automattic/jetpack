import { render, screen } from '@testing-library/react';
import useSitePurchases from '../../../data/use-site-purchases';
import RedeemTokenScreen from '../index';

jest.mock( '../../../data/use-site-purchases' );
jest.mock( '../../../hooks/use-my-jetpack-connection', () => () => ( {} ) );
jest.mock( '@automattic/jetpack-licensing', () => ( { GoldenTokenModal: () => null } ) );

const pageHeadings = () => screen.queryAllByRole( 'heading', { level: 1, hidden: true } );

describe( 'RedeemTokenScreen', () => {
	it( 'renders one page heading, Jetpack Golden Token, once the purchases load', () => {
		jest.mocked( useSitePurchases ).mockReturnValue( { isLoading: false, data: [] } as never );
		render( <RedeemTokenScreen /> );

		const headings = pageHeadings();
		expect( headings ).toHaveLength( 1 );
		expect( headings[ 0 ] ).toHaveTextContent( /^Jetpack Golden Token$/ );
	} );

	it( 'renders no page heading while the purchases load', () => {
		jest.mocked( useSitePurchases ).mockReturnValue( { isLoading: true } as never );
		render( <RedeemTokenScreen /> );

		expect( pageHeadings() ).toHaveLength( 0 );
	} );
} );
