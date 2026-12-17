import './set-config';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { BlankCanvas } from '../../src/dashboard/compat/components/blank-canvas';

it( 'steps aside while the admin shell shows another page', () => {
	window.history.replaceState(
		null,
		'',
		'/wp-admin/admin.php?page=advertising#!/advertising/posts/promote/post-1/example.com'
	);
	window.dispatchEvent( new PopStateEvent( 'popstate' ) );
	( globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean } ).IS_REACT_ACT_ENVIRONMENT = true;
	const root = createRoot( document.createElement( 'div' ) );
	// eslint-disable-next-line testing-library/no-unnecessary-act -- Plain react-dom render, not Testing Library's.
	act( () => root.render( <BlankCanvas>widget</BlankCanvas> ) );
	expect( document.documentElement ).toHaveClass( 'has-blank-canvas' );

	act( () => {
		window.history.pushState( null, '', '/wp-admin/admin.php?page=jetpack-activity-log' );
		window.dispatchEvent( new PopStateEvent( 'popstate' ) );
	} );

	expect( document.documentElement ).not.toHaveClass( 'has-blank-canvas' );
	expect( document.querySelector( '.blank-canvas' ) ).not.toBeVisible();
	act( () => root.unmount() );
} );
