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
 * Tests for website rendering in the Subscribe block.
 *
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\get_element_styles_from_attributes
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\get_readable_text_color
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\render_for_website
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\get_element_class_names_from_attributes
 */
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\get_element_styles_from_attributes' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\get_readable_text_color' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\render_for_website' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\get_element_class_names_from_attributes' )]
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
		remove_all_filters( 'subscribe_field_id' );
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
				'subscribe_placeholder'             => 'Type your email…',
				'submit_button_text'                => 'Subscribe',
				'submit_button_text_subscribed'     => 'Subscribed',
				'submit_button_text_upgrade'        => 'Upgrade subscription',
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
	 * Logged-out visitors get a dedicated screen-reader label, conditional placeholder, and no submit email description.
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

		$input  = $xpath->query( '//input[@type="email"]' )->item( 0 );
		$button = $xpath->query( '//button[@type="submit"]' )->item( 0 );

		$this->assertInstanceOf( DOMElement::class, $input );
		$this->assertInstanceOf( DOMElement::class, $button );

		$label = $xpath->query( '//label[@for="' . $input->getAttribute( 'id' ) . '"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $label );
		$this->assertSame( 'screen-reader-text', $label->getAttribute( 'class' ) );
		$this->assertSame( 'Email address', $this->get_text( $label ) );

		if ( '' === $placeholder ) {
			$this->assertFalse( $input->hasAttribute( 'placeholder' ) );
		} else {
			$this->assertSame( $placeholder, $input->getAttribute( 'placeholder' ) );
		}

		$this->assertSame( 'true', $input->getAttribute( 'aria-required' ) );
		$this->assertFalse( $input->hasAttribute( 'disabled' ) );

		$this->assertFalse( $button->hasAttribute( 'aria-describedby' ) );
		$this->assertSame( 0, $xpath->query( '//span[@hidden]' )->length );
	}

	/**
	 * Data provider for logged-out placeholder cases.
	 *
	 * @return array
	 */
	public static function provide_logged_out_placeholders() {
		return array(
			'non-empty placeholder' => array( 'Type your email…' ),
			'empty placeholder'     => array( '' ),
		);
	}

	/**
	 * Logged-in visitors get a hidden email description associated with the submit button, and no placeholder on the disabled input.
	 *
	 * @dataProvider provide_logged_in_block_styles
	 *
	 * @param string $class_name         Block className attribute.
	 * @param string $submit_button_text Custom submit button copy.
	 * @param bool   $expects_input      Whether the email input should render.
	 */
	#[DataProvider( 'provide_logged_in_block_styles' )]
	public function test_logged_in_submit_button_announces_email( $class_name, $submit_button_text, $expects_input ) {
		$email = 'reader@example.com';
		$html  = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data(
				array(
					'subscribe_email'    => $email,
					'class_name'         => $class_name,
					'submit_button_text' => $submit_button_text,
				)
			),
			array(),
			array()
		);
		$xpath = $this->parse_html( $html );

		$inputs = $xpath->query( '//input[@type="email"]' );
		if ( $expects_input ) {
			$input = $inputs->item( 0 );
			$this->assertInstanceOf( DOMElement::class, $input );

			$label = $xpath->query( '//label[@for="' . $input->getAttribute( 'id' ) . '"]' )->item( 0 );
			$this->assertInstanceOf( DOMElement::class, $label );
			$this->assertSame( 'Email address', $this->get_text( $label ) );
			$this->assertSame( $email, $input->getAttribute( 'value' ) );
			$this->assertTrue( $input->hasAttribute( 'disabled' ) );
			$this->assertFalse( $input->hasAttribute( 'placeholder' ) );
			$this->assertFalse( $input->hasAttribute( 'aria-required' ) );
		} else {
			$this->assertSame( 0, $inputs->length );
		}

		$button = $xpath->query( '//button[@type="submit"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $button );
		$this->assertSame( $submit_button_text, $this->get_text( $button ) );

		$described_by = $button->getAttribute( 'aria-describedby' );
		$this->assertNotSame( '', $described_by );

		$description = $xpath->query( '//*[@id="' . $described_by . '"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $description );
		$this->assertTrue( $description->hasAttribute( 'hidden' ) );
		$this->assertStringContainsString( $email, $this->get_text( $description ) );
	}

	/**
	 * Data provider for logged-in Subscribe block styles.
	 *
	 * @return array
	 */
	public static function provide_logged_in_block_styles() {
		return array(
			'default style'     => array( '', 'Subscribe', true ),
			'button-only style' => array( 'is-style-button', 'Join the list', false ),
		);
	}

	/**
	 * Multiple Subscribe blocks on a single page emit unique submit description IDs even when subscribe_field_id is filtered to a constant.
	 */
	public function test_multiple_blocks_generate_unique_submit_description_ids() {
		add_filter(
			'subscribe_field_id',
			static function () {
				return 'constant-field-prefix';
			}
		);

		$first_html = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data( array( 'subscribe_email' => 'reader@example.com' ) ),
			array(),
			array()
		);

		Jetpack_Subscriptions_Widget::$instance_count = 2;
		$second_html                                  = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website(
			$this->make_view_data( array( 'subscribe_email' => 'reader@example.com' ) ),
			array(),
			array()
		);

		$first_xpath  = $this->parse_html( $first_html );
		$second_xpath = $this->parse_html( $second_html );

		$first_button  = $first_xpath->query( '//button[@type="submit"]' )->item( 0 );
		$second_button = $second_xpath->query( '//button[@type="submit"]' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $first_button );
		$this->assertInstanceOf( DOMElement::class, $second_button );

		$first_id  = $first_button->getAttribute( 'aria-describedby' );
		$second_id = $second_button->getAttribute( 'aria-describedby' );

		$this->assertNotSame( '', $first_id );
		$this->assertNotSame( '', $second_id );
		$this->assertNotSame( $first_id, $second_id );
		$this->assertSame( 1, $first_xpath->query( '//*[@id="' . $first_id . '"]' )->length );
		$this->assertSame( 1, $second_xpath->query( '//*[@id="' . $second_id . '"]' )->length );
	}

	/**
	 * The post-end wrapper class is added only for the automatic end-of-post placement.
	 *
	 * @dataProvider provide_app_source_cases
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $expected   Expected block_wrapper class list.
	 */
	#[DataProvider( 'provide_app_source_cases' )]
	public function test_post_end_wrapper_class_matches_app_source( $attributes, $expected ) {
		$classes = \Automattic\Jetpack\Extensions\Subscriptions\get_element_class_names_from_attributes( $attributes );
		$this->assertSame( $expected, $classes['block_wrapper'] );
	}

	/**
	 * Data provider for appSource wrapper class cases.
	 *
	 * @return array
	 */
	public static function provide_app_source_cases() {
		return array(
			'post-end placement'   => array( array( 'appSource' => 'subscribe-block-post-end' ), 'wp-block-jetpack-subscriptions__supports-newline wp-block-jetpack-subscriptions__post-end' ),
			'default user block'   => array( array(), 'wp-block-jetpack-subscriptions__supports-newline' ),
			'navigation placement' => array( array( 'appSource' => 'subscribe-block-navigation' ), 'wp-block-jetpack-subscriptions__supports-newline' ),
		);
	}

	/**
	 * Saved email field background color presets emit a contrasting inline text color, while default fields omit it.
	 *
	 * @dataProvider provide_email_field_background_colors
	 *
	 * @param array       $attributes     Block attributes passed to get_element_styles_from_attributes().
	 * @param string|null $expected_color Expected inline color declaration, or null when none should be emitted.
	 */
	#[DataProvider( 'provide_email_field_background_colors' )]
	public function test_email_field_text_color_contrasts_with_saved_background( $attributes, $expected_color ) {
		$styles = \Automattic\Jetpack\Extensions\Subscriptions\get_element_styles_from_attributes( $attributes );

		if ( null === $expected_color ) {
			$this->assertStringNotContainsString( 'color:', $styles['email_field'] );
		} else {
			$this->assertStringContainsString( sprintf( 'color: %s;', $expected_color ), $styles['email_field'] );
		}
	}

	/**
	 * Data provider for email field background presets and expected contrasting text colors.
	 *
	 * @return array
	 */
	public static function provide_email_field_background_colors() {
		return array(
			'dark preset background'  => array( array( 'emailFieldBackgroundColor' => 'black' ), '#ffffff' ),
			'light preset background' => array( array( 'emailFieldBackgroundColor' => 'white' ), '#000000' ),
			'no background preset'    => array( array(), null ),
		);
	}
}
