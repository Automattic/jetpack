<?php
/**
 * Triggers for published posts, pages and custom post types.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Items;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Settings that narrow down which published posts start a flow: a category, a tag and an author.
 */
class Post_Triggers {

	const CUSTOM = 'post_type_published';

	/**
	 * Post type of each trigger. The custom one has it in its settings.
	 */
	const TYPES = array(
		'post_published' => 'post',
		'page_published' => 'page',
		self::CUSTOM     => '',
	);

	const MAX_TERMS = 500;

	/**
	 * Post types that have no trigger of their own.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	public static function post_types() {
		return array_values(
			array_filter(
				Items::post_types(),
				static fn( $type ) => ! in_array( $type['value'], array( 'post', 'page', 'attachment' ), true ) && get_post_type_object( $type['value'] )->show_ui
			)
		);
	}

	/**
	 * Settings of a trigger. A condition shows up for the post types that support it, or once it has a value.
	 *
	 * @param string $trigger Trigger ID.
	 * @return array[]
	 */
	public static function fields( $trigger ) {
		$fields = array();
		$types  = array( self::TYPES[ $trigger ] );
		if ( self::CUSTOM === $trigger ) {
			$options  = self::post_types();
			$types    = array_column( $options, 'value' );
			$fields[] = array(
				'name'     => 'post_type',
				'label'    => __( 'Post type', 'jetpack-flow-pkg' ),
				'type'     => 'select',
				'required' => true,
				'default'  => '',
				'options'  => array_merge(
					array(
						array(
							'value' => '',
							'label' => __( 'Choose a post type', 'jetpack-flow-pkg' ),
						),
					),
					$options
				),
			);
			$fields[] = array(
				'name'    => 'name',
				'label'   => __( 'Name', 'jetpack-flow-pkg' ),
				'type'    => 'text',
				'default' => '',
				'format'  => 'what happens, in two to six words, such as "New event published"',
				'help'    => __( 'Shown as the title of this trigger, such as “New event published”.', 'jetpack-flow-pkg' ),
			);
		}

		$conditions = array(
			array(
				'name'    => 'category',
				'label'   => __( 'Category', 'jetpack-flow-pkg' ),
				'type'    => 'text',
				'suggest' => 'categories',
				'format'  => 'name of a category',
			),
			array(
				'name'    => 'tag',
				'label'   => __( 'Tag', 'jetpack-flow-pkg' ),
				'type'    => 'text',
				'suggest' => 'tags',
				'format'  => 'name of a tag',
			),
			array(
				'name'   => 'author',
				'label'  => __( 'Author', 'jetpack-flow-pkg' ),
				'type'   => 'user',
				'format' => 'name of a user',
			),
		);
		foreach ( $conditions as $field ) {
			$supported = array_values( array_filter( $types, static fn( $type ) => self::supports( $type, $field['name'] ) ) );
			$field    += array(
				'default'     => '',
				'placeholder' => __( 'Any', 'jetpack-flow-pkg' ),
				'condition'   => true,
			);
			if ( self::CUSTOM !== $trigger ) {
				$field['post_type'] = $types[0];
			}
			if ( self::CUSTOM === $trigger || ! $supported ) {
				$field['showIf'] = array( 'post_type' => $supported );
			}
			$fields[] = $field;
		}
		return $fields;
	}

	/**
	 * Leave out conditions that no post type supports, for lists of what can be set.
	 *
	 * @param array[] $fields Settings.
	 * @return array[]
	 */
	public static function offered( $fields ) {
		return array_values( array_filter( $fields, static fn( $field ) => empty( $field['condition'] ) || array() !== ( $field['showIf']['post_type'] ?? null ) ) );
	}

	/**
	 * Names of the categories or tags that posts of a type can have, the most used first.
	 *
	 * @param string $type Post type.
	 * @param string $kind category or tag.
	 * @return array<int,array{value:string,label:string}>
	 */
	public static function terms( $type, $kind ) {
		$taxonomies = self::taxonomies( $type, $kind );
		$terms      = $taxonomies ? get_terms(
			array(
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'number'     => self::MAX_TERMS,
			)
		) : array();
		$names      = is_array( $terms ) ? array_unique( array_map( array( __CLASS__, 'name' ), $terms ) ) : array();
		return array_map(
			static fn( $name ) => array(
				'value' => $name,
				'label' => $name,
			),
			array_values( $names )
		);
	}

	/**
	 * Names of the categories or tags of a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $kind    category or tag.
	 * @return string[]
	 */
	public static function terms_of( $post_id, $kind ) {
		$taxonomies = self::taxonomies( (string) get_post_type( $post_id ), $kind );
		$terms      = $taxonomies ? wp_get_object_terms( $post_id, $taxonomies ) : array();
		return is_array( $terms ) ? array_map( array( __CLASS__, 'name' ), $terms ) : array();
	}

