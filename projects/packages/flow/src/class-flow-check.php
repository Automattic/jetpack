<?php
/**
 * Finds what a flow still needs before it can run.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Decisions\Question;
use Automattic\Jetpack\Flow\Triggers\Post_Triggers;
use Automattic\Jetpack\Flow\Triggers\Schedules;
use Automattic\Jetpack\Flow\Triggers\Subjects;
use Automattic\Jetpack\Flow\Triggers\User_Logins;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Compares a flow with the catalog, so a flow that could only fail is never switched on.
 */
class Flow_Check {

	/**
	 * What is missing, in words to show or to ask the person for.
	 *
	 * @param array $flow Flow with `triggers` and `steps`, and its `owner` unless the current user is about to save it.
	 * @return array<int,array{step:int,field:string,message:string}> Step 0 is the trigger or the flow itself.
	 */
	public static function missing( $flow ) {
		if ( ! empty( $flow['problem'] ) ) {
			return array( self::item( 0, '', $flow['problem'] ) );
		}
		$missing  = array();
		$triggers = Catalog::triggers();
		$actions  = Catalog::actions();
		foreach ( $flow['triggers'] as $id ) {
			$trigger = Catalog::trigger( $id, $triggers );
			$problem = $trigger ? self::unavailable( $id, $trigger ) : self::gone( $id );
			if ( '' === $problem && Schedules::CUSTOM === Schedules::base( $id ) && ! Schedules::next( $id, $flow['trigger_config'][ $id ] ?? array(), time() ) ) {
				$problem = __( 'Choose a date that exists. No month has the one you chose.', 'jetpack-flow-pkg' );
			}
			if ( '' === $problem ) {
				$problem = Post_Triggers::problem( $id, $flow['trigger_config'][ $id ] ?? array() );
			}
			if ( '' === $problem ) {
				$problem = User_Logins::problem( $id, $flow['trigger_config'][ $id ] ?? array() );
			}
			if ( '' !== $problem ) {
				$missing[] = self::item( 0, '', $problem );
			}
		}
		if ( ! $flow['triggers'] ) {
			$missing[] = self::item( 0, 'triggers', __( 'Choose what starts the flow.', 'jetpack-flow-pkg' ) );
		}
		if ( ! $flow['steps'] ) {
			$missing[] = self::item( 0, 'steps', __( 'Add at least one action.', 'jetpack-flow-pkg' ) );
		}
		$values    = Values::of_triggers( $flow['triggers'] );
		$described = Values::all();
		$names     = self::names( $flow['triggers'] );
		$given     = array();
		$choices   = array_filter( array_map( static fn( $value ) => array_column( $value['options'], 'value' ), $values ) );
		$texts     = array_keys( array_filter( $values, static fn( $value ) => 'number' !== $value['type'] ) );
		$collected = false;
		$has_post  = false;
		$untrusted = array();
		$scheduled = $flow['triggers'] && ! array_filter( $flow['triggers'], static fn( $id ) => 0 !== strpos( $id, 'schedule_' ) );
		foreach ( array_values( $flow['steps'] ) as $i => $step ) {
			$action = $actions[ $step['type'] ] ?? null;
			if ( ! $action ) {
				$missing[] = self::item( $i + 1, '', self::gone( $step['type'] ) );
				continue;
			}
			$type   = (string) $step['type'];
			$fields = self::fields( $action, (array) $step['config'], $untrusted ) + ( Post_Picker::ACTION === $type ? Post_Picker::problems( (array) $step['config'] ) : array() ) + self::conditions( $step, $given, $choices, $texts, $names );
			foreach ( $collected ? array() : $action['fields'] ?? array() as $field ) {
				$value = (string) ( $step['config'][ $field['name'] ] ?? '' );
				// A schedule brings nothing to read but the time.
				if ( preg_match( '/\{\{\s*' . Items::TOKEN . '\s*[|}]/i', $value ) || ( $scheduled && ! empty( $field['reads'] ) && '{{all_fields}}' === trim( $value ) ) ) {
					$fields += array( $field['name'] => __( 'add a "Collect items" step before it, and read {{collected_items}}.', 'jetpack-flow-pkg' ) );
				}
			}
			foreach ( $scheduled && ! $has_post ? $action['fields'] ?? array() : array() as $field ) {
				if ( ! empty( $field['target'] ) && preg_match( '/\{\{\s*post_id\s*[|}]/i', (string) ( $step['config'][ $field['name'] ] ?? '' ) ) ) {
					$fields += array( $field['name'] => __( 'add a "Pick a post" step before it, to choose which post.', 'jetpack-flow-pkg' ) );
				}
			}
			$collected = $collected || 'collect_items' === $type;
			$has_post  = $has_post || in_array( 'post_id', $action['outputs'] ?? array(), true );
			if ( ! in_array( $type, Engine::OWN_ACTIONS, true ) && ! empty( $action['outputs'] ) ) {
				// A run keeps the trigger's own value under a name that both give.
				$untrusted = array_merge( $untrusted, array_diff( $action['outputs'], Catalog::trigger_tokens( $flow['triggers'] ) ) );
				foreach ( empty( $step['name'] ) ? array() : $action['outputs'] as $output ) {
					$untrusted[] = $step['name'] . '.' . $output;
				}
			}
			$names = $names ? array_merge( $names, $action['outputs'] ?? array() ) : array();
			foreach ( in_array( $type, Engine::OWN_ACTIONS, true ) ? $action['outputs'] ?? array() : array() as $output ) {
				$options = array_column( $described[ $output ]['options'] ?? array(), 'value' );
				if ( $options ) {
					$choices[ $output ] = $options;
					if ( ! empty( $step['name'] ) ) {
						$choices[ $step['name'] . '.' . $output ] = $options;
					}
				}
			}
			if ( ! empty( $step['name'] ) ) {
				$questions = 'decide' === $type ? Question::tidy( $step['config']['questions'] ?? '' ) : array();
				foreach ( $questions ? Question::outputs( $questions ) : ( $action['outputs'] ?? array() ) as $output ) {
					$given[] = $step['name'] . '.' . $output;
				}
				foreach ( $questions as $id => $question ) {
					if ( 'choice' === $question['type'] ) {
						$choices[ $step['name'] . '.' . $id ] = array_map( 'strval', array_keys( $question['criteria'] ?? array() ) );
					}
				}
			}
			$inactive = 'collect_items' === $type ? Items::problem( (array) $step['config'] ) : '';
			if ( '' !== $inactive ) {
				$missing[] = self::item( $i + 1, 'plugin', $inactive );
				continue;
			}
			// A missing connection also makes its action unavailable, and says more.
			$problem = isset( $fields['connection_id'] ) ? '' : self::unavailable( $type, $action );
			$problem = '' === $problem ? self::forbidden( $step, $action, $flow['owner'] ?? get_current_user_id() ) : $problem;
			if ( '' !== $problem ) {
				$missing[] = self::item( $i + 1, '', $problem );
				continue;
			}
			foreach ( $fields as $name => $problem ) {
				/* translators: 1: action name, such as Send a WhatsApp message. 2: what is missing. */
				$missing[] = self::item( $i + 1, (string) $name, sprintf( __( '%1$s: %2$s', 'jetpack-flow-pkg' ), $action['label'], $problem ) );
			}
		}
		return $missing;
	}

