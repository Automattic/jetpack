/* eslint-disable testing-library/prefer-user-event */
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { RenderResult } from '@testing-library/react';
import { speak } from '@wordpress/a11y';
import { recordBoostEvent } from '../../app/assets/src/js/lib/utils/analytics';
import ScoreCards from './score-cards';

jest.mock( '../../app/assets/src/js/lib/utils/analytics', () => ( {
	recordBoostEvent: jest.fn(),
} ) );
jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );

test( 'the Overall popover shows its summary and grade ranges, closes on Escape, and returns focus', async () => {
	render(
		<ScoreCards
			scores={ {
				current: { mobile: 68, desktop: 80 },
				noBoost: null,
				isStale: false,
			} }
		/>
	);

	expect( screen.getByRole( 'heading', { level: 2, name: 'Your site speed' } ) ).toBeVisible();
	for ( const label of [ 'Overall', 'Desktop', 'Mobile' ] ) {
		const region = screen.getByRole( 'region', { name: label } );
		expect( region ).toHaveAttribute(
			'aria-labelledby',
			within( region ).getByRole( 'heading', { level: 3, name: label } ).id
		);
	}
	expect( screen.queryByRole( 'table' ) ).not.toBeInTheDocument();
	expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
	const trigger = within( screen.getByRole( 'region', { name: 'Overall' } ) ).getByRole( 'button', {
		name: 'How the overall grade is calculated',
	} );
	fireEvent.click( trigger );
	const dialog = await screen.findByRole( 'dialog', { name: 'Overall grade' } );
	const popover = within( dialog );
	expect(
		popover.getByText(
			'Your overall score is a summary of your first Cornerstone Page across both mobile and desktop devices.'
		)
	).toBeVisible();
	expect( popover.getAllByRole( 'table' ) ).toHaveLength( 2 );
	for ( const [ grade, range ] of [
		[ 'A', 'Over 90' ],
		[ 'B', 'Over 75 to 90' ],
		[ 'C', 'Over 50 to 75' ],
		[ 'D', 'Over 35 to 50' ],
		[ 'E', 'Over 25 to 35' ],
		[ 'F', '25 or below' ],
	] ) {
		const row = within( popover.getByRole( 'row', { name: `${ grade } ${ range }` } ) );
		expect( row.getByRole( 'cell', { name: range } ) ).toBeVisible();
	}
	expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
	fireEvent.keyDown( dialog, { key: 'Escape' } );
	await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
	expect( trigger ).toHaveFocus();
} );

test.each( [
	[ 80, 68, 'C', 'Good', 'good' ],
	[ 80, 40, 'C', 'Could improve', 'medium' ],
	[ 60, 30, 'D', 'Poor', 'poor' ],
] )(
	'shows desktop %s and mobile %s as Overall %s with the device mean band %s',
	( desktopScore, mobileScore, grade, label, tier ) => {
		render(
			<ScoreCards
				scores={ {
					current: { desktop: Number( desktopScore ), mobile: Number( mobileScore ) },
					noBoost: null,
					isStale: false,
				} }
			/>
		);
		const overall = within( screen.getByRole( 'region', { name: 'Overall' } ) );
		expect( overall.getByText( String( grade ) ) ).toBeVisible();
		expect( overall.getByText( String( label ) ) ).toHaveClass(
			`jetpack-boost-overview__tier--${ tier }`
		);
		expect( overall.queryByRole( 'meter' ) ).not.toBeInTheDocument();
	}
);

test.each( [
	[ 90, 'Good', 'good' ],
	[ 60, 'Could improve', 'medium' ],
	[ 40, 'Poor', 'poor' ],
] )( 'renders device score %s with its tier and delta', ( score, label, tier ) => {
	render(
		<ScoreCards
			scores={ {
				current: { mobile: Number( score ), desktop: Number( score ) },
				noBoost: { mobile: Number( score ) - 10, desktop: Number( score ) - 10 },
				isStale: false,
			} }
		/>
	);
	for ( const device of [ 'Desktop', 'Mobile' ] ) {
		const card = within( screen.getByRole( 'region', { name: device } ) );
		expect( card.getByText( String( label ) ) ).toHaveClass(
			`jetpack-boost-overview__tier--${ tier }`
		);
		expect( card.getByText( String( score ) ) ).toBeVisible();
		expect( card.getByText( '+10 points' ) ).toBeVisible();
		const progress = card.getByRole( 'meter', { name: device } );
		expect( progress ).toHaveValue( Number( score ) );
	}
} );

