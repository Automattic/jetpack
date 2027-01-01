import { render, screen } from '@testing-library/react';
import { BarChartUnresponsive } from '../../../bar-chart/bar-chart';
import { LineChartUnresponsive } from '../../../line-chart/line-chart';
import type { SeriesData } from '../../../../types';
import type { JSX } from 'react';

jest.mock( '../../../../hooks/use-element-size', () => ( {
	useElementSize: () => [ jest.fn(), 500, 300 ],
} ) );

const data: SeriesData[] = [
	{
		label: 'Views',
		data: [ '2026-09-01', '2026-10-01', '2026-11-01', '2026-12-01' ].map( ( day, index ) => ( {
			date: new Date( `${ day }T00:00:00Z` ),
			value: index + 1,
		} ) ),
		options: {},
	},
];
const cutoffDate = new Date( '2026-11-21T00:00:00Z' );
const LABEL = (
	<>
		Your plan includes data from November 21. <a href="#upgrade">Upgrade</a>
	</>
);
const charts = ( date: Date, cutoffLabel?: JSX.Element ) => [
	[
		'a bar chart',
		<BarChartUnresponsive
			key="bar"
			width={ 500 }
			height={ 300 }
			data={ data }
			cutoffDate={ date }
			cutoffLabel={ cutoffLabel }
		/>,
	],
	[
		'a line chart',
		<LineChartUnresponsive
			key="line"
			width={ 500 }
			height={ 300 }
			data={ data }
			withGradientFill={ false }
			cutoffDate={ date }
			cutoffLabel={ cutoffLabel }
		/>,
	],
];

describe( 'cutoffDate', () => {
	it.each( charts( cutoffDate ) )(
		'shades the plot before the date and draws a line at it on %s',
		( _, chart ) => {
			render( chart );

			const line = screen.getByTestId( 'date-cutoff-line' );
			const shade = screen.getByTestId( 'date-cutoff-shade' );
			const lineX = Number( line.getAttribute( 'x1' ) );

			expect( lineX ).toBeGreaterThan( 0 );
			expect(
				Number( shade.getAttribute( 'x' ) ) + Number( shade.getAttribute( 'width' ) )
			).toBeCloseTo( lineX );
		}
	);

	it.each( charts( new Date( '2027-03-01T00:00:00Z' ) ) )(
		'shades the whole plot and draws no line for a date past the axis on %s',
		( _, chart ) => {
			render( chart );

			expect( screen.getByTestId( 'date-cutoff-shade' ) ).toBeInTheDocument();
			expect( screen.queryByTestId( 'date-cutoff-line' ) ).not.toBeInTheDocument();
		}
	);

	it.each( charts( cutoffDate, LABEL ) )(
		'draws the label in the shaded area on %s',
		( _, chart ) => {
			render( chart );

			expect( screen.getByTestId( 'date-cutoff-label' ).childNodes ).toHaveLength( 1 );
			expect( screen.getByTestId( 'date-cutoff-label' ) ).toHaveTextContent(
				'Your plan includes data from November 21. Upgrade'
			);
			expect( screen.getByRole( 'link', { name: 'Upgrade' } ) ).toBeInTheDocument();
		}
	);

	it.each( charts( new Date( '2026-09-05T00:00:00Z' ), LABEL ) )(
		'leaves the label out of a shade too narrow for it on %s',
		( _, chart ) => {
			render( chart );

			expect( screen.getByTestId( 'date-cutoff-shade' ) ).toBeInTheDocument();
			expect( screen.queryByTestId( 'date-cutoff-label' ) ).not.toBeInTheDocument();
		}
	);

	it( 'leaves a horizontal bar chart alone', () => {
		render(
			<BarChartUnresponsive
				width={ 500 }
				height={ 300 }
				data={ data }
				orientation="horizontal"
				cutoffDate={ cutoffDate }
			/>
		);

		expect( screen.queryByTestId( 'date-cutoff-line' ) ).not.toBeInTheDocument();
	} );
} );
