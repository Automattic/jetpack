import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { comment, copy as copyIcon } from '@wordpress/icons';
import { Button, ButtonLink, Dialog, Icon, Stack, Text, Tooltip } from '@wordpress/ui';
import {
	trackWizardMcpLinkClicked,
	trackWizardMcpPromptCopied,
	trackWizardMcpWaitingViewed,
} from '../lib/tracks.ts';
import { bringYourAiToolCopy } from './ai-tool-copy.ts';
import { chatGptIcon, claudeIcon } from './connector-icons.tsx';
import {
	AI_TOOL_URLS,
	aiToolRowStatus,
	aiToolView,
	checkOnReturn,
	CONNECT_YOURSELF_PROMPT,
	COPIED_RESET_MS,
	existingConnections,
	findNewConnections,
	isReadOnlyAccess,
	MCP_POLL_TIMEOUT_MS,
	mcpPollSchedule,
	otherConnectionCount,
	otherToolConnected,
	otherWaitBaseline,
	rewaitOnReturn,
	rewaitOtherOnReturn,
	stuckTool,
	type AiTool,
	type GoalsVariation,
} from './lib.ts';
import type { Ref } from 'react';

const MCP_CONNECTIONS_PATH = '/wpcom/v2/ai-launchpad/mcp-connections';

// Also asks for the count of other AI tools, an extra lookup on Simple.
const MCP_CONNECTIONS_WITH_OTHERS_PATH = `${ MCP_CONNECTIONS_PATH }?other_connections=1`;

/** The GET /mcp-connections answer. */
interface McpConnections {
	connections?: string[];
	access_level?: string | null;
	other_connections?: unknown;
}

interface Props {
	// The goals_variation the view's events report, or null to leave it out.
	variation: GoalsVariation | null;
	// Whether a new connection can be detected. Without it, Connect only opens the AI tool.
	detectsConnections: boolean;
	// Whether each check asks WordPress.com over the network.
	pollsRemotely: boolean;
	// The AI tools shown as connected, in the order they connected.
	connected: AiTool[];
	// Called with each AI tool once its connection shows up, and whether it was connected before the view opened.
	onConnected: ( tool: AiTool, alreadyConnected?: boolean ) => void;
	// Whether a connected tool has only read-only access.
	readOnly: boolean;
	// Called on each check with the account's MCP access level.
	onReadOnlyChange: ( accessLevel: string | null ) => void;
	// Whether allowing full access from the wizard failed.
	allowFullAccessFailed: boolean;
	// Called each time the prompt for another AI tool is copied.
	onPromptCopied: () => void;
	// Whether another AI tool connected since its prompt was copied.
	otherConnected: boolean;
	// Called once another AI tool's new connection shows up.
	onOtherConnected: () => void;
	titleRef?: Ref< HTMLHeadingElement >;
}

/**
 * The "Which AI do you use?" view, shown when Continue is clicked on "Build with AI".
 *
 * After a Connect click it waits for the new connection, checking when the tab is shown again and on
 * `mcpPollSchedule()`'s timer; with no wait running it checks once on each return to the tab or window. With read-only
 * access it keeps checking, so allowing full access shows the tool as connected. A tool still not connected offers Try
 * again, per `stuckTool()`.
 *
 * @param props                       - Component props.
 * @param props.variation             - The goals_variation the view's events report.
 * @param props.detectsConnections    - Whether a new connection can be detected.
 * @param props.pollsRemotely         - Whether each check asks WordPress.com over the network.
 * @param props.connected             - The AI tools shown as connected.
 * @param props.onConnected           - Called with the AI tool once its new connection shows up.
 * @param props.readOnly              - Whether a connected tool has only read-only access.
 * @param props.onReadOnlyChange      - Called on each check with the account's MCP access level.
 * @param props.allowFullAccessFailed - Whether allowing full access from the wizard failed.
 * @param props.onPromptCopied        - Called each time the prompt for another AI tool is copied.
 * @param props.otherConnected        - Whether another AI tool connected since its prompt was copied.
 * @param props.onOtherConnected      - Called once another AI tool's new connection shows up.
 * @param props.titleRef              - Ref to the view title, focused when the view opens.
 * @return The AI tool view.
 */
