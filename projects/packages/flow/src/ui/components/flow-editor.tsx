import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import { Button, Spinner, Stack, Text } from '@wordpress/ui';
import {
	activateModule,
	fetchCatalog,
	fetchFlow,
	installAndActivate,
	planFlow,
	saveDraft,
	saveFlow,
	suggestName,
} from '../api';
import { asksToSave, asksWhatIsPossible, saysNo, saysYes } from '../commands';
import { flowFrom } from '../examples';
import { describeFocus, isSame, nextFocus } from '../focus';
import { pickedIds, promptText } from '../prompt';
import { repeatedTimes } from '../schedules';
import { actionOf, isComplete, triggerOf } from '../shortcuts';
import { findByName } from '../suggestions';
import { useAutosave } from '../use-autosave';
import { loadRecipients, useRecipients } from '../use-recipients';
import { useSetup } from '../use-setup';
import { Chat } from './chat';
import { FlowCanvas } from './flow-canvas';
import { FlowPage } from './flow-page';
import { canTurnOn, NextStep, turnOnAnswer, turnOnQuestion } from './next-step';
import { PreviewDialog } from './preview-dialog';
import { PromptBox } from './prompt-box';
import { errorText } from './single-account';
import type { ChatMessage } from './chat';
import type { Focus, FocusLabel } from '../focus';
import type { Prompt, Suggestion } from '../prompt';
import type { Catalog, Connection, Flow } from '../types';
import type { TurnOnStep } from './next-step';

const blankFlow = (): Flow => ( {
	id: null,
	name: '',
	enabled: true,
	triggers: [],
	steps: [],
} );

const possibleReply = () =>
	__(
		'Pick what should start the flow and what should happen then. Or describe it in your own words, such as “When someone submits a form, email me a summary”.',
		'jetpack-flow-pkg'
	);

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

type Props = {
	flowId?: number;
	/** The example that a new flow starts from. */
	exampleId?: string;
};

