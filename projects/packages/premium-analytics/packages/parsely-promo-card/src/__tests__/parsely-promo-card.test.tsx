/**
 * External dependencies
 */
import { PromoCard } from '@jetpack-premium-analytics/widgets-toolkit';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import ParselyPromoCard from '../index';
import { parselyTrafficPromo } from '../stories/parsely-traffic-promo';

jest.mock(
	'@automattic/jetpack-script-data',
	() => jest.requireActual( '../../../../tests/js/script-data-test-utils' ).mockJetpackScriptData
);
jest.mock(
	'@automattic/jetpack-analytics',
	() => jest.requireActual( '../../../../tests/js/analytics-test-utils' ).mockJetpackAnalytics
);
jest.mock( '@jetpack-premium-analytics/externals', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/externals' ),
	...jest.requireActual( '../../../../tests/js/promo-test-utils' ).mockPromoExternals,
} ) );

const promo = parselyTrafficPromo;

describe( 'ParselyPromoCard', () => {
	it( 'renders the heading, the metrics headline, every feature and the CTA', () => {
		render( <ParselyPromoCard promo={ promo } trackClick={ jest.fn() } /> );

		expect( screen.getByText( 'The next step after Stats' ) ).toBeInTheDocument();
		expect( screen.getByRole( 'heading', { name: promo.title } ) ).toBeInTheDocument();
		expect( screen.getByText( promo.description ) ).toBeInTheDocument();
		expect( screen.getByText( '30+ audience metrics' ) ).toBeInTheDocument();
		expect(
			screen.getByText( /to understand your audience and optimize for them/ )
		).toBeInTheDocument();

		expect( screen.getAllByRole( 'listitem' ).map( item => item.textContent ) ).toStrictEqual( [
			'Real-time analytics',
			'Engaged time',
			'New and returning visitors',
			'Recirculation rate',
			'Goals',
			'Scheduled reports',
			'and much more',
		] );

		expect( screen.getByRole( 'link', { name: 'Upgrade to Parse.ly' } ) ).toHaveAttribute(
			'href',
			promo.cta_url
		);
	} );

	it( 'takes the heading from the promo', () => {
		render(
			<ParselyPromoCard
				promo={ { ...promo, title: 'A different headline.' } }
				trackClick={ jest.fn() }
			/>
		);

		expect( screen.getByRole( 'heading', { name: 'A different headline.' } ) ).toBeInTheDocument();
		expect( screen.queryByText( promo.title ) ).not.toBeInTheDocument();
	} );

	it( 'takes the whole call to action from the promo', () => {
		render(
			<ParselyPromoCard
				promo={ { ...promo, cta_label: 'Try Parse.ly', cta_variant: 'secondary' } }
				trackClick={ jest.fn() }
			/>
		);

		const link = screen.getByRole( 'link', { name: 'Try Parse.ly' } );

		expect( link ).toHaveAttribute( 'href', promo.cta_url );
		expect( link ).toHaveAttribute( 'data-variant', 'outline' );
	} );

	it( 'takes the body paragraph from the promo', () => {
		render(
			<ParselyPromoCard
				promo={ { ...promo, description: 'A different pitch.' } }
				trackClick={ jest.fn() }
			/>
		);

		expect( screen.getByText( 'A different pitch.' ) ).toBeInTheDocument();
		expect( screen.queryByText( promo.description ) ).not.toBeInTheDocument();
	} );

	it( 'calls trackClick with the cta label when the button is clicked', async () => {
		const trackClick = jest.fn();
		const user = userEvent.setup();
		render( <ParselyPromoCard promo={ promo } trackClick={ trackClick } /> );

		await user.click( screen.getByRole( 'link', { name: 'Upgrade to Parse.ly' } ) );

		expect( trackClick ).toHaveBeenCalledWith( 'cta' );
	} );

	it( 'links the last feature to the Parse.ly features page and tracks the click', async () => {
		const trackClick = jest.fn();
		const user = userEvent.setup();
		render( <ParselyPromoCard promo={ promo } trackClick={ trackClick } /> );

		const link = screen.getByRole( 'link', { name: /and much more/ } );

		expect( link ).toHaveAttribute( 'href', 'https://www.parse.ly/get-started-jetpack/' );
		expect( link ).toHaveAttribute( 'target', '_blank' );

		await user.click( link );

		expect( trackClick ).toHaveBeenCalledWith( 'features' );
	} );
} );

class NoopIntersectionObserver {
	observe() {}
	disconnect() {}
	unobserve() {}
	takeRecords(): IntersectionObserverEntry[] {
		return [];
	}
}

const resolveThisModule = () => Promise.resolve( { default: ParselyPromoCard } );

describe( 'ParselyPromoCard in the promo card', () => {
	beforeEach( () => {
		window.IntersectionObserver =
			NoopIntersectionObserver as unknown as typeof window.IntersectionObserver;
	} );

	afterEach( () => {
		delete ( window as Partial< typeof window > ).IntersectionObserver;
	} );

	// The one place the module and the frame meet: the title is registered in PHP and drawn here,
	// so a copy of it on either side would be announced twice.
	it( 'announces the registered title exactly once', async () => {
		render( <PromoCard promo={ promo } resolveModule={ resolveThisModule } /> );
		await act( async () => undefined );

		expect( screen.getAllByRole( 'heading', { name: promo.title } ) ).toHaveLength( 1 );
		expect( screen.getByRole( 'complementary' ) ).toHaveAccessibleName( promo.title );
		expect( screen.getByRole( 'button', { name: 'Dismiss' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: promo.cta_label } ) ).toHaveAttribute(
			'href',
			promo.cta_url
		);
	} );
} );
