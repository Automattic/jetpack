<?php
/**
 * Paywall rule reads and revision-checked writes shared by the settings and memberships APIs.
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

require_once __DIR__ . '/class-jetpack-memberships-paywall-rules.php';

/**
 * Shared paywall rules API operations.
 *
 * @since 16.6
 */
class Jetpack_Memberships_Paywall_Rules_Settings {

	/**
	 * Read the current rules and their currency conflicts.
	 *
	 * @since 16.6
	 * @return array|WP_Error Stored rules, revision and conflict pairs, or a read error.
	 */
	public static function get() {
		self::load();
		$rules = Jetpack_Memberships_Paywall_Rules::get();
		if ( is_wp_error( $rules ) ) {
			return $rules;
		}
		return self::state( $rules, Jetpack_Memberships_Paywall_Rules::conflicts( $rules ) );
	}

	/**
	 * Validate the original JSON before associative decoding can turn an empty object into a deletion.
	 *
	 * @since 16.6
	 * @param array  $input Unfiltered settings.
	 * @param string $body  Original JSON body, or an empty string for other content types.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input, $body ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot manage paywall rules.', 'jetpack' ), array( 'status' => 403 ) );
		}
		if ( ! Jetpack_Memberships_Paywall_Rules::is_enabled() ) {
			return new WP_Error( 'paywall_rules_disabled', __( 'Paywall rules are disabled.', 'jetpack' ), array( 'status' => 404 ) );
		}

		$value = $input['jetpack_paywall_rules'] ?? null;
		$json  = json_decode( $body );
		if ( count( $input ) !== 1 || ! is_array( $value ) || array_diff_key( $value, array_flip( array( 'revision', 'rules', 'confirm' ) ) )
			|| ! is_string( $value['revision'] ?? null ) || ! is_array( $value['rules'] ?? null ) || ! is_string( $value['confirm'] ?? '' )
			|| ! self::valid_lists( $json->jetpack_paywall_rules->rules ?? null ) ) {
			return new WP_Error( 'invalid_paywall_rules_request', __( 'Save paywall rules separately with their revision and a list of rules.', 'jetpack' ), array( 'status' => 400 ) );
		}

		$result = self::save( $value['revision'], $value['rules'], $value['confirm'] ?? '' );
		return is_wp_error( $result ) ? $result : array( 'jetpack_paywall_rules' => $result );
	}

	/**
	 * Check the JSON shape of rule and term lists.
	 *
	 * @since 16.6
	 * @param mixed $rules Rules decoded with JSON objects intact.
	 * @return bool
	 */
	public static function valid_lists( $rules ) {
		if ( ! is_array( $rules ) ) {
			return false;
		}
		foreach ( $rules as $rule ) {
			if ( is_object( $rule->categories->terms ?? null ) || is_object( $rule->tags->terms ?? null ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Replace the rules if the revision and plan permit the change.
	 *
	 * @since 16.6
	 * @param string $revision Revision being replaced.
	 * @param array  $rules    Submitted rules.
	 * @param string $confirm  Value from a `paywall_rules_confirm` error, sent back once the administrator agrees.
	 * @return array|WP_Error
	 */
	public static function save( $revision, $rules, $confirm = '' ) {
		self::load();
		$stored = self::stored_at( $revision );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		$submitted = $rules;
		$rules     = Jetpack_Memberships_Paywall_Rules::sanitize( $rules, $stored );
		if ( is_wp_error( $rules ) ) {
			return $rules;
		}

		$kept = array_filter( $stored, fn( $rule ) => in_array( $rule, $rules, true ) );
		if ( array_values( $kept ) !== $rules && ! Jetpack_Memberships_Paywall_Rules::plan_allows_editing() ) {
			return new WP_Error(
				'paywall_rules_plan_required',
				__( 'Adding or changing paywall rules needs a WordPress.com Business plan or higher. You can still remove rules.', 'jetpack' ),
				array( 'status' => 403 )
			);
		}

		$without_name = static fn( $rule ) => array_diff_key( $rule, array( 'name' => true ) );
		$unchanged    = array_map( $without_name, $stored );
		$conflicts    = Jetpack_Memberships_Paywall_Rules::conflicts( $rules );
		foreach ( $conflicts as list( $a, $b ) ) {
			if ( in_array( $without_name( $rules[ $a ] ), $unchanged, true ) && in_array( $without_name( $rules[ $b ] ), $unchanged, true ) ) {
				continue;
			}
			return new WP_Error(
				'paywall_rules_currency_conflict',
				/* translators: 1, 2: names of paywall rules. */
				sprintf( __( '"%1$s" and "%2$s" cover the same posts but name plans in different currencies. Change which posts they cover, or pick plans in one currency.', 'jetpack' ), $rules[ $a ]['name'], $rules[ $b ]['name'] ),
				array(
					'status' => 400,
					'rules'  => array( $a, $b ),
				)
			);
		}

		$opened = Jetpack_Memberships_Paywall_Rules_Posts::opened( $stored, $rules );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		if ( $opened ) {
			// Sanitizing gives a new rule a different ID each time, so only the submitted rules can identify the change.
			$expected = md5( (string) wp_json_encode( array( $revision, $submitted, $opened ), JSON_UNESCAPED_SLASHES ) );
			if ( $confirm !== $expected ) {
				Jetpack_Memberships_Paywall_Rules_Posts::remember( $expected, array_keys( $opened ) );
				return new WP_Error(
					'paywall_rules_confirm',
					__( 'This change opens posts to more people. Confirm it to save.', 'jetpack' ),
					array(
						'status'  => 428,
						'count'   => count( $opened ),
						'confirm' => $expected,
					)
				);
			}
		}

		// Finding the posts can take long enough for another administrator to save.
		$current = self::stored_at( $revision );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		update_option( Jetpack_Memberships_Paywall_Rules::OPTION, $rules, false );
		$saved = Jetpack_Memberships_Paywall_Rules::get();
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( $saved !== $rules ) {
			return new WP_Error( 'paywall_rules_not_saved', __( 'The paywall rules could not be saved.', 'jetpack' ), array( 'status' => 500 ) );
		}
		return self::state( $rules, $conflicts );
	}

	/**
	 * Read the stored rules if they still have the revision the client loaded.
	 *
	 * @param string $revision Expected revision.
	 * @return array|WP_Error
	 */
	private static function stored_at( $revision ) {
		wp_cache_delete( Jetpack_Memberships_Paywall_Rules::OPTION, 'options' );
		$stored = Jetpack_Memberships_Paywall_Rules::get();
		// Two saves in the same instant can both pass this check; only an atomic write in SQL would stop that.
		if ( ! is_wp_error( $stored ) && Jetpack_Memberships_Paywall_Rules::revision( $stored ) !== $revision ) {
			return new WP_Error(
				'paywall_rules_changed',
				__( 'The paywall rules changed since you loaded them. Reload them and try again.', 'jetpack' ),
				array( 'status' => 409 )
			);
		}
		return $stored;
	}

	/**
	 * Build the state returned after a read or a successful write.
	 *
	 * @param array[] $rules     Rules read or verified for this response.
	 * @param array[] $conflicts Pairs of conflicting rule positions.
	 * @return array
	 */
	private static function state( $rules, $conflicts ) {
		return array(
			'revision'  => Jetpack_Memberships_Paywall_Rules::revision( $rules ),
			'rules'     => $rules,
			'conflicts' => $conflicts,
		);
	}

	/**
	 * Load the memberships classes.
	 */
	private static function load() {
		require_once JETPACK__PLUGIN_DIR . 'extensions/blocks/premium-content/_inc/subscription-service/include.php';
		require_once JETPACK__PLUGIN_DIR . 'modules/memberships/class-jetpack-memberships.php';
		require_once __DIR__ . '/class-jetpack-memberships-paywall-rules-posts.php';
	}
}
