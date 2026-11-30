import getRedirectUrl from '@automattic/jetpack-components/tools/jp-redirect';
import { isSimpleSite } from '@automattic/jetpack-script-data';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Text } from '@wordpress/ui';
import { useCallback } from 'react';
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
 * Switches ads on or off, first agreeing to the terms, which only WordPress.com records.
 *
 * @param setModuleActive - Saves the Ads switch, resolving to whether it saved.
 * @return The switch, whether it can run yet, and whether the terms are being signed.
 */
export function useAdsSwitch( setModuleActive: ( active: boolean ) => Promise< boolean > ) {
	const { canUseWpcom } = useWpcomConnection();
	// Simple's switch saves the terms with it.
	const signsTerms = canUseWpcom && ! isSimpleSite();
	const payout = usePayout( signsTerms );
	const { mutateAsync: signTerms, isPending } = useSavePayout();
	// Signed terms aren't signed again; when the details can't load, sign to be sure.
	const tosUnsigned = payout.data ? ! payout.data.tosSigned : payout.isError;

	const setActive = useCallback(
		async ( active: boolean ) => {
			if ( active && signsTerms && tosUnsigned ) {
				// On failure, ads still turn on and the payout card records the terms on its next save.
				await signTerms( { tos: true } ).catch( () => undefined );
			}
			return setModuleActive( active );
		},
		[ signsTerms, tosUnsigned, signTerms, setModuleActive ]
	);

	return {
		setActive,
		// Until the payout details settle, turning ads on can't tell whether to sign.
		isReady: ! signsTerms || payout.isFetched,
		isSigningTerms: isPending,
	};
}
