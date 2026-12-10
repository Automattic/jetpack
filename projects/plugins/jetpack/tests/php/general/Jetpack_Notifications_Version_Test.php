<?php
/**
 * @package automattic/jetpack
 */

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @covers Jetpack_Notifications
 */
#[CoversClass( Jetpack_Notifications::class )]
class Jetpack_Notifications_Version_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * @dataProvider provide_versions
	 * @param string      $query Query parameter value.
	 * @param string|null $filter Filter callback.
	 * @param string      $panel Expected panel ID.
	 */
	#[DataProvider( 'provide_versions' )]
	public function test_panel_version( $query, $filter, $panel ) {
		global $wp_admin_bar;

		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

		$original_bar          = $wp_admin_bar;
		$original_get          = $_GET;
		$wp_admin_bar          = new WP_Admin_Bar();
		$_GET['notifications'] = $query;
		require_once JETPACK__PLUGIN_DIR . 'modules/notes.php';
		if ( $filter ) {
			add_filter( 'jetpack_notifications_v3_enabled', $filter );
		}

		try {
			Jetpack_Notifications::init()->admin_bar_menu();
			$this->assertStringContainsString( 'id="' . $panel . '"', $wp_admin_bar->get_node( 'notes' )->meta['html'] );
		} finally {
			if ( $filter ) {
				remove_filter( 'jetpack_notifications_v3_enabled', $filter );
			}
			$wp_admin_bar = $original_bar;
			$_GET         = $original_get;
		}
	}

	/**
	 * @return array Query and host overrides.
	 */
	public static function provide_versions() {
		return array(
			'default'      => array( '', null, 'wpnt-notes-panel2' ),
			'query opt-in' => array( 'v3', null, 'wpnt-notes-panel3' ),
			'host opt-in'  => array( '', '__return_true', 'wpnt-notes-panel3' ),
			'host opt-out' => array( 'v3', '__return_false', 'wpnt-notes-panel2' ),
		);
	}
}
