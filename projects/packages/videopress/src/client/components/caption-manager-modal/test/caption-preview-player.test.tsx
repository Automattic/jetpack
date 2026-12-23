import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { createRef } from '@wordpress/element';
import getMediaToken from '../../../lib/get-media-token';
import CaptionPreviewPlayer from '../caption-preview-player';
import type { CaptionPreviewPlayerHandle, CueRange } from '../caption-preview-player';

jest.mock( 'debug', () => () => jest.fn() );
jest.mock( '../../../lib/get-media-token', () =>
	jest.fn( () => Promise.resolve( { token: 'playback-token' } ) )
);
jest.mock( '@wordpress/i18n', () => ( {
	__: ( text: string ) => text,
} ) );
jest.mock( '@wordpress/ui', () => ( {
	Notice: {
		Root: ( { children }: { children: React.ReactNode } ) => <div role="alert">{ children }</div>,
		Description: ( { children }: { children: React.ReactNode } ) => <>{ children }</>,
	},
} ) );
jest.mock( '@wordpress/components', () => ( {
	CheckboxControl: ( {
		label,
		checked,
		onChange,
	}: {
		label: string;
		checked: boolean;
		onChange: ( value: boolean ) => void;
	} ) => (
		<input
			type="checkbox"
			aria-label={ label }
			checked={ checked }
			onChange={ event => onChange( event.target.checked ) }
		/>
	),
} ) );

const CUE_RANGES: CueRange[] = [
	{ start: 1, end: 3, text: 'First cue' },
	{ start: 5, end: 7, text: 'Second cue' },
];

const getVideo = (): HTMLVideoElement =>
	screen.getByLabelText( 'Video preview' ) as HTMLVideoElement;

const timeUpdate = ( video: HTMLVideoElement, seconds: number ) => {
	Object.defineProperty( video, 'currentTime', {
		configurable: true,
		writable: true,
		value: seconds,
	} );
	fireEvent.timeUpdate( video );
};

