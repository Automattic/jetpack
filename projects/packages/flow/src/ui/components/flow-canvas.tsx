import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { chevronDown, chevronUp, plus } from '@wordpress/icons';
import {
	Button,
	Card,
	CollapsibleCard,
	Field,
	IconButton,
	Input,
	Stack,
	Text,
} from '@wordpress/ui';
import { isSame } from '../focus';
import { noAutofill } from '../no-autofill';
import { isRepeatable, nextSchedule, repeatedTimes } from '../schedules';
import { actionOf, pickableActions, stepTitle, triggerOf } from '../shortcuts';
import { ConditionsField, describeConditions } from './conditions-field';
import { Palette } from './palette';
import { ProductIcon } from './product-icon';
import { optionsFor, splitRoles, StepFields } from './step-fields';
import type { Focus } from '../focus';
import type { Recipients } from '../prompt';
import type { Catalog, CatalogItem, Flow, Option, Question, Step } from '../types';
import type { ReactNode } from 'react';

type Props = {
	/** True while the AI is building the flow. */
	busy?: boolean;
	/** IDs of the steps the AI just added, which appear one after another. */
	added?: string[];
	flow: Flow;
	catalog: Catalog;
	/** Names of who the steps can send to. */
	recipients: Recipients;
	/** The step whose settings are open. */
	openId: string | null;
	onOpen: ( id: string | null ) => void;
	/** The step, trigger or empty place that the chat is about. */
	focus: Focus | null;
	onFocus: ( focus: Focus | null ) => void;
	onChange: ( flow: Flow ) => void;
};

export const newStep = ( type: string, catalog: Catalog ): Step => ( {
	id: `step-${ Math.random().toString( 36 ).slice( 2, 10 ) }`,
	type,
	config: Object.fromEntries(
		( catalog.actions.find( a => a.id === type )?.fields ?? [] )
			.filter( field => field.default )
			.map( field => [ field.name, field.default as string ] )
	),
} );

const COLLECT = 'collect_items';
const REVEAL_DELAY = 200;

const questionsOf = ( step: Step ): [ string, Question ][] => {
	try {
		return step.type === 'decide' ? Object.entries( JSON.parse( step.config.questions ) ) : [];
	} catch {
		return [];
	}
};

/** Tokens a step gives to the ones after it. */
const outputsOf = ( step: Step, catalog: Catalog ) => {
	if ( step.type === 'decide' ) {
		return questionsOf( step ).flatMap( ( [ id, { type } ] ) => [
			`${ step.name }.${ id }`,
			...( type === 'noul' ? [] : [ `${ step.name }.${ id }_confidence` ] ),
			...( type === 'score' ? [ `${ step.name }.${ id }_level` ] : [] ),
		] );
	}
	const outputs = catalog.actions.find( a => a.id === step.type )?.outputs ?? [];
	return [ ...outputs, ...( step.name ? outputs.map( name => `${ step.name }.${ name }` ) : [] ) ];
};

/** Options of the choices a step makes, by token. */
const choicesOf = ( steps: Step[] ): Record< string, Option[] > =>
	Object.fromEntries(
		steps.flatMap( step =>
			questionsOf( step )
				.filter( ( [ , { type } ] ) => type === 'choice' )
				.map( ( [ id, { criteria } ] ) => [
					`${ step.name }.${ id }`,
					Object.keys( criteria ?? {} ).map( value => ( { value, label: value } ) ),
				] )
		)
	);

/** A dotted line, with a plus button to insert an action at this point. */
function Wire( { onAdd }: { onAdd?: () => void } ) {
	return (
		<div className="jetpack-flow-wire jetpack-flow-enter">
			<span className="jetpack-flow-wire__line" />
			{ onAdd && (
				<IconButton
					variant="minimal"
					tone="neutral"
					label={ __( 'Add an action', 'jetpack-flow-pkg' ) }
					icon={ plus }
					onClick={ onAdd }
				/>
			) }
			<span className="jetpack-flow-wire__line" />
		</div>
	);
}

