import type { GoalSlug, TailoredInferred, TailorSource, TrackEventProps } from './types.ts';

/** The Tracks bootstrap the Site Setup page sets before this module runs. */
interface TracksBootstrap {
	// The AI standard props, resolved server-side. See wpcom_ai_launchpad_standard_props().
	props: TrackEventProps;
	// The Tracks identity to push as identifyUser, on Atomic only — null on Simple, where
	// wpcom's stats.php has already pushed it.
	identity: { userid: number; username: string } | null;
}

declare global {
	interface Window {
		// Widened past [ 'recordEvent', … ]: the queue also carries identifyUser pushes.
		_tkq: unknown[][];
		wpcomAiLaunchpadTracks?: TracksBootstrap;
	}
}

/** The screens the Site Setup page can open on. */
export type ViewedStep = 'setup_choice' | 'ai_tool' | 'goal' | 'site_details' | 'launchpad';

/** How far a tailoring run had got: waiting on the AI call, or saving the result. */
export type TailoringStage = 'ai' | 'saving';

/** The wizard steps that can be completed or skipped. */
export type WizardStepName = 'goal' | 'site_details';

/**
 * Context merged into every event, so each one can be analyzed against the
 * site's goal, inferred details, and rendered list without joins. Keys are null
 * until the corresponding data exists (e.g. the tailoring keys are null during
 * the wizard funnel — tailoring hasn't run yet).
 */
export interface TracksContext {
	goal: string | null;
	niche: string | null;
	theme_category: string | null;
	vibe: string | null;
	audience: string | null;
	// JSON-stringified array of rendered task ids, in render order.
	rendered_list: string | null;
	// The goal the AI infers from the site name and description alone.
	inferred_goal: string | null;
	// Whether the rendered list came from the AI or the deterministic fallback, the same value
	// under the standard's name, and the id of the tailoring run that produced it. Null until a
	// tailor completes in this page load, so the server-resolved values in the bootstrap global
	// show through for a returning user.
	source: string | null;
	outcome: string | null;
	ai_session_id: string | null;
	// `ai-tool` when the URL asked Site Setup to open on the AI tool view, also when the page could not.
	start: string | null;
}

const EMPTY_CONTEXT: TracksContext = {
	goal: null,
	niche: null,
	theme_category: null,
	vibe: null,
	audience: null,
	rendered_list: null,
	inferred_goal: null,
	source: null,
	outcome: null,
	ai_session_id: null,
	start: null,
};

let context: TracksContext = { ...EMPTY_CONTEXT };

// wizard_completed means "landed on the tasklist for the FIRST time", so it can
// only ever fire once per page load — latched here so a re-render/remount of the
// firing component can never double-count the funnel's terminal step.
let wizardCompletedRecorded = false;

// identifyUser only has to be pushed once per page load, and only where nothing else does it.
let userIdentified = false;

/**
 * Merges values into the shared event context. Call as data becomes available
 * (initial read, goal confirmation, tailored output, rendered list).
 *
 * @param partial - The context keys to set.
 */
export function setTracksContext( partial: Partial< TracksContext > ): void {
	context = { ...context, ...partial };
}

/** Resets the shared context and the wizard-completed latch. For tests. */
export function resetTracksContext(): void {
	context = { ...EMPTY_CONTEXT };
	wizardCompletedRecorded = false;
	userIdentified = false;
}

/**
 * Derives context values from the AI output's inferred blob, coalescing missing
 * fields to null so stale values never survive a re-tailor.
 *
 * @param inferred - The inferred blob from the persisted AI output, if any.
 * @return The context slice to merge.
 */
export function contextFromInferred(
	inferred: TailoredInferred | null | undefined
): Partial< TracksContext > {
	return {
		goal: inferred?.goal ?? null,
		niche: inferred?.niche ?? null,
		theme_category: inferred?.theme_category ?? null,
		vibe: inferred?.vibe ?? null,
		audience: inferred?.audience ?? null,
		inferred_goal: inferred?.inferred_goal ?? null,
	};
}

/**
 * Derives the rendered-list context value from the rendered task ids.
 *
 * @param ids - The rendered task ids, in render order.
 * @return The context slice to merge.
 */
export function contextFromTaskIds( ids: string[] ): Partial< TracksContext > {
	return { rendered_list: JSON.stringify( ids ) };
}

/**
 * Derives the tailoring-scoped context from a completed tailor call, so every event fired
 * afterwards is attributable to that run and to whether the AI or the fallback produced it.
 *
 * `outcome` is redundant with `source` by construction. The AI property standard requires it
 * and cross-product dashboards group by it, so it is derived rather than carried separately.
 *
 * @param source      - Whether the output came from the AI or the deterministic fallback.
 * @param aiSessionId - The id minted for this tailoring run.
 * @return The context slice to merge.
 */
