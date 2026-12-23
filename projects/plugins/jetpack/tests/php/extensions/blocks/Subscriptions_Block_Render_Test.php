<?php
/**
 * Subscriptions block website rendering tests.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';
require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/subscriptions/subscriptions.php';
require_once dirname( __DIR__, 2 ) . '/lib/trait-paywall-rules-fixtures.php';

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for website rendering in the Subscribe block.
 *
 * @covers ::Automattic\Jetpack\Extensions\Subscriptions\render_for_website
 */
#[CoversFunction( 'Automattic\Jetpack\Extensions\Subscriptions\render_for_website' )]
class Subscriptions_Block_Render_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Paywall_Rules_Fixtures;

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
		Jetpack_Memberships_Paywall_Rules::flush();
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

	public function test_checkout_preselects_only_a_single_effective_tier() {
		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		$saved   = $this->create_plan();
		$usd     = $this->create_plan();
		$eur     = $this->create_plan( '1 month', 'EUR' );
		$post_id = self::factory()->post->create();
		update_post_meta( $saved, 'jetpack_memberships_price', 5 );
		update_post_meta( $post_id, Jetpack_Memberships::$post_access_level_meta_name, 'paid_subscribers' );
		update_post_meta( $post_id, Jetpack_Memberships::$post_access_tier_meta_name, $saved );
		$this->go_to( get_permalink( $post_id ) );

		$checkout_tier = function () {
			$html = \Automattic\Jetpack\Extensions\Subscriptions\render_for_website( $this->make_view_data(), array(), array() );
			return $this->parse_html( $html )->evaluate( 'string(//input[@name="tier_id"]/@value)' );
		};
		$rules         = array();
		foreach ( array( $saved, $usd, $eur ) as $tier ) {
			$rules[] = array(
				'id'      => 'rule-' . $tier,
				'access'  => 'paid_subscribers',
				'tier_id' => $tier,
			);
		}
		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, array_slice( $rules, 0, 2 ) );
		$this->assertSame( (string) $saved, $checkout_tier() );

		add_filter( 'jetpack_feature_flag_enabled_' . Jetpack_Memberships_Paywall_Rules::FLAG, '__return_true' );
		Jetpack_Memberships_Paywall_Rules::flush();
		$this->assertSame( (string) $usd, $checkout_tier() );

		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, $rules );
		$this->assertSame( '', $checkout_tier() );

		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, array( $rules[1] ) );
		update_post_meta( $usd, 'jetpack_memberships_is_deleted', 1 );
		$this->assertSame( '', $checkout_tier() );

		wp_delete_post( $usd, true );
		$this->assertSame( '', $checkout_tier() );

		update_post_meta( $post_id, Jetpack_Memberships::$post_access_set_by_hand_meta_name, true );
		$this->assertSame( (string) $saved, $checkout_tier() );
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
}
