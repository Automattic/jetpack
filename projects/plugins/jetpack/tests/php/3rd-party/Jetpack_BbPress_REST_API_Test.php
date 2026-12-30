<?php
/**
 * Tests for Jetpack_BbPress_REST_API.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Constants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/fixtures/bbpress-stubs.php';
require_once JETPACK__PLUGIN_DIR . '3rd-party/class-jetpack-bbpress-rest-api.php';

/**
 * @covers Jetpack_BbPress_REST_API
 */
#[CoversClass( Jetpack_BbPress_REST_API::class )]
class Jetpack_BbPress_REST_API_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Set up a WordPress.com API request with a bbPress-like reply post type.
	 */
	public function set_up() {
		parent::set_up();
		Constants::set_constant( 'REST_API_REQUEST', true );

		// The constructor is private and registers hooks once per process, so wire the filter here.
		$api = ( new ReflectionClass( Jetpack_BbPress_REST_API::class ) )->newInstanceWithoutConstructor();
		add_filter( 'bbp_map_meta_caps', array( $api, 'adjust_meta_caps' ), 10, 4 );

		// bbPress runs every capability check through this filter.
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) {
				return apply_filters( 'bbp_map_meta_caps', $caps, $cap, $user_id, $args );
			},
			10,
			4
		);

		// Core's per-post mapping stands in for bbPress's: authors edit their own replies only.
		register_post_type(
			'reply',
			array(
				'capability_type' => array( 'reply', 'replies' ),
				'map_meta_cap'    => true,
			)
		);
	}

	/**
	 * Clean up.
	 */
	public function tear_down() {
		unregister_post_type( 'reply' );
		Constants::clear_single_constant( 'REST_API_REQUEST' );
		parent::tear_down();
	}

	/**
	 * Only forum moderators may see private bbPress meta on posts they don't own.
	 *
	 * @dataProvider provide_meta_cap_cases
	 *
	 * @param string $role     'participant' or 'moderator'.
	 * @param string $target   'own' or 'others' reply, or 'type' for a post-type check.
	 * @param bool   $expected Whether edit_post_meta is granted.
	 */
	#[DataProvider( 'provide_meta_cap_cases' )]
	public function test_edit_post_meta_on_private_bbpress_meta( $role, $target, $expected ) {
		$user  = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$other = self::factory()->user->create();
		$user->add_cap( 'edit_replies' );
		$user->add_cap( 'edit_published_replies' );
		if ( 'moderator' === $role ) {
			$user->add_cap( 'moderate' );
		}

		$object = 'reply';
		if ( 'type' !== $target ) {
			$object = self::factory()->post->create(
				array(
					'post_type'   => 'reply',
					'post_author' => 'own' === $target ? $user->ID : $other,
				)
			);
		}

		$this->assertSame( $expected, user_can( $user, 'edit_post_meta', $object, '_bbp_author_ip' ) );
	}

	/**
	 * Data provider for test_edit_post_meta_on_private_bbpress_meta.
	 *
	 * @return array
	 */
	public static function provide_meta_cap_cases() {
		return array(
			'participant, own reply'       => array( 'participant', 'own', true ),
			"participant, another's reply" => array( 'participant', 'others', false ),
			'participant, post-type check' => array( 'participant', 'type', false ),
			"moderator, another's reply"   => array( 'moderator', 'others', true ),
			'moderator, post-type check'   => array( 'moderator', 'type', true ),
		);
	}
}
