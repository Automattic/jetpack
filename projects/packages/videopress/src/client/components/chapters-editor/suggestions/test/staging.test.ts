import { chaptersSessionReducer, createChaptersSession } from '../../state/chapters-session';
import { acceptAction, stageSuggestions } from '../staging';
import type { ChapterRow } from '../../../../utils/video-chapters/description';
import type { ChaptersSession } from '../../state/chapters-session';
import type { SuggestedChapter } from '../api';

const SUGGESTED: SuggestedChapter[] = [
	{ start: 0, title: 'Introduction' },
	{ start: 95, title: 'Setting up' },
	{ start: 300, title: 'Results' },
];

/**
 * A session LOADed from description rows.
 *
 * @param rows       - The description's chapter rows.
 * @param durationMs - The video's duration.
 * @return The session.
 */
function load( rows: ChapterRow[], durationMs = 600_000 ): ChaptersSession {
	return chaptersSessionReducer( createChaptersSession( durationMs ), {
		type: 'LOAD',
		rows,
		durationMs,
	} );
}

/**
 * Accept every suggestion on offer.
 *
 * @param session - The session.
 * @return The session with the suggestions accepted.
 */
function acceptEvery( session: ChaptersSession ): ChaptersSession {
	return stageSuggestions( session, SUGGESTED, new Set() ).reduce(
		( next, suggestion ) => chaptersSessionReducer( next, acceptAction( suggestion ) ),
		session
	);
}

describe( 'stageSuggestions', () => {
	it( 'offers every suggestion for a video without chapters, renaming the seeded first chapter', () => {
		const session = load( [] );

		expect( stageSuggestions( session, SUGGESTED, new Set() ) ).toEqual( [
			{ key: '0', startMs: 0, title: 'Introduction', renamesId: session.chapters[ 0 ].id },
			{ key: '95000', startMs: 95_000, title: 'Setting up' },
			{ key: '300000', startMs: 300_000, title: 'Results' },
		] );
	} );

	it( 'never offers a suggestion that would replace a chapter the creator wrote', () => {
		const session = load( [
			{ startAtSeconds: 0, title: 'Welcome' },
			{ startAtSeconds: 100, title: 'My setup' },
		] );

		expect( stageSuggestions( session, SUGGESTED, new Set() ).map( ( { key } ) => key ) ).toEqual( [
			'300000',
		] );
	} );

	it( 'leaves out dismissed suggestions and those past the end of the video', () => {
		const session = load( [], 200_000 );

		expect(
			stageSuggestions( session, SUGGESTED, new Set( [ '95000' ] ) ).map( ( { key } ) => key )
		).toEqual( [ '0' ] );
	} );

	it( 'does not offer an accepted suggestion again once its chapter moves', () => {
		let session = acceptEvery( load( [] ) );
		session = chaptersSessionReducer( session, {
			type: 'MOVE_START',
			id: session.chapters[ 2 ].id,
			startMs: 312_000,
		} );
		// Removing the first chapter moves the next one to 0:00.
		session = chaptersSessionReducer( session, { type: 'REMOVE', id: session.chapters[ 0 ].id } );

		expect( {
			chapters: session.chapters.map( ( { startMs, title } ) => [ startMs, title ] ),
			offered: stageSuggestions( session, SUGGESTED, new Set() ),
		} ).toEqual( {
			chapters: [
				[ 0, 'Setting up' ],
				[ 312_000, 'Results' ],
			],
			offered: [],
		} );
	} );

	it( 'offers nothing more once every suggestion is accepted', () => {
		const session = acceptEvery( load( [] ) );

		expect( {
			chapters: session.chapters.map( ( { startMs, title } ) => [ startMs, title ] ),
			offered: stageSuggestions( session, SUGGESTED, new Set() ),
		} ).toEqual( {
			chapters: [
				[ 0, 'Introduction' ],
				[ 95_000, 'Setting up' ],
				[ 300_000, 'Results' ],
			],
			offered: [],
		} );
	} );
} );
