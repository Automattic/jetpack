<?php
/**
 * Tests for the PayPal_Admin_Page class.
 *
 * @package automattic/jetpack-paypal-payments
 */

namespace Automattic\Jetpack\PaypalPayments;

use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Connection\Tokens;
use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Feature_Flags\Feature_Flags;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/trait-paypal-resource-fixtures.php';
require_once __DIR__ . '/trait-paypal-tracks-events.php';

/**
 * Class PayPal_Admin_Page_Test
 *
 * @covers \Automattic\Jetpack\PaypalPayments\PayPal_Admin_Page
 * @covers \Automattic\Jetpack\PaypalPayments\PayPal_Tracks
 */
#[CoversClass( PayPal_Admin_Page::class )]
#[CoversClass( PayPal_Tracks::class )]
class PayPal_Admin_Page_Test extends TestCase {

	use PayPal_Resource_Fixtures;
	use PayPal_Tracks_Events;

	/**
	 * Per-flag filter that forces the API-managed buttons on.
	 */
	private const FLAG_FILTER = 'jetpack_feature_flag_enabled_' . PayPal_Payment_Buttons::API_MANAGED_BUTTONS_FLAG;

	public function test_maybe_init_does_nothing_while_the_flag_is_off() {
		remove_all_actions( 'admin_menu' );

		PayPal_Admin_Page::maybe_init();

		$this->assertFalse( has_action( 'admin_menu', array( PayPal_Admin_Page::class, 'register_menu' ) ) );
	}

	public function test_maybe_init_hooks_up_while_the_flag_is_on() {
		remove_all_actions( 'admin_menu' );
		add_filter( self::FLAG_FILTER, '__return_true' );

		PayPal_Admin_Page::maybe_init();

		$this->assertNotFalse( has_action( 'admin_menu', array( PayPal_Admin_Page::class, 'register_menu' ) ) );

		remove_all_actions( 'admin_menu' );
	}

