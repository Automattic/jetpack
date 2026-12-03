/**
 * External dependencies
 */
import { reportError } from '@jetpack-premium-analytics/error-reporting';
import { Card, Icon, IconButton, Stack, Text } from '@jetpack-premium-analytics/externals';
import { __ } from '@wordpress/i18n';
import { arrowUpRight, close } from '@wordpress/icons';
import {
	Component,
	lazy,
	Suspense,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from 'react';
/**
 * Internal dependencies
 */
import { promoSlotKey, usePromoDismissal, useTrackEvent } from '../../hooks';
import styles from './promo-card.module.scss';
import { PromoCta } from './promo-cta';
import type { PromoRenderProps } from './types';
import type { Promo } from '@jetpack-premium-analytics/data';
import type { ComponentType, ErrorInfo, JSX, ReactNode } from 'react';

export type PromoCardProps = {
	promo: Promo;
	// Pass one stable function: a new one each render starts the import again and never settles.
	resolveModule?: ( id: string ) => Promise< { default: ComponentType< PromoRenderProps > } >;
};

const importPromoModule = ( id: string ) => import( /* webpackIgnore: true */ id );

const reportedLoadFailures = new WeakSet< object >();

const isReportedLoadFailure = ( error: unknown ) =>
	typeof error === 'object' && error !== null && reportedLoadFailures.has( error );

// React rethrows a failed import into the boundary, which would file it as a render crash.
const reportLoadFailure = ( moduleId: string ) => ( error: unknown ) => {
	reportError( error, 'module', { module: moduleId } );

	if ( typeof error === 'object' && error !== null ) {
		reportedLoadFailures.add( error );
	}

	throw error;
};

type PromoModuleBoundaryProps = {
	moduleId: string;
	fallback: ReactNode;
	onFailure: () => void;
	children: ReactNode;
};

class PromoModuleBoundary extends Component< PromoModuleBoundaryProps, { failed: boolean } > {
	state = { failed: false };

	static getDerivedStateFromError() {
		return { failed: true };
	}

	// The fallback hides the failure from the page's own handlers, so it is reported here.
	componentDidCatch( error: unknown, info: ErrorInfo ) {
		if ( ! isReportedLoadFailure( error ) ) {
			reportError( error, 'boundary', {
				componentStack: info.componentStack ?? undefined,
				module: this.props.moduleId,
			} );
		}

		this.props.onFailure();
	}

	render() {
		return this.state.failed ? this.props.fallback : this.props.children;
	}
}

// A promo is registered in PHP, so it names its icon rather than carrying one.
const TITLE_ICONS: Record< string, JSX.Element > = {
	'arrow-up-right': arrowUpRight,
};

const viewedSlots = new Set< string >();

/**
 * Forget the slots whose view was recorded this load. Test-only.
 */
export function resetPromoViewsForTesting() {
	viewedSlots.clear();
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
	const slotKey = promoSlotKey( placement, promo.target );

	// On its first intersection, not on mount: the Settings card is the last thing on the page, so a
	// view recorded on load would report an impression that nobody had.
	useEffect( () => {
		const card = cardRef.current;

		if ( isDismissed || ! card || viewedSlots.has( slotKey ) ) {
			return;
		}

		const observer = new IntersectionObserver( entries => {
			if ( ! entries.some( entry => entry.isIntersecting ) ) {
				return;
			}

			observer.disconnect();

			if ( ! viewedSlots.has( slotKey ) ) {
				viewedSlots.add( slotKey );
				trackEvent( 'jetpack_premium_analytics_promo_view', { slug, placement } );
			}
		} );

		observer.observe( card );

		return () => observer.disconnect();
	}, [ isDismissed, slotKey, placement, slug, trackEvent ] );

	const trackClick = useCallback(
		( label: string ) =>
			trackEvent( 'jetpack_premium_analytics_promo_click', { slug, placement, label } ),
		[ trackEvent, slug, placement ]
	);

	const [ moduleFailed, setModuleFailed ] = useState( false );
	const handleModuleFailure = useCallback( () => setModuleFailed( true ), [] );

	const ModuleContent = useMemo(
		() =>
			renderModule && ! moduleFailed
				? lazy( () => resolveModule( renderModule ).catch( reportLoadFailure( renderModule ) ) )
				: null,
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

	const titleIcon = promo.title_icon ? TITLE_ICONS[ promo.title_icon ] : undefined;

	const title = promo.title ? (
		<Stack direction="row" gap="sm" align="center" className={ styles.title }>
			{ titleIcon && <Icon icon={ titleIcon } size={ 20 } data-testid="promo-card-title-icon" /> }
			<Card.Title render={ <h2 /> }>{ promo.title }</Card.Title>
		</Stack>
	) : null;

	return (
		<Card.Root
			ref={ cardRef }
			role="complementary"
			aria-label={ promo.title || undefined }
			data-testid="promo-card"
		>
			{ /* Keep this the card's first child: Card.Root gives a later one different padding. */ }
			<Card.Header>
				<Stack
					direction="row"
					justify={ title ? 'space-between' : 'flex-end' }
					align="center"
					gap="md"
				>
					{ title }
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
				{ ModuleContent && renderModule ? (
					<PromoModuleBoundary
						moduleId={ renderModule }
						fallback={ promoCopy }
						onFailure={ handleModuleFailure }
					>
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