/** Gives the card a soft, one-sided glow that circles it while the AI works. */
function Glow( {
	active,
	selected,
	className,
	children,
}: {
	active?: boolean;
	/** Whether the chat is about this card. */
	selected?: boolean;
	className?: string;
	children: ReactNode;
} ) {
	return (
		<div
			className={ `jetpack-flow-glow${ active ? ' is-active' : '' }${
				selected ? ' is-selected' : ''
			} ${ className ?? '' }` }
		>
			{ children }
		</div>
	);
}

function Or() {
	return (
		<div className="jetpack-flow-or jetpack-flow-enter">
			<Text variant="body-sm">{ __( 'or', 'jetpack-flow-pkg' ) }</Text>
		</div>
	);
}

/** The settings that limit a trigger, for when they are hidden. Times are in its name. */
const describeSettings = (
	id: string,
	{ fields }: CatalogItem,
	config: Record< string, string >,
	catalog: Catalog
) =>
	fields
		.filter(
			field =>
				! isRepeatable( id ) &&
				field.name !== 'name' &&
				config[ field.name ] &&
				config[ field.name ] !== field.default
		)
		.map( field => {
			const value = config[ field.name ];
			const options = optionsFor( field, catalog );
			const labels = ( field.type === 'roles' ? splitRoles( value ) : [ value ] ).map(
				one => options?.find( item => item.value === one )?.label ?? one
			);
			return sprintf(
				/* translators: 1: setting, such as Category. 2: its value. */
				__( '%1$s: %2$s', 'jetpack-flow-pkg' ),
				field.label,
				labels.join( ', ' )
			);
		} )
		.join( ', ' );

