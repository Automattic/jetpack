import { Icon } from '@wordpress/icons';
import { SafeShield } from '../../sections/scan/safe-state';
import { getBundledFeatures } from './features-art';
import { TitleBar, Words } from './window-parts';
import './dashboard-art.scss';
import type { ReactElement } from 'react';

/**
 * Header art for the guide's first page: the dashboard, with the site's status lifted out of it.
 *
 * @return The art.
 */
export default function DashboardArt(): ReactElement {
	return (
		<span className="jp-protect-dashboard-art">
			<span className="jp-protect-welcome__window">
				<span className="jp-protect-dashboard-art__summary">
					<TitleBar />
					<Words widths={ [ 37, 25, 37 ] } />
					<Words widths={ [ 25, 37 ] } />
				</span>
				<span className="jp-protect-dashboard-art__features">
					{ getBundledFeatures().map( feature => (
						<span key={ feature.name } className="jp-protect-dashboard-art__feature">
							<Icon icon={ feature.icon } size={ 24 } />
							<Words widths={ [ 25, 25 ] } />
						</span>
					) ) }
				</span>
			</span>
			<span className="jp-protect-welcome__raised">
				<SafeShield justScanned />
			</span>
		</span>
	);
}
