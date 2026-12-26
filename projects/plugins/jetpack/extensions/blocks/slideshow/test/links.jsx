import { render, screen, fireEvent } from '@testing-library/react';
import { createBlock } from '@wordpress/blocks';
import { PanelControls } from '../controls';
import isSafeLink from '../is-safe-link';
import Slideshow from '../slideshow';
import transforms from '../transforms';

jest.mock( '@wordpress/blocks', () => ( {
	...jest.requireActual( '@wordpress/blocks' ),
	createBlock: jest.fn(),
} ) );

const images = [
	{ alt: 'Tree 1', id: '1', url: 'http://localhost/tree1.jpeg' },
	{ alt: 'Tree 2', id: '2', url: 'http://localhost/tree2.jpeg' },
];

describe( 'isSafeLink', () => {
	test.each( [ 'https://example.com', '/contact', '#top', 'mailto:a@example.com', 'tel:+5561' ] )(
		'allows %s',
		url => expect( isSafeLink( url ) ).toBe( true )
	);

	test.each( [
		'',
		'  ',
		undefined,
		'javascript:alert(1)',
		'JaVa\tScript:alert(1)',
		'data:text/html,x',
	] )( 'rejects %p', url => expect( isSafeLink( url ) ).toBe( false ) );
} );

describe( 'Slide links', () => {
	// Static markup only: Swiper is not needed to check what gets saved.
	const markup = props => {
		const slideshow = new Slideshow( { effect: 'slide', ...props } );
		return render( slideshow.render() ).container;
	};

	test( 'wraps only the images that have a safe link', () => {
		const container = markup( {
			images: [
				{ ...images[ 0 ], customLink: 'https://example.com' },
				{ ...images[ 1 ], customLink: 'javascript:alert(1)' },
			],
		} );
		const links = container.querySelectorAll( '.wp-block-jetpack-slideshow_link' );

		expect( links ).toHaveLength( 1 );
		expect( links[ 0 ] ).toHaveAttribute( 'href', 'https://example.com' );
		expect( links[ 0 ] ).toContainElement( screen.getByAltText( 'Tree 1' ) );
	} );

	test( 'keeps the previous markup when there is no link', () => {
		const container = markup( { images } );

		expect( container.querySelectorAll( 'figure > img' ) ).toHaveLength( 2 );
		expect( container.querySelector( '.wp-block-jetpack-slideshow_link' ) ).toBeNull();
	} );

	test( 'saves the link typed for one slide', () => {
		const setAttributes = jest.fn();
		render(
			<PanelControls
				attributes={ { images } }
				imageSizeOptions={ [] }
				onChangeImageSize={ jest.fn() }
				setAttributes={ setAttributes }
			/>
		);
		fireEvent.click( screen.getByRole( 'button', { name: 'Links' } ) );
		fireEvent.change( screen.getByLabelText( 'Link for slide 2' ), {
			target: { value: '/about' },
		} );

		expect( setAttributes ).toHaveBeenCalledWith( {
			images: [ images[ 0 ], { ...images[ 1 ], customLink: '/about' } ],
		} );
	} );
} );

test( 'leaves draggable out of the saved markup, where KSES would strip it', () => {
	const slideshow = new Slideshow( {
		effect: 'slide',
		images: [ { ...images[ 0 ], customLink: '/about' } ],
	} );
	const { container } = render( slideshow.render() );

	expect( container.querySelector( '.wp-block-jetpack-slideshow_link' ) ).not.toHaveAttribute(
		'draggable'
	);
} );

test( 'adds https to a www link when the field loses focus', () => {
	const setAttributes = jest.fn();
	render(
		<PanelControls
			attributes={ { images: [ { ...images[ 0 ], customLink: 'www.example.com' } ] } }
			imageSizeOptions={ [] }
			onChangeImageSize={ jest.fn() }
			setAttributes={ setAttributes }
		/>
	);
	fireEvent.click( screen.getByRole( 'button', { name: 'Links' } ) );
	fireEvent.blur( screen.getByLabelText( 'Link for slide 1' ) );

	expect( setAttributes ).toHaveBeenCalledWith( {
		images: [ { ...images[ 0 ], customLink: 'https://www.example.com' } ],
	} );
} );

test( 'does not rebuild Swiper when only a link changes', () => {
	const slideshow = new Slideshow( {
		effect: 'slide',
		images: [ { ...images[ 0 ], customLink: '/about' } ],
	} );
	slideshow.swiperInstance = { destroy: jest.fn(), update: jest.fn(), slides: [] };

	slideshow.componentDidUpdate( { ...slideshow.props, images: [ images[ 0 ] ] } );

	expect( slideshow.swiperInstance.destroy ).not.toHaveBeenCalled();
} );

test( 'keeps custom links when Image blocks are turned into a slideshow', () => {
	createBlock.mockClear();
	const [ { transform } ] = transforms.from;
	transform( [
		{ ...images[ 0 ], href: '/about', linkDestination: 'custom' },
		{ ...images[ 1 ], href: images[ 1 ].url, linkDestination: 'media' },
	] );
	const [ , attributes ] = createBlock.mock.calls[ 0 ];

	expect( attributes.images.map( ( { customLink } ) => customLink ) ).toEqual( [
		'/about',
		undefined,
	] );
} );
