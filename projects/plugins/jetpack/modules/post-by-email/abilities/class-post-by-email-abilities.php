<?php
/**
 * Jetpack Post by Email Abilities Registration
 *
 * Registers Jetpack Post by Email abilities with the WordPress Abilities API.
 *
 * @package automattic/jetpack
 */

namespace Automattic\Jetpack\Plugin\Abilities;

use Automattic\Jetpack\WP_Abilities\Registrar;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Registers Jetpack Post by Email abilities with the WordPress Abilities API.
 *
 * Exposes a read of whether the current user has a Post by Email address, and two write abilities
 * that create, replace or delete it through the same code as the buttons on their profile.
 */
class Post_By_Email_Abilities extends Registrar {

	/**
	 * {@inheritDoc}
	 */
	protected static function enabled_by_default(): bool {
		return true;
	}

	/**
	 * Returns the category slug this registrar owns.
	 *
	 * @return string
	 */
	public static function get_category_slug(): string {
		return 'jetpack-post-by-email';
	}

	/**
	 * Returns the category definition passed to wp_register_ability_category().
	 *
	 * @return array
	 */
	public static function get_category_definition(): array {
		return array(
			// "Jetpack" is a product name and should not be translated.
			'label'       => 'Jetpack Post by Email',
			'description' => 'Abilities for managing the secret email address a user publishes posts through.',
		);
	}

	/**
	 * Returns the ability specs this registrar owns as a [ slug => spec ] map.
	 *
	 * @return array<string, array>
	 */
	public static function get_abilities(): array {
		$meta = array(
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);

		return array(
			'jetpack-post-by-email/get-status'     => array(
				'label'               => __( 'Get Post by Email status', 'jetpack' ),
				'description'         => 'Check whether Post by Email is on, or enabled, for the current user: whether they have a secret email address they can publish posts through. Reads only the current user\'s own status and changes nothing. The address is not returned: the user sees it on their profile screen, under Post by Email. The current user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'has_address' => array(
							'type'        => 'boolean',
							'description' => 'True when the user has an address, so Post by Email is on for them.',
						),
						'profile_url' => array(
							'type'        => 'string',
							'description' => 'Link to the profile screen that shows the address to the user.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'get_status' ),
				'permission_callback' => array( __CLASS__, 'can_manage_address' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
				) + $meta,
			),
			'jetpack-post-by-email/create-address' => array(
				'label'               => __( 'Create a Post by Email address', 'jetpack' ),
				'description'         => 'Turn on, or enable, Post by Email for the current user by creating their secret email address; they can then publish posts by sending an email to it. A user who already has an address keeps it, unless `replace_existing` is true: then a new address replaces (regenerates, resets) it, and the old one stops working at once and cannot be restored. Acts only on the current user\'s own address. The address is not returned: the user sees it on their profile screen, under Post by Email. The current user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'replace_existing' => array(
							'type'        => 'boolean',
							'default'     => false,
							'description' => 'True replaces the address the user already has with a new one. False, the default, keeps it.',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'status'      => array(
							'type'        => 'string',
							'enum'        => array( 'created', 'replaced', 'unchanged' ),
							'description' => 'created: the user had no address and has one now. replaced: a new address took the place of the old one. unchanged: the user already had an address and keeps it.',
						),
						'profile_url' => array(
							'type'        => 'string',
							'description' => 'Link to the profile screen that shows the address to the user.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'create_address' ),
				'permission_callback' => array( __CLASS__, 'can_manage_address' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => false,
					),
				) + $meta,
			),
			'jetpack-post-by-email/delete-address' => array(
				'label'               => __( 'Delete a Post by Email address', 'jetpack' ),
				'description'         => 'Turn off, or disable, Post by Email for the current user by deleting their secret email address. Emails sent to it are no longer published, and the address cannot be restored: turning Post by Email on again makes a different one. Does nothing when the user has no address. Acts only on the current user\'s own address. The current user must be connected to WordPress.com.',
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'deleted' => array(
							'type'        => 'boolean',
							'description' => 'True when an address was deleted, false when the user had none.',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'delete_address' ),
				'permission_callback' => array( __CLASS__, 'can_manage_address' ),
				'meta'                => array(
					'annotations' => array(
						'readonly'    => false,
						'destructive' => true,
						'idempotent'  => true,
					),
				) + $meta,
			),
		);
	}

