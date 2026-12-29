<?php
/**
 * Listens for triggers, queues the matching flows, and knows how to run each action.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Flow\Connections\Integrations;
use Automattic\Jetpack\Flow\Integrations\Form_Webhooks;
use Automattic\Jetpack\Flow\Integrations\MailPoet_Integration;
use Automattic\Jetpack\Flow\Integrations\Post_To_Url;
use Automattic\Jetpack\Flow\Integrations\Site_Actions;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Trigger listeners, payload building and action execution. Runner decides when and as whom steps run.
 */
class Engine {

	/**
	 * Tokens the last action produced, merged into the payload for the steps after it.
	 *
	 * @var array<string,scalar>
	 */
	private static $outputs = array();

	/**
	 * User whose step is running.
	 *
	 * @var int
	 */
	private static $owner = 0;

	/**
	 * Period a step that collects items covers, see Items::collect().
	 *
	 * @var array
	 */
	private static $window = array();

	/**
	 * Names of values that came from another service, see Runner::keep_outputs().
	 *
	 * @var string[]
	 */
	private static $untrusted = array();

	/**
	 * Name of a value. A dot separates the name of the step that gave it.
	 */
	const NAME = '[a-z0-9_]+(?:\.[a-z0-9_]+)?';

	/**
	 * A {{token}} in a step's config, or {{token | fallback: 'text'}} with what to write when the value is empty.
	 */
	const TOKEN = '/\{\{\s*(' . self::NAME . ')\s*(?:\|\s*fallback:\s*\'([^{}]*)\'\s*)?\}\}/i';

	/**
	 * Values steps make themselves. No outside text or AI can steer them, so they may decide what a step changes.
	 */
	const OWN_OUTPUTS = array( 'draft_id', 'draft_url', 'coupon_code', 'count', 'counted' );

	/**
	 * Built-in actions that give values. What any other action gives was written by another service.
	 */
	const OWN_ACTIONS = array( 'create_draft', 'create_draft_page', 'woo_create_coupon', 'woo_create_product', 'collect_items', 'count', 'decide', 'ai_summarize', 'ai_sentiment', 'ai_generate_text', 'ai_generate_image' );

	/**
	 * Field types that are choices for the site owner alone.
	 */
	const CHOICES = array( 'select', 'role', 'user' );

	/**
	 * Actions that use the owner's own accounts on other services. All others run as no user.
	 */
	const AS_OWNER = array( 'google_sheet', 'social_share' );

	/**
	 * Start listening on `init`, once every plugin and the theme could filter the catalog.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'listen' ), 1 );
	}

	/**
	 * Hook up every trigger.
	 *
	 * @return void
	 */
	public static function listen() {
		foreach ( Catalog::triggers() as $id => $trigger ) {
			if ( empty( $trigger['hook'] ) ) {
				continue;
			}
			add_action(
				$trigger['hook'],
				static function ( ...$args ) use ( $id ) {
					$payload = self::payload( $id, $args );
					if ( null !== $payload ) {
						self::fire( $id, $payload );
					}
				},
				(int) ( $trigger['priority'] ?? 10 ),
				(int) ( $trigger['args'] ?? 1 )
			);
		}

		Triggers\Custom_Triggers::listen();
		Triggers\Schedules::init();
		Triggers\Jetpack_Checks::init();
		Triggers\Jetpack_Events::init();

		add_filter( 'set_site_transient_update_plugins', array( __CLASS__, 'detect_plugin_updates' ) );
		add_filter( 'set_site_transient_update_core', array( __CLASS__, 'detect_core_update' ) );

		add_action( 'jetpack_flow_event', array( __CLASS__, 'fire' ), 10, 2 );
		Runner::schedule();
	}

	/**
	 * Fire once for each plugin update WordPress has not told us about yet.
	 *
	 * @param mixed $value The update_plugins transient value being saved.
	 * @return mixed Unchanged.
	 */
	public static function detect_plugin_updates( $value ) {
		if ( ! is_object( $value ) || empty( $value->response ) ) {
			return $value;
		}

		$seen  = (array) get_option( 'jetpack_flow_seen_plugin_updates', array() );
		$fresh = array();
		foreach ( $value->response as $file => $update ) {
			$version = (string) ( $update->new_version ?? '' );
			if ( ( $seen[ $file ] ?? '' ) !== $version ) {
				$fresh[ $file ] = $version;
			}
		}
		if ( $fresh ) {
			update_option( 'jetpack_flow_seen_plugin_updates', array_merge( $seen, $fresh ), false );
			foreach ( $fresh as $file => $version ) {
				self::fire(
					'plugin_update_available',
					array(
						'plugin'  => $file,
						'version' => $version,
					)
				);
			}
		}
		return $value;
	}

	/**
	 * Fire once per new WordPress version.
	 *
	 * @param mixed $value The update_core transient value being saved.
	 * @return mixed Unchanged.
	 */
	public static function detect_core_update( $value ) {
		$offer = is_object( $value ) && ! empty( $value->updates[0] ) ? $value->updates[0] : null;
		if ( ! $offer || 'upgrade' !== ( $offer->response ?? '' ) ) {
			return $value;
		}

		$version = (string) ( $offer->current ?? '' );
		if ( '' !== $version && get_option( 'jetpack_flow_seen_core_update' ) !== $version ) {
			update_option( 'jetpack_flow_seen_core_update', $version, false );
			self::fire( 'wp_update_available', array( 'version' => $version ) );
		}
		return $value;
	}

