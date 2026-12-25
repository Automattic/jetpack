<?php
/**
 * Google Drive, connected through WordPress.com.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Integrations\Google_Drive as Google_Drive_Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * WordPress.com holds one Google account per connected user.
 */
class Google_Drive extends Integration {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'google_drive';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Google Drive';
	}

	/**
	 * Where the credentials live.
	 *
	 * @return string
	 */
	public function storage() {
		return self::STORAGE_WPCOM;
	}

	/**
	 * One Google account per user, so there is nothing to choose.
	 *
	 * @return array
	 */
	public function accounts() {
		return array();
	}

	/**
	 * Actions.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		return array(
			'google_sheet' => array(
				'label'       => __( 'Create a Google Sheet', 'jetpack-flow-pkg' ),
				'description' => __( 'Create a spreadsheet in Google Drive with the trigger data.', 'jetpack-flow-pkg' ),
				'product'     => 'jetpack',
				'fields'      => array(
					array(
						'name'     => 'title',
						'label'    => __( 'Sheet title', 'jetpack-flow-pkg' ),
						'type'     => 'text',
						'required' => true,
					),
				),
				'available'   => class_exists( '\Automattic\Jetpack\External_Connections' ),
				'requires'    => 'jetpack',
			),
		);
	}

	/**
	 * Create a sheet as the current user.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config with tokens replaced.
	 * @param array  $credentials Unused: WordPress.com holds them.
	 * @param array  $payload     Trigger payload.
	 * @return true|\WP_Error
	 */
	public function run( $action, $config, $credentials, $payload = array() ) {
		if ( 'google_sheet' !== $action ) {
			return parent::run( $action, $config, $credentials, $payload );
		}
		$values = array_map( static fn( $value ) => is_scalar( $value ) ? (string) $value : '', array_values( $payload ) );
		$result = Google_Drive_Client::create_sheet( get_current_user_id(), $config['title'], array( array_keys( $payload ), $values ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result ? true : new \WP_Error( 'sheet_failed', __( 'Could not create the sheet.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Whether the current user has a working Google connection. Makes a remote request.
	 *
	 * @return bool
	 */
	public function is_connected() {
		return (bool) Google_Drive_Client::has_valid_connection();
	}
}
