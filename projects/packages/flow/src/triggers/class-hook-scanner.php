<?php
/**
 * Finds the hooks that the code on this site fires.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow\Triggers;

use Automattic\Jetpack\Flow\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Reads the PHP of active plugins, the theme and WordPress, and ranks the hooks against a description. Uses no AI.
 */
class Hook_Scanner {

	/**
	 * Functions that fire hooks, including plugins' own wrappers such as `gf_do_action()` and `$wp->doAction()`.
	 */
	const FUNCTIONS = '/^(?:\w+_)?(?:(do_?action)|apply_?filters)(?:_ref_array)?$/i';

	/**
	 * Hooks that fire on nearly every request, or before Flow listens.
	 */
	const NOISY = '/^(all|muplugins_loaded|plugins_loaded|setup_theme|after_setup_theme|init|wp_loaded|wp|shutdown|admin_init|admin_menu|current_screen|rest_api_init|widgets_init|template_redirect|gettext|ngettext|query|parse_\w+|pre_get_posts|posts_\w+|the_\w+|(pre_|default_)?(site_)?(option|transient)_.*|wp_(head|footer|enqueue_scripts)|\w*(enqueue|print|register)_(scripts|styles|assets).*)$/';

	/**
	 * Seconds one search may spend reading code. AI apps give up on a request after about 30.
	 */
	const TIME_LIMIT = 15;

	/**
	 * Job that finishes what a search had no time for.
	 */
	const HOOK_SCAN = 'jetpack_flow_scan_hooks';

	/**
	 * Seconds the background scan may spend on one source.
	 */
	const BACKGROUND_TIME_LIMIT = 60;

	const STOP_WORDS = array( 'a', 'an', 'the', 'when', 'whenever', 'someone', 'somebody', 'is', 'are', 'on', 'in', 'of', 'to', 'my', 'for', 'and', 'or', 'with', 'via', 'plugin', 'wordpress', 'wp', 'site', 'user', 'gets', 'get', 'has', 'been', 'any', 'new', 'by', 'from', 'it', 'i', 'fills', 'out', 'that' );

	const SYNONYMS = array(
		'submit'   => array( 'submission', 'process', 'entry', 'sent', 'complete', 'insert' ),
		'entry'    => array( 'submission', 'submit' ),
		'send'     => array( 'sent', 'submit', 'submission' ),
		'buy'      => array( 'order', 'purchase', 'payment', 'checkout' ),
		'purchase' => array( 'order', 'payment', 'checkout' ),
		'book'     => array( 'booking', 'appointment', 'reservation' ),
		'delete'   => array( 'remove', 'trash' ),
		'add'      => array( 'create', 'insert', 'save' ),
		'create'   => array( 'add', 'insert', 'save' ),
		'change'   => array( 'update', 'edit', 'transition' ),
		'update'   => array( 'change', 'edit', 'save' ),
		'sign'     => array( 'register', 'subscribe' ),
		'log'      => array( 'login', 'logout' ),
		'leave'    => array( 'post', 'insert' ),
		'write'    => array( 'post', 'insert' ),
		'upload'   => array( 'attachment', 'add' ),
		'image'    => array( 'attachment' ),
		'media'    => array( 'attachment' ),
		'contact'  => array( 'customer' ),
		'publish'  => array( 'transition', 'status' ),
		'join'     => array( 'register', 'subscribe', 'enroll' ),
		'cancel'   => array( 'expire', 'terminate' ),
	);

	/**
	 * Names of hooks about something going wrong or away, which people name when they mean them.
	 */
	const UNHAPPY = '/(^|_|\/)(fail|error|delet|remov|spam|trash|cancel|refund|corrupt|incomplete|logout|expire)/';

	/**
	 * Hook the background scan.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_SCAN, array( __CLASS__, 'scan_all' ) );
	}

	/**
	 * Read every source that is not cached yet.
	 *
	 * @return void
	 */
	public static function scan_all() {
		foreach ( self::sources() as $id => $source ) {
			if ( ! is_array( get_transient( self::cache_key( $id, $source ) ) ) ) {
				// Saved even when cut short, or every search would start over on the same source.
				self::save( $id, $source, self::scan( $source, microtime( true ) + self::BACKGROUND_TIME_LIMIT )['hooks'] );
			}
		}
	}

