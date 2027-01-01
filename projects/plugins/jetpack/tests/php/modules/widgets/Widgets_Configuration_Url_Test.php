<?php

use PHPUnit\Framework\Attributes\CoversFunction;

require_once JETPACK__PLUGIN_DIR . 'modules/widgets.php';

/**
 * Tests for the Extra Sidebar Widgets module's Configure link.
 *
 * @covers ::jetpack_widgets_configuration_url
 */
#[CoversFunction( 'jetpack_widgets_configuration_url' )]
class Widgets_Configuration_Url_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Theme features to restore after each test.
	 *
	 * @var array
	 */
	private $theme_features;

	public function set_up() {
		parent::set_up();
		$this->theme_features = $GLOBALS['_wp_theme_features'];
		// `remove_theme_support()` refuses to remove 'widgets'.
		_remove_theme_support( 'widgets' );
	}

	public function tear_down() {
		$GLOBALS['_wp_theme_features'] = $this->theme_features;
		switch_theme( 'default' );
		parent::tear_down();
	}

	public function test_links_to_customizer_on_classic_theme() {
		switch_theme( 'default' );
		add_theme_support( 'widgets' );

		$this->assertSame( admin_url( 'customize.php?autofocus[panel]=widgets' ), jetpack_widgets_configuration_url() );
	}

	public function test_links_to_site_editor_on_block_theme_without_widget_areas() {
		switch_theme( 'block-theme' );

		$this->assertSame( admin_url( 'site-editor.php' ), jetpack_widgets_configuration_url() );
	}

	public function test_links_to_customizer_on_block_theme_with_widget_areas() {
		switch_theme( 'block-theme' );
		add_theme_support( 'widgets' );

		$this->assertSame( admin_url( 'customize.php?autofocus[panel]=widgets' ), jetpack_widgets_configuration_url() );
	}
}
