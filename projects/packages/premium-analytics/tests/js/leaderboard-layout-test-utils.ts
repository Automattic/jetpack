const ROW_HEIGHT = 40;

const orderOf = ( element: Element ) => Number( ( element as HTMLElement ).style.order ) || 0;

const isRow = ( element: Element ) =>
	element.hasAttribute( 'data-row-index' ) || element.hasAttribute( 'data-row-overflow' );

/**
 * Lay a leaderboard out as its `fitRows` measures it, since jsdom lays nothing out: 40px rows
 * in a box with room for `fittingRows` of them.
 *
 * @param fittingRows - Rows the leaderboard's box has room for.
 * @return The spy, to restore the real measurements with.
 */
export function mockLeaderboardLayout( fittingRows: number ): jest.SpyInstance {
	const original = Element.prototype.getBoundingClientRect;

	return jest.spyOn( Element.prototype, 'getBoundingClientRect' ).mockImplementation( function (
		this: Element
	) {
		if ( this.querySelector( ':scope > [data-leaderboard-grid]' ) ) {
			const height = fittingRows * ROW_HEIGHT;
			return { top: 0, bottom: height, height } as DOMRect;
		}
		if ( ! isRow( this ) || ! this.parentElement ) {
			return original.call( this );
		}

		// As CSS lays the grid out: by `order`, then DOM order. A headings row takes no room from the rows.
		const position = Array.from( this.parentElement.children )
			.filter( isRow )
			.sort( ( a, b ) => orderOf( a ) - orderOf( b ) )
			.indexOf( this );
		const top = position * ROW_HEIGHT;
		return { top, bottom: top + ROW_HEIGHT, height: ROW_HEIGHT } as DOMRect;
	} );
}
