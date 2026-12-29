<?php
/**
 * Base class for services that send newsletters to lists of people.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Connections;

use Automattic\Jetpack\Flow\Triggers\Payload;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Triggers and webhooks that mailing services have in common.
 */
abstract class Mailing_Service extends Contact_Service {

	/**
	 * Most pages to read of a list of things.
	 */
	const MAX_PAGES = 10;

	/**
	 * Events that start flows.
	 *
	 * @return array<string,array>
	 */
	abstract public function triggers();

	/**
	 * Whether each list needs a webhook of its own, rather than the account having one.
	 *
	 * @return bool
	 */
	public function has_webhook_per_list() {
		return true;
	}

	/**
	 * Ask the service to send its events to this site.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        List ID, or empty for the whole account.
	 * @param string $url         Address for the events.
	 * @return string|\WP_Error ID of the webhook.
	 */
	abstract public function add_webhook( $credentials, $list, $url );

	/**
	 * Stop events from a webhook.
	 *
	 * @param array  $credentials Settings and secrets.
	 * @param string $list        List ID, or empty for the whole account.
	 * @param string $id          ID of the webhook.
	 * @return true|\WP_Error
	 */
	abstract public function remove_webhook( $credentials, $list, $id );

	/**
	 * What a webhook request tells.
	 *
	 * @param array $data Request data.
	 * @return array<int,array{0:string,1:array}> Trigger IDs, each with its values from event().
	 */
	abstract public function read_events( $data );

	/**
	 * A trigger in the shape of Catalog::triggers().
	 *
	 * @param string   $label       Label.
	 * @param string   $description Description.
	 * @param string   $keywords    Other words to find it by.
	 * @param string[] $tokens      Values it gives, besides the person and the list.
	 * @return array
	 */
	protected function trigger( $label, $description, $keywords, $tokens = array() ) {
		return array(
			'label'       => $label,
			'description' => $description,
			'keywords'    => $keywords,
			'product'     => $this->id(),
			'service'     => $this->id(),
			'tokens'      => array_merge( array( 'email', 'name' ), $tokens, array( 'list_id', 'list_name' ) ),
			'available'   => Service_Events::is_connected( $this->id() ),
			/* translators: %s: service name, such as Mailchimp. */
			'needs'       => sprintf( __( 'a connected %s account', 'jetpack-flow-pkg' ), $this->label() ),
		);
	}

	/**
	 * Values of an event.
	 *
	 * @param array $values Values by name, as the service wrote them.
	 * @param mixed $more   Other fields of the person, such as custom ones.
	 * @return array<string,scalar>
	 */
	protected static function event( $values, $more = array() ) {
		$clean = array();
		foreach ( $values as $name => $value ) {
			$clean[ $name ] = is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, Payload::MAX_LENGTH ) : '';
		}
		if ( ! isset( $clean['name'] ) ) {
			$clean['name'] = trim( ( $clean['first_name'] ?? '' ) . ' ' . ( $clean['last_name'] ?? '' ) );
		}
		return $clean + Payload::flatten( is_array( $more ) ? $more : array() );
	}

	/**
	 * Fields for tags to add and remove.
	 *
	 * @return array[]
	 */
	protected static function tag_fields() {
		return array(
			self::text_field( 'add', __( 'Tags to add, separated by commas', 'jetpack-flow-pkg' ) ),
			self::text_field( 'remove', __( 'Tags to remove, separated by commas', 'jetpack-flow-pkg' ) ),
		);
	}

	/**
	 * Names in a text separated by commas.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	protected static function names( $text ) {
		return array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $text ) ), 'strlen' ) ) );
	}

	/**
	 * Error for a step without any tags.
	 *
	 * @return \WP_Error
	 */
	protected static function no_tags() {
		return new \WP_Error( 'no_tags', __( 'Enter a tag to add or remove.', 'jetpack-flow-pkg' ) );
	}
}
