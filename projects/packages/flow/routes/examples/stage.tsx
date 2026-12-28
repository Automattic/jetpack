import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link } from '@wordpress/route';
import { Card, EmptyState, Spinner, Stack, Text } from '@wordpress/ui';
import { fetchCatalog, fetchIntegrations } from '../../src/ui/api';
import { FlowPage } from '../../src/ui/components/flow-page';
import { FlowSummary } from '../../src/ui/components/flow-summary';
import { browsable } from '../../src/ui/examples';
import type { BrowsableExample } from '../../src/ui/examples';
import type { Catalog, Integration, Option } from '../../src/ui/types';
import type { Field, View } from '@wordpress/dataviews';
import '../../src/ui/style.scss';

const DEFAULT_VIEW: View = {
	type: 'grid',
	page: 1,
	perPage: 100,
	search: '',
	filters: [],
	fields: [],
	layout: {},
};

/**
 * A field to filter by, offering only what occurs in the examples.
 *
 * @param id        - Which options of an example it is about.
 * @param label     - Name of the filter.
 * @param examples  - All examples.
 * @param isPrimary - Whether the filter always shows.
 * @return The field.
 */
function filterField(
	id: 'plugins' | 'connectors' | 'triggers' | 'actions',
	label: string,
	examples: BrowsableExample[],
	isPrimary = false
): Field< BrowsableExample > {
	const options = new Map< string, Option >(
		examples.flatMap( item => item[ id ].map( option => [ option.value, option ] as const ) )
	);
	return {
		id,
		label,
		type: 'array',
		getValue: ( { item } ) => item[ id ].map( ( { value } ) => value ),
		elements: [ ...options.values() ].sort( ( a, b ) => a.label.localeCompare( b.label ) ),
		filterBy: { operators: [ 'isAny', 'isAll' ], isPrimary },
	};
}

function ExamplesStage() {
	const [ catalog, setCatalog ] = useState< Catalog | null >( null );
	const [ integrations, setIntegrations ] = useState< Integration[] >( [] );
	const [ failed, setFailed ] = useState( false );
	const [ view, setView ] = useState< View >( DEFAULT_VIEW );

	useEffect( () => {
		// Without the services, only the names of the connectors are missing.
		Promise.all( [ fetchCatalog(), fetchIntegrations().catch( () => [] ) ] )
			.then( ( [ loadedCatalog, loadedIntegrations ] ) => {
				setIntegrations( loadedIntegrations );
				setCatalog( loadedCatalog );
			} )
			.catch( () => setFailed( true ) );
	}, [] );

	const examples = useMemo(
		() => ( catalog ? browsable( catalog, integrations ) : [] ),
		[ catalog, integrations ]
	);

	const fields = useMemo< Field< BrowsableExample >[] >(
		() => [
			{
				id: 'text',
				label: __( 'Text', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) => item.text,
				enableGlobalSearch: true,
				filterBy: false,
			},
			filterField( 'plugins', __( 'Plugin', 'jetpack-flow-pkg' ), examples, true ),
			filterField( 'connectors', __( 'Connector', 'jetpack-flow-pkg' ), examples, true ),
			filterField( 'triggers', __( 'When…', 'jetpack-flow-pkg' ), examples ),
			filterField( 'actions', __( 'Then…', 'jetpack-flow-pkg' ), examples ),
		],
		[ examples ]
	);

	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( examples, view, fields ),
		[ examples, view, fields ]
	);

	return (
		<FlowPage tab="examples">
			{ catalog ? (
				<Stack direction="column" className="jetpack-flow-list">
					<DataViews
						data={ data }
						fields={ fields }
						view={ view }
						onChangeView={ setView }
						paginationInfo={ paginationInfo }
						getItemId={ ( { id } ) => id }
						defaultLayouts={ { grid: {} } }
					>
						<Stack align="center" gap="sm" wrap="wrap" className="jetpack-flow-examples__controls">
							<DataViews.Search label={ __( 'Search examples…', 'jetpack-flow-pkg' ) } />
							<DataViews.Filters />
						</Stack>
						{ data.length ? (
							// Safari drops the list role without its bullets.
							<ul role="list" className="jetpack-flow-examples">
								{ data.map( ( { id, flow } ) => (
									<li key={ id }>
										<Card.Root
											className="jetpack-flow-examples__card"
											render={ <Link to={ `/example/${ id }` } /> }
										>
											<Card.Header>
												<Card.Title render={ <h2 /> }>{ flow.name }</Card.Title>
											</Card.Header>
											<Card.Content>
												<FlowSummary flow={ flow } catalog={ catalog } />
											</Card.Content>
										</Card.Root>
									</li>
								) ) }
							</ul>
						) : (
							<Stack align="center" justify="center" className="jetpack-flow-loading">
								<EmptyState.Root>
									<EmptyState.Title>
										{ __( 'No examples found', 'jetpack-flow-pkg' ) }
									</EmptyState.Title>
									<EmptyState.Description>
										{ __( 'Try another search or fewer filters.', 'jetpack-flow-pkg' ) }
									</EmptyState.Description>
								</EmptyState.Root>
							</Stack>
						) }
					</DataViews>
				</Stack>
			) : (
				<Stack align="center" justify="center" className="jetpack-flow-loading">
					{ failed ? (
						<Text>{ __( 'Could not load the examples.', 'jetpack-flow-pkg' ) }</Text>
					) : (
						<Spinner />
					) }
				</Stack>
			) }
		</FlowPage>
	);
}

export const stage = ExamplesStage;