	/**
	 * Queue every enabled flow that starts with this trigger.
	 *
	 * @param string     $trigger_id Trigger ID.
	 * @param array      $payload    Values available to {{tokens}}.
	 * @param int[]|null $chain      Flow IDs that led to this event; defaults to the run in progress.
	 * @return void
	 */
	public static function fire( $trigger_id, $payload = array(), $chain = null ) {
		$payload = is_array( $payload ) ? $payload : array();
		foreach ( Flow_Store::enabled_for( $trigger_id ) as $flow ) {
			if ( Triggers\Post_Triggers::matches( $trigger_id, $flow['trigger_config'][ $trigger_id ] ?? array(), $payload ) ) {
				self::queue_flow( $flow, $trigger_id, $payload, $chain );
			}
		}
	}

	/**
	 * Queue one flow, adding the values every trigger provides.
	 *
	 * @param array      $flow       The flow.
	 * @param string     $trigger_id Trigger ID.
	 * @param array      $payload    Values available to {{tokens}}.
	 * @param int[]|null $chain      Flow IDs that led to this event; defaults to the run in progress.
	 * @return int|\WP_Error|null Run ID, or null when skipped as a loop.
	 */
	public static function queue_flow( $flow, $trigger_id, $payload, $chain = null ) {
		$payload += array(
			'site_name' => get_bloginfo( 'name' ),
			'site_url'  => home_url(),
		);
		return Runner::queue( $flow, $trigger_id, $payload, $chain );
	}

	/**
	 * Give the steps after the current one more tokens.
	 *
	 * @param array<string,scalar> $outputs Token values.
	 * @return void
	 */
	public static function add_outputs( $outputs ) {
		self::$outputs = $outputs + self::$outputs;
	}

	/**
	 * Run one step, as no user unless its action is in AS_OWNER.
	 *
	 * @param array    $step      Step.
	 * @param array    $payload   Token values.
	 * @param int      $owner     User whose step it is, who also becomes the author of what it creates.
	 * @param array    $window    Period to collect items from, see Items::collect().
	 * @param string[] $untrusted Names of values that came from another service.
	 * @return array|\WP_Error Values the step made, for later steps.
	 */
	public static function run_step( $step, $payload, $owner, $window = array(), $untrusted = array() ) {
		// Checked on every run, as the owner may have lost the permission since they saved the flow.
		$action     = Catalog::actions()[ $step['type'] ] ?? array();
		$capability = Permissions::missing( $step, (int) $owner, $action );
		if ( '' !== $capability ) {
			return new \WP_Error( 'not_allowed', Permissions::message( $capability, $action['label'] ?? $step['type'] ) );
		}

		self::$window    = $window;
		self::$outputs   = array();
		self::$owner     = (int) $owner;
		self::$untrusted = $untrusted;
		$previous_user   = get_current_user_id();
		wp_set_current_user( in_array( $step['type'], self::AS_OWNER, true ) ? self::$owner : 0 );
		// Payloads carry visitors' text, so filter HTML even when the owner may post unfiltered HTML.
		kses_init_filters();

		try {
			$result = self::run_action( $step['type'], $step['config'], $payload );
			return is_wp_error( $result ) ? $result : self::$outputs;
		} finally {
			self::$untrusted = array();
			wp_set_current_user( $previous_user );
			kses_init();
		}
	}

	/**
	 * Replace {{token}} placeholders with payload values.
	 *
	 * @param string $template Text with tokens.
	 * @param array  $payload  Values.
	 * @return string
	 */
	public static function render( $template, $payload ) {
		return (string) preg_replace_callback(
			self::TOKEN,
			static function ( $matches ) use ( $payload ) {
				$value = $payload[ $matches[1] ] ?? '';
				if ( Items::is_selection( $value ) ) {
					return Items::as_text( $value );
				}
				$value = is_scalar( $value ) ? (string) $value : '';
				return '' === trim( $value ) ? ( $matches[2] ?? '' ) : $value;
			},
			(string) $template
		);
	}

	/**
	 * Refuse tokens where outside text could decide more than what a step says.
	 *
	 * A visitor's text can steer what an AI or another service answers, so that must never pick a recipient or destination.
	 *
	 * @param array         $config    Step config, tokens not yet replaced.
	 * @param array         $fields    Field definitions; `target` marks one that decides where a step sends or what it changes, `fixed` one that takes no tokens.
	 * @param string[]|null $untrusted Names of values that come from another service; defaults to those of the step in progress.
	 * @return \WP_Error|null
	 */
	public static function check_tokens( $config, $fields, $untrusted = null ) {
		$untrusted ??= self::$untrusted;
		foreach ( $fields as $field ) {
			preg_match_all( self::TOKEN, (string) ( $config[ $field['name'] ] ?? '' ), $used );
			if ( $used[1] && ( ! empty( $field['fixed'] ) || in_array( $field['type'] ?? 'text', self::CHOICES, true ) ) ) {
				/* translators: %s: field name, such as Role. */
				return new \WP_Error( 'token_not_allowed', sprintf( __( '"%s" cannot use values from the trigger or other steps. Choose one yourself.', 'jetpack-flow-pkg' ), (string) $field['label'] ), array( 'status' => 400 ) );
			}
			if ( ! empty( $field['target'] ) && implode( '', $used[2] ) !== '' ) {
				/* translators: %s: field name, such as Email address. */
				return new \WP_Error( 'fallback_not_allowed', sprintf( __( '"%s" cannot have a fallback text, because it decides who or what the step is about.', 'jetpack-flow-pkg' ), $field['label'] ), array( 'status' => 400 ) );
			}
			if ( ! empty( $field['target'] ) && array_filter( $used[1], static fn( $token ) => self::is_from_ai( $token ) || in_array( strtolower( $token ), $untrusted, true ) ) ) {
				/* translators: %s: field name, such as Email address. */
				return new \WP_Error( 'ai_target', sprintf( __( '"%s" cannot use an answer from AI or another service, because text from outside could change it.', 'jetpack-flow-pkg' ), $field['label'] ), array( 'status' => 400 ) );
			}
		}
		return null;
	}

