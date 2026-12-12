<?php
/**
 * Stats in the WordPress admin bar.
 *
 * @package automattic/jetpack-stats-admin
 */

namespace Automattic\Jetpack\Stats_Admin;

use Automattic\Jetpack\Assets;
use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use Automattic\Jetpack\Stats\Options as Stats_Options;
use Automattic\Jetpack\Status\Host;

/**
 * Adds the views chart and a Stats link to the admin bar.
 */
class Admin_Bar {
	/**
	 * The admin bar charts WordPress.com draws, at 1x and 2x.
	 *
	 * @var string[]
	 */
	const CHARTS = array( 'admin-bar-hours-scale', 'admin-bar-hours-scale-2x' );

	/**
	 * The admin-post.php action that serves a chart.
	 *
	 * @var string
	 */
	const CHART_ACTION = 'jetpack_stats_admin_bar_chart';

	/**
	 * How long, in seconds, the browser may reuse a chart image. Short, because the chart's last bar is the current hour.
	 *
	 * @var int
	 */
	const CHART_MAX_AGE = 300;

	/**
	 * The handle of the 7-day chart script and style.
	 *
	 * @var string
	 */
	const SCRIPT_HANDLE = 'jetpack-stats-admin-bar';

	/**
	 * The feature flag that swaps the 48-hour image for the 7-day chart.
	 *
	 * @var string
	 */
	const SEVEN_DAY_CHART_FLAG = 'jetpack-stats-admin-bar-seven-day-chart';

	/**
	 * Meta key on the 7-day chart node holding its `days` and Traffic `url`.
	 *
	 * Do not rename: the WordPress.com omnibar reads this literal key.
	 *
	 * @var string
	 */
	const SEVEN_DAY_CHART_META = 'jetpack_stats_chart';

	/**
	 * How many days the chart shows, ending today.
	 *
	 * @var int
	 */
	const SEVEN_DAY_CHART_DAYS = 7;

	/**
	 * Whether init_seven_day_chart() started the chart, so the host supplies its visits instead of the browser fetching them.
	 *
	 * @var bool
	 */
	private static $host_supplies_visits = false;

	/**
	 * The visits the host supplied, by blog ID, so it is asked once per request.
	 *
	 * @var array<int, array{views: int[], visitors: int[]}|null>
	 */
	private static $preloaded_visits = array();

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		self::$host_supplies_visits = false;
		self::$preloaded_visits     = array();
		self::register_feature_flag();

