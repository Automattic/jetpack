<?php
/**
 * Social networks, connected through Jetpack Social.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Triggers\Jetpack_Events;
use Automattic\Jetpack\Publicize\Abilities\Social_Abilities;
use Automattic\Jetpack\Publicize\Connections;
use Automattic\Jetpack\Publicize\Publicize_Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Every network Jetpack Social supports. Accounts are connected in Jetpack Social, which also does the sharing.
 */
class Social extends WPCOM_Integration {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'social';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Jetpack Social';
	}

	/**
	 * Sharing a published post with one message is free in Jetpack Social; anything added later is paid by default.
	 *
	 * @param string $action Action ID.
	 * @return string
	 */
	public function plan_feature( $action = '' ) {
		return in_array( $action, array( '', 'social_share' ), true ) ? '' : parent::plan_feature( $action );
	}

	/**
	 * Social accounts the current user can share to.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	public function accounts() {
		static $cache = array();

		$user_id = get_current_user_id();
		if ( ! class_exists( Connections::class ) || ! $user_id ) {
			return array();
		}
		// Social does not cache a failed lookup, and the catalog is built several times per request.
		if ( ! isset( $cache[ $user_id ] ) ) {
			$cache[ $user_id ] = array_map( array( __CLASS__, 'option' ), array_values( Connections::get_all_for_user() ) );
		}
		return $cache[ $user_id ];
	}

	/**
	 * The plugin to install, or to activate when it is already there.
	 *
	 * @return array{file:string,status:string}
	 */
	private static function plugin() {
		$file = 'jetpack-social/jetpack-social.php';
		// A development checkout keeps it in another folder.
		foreach ( array( $file, 'social/jetpack-social.php' ) as $candidate ) {
			if ( file_exists( WP_PLUGIN_DIR . '/' . $candidate ) ) {
				return array(
					'file'   => $candidate,
					'status' => 'inactive',
				);
			}
		}
		return array(
			'file'   => $file,
			'status' => 'missing',
		);
	}

	/**
	 * One account as a select option.
	 *
	 * @param array $connection Connection from Jetpack Social.
	 * @return array{value:string,label:string}
	 */
	private static function option( $connection ) {
		return array(
			'value' => (string) ( $connection['connection_id'] ?? '' ),
			'label' => trim( ( $connection['service_label'] ?? '' ) . ': ' . ( $connection['display_name'] ?? '' ), ': ' ),
		);
	}

	/**
	 * Actions.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		return array(
			'social_share' => array(
				'label'       => __( 'Share a post on social media', 'jetpack-flow-pkg' ),
				'description' => __( 'Share a published post to your connected Jetpack Social accounts.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'fields'      => array(
					array(
						'name'     => 'post_id',
						'target'   => true,
						'label'    => __( 'Post ID', 'jetpack-flow-pkg' ),
						'type'     => 'text',
						'required' => true,
						'default'  => '{{post_id}}',
					),
					array(
						'name'  => 'message',
						'label' => __( 'Message', 'jetpack-flow-pkg' ),
						'type'  => 'textarea',
					),
				),
				'available'   => class_exists( Social_Abilities::class ),
				'requires'    => 'jetpack',
			),
		);
	}

	/**
	 * Share a post as the current user.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config with tokens replaced.
	 * @param array  $credentials Unused: WordPress.com holds them.
	 * @param array  $payload     Trigger payload.
	 * @return true|\WP_Error
	 */
	public function run( $action, $config, $credentials, $payload = array() ) {
		if ( 'social_share' !== $action ) {
			return parent::run( $action, $config, $credentials, $payload );
		}
		if ( ! class_exists( Social_Abilities::class ) ) {
			return new \WP_Error( 'social_missing', __( 'Jetpack Social is not available.', 'jetpack-flow-pkg' ) );
		}

		$skipped = array();
		$account = (int) $config['connection_id'];
		if ( $account ) {
			// Social only accepts accounts to leave out, so an incomplete list would share to the wrong ones.
			$list = Social_Abilities::get_connections();
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			$ids = array_column( $list['connections'], 'connection_id' );
			if ( ! in_array( $account, $ids, true ) ) {
				return new \WP_Error( 'connection_missing', __( 'The social account for this step is no longer connected.', 'jetpack-flow-pkg' ) );
			}
			$skipped = array_values( array_diff( $ids, array( $account ) ) );
		}

		Jetpack_Events::remember_chain( (int) $config['post_id'], $account );
		$result = Social_Abilities::share_post(
			array(
				'post_id'             => (int) $config['post_id'],
				'message'             => $config['message'],
				'skipped_connections' => $skipped,
			)
		);
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Whether the current user has an account to share to.
	 *
	 * @return bool
	 */
	public function is_connected() {
		return (bool) $this->accounts();
	}

	/**
	 * Accounts are managed by the Social package, so it must be there and switched on.
	 *
	 * @return array{message:string,label:string,url:string,plugin?:array{file:string,status:string}}|null
	 */
	public function setup() {
		if ( ! class_exists( Publicize_Utils::class ) ) {
			return array(
				'message' => __( 'Jetpack Social connects these networks to your site.', 'jetpack-flow-pkg' ),
				'label'   => __( 'Find the plugin', 'jetpack-flow-pkg' ),
				'url'     => admin_url( 'plugin-install.php?tab=search&s=jetpack+social' ),
				'plugin'  => self::plugin(),
			);
		}
		$setup = parent::setup();
		if ( $setup || Publicize_Utils::is_publicize_active() ) {
			return $setup;
		}
		return array(
			'message' => __( 'Jetpack Social is turned off on this site.', 'jetpack-flow-pkg' ),
			'label'   => __( 'Open Jetpack Social', 'jetpack-flow-pkg' ),
			'url'     => admin_url( 'admin.php?page=jetpack-social' ),
		);
	}
}
