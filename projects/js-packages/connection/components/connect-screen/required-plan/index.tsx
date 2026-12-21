import { __ } from '@wordpress/i18n';
import {
	getRegistrationErrorCode,
	getRegistrationErrorDisplay,
} from '../../../helpers/get-connect-screen-error-message';
import useProductCheckoutWorkflow from '../../../hooks/use-product-checkout-workflow';
import useConnection from '../../use-connection';
import ConnectScreenRequiredPlanVisual from './visual';
import type { Props } from './types';

/**
 * The Connection Screen Visual component for consumers that require a Plan.
 *
 * @param {Props} props - The properties.
 * @return {import('react').ReactNode} The `ConnectScreenForRequiredPlan` component.
 */
function ConnectScreenRequiredPlan( {
	title = __(
		'Over 5 million WordPress sites are faster and more secure',
		'jetpack-connection-js'
	),
	autoTrigger = false,
	buttonLabel = __( 'Set up Jetpack', 'jetpack-connection-js' ),
	apiRoot,
	apiNonce,
	registrationNonce,
	from,
	redirectUri,
	children,
	priceBefore,
	priceAfter,
	priceDetails,
	pricingIcon,
	pricingTitle,
	pricingCurrencyCode = 'USD',
	wpcomProductSlug,
	siteProductAvailabilityHandler,
	logo,
	rna = false,
}: Props ) {
	const { handleRegisterSite, siteIsRegistering, userIsConnecting, connectError, isOfflineMode } =
		useConnection( {
			registrationNonce,
			redirectUri,
			apiRoot,
			apiNonce,
			autoTrigger,
			from,
		} );

	const productSlug = wpcomProductSlug ? wpcomProductSlug : '';

	const {
		run: handleCheckoutWorkflow,
		hasCheckoutStarted,
		checkoutError,
	} = useProductCheckoutWorkflow( {
		productSlug,
		redirectUrl: redirectUri,
		siteProductAvailabilityHandler,
		from,
	} );

	const displayButtonError = Boolean( connectError || checkoutError );
	const buttonIsLoading = siteIsRegistering || userIsConnecting || hasCheckoutStarted;
	const handleButtonClick = productSlug ? handleCheckoutWorkflow : handleRegisterSite;
	const errorCode = getRegistrationErrorCode( connectError );
	const errorDisplay = getRegistrationErrorDisplay( connectError, isOfflineMode );

	return (
		<ConnectScreenRequiredPlanVisual
			title={ title }
			buttonLabel={ buttonLabel }
			priceBefore={ priceBefore }
			priceAfter={ priceAfter }
			priceDetails={ priceDetails }
			pricingIcon={ pricingIcon }
			pricingTitle={ pricingTitle }
			pricingCurrencyCode={ pricingCurrencyCode }
			handleButtonClick={ handleButtonClick }
			displayButtonError={ displayButtonError }
			errorCode={ errorCode }
			errorDisplay={ errorDisplay }
			buttonIsLoading={ buttonIsLoading }
			logo={ logo }
			isOfflineMode={ isOfflineMode }
			rna={ rna }
		>
			{ children }
		</ConnectScreenRequiredPlanVisual>
	);
}

export default ConnectScreenRequiredPlan;
