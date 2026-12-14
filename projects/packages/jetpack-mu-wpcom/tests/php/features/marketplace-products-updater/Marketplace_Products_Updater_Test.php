<?php
/**
 * Tests for the Marketplace products updater.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/marketplace-products-updater/class-marketplace-products-updater.php';

/**
 * Class Marketplace_Products_Updater_Test
 */
class Marketplace_Products_Updater_Test extends \WorDBless\BaseTestCase {

	/**
	 * WordPress.com lists an extension the plan includes before the site installs it. An update
	 * entry for it made the Add Plugins card show "Update Now" in place of Install.
	 */
	public function test_it_reports_no_update_for_a_plugin_that_is_not_installed() {
		set_transient(
			'_wpcom_marketplace_plugins_updates',
			array(
				array(
					'slug'          => 'not-installed-extension',
					'version'       => '3.2.1',
					'download_link' => 'https://example.com/not-installed-extension.zip',
				),
			)
		);

		$transient = Marketplace_Products_Updater::transient_update_plugins( new stdClass() );

		$this->assertObjectNotHasProperty( 'response', $transient );
		$this->assertObjectNotHasProperty( 'no_update', $transient );
	}
}
