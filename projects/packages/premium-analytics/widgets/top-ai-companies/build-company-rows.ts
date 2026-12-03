/**
 * External dependencies
 */
import {
	AI_PROVIDER_UNKNOWN,
	AI_PROVIDER_UNKNOWN_KEY,
	type StatsAiProvider,
} from '@jetpack-premium-analytics/data';
import { __ } from '@wordpress/i18n';
import type { LeaderboardRowInput } from '@jetpack-premium-analytics/widgets-toolkit';

/** The row the companies past the list's slots fold into. */
export const OTHER_COMPANIES_ID = 'other-companies';

function toCompanyRow( provider: StatsAiProvider ): LeaderboardRowInput {
	return {
		id: provider.key,
		label: provider.name,
		value: provider.requests,
		figures: { blocked: { value: provider.blocked } },
		childrenLabel: __( 'Bots', 'jetpack-premium-analytics-pkg' ),
		children: provider.bots.map( bot => ( {
			id: `${ provider.key }/${ bot.name }`,
			label:
				bot.name === AI_PROVIDER_UNKNOWN
					? __( 'Unnamed bots', 'jetpack-premium-analytics-pkg' )
					: bot.name,
			value: bot.requests,
			figures: { blocked: { value: bot.blocked } },
		} ) ),
	};
}

/**
 * The rows of the Top AI companies list: the companies with the most requests, the
 * rest folded into one row, and the bots nobody owns last.
 *
 * @param providers - The companies, most requests first.
 * @param maxRows   - Rows the list shows.
 * @return The rows, at most `maxRows` of them.
 */
export function buildCompanyRows(
	providers: readonly StatsAiProvider[],
	maxRows: number
): LeaderboardRowInput[] {
	const unattributed = providers.find( provider => provider.key === AI_PROVIDER_UNKNOWN_KEY );
	const companies = providers.filter( provider => provider !== unattributed );
	const slots = maxRows - ( unattributed ? 1 : 0 );
	const folds = companies.length > slots;
	const rows = companies.slice( 0, folds ? slots - 1 : slots ).map( toCompanyRow );

	if ( folds ) {
		const rest = companies.slice( slots - 1 );
		rows.push( {
			id: OTHER_COMPANIES_ID,
			label: __( 'Other companies', 'jetpack-premium-analytics-pkg' ),
			value: rest.reduce( ( sum, provider ) => sum + provider.requests, 0 ),
			figures: {
				blocked: { value: rest.reduce( ( sum, provider ) => sum + provider.blocked, 0 ) },
			},
			childrenLabel: __( 'Companies', 'jetpack-premium-analytics-pkg' ),
			children: rest.map( toCompanyRow ),
		} );
	}

	if ( unattributed ) {
		rows.push( {
			...toCompanyRow( unattributed ),
			id: 'unattributed',
			label: __( 'Unattributed', 'jetpack-premium-analytics-pkg' ),
		} );
	}

	return rows;
}
