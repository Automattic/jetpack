<?php
/**
 * My Jetpack abilities for the WordPress Abilities API.
 *
 * @package automattic/jetpack-my-jetpack
 */

namespace Automattic\Jetpack\My_Jetpack\Abilities;

use Automattic\Jetpack\Connection\Manager as Connection_Manager;
use Automattic\Jetpack\My_Jetpack\Initializer;
use Automattic\Jetpack\My_Jetpack\Products;
use Automattic\Jetpack\My_Jetpack\Wpcom_Products;
use Automattic\Jetpack\WP_Abilities\Registrar;
use WP_Error;

/**
 * Lets agents list every Jetpack product and its status, as My Jetpack shows them.
 */
class My_Jetpack_Abilities extends Registrar {

	const CATEGORY_SLUG = 'jetpack';

	/**
	 * Statuses that count as `active`: what My Jetpack shows as running (RUNNING_ON_PLAN_STATUSES), plus can_upgrade.
	 */
	const ACTIVE_STATUSES = array(
		Products::STATUS_ACTIVE,
		Products::STATUS_CAN_UPGRADE,
		Products::STATUS_NEEDS_ATTENTION__WARNING,
		Products::STATUS_NEEDS_ATTENTION__ERROR,
		Products::STATUS_EXPIRING_SOON,
	);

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
	 * Must match {@see \Automattic\Jetpack\Connection\Abilities\Connection_Abilities::get_category_definition()}.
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
				'description'         => 'List every Jetpack product, bundle and feature on this site with the status My Jetpack gives it, sorted by slug. `active` is true when the product is running: status active, can_upgrade, expiring, needs_attention_warning or needs_attention_error (running, but a backup failed or threats were found). It is false for expired, site_connection_error, user_connection_error, inactive, module_disabled, needs_plan, needs_activation, needs_first_site_connection, plugin_absent and plugin_absent_with_plan (a plan without its plugin installed). `owned` is true when the product is active now, has been active before, has a free or paid plan, or has its standalone plugin installed; owning is not paying. `has_paid_plan` is true when a paid plan or bundle covers the product. For what the site pays for but is not using, filter owned=true and active=false, then keep rows where `has_paid_plan` is true. Pass `slug` for one product; an unknown slug returns an empty list. Returns an error when WordPress.com cannot be reached to read the site\'s plans. Read-only.',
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
							'description' => 'Only products that are running (true) or not (false). See the ability description for which statuses count.',
						),
						'owned'  => array(
							'type'        => 'boolean',
							'description' => 'Only products the site has (true) or does not have (false): active now or before, on a free or paid plan, or with its standalone plugin installed. Owning is not paying; check has_paid_plan.',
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
	 * Same check as the My Jetpack page, which offline mode narrows to plugin managers.
	 *
	 * @return bool
	 */
	public static function can_view_products(): bool {
		return (bool) Initializer::current_user_can_access_page();
	}

	/**
	 * Execute: list-products.
	 *
	 * @param array|null $input Optional `slug`, `active` and `owned` filters.
	 * @return array|WP_Error
	 */
	public static function list_products( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$slug  = isset( $input['slug'] ) && is_string( $input['slug'] ) ? $input['slug'] : null;
		// WP 7.0 passes GET query-string values through uncast, such as "false".
		$active = isset( $input['active'] ) ? rest_sanitize_boolean( $input['active'] ) : null;
		$owned  = isset( $input['owned'] ) ? rest_sanitize_boolean( $input['owned'] ) : null;

		// Products read ownership from this lookup and treat a failure as "not owned".
		if ( ( new Connection_Manager() )->is_connected() && is_wp_error( Wpcom_Products::get_site_current_purchases() ) ) {
			return new WP_Error(
				'my_jetpack_purchases_unavailable',
				__( 'Could not read this site\'s plans from WordPress.com, so which products it owns or pays for is unknown. Retry shortly.', 'jetpack-my-jetpack' )
			);
		}

		$products = array();
		$seen     = array();
		foreach ( Products::get_products_classes() as $class ) {
			// Several registry keys can share a class, such as "ai" and "jetpack-ai".
			$product_slug = $class::$slug;
			if ( isset( $seen[ $product_slug ] ) || ( null !== $slug && $slug !== $product_slug ) ) {
				continue;
			}
			$seen[ $product_slug ] = true;

			$status = (string) $class::get_status();
			$row    = array(
				'slug'          => $product_slug,
				'name'          => (string) $class::get_name(),
				'status'        => $status,
				'active'        => in_array( $status, self::ACTIVE_STATUSES, true ),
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
