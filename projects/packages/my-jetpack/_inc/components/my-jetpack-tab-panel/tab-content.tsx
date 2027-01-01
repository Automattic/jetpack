import clsx from 'clsx';
import { getMyJetpackWindowInitialState } from '../../data/utils/get-my-jetpack-window-state';
import { isHeaderControlsEnabled } from '../header-controls/slot';
import { FeaturesContent } from './features/content';
import { FullWidthSeparator } from './full-width-separator';
import { HelpContent } from './help/content';
import { HelpFooter } from './help/footer';
import { OverviewContent } from './overview/content';
import { OverviewFooter } from './overview/footer';
import styles from './styles.module.scss';
import { MyJetpackSection } from './types';
import type { ComponentType, ReactNode } from 'react';

export type TabContentProps = {
	name: MyJetpackSection;
	beforeContent?: ReactNode;
};

const componentMap: Record< MyJetpackSection, ComponentType< { beforeContent?: ReactNode } > > = {
	overview: OverviewContent,
	features: FeaturesContent,
	help: HelpContent,
};

// Footers are full-width white bands: `TabContent` renders them as direct
// children of the full-width tab content (outside the centered
// `.my-jetpack-tab-panel-inner`) so their background can span edge-to-edge,
// while each footer's `.footer-inner` re-centers its content.
const footerMap: Partial< Record< MyJetpackSection, ComponentType > > = {
	overview: OverviewFooter,
	help: HelpFooter,
};

/**
 * The tab content component.
 *
 * @param {TabContentProps} props               - The component props.
 * @param {string}          props.name          - The section to render.
 * @param {ReactNode}       props.beforeContent - Notices shown above the section, inside its padded area so they line up with it.
 *
 * @return The rendered component or null if the tab name is not recognized.
 */
export function TabContent( { name, beforeContent }: TabContentProps ) {
	const ContentComponent = componentMap[ name ];
	// The header's connection control shows the plan and the connection, so the Overview's band would repeat them.
	const dropsOverviewFooter = name === 'overview' && isHeaderControlsEnabled();
	const FooterComponent = dropsOverviewFooter ? undefined : footerMap[ name ];
	const { overviewV1 = false } = getMyJetpackWindowInitialState( 'myJetpackFlags' );
	const noticesBelowWelcome = name === 'overview' && overviewV1;

	if ( ! ContentComponent ) {
		return null;
	}

	return (
		<>
			<div
				className={ clsx( styles[ 'my-jetpack-tab-panel-inner' ], {
					[ styles.overview ]: name === 'overview',
				} ) }
			>
				<div className={ clsx( styles[ 'tab-content-wrapper' ] ) }>
					{ ! noticesBelowWelcome && beforeContent }
					<ContentComponent beforeContent={ noticesBelowWelcome ? beforeContent : undefined } />
				</div>
			</div>
			{ FooterComponent && (
				<>
					<FullWidthSeparator />
					<FooterComponent />
				</>
			) }
		</>
	);
}
