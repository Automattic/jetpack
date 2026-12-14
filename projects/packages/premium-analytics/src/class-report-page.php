<?php
/**
 * A report page: what a reports page and a single-report page share.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

require_once __DIR__ . '/class-report-data-policy.php';

/**
 * Describes one report page registered with the dashboard: its identity, its controls and
 * the widgets of each section.
 *
 * @since 0.21.0
 */
abstract class Report_Page {

	/**
	 * Field types a control may declare: the ones the client binds to the page state.
	 *
	 * @var string[]
	 */
	const CONTROL_FIELD_TYPES = array( 'jpa/report-params' );

	/**
	 * Dashboard the page belongs to.
	 *
	 * @var string
	 */
	public $dashboard_name;

	/**
	 * Namespaced identifier, e.g. `videopress/video`.
	 *
	 * @var string
	 */
	public $id;

	/**
	 * URL segment, the public identity of the page.
	 *
	 * @var string
	 */
	public $path;

	/**
	 * The page's name, used as the breadcrumb and as the title fallback.
	 *
	 * @var string
	 */
	public $label;

	/**
	 * Slug of the dashboard section the page belongs to.
	 *
	 * @var string|null
	 */
	public $dashboard_section = null;

	/**
	 * Stats feature key a plan may lock; a locked feature sends the reader to the locked reports page.
	 *
	 * @var string|null
	 */
	public $feature = null;

	/**
	 * Registered icon name (`collection/icon-name`), resolved on the client as widget icons are.
	 *
	 * @var string|null
	 */
	public $icon = null;

	/**
	 * Header controls: DataViews field declarations, empty for none, null for the default date control.
	 *
	 * @var array[]|null
	 */
	public $controls = null;

	/**
	 * Preferences scope the client persists the arrangement under.
	 *
	 * @var string
	 */
	public $preferences_scope;

	/**
	 * Availability rule: a callable, a bool, or null for the default.
	 *
	 * @var callable|bool|null
	 */
	protected $is_available = null;

	/**
	 * What the data of the page's reports allows: a report data policy, a callable returning
	 * one, or null for no limit.
	 *
	 * @since $$next-version$$
	 * @var array|callable|null
	 */
	protected $data_policy = null;

	/**
	 * The copy beside what the policy locks, by dimension, or a callable returning it.
	 *
	 * @since $$next-version$$
	 * @var array|callable|null
	 */
	protected $data_policy_message = null;

	/**
	 * Default layout of a page with one section: widget instances, or a callable returning them.
	 *
	 * @var array|callable
	 */
	protected $default_layout = array();

	/**
	 * Inner sections of a page with inner navigation: `slug`, `label`, `default_layout` and `controls` each.
	 *
	 * @var array[]
	 */
	protected $sections = array();

	/**
	 * Constructor.
	 *
	 * @param string $dashboard_name Dashboard identifier.
	 * @param string $id             Page identifier.
	 * @param array  $args           Page arguments.
	 */
	public function __construct( $dashboard_name, $id, $args = array() ) {
		$args = is_array( $args ) ? $args : array();

		$this->dashboard_name = $dashboard_name;
		$this->id             = $id;
		$this->path           = self::derive_path( $id );
		$this->label          = $id;
		$this->apply_defaults( $args );
		$this->set_props( $args );

		if ( empty( $this->preferences_scope ) ) {
			$this->preferences_scope = $this->get_default_preferences_scope();
		}
	}

	/**
	 * The preferences scope of a page that declares none.
	 *
	 * @return string
	 */
	abstract protected function get_default_preferences_scope();

	/**
	 * Runs a default layout through the filter of the page's kind.
	 *
	 * @param array       $layout       Widget instances.
	 * @param string|null $section_slug Inner section, or null for a page with one section.
	 * @return mixed The filtered layout.
	 */
	abstract protected function filter_default_layout( array $layout, $section_slug );

	/**
	 * Default path: the name part of the id.
	 *
	 * @param string $id Page identifier.
	 * @return string
	 */
	private static function derive_path( $id ) {
		$separator = strpos( (string) $id, '/' );

		return false === $separator ? (string) $id : substr( $id, $separator + 1 );
	}

	/**
	 * Whether the page is available to the current reader.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( null === $this->is_available ) {
			return $this->is_available_by_default();
		}

		if ( is_callable( $this->is_available ) ) {
			return (bool) call_user_func( $this->is_available, $this );
		}

		return (bool) $this->is_available;
	}

	/**
	 * Whether a page that declares no rule is available: to the readers with Stats access.
	 *
	 * @return bool
	 */
	protected function is_available_by_default() {
		return Capabilities::current_user_can_view_stats();
	}

	/**
	 * The page's report data policy, resolved for this request.
	 *
	 * @since $$next-version$$
	 *
	 * @return array|null The policy the client reads, or null when the page sets no limit.
	 */
	public function get_data_policy() {
		return Report_Data_Policy::resolve( $this->data_policy, $this );
	}

	/**
	 * The copy beside what the page's policy locks, resolved for this request.
	 *
	 * @since $$next-version$$
	 *
	 * @return array|null The copy by dimension, or null when there is none.
	 */
	public function get_data_policy_message() {
		return Report_Data_Policy::resolve_message( $this->data_policy_message, $this );
	}

	/**
	 * The page's default layout, or one inner section's, run through the default-layout filter.
	 *
	 * @param string|null $section_slug Inner section, or null for a page with one section.
	 * @return array
	 */
	public function get_default_layout( $section_slug = null ) {
		$layout = $this->default_layout;

		if ( null !== $section_slug ) {
			$layout = array();
			foreach ( $this->sections as $section ) {
				if ( $section['slug'] === $section_slug ) {
					$layout = $section['default_layout'];
					break;
				}
			}
		}

		$layout = is_callable( $layout ) ? call_user_func( $layout, $this, $section_slug ) : $layout;
		$layout = is_array( $layout ) ? array_values( $layout ) : array();
		$layout = $this->filter_default_layout( $layout, $section_slug );

		return is_array( $layout ) ? array_values( $layout ) : array();
	}

