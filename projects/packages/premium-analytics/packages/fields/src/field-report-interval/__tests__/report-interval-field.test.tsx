/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import { ReportIntervalField } from '../report-interval-field';
import type { ReportParamsFieldAttributes } from '../../field-report-params';
import type { ComponentType } from 'react';

type Element = { value: string; label: string };

type ControlProps = {
	data: Partial< ReportParamsFieldAttributes >;
	field: { elements?: Element[] };
	onChange: ( next: Partial< ReportParamsFieldAttributes > ) => void;
};

const Control = ReportIntervalField as unknown as ComponentType< ControlProps >;

const MULTI_YEAR = { from: '2022-01-01T00:00:00.000Z', to: '2026-10-06T23:59:59.999Z' };

function renderControl(
	reportParams: ControlProps[ 'data' ][ 'reportParams' ],
	elements?: Element[]
) {
	const onChange = jest.fn();

	render( <Control data={ { reportParams } } field={ { elements } } onChange={ onChange } /> );

	return { onChange };
}

describe( 'ReportIntervalField', () => {
	it( "saves a pick on the item's report params, beside the window they name", async () => {
		const user = userEvent.setup();
		const { onChange } = renderControl( { preset: 'last-30-days' } );

		await user.click( screen.getByRole( 'button', { name: 'By days' } ) );
		await user.click( screen.getByRole( 'menuitemradio', { name: 'By weeks' } ) );

		expect( onChange ).toHaveBeenCalledWith( {
			reportParams: { preset: 'last-30-days', interval: 'week' },
		} );
	} );

	// A host reads an edit off what it changed, so a re-pick must not reach it as one.
	it( 'saves nothing for a pick of the bucket the report params already carry', async () => {
		const user = userEvent.setup();
		const { onChange } = renderControl( { preset: 'last-30-days', interval: 'week' } );

		await user.click( screen.getByRole( 'button', { name: 'By weeks' } ) );
		await user.click( screen.getByRole( 'menuitemradio', { name: 'By weeks' } ) );

		expect( onChange ).not.toHaveBeenCalled();
	} );

	it( 'offers only the buckets the field lists', async () => {
		const user = userEvent.setup();

		renderControl( MULTI_YEAR, [
			{ value: 'day', label: 'Day' },
			{ value: 'month', label: 'Month' },
		] );
		await user.click( screen.getByRole( 'button', { name: 'By months' } ) );

		expect( screen.getAllByRole( 'menuitemradio' ).map( item => item.textContent ) ).toEqual( [
			'By months',
		] );
	} );
} );