test.each< [ string, number, string, string, number, string, string[] ] >( [
	[ 'positive', 70, '+10 points', 'informational', 80, 'Good', [] ],
	[ 'zero', 80, '0 points', 'none', 80, 'Good', [] ],
	[ 'negative', 60, '0 points', 'none', 40, 'Poor', [ '-20 points' ] ],
] )(
	'shows a %s delta badge with its score and tier',
	( _description, baseline, label, intent, score, tierLabel, absentLabels ) => {
		render(
			<ScoreCards
				scores={ {
					current: { desktop: Number( score ), mobile: Number( score ) },
					noBoost: { desktop: Number( baseline ), mobile: Number( baseline ) },
					isStale: false,
				} }
			/>
		);
		const card = within( screen.getByRole( 'region', { name: 'Desktop' } ) );
		expect( card.getByText( label ) ).toBeVisible();
		expect( card.getByText( label ) ).toHaveClass( new RegExp( `__is-${ intent }-intent$` ) );
		expect( card.getByRole( 'meter', { name: 'Desktop' } ) ).toHaveValue( Number( score ) );
		expect( card.getByText( tierLabel ) ).toBeVisible();
		expect( card.getByRole( 'button', { name: 'About points' } ) ).toBeVisible();
		for ( const absentLabel of absentLabels ) {
			expect( card.queryByText( absentLabel ) ).not.toBeInTheDocument();
		}
	}
);

test( 'hides unknown and stale deltas while retaining measured scores', () => {
	const scores = {
		current: { desktop: 91, mobile: 61 },
		noBoost: { desktop: 81, mobile: 61 },
		isStale: false,
	};
	const { rerender } = render( <ScoreCards scores={ scores } /> );
	expect( screen.getByText( '+10 points' ) ).toBeVisible();
	for ( const unavailable of [
		{ ...scores, isStale: true },
		{ ...scores, noBoost: null },
	] ) {
		rerender( <ScoreCards scores={ unavailable } /> );
		expect( screen.queryByText( /points/ ) ).not.toBeInTheDocument();
		expect( screen.queryByRole( 'button', { name: 'About points' } ) ).not.toBeInTheDocument();
		for ( const [ device, score ] of [
			[ 'Desktop', 91 ],
			[ 'Mobile', 61 ],
		] as const ) {
			const card = within( screen.getByRole( 'region', { name: device } ) );
			expect( card.getByText( String( score ) ) ).toBeVisible();
			expect( card.getByRole( 'meter', { name: device } ) ).toHaveValue( score );
		}
	}
} );

test( 'opens the points explanation beside the badge', async () => {
	render(
		<ScoreCards
			scores={ {
				current: { desktop: 80, mobile: 60 },
				noBoost: { desktop: 70, mobile: 60 },
				isStale: false,
			} }
		/>
	);
	expect( screen.queryByText( 'Points gained from optimizations' ) ).not.toBeInTheDocument();
	const trigger = within( screen.getByRole( 'region', { name: 'Desktop' } ) ).getByRole( 'button', {
		name: 'About points',
	} );
	fireEvent.click( trigger );
	await waitFor( () =>
		expect( screen.getByText( 'Points gained from optimizations' ) ).toBeVisible()
	);
	expect( trigger ).toHaveAttribute( 'aria-expanded', 'true' );
	fireEvent.keyDown( screen.getByRole( 'dialog', { name: 'About points' } ), { key: 'Escape' } );
	await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
	expect( trigger ).toHaveFocus();
} );