		add_action( 'admin_bar_menu', array( __CLASS__, 'maybe_add_chart_node' ), 100 );
		add_action( 'admin_bar_init', array( __CLASS__, 'maybe_add_chart' ) );
		add_action( 'wp_before_admin_bar_render', array( __CLASS__, 'add_site_menu_link' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_serve_chart' ), 1 );
		add_action( 'admin_post_' . self::CHART_ACTION, array( __CLASS__, 'serve_chart' ) );
		add_filter( 'pre_option_db_version', array( __CLASS__, 'ignore_db_version' ) );
	}

	/**
	 * Register the 7-day chart's feature flag.
	 *
	 * @return void
	 */
	private static function register_feature_flag() {
		Feature_Flags::register(
			self::SEVEN_DAY_CHART_FLAG,
			array(
				'default'     => false,
				'description' => 'Show a 7-day views chart in the admin bar, with views and visitors on hover, instead of the 48-hour image.',
				'owner'       => 'jetpack-stats',
			)
		);
	}

	/**
	 * Register only the 7-day chart, for hosts that draw their own 48-hour chart, like WordPress.com Simple.
	 *
	 * It shows only while the host supplies valid visits on the `jetpack_stats_admin_bar_seven_day_visits` filter.
	 *
	 * @since 0.42.0
	 *
	 * @return void
	 */
	public static function init_seven_day_chart() {
		self::$host_supplies_visits = true;
		self::$preloaded_visits     = array();
		self::register_feature_flag();

		add_action( 'admin_bar_menu', array( __CLASS__, 'maybe_add_seven_day_chart_node' ), 100 );
		add_action( 'admin_bar_init', array( __CLASS__, 'maybe_add_seven_day_chart' ) );
	}

	/**
	 * Add the 7-day chart node when the current user gets it.
	 *
	 * @since 0.42.0
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 * @return void
	 */
	public static function maybe_add_seven_day_chart_node( $wp_admin_bar ) {
		if ( self::shows_seven_day_chart() ) {
			self::add_chart_node( $wp_admin_bar );
		}
	}

	/**
	 * Enqueue the 7-day chart when the current user gets it.
	 *
	 * @since 0.42.0
	 *
	 * @return void
	 */
	public static function maybe_add_seven_day_chart() {
		if ( self::shows_seven_day_chart() ) {
			self::maybe_add_chart();
		}
	}

	/**
	 * Whether the current user gets the 7-day chart, so a host that draws its own chart knows when to step aside.
	 *
	 * @since 0.42.0
	 *
	 * @return bool
	 */
	public static function shows_seven_day_chart() {
		// The capability goes first, so the host is not asked for visits a user cannot see.
		return self::can_see_chart() && self::use_seven_day_chart();
	}

	/**
	 * Whether the current user should see the views chart.
	 *
	 * @return bool
	 */
	private static function can_see_chart() {
		return is_user_logged_in() && Stats_Options::get_option( 'admin_bar' ) && current_user_can( 'view_stats' );
	}

	/**
	 * Whether the admin bar uses the 7-day chart instead of the 48-hour image, whoever the user is.
	 *
	 * @return bool
	 */
	private static function use_seven_day_chart() {
		// Without valid visits from a host that started only this chart, the host keeps its own 48-hour chart.
		return Feature_Flags::is_enabled( self::SEVEN_DAY_CHART_FLAG )
			&& ( ! self::$host_supplies_visits || null !== self::get_preloaded_visits() );
	}

	/**
	 * Add the views chart when the current user should see it.
	 *
	 * Hooked to admin_bar_menu because a REST request fires no page head, and the admin-bar endpoint needs this node.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 * @return void
	 */
	public static function maybe_add_chart_node( $wp_admin_bar ) {
		if ( self::can_see_chart() ) {
			self::add_chart_node( $wp_admin_bar );
		}
	}

	/**
	 * Add the 7-day chart's script, or the 48-hour image styles, when the current user should see the chart.
	 *
	 * @return void
	 */
	public static function maybe_add_chart() {
		// A REST request, like the admin-bar endpoint, renders no page to run the script or style.
		if ( ! self::can_see_chart() || Constants::is_true( 'REST_REQUEST' ) ) {
			return;
		}

		if ( self::use_seven_day_chart() ) {
			self::enqueue_seven_day_chart();
			return;
		}

		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar .quicklinks li#wp-admin-bar-stats { height: 32px; }
#wpadminbar .quicklinks li#wp-admin-bar-stats a { height: 32px; padding: 0; }
#wpadminbar .quicklinks li#wp-admin-bar-stats a div { height: 32px; width: 95px; overflow: hidden; margin: 0 10px; }
#wpadminbar .quicklinks li#wp-admin-bar-stats a:hover div { width: auto; margin: 0 8px 0 10px; }
#wpadminbar .quicklinks li#wp-admin-bar-stats a img { height: 24px; margin: 4px 0; max-width: none; border: none; }'
		);
	}

	/**
	 * Add the views chart, linked to the Stats dashboard.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 * @return void
	 */
	public static function add_chart_node( $wp_admin_bar ) {
		if ( self::use_seven_day_chart() ) {
			$traffic_url = self::get_seven_day_traffic_url();
			$wp_admin_bar->add_menu(
				array(
					'id'    => 'stats',
					'href'  => self::get_dashboard_url(),
					'title' => '<span id="jetpack-stats-admin-bar-chart" class="jp-stats-admin-bar-chart" aria-hidden="true"></span><span class="jp-stats-admin-bar-label">' . esc_html__( 'Stats', 'jetpack-stats-admin' ) . '</span>',
					'meta'  => array(
						'menu_title'               => __( 'Stats', 'jetpack-stats-admin' ),
						'class'                    => 'menupop',
						'html'                     => self::get_seven_day_panel_html( $traffic_url ),
						self::SEVEN_DAY_CHART_META => array(
							'days' => self::SEVEN_DAY_CHART_DAYS,
							'url'  => $traffic_url,
						),
					),
				)
			);
			return;
		}

		$img_src    = esc_attr( self::get_chart_src( 'admin-bar-hours-scale' ) );
		$img_src_2x = esc_attr( self::get_chart_src( 'admin-bar-hours-scale-2x' ) );
		$alt        = esc_attr__( 'Stats', 'jetpack-stats-admin' );
		$title      = esc_attr__( 'Views over 48 hours. Click for more Jetpack Stats.', 'jetpack-stats-admin' );

		$wp_admin_bar->add_menu(
			array(
				'id'    => 'stats',
				'href'  => self::get_dashboard_url(),
				'title' => "<div><img fetchpriority='low' loading='lazy' decoding='async' src='$img_src' srcset='$img_src 1x, $img_src_2x 2x' width='112' height='24' alt='$alt' title='$title'></div>",
				// A client that reads the admin bar as data, like the omnibar, shows this instead of the image markup.
				'meta'  => array( 'menu_title' => __( 'Stats', 'jetpack-stats-admin' ) ),
			)
		);
	}

