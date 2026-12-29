import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import {
	chartBar,
	cloud,
	comment,
	image,
	page,
	plus,
	post,
	postCommentsForm,
	shield,
	store,
} from '@wordpress/icons';
import type { SetupModuleResult } from './use-setup-modules';

/**
 * One choice offered by a step.
 */
export interface WizardStepOption {
	value: string;
	label: string;
	// The line under the label on a choice card.
	description: string;
	icon: typeof plus;
	// Opens a text field for an answer the list does not cover.
	freeText?: boolean;
}

/*
 * The site-type answer that opens a text field. What the user then types stays
 * on this screen: it is the one answer in the wizard that is not from a fixed
 * set, and free text must never reach Tracks.
 */
export const SITE_TYPE_OTHER = 'other';

/*
 * The ThemeProvider seed for everything Jetpack green: --jp-green-50. Seeded
 * with #069e08 the label turns near-black; this one keeps it near-white, 4.58:1.
 */
export const BRAND_COLOR = { primary: '#008710' };

/**
 * One row of the start screen's benefits list.
 */
export interface WizardBenefit {
	// Stable across reorders: the React key.
	id: string;
	text: string;
	icon: typeof plus;
}

/**
 * Which shape a step takes: the start screen, or a question with options.
 */
export type WizardStepKind = 'start' | 'question' | 'features' | 'finish';

/**
 * A step, as the rail and the question column both read it.
 */
export interface WizardStepMeta {
	// Stable across reorders: the React key, and how `siteTypeAnswer` finds its step.
	id: string;
	// Which component the shell renders for this step.
	kind: WizardStepKind;
	// The rail's row: a short name, because the rail is narrower than the question.
	// The row's glyph is not stored here: it reports where the user is, not what
	// the step is about, so the rail derives it from the current step instead.
	label: string;
	// The question column's heading and standfirst.
	title: string;
	description: string;
	// A step with nothing to choose is free to leave.
	options: WizardStepOption[];
}

/*
 * Where WordPress.com sends the user back to once they have authorized. Relative
 * to wp-admin, as every other connection consumer passes it. It carries no step:
 * the wizard works out where to resume from the connection itself.
 */
export const CONNECTION_RETURN_URL = 'admin.php?page=my-jetpack&step=onboarding';

/*
 * Reported when the failure carries neither a server code nor an error name.
 * A fixed slug, because this value is sent to Tracks and free text must not be.
 */
const UNKNOWN_CONNECTION_ERROR = 'unknown_error';

/**
 * The bounded code for a failed registration, safe to send to Tracks.
 *
 * The server's own `WP_Error` code, or the name of the class the API client
 * threw. The `message` is deliberately not considered: it interpolates the
 * server's prose and can carry the site's own URL.
 *
 * @param error - The rejection from `handleRegisterSite`, or the stored error.
 * @return A slug from a fixed set, never free text.
 */
export function connectionErrorCode( error: unknown ): string {
	if ( ! error || typeof error !== 'object' ) {
		return UNKNOWN_CONNECTION_ERROR;
	}

	const { response, name } = error as { response?: { code?: unknown }; name?: unknown };

	if ( typeof response?.code === 'string' && response.code ) {
		return response.code;
	}

	return typeof name === 'string' && name ? name : UNKNOWN_CONNECTION_ERROR;
}

/**
 * The raw detail shown under the plain sentence a failure is reported with.
 *
 * Rendered only, and never sent anywhere: the message interpolates whatever the
 * server said, which is what support needs and what telemetry must not have.
 * Falls back to the code, so a failure that carried no message still says
 * something more specific than "it did not work".
 *
 * @param error - The rejection from `handleRegisterSite`, or the stored error.
 * @return The message, or the code when there is no message.
 */
export function connectionErrorDetail( error: unknown ): string {
	const message = ( error as { message?: unknown } | null | undefined )?.message;

	return typeof message === 'string' && message.trim()
		? message.trim()
		: connectionErrorCode( error );
}

