import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import attributes from '../../attributes';
import { Address, hasAddress } from '../../save';

/**
 * Builds the Google Maps link the way it was saved before the address was URL-encoded.
 *
 * @param {object} props            - Block props.
 * @param {object} props.attributes - Block attributes.
 * @return {string} Google Maps URL.
 */
const googleMapsUrl = props => {
	const { address, addressLine2, addressLine3, city, region, postal, country } = props.attributes;
	const addressUrl = address ? `${ address },` : '';
	const addressLine2Url = addressLine2 ? `${ addressLine2 },` : '';
	const addressLine3Url = addressLine3 ? `${ addressLine3 },` : '';
	const cityUrl = city ? `+${ city },` : '';
	let regionUrl = region ? `+${ region },` : '';
	regionUrl = postal ? `${ regionUrl }+${ postal }` : regionUrl;
	const countryUrl = country ? `+${ country }` : '';

	return `https://www.google.com/maps/search/${ addressUrl }${ addressLine2Url }${ addressLine3Url }${ cityUrl }${ regionUrl }${ countryUrl }`.replace(
		' ',
		'+'
	);
};

export default {
	attributes,
	save: props => {
		if ( ! hasAddress( props.attributes ) ) {
			return null;
		}

		const blockProps = useBlockProps.save();

		return (
			<div { ...blockProps }>
				{ props.attributes.linkToGoogleMaps && (
					<a
						href={ googleMapsUrl( props ) }
						target="_blank"
						rel="noopener noreferrer"
						title={ __( 'Open address in Google Maps', 'jetpack' ) }
					>
						<Address { ...props } />
					</a>
				) }
				{ ! props.attributes.linkToGoogleMaps && <Address { ...props } /> }
			</div>
		);
	},
};
