<?php
/**
 * Google Calendar block tests.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Extensions\Google_Calendar;

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/google-calendar/google-calendar.php';

/**
 * Google Calendar block tests.
 */
class Google_Calendar_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	private const ATTRIBUTES = array( 'url' => 'https://calendar.google.com/calendar/embed?src=sample%40example.com' );

	/**
	 * The calendar frame has a descriptive title.
	 */
	public function test_iframe_title() {
		$tags = new WP_HTML_Tag_Processor( Google_Calendar\load_assets( self::ATTRIBUTES ) );

		$this->assertTrue( $tags->next_tag( 'iframe' ) );
		$this->assertSame( 'Google Calendar', $tags->get_attribute( 'title' ) );
	}

	/**
	 * AMP needs a title on both the component and its no-script fallback.
	 */
	public function test_amp_frame_titles() {
		add_filter( 'jetpack_is_amp_request', '__return_true' );
		$tags = new WP_HTML_Tag_Processor( Google_Calendar\load_assets( self::ATTRIBUTES ) );

		$this->assertTrue( $tags->next_tag( 'amp-iframe' ) );
		$this->assertSame( 'Google Calendar', $tags->get_attribute( 'title' ) );
		$this->assertTrue( $tags->next_tag( 'iframe' ) );
		$this->assertSame( 'Google Calendar', $tags->get_attribute( 'title' ) );
	}
}
