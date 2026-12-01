/**
 * External dependencies
 */
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
/**
 * Internal dependencies
 */
import { ReportComparisonField } from '../report-comparison-field';
import type { ReportParamsFieldAttributes } from '../../field-report-params';
import type { ComponentType } from 'react';

type Attributes = Partial< ReportParamsFieldAttributes >;

type ControlProps = {
	data: Attributes;
	field: Record< string, never >;
	onChange: ( next: Attributes ) => void;
};

const Control = ReportComparisonField as unknown as ComponentType< ControlProps >;

const RANGE = { preset: 'custom', from: '2026-01-01', to: '2026-01-15' } as const;

describe( 'ReportComparisonField', () => {
	it( "saves a pick on the item's report params, and names it once it reads them back", async () => {
		const user = userEvent.setup();
		const onChange = jest.fn< void, [ Attributes ] >();
		const { rerender } = render(
			<Control data={ { reportParams: RANGE } } field={ {} } onChange={ onChange } />
		);

		await user.click( screen.getByRole( 'button', { name: 'Compare' } ) );
		const [ option ] = screen.getAllByRole( 'menuitemradio' );
		const label = option.textContent ?? '';
		await user.click( option );

		const [ [ { reportParams } ] ] = onChange.mock.calls;
		expect( reportParams ).toMatchObject( { ...RANGE, comp: '1' } );
		expect( reportParams?.compare_preset ).toBeTruthy();
		expect( reportParams?.compare_from ).toBeTruthy();
		expect( reportParams?.compare_to ).toBeTruthy();

		rerender( <Control data={ { reportParams } } field={ {} } onChange={ onChange } /> );

		expect( screen.getByRole( 'button', { name: label } ) ).toBeInTheDocument();
	} );

	// A host reads an edit off what it changed, so a re-pick must not reach it as one.
	it( 'saves nothing for a pick of what the report params already carry', async () => {
		const user = userEvent.setup();
		const onChange = jest.fn< void, [ Attributes ] >();
		const { rerender } = render(
			<Control data={ { reportParams: RANGE } } field={ {} } onChange={ onChange } />
		);

		await user.click( screen.getByRole( 'button', { name: 'Compare' } ) );
		await user.click( screen.getByRole( 'menuitemradio', { name: 'No comparison' } ) );

		expect( onChange ).not.toHaveBeenCalled();

		await user.click( screen.getByRole( 'button', { name: 'Compare' } ) );
		const [ option ] = screen.getAllByRole( 'menuitemradio' );
		const label = option.textContent ?? '';
		await user.click( option );
		const [ [ compared ] ] = onChange.mock.calls;
		rerender( <Control data={ compared } field={ {} } onChange={ onChange } /> );

		await user.click( screen.getByRole( 'button', { name: label } ) );
		await user.click( screen.getByRole( 'menuitemradio', { name: label } ) );

		expect( onChange ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'clears the comparison and keeps the window', async () => {
		const user = userEvent.setup();
		const onChange = jest.fn< void, [ Attributes ] >();
		const { rerender } = render(
			<Control data={ { reportParams: RANGE } } field={ {} } onChange={ onChange } />
		);

		await user.click( screen.getByRole( 'button', { name: 'Compare' } ) );
		const [ option ] = screen.getAllByRole( 'menuitemradio' );
		const label = option.textContent ?? '';
		await user.click( option );
		const [ [ compared ] ] = onChange.mock.calls;
		rerender( <Control data={ compared } field={ {} } onChange={ onChange } /> );

		await user.click( screen.getByRole( 'button', { name: label } ) );
		await user.click( screen.getByRole( 'menuitemradio', { name: 'No comparison' } ) );

		expect( onChange ).toHaveBeenLastCalledWith( {
			reportParams: {
				...RANGE,
				comp: undefined,
				compare_from: undefined,
				compare_to: undefined,
				compare_preset: undefined,
			},
		} );
	} );
} );
