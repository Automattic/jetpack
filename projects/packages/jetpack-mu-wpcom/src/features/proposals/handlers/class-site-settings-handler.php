<?php
/**
 * Proposed changes to the site title, tagline, homepage, posts page, logo and icon.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

use WP_Error;

/**
 * One item holds every proposed setting. Changes are stored in request terms, so each key maps to its options in one place.
 *
 * Options have no modified time, so conflicts compare live values with the recorded "from".
 */
class Site_Settings_Handler implements Proposal_Ref_Handler {

	const TYPE = 'site_settings';

	/** Request key => label. */
	const KEYS = array(
		'title'      => 'Site title',
		'tagline'    => 'Tagline',
		'homepage'   => 'Homepage',
		'posts_page' => 'Posts page',
		'logo'       => 'Logo',
		'icon'       => 'Site icon',
	);

	/** Text keys => option. */
	const TEXT_OPTIONS = array(
		'title'   => 'blogname',
		'tagline' => 'blogdescription',
	);

	/** Keys that take a page ID, or 0. */
	const PAGE_KEYS = array( 'homepage', 'posts_page' );

	/** Keys that take an image attachment ID, or 0. */
	const IMAGE_KEYS = array( 'logo', 'icon' );

	/**
	 * Option => value while previewing.
	 *
	 * @var array<string, mixed>
	 */
	private $overlay = array();

	/**
	 * The proposed logo while previewing, when the item changes it.
	 *
	 * @var int|null
	 */
	private $logo = null;

