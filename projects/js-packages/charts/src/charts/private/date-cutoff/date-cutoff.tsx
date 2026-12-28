import { DataContext } from '@visx/xychart';
import { useContext } from 'react';
import styles from './date-cutoff.module.scss';
import { getCutoffPosition } from './get-cutoff-position';
import type { JSX } from 'react';

interface DateCutoffProps {
	/** The first date with data. */
	date: Date;
	/** `shade` goes behind the series and `line` over them, so a bar the date cuts doesn't hide the line. */
	layer: 'shade' | 'line';
}

/**
 * Shades the plot before a date, or draws the line at it. Must be inside `<XYChart>`.
 *
 * @param root0       - Component props.
 * @param root0.date  - The first date with data.
 * @param root0.layer - Which part to draw.
 * @return The shade or the line, or null when there is nothing to draw.
 */
export function DateCutoff( { date, layer }: DateCutoffProps ): JSX.Element | null {
	const { xScale, margin, innerHeight } = useContext( DataContext );
	const position = getCutoffPosition( xScale as Parameters< typeof getCutoffPosition >[ 0 ], date );

	// Past the axis end the whole plot is shaded, and a line on the border would misplace the date.
	if ( position === null || ! innerHeight || ( layer === 'line' && position.pastEnd ) ) {
		return null;
	}

	const top = margin?.top ?? 0;
	const rangeStart = Number( xScale?.range()[ 0 ] ?? 0 );

	return layer === 'shade' ? (
		<rect
			className={ styles[ 'date-cutoff__shade' ] }
			x={ rangeStart }
			y={ top }
			width={ Math.max( position.x - rangeStart, 0 ) }
			height={ innerHeight }
			data-testid="date-cutoff-shade"
		/>
	) : (
		<line
			className={ styles[ 'date-cutoff__line' ] }
			x1={ position.x }
			x2={ position.x }
			y1={ top }
			y2={ top + innerHeight }
			data-testid="date-cutoff-line"
		/>
	);
}
