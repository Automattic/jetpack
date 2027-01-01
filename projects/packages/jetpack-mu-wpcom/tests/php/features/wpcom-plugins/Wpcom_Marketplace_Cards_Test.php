<?php
/**
 * Tests for Marketplace cards in core's plugin list table, on the tab and in search results.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Marketplace_Catalog;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-plugins/wpcom-marketplace-tab.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-plugins/wpcom-marketplace-cards.php';
require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-plugins/wpcom-discover-tab.php';

/**
 * Class Wpcom_Marketplace_Cards_Test
 */
class Wpcom_Marketplace_Cards_Test extends \WorDBless\BaseTestCase {

	/**
	 * Per-flag filter, so toggling ours leaves every other flag alone.
	 *
	 * @var string
	 */
	private const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . WPCOM_MARKETPLACE_TAB_FLAG;

	/**
	 * A card, as the catalog normalizes one.
	 *
	 * @param string $slug        Plugin slug.
	 * @param string $name        Plugin name.
	 * @param string $description Short description.
	 * @return array
	 */
	private function card( $slug, $name, $description = 'Does useful things.' ) {
		return Marketplace_Catalog::to_card(
			array(
				'slug'              => $slug,
				'name'              => $name,
				'short_description' => $description,
			)
		);
	}

	/**
	 * Puts a catalog in place, in sales order, without going near the network.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$products = array();
		foreach (
			array(
				$this->card( 'usps', 'USPS Shipping Method' ),
				$this->card( 'product-bundles', 'Product Bundles for WooCommerce' ),
				$this->card( 'bookings-availability', 'Bookings Availability' ),
				array_merge(
					$this->card( 'bookings', 'Bookings', 'Take bookings, with shipping for physical rentals.' ),
					array( 'requires_plugins' => array( 'woocommerce', 'woocommerce-payments' ) )
				),
				$this->card( 'table-rate', 'Table Rate Shipping' ),
				$this->card( 'woocommerce-subscriptions', 'WooCommerce Subscriptions' ),
				$this->card( 'yoast', 'Yoast SEO Premium' ),
			) as $card
		) {
			$products[ $card['slug'] ] = $card;
		}

		set_transient( Marketplace_Catalog::LIST_CACHE_KEY, $products, HOUR_IN_SECONDS );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tear_down() {
		delete_transient( Marketplace_Catalog::LIST_CACHE_KEY );
		delete_site_transient( 'update_plugins' );
		delete_transient( WPCOM_MARKETPLACE_DEPENDENCY_PREFIX . 'woocommerce' );
		remove_filter( self::FLAG_FILTER, '__return_true' );
		remove_all_filters( 'plugins_api_result' );
		remove_all_filters( 'plugin_install_action_links' );
		remove_all_filters( 'plugin_install_description' );
		remove_action( 'admin_enqueue_scripts', 'wpcom_marketplace_card_assets' );
		unset( $_REQUEST['s'], $_REQUEST['plugin'], $_GET['paged'], $_GET[ Marketplace_Catalog::PURCHASED_PARAM ], $_SERVER['HTTP_REFERER'] );

		parent::tear_down();
	}

	/**
	 * A keyword search's results, as core's plugin API returns them.
	 *
	 * @param string[] $plugins WordPress.org slugs, or names keyed by slug.
	 * @return object
	 */
	private function results( array $plugins ) {
		$list = array();
		foreach ( $plugins as $slug => $name ) {
			$list[] = is_string( $slug ) ? array(
				'slug' => $slug,
				'name' => $name,
			) : array( 'slug' => $name );
		}

		return (object) array(
			'info'    => array( 'results' => count( $list ) ),
			'plugins' => $list,
		);
	}

	/**
	 * Only the Add Plugins screen, with the flag on, on its first page.
	 */
	public function test_it_hooks_in_on_the_add_plugins_screen_only() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';

		$screen = WP_Screen::get( 'plugin-install' );

		add_filter( self::FLAG_FILTER, '__return_false' );
		wpcom_marketplace_cards_start( $screen );
		remove_filter( self::FLAG_FILTER, '__return_false' );
		$this->assertFalse( has_filter( 'plugins_api_result', 'wpcom_marketplace_splice_search_results' ), 'Flag off.' );

		add_filter( self::FLAG_FILTER, '__return_true' );
		wpcom_marketplace_cards_start( WP_Screen::get( 'plugins' ) );
		$this->assertFalse( has_filter( 'plugins_api_result', 'wpcom_marketplace_splice_search_results' ), 'Other screen.' );

