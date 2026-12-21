<?php
/**
 * Blogging Prompts unit tests.
 *
 * @package automattic/jetpack
 */

require_once JETPACK__PLUGIN_DIR . '/_inc/blogging-prompts.php';

/**
 * Class for testing Jetpack Blogging Prompt functions.
 */
class Jetpack_Blogging_Prompts_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;

	public function test_adds_post_meta_and_tags_when_answering_prompt() {
		$prompt_id = 1234;

		$handle = \Patchwork\redefine( 'jetpack_get_blogging_prompt_by_id', \Patchwork\always( array( 'id' => $prompt_id ) ) );

		// Simulate the editor screen to create a new post() .
		set_current_screen( 'post-new' );
		$_GET['answer_prompt'] = $prompt_id;

		$post_id = wp_insert_post(
			array(
				'post_content' => 'Draft response.',
				'post_type'    => 'post',
				'post_status'  => 'draft',
			)
		);

		$prompt_meta = get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true );
		$post_tags   = wp_get_post_tags( $post_id, array( 'fields' => 'slugs' ) );

		$this->assertEquals( $prompt_id, $prompt_meta );
		$this->assertContains( 'dailyprompt', $post_tags );
		$this->assertContains( "dailyprompt-{$prompt_id}", $post_tags );

		\Patchwork\restore( $handle );
	}

	public function test_dont_add_post_meta_or_tags_when_answering_invalid_prompt() {
		$prompt_id = 999;

		$handle = \Patchwork\redefine( 'jetpack_get_blogging_prompt_by_id', \Patchwork\always( null ) );

		// Simulate the editor screen to create a new post() .
		set_current_screen( 'post-new' );
		$_GET['answer_prompt'] = $prompt_id;

		$post_id = wp_insert_post(
			array(
				'post_content' => 'Draft response.',
				'post_type'    => 'post',
				'post_status'  => 'draft',
			)
		);

		$prompt_meta = get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true );
		$post_tags   = wp_get_post_tags( $post_id, array( 'fields' => 'slugs' ) );

		$this->assertSame( '', $prompt_meta );
		$this->assertEmpty( $post_tags );

		\Patchwork\restore( $handle );
	}

	/**
	 * Creates the auto-draft and default content the way post-new.php does.
	 *
	 * @param int $prompt_id Prompt ID in the `answer_prompt` query arg.
	 * @return string The new post's default content.
	 */
	protected function get_default_content_for_prompt_answer( $prompt_id ) {
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'jetpack/blogging-prompt' ) ) {
			register_block_type( 'jetpack/blogging-prompt' );
		}

		set_current_screen( 'post-new' );
		$_GET['answer_prompt'] = $prompt_id;

		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Auto Draft',
				'post_type'   => 'post',
				'post_status' => 'auto-draft',
			)
		);

		$content = apply_filters( 'default_content', '', get_post( $post_id ) );

		unset( $_GET['answer_prompt'] );

		return $content;
	}

	public function test_seeds_prompt_block_when_answering_prompt() {
		$prompt_id = 1234;
		$handle    = \Patchwork\redefine( 'jetpack_get_blogging_prompt_by_id', \Patchwork\always( array( 'id' => $prompt_id ) ) );

		$blocks = parse_blocks( $this->get_default_content_for_prompt_answer( $prompt_id ) );

		\Patchwork\restore( $handle );

		$this->assertSame( 'jetpack/blogging-prompt', $blocks[0]['blockName'] );
		$this->assertSame(
			array(
				'promptId'  => $prompt_id,
				'tagsAdded' => true,
			),
			$blocks[0]['attrs']
		);
	}

	public function test_dont_seed_prompt_block_when_answering_invalid_prompt() {
		$handle = \Patchwork\redefine( 'jetpack_get_blogging_prompt_by_id', \Patchwork\always( null ) );

		$content = $this->get_default_content_for_prompt_answer( 999 );

		\Patchwork\restore( $handle );

		$this->assertSame( '', $content );
	}

	public function test_adds_post_meta_and_tags_on_rest_create() {
		$prompt_id = 1234;
		$handle    = \Patchwork\redefine( 'jetpack_get_blogging_prompt_by_id', \Patchwork\always( array( 'id' => $prompt_id ) ) );

		// Not the post-new.php screen: the classic handler must stay out of it.
		set_current_screen( 'front' );
		$_GET['answer_prompt'] = $prompt_id;

		$post_id = wp_insert_post(
			array(
				'post_content' => 'Draft response.',
				'post_type'    => 'post',
				'post_status'  => 'draft',
			)
		);

		// Simulate the REST controller finishing a create.
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
		jetpack_setup_blogging_prompt_response_rest( get_post( $post_id ), $request, true );

		$this->assertEquals( $prompt_id, get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true ) );
		$post_tags = wp_get_post_tags( $post_id, array( 'fields' => 'slugs' ) );
		$this->assertContains( 'dailyprompt', $post_tags );
		$this->assertContains( "dailyprompt-{$prompt_id}", $post_tags );

		\Patchwork\restore( $handle );
		unset( $_GET['answer_prompt'] );
	}

	public function test_no_meta_on_rest_update() {
		$prompt_id = 1234;
		$handle    = \Patchwork\redefine( 'jetpack_get_blogging_prompt_by_id', \Patchwork\always( array( 'id' => $prompt_id ) ) );

		set_current_screen( 'front' );
		$_GET['answer_prompt'] = $prompt_id;

		$post_id = wp_insert_post(
			array(
				'post_content' => 'Draft response.',
				'post_type'    => 'post',
				'post_status'  => 'draft',
			)
		);

		// $creating = false → an update, not a create: do nothing.
		$request = new WP_REST_Request( 'PUT', '/wp/v2/posts/' . $post_id );
		jetpack_setup_blogging_prompt_response_rest( get_post( $post_id ), $request, false );

		$this->assertSame( '', get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true ) );

		\Patchwork\restore( $handle );
		unset( $_GET['answer_prompt'] );
	}

	/**
	 * Pin the REST route table to a fixed set of routes, so both topologies
	 * jetpack_get_blogging_prompt_route() has to cope with can be exercised.
	 * `rest_endpoints` is the filter WP_REST_Server::get_routes() runs its
	 * table through.
	 *
	 * @param string[] $routes Route patterns to expose.
	 * @return callable The filter, to hand back to remove_filter().
	 */
	protected function force_rest_routes( array $routes ) {
		$filter = static function () use ( $routes ) {
			return array_fill_keys( $routes, array() );
		};
		add_filter( 'rest_endpoints', $filter, 99 );
		return $filter;
	}

	public function test_prompt_route_is_unscoped_when_the_unscoped_route_is_registered() {
		$filter = $this->force_rest_routes( array( '/wpcom/v3/blogging-prompts/(?P<id>[\d]+)' ) );

		$this->assertSame( '/wpcom/v3/blogging-prompts/1234', jetpack_get_blogging_prompt_route( 1234 ) );

		remove_filter( 'rest_endpoints', $filter, 99 );
	}

	/**
	 * Regression: WordPress.com's centralized REST API registers this endpoint
	 * site-scoped (it sets `wpcom_is_site_specific_endpoint`), so the unscoped
	 * route isn't there to answer. Asking for it 404s, the lookup returns null,
	 * and the prompt tags are silently never added.
	 */
	public function test_prompt_route_is_site_scoped_when_only_the_site_scoped_route_is_registered() {
		$filter = $this->force_rest_routes( array( '/wpcom/v3/sites/(?P<wpcom_site>[\w.:-]+)/blogging-prompts/(?P<id>[\d]+)' ) );

		$this->assertSame(
			sprintf( '/wpcom/v3/sites/%d/blogging-prompts/1234', get_current_blog_id() ),
			jetpack_get_blogging_prompt_route( 1234 )
		);

		remove_filter( 'rest_endpoints', $filter, 99 );
	}

	/**
	 * The lookup must dispatch to whichever route is actually live. This is the
	 * step that failed on Simple and left published answers untagged.
	 */
	public function test_prompt_lookup_dispatches_to_the_site_scoped_route() {
		$filter     = $this->force_rest_routes( array( '/wpcom/v3/sites/(?P<wpcom_site>[\w.:-]+)/blogging-prompts/(?P<id>[\d]+)' ) );
		$dispatched = null;

		// rest_pre_dispatch runs before route matching, so this captures the
		// route we asked for without needing the endpoint to answer for real.
		$capture = static function ( $result, $server, $request ) use ( &$dispatched ) {
			$dispatched = $request->get_route();
			return new WP_REST_Response( array( 'id' => 1234 ), 200 );
		};
		add_filter( 'rest_pre_dispatch', $capture, 10, 3 );

		$prompt = jetpack_get_blogging_prompt_by_id( 1234 );

		remove_filter( 'rest_pre_dispatch', $capture, 10 );
		remove_filter( 'rest_endpoints', $filter, 99 );

		$this->assertSame( sprintf( '/wpcom/v3/sites/%d/blogging-prompts/1234', get_current_blog_id() ), $dispatched );
		$this->assertSame( array( 'id' => 1234 ), $prompt );
	}

	public function test_mark_post_as_prompt_answer_when_it_has_block_and_tags() {
		$prompt_id = 1234;

		$post_id = $this->publish_prompt_post( $prompt_id );

		$prompt_meta = get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true );

		$this->assertEquals( $prompt_id, $prompt_meta );
	}

	public function test_dont_mark_post_as_prompt_answer_when_it_has_block_but_no_tags() {
		$prompt_id = 1234;

		// Create a draft post we can add tags to.
		$post_id = $this->publish_prompt_post( $prompt_id, array(), false );

		$prompt_meta = get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true );

		$this->assertSame( '', $prompt_meta );
	}

	public function test_dont_mark_post_as_prompt_answer_when_it_has_tags_but_no_block() {
		$prompt_id = 1234;

		$mock_post_content = '<!-- wp:paragraph --> <p>My response.</p> <!-- /wp:paragraph -->';

		// Create a draft post we can add tags to.
		$post_id = $this->publish_prompt_post( $prompt_id, array( 'post_content' => $mock_post_content ), true );

		$prompt_meta = get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true );

		$this->assertSame( '', $prompt_meta );
	}

	public function test_dont_mark_post_as_prompt_answer_when_already_published() {
		$prompt_id = 1234;

		$post_id = $this->publish_prompt_post( $prompt_id, array( 'post_status' => 'publish' ) );

		$prompt_meta = get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true );

		$this->assertSame( '', $prompt_meta );
	}

	public function test_dont_mark_post_as_prompt_answer_with_only_one_block() {
		$prompt_id = 1234;

		$mock_post_content = '<!-- wp:jetpack/blogging-prompt {"promptFetched":true,"promptId":' . $prompt_id . ',"tagsAdded":true} --><!-- /wp:jetpack/blogging-prompt -->';

		// Create a draft post we can add tags to.
		$post_id = $this->publish_prompt_post( $prompt_id, array( 'post_content' => $mock_post_content ) );

		$prompt_meta = get_post_meta( $post_id, '_jetpack_blogging_prompt_key', true );

		$this->assertSame( '', $prompt_meta );
	}

	protected function publish_prompt_post( $prompt_id, $postarr = array(), $add_tags = true ) {
		$default_post_content = '<!-- wp:jetpack/blogging-prompt {"promptFetched":true,"promptId":' . $prompt_id . ',"tagsAdded":true} --><!-- /wp:jetpack/blogging-prompt -->
			<!-- wp:paragraph --> <p>My response.</p> <!-- /wp:paragraph -->';

		$data = wp_parse_args(
			$postarr,
			array(
				'post_content' => $default_post_content,
				'post_status'  => 'draft',
				'post_type'    => 'post',
			)
		);

		// Create a draft post we can add tags to.
		$post_id = wp_insert_post( $data );

		if ( $add_tags ) {
			wp_add_post_tags( $post_id, array( 'dailyprompt', "dailyprompt-$prompt_id" ) );
		}

		// Publish the post--this is when our hooked function does its magic.
		wp_insert_post(
			array(
				'ID'           => $post_id,
				'post_content' => $data['post_content'],
				'post_status'  => 'publish',
				'post_type'    => $data['post_type'],
			)
		);

		return $post_id;
	}
}
