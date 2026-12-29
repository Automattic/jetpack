<?php
/**
 * Mesh contacts.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Adds people to Mesh, with notes, groups and reminders to keep in touch. Its API sends no events.
 *
 * @link https://backend.me.sh/docs
 */
class Mesh extends Contact_Service {

	const API_URL = 'https://backend.me.sh/api/v1';

	/**
	 * Most pages of groups to read.
	 */
	const MAX_PAGES = 5;

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'mesh';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Mesh';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'      => 'api_key',
				'label'     => __( 'API key', 'jetpack-flow-pkg' ),
				'help'      => __( 'Create a key with read/write access in the settings of Mesh, under API Keys.', 'jetpack-flow-pkg' ),
				'help_url'  => 'https://app.me.sh/settings/api-keys',
				'help_link' => __( 'Open API keys in Mesh', 'jetpack-flow-pkg' ),
				'required'  => true,
				'secret'    => true,
			),
		);
	}

	/**
	 * Actions this service adds.
	 *
	 * @return array<string,array>
	 */
	public function actions() {
		$email    = self::email_field();
		$group    = self::list_field( __( 'Group ID', 'jetpack-flow-pkg' ), __( 'Which Mesh group should this use?', 'jetpack-flow-pkg' ) );
		$note     = array( 'type' => 'textarea' ) + self::text_field( 'note', __( 'Note', 'jetpack-flow-pkg' ) );
		$keywords = __( 'personal crm, address book, people, relationship, network', 'jetpack-flow-pkg' );
		return array(
			'mesh_add_contact'  => array(
				'label'       => __( 'Add a Mesh contact', 'jetpack-flow-pkg' ),
				'description' => __( 'Add someone to your contacts, and to a group or with a note if you like. Someone who is there already keeps their name.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'lead, customer', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$email,
					self::text_field( 'first_name', __( 'First name', 'jetpack-flow-pkg' ), '{{first_name}}' ),
					self::text_field( 'last_name', __( 'Last name', 'jetpack-flow-pkg' ), '{{last_name}}' ),
					array( 'required' => false ) + $group,
					$note,
				),
			),
			'mesh_add_note'     => array(
				'label'       => __( 'Add a note in Mesh', 'jetpack-flow-pkg' ),
				'description' => __( 'Add a note to someone who is already in your contacts.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'log, remember', 'jetpack-flow-pkg' ),
				'fields'      => array( $email, array( 'required' => true ) + $note ),
			),
			'mesh_update_group' => array(
				'label'       => __( 'Change a group in Mesh', 'jetpack-flow-pkg' ),
				'description' => __( 'Add someone who is already in your contacts to a group, or remove them from it.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'list, segment', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$group,
					$email,
					self::choice_field(
						'change',
						__( 'What to do', 'jetpack-flow-pkg' ),
						array(
							'add'    => __( 'Add to the group', 'jetpack-flow-pkg' ),
							'remove' => __( 'Remove from the group', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'mesh_set_reminder' => array(
				'label'       => __( 'Set a reminder in Mesh', 'jetpack-flow-pkg' ),
				'description' => __( 'Have Mesh remind you to keep in touch with someone who is already in your contacts.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'reconnect, keep in touch, follow up', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$email,
					self::choice_field(
						'cadence',
						__( 'How often', 'jetpack-flow-pkg' ),
						array(
							'monthly'   => __( 'Every month', 'jetpack-flow-pkg' ),
							'weekly'    => __( 'Every week', 'jetpack-flow-pkg' ),
							'quarterly' => __( 'Every three months', 'jetpack-flow-pkg' ),
							'yearly'    => __( 'Every year', 'jetpack-flow-pkg' ),
							'disabled'  => __( 'Never', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
		);
	}

	/**
	 * Check the key, and that it may make changes, as every action does.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$account = $this->request( $credentials, 'GET', '/me' );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		$scopes = $account['scopes'] ?? null;
		return is_array( $scopes ) && ! in_array( 'contacts:write', $scopes, true )
			? new \WP_Error( 'read_only_key', __( 'This key can only read. Create one with read/write access in Mesh.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) )
			: true;
	}

	/**
	 * The workspace's name.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$account = $this->request( $credentials, 'GET', '/me' );
		return is_wp_error( $account ) ? '' : (string) ( $account['workspaceName'] ?? '' );
	}

	/**
	 * What to know about using it.
	 *
	 * @return array<int,array{label:string,text:string,url?:string}>
	 */
	public function instructions() {
		return array(
			array(
				'label' => __( 'Group ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type the name of the group in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * Groups.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Not used.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$groups = array();
		$cursor = '';
		for ( $page = 0; $page < self::MAX_PAGES; $page++ ) {
			$found = $this->request( $credentials, 'GET', '/groups?limit=200' . ( '' === $cursor ? '' : '&cursor=' . rawurlencode( $cursor ) ) );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			foreach ( $found['groups'] ?? array() as $group ) {
				$groups[] = array(
					'value' => (string) $group['id'],
					'label' => sanitize_text_field( $group['name'] ?? $group['id'] ),
				);
			}
			$cursor = (string) ( $found['pagination']['nextCursor'] ?? '' );
			if ( '' === $cursor ) {
				break;
			}
		}
		return $groups;
	}

	/**
	 * Do what an action says.
	 *
	 * @param string $action      Action ID.
	 * @param array  $config      Step config.
	 * @param array  $credentials Settings and secrets.
	 * @return mixed|\WP_Error
	 */
	protected function act( $action, $config, $credentials ) {
		$contact = $this->find( $credentials, $config['email'] );
		if ( ! $contact && 'mesh_add_contact' === $action ) {
			$contact = $this->create( $credentials, $config );
		}
		if ( is_wp_error( $contact ) ) {
			return $contact;
		}
		if ( ! $contact ) {
			return $this->not_a_contact();
		}
		$path = '/contacts/' . rawurlencode( $contact );
		switch ( $action ) {
			case 'mesh_add_contact':
				$grouped = '' === $config['list_id'] ? true : $this->group( $credentials, $config['list_id'], 'add', $contact );
				if ( is_wp_error( $grouped ) || '' === $config['note'] ) {
					return $grouped;
				}
				// Last, as a step that is tried again would add it twice.
				return $this->request( $credentials, 'POST', "$path/notes", array( 'content' => $config['note'] ) );
			case 'mesh_add_note':
				return $this->request( $credentials, 'POST', "$path/notes", array( 'content' => $config['note'] ) );
			case 'mesh_update_group':
				return $this->group( $credentials, $config['list_id'], $config['change'], $contact );
			case 'mesh_set_reminder':
				return $this->request( $credentials, 'POST', "$path/reconnect", array( 'cadence' => $config['cadence'] ) );
		}
		return new \WP_Error( 'unknown_action', __( 'Unknown action.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * ID of the contact with an email address.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $email       Email address.
	 * @return string|\WP_Error Empty when there is none.
	 */
	private function find( $credentials, $email ) {
		$found = $this->request( $credentials, 'GET', '/contacts/lookup?email=' . rawurlencode( $email ) );
		return is_wp_error( $found ) ? $found : (string) ( $found['contacts'][0]['contactId'] ?? '' );
	}

	/**
	 * Create a contact. If someone else just did, Mesh answers with theirs.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $config      Step config.
	 * @return string|\WP_Error
	 */
	private function create( $credentials, $config ) {
		$names = array_filter(
			array(
				'first' => $config['first_name'],
				'last'  => $config['last_name'],
			),
			'strlen'
		);
		$saved = $this->request( $credentials, 'POST', '/contacts', array( 'email' => $config['email'] ) + ( $names ? array( 'names' => $names ) : array() ) );
		return is_wp_error( $saved ) ? $saved : (string) ( $saved['contactId'] ?? '' );
	}

	/**
	 * Add a contact to a group, or remove them.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $group       Group ID.
	 * @param string $change      add or remove.
	 * @param string $contact     Contact ID.
	 * @return mixed|\WP_Error
	 */
	private function group( $credentials, $group, $change, $contact ) {
		return $this->request( $credentials, 'PATCH', '/groups/' . rawurlencode( $group ), array( 'remove' === $change ? 'removeContactIds' : 'addContactIds' => array( $contact ) ) );
	}

	/**
	 * How Mesh explains an error. `error` is a code, or a list of problems with the values.
	 *
	 * @param array $data Response.
	 * @return string
	 */
	protected function error_text( $data ) {
		$text = $data['message'] ?? $data['error'][0]['message'] ?? '';
		return is_string( $text ) ? $text : '';
	}

	/**
	 * Call the API.
	 *
	 * @param array      $credentials Settings and secrets.
	 * @param string     $method      HTTP method.
	 * @param string     $path        Path.
	 * @param array|null $body        Data to send.
	 * @return mixed|\WP_Error
	 */
	private function request( $credentials, $method, $path, $body = null ) {
		// Keys from before October 2026 lack the prefix, and keep their own scheme until they expire.
		$scheme = 0 === strpos( $credentials['api_key'], 'mesh_sk_' ) ? 'Bearer ' : 'ApiKey ';
		return $this->call( $method, self::API_URL . $path, array( 'Authorization' => $scheme . $credentials['api_key'] ), $body );
	}
}
