<?php
/**
 * Refs: how one item in a proposal refers to content another creates.
 *
 * @package automattic/jetpack-mu-wpcom
 */

namespace Automattic\Jetpack\Jetpack_Mu_Wpcom\Proposals;

/**
 * A ref value is an array that is exactly { "ref": slug }, anywhere in a request.
 */
class Proposal_Refs {

	const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

	const MAX_LENGTH = 50;

	/**
	 * Whether a string can name a ref.
	 *
	 * @param mixed $slug Candidate.
	 */
	public static function is_slug( $slug ): bool {
		return is_string( $slug ) && strlen( $slug ) <= self::MAX_LENGTH && (bool) preg_match( self::PATTERN, $slug );
	}

	/**
	 * Whether a value is a ref value.
	 *
	 * @param mixed $value Value.
	 */
	public static function is_ref( $value ): bool {
		return is_array( $value ) && array( 'ref' ) === array_keys( $value ) && is_string( $value['ref'] );
	}

	/**
	 * Every ref a request uses, in order of first use.
	 *
	 * @param mixed $value Request, or part of one.
	 * @return string[]
	 */
	public static function used( $value ): array {
		if ( self::is_ref( $value ) ) {
			return array( $value['ref'] );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$refs = array();
		foreach ( $value as $child ) {
			$refs = array_merge( $refs, self::used( $child ) );
		}
		return array_values( array_unique( $refs ) );
	}

	/**
	 * Replace each ref value with { ref, type }.
	 *
	 * @param mixed                 $value Request, or part of one.
	 * @param array<string, string> $types Ref => type of what it refers to.
	 * @return mixed
	 */
	public static function describe( $value, array $types ) {
		if ( self::is_ref( $value ) ) {
			return array(
				'ref'  => $value['ref'],
				'type' => $types[ $value['ref'] ],
			);
		}
		if ( ! is_array( $value ) ) {
			return $value;
		}
		foreach ( $value as $key => $child ) {
			$value[ $key ] = self::describe( $child, $types );
		}
		return $value;
	}
}