export type WizardStep = 0 | 1 | 2 | 3;

// The WizardStep union has to be hand-written; the count is read off the steps.
export const TOTAL_STEPS = wizardSteps().length;

/**
 * Hold a step number inside the steps that exist, so it is safe to type as one.
 *
 * @param index - Any step number, including one read back from storage.
 * @return The nearest real step.
 */
export function clampStep( index: number ): WizardStep {
	return Math.min( Math.max( index, 0 ), TOTAL_STEPS - 1 ) as WizardStep;
}

export interface WizardState {
	// The option chosen on each step, keyed by step index.
	choices: Partial< Record< WizardStep, string > >;
	// What was typed into the field a `freeText` option opens, if anything.
	freeText?: string;
}

/**
 * The steps, in order.
 *
 * @return One entry per step, translated at call time.
 */
export function wizardSteps(): WizardStepMeta[] {
	return [
		{
			id: 'start',
			kind: 'start',
			label: __( 'Connect', 'jetpack-my-jetpack' ),
			title: __( 'Start with Jetpack for free', 'jetpack-my-jetpack' ),
			description: __(
				'One plugin, and your site can do the things it usually takes five to do.',
				'jetpack-my-jetpack'
			),
			options: [],
		},
		{
			id: 'site-type',
			kind: 'question',
			label: __( 'Your site', 'jetpack-my-jetpack' ),
			// Asked of the site, not the person's plans: Jetpack usually lands on a site that already exists.
			title: __( "What's this site for?", 'jetpack-my-jetpack' ),
			description: __( 'We’ll suggest the most useful features first.', 'jetpack-my-jetpack' ),
			// Slugs, because these values go to Tracks.
			options: [
				{
					value: 'blog',
					label: __( 'A blog or publication', 'jetpack-my-jetpack' ),
					description: __( 'Regular writing for an audience.', 'jetpack-my-jetpack' ),
					icon: post,
				},
				{
					value: 'store',
					label: __( 'An online store', 'jetpack-my-jetpack' ),
					description: __( 'Selling products or taking orders.', 'jetpack-my-jetpack' ),
					icon: store,
				},
				{
					value: 'portfolio',
					label: __( 'A portfolio or personal site', 'jetpack-my-jetpack' ),
					description: __( 'Your work, a project, or somewhere to start.', 'jetpack-my-jetpack' ),
					icon: image,
				},
				{
					value: 'business',
					label: __( 'A business or brochure site', 'jetpack-my-jetpack' ),
					description: __(
						'Services, opening hours, and how to get in touch.',
						'jetpack-my-jetpack'
					),
					icon: page,
				},
				{
					value: SITE_TYPE_OTHER,
					label: __( 'Something else…', 'jetpack-my-jetpack' ),
					description: __( 'Tell us in your own words.', 'jetpack-my-jetpack' ),
					icon: comment,
					freeText: true,
				},
			],
		},
		{
			id: 'features',
			kind: 'features',
			label: __( 'What you need', 'jetpack-my-jetpack' ),
			title: __( 'What we recommend', 'jetpack-my-jetpack' ),
			// Replaced by featuresDescription() once the site type is known; this is
			// what someone who skipped the question or typed their own answer reads.
			// Nothing is preselected for them, so after the wizard's own connection only SEO
			// starts on and the line is about switching on.
			description: __(
				'Switch on what you want. Anything already running stays on.',
				'jetpack-my-jetpack'
			),
			// The rows are the modules Jetpack reports, not a fixed list written here.
			options: [],
		},
		{
			id: 'done',
			kind: 'finish',
			label: __( 'Finish', 'jetpack-my-jetpack' ),
			// Written from what happened rather than here, because a finish screen that
			// says the same thing whatever the result is the one thing it must not do.
			title: '',
			description: '',
			options: [],
		},
	];
}

