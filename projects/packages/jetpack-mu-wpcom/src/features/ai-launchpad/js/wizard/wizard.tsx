import { speak } from '@wordpress/a11y';
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, ButtonLink, Dialog, Stack } from '@wordpress/ui';
import { tailor } from '../lib/tailor.ts';
import {
	setTracksContext,
	trackViewed,
	trackWizardBackClicked,
	trackWizardBackToSetupChooser,
	trackWizardGoalClicked,
	trackWizardMcpAllowFullAccessClicked,
	trackWizardMcpConnectedViewed,
	trackWizardMcpGoToDashboardClicked,
	trackWizardMcpOpenToolClicked,
	trackWizardMcpReadOnlyViewed,
	trackWizardMcpScreenViewed,
	trackWizardSetupChoiceSelected,
	trackWizardSiteDetailsChanged,
	trackWizardStepCompleted,
	trackWizardStepSkipped,
} from '../lib/tracks.ts';
import { bringYourAiToolCopy } from './ai-tool-copy.ts';
import AiToolStep from './ai-tool-step.tsx';
import DetailsStep from './details-step.tsx';
import GoalsStep from './goals-step.tsx';
import {
	AI_TOOL_CHAT_URLS,
	buildWizardPayload,
	canContinue,
	connectedFooterLead,
	dashboardIntegration,
	firstScreen,
	footerExit,
	footerShowsDashboard,
	trackedVariation,
	GOAL_SLUGS,
	goalsVariation,
	isLastStep,
	isReadOnlyAccess,
	MCP_SETTINGS_URL,
	progressFraction,
	viewedStep,
	type AiTool,
	type WizardState,
	type WizardStep,
} from './lib.ts';
import SetupChoiceStep, { type SetupChoice } from './setup-choice-step.tsx';
import type { GoalSlug, SiteCopy, TailorResult, WizardInput } from '../lib/types.ts';

import './style.scss';

interface Props {
	// Existing site title. Pre-fills the Name input so users don't retype it.
	initialSiteName?: string;
	// Existing site tagline (blogdescription). Pre-fills the Brief description.
	initialIntent?: string;
	// The site's site_intent. Preselects the goal when it is a goal slug.
	initialGoal?: string;
	// The site language, forwarded to the wizard payload and the AI call, which writes the drafts in it.
	locale?: string;
	// The account language, which the AI writes the task subtitles in.
	uiLocale?: string;
	// The site-language copy the fallback drafts are written from.
	copy: SiteCopy;
	// Whether the site was built with AI, which changes the fallback list.
	aiBuilt?: boolean;
	// The goals step's ExPlat variation from the server; anything else renders control.
	goalsVariation?: string | null;
	// Whether the AI tool view can detect a new connection; without it, Connect only opens the tool.
	mcpDetection?: boolean;
	// Whether each connection check asks WordPress.com over the network.
	mcpRemote?: boolean;
	// Whether "Allow full access" can allow it in place; without it, the button opens the MCP settings.
	mcpAllowFull?: boolean;
	// Whether to open on the AI tool view, skipping the setup choice; Back then leaves for aiToolBackUrl.
	startOnAiTool?: boolean;
	// Where Back leaves Site Setup for from the AI tool view it opened on; without it, Go to my dashboard shows instead.
	aiToolBackUrl?: string;
	// Fired once Finish completes, with the persisted input and the in-flight
	// tailor promise, so the host can swap to the tailored list.
	onComplete?: ( input: WizardInput, tailoring: Promise< TailorResult > ) => void;
}

/**
 * The two-step AI Launchpad onboarding wizard: pick a goal, then describe the
 * site. Persists the input via PUT /wizard on Finish.
 *
 * @param props                 - Component props.
 * @param props.initialSiteName - Existing site title used to pre-fill Name.
 * @param props.initialIntent   - Existing site tagline used to pre-fill the description.
 * @param props.initialGoal     - The site's site_intent, preselecting the goal when it is a goal slug.
 * @param props.locale          - Site language forwarded to the payload.
 * @param props.uiLocale        - Account language the task subtitles are written in.
 * @param props.copy            - Site-language copy for the fallback drafts.
 * @param props.aiBuilt         - Whether the site was built with AI, which changes the fallback list.
 * @param props.goalsVariation  - The goals step's ExPlat variation from the server.
 * @param props.mcpDetection    - Whether the AI tool view can detect a new connection.
 * @param props.mcpRemote       - Whether each connection check asks WordPress.com over the network.
 * @param props.mcpAllowFull    - Whether "Allow full access" can allow it in place.
 * @param props.startOnAiTool   - Whether to open on the AI tool view.
 * @param props.aiToolBackUrl   - Where Back leaves Site Setup for from the AI tool view it opened on.
 * @param props.onComplete      - Called with the input and tailor promise on Finish.
 * @return The wizard element.
 */
