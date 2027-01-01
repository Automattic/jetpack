/**
 * @jest-environment <rootDir>/tests/environment-los-angeles.mjs
 */

import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import PeriodControl, {
	getPeriodHeading,
} from '../../src/dashboard/stats/components/period-control';
import { getDefaultSelection } from '../../src/dashboard/stats/range';

const previousLang = document.documentElement.lang;

beforeEach( () => {
	jest.useFakeTimers( { doNotFake: [ 'nextTick', 'setImmediate' ] } );
	// 2026-01-01 in UTC, still 2025-12-31 in America/Los_Angeles so year, month, and day differ.
	jest.setSystemTime( new Date( '2026-01-01T02:00:00Z' ) );
	document.documentElement.lang = 'en-US';
} );

afterEach( () => {
	jest.useRealTimers();
	document.documentElement.lang = previousLang;
} );

const openPicker = async () => {
	const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
	const onChange = jest.fn();
	render( <PeriodControl value={ getDefaultSelection() } onChange={ onChange } /> );
	await user.click( screen.getByRole( 'button', { name: 'Dec 3, 2025 to Jan 1, 2026' } ) );
	return {
		user,
		onChange,
		dialog: screen.getByRole( 'dialog', { name: 'Select a date range' } ),
	};
};

describe( 'PeriodControl', () => {
	it( 'formats custom range headings in UTC', () => {
		expect(
			getPeriodHeading( {
				period: 'custom',
				range: { from: '2026-01-01', to: '2026-01-01' },
			} )
		).toBe( 'Jan 1, 2026 to Jan 1, 2026' );
	} );

	it( 'shows UTC active preset and calendar bounds outside UTC', async () => {
		const { dialog } = await openPicker();

		expect( within( dialog ).getByRole( 'button', { name: 'Last 30 days' } ) ).toHaveAttribute(
			'aria-pressed',
			'true'
		);

		const jan1 = within( dialog ).getByRole( 'button', { name: /January 1, 2026/i } );
		expect( jan1 ).toHaveAccessibleName( /today/i );
		expect( jan1 ).toBeEnabled();

		expect( within( dialog ).getByRole( 'button', { name: /January 2, 2026/i } ) ).toBeDisabled();
	} );

	it.each( [
		[ 'Today', { period: 'custom', range: { from: '2026-01-01', to: '2026-01-01' } } ],
		[ 'Last 90 days', { period: '90d', range: { from: '2025-10-04', to: '2026-01-01' } } ],
		[ 'Month to date', { period: 'custom', range: { from: '2026-01-01', to: '2026-01-01' } } ],
		[ 'Year to date', { period: 'custom', range: { from: '2026-01-01', to: '2026-01-01' } } ],
	] )( 'emits UTC range when picking %s outside UTC', async ( presetName, expected ) => {
		const { user, onChange, dialog } = await openPicker();

		await user.click( within( dialog ).getByRole( 'button', { name: presetName } ) );

		expect( onChange ).toHaveBeenCalledWith( expected );
	} );

	it( 'emits UTC range and matches preset when picking dates on the calendar', async () => {
		const { user, onChange, dialog } = await openPicker();

		await user.click( within( dialog ).getByRole( 'button', { name: /December 26, 2025/i } ) );
		await user.click( within( dialog ).getByRole( 'button', { name: /January 1, 2026/i } ) );

		expect( onChange ).toHaveBeenCalledWith( {
			period: '7d',
			range: { from: '2025-12-26', to: '2026-01-01' },
		} );
	} );
} );
