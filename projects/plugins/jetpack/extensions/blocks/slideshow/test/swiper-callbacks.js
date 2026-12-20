import { swiperApplyAria } from '../swiper-callbacks';

const slide = () => {
	const element = document.createElement( 'li' );
	element.innerHTML = '<a class="wp-block-jetpack-slideshow_link" href="/about"></a>';
	return element;
};

test( 'keeps links in hidden slides out of the tab order', () => {
	const swiper = {
		activeIndex: 0,
		slides: [ slide(), slide() ],
		a11y: {},
		el: document.createElement( 'div' ),
	};
	const [ first, second ] = swiper.slides.map( element => element.querySelector( 'a' ) );

	swiperApplyAria( swiper );
	expect( first.draggable ).toBe( false );
	expect( first ).not.toHaveAttribute( 'tabindex' );
	expect( second ).toHaveAttribute( 'tabindex', '-1' );

	swiper.activeIndex = 1;
	swiperApplyAria( swiper );
	expect( first ).toHaveAttribute( 'tabindex', '-1' );
	expect( second ).not.toHaveAttribute( 'tabindex' );
} );
