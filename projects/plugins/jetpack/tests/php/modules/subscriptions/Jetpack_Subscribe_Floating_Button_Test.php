<?php

require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';

use Automattic\Jetpack\Status\Cache as Status_Cache;
use PHPUnit\Framework\Attributes\DataProvider;

class Jetpack_Subscribe_Floating_Button_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function tear_down() {
		parent::tear_down();
		Status_Cache::clear();
	}

	/**
	 * @dataProvider provide_site_privacy_states
	 *
	 * @param string $blog_public    Stored blog_public option value.
	 * @param bool   $private_filter Whether jetpack_is_private_site filters the site as private.
	 * @param bool   $expected       Whether the floating subscribe button should be shown.
	 */
	#[DataProvider( 'provide_site_privacy_states' )]
	public function test_floating_button_hidden_on_private_sites( $blog_public, $private_filter, $expected ) {
		wp_set_current_user( 0 );
		$post_id = self::factory()->post->create();
		$this->go_to( get_permalink( $post_id ) );

		update_option( 'blog_public', $blog_public );
		// The write caches an int, while Status compares against the string a fresh request reads back.
		wp_cache_delete( 'alloptions', 'options' );
		Status_Cache::clear();

		if ( $private_filter ) {
			add_filter( 'jetpack_is_private_site', '__return_true' );
		}

		$this->assertSame( $expected, Jetpack_Subscribe_Floating_Button::init()->should_user_see_floating_button() );
	}

	/**
	 * @return array
	 */
	public static function provide_site_privacy_states() {
		return array(
			'public site'                     => array( '1', false, true ),
			'private site via blog_public'    => array( '-1', false, false ),
			'private site via privacy filter' => array( '1', true, false ),
		);
	}
}
