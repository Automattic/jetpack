/**
 * Rules for the subscribe forms that show by themselves, as the settings API stores them
 * and as the Edit rules dialog edits them.
 */

export type DismissWait = 'session' | 'day' | 'week' | 'month' | 'forever';

export type TermMode = 'include' | 'exclude';

/** Groups of rules; each form takes some of them, matching Subscribe_Form_Rules::GROUPS. */
export type RuleGroup = 'timing' | 'dismiss' | 'where';

/** A form's rules as saved, holding only the fields of its groups. Null switches a trigger off. */
export type SubscribeFormRules = {
	delay?: number | null;
	scroll?: number | null;
	dismiss_wait?: DismissWait;
	category_mode?: TermMode;
	categories?: number[];
	tag_mode?: TermMode;
	tags?: number[];
};

/** The dialog's values, where an empty box switches that trigger off. */
export type RulesDraft = {
	seconds: string;
	scroll: string;
	dismissWait: DismissWait;
	categoryMode: TermMode;
	categories: number[];
	tagMode: TermMode;
	tags: number[];
};

export type RulesPlacement = 'overlay' | 'floating_button';

export const RULE_GROUPS: Record< RulesPlacement, RuleGroup[] > = {
	overlay: [ 'timing', 'dismiss' ],
	floating_button: [ 'where' ],
};

/** Today's fixed behaviour, for settings saved before the rules existed. */
export const DEFAULT_RULES: Record< RulesPlacement, SubscribeFormRules > = {
	overlay: { delay: 0, scroll: null, dismiss_wait: 'session' },
	floating_button: { category_mode: 'include', categories: [], tag_mode: 'include', tags: [] },
};

// Must match Subscribe_Form_Rules::MAX_DELAY.
export const MAX_DELAY = 3600;

const toBox = ( value: number | null | undefined ): string =>
	null === value || undefined === value ? '' : String( value );

const fromBox = ( value: string ): number | null =>
	'' === value.trim() ? null : Number( value.trim() );

/**
 * Turn saved rules into the dialog's values. Fields of groups the form lacks get neutral values.
 *
 * @param rules - Saved rules.
 * @return The dialog's values.
 */
export function toDraft( rules: SubscribeFormRules ): RulesDraft {
	return {
		seconds: toBox( rules.delay ),
		scroll: toBox( rules.scroll ),
		dismissWait: rules.dismiss_wait ?? 'session',
		categoryMode: rules.category_mode ?? 'include',
		categories: rules.categories ?? [],
		tagMode: rules.tag_mode ?? 'include',
		tags: rules.tags ?? [],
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
		...( groups.includes( 'where' ) && {
			category_mode: draft.categoryMode,
			categories: draft.categories,
			tag_mode: draft.tagMode,
			tags: draft.tags,
		} ),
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
