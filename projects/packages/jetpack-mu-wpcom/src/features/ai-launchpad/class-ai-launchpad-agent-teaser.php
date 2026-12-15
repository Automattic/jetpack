<?php
/**
 * AI Launchpad: the WordPress Agent teaser banner's offer.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Decides whether the Site Setup page shows the WordPress Agent teaser banner, and gives it its data.
 *
 * The experiment and the upgrade link belong to WPCOM_Agent_Teaser, which loads only for
 * WordPress.com users where the Agents Manager is present, while Site Setup loads on every host.
 * Without it there is no offer.
 */
class AI_Launchpad_Agent_Teaser {

	/**
	 * The Calypso preference the banner's dismissal writes.
	 */
	const DISMISSED_PREFERENCE = 'agent-discovery-site-setup-dismissed';

	/**
	 * Where the upgrade starts, for the upgrade link's `source`.
	 */
	const SOURCE_SITE_SETUP = 'agent-discovery-site-setup';

	/**
	 * The offer for the current user, or null when the banner must not show.
	 *
	 * The user is assigned to the experiment only after every other check passes, so a user who
	 * dismissed the banner never enters it.
	 *
	 * @return array{variation:string,image_url:string,upgrade_url:string,video_url:string,tour_url:string}|null
	 */
	public static function get_offer() {
		// Not autoloaded: the classmap would load the teaser where Jetpack_Mu_Wpcom::load_wpcom_user_features() leaves it out.
		if ( ! class_exists( 'WPCOM_Agent_Teaser', false ) ) {
			return null;
		}

		if ( AI_Launchpad_Difm_Offer::is_dismissed( self::DISMISSED_PREFERENCE ) || ! WPCOM_Agent_Teaser::is_treatment() ) {
			return null;
		}

		$content = WPCOM_Agent_Teaser::get_content();

		return array(
			'variation'   => WPCOM_Agent_Teaser::TREATMENT,
			'image_url'   => $content['poster_url'],
			'upgrade_url' => WPCOM_Agent_Teaser::get_upgrade_url(
				self::SOURCE_SITE_SETUP,
				WPCOM_Agent_Teaser::get_site_editor_return_url(),
				admin_url( 'admin.php?page=' . \Automattic\Jetpack\Jetpack_Mu_Wpcom\AI_Launchpad::MENU_SLUG )
			),
			'video_url'   => $content['video_url'],
			'tour_url'    => $content['tour_url'],
		);
	}
}
