/**
 * Rules for the subscribe forms that show by themselves, as the settings API stores them
 * and as the Edit rules dialog edits them.
 */

export type DismissWait = 'session' | 'day' | 'week' | 'month' | 'forever';

export type TermMode = 'include' | 'exclude';
export type TermLookup = ReadonlyMap< number, unknown > | null | undefined;
export type TermRuleChange = { mode?: TermMode | 'all'; ids?: number[] };

/** Limits a form to posts with one of the terms (`include`), or keeps it off them (`exclude`). */
export type TermRule = { taxonomy: string; mode: TermMode; ids: number[] };

/** Groups of rules; each form takes some of them, matching Subscribe_Form_Rules::GROUPS. */
export type RuleGroup = 'timing' | 'dismiss' | 'where' | 'other_pages';

/** A form's rules as saved, holding only the fields of its groups. Null switches a trigger off. */
export type SubscribeFormRules = {
	delay?: number | null;
	scroll?: number | null;
	dismiss_wait?: DismissWait;
	terms?: TermRule[];
	show_on_other_pages?: boolean;
};

/** The dialog's values, where an empty box switches that trigger off. */
export type RulesDraft = {
	seconds: string;
	scroll: string;
	dismissWait: DismissWait;
	terms: TermRule[];
	showOnOtherPages: boolean;
};

export type RulesPlacement = 'overlay' | 'modal' | 'floating_button';

export const RULE_GROUPS: Record< RulesPlacement, RuleGroup[] > = {
	overlay: [ 'timing', 'dismiss' ],
	modal: [ 'timing', 'dismiss', 'where' ],
	floating_button: [ 'where', 'other_pages' ],
};

/** Today's fixed behaviour, for settings saved before the rules existed. */
export const DEFAULT_RULES: Record< RulesPlacement, SubscribeFormRules > = {
	overlay: { delay: 0, scroll: null, dismiss_wait: 'session' },
	modal: {
		delay: 60,
		scroll: 50,
		dismiss_wait: 'day',
		terms: [],
	},
	floating_button: { terms: [], show_on_other_pages: false },
};

/** The waits each form offers; must match Subscribe_Form_Rules::get_dismiss_waits(). */
export const DISMISS_WAITS: Record< RulesPlacement, DismissWait[] > = {
	overlay: [ 'session', 'day', 'week', 'month', 'forever' ],
	modal: [ 'day', 'week', 'month', 'forever' ],
	floating_button: [],
};

export type RulesSetting =
	| 'jetpack_subscribe_overlay_rules'
	| 'jetpack_subscribe_modal_rules'
	| 'jetpack_subscribe_floating_button_rules';

/** The setting that holds each form's rules. */
export const RULES_SETTING_BY_PLACEMENT: Record< RulesPlacement, RulesSetting > = {
	overlay: 'jetpack_subscribe_overlay_rules',
	modal: 'jetpack_subscribe_modal_rules',
	floating_button: 'jetpack_subscribe_floating_button_rules',
};

/**
 * Tracks properties for each form whose rules are in a settings update. Term IDs are never sent.
 *
 * @param updates - The settings being saved.
 * @return One set of properties per form, for `jetpack_newsletter_form_rules_save`.
 */
export function getRulesSaveProperties(
	updates: Partial< Record< RulesSetting, SubscribeFormRules > >
): Record< string, string | number >[] {
	return ( Object.keys( RULES_SETTING_BY_PLACEMENT ) as RulesPlacement[] ).flatMap( form => {
		const rules = updates[ RULES_SETTING_BY_PLACEMENT[ form ] ];
		if ( ! rules ) {
			return [];
		}

		const properties: Record< string, string | number > = { form };
		const groups = RULE_GROUPS[ form ];
		if ( groups.includes( 'timing' ) ) {
			properties.delay = rules.delay ?? 'off';
			properties.scroll = rules.scroll ?? 'off';
		}
		if ( groups.includes( 'dismiss' ) && rules.dismiss_wait ) {
			properties.dismiss_wait = rules.dismiss_wait;
		}
		if ( groups.includes( 'where' ) ) {
			const limited = ( rules.terms ?? [] ).filter( rule => rule.ids.length > 0 );
			properties.terms_count = limited.length;
			properties.taxonomies = limited
				.map( rule => `${ rule.taxonomy }:${ rule.mode }` )
				.join( ',' );
		}
		return [ properties ];
	} );
}

