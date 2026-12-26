#!/usr/bin/env php
<?php
/**
 * Check that every REST route without a permission check is listed, with a reason.
 *
 * Usage: tools/check-public-rest-routes.php [--update]
 *
 * @package automattic/jetpack
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

ini_set( 'memory_limit', '-1' ); // phpcs:ignore WordPress.PHP.IniSet.memory_limit_Disallowed -- CLI tool.
chdir( dirname( __DIR__ ) );

$autoload = getenv( 'PHP_PARSER_AUTOLOAD' ) ? getenv( 'PHP_PARSER_AUTOLOAD' ) : 'tools/php-test-env/vendor/autoload.php';
if ( ! is_file( $autoload ) ) {
	fwrite( STDERR, "Missing $autoload. Run `composer install` first.\n" );
	exit( 2 );
}
require $autoload;

const LIST_FILE = 'tools/public-rest-routes.json';

$parser  = ( new ParserFactory() )->createForNewestSupportedVersion();
$printer = new Standard();
$finder  = new NodeFinder();

/**
 * Whether a permission callback always allows the request.
 *
 * @param Node|null  $callback Permission callback, or null if the route has none.
 * @param Stmt[]     $ast      The file's statements, for callbacks defined beside the route.
 * @param NodeFinder $finder   Node finder.
 * @return bool
 */
function always_allows( $callback, $ast, $finder ) {
	if ( null === $callback ) {
		return true;
	}
	if ( $callback instanceof String_ && '__return_true' === ltrim( $callback->value, '\\' ) ) {
		return true;
	}
	if ( $callback instanceof Expr\FuncCall && $callback->isFirstClassCallable() && $callback->name instanceof Node\Name && '__return_true' === $callback->name->getLast() ) {
		return true;
	}

	$returns_true = static function ( $expr ) {
		return $expr instanceof Expr\ConstFetch && 'true' === $expr->name->toLowerString();
	};
	if ( $callback instanceof Expr\ArrowFunction ) {
		return $returns_true( $callback->expr );
	}

	$body = $callback instanceof Expr\Closure ? $callback->stmts : null;
	if ( $callback instanceof Expr\Array_ && 2 === count( $callback->items ) && $callback->items[1]->value instanceof String_ ) {
		$name   = $callback->items[1]->value->value;
		$method = $finder->findFirst(
			$ast,
			static function ( $node ) use ( $name ) {
				return $node instanceof Stmt\ClassMethod && $node->name->toString() === $name;
			}
		);
		$body   = $method ? $method->stmts : null;
	}
	return $body && 1 === count( $body ) && $body[0] instanceof Stmt\Return_ && $returns_true( $body[0]->expr );
}

/**
 * Read an array literal's string keys.
 *
 * @param Expr\Array_ $literal Array literal.
 * @return array<string, Node>
 */
function string_keys( $literal ) {
	$ret = array();
	foreach ( $literal->items as $item ) {
		if ( $item && $item->key instanceof String_ ) {
			$ret[ $item->key->value ] = $item->value;
		}
	}
	return $ret;
}

$found = array();
exec( "git ls-files -- 'projects/*.php' ':!projects/**/tests/**' ':!projects/**/wordpress/**'", $files );
foreach ( $files as $file ) {
	$code = is_file( $file ) ? file_get_contents( $file ) : '';
	if ( ! str_contains( $code, 'register_rest_route' ) && ! str_contains( $code, 'permission_callback' ) ) {
		continue;
	}
	$ast = $parser->parse( $code );

	// Look at every handler array, not at register_rest_route() arguments, as those are often built elsewhere.
	foreach ( $finder->findInstanceOf( $ast, Expr\Array_::class ) as $literal ) {
		$handler = string_keys( $literal );
		if ( ! isset( $handler['callback'] ) || ! isset( $handler['methods'] ) && ! isset( $handler['permission_callback'] ) ) {
			continue;
		}
		if ( ! always_allows( $handler['permission_callback'] ?? null, $ast, $finder ) ) {
			continue;
		}
		$methods = isset( $handler['methods'] ) ? preg_replace( '/^.*::|[\'"]/', '', $printer->prettyPrintExpr( $handler['methods'] ) ) : 'READABLE';
		$name    = $finder->findFirst(
			array( $handler['callback'] ),
			static function ( $node ) {
				return $node instanceof String_;
			}
		);
		$key     = $file . ' ' . $methods . ' ' . ( $name ? $name->value : 'closure' );

		$found[ $key ] = $literal->getStartLine();
	}
}

$listed = is_file( LIST_FILE ) ? json_decode( file_get_contents( LIST_FILE ), true ) : array();
$new    = array_diff_key( $found, array_filter( $listed ) );
$stale  = array_diff_key( $listed, $found );

if ( in_array( '--update', $argv, true ) ) {
	$listed = array_merge( array_fill_keys( array_keys( $found ), '' ), array_intersect_key( $listed, $found ) );
	ksort( $listed );
	file_put_contents( LIST_FILE, json_encode( $listed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
	echo count( $found ) . ' public routes, ' . count( array_diff( $listed, array_filter( $listed ) ) ) . " still need a reason.\n";
	exit( 0 );
}

foreach ( $new as $key => $line ) {
	$file = strtok( $key, ' ' );
	echo "::error file=$file,line=$line::This REST route is open to everyone. Add a permission_callback, or run tools/check-public-rest-routes.php --update and say in " . LIST_FILE . " why it is safe.\n";
}
foreach ( $stale as $key => $reason ) {
	echo '::error file=' . LIST_FILE . "::This route no longer exists or is no longer public. Run tools/check-public-rest-routes.php --update. Route: $key\n";
}
echo count( $found ) . ' public routes, ' . count( $new ) . ' unexplained, ' . count( $stale ) . " stale.\n";
exit( $new || $stale ? 1 : 0 );
