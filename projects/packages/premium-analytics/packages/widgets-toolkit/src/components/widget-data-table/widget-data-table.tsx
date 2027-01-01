/**
 * External dependencies
 */
import {
	DataViews,
	Stack,
	type Action,
	type Field,
	type SupportedLayouts,
	type View,
} from '@jetpack-premium-analytics/externals';
import { usePaginatedView } from '@jetpack-premium-analytics/ui';
import { Button } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import fastDeepEqual from 'fast-deep-equal';
import { useEffect, useMemo, useRef, useState, type JSX } from 'react';
/**
 * Internal dependencies
 */
import { buildInitialView } from '../../helpers/build-initial-view';
import { WidgetState, resolveWidgetStateError, type WidgetStateError } from '../widget-state';
import './style.scss';
import styles from './style.module.scss';
import type { WidgetStatus } from '../../types';

const PER_PAGE = 10;

const DEFAULT_LAYOUTS: SupportedLayouts = { table: {} };

const SORT_ARROWS = { asc: '↑', desc: '↓' } as const;

type TableLayout = NonNullable< Extract< View, { type: 'table' } >[ 'layout' ] >;

type WidgetDataTableSettings = {
	sort?: View[ 'sort' ];
	perPage?: number;
	density?: TableLayout[ 'density' ];
};

const withSettings = ( view: View, settings: WidgetDataTableSettings = {} ): View =>
	( {
		...view,
		...( settings.sort && { sort: settings.sort } ),
		...( settings.perPage && { perPage: settings.perPage } ),
		layout: { ...view.layout, ...( settings.density && { density: settings.density } ) },
	} ) as View;

const settingsOf = ( view: View ): WidgetDataTableSettings => {
	const { density } = ( view.layout ?? {} ) as TableLayout;

	return {
		...( view.sort && { sort: view.sort } ),
		...( view.perPage && { perPage: view.perPage } ),
		...( density && { density } ),
	};
};

const changedSettings = ( previous: View, next: View ): WidgetDataTableSettings => {
	const before: Record< string, unknown > = settingsOf( previous );

	return Object.fromEntries(
		Object.entries( settingsOf( next ) ).filter(
			( [ key, value ] ) => ! fastDeepEqual( value, before[ key ] )
		)
	);
};

const defaultSortOf = ( fields: Field< unknown >[], view: View ): View[ 'sort' ] => {
	const field = [ ...( view.fields ?? [] ), view.titleField ].find( id =>
		fields.some( candidate => candidate.id === id && candidate.enableSorting !== false )
	);

	return field ? { field, direction: 'desc' } : undefined;
};

export type WidgetDataTableProps< Item > = {
	/**
	 * Every row of the report: the table searches, sorts and paginates them.
	 */
	data: Item[];
	/**
	 * DataViews field definitions. One with `enableGlobalSearch` turns the search on, and a
	 * sortable one sorts from its header.
	 */
	fields: Field< Item >[];
	/**
	 * Stable identifier for a row.
	 */
	getItemId: ( item: Item ) => string;
	/**
	 * Request state, from the widget's data hook.
	 */
	status: WidgetStatus;
	/**
	 * Error copy and actions, as `describeError()` builds them. Omit for the generic
	 * message with a Retry bound to `status.refetch`.
	 */
	error?: WidgetStateError;
	/**
	 * The view the table starts from: title and media fields, columns, sort, page size. Without
	 * `fields`, every field but the title, media and description ones is a column. Without
	 * `sort`, the rows sort by the first sortable column, the title last, descending.
	 */
	initialView?: Partial< View >;
	/**
	 * What the reader sets in the table: the sort, the page size and the density. A widget
	 * passes the ones it stored; a setting left out keeps the value of `initialView`.
	 */
	settings?: WidgetDataTableSettings;
	/**
	 * Called with the settings the reader changed, and only those, for the widget to merge into
	 * the ones it stores. Without it the table keeps them in its own state.
	 */
	onChangeSettings?: ( settings: WidgetDataTableSettings ) => void;
	/**
	 * Row actions; each one's `isEligible` decides which rows offer it.
	 */
	actions?: Action< Item >[];
	/**
	 * Accessible label for the search input.
	 */
	searchLabel?: string;
	/**
	 * Called with the rows on screen each time their ids change, for what a widget loads row by row.
	 */
	onChangePageItems?: ( items: Item[] ) => void;
};

/**
 * A records table widget body: Core DataViews over the rows of a report, searched, sorted and
 * paginated in the client, with the loading, error and empty states.
 *
 * It draws its own header, with the search and the view options, so its widget declares the
 * `full-bleed` presentation.
 *
 * @param {WidgetDataTableProps} props - The component props.
 * @return {JSX.Element} The table, or the state that stands in for it.
 */