/**
 * The start screen's benefits, in order.
 *
 * Every feature named here is in the free tier. VideoPress and Backup are
 * deliberately absent: both are paid, and this screen cannot promise what sits
 * behind a plan. Do not add a row without checking its tier.
 *
 * @return One entry per row, translated at call time.
 */
export function startBenefits(): WizardBenefit[] {
	return [
		{
			id: 'secure',
			icon: shield,
			text: __( 'Brute force protection and downtime alerts', 'jetpack-my-jetpack' ),
		},
		{
			id: 'fast',
			icon: cloud,
			text: __( 'Pages and images served fast from a global network', 'jetpack-my-jetpack' ),
		},
		{
			id: 'grow',
			icon: chartBar,
			text: __( 'Stats, SEO and social sharing, in one place', 'jetpack-my-jetpack' ),
		},
		{
			id: 'publish',
			icon: postCommentsForm,
			text: __( 'Forms, newsletters and podcasting, built in', 'jetpack-my-jetpack' ),
		},
	];
}

/**
 * How the user left setup.
 *
 * Finishing is recorded for the whole site, because the flow connects the site
 * and switches modules on; skipping is recorded against the person, so the first
 * admin to say "not now" does not answer for everyone else.
 */
export type SettleOutcome = 'completed' | 'skipped';

/**
 * Record that setup has been settled, so the takeover stops interrupting.
 *
 * The caller navigates whether or not this lands. A failed write means the user
 * is offered setup again on their next visit, which is a far better outcome than
 * holding them on a screen they have asked to leave.
 *
 * @param outcome - Whether they finished or skipped.
 * @return Resolves when the request has been answered.
 */
export function settleOnboarding( outcome: SettleOutcome ): Promise< unknown > {
	return apiFetch( {
		path: '/my-jetpack/v1/site/onboarding/settled',
		method: 'POST',
		data: { outcome },
	} );
}

/**
 * Forget the defaults the wizard's connection held back, now the user's switches decide them.
 *
 * @return Resolves when the request has been answered.
 */
export function forgetHeldModules(): Promise< unknown > {
	return apiFetch( { path: '/my-jetpack/v1/site/onboarding/held-modules', method: 'DELETE' } );
}

/**
 * Whether this run switched a module on, and it took.
 *
 * @param result - What became of the module.
 * @return True for a module the run turned on.
 */
export function switchedOn( result: SetupModuleResult ): boolean {
	return result.changed && result.wanted && result.ok;
}

/**
 * What a run did: switched on, switched off, and failed.
 *
 * @param results - What became of each module.
 * @return The three counts.
 */
export function tallyResults( results: SetupModuleResult[] ) {
	return {
		on: results.filter( switchedOn ).length,
		off: results.filter( result => result.changed && ! result.wanted && result.ok ).length,
		failed: results.filter( result => ! result.ok ).length,
	};
}

/**
 * The modules that are on after a run, counting a failed switch as left where it was.
 *
 * @param results - What became of each module.
 * @return Their slugs, sorted so the same set always reads the same, or 'none'.
 */
export function featuresOn( results: SetupModuleResult[] ): string {
	return (
		results
			.filter( result => result.ok === result.wanted )
			.map( result => result.slug )
			.sort()
			.join( ',' ) || 'none'
	);
}

/**
 * Whether a module is switched on, given what the user has moved.
 *
 * An untouched row is on if preselected and otherwise keeps what the site has; one the
 * host forces cannot move. One function, so the switch and the request cannot disagree.
 *
 * @param wanted             - What the user has moved, by slug.
 * @param module             - The module in question.
 * @param module.slug        - Its slug.
 * @param module.activated   - Whether the site runs it now.
 * @param module.preselected - Whether the wizard starts it on.
 * @param module.locked      - Whether the host forces its state.
 * @return Whether it should end up on.
 */
