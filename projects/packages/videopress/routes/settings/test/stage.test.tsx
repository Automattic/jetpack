import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useFreeTier } from '../../../src/dashboard/hooks/use-free-tier';
import { useVideoPressUpgrade } from '../../../src/dashboard/hooks/use-videopress-upgrade';
import { stage as Stage } from '../stage';
import type { FreeTierState } from '../../../src/dashboard/hooks/use-free-tier';
import type { QueryClient } from '@tanstack/react-query';
import type { ReactNode } from 'react';

// Declared here (and not only inside test-utils/mock-api-fetch) because this
// file imports hook modules BEFORE the test-utils helper: jest.mock calls
// in this file are hoisted above all imports, so the hook modules resolve the
// mocked module instead of capturing the real one first.
jest.mock( '../../../src/dashboard/hooks/use-available-license-count', () => ( {
	useAvailableLicenseCount: () => 0,
} ) );

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

jest.mock( '@wordpress/route', () => ( {
	__esModule: true,
	useNavigate: jest.fn( () => jest.fn() ),
	// DashboardLayout mounts the onboarding modal, which reads the route's
	// search params for its `welcome=1` review affordance.
	useSearch: jest.fn( () => ( {} ) ),
} ) );

// The AdminPage chrome needs the full admin shell; reduce it to the slots the
// tests interact with (actions, body).
jest.mock( '@automattic/jetpack-components/admin-page', () => ( {
	__esModule: true,
	default: ( { actions, children }: { actions?: ReactNode; children?: ReactNode } ) => (
		<div>
			<div>{ actions }</div>
			{ children }
		</div>
	),
} ) );

jest.mock( '../../../src/dashboard/components/dashboard-layout', () => ( {
	__esModule: true,
	default: ( { actions, children }: { actions?: ReactNode; children?: ReactNode } ) => (
		<div>
			<div>{ actions }</div>
			{ children }
		</div>
	),
} ) );

const mockErrorNotice = jest.fn();
jest.mock( '@wordpress/notices', () => ( { store: 'core/notices' } ) );
jest.mock( '@wordpress/data', () => ( {
	combineReducers: jest.fn( reducers => reducers ),
	createReduxStore: jest.fn( () => ( { name: 'mock-store' } ) ),
	createSelector: jest.fn( selector => selector ),
	keyedReducer: jest.fn( ( _key, reducer ) => reducer ),
	register: jest.fn(),
	select: jest.fn( () => ( {} ) ),
	dispatch: jest.fn( () => ( {} ) ),
	useSelect: jest.fn( () => ( {} ) ),
	useRegistry: jest.fn( () => ( { select: jest.fn(), dispatch: jest.fn() } ) ),
	useDispatch: () => ( {
		createErrorNotice: mockErrorNotice,
	} ),
} ) );

// The stage's own QueryClientWrapper carries the window-singleton client and
// the connection gate; swap in a per-test client so cache state can't leak
// between tests and the gate's fetches stay out of the way.
let mockTestClient: QueryClient;
jest.mock( '../../../src/dashboard/components/query-client-wrapper', () => {
	const { QueryClientProvider } = jest.requireActual( '@tanstack/react-query' );
	return {
		__esModule: true,
		default: ( { children }: { children: ReactNode } ) => (
			<QueryClientProvider client={ mockTestClient }>{ children }</QueryClientProvider>
		),
	};
} );

// The settings form's data layer is covered by use-settings.test.ts; here it
// only needs to render, so pin it to a settled, server-uncontrolled state.
const mockMutate = jest.fn();
jest.mock( '../../../src/dashboard/hooks/use-settings', () => ( {
	isPrivateForSiteServerControlled: () => false,
	useSettings: () => ( {
		data: {
			videoPressVideosPrivateForSite: false,
			videoPressAutoSubtitlesDisabled: false,
			videoPressPlayerPreloadDisabled: false,
			videoPressInlinePlayerEnabled: false,
			videoPressShareMenuDisabled: false,
		},
		isLoading: false,
	} ),
	useUpdateSettings: () => ( { mutate: mockMutate, isPending: false } ),
} ) );