	/**
	 * Whether an AI may have decided a value.
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	private static function is_from_ai( $token ) {
		$parts = explode( '.', strtolower( $token ) );
		return in_array( $parts[0], array( 'ai_text', 'sentiment' ), true ) || ( isset( $parts[1] ) && ! in_array( $parts[1], self::OWN_OUTPUTS, true ) );
	}

	/**
	 * A value that decides who or what a step is about, unless another service gave it.
	 *
	 * @param array  $payload Token values.
	 * @param string $name    Name.
	 * @return string
	 */
	private static function from_trigger( $payload, $name ) {
		return in_array( $name, self::$untrusted, true ) ? '' : (string) ( $payload[ $name ] ?? '' );
	}

	/**
	 * Keep the values an action made for the steps after it.
	 *
	 * @param array|\WP_Error $result Values, or what went wrong.
	 * @return true|\WP_Error
	 */
	private static function finish( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::$outputs = $result;
		return true;
	}

	/**
	 * Execute one action.
	 *
	 * @param string $type    Action ID.
	 * @param array  $config  Action config, tokens not yet replaced.
	 * @param array  $payload Trigger payload.
	 * @return true|\WP_Error
	 */
	public static function run_action( $type, $config, $payload ) {
		// Fail, and maybe retry, rather than send a message without its items.
		preg_match_all( self::TOKEN, implode( ' ', array_filter( (array) $config, 'is_scalar' ) ), $used );
		foreach ( array_intersect_key( $payload, array_flip( $used[1] ) ) as $value ) {
			$found = Items::is_selection( $value ) ? Items::read( $value ) : null;
			if ( is_wp_error( $found ) ) {
				return $found;
			}
		}

		$integration_result = Integrations::run_action( $type, (array) $config, $payload );
		if ( null !== $integration_result ) {
			return $integration_result;
		}

		$refused = self::check_tokens( (array) $config, Catalog::actions()[ $type ]['fields'] ?? array() );
		if ( $refused ) {
			return $refused;
		}

		$c = array();
		foreach ( (array) $config as $key => $value ) {
			$c[ $key ] = self::render( $value, $payload );
		}

		switch ( $type ) {
			case 'email_user':
				return self::email( $c, $payload );

			case 'webhook':
				$response = Form_Webhooks::deliver( $c['url'] ?? '', $payload, $c['method'] ?? 'POST', $c['format'] ?? 'json' );
				return self::http_result( $response );

			case 'post_to_url':
				$url = $c['url'] ?? '';
				return self::http_result( Form_Webhooks::guard( $url, static fn() => Post_To_Url::send( $url, $payload, $c['format'] ?? 'json' ) ) );

			case 'mailpoet_subscribe':
				return MailPoet_Integration::subscribe( $c['email'] ?? '', $c['first_name'] ?? '', $c['last_name'] ?? '', null, self::blank_to_null( $c['list_name'] ?? '' ) )
					? true
					: new \WP_Error( 'mailpoet_failed', __( 'Could not add the subscriber to MailPoet.', 'jetpack-flow-pkg' ) );

			case 'newsletter_subscribe':
				if ( ! class_exists( 'Jetpack_Subscriptions' ) ) {
					return new \WP_Error( 'jetpack_missing', __( 'Jetpack Subscriptions is not available.', 'jetpack-flow-pkg' ) );
				}
				$result = \Jetpack_Subscriptions::subscribe( $c['email'] ?? '', 0, false, array( 'source' => 'jetpack-flow' ) );
				return is_wp_error( $result ) ? $result : true;

			case 'podcast_create_episode':
				$category = class_exists( '\Automattic\Jetpack\Podcast\Feed\Customize_Feed' ) ? \Automattic\Jetpack\Podcast\Feed\Customize_Feed::resolve_category_id() : 0;
				$content  = $c['description'] ?? '';
				if ( ! empty( $c['audio_url'] ) ) {
					$content .= "\n\n<!-- wp:audio -->\n<figure class=\"wp-block-audio\"><audio controls src=\"" . esc_url( $c['audio_url'] ) . "\"></audio></figure>\n<!-- /wp:audio -->";
				}
				$id = wp_insert_post(
					array(
						'post_author'   => self::$owner,
						'post_title'    => $c['title'] ?? '',
						'post_content'  => $content,
						'post_status'   => 'publish' === ( $c['status'] ?? '' ) ? 'publish' : 'draft',
						'post_category' => $category > 0 ? array( $category ) : array(),
					),
					true
				);
				return is_wp_error( $id ) ? $id : true;

			case 'woo_add_order_note':
				return self::finish( Site_Actions::add_order_note( $c ) );

			case 'woo_create_coupon':
				return self::finish( Site_Actions::create_coupon( array( 'email_template' => (string) ( $config['email'] ?? '' ) ) + $c ) );

			case 'woo_create_product':
				return self::finish( Site_Actions::create_product( $c, self::$owner ) );

			case 'reply_to_comment':
				return self::finish( Site_Actions::reply_to_comment( $c, self::$owner ) );

			case 'update_form_response':
				return self::finish( Site_Actions::update_form_response( $c ) );

			case 'protect_start_scan':
				return self::finish( Site_Actions::start_scan() );

			case 'crm_add_contact':
				if ( ! function_exists( 'zeroBS_integrations_addOrUpdateCustomer' ) ) {
					return new \WP_Error( 'crm_missing', __( 'Jetpack CRM is not active.', 'jetpack-flow-pkg' ) );
				}
				$email = sanitize_email( $c['email'] ?? '' );
				if ( ! is_email( $email ) ) {
					return new \WP_Error( 'crm_email', __( 'The contact needs a valid email address.', 'jetpack-flow-pkg' ) );
				}
				$contact = array(
					'zbsc_email' => $email,
					'zbsc_fname' => $c['first_name'] ?? '',
					'zbsc_lname' => $c['last_name'] ?? '',
				);
				// The last argument keeps what a contact that exists has in the fields left empty here.
				// @phan-suppress-next-line PhanUndeclaredFunction -- Provided by Jetpack CRM.
				return zeroBS_integrations_addOrUpdateCustomer( 'jetpack_flow', $email, $contact, '', 'none', false, false, 'update', 'zbsc_', array(), true )
					? true
					: new \WP_Error( 'crm_failed', __( 'Could not add the contact to Jetpack CRM.', 'jetpack-flow-pkg' ) );

			case 'create_draft':
			case 'create_draft_page':
				$type_of_draft = array(
					'create_draft'      => 'post',
					'create_draft_page' => 'page',
				);
				$id            = wp_insert_post(
					array(
						'post_author'  => self::$owner,
						'post_type'    => $type_of_draft[ $type ],
						'post_title'   => $c['title'] ?? '',
						'post_content' => $c['content'] ?? '',
						'post_status'  => 'draft',
					),
					true
				);
				if ( is_wp_error( $id ) ) {
					return $id;
				}
				self::$outputs = array(
					'draft_id'  => $id,
					'draft_url' => self::edit_url( $id ),
				);
				return true;

			case 'wait':
				// Runner pauses the run.
				return true;

			case 'continue_if':
				// Runner checks the conditions, as it does for every step.
				return true;

			case 'decide':
				$content = $c['content'] ?? '';
				$answers = Decisions\Decision_Service::ask( array( 'content' => $content ), Decisions\Question::tidy( $config['questions'] ?? '' ) );
				if ( is_wp_error( $answers ) ) {
					return $answers;
				}
				self::$outputs = $answers->to_tokens();
				return true;

			case 'add_media':
				return self::add_media( $c );

			case 'akismet_check':
				return self::akismet_check( $c, $payload );

			case 'sensei_enrol_learner':
				return self::sensei_enrol( $c, $payload );

			case 'sensei_create_course':
				$id = wp_insert_post(
					array(
						'post_author'  => self::$owner,
						'post_type'    => 'course',
						'post_title'   => $c['title'] ?? '',
						'post_content' => $c['content'] ?? '',
						'post_status'  => 'draft',
					),
					true
				);
				return is_wp_error( $id ) ? $id : true;

			case 'collect_items':
				return self::finish( Items::collect( $c, self::$window ) );

			case 'ai_summarize':
			case 'ai_sentiment':
			case 'count':
				$only  = preg_match( '/^\s*' . trim( self::TOKEN, '/i' ) . '\s*$/i', (string) ( $config['content'] ?? '' ), $token ) ? ( $payload[ $token[1] ] ?? null ) : null;
				$input = Items::is_selection( $only ) ? $only : ( $c['content'] ?? '' );
				if ( 'count' === $type ) {
					return self::finish( Analysis::count( (array) $config, $input ) );
				}
				return self::finish( 'ai_sentiment' === $type ? Analysis::sentiment( (array) $config, $input ) : Analysis::summarize( (array) $config, $input ) );

			case 'ai_generate_text':
			case 'ai_generate_image':
				return self::ai( $type, (array) $config, $payload );
		}

		/**
		 * Runs an action registered through the `jetpack_flow_actions` filter.
		 *
		 * @since $$next-version$$
		 *
		 * @param true|\WP_Error $result  Result, defaults to an unknown-action error.
		 * @param array          $c       Config with tokens replaced.
		 * @param array          $payload Trigger payload.
		 */
		return apply_filters( "jetpack_flow_run_action_{$type}", new \WP_Error( 'unknown_action', __( 'Unknown action.', 'jetpack-flow-pkg' ) ), $c, $payload );
	}

