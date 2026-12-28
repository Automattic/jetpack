import { getBlockIconProp } from '@automattic/jetpack-shared-extension-utils';
import { __ } from '@wordpress/i18n';
import lazyEdit from '../../../shared/lazy-edit';
import metadata from '../block.json';
import attributes from './attributes';
import save from './save';

const edit = lazyEdit( () => import( './edit' ) );

export const name = 'recipe-ingredient-item';
export const title = __( 'Recipe Ingredient Item', 'jetpack' );
export const settings = {
	apiVersion: 3,
	title,
	description: __( 'A single ingredient associated with a recipe.', 'jetpack' ),
	keywords: [],
	icon: getBlockIconProp( metadata ),
	category: 'widgets',
	attributes,
	edit,
	save,
	parent: [ 'jetpack/recipe' ],
};
