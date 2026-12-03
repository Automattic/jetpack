<?php
/**
 * Promos: the registry helpers and the gates a registered promo passes before it shows.
 *
 * Internal to this package. The dashboard renders what is registered here, so there is no
 * versioned contract to hold.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

require_once __DIR__ . '/class-promo.php';
require_once __DIR__ . '/class-promo-registry.php';
require_once __DIR__ . '/dashboard-layout.php';
require_once __DIR__ . '/dashboard-sections.php';

/**
 * Registers a promo.
 *
 * @internal
 *
 * @since 0.20.0
 *
 * @param string $slug Promo identifier, namespaced like `acme/offer`.
 * @param array  $args Optional. Promo arguments.
 * @return Promo|false The registered promo on success, or false on failure.
 */
function register_promo( $slug, $args = array() ) {
	return Promo_Registry::get_instance()->register( $slug, $args );
}

/**
 * Retrieves the promos to show, ordered by `order` and then `slug`.
 *
 * @since 0.20.0
 *
 * @return Promo[] Ordered list of available promos.
 */
function get_available_promos() {
	return Promo_Registry::get_instance()->remember_available( __NAMESPACE__ . '\\compute_available_promos' );
}

/**
 * Applies the gates to the registered promos. Call `get_available_promos()` instead, which keeps
 * the result for the rest of the request so no promo's rule runs twice.
 *
 * @since 0.20.0
 *
 * @return Promo[] Ordered list of available promos.
 */
function compute_available_promos() {
	/** This filter is documented in projects/plugins/jetpack/_inc/lib/admin-pages/class-jetpack-redux-state-helper.php */
	if ( ! apply_filters( 'jetpack_show_promotions', true ) ) {
		return array();
	}

	$promos = array_values(
		array_filter(
			Promo_Registry::get_instance()->get_all_registered(),
			static function ( Promo $promo ) {
				// The Stats roles setting can let an editor or an author open the dashboard, and an
				// upgrade is not theirs to buy.
				return current_user_can( $promo->capability ) && $promo->is_available();
			}
		)
	);

	usort(
		$promos,
		static function ( Promo $a, Promo $b ) {
			return array( $a->order, $a->slug ) <=> array( $b->order, $b->slug );
		}
	);

	return $promos;
}

/**
 * Configures the promos.
 *
 * @since 0.20.0
 *
 * @return void
 */
function configure_promos() {
	add_filter( 'jetpack_admin_js_script_data', __NAMESPACE__ . '\\inject_promos_script_data', 20 );
	add_filter( 'jetpack-premium-analytics-wp-admin_boot_dependencies', __NAMESPACE__ . '\\add_promo_modules_to_boot_deps' );
}

/**
 * Adds the render module of each registered promo to the page import map as a dynamic dependency,
 * so the card can `import()` it. Without this the card falls back to the promo's own copy.
 *
 * Every registered promo, not every available one: an import map entry downloads nothing, and the
 * admin shell builds this map on pages where a promo's availability rule has no business running.
 *
 * @since $$next-version$$
 *
 * @param array $boot_dependencies Boot dependencies for the page.
 * @return array Updated boot dependencies.
 */
function add_promo_modules_to_boot_deps( $boot_dependencies ) {
	foreach ( Promo_Registry::get_instance()->get_all_registered() as $promo ) {
		if ( ! empty( $promo->render_module ) ) {
			$boot_dependencies[] = array(
				'import' => 'dynamic',
				'id'     => $promo->render_module,
			);
		}
	}

	return $boot_dependencies;
}

/**
 * Publishes the available promos as `premium_analytics.promos` in the script data.
 *
 * @since 0.20.0
 *
 * @param array $data The script data passed by the assets package.
 * @return array
 */
function inject_promos_script_data( array $data ): array {
	if ( ! Analytics::renders_dashboard() ) {
		return $data;
	}

	if ( ! isset( $data['premium_analytics'] ) || ! is_array( $data['premium_analytics'] ) ) {
		$data['premium_analytics'] = array();
	}

	$promos = array();

	foreach ( get_available_promos() as $promo ) {
		$payload = $promo->to_array();

		if ( 'section-footer' === $promo->placement ) {
			$section = get_registered_dashboard_section( DASHBOARD_NAME, $promo->target );

			if ( null === $section ) {
				/* translators: 1: Promo slug. 2: Namespaced dashboard section ID. */
				_doing_it_wrong( __FUNCTION__, esc_html( sprintf( __( 'Promo "%1$s" targets the unregistered dashboard section "%2$s".', 'jetpack-premium-analytics-pkg' ), $promo->slug, $promo->target ) ), 'jetpack-premium-analytics-$$next-version$$' );
				continue;
			}

			$payload['target'] = $section->slug;
		}

		$promos[] = $payload;
	}

	$data['premium_analytics']['promos'] = $promos;

	return $data;
}
