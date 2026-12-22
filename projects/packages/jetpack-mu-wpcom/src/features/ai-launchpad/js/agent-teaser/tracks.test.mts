import assert from 'node:assert/strict';
import { test } from 'node:test';
import { dismissalRequest } from '../difm-offer/tracks.ts';
import { AGENT_TEASER_DISMISSED_PREFERENCE } from './tracks.ts';

test( 'dismissal writes the agent banner preference, never the DIFM one', () => {
	const request = dismissalRequest(
		new Date( '2026-12-16T10:00:00.000Z' ),
		AGENT_TEASER_DISMISSED_PREFERENCE
	);
	assert.deepEqual( request.data, {
		calypso_preferences: { 'agent-discovery-site-setup-dismissed': '2026-12-16T10:00:00.000Z' },
	} );
} );