export function isWanted(
	wanted: Record< string, boolean >,
	module: { slug: string; activated: boolean; preselected?: boolean; locked?: boolean }
): boolean {
	if ( module.locked ) {
		return module.activated;
	}

	return wanted[ module.slug ] ?? ( module.preselected || module.activated );
}

/**
 * What the user said the site was for, if they said.
 *
 * Found by id rather than by index, because the step's position moves with the
 * connection and a number here would be right only for a connected site.
 *
 * @param state - The answers so far.
 * @return The chosen site type, or undefined.
 */
export function siteTypeAnswer( state: WizardState ): string | undefined {
	const at = wizardSteps().findIndex( step => step.id === 'site-type' );

	return at === -1 ? undefined : state.choices[ at as WizardStep ];
}

/**
 * The line under the feature heading, per site type: why the top of the list
 * sits there, so it must follow SETUP_MODULE_ORDER. One whole sentence each
 * rather than a name interpolated into a frame, which a translator cannot agree.
 *
 * @return The line for each site type that has one, translated at call time.
 */
function featuresDescriptions(): Record< string, string > {
	return {
		blog: __(
			'Stats show which posts find readers, and the newsletter brings them back.',
			'jetpack-my-jetpack'
		),
		store: __(
			'A store loses sales while it’s down, and stats show which products get seen.',
			'jetpack-my-jetpack'
		),
		portfolio: __(
			'A contact form turns a visitor into a client, and stats show which work gets seen.',
			'jetpack-my-jetpack'
		),
		business: __(
			'Customers need a way to reach you, and you need to know if your site goes down.',
			'jetpack-my-jetpack'
		),
	};
}

/**
 * The line under the feature heading, given what the site is for.
 *
 * @param siteType       - The answer to the site-type question, if there was one.
 * @param fallback       - The step's own line, for a site type with nothing to say.
 * @param hasPreselected - Whether any switch starts on because the wizard suggests it.
 * @return The line to render.
 */
export function featuresDescription(
	siteType: string | undefined,
	fallback: string,
	hasPreselected: boolean
): string {
	const line = ( siteType && featuresDescriptions()[ siteType ] ) || fallback;

	if ( ! hasPreselected ) {
		return line;
	}

	return `${ line } ${ __(
		"The features we'd start with are switched on below. Change anything you like.",
		'jetpack-my-jetpack'
	) }`;
}

/**
 * Which step the wizard opens on after the round trip to WordPress.com.
 *
 * Derived, not stored: a `step` parameter would be editable by the person it
 * describes. Keyed on the user connection rather than the site registration,
 * because a blog token with no owner is a half-finished connect step.
 *
 * @param isUserConnected - Whether this user holds a WordPress.com token.
 * @return The step index to open on.
 */
export function openingStep( isUserConnected: boolean ): WizardStep {
	return isUserConnected ? 1 : 0;
}

/**
 * Whether the user may advance from the given step.
 *
 * A step that offers options needs one picked; a step that offers none is free to leave.
 *
 * @param step  - The current step index.
 * @param state - The collected wizard state.
 * @return True when the primary action is enabled.
 */
export function canContinue( step: WizardStep, state: WizardState ): boolean {
	const meta = wizardSteps()[ step ];

	// The start screen asks nothing and carries its own way forward, and the feature
	// step starts with every row answered.
	if ( meta.kind === 'start' || meta.options.length === 0 ) {
		return true;
	}

	const choice = state.choices[ step ];
	/*
	 * Found, not just present. A restored run can carry a value this step no longer
	 * offers, and an answer nothing matches is not an answer: it left Continue
	 * enabled with nothing selected on screen, and recorded the stale value.
	 */
	const chosen = meta.options.find( option => option.value === choice );

	if ( ! chosen ) {
		return false;
	}

	/*
	 * An option that opens a field is not answered until the field is. Otherwise the
	 * wizard focuses someone into a box and then lets them walk straight past it,
	 * and the answer it records is "other" with nothing after it.
	 */
	return chosen.freeText ? Boolean( state.freeText?.trim() ) : true;
}
