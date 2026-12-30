/**
 * External dependencies
 */
import type { StatsBotActivityComparisonGroup } from '@jetpack-premium-analytics/data';
import { getAiBotLabel } from '@jetpack-premium-analytics/widgets-toolkit';
import { __ } from '@wordpress/i18n';
import type { LeaderboardRowInput } from '@jetpack-premium-analytics/widgets-toolkit';

function groupLabel( key: string ): string {
	switch ( key ) {
		case 'ai_training':
			return __( 'AI training', 'jetpack-premium-analytics-pkg' );
		case 'ai_search':
			return __( 'AI search', 'jetpack-premium-analytics-pkg' );
		case 'ai_assistants_agents':
			return __( 'AI assistants & agents', 'jetpack-premium-analytics-pkg' );
		case 'search_engines':
			return __( 'Search engines', 'jetpack-premium-analytics-pkg' );
		case 'other_known':
			return __( 'Identified bots', 'jetpack-premium-analytics-pkg' );
		case 'unidentified':
			return __( 'Unidentified bots', 'jetpack-premium-analytics-pkg' );
		default:
			// A group the template added after this release, named from its key until it gets a label here.
			return key.charAt( 0 ).toUpperCase() + key.slice( 1 ).replace( /_/g, ' ' );
	}
}

function groupRow( group: StatsBotActivityComparisonGroup ): LeaderboardRowInput {
	return {
		id: group.key,
		label: groupLabel( group.key ),
		value: group.requests,
		previousValue: group.previousValue,
		childrenHaveComparison: group.botsHaveComparison,
		children: group.bots.map( bot => ( {
			id: `${ group.key }/${ bot.name }`,
			label: getAiBotLabel( bot ),
			value: bot.requests,
			previousValue: bot.previousValue,
		} ) ),
	};
}

function sectionRows(
	id: string,
	label: string,
	groups: readonly StatsBotActivityComparisonGroup[]
): LeaderboardRowInput[] {
	if ( ! groups.length ) {
		return [];
	}
	const sum = ( values: number[] ) => values.reduce( ( total, value ) => total + value, 0 );
	// A group missing from the comparison period had no requests then.
	const hasPrevious = groups.some( group => group.previousValue !== undefined );

	return [
		{
			id: `section/${ id }`,
			label,
			value: sum( groups.map( group => group.requests ) ),
			previousValue: hasPrevious
				? sum( groups.map( group => group.previousValue ?? 0 ) )
				: undefined,
			heading: true,
		},
		...[ ...groups ].sort( ( a, b ) => b.requests - a.requests ).map( groupRow ),
	];
}

/**
 * The rows of the Bot activity list: an AI section, then one for every other group, each
 * headed by its total and listing its groups by requests. A group opens onto its top bots,
 * and every row carries the comparison period's figures when there are any.
 *
 * @param groups - The groups of the `bot-activity` template.
 * @return The rows.
 */
export function buildBotGroupRows(
	groups: readonly StatsBotActivityComparisonGroup[]
): LeaderboardRowInput[] {
	const isAi = ( group: StatsBotActivityComparisonGroup ) => group.key.startsWith( 'ai_' );

	return [
		...sectionRows( 'ai', __( 'AI', 'jetpack-premium-analytics-pkg' ), groups.filter( isAi ) ),
		...sectionRows(
			'other',
			__( 'Other', 'jetpack-premium-analytics-pkg' ),
			groups.filter( group => ! isAi( group ) )
		),
	];
}
