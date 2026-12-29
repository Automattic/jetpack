<?php
/**
 * Mailchimp audiences.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Adds and changes the contacts of Mailchimp audiences, and starts flows when people join or leave them.
 *
 * @link https://mailchimp.com/developer/marketing/api/
 */
class Mailchimp extends Mailing_Service {

	/**
	 * Unique ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'mailchimp';
	}

	/**
	 * Name shown to customers.
	 *
	 * @return string
	 */
	public function label() {
		return 'Mailchimp';
	}

	/**
	 * What a connection needs.
	 *
	 * @return array
	 */
	public function connection_fields() {
		return array(
			array(
				'name'     => 'api_key',
				'label'    => __( 'API key', 'jetpack-flow-pkg' ),
				'help'     => __( 'In Mailchimp, open your profile, then Extras › API keys, and create a key.', 'jetpack-flow-pkg' ),
				'help_url' => 'https://mailchimp.com/help/about-api-keys/',
				'required' => true,
				'secret'   => true,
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
		$audience = self::list_field( __( 'Audience ID', 'jetpack-flow-pkg' ), __( 'Which Mailchimp audience should this use?', 'jetpack-flow-pkg' ) );
		$keywords = __( 'newsletter, mailing list, contact, email marketing', 'jetpack-flow-pkg' );
		return array(
			'mailchimp_subscribe'     => array(
				'label'       => __( 'Add to a Mailchimp audience', 'jetpack-flow-pkg' ),
				'description' => __( 'Add someone to an audience, or update them. People who unsubscribed before stay unsubscribed. Only add people who agreed to get your emails.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'subscribe, sign up', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$audience,
					$email,
					self::text_field( 'first_name', __( 'First name', 'jetpack-flow-pkg' ), '{{first_name}}' ),
					self::text_field( 'last_name', __( 'Last name', 'jetpack-flow-pkg' ), '{{last_name}}' ),
					self::text_field( 'tags', __( 'Tags, separated by commas', 'jetpack-flow-pkg' ) ),
					self::choice_field(
						'confirm',
						__( 'Ask new people to confirm by email', 'jetpack-flow-pkg' ),
						array(
							'no'  => __( 'No', 'jetpack-flow-pkg' ),
							'yes' => __( 'Yes', 'jetpack-flow-pkg' ),
						)
					),
				),
			),
			'mailchimp_unsubscribe'   => array(
				'label'       => __( 'Unsubscribe from a Mailchimp audience', 'jetpack-flow-pkg' ),
				'description' => __( 'Stop marketing emails to someone. They stay in the audience as unsubscribed.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'remove, opt out', 'jetpack-flow-pkg' ),
				'fields'      => array( $audience, $email ),
			),
			'mailchimp_update_tags'   => array(
				'label'       => __( 'Change tags in Mailchimp', 'jetpack-flow-pkg' ),
				'description' => __( 'Add or remove tags of someone who is already in the audience.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'segment, label', 'jetpack-flow-pkg' ),
				'fields'      => array( $audience, $email, ...self::tag_fields() ),
			),
			'mailchimp_update_group'  => array(
				'label'       => __( 'Change a group in Mailchimp', 'jetpack-flow-pkg' ),
				'description' => __( 'Add someone who is already in the audience to one of its groups, or remove them from it.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'interest, segment', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$audience,
					$email,
					self::text_field( 'group', __( 'Name of the group', 'jetpack-flow-pkg' ), '', true ),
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
			'mailchimp_update_field'  => array(
				'label'       => __( 'Update a field in Mailchimp', 'jetpack-flow-pkg' ),
				'description' => __( 'Save a value to an audience field of someone who is already in the audience.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'merge field, merge tag, custom field', 'jetpack-flow-pkg' ),
				'fields'      => array(
					$audience,
					$email,
					self::text_field( 'field', __( 'Merge tag of the field, such as BIRTHDAY', 'jetpack-flow-pkg' ), '', true ),
					self::text_field( 'value', __( 'Value', 'jetpack-flow-pkg' ) ),
				),
			),
			'mailchimp_check_contact' => array(
				'label'       => __( 'Look up someone in Mailchimp', 'jetpack-flow-pkg' ),
				'description' => __( 'Find out if someone is in an audience. {{mailchimp_status}} is then subscribed, unsubscribed, pending, cleaned, transactional, archived or none.', 'jetpack-flow-pkg' ),
				'keywords'    => $keywords . ', ' . __( 'find, check, is subscriber', 'jetpack-flow-pkg' ),
				'fields'      => array( $audience, $email ),
				'outputs'     => array( 'mailchimp_status' ),
			),
		);
	}

	/**
	 * Events that start flows.
	 *
	 * @return array<string,array>
	 */
	public function triggers() {
		$note = __( 'People added or removed by an app or another flow do not start it.', 'jetpack-flow-pkg' );
		return array(
			'mailchimp_subscribed'   => $this->trigger(
				__( 'New Mailchimp subscriber', 'jetpack-flow-pkg' ),
				__( 'Someone subscribes to one of your Mailchimp audiences.', 'jetpack-flow-pkg' ) . ' ' . $note,
				__( 'newsletter, mailing list, signup, audience', 'jetpack-flow-pkg' )
			),
			'mailchimp_unsubscribed' => $this->trigger(
				__( 'Mailchimp unsubscribe', 'jetpack-flow-pkg' ),
				__( 'Someone unsubscribes from one of your Mailchimp audiences.', 'jetpack-flow-pkg' ) . ' ' . $note,
				__( 'newsletter, mailing list, opt out, leave, audience', 'jetpack-flow-pkg' )
			),
		);
	}

	/**
	 * Check the key.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return true|\WP_Error
	 */
	public function test( $credentials ) {
		$account = $this->request( $credentials, 'GET', '/' );
		return is_wp_error( $account ) ? $account : true;
	}

	/**
	 * The account's name.
	 *
	 * @param array $credentials Settings and secrets.
	 * @return string
	 */
	public function account_name( $credentials ) {
		$account = $this->request( $credentials, 'GET', '/?fields=account_name' );
		return is_wp_error( $account ) ? '' : (string) ( $account['account_name'] ?? '' );
	}

	/**
	 * What to know about using it.
	 *
	 * @return array<int,array{label:string,text:string,url?:string}>
	 */
	public function instructions() {
		return array(
			array(
				'label' => __( 'Audience ID', 'jetpack-flow-pkg' ),
				'text'  => __( 'Type the name of the audience in the step to find it, or press Test.', 'jetpack-flow-pkg' ),
				'url'   => 'https://mailchimp.com/help/find-audience-id/',
			),
			array(
				'label' => __( 'Starting flows', 'jetpack-flow-pkg' ),
				'text'  => __( 'While a flow starts with a Mailchimp event, Flow keeps a webhook in each of your audiences. Your site must be public for that.', 'jetpack-flow-pkg' ),
			),
		);
	}

	/**
	 * Audiences.
	 *
	 * @param array $credentials Settings and secrets.
	 * @param array $known       Not used.
	 * @return array<int,array{value:string,label:string}>|\WP_Error
	 */
	public function recipients( $credentials, $known = array() ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$found = $this->request( $credentials, 'GET', '/lists?count=100&fields=lists.id,lists.name' );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		return array_map(
			static fn( $audience ) => array(
				'value' => (string) $audience['id'],
				'label' => sanitize_text_field( $audience['name'] ),
			),
			array_values( $found['lists'] ?? array() )
		);
	}

	/**
	 * Add a webhook to an audience.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        Audience ID.
	 * @param string $url         Address for the events.
	 * @return string|\WP_Error
	 */
	public function add_webhook( $credentials, $list, $url ) {
		$added = $this->request(
			$credentials,
			'POST',
			'/lists/' . rawurlencode( $list ) . '/webhooks',
			array(
				'url'     => $url,
				'events'  => array(
					'subscribe'   => true,
					'unsubscribe' => true,
				),
				'sources' => array(
					'user'  => true,
					'admin' => true,
					// What flows change comes from the API, and could start them again without end.
					'api'   => false,
				),
			)
		);
		return is_wp_error( $added ) ? $added : (string) ( $added['id'] ?? '' );
	}

	/**
	 * Remove a webhook from an audience.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        Audience ID.
	 * @param string $id          ID of the webhook.
	 * @return true|\WP_Error
	 */
	public function remove_webhook( $credentials, $list, $id ) {
		$removed = $this->request( $credentials, 'DELETE', '/lists/' . rawurlencode( $list ) . '/webhooks/' . rawurlencode( $id ) );
		return is_wp_error( $removed ) ? $removed : true;
	}

	/**
	 * What a webhook request tells.
	 *
	 * @param array $data Request data.
	 * @return array<int,array{0:string,1:array}>
	 */
	public function read_events( $data ) {
		$ids = array(
			'subscribe'   => 'mailchimp_subscribed',
			'unsubscribe' => 'mailchimp_unsubscribed',
		);
		$id  = $ids[ (string) ( $data['type'] ?? '' ) ] ?? '';
		if ( '' === $id || ! is_array( $data['data'] ?? null ) ) {
			return array();
		}
		$contact = $data['data'];
		$fields  = is_array( $contact['merges'] ?? null ) ? $contact['merges'] : array();
		return array(
			array(
				$id,
				self::event(
					array(
						'email'      => $contact['email'] ?? '',
						'first_name' => $fields['FNAME'] ?? '',
						'last_name'  => $fields['LNAME'] ?? '',
						'list_id'    => $contact['list_id'] ?? '',
					),
					$fields
				),
			),
		);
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
		$audience = '/lists/' . rawurlencode( $config['list_id'] );
		$contact  = $audience . '/members/' . md5( strtolower( $config['email'] ) );
		switch ( $action ) {
			case 'mailchimp_subscribe':
				$fields = array_filter(
					array(
						'FNAME' => $config['first_name'],
						'LNAME' => $config['last_name'],
					),
					'strlen'
				);
				// Without `status`, so that nobody who left is subscribed again.
				$saved = $this->request(
					$credentials,
					'PUT',
					$contact . '?skip_merge_validation=true',
					array(
						'email_address' => $config['email'],
						'status_if_new' => 'yes' === $config['confirm'] ? 'pending' : 'subscribed',
					) + ( $fields ? array( 'merge_fields' => $fields ) : array() )
				);
				$tags  = self::names( $config['tags'] );
				return is_wp_error( $saved ) || ! $tags ? $saved : $this->tag( $credentials, $contact, $tags, array() );

			case 'mailchimp_unsubscribe':
				$saved = $this->request( $credentials, 'PATCH', $contact, array( 'status' => 'unsubscribed' ) );
				// Someone who was never there gets no emails either.
				return self::is_missing( $saved ) ? true : $saved;

			case 'mailchimp_update_tags':
				return $this->tag( $credentials, $contact, self::names( $config['add'] ), self::names( $config['remove'] ) );

			case 'mailchimp_update_group':
				$group = $this->find_group( $credentials, $audience, $config['group'] );
				return is_wp_error( $group ) ? $group : $this->change( $credentials, $contact, array( 'interests' => array( $group => 'remove' !== $config['change'] ) ) );

			case 'mailchimp_update_field':
				// People copy merge tags as *|BIRTHDAY|*.
				return $this->change( $credentials, $contact, array( 'merge_fields' => array( strtoupper( trim( $config['field'], '*| ' ) ) => $config['value'] ) ) );

			case 'mailchimp_check_contact':
				$found = $this->request( $credentials, 'GET', $contact . '?fields=status' );
				if ( is_wp_error( $found ) && ! self::is_missing( $found ) ) {
					return $found;
				}
				Engine::add_outputs( array( 'mailchimp_status' => is_wp_error( $found ) ? 'none' : (string) ( $found['status'] ?? 'none' ) ) );
				return true;
		}
		return new \WP_Error( 'unknown_action', __( 'Unknown action.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Change someone who is in the audience.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $contact     Path of the contact.
	 * @param array  $changes     Changes.
	 * @return mixed|\WP_Error
	 */
	private function change( $credentials, $contact, $changes ) {
		$saved = $this->request( $credentials, 'PATCH', $contact . '?skip_merge_validation=true', $changes );
		return self::is_missing( $saved ) ? $this->not_a_contact() : $saved;
	}

	/**
	 * Add and remove tags.
	 *
	 * @param array    $credentials Settings and secrets.
	 * @param string   $contact     Path of the contact.
	 * @param string[] $add         Tags to add.
	 * @param string[] $remove      Tags to remove.
	 * @return mixed|\WP_Error
	 */
	private function tag( $credentials, $contact, $add, $remove ) {
		$tags = array();
		foreach ( array(
			'active'   => $add,
			'inactive' => $remove,
		) as $status => $names ) {
			foreach ( $names as $name ) {
				$tags[] = compact( 'name', 'status' );
			}
		}
		if ( ! $tags ) {
			return self::no_tags();
		}
		$saved = $this->request( $credentials, 'POST', $contact . '/tags', compact( 'tags' ) );
		return self::is_missing( $saved ) ? $this->not_a_contact() : $saved;
	}

	/**
	 * ID of a group, which Mailchimp's API calls an interest.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $audience    Path of the audience.
	 * @param string $name        Name of the group.
	 * @return string|\WP_Error
	 */
	private function find_group( $credentials, $audience, $name ) {
		$categories = $this->request( $credentials, 'GET', $audience . '/interest-categories?count=100' );
		if ( is_wp_error( $categories ) ) {
			return $categories;
		}
		foreach ( $categories['categories'] ?? array() as $category ) {
			$groups = $this->request( $credentials, 'GET', $audience . '/interest-categories/' . rawurlencode( $category['id'] ) . '/interests?count=100' );
			if ( is_wp_error( $groups ) ) {
				return $groups;
			}
			foreach ( $groups['interests'] ?? array() as $group ) {
				if ( 0 === strcasecmp( trim( $group['name'] ), $name ) ) {
					return (string) $group['id'];
				}
			}
		}
		/* translators: %s: name of a group. */
		return new \WP_Error( 'unknown_group', sprintf( __( 'The audience has no group called “%s”.', 'jetpack-flow-pkg' ), $name ) );
	}

	/**
	 * How Mailchimp explains an error.
	 *
	 * @param array $data Response.
	 * @return string
	 */
	protected function error_text( $data ) {
		return (string) ( $data['detail'] ?? $data['title'] ?? '' );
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
		// The end of the key names the data center, and so the host.
		if ( ! preg_match( '/^\w+-([a-z]+\d+)$/', $credentials['api_key'], $match ) ) {
			return new \WP_Error( 'invalid_key', __( 'That is not a Mailchimp API key. It ends with a dash and a data center, such as -us21.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}
		return $this->call(
			$method,
			'https://' . $match[1] . '.api.mailchimp.com/3.0' . $path,
			array( 'Authorization' => 'Basic ' . base64_encode( 'flow:' . $credentials['api_key'] ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP basic authentication.
			$body
		);
	}
}
