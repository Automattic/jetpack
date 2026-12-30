<?php
/**
 * Tests for WPCOM_Feature_Docs.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Constants;
use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Docs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\WPCOM_Feature_Docs
 */
#[CoversClass( WPCOM_Feature_Docs::class )]
class WPCOM_Feature_Docs_Test extends TestCase {

	/**
	 * Off Atomic every docs link stays Jetpack's; on Atomic a feature with a WordPress.com page gets it and one without keeps Jetpack's.
	 *
	 * @dataProvider provide_docs_urls
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @param string $slug     The My Jetpack feature slug.
	 * @param string $expected The documentation URL the feature should carry on Atomic.
	 */
	#[DataProvider( 'provide_docs_urls' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_init_sends_feature_docs_to_wpcom_support_only_on_atomic( $slug, $expected ) {
		$jetpack = 'https://jetpack.com/support/example/';

		$this->assertSame( $jetpack, apply_filters( 'jetpack_my_jetpack_feature_docs_url', $jetpack, $slug ) );

		// init() runs once per request, so let it run again as Atomic.
		unset( $GLOBALS['wp_actions']['jetpack_mu_wpcom_initialized'] );
		Constants::set_constant( 'IS_ATOMIC', true );
		Jetpack_Mu_Wpcom::init();

		$this->assertSame( $expected, apply_filters( 'jetpack_my_jetpack_feature_docs_url', $jetpack, $slug ) );
	}

	/**
	 * Data provider for test_init_sends_feature_docs_to_wpcom_support_only_on_atomic.
	 *
	 * @return array[]
	 */
	public static function provide_docs_urls() {
		return array(
			'mapped'   => array( 'stats', 'https://wordpress.com/support/stats/' ),
			'unmapped' => array( 'boost', 'https://jetpack.com/support/example/' ),
		);
	}
}
