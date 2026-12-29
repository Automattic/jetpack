<?php
/**
 * Works out what a person still has to do before a flow can run.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Connections\Integration;
use Automattic\Jetpack\Flow\Connections\Integrations;
use Automattic\Jetpack\Flow\Connections\WPCOM_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Turns the result of Flow_Check into steps for the chat: accounts to connect, questions to answer, and the rest.
 */
class Setup_Guide {

	/**
	 * Fields that take more than one plain answer.
	 */
	const NOT_ASKED = array( 'questions', 'query', 'plugin' );

	/**
	 * What is left to do, in the order to do it. Leaves out a trigger or action whose plugin is off, or that is missing, which the dashboard sees by itself.
	 *
	 * @param mixed $flow Raw flow, saved or not.
	 * @return array<int,array{kind:string,step_id:string,message:string,field?:string,question?:string,instructions?:array[],service?:string,plugin?:array,setup?:string,module?:string,url?:string,link?:string}>
	 */
	public static function steps( $flow ) {
		$flow = Flow_Store::sanitize_one( $flow );
		if ( ! $flow ) {
			return array();
		}
		$actions  = Catalog::actions();
		$missing  = array();
		$triggers = Catalog::triggers();
		foreach ( Flow_Check::missing( array( 'triggers' => array_filter( $flow['triggers'], static fn( $id ) => ! self::needs_plugin( Catalog::trigger( $id, $triggers ) ) && ! self::unconnected( Catalog::trigger( $id, $triggers ) ) ) ) + $flow ) as $item ) {
			$missing[ $item['step'] ][] = $item;
		}

		$todo = array();
		foreach ( $flow['triggers'] as $id ) {
			$trigger = Catalog::trigger( $id, $triggers );
			$service = self::unconnected( $trigger );
			if ( $service ) {
				$todo[] = self::connect( array( 'id' => '' ), $trigger, $service );
			}
		}
		foreach ( $missing[0] ?? array() as $item ) {
			if ( '' === $item['field'] ) {
				$todo[] = self::note( '', $item['message'] );
			}
		}
		foreach ( $flow['steps'] as $i => $step ) {
			$action = $actions[ $step['type'] ];
			if ( self::needs_plugin( $action ) ) {
				continue;
			}
			$account = self::account( $step, $action );
			if ( $account ) {
				$todo[] = $account;
			}
			foreach ( $missing[ $i + 1 ] ?? array() as $item ) {
				$todo[] = self::todo( $step, $action, $item );
			}
		}
		return $todo;
	}

	/**
	 * How to ask for the value of a field.
	 *
	 * @param array $action Action.
	 * @param array $field  Field definition.
	 * @return string
	 */
	public static function question( $action, $field ) {
		if ( ! empty( $field['question'] ) ) {
			return $field['question'];
		}
		if ( 'message' === $field['name'] ) {
			/* translators: %s: action name, such as Send a Slack message. */
			return sprintf( __( 'What should the message say in “%s”?', 'jetpack-flow-pkg' ), $action['label'] );
		}
		/* translators: 1: field name, such as Title. 2: action name, such as Create a draft post. */
		return sprintf( __( 'What should “%1$s” be in “%2$s”?', 'jetpack-flow-pkg' ), $field['label'], $action['label'] );
	}

	/**
	 * Whether a trigger or action waits for a plugin that the dashboard offers to install.
	 *
	 * @param array $item Trigger or action.
	 * @return bool
	 */
	private static function needs_plugin( $item ) {
		$plugin = Catalog::plugins()[ $item['requires'] ?? '' ] ?? null;
		return $plugin && ! ( $item['available'] ?? true ) && 'active' !== Catalog::plugin_status( $plugin['file'] );
	}

	/**
	 * The service that a trigger waits for, while it has no connection.
	 *
	 * @param array|null $trigger Trigger.
	 * @return Integration|null
	 */
	private static function unconnected( $trigger ) {
		return $trigger && ! ( $trigger['available'] ?? true ) ? Integrations::get( $trigger['service'] ?? '' ) : null;
	}

	/**
	 * The account a step needs with WordPress.com. Whether it is connected takes a remote request, so the dashboard asks for that.
	 *
	 * @param array $step   Step.
	 * @param array $action Its action.
	 * @return array|null
	 */
	private static function account( $step, $action ) {
		$service = Integrations::get( $action['service'] ?? '' );
		if ( ! $service instanceof WPCOM_Integration || ! $action['available'] ) {
			return null;
		}
		$setup = $service->setup();
		return $setup
			? self::note( $step['id'], $setup['message'], $setup['url'], $setup['label'] )
			: self::connect( $step, $action, $service );
	}

