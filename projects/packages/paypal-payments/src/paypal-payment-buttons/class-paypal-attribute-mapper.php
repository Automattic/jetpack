<?php
/**
 * Attribute mapper between WordPress block attributes and PayPal Pay Links & Buttons API.
 *
 * Maps a PayPal API response onto block attributes, and validates them before a save.
 * The block builds its own request body in utils/request-data.js.
 *
 * @package automattic/jetpack-paypal-payments
 * @since 0.8.0
 */

namespace Automattic\Jetpack\PaypalPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * Class PayPal_Attribute_Mapper
 *
 * Maps block editor attributes to PayPal API request/response formats.
 * Provides validation, sanitization, and transformation for Phase 1
 * (BUY_NOW type, LINK integration mode, single line item).
 */
class PayPal_Attribute_Mapper {

	/**
	 * Supported currency codes for Phase 1.
	 *
	 * PayPal supports many currencies, but we validate against the most common
	 * to prevent typos. Full list at:
	 * https://developer.paypal.com/docs/reports/reference/paypal-supported-currencies/
	 *
	 * @var array
	 */
	const SUPPORTED_CURRENCIES = array(
		'USD',
		'EUR',
		'GBP',
		'CAD',
		'AUD',
		'JPY',
		'CNY',
		'CHF',
		'SEK',
		'NOK',
		'DKK',
		'NZD',
		'SGD',
		'HKD',
		'MXN',
		'BRL',
		'PLN',
		'CZK',
		'HUF',
		'ILS',
		'MYR',
		'PHP',
		'TWD',
		'THB',
	);

	/**
	 * Maximum number of option groups (variant dimensions) per product.
	 *
	 * @since 0.9.0
	 *
	 * @var int
	 */
	const MAX_VARIANT_DIMENSIONS = 5;

	/**
	 * Maximum number of options per option group.
	 *
	 * @since 0.9.0
	 *
	 * @var int
	 */
	const MAX_VARIANT_OPTIONS = 10;

	/**
	 * Line-item images PayPal shows on one payment. Mirrored in `utils/images.js`.
	 *
	 * @since 0.15.0
	 *
	 * @var int
	 */
	const MAX_PRODUCT_IMAGES = 5;

	/**
	 * Maximum product name length.
	 *
	 * @var int
	 */
	const MAX_NAME_LENGTH = 127;

	/**
	 * Maximum description length.
	 *
	 * Anything longer is a 400 `INVALID_STRING_LENGTH` from PayPal. Mirrored in
	 * `utils/validation.js`; change both together.
	 *
	 * @var int
	 */
	const MAX_DESCRIPTION_LENGTH = 2048;

	/**
	 * Maximum button text length.
	 *
	 * @var int
	 */
	const MAX_BUTTON_TEXT_LENGTH = 50;

	/**
	 * Maximum return URL length PayPal accepts.
	 *
	 * @var int
	 */
	const MAX_RETURN_URL_LENGTH = 1024;

	/**
	 * Maximum product id (SKU) length.
	 *
	 * Anything longer is a 400 `INVALID_STRING_LENGTH` from PayPal. Mirrored in
	 * `utils/validation.js`; change both together.
	 *
	 * @var int
	 */
	const MAX_PRODUCT_ID_LENGTH = 50;

	/**
	 * Maximum customer note label length.
	 *
	 * PayPal's partner limit; its API takes more. Mirrored in `utils/validation.js`;
	 * change both together.
	 *
	 * @var int
	 */
	const MAX_CUSTOMER_NOTE_LABEL_LENGTH = 127;

	/**
	 * Maximum quantity a buyer can pick.
	 *
	 * Anything higher is a 400 `INVALID_INTEGER_MAX_VALUE` from PayPal. Mirrored in
	 * `utils/validation.js`; change both together.
	 *
	 * @var int
	 */
	const MAX_QUANTITY = 100;

	/**
	 * Keys a GET returns that a PUT must not send back.
	 *
	 * `payment_link` is this package's own copy of the HATEOAS link.
	 *
	 * @since 0.13.0
	 *
	 * @var string[]
	 */
	const READ_ONLY_RESOURCE_KEYS = array(
		'id',
		'payment_link',
		'links',
		'create_time',
		'update_time',
		'status',
		'code_snippets',
	);

	/**
	 * Top-level keys the block edits, so a save clears one it leaves out.
	 *
	 * With OWNED_LINE_ITEM_KEYS, these are the keys api_response_to_attributes() reads
	 * into editable attributes; change the three together.
	 *
	 * @since 0.13.0
	 *
	 * @var string[]
	 */
	const OWNED_RESOURCE_KEYS = array(
		'integration_mode',
		'return_url',
		'line_items',
	);

	/**
	 * Line item keys the block edits, so a save clears one it leaves out.
	 *
	 * `collect_shipping_address` is left off on purpose: PayPal turns address
	 * collection on for a body without it, so it stays as PayPal had it when not sent.
	 *
	 * @since 0.13.0
	 *
	 * @var string[]
	 */
	const OWNED_LINE_ITEM_KEYS = array(
		'name',
		'unit_amount',
		'description',
		'product_id',
		'images',
		'variants',
		'adjustable_quantity',
		'customer_notes',
		'taxes',
		'shipping',
		'handling',
		'discounts',
	);

