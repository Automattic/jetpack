import { InnerBlocks, useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import lazyEdit from '../../../shared/lazy-edit';
import PlaceholderSiteIcon from '../placeholder-site-icon.svg';
import { default as deprecated } from './deprecated';
import icon from './icon';
import './editor.scss';

const edit = lazyEdit( () => import( './edit' ) );

export const name = 'blogroll-item';
export const title = __( 'Blogroll Item', 'jetpack' );
export const settings = {
	apiVersion: 3,
	title,
	description: __( 'Blogroll Item', 'jetpack' ),
	icon: {
		src: icon,
	},
	category: 'grow',
	parent: [ 'jetpack/blogroll' ],
	keywords: [],
	supports: {
		// Support for block's alignment (left, center, right, wide, full). When true, it adds block controls to change block’s alignment.
		align: false /* if set to true, the 'align' option below can be used*/,
		// Pick which alignment options to display.
		/*align: [ 'left', 'right', 'full' ],*/
		// Support for wide alignment, that requires additional support in themes.
		alignWide: true,
		// When true, a new field in the block sidebar allows to define an id for the block and a button to copy the direct link.
		anchor: false,
		// When true, a new field in the block sidebar allows to define a custom className for the block’s wrapper.
		customClassName: true,
		// When false, Gutenberg won't add a class like .wp-block-your-block-name to the root element of your saved markup
		className: true,
		// Setting this to false suppress the ability to edit a block’s markup individually. We often set this to false in Jetpack blocks.
		html: false,
		// Passing false hides this block in Gutenberg's visual inserter.
		/*inserter: true,*/
		// When false, user will only be able to insert the block once per post.
		multiple: true,
		// When false, the block won't be available to be converted into a reusable block.
		reusable: true,
		// hide a block from all parts of the user interface so that it can only be inserted programmatically
		inserter: false,
	},
	edit,
	attributes: {
		id: {
			type: 'string',
		},
		name: {
			type: 'string',
		},
		icon: {
			type: 'string',
			default: PlaceholderSiteIcon,
		},
		is_non_wpcom_site: {
			type: 'boolean',
			default: false,
		},
		url: {
			type: 'string',
		},
		description: {
			type: 'string',
		},
		feed_url: {
			type: 'string',
		},
	},
	save: () => {
		const blockProps = useBlockProps.save();

		return (
			<div { ...blockProps }>
				<InnerBlocks.Content />
			</div>
		);
	},
	example: {
		attributes: {
			// @TODO: Add default values for block attributes, for generating the block preview.
		},
	},
	deprecated,
};