export function contextFromTailorResult(
	source: TailorSource,
	aiSessionId: string
): Partial< TracksContext > {
	return {
		source,
		outcome: 'ai' === source ? 'success' : 'error',
		// '' means crypto.randomUUID was unavailable, so no id was minted. Null rather than the
		// empty string: null is what record()'s filter drops, letting the bootstrap's
		// server-resolved value show through. The server never persisted the empty id either, so
		// both recorders then report 'none' rather than disagreeing.
		ai_session_id: '' !== aiSessionId ? aiSessionId : null,
	};
}

/**
 * Records a Tracks event with the standard props and the shared context merged in, so call
 * sites can't forget either. Null-valued context props are omitted: the Tracks pipeline would
 * otherwise record them as literal "null" strings. The standard props merge outside that
 * filter, and first, so `is_test: 'false'` survives and a call site still wins over both.
 *
 * @param eventName - The Tracks event name, already feature-prefixed.
 * @param props     - Event properties. No PII: task IDs are fine, free text is not.
 */
function record( eventName: string, props: TrackEventProps = {} ): void {
	const merged = Object.fromEntries(
		Object.entries( { ...context, ...props } ).filter( ( [ , value ] ) => value !== null )
	);
	window._tkq = window._tkq || [];
	identifyUser();
	window._tkq.push( [
		'recordEvent',
		eventName,
		{ ...( window.wpcomAiLaunchpadTracks?.props ?? {} ), ...merged },
	] );
}

/**
 * Pushes the Tracks identity once per page load, before the first event.
 *
 * Only Atomic supplies one: on Simple wpcom's stats.php has already identified the user for
 * every admin page load, and pushing a second time would be redundant.
 */
function identifyUser(): void {
	if ( userIdentified ) {
		return;
	}
	userIdentified = true;

	const identity = window.wpcomAiLaunchpadTracks?.identity;
	if ( identity ) {
		window._tkq.push( [ 'identifyUser', identity.userid, identity.username ] );
	}
}

/**
 * Records the page-view event, once per Site Setup page load.
 *
 * @param props      - The event properties.
 * @param props.step - The screen the page opened on.
 */
export function trackViewed( props: { step: ViewedStep } ): void {
	record( 'jetpack_ai_launchpad_viewed', props );
}

/**
 * Records a goal-card click (fires on every click, including reselection).
 *
 * @param props                 - The event properties.
 * @param props.goal_clicked    - The goal card the user clicked.
 * @param props.goals_variation - The goals step's experiment variation, or null when not assigned.
 */
export function trackWizardGoalClicked( props: {
	goal_clicked: GoalSlug;
	goals_variation?: string | null;
} ): void {
	record( 'jetpack_ai_launchpad_wizard_goal_clicked', props );
}

/**
 * Records Continue on the "How would you like to get set up?" choice.
 *
 * @param props                 - The event properties.
 * @param props.choice          - `guide` for Guide me, `ai` for Build with AI.
 * @param props.goals_variation - The goals step's experiment variation.
 */
export function trackWizardSetupChoiceSelected( props: {
	choice: 'guide' | 'ai';
	goals_variation: string;
} ): void {
	record( 'jetpack_ai_launchpad_wizard_setup_choice_selected', props );
}

/**
 * Records a click on an AI tool's Connect or Try again link in the "Which AI do you use?" view.
 *
 * @param tool                  - The agent whose link was clicked.
 * @param props                 - The event properties.
 * @param props.goals_variation - The goals step's experiment variation.
 * @param props.try_again       - Whether the link was Try again, on a tool still not connected.
 */
export function trackWizardMcpLinkClicked(
	tool: 'chatgpt' | 'claude',
	props: { goals_variation: string | null; try_again: 'true' | 'false' }
): void {
	record( `jetpack_ai_launchpad_wizard_mcp_${ tool }_clicked`, props );
}

/**
 * Records the "Which AI do you use?" view being shown.
 *
 * @param props                 - The event properties.
 * @param props.goals_variation - The goals step's experiment variation.
 */
export function trackWizardMcpScreenViewed( props: { goals_variation: string | null } ): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_screen_viewed', props );
}

/**
 * Records the "Which AI do you use?" view starting to wait for a connection after a Connect or Try again click.
 *
 * @param props                 - The event properties.
 * @param props.goals_variation - The goals step's experiment variation.
 * @param props.integration     - The AI tool it waits for.
 */
export function trackWizardMcpWaitingViewed( props: {
	goals_variation: string | null;
	integration: 'chatgpt' | 'claude';
} ): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_waiting_viewed', props );
}

/**
 * Records a click on Copy prompt, for an AI tool without a Set up link.
 *
 * @param props                 - The event properties.
 * @param props.goals_variation - The goals step's experiment variation.
 */
