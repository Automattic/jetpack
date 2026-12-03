import { createReduxStore, createRegistry, RegistryProvider } from '@wordpress/data';
import ManageConnectionDialog from '..';
import actions from '../../../state/actions';
import controls from '../../../state/controls';
import reducer from '../../../state/reducers';
import selectors from '../../../state/selectors';
import STORE_ID from '../../../state/store-id';
import type { UserConnectionData } from '../../use-connection/types';
import type { JetpackScriptData, SiteData } from '@automattic/jetpack-script-data';
import type { ComponentProps, ComponentType } from 'react';

type Props = ComponentProps< typeof ManageConnectionDialog >;

type SiteHost = SiteData[ 'host' ];

export default {
	title: 'JS Packages/Connection/Manage Connection Dialog',
	component: ManageConnectionDialog,
	decorators: [
		( Story: ComponentType, context: { args: { siteHost?: SiteHost } } ) => {
			// Mock JetpackScriptData for WoA detection
			window.JetpackScriptData = {
				...( window.JetpackScriptData || {} ),
				site: {
					...( window.JetpackScriptData?.site || {} ),
					host: context.args.siteHost || 'unknown',
				} as SiteData,
			} as JetpackScriptData;
			return <Story />;
		},
		// The dialog reads the viewer from the store, so each story gets a registry seeded with its own.
		(
			Story: ComponentType,
			context: { parameters: { userConnectionData?: UserConnectionData } }
		) => {
			const registry = createRegistry();
			registry.register(
				createReduxStore( STORE_ID, {
					reducer,
					actions,
					selectors,
					controls,
					initialState: { userConnectionData: context.parameters.userConnectionData ?? {} },
				} )
			);
			return (
				<RegistryProvider value={ registry }>
					<Story />
				</RegistryProvider>
			);
		},
	],
	parameters: {
		userConnectionData: {
			currentUser: {
				permissions: {
					manage_options: true,
				},
				isConnected: true,
				isMaster: false,
			},
		},
	},
};

const Template = ( args: Props ) => <ManageConnectionDialog { ...args } />;

export const _default = Template.bind( {} );
_default.args = {
	isOpen: true,
	apiNonce: 'test',
	apiRoot: 'https://example.org/wp-json/',
	title: 'Manage your Jetpack connection',
};

export const WoASite = Template.bind( {} );
WoASite.args = {
	..._default.args,
	siteHost: 'woa', // This will set the mock to WoA site
};
WoASite.storyName = 'WoA Site (Disconnect Hidden)';
WoASite.parameters = {
	docs: {
		description: {
			story:
				'On WoA sites, the "Disconnect Jetpack" option is hidden for all users to prevent accidental disconnection.',
		},
	},
};
