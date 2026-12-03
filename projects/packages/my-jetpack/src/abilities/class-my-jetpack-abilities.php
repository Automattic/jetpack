<?php
/**
 * My Jetpack abilities for the WordPress Abilities API.
 *
 * @package automattic/jetpack-my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack\Abilities;

use Automattic\Jetpack\My_Jetpack\Products;
use Automattic\Jetpack\My_Jetpack\REST_Products;
use Automattic\Jetpack\WP_Abilities\Registrar;

/**
 * Lets agents read which Jetpack products a site has, as My Jetpack shows them.
 */
class My_Jetpack_Abilities extends Registrar {

	const CATEGORY_SLUG = 'jetpack';

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_category_slug(): string {
		return self::CATEGORY_SLUG;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Shared with other Jetpack registrars, so the text matches theirs byte for byte.
	 */
	public static function get_category_definition(): array {
		return array(
			'label'       => 'Jetpack',
			'description' => 'Abilities provided by Jetpack.',
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public static function get_abilities(): array {
		return array(
			'jetpack-my-jetpack/list-products' => array(
				'label'               => __( 'List Jetpack products', 'jetpack-my-jetpack' ),
				'description'         => 'List the Jetpack products and features on this site, as My Jetpack shows them. Returns { products: [ { slug, name, status, active, owned, has_paid_plan } ] }, sorted by slug. `active` is true when the product is on and working. `owned` is true when the site has a plan for the product, its standalone plugin is installed, or it has been active before. `has_paid_plan` is true when a paid plan covers the product. `status` is My Jetpack\'s own value, such as active, inactive, needs_plan, plugin_absent, module_disabled, expired or site_connection_error. Filter with `active` and `owned`, for example owned=true and active=false for products the site has but is not using, or pass `slug` for one product. An unknown slug returns an empty list. Read-only.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'slug'   => array(
							'type'        => 'string',
							'description' => 'Only this product, for example backup, boost or jetpack-ai.',
						),
						'active' => array(
							'type'        => 'boolean',
							'description' => 'Only products that are active (true) or not active (false).',
						),
						'owned'  => array(
							'type'        => 'boolean',
							'description' => 'Only products the site owns (true) or does not own (false).',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'products' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'slug'          => array( 'type' => 'string' ),
									'name'          => array( 'type' => 'string' ),
									'status'        => array( 'type' => 'string' ),
									'active'        => array( 'type' => 'boolean' ),
									'owned'         => array( 'type' => 'boolean' ),
									'has_paid_plan' => array( 'type' => 'boolean' ),
								),
							),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'list_products' ),
				'permission_callback' => array( __CLASS__, 'can_view_products' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'public'       => true,
					'show_in_rest' => true,
					'mcp'          => array(
						'public' => true,
						'type'   => 'tool',
					),
				),
			),
		);
	}

	/**
	 * Same check as the `my-jetpack/v1/site/products` route.
	 *
	 * @return bool
	 */
	public static function can_view_products(): bool {
		return (bool) REST_Products::view_products_permissions_callback();
	}

	/**
	 * Execute: list-products.
	 *
	 * @param array|null $input Optional `slug`, `active` and `owned` filters.
	 * @return array
	 */
	public static function list_products( $input = null ): array {
		$input  = is_array( $input ) ? $input : array();
		$slug   = isset( $input['slug'] ) && is_string( $input['slug'] ) ? $input['slug'] : null;
		$active = isset( $input['active'] ) && is_bool( $input['active'] ) ? $input['active'] : null;
		$owned  = isset( $input['owned'] ) && is_bool( $input['owned'] ) ? $input['owned'] : null;

		$products = array();
		foreach ( Products::get_products_classes() as $class ) {
			// Several registry keys can share a class, such as "ai" and "jetpack-ai".
			$product_slug = $class::$slug;
			if ( isset( $products[ $product_slug ] ) || ( null !== $slug && $slug !== $product_slug ) ) {
				continue;
			}

			$status = $class::get_status();
			$row    = array(
				'slug'          => $product_slug,
				'name'          => (string) $class::get_name(),
				'status'        => $status,
				'active'        => in_array( $status, Products::$active_module_statuses, true ),
				'owned'         => (bool) $class::is_owned(),
				'has_paid_plan' => (bool) $class::has_paid_plan_for_product(),
			);

			if ( ( null !== $active && $active !== $row['active'] ) || ( null !== $owned && $owned !== $row['owned'] ) ) {
				continue;
			}
			$products[ $product_slug ] = $row;
		}

		ksort( $products );
		return array( 'products' => array_values( $products ) );
	}
}
