<?php
/**
 * Shows what a flow would do, without doing it.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Triggers\Normalizer;
use Automattic\Jetpack\Flow\Triggers\Post_Triggers;
use Automattic\Jetpack\Flow\Triggers\Subjects;
use Automattic\Jetpack\Flow\Triggers\User_Logins;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Follows the steps of a flow for real orders, posts, comments or users as they are now. It sends, saves and asks AI nothing.
 */
class Preview {

	const EXAMPLES = 3;

	/**
	 * Most recent items to look through for ones that would start the flow.
	 */
	const LOOK_AT = 20;

	/**
	 * Actions that send every value of the run.
	 */
	const SENDS_ALL = array( 'webhook', 'post_to_url' );

	/**
	 * Preview a flow.
	 *
	 * @param mixed  $flow  Flow, saved or not.
	 * @param string $about What to try it on, such as `order:421`; defaults to the latest ones that fit the trigger.
	 * @return array{trigger:string,examples:array[]}|\WP_Error Without examples to try, there is one whose `about` is empty and whose values stay {{tokens}}.
	 */
	public static function run( $flow, $about = '' ) {
		$flow = Flow_Store::sanitize_one( $flow );
		if ( ! $flow || ! $flow['triggers'] || ! $flow['steps'] ) {
			return new \WP_Error( 'nothing_to_preview', __( 'A flow needs a trigger and an action before it can be previewed.', 'jetpack-flow-pkg' ), array( 'status' => 400 ) );
		}

		if ( '' !== $about ) {
			list( $kind, $id ) = array_pad( explode( ':', $about, 2 ), 2, '' );
			$trigger           = current( array_filter( $flow['triggers'], static fn( $trigger ) => $kind === ( Subjects::TRIGGERS[ $trigger ] ?? '' ) ) );
			if ( ! $trigger ) {
				/* translators: %s: what to try a flow on, such as order:421. */
				return new \WP_Error( 'wrong_example', sprintf( __( 'This flow does not start with "%s".', 'jetpack-flow-pkg' ), $about ), array( 'status' => 400 ) );
			}
			$ids = array( (int) $id );
			if ( ! self::may_read( $kind, (int) $id ) || null === Subjects::read( $kind, (int) $id ) ) {
				// The same answer for both, so that it does not tell what exists.
				return new \WP_Error( 'example_not_found', __( 'That example does not exist, or you may not see it.', 'jetpack-flow-pkg' ), array( 'status' => 404 ) );
			}
		} else {
			$linked  = array_intersect( $flow['triggers'], array_keys( Subjects::TRIGGERS ) );
			$trigger = $linked ? current( $linked ) : $flow['triggers'][0];
			$kind    = Subjects::TRIGGERS[ $trigger ] ?? '';
			$ids     = array_filter( '' === $kind ? array() : self::latest( $trigger, $flow['trigger_config'][ $trigger ] ?? array() ), static fn( $id ) => self::may_read( $kind, $id ) );
		}

		$examples = array();
		foreach ( array_slice( $ids, 0, self::EXAMPLES ) as $id ) {
			$values = Subjects::read( $kind, $id );
			if ( null !== $values ) {
				$examples[] = array(
					'about' => "$kind:$id",
					'label' => self::label( $kind, $id, $values ),
					'steps' => self::steps( $flow, $trigger, array( Subjects::IDS[ $kind ] => $id ) + $values ),
				);
			}
		}
		if ( ! $examples ) {
			$examples[] = array(
				'about' => '',
				'label' => '',
				'steps' => self::steps( $flow, $trigger, array() ),
			);
		}
		return compact( 'trigger', 'examples' );
	}

