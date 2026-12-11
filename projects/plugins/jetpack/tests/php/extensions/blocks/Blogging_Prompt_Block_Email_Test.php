<?php
/**
 * Blogging Prompt Block Email Rendering tests
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/blogging-prompt/blogging-prompt.php';

use Automattic\Jetpack\Extensions\Blogging_Prompt;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\register_block
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\render_email
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\render_email_implementation
 */
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\register_block' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\render_email' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\render_email_implementation' )]
class Blogging_Prompt_Block_Email_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Load the WooCommerce Email Editor Text and Quote renderer mocks.
	 */
	private function load_renderer_mocks() {
		require_once __DIR__ . '/mocks/class-mock-woocommerce-text-renderer.php';
		require_once __DIR__ . '/mocks/class-mock-woocommerce-quote-renderer.php';
	}

	/**
	 * Build a minimal rendering context stub.
	 *
	 * @param string $block_gap Theme blockGap value.
	 * @return object
	 */
	private function create_rendering_context( $block_gap = '16px' ) {
		return new class( $block_gap ) {
			private $block_gap;

			public function __construct( $block_gap ) {
				$this->block_gap = $block_gap;
			}

			public function get_theme_styles() {
				return array(
					'spacing' => array(
						'blockGap' => $this->block_gap,
					),
				);
			}
		};
	}

	/**
	 * Build realistic saved HTML matching save.jsx output.
	 *
	 * @param string $label       Prompt label HTML.
	 * @param string $text        Prompt text HTML.
	 * @param string $label_class CSS classes on the label div.
	 * @return string
	 */
	private function build_saved_block_html( $label, $text, $label_class = 'jetpack-blogging-prompt__label' ) {
		$label_markup = '' !== $label
			? sprintf( '<div class="%s">%s</div>', $label_class, $label )
			: '';

		return '<div class="wp-block-jetpack-blogging-prompt jetpack-blogging-prompt">'
			. $label_markup
			. sprintf( '<div class="jetpack-blogging-prompt__text">%s</div>', $text )
			. '<div class="jetpack-blogging-prompt__answers">'
			. '<img class="jetpack-blogging-prompt__answers-gravatar" aria-hidden="true" src="https://0.gravatar.com/avatar/abc?s=96" />'
			. '<img class="jetpack-blogging-prompt__answers-gravatar" aria-hidden="true" src="https://1.gravatar.com/avatar/def?s=96" />'
			. '<a class="jetpack-blogging-prompt__answers-link" href="https://wordpress.com/tag/dailyprompt-123?locale=en" target="_blank" rel="external noreferrer noopener">View all responses</a>'
			. '</div>'
			. '</div>';
	}

	/**
	 * Saved block renders promptLabel as a heading and promptText in a quote block,
	 * omitting gravatars and the answers link, while placing outer margin-top on the heading
	 * and theme blockGap between the heading and the quote.
	 */
	public function test_renders_heading_and_quote_without_avatars_or_answers_link() {
		$this->load_renderer_mocks();

		$block_html   = $this->build_saved_block_html(
			'Daily writing prompt',
			'What is a memory that always makes you smile?'
		);
		$parsed_block = array(
			'blockName'   => 'jetpack/blogging-prompt',
			'attrs'       => array(
				'promptFetched' => true,
				'promptId'      => 123,
				'tagsAdded'     => true,
			),
			'email_attrs' => array(
				'margin-top' => '24px',
			),
		);

		$rendered = Blogging_Prompt\render_email( $block_html, $parsed_block, $this->create_rendering_context( '16px' ) );

		$heading_pos = strpos( $rendered, '<h4 class="wp-block-heading">Daily writing prompt</h4>' );
		$quote_pos   = strpos( $rendered, 'email-block-quote wp-block-quote' );
		$text_pos    = strpos( $rendered, '<p>What is a memory that always makes you smile?</p>' );

		$this->assertNotFalse( $heading_pos, 'Expected promptLabel rendered as an h4 heading.' );
		$this->assertNotFalse( $quote_pos, 'Expected promptText wrapped in a quote block.' );
		$this->assertNotFalse( $text_pos, 'Expected promptText inside a paragraph.' );
		$this->assertLessThan( $quote_pos, $heading_pos, 'Heading should appear before the quote.' );
		$this->assertLessThan( $text_pos, $quote_pos, 'Prompt text should appear inside the quote.' );

		$this->assertStringContainsString( 'style="margin-top:24px;"', $rendered );
		$this->assertStringContainsString( 'style="margin-top:16px;"', $rendered );
		$this->assertSame( 1, substr_count( $rendered, 'margin-top:24px;' ), 'Outer margin-top should only apply to the heading.' );

		$this->assertStringNotContainsString( 'gravatar', $rendered );
		$this->assertStringNotContainsString( '<img', $rendered );
		$this->assertStringNotContainsString( 'View all responses', $rendered );
	}

	/**
	 * Label visibility, multi-class Bloganuary labels, and attribute fallback.
	 *
	 * @dataProvider provide_label_and_source_cases
	 *
	 * @param string      $block_content    Saved block HTML.
	 * @param array       $attrs            Block attributes.
	 * @param string|null $expected_heading Expected heading text, or null when omitted.
	 * @param string      $expected_prompt  Expected prompt text inside the quote.
	 */
	#[DataProvider( 'provide_label_and_source_cases' )]
	public function test_label_visibility_and_attribute_sources( $block_content, $attrs, $expected_heading, $expected_prompt ) {
		$this->load_renderer_mocks();

		$parsed_block = array(
			'blockName'   => 'jetpack/blogging-prompt',
			'attrs'       => $attrs,
			'email_attrs' => array(
				'margin-top' => '20px',
			),
		);

		$rendered = Blogging_Prompt\render_email( $block_content, $parsed_block, $this->create_rendering_context() );

		$this->assertStringContainsString( 'email-block-quote wp-block-quote', $rendered );
		$this->assertStringContainsString( '<p>' . $expected_prompt . '</p>', $rendered );

		if ( null === $expected_heading ) {
			$this->assertStringNotContainsString( '<h4', $rendered );
			$this->assertStringContainsString( 'style="margin-top:20px;"><table role="presentation" class="email-block-quote wp-block-quote"', $rendered );
		} else {
			$this->assertStringContainsString( '<h4 class="wp-block-heading">' . $expected_heading . '</h4>', $rendered );
		}
	}

	/**
	 * Data provider for test_label_visibility_and_attribute_sources.
	 *
	 * @return array[]
	 */
	public static function provide_label_and_source_cases() {
		return array(
			'bloganuary multi-class label' => array(
				'<div class="wp-block-jetpack-blogging-prompt jetpack-blogging-prompt">'
				. '<div class="jetpack-blogging-prompt__label is-bloganuary-icon">Bloganuary writing prompt</div>'
				. '<div class="jetpack-blogging-prompt__text">Share a fresh start.</div>'
				. '</div>',
				array(),
				'Bloganuary writing prompt',
				'Share a fresh start.',
			),
			'showLabel false hides heading even if label markup is present' => array(
				'<div class="wp-block-jetpack-blogging-prompt jetpack-blogging-prompt">'
				. '<div class="jetpack-blogging-prompt__label">Daily writing prompt</div>'
				. '<div class="jetpack-blogging-prompt__text">Write about today.</div>'
				. '</div>',
				array( 'showLabel' => false ),
				null,
				'Write about today.',
			),
			'saved HTML without label element renders quote only' => array(
				'<div class="wp-block-jetpack-blogging-prompt jetpack-blogging-prompt">'
				. '<div class="jetpack-blogging-prompt__text">Write about today.</div>'
				. '</div>',
				array(),
				null,
				'Write about today.',
			),
			'falls back to block attrs when HTML has no prompt elements' => array(
				'',
				array(
					'promptLabel' => 'Daily writing prompt',
					'promptText'  => 'What inspired you this week?',
				),
				'Daily writing prompt',
				'What inspired you this week?',
			),
		);
	}

	/**
	 * Preserves HTML entities and comparison symbols without double-escaping while stripping unsafe tags.
	 */
	public function test_preserves_entities_and_strips_unsafe_html() {
		$this->load_renderer_mocks();

		$block_html = $this->build_saved_block_html(
			'Daily &amp; weekly prompt',
			'What&#8217;s a chapter you&#8217;d title &quot;The Hard Years&quot; &amp; is 1 &lt; 2?<script>alert(1)</script>'
		);

		$rendered = Blogging_Prompt\render_email(
			$block_html,
			array( 'attrs' => array() ),
			$this->create_rendering_context()
		);

		$this->assertStringContainsString( '<h4 class="wp-block-heading">Daily &amp; weekly prompt</h4>', $rendered );
		$this->assertStringContainsString(
			'<p>What’s a chapter you’d title &quot;The Hard Years&quot; &amp; is 1 &lt; 2?</p>',
			$rendered
		);
		$this->assertStringNotContainsString( '&amp;amp;', $rendered );
		$this->assertStringNotContainsString( '&amp;quot;', $rendered );
		$this->assertStringNotContainsString( '<script', $rendered );
		$this->assertStringNotContainsString( 'alert(1)', $rendered );
	}

	/**
	 * Returns empty string when no usable prompt text is present.
	 *
	 * @dataProvider provide_empty_prompt_cases
	 *
	 * @param string $block_content Saved block HTML.
	 * @param array  $attrs         Block attributes.
	 */
	#[DataProvider( 'provide_empty_prompt_cases' )]
	public function test_returns_empty_when_prompt_text_is_missing( $block_content, $attrs ) {
		$this->load_renderer_mocks();

		$rendered = Blogging_Prompt\render_email(
			$block_content,
			array( 'attrs' => $attrs ),
			$this->create_rendering_context()
		);

		$this->assertSame( '', $rendered );
	}

	/**
	 * Data provider for test_returns_empty_when_prompt_text_is_missing.
	 *
	 * @return array[]
	 */
	public static function provide_empty_prompt_cases() {
		return array(
			'unfetched seeded block'  => array(
				'<div class="wp-block-jetpack-blogging-prompt jetpack-blogging-prompt"><div class="jetpack-blogging-prompt__label"></div><div class="jetpack-blogging-prompt__text"></div></div>',
				array( 'promptId' => 123 ),
			),
			'nbsp-only prompt text'   => array(
				'<div class="wp-block-jetpack-blogging-prompt jetpack-blogging-prompt"><div class="jetpack-blogging-prompt__label">Daily writing prompt</div><div class="jetpack-blogging-prompt__text">&nbsp;  </div></div>',
				array(),
			),
			'empty HTML and no attrs' => array(
				'',
				array(),
			),
		);
	}

	/**
	 * Returns empty string without fataling when the WooCommerce Email Editor is not installed.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_returns_empty_when_email_editor_is_absent() {
		$this->assertFalse(
			class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Text' ),
			'This test requires a process where the email editor mocks were not loaded.'
		);

		$block_html = $this->build_saved_block_html( 'Daily writing prompt', 'What brings you joy?' );

		$this->assertSame(
			'',
			Blogging_Prompt\render_email( $block_html, array( 'attrs' => array() ), new stdClass() )
		);
	}

	/**
	 * Registers render_email_callback on the block type so the email editor invokes it.
	 */
	public function test_block_registers_render_email_callback() {
		$registry = WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( 'jetpack/blogging-prompt' ) ) {
			$registry->unregister( 'jetpack/blogging-prompt' );
		}

		$handle = \Patchwork\redefine( 'Jetpack::is_connection_ready', \Patchwork\always( true ) );
		try {
			Blogging_Prompt\register_block();
		} finally {
			\Patchwork\restore( $handle );
		}

		$block_type = $registry->get_registered( 'jetpack/blogging-prompt' );
		$this->assertInstanceOf( WP_Block_Type::class, $block_type );
		$this->assertSame(
			'Automattic\\Jetpack\\Extensions\\Blogging_Prompt\\render_email',
			$block_type->render_email_callback
		);
	}
}
