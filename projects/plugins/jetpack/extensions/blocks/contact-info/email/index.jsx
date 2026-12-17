import { __, _x } from '@wordpress/i18n';
import { Path, SVG } from '@wordpress/primitives';
import deprecatedV1 from './deprecated/v1';
import edit from './edit';
import save from './save';

const attributes = {
	email: {
		type: 'string',
		default: '',
	},
};

export const name = 'email';

export const settings = {
	apiVersion: 3,
	title: __( 'Email Address', 'jetpack' ),
	description: __(
		'Lets you add an email address with an automatically generated click-to-email link.',
		'jetpack'
	),
	keywords: [
		'e-mail', // not translatable on purpose
		'email', // not translatable on purpose
		_x( 'message', 'block search term', 'jetpack' ),
	],
	icon: (
		<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
			<Path d="M22 6c0-1.1-.9-2-2-2H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6zm-2 0l-8 5-8-5h16zm0 12H4V8l8 5 8-5v10z" />
		</SVG>
	),
	category: 'grow',
	attributes,
	edit,
	save,
	deprecated: [ deprecatedV1 ],
	parent: [ 'jetpack/contact-info' ],
};
