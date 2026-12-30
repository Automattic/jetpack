<?php
/**
 * Test file for Automattic\Jetpack\Sync\Modules\Meta
 *
 * @package automattic/jetpack-sync
 */

namespace Automattic\Jetpack\Sync;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Class Meta_Module_Test
 *
 * @covers Automattic\Jetpack\Sync\Modules\Meta
 */
#[CoversClass( Modules\Meta::class )]
class Meta_Module_Test extends BaseTestCase {

	/**
	 * The database object swapped out for the test.
	 *
	 * @var \wpdb
	 */
	private $original_wpdb;

	/**
	 * The stand-in database: answers every meta query with one row per key in `row_keys` and records it.
	 *
	 * @var object
	 */
	private $db;

	/**
	 * Swap in a database that answers every meta query with fixed rows.
	 */
	protected function setUp(): void {
		parent::setUp();
		global $wpdb;

		$this->original_wpdb = $wpdb;

		$stub = new class() extends \Db_Less_Wpdb {
			/**
			 * Queries received.
			 *
			 * @var string[]
			 */
			public $seen = array();

			/**
			 * Meta keys of the rows every meta query is answered with.
			 *
			 * @var string[]
			 */
			public $row_keys = array();

			/**
			 * Record each meta query and answer it with one row per key.
			 *
			 * @param string $query  SQL query.
			 * @param string $output Output type.
			 * @return array
			 */
			public function get_results( $query = null, $output = OBJECT ) {
				if ( ! preg_match( '/^SELECT \* FROM \S*meta WHERE /', (string) $query ) ) {
					return parent::get_results( $query, $output );
				}
				$this->seen[] = (string) $query;
				$rows         = array();
				foreach ( $this->row_keys as $key ) {
					$rows[] = array(
						'meta_id'       => '7',
						'post_id'       => '5',
						'comment_id'    => '5',
						'term_id'       => '5',
						'user_id'       => '5',
						'site_id'       => '5',
						'blog_id'       => '5',
						'order_item_id' => '5',
						'meta_key'      => $key,
						'meta_value'    => 'some value',
					);
				}
				return $rows;
			}
		};

		foreach ( get_object_vars( $wpdb ) as $name => $value ) {
			$stub->$name = $value;
		}
		// The network tables only exist on multisite; pretend this is one.
		$stub->sitemeta = 'wp_sitemeta';
		$stub->blogmeta = 'wp_blogmeta';
		// WooCommerce registers this one.
		$stub->order_itemmeta = 'wp_woocommerce_order_itemmeta';

		$this->db = $stub;
		$wpdb     = $stub; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Put the real database object back.
	 */
	protected function tearDown(): void {
		global $wpdb;
		$wpdb = $this->original_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Lookups that must return nothing: meta kept outside the current site, and keys Sync doesn't send.
	 *
	 * @return array[]
	 */
	public static function refused_lookups() {
		return array(
			'user meta'               => array( 'user', 'some_key' ),
			'site meta'               => array( 'site', 'some_key' ),
			'blog meta'               => array( 'blog', 'some_key' ),
			'unlisted post key'       => array( 'post', 'some_key' ),
			'unlisted comment key'    => array( 'comment', 'some_key' ),
			'unlisted order item key' => array( 'order_item', 'some_key' ),
		);
	}

	/**
	 * Lookups Sync relies on: the current site's own content, with keys Sync sends.
	 *
	 * @return array[]
	 */
	public static function served_lookups() {
		return array(
			'post'       => array( 'post', '_thumbnail_id' ),
			'comment'    => array( 'comment', 'hc_avatar' ),
			'term'       => array( 'term', 'some_key' ),
			'order_item' => array( 'order_item', '_product_id' ),
		);
	}

	/**
	 * Refused lookups return nothing and never reach the database.
	 *
	 * @dataProvider refused_lookups
	 *
	 * @param string $object_type Meta type.
	 * @param string $meta_key    Meta key.
	 */
	#[DataProvider( 'refused_lookups' )]
	public function test_refused_lookup_returns_nothing( $object_type, $meta_key ) {
		$this->db->row_keys = array( $meta_key );
		$module             = new Modules\Meta();
		$config             = array(
			array(
				'id'       => 5,
				'meta_key' => $meta_key,
			),
		);

		$this->assertSame( array(), $module->get_objects_by_id( $object_type, $config ) );
		$this->assertNull( $module->get_object_by_id( $object_type, 5, $meta_key ) );
		$this->assertSame( array(), $this->db->seen );
	}

	/**
	 * Meta of the current site's own content is still returned.
	 *
	 * @dataProvider served_lookups
	 *
	 * @param string $object_type Meta type.
	 * @param string $meta_key    Meta key.
	 */
	#[DataProvider( 'served_lookups' )]
	public function test_site_meta_is_returned( $object_type, $meta_key ) {
		$this->db->row_keys = array( $meta_key );
		$module             = new Modules\Meta();
		$config             = array(
			array(
				'id'       => 5,
				'meta_key' => $meta_key,
			),
		);

		$expected = array(
			array(
				'meta_type'  => $object_type,
				'meta_id'    => '7',
				'meta_key'   => $meta_key,
				'meta_value' => 'some value',
				'object_id'  => '5',
			),
		);

		$this->assertSame( array( '5-' . $meta_key => $expected ), $module->get_objects_by_id( $object_type, $config ) );
		$this->assertSame( $expected, $module->get_object_by_id( $object_type, 5, $meta_key ) );
	}

	/**
	 * Stored keys the database can match on a listed key, but that aren't on the list themselves.
	 *
	 * @return array[]
	 */
	public static function unlisted_stored_keys() {
		return array(
			'post key in another case'       => array( 'post', '_thumbnail_id', '_THUMBNAIL_ID' ),
			'post key with a trailing space' => array( 'post', '_thumbnail_id', '_thumbnail_id ' ),
			'comment key in another case'    => array( 'comment', 'hc_avatar', 'HC_AVATAR' ),
			'order item key in another case' => array( 'order_item', '_product_id', '_PRODUCT_ID' ),
		);
	}

	/**
	 * Every key in a bulk lookup's response is on the list, whatever the database matched.
	 *
	 * @dataProvider unlisted_stored_keys
	 *
	 * @param string $object_type   Meta type.
	 * @param string $requested_key Listed key the lookup asks for.
	 * @param string $stored_key    Unlisted key the database also returns.
	 */
	#[DataProvider( 'unlisted_stored_keys' )]
	public function test_unlisted_stored_key_is_not_returned( $object_type, $requested_key, $stored_key ) {
		$this->db->row_keys = array( $requested_key, $stored_key );
		$module             = new Modules\Meta();
		$config             = array(
			array(
				'id'       => 5,
				'meta_key' => $requested_key,
			),
		);

		$this->assertSame( array( '5-' . $requested_key ), array_keys( $module->get_objects_by_id( $object_type, $config ) ) );
	}

	/**
	 * The object endpoint returns nothing for meta kept outside the current site.
	 */
	public function test_object_endpoint_returns_no_network_meta() {
		global $wp_rest_server;
		$this->db->row_keys = array( 'some_key' );
		$wp_rest_server     = new WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Main::configure();
		do_action( 'rest_api_init' );

		$user_id = wp_insert_user(
			array(
				'user_login' => 'site_admin',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		$request = new WP_REST_Request( 'POST', '/jetpack/v4/sync/object' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode( // phpcs:ignore Jetpack.Functions.JsonEncodeFlags.Missing -- test request body.
				array(
					'module_name' => 'meta',
					'object_type' => 'user',
					'object_ids'  => array(
						array(
							'id'       => 5,
							'meta_key' => 'some_key',
						),
					),
				)
			)
		);

		$response = $wp_rest_server->dispatch( $request );
		$data     = $response->get_data();
		$codec    = Sender::get_instance()->get_codec();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $codec->decode( $data['objects'] ) );
		$this->assertSame( array(), $this->db->seen );
	}
}
