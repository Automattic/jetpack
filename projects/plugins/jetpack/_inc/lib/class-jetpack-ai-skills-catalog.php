<?php
/**
 * The AI Hub's skill catalog, read from the WordPress.com agent-skills API and cached.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Status;
use Automattic\Jetpack\Status\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Fetches and caches the skill index and skill bodies.
 */
class Jetpack_AI_Skills_Catalog {

	/**
	 * The skill catalog's API on WordPress.com.
	 *
	 * @var string
	 */
	const API_BASE = 'https://public-api.wordpress.com/wpcom/v2/agent-skills';

	/**
	 * Site transient holding the index, shared across a network. Bump the suffix when its shape changes.
	 *
	 * @var string
	 */
	const INDEX_TRANSIENT = 'jetpack_ai_skills_index_v6';

	/**
	 * Site transient holding the last index that loaded, served while a refresh fails.
	 *
	 * @var string
	 */
	const LAST_GOOD_TRANSIENT = self::INDEX_TRANSIENT . '_last_good';

	/**
	 * Site transient prefix for one skill's body.
	 *
	 * @var string
	 */
	const BODY_TRANSIENT_PREFIX = 'jetpack_ai_skill_body_v2_';

	/**
	 * How long a successful fetch is kept.
	 *
	 * @var int
	 */
	const CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * How long a failed fetch is kept, so a down catalog isn't retried on every load.
	 *
	 * @var int
	 */
	const FAILURE_CACHE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * How long the last index that loaded is kept for a failed refresh.
	 *
	 * @var int
	 */
	const LAST_GOOD_TTL = WEEK_IN_SECONDS;

	/**
	 * Marks a cached body fetch that failed.
	 *
	 * @var string
	 */
	const UNAVAILABLE = 'unavailable';

	/**
	 * The skills that apply to this site's host, without bodies.
	 *
	 * @return array {
	 *     @type array[] $categories Each with `slug` and `name`, in catalog order.
	 *     @type array[] $skills     Each with `slug`, `title`, `description`, `humanDescription`, `summary`,
	 *                               `prerequisites`, `tryPrompt` and `categories` (slugs).
	 *     @type string  $failure    Only when the fetch failed and no list loaded before: why, for Tracks.
	 * }
	 */
	public static function get_index() {
		$cached = self::get_cached_index();
		if ( null !== $cached ) {
			return $cached;
		}

		$last_good = self::get_last_good_index();

		// WordPress.com sites (Simple and Atomic) get `wpcom` skills, self-hosted sites `jetpack` ones.
		$index = self::fetch_index( ( new Host() )->is_wpcom_platform() ? 'wpcom' : 'jetpack' );
		if ( is_wp_error( $index ) ) {
			if ( ! $last_good['skills'] ) {
				$last_good['failure'] = $index->get_error_code();
			}
			set_site_transient( self::INDEX_TRANSIENT, $last_good, self::FAILURE_CACHE_TTL );
			return $last_good;
		}

		set_site_transient( self::INDEX_TRANSIENT, $index, self::CACHE_TTL );
		set_site_transient( self::LAST_GOOD_TRANSIENT, $index, self::LAST_GOOD_TTL );

		return $index;
	}

