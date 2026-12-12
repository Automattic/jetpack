<?php
/**
 * Code Block highlighter backed by highlight.php.
 *
 * @package automattic/jetpack-mu-wpcom
 */

declare( strict_types = 1 );

namespace Automattic\Jetpack;

require_once __DIR__ . '/interface-code-block-highlighter.php';

use Highlight\Highlighter;

/**
 * Highlights code with highlight.php, a PHP port of highlight.js.
 *
 * @see https://github.com/scrivo/highlight.php
 */
class Code_Block_Highlight_Php implements Code_Block_Highlighter {
	/**
	 * Bump when the mappings below or the library version change, to invalidate cached output.
	 */
	const MAPPING_VERSION = 1;

	/**
	 * Block language names (from @codemirror/language-data) mapped to highlight.php language IDs.
	 *
	 * Languages without a highlight.php grammar are left out and fall back to the editor's tokens.
	 *
	 * @var array<string, string>
	 */
	const LANGUAGES = array(
		'Brainfuck'        => 'brainfuck',
		'C'                => 'cpp',
		'C#'               => 'cs',
		'C++'              => 'cpp',
		'Clojure'          => 'clojure',
		'ClojureScript'    => 'clojure',
		'CMake'            => 'cmake',
		'CoffeeScript'     => 'coffeescript',
		'Common Lisp'      => 'lisp',
		'Crystal'          => 'crystal',
		'CSS'              => 'css',
		'Cython'           => 'python',
		'D'                => 'd',
		'Dart'             => 'dart',
		'diff'             => 'diff',
		'Dockerfile'       => 'dockerfile',
		'EBNF'             => 'ebnf',
		'Elm'              => 'elm',
		'Erlang'           => 'erlang',
		'F#'               => 'fsharp',
		'Fortran'          => 'fortran',
		'Gherkin'          => 'gherkin',
		'Go'               => 'go',
		'Groovy'           => 'groovy',
		'Haskell'          => 'haskell',
		'Haxe'             => 'haxe',
		'HTML'             => 'xml',
		'HTTP'             => 'http',
		'Java'             => 'java',
		'JavaScript'       => 'javascript',
		'Jinja2'           => 'django',
		'JSON'             => 'json',
		'JSON-LD'          => 'json',
		'JSX'              => 'javascript',
		'Julia'            => 'julia',
		'Kotlin'           => 'kotlin',
		'LaTeX'            => 'tex',
		'LESS'             => 'less',
		'LiveScript'       => 'livescript',
		'Lua'              => 'lua',
		'MariaDB SQL'      => 'sql',
		'Markdown'         => 'markdown',
		'Mathematica'      => 'mathematica',
		'MS SQL'           => 'sql',
		'MySQL'            => 'sql',
		'Nginx'            => 'nginx',
		'NSIS'             => 'nsis',
		'Objective-C'      => 'objectivec',
		'Objective-C++'    => 'objectivec',
		'OCaml'            => 'ocaml',
		'Octave'           => 'matlab',
		'Pascal'           => 'delphi',
		'Perl'             => 'perl',
		'PHP'              => 'php',
		'PLSQL'            => 'sql',
		'PostgreSQL'       => 'pgsql',
		'PowerShell'       => 'powershell',
		'Properties files' => 'properties',
		'ProtoBuf'         => 'protobuf',
		'Puppet'           => 'puppet',
		'Python'           => 'python',
		'Q'                => 'q',
		'R'                => 'r',
		'Ruby'             => 'ruby',
		'Rust'             => 'rust',
		'SAS'              => 'sas',
		'Scala'            => 'scala',
		'Scheme'           => 'scheme',
		'SCSS'             => 'scss',
		'Shell'            => 'bash',
		'Smalltalk'        => 'smalltalk',
		'SML'              => 'sml',
		'SQL'              => 'sql',
		'SQLite'           => 'sql',
		'sTeX'             => 'tex',
		'Stylus'           => 'stylus',
		'Swift'            => 'swift',
		'SystemVerilog'    => 'verilog',
		'Tcl'              => 'tcl',
		'TOML'             => 'ini',
		'TSX'              => 'typescript',
		'TypeScript'       => 'typescript',
		'VB.NET'           => 'vbnet',
		'VBScript'         => 'vbscript',
		'Verilog'          => 'verilog',
		'VHDL'             => 'vhdl',
		'XML'              => 'xml',
		'XQuery'           => 'xquery',
		'YAML'             => 'yaml',
	);