	/**
	 * Convert block attributes to a PayPal API request body.
	 *
	 * Only the tests call this.
	 *
	 * @param array $attributes Block attributes from the editor.
	 * @return array PayPal API request body.
	 */
	public static function attributes_to_api_request( array $attributes ) {
		$line_item = array(
			'name' => sanitize_text_field( $attributes['productName'] ?? '' ),
		);

		// Product variants (dimensions with options).
		if ( ! empty( $attributes['variantsEnabled'] ) && ! empty( $attributes['variants']['dimensions'] ) ) {
			$line_item['variants'] = self::sanitize_variants( $attributes['variants'] );
		}

		// PayPal errors with "unit_amount is specified at both product level and
		// variant level" when both are present, so per-option prices replace the
		// product-level price rather than sitting alongside it.
		if ( ! self::variants_have_pricing( $line_item['variants'] ?? null ) ) {
			$line_item['unit_amount'] = array(
				'currency_code' => sanitize_text_field( $attributes['currencyCode'] ?? 'USD' ),
				'value'         => sanitize_text_field( $attributes['price'] ?? '0.00' ),
			);
		}

		// Optional line item fields.
		if ( ! empty( $attributes['productDescription'] ) ) {
			$line_item['description'] = sanitize_text_field( $attributes['productDescription'] );
		}

		// Adjustable quantity.
		if ( ! empty( $attributes['adjustableQuantity'] ) && ! empty( $attributes['maxQuantity'] ) ) {
			$max = absint( $attributes['maxQuantity'] );
			if ( $max >= 1 ) {
				$line_item['adjustable_quantity'] = array( 'maximum' => $max );
			}
		}

		// Customer notes / custom fields.
		if ( ! empty( $attributes['customerNotes'] ) && is_array( $attributes['customerNotes'] ) ) {
			$notes = array();
			foreach ( $attributes['customerNotes'] as $note ) {
				$label = sanitize_text_field( $note['label'] ?? '' );
				if ( '' !== $label ) {
					$notes[] = array(
						'label'    => $label,
						'required' => ! empty( $note['required'] ),
					);
				}
			}
			if ( ! empty( $notes ) ) {
				$line_item['customer_notes'] = $notes;
			}
		}

		// Tax configuration.
		if ( ! empty( $attributes['taxEnabled'] ) && ! empty( $attributes['taxName'] ) ) {
			$tax_type = sanitize_text_field( $attributes['taxType'] ?? 'PERCENTAGE' );
			$tax      = array(
				'name' => sanitize_text_field( $attributes['taxName'] ),
				'type' => in_array( $tax_type, array( 'PERCENTAGE', 'PREFERENCE' ), true ) ? $tax_type : 'PERCENTAGE',
			);

			if ( 'PREFERENCE' === $tax_type ) {
				$tax['value'] = 'PROFILE';
			} else {
				$tax['value'] = sanitize_text_field( $attributes['taxValue'] ?? '0' );
			}

			$line_item['taxes'] = array( $tax );
		}

		// Shipping configuration.
		if ( ! empty( $attributes['shippingEnabled'] ) ) {
			$shipping_type = sanitize_text_field( $attributes['shippingType'] ?? 'FLAT' );

			$shipping = array(
				'type' => in_array( $shipping_type, array( 'FLAT', 'PREFERENCE' ), true ) ? $shipping_type : 'FLAT',
			);

			if ( 'PREFERENCE' === $shipping_type ) {
				$shipping['value'] = 'PROFILE';
			} else {
				$shipping['value'] = sanitize_text_field( $attributes['shippingValue'] ?? '0' );
			}

			$line_item['shipping'] = array( $shipping );
		}

		if ( ! empty( $attributes['collectShippingAddress'] ) ) {
			$line_item['collect_shipping_address'] = true;
		}

		$request = array(
			'type'             => 'BUY_NOW',
			'integration_mode' => 'LINK',
			'reusable'         => 'MULTIPLE',
			'line_items'       => array( $line_item ),
		);

		// Optional top-level fields.
		if ( ! empty( $attributes['returnUrl'] ) ) {
			$request['return_url'] = esc_url_raw( $attributes['returnUrl'] );
		}

		return $request;
	}

