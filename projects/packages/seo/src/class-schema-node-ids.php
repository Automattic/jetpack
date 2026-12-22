<?php
/**
 * Stable Schema.org node `@id` helpers.
 *
 * Site-level nodes (Organization, WebSite, …) and page nodes (Article) live
 * together in one `@graph` and cross-reference each other by `@id`. Those `@id`s
 * must be stable URIs — the same across every page of the site — so references
 * resolve and search engines can de-duplicate the entities. Centralizing them
 * here keeps every node builder agreeing on the exact same strings.
 *
 * @package automattic/jetpack-seo-package
 */

namespace Automattic\Jetpack\SEO;

/**
 * Builds the canonical `@id` URIs used across the schema graph.
 */
class Schema_Node_Ids {

	/**
	 * `@id` for the site-level Organization node.
	 *
	 * Anchored to the site root with a stable fragment, e.g.
	 * `https://example.com/#organization`, so the Article `publisher`
	 * reference resolves to the same entity on every page.
	 *
	 * @return string
	 */
	public static function organization() {
		return self::site_anchor( 'organization' );
	}

	/**
	 * `@id` for the site-level WebSite node.
	 *
	 * @return string
	 */
	public static function website() {
		return self::site_anchor( 'website' );
	}

	/**
	 * `@id` for the site-level Person node — the person a personal site represents
	 * (its publisher / main entity), distinct from a per-author Person node.
	 *
	 * Uses the saved identifier when omitted. An empty one falls back to the admin
	 * email's public Gravatar profile, then to a site-root fragment.
	 *
	 * @param string|null $identifier  Custom identifier URL, or null to use the saved setting.
	 * @param bool        $look_up_now Ask Gravatar right away when nothing is known yet.
	 *
	 * @return string
	 */
	public static function site_person( $identifier = null, $look_up_now = false ) {
		if ( null === $identifier ) {
			$identifier = Schema_Settings::get_person()['identifier'];
		}
		$saved = Schema_Settings::sanitize_url_list( array( $identifier ) )[0] ?? '';
		if ( '' !== $saved ) {
			return $saved;
		}
		$gravatar = Gravatar_Identifier::url( $look_up_now );
		return '' !== $gravatar ? $gravatar : self::site_root_person();
	}

	/**
	 * The site-root Person `@id`, used when neither a saved identifier nor a Gravatar profile applies.
	 *
	 * @return string
	 */
	public static function site_root_person() {
		return self::site_anchor( 'person' );
	}

	/**
	 * `@id` for an author's Person node.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $user_nicename User nicename.
	 * @return string
	 */
	public static function person( $user_id, $user_nicename ) {
		return self::author_anchor( $user_id, $user_nicename, 'person' );
	}

	/**
	 * `@id` for an author's ProfilePage node.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $user_nicename User nicename.
	 * @return string
	 */
	public static function profile_page( $user_id, $user_nicename ) {
		return self::author_anchor( $user_id, $user_nicename, 'profilepage' );
	}

	/**
	 * Build a stable site-root `@id` from a fragment name.
	 *
	 * @param string $fragment Fragment identifier (without the leading `#`).
	 * @return string
	 */
	private static function site_anchor( $fragment ) {
		// home_url( '/' ) is the canonical site root and already carries a trailing
		// slash, giving fragments like `https://example.com/#organization`.
		return home_url( '/' ) . '#' . $fragment;
	}

	/**
	 * Build a stable author-archive `@id` from a fragment name.
	 *
	 * @param int    $user_id       User ID.
	 * @param string $user_nicename User nicename.
	 * @param string $fragment      Fragment identifier (without the leading `#`).
	 * @return string
	 */
	private static function author_anchor( $user_id, $user_nicename, $fragment ) {
		return get_author_posts_url( (int) $user_id, $user_nicename ) . '#' . $fragment;
	}
}
