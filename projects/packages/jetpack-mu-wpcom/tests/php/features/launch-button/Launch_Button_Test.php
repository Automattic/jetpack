<?php
/**
 * Launch button tests.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/launch-button/index.php';

class Launch_Button_Test extends \WorDBless\BaseTestCase {
	public function tear_down() {
		unset( $GLOBALS['wpcom_site_stickers_test_value'] );
		parent::tear_down();
	}

	/**
	 * @dataProvider provide_migration_stickers
	 *
	 * @param string[] $stickers    The site's blog stickers.
	 * @param bool     $in_progress Whether a migration counts as in progress.
	 */
	#[DataProvider( 'provide_migration_stickers' )]
	public function test_is_migration_in_progress( array $stickers, bool $in_progress ): void {
		$GLOBALS['wpcom_site_stickers_test_value'] = $stickers;

		$this->assertSame( $in_progress, wpcom_launch_button_is_migration_in_progress() );
	}

	public static function provide_migration_stickers(): array {
		return array(
			'no migration'                => array( array(), false ),
			'DIY pending'                 => array( array( 'migration-pending-diy' ), true ),
			'DIY started'                 => array( array( 'migration-pending-diy', 'migration-started-diy' ), true ),
			'DIY completed'               => array( array( 'migration-started-diy', 'migration-completed-diy' ), false ),
			'DIFM picked up by our team'  => array( array( 'migration-in-progress' ), true ),
			'DIFM completed while picked' => array( array( 'migration-in-progress', 'migration-completed-difm' ), false ),
			'cancelled'                   => array( array( 'migration-started-diy', 'migration-cancelled-diy' ), false ),
			'legacy pending with no flow' => array( array( 'migration-pending' ), false ),
		);
	}
}
