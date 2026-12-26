<?php
/**
 * Tests for triggers of published posts.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Engine;
use Automattic\Jetpack\Flow\Flow_Check;
use Automattic\Jetpack\Flow\Flow_Post_Type;
use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Planner;
use Automattic\Jetpack\Flow\Run_Store;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use WorDBless\BaseTestCase;

/**
 * Conditions on category, tag and author.
 *
 * @covers \Automattic\Jetpack\Flow\Triggers\Post_Triggers
 */
#[CoversClass( Post_Triggers::class )]
class Post_Triggers_Test extends BaseTestCase {

	/**
	 * Add a post type of a plugin, with its own taxonomies.
	 *
	 * @before
	 */
	#[Before]
	public function set_up_types() {
		Flow_Post_Type::register();
		Run_Store::register();
		foreach ( Run_Store::query() as $run ) {
			wp_delete_post( $run['id'], true );
		}
		register_post_type(
			'book',
			array(
				'label'    => 'Books',
				'show_ui'  => true,
				'supports' => array( 'title', 'author' ),
			)
		);
		register_post_type(
			'note',
			array(
				'label'    => 'Notes',
				'show_ui'  => true,
				'supports' => array( 'title' ),
			)
		);
		register_taxonomy( 'genre', 'book', array( 'hierarchical' => true ) );
		wp_insert_term( 'News', 'category' );
		wp_insert_term( 'Q&A', 'post_tag' );
		wp_insert_term( 'Poetry', 'genre' );
	}

	/**
	 * Keep the types and listeners from other tests.
	 *
	 * @after
	 */
	#[After]
	public function remove_types() {
		remove_all_actions( 'wp_after_insert_post' );
		unregister_taxonomy( 'genre' );
		unregister_post_type( 'book' );
		unregister_post_type( 'note' );
	}

	/**
	 * Publish the way the block editor does: categories and tags are saved last.
	 *
	 * @param array                  $post  Post.
	 * @param array<string,string[]> $terms Names by taxonomy.
	 */
	private static function publish( $post, $terms = array() ) {
		$id = wp_insert_post(
			$post + array(
				'post_title'  => 'Hello',
				'post_status' => 'publish',
			),
			true,
			false
		);
		foreach ( $terms as $taxonomy => $names ) {
			wp_set_object_terms( $id, $names, $taxonomy );
		}
		wp_after_insert_post( get_post( $id ), false, null );
	}

	/**
	 * Settings, a post, and whether the post starts the flow. Authors are 0 or 1, the first or second user.
	 *
	 * @return array
	 */
	public static function provide_posts() {
		$news   = array( 'category' => array( 'News' ) );
		$poetry = array( 'genre' => array( 'Poetry' ) );
		$book   = array( 'post_type' => 'book' );
		$page   = array( 'post_type' => 'page' );
		return array(
			'no conditions'           => array( 'post_published', array(), array(), array(), true ),
			'in the category'         => array( 'post_published', array( 'category' => 'news' ), array(), $news, true ),
			'not in the category'     => array( 'post_published', array( 'category' => 'News' ), array(), array(), false ),
			'tag with an entity'      => array( 'post_published', array( 'tag' => 'Q&A' ), array(), array( 'post_tag' => array( 'Q&A' ) ), true ),
			'all conditions must fit' => array(
				'post_published',
				array(
					'category' => 'News',
					'tag'      => 'Q&A',
				),
				array(),
				$news,
				false,
			),
			'by the author'           => array( 'page_published', array( 'author' => 0 ), $page + array( 'post_author' => 0 ), array(), true ),
			'by someone else'         => array( 'page_published', array( 'author' => 0 ), $page + array( 'post_author' => 1 ), array(), false ),
			'custom type'             => array( Post_Triggers::CUSTOM, $book, $book, array(), true ),
			'other custom type'       => array( Post_Triggers::CUSTOM, $book, array( 'post_type' => 'note' ), array(), false ),
			'post is not custom'      => array( Post_Triggers::CUSTOM, $book, array(), array(), false ),
			'own taxonomy'            => array( Post_Triggers::CUSTOM, $book + array( 'category' => 'Poetry' ), $book, $poetry, true ),
			'missing own taxonomy'    => array( Post_Triggers::CUSTOM, $book + array( 'category' => 'Poetry' ), $book, array(), false ),
		);
	}

	/**
	 * Only a post that fits every condition starts the flow.
	 *
	 * @dataProvider provide_posts
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Settings.
	 * @param array  $post    Post.
	 * @param array  $terms   Names by taxonomy.
	 * @param bool   $starts  Whether it starts the flow.
	 */
	#[DataProvider( 'provide_posts' )]
	public function test_conditions( $trigger, $config, $post, $terms, $starts ) {
		if ( isset( $config['author'] ) ) {
			$users               = array_map( array( __CLASS__, 'user' ), array( 'ana', 'bo' ) );
			$config['author']    = $users[ $config['author'] ];
			$post['post_author'] = $users[ $post['post_author'] ];
		}
		$flow = self::save( $trigger, $config );
		$this->assertTrue( $flow['enabled'], implode( ' ', array_column( $flow['missing'], 'message' ) ) );
		Engine::listen();

		self::publish( $post, $terms );

		$this->assertCount( $starts ? 1 : 0, Run_Store::query( array( 'post_parent' => $flow['id'] ) ) );
	}