	/**
	 * {@inheritDoc}
	 *
	 * The request takes any of: title, tagline, homepage, posts_page, logo, icon.
	 * homepage and posts_page also take a ref to a new page.
	 *
	 * @param array $request The agent's request for this item.
	 */
	public function build( array $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'proposal_forbidden', 'You cannot change this site\'s settings.' );
		}
		$unknown = array_diff( array_keys( $request ), array_keys( self::KEYS ) );
		if ( $unknown ) {
			return new WP_Error( 'proposal_invalid_item', sprintf( 'Settings changes cannot include %s. Known settings: %s.', implode( ', ', $unknown ), implode( ', ', array_keys( self::KEYS ) ) ) );
		}

		$change = array();
		foreach ( $request as $key => $value ) {
			if ( is_array( $value ) && isset( $value['ref'] ) ) {
				if ( ! in_array( $key, self::PAGE_KEYS, true ) ) {
					return new WP_Error( 'proposal_invalid_ref', sprintf( 'The %s cannot refer to new content.', strtolower( self::KEYS[ $key ] ) ) );
				}
				if ( 'page' !== ( $value['type'] ?? null ) ) {
					return new WP_Error( 'proposal_invalid_ref', sprintf( 'The %s must refer to a new page, and "%s" is not one.', strtolower( self::KEYS[ $key ] ), $value['ref'] ) );
				}
				// resolve_refs() fills in the page once its draft exists.
				$change[ $key ] = array(
					'from' => self::live_value( $key ),
					'to'   => 0,
					'ref'  => (string) $value['ref'],
				);
				continue;
			}
			if ( isset( self::TEXT_OPTIONS[ $key ] ) ) {
				if ( ! is_string( $value ) ) {
					return new WP_Error( 'proposal_invalid_setting', sprintf( 'The %s must be text.', strtolower( self::KEYS[ $key ] ) ) );
				}
				$to = (string) sanitize_option( self::TEXT_OPTIONS[ $key ], $value );
			} else {
				if ( ! ( is_int( $value ) && $value >= 0 ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
					return new WP_Error( 'proposal_invalid_setting', sprintf( 'The %s must be an ID, or 0.', strtolower( self::KEYS[ $key ] ) ) );
				}
				$to      = (int) $value;
				$invalid = self::invalid_reference( $key, $to );
				if ( $invalid ) {
					return new WP_Error( 'proposal_invalid_setting', $invalid );
				}
			}
			$from = self::live_value( $key );
			if ( $from !== $to ) {
				$change[ $key ] = array(
					'from' => $from,
					'to'   => $to,
				);
			}
		}

		$shared = self::shared_page( $change );
		if ( $shared ) {
			return new WP_Error( 'proposal_invalid_setting', $shared );
		}

		if ( ! $change ) {
			return new WP_Error( 'proposal_no_changes', 'The requested settings match the live site. Nothing to propose.' );
		}

		return array(
			'target' => array( 'settings' => array_keys( $change ) ),
			'base'   => array(),
			'change' => $change,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function is_valid( array $item ): bool {
		$change = $item['change'];
		if ( array() !== $item['base'] || ! $change || ! is_array( $item['target']['settings'] ?? null ) || ! array_is_list( $item['target']['settings'] ) || array_keys( $change ) !== $item['target']['settings'] ) {
			return false;
		}
		foreach ( $change as $key => $key_change ) {
			if ( ! isset( self::KEYS[ $key ] ) || ! is_array( $key_change ) ) {
				return false;
			}
			if ( array_key_exists( 'ref', $key_change ) ) {
				if ( ! in_array( $key, self::PAGE_KEYS, true ) || ! Proposal_Refs::is_slug( $key_change['ref'] ) || ! is_int( $key_change['to'] ?? null ) || $key_change['to'] <= 0 ) {
					return false;
				}
				unset( $key_change['ref'] );
			}
			if ( array( 'from', 'to' ) !== array_keys( $key_change ) ) {
				return false;
			}
			$is_text = isset( self::TEXT_OPTIONS[ $key ] );
			foreach ( $key_change as $value ) {
				if ( $is_text ? ! is_string( $value ) : ! ( is_int( $value ) && $value >= 0 ) ) {
					return false;
				}
			}
		}
		return array( 'settings' ) === array_keys( $item['target'] );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function targets( array $item ): array {
		return array_map( static fn( $key ) => 'setting:' . $key, array_keys( $item['change'] ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function can_review( array $item ): bool { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		return current_user_can( 'manage_options' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function conflicts( array $item ): array {
		$conflicts = array();
		foreach ( $item['change'] as $key => $key_change ) {
			$label = self::KEYS[ $key ];
			if ( self::live_value( $key ) !== $key_change['from'] ) {
				$conflicts[] = array(
					'setting' => $key,
					'reason'  => sprintf( 'The %s changed.', strtolower( $label ) ),
				);
			} elseif ( ! isset( self::TEXT_OPTIONS[ $key ] ) && self::invalid_reference( $key, $key_change['to'], $key_change['ref'] ?? null ) ) {
				$conflicts[] = array(
					'setting' => $key,
					'reason'  => self::invalid_reference( $key, $key_change['to'], $key_change['ref'] ?? null ),
				);
			}
		}
		// The key this item doesn't change may have moved onto the proposed page since.
		$shared = self::shared_page( $item['change'] );
		if ( $shared ) {
			$conflicts[] = array(
				'setting' => isset( $item['change']['homepage'] ) ? 'homepage' : 'posts_page',
				'reason'  => $shared,
			);
		}
		return $conflicts;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array              $item Built item.
	 * @param array<string, int> $ids  Ref => ID.
	 */
	public function resolve_refs( array $item, array $ids ): array {
		foreach ( $item['change'] as $key => $key_change ) {
			if ( isset( $key_change['ref'] ) ) {
				$item['change'][ $key ]['to'] = (int) ( $ids[ $key_change['ref'] ] ?? 0 );
			}
		}
		return $item;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $items Stored items.
	 */
	public function start_preview( array $items ): void {
		foreach ( $items as $item ) {
			foreach ( $item['change'] as $key => $key_change ) {
				$this->overlay = array_merge( $this->overlay, self::options( $key, $key_change['to'] ) );
				if ( 'logo' === $key ) {
					$this->logo = $key_change['to'];
				}
			}
		}

		foreach ( array_keys( $this->overlay ) as $option ) {
			add_filter( "pre_option_{$option}", array( $this, 'filter_option' ), PHP_INT_MAX, 2 );
			// The overlay is what get_option() returns, so anything that saves it would publish the proposal.
			add_filter( "pre_update_option_{$option}", array( $this, 'block_option_write' ), PHP_INT_MAX, 2 );
		}
		if ( null !== $this->logo ) {
			// Core reads custom_logo through site_logo; this also covers a removed logo, which site_logo alone cannot express.
			add_filter( 'theme_mod_custom_logo', array( $this, 'filter_custom_logo' ), PHP_INT_MAX );
			add_filter( 'pre_set_theme_mod_custom_logo', array( $this, 'block_option_write' ), PHP_INT_MAX, 2 );
		}
	}

	/**
	 * Return the proposed value of an overlaid option.
	 *
	 * @param mixed  $pre    Short-circuit value.
	 * @param string $option Option name.
	 * @return mixed
	 */
	public function filter_option( $pre, $option ) {
		return array_key_exists( $option, $this->overlay ) ? $this->overlay[ $option ] : $pre;
	}

	/**
	 * Return the proposed logo, or false for none.
	 *
	 * @param mixed $value Theme mod value.
	 * @return mixed
	 */
	public function filter_custom_logo( $value ) {
		if ( null === $this->logo ) {
			return $value;
		}
		return $this->logo ? $this->logo : false;
	}

	/**
	 * Keep the stored value: returning the old value makes core skip the write.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Old value.
	 * @return mixed
	 */
	public function block_option_write( $value, $old_value ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Filter signature.
		return $old_value;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Settings show across the site; the home page shows most of them.
	 *
	 * @param array $item Stored item.
	 */
	public function preview_target( array $item ): ?string { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		return home_url( '/' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $item Stored item.
	 */
	public function apply( array $item ): array {
		$result = array( 'changed' => array() );
		$failed = array();

		foreach ( $item['change'] as $key => $key_change ) {
			$to = $key_change['to'];
			if ( 'logo' === $key ) {
				if ( $to ) {
					// Core copies custom_logo to site_logo (_sync_custom_logo_to_site_logo).
					set_theme_mod( 'custom_logo', $to );
				} else {
					// A logo set before WordPress 5.8 has no site_logo, so deleting that alone keeps the theme mod.
					delete_option( 'site_logo' );
					remove_theme_mod( 'custom_logo' );
				}
			} else {
				foreach ( self::options( $key, $to ) as $option => $value ) {
					update_option( $option, $value );
				}
			}

			if ( self::live_value( $key ) === $to ) {
				$result['changed'][] = $key;
			} else {
				$failed[] = $key;
			}
		}

		if ( $failed ) {
			$result['error'] = sprintf( 'Could not save %s.', implode( ', ', $failed ) );
		}
		return $result;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array  $item   Stored item.
	 * @param string $status Proposal status.
	 */
	public function describe( array $item, string $status ): array { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
		$entries = array();
		foreach ( $item['change'] as $key => $key_change ) {
			$entry = array(
				'label' => self::KEYS[ $key ],
				'kind'  => in_array( $key, self::IMAGE_KEYS, true ) ? 'image' : 'text',
			);
			foreach ( array( 'from', 'to' ) as $side ) {
				$value = $key_change[ $side ];
				// Core stores the title and tagline HTML-escaped.
				$entry[ $side ] = isset( self::TEXT_OPTIONS[ $key ] ) ? wp_specialchars_decode( $value, ENT_QUOTES ) : self::describe_id( $key, $value, 'to' === $side && isset( $key_change['ref'] ) );
			}
			$entries[] = $entry;
		}
		$entries[] = array(
			'label' => 'Note',
			'kind'  => 'text',
			'to'    => 'Settings apply across the whole site, and the preview shows them on any page.',
		);
		return $entries;
	}

	/**
	 * The live value of a key, in request terms.
	 *
	 * @param string $key Request key.
	 * @return string|int
	 */
	public static function live_value( string $key ) {
		switch ( $key ) {
			case 'title':
			case 'tagline':
				return (string) get_option( self::TEXT_OPTIONS[ $key ] );
			case 'homepage':
				return 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			case 'posts_page':
				return (int) get_option( 'page_for_posts' );
			case 'logo':
				// Core returns site_logo here when set. Older Jetpack stored it as { id, url }.
				$logo = get_theme_mod( 'custom_logo' );
				return (int) ( is_array( $logo ) ? ( $logo['id'] ?? 0 ) : $logo );
			default:
				return (int) get_option( 'site_icon' );
		}
	}

	/**
	 * The options a key writes, for a proposed value.
	 *
	 * @param string     $key Request key.
	 * @param string|int $to  Proposed value.
	 * @return array<string, mixed>
	 */
	private static function options( string $key, $to ): array {
		switch ( $key ) {
			case 'title':
			case 'tagline':
				return array( self::TEXT_OPTIONS[ $key ] => $to );
			case 'homepage':
				return $to ? array(
					'show_on_front' => 'page',
					'page_on_front' => $to,
				) : array( 'show_on_front' => 'posts' );
			case 'posts_page':
				return array( 'page_for_posts' => $to );
			case 'logo':
				return array( 'site_logo' => $to );
			default:
				return array( 'site_icon' => $to );
		}
	}

	/**
	 * Why the homepage and the posts page would be the same page, or null when they wouldn't.
	 *
	 * @param array $change Change by key; a key it doesn't change counts at its live value.
	 */
	private static function shared_page( array $change ): ?string {
		if ( ! isset( $change['homepage'] ) && ! isset( $change['posts_page'] ) ) {
			return null;
		}
		// A ref not yet resolved stands for its new page.
		$page     = static function ( string $key ) use ( $change ) {
			if ( ! isset( $change[ $key ] ) ) {
				return self::live_value( $key );
			}
			return $change[ $key ]['to'] ? $change[ $key ]['to'] : ( isset( $change[ $key ]['ref'] ) ? 'ref:' . $change[ $key ]['ref'] : 0 );
		};
		$homepage = $page( 'homepage' );
		if ( ! $homepage || $homepage !== $page( 'posts_page' ) ) {
			return null;
		}
		return is_int( $homepage )
			? sprintf( 'Page %d cannot be both the homepage and the posts page.', $homepage )
			: sprintf( 'The new page "%s" cannot be both the homepage and the posts page.', substr( $homepage, 4 ) );
	}

	/**
	 * Why an ID can't be used for a key, or null when it can. 0 always can.
	 *
	 * @param string      $key Request key.
	 * @param int         $id  Proposed ID.
	 * @param string|null $ref The ref the ID came from: a new page, a draft until the proposal publishes it first.
	 */
	private static function invalid_reference( string $key, int $id, ?string $ref = null ): ?string {
		if ( null !== $ref ) {
			$page = get_post( $id );
			return $page && 'page' === $page->post_type && in_array( $page->post_status, array( 'draft', 'publish' ), true )
				? null
				: sprintf( 'The new page "%s" for the %s was deleted.', $ref, strtolower( self::KEYS[ $key ] ) );
		}
		if ( ! $id ) {
			return null;
		}
		if ( in_array( $key, self::PAGE_KEYS, true ) ) {
			$page = get_post( $id );
			return $page && 'page' === $page->post_type && 'publish' === $page->post_status
				? null
				: sprintf( 'The %s must be a published page, and %d is not.', strtolower( self::KEYS[ $key ] ), $id );
		}
		return wp_attachment_is_image( $id )
			? null
			: sprintf( 'The %s must be an image, and attachment %d is not.', strtolower( self::KEYS[ $key ] ), $id );
	}

	/**
	 * A page or image ID, readable in chat.
	 *
	 * @param string $key    Request key.
	 * @param int    $id     ID, or 0.
	 * @param bool   $is_new Whether the proposal creates the page.
	 * @return string|array
	 */
	private static function describe_id( string $key, int $id, bool $is_new = false ) {
		if ( in_array( $key, self::IMAGE_KEYS, true ) ) {
			return $id
				? array(
					'id'    => $id,
					'title' => get_post_field( 'post_title', $id, 'raw' ),
					'url'   => (string) wp_get_attachment_url( $id ),
				)
				: array( 'id' => 0 );
		}
		if ( ! $id ) {
			return 'homepage' === $key ? 'Latest posts' : 'None';
		}
		return sprintf( $is_new ? 'New page "%s" (page %d)' : '%s (page %d)', get_post_field( 'post_title', $id, 'raw' ), $id );
	}
}
