/**
 * Convert an increment to a positive number, falling back to the slider default.
 *
 * @param {string|number|undefined} value - Increment from the control or a saved block.
 * @return {number} Slider increment.
 */
export function normalizeStep( value ) {
	const step = Number( value );
	return Number.isFinite( step ) && step > 0 ? step : 1;
}
