<?php
/**
 * Base for services connected through WordPress.com.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Status\Host;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * WordPress.com holds the credentials of the connected user, and this site never sees them.
 */
abstract class WPCOM_Integration extends Integration {

	/**
	 * Where the credentials live.
	 *
	 * @return string
	 */
	public function storage() {
		return self::STORAGE_WPCOM;
	}

	/**
	 * What must be done elsewhere before an account can be connected.
	 *
	 * @return array{message:string,label:string,url:string}|null Null when nothing is in the way.
	 */
	public function setup() {
		if ( ( new Host() )->is_wpcom_simple() || ( new Manager() )->is_user_connected() ) {
			return null;
		}
		return array(
			'message' => __( 'Connect your WordPress.com account to Jetpack first.', 'jetpack-flow-pkg' ),
			'label'   => __( 'Connect Jetpack', 'jetpack-flow-pkg' ),
			'url'     => admin_url( 'admin.php?page=my-jetpack#/connection' ),
		);
	}

	/**
	 * State shown on the Connections screen. May make remote requests.
	 *
	 * @return array
	 */
	public function status() {
		return array(
			'connected' => $this->is_connected(),
			'accounts'  => $this->accounts(),
		);
	}
}