	/**
	 * Whether a published post is one that a flow waits for.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Its settings.
	 * @param array  $payload Token values.
	 * @return bool
	 */
	public static function matches( $trigger, $config, $payload ) {
		if ( ! isset( self::TYPES[ $trigger ] ) ) {
			return true;
		}
		if ( self::CUSTOM === $trigger && ( $payload['post_type'] ?? '' ) !== ( $config['post_type'] ?? '' ) ) {
			return false;
		}
		$post_id = (int) ( $payload['post_id'] ?? 0 );
		$author  = (string) ( $config['author'] ?? '' );
		if ( '' !== $author && (string) get_post_field( 'post_author', $post_id ) !== $author ) {
			return false;
		}
		foreach ( array( 'category', 'tag' ) as $kind ) {
			$wanted = (string) ( $config[ $kind ] ?? '' );
			if ( '' !== $wanted && ! in_array( mb_strtolower( $wanted ), array_map( 'mb_strtolower', self::terms_of( $post_id, $kind ) ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Why the settings of a trigger can never match.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Its settings.
	 * @return string Empty when they can.
	 */
	public static function problem( $trigger, $config ) {
		if ( ! isset( self::TYPES[ $trigger ] ) ) {
			return '';
		}
		$type = self::CUSTOM === $trigger ? (string) ( $config['post_type'] ?? '' ) : self::TYPES[ $trigger ];
		if ( '' === $type ) {
			return __( 'Choose the post type that starts the flow.', 'jetpack-flow-pkg' );
		}
		if ( ! post_type_exists( $type ) ) {
			/* translators: %s: ID of a post type, such as event. */
			return sprintf( __( 'This site no longer has the post type "%s".', 'jetpack-flow-pkg' ), $type );
		}
		$category = (string) ( $config['category'] ?? '' );
		if ( '' !== $category && ! self::term_ids( $type, 'category', $category ) ) {
			/* translators: %s: name of a category. */
			return sprintf( __( 'The trigger waits for the category "%s", which does not exist.', 'jetpack-flow-pkg' ), $category );
		}
		$tag = (string) ( $config['tag'] ?? '' );
		if ( '' !== $tag && ! self::term_ids( $type, 'tag', $tag ) ) {
			/* translators: %s: name of a tag. */
			return sprintf( __( 'The trigger waits for the tag "%s", which does not exist.', 'jetpack-flow-pkg' ), $tag );
		}
		$author = (string) ( $config['author'] ?? '' );
		if ( '' !== $author && ( ! ctype_digit( $author ) || ! get_userdata( (int) $author ) ) ) {
			/* translators: %s: name or ID of a user. */
			return sprintf( __( 'The trigger waits for the author "%s", who is not a user of this site.', 'jetpack-flow-pkg' ), $author );
		}
		return '';
	}

	/**
	 * ID of the user that a name, first name, username or email means.
	 *
	 * @param string $value What was given.
	 * @return string The value itself when it means nobody, so that problem() can name it.
	 */
	public static function user( $value ) {
		if ( '' === $value || ctype_digit( $value ) ) {
			return $value;
		}
		$user = get_user_by( 'email', $value );
		$user = $user ? $user : get_user_by( 'login', $value );
		if ( $user ) {
			return (string) $user->ID;
		}
		$users = get_users(
			array(
				'search'         => $value . '*',
				'search_columns' => array( 'display_name' ),
				'orderby'        => 'display_name',
				'number'         => 50,
			)
		);
		$name  = mb_strtolower( $value );
		$found = array_filter( $users, static fn( $other ) => mb_strtolower( $other->display_name ) === $name );
		$found = $found ? $found : array_filter( $users, static fn( $other ) => 0 === strpos( mb_strtolower( $other->display_name ), $name . ' ' ) );
		// Two people with the same name are nobody in particular.
		return 1 === count( $found ) ? (string) reset( $found )->ID : $value;
	}

	/**
	 * What to call a trigger in one flow.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $flow    Flow.
	 * @param string $label   Its usual name.
	 * @return string
	 */
	public static function label( $trigger, $flow, $label ) {
		$name = self::CUSTOM === $trigger ? (string) ( $flow['trigger_config'][ $trigger ]['name'] ?? '' ) : '';
		return '' === $name ? $label : $name;
	}

	/**
	 * Whether posts of a type have categories, tags or an author.
	 *
	 * @param string $type Post type.
	 * @param string $what category, tag or author.
	 * @return bool
	 */
	private static function supports( $type, $what ) {
		return 'author' === $what ? post_type_supports( $type, 'author' ) : (bool) self::taxonomies( $type, $what );
	}

	/**
	 * Taxonomies that work as the categories or the tags of a post type, such as the genres of books.
	 *
	 * @param string $type Post type.
	 * @param string $kind category or tag.
	 * @return string[]
	 */
	private static function taxonomies( $type, $kind ) {
		return array_keys(
			array_filter(
				get_object_taxonomies( $type, 'objects' ),
				static fn( $taxonomy ) => $taxonomy->show_ui && ( 'category' === $kind ) === $taxonomy->hierarchical
			)
		);
	}

	/**
	 * Categories or tags with a name that posts of a type can have.
	 *
	 * @param string $type Post type.
	 * @param string $kind category or tag.
	 * @param string $name Its name, in any case.
	 * @return int[] Term taxonomy IDs.
	 */
	public static function term_ids( $type, $kind, $name ) {
		$taxonomies = self::taxonomies( $type, $kind );
		// Names are stored with HTML entities.
		$ids = $taxonomies ? get_terms(
			array(
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'name'       => array( $name, esc_html( $name ) ),
				'fields'     => 'tt_ids',
			)
		) : array();
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Name of a category or tag as people write it.
	 *
	 * @param \WP_Term $term Term.
	 * @return string
	 */
	private static function name( $term ) {
		return html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
	}
}
