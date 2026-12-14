<?php
/**
 * ICANN verification notice tests.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

use Automattic\Jetpack\Jetpack_Mu_Wpcom;
use PHPUnit\Framework\Attributes\DataProvider;

require_once Jetpack_Mu_Wpcom::PKG_DIR . 'src/features/icann-verification-notice/icann-verification-notice.php';

class Icann_Verification_Notice_Test extends \WorDBless\BaseTestCase {

	/**
	 * @dataProvider provide_api_domains
	 *
	 * @param array      $fields   Fields of one domain from /sites/{id}/domains.
	 * @param array|null $expected The notice entry, or null for none.
	 */
	#[DataProvider( 'provide_api_domains' )]
	public function test_keeps_only_owned_domains_that_need_verification( array $fields, ?array $expected ): void {
		$this->assertSame(
			null === $expected ? array() : array( $expected ),
			wpcom_icann_notice_domains_from_api( array( (object) ( array( 'domain' => 'example.com' ) + $fields ) ) )
		);
	}

	public static function provide_api_domains(): array {
		return array(
			'owner, pending'                 => array(
				array(
					'current_user_is_owner'         => true,
					'is_pending_icann_verification' => true,
				),
				array(
					'domain'    => 'example.com',
					'suspended' => false,
				),
			),
			'owner, suspended, flag cleared' => array(
				array(
					'current_user_is_owner'           => true,
					'is_pending_icann_verification'   => false,
					'is_icann_verification_suspended' => true,
				),
				array(
					'domain'    => 'example.com',
					'suspended' => true,
				),
			),
			'owner, verified'                => array(
				array(
					'current_user_is_owner'         => true,
					'is_pending_icann_verification' => false,
				),
				null,
			),
			'someone else\'s pending domain' => array(
				array(
					'current_user_is_owner'         => false,
					'is_pending_icann_verification' => true,
				),
				null,
			),
		);
	}

	public function test_a_dismissed_domain_comes_back_after_a_day(): void {
		$now     = 1700000000;
		$domains = array(
			array(
				'domain'    => 'example.com',
				'suspended' => false,
			),
		);

		$this->assertSame( array(), wpcom_icann_notice_without_dismissed( $domains, array( 'example.com' => $now - DAY_IN_SECONDS + 1 ), $now ) );
		$this->assertSame( $domains, wpcom_icann_notice_without_dismissed( $domains, array( 'example.com' => $now - DAY_IN_SECONDS ), $now ) );
	}
}
