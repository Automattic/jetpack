<?php
/**
 * WooCommerce order stub for the purchase-tracking tests: only what the trackers call.
 *
 * @package automattic/jetpack-google-analytics
 */

// phpcs:disable Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.VariableComment.Missing

if ( ! class_exists( 'WC_Order' ) ) {
	/**
	 * Order backed by a static registry. Like WooCommerce, the constructor throws for unknown IDs.
	 */
	class WC_Order {
		public static $registry = array();

		private $data;

		public function __construct( $order_id ) {
			if ( ! isset( self::$registry[ (int) $order_id ] ) ) {
				throw new Exception( 'Invalid order.' );
			}
			$this->data = &self::$registry[ (int) $order_id ];
		}

		public static function create( $order_id, $order_key, $customer_id = 0 ) {
			self::$registry[ $order_id ] = array(
				'id'          => $order_id,
				'order_key'   => $order_key,
				'customer_id' => $customer_id,
				'meta'        => array(),
			);
		}

		public function get_id() {
			return $this->data['id'];
		}

		public function get_order_key() {
			return $this->data['order_key'];
		}

		public function get_customer_id() {
			return $this->data['customer_id'];
		}

		public function get_order_number() {
			return (string) $this->data['id'];
		}

		public function get_currency() {
			return 'USD';
		}

		public function get_items() {
			return array();
		}

		public function get_total() {
			return '123.45';
		}

		public function get_total_tax() {
			return '0';
		}

		public function get_total_shipping() {
			return '0';
		}

		public function get_shipping_total() {
			return '0';
		}

		public function get_billing_city() {
			return 'Springfield';
		}

		public function get_billing_state() {
			return 'IL';
		}

		public function get_billing_country() {
			return 'US';
		}

		public function get_meta( $key ) {
			return $this->data['meta'][ $key ] ?? '';
		}

		public function update_meta_data( $key, $value ) {
			$this->data['meta'][ $key ] = $value;
		}

		public function save() {
			return $this->data['id'];
		}
	}
}