test.each( [
	[ 'a zero delta', 60, 'No improvements in score' ],
	[ 'a clamped negative delta', 80, 'Speed score has fallen' ],
	[ 'a positive delta', 50, 'Points gained from optimizations' ],
] )( 'explains %s in the points tooltip', async ( _description, baseline, explanation ) => {
	render(
		<ScoreCards
			scores={ {
				current: { desktop: 80, mobile: 60 },
				noBoost: { desktop: 80, mobile: baseline },
				isStale: false,
			} }
		/>
	);
	const trigger = within( screen.getByRole( 'region', { name: 'Mobile' } ) ).getByRole( 'button', {
		name: 'About points',
	} );
	fireEvent.click( trigger );

	await waitFor( () => expect( screen.getByText( explanation ) ).toBeVisible() );
} );

test.each( [
	[ 'a positive', 50, '+10 points', 'Points gained from optimizations' ],
	[ 'a clamped negative', 80, '0 points', 'Speed score has fallen' ],
] )(
	'opens the points explanation when %s badge is hovered',
	async ( _description, baseline, label, explanation ) => {
		render(
			<ScoreCards
				scores={ {
					current: { desktop: 80, mobile: 60 },
					noBoost: { desktop: 80, mobile: baseline },
					isStale: false,
				} }
			/>
		);
		const card = within( screen.getByRole( 'region', { name: 'Mobile' } ) );
		const badge = card.getByText( label );
		expect( badge ).not.toHaveAttribute( 'tabindex' );
		expect( badge ).not.toHaveAttribute( 'role' );
		expect( card.getAllByRole( 'button' ) ).toEqual( [
			card.getByRole( 'button', { name: 'About points' } ),
		] );
		fireEvent.mouseEnter( badge );
		fireEvent.mouseMove( badge );
		await waitFor( () => expect( screen.getByText( explanation ) ).toBeVisible() );
	}
);

test( 'shows one calculating status instead of the score sections before scores load', () => {
	render(
		<ScoreCards
			scores={ { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false } }
			isLoading
			hasScores={ false }
		/>
	);
	expect( screen.getByRole( 'heading', { level: 2, name: 'Your site speed' } ) ).toBeVisible();
	expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Checking site speed…' );
	const progress = screen.getByRole( 'progressbar', { name: 'Testing site speed' } );
	expect( progress ).not.toHaveAttribute( 'value' );
	expect( progress ).not.toHaveAttribute( 'aria-valuenow' );
	expect(
		within( screen.getByRole( 'status' ) ).queryByRole( 'progressbar' )
	).not.toBeInTheDocument();
	expect( screen.queryByRole( 'region' ) ).not.toBeInTheDocument();
	expect( screen.queryByText( '80' ) ).not.toBeInTheDocument();
} );

test( 'advances the estimated percentage between polls without changing the announcement', () => {
	jest.useFakeTimers();
	try {
		render(
			<ScoreCards
				scores={ { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false } }
				isRunning
				progress={ { elapsed: 20, expected: 40, receivedAt: Date.now() } }
			/>
		);
		const progress = screen.getByRole( 'progressbar', { name: 'Testing site speed' } );
		expect( progress ).toHaveValue( 45 );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Checking site speed… 45%' );
		act( () => jest.advanceTimersByTime( 4000 ) );
		expect( progress ).toHaveValue( 54 );
		expect( screen.getByText( '54%', { exact: false } ) ).toHaveAttribute( 'aria-hidden', 'true' );
	} finally {
		jest.useRealTimers();
	}
} );

test.each( [
	[ 'queued', 'Waiting to start…' ],
	[ 'mobile', 'Testing mobile…' ],
	[ 'desktop', 'Testing desktop…' ],
] as const )( 'names the %s step the cloud reports', ( stage, message ) => {
	render(
		<ScoreCards
			scores={ { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false } }
			isRunning
			progress={ { elapsed: 0, expected: 40, stage, receivedAt: Date.now() } }
		/>
	);
	expect( screen.getByRole( 'status' ) ).toHaveTextContent( message );
} );

