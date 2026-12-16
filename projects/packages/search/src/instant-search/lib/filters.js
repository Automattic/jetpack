import { SERVER_OBJECT_NAME } from './constants';
import { normalizeWidgets } from './widgets';

// NOTE: This list is missing custom taxonomy names.
//       getFilterKeys must be used to get the conclusive list of valid filter keys.
export const FILTER_KEYS = Object.freeze( [
	// Blog IDs
	'blog_ids',
	// Authors
	'authors',
	// Post types
	'post_types',
	// Built-in taxonomies
	'category',
	'post_format',
	'post_tag',
	// Date filters
	'month_post_date',
	'month_post_date_gmt',
	'month_post_modified',
	'month_post_modified_gmt',
	'year_post_date',
	'year_post_date_gmt',
	'year_post_modified',
	'year_post_modified_gmt',
] );

/**
 * Returns an array of valid filter key strings.
 *
 * @param {object[]} widgets               - Array of Jetpack Search widget objects inside the overlay sidebar.
 * @param {object[]} widgetsOutsideOverlay - Array of Jetpack Search widget objects outside the overlay sidebar.
 * @return {string[]} filterKeys
 */
export function getFilterKeys(
	widgets = normalizeWidgets( window[ SERVER_OBJECT_NAME ]?.widgets ),
	widgetsOutsideOverlay = normalizeWidgets( window[ SERVER_OBJECT_NAME ]?.widgetsOutsideOverlay )
) {
	// Extract taxonomy names from server widget data
	const keys = new Set( FILTER_KEYS );
	[ ...( widgets ?? [] ), ...( widgetsOutsideOverlay ?? [] ) ]
		.map( w => w.filters )
		.filter( filters => Array.isArray( filters ) )
		.reduce( ( filtersA, filtersB ) => filtersA.concat( filtersB ), [] )
		.forEach( filter => {
			if ( filter.type === 'taxonomy' ) {
				keys.add( filter.taxonomy );
			} else if ( filter.type === 'product_attribute' && filter.attribute ) {
				keys.add( filter.attribute );
			}
		} );

	return [ ...keys ];
}

/**
 * Get a list of provided static filters.
 *
 * @param {'sidebar'|'tabbed'|undefined} variation - the filter variation to get (tabbed or sidebar), defaults to none (returns every variation).
 * @return {Array} list of available static filters.
 */
export function getAvailableStaticFilters( variation ) {
	const staticFilters = window[ SERVER_OBJECT_NAME ]?.staticFilters;
	if ( ! Array.isArray( staticFilters ) ) {
		return [];
	}

	return staticFilters.filter( filter => {
		if ( ! filter || typeof filter !== 'object' || Array.isArray( filter ) ) {
			return false;
		}
		// this check makes the function backwards compatible (it didn't have variation as an argument before)
		if ( ! variation ) {
			// if variation is not provided, return all filters
			return true;
		}
		if ( variation === 'sidebar' && ! filter.variation ) {
			return true; // filters default variation is `sidebar`
		}
		if ( variation && filter.variation ) {
			return filter.variation === variation;
		}
		return false;
	} );
}

/**
 * Get the wider scope offered when a scoped search finds nothing.
 *
 * A visible `group_id` static filter opts in with `widen_scope: { value, label }`, where `value` is one of its own values.
 *
 * @param {object} selectedStaticFilters - Static filter values currently in the store.
 * @return {object|null} `{ filterId, value, label, currentName }`, or null when no wider scope is available.
 */
export function getWidenScope( selectedStaticFilters = {} ) {
	for ( const filter of getAvailableStaticFilters() ) {
		// buildStaticFilters() in api.js sends only group_id, so no other key can widen the request.
		if (
			filter.filter_id !== 'group_id' ||
			( Object.hasOwn( filter, 'visible' ) && ! filter.visible )
		) {
			continue;
		}
		const { value, label } = filter.widen_scope ?? {};
		if ( typeof value !== 'string' || typeof label !== 'string' || label === '' ) {
			continue;
		}
		const values = Array.isArray( filter.values ) ? filter.values : [];
		const current =
			selectedStaticFilters?.[ filter.filter_id ] || filter.selected || values[ 0 ]?.value;
		if ( current === value || ! values.some( item => item?.value === value ) ) {
			continue;
		}
		return {
			filterId: filter.filter_id,
			value,
			label,
			currentName: values.find( item => item?.value === current )?.name,
		};
	}
	return null;
}

/**
 * Get static filter keys.
 *
 * @return {Array} list of available static filters keys.
 */
