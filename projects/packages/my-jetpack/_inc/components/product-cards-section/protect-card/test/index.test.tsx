import { render, screen } from '@testing-library/react';
import ProtectCard from '../index';

let mockDetail: Record< string, unknown >;

jest.mock( '../../../connected-product-card', () => ( {
	__esModule: true,
	default: ( { secondaryAction } ) =>
		secondaryAction ? <a href={ secondaryAction.href }>{ secondaryAction.label }</a> : null,
} ) );
jest.mock( '../protect-value-section', () => () => null );
jest.mock( '../../../../data/products/use-product', () => () => ( { detail: mockDetail } ) );
jest.mock( '../../../../hooks/use-analytics', () => () => ( { recordEvent: jest.fn() } ) );

describe( 'ProtectCard', () => {
	it.each( [
		[ 'links to the Protect page on a plan without Scan', true, 'can_upgrade', '/protect' ],
		[
			"doesn't link to the sales page when the site has no Protect page",
			false,
			'can_upgrade',
			null,
		],
		[ 'leaves an active card to the default action', true, 'active', null ],
	] )( '%s', ( _, hasProtectPage, status, href ) => {
		mockDetail = { hasProtectPage, status, manageUrl: '/protect' };
		render( <ProtectCard admin /> );

		expect( screen.queryByRole( 'link', { name: 'View' } )?.getAttribute( 'href' ) ?? null ).toBe(
			href
		);
	} );
} );
