import JetpackLogo from '@automattic/jetpack-components/jetpack-logo';
import { Icon, plugins } from '@wordpress/icons';
import { SocialLogo } from 'social-logos';
import 'social-logos/colors.css';
import type { Product } from '../types';

const SIZE = 20;

/** Products whose logo is in the social-logos package, with their brand colors. */
const SOCIAL_LOGOS: Partial<
	Record< Product, { icon: React.ComponentProps< typeof SocialLogo >[ 'icon' ]; color: string } >
> = {
	instagram: { icon: 'instagram', color: 'var(--jetpack-social-logo-color-instagram)' },
	messenger: { icon: 'messenger', color: 'var(--jetpack-social-logo-color-facebook)' },
	telegram: { icon: 'telegram', color: 'var(--jetpack-social-logo-color-telegram)' },
	whatsapp: { icon: 'whatsapp', color: 'var(--jetpack-social-logo-color-whatsapp)' },
	woocommerce: { icon: 'woocommerce', color: '#7f54b3' },
	wordpress: { icon: 'wordpress', color: '#2c3338' },
};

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
	const logo = SOCIAL_LOGOS[ product ];
	if ( logo ) {
		return (
			<SocialLogo
				icon={ logo.icon }
				size={ size }
				style={ { color: logo.color, fill: 'currentColor', flex: 'none' } }
				aria-hidden="true"
				focusable="false"
			/>
		);
	}

	switch ( product ) {
		case 'jetpack':
		case 'social':
			return <JetpackLogo showText={ false } height={ size } />;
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
		// The logo Jetpack Forms uses.
		case 'google_drive':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 64 88"
					aria-hidden="true"
					focusable="false"
				>
					<path d="M42 0 64 22 53 24 42 22 40 11Z" fill="#188038" />
					<path
						d="M42 22V0H6C2.685 0 0 2.685 0 6v76c0 3.315 2.685 6 6 6h52c3.315 0 6-2.685 6-6V22Z"
						fill="#34a853"
					/>
					<path
						d="M12 34V63H52V34ZM29.5 58H17v-7h12.5zm0-12H17V39H29.5ZM47 58H34.5V51H47ZM47 46H34.5V39H47Z"
						fill="#fff"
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
		case 'slack':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 122.8 122.8"
					aria-hidden="true"
					focusable="false"
				>
					<path
						fill="#e01e5a"
						d="M25.8 77.6c0 7.1-5.8 12.9-12.9 12.9S0 84.7 0 77.6s5.8-12.9 12.9-12.9h12.9v12.9zm6.5 0c0-7.1 5.8-12.9 12.9-12.9s12.9 5.8 12.9 12.9v32.3c0 7.1-5.8 12.9-12.9 12.9s-12.9-5.8-12.9-12.9V77.6z"
					/>
					<path
						fill="#36c5f0"
						d="M45.2 25.8c-7.1 0-12.9-5.8-12.9-12.9S38.1 0 45.2 0s12.9 5.8 12.9 12.9v12.9H45.2zm0 6.5c7.1 0 12.9 5.8 12.9 12.9s-5.8 12.9-12.9 12.9H12.9C5.8 58.1 0 52.3 0 45.2s5.8-12.9 12.9-12.9h32.3z"
					/>
					<path
						fill="#2eb67d"
						d="M97 45.2c0-7.1 5.8-12.9 12.9-12.9s12.9 5.8 12.9 12.9-5.8 12.9-12.9 12.9H97V45.2zm-6.5 0c0 7.1-5.8 12.9-12.9 12.9s-12.9-5.8-12.9-12.9V12.9C64.7 5.8 70.5 0 77.6 0s12.9 5.8 12.9 12.9v32.3z"
					/>
					<path
						fill="#ecb22e"
						d="M77.6 97c7.1 0 12.9 5.8 12.9 12.9s-5.8 12.9-12.9 12.9-12.9-5.8-12.9-12.9V97h12.9zm0-6.5c-7.1 0-12.9-5.8-12.9-12.9s5.8-12.9 12.9-12.9h32.3c7.1 0 12.9 5.8 12.9 12.9s-5.8 12.9-12.9 12.9H77.6z"
					/>
				</svg>
			);
		case 'twilio':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="10.4" fill="#fff" stroke="#f22f46" strokeWidth="3.2" />
					<circle cx="9" cy="9" r="2.5" fill="#f22f46" />
					<circle cx="9" cy="15" r="2.5" fill="#f22f46" />
					<circle cx="15" cy="9" r="2.5" fill="#f22f46" />
					<circle cx="15" cy="15" r="2.5" fill="#f22f46" />
				</svg>
			);
		case 'activecampaign':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<rect width="24" height="24" rx="5" fill="#004cff" />
					<path
						d="M8 5.5l8.5 6.5L8 18.5M8 10l3.5 2.5"
						fill="none"
						stroke="#fff"
						strokeWidth="2.2"
						strokeLinecap="round"
						strokeLinejoin="round"
					/>
				</svg>
			);
		case 'campaign_monitor':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<rect x="1" y="4" width="22" height="16" rx="2" fill="#7856ff" />
					<path d="M1.5 19.5L22.5 4.5M1.5 4.5L12 12" fill="none" stroke="#fff" strokeWidth="1.8" />
				</svg>
			);
		case 'mailchimp':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 24 24"
					aria-hidden="true"
					focusable="false"
				>
					<circle cx="12" cy="12" r="12" fill="#ffe01b" />
					<path
						d="M7 16.5v-9l5 6 5-6v9"
						fill="none"
						stroke="#241c15"
						strokeWidth="2.2"
						strokeLinecap="round"
						strokeLinejoin="round"
					/>
				</svg>
			);
		case 'mesh':
			return (
				<svg
					width={ size }
					height={ size }
					viewBox="0 0 48 48"
					aria-hidden="true"
					focusable="false"
				>
					<path
						d="M14.1,0 L33.9,0 C38.8,0 40.58,0.51 42.37,1.47 C44.17,2.43 45.57,3.83 46.53,5.63 C47.49,7.42 48,9.2 48,14.1 L48,33.9 C48,38.8 47.49,40.58 46.53,42.37 C45.57,44.17 44.17,45.57 42.37,46.53 C40.58,47.49 38.8,48 33.9,48 L14.1,48 C9.2,48 7.42,47.49 5.63,46.53 C3.83,45.57 2.43,44.17 1.47,42.37 C0.51,40.58 0,38.8 0,33.9 L0,14.1 C0,9.2 0.51,7.42 1.47,5.63 C2.43,3.83 3.83,2.43 5.63,1.47 C7.42,0.51 9.2,0 14.1,0 Z"
						fill="#000"
					/>
					<path
						d="M33.15,12 C37.07,12 40.25,15.2 40.25,19.19 L40.25,31.26 C40.25,33.84 38.29,36 35.82,36 C33.36,36 31.43,33.84 31.43,31.26 L31.43,19.19 C31.43,18.22 32.2,17.44 33.15,17.44 C34.09,17.44 34.86,18.22 34.86,19.19 L34.86,31.26 C34.86,31.98 35.33,32.51 35.82,32.51 C36.32,32.51 36.82,31.98 36.82,31.26 L36.82,19.19 C36.82,17.14 35.18,15.49 33.15,15.49 C31.13,15.49 29.48,17.14 29.48,19.19 L29.48,31.26 C29.48,33.84 27.51,36 25.05,36 C22.58,36 20.66,33.84 20.66,31.26 L20.66,19.19 C20.66,18.22 21.43,17.44 22.37,17.44 C23.32,17.44 24.09,18.22 24.09,19.19 L24.09,31.26 C24.09,31.98 24.55,32.51 25.05,32.51 C25.55,32.51 26.04,31.98 26.04,31.26 L26.04,19.19 C26.04,17.14 24.41,15.49 22.37,15.49 C20.36,15.49 18.7,17.14 18.7,19.19 L18.7,31.26 C18.7,33.84 16.78,36 14.31,36 C11.84,36 9.92,33.84 9.92,31.26 L9.92,19.19 C9.92,18.22 10.69,17.44 11.63,17.44 C12.58,17.44 13.35,18.22 13.35,19.19 L13.35,31.26 C13.35,31.99 13.82,32.51 14.31,32.51 C14.8,32.51 15.27,31.99 15.27,31.26 L15.27,19.19 C15.27,17.14 13.66,15.49 11.63,15.49 C10.31,15.49 9.12,16.19 8.45,17.34 C7.98,18.17 6.93,18.46 6.11,17.97 C5.29,17.49 5.01,16.43 5.48,15.59 C6.74,13.38 9.07,12 11.63,12 C13.78,12 15.69,12.99 16.99,14.51 C18.29,12.99 20.22,12 22.37,12 C24.53,12 26.46,12.98 27.76,14.51 C29.06,12.98 30.99,12 33.15,12 Z"
						fill="#fff"
						stroke="#000"
					/>
				</svg>
			);
		default:
			return (
				<Disc color="#2c3338" size={ size }>
					<Icon icon={ plugins } size={ Math.round( size * 0.75 ) } stroke="#fff" />
				</Disc>
			);
	}
}
