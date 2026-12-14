import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import analytics from 'lib/analytics';
import McpHub from '../index';

jest.mock( 'lib/analytics', () => ( { tracks: { recordEvent: jest.fn() } } ), { virtual: true } );

const mcpAbilities = siteLevelEnabled => ( {
	account: {
		some_tool: { title: 'Some tool', enabled: true, readonly: true },
		write_tool: { title: 'Write tool', enabled: false, readonly: false },
		opt_in_tool: { enabled: false, requires_opt_in: true },
		hidden_tool: { enabled: false, visible: false },
	},
	sites: [ { blog_id: 1, site_level_enabled: siteLevelEnabled } ],
} );

const renderHub = ( { siteLevelEnabled = true } = {} ) =>
	render(
		<McpHub
			mcpAbilities={ mcpAbilities( siteLevelEnabled ) }
			blogId={ 1 }
			savingToolIds={ new Set() }
			onNavigate={ jest.fn() }
			onUpdate={ jest.fn() }
		/>
	);

describe( 'McpHub connect card', () => {
	test( 'summary badge uses the API state for an opt-in tool with no override', () => {
		render(
			<McpHub
				mcpAbilities={ {
					account: {
						read: { readonly: true, enabled: true },
						read_opt_in: { readonly: true, enabled: false, requires_opt_in: true },
					},
					site_level_enabled_default: true,
				} }
				blogId={ 1 }
				savingToolIds={ new Set() }
				onNavigate={ jest.fn() }
				onUpdate={ jest.fn() }
			/>
		);

		expect( screen.getByRole( 'button', { name: /Read/ } ) ).toHaveTextContent( '1 of 2 enabled' );
	} );

	test( 'leads the view, before the access card', () => {
		renderHub();

		const headings = screen
			.getAllByRole( 'heading', { level: 2 } )
			.map( heading => heading.textContent );
		expect( headings ).toEqual( [ 'Connect an external AI agent', 'External AI agent access' ] );
	} );

	test( 'Turn on MCP access saves the same update as the toggle', async () => {
		const onUpdate = jest.fn();
		render(
			<McpHub
				mcpAbilities={ mcpAbilities( false ) }
				blogId={ 1 }
				savingToolIds={ new Set() }
				onNavigate={ jest.fn() }
				onUpdate={ onUpdate }
			/>
		);

		await userEvent.click( screen.getByRole( 'button', { name: 'Turn on MCP access' } ) );

		expect( onUpdate ).toHaveBeenCalledWith( {
			sites: [ { blog_id: 1, site_level_enabled: true, abilities: { some_tool: true } } ],
		} );
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_mcp_enabled_toggled',
			expect.objectContaining( { enabled: true, source: 'connect_notice' } )
		);
	} );

	test( 'the toggle records its own source', async () => {
		analytics.tracks.recordEvent.mockClear();
		const onUpdate = jest.fn();
		render(
			<McpHub
				mcpAbilities={ mcpAbilities( false ) }
				blogId={ 1 }
				savingToolIds={ new Set() }
				onNavigate={ jest.fn() }
				onUpdate={ onUpdate }
			/>
		);

		await userEvent.click( screen.getByRole( 'checkbox', { name: 'Enable MCP access' } ) );

		expect( onUpdate ).toHaveBeenCalledWith( {
			sites: [ { blog_id: 1, site_level_enabled: true, abilities: { some_tool: true } } ],
		} );
		expect( analytics.tracks.recordEvent ).toHaveBeenCalledWith(
			'jetpack_mcp_enabled_toggled',
			expect.objectContaining( { enabled: true, source: 'toggle' } )
		);
	} );
} );