	/**
	 * Run an AI action and give its answer to the next steps.
	 *
	 * @param string $type    Action ID.
	 * @param array  $config  Config, tokens not yet replaced.
	 * @param array  $payload Values available to {{tokens}}.
	 * @return true|\WP_Error
	 */
	private static function ai( $type, $config, $payload ) {
		$provider = (string) ( $config['provider'] ?? '' );
		// Values stay out of the instructions, which only name them.
		$data  = array();
		$task  = (string) preg_replace_callback(
			self::TOKEN,
			static function ( $match ) use ( $payload, &$data ) {
				$data[ $match[1] ] = self::render( $match[0], $payload );
				return '[' . $match[1] . ']';
			},
			(string) ( $config['prompt'] ?? '' )
		);
		$empty = '' === trim( $task ) || ( '' === trim( (string) preg_replace( '/\[[\w.]+\]/', '', $task ) ) && '' === trim( implode( '', $data ) ) );
		$task .= $data ? "\n\nEach name in [brackets] stands for the value with that name in the JSON object." : '';
		if ( $empty ) {
			return new \WP_Error( 'ai_empty', __( 'There is nothing to send to the AI.', 'jetpack-flow-pkg' ) );
		}

		if ( 'ai_generate_image' === $type ) {
			return self::ai_image( $task, $data, $provider, self::render( $config['prompt'], $payload ) );
		}
		$text = $data ? AI::text( '', $task, null, $data, $provider ) : AI::text( $task, '', null, array(), $provider );
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		self::$outputs = array( 'ai_text' => $text );
		return true;
	}

