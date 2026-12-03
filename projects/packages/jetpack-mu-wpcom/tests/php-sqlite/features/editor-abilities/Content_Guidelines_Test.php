<?php
/**
 * Tests for the content guidelines reader.
 *
 * @package automattic/jetpack-mu-wpcom
 */

use Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities\Content_Guidelines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Knowledge storage comes from Gutenberg or Jetpack, so a minimal stand-in is registered here.
 *
 * @covers \Automattic\Jetpack\Jetpack_Mu_Wpcom\Editor_Abilities\Content_Guidelines
 */
#[CoversClass( Content_Guidelines::class )]
class Content_Guidelines_Test extends TestCase {

	/**
	 * Posts to delete after the test.
	 *
	 * @var int[]
	 */
	private array $post_ids = array();

	/**
	 * Register the Knowledge stand-in.
	 */
	protected function setUp(): void {
		parent::setUp();

		register_post_type( 'wp_knowledge' ); // phpcs:ignore WordPress.NamingConventions.ValidPostTypeSlug.ReservedPrefix -- Gutenberg's Knowledge post type.
		register_taxonomy( 'wp_knowledge_type', 'wp_knowledge' );
	}

	/**
	 * Remove the posts and the stand-in.
	 */
	protected function tearDown(): void {
		foreach ( $this->post_ids as $id ) {
			wp_delete_post( $id, true );
		}
		unregister_taxonomy( 'wp_knowledge_type' );
		unregister_post_type( 'wp_knowledge' );
		parent::tearDown();
	}

	/**
	 * Store a Knowledge post.
	 *
	 * @param string $slug    Post slug.
	 * @param string $content Post content.
	 * @param string $status  Post status.
	 * @param string $type    Knowledge type.
	 */
	private function add_knowledge( string $slug, string $content, string $status = 'publish', string $type = 'guideline' ): void {
		$id = wp_insert_post(
			array(
				'post_type'    => 'wp_knowledge',
				'post_name'    => $slug,
				'post_content' => $content,
				'post_status'  => $status,
			)
		);

		wp_set_object_terms( $id, $type, 'wp_knowledge_type' );
		$this->post_ids[] = $id;
	}

	public function test_reads_category_and_block_guidelines(): void {
		$this->add_knowledge( 'guideline-copy', 'Write short sentences.' );
		$this->add_knowledge( 'guideline-block-core_image', 'Use warm colors.' );

		$this->assertSame( 'Write short sentences.', Content_Guidelines::get( 'copy' ) );
		$this->assertSame( 'Use warm colors.', Content_Guidelines::get( 'images', 'core/image' ) );
	}

	/**
	 * Callers with older stores fall back to them only when no guideline exists, not when it was cleared.
	 */
	public function test_find_tells_a_blank_guideline_from_a_missing_one(): void {
		$this->add_knowledge( 'guideline-copy', " \n" );

		$this->assertSame( " \n", Content_Guidelines::find( 'guideline-copy' ) );
		$this->assertNull( Content_Guidelines::find( 'guideline-site' ) );
	}

	/**
	 * The cases that read as "no guidelines set".
	 *
	 * @return array
	 */
	public static function unset_guidelines(): array {
		return array(
			'none stored'     => array( null ),
			'blank'           => array( " \n" ),
			'unpublished'     => array( 'Draft rules.', 'draft' ),
			'not a guideline' => array( 'A note.', 'publish', 'note' ),
		);
	}

	/**
	 * @param string|null $content Content of the stored `guideline-copy` post, or null to store none.
	 * @param string      $status  Its status.
	 * @param string      $type    Its Knowledge type.
	 * @dataProvider unset_guidelines
	 */
	#[DataProvider( 'unset_guidelines' )]
	public function test_returns_null_without_a_published_guideline( ?string $content, string $status = 'publish', string $type = 'guideline' ): void {
		if ( null !== $content ) {
			$this->add_knowledge( 'guideline-copy', $content, $status, $type );
		}

		$this->assertNull( Content_Guidelines::get( 'copy' ) );
	}
}
