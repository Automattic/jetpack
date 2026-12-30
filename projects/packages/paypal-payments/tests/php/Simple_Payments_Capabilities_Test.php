<?php
/**
 * Tests for per-post ownership checks on Simple Payments products and orders.
 *
 * @package automattic/jetpack-paypal-payments
 */

namespace Automattic\Jetpack\Paypal_Payments;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * @covers \Automattic\Jetpack\Paypal_Payments\Simple_Payments
 */
#[CoversClass( Simple_Payments::class )]
class Simple_Payments_Capabilities_Test extends BaseTestCase {

	/**
	 * Register the post types and the ownership filter.
	 */
	protected function setUp(): void {
		parent::setUp();
		Simple_Payments::get_instance()->init_hook_action();
	}

	/**
	 * Clean up after each test.
	 */
	protected function tearDown(): void {
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function post_type_provider() {
		return array(
			'product' => array( 'jp_pay_product' ),
			'order'   => array( 'jp_pay_order' ),
		);
	}

	/**
	 * Create a user with the given role.
	 *
	 * @param string $role Role name.
	 * @return int User ID.
	 */
	private function create_user( $role ) {
		return wp_insert_user(
			array(
				'user_login' => $role,
				'user_pass'  => wp_generate_password(),
				'user_email' => $role . '@example.com',
				'role'       => $role,
			)
		);
	}

	/**
	 * Create a published post of the given type.
	 *
	 * @param string $post_type Post type.
	 * @param int    $author_id Author ID.
	 * @return int Post ID.
	 */
	private function create_post( $post_type, $author_id ) {
		return wp_insert_post(
			array(
				'post_title'  => 'Test',
				'post_status' => 'publish',
				'post_type'   => $post_type,
				'post_author' => $author_id,
			)
		);
	}

	/**
	 * Authors and contributors can't edit or delete a post someone else owns.
	 *
	 * @param string $post_type Post type under test.
	 * @dataProvider post_type_provider
	 */
	#[DataProvider( 'post_type_provider' )]
	public function test_non_owner_without_others_caps_cannot_edit_or_delete( $post_type ) {
		$post_id = $this->create_post( $post_type, $this->create_user( 'administrator' ) );

		foreach ( array( 'author', 'contributor' ) as $role ) {
			wp_set_current_user( $this->create_user( $role ) );
			$this->assertFalse( current_user_can( 'edit_post', $post_id ), $role );
			$this->assertFalse( current_user_can( 'edit_post', get_post( $post_id ) ), $role );
			$this->assertFalse( current_user_can( 'delete_post', $post_id ), $role );
			$this->assertFalse( current_user_can( 'edit_post_meta', $post_id, 'spay_email' ), $role );
		}
	}

	/**
	 * The owner keeps access to their own post, and editors and administrators to everyone's.
	 *
	 * @param string $post_type Post type under test.
	 * @dataProvider post_type_provider
	 */
	#[DataProvider( 'post_type_provider' )]
	public function test_owner_editor_and_admin_keep_access( $post_type ) {
		$author_id = $this->create_user( 'author' );
		$post_id   = $this->create_post( $post_type, $author_id );

		foreach ( array( $author_id, $this->create_user( 'editor' ), $this->create_user( 'administrator' ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			$this->assertTrue( current_user_can( 'edit_post', $post_id ), (string) $user_id );
			$this->assertTrue( current_user_can( 'delete_post', $post_id ), (string) $user_id );
		}
	}

	/**
	 * Registering the post types leaves type-level checks unchanged.
	 */
	public function test_type_level_caps_unchanged() {
		wp_set_current_user( $this->create_user( 'contributor' ) );
		$this->assertTrue( current_user_can( 'edit_posts' ) );

		wp_set_current_user( $this->create_user( 'author' ) );
		$product_type = get_post_type_object( 'jp_pay_product' );
		$this->assertTrue( current_user_can( $product_type->cap->create_posts ) );
	}
}
