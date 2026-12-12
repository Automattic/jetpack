/**
 * External dependencies
 */
import type { Field, View } from '@jetpack-premium-analytics/externals';

/**
 * The view a records table starts from, over what its consumer sets in `initialView`.
 *
 * DataViews draws only the columns `view.fields` lists, so it lists every field but the title,
 * media and description ones, which have a column of their own.
 *
 * @param fields      - The table's field definitions.
 * @param initialView - The consumer's view: title field, columns, sort.
 * @return The table view, on its first page and with no search.
 */
export function buildInitialView< Item >(
	fields: Field< Item >[],
	initialView: Partial< View > = {}
): View {
	const primaryFields = [
		initialView.titleField,
		initialView.mediaField,
		initialView.descriptionField,
	];

	return {
		type: 'table',
		page: 1,
		search: '',
		fields: fields.map( field => field.id ).filter( id => ! primaryFields.includes( id ) ),
		...initialView,
	} as View;
}
