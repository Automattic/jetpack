import { useCallback, useLayoutEffect, useRef, useState } from 'react';

/**
 * Fractional layout rounding can put a row's bottom a hair past the container's
 * without any visible clipping. Allow that much slack before hiding a row.
 *
 * Exported so tests and stories assert against the real tolerance rather than
 * restating it.
 */
export const SUBPIXEL_TOLERANCE = 0.5;

/**
 * Counts how many leading rows fit inside the content container.
 *
 * Rows are read from the DOM rather than derived from constants: row height
 * depends on `--a8c-charts-dimension-leaderboard-row-gap`, label wrapping, and
 * whatever a caller renders as a label, so any restated number would drift.
 *
 * Every row is a `listitem` div, a direct grid child marked with `data-row-index`;
 * interactive rows hold a button inside it.
 *
 * @param enabled  - Whether to measure at all. When false every row fits.
 * @param rowCount - Total number of rows rendered.
 * @param data     - Rendered row data, whose geometry may change without changing the count.
 * @return Ref for the content container, the rows that fit, and the rows there is room for.
 */
export function useFittedRowCount( enabled: boolean, rowCount: number, data: unknown ) {
	const contentRef = useRef< HTMLDivElement | null >( null );
	const [ fittedCount, setFittedCount ] = useState( rowCount );
	const [ capacity, setCapacity ] = useState( rowCount );
	const [ isMeasurable, setIsMeasurable ] = useState( true );

	const measure = useCallback( () => {
		const content = contentRef.current;
		if ( ! content ) {
			return;
		}

		// Switching from the default scrollable mode can leave the content at a
		// non-zero scroll offset, which would shift every measurement below.
		content.scrollTop = 0;

		const rows = content.querySelectorAll< HTMLElement >(
			':scope > [data-leaderboard-grid] > [data-row-index]'
		);

		const rowBottoms: number[] = [];
		let firstTop = Infinity;
		rows.forEach( row => {
			const index = Number( row.getAttribute( 'data-row-index' ) );
			// An unparseable index would write a non-numeric key, leaving a hole
			// that silently truncates the scan below at the preceding row.
			if ( ! Number.isInteger( index ) || index < 0 || index >= rowCount ) {
				return;
			}
			const { top, bottom } = row.getBoundingClientRect();
			rowBottoms[ index ] = Math.max( rowBottoms[ index ] ?? -Infinity, bottom );
			if ( index === 0 ) {
				firstTop = Math.min( firstTop, top );
			}
		} );

		// Fail open. If the rows cannot be measured at all — a changed DOM shape,
		// a detached container — falling back to the scrollable default keeps the
		// data reachable, where hiding every row reads as a broken tile.
		if ( rowBottoms.length === 0 ) {
			setIsMeasurable( false );
			setFittedCount( rowCount );
			setCapacity( rowCount );
			return;
		}
		setIsMeasurable( true );

		const contentBottom = content.getBoundingClientRect().bottom + SUBPIXEL_TOLERANCE;

		let fits = 0;
		while ( fits < rowBottoms.length && rowBottoms[ fits ] <= contentBottom ) {
			fits++;
		}

		// How many rows of this size the container has room for, past the ones rendered: the
		// rows' average pitch, from the first row's top to the last row's bottom, measured against
		// the content height. A caller that folds its own tail reads it to decide how many rows
		// to build.
		const measured = rowBottoms.length;
		const pitch = ( rowBottoms[ measured - 1 ] - firstTop ) / measured;
		const room = pitch > 0 ? Math.floor( ( contentBottom - firstTop ) / pitch ) : fits;

		// Bail before setState: setState inside a ResizeObserver callback is the
		// usual way this grows a render loop.
		setFittedCount( current => ( current === fits ? current : fits ) );
		setCapacity( current => ( current === room ? current : room ) );
	}, [ rowCount ] );

	// Measure after row data changes so geometry updates are caught even when the
	// row count and the grid's overall size stay the same (for example, one label
	// wraps while another unwraps after a same-length data update).
	useLayoutEffect( () => {
		if ( ! enabled ) {
			setFittedCount( rowCount );
			setCapacity( rowCount );
			return;
		}

		measure();
	}, [ enabled, rowCount, data, measure ] );

	useLayoutEffect( () => {
		if ( ! enabled ) {
			return;
		}

		const content = contentRef.current;
		if ( ! content ) {
			return;
		}

		const observer = new ResizeObserver( measure );
		// The container catches tile resizing; the grid catches font, image,
		// theme, or label changes that alter row geometry on an unchanged tile.
		observer.observe( content );
		const grid = content.querySelector< HTMLElement >( ':scope > [data-leaderboard-grid]' );
		if ( grid ) {
			observer.observe( grid );
		}

		return () => observer.disconnect();
	}, [ enabled, rowCount, measure ] );

	return {
		contentRef,
		fittedCount: enabled ? fittedCount : rowCount,
		capacity: enabled ? capacity : rowCount,
		isMeasurable,
	};
}