// Free-tier state is what the tests steer; the notice's checkout wiring is
// covered by the FreeTierNotice component tests.
jest.mock( '../../../src/dashboard/hooks/use-free-tier', () => ( {
	useFreeTier: jest.fn(),
} ) );
jest.mock( '../../../src/dashboard/hooks/use-videopress-upgrade', () => ( {
	useVideoPressUpgrade: jest.fn( () => jest.fn() ),
} ) );

const mockedUseFreeTier = useFreeTier as jest.Mock;

const freeTierState = ( overrides: Partial< FreeTierState > = {} ): FreeTierState => ( {
	isFree: true,
	isAtomic: false,
	isUnlimited: false,
	videoCount: 0,
	videoCountKnown: true,
	limit: 1,
	isAtLimit: false,
	isIneligible: false,
	...overrides,
} );

describe( 'Settings stage', () => {
	beforeEach( () => {
		jest.clearAllMocks();
		const { QueryClient } = jest.requireActual( '@tanstack/react-query' );
		mockTestClient = new QueryClient( {
			defaultOptions: { queries: { retry: false } },
		} );
	} );

	it( 'shows the at-limit upgrade notice once the free upload is used', () => {
		mockedUseFreeTier.mockReturnValue( freeTierState( { videoCount: 1, isAtLimit: true } ) );

		render( <Stage /> );

		expect(
			screen.getByText(
				'You’ve reached the free plan’s 5-video limit. Delete a video or upgrade to upload more.'
			)
		).toBeInTheDocument();
		expect( screen.getByRole( 'link', { name: 'Upgrade' } ) ).toBeInTheDocument();
		expect( useVideoPressUpgrade ).toHaveBeenCalledWith( 'settings_at_limit' );
	} );

	it( 'shows no upgrade notice while the free upload is still available', () => {
		mockedUseFreeTier.mockReturnValue( freeTierState() );

		render( <Stage /> );

		expect(
			screen.queryByText(
				'You’ve reached the free plan’s 5-video limit. Delete a video or upgrade to upload more.'
			)
		).not.toBeInTheDocument();
		expect( screen.queryByRole( 'link', { name: 'Upgrade' } ) ).not.toBeInTheDocument();
	} );

	it( 'saves the preload opt-out when the preload toggle is switched off', async () => {
		mockedUseFreeTier.mockReturnValue( freeTierState() );

		render( <Stage /> );

		const toggle = screen.getByLabelText( 'Preload video data when pages load' );
		expect( toggle ).toBeChecked();

		await userEvent.click( toggle );

		expect( mockMutate ).toHaveBeenCalledWith(
			{ videoPressPlayerPreloadDisabled: true },
			expect.objectContaining( { onError: expect.any( Function ) } )
		);
	} );

	it( 'enables the inline player when its toggle is switched on', async () => {
		mockedUseFreeTier.mockReturnValue( freeTierState() );

		render( <Stage /> );

		const toggle = screen.getByLabelText(
			'Load the player once per page instead of once per video'
		);
		expect( toggle ).not.toBeChecked();

		await userEvent.click( toggle );

		expect( mockMutate ).toHaveBeenCalledWith(
			{ videoPressInlinePlayerEnabled: true },
			expect.objectContaining( { onError: expect.any( Function ) } )
		);
	} );

	it( 'turns sharing off for every video when its toggle is switched off', async () => {
		mockedUseFreeTier.mockReturnValue( freeTierState() );

		render( <Stage /> );

		const toggle = screen.getByLabelText( 'Allow sharing' );
		expect( toggle ).toBeChecked();

		await userEvent.click( toggle );

		expect( mockMutate ).toHaveBeenCalledWith(
			{ videoPressShareMenuDisabled: true },
			expect.objectContaining( { onError: expect.any( Function ) } )
		);
	} );
} );
