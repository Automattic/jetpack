<?php
/**
 * Tests for the PayPal_Payment_Buttons class.
 *
 * @package automattic/jetpack-paypal-payments
 */

namespace Automattic\Jetpack\PaypalPayments;

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/trait-paypal-resource-fixtures.php';
require_once __DIR__ . '/trait-paypal-tracks-events.php';

/**
 * Class Paypal_Payment_Buttons_Test
 *
 * @coversDefaultClass Automattic\Jetpack\PaypalPayments\PayPal_Payment_Buttons
 * @covers \Automattic\Jetpack\PaypalPayments\PayPal_Payment_Buttons
 * @covers \Automattic\Jetpack\PaypalPayments\PayPal_Tracks
 */
#[CoversClass( PayPal_Payment_Buttons::class )]
#[CoversClass( PayPal_Tracks::class )]
class Paypal_Payment_Buttons_Test extends TestCase {

	use PayPal_Resource_Fixtures;
	use PayPal_Tracks_Events;

	/**
	 * The `jetpack_stats_extra` calls made so far, as key and value pairs.
	 *
	 * @var array[]
	 */
	private $stats_extras = array();

	/**
	 * Give the site the blog id Tracks events carry, and capture the view counter.
	 */
	protected function setUp(): void {
		parent::setUp();
		// Constants::set_constant() only fakes IS_WPCOM, so blog_id comes from the Jetpack `id` option.
		\Jetpack_Options::update_option( 'id', 1234 );
		add_action( 'jetpack_stats_extra', array( $this, 'capture_stats_extra' ), 10, 2 );
	}

	/**
	 * Clean up after each test.
	 */
	protected function tearDown(): void {
		parent::tearDown();
		// Clean up any registered scripts.
		global $wp_scripts;
		$wp_scripts = null;

		\WP_Block_Supports::$block_to_render = null;

		remove_all_filters( self::FLAG_FILTER );
		remove_all_filters( self::SANDBOX_FLAG_FILTER );
		remove_all_filters( PayPal_Payment_Buttons::SANDBOX_PARTNER_ATTRIBUTION_FILTER );
		delete_option( PayPal_OAuth::ENVIRONMENT_OPTION_KEY );
		wp_set_current_user( 0 );
		PayPal_OAuth::delete_credentials();
		Feature_Flags::reset();

		// The Tracks cases change the request, the query and the user.
		unset( $GLOBALS['jetpack_paypal_test_captured_events'], $_GET['theme_preview'] );
		Constants::clear_constants();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_action( 'jetpack_stats_extra', array( $this, 'capture_stats_extra' ), 10 );
		set_current_screen( 'front' );
		// WP_Query::init() leaves is_embed set, so start from a fresh query.
		$GLOBALS['wp_query']     = new \WP_Query();
		$GLOBALS['wp_customize'] = null;
		delete_option( PayPal_OAuth::ENVIRONMENT_OPTION_KEY );
		delete_option( PayPal_API_Client::DELETED_RESOURCES_OPTION );
		\Jetpack_Options::delete_option( 'id' );
	}

	/**
	 * Record a `jetpack_stats_extra` call.
	 *
	 * @param string $key   The stat group.
	 * @param string $value The stat.
	 */
	public function capture_stats_extra( $key, $value ) {
		$this->stats_extras[] = array( $key, $value );
	}

	/**
	 * Per-flag filter that forces the API-managed buttons on.
	 */
	private const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . PayPal_Payment_Buttons::API_MANAGED_BUTTONS_FLAG;

	private const SANDBOX_FLAG_FILTER = 'jetpack_feature_flag_enabled_' . PayPal_Payment_Buttons::SANDBOX_FLAG;

	/**
	 * The three formats that draw styled text, and the attributes each one reads.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const TEXT_FORMATS = array(
		'caption' => array(
			'format'   => 'QR',
			'color'    => 'captionColor',
			'fontSize' => 'captionFontSize',
			'selector' => 'class="jetpack-paypal-button__qr-caption"',
		),
		'link'    => array(
			'format'   => 'LINK',
			'color'    => 'linkColor',
			'fontSize' => 'linkFontSize',
			'selector' => 'class="jetpack-paypal-button__paypal-link"',
		),
		'button'  => array(
			'format'   => 'BUTTON',
			'color'    => 'buttonTextColor',
			'fontSize' => 'buttonFontSize',
			'selector' => 'class="jetpack-paypal-button__checkout-link wp-element-button"',
		),
	);

	/**
	 * Register the PayPal routes the way production does -- on rest_api_init --
	 * and return the resulting route table.
	 *
	 * @return array The REST server's route table.
	 */
	private function build_rest_routes() {
		global $wp_rest_server;
		$wp_rest_server = null;

		remove_all_actions( 'rest_api_init' );
		PayPal_Payment_Buttons::init_rest_api();

		$routes = rest_get_server()->get_routes();

		remove_all_actions( 'rest_api_init' );

		return $routes;
	}

	public function test_feature_flag_registers_off_by_default() {
		Feature_Flags::reset();

		PayPal_Payment_Buttons::register_feature_flags();

		$definition = Feature_Flags::get( PayPal_Payment_Buttons::API_MANAGED_BUTTONS_FLAG );
		$this->assertIsArray( $definition );
		$this->assertFalse( $definition['default'] );
		$this->assertFalse( PayPal_Payment_Buttons::is_api_managed_enabled() );

		$sandbox = Feature_Flags::get( PayPal_Payment_Buttons::SANDBOX_FLAG );
		$this->assertIsArray( $sandbox );
		$this->assertFalse( $sandbox['default'] );
		$this->assertFalse( PayPal_Payment_Buttons::is_sandbox_enabled() );
	}

	public function test_is_sandbox_enabled_honours_the_flag_filter() {
		PayPal_Payment_Buttons::register_feature_flags();
		add_filter( self::SANDBOX_FLAG_FILTER, '__return_true' );

		$this->assertTrue( PayPal_Payment_Buttons::is_sandbox_enabled() );
	}

	public function test_is_api_managed_enabled_honours_the_flag_filter() {
		PayPal_Payment_Buttons::register_feature_flags();
		add_filter( self::FLAG_FILTER, '__return_true' );

		$this->assertTrue( PayPal_Payment_Buttons::is_api_managed_enabled() );
	}

	public function test_add_editor_feature_flags_reports_the_flag_state() {
		PayPal_Payment_Buttons::register_feature_flags();

		$flags = PayPal_Payment_Buttons::add_editor_feature_flags( array( 'other-flag' => true ) );
		$this->assertSame(
			array(
				'other-flag'                         => true,
				PayPal_Payment_Buttons::API_MANAGED_BUTTONS_FLAG => false,
				PayPal_Payment_Buttons::SANDBOX_FLAG => false,
			),
			$flags
		);

		add_filter( self::FLAG_FILTER, '__return_true' );
		add_filter( self::SANDBOX_FLAG_FILTER, '__return_true' );

		$flags = PayPal_Payment_Buttons::add_editor_feature_flags( array() );
		$this->assertTrue( $flags[ PayPal_Payment_Buttons::API_MANAGED_BUTTONS_FLAG ] );
		$this->assertTrue( $flags[ PayPal_Payment_Buttons::SANDBOX_FLAG ] );
	}

	public function test_register_rest_routes_registers_the_routes_while_the_flag_is_on() {
		PayPal_Payment_Buttons::register_feature_flags();
		add_filter( self::FLAG_FILTER, '__return_true' );

		$routes = $this->build_rest_routes();

		$this->assertArrayHasKey( '/wpcom/v2/paypal/connection', $routes );
		$this->assertArrayHasKey( '/wpcom/v2/paypal/buttons', $routes );
	}

	/**
	 * On WordPress.com the flag can turn on after the routes are registered.
	 */
	public function test_a_flag_turned_on_after_the_routes_are_registered_opens_them() {
		PayPal_Payment_Buttons::register_feature_flags();
		add_filter( self::FLAG_FILTER, '__return_false' );
		$this->build_rest_routes();

		remove_filter( self::FLAG_FILTER, '__return_false' );
		add_filter( self::FLAG_FILTER, '__return_true' );
		$this->log_in( 'administrator' );
		$response = rest_get_server()->dispatch( new \WP_REST_Request( 'GET', '/wpcom/v2/paypal/connection' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '/wpcom/v2/paypal/connection', $response->get_matched_route() );
		$this->assertArrayHasKey( 'partner_attribution_id', $response->get_data() );
	}

	/**
	 * Gutenberg omits attributes matching the default, so buttons saved as stacked carry
	 * no buttonType -- the default must stay 'stacked' or they re-render as single.
	 */
	public function test_a_legacy_stacked_button_still_renders_the_sdk_widget() {
		register_block_type_from_metadata(
			dirname( __DIR__, 2 ) . '/src/paypal-payment-buttons',
			array( 'render_callback' => array( PayPal_Payment_Buttons::class, 'render_block' ) )
		);

		$html = do_blocks( '<!-- wp:jetpack/paypal-payment-buttons {"scriptSrc":"https://www.paypal.com/sdk/js?client-id=TEST&components=hosted-buttons","hostedButtonId":"ABC123XYZ"} /-->' );

		unregister_block_type( 'jetpack/paypal-payment-buttons' );

		$this->assertStringContainsString( 'paypal-container-ABC123XYZ', $html );
		$this->assertStringNotContainsString( '/ncp/payment/', $html );
	}

	/**
	 * Content can render before the visible pass, so a legacy stacked button draws its
	 * container and render call on every render.
	 */
	public function test_a_legacy_stacked_button_renders_on_every_pass() {
		$attributes = array(
			'buttonType'     => 'stacked',
			'scriptSrc'      => 'https://www.paypal.com/sdk/js?client-id=test',
			'hostedButtonId' => 'LEGACYTWICE',
		);

		$html = PayPal_Payment_Buttons::render_block( $attributes, '' ) . PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertSame( 2, substr_count( $html, 'id="paypal-container-LEGACYTWICE"' ) );
		$this->assertSame( 2, $this->count_render_calls( 'LEGACYTWICE' ) );
	}

	/**
	 * Data provider for valid hosted button ids, as the editor has saved them.
	 *
	 * @return array[]
	 */
	public static function provide_valid_hosted_button_ids() {
		return array(
			'plain'                  => array( 'AB-12_cd' ),
			'padded with whitespace' => array( " AB-12_cd \n" ),
		);
	}

	/**
	 * @dataProvider provide_valid_hosted_button_ids
	 *
	 * @param string $hosted_button_id The saved id.
	 */
	#[DataProvider( 'provide_valid_hosted_button_ids' )]
	public function test_a_legacy_single_button_posts_to_its_paypal_payment_page( $hosted_button_id ) {
		$html = PayPal_Payment_Buttons::render_block(
			array(
				'buttonType'     => 'single',
				'buttonText'     => 'Pay',
				'hostedButtonId' => $hosted_button_id,
			),
			''
		);

		$this->assertStringContainsString( 'action="https://www.paypal.com/ncp/payment/AB-12_cd?at_code=', $html );
		$this->assertStringContainsString( 'class="pp-AB-12_cd"', $html );
	}

	/**
	 * Data provider for hosted button ids that do not match PayPal's id format.
	 *
	 * @return array[]
	 */
	public static function provide_invalid_hosted_button_ids() {
		return array(
			'css breakout'   => array( 'x{}body{background:red!important}.y' ),
			'path traversal' => array( '../../signin' ),
			'space'          => array( 'ABC 123' ),
			'semicolon'      => array( 'ABC;123' ),
			'non-string'     => array( array( 'ABC123' ) ),
		);
	}

	/**
	 * @dataProvider provide_invalid_hosted_button_ids
	 *
	 * @param mixed $hosted_button_id The invalid id.
	 */
	#[DataProvider( 'provide_invalid_hosted_button_ids' )]
	public function test_a_legacy_single_button_with_an_invalid_hosted_button_id_renders_nothing( $hosted_button_id ) {
		$html = PayPal_Payment_Buttons::render_block(
			array(
				'buttonType'     => 'single',
				'buttonText'     => 'Pay',
				'hostedButtonId' => $hosted_button_id,
			),
			''
		);

		$this->assertEmpty( $html );
	}

	/**
	 * A `file:` asset field here makes core register the editor bundle a second time,
	 * on top of the copy load_editor_scripts() already enqueues.
	 */
	public function test_block_json_declares_no_asset_fields() {
		$metadata = json_decode(
			file_get_contents( dirname( __DIR__, 2 ) . '/src/paypal-payment-buttons/block.json' ),
			true
		);

		$this->assertArrayNotHasKey( 'editorScript', $metadata );
		$this->assertArrayNotHasKey( 'editorStyle', $metadata );
		$this->assertArrayNotHasKey( 'style', $metadata );
	}

	public function test_register_block_style_registers_the_front_end_handle() {
		wp_deregister_script( PayPal_Payment_Buttons::STYLE_HANDLE );

		PayPal_Payment_Buttons::register_block_style();

		$this->assertTrue( wp_script_is( PayPal_Payment_Buttons::STYLE_HANDLE, 'registered' ) );

		wp_deregister_script( PayPal_Payment_Buttons::STYLE_HANDLE );
	}

	public function test_register_block_attaches_the_front_end_style() {
		PayPal_Payment_Buttons::register_block();
		$block_type = \WP_Block_Type_Registry::get_instance()->get_registered( PayPal_Payment_Buttons::BLOCK_NAME );
		unregister_block_type( PayPal_Payment_Buttons::BLOCK_NAME );

		$this->assertNotNull( $block_type );
		$this->assertSame( array( PayPal_Payment_Buttons::STYLE_HANDLE ), $block_type->style_handles );
	}

	public function test_init_admin_registers_nothing_while_the_flag_is_off() {
		remove_all_actions( 'init' );
		remove_all_actions( 'admin_menu' );
		remove_all_actions( 'wp_ajax_' . PayPal_Email_Sender::AJAX_ACTION );

		PayPal_Payment_Buttons::register_feature_flags();

		PayPal_Payment_Buttons::init_admin();
		do_action( 'init' );

		// Covers the outcome, not the guard: both maybe_init() methods gate on the flag
		// themselves, so this still passes if init_admin()'s own check is removed. The
		// guard's only other effect -- keeping both classes off the autoloader -- is
		// process-global, so no in-process assertion can pin it.
		$this->assertFalse( has_action( 'admin_menu', array( PayPal_Admin_Page::class, 'register_menu' ) ) );
		$this->assertFalse( has_action( 'wp_ajax_' . PayPal_Email_Sender::AJAX_ACTION, array( PayPal_Email_Sender::class, 'handle_send' ) ) );

		remove_all_actions( 'init' );
	}

	public function test_init_admin_wires_the_admin_page_up_once_the_flag_is_on() {
		remove_all_actions( 'init' );
		remove_all_actions( 'admin_menu' );
		remove_all_actions( 'wp_ajax_' . PayPal_Email_Sender::AJAX_ACTION );

		PayPal_Payment_Buttons::register_feature_flags();
		add_filter( self::FLAG_FILTER, '__return_true' );

		PayPal_Payment_Buttons::init_admin();
		do_action( 'init' );

		$this->assertNotFalse( has_action( 'admin_menu', array( PayPal_Admin_Page::class, 'register_menu' ) ) );
		$this->assertNotFalse( has_action( 'wp_ajax_' . PayPal_Email_Sender::AJAX_ACTION, array( PayPal_Email_Sender::class, 'handle_send' ) ) );

		remove_all_actions( 'init' );
		remove_all_actions( 'admin_menu' );
		remove_all_actions( 'wp_ajax_' . PayPal_Email_Sender::AJAX_ACTION );
	}

	/**
	 * Put WP into a block-render context.
	 *
	 * The render callback calls get_block_wrapper_attributes(), which reads
	 * WP_Block_Supports::$block_to_render. WordPress sets that while rendering a
	 * block; calling the render callback directly leaves it null, which older
	 * WordPress releases warn about instead of bailing out.
	 *
	 * @param array $attributes The block attributes being rendered.
	 */
	private function set_up_block_render_context( array $attributes ) {
		\WP_Block_Supports::$block_to_render = array(
			'blockName' => 'jetpack/paypal-payment-buttons',
			'attrs'     => $attributes,
		);
	}

	/**
	 * An API-managed block on a BUTTON-mode payment.
	 *
	 * @param array $extra Attributes to add or override.
	 * @return array
	 */
	private function stacked_attributes( array $extra = array() ) {
		return array_merge(
			array(
				'isApiManaged' => true,
				'format'       => 'STACKED',
				'resourceId'   => 'PLB-STACKED1',
				'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-STACKED1',
				'productName'  => 'Widget',
				'price'        => '10.00',
				'currencyCode' => 'USD',
				'scriptSrc'    => 'https://www.paypal.com/sdk/js?client-id=abc',
			),
			$extra
		);
	}

	public function test_render_block_stacked_draws_the_sdk_container() {
		$attributes = $this->stacked_attributes();
		$this->set_up_block_render_context( $attributes );

		$html = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'id="paypal-container-PLB-STACKED1"', $html );
		// PayPal draws the whole card, so the block adds nothing around the container.
		$this->assertStringNotContainsString( 'jetpack-paypal-button__button', $html );
	}

