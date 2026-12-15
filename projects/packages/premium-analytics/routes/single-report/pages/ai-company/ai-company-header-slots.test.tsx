import { toLocalTZ } from '@jetpack-premium-analytics/datetime';
import { render, screen } from '@testing-library/react';
import { aiCompanyHeaderSlots } from './ai-company-header-slots';
import type { AiCompanySummary } from './use-ai-company-summary';

const resolved: AiCompanySummary = {
	title: 'OpenAI',
	botCount: 2,
	isIdentityLoading: false,
	isLoading: false,
	isError: false,
	error: null,
	isNotFound: false,
	refetch: () => {},
};

const CONTEXT = {
	label: 'AI company',
	title: 'OpenAI',
	performanceRange: {
		from: toLocalTZ( Date.UTC( 2026, 10, 26 ), 'UTC' ),
		to: toLocalTZ( Date.UTC( 2026, 11, 2 ), 'UTC' ),
	},
};

describe( 'aiCompanyHeaderSlots', () => {
	it.each( [
		[ 2, '2 bots. Performance from Nov 26, 2026 to Dec 2, 2026' ],
		[ 1, '1 bot. Performance from Nov 26, 2026 to Dec 2, 2026' ],
		[ undefined, 'Performance from Nov 26, 2026 to Dec 2, 2026' ],
	] )( 'states %p bots of the window before it', ( botCount, subTitle ) => {
		const slots = aiCompanyHeaderSlots( { ...resolved, botCount }, CONTEXT );

		expect( slots ).toMatchObject( { title: 'OpenAI', subTitle } );
	} );

	it( 'shows placeholders, not the key, while the name is on its way', () => {
		const slots = aiCompanyHeaderSlots(
			{ ...resolved, title: 'openai', isIdentityLoading: true },
			{ ...CONTEXT, title: 'openai' }
		);

		expect( slots.busy ).toBe( true );
		render( <>{ slots.title }</> );
		expect( screen.getByText( 'Loading…' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'openai' ) ).not.toBeInTheDocument();
	} );
} );
