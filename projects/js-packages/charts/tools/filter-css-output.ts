import { type TsdownPlugin } from 'tsdown';

/**
 * Drops either the emitted stylesheets or everything else, so two builds can share `dist`.
 *
 * @param {boolean} keepCss - Keep only `.css` files when true, drop them when false.
 * @return {TsdownPlugin} The tsdown plugin.
 */
export function filterCssOutput( keepCss: boolean ): TsdownPlugin {
	return {
		name: 'filter-css-output',
		generateBundle: {
			order: 'post',
			handler( _options, bundle ) {
				for ( const fileName of Object.keys( bundle ) ) {
					if ( fileName.endsWith( '.css' ) !== keepCss ) {
						delete bundle[ fileName ];
					}
				}
			},
		},
	};
}
