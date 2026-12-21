<?php
/**
 * The shared placement section of Settings > Sharing.
 *
 * @package automattic/jetpack-sharing-likes
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack\Sharing_Likes\Settings;

/**
 * Renders "Show buttons on", which governs where sharing buttons, Like buttons,
 * and Jetpack's Comment Likes appear. Its own section because it belongs to no feature alone.
 */
final class Placement_Section {

	/**
	 * Anchor the feature sections link to.
	 */
	public const ANCHOR = 'jetpack-sharing-placement';

	/**
	 * Older keyword values of `sharing-options['global']['show']`, as lists.
	 *
	 * @since $$next-version$$
	 */
	public const LEGACY_SHOW = array(
		'posts'       => array( 'post', 'page' ),
		'index'       => array( 'index' ),
		'posts-index' => array( 'post', 'page', 'index' ),
	);

	/**
	 * Identifies the Sharing buttons section to `render_summary()`.
	 */
	public const FEATURE_SHARING = 'sharing';

	/**
	 * Identifies the Like buttons section to `render_summary()`.
	 */
	public const FEATURE_LIKES = 'likes';

	/**
	 * Identifies the Comment Likes section to `render_summary()`.
	 */
	public const FEATURE_COMMENT_LIKES = 'comment-likes';

	/**
	 * Where a feature's buttons currently appear, stated inside that feature's
	 * own section.
	 *
	 * This setting governs several features but lives in none, so each section
	 * says what it means for that feature and links here to change it. It also
	 * surfaces a placement that hides the buttons entirely, which is otherwise
	 * only visible on this section further down the page.
	 *
	 * Each feature gets a complete sentence: interpolating the feature name into
	 * a shared one does not translate.
	 *
	 * @param string $feature One of the FEATURE_* constants.
	 */
	public static function render_summary( string $feature ): void {
		$labels = array_map( array( __CLASS__, 'label_for' ), self::selected_post_types() );

		if ( $labels === array() ) {
			$nowhere = array(
				self::FEATURE_SHARING       => __( 'Sharing buttons are currently not shown anywhere.', 'jetpack-sharing-likes' ),
				self::FEATURE_LIKES         => __( 'Like buttons are currently not shown anywhere.', 'jetpack-sharing-likes' ),
				self::FEATURE_COMMENT_LIKES => __( 'Comment Likes are currently not shown anywhere.', 'jetpack-sharing-likes' ),
			);
			$summary = $nowhere[ $feature ] ?? $nowhere[ self::FEATURE_SHARING ];
		} else {
			$somewhere = array(
				/* translators: %s: comma-separated list of places, for example "Posts, Pages". */
				self::FEATURE_SHARING       => __( 'Sharing buttons currently appear on: %s.', 'jetpack-sharing-likes' ),
				/* translators: %s: comma-separated list of places, for example "Posts, Pages". */
				self::FEATURE_LIKES         => __( 'Like buttons currently appear on: %s.', 'jetpack-sharing-likes' ),
				/* translators: %s: comma-separated list of places, for example "Posts, Pages". */
				self::FEATURE_COMMENT_LIKES => __( 'Comment Likes currently appear on comments on: %s.', 'jetpack-sharing-likes' ),
			);
			$summary   = sprintf( $somewhere[ $feature ] ?? $somewhere[ self::FEATURE_SHARING ], implode( ', ', $labels ) );
		}

		printf(
			'<p class="description">%1$s <a href="#%2$s">%3$s</a></p>',
			esc_html( $summary ),
			esc_attr( self::ANCHOR ),
			esc_html__( 'Change where they appear', 'jetpack-sharing-likes' )
		);
	}

	/**
	 * Every place the buttons can appear: `index` for the front page, archives and search, then public post types.
	 *
	 * @return string[]
	 */
	public static function choices(): array {
		$choices = array_values( get_post_types( array( 'public' => true ) ) );
		array_unshift( $choices, 'index' );

		return $choices;
	}

