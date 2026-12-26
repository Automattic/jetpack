<?php
/**
 * The questions a decision can answer.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Decisions;

use Automattic\Jetpack\Flow\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Builds and checks questions, in the format of TypeSafe's Jev: a map of ID to type, instructions and criteria.
 */
class Question {

	const MAX_QUESTIONS = 20;
	const MAX_OPTIONS   = 50;
	const MAX_LEVELS    = 10;

	/**
	 * Question format for AI apps.
	 */
	const GUIDE = 'Object of question ID (a-z, 0-9, _) to question, all answered in one call. Three types. noul, how likely a statement is true: {"type":"noul","instructions":"Is this urgent?"}. choice, one of a set: {"type":"choice","instructions":"Which team should answer?","criteria":{"billing":"Charges and invoices","sales":"Wants to buy","other":"Anything else"}}. score, a place on a scale from low to high, numbered from 0: {"type":"score","instructions":"How well does this fit?","criteria":["Not a fit","Partly","Ideal"]}. Give a choice an "other" option unless the options cover everything.';

	/**
	 * How likely it is that a statement is true.
	 *
	 * @param string     $instructions Yes or no question, or statement.
	 * @param array|null $criteria     Optional descriptions keyed `true` and `false`.
	 * @return array
	 */
	public static function noul( $instructions, $criteria = null ) {
		return array(
			'type'         => 'noul',
			'instructions' => $instructions,
		) + ( $criteria ? array( 'criteria' => $criteria ) : array() );
	}

	/**
	 * One option from a set.
	 *
	 * @param string $instructions Question.
	 * @param array  $criteria     Description per option.
	 * @return array
	 */
	public static function choice( $instructions, $criteria ) {
		return array(
			'type'         => 'choice',
			'instructions' => $instructions,
			'criteria'     => $criteria,
		);
	}

	/**
	 * A position on an ordered scale.
	 *
	 * @param string   $instructions Question.
	 * @param string[] $criteria     Levels from low to high, numbered from 0.
	 * @return array
	 */
	public static function score( $instructions, $criteria ) {
		return array(
			'type'         => 'score',
			'instructions' => $instructions,
			'criteria'     => array_values( $criteria ),
		);
	}

	/**
	 * Keep only the known parts, as plain text. Mistakes stay in, so that validate() can name them.
	 *
	 * @param mixed $questions Questions, or their JSON.
	 * @return array<string,array>
	 */
	public static function tidy( $questions ) {
		$questions = is_string( $questions ) ? json_decode( $questions, true ) : $questions;
		$clean     = array();
		foreach ( is_array( $questions ) ? array_slice( $questions, 0, self::MAX_QUESTIONS, true ) : array() as $id => $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}
			$text     = static fn( $value ) => is_scalar( $value ) ? trim( sanitize_textarea_field( (string) $value ) ) : '';
			$type     = $text( $question['type'] ?? '' );
			$criteria = array();
			foreach ( (array) ( $question['criteria'] ?? array() ) as $key => $value ) {
				if ( 'score' === $type ) {
					$criteria[] = $text( $value );
				} else {
					$criteria[ sanitize_text_field( (string) $key ) ] = $text( $value );
				}
			}
			$clean[ (string) $id ] = array(
				'type'         => $type,
				'instructions' => $text( $question['instructions'] ?? '' ),
			) + ( $criteria ? array( 'criteria' => $criteria ) : array() );
		}
		return $clean;
	}

	/**
	 * What is wrong with a set of questions, if anything.
	 *
	 * @param array<string,array> $questions Questions from tidy().
	 * @return \WP_Error|null
	 */
	public static function validate( $questions ) {
		if ( ! $questions ) {
			return self::error( __( 'Add at least one question.', 'jetpack-flow-pkg' ) );
		}
		foreach ( $questions as $id => $question ) {
			$count = count( $question['criteria'] ?? array() );
			if ( ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/', (string) $id ) || in_array( $id, Engine::OWN_OUTPUTS, true ) ) {
				/* translators: %s: name of a question. */
				return self::error( sprintf( __( 'Rename the question "%s". Use small letters, numbers and _, starting with a letter.', 'jetpack-flow-pkg' ), $id ) );
			}
			if ( '' === $question['instructions'] ) {
				/* translators: %s: name of a question. */
				return self::error( sprintf( __( 'Write what "%s" asks.', 'jetpack-flow-pkg' ), $id ) );
			}
			if ( ! in_array( $question['type'], array( 'noul', 'choice', 'score' ), true ) ) {
				/* translators: %s: name of a question. */
				return self::error( sprintf( __( 'The type of "%s" must be noul, choice or score.', 'jetpack-flow-pkg' ), $id ) );
			}
			if ( 'choice' === $question['type'] && ( $count < 2 || $count > self::MAX_OPTIONS || isset( $question['criteria'][''] ) ) ) {
				/* translators: 1: name of a question. 2: number. */
				return self::error( sprintf( __( '"%1$s" needs 2 to %2$d options, each with a name.', 'jetpack-flow-pkg' ), $id, self::MAX_OPTIONS ) );
			}
			if ( 'score' === $question['type'] && ( $count < 2 || $count > self::MAX_LEVELS || in_array( '', $question['criteria'], true ) ) ) {
				/* translators: 1: name of a question. 2: number. */
				return self::error( sprintf( __( '"%1$s" needs 2 to %2$d levels, each with a description.', 'jetpack-flow-pkg' ), $id, self::MAX_LEVELS ) );
			}
			if ( 'noul' === $question['type'] && array_diff_key( $question['criteria'] ?? array(), array_flip( array( 'true', 'false' ) ) ) ) {
				/* translators: %s: name of a question. */
				return self::error( sprintf( __( '"%s" can only describe true and false.', 'jetpack-flow-pkg' ), $id ) );
			}
			if ( preg_match( Engine::TOKEN, (string) wp_json_encode( $question, JSON_UNESCAPED_SLASHES ) ) ) {
				// Outside text in a question could tell the model how to answer it.
				/* translators: %s: name of a question. */
				return self::error( sprintf( __( '"%s" cannot use values from the trigger or other steps. Put them in the text to judge.', 'jetpack-flow-pkg' ), $id ) );
			}
		}
		return null;
	}

	/**
	 * Values a question gives the steps after it, without the name of the step.
	 *
	 * @param array<string,array> $questions Questions.
	 * @return string[]
	 */
	public static function outputs( $questions ) {
		$outputs = array();
		foreach ( $questions as $id => $question ) {
			$outputs[] = (string) $id;
			if ( 'noul' !== $question['type'] ) {
				$outputs[] = $id . '_confidence';
			}
			if ( 'score' === $question['type'] ) {
				$outputs[] = $id . '_level';
			}
		}
		return $outputs;
	}

	/**
	 * Error for a question that cannot be asked.
	 *
	 * @param string $message Message.
	 * @return \WP_Error
	 */
	private static function error( $message ) {
		return new \WP_Error( 'invalid_question', $message, array( 'status' => 400 ) );
	}
}