	/**
	 * Convert a PayPal API response to block attributes.
	 *
	 * Extracts the relevant fields from the PayPal API response and maps
	 * them to the flat attribute structure used by the block editor.
	 *
	 * @param array $response PayPal API response body (decoded JSON).
	 * @return array Block attributes to store.
	 */
	public static function api_response_to_attributes( array $response ) {
		$attributes = array(
			'isApiManaged' => true,
			'resourceId'   => sanitize_text_field( $response['id'] ?? '' ),
			'paymentLink'  => esc_url_raw( $response['payment_link'] ?? '' ),
		);

		// Extract first line item details.
		if ( ! empty( $response['line_items'] ) && is_array( $response['line_items'] ) ) {
			$line_item = $response['line_items'][0];

			$attributes['productName'] = sanitize_text_field( $line_item['name'] ?? '' );

			if ( isset( $line_item['unit_amount'] ) && is_array( $line_item['unit_amount'] ) ) {
				$attributes['currencyCode'] = sanitize_text_field( $line_item['unit_amount']['currency_code'] ?? 'USD' );
				$attributes['price']        = sanitize_text_field( $line_item['unit_amount']['value'] ?? '0.00' );
			}

			if ( ! empty( $line_item['description'] ) ) {
				// Keep the line breaks PayPal sent back - sanitize_text_field() flattens them.
				$attributes['productDescription'] = sanitize_textarea_field( $line_item['description'] );
			}

			if ( isset( $line_item['product_id'] ) && '' !== $line_item['product_id'] ) {
				$attributes['productId'] = sanitize_text_field( $line_item['product_id'] );
			}

			if ( ! empty( $line_item['images'] ) && is_array( $line_item['images'] ) ) {
				$attributes['images'] = self::images_to_attributes( $line_item['images'] );
			}

			if ( ! empty( $line_item['variants']['dimensions'] ) ) {
				$attributes['variantsEnabled'] = true;
				$attributes['variants']        = $line_item['variants'];

				// With per-option pricing the currency lives on the options.
				if ( ! isset( $attributes['currencyCode'] ) ) {
					$variant_currency = self::get_variant_currency( $line_item['variants'] );
					if ( null !== $variant_currency ) {
						$attributes['currencyCode'] = $variant_currency;
					}
				}
			}

			// Adjustable quantity.
			if ( ! empty( $line_item['adjustable_quantity']['maximum'] ) ) {
				$attributes['adjustableQuantity'] = true;
				$attributes['maxQuantity']        = absint( $line_item['adjustable_quantity']['maximum'] );
			}

			// Customer notes.
			if ( ! empty( $line_item['customer_notes'] ) && is_array( $line_item['customer_notes'] ) ) {
				$attributes['customerNotes'] = array_map(
					function ( $note ) {
						return array(
							'label'    => sanitize_text_field( $note['label'] ?? '' ),
							'required' => ! empty( $note['required'] ),
						);
					},
					$line_item['customer_notes']
				);
			}

			// Tax configuration.
			if ( ! empty( $line_item['taxes'] ) && is_array( $line_item['taxes'] ) ) {
				$tax                      = $line_item['taxes'][0];
				$attributes['taxEnabled'] = true;
				$attributes['taxName']    = sanitize_text_field( $tax['name'] ?? 'Sales Tax' );
				$attributes['taxType']    = sanitize_text_field( $tax['type'] ?? 'PERCENTAGE' );
				$attributes['taxValue']   = 'PREFERENCE' === $attributes['taxType'] ? '' : sanitize_text_field( $tax['value'] ?? '' );
			}

			// Shipping configuration. PayPal stores a type and a value, so the
			// block's mode comes from both.
			if ( ! empty( $line_item['shipping'] ) && is_array( $line_item['shipping'] ) ) {
				$shipping = $line_item['shipping'][0];
				$type     = sanitize_text_field( $shipping['type'] ?? 'FLAT' );
				$value    = sanitize_text_field( $shipping['value'] ?? '' );
				$extra    = sanitize_text_field( $shipping['additional_unit_value'] ?? '' );

				$attributes['shippingEnabled'] = true;

				if ( 'PREFERENCE' === $type ) {
					// `value` tells PROFILE from FREE_SHIPPING. Both modes hide the fee
					// field, so clear it.
					$attributes['shippingMode']  = 'FREE_SHIPPING' === $value ? 'FREE' : 'PROFILE';
					$attributes['shippingValue'] = '';
				} else {
					// `additional_unit_value` tells QUANTITY from FLAT, so a quantity fee
					// that left it blank reads back as FLAT. Same charge either way.
					$attributes['shippingMode']  = '' !== $extra ? 'QUANTITY' : 'FLAT';
					$attributes['shippingValue'] = $value;
					if ( '' !== $extra ) {
						$attributes['shippingAdditionalValue'] = $extra;
					}
				}
			}

			// Handling fee. The type is always FLAT, so the amount is all that comes back.
			if ( ! empty( $line_item['handling'] ) && is_array( $line_item['handling'] ) ) {
				$handling                      = $line_item['handling'][0];
				$attributes['handlingEnabled'] = true;
				$attributes['handlingValue']   = sanitize_text_field( $handling['value'] ?? '' );
			}

			// Discount. Store the type as PayPal sent it so a type set in PayPal's
			// dashboard survives a save from the block.
			if ( ! empty( $line_item['discounts'] ) && is_array( $line_item['discounts'] ) ) {
				$discount = $line_item['discounts'][0] ?? null;
				if ( is_array( $discount ) ) {
					$attributes['discountEnabled'] = true;
					$attributes['discountType']    = sanitize_text_field( $discount['type'] ?? 'FLAT' );
					$attributes['discountValue']   = sanitize_text_field( $discount['value'] ?? '' );
				}
			}

			// The payment is the source of truth, so an absent key reads as off.
			$attributes['collectShippingAddress'] = ! empty( $line_item['collect_shipping_address'] );
		}

		// Extract return_url if present.
		if ( ! empty( $response['return_url'] ) ) {
			$attributes['returnUrl'] = esc_url_raw( $response['return_url'] );
		}

		// Extract payment_link from HATEOAS links if not in top-level field.
		if ( empty( $attributes['paymentLink'] ) && ! empty( $response['links'] ) && is_array( $response['links'] ) ) {
			foreach ( $response['links'] as $link ) {
				if ( isset( $link['rel'] ) && 'payment_link' === $link['rel'] && ! empty( $link['href'] ) ) {
					$attributes['paymentLink'] = esc_url_raw( $link['href'] );
					break;
				}
			}
		}

		// The payment's own mode, so a LINK or QR block re-sends it instead of downgrading
		// a stacked payment. Anything outside the REST enum becomes '', since storing it
		// would 400 every later save.
		$mode                          = sanitize_text_field( $response['integration_mode'] ?? '' );
		$attributes['integrationMode'] = in_array( $mode, array( 'LINK', 'BUTTON' ), true ) ? $mode : '';

		// The SDK URL the stacked format draws with. Only a BUTTON-mode payment has
		// code_snippets, so LINK mode gives ''.
		$attributes['scriptSrc'] = self::extract_script_src( $response );

		return $attributes;
	}

