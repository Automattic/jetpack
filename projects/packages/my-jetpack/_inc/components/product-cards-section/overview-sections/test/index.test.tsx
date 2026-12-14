import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import OverviewSections from '..';

let mockProducts: Record< string, { status: string; statusWithoutAccount?: string } >;

jest.mock( '../../../../hooks/use-filtered-products', () => () => ( {
	filteredOwnedProducts: Object.keys( mockProducts ),
	isLoading: false,
} ) );
jest.mock( '../../../../data/products/use-all-products', () => ( {
	useAllProducts: () => ( { data: mockProducts } ),
} ) );
jest.mock( '../../../../data/products/use-product', () => () => ( { detail: undefined } ) );
jest.mock( '../../../../data/utils/get-my-jetpack-window-state', () => ( {
	getMyJetpackWindowInitialState: () => ( {} ),
} ) );
jest.mock( '../../stats-card/use-stats-period', () => ( { useStatsPeriod: () => 'day' } ) );
jest.mock( '../../overview-item/product-item', () => ( { slug } ) => <p>{ slug }</p> );
jest.mock( '../../boost-card/overview', () => () => <p>boost</p> );
jest.mock( '../style.module.scss', () => ( { wide: 'wide' } ) );

describe( 'OverviewSections status section', () => {
	it.each( [
		[ 'hides when its only row is the account Connect action', {}, [] ],
		[ 'keeps the rows that have a state', { boost: { status: 'active' } }, [ 'boost' ] ],
		[ 'hides Social, which needs an account', { social: { status: 'user_connection_error' } }, [] ],
		[
			'keeps Search, which runs without an account',
			{
				search: { status: 'user_connection_error', statusWithoutAccount: 'module_disabled' },
			},
			[ 'search' ],
		],
	] )( '%s', ( _, otherProducts, rows ) => {
		mockProducts = { 'jetpack-ai': { status: 'user_connection_error' }, ...otherProducts };
		render( <OverviewSections /> );

		expect( Boolean( screen.queryByText( 'What is my site status?' ) ) ).toBe( rows.length > 0 );
		expect( screen.queryByText( 'jetpack-ai' ) ).not.toBeInTheDocument();
		rows.forEach( row => expect( screen.getByText( row ) ).toBeInTheDocument() );
	} );
} );

describe( 'OverviewSections layout', () => {
	it.each( [
		[ 'shares a row with its partner', { boost: { status: 'active' } }, false ],
		[ 'takes the whole row when its partner is hidden', {}, true ],
	] )( 'the protection section %s', ( _, otherProducts, wide ) => {
		mockProducts = { 'anti-spam': { status: 'active' }, ...otherProducts };
		render( <OverviewSections /> );

		// eslint-disable-next-line testing-library/no-node-access -- An unnamed section has no role to query.
		const section = screen.getByText( 'How well is my site protected?' ).closest( 'section' );
		expect( section.matches( '.wide' ) ).toBe( wide );
	} );
} );
