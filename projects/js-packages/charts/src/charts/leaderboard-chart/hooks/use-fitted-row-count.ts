import { useCallback, useLayoutEffect, useRef, useState } from 'react';

/**
 * Fractional layout rounding can put a row's bottom a hair past the container's
 * without any visible clipping. Allow that much slack before hiding a row.
 *
 * Exported so tests and stories assert against the real tolerance rather than
 * restating it.
 */
export const SUBPIXEL_TOLERANCE = 0.5;

const NO_PINNED_ROWS: readonly number[] = [];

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
 * With pinned rows or an overflow row the count comes from every row's height instead, as
 * the rows shown are no longer one leading run.
 *
 * @param enabled       - Whether to measure at all. When false every row fits.
 * @param rowCount      - Total number of rows rendered.
 * @param data          - Rendered row data, whose geometry may change without changing the count.
 * @param pinnedIndices - Rows kept after the others when rows are hidden. Must be a stable array.
 * @param foldsOverflow - Whether one overflow row stands in for the hidden rows.
 * @return Ref for the content container and which rows fit.
 */
export function useFittedRowCount(
	enabled: boolean,
	rowCount: number,
	data: unknown,
	pinnedIndices: readonly number[] = NO_PINNED_ROWS,
	foldsOverflow = false
) {
	const contentRef = useRef< HTMLDivElement | null >( null );
	const [ fittedCount, setFittedCount ] = useState( rowCount );
	// Rows shown after the leading ones: the overflow row when one is needed, then the pinned rows.
	const [ tailCount, setTailCount ] = useState( 0 );
	const [ needsOverflow, setNeedsOverflow ] = useState( false );
	const [ isMeasurable, setIsMeasurable ] = useState( true );
	// The tallest the overflow row has been for this data, so its own height cannot flip the count.
	const overflowHeight = useRef( 0 );
	const measuredData = useRef( data );
	const ordersRows = pinnedIndices.length > 0 || foldsOverflow;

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

		if ( ordersRows ) {
			const rects: ( DOMRect | undefined )[] = [];
			rows.forEach( row => {
				const index = Number( row.getAttribute( 'data-row-index' ) );
				if ( Number.isInteger( index ) && index >= 0 && index < rowCount ) {
					rects[ index ] = row.getBoundingClientRect();
				}
			} );
			const measured = rects.filter( ( rect ): rect is DOMRect => rect !== undefined );
			if ( measured.length === 0 ) {
				setIsMeasurable( false );
				setFittedCount( rowCount );
				setTailCount( 0 );
				setNeedsOverflow( false );
				return;
			}
			setIsMeasurable( true );

			const overflowRow = content.querySelector< HTMLElement >(
				':scope > [data-leaderboard-grid] > [data-row-overflow]'
			);
			const overflowRect = overflowRow?.getBoundingClientRect();
			const laidOut = [ ...measured, ...( overflowRect ? [ overflowRect ] : [] ) ].sort(
				( a, b ) => a.top - b.top
			);
			const gap = laidOut.length > 1 ? Math.max( 0, laidOut[ 1 ].top - laidOut[ 0 ].bottom ) : 0;
			const available =
				content.getBoundingClientRect().bottom + SUBPIXEL_TOLERANCE - laidOut[ 0 ].top;
			const heightOf = ( index: number ) => {
				const rect = rects[ index ];
				return rect ? rect.bottom - rect.top : 0;
			};
			const stack = ( heights: number[] ) =>
				heights.reduce( ( sum, height ) => sum + height, 0 ) +
				gap * Math.max( 0, heights.length - 1 );

			const pinned = new Set( pinnedIndices );
			const leading: number[] = [];
			const tail: number[] = [];
			for ( let index = 0; index < rowCount; index++ ) {
				( pinned.has( index ) ? tail : leading ).push( heightOf( index ) );
			}

			const settle = ( fits: number, shownTail: number, overflow: boolean ) => {
				setFittedCount( current => ( current === fits ? current : fits ) );
				setTailCount( current => ( current === shownTail ? current : shownTail ) );
				setNeedsOverflow( current => ( current === overflow ? current : overflow ) );
			};

			if ( stack( [ ...leading, ...tail ] ) <= available ) {
				settle( leading.length, tail.length, false );
				return;
			}

			if ( foldsOverflow ) {
				// Not rendered yet on the pass that first needs it: a leading row stands in until it is.
				const height = overflowRect
					? overflowRect.bottom - overflowRect.top
					: ( leading[ leading.length - 1 ] ?? 0 );
				overflowHeight.current = Math.max( overflowHeight.current, height );
				tail.unshift( overflowHeight.current );
			}

			for ( let fits = leading.length - 1; fits >= 0; fits-- ) {
				if ( stack( [ ...leading.slice( 0, fits ), ...tail ] ) <= available ) {
					settle( fits, tail.length, foldsOverflow );
					return;
				}
			}

			// Not even the tail fits whole: show as much of it as does.
			let shownTail = tail.length;
			while ( shownTail > 0 && stack( tail.slice( 0, shownTail ) ) > available ) {
				shownTail--;
			}
			settle( 0, shownTail, foldsOverflow );
			return;
		}

		const rowBottoms: number[] = [];
		rows.forEach( row => {
			const index = Number( row.getAttribute( 'data-row-index' ) );
			// An unparseable index would write a non-numeric key, leaving a hole
			// that silently truncates the scan below at the preceding row.
			if ( ! Number.isInteger( index ) || index < 0 || index >= rowCount ) {
				return;
			}
			const { bottom } = row.getBoundingClientRect();
			rowBottoms[ index ] = Math.max( rowBottoms[ index ] ?? -Infinity, bottom );
		} );

		// Fail open. If the rows cannot be measured at all — a changed DOM shape,
		// a detached container — falling back to the scrollable default keeps the
		// data reachable, where hiding every row reads as a broken tile.
		if ( rowBottoms.length === 0 ) {
			setIsMeasurable( false );
			setFittedCount( rowCount );
			setTailCount( 0 );
			setNeedsOverflow( false );
			return;
		}
		setIsMeasurable( true );

		const contentBottom = content.getBoundingClientRect().bottom + SUBPIXEL_TOLERANCE;

		let fits = 0;
		while ( fits < rowBottoms.length && rowBottoms[ fits ] <= contentBottom ) {
			fits++;
		}

		// Bail before setState: setState inside a ResizeObserver callback is the
		// usual way this grows a render loop.
		setFittedCount( current => ( current === fits ? current : fits ) );
		setTailCount( 0 );
		setNeedsOverflow( false );
	}, [ rowCount, ordersRows, pinnedIndices, foldsOverflow ] );

	// Measure after row data changes so geometry updates are caught even when the
	// row count and the grid's overall size stay the same (for example, one label
	// wraps while another unwraps after a same-length data update).
	useLayoutEffect( () => {
		if ( ! enabled ) {
			setFittedCount( rowCount );
			setTailCount( 0 );
			setNeedsOverflow( false );
			return;
		}

		if ( measuredData.current !== data ) {
			measuredData.current = data;
			overflowHeight.current = 0;
		}
		measure();
		// The overflow row mounts once it is needed, and has to be measured in turn.
	}, [ enabled, rowCount, data, measure, needsOverflow ] );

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
		tailCount: enabled ? tailCount : 0,
		needsOverflow: enabled && needsOverflow,
		ordersRows,
		isMeasurable,
	};
}
