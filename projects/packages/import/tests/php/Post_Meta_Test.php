<?php
/**
 * Tests for importing post meta.
 *
 * @package automattic/jetpack-import
 */

namespace Automattic\Jetpack\Import\Endpoints;

use Automattic\Jetpack\Sync\Settings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;
use WP_REST_Request;

/**
 * Post meta import tests.
 *
 * @covers \Automattic\Jetpack\Import\Endpoints\Post
 */
#[CoversClass( Post::class )]
class Post_Meta_Test extends BaseTestCase {

	/**
	 * The imported post.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Log in an administrator and create the post that meta is imported into.
	 */
	public function set_up() {
		parent::set_up();

		$user_id = wp_insert_user(
			array(
				'user_login' => 'importer',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		$this->post_id = wp_insert_post(
			array(
				'post_title'  => 'Imported',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Remove the capability filter.
	 */
	public function tear_down() {
		remove_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ) );
		remove_filter( 'theme_post_templates', array( $this, 'add_theme_template' ) );
		parent::tear_down();
	}

	/**
	 * Remove `unfiltered_html`, as on a multisite sub-site or with DISALLOW_UNFILTERED_HTML.
	 *
	 * @param string[] $caps Primitive capabilities.
	 * @param string   $cap  Capability being checked.
	 * @return string[]
	 */
	public function deny_unfiltered_html( $caps, $cap ) {
		return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
	}

	/**
	 * Add a page template to the theme.
	 *
	 * @param string[] $templates Template names, keyed by file.
	 * @return string[]
	 */
	public function add_theme_template( $templates ) {
		return array_merge( $templates, array( 'full-width.php' => 'Full Width' ) );
	}

	/**
	 * Import the given meta into the test post.
	 *
	 * @param array $meta Meta keys and values, as the request sends them.
	 */
	private function import_meta( $meta ) {
		$request = new WP_REST_Request( 'POST', '/jetpack/v4/import/posts' );
		$request->set_param( 'meta', $meta );

		( new Post() )->process_post_meta( $this->post_id, $request );
	}

	/**
	 * Protected keys.
	 *
	 * @return array
	 */
	public static function provide_protected_keys() {
		return array(
			'oEmbed cache' => array( '_oembed_0123456789abcdef' ),
			'slashed key'  => array( '\\_oembed_0123456789abcdef' ),
		);
	}

	/**
	 * A user without unfiltered_html can't write protected meta.
	 *
	 * @dataProvider provide_protected_keys
	 * @param string $key Protected meta key.
	 */
	#[DataProvider( 'provide_protected_keys' )]
	public function test_protected_meta_is_skipped_without_unfiltered_html( $key ) {
		add_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10, 2 );

		$this->import_meta( array( $key => '<b>x</b>' ) );

		$this->assertSame( array(), get_post_meta( $this->post_id, wp_unslash( $key ), false ) );
	}

	/**
	 * Values a user without unfiltered_html imports are run through kses.
	 *
	 * @dataProvider provide_unsafe_values
	 * @param mixed $value    Imported value.
	 * @param mixed $expected Stored value.
	 */
	#[DataProvider( 'provide_unsafe_values' )]
	public function test_meta_values_are_kses_filtered_without_unfiltered_html( $value, $expected ) {
		add_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10, 2 );

		$this->import_meta( array( 'subtitle' => $value ) );

		$this->assertSame( $expected, get_post_meta( $this->post_id, 'subtitle', true ) );
	}

	/**
	 * Unsafe values and what kses leaves of them.
	 *
	 * @return array
	 */
	public static function provide_unsafe_values() {
		return array(
			'string'           => array( '<img src="x" onerror="alert(1)">', '<img src="x">' ),
			'serialized array' => array( serialize( array( 'a' => '<img src="x" onerror="alert(1)">' ) ), array( 'a' => '<img src="x">' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			'non-string kept'  => array( 42, 42 ),
			'backslashes kept' => array( 'C:\\path', 'C:\\path' ),
		);
	}

	/**
	 * A user without unfiltered_html keeps a page template only if the theme has it.
	 *
	 * @dataProvider provide_page_templates
	 * @param string $template Imported template.
	 * @param string $expected Stored template.
	 */
	#[DataProvider( 'provide_page_templates' )]
	public function test_page_template_is_validated_without_unfiltered_html( $template, $expected ) {
		add_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10, 2 );
		add_filter( 'theme_post_templates', array( $this, 'add_theme_template' ) );

		$this->import_meta( array( '_wp_page_template' => $template ) );

		$this->assertSame( $expected, get_post_meta( $this->post_id, '_wp_page_template', true ) );
	}

	/**
	 * Imported templates and what is stored.
	 *
	 * @return array
	 */
	public static function provide_page_templates() {
		return array(
			'theme template'   => array( 'full-width.php', 'full-width.php' ),
			'default'          => array( 'default', 'default' ),
			'unknown template' => array( '../wp-config.php', '' ),
			'not a string'     => array( array( 'full-width.php' ), '' ),
		);
	}

	/**
	 * A user with unfiltered_html keeps the WXR importer's behavior.
	 */
	public function test_unfiltered_html_user_imports_meta_as_sent() {
		$this->import_meta(
			array(
				'_wp_page_template' => 'full-width.php',
				'subtitle'          => '<img src="x" onerror="alert(1)">',
				'path'              => 'C:\\temp',
			)
		);

		$this->assertSame( 'full-width.php', get_post_meta( $this->post_id, '_wp_page_template', true ) );
		$this->assertSame( '<img src="x" onerror="alert(1)">', get_post_meta( $this->post_id, 'subtitle', true ) );
		$this->assertSame( 'C:\\temp', get_post_meta( $this->post_id, 'path', true ) );
	}

	/**
	 * Only accepted keys are added to Sync's post meta whitelist.
	 */
	public function test_skipped_keys_are_not_added_to_sync_whitelist() {
		add_filter( 'map_meta_cap', array( $this, 'deny_unfiltered_html' ), 10, 2 );

		$this->import_meta(
			array(
				'_some_plugin_setting' => 'x',
				'subtitle'             => 'y',
			)
		);

		$whitelist = Settings::get_setting( 'post_meta_whitelist' );
		$this->assertContains( 'subtitle', $whitelist );
		$this->assertNotContains( '_some_plugin_setting', $whitelist );
	}
}