export function getStaticFilterKeys() {
	const staticFilters = getAvailableStaticFilters();
	const keys = new Set();
	staticFilters.forEach( filter => keys.add( filter.filter_id ) );

	return [ ...keys ];
}

/**
 * Returns an array of filter keys selectable from within the overlay.
 *
 * @param {object[]} widgets - Array of Jetpack Search widget objects inside the overlay sidebar.
 * @return {string[]} filterKeys
 */
export function getSelectableFilterKeys(
	widgets = normalizeWidgets( window[ SERVER_OBJECT_NAME ]?.widgets )
) {
	return (
		widgets?.map( extractFilterKeys ).reduce( ( prev, current ) => prev.concat( current ), [] ) ??
		[]
	);
}

/**
 * Returns an array of filter keys not selectable from within the overlay.
 * In other words, they were either selected via filters outside the search sidebar or entered manually.
 *
 * @param {object[]} widgets - Array of Jetpack Search widget objects inside the overlay sidebar.
 * @return {string[]} filterKeys
 */
export function getUnselectableFilterKeys(
	widgets = normalizeWidgets( window[ SERVER_OBJECT_NAME ]?.widgets )
) {
	const selectable = getSelectableFilterKeys( widgets );
	return getFilterKeys().filter( key => ! selectable.includes( key ) );
}

/**
 * Returns an array of filter keys from a given widget.
 *
 * @param {object} widget - a Jetpack Search widget object
 * @return {string[]} filterKeys
 */
function extractFilterKeys( widget ) {
	return widget.filters
		.map( mapFilterToFilterKey )
		.filter( filterName => typeof filterName === 'string' );
}

/**
 * Returns a filter key given a filter object.
 *
 * @param {object} filter - a Jetpack Search filter object
 * @return {string} filterKeys
 */
export function mapFilterToFilterKey( filter ) {
	if ( filter.type === 'date_histogram' ) {
		return `${ filter.interval }_${ filter.field }`;
	} else if ( filter.type === 'taxonomy' ) {
		return `${ filter.taxonomy }`;
	} else if ( filter.type === 'post_type' ) {
		return 'post_types';
	} else if ( filter.type === 'author' ) {
		return 'authors';
	} else if ( filter.type === 'blog_id' ) {
		return 'blog_ids';
	} else if ( filter.type === 'product_attribute' ) {
		return filter.attribute;
	} else if ( filter.type === 'group' ) {
		return filter.filter_id;
	}
	return null;
}

/**
 * Returns a filter object corresponding to the filterKey input.
 * Inverse of `mapFilterToFilterKey`.
 *
 * @param {string} filterKey - filter key string to be mapped.
 * @return {object} filterObject
 */
export function mapFilterKeyToFilter( filterKey ) {
	if ( filterKey.includes( 'month' ) ) {
		return {
			field: filterKey.split( 'month_' ).pop(),
			type: 'date_histogram',
			interval: 'month',
		};
	} else if ( filterKey.includes( 'year' ) ) {
		return {
			field: filterKey.split( 'year_' ).pop(),
			type: 'date_histogram',
			interval: 'year',
		};
	} else if ( filterKey === 'post_types' ) {
		return {
			type: 'post_type',
		};
	} else if ( filterKey === 'authors' ) {
		return {
			type: 'author',
		};
	} else if ( filterKey === 'blog_ids' ) {
		return {
			type: 'blog_id',
		};
	} else if ( filterKey === 'group' ) {
		return {
			type: 'group',
		};
	} else if ( filterKey.startsWith( 'pa_' ) ) {
		return {
			type: 'product_attribute',
			attribute: filterKey,
		};
	}

	return {
		type: 'taxonomy',
		taxonomy: filterKey,
	};
}

/**
 * Returns the type of the inputted filter object.
 *
 * @param {object} filter - filter key string to be mapped.
 * @return {string|undefined} output
 */
export function mapFilterToType( filter ) {
	if ( filter.type === 'date_histogram' ) {
		return 'date';
	} else if ( filter.type === 'taxonomy' ) {
		return 'taxonomy';
	} else if ( filter.type === 'post_type' ) {
		return 'postType';
	} else if ( filter.type === 'author' ) {
		return 'author';
	} else if ( filter.type === 'blog_id' ) {
		return 'blogId';
	} else if ( filter.type === 'product_attribute' ) {
		return 'productAttribute';
	} else if ( filter.type === 'group' ) {
		return 'group';
	}
	return undefined;
}
