import { currentUserCan, getAdminUrl } from '@automattic/jetpack-script-data';
import { __ } from '@wordpress/i18n';
import {
	CLAUDE_CODE_COMMAND,
	HELPER_PROMPT,
	MCP_SERVER_NAME,
	MCP_SERVER_URL,
} from '../../../_inc/client/ai/mcp/connect-agents';
import { getPreviewRole } from './preview';

// Opening one of these starts the WordPress.com connector in that app.
const CHATGPT_URL = 'https://wp.me/chatgpt';
const CLAUDE_URL = 'https://wp.me/claude';

const CURSOR_CHAT_COMMAND = '/add-plugin wordpress-com';
const CODEX_COMMAND = `codex mcp add ${ MCP_SERVER_NAME } --url ${ MCP_SERVER_URL }`;
const VSCODE_COMMAND = `code --add-mcp '${ JSON.stringify( {
	name: MCP_SERVER_NAME,
	type: 'http',
	url: MCP_SERVER_URL,
} ) }'`;

export type ConnectAgent = {
	key: string;
	name: string;
	hint: string;
	logo?: string;
	// An agent either opens a page or copies what the user pastes into the agent.
	href?: string;
	copy?: { text: string; notice: string };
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
	const terminalNotice = __( 'Command copied. Run it in your terminal.', 'jetpack' );

	return [
		{
			key: 'chatgpt',
			name: 'ChatGPT',
			hint: __( 'OpenAI’s chat app', 'jetpack' ),
			logo: 'chatgpt.svg',
			href: CHATGPT_URL,
		},
		{
			key: 'claude',
			name: 'Claude',
			hint: __( 'App and desktop', 'jetpack' ),
			logo: 'claude.svg',
			href: CLAUDE_URL,
		},
		{
			key: 'claude-code',
			name: 'Claude Code',
			hint: __( 'Copy the terminal command', 'jetpack' ),
			logo: 'claude-code.svg',
			copy: { text: CLAUDE_CODE_COMMAND, notice: terminalNotice },
		},
		{
			key: 'cursor',
			name: 'Cursor',
			hint: __( 'Copy the chat command', 'jetpack' ),
			logo: 'cursor.svg',
			copy: {
				text: CURSOR_CHAT_COMMAND,
				notice: __( 'Command copied. Paste it into the Cursor chat.', 'jetpack' ),
			},
		},
		{
			key: 'vscode',
			name: 'VS Code',
			hint: __( 'Copy the terminal command', 'jetpack' ),
			logo: 'vscode.svg',
			copy: { text: VSCODE_COMMAND, notice: terminalNotice },
		},
		{
			key: 'codex',
			name: 'Codex',
			hint: __( 'Copy the terminal command', 'jetpack' ),
			logo: 'openai.svg',
			copy: { text: CODEX_COMMAND, notice: terminalNotice },
		},
		{
			key: 'antigravity',
			name: 'Antigravity',
			hint: __( 'Copy the connect prompt', 'jetpack' ),
			logo: 'antigravity.svg',
			copy: {
				text: HELPER_PROMPT,
				notice: __( 'Prompt copied. Paste it into the Antigravity agent chat.', 'jetpack' ),
			},
		},
		{
			key: 'mcp',
			name: __( 'Any MCP agent', 'jetpack' ),
			hint: __( 'Copy the server URL', 'jetpack' ),
			copy: {
				text: MCP_SERVER_URL,
				notice: __( 'Server URL copied. Add it to your agent as an MCP server.', 'jetpack' ),
			},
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
 * URL of the "Connect an external AI agent" page.
 *
 * @return {string} The admin URL.
 */
export function getConnectPageUrl(): string {
	return getAdminUrl( 'admin.php?page=jetpack-ai#/mcp' );
}

/**
 * Whether the current user can open the connect page, which needs `manage_options`.
 *
 * @return {boolean} True for users who can connect an agent.
 */
export function canConnectAgent(): boolean {
	// TEMPORARY, remove before merge: the review switcher can force either role.
	const previewRole = getPreviewRole();
	return previewRole ? previewRole === 'admin' : currentUserCan( 'manage_options' );
}