export function trackWizardMcpPromptCopied( props: { goals_variation: string | null } ): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_prompt_copied', props );
}

/** The props every AI tool view event about an integration carries. */
interface McpConnectedProps< Extra extends string = never > extends TrackEventProps {
	goals_variation: string | null;
	// The AI tool that connected, the latest one when both did, or `other` after copying the prompt for another tool.
	integration: 'chatgpt' | 'claude' | 'other' | Extra;
}

/**
 * Records an AI tool showing as connected, once the wizard sees the new connection.
 * `already_connected` is true for a tool connected before the AI tool view opened or, if a check gets there before
 * that read, for an unclicked tool the first successful check finds.
 *
 * @param props - The event properties.
 */
export function trackWizardMcpConnectedViewed(
	props: McpConnectedProps & { already_connected: boolean }
): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_connected_viewed', props );
}

/**
 * Records a connected AI tool showing as read only.
 *
 * @param props - The event properties.
 */
export function trackWizardMcpReadOnlyViewed( props: McpConnectedProps ): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_read_only_viewed', props );
}

/**
 * Records a click on "Allow full access" while a connected AI tool is read only, with how it ended: full access
 * allowed in place, the attempt failed and the MCP settings opened instead, or the MCP settings opened because the
 * wizard can't allow it in place. Not `outcome`: that is a standard prop with its own meaning.
 *
 * @param props        - The event properties.
 * @param props.result - How the click ended.
 */
export function trackWizardMcpAllowFullAccessClicked(
	props: McpConnectedProps & { result: 'success' | 'error' | 'settings_link' }
): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_allow_full_access_clicked', props );
}

/**
 * Records a click on "Open ChatGPT" or "Open Claude" in the footer once that AI tool is connected.
 *
 * @param props - The event properties.
 */
export function trackWizardMcpOpenToolClicked( props: McpConnectedProps ): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_open_tool_clicked', props );
}

/**
 * Records a click on "Go to my dashboard" in the AI tool view, with `integration` `none` when nothing was connected or
 * copied.
 *
 * @param props - The event properties.
 */
export function trackWizardMcpGoToDashboardClicked( props: McpConnectedProps< 'none' > ): void {
	record( 'jetpack_ai_launchpad_wizard_mcp_go_to_dashboard_clicked', props );
}

/**
 * Records a wizard step being completed (Continue on the goals step, Finish on
 * the site-details step).
 *
 * @param props      - The event properties.
 * @param props.step - The completed step.
 */
export function trackWizardStepCompleted( props: { step: WizardStepName } ): void {
	record( 'jetpack_ai_launchpad_wizard_step_completed', props );
}

/**
 * Records a wizard step being skipped.
 *
 * @param props      - The event properties.
 * @param props.step - The step the user skipped from.
 */
export function trackWizardStepSkipped( props: { step: WizardStepName } ): void {
	record( 'jetpack_ai_launchpad_wizard_step_skipped', props );
}

/**
 * Records a Back click in the wizard.
 *
 * @param props      - The event properties.
 * @param props.step - The step the user clicked Back from.
 */
export function trackWizardBackClicked( props: { step: WizardStepName | 'ai_tool' } ): void {
	record( 'jetpack_ai_launchpad_wizard_back_clicked', props );
}

/**
 * Records Back on an AI tool view the URL opened, which leaves for Calypso's setup chooser. Sent with `use_beacon`
 * (see trackTailoringAbandoned), since the page unloads right after.
 */
export function trackWizardBackToSetupChooser(): void {
	record( 'jetpack_ai_launchpad_wizard_back_clicked', { step: 'ai_tool', use_beacon: true } );
}

/**
 * Records that the user modified a site-details field before completing the
 * step (compared against the pre-filled value; one event per changed field).
 *
 * @param props       - The event properties.
 * @param props.field - The field the user changed.
 */
export function trackWizardSiteDetailsChanged( props: { field: 'title' | 'description' } ): void {
	record( 'jetpack_ai_launchpad_wizard_site_details_changed', props );
}

/**
 * The wizard was skipped because the AI Website Builder already learned what it asks.
 *
 * @param props        - Event props.
 * @param props.reason - Why the wizard was skipped.
 */
export function trackWizardBypassed( props: { reason: 'ai_builder' } ): void {
	record( 'jetpack_ai_launchpad_wizard_bypassed', props );
}

/**
 * Records the wizard-completed event: the user finishes the wizard and lands on
 * the tasklist for the first time. Latched — repeat calls in the same page load
 * record nothing.
 */
export function trackWizardCompleted(): void {
	if ( wizardCompletedRecorded ) {
		return;
	}
	wizardCompletedRecorded = true;
	record( 'jetpack_ai_launchpad_wizard_completed' );
}

