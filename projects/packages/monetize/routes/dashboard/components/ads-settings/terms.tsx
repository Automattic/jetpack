import getRedirectUrl from '@automattic/jetpack-components/tools/jp-redirect';
import { isSimpleSite } from '@automattic/jetpack-script-data';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Notice, Text } from '@wordpress/ui';
import { useCallback, useState } from 'react';
import { trackClick } from '../../data/tracking';
import { usePayout, useSavePayout } from '../../data/use-wpcom-ads-settings';
import useWpcomConnection from '../../data/use-wpcom-connection';

const trackTermsClick = () => trackClick( 'place_ad_widget' );

/**
 * What turning ads on agrees to.
 *
 * @return The note.
 */
export function AdsTerms() {
	return (
		<Text variant="body-sm" className="jp-monetize-ads__terms">
			{ createInterpolateElement(
				__(
					'By activating ads, you agree to the Automattic Ads <link>Terms of Service</link>, to post only <family>family-friendly content</family>, and not to purchase non-human traffic.',
					'jetpack-monetize'
				),
				{
					link: (
						<Link
							href={ getRedirectUrl( 'wpcom-automattic-ads-tos' ) }
							openInNewTab
							onClick={ trackTermsClick }
						/>
					),
					family: <Link href={ getRedirectUrl( 'wordads-family-safe-sites' ) } openInNewTab />,
				}
			) }
		</Text>
	);
}

/**
 * Says the Ads settings didn't load.
 *
 * @return The notice.
 */
export function AdsLoadError() {
	return (
		<Notice.Root intent="error">
			<Notice.Description>
				{ __( 'The Ads settings could not be loaded.', 'jetpack-monetize' ) }
			</Notice.Description>
		</Notice.Root>
	);
}

/**
 * Why ads didn't turn on, when the terms couldn't be agreed to.
 *
 * @return The notice.
 */
export function AdsTermsError() {
	return (
		<Notice.Root intent="error">
			<Notice.Description>
				{ __(
					'Ads could not be enabled because the Terms of Service could not be accepted. Please try again.',
					'jetpack-monetize'
				) }
			</Notice.Description>
		</Notice.Root>
	);
}

/**
 * Switches ads on or off, first agreeing to the terms, which only WordPress.com records.
 *
 * @param setModuleActive - Saves the Ads switch, resolving to whether it saved.
 * @return The switch, whether the terms are being signed, and whether they couldn't be.
 */
export function useAdsSwitch( setModuleActive: ( active: boolean ) => Promise< boolean > ) {
	const { canUseWpcom } = useWpcomConnection();
	// Simple's switch saves the terms with it.
	const signsTerms = canUseWpcom && ! isSimpleSite();
	const { data: payout, refetch } = usePayout( signsTerms );
	const { mutateAsync: signTerms } = useSavePayout();
	const [ isSigningTerms, setIsSigningTerms ] = useState( false );
	const [ termsError, setTermsError ] = useState( false );
	const tosSigned = payout?.tosSigned;

	const agreeToTerms = useCallback( async () => {
		// Read the details when they haven't loaded, rather than write to an endpoint that failed.
		const signed = tosSigned ?? ( await refetch( { cancelRefetch: false } ) ).data?.tosSigned;
		if ( signed === undefined ) {
			return false;
		}
		return (
			signed ||
			signTerms( { tos: true } ).then(
				() => true,
				() => false
			)
		);
	}, [ tosSigned, refetch, signTerms ] );

	const setActive = useCallback(
		async ( active: boolean ) => {
			setTermsError( false );
			if ( active && signsTerms ) {
				setIsSigningTerms( true );
				const agreed = await agreeToTerms();
				setIsSigningTerms( false );
				if ( ! agreed ) {
					setTermsError( true );
					return false;
				}
			}
			return setModuleActive( active );
		},
		[ signsTerms, agreeToTerms, setModuleActive ]
	);

	return { setActive, isSigningTerms, termsError };
}
