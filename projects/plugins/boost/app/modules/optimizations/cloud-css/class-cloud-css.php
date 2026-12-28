<?php

namespace Automattic\Jetpack_Boost\Modules\Optimizations\Cloud_CSS;

use Automattic\Jetpack\Boost_Core\Lib\Boost_API;
use Automattic\Jetpack_Boost\Contracts\Changes_Output_After_Activation;
use Automattic\Jetpack_Boost\Contracts\Feature;
use Automattic\Jetpack_Boost\Contracts\Has_Activate;
use Automattic\Jetpack_Boost\Contracts\Needs_To_Be_Ready;
use Automattic\Jetpack_Boost\Contracts\Needs_Website_To_Be_Public;
use Automattic\Jetpack_Boost\Contracts\Optimization;
use Automattic\Jetpack_Boost\Lib\Cornerstone\Cornerstone_Utils;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Critical_CSS_Invalidator;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Critical_CSS_State;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Critical_CSS_Storage;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Display_Critical_CSS;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Generator;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Regenerate;
use Automattic\Jetpack_Boost\Lib\Critical_CSS\Source_Providers\Source_Providers;
use Automattic\Jetpack_Boost\Lib\Environment_Change_Detector;
use Automattic\Jetpack_Boost\Lib\Premium_Features;
use Automattic\Jetpack_Boost\REST_API\Contracts\Has_Always_Available_Endpoints;
use Automattic\Jetpack_Boost\REST_API\Endpoints\Update_Cloud_CSS;

class Cloud_CSS implements Feature, Has_Activate, Has_Always_Available_Endpoints, Changes_Output_After_Activation, Optimization, Needs_To_Be_Ready, Needs_Website_To_Be_Public {

	/** User has requested regeneration manually or through activating the module. */
	const REGENERATE_REASON_USER_REQUEST = 'user_request';

	/** A post was updated/created. */
	const REGENERATE_REASON_SAVE_POST = 'save_post';

	/** A cornerstone page or the list of cornerstone pages was updated. */
	const REGENERATE_REASON_CORNERSTONE_UPDATE = 'cornerstone_update';

	/** Existing critical CSS invalidated because of a significant change, e.g. Theme changed. */
	const REGENERATE_REASON_INVALIDATED = 'invalidated';

	/** Requesting a regeneration because the previous request had failed and this is a followup attempt to regenerate Critical CSS. */
	const REGENERATE_REASON_FOLLOWUP = 'followup';

	const STYLE_REGENERATION_HOOK = 'jetpack_boost_cloud_css_style_regeneration';

	/**
	 * Critical CSS storage class instance.
	 *
	 * @var Critical_CSS_Storage
	 */
	protected $storage;

	/**
	 * Critical CSS Provider Paths.
	 *
	 * @var Source_Providers
	 */
	protected $paths;

	public function __construct() {
		$this->storage = new Critical_CSS_Storage();
		$this->paths   = new Source_Providers();
	}

	public function setup() {
		add_action( 'wp', array( $this, 'display_critical_css' ) );
		add_action( 'save_post', array( $this, 'handle_save_post' ), 10, 2 );
		add_action( 'save_post', array( $this, 'handle_style_save' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'handle_template_reset' ), 10, 2 );
		add_action( 'transition_post_status', array( $this, 'handle_template_unpublish' ), 10, 3 );
		add_action( self::STYLE_REGENERATION_HOOK, array( $this, 'regenerate_after_style_save' ) );
		add_action( 'jetpack_boost_critical_css_invalidated', array( $this, 'handle_critical_css_invalidated' ) );
		add_filter( 'jetpack_boost_total_problem_count', array( $this, 'update_total_problem_count' ) );

		Generator::init();
		Critical_CSS_Invalidator::init();
		Cloud_CSS_Followup::init();

		return true;
	}

	public static function activate() {
		( new Regenerate() )->start();
	}

	/**
	 * Check if the module is ready and already serving critical CSS.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return ( new Critical_CSS_State() )->is_generated();
	}

	/**
	 * Get the action names that will be triggered when the module is ready and serving critical CSS.
	 *
	 * @return string[]
	 */
	public static function get_change_output_action_names() {
		return array( 'jetpack_boost_critical_css_invalidated', 'jetpack_boost_critical_css_generated' );
	}

