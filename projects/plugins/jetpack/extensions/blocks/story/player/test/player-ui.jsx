import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ENTER, ESCAPE } from '@wordpress/keycodes';
import StoryPlayer from '../';

const slides = [
	{ id: 1, url: 'https://example.com/1.jpg', type: 'image', mime: 'image/jpeg' },
	{ id: 2, url: 'https://example.com/2.jpg', type: 'image', mime: 'image/jpeg' },
];

const renderPlayer = settings =>
	render(
		<StoryPlayer
			slides={ slides }
			metadata={ {} }
			shadowDOM={ { enabled: false } }
			{ ...settings }
		/>
	);

// Browsers follow the keydown on a focused button with a click.
const pressEnterOn = async button => {
	// eslint-disable-next-line testing-library/prefer-user-event -- user-event doesn't set the keyCode the player reads.
	fireEvent.keyDown( button, { keyCode: ENTER } );
	await userEvent.click( button );
};

describe( 'Story player accessibility', () => {
	beforeEach( () => {
		// jsdom does not implement scrolling, which the player restores when leaving fullscreen.
		jest.spyOn( window, 'scrollTo' ).mockImplementation( () => {} );
	} );

	// The stylesheet, not loaded here, hides every other control in this mode.
	test( 'opens from a "Play story" button that does not wrap the slide tabs', async () => {
		renderPlayer();

		const playStory = screen.getByRole( 'button', { name: 'Play story' } );
		expect( playStory ).toBeEmptyDOMElement();
		const tabs = within( screen.getByRole( 'tablist' ) ).getAllByRole( 'tab' );
		expect( tabs[ 0 ] ).toHaveAccessibleName( 'Slide 1, currently selected' );
		expect( tabs[ 1 ] ).toHaveAccessibleName( 'Go to slide 2' );

		await userEvent.click( playStory );
		// Without shadow DOM, the dialog renders inside the page content that the modal hides.
		const dialog = screen.getByRole( 'dialog', { hidden: true } );
		expect( dialog ).toHaveFocus();

		// eslint-disable-next-line testing-library/prefer-user-event -- user-event doesn't set the keyCode the player reads.
		fireEvent.keyDown( dialog, { keyCode: ESCAPE } );
		expect( screen.getByRole( 'button', { name: 'Play story' } ) ).toHaveFocus();
	} );

	test( 'exposes working inline controls when the story does not play in fullscreen', async () => {
		renderPlayer( { playInFullscreen: false } );

		const story = screen.getByRole( 'region', { name: 'Story' } );
		expect( within( story ).getByRole( 'button', { name: 'Next Slide' } ) ).toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'Play story' } ) ).not.toBeInTheDocument();

		await pressEnterOn( within( story ).getByRole( 'button', { name: 'play' } ) );
		expect( within( story ).getByRole( 'button', { name: 'pause' } ) ).toBeInTheDocument();
	} );
} );
