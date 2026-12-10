<?php

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

class Jetpack_Shortcodes_MailChimp_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * Allow each test to display a form.
	 */
	public function set_up() {
		parent::set_up();

		$property = new ReflectionProperty( MailChimp_Subscriber_Popup::class, 'displayed_once' );
		// @todo Remove once we drop PHP < 8.1 support.
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( null, false );
	}

	/**
	 * Verify that [mailchimp] exists.
	 *
	 * @since  4.5.0
	 */
	public function test_shortcodes_mailchimp_exists() {
		$this->assertTrue( shortcode_exists( 'mailchimp_subscriber_popup' ) );
	}

	/**
	 * Verify that calling apply_shortcodes with the shortcode doesn't return the same content.
	 *
	 * @since 4.5.0
	 */
	public function test_shortcodes_mailchimp() {
		$content = '[mailchimp_subscriber_popup]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
		$this->assertEquals( '<!-- Missing MailChimp baseUrl, uuid or lid -->', $shortcode_content );
	}

	/**
	 * Verify that rendering the shortcode returns a MailChimp image.
	 *
	 * @since 4.5.0
	 */
	public function test_shortcodes_mailchimp_form() {
		$uuid    = '1ca7856462585a934b8674c71';
		$lid     = '2d24f1898b';
		$content = "[mailchimp_subscriber_popup baseUrl=mc.us11.list-manage.com uuid=$uuid lid=$lid]";

		$shortcode_content = apply_shortcodes( $content );

		$this->assertStringContainsString( '<script type="text/javascript" data-dojo-config="usePlainJson: true, isDebug: false">jQuery.getScript( "//downloads.mailchimp.com/js/signup-forms/popup/unique-methods/embed.js", function( data, textStatus, jqxhr ) { window.dojoRequire(["mojo/signup-forms/Loader"], function(L) { L.start({"baseUrl":"mc.us11.list-manage.com","uuid":"' . $uuid . '","lid":"' . $lid . '","uniqueMethods":true}) });} );</script>', $shortcode_content );
	}

	/**
	 * Config values are output as booleans.
	 *
	 * @dataProvider get_config_values
	 *
	 * @param string $attributes Config attributes to add to the shortcode.
	 * @param string $expected   Expected config.
	 */
	#[DataProvider( 'get_config_values' )]
	public function test_shortcodes_mailchimp_config_values( $attributes, $expected ) {
		$output = apply_shortcodes( "[mailchimp_subscriber_popup baseUrl=mc.us11.list-manage.com uuid=1ca7856462585a934b8674c71 lid=2d24f1898b $attributes]" );

		$this->assertStringContainsString( 'data-dojo-config="' . $expected . '"', $output );
	}

	/**
	 * Config attributes and the expected output.
	 *
	 * @return array
	 */
	public static function get_config_values() {
		return array(
			'both true'          => array( 'usePlainJson="true" isDebug="true"', 'usePlainJson: true, isDebug: true' ),
			'both false'         => array( "usePlainJson='false' isDebug='false'", 'usePlainJson: false, isDebug: false' ),
			'mixed case'         => array( 'usePlainJson=FALSE isDebug=True', 'usePlainJson: false, isDebug: true' ),
			'one is true'        => array( 'usePlainJson="1"', 'usePlainJson: true, isDebug: false' ),
			'zero and empty'     => array( 'usePlainJson="" isDebug="0"', '' ),
			'text uses defaults' => array( 'usePlainJson="a:b" isDebug="a:b"', 'usePlainJson: true, isDebug: false' ),
		);
	}

	/**
	 * IDs with unexpected characters don't output a form.
	 *
	 * @dataProvider get_unexpected_ids
	 *
	 * @param string $uuid List owner ID.
	 * @param string $lid  List ID.
	 */
	#[DataProvider( 'get_unexpected_ids' )]
	public function test_shortcodes_mailchimp_unexpected_ids( $uuid, $lid ) {
		$output = apply_shortcodes( "[mailchimp_subscriber_popup baseUrl=mc.us11.list-manage.com uuid='$uuid' lid='$lid']" );

		$this->assertSame( '<!-- Invalid MailChimp uuid or lid -->', $output );
	}

	/**
	 * IDs that contain a slash.
	 *
	 * @return array
	 */
	public static function get_unexpected_ids() {
		return array(
			'uuid' => array( 'abc/def', '2d24f1898b' ),
			'lid'  => array( '1ca7856462585a934b8674c71', 'abc/def' ),
		);
	}

	/**
	 * A pasted embed code becomes a shortcode that displays the form with boolean config values.
	 */
	public function test_shortcodes_mailchimp_reversal() {
		$embed = '<script type="text/javascript" src="//downloads.mailchimp.com/js/signup-forms/popup/unique-methods/embed.js" data-dojo-config="usePlainJson: true, isDebug: false"></script><script type="text/javascript">window.dojoRequire(["mojo/signup-forms/Loader"], function(L) { L.start({"baseUrl":"mc.us11.list-manage.com","uuid":"1ca7856462585a934b8674c71","lid":"2d24f1898b","usePlainJson":true,"isDebug":"a:b","uniqueMethods":true}) })</script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Embed code to convert, not output.

		$shortcode = trim( MailChimp_Subscriber_Popup::reversal( $embed ) );

		$this->assertSame( "[mailchimp_subscriber_popup baseUrl='mc.us11.list-manage.com' uuid='1ca7856462585a934b8674c71' lid='2d24f1898b' usePlainJson='1' isDebug='a:b']", $shortcode );

		$output = apply_shortcodes( $shortcode );

		$this->assertStringContainsString( 'data-dojo-config="usePlainJson: true, isDebug: false"', $output );
		$this->assertStringContainsString( 'L.start({"baseUrl":"mc.us11.list-manage.com","uuid":"1ca7856462585a934b8674c71","lid":"2d24f1898b","uniqueMethods":true})', $output );
	}
}