test( 'shows a device score as soon as the cloud has measured it', () => {
	render(
		<ScoreCards
			scores={ { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false } }
			isRunning
			progress={ {
				elapsed: 20,
				expected: 40,
				stage: 'desktop',
				scores: { mobile: 71 },
				receivedAt: Date.now(),
			} }
		/>
	);
	expect( within( screen.getByRole( 'status' ) ).getByText( 'Mobile: 71' ) ).toHaveClass(
		'jetpack-boost-overview__tier--good'
	);
	expect( screen.queryByText( 'Desktop:', { exact: false } ) ).not.toBeInTheDocument();
} );

test( 'keeps the live region mounted before adding the calculating message', () => {
	const scores = { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false };
	const { rerender } = render( <ScoreCards scores={ scores } /> );
	const status = screen.getByRole( 'status' );
	expect( status ).toBeEmptyDOMElement();
	rerender( <ScoreCards scores={ scores } isLoading isRunning /> );
	expect( screen.getByRole( 'status' ) ).toBe( status );
	expect( status ).toHaveTextContent( 'Checking site speed…' );
	rerender( <ScoreCards scores={ scores } /> );
	expect( screen.getByRole( 'status' ) ).toBe( status );
	expect( status ).toBeEmptyDOMElement();
} );

test( 'overlays calculating while retaining hidden scores and restores the row on completion', () => {
	const scores = { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false };
	const { rerender } = render( <ScoreCards scores={ scores } /> );
	const desktop = screen.getByRole( 'meter', { name: 'Desktop' } );
	rerender( <ScoreCards scores={ scores } isLoading isRunning /> );
	expect( screen.getByRole( 'status' ) ).toHaveTextContent( 'Checking site speed…' );
	expect( desktop ).toBeInTheDocument();
	// eslint-disable-next-line testing-library/no-node-access -- Styles are verified in the browser.
	const row = desktop.closest( '.jetpack-boost-overview__score-row' );
	expect( row ).toHaveClass( 'jetpack-boost-overview__score-row--hidden' );
	expect( row ).not.toHaveClass( 'jetpack-boost-score-ready' );
	rerender(
		<ScoreCards scores={ { ...scores, current: { desktop: 90, mobile: 70 } } } isScoreReady />
	);
	expect( row ).toHaveClass( 'jetpack-boost-score-ready' );
	expect( screen.getByRole( 'meter', { name: 'Desktop' } ) ).toBe( desktop );
	expect( desktop ).toBeVisible();
	expect( desktop ).toHaveValue( 90 );
	expect( screen.getByRole( 'status' ) ).toBeEmptyDOMElement();
} );

test( 'shows a failure without scores inside the card and retries from it', () => {
	const onRetry = jest.fn();
	const { container } = render(
		<ScoreCards
			scores={ { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false } }
			hasScores={ false }
			error={ new Error( 'Timed out while waiting for speed-score.' ) }
			onRetry={ onRetry }
		/>
	);
	// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
	const card = within( container.querySelector( '.jetpack-boost-overview__scores-card' )! );
	expect( card.getByRole( 'heading', { level: 2, name: 'Your site speed' } ) ).toBeVisible();
	expect( card.getByText( 'Failed to load speed scores' ) ).toBeVisible();
	expect( card.getByText( 'Timed out while waiting for speed-score.' ) ).toBeVisible();
	expect( screen.queryByRole( 'region' ) ).not.toBeInTheDocument();
	expect( screen.queryByText( 'Checking site speed…' ) ).not.toBeInTheDocument();
	fireEvent.click( card.getByRole( 'button', { name: 'Try again' } ) );
	expect( onRetry ).toHaveBeenCalledTimes( 1 );
} );

