<?php

require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
require_once JETPACK__PLUGIN_DIR . 'modules/subscriptions.php';

use PHPUnit\Framework\Attributes\DataProvider;

class Jetpack_Subscribe_Overlay_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function set_up() {
		parent::set_up();
		update_option( 'jetpack_subscribe_overlay_enabled', true );
		$this->go_to( home_url( '/' ) );
	}

	public function tear_down() {
		remove_theme_support( 'disable-layout-styles' );
		wp_dequeue_style( 'subscribe-overlay-css' );
		wp_deregister_style( 'subscribe-overlay-css' );
		wp_dequeue_script( 'subscribe-overlay-js' );
		wp_deregister_script( 'subscribe-overlay-js' );
		parent::tear_down();
	}

	private function render_frontend( Jetpack_Subscribe_Overlay $overlay ) {
		ob_start();
		try {
			$overlay->add_subscribe_overlay_to_frontend();
		} finally {
			$html = ob_get_clean();
		}

		return is_string( $html ) ? $html : '';
	}

	public function test_enqueue_assets_hooks_before_wp_enqueue_stored_styles() {
		$overlay          = new Jetpack_Subscribe_Overlay();
		$overlay_priority = has_action( 'wp_enqueue_scripts', array( $overlay, 'enqueue_assets' ) );
		$styles_priority  = has_action( 'wp_enqueue_scripts', 'wp_enqueue_stored_styles' );

		$this->assertIsInt( $overlay_priority );
		$this->assertIsInt( $styles_priority );
		$this->assertLessThan( $styles_priority, $overlay_priority );
	}

	/**
	 * @dataProvider provide_overlay_templates
	 *
	 * @param string|null $template_content Saved template part content, or null for the default template.
	 * @param string      $expected_width   Expected max-width in block-supports CSS.
	 */
	#[DataProvider( 'provide_overlay_templates' )]
	public function test_enqueue_assets_registers_layout_styles_and_renders_once( $template_content, $expected_width ) {
		if ( null !== $template_content ) {
			$template_id = self::factory()->post->create(
				array(
					'post_type'    => 'wp_template_part',
					'post_name'    => Jetpack_Subscribe_Overlay::BLOCK_TEMPLATE_PART_SLUG,
					'post_status'  => 'publish',
					'post_content' => $template_content,
				)
			);
			wp_set_post_terms( $template_id, get_stylesheet(), 'wp_theme' );
		}

		$group_count = 0;
		add_filter(
			'render_block_core/group',
			static function ( $block_content ) use ( &$group_count ) {
				++$group_count;
				return $block_content;
			}
		);

		$overlay = new Jetpack_Subscribe_Overlay();
		$overlay->enqueue_assets();
		$stored_css = wp_style_engine_get_stylesheet_from_context( 'block-supports' );
		$html       = $this->render_frontend( $overlay );

		$this->assertSame( 1, $group_count, 'Overlay template part should render once across enqueue_assets and wp_footer.' );
		$this->assertFalse( wp_styles()->get_data( 'subscribe-overlay-css', 'after' ) );
		$this->assertSame( 1, preg_match( '/wp-container-core-group-is-layout-[a-z0-9]+/', $html, $matches ) );
		$this->assertMatchesRegularExpression(
			'/\.' . preg_quote( $matches[0], '/' ) . '[^{]*\{[^}]*max-width:\s*' . preg_quote( $expected_width, '/' ) . '/',
			$stored_css
		);
	}

	/**
	 * @return array
	 */
	public static function provide_overlay_templates() {
		return array(
			'default template (400px)'      => array( null, '400px' ),
			'custom wider template (720px)' => array(
				'<!-- wp:group {"layout":{"type":"constrained","contentSize":"720px"}} --><div class="wp-block-group"><!-- wp:paragraph --><p>Custom wide overlay</p><!-- /wp:paragraph --></div><!-- /wp:group -->',
				'720px',
			),
		);
	}

	public function test_disable_layout_styles_theme_adds_400px_fallback_style() {
		add_theme_support( 'disable-layout-styles' );

		$overlay = new Jetpack_Subscribe_Overlay();
		$overlay->enqueue_assets();

		$inline_styles = wp_styles()->get_data( 'subscribe-overlay-css', 'after' );
		$this->assertIsArray( $inline_styles );
		$this->assertStringContainsString( '.jetpack-subscribe-overlay__content { max-width: 400px; }', implode( "\n", $inline_styles ) );
	}

	public function test_frontend_renders_fallback_without_enqueue_assets() {
		$overlay = new Jetpack_Subscribe_Overlay();
		$html    = $this->render_frontend( $overlay );

		$this->assertStringContainsString( 'jetpack-subscribe-overlay__content', $html );
		$this->assertStringContainsString( 'jetpack-subscribe-overlay__to-content', $html );
	}
}
