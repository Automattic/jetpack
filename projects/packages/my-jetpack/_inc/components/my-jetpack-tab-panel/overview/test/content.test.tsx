import '@testing-library/jest-dom';
import { fireEvent, render, screen } from '@testing-library/react';
import { OverviewContent } from '../content';

jest.mock( '../../../../data/use-site-purchases', () => jest.fn() );
jest.mock( '../../../../data/utils/get-my-jetpack-window-state', () => ( {
	getMyJetpackWindowInitialState: () => ( { overviewV1: true } ),
} ) );
let mockWpcomUser: { display_name: string } | undefined = { display_name: 'Admin' };
jest.mock( '../../../../hooks/use-my-jetpack-connection', () => () => ( {
	userConnectionData: { currentUser: { wpcomUser: mockWpcomUser } },
} ) );
jest.mock( '../../../header-controls/slot', () => ( { isHeaderControlsEnabled: () => false } ) );
jest.mock( '../../../overview-blog-posts', () => () => null );
jest.mock( '../../../product-cards-section', () => () => null );
jest.mock( '../../../product-cards-section/overview-sections', () => () => null );
jest.mock( '../a4a-upsell', () => ( { A4AUpsell: () => null } ) );

describe( 'OverviewContent', () => {
	it.each( [
		[ { display_name: 'Ada' }, 'Welcome to Jetpack, Ada!' ],
		[ { display_name: 'Tom &amp; Jerry' }, 'Welcome to Jetpack, Tom & Jerry!' ],
		[ undefined, 'Welcome to Jetpack' ],
	] )( 'with WordPress.com account %p, reads "%s"', ( wpcomUser, heading ) => {
		mockWpcomUser = wpcomUser;
		render( <OverviewContent /> );

		expect( screen.getByRole( 'heading', { level: 2, name: heading } ) ).toBeInTheDocument();
	} );

	it( 'shows the notices below the Welcome heading', () => {
		render( <OverviewContent beforeContent={ <div>Notice</div> } /> );

		expect(
			screen
				.getByRole( 'heading', { level: 2 } )
				.compareDocumentPosition( screen.getByText( 'Notice' ) )
		).toBe( Node.DOCUMENT_POSITION_FOLLOWING );
	} );

	describe( 'load animation', () => {
		const heading = 'Welcome to Jetpack, Admin!';
		let Content: typeof OverviewContent;
		const setReducedMotion = ( matches: boolean ) =>
			Object.defineProperty( window, 'matchMedia', {
				configurable: true,
				value: () => ( { matches } ),
			} );
		const originalMatchMedia = Object.getOwnPropertyDescriptor( window, 'matchMedia' );

		beforeEach( async () => {
			mockWpcomUser = { display_name: 'Admin' };
			setReducedMotion( false );
			// A fresh module registry resets the once-per-page-load flag; React must stay shared.
			const react = jest.requireActual( 'react' );
			await jest.isolateModulesAsync( async () => {
				jest.doMock( 'react', () => react );
				( { OverviewContent: Content } = await import( '../content' ) );
			} );
		} );

		afterEach( () => {
			if ( originalMatchMedia ) {
				Object.defineProperty( window, 'matchMedia', originalMatchMedia );
			} else {
				delete window.matchMedia;
			}
		} );

		const typedText = () =>
			screen.queryByText( ( _, element ) => element?.textContent === heading, {
				selector: 'h2 [aria-hidden="true"]',
			} );

		it( 'types the heading for sighted users only, giving assistive tech the whole of it', () => {
			render( <Content /> );

			expect( screen.getByRole( 'heading', { level: 2, name: heading } ) ).toBeInTheDocument();
			expect( typedText() ).toBeInTheDocument();
		} );

		it( 'shows the heading at once with reduced motion', () => {
			setReducedMotion( true );
			render( <Content /> );

			expect( typedText() ).not.toBeInTheDocument();
			expect( screen.getByRole( 'heading', { level: 2, name: heading } ) ).toBeInTheDocument();
		} );

		it.each( [
			[ 'does not replay on returning to the tab', true, false ],
			[ 'still plays when the Overview remounts before it has played', false, true ],
		] )( '%s', ( _, played, animates ) => {
			const { unmount } = render( <Content /> );
			if ( played ) {
				// jsdom has no AnimationEvent, so React listens for the prefixed name.
				fireEvent( screen.getByText( '!' ), new Event( 'webkitAnimationEnd', { bubbles: true } ) );
			}
			unmount();
			render( <Content /> );

			expect( Boolean( typedText() ) ).toBe( animates );
		} );
	} );
} );