	/**
	 * A payment's line-item images as the block stores them, the primary one first.
	 *
	 * An image still in review has no URLs yet; the block keeps the media library's
	 * own thumbnail for it.
	 *
	 * @since 0.15.0
	 *
	 * @param array $images Images as PayPal returns them.
	 * @return array Each with assetId, status, url and thumbnailUrl.
	 */
	public static function images_to_attributes( array $images ) {
		$mapped = array();

		foreach ( $images as $image ) {
			$asset_id = is_array( $image ) ? trim( (string) ( $image['asset_id'] ?? '' ) ) : '';
			if ( '' === $asset_id ) {
				continue;
			}

			$row = array(
				'assetId'      => sanitize_text_field( $asset_id ),
				'status'       => 'IN_REVIEW' === ( $image['status'] ?? '' ) ? 'IN_REVIEW' : 'APPROVED',
				'url'          => esc_url_raw( (string) ( $image['url'] ?? '' ) ),
				'thumbnailUrl' => esc_url_raw( (string) ( $image['thumbnail_url'] ?? '' ) ),
			);

			if ( ! empty( $image['is_primary'] ) ) {
				array_unshift( $mapped, $row );
			} else {
				$mapped[] = $row;
			}
		}

		return $mapped;
	}

	/**
	 * Lay a block's request body over the payment as PayPal holds it.
	 *
	 * A PUT replaces the whole payment, so a key the block does not model is lost
	 * unless it is carried over from a GET. Owned keys are last-write-wins: set when
	 * the body has them, dropped when it does not, since leaving one out is how a PUT
	 * clears it. Line items merge per index, so a second item PayPal holds survives.
	 *
	 * @since 0.13.0
	 *
	 * @param array $current The payment as a GET returned it.
	 * @param array $update  The body built from the block.
	 * @return array The body to PUT.
	 */
	public static function merge_into_resource( array $current, array $update ) {
		$merged = array_diff_key(
			$current,
			array_flip( self::READ_ONLY_RESOURCE_KEYS ),
			array_flip( self::OWNED_RESOURCE_KEYS )
		);

		$current_items = isset( $current['line_items'] ) && is_array( $current['line_items'] )
			? $current['line_items']
			: array();

		foreach ( $update as $key => $value ) {
			if ( 'line_items' === $key ) {
				continue;
			}
			$merged[ $key ] = $value;
		}

		if ( isset( $update['line_items'] ) && is_array( $update['line_items'] ) ) {
			$merged['line_items'] = $current_items;
			foreach ( $update['line_items'] as $index => $item ) {
				$current_item = isset( $current_items[ $index ] ) && is_array( $current_items[ $index ] )
					? $current_items[ $index ]
					: array();

				$merged['line_items'][ $index ] = array_merge(
					array_diff_key( $current_item, array_flip( self::OWNED_LINE_ITEM_KEYS ) ),
					$item
				);
			}
		}

		return $merged;
	}