	public static function is_available() {
		return true === Premium_Features::has_feature( Premium_Features::CLOUD_CSS );
	}

	public static function get_slug() {
		return 'cloud_css';
	}

	public function get_always_available_endpoints() {
		return array(
			new Update_Cloud_CSS(),
		);
	}

	public function display_critical_css() {

		// Don't look for Critical CSS in the dashboard.
		if ( is_admin() ) {
			return;
		}

		// Don't show Critical CSS in customizer previews.
		if ( is_customize_preview() ) {
			return;
		}

		// Don't display Critical CSS, if current page load is by the Critical CSS generator.
		if ( Generator::is_generating_critical_css() ) {
			return;
		}

		// Get the Critical CSS to show.
		$critical_css = $this->paths->get_current_request_css();
		if ( ! $critical_css ) {
			$keys    = $this->paths->get_current_request_css_keys();
			$pending = ( new Critical_CSS_State() )->has_pending_provider( $keys );

			// If Cloud CSS is still generating and the user is logged in, render the status information in a comment.
			if ( $pending && is_user_logged_in() ) {
				$display = new Display_Critical_CSS( '/* ' . __( 'Jetpack Boost is currently generating critical css for this page', 'jetpack-boost' ) . ' */' );
				add_action( 'wp_head', array( $display, 'display_critical_css' ), Display_Critical_CSS::HEAD_PRIORITY );
			}
			return;
		}

		$display = new Display_Critical_CSS( $critical_css, $this->paths->get_current_critical_css_key() );
		$display->register_hooks();
	}

	/**
	 * Create a Cloud CSS requests for provider groups.
	 *
	 * Initialize the Cloud CSS request. Provide $post parameter to limit generating to provider groups only associated
	 * with a specific post.
	 */
	public function generate_cloud_css( $reason, $providers = array() ) {
		$grouped_urls   = array();
		$grouped_ratios = array();

		foreach ( $providers as $source ) {
			$provider                    = $source['key'];
			$grouped_urls[ $provider ]   = $source['urls'];
			$grouped_ratios[ $provider ] = $source['success_ratio'];
		}

		// Send the request to the Cloud.
		$payload              = array(
			'providers'     => $grouped_urls,
			'successRatios' => $grouped_ratios,
		);
		$payload['requestId'] = md5(
			wp_json_encode(
				$payload,
				0 // phpcs:ignore Jetpack.Functions.JsonEncodeFlags.ZeroFound -- No `json_encode()` flags because this needs to match whatever is calculating the hash on the other end.
			) . time()
		);
		$payload['reason']    = $reason;
		return Boost_API::post( 'cloud-css', $payload );
	}

	/**
	 * Handle regeneration of Cloud CSS when a post is saved.
	 */
	public function handle_save_post( $post_id, $post ) {
		if ( ! $post || ! isset( $post->post_type ) || ! is_post_publicly_viewable( $post ) ) {
			return;
		}

		if ( Cornerstone_Utils::is_cornerstone_page( $post_id ) ) {
			$this->regenerate_cloud_css( self::REGENERATE_REASON_CORNERSTONE_UPDATE, $this->get_all_providers() );
			return;
		}

		// This checks against the latest providers list, not the list
		// stored in the database because newly added posts are always
		// included in the providers list that will be used to generate
		// the Cloud CSS.
		if ( $this->is_post_in_latest_providers_list( $post ) ) {
			$this->regenerate_cloud_css( self::REGENERATE_REASON_SAVE_POST, $this->get_all_providers( array( $post ) ) );
		}
	}

	/**
	 * Schedule a regeneration of every provider after a template or site-wide style is saved.
	 *
	 * @since $$next-version$$
	 *
	 * @param int      $post_id The ID of the saved post.
	 * @param \WP_Post $post    The saved post.
	 * @param bool     $update  Whether this is an update of an existing post.
	 * @return void
	 */
	public function handle_style_save( $post_id, $post, $update = true ) {
		if ( ! Environment_Change_Detector::is_site_style_save( $post, $update ) ) {
			return;
		}

		$this->schedule_style_regeneration();
	}

