import { render, screen } from '@testing-library/react';
import ImageCompareEdit from '../edit';

/**
 * Render image compare.
 *
 * @param {object} props - Props.
 * @return {HTMLElement} Element.
 */
function renderImageCompare( props ) {
	const { container } = render( <ImageCompareEdit { ...props } /> );
	// eslint-disable-next-line testing-library/no-container
	return container.querySelector( `div:not([aria-hidden="true"])` );
}

describe( 'ImageCompareEdit', () => {
	const emptyImages = { imageBefore: {}, imageAfter: {} };
	const defaultAttributes = {
		orientation: undefined,
		imageBefore: {
			id: 1,
			url: 'http://test.com/1.jpg',
			alt: 'Test image one',
		},
		imageAfter: {
			id: 2,
			url: 'http://test.com/2.jpg',
			alt: 'Test image two',
		},
		caption: 'Default caption',
	};

	const defaultProps = {
		attributes: defaultAttributes,
		isSelected: true,
		clientId: '1',
	};

	test( 'applies correct attributes to block wrapper', () => {
		const { container } = render( <ImageCompareEdit { ...defaultProps } /> );

		// The juxtapose wrapper div (not the figure) must have clientId so the library can identify the slider.
		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
		const juxtaposeWrapper = container.querySelector( 'figure > div' );
		expect( juxtaposeWrapper ).toHaveAttribute( 'id', defaultProps.clientId );
	} );

	test( 'applies juxtapose classes when images present', () => {
		// eslint-disable-next-line testing-library/render-result-naming-convention -- False positive.
		const element = renderImageCompare( defaultProps );

		expect( element ).toHaveClass( 'image-compare__comparison' );
		expect( element ).toHaveClass( 'juxtapose' );
		expect( element ).not.toHaveClass( 'image-compare__placeholder' );
	} );

	test( 'applies placeholder classes when without images', () => {
		const attributes = { ...defaultAttributes, ...emptyImages };
		// eslint-disable-next-line testing-library/render-result-naming-convention -- False positive.
		const element = renderImageCompare( { ...defaultProps, attributes } );

		expect( element ).not.toHaveClass( 'image-compare__comparison' );
		expect( element ).not.toHaveClass( 'juxtapose' );
		expect( element ).toHaveClass( 'image-compare__placeholder' );
	} );

	test( 'applies fallback horizontal orientation in data-mode attribute', () => {
		// eslint-disable-next-line testing-library/render-result-naming-convention -- False positive.
		const element = renderImageCompare( defaultProps );

		expect( element ).toHaveAttribute( 'data-mode', 'horizontal' );
	} );

	test( 'applies selected orientation in data-mode attribute', () => {
		const attributes = { ...defaultAttributes, orientation: 'vertical' };
		// eslint-disable-next-line testing-library/render-result-naming-convention -- False positive.
		const element = renderImageCompare( { ...defaultProps, attributes } );

		expect( element ).toHaveAttribute( 'data-mode', 'vertical' );
	} );

	test( 'displays Placeholder without selected images', () => {
		const attributes = { ...defaultAttributes, ...emptyImages };
		render( <ImageCompareEdit { ...{ ...defaultProps, attributes } } /> );

		expect( screen.getByText( 'Image before' ) ).toBeInTheDocument();
		expect( screen.getByText( 'Image after' ) ).toBeInTheDocument();
	} );

	test( 'displays the block icon, title and instructions without selected images', () => {
		const attributes = { ...defaultAttributes, ...emptyImages };
		const { container } = render( <ImageCompareEdit { ...{ ...defaultProps, attributes } } /> );

		/* eslint-disable testing-library/no-container, testing-library/no-node-access */
		const label = container.querySelector( '.components-placeholder__label' );
		expect( label ).toHaveTextContent( 'Image Compare' );
		expect( label.querySelector( 'svg' ) ).toBeInTheDocument();
		expect( container.querySelector( '.components-placeholder__instructions' ) ).toHaveTextContent(
			'Upload or select two images to compare. Works best with images of the same size.'
		);
		/* eslint-enable testing-library/no-container, testing-library/no-node-access */
	} );

	test( 'keeps the title and instructions while only one image is selected', () => {
		const attributes = { ...defaultAttributes, imageAfter: {} };
		const { container } = render( <ImageCompareEdit { ...{ ...defaultProps, attributes } } /> );

		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
		expect( container.querySelector( '.components-placeholder__label' ) ).toHaveTextContent(
			'Image Compare'
		);
		expect( screen.getByRole( 'img', { name: 'Test image one' } ) ).toBeInTheDocument();
		expect( screen.getByText( 'Image after' ) ).toBeInTheDocument();
	} );

	test( 'hides the block icon, title and instructions when both images are selected', () => {
		const { container } = render( <ImageCompareEdit { ...defaultProps } /> );

		// The speak region for the instructions is outside the container, so the container is checked.
		expect( container ).not.toHaveTextContent( 'Image Compare' );
		expect( container ).not.toHaveTextContent( 'Upload or select two images to compare.' );
		// eslint-disable-next-line testing-library/no-container, testing-library/no-node-access
		expect( container.querySelector( '.components-placeholder__label svg' ) ).toBeNull();
	} );

	test( 'displays caption component when selected and images present', () => {
		const attributes = { ...defaultAttributes, caption: undefined };
		render( <ImageCompareEdit { ...{ ...defaultProps, attributes } } /> );

		expect( screen.getByLabelText( 'Write caption' ) ).toBeInTheDocument();
	} );

	test( 'displays caption component when attribute set and block not selected', () => {
		render( <ImageCompareEdit { ...{ ...defaultProps, isSelected: false } } /> );
		const caption = screen.getByLabelText( 'Write caption' );

		expect( caption ).toBeInTheDocument();
		expect( caption ).toHaveTextContent( defaultAttributes.caption );
	} );

	test( 'caption hidden when no value set and block not selected', () => {
		const attributes = { ...defaultAttributes, caption: undefined };
		render( <ImageCompareEdit { ...{ ...defaultProps, attributes, isSelected: false } } /> );

		expect( screen.queryByLabelText( 'Write caption' ) ).not.toBeInTheDocument();
	} );
} );
