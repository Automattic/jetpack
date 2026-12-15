import HighlightBanner from '@automattic/jetpack-components/highlight-banner';
import { currentUserCan } from '@automattic/jetpack-script-data';
import { __ } from '@wordpress/i18n';
import { Button, ButtonLink, EmptyState } from '@wordpress/ui';
import { MyJetpackRoutes } from '../../../constants';
import { reloadPage } from '../../../utils/reload-page';
import { getMyJetpackRouteUrl } from '../../../utils/route-href';
import featuresStyles from '../../my-jetpack-tab-panel/features/styles.module.scss';
import styles from './style.module.scss';
import type { AriaRole, ReactNode } from 'react';

type EmptyProps = {
	role?: AriaRole;
	heading: string;
	body: string;
	children?: ReactNode;
};

/**
 * The shell the Overview load error is rendered in, matching the Features tab's empty states.
 *
 * @param {EmptyProps} props          - The component props.
 * @param {AriaRole}   props.role     - The state's accessibility role.
 * @param {string}     props.heading  - The state, in one line.
 * @param {string}     props.body     - Why, or what to do about it.
 * @param {ReactNode}  props.children - The way out of this state.
 * @return The rendered component.
 */
function Empty( { role, heading, body, children }: EmptyProps ) {
	return (
		<EmptyState.Root role={ role } className={ styles[ 'empty-state' ] }>
			{ /* h3, not h2: the tab panel restyles every h2 as a page heading. */ }
			<EmptyState.Title render={ <h3 /> }>{ heading }</EmptyState.Title>
			<EmptyState.Description>{ body }</EmptyState.Description>
			{ children && <EmptyState.Actions>{ children }</EmptyState.Actions> }
		</EmptyState.Root>
	);
}

/**
 * Explains an Overview where no feature has a card yet, and points admins to the Features tab.
 *
 * @return The rendered component.
 */
export function OverviewEmptyHint() {
	// The same check that decides whether the Features tab exists.
	const canManage = currentUserCan( 'manage_options' );
	// Bound before the branch, as getActivationStatusLabel() explains.
	const adminBody = __(
		'Turn on Protect or Boost to see your site’s security and speed here.',
		'jetpack-my-jetpack'
	);
	const otherBody = __(
		'An administrator can turn on features like Protect or Boost, and their status will show here.',
		'jetpack-my-jetpack'
	);

	// The Features tab's banner component and class, so the two banners look alike. No close
	// button: dismissing it would leave the Overview blank.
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
		<Empty
			role="alert"
			heading={ __( 'We couldn’t load your features.', 'jetpack-my-jetpack' ) }
			body={ __( 'Refresh the page, or try again in a moment.', 'jetpack-my-jetpack' ) }
		>
			<Button variant="solid" onClick={ reloadPage }>
				{ __( 'Reload', 'jetpack-my-jetpack' ) }
			</Button>
		</Empty>
	);
}
