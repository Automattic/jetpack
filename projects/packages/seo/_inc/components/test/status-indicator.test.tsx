import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';

// `--experimental-vm-modules` (true ESM): import the component under test
// dynamically, mirroring the other component tests. No mocks needed.
const { default: StatusIndicator } = await import( '../status-indicator' );

describe( 'StatusIndicator', () => {
	it.each( [
		[ 'not-started', 'Not started', 'draft' ],
		[ 'incomplete', 'Incomplete', 'medium' ],
		[ 'complete', 'Complete', 'stable' ],
		[ 'paused', 'Paused', 'draft' ],
	] as const )( 'renders the %s state as a "%s" badge', ( status, label, intent ) => {
		render( <StatusIndicator status={ status } /> );

		// Badge puts the intent class on the root; the text sits on an inner label.

		expect( screen.getByText( label ).parentElement?.className ).toMatch(
			new RegExp( `is-${ intent }-intent` )
		);
	} );
} );
