import { getBlockIconProp } from '@automattic/jetpack-shared-extension-utils';
import { __ } from '@wordpress/i18n';
import lazyEdit from '../../../shared/lazy-edit';
import metadata from '../block.json';
import attributes from './attributes';
import save from './save';
import './editor.scss';

const edit = lazyEdit( () => import( './edit' ) );

export const name = 'recipe-steps';
export const title = __( 'Recipe Steps', 'jetpack' );
export const settings = {
	apiVersion: 3,
	title,
	description: __( 'Step by step instructions for the recipe.', 'jetpack' ),
	keywords: [],
	icon: getBlockIconProp( metadata ),
	category: 'widgets',
	attributes,
	edit,
	save,
	parent: [ 'jetpack/recipe' ],
};
