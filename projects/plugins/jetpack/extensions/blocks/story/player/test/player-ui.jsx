import { render, screen, within } from '@testing-library/react';
import { dispatch } from '@wordpress/data';
import '../store';
import PlayerUI from '../player-ui';

const slides = [
	{ id: 1, url: 'https://example.com/1.jpg', type: 'image', mime: 'image/jpeg' },
	{ id: 2, url: 'https://example.com/2.jpg', type: 'image', mime: 'image/jpeg' },
];

describe( 'PlayerUI accessibility', () => {
	test( 'exposes nested controls and slide tabs without wrapping them in a button role', () => {
		dispatch( 'jetpack/story/player' ).init( 'story-1', {
			slideCount: slides.length,
			showProgressBar: true,
			maxBullets: 7,
			maxBulletsFullscreen: 7,
		} );

		render( <PlayerUI id="story-1" slides={ slides } metadata={ {} } /> );

		const container = screen.getByRole( 'region', { name: 'Play story' } );
		expect( container ).toHaveClass( 'wp-story-container' );

		expect( within( container ).getByRole( 'button', { name: 'Next Slide' } ) ).toBeInTheDocument();
		expect( within( container ).getByRole( 'button', { name: 'play' } ) ).toBeInTheDocument();

		const tablist = within( container ).getByRole( 'tablist' );
		const tabs = within( tablist ).getAllByRole( 'tab' );
		expect( tabs ).toHaveLength( 2 );
		expect( tabs[ 0 ] ).toHaveAccessibleName( 'Slide 1, currently selected' );
		expect( tabs[ 1 ] ).toHaveAccessibleName( 'Go to slide 2' );
	} );
} );
