import './set-config';
import { useIntlLocale } from '../../src/dashboard/compat/utils';

it( 'reduces a WordPress locale Intl rejects to one it accepts', () => {
	expect( () => new Intl.DateTimeFormat( 'pt-pt-ao90' ) ).toThrow( RangeError );
	expect( useIntlLocale() ).toBe( 'pt-PT' );
	expect( () => new Intl.DateTimeFormat( useIntlLocale() ) ).not.toThrow();
} );