	/**
	 * Permission check, matching the Post by Email settings route.
	 *
	 * @return bool
	 */
	public static function can_manage_address(): bool {
		return current_user_can( 'edit_posts' ) && current_user_can( 'jetpack_admin_page' );
	}

	/**
	 * Execute: report whether the current user has an address.
	 *
	 * @return array|\WP_Error
	 */
	public static function get_status() {
		$has_address = self::has_address();
		if ( is_wp_error( $has_address ) ) {
			return $has_address;
		}

		return array(
			'has_address' => $has_address,
			'profile_url' => self::get_profile_url(),
		);
	}

	/**
	 * Execute: create the current user's address, or replace it when asked.
	 *
	 * @param array|null $input Input matching the ability's input_schema.
	 * @return array|\WP_Error
	 */
	public static function create_address( $input = null ) {
		$has_address = self::has_address();
		if ( is_wp_error( $has_address ) ) {
			return $has_address;
		}

		$status = 'unchanged';
		if ( ! $has_address || rest_sanitize_boolean( $input['replace_existing'] ?? false ) ) {
			$action = $has_address ? 'regenerate' : 'create';
			$result = \Jetpack_Post_By_Email::init()->process_api_request( $action );
			if ( ! is_string( $result ) ) {
				return self::request_failed( $result );
			}
			$status = $has_address ? 'replaced' : 'created';
		}

		return array(
			'status'      => $status,
			'profile_url' => self::get_profile_url(),
		);
	}

	/**
	 * Execute: delete the current user's address.
	 *
	 * @return array|\WP_Error
	 */
	public static function delete_address() {
		$has_address = self::has_address();
		if ( is_wp_error( $has_address ) ) {
			return $has_address;
		}

		if ( $has_address ) {
			$result = \Jetpack_Post_By_Email::init()->process_api_request( 'delete' );
			if ( true !== $result ) {
				return self::request_failed( $result );
			}
		}

		return array( 'deleted' => $has_address );
	}

	/**
	 * Whether the current user has an address, or why that can't be known.
	 *
	 * @return bool|\WP_Error
	 */
	private static function has_address() {
		if ( ! \Jetpack_Post_By_Email::init()->check_user_connection() ) {
			return new \WP_Error(
				'jetpack_post_by_email_not_connected',
				sprintf(
					/* translators: %s: link to the user's profile screen. */
					__( 'The current user is not connected to WordPress.com. They can connect from their profile, then retry: %s', 'jetpack' ),
					self::get_profile_url()
				),
				array( 'status' => 403 )
			);
		}

		$xml = new \Jetpack_IXR_Client( array( 'user_id' => get_current_user_id() ) );
		$xml->query( 'jetpack.getPostByEmailAddress' );
		if ( $xml->isError() ) {
			return new \WP_Error(
				'jetpack_post_by_email_address_data_unavailable',
				__( 'Unable to check the Post by Email address. Please try again later.', 'jetpack' ),
				array( 'status' => 503 )
			);
		}

		return ! empty( $xml->getResponse() );
	}

	/**
	 * The error for a change WordPress.com did not make.
	 *
	 * @param array|bool $result What Jetpack_Post_By_Email::process_api_request() returned.
	 * @return \WP_Error
	 */
	private static function request_failed( $result ) {
		return new \WP_Error(
			'jetpack_post_by_email_request_failed',
			is_array( $result ) && isset( $result['message'] ) ? $result['message'] : __( 'Please try again later.', 'jetpack' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Link to the Post by Email section of the current user's profile, which shows the address.
	 *
	 * @return string
	 */
	private static function get_profile_url() {
		return get_edit_profile_url( get_current_user_id() ) . '#post-by-email';
	}
}