test( 'shows a failed refresh inside the card above the retained scores', () => {
	const { container } = render(
		<ScoreCards
			scores={ { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false } }
			error={ new Error( 'Refresh failed' ) }
		/>
	);
	// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
	const card = within( container.querySelector( '.jetpack-boost-overview__scores-card' )! );
	const notice = card.getByText( 'Failed to load speed scores' );
	const desktop = card.getByRole( 'region', { name: 'Desktop' } );
	expect( within( desktop ).getByRole( 'meter' ) ).toHaveValue( 80 );
	expect( notice.compareDocumentPosition( desktop ) ).toBe( Node.DOCUMENT_POSITION_FOLLOWING );
} );

test( 'retains scores with a busy state during a cached read', () => {
	render(
		<ScoreCards
			scores={ { current: { desktop: 80, mobile: 60 }, noBoost: null, isStale: false } }
			isLoading
		/>
	);
	const desktop = screen.getByRole( 'meter', { name: 'Desktop' } );
	expect( desktop ).toHaveValue( 80 );
	// eslint-disable-next-line testing-library/no-node-access -- Assert the rendered busy ancestor of the score.
	expect( desktop.closest( '[aria-busy]' ) ).toHaveAttribute( 'aria-busy', 'true' );
	expect( screen.queryByText( 'Checking site speed…' ) ).not.toBeInTheDocument();
} );

test.each< [ string, number, boolean ] >( [
	[ 'How the overall grade is calculated', 0, true ],
	[ 'About points', 0, true ],
	[ 'About points', 1, true ],
	[ 'Try again', 0, true ],
	[ 'Try again', 0, false ],
] )( 'preserves focus when a run hides %s', ( name, index, hasScores ) => {
	const props = {
		scores: {
			current: { desktop: 80, mobile: 60 },
			noBoost: { desktop: 70, mobile: 50 },
			isStale: false,
		},
		error: new Error( 'Refresh failed' ),
		hasScores,
	};
	const { rerender } = render( <ScoreCards { ...props } /> );
	screen.getAllByRole( 'button', { name } )[ index ].focus();
	rerender( <ScoreCards { ...props } error={ undefined } isLoading isRunning /> );
	expect( screen.getByRole( 'heading', { name: 'Your site speed' } ) ).toHaveFocus();
} );

test.each( [ 'How the overall grade is calculated', 'About points' ] )(
	'hides an open %s popover when a real run starts',
	async name => {
		const scores = {
			current: { desktop: 80, mobile: 60 },
			noBoost: { desktop: 70, mobile: 50 },
			isStale: false,
		};
		const { rerender } = render( <ScoreCards scores={ scores } /> );
		const trigger = screen.getAllByRole( 'button', { name } )[ 0 ];
		trigger.focus();
		fireEvent.click( trigger );
		await expect( screen.findByRole( 'dialog' ) ).resolves.toBeVisible();
		rerender( <ScoreCards scores={ scores } isLoading isRunning /> );
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		await waitFor( () =>
			expect( screen.getByRole( 'heading', { name: 'Your site speed' } ) ).toHaveFocus()
		);
		rerender( <ScoreCards scores={ scores } /> );
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'heading', { name: 'Your site speed' } ) ).toHaveFocus();
		fireEvent.click( screen.getAllByRole( 'button', { name } )[ 0 ] );
		await expect( screen.findByRole( 'dialog' ) ).resolves.toBeVisible();
	}
);

