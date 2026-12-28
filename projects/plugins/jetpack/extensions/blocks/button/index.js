import { __ } from '@wordpress/i18n';
import getCategoryWithFallbacks from '../../shared/get-category-with-fallbacks';
import lazyEdit from '../../shared/lazy-edit';
import attributes from './attributes';
import icon from './icon';
import save from './save';

const edit = lazyEdit( () => import( './edit' ) );

export const name = 'button';

export const settings = {
	apiVersion: 3,
	title: __( 'Button', 'jetpack' ),
	icon,
	category: getCategoryWithFallbacks( 'design', 'layout' ),
	keywords: [],
	supports: {
		html: false,
		inserter: false,
		align: [ 'left', 'center', 'right' ],
		typography: {
			fontSize: true,
			__experimentalFontFamily: true,
			__experimentalTextTransform: true,
			__experimentalDefaultControls: {
				fontSize: true,
			},
		},
		__experimentalBorder: {
			color: true,
			style: true,
			width: true,
			__experimentalSkipSerialization: true,
			__experimentalDefaultControls: {
				color: true,
				style: true,
				width: true,
			},
		},
	},
	styles: [
		{ name: 'fill', label: __( 'Fill', 'jetpack' ), isDefault: true },
		{ name: 'outline', label: __( 'Outline', 'jetpack' ) },
	],
	selectors: {
		border: '.wp-block-jetpack-button .wp-block-button__link',
	},
	attributes,
	edit,
	save,
	usesContext: [ 'jetpack/parentBlockWidth' ],
};
