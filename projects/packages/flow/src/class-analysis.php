<?php
/**
 * Summarizes, judges and counts a text or collected items.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

/**
 * Each method returns the values it gives to the steps after it.
 */
class Analysis {

	const SENTIMENTS = array( 'positive', 'neutral', 'negative', 'mixed' );

	/**
	 * The most urgent first.
	 */
	const URGENCIES = array( 'high', 'medium', 'low' );

	const STYLES = array(
		'sentence'  => 'in one sentence',
		'paragraph' => 'in a short paragraph',
		'bullets'   => 'as a short bullet list',
		'report'    => 'as a short report: the main points first, then recurring themes with an example of each, then what needs attention. Use plain text with short headings on their own lines',
	);

	/**
	 * Summarize a text or collected items.
	 *
	 * @param array        $config Step config, tokens not yet replaced.
	 * @param array|string $input  Selection of items, or a text.
	 * @return array|\WP_Error
	 */
	public static function summarize( $config, $input ) {
		$found = self::material( $input );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! $found['items'] ) {
			return array( 'ai_text' => Items::nothing( $found['total'] ) );
		}

		$style = self::STYLES[ $config['style'] ?? '' ] ?? self::STYLES['sentence'];
		$focus = trim( (string) ( $config['focus'] ?? '' ) );
		if ( ! is_array( $input ) ) {
			$task = 'Summarize the content ' . $style . '.';
			$data = array( 'content' => $found['items'][0]['text'] );
		} else {
			$read = count( $found['items'] );
			$task = sprintf( 'Summarize the items as a whole, not one by one, %s. They are %s%s. There are %d.', $style, self::describe( $input ), self::period( $input ), $found['total'] );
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
		return array( 'ai_text' => $text );
	}

	/**
	 * Tell the sentiment of a text or of collected items.
	 *
	 * @param array        $config Step config, tokens not yet replaced.
	 * @param array|string $input  Selection of items, or a text.
	 * @return array|\WP_Error
	 */
	public static function sentiment( $config, $input ) {
		$counts = self::judge(
			$config,
			$input,
			'sentiment',
			self::SENTIMENTS,
			'Judge the sentiment of the author of each item: positive, neutral, negative, or mixed when it is clearly both. Questions and plain facts are neutral.'
		);
		if ( is_wp_error( $counts ) ) {
			return $counts;
		}
		$top = array_keys( $counts, max( $counts ), true );
		return array(
			'sentiment'      => ! array_sum( $counts ) ? 'none' : ( 1 === count( $top ) ? $top[0] : 'mixed' ),
			'positive_count' => $counts['positive'],
			'neutral_count'  => $counts['neutral'],
			'negative_count' => $counts['negative'],
			'mixed_count'    => $counts['mixed'],
		);
	}

	/**
	 * Tell how urgent a text is, or the most urgent of collected items.
	 *
	 * @param array        $config Step config, tokens not yet replaced.
	 * @param array|string $input  Selection of items, or a text.
	 * @return array|\WP_Error
	 */
	public static function urgency( $config, $input ) {
		$counts = self::judge(
			$config,
			$input,
			'urgency',
			self::URGENCIES,
			'Judge how soon someone has to act on each item. high: waiting until the next day would cause harm, such as a problem that stops people from buying or using something, a safety or security risk, or a deadline within a day. medium: it needs an answer or action within days. low: it can wait, or needs nothing, such as praise, news and advertising. Go by what happens if nobody acts, not by how the author words it: capital letters or the word "urgent" alone do not make it high.'
		);
		if ( is_wp_error( $counts ) ) {
			return $counts;
		}
		return array(
			// One urgent item must not get lost among many others.
			'urgency'      => (string) ( array_key_first( array_filter( $counts ) ) ?? 'none' ),
			'urgent_count' => $counts['high'],
		);
	}

