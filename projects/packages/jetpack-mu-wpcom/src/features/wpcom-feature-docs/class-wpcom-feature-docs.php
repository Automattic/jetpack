<?php
/**
 * Sends My Jetpack's feature documentation links on WordPress.com sites to WordPress.com support.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom;

/**
 * Answers the `jetpack_my_jetpack_feature_docs_url` filter of My Jetpack with WordPress.com support pages.
 */
class WPCOM_Feature_Docs {

	/**
	 * The WordPress.com support page for each My Jetpack feature slug.
	 *
	 * Features left out, such as Boost and Jetpack CRM, have no page of their own and keep Jetpack's link.
	 *
	 * @var array<string, string>
	 */
	const DOCS = array(
		'activity-log'      => 'https://wordpress.com/support/activity/',
		'anti-spam'         => 'https://wordpress.com/support/protect-from-spam/',
		'backup'            => 'https://wordpress.com/support/restore/',
		'blaze'             => 'https://wordpress.com/support/promote-a-post/',
		'jetpack-ai'        => 'https://wordpress.com/support/wordpress-editor/blocks/ai-assistant-block/',
		'jetpack-forms'     => 'https://wordpress.com/support/wordpress-editor/blocks/form-block/',
		'monetize'          => 'https://wordpress.com/support/monetize-your-site/',
		'newsletter'        => 'https://wordpress.com/support/newsletter/',
		'podcast'           => 'https://wordpress.com/support/audio/podcast/',
		'protect-dashboard' => 'https://wordpress.com/support/jetpack-scan/',
		'search'            => 'https://wordpress.com/support/jetpack/jetpack-search/',
		'seo'               => 'https://wordpress.com/support/seo/seo-tools/',
		'social'            => 'https://wordpress.com/support/post-automatically-to-social-media/',
		'stats'             => 'https://wordpress.com/support/stats/',
		'videopress'        => 'https://wordpress.com/support/videopress/',
	);

	/**
	 * Send a feature's documentation link to WordPress.com support when it has a page there.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $docs_url The documentation URL of the feature, Jetpack's by default.
	 * @param string $slug     The My Jetpack feature slug.
	 * @return string
	 */
	public static function filter_docs_url( $docs_url, $slug ) {
		return self::DOCS[ $slug ] ?? $docs_url;
	}
}
