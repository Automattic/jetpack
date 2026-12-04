<?php
/**
 * Tests for Environment_Change_Detector class
 *
 * @package automattic/jetpack-boost
 */

namespace Automattic\Jetpack_Boost\Tests\Lib;

use Automattic\Jetpack_Boost\Lib\Critical_CSS\Data_Sync\Data_Sync_Schema;
use Automattic\Jetpack_Boost\Lib\Environment_Change_Detector;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

require_once dirname( __DIR__, 3 ) . '/wp-js-data-sync.php';

/**
 * Class Environment_Change_Detector_Test
 */
class Environment_Change_Detector_Test extends BaseTestCase {

	/**
	 * The change type of the last `jetpack_boost_environment_changed`, if any fired.
	 *
	 * @var string|null
	 */
	private $change_type;

	/**
	 * Set up test environment
	 */
	public function set_up() {
		parent::set_up();

		Environment_Change_Detector::init();

		add_action(
			'jetpack_boost_environment_changed',
			function ( $is_major_change, $change_type ) {
				$this->change_type = $change_type;
			},
			10,
			2
		);
	}

	/**
	 * @dataProvider saves
	 */
	#[DataProvider( 'saves' )]
	public function test_a_save_reports_its_change_type( $post_type, $post_status, $last_write, $expected, $content = '' ) {
		// See LCP_Invalidator_Test: WorDBless re-slashes kses output.
		kses_remove_filters();

		$id = wp_insert_post(
			array(
				'post_type'    => $post_type,
				'post_status'  => 'update' === $last_write ? 'draft' : $post_status,
				'post_title'   => 'Saved',
				'post_content' => $content,
			)
		);

		if ( 'update' === $last_write ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => $post_status,
				)
			);
		} elseif ( 'delete' === $last_write ) {
			$this->change_type = null;
			wp_delete_post( $id, true );
		} elseif ( 'trash' === $last_write ) {
			$this->change_type = null;
			wp_trash_post( $id );
		} elseif ( 'unpublish' === $last_write ) {
			$this->change_type = null;
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);
		}

		$this->assertSame( $expected, $this->change_type );
	}

	/**
	 * Post type, status, the last write (insert, update, force-delete, trash or unpublish), the change type reported, and optional content.
	 *
	 * @return array[]
	 */
	public static function saves() {
		return array(
			'Global Styles'                      => array( 'wp_global_styles', 'publish', 'update', Environment_Change_Detector::ENV_CHANGE_STYLES_SAVED ),
			'Global Styles created by core'      => array( 'wp_global_styles', 'publish', 'insert', null, '{"version": 3, "isGlobalStylesUserThemeJSON": true }' ),
			'Global Styles inserted with styles' => array( 'wp_global_styles', 'publish', 'insert', Environment_Change_Detector::ENV_CHANGE_STYLES_SAVED, '{"version": 3, "isGlobalStylesUserThemeJSON": true, "styles": {"color": {"background": "#000"}} }' ),
			'the first Additional CSS'           => array( 'custom_css', 'publish', 'insert', Environment_Change_Detector::ENV_CHANGE_STYLES_SAVED ),
			'a template'                         => array( 'wp_template', 'publish', 'insert', Environment_Change_Detector::ENV_CHANGE_POST_SAVED ),
			'a template part reset'              => array( 'wp_template_part', 'publish', 'delete', Environment_Change_Detector::ENV_CHANGE_POST_SAVED ),
			'a post deleted'                     => array( 'post', 'publish', 'delete', null ),
			'a template part trashed'            => array( 'wp_template_part', 'publish', 'trash', Environment_Change_Detector::ENV_CHANGE_POST_SAVED ),
			'a post trashed'                     => array( 'post', 'publish', 'trash', null ),
			'a template unpublished'             => array( 'wp_template', 'publish', 'unpublish', Environment_Change_Detector::ENV_CHANGE_POST_SAVED ),
			'a page'                             => array( 'page', 'publish', 'insert', Environment_Change_Detector::ENV_CHANGE_PAGE_SAVED ),
			'draft Additional CSS'               => array( 'custom_css', 'draft', 'insert', null ),
			'a navigation menu'                  => array( 'wp_navigation', 'publish', 'insert', null ),
		);
	}

	public function test_every_change_type_can_be_stored_as_the_regenerate_reason() {
		jetpack_boost_register_option( 'critical_css_suggest_regenerate', Data_Sync_Schema::critical_css_suggest_regenerate() );

		foreach ( Environment_Change_Detector::get_available_env_change_statuses() as $change_type ) {
			jetpack_boost_ds_set( 'critical_css_suggest_regenerate', $change_type );

			$this->assertSame( $change_type, jetpack_boost_ds_get( 'critical_css_suggest_regenerate' ) );
		}
	}
}
