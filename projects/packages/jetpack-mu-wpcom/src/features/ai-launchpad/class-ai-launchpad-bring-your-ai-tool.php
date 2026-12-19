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
	 * When the experiment ends and every eligible English user gets the treatment: 2026-12-22 00:00:00 UTC.
	 */
	const TREATMENT_FOR_ALL_FROM = 1797897600;

	/**
	 * The user's variation, or null for a user the experiment is not for.
	 *
	 * Only an administrator of a Free Simple site is assigned. Eligibility is checked first, then the override
	 * filter. From TREATMENT_FOR_ALL_FROM, an English user gets the treatment without ExPlat; anyone else gets null.
	 *
	 * @param int|null $now Unix time to compare with TREATMENT_FOR_ALL_FROM. Defaults to time().
	 * @return string|null
	 */
	public static function get_variation( $now = null ) {
		if ( ! current_user_can( 'manage_options' ) || ! wpcom_site_has_free_plan() ) {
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

		if ( ( null === $now ? time() : $now ) >= self::TREATMENT_FOR_ALL_FROM ) {
			// Matches ExPlat's English targeting, which compares the language before any region.
			return 'en' === strtolower( preg_split( '/[\-_]/', (string) get_user_locale() )[0] ) ? self::TREATMENT : null;
		}

		if ( ! function_exists( '\ExPlat\assign_current_user' ) ) {
			return null;
		}

		return \ExPlat\assign_current_user( self::EXPERIMENT );
	}
}