	/**
	 * Treat a template reset as a save, as Environment_Change_Detector::handle_template_reset() does.
	 *
	 * @since $$next-version$$
	 * @param int           $post_id The deleted post's ID.
	 * @param \WP_Post|null $post    The deleted post.
	 * @return void
	 */
	public function handle_template_reset( $post_id, $post = null ) {
		if ( $post instanceof \WP_Post && in_array( $post->post_type, Environment_Change_Detector::TEMPLATE_POST_TYPES, true ) ) {
			$this->handle_style_save( $post_id, $post );
		}
	}

	/**
	 * Treat trashing or unpublishing a template as a reset, as Environment_Change_Detector::handle_template_unpublish() does.
	 *
	 * @since $$next-version$$
	 * @param string   $new_status The post's new status.
	 * @param string   $old_status The post's previous status.
	 * @param \WP_Post $post       The post.
	 * @return void
	 */
	public function handle_template_unpublish( $new_status, $old_status, $post ) {
		if ( Environment_Change_Detector::is_template_unpublish( $new_status, $old_status, $post ) ) {
			$this->schedule_style_regeneration();
		}
	}

	/**
	 * Schedule a regeneration of every provider five minutes from now, replacing any already scheduled.
	 *
	 * @return void
	 */
	private function schedule_style_regeneration() {
		// One Site Editor save writes several of these posts, so wait for the last.
		wp_clear_scheduled_hook( self::STYLE_REGENERATION_HOOK );
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::STYLE_REGENERATION_HOOK );
	}

	/**
	 * Regenerate every provider, serving the current Cloud CSS until the new one arrives.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public function regenerate_after_style_save() {
		// Boost Cloud batches `save_post` requests for hours but runs this one promptly.
		$this->regenerate_cloud_css( self::REGENERATE_REASON_INVALIDATED, $this->get_all_providers() );
		Cloud_CSS_Followup::schedule();
	}

	public function regenerate_cloud_css( $reason, $providers ) {
		$result = $this->generate_cloud_css( $reason, $providers );
		if ( is_wp_error( $result ) ) {
			// Some connection errors, such as `tokens_locked`, have no message.
			// The dashboard recognizes `http_request_failed` and shows its own notice.
			$code    = $result->get_error_code();
			$message = 'http_request_failed' === $code ? $code : $result->get_error_message();
			$state   = new Critical_CSS_State();
			$state->set_error( $message ? $message : $code )->save();

			// Follow-ups also run through here, so any refused request is retried hourly until the cloud accepts.
			Cloud_CSS_Followup::schedule();
		} elseif ( in_array( $reason, array( self::REGENERATE_REASON_USER_REQUEST, self::REGENERATE_REASON_INVALIDATED, self::REGENERATE_REASON_CORNERSTONE_UPDATE ), true ) ) {
			// These send every current provider, so a pending style regeneration is redundant. A follow-up resends only the stored ones.
			wp_clear_scheduled_hook( self::STYLE_REGENERATION_HOOK );
		}
		return $result;
	}

	/**
	 * Check if the post is in the latest providers list.
	 *
	 * @param int|\WP_Post $post The post to check.
	 *
	 * @return bool
	 */
	public function is_post_in_latest_providers_list( $post ) {
		$post_link = get_permalink( $post );
		$providers = $this->get_all_providers();

		foreach ( $providers as $provider ) {
			if ( in_array( $post_link, $provider['urls'], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Called when stored Critical CSS has been invalidated. Triggers a new Cloud CSS request.
	 */
	public function handle_critical_css_invalidated() {
		$this->regenerate_cloud_css( self::REGENERATE_REASON_INVALIDATED, $this->get_all_providers() );
		Cloud_CSS_Followup::schedule();
	}

	public function get_all_providers( $context_posts = array() ) {
		$source_providers = new Source_Providers();
		return $source_providers->get_provider_sources( $context_posts );
	}

	public function get_existing_sources() {
		$state = new Critical_CSS_State();
		$data  = $state->get();
		if ( ! empty( $data['providers'] ) ) {
			$providers = $data['providers'];
		} else {
			$providers = $this->get_all_providers();
		}

		return $providers;
	}

	/**
	 * Updates the total problem count for Boost if something's
	 * wrong with Cloud CSS.
	 *
	 * @param int $count The current problem count.
	 *
	 * @return int
	 */
	public function update_total_problem_count( $count ) {
		return ( new Critical_CSS_State() )->has_errors() ? ++$count : $count;
	}
}
