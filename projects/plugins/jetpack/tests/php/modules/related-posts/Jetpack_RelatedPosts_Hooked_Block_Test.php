<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../../../modules/related-posts/jetpack-related-posts.php';
require_once __DIR__ . '/../../../../modules/related-posts/class-jetpack-relatedposts-hooked-block.php';

/**
 * @covers Jetpack_RelatedPosts_Hooked_Block
 */
#[CoversClass( Jetpack_RelatedPosts_Hooked_Block::class )]
class Jetpack_RelatedPosts_Hooked_Block_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	/**
	 * Theme directories before the test registered the core fixtures.
	 *
	 * @var string[]
	 */
	private $theme_directories;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		$this->theme_directories = $GLOBALS['wp_theme_directories'];
		register_theme_directory( DIR_TESTDATA . '/themedir1' );
		switch_theme( 'block-theme' );
		$this->reset_options();
		Jetpack_RelatedPosts_Hooked_Block::init();
	}

	/**
	 * Tear down.
	 */
	public function tear_down() {
		$GLOBALS['wp_theme_directories'] = $this->theme_directories;
		Jetpack_Options::delete_option( 'relatedposts' );
		$this->reset_options();

		parent::tear_down();
	}

	/**
	 * Clear the options the singleton caches.
	 */
	private function reset_options() {
		$options = new ReflectionProperty( Jetpack_RelatedPosts::class, 'options' );
		// @todo Remove this call once we no longer need to support PHP <8.1.
		if ( PHP_VERSION_ID < 80100 ) {
			$options->setAccessible( true );
		}
		$options->setValue( Jetpack_RelatedPosts::init(), null );
	}

	/**
	 * Build a template.
	 *
	 * @param string $slug    Template slug.
	 * @param string $content Template content.
	 * @param string $type    Template type.
	 */
	private function template( $slug, $content = '<!-- wp:post-content /-->', $type = 'wp_template' ) {
		$template          = new WP_Block_Template();
		$template->slug    = $slug;
		$template->type    = $type;
		$template->content = $content;

		return $template;
	}

	/**
	 * Run the hook for the post content, after it.
	 *
	 * @param mixed $context Template or pattern array.
	 */
	private function hooked( $context ) {
		return Jetpack_RelatedPosts_Hooked_Block::hook_block_types( array(), 'after', 'core/post-content', $context );
	}

	/**
	 * Which contexts get the block.
	 */
	public static function provide_contexts() {
		return array(
			'single template'           => array( 'template', 'single', true ),
			'single-post template'      => array( 'template', 'single-post', true ),
			'one post template'         => array( 'template', 'single-post-hello', true ),
			'custom post type template' => array( 'template', 'single-book', false ),
			'page template'             => array( 'template', 'page', false ),
			'template part'             => array( 'part', 'single', false ),
			'standalone single pattern' => array( 'pattern', 'single', false ),
			'pattern for pages'         => array( 'pattern', 'page', false ),
		);
	}

	/**
	 * @dataProvider provide_contexts
	 *
	 * @param string $kind     Context kind.
	 * @param string $slug     Slug or template type.
	 * @param bool   $expected Whether the block is hooked.
	 */
	#[DataProvider( 'provide_contexts' )]
	public function test_hooks_by_context( $kind, $slug, $expected ) {
		if ( 'pattern' === $kind ) {
			$context = array(
				'content'       => '<!-- wp:post-content /-->',
				'templateTypes' => array( $slug ),
			);
		} else {
			$context = $this->template( $slug, '<!-- wp:post-content /-->', 'part' === $kind ? 'wp_template_part' : 'wp_template' );
		}

		$this->assertSame( $expected ? array( 'jetpack/related-posts' ) : array(), $this->hooked( $context ) );
	}

	/**
	 * Only the position after the post content, and only that anchor.
	 */
	public function test_ignores_other_positions_and_anchors() {
		$template = $this->template( 'single' );

		$this->assertSame( array(), Jetpack_RelatedPosts_Hooked_Block::hook_block_types( array(), 'before', 'core/post-content', $template ) );
		$this->assertSame( array(), Jetpack_RelatedPosts_Hooked_Block::hook_block_types( array(), 'after', 'core/paragraph', $template ) );
	}

	/**
	 * The "Show related content after posts" switch.
	 */
	public function test_not_hooked_when_setting_is_off() {
		Jetpack_Options::update_option( 'relatedposts', array( 'enabled' => false ) );

		$this->assertSame( array(), $this->hooked( $this->template( 'single' ) ) );
	}

	/**
	 * Classic themes keep the module's appended markup.
	 */
	public function test_not_hooked_on_classic_theme() {
		switch_theme( 'default' );

		$this->assertSame( array(), $this->hooked( $this->template( 'single' ) ) );
	}

	/**
	 * Block Hooks do not check for an existing block, so the class does.
	 */
	public function test_not_hooked_when_already_placed() {
		$content = '<!-- wp:post-content /--><!-- wp:jetpack/related-posts /-->';
		$path    = get_temp_dir() . 'jp-related-posts-pattern.php';
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents

		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertSame( array(), $this->hooked( $this->template( 'single', $content ) ) );
		$this->assertSame(
			array(),
			$this->hooked(
				array(
					'content'       => $content,
					'templateTypes' => array( 'single' ),
				)
			)
		);
		$this->assertSame(
			array(),
			$this->hooked(
				array(
					'filePath'      => $path,
					'templateTypes' => array( 'single' ),
				)
			)
		);

		unlink( $path );
	}

	/**
	 * Cases for the module options mapped to block attributes.
	 */
	public static function provide_options() {
		return array(
			'defaults'    => array(
				array(),
				array(
					'postLayout'        => 'grid',
					'displayDate'       => true,
					'displayThumbnails' => false,
					'displayContext'    => true,
					'postsToShow'       => 3,
				),
				'Related',
			),
			'customized'  => array(
				array(
					'layout'          => 'list',
					'show_date'       => false,
					'show_thumbnails' => true,
					'show_context'    => false,
					'size'            => 5,
					'headline'        => 'More to read',
				),
				array(
					'postLayout'        => 'list',
					'displayDate'       => false,
					'displayThumbnails' => true,
					'displayContext'    => false,
					'postsToShow'       => 5,
				),
				'More to read',
			),
			'no headline' => array(
				array( 'show_headline' => false ),
				array(
					'postLayout'        => 'grid',
					'displayDate'       => true,
					'displayThumbnails' => false,
					'displayContext'    => true,
					'postsToShow'       => 3,
				),
				null,
			),
		);
	}

	/**
	 * @dataProvider provide_options
	 *
	 * @param array       $options  Stored options.
	 * @param array       $expected Expected block attributes.
	 * @param string|null $headline Expected headline, if any.
	 */
	#[DataProvider( 'provide_options' )]
	public function test_builds_block_from_options( $options, $expected, $headline ) {
		Jetpack_Options::update_option( 'relatedposts', $options );

		$block = Jetpack_RelatedPosts_Hooked_Block::build_block(
			array(
				'blockName'    => 'jetpack/related-posts',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			'jetpack/related-posts',
			'after',
			array( 'blockName' => 'core/post-content' )
		);

		$this->assertSame( $expected, $block['attrs'] );

		if ( null === $headline ) {
			$this->assertSame( array(), $block['innerBlocks'] );
		} else {
			$this->assertSame( 'core/heading', $block['innerBlocks'][0]['blockName'] );
			$this->assertSame( 3, $block['innerBlocks'][0]['attrs']['level'] );
			$this->assertStringContainsString( $headline, $block['innerBlocks'][0]['innerHTML'] );
		}
	}

	/**
	 * @dataProvider provide_frontend_contexts
	 */
	#[DataProvider( 'provide_frontend_contexts' )]
	public function test_fallback_templates_on_frontend( $post_type, $slug, $expected ) {
		$id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		$this->go_to( get_permalink( $id ) );
		$this->assertSame( $expected ? array( 'jetpack/related-posts' ) : array(), $this->hooked( $this->template( $slug ) ) );
	}

	public static function provide_frontend_contexts() {
		return array(
			'post singular' => array( 'post', 'singular', true ),
			'post index'    => array( 'post', 'index', true ),
			'page singular' => array( 'page', 'singular', false ),
			'page index'    => array( 'page', 'index', false ),
		);
	}

	/**
	 * @dataProvider provide_template_placements
	 */
	#[DataProvider( 'provide_template_placements' )]
	public function test_editor_template_placements( $slug, $content, $expected, $manual ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$patterns = array(
			'jetpack-test/anchor' => '<!-- wp:post-content /-->',
			'jetpack-test/manual' => '<!-- wp:jetpack/related-posts {"postsToShow":5} /-->',
			'jetpack-test/nested' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:pattern {"slug":"jetpack-test/anchor"} /--><!-- wp:pattern {"slug":"jetpack-test/manual"} /--></div><!-- /wp:group -->',
		);
		foreach ( $patterns as $name => $pattern_content ) {
			register_block_pattern(
				$name,
				array(
					'title'   => $name,
					'content' => $pattern_content,
				)
			);
		}

		$manual_content = $patterns['jetpack-test/manual'];
		$synced_id      = self::factory()->post->create(
			array(
				'post_type'    => 'wp_block',
				'post_content' => $manual_content,
			)
		);
		$part_id        = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'related-fixture',
				'post_content' => $manual_content,
			)
		);
		wp_set_object_terms( $part_id, get_stylesheet(), 'wp_theme' );
		$content = str_replace( 'SYNCED_ID', (string) $synced_id, $content );

		try {
			$id = self::factory()->post->create(
				array(
					'post_type'    => 'wp_template',
					'post_name'    => $slug,
					'post_content' => $content,
				)
			);
			wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );

			$request = new WP_REST_Request( 'GET', '/wp/v2/templates/' . get_stylesheet() . '//' . $slug );
			$request->set_param( 'context', 'edit' );
			$request->set_param( '_fields', 'content.raw' );
			$response = rest_do_request( $request );

			$this->assertSame( 200, $response->get_status() );
			$data = $response->get_data();
			$this->assertArrayNotHasKey( 'slug', $data );
			$this->assertSame( 'content.raw', $request->get_param( '_fields' ) );
			$raw = $data['content']['raw'];
			$this->assertSame( $expected, substr_count( $raw, '<!-- wp:jetpack/related-posts' ) );
			$this->assertStringNotContainsString( 'jetpackRelatedPostsHooked', $raw );
			if ( $manual ) {
				$this->assertStringContainsString( '"postsToShow":5', $raw );
			} elseif ( $expected ) {
				$this->assertStringContainsString( '<!-- wp:heading {"level":3} -->', $raw );
			}
		} finally {
			foreach ( array_keys( $patterns ) as $name ) {
				unregister_block_pattern( $name );
			}
		}
	}

	public static function provide_template_placements() {
		$anchor         = '<!-- wp:post-content /-->';
		$pattern        = '<!-- wp:pattern {"slug":"jetpack-test/anchor"} /-->';
		$manual         = '<!-- wp:jetpack/related-posts {"postsToShow":5} /-->';
		$manual_pattern = '<!-- wp:pattern {"slug":"jetpack-test/manual"} /-->';

		return array(
			'direct anchor'                => array( 'single', $anchor, 1, false ),
			'untyped pattern anchor'       => array( 'single', $pattern, 1, false ),
			'direct anchor manual pattern' => array( 'single', $anchor . $manual_pattern, 1, true ),
			'pattern anchor manual block'  => array( 'single', $pattern . $manual, 1, true ),
			'nested manual pattern'        => array( 'single', '<!-- wp:pattern {"slug":"jetpack-test/nested"} /-->', 1, true ),
			'repeated anchor pattern'      => array( 'single', $pattern . $pattern, 1, false ),
			'manual in synced pattern'     => array( 'single', $pattern . '<!-- wp:block {"ref":SYNCED_ID} /-->', 0, false ),
			'manual in template part'      => array( 'single', $anchor . '<!-- wp:template-part {"slug":"related-fixture"} /-->', 0, false ),
			'generic editor index'         => array( 'index', $pattern, 0, false ),
			'generic editor singular'      => array( 'singular', $pattern, 0, false ),
			'page editor'                  => array( 'page', $pattern, 0, false ),
			'custom post type editor'      => array( 'single-book', $pattern, 0, false ),
			'ignored hook'                 => array( 'single', '<!-- wp:post-content {"metadata":{"ignoredHookedBlocks":["jetpack/related-posts"]}} /-->', 0, false ),
		);
	}

	/**
	 * @dataProvider provide_rendered_placements
	 */
	#[DataProvider( 'provide_rendered_placements' )]
	public function test_frontend_deduplicates_rendered_blocks( $manual ) {
		global $_wp_current_template_content;
		$previous_content = $_wp_current_template_content;
		$this->go_to( get_permalink( self::factory()->post->create() ) );

		$anchor  = '<!-- wp:post-content /-->';
		$pattern = '<!-- wp:pattern {"slug":"jetpack-test/anchor"} /-->';
		register_block_pattern(
			'jetpack-test/anchor',
			array(
				'title'   => 'Post content',
				'content' => $anchor,
			)
		);

		$content = $pattern . $pattern;
		if ( $manual ) {
			$synced_id = self::factory()->post->create(
				array(
					'post_type'    => 'wp_block',
					'post_content' => '<!-- wp:jetpack/related-posts {"postsToShow":5} /-->',
				)
			);
			$content  .= '<!-- wp:block {"ref":' . $synced_id . '} /-->';
		}

		$original = WP_Block_Type_Registry::get_instance()->get_registered( 'jetpack/related-posts' );
		if ( $original ) {
			unregister_block_type( 'jetpack/related-posts' );
		}
		register_block_type(
			'jetpack/related-posts',
			array(
				'attributes'      => array(
					'postsToShow' => array(
						'type'    => 'number',
						'default' => 3,
					),
				),
				'render_callback' => static function ( $attributes ) {
					return '<div class="related-fixture">' . (int) $attributes['postsToShow'] . '</div>';
				},
			)
		);

		try {
			$_wp_current_template_content = apply_block_hooks_to_content( $content, $this->template( 'single', $content ) );
			Jetpack_RelatedPosts_Hooked_Block::deduplicate_rendered_blocks( 'template-canvas.php' );
			$output = do_blocks( $_wp_current_template_content );
			$this->assertSame( 1, substr_count( $output, 'class="related-fixture"' ) );
			$this->assertStringContainsString( '<div class="related-fixture">' . ( $manual ? 5 : 3 ) . '</div>', $output );
		} finally {
			unregister_block_type( 'jetpack/related-posts' );
			if ( $original ) {
				register_block_type( $original );
			}
			unregister_block_pattern( 'jetpack-test/anchor' );
			$_wp_current_template_content = $previous_content;
		}
	}

	public static function provide_rendered_placements() {
		return array(
			'repeated anchor' => array( false ),
			'synced manual'   => array( true ),
		);
	}
}
