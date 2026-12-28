import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import { Badge, Button, EmptyState, Notice, Stack, Text } from '@wordpress/ui';
import { deleteFlow, fetchCatalog, fetchFlows, setFlowEnabled } from '../../src/ui/api';
import { FlowPage } from '../../src/ui/components/flow-page';
import { ProductIcon } from '../../src/ui/components/product-icon';
import { TokenText } from '../../src/ui/components/token-text';
import { baseOf } from '../../src/ui/schedules';
import { actionOf, isComplete, stepTitle, triggerOf } from '../../src/ui/shortcuts';
import { useRecipients } from '../../src/ui/use-recipients';
import type { Recipients } from '../../src/ui/prompt';
import type { Catalog, Flow } from '../../src/ui/types';
import type { Action, Field, View } from '@wordpress/dataviews';
import '../../src/ui/style.scss';

const DEFAULT_VIEW: View = {
	type: 'table',
	page: 1,
	perPage: 20,
	search: '',
	titleField: 'name',
	fields: [ 'trigger', 'steps', 'status', 'modified' ],
	layout: {},
};

type SummaryProps< T > = { flow: Flow; catalog: T; recipients: Recipients };

function FlowSummary( { flow, catalog, recipients }: SummaryProps< Catalog > ) {
	return (
		<Stack direction="column" gap="md">
			{ flow.triggers.map( ( id, index ) => {
				const trigger = triggerOf( id, flow, catalog );
				return (
					<Stack key={ id } align="center" gap="sm">
						{ trigger && <ProductIcon product={ trigger.product } size={ 24 } /> }
						<Text variant="body-md">
							{ index === 0 ? __( 'When…', 'jetpack-flow-pkg' ) : __( 'Or', 'jetpack-flow-pkg' ) }{ ' ' }
							<strong>{ trigger?.label ?? id }</strong>
						</Text>
					</Stack>
				);
			} ) }
			{ flow.steps.map( ( step, index ) => {
				const action = actionOf( step, catalog );
				return (
					<Stack key={ step.id } align="center" gap="sm">
						{ action && <ProductIcon product={ action.product } size={ 24 } /> }
						<Text variant="body-md">
							{ index === 0 ? __( 'Then…', 'jetpack-flow-pkg' ) : __( 'And', 'jetpack-flow-pkg' ) }{ ' ' }
							<strong>{ stepTitle( step, catalog, recipients ) }</strong>
						</Text>
					</Stack>
				);
			} ) }
		</Stack>
	);
}

const VISIBLE_STEPS = 3;

function StepsList( { flow, catalog, recipients }: SummaryProps< Catalog | null > ) {
	const [ expanded, setExpanded ] = useState( false );
	const hidden = flow.steps.length - VISIBLE_STEPS;
	const steps = expanded || hidden <= 0 ? flow.steps : flow.steps.slice( 0, VISIBLE_STEPS );

	return (
		<Stack direction="column" gap="xs" align="flex-start">
			{ ! steps.length && __( 'No action yet', 'jetpack-flow-pkg' ) }
			{ steps.map( step => {
				const action = catalog ? actionOf( step, catalog ) : undefined;
				return (
					<Stack key={ step.id } align="center" gap="xs">
						{ action && <ProductIcon product={ action.product } /> }
						<span>{ catalog ? stepTitle( step, catalog, recipients ) : step.type }</span>
					</Stack>
				);
			} ) }
			{ ! expanded && hidden > 0 && (
				<Button
					variant="unstyled"
					className="jetpack-flow-link"
					onClick={ () => setExpanded( true ) }
				>
					{ sprintf(
						/* translators: %d: number of actions not shown yet. */
						_n( '%d more…', '%d more…', hidden, 'jetpack-flow-pkg' ),
						hidden
					) }
				</Button>
			) }
		</Stack>
	);
}

