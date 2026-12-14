import { act, render } from '@testing-library/react';
import { speak } from '@wordpress/a11y';
import { PRODUCT_STATUSES } from '../../../constants';
import ActionButton from '../index';

const mockProduct = { detail: {}, isLoading: false, isRefetching: false };
const mockActivation = { activate: () => {}, isPending: false };

jest.mock( '@wordpress/a11y', () => ( { speak: jest.fn() } ) );

jest.mock( '../../../data/products/use-product', () => ( {
	__esModule: true,
	default: () => mockProduct,
} ) );

jest.mock( '../../../data/products/use-products-by-ownership', () => {
	const result = { data: { ownedProducts: [ 'stats' ] } };
	return { __esModule: true, default: () => result };
} );

jest.mock( '../../../data/products/use-activate-plugins', () => ( {
	__esModule: true,
	default: () => mockActivation,
} ) );

jest.mock( '../../../data/products/use-install-plugins', () => {
	const result = { install: () => {}, isPending: false };
	return { __esModule: true, default: () => result };
} );

jest.mock( '../../../hooks/use-my-jetpack-connection', () => {
	const result = { siteIsRegistering: false, isRegistered: true, isUserConnected: true };
	return { __esModule: true, default: () => result };
} );

jest.mock( '../../../hooks/use-my-jetpack-navigate', () => {
	const navigate = () => {};
	return { __esModule: true, default: () => navigate };
} );

const FORMS = '<div data-shell-page="jetpack-forms-responses-wp-admin"></div>';
const MY_JETPACK = '<div data-shell-page="my-jetpack"></div>';
const MY_JETPACK_HIDDEN = '<div data-shell-page="my-jetpack" inert></div>';

const renderButton = () => render( <ActionButton slug="stats" tracksIdentifier="test_card" /> );
const wait = ( ms: number ) => act( () => jest.advanceTimersByTime( ms ) );

describe( 'the loading announcement of a product button', () => {
	let shell: HTMLElement;

	beforeEach( () => {
		jest.useFakeTimers();
		jest.mocked( speak ).mockClear();
		mockProduct.detail = { status: PRODUCT_STATUSES.ACTIVE };
		mockProduct.isLoading = true;
		mockActivation.isPending = false;
		shell = document.body.appendChild( document.createElement( 'div' ) );
	} );

	afterEach( () => {
		shell.remove();
		jest.useRealTimers();
	} );

	it.each( [
		[ 'without the admin shell', '' ],
		[ 'with the admin shell', MY_JETPACK ],
	] )( 'is spoken at once on a page load %s', ( _name, html ) => {
		shell.innerHTML = html;
		renderButton();
		wait( 0 );

		expect( speak ).toHaveBeenCalledWith( 'Loading…' );
	} );

	it( 'is skipped after a switch when loading is quick', () => {
		shell.innerHTML = FORMS + MY_JETPACK;
		const { rerender } = renderButton();
		wait( 1000 );
		mockProduct.isLoading = false;
		rerender( <ActionButton slug="stats" tracksIdentifier="test_card" /> );
		wait( 10000 );

		expect( speak ).not.toHaveBeenCalled();
	} );

	it( 'is spoken after a switch once loading is slow', () => {
		shell.innerHTML = FORMS + MY_JETPACK;
		renderButton();
		wait( 10000 );

		expect( speak ).toHaveBeenCalledWith( 'Loading…' );
	} );

	it( 'is never spoken while another dashboard is on screen', () => {
		shell.innerHTML = MY_JETPACK_HIDDEN + FORMS;
		renderButton();
		wait( 10000 );

		expect( speak ).not.toHaveBeenCalled();
	} );

	it( 'is spoken at once after a switch when the user activates the product', () => {
		shell.innerHTML = FORMS + MY_JETPACK;
		mockProduct.isLoading = false;
		mockActivation.isPending = true;
		renderButton();
		wait( 0 );

		expect( speak ).toHaveBeenCalledWith( 'Loading…' );
	} );
} );
