<?php
/**
 * Tests for the Marketplace tab on the Add Plugins screen.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\Marketplace_Catalog;
use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/wpcom-plugins/wpcom-marketplace-tab.php';

/**
 * Class Wpcom_Marketplace_Tab_Test
 */
class Wpcom_Marketplace_Tab_Test extends \WorDBless\BaseTestCase {

	/**
	 * Per-flag filter, so toggling ours leaves every other flag alone.
	 *
	 * @var string
	 */
	private const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . WPCOM_MARKETPLACE_TAB_FLAG;

	/**
	 * A product as the marketplace endpoint returns it.
	 *
	 * @var array
	 */
	private const PRODUCT = array(
		'id'                => 2509,
		'name'              => 'Gravity Forms',
		'slug'              => 'gravityforms',
		'software_slug'     => 'gravityforms',
		'short_description' => 'Build custom forms for any project.',
		'description'       => '<p>The long one.</p>',
		'icons'             => 'https://example.com/icon.png',
		'rating'            => '53.4',
		'author'            => '<a href="#">Gravity Forms</a>',
		'version'           => '3.1.1',
		'last_updated'      => '2026-09-03',
		'banners'           => null,
		'variations'        => array(
			'monthly' => array( 'product_id' => 2510 ),
			'yearly'  => array( 'product_id' => 2509 ),
		),
	);

	/**
	 * The store catalog, as /rest/v1.1/products shapes it.
	 *
	 * @var array
	 */
	private const STORE = array(
		2509 => array(
			'slug'  => 'gravityforms_yearly',
			'price' => '$132.00',
			'cost'  => 132.0,
		),
		2510 => array(
			'slug'  => 'gravityforms_monthly',
			'price' => '$13.00',
			'cost'  => 13.0,
		),
	);

	/**
	 * A priced card, as the tab renders it.
	 *
	 * @return array
	 */
	private function priced_card() {
		$catalog = Marketplace_Catalog::attach_pricing(
			array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ),
			self::STORE
		);