function FlowsStage() {
	const navigate = useNavigate();
	const [ catalog, setCatalog ] = useState< Catalog | null >( null );
	const [ flows, setFlows ] = useState< Flow[] | null >( null );
	const [ error, setError ] = useState( '' );
	const [ view, setView ] = useState< View >( DEFAULT_VIEW );

	const sending = useMemo(
		() => ( flows ?? [] ).flatMap( flow => flow.steps.map( step => step.type ) ),
		[ flows ]
	);
	const recipients = useRecipients( catalog, sending );

	const reload = () => fetchFlows().then( setFlows );

	useEffect( () => {
		fetchCatalog().then( setCatalog );
		reload();
	}, [] );

	const fields = useMemo< Field< Flow >[] >(
		() => [
			{
				id: 'name',
				label: __( 'Name', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) => item.name,
				enableGlobalSearch: true,
				enableHiding: false,
			},
			{
				id: 'trigger',
				label: __( 'When…', 'jetpack-flow-pkg' ),
				type: 'array',
				getValue: ( { item } ) => [ ...new Set( item.triggers.map( baseOf ) ) ],
				elements: ( catalog?.triggers ?? [] ).map( t => ( { value: t.id, label: t.label } ) ),
				filterBy: { operators: [ 'isAny', 'isAll' ] },
				render: ( { item } ) => (
					<Stack direction="column" gap="xs" align="flex-start">
						{ ! item.triggers.length && __( 'No trigger yet', 'jetpack-flow-pkg' ) }
						{ item.triggers.map( id => {
							const trigger = catalog ? triggerOf( id, item, catalog ) : undefined;
							return (
								<Stack key={ id } align="center" gap="xs">
									{ trigger && <ProductIcon product={ trigger.product } /> }
									<span>{ trigger?.label ?? id }</span>
								</Stack>
							);
						} ) }
					</Stack>
				),
				enableGlobalSearch: true,
			},
			{
				id: 'steps',
				label: __( 'Then…', 'jetpack-flow-pkg' ),
				type: 'array',
				getValue: ( { item } ) => item.steps.map( step => step.type ),
				elements: ( catalog?.actions ?? [] ).map( a => ( { value: a.id, label: a.label } ) ),
				filterBy: { operators: [ 'isAny', 'isAll' ] },
				render: ( { item } ) => (
					<StepsList flow={ item } catalog={ catalog } recipients={ recipients } />
				),
			},
			{
				id: 'status',
				label: __( 'Status', 'jetpack-flow-pkg' ),
				getValue: ( { item } ) => {
					if ( item.problem ) {
						return 'problem';
					}
					if ( ! isComplete( item ) ) {
						return 'draft';
					}
					return item.enabled ? 'enabled' : 'disabled';
				},
				elements: [
					{ value: 'enabled', label: __( 'Enabled', 'jetpack-flow-pkg' ) },
					{ value: 'disabled', label: __( 'Disabled', 'jetpack-flow-pkg' ) },
					{ value: 'draft', label: __( 'Draft', 'jetpack-flow-pkg' ) },
					{ value: 'problem', label: __( 'Needs attention', 'jetpack-flow-pkg' ) },
				],
				filterBy: { operators: [ 'is' ] },
				render: ( { item } ) => {
					let label: string = item.enabled
						? __( 'Enabled', 'jetpack-flow-pkg' )
						: __( 'Disabled', 'jetpack-flow-pkg' );
					if ( ! isComplete( item ) ) {
						label = __( 'Draft', 'jetpack-flow-pkg' );
					}
					if ( item.draft && ! item.problem ) {
						return (
							<Stack direction="column" gap="xs" align="flex-start">
								<Badge intent="stable">{ label }</Badge>
								<Text variant="body-sm">{ __( 'Has unsaved changes', 'jetpack-flow-pkg' ) }</Text>
							</Stack>
						);
					}
					return item.problem ? (
						<Stack direction="column" gap="xs" align="flex-start">
							<Badge intent="high">{ __( 'Needs attention', 'jetpack-flow-pkg' ) }</Badge>
							<Text variant="body-sm">
								<TokenText text={ item.problem } />
							</Text>
						</Stack>
					) : (
						<Badge intent={ item.enabled ? 'stable' : 'draft' }>{ label }</Badge>
					);
				},
			},
			{
				id: 'modified',
				label: __( 'Last edited', 'jetpack-flow-pkg' ),
				type: 'datetime',
				getValue: ( { item } ) => item.modified ?? '',
			},
		],
		[ catalog, recipients ]
	);

	const actions = useMemo< Action< Flow >[] >(
		() => [
			{
				id: 'edit',
				label: __( 'Edit', 'jetpack-flow-pkg' ),
				isPrimary: true,
				callback: ( items: Flow[] ) => navigate( { href: `/edit/${ items[ 0 ].id }` } ),
			},
			{
				id: 'toggle',
				isPrimary: true,
				isEligible: ( item: Flow ) => item.enabled || isComplete( item ),
				label: ( items: Flow[] ) =>
					items[ 0 ]?.enabled
						? __( 'Disable', 'jetpack-flow-pkg' )
						: __( 'Enable', 'jetpack-flow-pkg' ),
				callback: async ( items: Flow[] ) => {
					setError( '' );
					const results = await Promise.allSettled(
						items.map( f => setFlowEnabled( f.id as number, ! f.enabled ) )
					);
					setError(
						results
							.map( ( result, i ) =>
								result.status === 'rejected'
									? `${ items[ i ].name }: ${ result.reason?.message ?? '' }`
									: ''
							)
							.filter( Boolean )
							.join( ' ' )
					);
					await reload();
				},
				supportsBulk: true,
			},
			{
				id: 'view',
				label: __( 'View', 'jetpack-flow-pkg' ),
				modalHeader: __( 'Flow details', 'jetpack-flow-pkg' ),
				RenderModal: ( { items } ) =>
					catalog ? (
						<FlowSummary flow={ items[ 0 ] } catalog={ catalog } recipients={ recipients } />
					) : null,
			},
			{
				id: 'delete',
				label: __( 'Delete', 'jetpack-flow-pkg' ),
				isDestructive: true,
				supportsBulk: true,
				modalHeader: __( 'Delete flow', 'jetpack-flow-pkg' ),
				RenderModal: ( { items, closeModal } ) => (
					<Stack direction="column" gap="lg">
						<Text>
							{ sprintf(
								/* translators: %d: number of flows. */
								_n(
									'Delete %d flow? This cannot be undone.',
									'Delete %d flows? This cannot be undone.',
									items.length,
									'jetpack-flow-pkg'
								),
								items.length
							) }
						</Text>
						<Stack justify="flex-end" gap="sm">
							<Button variant="outline" onClick={ closeModal }>
								{ __( 'Cancel', 'jetpack-flow-pkg' ) }
							</Button>
							<Button
								onClick={ async () => {
									await Promise.all( items.map( f => deleteFlow( f.id as number ) ) );
									await reload();
									closeModal?.();
								} }
							>
								{ __( 'Delete', 'jetpack-flow-pkg' ) }
							</Button>
						</Stack>
					</Stack>
				),
			},
		],
		[ catalog, navigate, recipients ]
	);

	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( flows ?? [], view, fields ),
		[ flows, view, fields ]
	);

	return (
		<FlowPage tab="flows">
			<Stack direction="column" className="jetpack-flow-list">
				{ error && (
					<Notice.Root intent="error">
						<Notice.Description>{ error }</Notice.Description>
						<Notice.CloseIconButton
							label={ __( 'Close', 'jetpack-flow-pkg' ) }
							onClick={ () => setError( '' ) }
						/>
					</Notice.Root>
				) }
				<DataViews
					data={ data }
					fields={ fields }
					view={ view }
					onChangeView={ setView }
					actions={ actions }
					paginationInfo={ paginationInfo }
					getItemId={ ( item: Flow ) => String( item.id ) }
					isLoading={ flows === null }
					defaultLayouts={ { table: {} } }
					search
					searchLabel={ __( 'Search flows…', 'jetpack-flow-pkg' ) }
					empty={
						<EmptyState.Root>
							<EmptyState.Title>{ __( 'No flows yet', 'jetpack-flow-pkg' ) }</EmptyState.Title>
							<EmptyState.Description>
								{ __( 'Build your first flow in the New tab.', 'jetpack-flow-pkg' ) }
							</EmptyState.Description>
							<EmptyState.Actions>
								<Button onClick={ () => navigate( { href: '/' } ) }>
									{ __( 'New flow', 'jetpack-flow-pkg' ) }
								</Button>
							</EmptyState.Actions>
						</EmptyState.Root>
					}
				/>
			</Stack>
		</FlowPage>
	);
}

export const stage = FlowsStage;
