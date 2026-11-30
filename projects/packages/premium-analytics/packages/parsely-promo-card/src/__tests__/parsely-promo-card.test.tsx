/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import ParselyPromoCard from '../index';
import type { Promo } from '@jetpack-premium-analytics/data';
import type { ComponentProps } from 'react';

jest.mock( '@jetpack-premium-analytics/externals', () => ( {
	...jest.requireActual( '@jetpack-premium-analytics/externals' ),
	ButtonLink: ( {
		variant,
		openInNewTab,
		children,
		...props
	}: ComponentProps< 'a' > & { variant: string; openInNewTab?: boolean } ) => (
		<a data-variant={ variant } target={ openInNewTab ? '_blank' : undefined } { ...props }>
			{ children }
		</a>
	),
} ) );

const promo: Promo = {
	slug: 'parsely/section-upgrade',
	placement: 'section-footer',
	target: 'traffic',
	order: 10,
	title: 'Parse.ly',
	description:
		'Grow with Parse.ly, the favorite analytics provider for professional brands and media companies. See which stories hold attention, not just which ones get clicks.',
	cta_label: 'Upgrade to Parse.ly',
	cta_url: 'https://dash.parsely.com/self-serve?utm_source=jetpack',
	cta_variant: 'primary',
	dismissible: true,
	snooze_days: 90,
	render_module: '@jetpack-premium-analytics/parsely-promo-card',
};

describe( 'ParselyPromoCard', () => {
	it( 'renders the heading, the metrics headline, every feature and the CTA', () => {
		render( <ParselyPromoCard promo={ promo } trackClick={ jest.fn() } /> );

		expect( screen.getByText( 'The next step after Stats' ) ).toBeInTheDocument();
		expect(
			screen.getByRole( 'heading', { name: 'You’ve outgrown counting.' } )
		).toBeInTheDocument();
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
} );