/** One card holding every trigger, joined by "or". */
function TriggerCard( {
	flow,
	catalog,
	busy,
	focus,
	onFocus,
	onChange,
}: Omit< Props, 'openId' | 'onOpen' | 'recipients' > ) {
	const [ opened, setOpened ] = useState< string[] >( [] );
	const repeated = repeatedTimes( flow );
	const picking = focus?.kind === 'new_trigger';
	const chosen = flow.triggers.map( id => triggerOf( id, flow, catalog ) );
	const remaining = catalog.triggers.filter(
		t => isRepeatable( t.id ) || ! flow.triggers.includes( t.id )
	);
	const isEmpty = flow.triggers.length === 0;
	const showPalette = ( isEmpty && ! busy ) || picking;

	const isPicked = ( id: string ) => isSame( focus, { kind: 'trigger', id } );

	const configure = ( id: string, config: Record< string, string > ) => {
		const before = flow.trigger_config?.[ id ] ?? {};
		// Another post type has other categories and tags.
		const kept =
			( config.post_type ?? '' ) === ( before.post_type ?? '' )
				? config
				: { ...config, category: '', tag: '' };
		onChange( { ...flow, trigger_config: { ...flow.trigger_config, [ id ]: kept } } );
	};

	const toggle = ( id: string ) =>
		setOpened( ids =>
			ids.includes( id ) ? ids.filter( other => other !== id ) : [ ...ids, id ]
		);

	const pick = ( item: CatalogItem ) => {
		const schedule = isRepeatable( item.id ) ? nextSchedule( item, flow ) : null;
		const id = schedule?.id ?? item.id;
		onChange( {
			...flow,
			triggers: [ ...flow.triggers, id ],
			...( schedule
				? { trigger_config: { ...flow.trigger_config, [ id ]: schedule.config } }
				: {} ),
		} );
		// It cannot work before these are chosen.
		if ( item.fields.some( field => field.required && ! field.default ) ) {
			toggle( id );
		}
		onFocus( flow.triggers.length ? { kind: 'trigger', id } : null );
	};

	const remove = ( id: string ) => {
		const { [ id ]: removed, ...config } = flow.trigger_config ?? {};
		onChange( {
			...flow,
			triggers: flow.triggers.filter( t => t !== id ),
			...( removed ? { trigger_config: config } : {} ),
		} );
		setOpened( ids => ids.filter( other => other !== id ) );
	};

	return (
		<Glow active={ busy && ( ! focus || focus.kind.endsWith( 'trigger' ) ) }>
			<Card.Root className="jetpack-flow-card">
				<Card.Header>
					<Card.Title>{ __( 'When…', 'jetpack-flow-pkg' ) }</Card.Title>
				</Card.Header>
				<Card.Content>
					<Stack direction="column" gap="md">
						{ flow.triggers.map( ( id, index ) => {
							const item = chosen[ index ];
							const isOpen = opened.includes( id );
							const summary =
								item && ! isOpen
									? describeSettings( id, item, flow.trigger_config?.[ id ] ?? {}, catalog )
									: '';
							return (
								<Stack direction="column" gap="md" className="jetpack-flow-enter" key={ id }>
									{ index > 0 && <Or /> }
									<Stack align="center" justify="space-between" gap="md">
										<button
											type="button"
											className="jetpack-flow-pick"
											aria-pressed={ isPicked( id ) }
											title={ __( 'Talk about this trigger in the chat', 'jetpack-flow-pkg' ) }
											onClick={ () => onFocus( isPicked( id ) ? null : { kind: 'trigger', id } ) }
										>
											{ item && <ProductIcon product={ item.product } size={ 28 } /> }
											<Stack direction="column" gap="xs">
												<Text variant="heading-sm">{ item?.label ?? id }</Text>
												{ summary && <Text variant="body-sm">{ summary }</Text> }
											</Stack>
										</button>
										<Stack align="center" gap="xs" className="jetpack-flow-pick-actions">
											<Button variant="minimal" onClick={ () => remove( id ) }>
												{ __( 'Remove', 'jetpack-flow-pkg' ) }
											</Button>
											{ !! item?.fields.length && (
												<IconButton
													variant="minimal"
													tone="neutral"
													icon={ isOpen ? chevronUp : chevronDown }
													label={ __( 'Settings', 'jetpack-flow-pkg' ) }
													aria-expanded={ isOpen }
													onClick={ () => toggle( id ) }
												/>
											) }
										</Stack>
									</Stack>
									{ repeated.includes( id ) && (
										<Text variant="body-sm" role="alert" className="jetpack-flow-error">
											{ __(
												'The flow already starts at this time. Choose another one to save it.',
												'jetpack-flow-pkg'
											) }
										</Text>
									) }
									{ isOpen && !! item?.fields.length && (
										<StepFields
											item={ item }
											config={ flow.trigger_config?.[ id ] ?? {} }
											catalog={ catalog }
											onChange={ config => configure( id, config ) }
										/>
									) }
								</Stack>
							);
						} ) }

						{ flow.triggers.length > 0 && remaining.length > 0 && <Or /> }
						{ flow.triggers.length > 0 && remaining.length > 0 && ! picking && (
							<Stack justify="center" className="jetpack-flow-enter">
								<IconButton
									variant="minimal"
									tone="neutral"
									label={ __( 'Add another trigger', 'jetpack-flow-pkg' ) }
									icon={ plus }
									onClick={ () => onFocus( { kind: 'new_trigger', id: '' } ) }
								/>
							</Stack>
						) }
						{ isEmpty && busy && <Text>{ __( 'Building your flow…', 'jetpack-flow-pkg' ) }</Text> }
						{ picking && (
							<Stack justify="flex-end">
								<Button variant="minimal" onClick={ () => onFocus( null ) }>
									{ __( 'Cancel', 'jetpack-flow-pkg' ) }
								</Button>
							</Stack>
						) }
						{ showPalette && <Palette kind="trigger" items={ remaining } onPick={ pick } /> }

						{ flow.triggers.includes( 'inbound_event' ) && (
							<Field.Root className="jetpack-flow-enter">
								<Field.Label>{ __( 'Webhook URL', 'jetpack-flow-pkg' ) }</Field.Label>
								<Stack align="center" gap="sm">
									<Input
										{ ...noAutofill }
										readOnly
										value={
											flow.inbound_url ||
											__( 'The secret URL appears after you save.', 'jetpack-flow-pkg' )
										}
									/>
									<Button
										variant="outline"
										disabled={ ! flow.inbound_url }
										onClick={ () => navigator.clipboard?.writeText( flow.inbound_url ?? '' ) }
									>
										{ __( 'Copy', 'jetpack-flow-pkg' ) }
									</Button>
								</Stack>
								<Field.Description>
									{ __(
										'Send a GET or POST request here from any program. Treat the URL like a password.',
										'jetpack-flow-pkg'
									) }
								</Field.Description>
							</Field.Root>
						) }
						{ flow.triggers.some( id => catalog.triggers.find( t => t.id === id )?.inbound ) && (
							<Stack justify="flex-end">
								<Button
									variant="minimal"
									onClick={ () => navigator.clipboard?.writeText( catalog.inbound_url ) }
								>
									{ __( 'Copy inbound events URL', 'jetpack-flow-pkg' ) }
								</Button>
							</Stack>
						) }
					</Stack>
				</Card.Content>
			</Card.Root>
		</Glow>
	);
}