	/**
	 * Hooks that best match a description.
	 *
	 * @param string $description What should start the flow, in English.
	 * @param int    $limit       Most hooks to return.
	 * @return array[] Hooks with `name`, `type`, `args`, `doc` and `source`, best first.
	 */
	public static function search( $description, $limit = 30 ) {
		$words   = self::words( $description );
		$sources = self::sources();

		// A named plugin narrows the search, which also saves reading everything else.
		$named = array();
		foreach ( $sources as $id => $source ) {
			if ( 'core' !== $id && self::is_named( $source, $description ) ) {
				$named[ $id ] = $source;
			}
		}
		// "Jetpack CRM" also contains "Jetpack": keep the more specific one.
		$named = array_filter(
			$named,
			static function ( $source ) use ( $named ) {
				foreach ( $named as $other ) {
					if ( $other['label'] !== $source['label'] && 0 === stripos( $other['label'], $source['label'] . ' ' ) ) {
						return false;
					}
				}
				return true;
			}
		);

		$hooks    = array();
		$deadline = microtime( true ) + self::TIME_LIMIT;
		foreach ( $named ? $named : $sources as $id => $source ) {
			$found = get_transient( self::cache_key( $id, $source ) );
			if ( ! is_array( $found ) ) {
				$scan  = self::scan( $source, $deadline );
				$found = $scan['hooks'];
				if ( $scan['complete'] ) {
					self::save( $id, $source, $found );
				} elseif ( ! Scheduler::next( self::HOOK_SCAN ) ) {
					Scheduler::once( time(), self::HOOK_SCAN );
				}
			}
			foreach ( $found as $hook ) {
				$hooks[] = $hook + array( 'source' => $source['label'] );
			}
		}
		if ( $named ) {
			// The plugin's own name says nothing about which of its hooks is meant.
			$rest  = array_values( array_diff( $words, self::words( implode( ' ', array_column( $named, 'label' ) ) ) ) );
			$words = $rest ? $rest : $words;
		}
		$best = array_slice( self::rank( $hooks, $words, (bool) $named ), 0, $limit );
		return array_merge( self::content_types( $description ), $best );
	}