		wpcom_marketplace_cards_start( $screen );
		$this->assertSame( 10, has_filter( 'plugins_api_result', 'wpcom_marketplace_splice_search_results' ) );
		$this->assertSame( 10, has_filter( 'plugin_install_action_links', 'wpcom_marketplace_card_action_links' ) );
		$this->assertSame( 10, has_filter( 'plugin_install_description', 'wpcom_marketplace_card_description_markup' ) );
	}

	/**
	 * Later pages get no cards, but still the script that keeps checkout's Back working.
	 */
	public function test_later_pages_get_the_script_but_no_cards() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';

		add_filter( self::FLAG_FILTER, '__return_true' );
		$_GET['paged'] = '2';
		wpcom_marketplace_cards_start( WP_Screen::get( 'plugin-install' ) );

		$this->assertSame( 10, has_action( 'admin_enqueue_scripts', 'wpcom_marketplace_card_assets' ) );
		$this->assertFalse( has_filter( 'plugin_install_action_links', 'wpcom_marketplace_card_action_links' ) );
	}

	/**
	 * Search terms, and the Marketplace matches they bring up in order.
	 *
	 * @return array[]
	 */
	public static function provide_search_matches() {
		return array(
			'name before description, then sales' => array( 'Shipping', 2, array( 'usps', 'table-rate' ) ),
			'description matches after the name'  => array( 'shipping', 5, array( 'usps', 'table-rate', 'bookings' ) ),
			'exact name before a longer one'      => array( 'bookings', 2, array( 'bookings', 'bookings-availability' ) ),
			'name start before a name containing' => array( 'woocommerce', 5, array( 'woocommerce-subscriptions', 'product-bundles' ) ),
			'exact slug, which no name contains'  => array( 'table-rate', 2, array( 'table-rate' ) ),
		);
	}

	/**
	 * Exact slug or name first, then a name starting with the term, containing it, and the description.
	 *
	 * @dataProvider provide_search_matches
	 * @param string   $term     Search term.
	 * @param int      $limit    How many to return at most.
	 * @param string[] $expected Slugs, in order.
	 */
	#[DataProvider( 'provide_search_matches' )]
	public function test_matches_rank_by_match_quality_then_sales( $term, $limit, $expected ) {
		$this->assertSame( $expected, array_column( wpcom_marketplace_search_matches( $term, $limit ), 'slug' ) );
	}

	/**
	 * Two letters match half of any catalog.
	 */
	public function test_short_terms_match_nothing() {
		$this->assertSame( array(), wpcom_marketplace_search_matches( 'se', 2 ) );
		$this->assertSame( array( 'yoast' ), array_column( wpcom_marketplace_search_matches( 'seo', 2 ), 'slug' ) );
	}

	/**
	 * Search terms, WordPress.org's first page for them, and that page with our matches spliced in.
	 *
	 * @return array[]
	 */
	public static function provide_spliced_searches() {
		return array(
			'ours lead, without the WordPress.org copy'  => array(
				'shipping',
				array( 'flexible-shipping', 'usps' ),
				array( 'usps', 'table-rate', 'flexible-shipping' ),
			),
			'exact WordPress.org slug stays first'       => array(
				' WooCommerce',
				array( 'woocommerce', 'woocommerce-payments' ),
				array( 'woocommerce', 'woocommerce-subscriptions', 'product-bundles', 'woocommerce-payments' ),
			),
			'exact WordPress.org name stays first'       => array(
				'yoast seo',
				array(
					'wordpress-seo'    => 'Yoast SEO',
					'seo-by-rank-math' => 'Rank Math SEO',
				),
				array( 'wordpress-seo', 'yoast', 'seo-by-rank-math' ),
			),
			'exact Marketplace name before an exact one' => array(
				'WooCommerce Subscriptions',
				array(
					'subscriptions-lite' => 'WooCommerce Subscriptions',
					'woocommerce'        => 'WooCommerce',
				),
				array( 'woocommerce-subscriptions', 'subscriptions-lite', 'woocommerce' ),
			),
			'URL-encoded, as the live search sends it'   => array(
				'woocommerce%20subscriptions',
				array( 'woocommerce' ),
				array( 'woocommerce-subscriptions', 'woocommerce' ),
			),
		);
	}

	/**
	 * Matches lead the first page, after a WordPress.org plugin that is exactly what was searched for.
	 *
	 * @dataProvider provide_spliced_searches
	 * @param string   $term     Search term.
	 * @param string[] $org      WordPress.org results, as results() takes them.
	 * @param string[] $expected Slugs, in order.
	 */
	#[DataProvider( 'provide_spliced_searches' )]
	public function test_matches_lead_the_first_page_of_a_keyword_search( $term, $org, $expected ) {
		$result = wpcom_marketplace_splice_search_results( $this->results( $org ), 'query_plugins', (object) array( 'search' => $term ) );

		$this->assertSame( $expected, array_column( $result->plugins, 'slug' ) );
	}

	/**
	 * Browse tabs, later pages and other plugin API calls are left as core returned them.
	 */
	public function test_everything_but_a_first_page_keyword_search_is_untouched() {
		$results = $this->results( array( 'flexible-shipping' ) );

		$this->assertSame( $results, wpcom_marketplace_splice_search_results( $results, 'query_plugins', (object) array( 'browse' => 'featured' ) ) );
		$this->assertSame(
			array( 'flexible-shipping' ),
			array_column(
				wpcom_marketplace_splice_search_results(
					$this->results( array( 'flexible-shipping' ) ),
					'query_plugins',
					(object) array(
						'search' => 'shipping',
						'page'   => 2,
					)
				)->plugins,
				'slug'
			)
		);
		$this->assertSame( $results, wpcom_marketplace_splice_search_results( $results, 'plugin_information', (object) array( 'search' => 'shipping' ) ) );
	}

	/**
	 * Core's Install Now would fetch the slug from WordPress.org, which has none of these.
	 */
	public function test_our_cards_get_the_marketplace_action() {
		$links = array( '<a class="install-now button">Install Now</a>', '<a>More Details</a>' );

		$ours = wpcom_marketplace_card_action_links( $links, $this->card( 'usps', 'USPS Shipping Method' ) );
		$this->assertStringNotContainsString( 'install-now', $ours[0] );
		$this->assertStringContainsString( 'data-wpcom-marketplace-track=', $ours[0] );
		$this->assertSame( '<a>More Details</a>', $ours[1] );

		$this->assertSame( $links, wpcom_marketplace_card_action_links( $links, array( 'slug' => 'flexible-shipping' ) ) );
	}

	/**
	 * Our cards are labelled, and carry the price their strip shows instead of WordPress.org's stats.
	 */
	public function test_our_cards_are_labelled_and_carry_their_price() {
		$card = Marketplace_Catalog::attach_pricing(
			array( 'usps' => array_merge( $this->card( 'usps', 'USPS Shipping Method' ), array( 'wpcom_variations' => array( 'yearly' => 1 ) ) ) ),
			array(
				1 => array(
					'slug'  => 'usps_yearly',
					'price' => '$109.00',
					'cost'  => 109.0,
				),
			)
		)['usps'];

		$html = wpcom_marketplace_card_description_markup( 'Core description.', $card );

		$this->assertMatchesRegularExpression( '#<span class="wpcom-marketplace-label"><img [^>]*alt="WordPress.com"[^>]*>Marketplace</span>#', $html );
		$this->assertMatchesRegularExpression( '#<template class="wpcom-marketplace-strip"[^>]*>.*\$109\.00.*</template>#s', $html );
		$this->assertStringContainsString( '<strong>Compatible</strong> with your version of WordPress', $html );
		$this->assertStringContainsString( 'data-plugin="usps" data-saas="false" data-installed="false"', $html, 'What the tab\'s Tracks and kept modals read.' );
		$this->assertSame( 'Core description.', wpcom_marketplace_card_description_markup( 'Core description.', array( 'slug' => 'other' ) ) );

		$_REQUEST['tab'] = WPCOM_MARKETPLACE_TAB;
		$html            = wpcom_marketplace_card_description_markup( 'Core description.', $card );
		unset( $_REQUEST['tab'] );
		$this->assertStringNotContainsString( 'wpcom-marketplace-label', $html, 'Every card on the Premium tab is one.' );
	}

	/**
	 * Tracks reads whether a purchase also buys a plan, which only a card sold through checkout can.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_card_says_when_its_purchase_needs_a_plan() {
		$card                                        = $this->card( 'usps', 'USPS Shipping Method' );
		$referral                                    = $card;
		$referral['wpcom_pricing']['yearly']['type'] = 'saas_plugin';
		$referral['wpcom_pricing']['monthly']['type'] = 'saas_plugin';

		Functions\when( 'wpcom_site_has_feature' )->justReturn( false );
		$this->assertStringContainsString( 'data-needs-plan="true"', wpcom_marketplace_card_description_markup( '', $card ) );
		$this->assertStringContainsString( 'data-needs-plan="false"', wpcom_marketplace_card_description_markup( '', $referral ), 'Bought from the vendor.' );

		Functions\when( 'wpcom_site_has_feature' )->justReturn( true );
		$this->assertStringContainsString( 'data-needs-plan="false"', wpcom_marketplace_card_description_markup( '', $card ) );
	}

	/**
	 * A product the plan includes needs no plan to install, and says it is included.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_an_included_card_is_marked_and_needs_no_plan() {
		Functions\when( 'wpcom_site_has_feature' )->alias(
			static function ( $feature ) {
				// A plan with the Woo bundle, but without purchased plugins, to prove the bundle wins.
				return 'woo-bundle-extensions' === $feature;
			}
		);

		$included = wpcom_marketplace_card_description_markup( '', $this->card( 'woocommerce-bookings', 'WooCommerce Bookings' ) );
		$other    = wpcom_marketplace_card_description_markup( '', $this->card( 'usps', 'USPS Shipping Method' ) );

		$this->assertStringContainsString( 'data-included="true" data-needs-plan="false"', $included );
		$this->assertStringContainsString( 'Included with your plan', $included );
		$this->assertStringContainsString( 'data-included="false" data-needs-plan="true"', $other );
	}

	/**
	 * The install script loads with the cards, with core's tab to land on after a transfer.
	 */
	public function test_the_cards_load_the_included_install_script() {
		$simple = static function ( $url ) {
			return str_replace( 'plugin-install.php', 'plugins.php?page=wpcom-install-plugin', $url );
		};
		add_filter( 'admin_url', $simple );
		wpcom_marketplace_card_assets();
		remove_filter( 'admin_url', $simple );

		$data = (string) wp_scripts()->get_data( 'jetpack-mu-wpcom-wpcom-marketplace-included-install', 'data' );

		$this->assertTrue( wp_script_is( 'jetpack-mu-wpcom-wpcom-marketplace-included-install', 'enqueued' ) );
		$this->assertStringContainsString(
			'"atomicTabUrl":' . wp_json_encode( site_url( 'wp-admin/plugin-install.php?tab=wpcom-marketplace' ), JSON_UNESCAPED_SLASHES ),
			$data
		);
		$this->assertStringNotContainsString( 'wpcom-install-plugin', $data );
	}

	/**
	 * A Simple site's address changes with the move, so the tab to land on is at the address WordPress.com gives.
	 */
	public function test_the_tab_to_land_on_is_at_the_filtered_atomic_address() {
		$moved = static function () {
			return 'https://example.wpcomstaging.com/wp-admin/';
		};
		add_filter( 'wpcom_marketplace_atomic_admin_url', $moved );
		wpcom_marketplace_card_assets();
		remove_filter( 'wpcom_marketplace_atomic_admin_url', $moved );

		$this->assertStringContainsString(
			'"atomicTabUrl":"https://example.wpcomstaging.com/wp-admin/plugin-install.php?tab=wpcom-marketplace"',
			(string) wp_scripts()->get_data( 'jetpack-mu-wpcom-wpcom-marketplace-included-install', 'data' )
		);
	}

	/**
	 * The script opens WordPress.com's modal before the move only with the settings WordPress.com gives.
	 */
	public function test_the_script_gets_the_modal_settings_from_the_filter() {
		$handle = 'jetpack-mu-wpcom-wpcom-marketplace-included-install';

		wpcom_marketplace_card_assets();
		$this->assertStringContainsString( '"move":null', (string) wp_scripts()->get_data( $handle, 'data' ) );

		$move = static function () {
			return array(
				'blogId'    => 123,
				'showModal' => true,
			);
		};
		add_filter( 'wpcom_marketplace_transfer_modal', $move );
		wpcom_marketplace_card_assets();
		remove_filter( 'wpcom_marketplace_transfer_modal', $move );

		$this->assertStringContainsString( '"move":{"blogId":123,"showModal":true}', (string) wp_scripts()->get_data( $handle, 'data' ) );
	}

	/**
	 * The page waits after a purchase only for a product in the catalog, by its name.
	 */
	public function test_the_wait_after_a_purchase_is_for_a_catalog_product() {
		$_GET[ Marketplace_Catalog::PURCHASED_PARAM ] = 'not-ours';
		$this->assertNull( wpcom_marketplace_purchased() );

		$_GET[ Marketplace_Catalog::PURCHASED_PARAM ] = 'yoast';
		$purchased                                    = wpcom_marketplace_purchased();

		$this->assertSame( 'yoast', $purchased['slug'] ?? null );
		$this->assertFalse( $purchased['moving'] ?? null );
		$this->assertStringContainsString( 'Yoast SEO Premium', $purchased['installing'] ?? '' );
	}

	/**
	 * An installed plugin's strip keeps core's right column but drops the price, as Calypso does.
	 */
	public function test_an_installed_plugins_strip_is_empty() {
		set_site_transient(
			'update_plugins',
			(object) array(
				'response' => array(
					'usps/usps.php' => (object) array(
						'slug'        => 'usps',
						'new_version' => '9.9.9',
					),
				),
			)
		);

		$strip = wpcom_marketplace_card_strip( $this->card( 'usps', 'USPS Shipping Method' ) );

		$this->assertStringContainsString( 'data-installed="true"', wpcom_marketplace_card_description_markup( '', $this->card( 'usps', 'USPS Shipping Method' ) ) );
		$this->assertStringContainsString( '<div class="column-rating wpcom-marketplace-card__headline"></div>', $strip );
		$this->assertStringContainsString( 'Compatible', $strip );
	}

	/**
	 * The date comes from the catalog, and a product without one says who keeps it current.
	 */
	public function test_the_strip_says_when_it_was_last_updated() {
		$card = $this->card( 'usps', 'USPS Shipping Method' );

		$card['last_updated'] = gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS );
		$this->assertStringContainsString( '<strong>Last Updated:</strong> 3 days ago', wpcom_marketplace_card_strip( $card ) );

		$card['last_updated'] = '';
		$this->assertStringContainsString( 'Managed by WordPress.com', wpcom_marketplace_card_strip( $card ) );
	}

	/**
	 * Checkout's Back link returns to the search or tab that led there, Discover being the default one.
	 */
	public function test_checkout_returns_to_the_search() {
		$_REQUEST['s'] = 'shipping & more';

		$url = wpcom_marketplace_back_url();
		$this->assertStringContainsString( 'plugin-install.php', $url );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->assertSame(
			array(
				's'    => 'shipping & more',
				'tab'  => 'search',
				'type' => 'term',
			),
			$query
		);

		unset( $_REQUEST['s'] );
		$this->assertSame( wpcom_marketplace_url( array( 'tab' => WPCOM_DISCOVER_TAB ) ), wpcom_marketplace_back_url() );

		$_REQUEST['tab'] = WPCOM_MARKETPLACE_TAB;
		$this->assertSame( wpcom_marketplace_tab_url(), wpcom_marketplace_back_url() );
		unset( $_REQUEST['tab'] );
	}

	/**
	 * Checkout installs what a product needs, and a vendor's doesn't, so the card says which.
	 */
	public function test_cards_say_what_happens_with_their_dependencies() {
		$label = 'data-needs="Comes with %s"';
		$needs = array_merge( $this->card( 'bookings', 'Bookings' ), array( 'requires_plugins' => array( 'woocommerce' ) ) );

		$this->assertStringContainsString( $label, wpcom_marketplace_card_description_markup( '', $needs ) );
		$this->assertStringNotContainsString( 'data-needs=', wpcom_marketplace_card_description_markup( '', $this->card( 'usps', 'USPS Shipping Method' ) ), 'Nothing to install.' );

		$referral                                     = $needs;
		$referral['wpcom_pricing']['yearly']['type']  = 'saas_plugin';
		$referral['wpcom_pricing']['monthly']['type'] = 'saas_plugin';
		$this->assertStringContainsString( 'data-needs="Requires %s"', wpcom_marketplace_card_description_markup( '', $referral ), 'Bought from the vendor.' );

		set_site_transient(
			'update_plugins',
			(object) array(
				'response' => array(
					'bookings/bookings.php' => (object) array(
						'slug'        => 'bookings',
						'new_version' => '9.9.9',
					),
				),
			)
		);
		$this->assertStringNotContainsString( 'data-needs=', wpcom_marketplace_card_description_markup( '', $needs ), 'Already installed.' );
	}

	/**
	 * Only core's notice asking after one of our dependencies is cached.
	 */
	public function test_only_cores_notice_lookups_are_cached() {
		$this->assertSame( 'woocommerce', wpcom_marketplace_dependency_lookup( 'plugin_information', (object) array( 'slug' => 'woocommerce' ) ) );

		$this->assertSame(
			'',
			wpcom_marketplace_dependency_lookup(
				'plugin_information',
				(object) array(
					'slug'   => 'woocommerce',
					'fields' => array(),
				)
			)
		);
		$this->assertSame( '', wpcom_marketplace_dependency_lookup( 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		$this->assertSame( '', wpcom_marketplace_dependency_lookup( 'query_plugins', (object) array( 'slug' => 'woocommerce' ) ) );
	}

	/**
	 * The details modal asks with the slug alone too, and must get WordPress.org's whole page.
	 */
	public function test_the_details_modal_is_never_answered_from_the_cache() {
		$in_modal = null;
		set_transient( WPCOM_MARKETPLACE_DEPENDENCY_PREFIX . 'woocommerce', array( 'name' => 'WooCommerce' ) );

		remove_all_actions( 'install_plugins_pre_plugin-information' );
		add_action(
			'install_plugins_pre_plugin-information',
			function () use ( &$in_modal ) {
				$in_modal = wpcom_marketplace_cached_dependency( false, 'plugin_information', (object) array( 'slug' => 'woocommerce' ) );
			}
		);
		do_action( 'install_plugins_pre_plugin-information' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core's hook.
		remove_all_actions( 'install_plugins_pre_plugin-information' );

		$this->assertFalse( $in_modal );
	}

	/**
	 * WordPress.org is asked about a dependency once, not once per card that needs it.
	 */
	public function test_a_dependency_is_looked_up_once_then_cached() {
		$args = (object) array( 'slug' => 'woocommerce' );

		$this->assertFalse( wpcom_marketplace_cached_dependency( false, 'plugin_information', $args ) );

		$org = (object) array(
			'name'     => 'WooCommerce',
			'slug'     => 'woocommerce',
			'version'  => '10.2.0',
			'sections' => array( 'description' => 'Long.' ),
		);
		$this->assertSame( $org, wpcom_marketplace_remember_dependency( $org, 'plugin_information', $args ) );

		$cached = wpcom_marketplace_cached_dependency( false, 'plugin_information', $args );
		$this->assertSame( 'WooCommerce', $cached->name );
		$this->assertSame( 'woocommerce', $cached->slug );
		$this->assertObjectNotHasProperty( 'sections', $cached, 'Only what the notice needs is kept.' );

		// A cached answer passing back through plugins_api_result is not written again.
		wpcom_marketplace_remember_dependency( (object) array( 'name' => 'Renamed' ), 'plugin_information', $args );
		$this->assertSame( 'WooCommerce', wpcom_marketplace_cached_dependency( false, 'plugin_information', $args )->name );
	}

	/**
	 * A failed lookup is not retried for every card, and core falls back to the bare slug.
	 */
	public function test_a_failed_lookup_is_remembered_briefly() {
		$args = (object) array( 'slug' => 'woocommerce' );

		wpcom_marketplace_remember_dependency( new WP_Error( 'http_request_failed', 'Timeout' ), 'plugin_information', $args );

		$this->assertInstanceOf( WP_Error::class, wpcom_marketplace_cached_dependency( false, 'plugin_information', $args ) );
	}

	public function test_the_details_modal_footer_is_hooked_before_the_modal_is_drawn() {
		$priority = has_action( 'install_plugins_pre_plugin-information', 'wpcom_marketplace_details_start' );
		$this->assertIsInt( $priority );
		$this->assertLessThan( 10, $priority );

		wpcom_marketplace_details_start();
		$this->assertNotFalse( has_action( 'admin_footer', 'wpcom_marketplace_details_print_footer' ) );
		remove_action( 'admin_footer', 'wpcom_marketplace_details_print_footer' );
	}

	/**
	 * A priced card in the catalog, as the details modal reads it.
	 *
	 * @return array
	 */
	private function seed_priced_usps() {
		$card = Marketplace_Catalog::attach_pricing(
			array( 'usps' => array_merge( $this->card( 'usps', 'USPS Shipping Method' ), array( 'wpcom_variations' => array( 'yearly' => 1 ) ) ) ),
			array(
				1 => array(
					'slug'  => 'usps_yearly',
					'price' => '$109.00',
					'cost'  => 109.0,
				),
			)
		)['usps'];

		set_transient( Marketplace_Catalog::LIST_CACHE_KEY, array( 'usps' => $card ), HOUR_IN_SECONDS );

		return $card;
	}

	/**
	 * The details modal's footer for the plugin a request names.
	 *
	 * @param string $plugin Plugin slug.
	 * @return string What the footer prints.
	 */
	private function details_footer( $plugin ) {
		$_REQUEST['plugin'] = $plugin;

		ob_start();
		wpcom_marketplace_details_print_footer();
		return ob_get_clean();
	}

	/**
	 * A product's details modal sells it as its card does, leaving the frame for checkout and coming back to the page below.
	 */
	public function test_the_details_modal_has_the_cards_price_and_button() {
		$this->seed_priced_usps();
		$discover                = 'http://example.org/wp-admin/plugin-install.php?tab=wpcom-discover';
		$_SERVER['HTTP_REFERER'] = $discover;

		$footer = $this->details_footer( 'usps' );

		$this->assertStringStartsWith( '<template id="wpcom-marketplace-details-footer"><div class="wpcom-marketplace-details" data-plugin="usps" data-saas="false" data-needs-plan="false">', $footer );
		$this->assertStringContainsString( '$109.00', $footer );
		$this->assertStringContainsString(
			'<a target="_parent" class="button button-primary" href="https://wordpress.com/checkout/example.org/usps_yearly?checkoutBackUrl=' . rawurlencode( $discover ) . '&#038;redirect_to=' . rawurlencode( $discover . '&wpcom-marketplace-purchased=usps' ) . '#step2" data-wpcom-marketplace-track="purchase"',
			$footer
		);
	}

	/**
	 * Back never leaves the site, whatever the referer says.
	 */
	public function test_the_details_modal_ignores_a_referer_off_the_site() {
		$this->seed_priced_usps();
		$_SERVER['HTTP_REFERER'] = 'https://elsewhere.example/';

		$footer = $this->details_footer( 'usps' );

		$this->assertStringNotContainsString( 'elsewhere', $footer );
		$this->assertStringContainsString( 'checkoutBackUrl', $footer );
	}

	/**
	 * A referral is bought on the vendor's site, so its button keeps opening a new tab.
	 */
	public function test_a_referrals_details_modal_keeps_its_new_tab() {
		$card                                     = $this->card( 'usps', 'USPS Shipping Method' );
		$card['wpcom_referral_url']               = 'https://vendor.example/start';
		$card['wpcom_pricing']['yearly']['type']  = 'saas_plugin';
		$card['wpcom_pricing']['monthly']['type'] = 'saas_plugin';
		set_transient( Marketplace_Catalog::LIST_CACHE_KEY, array( 'usps' => $card ), HOUR_IN_SECONDS );

		$footer = $this->details_footer( 'usps' );

		$this->assertStringContainsString( 'data-saas="true"', $footer );
		$this->assertStringContainsString( 'target="_blank"', $footer );
		$this->assertStringNotContainsString( '_parent', $footer );
	}

	/**
	 * An included product's Install button needs its card's script, so its modal keeps core's empty footer.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_an_included_products_details_modal_has_no_footer() {
		Functions\when( 'wpcom_site_has_feature' )->justReturn( true );

		$this->assertSame( '', wpcom_marketplace_details_footer( $this->card( 'woocommerce-bookings', 'WooCommerce Bookings' ) ) );
	}

	public function test_the_details_modal_footer_is_only_for_products_not_yet_installed() {
		$this->seed_priced_usps();

		$this->assertSame( '', $this->details_footer( 'akismet' ) );

		set_site_transient(
			'update_plugins',
			(object) array(
				'response' => array(
					'usps/usps.php' => (object) array(
						'slug'        => 'usps',
						'new_version' => '9.9.9',
					),
				),
			)
		);
		$this->assertSame( '', $this->details_footer( 'usps' ) );
	}

	/**
	 * Anything already answered, such as one of our own products, passes through untouched.
	 */
	public function test_an_earlier_answer_is_kept() {
		$ours = (object) array( 'name' => 'WooCommerce Subscriptions' );

		$this->assertSame( $ours, wpcom_marketplace_cached_dependency( $ours, 'plugin_information', (object) array( 'slug' => 'woocommerce' ) ) );
	}
}
