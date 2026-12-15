<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName

use Automattic\Jetpack\Waf\Waf_Multisite;

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Update option endpoint.
 *
 * @phan-constructor-used-for-side-effects
 */
class WPCOM_JSON_API_Update_Option_Endpoint extends WPCOM_JSON_API_Get_Option_Endpoint {
	/**
	 * The option value.
	 *
	 * @var string
	 */
	public $option_value;

	/**
	 * Endpoint callback.
	 *
	 * @return array
	 */
	public function result() {
		if ( $this->site_option ) {
			update_site_option( $this->option_name, $this->option_value );
		} else {
			update_option( $this->option_name, $this->option_value );
		}
		return parent::result();
	}

	/**
	 * Validate the input.
	 *
	 * @param object $object - the object we're validating.
	 *
	 * @return bool|WP_Error
	 */
	public function validate_input( $object ) {
		$input      = $this->input();
		$query_args = $this->query_args();
		if ( ! isset( $input['option_value'] ) || is_array( $input['option_value'] ) ) {
			return new WP_Error( 'option_value_not_set', __( 'You must specify an option_value', 'jetpack' ) );
		}
		if ( $query_args['is_array'] ) {
			// When converted back from JSON, the value is an object.
			// Cast it to an array for options that expect arrays.
			$this->option_value = (array) $input['option_value'];
		} else {
			$this->option_value = $input['option_value'];
		}

		$valid = parent::validate_input( $object );
		$error = null;
		if ( true === $valid && $this->site_option && method_exists( Waf_Multisite::class, 'get_network_option_error' ) ) {
			$error = Waf_Multisite::get_network_option_error( $this->option_name );
		} elseif ( true === $valid && ! $this->site_option && method_exists( Waf_Multisite::class, 'filter_changes' ) ) {
			$changes = Waf_Multisite::filter_changes( array( $this->option_name => $this->option_value ) );
			$error   = is_wp_error( $changes ) ? $changes : null;
		}

		if ( $error ) {
			// The JSON API reads a scalar status from the error data, not a REST-style array.
			$data = $error->get_error_data();
			return new WP_Error( $error->get_error_code(), $error->get_error_message(), $data['status'] ?? 400 );
		}

		return $valid;
	}
}
