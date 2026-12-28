import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import { Button, Spinner, Stack, Text } from '@wordpress/ui';
import { fetchCatalog, fetchFlow, planFlow, saveFlow, suggestName } from '../api';
import { describeFocus, isSame, nextFocus } from '../focus';
import { pickedIds } from '../prompt';
import { repeatedTimes } from '../schedules';
import { actionOf, isComplete, triggerOf } from '../shortcuts';
import { findByName } from '../suggestions';
import { loadRecipients, useRecipients } from '../use-recipients';
import { useSetup } from '../use-setup';
import { Chat } from './chat';
import { FlowCanvas } from './flow-canvas';
import { FlowPage } from './flow-page';
import { NextStep } from './next-step';
import { PromptBox } from './prompt-box';
import type { ChatMessage } from './chat';
import type { Focus, FocusLabel } from '../focus';
import type { Prompt, Suggestion } from '../prompt';
import type { Catalog, Connection, Flow } from '../types';

const blankFlow = (): Flow => ( {
	id: null,
	name: '',
	enabled: true,
	triggers: [],
	steps: [],
} );

/** One sentence naming what a flow does, for the chat reply. */
function describeFlow( flow: Flow, catalog: Catalog ) {
	const when = flow.triggers
		.map( id => triggerOf( id, flow, catalog )?.label ?? id )
		.join( ' or ' );
	if ( ! flow.steps.length ) {
		/* translators: %s: trigger names. */
		return sprintf( __( 'Done. When %s, nothing happens yet.', 'jetpack-flow-pkg' ), when );
	}
	const then = flow.steps
		.map( step => actionOf( step, catalog )?.label ?? step.type )
		.join( ', then ' );
	if ( ! flow.triggers.length ) {
		/* translators: %s: action names. */
		return sprintf( __( 'Done. Once something starts it: %s.', 'jetpack-flow-pkg' ), then );
	}
	return sprintf(
		/* translators: 1: trigger names, 2: action names. */ __(
			'Done. When %1$s, then %2$s.',
			'jetpack-flow-pkg'
		),
		when,
		then
	);
}

