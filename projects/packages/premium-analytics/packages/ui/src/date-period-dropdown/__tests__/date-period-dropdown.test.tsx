jest.mock( '@wordpress/compose', () => ( {
	...jest.requireActual( '@wordpress/compose' ),
	useMediaQuery: jest.fn( () => false ),
} ) );

// Loading the barrels' unused libraries (core-data, charts, dataviews) costs more than every test here.
jest.mock( '@jetpack-premium-analytics/data', () =>
	jest.requireActual( '../../../../data/src/providers/period-change-signal' )
);
jest.mock( '@automattic/charts', () => ( {} ) );
jest.mock( '@wordpress/dataviews', () => ( {} ) );

import { TZDate } from '@date-fns/tz';
import { configure, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useMediaQuery } from '@wordpress/compose';
import { DatePeriodDropdown } from '../date-period-dropdown';

configure( { reactStrictMode: true } );

const JULY_2026 = {
	from: new TZDate( 2026, 6, 1, 0, 0, 0, 0, 'UTC' ),
	to: new TZDate( 2026, 6, 31, 23, 59, 59, 999, 'UTC' ),
};

type DropdownProps = Parameters< typeof DatePeriodDropdown >[ 0 ];

function baseProps() {
	return {
		appliedPresetId: 'last-30-days' as const,
		appliedRange: JULY_2026,
		range: JULY_2026,
		timeZone: 'UTC',
		onSelect: jest.fn(),
		onChange: jest.fn(),
		onApply: jest.fn(),
		onCancel: jest.fn(),
		canApply: false,
	};
}

function renderDropdown( overrides: Partial< DropdownProps > = {} ) {
	const props = { ...baseProps(), ...overrides };

	render( <DatePeriodDropdown { ...props } /> );

	return props;
}

function renderDropdownView( overrides: Partial< DropdownProps > = {} ) {
	return render( <DatePeriodDropdown { ...baseProps() } { ...overrides } /> );
}

const openMenu = async ( user: ReturnType< typeof userEvent.setup >, name: string ) =>
	user.click( screen.getByRole( 'button', { name } ) );

