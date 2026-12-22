import type { FC, MouseEvent } from 'react';

type StatusType = 'warning' | 'error' | 'unlock' | 'success' | 'info';

interface ConnectionListItemProps {
	text: string;
	actionText?: string;
	onClick?: ( e: MouseEvent< HTMLButtonElement > ) => void;
	status?: StatusType;
}

export type ConnectionListItemType = FC< ConnectionListItemProps >;

export type ConnectionItemButtonType = FC< {
	actionText: string;
	onClick: ( e: MouseEvent ) => void;
} >;

interface getSiteConnectionLineDataProps {
	isRegistered: boolean;
	hasSiteConnectionBrokenModules: boolean;
	siteIsRegistering: boolean;
	handleConnectSite: ( e: MouseEvent< HTMLButtonElement > ) => void;
	openManageSiteConnectionDialog: ( e: MouseEvent ) => void;
}

export type getSiteConnectionLineDataType = (
	props: getSiteConnectionLineDataProps
) => ConnectionListItemProps;

interface getUserConnectionLineDataProps {
	hasProductsThatRequireUserConnection: boolean;
	hasUserConnectionBrokenModules: boolean;
	isUserConnected: boolean;
	hasConnectedOwner: boolean;
	// The user connection data from the connection package is untyped
	// eslint-disable-next-line @typescript-eslint/no-explicit-any
	userConnectionData: any;
	openManageUserConnectionDialog: ( e: MouseEvent ) => void;
	handleConnectUser: ( e: MouseEvent< HTMLButtonElement > ) => void;
}

export type getUserConnectionLineDataType = (
	props: getUserConnectionLineDataProps
) => ConnectionListItemProps;

interface ConnectionStatusCardProps {
	apiRoot: string;
	apiNonce: string;
	redirectUri?: string;
	title?: string;
	/** Called after the site is disconnected; the connection store already records it. */
	onDisconnected?: () => void;
	/** Called after the viewer unlinks their account, once the card has started refreshing what depends on it. */
	onUnlinked?: () => void;
	connectedPlugins?: {
		name: string;
		slug: string;
	}[];
	connectedSiteId?: number;
}

export type ConnectionStatusCardType = FC< ConnectionStatusCardProps >;
