import apiFetch from '@wordpress/api-fetch';
import { PRODUCT_TYPE_PAYMENT_PLAN } from '../../../shared/components/product-management-controls/constants';
import * as message from '../../../shared/components/product-management-controls/utils';
import * as currencies from '../../../shared/currencies';
import {
	previewAccess,
	saveProduct,
	setApiState,
	setConnectUrl,
	setProducts,
	setSiteSlug,
	setConnectedAccountDefaultCurrency,
	setNewsletterCategories,
	setPostEmailSentState,
	setTotalEmailsSentCount,
	setAlreadySentPostModifiedInSession,
	setPublishedWithEmailEnabledInSession,
} from '../actions';
import * as utils from '../utils';

const ANY_VALID_DATA = {
	anyProductProperty: 'anyValue',
};

const buildAnyValidProduct = () => ( {
	title: 'anyTitle',
	price: '123',
	currency: 'USD',
} );

const anyFunction = () => {};

jest.mock( '@wordpress/api-fetch' );

describe( 'Membership Products Actions', () => {
	beforeEach( () => jest.clearAllMocks() );

	test( 'Set products works as expected', () => {
		// Given
		const anyValidProductWithType = {
			type: 'SET_PRODUCTS',
			products: ANY_VALID_DATA,
		};

		// When
		const result = setProducts( ANY_VALID_DATA );

		// Then
		expect( result ).toStrictEqual( anyValidProductWithType );
	} );

	test( 'Set ConnectUrl works as expected', () => {
		// Given
		const anyValidConnectUrlWithType = {
			type: 'SET_CONNECT_URL',
			connectUrl: ANY_VALID_DATA,
		};

		// When
		const result = setConnectUrl( ANY_VALID_DATA );

		// Then
		expect( result ).toStrictEqual( anyValidConnectUrlWithType );
	} );

	test( 'Set ConnectedAccountDefaultCurrency works as expected', () => {
		// Given
		const anyValidConnectedAccountDefaultCurrencyWithType = {
			type: 'SET_CONNECTED_ACCOUNT_DEFAULT_CURRENCY',
			connectedAccountDefaultCurrency: ANY_VALID_DATA,
		};

		// When
		const result = setConnectedAccountDefaultCurrency( ANY_VALID_DATA );

		// Then
		expect( result ).toStrictEqual( anyValidConnectedAccountDefaultCurrencyWithType );
	} );

	test( 'Set apiState works as expected', () => {
		// Given
		const anyValidApiStateWithType = {
			type: 'SET_API_STATE',
			apiState: ANY_VALID_DATA,
		};

		// When
		const result = setApiState( ANY_VALID_DATA );

		// Then
		expect( result ).toStrictEqual( anyValidApiStateWithType );
	} );

	test( 'setSiteSlug works as expected', () => {
		// Given
		const anyValidSiteSlugWithType = {
			type: 'SET_SITE_SLUG',
			siteSlug: ANY_VALID_DATA,
		};

		// When
		const result = setSiteSlug( ANY_VALID_DATA );

		// Then
		expect( result ).toStrictEqual( anyValidSiteSlugWithType );
	} );

	const productsForTitleTesting = [
		{
			name: 'saving a product without a title triggers an error notice.',
			product: { price: 1 },
		},
		{
			name: 'saving a product with a title of length 0 triggers an error notice.',
			product: { price: 1, title: '' },
		},
	];

	test.each( productsForTitleTesting )( '$name', async testCase => {
		// Given
		const selectedProductIdsCallback = anyFunction;
		const paymentPlanProductType = PRODUCT_TYPE_PAYMENT_PLAN;
		const noticeMock = jest.spyOn( utils, 'onError' ).mockImplementation( anyFunction );
		const getMessageMock = jest
			.spyOn( message, 'getMessageByProductType' )
			.mockImplementation( anyFunction );

		// When
		await saveProduct(
			testCase.product,
			paymentPlanProductType,
			selectedProductIdsCallback
		)( anyFunction, anyFunction );

		// Then
		expect( noticeMock ).toHaveBeenCalled();
		expect( getMessageMock ).toHaveBeenCalledWith(
			'product requires a name',
			paymentPlanProductType
		);
	} );

	test( 'having a price below the minimum price triggers an error notice.', async () => {
		// Given
		const ANY_MINIMUM_CURRENCY_AMOUNT = 123;
		const productWithValueBelowMin = buildAnyValidProduct();
		const paymentPlanProductType = PRODUCT_TYPE_PAYMENT_PLAN;
		productWithValueBelowMin.price = ANY_MINIMUM_CURRENCY_AMOUNT - 1;
		const noticeMock = jest.spyOn( utils, 'onError' ).mockImplementation( anyFunction );
		jest
			.spyOn( currencies, 'minimumTransactionAmountForCurrency' )
			.mockImplementation( () => ANY_MINIMUM_CURRENCY_AMOUNT );

		// When
		await saveProduct(
			productWithValueBelowMin,
			paymentPlanProductType,
			anyFunction
		)( anyFunction, anyFunction );

		// Then
		expect( noticeMock ).toHaveBeenCalled();
	} );

	test( 'an invalid product price triggers an error notice.', async () => {
		// Given
		const productWithInvalidPrice = buildAnyValidProduct();
		productWithInvalidPrice.price = 'anyInvalidPrice';
		const paymentPlanProductType = PRODUCT_TYPE_PAYMENT_PLAN;
		const noticeMock = jest.spyOn( utils, 'onError' ).mockImplementation( anyFunction );
		const getMessageMock = jest
			.spyOn( message, 'getMessageByProductType' )
			.mockImplementation( anyFunction );

		// When
		await saveProduct(
			productWithInvalidPrice,
			paymentPlanProductType,
			anyFunction
		)( anyFunction, anyFunction );

		// Then
		expect( noticeMock ).toHaveBeenCalled();
		expect( getMessageMock ).toHaveBeenCalledWith(
			'product requires a valid price',
			paymentPlanProductType
		);
	} );

	test( 'Happy case displays a success notice.', async () => {
		// Given
		const anyValidProduct = buildAnyValidProduct();
		const paymentPlanProductType = PRODUCT_TYPE_PAYMENT_PLAN;
		const selectedProductCallback = jest.fn( anyFunction );
		const apiResponseProduct = {
			id: 1,
			title: 'anyTitle',
			interval: 'anyInterval',
			price: '12',
			currency: 'anyCurrency',
		};
		const registryProductList = [ apiResponseProduct, apiResponseProduct ];
		const registry = {
			select: () => ( { getProducts: () => registryProductList } ),
		};
		const dispatch = jest.fn( anyFunction );
		const noticeMock = jest.spyOn( utils, 'onSuccess' ).mockImplementation( anyFunction );
		const getMessageMock = jest
			.spyOn( message, 'getMessageByProductType' )
			.mockImplementation( anyFunction );
		apiFetch.mockReturnValue( Promise.resolve( apiResponseProduct ) );

		// When
		await saveProduct(
			anyValidProduct,
			paymentPlanProductType,
			selectedProductCallback
		)( { dispatch, registry } );

		// Then
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/memberships/product',
			method: 'POST',
			data: anyValidProduct,
		} );
		expect( dispatch ).toHaveBeenCalledWith( {
			products: registryProductList.concat( [ apiResponseProduct ] ),
			type: 'SET_PRODUCTS',
		} );
		expect( selectedProductCallback ).toHaveBeenCalledWith( [ apiResponseProduct.id ] );
		expect( noticeMock ).toHaveBeenCalled();
		expect( getMessageMock ).toHaveBeenCalledWith(
			'successfully created product',
			PRODUCT_TYPE_PAYMENT_PLAN
		);
	} );

	test( 'If we fail to retrieve data from the memberships API we display an error notice.', async () => {
		// Given
		const anyValidProduct = buildAnyValidProduct();
		const paymentPlanProductType = PRODUCT_TYPE_PAYMENT_PLAN;
		const noticeMock = jest.spyOn( utils, 'onError' ).mockImplementation( anyFunction );
		const getMessageMock = jest
			.spyOn( message, 'getMessageByProductType' )
			.mockImplementation( anyFunction );
		apiFetch.mockReturnValue( Promise.reject( 'anyErrorMessage' ) );

		// When
		await saveProduct(
			anyValidProduct,
			paymentPlanProductType,
			anyFunction
		)( anyFunction, anyFunction );

		// Then
		expect( noticeMock ).toHaveBeenCalled();
		expect( getMessageMock ).toHaveBeenCalledWith(
			'there was an error when adding the product',
			PRODUCT_TYPE_PAYMENT_PLAN
		);
	} );

	test( 'Silent case displays does not display a success notice.', async () => {
		// Given
		const anyValidProduct = buildAnyValidProduct();
		const paymentPlanProductType = PRODUCT_TYPE_PAYMENT_PLAN;
		const selectedProductCallback = jest.fn( anyFunction );
		const apiResponseProduct = {
			id: 1,
			title: 'anyTitle',
			interval: 'anyInterval',
			price: '12',
			currency: 'anyCurrency',
		};
		const registryProductList = [ apiResponseProduct, apiResponseProduct ];
		const registry = {
			select: () => ( { getProducts: () => registryProductList } ),
		};
		const dispatch = jest.fn( anyFunction );
		const noticeMock = jest.spyOn( utils, 'onSuccess' ).mockImplementation( anyFunction );
		const getMessageMock = jest
			.spyOn( message, 'getMessageByProductType' )
			.mockImplementation( anyFunction );
		apiFetch.mockReturnValue( Promise.resolve( apiResponseProduct ) );

		// When
		await saveProduct(
			anyValidProduct,
			paymentPlanProductType,
			selectedProductCallback,
			() => {},
			false
		)( { dispatch, registry } );

		// Then
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wpcom/v2/memberships/product',
			method: 'POST',
			data: anyValidProduct,
		} );
		expect( dispatch ).toHaveBeenCalledWith( {
			products: registryProductList.concat( [ apiResponseProduct ] ),
			type: 'SET_PRODUCTS',
		} );
		expect( selectedProductCallback ).toHaveBeenCalledWith( [ apiResponseProduct.id ] );
		expect( noticeMock ).not.toHaveBeenCalled();
		expect( getMessageMock ).not.toHaveBeenCalled();
	} );

	test( 'Set newsletter categories works as expected', () => {
		// Given
		const anyValidNewsletterCategoriesWithType = {
			type: 'SET_NEWSLETTER_CATEGORIES',
			newsletterCategories: ANY_VALID_DATA,
		};

		// When
		const result = setNewsletterCategories( ANY_VALID_DATA );

		// Then
		expect( result ).toStrictEqual( anyValidNewsletterCategoriesWithType );
	} );

	test( 'Set total emails sent count works as expected', () => {
		const anyValidTotalEmailsSentCountWithType = {
			type: 'SET_TOTAL_EMAILS_SENT_COUNT',
			totalEmailsSentCount: ANY_VALID_DATA,
		};

		const result = setTotalEmailsSentCount( ANY_VALID_DATA );

		expect( result ).toStrictEqual( anyValidTotalEmailsSentCountWithType );
	} );

	test( 'setPostEmailSentState works as expected with postId and payload', () => {
		const postId = 42;
		const payload = {
			email_sent_at: 1234567890,
			stats_on_send: { access_level: 'subscribers' },
		};

		const result = setPostEmailSentState( postId, payload );

		expect( result ).toStrictEqual( {
			type: 'SET_POST_EMAIL_SENT_STATE',
			postId,
			payload,
		} );
	} );

	test( 'setAlreadySentPostModifiedInSession works as expected', () => {
		const postId = 42;
		const result = setAlreadySentPostModifiedInSession( postId );

		expect( result ).toStrictEqual( {
			type: 'SET_ALREADY_SENT_POST_MODIFIED_IN_SESSION',
			postId,
		} );
	} );

	test( 'setPublishedWithEmailEnabledInSession works as expected', () => {
		const postId = 42;
		const result = setPublishedWithEmailEnabledInSession( postId );

		expect( result ).toStrictEqual( {
			type: 'SET_PUBLISHED_WITH_EMAIL_ENABLED_IN_SESSION',
			postId,
		} );
	} );
} );

test( 'a slow preview cannot replace the rule for newer terms', async () => {
	let preview;
	const store = {
		select: { getAccessPreview: () => preview },
		dispatch: {
			setAccessPreview: value => {
				preview = value;
			},
		},
	};
	let finish;
	apiFetch.mockImplementationOnce(
		() =>
			new Promise( resolve => {
				finish = resolve;
			} )
	);
	const key = JSON.stringify( { id: 1, categories: [ 1 ], tags: [] } );
	const first = previewAccess( key )( store );
	apiFetch.mockResolvedValue( { rule: null } );
	await previewAccess( JSON.stringify( { id: 1, categories: [ 2 ], tags: [] } ) )( store );
	await previewAccess( key )( store );
	finish( { rule: { id: 'old' } } );
	await first;
	expect( preview ).toMatchObject( { key, rule: null, error: false } );
} );