/** Builds or edits exactly one flow; saving returns to the Flows tab. */
export function FlowEditor( { flowId, exampleId }: Props ) {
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
	// Whether the flow runs now; "enabled" is whether it should after saving.
	const [ isOn, setIsOn ] = useState( false );
	// Whether the chat waits to hear if a saved flow should be on.
	const [ asking, setAsking ] = useState( false );
	// The plugin or module that is being turned on, or could not be, by the key of its step.
	const [ install, setInstall ] = useState< { key: string; error?: string } | null >( null );
	const autosave = useAutosave( flow, saved =>
		setFlow( latest =>
			latest.id === saved.id && latest.inbound_url === saved.inbound_url
				? latest
				: { ...latest, id: saved.id, inbound_url: saved.inbound_url }
		)
	);
	const setup = useSetup( flow, catalog );
	const next = planning || saving ? undefined : setup.current;
	const canEnable =
		asking && ! next && ! planning && ! saving && ! setup.isChecking && isComplete( flow );
	const isFinished = guided && setup.isReady && ! planning && ! asking;

	// A new flow starts with only the question; the first message opens the canvas and the chat.
	const [ isManual, setIsManual ] = useState( false );
	const started = !! flowId || !! exampleId || isManual || messages.length > 0;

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
			].filter( item => ! item.hidden && ( ! only || item.kind === only ) ),
		[ catalog, only ]
	);

	const recipients = useRecipients( catalog, [
		...pickedIds( prompt, 'action' ),
		...currentActions,
	] );

	const say = (
		role: ChatMessage[ 'role' ],
		text: string | Prompt,
		on?: FocusLabel | null,
		link?: ChatMessage[ 'link' ]
	) =>
		setMessages( list => [
			...list,
			{
				id: nextId.current++,
				role,
				text: typeof text === 'string' ? [ text ] : text,
				about: on ?? undefined,
				link,
			},
		] );

	const sayNoAi = ( text: string ) => {
		const url = catalog?.connectors_url;
		say(
			'assistant',
			text,
			null,
			url
				? {
						url,
						label: __( 'Fix', 'jetpack-flow-pkg' ),
					}
				: undefined
		);
	};

	useEffect( () => {
		Promise.all( [ fetchCatalog(), flowId ? fetchFlow( flowId ) : Promise.resolve( null ) ] )
			.then( ( [ loadedCatalog, loadedFlow ] ) => {
				setCatalog( loadedCatalog );
				if ( exampleId ) {
					const example = loadedCatalog.examples.find( ( { id } ) => id === exampleId );
					if ( ! example ) {
						navigate( { href: '/examples' } );
						return;
					}
					const copy = flowFrom( example, loadedCatalog );
					// Only looking at an example should not leave a draft behind.
					autosave.remember( copy );
					setFlow( copy );
					setNameTouched( true );
					setGuided( true );
					say(
						'assistant',
						sprintf(
							/* translators: %s: name of an example flow. */
							__(
								'Here is “%s”. Change anything you like, in the flow or by telling me.',
								'jetpack-flow-pkg'
							),
							example.name
						)
					);
				}
				if ( loadedFlow ) {
					const { draft, ...saved } = loadedFlow;
					// What lacks a trigger or action is off only because of that.
					const isDraft = ! isComplete( saved );
					const edited = { ...saved, ...draft, enabled: saved.enabled || isDraft };
					autosave.remember( edited );
					setFlow( edited );
					setIsOn( saved.enabled );
					setNameTouched( true );
					if ( draft ) {
						say(
							'assistant',
							__(
								'Here are your latest changes. The flow runs without them until you save.',
								'jetpack-flow-pkg'
							)
						);
					}
				}
			} )
			.catch( () => setError( __( 'Could not load Flow.', 'jetpack-flow-pkg' ) ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Loads once; the rest is stable or only sets state.
	}, [ flowId, exampleId ] );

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
		return fetchCatalog()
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

	const jetpackConnected = () => {
		refresh();
		setGuided( true );
		say( 'assistant', __( 'Jetpack is connected.', 'jetpack-flow-pkg' ) );
	};

	const turnOn = async ( step: TurnOnStep, isTyped = false ) => {
		const { key } = step;
		setInstall( { key } );
		let failed = '';
		try {
			await ( step.kind === 'plugin'
				? installAndActivate( step.plugin.file, step.plugin.status )
				: activateModule( step.module ) );
		} catch ( e ) {
			failed = errorText( e );
		}
		// Also after an error, as the plugin may be installed and only failed to start.
		await refresh();
		if ( failed ) {
			setInstall( { key, error: failed } );
			return;
		}
		setInstall( null );
		setGuided( true );
		if ( ! isTyped ) {
			say( 'assistant', turnOnQuestion( step ) );
			say( 'user', turnOnAnswer( step ) );
		}
		say(
			'assistant',
			step.kind === 'plugin'
				? /* translators: %s: plugin name. */
					sprintf( __( '%s is ready.', 'jetpack-flow-pkg' ), step.plugin.name )
				: __( 'The Jetpack feature is on.', 'jetpack-flow-pkg' )
		);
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

	const showPossible = ( asked: Prompt ) => {
		say( 'user', asked );
		say( 'assistant', possibleReply() );
		setPrompt( [] );
	};

	const save = async ( enabled = flow.enabled ) => {
		setSaving( true );
		setError( null );
		setAsking( false );
		try {
			const id = await autosave.settle();
			// The draft waits aside, so that a flow that is on is not switched off by it.
			if ( isOn && ! isComplete( flow ) ) {
				await saveDraft( { ...flow, id } );
				navigate( { href: '/flows' } );
				return;
			}
			const saved = await saveFlow( { ...flow, id, enabled: enabled && isComplete( flow ) } );
			autosave.remember( saved );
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

	/** Save without leaving the chat. Turning a flow on is a question of its own. */
	const saveFromChat = async ( target: Flow ) => {
		if ( ! target.triggers.length && ! target.steps.length ) {
			say( 'assistant', __( 'There is nothing to save yet.', 'jetpack-flow-pkg' ) );
			return;
		}
		if ( repeatedTimes( target ).length ) {
			say(
				'assistant',
				__(
					'The flow has the same time twice. Change or remove one of them first.',
					'jetpack-flow-pkg'
				)
			);
			return;
		}
		setSaving( true );
		try {
			const id = await autosave.settle();
			if ( isOn && ! isComplete( target ) ) {
				await saveDraft( { ...target, id } );
				say(
					'assistant',
					__(
						'Your changes are kept as a draft. The flow runs as before until they have a trigger and an action, and you save.',
						'jetpack-flow-pkg'
					)
				);
				setSaving( false );
				return;
			}
			const saved = await saveFlow( { ...target, id, enabled: isOn } );
			const kept = { ...target, id: saved.id, inbound_url: saved.inbound_url };
			autosave.remember( kept );
			setFlow( kept );
			setIsOn( saved.enabled );
			setAsking( ! saved.enabled );
			setGuided( false );
			let reply: string = __( 'Saved.', 'jetpack-flow-pkg' );
			if ( saved.enabled ) {
				reply = __(
					'Saved. The flow is on, so your changes work from now on.',
					'jetpack-flow-pkg'
				);
			} else if ( ! isComplete( target ) ) {
				reply = __(
					'Saved as a draft. It can be enabled once it has a trigger and an action.',
					'jetpack-flow-pkg'
				);
			}
			say( 'assistant', reply );
		} catch ( e ) {
			say(
				'assistant',
				( e as Error )?.message || __( 'Could not save the flow.', 'jetpack-flow-pkg' )
			);
		}
		setSaving( false );
	};

	const enableQuestion = __( 'Should the flow be enabled now?', 'jetpack-flow-pkg' );
	const leaveOff = () => {
		setAsking( false );
		setGuided( false );
		say(
			'assistant',
			__( 'OK, it stays off. You can enable it later in the Flows tab.', 'jetpack-flow-pkg' )
		);
	};

	/** Handle a message that is a short command or a reply, which takes no AI. */
	const obey = ( asked: Prompt ) => {
		const text = asked.every( part => typeof part === 'string' ) ? promptText( asked ) : '';
		if ( asksWhatIsPossible( text ) ) {
			showPossible( asked );
			return true;
		}
		if ( canTurnOn( next ) && ( saysYes( text ) || saysNo( text ) ) ) {
			say( 'assistant', turnOnQuestion( next ) );
			say( 'user', asked );
			setPrompt( [] );
			if ( saysYes( text ) ) {
				turnOn( next, true );
			} else {
				setup.skip( next.key );
				say(
					'assistant',
					next.kind === 'plugin'
						? sprintf(
								/* translators: %s: plugin name. */
								__( 'OK. The flow cannot be enabled until %s is active.', 'jetpack-flow-pkg' ),
								next.plugin.name
							)
						: __(
								'OK. The flow cannot be enabled until the Jetpack feature is on.',
								'jetpack-flow-pkg'
							)
				);
			}
			return true;
		}
		const isYes = canEnable && saysYes( text );
		const isNo = canEnable && saysNo( text );
		if ( ! isYes && ! isNo && ! asksToSave( text ) ) {
			return false;
		}
		if ( isYes || isNo ) {
			say( 'assistant', enableQuestion );
		}
		say( 'user', asked );
		setPrompt( [] );
		if ( isYes ) {
			save( true );
		} else if ( isNo ) {
			leaveOff();
		} else {
			saveFromChat( flow );
		}
		return true;
	};

	const build = async () => {
		const asked = prompt;
		const isInstalling = !! install && ! install.error;
		if ( saving || isInstalling || obey( asked ) ) {
			return;
		}
		// A typed reply may answer the open question, unless it is about another place.
		let question: { step: string; field: string } | null = null;
		if ( next?.kind === 'question' ) {
			question = { step: next.step_id, field: next.field };
		} else if ( setup.half?.kind === 'half' ) {
			question = { step: '', field: setup.half.field };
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
			if ( result.intent === 'help' ) {
				say( 'assistant', possibleReply() );
				return;
			}
			if ( ! planned ) {
				if ( result.source === 'keywords' && ( flow.triggers.length || flow.steps.length ) ) {
					sayNoAi(
						__(
							'AI is unavailable, so I can only add triggers and actions that you pick from the suggestions while typing.',
							'jetpack-flow-pkg'
						)
					);
					return;
				}
				say(
					'assistant',
					__(
						'I could not match that to any connections. Pick triggers and actions yourself instead.',
						'jetpack-flow-pkg'
					)
				);
				return;
			}
			const known = flow.steps.map( step => step.id );
			setAdded( planned.steps.map( step => step.id ).filter( id => ! known.includes( id ) ) );
			const changed = { ...flow, ...planned, id: flow.id, enabled: flow.enabled };
			setFlow( changed );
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
				sayNoAi(
					__( 'AI is unavailable, so this is a best guess from your keywords.', 'jetpack-flow-pkg' )
				);
			}
			if ( result.intent === 'save' ) {
				await saveFromChat( changed );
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

	let saveLabel: string = __( 'Save', 'jetpack-flow-pkg' );
	if ( saving ) {
		saveLabel = __( 'Saving…', 'jetpack-flow-pkg' );
	} else if ( ! isComplete( flow ) ) {
		saveLabel = __( 'Save as draft', 'jetpack-flow-pkg' );
	} else if ( ! isOn && flow.enabled ) {
		saveLabel = __( 'Save and enable', 'jetpack-flow-pkg' );
	}

	const canSave =
		! saving &&
		( flow.triggers.length > 0 || flow.steps.length > 0 ) &&
		! repeatedTimes( flow ).length;

	let cardKey = next?.key;
	if ( canEnable ) {
		cardKey = 'enable';
	} else if ( isFinished ) {
		cardKey = 'finished';
	}
	const draftStatus = {
		'': '',
		saving: __( 'Saving draft…', 'jetpack-flow-pkg' ),
		saved: __( 'Draft saved', 'jetpack-flow-pkg' ),
		error: __( 'Could not save the draft', 'jetpack-flow-pkg' ),
	};

	/** A flow that is on stays as it was; the changes to any other are already saved. */
	const leave = async () => {
		if ( isOn ) {
			await autosave.discard().catch( () => {} );
		}
		navigate( { href: '/' } );
	};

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
	const hint =
		flow.triggers.length || flow.steps.length
			? __(
					'Tell me what should change. To talk about one place only, pick a trigger, an action or a plus in the flow.',
					'jetpack-flow-pkg'
				)
			: __(
					'Tell me what should happen, or pick a trigger in the flow to start.',
					'jetpack-flow-pkg'
				);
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
			focusOnMount={ ! flowId && ! exampleId }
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
						<Text variant="body-sm" role="status">
							{ draftStatus[ autosave.status ] }
						</Text>
						{ catalog && isComplete( flow ) && <PreviewDialog flow={ flow } catalog={ catalog } /> }
						{ !! flowId && (
							<Button variant="outline" className="jetpack-flow-save" onClick={ leave }>
								{ isOn ? __( 'Cancel', 'jetpack-flow-pkg' ) : __( 'Close', 'jetpack-flow-pkg' ) }
							</Button>
						) }
						<Button className="jetpack-flow-save" disabled={ ! canSave } onClick={ () => save() }>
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
							next={ cardKey }
							hint={ isManual ? undefined : hint }
							footer={ promptBox }
						>
							{ next && (
								<NextStep
									step={ next }
									count={ setup.count }
									flow={ flow }
									catalog={ catalog }
									installing={ install?.key === next.key && ! install.error }
									installError={ install?.key === next.key ? ( install.error ?? '' ) : '' }
									onInstall={ () => canTurnOn( next ) && turnOn( next ) }
									onJetpackConnected={ jetpackConnected }
									onConnected={ connect }
									onAnswer={ answer }
									onShow={ show }
									onReturn={ refresh }
									onSkip={ () => setup.skip( next.key ) }
								/>
							) }
							{ canEnable && (
								<Stack
									direction="column"
									align="start"
									gap="md"
									className="jetpack-flow-chat__message is-assistant jetpack-flow-enter"
								>
									<Text>{ enableQuestion }</Text>
									<Stack gap="sm">
										<Button size="compact" onClick={ () => save( true ) }>
											{ __( 'Enable', 'jetpack-flow-pkg' ) }
										</Button>
										<Button variant="minimal" tone="neutral" size="compact" onClick={ leaveOff }>
											{ __( 'Not now', 'jetpack-flow-pkg' ) }
										</Button>
									</Stack>
								</Stack>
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
									<Button size="compact" disabled={ ! canSave } onClick={ () => save() }>
										{ saveLabel }
									</Button>
								</Stack>
							) }
						</Chat>
					) }
				</div>
			) : (
				<div className="jetpack-flow-start">
					{ catalog ? (
						<>
							{ promptBox }
							<Stack justify="center" gap="sm" wrap="wrap">
								<Button
									variant="minimal"
									tone="neutral"
									onClick={ () => navigate( { href: '/examples' } ) }
								>
									{ __( 'Show me what’s possible?', 'jetpack-flow-pkg' ) }
								</Button>
								<Button variant="minimal" tone="neutral" onClick={ () => setIsManual( true ) }>
									{ __( 'Create manually', 'jetpack-flow-pkg' ) }
								</Button>
							</Stack>
						</>
					) : (
						loading
					) }
				</div>
			) }
		</FlowPage>
	);
}