export function WidgetDataTable< Item >( props: WidgetDataTableProps< Item > ): JSX.Element {
	// DataViews types `getItemId` by the row type, which stays open in a generic component.
	const {
		data,
		fields,
		getItemId,
		status,
		error,
		initialView,
		settings,
		onChangeSettings,
		actions,
		searchLabel,
		onChangePageItems,
	} = props as unknown as WidgetDataTableProps< unknown >;
	const { isLoading, isFetching, isError, refetch } = status;

	const [ defaultView ] = useState< View >( () => {
		const initial = buildInitialView( fields, initialView );

		return {
			perPage: PER_PAGE,
			...initial,
			// DataViews offers the page sizes only for a sorted view.
			sort: initial.sort ?? defaultSortOf( fields, initial ),
			layout: { ...initial.layout, enableMoving: false },
		} as View;
	} );
	const [ ownView, setOwnView ] = useState< View >( () => withSettings( defaultView, settings ) );

	const isStored = !! onChangeSettings;
	// By value: a widget may build `settings` in its render, and a new view sorts every row again.
	const view = useMemo( () => {
		if ( ! isStored ) {
			return ownView;
		}

		const { sort, perPage, layout } = withSettings( defaultView, {
			sort:
				settings?.sort?.field && settings?.sort?.direction
					? { field: settings.sort.field, direction: settings.sort.direction }
					: undefined,
			perPage: settings?.perPage,
			density: settings?.density,
		} );

		return { ...ownView, sort, perPage, layout } as View;
	}, [
		ownView,
		defaultView,
		isStored,
		settings?.sort?.field,
		settings?.sort?.direction,
		settings?.perPage,
		settings?.density,
	] );

	const setView = useEvent( ( nextView: View ) => {
		setOwnView( nextView );

		const changed = changedSettings( view, nextView );
		if ( Object.keys( changed ).length ) {
			onChangeSettings?.( changed );
		}
	} );
	const page = usePaginatedView( data, view, fields, setView );

	const shownIds = useRef< string[] >( [] );
	useEffect( () => {
		const ids = page.data.map( item => getItemId( item ) );
		// Compare the rows by id: a widget that builds them in its render would loop this effect.
		if ( fastDeepEqual( ids, shownIds.current ) ) {
			return;
		}

		shownIds.current = ids;
		onChangePageItems?.( page.data );
	}, [ getItemId, onChangePageItems, page.data ] );

	// DataViews draws a menu on a column that can sort, hide or filter: its copy of the fields
	// can do none, and a sortable column brings a header button that toggles the direction.
	const tableFields = useMemo(
		() =>
			fields.map( ( field ): Field< unknown > => {
				const header = field.header || field.label || field.id;
				const sort = page.view.sort;
				const isSorted = sort?.field === field.id;

				return {
					...field,
					enableSorting: false,
					enableHiding: false,
					filterBy: false,
					header:
						field.enableSorting === false ? (
							header
						) : (
							<Button
								size="compact"
								variant="tertiary"
								className="dataviews-view-table-header-button"
								onClick={ () =>
									setView( {
										...page.view,
										sort: {
											field: field.id,
											direction: isSorted && sort?.direction === 'desc' ? 'asc' : 'desc',
										},
									} )
								}
							>
								{ header }
								{ isSorted && sort && (
									<span aria-hidden="true">{ SORT_ARROWS[ sort.direction ] }</span>
								) }
							</Button>
						),
				};
			} ),
		[ fields, page.view, setView ]
	);

	const errorState = useMemo( () => resolveWidgetStateError( error, refetch ), [ error, refetch ] );
	const isSearchable = fields.some( field => field.enableGlobalSearch );
	const hasPagination = page.paginationInfo.totalPages > 1;

	return (
		<Stack direction="column" className={ styles.container }>
			<WidgetState
				isLoading={ isLoading }
				isFetching={ isFetching }
				isError={ data.length === 0 && !! isError }
				isEmpty={ data.length === 0 }
				error={ errorState }
			>
				<DataViews
					view={ page.view }
					onChangeView={ setView }
					fields={ tableFields }
					data={ page.data }
					getItemId={ getItemId }
					paginationInfo={ page.paginationInfo }
					defaultLayouts={ DEFAULT_LAYOUTS }
					actions={ actions }
				>
					<Stack
						className={ styles[ 'custom-header' ] }
						justify={ isSearchable ? 'space-between' : 'end' }
						align="center"
						gap="xs"
					>
						{ isSearchable && <DataViews.Search label={ searchLabel } /> }
						<DataViews.ViewConfig />
					</Stack>

					<DataViews.Layout />

					{ hasPagination && (
						<Stack className={ styles[ 'custom-footer' ] } justify="end" align="center">
							<DataViews.Pagination />
						</Stack>
					) }
				</DataViews>
			</WidgetState>
		</Stack>
	);
}
