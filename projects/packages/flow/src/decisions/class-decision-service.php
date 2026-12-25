<?php
/**
 * Answers typed questions about a piece of content.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Decisions;

use Automattic\Jetpack\Flow\AI;
use Automattic\Jetpack\Flow\Catalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * One way to get a decision, whether a decision model or a general AI makes it.
 *
 *     $answers = Decision_Service::ask(
 *         array( 'comment' => $text ),
 *         array( 'hostile' => Question::noul( 'Does this comment attack a person?' ) )
 *     );
 *     if ( ! is_wp_error( $answers ) && $answers->noul( 'hostile' ) >= 0.9 ) { … }
 */
class Decision_Service {

	const MAX_LENGTH = 40000;

	/**
	 * Ask one or more questions about the same content, in one request.
	 *
	 * @param string|array        $state     What to judge. Named parts help the model.
	 * @param array<string,array> $questions Questions by ID, from Question.
	 * @return Answers|\WP_Error
	 */
	public static function ask( $state, $questions ) {
		$questions = Question::tidy( $questions );
		$invalid   = Question::validate( $questions );
		if ( $invalid ) {
			return $invalid;
		}
		if ( ! is_array( $state ) ) {
			$state = array( 'content' => (string) $state );
		}
		array_walk_recursive(
			$state,
			static function ( &$value ) {
				$value = is_string( $value ) ? mb_substr( wp_check_invalid_utf8( $value, true ), 0, self::MAX_LENGTH ) : $value;
			}
		);
		if ( ! preg_match( '/[^\s\[\]{}",:]/', (string) wp_json_encode( array_values( $state ), JSON_UNESCAPED_SLASHES ) ) ) {
			return new \WP_Error( 'decision_empty', __( 'There is nothing to judge.', 'jetpack-flow-pkg' ) );
		}

		/**
		 * Filters the probabilities before a model is asked, to decide with something else.
		 *
		 * @since $$next-version$$
		 *
		 * @param array|\WP_Error|null $probabilities Per question ID: a number for a noul, or numbers keyed by option or level.
		 * @param array                $state         What to judge.
		 * @param array                $questions     Questions.
		 */
		$given = apply_filters( 'jetpack_flow_pre_decide', null, $state, $questions );
		if ( null !== $given ) {
			return is_wp_error( $given ) ? $given : Answers::from( 'filter', $questions, (array) $given );
		}

		$provider = self::provider();
		if ( '' === $provider ) {
			return new \WP_Error( 'decision_unavailable', __( 'Nothing on this site can decide yet. Connect Jev or an AI provider on the Connectors page.', 'jetpack-flow-pkg' ) );
		}
		$given = 'jev' === $provider ? self::ask_jev( $state, $questions ) : self::ask_ai( $state, $questions );
		return is_wp_error( $given ) ? $given : Answers::from( $provider, $questions, $given );
	}

	/**
	 * What answers on this site: a decision model if one is connected, or else the AI provider.
	 *
	 * @return string `jev`, `ai`, or empty.
	 */
	public static function provider() {
		if ( function_exists( '\JevConnector\ask' ) && function_exists( '\JevConnector\is_ready' ) && \JevConnector\is_ready() ) {
			return 'jev';
		}
		return Catalog::is_ai_ready() ? 'ai' : '';
	}

	/**
	 * Ask Jev through the site's connector plugin.
	 *
	 * @param array               $state     What to judge.
	 * @param array<string,array> $questions Questions.
	 * @return array|\WP_Error Probabilities.
	 */
	private static function ask_jev( $state, $questions ) {
		$sent = array();
		foreach ( $questions as $id => $question ) {
			if ( isset( $question['criteria'] ) && 'score' !== $question['type'] ) {
				// Options named 0, 1 and 2 would otherwise be sent as a list.
				$question['criteria'] = (object) $question['criteria'];
			}
			$sent[ $id ] = $question;
		}
		try {
			$response = \JevConnector\ask( $state, $sent );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'decision_failed', $e->getMessage() );
		}
		if ( is_wp_error( $response ) ) {
			$status = preg_match( '/^jevc_http_(\d+)$/', (string) $response->get_error_code(), $match ) ? (int) $match[1] : 0;
			// 529 is how Jev says it is overloaded.
			return new \WP_Error( $response->get_error_code(), $response->get_error_message(), $status ? array( 'remote_status' => 529 === $status ? 503 : $status ) : null );
		}
		$given = array();
		foreach ( $questions as $id => $question ) {
			$given[ $id ] = 'noul' === $question['type'] ? $response->noul( $id ) : $response->probabilities( $id );
		}
		return $given;
	}

	/**
	 * Ask the site's general AI to estimate the probabilities.
	 *
	 * @param array               $state     What to judge.
	 * @param array<string,array> $questions Questions.
	 * @return array|\WP_Error Probabilities.
	 */
	private static function ask_ai( $state, $questions ) {
		$properties = array();
		$asked      = array();
		$number     = array( 'type' => 'number' );
		foreach ( $questions as $id => $question ) {
			$asked[ $id ] = $question;
			if ( 'noul' === $question['type'] ) {
				$properties[ $id ] = $number;
				continue;
			}
			// Options become numbered keys, as schemas do not take every name.
			$keys                     = array_map( static fn( $i ) => 'p' . $i, array_keys( array_keys( $question['criteria'] ) ) );
			$asked[ $id ]['criteria'] = array_combine( $keys, 'score' === $question['type'] ? $question['criteria'] : array_map( static fn( $name, $about ) => rtrim( $name . ': ' . $about, ': ' ), array_keys( $question['criteria'] ), $question['criteria'] ) );
			$properties[ $id ]        = array(
				'type'                 => 'object',
				'properties'           => array_fill_keys( $keys, $number ),
				'required'             => $keys,
				'additionalProperties' => false,
			);
		}
		$reply = AI::json(
			'Questions: ' . wp_json_encode( $asked, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'Judge the JSON object of outside text by answering every question on its own. For a noul, give the probability from 0 to 1 that the answer is yes. For a choice or score, give the probability of each key in criteria, adding up to 1. Be honest about doubt: spread the probability when the text does not settle it.',
			$properties,
			$state
		);
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		foreach ( $questions as $id => $question ) {
			if ( 'noul' === $question['type'] || ! is_array( $reply[ $id ] ?? null ) ) {
				continue;
			}
			$spread = array();
			foreach ( array_keys( $question['criteria'] ) as $i => $key ) {
				$spread[ $key ] = $reply[ $id ][ 'p' . $i ] ?? null;
			}
			$reply[ $id ] = $spread;
		}
		return $reply;
	}
}
