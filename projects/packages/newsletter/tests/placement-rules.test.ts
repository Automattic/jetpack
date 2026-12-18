import {
	DEFAULT_RULES,
	RULE_GROUPS,
	fromDraft,
	getDraftError,
	setTermRule,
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
		const terms = [ { taxonomy: 'category', mode: 'exclude' as const, ids: [ 3 ] } ];
		const draft = toDraft( { terms } );
		expect( fromDraft( draft, [ 'where' ] ) ).toEqual( { terms } );
		// Empty timing boxes don't block a form that has no timing.
		expect( getDraftError( draft, [ 'where' ] ) ).toBeNull();
	} );

	it( 'keeps other pages visible when the first Include term is selected', () => {
		const draft = toDraft( DEFAULT_RULES.floating_button );
		const terms = setTermRule( draft.terms, 'category', { ids: [ 3 ] } );
		expect( fromDraft( { ...draft, terms }, RULE_GROUPS.floating_button ) ).toEqual( {
			terms,
			show_on_other_pages: true,
		} );
	} );

	it( 'changes one taxonomy’s rule and keeps the rules of taxonomies the dialog does not show', () => {
		const genre = { taxonomy: 'genre', mode: 'include' as const, ids: [ 9 ] };
		const terms = setTermRule( setTermRule( [ genre ], 'post_tag', { ids: [ 7 ] } ), 'post_tag', {
			mode: 'exclude',
		} );
		expect( terms ).toEqual( [ genre, { taxonomy: 'post_tag', mode: 'exclude', ids: [ 7 ] } ] );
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
