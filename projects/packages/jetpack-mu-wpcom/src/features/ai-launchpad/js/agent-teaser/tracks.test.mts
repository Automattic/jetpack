import assert from 'node:assert/strict';
import { test } from 'node:test';
import { agentTeaserBannerTracksProps, agentTeaserDismissalRequest } from './tracks.ts';

test( 'banner events carry the agent discovery props, in order', () => {
	assert.deepEqual( Object.entries( agentTeaserBannerTracksProps( 'wp_agent_promotion' ) ), [
		[ 'upsell_id', 'site-setup-agent-discovery' ],
		[ 'upsell_feature_id', 'agent-discovery' ],
		[ 'variation', 'wp_agent_promotion' ],
		[ 'cta_name', 'site-setup-agent-discovery' ],
		[ 'cta_size', 'regular' ],
	] );
} );

test( 'dismissal writes the agent banner preference, never the DIFM one', () => {
	const request = agentTeaserDismissalRequest( new Date( '2026-12-16T10:00:00.000Z' ) );
	assert.deepEqual( request.data, {
		calypso_preferences: { 'agent-discovery-site-setup-dismissed': '2026-12-16T10:00:00.000Z' },
	} );
} );