	/**
	 * The block path puts the block wrapper around PayPal's container.
	 */
	public function test_render_block_stacked_wraps_the_container_in_the_block_wrapper() {
		register_block_type_from_metadata(
			dirname( __DIR__, 2 ) . '/src/paypal-payment-buttons',
			array( 'render_callback' => array( PayPal_Payment_Buttons::class, 'render_block' ) )
		);

		$html = do_blocks(
			'<!-- wp:jetpack/paypal-payment-buttons ' . wp_json_encode(
				$this->stacked_attributes(
					array(
						'resourceId'  => 'PLB-WRAP1',
						'paymentLink' => 'https://www.paypal.com/ncp/payment/PLB-WRAP1',
					)
				),
				JSON_UNESCAPED_SLASHES
			) . ' /-->'
		);

		unregister_block_type( 'jetpack/paypal-payment-buttons' );

		$this->assertMatchesRegularExpression(
			'#class="[^"]*wp-block-jetpack-paypal-payment-buttons[^"]*"[^>]*><div id="paypal-container-PLB-WRAP1"></div></div>#',
			$html
		);
	}

	public function test_render_block_stacked_falls_back_to_the_single_button_on_an_empty_script_src() {
		// PayPal grants the mode per account, and an empty scriptSrc means it has yet
		// to. The editor says so on every save, and the published page still has to sell.
		$attributes = $this->stacked_attributes( array( 'scriptSrc' => '' ) );
		$this->set_up_block_render_context( $attributes );

		$html = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__button', $html );
		$this->assertStringNotContainsString( 'paypal-container-', $html );
	}

	public function test_render_block_stacked_falls_back_when_the_script_src_is_off_paypal() {
		$attributes = $this->stacked_attributes( array( 'scriptSrc' => 'https://evil.example.com/sdk.js' ) );
		$this->set_up_block_render_context( $attributes );

		$html = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__button', $html );
		$this->assertStringNotContainsString( 'evil.example.com', $html );
	}

