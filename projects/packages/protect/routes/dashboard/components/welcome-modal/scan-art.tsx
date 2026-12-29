import { __ } from '@wordpress/i18n';
import { Icon, check, color, plugins, shield, wordpress } from '@wordpress/icons';
import { TitleBar, Words } from './window-parts';
import './scan-art.scss';
import type { CSSProperties, ReactElement } from 'react';

const SWEEP_SECONDS = 1.8;

/**
 * What a scan checks, with the icons the threat list uses.
 *
 * @return Icon, label and placeholder details per scanned thing.
 */
const getTargets = () => [
	// "WordPress" is a product name and is not translated.
	{ icon: wordpress, label: 'WordPress', words: [ 25 ] },
	{ icon: plugins, label: __( 'Plugins', 'jetpack-protect-pkg' ), words: [ 37, 25 ] },
	{ icon: color, label: __( 'Themes', 'jetpack-protect-pkg' ), words: [ 25, 37 ] },
];

/**
 * Header art for the guide's Scan page: one sweep down the list that checks off WordPress, plugins and themes.
 *
 * @return The art.
 */
export default function ScanArt(): ReactElement {
	const targets = getTargets();

	return (
		<span
			className="jp-protect-scan-art"
			style={ { '--jp-protect-sweep': `${ SWEEP_SECONDS }s` } as CSSProperties }
		>
			<span className="jp-protect-welcome__window">
				<TitleBar />
				<span className="jp-protect-scan-art__list">
					<span className="jp-protect-scan-art__sweep" />
					{ targets.map( ( target, i ) => (
						<span
							key={ target.label }
							className="jp-protect-scan-art__row"
							style={
								{
									// When the sweep reaches the middle of this row.
									'--jp-protect-delay': `${ ( ( i + 0.5 ) / targets.length ) * SWEEP_SECONDS }s`,
								} as CSSProperties
							}
						>
							<span className="jp-protect-scan-art__tile">
								<Icon icon={ target.icon } size={ 20 } />
								<span className="jp-protect-scan-art__check">
									<Icon icon={ check } size={ 16 } />
								</span>
							</span>
							<span className="jp-protect-scan-art__label">
								{ target.label }
								<Words widths={ target.words } />
							</span>
						</span>
					) ) }
				</span>
			</span>
			<span className="jp-protect-welcome__raised">
				<Icon icon={ shield } className="jp-protect-scan-art__shield" />
				<span className="jp-protect-scan-art__bar">
					<span className="jp-protect-scan-art__progress" />
				</span>
			</span>
		</span>
	);
}