	/**
	 * Add a user.
	 *
	 * @param string $login Username.
	 * @return string User ID.
	 */
	private static function user( $login ) {
		return (string) wp_insert_user(
			array(
				'user_login' => $login . wp_rand(),
				'user_pass'  => 'x',
			)
		);
	}

	/**
	 * Save an enabled flow.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Settings.
	 * @return array
	 */
	private static function save( $trigger, $config ) {
		return Flow_Store::save(
			array(
				'name'           => 'Test',
				'enabled'        => true,
				'triggers'       => array( $trigger ),
				'trigger_config' => array( $trigger => $config ),
				'steps'          => array(
					array(
						'type'   => 'webhook',
						'config' => array( 'url' => 'https://example.com/hook' ),
					),
				),
			)
		);
	}

	/**
	 * A scheduled post starts the flow once, and later edits do not.
	 */
	public function test_starts_once() {
		$flow = self::save( 'post_published', array() );
		Engine::listen();
		$id = wp_insert_post(
			array(
				'post_title'  => 'Later',
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			)
		);
		$this->assertCount( 0, Run_Store::query( array( 'post_parent' => $flow['id'] ) ) );

		wp_publish_post( $id );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Edited',
			)
		);
		$this->assertCount( 1, Run_Store::query( array( 'post_parent' => $flow['id'] ) ) );
	}

	/**
	 * A category that does not exist keeps the flow off, rather than letting every post start it.
	 */
	public function test_unknown_values_keep_the_flow_off() {
		foreach ( array( 'category', 'tag', 'author' ) as $name ) {
			$flow = self::save( 'post_published', array( $name => 'Nope' ) );
			$this->assertFalse( $flow['enabled'], $name );
			$this->assertStringContainsString( '"Nope"', $flow['missing'][0]['message'] );
		}
		$this->assertCount( 1, Flow_Check::missing( self::save( Post_Triggers::CUSTOM, array() ) ) );
	}

	/**
	 * Settings are offered only for post types that support them.
	 */
	public function test_fields_follow_the_post_type() {
		$fields = array_column( Post_Triggers::fields( Post_Triggers::CUSTOM ), null, 'name' );
		$this->assertContains( 'book', $fields['category']['showIf']['post_type'] );
		$this->assertNotContains( 'note', $fields['category']['showIf']['post_type'] );
		$this->assertNotContains( 'note', $fields['author']['showIf']['post_type'] );
		$this->assertSame( array( 'author' ), array_column( Post_Triggers::offered( Post_Triggers::fields( 'page_published' ) ), 'name' ) );

		unregister_taxonomy_for_object_type( 'post_tag', 'post' );
		$names = array_column( Post_Triggers::offered( Post_Triggers::fields( 'post_published' ) ), 'name' );
		$flow  = self::save( 'post_published', array( 'tag' => 'Q&A' ) );
		register_taxonomy_for_object_type( 'post_tag', 'post' );
		$this->assertSame( array( 'category', 'author' ), $names );
		$this->assertSame( 'Q&A', $flow['trigger_config']['post_published']['tag'] );
		$this->assertFalse( $flow['enabled'] );
	}

	/**
	 * People are asked for by first name, but only one person may match.
	 */
	public function test_finds_an_author_by_name() {
		$jane = wp_insert_user(
			array(
				'user_login'   => 'jd' . wp_rand(),
				'user_pass'    => 'x',
				'display_name' => 'Jane Doe',
			)
		);
		$this->assertSame( (string) $jane, Post_Triggers::user( 'jane' ) );
		$this->assertSame( 'Jan', Post_Triggers::user( 'Jan' ) );
	}

	/**
	 * AI picks among the post types of the site, and names the trigger.
	 */
	public function test_ai_names_a_custom_trigger() {
		$asked = '';
		add_filter(
			'jetpack_flow_pre_ai_text',
			static function ( $reply, $prompt, $instructions = '' ) use ( &$asked ) {
				$asked = $prompt . $instructions;
				return wp_json_encode(
					array(
						'flows' => array(
							array(
								'name'           => 'Books',
								'triggers'       => array( Post_Triggers::CUSTOM ),
								'trigger_config' => array(
									Post_Triggers::CUSTOM => array(
										'post_type' => 'book',
										'name'      => 'New poetry book',
										'category'  => 'Poetry',
									),
								),
								'steps'          => array( array( 'type' => 'email_user' ) ),
							),
						),
					),
					JSON_UNESCAPED_SLASHES
				);
			},
			10,
			3
		);

		$flow   = Planner::plan( 'Email me when a poetry book is out' )['flows'][0];
		$config = $flow['trigger_config'][ Post_Triggers::CUSTOM ];

		$this->assertSame( 'New poetry book', Post_Triggers::label( Post_Triggers::CUSTOM, $flow, 'Usual' ) );
		$this->assertSame( array( 'book', 'Poetry' ), array( $config['post_type'], $config['category'] ) );
		$this->assertMatchesRegularExpression( '/post_type=[a-z_|]*book/', $asked );
	}
}
