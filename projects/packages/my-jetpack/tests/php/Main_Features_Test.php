<?php

namespace Automattic\Jetpack\My_Jetpack;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Current_Plan;
use Automattic\Jetpack\Status\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the main features catalog.
 *
 * @package automattic/my-jetpack
 * @see \Automattic\Jetpack\My_Jetpack\Main_Features
 */
class Main_Features_Test extends TestCase {

	public function test_rest_state_omits_page_load_admin_pages() {
		global $_registered_pages;
		$original          = $_registered_pages;
		$_registered_pages = array(
			'jetpack_page_jetpack-forms'  => true,
			'toplevel_page_jetpack-boost' => true,
		);
		try {
			$this->assertArrayNotHasKey( 'available_admin_pages', Main_Features::get_state( true ) );
		} finally {
			$_registered_pages = $original;
		}
	}

	public function test_local_catalog_keeps_cloud_cards_and_local_plugin_metadata_without_ownership() {
		$plugins = function () {
			return array( 'jetpack-boost-dev/jetpack-boost.php' => array( 'Name' => 'Boost' ) );
		};
		// The SEO card shows only where Jetpack offers its module, with or without the mock plugin loaded.
		$seo_module         = static function ( $modules ) {
			return array_merge( (array) $modules, array( Main_Features::SEO_MODULE ) );
		};
		$seo_module_version = static function ( $modules ) {
			return array_merge( (array) $modules, array( Main_Features::SEO_MODULE => '1.0' ) );
		};
		add_filter( 'all_plugins', $plugins );
		add_filter( 'jetpack_get_available_standalone_modules', $seo_module );
		add_filter( 'jetpack_get_available_modules', $seo_module_version );
		try {
			$state    = Main_Features::get_state( true );
			$features = array_column( $state['features'], null, 'slug' );
			$offered  = array_filter( Main_Features::get_feature_definitions(), fn( $definition ) => $definition['delivery']['jetpack'] || '' !== $definition['delivery']['plugin'] );
			$this->assertSame( array_keys( $offered ), array_keys( array_intersect_key( $offered, $features ) ) );
			$this->assertSame( Main_Features::PLUGIN_INACTIVE, $features['boost']['plugin_status'] );
			$this->assertSame( 'jetpack-boost-dev/jetpack-boost.php', Main_Features::get_plugin_file( 'jetpack-boost', Products\Boost::class ) );
			$this->assertSame( admin_url( 'admin.php?page=jetpack-boost' ), $features['boost']['manage_url'] );
			$this->assertSame( '', $features['protect-dashboard']['manage_url'] );
			$this->assertSame( '', $features['jetpack-ai']['manage_url'] );
			$this->assertSame( Main_Features::get_module_groups(), $state['module_groups'] );
			foreach ( $features as $feature ) {
				$this->assertNull( $feature['upgrade'] );
				$this->assertArrayNotHasKey( 'included', $feature );
				foreach ( $feature['plans'] as $plan ) {
					$this->assertArrayNotHasKey( 'owned', $plan );
				}
			}
		} finally {
			remove_filter( 'all_plugins', $plugins );
			remove_filter( 'jetpack_get_available_standalone_modules', $seo_module );
			remove_filter( 'jetpack_get_available_modules', $seo_module_version );
		}
	}

	public function test_local_catalog_links_protect_to_its_page_once_the_dashboard_loads() {
		do_action( 'jetpack_protect_dashboard_initialized' );
		try {
			$features = array_column( Main_Features::get_state( true )['features'], null, 'slug' );
			$this->assertSame( admin_url( 'admin.php?page=jetpack-protect' ), $features['protect-dashboard']['manage_url'] );
		} finally {
			unset( $GLOBALS['wp_actions']['jetpack_protect_dashboard_initialized'] );
		}
	}

