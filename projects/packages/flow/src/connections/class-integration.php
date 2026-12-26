<?php
/**
 * Base class for the services Flow can connect to.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * One external service: what it needs to connect, and the actions it adds to flows.
 */
abstract class Integration {

	/**
	 * Credentials are encrypted on this site, and the site calls the service.
	 */
	const STORAGE_SITE = 'site';

	/**
	 * WordPress.com holds the credentials and calls the service, as it does for Jetpack Social.
	 */
	const STORAGE_WPCOM = 'wordpress_com';

	/**
	 * Unique ID: lowercase letters, numbers and underscores.
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Where the credentials live.
	 *
	 * @return string One of the STORAGE_ constants.
	 */
	public function storage() {
		return self::STORAGE_SITE;
	}

	/**
	 * Plan feature the service or one of its actions needs. Services WordPress.com runs are paid unless a class says otherwise.
	 *
	 * @param string $action Action ID, or an empty string for the service itself.
	 * @return string Feature slug, or an empty string when free.
	 */
	public function plan_feature( $action = '' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return self::STORAGE_WPCOM === $this->storage() ? Plan::SOCIAL_PAID : '';
	}

	/**
	 * Accounts a step can choose from.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	public function accounts() {
		$accounts = array();
		foreach ( Connection_Store::all( $this->id() ) as $connection ) {
			$accounts[] = array(
				'value' => (string) $connection['id'],
				'label' => $connection['label'],
			);
		}
		return $accounts;
	}

	/**
	 * What a connection needs. Fields marked `secret` are encrypted and never returned by the API.
	 *
	 * `help_link` is the text of the link to `help_url`, for one that is not a guide.
	 *
	 * @return array<int,array{name:string,label:string,help?:string,help_url?:string,help_link?:string,required?:bool,secret?:bool}>
	 */
	public function connection_fields() {
		return array();
	}

	/**
	 * Actions this service adds, in the shape of Catalog::actions(). The connection field is added automatically.
	 *
	 * A field marked `list` holds one value per line and reaches run() as an array.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		return array();
	}

	/**
	 * Check that the credentials work.
	 *
	 * @param array $credentials Settings and secrets keyed by field name.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return new \WP_Error( 'test_unsupported', __( 'This service cannot be tested.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
	}

	/**
	 * Whether test() asks the service, rather than only checking the shape of the values.
	 *
	 * @return bool
	 */
	public function can_test() {
		return true;
	}

	/**
	 * Fields that decide where requests go. Changing one means entering the secrets again.
	 *
	 * @return string[]
	 */
	public function destination_fields() {
		return array();
	}

	/**
	 * The account's own name, such as a bot's, which tells several connections apart.
	 *
	 * @param array $credentials Settings and secrets keyed by field name.
	 * @return string Empty when unknown.
	 */
	public function account_name( $credentials ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return '';
	}

	/**
	 * Who a connected account can write to, and what that takes. `url` is the service's own guide.
	 *
	 * @return array<int,array{label:string,text:string,url?:string}>
	 */
	public function instructions() {
		return array();
	}

	/**
	 * Public page of the account.
	 *
	 * @param string $name Name from account_name().
	 * @return string Empty when there is none.
	 */
	public function account_url( $name ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return '';
	}

	/**
	 * Run one of this service's actions.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config with tokens replaced.
	 * @param array  $credentials Settings and secrets keyed by field name. Empty for WordPress.com services.
	 * @param array  $payload     Trigger payload.
	 * @return true|\WP_Error
	 */
	public function run( $action, $config, $credentials, $payload = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return new \WP_Error( 'unknown_action', __( 'Unknown action.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Whether the service is ready to use. May make a remote request for WordPress.com services.
	 *
	 * @return bool
	 */
	public function is_connected() {
		return (bool) Connection_Store::all( $this->id() );
	}

	/**
	 * New values for secrets that expire. Called about once a week.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return array|\WP_Error Changed values keyed by field name.
	 */
	public function refresh( $credentials ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return array();
	}

	/**
	 * Whether the service only tells about recent recipients, so the site must remember the others.
	 *
	 * @return bool
	 */
	public function remembers_recipients() {
		return false;
	}

	/**
	 * People or places a connection can send to, for services whose IDs are hard to find by hand.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       What this returned before, when remembers_recipients().
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		return array();
	}
}