describe( 'DatePeriodDropdown', () => {
	it( 'names the applied preset on the trigger', () => {
		renderDropdown();

		expect( screen.getByRole( 'button', { name: 'Last 30 days' } ) ).toBeInTheDocument();
	} );

	// A hand-picked range has no preset to name it, so the formatter does.
	it( 'names the period a preset-less range covers', () => {
		renderDropdown( { appliedPresetId: undefined } );

		expect( screen.getByRole( 'button', { name: 'July 2026' } ) ).toBeInTheDocument();
	} );

	it( 'offers the periods grouped by scale', async () => {
		const user = userEvent.setup();
		renderDropdown();
		await openMenu( user, 'Last 30 days' );

		const menu = screen.getByRole( 'menu', { name: 'Period' } );
		const items = within( menu ).getAllByRole( 'menuitemradio' );

		expect( items.map( item => item.textContent ) ).toEqual( [
			'Today',
			'Yesterday',
			'Last 24 hours',
			'Last 7 days',
			'Last 30 days',
			'Month to date',
			'Last month',
			'Year to date',
			'Last 12 months',
			'Last 3 years',
			'Custom range',
		] );
	} );

	// A saved layout or a bookmark can still carry a period the design has since
	// dropped from the menu; the trigger names it rather than falling back to
	// bare dates.
	it( 'names an applied period the menu no longer offers', async () => {
		const user = userEvent.setup();
		renderDropdown( { appliedPresetId: 'last-90-days' } );

		expect( screen.getByRole( 'button', { name: /Last 90 days/ } ) ).toBeInTheDocument();

		await openMenu( user, 'Last 90 days' );
		expect(
			screen.queryByRole( 'menuitemradio', { name: 'Last 90 days' } )
		).not.toBeInTheDocument();
	} );

	it( 'checks the applied period', async () => {
		const user = userEvent.setup();
		renderDropdown();
		await openMenu( user, 'Last 30 days' );

		expect( screen.getByRole( 'menuitemradio', { name: 'Last 30 days' } ) ).toBeChecked();
		expect( screen.getByRole( 'menuitemradio', { name: 'Today' } ) ).not.toBeChecked();
	} );

	describe( 'opening focus', () => {
		beforeEach( () => jest.useFakeTimers() );
		afterEach( () => jest.useRealTimers() );

		it( 'opens on the applied period rather than the first', async () => {
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			renderDropdown();
			await openMenu( user, 'Last 30 days' );

			await waitFor( () =>
				expect( screen.getByRole( 'menuitemradio', { name: 'Last 30 days' } ) ).toHaveFocus()
			);
		} );

		it( 'opens on the first period when the applied one is not offered', async () => {
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			renderDropdown( { appliedPresetId: 'last-90-days' } );
			await openMenu( user, 'Last 90 days' );

			await waitFor( () =>
				expect( screen.getByRole( 'menuitemradio', { name: 'Today' } ) ).toHaveFocus()
			);
		} );

		it( 'focuses the menu surface rather than an option on a touch open', async () => {
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			renderDropdown();

			await user.pointer( {
				keys: '[TouchA]',
				target: screen.getByRole( 'button', { name: 'Last 30 days' } ),
			} );

			await waitFor( () => expect( screen.getByRole( 'dialog' ) ).toHaveFocus() );
		} );

		it( 'opens on Custom range when the applied period is custom', async () => {
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			renderDropdown( { appliedPresetId: 'custom' } );

			await openMenu( user, 'July 2026' );

			await waitFor( () =>
				expect( screen.getByRole( 'menuitemradio', { name: 'Custom range' } ) ).toHaveFocus()
			);
		} );
	} );

	it( 'applies a period on click, with no Apply step', async () => {
		const user = userEvent.setup();
		const { onSelect } = renderDropdown();
		await openMenu( user, 'Last 30 days' );

		await user.click( screen.getByRole( 'menuitemradio', { name: 'Last 7 days' } ) );

		expect( onSelect ).toHaveBeenCalledTimes( 1 );
		expect( onSelect ).toHaveBeenCalledWith(
			expect.objectContaining( { from: expect.any( Date ), to: expect.any( Date ) } ),
			'last-7-days'
		);
	} );

	it( 'offers only what the surface asks for', async () => {
		const user = userEvent.setup();
		renderDropdown( { presetIds: [ 'today', 'last-7-days' ], appliedPresetId: 'today' } );
		await openMenu( user, 'Today' );

		// Custom range is the menu's own, so it survives any narrowing.
		expect( screen.getAllByRole( 'menuitemradio' ).map( item => item.textContent ) ).toEqual( [
			'Today',
			'Last 7 days',
			'Custom range',
		] );
	} );

	it.each( [
		[ 'Last 30 days', {} ],
		[ 'All time', { appliedPresetId: 'all-time' } ],
	] as const )( 'describes the %s trigger with its exact dates', ( name, overrides ) => {
		renderDropdown( overrides );

		expect( screen.getByRole( 'button', { name } ) ).toHaveAccessibleDescription(
			/July 1.+31, 2026/
		);
	} );

	it( 'leaves an All time that WPCOM starts undated', () => {
		renderDropdown( { appliedPresetId: 'all-time', allTimeStartsOnServer: true } );

		expect( screen.getByRole( 'button', { name: 'All time' } ) ).not.toHaveAccessibleDescription();
	} );

	describe( 'tooltip', () => {
		beforeEach( () => jest.useFakeTimers() );
		afterEach( () => jest.useRealTimers() );

		it( 'spells the exact dates out in the trigger tooltip', async () => {
			const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
			renderDropdown();

			await user.hover( screen.getByRole( 'button', { name: 'Last 30 days' } ) );

			// Skip the always-mounted description mirror; only the popup proves the hover.
			await expect(
				screen.findByText( /July 1.+31, 2026/, { ignore: '[data-visually-hidden]' } )
			).resolves.toBeVisible();
		} );
	} );

	it( 'greys the trigger out while disabled and keeps the menu shut', async () => {
		const user = userEvent.setup();
		const { onSelect } = renderDropdown( { disabled: true } );

		const trigger = screen.getByRole( 'button', { name: 'Last 30 days' } );
		expect( trigger ).toHaveAttribute( 'aria-disabled', 'true' );

		await user.click( trigger );
		expect( screen.queryByRole( 'menu' ) ).not.toBeInTheDocument();
		expect( onSelect ).not.toHaveBeenCalled();
	} );
} );

