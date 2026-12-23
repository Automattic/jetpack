<?php
/**
 * Tests for the plugins/new and themes/new JSON API endpoints.
 *
 * @package automattic/jetpack
 *
 * @phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'class.json-api.php';
require_once JETPACK__PLUGIN_DIR . 'class.json-api-endpoints.php';

/**
 * Tests for the plugins/new and themes/new JSON API endpoints.
 *
 * @covers \Jetpack_JSON_API_Plugins_New_Endpoint
 * @covers \Jetpack_JSON_API_Themes_New_Endpoint
 */
#[CoversClass( Jetpack_JSON_API_Plugins_New_Endpoint::class )]
#[CoversClass( Jetpack_JSON_API_Themes_New_Endpoint::class )]
class Jetpack_Json_Api_New_Endpoints_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const FIXTURE_SLUG = 'jetpack-folder-exists-fixture';

	/**
	 * A user without install_plugins / install_themes.
	 *
	 * @var int
	 */
	private static $author_id;

	/**
	 * The victim whose attachment must survive.
	 *
	 * @var int
	 */
	private static $admin_id;

	public static function wpSetUpBeforeClass( $factory ) {
		self::$author_id = $factory->user->create( array( 'role' => 'author' ) );
		self::$admin_id  = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	public function set_up() {
		parent::set_up();
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['HTTP_HOST']      = '127.0.0.1';
		$_SERVER['REQUEST_URI']    = '/';
		wp_set_current_user( self::$author_id );
	}

	public function tear_down() {
		$this->remove_fixture_plugin();
		parent::tear_down();
	}

	/**
	 * The duplicate-upload test installs for real, so the plugin has to go before
	 * the next test calls get_plugins() and finds a plugin nothing else installed.
	 */
	private function remove_fixture_plugin() {
		foreach ( (array) glob( WP_PLUGIN_DIR . '/[Jj]etpack-[Ff]older-[Ee]xists-[Ff]ixture*' ) as $dir ) {
			if ( is_link( $dir ) ) {
				unlink( $dir );
				continue;
			}
			foreach ( (array) glob( $dir . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( $dir );
		}
		wp_clean_plugins_cache( false );
	}

	/**
	 * Invoke the protected validate_call() method directly, so the
	 * capability-failure cleanup path can be exercised without bootstrapping
	 * the full API dispatcher.
	 *
	 * @param object $endpoint   Endpoint instance.
	 * @param string $capability Capability to pass to validate_call.
	 * @return bool|WP_Error
	 */
	private function invoke_validate_call( $endpoint, $capability ) {
		$class  = new ReflectionClass( $endpoint );
		$method = $class->getMethod( 'validate_call' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		return $method->invoke( $endpoint, 0, $capability, true );
	}

	private function create_attachment( $author_id ) {
		return self::factory()->attachment->create_object(
			array(
				'file'           => 'test-package.zip',
				'post_parent'    => 0,
				'post_mime_type' => 'application/zip',
				'post_type'      => 'attachment',
				'post_author'    => $author_id,
			)
		);
	}

	private function endpoint_args() {
		return array(
			'description'    => '',
			'group'          => '__do_not_document',
			'stat'           => 'test',
			'method'         => 'POST',
			'path'           => '/sites/%s/plugins/new',
			'path_labels'    => array( '$site' => '(int|string) Site' ),
			'request_format' => array( 'zip' => '(array)' ),
		);
	}

	/**
	 * The capability-failure cleanup must only remove an attachment the caller owns.
	 */
	public function test_plugins_new_does_not_delete_another_users_attachment_on_cap_failure() {
		$attachment_id = $this->create_attachment( self::$admin_id );
		$endpoint      = new Jetpack_JSON_API_Plugins_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => $attachment_id ) ) )
		);

		$result = $this->invoke_validate_call( $endpoint, 'install_plugins' );

		$this->assertInstanceOf( WP_Error::class, $result, 'An Author must fail the install_plugins check.' );
		$this->assertNotNull( get_post( $attachment_id ), "Another user's attachment must survive a failed capability check." );
	}

	public function test_themes_new_does_not_delete_another_users_attachment_on_cap_failure() {
		$attachment_id = $this->create_attachment( self::$admin_id );
		$endpoint      = new Jetpack_JSON_API_Themes_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => $attachment_id ) ) )
		);

		$result = $this->invoke_validate_call( $endpoint, 'install_themes' );

		$this->assertInstanceOf( WP_Error::class, $result, 'An Author must fail the install_themes check.' );
		$this->assertNotNull( get_post( $attachment_id ), "Another user's attachment must survive a failed capability check." );
	}

	/**
	 * The legitimate behavior must be unchanged: a caller's own upload is still
	 * cleaned up when their capability check fails.
	 */
	public function test_plugins_new_still_deletes_own_attachment_on_cap_failure() {
		$attachment_id = $this->create_attachment( self::$author_id );
		$endpoint      = new Jetpack_JSON_API_Plugins_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => $attachment_id ) ) )
		);

		$result = $this->invoke_validate_call( $endpoint, 'install_plugins' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertNull( get_post( $attachment_id ), "The caller's own upload should still be cleaned up." );
	}

	public function test_themes_new_still_deletes_own_attachment_on_cap_failure() {
		$attachment_id = $this->create_attachment( self::$author_id );
		$endpoint      = new Jetpack_JSON_API_Themes_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => $attachment_id ) ) )
		);

		$result = $this->invoke_validate_call( $endpoint, 'install_themes' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertNull( get_post( $attachment_id ), "The caller's own upload should still be cleaned up." );
	}

	/**
	 * A non-attachment post ID must not be deleted either.
	 */
	public function test_plugins_new_does_not_delete_non_attachment_post() {
		$post_id  = self::factory()->post->create( array( 'post_author' => self::$author_id ) );
		$endpoint = new Jetpack_JSON_API_Plugins_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => $post_id ) ) )
		);

		$result = $this->invoke_validate_call( $endpoint, 'install_plugins' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertNotNull( get_post( $post_id ), 'A non-attachment post must never be deleted by the cleanup path.' );
	}

	/**
	 * A non-scalar id must be skipped rather than cast to int.
	 */
	public function test_plugins_new_ignores_non_scalar_attachment_id() {
		$attachment_id = $this->create_attachment( self::$admin_id );
		$endpoint      = new Jetpack_JSON_API_Plugins_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => array( $attachment_id ) ) ) )
		);

		$result = $this->invoke_validate_call( $endpoint, 'install_plugins' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertNotNull( get_post( $attachment_id ), 'A non-scalar id must not be cast and deleted.' );
	}

	/**
	 * The caller still receives the capability error. Only Replace short-circuits
	 * to an ownership error.
	 */
	public function test_plugins_new_returns_capability_error_not_ownership_error() {
		$attachment_id = $this->create_attachment( self::$admin_id );
		$endpoint      = new Jetpack_JSON_API_Plugins_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => $attachment_id ) ) )
		);

		$result = $this->invoke_validate_call( $endpoint, 'install_plugins' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'unauthorized', $result->get_error_code() );
		$this->assertStringContainsString( 'install_plugins', $result->get_error_message() );
	}

	/**
	 * Write a zip holding one plugin folder and register it as an attachment.
	 *
	 * @param string $slug    Plugin folder and file name.
	 * @param string $version Version header, or '' to leave it out.
	 * @return int Attachment ID.
	 */
	private function create_plugin_zip_attachment( $slug, $version ) {
		$zip_path = get_temp_dir() . uniqid( $slug . '-', true ) . '.zip';
		$zip      = new ZipArchive();
		$zip->open( $zip_path, ZipArchive::CREATE );
		$zip->addFromString(
			"$slug/$slug.php",
			"<?php\n/**\n * Plugin Name: Folder Exists Fixture\n" . ( '' === $version ? '' : " * Version: $version\n" ) . " */\n"
		);
		$zip->close();

		return self::factory()->attachment->create_object(
			array(
				'file'           => $zip_path,
				'post_parent'    => 0,
				'post_mime_type' => 'application/zip',
				'post_type'      => 'attachment',
				'post_author'    => self::$author_id,
			)
		);
	}

	private function install_plugin_zip( $slug, $version = '1.2.3' ) {
		$endpoint = new Jetpack_JSON_API_Plugins_New_Endpoint_Test_Stub(
			$this->endpoint_args(),
			array( 'zip' => array( array( 'id' => $this->create_plugin_zip_attachment( $slug, $version ) ) ) )
		);

		// Sync accumulates installs for the whole request and never clears them, so
		// its listener has to be muted or this fixture shows up in the install events
		// later tests assert on.
		$sync_plugins = \Automattic\Jetpack\Sync\Modules::get_module( 'plugins' );
		$listener     = array( $sync_plugins, 'on_upgrader_completion' );
		$was_hooked   = remove_action( 'upgrader_process_complete', $listener, 10 );

		$result = $endpoint->install();

		if ( $was_hooked ) {
			add_action( 'upgrader_process_complete', $listener, 10, 2 );
		}

		return $result;
	}

	/**
	 * @param string $folder Plugin folder in the zip.
	 * @dataProvider provide_replaceable_folders
	 */
	#[DataProvider( 'provide_replaceable_folders' )]
	public function test_duplicate_upload_identifies_the_installed_plugin( $folder ) {
		$this->assertTrue( $this->install_plugin_zip( $folder, '1.2.3' ), 'The first upload should install.' );

		$error = $this->install_plugin_zip( $folder, '2.0.0' );

		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( array( 'folder_exists' ), $error->get_error_codes() );

		$serialized = WPCOM_JSON_API::serializable_error( $error );
		$this->assertSame( 400, $serialized['status_code'] );
		$this->assertSame( 'folder_exists', $serialized['errors']['error'] );
		$this->assertSame(
			array(
				'plugin_slug'       => self::FIXTURE_SLUG,
				'plugin_version'    => '2.0.0',
				'installed_version' => '1.2.3',
			),
			$serialized['errors']['data']
		);
	}

	public static function provide_replaceable_folders() {
		return array(
			'lowercase folder'  => array( self::FIXTURE_SLUG ),
			'mixed-case folder' => array( 'Jetpack-Folder-Exists-Fixture' ),
		);
	}

	public function test_duplicate_upload_omits_missing_versions() {
		$this->assertTrue( $this->install_plugin_zip( self::FIXTURE_SLUG, '' ), 'The first upload should install.' );

		$error = $this->install_plugin_zip( self::FIXTURE_SLUG, '' );

		$this->assertSame( array( 'plugin_slug' => self::FIXTURE_SLUG ), $error->get_error_data( 'additional_data' ) );
	}

	public function test_duplicate_upload_does_not_identify_a_symlinked_plugin() {
		$this->assertTrue( $this->install_plugin_zip( self::FIXTURE_SLUG . '-target' ), 'The link target should install.' );
		symlink( WP_PLUGIN_DIR . '/' . self::FIXTURE_SLUG . '-target', WP_PLUGIN_DIR . '/' . self::FIXTURE_SLUG );
		wp_clean_plugins_cache( false );

		$this->assert_not_replaceable( $this->install_plugin_zip( self::FIXTURE_SLUG ) );
	}

	public function test_duplicate_upload_does_not_identify_a_folder_without_a_plugin() {
		mkdir( WP_PLUGIN_DIR . '/' . self::FIXTURE_SLUG );
		file_put_contents( WP_PLUGIN_DIR . '/' . self::FIXTURE_SLUG . '/leftover.txt', 'leftover' );

		$this->assert_not_replaceable( $this->install_plugin_zip( self::FIXTURE_SLUG ) );
	}

	public function test_duplicate_upload_does_not_identify_a_slug_the_replace_endpoint_rejects() {
		$this->assertTrue( $this->install_plugin_zip( self::FIXTURE_SLUG . '.old' ), 'The first upload should install.' );

		$this->assert_not_replaceable( $this->install_plugin_zip( self::FIXTURE_SLUG . '.old' ) );
	}

	private function assert_not_replaceable( $error ) {
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'folder_exists', $error->get_error_code() );
		$this->assertNull( $error->get_error_data( 'additional_data' ) );
	}
}

/**
 * Test stub that stubs input() to return a fixed payload, avoiding the need to
 * bootstrap a full API request.
 *
 * @phan-constructor-used-for-side-effects
 */
class Jetpack_JSON_API_Plugins_New_Endpoint_Test_Stub extends Jetpack_JSON_API_Plugins_New_Endpoint {
	private $stub_input;

	public function __construct( $args, $input ) {
		parent::__construct( $args );
		$this->stub_input = $input;
	}

	public function input( $return_default_values = true, $cast_and_filter = true ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return $this->stub_input;
	}
}

/**
 * @phan-constructor-used-for-side-effects
 */
class Jetpack_JSON_API_Themes_New_Endpoint_Test_Stub extends Jetpack_JSON_API_Themes_New_Endpoint {
	private $stub_input;

	public function __construct( $args, $input ) {
		parent::__construct( $args );
		$this->stub_input = $input;
	}

	public function input( $return_default_values = true, $cast_and_filter = true ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return $this->stub_input;
	}
}
