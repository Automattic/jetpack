import { render, screen } from '@testing-library/react';
import { DateLimitUpsell } from '../date-limit-upsell';

const COPY = {
	description: 'See <link>what is included</link>.',
	linkUrl: 'https://example.com/help',
	action: { label: 'More', url: 'https://example.com/more' },
};

describe( 'DateLimitUpsell', () => {
	it( 'links the copy that carries a link tag, and draws the action under its label', () => {
		render( <DateLimitUpsell upsell={ COPY } /> );

		expect( screen.getByRole( 'link', { name: /what is included/ } ) ).toHaveAttribute(
			'href',
			COPY.linkUrl
		);
		expect( screen.getByRole( 'link', { name: 'More' } ) ).toHaveAttribute(
			'href',
			COPY.action.url
		);
	} );

	it.each( [
		{ dropped: 'link', copy: { ...COPY, linkUrl: '' }, kept: /^More$/ },
		{ dropped: 'action', copy: { ...COPY, action: undefined }, kept: /what is included/ },
	] )( 'keeps the copy without the $dropped it lacks', ( { copy, kept } ) => {
		render( <DateLimitUpsell upsell={ copy } /> );

		expect( screen.getByText( /what is included/ ) ).toBeInTheDocument();
		expect( screen.getByRole( 'link' ) ).toHaveAccessibleName( kept );
	} );
} );