	public function test_render_block_stacked_draws_the_container_on_every_render() {
		// Content can render before the visible pass, so every pass keeps the container.
		$attributes = $this->stacked_attributes();
		$this->set_up_block_render_context( $attributes );

		$first  = PayPal_Payment_Buttons::render_block( $attributes, '' );
		$second = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'id="paypal-container-PLB-STACKED1"', $first );
		$this->assertStringContainsString( 'id="paypal-container-PLB-STACKED1"', $second );
		$this->assertStringNotContainsString( 'jetpack-paypal-button__button', $second );
		$this->assertSame( 2, $this->count_render_calls( 'PLB-STACKED1' ) );
	}

	public function test_legacy_and_api_managed_stacked_blocks_share_one_sdk_tag() {
		$attributes = $this->stacked_attributes();
		$this->set_up_block_render_context( $attributes );

		PayPal_Payment_Buttons::render_block( $attributes, '' );
		PayPal_Payment_Buttons::render_block(
			array(
				'buttonType'     => 'stacked',
				'scriptSrc'      => 'https://www.paypal.com/sdk/js?client-id=abc',
				'hostedButtonId' => 'LEGACY1',
			),
			''
		);

		ob_start();
		wp_scripts()->do_items( array( PayPal_Payment_Buttons::SDK_SCRIPT_HANDLE ) );
		$html = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $html, 'src="https://www.paypal.com/sdk/js' ) );
		$this->assertSame( 1, substr_count( $html, 'data-namespace=' ) );
		$this->assertSame( 1, substr_count( $html, 'data-paypal-partner-attribution-id=' ) );
		$this->assertSame( 1, $this->count_render_calls( 'PLB-STACKED1' ) );
		$this->assertSame( 1, $this->count_render_calls( 'LEGACY1' ) );
	}

	/**
	 * Count the queued HostedButtons render calls for a button id.
	 *
	 * @param string $hosted_button_id The hosted button id.
	 * @return int
	 */
	private function count_render_calls( $hosted_button_id ) {
		$after = (array) wp_scripts()->get_data( PayPal_Payment_Buttons::SDK_SCRIPT_HANDLE, 'after' );
		return substr_count( implode( '', $after ), '.render("#paypal-container-' . $hosted_button_id . '")' );
	}

	public function test_tag_paypal_sdk_script_adds_the_namespace_and_the_partner_attribution_id() {
		$tag = PayPal_Payment_Buttons::tag_paypal_sdk_script(
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- A fixture of PayPal's snippet, not an enqueue.
			'<script src="https://www.paypal.com/sdk/js"></script>',
			PayPal_Payment_Buttons::SDK_SCRIPT_HANDLE
		);

		$this->assertStringContainsString( 'data-namespace="paypal_payment_buttons"', $tag );
		$this->assertStringContainsString(
			'data-paypal-partner-attribution-id="' . PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID . '"',
			$tag
		);
	}

	public function test_tag_paypal_sdk_script_leaves_other_scripts_alone() {
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- A fixture of PayPal's snippet, not an enqueue.
		$other = '<script src="https://example.com/app.js"></script>';

		$this->assertSame( $other, PayPal_Payment_Buttons::tag_paypal_sdk_script( $other, 'some-other-handle' ) );
	}

	public function test_sdk_host_endpoint_waits_for_the_feature_flag() {
		remove_all_actions( 'init' );
		remove_all_actions( 'admin_post_' . PayPal_Payment_Buttons::SDK_HOST_ACTION );

		PayPal_Payment_Buttons::register_feature_flags();

		PayPal_Payment_Buttons::init_admin();
		do_action( 'init' );

		$this->assertFalse( has_action( 'admin_post_' . PayPal_Payment_Buttons::SDK_HOST_ACTION ) );

		remove_all_actions( 'init' );
	}

	public function test_sdk_host_endpoint_is_registered_once_the_flag_is_on() {
		remove_all_actions( 'init' );
		remove_all_actions( 'admin_post_' . PayPal_Payment_Buttons::SDK_HOST_ACTION );

		PayPal_Payment_Buttons::register_feature_flags();
		add_filter( self::FLAG_FILTER, '__return_true' );

		PayPal_Payment_Buttons::init_admin();
		do_action( 'init' );

		$this->assertNotFalse(
			has_action( 'admin_post_' . PayPal_Payment_Buttons::SDK_HOST_ACTION ),
			'The editor cannot draw the stacked preview without this endpoint.'
		);
		// The frame is for logged-in editors, so the nopriv twin stays off.
		$this->assertFalse(
			has_action( 'admin_post_nopriv_' . PayPal_Payment_Buttons::SDK_HOST_ACTION )
		);

		remove_all_actions( 'init' );
		remove_all_actions( 'admin_post_' . PayPal_Payment_Buttons::SDK_HOST_ACTION );
	}

	public function test_sdk_host_styles_include_both_sizing_rules() {
		// Losing either rule clips every stacked card in the editor.
		$print = new \ReflectionMethod( PayPal_Payment_Buttons::class, 'print_sdk_host_styles' );
		if ( PHP_VERSION_ID < 80100 ) {
			$print->setAccessible( true );
		}

		ob_start();
		$print->invoke( null );
		$css = preg_replace( '/\s+/', ' ', (string) ob_get_clean() );

		$this->assertStringContainsString( 'body { margin: 0; }', $css );
		$this->assertStringContainsString( 'body > div { display: flow-root; }', $css );
	}

	public function test_sdk_host_url_points_at_the_admin_post_action() {
		$this->assertStringContainsString(
			'action=' . PayPal_Payment_Buttons::SDK_HOST_ACTION,
			PayPal_Payment_Buttons::get_sdk_host_url()
		);
	}

	/**
	 * Both states of the API-managed buttons flag.
	 *
	 * @return array<string, array<int, bool>>
	 */
	public static function provide_flag_states() {
		return array(
			'flag on'  => array( true ),
			'flag off' => array( false ),
		);
	}

	/**
	 * Any editor user loads the editor script data, so it has only URLs. The client id
	 * comes with an admin's read of a payment.
	 *
	 * @dataProvider provide_flag_states
	 *
	 * @param bool $enabled Whether the flag is on.
	 */
	#[DataProvider( 'provide_flag_states' )]
	public function test_editor_script_data_has_only_the_sdk_host_url( $enabled ) {
		add_filter( self::FLAG_FILTER, $enabled ? '__return_true' : '__return_false' );
		PayPal_OAuth::store_credentials( 'stored-client-id', 'stored-client-secret' );

		PayPal_Payment_Buttons::load_editor_scripts();

		$this->assertSame(
			array(
				'window.jetpackPayPalPayments = ' . wp_json_encode(
					array(
						'sdkHostUrl'          => PayPal_Payment_Buttons::get_sdk_host_url(),
						'onboardingReturnUrl' => PayPal_Payment_Buttons::get_onboarding_return_url(),
						'assetsUrl'           => PayPal_Payment_Buttons::get_assets_url(),
					),
					JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
				) . ';',
			),
			array_values( array_filter( (array) wp_scripts()->get_data( 'jp-paypal-payments-ncps-blocks', 'before' ) ) )
		);
		// The bundle appends `images/...` to the assets URL, so it must be the build dir, one level above the script's dir.
		$this->assertSame(
			PayPal_Payment_Buttons::get_assets_url() . 'paypal-payment-buttons/editor.js',
			strtok( wp_scripts()->registered['jp-paypal-payments-ncps-blocks']->src, '?' )
		);
	}

	/**
	 * PayPal reaches the return page from its own popup, which need not carry the
	 * login cookie, so it has to answer logged-out requests as well.
	 */
	public function test_onboarding_return_endpoint_answers_logged_in_and_logged_out_requests() {
		remove_all_actions( 'init' );
		remove_all_actions( 'admin_post_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION );
		remove_all_actions( 'admin_post_nopriv_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION );

		PayPal_Payment_Buttons::register_feature_flags();
		add_filter( self::FLAG_FILTER, '__return_true' );

		PayPal_Payment_Buttons::init_admin();
		do_action( 'init' );

		$this->assertNotFalse( has_action( 'admin_post_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION ) );
		$this->assertNotFalse( has_action( 'admin_post_nopriv_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION ) );

		remove_all_actions( 'init' );
		remove_all_actions( 'admin_post_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION );
		remove_all_actions( 'admin_post_nopriv_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION );
	}

	public function test_onboarding_return_endpoint_waits_for_the_feature_flag() {
		remove_all_actions( 'init' );
		remove_all_actions( 'admin_post_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION );

		PayPal_Payment_Buttons::register_feature_flags();

		PayPal_Payment_Buttons::init_admin();
		do_action( 'init' );

		$this->assertFalse( has_action( 'admin_post_' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION ) );

		remove_all_actions( 'init' );
	}

	public function test_onboarding_return_url_points_at_the_admin_post_action() {
		$this->assertStringContainsString(
			'action=' . PayPal_Payment_Buttons::ONBOARDING_RETURN_ACTION,
			PayPal_Payment_Buttons::get_onboarding_return_url()
		);
		// PayPal caps return_url at 127 characters.
		$this->assertLessThanOrEqual( 127, strlen( PayPal_Payment_Buttons::get_onboarding_return_url() ) );
	}

	/**
	 * The return page relays PayPal's query string to the editor and nothing else:
	 * no site data goes on a page that answers logged-out requests.
	 */
	public function test_onboarding_return_page_relays_paypal_query_to_a_same_origin_window() {
		PayPal_OAuth::store_credentials( 'stored-client-id', 'stored-client-secret' );

		$markup = PayPal_Payment_Buttons::onboarding_return_markup();

		$this->assertStringContainsString( '"' . PayPal_Payment_Buttons::ONBOARDING_RETURN_MESSAGE . '"', $markup );
		$this->assertStringContainsString( 'merchantIdInPayPal', $markup );
		$this->assertStringContainsString( 'postMessage( message, window.location.origin )', $markup );
		// The popup has no opener once it has been through paypal.com, so the
		// channel is the delivery that counts.
		$this->assertStringContainsString( 'new BroadcastChannel( "' . PayPal_Payment_Buttons::ONBOARDING_RETURN_MESSAGE . '" )', $markup );
		$this->assertStringNotContainsString( 'stored-client', $markup );
	}

	/**
	 * The note is for a popup that cannot close itself; in the editor's frame it
	 * shows over the post while onboarding is completed.
	 */
	public function test_onboarding_return_page_hides_its_note_inside_the_editor_frame() {
		$markup = PayPal_Payment_Buttons::onboarding_return_markup();

		$this->assertStringContainsString( '<p id="note">', $markup );
		$this->assertMatchesRegularExpression(
			'/if \( framed \) \{\s*(?:\/\/[^\n]*\n\s*)?document\.getElementById\( "note" \)\.hidden = true;/',
			$markup
		);
	}

	/**
	 * The return page handler serves the markup covered above.
	 */
	public function test_onboarding_return_page_is_served() {
		/**
		 * Stop at the first esc_html() in the markup, before the page reaches its exit().
		 *
		 * @return never
		 * @throws \RuntimeException Always.
		 */
		$stop_at_the_markup = static function () {
			throw new \RuntimeException( 'markup' );
		};
		$stopped_at         = null;

		add_filter( 'esc_html', $stop_at_the_markup );

		ob_start();
		try {
			PayPal_Payment_Buttons::render_onboarding_return();
		} catch ( \RuntimeException $e ) {
			$stopped_at = $e->getMessage();
		} finally {
			ob_end_clean();
			remove_filter( 'esc_html', $stop_at_the_markup );
		}

		$this->assertSame( 'markup', $stopped_at );
	}

	/**
	 * The arguments wp_die() was last called with.
	 *
	 * @var array|null
	 */
	private $wp_die_args = null;

	/**
	 * A wp_die() handler that throws instead of ending the process, so the refusal
	 * can be asserted on.
	 *
	 * @return callable
	 */
	public function throwing_wp_die_handler() {
		/**
		 * Record the wp_die() call and throw where it would have exited.
		 *
		 * @param string $message The wp_die() message.
		 * @param string $title   The wp_die() title.
		 * @param array  $args    The wp_die() arguments.
		 * @return never
		 * @throws \RuntimeException Always.
		 */
		return function ( $message, $title, $args ) {
			$this->wp_die_args = array_merge(
				array(
					'message' => $message,
					'title'   => $title,
				),
				$args
			);
			throw new \RuntimeException( 'wp_die' );
		};
	}

	/**
	 * Where run_sdk_host() stopped: 'wp_die' or 'markup'.
	 *
	 * @var string|null
	 */
	private $sdk_host_stopped_at = null;

	/**
	 * Run render_sdk_host() and return what it emitted.
	 *
	 * Both of its exits have to be caught. wp_die() ends the process, so its handler is
	 * swapped for one that throws, and the page itself ends in exit(), so the esc_html()
	 * on the <title> throws instead. Everything up to the title is within reach that way.
	 *
	 * @return string The markup emitted before the run was stopped.
	 */
	private function run_sdk_host() {
		$this->wp_die_args         = null;
		$this->sdk_host_stopped_at = null;

		// The refusal copy goes through esc_html too, so let that one string past and a
		// denied request still reaches wp_die(). Everything else the page escapes stops
		// the run here, so a title copy change keeps working.
		$stop_at_the_markup = static function ( $safe_text, $text ) {
			if ( 'Sorry, you are not allowed to access this page.' !== $text ) {
				throw new \RuntimeException( 'markup' );
			}
			return $safe_text;
		};

		add_filter( 'wp_die_handler', array( $this, 'throwing_wp_die_handler' ) );
		add_filter( 'esc_html', $stop_at_the_markup, 10, 2 );

		ob_start();
		try {
			PayPal_Payment_Buttons::render_sdk_host();
		} catch ( \RuntimeException $e ) {
			$this->sdk_host_stopped_at = $e->getMessage();
		} finally {
			$markup = ob_get_clean();
			remove_filter( 'esc_html', $stop_at_the_markup, 10 );
			remove_filter( 'wp_die_handler', array( $this, 'throwing_wp_die_handler' ) );
		}

		return $markup;
	}

	public function test_sdk_host_turns_away_a_logged_out_visitor() {
		wp_set_current_user( 0 );

		$markup = $this->run_sdk_host();

		$this->assertSame(
			'wp_die',
			$this->sdk_host_stopped_at,
			'Stopped in the markup: run_sdk_host() lets only the refusal copy past esc_html, so it has to match.'
		);
		$this->assertSame( 403, $this->wp_die_args['response'] ?? null );
		$this->assertNotEmpty( $this->wp_die_args['message'] ?? '', 'A refusal has to say why.' );
		$this->assertSame( '', $markup, 'A refusal serves no markup.' );
	}

	public function test_sdk_host_serves_the_frame_to_an_editor() {
		wp_set_current_user(
			wp_insert_user(
				array(
					'user_login' => 'sdk-host-editor',
					'user_pass'  => 'password',
					'role'       => 'editor',
				)
			)
		);

		$markup = $this->run_sdk_host();

		$this->assertSame( 'markup', $this->sdk_host_stopped_at, 'An editor gets the frame.' );
		$this->assertStringContainsString( '<!DOCTYPE html>', $markup );
		$this->assertStringContainsString( '<meta charset=', $markup );
		// The page has to include the stylesheet, not just be able to emit one.
		$this->assertStringContainsString( 'display: flow-root;', $markup );
	}

	/**
	 * Test that sanitize_paypal_script_url() returns what the shared URL table pins for
	 * this side.
	 *
	 * The other half runs in tests/js/validation.test.js against sanitizePayPalUrl(). The
	 * two are meant to be mirrors, so a rebuild that lands on one side only fails here.
	 * The host list they share is pinned by test_paypal_host_allow_lists_are_in_sync()
	 * instead.
	 *
	 * @dataProvider provide_url_parity_cases
	 * @param string       $url      The URL a block attribute carries.
	 * @param string|false $expected What this side has to return.
	 */
	#[DataProvider( 'provide_url_parity_cases' )]
	public function test_sanitize_paypal_script_url_matches_the_shared_url_table( $url, $expected ) {
		$this->assertSame( $expected, PayPal_Payment_Buttons::sanitize_paypal_script_url( $url ) );
	}

	/**
	 * Test that the canvas checks the same PayPal hosts the published page does.
	 *
	 * The url-parity.json table covers the URLs, not the host list: a fifth host added on
	 * one side only would still pass every row in it. The two lists are compared outright
	 * instead, as Conditional_Logic_Parity_Test does in the forms package.
	 */
	public function test_paypal_host_allow_lists_are_in_sync() {
		$path = __DIR__ . '/../../src/paypal-payment-buttons/utils/validation.js';
		$this->assertFileExists( $path, 'validation.js moved; update this test to match.' );

		$source = (string) file_get_contents( $path );

		$matched = preg_match( '/export const ALLOWED_PAYPAL_DOMAINS = \[(.*?)\];/s', $source, $block );
		$this->assertSame( 1, $matched, 'Could not locate ALLOWED_PAYPAL_DOMAINS in validation.js.' );

		preg_match_all( "/^\s*'([\w.-]+)',/m", $block[1], $matches );
		$canvas = $matches[1];
		$this->assertNotEmpty( $canvas, 'No hosts parsed from validation.js.' );

		$published = PayPal_API_Client::ALLOWED_PAYPAL_DOMAINS;

		sort( $canvas );
		sort( $published );

		$this->assertSame( $published, $canvas, 'Host drift between validation.js and PayPal_API_Client.' );
	}

	/**
	 * Read one of the fixtures the JS suite also reads.
	 *
	 * A renamed or malformed fixture would otherwise leave a provider empty and the run
	 * green, so every table the caller is about to read is checked first.
	 *
	 * @param string   $name   The file name under tests/fixtures.
	 * @param string[] $tables The tables the caller reads.
	 * @throws \RuntimeException When the fixture is unreadable or a table is missing.
	 * @return array The decoded fixture.
	 */
	private static function load_parity_fixture( $name, array $tables ) {
		$path    = __DIR__ . '/../fixtures/' . $name;
		$fixture = json_decode( (string) file_get_contents( $path ), true );

		// Checked before the loop, not inside it: an empty $tables would otherwise skip
		// every check and hand the caller back whatever json_decode() made of the file.
		if ( ! is_array( $fixture ) ) {
			throw new \RuntimeException( 'Could not read ' . $path );
		}

		foreach ( $tables as $table ) {
			if ( empty( $fixture[ $table ] ) ) {
				throw new \RuntimeException( 'Could not read ' . $table . ' from ' . $path );
			}
		}

		return $fixture;
	}

	/**
	 * The shared URL fixture, read from the file the JS suite reads.
	 *
	 * @throws \RuntimeException When the fixture is unreadable or has duplicate names.
	 * @return array<string, array<int, mixed>>
	 */
	public static function provide_url_parity_cases() {
		$fixture = self::load_parity_fixture(
			'url-parity.json',
			array( 'accepted', 'rejected', 'strictEditor', 'parserSplit' )
		);

		$cases = array();

		foreach ( $fixture['accepted'] as $case ) {
			$cases[ 'accepts ' . $case['name'] ] = array( $case['url'], $case['sanitized'] );
		}

		foreach ( $fixture['rejected'] as $case ) {
			$cases[ 'refuses ' . $case['name'] ] = array( $case['url'], false );
		}

		// Where the two sides part company. Each case pins this side's answer as well as
		// the canvas's, so closing a gap fails just as loudly as opening one.
		foreach ( array( 'strictEditor', 'parserSplit' ) as $table ) {
			foreach ( $fixture[ $table ] as $case ) {
				$cases[ $table . ': ' . $case['name'] ] = array( $case['url'], $case['php'] );
			}
		}

		// A duplicate name would silently drop a case.
		$expected = count( $fixture['accepted'] ) + count( $fixture['rejected'] )
			+ count( $fixture['strictEditor'] ) + count( $fixture['parserSplit'] );

		if ( count( $cases ) !== $expected ) {
			throw new \RuntimeException( 'url-parity.json has duplicate case names' );
		}

		return $cases;
	}

	/**
	 * Test that render_block uses CSS selector with # prefix for stacked buttons.
	 *
	 * This test ensures that the render() call uses a proper CSS ID selector (with #)
	 * rather than just the container ID. The PayPal SDK expects a CSS selector.
	 *
	 * @see https://github.com/Automattic/jetpack/pull/46259
	 */
	public function test_render_block_uses_css_selector_with_hash_prefix() {
		$attributes = array(
			'buttonType'     => 'stacked',
			'scriptSrc'      => 'https://www.paypal.com/sdk/js?client-id=test',
			'hostedButtonId' => 'TESTBUTTONID123',
		);

		// Call render_block
		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		// Verify the container div is created
		$this->assertStringContainsString(
			'id="paypal-container-TESTBUTTONID123"',
			$result,
			'Container div should have the correct ID'
		);

		// Get the inline script that was added
		global $wp_scripts;
		$inline_script = $wp_scripts->get_data( 'paypal-payment-buttons-block-head', 'after' );

		$this->assertNotEmpty( $inline_script, 'Inline script should be registered' );

		// The inline script is an array, join it to search
		$script_content = implode( '', $inline_script );

		// Verify the render call uses CSS selector with # prefix
		$this->assertStringContainsString(
			'.render("#paypal-container-TESTBUTTONID123")',
			$script_content,
			'The render() call must use a CSS ID selector with # prefix'
		);

		// Verify it does NOT use the container ID without #
		$this->assertStringNotContainsString(
			'.render("paypal-container-TESTBUTTONID123")',
			$script_content,
			'The render() call must NOT use container ID without # prefix'
		);
	}

	/**
	 * Test that init_rest_api() hooks the REST routes.
	 *
	 * The Jetpack plugin calls this instead of init_api(); if it stops registering
	 * the routes, every request the block editor makes returns 404.
	 */
	public function test_init_rest_api_registers_the_routes() {
		remove_all_actions( 'rest_api_init' );

		PayPal_Payment_Buttons::init_rest_api();

		$this->assertNotFalse(
			has_action( 'rest_api_init', array( PayPal_Payment_Buttons::class, 'register_rest_routes' ) )
		);

		remove_all_actions( 'rest_api_init' );
	}

	/**
	 * The editor bundle imports isWpcomPlatformSite from @automattic/jetpack-script-data,
	 * which only exists in the real jetpack-script-data.js. Script_Data registers that file
	 * on wp_loaded; anything that claims the handle on init wins, and the editor is left with
	 * a module missing the export.
	 */
	public function test_init_api_leaves_the_script_data_handle_alone() {
		remove_all_actions( 'init' );
		remove_all_actions( 'rest_api_init' );
		wp_deregister_script( 'jetpack-script-data' );

		PayPal_Payment_Buttons::init_api();
		do_action( 'init' );

		$this->assertFalse( wp_script_is( 'jetpack-script-data', 'registered' ) );
		$this->assertNotFalse( has_action( 'rest_api_init', array( PayPal_Payment_Buttons::class, 'register_rest_routes' ) ) );

		remove_all_actions( 'init' );
		remove_all_actions( 'rest_api_init' );
	}

	/**
	 * Test that render_block includes product image when imageUrl is set.
	 */
	public function test_render_block_includes_product_image() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-IMG123',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-IMG123',
			'productName'  => 'Widget',
			'price'        => '10.00',
			'currencyCode' => 'USD',
			'imageUrl'     => 'https://example.com/widget.jpg',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__product-image', $result );
		$this->assertStringContainsString( 'https://example.com/widget.jpg', $result );
		$this->assertStringContainsString( 'alt="Widget"', $result );
	}

	/**
	 * A link deleted through this site would only send buyers to PayPal's "not found" page.
	 */
	public function test_render_block_renders_nothing_for_a_deleted_link() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-GONE1',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-GONE1',
			'productName'  => 'Widget',
			'price'        => '10.00',
			'currencyCode' => 'USD',
		);
		$this->set_up_block_render_context( $attributes );
		PayPal_API_Client::remember_deleted_resource( 'PLB-GONE1' );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'jetpack-paypal-button', $result );
		$this->assertStringNotContainsString( 'PLB-GONE1', $result );
		$this->assertStringContainsString( '<!-- PayPal payment link deleted -->', $result );

		delete_option( PayPal_API_Client::DELETED_RESOURCES_OPTION );
	}

	/**
	 * Test that render_block omits product image when imageUrl is not set.
	 */
	public function test_render_block_omits_product_image_when_not_set() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-NOIMG',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-NOIMG',
			'productName'  => 'Widget',
			'price'        => '10.00',
			'currencyCode' => 'USD',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'jetpack-paypal-button__product-image', $result );
	}

	/**
	 * Test that the checkout button uses the buttonText attribute, with no wordmark.
	 */
	public function test_render_block_labels_the_button_with_button_text() {
		$attributes = array(
			'isApiManaged'        => true,
			'resourceId'          => 'PLB-LABEL1',
			'paymentLink'         => 'https://www.paypal.com/ncp/payment/PLB-LABEL1',
			'productName'         => 'Widget',
			'price'               => '10.00',
			'currencyCode'        => 'USD',
			'buttonText'          => 'Checkout',
			'buttonShowPoweredBy' => true,
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__button-text">Checkout</span>',
			$result
		);
		// The wordmark belongs to the attribution line, not the button face.
		$this->assertSame( 1, preg_match( '#<a [^>]*jetpack-paypal-button__checkout-link.*?</a>#s', $result, $button ) );
		$this->assertStringNotContainsString( 'jetpack-paypal-button__logo', $button[0] );
		$this->assertStringContainsString( 'jetpack-paypal-button__logo', $result );
	}

	/**
	 * Render the BUTTON format with the given attributes.
	 *
	 * @param array $attributes Attributes on top of a valid payment.
	 * @return string The rendered HTML.
	 */
	private function render_button_format( array $attributes ) {
		$attributes = array_merge(
			array(
				'isApiManaged' => true,
				'resourceId'   => 'PLB-BUTTON',
				'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-BUTTON',
				'productName'  => 'Premium Widget',
				'format'       => 'BUTTON',
			),
			$attributes
		);

		$this->set_up_block_render_context( $attributes );

		return PayPal_Payment_Buttons::render_block( $attributes, '' );
	}

	/**
	 * Test that Width sizes the card and Border stays on the button.
	 */
	public function test_render_button_puts_width_on_the_card_and_border_on_the_button() {
		$result = $this->render_button_format(
			array(
				'blockWidth' => '75%',
				'style'      => array(
					'border'  => array( 'radius' => '6px' ),
					'spacing' => array( 'margin' => array( 'top' => '8px' ) ),
				),
			)
		);

		// The card takes Width and drops a margin left over from QR.
		$this->assertSame(
			array(
				'max-width' => '100%',
				'width'     => '75%',
			),
			$this->read_style( $result, 'class="jetpack-paypal-button"' )
		);
		$this->assertSame(
			array( 'border-radius' => '6px' ),
			$this->read_style( $result, 'class="jetpack-paypal-button__checkout-link wp-element-button"' )
		);
	}

	/**
	 * Test that the attribution line is hidden when buttonShowPoweredBy is false.
	 */
	public function test_render_button_hides_the_attribution_when_unchecked() {
		$result = $this->render_button_format( array( 'buttonShowPoweredBy' => false ) );

		$this->assertStringNotContainsString( 'jetpack-paypal-button__attribution', $result );
		// Positive control: the button itself still rendered.
		$this->assertStringContainsString( 'jetpack-paypal-button__checkout-link', $result );
	}

	/**
	 * Test that buttonShowPoweredBy draws "Powered by" and the PayPal wordmark.
	 */
	public function test_render_button_shows_the_attribution_when_asked() {
		$result = $this->render_button_format( array( 'buttonShowPoweredBy' => true ) );

		$this->assertMatchesRegularExpression(
			'#<p class="jetpack-paypal-button__attribution">Powered by <img class="jetpack-paypal-button__logo" src="[^"]+/paypal-payment-buttons/images/paypal-wordmark-color\.svg" alt="PayPal" width="42" height="15" /></p>#',
			$result
		);
	}

	/**
	 * Test that the bundled wordmark is PayPal's file, unmodified.
	 *
	 * The hash is of https://www.paypalobjects.com/paypal-ui/logos/svg/paypal-wordmark-color.svg.
	 */
	public function test_bundled_wordmark_is_paypals_file() {
		$this->assertSame(
			'f766ba6d9471acc787c0808b8c30f38494d12b287ccfb2ff610fd617cfa2a432',
			hash_file( 'sha256', dirname( __DIR__, 2 ) . '/src/paypal-payment-buttons/images/paypal-wordmark-color.svg' )
		);
	}

	/**
	 * Test that a block saved without buttonShowPoweredBy shows the attribution line.
	 *
	 * The editor leaves out attributes that match their block.json default.
	 */
	public function test_render_button_shows_the_attribution_by_default() {
		register_block_type_from_metadata(
			dirname( __DIR__, 2 ) . '/src/paypal-payment-buttons',
			array( 'render_callback' => array( PayPal_Payment_Buttons::class, 'render_block' ) )
		);

		$html = do_blocks( '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"PLB-DEFAULT","paymentLink":"https://www.paypal.com/ncp/payment/PLB-DEFAULT"} /-->' );

		unregister_block_type( 'jetpack/paypal-payment-buttons' );

		$this->assertStringContainsString( '<p class="jetpack-paypal-button__attribution">', $html );
		$this->assertStringContainsString( 'jetpack-paypal-button__logo', $html );
	}

	/**
	 * Test which style class each button style gets.
	 *
	 * The transparent background and the currentColor border come from
	 * style.scss, so the class is the whole of the contract here.
	 */
	public function test_render_button_marks_the_outline_style() {
		$outline = $this->render_button_format( array( 'buttonStyle' => 'outline' ) );
		$fill    = $this->render_button_format( array( 'buttonStyle' => 'fill' ) );

		$this->assertStringContainsString(
			'class="jetpack-paypal-button__checkout-link wp-element-button is-style-outline"',
			$outline
		);
		$this->assertStringNotContainsString( 'is-style-outline', $fill );
	}

	/**
	 * Test that an unknown button style is treated as Fill.
	 *
	 * The attribute is an enum, so this value can only come from hand-editing
	 * the block in code view.
	 */
	public function test_render_button_treats_an_unknown_style_as_fill() {
		$result = $this->render_button_format(
			array(
				'buttonStyle'           => 'ghost',
				'buttonBackgroundColor' => '#ffd140',
			)
		);

		$this->assertStringNotContainsString( 'is-style-outline', $result );
		// Read off the button: the same declaration on the card would pass.
		$this->assertMatchesRegularExpression(
			'/class="jetpack-paypal-button__checkout-link wp-element-button" style="[^"]*background-color:#ffd140/',
			$result
		);
	}

	/**
	 * Test that the attribution line stays off the other two formats.
	 *
	 * The attribute is shared, so a merchant who ticks the box on BUTTON and then
	 * switches format still has the value.
	 *
	 * @dataProvider provide_non_button_formats
	 * @param string $format The display format to render.
	 */
	#[DataProvider( 'provide_non_button_formats' )]
	public function test_render_keeps_the_attribution_off_other_formats( $format ) {
		$attributes = array(
			'isApiManaged'        => true,
			'resourceId'          => 'PLB-ATTRIB',
			'paymentLink'         => 'https://www.paypal.com/ncp/payment/PLB-ATTRIB',
			'productName'         => 'Premium Widget',
			'format'              => $format,
			'buttonShowPoweredBy' => true,
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'jetpack-paypal-button__attribution', $result );
		// Positive control: the format still drew something.
		$this->assertNotSame( '', trim( (string) $result ) );
	}

	/**
	 * The formats that never draw the attribution line.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function provide_non_button_formats() {
		return array(
			'QR'   => array( 'QR' ),
			'LINK' => array( 'LINK' ),
		);
	}

	/**
	 * Test that a block with no buttonText falls back to the default label.
	 */
	public function test_render_block_falls_back_to_default_text_with_no_button_text() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-LABEL2',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-LABEL2',
			'productName'  => 'Widget',
			'price'        => '10.00',
			'currencyCode' => 'USD',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__button-text">Buy now</span>',
			$result
		);
	}

	/**
	 * Test that a whitespace-only buttonText falls back to the default label.
	 */
	public function test_render_block_falls_back_to_default_text_with_whitespace_button_text() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-LABEL3',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-LABEL3',
			'productName'  => 'Widget',
			'price'        => '10.00',
			'currencyCode' => 'USD',
			'buttonText'   => '   ',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__button-text">Buy now</span>',
			$result
		);
	}

	/**
	 * Test that a price of 0 renders, since PayPal accepts one.
	 */
	public function test_render_block_shows_a_price_of_zero() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-ZERO2',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-ZERO2',
			'productName'     => 'Widget',
			'price'           => '0',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array(
								'label'       => 'Free',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '0',
								),
							),
						),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__variant-price">$0</span>',
			$result
		);
	}

	/**
	 * Test that a product price of 0 renders when no option is priced.
	 */
	public function test_render_block_shows_a_product_price_of_zero() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-ZERO3',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-ZERO3',
			'productName'  => 'Widget',
			'price'        => '0',
			'currencyCode' => 'USD',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__product-price">$0</span>',
			$result
		);
	}

	/**
	 * Test that a group named 0 and an option labeled 0 both render.
	 */
	public function test_render_block_keeps_a_variant_named_zero() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-ZERO1',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-ZERO1',
			'productName'     => 'Widget',
			'price'           => '10.00',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array( array( 'label' => '0' ) ),
					),
					array(
						'name'    => '0',
						'options' => array( array( 'label' => 'Red' ) ),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__variant-name">Size:</span>',
			$result
		);
		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__variant-name">0:</span>',
			$result
		);
		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__variant-option">0</span>',
			$result
		);
	}

	// --- QR code ---

	/**
	 * Test that render_block puts the same link on the standalone QR canvas.
	 */
	public function test_render_block_standalone_qr_canvas_carries_payment_link() {
		$attributes = array(
			'isApiManaged'  => true,
			'resourceId'    => 'PLB-QR456',
			'paymentLink'   => 'https://www.paypal.com/ncp/payment/PLB-QR456',
			'productName'   => 'Widget',
			'price'         => '10.00',
			'currencyCode'  => 'USD',
			'format'        => 'QR',
			'qrShowCaption' => true,
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'data-qr-url="https://www.paypal.com/ncp/payment/PLB-QR456?at_code=' . PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID . '"',
			$result,
			'The standalone QR canvas should carry the payment link with the attribution code'
		);

		$this->assertLessThan(
			strpos( $result, 'jetpack-paypal-button__qr-caption' ),
			strpos( $result, 'jetpack-paypal-button__qr-canvas' ),
			'The caption should read below the QR code, not above it'
		);
	}

	/**
	 * Test that a QR block that never touched the control draws a bare code.
	 */
	public function test_render_block_qr_caption_defaults_off() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-QRCAP',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-QRCAP',
			'productName'  => 'Premium Widget',
			'format'       => 'QR',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'jetpack-paypal-button__qr-caption', $result );
		// Positive control: the code itself still drew, and the product name does
		// not stand in for the caption.
		$this->assertStringContainsString( 'jetpack-paypal-button__qr-canvas', $result );
		$this->assertStringNotContainsString( 'Premium Widget', $result );

		// The branding line is the button's alone — the QR draws the code and its
		// caption and nothing else. Asserted so a change here has to be deliberate.
		$this->assertStringNotContainsString( 'jetpack-paypal-button__attribution', $result );

		// The payment link belongs to the Link format. QR shows the code, its caption and Download.
		$this->assertStringNotContainsString( 'jetpack-paypal-button__qr-link', $result );
		$this->assertStringNotContainsString( 'jetpack-paypal-button__qr-copy', $result );
		// Positive control: the Download button, with its label.
		$this->assertStringContainsString( 'jetpack-paypal-button__qr-download">Download QR Code</button>', $result );
	}

	/**
	 * Test that the caption is escaped. It is merchant free text rendered into the markup.
	 */
	public function test_render_block_escapes_the_qr_caption() {
		$attributes = array(
			'isApiManaged'  => true,
			'resourceId'    => 'PLB-QRESC',
			'paymentLink'   => 'https://www.paypal.com/ncp/payment/PLB-QRESC',
			'productName'   => 'Premium Widget',
			'format'        => 'QR',
			'qrShowCaption' => true,
			'qrCaption'     => '<script>alert(1)</script>',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		// Positive control: the caption rendered, so a render that bailed out whole
		// cannot pass this.
		$this->assertStringContainsString( 'jetpack-paypal-button__qr-caption', $result );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $result );
		$this->assertStringContainsString(
			'&lt;script&gt;alert(1)&lt;/script&gt;',
			$result,
			'The caption should be escaped in the markup'
		);
	}

	/**
	 * Test that Show text under QR code, when off, removes the caption.
	 */
	public function test_render_block_qr_caption_can_be_switched_off() {
		$attributes = array(
			'isApiManaged'  => true,
			'resourceId'    => 'PLB-QRNOCAP',
			'paymentLink'   => 'https://www.paypal.com/ncp/payment/PLB-QRNOCAP',
			'productName'   => 'Premium Widget',
			'format'        => 'QR',
			'qrShowCaption' => false,
			'qrCaption'     => 'Scan to pay',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'jetpack-paypal-button__qr-caption', $result );
		$this->assertStringNotContainsString( 'Scan to pay', $result );
		// The caption replaced the product name that used to print here.
		$this->assertStringNotContainsString( 'Premium Widget', $result );
		$this->assertStringContainsString( 'jetpack-paypal-button__qr-canvas', $result );
	}

	/**
	 * Test that Width, Border and caption settings go on the elements they belong on.
	 */
	public function test_render_block_qr_applies_width_border_and_caption_styles() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-QRSTYLE',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-QRSTYLE',
			'format'          => 'QR',
			'qrShowCaption'   => true,
			'qrCaption'       => 'Scan to pay',
			'blockWidth'      => '50%',
			'style'           => array(
				'spacing' => array(
					'margin' => array(
						'top'    => '12px',
						'bottom' => '12px',
					),
				),
				'border'  => array(
					'radius' => '8px',
					'width'  => '2px',
					'color'  => '#ff0000',
				),
			),
			'captionColor'    => '#0000ff',
			'captionFontSize' => '20px',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		// The card takes margin alone.
		$this->assertSame(
			array(
				'margin-bottom' => '12px',
				'margin-top'    => '12px',
			),
			$this->read_style( $result, 'class="jetpack-paypal-button jetpack-paypal-button--qr-format"' )
		);
		// Width and the stroke go on the frame, which wraps the code alone. Without
		// a border-style the browser draws nothing.
		$this->assertSame(
			array(
				'border-color'  => '#ff0000',
				'border-radius' => '8px',
				'border-style'  => 'solid',
				'border-width'  => '2px',
				'max-width'     => '100%',
				'width'         => '50%',
			),
			$this->read_style( $result, 'class="jetpack-paypal-button__qr-frame"' )
		);
		// The caption's own styles belong on the caption, not the block.
		$this->assertStringContainsString(
			'<p class="jetpack-paypal-button__qr-caption" style="color:#0000ff;font-size:20px;">',
			$result
		);
		// The frame closes before the caption, so the border wraps the code alone.
		$this->assertMatchesRegularExpression(
			'#</canvas>\s*</div>\s*<p class="jetpack-paypal-button__qr-caption"#',
			$result
		);
		// Sized up front, or the frame draws at the canvas default until the script
		// runs. The editor sets the same size from QR_OPTIONS.width.
		$this->assertStringContainsString(
			'jetpack-paypal-button__qr-canvas--standalone" width="200" height="200"',
			$result
		);
	}

	/**
	 * Test that a theme palette color reaches the style attribute.
	 */
	public function test_render_block_accepts_a_theme_palette_color() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-QRPALETTE',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-QRPALETTE',
			'format'       => 'QR',
			'style'        => array(
				'border' => array(
					'width' => '2px',
					'color' => 'var:preset|color|primary',
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		// The style engine expands the preset reference the editor stored.
		$this->assertStringContainsString( 'border-color:var(--wp--preset--color--primary)', $result );
	}

	/**
	 * Test that a style value cannot smuggle extra declarations into the markup.
	 *
	 * The style engine is not a sanitizer: wp_style_engine_get_styles() splits on
	 * `;` and keeps any declaration core's allowlist permits, so an unchecked
	 * value renders a full-viewport overlay on a payments block.
	 *
	 * @dataProvider provide_css_injection_payloads
	 * @param array $style The hostile style attribute.
	 */
	#[DataProvider( 'provide_css_injection_payloads' )]
	public function test_render_block_refuses_smuggled_declarations( $style ) {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-INJECT',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-INJECT',
			'format'       => 'QR',
			'style'        => $style,
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		foreach ( array( 'position:fixed', 'background-image', 'z-index', 'evil.example', '100vw' ) as $smuggled ) {
			$this->assertStringNotContainsString( $smuggled, $result, "Smuggled `$smuggled` reached the markup" );
		}

		// Positive control: the block still rendered, it was not simply dropped.
		$this->assertStringContainsString( 'jetpack-paypal-button__qr-canvas', $result );
	}

	/**
	 * Hostile style attributes, one per value the Border Settings panel writes.
	 *
	 * @return array<string, array<int, array>>
	 */
	public static function provide_css_injection_payloads() {
		$overlay = '0;position:fixed;top:0;left:0;width:100vw;height:100vh;z-index:2147483647;background-image:url(https://evil.example/overlay.png)';

		return array(
			'margin side'        => array( array( 'spacing' => array( 'margin' => array( 'top' => $overlay ) ) ) ),
			'margin string'      => array( array( 'spacing' => array( 'margin' => $overlay ) ) ),
			'border radius'      => array( array( 'border' => array( 'radius' => $overlay ) ) ),
			'border radius side' => array( array( 'border' => array( 'radius' => array( 'topLeft' => $overlay ) ) ) ),
			'border width'       => array(
				array(
					'border' => array(
						'color' => '#ffffff',
						'width' => $overlay,
					),
				),
			),
			'border style'       => array(
				array(
					'border' => array(
						'color' => '#ffffff',
						'width' => '1px',
						'style' => 'solid;' . $overlay,
					),
				),
			),
			'border longhand'    => array( array( 'border' => array( 'top' => array( 'color' => 'red;' . $overlay ) ) ) ),
		);
	}

	/**
	 * Test that a theme palette color the picker hands back raw still renders.
	 *
	 * ColorGradientControl returns the palette entry's own value, which a theme is
	 * free to define as rgba() or hsl(). Dropping those made the canvas show a
	 * color the published page did not.
	 *
	 * @dataProvider provide_palette_colors
	 * @param string $color The color the picker hands back.
	 */
	#[DataProvider( 'provide_palette_colors' )]
	public function test_render_block_accepts_a_raw_palette_color( $color ) {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-RAWCOL',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-RAWCOL',
			'format'       => 'QR',
			'style'        => array(
				'border' => array(
					'width' => '2px',
					'color' => $color,
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'border-color:' . $color, $result );
	}

	/**
	 * Colors a theme palette can legitimately hand back.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function provide_palette_colors() {
		return array(
			'hex'  => array( '#ff0000' ),
			'rgb'  => array( 'rgb(255,0,0)' ),
			'rgba' => array( 'rgba(255, 0, 0, 0.5)' ),
			'hsl'  => array( 'hsl(0, 100%, 50%)' ),
		);
	}

	/**
	 * Test that the font sizes FontSizePicker can hand back all render.
	 *
	 * The picker returns the size with its unit once the theme defines font-size
	 * presets as strings, which block themes do — a plain length, a preset
	 * variable, or a fluid clamp().
	 *
	 * @dataProvider provide_font_sizes
	 * @param string $size     The size the picker hands back.
	 * @param bool   $accepted Whether it should reach the markup.
	 */
	#[DataProvider( 'provide_font_sizes' )]
	public function test_render_block_caption_font_sizes( $size, $accepted ) {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-FONTSIZE',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-FONTSIZE',
			'format'          => 'QR',
			'qrShowCaption'   => true,
			'captionFontSize' => $size,
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		if ( $accepted ) {
			$this->assertStringContainsString( 'font-size:' . $size, $result );
		} else {
			$this->assertStringNotContainsString( 'font-size', $result );
		}
	}

	/**
	 * Font sizes the picker can produce, and one that it cannot.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function provide_font_sizes() {
		return array(
			'px'       => array( '20px', true ),
			'rem'      => array( '1.5rem', true ),
			'preset'   => array( 'var(--wp--preset--font-size--small)', true ),
			'fluid'    => array( 'clamp(0.875rem, 0.875rem + 1vw, 1rem)', true ),
			'injected' => array( '20px;background-image:url(https://evil.example/x.png)', false ),
		);
	}

	/**
	 * Test that the published page emits what the canvas emits.
	 *
	 * The other half of this table runs in tests/js/block-styles.test.js against
	 * getMarginStyle(), getWidthAndBorderStyle(), getWidthStyle(), getButtonStyle()
	 * and getTextStyle(). A value one side drops and the other keeps is a
	 * divergence between the canvas and the published page, so it fails here.
	 *
	 * @dataProvider provide_style_parity_cases
	 * @param array  $attributes   The block attributes.
	 * @param array  $declarations The CSS each side has to produce.
	 * @param string $selector     The element the declarations belong on.
	 * @param string $format       The display format to render.
	 */
	#[DataProvider( 'provide_style_parity_cases' )]
	public function test_render_block_matches_the_canvas( $attributes, $declarations, $selector, $format ) {
		$attributes = array_merge(
			array(
				'isApiManaged'  => true,
				'resourceId'    => 'PLB-PARITY',
				'paymentLink'   => 'https://www.paypal.com/ncp/payment/PLB-PARITY',
				'format'        => $format,
				// The text cases are about the style, not the toggle, and the QR
				// caption is off until a merchant asks for it.
				'qrShowCaption' => true,
			),
			$attributes
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		if ( empty( $declarations ) ) {
			$this->assertStringNotContainsString( $selector . ' style=', $result );
			// Positive control: the element itself still rendered, so the case covers
			// a dropped style rather than a dropped element.
			$this->assertStringContainsString( $selector, $result );
			return;
		}

		// Read the style off the element itself. Anchoring on the element matters:
		// a declaration landing on the wrong one is how the last divergence
		// shipped green. Order is not part of the contract, so compare as a set.
		$actual = $this->read_style( $result, $selector );

		ksort( $declarations );
		$this->assertSame( $declarations, $actual );
	}

	/**
	 * Test that the product card matches the editor preview.
	 *
	 * The same cases run against the preview in paypal-button-preview.test.jsx.
	 *
	 * @dataProvider provide_product_card_parity_cases
	 * @param array       $attributes The block attributes.
	 * @param string|null $card       The card's markup, or null for no card.
	 */
	#[DataProvider( 'provide_product_card_parity_cases' )]
	public function test_render_block_product_card_matches_the_editor_preview( $attributes, $card ) {
		$attributes = array_merge(
			array(
				'isApiManaged' => true,
				'resourceId'   => 'PLB-CARD',
				'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-CARD',
				'format'       => 'BUTTON',
			),
			$attributes
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		// Positive control: the block itself rendered.
		$this->assertStringContainsString( 'jetpack-paypal-button__checkout-link', $result );

		if ( null === $card ) {
			$this->assertStringNotContainsString( 'class="jetpack-paypal-button__product"', $result );
			return;
		}

		// Each case lists the full card markup, so a match covers the whole card.
		$this->assertStringContainsString( $card, $result );
		$this->assertSame( 1, substr_count( $result, 'class="jetpack-paypal-button__product"' ) );
	}

	/**
	 * Product card cases shared with the JS preview test.
	 *
	 * @throws \RuntimeException When the file is unreadable or repeats a case name.
	 * @return array<string, array<int, mixed>>
	 */
	public static function provide_product_card_parity_cases() {
		$path    = __DIR__ . '/../fixtures/product-card-parity.json';
		$fixture = json_decode( (string) file_get_contents( $path ), true );

		if ( ! is_array( $fixture ) || empty( $fixture['cases'] ) ) {
			throw new \RuntimeException( 'Could not read cases from ' . $path );
		}

		$cases = array();
		foreach ( $fixture['cases'] as $case ) {
			$cases[ $case['name'] ] = array( $case['attributes'], $case['card'] );
		}

		// A repeated name would overwrite an earlier case.
		if ( count( $cases ) !== count( $fixture['cases'] ) ) {
			throw new \RuntimeException( 'product-card-parity.json has duplicate case names' );
		}

		return $cases;
	}

	/**
	 * Read one element's inline style out of rendered markup, as a sorted map.
	 *
	 * Order is not part of the contract, so callers compare sets rather than the
	 * declaration string.
	 *
	 * @param string $html     The rendered block.
	 * @param string $selector The element's class attribute, verbatim.
	 * @return array The declarations, keyed by property and sorted by it.
	 */
	private function read_style( $html, $selector ) {
		$this->assertSame(
			1,
			preg_match( '/' . preg_quote( $selector, '/' ) . ' style="([^"]*)"/', $html, $matches ),
			'No style attribute on ' . $selector
		);

		$style = array();
		foreach ( array_filter( explode( ';', $matches[1] ) ) as $declaration ) {
			list( $property, $value ) = explode( ':', $declaration, 2 );
			$style[ $property ]       = $value;
		}

		ksort( $style );

		return $style;
	}

	/**
	 * Render the LINK format with the given attributes.
	 *
	 * @param array $attributes Attributes on top of a valid payment.
	 * @return string The rendered HTML.
	 */
	private function render_link_format( array $attributes ) {
		$attributes = array_merge(
			array(
				'isApiManaged' => true,
				'resourceId'   => 'PLB-LINK',
				'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-LINK',
				'productName'  => 'Premium Widget',
				'format'       => 'LINK',
			),
			$attributes
		);

		$this->set_up_block_render_context( $attributes );

		return PayPal_Payment_Buttons::render_block( $attributes, '' );
	}

	/**
	 * Test that the LINK format labels the anchor with the link text.
	 */
	public function test_render_link_uses_the_link_text() {
		$result = $this->render_link_format( array( 'linkText' => 'Get yours' ) );

		$this->assertStringContainsString( '>Get yours<', $result );
	}

	/**
	 * Test that a blank link text falls back to the shared default.
	 *
	 * The product name was the label before the control existed, so this is also
	 * the check that it no longer leaks into the anchor.
	 */
	public function test_render_link_falls_back_to_the_default_label() {
		$result = $this->render_link_format( array( 'linkText' => '  ' ) );

		$this->assertStringContainsString( '>Buy now<', $result );
		$this->assertStringNotContainsString( 'Premium Widget', $result );
	}

	/**
	 * Test that the link text is escaped.
	 *
	 * It is merchant free text landing straight in the anchor.
	 */
	public function test_render_link_escapes_the_link_text() {
		$result = $this->render_link_format( array( 'linkText' => '<script>alert(1)</script>' ) );

		$this->assertStringNotContainsString( '<script>alert(1)</script>', $result );
		$this->assertStringContainsString( '&lt;script&gt;', $result );
	}

	/**
	 * Test that the LINK format draws no product card.
	 */
	public function test_render_link_draws_nothing_but_the_anchor() {
		$result = $this->render_link_format( array() );

		$this->assertStringContainsString( 'jetpack-paypal-button__paypal-link', $result );
		$this->assertStringNotContainsString( 'jetpack-paypal-button__checkout-link', $result );
		$this->assertStringNotContainsString( 'jetpack-paypal-button__attribution', $result );
	}

	/**
	 * The shared style fixture, read from the file the JS suite reads.
	 *
	 * @throws \RuntimeException When the fixture is unreadable or has duplicate names.
	 * @return array<string, array<int, mixed>>
	 */
	public static function provide_style_parity_cases() {
		$fixture = self::load_parity_fixture(
			'style-parity.json',
			array( 'cases', 'textCases', 'rejectedCases', 'rejectedTextCases', 'buttonCases' )
		);

		$cases = array();

		// The QR splits across two elements: the card takes margin, the frame
		// inside it takes Width and the stroke. The button card takes Width alone.
		// The JS half reads the same field.
		$targets = array(
			'card'       => array( 'class="jetpack-paypal-button jetpack-paypal-button--qr-format"', 'QR' ),
			'frame'      => array( 'class="jetpack-paypal-button__qr-frame"', 'QR' ),
			'buttonCard' => array( 'class="jetpack-paypal-button"', 'BUTTON' ),
		);

		foreach ( $fixture['cases'] as $case ) {
			// A typo'd target would give an empty selector, and the regex would match
			// the first style attribute instead.
			if ( ! isset( $targets[ $case['target'] ?? '' ] ) ) {
				throw new \RuntimeException( 'Unknown target on style-parity case: ' . $case['name'] );
			}

			list( $selector, $format ) = $targets[ $case['target'] ];

			$cases[ $case['name'] ] = array(
				$case['attributes'],
				$case['declarations'],
				$selector,
				$format,
			);
		}

		// One helper styles the QR caption and the payment link, so every text case
		// runs against both. A branch that never calls it would otherwise pass on
		// the strength of the other one.
		foreach ( $fixture['textCases'] as $case ) {
			foreach ( self::TEXT_FORMATS as $label => $format ) {
				$cases[ $label . ': ' . $case['name'] ] = array(
					self::text_attributes( $format, $case ),
					$case['declarations'],
					$format['selector'],
					$format['format'],
				);
			}
		}

		// The canvas refuses these too, so no element on either side may emit a
		// declaration. Run against the button as well: the border is emitted a
		// second time there, onto a different element.
		foreach ( $fixture['rejectedCases'] as $case ) {
			foreach ( $targets as $target => list( $selector, $format ) ) {
				$cases[ 'refuses ' . $case['name'] . ' on the ' . $target ] = array(
					$case['attributes'],
					array(),
					$selector,
					$format,
				);
			}

			$cases[ 'refuses ' . $case['name'] . ' on the button' ] = array(
				$case['attributes'],
				array(),
				'class="jetpack-paypal-button__checkout-link wp-element-button"',
				'BUTTON',
			);
		}

		foreach ( $fixture['rejectedTextCases'] as $case ) {
			foreach ( self::TEXT_FORMATS as $label => $format ) {
				$cases[ 'refuses ' . $case['name'] . ' as ' . $label ] = array(
					self::text_attributes( $format, $case ),
					array(),
					$format['selector'],
					$format['format'],
				);
			}
		}

		// The button's own — a background, and Outline dropping it. Outline puts
		// a second class on the anchor, so the element to read the style off
		// follows the case rather than being fixed.
		foreach ( $fixture['buttonCases'] as $case ) {
			$classes = 'outline' === ( $case['attributes']['buttonStyle'] ?? 'fill' )
				? 'jetpack-paypal-button__checkout-link wp-element-button is-style-outline'
				: 'jetpack-paypal-button__checkout-link wp-element-button';

			$cases[ 'button: ' . $case['name'] ] = array(
				$case['attributes'],
				$case['declarations'],
				'class="' . $classes . '"',
				'BUTTON',
			);
		}

		// A duplicate name would silently drop a case.
		$expected = count( $fixture['cases'] )
			+ count( $fixture['rejectedCases'] ) * ( count( $targets ) + 1 )
			+ count( $fixture['buttonCases'] )
			+ ( count( $fixture['textCases'] ) + count( $fixture['rejectedTextCases'] ) ) * count( self::TEXT_FORMATS );

		if ( count( $cases ) !== $expected ) {
			throw new \RuntimeException( 'style-parity.json has duplicate case names' );
		}

		return $cases;
	}

	/**
	 * Turn a fixture text case into the attributes one format writes.
	 *
	 * @param array $format The entry from TEXT_FORMATS.
	 * @param array $case   The fixture case, with an optional color and fontSize.
	 * @return array The block attributes.
	 */
	private static function text_attributes( $format, $case ) {
		$attributes = array();

		if ( isset( $case['color'] ) ) {
			$attributes[ $format['color'] ] = $case['color'];
		}
		if ( isset( $case['fontSize'] ) ) {
			$attributes[ $format['fontSize'] ] = $case['fontSize'];
		}

		return $attributes;
	}

	/**
	 * Test that a margin set on one axis leaves the other axis alone.
	 */
	public function test_render_block_margin_on_one_axis() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-MARGIN1',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-MARGIN1',
			'format'       => 'QR',
			'style'        => array(
				'spacing' => array(
					'margin' => array(
						'left'  => '8px',
						'right' => '8px',
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		// Only the sides that were set — top and bottom fall through to the
		// stylesheet, and the canvas must do the same.
		$this->assertStringContainsString(
			'jetpack-paypal-button--qr-format" style="margin-left:8px;margin-right:8px;"',
			$result
		);
	}

	/**
	 * Test that a hostile width cannot smuggle declarations either.
	 *
	 * @dataProvider provide_width_formats
	 * @param string $format  The display format to render.
	 * @param string $control A class the format renders.
	 */
	#[DataProvider( 'provide_width_formats' )]
	public function test_render_block_refuses_a_hostile_width( $format, $control ) {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-WIDTH',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-WIDTH',
			'format'       => $format,
			'blockWidth'   => '50%;background-image:url(https://evil.example/x.png)',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'evil.example', $result );
		$this->assertStringNotContainsString( 'max-width', $result );
		$this->assertStringContainsString( $control, $result );
	}

	/**
	 * The formats that take Width, each with a class it renders.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function provide_width_formats() {
		return array(
			'QR'     => array( 'QR', 'jetpack-paypal-button__qr-canvas' ),
			'BUTTON' => array( 'BUTTON', 'jetpack-paypal-button__checkout-link' ),
		);
	}

	/**
	 * Test that a whitespace-only caption falls back to the default.
	 */
	public function test_render_block_qr_caption_whitespace_falls_back() {
		$attributes = array(
			'isApiManaged'  => true,
			'resourceId'    => 'PLB-QRWS',
			'paymentLink'   => 'https://www.paypal.com/ncp/payment/PLB-QRWS',
			'format'        => 'QR',
			'qrShowCaption' => true,
			'qrCaption'     => '   ',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<p class="jetpack-paypal-button__qr-caption">Buy now</p>',
			$result
		);
	}

	/**
	 * Test that a color the picker cannot produce never reaches the style attribute.
	 */
	public function test_render_block_rejects_an_unparseable_color() {
		$attributes = array(
			'isApiManaged'  => true,
			'resourceId'    => 'PLB-QRBADCOL',
			'paymentLink'   => 'https://www.paypal.com/ncp/payment/PLB-QRBADCOL',
			'format'        => 'QR',
			'style'         => array(
				'border' => array(
					'width' => '2px',
					'color' => 'red; background:url(evil)',
				),
			),
			'captionColor'  => 'javascript:alert(1)',
			'qrShowCaption' => true,
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'evil', $result );
		$this->assertStringNotContainsString( 'javascript:', $result );
		$this->assertStringNotContainsString( 'background:url', $result );
	}

	/**
	 * Test that the BUTTON format draws no QR code — EMBED AS picks one output.
	 */
	public function test_render_block_button_format_draws_no_qr_code() {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => 'PLB-QR789',
			'paymentLink'  => 'https://www.paypal.com/ncp/payment/PLB-QR789',
			'productName'  => 'Widget',
			'price'        => '10.00',
			'currencyCode' => 'USD',
			'format'       => 'BUTTON',
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'jetpack-paypal-button__qr-canvas', $result );
		$this->assertStringNotContainsString( 'jetpack-paypal-button__qr-toggle', $result );
	}

	// --- Partner attribution ---

	/**
	 * Test that add_partner_attribution appends the BN code.
	 */
	public function test_add_partner_attribution_appends_the_bn_code() {
		$result = PayPal_Payment_Buttons::add_partner_attribution( 'https://www.paypal.com/ncp/payment/ABC123' );

		$this->assertStringContainsString(
			'at_code=' . PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID,
			$result
		);
	}

	/**
	 * Test that add_partner_attribution replaces an existing BN code rather than duplicating it.
	 */
	public function test_add_partner_attribution_replaces_an_existing_code() {
		$result = PayPal_Payment_Buttons::add_partner_attribution(
			'https://www.paypal.com/ncp/payment/ABC123?at_code=Stale&foo=bar'
		);

		$this->assertStringNotContainsString( 'Stale', $result );
		$this->assertStringContainsString( 'foo=bar', $result );
		$this->assertSame( 1, substr_count( $result, 'at_code=' ) );
	}

	/**
	 * Test that add_partner_attribution leaves a non-PayPal URL alone.
	 */
	public function test_add_partner_attribution_ignores_non_paypal_urls() {
		$this->assertSame(
			'https://evil.example.com/pay',
			PayPal_Payment_Buttons::add_partner_attribution( 'https://evil.example.com/pay' )
		);
	}

	public function test_get_partner_attribution_id_defaults_to_the_production_code() {
		$this->assertSame(
			PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID,
			PayPal_Payment_Buttons::get_partner_attribution_id()
		);
	}

	public function test_sandbox_partner_attribution_filter_is_ignored_in_production() {
		add_filter( PayPal_Payment_Buttons::SANDBOX_PARTNER_ATTRIBUTION_FILTER, fn() => 'Sandbox_BN' );

		$this->assertSame(
			PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID,
			PayPal_Payment_Buttons::get_partner_attribution_id()
		);
	}

	public function test_sandbox_partner_attribution_filter_overrides_the_code_in_sandbox() {
		PayPal_OAuth::set_environment( 'sandbox' );
		add_filter( PayPal_Payment_Buttons::SANDBOX_PARTNER_ATTRIBUTION_FILTER, fn() => 'Sandbox_BN' );

		$this->assertSame( 'Sandbox_BN', PayPal_Payment_Buttons::get_partner_attribution_id() );
		$this->assertStringContainsString(
			'at_code=Sandbox_BN',
			PayPal_Payment_Buttons::add_partner_attribution( 'https://www.paypal.com/ncp/payment/ABC123' )
		);

		$tag = PayPal_Payment_Buttons::tag_paypal_sdk_script(
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- A fixture of PayPal's snippet, not an enqueue.
			'<script src="https://www.sandbox.paypal.com/sdk/js"></script>',
			PayPal_Payment_Buttons::SDK_SCRIPT_HANDLE
		);
		$this->assertStringContainsString( 'data-paypal-partner-attribution-id="Sandbox_BN"', $tag );
	}

	/**
	 * @dataProvider provide_unusable_sandbox_partner_attribution_values
	 *
	 * @param mixed $value What the filter returns.
	 */
	#[DataProvider( 'provide_unusable_sandbox_partner_attribution_values' )]
	public function test_sandbox_partner_attribution_filter_falls_back_on_unusable_values( $value ) {
		PayPal_OAuth::set_environment( 'sandbox' );
		add_filter( PayPal_Payment_Buttons::SANDBOX_PARTNER_ATTRIBUTION_FILTER, fn() => $value );

		$this->assertSame(
			PayPal_Payment_Buttons::PAYPAL_PARTNER_ATTRIBUTION_ID,
			PayPal_Payment_Buttons::get_partner_attribution_id()
		);
	}

	public static function provide_unusable_sandbox_partner_attribution_values() {
		return array(
			'empty string'      => array( '' ),
			'null'              => array( null ),
			'array'             => array( array( 'Sandbox_BN' ) ),
			'only unsafe chars' => array( '"><>& ' ),
		);
	}

	public function test_sandbox_partner_attribution_filter_strips_unsafe_characters() {
		PayPal_OAuth::set_environment( 'sandbox' );
		add_filter( PayPal_Payment_Buttons::SANDBOX_PARTNER_ATTRIBUTION_FILTER, fn() => 'Sand"box <BN>&' );

		$this->assertSame( 'SandboxBN', PayPal_Payment_Buttons::get_partner_attribution_id() );
	}

	// --- Per-option pricing display ---

	/**
	 * Test that the cheapest option price is shown when there is no product price.
	 */
	public function test_render_block_shows_from_price_for_priced_variants() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-VAR1',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-VAR1',
			'productName'     => 'Widget',
			'price'           => '',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array(
								'label'       => 'Large',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '20.00',
								),
							),
							array(
								'label'       => 'Small',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '10.00',
								),
							),
						),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'From $10.00', $result );
	}

	/**
	 * Test that no price is shown when neither the product nor its options are priced.
	 */
	public function test_render_block_omits_price_when_nothing_is_priced() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-VAR2',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-VAR2',
			'productName'     => 'Widget',
			'price'           => '',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array( array( 'label' => 'Small' ) ),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringNotContainsString( 'jetpack-paypal-button__product-price', $result );
	}

	/**
	 * Test that render_block shows the option price instead of a stale product price.
	 */
	public function test_render_block_ignores_stale_price_when_options_are_priced() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-VAR3',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-VAR3',
			'productName'     => 'Widget',
			'price'           => '9.99',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array(
								'label'       => 'Small',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '12.50',
								),
							),
						),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__product-price">From $12.50</span>', $result );
	}

	/**
	 * Test that render_block keeps an option's price badge when it matches the stale product price.
	 */
	public function test_render_block_keeps_option_badge_matching_stale_price() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-VAR4',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-VAR4',
			'productName'     => 'Widget',
			'price'           => '12.50',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array(
								'label'       => 'Small',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '12.50',
								),
							),
							array(
								'label'       => 'Large',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '20.00',
								),
							),
						),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__variant-price">$12.50</span>', $result );
		$this->assertStringContainsString( 'jetpack-paypal-button__variant-price">$20.00</span>', $result );
	}

	/**
	 * Test that the product price is still shown when no option is priced.
	 *
	 * Options can exist without prices, so the product price stays until one of
	 * them is priced.
	 */
	public function test_render_block_keeps_product_price_when_no_option_is_priced() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-VAR5',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-VAR5',
			'productName'     => 'Widget',
			'price'           => '9.99',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array( 'label' => 'Small' ),
							array( 'label' => 'Large' ),
						),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__product-price">$9.99</span>', $result );
	}

	/**
	 * Test that a price left on a non-primary option never becomes the headline.
	 *
	 * PayPal only prices the primary group, so the $5.00 here is not a price a
	 * buyer can pay.
	 */
	public function test_render_block_ignores_prices_on_non_primary_options() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-VAR7',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-VAR7',
			'productName'     => 'Widget',
			'price'           => '',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array(
								'label'       => 'Small',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '12.50',
								),
							),
						),
					),
					array(
						'name'    => 'Color',
						'primary' => false,
						'options' => array(
							array(
								'label'       => 'Red',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '5.00',
								),
							),
						),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__product-price">From $12.50</span>', $result );
		$this->assertStringNotContainsString( 'From $5.00', $result );
	}

	/**
	 * Test that render_block keeps the product price when the options are off.
	 *
	 * Whether the options have prices is a separate question from whether they
	 * are switched on, so the renderer asks both. PayPal still uses the product
	 * price here.
	 */
	public function test_render_block_keeps_product_price_when_variants_are_disabled() {
		$attributes = array(
			'isApiManaged'    => true,
			'resourceId'      => 'PLB-VAR6',
			'paymentLink'     => 'https://www.paypal.com/ncp/payment/PLB-VAR6',
			'productName'     => 'Widget',
			'price'           => '9.99',
			'currencyCode'    => 'USD',
			'variantsEnabled' => false,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array(
								'label'       => 'Small',
								'unit_amount' => array(
									'currency_code' => 'USD',
									'value'         => '12.50',
								),
							),
						),
					),
				),
			),
		);

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__product-price">$9.99</span>', $result );
	}

	/**
	 * Test that a link priced per option shows "From" the cheapest option above the option prices.
	 */
	public function test_render_block_lists_option_prices_under_a_from_headline() {
		$attributes = PayPal_Attribute_Mapper::api_response_to_attributes( self::get_per_option_resource() );

		$this->set_up_block_render_context( $attributes );

		$result = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString( 'jetpack-paypal-button__product-price">From $24.50</span>', $result );
		$this->assertStringContainsString( 'jetpack-paypal-button__variant-price">$24.50</span>', $result );
		$this->assertStringContainsString( 'jetpack-paypal-button__variant-price">$29.50</span>', $result );
		$this->assertStringContainsString( 'jetpack-paypal-button__variant-price">$34.50</span>', $result );
		$this->assertSame( 3, substr_count( $result, 'jetpack-paypal-button__variant-price' ) );
	}

	// --- Discount ---

	/**
	 * Small and large options, priced 20.00 and 30.00, with no product price.
	 *
	 * @param array $extra Attributes to add or override.
	 * @return array
	 */
	private static function sized_attributes( array $extra = array() ) {
		return array_merge(
			array(
				'price'           => '',
				'currencyCode'    => 'USD',
				'variantsEnabled' => true,
				'variants'        => array(
					'dimensions' => array(
						array(
							'name'    => 'size',
							'primary' => true,
							'options' => array(
								array(
									'label'       => 'small',
									'unit_amount' => array( 'value' => '20.00' ),
								),
								array(
									'label'       => 'large',
									'unit_amount' => array( 'value' => '30.00' ),
								),
							),
						),
					),
				),
			),
			$extra
		);
	}

	/**
	 * Test that each option price shows struck through, with its discounted price after it.
	 *
	 * The parity cases cover the headline price. This covers the option prices.
	 */
	public function test_render_block_discounts_each_option_price() {
		$result = $this->render_button_format(
			self::sized_attributes(
				array(
					'discountEnabled' => true,
					'discountType'    => 'PERCENTAGE',
					'discountValue'   => '10',
				)
			)
		);

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__variant-option">small <span class="jetpack-paypal-button__variant-price"><s class="jetpack-paypal-button__original-price">$20.00</s> $18.00</span></span>',
			$result
		);
		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__variant-option">large <span class="jetpack-paypal-button__variant-price"><s class="jetpack-paypal-button__original-price">$30.00</s> $27.00</span></span>',
			$result
		);
	}

	/**
	 * Test that a STACKED block falling back to the card shows the discount.
	 */
	public function test_render_block_stacked_fallback_shows_the_discount() {
		$attributes = $this->stacked_attributes(
			array(
				'scriptSrc'       => '',
				'price'           => '1.00',
				'discountEnabled' => true,
				'discountType'    => 'PERCENTAGE',
				'discountValue'   => '10',
			)
		);
		$this->set_up_block_render_context( $attributes );

		$html = PayPal_Payment_Buttons::render_block( $attributes, '' );

		$this->assertStringContainsString(
			'<span class="jetpack-paypal-button__product-price"><s class="jetpack-paypal-button__original-price">$1.00</s> $0.90</span><span class="jetpack-paypal-button__discount">10% discount</span></div>',
			$html
		);
	}

	/**
	 * Test that a discount turned off, with a value saved, leaves the block as it renders with none.
	 */
	public function test_render_block_shows_the_plain_card_for_a_discount_turned_off() {
		$attributes    = self::sized_attributes(
			array(
				'discountEnabled' => false,
				'discountType'    => 'PERCENTAGE',
				'discountValue'   => '10',
			)
		);
		$with_discount = $this->render_button_format( $attributes );

		unset( $attributes['discountEnabled'], $attributes['discountType'], $attributes['discountValue'] );

		// Positive control: there is a price for a discount to change.
		$this->assertStringContainsString( 'jetpack-paypal-button__product-price">', $with_discount );
		$this->assertSame( $this->render_button_format( $attributes ), $with_discount );
	}

	/**
	 * Test that the struck price, the discounted price, the tag and a translated From are escaped.
	 */
	public function test_render_block_escapes_the_discounted_card() {
		$translate = static function ( $translation, $text ) {
			return 'From %s' === $text ? '<b>From</b> %s' : $translation;
		};
		add_filter( 'gettext', $translate, 10, 2 );

		try {
			$result = $this->render_button_format(
				self::sized_attributes(
					array(
						'currencyCode'    => '<b>',
						'discountEnabled' => true,
						'discountType'    => 'FLAT',
						'discountValue'   => '2.00',
					)
				)
			);

			$this->assertStringNotContainsString( '<b>', $result );
			$this->assertStringContainsString( '&lt;b&gt;From&lt;/b&gt; <s class="jetpack-paypal-button__original-price">&lt;b&gt;20.00</s> &lt;b&gt;18.00</span>', $result );
			$this->assertStringContainsString( '<s class="jetpack-paypal-button__original-price">&lt;b&gt;30.00</s> &lt;b&gt;28.00</span>', $result );
			$this->assertStringContainsString( 'jetpack-paypal-button__discount">&lt;b&gt;2.00 discount</span>', $result );
		} finally {
			remove_filter( 'gettext', $translate, 10 );
		}
	}

	/**
	 * Test that a plain option price is escaped.
	 */
	public function test_render_block_escapes_a_plain_option_price() {
		$result = $this->render_button_format( self::sized_attributes( array( 'currencyCode' => '<b>' ) ) );

		$this->assertStringNotContainsString( '<b>', $result );
		$this->assertStringContainsString( 'jetpack-paypal-button__variant-price">&lt;b&gt;20.00</span>', $result );
	}

	/**
	 * Test that discounted prices show in dollars with no currency saved.
	 */
	public function test_render_block_shows_discounted_prices_in_dollars_with_no_currency_saved() {
		$attributes = self::sized_attributes(
			array(
				'discountEnabled' => true,
				'discountType'    => 'FLAT',
				'discountValue'   => '2.00',
			)
		);
		unset( $attributes['currencyCode'] );

		$this->assertStringContainsString(
			'large <span class="jetpack-paypal-button__variant-price"><s class="jetpack-paypal-button__original-price">$30.00</s> $28.00</span>',
			$this->render_button_format( $attributes )
		);
	}

	// --- format_price ---

	/**
	 * Test that format_price puts the symbol before the price, including 0.
	 */
	public function test_format_price_adds_the_symbol() {
		$this->assertSame( '$29.99', PayPal_Payment_Buttons::format_price( '29.99', 'USD' ) );
		$this->assertSame( '$0', PayPal_Payment_Buttons::format_price( '0', 'USD' ) );
		$this->assertSame( 'XYZ5', PayPal_Payment_Buttons::format_price( '5', 'XYZ' ) );
	}

	/**
	 * Test that format_price returns '' for a blank price.
	 *
	 * @dataProvider provide_blank_prices
	 *
	 * @param mixed $price A blank price.
	 */
	#[DataProvider( 'provide_blank_prices' )]
	public function test_format_price_is_empty_for_a_blank_price( $price ) {
		$this->assertSame( '', PayPal_Payment_Buttons::format_price( $price, 'USD' ) );
	}

	/**
	 * Blank prices.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function provide_blank_prices() {
		return array(
			'empty'      => array( '' ),
			'whitespace' => array( '  ' ),
			'null'       => array( null ),
		);
	}

	// --- link_price ---

	/**
	 * Test that link_price shows a product price of 0.
	 */
	public function test_link_price_shows_a_product_price_of_zero() {
		$attributes = array(
			'price'        => '0',
			'currencyCode' => 'USD',
		);

		$this->assertSame( '$0', PayPal_Payment_Buttons::link_price( $attributes ) );
	}

	/**
	 * Test that link_price is empty when the product and options are unpriced.
	 */
	public function test_link_price_is_empty_for_an_unpriced_link() {
		$attributes = array(
			'price'           => '',
			'currencyCode'    => 'USD',
			'variantsEnabled' => true,
			'variants'        => array(
				'dimensions' => array(
					array(
						'name'    => 'Size',
						'primary' => true,
						'options' => array(
							array( 'label' => 'Small' ),
							array( 'label' => 'Large' ),
						),
					),
				),
			),
		);

		$this->assertSame( '', PayPal_Payment_Buttons::link_price( $attributes ) );
		$this->assertSame( '', PayPal_Payment_Buttons::link_price( array() ) );
	}

	/**
	 * Test that link_price ignores option prices while options are off, since only enabled options go to PayPal.
	 */
	public function test_link_price_ignores_option_prices_when_options_are_off() {
		$attributes                    = PayPal_Attribute_Mapper::api_response_to_attributes( self::get_per_option_resource() );
		$attributes['variantsEnabled'] = false;

		$this->assertSame( '', PayPal_Payment_Buttons::link_price( $attributes ) );
	}

	/**
	 * Test that link_price uses the option prices over a stale product price.
	 */
	public function test_link_price_uses_option_prices_over_a_stale_product_price() {
		$attributes          = PayPal_Attribute_Mapper::api_response_to_attributes( self::get_per_option_resource() );
		$attributes['price'] = '9.99';

		$this->assertSame( 'From $24.50', PayPal_Payment_Buttons::link_price( $attributes ) );
	}

	/**
	 * Test that resource_price formats the price of a PayPal payment resource.
	 *
	 * @dataProvider provide_priced_resources
	 *
	 * @param array  $resource A payment resource.
	 * @param string $expected The formatted price.
	 */
	#[DataProvider( 'provide_priced_resources' )]
	public function test_resource_price_formats_a_paypal_resource( $resource, $expected ) {
		$this->assertSame( $expected, PayPal_Payment_Buttons::resource_price( $resource ) );
	}

	/**
	 * Payment resources as PayPal returns them, and the price each one charges.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function provide_priced_resources() {
		return array(
			'product price'  => array( self::get_product_price_resource(), '$11.00' ),
			'priced options' => array( self::get_per_option_resource(), 'From $24.50' ),
			'yen options'    => array( self::get_per_option_yen_resource(), 'From ¥1000' ),
			'unpriced'       => array( array( 'line_items' => array( array( 'name' => 'Test' ) ) ), '' ),
			'id only'        => array( array( 'id' => 'PLB-EMPTY' ), '' ),
		);
	}

	// --- Sharing buttons ---

	/**
	 * A published post, for the sharing filter to look at.
	 *
	 * @param string $content The post content.
	 * @return \WP_Post
	 */
	private function published_post( $content ) {
		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Sharing',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);

		return get_post( $post_id );
	}

	public function test_sharing_is_enabled_on_a_post_with_the_block() {
		$post = $this->published_post( '<!-- wp:jetpack/paypal-payment-buttons /-->' );

		$this->assertTrue( PayPal_Payment_Buttons::enable_sharing_on_payment_pages( false, $post ) );

		wp_delete_post( $post->ID, true );
	}

	public function test_sharing_is_left_as_it_was_elsewhere() {
		$post = $this->published_post( '<!-- wp:paragraph --><p>No buttons here.</p><!-- /wp:paragraph -->' );

		$this->assertFalse( PayPal_Payment_Buttons::enable_sharing_on_payment_pages( false, $post ) );
		$this->assertFalse( PayPal_Payment_Buttons::enable_sharing_on_payment_pages( false, null ) );
		$this->assertTrue( PayPal_Payment_Buttons::enable_sharing_on_payment_pages( true, $post ) );

		wp_delete_post( $post->ID, true );
	}

	// --- Tracks events ---

	/**
	 * Log a user in, a viewer by default.
	 *
	 * @param string $role The user's role.
	 * @return int The user id.
	 */
	private function log_in( $role = 'subscriber' ) {
		$user_login = "test{$role}_payment_buttons";

		$user_id = username_exists( $user_login );
		if ( ! $user_id ) {
			$user_id = wp_insert_user(
				array(
					'user_login' => $user_login,
					'user_pass'  => wp_generate_password(),
					'role'       => $role,
				)
			);
		}

		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Test that a logged-in view on Simple records one event, as the viewer.
	 */
	public function test_render_records_a_logged_in_view_on_simple() {
		Constants::set_constant( 'IS_WPCOM', true );
		$user_id = $this->log_in();
		PayPal_OAuth::set_environment( 'sandbox' );

		$this->render_button_format(
			array(
				'format'          => 'LINK',
				'integrationMode' => 'LINK',
			)
		);

		$events = $GLOBALS['jetpack_paypal_test_captured_events'] ?? array();
		$this->assertCount( 1, $events );
		$this->assertSame( $user_id, $events[0]['user']->ID );
		$this->assertSame( 'jetpack_paypal_button_rendered', $events[0]['event_name'] );
		$this->assertSame(
			array(
				'environment'      => 'sandbox',
				'format'           => 'LINK',
				'integration_mode' => 'LINK',
				'blog_id'          => 1234,
				'platform'         => 'simple',
			),
			$events[0]['properties']
		);
	}

	/**
	 * Test that each block on a page records its own event.
	 *
	 * On wpcom, identical events from one page can merge into one. The test stub records every call.
	 */
	public function test_render_records_each_block() {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in();

		$this->render_button_format( array() );
		$this->render_button_format(
			array(
				'resourceId'  => 'PLB-BUTTON2',
				'paymentLink' => 'https://www.paypal.com/ncp/payment/PLB-BUTTON2',
			)
		);

		$this->assertCount( 2, $this->recorded_events() );
	}

	/**
	 * Test that `format` is the allowlisted attribute, even when the block draws another format.
	 *
	 * @dataProvider provide_recorded_formats
	 *
	 * @param array  $attributes The block's format attributes.
	 * @param string $expected   The format the event carries.
	 */
	#[DataProvider( 'provide_recorded_formats' )]
	public function test_render_records_the_allowlisted_format( $attributes, $expected ) {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in();

		$this->render_button_format( $attributes );

		$properties = $this->recorded_events()[0]['properties'] ?? array();
		$this->assertArrayHasKey( 'format', $properties, 'Expected an event.' );
		$this->assertSame( $expected, $properties['format'] );
	}

	/**
	 * Format attributes and the format each one records.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function provide_recorded_formats() {
		$script_src = 'https://www.paypal.com/sdk/js?client-id=abc';

		return array(
			'stacked'                  => array(
				array(
					'format'    => 'STACKED',
					'scriptSrc' => $script_src,
				),
				'STACKED',
			),
			// Draws the single button, but the merchant chose STACKED.
			'stacked without script'   => array( array( 'format' => 'STACKED' ), 'STACKED' ),
			'unknown, drawn as button' => array( array( 'format' => 'CHECKOUT' ), 'BUTTON' ),
		);
	}

	/**
	 * Test that only the two known integration modes are sent.
	 *
	 * @dataProvider provide_integration_modes
	 *
	 * @param string      $integration_mode The block's integrationMode.
	 * @param string|null $expected         The recorded integration_mode, or null when left out.
	 */
	#[DataProvider( 'provide_integration_modes' )]
	public function test_render_allowlists_the_integration_mode( $integration_mode, $expected ) {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in();

		$this->render_button_format( array( 'integrationMode' => $integration_mode ) );

		$properties = $this->recorded_events()[0]['properties'] ?? array();
		$this->assertArrayHasKey( 'format', $properties, 'Expected an event.' );
		$this->assertSame( $expected, $properties['integration_mode'] ?? null );
	}

	/**
	 * Values of integrationMode, and what the event carries for each.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function provide_integration_modes() {
		return array(
			'BUTTON'      => array( 'BUTTON', 'BUTTON' ),
			'the default' => array( '', null ),
			'a hand-edit' => array( '</script><script>alert(1)</script>', null ),
		);
	}

	/**
	 * Test that each untracked context skips the event, while the block still renders.
	 *
	 * @dataProvider provide_untracked_contexts
	 *
	 * @param string $context The request context to render in.
	 */
	#[DataProvider( 'provide_untracked_contexts' )]
	public function test_render_skips_the_event_in_an_untracked_context( $context ) {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in();
		$this->enter_context( $context );

		$html = $this->render_button_format( array() );

		// Positive control: the block still rendered.
		$this->assertStringContainsString( 'jetpack-paypal-button__checkout-link', $html );
		$this->assertSame( array(), $this->recorded_events() );
	}

	/**
	 * Request contexts that skip the event.
	 *
	 * The is_frontend() check alone covers REST, feed, AJAX, admin, WP-CLI and wpcom CLI.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_untracked_contexts() {
		return array(
			'logged out'     => array( 'logged out' ),
			'REST'           => array( 'REST_REQUEST' ),
			'feed'           => array( 'is_feed' ),
			'AJAX'           => array( 'ajax' ),
			'admin'          => array( 'admin' ),
			'WP-CLI'         => array( 'WP_CLI' ),
			'wpcom CLI'      => array( 'WPCOM_CLI_SCRIPT' ),
			'preview'        => array( 'is_preview' ),
			'Customizer'     => array( 'customizer' ),
			'theme preview'  => array( 'theme_preview' ),
			'framed preview' => array( 'IFRAME_REQUEST' ),
			'not found'      => array( 'is_404' ),
			'embed'          => array( 'is_embed' ),
		);
	}

	/**
	 * Put the request into one of provide_untracked_contexts()'s contexts.
	 *
	 * @param string $context The context.
	 */
	private function enter_context( $context ) {
		global $wp_customize;

		switch ( $context ) {
			case 'logged out':
				wp_set_current_user( 0 );
				break;
			case 'REST_REQUEST':
			case 'WP_CLI':
			case 'WPCOM_CLI_SCRIPT':
			case 'IFRAME_REQUEST':
				Constants::set_constant( $context, true );
				break;
			case 'is_feed':
			case 'is_preview':
			case 'is_404':
			case 'is_embed':
				$GLOBALS['wp_query']->$context = true;
				break;
			case 'ajax':
				// Infinite Scroll's later pages. A DOING_AJAX constant would leak into later tests.
				add_filter( 'wp_doing_ajax', '__return_true' );
				break;
			case 'admin':
				set_current_screen( 'dashboard' );
				break;
			case 'customizer':
				require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
				$wp_customize = new \WP_Customize_Manager();
				$previewing   = new \ReflectionProperty( $wp_customize, 'previewing' );
				if ( PHP_VERSION_ID < 80100 ) {
					$previewing->setAccessible( true );
				}
				$previewing->setValue( $wp_customize, true );
				break;
			case 'theme_preview':
				$_GET['theme_preview'] = 'true';
				break;
		}
	}

	/**
	 * Test that a logged-in view off Simple bumps only the view counter, since the Tracks call would block the page there.
	 */
	public function test_render_bumps_only_the_view_counter_off_simple() {
		$this->log_in();

		$this->render_button_format( array() );

		$this->assertSame( array(), $this->recorded_events() );
		$this->assertSame( array( array( 'block_view', 'paypal_payment_buttons' ) ), $this->stats_extras );
	}

	/**
	 * Test that a logged-out view on Simple bumps the view counter.
	 */
	public function test_render_bumps_the_view_counter_logged_out() {
		Constants::set_constant( 'IS_WPCOM', true );

		$this->render_button_format( array() );

		$this->assertSame( array( array( 'block_view', 'paypal_payment_buttons' ) ), $this->stats_extras );
	}

	/**
	 * Test that the Tracks call stays server-side, out of the block markup.
	 */
	public function test_render_keeps_tracking_out_of_the_markup() {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in();

		$html = $this->render_button_format( array( 'integrationMode' => 'LINK' ) );

		$this->assertStringContainsString( 'jetpack-paypal-button__checkout-link', $html );
		$this->assertStringNotContainsString( '_tkq', $html );
		$this->assertStringNotContainsString( 'jetpack_paypal', $html );
	}

	/**
	 * Test that a dropped block skips both the event and the view counter.
	 *
	 * @dataProvider provide_unrendered_blocks
	 *
	 * @param array $attributes Attributes that make the render return early.
	 */
	#[DataProvider( 'provide_unrendered_blocks' )]
	public function test_render_skips_tracking_for_a_dropped_block( $attributes ) {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in();
		PayPal_API_Client::remember_deleted_resource( 'PLB-BUTTON-GONE' );

		$this->render_button_format( $attributes );

		$this->assertSame( array(), $this->recorded_events() );
		$this->assertSame( array(), $this->stats_extras );
	}

	/**
	 * Blocks that hit one of the render's early returns.
	 *
	 * @return array<string, array{0: array}>
	 */
	public static function provide_unrendered_blocks() {
		return array(
			'empty link'      => array( array( 'paymentLink' => '' ) ),
			'deleted link'    => array(
				array(
					'resourceId'  => 'PLB-BUTTON-GONE',
					'paymentLink' => 'https://www.paypal.com/ncp/payment/PLB-BUTTON-GONE',
				),
			),
			'off-PayPal link' => array( array( 'paymentLink' => 'https://evil.example.com/pay' ) ),
		);
	}

	/**
	 * Test that a paste-code block skips the event.
	 */
	public function test_render_skips_the_event_for_a_paste_code_block() {
		Constants::set_constant( 'IS_WPCOM', true );
		$this->log_in();

		$html = PayPal_Payment_Buttons::render_block(
			array(
				'buttonType'     => 'single',
				'hostedButtonId' => 'LEGACYTRACKED',
				'buttonText'     => 'Buy',
			),
			''
		);

		$this->assertStringContainsString( 'LEGACYTRACKED', $html );
		$this->assertSame( array(), $this->recorded_events() );
	}
}