	/**
	 * Extract the PayPal SDK URL from a payment's stacked code snippet.
	 *
	 * PayPal returns a snippet per framework; the HTML one has a plain `<script src="…">`.
	 * The URL includes the merchant's client-id and currency, so it has to be read back.
	 *
	 * @param array $response The payment resource from the API.
	 * @return string The sanitized SDK URL, or '' when there is none.
	 */
	private static function extract_script_src( array $response ) {
		$snippets = $response['code_snippets']['stacked'] ?? null;
		if ( ! is_array( $snippets ) ) {
			return '';
		}

		foreach ( $snippets as $snippet ) {
			if ( ! is_array( $snippet ) || 'HTML' !== ( $snippet['framework'] ?? '' ) ) {
				continue;
			}

			// Match on the script tag: the first `src=` in PayPal's snippet may belong
			// to something else.
			if ( ! preg_match( '/<script[^>]+src=[\'"]([^\'"]+)[\'"]/i', (string) ( $snippet['head'] ?? '' ), $matches ) ) {
				continue;
			}

			$url = PayPal_Payment_Buttons::sanitize_paypal_script_url(
				html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' )
			);

			return false === $url ? '' : $url;
		}

		return '';
	}

	/**
	 * Validate block attributes before sending to the PayPal API.
	 *
	 * Checks required fields, format constraints, and business rules.
	 * Returns WP_Error on failure with specific error codes for each validation issue.
	 *
	 * @param array $attributes Block attributes to validate.
	 * @return true|WP_Error True if valid, WP_Error with details on failure.
	 */
	public static function validate_attributes( array $attributes ) {
		// trim() throws on an array, so only a string counts as a name.
		$product_name = is_string( $attributes['productName'] ?? null ) ? $attributes['productName'] : '';

		// Required: product name (reject empty and whitespace-only).
		if ( empty( $product_name ) || '' === trim( $product_name ) ) {
			return new WP_Error(
				'missing_product_name',
				__( 'Product name is required.', 'jetpack-paypal-payments' ),
				array( 'status' => 400 )
			);
		}

		if ( mb_strlen( sanitize_text_field( $product_name ) ) > self::MAX_NAME_LENGTH ) {
			return new WP_Error(
				'product_name_too_long',
				/* translators: %d: maximum allowed characters */
				sprintf( __( 'Product name must be %d characters or fewer.', 'jetpack-paypal-payments' ), self::MAX_NAME_LENGTH ),
				array( 'status' => 400 )
			);
		}

		// Anything sanitize_variants() would drop must be rejected here instead,
		// or the pricing checks below run against options PayPal never receives.
		if ( ! empty( $attributes['variantsEnabled'] ) && ! empty( $attributes['variants']['dimensions'] ) ) {
			$variant_structure_error = self::validate_variant_structure( $attributes['variants'] );
			if ( is_wp_error( $variant_structure_error ) ) {
				return $variant_structure_error;
			}
		}

		// Required: price — unless the product options carry their own prices,
		// in which case PayPal takes the amount from the options instead.
		$uses_variant_pricing = ! empty( $attributes['variantsEnabled'] )
			&& self::variants_have_pricing( $attributes['variants'] ?? null );

		$has_price = isset( $attributes['price'] ) && '' !== $attributes['price'];

		if ( ! $has_price && ! $uses_variant_pricing ) {
			return new WP_Error(
				'missing_price',
				__( 'Price is required.', 'jetpack-paypal-payments' ),
				array( 'status' => 400 )
			);
		}

		// The currency decides how many decimals a price may carry, so the
		// price checks need it before it is itself validated below.
		$currency = strtoupper( sanitize_text_field( (string) ( $attributes['currencyCode'] ?? 'USD' ) ) );

		if ( $has_price && ! self::is_valid_price( $attributes['price'], $currency ) ) {
			return new WP_Error(
				'invalid_price',
				self::get_invalid_price_message( $currency ),
				array( 'status' => 400 )
			);
		}

		if ( $uses_variant_pricing ) {
			$variant_price_error = self::validate_variant_pricing( $attributes['variants'], $currency );
			if ( is_wp_error( $variant_price_error ) ) {
				return $variant_price_error;
			}
		}

		// Required: currency code.
		if ( ! in_array( $currency, self::SUPPORTED_CURRENCIES, true ) ) {
			return new WP_Error(
				'invalid_currency',
				__( 'Unsupported currency code.', 'jetpack-paypal-payments' ),
				array( 'status' => 400 )
			);
		}

		// Optional: description length.
		if ( ! empty( $attributes['productDescription'] ) ) {
			// Count it as the merchant wrote it - sanitize_text_field() collapses
			// newlines, so a long description measures short.
			$description = sanitize_textarea_field( $attributes['productDescription'] );
			if ( mb_strlen( $description ) > self::MAX_DESCRIPTION_LENGTH ) {
				return new WP_Error(
					'description_too_long',
					/* translators: %d: maximum allowed characters */
					sprintf( __( 'Description must be %d characters or fewer.', 'jetpack-paypal-payments' ), self::MAX_DESCRIPTION_LENGTH ),
					array( 'status' => 400 )
				);
			}
		}

		// Optional: product id length.
		if ( ! empty( $attributes['productId'] ) ) {
			$product_id = sanitize_text_field( $attributes['productId'] );
			if ( mb_strlen( $product_id ) > self::MAX_PRODUCT_ID_LENGTH ) {
				return new WP_Error(
					'product_id_too_long',
					/* translators: %d: maximum allowed characters */
					sprintf( __( 'Product ID must be %d characters or fewer.', 'jetpack-paypal-payments' ), self::MAX_PRODUCT_ID_LENGTH ),
					array( 'status' => 400 )
				);
			}
		}

		// Optional: maximum quantity, 1-100. A missing one gets sanitize_line_items()'s default of 10.
		if ( ! empty( $attributes['adjustableQuantity'] ) && isset( $attributes['maxQuantity'] ) ) {
			// Check the raw number, so -5 fails here before the sanitizer's absint() turns it into 5.
			$max_quantity = (int) $attributes['maxQuantity'];
			if ( $max_quantity < 1 ) {
				return new WP_Error(
					'max_quantity_too_low',
					__( 'Maximum quantity must be at least 1.', 'jetpack-paypal-payments' ),
					array( 'status' => 400 )
				);
			}
			if ( $max_quantity > self::MAX_QUANTITY ) {
				return new WP_Error(
					'max_quantity_too_high',
					/* translators: %d: the largest maximum quantity allowed */
					sprintf( __( 'Maximum quantity must be %d or less.', 'jetpack-paypal-payments' ), self::MAX_QUANTITY ),
					array( 'status' => 400 )
				);
			}
		}

		// Optional: customer note label length.
		if ( ! empty( $attributes['customerNotes'] ) && is_array( $attributes['customerNotes'] ) ) {
			foreach ( $attributes['customerNotes'] as $note ) {
				$label = sanitize_text_field( $note['label'] ?? '' );
				if ( mb_strlen( $label ) > self::MAX_CUSTOMER_NOTE_LABEL_LENGTH ) {
					return new WP_Error(
						'customer_note_label_too_long',
						/* translators: %d: maximum allowed characters */
						sprintf( __( 'Customer note label must be %d characters or fewer.', 'jetpack-paypal-payments' ), self::MAX_CUSTOMER_NOTE_LABEL_LENGTH ),
						array( 'status' => 400 )
					);
				}
			}
		}

		// Optional: button text length.
		if ( ! empty( $attributes['buttonText'] ) ) {
			$button_text = sanitize_text_field( $attributes['buttonText'] );
			if ( mb_strlen( $button_text ) > self::MAX_BUTTON_TEXT_LENGTH ) {
				return new WP_Error(
					'button_text_too_long',
					/* translators: %d: maximum allowed characters */
					sprintf( __( 'Button text must be %d characters or fewer.', 'jetpack-paypal-payments' ), self::MAX_BUTTON_TEXT_LENGTH ),
					array( 'status' => 400 )
				);
			}
		}

		// Optional: return URL validation.
		if ( ! empty( $attributes['returnUrl'] ) ) {
			$return_url = esc_url_raw( $attributes['returnUrl'] );
			// wp_http_validate_url() accepts `//example.com`, so check the scheme as well.
			if ( empty( $return_url ) || ! wp_http_validate_url( $return_url ) || ! preg_match( '#^https?://#', $return_url ) ) {
				return new WP_Error(
					'invalid_return_url',
					__( 'Return URL must be a valid URL.', 'jetpack-paypal-payments' ),
					array( 'status' => 400 )
				);
			}
			if ( mb_strlen( $return_url ) > self::MAX_RETURN_URL_LENGTH ) {
				return new WP_Error(
					'return_url_too_long',
					/* translators: %d: maximum allowed characters */
					sprintf( __( 'Return URL must be %d characters or fewer.', 'jetpack-paypal-payments' ), self::MAX_RETURN_URL_LENGTH ),
					array( 'status' => 400 )
				);
			}
		}

		return true;
	}

