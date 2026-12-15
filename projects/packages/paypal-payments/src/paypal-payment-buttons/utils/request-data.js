/**
 * Build the body of a PayPal payment from a block's attributes.
 *
 * @package
 */

import { getImageGroupIndex, toApiImage } from './images';
import { withCurrency, withPrimaryDimension } from './resource-sync';
import { SHIPPING_MODES_WITH_FEE } from './validation';

/**
 * Variants as PayPal reads them: an option image on the primary group only, cut
 * down to its asset id. PayPal rejects an image on any other group.
 *
 * @param {object} variants - Variants with one primary group.
 * @return {object} The variants.
 */
function withApiImages( variants ) {
	const imageGroup = getImageGroupIndex( variants );

	return {
		...variants,
		dimensions: variants.dimensions.map( ( dim, i ) => ( {
			...dim,
			options: ( dim.options || [] ).map( opt => {
				const { images, ...rest } = opt;
				const [ first ] =
					i === imageGroup && Array.isArray( images ) ? images.filter( img => img?.assetId ) : [];
				return first ? { ...rest, images: [ toApiImage( first ) ] } : rest;
			} ),
		} ) ),
	};
}

/**
 * Whether a shipping mode has everything it needs to go out.
 *
 * PROFILE and FREE send their own value. FLAT and QUANTITY need a fee, and '0' is a
 * fee PayPal stores, so the test is for a blank string.
 *
 * @param {string} mode  - PROFILE, QUANTITY, FLAT or FREE.
 * @param {string} value - The fee.
 * @return {boolean} True when the entry can be built.
 */
function hasShippingValue( mode, value ) {
	return ! SHIPPING_MODES_WITH_FEE.includes( mode ) || '' !== ( value ?? '' );
}

/**
 * Build the single `shipping` entry a mode sends.
 *
 * Four modes map onto two PayPal types: PROFILE and FREE share `PREFERENCE`, FLAT
 * and QUANTITY share `FLAT` plus `additional_unit_value`. The mapper reads them back.
 *
 * @param {string} mode       - PROFILE, QUANTITY, FLAT or FREE.
 * @param {string} value      - The fee, or the first-item fee under QUANTITY.
 * @param {string} additional - The per-extra-item fee. QUANTITY only, optional.
 * @return {object} The entry.
 */
function buildShipping( mode, value, additional ) {
	if ( ! SHIPPING_MODES_WITH_FEE.includes( mode ) ) {
		return { type: 'PREFERENCE', value: 'FREE' === mode ? 'FREE_SHIPPING' : 'PROFILE' };
	}

	return {
		type: 'FLAT',
		value,
		...( 'QUANTITY' === mode && '' !== ( additional ?? '' )
			? { additional_unit_value: additional }
			: {} ),
	};
}

/**
 * Build the create/update request body from block attributes.
 *
 * @param {object}  attributes         - Block attributes.
 * @param {boolean} usesVariantPricing - Whether the options group carries its own prices.
 * @return {object} API request data.
 */
export function buildRequestData( attributes, usesVariantPricing ) {
	const {
		format,
		integrationMode,
		productName,
		price,
		currencyCode,
		productDescription,
		productId,
		images,
		returnUrl,
		variantsEnabled,
		variants,
		adjustableQuantity,
		maxQuantity,
		customerNotes,
		taxEnabled,
		taxType,
		taxName,
		taxValue,
		handlingEnabled,
		handlingValue,
		discountEnabled,
		discountType,
		discountValue,
		shippingEnabled,
		shippingMode,
		shippingValue,
		shippingAdditionalValue,
		collectShippingAddress,
	} = attributes;

	// PREFERENCE takes its rate from the merchant's PayPal profile.
	const taxAmount = 'PREFERENCE' === taxType ? 'PROFILE' : taxValue;

	// FLAT is the default the editor and the validator both fall back to.
	const activeShippingMode = shippingMode || 'FLAT';

	// The first image is the primary one. Leaving the key out of a PUT detaches them all.
	const apiImages = ( Array.isArray( images ) ? images : [] )
		.filter( image => image?.assetId )
		.map( ( image, i ) => toApiImage( image, i === 0 ) );

	return {
		type: 'BUY_NOW',
		// Stacked needs BUTTON mode — that is what makes PayPal return code_snippets. Other
		// formats re-send the payment's current mode, so a sibling block sharing the payment
		// leaves it as it is. The mode is stored in its own right rather than inferred from
		// scriptSrc, because an account without the stacked capability still takes BUTTON mode
		// and returns no code_snippets: inferring would let a LINK or QR sibling downgrade such
		// a payment, and only a stacked block's PUT re-reads, so it would stay down.
		// Empty means the block has yet to read one, which is LINK.
		integration_mode: 'STACKED' === format ? 'BUTTON' : integrationMode || 'LINK',
		reusable: 'MULTIPLE',
		line_items: [
			{
				name: productName,
				// PayPal errors with "unit_amount is specified at both product
				// level and variant level" when both are present, so the
				// product-level amount is dropped once options are priced.
				...( usesVariantPricing
					? {}
					: {
							unit_amount: {
								currency_code: currencyCode || 'USD',
								value: price,
							},
						} ),
				...( productDescription ? { description: productDescription } : {} ),
				...( productId?.trim() ? { product_id: productId.trim() } : {} ),
				...( apiImages.length ? { images: apiImages } : {} ),
				...( variantsEnabled && variants
					? {
							variants: withApiImages(
								withPrimaryDimension( withCurrency( variants, currencyCode || 'USD' ) )
							),
						}
					: {} ),
				...( adjustableQuantity && maxQuantity >= 1
					? { adjustable_quantity: { maximum: parseInt( maxQuantity, 10 ) } }
					: {} ),
				...( customerNotes?.length > 0
					? { customer_notes: customerNotes.filter( n => n.label?.trim() ) }
					: {} ),
				...( taxEnabled && '' !== ( taxAmount ?? '' )
					? {
							taxes: [
								{
									// PayPal supplies the label, so the name is
									// its own only when the payment already has
									// one. Sending an empty one would overwrite it.
									...( taxName ? { name: taxName } : {} ),
									type: taxType || 'PERCENTAGE',
									value: taxAmount,
								},
							],
						}
					: {} ),
				// FLAT is the only type PayPal takes here, and '0' is a fee it stores.
				...( handlingEnabled && '' !== ( handlingValue ?? '' )
					? { handling: [ { type: 'FLAT', value: handlingValue } ] }
					: {} ),
				// The attribute holds PayPal's own type, so it goes out as it stands.
				...( discountEnabled && '' !== ( discountValue ?? '' )
					? { discounts: [ { type: discountType || 'FLAT', value: discountValue } ] }
					: {} ),
				...( shippingEnabled && hasShippingValue( activeShippingMode, shippingValue )
					? {
							shipping: [
								buildShipping( activeShippingMode, shippingValue, shippingAdditionalValue ),
							],
						}
					: {} ),
				// PayPal turns address collection on for a request that omits this, so it goes out
				// every time.
				collect_shipping_address: !! collectShippingAddress,
			},
		],
		...( returnUrl ? { return_url: returnUrl } : {} ),
	};
}
