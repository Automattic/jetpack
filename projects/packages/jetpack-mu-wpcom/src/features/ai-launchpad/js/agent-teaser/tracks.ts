/**
 * Tracks for the WordPress Agent banner. The banner records the same Calypso banner events as the
 * DIFM offer, through `difm-offer/tracks.ts`, under its own upsell id. The teaser in its dialog
 * records its own events.
 */

import { dismissalRequest, type DifmOfferTracksProps } from '../difm-offer/tracks.ts';

const UPSELL_ID = 'site-setup-agent-discovery';

/**
 * The props every banner event carries.
 *
 * @param variation - The user's experiment variation.
 * @return The base props.
 */
export function agentTeaserBannerTracksProps( variation: string ): DifmOfferTracksProps {
	return {
		upsell_id: UPSELL_ID,
		upsell_feature_id: 'agent-discovery',
		variation,
		cta_name: UPSELL_ID,
		cta_size: 'regular',
	};
}

/**
 * The preference the banner's dismissal writes. The server reads the same key in
 * AI_Launchpad_Agent_Teaser::DISMISSED_PREFERENCE.
 */
const AGENT_TEASER_DISMISSED_PREFERENCE = 'agent-discovery-site-setup-dismissed';

/**
 * The request that stores the banner's dismissal. Without its own key, the DIFM default would hide
 * that offer instead.
 *
 * @param now - The dismissal time.
 * @return The apiFetch options.
 */
export function agentTeaserDismissalRequest( now: Date ) {
	return dismissalRequest( now, AGENT_TEASER_DISMISSED_PREFERENCE );
}