// Must match Subscribe_Form_Rules::MAX_DELAY.
export const MAX_DELAY = 3600;

const toBox = ( value: number | null | undefined ): string =>
	null === value || undefined === value ? '' : String( value );

const fromBox = ( value: string ): number | null =>
	'' === value.trim() ? null : Number( value.trim() );

export const hasIncludedTerms = ( terms: TermRule[] ) =>
	terms.some( rule => rule.mode === 'include' && rule.ids.length > 0 );

/**
 * Turn saved rules into the dialog's values. Fields of groups the form lacks get neutral values.
 *
 * @param rules      - Saved rules.
 * @param taxonomies - Taxonomies shown in the dialog.
 * @return The dialog's values.
 */
export function toDraft( rules: SubscribeFormRules, taxonomies?: { slug: string }[] ): RulesDraft {
	// An empty saved selection means All. Keep rules the dialog cannot edit intact.
	const terms = ( rules.terms ?? [] ).filter(
		rule => rule.ids.length || ( taxonomies && ! taxonomies.some( t => t.slug === rule.taxonomy ) )
	);
	return {
		seconds: toBox( rules.delay ),
		scroll: toBox( rules.scroll ),
		dismissWait: rules.dismiss_wait ?? 'session',
		terms,
		// New Include rules start checked, but saved ones must keep their original targeting.
		showOnOtherPages: hasIncludedTerms( terms ) ? ( rules.show_on_other_pages ?? false ) : true,
	};
}

/**
 * Turn the dialog's values into rules to save, with only the fields of the form's groups.
 *
 * @param draft  - The dialog's values; check them with getDraftError() first.
 * @param groups - The form's rule groups.
 * @return Rules to save.
 */
export function fromDraft( draft: RulesDraft, groups: RuleGroup[] ): SubscribeFormRules {
	return {
		...( groups.includes( 'timing' ) && {
			delay: fromBox( draft.seconds ),
			scroll: fromBox( draft.scroll ),
		} ),
		...( groups.includes( 'dismiss' ) && { dismiss_wait: draft.dismissWait } ),
		...( groups.includes( 'where' ) && { terms: draft.terms } ),
		...( groups.includes( 'other_pages' ) &&
			hasIncludedTerms( draft.terms ) && { show_on_other_pages: draft.showOnOtherPages } ),
	};
}

const isWithin = ( value: number | null | undefined, max: number ): boolean =>
	null === value ||
	undefined === value ||
	( Number.isInteger( value ) && value >= 0 && value <= max );

/**
 * Why the server would refuse these values, so the dialog can say so before saving.
 *
 * @param draft  - The dialog's values.
 * @param groups - The form's rule groups.
 * @return `no_trigger`, `out_of_range`, or null when they can be saved.
 */
export function getDraftError(
	draft: RulesDraft,
	groups: RuleGroup[]
): 'no_trigger' | 'out_of_range' | null {
	if ( ! groups.includes( 'timing' ) ) {
		return null;
	}
	const { delay, scroll } = fromDraft( draft, groups );
	if ( null === delay && null === scroll ) {
		return 'no_trigger';
	}
	return isWithin( delay, MAX_DELAY ) && isWithin( scroll, 100 ) ? null : 'out_of_range';
}

/**
 * A taxonomy's rule, if the creator chose Include or Exclude.
 *
 * @param terms    - Term rules.
 * @param taxonomy - Taxonomy name, e.g. `category`.
 * @return The rule.
 */
export function getTermRule( terms: TermRule[], taxonomy: string ): TermRule | undefined {
	return terms.find( rule => rule.taxonomy === taxonomy );
}

/**
 * Change one taxonomy's rule, keeping the others, including those of taxonomies the dialog does not show.
 *
 * @param terms    - Term rules.
 * @param taxonomy - Taxonomy name.
 * @param patch    - The new mode, IDs or both.
 * @return The changed rules.
 */
export function setTermRule(
	terms: TermRule[],
	taxonomy: string,
	patch: TermRuleChange
): TermRule[] {
	if ( patch.mode === 'all' ) {
		return terms.filter( rule => rule.taxonomy !== taxonomy );
	}
	const previous = getTermRule( terms, taxonomy );
	const rule = {
		taxonomy,
		mode: patch.mode ?? previous?.mode ?? 'include',
		ids: patch.ids ?? previous?.ids ?? [],
	};
	return previous
		? terms.map( current => ( current.taxonomy === taxonomy ? rule : current ) )
		: [ ...terms, rule ];
}
