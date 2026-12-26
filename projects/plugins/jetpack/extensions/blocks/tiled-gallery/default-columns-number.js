const DEFAULT_COLUMNS_COUNT = 3;

/**
 * Number of columns for a gallery that has no saved choice.
 *
 * @param {object} attributes        - Block attributes.
 * @param {Array}  attributes.images - Gallery images.
 * @return {number} Number of columns.
 */
export function defaultColumnsNumber( attributes ) {
	return attributes.images.length > 0
		? Math.min( DEFAULT_COLUMNS_COUNT, attributes.images.length )
		: DEFAULT_COLUMNS_COUNT;
}
