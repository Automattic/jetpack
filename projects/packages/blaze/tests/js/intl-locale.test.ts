import './set-config';
import { useIntlLocale } from '../../src/dashboard/compat/utils';

it( 'reduces a WordPress locale Intl rejects (pt_PT_ao90) to one it accepts', () => {
	expect( useIntlLocale() ).toBe( 'pt-PT' );
} );