	/**
	 * What each step would do.
	 *
	 * @param array  $flow    Flow.
	 * @param string $trigger Trigger that starts it.
	 * @param array  $values  What the trigger gives; empty when that is not known.
	 * @return array[]
	 */
	private static function steps( $flow, $trigger, $values ) {
		$actions = Catalog::actions();
		$payload = $values + array(
			'site_name' => get_bloginfo( 'name' ),
			'site_url'  => home_url(),
		);
		$given   = Catalog::trigger_tokens( array( $trigger ) );
		$unknown = $given;
		if ( $values ) {
			$payload = Normalizer::normalize( $trigger, $payload, $flow['steps'], false );
			$unknown = array_diff( $given, array_keys( $payload ), Normalizer::tokens() );
		}
		// Without values, any name may still get one; with them, only what is unknown or comes from a step.
		$is_open = static function ( $name ) use ( &$unknown, &$payload, $values ) {
			return false !== strpos( $name, '.' ) || in_array( $name, $unknown, true ) || ( ! $values && ! isset( $payload[ $name ] ) );
		};

		$steps = array();
		foreach ( $flow['steps'] as $step ) {
			$action = $actions[ $step['type'] ];
			$entry  = array(
				'step'    => $step['id'],
				'type'    => $step['type'],
				'label'   => $action['label'],
				'status'  => 'runs',
				'message' => '',
				'fields'  => array(),
				'sends'   => array(),
			);
			$rules  = $step['only_if'];
			$open   = array_filter( $rules, static fn( $rule ) => Clock::has( $rule['value'] ) || $is_open( $rule['value'] ) );
			$unmet  = Conditions::unmet( array_diff_key( $rules, $open ), $payload );
			if ( $unmet ) {
				$stops   = 'continue_if' === $step['type'];
				$steps[] = array(
					'status'  => $stops ? 'stops' : 'skipped',
					'message' => Conditions::describe( $unmet ),
				) + $entry;
				if ( $stops ) {
					break;
				}
				continue;
			}
			if ( $open ) {
				$entry['status']  = 'depends';
				$entry['message'] = implode( ', ', array_map( array( Conditions::class, 'describe' ), $open ) );
			}

			if ( 'wait' === $step['type'] ) {
				$entry['status'] = $open ? 'depends' : 'waits';
			}
			$entry  = self::fill( $entry, $step, $action, $payload, $is_open );
			$picked = null;
			if ( Post_Picker::ACTION === $step['type'] ) {
				// Its post replaces the trigger's, also when a condition leaves open which post that is.
				$payload = array_diff_key( $payload, array_flip( $action['outputs'] ) );
				$picked  = 'runs' === $entry['status'] ? Post_Picker::find( $step['config'] ) : null;
			}
			if ( is_wp_error( $picked ) ) {
				$steps[] = array(
					'status'  => Post_Picker::NOTHING === $picked->get_error_code() ? 'stops' : 'fails',
					'message' => $picked->get_error_message(),
				) + $entry;
				break;
			}
			if ( $picked ) {
				/* translators: %s: title of a post. */
				$entry['message'] = sprintf( __( 'For example “%s”.', 'jetpack-flow-pkg' ), $picked['post_title'] );
				$payload          = array_replace( $payload, $picked );
				$unknown          = array_diff( $unknown, array_keys( $picked ) );
				$steps[]          = $entry;
				continue;
			}
			$steps[] = $entry;
			$unknown = array_merge( $unknown, array_diff( $action['outputs'] ?? array(), $values ? array_intersect( $given, array_keys( $payload ) ) : array() ) );
		}
		return $steps;
	}

	/**
	 * Fill in the settings of a step, and find out whether one that it needs would be empty.
	 *
	 * @param array    $entry   What the step would do so far.
	 * @param array    $step    Step.
	 * @param array    $action  Its action.
	 * @param array    $payload Values.
	 * @param callable $is_open Whether a value is not known yet.
	 * @return array
	 */
	private static function fill( $entry, $step, $action, $payload, $is_open ) {
		$config = $step['config'];
		$render = static fn( $text ) => (string) preg_replace_callback(
			Engine::TOKEN,
			static fn( $match ) => $is_open( strtolower( $match[1] ) ) ? $match[0] : Engine::render( $match[0], $payload ),
			$text
		);
		$empty  = '';
		$used   = array();
		foreach ( $action['fields'] ?? array() as $field ) {
			$raw = (string) ( $config[ $field['name'] ] ?? '' );
			if ( '' === $raw || ! Flow_Check::is_used( $field, $action, $config ) ) {
				continue;
			}
			preg_match_all( Engine::TOKEN, $raw, $tokens );
			$used  = array_merge( $used, $tokens[1] );
			$value = $render( $raw );
			if ( '' === trim( $value ) && ( ! empty( $field['required'] ) || ! empty( $field['target'] ) ) ) {
				/* translators: %s: field name, such as Phone number. */
				$empty = sprintf( __( '%s would be empty.', 'jetpack-flow-pkg' ), $field['label'] );
			}
			$options = array_column( $field['options'] ?? array(), 'label', 'value' );
			if ( 'email_user' !== $step['type'] || in_array( $field['name'], array( 'subject', 'message' ), true ) ) {
				$entry['fields'][] = array(
					'name'  => $field['name'],
					'label' => $field['label'],
					'value' => (string) ( $options[ $value ] ?? $value ),
				);
			}
		}

		if ( 'email_user' === $step['type'] ) {
			$to = self::to( array_map( $render, $config ), $payload, $is_open );
			array_unshift(
				$entry['fields'],
				array(
					'name'  => 'to',
					'label' => __( 'To', 'jetpack-flow-pkg' ),
					'value' => $to,
				)
			);
			$empty = '' === $to ? __( 'No valid recipient for the email.', 'jetpack-flow-pkg' ) : $empty;
		}

		if ( in_array( $step['type'], self::SENDS_ALL, true ) ) {
			$used = array_keys( array_filter( $payload, 'is_scalar' ) );
		}
		$entry['sends'] = array_values( array_unique( $used ) );
		if ( '' !== $empty ) {
			$entry['status']  = 'fails';
			$entry['message'] = $empty;
		}
		return $entry;
	}

