<?php
/**
 * Tests the signed manifest.
 *
 * @package automattic/jetpack-release-control
 */

namespace Automattic\Jetpack\Release_Control;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests Manifest.
 *
 * @covers \Automattic\Jetpack\Release_Control\Manifest
 */
#[CoversClass( Manifest::class )]
class Manifest_Test extends TestCase {

	const NOW = 1800000000;

	/**
	 * Build a signed envelope.
	 *
	 * @param array  $changes Payload values to replace.
	 * @param string $pair    Key pair.
	 * @param string $prefix  Signed context.
	 * @return array
	 */
	private static function envelope( array $changes, $pair, $prefix = "jetpack-release-control-v1\n" ) {
		$json = json_encode(
			array_merge(
				array(
					'serial'  => 7,
					'issued'  => self::NOW - 60,
					'expires' => self::NOW + 3600,
					'rules'   => array(),
				),
				$changes
			),
			JSON_UNESCAPED_SLASHES
		);
		return array(
			'key'       => 'k1',
			// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			'payload'   => base64_encode( $json ),
			'signature' => base64_encode( sodium_crypto_sign_detached( $prefix . $json, sodium_crypto_sign_secretkey( $pair ) ) ),
			// phpcs:enable
		);
	}

	/**
	 * Forged, altered, old and broken manifests, with the expected refusal.
	 *
	 * @return array
	 */
	public static function provide_manifests() {
		return array(
			'valid'                     => array( 7, array() ),
			'same serial again'         => array( 7, array(), array(), 7 ),
			'older serial'              => array( 'replayed', array(), array(), 8 ),
			'expired'                   => array( 'expired', array( 'expires' => self::NOW ) ),
			'lives too long'            => array( 'expired', array( 'expires' => self::NOW + 90 * 86400 ) ),
			'issued in the future'      => array(
				'from_the_future',
				array(
					'issued'  => self::NOW + 2 * 86400,
					'expires' => self::NOW + 3 * 86400,
				),
			),
			'serial as text'            => array( 'malformed', array( 'serial' => '7' ) ),
			'rules missing'             => array( 'malformed', array( 'rules' => null ) ),
			'payload swapped'           => array( 'bad_signature', array(), array( 'payload' => 'eyJzZXJpYWwiOjk5fQ==' ) ),
			'signature of wrong length' => array( 'malformed', array(), array( 'signature' => 'AAAA' ) ),
			'signature is an array'     => array( 'malformed', array(), array( 'signature' => array() ) ),
			'unknown key'               => array( 'unknown_key', array(), array( 'key' => 'k2' ) ),
			'signed for something else' => array( 'bad_signature', array(), array(), 0, 'other-context' ),
			'signed by another key'     => array( 'bad_signature', array(), array(), 0, "jetpack-release-control-v1\n", true ),
		);
	}

	/**
	 * Only a fresh manifest from our key is accepted.
	 *
	 * @param int|string $expected   Serial, or the refusal.
	 * @param array      $payload    Payload changes.
	 * @param array      $envelope   Envelope changes.
	 * @param int        $min_serial Highest serial seen.
	 * @param string     $prefix     Signed context.
	 * @param bool       $other_key  Whether to sign with a key the site does not know.
	 * @dataProvider provide_manifests
	 */
	#[DataProvider( 'provide_manifests' )]
	public function test_verify( $expected, $payload, $envelope = array(), $min_serial = 0, $prefix = "jetpack-release-control-v1\n", $other_key = false ) {
		$pair = sodium_crypto_sign_keypair();
		$body = json_encode( array_merge( self::envelope( $payload, $other_key ? sodium_crypto_sign_keypair() : $pair, $prefix ), $envelope ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$keys   = array( 'k1' => base64_encode( sodium_crypto_sign_publickey( $pair ) ) );
		$result = Manifest::verify( $body, $keys, self::NOW, $min_serial );
		$this->assertSame( $expected, is_array( $result ) ? $result['serial'] : $result );
	}

	/**
	 * Bodies that are not a manifest at all.
	 */
	public function test_verify_refuses_other_bodies() {
		$this->assertSame( 'malformed', Manifest::verify( '<html>', array(), self::NOW ) );
		$this->assertSame( 'malformed', Manifest::verify( '[]', array(), self::NOW ) );
		$this->assertSame( 'too_large', Manifest::verify( str_repeat( 'x', Manifest::MAX_BYTES + 1 ), array(), self::NOW ) );
	}

	/**
	 * Rules and whether they reach a site on Jetpack 16.5 and PHP 8.4.
	 *
	 * @return array
	 */
	public static function provide_rules() {
		$range = array( '>=16.5', '<16.5.2' );
		return array(
			'in range'                       => array( true, array( 'versions' => $range ) ),
			'fixed version'                  => array( false, array( 'versions' => array( '>=16.5.2' ) ) ),
			'no versions means no sites'     => array( false, array() ),
			'unreadable range means no site' => array( false, array( 'versions' => array( '16.*' ) ) ),
			'unknown action'                 => array(
				false,
				array(
					'versions' => $range,
					'action'   => 'run_code',
				),
			),
			'other plugin'                   => array(
				false,
				array(
					'versions' => $range,
					'plugin'   => 'jetpack-boost',
				),
			),
			'rule over'                      => array(
				false,
				array(
					'versions' => $range,
					'expires'  => self::NOW,
				),
			),
			'other PHP'                      => array(
				false,
				array(
					'versions' => $range,
					'php'      => array( '<8.0' ),
				),
			),
			'nobody yet'                     => array(
				false,
				array(
					'versions' => $range,
					'percent'  => 0,
				),
			),
			'everybody'                      => array(
				true,
				array(
					'versions' => $range,
					'percent'  => 100,
				),
			),
		);
	}

	/**
	 * A rule reaches only the sites it names.
	 *
	 * @param bool  $expected Whether it applies.
	 * @param array $rule     Rule changes.
	 * @dataProvider provide_rules
	 */
	#[DataProvider( 'provide_rules' )]
	public function test_applies( $expected, $rule ) {
		$context = array(
			'plugin'  => 'jetpack',
			'version' => '16.5',
			'php'     => '8.4.1',
			'wp'      => '7.2',
			'site'    => 'https://example.org',
			'now'     => self::NOW,
		);
		$rule    = array_merge(
			array(
				'id'     => 'r',
				'action' => 'disable_module',
			),
			$rule
		);
		$this->assertSame( $expected, Manifest::applies( $rule, $context ) );
	}

	/**
	 * Buckets are even, and a site is not always in the first group.
	 */
	public function test_bucket_is_even_and_differs_by_release() {
		$first = array();
		foreach ( array( '16.5', '16.6' ) as $version ) {
			for ( $i = 0; $i < 20000; $i++ ) {
				if ( Manifest::bucket( "https://site$i.example", $version ) < 10 ) {
					$first[ $version ][] = $i;
				}
			}
			$this->assertEqualsWithDelta( 2000, count( $first[ $version ] ), 200 );
		}
		$this->assertEqualsWithDelta( 200, count( array_intersect( $first['16.5'], $first['16.6'] ) ), 70 );
	}
}
