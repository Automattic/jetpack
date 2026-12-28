import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { _n, __, sprintf } from '@wordpress/i18n';
import { Link } from '@wordpress/route';
import { Button, Card, EmptyState, Spinner, Stack, Text } from '@wordpress/ui';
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
	// All of them, as there are no pages.
	perPage: 1000,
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
	id: 'categories' | 'plugins' | 'connectors' | 'triggers' | 'actions',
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

function ExampleCard( { example, catalog }: { example: BrowsableExample; catalog: Catalog } ) {
	return (
		<Card.Root
			className="jetpack-flow-examples__card"
			render={ <Link to={ `/example/${ example.id }` } /> }
		>
			<Card.Header>
				<Card.Title render={ <h2 /> }>{ example.flow.name }</Card.Title>
			</Card.Header>
			<Card.Content>
				<FlowSummary flow={ example.flow } catalog={ catalog } />
			</Card.Content>
		</Card.Root>
	);
}

function ExamplesStage() {
	const [ catalog, setCatalog ] = useState< Catalog | null >( null );
	const [ integrations, setIntegrations ] = useState< Integration[] >( [] );
	const [ failed, setFailed ] = useState( false );
	const [ showsAll, setShowsAll ] = useState( false );
	const firstRevealed = useRef< HTMLLIElement >( null );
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
	// What the filters offer; an option that finds nothing at first would confuse.
	const offered = useMemo(
		() => examples.filter( example => showsAll || example.isRelevant ),
		[ examples, showsAll ]
	);

	useEffect( () => {
		if ( showsAll ) {
			// The button that had the focus is gone.
			firstRevealed.current?.querySelector( 'a' )?.focus();
		}
	}, [ showsAll ] );

	const fields = useMemo< Field< BrowsableExample >[] >(
		() => [
			{
				id: 'text',
				label: __( 'Text', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) => item.text,
				enableGlobalSearch: true,
				filterBy: false,
			},
			filterField( 'categories', __( 'Category', 'jetpack-flow-pkg' ), offered, true ),
			filterField( 'plugins', __( 'Plugin', 'jetpack-flow-pkg' ), offered, true ),
			filterField( 'connectors', __( 'Connector', 'jetpack-flow-pkg' ), offered, true ),
			filterField( 'triggers', __( 'When…', 'jetpack-flow-pkg' ), offered ),
			filterField( 'actions', __( 'Then…', 'jetpack-flow-pkg' ), offered ),
		],
		[ offered ]
	);

	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( examples, view, fields ),
		[ examples, view, fields ]
	);
	const relevant = data.filter( example => example.isRelevant );
	const others = data.filter( example => ! example.isRelevant );
	const shown = showsAll ? [ ...relevant, ...others ] : relevant;

	return (
		<FlowPage tab="examples">
			{ catalog ? (
				<Stack direction="column" className="jetpack-flow-list">
					<DataViews
						data={ shown }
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
						{ shown.length ? (
							// Safari drops the list role without its bullets.
							<ul role="list" className="jetpack-flow-examples">
								{ shown.map( example => (
									<li
										key={ example.id }
										ref={ example === others[ 0 ] ? firstRevealed : undefined }
									>
										<ExampleCard example={ example } catalog={ catalog } />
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
						{ ! showsAll && others.length > 0 && (
							<Stack justify="center" className="jetpack-flow-examples__more">
								<Button variant="outline" onClick={ () => setShowsAll( true ) }>
									{ sprintf(
										/* translators: %d: number of examples. */
										_n(
											'Show %d example for plugins you don’t have yet',
											'Show %d examples for plugins you don’t have yet',
											others.length,
											'jetpack-flow-pkg'
										),
										others.length
									) }
								</Button>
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