	/**
	 * Have AI pick one option for each item, and count the picks.
	 *
	 * @param array        $config  Step config, tokens not yet replaced.
	 * @param array|string $input   Selection of items, or a text.
	 * @param string       $name    What to judge, as a key.
	 * @param string[]     $options What it can be.
	 * @param string       $task    Instructions.
	 * @return array<string,int>|\WP_Error Number of items by option, in the order of the options.
	 */
	private static function judge( $config, $input, $name, $options, $task ) {
		$found = self::material( $input );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$counts = array_fill_keys( $options, 0 );
		if ( ! $found['items'] ) {
			return $counts;
		}
		$items = array();
		foreach ( $found['items'] as $i => $item ) {
			$items[] = array(
				'n'    => $i + 1,
				'text' => $item['text'],
			);
		}
		$reply = AI::json(
			'',
			$task . ' Answer once for every n.',
			array(
				'answers' => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'n'   => array( 'type' => 'integer' ),
							$name => array(
								'type' => 'string',
								'enum' => $options,
							),
						),
						'required'             => array( 'n', $name ),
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
		$answers = array_intersect( array_column( (array) ( $reply['answers'] ?? array() ), $name, 'n' ), $options );
		$answers = array_intersect_key( $answers, array_flip( array_column( $items, 'n' ) ) );
		if ( count( $answers ) < count( $items ) ) {
			return new \WP_Error( 'ai_incomplete', __( 'The AI did not judge every item.', 'jetpack-flow-pkg' ) );
		}
		return array_merge( $counts, array_count_values( $answers ) );
	}

	/**
	 * Count the items, or the words in them, that mention something.
	 *
	 * @param array        $config Step config.
	 * @param array|string $input  Selection of items, or a text.
	 * @return array|\WP_Error
	 */
	public static function count( $config, $input ) {
		$words   = 'words' === ( $config['unit'] ?? '' );
		$mention = mb_strtolower( trim( (string) ( $config['mention'] ?? '' ) ) );
		if ( is_array( $input ) && ! $words && '' === $mention ) {
			$found = Items::read( $input, 0 );
			return is_wp_error( $found ) ? $found : array( 'counted' => $found['total'] );
		}

		$texts = array( (string) ( is_array( $input ) ? '' : $input ) );
		if ( is_array( $input ) ) {
			$found = Items::read( $input, Items::MAX_SEARCH, false );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			if ( $found['total'] > Items::MAX_SEARCH ) {
				/* translators: %d: number of items. */
				return new \WP_Error( 'too_many_items', sprintf( __( 'Flow can look through %d items at most. Collect a shorter period.', 'jetpack-flow-pkg' ), Items::MAX_SEARCH ) );
			}
			$texts = array_column( $found['items'], 'text' );
		}
		$texts = array_filter( $texts, static fn( $text ) => '' !== trim( $text ) && ( '' === $mention || false !== mb_strpos( mb_strtolower( $text ), $mention ) ) );
		return array( 'counted' => $words ? array_sum( array_map( static fn( $text ) => count( (array) preg_split( '/\s+/u', trim( $text ) ) ), $texts ) ) : count( $texts ) );
	}

	/**
	 * What to read.
	 *
	 * @param array|string $input Selection of items, or a text.
	 * @return array{total:int,items:array[]}|\WP_Error
	 */
	private static function material( $input ) {
		if ( is_array( $input ) ) {
			return Items::read( $input );
		}
		if ( '' === trim( $input ) ) {
			return new \WP_Error( 'ai_empty', __( 'There is nothing to send to the AI.', 'jetpack-flow-pkg' ) );
		}
		return array(
			'total' => 1,
			'items' => array(
				array(
					'date' => '',
					'text' => $input,
				),
			),
		);
	}

	/**
	 * What the items are, in English for the AI.
	 *
	 * @param array $selection Selection.
	 * @return string
	 */
	private static function describe( $selection ) {
		if ( 'table' === $selection['source'] ) {
			return 'records of the database table "' . $selection['query']['table'] . '"';
		}
		return 'custom' === $selection['source']
			? 'posts of the type "' . sanitize_key( $selection['post_type'] ) . '"'
			: str_replace( '_', ' ', sanitize_key( $selection['source'] ) );
	}

	/**
	 * The period, in English for the AI.
	 *
	 * @param array $selection Selection.
	 * @return string
	 */
	private static function period( $selection ) {
		return $selection['since'] ? sprintf( ' from %s to %s', wp_date( 'Y-m-d H:i', $selection['since'] ), wp_date( 'Y-m-d H:i', $selection['until'] ) ) : '';
	}
}
