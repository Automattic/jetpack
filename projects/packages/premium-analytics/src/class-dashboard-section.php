<?php
/**
 * Dashboard Sections API: Dashboard_Section class.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

require_once __DIR__ . '/class-report-data-policy.php';

/**
 * Represents a dashboard section.
 *
 * The server-owned model behind a top-level dashboard tab.
 */
final class Dashboard_Section {

	/**
	 * Date-filter surface offering the rolling date-range picker (today, last 7
	 * days, a custom range, …) plus the comparison control. The default.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	const DATE_FILTER_RANGE = 'range';

	/**
	 * Date-filter surface offering all time plus one entry per calendar year,
	 * for sections whose data is read as whole history rather than as a
	 * rolling window.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	const DATE_FILTER_YEAR = 'year';

	/**
	 * Date-filter surfaces a section may declare.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	const DATE_FILTERS = array( self::DATE_FILTER_RANGE, self::DATE_FILTER_YEAR );

	/**
	 * Dashboard identifier.
	 *
	 * @var string
	 */
	public $dashboard_name;

	/**
	 * Section identifier.
	 *
	 * @var string
	 */
	public $id;

	/**
	 * URL-facing section slug, derived from the identifier.
	 *
	 * @var string
	 */
	public $slug;

	/**
	 * Display label, naming the section's tab.
	 *
	 * @var string
	 */
	public $label;

	/**
	 * Section heading, deliberately distinct from the tab label: the tab reads
	 * `Traffic` where the heading reads `Site traffic`. Null falls back to the label.
	 *
	 * @since 0.3.0
	 * @var string|null
	 */
	public $title = null;

	/**
	 * Sort order.
	 *
	 * @var int
	 */
	public $order = 10;

	/**
	 * Which shape the section's date filter takes, as one of self::DATE_FILTERS.
	 *
	 * Shape only. Where it renders and what it supports are
	 * self::$date_filter_options.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public $date_filter = self::DATE_FILTER_RANGE;

	/**
	 * What the section's date filter supports, and where it renders.
	 *
	 * - `with_date_comparison`: false drops the comparison param from every widget fetch in the
	 *   section, not just the chrome.
	 * - `with_header_date_control`: false hands the control to the section's widgets, which may
	 *   save the range onto the widget instance rather than the URL.
	 * - `with_header_interval_control`: false drops the chart interval control from the header, for
	 *   a section whose charts each save their own.
	 *
	 * @since 0.3.0
	 * @since 0.5.0 Added `with_header_date_control`.
	 * @since 0.12.0 Added `with_header_interval_control`.
	 * @var array
	 */
	public $date_filter_options = array(
		'with_date_comparison'         => true,
		'with_header_date_control'     => true,
		'with_header_interval_control' => true,
	);

	/**
	 * Whether the section's data only reaches WordPress.com through the analytics
	 * full sync, so its numbers are incomplete until that sync has finished once.
	 *
	 * @since 0.4.0
	 * @var bool
	 */
	public $requires_sync = false;

	/**
	 * Whether the section needs the site's Jetpack connection. On a disconnected site, a section that
	 * does not keeps working, and the others show a prompt to connect it.
	 *
	 * @since 0.20.0
	 * @var bool
	 */
	public $requires_connection = true;

	/**
	 * Whether the plan's Stats date limits apply to the section's window.
	 *
	 * @since 0.14.0
	 * @var bool
	 */
	public $follows_plan_date_limits = false;

	/**
	 * Message, or a callback returning one, shown above the section's widgets; null when none.
	 *
	 * @since 0.13.0
	 * @var string|callable|null
	 */
	private $notice = null;

	/**
	 * What the data of the section's reports allows: a report data policy, a callable returning
	 * one, or null for no limit.
	 *
	 * @since $$next-version$$
	 * @var array|callable|null
	 */
	private $data_policy = null;

	/**
	 * The copy beside what the policy locks, by dimension, or a callable returning it.
	 *
	 * @since $$next-version$$
	 * @var array|callable|null
	 */
	private $data_policy_message = null;

	/**
	 * Availability flag or callback; null when the registration declared none.
	 *
	 * @var bool|callable|null
	 */
	private $is_available = null;

	/**
	 * Default layout array or callback.
	 *
	 * @var array|callable
	 */
	private $default_layout = array();