	/**
	 * Validate a resource ID format (PLB-XXXXXXXXXXXX).
	 *
	 * @param string $resource_id The resource ID to validate.
	 * @return bool True if valid format.
	 */
	public static function is_valid_resource_id( $resource_id ) {
		return (bool) preg_match( '/^PLB-[A-Za-z0-9]+$/', $resource_id );
	}

	/**
	 * Check whether block attributes indicate a V2 API-managed block.
	 *
	 * @param array $attributes Block attributes.
	 * @return bool True if the block is managed via the PayPal API (V2).
	 */
	public static function is_api_managed( array $attributes ) {
		return ! empty( $attributes['isApiManaged'] ) && true === $attributes['isApiManaged'];
	}

	/**
	 * Merge API response attributes into existing block attributes.
	 *
	 * After a create or update API call, merge the response data back
	 * into the block attributes without overwriting frontend-only fields
	 * like buttonText and buttonType.
	 *
	 * @param array $existing_attributes Current block attributes.
	 * @param array $response_attributes Attributes extracted from API response.
	 * @return array Merged attributes.
	 */
	public static function merge_response_attributes( array $existing_attributes, array $response_attributes ) {
		// Frontend-only fields that should not be overwritten by API response.
		$preserve_keys = array( 'buttonText', 'buttonType' );

		$merged = array_merge( $existing_attributes, $response_attributes );

		// Restore preserved frontend-only values.
		foreach ( $preserve_keys as $key ) {
			if ( isset( $existing_attributes[ $key ] ) ) {
				$merged[ $key ] = $existing_attributes[ $key ];
			}
		}

		return $merged;
	}

