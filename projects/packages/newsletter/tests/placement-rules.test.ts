import {
	DEFAULT_RULES,
	RULE_GROUPS,
	fromDraft,
	getDraftError,
	toDraft,
	type RulesDraft,
} from '../src/settings/sections/placement-rules';

const DRAFT: RulesDraft = toDraft( {} );

describe( 'placement rules', () => {
	it( 'round-trips saved rules through the dialog, with an empty box for a switched-off trigger', () => {
		expect( toDraft( DEFAULT_RULES.overlay ) ).toMatchObject( {
			seconds: '0',
			scroll: '',
			dismissWait: 'session',
		} );
		expect( fromDraft( toDraft( DEFAULT_RULES.overlay ), RULE_GROUPS.overlay ) ).toEqual(
			DEFAULT_RULES.overlay
		);
		expect(
			fromDraft( { ...DRAFT, seconds: ' ', scroll: '40', dismissWait: 'week' }, [
				'timing',
				'dismiss',
			] )
		).toEqual( { delay: null, scroll: 40, dismiss_wait: 'week' } );
	} );

	it( 'saves only the fields of the form’s groups', () => {
		const draft = toDraft( { category_mode: 'exclude', categories: [ 3 ], tags: [ 7 ] } );
		expect( fromDraft( draft, [ 'where' ] ) ).toEqual( {
			category_mode: 'exclude',
			categories: [ 3 ],
			tag_mode: 'include',
			tags: [ 7 ],
		} );
		// Empty timing boxes don't block a form that has no timing.
		expect( getDraftError( draft, [ 'where' ] ) ).toBeNull();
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
		expect( getDraftError( { ...DRAFT, seconds, scroll }, [ 'timing' ] ) ).toBe( expected );
	} );
} );
