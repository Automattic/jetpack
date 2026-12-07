import { renderHook } from '@testing-library/react';
import {
	requestExcerptGeneration,
	useExcerptGenerationRequest,
} from '../extend/ai-post-excerpt/request-excerpt';

const mockToggleEditorPanelOpened = jest.fn();
const mockClosePublishSidebar = jest.fn();
let mockIsPanelOpen = false;
let mockIsPublishSidebarOpen = false;

jest.mock( '@wordpress/editor', () => ( { store: 'core/editor' } ) );
jest.mock( '@wordpress/plugins', () => ( { getPlugin: jest.fn() } ) );
jest.mock( '@wordpress/data', () => ( {
	select: () => ( {
		isEditorPanelOpened: () => mockIsPanelOpen,
		isPublishSidebarOpened: () => mockIsPublishSidebarOpen,
	} ),
	dispatch: () => ( {
		toggleEditorPanelOpened: mockToggleEditorPanelOpened,
		closePublishSidebar: mockClosePublishSidebar,
		clearSelectedBlock: jest.fn(),
		openGeneralSidebar: jest.fn(),
	} ),
} ) );

describe( 'excerpt generation requests', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		mockIsPanelOpen = false;
		mockIsPublishSidebarOpen = false;
	} );

	it( 'opens a closed Excerpt panel, and generates once when the panel mounts afterwards', () => {
		const onRequest = jest.fn();

		requestExcerptGeneration();
		expect( mockToggleEditorPanelOpened ).toHaveBeenCalledTimes( 1 );

		const { rerender } = renderHook( () => useExcerptGenerationRequest( onRequest ) );
		rerender();

		expect( onRequest ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'generates in a panel that is already open, without closing it', () => {
		mockIsPanelOpen = true;
		const onRequest = jest.fn();
		renderHook( () => useExcerptGenerationRequest( onRequest ) );

		requestExcerptGeneration();

		expect( mockToggleEditorPanelOpened ).not.toHaveBeenCalled();
		expect( onRequest ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'leaves the publish sidebar first, since it covers the Excerpt panel', () => {
		mockIsPublishSidebarOpen = true;

		requestExcerptGeneration();

		expect( mockClosePublishSidebar ).toHaveBeenCalledTimes( 1 );
	} );
} );