	/**
	 * Every name without a dot that the steps can use, when that is certain.
	 *
	 * @param string[] $ids Trigger IDs.
	 * @return string[] Empty when a trigger may give more than it lists.
	 */
	private static function names( $ids ) {
		foreach ( $ids as $id ) {
			if ( ! in_array( Subjects::TRIGGERS[ $id ] ?? '', array( 'order', 'product' ), true ) ) {
				return array();
			}
		}
		return $ids ? array_merge( array( 'site_name', 'site_url', Items::TOKEN ), Catalog::trigger_tokens( $ids ) ) : array();
	}

	/**
	 * Error that lists what is missing.
	 *
	 * @param array[] $missing Result of missing().
	 * @return \WP_Error
	 */
	public static function error( $missing ) {
		return new \WP_Error(
			'incomplete_flow',
			/* translators: %s: list of what is missing. */
			sprintf( __( 'This flow cannot run yet. %s', 'jetpack-flow-pkg' ), implode( ' ', array_column( $missing, 'message' ) ) ),
			array(
				'status'  => 400,
				'missing' => $missing,
			)
		);
	}

	/**
	 * Add to each flow what stops it, such as a step whose plugin is gone. Unfinished steps are not a problem.
	 *
	 * @param array[] $flows Flows.
	 * @return array[]
	 */
	public static function with_problems( $flows ) {
		$triggers = Catalog::triggers();
		$actions  = Catalog::actions();
		foreach ( $flows as &$flow ) {
			$parts = array();
			foreach ( $flow['triggers'] as $id ) {
				$trigger = Catalog::trigger( $id, $triggers );
				$parts[] = $trigger ? self::unavailable( $id, $trigger ) : self::gone( $id );
				$parts[] = $flow['enabled'] ? Post_Triggers::problem( $id, $flow['trigger_config'][ $id ] ?? array() ) : '';
				$parts[] = $flow['enabled'] ? User_Logins::problem( $id, $flow['trigger_config'][ $id ] ?? array() ) : '';
			}
			foreach ( $flow['steps'] as $step ) {
				$action  = $actions[ $step['type'] ] ?? null;
				$problem = $action ? self::unavailable( $step['type'], $action ) : self::gone( $step['type'] );
				$parts[] = $action && '' === $problem ? self::forbidden( $step, $action, $flow['owner'] ) : $problem;
				$parts[] = 'collect_items' === $step['type'] ? Items::problem( (array) $step['config'] ) : '';
				$parts[] = $flow['enabled'] && Post_Picker::ACTION === $step['type'] ? implode( ' ', Post_Picker::problems( (array) $step['config'] ) ) : '';
			}
			$parts = array_unique( array_filter( $parts ) );
			if ( '' === $flow['problem'] ) {
				$flow['problem'] = implode( ' ', $parts );
			}
		}
		return $flows;
	}

