import { DataViews } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import { Badge, EmptyState, Notice, Stack, Text } from '@wordpress/ui';
import { fetchCatalog, fetchFlows, fetchRuns } from '../../src/ui/api';
import { FlowPage } from '../../src/ui/components/flow-page';
import { ProductIcon } from '../../src/ui/components/product-icon';
import { TokenText } from '../../src/ui/components/token-text';
import type { Catalog, Flow, LogEntry, Run } from '../../src/ui/types';
import type { Action, Field, View } from '@wordpress/dataviews';
import type { ComponentProps } from 'react';
import '../../src/ui/style.scss';

const DEFAULT_VIEW: View = {
	type: 'table',
	page: 1,
	perPage: 20,
	search: '',
	sort: { field: 'created', direction: 'desc' },
	titleField: 'flow',
	fields: [ 'status', 'created', 'details', 'trigger' ],
	layout: { styles: { details: { maxWidth: 360 } } },
};

/**
 * DataViews draws the inputs of a time filter only once the view has one. A run can wait for up to a year, so this one hides next to nothing.
 *
 * @param view - View.
 * @return View with a time filter.
 */
const withTimeFilter = ( view: View ): View =>
	view.filters?.some( filter => filter.field === 'created' )
		? view
		: {
				...view,
				filters: [
					...( view.filters ?? [] ),
					{ field: 'created', operator: 'inThePast', value: { value: 12, unit: 'months' } },
				],
			};

type Status = { label: string; intent: ComponentProps< typeof Badge >[ 'intent' ] };

const RUN_STATUSES: Record< Run[ 'status' ], Status > = {
	succeeded: { label: __( 'Succeeded', 'jetpack-flow-pkg' ), intent: 'stable' },
	failed: { label: __( 'Failed', 'jetpack-flow-pkg' ), intent: 'high' },
	running: { label: __( 'Running', 'jetpack-flow-pkg' ), intent: 'informational' },
	queued: { label: __( 'Starting soon', 'jetpack-flow-pkg' ), intent: 'draft' },
	waiting: { label: __( 'Waiting', 'jetpack-flow-pkg' ), intent: 'draft' },
	cancelled: { label: __( 'Cancelled', 'jetpack-flow-pkg' ), intent: 'draft' },
};

const STEP_STATUSES: Record< LogEntry[ 'status' ], Status > = {
	succeeded: RUN_STATUSES.succeeded,
	failed: RUN_STATUSES.failed,
	skipped: { label: __( 'Skipped', 'jetpack-flow-pkg' ), intent: 'draft' },
	stopped: { label: __( 'Stopped here', 'jetpack-flow-pkg' ), intent: 'draft' },
	waiting: RUN_STATUSES.waiting,
	retrying: { label: __( 'Trying again', 'jetpack-flow-pkg' ), intent: 'medium' },
};

/**
 * Start of a period that ends now.
 *
 * @param period       - Value of an "in the past" filter.
 * @param period.value - How many.
 * @param period.unit  - Days, weeks, months or years.
 * @return Date and time.
 */
function ago( { value, unit }: { value: number; unit: string } ) {
	const date = new Date();
	if ( unit === 'months' || unit === 'years' ) {
		date.setMonth( date.getMonth() - value * ( unit === 'years' ? 12 : 1 ) );
	} else {
		date.setDate( date.getDate() - value * ( unit === 'weeks' ? 7 : 1 ) );
	}
	return date.toISOString();
}

/**
 * The server's filters for a view.
 *
 * @param view - View.
 * @return Query arguments.
 */
function toQuery( view: View ) {
	const query: Record< string, string > = {
		page: String( view.page ?? 1 ),
		per_page: String( view.perPage ?? 20 ),
		search: view.search ?? '',
		order: view.sort?.direction ?? 'desc',
	};
	for ( const { field, operator, value } of view.filters ?? [] ) {
		if ( ! value || ( operator === 'inThePast' ? ! value.value : ! value.length ) ) {
			continue;
		}
		if ( field === 'flow' ) {
			query.flow_id = value;
		} else if ( field === 'status' ) {
			query.status = value.join( ',' );
		} else if ( operator === 'inThePast' ) {
			query.after = ago( value );
		} else {
			query[ operator ] = value;
		}
	}
	return query;
}

function RunDetails( { run, catalog }: { run: Run; catalog: Catalog | null } ) {
	if ( ! run.log.length ) {
		return <Text>{ __( 'No step has run.', 'jetpack-flow-pkg' ) }</Text>;
	}
	return (
		<Stack direction="column" gap="lg">
			{ run.log.map( ( entry, index ) => {
				const action = catalog?.actions.find( a => a.id === entry.type );
				const status = STEP_STATUSES[ entry.status ];
				return (
					<Stack key={ index } direction="column" gap="xs">
						<Stack align="center" gap="sm">
							{ action && <ProductIcon product={ action.product } size={ 24 } /> }
							<Text variant="heading-md">{ action?.label ?? entry.type }</Text>
							<Badge intent={ status.intent }>{ status.label }</Badge>
						</Stack>
						{ entry.message && (
							<Text>
								<TokenText text={ entry.message } />
							</Text>
						) }
					</Stack>
				);
			} ) }
		</Stack>
	);
}

