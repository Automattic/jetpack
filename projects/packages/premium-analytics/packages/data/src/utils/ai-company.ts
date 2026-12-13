import { AI_COMPANY_OTHER_KEY } from '../processing/stats/ai-companies';

const AI_COMPANY_KEY_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

/**
 * Resolve a `company` report param (AI company page scope).
 *
 * @param value - The raw param.
 * @return The company key, or undefined when there is no valid company scope.
 */
export function toAiCompanyScope( value: unknown ): string | undefined {
	return typeof value === 'string' &&
		value !== AI_COMPANY_OTHER_KEY &&
		AI_COMPANY_KEY_PATTERN.test( value )
		? value
		: undefined;
}
