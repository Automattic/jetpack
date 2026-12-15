import HighlightBanner from '@automattic/jetpack-components/highlight-banner';
import { currentUserCan } from '@automattic/jetpack-script-data';
import { __ } from '@wordpress/i18n';
import { Button, ButtonLink, EmptyState } from '@wordpress/ui';
import { MyJetpackRoutes } from '../../../constants';
import { reloadPage } from '../../../utils/reload-page';
import { getMyJetpackRouteUrl } from '../../../utils/route-href';
import featuresStyles from '../../my-jetpack-tab-panel/features/styles.module.scss';
import styles from './style.module.scss';

/**
 * Explains an Overview where no feature has a card yet, and points admins to the Features tab.
 *
 * @return The rendered component.
 */
export function OverviewEmptyHint() {
	// The same check that decides whether the Features tab exists.
	const canManage = currentUserCan( 'manage_options' );
	// Both strings are bound before the ternary: minification folds `c ? __( a ) : __( b )` into one
	// call the i18n check rejects.
	const adminBody = __(
		'Turn on Protect or Boost to see your site’s security and speed here.',
		'jetpack-my-jetpack'
	);
	const otherBody = __(
		'An administrator can turn on features like Protect or Boost, and their status will show here.',
		'jetpack-my-jetpack'
	);

	// The Features tab's banner component and class, so the two banners look alike. No close
	// button: once dismissed, nothing on the Overview would say how to turn features on.
	return (
		<HighlightBanner
			className={ `${ featuresStyles.banner } ${ styles.banner }` }
			title={ __( 'Make this your Jetpack dashboard', 'jetpack-my-jetpack' ) }
			description={ canManage ? adminBody : otherBody }
			actions={
				canManage && (
					<ButtonLink
						variant="solid"
						className="jp-highlight-banner__cta"
						href={ getMyJetpackRouteUrl( MyJetpackRoutes.Features ) }
					>
						{ __( 'Explore features', 'jetpack-my-jetpack' ) }
					</ButtonLink>
				)
			}
		/>
	);
}

/**
 * Shown when the list of the site's products could not be loaded, so the Overview does not look empty.
 *
 * @return The rendered component.
 */
export function OverviewLoadError() {
	return (
		<EmptyState.Root role="alert" className={ styles[ 'empty-state' ] }>
			{ /* h3, not h2: the tab panel restyles every h2 as a page heading. */ }
			<EmptyState.Title render={ <h3 /> }>
				{ __( 'We couldn’t load your features.', 'jetpack-my-jetpack' ) }
			</EmptyState.Title>
			<EmptyState.Description>
				{ __( 'Refresh the page, or try again in a moment.', 'jetpack-my-jetpack' ) }
			</EmptyState.Description>
			<EmptyState.Actions>
				<Button variant="solid" onClick={ reloadPage }>
					{ __( 'Reload', 'jetpack-my-jetpack' ) }
				</Button>
			</EmptyState.Actions>
		</EmptyState.Root>
	);
}
