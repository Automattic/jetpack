<?php
/**
 * Tests for wpcom_site_has_mapped_custom_domain().
 *
 * Runs in separate processes because the Simple tests load a Domain_Mapping
 * stand-in that can't be unloaded again.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * @covers ::wpcom_site_has_mapped_custom_domain
 * @covers ::wpcom_custom_domain_is_wpcom_host
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
#[CoversFunction( 'wpcom_site_has_mapped_custom_domain' )]
#[CoversFunction( 'wpcom_custom_domain_is_wpcom_host' )]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
class Custom_Domain_Test extends \WorDBless\BaseTestCase {

	/**
	 * Fails the test on any outgoing HTTP request: the check must stay local.
	 */
	public function set_up() {
		parent::set_up();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				$this->fail( "Unexpected HTTP request to $url" );
			},
			10,
			3
		);
	}

	public function test_simple_site_with_only_wpcom_mappings_has_no_custom_domain() {
		$this->use_simple( array( 'example.wordpress.com' => true ) );

		$this->assertFalse( wpcom_site_has_mapped_custom_domain() );
	}

	public function test_simple_site_with_a_non_primary_custom_mapping_has_a_custom_domain() {
		$this->use_simple(
			array(
				'example.wordpress.com' => true,
				'example.com'           => false,
			)
		);

		$this->assertTrue( wpcom_site_has_mapped_custom_domain() );
	}

	public function test_simple_site_ignores_its_home_host_and_purchases() {
		$this->use_simple( null );
		update_option( 'home', 'https://example.com' );
		$GLOBALS['wpcom_get_site_purchases_test_value'] = array( (object) array( 'product_type' => 'domain_reg' ) );

		$this->assertFalse( wpcom_site_has_mapped_custom_domain() );
	}

	public function test_simple_site_without_domain_mapping_has_no_custom_domain() {
		Constants::set_constant( 'IS_WPCOM', true );
		update_option( 'home', 'https://example.com' );

		$this->assertFalse( wpcom_site_has_mapped_custom_domain() );
	}

	public function test_atomic_site_on_a_custom_home_host_has_a_custom_domain() {
		update_option( 'home', 'https://example.com' );

		$this->assertTrue( wpcom_site_has_mapped_custom_domain() );
	}

	public function test_atomic_site_on_a_wpcomstaging_host_without_domain_purchases_has_no_custom_domain() {
		update_option( 'home', 'https://example.wpcomstaging.com' );
		$GLOBALS['wpcom_get_site_purchases_test_value'] = array( (object) array( 'product_type' => 'bundle' ) );

		$this->assertFalse( wpcom_site_has_mapped_custom_domain() );
	}

	public function test_atomic_site_with_a_domain_registration_or_mapping_purchase_has_a_custom_domain() {
		update_option( 'home', 'https://example.wpcomstaging.com' );

		$GLOBALS['wpcom_get_site_purchases_test_value'] = array( (object) array( 'product_type' => 'domain_reg' ) );
		$this->assertTrue( wpcom_site_has_mapped_custom_domain() );

		$GLOBALS['wpcom_get_site_purchases_test_value'] = array( (object) array( 'product_type' => 'domain_map' ) );
		$this->assertTrue( wpcom_site_has_mapped_custom_domain() );
	}

	public function test_atomic_site_on_a_managed_subdomain_has_no_custom_domain() {
		foreach ( array( 'https://example.w.link', 'https://example.home.blog', 'https://example.videopress.tv', 'https://example.wordpress.com' ) as $home ) {
			update_option( 'home', $home );
			$this->assertFalse( wpcom_site_has_mapped_custom_domain(), $home );
		}
	}

	public function test_wpcom_hosts_match_whole_labels_only() {
		$this->assertTrue( wpcom_custom_domain_is_wpcom_host( 'Example.Home.Blog' ) );
		$this->assertFalse( wpcom_custom_domain_is_wpcom_host( 'myname.blog' ) );
		$this->assertFalse( wpcom_custom_domain_is_wpcom_host( 'notwordpress.com' ) );
	}

	/**
	 * Switches to Simple, with the given mappings (domain => is_wpcom_tld).
	 *
	 * @param array|null $mappings Null when the site has no mapping rows.
	 */
	private function use_simple( $mappings ) {
		Constants::set_constant( 'IS_WPCOM', true );
		require_once __DIR__ . '/fixtures/class-domain-mapping.php';
		$GLOBALS['wpcom_domain_mappings_test_value'] = $mappings;
	}
}
