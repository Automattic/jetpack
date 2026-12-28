<?php
/**
 * Storage for saved flows.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Reads, validates and saves flows as `jetpack_flow` posts.
 *
 * A flow is `{ id, name, enabled, owner, triggers: [ trigger IDs, any of which starts it ], steps: [ { id, type, config } ] }`.
 */
class Flow_Store {

	/**
	 * All flows, newest first.
	 *
	 * @return array[]
	 */
	public static function all() {
		$posts = get_posts(
			array(
				'post_type'        => Flow_Post_Type::POST_TYPE,
				'post_status'      => array( 'publish', 'draft' ),
				'posts_per_page'   => 100,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => true,
			)
		);
		return array_map( array( __CLASS__, 'from_post' ), $posts );
	}

	/**
	 * One flow by ID.
	 *
	 * @param int $id Post ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = get_post( (int) $id );
		return $post && Flow_Post_Type::POST_TYPE === $post->post_type ? self::from_post( $post ) : null;
	}

	/**
	 * Enabled flows that start with the given trigger.
	 *
	 * @param string $trigger_id Trigger ID.
	 * @return array[]
	 */
	public static function enabled_for( $trigger_id ) {
		$posts = get_posts(
			array(
				'post_type'        => Flow_Post_Type::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => 100,
				'meta_key'         => Flow_Post_Type::META_TRIGGER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $trigger_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => true,
			)
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'from_post' ), $posts ), static fn( $flow ) => $flow['enabled'] ) );
	}

	/**
	 * Create or update a flow from user input.
	 *
	 * @param array    $input Raw flow.
	 * @param int|null $id    Existing flow ID, or null to create.
	 * @return array|\WP_Error The saved flow. `missing` says why a flow that should be on was saved switched off.
	 */
	public static function save( $input, $id = null ) {
		$before = $id ? self::get( $id ) : null;
		if ( ! empty( $before['problem'] ) ) {
			return new \WP_Error( 'flow_unreadable', $before['problem'], array( 'status' => 409 ) );
		}
		$clean = self::sanitize_one( $input );
		if ( ! $clean ) {
			return self::invalid();
		}

		$missing = $clean['enabled'] ? Flow_Check::missing( $clean ) : array();
		if ( $missing ) {
			$current = $id ? self::get( $id ) : null;
			if ( $current && $current['enabled'] ) {
				// Keep the working version rather than silently switch it off.
				return Flow_Check::error( $missing );
			}
			$clean['enabled'] = false;
		}

		$name = $clean['name'];
		if ( '' === $name && ! $id && $clean['triggers'] && $clean['steps'] ) {
			$name = Planner::suggest_name( $clean );
		}
		if ( '' === $name ) {
			$name = self::default_name( $clean );
		}

		$post = array(
			'post_type'   => Flow_Post_Type::POST_TYPE,
			'post_title'  => $name,
			'post_status' => $clean['enabled'] ? 'publish' : 'draft',
			// The flow runs as whoever last saved it, so nobody can make it act as someone else.
			'post_author' => get_current_user_id(),
		);
		if ( $id ) {
			if ( ! self::get( $id ) ) {
				return self::not_found();
			}
			$post['ID'] = (int) $id;
		}

		$saved = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		self::write_definition(
			$saved,
			array(
				'version'        => Flow_Format::VERSION,
				'triggers'       => $clean['triggers'],
				'trigger_config' => $clean['trigger_config'],
				'steps'          => $clean['steps'],
			)
		);
		delete_post_meta( $saved, Flow_Post_Type::META_DRAFT );
		// One meta row per trigger, so a meta query on any one of them finds the flow.
		delete_post_meta( $saved, Flow_Post_Type::META_TRIGGER );
		foreach ( array_unique( array_map( array( Triggers\Schedules::class, 'base' ), $clean['triggers'] ) ) as $trigger_id ) {
			add_post_meta( $saved, Flow_Post_Type::META_TRIGGER, $trigger_id );
		}

		if ( in_array( 'inbound_event', $clean['triggers'], true ) ) {
			if ( ! get_post_meta( $saved, Flow_Post_Type::META_TOKEN, true ) ) {
				update_post_meta( $saved, Flow_Post_Type::META_TOKEN, bin2hex( random_bytes( 24 ) ) );
			}
		} else {
			delete_post_meta( $saved, Flow_Post_Type::META_TOKEN );
		}

		$flow = self::get( $saved );
		if ( $flow ) {
			Triggers\Schedules::sync( $flow, false, $before['triggers'] ?? array() );
		}
		return $flow ? $flow + array( 'missing' => $missing ) : self::not_found();
	}

	/**
	 * Keep unfinished changes. A flow that is on goes on as it was last saved.
	 *
	 * @param array    $input Raw flow.
	 * @param int|null $id    Existing flow ID, or null to create a flow that is off.
	 * @return array|\WP_Error
	 */
	public static function save_draft( $input, $id = null ) {
		$current = $id ? self::get( $id ) : null;
		if ( ! $current || ! $current['enabled'] ) {
			return self::save( array( 'enabled' => false ) + $input, $id );
		}
		$clean = self::sanitize_one( $input );
		if ( ! $clean ) {
			return self::invalid();
		}
		unset( $clean['enabled'] );
		self::write_definition( $id, array( 'version' => Flow_Format::VERSION ) + $clean, Flow_Post_Type::META_DRAFT );
		return self::get( $id );
	}

	/**
	 * Drop the changes that were not saved.
	 *
	 * @param int $id Flow ID.
	 * @return array|\WP_Error
	 */
	public static function discard_draft( $id ) {
		$flow = self::get( $id );
		if ( ! $flow ) {
			return self::not_found();
		}
		delete_post_meta( $flow['id'], Flow_Post_Type::META_DRAFT );
		return array( 'draft' => null ) + $flow;
	}

	/**
	 * The enabled flow behind an inbound event token.
	 *
	 * @param string $token Secret from the inbound URL.
	 * @return array|null
	 */
	public static function find_by_token( $token ) {
		if ( strlen( $token ) < 32 ) {
			return null;
		}
		$posts = get_posts(
			array(
				'post_type'        => Flow_Post_Type::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => 1,
				'meta_key'         => Flow_Post_Type::META_TOKEN, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $token, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'suppress_filters' => true,
			)
		);
		if ( ! $posts || ! hash_equals( (string) get_post_meta( $posts[0]->ID, Flow_Post_Type::META_TOKEN, true ), $token ) ) {
			return null;
		}
		return self::from_post( $posts[0] );
	}

	/**
	 * Turn a flow on or off.
	 *
	 * @param int  $id      Post ID.
	 * @param bool $enabled Whether it should run.
	 * @return array|\WP_Error
	 */
	public static function set_enabled( $id, $enabled ) {
		$flow = self::get( $id );
		if ( ! $flow ) {
			return self::not_found();
		}
		$missing = $enabled ? Flow_Check::missing( $flow ) : array();
		if ( $missing ) {
			return Flow_Check::error( $missing );
		}
		wp_update_post(
			array(
				'ID'          => (int) $id,
				'post_status' => $enabled ? 'publish' : 'draft',
			)
		);
		$flow['enabled'] = (bool) $enabled;
		Triggers\Schedules::sync( $flow );
		return self::get( $id );
	}

	/**
	 * Name of a flow that got none: its first trigger, or its first action while it has no trigger.
	 *
	 * @param array $flow Sanitized flow.
	 * @return string
	 */
	public static function default_name( $flow ) {
		$id = $flow['triggers'][0] ?? '';
		return '' === $id
			? Catalog::actions()[ $flow['steps'][0]['type'] ]['label']
			: Triggers\Post_Triggers::label( $id, $flow, Catalog::trigger( $id )['label'] );
	}

	/**
	 * Error for a flow with nothing in it.
	 *
	 * @return \WP_Error
	 */
	private static function invalid() {
		return new \WP_Error( 'invalid_flow', __( 'A flow needs a known trigger or action.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
	}

	/**
	 * Error for an ID that matches no flow.
	 *
	 * @return \WP_Error
	 */
	private static function not_found() {
		return new \WP_Error( 'not_found', __( 'Flow not found.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
	}

	/**
	 * Permanently delete a flow.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		$flow = self::get( $id );
		if ( ! $flow || ! wp_delete_post( (int) $id, true ) ) {
			return false;
		}
		Triggers\Schedules::sync( array( 'enabled' => false ) + $flow );
		return true;
	}

	/**
	 * Save a flow's definition.
	 *
	 * @param int    $id         Flow ID.
	 * @param array  $definition Definition in the current format.
	 * @param string $key        Meta key to save it under.
	 * @return void
	 */
	private static function write_definition( $id, $definition, $key = Flow_Post_Type::META_DEFINITION ) {
		$definition['trigger_config'] = (object) ( $definition['trigger_config'] ?? array() );
		update_post_meta( $id, $key, wp_slash( wp_json_encode( $definition, JSON_UNESCAPED_SLASHES ) ) );
	}

	/**
	 * Convert a post to the flow shape.
	 *
	 * @param \WP_Post $post Flow post.
	 * @return array
	 */
	private static function from_post( $post ) {
		$saved      = json_decode( (string) get_post_meta( $post->ID, Flow_Post_Type::META_DEFINITION, true ), true );
		$definition = Flow_Format::upgrade( $saved );
		$problem    = '';
		if ( is_wp_error( $definition ) ) {
			// Listed rather than hidden, and never run or overwritten.
			$problem    = $definition->get_error_message();
			$definition = array();
		} elseif ( ( $saved['version'] ?? 0 ) !== $definition['version'] ) {
			self::write_definition( $post->ID, $definition );
		}

		$token = (string) get_post_meta( $post->ID, Flow_Post_Type::META_TOKEN, true );
		$draft = Flow_Format::upgrade( json_decode( (string) get_post_meta( $post->ID, Flow_Post_Type::META_DRAFT, true ), true ) );

		return array(
			'inbound_url'    => $token ? rest_url( REST_Controller::API_NAMESPACE . '/hooks/' . $token ) : '',
			'id'             => $post->ID,
			'name'           => $post->post_title,
			'enabled'        => 'publish' === $post->post_status && '' === $problem,
			'problem'        => $problem,
			'owner'          => (int) $post->post_author,
			'modified'       => get_post_modified_time( 'c', true, $post ),
			'triggers'       => array_values( $definition['triggers'] ?? array() ),
			'trigger_config' => (array) ( $definition['trigger_config'] ?? array() ),
			'steps'          => (array) ( $definition['steps'] ?? array() ),
			'draft'          => is_wp_error( $draft ) ? null : array(
				'name'           => (string) ( $draft['name'] ?? '' ),
				'triggers'       => array_values( $draft['triggers'] ),
				'trigger_config' => (array) ( $draft['trigger_config'] ?? array() ),
				'steps'          => (array) ( $draft['steps'] ?? array() ),
			),
		);
	}

	/**
	 * Drop anything that does not match the catalog.
	 *
	 * @param mixed $flow Raw flow.
	 * @return array|null Null when no trigger or action in it is known.
	 */
	public static function sanitize_one( $flow ) {
		if ( ! is_array( $flow ) ) {
			return null;
		}

		$triggers    = Catalog::triggers();
		$actions     = Catalog::actions();
		$trigger_ids = array();
		foreach ( (array) ( $flow['triggers'] ?? array() ) as $trigger_id ) {
			$trigger_id = sanitize_key( (string) $trigger_id );
			if ( Catalog::trigger( $trigger_id, $triggers ) && ! in_array( $trigger_id, $trigger_ids, true ) ) {
				$trigger_ids[] = $trigger_id;
			}
		}

		$given          = is_array( $flow['trigger_config'] ?? null ) ? $flow['trigger_config'] : array();
		$trigger_config = array();
		$keys           = array();
		foreach ( $trigger_ids as $i => $trigger_id ) {
			foreach ( Catalog::trigger( $trigger_id, $triggers )['fields'] ?? array() as $field ) {
				$value = Triggers\Schedules::clean( $given[ $trigger_id ][ $field['name'] ] ?? '', $field );

				$trigger_config[ $trigger_id ][ $field['name'] ] = $value ?? $field['default'];
			}
			$key = Triggers\Schedules::key( $trigger_id, $trigger_config[ $trigger_id ] ?? array() );
			if ( in_array( $key, $keys, true ) ) {
				// Two schedules for the same times would run the flow twice.
				unset( $trigger_ids[ $i ], $trigger_config[ $trigger_id ] );
			}
			$keys[] = $key;
		}

		$steps = array();
		$names = array();
		foreach ( (array) ( $flow['steps'] ?? array() ) as $step ) {
			$type = sanitize_key( $step['type'] ?? '' );
			if ( ! isset( $actions[ $type ] ) ) {
				continue;
			}
			$step_id = sanitize_key( (string) ( $step['id'] ?? '' ) );
			$name    = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( is_scalar( $step['name'] ?? '' ) ? (string) ( $step['name'] ?? '' ) : '' ) ), '_' );
			$name    = mb_substr( '' === $name && 'decide' === $type ? 'decision' : $name, 0, 40 );
			$base    = $name;
			$i       = 1;
			while ( '' !== $name && in_array( $name, $names, true ) ) {
				$name = $base . '_' . ( ++$i );
			}
			$names[] = $name;
			$steps[] = array(
				'id'      => '' === $step_id ? wp_generate_uuid4() : $step_id,
				'type'    => $type,
				'name'    => $name,
				'only_if' => Conditions::sanitize( $step['only_if'] ?? array() ),
				'config'  => self::sanitize_config( $step['config'] ?? array(), $actions[ $type ]['fields'] ?? array() ),
			);
		}

		if ( ! $trigger_ids && ! $steps ) {
			return null;
		}

		return array(
			'name'           => sanitize_text_field( $flow['name'] ?? '' ),
			'enabled'        => ! empty( $flow['enabled'] ),
			'triggers'       => array_values( $trigger_ids ),
			'trigger_config' => $trigger_config,
			'steps'          => $steps,
		);
	}

	/**
	 * Keep only the declared fields, sanitized by type.
	 *
	 * @param mixed $config Raw config.
	 * @param array $fields Field definitions.
	 * @return array
	 */
	private static function sanitize_config( $config, $fields ) {
		$config = is_array( $config ) ? $config : array();
		$clean  = array();
		foreach ( $fields as $field ) {
			$name = $field['name'];
			if ( 'questions' === $field['type'] ) {
				$clean[ $name ] = (string) wp_json_encode( (object) Decisions\Question::tidy( $config[ $name ] ?? '' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				continue;
			}
			if ( 'plugin' === $field['type'] ) {
				$file                 = sanitize_text_field( (string) ( $config[ $name ] ?? '' ) );
				$known                = '' === $file ? '' : Items::plugin_name( $file );
				$clean[ $name ]       = $file;
				$clean['plugin_name'] = '' === $known ? sanitize_text_field( (string) ( $config['plugin_name'] ?? '' ) ) : $known;
				continue;
			}
			if ( 'query' === $field['type'] ) {
				$query          = Table_Query::tidy( $config[ $name ] ?? '' );
				$clean[ $name ] = $query ? (string) wp_json_encode( $query, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
				continue;
			}
			$value = isset( $config[ $name ] ) ? (string) $config[ $name ] : (string) ( $field['default'] ?? '' );
			switch ( $field['type'] ) {
				case 'url':
					$clean[ $name ] = esc_url_raw( $value );
					break;
				case 'textarea':
					$clean[ $name ] = sanitize_textarea_field( $value );
					break;
				default:
					// Text may hold {{tokens}}, so it cannot go through sanitize_email().
					$clean[ $name ] = sanitize_text_field( $value );
			}
		}
		return $clean;
	}

	/**
	 * Secret used to authenticate inbound events, created on first use.
	 *
	 * @return string
	 */
	public static function inbound_token() {
		$token = get_option( 'jetpack_flow_inbound_token' );
		if ( ! $token ) {
			$token = wp_generate_password( 32, false );
			update_option( 'jetpack_flow_inbound_token', $token, false );
		}
		return $token;
	}
}