	/**
	 * One missing thing.
	 *
	 * @param int    $step    Position of the step, from 1.
	 * @param string $field   Field name, or empty.
	 * @param string $message Message.
	 * @return array{step:int,field:string,message:string}
	 */
	private static function item( $step, $field, $message ) {
		return compact( 'step', 'field', 'message' );
	}

	/**
	 * Message for an ID that is no longer in the catalog.
	 *
	 * @param string $id Trigger or action ID.
	 * @return string
	 */
	private static function gone( $id ) {
		/* translators: %s: trigger or action ID. */
		return sprintf( __( '"%s" no longer exists on this site.', 'jetpack-flow-pkg' ), $id );
	}

	/**
	 * Why the person a step runs for may not run it.
	 *
	 * @param array $step   Step.
	 * @param array $action Its action.
	 * @param int   $owner  User ID.
	 * @return string Empty when they may.
	 */
	private static function forbidden( $step, $action, $owner ) {
		$capability = Permissions::missing( $step, $owner, $action );
		return '' === $capability ? '' : Permissions::message( $capability, $action['label'] );
	}

	/**
	 * Why a trigger or action cannot be used on this site.
	 *
	 * @param string $id   ID.
	 * @param array  $item Trigger or action.
	 * @return string Empty when it can.
	 */
	private static function unavailable( $id, $item ) {
		if ( $item['available'] ?? true ) {
			return '';
		}
		if ( ! empty( $item['plan_required'] ) ) {
			/* translators: %s: action name, such as Create a Google Sheet. */
			return sprintf( __( '"%s" needs a paid Jetpack Social plan.', 'jetpack-flow-pkg' ), $item['label'] );
		}
		$needed = Catalog::plugins()[ $item['requires'] ?? '' ] ?? null;
		if ( $needed && 'active' === Catalog::plugin_status( $needed['file'] ) ) {
			/* translators: 1: trigger or action name. 2: plugin name. */
			return sprintf( __( '"%1$s" needs a feature of %2$s that is off or missing.', 'jetpack-flow-pkg' ), $item['label'], $needed['name'] );
		}
		$plugin = $item['needs'] ?? $needed['name'] ?? '';
		if ( '' !== $plugin ) {
			/* translators: 1: trigger or action name. 2: plugin name, or a feature to turn on. */
			return sprintf( __( '"%1$s" needs %2$s.', 'jetpack-flow-pkg' ), $item['label'], $plugin );
		}
		return 'decide' === $id || 0 === strpos( $id, 'ai_' )
			/* translators: %s: action name, such as Summarize with AI. */
			? sprintf( __( '"%s" needs an AI provider. Connect one on the Connectors page.', 'jetpack-flow-pkg' ), $item['label'] )
			/* translators: %s: trigger or action name. */
			: sprintf( __( '"%s" is not available on this site.', 'jetpack-flow-pkg' ), $item['label'] );
	}

