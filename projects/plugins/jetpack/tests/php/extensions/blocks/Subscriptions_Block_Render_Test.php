<?php
/**
 * Subscriptions Block Website Rendering Accessibility tests.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for website rendering accessibility in the Subscribe block.
 *
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\render_for_website
 */
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\render_for_website' )]
class Subscriptions_Block_Render_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Saved widget instance count to restore after each test.
	 *
	 * @var int
	 */
	private $original_instance_count;

	/**
	 * Set up test environment.
	 */
	public function set_up() {
		parent::set_up();

		$this->original_instance_count                = Jetpack_Subscriptions_Widget::$instance_count;
		Jetpack_Subscriptions_Widget::$instance_count = 1;
	}

	/**
	 * Tear down test environment.
	 */
	public function tear_down() {
		Jetpack_Subscriptions_Widget::$instance_count = $this->original_instance_count;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Build view data for render_for_website().
	 *
	 * @param array $overrides Optional data overrides.
	 * @return array
	 */
	private function make_view_data( $overrides = array() ) {
		return array_merge(
			array(
				'widget_id'                         => Jetpack_Subscriptions_Widget::$instance_count,
				'subscribe_email'                   => '',
				'is_paid_subscriber'                => false,
				'wrapper_attributes'                => 'class="wp-block-jetpack-subscriptions"',
				'subscribe_placeholder'             => __( 'Type your email…', 'jetpack' ),
				'submit_button_text'                => __( 'Subscribe', 'jetpack' ),
				'submit_button_text_subscribed'     => __( 'Subscribed', 'jetpack' ),
				'submit_button_text_upgrade'        => __( 'Upgrade subscription', 'jetpack' ),
				'success_message'                   => 'Success!',
				'show_subscribers_total'            => false,
				'subscribers_total'                 => 0,
				'referer'                           => 'https://example.org/',
				'source'                            => 'subscribe-block',
				'app_source'                        => null,
				'class_name'                        => '',
				'selected_newsletter_categories'    => array(),
				'preselected_newsletter_categories' => false,
			),
			$overrides
		);
	}

	/**
	 * Parse rendered HTML into a DOMXPath instance.
	 *
	 * @param string $html Rendered block markup.
	 * @return DOMXPath
	 */
	private function parse_html( $html ) {
		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		return new DOMXPath( $dom );
	}

	/**
	 * Return trimmed text content for a DOM element.
	 *
	 * @param DOMElement $element Element to read.
	 * @return string
	 */
	private function get_text( DOMElement $element ) {
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native DOMNode property.
		return trim( $element->textContent );
	}

	/**
	 * Logged-out visitors get a distinct screen-reader label and placeholder, with no submit email description.
	 *
	 * @dataProvider provide_logged_out_placeholders
	 *
	 * @param string $placeholder Placeholder text passed to the block.
	 */
	#[DataProvider( 'provide_logged_out_placeholders' )]
	public function test_logged_out_email_field_separates_label_from_placeholder( $placeholder ) {
		$html  = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data( array( 'subscribe_placeholder' => $placeholder ) ),
			array(),
			array()
		);
		$xpath = $this->parse_html( $html );

		$label  = $xpath->query( '//p[@id="subscribe-email"]/label' )->item( 0 );
		$input  = $xpath->query( '//p[@id="subscribe-email"]/input[@type="email"]' )->item( 0 );
		$button = $xpath->query( '//p[@id="subscribe-submit"]/button[@type="submit"]' )->item( 0 );

		$this->assertInstanceOf( DOMElement::class, $label );
		$this->assertInstanceOf( DOMElement::class, $input );
		$this->assertInstanceOf( DOMElement::class, $button );

		$this->assertSame( $input->getAttribute( 'id' ), $label->getAttribute( 'for' ) );
		$this->assertSame( 'screen-reader-text', $label->getAttribute( 'class' ) );
		$this->assertSame( 'Email address', $this->get_text( $label ) );
		$this->assertNotSame( $this->get_text( $label ), $input->getAttribute( 'placeholder' ) );

		$this->assertSame( $placeholder, $input->getAttribute( 'placeholder' ) );
		$this->assertSame( 'true', $input->getAttribute( 'aria-required' ) );
		$this->assertFalse( $input->hasAttribute( 'disabled' ) );

		$this->assertFalse( $button->hasAttribute( 'aria-describedby' ) );
		$this->assertSame( 0, $xpath->query( '//p[@id="subscribe-submit"]/span[@class="screen-reader-text"]' )->length );
	}

	/**
	 * Data provider for logged-out placeholder cases.
	 *
	 * @return array
	 */
	public static function provide_logged_out_placeholders() {
		return array(
			'default placeholder' => array( 'Type your email…' ),
			'custom placeholder'  => array( 'Enter your work email' ),
		);
	}

	/**
	 * Logged-in visitors get an email description on the submit button and no redundant placeholder on the disabled input.
	 */
	public function test_logged_in_submit_button_announces_email_and_omits_placeholder() {
		$email = 'reader@example.com';
		$html  = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data( array( 'subscribe_email' => $email ) ),
			array(),
			array()
		);
		$xpath = $this->parse_html( $html );

		$label  = $xpath->query( '//p[@id="subscribe-email"]/label' )->item( 0 );
		$input  = $xpath->query( '//p[@id="subscribe-email"]/input[@type="email"]' )->item( 0 );
		$button = $xpath->query( '//p[@id="subscribe-submit"]/button[@type="submit"]' )->item( 0 );

		$this->assertInstanceOf( DOMElement::class, $label );
		$this->assertInstanceOf( DOMElement::class, $input );
		$this->assertInstanceOf( DOMElement::class, $button );

		$this->assertSame( 'Email address', $this->get_text( $label ) );
		$this->assertSame( $email, $input->getAttribute( 'value' ) );
		$this->assertTrue( $input->hasAttribute( 'disabled' ) );
		$this->assertFalse( $input->hasAttribute( 'placeholder' ) );
		$this->assertFalse( $input->hasAttribute( 'aria-required' ) );

		$described_by = $button->getAttribute( 'aria-describedby' );
		$this->assertNotSame( '', $described_by );
		$this->assertFalse( $button->hasAttribute( 'aria-label' ) );
		$this->assertSame( 'Subscribe', $this->get_text( $button ) );

		$description = $xpath->query( '//*[@id="' . $described_by . '"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $description );
		$this->assertSame( 'screen-reader-text', $description->getAttribute( 'class' ) );
		$this->assertStringContainsString( $email, $this->get_text( $description ) );
	}

	/**
	 * Logged-in button-only style still announces the subscribed email while preserving custom button copy.
	 */
	public function test_logged_in_button_only_style_announces_email_and_keeps_custom_button_text() {
		$email = 'reader@example.com';
		$html  = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data(
				array(
					'subscribe_email'    => $email,
					'class_name'         => 'is-style-button',
					'submit_button_text' => 'Join the list',
				)
			),
			array(),
			array()
		);
		$xpath = $this->parse_html( $html );

		$this->assertSame( 0, $xpath->query( '//input[@type="email"]' )->length );

		$button = $xpath->query( '//p[@id="subscribe-submit"]/button[@type="submit"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $button );
		$this->assertSame( 'Join the list', $this->get_text( $button ) );
		$this->assertFalse( $button->hasAttribute( 'aria-label' ) );

		$described_by = $button->getAttribute( 'aria-describedby' );
		$this->assertNotSame( '', $described_by );

		$description = $xpath->query( '//*[@id="' . $described_by . '"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $description );
		$this->assertStringContainsString( $email, $this->get_text( $description ) );
	}

	/**
	 * Multiple Subscribe blocks on a single page emit unique submit description IDs.
	 */
	public function test_multiple_blocks_generate_unique_submit_description_ids() {
		$first_html = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data(
				array(
					'widget_id'       => 1,
					'subscribe_email' => 'reader@example.com',
				)
			),
			array(),
			array()
		);

		Jetpack_Subscriptions_Widget::$instance_count = 2;
		$second_html                                  = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data(
				array(
					'widget_id'       => 2,
					'subscribe_email' => 'reader@example.com',
				)
			),
			array(),
			array()
		);

		$first_xpath  = $this->parse_html( $first_html );
		$second_xpath = $this->parse_html( $second_html );

		$first_id  = $first_xpath->query( '//p[@id="subscribe-submit"]/button[@type="submit"]' )->item( 0 )->getAttribute( 'aria-describedby' );
		$second_id = $second_xpath->query( '//p[@id="subscribe-submit"]/button[@type="submit"]' )->item( 0 )->getAttribute( 'aria-describedby' );

		$this->assertNotSame( '', $first_id );
		$this->assertNotSame( '', $second_id );
		$this->assertNotSame( $first_id, $second_id );
		$this->assertSame( 1, $first_xpath->query( '//*[@id="' . $first_id . '"]' )->length );
		$this->assertSame( 1, $second_xpath->query( '//*[@id="' . $second_id . '"]' )->length );
	}
}