export default function AiToolStep( {
	variation,
	detectsConnections,
	pollsRemotely,
	connected,
	onConnected,
	readOnly,
	onReadOnlyChange,
	allowFullAccessFailed,
	onPromptCopied,
	otherConnected,
	onOtherConnected,
	titleRef,
}: Props ) {
	const id = useId();
	const copy = bringYourAiToolCopy();
	// The tools whose Connect was clicked.
	const [ clicked, setClicked ] = useState< AiTool[] >( [] );
	// The tool clicked most recently, while still waiting for a connection.
	const [ waitingFor, setWaitingFor ] = useState< AiTool | null >( null );
	// When Connect or Try again was last clicked, so each click restarts the timeout and the wait before Try again.
	const [ waitStartedAt, setWaitStartedAt ] = useState( 0 );
	// Whether the page is back in view since that click: set on return to the tab or window, cleared when the tab hides.
	const backOnTab = useRef( false );
	// The tool offering Try again, per `stuckTool()`. Left set once it connects, since Connected shows first.
	const [ stuck, setStuck ] = useState< AiTool | null >( null );
	// When Copy prompt last copied, in milliseconds, or 0 while it shows Copy prompt.
	const [ copiedAt, setCopiedAt ] = useState( 0 );
	// The tools that were connected before the view opened.
	const [ existingTools, setExistingTools ] = useState< AiTool[] >( [] );
	// Whether the tools connected before the view opened are known.
	const [ existingKnown, setExistingKnown ] = useState( false );
	// Whether a copy is waiting for another AI tool to connect.
	const [ waitingForOther, setWaitingForOther ] = useState( false );
	// The count to beat while waiting: the first count read after the copy, lowered if it drops.
	const [ otherBaseline, setOtherBaseline ] = useState< number | null >( null );
	// When the prompt was last copied for a wait, so each copy restarts the wait's timeout.
	const [ otherWaitStartedAt, setOtherWaitStartedAt ] = useState( 0 );
	// The count the last timed-out wait for another AI tool started from.
	const [ otherTimedOut, setOtherTimedOut ] = useState< number | null >( null );
	const tools = [
		{ tool: 'chatgpt' as const, icon: chatGptIcon },
		{ tool: 'claude' as const, icon: claudeIcon },
	];
	const view = aiToolView( connected, waitingFor, readOnly, stuck, otherConnected );
	let title: string = copy.viewTitle;
	let subtitle: string = copy.viewSubtitle;
	if ( view === 'read_only' && connected.length === 2 ) {
		title = copy.bothReadOnlyTitle;
		subtitle = copy.bothReadOnlySubtitle;
	} else if ( view === 'read_only' ) {
		title = copy.readOnlyTitle( connected[ connected.length - 1 ] );
		subtitle = copy.readOnlySubtitle;
	} else if ( view === 'both_connected' ) {
		title = copy.bothConnectedTitle;
		subtitle = copy.bothConnectedSubtitle;
	} else if ( view === 'stuck' && stuck ) {
		title = copy.stuckTitle( stuck );
		subtitle = copy.stuckSubtitle;
	} else if ( view === 'waiting' && waitingFor ) {
		title = copy.waitingTitle( waitingFor );
		subtitle = copy.waitingSubtitle;
	} else if ( view === 'connected' ) {
		const other = connected[ 0 ] === 'chatgpt' ? 'claude' : 'chatgpt';
		title = copy.connectedTitle( connected[ 0 ] );
		subtitle = copy.connectedSubtitle( connected[ 0 ], other );
	}
	if ( view === 'read_only' && allowFullAccessFailed ) {
		subtitle = copy.allowFullAccessFailed;
	}

	// Only the first read that succeeds counts, so a slow open-time read can't overwrite what a check found first.
	const existingRecorded = useRef( false );

	// Tools connected before the view opened show as connected from the start.
	const recordExisting = useCallback(
		( existing: AiTool[] ) => {
			if ( existingRecorded.current ) {
				return;
			}
			existingRecorded.current = true;
			setExistingKnown( true );
			if ( ! existing.length ) {
				return;
			}
			setExistingTools( existing );
			existing.forEach( tool => onConnected( tool, true ) );
		},
		[ onConnected ]
	);

	// Until the open-time read succeeds, the first check that does stands in for it.
	const recordConnections = useCallback(
		( data: McpConnections, waitedFor: AiTool | null ) => {
			onReadOnlyChange( data?.access_level ?? null );
			const connections = data?.connections ?? [];
			if ( ! existingKnown ) {
				recordExisting( existingConnections( { connections, clicked, connected } ) );
			}
			const newTools = findNewConnections( {
				connections,
				clicked,
				waitingFor: waitedFor,
				connected,
				existingKnown,
			} );
			newTools.forEach( tool => onConnected( tool ) );
			return newTools;
		},
		[ clicked, connected, existingKnown, onConnected, onReadOnlyChange, recordExisting ]
	);

	useEffect( () => {
		if ( ! detectsConnections ) {
			return;
		}
		let stopped = false;
		apiFetch< McpConnections >( {
			path: MCP_CONNECTIONS_PATH,
		} )
			.then( data => {
				if ( stopped || existingRecorded.current ) {
					return;
				}
				// Sent as the view opens, so every tool it returns was connected before then.
				const existing = existingConnections( {
					connections: data?.connections ?? [],
					clicked: [],
					connected: [],
				} );
				if ( existing.length ) {
					onReadOnlyChange( data?.access_level ?? null );
				}
				recordExisting( existing );
			} )
			.catch( () => {} );
		return () => {
			stopped = true;
		};
	}, [ detectsConnections, onReadOnlyChange, recordExisting ] );

	useEffect( () => {
		if ( ! waitingFor && ( ! waitingForOther || otherConnected ) ) {
			return;
		}
		let stopped = false;
		let inFlight = false;
		const check = () => {
			// A tab return fires both visibilitychange and focus.
			if ( pollsRemotely && inFlight ) {
				return;
			}
			inFlight = true;
			const checkedAt = Date.now();
			const checkedBackOnTab = backOnTab.current;
			const markStuck = ( connectedNow: AiTool[] ) => {
				const tool = stuckTool( {
					waitingFor,
					connected: connectedNow,
					waitStartedAt,
					now: checkedAt,
					backOnTab: checkedBackOnTab,
					timedOut: false,
				} );
				if ( tool ) {
					setStuck( tool );
				}
			};
			apiFetch< McpConnections >( {
				path: waitingForOther ? MCP_CONNECTIONS_WITH_OTHERS_PATH : MCP_CONNECTIONS_PATH,
			} )
				.then( data => {
					if ( stopped ) {
						return;
					}
					const newTools = recordConnections( data, waitingFor );
					const count = otherConnectionCount( data?.other_connections );
					if ( waitingForOther && otherToolConnected( otherBaseline, count ) ) {
						onOtherConnected();
						setWaitingForOther( false );
						setOtherBaseline( null );
					} else if ( waitingForOther ) {
						setOtherBaseline( current => otherWaitBaseline( current, count ) );
					}
					const readOnlyAccess = isReadOnlyAccess( data?.access_level );
					// Read-only access keeps the wait going until full access is allowed.
					if (
						waitingFor &&
						! readOnlyAccess &&
						( newTools.includes( waitingFor ) || connected.includes( waitingFor ) )
					) {
						setWaitingFor( null );
					}
					markStuck( [ ...connected, ...newTools ] );
				} )
				.catch( () => {
					// A failed check can't confirm a connection, so it shouldn't hold back Try again.
					if ( ! stopped ) {
						markStuck( connected );
					}
				} )
				.finally( () => {
					inFlight = false;
				} );
		};
		const onVisibilityChange = () => {
			backOnTab.current = document.visibilityState === 'visible';
			if ( backOnTab.current ) {
				check();
			}
		};
		const schedule = mcpPollSchedule( pollsRemotely );
		// Switching windows fires only focus: it counts as a return, but local checks leave the check to the timer.
		const onFocus = () => {
			backOnTab.current = true;
			if ( schedule.onFocus ) {
				check();
			}
		};
		const interval = setInterval( () => {
			if ( schedule.whileHidden || document.visibilityState === 'visible' ) {
				check();
			}
		}, schedule.intervalMs );
		// Restarts whenever this effect re-runs: a Connect or Try again click, a copy, or a change to what it reads.
		const timeout = setTimeout( () => {
			const tool = stuckTool( {
				waitingFor,
				connected,
				waitStartedAt,
				now: Date.now(),
				backOnTab: false,
				timedOut: true,
			} );
			if ( tool ) {
				setStuck( tool );
			}
			if ( waitingFor ) {
				setWaitingFor( null );
			}
			if ( waitingForOther ) {
				setOtherTimedOut( otherBaseline );
				setWaitingForOther( false );
				setOtherBaseline( null );
			}
		}, MCP_POLL_TIMEOUT_MS );
		document.addEventListener( 'visibilitychange', onVisibilityChange );
		window.addEventListener( 'focus', onFocus );
		// A wait restarted on return to the tab starts after that event, so the next interval would be the first check.
		if ( schedule.onStart ) {
			check();
		}
		return () => {
			stopped = true;
			clearInterval( interval );
			clearTimeout( timeout );
			document.removeEventListener( 'visibilitychange', onVisibilityChange );
			window.removeEventListener( 'focus', onFocus );
		};
	}, [
		waitingFor,
		waitStartedAt,
		waitingForOther,
		otherBaseline,
		otherWaitStartedAt,
		otherConnected,
		pollsRemotely,
		connected,
		onOtherConnected,
		recordConnections,
	] );

	const checkingOnReturn =
		detectsConnections &&
		checkOnReturn( {
			waitingFor,
			waitingForOther,
			otherConnected,
			readOnly,
			connected,
			stuck,
			otherTimedOut,
			pollsRemotely,
		} );

	// One check per return, for a connection made without Connect, such as from a copied link in another browser.
	useEffect( () => {
		if ( ! checkingOnReturn ) {
			return;
		}
		let stopped = false;
		let inFlight = false;
		const check = () => {
			if ( inFlight || document.visibilityState !== 'visible' ) {
				return;
			}
			inFlight = true;
			apiFetch< McpConnections >( { path: MCP_CONNECTIONS_PATH } )
				.then( data => {
					if ( ! stopped ) {
						recordConnections( data, null );
					}
				} )
				.catch( () => {} )
				.finally( () => {
					inFlight = false;
				} );
		};
		document.addEventListener( 'visibilitychange', check );
		window.addEventListener( 'focus', check );
		return () => {
			stopped = true;
			document.removeEventListener( 'visibilitychange', check );
			window.removeEventListener( 'focus', check );
		};
	}, [ checkingOnReturn, recordConnections ] );

	// The row's new description isn't a live region, so a row turning to Try again is announced here.
	const stuckAnnouncement = stuck ? copy.stuckAnnouncement( stuck ) : '';
	useEffect( () => {
		if ( stuckAnnouncement ) {
			speak( stuckAnnouncement );
		}
	}, [ stuckAnnouncement ] );

	// Like Copy prompt on /me/mcp, the label goes back after a moment.
	useEffect( () => {
		if ( ! copiedAt ) {
			return;
		}
		const timeout = setTimeout( () => setCopiedAt( 0 ), COPIED_RESET_MS );
		return () => clearTimeout( timeout );
	}, [ copiedAt ] );

	// Allowing full access from the wizard ends a read-only wait without waiting for the next check.
	useEffect( () => {
		if ( ! readOnly && waitingFor && connected.includes( waitingFor ) ) {
			setWaitingFor( null );
		}
	}, [ readOnly, waitingFor, connected ] );

	useEffect( () => {
		const tool = waitingFor
			? null
			: rewaitOnReturn( { readOnly, connected, stuck, pollsRemotely } );
		if ( ! tool ) {
			return;
		}
		const rewait = () => setWaitingFor( tool );
		const onVisibilityChange = () => {
			if ( document.visibilityState === 'visible' ) {
				rewait();
			}
		};
		document.addEventListener( 'visibilitychange', onVisibilityChange );
		if ( pollsRemotely ) {
			window.addEventListener( 'focus', rewait );
		}
		return () => {
			document.removeEventListener( 'visibilitychange', onVisibilityChange );
			window.removeEventListener( 'focus', rewait );
		};
	}, [ readOnly, waitingFor, connected, stuck, pollsRemotely ] );

	useEffect( () => {
		const baseline = waitingForOther
			? null
			: rewaitOtherOnReturn( { timedOut: otherTimedOut, otherConnected, pollsRemotely } );
		if ( baseline === null ) {
			return;
		}
		const rewait = () => {
			setOtherBaseline( baseline );
			setWaitingForOther( true );
		};
		const onVisibilityChange = () => {
			if ( document.visibilityState === 'visible' ) {
				rewait();
			}
		};
		document.addEventListener( 'visibilitychange', onVisibilityChange );
		window.addEventListener( 'focus', rewait );
		return () => {
			document.removeEventListener( 'visibilitychange', onVisibilityChange );
			window.removeEventListener( 'focus', rewait );
		};
	}, [ waitingForOther, otherTimedOut, otherConnected, pollsRemotely ] );

	// The level is account-wide, so read-only access shown for ChatGPT or Claude applies to the other tool too.
	let otherDescription: string = copy.otherToolDescription;
	let otherStatus = '';
	if ( otherConnected ) {
		otherDescription = readOnly ? copy.readOnlyDescription : copy.connectedToAccount;
		otherStatus = readOnly ? copy.readOnly : copy.connected;
	}

	// Waits even when the count can't be read yet: the first count read becomes the baseline. A later copy keeps the
	// lower count, so a tool connected after the first copy still counts.
	const startOtherWait = () => {
		setWaitingForOther( true );
		setOtherTimedOut( null );
		setOtherWaitStartedAt( Date.now() );
		apiFetch< McpConnections >( { path: MCP_CONNECTIONS_WITH_OTHERS_PATH } )
			.then( data => {
				const count = otherConnectionCount( data?.other_connections );
				if ( count !== null ) {
					setOtherBaseline( current => otherWaitBaseline( current, count ) );
				}
			} )
			.catch( () => {} );
	};

	return (
		<Stack direction="column" gap="lg">
			<Stack direction="column" gap="xs">
				<Dialog.Title ref={ titleRef } tabIndex={ -1 } className="ai-launchpad-wizard__title">
					{ title }
				</Dialog.Title>
				<Text render={ <p /> } className="ai-launchpad-wizard__step-subtitle">
					{ subtitle }
				</Text>
			</Stack>
			<Stack direction="column" gap="md">
				{ tools.map( item => {
					const titleId = `${ id }-${ item.tool }-title`;
					const descriptionId = `${ id }-${ item.tool }-description`;
					const rowStatus = aiToolRowStatus( item.tool, connected, waitingFor, readOnly, stuck );
					let description: string = copy.opensInNewTab;
					if ( rowStatus === 'read_only' ) {
						description = copy.readOnlyDescription;
					} else if ( rowStatus === 'connected' ) {
						description = copy.connectedToAccount;
					} else if ( rowStatus === 'stuck' ) {
						description = copy.notConnectedYet;
					} else if ( clicked.includes( item.tool ) ) {
						description = copy.openedInNewTab;
					}
					const status =
						rowStatus && rowStatus !== 'stuck'
							? { connected: copy.connected, read_only: copy.readOnly, waiting: copy.waiting }[
									rowStatus
								]
							: '';
					return (
						<div
							key={ item.tool }
							className="ai-launchpad-wizard__card ai-launchpad-wizard__ai-tool-row"
						>
							<Icon icon={ item.icon } size={ 28 } />
							<Stack
								direction="column"
								gap="xs"
								render={ <span /> }
								className="ai-launchpad-wizard__card-text"
							>
								<Text variant="heading-md" id={ titleId }>
									{ copy.toolName( item.tool ) }
								</Text>
								<Text
									variant="body-sm"
									id={ descriptionId }
									className="ai-launchpad-wizard__card-description"
								>
									{ description }
								</Text>
							</Stack>
							<span className="ai-launchpad-wizard__ai-tool-action">
								{ /* Hover-only, per the design: the tooltip is not announced and does not show on touch. */ }
								<Tooltip.Root disabled={ ! status || ! existingTools.includes( item.tool ) }>
									<Tooltip.Trigger
										render={
											<Text
												variant="body-sm"
												role="status"
												className={
													'ai-launchpad-wizard__ai-tool-status' +
													( rowStatus === 'connected' ? ' is-connected' : '' )
												}
											>
												{ status }
											</Text>
										}
									/>
									<Tooltip.Popup
										portal={ <Tooltip.Portal className="ai-launchpad-wizard__portal" /> }
										positioner={ <Tooltip.Positioner side="top" align="end" /> }
										className="ai-launchpad-wizard__tooltip"
									>
										{ copy.alreadyConnectedTooltip }
									</Tooltip.Popup>
								</Tooltip.Root>
								{ ! status && (
									<ButtonLink
										variant="outline"
										href={ AI_TOOL_URLS[ item.tool ] }
										target="_blank"
										rel="noopener noreferrer"
										aria-describedby={ `${ titleId } ${ descriptionId }` }
										onClick={ () => {
											trackWizardMcpLinkClicked( item.tool, {
												goals_variation: variation,
												try_again: rowStatus === 'stuck' ? 'true' : 'false',
											} );
											setClicked( current =>
												current.includes( item.tool ) ? current : [ ...current, item.tool ]
											);
											if ( detectsConnections ) {
												trackWizardMcpWaitingViewed( {
													goals_variation: variation,
													integration: item.tool,
												} );
												setWaitingFor( item.tool );
												setWaitStartedAt( Date.now() );
												backOnTab.current = false;
												// A new wait replaces a stuck one, so a return can't bring the old one back.
												setStuck( null );
											}
										} }
									>
										{ rowStatus === 'stuck' ? copy.tryAgain : copy.connect }
									</ButtonLink>
								) }
							</span>
						</div>
					);
				} ) }
				<div className="ai-launchpad-wizard__card ai-launchpad-wizard__ai-tool-row">
					<Icon icon={ comment } size={ 28 } />
					<Stack
						direction="column"
						gap="xs"
						render={ <span /> }
						className="ai-launchpad-wizard__card-text"
					>
						<Text variant="heading-md" id={ `${ id }-other-title` }>
							{ copy.otherToolTitle }
						</Text>
						<Text
							variant="body-sm"
							id={ `${ id }-other-description` }
							className="ai-launchpad-wizard__card-description"
						>
							{ otherDescription }
						</Text>
					</Stack>
					<span className="ai-launchpad-wizard__ai-tool-action">
						<Text
							variant="body-sm"
							role="status"
							className={
								'ai-launchpad-wizard__ai-tool-status' +
								( otherConnected && ! readOnly ? ' is-connected' : '' )
							}
						>
							{ otherStatus }
						</Text>
						{ ! otherConnected && (
							<Button
								variant="outline"
								aria-describedby={ `${ id }-other-title ${ id }-other-description` }
								onClick={ () => {
									navigator.clipboard
										?.writeText( CONNECT_YOURSELF_PROMPT )
										.then( () => {
											trackWizardMcpPromptCopied( { goals_variation: variation } );
											setCopiedAt( Date.now() );
											speak( copy.copied );
											onPromptCopied();
											if ( detectsConnections ) {
												startOtherWait();
											}
										} )
										.catch( () => {} );
								} }
							>
								{ copiedAt ? copy.copied : copy.copyPrompt }
								<Icon icon={ copyIcon } />
							</Button>
						) }
					</span>
				</div>
			</Stack>
		</Stack>
	);
}
