<?php
/**
 * Class WPCom_Themes_Mapper.
 * Responsible for mapping theme objects between WPCom and WPOrg formats.
 *
 * @package automattic/jetpack-mu-wpcom
 */

/**
 * Maps theme objects between WPCom and WPOrg formats.
 */
class WPCom_Themes_Mapper {

	/**
	 * Maps a WPCom theme subject to .org theme subjects.
	 */
	private const SUBJECT_MAP = array(
		'business'             => 'e-commerce',
		'store'                => 'e-commerce',
		'real-estate'          => 'e-commerce',
		'health-wellness'      => 'e-commerce',
		'restaurant'           => 'food-and-drink',
		'travel-lifestyle'     => 'holiday',
		'art-design'           => 'photography',
		'about'                => 'blog',
		'authors-writers'      => 'blog',
		'newsletter'           => 'news',
		'magazine'             => 'news',
		'music'                => 'portfolio',
		'fashion-beauty'       => 'e-commerce',
		'community-non-profit' => 'blog',
		'podcast'              => 'portfolio',
	);

	/**
	 * Maps a WPCom theme object to a WPOrg theme object.
	 *
	 * @param stdClass $wpcom_theme WPCom theme object.
	 *
	 * @return stdClass WPOrg theme object.
	 */
	public function map_wpcom_to_wporg( stdClass $wpcom_theme ): stdClass {
		$wp_theme      = wp_get_theme( $wpcom_theme->id );
		$current_theme = wp_get_theme();

		// A partner hosts its own demo, which may refuse to be framed, so it is opened rather than previewed.
		$is_externally_managed = 'managed-external' === ( $wpcom_theme->theme_type ?? '' );

		$theme                        = new stdClass();
		$theme->name                  = $wpcom_theme->name;
		$theme->slug                  = $wpcom_theme->id;
		$theme->is_externally_managed = $is_externally_managed;
		$theme->preview_url           = $is_externally_managed ? $wpcom_theme->demo_uri : add_query_arg(
			array(
				'demo'          => 'true',
				'iframe'        => 'true',
				'theme_preview' => 'true',
			),
			$wpcom_theme->demo_uri
		);
		if ( $is_externally_managed ) {
			// Only the single-theme endpoint carries the full-length screenshot.
			$theme->preview_screenshot_url = $wpcom_theme->screenshots[0] ?? $wpcom_theme->screenshot;
		}
		$theme->author         = array( 'display_name' => $wpcom_theme->author );
		$theme->screenshot_url = $wpcom_theme->screenshot;
		$theme->homepage       = "https://wordpress.com/theme/$wpcom_theme->id";
		$theme->description    = $wpcom_theme->description;

		// Some themes returned by the API do not have a download URI, but they are installable since they're managed by WP.com.
		// In those cases we generate a fake download url so that we can find the theme by download url even though it's not a real download link.
		$theme->download_link        = $wpcom_theme->id;
		$theme->is_commercial        = false;
		$theme->external_support_url = false;
		$theme->is_community         = false;
		$theme->compatible_wp        = true;
		$theme->compatible_php       = true;
		$theme->num_ratings          = 0;
		$theme->rating               = 0;
		$theme->requires             = '5.8';
		$theme->requires_php         = '7.4';
		$theme->active               = $wpcom_theme->id === $current_theme->get_stylesheet();
		$theme->installed            = $wp_theme->exists();
		$theme->block_theme          = $wpcom_theme->block_theme;
		$theme->version              = $wpcom_theme->version;
		$theme->creation_time        = $wpcom_theme->date_added;
		$theme->is_wpcom_theme       = true;
		$theme->tags                 = $this->build_theme_tags( $wpcom_theme );
		$theme->theme_tier           = $wpcom_theme->theme_tier->slug ?? null;
		$theme->is_retired           = $wpcom_theme->retired ?? false;
		// Where it lives on WordPress.com, such as `pub/twentytwentyfive`, which a Simple site activates.
		$theme->wpcom_stylesheet = $wpcom_theme->stylesheet ?? null;

		return $theme;
	}

	/**
	 * Creates an array of theme tags from a WPCom theme object.
	 *
	 * @param stdClass $theme WPCom theme object.
	 *
	 * @return string[] Theme tags.
	 */
	public function build_theme_tags( $theme ) {
		$tags = array();

		foreach ( $theme->taxonomies->theme_subject ?? array() as $subject ) {
			$tags[] = $this::SUBJECT_MAP[ $subject->slug ] ?? $subject->slug;
		}

		foreach ( (array) $theme->taxonomies as $taxonomy ) {
			foreach ( $taxonomy as $item ) {
				if ( isset( $item->slug ) ) {
					$tags[] = $item->slug;
				}
			}
		}

		return $tags;
	}
}