	/**
	 * The hover panel of the 7-day chart. The script fills in the bars and totals once stats load.
	 *
	 * @param string $traffic_url The Stats Traffic link for the same 7 days.
	 * @return string
	 */
	private static function get_seven_day_panel_html( $traffic_url ) {
		$metric = static function ( $key, $label ) {
			return sprintf( '<div class="jp-stats-admin-bar-panel__metric"><dt>%s</dt><dd data-metric="%s">–</dd></div>', esc_html( $label ), esc_attr( $key ) );
		};

		return '<div class="ab-sub-wrapper"><div id="jetpack-stats-admin-bar-panel" class="jp-stats-admin-bar-panel">'
			. '<div class="jp-stats-admin-bar-panel__title">' . esc_html(
				sprintf(
					/* translators: %d: Number of days. */
					_n( 'Last %d day', 'Last %d days', self::SEVEN_DAY_CHART_DAYS, 'jetpack-stats-admin' ),
					self::SEVEN_DAY_CHART_DAYS
				)
			) . '</div>'
			. '<span class="ab-label jp-stats-admin-bar-panel__bars" aria-hidden="true"></span>'
			. '<dl class="jp-stats-admin-bar-panel__metrics">'
			. $metric( 'views', __( 'Views', 'jetpack-stats-admin' ) )
			. $metric( 'visitors', __( 'Visitors', 'jetpack-stats-admin' ) )
			. '</dl>'
			. '<p class="jp-stats-admin-bar-panel__error" hidden>' . esc_html__( 'Stats are unavailable right now.', 'jetpack-stats-admin' ) . '</p>'
			. '</div>'
			. '<ul class="ab-submenu jp-stats-admin-bar-panel__footer"><li><a class="ab-item" href="' . esc_url( $traffic_url ) . '">' . esc_html__( 'View all stats', 'jetpack-stats-admin' ) . '</a></li></ul>'
			. '</div>';
	}

	/**
	 * The Traffic page for the days the chart shows, ending today in the site's timezone.
	 *
	 * @return string
	 */
	private static function get_seven_day_traffic_url() {
		$today = new \DateTimeImmutable( 'now', wp_timezone() );
		$start = $today->modify( '-' . ( self::SEVEN_DAY_CHART_DAYS - 1 ) . ' days' )->format( 'Y-m-d' );
		$end   = $today->format( 'Y-m-d' );
		$url   = admin_url( 'admin.php?page=stats#!/stats/day/' . (int) \Jetpack_Options::get_option( 'id' ) . "?chartStart=$start&chartEnd=$end" );

		/** This filter is documented in src/class-admin-bar.php */
		return apply_filters(
			'jetpack_stats_url',
			$url,
			array(
				'view'    => 'dashboard',
				'section' => 'traffic',
				'range'   => array(
					'from' => $start,
					'to'   => $end,
				),
			)
		);
	}

