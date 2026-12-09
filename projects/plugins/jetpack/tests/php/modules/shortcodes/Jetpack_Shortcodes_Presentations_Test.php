<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

/**
 * @covers \Presentations
 */
#[CoversClass( Presentations::class )]
class Jetpack_Shortcodes_Presentations_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_presentations_presentation_exists() {
		$this->assertTrue( shortcode_exists( 'presentation' ) );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_presentations_slide_exists() {
		$this->assertTrue( shortcode_exists( 'slide' ) );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_presentations_presentation() {
		$content = '[presentation]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
	}

	/**
	 * Slide content, and the markup it should be rendered as.
	 *
	 * @return array
	 */
	public static function get_slide_content() {
		return array(
			'step with a URL'         => array(
				'<a class="step" href="/page/">Text</a>',
				'<a class="step">Text</a>',
			),
			'step with a data URL'    => array(
				'<div class="step" data-src="/page/" data-x="10">Text</div>',
				'<div class="step" data-x="10">Text</div>',
			),
			'several classes'         => array(
				'<a class="one step two" href="/page/">Text</a>',
				'<a class="one step two">Text</a>',
			),
			'uppercase'               => array(
				"<A HREF='/page/' CLASS='STEP'>Text</A>",
				"<A CLASS='STEP'>Text</A>",
			),
			'nested and unquoted'     => array(
				'<div><p><a href=/page/ class=step>Text</a></p></div>',
				'<div><p><a class=step>Text</a></p></div>',
			),
			'markup in selectors'     => array(
				'<div class="step" data-next="&lt;b&gt;" data-prev="&lt;b&gt;" data-delegate="&lt;b&gt;"><p data-jmpress="fade after &lt;b&gt;">Text</p></div>',
				'<div class="step"><p>Text</p></div>',
			),
			'other ways to write <'   => array(
				"<div class='step' data-next='&#60;b&#62;' data-jmpress='fade after &lt;b>'>Text</div>",
				"<div class='step'>Text</div>",
			),
			'not a step'              => array(
				'<p data-src="/page/" data-next="&lt;b&gt;" data-jmpress="fade after &lt;b&gt;">Text</p>',
				'<p data-src="/page/" data-next="&lt;b&gt;">Text</p>',
			),
			'internal data'           => array(
				'<p data-step-data="{}" data-substeps-data="{}" data-_template_="{}" data-_applied_template_="{}" data-other="1">Text</p>',
				'<p data-other="1">Text</p>',
			),
			'plain selectors'         => array(
				'<div class="step" data-next="#a &gt; .b" data-prev="#c"><p data-jmpress="fade after #d">Text</p></div>',
				'<div class="step" data-next="#a &gt; .b" data-prev="#c"><p data-jmpress="fade after #d">Text</p></div>',
			),
			'link that is not a step' => array(
				'<p class="steps"><a class="first-step" href="/page/">Text</a></p>',
				'<p class="steps"><a class="first-step" href="/page/">Text</a></p>',
			),
		);
	}

	/**
	 * Slides keep their links, and steps keep only the attributes presentations support.
	 *
	 * @dataProvider get_slide_content
	 *
	 * @param string $content  Slide content.
	 * @param string $expected Expected markup.
	 */
	#[DataProvider( 'get_slide_content' )]
	public function test_shortcodes_presentations_slide_content( $content, $expected ) {
		$html = apply_shortcodes( "[presentation][slide]{$content}[/slide][/presentation]" );
		$html = preg_replace( array( '/\s+/', '/ >/' ), array( ' ', '>' ), $html );

		$this->assertStringContainsString( '<div class="slide-content">' . $expected . '</div>', $html );
		$this->assertStringContainsString( 'data-scale="1"', $html );
	}
}
