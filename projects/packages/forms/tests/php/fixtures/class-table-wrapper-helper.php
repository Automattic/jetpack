<?php
/**
 * Stand-in for the WooCommerce email editor's Table_Wrapper_Helper, which Forms does not depend on.
 *
 * @package automattic/jetpack-forms
 */

namespace Automattic\WooCommerce\EmailEditor\Integrations\Utils;

if ( ! class_exists( Table_Wrapper_Helper::class ) ) {
	/**
	 * Covers only the method Contact_Form_Block::render_email() calls.
	 */
	class Table_Wrapper_Helper {
		/**
		 * Wrap content in a one-cell table.
		 *
		 * @param string $content     Content.
		 * @param array  $table_attrs Table attributes.
		 * @return string
		 */
		public static function render_table_wrapper( $content, $table_attrs = array() ) {
			return '<table style="' . esc_attr( $table_attrs['style'] ?? '' ) . '"><tbody><tr><td>' . $content . '</td></tr></tbody></table>';
		}
	}
}