export function Wizard( {
	initialSiteName = '',
	initialIntent = '',
	initialGoal,
	locale = 'en',
	uiLocale = locale,
	copy,
	aiBuilt = false,
	goalsVariation: assignedVariation = null,
	mcpDetection = false,
	mcpRemote = false,
	mcpAllowFull = false,
	startOnAiTool = false,
	aiToolBackUrl,
	onComplete,
}: Props ) {
	const [ step, setStep ] = useState< WizardStep >( 0 );
	const [ goal, setGoal ] = useState< GoalSlug | null >(
		() => GOAL_SLUGS.find( slug => slug === initialGoal ) ?? null
	);
	const variation = goalsVariation( assignedVariation );
	const first = firstScreen( variation, startOnAiTool );
	const reportedVariation = trackedVariation( variation, startOnAiTool );
	const [ siteName, setSiteName ] = useState< string >( initialSiteName );
	const [ intent, setIntent ] = useState< string >( initialIntent );
	const [ skipping, setSkipping ] = useState( false );
	// Whether the "Which AI do you use?" view replaces the goals step. It is not a numbered step.
	const [ showAiTool, setShowAiTool ] = useState( first === 'ai_tool' );
	const goalsTitleRef = useRef< HTMLHeadingElement >( null );
	const aiToolTitleRef = useRef< HTMLHeadingElement >( null );
	// The AI tools connected from the AI tool view, in the order they connected.
	const [ connectedTools, setConnectedTools ] = useState< AiTool[] >( [] );
	// Whether the account's MCP access was read only at the AI tool view's last check. It applies to every tool.
	const [ readOnlyAccess, setReadOnlyAccess ] = useState( false );
	// The account's MCP access level at the last check: `full`, `read_only`, or null for a fresh account or one tuned per tool.
	const [ accessLevel, setAccessLevel ] = useState< string | null >( null );
	// Once full access is allowed here, a check already in flight can still report read only, so it is ignored.
	const fullAccessAllowed = useRef( false );
	const [ allowingFullAccess, setAllowingFullAccess ] = useState( false );
	// After a failed attempt, "Allow full access" opens the MCP settings instead.
	const [ allowFullAccessFailed, setAllowFullAccessFailed ] = useState( false );
	const [ promptCopied, setPromptCopied ] = useState( false );
	const [ otherConnected, setOtherConnected ] = useState( false );
	const readOnly = readOnlyAccess && connectedTools.length > 0;
	const footerLead = connectedFooterLead( connectedTools, otherConnected );
	// The treatment opens on "Guide me" or "Build with AI" before the goals, unless the URL opened the AI tool view.
	const [ choosing, setChoosing ] = useState( first === 'setup_choice' );
	const [ setupChoice, setSetupChoice ] = useState< SetupChoice | null >( null );
	const choiceTitleRef = useRef< HTMLHeadingElement >( null );

	const state: WizardState = { goal, siteName, intent, locale, uiLocale };
	const aiCopy = bringYourAiToolCopy();
	// The analytics name of the current step, shared by every event that reports one.
	const stepName = 0 === step ? 'goal' : 'site_details';

	const viewed = viewedStep( step, choosing, showAiTool, startOnAiTool );

	// One viewed event per screen shown, re-firing when Back re-shows the setup choice or goal step.
	useEffect( () => {
		if ( viewed ) {
			trackViewed( { step: viewed } );
		}
	}, [ viewed ] );

	// Back unmounts its own button, so move focus to the goals title instead of losing it to the page.
	useEffect( () => {
		if ( choosing ) {
			choiceTitleRef.current?.focus();
		} else if ( showAiTool ) {
			aiToolTitleRef.current?.focus();
		} else if ( step === 0 ) {
			goalsTitleRef.current?.focus();
		}
	}, [ step, showAiTool, choosing ] );

	useEffect( () => {
		if ( showAiTool ) {
			trackWizardMcpScreenViewed( { goals_variation: reportedVariation } );
		}
	}, [ showAiTool, reportedVariation ] );

	// The tools recorded as connected before the AI tool view opened.
	const alreadyConnected = useRef< AiTool[] >( [] );
	const handleConnected = useCallback( ( tool: AiTool, already = false ) => {
		setConnectedTools( current => {
			if ( current.includes( tool ) ) {
				return current;
			}
			if ( already ) {
				alreadyConnected.current.push( tool );
			}
			return [ ...current, tool ];
		} );
	}, [] );

	// Connected is recorded once per tool, another AI tool included, when it can build: on connecting, or once full
	// access is allowed.
	const connectedTracked = useRef< AiTool[] >( [] );
	const otherConnectedTracked = useRef( false );
	useEffect( () => {
		if ( readOnly ) {
			return;
		}
		connectedTools
			.filter( tool => ! connectedTracked.current.includes( tool ) )
			.forEach( tool => {
				connectedTracked.current.push( tool );
				trackWizardMcpConnectedViewed( {
					goals_variation: reportedVariation,
					integration: tool,
					already_connected: alreadyConnected.current.includes( tool ),
				} );
			} );
		if ( otherConnected && ! otherConnectedTracked.current ) {
			otherConnectedTracked.current = true;
			trackWizardMcpConnectedViewed( {
				goals_variation: reportedVariation,
				integration: 'other',
				already_connected: false,
			} );
		}
	}, [ readOnly, connectedTools, otherConnected, reportedVariation ] );

	const handleOtherConnected = useCallback( () => setOtherConnected( true ), [] );

	// A connection removes the focused Connect or Copy prompt and swaps the footer, so focus would fall to the dialog.
	useEffect( () => {
		const doc = aiToolTitleRef.current?.ownerDocument;
		const win = doc?.defaultView;
		if ( ! showAiTool || footerLead === null || ! doc || ! win ) {
			return;
		}
		// A frame later, so it runs after Base UI moves focus back to the dialog.
		const frame = win.requestAnimationFrame( () => {
			const active = doc.activeElement;
			if ( active && active !== doc.body && ! active.matches( '[role="dialog"]' ) ) {
				return;
			}
			const actions = doc.querySelectorAll< HTMLElement >(
				'.ai-launchpad-wizard__connected-footer a[href], .ai-launchpad-wizard__connected-footer button'
			);
			actions[ actions.length - 1 ]?.focus();
		} );
		return () => win.cancelAnimationFrame( frame );
	}, [ showAiTool, footerLead, connectedTools, otherConnected ] );

	useEffect( () => {
		if ( readOnly ) {
			trackWizardMcpReadOnlyViewed( {
				goals_variation: reportedVariation,
				integration: connectedTools[ connectedTools.length - 1 ],
			} );
		}
	}, [ readOnly, connectedTools, reportedVariation ] );

	const handleReadOnlyChange = useCallback( ( level: string | null ) => {
		setAccessLevel( level );
		setReadOnlyAccess( isReadOnlyAccess( level ) && ! fullAccessAllowed.current );
	}, [] );

	// Only a read-only account is switched in place; POST /mcp-access refuses any other level.
	const allowsFullAccessInPlace =
		mcpAllowFull && ! allowFullAccessFailed && accessLevel === 'read_only';

	const handleAllowFullAccess = async () => {
		const integration = connectedTools[ connectedTools.length - 1 ];
		setAllowingFullAccess( true );
		try {
			await apiFetch( {
				path: '/wpcom/v2/ai-launchpad/mcp-access',
				method: 'POST',
			} );
			fullAccessAllowed.current = true;
			trackWizardMcpAllowFullAccessClicked( {
				goals_variation: reportedVariation,
				integration,
				result: 'success',
			} );
			setReadOnlyAccess( false );
		} catch {
			trackWizardMcpAllowFullAccessClicked( {
				goals_variation: reportedVariation,
				integration,
				result: 'error',
			} );
			setAllowFullAccessFailed( true );
			speak( aiCopy.allowFullAccessFailed );
		} finally {
			setAllowingFullAccess( false );
		}
	};

	const handleGoToDashboard = () => {
		trackWizardMcpGoToDashboardClicked( {
			goals_variation: reportedVariation,
			// Back resets promptCopied, but another AI tool that connected stays connected.
			integration: dashboardIntegration( connectedTools, promptCopied || otherConnected ),
		} );
		window.location.assign( 'index.php' );
	};

	const handleNext = () => {
		if ( choosing ) {
			if ( setupChoice ) {
				trackWizardSetupChoiceSelected( { choice: setupChoice, goals_variation: variation } );
			}
			if ( setupChoice === 'ai' ) {
				setShowAiTool( true );
			}
			setChoosing( false );
			return;
		}
		if ( ! isLastStep( step ) ) {
			trackWizardStepCompleted( { step: stepName } );
			// The goal is confirmed from here on; earlier funnel events carry null.
			if ( goal ) {
				setTracksContext( { goal } );
			}
			setStep( ( step + 1 ) as WizardStep );
			return;
		}
		if ( ! goal ) {
			return;
		}
		const payload = buildWizardPayload( goal, state );
		// Persist in the background, best-effort so a failed save isn't an unhandled rejection.
		// Once it lands, reflect the new title in the server-rendered admin bar in place —
		// a reload instead would re-show the wizard (the tailored output isn't persisted yet).
		// Mirrors the server's guard: an empty/whitespace Name never writes blogname.
		apiFetch( {
			path: '/wpcom/v2/ai-launchpad/wizard',
			method: 'PUT',
			data: payload,
		} )
			.then( () => {
				// Core prints the name last, after the icons; replacing the whole link would drop them.
				const nameNode = document.querySelector( '#wp-admin-bar-site-name > a' )?.lastChild;
				const savedName = payload.site_name.trim();
				if ( nameNode?.nodeType === Node.TEXT_NODE && savedName ) {
					nameNode.textContent = savedName;
				}
			} )
			.catch( () => {} );

		const tailoring = tailor( payload, copy, aiBuilt );
		trackWizardStepCompleted( { step: stepName } );
		// One event per field the user actually modified, vs the pre-filled values.
		if ( siteName.trim() !== initialSiteName.trim() ) {
			trackWizardSiteDetailsChanged( { field: 'title' } );
		}
		if ( intent.trim() !== initialIntent.trim() ) {
			trackWizardSiteDetailsChanged( { field: 'description' } );
		}
		// wizard_completed fires when the tailored list first lands (with the
		// inferred context populated), not here — see TailoredList.
		onComplete?.( payload, tailoring );
	};

	const handleBack = () => {
		if ( showAiTool || step === 0 ) {
			if ( showAiTool ) {
				trackWizardBackClicked( { step: 'ai_tool' } );
			}
			setShowAiTool( false );
			setPromptCopied( false );
			setChoosing( true );
			return;
		}
		if ( step > 0 ) {
			trackWizardBackClicked( { step: 'site_details' } );
			setStep( ( step - 1 ) as WizardStep );
		}
	};

	// Skipping opts out of the AI Launchpad entirely: dismiss it server-side (which leaves the
	// site with no setup guidance) and leave for the wp-admin dashboard.
	const handleSkip = async () => {
		setSkipping( true );
		trackWizardStepSkipped( { step: stepName } );
		try {
			await apiFetch( { path: '/wpcom/v2/ai-launchpad', method: 'DELETE' } );
		} catch {
			// Still navigate away: a failed dismiss write must not trap the user in the wizard.
		}
		// Relative to the wizard's own admin.php?page=site-setup-wp-admin URL, so this resolves to the dashboard.
		window.location.href = 'index.php';
	};

	const exit = footerExit( {
		variation,
		choosing,
		showAiTool,
		startOnAiTool,
		hasBackUrl: !! aiToolBackUrl,
	} );
	// Used by both footers, so Back stays once an AI tool connects.
	const back =
		exit === 'back' &&
		( startOnAiTool && aiToolBackUrl ? (
			<ButtonLink
				variant="minimal"
				href={ aiToolBackUrl }
				onClick={ trackWizardBackToSetupChooser }
			>
				{ __( 'Back', 'jetpack-mu-wpcom' ) }
			</ButtonLink>
		) : (
			<Button variant="minimal" onClick={ handleBack }>
				{ __( 'Back', 'jetpack-mu-wpcom' ) }
			</Button>
		) );

	return (
		// The wizard cannot be dismissed: Escape and backdrop clicks are ignored.
		<Dialog.Root open onOpenChange={ () => undefined } disablePointerDismissal>
			<Dialog.Popup
				size="medium"
				className="ai-launchpad-wizard"
				initialFocus={
					{ setup_choice: choiceTitleRef, ai_tool: aiToolTitleRef, goal: goalsTitleRef }[ first ]
				}
				portal={ <Dialog.Portal className="ai-launchpad-wizard__portal" /> }
			>
				<Dialog.Content>
					<div className="ai-launchpad-wizard__progress" aria-hidden="true">
						<div
							className="ai-launchpad-wizard__progress-bar"
							style={ {
								width: `${ progressFraction( step, showAiTool, footerLead !== null ) * 100 }%`,
							} }
						/>
					</div>

					{ choosing && (
						<SetupChoiceStep
							titleRef={ choiceTitleRef }
							value={ setupChoice }
							onChange={ setSetupChoice }
						/>
					) }
					{ showAiTool && (
						<AiToolStep
							titleRef={ aiToolTitleRef }
							variation={ reportedVariation }
							detectsConnections={ mcpDetection }
							pollsRemotely={ mcpRemote }
							connected={ connectedTools }
							onConnected={ handleConnected }
							readOnly={ readOnly }
							onReadOnlyChange={ handleReadOnlyChange }
							allowFullAccessFailed={ allowFullAccessFailed }
							onPromptCopied={ () => setPromptCopied( true ) }
							otherConnected={ otherConnected }
							onOtherConnected={ handleOtherConnected }
						/>
					) }
					{ step === 0 && ! showAiTool && ! choosing && (
						<GoalsStep
							titleRef={ goalsTitleRef }
							value={ goal }
							onChange={ nextGoal => {
								trackWizardGoalClicked( {
									goal_clicked: nextGoal,
									goals_variation: assignedVariation,
								} );
								setGoal( nextGoal );
							} }
						/>
					) }
					{ step === 1 && (
						<DetailsStep
							goal={ goal }
							siteName={ siteName }
							intent={ intent }
							onSiteNameChange={ setSiteName }
							onIntentChange={ setIntent }
						/>
					) }
				</Dialog.Content>
				{ showAiTool && footerLead !== null ? (
					// With read-only access, allowing full access leads; with one AI connected, opening it does;
					// otherwise the dashboard does.
					<Stack
						render={ <Dialog.Footer /> }
						className="ai-launchpad-wizard__connected-footer"
						align="center"
						justify={ exit === 'back' ? 'space-between' : 'flex-end' }
						gap="md"
						wrap="wrap"
					>
						{ back }
						<Stack gap="sm">
							{ readOnly || footerLead !== 'dashboard' ? (
								<>
									<Button variant="outline" onClick={ handleGoToDashboard }>
										{ aiCopy.goToDashboard }
									</Button>
									{ readOnly && allowsFullAccessInPlace ? (
										<Button
											variant="solid"
											onClick={ handleAllowFullAccess }
											loading={ allowingFullAccess }
											loadingAnnouncement={ aiCopy.allowingFullAccess }
											disabled={ allowingFullAccess }
										>
											{ aiCopy.allowFullAccess }
										</Button>
									) : (
										<ButtonLink
											variant="solid"
											href={
												readOnly ? MCP_SETTINGS_URL : AI_TOOL_CHAT_URLS[ connectedTools[ 0 ] ]
											}
											target="_blank"
											rel="noopener noreferrer"
											onClick={
												readOnly
													? () =>
															trackWizardMcpAllowFullAccessClicked( {
																goals_variation: reportedVariation,
																integration: connectedTools[ connectedTools.length - 1 ],
																result: 'settings_link',
															} )
													: () =>
															trackWizardMcpOpenToolClicked( {
																goals_variation: reportedVariation,
																integration: connectedTools[ 0 ],
															} )
											}
										>
											{ readOnly ? aiCopy.allowFullAccess : aiCopy.openTool( connectedTools[ 0 ] ) }
										</ButtonLink>
									) }
								</>
							) : (
								<Button variant="solid" onClick={ handleGoToDashboard }>
									{ aiCopy.goToDashboard }
								</Button>
							) }
						</Stack>
					</Stack>
				) : (
					<Stack
						render={ <Dialog.Footer /> }
						align="center"
						justify={ exit ? 'space-between' : 'flex-end' }
						gap="md"
					>
						{ back }
						{ exit === 'skip' && (
							<Button variant="minimal" onClick={ handleSkip } disabled={ skipping }>
								{ __( 'Skip', 'jetpack-mu-wpcom' ) }
							</Button>
						) }
						<Stack gap="sm">
							{ step > 0 && exit !== 'back' && (
								<Button variant="outline" onClick={ handleBack } disabled={ skipping }>
									{ __( 'Back', 'jetpack-mu-wpcom' ) }
								</Button>
							) }
							{ showAiTool && footerShowsDashboard( promptCopied, exit ) && (
								<Button variant="solid" onClick={ handleGoToDashboard }>
									{ aiCopy.goToDashboard }
								</Button>
							) }
							{ ! showAiTool && (
								<Button
									variant="solid"
									onClick={ handleNext }
									disabled={
										skipping || ( choosing ? ! setupChoice : ! canContinue( step, state ) )
									}
								>
									{ isLastStep( step )
										? __( 'Finish', 'jetpack-mu-wpcom' )
										: __( 'Continue', 'jetpack-mu-wpcom' ) }
								</Button>
							) }
						</Stack>
					</Stack>
				) }
			</Dialog.Popup>
		</Dialog.Root>
	);
}
