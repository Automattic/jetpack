import { getQueryArg } from '@wordpress/url';
import { useMemo } from 'react';
import { getFeatureManageUrl, getFeatureModuleSlug } from './feature-state';
import { PRODUCT_MODULES } from './mappings';
import { hasSearch, moduleFields, rankBy, searchTerms } from './search';
import type { FeatureState } from './feature-state';
import type { MyJetpackModule } from '../../../types';

/**
 * Rank the feature list against one search term.
 *
 * Shares its scoring with the More Features search so the two rank the same way.
 *
 * @param states  - Live state for every feature.
 * @param search  - The search term.
 * @param modules - Module data, passed only for a search carried over from the classic Modules screen, so the search also matches each feature's module name, search terms, description, long description and tags.
 * @return The ranked features, or null when nothing is being searched for.
 */
export function useFeatureSearch(
	states: FeatureState[],
	search: string,
	modules?: Record< string, MyJetpackModule >
): FeatureState[] | null {
	return useMemo( () => {
		if ( ! hasSearch( search ) ) {
			return null;
		}

		const terms = searchTerms( search );

		const candidates = states.map( state => {
			const { feature } = state;
			if ( feature.slug !== 'jetpack-ai' || ! terms.some( term => term.text === 'mcp' ) ) {
				return state;
			}

			const url = getFeatureManageUrl( state );
			if ( ! url || getQueryArg( url, 'page' ) !== 'jetpack-ai' ) {
				return state;
			}

			return {
				...state,
				feature: {
					...feature,
					search_terms: `MCP, ${ feature.search_terms ?? '' }`,
					manage_url: `${ url.split( '#' )[ 0 ] }#/mcp`,
				},
			};
		} );

		return rankBy( candidates, terms, state => {
			const module = modules?.[ getFeatureModuleSlug( state.feature, PRODUCT_MODULES ) ];
			return [
				{ value: state.feature.name, weight: 3 },
				{ value: state.feature.search_terms, weight: 2 },
				{ value: state.feature.description, weight: 1 },
				...( module ? moduleFields( module, true ) : [] ),
			];
		} ).map( ( { item } ) => item );
	}, [ search, states, modules ] );
}