	/**
	 * Whether PayPal prices a currency without decimals.
	 *
	 * PayPal rejects a decimal amount in these currencies outright rather than
	 * rounding it. The legacy currency table already records which they are.
	 *
	 * @since 0.9.0
	 *
	 * @param string $currency ISO currency code.
	 * @return bool True for JPY, HUF and TWD.
	 */
	public static function is_zero_decimal_currency( $currency ) {
		$currency = strtoupper( (string) $currency );

		return in_array( $currency, self::SUPPORTED_CURRENCIES, true )
			&& isset( \PayPal_Payments_Currencies::CURRENCIES[ $currency ]['decimal'] )
			&& 0 === \PayPal_Payments_Currencies::CURRENCIES[ $currency ]['decimal'];
	}

	/**
	 * The message for a price PayPal would not accept in the given currency.
	 *
	 * @since 0.9.0
	 *
	 * @param string $currency ISO currency code.
	 * @return string Translated message.
	 */
	private static function get_invalid_price_message( $currency ) {
		if ( self::is_zero_decimal_currency( $currency ) ) {
			/* translators: %s: currency code, e.g. JPY */
			return sprintf( __( 'Prices in %s must be whole numbers (e.g., "1500").', 'jetpack-paypal-payments' ), $currency );
		}

		return __( 'Price must be a valid positive number (e.g., "29.99").', 'jetpack-paypal-payments' );
	}

	/**
	 * Validate a price string.
	 *
	 * The price must be a positive number with at most two decimal places, or
	 * a whole number in a currency PayPal prices without decimals. PayPal
	 * requires string format prices like "29.99".
	 *
	 * @param string $price    The price string to validate.
	 * @param string $currency ISO currency code the price is in.
	 * @return bool True if valid.
	 */
	private static function is_valid_price( $price, $currency = 'USD' ) {
		// Must be a string representation of a positive decimal number.
		if ( ! is_string( $price ) && ! is_numeric( $price ) ) {
			return false;
		}

		$price = (string) $price;

		$pattern = self::is_zero_decimal_currency( $currency ) ? '/^\d+$/' : '/^\d+(\.\d{1,2})?$/';
		if ( ! preg_match( $pattern, $price ) ) {
			return false;
		}

		// Must be greater than zero.
		if ( (float) $price <= 0 ) {
			return false;
		}

		return true;
	}

	/**
	 * Find the currency the per-option prices are in.
	 *
	 * @since 0.9.0
	 *
	 * @param array|null $variants Variants structure (block or API shape).
	 * @return string|null The first priced option's currency code, or null when none is priced.
	 */
	private static function get_variant_currency( $variants ) {
		foreach ( ( $variants['dimensions'] ?? array() ) as $dimension ) {
			foreach ( ( $dimension['options'] ?? array() ) as $option ) {
				if ( ! empty( $option['unit_amount']['currency_code'] ) ) {
					return sanitize_text_field( $option['unit_amount']['currency_code'] );
				}
			}
		}

		return null;
	}