/** The flow as a column of cards: one trigger card, then one card per action. */
export function FlowCanvas( {
	flow,
	catalog,
	recipients,
	busy,
	added = [],
	openId,
	onOpen,
	focus,
	onFocus,
	onChange,
}: Props ) {
	// Until there is an action, the "Then…" card is the picker itself.
	const pickingAt =
		flow.steps.length > 0 && focus?.kind === 'new_step'
			? flow.steps.findIndex( step => step.id === focus.id ) + 1
			: null;
	const isPicker = ( index: number ) => flow.steps.length === 0 || pickingAt === index;
	const placeAt = ( index: number ): Focus => ( {
		kind: 'new_step',
		id: flow.steps[ index - 1 ]?.id ?? '',
	} );

	const tokensByTrigger = flow.triggers.map( id => triggerOf( id, flow, catalog )?.tokens ?? [] );
	const triggerTokens = [ ...new Set( tokensByTrigger.flat() ) ];
	const isAlwaysThere = ( token: string ) =>
		tokensByTrigger.every( tokens => tokens.includes( token ) );
	// Plugins and services may give a value of the same name another meaning.
	const isOurs = flow.triggers.every( id => triggerOf( id, flow, catalog )?.described );
	const values = isOurs ? catalog.values : {};
	const optionsOfValues = Object.fromEntries(
		Object.entries( values )
			.filter( ( [ , { options } ] ) => options.length )
			.map( ( [ name, { options } ] ) => [ name, options ] )
	);
	const tokensNote = triggerTokens.every( isAlwaysThere )
		? undefined
		: __(
				'A value stays empty when the trigger that started the flow does not have it.',
				'jetpack-flow-pkg'
			);

	const insert = ( index: number, picked: string ) => {
		const shortcut = catalog.shortcuts.find( item => item.id === picked );
		const type = shortcut?.action ?? picked;
		const step = newStep( type, catalog );
		Object.assign( step.config, shortcut?.config );
		if ( type === 'decide' ) {
			let name = 'decision';
			for ( let i = 2; flow.steps.some( other => other.name === name ); i++ ) {
				name = `decision_${ i }`;
			}
			step.name = name;
		}
		if ( type === 'continue_if' ) {
			step.only_if = [ { value: '', is: 'is', to: '' } ];
		}
		const steps = [ ...flow.steps ];
		const reads = catalog.actions.find( a => a.id === type )?.fields.find( field => field.reads );
		if ( reads ) {
			const collected = steps.slice( 0, index ).some( other => other.type === COLLECT );
			// A schedule brings nothing to read, so the items have to be collected first.
			const collect =
				! collected &&
				flow.triggers.length > 0 &&
				flow.triggers.every( id => id.startsWith( 'schedule_' ) );
			if ( collected || collect ) {
				step.config[ reads.name ] = '{{collected_items}}';
			}
			if ( collect ) {
				steps.splice( index++, 0, newStep( COLLECT, catalog ) );
			}
		}
		steps.splice( index, 0, step );
		onChange( { ...flow, steps } );
		onFocus( { kind: 'step', id: step.id } );
		onOpen( step.id );
	};

	const slot = ( index: number ) =>
		isPicker( index ) ? (
			<>
				<Wire />
				<Glow
					className="jetpack-flow-enter"
					active={ busy && pickingAt === index }
					selected={ pickingAt === index }
				>
					<Card.Root className="jetpack-flow-card">
						<Card.Header>
							<Stack align="center" justify="space-between" gap="md">
								<Card.Title>{ __( 'Then…', 'jetpack-flow-pkg' ) }</Card.Title>
								{ flow.steps.length > 0 && (
									<Button variant="minimal" onClick={ () => onFocus( null ) }>
										{ __( 'Cancel', 'jetpack-flow-pkg' ) }
									</Button>
								) }
							</Stack>
						</Card.Header>
						<Card.Content>
							<Palette
								kind="action"
								items={ pickableActions( catalog ) }
								onPick={ item => insert( index, item.id ) }
							/>
						</Card.Content>
					</Card.Root>
				</Glow>
			</>
		) : (
			<Wire onAdd={ () => onFocus( placeAt( index ) ) } />
		);

	return (
		<div className="jetpack-flow-canvas">
			<TriggerCard { ...{ flow, catalog, busy, focus, onFocus, onChange } } />
			{ ( flow.triggers.length > 0 || flow.steps.length > 0 || ! busy ) && (
				<div className="jetpack-flow-canvas__then">
					{ flow.steps.map( ( step, index ) => {
						const action = actionOf( step, catalog );
						const earlier = flow.steps.slice( 0, index );
						const tokens = [
							...new Set( [
								...triggerTokens,
								// Every run has these.
								'site_name',
								'site_url',
								...earlier.flatMap( previous => outputsOf( previous, catalog ) ),
							] ),
						];
						const change = ( changes: Partial< Step > ) =>
							onChange( {
								...flow,
								steps: flow.steps.map( s => ( s.id === step.id ? { ...s, ...changes } : s ) ),
							} );
						const place: Focus = { kind: 'step', id: step.id };
						const isPicked = isSame( focus, place );
						return (
							<div
								id={ `jetpack-flow-${ step.id }` }
								className="jetpack-flow-canvas__item jetpack-flow-enter"
								style={ {
									animationDelay: `${ Math.max( 0, added.indexOf( step.id ) ) * REVEAL_DELAY }ms`,
								} }
								key={ step.id }
							>
								{ slot( index ) }
								<Glow active={ busy && ( ! focus || isPicked ) } selected={ isPicked }>
									<CollapsibleCard.Root
										className="jetpack-flow-card"
										open={ openId === step.id }
										onOpenChange={ open => {
											onOpen( open ? step.id : null );
											onFocus( open ? place : null );
										} }
									>
										<CollapsibleCard.Header>
											<Stack align="center" gap="md">
												{ action && <ProductIcon product={ action.product } size={ 28 } /> }
												<Stack direction="column" gap="xs">
													<Card.Title>{ stepTitle( step, catalog, recipients ) }</Card.Title>
													{ !! step.only_if?.length && openId !== step.id && (
														<Text variant="body-sm">
															{ sprintf(
																/* translators: %s: conditions, such as "decision.team is sales". */
																__( 'Only if %s', 'jetpack-flow-pkg' ),
																describeConditions( step.only_if )
															) }
														</Text>
													) }
												</Stack>
											</Stack>
										</CollapsibleCard.Header>
										<CollapsibleCard.Content>
											<Stack direction="column" gap="md">
												{ action && (
													<StepFields
														item={ action }
														config={ step.config }
														catalog={ catalog }
														tokens={ action.fields.length ? tokens : [] }
														tokensNote={ tokensNote }
														onChange={ config => change( { config } ) }
													/>
												) }
												<ConditionsField
													conditions={ step.only_if ?? [] }
													tokens={ tokens }
													choices={ { ...optionsOfValues, ...choicesOf( earlier ) } }
													values={ values }
													onChange={ conditions => change( { only_if: conditions } ) }
												/>
												<Stack justify="flex-end">
													<Button
														variant="minimal"
														onClick={ () =>
															onChange( {
																...flow,
																steps: flow.steps.filter( s => s.id !== step.id ),
															} )
														}
													>
														{ __( 'Remove action', 'jetpack-flow-pkg' ) }
													</Button>
												</Stack>
											</Stack>
										</CollapsibleCard.Content>
									</CollapsibleCard.Root>
								</Glow>
							</div>
						);
					} ) }
					{ slot( flow.steps.length ) }
				</div>
			) }
		</div>
	);
}
