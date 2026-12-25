import JetpackLogo from '@automattic/jetpack-components/jetpack-logo';
import { Icon, plugins, wordpress } from '@wordpress/icons';
import type { Product } from '../types';

const SIZE = 20;

const Disc = ( {
	color,
	size,
	children,
}: {
	color: string;
	size: number;
	children: React.ReactNode;
} ) => (
	<span
		aria-hidden="true"
		className="jetpack-flow-disc"
		style={ { background: color, width: size, height: size } }
	>
		{ children }
	</span>
);

/** Brand marks for the products Flow connects. Decorative: the label next to them names the product. */
export function ProductIcon( { product, size = SIZE }: { product: Product; size?: number } ) {
	switch ( product ) {
		case 'jetpack':
			return <JetpackLogo showText={ false } height={ size } />;
		case 'woocommerce':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#7f54b3" />
					<path
						fill="#fff"
						transform="translate(2.4 2.4) scale(.8)"
						d="M5.96 8.48c-.78 0-1.17.37-1.17 1.04s.42 1.05 1.18 1.05h.84v4.01c0 1.13.76 1.8 1.87 1.8.89 0 1.6-.44 2.14-1.45l1.2-2.24v1.9c0 1.12.73 1.79 1.85 1.79.88 0 1.53-.38 2.15-1.45l2.76-4.66c.6-1.02.18-1.79-1.15-1.79-.71 0-1.18.23-1.6 1.01l-1.9 3.57V9.89c0-.95-.45-1.41-1.29-1.41-.66 0-1.19.29-1.59 1.08l-1.79 3.5V9.92c0-1.01-.42-1.44-1.43-1.44H5.96Z"
					/>
				</svg>
			);
		case 'mailpoet':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#ff5301" />
					<path
						fill="none"
						stroke="#fff"
						strokeWidth="2.4"
						strokeLinecap="round"
						strokeLinejoin="round"
						d="M6.5 17V7.5L12 14l5.5-6.5V17"
					/>
				</svg>
			);
		case 'akismet':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#357b49" />
					<path
						fill="#fff"
						fillRule="evenodd"
						d="M12 6 18 18h-2.4l-1.2-2.8H9.6L8.4 18H6L12 6Zm0 4.2-1.5 3.4h3L12 10.2Z"
					/>
				</svg>
			);
		case 'crm':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#069e08" />
					<circle cx="12" cy="9.2" r="3.2" fill="#fff" />
					<path fill="#fff" d="M5.8 18.4c0-3.2 2.8-5.2 6.2-5.2s6.2 2 6.2 5.2z" />
				</svg>
			);
		case 'sensei':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#43af99" />
					<path fill="#fff" d="M12 5.5L3.5 9.5 12 13.5l6.2-2.9v4.3h1.6V9.5z" />
					<path fill="#fff" d="M7 13.2v2.6c0 1.3 2.2 2.7 5 2.7s5-1.4 5-2.7v-2.6l-5 2.3z" />
				</svg>
			);
		case 'claude':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#d97757" />
					<path
						stroke="#fff"
						strokeWidth="2"
						strokeLinecap="round"
						d="M12 4.5v15M4.5 12h15M6.7 6.7l10.6 10.6M17.3 6.7L6.7 17.3"
					/>
				</svg>
			);
		case 'google-ai':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#4285f4" />
					<path
						fill="#fff"
						d="M12 3.5c.5 4.6 3.9 8 8.5 8.5-4.6.5-8 3.9-8.5 8.5-.5-4.6-3.9-8-8.5-8.5C8.1 11.5 11.5 8.1 12 3.5z"
					/>
				</svg>
			);
		case 'openai':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#1e1e1e" />
					<path
						fill="none"
						stroke="#fff"
						strokeWidth="1.6"
						strokeLinejoin="round"
						d="M12 4.8l6.2 3.6v7.2L12 19.2l-6.2-3.6V8.4zM12 4.8v7.2m0 0l6.2 3.6M12 12l-6.2 3.6"
					/>
				</svg>
			);
		case 'messenger':
			// This logo and the next two are from the social-logos package, in their brand colors.
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<path
						fill="#0866ff"
						d="M12.026.375C5.462.375.375 5.172.375 11.652c0 3.389 1.393 6.318 3.66 8.341.391.352.311.556.377 2.73a.934.934 0 0 0 1.307.823c2.48-1.092 2.512-1.178 2.933-1.064 7.185 1.977 14.973-2.621 14.973-10.83 0-6.48-5.035-11.277-11.599-11.277m6.996 8.678L15.6 14.47a1.75 1.75 0 0 1-2.527.465l-2.723-2.038a.7.7 0 0 0-.844 0l-3.674 2.786c-.49.372-1.133-.216-.802-.735l3.422-5.417a1.75 1.75 0 0 1 2.527-.465l2.722 2.037a.7.7 0 0 0 .844 0L18.22 8.32c.489-.374 1.132.213.801.732"
					/>
				</svg>
			);
		case 'telegram':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="2 2 20 20"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="9.5" fill="#fff" />
					<path
						fill="#08c"
						d="M12,2C6.477,2,2,6.477,2,12s4.477,10,10,10s10-4.477,10-10S17.523,2,12,2zM15.08,16.757c0,0-0.25,0.625-0.936,0.325l-2.541-1.949l0,0l-1.63,1.486c0,0-0.127,0.096-0.266,0.036c0,0-0.12-0.011-0.27-0.486c-0.15-0.475-0.911-2.972-0.911-2.972L6,12.349c0,0-0.387-0.137-0.425-0.438c-0.037-0.3,0.437-0.462,0.437-0.462l10.03-3.934c0,0,0.824-0.362,0.824,0.238L15.08,16.757z"
					/>
				</svg>
			);
		case 'whatsapp':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="2 2 20 20"
					aria-hidden="true"
					focusable="false"
				>
					<path
						fill="#43d854"
						d="M2.048,22l1.406-5.136c-0.867-1.503-1.324-3.208-1.323-4.955C2.133,6.446,6.579,2,12.042,2c2.651,0.001,5.14,1.033,7.011,2.906c1.871,1.873,2.901,4.363,2.9,7.011c-0.002,5.464-4.448,9.91-9.91,9.91c0,0,0,0,0,0h-0.004c-1.659-0.001-3.288-0.417-4.736-1.206L2.048,22zM7.545,18.828l0.301,0.179c1.265,0.751,2.714,1.148,4.193,1.148h0.003c4.54,0,8.235-3.695,8.237-8.237c0.001-2.201-0.855-4.271-2.41-5.828c-1.555-1.557-3.623-2.415-5.824-2.416c-4.544,0-8.239,3.695-8.241,8.237c-0.001,1.556,0.435,3.072,1.259,4.384l0.196,0.312l-0.832,3.04L7.545,18.828zM17.035,14.274c-0.062-0.103-0.227-0.165-0.475-0.289c-0.248-0.124-1.465-0.723-1.692-0.806c-0.227-0.083-0.392-0.124-0.557,0.124c-0.165,0.248-0.64,0.806-0.784,0.971c-0.144,0.165-0.289,0.186-0.536,0.062c-0.248-0.124-1.046-0.385-1.991-1.229c-0.736-0.657-1.233-1.468-1.378-1.715c-0.144-0.248-0.015-0.382,0.109-0.505c0.111-0.111,0.248-0.289,0.371-0.434c0.124-0.145,0.165-0.248,0.248-0.413c0.083-0.165,0.041-0.31-0.021-0.434c-0.062-0.124-0.557-1.343-0.763-1.839C9.364,7.284,9.159,7.35,9.007,7.342c-0.144-0.007-0.31-0.009-0.475-0.009c-0.165,0-0.433,0.062-0.66,0.31C7.646,7.891,7.006,8.49,7.006,9.709c0,1.219,0.887,2.396,1.011,2.562c0.124,0.165,1.746,2.666,4.23,3.739c0.591,0.255,1.052,0.408,1.412,0.522c0.593,0.189,1.133,0.162,1.56,0.098c0.476-0.071,1.465-0.599,1.671-1.177C17.096,14.873,17.096,14.378,17.035,14.274z"
					/>
				</svg>
			);
		default:
			return (
				<Disc color="#2c3338" size={ size }>
					{ product?.startsWith( 'other_' ) ? (
						<Icon icon={ plugins } size={ Math.round( size * 0.75 ) } stroke="#fff" />
					) : (
						<Icon icon={ wordpress } size={ Math.round( size * 0.75 ) } fill="#fff" />
					) }
				</Disc>
			);
	}
}