	/**
	 * Whether a variants structure carries per-option pricing.
	 *
	 * PayPal rejects a line item that specifies `unit_amount` at both the
	 * product level and the variant level, so the two are mutually exclusive.
	 * Once any option in the primary dimension has its own amount, the
	 * product-level amount must be omitted.
	 *
	 * @since 0.9.0
	 *
	 * @param array|null $variants Variants structure (block or API shape).
	 * @return bool True when at least one option carries its own amount.
	 */
	public static function variants_have_pricing( $variants ) {
		if ( empty( $variants['dimensions'] ) || ! is_array( $variants['dimensions'] ) ) {
			return false;
		}

		foreach ( $variants['dimensions'] as $dimension ) {
			if ( empty( $dimension['primary'] ) || empty( $dimension['options'] ) || ! is_array( $dimension['options'] ) ) {
				continue;
			}

			foreach ( $dimension['options'] as $option ) {
				if ( '' !== trim( (string) ( $option['unit_amount']['value'] ?? '' ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Validate the shape of a variants structure.
	 *
	 * Checks group and option names and counts. validate_variant_pricing() covers the amounts.
	 *
	 * @since 0.9.0
	 *
	 * @param array $variants Variants structure (block or API shape).
	 * @return true|WP_Error True when valid, WP_Error otherwise.
	 */
	private static function validate_variant_structure( array $variants ) {
		$dimensions = $variants['dimensions'] ?? array();

		if ( ! is_array( $dimensions ) || count( $dimensions ) > self::MAX_VARIANT_DIMENSIONS ) {
			return new WP_Error(
				'too_many_variant_dimensions',
				/* translators: %d: maximum number of option groups */
				sprintf( __( 'A product can have at most %d option groups.', 'jetpack-paypal-payments' ), self::MAX_VARIANT_DIMENSIONS ),
				array( 'status' => 400 )
			);
		}

		foreach ( $dimensions as $dimension ) {
			if ( ! is_array( $dimension ) || '' === trim( sanitize_text_field( (string) ( $dimension['name'] ?? '' ) ) ) ) {
				return new WP_Error(
					'missing_variant_name',
					__( 'Every option group needs a name.', 'jetpack-paypal-payments' ),
					array( 'status' => 400 )
				);
			}

			$options = $dimension['options'] ?? array();
			if ( ! is_array( $options ) || count( $options ) > self::MAX_VARIANT_OPTIONS ) {
				return new WP_Error(
					'too_many_variant_options',
					/* translators: %d: maximum number of options per group */
					sprintf( __( 'An option group can have at most %d options.', 'jetpack-paypal-payments' ), self::MAX_VARIANT_OPTIONS ),
					array( 'status' => 400 )
				);
			}

			foreach ( $options as $option ) {
				if ( ! is_array( $option ) || '' === trim( sanitize_text_field( (string) ( $option['label'] ?? '' ) ) ) ) {
					return new WP_Error(
						'missing_variant_label',
						__( 'Every product option needs a label.', 'jetpack-paypal-payments' ),
						array( 'status' => 400 )
					);
				}
			}
		}

		return true;
	}

	/**
	 * Validate per-option pricing.
	 *
	 * Per-option prices replace the product-level price, so they are
	 * all-or-nothing: every option in the primary dimension must carry a
	 * valid amount once any of them does.
	 *
	 * @since 0.9.0
	 *
	 * @param array|null $variants Variants structure (block or API shape).
	 * @param string     $currency ISO currency code the option prices are in.
	 * @return true|WP_Error True when valid, WP_Error otherwise.
	 */
	private static function validate_variant_pricing( $variants, $currency = 'USD' ) {
		foreach ( ( $variants['dimensions'] ?? array() ) as $dimension ) {
			if ( empty( $dimension['primary'] ) ) {
				continue;
			}

			foreach ( ( $dimension['options'] ?? array() ) as $option ) {
				$value = trim( (string) ( $option['unit_amount']['value'] ?? '' ) );

				if ( '' === $value ) {
					return new WP_Error(
						'missing_variant_price',
						__( 'Every product option must have a price when any option in the group has one.', 'jetpack-paypal-payments' ),
						array( 'status' => 400 )
					);
				}

				if ( ! self::is_valid_price( $value, $currency ) ) {
					if ( self::is_zero_decimal_currency( $currency ) ) {
						/* translators: %s: currency code, e.g. JPY */
						$message = sprintf( __( 'Product option prices in %s must be whole numbers (e.g., "1500").', 'jetpack-paypal-payments' ), $currency );
					} else {
						$message = __( 'Product option prices must be valid positive numbers (e.g., "29.99").', 'jetpack-paypal-payments' );
					}

					return new WP_Error( 'invalid_variant_price', $message, array( 'status' => 400 ) );
				}
			}
		}

		return true;
	}

	/**
	 * Sanitize and validate a variants structure for the PayPal API.
	 *
	 * Enforces: max 5 dimensions, max 10 options per dimension,
	 * only the primary dimension may have per-option pricing.
	 *
	 * @param array $variants Raw variants from block attributes.
	 * @return array Sanitized variants ready for the API.
	 */
	private static function sanitize_variants( array $variants ) {
		if ( empty( $variants['dimensions'] ) || ! is_array( $variants['dimensions'] ) ) {
			return array( 'dimensions' => array() );
		}

		$sanitized_dimensions = array();
		$count                = 0;

		foreach ( $variants['dimensions'] as $dimension ) {
			if ( ++$count > self::MAX_VARIANT_DIMENSIONS ) {
				break;
			}

			$dim = array(
				'name'    => sanitize_text_field( $dimension['name'] ?? '' ),
				'primary' => ! empty( $dimension['primary'] ),
				'options' => array(),
			);

			if ( empty( $dim['name'] ) ) {
				continue;
			}

			$option_count = 0;
			foreach ( ( $dimension['options'] ?? array() ) as $option ) {
				if ( ++$option_count > self::MAX_VARIANT_OPTIONS ) {
					break;
				}

				$opt = array(
					'label' => sanitize_text_field( $option['label'] ?? '' ),
				);

				if ( empty( $opt['label'] ) ) {
					continue;
				}

				// Only the primary dimension can have per-option pricing, and an
				// empty value is "no price" rather than a price of nothing.
				if ( $dim['primary'] && ! empty( $option['unit_amount'] ) && is_array( $option['unit_amount'] ) ) {
					$value = trim( sanitize_text_field( (string) ( $option['unit_amount']['value'] ?? '' ) ) );
					if ( '' !== $value ) {
						$opt['unit_amount'] = array(
							'currency_code' => sanitize_text_field( $option['unit_amount']['currency_code'] ?? 'USD' ),
							'value'         => $value,
						);
					}
				}

				$dim['options'][] = $opt;
			}

			if ( ! empty( $dim['options'] ) ) {
				$sanitized_dimensions[] = $dim;
			}
		}

		return array( 'dimensions' => $sanitized_dimensions );
	}
}
