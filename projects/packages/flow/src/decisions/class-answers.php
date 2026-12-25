<?php
/**
 * The answers of a decision.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Decisions;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Reads answers by question ID. Built from probabilities alone, so every provider gives the same kind of answer.
 */
class Answers {

	/**
	 * Answers keyed by question ID.
	 *
	 * @var array<string,array>
	 */
	private $answers = array();

	/**
	 * Who answered: `jev`, `ai`, or what a filter says.
	 *
	 * @var string
	 */
	private $provider;

	/**
	 * Work out each answer from its probabilities.
	 *
	 * @param string              $provider      Who answered.
	 * @param array<string,array> $questions     Questions.
	 * @param array<string,mixed> $probabilities Per question: a number for a noul, or numbers keyed by option or level.
	 * @return self|\WP_Error
	 */
	public static function from( $provider, $questions, $probabilities ) {
		$answers           = new self();
		$answers->provider = $provider;
		foreach ( $questions as $id => $question ) {
			$given  = $probabilities[ $id ] ?? null;
			$answer = 'noul' === $question['type'] ? self::noul_answer( $given ) : self::spread_answer( $question, $given );
			if ( ! $answer ) {
				/* translators: %s: name of a question. */
				return new \WP_Error( 'decision_unreadable', sprintf( __( 'The answer to "%s" could not be read.', 'jetpack-flow-pkg' ), $id ) );
			}
			$answers->answers[ $id ] = $answer;
		}
		return $answers;
	}

	/**
	 * Answer to a noul.
	 *
	 * @param mixed $given Probability.
	 * @return array|null
	 */
	private static function noul_answer( $given ) {
		if ( ! is_numeric( $given ) || $given < 0 || $given > 1 ) {
			return null;
		}
		return array(
			'type' => 'noul',
			'noul' => round( (float) $given, 4 ),
		);
	}

	/**
	 * Answer to a choice or a score.
	 *
	 * @param array $question Question.
	 * @param mixed $given    Probabilities keyed by option or level.
	 * @return array|null
	 */
	private static function spread_answer( $question, $given ) {
		$spread = array();
		foreach ( array_keys( $question['criteria'] ) as $key ) {
			$value = is_array( $given ) ? ( $given[ $key ] ?? null ) : null;
			if ( ! is_numeric( $value ) || $value < 0 ) {
				return null;
			}
			$spread[ $key ] = (float) $value;
		}
		$sum = array_sum( $spread );
		if ( $sum <= 0 ) {
			return null;
		}
		$spread = array_map( static fn( $value ) => $value / $sum, $spread );
		$top    = array_keys( $spread, max( $spread ), true )[0];
		$count  = count( $spread );
		$shown  = array_map( static fn( $value ) => round( $value, 4 ), $spread );

		if ( 'choice' === $question['type'] ) {
			return array(
				'type'          => 'choice',
				'choice'        => (string) $top,
				'confidence'    => round( ( $spread[ $top ] - 1 / $count ) / ( 1 - 1 / $count ), 4 ),
				'probabilities' => $shown,
			);
		}

		$score = 0;
		$away  = 0;
		$even  = 0;
		foreach ( $spread as $level => $value ) {
			$score += $level * $value;
			$away  += abs( $level - $top ) * $value;
			$even  += abs( $level - ( $count - 1 ) / 2 ) / $count;
		}
		return array(
			'type'          => 'score',
			'score'         => round( $score, 4 ),
			// Doubt between two neighboring levels counts less than doubt between the ends.
			'confidence'    => round( max( 0, 1 - $away / $even ), 4 ),
			'level'         => $top,
			'legend'        => $question['criteria'],
			'probabilities' => $shown,
		);
	}

	/**
	 * Who answered.
	 *
	 * @return string
	 */
	public function provider() {
		return $this->provider;
	}

	/**
	 * Probability from 0 to 1 that a noul is true.
	 *
	 * @param string $id Question ID.
	 * @return float|null
	 */
	public function noul( $id ) {
		return $this->answers[ $id ]['noul'] ?? null;
	}

	/**
	 * The most likely option.
	 *
	 * @param string $id Question ID.
	 * @return string|null
	 */
	public function choice( $id ) {
		return $this->answers[ $id ]['choice'] ?? null;
	}

	/**
	 * Position on the scale, from 0. It can lie between two levels.
	 *
	 * @param string $id Question ID.
	 * @return float|null
	 */
	public function score( $id ) {
		return $this->answers[ $id ]['score'] ?? null;
	}

	/**
	 * How sure the answer is, from 0 to 1. For a noul, how far it is from undecided.
	 *
	 * @param string $id Question ID.
	 * @return float|null
	 */
	public function confidence( $id ) {
		$noul = $this->noul( $id );
		return null === $noul ? ( $this->answers[ $id ]['confidence'] ?? null ) : round( abs( 2 * $noul - 1 ), 4 );
	}

	/**
	 * Probability of every option or level.
	 *
	 * @param string $id Question ID.
	 * @return array<string|int,float>
	 */
	public function probabilities( $id ) {
		return $this->answers[ $id ]['probabilities'] ?? array();
	}

	/**
	 * Whether an answer is sure enough to act on.
	 *
	 * @param string $id        Question ID.
	 * @param float  $threshold Lowest confidence, from 0 to 1.
	 * @return bool
	 */
	public function is_confident( $id, $threshold = 0.8 ) {
		return (float) $this->confidence( $id ) >= $threshold && isset( $this->answers[ $id ] );
	}

	/**
	 * Values for the steps of a flow, named as in Question::outputs().
	 *
	 * @return array<string,string|float>
	 */
	public function to_tokens() {
		$tokens = array();
		foreach ( $this->answers as $id => $answer ) {
			$tokens[ $id ] = $answer[ $answer['type'] ];
			if ( 'noul' !== $answer['type'] ) {
				$tokens[ $id . '_confidence' ] = $answer['confidence'];
			}
			if ( 'score' === $answer['type'] ) {
				$tokens[ $id . '_level' ] = $answer['legend'][ $answer['level'] ];
			}
		}
		return $tokens;
	}

	/**
	 * Everything, in the shape of the REST API.
	 *
	 * @return array{provider:string,answers:array<string,array>}
	 */
	public function to_array() {
		$answers = $this->answers;
		foreach ( $answers as $id => $answer ) {
			foreach ( array( 'probabilities', 'legend' ) as $map ) {
				if ( isset( $answer[ $map ] ) ) {
					// Levels are numbered from 0, which JSON would otherwise turn into a list.
					$answers[ $id ][ $map ] = (object) $answer[ $map ];
				}
			}
		}
		return array(
			'provider' => $this->provider,
			'answers'  => $answers,
		);
	}
}