	/**
	 * Problems with the conditions of a step, and with the answers of earlier steps it uses.
	 *
	 * @param array                  $step    Step.
	 * @param string[]               $given   Values with a dot that earlier steps give.
	 * @param array<string,string[]> $choices Possible values, for those with a fixed set.
	 * @param string[]               $texts   Values that are never a number.
	 * @param string[]               $names   All values without a dot, or empty when others are possible.
	 * @return array<string,string> Message per field name.
	 */
	private static function conditions( $step, $given, $choices, $texts, $names ) {
		$rules = $step['only_if'] ?? array();
		if ( ! $rules && 'continue_if' === $step['type'] ) {
			return array( 'only_if' => __( 'add at least one condition.', 'jetpack-flow-pkg' ) );
		}
		preg_match_all( Engine::TOKEN, (string) wp_json_encode( $step['config'], JSON_UNESCAPED_SLASHES ), $used );
		foreach ( array_merge( array_column( $rules, 'value' ), array_map( 'strtolower', $used[1] ) ) as $name ) {
			if ( false !== strpos( $name, '.' ) && ! in_array( $name, $given, true ) ) {
				/* translators: 1: name of a value. 2: list of names. */
				return array( 'only_if' => sprintf( __( 'no earlier step gives "%1$s". Available: %2$s.', 'jetpack-flow-pkg' ), $name, $given ? implode( ', ', $given ) : '-' ) );
			}
		}
		foreach ( $names ? array_merge( array_filter( array_column( $rules, 'value' ), static fn( $name ) => ! Clock::has( $name ) ), $used[1] ) : array() as $name ) {
			if ( '' !== $name && false === strpos( $name, '.' ) && ! in_array( $name, $names, true ) ) {
				/* translators: 1: name of a value. 2: list of names. */
				return array( 'only_if' => sprintf( __( 'nothing gives "%1$s". Available: %2$s.', 'jetpack-flow-pkg' ), $name, implode( ', ', array_unique( $names ) ) ) );
			}
		}
		foreach ( $rules as $rule ) {
			$problem = Conditions::problem( $rule, $choices, $texts );
			if ( '' !== $problem ) {
				return array( 'only_if' => $problem );
			}
		}
		return array();
	}

	/**
	 * Problems with the values of a step.
	 *
	 * @param array    $action    Action.
	 * @param array    $config    Step config.
	 * @param string[] $untrusted Names of values that earlier steps get from other services.
	 * @return array<string,string> Message per field name.
	 */
	private static function fields( $action, $config, $untrusted ) {
		$problems = array();
		foreach ( $action['fields'] ?? array() as $field ) {
			$name = $field['name'];
			if ( ! self::is_used( $field, $action, $config ) ) {
				continue;
			}
			$value    = trim( (string) ( $config[ $name ] ?? '' ) );
			$required = ! empty( $field['required'] ) || ( isset( $field['showIf'] ) && empty( $field['optional'] ) );
			$refused  = Engine::check_tokens( $config, array( $field ), $untrusted );
			if ( 'questions' === $field['type'] ) {
				$refused = Question::validate( Question::tidy( $value ) );
			}
			if ( 'query' === $field['type'] ) {
				$problem = Table_Query::problem( Table_Query::tidy( $value ) );
				$refused = '' === $problem ? null : new \WP_Error( 'invalid_query', $problem );
			}
			if ( 'plugin' === $field['type'] ) {
				$problem = '' === $value && 'table' === ( $config['source'] ?? '' ) ? __( 'say which plugin the data belongs to.', 'jetpack-flow-pkg' ) : '';
				$refused = '' === $problem ? null : new \WP_Error( 'missing_plugin', $problem );
			}
			if ( $refused ) {
				$problems[ $name ] = $refused->get_error_message();
			} elseif ( '' === $value && $required ) {
				$problems[ $name ] = 'connection_id' === $name && empty( $field['options'] )
					? __( 'connect an account first.', 'jetpack-flow-pkg' )
					/* translators: %s: field name, such as Phone number. */
					: sprintf( __( '%s is missing.', 'jetpack-flow-pkg' ), $field['label'] );
			} elseif ( '' !== $value && ! self::is_valid( $field, $value ) ) {
				/* translators: %s: field name, such as Connection. */
				$problems[ $name ] = sprintf( __( '%s has a value that does not exist or is not valid.', 'jetpack-flow-pkg' ), $field['label'] );
			}
		}
		return $problems;
	}

	/**
	 * Whether a field counts with the other settings of its step.
	 *
	 * @param array $field  Field definition.
	 * @param array $action Action.
	 * @param array $config Step config.
	 * @return bool
	 */
	public static function is_used( $field, $action, $config ) {
		foreach ( $field['showIf'] ?? array() as $other => $needed ) {
			$chosen = $config[ $other ] ?? array_column( $action['fields'], 'default', 'name' )[ $other ] ?? '';
			if ( ! in_array( $chosen, (array) $needed, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a filled-in value can work.
	 *
	 * @param array  $field Field definition.
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_valid( $field, $value ) {
		switch ( $field['type'] ?? 'text' ) {
			case 'select':
				return in_array( $value, array_map( 'strval', array_column( $field['options'] ?? array(), 'value' ) ), true );
			case 'number':
				// Those of added services have no limits, and may take a value from another step.
				return ! isset( $field['max'] ) || ctype_digit( $value ) && (int) $value >= $field['min'] && (int) $value <= $field['max'];
			case 'user':
				return (bool) get_userdata( (int) $value );
			case 'role':
				return (bool) get_role( $value );
			case 'email':
				return (bool) preg_match( Engine::TOKEN, $value ) || is_email( $value );
			case 'url':
				return empty( $field['https'] ) || 0 === stripos( $value, 'https://' );
			default:
				return true;
		}
	}
}
