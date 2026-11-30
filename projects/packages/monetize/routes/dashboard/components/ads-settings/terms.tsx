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
 * @return The switch, and whether the terms are being signed.
 */
export function useAdsSwitch( setModuleActive: ( active: boolean ) => Promise< boolean > ) {
	const simple = isSimpleSite();
	const { canUseWpcom } = useWpcomConnection();
	const payout = usePayout( canUseWpcom );
	const { mutateAsync: signTerms, isPending } = useSavePayout();
	// False until the payout details load, so terms already on file aren't signed again.
	const tosUnsigned = payout.data ? ! payout.data.tosSigned : false;

	const setActive = useCallback(
		async ( active: boolean ) => {
			// Simple's switch saves both at once.
			if ( active && canUseWpcom && tosUnsigned && ! simple ) {
				// On failure, ads still turn on and the payout card records the terms on its next save.
				await signTerms( { tos: true } ).catch( () => undefined );
			}
			return setModuleActive( active );
		},
		[ simple, canUseWpcom, tosUnsigned, signTerms, setModuleActive ]
	);

	return { setActive, isSigningTerms: isPending };
}
