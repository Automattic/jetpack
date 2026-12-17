import { __ } from '@wordpress/i18n';
import logo from './social-logo.tsx';

/**
 * Get the Social pricing table shared by My Jetpack and the Social dashboard.
 *
 * @return Social plans and features.
 */
export function getSocialConfig() {
	return {
		title: __( 'Publish once. Share everywhere.', 'jetpack-components' ),
		logo,
		bundle: 'complete',
		features: [
			{
				name: __(
					'Automatically share your posts and products on social media',
					'jetpack-components'
				),
				free: { included: true },
				paid: { included: true },
				bundle: { included: true, label: __( 'All Social features', 'jetpack-components' ) },
			},
			{
				name: __( 'Post to multiple channels at once', 'jetpack-components' ),
				free: { included: true },
				paid: { included: true },
				bundle: {
					included: true,
					label: __( 'Detailed stats and insights', 'jetpack-components' ),
				},
			},
			{
				name: __( 'Manage all of your channels from a single hub', 'jetpack-components' ),
				free: { included: true },
				paid: { included: true },
				bundle: {
					included: true,
					label: __( 'AI-powered writing and image generation', 'jetpack-components' ),
				},
			},
			{
				name: __( 'Scheduled posts', 'jetpack-components' ),
				tooltipInfo: __(
					'Schedule your social media posts to publish at optimal times.',
					'jetpack-components'
				),
				free: { included: true },
				paid: { included: true },
				bundle: { included: true, label: __( 'Instant site search', 'jetpack-components' ) },
			},
			{
				name: __( 'Share to 8 social networks', 'jetpack-components' ),
				tooltipInfo: __(
					'Share to Facebook, Instagram, Threads, Bluesky, LinkedIn, Mastodon, Tumblr, and Nextdoor.',
					'jetpack-components'
				),
				free: { included: true },
				paid: { included: true },
				bundle: {
					included: true,
					label: __( 'Real-time backups and one-click restores', 'jetpack-components' ),
				},
			},
			{
				name: __( 'Recycle content', 'jetpack-components' ),
				tooltipInfo: __(
					'Repurpose, reuse or republish already published content.',
					'jetpack-components'
				),
				free: { included: true },
				paid: { included: true },
				bundle: {
					included: true,
					label: __( 'Malware scanning and security protection', 'jetpack-components' ),
				},
			},
			{
				name: __( 'Automatically generate images for posts', 'jetpack-components' ),
				tooltipInfo: __(
					'Automatically create custom images, saving you hours of tedious work.',
					'jetpack-components'
				),
				free: { included: false },
				paid: { included: true },
				bundle: {
					included: true,
					label: __( 'Spam filtering for comments and forms', 'jetpack-components' ),
				},
			},
			{
				name: __( 'Upload custom images or videos with your posts', 'jetpack-components' ),
				free: { included: false },
				paid: { included: true },
				bundle: {
					included: true,
					label: __( 'Site performance and SEO optimization', 'jetpack-components' ),
				},
			},
			{
				name: __( 'Priority support', 'jetpack-components' ),
				free: { included: false },
				paid: { included: true },
				bundle: {
					included: true,
					label: __( 'Video hosting (1TB, ad-free)', 'jetpack-components' ),
				},
			},
			{
				name: __( 'Create reusable message templates', 'jetpack-components' ),
				free: { included: false },
				paid: { included: true },
				bundle: { included: true, label: __( 'Priority support', 'jetpack-components' ) },
			},
			{
				name: __( 'Customize each post per network', 'jetpack-components' ),
				free: { included: false },
				paid: { included: true },
				bundle: { included: false, label: '' },
			},
		],
		tiers: {
			free: {
				name: __( 'Free', 'jetpack-components' ),
				cta: __( 'Start for Free', 'jetpack-components' ),
			},
			paid: {
				name: 'Social',
				cta: __( 'Get Social', 'jetpack-components' ),
			},
			bundle: {
				name: 'Complete',
				/* translators: Complete is the name of the bundle. */
				cta: __( 'Get Complete', 'jetpack-components' ),
			},
		},
	};
}
