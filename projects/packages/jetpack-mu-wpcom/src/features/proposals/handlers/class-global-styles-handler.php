<?php
/**
 * Proposed changes to the active theme's global styles: theme.json settings and styles, or a style variation.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

use WP_Error;
use WP_Theme_JSON;
use WP_Theme_JSON_Data;
use WP_Theme_JSON_Resolver;

/**
 * One item per proposal holds the whole proposed user theme.json, as the site editor saves it.
 *
 * The base keeps the live user data, so conflicts and descriptions compare against what the proposer saw.
 */
class Global_Styles_Handler implements Proposal_Handler {

	const TYPE = 'global_styles';

	/** Request keys. */
	const KEYS = array( 'variation', 'reset', 'settings', 'styles' );

	/** Most changed values a description lists. */
	const MAX_DESCRIBED = 40;

	/** Preset origins, which descriptions and request checks look through. */
	const ORIGINS = array( 'default', 'blocks', 'theme', 'custom' );

	/**
	 * The proposed user data while previewing.
	 *
	 * @var array|null
	 */
	private $data = null;

	/**
	 * {@inheritDoc}
	 *
	 * The request takes a variation title or reset: true, and partial theme.json settings and styles to merge on top, where null removes a key.
	 *
	 * @param array $request The agent's request for this item.
	 */
	public function build( array $request ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'proposal_forbidden', 'You cannot change this site\'s styles.' );
		}
		if ( ! wp_theme_has_theme_json() ) {
			return new WP_Error( 'proposal_invalid_item', 'This site\'s theme does not support global styles.' );
		}
		$unknown = array_diff( array_keys( $request ), self::KEYS );
		if ( $unknown ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'Style changes cannot include %s. Known keys: %s.', implode( ', ', $unknown ), implode( ', ', self::KEYS ) ) );
		}
		if ( isset( $request['reset'] ) && true !== $request['reset'] ) {
			return new WP_Error( 'proposal_invalid_styles', 'reset must be true, or left out.' );
		}
		if ( isset( $request['variation'] ) && isset( $request['reset'] ) ) {
			return new WP_Error( 'proposal_invalid_styles', 'Use a variation or reset, not both: a variation already replaces the current styles.' );
		}
		$patch = array_intersect_key( $request, array_flip( array( 'settings', 'styles' ) ) );
		foreach ( $patch as $key => $value ) {
			if ( ! is_array( $value ) || ( $value && array_is_list( $value ) ) ) {
				return new WP_Error( 'proposal_invalid_styles', sprintf( '%s must be an object in theme.json form.', $key ) );
			}
		}

		$css = array();
		self::collect_css( $patch, $css );
		if ( $css && ! current_user_can( 'edit_css' ) ) {
			return new WP_Error( 'proposal_forbidden', 'You cannot change this site\'s custom CSS.' );
		}
		foreach ( $css as $value ) {
			if ( ! is_string( $value ) || false !== strpos( $value, '<' ) ) {
				return new WP_Error( 'proposal_invalid_styles', 'Custom CSS must be text and cannot contain "<".' );
			}
		}

		$live      = self::live();
		$data      = $live['data'];
		$variation = null;
		if ( isset( $request['reset'] ) ) {
			$data = self::empty_data();
		} elseif ( isset( $request['variation'] ) ) {
			$variation = self::find_variation( $request['variation'] );
			if ( is_wp_error( $variation ) ) {
				return $variation;
			}
			$data = array_merge( self::empty_data(), array_intersect_key( $variation, array_flip( array( 'settings', 'styles' ) ) ) );
		}

		$normalized = array();
		if ( $patch ) {
			// The constructor keys bare preset lists by origin, which remove_insecure_properties() requires.
			$normalized = array_intersect_key( ( new WP_Theme_JSON( array( 'version' => WP_Theme_JSON::LATEST_SCHEMA ) + $patch, 'custom' ) )->get_raw_data(), $patch );
			$data       = self::merge( $data, $normalized );
		}
		$data = self::sanitize( $data );

		$dropped = self::dropped( $patch, $normalized, $data );
		if ( $dropped ) {
			return new WP_Error(
				'proposal_invalid_styles',
				sprintf( 'These values would not be saved: %s. Saved styles keep theme.json styles with safe CSS values and presets such as palettes and font sizes, but not most other settings.', implode( ', ', array_slice( $dropped, 0, 5 ) ) )
			);
		}
		if ( self::same( $data, $live['data'] ) ) {
			return new WP_Error( 'proposal_no_changes', 'The requested styles match the live site. Nothing to propose.' );
		}

		$change = array( 'data' => $data );
		if ( $variation ) {
			$change['variation'] = (string) $variation['title'];
		} elseif ( isset( $request['reset'] ) ) {
			$change['reset'] = true;
		}
		return array(
			'target' => array( 'stylesheet' => get_stylesheet() ),
			'base'   => $live,
			'change' => $change,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function is_valid( array $item ): bool {
		$target = $item['target'];
		$base   = $item['base'];
		$change = $item['change'];
		if ( array( 'stylesheet' ) !== array_keys( $target ) || ! is_string( $target['stylesheet'] ) || '' === $target['stylesheet'] ) {
			return false;
		}
		if ( array( 'post_id', 'data' ) !== array_keys( $base ) || ! is_int( $base['post_id'] ) || $base['post_id'] < 0 || ! self::is_user_data( $base['data'] ) ) {
			return false;
		}
		if ( ! isset( $change['data'] ) || ! self::is_user_data( $change['data'] ) || array_diff( array_keys( $change ), array( 'data', 'variation', 'reset' ) ) ) {
			return false;
		}
		if ( isset( $change['variation'] ) && ( ! is_string( $change['variation'] ) || isset( $change['reset'] ) ) ) {
			return false;
		}
		return ! isset( $change['reset'] ) || true === $change['reset'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function targets( array $item ): array {
		return array( 'global_styles:' . $item['target']['stylesheet'] );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function can_review( array $item ): bool {
		$css = array();
		self::collect_css( $item['change']['data'], $css );
		return current_user_can( 'edit_theme_options' ) && ( ! $css || current_user_can( 'edit_css' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function conflicts( array $item ): array {
		if ( get_stylesheet() !== $item['target']['stylesheet'] ) {
			return array( array( 'reason' => 'The site switched themes.' ) );
		}
		if ( ! wp_theme_has_theme_json() ) {
			return array( array( 'reason' => 'The theme no longer supports global styles.' ) );
		}
		$live = self::live();
		if ( $live['post_id'] !== $item['base']['post_id'] || ! self::same( $live['data'], $item['base']['data'] ) ) {
			return array( array( 'reason' => 'The site\'s styles changed.' ) );
		}
		return array();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $items Stored items.
	 */
	public function start_preview( array $items ): void {
		$this->data = self::sanitize( $items[0]['change']['data'] );
		// Before wpcom's plan limit (priority 10), so the preview hides what visitors wouldn't see.
		add_filter( 'wp_theme_json_data_user', array( $this, 'filter_user_data' ), 9 );
		// The overlay is what the site editor would load, so anything that saves the styles would publish the proposal.
		add_filter( 'wp_insert_post_empty_content', array( $this, 'block_styles_write' ), PHP_INT_MAX, 2 );
		// Data resolved before the overlay would otherwise be reused; the theme_json cache group is not persistent.
		wp_clean_theme_json_cache();
	}

	/**
	 * Replace the user data with the proposal's, rather than merging onto it, so a reset or variation shows.
	 *
	 * @param WP_Theme_JSON_Data $theme_json User data.
	 * @return WP_Theme_JSON_Data
	 */
	public function filter_user_data( $theme_json ) {
		return null === $this->data ? $theme_json : new WP_Theme_JSON_Data( $this->data, 'custom' );
	}

	/**
	 * Refuse writes to global styles posts during the preview.
	 *
	 * @param bool  $maybe_empty Whether core treats the post as empty.
	 * @param array $postarr     Post data.
	 */
	public function block_styles_write( $maybe_empty, $postarr ) {
		return 'wp_global_styles' === ( $postarr['post_type'] ?? '' ) ? true : $maybe_empty;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Styles show across the site; the home page shows most of them.
	 *
	 * @param array $item Stored item.
	 */
	public function preview_target( array $item ): ?string { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		return home_url( '/' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Saved as the site editor saves it, so it gets a revision in the style history.
	 *
	 * @param array $item Stored item.
	 */
	public function apply( array $item ): array {
		$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
		if ( empty( $post['ID'] ) ) {
			return array(
				'changed' => array(),
				'error'   => 'Could not create the site\'s styles.',
			);
		}
		$saved = wp_update_post(
			array(
				'ID'           => (int) $post['ID'],
				'post_content' => wp_slash( wp_json_encode( self::sanitize( $item['change']['data'] ), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) ),
			),
			true
		);
		wp_clean_theme_json_cache();

		if ( is_wp_error( $saved ) || ! self::same( self::live()['data'], self::sanitize( $item['change']['data'] ) ) ) {
			return array(
				'changed' => array(),
				'error'   => 'Could not save the styles.',
			);
		}
		return array( 'changed' => array( 'global_styles' ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array  $item   Stored item.
	 * @param string $status Proposal status.
	 */
	public function describe( array $item, string $status ): array { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		$entries = array();
		if ( isset( $item['change']['variation'] ) ) {
			$entries[] = array(
				'label' => 'Style variation',
				'kind'  => 'text',
				'to'    => sprintf( 'Switch to "%s"', $item['change']['variation'] ),
			);
		} elseif ( isset( $item['change']['reset'] ) ) {
			$entries[] = array(
				'label' => 'Styles',
				'kind'  => 'text',
				'to'    => 'Reset to the theme\'s defaults',
			);
		}

		$from    = self::flatten( $item['base']['data'], 'label' );
		$to      = self::flatten( $item['change']['data'], 'label' );
		$changed = array();
		foreach ( array_unique( array_merge( array_keys( $from ), array_keys( $to ) ) ) as $key ) {
			$before = $from[ $key ]['value'] ?? null;
			$after  = $to[ $key ]['value'] ?? null;
			if ( $before !== $after ) {
				$changed[] = array(
					'label' => ( $to[ $key ] ?? $from[ $key ] )['label'],
					'kind'  => 'text',
					'from'  => self::describe_value( $before ),
					'to'    => self::describe_value( $after ),
				);
			}
		}
		$entries = array_merge( $entries, array_slice( $changed, 0, self::MAX_DESCRIBED ) );
		if ( count( $changed ) > self::MAX_DESCRIBED ) {
			$entries[] = array(
				'label' => 'More',
				'kind'  => 'text',
				'to'    => sprintf( 'And %d more style values.', count( $changed ) - self::MAX_DESCRIBED ),
			);
		}
		$entries[] = array(
			'label' => 'Note',
			'kind'  => 'text',
			'to'    => 'Styles apply across the whole site, and the preview shows them on any page.',
		);
		if ( function_exists( 'wpcom_should_limit_global_styles' ) && wpcom_should_limit_global_styles() ) {
			$entries[] = array(
				'label' => 'Plan',
				'kind'  => 'text',
				'to'    => 'This site\'s plan does not include custom styles, so visitors will not see them until the site upgrades. The preview shows what visitors would see.',
			);
		}
		return $entries;
	}

	/**
	 * The live user styles post ID, or 0, and its data.
	 *
	 * @return array{post_id: int, data: array}
	 */
	private static function live(): array {
		$post = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme() );
		$id   = (int) ( $post['ID'] ?? 0 );
		$data = $id ? json_decode( $post['post_content'], true ) : null;
		return array(
			'post_id' => $id,
			'data'    => self::is_user_data( $data ) ? $data : self::empty_data(),
		);
	}

	/**
	 * User data with no changes from the theme.
	 */
	private static function empty_data(): array {
		return array(
			'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
			'isGlobalStylesUserThemeJSON' => true,
		);
	}

	/**
	 * Whether a value is user theme.json data.
	 *
	 * @param mixed $data Value.
	 */
	private static function is_user_data( $data ): bool {
		return is_array( $data ) && true === ( $data['isGlobalStylesUserThemeJSON'] ?? null ) && is_int( $data['version'] ?? null );
	}

	/**
	 * The theme's style variation with this title, case-insensitively.
	 *
	 * @param mixed $title Requested title.
	 * @return array|WP_Error
	 */
	private static function find_variation( $title ) {
		$variations = WP_Theme_JSON_Resolver::get_style_variations();
		foreach ( $variations as $variation ) {
			if ( is_string( $title ) && 0 === strcasecmp( (string) $variation['title'], trim( $title ) ) ) {
				return $variation;
			}
		}
		$titles = array_map( static fn( $variation ) => (string) $variation['title'], $variations );
		return new WP_Error(
			'proposal_invalid_styles',
			$titles
				? sprintf( 'The theme has no style variation called that. Its variations: %s.', implode( ', ', $titles ) )
				: 'The theme has no style variations.'
		);
	}

	/**
	 * Merge objects key by key. Lists, such as a palette, replace the list they land on.
	 *
	 * @param array $base  Data.
	 * @param array $patch Changes.
	 */
	private static function merge( array $base, array $patch ): array {
		foreach ( $patch as $key => $value ) {
			$base[ $key ] = is_array( $value ) && $value && ! array_is_list( $value ) && is_array( $base[ $key ] ?? null ) && ! array_is_list( $base[ $key ] )
				? self::merge( $base[ $key ], $value )
				: $value;
		}
		return $base;
	}

	/**
	 * Whether two user data arrays hold the same values, in any key order.
	 *
	 * @param array $a Data.
	 * @param array $b Data.
	 */
	private static function same( array $a, array $b ): bool {
		$a = self::flatten( $a, 'strict' );
		$b = self::flatten( $b, 'strict' );
		ksort( $a );
		ksort( $b );
		return $a === $b;
	}

	/**
	 * Collect every custom CSS value.
	 *
	 * @param array $data Theme.json data.
	 * @param array $css  Values found.
	 */
	private static function collect_css( array $data, array &$css ): void {
		foreach ( $data as $key => $value ) {
			if ( 'css' === $key ) {
				$css[] = $value;
			} elseif ( is_array( $value ) ) {
				self::collect_css( $value, $css );
			}
		}
	}

	/**
	 * Requested values that normalizing or sanitizing dropped, as paths.
	 *
	 * Bare preset lists gain an origin when normalized, so that step compares without origins and the next one with them.
	 *
	 * @param array $patch      Requested settings and styles.
	 * @param array $normalized The patch, normalized.
	 * @param array $data       Sanitized data.
	 * @return string[]
	 */
	private static function dropped( array $patch, array $normalized, array $data ): array {
		return array_merge(
			self::missing( self::flatten( $patch, 'loose' ), self::flatten( $normalized, 'loose' ) ),
			self::missing( self::flatten( $normalized, 'strict' ), self::flatten( $data, 'strict' ) )
		);
	}

	/**
	 * Paths of requested values the result doesn't hold. Null removes a key, so it is never missing.
	 *
	 * @param array $requested Flattened request.
	 * @param array $result    Flattened result.
	 * @return string[]
	 */
	private static function missing( array $requested, array $result ): array {
		$missing = array();
		foreach ( array_filter( $requested, static fn( $value ) => null !== $value ) as $key => $value ) {
			if ( ! array_key_exists( $key, $result ) || self::css_value( $result[ $key ] ) != self::css_value( $value ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Sanitizing may turn 1 into "1".
				$missing[] = $key;
			}
		}
		return $missing;
	}

	/**
	 * A preset reference as sanitizing writes it: "var:preset|color|base" as "var(--wp--preset--color--base)".
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function css_value( $value ) {
		return is_string( $value ) && 0 === strpos( $value, 'var:' ) ? 'var(--wp--' . str_replace( '|', '--', substr( $value, 4 ) ) . ')' : $value;
	}

	/**
	 * User data as core saves it for the current user, without custom CSS that holds markup.
	 *
	 * @param array $data User data.
	 */
	private static function sanitize( array $data ): array {
		return array_merge( self::empty_data(), WP_Theme_JSON::remove_insecure_properties( self::strip_markup_css( $data ), 'custom' ) );
	}

	/**
	 * Remove custom CSS that isn't text or holds "<". Core keeps any CSS for users who can edit CSS.
	 *
	 * @param array $data Theme.json data.
	 */
	private static function strip_markup_css( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( 'css' === $key && ( ! is_string( $value ) || false !== strpos( $value, '<' ) ) ) {
				unset( $data[ $key ] );
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::strip_markup_css( $value );
			}
		}
		return $data;
	}

	/**
	 * Leaf values by path, with preset lists keyed by slug. Engine flags (version, isGlobalStylesUserThemeJSON) are not values.
	 *
	 * @param array  $data  Theme.json data.
	 * @param string $mode  'loose' leaves preset origins out of the path, 'strict' keeps them, 'label' also returns { label, value }.
	 * @param array  $path  Path so far.
	 * @param array  $label Label so far.
	 * @return array<string, mixed>
	 */
	private static function flatten( array $data, string $mode, array $path = array(), array $label = array() ): array {
		$flat = array();
		foreach ( $data as $key => $value ) {
			if ( ! $path && in_array( $key, array( 'version', 'isGlobalStylesUserThemeJSON' ), true ) ) {
				continue;
			}
			$key        = (string) $key;
			$child_path = array_merge( $path, array( $key ) );
			$segment    = self::label_segment( $key, $path );
			if ( is_array( $value ) && $value && array_is_list( $value ) && self::is_preset_list( $value ) ) {
				$origin = in_array( $key, self::ORIGINS, true );
				foreach ( $value as $preset ) {
					$preset_path  = $origin && 'loose' === $mode ? $path : $child_path;
					$preset_path  = array_merge( $preset_path, array( '[' . $preset['slug'] . ']' ) );
					$preset_label = array_merge( $label, array_filter( array( $origin ? null : $segment, (string) ( $preset['name'] ?? $preset['slug'] ) ) ) );
					foreach ( $preset as $field => $field_value ) {
						if ( 'slug' === $field || 'name' === $field ) {
							continue;
						}
						$flat += self::leaf( array_merge( $preset_path, array( (string) $field ) ), array_merge( $preset_label, array( self::words( (string) $field ) ) ), $field_value, 'label' === $mode );
					}
				}
			} elseif ( is_array( $value ) && $value && ! array_is_list( $value ) ) {
				$flat += self::flatten( $value, $mode, $child_path, array_merge( $label, array_filter( array( $segment ) ) ) );
			} else {
				$flat += self::leaf( $child_path, array_merge( $label, array_filter( array( $segment ) ) ), $value, 'label' === $mode );
			}
		}
		return $flat;
	}

	/**
	 * One flattened value.
	 *
	 * @param string[] $path       Path.
	 * @param string[] $label      Label parts.
	 * @param mixed    $value      Value.
	 * @param bool     $with_label Whether to include the label.
	 */
	private static function leaf( array $path, array $label, $value, bool $with_label ): array {
		$key = implode( '.', $path );
		return array(
			$key => $with_label
				? array(
					'label' => implode( ' › ', $label ),
					'value' => $value,
				)
				: $value,
		);
	}

	/**
	 * Whether a list holds presets, which carry a slug each.
	 *
	 * @param array $list List.
	 */
	private static function is_preset_list( array $list ): bool {
		foreach ( $list as $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['slug'] ?? null ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A path key in plain words, or '' for keys that only group others.
	 *
	 * @param string   $key  Key.
	 * @param string[] $path Path to its parent.
	 */
	private static function label_segment( string $key, array $path ): string {
		$parent = end( $path );
		if ( ( ! $path && 'styles' === $key ) || in_array( $key, array( 'blocks', 'elements' ), true ) || in_array( $key, self::ORIGINS, true ) ) {
			return '';
		}
		if ( 'blocks' === $parent ) {
			$block = \WP_Block_Type_Registry::get_instance()->get_registered( $key );
			return $block && $block->title ? $block->title : self::words( preg_replace( '#^core/#', '', $key ) );
		}
		if ( 'css' === $key ) {
			return 'Custom CSS';
		}
		return self::words( $key );
	}

	/**
	 * "fontFamily" or "font-family" as "Font family".
	 *
	 * @param string $key Key.
	 */
	private static function words( string $key ): string {
		return ucfirst( strtolower( trim( (string) preg_replace( array( '/([a-z])([A-Z])/', '/[-_\/]+/' ), array( '$1 $2', ' ' ), $key ) ) ) );
	}

	/**
	 * A value, readable in chat.
	 *
	 * @param mixed $value Value, or null when the theme's applies.
	 */
	private static function describe_value( $value ): string {
		if ( null === $value ) {
			return 'Theme default';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'On' : 'Off';
		}
		if ( is_string( $value ) && preg_match( '#^var(?::preset\||\(--wp--preset--)(color|gradient|font-size|font-family|spacing|shadow|duotone)(?:\||--)(.+?)\)?$#', $value, $preset ) ) {
			return sprintf( '%s preset "%s"', self::words( $preset[1] ), $preset[2] );
		}
		$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES );
		return mb_strlen( $text ) > 300 ? mb_substr( $text, 0, 300 ) . '…' : $text;
	}
}
