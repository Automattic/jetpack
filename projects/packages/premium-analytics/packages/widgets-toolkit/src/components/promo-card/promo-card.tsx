/**
 * External dependencies
 */
import {
	Card,
	IconButton,
	Stack,
	Text,
	VisuallyHidden,
} from '@jetpack-premium-analytics/externals';
import { __ } from '@wordpress/i18n';
import { close } from '@wordpress/icons';
import {
	Component,
	lazy,
	Suspense,
	useCallback,
	useEffect,
	useId,
	useMemo,
	useRef,
	useState,
} from 'react';
/**
 * Internal dependencies
 */
import { usePromoDismissal, useTrackEvent } from '../../hooks';
import { PromoCta } from './promo-cta';
import type { PromoRenderProps } from './types';
import type { Promo, PromoPlacement } from '@jetpack-premium-analytics/data';
import type { ComponentType, ReactNode } from 'react';

export type PromoCardProps = {
	promo: Promo;
	resolveModule?: ( id: string ) => Promise< { default: ComponentType< PromoRenderProps > } >;
};

const importPromoModule = ( id: string ) => import( /* webpackIgnore: true */ id );

type PromoModuleBoundaryProps = {
	fallback: ReactNode;
	onFailure: () => void;
	children: ReactNode;
};

// Reports the failure as well as catching it, so the card can take its whole data-only tier back,
// title and all, rather than leave a frame labelled for a module that never drew.
class PromoModuleBoundary extends Component< PromoModuleBoundaryProps, { failed: boolean } > {
	state = { failed: false };

	static getDerivedStateFromError() {
		return { failed: true };
	}

	componentDidCatch() {
		this.props.onFailure();
	}

	render() {
		return this.state.failed ? this.props.fallback : this.props.children;
	}
}

const viewedPlacements = new Set< PromoPlacement >();

/**
 * Forget the placements whose view was recorded this load. Test-only.
 */
export function resetPromoViewsForTesting() {
	viewedPlacements.clear();
}

/**
 * A promo as a card, drawing the payload's own copy and CTA, or the content region the promo's
 * render module draws in their place.
 *
 * @param {PromoCardProps} props               - The component props.
 * @param {Promo}          props.promo         - The promo to draw.
 * @param {Function}       props.resolveModule - Loads the promo's render module; the script module `import()` by default.
 * @return The card, or null once the promo is dismissed.
 */
export function PromoCard( { promo, resolveModule = importPromoModule }: PromoCardProps ) {
	const { slug, placement, dismissible, render_module: renderModule } = promo;
	const { isDismissed, willBeFinal, dismiss } = usePromoDismissal( promo );
	const trackEvent = useTrackEvent();

	const cardRef = useRef< HTMLDivElement >( null );
	const titleId = useId();

	// On its first intersection, not on mount: the Settings card is the last thing on the page, so a
	// view recorded on load would report an impression that nobody had.
	useEffect( () => {
		const card = cardRef.current;

		if ( isDismissed || ! card || viewedPlacements.has( placement ) ) {
			return;
		}

		const observer = new IntersectionObserver( entries => {
			if ( ! entries.some( entry => entry.isIntersecting ) ) {
				return;
			}

			observer.disconnect();

			if ( ! viewedPlacements.has( placement ) ) {
				viewedPlacements.add( placement );
				trackEvent( 'jetpack_premium_analytics_promo_view', { slug, placement } );
			}
		} );

		observer.observe( card );

		return () => observer.disconnect();
	}, [ isDismissed, placement, slug, trackEvent ] );

	const trackClick = useCallback(
		( label: string ) =>
			trackEvent( 'jetpack_premium_analytics_promo_click', { slug, placement, label } ),
		[ trackEvent, slug, placement ]
	);

	const [ moduleFailed, setModuleFailed ] = useState( false );
	const handleModuleFailure = useCallback( () => setModuleFailed( true ), [] );

	const ModuleContent = useMemo(
		() => ( renderModule && ! moduleFailed ? lazy( () => resolveModule( renderModule ) ) : null ),
		[ renderModule, moduleFailed, resolveModule ]
	);

	const handleDismiss = useCallback( () => {
		trackEvent( 'jetpack_premium_analytics_promo_dismiss', {
			slug,
			placement,
			dismissal: willBeFinal ? 'final' : 'snooze',
		} );

		// The close control is inside the card, so unmounting drops focus to `<body>` and the next Tab
		// starts again at the top of the page. The surrounding region catches it instead.
		const region = cardRef.current?.parentElement;

		if ( region ) {
			region.tabIndex = -1;
			region.focus();
			region.addEventListener( 'blur', () => region.removeAttribute( 'tabindex' ), {
				once: true,
			} );
		}

		dismiss();
	}, [ willBeFinal, trackEvent, slug, placement, dismiss ] );

	if ( isDismissed ) {
		return null;
	}

	const promoCopy = (
		<Stack direction="column" gap="md" align="flex-start">
			<Text variant="body-md">{ promo.description }</Text>
			<PromoCta
				href={ promo.cta_url }
				label={ promo.cta_label }
				variant={ promo.cta_variant }
				trackClick={ () => trackClick( 'cta' ) }
			/>
		</Stack>
	);

	return (
		<Card.Root
			ref={ cardRef }
			role="complementary"
			aria-labelledby={ titleId }
			data-testid="promo-card"
		>
			{ /* Keep this the card's first child: Card.Root gives a later one different padding. */ }
			<Card.Header>
				<Stack
					direction="row"
					justify={ ModuleContent ? 'flex-end' : 'space-between' }
					align="center"
					gap="md"
				>
					{ /* Hidden rather than dropped behind a module, so the card keeps its place in the heading outline and its name. */ }
					<Card.Title
						id={ titleId }
						render={ ModuleContent ? <VisuallyHidden render={ <h3 /> } /> : <h3 /> }
					>
						{ promo.title }
					</Card.Title>
					{ dismissible && (
						<IconButton
							icon={ close }
							label={ __( 'Dismiss', 'jetpack-premium-analytics-pkg' ) }
							variant="minimal"
							tone="neutral"
							size="small"
							onClick={ handleDismiss }
						/>
					) }
				</Stack>
			</Card.Header>
			<Card.Content>
				{ ModuleContent ? (
					<PromoModuleBoundary fallback={ promoCopy } onFailure={ handleModuleFailure }>
						<Suspense fallback={ promoCopy }>
							<ModuleContent promo={ promo } trackClick={ trackClick } />
						</Suspense>
					</PromoModuleBoundary>
				) : (
					promoCopy
				) }
			</Card.Content>
		</Card.Root>
	);
}