	/**
	 * Widget type names the inserter offers on top of the default layout's.
	 *
	 * @since 0.13.0
	 * @var string[]
	 */
	private $insertable_widget_types = array();

	/**
	 * Constructor.
	 *
	 * @param string $dashboard_name Dashboard identifier.
	 * @param string $id             Section identifier.
	 * @param array  $args           Optional. Section arguments.
	 */
	public function __construct( $dashboard_name, $id, $args = array() ) {
		$this->dashboard_name = $dashboard_name;
		$this->id             = $id;
		$this->slug           = self::derive_slug( $id );
		$this->label          = $id;

		$this->set_props( $args );
	}

	/**
	 * Derives the URL-facing slug from a namespaced section identifier.
	 *
	 * @param string $id Section identifier, e.g. `analytics/traffic`.
	 * @return string The segment after the namespace, e.g. `traffic`.
	 */
	private static function derive_slug( $id ) {
		$separator = strpos( (string) $id, '/' );

		return false === $separator ? (string) $id : substr( $id, $separator + 1 );
	}

	/**
	 * Returns whether this section should be exposed.
	 *
	 * @return bool
	 */
	public function is_available() {
		// Before sections decided who opens the dashboard, Stats access was the outer gate.
		if ( null === $this->is_available ) {
			return Capabilities::current_user_can_view_stats();
		}

		if ( is_callable( $this->is_available ) ) {
			return (bool) call_user_func( $this->is_available, $this );
		}

		return (bool) $this->is_available;
	}

	/**
	 * Returns the section's default widget layout, run through the default-layout filter.
	 *
	 * @return array Array of widget instances.
	 */
	public function get_default_layout() {
		$layout = is_callable( $this->default_layout )
			? call_user_func( $this->default_layout, $this )
			: $this->default_layout;
		$layout = is_array( $layout ) ? array_values( $layout ) : array();

		/**
		 * Filters a dashboard section's default widget layout.
		 *
		 * Each entry matches the dashboard's widget instance shape: `uuid`, `type`, optional
		 * `attributes`, optional `placement`. Runs for every section, so a callback adding an
		 * instance to one switches on `$section_id`.
		 *
		 * @since 0.8.0 Runs from the section, with its declared layout and its
		 *                         namespaced id; it received an empty array and any alias before.
		 *
		 * @param array             $layout     The section's declared default widget instances.
		 * @param string            $section_id Namespaced section identifier, e.g. `analytics/traffic`.
		 * @param Dashboard_Section $section    The section.
		 */
		$layout = apply_filters( DASHBOARD_DEFAULT_LAYOUT_FILTER, $layout, $this->id, $this );

		return is_array( $layout ) ? array_values( $layout ) : array();
	}

	/**
	 * Returns the message to show above the section's widgets, resolved for this request.
	 *
	 * @since 0.13.0
	 *
	 * @return string|null The message, or null when there is none.
	 */
	public function get_notice() {
		$notice = is_callable( $this->notice ) ? call_user_func( $this->notice, $this ) : $this->notice;

		return is_string( $notice ) && '' !== $notice ? $notice : null;
	}

	/**
	 * Returns the section's report data policy, resolved for this request.
	 *
	 * @since $$next-version$$
	 *
	 * @return array|null The policy the client reads, or null when the section sets no limit.
	 */
	public function get_data_policy() {
		return Report_Data_Policy::resolve( $this->data_policy, $this );
	}

	/**
	 * Returns the copy beside what the section's policy locks, resolved for this request.
	 *
	 * @since $$next-version$$
	 *
	 * @return array|null The copy by dimension, or null when there is none.
	 */
	public function get_data_policy_message() {
		return Report_Data_Policy::resolve_message( $this->data_policy_message, $this );
	}

	/**
	 * Returns the widget types the section's inserter offers on top of its default layout, run
	 * through the insertable-types filter.
	 *
	 * @since 0.13.0
	 *
	 * @return string[] Widget type names.
	 */
	public function get_insertable_widget_types() {
		/**
		 * Filters the widget types a dashboard section's inserter offers on top of its default layout.
		 *
		 * Runs for every section, so a callback adding a type to one switches on `$section_id`. A
		 * type the widget type registry does not know is never offered.
		 *
		 * @since 0.13.0
		 *
		 * @param string[]          $types      The section's declared widget type names.
		 * @param string            $section_id Namespaced section identifier, e.g. `analytics/traffic`.
		 * @param Dashboard_Section $section    The section.
		 */
		$types = apply_filters( DASHBOARD_INSERTABLE_WIDGET_TYPES_FILTER, $this->insertable_widget_types, $this->id, $this );

		return self::normalize_widget_type_names( $types );
	}

