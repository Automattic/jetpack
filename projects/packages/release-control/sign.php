#!/usr/bin/env php
<?php
/**
 * Makes keys and signs manifests. The private key must stay off the web servers that publish the result.
 *
 * Usage: sign.php keygen <id> <secret-file> | sign.php sign <id> <secret-file> < payload.json
 *
 * @package automattic/jetpack-release-control
 */

// phpcs:disable WordPress, Squiz -- Command line tool that runs without WordPress.
list( , $command, $id, $file ) = array_pad( $argv, 4, null );
if ( 'keygen' === $command && $file ) {
	$pair = sodium_crypto_sign_keypair();
	umask( 0077 );
	file_put_contents( $file, base64_encode( sodium_crypto_sign_secretkey( $pair ) ) );
	echo "'$id' => '" . base64_encode( sodium_crypto_sign_publickey( $pair ) ) . "',\n";
} elseif ( 'sign' === $command && $file ) {
	$payload = json_decode( stream_get_contents( STDIN ), true );
	if ( ! is_array( $payload ) ) {
		fwrite( STDERR, "The payload is not valid JSON.\n" );
		exit( 1 );
	}
	$json = json_encode( $payload, JSON_UNESCAPED_SLASHES );
	echo json_encode(
		array(
			'key'       => $id,
			'payload'   => base64_encode( $json ),
			'signature' => base64_encode( sodium_crypto_sign_detached( "jetpack-release-control-v1\n" . $json, base64_decode( file_get_contents( $file ) ) ) ),
		),
		JSON_UNESCAPED_SLASHES
	), "\n";
} else {
	fwrite( STDERR, "Usage: sign.php keygen <id> <secret-file> | sign.php sign <id> <secret-file> < payload.json\n" );
	exit( 1 );
}
