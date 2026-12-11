import { render, screen } from '@testing-library/react';
import { stage as Stage } from './stage';

const originalScriptData = window.JetpackScriptData;

afterEach( () => {
	window.JetpackScriptData = originalScriptData;
} );

it.each( [
	[ 'private', true, /while your site is private/, '/wp-admin/options-reading.php' ],
	[ 'private', false, /while your site is private/, null ],
	[ 'disabled', true, /unavailable on this site/, null ],
] as const )( 'renders the %s warning (admin: %s)', ( reason, isAdmin, message, href ) => {
	window.JetpackScriptData = {
		site: { admin_url: '/wp-admin/' },
		user: { current_user: { capabilities: { manage_options: isAdmin } } },
		social: { unavailable: reason },
	} as unknown as typeof window.JetpackScriptData;

	render( <Stage /> );

	expect( screen.getByRole( 'heading', { name: 'Social' } ) ).toBeVisible();
	expect( screen.getByText( message ) ).toBeVisible();
	expect( screen.queryByRole( 'button', { name: 'Add account' } ) ).not.toBeInTheDocument();

	const link = screen.queryByRole( 'link', { name: 'Review site visibility settings' } );
	expect( link?.getAttribute( 'href' ) ?? null ).toBe( href );
} );
