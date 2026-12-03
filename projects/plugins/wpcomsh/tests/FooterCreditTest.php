<?php
/**
 * Footer credit test file.
 *
 * @package wpcomsh
 */

/**
 * Class FooterCreditTest.
 */
class FooterCreditTest extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		Atomic_Persistent_Data::delete( 'site_sticker_hide-wpcom-promotions' );
		parent::tearDown();
	}

	/**
	 * Test the credit is removed on a site WordPress.com hides its promotions on.
	 */
	public function test_credit_is_removed_when_promotions_hidden() {
		$this->assertStringContainsString( 'wordpress.com', footercredit_replace_credit( '', 'en' ) );

		Atomic_Persistent_Data::set( 'site_sticker_hide-wpcom-promotions', true );
		$this->assertSame( '', footercredit_replace_credit( '', 'en' ) );
	}
}
