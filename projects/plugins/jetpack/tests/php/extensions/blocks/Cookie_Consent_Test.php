<?php
/**
 * Cookie Consent block tests.
 *
 * @package automattic/jetpack
 */

use Automattic\Jetpack\Extensions\CookieConsent;
use PHPUnit\Framework\Attributes\DataProvider;

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/cookie-consent/cookie-consent.php';

/**
 * Cookie Consent block tests.
 */
class Cookie_Consent_Test extends \WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	const HANDLE = 'wp-block-custom-css';

	/**
	 * Reset the core handle between tests.
	 */
	public function tear_down() {
		wp_dequeue_style( self::HANDLE );
		wp_deregister_style( self::HANDLE );
		wp_styles()->done = array_diff( wp_styles()->done, array( self::HANDLE ) );
		unset( $_COOKIE[ CookieConsent\COOKIE_NAME ] );
		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'jetpack/cookie-consent' ) ) {
			unregister_block_type( 'jetpack/cookie-consent' );
		}

		parent::tear_down();
	}

	/**
	 * Register the handle and mark it printed, as after wp_head.
	 *
	 * @param string $rule Rule queued before the footer render.
	 */
	private function print_head_with( $rule ) {
		wp_register_style( self::HANDLE, false, array(), '1.0' );
		wp_add_inline_style( self::HANDLE, $rule );
		wp_enqueue_style( self::HANDLE );
		wp_styles()->done[] = self::HANDLE;
	}

	/**
	 * The helper returns no rules when core never registered the handle.
	 */
	public function test_get_custom_css_rules_empty_without_handle() {
		$this->assertSame( array(), CookieConsent\get_custom_css_rules() );
	}

	/**
	 * Only rules queued after the snapshot are printed.
	 */
	public function test_prints_only_new_rules_when_head_is_done() {
		$this->print_head_with( '.a{color:red}' );
		$before = CookieConsent\get_custom_css_rules();
		// wp_add_inline_style() rejects the tag, so queue it directly as another plugin could.
		wp_styles()->add_data( self::HANDLE, 'after', array_merge( $before, array( '.b{color:blue}</</stylestyle><script>x</script>' ) ) );

		ob_start();
		CookieConsent\print_late_custom_css_rules( $before );
		$output = ob_get_clean();

		$this->assertStringContainsString( '.b{color:blue}', $output );
		$this->assertStringNotContainsString( '.a{color:red}', $output );
		$this->assertSame( 1, substr_count( strtolower( $output ), '</style' ) );
	}

	/**
	 * Core prints the rules itself when the handle has not printed yet.
	 */
	public function test_prints_nothing_when_head_is_not_done() {
		wp_register_style( self::HANDLE, false, array(), '1.0' );
		wp_add_inline_style( self::HANDLE, '.b{color:blue}' );

		ob_start();
		CookieConsent\print_late_custom_css_rules( array() );
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	/**
	 * Register the block with its real render callback.
	 */
	private function register_block() {
		register_block_type(
			'jetpack/cookie-consent',
			array(
				'render_callback' => 'Automattic\Jetpack\Extensions\CookieConsent\load_assets',
				'attributes'      => array(
					'render_from_template' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Render the placed block, as a template part holding it would before the footer.
	 */
	private function render_placed_block() {
		do_blocks( '<!-- wp:jetpack/cookie-consent /-->' );
	}

	/**
	 * Render the saved template with Custom CSS on a page whose head already printed.
	 *
	 * @return string The footer output.
	 */
	private function render_footer_with_custom_css() {
		$this->register_block();
		update_option(
			'cookie_consent_template',
			'<!-- wp:jetpack/cookie-consent {"style":{"css":"border-radius: 10px;"}} --><div class="wp-block-jetpack-cookie-consent" role="dialog" aria-modal="true"><p>Hi</p><span>30</span></div><!-- /wp:jetpack/cookie-consent -->'
		);
		wp_styles()->done[] = self::HANDLE;
		$this->render_placed_block();

		ob_start();
		CookieConsent\render_cookie_consent_template();
		return ob_get_clean();
	}

	/**
	 * A saved banner whose block was removed outside the editor canvas no longer renders.
	 */
	public function test_prints_nothing_without_a_placed_block() {
		$this->register_block();
		self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => '<!-- wp:jetpack/cookie-consent /-->',
			)
		);
		update_option( 'cookie_consent_template', '<!-- wp:jetpack/cookie-consent --><div class="wp-block-jetpack-cookie-consent" role="dialog"><p>Hi</p><span>30</span></div><!-- /wp:jetpack/cookie-consent -->' );

		ob_start();
		CookieConsent\render_cookie_consent_template();

		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * A page whose template leaves out the block still gets the banner, until the block is removed from where it was placed.
	 *
	 * @dataProvider provide_placements
	 *
	 * @param string      $post_type     Post type holding the block.
	 * @param string|null $referenced_by Post type that references it, as a synced pattern needs.
	 */
	#[DataProvider( 'provide_placements' )]
	public function test_prints_banner_while_the_block_is_placed( $post_type, $referenced_by ) {
		$this->register_block();
		update_option( 'cookie_consent_template', '<!-- wp:jetpack/cookie-consent --><div class="wp-block-jetpack-cookie-consent" role="dialog"><p>Hi</p><span>30</span></div><!-- /wp:jetpack/cookie-consent -->' );
		$placement = self::factory()->post->create(
			array(
				'post_type'    => $post_type,
				'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:jetpack/cookie-consent /--></div><!-- /wp:group -->',
			)
		);
		$part      = $referenced_by ? self::factory()->post->create(
			array(
				'post_type'    => $referenced_by,
				'post_content' => '<!-- wp:block {"ref":' . $placement . '} /-->',
			)
		) : $placement;
		wp_set_post_terms( $part, get_stylesheet(), 'wp_theme' );

		ob_start();
		CookieConsent\render_cookie_consent_template();
		$this->assertStringContainsString( 'role="dialog"', ob_get_clean() );

		wp_update_post(
			array(
				'ID'           => $placement,
				'post_content' => '<!-- wp:paragraph --><p>Footer</p><!-- /wp:paragraph -->',
			)
		);

		// The footer render above counts as a block render, so ask the lookup directly.
		$this->assertFalse( CookieConsent\is_block_placed() );
	}

	/**
	 * Places the Site Editor can put the block.
	 *
	 * @return array[]
	 */
	public static function provide_placements() {
		return array(
			'template part'                => array( 'wp_template_part', null ),
			'page'                         => array( 'page', null ),
			'synced pattern in a template' => array( 'wp_block', 'wp_template_part' ),
			'synced pattern in a page'     => array( 'wp_block', 'page' ),
		);
	}

	/**
	 * Sites without a saved banner skip the placement lookup.
	 */
	public function test_skips_placement_lookup_without_a_saved_banner() {
		CookieConsent\render_cookie_consent_template();

		$this->assertFalse( get_transient( CookieConsent\PLACED_KEY ) );
	}

	/**
	 * The banner carries the class that the printed rule targets.
	 */
	public function test_banner_has_the_class_its_printed_rule_targets() {
		if ( ! function_exists( 'wp_render_custom_css_support_styles' ) ) {
			$this->markTestSkipped( 'Block Custom CSS needs WordPress 7.0.' );
		}

		$output = $this->render_footer_with_custom_css();

		$this->assertSame( 1, preg_match( '/<style id="jetpack-cookie-consent-custom-css">:root :where\(\.(wp-custom-css-[0-9a-f]+)\)\{border-radius: 10px;\}<\/style>/', $output, $matches ), $output );
		$tags = new WP_HTML_Tag_Processor( $output );
		$tags->next_tag( 'style' );
		$tags->next_tag();
		$this->assertSame( 'dialog', $tags->get_attribute( 'role' ) );
		$this->assertTrue( $tags->has_class( $matches[1] ) );
	}

	/**
	 * Templates for the sanitizing tests.
	 *
	 * Fragments rather than exact markup, since kses output (attribute order, script text) varies by WordPress version.
	 *
	 * @return array[] Saved template, and fragments the result must keep; none means the result is empty.
	 */
	public static function provide_templates() {
		return array(
			'banner kept'         => array(
				'<!-- wp:jetpack/cookie-consent {"consentExpiryDays":30} --><div class="wp-block-jetpack-cookie-consent alignwide has-text-color has-background" style="color:var(--wp--preset--color--contrast);background-color:var(--wp--preset--color--tertiary);padding-top:1em" role="dialog" aria-modal="true"><p>Privacy &amp; Cookies: see <a href="https://example.com/cookies/">Cookie Policy</a>.</p><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Accept</a></div><!-- /wp:button --><span>30</span></div><!-- /wp:jetpack/cookie-consent -->',
				array( 'role="dialog"', 'aria-modal="true"', 'style="color:var(--wp--preset--color--contrast', 'Privacy &amp; Cookies', '<a href="https://example.com/cookies/">Cookie Policy</a>', '<a class="wp-block-button__link wp-element-button">Accept</a>', '<span>30</span>' ),
			),
			'handler stripped'    => array(
				'<!-- wp:jetpack/cookie-consent --><div class="wp-block-jetpack-cookie-consent"><img src="x" onerror="alert(1)"><script>alert(2)</script></div><!-- /wp:jetpack/cookie-consent -->',
				array( '<div class="wp-block-jetpack-cookie-consent">', '<img src="x">' ),
			),
			'other block dropped' => array( '<!-- wp:html --><script>alert(1)</script><!-- /wp:html -->', array() ),
			'freeform dropped'    => array( '<script>alert(1)</script>', array() ),
		);
	}

	/**
	 * Assert the markup has no script and keeps every fragment.
	 *
	 * @param string[] $fragments Fragments the markup must keep; none means it must be empty.
	 * @param string   $markup    Sanitized or rendered markup.
	 */
	private function assert_filtered( $fragments, $markup ) {
		if ( ! $fragments ) {
			$this->assertSame( '', $markup );
			return;
		}
		$this->assertStringNotContainsString( 'onerror', $markup );
		$this->assertStringNotContainsString( '<script', $markup );
		foreach ( $fragments as $fragment ) {
			$this->assertStringContainsString( $fragment, $markup );
		}
	}

	/**
	 * The setting keeps only a filtered Cookie Consent block.
	 *
	 * @dataProvider provide_templates
	 *
	 * @param string   $template  Saved template.
	 * @param string[] $fragments Fragments the result must keep.
	 */
	#[DataProvider( 'provide_templates' )]
	public function test_sanitize_template( $template, $fragments ) {
		CookieConsent\cookie_consent_register_settings();
		update_option( 'cookie_consent_template', $template );

		$this->assert_filtered( $fragments, get_option( 'cookie_consent_template' ) );
	}

	/**
	 * A template saved before the setting was sanitized is filtered when it renders.
	 *
	 * @dataProvider provide_templates
	 *
	 * @param string   $template  Saved template.
	 * @param string[] $fragments Fragments the result must keep.
	 */
	#[DataProvider( 'provide_templates' )]
	public function test_render_filters_unsanitized_template( $template, $fragments ) {
		$this->register_block();
		// Bypass the sanitize callback, as a value stored before it existed would.
		remove_all_filters( 'sanitize_option_cookie_consent_template' );
		update_option( 'cookie_consent_template', $template );
		$this->render_placed_block();

		ob_start();
		CookieConsent\render_cookie_consent_template();

		$this->assert_filtered( $fragments, ob_get_clean() );
	}

	/**
	 * Block Custom CSS is kept only for users who can edit CSS, as core does for posts.
	 *
	 * @dataProvider provide_edit_css
	 *
	 * @param bool $can_edit_css Whether the saving user can edit CSS.
	 */
	#[DataProvider( 'provide_edit_css' )]
	public function test_sanitize_template_custom_css( $can_edit_css ) {
		if ( $can_edit_css ) {
			// Run last: jetpack-mu-wpcom remaps edit_css to edit_theme_options at priority 20.
			add_filter(
				'map_meta_cap',
				static function ( $caps, $cap ) {
					return 'edit_css' === $cap ? array( 'exist' ) : $caps;
				},
				PHP_INT_MAX,
				2
			);
			wp_set_current_user( self::factory()->user->create() );
		}
		CookieConsent\cookie_consent_register_settings();
		update_option(
			'cookie_consent_template',
			'<!-- wp:jetpack/cookie-consent {"style":{"css":"body { display: none; }"}} --><div class="wp-block-jetpack-cookie-consent"><p>Hi</p><!-- wp:button {"style":{"css":"color: red;"}} --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button">Accept</a></div><!-- /wp:button --></div><!-- /wp:jetpack/cookie-consent -->'
		);

		$blocks = parse_blocks( get_option( 'cookie_consent_template' ) );
		$this->assertSame( 'jetpack/cookie-consent', $blocks[0]['blockName'] );
		$this->assertSame( $can_edit_css ? 'body { display: none; }' : null, $blocks[0]['attrs']['style']['css'] ?? null );
		$this->assertSame( $can_edit_css ? 'color: red;' : null, $blocks[0]['innerBlocks'][0]['attrs']['style']['css'] ?? null );
	}

	/**
	 * Whether the saving user can edit CSS.
	 *
	 * @return array[]
	 */
	public static function provide_edit_css() {
		return array(
			'cannot edit css' => array( false ),
			'can edit css'    => array( true ),
		);
	}

	/**
	 * A visitor who already accepted gets neither the banner nor its CSS.
	 */
	public function test_prints_nothing_once_consent_is_given() {
		if ( ! function_exists( 'wp_render_custom_css_support_styles' ) ) {
			$this->markTestSkipped( 'Block Custom CSS needs WordPress 7.0.' );
		}

		$_COOKIE[ CookieConsent\COOKIE_NAME ] = '1';

		$this->assertSame( '', $this->render_footer_with_custom_css() );
	}
}