	/**
	 * Publishing hooks of the content types a description names. Events, courses and such often have no hook of their own.
	 *
	 * @param string $description Description.
	 * @return array[]
	 */
	private static function content_types( $description ) {
		$words = self::words( $description );
		$hooks = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			$label = self::words( $type->labels->singular_name );
			if ( $label && ! array_diff( $label, $words ) ) {
				$hooks[] = array(
					'name'   => 'publish_' . $type->name,
					'type'   => 'action',
					'args'   => array( 'post_id', 'post', 'old_status' ),
					'doc'    => sprintf( 'Fires once when a %s is published.', $type->labels->singular_name ),
					'source' => 'WordPress',
				);
			}
		}
		return $hooks;
	}

	/**
	 * Active plugins, the theme and WordPress itself.
	 *
	 * @return array<string,array{label:string,path:string|string[],version:string}>
	 */
	private static function sources() {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$sources = array();
		$files   = array_merge( (array) get_option( 'active_plugins', array() ), is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array() );
		foreach ( array_unique( $files ) as $file ) {
			$path = WP_PLUGIN_DIR . '/' . $file;
			if ( ! is_file( $path ) || 'jetpack-flow.php' === basename( $file ) ) {
				continue;
			}
			$data             = get_plugin_data( $path, false, false );
			$sources[ $file ] = array(
				'label'   => $data['Name'] ? $data['Name'] : $file,
				'path'    => '.' === dirname( $file ) ? $path : dirname( $path ),
				'version' => $data['Version'],
			);
		}
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $slug ) {
			$theme = wp_get_theme( $slug );
			if ( $theme->exists() ) {
				$sources[ 'theme:' . $slug ] = array(
					'label'   => $theme->get( 'Name' ),
					'path'    => $theme->get_stylesheet_directory(),
					'version' => (string) $theme->get( 'Version' ),
				);
			}
		}
		$sources['core'] = array(
			'label'   => 'WordPress',
			'path'    => array( ABSPATH . WPINC, ABSPATH . 'wp-admin/includes' ),
			'version' => get_bloginfo( 'version' ),
		);

		/**
		 * Filters where Flow looks for hooks.
		 *
		 * @since $$next-version$$
		 *
		 * @param array $sources Sources with `label`, `path` and `version`.
		 */
		return apply_filters( 'jetpack_flow_hook_sources', $sources );
	}

	/**
	 * Whether the description names a plugin, such as "Ninja Forms" or "WPForms".
	 *
	 * @param array  $source      Source.
	 * @param string $description Description.
	 * @return bool
	 */
	private static function is_named( $source, $description ) {
		$squash = static fn( $text ) => preg_replace( '/[^a-z0-9]/', '', strtolower( $text ) );
		$text   = $squash( $description );
		// "Contact Form 7", but also "WPForms" out of "WPForms Lite" and "Ninja Forms" out of "Ninja Forms - The Contact Form Builder".
		$label = preg_split( '/\s[-–—|:]\s|\s(?:lite|free|pro)\b/iu', $source['label'] )[0];
		foreach ( array( $label, basename( (string) current( (array) $source['path'] ), '.php' ) ) as $name ) {
			$name = $squash( $name );
			if ( strlen( $name ) > 4 && false !== strpos( $text, $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Cache key that changes with the source's version.
	 *
	 * @param string $id     Source ID.
	 * @param array  $source Source.
	 * @return string
	 */
	private static function cache_key( $id, $source ) {
		return 'jetpack_flow_hooks_' . md5( $id . '|' . $source['version'] );
	}

	/**
	 * Cache a source's hooks.
	 *
	 * @param string  $id     Source ID.
	 * @param array   $source Source.
	 * @param array[] $hooks  Hooks.
	 * @return void
	 */
	private static function save( $id, $source, $hooks ) {
		set_transient( self::cache_key( $id, $source ), $hooks, MONTH_IN_SECONDS );
	}

	/**
	 * Read the hooks in one source.
	 *
	 * @param array $source   Source.
	 * @param float $deadline When to stop, as a Unix time.
	 * @return array{hooks:array[],complete:bool}
	 */
	private static function scan( $source, $deadline ) {
		$hooks     = array();
		$constants = array();
		$complete  = true;
		foreach ( self::files( (array) $source['path'] ) as $file ) {
			if ( microtime( true ) > $deadline ) {
				$complete = false;
				break;
			}
			$code = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
			if ( preg_match_all( '/\bconst\s+(?:string\s+)?(\w+)\s*=\s*[\'"]([\w.\/-]+)[\'"]/', $code, $found ) ) {
				$constants += array_combine( $found[1], $found[2] );
			}
			if ( ! preg_match( '/do_?action|apply_?filters/i', $code ) ) {
				continue;
			}
			foreach ( self::parse( $code ) as $hook ) {
				$known = $hooks[ $hook['name'] ] ?? null;
				if ( ! $known || ( '' === $known['doc'] && '' !== $hook['doc'] ) ) {
					$hooks[ $hook['name'] ] = $hook;
				}
			}
		}
		foreach ( $hooks as $name => $hook ) {
			if ( 0 === strpos( $name, '::' ) ) {
				unset( $hooks[ $name ] );
				$name = $constants[ substr( $name, 2 ) ] ?? '';
				if ( '' !== $name && ! preg_match( self::NOISY, $name ) ) {
					$hooks += array( $name => array( 'name' => $name ) + $hook );
				}
			}
		}
		return array(
			'hooks'    => array_values( $hooks ),
			'complete' => $complete,
		);
	}

	/**
	 * PHP files of a source, without tests, build tooling and hidden folders. Found one at a time, so a scan can stop early.
	 *
	 * @param string[] $paths Files or folders.
	 * @return \Generator<string>
	 */
	private static function files( $paths ) {
		foreach ( $paths as $path ) {
			if ( is_file( $path ) ) {
				yield $path;
			}
			if ( ! is_dir( $path ) ) {
				continue;
			}
			$walker = new \RecursiveIteratorIterator(
				new \RecursiveCallbackFilterIterator(
					new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ),
					static function ( $item ) {
						return $item->isDir()
							? '.' !== $item->getFilename()[0] && ! in_array( $item->getFilename(), array( 'node_modules', 'tests', 'test', 'languages' ), true )
							: 'php' === $item->getExtension() && $item->getSize() < MB_IN_BYTES;
					}
				),
				\RecursiveIteratorIterator::LEAVES_ONLY,
				\RecursiveIteratorIterator::CATCH_GET_CHILD
			);
			foreach ( $walker as $file ) {
				yield $file->getPathname();
			}
		}
	}

	/**
	 * Hooks fired in a piece of PHP. A part of the name only known at runtime becomes `{}`, and a class constant `::NAME`.
	 *
	 * @param string $code PHP source.
	 * @return array[]
	 */
	public static function parse( $code ) {
		$tokens = token_get_all( $code );
		$count  = count( $tokens );
		$hooks  = array();
		$doc    = '';
		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( ! is_array( $token ) ) {
				$doc = in_array( $token, array( ';', '{', '}' ), true ) ? '' : $doc;
				continue;
			}
			if ( T_DOC_COMMENT === $token[0] ) {
				$doc = $token[1];
				continue;
			}
			$function = ltrim( $token[1], '\\' );
			if ( in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_COMMENT, T_INLINE_HTML ), true ) || ! preg_match( self::FUNCTIONS, $function, $kind ) ) {
				continue;
			}
			$args = self::arguments( $tokens, $i + 1 );
			$name = $args ? self::name( array_shift( $args ), $code ) : '';
			if ( strlen( str_replace( '{}', '', $name ) ) < 4 || preg_match( self::NOISY, $name ) ) {
				continue;
			}
			$hooks[] = array(
				'name' => $name,
				'type' => empty( $kind[1] ) ? 'filter' : 'action',
				'args' => array_map( array( __CLASS__, 'argument_name' ), $args ),
				'doc'  => self::summary( $doc ),
			);
		}
		return $hooks;
	}

	/**
	 * Tokens of each argument of a call.
	 *
	 * @param array $tokens All tokens.
	 * @param int   $i      Position after the function name.
	 * @return array[]
	 */
	private static function arguments( $tokens, $i ) {
		$args  = array();
		$arg   = array();
		$depth = 0;
		for ( $count = count( $tokens ); $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			$text  = is_array( $token ) ? $token[1] : $token;
			if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			if ( 0 === $depth && '(' !== $text ) {
				return array(); // Not a call.
			}
			if ( ')' === $text && 1 === $depth ) {
				break;
			}
			if ( ',' === $text && 1 === $depth ) {
				$args[] = $arg;
				$arg    = array();
				continue;
			}
			if ( in_array( $text, array( '(', '[', '{', '${' ), true ) ) {
				if ( 1 === ++$depth ) {
					continue;
				}
			} elseif ( in_array( $text, array( ')', ']', '}' ), true ) ) {
				--$depth;
			}
			$arg[] = $token;
		}
		if ( $arg ) {
			$args[] = $arg;
		}
		return $args;
	}

	/**
	 * Hook name from its tokens.
	 *
	 * @param array  $tokens Tokens of the first argument.
	 * @param string $code   Code around them, to look up a variable.
	 * @return string
	 */
	private static function name( $tokens, $code ) {
		// Gravity Forms passes array( 'name', $form_id ), and fires the plain name too.
		$first = $tokens[0] ?? '';
		$skip  = is_array( $first ) ? ( T_ARRAY === $first[0] ? 2 : 0 ) : ( '[' === $first ? 1 : 0 );
		if ( $skip ) {
			$items  = self::arguments( array_merge( array( '(' ), array_slice( $tokens, $skip, -1 ), array( ')' ) ), 0 );
			$tokens = $items ? $items[0] : array();
		}
		$first = $tokens[0] ?? '';
		if ( 1 === count( $tokens ) && is_array( $first ) && T_VARIABLE === $first[0] ) {
			return preg_match( '/' . preg_quote( $first[1], '/' ) . '\s*=\s*(?:array\(|\[)?\s*[\'"]([\w.\/-]+)[\'"]\s*[,;)\]]/', $code, $value ) ? $value[1] : '';
		}
		if ( 3 === count( $tokens ) && is_array( $tokens[1] ) && T_DOUBLE_COLON === $tokens[1][0] && T_STRING === $tokens[2][0] ) {
			return '::' . $tokens[2][1];
		}
		$name  = '';
		$depth = 0;
		foreach ( $tokens as $token ) {
			$type = is_array( $token ) ? $token[0] : null;
			$text = is_array( $token ) ? $token[1] : $token;
			if ( in_array( $text, array( ')', ']', '}' ), true ) ) {
				--$depth;
				continue;
			}
			$nested = $depth > 0;
			$depth += in_array( $text, array( '(', '[', '{', '${' ), true ) ? 1 : 0;
			if ( ! $nested && T_CONSTANT_ENCAPSED_STRING === $type ) {
				$name .= trim( $token[1], '\'"' );
			} elseif ( ! $nested && T_ENCAPSED_AND_WHITESPACE === $type ) {
				$name .= $token[1];
			} elseif ( ! in_array( $token, array( '.', '"' ), true ) && '{}' !== substr( $name, -2 ) ) {
				$name .= '{}';
			}
		}
		return $name;
	}

	/**
	 * Short readable name of an argument, such as `entry` for `$this->entry`.
	 *
	 * @param array $tokens Argument tokens.
	 * @return string
	 */
	private static function argument_name( $tokens ) {
		$name = '';
		foreach ( $tokens as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_VARIABLE, T_STRING ), true ) && '$this' !== $token[1] ) {
				$name = ltrim( $token[1], '$' );
			}
		}
		return substr( $name, 0, 30 );
	}

	/**
	 * First sentence of a docblock.
	 *
	 * @param string $doc Docblock.
	 * @return string
	 */
	private static function summary( $doc ) {
		$text = trim( preg_replace( '/\s+/', ' ', preg_replace( '#^\s*/?\*+/?|\*/$#m', ' ', $doc ) ) );
		$text = preg_split( '/(?<=\.)\s|\s?@\w/', $text )[0];
		return preg_match( '/documented in/i', $text ) ? '' : substr( $text, 0, 110 );
	}

	/**
	 * Lowercase word stems of a text.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( $text ) {
		$text  = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1 $2', $text ) );
		$words = array_diff( (array) preg_split( '/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY ), self::STOP_WORDS );
		return array_values( array_unique( array_map( array( __CLASS__, 'stem' ), $words ) ) );
	}

	/**
	 * Rough English stem, enough to match "submitted", "submits" and "submit".
	 *
	 * @param string $word Word.
	 * @return string
	 */
	private static function stem( $word ) {
		$stem = preg_replace( '/(ing|ed|es|s|e)$/', '', $word );
		$stem = preg_replace( '/([bdglmnprt])\1$/', '$1', $stem );
		return strlen( $stem ) > 2 ? $stem : $word;
	}

	/**
	 * Sort hooks by how well they match, dropping those that do not.
	 *
	 * @param array[]  $hooks Hooks.
	 * @param string[] $words Stems from the description.
	 * @param bool     $named Whether the hooks come from a plugin the description names.
	 * @return array[]
	 */
	private static function rank( $hooks, $words, $named ) {
		$wanted = array_fill_keys( $words, 1.0 );
		foreach ( self::SYNONYMS as $word => $others ) {
			if ( isset( $wanted[ self::stem( $word ) ] ) ) {
				foreach ( $others as $other ) {
					$wanted += array( self::stem( $other ) => 0.6 );
				}
			}
		}

		$parts = array();
		$seen  = array();
		foreach ( $hooks as $i => $hook ) {
			$parts[ $i ] = array( array_flip( self::words( $hook['name'] ) ), array_flip( self::words( $hook['doc'] . ' ' . implode( ' ', $hook['args'] ) ) ) );
			foreach ( $parts[ $i ][0] + $parts[ $i ][1] as $word => $unused ) {
				$seen[ $word ] = ( $seen[ $word ] ?? 0 ) + 1;
			}
		}

		$total   = count( $hooks );
		$unhappy = preg_match( self::UNHAPPY, implode( '_', $words ) );
		$scores  = array();
		foreach ( $hooks as $i => $hook ) {
			$score = 0;
			foreach ( $wanted as $word => $weight ) {
				// Words that few hooks use say more.
				$rarity = isset( $seen[ $word ] ) ? log( 1 + $total / $seen[ $word ] ) : 0;
				$score += $weight * $rarity * ( isset( $parts[ $i ][0][ $word ] ) ? 2 : ( isset( $parts[ $i ][1][ $word ] ) ? 1 : 0 ) );
			}
			if ( ! $score && ! $named ) {
				continue;
			}
			$score += preg_match( '/(^|_|\/)(after|complete|completed|success|submitted|submission|created|inserted|saved|sent|new)(_|\/|$)/', $hook['name'] ) ? 2 : 0;
			$score *= ! $unhappy && preg_match( self::UNHAPPY, $hook['name'] ) ? 0.4 : 1;
			$score *= preg_match( '/(^|_|\/)(before|pre|render|display|html|admin|ajax|view|template|css|form_logged|must|xmlrpc|cookie|cache|settings?|capability|labels?|args|enabled|validate)(_|\/|$)/', $hook['name'] ) ? 0.4 : 1;
			$score *= 'filter' === $hook['type'] ? 0.4 : 1;
			$score *= $hook['args'] ? 1 : 0.5;

			$scores[ $i ] = $score;
		}
		arsort( $scores );
		return array_map( static fn( $i ) => $hooks[ $i ], array_keys( $scores ) );
	}
}
