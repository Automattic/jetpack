<?php
/**
 * The Jetpack Connection Stored Connection class file.
 *
 * @package automattic/jetpack-connection
 */

namespace Automattic\Jetpack\Connection;

use Automattic\Jetpack\Roles;
use Jetpack_Options;
use WP_User;

/**
 * Applies a connection that a host wrote to external storage, as registering and authorizing would.
 *
 * The host names the tokens it wrote by their keys: the part of each before the first dot, which signed requests send in clear.
 *
 * @since $$next-version$$
 */
class Stored_Connection {

	const APPLIED             = 'applied';
	const UNCHANGED           = 'unchanged';
	const NOT_VISIBLE_YET     = 'not_visible_yet';
	const OWNER_MISSING       = 'owner_missing';
	const STORAGE_UNAVAILABLE = 'storage_unavailable';

	/**
	 * What was last applied. It lives in the database, so a database copied from another site applies again.
	 */
	const APPLIED_OPTION = 'jetpack_stored_connection_applied';

	/**
	 * The `auth_type` the authorization hooks get. Jetpack redirects on an error only for `client`.
	 */
	const AUTH_TYPE = 'external_storage';

	/**
	 * Apply the connection in storage when it is the one the host wrote and differs from the one last applied.
	 *
	 * Checks everything before it changes anything.
	 *
	 * @since $$next-version$$
	 *
	 * @param int         $blog_id         The blog ID the host wrote.
	 * @param string      $blog_token_key  The key of the blog token the host wrote.
	 * @param string|null $owner_token_key The key of the connection owner's token the host wrote, or null when it wrote none.
	 * @return array The `result`, one of this class's result constants, and its details.
	 */
	public function apply( $blog_id, $blog_token_key, $owner_token_key = null ) {
		$options = array( 'id', 'blog_token' );
		if ( null !== $owner_token_key ) {
			$options = array_merge( $options, array( 'master_user', 'user_tokens' ) );
		}

		foreach ( $options as $option ) {
			if ( ! External_Storage::serves( $option ) ) {
				return array(
					'result' => self::STORAGE_UNAVAILABLE,
					'option' => $option,
				);
			}
		}

		$blog_token = External_Storage::get_value( 'blog_token' );
		$current    = array(
			'id'             => (int) External_Storage::get_value( 'id' ),
			'blog_token_key' => self::token_key( $blog_token ),
		);
		$waiting    = array();

		if ( (int) $blog_id !== $current['id'] ) {
			$waiting[] = 'id';
		}
		if ( $blog_token_key !== $current['blog_token_key'] ) {
			$waiting[] = 'blog_token';
		}

		$owner_id    = 0;
		$owner_token = null;
		if ( null !== $owner_token_key ) {
			$owner_id    = (int) External_Storage::get_value( 'master_user' );
			$user_tokens = External_Storage::get_value( 'user_tokens' );
			$owner_token = is_array( $user_tokens ) ? ( $user_tokens[ $owner_id ] ?? null ) : null;

			$current['owner_id']        = $owner_id;
			$current['owner_token_key'] = self::token_key( $owner_token );

			if ( ! $owner_id ) {
				$waiting[] = 'master_user';
			} elseif ( $owner_token_key !== $current['owner_token_key'] ) {
				$waiting[] = 'user_tokens';
			}
		}

		if ( $waiting ) {
			return array(
				'result'  => self::NOT_VISIBLE_YET,
				'options' => $waiting,
			);
		}

		if ( null !== $owner_token_key && ! self::is_administrator( $owner_id ) ) {
			return array(
				'result'  => self::OWNER_MISSING,
				'user_id' => $owner_id,
			);
		}

		$applied = get_option( self::APPLIED_OPTION );
		$applied = is_array( $applied ) ? $applied : array();

		$site_changed = ( $applied['id'] ?? null ) !== $current['id']
			|| ( $applied['blog_token_key'] ?? null ) !== $current['blog_token_key'];

		// A new registration is followed by a new authorization, as do_register() deletes the user tokens.
		$owner_changed = null !== $owner_token_key && (
			$site_changed
			|| ( $applied['owner_id'] ?? null ) !== $owner_id
			|| ( $applied['owner_token_key'] ?? null ) !== $owner_token_key
		);

		if ( ! $site_changed && ! $owner_changed ) {
			return array( 'result' => self::UNCHANGED );
		}

		if ( $owner_id ) {
			// Both steps run as the connecting user, and Sync's initial sync records who that is.
			wp_set_current_user( $owner_id );
		}

		if ( $site_changed ) {
			$this->apply_registration( $current['id'], $blog_token );
		}

		if ( $owner_changed ) {
			$this->apply_authorization( $owner_id, $owner_token );
		}

		update_option( self::APPLIED_OPTION, $current, false );

		return array(
			'result' => self::APPLIED,
			'site'   => $site_changed,
			'owner'  => $owner_changed,
		);
	}

	/**
	 * What do_register() does once it has the blog token.
	 *
	 * @param int    $blog_id    The blog ID.
	 * @param string $blog_token The blog token.
	 */
	private function apply_registration( $blog_id, $blog_token ) {
		// Storage serves the ID, but code that reads the database gets a copied database's ID otherwise.
		Jetpack_Options::update_option( 'id', $blog_id );

		/** This action is documented in src/class-manager.php */
		do_action( 'jetpack_site_registered', $blog_id, $blog_token, Jetpack_Options::get_option( 'public' ) );
	}

	/**
	 * What authorize() does once the connection owner has a token.
	 *
	 * @param int    $owner_id    The connection owner's user ID.
	 * @param string $owner_token The connection owner's token.
	 */
	private function apply_authorization( $owner_id, $owner_token ) {
		$manager = new Manager();

		/** This action is documented in src/class-manager.php */
		do_action( 'jetpack_authorize_starting' );

		// Storage never writes `user_tokens`, so the hook that does this for a replaced token never fires.
		$manager->unbind_wpcom_user_id( $owner_id );
		$manager->reset_connection_status();

		/** This action is documented in src/class-tokens.php */
		do_action( 'jetpack_updated_user_token', $owner_id, $owner_token );

		/** This action is documented in src/class-manager.php */
		do_action( 'jetpack_user_authorized' );

		/** This action is documented in src/class-manager.php */
		do_action(
			'jetpack_authorize_ending_authorized',
			array(
				'auth_type'    => self::AUTH_TYPE,
				'redirect_uri' => '',
			)
		);

		Jetpack_Options::delete_raw_option( 'jetpack_last_connect_url_check' );

		( new Nonce_Handler() )->reschedule();
	}

	/**
	 * Get a token's key, the part before the first dot.
	 *
	 * @param mixed $token The token.
	 * @return string|null The key, or null for anything that isn't a token.
	 */
	private static function token_key( $token ) {
		if ( ! is_string( $token ) || false === strpos( $token, '.' ) ) {
			return null;
		}

		return strstr( $token, '.', true );
	}

	/**
	 * Whether a user exists and is an administrator, as the connection owner must be.
	 *
	 * @param int $user_id The user ID.
	 * @return bool
	 */
	private static function is_administrator( $user_id ) {
		$user = get_userdata( $user_id );

		return $user instanceof WP_User && user_can( $user, ( new Roles() )->translate_role_to_cap( 'administrator' ) );
	}
}