		return $catalog['gravityforms'];
	}

	/**
	 * Registers the flag again: the feature flags tests reset the registry it joined on load.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		wpcom_marketplace_register_flag();
	}

	/**
	 * Turn the tab on for the duration of a test.
	 *
	 * @return void
	 */
	private function enable_tab() {
		add_filter( self::FLAG_FILTER, '__return_true' );
	}

	/**
	 * Put a catalog in place without going near the network.
	 *
	 * @param array $products Products keyed by slug.
	 * @return void
	 */
	private function seed_catalog( array $products ) {
		set_transient( Marketplace_Catalog::LIST_CACHE_KEY, $products, HOUR_IN_SECONDS );
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	public function tear_down() {
		delete_transient( Marketplace_Catalog::LIST_CACHE_KEY );
		remove_filter( self::FLAG_FILTER, '__return_true' );
		wp_set_current_user( 0 );
		\Jetpack_Options::delete_option( 'id' );
		delete_site_transient( 'update_plugins' );
		Constants::clear_single_constant( 'IS_WPCOM' );

		parent::tear_down();
	}

	/**
	 * Every key core reads without an isset() guard has to be present, or the
	 * plugin card renders warnings.
	 */
	public function test_card_sets_every_field_core_reads_unguarded() {
		$card = Marketplace_Catalog::to_card( self::PRODUCT );

		$required = array(
			'name',
			'slug',
			'version',
			'author',
			'short_description',
			'sections',
			'icons',
			'rating',
			'num_ratings',
			'ratings',
			'active_installs',
			'downloaded',
			'last_updated',
			'homepage',
			'download_link',
			'contributors',
		);

		foreach ( $required as $key ) {
			$this->assertArrayHasKey( $key, $card, "Missing '$key', which core reads unguarded." );
		}

		// Core falls back to icons['default'] with no guard of its own.
		$this->assertArrayHasKey( 'default', $card['icons'] );
	}

	/**
	 * The wpcom shapes that core would choke on are converted, not passed through.
	 */
	public function test_card_normalizes_wpcom_shapes() {
		$card = Marketplace_Catalog::to_card( self::PRODUCT );

		// Icons arrive as a bare URL string, core wants the sized array.
		$this->assertSame( 'https://example.com/icon.png', $card['icons']['1x'] );
		$this->assertSame( 'https://example.com/icon.png', $card['icons']['default'] );

		$this->assertSame( 0, $card['rating'] );
		$this->assertSame( 0, $card['num_ratings'] );

		// The author arrives wrapped in a link that goes nowhere.
		$this->assertSame( 'Gravity Forms', $card['author'] );

		$this->assertSame( '', $card['download_link'] );

		$this->assertTrue( $card['wpcom_marketplace'] );
	}

	/**
	 * Retired and hidden products are not on offer and must not be listed.
	 */
	public function test_retired_and_hidden_products_are_not_listed() {
		$catalog = Marketplace_Catalog::to_catalog(
			array(
				self::PRODUCT,
				array_merge(
					self::PRODUCT,
					array(
						'slug'       => 'retired-one',
						'is_retired' => true,
					)
				),
				array_merge(
					self::PRODUCT,
					array(
						'slug'      => 'hidden-one',
						'is_hidden' => true,
					)
				),
			)
		);

		$this->assertSame( array( 'gravityforms' ), array_keys( $catalog ) );
	}

	/**
	 * A malformed entry is skipped rather than taking the whole catalog down.
	 */
	public function test_malformed_products_are_skipped() {
		$catalog = Marketplace_Catalog::to_catalog(
			array(
				'not an array',
				array( 'name' => 'No slug' ),
				self::PRODUCT,
			)
		);

		$this->assertSame( array( 'gravityforms' ), array_keys( $catalog ) );
	}

	/**
	 * Coming first is also what makes it the default: core lands on whichever tab
	 * comes first when none is requested.
	 */
	public function test_tab_is_registered_first_and_becomes_the_default() {
		$this->enable_tab();

		$tabs = wpcom_marketplace_add_tab(
			array(
				'featured'    => 'Featured',
				'popular'     => 'Popular',
				'recommended' => 'Recommended',
			)
		);

		$this->assertSame(
			array( WPCOM_MARKETPLACE_TAB, 'featured', 'popular', 'recommended' ),
			array_keys( $tabs )
		);
		$this->assertSame( WPCOM_MARKETPLACE_TAB, array_key_first( $tabs ) );
	}

	/**
	 * Core puts Search Results and Beta Testing ahead of Featured on the screens that
	 * add them, and means those to be the landing tab there.
	 */
	public function test_tab_does_not_displace_cores_own_leading_tabs() {
		$this->enable_tab();

		$tabs = wpcom_marketplace_add_tab(
			array(
				'beta'     => 'Beta Testing',
				'featured' => 'Featured',
				'popular'  => 'Popular',
			)
		);

		$this->assertSame(
			array( 'beta', WPCOM_MARKETPLACE_TAB, 'featured', 'popular' ),
			array_keys( $tabs )
		);
	}

	/**
	 * Falls back to the front when core has no Featured tab to anchor against.
	 */
	public function test_tab_goes_first_without_a_featured_anchor() {
		$this->enable_tab();

		$tabs = wpcom_marketplace_add_tab( array( 'popular' => 'Popular' ) );

		$this->assertSame( array( WPCOM_MARKETPLACE_TAB, 'popular' ), array_keys( $tabs ) );
	}

	/**
	 * Every site gets the tab unless the flag is turned off.
	 */
	public function test_tab_is_shown_by_default() {
		$this->assertSame(
			array( WPCOM_MARKETPLACE_TAB, 'featured' ),
			array_keys( wpcom_marketplace_add_tab( array( 'featured' => 'Featured' ) ) )
		);
	}

	/**
	 * Turning the flag off beats the registered default, whatever that becomes.
	 */
	public function test_tab_is_absent_when_flag_is_off() {
		add_filter( self::FLAG_FILTER, '__return_true' );
		$this->assertContains( WPCOM_MARKETPLACE_TAB, array_keys( wpcom_marketplace_add_tab( array( 'featured' => 'Featured' ) ) ) );
		remove_filter( self::FLAG_FILTER, '__return_true' );

		add_filter( self::FLAG_FILTER, '__return_false' );
		$this->assertSame(
			array( 'featured' ),
			array_keys( wpcom_marketplace_add_tab( array( 'featured' => 'Featured' ) ) )
		);
		remove_filter( self::FLAG_FILTER, '__return_false' );
	}

	/**
	 * The tab's own query is answered from the catalog, in sales order, on one page.
	 */
	public function test_plugins_api_lists_the_catalog_for_the_tab() {
		$this->enable_tab();
		$this->seed_catalog(
			array(
				'gravityforms' => $this->priced_card(),
				'second'       => array_merge( $this->priced_card(), array( 'slug' => 'second' ) ),
			)
		);

		$result = wpcom_marketplace_serve_plugins_api( false, 'query_plugins', (object) array( 'wpcom_marketplace' => true ) );

		$this->assertSame( array( 'gravityforms', 'second' ), array_column( $result->plugins, 'slug' ) );
		$this->assertSame( 2, $result->info['results'] );
		$this->assertSame( 1, $result->info['pages'] );
	}

	/**
	 * Cases for test_core_sees_installed_products_without_rechecking_updates().
	 *
	 * @return array[]
	 */
	public static function provide_installed_product_versions() {
		return array(
			'older, no update entry'   => array( '3.1.0', false, '3.1.0', 'latest_installed' ),
			'older, update entry'      => array( '3.1.0', true, '3.1.1', 'update_available' ),
			'same version as the card' => array( '3.1.1', false, '3.1.1', 'latest_installed' ),
		);
	}

	/**
	 * An installed product older than its card must not send core back to the update API, once per card.
	 *
	 * @dataProvider provide_installed_product_versions
	 *
	 * @param string $installed     Version installed on the site.
	 * @param bool   $has_update    Whether update_plugins lists an update for it.
	 * @param string $core_version  Version core should be handed.
	 * @param string $core_status   Status core should then report.
	 */
	#[DataProvider( 'provide_installed_product_versions' )]
	public function test_core_sees_installed_products_without_rechecking_updates( $installed, $has_update, $core_version, $core_status ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		// wp_mkdir_p() refuses the test environment's "../" plugin path.
		$dir = realpath( WP_PLUGIN_DIR ) . '/gravityforms';
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/gravityforms.php', "<?php\n/**\n * Plugin Name: Gravity Forms\n * Version: {$installed}\n */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		wp_cache_delete( 'plugins', 'plugins' );

		set_site_transient(
			'update_plugins',
			(object) array(
				'response' => $has_update ? array(
					'gravityforms/gravityforms.php' => (object) array(
						'slug'        => 'gravityforms',
						'new_version' => '3.1.1',
					),
				) : array(),
			)
		);

		$requests = 0;
		$count    = function ( $pre ) use ( &$requests ) {
			++$requests;
			return $pre;
		};
		add_filter( 'pre_http_request', $count );

		try {
			$card = wpcom_marketplace_for_core( Marketplace_Catalog::to_card( self::PRODUCT ) );

			$this->assertSame( $core_version, $card['version'] );
			$this->assertSame( $core_status, install_plugin_install_status( $card )['status'] );
			$this->assertTrue( wpcom_marketplace_is_installed( $card ) );
			$this->assertSame( 0, $requests, 'Core reran the update check.' );
		} finally {
			remove_filter( 'pre_http_request', $count );
			wp_delete_file( $dir . '/gravityforms.php' );
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			wp_cache_delete( 'plugins', 'plugins' );
		}
	}

	/**
	 * A card names only the plugins the site lacks, but core needs them all once the product is installed.
	 */
	public function test_a_card_needs_only_the_plugins_the_site_lacks() {
		$card    = array(
			'slug'             => 'sensei-pro',
			'requires_plugins' => array( 'woocommerce', 'sensei-lms' ),
		);
		$updates = array( 'woocommerce/woocommerce.php' => (object) array( 'slug' => 'woocommerce' ) );

		set_site_transient( 'update_plugins', (object) array( 'response' => $updates ) );
		$this->assertSame( array( 'sensei-lms' ), wpcom_marketplace_for_core( $card )['requires_plugins'] );

		$updates['sensei-pro/sensei-pro.php'] = (object) array( 'slug' => 'sensei-pro' );
		set_site_transient( 'update_plugins', (object) array( 'response' => $updates ) );
		$this->assertSame( $card['requires_plugins'], wpcom_marketplace_for_core( $card )['requires_plugins'] );
	}

	/**
	 * Core's list table shows an unreadable catalog as its own error, with a Try Again button.
	 */
	public function test_plugins_api_reports_an_empty_catalog() {
		$this->enable_tab();
		$this->seed_catalog( array() );

		$this->assertInstanceOf(
			WP_Error::class,
			wpcom_marketplace_serve_plugins_api( false, 'query_plugins', (object) array( 'wpcom_marketplace' => true ) )
		);
	}

	/**
	 * Core has no query for a tab it does not know, so the tab asks for the whole catalog.
	 */
	public function test_table_args_ask_for_the_whole_catalog_on_one_page() {
		add_filter( self::FLAG_FILTER, '__return_false' );
		$off = wpcom_marketplace_table_args( false );
		remove_filter( self::FLAG_FILTER, '__return_false' );
		$this->assertFalse( $off, 'Flag off.' );

		$this->enable_tab();
		$this->seed_catalog( array( 'gravityforms' => $this->priced_card() ) );
		$args = wpcom_marketplace_table_args( false );

		$this->assertTrue( $args['wpcom_marketplace'] );
		$this->assertSame( 1, $args['page'] );
		$this->assertSame( 1, $args['per_page'] );
	}

	/**
	 * A .org query is left for WordPress.org to answer.
	 */
	public function test_plugins_api_ignores_other_queries() {
		$this->enable_tab();
		$this->seed_catalog( array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ) );

		$this->assertFalse(
			wpcom_marketplace_serve_plugins_api( false, 'query_plugins', (object) array( 'browse' => 'popular' ) )
		);

		$GLOBALS['pagenow'] = 'plugin-install.php';
		$this->assertFalse(
			wpcom_marketplace_serve_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) )
		);
		unset( $GLOBALS['pagenow'] );
	}

	/**
	 * Details are served on the plugin screens, where the modal lives.
	 */
	public function test_details_are_served_on_the_plugin_install_screen() {
		$this->enable_tab();
		$this->seed_catalog( array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ) );

		$GLOBALS['pagenow'] = 'plugin-install.php';
		$result             = wpcom_marketplace_serve_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'gravityforms' ) );
		unset( $GLOBALS['pagenow'] );

		$this->assertIsObject( $result );
		$this->assertSame( 'gravityforms', $result->slug );
	}

	/**
	 * Simple sites draw the screen from plugins.php, under core's screen id.
	 */
	public function test_details_are_served_on_the_simple_screen() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		$this->enable_tab();
		$this->seed_catalog( array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ) );

		$GLOBALS['pagenow']        = 'plugins.php';
		$GLOBALS['current_screen'] = WP_Screen::get( 'plugin-install' );
		$result                    = wpcom_marketplace_serve_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'gravityforms' ) );
		unset( $GLOBALS['pagenow'], $GLOBALS['current_screen'] );

		$this->assertIsObject( $result );
		$this->assertSame( 'gravityforms', $result->slug );
	}

	/**
	 * Other admin screens call plugins_api( 'plugin_information' ) too, and none of
	 * them should pay for a catalog read.
	 */
	public function test_details_are_not_served_off_the_plugin_screens() {
		$this->enable_tab();
		$this->seed_catalog( array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ) );

		$GLOBALS['pagenow'] = 'admin.php';
		$result             = wpcom_marketplace_serve_plugins_api( false, 'plugin_information', (object) array( 'slug' => 'gravityforms' ) );
		unset( $GLOBALS['pagenow'] );

		$this->assertFalse( $result );
	}

	/**
	 * Another filter having already answered wins.
	 */
	public function test_plugins_api_does_not_override_an_earlier_result() {
		$this->enable_tab();

		$existing = (object) array( 'plugins' => array() );

		$this->assertSame(
			$existing,
			wpcom_marketplace_serve_plugins_api( $existing, 'query_plugins', (object) array( 'wpcom_marketplace' => true ) )
		);
	}

	/**
	 * Core resolves installed state from the directory name, so the card's slug has to
	 * be the software slug. Three products in the live catalog differ from their own.
	 */
	public function test_card_uses_the_software_slug() {
		$card = Marketplace_Catalog::to_card(
			array_merge(
				self::PRODUCT,
				array(
					'slug'          => 'mailpoet-business',
					'software_slug' => 'mailpoet-premium',
				)
			)
		);

		$this->assertSame( 'mailpoet-premium', $card['slug'] );
		$this->assertSame( 'mailpoet-business', $card['wpcom_product_slug'] );

		// The purchase link still needs the product slug.
		$this->assertStringContainsString( 'wordpress.com/plugins/mailpoet-business/', $card['homepage'] );
	}

	/**
	 * One product in the live catalog has no software slug at all.
	 */
	public function test_card_falls_back_to_the_product_slug() {
		$product = self::PRODUCT;
		unset( $product['software_slug'] );

		$this->assertSame( 'gravityforms', Marketplace_Catalog::to_card( $product )['slug'] );
	}

	/**
	 * The catalog is keyed by the slug core will ask for.
	 */
	public function test_catalog_is_keyed_by_software_slug() {
		$catalog = Marketplace_Catalog::to_catalog(
			array(
				array_merge(
					self::PRODUCT,
					array(
						'slug'          => 'js-composer',
						'software_slug' => 'js_composer',
					)
				),
			)
		);

		$this->assertSame( array( 'js_composer' ), array_keys( $catalog ) );
	}

	/**
	 * An unexpected payload shape produces a usable card rather than a warning.
	 */
	public function test_card_survives_unexpected_shapes() {
		$card = Marketplace_Catalog::to_card(
			array(
				'slug'    => 'odd-one',
				'icons'   => array( '1x' => 'https://example.com/a.png' ),
				'banners' => null,
			)
		);

		$this->assertSame( '', $card['version'] );
		$this->assertSame( '', $card['icons']['default'] );
		$this->assertSame( array(), $card['banners'] );
		$this->assertSame( '', $card['last_updated'] );
	}

	/**
	 * Core's details modal guards active_installs on isset(), so a zero would be
	 * rendered as the claim "Less Than 10 Active Installations".
	 */
	public function test_details_drop_the_browse_only_fields() {
		$this->enable_tab();
		$this->seed_catalog( array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ) );

		$details = Marketplace_Catalog::get_product_details( 'gravityforms' );

		$this->assertArrayNotHasKey( 'active_installs', $details );
		$this->assertArrayNotHasKey( 'downloaded', $details );

		// The list table does read it unguarded, so the card keeps it.
		$this->assertArrayHasKey( 'active_installs', Marketplace_Catalog::to_card( self::PRODUCT ) );
	}

	/**
	 * The cached shape changes with the code that builds it, so the key has to move
	 * too or sites keep serving whatever the previous version wrote.
	 */
	public function test_cache_keys_carry_the_version() {
		$this->assertStringContainsString( (string) Marketplace_Catalog::CACHE_VERSION, Marketplace_Catalog::LIST_CACHE_KEY );
		$this->assertStringContainsString( (string) Marketplace_Catalog::CACHE_VERSION, Marketplace_Catalog::PRODUCT_CACHE_PREFIX );
	}

	/**
	 * Vendor descriptions are WooCommerce.com product pages. Core's modal loads none
	 * of that CSS, so the layout markup has to go before it gets there.
	 */
	public function test_modal_html_drops_vendor_layout_markup() {
		$vendor = '<div class="features"><div class="feature feature__right">'
			. '<h3><span style="font-weight: 400;">Yoast SEO Premium</span></h3>'
			. '<span style="font-weight: 300;"><strong>Real-time SEO guidance</strong> and AI tools.</span>'
			. '<figure><img src="https://example.com/banner.png" alt="" /></figure>'
			. '</div></div>';

		$html = Marketplace_Catalog::to_modal_html( $vendor );

		$this->assertStringNotContainsString( '<div', $html );
		$this->assertStringNotContainsString( '<figure', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<span', $html );
		$this->assertStringNotContainsString( 'style=', $html );
		$this->assertStringNotContainsString( 'class=', $html );

		// The words survive, and so does the markup the modal can style.
		$this->assertStringContainsString( 'Real-time SEO guidance', $html );
		$this->assertStringContainsString( '<strong>', $html );
		$this->assertStringContainsString( '<h3>', $html );
	}

	/**
	 * Core only constrains images inside #section-screenshots, so that is where they
	 * have to go if they are to survive at a sane width.
	 */
	public function test_screenshots_are_lifted_out_of_the_description() {
		$vendor = '<figure class="graphic"><img src="https://example.com/one.png" alt="" width="494" height="300" /></figure>'
			. '<figure class="graphic"><div class="image__background" style="background: #0075b3;"></div>'
			. '<img src="https://example.com/two.png" alt="" width="494" height="300" /></figure>';

		$html = Marketplace_Catalog::to_screenshots_html( $vendor );

		$this->assertStringStartsWith( '<ol>', $html );
		$this->assertSame( 2, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'https://example.com/one.png', $html );
		$this->assertStringContainsString( 'https://example.com/two.png', $html );

		// Rebuilt from the URLs, so none of the vendor's markup rides along.
		$this->assertStringNotContainsString( 'figure', $html );
		$this->assertStringNotContainsString( 'class=', $html );
		$this->assertStringNotContainsString( 'style=', $html );
	}

	/**
	 * The same image used twice is one screenshot.
	 */
	public function test_screenshots_are_deduplicated() {
		$html = Marketplace_Catalog::to_screenshots_html(
			'<img src="https://example.com/a.png" /><img src="https://example.com/a.png" />'
		);

		$this->assertSame( 1, substr_count( $html, '<li>' ) );
	}

	/**
	 * A description with no images gets no section rather than an empty list.
	 */
	public function test_screenshots_absent_when_there_are_no_images() {
		$this->assertSame( '', Marketplace_Catalog::to_screenshots_html( '<div>Just words.</div>' ) );
		$this->assertSame( '', Marketplace_Catalog::to_screenshots_html( '' ) );
	}

	/**
	 * The source has no paragraph tags at all, so without re-paragraphing the text
	 * arrives as one run once the layout divs are gone.
	 */
	public function test_modal_html_paragraphs_text_that_had_none() {
		$vendor = '<div>First block of copy.</div><div>Second block of copy.</div>';

		$html = Marketplace_Catalog::to_modal_html( $vendor );

		$this->assertSame( 2, substr_count( $html, '<p>' ) );
		$this->assertStringContainsString( 'First block of copy.', $html );
		$this->assertStringContainsString( 'Second block of copy.', $html );
	}

	/**
	 * Links are the one attribute-bearing tag worth keeping.
	 */
	public function test_modal_html_keeps_links_and_lists() {
		$html = Marketplace_Catalog::to_modal_html(
			'<ul><li>One</li><li><a href="https://example.com" title="t">Two</a></li></ul>'
		);

		$this->assertStringContainsString( '<ul>', $html );
		$this->assertStringContainsString( '<li>One</li>', $html );
		$this->assertStringContainsString( 'href="https://example.com"', $html );
	}

	/**
	 * An empty description stays empty rather than becoming an empty paragraph.
	 */
	public function test_modal_html_leaves_an_empty_description_alone() {
		$this->assertSame( '', Marketplace_Catalog::to_modal_html( '' ) );
	}

	/**
	 * An unreachable wpcom empties the tab rather than breaking the screen, and is
	 * cached briefly so the next page load does not repeat the attempt.
	 *
	 * The connection fails before the HTTP layer here, so this covers the degradation
	 * path but not the request itself.
	 */
	public function test_catalog_degrades_when_wpcom_cannot_be_reached() {
		$fail = static function () {
			return new WP_Error( 'http_request_failed', 'offline' );
		};
		add_filter( 'pre_http_request', $fail );

		$products = Marketplace_Catalog::get_products();

		remove_filter( 'pre_http_request', $fail );

		$this->assertSame( array(), $products );
		$this->assertSame( array(), get_transient( Marketplace_Catalog::LIST_CACHE_KEY ) );
	}

	/**
	 * A heading is a heading. Stripping it glued its text onto the copy either side,
	 * and h2 is the level vendor pages actually use: 151 of them across 38 products.
	 */
	public function test_modal_html_keeps_every_heading_level() {
		$html = Marketplace_Catalog::to_modal_html( '<div>Intro copy.<h2>Key features</h2>More copy.</div>' );

		$this->assertStringContainsString( '<h2>Key features</h2>', $html );
		$this->assertStringNotContainsString( 'copy.Key features', $html );
		$this->assertStringNotContainsString( 'featuresMore', $html );
	}

	/**
	 * Table cells owe a break as much as the row around them does. Breaking on the
	 * row alone ran every cell in it together.
	 */
	public function test_modal_html_separates_table_cells() {
		$html = Marketplace_Catalog::to_modal_html(
			'<table><tr><td>Multiple keyphrases</td><td>Yes</td></tr><tr><th>Support</th><th>Included</th></tr></table>'
		);

		$this->assertStringNotContainsString( 'keyphrasesYes', $html );
		$this->assertStringNotContainsString( 'SupportIncluded', $html );
		$this->assertStringContainsString( 'Multiple keyphrases', $html );
		$this->assertStringContainsString( 'Included', $html );
	}

	/**
	 * Inline tags must not break. The catalog carries 77 `</span>`, and treating
	 * those like block tags would split sentences down the middle.
	 */
	public function test_modal_html_does_not_break_on_inline_tags() {
		$html = Marketplace_Catalog::to_modal_html( '<p>One <span>whole</span> sentence, <sup>really</sup> it is.</p>' );

		$this->assertStringContainsString( 'One whole sentence, really it is.', $html );
	}

	/**
	 * Core's modal allowlist has no b or i, so emphasis written with them would be
	 * dropped a filter later. Normalized to the tags that survive.
	 */
	public function test_modal_html_normalizes_b_and_i() {
		$html = Marketplace_Catalog::to_modal_html( '<p>Plain <b>bold</b> and <i>italic</i>.</p>' );

		$this->assertStringContainsString( '<strong>bold</strong>', $html );
		$this->assertStringContainsString( '<em>italic</em>', $html );

		// The rule must not catch <img>, which shares its first letter with <i>.
		$this->assertStringNotContainsString( '<emmg', Marketplace_Catalog::to_modal_html( '<p>A <img src="x.png" /> here.</p>' ) );
	}

	/**
	 * A description that is nothing but images and wrappers reduces to nothing, and
	 * the card's short description is left in place rather than blanked.
	 */
	public function test_modal_html_reduces_a_wrapper_only_description_to_nothing() {
		$this->assertSame( '', Marketplace_Catalog::to_modal_html( '<div><figure><img src="x.png" /></figure></div>' ) );
	}

	/**
	 * A javascript: href is dropped by wp_kses(). Pinned because the day someone
	 * simplifies this to strip_tags() is the day that stops being true.
	 */
	public function test_modal_html_drops_a_javascript_href() {
		$html = Marketplace_Catalog::to_modal_html( '<p><a href="javascript:alert(1)">Click</a></p>' );

		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringContainsString( 'Click', $html );
	}

	/**
	 * A lazy-loaded image carries its real source in data-src and a placeholder in
	 * src, and matching both turned the placeholder into a screenshot.
	 */
	public function test_screenshots_ignore_data_src() {
		$html = Marketplace_Catalog::to_screenshots_html( '<img data-src="https://example.com/real.png" src="https://example.com/1x1.gif" />' );

		$this->assertStringContainsString( '1x1.gif', $html );
		$this->assertStringNotContainsString( 'real.png', $html );
	}

	/**
	 * A slug that is not ours has no details to serve.
	 */
	public function test_details_are_null_for_an_unknown_slug() {
		$this->seed_catalog( array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ) );

		$this->assertNull( Marketplace_Catalog::get_product_details( 'not-ours' ) );
	}

	/**
	 * Checkout is addressed by store slug, which the marketplace payload does not
	 * carry: it gives a numeric id that has to be resolved against the store catalog.
	 */
	public function test_pricing_is_resolved_from_the_store_catalog() {
		$card = $this->priced_card();

		$this->assertSame( 'gravityforms_yearly', $card['wpcom_pricing']['yearly']['slug'] );
		$this->assertSame( '$132.00', $card['wpcom_pricing']['yearly']['price'] );
		$this->assertSame( 'gravityforms_monthly', $card['wpcom_pricing']['monthly']['slug'] );
	}

	/**
	 * A variation the store does not know is left out rather than half-populated.
	 */
	public function test_pricing_skips_unknown_variations() {
		$catalog = Marketplace_Catalog::attach_pricing(
			array( 'gravityforms' => Marketplace_Catalog::to_card( self::PRODUCT ) ),
			array( 2509 => self::STORE[2509] )
		);

		$this->assertArrayHasKey( 'yearly', $catalog['gravityforms']['wpcom_pricing'] );
		$this->assertArrayNotHasKey( 'monthly', $catalog['gravityforms']['wpcom_pricing'] );
	}

	/**
	 * Simple sites supply the store catalog, since their API client cannot request it.
	 */
	public function test_the_store_catalog_can_be_supplied() {
		$supplied = static function () {
			return array(
				'gravityforms_yearly' => array(
					'product_id'   => 2509,
					'cost_display' => '$132.00',
					'cost'         => 132,
				),
			);
		};
		$fetch    = new ReflectionMethod( Marketplace_Catalog::class, 'fetch_store_products' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$fetch->setAccessible( true );
		}

		add_filter( 'wpcom_marketplace_store_products', $supplied );
		$store = $fetch->invoke( null );
		remove_filter( 'wpcom_marketplace_store_products', $supplied );

		$this->assertSame( 'gravityforms_yearly', $store[2509]['slug'] );
		$this->assertSame( '$132.00', $store[2509]['price'] );
	}

	/**
	 * The button goes straight to checkout, which is what the Calypso product page's
	 * own button does. Landing there is the whole point of skipping that page.
	 */
	public function test_checkout_url_targets_the_store_product() {
		$url = Marketplace_Catalog::checkout_url( $this->priced_card(), 'yearly' );

		$this->assertStringContainsString( '/checkout/', $url );
		$this->assertStringContainsString( 'gravityforms_yearly', $url );
		$this->assertStringEndsWith( '#step2', $url );
	}

	/**
	 * Checkout sends Back wherever it feels like otherwise, and for someone arriving
	 * from wp-admin that is the plan picker rather than the screen they left.
	 */
	public function test_checkout_url_carries_a_back_url() {
		$url = Marketplace_Catalog::checkout_url(
			$this->priced_card(),
			'yearly',
			'https://example.org/wp-admin/plugin-install.php?tab=' . WPCOM_MARKETPLACE_TAB
		);

		$this->assertStringContainsString( 'checkoutBackUrl=', $url );
		$this->assertStringContainsString( rawurlencode( 'https://example.org/wp-admin/plugin-install.php' ), $url );

		// The query has to land before the fragment, or checkout never reads it.
		$this->assertLessThan( strpos( $url, '#step2' ), strpos( $url, 'checkoutBackUrl=' ) );
		$this->assertStringEndsWith( '#step2', $url );
	}

	/**
	 * The parameter is omitted rather than sent empty when there is nowhere to go back to.
	 */
	public function test_checkout_url_omits_an_empty_back_url() {
		$this->assertStringNotContainsString(
			'checkoutBackUrl',
			Marketplace_Catalog::checkout_url( $this->priced_card(), 'yearly' )
		);
	}

	/**
	 * Checkout returns to the page it was left from, which waits for the install there instead of Calypso.
	 */
	public function test_checkout_url_returns_to_the_back_url_naming_the_product() {
		$back = 'https://example.org/wp-admin/plugin-install.php?tab=' . WPCOM_MARKETPLACE_TAB;

		wp_parse_str( (string) wp_parse_url( Marketplace_Catalog::checkout_url( $this->priced_card(), 'yearly', $back ), PHP_URL_QUERY ), $atomic );
		Constants::set_constant( 'IS_WPCOM', true );
		wp_parse_str( (string) wp_parse_url( Marketplace_Catalog::checkout_url( $this->priced_card(), 'yearly', $back ), PHP_URL_QUERY ), $simple );

		$this->assertSame( $back . '&wpcom-marketplace-purchased=gravityforms', $atomic['redirect_to'] ?? null );
		$this->assertSame( $atomic['redirect_to'] ?? null, $simple['redirect_to'] ?? null );
	}

	/**
	 * With no page to return to, Simple still waits for the move to Atomic on Calypso's thank-you page.
	 */
	public function test_checkout_url_sends_simple_to_the_marketplace_thank_you() {
		$atomic = Marketplace_Catalog::checkout_url( $this->priced_card(), 'yearly' );

		Constants::set_constant( 'IS_WPCOM', true );
		$simple = Marketplace_Catalog::checkout_url( $this->priced_card(), 'yearly' );

		wp_parse_str( (string) wp_parse_url( $simple, PHP_URL_QUERY ), $query );
		$this->assertStringNotContainsString( 'redirect_to', $atomic );
		$this->assertSame( '/marketplace/thank-you/example.org?plugins=gravityforms', $query['redirect_to'] ?? null );
		$this->assertStringEndsWith( '#step2', $simple );
	}

	/**
	 * The card's button sends Back to this tab.
	 */
	public function test_button_sends_checkout_back_to_the_tab() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$button = wpcom_marketplace_card_button( $this->priced_card() );

		$this->assertStringContainsString( 'checkoutBackUrl', $button );
		$this->assertStringContainsString( rawurlencode( 'plugin-install.php' ), $button );
	}

	/**
	 * Simple sends a purchase that checkout alone cannot complete through Calypso.
	 */
	public function test_purchase_can_be_sent_elsewhere() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$calypso = static function () {
			return 'https://wordpress.com/plugins/gravityforms/example.org';
		};

		add_filter( 'wpcom_marketplace_checkout_url', $calypso );
		$button = wpcom_marketplace_card_button( $this->priced_card() );
		remove_filter( 'wpcom_marketplace_checkout_url', $calypso );

		$this->assertStringContainsString( 'href="https://wordpress.com/plugins/gravityforms/example.org"', $button );
	}

	/**
	 * A site whose plan lacks purchased plugins buys a plan with the plugin, so the button says so.
	 *
	 * Separate: the stubbed function would otherwise outlive the test and relabel every later button.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_button_says_when_the_purchase_needs_a_plan_too() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		Functions\when( 'wpcom_site_has_feature' )->justReturn( true );
		$purchase = wpcom_marketplace_card_button( $this->priced_card() );

		Functions\when( 'wpcom_site_has_feature' )->justReturn( false );
		$upgrade = wpcom_marketplace_card_button( $this->priced_card() );

		$this->assertStringContainsString( '>Purchase</a>', $purchase );
		$this->assertStringNotContainsString( 'wpcom-marketplace-card__upgrade', $purchase );
		$this->assertStringContainsString( '>Upgrade and purchase</a>', $upgrade );
		$this->assertStringContainsString( 'wpcom-marketplace-card__upgrade', $upgrade );
	}

	/**
	 * No store product means nothing to buy.
	 */
	public function test_checkout_url_is_empty_without_a_variation() {
		$this->assertSame( '', Marketplace_Catalog::checkout_url( $this->priced_card(), 'weekly' ) );
		$this->assertSame( '', Marketplace_Catalog::checkout_url( Marketplace_Catalog::to_card( self::PRODUCT ), 'yearly' ) );
	}

	/**
	 * The card's action buys the plugin by the month, or by the year when it has no priced monthly term.
	 */
	public function test_button_targets_monthly_checkout() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$button = wpcom_marketplace_card_button( $this->priced_card() );

		$this->assertStringContainsString( 'gravityforms_monthly', $button );
		$this->assertStringNotContainsString( 'gravityforms_yearly', $button );
		$this->assertStringContainsString( 'class="button button-compact"', $button );
		$this->assertStringContainsString( 'Purchase', $button );

		$yearly_only = $this->priced_card();
		unset( $yearly_only['wpcom_pricing']['monthly'] );
		$this->assertStringContainsString( 'gravityforms_yearly', wpcom_marketplace_card_button( $yearly_only ) );

		// The card shows the yearly price then, so checkout must not sell the month.
		$unpriced_month = $this->priced_card();
		unset( $unpriced_month['wpcom_pricing']['monthly']['price'] );
		$this->assertStringContainsString( 'gravityforms_yearly', wpcom_marketplace_card_button( $unpriced_month ) );
	}

	/**
	 * The price moved out of the button and into its own block, so the button says
	 * what it does rather than what it costs.
	 */
	public function test_button_does_not_carry_the_price() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$button = wpcom_marketplace_card_button( $this->priced_card() );

		$this->assertStringNotContainsString( '$132.00', $button );
	}

	/**
	 * A product with no store variation still gets somewhere useful.
	 */
	public function test_button_falls_back_to_the_product_page() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$button = wpcom_marketplace_card_button( Marketplace_Catalog::to_card( self::PRODUCT ) );

		$this->assertStringContainsString( 'Get started', $button );
		$this->assertStringContainsString( 'wordpress.com/plugins/gravityforms/', $button );
		// Same tab: this is still the purchase path, not a detour.
		$this->assertStringNotContainsString( 'target=', $button );
	}

	/**
	 * The tab is core's list table, inside #plugin-filter, which core's live search empties.
	 */
	public function test_the_tab_draws_cores_list_table_inside_the_form() {
		global $wp_list_table;

		$previous      = $wp_list_table;
		$wp_list_table = new class() {
			/**
			 * Stands in for core's cards.
			 */
			public function display() {
				echo '<div id="the-list">cards</div>';
			}
		};

		ob_start();
		wpcom_marketplace_render_table();
		$html = ob_get_clean();

		$wp_list_table = $previous;

		$this->assertMatchesRegularExpression( '#^<form id="plugin-filter" method="post"><div class="wpcom-marketplace-list"><div id="the-list">cards</div></div></form>$#s', $html );
	}

	/**
	 * Both price rows, as one string.
	 *
	 * @param array $card Normalized product data.
	 * @return string
	 */
	private function price_html( array $card ) {
		return trim( implode( ' ', wpcom_marketplace_price_rows( $card ) ) );
	}

	/**
	 * Collapses runs of whitespace, since the rendered markup is indented.
	 *
	 * @param string $html Rendered markup.
	 * @return string
	 */
	private static function squash( $html ) {
		return (string) preg_replace( '/\s+/', ' ', $html );
	}

	/**
	 * Prices read as "$10.00/month", so the noun has to follow the term.
	 */
	public function test_term_noun_follows_the_term() {
		$this->assertSame( 'month', wpcom_marketplace_term_noun( 'monthly' ) );
		$this->assertSame( 'year', wpcom_marketplace_term_noun( 'yearly' ) );
	}

	/**
	 * The stylesheet scopes itself to this class, so losing it unstyles the tab.
	 */
	public function test_body_class_marks_the_tab() {
		$this->assertStringContainsString( 'wpcom-marketplace-tab', wpcom_marketplace_body_class( 'wp-admin' ) );
		$this->assertStringContainsString( 'wp-admin', wpcom_marketplace_body_class( 'wp-admin' ) );
	}

	/**
	 * The headline is the month, which is what the button charges, and never the year divided by twelve.
	 */
	public function test_the_headline_is_the_monthly_price() {
		$rows = wpcom_marketplace_price_rows( $this->priced_card() );

		$this->assertStringContainsString( '$13.00', $rows['headline'] );
		$this->assertStringContainsString( '/month', $rows['headline'] );
		$this->assertStringNotContainsString( 'Save', $rows['headline'] );
		$this->assertStringNotContainsString( '$11.00', $this->price_html( $this->priced_card() ) );
	}

	/**
	 * The yearly price and its saving follow, for a site that can buy the plugin as it is.
	 */
	public function test_the_yearly_price_and_its_saving_follow() {
		$note = wpcom_marketplace_price_rows( $this->priced_card() )['note'];

		$this->assertStringContainsString( '<span class="wpcom-marketplace-card__note">or $132.00/year</span>', $note );
		$this->assertStringContainsString( 'Save 15%', $note );
	}

	/**
	 * A site that buys a plan with the product is told so where the yearly price was.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_note_says_the_purchase_needs_a_plan_upgrade() {
		Functions\when( 'wpcom_site_has_feature' )->justReturn( false );

		$html = $this->price_html( $this->priced_card() );
		$this->assertStringContainsString( '<span class="wpcom-marketplace-card__requirement">Requires a plan upgrade</span>', $html );
		$this->assertStringNotContainsString( '/year', $html );

		$referral                                     = $this->priced_card();
		$referral['wpcom_pricing']['yearly']['type']  = 'saas_plugin';
		$referral['wpcom_pricing']['monthly']['type'] = 'saas_plugin';
		$this->assertStringNotContainsString( 'Requires a plan upgrade', $this->price_html( $referral ), 'Bought from the vendor.' );
	}

	/**
	 * A product with no monthly variation is priced by the year, with nothing under it.
	 */
	public function test_a_yearly_only_product_shows_no_alternative() {
		$card = $this->priced_card();
		unset( $card['wpcom_pricing']['monthly'] );

		$html = $this->price_html( $card );

		$this->assertStringContainsString( '$132.00', $html );
		$this->assertStringContainsString( '/year', $html );
		$this->assertStringNotContainsString( 'or $', $html );
	}

	/**
	 * A product we cannot sell by the year is priced by the month, with nothing under it.
	 */
	public function test_a_monthly_only_product_prices_at_the_month() {
		$card = $this->priced_card();
		unset( $card['wpcom_pricing']['yearly'] );

		$html = $this->price_html( $card );

		$this->assertStringContainsString( '$13.00', $html );
		$this->assertStringContainsString( '/month', $html );
		$this->assertStringNotContainsString( '/year', $html );
	}

	/**
	 * A saving too small to act on is noise, so it is not shown at all.
	 */
	public function test_a_negligible_saving_is_not_advertised() {
		$card = $this->priced_card();

		// A year that costs twelve months: nothing saved.
		$card['wpcom_saving'] = 0;

		$html = $this->price_html( $card );

		$this->assertStringNotContainsString( 'wpcom-marketplace-card__saving', $html );
	}

	/**
	 * A product we cannot price still renders, minus the price block.
	 */
	public function test_an_unpriced_product_renders_no_price_block() {
		$this->assertSame( '', $this->price_html( Marketplace_Catalog::to_card( self::PRODUCT ) ) );
	}

	/**
	 * The saving is a percentage because it is not a flat discount: across the
	 * catalog it runs from nothing at all to a third off.
	 */
	public function test_yearly_saving_is_the_gap_against_twelve_months() {
		$this->assertSame(
			15,
			Marketplace_Catalog::yearly_saving(
				array(
					'yearly'  => array( 'cost' => 132.0 ),
					'monthly' => array( 'cost' => 13.0 ),
				)
			)
		);

		// Nothing to compare against.
		$this->assertSame( 0, Marketplace_Catalog::yearly_saving( array( 'yearly' => array( 'cost' => 132.0 ) ) ) );

		// A year that costs more than twelve months is not a saving. This is Nelio:
		// $2,748 a year against $99 a month.
		$this->assertSame(
			0,
			Marketplace_Catalog::yearly_saving(
				array(
					'yearly'  => array( 'cost' => 2748.0 ),
					'monthly' => array( 'cost' => 99.0 ),
				)
			)
		);

		// And a gap too large to be two billing terms of one product is refused
		// rather than stated. This is MailPoet: $312 a year against $140 a month,
		// which the arithmetic calls 81% off.
		$this->assertSame(
			0,
			Marketplace_Catalog::yearly_saving(
				array(
					'yearly'  => array( 'cost' => 312.0 ),
					'monthly' => array( 'cost' => 140.0 ),
				)
			)
		);
	}

	/**
	 * Cut at a word, near the 150 characters WordPress.org allows, so cards stay core's height.
	 */
	public function test_long_descriptions_are_cut_to_wordpress_org_length() {
		$card                      = $this->priced_card();
		$card['short_description'] = str_repeat( 'Forms for every project. ', 12 );

		$description = wpcom_marketplace_card_description( $card );

		$this->assertLessThanOrEqual( 151, mb_strlen( $description ) );
		$this->assertStringEndsWith( 'project…', $description );
	}

	/**
	 * "Plugins" is on nearly every product and says nothing on a screen that only
	 * lists plugins, so the category is the first tag after it.
	 */
	public function test_the_category_skips_the_plugins_tag() {
		$card = Marketplace_Catalog::to_card(
			array_merge(
				self::PRODUCT,
				array(
					'tags' => array(
						'plugins' => 'Plugins',
						'seo'     => 'SEO',
					),
				)
			)
		);

		$this->assertSame( 'SEO', $card['wpcom_category'] );

		$only_plugins = Marketplace_Catalog::to_card(
			array_merge( self::PRODUCT, array( 'tags' => array( 'plugins' => 'Plugins' ) ) )
		);

		$this->assertSame( '', $only_plugins['wpcom_category'] );
	}

	/**
	 * A referral card, as the store shapes one: variations priced like anything else,
	 * with the product type as the only thing saying it is not ours to sell.
	 *
	 * @return array
	 */
	private function referral_card() {
		$card = $this->priced_card();

		$card['wpcom_pricing']['yearly']['type']  = 'saas_plugin';
		$card['wpcom_pricing']['monthly']['type'] = 'saas_plugin';
		$card['wpcom_referral_url']               = 'https://example.com/vendor-pricing';

		return $card;
	}

	/**
	 * The product type is what marks a referral. Nothing about the shape of the
	 * payload does: it carries variations and prices like any other product.
	 */
	public function test_a_saas_product_type_marks_a_referral() {
		$this->assertTrue( Marketplace_Catalog::is_referral( $this->referral_card() ) );
		$this->assertFalse( Marketplace_Catalog::is_referral( $this->priced_card() ) );
		$this->assertFalse( Marketplace_Catalog::is_referral( Marketplace_Catalog::to_card( self::PRODUCT ) ) );
	}

	/**
	 * The store's figures for a referral are not what the vendor charges.
	 */
	public function test_a_referral_starts_for_free_instead_of_showing_a_price() {
		$html = $this->price_html( $this->referral_card() );

		$this->assertStringContainsString( 'Start for free', $html );
		$this->assertStringNotContainsString( '$', $html );
		$this->assertStringNotContainsString( 'Save', $html );
	}

	/**
	 * Signs in a local user linked to WordPress.com account 12345, on blog 67890.
	 *
	 * @return void
	 */
	private function sign_in_wpcom_user() {
		$user_id = wp_insert_user(
			array(
				'user_login' => 'referred',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			)
		);

		update_user_meta( $user_id, 'wpcom_user_id', '12345' );
		wp_set_current_user( $user_id );
		\Jetpack_Options::update_option( 'id', 67890 );
	}

	/**
	 * Checkout cannot complete a referral, so the action goes to the vendor instead.
	 */
	public function test_a_referral_links_to_the_vendor_not_checkout() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$this->sign_in_wpcom_user();

		$button = wpcom_marketplace_card_button( $this->referral_card() );

		$this->assertStringContainsString( 'https://example.com/vendor-pricing?uuid=12345%2B67890', $button );
		$this->assertStringContainsString( 'Get started', $button );
		$this->assertStringNotContainsString( 'noreferrer', $button );
		$this->assertStringNotContainsString( 'wordpress.com/checkout', $button );
		$this->assertStringNotContainsString( 'Purchase', $button );
	}

	/**
	 * The vendor reads the account and site from `uuid`, so it has to arrive as one value.
	 */
	public function test_the_referral_url_names_the_account_and_site() {
		\Jetpack_Options::update_option( 'id', 67890 );

		$card                       = $this->referral_card();
		$card['wpcom_referral_url'] = 'https://example.com/new?p=155&partner=wpcom';

		$this->assertSame(
			'https://example.com/new?p=155&partner=wpcom&uuid=12345%2B67890',
			Marketplace_Catalog::referral_url( $card, 12345 )
		);
		$this->assertSame( '', Marketplace_Catalog::referral_url( $card, 0 ) );
	}

	/**
	 * A referral without the site's blog id would reach the vendor naming no site.
	 */
	public function test_the_referral_url_needs_a_blog_id() {
		$this->assertSame( '', Marketplace_Catalog::referral_url( $this->referral_card(), 12345 ) );
	}

	/**
	 * Without an account to refer, the vendor could not match the order, so Calypso takes over.
	 */
	public function test_a_referral_with_no_account_to_refer_goes_to_the_product_page() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		\Jetpack_Options::update_option( 'id', 67890 );

		$button = wpcom_marketplace_card_button( $this->referral_card() );

		$this->assertStringContainsString( 'https://wordpress.com/plugins/gravityforms/', $button );
		$this->assertStringNotContainsString( 'uuid=', $button );
		$this->assertStringNotContainsString( 'vendor-pricing', $button );
	}

	/**
	 * With nowhere to send someone, no action is better than one that goes nowhere.
	 */
	public function test_a_referral_without_a_vendor_url_renders_no_action() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

		$card                       = $this->referral_card();
		$card['wpcom_referral_url'] = '';

		$this->assertSame( '', wpcom_marketplace_card_button( $card ) );
	}

	/**
	 * Core's dependency notice reads `requires_plugins`, so the card carries the product's
	 * requirements, minus anything that names the product itself.
	 */
	public function test_requires_plugins_come_from_the_requirements() {
		$card = Marketplace_Catalog::to_card(
			array_merge(
				self::PRODUCT,
				array(
					'requirements' => array(
						'plugins' => array( 'woocommerce', 'woocommerce-payments', 'gravityforms', '', 7, 'woocommerce' ),
						'themes'  => array( 'astra' ),
					),
				)
			)
		);

		$this->assertSame( array( 'woocommerce', 'woocommerce-payments' ), $card['requires_plugins'] );
		$this->assertSame( array(), Marketplace_Catalog::to_card( self::PRODUCT )['requires_plugins'] );
	}

	/**
	 * The dependency cache only answers for slugs some product in the catalog needs.
	 */
	public function test_dependency_slugs_cover_the_whole_catalog() {
		$this->seed_catalog(
			array(
				'a' => array( 'requires_plugins' => array( 'woocommerce', 'woocommerce-payments' ) ),
				'b' => array( 'requires_plugins' => array( 'woocommerce', 'wp-job-manager' ) ),
				'c' => array(),
			)
		);

		$this->assertSame( array( 'woocommerce', 'woocommerce-payments', 'wp-job-manager' ), Marketplace_Catalog::get_dependency_slugs() );
	}

	/**
	 * The referral URL comes through from the endpoint's own field.
	 */
	public function test_the_referral_url_is_read_from_the_payload() {
		$card = Marketplace_Catalog::to_card(
			array_merge( self::PRODUCT, array( 'saas_landing_page' => 'https://example.com/vendor' ) )
		);

		$this->assertSame( 'https://example.com/vendor', $card['wpcom_referral_url'] );
		$this->assertSame( '', Marketplace_Catalog::to_card( self::PRODUCT )['wpcom_referral_url'] );
	}

	/**
	 * A priced card for a product the Woo bundle includes.
	 *
	 * @return array
	 */
	private function bundled_card() {
		return array_merge(
			$this->priced_card(),
			array(
				'name' => 'WooCommerce Bookings',
				'slug' => 'woocommerce-bookings',
			)
		);
	}

	/**
	 * Stubs the plan check: the site can install purchased plugins, and has the Woo bundle or not.
	 *
	 * @param bool $bundle Whether the plan has the Woo bundle.
	 * @return void
	 */
	private function stub_features( $bundle ) {
		Functions\when( 'wpcom_site_has_feature' )->alias(
			static function ( $feature ) use ( $bundle ) {
				return 'woo-bundle-extensions' === $feature ? $bundle : true;
			}
		);
	}

	/**
	 * A plan with the Woo bundle shows its products as included, with no price to pay.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_an_included_product_shows_no_price() {
		$this->stub_features( true );

		$this->assertSame(
			array(
				'headline' => '<span class="wpcom-marketplace-card__amount">Included with your plan</span>',
				'note'     => '',
			),
			wpcom_marketplace_price_rows( $this->bundled_card() )
		);
	}

	/**
	 * An included product installs from the card. It has no checkout to link to.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_an_included_product_gets_an_install_button() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$this->stub_features( true );

		$button = wpcom_marketplace_card_button( $this->bundled_card() );

		$this->assertStringStartsWith( '<button type="button" class="button button-compact', $button );
		$this->assertStringContainsString( 'data-wpcom-marketplace-track="included_install"', $button );
		$this->assertStringContainsString( 'data-wpcom-marketplace-slug="woocommerce-bookings"', $button );
		$this->assertStringContainsString( 'aria-label="Install WooCommerce Bookings"', $button );
		$this->assertStringContainsString( '>Install</button>', $button );
		$this->assertStringNotContainsString( 'href=', $button );
	}

	/**
	 * Once installed, an included product is managed like any other, through core's button.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_an_installed_included_product_keeps_cores_button() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$this->stub_features( true );
		set_site_transient(
			'update_plugins',
			(object) array(
				'response' => array(
					'woocommerce-bookings/woocommerce-bookings.php' => (object) array(
						'slug'        => 'woocommerce-bookings',
						'new_version' => '9.9.9',
					),
				),
			)
		);

		$card   = $this->bundled_card();
		$button = wpcom_marketplace_card_button( $card );

		$this->assertStringNotContainsString( 'included_install', $button );
		$this->assertSame( wp_get_plugin_action_button( 'WooCommerce Bookings', $card, true, true ), $button );
	}

	/**
	 * Without the Woo bundle, its products are sold like any other.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_bundled_product_is_for_sale_without_the_feature() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$this->stub_features( false );

		$button = wpcom_marketplace_card_button( $this->bundled_card() );

		$this->assertSame( wpcom_marketplace_price_rows( $this->priced_card() ), wpcom_marketplace_price_rows( $this->bundled_card() ) );
		$this->assertStringContainsString( 'data-wpcom-marketplace-track="purchase"', $button );
		$this->assertStringContainsString( '>Purchase</a>', $button );
		$this->assertStringNotContainsString( 'included_install', $button );
	}

	/**
	 * The feature covers the bundle's products, not the rest of the catalog.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_other_products_are_for_sale_with_the_feature() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$this->stub_features( true );

		$html   = $this->price_html( $this->priced_card() );
		$button = wpcom_marketplace_card_button( $this->priced_card() );

		$this->assertStringContainsString( '$132.00', $html );
		$this->assertStringNotContainsString( 'Included with your plan', $html );
		$this->assertStringContainsString( '>Purchase</a>', $button );
		$this->assertFalse( wpcom_marketplace_is_included( $this->priced_card() ) );
	}

	/**
	 * The filter changes which products the bundle covers.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_included_products_can_be_filtered() {
		$this->stub_features( true );
		$this->assertSame( array( 'woocommerce-bookings', 'woocommerce-subscriptions' ), wpcom_marketplace_included_slugs() );

		$gravity = static function ( $slugs ) {
			return array_merge( $slugs, array( 'gravityforms' ) );
		};
		add_filter( 'wpcom_marketplace_included_slugs', $gravity );
		$this->assertTrue( wpcom_marketplace_is_included( $this->priced_card() ) );
		remove_filter( 'wpcom_marketplace_included_slugs', $gravity );
	}

	/**
	 * Tracks rides along with the tab, and only the tab.
	 */
	public function test_the_tab_loads_its_tracks_script() {
		wpcom_marketplace_render_tab();
		remove_filter( 'admin_body_class', 'wpcom_marketplace_body_class' );

		$this->assertTrue( wp_script_is( 'jetpack-mu-wpcom-wpcom-marketplace-tab', 'enqueued' ) );
	}
}