	/**
	 * Returns the public REST representation.
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'id'                      => $this->id,
			'slug'                    => $this->slug,
			'label'                   => $this->label,
			'title'                   => $this->title,
			'order'                   => (int) $this->order,
			'date_filter'             => $this->date_filter,
			'date_filter_options'     => $this->date_filter_options,
			'requires_sync'           => $this->requires_sync,
			'notice'                  => $this->get_notice(),
			'default_layout'          => $this->get_default_layout(),
			'insertable_widget_types' => $this->get_insertable_widget_types(),
		);
	}

	/**
	 * Hydrates section properties from the args array.
	 *
	 * @param array $args Section arguments.
	 * @return void
	 */
	private function set_props( $args ) {
		if ( ! is_array( $args ) ) {
			return;
		}

		if ( isset( $args['label'] ) ) {
			$this->label = (string) $args['label'];
		}

		// An empty string is a registrant saying "none", not a heading: kept as-is it
		// would defeat the label fallback and render an `<h2>` with no accessible name.
		if ( isset( $args['title'] ) ) {
			$title       = (string) $args['title'];
			$this->title = '' === $title ? null : $title;
		}

		if ( isset( $args['order'] ) ) {
			$this->order = (int) $args['order'];
		}

		// An unrecognized surface keeps the default rather than reaching the
		// dashboard, where the frontend has no filter to render for it.
		if ( isset( $args['date_filter'] ) && in_array( $args['date_filter'], self::DATE_FILTERS, true ) ) {
			$this->date_filter = (string) $args['date_filter'];
		}

		// Merged over the defaults so a partial array keeps the rest, and narrowed
		// to the known options, which is all the dashboard renders.
		if ( isset( $args['date_filter_options'] ) && is_array( $args['date_filter_options'] ) ) {
			$options = array_merge( $this->date_filter_options, $args['date_filter_options'] );

			$this->date_filter_options = array(
				'with_date_comparison'         => (bool) $options['with_date_comparison'],
				'with_header_date_control'     => (bool) $options['with_header_date_control'],
				'with_header_interval_control' => (bool) $options['with_header_interval_control'],
			);
		}

		if ( isset( $args['requires_sync'] ) ) {
			$this->requires_sync = (bool) $args['requires_sync'];
		}

		if ( isset( $args['requires_connection'] ) ) {
			$this->requires_connection = (bool) $args['requires_connection'];
		}

		if ( isset( $args['follows_plan_date_limits'] ) ) {
			$this->follows_plan_date_limits = (bool) $args['follows_plan_date_limits'];
		}

		if ( array_key_exists( 'notice', $args ) ) {
			$this->notice = $args['notice'];
		}

		if ( array_key_exists( 'data_policy', $args ) ) {
			$this->data_policy = $args['data_policy'];
		}

		if ( array_key_exists( 'data_policy_message', $args ) ) {
			$this->data_policy_message = $args['data_policy_message'];
		}

		if ( array_key_exists( 'is_available', $args ) ) {
			$this->is_available = $args['is_available'];
		}

		if ( array_key_exists( 'default_layout', $args ) ) {
			$this->default_layout = $args['default_layout'];
		}

		if ( isset( $args['insertable_widget_types'] ) ) {
			$this->insertable_widget_types = self::normalize_widget_type_names( $args['insertable_widget_types'] );
		}
	}

	/**
	 * Narrows a value to its distinct, non-empty widget type names, as a list.
	 *
	 * @param mixed $types Candidate widget type names.
	 * @return string[]
	 */
	private static function normalize_widget_type_names( $types ) {
		if ( ! is_array( $types ) ) {
			return array();
		}

		$names = array_filter(
			$types,
			static function ( $type ) {
				return is_string( $type ) && '' !== $type;
			}
		);

		return array_values( array_unique( $names ) );
	}
}
