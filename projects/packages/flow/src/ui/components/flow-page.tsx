import JetpackFooter from '@automattic/jetpack-components/jetpack-footer';
import JetpackLogo from '@automattic/jetpack-components/jetpack-logo';
import { Page } from '@wordpress/admin-ui';
import { __ } from '@wordpress/i18n';
import { useNavigate } from '@wordpress/route';
import { Stack, Tabs } from '@wordpress/ui';
import type { ReactNode } from 'react';

type Props = {
	/** Which tab is active; the edit and example routes count as the New tab. */
	tab: 'new' | 'flows' | 'log' | 'connections' | 'examples' | 'settings';
	/** Opens another tab; for pages that have to ask first. */
	onNavigate?: ( href: string ) => void;
	actions?: ReactNode;
	children: ReactNode;
};

/** Shared chrome: Jetpack admin header with the tabs, and the Jetpack footer. */
export function FlowPage( { tab, actions, onNavigate, children }: Props ) {
	const navigate = useNavigate();
	const open = onNavigate ?? ( ( href: string ) => navigate( { href } ) );

	return (
		<div className="jp-admin-page">
			<Page
				className="jp-admin-page__page"
				visual={ <JetpackLogo showText={ false } height={ 20 } /> }
				title={ __( 'Flow', 'jetpack-flow-pkg' ) }
				subTitle={ __( 'When this happens, do that.', 'jetpack-flow-pkg' ) }
				actions={ actions }
				showSidebarToggle={ false }
			>
				<Tabs.Root
					value={ tab }
					onValueChange={ ( next: string | null ) => open( next === 'new' ? '/' : `/${ next }` ) }
					className="jetpack-flow-tabs"
					render={ <Stack direction="column" /> }
				>
					<div className="jp-admin-page-tabs jp-admin-page-tabs--minimal">
						<Tabs.List variant="minimal">
							<Tabs.Tab value="new">{ __( 'New', 'jetpack-flow-pkg' ) }</Tabs.Tab>
							<Tabs.Tab value="flows">{ __( 'Flows', 'jetpack-flow-pkg' ) }</Tabs.Tab>
							<Tabs.Tab value="log">{ __( 'Log', 'jetpack-flow-pkg' ) }</Tabs.Tab>
							<Tabs.Tab value="connections">{ __( 'Connections', 'jetpack-flow-pkg' ) }</Tabs.Tab>
							<Tabs.Tab value="examples">{ __( 'Examples', 'jetpack-flow-pkg' ) }</Tabs.Tab>
							<Tabs.Tab value="settings">{ __( 'Settings', 'jetpack-flow-pkg' ) }</Tabs.Tab>
						</Tabs.List>
					</div>
					{ children }
				</Tabs.Root>
				{ tab === 'new' && <JetpackFooter /> }
			</Page>
		</div>
	);
}