	/**
	 * Render the section.
	 */
	public static function render(): void {
		$shown = self::selected_post_types();

		$choices = self::choices();
		?>
		<div class="jetpack-sharing-settings__section" id="<?php echo esc_attr( self::ANCHOR ); ?>">
			<h2><?php echo esc_html( self::heading() ); ?></h2>
			<?php ob_start(); ?>
				<table class="form-table">
					<tbody>
					<?php
					/**
					 * Filters the HTML at the beginning of the "Show button on" row.
					 *
					 * @module sharedaddy
					 *
					 * @since jetpack-2.1.0
					 *
					 * @param string $var Opening HTML tag at the beginning of the "Show button on" row.
					 */
					echo apply_filters( 'sharing_show_buttons_on_row_start', '<tr valign="top">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
						<th scope="row"></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><span><?php echo esc_html( self::heading() ); ?></span></legend>
								<?php foreach ( $choices as $choice ) : ?>
									<label>
										<input type="checkbox" name="show[]" value="<?php echo esc_attr( $choice ); ?>" <?php checked( in_array( $choice, $shown, true ) ); ?> />
										<?php echo esc_html( self::label_for( $choice ) ); ?>
									</label><br />
								<?php endforeach; ?>
							</fieldset>
						</td>
					<?php
					/**
					 * Filters the HTML at the end of the "Show button on" row.
					 *
					 * @module sharedaddy
					 *
					 * @since jetpack-2.1.0
					 *
					 * @param string $var Closing HTML tag at the end of the "Show button on" row.
					 */
					echo apply_filters( 'sharing_show_buttons_on_row_end', '</tr>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
					</tbody>
				</table>
			<?php Settings_Form::render_fields( Settings_Form::SECTION_PLACEMENT, (string) ob_get_clean() ); ?>
		</div>
		<?php
	}

	/**
	 * Heading naming the features this section governs.
	 *
	 * "Show buttons on" sat directly below the Like buttons section and read as
	 * though it belonged to it. Naming the features makes the shared scope
	 * legible without a second line of copy.
	 */
	private static function heading(): string {
		$key = implode(
			'+',
			array_keys(
				array_filter(
					array(
						'sharing'  => Section_State::configures( Sharing_Section::state() ),
						'likes'    => Section_State::configures( Likes_Section::state() ),
						'comments' => Environment::comment_likes_follow_likes_settings(),
					)
				)
			)
		);

		$headings = array(
			'sharing+likes+comments' => __( 'Where sharing buttons, Like buttons, and Comment Likes appear', 'jetpack-sharing-likes' ),
			'sharing+likes'          => __( 'Where sharing and Like buttons appear', 'jetpack-sharing-likes' ),
			'sharing+comments'       => __( 'Where sharing buttons and Comment Likes appear', 'jetpack-sharing-likes' ),
			'likes+comments'         => __( 'Where Like buttons and Comment Likes appear', 'jetpack-sharing-likes' ),
			'likes'                  => __( 'Where Like buttons appear', 'jetpack-sharing-likes' ),
			'comments'               => __( 'Where Comment Likes appear', 'jetpack-sharing-likes' ),
		);

		return $headings[ $key ] ?? __( 'Where sharing buttons appear', 'jetpack-sharing-likes' );
	}

	/**
	 * Post types currently set to show buttons.
	 *
	 * Falls back to the same defaults the features themselves apply when the
	 * option has never been saved. Reading it raw would render every checkbox
	 * unchecked on a site where the buttons are in fact live, and the next save
	 * would then write that back and turn them off.
	 *
	 * @return string[]
	 */
	public static function selected_post_types(): array {
		if ( ! self::is_saved() ) {
			return self::default_post_types();
		}

		return self::normalize_show( get_option( 'sharing-options' )['global']['show'] );
	}

	/**
	 * Whether a placement is stored, rather than left to each feature's default.
	 */
	public static function is_saved(): bool {
		$sharing = get_option( 'sharing-options', array() );

		return is_array( $sharing ) && isset( $sharing['global']['show'] );
	}

	/**
	 * Store where the buttons appear, replacing whatever was stored.
	 *
	 * An empty list means "nowhere". Anything that is not a public post type or
	 * `index` is dropped, so a crafted payload cannot widen where buttons render.
	 *
	 * @param array $post_types Post type slugs, plus `index` for the archive pages.
	 */
	public static function update( array $post_types ): void {
		$options = get_option( 'sharing-options' );
		if ( ! is_array( $options ) ) {
			$options = array();
		}

		// Sites carry a malformed `global` (see #6121), and writing into it in place
		// would fatal where the services save, which rebuilds it wholesale, does not.
		if ( ! isset( $options['global'] ) || ! is_array( $options['global'] ) ) {
			$options['global'] = array();
		}

		$allowed   = array_values( get_post_types( array( 'public' => true ) ) );
		$allowed[] = 'index';

		$options['global']['show'] = array_values( array_intersect( array_filter( $post_types, 'is_scalar' ), $allowed ) );

		update_option( 'sharing-options', $options );
	}

	/**
	 * A stored `show` value as a list of post types.
	 *
	 * Older sites stored a single keyword rather than a list, and both
	 * `Sharing_Service::get_global_options()` and `Jetpack_Likes_Settings::get_options()`
	 * still map it, so it is live data rather than a historical curiosity.
	 *
	 * @param mixed $shown Stored `sharing-options['global']['show']` value.
	 * @return string[]
	 */
	public static function normalize_show( $shown ): array {
		if ( is_scalar( $shown ) ) {
			$shown = self::LEGACY_SHOW[ $shown ] ?? array();
		}

		return array_values( array_filter( (array) $shown, 'is_string' ) );
	}

	/**
	 * Where buttons appear on a site that has never saved this section.
	 *
	 * The two features apply different defaults:
	 * - sharing: posts and pages;
	 * - Likes: those, plus public post types that support comments.
	 *
	 * Reporting the narrower set would understate where Like buttons are, so
	 * defer to Likes whenever it is the feature running.
	 *
	 * @return string[]
	 */
	private static function default_post_types(): array {
		$defaults = array( 'post', 'page' );

		if ( ! Environment::likes_settings_in_use() ) {
			return $defaults;
		}

		if ( ! class_exists( 'Jetpack_Likes_Settings' ) ) {
			return $defaults;
		}

		$options = ( new \Jetpack_Likes_Settings() )->get_options();

		return isset( $options['show'] ) ? self::normalize_show( $options['show'] ) : $defaults;
	}

	/**
	 * Human-readable label for a post type choice.
	 *
	 * @param string $choice Post type slug, or 'index' for the archive pages.
	 */
	public static function label_for( string $choice ): string {
		if ( 'index' === $choice ) {
			return __( 'Front Page, Archive Pages, and Search Results', 'jetpack-sharing-likes' );
		}

		$post_type = get_post_type_object( $choice );

		return $post_type instanceof \WP_Post_Type ? $post_type->labels->name : $choice;
	}
}
