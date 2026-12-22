import { PLACEMENT_JETPACK_SIDEBAR, PLACEMENT_PRE_PUBLISH } from './constants';
import type { JSX, ReactNode } from 'react';

export type JetpackSettingsContentProps = {
	placement: typeof PLACEMENT_JETPACK_SIDEBAR | typeof PLACEMENT_PRE_PUBLISH;
	requireUpgrade: boolean;
	upgradeType: string;
	/** Undefined on plans that do not count requests. */
	requestsLeft?: number;
	showUsagePanel: boolean;
	showFairUsageNotice: boolean;
};

export type CoreSelect = {
	getPostType: ( postTypeName: string ) => {
		viewable?: boolean;
		supports?: {
			title?: boolean;
			thumbnail?: boolean;
			excerpt?: boolean;
			[ key: string ]: boolean | undefined;
		};
	};
};

export interface PanelProps {
	title: string;
	icon?: JSX.Element;
	initialOpen?: boolean;
	name?: string;
	className?: string;
	children: ReactNode;
}
