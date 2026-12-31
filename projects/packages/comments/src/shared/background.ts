/**
 * The background an element shows against: the first ancestor that paints one.
 *
 * @param element - The element on the page.
 * @return The colour, or an empty string where no ancestor paints one.
 */
export const paintedBackground = ( element: Element ): string => {
	for ( let node = element.parentElement; node; node = node.parentElement ) {
		const { backgroundColor } = getComputedStyle( node );
		if ( backgroundColor !== 'rgba(0, 0, 0, 0)' && backgroundColor !== 'transparent' ) {
			return backgroundColor;
		}
	}

	return '';
};
