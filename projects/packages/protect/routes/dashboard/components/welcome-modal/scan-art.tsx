import { Icon, check, color, plugins, shield, wordpress } from '@wordpress/icons';
import { TitleBar, Words } from './window-parts';
import './scan-art.scss';
import type { CSSProperties, ReactElement } from 'react';

const SWEEP_SECONDS = 1.8;

// WordPress, plugins and themes, with the icons the threat list uses.
const TARGETS = [
	{ icon: wordpress, title: [ 62 ], details: [ 25, 25 ] },
	{ icon: plugins, title: [ 37 ], details: [ 37, 25 ] },
	{ icon: color, title: [ 37 ], details: [ 25, 37 ] },
];

/**
 * Header art for the guide's Scan page: one sweep down the list that checks off WordPress, plugins and themes.
 *
 * @return The art.
 */
export default function ScanArt(): ReactElement {
	return (
		<span
			className="jp-protect-scan-art"
			style={ { '--jp-protect-sweep': `${ SWEEP_SECONDS }s` } as CSSProperties }
		>
			<span className="jp-protect-welcome__window">
				<TitleBar />
				<span className="jp-protect-scan-art__list">
					<span className="jp-protect-scan-art__sweep" />
					{ TARGETS.map( ( target, i ) => (
						<span
							key={ i }
							className="jp-protect-scan-art__row"
							style={
								{
									// When the sweep reaches the middle of this row.
									'--jp-protect-delay': `${ ( ( i + 0.5 ) / TARGETS.length ) * SWEEP_SECONDS }s`,
								} as CSSProperties
							}
						>
							<span className="jp-protect-scan-art__tile">
								<Icon icon={ target.icon } size={ 20 } />
								<span className="jp-protect-scan-art__check">
									<Icon icon={ check } size={ 16 } />
								</span>
							</span>
							<span className="jp-protect-scan-art__text">
								<Words widths={ target.title } />
								<Words widths={ target.details } />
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
