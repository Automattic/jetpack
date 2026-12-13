import { pickScalarSettings, settingsFromSearch, settingsFromTemplate } from '../settings';

const shadowDOM = encodeURIComponent(
	JSON.stringify( {
		enabled: true,
		globalStyleElements: [ { tagName: 'STYLE', innerHTML: '*{background:red}' } ],
	} )
);

describe( 'settingsFromSearch', () => {
	it.each( [
		[
			'?wp-story-load-in-fullscreen=true&wp-story-play-on-load=true',
			{ loadInFullscreen: true, playOnLoad: true },
		],
		[
			`?wp-story-load-in-fullscreen=true&wp-story-shadow-d-o-m=${ shadowDOM }`,
			{ loadInFullscreen: true },
		],
		[
			'?wp-story-metadata=%7B%22storyTitle%22%3A%22x%22%7D&wp-story-id=1&wp-story-disabled=true',
			{},
		],
		[ '?wp-story-start-muted=1&wp-story-image-time=%223%22', {} ],
		[ '?wp-story-image-time=1e999', {} ],
		[ '?wp-story-x=a%22b&wp-story-volume=0.5', { volume: 0.5 } ],
	] )( 'reads %s as %p', ( search, expected ) => {
		expect( settingsFromSearch( search ) ).toEqual( expected );
	} );
} );

describe( 'pickScalarSettings', () => {
	it.each( [
		[ { shadowDOM: { enabled: true }, showSlideCount: true }, { showSlideCount: true } ],
		[ { slides: [], metadata: {}, imageTime: 3 }, { imageTime: 3 } ],
		[ null, {} ],
	] )( 'keeps only allowed scalars from %p', ( settings, expected ) => {
		expect( pickScalarSettings( settings ) ).toEqual( expected );
	} );
} );

describe( 'settingsFromTemplate', () => {
	it.each( [
		[
			'{"shadowDOM":{"enabled":true},"metadata":{},"slides":{"0":{}},"showSlideCount":true}',
			{ showSlideCount: true },
		],
		[
			'{"slides":[{"url":"a.jpg"}],"imageTime":3}',
			{ slides: [ { url: 'a.jpg' } ], imageTime: 3 },
		],
		[ '[1,2]', {} ],
		[ 'not json', {} ],
	] )( 'reads %s as %p', ( json, expected ) => {
		expect( settingsFromTemplate( json ) ).toEqual( expected );
	} );
} );