/** Builds or edits exactly one flow; saving returns to the Flows tab. */
export function FlowEditor( { flowId }: { flowId?: number } ) {
	const navigate = useNavigate();
	const [ catalog, setCatalog ] = useState< Catalog | null >( null );
	const [ flow, setFlow ] = useState< Flow >( blankFlow );
	const [ prompt, setPrompt ] = useState< Prompt >( [] );
	const [ planning, setPlanning ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const [ messages, setMessages ] = useState< ChatMessage[] >( [] );
	const nextId = useRef( 0 );
	const planner = useRef< AbortController | null >( null );
	const [ nameTouched, setNameTouched ] = useState( false );
	const [ picked, setPicked ] = useState< Focus | null >( null );
	const [ added, setAdded ] = useState< string[] >( [] );
	const [ openId, setOpenId ] = useState< string | null >( null );
	// Whether the chat has led through any setup, which then deserves an ending.
	const [ guided, setGuided ] = useState( false );
	// A saved flow that lacks a trigger or action is off only because of that.
	const [ wasDraft, setWasDraft ] = useState( false );
	const setup = useSetup( flow, catalog );
	const next = planning || saving ? undefined : setup.current;
	const isFinished = guided && setup.isReady && ! planning;

	// A new flow starts with only the question; the first message opens the canvas and the chat.
	const started = !! flowId || messages.length > 0;

	// The picked step may have been removed since.
	const about = picked && catalog ? describeFocus( picked, flow, catalog ) : null;
	const focus = about ? picked : null;

	// Only what can go to the picked place.
	const only = focus ? about?.type : undefined;
	const focused = flow.steps.find( step => focus?.kind === 'step' && step.id === focus.id );
	const currentSteps = focused ? [ focused ] : flow.steps;
	const currentActions = only === 'trigger' ? [] : currentSteps.map( step => step.type );
	const suggestions = useMemo< Suggestion[] >(
		() =>
			[
				...( catalog?.triggers ?? [] ).map( item => ( { ...item, kind: 'trigger' as const } ) ),
				...( catalog?.actions ?? [] ).map( item => ( { ...item, kind: 'action' as const } ) ),
			].filter( item => ! only || item.kind === only ),
		[ catalog, only ]
	);

	const recipients = useRecipients( catalog, [
		...pickedIds( prompt, 'action' ),
		...currentActions,
	] );

	const say = ( role: ChatMessage[ 'role' ], text: string | Prompt, on?: FocusLabel | null ) =>
		setMessages( list => [
			...list,
			{
				id: nextId.current++,
				role,
				text: typeof text === 'string' ? [ text ] : text,
				about: on ?? undefined,
			},
		] );

	useEffect( () => {
		Promise.all( [ fetchCatalog(), flowId ? fetchFlow( flowId ) : Promise.resolve( null ) ] )
			.then( ( [ loadedCatalog, loadedFlow ] ) => {
				setCatalog( loadedCatalog );
				if ( loadedFlow ) {
					const isDraft = ! isComplete( loadedFlow );
					setFlow( { ...loadedFlow, enabled: loadedFlow.enabled || isDraft } );
					setWasDraft( isDraft );
					setNameTouched( true );
				}
			} )
			.catch( () => setError( __( 'Could not load Flow.', 'jetpack-flow-pkg' ) ) );
	}, [ flowId ] );

	const triggerKey = flow.triggers.join();
	const stepKey = flow.steps.map( step => step.type ).join();

	// Name the flow once it has a trigger and actions, until the user writes their own description.
	useEffect( () => {
		if ( nameTouched || ! triggerKey || ! stepKey ) {
			return undefined;
		}
		let current = true;
		const timer = setTimeout( () => {
			suggestName( flow )
				.then( ( { name } ) => current && name && setFlow( latest => ( { ...latest, name } ) ) )
				.catch( () => {} );
		}, 800 );
		return () => {
			current = false;
			clearTimeout( timer );
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Only the trigger and action types matter for the name.
	}, [ triggerKey, stepKey, nameTouched ] );

	const { recheckAccounts } = setup;
	const refresh = useCallback( () => {
		recheckAccounts();
		fetchCatalog()
			.then( setCatalog )
			.catch( () => {} );
	}, [ recheckAccounts ] );

	const connect = ( service: string, label: string, connection?: Connection ) => {
		if ( connection ) {
			const usesService = ( type: string ) =>
				catalog?.actions.find( action => action.id === type )?.service === service;
			setFlow( latest => ( {
				...latest,
				steps: latest.steps.map( step =>
					usesService( step.type )
						? { ...step, config: { ...step.config, connection_id: String( connection.id ) } }
						: step
				),
			} ) );
		}
		refresh();
		setGuided( true );
		/* translators: %s: service name, such as Telegram. */
		say( 'assistant', sprintf( __( '%s is connected.', 'jetpack-flow-pkg' ), label ) );
	};

	const fill = ( stepId: string, field: string, value: string ) => {
		setFlow( latest => ( {
			...latest,
			steps: latest.steps.map( step =>
				step.id === stepId ? { ...step, config: { ...step.config, [ field ]: value } } : step
			),
		} ) );
		setGuided( true );
	};

	const answer = ( stepId: string, field: string, value: string, label: string ) => {
		if ( next?.kind === 'question' ) {
			say( 'assistant', next.question );
		}
		say( 'user', label );
		fill( stepId, field, value );
	};

	/** Who a reply names, when that is all it says and the open question asks for a recipient. */
	const namedRecipient = async ( stepId: string, fieldName: string, reply: Prompt ) => {
		const step = flow.steps.find( ( { id } ) => id === stepId );
		const field = catalog?.actions
			.find( action => action.id === step?.type )
			?.fields.find( ( { name } ) => name === fieldName );
		const connection = step?.config.connection_id;
		if (
			field?.suggest !== 'recipients' ||
			! connection ||
			reply.some( part => typeof part !== 'string' )
		) {
			return undefined;
		}
		// AI can still read the reply without the list.
		const options = await loadRecipients( connection ).catch( () => [] );
		return findByName( options, reply.join( '' ) );
	};

	const show = ( stepId: string ) => {
		setPicked( { kind: 'step', id: stepId } );
		setOpenId( stepId );
		document
			.getElementById( `jetpack-flow-${ stepId }` )
			?.scrollIntoView( { block: 'start', behavior: 'smooth' } );
	};

	const build = async () => {
		const asked = prompt;
		// A typed reply may answer the open question, unless it is about another place.
		let question: { step: string; field: string } | null = null;
		if ( next?.kind === 'question' ) {
			question = { step: next.step_id, field: next.field };
		} else if ( next?.kind === 'half' ) {
			question = { step: '', field: next.field };
		}
		if ( focus && ! ( question?.step && isSame( focus, { kind: 'step', id: question.step } ) ) ) {
			question = null;
		}
		const controller = new AbortController();
		planner.current = controller;
		if ( question && ( next?.kind === 'question' || next?.kind === 'half' ) ) {
			say( 'assistant', next.question );
		}
		say( 'user', asked, about );
		setPrompt( [] );
		setPlanning( true );
		try {
			const named =
				question?.step && ( await namedRecipient( question.step, question.field, asked ) );
			if ( controller.signal.aborted ) {
				throw new Error( 'Stopped' );
			}
			if ( question && named ) {
				fill( question.step, question.field, named.value );
				return;
			}
			const result = await planFlow( asked, flow, focus, question, controller.signal );
			const planned = result.flows[ 0 ];
			if ( ! planned ) {
				say(
					'assistant',
					result.source === 'keywords' && ( flow.triggers.length || flow.steps.length )
						? __(
								'AI is unavailable, so I can only add triggers and actions that you pick from the suggestions while typing.',
								'jetpack-flow-pkg'
							)
						: __(
								'I could not match that to any connections. Pick triggers and actions yourself instead.',
								'jetpack-flow-pkg'
							)
				);
				return;
			}
			const known = flow.steps.map( step => step.id );
			setAdded( planned.steps.map( step => step.id ).filter( id => ! known.includes( id ) ) );
			setFlow( { ...flow, ...planned, id: flow.id, enabled: flow.enabled } );
			setGuided( guided || !! question );
			if ( focus ) {
				const moved = nextFocus( focus, flow, planned );
				setPicked( latest => ( isSame( latest, focus ) ? moved : latest ) );
			} else {
				// The other half changes what the flow is about.
				setNameTouched( !! planned.name && isComplete( planned ) );
			}
			say( 'assistant', describeFlow( planned, catalog as Catalog ) );
			if ( result.source === 'keywords' ) {
				say(
					'assistant',
					__( 'AI is unavailable, so this is a best guess from your keywords.', 'jetpack-flow-pkg' )
				);
			}
		} catch {
			if ( controller.signal.aborted ) {
				setPrompt( typed => ( typed.length ? typed : asked ) );
				say( 'assistant', __( 'Stopped. Nothing was changed.', 'jetpack-flow-pkg' ) );
			} else {
				say(
					'assistant',
					__( 'Something went wrong while building your flow.', 'jetpack-flow-pkg' )
				);
			}
		} finally {
			planner.current = null;
			setPlanning( false );
		}
	};

	const save = async () => {
		setSaving( true );
		setError( null );
		try {
			const saved = await saveFlow( { ...flow, enabled: flow.enabled && isComplete( flow ) } );
			if ( ! saved.missing?.length ) {
				navigate( { href: '/flows' } );
				return;
			}
			setFlow( { ...saved, enabled: true } );
			say(
				'assistant',
				sprintf(
					/* translators: %s: list of what is missing. */
					__( 'Saved, but it stays off until this is fixed: %s', 'jetpack-flow-pkg' ),
					saved.missing.map( item => item.message ).join( ' ' )
				)
			);
		} catch ( e ) {
			say(
				'assistant',
				( e as Error )?.message || __( 'Could not save the flow.', 'jetpack-flow-pkg' )
			);
		}
		setSaving( false );
	};

	let saveLabel: string = __( 'Save', 'jetpack-flow-pkg' );
	if ( saving ) {
		saveLabel = __( 'Saving…', 'jetpack-flow-pkg' );
	} else if ( ! isComplete( flow ) ) {
		saveLabel = __( 'Save as draft', 'jetpack-flow-pkg' );
	} else if ( ( flow.id === null || wasDraft || flow.missing?.length ) && flow.enabled ) {
		saveLabel = __( 'Save and enable', 'jetpack-flow-pkg' );
	}

	const canSave =
		! saving &&
		( flow.triggers.length > 0 || flow.steps.length > 0 ) &&
		! repeatedTimes( flow ).length;

	const loading = (
		<Stack align="center" justify="center" className="jetpack-flow-loading">
			{ error ? <Text>{ error }</Text> : <Spinner /> }
		</Stack>
	);

	const isAdding =
		! ( flow.triggers.length || flow.steps.length ) || focus?.kind.startsWith( 'new_' );
	let promptLabel: string = isAdding
		? __( 'What should happen?', 'jetpack-flow-pkg' )
		: __( 'What should change?', 'jetpack-flow-pkg' );
	if ( ! focus && next?.kind === 'half' ) {
		promptLabel = next.question;
	}
	const promptBox = (
		<PromptBox
			label={ promptLabel }
			about={ about ?? undefined }
			onClearAbout={ () => setPicked( null ) }
			value={ prompt }
			suggestions={ suggestions }
			recipients={ recipients }
			currentActions={ currentActions }
			busy={ planning }
			submitLabel={ started ? undefined : __( 'Build flow', 'jetpack-flow-pkg' ) }
			focusOnMount={ ! flowId }
			onChange={ setPrompt }
			onSubmit={ build }
			onStop={ () => planner.current?.abort() }
		/>
	);

	return (
		<FlowPage
			tab="new"
			actions={
				started && (
					<Stack align="center" gap="md">
						{ flow.id !== null && (
							<Button
								variant="outline"
								className="jetpack-flow-save"
								onClick={ () => navigate( { href: '/' } ) }
							>
								{ __( 'Cancel', 'jetpack-flow-pkg' ) }
							</Button>
						) }
						<Button className="jetpack-flow-save" disabled={ ! canSave } onClick={ save }>
							{ saveLabel }
						</Button>
					</Stack>
				)
			}
		>
			{ started ? (
				<div className="jetpack-flow-editor">
					<div className="jetpack-flow">
						{ catalog ? (
							<FlowCanvas
								recipients={ recipients }
								flow={ flow }
								catalog={ catalog }
								busy={ planning }
								added={ added }
								openId={ openId }
								onOpen={ setOpenId }
								focus={ focus }
								onFocus={ setPicked }
								onChange={ changed => {
									setFlow( changed );
									setGuided( guided || ( next?.kind === 'half' && isComplete( changed ) ) );
								} }
							/>
						) : (
							loading
						) }
					</div>
					{ catalog && (
						<Chat
							messages={ messages }
							next={ isFinished ? 'finished' : next?.key }
							hint={
								flow.triggers.length || flow.steps.length
									? __(
											'Tell me what should change. To talk about one place only, pick a trigger, an action or a plus in the flow.',
											'jetpack-flow-pkg'
										)
									: __(
											'Tell me what should happen, or pick a trigger in the flow to start.',
											'jetpack-flow-pkg'
										)
							}
							footer={ promptBox }
						>
							{ next && (
								<NextStep
									step={ next }
									count={ setup.count }
									flow={ flow }
									catalog={ catalog }
									onInstalled={ name => {
										refresh();
										say(
											'assistant',
											/* translators: %s: plugin name. */ sprintf(
												__( '%s is ready.', 'jetpack-flow-pkg' ),
												name
											)
										);
									} }
									onConnected={ connect }
									onAnswer={ answer }
									onShow={ show }
									onReturn={ refresh }
									onSkip={ () => setup.skip( next.key ) }
								/>
							) }
							{ isFinished && (
								<Stack
									direction="column"
									align="start"
									gap="md"
									className="jetpack-flow-chat__message is-assistant jetpack-flow-enter"
								>
									<Text>
										{ __( 'Everything is set up. Your flow is ready to run.', 'jetpack-flow-pkg' ) }
									</Text>
									<Button size="compact" disabled={ ! canSave } onClick={ save }>
										{ saveLabel }
									</Button>
								</Stack>
							) }
						</Chat>
					) }
				</div>
			) : (
				<div className="jetpack-flow-start">{ catalog ? promptBox : loading }</div>
			) }
		</FlowPage>
	);
}
