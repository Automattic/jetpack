import { DataContext } from '@visx/xychart';
import { useContext } from 'react';
import styles from './date-cutoff.module.scss';
import { getCutoffPosition } from './get-cutoff-position';
import type { JSX, ReactNode } from 'react';

// Narrower than this, a label would wrap a word per line.
const MIN_LABEL_WIDTH = 120;

interface DateCutoffProps {
	/** The first date with data. */
	date: Date;
	/** `shade` goes behind the series, and `line` and `label` over them, so a bar the date cuts doesn't hide them. */
	layer: 'shade' | 'line' | 'label';
	/** What the `label` layer draws in the shaded area. */
	label?: ReactNode;
}

/**
 * Shades the plot before a date, or draws the line at it. Must be inside `<XYChart>`.
 *
 * @param root0       - Component props.
 * @param root0.date  - The first date with data.
 * @param root0.layer - Which part to draw.
 * @param root0.label - What the label layer draws.
 * @return The shade, the line or the label, or null when there is nothing to draw.
 */
export function DateCutoff( { date, layer, label }: DateCutoffProps ): JSX.Element | null {
	const { xScale, margin, innerHeight } = useContext( DataContext );
	const position = getCutoffPosition( xScale as Parameters< typeof getCutoffPosition >[ 0 ], date );

	// Past the axis end the whole plot is shaded, and a line on the border would misplace the date.
	if ( position === null || ! innerHeight || ( layer === 'line' && position.pastEnd ) ) {
		return null;
	}

	const top = margin?.top ?? 0;
	const rangeStart = Number( xScale?.range()[ 0 ] ?? 0 );
	const shadeWidth = Math.max( position.x - rangeStart, 0 );

	if ( layer === 'label' ) {
		return label && shadeWidth >= MIN_LABEL_WIDTH ? (
			<foreignObject
				className={ styles[ 'date-cutoff__label' ] }
				x={ rangeStart }
				y={ top }
				width={ shadeWidth }
				height={ innerHeight }
			>
				<div className={ styles[ 'date-cutoff__label-content' ] } data-testid="date-cutoff-label">
					{ /* One flex item, so the spaces between its text and links survive. */ }
					<span>{ label }</span>
				</div>
			</foreignObject>
		) : null;
	}

	return layer === 'shade' ? (
		<rect
			className={ styles[ 'date-cutoff__shade' ] }
			x={ rangeStart }
			y={ top }
			width={ shadeWidth }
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
