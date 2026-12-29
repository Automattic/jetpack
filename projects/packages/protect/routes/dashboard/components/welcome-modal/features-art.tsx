import { __ } from '@wordpress/i18n';
import { Icon, key } from '@wordpress/icons';
import shieldFlame from '../../sections/firewall/icon';
import gauge from '../../sections/monitor/icon';
import { TitleBar } from './window-parts';
import './features-art.scss';
import type { CSSProperties, ReactElement } from 'react';

/**
 * The tools that joined Scan in Protect, in the dashboard's card order.
 *
 * @return Icon and name for each.
 */
export const getBundledFeatures = () => [
	{ icon: gauge, name: __( 'Downtime monitoring', 'jetpack-protect-pkg' ) },
	{ icon: shieldFlame, name: __( 'Firewall', 'jetpack-protect-pkg' ) },
	{ icon: key, name: __( 'Login protection', 'jetpack-protect-pkg' ) },
];

/**
 * Header art for the guide's last page: a pointer works down the settings, turning each tool on, once.
 *
 * @return The art.
 */
export default function FeaturesArt(): ReactElement {
	return (
		<span className="jp-protect-features-art">
			<span className="jp-protect-welcome__window">
				<TitleBar />
				<span className="jp-protect-features-art__lifted" />
				{ getBundledFeatures().map( ( feature, i ) => (
					<span
						key={ feature.name }
						className="jp-protect-features-art__row"
						style={ { '--i': i } as CSSProperties }
					>
						<Icon icon={ feature.icon } size={ 24 } />
						<span className="jp-protect-features-art__name">{ feature.name }</span>
						<span className="jp-protect-features-art__switch">
							<span className="jp-protect-features-art__thumb" />
						</span>
					</span>
				) ) }
				<span className="jp-protect-features-art__pointer">
					<svg viewBox="0 0 28 30" width="28" height="30" aria-hidden="true" focusable="false">
						<path d="M4 6Q3.4 2.7 6.4 4.3L23 13.2Q25.8 14.9 22.7 16L16.5 17.8Q15.7 18 15.2 18.8L11.3 24.2Q9.2 27 8.4 23.5Z" />
					</svg>
				</span>
			</span>
		</span>
	);
}