	/**
	 * The index without asking the catalog: the cached one, or in Offline Mode the last that loaded.
	 *
	 * @return array|null The index, or null when the catalog has to be asked.
	 */
	public static function get_cached_index() {
		$cached = get_site_transient( self::INDEX_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		// Offline Mode sends nothing out, and caches nothing, so leaving it fetches at once.
		return ( new Status() )->is_offline_mode() ? self::get_last_good_index() : null;
	}

	/**
	 * The last index that loaded, or an empty one.
	 *
	 * @return array
	 */
	private static function get_last_good_index() {
		$last_good = get_site_transient( self::LAST_GOOD_TRANSIENT );
		return is_array( $last_good ) ? $last_good : self::empty_index();
	}

	/**
	 * One skill's instructions, as plain text.
	 *
	 * @param string $slug The skill's slug.
	 * @return string|WP_Error The body, or an error when the skill is unknown or the fetch failed.
	 */
	public static function get_body( $slug ) {
		// Only skills in the index, so callers can't make the site fetch or cache arbitrary paths.
		if ( ! in_array( $slug, wp_list_pluck( self::get_index()['skills'], 'slug' ), true ) ) {
			return new WP_Error( 'jetpack_ai_skill_not_found', __( 'Skill not found.', 'jetpack' ), array( 'status' => 404 ) );
		}

		$transient = self::BODY_TRANSIENT_PREFIX . $slug;
		$cached    = get_site_transient( $transient );
		if ( is_string( $cached ) && self::UNAVAILABLE !== $cached ) {
			return $cached;
		}

		$offline = ( new Status() )->is_offline_mode();
		$body    = self::UNAVAILABLE === $cached || $offline ? null : self::fetch_body( $slug );
		if ( null === $body ) {
			if ( false === $cached && ! $offline ) {
				set_site_transient( $transient, self::UNAVAILABLE, self::FAILURE_CACHE_TTL );
			}
			return new WP_Error( 'jetpack_ai_skill_unavailable', __( 'The skill’s instructions could not be loaded.', 'jetpack' ), array( 'status' => 502 ) );
		}

		set_site_transient( $transient, $body, self::CACHE_TTL );
		return $body;
	}

	/**
	 * The index's shape with nothing in it.
	 *
	 * @return array
	 */
	private static function empty_index() {
		return array(
			'categories' => array(),
			'skills'     => array(),
		);
	}

	/**
	 * Fetch the index from the catalog: the skills that apply to one host.
	 *
	 * @param string $host `jetpack` or `wpcom`.
	 * @return array|WP_Error The index, or an error whose code says why the fetch failed.
	 */
	private static function fetch_index( $host ) {
		$response = self::request( '', array( 'applies_to' => $host ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		// No skills means the host filter no longer matches, not an empty catalog: retry soon.
		if ( empty( $response['skills'] ) || ! is_array( $response['skills'] ) ) {
			return new WP_Error( 'no_skills' );
		}

		$categories = array();
		foreach ( (array) ( $response['categories'] ?? array() ) as $category ) {
			$slug = is_array( $category ) ? sanitize_title( $category['slug'] ?? '' ) : '';
			if ( '' !== $slug ) {
				$categories[ $slug ] = array(
					'slug' => $slug,
					'name' => self::to_text( $category['name'] ?? '' ),
				);
			}
		}

		$skills = array();
		foreach ( $response['skills'] as $skill ) {
			if ( ! is_array( $skill ) ) {
				continue;
			}
			$slug  = sanitize_title( $skill['slug'] ?? '' );
			$title = self::to_text( $skill['title'] ?? '' );
			if ( '' === $slug || '' === $title ) {
				continue;
			}

			$skills[] = array(
				'slug'             => $slug,
				'title'            => $title,
				'description'      => self::to_text( $skill['description'] ?? '' ),
				'humanDescription' => self::to_text( $skill['human_description'] ?? '' ),
				'summary'          => self::to_text( $skill['summary'] ?? '' ),
				'prerequisites'    => self::to_text( $skill['prerequisites'] ?? '' ),
				'tryPrompt'        => self::to_text( $skill['try_prompt'] ?? '' ),
				'categories'       => array_values( array_filter( array_map( 'sanitize_title', (array) ( $skill['categories'] ?? array() ) ) ) ),
			);
		}

		// Every skill was skipped, so try again soon.
		if ( ! $skills ) {
			return new WP_Error( 'invalid_skills' );
		}

		return array(
			'categories' => array_values( $categories ),
			'skills'     => $skills,
		);
	}

	/**
	 * Fetch one skill's body from the catalog.
	 *
	 * @param string $slug The skill's slug.
	 * @return string|null The body, in markdown, or null when the request failed.
	 */
	private static function fetch_body( $slug ) {
		$skill = self::request( '/' . rawurlencode( $slug ), array() );
		if ( is_wp_error( $skill ) || empty( $skill['instructions'] ) || ! is_string( $skill['instructions'] ) ) {
			return null;
		}
		return trim( $skill['instructions'] );
	}

	/**
	 * GET a catalog route and decode its JSON.
	 *
	 * @param string $path  Route under the catalog's API base.
	 * @param array  $query Query args.
	 * @return array|WP_Error The decoded object, or an error: `request_failed`, `http_<status>` or `bad_response`.
	 */
	private static function request( $path, $query ) {
		$response = wp_remote_get( add_query_arg( $query, self::API_BASE . $path ), array( 'timeout' => 5 ) );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'request_failed' );
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			return new WP_Error( 'http_' . $status );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $body ) ? $body : new WP_Error( 'bad_response' );
	}

	/**
	 * A catalog string as plain text: tags stripped, entities decoded. Keeps non-breaking spaces, which stop one-word last lines.
	 *
	 * @param mixed $value The catalog's value.
	 * @return string
	 */
	private static function to_text( $value ) {
		return is_string( $value ) ? trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) ) : '';
	}
}
