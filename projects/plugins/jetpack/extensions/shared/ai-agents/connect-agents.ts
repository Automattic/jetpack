import { currentUserCan, getAdminUrl } from '@automattic/jetpack-script-data';
import { __ } from '@wordpress/i18n';

export type ConnectAgent = {
	key: string;
	name: string;
	hint: string;
	logo?: string;
};

type WindowWithInitialState = Window & {
	Jetpack_Editor_Initial_State?: { pluginBasePath?: string };
};

/**
 * The agents on the "Connect an external AI agent" page, in its order.
 *
 * @return {ConnectAgent[]} Agents for the logo row.
 */
export function getConnectAgents(): ConnectAgent[] {
	return [
		{
			key: 'chatgpt',
			name: 'ChatGPT',
			hint: __( 'OpenAI’s chat app', 'jetpack' ),
			logo: 'chatgpt.svg',
		},
		{ key: 'claude', name: 'Claude', hint: __( 'App and desktop', 'jetpack' ), logo: 'claude.svg' },
		{
			key: 'claude-code',
			name: 'Claude Code',
			hint: __( 'Copy the terminal command', 'jetpack' ),
			logo: 'claude-code.svg',
		},
		{
			key: 'cursor',
			name: 'Cursor',
			hint: __( 'Copy the chat command', 'jetpack' ),
			logo: 'cursor.svg',
		},
		{
			key: 'vscode',
			name: 'VS Code',
			hint: __( 'Copy the terminal command', 'jetpack' ),
			logo: 'vscode.svg',
		},
		{
			key: 'codex',
			name: 'Codex',
			hint: __( 'Copy the terminal command', 'jetpack' ),
			logo: 'openai.svg',
		},
		{
			key: 'antigravity',
			name: 'Antigravity',
			hint: __( 'Google’s coding agent', 'jetpack' ),
			logo: 'antigravity.svg',
		},
		{
			key: 'mcp',
			name: __( 'Any MCP agent', 'jetpack' ),
			hint: __( 'Copy the server URL', 'jetpack' ),
		},
	];
}

/**
 * URL of an agent logo shipped with the plugin.
 *
 * @param {string} file - File name under images/ai-hub/agents.
 * @return {string} The logo's URL.
 */
export function getAgentLogoUrl( file: string ): string {
	const base = ( window as WindowWithInitialState ).Jetpack_Editor_Initial_State?.pluginBasePath;
	return `${ base ?? '' }/images/ai-hub/agents/${ file }`;
}

/**
 * URL of the "Connect an external AI agent" page, optionally at one agent's tile.
 *
 * @param {string} [agentKey] - Agent to point at.
 * @return {string} The admin URL.
 */
export function getConnectPageUrl( agentKey?: string ): string {
	return getAdminUrl(
		'admin.php?page=jetpack-ai#/mcp' + ( agentKey ? `/connect/${ agentKey }` : '' )
	);
}

/**
 * Whether the current user can open the connect page, which needs `manage_options`.
 *
 * @return {boolean} True for users who can connect an agent.
 */
export function canConnectAgent(): boolean {
	return currentUserCan( 'manage_options' );
}