	/**
	 * Enqueue the script that draws the 7-day chart and fills the hover panel.
	 *
	 * @return void
	 */
	private static function enqueue_seven_day_chart() {
		Assets::register_script(
			self::SCRIPT_HANDLE,
			'../build/admin-bar.js',
			__FILE__,
			array(
				'in_footer' => true,
				'css_path'  => '../build/admin-bar.css',
				'enqueue'   => true,
			)
		);

		$config = array( 'days' => self::SEVEN_DAY_CHART_DAYS );
		$visits = self::get_preloaded_visits();
		if ( null !== $visits ) {
			$config['visits'] = $visits;
			$config['blogId'] = get_current_blog_id();
		} else {
			$config['blogId']  = (int) \Jetpack_Options::get_option( 'id' );
			$config['restUrl'] = add_query_arg(
				array(
					'unit'        => 'day',
					'quantity'    => self::SEVEN_DAY_CHART_DAYS,
					'stat_fields' => 'views,visitors',
				),
				rest_url( 'jetpack/v4/stats-app/sites/' . $config['blogId'] . '/stats/visits' )
			);
			$config['nonce']   = wp_create_nonce( 'wp_rest' );
		}

		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.jetpackStatsAdminBar = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * The daily views and visitors a host that started only the 7-day chart supplies with the page, or null.
	 *
	 * @return array{views: int[], visitors: int[]}|null
	 */
	private static function get_preloaded_visits() {
		// Other sites fetch the visits in the browser, so only a host's own start asks it.
		if ( ! self::$host_supplies_visits ) {
			return null;
		}

		$blog_id = get_current_blog_id();
		if ( ! array_key_exists( $blog_id, self::$preloaded_visits ) ) {
			self::$preloaded_visits[ $blog_id ] = self::read_host_visits();
		}

		return self::$preloaded_visits[ $blog_id ];
	}

	/**
	 * Ask the host for the visits, keeping them only when every day has a count.
	 *
	 * @return array{views: int[], visitors: int[]}|null
	 */
	private static function read_host_visits() {
		/**
		 * Supply the 7-day chart's daily views and visitors, one value per day oldest first, for a host that started only that chart.
		 *
		 * WordPress.com Simple uses it, since its pages cannot reach the stats REST route.
		 * Longer lists keep their last days; a short list or a negative or non-numeric count is ignored, and the host keeps its own chart.
		 *
		 * @since 0.42.0
		 *
		 * @param array{views: int[], visitors: int[]}|null $visits Null, which keeps the host's own chart.
		 * @param int                                        $days   How many days the chart shows, ending today.
		 */
		$visits = apply_filters( 'jetpack_stats_admin_bar_seven_day_visits', null, self::SEVEN_DAY_CHART_DAYS );
		if ( ! is_array( $visits ) ) {
			return null;
		}

		$column   = static function ( $values ) {
			$values = is_array( $values ) ? array_slice( array_values( $values ), -self::SEVEN_DAY_CHART_DAYS ) : array();
			foreach ( $values as $value ) {
				if ( ! is_numeric( $value ) || $value < 0 ) {
					return null;
				}
			}
			return count( $values ) === self::SEVEN_DAY_CHART_DAYS ? array_map( 'intval', $values ) : null;
		};
		$views    = $column( $visits['views'] ?? null );
		$visitors = $column( $visits['visitors'] ?? null );

		return null === $views || null === $visitors ? null : compact( 'views', 'visitors' );
	}

	/**
	 * Add a Stats link to the site-name menu, next to Dashboard.
	 *
	 * @return void
	 */
	public static function add_site_menu_link() {
		global $wp_admin_bar;

		// WordPress.com adds its own Stats link to this menu.
		if (
			! is_object( $wp_admin_bar ) ||
			! $wp_admin_bar->get_node( 'dashboard' ) ||
			! current_user_can( 'view_stats' ) ||
			( new Host() )->is_wpcom_platform()
		) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'parent' => 'site-name',
				'id'     => 'jetpack-stats',
				'title'  => __( 'Stats', 'jetpack-stats-admin' ),
				'href'   => self::get_dashboard_url(),
			)
		);
	}

	/**
	 * Where the admin bar's Stats links go.
	 *
	 * @return string
	 */
	private static function get_dashboard_url() {
		/**
		 * Filters a link to a Stats page, so a newer analytics dashboard can claim it.
		 *
		 * `$args['view']` names the page the link opens: `dashboard`, or `post` with the post in `$args['id']`.
		 * A `dashboard` link may carry a `section` and a `range` of `from`/`to` days as `Y-m-d`.
		 * Return `$url` unchanged for a view the dashboard has no page for.
		 *
		 * @since 0.39.0
		 * @since 0.40.0 The `dashboard` view may carry a `section` and a `range`.
		 *
		 * @param string $url  The Stats URL.
		 * @param array  $args The page the link opens.
		 */
		return apply_filters( 'jetpack_stats_url', admin_url( 'admin.php?page=stats' ), array( 'view' => 'dashboard' ) );
	}

	/**
	 * Get the local URL that serves a chart image.
	 *
	 * Served by admin-post.php, because admin.php returns 403 for a page slug no plugin registers.
	 *
	 * @param string $chart One of the CHARTS.
	 * @return string
	 */
	public static function get_chart_src( $chart ) {
		return add_query_arg(
			array(
				'action' => self::CHART_ACTION,
				'chart'  => $chart,
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Serve the chart an admin-post.php request asks for, or end it with an error status.
	 *
	 * @since 0.39.1
	 *
	 * @return void
	 */
	public static function serve_chart() {
		$chart = self::get_chart_param();
		if ( null === $chart ) {
			wp_die( '', '', 400 );
			return;
		}

		if ( ! self::can_see_chart() ) {
			wp_die( '', '', 403 );
			return;
		}

		self::send_chart( $chart );
	}

	/**
	 * Serve a chart and stop, when a legacy `admin.php?page=stats` request asks for one.
	 *
	 * @return void
	 */
	public static function maybe_serve_chart() {
		// URLs with `proxy` come from the Jetpack plugin's deprecated stats_get_image_chart_src(), and its own handler forwards their extra parameters.
		if ( isset( $_GET['proxy'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- An image request carries no nonce, and it changes nothing.
			return;
		}

		$chart = self::get_requested_chart();
		if ( null === $chart || ! self::can_see_chart() ) {
			return;
		}

		self::send_chart( $chart );
	}

	/**
	 * Send a chart image fetched from WordPress.com, and stop.
	 *
	 * The browser cannot fetch the chart from WordPress.com directly, because only the blog token can read it.
	 *
	 * @param string $chart One of the CHARTS.
	 * @return never
	 */
	private static function send_chart( $chart ) {
		$image = self::fetch_chart( $chart );
		if ( null === $image ) {
			status_header( 502 );
			exit( 0 );
		}

		// Replaces the no-store headers admin.php and admin-post.php send, so the browser reuses the chart across page views.
		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		header( 'Cache-Control: private, max-age=' . self::CHART_MAX_AGE );
		header( 'Content-Type: ' . $image['type'] );
		header( 'Content-Length: ' . strlen( $image['body'] ) );
		echo $image['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary image data.
		exit( 0 );
	}

	/**
	 * Fetch a chart image from WordPress.com with the blog token.
	 *
	 * @param string $chart One of the CHARTS.
	 * @return array{type: string, body: string}|null The image, or null when WordPress.com did not return one.
	 */
	public static function fetch_chart( $chart ) {
		$server = Constants::get_constant( 'STATS_DASHBOARD_SERVER' ) ?? 'dashboard.wordpress.com';

		// WordPress.com accepts the blog token on this file only when `page`, `proxy` and `blog` are all present.
		$url = add_query_arg(
			array(
				'page'  => 'stats',
				'proxy' => '',
				'blog'  => Stats_Options::get_option( 'blog_id' ),
			),
			"https://{$server}/wp-includes/charts/{$chart}.php"
		);

		$response = Client::remote_request(
			array(
				'url'     => $url,
				'method'  => 'GET',
				'timeout' => 90,
				'user_id' => 0,
			)
		);

		// A failed request has the code '', which PHP 8 cannot divide.
		$code = (int) wp_remote_retrieve_response_code( $response );
		$type = wp_remote_retrieve_header( $response, 'content-type' );
		$body = wp_remote_retrieve_body( $response );
		if ( 2 !== (int) ( $code / 100 ) || ! is_string( $type ) || ! str_starts_with( $type, 'image/' ) || '' === $body ) {
			return null;
		}

		return array(
			'type' => $type,
			'body' => $body,
		);
	}

	/**
	 * Keep chart requests from redirecting to upgrade.php while a database upgrade is pending.
	 *
	 * @see wp-admin/admin.php, which compares the stored `db_version` with `$wp_db_version`.
	 *
	 * @param mixed $version The stored database version.
	 * @return mixed
	 */
	public static function ignore_db_version( $version ) {
		if ( is_admin() && null !== self::get_requested_chart() ) {
			global $wp_db_version;
			return $wp_db_version;
		}

		return $version;
	}

	/**
	 * Get the chart a legacy `page=stats` request asks for.
	 *
	 * @return string|null One of the CHARTS, or null when the request is not a `page=stats` chart request.
	 */
	private static function get_requested_chart() {
		if ( ! isset( $_GET['page'] ) || 'stats' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- An image request carries no nonce, and it changes nothing.
			return null;
		}

		return self::get_chart_param();
	}

	/**
	 * Get the chart in the request's `chart` parameter.
	 *
	 * @return string|null One of the CHARTS, or null when the parameter names none.
	 */
	private static function get_chart_param() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- An image request carries no nonce, and it changes nothing.
		if ( ! isset( $_GET['chart'] ) ) {
			return null;
		}

		$chart = sanitize_key( wp_unslash( $_GET['chart'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return in_array( $chart, self::CHARTS, true ) ? $chart : null;
	}
}
