import {
	DEFAULT_RULES,
	fromDraft,
	getDraftError,
	toDraft,
} from '../src/settings/sections/placement-rules';

describe( 'placement rules', () => {
	it( 'round-trips saved rules through the dialog, with an empty box for a switched-off trigger', () => {
		expect( toDraft( DEFAULT_RULES.overlay ) ).toEqual( {
			seconds: '0',
			scroll: '',
			dismissWait: 'session',
		} );
		expect( fromDraft( toDraft( DEFAULT_RULES.overlay ) ) ).toEqual( DEFAULT_RULES.overlay );
		expect( fromDraft( { seconds: ' ', scroll: '40', dismissWait: 'week' } ) ).toEqual( {
			delay: null,
			scroll: 40,
			dismiss_wait: 'week',
		} );
	} );

	it.each( [
		[ '', '', 'no_trigger' ],
		[ '3601', '', 'out_of_range' ],
		[ '', '101', 'out_of_range' ],
		[ '1.5', '', 'out_of_range' ],
		[ '-1', '', 'out_of_range' ],
		[ '3600', '100', null ],
		[ '', '0', null ],
	] )( 'seconds %j and scroll %j give %s', ( seconds, scroll, expected ) => {
		expect( getDraftError( { seconds, scroll, dismissWait: 'session' } ) ).toBe( expected );
	} );
} );
