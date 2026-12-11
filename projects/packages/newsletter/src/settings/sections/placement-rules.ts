/**
 * Rules for the subscribe forms that show by themselves, as the settings API stores them
 * and as the Edit rules dialog edits them.
 */

export type DismissWait = 'session' | 'day' | 'week' | 'month' | 'forever';

/** Shape of `jetpack_subscribe_overlay_rules`; null switches a trigger off. */
export type SubscribeFormRules = {
	delay: number | null;
	scroll: number | null;
	dismiss_wait: DismissWait;
};

/** The dialog's text boxes, where an empty box switches that trigger off. */
export type RulesDraft = {
	seconds: string;
	scroll: string;
	dismissWait: DismissWait;
};

export type RulesPlacement = 'overlay';

/** Today's fixed behaviour, for settings saved before the rules existed. */
export const DEFAULT_RULES: Record< RulesPlacement, SubscribeFormRules > = {
	overlay: { delay: 0, scroll: null, dismiss_wait: 'session' },
};

// Must match Subscribe_Form_Rules::MAX_DELAY.
export const MAX_DELAY = 3600;

const toBox = ( value: number | null ): string => ( null === value ? '' : String( value ) );

const fromBox = ( value: string ): number | null =>
	'' === value.trim() ? null : Number( value.trim() );

/**
 * Turn saved rules into the dialog's values.
 *
 * @param rules - Saved rules.
 * @return The dialog's values.
 */
export function toDraft( rules: SubscribeFormRules ): RulesDraft {
	return {
		seconds: toBox( rules.delay ),
		scroll: toBox( rules.scroll ),
		dismissWait: rules.dismiss_wait,
	};
}

/**
 * Turn the dialog's values into rules to save.
 *
 * @param draft - The dialog's values; check them with getDraftError() first.
 * @return Rules to save.
 */
export function fromDraft( draft: RulesDraft ): SubscribeFormRules {
	return {
		delay: fromBox( draft.seconds ),
		scroll: fromBox( draft.scroll ),
		dismiss_wait: draft.dismissWait,
	};
}

const isWithin = ( value: number | null, max: number ): boolean =>
	null === value || ( Number.isInteger( value ) && value >= 0 && value <= max );

/**
 * Why the server would refuse these values, so the dialog can say so before saving.
 *
 * @param draft - The dialog's values.
 * @return `no_trigger`, `out_of_range`, or null when they can be saved.
 */
export function getDraftError( draft: RulesDraft ): 'no_trigger' | 'out_of_range' | null {
	const { delay, scroll } = fromDraft( draft );
	if ( null === delay && null === scroll ) {
		return 'no_trigger';
	}
	return isWithin( delay, MAX_DELAY ) && isWithin( scroll, 100 ) ? null : 'out_of_range';
}
