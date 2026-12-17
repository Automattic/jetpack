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

/**
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\build_email_quote_attrs
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\extract_email_prompt_fields
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\register_block
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\render_email
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\render_email_implementation
 * @covers ::Automattic\Jetpack\Extensions\Blogging_Prompt\sanitize_email_prompt_text
 */
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\build_email_quote_attrs' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\extract_email_prompt_fields' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\register_block' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\render_email' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\render_email_implementation' )]
#[CoversFunction( 'Automattic\Jetpack\Extensions\Blogging_Prompt\sanitize_email_prompt_text' )]
class Blogging_Prompt_Block_Email_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Reset mock call logs before each test.
	 */
	public function set_up() {
		parent::set_up();
		if ( class_exists( 'Mock_WooCommerce_Text_Renderer', false ) ) {
			Mock_WooCommerce_Text_Renderer::reset();
		}
		if ( class_exists( 'Mock_WooCommerce_Quote_Renderer', false ) ) {
			Mock_WooCommerce_Quote_Renderer::reset();
		}
	}

	/**
	 * Load the WooCommerce Email Editor Text and Quote renderer mocks.
	 */
	private function load_renderer_mocks() {
		require_once __DIR__ . '/mocks/class-mock-woocommerce-text-renderer.php';
		require_once __DIR__ . '/mocks/class-mock-woocommerce-quote-renderer.php';
		Mock_WooCommerce_Text_Renderer::reset();
		Mock_WooCommerce_Quote_Renderer::reset();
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
					'blocks'  => array(
						'core/quote' => array(
							'typography' => array(
								'fontSize' => '20px',
							),
						),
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
	private static function build_saved_block_html( $label, $text, $label_class = 'jetpack-blogging-prompt__label' ) {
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
	 * Returns empty string without fataling when the WooCommerce Email Editor is not installed.
	 *
	 * Runs before any test loads the renderer mocks so no separate process is needed.
	 */
	public function test_returns_empty_when_email_editor_is_absent() {
		$this->assertFalse(
			class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Text' ),
			'This test must run before the email editor Text mock is loaded.'
		);
		$this->assertFalse(
			class_exists( '\Automattic\WooCommerce\EmailEditor\Integrations\Core\Renderer\Blocks\Quote' ),
			'This test must run before the email editor Quote mock is loaded.'
		);

		$block_html = self::build_saved_block_html( 'Daily writing prompt', 'What brings you joy?' );

		$this->assertSame(
			'',
			Blogging_Prompt\render_email( $block_html, array( 'attrs' => array() ), new stdClass() )
		);
	}

	/**
	 * Renders promptLabel as a heading and promptText in a quote block citing the responses link, omitting gravatars.
	 */
	public function test_renders_heading_and_quote_with_responses_citation_and_no_avatars() {
		$this->load_renderer_mocks();

		$block_html   = self::build_saved_block_html(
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
				'width'      => '600px',
			),
		);
		$context      = $this->create_rendering_context( '16px' );

		$rendered = Blogging_Prompt\render_email( $block_html, $parsed_block, $context );

		$this->assertCount( 2, Mock_WooCommerce_Text_Renderer::$calls );
		$this->assertCount( 1, Mock_WooCommerce_Quote_Renderer::$calls );

		$heading_call   = Mock_WooCommerce_Text_Renderer::$calls[0];
		$paragraph_call = Mock_WooCommerce_Text_Renderer::$calls[1];
		$quote_call     = Mock_WooCommerce_Quote_Renderer::$calls[0];

		$this->assertSame( '<h4 class="wp-block-heading">Daily writing prompt</h4>', $heading_call['block_content'] );
		$this->assertSame( 'core/heading', $heading_call['parsed_block']['blockName'] );
		$this->assertSame( 4, $heading_call['parsed_block']['attrs']['level'] );
		$this->assertSame( '24px', $heading_call['parsed_block']['email_attrs']['margin-top'] );
		$this->assertSame( '600px', $heading_call['parsed_block']['email_attrs']['width'] );

		$this->assertSame( '<p>What is a memory that always makes you smile?</p>', $paragraph_call['block_content'] );
		$this->assertSame( 'core/paragraph', $paragraph_call['parsed_block']['blockName'] );
		$this->assertSame( '20px', $paragraph_call['parsed_block']['attrs']['style']['typography']['fontSize'] );
		$this->assertSame( '600px', $paragraph_call['parsed_block']['email_attrs']['width'] );
		$this->assertArrayNotHasKey( 'margin-top', $paragraph_call['parsed_block']['email_attrs'] );

		$this->assertSame( 'core/quote', $quote_call['parsed_block']['blockName'] );
		$this->assertStringStartsWith( '<blockquote class="wp-block-quote">', $quote_call['block_content'] );
		$this->assertStringEndsWith( '</blockquote>', $quote_call['block_content'] );
		$this->assertStringContainsString( '<p>What is a memory that always makes you smile?</p>', $quote_call['block_content'] );
		$this->assertSame( '16px', $quote_call['parsed_block']['email_attrs']['margin-top'] );
		$this->assertSame( '600px', $quote_call['parsed_block']['email_attrs']['width'] );

		$heading_pos = strpos( $rendered, '<h4 class="wp-block-heading">Daily writing prompt</h4>' );
		$text_pos    = strpos( $rendered, '<p>What is a memory that always makes you smile?</p>' );
		$this->assertNotFalse( $heading_pos );
		$this->assertNotFalse( $text_pos );
		$this->assertLessThan( $text_pos, $heading_pos );

		$this->assertStringContainsString(
			'<cite><a href="https://wordpress.com/tag/dailyprompt-123?locale=en">View all responses</a></cite></blockquote>',
			$quote_call['block_content']
		);
		$this->assertStringNotContainsString( 'gravatar', $rendered );
		$this->assertStringNotContainsString( '<img', $rendered );
	}

	/**
	 * Leaves out the responses citation when responses are hidden or the link is not http(s).
	 *
	 * @dataProvider provide_omitted_citation_cases
	 *
	 * @param string $block_content Saved block HTML.
	 * @param array  $attrs         Block attributes.
	 */
	#[DataProvider( 'provide_omitted_citation_cases' )]
	public function test_omits_responses_citation( $block_content, $attrs ) {
		$this->load_renderer_mocks();

		$rendered = Blogging_Prompt\render_email(
			$block_content,
			array( 'attrs' => $attrs ),
			$this->create_rendering_context()
		);

		$this->assertStringContainsString( '<p>Write about today.</p>', $rendered );
		$this->assertStringNotContainsString( '<cite', Mock_WooCommerce_Quote_Renderer::$calls[0]['block_content'] );
		$this->assertStringNotContainsString( 'View all responses', $rendered );
	}

	/**
	 * Data provider for test_omits_responses_citation.
	 *
	 * @return array[]
	 */
	public static function provide_omitted_citation_cases() {
		return array(
			'showResponses false'  => array(
				self::build_saved_block_html( 'Daily writing prompt', 'Write about today.' ),
				array( 'showResponses' => false ),
			),
			'javascript link href' => array(
				str_replace(
					'https://wordpress.com/tag/dailyprompt-123?locale=en',
					'javascript:alert(1)',
					self::build_saved_block_html( 'Daily writing prompt', 'Write about today.' )
				),
				array(),
			),
		);
	}

	/**
	 * Handles Bloganuary multi-class labels and moves outer margin-top to the quote when the label is omitted.
	 *
	 * @dataProvider provide_label_visibility_cases
	 *
	 * @param string      $block_content    Saved block HTML.
	 * @param array       $attrs            Block attributes.
	 * @param string|null $expected_heading Expected heading text, or null when omitted.
	 * @param string      $expected_prompt  Expected prompt text inside the quote.
	 */
	#[DataProvider( 'provide_label_visibility_cases' )]
	public function test_label_visibility_and_bloganuary_classes( $block_content, $attrs, $expected_heading, $expected_prompt ) {
		$this->load_renderer_mocks();

		$parsed_block = array(
			'blockName'   => 'jetpack/blogging-prompt',
			'attrs'       => $attrs,
			'email_attrs' => array(
				'margin-top' => '20px',
			),
		);

		$rendered = Blogging_Prompt\render_email( $block_content, $parsed_block, $this->create_rendering_context() );

		$this->assertCount( 1, Mock_WooCommerce_Quote_Renderer::$calls );
		$quote_call = Mock_WooCommerce_Quote_Renderer::$calls[0];
		$this->assertStringContainsString( '<p>' . $expected_prompt . '</p>', $rendered );

		if ( null === $expected_heading ) {
			$this->assertCount( 1, Mock_WooCommerce_Text_Renderer::$calls );
			$this->assertSame( 'core/paragraph', Mock_WooCommerce_Text_Renderer::$calls[0]['parsed_block']['blockName'] );
			$this->assertSame( '20px', $quote_call['parsed_block']['email_attrs']['margin-top'] );
		} else {
			$this->assertCount( 2, Mock_WooCommerce_Text_Renderer::$calls );
			$this->assertSame(
				'<h4 class="wp-block-heading">' . $expected_heading . '</h4>',
				Mock_WooCommerce_Text_Renderer::$calls[0]['block_content']
			);
			$this->assertSame( '16px', $quote_call['parsed_block']['email_attrs']['margin-top'] );
		}
	}

	/**
	 * Data provider for test_label_visibility_and_bloganuary_classes.
	 *
	 * @return array[]
	 */
	public static function provide_label_visibility_cases() {
		return array(
			'bloganuary multi-class label' => array(
				self::build_saved_block_html( 'Bloganuary writing prompt', 'Share a fresh start.', 'jetpack-blogging-prompt__label is-bloganuary-icon' ),
				array(),
				'Bloganuary writing prompt',
				'Share a fresh start.',
			),
			'showLabel false hides heading even if markup exists' => array(
				self::build_saved_block_html( 'Daily writing prompt', 'Write about today.' ),
				array( 'showLabel' => false ),
				null,
				'Write about today.',
			),
			'saved HTML without label element renders quote only' => array(
				self::build_saved_block_html( '', 'Write about today.' ),
				array(),
				null,
				'Write about today.',
			),
		);
	}

	/**
	 * Carries solid background, text color, and padding onto the quote while keeping contrast safe on gradients and headings.
	 *
	 * @dataProvider provide_color_and_spacing_cases
	 *
	 * @param array       $attrs                    Block attributes.
	 * @param array       $email_attrs              Incoming email_attrs from preprocessors.
	 * @param array       $expected_quote_attrs     Expected attrs on the synthesized core/quote block.
	 * @param string|null $expected_heading_color   Expected email_attrs['color'] on heading, or null when stripped.
	 * @param string|null $expected_paragraph_color Expected email_attrs['color'] on quote paragraph, or null when stripped.
	 */
	#[DataProvider( 'provide_color_and_spacing_cases' )]
	public function test_color_and_padding_forwarding_preserves_contrast(
		$attrs,
		$email_attrs,
		$expected_quote_attrs,
		$expected_heading_color,
		$expected_paragraph_color
	) {
		$this->load_renderer_mocks();

		$block_html = self::build_saved_block_html( 'Daily writing prompt', 'What inspired you?' );

		Blogging_Prompt\render_email(
			$block_html,
			array(
				'blockName'   => 'jetpack/blogging-prompt',
				'attrs'       => $attrs,
				'email_attrs' => $email_attrs,
			),
			$this->create_rendering_context()
		);

		$heading_email_attrs   = Mock_WooCommerce_Text_Renderer::$calls[0]['parsed_block']['email_attrs'];
		$paragraph_email_attrs = Mock_WooCommerce_Text_Renderer::$calls[1]['parsed_block']['email_attrs'];
		$quote_attrs           = Mock_WooCommerce_Quote_Renderer::$calls[0]['parsed_block']['attrs'];

		$this->assertSame( $expected_quote_attrs, $quote_attrs );
		$this->assertSame( $expected_heading_color, $heading_email_attrs['color'] ?? null );
		$this->assertSame( $expected_paragraph_color, $paragraph_email_attrs['color'] ?? null );
	}

	/**
	 * Data provider for test_color_and_padding_forwarding_preserves_contrast.
	 *
	 * @return array[]
	 */
	public static function provide_color_and_spacing_cases() {
		return array(
			'solid background with light text and padding forwards to quote and keeps heading readable' => array(
				array(
					'backgroundColor' => 'contrast',
					'textColor'       => 'base',
					'style'           => array(
						'spacing' => array(
							'padding' => array(
								'top'    => '24px',
								'bottom' => '24px',
							),
						),
					),
				),
				array( 'color' => '#ffffff' ),
				array(
					'backgroundColor' => 'contrast',
					'textColor'       => 'base',
					'style'           => array(
						'spacing' => array(
							'padding' => array(
								'top'    => '24px',
								'bottom' => '24px',
							),
						),
					),
				),
				null,
				'#ffffff',
			),
			'custom hex background and text color forward to quote and keep heading readable'           => array(
				array(
					'style' => array(
						'color' => array(
							'background' => '#112233',
							'text'       => '#ffffff',
						),
					),
				),
				array( 'color' => '#ffffff' ),
				array(
					'style' => array(
						'color' => array(
							'background' => '#112233',
							'text'       => '#ffffff',
						),
					),
				),
				null,
				'#ffffff',
			),
			'gradient without solid background strips light text color to avoid invisible text'         => array(
				array(
					'gradient'  => 'midnight',
					'textColor' => 'base',
				),
				array( 'color' => '#ffffff' ),
				array(),
				null,
				null,
			),
			'text color without background applies to both heading and quote'                           => array(
				array(
					'style' => array(
						'color' => array(
							'text' => '#224466',
						),
					),
				),
				array( 'color' => '#224466' ),
				array(
					'style' => array(
						'color' => array(
							'text' => '#224466',
						),
					),
				),
				'#224466',
				'#224466',
			),
		);
	}

	/**
	 * Preserves HTML entities and comparison symbols without double-escaping while stripping unsafe tags.
	 */
	public function test_preserves_entities_and_strips_unsafe_html() {
		$this->load_renderer_mocks();

		$block_html = self::build_saved_block_html(
			'Daily &amp; weekly prompt',
			'What&#8217;s a chapter you&#8217;d title &quot;The Hard Years&quot; &amp; is 1 &lt; 2?<script>alert(1)</script>'
		);

		$rendered = Blogging_Prompt\render_email(
			$block_html,
			array( 'attrs' => array() ),
			new stdClass()
		);

		$this->assertStringContainsString( '<h4 class="wp-block-heading">Daily &amp; weekly prompt</h4>', $rendered );
		$this->assertStringContainsString(
			'<p>What’s a chapter you’d title &quot;The Hard Years&quot; &amp; is 1 &lt; 2?</p>',
			$rendered
		);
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
	 * Registers render_email_callback on the block type so the email editor invokes it.
	 */
	public function test_block_registers_render_email_callback() {
		$registry       = WP_Block_Type_Registry::get_instance();
		$previous_block = $registry->get_registered( 'jetpack/blogging-prompt' );
		if ( $previous_block ) {
			$registry->unregister( 'jetpack/blogging-prompt' );
		}

		add_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
		try {
			Blogging_Prompt\register_block();

			$block_type = $registry->get_registered( 'jetpack/blogging-prompt' );
			$this->assertInstanceOf( WP_Block_Type::class, $block_type );
			$this->assertSame(
				'Automattic\\Jetpack\\Extensions\\Blogging_Prompt\\render_email',
				$block_type->render_email_callback
			);
		} finally {
			remove_filter( 'jetpack_is_connection_ready', '__return_true', PHP_INT_MAX );
			if ( $registry->is_registered( 'jetpack/blogging-prompt' ) ) {
				$registry->unregister( 'jetpack/blogging-prompt' );
			}
			if ( $previous_block instanceof WP_Block_Type ) {
				$registry->register( $previous_block );
			}
		}
	}
}