describe( 'Ask your agent', () => {
	const scores = {
		current: { desktop: 91, mobile: 0 },
		noBoost: { desktop: 70, mobile: 0 },
		isStale: false,
	};
	const askAgentUrl = 'https://example.org/shop/';
	const writeText = jest.fn();
	const surface = { surface: 'speed_score_card' };

	beforeEach( () => {
		jest.mocked( recordBoostEvent ).mockClear();
		jest.mocked( speak ).mockClear();
		writeText.mockReset().mockResolvedValue( undefined );
		Object.defineProperty( navigator, 'clipboard', { value: { writeText }, configurable: true } );
	} );

	function openPreview() {
		fireEvent.click( screen.getByRole( 'button', { name: 'Ask your agent' } ) );
		return screen.findByRole( 'dialog', { name: 'Ask your agent about your site speed' } );
	}

	test( 'adds no button or header class without a measured page', () => {
		const { container } = render( <ScoreCards scores={ scores } /> );
		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access -- The header has no role of its own.
		const header = container.querySelector< HTMLElement >(
			'.jetpack-boost-overview__scores-header'
		)!;
		expect( header ).not.toHaveClass( 'jetpack-boost-overview__scores-header--with-action' );
		expect( within( header ).queryAllByRole( 'button' ) ).toHaveLength( 0 );
	} );

	test( 'copies the prompt shown in the preview and records one event per open and per copy', async () => {
		render( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } /> );
		const dialog = within( await openPreview() );
		const { value } = dialog.getByRole( 'textbox', { name: 'Prompt' } ) as HTMLTextAreaElement;
		expect( value ).toContain( `Page measured: ${ askAgentUrl }` );
		expect( value ).toContain( 'Mobile score: 0' );
		fireEvent.click( dialog.getByRole( 'button', { name: 'Copy prompt' } ) );
		await waitFor( () => expect( dialog.getByRole( 'button', { name: 'Copied' } ) ).toBeVisible() );
		expect( writeText ).toHaveBeenCalledWith( value );
		expect( jest.mocked( recordBoostEvent ).mock.calls ).toEqual( [
			[ 'ask_agent_preview_opened', surface ],
			[ 'ask_agent_prompt_copied', surface ],
		] );
	} );

	test( 'selects the text and explains the shortcut when the browser blocks copying', async () => {
		writeText.mockRejectedValue( new Error( 'Not allowed' ) );
		render( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } /> );
		const dialog = within( await openPreview() );
		fireEvent.click( dialog.getByRole( 'button', { name: 'Copy prompt' } ) );
		const prompt = dialog.getByRole( 'textbox', { name: 'Prompt' } ) as HTMLTextAreaElement;
		// The dialog may already have focused the field on open, so wait for the selection instead.
		await waitFor( () => expect( prompt.selectionEnd ).toBe( prompt.value.length ) );
		expect( prompt.selectionStart ).toBe( 0 );
		expect( prompt ).toHaveFocus();
		expect( dialog.getByText( 'Your browser blocked copying' ) ).toBeVisible();
		expect( prompt ).toHaveAccessibleDescription( 'Press Ctrl+C or ⌘C to copy this text.' );
		expect( speak ).toHaveBeenCalledWith( 'Your browser blocked copying', 'assertive' );
		expect( dialog.getByRole( 'button', { name: 'Copy prompt' } ) ).toBeVisible();
		expect( jest.mocked( recordBoostEvent ).mock.calls ).toEqual( [
			[ 'ask_agent_preview_opened', surface ],
		] );
	} );

	test.each( [
		[ 'the scores are stale', { scores: { ...scores, isStale: true } } ],
		[ 'a speed test is running', { isRunning: true } ],
		[ 'cached scores are loading', { isLoading: true } ],
		[ 'a refresh failed and old scores remain', { error: new Error( 'Refresh failed' ) } ],
		[ 'the first test failed', { error: new Error( 'Timed out' ), hasScores: false } ],
		[ 'no scores exist yet', { hasScores: false } ],
	] )( 'is hidden when %s', ( _state, props ) => {
		render( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } { ...props } /> );
		expect( screen.queryByRole( 'button', { name: 'Ask your agent' } ) ).not.toBeInTheDocument();
	} );

	test( 'keeps the prompt from when the dialog opened after the without-Boost scores finish measuring', async () => {
		const { rerender } = render(
			<ScoreCards scores={ { ...scores, noBoostPending: true } } askAgentUrl={ askAgentUrl } />
		);
		const dialog = within( await openPreview() );
		fireEvent.click( dialog.getByRole( 'button', { name: 'Copy prompt' } ) );
		await waitFor( () => expect( dialog.getByRole( 'button', { name: 'Copied' } ) ).toBeVisible() );
		rerender( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } /> );
		const { value } = dialog.getByRole( 'textbox', { name: 'Prompt' } ) as HTMLTextAreaElement;
		expect( value ).toBe( writeText.mock.calls[ 0 ][ 0 ] );
		expect( value ).not.toContain( 'Without Jetpack Boost' );
		fireEvent.keyDown( screen.getByRole( 'dialog' ), { key: 'Escape' } );
		await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
		const reopened = within( await openPreview() );
		expect(
			( reopened.getByRole( 'textbox', { name: 'Prompt' } ) as HTMLTextAreaElement ).value
		).toContain( 'Without Jetpack Boost' );
	} );

	test.each( [
		[ 'the dialog is open', 'the Your site speed heading', 'Prompt' ],
		[ 'the Ask your agent button has focus', 'the Your site speed heading', 'Ask your agent' ],
		[ 'another card control has focus', 'that control', 'About points' ],
	] )(
		'when cached scores start loading while %s, focus ends on %s',
		async ( _state, end, start ) => {
			const { rerender } = render( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } /> );
			const focused =
				start === 'Prompt'
					? within( await openPreview() ).getByRole( 'textbox', { name: start } )
					: screen.getAllByRole( 'button', { name: start } )[ 0 ];
			act( () => focused.focus() );
			rerender( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } isLoading /> );
			expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
			expect(
				end === 'the Your site speed heading'
					? screen.getByRole( 'heading', { name: 'Your site speed' } )
					: focused
			).toHaveFocus();
		}
	);

	test.each<
		[
			string,
			( resolve: () => void, reject: ( error: Error ) => void ) => void,
			( rerender: RenderResult[ 'rerender' ] ) => void,
			unknown[][],
		]
	>( [
		[
			'a copy that succeeds after the dialog closed is recorded but not shown or announced',
			resolve => resolve(),
			() => fireEvent.keyDown( screen.getByRole( 'dialog' ), { key: 'Escape' } ),
			[
				[ 'ask_agent_preview_opened', surface ],
				[ 'ask_agent_prompt_copied', surface ],
				[ 'ask_agent_preview_opened', surface ],
			],
		],
		[
			'a copy that is blocked after the dialog closed is not recorded, shown or announced',
			( _resolve, reject ) => reject( new Error( 'Not allowed' ) ),
			() => fireEvent.keyDown( screen.getByRole( 'dialog' ), { key: 'Escape' } ),
			[
				[ 'ask_agent_preview_opened', surface ],
				[ 'ask_agent_preview_opened', surface ],
			],
		],
		[
			'a copy that succeeds after cached scores start loading is recorded but not shown or announced',
			resolve => resolve(),
			rerender =>
				rerender( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } isLoading /> ),
			[
				[ 'ask_agent_preview_opened', surface ],
				[ 'ask_agent_prompt_copied', surface ],
				[ 'ask_agent_preview_opened', surface ],
			],
		],
	] )( '%s', async ( _name, settle, end, expectedEvents ) => {
		let finish!: () => void;
		writeText.mockReturnValue(
			new Promise< void >( ( resolve, reject ) => {
				finish = () => settle( resolve, reject );
			} )
		);
		const { rerender } = render( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } /> );
		const dialog = within( await openPreview() );
		fireEvent.click( dialog.getByRole( 'button', { name: 'Copy prompt' } ) );
		end( rerender );
		await waitFor( () => expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument() );
		await act( async () => finish() );
		expect( speak ).not.toHaveBeenCalled();
		rerender( <ScoreCards scores={ scores } askAgentUrl={ askAgentUrl } /> );
		const reopened = within( await openPreview() );
		expect( reopened.getByRole( 'button', { name: 'Copy prompt' } ) ).toBeVisible();
		expect( reopened.queryByText( 'Copied' ) ).not.toBeInTheDocument();
		expect( reopened.queryByText( 'Your browser blocked copying' ) ).not.toBeInTheDocument();
		expect( jest.mocked( recordBoostEvent ).mock.calls ).toEqual( expectedEvents );
	} );
} );
