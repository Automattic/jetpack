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

	/**
	 * Theme directories before use_block_theme(), or null when it did not run.
	 *
	 * @var array|null
	 */
	private $theme_directories = null;

	/**
	 * Activate a minimal on-disk block theme; the test environment's own theme is classic.
	 */
	private function use_block_theme() {
		$this->theme_directories = $GLOBALS['wp_theme_directories'];
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		search_theme_directories( true );
		$stylesheet = static function () {
			return 'cookie-consent-block-theme';
		};
		add_filter( 'stylesheet', $stylesheet );
		add_filter( 'template', $stylesheet );
	}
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
		wp_cache_delete( 'rendered', CookieConsent\CACHE_GROUP );
		wp_cache_delete( 'rendered_in_content', CookieConsent\CACHE_GROUP );
		delete_option( CookieConsent\LOOKUP_OPTION );
		remove_theme_support( 'block-templates' );
		if ( null !== $this->theme_directories ) {
			$GLOBALS['wp_theme_directories'] = $this->theme_directories;
			$this->theme_directories         = null;
			search_theme_directories( true );
		}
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
	 * Render a page's blocks, then its footer.
	 *
	 * @param string $content    Page content.
	 * @param bool   $in_content Whether to render it as post content.
	 * @return string The footer output.
	 */
	private function render_page( $content, $in_content = false ) {
		wp_cache_delete( 'rendered', CookieConsent\CACHE_GROUP );
		wp_cache_delete( 'rendered_in_content', CookieConsent\CACHE_GROUP );
		$in_content ? apply_filters( 'the_content', $content ) : do_blocks( $content );
		ob_start();
		CookieConsent\render_cookie_consent_template();
		return ob_get_clean();
	}

	/**
	 * Banner block markup.
	 *
	 * @param string $text Banner text.
	 * @return string
	 */
	private static function banner( $text ) {
		return '<!-- wp:jetpack/cookie-consent --><div class="wp-block-jetpack-cookie-consent" role="dialog"><p>' . $text . '</p><span>30</span></div><!-- /wp:jetpack/cookie-consent -->';
	}

	/**
	 * Save a template or template part for the active theme.
	 *
	 * @param string $type    wp_template or wp_template_part.
	 * @param string $slug    Slug.
	 * @param string $content Block markup.
	 * @return int Post ID.
	 */
	private static function create_template( $type, $slug, $content ) {
		$id = self::factory()->post->create(
			array(
				'post_type'    => $type,
				'post_name'    => $slug,
				'post_content' => $content,
			)
		);
		wp_set_post_terms( $id, get_stylesheet(), 'wp_theme' );
		return $id;
	}

	/**
	 * The footer prints the page's block, else the one a theme template includes; only non-block themes print the saved option.
	 */
	public function test_prints_the_page_block_or_the_template_block() {
		$this->register_block();
		add_theme_support( 'block-templates' );
		update_option( 'cookie_consent_template', self::banner( 'Saved' ) );
		$this->assertStringContainsString( '<p>Saved</p>', $this->render_page( '' ), 'A classic theme, even one whose theme.json grants block templates, keeps the saved banner.' );
		$this->assertStringContainsString( '<p>Saved</p>', $this->render_page( self::banner( 'Live' ) ), 'On a classic theme the saved banner wins over a rendered block, as on trunk.' );
		$this->use_block_theme();
		$this->assertTrue( wp_is_block_theme() );
		$this->assertSame( '', $this->render_page( '' ), 'A block theme does not print the saved copy alone.' );
		$lookups = 0;
		add_filter(
			'pre_get_block_templates',
			static function ( $templates ) use ( &$lookups ) {
				++$lookups;
				return $templates;
			}
		);
		$this->render_page( '' );
		$this->assertSame( 0, $lookups, 'The template lookup is cached until a template changes.' );

		$part = self::create_template( 'wp_template_part', 'footer', '<!-- wp:group --><div class="wp-block-group">' . self::banner( 'Part' ) . '</div><!-- /wp:group -->' );
		$this->assertSame( '', $this->render_page( '' ), 'A part no template includes is ignored.' );

		self::create_template( 'wp_template', 'index', '<!-- wp:template-part {"slug":"footer"} /-->' );
		$this->assertStringContainsString( '<p>Part</p>', $this->render_page( '' ) );

		$this->assertStringContainsString( '<p>Part</p>', $this->render_page( self::banner( 'Post' ), true ), 'Post content does not replace the site banner.' );

		$output = $this->render_page( self::banner( 'Page' ) . self::banner( 'Page' ) );
		$this->assertSame( 1, substr_count( $output, 'role="dialog"' ) );
		$this->assertStringContainsString( '<p>Page</p>', $output );

		wp_delete_post( $part, true );
		$this->assertSame( '', $this->render_page( '' ) );
		$this->assertStringContainsString( '<p>Post</p>', $this->render_page( self::banner( 'Post' ), true ) );
	}

	/**
	 * Render the saved template with Custom CSS on a page whose head already printed.
	 *
	 * @return string The footer output.
	 */
	private function render_footer_with_custom_css() {
		$this->register_block();
		$this->use_block_theme();
		wp_styles()->done[] = self::HANDLE;

		return $this->render_page( '<!-- wp:jetpack/cookie-consent {"style":{"css":"border-radius: 10px;"}} --><div class="wp-block-jetpack-cookie-consent" role="dialog" aria-modal="true"><p>Hi</p><span>30</span></div><!-- /wp:jetpack/cookie-consent -->' );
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
	 * Banner markup from a template is filtered when it prints.
	 *
	 * @dataProvider provide_templates
	 *
	 * @param string   $template  Saved template.
	 * @param string[] $fragments Fragments the result must keep.
	 */
	#[DataProvider( 'provide_templates' )]
	public function test_render_filters_banner_markup( $template, $fragments ) {
		$this->register_block();
		$this->use_block_theme();

		$this->assert_filtered( $fragments, $this->render_page( $template ) );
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
	 * Without it, a theme that includes the Footer through a pattern shows no banner on a footerless page.
	 */
	public function test_finds_a_part_included_through_a_pattern() {
		register_block_pattern(
			'cookie-consent-test/page',
			array(
				'title'   => 'Page',
				'content' => '<!-- wp:template-part {"slug":"footer"} /--><!-- wp:pattern {"slug":"cookie-consent-test/page"} /-->',
			)
		);
		$parts = array( 'footer' => self::banner( 'Footer' ) );

		$found = CookieConsent\find_block( parse_blocks( '<!-- wp:pattern {"slug":"cookie-consent-test/page"} /-->' ), $parts );
		unregister_block_pattern( 'cookie-consent-test/page' );

		$this->assertSame( CookieConsent\BLOCK_NAME, $found['blockName'] ?? null );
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