	/**
	 * Classes from highlight.js (without the `hljs-` prefix) mapped to the `tok-*` classes Lezer's classHighlighter emits.
	 *
	 * An empty string renders the text unstyled even inside a styled parent.
	 * Unlisted classes inherit their parent's class. `title` is resolved separately.
	 *
	 * @var array<string, string>
	 */
	const CLASSES = array(
		'addition'          => 'tok-inserted',
		'attr'              => 'tok-propertyName',
		'attribute'         => 'tok-propertyName',
		'built_in'          => 'tok-variableName2',
		'builtin-name'      => 'tok-variableName2',
		'bullet'            => 'tok-meta',
		'comment'           => 'tok-comment',
		'deletion'          => 'tok-deleted',
		'doctag'            => 'tok-comment',
		'emphasis'          => 'tok-emphasis',
		'keyword'           => 'tok-keyword',
		'link'              => 'tok-link',
		'literal'           => 'tok-bool',
		'meta'              => 'tok-meta',
		'meta-keyword'      => 'tok-keyword',
		'meta-string'       => 'tok-string',
		'name'              => 'tok-typeName',
		'number'            => 'tok-number',
		'operator'          => 'tok-operator',
		'params'            => '',
		'quote'             => 'tok-comment',
		'regexp'            => 'tok-string2',
		'section'           => 'tok-heading',
		'selector-attr'     => 'tok-propertyName',
		'selector-class'    => 'tok-className',
		'selector-id'       => 'tok-labelName',
		'selector-pseudo'   => 'tok-className',
		'selector-tag'      => 'tok-typeName',
		'string'            => 'tok-string',
		'strong'            => 'tok-strong',
		'subst'             => '',
		'symbol'            => 'tok-atom',
		'tag'               => 'tok-punctuation',
		'template-tag'      => 'tok-keyword',
		'template-variable' => 'tok-variableName2',
		'type'              => 'tok-typeName',
		'variable'          => 'tok-variableName',
	);

	/**
	 * Get an identifier for the engine and its mapping.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'highlight.php:' . self::MAPPING_VERSION;
	}

	/**
	 * Highlight code.
	 *
	 * @param string $code     The code, with "\n" line endings.
	 * @param string $language The block language name.
	 * @return array<int, array<int, array{0: string, 1?: string}>>|null Lines of segments, or null if unsupported.
	 */
	public function highlight( string $code, string $language ): ?array {
		$language_id = self::LANGUAGES[ $language ] ?? null;
		if ( null === $language_id || ! class_exists( Highlighter::class ) ) {
			return null;
		}

		// Register only the grammar in use; the default constructor parses all 185 grammar files.
		$language_file = \dirname( ( new \ReflectionClass( Highlighter::class ) )->getFileName() ) . '/languages/' . $language_id . '.json';
		if ( ! is_readable( $language_file ) ) {
			return null;
		}
		Highlighter::registerLanguage( $language_id, $language_file );

		try {
			$html = ( new Highlighter( false ) )->highlight( $language_id, $code )->value;
		} catch ( \Throwable $e ) {
			return null;
		}

		return self::html_to_lines( $html );
	}

	/**
	 * Convert highlight.php's HTML output into lines of segments.
	 *
	 * The input is trusted: highlight.php escapes all text and only emits `<span class="…">` tags.
	 *
	 * @param string $html highlight.php output.
	 * @return array<int, array<int, array{0: string, 1?: string}>>
	 */
	public static function html_to_lines( string $html ): array {
		preg_match_all( '/<span class="([^"]*)">|<\/span>|[^<]+/', $html, $matches, PREG_SET_ORDER );

		$lines = array( array() );
		// Each entry is [ hljs class, resolved tok class ].
		$stack = array();

		foreach ( $matches as $match ) {
			if ( isset( $match[1] ) ) {
				$name   = (string) preg_replace( '/^hljs-/', '', explode( ' ', $match[1] )[0] );
				$parent = end( $stack );

				if ( 'title' === $name ) {
					$resolved = ( $parent && 'class' === $parent[0] ) ? 'tok-className' : 'tok-variableName tok-definition';
				} else {
					$resolved = self::CLASSES[ $name ] ?? ( $parent ? $parent[1] : '' );
				}
				$stack[] = array( $name, $resolved );
				continue;
			}

			if ( '</span>' === $match[0] ) {
				array_pop( $stack );
				continue;
			}

			$class = $stack ? end( $stack )[1] : '';
			$text  = htmlspecialchars_decode( $match[0], ENT_NOQUOTES );

			foreach ( explode( "\n", $text ) as $i => $part ) {
				if ( $i > 0 ) {
					$lines[] = array();
				}
				if ( '' !== $part ) {
					$lines[ \count( $lines ) - 1 ][] = '' === $class ? array( $part ) : array( $part, $class );
				}
			}
		}

		return $lines;
	}
}
