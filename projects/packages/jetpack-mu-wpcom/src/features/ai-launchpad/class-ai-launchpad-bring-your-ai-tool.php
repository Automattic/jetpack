<?php
/**
 * AI Launchpad: the "Bring your AI tool" experiment.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Assigns free sites to the experiment that opens the wizard on a "Guide me" or "Build with AI" choice.
 */
class AI_Launchpad_Bring_Your_AI_Tool {

	/**
	 * The ExPlat experiment.
	 */
	const EXPERIMENT = 'wpcom_ai_launchpad_bring_your_ai_tool_202611_v2';

	/**
	 * The variation that opens the wizard on the setup choice. The other variation, `control`, opens on the goals.
	 */
	const TREATMENT = 'bring_your_ai_tool';

	/**
	 * The user's variation, or null for a user the experiment is not for.
	 *
	 * Only an administrator of a Free Simple site is assigned. Every other check runs first, so an
	 * ineligible user never enters the experiment.
	 *
	 * @return string|null
	 */
	public static function get_variation() {
		if ( ! current_user_can( 'manage_options' ) || ! jetpack_mu_wpcom_is_free_site() ) {
			return null;
		}

		/**
		 * Overrides the "Bring your AI tool" experiment assignment on the Site Setup page, for testing.
		 *
		 * The eligibility checks still apply; only the assignment is replaced.
		 *
		 * @param bool|null $override True to force the treatment, false to force control, or null to ask ExPlat.
		 */
		$override = apply_filters( 'wpcom_ai_launchpad_bring_your_ai_tool_override_is_treatment', null );
		if ( null !== $override ) {
			return $override ? self::TREATMENT : 'control';
		}

		if ( ! function_exists( '\ExPlat\assign_current_user' ) ) {
			return null;
		}

		return \ExPlat\assign_current_user( self::EXPERIMENT );
	}
}
