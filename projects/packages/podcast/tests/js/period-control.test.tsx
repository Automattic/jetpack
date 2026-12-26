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

afterEach( () => {
	jest.useRealTimers();
	document.documentElement.lang = previousLang;
} );

describe( 'PeriodControl', () => {
	it( 'uses UTC dates for presets, labels, and calendar bounds outside UTC', async () => {
		jest.useFakeTimers( { doNotFake: [ 'nextTick', 'setImmediate' ] } );
		jest.setSystemTime( new Date( '2026-05-16T02:00:00Z' ) );
		document.documentElement.lang = 'en-US';

		const user = userEvent.setup( { advanceTimers: jest.advanceTimersByTime } );
		const onChange = jest.fn();
		const selection = getDefaultSelection();

		expect(
			getPeriodHeading( {
				period: 'custom',
				range: { from: '2026-05-16', to: '2026-05-16' },
			} )
		).toBe( 'May 16, 2026 to May 16, 2026' );

		render( <PeriodControl value={ selection } onChange={ onChange } /> );

		const trigger = screen.getByRole( 'button', { name: 'Apr 17, 2026 to May 16, 2026' } );
		await user.click( trigger );

		const dialog = screen.getByRole( 'dialog', { name: 'Select a date range' } );
		expect( within( dialog ).getByRole( 'button', { name: 'Last 30 days' } ) ).toHaveAttribute(
			'aria-pressed',
			'true'
		);

		const may16 = within( dialog ).getByRole( 'button', { name: /May 16, 2026/i } );
		expect( may16 ).toHaveAccessibleName( /today/i );
		expect( may16 ).toBeEnabled();

		const may17 = within( dialog ).getByRole( 'button', { name: /May 17, 2026/i } );
		expect( may17 ).toBeDisabled();

		const presetCases = [
			[ 'Today', { period: 'custom', range: { from: '2026-05-16', to: '2026-05-16' } } ],
			[ 'Yesterday', { period: 'custom', range: { from: '2026-05-15', to: '2026-05-15' } } ],
			[ 'Month to date', { period: 'custom', range: { from: '2026-05-01', to: '2026-05-16' } } ],
			[ 'Year to date', { period: 'custom', range: { from: '2026-01-01', to: '2026-05-16' } } ],
			[ 'Last 7 days', { period: '7d', range: { from: '2026-05-10', to: '2026-05-16' } } ],
		] as const;

		for ( const [ presetName, expected ] of presetCases ) {
			if ( ! screen.queryByRole( 'dialog', { name: 'Select a date range' } ) ) {
				await user.click( trigger );
			}
			onChange.mockClear();
			await user.click( screen.getByRole( 'button', { name: presetName } ) );
			expect( onChange ).toHaveBeenCalledWith( expected );
		}

		await user.click( trigger );
		const calendarDialog = screen.getByRole( 'dialog', { name: 'Select a date range' } );
		onChange.mockClear();
		await user.click( within( calendarDialog ).getByRole( 'button', { name: /May 10, 2026/i } ) );
		await user.click( within( calendarDialog ).getByRole( 'button', { name: /May 16, 2026/i } ) );
		expect( onChange ).toHaveBeenCalledWith( {
			period: '7d',
			range: { from: '2026-05-10', to: '2026-05-16' },
		} );
	} );
} );
