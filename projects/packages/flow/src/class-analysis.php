<?php
/**
 * Summarizes, judges and counts a text or the items from a period.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

/**
 * Each method returns the values it gives to the steps after it.
 */
class Analysis {

	const SENTIMENTS = array( 'positive', 'neutral', 'negative', 'mixed' );

	const STYLES = array(
		'sentence'  => 'in one sentence',
		'paragraph' => 'in a short paragraph',
		'bullets'   => 'as a short bullet list',
		'report'    => 'as a short report: the main points first, then recurring themes with an example of each, then what needs attention. Use plain text with short headings on their own lines',
	);

	/**
	 * Summarize a text, or everything from a period.
	 *
	 * @param array  $config  Step config, tokens not yet replaced.
	 * @param string $content The text, when that is what to summarize.
	 * @return array|\WP_Error
	 */
	public static function summarize( $config, $content ) {
		$found = self::material( $config, $content );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! $found['items'] ) {
			return array(
				'ai_text' => $found['total']
					? __( 'There was nothing to read in this period.', 'jetpack-flow-pkg' )
					: __( 'There was nothing new in this period.', 'jetpack-flow-pkg' ),
				'count'   => $found['total'],
			);
		}

		$style = self::STYLES[ $config['style'] ?? '' ] ?? self::STYLES['sentence'];
		$focus = trim( (string) ( $config['focus'] ?? '' ) );
		if ( self::is_text( $config ) ) {
			$task = 'Summarize the content ' . $style . '.';
			$data = array( 'content' => $found['items'][0]['text'] );
		} else {
			$read = count( $found['items'] );
			$task = sprintf( 'Summarize the items as a whole, not one by one, %s. They are %s%s. There are %d.', $style, self::describe( $config ), self::period( $config ), $found['total'] );
			$data = array( 'items' => $found['items'] );
			if ( $read < $found['total'] ) {
				$task .= sprintf( ' You only get the newest %d that have text: say so in the summary.', $read );
			}
		}
		$task .= '' === $focus ? '' : "\nFocus on: " . $focus;

		$text = AI::text( '', $task . "\nReply with the summary only.", null, $data, (string) ( $config['provider'] ?? '' ) );
		if ( is_wp_error( $text ) ) {
			return $text;
		}
		return array( 'ai_text' => $text ) + ( self::is_text( $config ) ? array() : array( 'count' => $found['total'] ) );
	}

	/**
	 * Tell the sentiment of a text, or of everything from a period.
	 *
	 * @param array  $config  Step config, tokens not yet replaced.
	 * @param string $content The text, when that is what to judge.
	 * @return array|\WP_Error
	 */
	public static function sentiment( $config, $content ) {
		$found = self::material( $config, $content );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$counts = array_fill_keys( self::SENTIMENTS, 0 );
		if ( $found['items'] ) {
			$items = array();
			foreach ( $found['items'] as $i => $item ) {
				$items[] = array(
					'n'    => $i + 1,
					'text' => $item['text'],
				);
			}
			$reply = AI::json(
				'',
				'Judge the sentiment of the author of each item: positive, neutral, negative, or mixed when it is clearly both. Questions and plain facts are neutral. Answer once for every n.',
				array(
					'answers' => array(
						'type'  => 'array',
						'items' => array(
							'type'                 => 'object',
							'properties'           => array(
								'n'         => array( 'type' => 'integer' ),
								'sentiment' => array(
									'type' => 'string',
									'enum' => self::SENTIMENTS,
								),
							),
							'required'             => array( 'n', 'sentiment' ),
							'additionalProperties' => false,
						),
					),
				),
				array( 'items' => $items ),
				(string) ( $config['provider'] ?? '' )
			);
			if ( is_wp_error( $reply ) ) {
				return $reply;
			}
			// Counted here, because an AI is poor at it.
			$answers = array_intersect( array_column( (array) ( $reply['answers'] ?? array() ), 'sentiment', 'n' ), self::SENTIMENTS );
			$answers = array_intersect_key( $answers, array_flip( array_column( $items, 'n' ) ) );
			if ( count( $answers ) < count( $items ) ) {
				return new \WP_Error( 'ai_incomplete', __( 'The AI did not judge every item.', 'jetpack-flow-pkg' ) );
			}
			$counts = array_merge( $counts, array_count_values( $answers ) );
		}

		$top = array_keys( $counts, max( $counts ), true );
		return array(
			'sentiment'      => ! $found['items'] ? 'none' : ( 1 === count( $top ) ? $top[0] : 'mixed' ),
			'positive_count' => $counts['positive'],
			'neutral_count'  => $counts['neutral'],
			'negative_count' => $counts['negative'],
			'mixed_count'    => $counts['mixed'],
			'count'          => $found['total'],
		);
	}

	/**
	 * Count the items from a period.
	 *
	 * @param array $config Step config.
	 * @return array|\WP_Error
	 */
	public static function count( $config ) {
		$found = Items::find( $config, 0 );
		return is_wp_error( $found ) ? $found : array( 'count' => $found['total'] );
	}

	/**
	 * Whether a step looks at one text. Steps saved before there were other sources do.
	 *
	 * @param array $config Step config.
	 * @return bool
	 */
	private static function is_text( $config ) {
		return in_array( $config['source'] ?? '', array( '', Items::TEXT ), true );
	}

	/**
	 * What a step looks at.
	 *
	 * @param array  $config  Step config.
	 * @param string $content Text.
	 * @return array{total:int,items:array[]}|\WP_Error
	 */
	private static function material( $config, $content ) {
		if ( ! self::is_text( $config ) ) {
			return Items::find( $config );
		}
		if ( '' === trim( $content ) ) {
			return new \WP_Error( 'ai_empty', __( 'There is nothing to send to the AI.', 'jetpack-flow-pkg' ) );
		}
		return array(
			'total' => 1,
			'items' => array(
				array(
					'date' => '',
					'text' => $content,
				),
			),
		);
	}

	/**
	 * What the items are, in English for the AI.
	 *
	 * @param array $config Step config.
	 * @return string
	 */
	private static function describe( $config ) {
		return 'custom' === $config['source']
			? 'posts of the type "' . sanitize_key( $config['post_type'] ?? '' ) . '"'
			: str_replace( '_', ' ', sanitize_key( $config['source'] ) );
	}

	/**
	 * The period, in English for the AI.
	 *
	 * @param array $config Step config.
	 * @return string
	 */
	private static function period( $config ) {
		$days = (int) ( $config['days'] ?? 0 );
		return $days ? sprintf( ' from %s to %s', wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS ), wp_date( 'Y-m-d' ) ) : '';
	}
}
