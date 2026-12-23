import { render, screen } from '@testing-library/react';
import AiFeaturesNote from '../index.jsx';

describe( 'AiFeaturesNote', () => {
	test.each( [
		[
			'ai-answers',
			'AI Answers adds an AI answer to your search results. Its tone comes from the AI Answers personality setting.',
		],
		[
			'ai-answers-billing',
			"AI Answers is included in paid Jetpack Search plans. Each AI response counts toward your plan's search requests.",
		],
		[
			'both-billing',
			"Both are included in paid Jetpack Search plans. AI responses from either count toward your plan's monthly search request limit, along with regular searches.",
		],
	] )( 'shows only the %s copy', ( feature, text ) => {
		render( <AiFeaturesNote feature={ feature } /> );

		expect( screen.getByText( text ) ).toBeInTheDocument();
	} );
} );
