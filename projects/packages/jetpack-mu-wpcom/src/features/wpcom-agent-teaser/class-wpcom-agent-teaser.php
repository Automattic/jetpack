<?php
/**
 * WordPress Agent teaser: shows Free sites in the experiment the agent's entry button and panel
 * in the block editor, with an upgrade prompt where the chat would be.
 *
 * It asks the Agents Manager for a bundle of its own, `gutenberg-teaser`, which holds no chat
 * code. The filters that turn the real agent on (`agents_manager_enabled_in_block_editor`,
 * `agents_manager_should_load`) stay false, so a missing or old bundle shows nothing.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Agents_Manager\Agents_Manager;

/**
 * Loads the WordPress Agent teaser for Free sites in the experiment.
 */
class WPCOM_Agent_Teaser {

	/**
	 * The ExPlat experiment, on ExPlat's `calypso` platform so the Dashboard can read it too.
	 */
	const EXPERIMENT = 'calypso_site_agent_discovery_free_202612_v1';

	/**
	 * The variation that sees the teaser. Any other is control.
	 */
	const TREATMENT = 'wp_agent_promotion';

	/**
	 * The Agents Manager bundle that renders the teaser.
	 */
	const VARIANT = 'gutenberg-teaser';

	/**
	 * Hides the agent's admin bar button until the teaser bundle mounts and removes it.
	 */
	const PENDING_BUTTON_CLASS = 'agents-manager-teaser-pending';

	/**
	 * The video the teaser plays, from the design.
	 */
	const VIDEO_URL = 'https://wordpress.com/wp-content/uploads/2026/10/ai-web-builder_final-compressed.mp4-1.mp4';

	/**
	 * The full tour the teaser links to, from the design.
	 */
	const TOUR_URL = 'https://www.youtube.com/watch?v=kkNxMbiA9iI';

	/**
	 * The query argument an upgrade's return link carries, for which the editor says the agent is ready.
	 */
	const READY_ARG = 'agent-ready';

