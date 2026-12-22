<?php
/**
 * Tests for the Discover tab on the Add Plugins screen.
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
 * Class Wpcom_Discover_Tab_Test
 */
class Wpcom_Discover_Tab_Test extends \WorDBless\BaseTestCase {

	/**
	 * Marketplace products, in the catalog's order.
	 *
	 * @var string[]
	 */
	private const CATALOG = array( 'gravityforms', 'wordpress-seo-premium', 'sensei-pro', 'woocommerce-bookings', 'woocommerce-subscriptions', 'astra-pro', 'mailpoet-business' );

	/**
	 * Plugins the fake Plugin Directory knows.
	 *
	 * @var string[]
	 */
	private const WPORG = array( 'give', 'optinmonster', 'elementor', 'mailpoet', 'woocommerce', 'google-site-kit', 'woocommerce-paypal-payments' );

	/**
	 * Requests the fake Plugin Directory answered, by action.
	 *
	 * @var string[]
	 */
	private $api_calls = array();

	/**
	 * Registers the Marketplace tab's flag again, turns it on, and stands in for WordPress.com and WordPress.org.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wpcom_marketplace_register_flag();
		add_filter( 'jetpack_feature_flag_enabled_' . WPCOM_MARKETPLACE_TAB_FLAG, '__return_true' );
		add_filter( 'pre_http_request', array( $this, 'fake_plugin_directory' ), 10, 3 );

		$catalog = array();
		foreach ( self::CATALOG as $slug ) {
			$catalog[ $slug ] = Marketplace_Catalog::to_card(
				array(
					'name' => $slug,
					'slug' => $slug,
				)
			);
		}
		set_transient( Marketplace_Catalog::LIST_CACHE_KEY, $catalog, HOUR_IN_SECONDS );
		set_site_transient( WPCOM_DISCOVER_CACHE_PREFIX . 'featured', array( 'woocommerce', 'gravityforms', 'mailpoet', 'zero-bs-crm', 'astra-pro', 'google-site-kit', 'desktop-mode' ), HOUR_IN_SECONDS );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_filter( 'jetpack_feature_flag_enabled_' . WPCOM_MARKETPLACE_TAB_FLAG, '__return_true' );
		remove_filter( 'jetpack_feature_flag_enabled_' . WPCOM_MARKETPLACE_TAB_FLAG, '__return_false' );
		remove_filter( 'pre_http_request', array( $this, 'fake_plugin_directory' ) );
		unset( $_REQUEST['tab'] );

		parent::tear_down();
	}

	/**
	 * Answers the Plugin Directory's API as WordPress.org would, for the plugins in self::WPORG.
	 *
	 * @param false|array $response Response so far.
	 * @param array       $args     Request arguments.
	 * @param string      $url      Request URL.
	 * @return false|array
	 */
	public function fake_plugin_directory( $response, $args, $url ) {
		if ( ! str_starts_with( $url, 'https://api.wordpress.org/plugins/info/1.2/' ) ) {
			return $response;
		}

		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$this->api_calls[] = $query['action'];

		$entry = function ( $slug ) {
			return array(
				'name'          => $slug,
				'slug'          => $slug,
				'download_link' => "https://downloads.wordpress.org/plugin/{$slug}.zip",
			);
		};

		if ( 'query_plugins' === $query['action'] ) {
			$body = array(
				'plugins' => array_map( $entry, array( 'woocommerce', 'elementor', 'wordpress-seo', 'contact-form-7', 'classic-editor', 'akismet', 'litespeed-cache' ) ),
			);
		} else {
			$body = array();
			foreach ( (array) $query['request']['slugs'] as $slug ) {
				$body[ $slug ] = in_array( $slug, self::WPORG, true ) ? $entry( $slug ) : array( 'error' => 'Plugin not found.' );
			}
		}

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body, JSON_UNESCAPED_SLASHES ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Each section's cards, as slugs.
	 *
	 * @return array<string, string[]>
	 */
	private function section_slugs() {
		return array_map(
			function ( $cards ) {
				return array_column( $cards, 'slug' );
			},
			wpcom_discover_section_cards()
		);
	}

	/**
	 * Discover opens the screen, with the Marketplace tab renamed Premium beside it, and goes with that tab's off switch.
	 *
	 * @param bool  $marketplace Whether the Marketplace tab's flag is on.
	 * @param array $expected    The tabs the screen gets.
	 * @dataProvider provide_tabs
	 */
	#[DataProvider( 'provide_tabs' )]
	public function test_adds_the_tab_first_and_renames_the_marketplace_tab( $marketplace, $expected ) {
		if ( ! $marketplace ) {
			remove_filter( 'jetpack_feature_flag_enabled_' . WPCOM_MARKETPLACE_TAB_FLAG, '__return_true' );
			add_filter( 'jetpack_feature_flag_enabled_' . WPCOM_MARKETPLACE_TAB_FLAG, '__return_false' );
		}

		$this->assertSame(
			$expected,
			apply_filters(
				'install_plugins_tabs',
				array(
					'featured' => 'Featured',
					'popular'  => 'Popular',
				)
			)
		);
	}

	/**
	 * Tabs with and without the Marketplace tab's flag.
	 *
	 * @return array
	 */
	public static function provide_tabs() {
		return array(
			'Marketplace on'  => array(
				true,
				array(
					WPCOM_DISCOVER_TAB    => 'Discover',
					WPCOM_MARKETPLACE_TAB => 'Premium',
					'featured'            => 'Featured',
					'popular'             => 'Popular',
				),
			),
			'Marketplace off' => array(
				false,
				array(
					'featured' => 'Featured',
					'popular'  => 'Popular',
				),
			),
		);
	}

	/**
	 * Products come from the catalog and everything else from one Plugin Directory request,
	 * in Calypso's order, leaving out what neither knows and popular plugins already featured.
	 */
	public function test_sections_mix_our_products_and_the_plugin_directory() {
		$sections = $this->section_slugs();

		$this->assertSame(
			array(
				'premium'      => array_slice( self::CATALOG, 0, 6 ),
				'monetization' => array( 'wordpress-seo-premium', 'give', 'sensei-pro', 'optinmonster', 'elementor' ),
				'featured'     => array( 'woocommerce', 'gravityforms', 'mailpoet', 'astra-pro', 'google-site-kit' ),
				'business'     => array( 'wordpress-seo-premium', 'woocommerce-bookings', 'mailpoet' ),
				'popular'      => array( 'elementor', 'wordpress-seo', 'contact-form-7', 'classic-editor', 'akismet', 'litespeed-cache' ),
				'ecommerce'    => array( 'woocommerce-subscriptions', 'woocommerce-paypal-payments' ),
			),
			$sections
		);
		$this->assertSame( array( 'plugin_information', 'query_plugins' ), $this->api_calls );

		$cards = wpcom_discover_section_cards();
		$this->assertTrue( $cards['monetization'][0]['wpcom_marketplace'] );
		$this->assertArrayNotHasKey( 'wpcom_marketplace', $cards['monetization'][1] );
		$this->assertSame( 'https://downloads.wordpress.org/plugin/give.zip', $cards['monetization'][1]['download_link'] );
	}

	/**
	 * The Featured tab lists our favorites first, then WordPress.org's picks without the ones already shown.
	 */
	public function test_featured_tab_lists_our_favorites_first() {
		$result = wpcom_discover_splice_featured( $this->wporg_featured(), 'query_plugins', (object) array( 'browse' => 'featured' ) );

		$this->assertSame(
			array( 'woocommerce', 'gravityforms', 'mailpoet', 'astra-pro', 'google-site-kit', 'wpzoom-ai-connect', 'mailpuff' ),
			array_column( $result->plugins, 'slug' )
		);
	}

	/**
	 * Other tabs and later pages keep WordPress.org's answer as it is.
	 *
	 * @dataProvider provide_unspliced_requests
	 *
	 * @param array $args Plugin API arguments.
	 */
	#[DataProvider( 'provide_unspliced_requests' )]
	public function test_only_the_featured_tabs_first_page_is_spliced( $args ) {
		$result = $this->wporg_featured();

		$this->assertSame( $result->plugins, wpcom_discover_splice_featured( $result, 'query_plugins', (object) $args )->plugins );
	}

	/**
	 * Requests the Featured tab splice leaves alone.
	 *
	 * @return array
	 */
	public static function provide_unspliced_requests() {
		return array(
			'Popular tab'      => array( array( 'browse' => 'popular' ) ),
			'Featured, page 2' => array(
				array(
					'browse' => 'featured',
					'page'   => 2,
				),
			),
		);
	}

	/**
	 * WordPress.org's Featured tab, with one of our favorites among its picks.
	 *
	 * @return object
	 */
	private function wporg_featured() {
		return (object) array(
			'info'    => array( 'results' => 3 ),
			'plugins' => array(
				array( 'slug' => 'wpzoom-ai-connect' ),
				array( 'slug' => 'woocommerce' ),
				array( 'slug' => 'mailpuff' ),
			),
		);
	}

	/**
	 * Each Browse all leads to the tab that lists the rest of its section, and collections have none.
	 */
	public function test_browse_all_links_lead_to_the_full_list() {
		$queries = array();
		foreach ( wpcom_discover_sections() as $key => $section ) {
			if ( isset( $section['browse_url'] ) ) {
				$this->assertStringEndsWith( 'plugin-install.php', (string) wp_parse_url( $section['browse_url'], PHP_URL_PATH ) );
				wp_parse_str( (string) wp_parse_url( $section['browse_url'], PHP_URL_QUERY ), $query );
				$queries[ $key ] = $query;
			}
		}

		$this->assertSame(
			array(
				'premium'  => array( 'tab' => WPCOM_MARKETPLACE_TAB ),
				'featured' => array( 'tab' => 'featured' ),
				'popular'  => array( 'tab' => 'popular' ),
			),
			$queries
		);
	}

	/**
	 * Checkout's Back returns to the tab the purchase started on, Discover being the default view.
	 *
	 * @dataProvider provide_back_tabs
	 *
	 * @param string $tab      The `tab` the screen was opened with.
	 * @param string $expected The tab Back returns to.
	 */
	#[DataProvider( 'provide_back_tabs' )]
	public function test_checkout_back_returns_to_the_tab_it_left( $tab, $expected ) {
		$_REQUEST['tab'] = $tab;

		$this->assertStringContainsString( 'tab=' . $expected, wpcom_marketplace_back_url() );
	}

	/**
	 * Tabs a purchase can start on.
	 *
	 * @return array
	 */
	public static function provide_back_tabs() {
		return array(
			'default view' => array( '', WPCOM_DISCOVER_TAB ),
			'Discover'     => array( WPCOM_DISCOVER_TAB, WPCOM_DISCOVER_TAB ),
			'Premium'      => array( WPCOM_MARKETPLACE_TAB, WPCOM_MARKETPLACE_TAB ),
			'Featured'     => array( 'featured', 'featured' ),
		);
	}

	/**
	 * On Atomic sites whose plan can't install plugins, both kinds of card lead to the plans page.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_cards_sell_the_plan_on_plans_without_plugins() {
		Functions\when( 'wpcom_site_has_feature' )->justReturn( false );

		wpcom_discover_banner_start( WP_Screen::get( 'plugin-install' ) );

		$plugin = array(
			'slug' => 'akismet',
			'name' => 'Akismet',
		);
		$links  = apply_filters( 'plugin_install_action_links', array( '', 'More Details' ), $plugin );
		$this->assertStringContainsString( 'https://wordpress.com/plans/', $links[0] );
		$this->assertSame( 'More Details', $links[1] );
		$this->assertStringStartsWith( 'https://wordpress.com/plans/', apply_filters( 'wpcom_marketplace_checkout_url', 'https://wordpress.com/checkout/', array() ) );
	}

	/**
	 * Only sites whose plan can't install plugins get the banner, on every tab, and checkout brings them
	 * back to the tab. WordPress.com picks the plans page or checkout with Personal, for an A/B test.
	 *
	 * @param bool $can_install Whether the site's plan installs plugins.
	 * @param bool $to_checkout Whether the banner goes straight to checkout.
	 * @dataProvider provide_plans
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[DataProvider( 'provide_plans' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_upgrade_banner_on_every_tab_only_on_plans_without_plugins( $can_install, $to_checkout ) {
		Functions\when( 'wpcom_site_has_feature' )->justReturn( $can_install );
		add_filter( 'wpcom_plugins_upgrade_to_checkout', $to_checkout ? '__return_true' : '__return_false' );

		wpcom_discover_banner_start( WP_Screen::get( 'plugin-install' ) );
		apply_filters( 'install_plugins_tabs', array_fill_keys( array( WPCOM_DISCOVER_TAB, 'featured', 'search' ), '' ) );

		foreach ( array( WPCOM_DISCOVER_TAB, 'featured', 'search' ) as $tab ) {
			$this->assertSame( $can_install ? false : 5, has_action( "install_plugins_{$tab}", 'wpcom_discover_banner' ), $tab );
		}

		if ( $can_install ) {
			return;
		}

		$GLOBALS['tab'] = 'featured'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The tab being drawn.

		ob_start();
		wpcom_discover_banner();
		$banner = ob_get_clean();

		preg_match( '/href="([^"]+)"/', $banner, $href );
		$url  = html_entity_decode( $href[1] );
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$this->assertStringStartsWith( $to_checkout ? "https://wordpress.com/checkout/{$site}/personal-bundle?" : "https://wordpress.com/plans/{$site}?", $url );
		$this->assertStringContainsString( 'tab=featured', $query['redirect_to'] );
		$this->assertSame( $to_checkout, str_contains( $banner, 'Personal plan' ) );
	}

	/**
	 * Plans with and without plugins.
	 *
	 * @return array
	 */
	public static function provide_plans() {
		return array(
			'free plan'              => array( false, false ),
			'free plan, to checkout' => array( false, true ),
			'Personal plan'          => array( true, false ),
		);
	}
}
