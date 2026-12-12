/**
 * External dependencies
 */
import { MENU_SURFACE_PRESETS_WITH_ALL_TIME } from '@jetpack-premium-analytics/datetime';
import { resolveFieldTypes } from '@jetpack-premium-analytics/fields';
import { __ } from '@wordpress/i18n';
/**
 * Internal dependencies
 */
import type { ReportPageControlField, ReportPageControls } from '../record';
import type { Field } from '@jetpack-premium-analytics/externals';

/**
 * The item the page's controls edit: `reportParams` is the key the date fields read and
 * write, `allTimeStart` the All time anchor the range reads.
 */
export type ControlsItem = {
	reportParams: Record< string, unknown >;
	allTimeStart?: string;
};

/**
 * The control an edit of the report params came from.
 */
export type EditedControl = 'range' | 'comparison' | 'interval';

const COMPARISON_TYPE = 'jpa/report-comparison';

const RANGE_KEYS = [ 'from', 'to', 'preset' ];

const COMPARISON_KEYS = [ 'comp', 'compare_from', 'compare_to', 'compare_preset' ];

/**
 * The control a record gets when it declares none: a date range over the detail presets.
 *
 * @return The field declaration.
 */
function defaultDateControl(): ReportPageControlField {
	return {
		id: 'reportParams',
		type: 'jpa/report-params',
		label: __( 'Date range', 'jetpack-premium-analytics-pkg' ),
		elements: MENU_SURFACE_PRESETS_WITH_ALL_TIME.map( value => ( { value, label: value } ) ),
	};
}

/**
 * Whether the record declares the comparison control.
 *
 * @param controls - The record's controls for the active section.
 * @return Whether a `jpa/report-comparison` field is among them.
 */
export function hasComparisonControl( controls: ReportPageControls ): boolean {
	return !! controls?.some( control => control.type === COMPARISON_TYPE );
}

/**
 * The DataForm fields of a page's header controls: the fields the record declares, resolved
 * through the registered field types, or the default date control for a record without any.
 *
 * @param controls         - The record's controls for the active section.
 * @param offersComparison - Whether the page compares; without it the comparison control is left out.
 * @return The resolved fields, empty for a page without controls.
 */
export function buildControlFields(
	controls: ReportPageControls,
	offersComparison = true
): Field< ControlsItem >[] {
	const declarations = ( controls ?? [ defaultDateControl() ] ).filter(
		control => offersComparison || control.type !== COMPARISON_TYPE
	);

	return resolveFieldTypes( declarations ) as unknown as Field< ControlsItem >[];
}

/**
 * The control an edit came from, read off the report params it changed. The range is the
 * default: it also applies a window that is already the page's.
 *
 * @param current - The report params the controls were given.
 * @param next    - The report params a control wrote.
 * @return The control.
 */
export function getEditedControl(
	current: Record< string, unknown >,
	next: Record< string, unknown >
): EditedControl {
	const changes = ( keys: string[] ) => keys.some( key => next[ key ] !== current[ key ] );

	// A new window moves the compared period and the bucket with it.
	if ( changes( RANGE_KEYS ) ) {
		return 'range';
	}

	if ( changes( COMPARISON_KEYS ) ) {
		return 'comparison';
	}

	return changes( [ 'interval' ] ) ? 'interval' : 'range';
}
