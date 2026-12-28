import { render, screen } from '@testing-library/react';
import { BarChartUnresponsive } from '../../../bar-chart/bar-chart';
import { LineChartUnresponsive } from '../../../line-chart/line-chart';
import type { SeriesData } from '../../../../types';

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
const charts = ( date: Date ) => [
	[
		'a bar chart',
		<BarChartUnresponsive
			key="bar"
			width={ 500 }
			height={ 300 }
			data={ data }
			cutoffDate={ date }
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
