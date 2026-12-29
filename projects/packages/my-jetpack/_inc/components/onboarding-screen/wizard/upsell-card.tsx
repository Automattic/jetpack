import { getMyJetpackUrl } from '@automattic/jetpack-script-data';
import { __, sprintf } from '@wordpress/i18n';
import { ButtonLink, Card, Stack, Text } from '@wordpress/ui';
import clsx from 'clsx';
import { useCallback, useEffect, useState } from 'react';
import { useAllProducts } from '../../../data/products/use-all-products';
import useBundleOffer from '../../../data/products/use-bundle-offer';
import { getMyJetpackWindowInitialState } from '../../../data/utils/get-my-jetpack-window-state';
import styles from './styles.module.scss';
import { WIZARD_EVENTS } from './telemetry';
import type { useWizardTracks } from './telemetry';
import type { MouseEvent } from 'react';

// Each of these includes Backup, Scan and Anti-spam, so owning any one answers the card's question.
const SECURITY_BUNDLES = [ 'security', 'pro', 'complete' ];

// The products the card's heading names. A host is asked about these, never about bundles.
const HEADLINE_PRODUCTS = [ 'backup', 'protect' ];

/**
 * The bundle the finish screen can offer this site.
 *
 * @return The bundle's slug and name, or null when there is nothing to offer.
 */
function useUpsellOffer(): { slug: string; name: string } | null {
	const { bundleSlug, isResolving } = useBundleOffer( 'security' );
	const { data: products, isError } = useAllProducts();
	const bundle = products[ bundleSlug ];

	if ( isResolving || isError || bundle?.pricingForUi?.available !== true ) {
		return null;
	}

	// A catalog the server could not read leaves the retired Security "available", but with no price.
	if ( bundle.pricingForUi.fullPrice == null ) {
		return null;
	}

	const isPaid = ( slug: string ) => products[ slug ]?.hasPaidPlanForProduct;
	if ( SECURITY_BUNDLES.some( isPaid ) || HEADLINE_PRODUCTS.every( isPaid ) ) {
		return null;
	}

	// For a product, even an empty answer from a host means Jetpack's own plans are not for sale here.
	if (
		getMyJetpackWindowInitialState( 'planUrls' ).purchase !== '' ||
		HEADLINE_PRODUCTS.some( slug => ( products[ slug ]?.hostPurchaseUrl ?? null ) !== null )
	) {
		return null;
	}

	return { slug: bundleSlug, name: bundle.title };
}

/**
 * Requests the products while the user is still on the questions, so the card is ready by the finish screen.
 *
 * @return Nothing to render.
 */
export function WarmUpsell(): null {
	useAllProducts();

	return null;
}

type UpsellCardProps = {
	// The wizard's own recorder: one made here could start a new run id after an exit ended this one.
	track: ReturnType< typeof useWizardTracks >;
	onLeave: ( event: MouseEvent< HTMLElement > ) => void;
	isLeaving: boolean;
};

/**
 * The finish screen's one mention of a paid plan, for a site that can buy it.
 *
 * @param props           - The component props.
 * @param props.track     - Records an event against the finish step.
 * @param props.onLeave   - Records the finish, then follows the link.
 * @param props.isLeaving - Whether an exit is already under way.
 * @return The card, or null when there is nothing to offer.
 */
export function UpsellCard( { track, onLeave, isLeaving }: UpsellCardProps ) {
	const currentOffer = useUpsellOffer();
	// Settled on the first render: a card coming or going later would move the exits under the pointer.
	const [ offer ] = useState( currentOffer );
	const product = offer?.slug;

	useEffect( () => {
		if ( product ) {
			track( WIZARD_EVENTS.upsellView, { product } );
		}
	}, [ product, track ] );

	const handleClick = useCallback(
		( event: MouseEvent< HTMLElement > ) => {
			// The second press of a double click is not another click.
			if ( ! isLeaving && event.detail <= 1 ) {
				track( WIZARD_EVENTS.upsellClick, { product } );
			}
			onLeave( event );
		},
		[ isLeaving, onLeave, product, track ]
	);

	if ( ! offer ) {
		return null;
	}

	return (
		<Card.Root className={ clsx( styles[ 'finish-upsell' ], styles.wave, styles[ 'wave-4' ] ) }>
			<Card.Content>
				<Stack direction="column" align="flex-start" gap="lg">
					<Stack direction="column" gap="xs">
						<Card.Title render={ <h2 /> }>
							{ __( 'Want backups and malware scanning?', 'jetpack-my-jetpack' ) }
						</Card.Title>
						<Text
							variant="body-md"
							render={ <p /> }
							className={ styles[ 'finish-upsell__description' ] }
						>
							{ sprintf(
								/* translators: %s: the name of a Jetpack plan, e.g. "Jetpack Pro". */
								__(
									'%s adds VaultPress Backup, malware scanning and Akismet Anti-spam.',
									'jetpack-my-jetpack'
								),
								offer.name
							) }
						</Text>
					</Stack>
					<ButtonLink
						variant="outline"
						tone="neutral"
						// Not getMyJetpackRouteUrl(): its bare hash would stay on the takeover.
						href={ getMyJetpackUrl( `&p=${ encodeURIComponent( `/add-${ offer.slug }` ) }` ) }
						onClick={ handleClick }
						aria-disabled={ isLeaving || undefined }
					>
						{ sprintf(
							/* translators: %s: the name of a Jetpack plan, e.g. "Jetpack Pro". */
							__( 'See %s', 'jetpack-my-jetpack' ),
							offer.name
						) }
					</ButtonLink>
				</Stack>
			</Card.Content>
		</Card.Root>
	);
}
