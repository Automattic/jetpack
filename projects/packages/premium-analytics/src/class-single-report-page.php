<?php
/**
 * A single-report page: the dashboard page about one entity, a post, an author, a video.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

require_once __DIR__ . '/class-report-page.php';

/**
 * Describes one single-report page registered with the dashboard: a report page scoped to
 * one entity, at `/report/{path}/{id}`.
 *
 * The record is declarative. `entity` names the core-data record the page is about; the summary
 * and header come from a client-side adapter: the page's own, or the entity one, which reads that record.
 *
 * @since 0.16.0
 */
class Single_Report_Page extends Report_Page {

	/**
	 * Core-data entity the page is about (`kind`, `name`, optional `key`), or null.
	 *
	 * @var array|null
	 */
	public $entity = null;

	/**
	 * Report param that carries the entity id to the widgets.
	 *
	 * @var string
	 */
	public $scope_param = 'post_id';

	/**
	 * Regex the entity id must match, without delimiters.
	 *
	 * @var string
	 */
	public $id_pattern = '^[1-9]\d*$';

	/**
	 * Reports page of the same entities, for the "Back to …" link of the not-found notice.
	 *
	 * @var string|null
	 */
	public $reports_page = null;

	/**
	 * Whether the page's date control offers a comparison with an earlier period.
	 *
	 * @since $$next-version$$
	 * @var bool
	 */
	public $with_date_comparison = false;

	/**
	 * The preferences scope of a page that declares none.
	 *
	 * @return string
	 */
	protected function get_default_preferences_scope() {
		return 'jetpack-premium-analytics/' . $this->path . '-detail';
	}

	/**
	 * Whether a page that declares no rule is available: Stats access, and a post type's page
	 * only where the type is registered in REST.
	 *
	 * @return bool
	 */
	protected function is_available_by_default() {
		return parent::is_available_by_default() && $this->is_entity_in_rest();
	}

	/**
	 * Whether core-data can load the page's entity: a post type's has to be registered in REST.
	 *
	 * @return bool
	 */
	private function is_entity_in_rest() {
		if ( null === $this->entity || 'postType' !== $this->entity['kind'] ) {
			return true;
		}

		$post_type = get_post_type_object( $this->entity['name'] );

		return $post_type instanceof \WP_Post_Type && (bool) $post_type->show_in_rest;
	}

	/**
	 * Runs a default layout through the single-report page filter.
	 *
	 * @param array       $layout       Widget instances.
	 * @param string|null $section_slug Inner section, or null for a page with one section.
	 * @return mixed The filtered layout.
	 */
	protected function filter_default_layout( array $layout, $section_slug ) {
		/**
		 * Filters the default layout of a single-report page, or of one of its inner sections.
		 *
		 * @since 0.16.0
		 *
		 * @param array              $layout       Widget instances.
		 * @param string             $page_id      Page identifier.
		 * @param string|null        $section_slug Inner section, or null for a page with one section.
		 * @param Single_Report_Page $page         The page.
		 */
		return apply_filters( SINGLE_REPORT_PAGE_DEFAULT_LAYOUT_FILTER, $layout, $this->id, $section_slug, $this );
	}

	/**
	 * The record the client reads.
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'id'                   => $this->id,
			'entity'               => $this->entity,
			'path'                 => $this->path,
			'label'                => $this->label,
			'dashboard_section'    => $this->dashboard_section,
			'feature'              => $this->feature,
			'scope_param'          => $this->scope_param,
			'id_pattern'           => $this->id_pattern,
			'icon'                 => $this->icon,
			'controls'             => $this->controls,
			'with_date_comparison' => $this->with_date_comparison,
			'reports_page'         => $this->reports_page,
			'preferences_scope'    => $this->preferences_scope,
			'data_policy'          => $this->get_data_policy(),
			'policy_message'       => $this->get_policy_message(),
			'default_layout'       => empty( $this->sections ) ? $this->get_default_layout() : array(),
			'sections'             => $this->get_sections(),
		);
	}

	/**
	 * Copies the recognized arguments onto the record.
	 *
	 * @param array $args Page arguments.
	 */
	protected function set_props( array $args ) {
		parent::set_props( $args );

		$this->set_string_props( $args, array( 'scope_param', 'id_pattern', 'reports_page' ) );

		if ( array_key_exists( 'entity', $args ) ) {
			$this->entity = self::normalize_entity( $args['entity'] );
		}

		if ( isset( $args['with_date_comparison'] ) ) {
			$this->with_date_comparison = (bool) $args['with_date_comparison'];
		}
	}

	/**
	 * Default path, label and reports page for a `postType` entity, before explicit arguments.
	 *
	 * A post type name with an underscore is not a valid path, so that page keeps the id's name.
	 *
	 * @param array $args Page arguments.
	 */
	protected function apply_defaults( array $args ) {
		$entity = self::normalize_entity( $args['entity'] ?? null );
		if ( null === $entity || 'postType' !== $entity['kind'] ) {
			return;
		}

		$post_type = get_post_type_object( $entity['name'] );
		if ( ! $post_type instanceof \WP_Post_Type ) {
			return;
		}

		if ( self::is_valid_slug( $post_type->name ) ) {
			$this->path = $post_type->name;
		}

		$singular = $post_type->labels->singular_name ?? '';
		if ( is_string( $singular ) && '' !== $singular ) {
			$this->label = $singular;
		}

		$this->scope_param  = 'post_id';
		$this->reports_page = 'posts';
	}

	/**
	 * The entity block when it names a kind and a name, or null.
	 *
	 * @param mixed $entity Declared entity.
	 * @return array|null
	 */
	private static function normalize_entity( $entity ) {
		if ( ! is_array( $entity ) ) {
			return null;
		}

		$kind = $entity['kind'] ?? null;
		$name = $entity['name'] ?? null;
		if ( ! self::is_entity_token( $kind ) || ! self::is_entity_token( $name ) ) {
			return null;
		}

		$normalized = array(
			'kind' => $kind,
			'name' => $name,
		);

		if ( self::is_entity_token( $entity['key'] ?? null ) ) {
			$normalized['key'] = $entity['key'];
		}

		return $normalized;
	}

	/**
	 * Whether a value can be a core-data kind, name or key.
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	private static function is_entity_token( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $value );
	}
}
