<?php
/**
 * Premium Content Subscriber View Child Block.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Extensions\Premium_Content;

use Automattic\Jetpack\Blocks;
use Jetpack_Gutenberg;

const SUBSCRIBER_VIEW_NAME = 'premium-content/subscriber-view';

require_once dirname( __DIR__ ) . '/_inc/access-check.php';

/**
 * Registers the block for use in Gutenberg
 * This is done via an action so that we can disable
 * registration if we need to.
 */
function register_subscriber_view_block() {
	Blocks::jetpack_register_block(
		SUBSCRIBER_VIEW_NAME,
		array(
			'render_callback' => __NAMESPACE__ . '\render_subscriber_view_block',
			'uses_context'    => array( 'premium-content/planId', 'premium-content/planIds' ),
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\register_subscriber_view_block' );
add_filter( 'render_block_context', __NAMESPACE__ . '\prepare_footnotes_block', 10, 2 );
// Runs last, so no other filter can print the hidden footnotes again.
add_filter( 'render_block_core/footnotes', __NAMESPACE__ . '\finish_footnotes_block', PHP_INT_MAX, 3 );
add_action( 'rest_api_init', __NAMESPACE__ . '\register_rest_footnotes_filter' );

/**
 * Render callback.
 *
 * @param array  $attributes Array containing the block attributes.
 * @param string $content    String containing the block content.
 * @param object $block      Object containing the full block.
 *
 * @return string
 */
function render_subscriber_view_block( $attributes, $content, $block = null ) {
	if ( ! subscriber_view_is_visible( $attributes, $block ) ) {
		return '';
	}

	Jetpack_Gutenberg::load_styles_as_required( SUBSCRIBER_VIEW_NAME );

	// The viewer has access to premium content, so the viewer can see the subscriber view content.
	return $content;
}

/**
 * Determines whether the current visitor can see the content of a subscriber view.
 *
 * @since 16.5.1
 *
 * @param array       $attributes Block attributes.
 * @param object|null $block      Block, whose context holds the plans of its Paid Content block.
 *
 * @return bool
 */
function subscriber_view_is_visible( $attributes, $block ) {
	return pre_render_checks() && current_visitor_can_access( $attributes, $block );
}

/**
 * Gets the ids of a post's footnotes referenced from subscriber views the current visitor can't see.
 *
 * Reads the post's blocks rather than what has rendered so far, so it holds whatever the block order or pagination.
 *
 * @since 16.5.1
 *
 * @param int $post_id Post ID.
 *
 * @return string[]
 */
function get_hidden_footnote_ids( $post_id ) {
	static $cache = array();

	$post = get_post( $post_id );
	if ( ! $post instanceof \WP_Post || ! has_block( SUBSCRIBER_VIEW_NAME, $post ) ) {
		return array();
	}

	$key = $post->ID . '|' . get_current_user_id() . '|' . md5( $post->post_content );
	if ( ! isset( $cache[ $key ] ) ) {
		// The code below reads the context that the Paid Content block provides.
		\Automattic\Jetpack\Blocks::register_deferred_blocks_in_content( $post->post_content );
		$cache[ $key ] = collect_hidden_footnote_ids( parse_blocks( $post->post_content ) );
	}

	return $cache[ $key ];
}

/**
 * Collects the ids of the footnotes referenced from subscriber views the current visitor can't see.
 *
 * @since 16.5.1
 *
 * @param array $blocks  Parsed blocks.
 * @param array $context Block context available to these blocks.
 *
 * @return string[]
 */
function collect_hidden_footnote_ids( $blocks, $context = array() ) {
	$ids = array();
	foreach ( $blocks as $block ) {
		$block_context = $context;
		if ( 'premium-content/container' === $block['blockName'] ) {
			// Without a registered Paid Content block there is no context, so its views stay hidden.
			$block_type = \WP_Block_Type_Registry::get_instance()->get_registered( 'premium-content/container' );
			foreach ( (array) ( $block_type->provides_context ?? array() ) as $context_name => $attribute_name ) {
				$block_context[ $context_name ] = $block['attrs'][ $attribute_name ] ?? null;
			}
		}

		if ( SUBSCRIBER_VIEW_NAME === $block['blockName'] ) {
			$footnote_ids = get_footnote_ids( array( $block ) );
			if ( $footnote_ids && ! subscriber_view_is_visible( $block['attrs'], (object) array( 'context' => $block_context ) ) ) {
				$ids = array_merge( $ids, $footnote_ids );
				continue;
			}
		}

		$ids = array_merge( $ids, collect_hidden_footnote_ids( $block['innerBlocks'], $block_context ) );
	}

	return array_values( array_unique( $ids ) );
}

/**
 * Collects the ids of the footnotes referenced from blocks.
 *
 * @since 16.5.1
 *
 * @param array $blocks Parsed blocks.
 *
 * @return string[]
 */
function get_footnote_ids( $blocks ) {
	$ids = array();
	foreach ( $blocks as $block ) {
		// Rich text can be saved in the block's attributes as well as in its markup.
		$sources = array( (string) $block['innerHTML'] );
		array_walk_recursive(
			$block['attrs'],
			function ( $value ) use ( &$sources ) {
				if ( is_string( $value ) ) {
					$sources[] = $value;
				}
			}
		);

		foreach ( $sources as $html ) {
			$processor = new \WP_HTML_Tag_Processor( $html );
			while ( $processor->next_tag() ) {
				$id = $processor->get_attribute( 'data-fn' );
				if ( is_string( $id ) ) {
					$ids[] = $id;
				}
			}
		}

		$ids = array_merge( $ids, get_footnote_ids( $block['innerBlocks'] ) );
	}

	return $ids;
}

/**
 * Replaces the content of hidden footnotes with a note, keeping every footnote in place so the numbers still match.
 *
 * @since 16.5.1
 *
 * @param string   $footnotes_json Footnotes, as stored in the `footnotes` meta.
 * @param string[] $hidden_ids     Ids of the footnotes to hide.
 *
 * @return string|null Footnotes as JSON, or null when they can't be decoded.
 */
function hide_footnotes_content( $footnotes_json, $hidden_ids ) {
	$footnotes = json_decode( (string) $footnotes_json, true );
	if ( ! is_array( $footnotes ) ) {
		return null;
	}

	foreach ( $footnotes as $index => $footnote ) {
		if ( is_array( $footnote ) && isset( $footnote['id'] ) && in_array( $footnote['id'], $hidden_ids, true ) ) {
			$footnotes[ $index ]['content'] = esc_html__( 'This footnote is for paid subscribers.', 'jetpack' );
		}
	}

	return (string) wp_json_encode( $footnotes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/**
 * Holds the Footnotes block being rendered: its post ID, and whether its footnotes were read through the filter.
 *
 * @since 16.5.1
 *
 * @return array
 */
function &get_footnotes_render() {
	static $render = array(
		'post_id' => 0,
		'served'  => false,
	);
	return $render;
}

/**
 * Hides footnotes from the Footnotes block about to render, by filtering the `footnotes` meta core reads.
 *
 * The block context is the first place the block's post ID is known before it renders.
 *
 * @since 16.5.1
 *
 * @param array $context      Block context.
 * @param array $parsed_block Parsed block.
 *
 * @return array
 */
function prepare_footnotes_block( $context, $parsed_block ) {
	if ( 'core/footnotes' !== ( $parsed_block['blockName'] ?? null ) || empty( $context['postId'] ) ) {
		return $context;
	}

	$render            = &get_footnotes_render();
	$render['post_id'] = (int) $context['postId'];
	$render['served']  = false;
	if ( get_hidden_footnote_ids( $render['post_id'] ) ) {
		add_filter( 'get_post_metadata', __NAMESPACE__ . '\serve_footnotes_without_hidden_ones', PHP_INT_MAX, 3 );
	}

	return $context;
}

/**
 * Serves the `footnotes` meta of the Footnotes block being rendered, with the content of hidden footnotes replaced.
 *
 * @since 16.5.1
 *
 * @param mixed  $value     Meta value, or null to read it from the database.
 * @param int    $object_id Post ID.
 * @param string $meta_key  Meta key.
 *
 * @return mixed
 */
function serve_footnotes_without_hidden_ones( $value, $object_id, $meta_key ) {
	$render = &get_footnotes_render();
	if ( 'footnotes' !== $meta_key || (int) $object_id !== $render['post_id'] ) {
		return $value;
	}

	if ( null === $value ) {
		remove_filter( 'get_post_metadata', __NAMESPACE__ . '\serve_footnotes_without_hidden_ones', PHP_INT_MAX );
		$stored = get_post_meta( $object_id, 'footnotes', true );
		add_filter( 'get_post_metadata', __NAMESPACE__ . '\serve_footnotes_without_hidden_ones', PHP_INT_MAX, 3 );
	} else {
		$stored = is_array( $value ) ? reset( $value ) : $value;
	}

	$footnotes = hide_footnotes_content( $stored, get_hidden_footnote_ids( $object_id ) );
	if ( null === $footnotes ) {
		return $value;
	}

	$render['served'] = true;
	return array( $footnotes );
}

/**
 * Stops filtering the `footnotes` meta once the Footnotes block has rendered.
 *
 * Prints nothing if the post has hidden footnotes that core didn't read through the filter.
 *
 * @since 16.5.1
 *
 * @param string          $block_content Rendered Footnotes block.
 * @param array           $parsed_block  Parsed block.
 * @param \WP_Block|mixed $block         Block instance.
 *
 * @return string
 */
function finish_footnotes_block( $block_content, $parsed_block, $block ) {
	remove_filter( 'get_post_metadata', __NAMESPACE__ . '\serve_footnotes_without_hidden_ones', PHP_INT_MAX );
	$render            = &get_footnotes_render();
	$served            = $render['served'];
	$render['post_id'] = 0;
	$render['served']  = false;

	if ( '' === $block_content || ! $block instanceof \WP_Block || empty( $block->context['postId'] ) ) {
		return $block_content;
	}

	return $served || ! get_hidden_footnote_ids( (int) $block->context['postId'] ) ? $block_content : '';
}

/**
 * Filters the footnotes in REST responses of every post type, once they're all registered.
 *
 * @since 16.5.1
 */
function register_rest_footnotes_filter() {
	foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
		add_filter( "rest_prepare_{$post_type}", __NAMESPACE__ . '\hide_footnotes_in_rest', PHP_INT_MAX, 2 );
	}
}

/**
 * Replaces the content of hidden footnotes in a post's REST meta, unless the user can edit the post.
 *
 * @since 16.5.1
 *
 * @param \WP_REST_Response|mixed $response Response for the post.
 * @param \WP_Post|mixed          $post     Post being prepared.
 *
 * @return \WP_REST_Response|mixed
 */
function hide_footnotes_in_rest( $response, $post ) {
	if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post || current_user_can( 'edit_post', $post->ID ) ) {
		return $response;
	}

	$data = $response->get_data();
	if ( empty( $data['meta']['footnotes'] ) ) {
		return $response;
	}

	$hidden_ids = get_hidden_footnote_ids( $post->ID );
	if ( ! $hidden_ids ) {
		return $response;
	}

	// Footnotes that can't be decoded can't be edited, so none are served.
	$footnotes                 = is_string( $data['meta']['footnotes'] ) ? hide_footnotes_content( $data['meta']['footnotes'], $hidden_ids ) : null;
	$data['meta']['footnotes'] = $footnotes ?? '';
	$response->set_data( $data );

	return $response;
}