	/**
	 * Whether each user is in the treatment on each site, once resolved in this request, keyed by blog and user ID.
	 *
	 * @var array<string, bool>
	 */
	private static array $is_treatment = array();

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_filter( 'agents_manager_variant', array( __CLASS__, 'filter_variant' ) );
		add_filter( 'jetpack_ai_sidebar_agents_manager_data', array( __CLASS__, 'add_inline_data' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'add_pending_button_style' ) );
		// After the Agents Manager's own nodes, which use the same priority.
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_button' ), 100 );
		add_filter( 'agents_manager_should_pre_render_sidebar', array( __CLASS__, 'filter_pre_render_sidebar' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'add_ready_notice' ) );
		add_filter( 'removable_query_args', array( __CLASS__, 'add_removable_query_arg' ) );
	}

	/**
	 * Whether the user is in the test group and sees the teaser. Resolved once per site and user in a request;
	 * every check runs before the assignment, so an ineligible user never enters the experiment.
	 *
	 * Calling this for an eligible user assigns them, which counts as exposure.
	 *
	 * @return bool
	 */
	public static function is_treatment(): bool {
		$key = get_current_blog_id() . ':' . get_current_user_id();

		self::$is_treatment[ $key ] ??= self::resolve_is_treatment();

		return self::$is_treatment[ $key ];
	}

	/**
	 * Resolves whether the user is in the treatment, as the override or ExPlat gives it.
	 *
	 * @return bool
	 */
	private static function resolve_is_treatment(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		/**
		 * Overrides the WordPress Agent teaser experiment assignment, for testing.
		 *
		 * Unlike the assignment, the override skips the language and site checks, so the teaser can be tested
		 * on a site with no plan data. Only an administrator is affected.
		 *
		 * @param bool|null $override True to force the treatment, false to force control, or null to check the language and site and ask ExPlat.
		 */
		$override = apply_filters( 'wpcom_agent_teaser_override_is_treatment', null );
		if ( null !== $override ) {
			return (bool) $override;
		}

		// The teaser's copy is in English only.
		if ( ! wpcom_is_english_user() || ! self::is_eligible_site() || ! function_exists( '\ExPlat\assign_current_user' ) ) {
			return false;
		}

		// ExPlat catches only \Exception, and an error must not break the page: it means not in the test group.
		try {
			return self::TREATMENT === \ExPlat\assign_current_user( self::EXPERIMENT );
		} catch ( \Throwable $e ) {
			// log2logstash() never throws.
			\Automattic\Jetpack\Jetpack_Mu_Wpcom::log2logstash(
				'atomic_agent_teaser',
				'explat_error',
				array(
					'class'   => get_class( $e ),
					'message' => $e->getMessage(),
				)
			);

			return false;
		}
	}

	/**
	 * Whether the site is one the experiment is for: a Free Simple site that can buy a plan, has never
	 * had the agent and uses a block theme.
	 *
	 * Fails closed when a helper is missing.
	 *
	 * @return bool
	 */
	private static function is_eligible_site(): bool {
		return self::is_free_site()
			// Staging and fully managed agency sites can't buy a plan.
			&& ! get_option( 'wpcom_is_staging_site' )
			&& ! is_fully_managed_agency_site()
			&& self::has_never_had_the_agent()
			// The agent does not appear in the editor on classic themes.
			&& wp_is_block_theme();
	}

	/**
	 * Whether the site is on the Free plan, from a purchase lookup that finished. A skipped lookup, as for the
	 * rest of a request after a cache lock timeout, returns an empty list, which would read as Free.
	 *
	 * @return bool
	 */
	private static function is_free_site(): bool {
		return wpcom_site_has_free_plan() && ! apply_filters( 'wpcom_simple_skip_purchase_lookup', false, get_current_blog_id() );
	}

	/**
	 * Whether the site has never had the agent. A Free site keeps the agent's sticker from a trial or a
	 * downgrade, and its owner already knows the agent.
	 *
	 * The agent's setting must also be on, as wpcom_is_wordpress_agent_enabled() reads it: a purchase adds
	 * the sticker but never turns the setting back on, so a site with it off would pay and get no agent.
	 *
	 * @return bool
	 */
	private static function has_never_had_the_agent(): bool {
		if ( ! function_exists( 'big_sky_is_enabled' ) ) {
			return false;
		}

		// @phan-suppress-next-line PhanUndeclaredFunction -- Provided by WPCOM's Big Sky mu-plugin; guarded above.
		return ! big_sky_is_enabled() && (bool) get_option( 'big_sky_enable', '1' );
	}

	/**
	 * Whether this request shows the teaser: a block editor screen the Agents Manager can load on, for a user
	 * in the treatment.
	 *
	 * @return bool
	 */
	private static function is_teaser_request() {
		return is_admin()
			// An older Agents Manager, loaded by another plugin, keeps these checks private.
			&& is_callable( array( Agents_Manager::class, 'passes_admin_checks' ) )
			&& Agents_Manager::passes_admin_checks()
			&& Agents_Manager::is_block_editor()
			&& self::is_treatment();
	}

	/**
	 * Asks the Agents Manager for the teaser bundle where it would load nothing.
	 *
	 * A variant that is already set is kept: the real agent, or another integration, is loading.
	 *
	 * @param string|null $variant The resolved variant, or null to not load.
	 * @return string|null
	 */
	public static function filter_variant( $variant ) {
		if ( null !== $variant || ! self::is_teaser_request() ) {
			return $variant;
		}

		return self::VARIANT;
	}

	/**
	 * Whether the Agents Manager is loading the teaser bundle on this request. Only a teaser request can, so
	 * any other stops before the variant is resolved again.
	 *
	 * @return bool
	 */
	private static function is_teaser_active() {
		return self::is_teaser_request() && self::VARIANT === Agents_Manager::get_active_variant();
	}

	/**
	 * Passes the teaser its upgrade, video, tour and poster links.
	 *
	 * @param array $inline_data Data encoded into `agentsManagerData`.
	 * @return array
	 */
	public static function add_inline_data( $inline_data ) {
		if ( ! is_array( $inline_data ) || ! self::is_teaser_active() ) {
			return $inline_data;
		}

		$return_url = self::get_editor_return_url();
		$content    = self::get_content();

		$inline_data['teaser'] = array(
			// The arm the teaser's Tracks events record.
			'variation'  => self::TREATMENT,
			// The agent opens its chat for `ai-open`, so the new customer lands in it.
			'upgradeUrl' => self::get_upgrade_url(
				'agent-discovery-editor',
				add_query_arg(
					array(
						'ai-open'       => 'true',
						self::READY_ARG => 'true',
					),
					$return_url
				),
				$return_url
			),
			'videoUrl'   => $content['video_url'],
			'tourUrl'    => $content['tour_url'],
			'posterUrl'  => $content['poster_url'],
		);

		return $inline_data;
	}

	/**
	 * Adds the agent's own button to the admin bar, hidden until the teaser bundle mounts and reveals it.
	 * The Agents Manager only adds it where the full app is on.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The WP_Admin_Bar instance.
	 */
	public static function add_admin_bar_button( $wp_admin_bar ) {
		if ( ! self::is_teaser_active() ) {
			return;
		}

		Agents_Manager::get_instance()->add_ai_chat_button( $wp_admin_bar );

		// Replaces the Agents Manager's `is-chat-visible`, which hides the button's label when the user's saved
		// chat state is open. That state belongs to their other sites.
		$wp_admin_bar->add_node(
			array(
				'id'   => 'agents-manager-ai-chat',
				'meta' => array( 'class' => self::PENDING_BUTTON_CLASS ),
			)
		);
	}

	/**
	 * Hides the agent's admin bar button while it has the pending class, so a teaser bundle that never
	 * loads leaves no button behind.
	 *
	 * Hooked to `admin_enqueue_scripts`, not added with the button: the admin bar's styles print in the
	 * page head, and `admin_bar_menu` fires later, in the body.
	 */
	public static function add_pending_button_style() {
		if ( ! self::is_teaser_active() ) {
			return;
		}

		// The Agents Manager's stylesheet, which loads even when its script fails, shows the button on narrow
		// screens with `display: block !important` on this chain of IDs. The same chain is needed to win.
		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar #wp-toolbar #wp-admin-bar-top-secondary #wp-admin-bar-agents-manager-ai-chat.' . self::PENDING_BUTTON_CLASS . ' { display: none !important; }'
		);
	}

	/**
	 * Stops the Agents Manager pre-drawing an open sidebar for the teaser bundle, which mounts no app to
	 * reconcile it. The Agents Manager draws it from the user's saved chat state, which belongs to their
	 * other sites.
	 *
	 * @param bool        $should_pre_render Whether to pre-render the open sidebar.
	 * @param string|null $variant           The active variant.
	 * @return bool
	 */
	public static function filter_pre_render_sidebar( $should_pre_render, $variant = null ) {
		return self::VARIANT === $variant ? false : $should_pre_render;
	}

	/**
	 * Tells a customer back from an upgrade that the agent is on, with the editor's own snackbar.
	 */
	public static function add_ready_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice.
		if ( ! isset( $_GET[ self::READY_ARG ] ) || ! wpcom_is_wordpress_agent_enabled() ) {
			return;
		}

		wp_add_inline_script(
			'wp-notices',
			sprintf(
				'wp.data.dispatch( "core/notices" ).createSuccessNotice( %s, { type: "snackbar" } );',
				wp_json_encode( __( 'The WordPress Agent is ready on your site.', 'jetpack-mu-wpcom' ), JSON_HEX_TAG | JSON_HEX_AMP )
			)
		);
	}

	/**
	 * Has WordPress take the notice's argument off the address, so a reload does not show the notice again.
	 *
	 * @param string[] $args The query arguments WordPress removes from the address.
	 * @return string[]
	 */
	public static function add_removable_query_arg( $args ) {
		$args[] = self::READY_ARG;

		return $args;
	}

	/**
	 * The link that starts an upgrade for the agent: the plans step, then checkout, then `$redirect_to`.
	 *
	 * @param string $source      Where the upgrade starts: `agent-discovery-` and the surface.
	 * @param string $redirect_to Where to land after checkout.
	 * @param string $cancel_to   Where to go back to when the upgrade is abandoned.
	 * @return string
	 */
	public static function get_upgrade_url( string $source, string $redirect_to, string $cancel_to ): string {
		return add_query_arg(
			array(
				'siteSlug'    => rawurlencode( wpcom_get_site_slug() ),
				'feature'     => 'big-sky',
				'source'      => rawurlencode( $source ),
				'redirect_to' => rawurlencode( $redirect_to ),
				'cancel_to'   => rawurlencode( $cancel_to ),
			),
			'https://wordpress.com/setup/plan-upgrade'
		);
	}

	/**
	 * The Site Editor with the agent open: where an upgrade started outside the editor lands. The same link as
	 * the paid plans' AI Editor menu item: the edit canvas in easy mode, on the static front page if there is one.
	 *
	 * @return string
	 */
	public static function get_site_editor_return_url(): string {
		$query_args    = array( 'canvas' => 'edit' );
		$front_page_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $front_page_id > 0 ) {
			$query_args['p'] = '/page/' . $front_page_id;
		}

		$query_args['easy-mode']       = 'true';
		$query_args['ai-open']         = 'true';
		$query_args[ self::READY_ARG ] = 'true';

		return add_query_arg( array_map( 'rawurlencode', $query_args ), admin_url( 'site-editor.php' ) );
	}

	/**
	 * The teaser's video, full tour and poster links.
	 *
	 * @return array{video_url: string, tour_url: string, poster_url: string}
	 */
	public static function get_content(): array {
		return array(
			'video_url'  => self::VIDEO_URL,
			'tour_url'   => self::TOUR_URL,
			'poster_url' => plugins_url( 'images/agent-teaser-poster.webp', __FILE__ ),
		);
	}

	/**
	 * The editor URL an upgrade from the teaser comes back to.
	 *
	 * A new post comes back to its own edit screen: the new-post screen would start another draft.
	 *
	 * @return string
	 */
	private static function get_editor_return_url() {
		global $pagenow, $post;

		if ( 'post-new.php' === $pagenow && $post instanceof WP_Post ) {
			$edit_link = get_edit_post_link( $post->ID, 'raw' );
			if ( $edit_link ) {
				return $edit_link;
			}
		}

		return wpcom_expiry_notices_current_url();
	}
}

WPCOM_Agent_Teaser::init();
