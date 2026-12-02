/**
 * Tests for the product image checks made before a file goes to PayPal.
 *
 * @package
 */

import { checkMediaItem } from '../../src/paypal-payment-buttons/utils/images';

describe( 'checkMediaItem', () => {
	it( 'takes a BMP', () => {
		expect(
			checkMediaItem( {
				filename: 'photo.bmp',
				mime: 'image/bmp',
				filesizeInBytes: 1024,
				width: 800,
				height: 600,
			} )
		).toBeNull();
	} );
} );