	/**
	 * Generate an image. Image models take no separate instructions, so all of it goes in the prompt.
	 *
	 * @param string $task     Instructions.
	 * @param array  $data     Outside text they refer to.
	 * @param string $provider AI provider, or empty for the default.
	 * @param string $title    Title of the image.
	 * @return true|\WP_Error
	 */
	private static function ai_image( $task, $data, $provider, $title ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new \WP_Error( 'ai_missing', __( 'No AI client is available. Connect a provider on the Connectors page.', 'jetpack-flow-pkg' ) );
		}
		try {
			$builder = wp_ai_client_prompt( $data ? $task . "\n\n" . AI::GUARD . "\n\n" . AI::data( $data ) : $task );
			if ( '' !== $provider ) {
				$builder = $builder->using_provider( $provider );
			}
			$image = $builder->generate_image();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'ai_failed', $e->getMessage() );
		}
		return is_wp_error( $image ) ? $image : self::save_ai_image( $image, $title );
	}

	/**
	 * Store a generated image in the media library.
	 *
	 * @param object $image  File object returned by the AI client.
	 * @param string $prompt Prompt, used as the attachment title.
	 * @return true|\WP_Error
	 */
	private static function save_ai_image( $image, $prompt ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes the provider's image bytes, not code.
		$bytes = is_object( $image ) && method_exists( $image, 'getBase64Data' ) ? base64_decode( (string) $image->getBase64Data(), true ) : false;
		if ( false === $bytes || '' === $bytes ) {
			return new \WP_Error( 'ai_no_image', __( 'The AI provider did not return an image.', 'jetpack-flow-pkg' ) );
		}

		$mime = method_exists( $image, 'getMimeType' ) ? (string) $image->getMimeType() : 'image/png';
		$ext  = wp_get_default_extension_for_mime_type( $mime );
		$file = wp_upload_bits( 'flow-ai-' . wp_generate_password( 8, false ) . '.' . ( $ext ? $ext : 'png' ), null, $bytes );
		if ( ! empty( $file['error'] ) ) {
			return new \WP_Error( 'ai_upload_failed', $file['error'] );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = wp_insert_attachment(
			array(
				'post_author'    => self::$owner,
				'post_mime_type' => $mime,
				'post_title'     => wp_trim_words( $prompt, 10, '' ),
				'post_status'    => 'inherit',
			),
			$file['file']
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );

		self::$outputs = array(
			'ai_image_url' => $file['url'],
			'ai_image_id'  => $id,
		);
		return true;
	}

	/**
	 * Enrol an existing user in a Sensei course.
	 *
	 * @param array $c       Config with tokens replaced.
	 * @param array $payload Trigger payload.
	 * @return true|\WP_Error
	 */
	private static function sensei_enrol( $c, $payload ) {
		if ( ! class_exists( 'Sensei_Utils' ) ) {
			return new \WP_Error( 'sensei_missing', __( 'Sensei LMS is not active.', 'jetpack-flow-pkg' ) );
		}

		$user      = get_user_by( 'email', sanitize_email( $c['email'] ?? '' ) );
		$course_id = (int) ( '' !== ( $c['course_id'] ?? '' ) ? $c['course_id'] : self::from_trigger( $payload, 'course_id' ) );
		if ( ! $user ) {
			return new \WP_Error( 'no_user', __( 'No user has that email address.', 'jetpack-flow-pkg' ) );
		}
		if ( 'course' !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'no_course', __( 'Choose a Sensei course.', 'jetpack-flow-pkg' ) );
		}

		// @phan-suppress-next-line PhanUndeclaredClassMethod -- Provided by Sensei LMS.
		return \Sensei_Utils::start_user_on_course( $user->ID, $course_id )
			? true
			: new \WP_Error( 'sensei_failed', __( 'Could not enrol the learner.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Download a file into the media library.
	 *
	 * @param array $c Config with tokens replaced.
	 * @return true|\WP_Error
	 */
	private static function add_media( $c ) {
		$url = $c['url'] ?? '';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// Nothing of the site's travels with a download, so it may be unencrypted.
		$tmp = Form_Webhooks::guard( $url, static fn() => download_url( $url ), false );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$name = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$id   = media_handle_sideload(
			array(
				'name'     => '' === $name ? 'flow-media' : $name,
				'tmp_name' => $tmp,
			),
			0,
			'' === ( $c['title'] ?? '' ) ? null : $c['title'],
			array( 'post_author' => self::$owner )
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return $id;
		}
		return true;
	}

	/**
	 * Ask Akismet whether some content is spam, and optionally email the verdict.
	 *
	 * @param array $c       Config with tokens replaced.
	 * @param array $payload Trigger payload.
	 * @return true|\WP_Error
	 */
	private static function akismet_check( $c, $payload ) {
		if ( ! class_exists( 'Akismet' ) || ! method_exists( 'Akismet', 'http_post' ) ) {
			return new \WP_Error( 'akismet_missing', __( 'Akismet is not active.', 'jetpack-flow-pkg' ) );
		}

		$fields = array(
			'blog'                 => home_url(),
			'blog_lang'            => get_locale(),
			'blog_charset'         => get_option( 'blog_charset' ),
			'comment_type'         => 'contact-form',
			'comment_author'       => $c['name'] ?? '',
			'comment_author_email' => $c['email'] ?? '',
			'comment_content'      => $c['content'] ?? '',
		);
		if ( ! empty( $payload['entry_url'] ) ) {
			$fields['permalink'] = $payload['entry_url'];
		}

		// @phan-suppress-next-line PhanUndeclaredClassMethod -- Provided by Akismet.
		$response = \Akismet::http_post( http_build_query( $fields, '', '&' ), 'comment-check' );
		if ( ! is_array( $response ) || empty( $response[1] ) ) {
			return new \WP_Error( 'akismet_failed', __( 'Akismet could not check the content.', 'jetpack-flow-pkg' ) );
		}

		$is_spam = 'true' === trim( (string) $response[1] );

		/**
		 * Fires after Flow asks Akismet about some content.
		 *
		 * @since $$next-version$$
		 *
		 * @param bool  $is_spam Whether Akismet considers the content spam.
		 * @param array $fields  The content that was checked.
		 */
		do_action( 'jetpack_flow_akismet_checked', $is_spam, $fields );

		$notify = sanitize_email( $c['notify_email'] ?? '' );
		if ( $is_spam && is_email( $notify ) ) {
			wp_mail(
				$notify,
				/* translators: %s: site name. */
				sprintf( __( '[%s] Akismet flagged content as spam', 'jetpack-flow-pkg' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				sprintf(
					/* translators: 1: author name, 2: author email, 3: content. */
					__( "Author: %1\$s\nEmail: %2\$s\n\n%3\$s", 'jetpack-flow-pkg' ),
					$fields['comment_author'],
					$fields['comment_author_email'],
					$fields['comment_content']
				)
			);
		}
		return true;
	}

	/**
	 * Send the email action.
	 *
	 * @param array $c       Config with tokens replaced.
	 * @param array $payload Trigger payload.
	 * @return true|\WP_Error
	 */
	private static function email( $c, $payload ) {
		$to = array();
		switch ( $c['recipient_type'] ?? 'user' ) {
			case 'user':
				$user = get_userdata( (int) ( $c['user_id'] ?? 0 ) );
				if ( $user ) {
					$to[] = $user->user_email;
				}
				break;
			case 'role':
				foreach ( get_users( array( 'role' => sanitize_key( $c['role'] ?? '' ) ) ) as $user ) {
					$to[] = $user->user_email;
				}
				break;
			case 'trigger_email':
				$to[] = self::from_trigger( $payload, 'email' );
				break;
			default:
				$to[] = $c['email'] ?? '';
		}

		$to = array_values( array_unique( array_filter( $to, 'is_email' ) ) );
		if ( ! $to ) {
			return new \WP_Error( 'no_recipient', __( 'No valid recipient for the email.', 'jetpack-flow-pkg' ) );
		}

		// Individual sends keep recipients from seeing each other.
		$sent = true;
		foreach ( $to as $address ) {
			$sent = wp_mail( $address, wp_strip_all_tags( $c['subject'] ?? '' ), $c['message'] ?? '' ) && $sent;
		}
		return $sent ? true : new \WP_Error( 'mail_failed', __( 'The email could not be sent.', 'jetpack-flow-pkg' ) );
	}

	/**
	 * Normalize an HTTP response into true or WP_Error.
	 *
	 * @param array|\WP_Error $response Response.
	 * @return true|\WP_Error
	 */
	private static function http_result( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return true;
		}
		/* translators: %d: HTTP status code. */
		return new \WP_Error( 'http_error', sprintf( __( 'Request failed with status %d.', 'jetpack-flow-pkg' ), $code ), array( 'remote_status' => $code ) );
	}

	/**
	 * Empty strings become null.
	 *
	 * @param string $value Value.
	 * @return string|null
	 */
	private static function blank_to_null( $value ) {
		return '' === $value ? null : $value;
	}

	/**
	 * Values that are only complete once the request that fired the trigger is over, and may change during a wait.
	 *
	 * @param string $id      Trigger ID.
	 * @param array  $payload Token values.
	 * @return array More token values.
	 */
	public static function details( $id, $payload ) {
		$names = static function ( $post_id, $taxonomy ) {
			$terms = get_the_terms( $post_id, $taxonomy );
			return is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
		};
		if ( in_array( $id, array( 'post_published', 'podcast_episode_published', 'post_pending' ), true ) && ! empty( $payload['post_id'] ) ) {
			return array(
				'categories' => $names( (int) $payload['post_id'], 'category' ),
				'tags'       => $names( (int) $payload['post_id'], 'post_tag' ),
			);
		}
		if ( Triggers\Post_Triggers::CUSTOM === $id && ! empty( $payload['post_id'] ) ) {
			return array(
				'categories' => implode( ', ', Triggers\Post_Triggers::terms_of( (int) $payload['post_id'], 'category' ) ),
				'tags'       => implode( ', ', Triggers\Post_Triggers::terms_of( (int) $payload['post_id'], 'tag' ) ),
			);
		}
		if ( in_array( $id, Triggers\Orders::TRIGGERS, true ) && ! empty( $payload['order_id'] ) ) {
			return Triggers\Orders::read( (int) $payload['order_id'] );
		}
		if ( 'product_published' === $id && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) ( $payload['product_id'] ?? 0 ) );
			if ( $product ) {
				return array(
					'product_name' => $product->get_name(),
					'product_text' => self::plain( $product->get_short_description() . "\n" . $product->get_description() ),
					'price'        => $product->get_price(),
					'currency'     => get_woocommerce_currency(),
					'sku'          => $product->get_sku(),
					'categories'   => $names( $product->get_id(), 'product_cat' ),
					'product_url'  => get_permalink( $product->get_id() ),
					'edit_url'     => self::edit_url( $product->get_id() ),
				);
			}
		}
		return array();
	}

	/**
	 * Post content as plain text, for messages and for AI.
	 *
	 * @param string $content Content with blocks and shortcodes.
	 * @return string
	 */
	private static function plain( $content ) {
		// Ends of blocks become line breaks, or the last and first words of two paragraphs would join.
		$content = preg_replace( '#</(p|h[1-6]|li|div|blockquote|td|figcaption)>|<br\s*/?>#i', "$0\n", strip_shortcodes( (string) $content ) );
		$content = html_entity_decode( wp_strip_all_tags( (string) $content ), ENT_QUOTES, 'UTF-8' );
		return mb_substr( trim( (string) preg_replace( '/\s*\n\s*/', "\n", $content ) ), 0, Decisions\Decision_Service::MAX_LENGTH );
	}

	/**
	 * Where to edit a post. Unlike get_edit_post_link(), it does not depend on who is signed in.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private static function edit_url( $id ) {
		return admin_url( 'post.php?post=' . (int) $id . '&action=edit' );
	}

	/**
	 * Every question of a form with its answer, one per line.
	 *
	 * @param array[] $fields Labels and values.
	 * @return string
	 */
	public static function form_answers( $fields ) {
		$lines = array();
		foreach ( $fields as $field ) {
			$value = is_scalar( $field['value'] ) ? trim( (string) $field['value'] ) : '';
			if ( '' !== $value ) {
				$lines[] = trim( (string) $field['label'], ' :' ) . ': ' . $value;
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Turn hook arguments into token values; null skips the event.
	 *
	 * @param string $id   Trigger ID.
	 * @param array  $args Hook arguments.
	 * @return array|null
	 */
	public static function payload( $id, $args ) {
		switch ( $id ) {
			case 'form_submitted':
			case 'form_spam_caught':
				list( $post_id, , $is_spam ) = array_pad( $args, 3, null );
				if ( ( 'form_spam_caught' === $id ) !== (bool) $is_spam || ! class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' ) ) {
					return null;
				}
				$feedback = \Automattic\Jetpack\Forms\ContactForm\Feedback::get( $post_id );
				if ( ! $feedback ) {
					return null;
				}
				return array_merge(
					array(
						'name'       => $feedback->get_author_name(),
						'email'      => $feedback->get_author_email(),
						'message'    => (string) $feedback->get_field_value_by_label( 'Message' ),
						'entry_id'   => (int) $post_id,
						'form_title' => $feedback->get_entry_title(),
						'entry_url'  => get_permalink( $post_id ),
						'all_fields' => self::form_answers( $feedback->get_compiled_fields( 'csv', 'label|value' ) ),
					),
					(array) $feedback->get_compiled_fields( 'webhook', 'id-value' )
				);

			case 'newsletter_subscribed':
				if ( 'success' !== ( $args[0] ?? '' ) && true !== ( $args[0] ?? null ) ) {
					return null;
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only echo of the submission that just succeeded.
				$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
				return array( 'email' => $email );

			case 'payment_received':
			case 'woo_product_purchased':
			case 'woo_new_order':
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( $args[0] ?? 0 ) : null;
				if ( ! $order ) {
					return null;
				}
				// WooCommerce saves the products of a new order after this hook, so details() reads the rest.
				return array( 'order_id' => $order->get_id() );

			case 'post_published':
			case 'page_published':
			case Triggers\Post_Triggers::CUSTOM:
				list( , $post, , $before ) = array_pad( $args, 4, null );
				if ( ! $post ) {
					return null;
				}
				// These wait for the categories and tags, which the block editor saves after the status.
				$args = array( $post->post_status, $before ? $before->post_status : 'new', $post );
				// Fall through.
			case 'podcast_episode_published':
			case 'post_pending':
				list( $new, $old, $post ) = array_pad( $args, 3, null );
				$status                   = 'post_pending' === $id ? 'pending' : 'publish';
				if ( $status !== $new || $status === $old || ! $post ) {
					return null;
				}
				$types = array(
					'page_published' => array( 'page' ),
					'post_pending'   => array( 'post', 'page' ),
				);
				if ( Triggers\Post_Triggers::CUSTOM === $id ) {
					$types[ $id ] = array_column( Triggers\Post_Triggers::post_types(), 'value' );
				}
				if ( ! in_array( $post->post_type, $types[ $id ] ?? array( 'post' ), true ) ) {
					return null;
				}
				if ( 'podcast_episode_published' === $id ) {
					$category = class_exists( '\Automattic\Jetpack\Podcast\Feed\Customize_Feed' ) ? \Automattic\Jetpack\Podcast\Feed\Customize_Feed::resolve_category_id() : 0;
					if ( $category <= 0 || ! has_category( $category, $post ) ) {
						return null;
					}
				}
				$author = get_userdata( $post->post_author );
				return array(
					'post_id'      => $post->ID,
					'post_type'    => $post->post_type,
					'post_title'   => get_the_title( $post ),
					'post_text'    => self::plain( $post->post_content ),
					'post_excerpt' => self::plain( $post->post_excerpt ),
					'post_url'     => get_permalink( $post ),
					'edit_url'     => self::edit_url( $post->ID ),
					'author_name'  => $author ? $author->display_name : '',
					'author_email' => $author ? $author->user_email : '',
				);

			case 'product_published':
				list( $new, $old, $post ) = array_pad( $args, 3, null );
				if ( 'publish' !== $new || 'publish' === $old || ! $post || 'product' !== $post->post_type ) {
					return null;
				}
				return array( 'product_id' => $post->ID );

			case 'comment_posted':
			case 'comment_spam_caught':
			case 'review_posted':
				$comment = get_comment( $args[0] ?? 0 );
				if ( ! $comment || ( 'review_posted' === $id && 'review' !== $comment->comment_type ) || ( 'comment_posted' === $id && 'review' === $comment->comment_type ) ) {
					return null;
				}
				$status = (string) ( $args[1] ?? '' );
				if ( 'trash' === $status ) {
					// Matched the site's list of disallowed words.
					return null;
				}
				$is_spam = 'spam' === $status;
				if ( ( 'comment_spam_caught' === $id ) !== $is_spam ) {
					return null;
				}
				if ( 'comment_spam_caught' === $id && 'true' !== get_comment_meta( $comment->comment_ID, 'akismet_result', true ) ) {
					return null;
				}
				$parent = $comment->comment_parent ? get_comment( (int) $comment->comment_parent ) : null;
				$known  = array(
					'1'    => 'approved',
					'spam' => 'spam',
				);
				$about  = 'review_posted' === $id
					? array(
						'product_id'   => (int) $comment->comment_post_ID,
						'product_name' => get_the_title( $comment->comment_post_ID ),
						'product_url'  => get_permalink( $comment->comment_post_ID ),
						// WooCommerce saves it earlier on the same hook.
						'rating'       => (int) get_comment_meta( $comment->comment_ID, 'rating', true ),
					)
					: array(
						'post_id'    => (int) $comment->comment_post_ID,
						'post_title' => get_the_title( $comment->comment_post_ID ),
						'post_url'   => get_permalink( $comment->comment_post_ID ),
					);
				return array(
					'comment_id'     => (int) $comment->comment_ID,
					'name'           => $comment->comment_author,
					'email'          => $comment->comment_author_email,
					'website'        => $comment->comment_author_url,
					'message'        => $comment->comment_content,
					'comment_status' => $known[ $status ] ?? 'pending',
					'reply_to'       => $parent ? $parent->comment_author . ': ' . wp_trim_words( $parent->comment_content, 20 ) : '',
				) + $about;

			case 'user_registered':
				$user = get_userdata( $args[0] ?? 0 );
				if ( ! $user ) {
					return null;
				}
				return array(
					'user_id'    => $user->ID,
					'name'       => $user->display_name,
					'first_name' => $user->first_name,
					'last_name'  => $user->last_name,
					'email'      => $user->user_email,
					'username'   => $user->user_login,
				);

			case 'sensei_course_enrolled':
			case 'sensei_course_completed':
			case 'sensei_lesson_completed':
				$user = get_userdata( $args[0] ?? 0 );
				$post = get_post( $args[1] ?? 0 );
				if ( ! $user || ! $post ) {
					return null;
				}
				$values = array(
					'user_id' => $user->ID,
					'name'    => $user->display_name,
					'email'   => $user->user_email,
				);
				if ( 'sensei_lesson_completed' === $id ) {
					return $values + array(
						'lesson_title' => get_the_title( $post ),
						'lesson_url'   => get_permalink( $post ),
					);
				}
				return $values + array(
					'course_id'    => $post->ID,
					'course_title' => get_the_title( $post ),
					'course_url'   => get_permalink( $post ),
				);

			case 'crm_contact_created':
				return array( 'contact_id' => (int) ( $args[0] ?? 0 ) );
		}

		return array();
	}
}
