<?php
/**
 * Storage for connections to external services.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Flow_Store;
use Automattic\Jetpack\Flow\Permissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Saves connections as private posts, so one service can have several accounts.
 *
 * A connection is `{ id, integration, label, settings, modified }`. Secrets are only available through credentials().
 */
class Connection_Store {

	const POST_TYPE = 'jetpack_flow_conn';

	const META_INTEGRATION = '_jetpack_flow_integration';
	const META_SETTINGS    = '_jetpack_flow_settings';
	const META_SECRETS     = '_jetpack_flow_secrets';
	const META_REFRESHED   = '_jetpack_flow_refreshed';

	const META_RECIPIENTS = '_jetpack_flow_recipients';

	const REFRESH_AFTER = WEEK_IN_SECONDS;

	// Telegram forgets after a day, so looking twice a day misses nobody.
	const RECIPIENTS_AFTER = 12 * HOUR_IN_SECONDS;
	const MAX_RECIPIENTS   = 500;

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 0 );
	}

	/**
	 * Register the private post type.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'        => __( 'Flow connections', 'jetpack-flow-pkg' ),
				'public'       => false,
				'show_in_rest' => false,
				'supports'     => array( 'title' ),
				'rewrite'      => false,
				'query_var'    => false,
			) + Permissions::post_type_args()
		);
	}

	/**
	 * Saved connections, oldest first.
	 *
	 * @param string $integration Only this service, or empty for all.
	 * @return array[]
	 */
	public static function all( $integration = '' ) {
		$args = array(
			'post_type'        => self::POST_TYPE,
			'post_status'      => 'private',
			'posts_per_page'   => 100,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		);
		if ( '' !== $integration ) {
			$args['meta_key']   = self::META_INTEGRATION; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['meta_value'] = $integration; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		}
		return array_map( array( __CLASS__, 'from_post' ), get_posts( $args ) );
	}

	/**
	 * One connection, without its secrets.
	 *
	 * @param int $id Connection ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post && self::POST_TYPE === $post->post_type ? self::from_post( $post ) : null;
	}

	/**
	 * Settings and decrypted secrets, for calling the service. Never send these to a browser.
	 *
	 * @param int $id Connection ID.
	 * @return array|\WP_Error
	 */
	public static function credentials( $id ) {
		$connection = self::get( $id );
		if ( ! $connection ) {
			return self::not_found();
		}

		$stored = (string) get_post_meta( $id, self::META_SECRETS, true );
		if ( '' === $stored ) {
			return $connection['settings'];
		}
		$json = Encryption::decrypt( $stored );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		return array_merge( $connection['settings'], (array) json_decode( $json, true ) );
	}

	/**
	 * Create a connection.
	 *
	 * @param string $integration_id Service ID.
	 * @param array  $fields         Values keyed by connection field name.
	 * @return array|\WP_Error The saved connection.
	 */
	public static function create( $integration_id, $fields ) {
		$integration = self::connectable( $integration_id );
		return is_wp_error( $integration ) ? $integration : self::write( $integration, 0, $fields );
	}

	/**
	 * A service whose keys are stored on this site.
	 *
	 * @param string $integration_id Service ID.
	 * @return Integration|\WP_Error
	 */
	public static function connectable( $integration_id ) {
		$integration = Integrations::get( $integration_id );
		if ( ! $integration ) {
			return new \WP_Error( 'unknown_integration', __( 'Unknown service.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		if ( Integration::STORAGE_SITE !== $integration->storage() ) {
			return new \WP_Error( 'managed_on_wpcom', __( 'Connect this service through WordPress.com.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		return $integration;
	}

	/**
	 * Try values with their service without saving them.
	 *
	 * @param string $integration_id Service ID.
	 * @param int    $id             Connection the values would change, or 0.
	 * @param array  $fields         Values keyed by connection field name.
	 * @return true|\WP_Error
	 */
	public static function check( $integration_id, $id, $fields ) {
		$integration = self::connectable( $integration_id );
		if ( is_wp_error( $integration ) ) {
			return $integration;
		}
		$current = $id ? self::credentials( $id ) : array();
		$fields  = self::merge( $integration, is_wp_error( $current ) ? array() : $current, $fields );
		foreach ( $integration->connection_fields() as $field ) {
			if ( ! empty( $field['required'] ) && '' === ( $fields[ $field['name'] ] ?? '' ) ) {
				return self::missing( $field );
			}
		}
		return $integration->test( $fields );
	}

	/**
	 * Error for a required field without a value.
	 *
	 * @param array $field Connection field.
	 * @return \WP_Error
	 */
	private static function missing( $field ) {
		/* translators: %s: field name, such as Access token. */
		return new \WP_Error( 'missing_field', sprintf( __( '%s is required.', 'jetpack-flow-pkg' ), $field['label'] ), array( 'status' => 400 ) );
	}

	/**
	 * Change a connection. Fields left out keep their current value.
	 *
	 * @param int   $id     Connection ID.
	 * @param array $fields Values keyed by connection field name.
	 * @return array|\WP_Error The saved connection.
	 */
	public static function update( $id, $fields ) {
		$connection = self::get( $id );
		if ( ! $connection ) {
			return self::not_found();
		}
		$integration = Integrations::get( $connection['integration'] );
		if ( ! $integration ) {
			return new \WP_Error( 'unknown_integration', __( 'Unknown service.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}

		$current = self::credentials( $id );
		if ( is_wp_error( $current ) ) {
			// Unreadable secrets must be entered again, but the plain settings are still good.
			$current = $connection['settings'];
		}
		return self::write( $integration, $id, self::merge( $integration, $current, $fields ) );
	}

	/**
	 * Add saved values to changed ones. Saved secrets never follow a change of address.
	 *
	 * @param Integration $integration Service.
	 * @param array       $current     Saved values.
	 * @param array       $fields      Changed values.
	 * @return array
	 */
	private static function merge( $integration, $current, $fields ) {
		foreach ( $integration->destination_fields() as $name ) {
			if ( isset( $fields[ $name ] ) && trim( (string) $fields[ $name ] ) !== ( $current[ $name ] ?? '' ) ) {
				$secrets = array_column( array_filter( $integration->connection_fields(), static fn( $field ) => ! empty( $field['secret'] ) ), 'name' );
				$current = array_diff_key( $current, array_flip( $secrets ) );
				break;
			}
		}
		return array_merge( $current, $fields );
	}

	/**
	 * Renew secrets that expire. A failure is tried again the next day.
	 *
	 * @return void
	 */
	public static function refresh() {
		foreach ( self::all() as $connection ) {
			self::remember_recipients( $connection );
			$last = (int) get_post_meta( $connection['id'], self::META_REFRESHED, true );
			$last = $last ? $last : (int) strtotime( $connection['modified'] );
			if ( time() - $last < self::REFRESH_AFTER ) {
				continue;
			}
			$integration = Integrations::get( $connection['integration'] );
			$credentials = self::credentials( $connection['id'] );
			if ( ! $integration || is_wp_error( $credentials ) ) {
				continue;
			}
			$changed = $integration->refresh( $credentials );
			$again   = time();
			if ( is_wp_error( $changed ) ) {
				$again -= self::REFRESH_AFTER - DAY_IN_SECONDS;
			} elseif ( $changed ) {
				$secrets   = array_diff_key( array_merge( $credentials, $changed ), $connection['settings'] );
				$encrypted = Encryption::encrypt( (string) wp_json_encode( $secrets, JSON_UNESCAPED_SLASHES ) );
				if ( is_wp_error( $encrypted ) ) {
					continue;
				}
				update_post_meta( $connection['id'], self::META_SECRETS, $encrypted );
			}
			update_post_meta( $connection['id'], self::META_REFRESHED, $again );
		}
	}

	/**
	 * Permanently delete a connection.
	 *
	 * @param int $id Connection ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		// First, as it takes the keys to remove webhooks.
		Service_Events::disconnect( $id );
		return self::get( $id ) && (bool) wp_delete_post( $id, true );
	}

	/**
	 * Check a connection against its service.
	 *
	 * @param int $id Connection ID.
	 * @return true|\WP_Error
	 */
	public static function test( $id ) {
		$credentials = self::credentials( $id );
		if ( is_wp_error( $credentials ) ) {
			return $credentials;
		}
		$integration = Integrations::get( self::get( $id )['integration'] ?? '' );
		return $integration
			? $integration->test( $credentials )
			: new \WP_Error( 'unknown_integration', __( 'Unknown service.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
	}

	/**
	 * Whether test() really asked the service, for a message that does not promise too much.
	 *
	 * @param int $id Connection ID.
	 * @return bool
	 */
	public static function is_checked( $id ) {
		$integration = Integrations::get( self::get( $id )['integration'] ?? '' );
		return $integration && $integration->can_test();
	}

	/**
	 * People or places a connection can send to.
	 *
	 * @param int $id Connection ID.
	 * @return array|\WP_Error
	 */
	public static function recipients( $id ) {
		$credentials = self::credentials( $id );
		if ( is_wp_error( $credentials ) ) {
			return $credentials;
		}
		$integration = Integrations::get( self::get( $id )['integration'] ?? '' );
		if ( ! $integration ) {
			return array();
		}
		$remembers  = $integration->remembers_recipients();
		$known      = $remembers ? ( get_post_meta( $id, self::META_RECIPIENTS, true )['list'] ?? array() ) : array();
		$recipients = $integration->recipients( $credentials, $known );
		if ( is_wp_error( $recipients ) ) {
			return $known ? $known : $recipients;
		}
		// Strangers choose these names, and AI apps read them: too short to hold a message, they stay names.
		$recipients = array_map( static fn( $recipient ) => array_merge( $recipient, array( 'label' => mb_substr( $recipient['label'], 0, 40 ) ) ), $recipients );
		if ( $remembers ) {
			$recipients = array_slice( $recipients, -self::MAX_RECIPIENTS );
			update_post_meta(
				$id,
				self::META_RECIPIENTS,
				wp_slash(
					array(
						'time' => time(),
						'list' => $recipients,
					)
				)
			);
		}
		return $recipients;
	}

	/**
	 * Look for new recipients before the service forgets them.
	 *
	 * @param array $connection Connection.
	 * @return void
	 */
	private static function remember_recipients( $connection ) {
		$integration = Integrations::get( $connection['integration'] );
		$last        = (int) ( get_post_meta( $connection['id'], self::META_RECIPIENTS, true )['time'] ?? 0 );
		if ( $integration && $integration->remembers_recipients() && time() - $last >= self::RECIPIENTS_AFTER ) {
			self::recipients( $connection['id'] );
		}
	}

	/**
	 * Names of the flows that use a connection.
	 *
	 * @param int  $id   Connection ID.
	 * @param bool $live Only flows that are on.
	 * @return string[]
	 */
	public static function used_by( $id, $live = false ) {
		$names = array();
		foreach ( Flow_Store::all() as $flow ) {
			if ( $live && ! $flow['enabled'] ) {
				continue;
			}
			foreach ( $flow['steps'] as $step ) {
				if ( (int) ( $step['config']['connection_id'] ?? 0 ) === $id ) {
					$names[] = $flow['name'];
					break;
				}
			}
		}
		return $names;
	}

	/**
	 * Error for an ID that matches no connection.
	 *
	 * @return \WP_Error
	 */
	public static function not_found() {
		return new \WP_Error( 'not_found', __( 'Connection not found.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
	}

	/**
	 * The account's own name, numbered if another connection has it.
	 *
	 * @param Integration $integration Service.
	 * @param int         $id          Connection being named, or 0.
	 * @param array       $credentials Settings and secrets.
	 * @return string
	 */
	private static function name( $integration, $id, $credentials ) {
		$name    = sanitize_text_field( $integration->account_name( $credentials ) );
		$current = self::get( $id );
		if ( '' === $name && $current ) {
			return $current['label'];
		}
		$name  = '' === $name ? $integration->label() : $name;
		$taken = array();
		foreach ( self::all() as $connection ) {
			if ( $connection['id'] !== $id ) {
				$taken[] = $connection['label'];
			}
		}
		$label  = $name;
		$number = 2;
		while ( in_array( $label, $taken, true ) ) {
			$label = $name . ' ' . $number;
			++$number;
		}
		return $label;
	}

	/**
	 * Validate and save.
	 *
	 * @param Integration $integration Service.
	 * @param int         $id          Connection ID, or 0 to create.
	 * @param array       $fields      Complete set of field values.
	 * @return array|\WP_Error
	 */
	private static function write( $integration, $id, $fields ) {
		$settings = array();
		$secrets  = array();
		foreach ( $integration->connection_fields() as $field ) {
			$name  = $field['name'];
			$value = is_scalar( $fields[ $name ] ?? null ) ? trim( (string) $fields[ $name ] ) : '';
			if ( '' === $value && ! empty( $field['required'] ) ) {
				return self::missing( $field );
			}
			if ( empty( $field['secret'] ) ) {
				$settings[ $name ] = sanitize_text_field( $value );
			} else {
				// Kept verbatim: sanitizing could corrupt a token.
				$secrets[ $name ] = $value;
			}
		}

		// Encrypt before touching the database, so a failure cannot leave a half-saved connection.
		$encrypted = $secrets ? Encryption::encrypt( (string) wp_json_encode( $secrets, JSON_UNESCAPED_SLASHES ) ) : '';
		if ( is_wp_error( $encrypted ) ) {
			return $encrypted;
		}

		$post = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'private',
			'post_title'  => self::name( $integration, $id, $settings + $secrets ),
		);
		if ( $id ) {
			if ( ( self::get( $id )['label'] ?? '' ) !== $post['post_title'] ) {
				// Another account cannot write to the same people.
				delete_post_meta( $id, self::META_RECIPIENTS );
			}
			Service_Events::disconnect( $id );
			$post['ID'] = $id;
			$saved      = wp_update_post( wp_slash( $post ), true );
		} else {
			$saved = wp_insert_post( wp_slash( $post ), true );
		}
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		update_post_meta( $saved, self::META_INTEGRATION, $integration->id() );
		update_post_meta( $saved, self::META_SETTINGS, wp_slash( $settings ) );
		update_post_meta( $saved, self::META_SECRETS, $encrypted );
		delete_post_meta( $saved, self::META_REFRESHED );
		Service_Events::connect( $integration, $saved );
		return self::get( $saved );
	}

	/**
	 * Convert a post to the connection shape.
	 *
	 * @param \WP_Post $post Connection post.
	 * @return array
	 */
	private static function from_post( $post ) {
		$settings = get_post_meta( $post->ID, self::META_SETTINGS, true );
		return array(
			'id'          => $post->ID,
			'integration' => (string) get_post_meta( $post->ID, self::META_INTEGRATION, true ),
			'label'       => $post->post_title,
			'settings'    => is_array( $settings ) ? $settings : array(),
			'modified'    => (string) get_post_modified_time( 'c', true, $post ),
		);
	}
}
