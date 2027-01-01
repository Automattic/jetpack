<?php
/**
 * Print the test suites that belong to one shard of the PHPUnit run, for `--testsuite`.
 *
 * Usage: php tests/phpunit-shard.php <shard, from 1> <number of shards>
 *
 * The suites are read from the PHPUnit config, so a new suite always ends up in some shard.
 *
 * @package automattic/jetpack
 */

// Approximate seconds per suite, to keep the shards balanced. Being off only costs time. Default is 2.
$weights = array(
	'sync'          => 64,
	'core-api'      => 27,
	'extensions'    => 25,
	'json-api'      => 21,
	'general'       => 17,
	'shortcodes'    => 17,
	'subscriptions' => 14,
	'autoloaded'    => 11,
	'lib'           => 10,
	'sitemaps'      => 7,
);

$shard  = (int) ( $argv[1] ?? 0 );
$shards = (int) ( $argv[2] ?? 0 );
$config = new DOMDocument();
$config->load( dirname( __DIR__ ) . '/phpunit.12.xml.dist' );

$suites = array();
foreach ( $config->getElementsByTagName( 'testsuite' ) as $suite ) {
	$name            = $suite->getAttribute( 'name' );
	$suites[ $name ] = $weights[ $name ] ?? 2;
}

if ( $shard < 1 || $shard > $shards || $shards > count( $suites ) ) {
	fprintf( STDERR, "USAGE: %s shard shards\n", $argv[0] );
	exit( 1 );
}

// Give the heaviest remaining suite to the lightest shard. Ties are broken by name so every shard agrees.
ksort( $suites );
arsort( $suites );
$totals = array_fill( 1, $shards, 0 );
$mine   = array();
foreach ( $suites as $name => $weight ) {
	$lightest             = array_search( min( $totals ), $totals, true );
	$totals[ $lightest ] += $weight;
	if ( $lightest === $shard ) {
		$mine[] = $name;
	}
}

echo implode( ',', $mine );