function LogStage() {
	const navigate = useNavigate();
	const [ catalog, setCatalog ] = useState< Catalog | null >( null );
	const [ flows, setFlows ] = useState< Flow[] >( [] );
	const [ view, setView ] = useState< View >( withTimeFilter( DEFAULT_VIEW ) );
	const [ result, setResult ] = useState< { runs: Run[]; total: number } | null >( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		fetchCatalog()
			.then( setCatalog )
			.catch( () => {} );
		fetchFlows()
			.then( setFlows )
			.catch( () => {} );
	}, [] );

	const query = useMemo( () => toQuery( view ), [ view ] );
	useEffect( () => {
		let current = true;
		setLoading( true );
		fetchRuns( query )
			.then( next => {
				if ( current ) {
					setResult( next );
					setError( '' );
				}
			} )
			.catch( e => current && setError( e.message ) )
			.finally( () => current && setLoading( false ) );
		return () => {
			current = false;
		};
	}, [ query ] );

	const fields = useMemo< Field< Run >[] >(
		() => [
			{
				id: 'flow',
				label: __( 'Flow', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) => String( item.flow_id ),
				elements: flows.map( flow => ( { value: String( flow.id ), label: flow.name } ) ),
				filterBy: { operators: [ 'is' ], isPrimary: true },
				render: ( { item } ) => <>{ item.name }</>,
				enableSorting: false,
				enableHiding: false,
				enableGlobalSearch: true,
			},
			{
				id: 'status',
				label: __( 'Result', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) => item.status,
				elements: Object.entries( RUN_STATUSES ).map( ( [ value, { label } ] ) => ( {
					value,
					label,
				} ) ),
				filterBy: { operators: [ 'isAny' ], isPrimary: true },
				render: ( { item } ) => (
					<Badge intent={ RUN_STATUSES[ item.status ].intent }>
						{ RUN_STATUSES[ item.status ].label }
					</Badge>
				),
				enableSorting: false,
			},
			{
				id: 'details',
				label: __( 'What went wrong', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) =>
					item.status === 'failed' ? ( item.log[ item.log.length - 1 ]?.message ?? '' ) : '',
				filterBy: false,
				enableSorting: false,
			},
			{
				id: 'trigger',
				label: __( 'When…', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) =>
					catalog?.triggers.find( t => t.id === item.trigger )?.label ?? item.trigger,
				filterBy: false,
				enableSorting: false,
			},
			{
				id: 'created',
				label: __( 'Time', 'jetpack-flow-pkg' ),
				type: 'datetime',
				getValue: ( { item } ) => item.created,
				filterBy: { operators: [ 'inThePast', 'after', 'before' ], isPrimary: true },
			},
		],
		[ catalog, flows ]
	);

	const actions = useMemo< Action< Run >[] >(
		() => [
			{
				id: 'view',
				label: __( 'View steps', 'jetpack-flow-pkg' ),
				isPrimary: true,
				modalHeader: __( 'Steps', 'jetpack-flow-pkg' ),
				RenderModal: ( { items } ) => <RunDetails run={ items[ 0 ] } catalog={ catalog } />,
			},
			{
				id: 'edit',
				label: __( 'Edit flow', 'jetpack-flow-pkg' ),
				isEligible: item => flows.some( flow => flow.id === item.flow_id ),
				callback: items => navigate( { href: `/edit/${ items[ 0 ].flow_id }` } ),
			},
		],
		[ catalog, flows, navigate ]
	);

	const total = result?.total ?? 0;
	return (
		<FlowPage tab="log">
			<Stack direction="column" className="jetpack-flow-list">
				{ error && (
					<Notice.Root intent="error">
						<Notice.Description>{ error }</Notice.Description>
					</Notice.Root>
				) }
				<DataViews
					data={ result?.runs ?? [] }
					fields={ fields }
					view={ view }
					onChangeView={ next => setView( withTimeFilter( next ) ) }
					actions={ actions }
					paginationInfo={ {
						totalItems: total,
						totalPages: Math.ceil( total / ( view.perPage ?? 20 ) ),
					} }
					getItemId={ item => String( item.id ) }
					isLoading={ loading }
					defaultLayouts={ { table: {} } }
					search
					searchLabel={ __( 'Search flows…', 'jetpack-flow-pkg' ) }
					empty={
						<EmptyState.Root>
							<EmptyState.Title>{ __( 'Nothing here', 'jetpack-flow-pkg' ) }</EmptyState.Title>
							<EmptyState.Description>
								{ __(
									'What flows did is listed here, for 30 days after they finish.',
									'jetpack-flow-pkg'
								) }
							</EmptyState.Description>
						</EmptyState.Root>
					}
				/>
			</Stack>
		</FlowPage>
	);
}

export const stage = LogStage;
