<?php
/**
 * Calendly Block tests.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Extensions\Button;
use Automattic\Jetpack\Extensions\Calendly;
use PHPUnit\Framework\Attributes\DataProvider;
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/button/button.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/calendly/calendly.php';

/**
 * Calendly block tests.
 */
class Calendly_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * The link style adds the widget options to the inner button's href, and nothing else to the link.
	 *
	 * @dataProvider provide_link_urls
	 *
	 * @param string $url         Saved Calendly URL.
	 * @param string $href_prefix What the rendered href must start with.
	 */
	#[DataProvider( 'provide_link_urls' )]
	public function test_link_style_href_gets_widget_params_only( $url, $href_prefix ) {
		$button = Button\render_block(
			array(
				'element'  => 'a',
				'text'     => 'Schedule time with me',
				'uniqueId' => 'calendly-widget-id',
				'url'      => $url,
			),
			''
		);
		$before = new WP_HTML_Tag_Processor( $button );
		$this->assertTrue( $before->next_tag( 'a' ) );

		$after = new WP_HTML_Tag_Processor(
			Calendly\load_assets(
				array(
					'style' => 'link',
					'url'   => $url,
				),
				'<div class="wp-block-jetpack-calendly">' . $button . '</div>'
			)
		);
		$this->assertTrue( $after->next_tag( 'a' ) );

		$this->assertSame( $before->get_attribute_names_with_prefix( '' ), $after->get_attribute_names_with_prefix( '' ) );
		$href = $after->get_attribute( 'href' );
		$this->assertStringStartsWith( $href_prefix, $href );
		$this->assertStringContainsString( 'hide_event_type_details=0', $href );
		$this->assertStringContainsString( 'primary_color=00A2FF', $href );
	}

	/**
	 * Saved URLs and the href prefix each must render with.
	 *
	 * @return array
	 */
	public static function provide_link_urls() {
		return array(
			'no query'                        => array( 'https://calendly.com/jetpack-test/30min', 'https://calendly.com/jetpack-test/30min?' ),
			'two query args'                  => array( 'https://calendly.com/jetpack-test/30min?month=2026-12&date=2026-12-03', 'https://calendly.com/jetpack-test/30min?month=2026-12&date=2026-12-03&' ),
			'encoded quote and tabs in a key' => array( 'https://calendly.com/x?a%22%09onfocus%3Dalert(origin)%09autofocus%09x%3D=1', 'https://calendly.com/x?' ),
		);
	}
}