describe( 'DatePeriodDropdown custom range', () => {
	const openCustom = async ( user: ReturnType< typeof userEvent.setup > ) => {
		await openMenu( user, 'Last 30 days' );
		await user.click( screen.getByRole( 'menuitemradio', { name: 'Custom range' } ) );
	};

	it( 'opens the calendar beside the list rather than closing the menu', async () => {
		const user = userEvent.setup();
		renderDropdown();

		await openCustom( user );

		expect( screen.getByRole( 'button', { name: 'Apply' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'menuitemradio', { name: 'Today' } ) ).toBeInTheDocument();
	} );

	// The calendar is the only thing that names a custom range, so the menu has
	// to land on it rather than on a list with nothing checked.
	it( 'lands on the calendar when the applied period is custom', async () => {
		const user = userEvent.setup();
		renderDropdown( { appliedPresetId: 'custom' } );

		await openMenu( user, 'July 2026' );

		expect( screen.getByRole( 'button', { name: 'Apply' } ) ).toBeInTheDocument();
	} );

	// The calendar stages `custom` from the moment a range is picked, and the
	// trigger names what is applied, so it must not follow the draft.
	it( 'keeps naming the applied period while the calendar stages a draft', async () => {
		const user = userEvent.setup();
		const { onChange } = renderDropdown();

		await openCustom( user );

		const days = within( screen.getByRole( 'grid' ) )
			.getAllByRole( 'button' )
			.filter( day => ! day.hasAttribute( 'disabled' ) );
		await user.click( days[ 0 ] );
		await user.click( days[ 4 ] );

		expect( onChange ).toHaveBeenCalledWith( expect.anything(), 'custom' );
		expect( screen.getByRole( 'button', { name: 'Last 30 days' } ) ).toBeInTheDocument();
	} );

	it( 'commits the draft on Apply', async () => {
		const user = userEvent.setup();
		const { onApply, onCancel } = renderDropdown( { canApply: true } );

		await openCustom( user );
		await user.click( screen.getByRole( 'button', { name: 'Apply' } ) );

		expect( onApply ).toHaveBeenCalledTimes( 1 );
		expect( onCancel ).not.toHaveBeenCalled();
	} );

	it( 'discards the draft on Cancel', async () => {
		const user = userEvent.setup();
		const { onApply, onCancel } = renderDropdown();

		await openCustom( user );
		await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

		expect( onCancel ).toHaveBeenCalledTimes( 1 );
		expect( onApply ).not.toHaveBeenCalled();
	} );

	// Closing through the trigger takes the same path as an outside click or Esc.
	it( 'discards the draft when closed without applying', async () => {
		const user = userEvent.setup();
		const { onApply, onCancel } = renderDropdown();

		await openCustom( user );
		await user.click( screen.getByRole( 'button', { name: 'Last 30 days' } ) );

		expect( onCancel ).toHaveBeenCalledTimes( 1 );
		expect( onApply ).not.toHaveBeenCalled();
	} );

	// Picking a period is an action of its own, and applies on the spot.
	it( 'does not report a discard when a period is picked', async () => {
		const user = userEvent.setup();
		const { onCancel, onSelect } = renderDropdown();

		await openMenu( user, 'Last 30 days' );
		await user.click( screen.getByRole( 'menuitemradio', { name: 'Last 7 days' } ) );

		expect( onSelect ).toHaveBeenCalledTimes( 1 );
		expect( onCancel ).not.toHaveBeenCalled();
	} );
} );

describe( 'DatePeriodDropdown calendar width', () => {
	afterEach( () => jest.mocked( useMediaQuery ).mockReturnValue( false ) );

	it( 'draws one month where the window has no room for two', async () => {
		const user = userEvent.setup();
		renderDropdown( { appliedPresetId: 'custom' } );

		await openMenu( user, 'July 2026' );

		expect( screen.getAllByRole( 'grid' ) ).toHaveLength( 1 );
	} );

	it( 'draws two months where the window has room', async () => {
		jest.mocked( useMediaQuery ).mockReturnValue( true );
		const user = userEvent.setup();
		renderDropdown( { appliedPresetId: 'custom' } );

		await openMenu( user, 'July 2026' );

		expect( screen.getAllByRole( 'grid' ) ).toHaveLength( 2 );
	} );
} );

describe( 'DatePeriodDropdown surface options', () => {
	it( 'leaves Custom range off a surface that offers common periods only', async () => {
		const user = userEvent.setup();
		renderDropdown( { withCustomRange: false } );

		await openMenu( user, 'Last 30 days' );

		expect(
			screen.queryByRole( 'menuitemradio', { name: 'Custom range' } )
		).not.toBeInTheDocument();
	} );

	// The comparison label follows the range being edited, so the panel has to
	// know when a draft is in flight.
	it( 'reports the menu opening and closing', async () => {
		const user = userEvent.setup();
		const onOpenChange = jest.fn();
		renderDropdown( { onOpenChange } );

		await openMenu( user, 'Last 30 days' );
		expect( onOpenChange ).toHaveBeenLastCalledWith( true );

		await user.click( screen.getByRole( 'button', { name: 'Last 30 days' } ) );
		expect( onOpenChange ).toHaveBeenLastCalledWith( false );
	} );
} );

describe( 'DatePeriodDropdown attention', () => {
	// eslint-disable-next-line testing-library/no-node-access -- the fill is aria-hidden by design, so the DOM is the only place to reach it.
	const overlay = () => document.querySelector( '.date-period-dropdown__attention' );

	it( 'draws nothing without an attention id', () => {
		renderDropdown();

		expect( overlay() ).toBeNull();
	} );

	it( 'draws the attention over the trigger while the id is set', () => {
		const view = renderDropdownView( { attentionId: 1 } );

		expect( screen.getByRole( 'button', { name: 'Last 30 days' } ) ).toContainElement(
			overlay() as HTMLElement
		);

		view.rerender( <DatePeriodDropdown { ...baseProps() } /> );
		expect( overlay() ).toBeNull();
	} );

	it( 'keeps the class its fill is isolated on when a surface adds one', () => {
		renderDropdown( { attentionId: 1, triggerProps: { className: 'surface-trigger' } } );

		expect( screen.getByRole( 'button', { name: 'Last 30 days' } ) ).toHaveClass(
			'date-period-dropdown__toggle',
			'surface-trigger'
		);
	} );

	it( 'restarts for a new id by drawing a fresh fill', () => {
		const view = renderDropdownView( { attentionId: 1 } );
		const first = overlay();

		view.rerender( <DatePeriodDropdown { ...baseProps() } attentionId={ 2 } /> );

		expect( overlay() ).not.toBeNull();
		expect( overlay() ).not.toBe( first );
	} );

	it( 'keeps an open menu open when the attention changes', async () => {
		const user = userEvent.setup();
		const props = baseProps();
		const view = render( <DatePeriodDropdown { ...props } /> );
		await openMenu( user, 'Last 30 days' );

		view.rerender( <DatePeriodDropdown { ...props } attentionId={ 1 } /> );

		expect( screen.getByRole( 'menu', { name: 'Period' } ) ).toBeInTheDocument();
	} );

	it( 'shows a locked preset that cannot be picked, explained by the lock notice', async () => {
		const user = userEvent.setup();
		const { onSelect } = renderDropdown( {
			lockedPresetIds: [ 'last-30-days' ],
			lockNotice: <p>Upgrade to see more.</p>,
		} );
		await openMenu( user, 'Last 30 days' );

		const locked = screen.getByRole( 'menuitemradio', { name: 'Last 30 days' } );
		await user.click( locked );

		expect( onSelect ).not.toHaveBeenCalled();
		expect( locked ).toHaveAttribute( 'aria-disabled', 'true' );
		expect( locked ).toHaveAccessibleDescription( 'Upgrade to see more.' );
		expect(
			screen.getByRole( 'menuitemradio', { name: 'Last 7 days' } )
		).not.toHaveAccessibleDescription();
		expect( screen.getByRole( 'menu', { name: 'Period' } ) ).not.toContainElement(
			screen.getByText( 'Upgrade to see more.' )
		);
	} );

	it( 'points a locked preset at no description when there is no lock notice', async () => {
		const user = userEvent.setup();
		renderDropdown( { lockedPresetIds: [ 'last-30-days' ] } );
		await openMenu( user, 'Last 30 days' );

		expect( screen.getByRole( 'menuitemradio', { name: 'Last 30 days' } ) ).not.toHaveAttribute(
			'aria-describedby'
		);
	} );
} );

describe( 'DatePeriodDropdown when the calendar crashes', () => {
	let consoleError: jest.SpyInstance;

	beforeEach( () => {
		consoleError = jest.spyOn( console, 'error' ).mockImplementation( () => undefined );
	} );

	afterEach( () => consoleError.mockRestore() );

	// A zone name this runtime's `Intl` does not know makes the calendar throw as it renders.
	it( 'keeps the period list and explains the missing calendar', async () => {
		const user = userEvent.setup();
		renderDropdown( { timeZone: 'Mars/Olympus' } );
		await openMenu( user, 'Last 30 days' );

		await user.click( screen.getByRole( 'menuitemradio', { name: 'Custom range' } ) );

		expect( screen.getByRole( 'alert' ) ).toHaveTextContent( /The calendar couldn't be shown/ );
		expect( screen.getByRole( 'menuitemradio', { name: 'Today' } ) ).toBeInTheDocument();
		expect( screen.getByRole( 'button', { name: 'Last 30 days' } ) ).toBeInTheDocument();
	} );
} );
