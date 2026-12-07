import { buildAgentPrompt, type AgentPromptInput } from './agent-prompt';

const url = 'https://example.org/shop/';
const withoutBoost = 'Without Jetpack Boost, the same page scored';

test.each< [ string, Omit< AgentPromptInput, 'url' >, string[], string[] ] >( [
	[
		'both scores are present',
		{ current: { mobile: 72, desktop: 91 } },
		[ `Page measured: ${ url }`, 'Mobile score: 72', 'Desktop score: 91' ],
		[ withoutBoost ],
	],
	[ 'the mobile score is 0', { current: { mobile: 0, desktop: 91 } }, [ 'Mobile score: 0' ], [] ],
	[
		'the desktop score is missing',
		{ current: { mobile: 72, desktop: null } },
		[ 'Mobile score: 72' ],
		[ 'Desktop score' ],
	],
	[
		'without-Boost scores are present',
		{ current: { mobile: 72, desktop: 91 }, noBoost: { mobile: 40, desktop: 0 } },
		[ `${ withoutBoost } 40 on mobile and 0 on desktop.` ],
		[],
	],
	[
		'without-Boost scores are still being collected',
		{
			current: { mobile: 72, desktop: 91 },
			noBoost: { mobile: 40, desktop: 60 },
			noBoostPending: true,
		},
		[ 'Desktop score: 91' ],
		[ withoutBoost ],
	],
	[
		'one without-Boost score is missing',
		{ current: { mobile: 72, desktop: 91 }, noBoost: { mobile: null, desktop: 60 } },
		[ `${ withoutBoost } 60 on desktop.` ],
		[ 'on mobile' ],
	],
] )( 'builds the prompt when %s', ( _name, input, present, absent ) => {
	const prompt = buildAgentPrompt( { url, ...input } );
	for ( const text of present ) {
		expect( prompt ).toContain( text );
	}
	for ( const text of absent ) {
		expect( prompt ).not.toContain( text );
	}
	expect( prompt ).toContain( 'ask me before changing anything.' );
} );