	/**
	 * Seed the catalog independently of other test classes' user caches.
	 */
	public function setUp(): void {
		parent::setUp();
		$user = wp_insert_user(
			array(
				'user_login' => 'feature_catalog_admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( is_wp_error( $user ) ? username_exists( 'feature_catalog_admin' ) : $user );
		Wpcom_Products::reset_request_failures();
		Wpcom_Products::reset_purchases_cache();
		$this->own( array() );
		$this->set_pro_available( false );
	}

	/**
	 * @param bool $available Whether Pro is on sale.
	 */
	private function set_pro_available( $available ) {
		$products = (object) array();
		foreach ( array( 'jetpack_pro_yearly', 'jetpack_pro_bi_yearly', 'jetpack_complete', 'jetpack_complete_bi_yearly', 'jetpack_complete_monthly', 'jetpack_backup_t1_yearly' ) as $slug ) {
			$products->$slug = (object) array(
				'available'     => str_starts_with( $slug, 'jetpack_pro_' ) ? $available : true,
				'cost'          => 348,
				'currency_code' => 'USD',
				'product_term'  => str_ends_with( $slug, '_monthly' ) ? 'month' : ( str_ends_with( $slug, '_bi_yearly' ) ? 'two years' : 'year' ),
			);
		}
		$filter = static fn() => array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( $products, JSON_UNESCAPED_SLASHES ),
		);
		add_filter( 'pre_http_request', $filter );
		Wpcom_Products::get_products( true );
		remove_filter( 'pre_http_request', $filter );
	}

	/**
	 * Runs $callback under a locale of its own, so the definitions are built afresh.
	 *
	 * @param string   $locale   A locale no other test uses.
	 * @param callable $callback What to run.
	 * @return mixed What $callback returns.
	 */
	private function in_fresh_locale( $locale, callable $callback ) {
		$filter = static fn() => $locale;
		add_filter( 'locale', $filter );
		try {
			return $callback();
		} finally {
			remove_filter( 'locale', $filter );
		}
	}

	/**
	 * Every entry carries the fields a feature card needs.
	 */
	public function test_every_feature_carries_the_required_fields() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			foreach ( array( 'name', 'description', 'long_description', 'icon', 'docs_url', 'delivery' ) as $key ) {
				$this->assertNotEmpty( $feature[ $key ] ?? null, "Feature {$slug} has no {$key}." );
			}

			$this->assertIsBool( $feature['delivery']['jetpack'] ?? null, "Feature {$slug} has no jetpack flag." );
			$this->assertIsString( $feature['delivery']['plugin'] ?? null, "Feature {$slug} has no plugin slug." );
			$this->assertIsBool( $feature['delivery']['free'] ?? null, "Feature {$slug} has no free flag." );
		}
	}

	/**
	 * A product key must name a product the My Jetpack registry knows.
	 */
	public function test_product_keys_resolve_to_real_products() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			if ( empty( $feature['product'] ) ) {
				continue;
			}

			$this->assertNotNull(
				Products::get_product_class( $feature['product'] ),
				"Feature {$slug} names an unknown product: {$feature['product']}"
			);
		}
	}

	/**
	 * A feature switched by neither a product nor a module has nothing to toggle and can
	 * only be linked to. Every feature now carries one, Activity Log included.
	 */
	public function test_every_feature_has_a_product_or_a_module() {
		$unswitchable = array_keys(
			array_filter(
				Main_Features::get_feature_definitions(),
				fn( $feature ) => empty( $feature['product'] ) && empty( $feature['module'] )
			)
		);

		$this->assertSame( array(), $unswitchable, 'These features offer nothing to switch.' );
	}

	/**
	 * A module listed twice, or one a main feature already switches, would never show where it
	 * is listed. A feature's module is its own, or else the one its product is named after.
	 */
	public function test_module_groups_list_each_module_once_and_skip_main_features() {
		// The modules a product owns under a different name. That map lives in the UI's
		// `PRODUCT_MODULES`, which this package's PHP cannot read.
		$product_modules = array( 'vaultpress', 'publicize', 'contact-form', 'ai' );

		$grouped = array_merge( ...array_column( Main_Features::get_module_groups(), 'modules' ) );
		$covered = array_merge(
			$product_modules,
			array_map(
				fn( $definition ) => empty( $definition['module'] ) ? ( $definition['product'] ?? '' ) : $definition['module'],
				Main_Features::get_feature_definitions()
			)
		);

		$this->assertSame( array_unique( $grouped ), $grouped );
		$this->assertSame( array(), array_values( array_intersect( $grouped, array_filter( $covered ) ) ) );
	}

	/**
	 * Login protection sits with Protect, under the Security filter, Shortlinks with Engagement, and Infinite Scroll in Other.
	 */
	public function test_module_groups_place_the_regrouped_modules() {
		$groups = array_column( Main_Features::get_module_groups(), 'modules', 'label' );

		$this->assertContains( 'protect', $groups['Protect'] );
		$this->assertSame( array( 'security' ), array_column( Main_Features::get_module_groups(), 'groups', 'label' )['Protect'] );
		$this->assertContains( 'shortlinks', $groups['Engagement'] );
		$this->assertNotContains( 'infinite-scroll', array_merge( ...array_values( $groups ) ) );
	}

	/**
	 * Features lists either the SEO card or its modules' rows, never both and never neither.
	 *
	 * @dataProvider provide_seo_card_cases
	 * @param bool $offered    Whether Jetpack offers the SEO card's module.
	 * @param bool $host_hides Whether the host hides the SEO card.
	 */
	#[DataProvider( 'provide_seo_card_cases' )]
	public function test_seo_card_replaces_its_module_rows_only_where_it_shows( $offered, $host_hides ) {
		$standalone = static fn( $modules ) => array_merge( (array) $modules, array( Main_Features::SEO_MODULE ) );
		$versioned  = static fn( $modules ) => array_merge( (array) $modules, array( Main_Features::SEO_MODULE => '1.0' ) );
		$visibility = static fn( $states ) => array_merge( (array) $states, array( 'seo' => 'hidden' ) );
		if ( $offered ) {
			add_filter( 'jetpack_get_available_standalone_modules', $standalone );
			add_filter( 'jetpack_get_available_modules', $versioned );
		}
		if ( $host_hides ) {
			add_filter( 'jetpack_my_jetpack_feature_visibility', $visibility );
		}
		try {
			$state = Main_Features::get_state( true );
			$shows = in_array( 'seo', array_column( $state['features'], 'slug' ), true );

			$this->assertSame( $offered && ! $host_hides, $shows );
			$this->assertSame(
				$shows ? Main_Features::SEO_CARD_MODULES : array(),
				array_values( array_intersect( Main_Features::SEO_CARD_MODULES, $state['hidden_modules'] ) )
			);
			// The rows' words still find their switch.
			$this->assertSame( $shows, str_contains( array_column( $state['features'], 'search_terms', 'slug' )['seo'] ?? '', 'Sitemaps' ) );
		} finally {
			remove_filter( 'jetpack_get_available_standalone_modules', $standalone );
			remove_filter( 'jetpack_get_available_modules', $versioned );
			remove_filter( 'jetpack_my_jetpack_feature_visibility', $visibility );
		}
	}

	/**
	 * @return array<string, array{bool, bool}>
	 */
	public static function provide_seo_card_cases() {
		return array(
			'not offered'         => array( false, false ),
			'offered'             => array( true, false ),
			'offered, host hides' => array( true, true ),
		);
	}

	/**
	 * The essential set is what a site is nudged towards, so it is asserted explicitly
	 * rather than left to whoever edits the catalog next.
	 */
	public function test_essential_features_are_the_expected_four() {
		$essential = array_keys(
			array_filter( Main_Features::get_feature_definitions(), fn( $feature ) => ! empty( $feature['essential'] ) )
		);
		sort( $essential );

		$this->assertSame( array( 'boost', 'jetpack-forms', 'protect-dashboard', 'stats' ), $essential );
	}

	/**
	 * The page reads this without Jetpack's module list, so it must match the modules that need an account.
	 */
	public function test_features_that_need_an_account_say_so() {
		$features = array_column( Main_Features::get_features( true ), 'needs_account', 'slug' );
		$slugs    = array_keys( array_filter( $features ) );
		sort( $slugs );

		$this->assertSame( array( 'activity-log', 'backup', 'jetpack-ai', 'newsletter', 'social' ), $slugs );
	}

	/**
	 * @dataProvider provide_local_flags
	 * @param bool $local Whether the catalog is built for offline Features.
	 */
	#[DataProvider( 'provide_local_flags' )]
	public function test_forms_names_its_cloud_parts_only_offline( $local ) {
		$forms = array_column( Main_Features::get_features( $local ), 'long_description', 'slug' )['jetpack-forms'];

		$this->assertSame( $local, str_contains( $forms, 'need a WordPress.com connection' ) );
		$this->assertSame( ! $local, str_contains( $forms, 'Upgrade' ) );
	}

	public static function provide_local_flags() {
		return array(
			'offline' => array( true ),
			'online'  => array( false ),
		);
	}

	/**
	 * Every feature's artwork ships with the package, under the name its URL points at.
	 */
	public function test_every_feature_has_a_bundled_image() {
		foreach ( Main_Features::get_features() as $feature ) {
			$path = 'components/my-jetpack-tab-panel/features/images/' . $feature['slug'] . '.webp';

			$this->assertFileExists( dirname( __DIR__, 2 ) . '/_inc/' . $path, "Feature {$feature['slug']} has no image." );
			$this->assertStringEndsWith( $path, $feature['screenshot'] );
		}
	}

	/**
	 * The band palette lives in TypeScript and is keyed by slug, so only the catalog can
	 * say whether a key still matches a feature; a stale one falls back to a wrong color.
	 */
	public function test_every_feature_has_a_band_palette() {
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/_inc/components/my-jetpack-tab-panel/features/band-palette.ts' );
		$body   = substr( $source, (int) strpos( $source, 'PALETTES' ) );

		preg_match_all( "/^\t'?([a-z0-9-]+)'?: \[/m", $body, $matches );

		$keys  = $matches[1];
		$slugs = array_keys( Main_Features::get_feature_definitions() );
		sort( $keys );
		sort( $slugs );

		$this->assertSame( $slugs, $keys );
	}

	/**
	 * These are rendered as links straight into the page, so a typo'd or
	 * non-https value would ship a broken card or a mixed-content warning.
	 */
	public function test_urls_are_absolute_https() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			$urls = array(
				'docs_url'   => $feature['docs_url'],
				'plugin_url' => $feature['delivery']['plugin_url'] ?? '',
			);

			foreach ( array_filter( $urls ) as $key => $url ) {
				$this->assertNotFalse(
					filter_var( $url, FILTER_VALIDATE_URL ),
					"Feature {$slug} has an invalid {$key}: {$url}"
				);
				$this->assertSame(
					'https',
					wp_parse_url( $url, PHP_URL_SCHEME ),
					"Feature {$slug} has a non-https {$key}: {$url}"
				);
			}
		}
	}

	/**
	 * Pinned so a product gaining or losing its own plugin has to be a deliberate change.
	 */
	public function test_standalone_plugins_are_the_expected_set() {
		$urls = array_filter(
			array_map(
				fn( $feature ) => $feature['delivery']['plugin_url'] ?? '',
				Main_Features::get_feature_definitions()
			)
		);
		ksort( $urls );

		$this->assertSame(
			array(
				'anti-spam'         => 'https://wordpress.org/plugins/akismet/',
				'backup'            => 'https://wordpress.org/plugins/jetpack-backup/',
				'blaze'             => 'https://wordpress.org/plugins/blaze-ads/',
				'boost'             => 'https://wordpress.org/plugins/jetpack-boost/',
				'crm'               => 'https://wordpress.org/plugins/zero-bs-crm/',
				'protect-dashboard' => 'https://wordpress.org/plugins/jetpack-protect/',
				'search'            => 'https://wordpress.org/plugins/jetpack-search/',
				'social'            => 'https://wordpress.org/plugins/jetpack-social/',
				'stats'             => 'https://wordpress.org/plugins/jetpack-stats/',
				'videopress'        => 'https://wordpress.org/plugins/jetpack-videopress/',
			),
			$urls
		);
	}

	/**
	 * A product that declares its own plugin must link to that plugin, and a product that
	 * only ships in Jetpack must not claim a standalone one.
	 */
	public function test_standalone_urls_match_the_product_plugin_slug() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			if ( empty( $feature['product'] ) ) {
				continue;
			}

			$product_class = Products::get_product_class( $feature['product'] );
			$plugin_slug   = $product_class::$plugin_slug;
			$expected      = ( $plugin_slug && Product::JETPACK_PLUGIN_SLUG !== $plugin_slug )
				? "https://wordpress.org/plugins/{$plugin_slug}/"
				: '';

			$this->assertSame(
				$expected,
				$feature['delivery']['plugin_url'] ?? '',
				"Feature {$slug} links to the wrong standalone plugin."
			);
		}
	}

	/**
	 * A standalone plugin needs both a name to show and a page to link to.
	 */
	public function test_standalone_name_and_url_come_together() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			$this->assertSame(
				empty( $feature['delivery']['plugin_name'] ),
				empty( $feature['delivery']['plugin_url'] ),
				"Feature {$slug} has a standalone plugin name or URL without the other."
			);
		}
	}

	/**
	 * A feature without a product needs an admin page to link to.
	 */
	public function test_features_without_a_product_have_an_admin_page() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			if ( empty( $feature['product'] ) ) {
				$this->assertNotEmpty( $feature['admin_page'] ?? '', "Feature {$slug} has neither a product nor an admin page." );
			}
		}
	}

	/**
	 * The free flag of a product-backed feature must agree with the product's own free offering.
	 */
	public function test_free_flag_matches_the_product_free_offering() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			if ( empty( $feature['product'] ) ) {
				continue;
			}

			$product_class = Products::get_product_class( $feature['product'] );

			$this->assertSame(
				(bool) $product_class::$has_free_offering,
				$feature['delivery']['free'],
				"Feature {$slug} disagrees with its product about having a free offering."
			);
		}
	}

	/**
	 * Pinned so a feature losing or gaining a free tier has to be a deliberate change.
	 */
	public function test_only_backup_and_blaze_cannot_be_used_without_paying() {
		$paid_only = array_keys(
			array_filter( Main_Features::get_feature_definitions(), fn( $feature ) => ! $feature['delivery']['free'] )
		);
		sort( $paid_only );

		$this->assertSame( array( 'backup', 'blaze' ), $paid_only );
	}

	/**
	 * A feature with a product page of its own must say what that page sells.
	 */
	public function test_features_with_an_interstitial_name_a_paid_product() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			if ( empty( $feature['interstitial'] ) ) {
				continue;
			}

			$this->assertNotEmpty(
				$feature['paid_product'] ?? '',
				"Feature {$slug} has an interstitial but no paid product."
			);
		}
	}

	/**
	 * The modal's free column must not appear for a feature that has no free tier, nor be missing for one that does.
	 */
	public function test_free_highlights_match_the_free_flag() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			$this->assertSame(
				$feature['delivery']['free'],
				! empty( $feature['free_highlights'] ),
				"Feature {$slug} disagrees with its free flag about having free highlights."
			);
		}
	}

	/**
	 * Only plans Jetpack sells today can be listed.
	 */
	public function test_plans_are_known_plans() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			foreach ( $feature['plans'] ?? array() as $plan ) {
				$this->assertContains(
					$plan,
					array( 'backup', 'security', 'pro', 'complete', 'growth' ),
					"Feature {$slug} lists an unknown plan: {$plan}"
				);
			}
		}
	}

	/**
	 * The grid renders in the order it arrives, so sorting is the catalog's job.
	 */
	public function test_features_are_sorted_alphabetically_by_name() {
		$names = array_column( Main_Features::get_features(), 'name' );

		$sorted = $names;
		usort( $sorted, 'strnatcasecmp' );

		$this->assertSame( $sorted, $names );
	}

	/**
	 * The plugin name and link are what the modal offers to install, so a feature
	 * delivered by a plugin has to carry both, and one delivered only by Jetpack neither.
	 */
	public function test_plugin_backed_features_name_and_link_their_plugin() {
		$features = array_column( Main_Features::get_features(), null, 'slug' );

		$this->assertSame( 'Akismet Anti-spam', $features['anti-spam']['plugin_name'] );
		$this->assertSame( 'https://wordpress.org/plugins/akismet/', $features['anti-spam']['plugin_url'] );
		$this->assertSame( '', $features['activity-log']['plugin_name'] );
		$this->assertSame( '', $features['activity-log']['plugin_url'] );
	}

	/**
	 * The pills filter on feature groups, so every feature has to carry the key they read.
	 */
	public function test_every_feature_carries_the_keys_the_grid_reads() {
		foreach ( Main_Features::get_features() as $feature ) {
			foreach ( array( 'slug', 'name', 'description', 'icon', 'essential', 'plans', 'groups', 'in_jetpack', 'plugin', 'plugin_status' ) as $key ) {
				$this->assertArrayHasKey( $key, $feature, "Feature {$feature['slug']} is missing {$key}" );
			}

			$this->assertIsArray( $feature['plans'] );
		}
	}

	/**
	 * @dataProvider provide_pro_availability
	 * @param bool $available Whether Pro is on sale.
	 */
	#[DataProvider( 'provide_pro_availability' )]
	public function test_plan_badges_name_the_bundles_that_include_a_feature( $available ) {
		$this->set_pro_available( $available );
		$features = array_column( Main_Features::get_features(), 'plans', 'slug' );
		$backup   = array_column( $features['backup'], 'name', 'slug' );

		$this->assertArrayHasKey( 'security', $backup );
		$this->assertSame( $available, isset( $backup['pro'] ) );
		$this->assertArrayHasKey( 'complete', $backup );
		// Blaze is not sold in a bundle, so it earns no badges.
		$this->assertSame( array(), $features['blaze'] );
	}

	/**
	 * My Jetpack runs from whichever plugin bundles it, and that is the one plugin a
	 * switch here must never turn off.
	 */
	public function test_the_hosting_plugin_is_read_from_the_package_path() {
		$this->assertSame(
			'jetpack-boost',
			Main_Features::plugin_slug_from_path(
				'/srv/wp-content/plugins',
				'/srv/wp-content/plugins/jetpack-boost/jetpack_vendor/automattic/jetpack-my-jetpack/src'
			)
		);

		$this->assertSame(
			'jetpack',
			Main_Features::plugin_slug_from_path(
				'/srv/wp-content/plugins/',
				'/srv/wp-content/plugins/jetpack/jetpack_vendor/automattic/jetpack-my-jetpack/src'
			)
		);

		// A package loaded from outside the plugin directory hosts nothing.
		$this->assertSame(
			'',
			Main_Features::plugin_slug_from_path( '/srv/wp-content/plugins', '/srv/monorepo/packages/my-jetpack/src' )
		);
	}

	/**
	 * With every gated module on offer, a feature Jetpack does not switch must have a plugin to install instead.
	 */
	public function test_every_feature_can_be_switched_somewhere() {
		$gated = array( 'monetize', 'protect-dashboard' );
		$offer = static function ( $modules ) use ( $gated ) {
			return array_merge( (array) $modules, $gated );
		};
		// Earlier tests may load the mock Jetpack plugin, which moves get_available() off the standalone filter.
		$jetpack_offer = static function ( $modules ) use ( $gated ) {
			return array_merge( (array) $modules, array_fill_keys( $gated, '1.0' ) );
		};
		// Definitions are memoized per locale, so a locale nothing else uses gets a fresh build.
		$locale = static function () {
			return 'every_module_on_offer';
		};
		add_filter( 'jetpack_get_available_standalone_modules', $offer );
		add_filter( 'jetpack_get_available_modules', $jetpack_offer, PHP_INT_MAX );
		add_filter( 'locale', $locale );

		$definitions = Main_Features::get_feature_definitions();

		remove_filter( 'jetpack_get_available_standalone_modules', $offer );
		remove_filter( 'jetpack_get_available_modules', $jetpack_offer, PHP_INT_MAX );
		remove_filter( 'locale', $locale );
		foreach ( $definitions as $slug => $definition ) {
			$this->assertTrue(
				$definition['delivery']['jetpack'] || '' !== $definition['delivery']['plugin'],
				"Feature {$slug} can be switched neither in Jetpack nor by a plugin"
			);
		}
	}

	/**
	 * A mapped plugin must be the product's own standalone plugin, or Install fetches the wrong one.
	 */
	public function test_plugins_match_the_product_standalone_plugin() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $definition ) {
			$product_class = isset( $definition['product'] ) ? Products::get_product_class( $definition['product'] ) : null;

			if ( ! $product_class ) {
				continue;
			}

			// Asserted both ways round: a product that ships a plugin must name it, and one
			// that does not must name nothing. Skipping the empty case would let a feature
			// lose its plugin — and with it the only control its card would offer.
			$expected = $product_class::$has_standalone_plugin ? $product_class::$plugin_slug : '';

			$this->assertSame(
				$expected,
				$definition['delivery']['plugin'],
				"Feature {$slug} names the wrong standalone plugin"
			);
		}
	}

	/**
	 * The REST route accepts exactly these, so the list is its allowlist.
	 */
	public function test_switchable_plugins_are_jetpack_and_the_mapped_plugins() {
		$plugins = Main_Features::get_switchable_plugins();

		$this->assertContains( 'jetpack', $plugins );
		$this->assertContains( 'blaze-ads', $plugins );
		$this->assertNotContains( '', $plugins );
		$this->assertSame( array_values( array_unique( $plugins ) ), $plugins );
	}

	/**
	 * A plugin that is not on disk reads as not installed rather than inactive.
	 */
	public function test_a_missing_plugin_reads_as_not_installed() {
		$this->assertSame( Main_Features::PLUGIN_NOT_INSTALLED, Main_Features::get_plugin_status( 'zero-bs-crm' ) );
	}

	/**
	 * A feature a host hid is left out, by its own slug or by its module's.
	 */
	public function test_features_a_host_hid_are_left_out() {
		$hide = function ( $states ) {
			$states['search']        = 'hidden';
			$states['subscriptions'] = 'hidden';
			return $states;
		};
		add_filter( 'jetpack_my_jetpack_feature_visibility', $hide );

		$slugs = array_column( Main_Features::get_features(), 'slug' );

		remove_filter( 'jetpack_my_jetpack_feature_visibility', $hide );

		$this->assertNotContains( 'search', $slugs );
		$this->assertNotContains( 'newsletter', $slugs );
		$this->assertContains( 'stats', $slugs );
	}

	/**
	 * A feature listing Jetpack Complete must offer a way to buy it.
	 */
	public function test_every_feature_in_complete_has_an_upgrade() {
		foreach ( Main_Features::get_features() as $feature ) {
			if ( ! in_array( 'complete', array_column( $feature['plans'], 'slug' ), true ) ) {
				continue;
			}

			$this->assertNotEmpty( $feature['upgrade']['path'], "Feature {$feature['slug']} lists Complete but has no upgrade." );
			$this->assertNotEmpty( $feature['upgrade']['name'], "Feature {$feature['slug']} does not name what its upgrade sells." );
		}
	}

	/**
	 * Fakes the site's purchases, so ownership is read without a request to WordPress.com.
	 *
	 * @param string[] $product_slugs The WordPress.com product slugs the site pays for.
	 * @param string   $expiry_status The purchases' expiry status.
	 */
	private function own( array $product_slugs, $expiry_status = 'active' ) {
		$purchases = array_map(
			fn( $slug ) => (object) array(
				'product_slug'  => $slug,
				'expiry_status' => $expiry_status,
				'expiry_date'   => gmdate( 'Y-m-d H:i:s', strtotime( '+1 year' ) ),
			),
			$product_slugs
		);

		set_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY, $purchases, HOUR_IN_SECONDS );
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => array() ), HOUR_IN_SECONDS );
	}

	/**
	 * Clears the faked purchases.
	 */
	public function tearDown(): void {
		delete_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY );
		delete_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY );
		parent::tearDown();
	}

	/**
	 * A site that owns Complete is offered no upgrade, including features with no product of their own.
	 */
	public function test_no_upgrade_for_a_site_that_owns_complete() {
		$this->own( array( 'jetpack_complete' ) );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );

		foreach ( array( 'activity-log', 'podcast', 'jetpack-forms', 'newsletter', 'anti-spam' ) as $slug ) {
			$this->assertSame( '', $upgrades[ $slug ]['path'], "Feature {$slug} still offers an upgrade to a Complete site." );
		}
	}

	/**
	 * A host's upgrade URL reaches only a site that has something to buy, and only as a web address.
	 *
	 * @dataProvider provide_host_upgrade_urls
	 *
	 * @param string[]    $owned    The products the site pays for.
	 * @param string      $url      The URL the host sends.
	 * @param string|null $expected The URL the feature carries, '' when the host sells nothing, or null for none.
	 */
	#[DataProvider( 'provide_host_upgrade_urls' )]
	public function test_host_upgrade_url( $owned, $url, $expected ) {
		$this->own( $owned );
		$send_to_host = static function ( $upgrade ) use ( $url ) {
			return array_merge( $upgrade, array( 'url' => $url ) );
		};
		add_filter( 'jetpack_feature_upgrade', $send_to_host );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );
		remove_filter( 'jetpack_feature_upgrade', $send_to_host );

		$this->assertSame( $expected, $upgrades['backup']['url'] ?? null );
	}

	/**
	 * Data provider for test_host_upgrade_url.
	 *
	 * @return array
	 */
	public static function provide_host_upgrade_urls() {
		return array(
			'no plan'         => array( array(), 'https://example.com/plans', 'https://example.com/plans' ),
			'owns Complete'   => array( array( 'jetpack_complete' ), 'https://example.com/plans', null ),
			'javascript: URL' => array( array(), 'javascript:alert(1)', null ),
			'sells nothing'   => array( array(), '', '' ),
		);
	}

	/**
	 * The Learn more link goes through a redirect, with its own source on WordPress.com.
	 *
	 * @dataProvider provide_info_url_sources
	 *
	 * @param array  $constants The hosting constants the site defines.
	 * @param string $source    The redirect source the Backup feature carries.
	 */
	#[DataProvider( 'provide_info_url_sources' )]
	public function test_info_url_is_a_redirect( $constants, $source ) {
		$info_urls = array();
		foreach ( $constants as $name => $value ) {
			Constants::set_constant( $name, $value );
		}
		Cache::clear();
		try {
			$info_urls = array_column( Main_Features::get_features(), 'info_url', 'slug' );
		} finally {
			foreach ( array_keys( $constants ) as $name ) {
				Constants::clear_single_constant( $name );
			}
			Cache::clear();
		}

		$this->assertStringStartsWith( "https://jetpack.com/redirect/?source={$source}&", $info_urls['backup'] );
	}

	/**
	 * Data provider for test_info_url_is_a_redirect.
	 *
	 * @return array
	 */
	public static function provide_info_url_sources() {
		return array(
			'self-hosted'          => array( array(), 'my-jetpack-learn-more-backup' ),
			'WordPress.com Simple' => array( array( 'IS_WPCOM' => true ), 'my-jetpack-learn-more-wpcom-backup' ),
			'WordPress.com Atomic' => array(
				array(
					'ATOMIC_SITE_ID'       => 1,
					'ATOMIC_CLIENT_ID'     => 2,
					'WPCOMSH__PLUGIN_FILE' => true,
				),
				'my-jetpack-learn-more-wpcom-backup',
			),
		);
	}

	/**
	 * A host's documentation URL reaches only the feature it names, and only as a web address.
	 *
	 * @dataProvider provide_host_docs_urls
	 *
	 * @param string $url      The URL the host sends for the Backup feature.
	 * @param string $expected The docs URL the Backup feature carries.
	 */
	#[DataProvider( 'provide_host_docs_urls' )]
	public function test_host_docs_url( $url, $expected ) {
		$send_to_host = static function ( $docs_url, $slug ) use ( $url ) {
			return 'backup' === $slug ? $url : $docs_url;
		};
		add_filter( 'jetpack_my_jetpack_feature_docs_url', $send_to_host, 10, 2 );

		$docs_urls = array_column( Main_Features::get_features(), 'docs_url', 'slug' );
		remove_filter( 'jetpack_my_jetpack_feature_docs_url', $send_to_host, 10 );

		$this->assertSame( $expected, $docs_urls['backup'] );
		$this->assertSame( 'https://jetpack.com/support/blaze/', $docs_urls['blaze'] );
	}

	/**
	 * Data provider for test_host_docs_url.
	 *
	 * @return array
	 */
	public static function provide_host_docs_urls() {
		return array(
			'host URL'        => array( 'https://example.com/backups/', 'https://example.com/backups/' ),
			'javascript: URL' => array( 'javascript:alert(1)', 'https://jetpack.com/support/backup/' ),
			'mailto: URL'     => array( 'mailto:support@example.com', 'https://jetpack.com/support/backup/' ),
		);
	}

	/**
	 * A product's purchase link follows its feature's host URL, asked for from the Overview once per
	 * description; a bundle's never does.
	 *
	 * @dataProvider provide_host_upgrade_urls
	 *
	 * @param string[]    $owned       The products the site pays for.
	 * @param string      $url         The URL the host sends.
	 * @param string|null $feature_url The URL the feature carries, '' when the host sells nothing, or null for none.
	 */
	#[DataProvider( 'provide_host_upgrade_urls' )]
	public function test_host_purchase_url_for_a_product( $owned, $url, $feature_url ) {
		$this->own( $owned );
		$asked        = array();
		$send_to_host = static function ( $upgrade, $slug ) use ( $url, &$asked ) {
			$asked[ $slug ][] = $upgrade['back_url'] ?? null;
			return array_merge( $upgrade, array( 'url' => $url ) );
		};
		add_filter( 'jetpack_feature_upgrade', $send_to_host, 10, 2 );

		$info       = Products\Backup::get_wpcom_info();
		$bundle_url = Products\Complete::get_purchase_url();
		$asked_once = $asked;
		$later_url  = Products\Backup::get_purchase_url();
		remove_filter( 'jetpack_feature_upgrade', $send_to_host, 10 );

		$this->assertSame( $feature_url, $info['purchase_url'] );
		$this->assertSame( $feature_url, $info['host_purchase_url'] );
		$this->assertNull( $bundle_url );
		$this->assertSame( array( 'backup' => array( admin_url( 'admin.php?page=my-jetpack' ) ) ), $asked_once );
		$this->assertSame( $feature_url, $later_url );
		$this->assertCount( 2, $asked['backup'] ?? array() );
	}

	/**
	 * The info every page load builds says a host may sell a product without asking the host.
	 */
	public function test_static_product_info_flags_a_listening_host_without_asking_it() {
		$asked = 0;
		$spy   = static function ( $upgrade ) use ( &$asked ) {
			++$asked;
			return $upgrade;
		};

		$unheard = Products\Backup::get_info();
		add_filter( 'jetpack_feature_upgrade', $spy );
		$product = Products\Backup::get_info();
		$bundle  = Products\Complete::get_info();
		remove_filter( 'jetpack_feature_upgrade', $spy );

		$this->assertSame( 0, $asked );
		$this->assertArrayNotHasKey( 'host_purchase_url', $product );
		$this->assertTrue( $product['host_may_sell'] );
		$this->assertFalse( $bundle['host_may_sell'] );
		$this->assertFalse( $unheard['host_may_sell'] );
	}

	/**
	 * A host is told the link is on My Jetpack's Features tab and comes from My Jetpack; both stay out of the feature's data.
	 */
	public function test_upgrade_filter_gets_the_features_tab_as_back_url() {
		$back_urls = array();
		$sources   = array();
		$record    = static function ( $upgrade ) use ( &$back_urls, &$sources ) {
			$back_urls[] = $upgrade['back_url'] ?? null;
			$sources[]   = $upgrade['source'] ?? null;
			return $upgrade;
		};
		add_filter( 'jetpack_feature_upgrade', $record );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );
		remove_filter( 'jetpack_feature_upgrade', $record );

		$this->assertSame( array( admin_url( 'admin.php?page=my-jetpack#/features' ) ), array_values( array_unique( $back_urls ) ) );
		$this->assertSame( array( 'my-jetpack' ), array_values( array_unique( $sources ) ) );
		$this->assertArrayNotHasKey( 'back_url', $upgrades['backup'] );
		$this->assertArrayNotHasKey( 'source', $upgrades['backup'] );
	}

	/**
	 * A filter that returns something other than an array leaves the upgrade as it was.
	 */
	public function test_non_array_upgrade_filter_keeps_the_upgrade() {
		$before = array_column( Main_Features::get_features(), 'upgrade', 'slug' );
		add_filter( 'jetpack_feature_upgrade', '__return_empty_string' );

		$after = array_column( Main_Features::get_features(), 'upgrade', 'slug' );
		remove_filter( 'jetpack_feature_upgrade', '__return_empty_string' );

		$this->assertSame( $before, $after );
	}

	/**
	 * A host's changes apply to the read that builds the catalog and to the cached one, and leave with the host's filter.
	 */
	public function test_host_changes_apply_on_every_read_and_are_never_cached() {
		$host  = static function ( $definitions ) {
			$definitions['newsletter']['paid_feature']        = 'recurring-payments';
			$definitions['newsletter']['free_highlights']     = array( 'fee' => 'The plan sets the fee' );
			$definitions['newsletter']['included_highlights'] = array( 'Paid newsletters on every plan' );
			return $definitions;
		};
		$reads = $this->in_fresh_locale(
			'host_listens_before_the_first_read',
			static function () use ( $host ) {
				add_filter( 'jetpack_my_jetpack_feature_definitions', $host );
				$reads = array(
					'first read'  => Main_Features::get_feature_definitions()['newsletter'],
					'cached read' => Main_Features::get_feature_definitions()['newsletter'],
				);
				remove_filter( 'jetpack_my_jetpack_feature_definitions', $host );
				return $reads + array( 'host gone' => Main_Features::get_feature_definitions()['newsletter'] );
			}
		);

		foreach ( array( 'first read', 'cached read' ) as $read ) {
			$this->assertSame( 'recurring-payments', $reads[ $read ]['paid_feature'], $read );
			$this->assertSame( array( 'The plan sets the fee' ), $reads[ $read ]['free_highlights'], $read );
			$this->assertSame( array( 'Paid newsletters on every plan' ), $reads[ $read ]['included_highlights'], $read );
		}
		$this->assertArrayNotHasKey( 'paid_feature', $reads['host gone'] );
		$this->assertNotContains( 'The plan sets the fee', $reads['host gone']['free_highlights'] );
	}

	/**
	 * A host's empty included list reaches the site as empty, not as the free and paid lines merged.
	 */
	public function test_host_can_list_nothing_as_included() {
		$this->own( array( 'jetpack_complete' ) );
		$host   = static function ( $definitions ) {
			$definitions['search']['included_highlights'] = array();
			return $definitions;
		};
		$search = $this->in_fresh_locale(
			'host_lists_nothing_as_included',
			static function () use ( $host ) {
				add_filter( 'jetpack_my_jetpack_feature_definitions', $host );
				$search = array_column( Main_Features::get_features(), null, 'slug' )['search'];
				remove_filter( 'jetpack_my_jetpack_feature_definitions', $host );
				return $search;
			}
		);

		$this->assertSame( array(), $search['included_highlights'] );
	}

	/**
	 * A host callback that reads the catalog gets it unfiltered instead of running again, and its own changes still apply.
	 */
	public function test_host_callback_can_read_the_catalog() {
		$catalog = Main_Features::get_feature_definitions()['newsletter']['description'];
		$entries = 0;
		$inner   = null;
		$host    = static function ( $definitions ) use ( &$entries, &$inner ) {
			// Do not remove: without this return, a missing guard recurses until memory runs out.
			if ( ++$entries > 1 ) {
				return $definitions;
			}
			$inner                                    = Main_Features::get_feature_definitions()['newsletter']['description'];
			$definitions['newsletter']['description'] = 'Host description';
			return $definitions;
		};
		add_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		try {
			$outer = Main_Features::get_feature_definitions()['newsletter']['description'];
		} finally {
			remove_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		}

		$this->assertSame( 1, $entries, 'The filter ran inside its own callback' );
		$this->assertSame( $catalog, $inner );
		$this->assertSame( 'Host description', $outer );
	}

	/**
	 * Host results the catalog ignores.
	 *
	 * @return array[]
	 */
	public static function provide_ignored_host_changes() {
		return array(
			'an object, not an array'     => array( static fn( $d ) => (object) $d ),
			'an entry that is an object'  => array( static fn( $d ) => array_replace( $d, array( 'newsletter' => (object) $d['newsletter'] ) ) ),
			'a dropped feature'           => array( static fn( $d ) => array_diff_key( $d, array( 'newsletter' => true ) ) ),
			'an added feature'            => array( static fn( $d ) => $d + array( 'example' => $d['newsletter'] ) ),
			'a field hosts cannot change' => array( static fn( $d ) => array_replace_recursive( $d, array( 'boost' => array( 'delivery' => array( 'plugin' => 'hello-dolly' ) ) ) ) ),
			'a removed or mistyped field' => array( static fn( $d ) => array_replace( $d, array( 'newsletter' => array( 'paid_highlights' => 'One line' ) + array_diff_key( $d['newsletter'], array( 'description' => true ) ) ) ) ),
			'a string field given a bool' => array( static fn( $d ) => array_replace_recursive( $d, array( 'newsletter' => array( 'paid_feature' => true ) ) ) ),
			'a line that is not a string' => array( static fn( $d ) => array_replace_recursive( $d, array( 'newsletter' => array( 'paid_highlights' => array( array( 'text' => 'One line' ) ) ) ) ) ),
		);
	}

	/**
	 * @dataProvider provide_ignored_host_changes
	 *
	 * @param callable $host The host's filter callback.
	 */
	#[DataProvider( 'provide_ignored_host_changes' )]
	public function test_host_changes_the_catalog_ignores( $host ) {
		$catalog = Main_Features::get_feature_definitions();
		add_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		try {
			$filtered = Main_Features::get_feature_definitions();
		} finally {
			remove_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		}

		$this->assertSame( $catalog, $filtered );
	}

	/**
	 * Only Backup's card follows the plan instead of a switch.
	 */
	public function test_only_backup_is_plan_driven() {
		$plan_driven = array_keys( array_filter( array_column( Main_Features::get_features(), 'plan_driven', 'slug' ) ) );

		$this->assertSame( array( 'backup' ), $plan_driven );
	}

	/**
	 * Next to an older Jetpack plugin the module still decides Backup, so its card keeps the switch.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_backup_is_not_plan_driven_next_to_an_older_jetpack() {
		require_once __DIR__ . '/assets/older-jetpack-mock-plugin.txt';

		$backup = array_column( Main_Features::get_features(), null, 'slug' )['backup'];

		$this->assertFalse( $backup['plan_driven'] );
	}

	/**
	 * A paying site gets the catalog's own list where free and paid lines state limits, else both tiers' lines.
	 *
	 * @dataProvider provide_included_highlights
	 *
	 * @param string $slug   The feature slug.
	 * @param bool   $merged Whether the list is the free and paid lines together.
	 */
	#[DataProvider( 'provide_included_highlights' )]
	public function test_included_highlights( $slug, $merged ) {
		$this->own( array( 'jetpack_complete' ) );

		$feature = array_column( Main_Features::get_features(), null, 'slug' )[ $slug ];

		$this->assertTrue( $feature['included'] );
		$this->assertNotEmpty( $feature['included_highlights'] );
		$this->assertSame( $merged, array_merge( $feature['free_highlights'], $feature['paid_highlights'] ) === $feature['included_highlights'] );
	}

	/**
	 * Data provider for test_included_highlights.
	 *
	 * @return array
	 */
	public static function provide_included_highlights() {
		return array(
			'activity log' => array( 'activity-log', false ),
			'anti-spam'    => array( 'anti-spam', false ),
			'ai'           => array( 'jetpack-ai', false ),
			'search'       => array( 'search', false ),
			'videopress'   => array( 'videopress', false ),
			'newsletter'   => array( 'newsletter', false ),
			'stats'        => array( 'stats', true ),
		);
	}

	/**
	 * A paying site's heading names the most complete bundle it bought, else the product, else nothing;
	 * a site whose only purchase lapsed gets no included list (null).
	 *
	 * @dataProvider provide_included_with
	 *
	 * @param string[]    $purchases     Product slugs the site owns.
	 * @param string      $slug          The feature slug.
	 * @param string|null $expected      The expected `included_with`, or null for no included list.
	 * @param string[]    $site_features Site features a WordPress.com plan grants.
	 * @param string[]    $expired       Which of `$purchases` have expired.
	 * @param bool        $woa           Whether the site is WordPress.com on Atomic.
	 */
	#[DataProvider( 'provide_included_with' )]
	public function test_included_with( $purchases, $slug, $expected, $site_features = array(), $expired = array(), $woa = false ) {
		if ( $woa ) {
			Constants::set_constant( 'ATOMIC_SITE_ID', 1 );
			Constants::set_constant( 'ATOMIC_CLIENT_ID', 2 );
			Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', true );
		}
		Cache::clear();
		$this->own( $purchases );
		$owned = get_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY );
		foreach ( $owned as $purchase ) {
			$purchase->expiry_status = in_array( $purchase->product_slug, $expired, true ) ? 'expired' : 'active';
		}
		set_transient( Wpcom_Products::MY_JETPACK_PURCHASES_TRANSIENT_KEY, $owned, HOUR_IN_SECONDS );
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => $site_features ), HOUR_IN_SECONDS );

		$feature = array_column( Main_Features::get_features(), null, 'slug' )[ $slug ];

		Constants::clear_single_constant( 'ATOMIC_SITE_ID' );
		Constants::clear_single_constant( 'ATOMIC_CLIENT_ID' );
		Constants::clear_single_constant( 'WPCOMSH__PLUGIN_FILE' );
		Cache::clear();
		$this->assertTrue( $feature['included'] );
		$this->assertSame( $expected, $feature['included_with'] ?? null );
		$this->assertSame( null !== $expected, isset( $feature['included_highlights'] ) );
	}

	/**
	 * Data provider for test_included_with.
	 *
	 * @return array
	 */
	public static function provide_included_with() {
		return array(
			'ai alone'                     => array( array( 'jetpack_ai_yearly' ), 'jetpack-ai', 'Jetpack AI' ),
			'backup alone'                 => array( array( 'jetpack_backup_t1_yearly' ), 'backup', 'Jetpack VaultPress Backup' ),
			'bundle'                       => array( array( 'jetpack_complete' ), 'jetpack-ai', 'Jetpack Complete' ),
			'bigger bundle over smaller'   => array( array( 'jetpack_backup_t1_yearly', 'jetpack_complete' ), 'activity-log', 'Jetpack Complete' ),
			'bundle over product alone'    => array( array( 'jetpack_ai_yearly', 'jetpack_pro_yearly' ), 'jetpack-ai', 'Jetpack Pro' ),
			'free search and bundle'       => array( array( 'jetpack_search_free', 'jetpack_complete' ), 'search', 'Jetpack Complete' ),
			'WordPress.com plan, no sale'  => array( array(), 'activity-log', '', array( 'backups' ) ),
			'lapsed product alone'         => array( array( 'jetpack_search' ), 'search', null, array(), array( 'jetpack_search' ) ),
			'lapsed bundle, active one'    => array( array( 'jetpack_complete', 'jetpack_backup_t1_yearly' ), 'activity-log', 'Jetpack VaultPress Backup', array(), array( 'jetpack_complete' ) ),
			'free search, lapsed paid'     => array( array( 'jetpack_search_free', 'jetpack_search' ), 'search', null, array( 'search' ), array( 'jetpack_search' ) ),
			'Atomic plan with akismet'     => array( array(), 'anti-spam', '', array( 'akismet' ), array(), true ),
			'Atomic plan with paid Social' => array( array(), 'social', '', array( 'social-enhanced-publishing' ), array(), true ),
		);
	}

	/**
	 * Whether Backup counts as included follows the host's identifying feature.
	 *
	 * @dataProvider provide_backup_site_features
	 *
	 * @param string[] $site_features The site's active features.
	 * @param bool     $woa           Whether the site is WordPress.com on Atomic.
	 * @param bool     $included      Whether Backup counts as included.
	 */
	#[DataProvider( 'provide_backup_site_features' )]
	public function test_backup_is_included_by_the_hosts_identifying_feature( $site_features, $woa, $included ) {
		if ( $woa ) {
			Constants::set_constant( 'ATOMIC_SITE_ID', 1 );
			Constants::set_constant( 'ATOMIC_CLIENT_ID', 2 );
			Constants::set_constant( 'WPCOMSH__PLUGIN_FILE', true );
		}
		Cache::clear();
		$this->own( array() );
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => $site_features ), HOUR_IN_SECONDS );

		$feature = array_column( Main_Features::get_features(), null, 'slug' )['backup'];

		Constants::clear_single_constant( 'ATOMIC_SITE_ID' );
		Constants::clear_single_constant( 'ATOMIC_CLIENT_ID' );
		Constants::clear_single_constant( 'WPCOMSH__PLUGIN_FILE' );
		Cache::clear();
		$this->assertSame( $included, $feature['included'] );
	}

	/**
	 * Data provider for test_backup_is_included_by_the_hosts_identifying_feature.
	 *
	 * @return array
	 */
	public static function provide_backup_site_features() {
		return array(
			'Atomic Personal or Premium'  => array( array( 'backups' ), true, false ),
			'Atomic Business or Commerce' => array( array( 'backups', 'backups-self-serve' ), true, true ),
			'self-hosted'                 => array( array( 'backups' ), false, true ),
		);
	}

	/**
	 * A site that pays for daily backups reads daily copy in Backup's included list and details; any other keeps real-time copy.
	 *
	 * @dataProvider provide_backup_cadence
	 *
	 * @param string[] $purchases     Product slugs the site owns.
	 * @param string[] $site_features Active site features.
	 * @param bool     $daily         Whether the copy should be the daily copy.
	 * @param bool     $included      Whether the site gets an included list.
	 * @param string   $expiry        The purchases' expiry status.
	 */
	#[DataProvider( 'provide_backup_cadence' )]
	public function test_backup_copy_follows_backup_cadence( $purchases, $site_features, $daily, $included = true, $expiry = 'active' ) {
		$this->own( $purchases, $expiry );
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => $site_features ), HOUR_IN_SECONDS );

		$backup   = array_column( Main_Features::get_features(), null, 'slug' )['backup'];
		$realtime = 'Real-time backups of your files, database and WooCommerce orders';

		$this->assertSame( $realtime, $backup['paid_highlights'][0] );
		$this->assertSame( $daily, str_starts_with( $backup['long_description'], 'Your site is saved off-site every day' ) );
		if ( ! $included ) {
			$this->assertArrayNotHasKey( 'included_highlights', $backup );
			return;
		}
		$this->assertSame( $daily ? 'Daily backups of your files, database and WooCommerce orders' : $realtime, $backup['included_highlights'][0] );
	}

	/**
	 * Data provider for test_backup_copy_follows_backup_cadence.
	 *
	 * @return array
	 */
	public static function provide_backup_cadence() {
		$daily    = array( 'backups', 'backups-daily' );
		$realtime = array( 'backups', 'real-time-backups' );
		return array(
			'backup daily'         => array( array( 'jetpack_backup_daily' ), $daily, true ),
			'security daily'       => array( array( 'jetpack_security_daily' ), $daily, true ),
			'legacy personal'      => array( array(), $daily, true ),
			'backup real-time'     => array( array( 'jetpack_backup_realtime' ), $realtime, false ),
			'backup t1'            => array( array( 'jetpack_backup_t1_yearly' ), $realtime, false ),
			'security t1'          => array( array( 'jetpack_security_t1_yearly' ), $realtime, false ),
			'complete'             => array( array( 'jetpack_complete' ), $realtime, false ),
			'daily and real-time'  => array( array( 'jetpack_backup_daily', 'jetpack_backup_realtime' ), array_merge( $daily, $realtime ), false ),
			'features unavailable' => array( array( 'jetpack_backup_daily' ), array(), false ),
			'no backup'            => array( array(), array(), false, false ),
			'lapsed daily'         => array( array( 'jetpack_backup_daily' ), array(), false, false, 'expired' ),
		);
	}

	/**
	 * A host's own Backup copy reaches a daily site unchanged.
	 */
	public function test_backup_daily_copy_keeps_host_copy() {
		$this->own( array( 'jetpack_backup_daily' ) );
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => array( 'backups', 'backups-daily' ) ), HOUR_IN_SECONDS );
		$host   = static function ( $definitions ) {
			$definitions['backup']['paid_highlights']  = array( 'Host line' );
			$definitions['backup']['long_description'] = 'Host description';
			return $definitions;
		};
		$backup = $this->in_fresh_locale(
			'host_keeps_backup_copy',
			static function () use ( $host ) {
				add_filter( 'jetpack_my_jetpack_feature_definitions', $host );
				$backup = array_column( Main_Features::get_features(), null, 'slug' )['backup'];
				remove_filter( 'jetpack_my_jetpack_feature_definitions', $host );
				return $backup;
			}
		);

		$this->assertSame( array( 'Host line' ), $backup['included_highlights'] );
		$this->assertSame( 'Host description', $backup['long_description'] );
	}

	/**
	 * Protect's heading names Jetpack Scan, the product a site buys, not the free Protect plugin.
	 */
	public function test_protect_is_included_with_scan() {
		$this->own( array( 'jetpack_scan' ) );
		update_option( Current_Plan::SITE_PRODUCTS_OPTION, array( array( 'product_slug' => 'jetpack_scan' ) ) );

		$protect = array_column( Main_Features::get_features(), null, 'slug' )['protect-dashboard'];

		delete_option( Current_Plan::SITE_PRODUCTS_OPTION );
		$this->assertSame( 'Jetpack Scan', $protect['included_with'] );
	}

	/**
	 * A site that pays for Forms reads no upgrade pitch in its details; one that doesn't still does.
	 *
	 * @dataProvider provide_forms_long_description
	 *
	 * @param string[] $purchases Product slugs the site owns.
	 * @param bool     $upgrade   Whether the details still offer the upgrade.
	 */
	#[DataProvider( 'provide_forms_long_description' )]
	public function test_forms_long_description_drops_the_upgrade_for_a_paying_site( $purchases, $upgrade ) {
		$this->own( $purchases );

		$forms = array_column( Main_Features::get_features(), null, 'slug' )['jetpack-forms'];

		$this->assertSame( $upgrade, false !== strpos( $forms['long_description'], 'Upgrade' ) );
	}

	/**
	 * Data provider for test_forms_long_description_drops_the_upgrade_for_a_paying_site.
	 *
	 * @return array
	 */
	public static function provide_forms_long_description() {
		return array(
			'Complete'     => array( array( 'jetpack_complete' ), false ),
			'nothing paid' => array( array(), true ),
		);
	}

	/**
	 * An expired plan is sold again rather than counted as included, but only for a plan-driven feature.
	 *
	 * @dataProvider provide_plan_expiry
	 *
	 * @param string $slug          The feature slug.
	 * @param string $product_slug  The purchase's product slug.
	 * @param string $expiry_status The purchase's expiry status.
	 * @param bool   $included      Whether the feature should count as included.
	 */
	#[DataProvider( 'provide_plan_expiry' )]
	public function test_only_a_plan_driven_feature_counts_expiry( $slug, $product_slug, $expiry_status, $included ) {
		$this->own( array( $product_slug ), $expiry_status );

		$feature = array_column( Main_Features::get_features(), null, 'slug' )[ $slug ];

		$this->assertSame( $included, $feature['included'] );
		$this->assertSame( ! $included, '' !== $feature['upgrade']['path'] );
	}

	/**
	 * Data provider for test_only_a_plan_driven_feature_counts_expiry.
	 *
	 * @return array
	 */
	public static function provide_plan_expiry() {
		return array(
			'active Backup'  => array( 'backup', 'jetpack_backup_t1_yearly', 'active', true ),
			'expired Backup' => array( 'backup', 'jetpack_backup_t1_yearly', 'expired', false ),
			'expired Search' => array( 'search', 'jetpack_search', 'expired', true ),
		);
	}

	/**
	 * Owning a smaller bundle covers only the features that bundle lists.
	 */
	public function test_no_upgrade_for_features_a_smaller_bundle_covers() {
		$this->own( array( 'jetpack_growth_yearly' ) );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );

		$this->assertSame( '', $upgrades['podcast']['path'] );
		$this->assertSame( '', $upgrades['newsletter']['path'] );
		$this->assertSame( '/add-backup', $upgrades['activity-log']['path'] );
	}

	/**
	 * Included in plan marks exactly the features the owned bundle covers.
	 */
	public function test_included_marks_what_the_owned_bundle_covers() {
		$this->own( array( 'jetpack_growth_yearly' ) );

		$included = array_column( Main_Features::get_features(), 'included', 'slug' );

		$this->assertTrue( $included['newsletter'] );
		$this->assertFalse( $included['activity-log'] );
		$this->assertFalse( $included['blaze'] );
	}

	/**
	 * A plan the card doesn't sell still counts as paying for the feature.
	 */
	public function test_monetize_is_included_with_creator() {
		$this->own( array( 'jetpack_creator_yearly' ) );
		$offer         = static fn( $modules ) => array_merge( (array) $modules, array( 'monetize' ) );
		$jetpack_offer = static fn( $modules ) => array_merge( (array) $modules, array( 'monetize' => '1.0' ) );
		$locale        = static fn() => 'monetize_creator';
		add_filter( 'jetpack_get_available_standalone_modules', $offer );
		add_filter( 'jetpack_get_available_modules', $jetpack_offer, PHP_INT_MAX );
		add_filter( 'locale', $locale );

		$monetize = array_column( Main_Features::get_features(), null, 'slug' )['monetize'];

		remove_filter( 'jetpack_get_available_standalone_modules', $offer );
		remove_filter( 'jetpack_get_available_modules', $jetpack_offer, PHP_INT_MAX );
		remove_filter( 'locale', $locale );
		$this->assertTrue( $monetize['included'] );
		$this->assertSame( 'Jetpack Creator', $monetize['included_with'] );
	}

	/**
	 * Marked per plan, not per feature: a site on one bundle still has the others to buy,
	 * so only the plan it holds stops being a link to its own checkout.
	 */
	public function test_plan_badges_mark_only_the_plan_the_site_holds() {
		$this->own( array( 'jetpack_growth_yearly' ) );

		$plans = array_column( Main_Features::get_features(), 'plans', 'slug' );
		$owned = array_column( $plans['newsletter'], 'owned', 'slug' );

		$this->assertTrue( $owned['growth'] );
		$this->assertFalse( $owned['complete'] );
	}

	/**
	 * A site that already pays for a feature is not told to buy a plan before it can use it.
	 */
	public function test_setup_note_is_dropped_for_a_site_that_pays() {
		$notes = array_column( Main_Features::get_features(), 'setup_note', 'slug' );
		$this->assertNotSame( '', $notes['backup'] );
		$this->assertNotSame( '', $notes['search'] );

		$this->own( array( 'jetpack_complete' ) );

		$notes = array_column( Main_Features::get_features(), 'setup_note', 'slug' );
		$this->assertSame( '', $notes['backup'] );
		$this->assertSame( '', $notes['search'] );
	}

	/**
	 * Blaze registers no page on a site it can't run on, so Features must not link to it.
	 *
	 * @dataProvider provide_blaze_eligibility
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string|null $reason      Why Blaze can't run, or null when it can.
	 * @param bool        $coming_soon Whether the site hasn't launched.
	 * @param bool        $links       Whether the feature links to the page.
	 * @param string      $note        What the feature says to do next.
	 */
	#[DataProvider( 'provide_blaze_eligibility' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_blaze_links_to_its_page_only_where_the_site_can_run_it( $reason, $coming_soon, $links, $note ) {
		require_once __DIR__ . '/stubs/class-blaze.php';
		$GLOBALS['my_jetpack_test_blaze_reason'] = $reason;
		Cache::clear();
		update_option( 'wpcom_public_coming_soon', (int) $coming_soon );

		$blaze = array_column( Main_Features::get_features(), null, 'slug' )['blaze'];

		$this->assertSame( $links ? admin_url( 'admin.php?page=advertising' ) : '', $blaze['manage_url'] );
		$this->assertSame( $note, $blaze['setup_note'] );
	}

	/**
	 * Data provider for test_blaze_links_to_its_page_only_where_the_site_can_run_it.
	 *
	 * @return array[]
	 */
	public static function provide_blaze_eligibility() {
		return array(
			'eligible'                  => array( null, false, true, '' ),
			'not launched'              => array( 'site_not_eligible', true, false, 'Launch your site to use Blaze Ads.' ),
			'ineligible once live'      => array( 'site_not_eligible', false, false, '' ),
			'turned off by a filter'    => array( 'initialization_disabled', true, false, '' ),
			'sync is off'               => array( 'sync_disabled', true, false, '' ),
			'only the user is at fault' => array( 'user_not_connected', true, true, '' ),
		);
	}

	/**
	 * A plan no bundle class lists still covers Activity Log when WordPress.com grants its paid history.
	 */
	public function test_no_activity_log_upgrade_for_a_site_with_full_activity_log() {
		$this->own( array( 'jetpack_personal' ) );
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => array( 'full-activity-log' ) ), HOUR_IN_SECONDS );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );

		$this->assertSame( '', $upgrades['activity-log']['path'] );
	}

	/**
	 * The site feature a host names for a card, the site feature the site has, the card, and whether the plan includes it.
	 *
	 * @return array[]
	 */
	public static function provide_paid_site_features() {
		return array(
			'host plan with podcasting'                    => array( 'podcasting', 'podcasting', 'podcast', true ),
			'no host, so every site has podcasting'        => array( '', 'podcasting', 'podcast', false ),
			'file uploads, which the catalog names itself' => array( '', 'field-file', 'jetpack-forms', true ),
		);
	}

	/**
	 * A plan includes a feature when the site has the site feature the catalog, or a host, names for it.
	 *
	 * @dataProvider provide_paid_site_features
	 *
	 * @param string $host_feature The site feature a host names through the definitions filter, or '' for no host.
	 * @param string $site_feature The site feature WordPress.com reports as active.
	 * @param string $slug         The feature card.
	 * @param bool   $expected     Whether the card counts as included in the plan.
	 */
	#[DataProvider( 'provide_paid_site_features' )]
	public function test_included_follows_the_paid_site_feature( $host_feature, $site_feature, $slug, $expected ) {
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => array( $site_feature ) ), HOUR_IN_SECONDS );
		$host = static function ( $definitions ) use ( $slug, $host_feature ) {
			$definitions[ $slug ]['paid_feature'] = $host_feature;
			return $definitions;
		};
		if ( '' !== $host_feature ) {
			add_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		}

		try {
			$this->assertSame( $expected, array_column( Main_Features::get_features(), 'included', 'slug' )[ $slug ] );
		} finally {
			remove_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		}
	}

	/**
	 * A free Search purchase shares its slug's prefix with the paid one, and must not count as paying.
	 */
	public function test_free_search_purchase_still_offers_the_upgrade() {
		$this->own( array( 'jetpack_search_free' ) );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );

		$this->assertSame( '/add-search', $upgrades['search']['path'] );
	}

	/**
	 * WordPress.com grants the free Search plan the same `search` site feature as the paid one.
	 */
	public function test_free_search_site_feature_still_offers_the_upgrade() {
		$this->own( array( 'jetpack_search_free' ) );
		set_transient( Product::MY_JETPACK_SITE_FEATURES_TRANSIENT_KEY, array( 'active' => array( 'search' ) ), HOUR_IN_SECONDS );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );

		$this->assertSame( '/add-search', $upgrades['search']['path'] );
	}

	/**
	 * A paid Search purchase covers the feature, free plan or not.
	 */
	public function test_no_upgrade_for_a_site_that_pays_for_search() {
		$this->own( array( 'jetpack_search_free', 'jetpack_search' ) );

		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );

		$this->assertSame( '', $upgrades['search']['path'] );
	}

	/**
	 * @dataProvider provide_pro_availability
	 * @param bool $available Whether Pro is on sale.
	 */
	#[DataProvider( 'provide_pro_availability' )]
	public function test_upgrade_falls_back_to_the_cheapest_bundle( $available ) {
		$this->set_pro_available( $available );
		$upgrades = array_column( Main_Features::get_features(), 'upgrade', 'slug' );

		$this->assertSame( '/add-backup', $upgrades['activity-log']['path'] );
		$this->assertSame( 'Jetpack VaultPress Backup', $upgrades['activity-log']['name'] );
		$this->assertSame( '/add-growth', $upgrades['newsletter']['path'] );
		$this->assertSame( '/add-growth', $upgrades['podcast']['path'] );
		$this->assertSame( 'Jetpack Growth', $upgrades['podcast']['name'] );
		$this->assertSame( $available ? '/add-pro' : '/add-complete', $upgrades['jetpack-forms']['path'] );
		$this->assertSame( '/add-akismet', $upgrades['anti-spam']['path'] );
		$this->assertSame(
			array(
				'path' => '',
				'name' => '',
			),
			$upgrades['blaze']
		);
	}

	public function test_retired_bundles_are_not_offered_but_owned_names_remain() {
		$this->set_pro_available( true );
		$catalog = Wpcom_Products::get_products();
		foreach ( array( 'jetpack_security_t1_yearly', 'jetpack_growth_yearly' ) as $slug ) {
			$catalog->$slug = (object) array(
				'available'     => false,
				'cost'          => 348,
				'currency_code' => 'USD',
				'product_term'  => 'year',
			);
		}
		update_user_meta( get_current_user_id(), Wpcom_Products::CACHE_META_NAME, $catalog );
		$features = array_column( Main_Features::get_features(), null, 'slug' );
		$this->assertNotContains( 'security', array_column( $features['backup']['plans'], 'slug' ) );
		$this->assertNotContains( 'growth', array_column( $features['podcast']['plans'], 'slug' ) );
		$this->assertSame( array( 'security' ), $features['backup']['groups'] );
		$this->assertSame( array( 'growth' ), $features['podcast']['groups'] );
		$this->assertSame( '/add-pro', $features['podcast']['upgrade']['path'] );
		$this->own( array( 'jetpack_security_t1_yearly' ) );
		$features = array_column( Main_Features::get_features(), null, 'slug' );
		$plans    = array_column( $features['backup']['plans'], null, 'slug' );
		$this->assertTrue( $plans['security']['owned'] );
	}

	/**
	 * @dataProvider provide_pro_availability
	 * @param bool $available Whether Pro is on sale.
	 */
	#[DataProvider( 'provide_pro_availability' )]
	public function test_activity_log_copy_follows_pro_availability( $available ) {
		$this->set_pro_available( $available );
		$features = array_column( Main_Features::get_features(), null, 'slug' );
		$copy     = $features['activity-log']['paid_highlights'][0];
		$this->assertSame( $available, false !== strpos( $copy, 'Jetpack Pro' ) );
		$this->assertSame( ! $available, false !== strpos( $copy, 'Jetpack Security' ) );
	}

	/**
	 * The history line follows pricing only while it is the catalog's own, never a line a host put first.
	 */
	public function test_activity_log_keeps_a_host_first_line() {
		$this->set_pro_available( true );
		$host = static function ( $definitions ) {
			$definitions['activity-log']['paid_highlights'] = array( 'A year of history on every plan' );
			return $definitions;
		};
		add_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		try {
			$features = array_column( Main_Features::get_features(), null, 'slug' );
			$this->assertSame( array( 'A year of history on every plan' ), $features['activity-log']['paid_highlights'] );
		} finally {
			remove_filter( 'jetpack_my_jetpack_feature_definitions', $host );
		}
	}

	/**
	 * @return array Prelaunch and launched catalog states.
	 */
	public static function provide_pro_availability() {
		return array(
			'before launch' => array( false ),
			'launched'      => array( true ),
		);
	}

	/**
	 * The upgrade sells the first bundle listed, so Complete, the priciest, must come last.
	 */
	public function test_plans_list_complete_last() {
		foreach ( Main_Features::get_feature_definitions() as $slug => $feature ) {
			$plans = $feature['plans'] ?? array();

			if ( in_array( 'complete', $plans, true ) ) {
				$this->assertSame( 'complete', end( $plans ), "Feature {$slug} lists a bundle after Complete." );
			}
		}
	}

	/**
	 * The feature, the modules on offer, whether the site is WordPress.com Simple, and whether the feature should then ship in Jetpack.
	 *
	 * @return array[]
	 */
	public static function provide_gated_module_offers() {
		return array(
			'Protect module on offer'                  => array( 'protect-dashboard', array( 'protect-dashboard' ), false, true ),
			'Protect, nothing on offer'                => array( 'protect-dashboard', array(), false, false ),
			'Protect module on offer on WPCOM Simple'  => array( 'protect-dashboard', array( 'protect-dashboard' ), true, false ),
			'Monetize module on offer'                 => array( 'monetize', array( 'monetize' ), false, true ),
			'Monetize, nothing on offer'               => array( 'monetize', array(), false, false ),
			'Monetize module on offer on WPCOM Simple' => array( 'monetize', array( 'monetize' ), true, false ),
		);
	}

	/**
	 * @dataProvider provide_gated_module_offers
	 *
	 * @param string   $slug      Feature slug.
	 * @param string[] $modules   Modules on offer.
	 * @param bool     $is_simple Whether the site is WordPress.com Simple.
	 * @param bool     $expected  Whether the feature ships in Jetpack.
	 */
	#[DataProvider( 'provide_gated_module_offers' )]
	public function test_gated_features_ship_in_jetpack_only_while_their_module_is_on_offer( $slug, $modules, $is_simple, $expected ) {
		if ( $is_simple ) {
			Constants::set_constant( 'IS_WPCOM', true );
		}
		$offer = static function () use ( $modules ) {
			return $modules;
		};
		// Earlier tests may load the mock Jetpack plugin, which moves get_available() off the standalone filter.
		$jetpack_offer = static function () use ( $modules ) {
			return array_fill_keys( $modules, '1.0' );
		};
		// Definitions are memoized per locale, so a locale nothing else uses gets a fresh build.
		$locale = static function () use ( $slug, $modules, $is_simple ) {
			return str_replace( '-', '_', $slug ) . '_' . count( $modules ) . ( $is_simple ? '_simple' : '' );
		};
		add_filter( 'jetpack_get_available_standalone_modules', $offer );
		add_filter( 'jetpack_get_available_modules', $jetpack_offer, PHP_INT_MAX );
		add_filter( 'locale', $locale );

		$delivery = Main_Features::get_feature_definitions()[ $slug ]['delivery']['jetpack'];

		remove_filter( 'jetpack_get_available_standalone_modules', $offer );
		remove_filter( 'jetpack_get_available_modules', $jetpack_offer, PHP_INT_MAX );
		remove_filter( 'locale', $locale );
		Constants::clear_single_constant( 'IS_WPCOM' );
		$this->assertSame( $expected, $delivery );
	}
}