	/**
	 * Clean up after each test.
	 */
	protected function tearDown(): void {
		parent::tearDown();

		remove_all_filters( self::FLAG_FILTER );
		Feature_Flags::reset();

		// Also clears the static credentials cache, so a later test does not inherit a connection.
		PayPal_OAuth::delete_credentials();
		delete_option( PayPal_OAuth::ENVIRONMENT_OPTION_KEY );
		delete_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY );
		PayPal_Partner_Onboarding::cleanup();
		delete_option( 'jetpack_private_options' );
		\Jetpack_Options::delete_option( 'id' );
		( new Manager() )->reset_connection_status();
		Constants::clear_constants();
		delete_transient( 'paypal_admin_notice_' . get_current_user_id() );
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'posts_pre_query' );

		// Clear detail view and list table API response caches.
		delete_transient( 'paypal_resource_plb-abc123' );
		delete_transient( 'paypal_resource_plb-notfound' );
		delete_transient( 'paypal_resource_plb-deleted' );
		delete_transient( 'paypal_resource_plb-zc45rdyzrhs9' );
		delete_transient( 'paypal_resource_plb-q5z4gdyfs367' );
		PayPal_API_Client::forget_cached_resources();
		delete_option( PayPal_API_Client::DELETED_RESOURCES_OPTION );
		unset( $GLOBALS['jetpack_paypal_test_captured_events'] );

		// Reset $_GET superglobal.
		$_GET = array();

		// Reset current user.
		wp_set_current_user( 0 );
	}

	// --- Constants ---

	/**
	 * Test page slug constant.
	 */
	public function test_page_slug_constant() {
		$this->assertEquals( 'paypal-payment-links', PayPal_Admin_Page::PAGE_SLUG );
	}

	/**
	 * Test capability constant.
	 */
	public function test_capability_constant() {
		$this->assertEquals( 'manage_options', PayPal_Admin_Page::CAPABILITY );
	}

	// --- handle_actions: early returns ---

	/**
	 * Test handle_actions returns early when page param is missing.
	 */
	public function test_handle_actions_returns_early_without_page() {
		$_GET = array();

		// Should not throw or die.
		PayPal_Admin_Page::handle_actions();
		$this->assertTrue( true );
	}

	/**
	 * Test handle_actions returns early when page is wrong.
	 */
	public function test_handle_actions_returns_early_with_wrong_page() {
		$_GET = array( 'page' => 'some-other-page' );

		PayPal_Admin_Page::handle_actions();
		$this->assertTrue( true );
	}

	/**
	 * Test handle_actions returns early when action is missing.
	 */
	public function test_handle_actions_returns_early_without_action() {
		$_GET = array( 'page' => 'paypal-payment-links' );

		PayPal_Admin_Page::handle_actions();
		$this->assertTrue( true );
	}

	/**
	 * Test handle_actions returns early when action is not delete.
	 */
	public function test_handle_actions_returns_early_with_non_delete_action() {
		$_GET = array(
			'page'   => 'paypal-payment-links',
			'action' => 'edit',
		);

		PayPal_Admin_Page::handle_actions();
		$this->assertTrue( true );
	}

	/**
	 * Test handle_actions returns early when resource_id is empty.
	 */
	public function test_handle_actions_returns_early_without_resource_id() {
		$_GET = array(
			'page'   => 'paypal-payment-links',
			'action' => 'delete',
		);

		PayPal_Admin_Page::handle_actions();
		$this->assertTrue( true );
	}

	/**
	 * One post can be left out of the count.
	 */
	public function test_count_published_embeds_can_leave_one_post_out() {
		$post = new \WP_Post(
			(object) array(
				'ID'           => 1000,
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"PLB-ABC123"} /-->',
				'filter'       => 'raw',
			)
		);
		add_filter(
			'posts_pre_query',
			function () use ( $post ) {
				return array( $post );
			}
		);

		$this->assertSame( 1, PayPal_Admin_Page::count_published_embeds()['PLB-ABC123'] );
		$this->assertArrayNotHasKey( 'PLB-ABC123', PayPal_Admin_Page::count_published_embeds( 1000 ) );
		$this->assertSame( 1, PayPal_Admin_Page::count_published_embeds( 999 )['PLB-ABC123'] );

		remove_all_filters( 'posts_pre_query' );
	}

	// --- Deleted link notice ---

	/**
	 * Test the notice names the published posts that still embed the deleted link, with edit links.
	 */
	public function test_deleted_link_notice_lists_the_posts_still_embedding_it() {
		$embedding = $this->make_post( '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"PLB-GONE1"} /-->' );
		$other     = $this->make_post( '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"PLB-OTHER1"} /-->' );
		add_filter(
			'posts_pre_query',
			function () use ( $embedding, $other ) {
				return array( $embedding, $other );
			}
		);

		$notice = PayPal_Admin_Page::deleted_link_notice( 'PLB-GONE1' );

		$this->assertSame( 'success', $notice['type'] );
		$this->assertStringContainsString( 'Payment button deleted successfully.', $notice['message'] );
		$this->assertStringContainsString( '1 published post still embeds it and now shows nothing', $notice['message'] );
		$this->assertCount( 1, $notice['links'] );
		// make_post() gives the post no title.
		$this->assertSame( '(no title)', $notice['links'][0]['label'] );
		$this->assertStringContainsString( 'post=' . $embedding->ID, $notice['links'][0]['url'] );
	}

	/**
	 * Test the notice stays a plain success when nothing embeds the link.
	 */
	public function test_deleted_link_notice_is_plain_when_nothing_embeds_it() {
		add_filter( 'posts_pre_query', '__return_empty_array' );

		$notice = PayPal_Admin_Page::deleted_link_notice( 'PLB-GONE1' );

		$this->assertSame( 'Payment button deleted successfully.', $notice['message'] );
		$this->assertSame( array(), $notice['links'] );
	}

	/**
	 * Test render_page prints the notice's links.
	 */
	public function test_render_page_prints_the_notice_links() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );
		set_transient(
			'paypal_admin_notice_' . get_current_user_id(),
			array(
				'type'    => 'success',
				'message' => 'Payment button deleted successfully. 1 published post still embeds it:',
				'links'   => array(
					array(
						'url'   => 'http://example.org/wp-admin/post.php?post=12&action=edit',
						'label' => 'Croissant <b>day</b>',
					),
				),
			),
			30
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<ul class="paypal-admin-notice__posts"><li><a href="http://example.org/wp-admin/post.php?post=12&#038;action=edit">Croissant &lt;b&gt;day&lt;/b&gt;</a></li></ul>', $output );
	}

	// --- Delete confirmation ---

	/**
	 * Test the confirmation warns that embedded buttons break, even with no count.
	 */
	public function test_delete_confirm_text_warns_about_orphaned_blocks() {
		$text = PayPal_Admin_Page::delete_confirm_text();

		$this->assertStringContainsString( 'permanently delete your payment button', $text );
		$this->assertStringContainsString( 'embedded buttons using it will stop working', $text );
		$this->assertStringNotContainsString( 'published post', $text );
	}

	/**
	 * Test the confirmation says how many published posts embed the link.
	 */
	public function test_delete_confirm_text_counts_embedding_posts() {
		$this->assertStringContainsString(
			'embedded in 1 published post, which will show a broken button.',
			PayPal_Admin_Page::delete_confirm_text( 1 )
		);
		$this->assertStringContainsString(
			'embedded in 3 published posts, which will show broken buttons.',
			PayPal_Admin_Page::delete_confirm_text( 3 )
		);
	}

	/**
	 * Test that embeds are counted once per post, from the query that asks for published block posts.
	 *
	 * The test environment has no database behind WP_Query, so the posts are
	 * fed through posts_pre_query, which also pins down what the query asks for.
	 */
	public function test_count_published_embeds_counts_posts_once_each() {
		$block = '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"PLB-EMBED1","paymentLink":"https://www.paypal.com/ncp/payment/PLB-EMBED1"} /-->';
		$posts = array(
			$this->make_post( $block . $block ),
			$this->make_post( $block, 'page' ),
			$this->make_post( str_replace( 'PLB-EMBED1', 'PLB-EMBED2', $block ) ),
			$this->make_post( 'No block here.' ),
		);

		add_filter(
			'posts_pre_query',
			function ( $pre, $query ) use ( $posts ) {
				$this->assertSame( 'publish', $query->get( 'post_status' ) );
				$this->assertSame( 'any', $query->get( 'post_type' ) );
				$this->assertSame( 'wp:jetpack/paypal-payment-buttons', $query->get( 's' ) );
				$this->assertSame( PayPal_Admin_Page::EMBED_SCAN_LIMIT, $query->get( 'posts_per_page' ) );
				return $posts;
			},
			10,
			2
		);
		$queries_before = did_filter( 'posts_pre_query' );

		$counts = PayPal_Admin_Page::count_published_embeds();

		$this->assertSame( $queries_before + 1, did_filter( 'posts_pre_query' ) );

		$this->assertSame(
			array(
				'PLB-EMBED1' => 2,
				'PLB-EMBED2' => 1,
			),
			$counts
		);
	}

	/**
	 * Build a post object with the given content.
	 *
	 * @param string $content    Post content.
	 * @param string $post_type  Post type.
	 * @param string $post_title Post title.
	 * @param string $status     Post status.
	 * @return \WP_Post The post.
	 */
	private function make_post( $content, $post_type = 'post', $post_title = '', $status = 'publish' ) {
		static $next_id = 1000;

		return new \WP_Post(
			(object) array(
				'ID'           => $next_id++,
				'post_type'    => $post_type,
				'post_status'  => $status,
				'post_title'   => $post_title,
				'post_content' => $content,
				'filter'       => 'raw',
			)
		);
	}

	// --- render_page: disconnected state ---

	/**
	 * Test render_page shows disconnected state when no credentials.
	 */
	public function test_render_page_shows_disconnected_state() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		// No credentials stored — should show disconnected message.
		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Connect PayPal', $output );
		$this->assertStringContainsString( 'paypal-disconnected-notice', $output );
		$this->assertStringContainsString( 'post-new.php', $output );
		$this->assertSame( array(), $this->recorded_events(), 'The disconnected page recorded a view event.' );
	}

	// --- render_page: connected state ---

	/**
	 * Test render_page shows connection badge when connected.
	 */
	public function test_render_page_shows_connection_badge() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		PayPal_OAuth::store_credentials( 'test_id', 'test_secret' );
		PayPal_OAuth::set_environment( 'production' );
		set_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY, PayPal_OAuth::encrypt( 'fake_token' ), 3600 );

		// Mock empty API response.
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( false !== strpos( $url, '/v1/oauth2/token' ) ) {
					return $preempt;
				}
				return array(
					'response' => array(
						'code'    => 200,
						'message' => '',
					),
					'body'     => wp_json_encode(
						array(
							'items'       => array(),
							'total_items' => 0,
							'links'       => array(),
						),
						JSON_UNESCAPED_SLASHES
					),
				);
			},
			10,
			3
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Connected', $output );
		$this->assertStringContainsString( 'Production', $output );
		$this->assertStringContainsString( 'PayPal Payment Buttons', $output );
	}

	/**
	 * Test the connected header links to the seller's transactions and to PayPal's refund help.
	 */
	public function test_render_page_links_to_transactions_and_refund_help() {
		wp_set_current_user( $this->create_admin_user() );
		$this->set_up_connected_state();
		$this->mock_get_resource_response(
			array(
				'items'       => array(),
				'total_items' => 0,
				'links'       => array(),
			)
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString(
			'<a href="https://www.paypal.com/unifiedtransactions/" class="button" target="_blank" rel="noopener noreferrer">View transactions</a>',
			$output
		);
		$this->assertStringContainsString(
			'<a href="https://www.paypal.com/us/cshelp/article/how-do-i-issue-a-refund-help101" class="button" target="_blank" rel="noopener noreferrer">How to issue a refund</a>',
			$output
		);
	}

	/**
	 * Test the transactions link goes to the sandbox host for a sandbox connection.
	 */
	public function test_render_page_links_to_sandbox_transactions_when_sandboxed() {
		wp_set_current_user( $this->create_admin_user() );
		$this->set_up_connected_state( 'sandbox' );
		$this->mock_get_resource_response(
			array(
				'items'       => array(),
				'total_items' => 0,
				'links'       => array(),
			)
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'href="https://www.sandbox.paypal.com/unifiedtransactions/"', $output );
		$this->assertStringNotContainsString( 'href="https://www.paypal.com/unifiedtransactions/"', $output );
	}

	/**
	 * Test the disconnected page has no PayPal account links to offer.
	 */
	public function test_render_page_disconnected_state_has_no_account_links() {
		wp_set_current_user( $this->create_admin_user() );

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'View transactions', $output );
		$this->assertStringNotContainsString( 'How to issue a refund', $output );
	}

	// --- render_page: admin notice ---

	/**
	 * Test render_page displays admin notice from transient.
	 */
	public function test_render_page_displays_admin_notice() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		set_transient(
			'paypal_admin_notice_' . get_current_user_id(),
			array(
				'type'    => 'success',
				'message' => 'Payment button deleted successfully.',
			),
			30
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'notice-success', $output );
		$this->assertStringContainsString( 'Payment button deleted successfully.', $output );

		// Transient should be consumed.
		$this->assertFalse( get_transient( 'paypal_admin_notice_' . get_current_user_id() ) );
	}

	/**
	 * Test render_page displays error notice from transient.
	 */
	public function test_render_page_displays_error_notice() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		set_transient(
			'paypal_admin_notice_' . get_current_user_id(),
			array(
				'type'    => 'error',
				'message' => 'Failed to delete payment button: Resource not found.',
			),
			30
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'notice-error', $output );
		$this->assertStringContainsString( 'Failed to delete', $output );
	}

	// --- render_page: error state ---

	/**
	 * Test render_page shows error notice when API call fails.
	 */
	public function test_render_page_shows_api_error() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		PayPal_OAuth::store_credentials( 'test_id', 'test_secret' );
		set_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY, PayPal_OAuth::encrypt( 'fake_token' ), 3600 );

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( false !== strpos( $url, '/v1/oauth2/token' ) ) {
					return $preempt;
				}
				return new \WP_Error( 'http_request_failed', 'Connection timed out' );
			},
			10,
			3
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'notice-error', $output );
	}

	/**
	 * Test render_page shows only the unavailable notice when WordPress.com refuses live PayPal.
	 */
	public function test_render_page_shows_only_unavailable_notice_when_live_paypal_is_off() {
		wp_set_current_user( $this->create_admin_user() );
		PayPal_OAuth::set_environment( 'production' );
		Constants::set_constant( 'JETPACK__WPCOM_JSON_API_BASE', 'https://public-api.wordpress.com' );
		( new Tokens() )->update_blog_token( 'test.blogtoken' );
		\Jetpack_Options::update_option( 'id', 1234 );
		update_option( PayPal_Partner_Onboarding::MERCHANT_ID_OPTION_KEY, 'MERCHANT1', false );
		update_option( PayPal_Partner_Onboarding::ONBOARDING_METHOD_OPTION_KEY, PayPal_Partner_Onboarding::ONBOARDING_METHOD, false );

		add_filter(
			'pre_http_request',
			function () {
				return array(
					'response' => array( 'code' => 403 ),
					'body'     => wp_json_encode(
						array(
							'code'    => 'platform_production_not_enabled',
							'message' => 'Live PayPal is off.',
						),
						JSON_UNESCAPED_SLASHES
					),
				);
			}
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'notice-warning', $output );
		$this->assertStringContainsString( 'PayPal is temporarily unavailable. Please try again later.', $output );
		$this->assertStringNotContainsString( 'wp-list-table', $output );
	}

	// --- render_page: delete confirmation ---

	/**
	 * Test the list view carries the delete dialog with its acknowledgement and a disabled confirm.
	 */
	public function test_render_page_list_includes_the_delete_dialog() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response(
			array(
				'items'       => array(),
				'total_items' => 0,
				'links'       => array(),
			)
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<dialog id="paypal-delete-dialog"', $output );
		$this->assertStringContainsString( 'cannot pause, deactivate, or restore a payment button', $output );
		$this->assertStringContainsString( 'id="paypal-delete-acknowledge"', $output );
		$this->assertStringContainsString( 'I understand this cannot be undone.', $output );
		$this->assertStringContainsString( 'id="paypal-delete-confirm" disabled', $output );
	}

	/**
	 * Test the detail view carries the delete dialog too, since it has its own Delete button.
	 */
	public function test_render_page_detail_view_includes_the_delete_dialog() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<dialog id="paypal-delete-dialog"', $output );
		$this->assertStringContainsString( 'class="button paypal-delete-link" data-confirm="', $output );
	}

	/**
	 * Test the disconnected state, which has nothing to delete, does not render the dialog.
	 */
	public function test_render_page_disconnected_state_has_no_delete_dialog() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );
		// Clears the in-memory credentials cache as well as the option.
		PayPal_OAuth::delete_credentials();

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'paypal-delete-dialog', $output );
	}

	/**
	 * Test the inline script opens the dialog and only falls back to window.confirm without <dialog> support.
	 */
	public function test_enqueue_assets_opens_the_delete_dialog_instead_of_confirm() {
		PayPal_Admin_Page::enqueue_assets( 'toplevel_page_' . PayPal_Admin_Page::PAGE_SLUG );

		$script = implode( "\n", (array) wp_scripts()->get_data( 'jetpack-paypal-admin', 'after' ) );

		$this->assertStringContainsString( 'deleteDialog.showModal()', $script );
		$this->assertStringContainsString( 'deleteConfirm.disabled = !deleteAcknowledge.checked', $script );
		$this->assertStringContainsString( 'typeof deleteDialog.showModal !== "function"', $script );
		$this->assertStringContainsString( 'window.confirm(link.getAttribute("data-confirm"))', $script );
	}

	// --- render_page: detail view (WOOPTP-167) ---

	/**
	 * Test render_page routes to detail view when action=view and resource_id are set.
	 */
	public function test_render_page_routes_to_detail_view() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		// Should show product name as heading.
		$this->assertStringContainsString( 'Premium Widget', $output );
		// Should show breadcrumb back link.
		$this->assertStringContainsString( 'Back to Payment Buttons', $output );
		// Should show resource ID.
		$this->assertStringContainsString( 'PLB-ABC123', $output );
	}

	/**
	 * Test the detail view is read fresh right after the link is edited.
	 */
	public function test_detail_view_reads_fresh_after_an_update() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );
		$this->set_up_connected_state();

		$resource = $this->get_sample_resource();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$resource ) {
				if ( false !== strpos( $url, '/v1/oauth2/token' ) ) {
					return $preempt;
				}
				if ( 'PUT' === $args['method'] ) {
					return array(
						'response' => array(
							'code'    => 204,
							'message' => '',
						),
						'body'     => '',
					);
				}
				return array(
					'response' => array(
						'code'    => 200,
						'message' => '',
					),
					'body'     => wp_json_encode( $resource, JSON_UNESCAPED_SLASHES ),
				);
			},
			10,
			3
		);
		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$this->assertStringContainsString( 'Premium Widget', ob_get_clean() );

		// Renamed on PayPal, but the cache is still warm.
		$resource['line_items'][0]['name'] = 'Renamed Widget';
		ob_start();
		PayPal_Admin_Page::render_page();
		$this->assertStringContainsString( 'Premium Widget', ob_get_clean() );

		PayPal_API_Client::update_resource( 'PLB-ABC123', array( 'type' => 'BUY_NOW' ) );

		ob_start();
		PayPal_Admin_Page::render_page();
		$this->assertStringContainsString( 'Renamed Widget', ob_get_clean() );
	}

	/**
	 * Test detail view shows status badge.
	 */
	public function test_detail_view_shows_status_badge() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'paypal-status-active', $output );
		$this->assertStringContainsString( 'ACTIVE', $output );
	}

	/**
	 * Test detail view shows payment details card.
	 */
	public function test_detail_view_shows_payment_details() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Payment Details', $output );
		$this->assertStringContainsString( '$29.99', $output );
		$this->assertStringContainsString( 'USD', $output );
		$this->assertStringContainsString( 'BUY_NOW', $output );
		$this->assertStringContainsString( 'LINK', $output );
	}

	/**
	 * Test detail view shows the product price in the Price and Currency rows.
	 */
	public function test_detail_view_shows_the_product_price() {
		$output = $this->render_detail_view( $this->get_sample_resource() );

		$this->assertStringContainsString( '<tr><th scope="row">Price</th><td>$29.99</td></tr>', $output );
		$this->assertStringContainsString( '<tr><th scope="row">Currency</th><td>USD</td></tr>', $output );
	}

	/**
	 * Test detail view shows the cheapest option for a link priced per option.
	 */
	public function test_detail_view_shows_the_from_price_for_priced_options() {
		$output = $this->render_detail_view( self::get_per_option_resource() );

		$this->assertStringContainsString( '<tr><th scope="row">Price</th><td>From $24.50</td></tr>', $output );
		$this->assertStringContainsString( '<tr><th scope="row">Currency</th><td>USD</td></tr>', $output );
	}

	/**
	 * Test detail view takes the currency from the options for a link priced per option.
	 */
	public function test_detail_view_shows_the_option_currency() {
		$output = $this->render_detail_view( self::get_per_option_yen_resource() );

		$this->assertStringContainsString( '<tr><th scope="row">Price</th><td>From ¥1000</td></tr>', $output );
		$this->assertStringContainsString( '<tr><th scope="row">Currency</th><td>JPY</td></tr>', $output );
		$this->assertStringNotContainsString( '<td>USD</td>', $output );
	}

	/**
	 * Test detail view hides the Price and Currency rows for an unpriced link.
	 */
	public function test_detail_view_hides_the_price_rows_for_an_unpriced_link() {
		$resource = $this->get_sample_resource();
		unset( $resource['line_items'][0]['unit_amount'] );

		$output = $this->render_detail_view( $resource );

		$this->assertStringContainsString( '<tr><th scope="row">Product Name</th><td>Premium Widget</td></tr>', $output );
		$this->assertStringNotContainsString( '<th scope="row">Price</th>', $output );
		$this->assertStringNotContainsString( '<th scope="row">Currency</th>', $output );
	}

	/**
	 * Test the email form posts only the resource ID.
	 */
	public function test_detail_view_email_form_posts_only_the_resource_id() {
		$output = $this->render_detail_view( self::get_per_option_resource() );

		$this->assertStringContainsString( 'id="paypal-send-email-form"', $output );
		$this->assertStringContainsString( '<input type="hidden" name="resource_id" value="PLB-ZC45RDYZRHS9" />', $output );
		$this->assertStringNotContainsString( 'name="price"', $output );
		$this->assertStringNotContainsString( 'name="currency"', $output );
		$this->assertStringNotContainsString( 'name="payment_link"', $output );
		$this->assertStringNotContainsString( 'name="product_name"', $output );
	}

	/**
	 * Test detail view shows description when present.
	 */
	public function test_detail_view_shows_description() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$resource                                 = $this->get_sample_resource();
		$resource['line_items'][0]['description'] = 'A premium widget with features.';
		$this->mock_get_resource_response( $resource );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'A premium widget with features.', $output );
	}

	/**
	 * Test detail view shows payment link card with copy button.
	 */
	public function test_detail_view_shows_payment_link_card() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Payment Link', $output );
		$this->assertStringContainsString( 'paypal.com/ncp/payment/PLB-ABC123', $output );
		$this->assertStringContainsString( 'paypal-copy-link', $output );
		$this->assertStringContainsString( 'Copy to Clipboard', $output );
	}

	/**
	 * Test detail view shows action buttons (Open, Copy, Delete).
	 */
	public function test_detail_view_shows_action_buttons() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Open Payment Page', $output );
		$this->assertStringContainsString( 'Copy Link', $output );
		$this->assertStringContainsString( 'action=delete', $output );
	}

	/**
	 * Test detail view shows error when API returns WP_Error.
	 */
	public function test_detail_view_shows_error_on_api_failure() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( false !== strpos( $url, '/v1/oauth2/token' ) ) {
					return $preempt;
				}
				return new \WP_Error( 'http_request_failed', 'Connection refused' );
			},
			10,
			3
		);

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-NOTFOUND';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'notice-error', $output );
		$this->assertStringContainsString( 'Back to Payment Buttons', $output );
	}

	/**
	 * Test detail view shows 404 error for deleted resource.
	 */
	public function test_detail_view_handles_404() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( false !== strpos( $url, '/v1/oauth2/token' ) ) {
					return $preempt;
				}
				return array(
					'response' => array(
						'code'    => 404,
						'message' => '',
					),
					'body'     => wp_json_encode(
						array(
							'name'    => 'RESOURCE_NOT_FOUND',
							'message' => 'The specified resource does not exist.',
						),
						JSON_UNESCAPED_SLASHES
					),
				);
			},
			10,
			3
		);

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-DELETED';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'notice-error', $output );
		$this->assertSame( array(), $this->recorded_events(), 'The detail view recorded a view event for a missing link.' );
	}

	/**
	 * Test detail view shows configuration card when taxes are present.
	 */
	public function test_detail_view_shows_configuration_card_with_taxes() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$resource                           = $this->get_sample_resource();
		$resource['line_items'][0]['taxes'] = array(
			array(
				'name'  => 'Sales Tax',
				'type'  => 'PERCENTAGE',
				'value' => '8.25',
			),
		);
		$this->mock_get_resource_response( $resource );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Configuration', $output );
		$this->assertStringContainsString( 'Sales Tax', $output );
		$this->assertStringContainsString( '8.25', $output );
	}

	/**
	 * Test detail view labels a tax without a name.
	 *
	 * PayPal labels the tax itself, so the block leaves the name empty and the row
	 * shows the amount alone.
	 */
	public function test_detail_view_shows_a_tax_without_a_name() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$resource                           = $this->get_sample_resource();
		$resource['line_items'][0]['taxes'] = array(
			array(
				'type'  => 'PERCENTAGE',
				'value' => '8.25',
			),
		);
		$this->mock_get_resource_response( $resource );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( '8.25 (PERCENTAGE)', $output );
		$this->assertStringNotContainsString( ': 8.25', $output );
	}

	/**
	 * Test the detail view lists the posts embedding the button, drafts typed as such, with edit and view links.
	 *
	 * The card asks for the one button, the delete warning scans every published
	 * block post; the mock answers each by the query's search term.
	 */
	public function test_detail_view_lists_the_posts_embedding_the_button() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$block     = '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"%s"} /-->';
		$embedding = $this->make_post( sprintf( $block, 'PLB-ABC123' ), 'page', 'Shop' );
		$draft     = $this->make_post( sprintf( $block, 'PLB-ABC123' ), 'post', 'Coming soon', 'draft' );
		$other     = $this->make_post( sprintf( $block, 'PLB-OTHER1' ), 'post', 'Unrelated' );
		$queries   = array();
		add_filter(
			'posts_pre_query',
			function ( $pre, $query ) use ( $embedding, $draft, $other, &$queries ) {
				$queries[] = $query->query_vars;
				if ( '"resourceId":"PLB-ABC123"' === $query->get( 's' ) ) {
					return array( $embedding, $draft );
				}
				return array( $embedding, $other );
			},
			10,
			2
		);

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Button Locations', $output );
		$this->assertStringContainsString( '<td>Shop</td><td>Page</td>', $output );
		$this->assertStringContainsString( 'post=' . $embedding->ID . '&#038;action=edit', $output );
		$this->assertStringContainsString( esc_url( get_permalink( $embedding ) ) . '" target="_blank" rel="noopener noreferrer">View</a>', $output );
		$this->assertStringContainsString( '<td>Coming soon</td><td>Draft Post</td>', $output );
		$this->assertStringContainsString( 'preview=true" target="_blank" rel="noopener noreferrer">Preview</a>', $output );
		$this->assertStringNotContainsString( 'Unrelated', $output );
		$this->assertStringNotContainsString( 'paypal-link-locations-more', $output );
		// The delete warning still counts published posts only.
		$this->assertStringContainsString( 'embedded in 1 published post', $output );

		$location_queries = array_values( array_filter( $queries, fn( $vars ) => '"resourceId":"PLB-ABC123"' === $vars['s'] ) );
		$this->assertCount( 1, $location_queries );
		$this->assertContains( 'draft', $location_queries[0]['post_status'] );
		$this->assertSame( PayPal_Admin_Page::LOCATIONS_PER_PAGE + 1, $location_queries[0]['posts_per_page'] );
		$this->assertSame( 0, $location_queries[0]['offset'] );
	}

	/**
	 * Test the detail view shows a More button, with what the next request needs, past the first page.
	 */
	public function test_detail_view_offers_more_past_the_first_page_of_locations() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );
		add_filter(
			'posts_pre_query',
			function ( $pre, $query ) {
				return '"resourceId":"PLB-ABC123"' === $query->get( 's' ) ? $this->embedding_posts( PayPal_Admin_Page::LOCATIONS_PER_PAGE + 1 ) : array();
			},
			10,
			2
		);

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertSame( PayPal_Admin_Page::LOCATIONS_PER_PAGE, substr_count( $output, '<td>Embed ' ) );
		$this->assertMatchesRegularExpression(
			'/<button type="button" class="button" id="paypal-link-locations-more" data-resource-id="PLB-ABC123" data-page="2" data-nonce="[a-f0-9]+">More<\/button>/',
			$output
		);
	}

	/**
	 * Test the AJAX handler returns the requested page of rows and whether more follow.
	 */
	public function test_handle_locations_request_returns_the_requested_page() {
		$offsets = array();
		add_filter(
			'posts_pre_query',
			function ( $pre, $query ) use ( &$offsets ) {
				$offsets[] = $query->get( 'offset' );
				return $this->embedding_posts( PayPal_Admin_Page::LOCATIONS_PER_PAGE );
			},
			10,
			2
		);

		$response = $this->request_locations( array( 'page' => '3' ) );

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( 2 * PayPal_Admin_Page::LOCATIONS_PER_PAGE ), $offsets );
		$this->assertSame( PayPal_Admin_Page::LOCATIONS_PER_PAGE, substr_count( $response['data']['rows'], '<tr>' ) );
		$this->assertStringContainsString( '<td>Embed 0</td><td>Post</td>', $response['data']['rows'] );
		$this->assertFalse( $response['data']['has_more'] );
	}

	/**
	 * Test the AJAX handler refuses a bad nonce, a non-admin, and a malformed resource id.
	 *
	 * @dataProvider provide_rejected_locations_requests
	 *
	 * @param array  $overrides Request fields to change.
	 * @param string $message   Expected error message.
	 */
	#[DataProvider( 'provide_rejected_locations_requests' )]
	public function test_handle_locations_request_rejects_bad_requests( array $overrides, $message ) {
		add_filter( 'posts_pre_query', '__return_empty_array' );

		$response = $this->request_locations( $overrides );

		$this->assertFalse( $response['success'] );
		$this->assertSame( $message, $response['data']['message'] );
	}

	/**
	 * Requests the locations handler must refuse.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function provide_rejected_locations_requests() {
		return array(
			'bad nonce'    => array( array( '_wpnonce' => 'nope' ), 'Security check failed.' ),
			'subscriber'   => array( array( 'role' => 'subscriber' ), 'You do not have permission to view payment buttons.' ),
			'malformed id' => array( array( 'resource_id' => 'PLB-<script>' ), 'Invalid payment button.' ),
		);
	}

	/**
	 * Published posts embedding PLB-ABC123, titled "Embed 0" onwards.
	 *
	 * @param int $count How many.
	 * @return \WP_Post[]
	 */
	private function embedding_posts( $count ) {
		$posts = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$posts[] = $this->make_post( '<!-- wp:jetpack/paypal-payment-buttons {"isApiManaged":true,"resourceId":"PLB-ABC123"} /-->', 'post', 'Embed ' . $i );
		}
		return $posts;
	}

	/**
	 * Post a Button Locations page request and return the JSON response.
	 *
	 * @param array $overrides Request fields to change; 'role' swaps the admin for another user.
	 * @return array<string, mixed> Decoded response.
	 * @throws \RuntimeException When the handler throws anything but the wp_die() stand-in.
	 */
	private function request_locations( array $overrides = array() ) {
		if ( isset( $overrides['role'] ) ) {
			wp_set_current_user(
				wp_insert_user(
					array(
						'user_login' => 'locations_' . wp_generate_password( 6, false ),
						'user_pass'  => 'pw',
						'role'       => $overrides['role'],
					)
				)
			);
			unset( $overrides['role'] );
		} else {
			wp_set_current_user( $this->create_admin_user() );
		}

		$_POST    = array_merge(
			array(
				'action'      => PayPal_Admin_Page::LOCATIONS_AJAX_ACTION,
				'_wpnonce'    => wp_create_nonce( PayPal_Admin_Page::LOCATIONS_AJAX_ACTION ),
				'resource_id' => 'PLB-ABC123',
				'page'        => '1',
			),
			$overrides
		);
		$_REQUEST = $_POST;

		add_filter( 'wp_doing_ajax', '__return_true' );

		// Throw from wp_die() so wp_send_json_*() returns to the test instead of exiting.
		$expected_exception = new \RuntimeException( 'wp_die' );
		$throw_die_handler  = /** @return never */ static function () use ( $expected_exception ) {
			throw $expected_exception;
		};
		add_filter( 'wp_die_ajax_handler', $throw_die_handler, 20 );

		ob_start();
		try {
			PayPal_Admin_Page::handle_locations_request();
		} catch ( \RuntimeException $caught_exception ) {
			if ( $caught_exception !== $expected_exception ) {
				throw $caught_exception;
			}
		}
		$output = ob_get_clean();

		remove_filter( 'wp_die_ajax_handler', $throw_die_handler, 20 );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$_POST    = array();
		$_REQUEST = array();

		$response = json_decode( $output, true );
		$this->assertNotNull( $response, 'handle_locations_request did not return valid JSON. Output: ' . substr( $output, 0, 200 ) );

		return $response;
	}

	/**
	 * Test the detail view says when nothing embeds the button instead of printing an empty table.
	 */
	public function test_detail_view_says_when_nothing_embeds_the_button() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );
		add_filter( 'posts_pre_query', '__return_empty_array' );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'not used on any post or page yet', $output );
		$this->assertStringNotContainsString( 'paypal-link-locations', $output );
	}

	/**
	 * Test detail view shows adjustable quantity.
	 */
	public function test_detail_view_shows_adjustable_quantity() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$resource = $this->get_sample_resource();
		$resource['line_items'][0]['adjustable_quantity'] = array( 'maximum' => 10 );
		$this->mock_get_resource_response( $resource );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Adjustable Quantity', $output );
		$this->assertStringContainsString( '10', $output );
	}

	/**
	 * Test detail view shows variants with dimensions.
	 */
	public function test_detail_view_shows_variants() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$resource                              = $this->get_sample_resource();
		$resource['line_items'][0]['variants'] = array(
			'dimensions' => array(
				array(
					'name'    => 'Color',
					'options' => array(
						array( 'label' => 'Black' ),
						array( 'label' => 'White' ),
					),
				),
			),
		);
		$this->mock_get_resource_response( $resource );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( '<tr><th scope="row">Variants</th><td>Color: Black, White</td></tr>', $output );
	}

	/**
	 * Test detail view shows each priced option's price in the Variants row.
	 *
	 * @dataProvider provide_priced_option_resources
	 *
	 * @param array  $resource The resource PayPal returns.
	 * @param string $variants The expected Variants cell.
	 */
	#[DataProvider( 'provide_priced_option_resources' )]
	public function test_detail_view_shows_option_prices( array $resource, $variants ) {
		$output = $this->render_detail_view( $resource );

		$this->assertStringContainsString( '<tr><th scope="row">Variants</th><td>' . $variants . '</td></tr>', $output );
	}

	/**
	 * Links priced per option, each with its expected Variants cell.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function provide_priced_option_resources() {
		$markup = self::get_per_option_resource();
		$markup['line_items'][0]['variants']['dimensions'][0]['options'][0]['label'] = '<b>x</b>';

		$discounted                               = self::get_per_option_resource();
		$discounted['line_items'][0]['discounts'] = array(
			array(
				'type'  => 'FLAT',
				'value' => '1',
			),
		);

		return array(
			'dollars'                 => array( self::get_per_option_resource(), 'Size: Small $24.50, Medium $29.50, Large $34.50 | Color: Red, Blue' ),
			'yen'                     => array( self::get_per_option_yen_resource(), 'Size: Small ¥1000, Large ¥2000' ),
			'label markup'            => array( $markup, 'Size: &lt;b&gt;x&lt;/b&gt; $24.50, Medium $29.50, Large $34.50 | Color: Red, Blue' ),
			'dollars with a discount' => array( $discounted, 'Size: Small $24.50, Medium $29.50, Large $34.50 | Color: Red, Blue' ),
		);
	}

	/**
	 * Test detail view shows the handling fee in the link's currency.
	 */
	public function test_detail_view_shows_handling_in_the_link_currency() {
		$output = $this->render_detail_view( self::get_per_option_yen_resource() );

		$this->assertStringContainsString( '<tr><th scope="row">Handling</th><td>¥400</td></tr>', $output );
	}

	/**
	 * Test detail view shows the Configuration card for a link whose only setting is a handling fee or a discount.
	 *
	 * @dataProvider provide_handling_and_discounts
	 *
	 * @param string $key   The line item key PayPal returns.
	 * @param string $type  The handling or discount type.
	 * @param string $value The handling or discount value.
	 * @param string $row   The expected row.
	 */
	#[DataProvider( 'provide_handling_and_discounts' )]
	public function test_detail_view_shows_the_configuration_card_for_a_handling_or_discount_only_link( $key, $type, $value, $row ) {
		$resource                          = $this->get_sample_resource();
		$resource['line_items'][0][ $key ] = array(
			array(
				'type'  => $type,
				'value' => $value,
			),
		);

		$output = $this->render_detail_view( $resource );

		$this->assertStringContainsString( $row, $output );
	}

	/**
	 * A handling fee and discounts, each with the row it shows.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	public static function provide_handling_and_discounts() {
		return array(
			'handling'            => array( 'handling', 'FLAT', '4.00', '<tr><th scope="row">Handling</th><td>$4.00</td></tr>' ),
			'flat discount'       => array( 'discounts', 'FLAT', '1', '<tr><th scope="row">Discount</th><td>$1 discount</td></tr>' ),
			'percentage discount' => array( 'discounts', 'PERCENTAGE', '10', '<tr><th scope="row">Discount</th><td>10% discount</td></tr>' ),
		);
	}

	/**
	 * Test detail view omits the Configuration card for a blank handling or discount value.
	 *
	 * @dataProvider provide_amount_keys
	 *
	 * @param string $key The line item key PayPal returns.
	 */
	#[DataProvider( 'provide_amount_keys' )]
	public function test_detail_view_omits_configuration_card_for_a_blank_amount( $key ) {
		$resource                          = $this->get_sample_resource();
		$resource['line_items'][0][ $key ] = array(
			array(
				'type'  => 'FLAT',
				'value' => ' ',
			),
		);

		$output = $this->render_detail_view( $resource );

		$this->assertStringContainsString( '<tr><th scope="row">Product Name</th><td>Premium Widget</td></tr>', $output );
		$this->assertStringNotContainsString( 'Configuration', $output );
	}

	/**
	 * Line item keys for a handling fee and a discount.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function provide_amount_keys() {
		return array(
			'handling' => array( 'handling' ),
			'discount' => array( 'discounts' ),
		);
	}

	/**
	 * Test detail view omits the Discount row from the Configuration card of a link without a discount.
	 */
	public function test_detail_view_omits_the_discount_row_when_unset() {
		$output = $this->render_detail_view( self::get_per_option_resource() );

		$this->assertStringContainsString( '<h3>Configuration</h3>', $output );
		$this->assertStringNotContainsString( 'Discount', $output );
	}

	/**
	 * Test detail view omits configuration card when no config fields are present.
	 */
	public function test_detail_view_omits_configuration_card_when_empty() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$this->mock_get_resource_response( $this->get_sample_resource() );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'Configuration', $output );
	}

	/**
	 * Test detail view extracts payment link from HATEOAS links.
	 */
	public function test_detail_view_extracts_payment_link_from_hateoas() {
		$admin = $this->create_admin_user();
		wp_set_current_user( $admin );

		$this->set_up_connected_state();
		$resource = $this->get_sample_resource();
		unset( $resource['payment_link'] );
		$resource['links'] = array(
			array(
				'rel'  => 'self',
				'href' => 'https://api.paypal.com/v1/checkout/payment-resources/PLB-ABC123',
			),
			array(
				'rel'  => 'payment_link',
				'href' => 'https://www.paypal.com/ncp/payment/PLB-ABC123',
			),
		);
		$this->mock_get_resource_response( $resource );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = 'PLB-ABC123';

		ob_start();
		PayPal_Admin_Page::render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'paypal.com/ncp/payment/PLB-ABC123', $output );
	}

	// --- enqueue_assets ---

	/**
	 * Test enqueue_assets skips non-matching pages.
	 */
	public function test_enqueue_assets_skips_other_pages() {
		// Should not enqueue anything for unrelated pages.
		PayPal_Admin_Page::enqueue_assets( 'toplevel_page_jetpack' );
		// No assertion needed — just verifying no fatal error.
		$this->assertTrue( true );
	}

	// --- Tracks events ---

	/**
	 * The list view records a page view with the stored environment.
	 */
	public function test_render_page_records_admin_page_viewed() {
		wp_set_current_user( $this->create_admin_user() );
		$this->set_up_connected_state( 'sandbox' );
		$this->mock_get_resource_response(
			array(
				'items'       => array(),
				'total_items' => 0,
				'links'       => array(),
			)
		);

		ob_start();
		PayPal_Admin_Page::render_page();
		ob_end_clean();

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_admin_page_viewed',
					'properties' => array( 'environment' => 'sandbox' ),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * A link's detail view records only the detail event.
	 */
	public function test_detail_view_records_admin_detail_viewed() {
		$this->render_detail_view( $this->get_sample_resource(), 'sandbox' );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_admin_detail_viewed',
					'properties' => array( 'environment' => 'sandbox' ),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * A delete from the admin page records `admin` as the source.
	 */
	public function test_handle_actions_delete_records_button_deleted() {
		$this->delete_through_admin( 204 );

		$this->assertSame(
			array(
				array(
					'event_name' => 'jetpack_paypal_button_deleted',
					'properties' => array(
						'environment'  => 'sandbox',
						'source'       => 'admin',
						'already_gone' => false,
					),
				),
			),
			$this->recorded_events()
		);
	}

	/**
	 * The admin page shows a 404 on delete as an error and skips the event.
	 */
	public function test_handle_actions_delete_skips_the_event_on_404() {
		$this->delete_through_admin( 404 );

		$this->assertSame( 'error', get_transient( 'paypal_admin_notice_' . get_current_user_id() )['type'] );
		$this->assertSame( array(), $this->recorded_events() );
	}

	// --- Helpers ---

	/**
	 * Delete a link through handle_actions() as an admin, with PayPal responding to the DELETE with $status,
	 * and assert it redirects back to the list.
	 *
	 * @param int $status HTTP status of PayPal's response.
	 */
	private function delete_through_admin( $status ) {
		wp_set_current_user( $this->create_admin_user() );
		$this->set_up_connected_state( 'sandbox' );

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $status ) {
				if ( false !== strpos( $url, '/v1/oauth2/token' ) ) {
					return $preempt;
				}
				return array(
					'response' => array(
						'code'    => $status,
						'message' => '',
					),
					'body'     => 204 === $status ? '' : wp_json_encode( array( 'name' => 'RESOURCE_NOT_FOUND' ), JSON_UNESCAPED_SLASHES ),
				);
			},
			10,
			3
		);

		// The nonce is per user, so it's made after the user is set.
		$_GET = array(
			'page'        => PayPal_Admin_Page::PAGE_SLUG,
			'action'      => 'delete',
			'resource_id' => 'PLB-ABC123',
			'_wpnonce'    => wp_create_nonce( 'delete_payment_link_PLB-ABC123' ),
		);

		// Throw the redirect target to skip the `exit` after the redirect.
		$redirect = /** @return never */ function ( $location ) {
			throw new \RuntimeException( (string) $location );
		};
		add_filter( 'wp_redirect', $redirect );

		try {
			PayPal_Admin_Page::handle_actions();
			$location = '';
		} catch ( \RuntimeException $e ) {
			$location = $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}

		$this->assertSame( admin_url( 'admin.php?page=' . PayPal_Admin_Page::PAGE_SLUG ), $location, 'handle_actions() did not redirect.' );
	}

	/**
	 * Create an admin user for testing.
	 *
	 * @return int User ID.
	 */
	private function create_admin_user() {
		$user_id = username_exists( 'testadmin_admin_page' );
		if ( $user_id ) {
			return $user_id;
		}

		return wp_insert_user(
			array(
				'user_login' => 'testadmin_admin_page',
				'user_pass'  => wp_generate_password(),
				'role'       => 'administrator',
			)
		);
	}

	/**
	 * Set up a connected PayPal state with a cached token.
	 *
	 * @param string $environment `sandbox` or `production`.
	 */
	private function set_up_connected_state( $environment = 'production' ) {
		PayPal_OAuth::store_credentials( 'test_client_id', 'test_client_secret' );
		PayPal_OAuth::set_environment( $environment );
		set_transient( PayPal_OAuth::TOKEN_TRANSIENT_KEY, PayPal_OAuth::encrypt( 'fake_access_token' ), 3600 );
	}

	/**
	 * Render the detail view for a resource as an admin.
	 *
	 * @param array  $resource    The resource PayPal returns.
	 * @param string $environment `sandbox` or `production`.
	 * @return string The page HTML.
	 */
	private function render_detail_view( $resource, $environment = 'production' ) {
		wp_set_current_user( $this->create_admin_user() );
		$this->set_up_connected_state( $environment );
		$this->mock_get_resource_response( $resource );

		$_GET['action']      = 'view';
		$_GET['resource_id'] = $resource['id'];

		ob_start();
		PayPal_Admin_Page::render_page();
		return ob_get_clean();
	}

	/**
	 * Get a sample payment resource for testing.
	 *
	 * @return array
	 */
	private function get_sample_resource() {
		return array(
			'id'               => 'PLB-ABC123',
			'type'             => 'BUY_NOW',
			'integration_mode' => 'LINK',
			'reusable'         => 'MULTIPLE',
			'status'           => 'ACTIVE',
			'create_time'      => '2026-03-15T10:00:00Z',
			'payment_link'     => 'https://www.paypal.com/ncp/payment/PLB-ABC123',
			'line_items'       => array(
				array(
					'name'        => 'Premium Widget',
					'unit_amount' => array(
						'currency_code' => 'USD',
						'value'         => '29.99',
					),
				),
			),
		);
	}
}
