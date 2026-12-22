<?php
/**
 * AI Launchpad shared helpers used by more than one class.
 *
 * @package automattic/jetpack-mu-wpcom
 */

if ( ! function_exists( 'wpcom_ai_launchpad_remap_task_id' ) ) {
	/**
	 * Normalizes a persisted task id onto the task the AI Launchpad actually renders.
	 *
	 * Some catalog tasks are broken or meaningless in this context, so their ids are replaced on
	 * read: `woo_launch_site` dead-ends in the WooCommerce onboarding list and never completes when
	 * the guided setup was skipped; `post_sharing_enabled` is born completed (the sharing module is
	 * active by default on wpcom); `design_selected` is born completed and `design_completed` has no
	 * wp-admin completion path, so both consolidate onto the actionable `site_theme_selected` task.
	 * Catalog `id_map` twins are the same underlying task under two names, so each pair collapses
	 * onto the one the menu still offers. The prompt no longer offers any of these ids, so this only
	 * catches stray AI emissions and outputs persisted before the replacement.
	 *
	 * @param string $task_id A task id from the persisted AI output.
	 * @return string The task id to render (and listen/skip) instead.
	 */
	function wpcom_ai_launchpad_remap_task_id( $task_id ) {
		$remap = array(
			'woo_launch_site'                 => 'site_launched',
			'post_sharing_enabled'            => 'connect_social_media',
			'design_selected'                 => 'site_theme_selected',
			'design_completed'                => 'site_theme_selected',
			// id_map twins, keyed dropped => kept.
			'drive_traffic'                   => 'connect_social_media',
			'first_post_published_newsletter' => 'first_post_published',
			'link_in_bio_launched'            => 'site_launched',
			'videopress_launched'             => 'site_launched',
			'subscribers_added'               => 'import_subscribers',
		);

		return $remap[ $task_id ] ?? $task_id;
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_resolve_goal' ) ) {
	/**
	 * The site's goal, resolved once for every path that behaves differently because of it.
	 *
	 * The wizard option wins: it is the user's own choice, written by the server. `payload.inferred.goal`
	 * is only what the prompt asked the model to echo back, so anything keyed off it can be driven by a
	 * wrong echo — enforcement (update_tailored() drops the tasks the goal forbids) and shape
	 * (get_current_tasks() leads a sell site with the store sequence) alike. Read and write must agree on
	 * one authority, or a newsletter site can have every commerce task stripped at PUT and still be told
	 * to install WooCommerce at GET.
	 *
	 * The payload is the fallback and only covers one race: the wizard PUT is fire-and-forget in
	 * wizard/wizard.tsx, so the tailor can land before the option is written. The output schema
	 * has already validated the payload's goal against the same six slugs.
	 *
	 * @param array $payload The AI output payload — the persisted one on read, the incoming one at PUT.
	 * @return string The goal slug, or '' when neither source holds one.
	 */
	function wpcom_ai_launchpad_resolve_goal( $payload ) {
		$wizard = get_option( 'wpcom_ai_launchpad_wizard' );
		if ( is_array( $wizard ) && isset( $wizard['goal'] ) && is_string( $wizard['goal'] ) && '' !== $wizard['goal'] ) {
			return $wizard['goal'];
		}

		$inferred = is_array( $payload ) && isset( $payload['inferred'] ) && is_array( $payload['inferred'] )
			? $payload['inferred']
			: array();

		return isset( $inferred['goal'] ) && is_string( $inferred['goal'] ) ? $inferred['goal'] : '';
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_to_simple_plugins_path' ) ) {
	/**
	 * On Simple sites, rewrite a wp-admin plugins-screen CTA to a plugins screen the site has.
	 *
	 * Simple has no core `plugins.php` list or `plugin-install.php`, so the CTA goes to Add Plugins at
	 * `plugins.php?page=wpcom-install-plugin`, searching for the plugin when a slug is given (the
	 * `plugin-install.php` redirect drops the query). With the Default interface and the Marketplace tab off, it
	 * goes to that plugin's Calypso page, or the plugins list. Non-plugin paths and Atomic pass through.
	 *
	 * Shared rather than private to AI_Launchpad_REST because both task sources need it and each resolves its
	 * CTA in a different place: the catalog's path is rewritten as build_tasks() enriches it, while a registry
	 * task resolves its own `calypso_path` and returns before that point, so it has to apply the rewrite
	 * itself. Two implementations would be one host check away from disagreeing.
	 *
	 * @param string|null $path        The resolved CTA path.
	 * @param string      $plugin_slug Optional plugin slug to search for, or deep-link to on Calypso.
	 * @return string|null
	 */
	function wpcom_ai_launchpad_to_simple_plugins_path( $path, $plugin_slug = '' ) {
		if ( ! ( defined( 'IS_WPCOM' ) && IS_WPCOM ) || ! is_string( $path ) ) {
			return $path;
		}

		if ( false === strpos( $path, 'plugins.php' ) && false === strpos( $path, 'plugin-install.php' ) ) {
			return $path;
		}

		$uses_wp_admin = function_exists( 'wpcom_launchpad_should_use_wp_admin_link' )
			? wpcom_launchpad_should_use_wp_admin_link()
			: 'wp-admin' === get_option( 'wpcom_admin_interface' );

		$has_add_plugins_screen = function_exists( 'wpcom_marketplace_tab_enabled' ) && wpcom_marketplace_tab_enabled();

		if ( ! $uses_wp_admin && ! $has_add_plugins_screen ) {
			$slug_segment = '' !== $plugin_slug ? rawurlencode( $plugin_slug ) . '/' : '';
			return '/plugins/' . $slug_segment . rawurlencode( wpcom_get_site_slug() );
		}

		$args = array( 'page' => 'wpcom-install-plugin' );
		if ( '' !== $plugin_slug ) {
			$args['s']    = rawurlencode( $plugin_slug );
			$args['tab']  = 'search';
			$args['type'] = 'term';
		}

		return add_query_arg( $args, admin_url( 'plugins.php' ) );
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_tracks_context' ) ) {
	/**
	 * The shared analytics context merged into every AI Launchpad Tracks event, mirroring the
	 * client-side context in `js/lib/tracks.ts`. Values are null until the corresponding data
	 * exists. Only model-inferred fields are included — never the user's raw title/description
	 * (`brand_name` echoes them near-verbatim and is excluded).
	 *
	 * @param string[]|null $rendered_task_ids The rendered task ids, when the caller has them.
	 * @return array The context props.
	 */
	function wpcom_ai_launchpad_tracks_context( $rendered_task_ids = null ) {
		$ai_output = get_option( 'wpcom_ai_launchpad_ai_output' );
		$inferred  = array();
		if ( is_array( $ai_output ) && isset( $ai_output['payload']['inferred'] ) && is_array( $ai_output['payload']['inferred'] ) ) {
			$inferred = $ai_output['payload']['inferred'];
		}

		$string_or_null = static function ( $value ) {
			return is_string( $value ) && '' !== trim( $value ) ? $value : null;
		};

		$goal = $string_or_null( $inferred['goal'] ?? null );
		if ( null === $goal ) {
			$wizard = get_option( 'wpcom_ai_launchpad_wizard' );
			$goal   = is_array( $wizard ) ? $string_or_null( $wizard['goal'] ?? null ) : null;
		}

		return array(
			'goal'           => $goal,
			'niche'          => $string_or_null( $inferred['niche'] ?? null ),
			'theme_category' => $string_or_null( $inferred['theme_category'] ?? null ),
			'vibe'           => $string_or_null( $inferred['vibe'] ?? null ),
			'audience'       => $string_or_null( $inferred['audience'] ?? null ),
			'rendered_list'  => is_array( $rendered_task_ids ) ? wp_json_encode( array_values( $rendered_task_ids ), JSON_UNESCAPED_SLASHES ) : null,
			'inferred_goal'  => $string_or_null( $inferred['inferred_goal'] ?? null ),
		);
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_is_test' ) ) {
	/**
	 * Whether this request comes from a development or test environment.
	 *
	 * Environment-based, never user-based. The AI property standard keeps `is_test` and
	 * `is_a11n` independently filterable, so an Automattician working on a production site is
	 * a11n but not test. The standard also lists a set of internal Atomic client IDs, which is
	 * deliberately not implemented here: the reference implementation
	 * (packages/agents-manager, is_dev_mode()) gates that clause behind AT_PROXIED_REQUEST,
	 * which would make this user-based again, and ungated it would risk reporting real Atomic
	 * sites as tests. Automattician sessions on real test sites are covered by is_a11n instead.
	 *
	 * @return bool
	 */
	function wpcom_ai_launchpad_is_test() {
		$host = wp_parse_url( get_site_url(), PHP_URL_HOST );

		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}

		$host = strtolower( $host );

		if ( 'localhost' === $host ) {
			return true;
		}

		foreach ( array( '.jurassic.tube', '.jurassic.ninja' ) as $suffix ) {
			if ( substr( $host, - strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_is_a11n' ) ) {
	/**
	 * Whether an Automattician is acting on this site.
	 *
	 * Mirrors the platform split used elsewhere in the package: on Simple the platform's own
	 * is_automattician() is authoritative, and on Atomic the a8c proxy is what identifies us.
	 * Both branches fail closed when their primitive is missing.
	 *
	 * Records who is acting, not who owns the site — an Automattician working on a customer's
	 * site is a11n, a customer working on an a8c-owned site is not.
	 *
	 * @return bool
	 */
	function wpcom_ai_launchpad_is_a11n() {
		if ( ( new \Automattic\Jetpack\Status\Host() )->is_wpcom_simple() ) {
			return function_exists( 'is_automattician' ) && (bool) is_automattician();
		}

		return \Automattic\Jetpack\Constants::is_true( 'AT_PROXIED_REQUEST' );
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_standard_props' ) ) {
	/**
	 * The AI standard Tracks properties, merged into every AI Launchpad event by both
	 * recorders — the server one below and the client one in `js/lib/tracks.ts`, which reads
	 * this same array from the page's `window.wpcomAiLaunchpadTracks` global.
	 *
	 * Every value is a string or an int, never null: the standard requires the string "none"
	 * for a missing value, because null breaks group-by aggregations downstream.
	 *
	 * @return array The standard props.
	 */
	function wpcom_ai_launchpad_standard_props() {
		$ai_output = get_option( 'wpcom_ai_launchpad_ai_output' );

		$string_or_none = static function ( $value ) {
			return is_string( $value ) && '' !== $value ? $value : 'none';
		};

		$source        = $string_or_none( is_array( $ai_output ) ? ( $ai_output['source'] ?? null ) : null );
		$ai_session_id = $string_or_none( is_array( $ai_output ) ? ( $ai_output['ai_session_id'] ?? null ) : null );

		// Redundant with $source by construction. The standard requires it and cross-product AI
		// dashboards group by it, so it is derived here rather than stored a second time.
		$outcome = 'none';
		if ( 'ai' === $source ) {
			$outcome = 'success';
		} elseif ( 'fallback' === $source ) {
			$outcome = 'error';
		}

		return array(
			'channel'       => 'web',
			'surface'       => 'dashboard',
			// The Site Setup page's own $pagenow, hardcoded rather than read live: the two
			// server-fired events fire inside REST requests, where $pagenow is index.php, and
			// the two recorders have to report the same screen for the same user.
			'screen'        => 'admin.php',
			'ref'           => 'ai_launchpad',
			'site_type'     => ( new \Automattic\Jetpack\Status\Host() )->is_wpcom_simple() ? 'simple' : 'atomic',
			'agent_name'    => 'ai_launchpad',
			'agent_version' => \Automattic\Jetpack\Jetpack_Mu_Wpcom::PACKAGE_VERSION,
			// Stringified rather than left as PHP bools: http_build_query() (both PHP Tracks
			// clients end in one) renders a bool as "1"/"0", while the client recorder's
			// encodeURIComponent() renders it as "true"/"false" — the same logical value would
			// reach Tracks differently depending on which recorder fired it. The literal strings
			// 'true'/'false' are what the Fieldguide standard documents and the only
			// representation both encoders pass through unchanged.
			'is_test'       => wpcom_ai_launchpad_is_test() ? 'true' : 'false',
			'is_a11n'       => wpcom_ai_launchpad_is_a11n() ? 'true' : 'false',
			// Explicit rather than left to the Tracks super prop: on the client the super prop
			// is missing on about one page-view fire in twenty, which understates every
			// per-site rate that uses `viewed` as its denominator.
			'blog_id'       => (int) get_wpcom_blog_id(),
			'source'        => $source,
			'outcome'       => $outcome,
			'ai_session_id' => $ai_session_id,
			// The goal a signup flow declared, which preselects the wizard goal when it is a goal slug.
			'site_intent'   => $string_or_none( get_option( 'site_intent' ) ),
		);
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_shape_tracks_identity' ) ) {
	/**
	 * Reduces a Tracks client identity to the two fields the browser is allowed to see.
	 *
	 * The client helper also returns an email address, a blog id and a locale. Only the id and
	 * the login may reach a JS global, so this rebuilds the array rather than unsetting keys —
	 * a field added to the helper later cannot leak through by default.
	 *
	 * @param mixed $identity The raw identity from Jetpack_Tracks_Client, or false.
	 * @return array|null The id and login, or null when the identity is unusable.
	 */
	function wpcom_ai_launchpad_shape_tracks_identity( $identity ) {
		if ( ! is_array( $identity ) || empty( $identity['userid'] ) || empty( $identity['username'] ) ) {
			return null;
		}

		return array(
			'userid'   => (int) $identity['userid'],
			'username' => (string) $identity['username'],
		);
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_tracks_identity' ) ) {
	/**
	 * The Tracks user identity the client recorder pushes as `identifyUser`, on Atomic only.
	 *
	 * On Simple, wpcom's stats.php already pushes identifyUser for every admin page load. On
	 * Atomic nothing does, so without this the client events would land anonymous. The local
	 * user id is not usable there — Tracks wants the connected WordPress.com identity.
	 *
	 * Returns only the id and the login: the Tracks client helper also hands back an email
	 * address, which must not reach a JS global.
	 *
	 * @return array|null The identity, or null on Simple / when no connected user is available.
	 */
	function wpcom_ai_launchpad_tracks_identity() {
		if ( ( new \Automattic\Jetpack\Status\Host() )->is_wpcom_simple() ) {
			return null;
		}

		if ( ! class_exists( 'Jetpack_Tracks_Client' ) ) {
			return null;
		}

		return wpcom_ai_launchpad_shape_tracks_identity( \Jetpack_Tracks_Client::get_connected_user_tracks_identity() );
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_record_tracks_event' ) ) {
	/**
	 * Records an AI Launchpad Tracks event server-side, merging three layers before it is sent:
	 *
	 * 1. `wpcom_ai_launchpad_standard_props()` — the AI standard props shared with the client
	 *    recorder. Applied first and never dropped: "none" and "false" are values, not gaps.
	 * 2. `wpcom_ai_launchpad_tracks_context( $rendered_task_ids )` — the feature-specific
	 *    context (goal, niche, rendered list, …). Its null-valued keys are filtered out here
	 *    (mirroring the client recorder) rather than reaching Tracks as literal "null" strings,
	 *    so an unset context value is simply absent, unlike an unset standard prop.
	 * 3. `$props`, the call site's own properties, which win over both of the above.
	 *
	 * @param string        $event_name        The Tracks event name, already feature-prefixed.
	 * @param array         $props             Event properties. No PII: task IDs are fine, free text is not.
	 * @param string[]|null $rendered_task_ids The rendered task ids, when the caller has them.
	 * @return void
	 */
	function wpcom_ai_launchpad_record_tracks_event( $event_name, $props = array(), $rendered_task_ids = null ) {
		$context = array_merge( wpcom_ai_launchpad_tracks_context( $rendered_task_ids ), $props );

		// Null-valued context props are omitted, mirroring the client recorder: the Tracks
		// pipeline would otherwise record them as literal "null" strings.
		$context = array_filter(
			$context,
			static function ( $value ) {
				return null !== $value;
			}
		);

		// Merged outside that filter, and first, so the standard props are never dropped
		// (`is_test: 'false'` is a value, not a gap) and a call site still wins over both.
		$props = array_merge( wpcom_ai_launchpad_standard_props(), $context );

		/**
		 * Fires for every server-side AI Launchpad analytics event, before it is sent to
		 * Tracks. Exists as an observation seam (tests hook it; neither Tracks client is
		 * loaded in the unit-test environment).
		 *
		 * @param string $event_name The Tracks event name.
		 * @param array  $props      The merged event properties.
		 */
		do_action( 'wpcom_ai_launchpad_tracks_event', $event_name, $props );

		if ( function_exists( '\Automattic\Jetpack\Jetpack_Mu_Wpcom\Common\wpcom_record_tracks_event' ) ) {
			\Automattic\Jetpack\Jetpack_Mu_Wpcom\Common\wpcom_record_tracks_event( $event_name, $props );
		}
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_get_ai_task_ids' ) ) {
	/**
	 * The AI-selected task IDs from the `wpcom_ai_launchpad_ai_output` option, remapped
	 * onto the ids the launchpad renders so listeners and skip validation see the same
	 * ids as the task cards.
	 *
	 * @return string[] Task IDs, empty when the option is unset or malformed.
	 */
	function wpcom_ai_launchpad_get_ai_task_ids() {
		$ai_output = get_option( 'wpcom_ai_launchpad_ai_output' );
		if ( ! is_array( $ai_output ) || ! isset( $ai_output['payload'] ) || ! is_array( $ai_output['payload'] ) ) {
			return array();
		}
		$payload = $ai_output['payload'];

		$task_ids = array();
		if ( isset( $payload['tasks'] ) && is_array( $payload['tasks'] ) ) {
			foreach ( $payload['tasks'] as $task ) {
				if ( is_array( $task ) && isset( $task['id'] ) && is_string( $task['id'] ) ) {
					$task_ids[] = wpcom_ai_launchpad_remap_task_id( $task['id'] );
				}
			}
		}

		$task_ids = array_values( array_unique( $task_ids ) );

		// Sell sites render a Choose-a-theme task unless their list was tailored for an AI-built site (see
		// AI_Launchpad_REST::get_current_tasks), so the switch_theme listener and skip validation must count it
		// even when the AI did not pick one — and even when a partial write left the payload with an inferred
		// goal but no task list. Resolved through the shared helpers so this mirror cannot disagree with the list.
		if ( 'sell' === wpcom_ai_launchpad_resolve_goal( $payload ) && ! wpcom_ai_launchpad_is_list_ai_built() && ! in_array( 'site_theme_selected', $task_ids, true ) ) {
			$task_ids[] = 'site_theme_selected';
		}

		return $task_ids;
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_site_locale' ) ) {
	/**
	 * The site's own language, as opposed to the language the current request is being read in.
	 *
	 * `get_locale()` is not it on WordPress.com Simple: there the locale follows the logged-in user
	 * through wp-admin and the REST calls it makes, so a French site read by an Italian admin reports
	 * Italian — and the pages we create, plus the language the AI is told to write in, would follow
	 * the reader instead of the site. `get_blog_lang_code()` is the blog's own `lang_id` setting.
	 * Same resolution the coming-soon page already uses for the same reason.
	 *
	 * @return string A WordPress locale, or a WordPress.com language code on Simple.
	 */
	function wpcom_ai_launchpad_site_locale() {
		if ( function_exists( 'get_blog_lang_code' ) ) {
			$code = get_blog_lang_code();
			// Empty when the blog has no language set; fall through to the request's own.
			if ( is_string( $code ) && '' !== $code ) {
				return $code;
			}
		}

		return get_locale();
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_in_site_language' ) ) {
	/**
	 * Runs a callback with translations switched to the site language.
	 *
	 * Requests from wp-admin, its REST calls included, translate into the admin user's language. Copy
	 * that ends up in the site's own posts and pages is public content and follows the site language.
	 *
	 * A site language WordPress cannot load — the pack is missing or mid-install — falls back to
	 * English rather than to whatever the reader happens to use, which would publish one admin's
	 * language onto a site that does not speak it, and give the next admin a different page.
	 *
	 * @param callable $callback The callback to run.
	 * @return mixed The callback's return value.
	 */
	function wpcom_ai_launchpad_in_site_language( $callback ) {
		$site_locale = wpcom_ai_launchpad_site_locale();
		$switched    = false;

		if ( $site_locale !== determine_locale() ) {
			// en_US is always switchable, so the fallback cannot fail in turn.
			$switched = switch_to_locale( $site_locale ) || switch_to_locale( 'en_US' );
		}

		try {
			return $callback();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_site_copy' ) ) {
	/**
	 * The copy the client writes into the site's posts and pages, in the site language.
	 *
	 * The `fallback_*` templates take the site name as their `%s`; the client fills it in.
	 *
	 * @return array<string, string|string[]>
	 */
	function wpcom_ai_launchpad_site_copy() {
		return wpcom_ai_launchpad_in_site_language(
			static function () {
				return array(
					'about_page_title'            => _x( 'About', 'page title', 'jetpack-mu-wpcom' ),
					'contact_page_title'          => _x( 'Contact', 'page title', 'jetpack-mu-wpcom' ),
					'contact_page_heading'        => __( 'Get in touch', 'jetpack-mu-wpcom' ),
					'contact_form_name_label'     => __( 'Name', 'jetpack-mu-wpcom' ),
					'contact_form_email_label'    => __( 'Email', 'jetpack-mu-wpcom' ),
					'contact_form_message_label'  => __( 'Message', 'jetpack-mu-wpcom' ),
					'events_page_title'           => _x( 'Events', 'page title', 'jetpack-mu-wpcom' ),
					'events_page_heading'         => __( 'Upcoming events', 'jetpack-mu-wpcom' ),
					'event_name_placeholder'      => __( 'Event name', 'jetpack-mu-wpcom' ),
					'event_details_placeholder'   => __( 'Date, time, and place', 'jetpack-mu-wpcom' ),
					'video_page_title'            => _x( 'Videos', 'page title', 'jetpack-mu-wpcom' ),
					'video_page_heading'          => _x( 'Watch', 'video page heading', 'jetpack-mu-wpcom' ),
					'gallery_page_title'          => _x( 'Gallery', 'page title', 'jetpack-mu-wpcom' ),
					'gallery_page_heading'        => _x( 'Take a look', 'gallery page heading', 'jetpack-mu-wpcom' ),
					'portfolio_piece_placeholder' => __( 'What this project was, who it was for, and what you did.', 'jetpack-mu-wpcom' ),
					'fallback_site_name'          => _x( 'your new site', 'stands in for a blank site name', 'jetpack-mu-wpcom' ),
					/* translators: %s: the site name. */
					'fallback_post_title'         => __( 'Getting started with %s', 'jetpack-mu-wpcom' ),
					/* translators: %s: the site name. */
					'fallback_post_subtitle'      => __( 'Introduce %s to your readers.', 'jetpack-mu-wpcom' ),
					'fallback_post_paragraphs'    => array(
						/* translators: %s: the site name. */
						__( 'This is the first post on %s. It marks the starting point of something new, and there is plenty more to come.', 'jetpack-mu-wpcom' ),
						__( 'Thanks for being here at the very beginning. Stay tuned for what comes next.', 'jetpack-mu-wpcom' ),
					),
					'fallback_about_paragraphs'   => array(
						/* translators: %s: the site name. */
						__( 'This is where the story of %s begins. Use this page to share who is behind the site and what it is all about.', 'jetpack-mu-wpcom' ),
						__( 'Tell visitors how it started, what they can expect to find here, and where it is headed next.', 'jetpack-mu-wpcom' ),
					),
				);
			}
		);
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_builder_spec' ) ) {
	/**
	 * The site spec the user confirmed in the AI Website Builder chat, or null when there is none.
	 *
	 * The option holds a JSON string or an array; a spec without a siteType is just the builder's defaults.
	 *
	 * @return array|null
	 */
	function wpcom_ai_launchpad_builder_spec() {
		// The option can grow large with editor state, and one request reads it several times.
		static $cache = array(
			'raw'  => null,
			'spec' => null,
		);

		$raw = get_option( 'big_sky_site_metadata' );
		if ( null !== $cache['raw'] && $raw === $cache['raw'] ) {
			return $cache['spec'];
		}

		$spec = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $spec ) || empty( $spec['siteType'] ) || ! is_string( $spec['siteType'] ) ) {
			$spec = null;
		}

		$cache = array(
			'raw'  => $raw,
			'spec' => $spec,
		);
		return $spec;
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_is_ai_built' ) ) {
	/**
	 * Whether the user confirmed a site spec in the AI Website Builder chat, which hides the tasks the builder already did.
	 *
	 * @return bool
	 */
	function wpcom_ai_launchpad_is_ai_built() {
		return null !== wpcom_ai_launchpad_builder_spec();
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_goal_from_builder_spec' ) ) {
	/**
	 * Maps a builder spec to a wizard goal slug.
	 *
	 * @param array $spec The builder spec.
	 * @return string One of sell, write, portfolio, educate or build.
	 */
	function wpcom_ai_launchpad_goal_from_builder_spec( $spec ) {
		$type = isset( $spec['siteType'] ) && is_string( $spec['siteType'] ) ? $spec['siteType'] : '';

		// Features arrive as a list of names or as a name => enabled map.
		$features = array();
		if ( isset( $spec['siteFeatures'] ) && is_array( $spec['siteFeatures'] ) ) {
			foreach ( $spec['siteFeatures'] as $key => $value ) {
				if ( is_int( $key ) && is_string( $value ) ) {
					$features[] = $value;
				} elseif ( is_string( $key ) && $value ) {
					$features[] = $key;
				}
			}
		}
		$goals = isset( $spec['siteGoals'] ) && is_array( $spec['siteGoals'] ) ? $spec['siteGoals'] : array();

		if (
			'store' === $type
			|| in_array( 'sell_physical_goods', $features, true )
			|| in_array( 'sell_services', $features, true )
			|| in_array( 'sell_services', $goals, true )
		) {
			return 'sell';
		}
		if ( in_array( $type, array( 'blog', 'news', 'personal' ), true ) ) {
			return 'write';
		}
		if ( in_array( $type, array( 'portfolio', 'photography', 'art', 'music', 'fashion' ), true ) ) {
			return 'portfolio';
		}
		if ( 'education' === $type ) {
			return 'educate';
		}
		return 'build';
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_builder_input' ) ) {
	/**
	 * The wizard input inferred from the builder spec, or null when the site is not AI-built.
	 *
	 * @return array|null An array with goal, site_name and description.
	 */
	function wpcom_ai_launchpad_builder_input() {
		$spec = wpcom_ai_launchpad_builder_spec();
		if ( null === $spec ) {
			return null;
		}

		$lines = array();
		if ( ! empty( $spec['siteDescription'] ) && is_string( $spec['siteDescription'] ) ) {
			$lines[] = $spec['siteDescription'];
		}
		if ( ! empty( $spec['topic'] ) && is_string( $spec['topic'] ) && 'General' !== $spec['topic'] ) {
			$lines[] = 'Topic: ' . $spec['topic'];
		}
		if ( ! empty( $spec['siteGoals'] ) && is_array( $spec['siteGoals'] ) ) {
			$goals = array_filter( $spec['siteGoals'], 'is_string' );
			if ( $goals ) {
				$lines[] = 'Goals: ' . implode( '; ', $goals );
			}
		}

		$description = trim( implode( "\n", $lines ) );
		// The spec always has a siteType, so an AI-built site never falls back to the wizard.
		if ( '' === $description ) {
			$title       = isset( $spec['siteTitle'] ) && is_string( $spec['siteTitle'] ) ? trim( $spec['siteTitle'] ) : '';
			$description = '' === $title ? $spec['siteType'] : $title . ' (' . $spec['siteType'] . ')';
		}
		$description = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, 1000, 'UTF-8' ) : substr( $description, 0, 1000 );

		$site_name = trim( wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
		if ( '' === $site_name && isset( $spec['siteTitle'] ) && is_string( $spec['siteTitle'] ) ) {
			$site_name = $spec['siteTitle'];
		}
		$site_name = function_exists( 'mb_substr' ) ? mb_substr( $site_name, 0, 200, 'UTF-8' ) : substr( $site_name, 0, 200 );

		return array(
			'goal'        => wpcom_ai_launchpad_goal_from_builder_spec( $spec ),
			'site_name'   => $site_name,
			'description' => $description,
		);
	}
}

if ( ! function_exists( 'wpcom_ai_launchpad_is_list_ai_built' ) ) {
	/**
	 * Whether the saved list was tailored for an AI-built site.
	 *
	 * Read from the list, not the live option, so a site marked later keeps the list it already has.
	 *
	 * @return bool
	 */
	function wpcom_ai_launchpad_is_list_ai_built() {
		$ai_output = get_option( 'wpcom_ai_launchpad_ai_output' );
		return is_array( $ai_output ) && ! empty( $ai_output['ai_built'] );
	}
}
