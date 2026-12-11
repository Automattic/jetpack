import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import { buildEmailPostsSubscriptionBody } from './subscription-request-body.ts';

describe( 'buildEmailPostsSubscriptionBody', () => {
	it( 'includes post_id when subscribing on a post', () => {
		assert.deepEqual(
			buildEmailPostsSubscriptionBody(
				{ type: 'subscribe', value: true, trackSource: 'verbum-subscription-modal' },
				42
			),
			{
				track_source: 'verbum-subscription-modal',
				post_id: 42,
			}
		);

		assert.deepEqual(
			buildEmailPostsSubscriptionBody(
				{ type: 'subscribe', value: true, trackSource: 'verbum-toggle' },
				'99'
			),
			{
				track_source: 'verbum-toggle',
				post_id: 99,
			}
		);
	} );

	it( 'omits post_id when post ID is missing, zero, or invalid', () => {
		for ( const invalidId of [ undefined, '', 0, '0', -3, 'abc', 1.5 ] ) {
			assert.deepEqual(
				buildEmailPostsSubscriptionBody(
					{ type: 'subscribe', value: true, trackSource: 'verbum-toggle' },
					invalidId
				),
				{
					track_source: 'verbum-toggle',
				}
			);
		}
	} );

	it( 'omits post_id when unsubscribing', () => {
		assert.deepEqual(
			buildEmailPostsSubscriptionBody(
				{ type: 'subscribe', value: false, trackSource: 'verbum-toggle' },
				42
			),
			{
				track_source: 'verbum-toggle',
			}
		);
	} );

	it( 'returns delivery_frequency and track_source for frequency updates', () => {
		assert.deepEqual(
			buildEmailPostsSubscriptionBody(
				{ type: 'frequency', value: 'weekly', trackSource: 'verbum-toggle' },
				42
			),
			{
				delivery_frequency: 'weekly',
				track_source: 'verbum-toggle',
			}
		);
	} );
} );