	/**
	 * What to do about one missing thing.
	 *
	 * @param array $step   Step.
	 * @param array $action Its action.
	 * @param array $item   From Flow_Check::missing().
	 * @return array
	 */
	private static function todo( $step, $action, $item ) {
		$plugin = 'plugin' === $item['field'] ? self::plugin( $step ) : null;
		if ( $plugin ) {
			return array(
				'kind'    => 'plugin',
				'step_id' => $step['id'],
				'message' => $item['message'],
				'plugin'  => $plugin,
			);
		}
		$field   = array_column( $action['fields'], null, 'name' )[ $item['field'] ] ?? null;
		$service = Integrations::get( $action['service'] ?? '' );
		if ( $service && 'connection_id' === $item['field'] && ! $field['options'] ) {
			return self::connect( $step, $action, $service );
		}
		$is_filled = $field && '' !== trim( (string) ( $step['config'][ $field['name'] ] ?? '' ) );
		if ( $field && ! in_array( $field['type'], self::NOT_ASKED, true ) && ! ( $is_filled && ! empty( $field['reads'] ) ) ) {
			return array(
				'kind'     => 'question',
				'step_id'  => $step['id'],
				'field'    => $field['name'],
				'question' => self::question( $action, $field ),
				// Says what is wrong with the current value, if there is one.
				'message'  => $is_filled ? $item['message'] : '',
			) + ( $service && 'recipients' === ( $field['suggest'] ?? '' ) ? array( 'instructions' => $service->instructions() ) : array() );
		}
		if ( ! empty( $action['plan_required'] ) ) {
			return self::note( $step['id'], $item['message'], admin_url( 'admin.php?page=my-jetpack#/add-social' ), __( 'See plans', 'jetpack-flow-pkg' ) );
		}
		if ( ! $field && ! $action['available'] && ! empty( $action['setup'] ) ) {
			return self::jetpack( $step, $action );
		}
		if ( ! $field && ! $action['available'] && ( 'decide' === $step['type'] || 0 === strpos( $step['type'], 'ai_' ) ) && AI::connect_url() ) {
			return self::note( $step['id'], $item['message'], AI::connect_url(), __( 'Connect an AI provider', 'jetpack-flow-pkg' ) );
		}
		return self::note( $step['id'], $item['message'] );
	}

	/**
	 * The plugin that a step collects from, when the chat can turn it on.
	 *
	 * @param array $step Step.
	 * @return array{name:string,file:string,status:string}|null
	 */
	private static function plugin( $step ) {
		$plugin = Items::missing_plugin( $step['config'] );
		$status = $plugin ? Catalog::plugin_status( $plugin['file'] ) : 'active';
		// Any other plugin may not be on WordPress.org, so only one that is here already can be offered.
		$is_known = $plugin && in_array( $plugin['file'], array_column( Catalog::plugins(), 'file' ), true );
		return 'inactive' === $status || ( 'missing' === $status && $is_known ) ? $plugin + compact( 'status' ) : null;
	}

	/**
	 * An account to connect.
	 *
	 * @param array       $step    Step, with an empty ID for a trigger.
	 * @param array       $action  Its action, or the trigger.
	 * @param Integration $service Service.
	 * @return array
	 */
	private static function connect( $step, $action, $service ) {
		return array(
			'kind'    => 'connect',
			'step_id' => $step['id'],
			'service' => $service->id(),
			/* translators: 1: action name, such as Send a Telegram message. 2: service name, such as Telegram. */
			'message' => sprintf( __( '“%1$s” needs a %2$s account.', 'jetpack-flow-pkg' ), $action['label'], $service->label() ),
		);
	}

	/**
	 * What an active Jetpack lacks, which the chat can set up.
	 *
	 * @param array $step   Step.
	 * @param array $action Its action, with `setup` as connection or module.
	 * @return array
	 */
	private static function jetpack( $step, $action ) {
		$message = 'module' === $action['setup']
			/* translators: %s: action name, such as Shorten URLs. */
			? __( '“%s” needs WP.me Shortlinks, a Jetpack feature that is off. Want me to turn it on now?', 'jetpack-flow-pkg' )
			/* translators: %s: action name, such as Shorten URLs. */
			: __( '“%s” needs Jetpack to be connected to WordPress.com. It is free and only takes a moment.', 'jetpack-flow-pkg' );
		return array(
			'kind'    => 'jetpack',
			'step_id' => $step['id'],
			'message' => sprintf( $message, $action['label'] ),
			'setup'   => $action['setup'],
			'module'  => $action['module'] ?? '',
		);
	}

	/**
	 * Something to do elsewhere, or in the flow itself when there is no URL.
	 *
	 * @param string $step_id Step ID, or empty for the triggers.
	 * @param string $message Message.
	 * @param string $url     Where to do it.
	 * @param string $link    Text of the link.
	 * @return array
	 */
	private static function note( $step_id, $message, $url = '', $link = '' ) {
		return array( 'kind' => 'note' ) + compact( 'step_id', 'message', 'url', 'link' );
	}
}
