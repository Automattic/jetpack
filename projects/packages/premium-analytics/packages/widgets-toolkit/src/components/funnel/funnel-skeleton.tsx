/**
 * External dependencies
 */
import { Skeleton } from '@jetpack-premium-analytics/externals';
/**
 * Internal dependencies
 */
import { SkeletonRoot } from '../widget-skeleton';
import styles from './funnel-skeleton.module.scss';

/**
 * The steps only arrive with the response, so the skeleton draws the four the
 * store funnels have rather than a count that would jump when the data lands.
 */
const STEP_COUNT = 4;

/**
 * Loading shape for `Funnel`: the headline rate over a row of steps, each a
 * label and share above a bottom-aligned bar.
 *
 * @return The rendered skeleton.
 */
export function FunnelSkeleton() {
	return (
		<SkeletonRoot>
			{ /* Own wrapper: the `:nth-child()` bar heights must not count
			     SkeletonRoot's hidden label. */ }
			<div className={ styles.shape }>
				<Skeleton className={ styles.rate } />
				<div className={ styles.steps }>
					{ Array.from( { length: STEP_COUNT }, ( _, index ) => (
						<div key={ index } className={ styles.step } data-testid="skeleton-funnel-step">
							<div className={ styles.text }>
								<Skeleton className={ styles.label } />
								<Skeleton className={ styles.share } />
							</div>
							<div className={ styles.track }>
								<Skeleton className={ styles.bar } />
							</div>
						</div>
					) ) }
				</div>
			</div>
		</SkeletonRoot>
	);
}
