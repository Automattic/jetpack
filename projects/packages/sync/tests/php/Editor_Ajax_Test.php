<?php

namespace Automattic\Jetpack\Sync;

use Automattic\Jetpack\Sync\Modules\Plugins;
use Automattic\Jetpack\Sync\Modules\Themes;
use WorDBless\BaseTestCase;

/**
 * Tests for the plugin and theme editor AJAX hooks of the Sync Plugins and Themes modules.
 *
 * They run before core's wp_edit_theme_plugin_file(), which reads the file as its rollback copy,
 * so they must not change the file.
 *
 * @package automattic/jetpack-sync
 */
class Editor_Ajax_Test extends BaseTestCase {

	const PLUGIN_FILE = 'sync-editor-test/sync-editor-test.php';
	const THEME_SLUG  = 'sync-editor-test-theme';

	/**
	 * WP_CONTENT_DIR without '..' segments (WorDBless defines it relative to its own folder, and
	 * wp_mkdir_p() refuses paths with '../').
	 *
	 * @var string
	 */
	private $content_dir;

	/**
	 * Theme roots for the test theme, under the system temp dir: WorDBless defines WP_CONTENT_DIR
	 * with '..' segments, which core's validate_file() rejects, and registers no theme root. Core
	 * looks a theme up across registered roots only when there is more than one, so the second
	 * root stays empty.
	 *
	 * @var string[]
	 */
	private $theme_roots;

	/**
	 * Original file contents, by path.
	 *
	 * @var string[]
	 */
	private $contents = array();

	/**
	 * Create an administrator and a small plugin and theme to edit.
	 */
	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$user_id = wp_insert_user(
			array(
				'user_login' => 'sync_editor_admin',
				'user_pass'  => 'pass',
				'role'       => 'administrator',
			)
		);
		wp_set_current_user( $user_id );

		$this->content_dir = realpath( WP_CONTENT_DIR );

		$plugin_path = $this->content_dir . '/plugins/' . self::PLUGIN_FILE;
		wp_mkdir_p( dirname( $plugin_path ) );
		$this->contents[ $plugin_path ] = "<?php\n/* Plugin Name: Sync Editor Test */\n";
		file_put_contents( $plugin_path, $this->contents[ $plugin_path ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		wp_clean_plugins_cache( false );

		$base              = untrailingslashit( get_temp_dir() ) . '/jetpack-sync-editor-test';
		$this->theme_roots = array( $base . '/themes', $base . '/themes-empty' );
		wp_mkdir_p( $this->theme_roots[1] );
		$theme_dir = $this->theme_roots[0] . '/' . self::THEME_SLUG;
		wp_mkdir_p( $theme_dir );
		$this->contents[ $theme_dir . '/style.css' ] = "/*\nTheme Name: Sync Editor Test Theme\n*/\n";
		$this->contents[ $theme_dir . '/index.php' ] = "<?php\n";
		foreach ( array( 'style.css', 'index.php' ) as $name ) {
			file_put_contents( $theme_dir . '/' . $name, $this->contents[ $theme_dir . '/' . $name ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		foreach ( $this->theme_roots as $theme_root ) {
			register_theme_directory( $theme_root );
		}
		search_theme_directories( true );
	}

	/**
	 * Remove the test plugin and theme and reset the request.
	 */
	public function tear_down() {
		foreach ( array_keys( $this->contents ) as $path ) {
			wp_delete_file( $path );
		}
		rmdir( $this->content_dir . '/plugins/' . dirname( self::PLUGIN_FILE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		rmdir( $this->theme_roots[0] . '/' . self::THEME_SLUG ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		foreach ( $this->theme_roots as $theme_root ) {
			rmdir( $theme_root ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		rmdir( dirname( $this->theme_roots[0] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		$GLOBALS['wp_theme_directories'] = array_values( array_diff( (array) $GLOBALS['wp_theme_directories'], $this->theme_roots ) );
		search_theme_directories( true );
		$_POST = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * The plugin editor hook reports the edit and leaves the file as it is.
	 */
	public function test_plugin_edit_ajax_does_not_change_the_file() {
		$_POST = array(
			'file'       => self::PLUGIN_FILE,
			'plugin'     => self::PLUGIN_FILE,
			'newcontent' => "<?php\n/* new content */\n",
			'nonce'      => wp_create_nonce( 'edit-plugin_' . self::PLUGIN_FILE ),
		);
		$edits = did_action( 'jetpack_edited_plugin' );

		( new Plugins() )->plugin_edit_ajax();

		$this->assertSame( $edits + 1, did_action( 'jetpack_edited_plugin' ) );
		$path = $this->content_dir . '/plugins/' . self::PLUGIN_FILE;
		$this->assertSame( $this->contents[ $path ], file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * The theme editor hook reports the edit and leaves the file as it is.
	 */
	public function test_theme_edit_ajax_does_not_change_the_file() {
		$_POST = array(
			'theme'      => self::THEME_SLUG,
			'file'       => 'index.php',
			'newcontent' => "<?php\n/* new content */\n",
			'nonce'      => wp_create_nonce( 'edit-theme_' . self::THEME_SLUG . '_index.php' ),
		);
		$edits = did_action( 'jetpack_edited_theme' );

		( new Themes() )->theme_edit_ajax();

		$this->assertSame( $edits + 1, did_action( 'jetpack_edited_theme' ) );
		$path = $this->theme_roots[0] . '/' . self::THEME_SLUG . '/index.php';
		$this->assertSame( $this->contents[ $path ], file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