/** A task's state at click time: skipped wins over the coerced completed flag. */
export type TaskStatus = 'completed' | 'skipped' | 'to_do';

/**
 * Records a user click on a collapsed task (a to-do card expanding, or a
 * completed/skipped card, which cannot expand — surfacing users who try to
 * reopen them). Collapsing the open card records nothing; auto-expansion never
 * fires this.
 *
 * @param props             - The event properties.
 * @param props.task_id     - The id of the clicked task.
 * @param props.task_status - The task's state at click time.
 */
export function trackTaskClicked( props: { task_id: string; task_status: TaskStatus } ): void {
	record( 'jetpack_ai_launchpad_task_clicked', props );
}

/**
 * Records a click on a task's primary CTA (incl. "Mark as complete").
 *
 * @param props         - The event properties.
 * @param props.task_id - The id of the task whose CTA was clicked.
 */
export function trackTaskCtaClicked( props: { task_id: string } ): void {
	record( 'jetpack_ai_launchpad_task_cta_clicked', props );
}

/**
 * Records the task-skipped event.
 *
 * @param props         - The event properties.
 * @param props.task_id - The id of the skipped task.
 */
export function trackTaskSkipped( props: { task_id: string } ): void {
	record( 'jetpack_ai_launchpad_task_skipped', props );
}

/**
 * Records a failed `PUT /tailored` write, once per failed attempt: each automatic retry and each
 * "Try again" click included, for the AI output's write and then the fallback's. Without it a site
 * whose writes keep failing leaves nothing behind, since the `tailored` Logstash record is only
 * written on success.
 *
 * @param props               - The event properties.
 * @param props.failed_write  - Which write failed: the AI output or the deterministic fallback. Not
 *                            `source`, which is a standard prop with its own meaning.
 * @param props.retry         - Which attempt at that write failed, from 0 (the first).
 * @param props.http_status   - The response status, or 0 when there was no response (e.g. offline).
 * @param props.error_code    - The WP error code, or a thrown Error's name, reduced to [a-z0-9_]; else 'unknown'.
 * @param props.ai_session_id - The id of the tailoring run whose write failed, or 'none'.
 */
export function trackTailoringSaveFailed( props: {
	failed_write: TailorSource;
	retry: number;
	http_status: number;
	error_code: string;
	ai_session_id: string;
} ): void {
	record( 'jetpack_ai_launchpad_tailoring_save_failed', props );
}

/** How saving a tailoring run's list ended, before any "Try again". */
export type SaveOutcome = 'saved' | 'error_shown' | 'fallback_saved';

/**
 * Records how saving a tailoring run's list ended, once per run: the AI list saved, the fallback
 * saved in place of an AI list the server rejected (or of an AI call that failed), or neither, so
 * the save error was shown. Nothing is recorded for a run the user left, which the abandoned event
 * covers. Not `outcome`: that is a standard prop with its own meaning.
 *
 * @param props               - The event properties.
 * @param props.save_outcome  - How the save ended.
 * @param props.ai_session_id - The id of the tailoring run, or 'none'.
 */
export function trackTailoringSaveOutcome( props: {
	save_outcome: SaveOutcome;
	ai_session_id: string;
} ): void {
	record( 'jetpack_ai_launchpad_tailoring_save_outcome', props );
}

/**
 * Records a click on the save error's "Try again" button, with whether that attempt saved the list.
 *
 * @param props               - The event properties.
 * @param props.failed_write  - Which list the button re-sent: the AI output or the fallback.
 * @param props.result        - Whether the re-sent list was saved.
 * @param props.ai_session_id - The id of the tailoring run, or 'none'.
 */
export function trackTailoringSaveRetryClicked( props: {
	failed_write: TailorSource;
	result: 'saved' | 'failed';
	ai_session_id: string;
} ): void {
	record( 'jetpack_ai_launchpad_tailoring_save_retry_clicked', props );
}

/**
 * Records the user leaving the page while a tailoring run is still in progress, so the list it was
 * producing was never saved.
 *
 * Sent with `use_beacon`: the Tracks transport (stats.wp.com/w.js) then sends the event with
 * `fetch( …, { keepalive: true } )` instead of an image pixel, so the request outlives the page that
 * is unloading. The flag also goes out as an event property, as it does for every other caller of it.
 *
 * @param props               - The event properties.
 * @param props.stage         - Whether the run was still waiting on the AI call or already saving.
 * @param props.elapsed_ms    - How long the run had been going, in milliseconds.
 * @param props.ai_session_id - The id of the abandoned tailoring run, or 'none'.
 */
export function trackTailoringAbandoned( props: {
	stage: TailoringStage;
	elapsed_ms: number;
	ai_session_id: string;
} ): void {
	record( 'jetpack_ai_launchpad_tailoring_abandoned', { ...props, use_beacon: true } );
}