describe( 'CaptionPreviewPlayer', () => {
	describe( 'with a native video source', () => {
		const renderNativePlayer = ( cueRanges: CueRange[] = CUE_RANGES ) =>
			render(
				<CaptionPreviewPlayer
					guid="abc123"
					videoSrc="https://example.com/video.mp4"
					cueRanges={ cueRanges }
				/>
			);

		it( 'overlays the cue under the playhead on timeupdate', () => {
			renderNativePlayer();

			timeUpdate( getVideo(), 2 );
			expect( screen.getByText( 'First cue' ) ).toBeInTheDocument();

			timeUpdate( getVideo(), 6 );
			expect( screen.queryByText( 'First cue' ) ).not.toBeInTheDocument();
			expect( screen.getByText( 'Second cue' ) ).toBeInTheDocument();
		} );

		it( 'hands off between back-to-back cues at the shared boundary', () => {
			renderNativePlayer( [
				{ start: 1, end: 3, text: 'First cue' },
				{ start: 3, end: 5, text: 'Adjacent cue' },
			] );

			// End times are exclusive, so at exactly 3s only the next cue is active.
			timeUpdate( getVideo(), 3 );

			expect( screen.queryByText( 'First cue' ) ).not.toBeInTheDocument();
			expect( screen.getByText( 'Adjacent cue' ) ).toBeInTheDocument();
		} );

		it( 'clears the overlay between cues', () => {
			renderNativePlayer();

			timeUpdate( getVideo(), 2 );
			timeUpdate( getVideo(), 4 );

			expect( screen.queryByText( 'First cue' ) ).not.toBeInTheDocument();
			expect( screen.queryByText( 'Second cue' ) ).not.toBeInTheDocument();
		} );

		it( 'refreshes the overlay when the cues change while paused', () => {
			const { rerender } = renderNativePlayer();

			timeUpdate( getVideo(), 2 );
			expect( screen.getByText( 'First cue' ) ).toBeInTheDocument();

			rerender(
				<CaptionPreviewPlayer
					guid="abc123"
					videoSrc="https://example.com/video.mp4"
					cueRanges={ [ { start: 1, end: 3, text: 'Edited cue' } ] }
				/>
			);

			expect( screen.queryByText( 'First cue' ) ).not.toBeInTheDocument();
			expect( screen.getByText( 'Edited cue' ) ).toBeInTheDocument();
		} );

		it( 'updates the overlay and reports the time through the imperative handle', () => {
			const ref = createRef< CaptionPreviewPlayerHandle >();
			render(
				<CaptionPreviewPlayer
					ref={ ref }
					guid="abc123"
					videoSrc="https://example.com/video.mp4"
					cueRanges={ CUE_RANGES }
				/>
			);

			act( () => ref.current?.seekTo( 6 ) );

			expect( getVideo().currentTime ).toBe( 6 );
			expect( ref.current?.getCurrentTime() ).toBe( 6 );
			expect( screen.getByText( 'Second cue' ) ).toBeInTheDocument();
		} );
	} );

	describe( 'with the VideoPress embed', () => {
		const postTimeUpdate = ( iframe: HTMLIFrameElement, milliseconds: number ) =>
			act( () => {
				window.dispatchEvent(
					new MessageEvent( 'message', {
						data: { event: 'videopress_timeupdate', currentTimeMs: milliseconds },
						origin: 'https://videopress.com',
						source: iframe.contentWindow,
					} )
				);
			} );

		it( 'overlays the cue for timeupdate messages from its own iframe', () => {
			render( <CaptionPreviewPlayer guid="abc123" cueRanges={ CUE_RANGES } /> );

			const iframe = screen.getByTitle( 'Video preview' );
			expect( iframe ).toHaveAttribute(
				'src',
				expect.stringContaining( 'https://videopress.com/embed/abc123' )
			);

			postTimeUpdate( iframe as HTMLIFrameElement, 2000 );
			expect( screen.getByText( 'First cue' ) ).toBeInTheDocument();
		} );

		it( 'ignores timeupdate messages from other windows', () => {
			render( <CaptionPreviewPlayer guid="abc123" cueRanges={ CUE_RANGES } /> );

			act( () => {
				window.dispatchEvent(
					new MessageEvent( 'message', {
						data: { event: 'videopress_timeupdate', currentTimeMs: 2000 },
						origin: 'https://videopress.com',
						source: null,
					} )
				);
			} );

			expect( screen.queryByText( 'First cue' ) ).not.toBeInTheDocument();
		} );
	} );

	describe( 'when the playback token request fails', () => {
		const mockedGetMediaToken = getMediaToken as jest.Mock;

		beforeEach( () => {
			mockedGetMediaToken.mockClear();
			mockedGetMediaToken.mockRejectedValue( new Error( 'token error' ) );
		} );

		afterEach( () => {
			mockedGetMediaToken.mockResolvedValue( { token: 'playback-token' } );
		} );

		it( 'warns above the tokenless embed for a private video', async () => {
			render( <CaptionPreviewPlayer guid="abc123" isPrivate /> );

			const notice = await screen.findByRole( 'alert' );
			expect( notice ).toHaveTextContent(
				'This private video may not play because its access token could not be loaded.'
			);
			expect( screen.getByTitle( 'Video preview' ) ).toBeInTheDocument();
		} );

		it( 'reports the token warning to the parent and clears it when it goes away', async () => {
			const onNoticeChange = jest.fn();
			const { rerender } = render(
				<CaptionPreviewPlayer guid="abc123" isPrivate onNoticeChange={ onNoticeChange } />
			);

			await expect( screen.findByRole( 'alert' ) ).resolves.toBeInTheDocument();
			expect( onNoticeChange ).toHaveBeenLastCalledWith( true );

			rerender( <CaptionPreviewPlayer guid="abc123" onNoticeChange={ onNoticeChange } /> );

			await waitFor( () => expect( onNoticeChange ).toHaveBeenLastCalledWith( false ) );
		} );

		it( 'keeps the tokenless embed for a public video', async () => {
			render( <CaptionPreviewPlayer guid="abc123" /> );

			const iframe = await screen.findByTitle( 'Video preview' );
			expect( iframe ).toBeInTheDocument();
			expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
			expect( mockedGetMediaToken ).not.toHaveBeenCalled();
		} );
	} );
} );