	/**
	 * The inner sections with their filtered layouts, empty for a page with one section.
	 *
	 * @return array[]
	 */
	public function get_sections() {
		$sections = array();

		foreach ( $this->sections as $section ) {
			$sections[] = array(
				'slug'           => $section['slug'],
				'label'          => $section['label'],
				'default_layout' => $this->get_default_layout( $section['slug'] ),
				'controls'       => $section['controls'],
			);
		}

		return $sections;
	}

	/**
	 * The record the client reads.
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'id'                  => $this->id,
			'path'                => $this->path,
			'label'               => $this->label,
			'dashboard_section'   => $this->dashboard_section,
			'feature'             => $this->feature,
			'icon'                => $this->icon,
			'controls'            => $this->controls,
			'preferences_scope'   => $this->preferences_scope,
			'data_policy'         => $this->get_data_policy(),
			'data_policy_message' => $this->get_data_policy_message(),
			'default_layout'      => empty( $this->sections ) ? $this->get_default_layout() : array(),
			'sections'            => $this->get_sections(),
		);
	}

	/**
	 * The REST schema of a page's or a section's controls: DataViews field declarations.
	 *
	 * @return array
	 */
	public static function get_controls_schema() {
		return array(
			'type'  => array( 'array', 'null' ),
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'id'       => array( 'type' => 'string' ),
					'type'     => array( 'type' => 'string' ),
					'label'    => array( 'type' => 'string' ),
					'elements' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'value' => array( 'type' => array( 'string', 'number', 'boolean', 'null' ) ),
								'label' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Defaults a page derives from its arguments, applied before the explicit ones.
	 *
	 * @param array $args Page arguments.
	 */
	protected function apply_defaults( array $args ) {}

	/**
	 * Copies the recognized arguments onto the record.
	 *
	 * @param array $args Page arguments.
	 */
	protected function set_props( array $args ) {
		if ( isset( $args['path'] ) && self::is_valid_slug( $args['path'] ) ) {
			$this->path = $args['path'];
		}

		$this->set_string_props( $args, array( 'label', 'dashboard_section', 'feature', 'preferences_scope' ) );

		if ( isset( $args['icon'] ) ) {
			$this->icon = sanitize_widget_icon( $args['icon'] );
		}

		if ( array_key_exists( 'controls', $args ) ) {
			$this->controls = self::normalize_controls( $args['controls'] );
		}

		if ( array_key_exists( 'is_available', $args ) ) {
			$this->is_available = $args['is_available'];
		}

		if ( array_key_exists( 'data_policy', $args ) ) {
			$this->data_policy = $args['data_policy'];
		}

		if ( array_key_exists( 'data_policy_message', $args ) ) {
			$this->data_policy_message = $args['data_policy_message'];
		}

		if ( array_key_exists( 'default_layout', $args ) ) {
			$this->default_layout = $args['default_layout'];
		}

		if ( isset( $args['sections'] ) && is_array( $args['sections'] ) ) {
			$this->sections = self::normalize_sections( $args['sections'] );
		}
	}

	/**
	 * Copies the arguments that are non-empty strings onto the record.
	 *
	 * @param array    $args Page arguments.
	 * @param string[] $keys The arguments to copy.
	 */
	protected function set_string_props( array $args, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $args[ $key ] ) && is_string( $args[ $key ] ) && '' !== $args[ $key ] ) {
				$this->$key = $args[ $key ];
			}
		}
	}

	/**
	 * Keeps the inner sections that carry a valid slug, deduplicated by slug.
	 *
	 * @param array $sections Section declarations.
	 * @return array[]
	 */
	private static function normalize_sections( $sections ) {
		$normalized = array();

		foreach ( $sections as $section ) {
			if ( ! is_array( $section ) || ! isset( $section['slug'] ) || ! self::is_valid_slug( $section['slug'] ) || isset( $normalized[ $section['slug'] ] ) ) {
				continue;
			}

			$normalized[ $section['slug'] ] = array(
				'slug'           => $section['slug'],
				'label'          => isset( $section['label'] ) && is_string( $section['label'] ) && '' !== $section['label'] ? $section['label'] : $section['slug'],
				'default_layout' => $section['default_layout'] ?? array(),
				'controls'       => self::normalize_controls( $section['controls'] ?? null ),
			);
		}

		return array_values( $normalized );
	}

	/**
	 * The controls a page or a section declares: the fields of a type the client binds, one per
	 * type; false or an empty list for none; null, the default, for anything else.
	 *
	 * @param mixed $controls Declared controls.
	 * @return array[]|null
	 */
	private static function normalize_controls( $controls ) {
		if ( false === $controls || array() === $controls ) {
			return array();
		}

		// A control is a DataViews field, as a widget attribute is: the same vocabulary, the same sanitizer.
		$fields = sanitize_widget_attributes( $controls );
		if ( null === $fields ) {
			return null;
		}

		$by_type = array();
		foreach ( $fields as $field ) {
			if ( isset( $field['type'] ) && in_array( $field['type'], self::CONTROL_FIELD_TYPES, true ) && ! isset( $by_type[ $field['type'] ] ) ) {
				$by_type[ $field['type'] ] = $field;
			}
		}

		return $by_type ? array_values( $by_type ) : null;
	}

	/**
	 * Whether a value is a lowercase slug of letters, numbers and hyphens.
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	protected static function is_valid_slug( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[a-z0-9-]+$/', $value );
	}
}