	/**
	 * Who the email action would write to.
	 *
	 * @param array    $config  Config with tokens replaced.
	 * @param array    $payload Values.
	 * @param callable $is_open Whether a value is not known yet.
	 * @return string Empty when nobody.
	 */
	private static function to( $config, $payload, $is_open ) {
		$type = $config['recipient_type'] ?? 'user';
		if ( 'trigger_email' === $type && $is_open( 'email' ) ) {
			return '{{email}}';
		}
		if ( 'email' === $type && preg_match( Engine::TOKEN, (string) ( $config['email'] ?? '' ) ) ) {
			return $config['email'];
		}
		if ( 'role' === $type ) {
			// A role can have thousands of users.
			return translate_user_role( wp_roles()->get_names()[ $config['role'] ?? '' ] ?? '' );
		}
		return implode( ', ', Engine::recipients( $config, $payload ) );
	}

	/**
	 * Latest items that would have started a flow, newest first.
	 *
	 * @param string $trigger Trigger ID.
	 * @param array  $config  Its settings.
	 * @return int[]
	 */
	private static function latest( $trigger, $config ) {
		$posts = static fn( $args ) => get_posts(
			$args + array(
				'post_status' => 'publish',
				'numberposts' => self::LOOK_AT,
				'fields'      => 'ids',
			)
		);
		switch ( Subjects::TRIGGERS[ $trigger ] ) {
			case 'order':
				if ( ! function_exists( 'wc_get_orders' ) ) {
					return array();
				}
				// Refunded ones started the flow before the refund, and show what it does then.
				$statuses = array(
					'payment_received'      => array_merge( wc_get_is_paid_statuses(), array( 'refunded' ) ),
					'woo_product_purchased' => array( 'completed', 'refunded' ),
				);
				return array_map(
					static fn( $order ) => $order->get_id(),
					wc_get_orders(
						array(
							'type'    => 'shop_order',
							'limit'   => self::EXAMPLES,
							'orderby' => 'date',
							'order'   => 'DESC',
						) + ( isset( $statuses[ $trigger ] ) ? array( 'status' => $statuses[ $trigger ] ) : array() )
					)
				);
			case 'product':
				return $posts( array( 'post_type' => 'product' ) );
			case 'comment':
				return array_map(
					'intval',
					get_comments(
						array(
							'number' => self::EXAMPLES,
							'fields' => 'ids',
							'type'   => 'review_posted' === $trigger ? 'review' : 'comment',
							'status' => 'comment_spam_caught' === $trigger ? 'spam' : 'all',
						)
					)
				);
			case 'user':
				return array_map(
					'intval',
					get_users(
						array(
							'number'   => self::EXAMPLES,
							'fields'   => 'ID',
							'orderby'  => 'registered',
							'order'    => 'DESC',
							'role__in' => User_Logins::TRIGGER === $trigger ? User_Logins::roles( $config ) : array(),
						)
					)
				);
		}

		if ( 'podcast_episode_published' === $trigger ) {
			$category = class_exists( '\Automattic\Jetpack\Podcast\Feed\Customize_Feed' ) ? \Automattic\Jetpack\Podcast\Feed\Customize_Feed::resolve_category_id() : 0;
			return $category > 0 ? $posts( array( 'category' => $category ) ) : array();
		}
		if ( 'post_pending' === $trigger ) {
			return $posts(
				array(
					'post_type'   => array( 'post', 'page' ),
					'post_status' => 'pending',
				)
			);
		}
		$type = Post_Triggers::CUSTOM === $trigger ? (string) ( $config['post_type'] ?? '' ) : Post_Triggers::TYPES[ $trigger ];
		return array_filter(
			post_type_exists( $type ) ? $posts( array( 'post_type' => $type ) ) : array(),
			static fn( $id ) => Post_Triggers::matches(
				$trigger,
				$config,
				array(
					'post_id'   => $id,
					'post_type' => $type,
				)
			)
		);
	}

	/**
	 * Whether the current user may see an item outside Flow too.
	 *
	 * @param string $kind Kind.
	 * @param int    $id   ID.
	 * @return bool
	 */
	private static function may_read( $kind, $id ) {
		switch ( $kind ) {
			case 'order':
				return current_user_can( 'edit_shop_orders' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- From WooCommerce.
			case 'comment':
				return (bool) get_comment( $id ) && current_user_can( 'edit_comment', $id );
			case 'user':
				return current_user_can( 'list_users' );
			default:
				return (bool) get_post( $id ) && current_user_can( 'edit_post', $id );
		}
	}

	/**
	 * Name of an example.
	 *
	 * @param string $kind   Kind.
	 * @param int    $id     ID.
	 * @param array  $values Its values.
	 * @return string
	 */
	private static function label( $kind, $id, $values ) {
		switch ( $kind ) {
			case 'order':
				/* translators: 1: order number. 2: name of the customer. */
				return sprintf( __( 'Order %1$s, %2$s', 'jetpack-flow-pkg' ), $values['order_number'], '' === $values['name'] ? $values['email'] : $values['name'] );
			case 'comment':
				/* translators: 1: name of the person who commented. 2: title of the post or product. */
				return sprintf( __( '%1$s on %2$s', 'jetpack-flow-pkg' ), $values['name'], $values['post_title'] ?? $values['product_name'] ?? '' );
			default:
				$name = (string) ( $values['post_title'] ?? $values['product_name'] ?? $values['name'] ?? '' );
				return '' === $name ? "$kind $id" : $name;
		}
	}
}
