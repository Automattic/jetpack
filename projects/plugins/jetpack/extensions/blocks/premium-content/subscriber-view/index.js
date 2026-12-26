import { __ } from '@wordpress/i18n';
import lazyEdit from '../../../shared/lazy-edit';
import icon from '../_inc/icon.jsx';
import deprecated from './deprecated';
import save from './save';

const edit = lazyEdit( () => import( './edit' ) );

const name = 'premium-content/subscriber-view';
const settings = {
	apiVersion: 3,
	title: __( 'Subscriber View', 'jetpack' ),
	description: __( 'The container for all content shown to subscribers.', 'jetpack' ),
	icon,
	category: 'grow',
	attributes: {},
	edit,
	save,
	parent: [ 'premium-content/container' ],
	supports: {
		inserter: false,
		html: false,
	},
	deprecated,
};

export { name, settings };
