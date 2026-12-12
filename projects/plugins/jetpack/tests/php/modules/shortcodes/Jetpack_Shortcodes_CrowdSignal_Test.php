<?php

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/trait.http-request-cache.php';

/**
 * Test class for CrowdsignalShortcode
 *
 * @covers CrowdsignalShortcode
 * @covers ::crowdsignal_link
 */
#[CoversClass( CrowdsignalShortcode::class )]
#[CoversFunction( 'crowdsignal_link' )]
class Jetpack_Shortcodes_CrowdSignal_Test extends WP_UnitTestCase {
	use \Automattic\Jetpack\PHPUnit\WP_UnitTestCase_Fix;
	use Automattic\Jetpack\Tests\HttpRequestCacheTrait;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();

		// Register the scripts needed by the shortcode.
		CrowdsignalShortcode::register_scripts();
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_crowdsignal_exists() {
		$this->assertTrue( shortcode_exists( 'crowdsignal' ) );
		$this->assertTrue( shortcode_exists( 'polldaddy' ) );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_crowdsignal() {
		$content = '[crowdsignal]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
	}

	/**
	 * @author scotchfield
	 * @since 3.2
	 */
	public function test_shortcodes_polldaddy() {
		$content = '[polldaddy]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertNotEquals( $content, $shortcode_content );
	}

	/**
	 * Test a basic legacy Polldaddy poll.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_polldaddy_poll() {
		$id      = 9541291;
		$content = '[polldaddy poll=' . $id . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals(
			sprintf(
				'<a name="pd_a_%1$d"></a><div class="CSS_Poll PDS_Poll" id="PDI_container%1$d" data-settings="{&quot;url&quot;:&quot;https://secure.polldaddy.com/p/%1$d.js&quot;}" style=""></div><div id="PD_superContainer"></div><noscript><a href="https://polldaddy.com/p/%1$d" target="_blank" rel="noopener noreferrer">Take Our Poll</a></noscript>',
				$id
			),
			$shortcode_content
		);
		$this->assertTrue( wp_script_is( 'crowdsignal-shortcode', 'enqueued' ) );
	}

	/**
	 * Test a basic Crowdsignal poll.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_crowdsignal_poll() {
		$id      = 9541291;
		$content = '[crowdsignal poll=' . $id . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals(
			sprintf(
				'<a name="pd_a_%1$d"></a><div class="CSS_Poll PDS_Poll" id="PDI_container%1$d" data-settings="{&quot;url&quot;:&quot;https://secure.polldaddy.com/p/%1$d.js&quot;}" style=""></div><div id="PD_superContainer"></div><noscript><a href="https://poll.fm/%1$d" target="_blank" rel="noopener noreferrer">Take Our Poll</a></noscript>',
				$id
			),
			$shortcode_content
		);
		$this->assertTrue( wp_script_is( 'crowdsignal-shortcode', 'enqueued' ) );
	}

	/**
	 * Test a Crowdsignal slider poll (sticks to the bottom right corner of the page).
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_crowdsignal_poll_slider() {
		$id      = 9541291;
		$content = '[crowdsignal poll=' . $id . ' type="slider"]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals(
			sprintf(
				'<div class="cs-embed pd-embed" data-settings="{&quot;type&quot;:&quot;slider&quot;,&quot;embed&quot;:&quot;poll&quot;,&quot;delay&quot;:100,&quot;visit&quot;:&quot;single&quot;,&quot;id&quot;:%1$d,&quot;site&quot;:&quot;crowdsignal.com&quot;}"></div><noscript><a href="https://poll.fm/%1$d" target="_blank" rel="noopener noreferrer">Take Our Poll</a></noscript>',
				$id
			),
			$shortcode_content
		);
		$this->assertTrue( wp_script_is( 'crowdsignal-survey', 'enqueued' ) );
	}

	/**
	 * Test a basic legacy Polldaddy survey.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_polldaddy_survey() {
		$id      = '7676FB1FF2B56CE9';
		$content = '[polldaddy survey=' . $id . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals(
			sprintf(
				'<a class="cs-embed pd-embed" href="https://polldaddy.com/s/%1$s" data-settings="{&quot;title&quot;:&quot;Take Our Survey&quot;,&quot;type&quot;:&quot;button&quot;,&quot;text_color&quot;:&quot;000000&quot;,&quot;back_color&quot;:&quot;FFFFFF&quot;,&quot;id&quot;:&quot;%1$s&quot;,&quot;site&quot;:&quot;polldaddy.com&quot;}">Take Our Survey</a>',
				$id
			),
			$shortcode_content
		);
		$this->assertTrue( wp_script_is( 'crowdsignal-survey', 'enqueued' ) );
	}

	/**
	 * Test a basic Crowdsignal survey.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_crowdsignal_survey() {
		$id      = '7676FB1FF2B56CE9';
		$content = '[crowdsignal survey=' . $id . ']';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals(
			sprintf(
				'<a class="cs-embed pd-embed" href="https://survey.fm/%1$s" data-settings="{&quot;title&quot;:&quot;Take Our Survey&quot;,&quot;type&quot;:&quot;button&quot;,&quot;text_color&quot;:&quot;000000&quot;,&quot;back_color&quot;:&quot;FFFFFF&quot;,&quot;id&quot;:&quot;%1$s&quot;,&quot;site&quot;:&quot;crowdsignal.com&quot;}">Take Our Survey</a>',
				$id
			),
			$shortcode_content
		);
		$this->assertTrue( wp_script_is( 'crowdsignal-survey', 'enqueued' ) );
	}

	/**
	 * Test a Crowdsignal survey in an iFrame.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_crowdsignal_survey_iframe() {
		$id      = '7676FB1FF2B56CE9';
		$content = '[crowdsignal survey=' . $id . ' type="iframe" width="400" height="600"]';

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals(
			sprintf(
				'<iframe src="https://survey.fm/%1$s?iframe=1" frameborder="0" width="400" height="600" scrolling="auto" allowtransparency="true" marginheight="0" marginwidth="0"><a href="https://survey.fm/%1$s" target="_blank" rel="noopener noreferrer">Take Our Survey</a></iframe>',
				$id
			),
			$shortcode_content
		);
	}

	/**
	 * Test a Crowdsignal survey in an iFrame, using a custom domain name, and a custom title.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_crowdsignal_survey_iframe_customdomain() {
		$id      = '7676FB1FF2B56CE9';
		$domain  = 'jeherve';
		$name    = 'a-survey';
		$title   = 'A test survey';
		$content = sprintf(
			'[crowdsignal survey="%1$s" type="iframe" width="400" height="auto" domain="%2$s" id="%3$s" title="%4$s"]',
			$id,
			$domain,
			$name,
			$title
		);

		$shortcode_content = apply_shortcodes( $content );

		$this->assertEquals(
			sprintf(
				'<div class="cs-embed pd-embed" data-settings="{&quot;type&quot;:&quot;iframe&quot;,&quot;auto&quot;:true,&quot;domain&quot;:&quot;%2$s.survey.fm/&quot;,&quot;id&quot;:&quot;%3$s&quot;,&quot;site&quot;:&quot;crowdsignal.com&quot;}"></div><noscript><a href="https://survey.fm/%1$s" target="_blank" rel="noopener noreferrer">%4$s</a></noscript>',
				$id,
				$domain,
				$name,
				$title
			),
			$shortcode_content
		);
		$this->assertTrue( wp_script_is( 'crowdsignal-survey', 'enqueued' ) );
	}

	/**
	 * Test a basic legacy Polldaddy rating.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_polldaddy_rating() {
		global $post;

		$id      = 8755352;
		$content = '[polldaddy rating=' . $id . ']';
		$post    = self::factory()->post->create_and_get( array( 'post_content' => $content ) );

		setup_postdata( $post );
		ob_start();
		the_content();
		$actual = ob_get_clean();
		$this->assertStringContainsString(
			sprintf(
				'<div class="cs-rating pd-rating" id="pd_rating_holder_%1$d_post_%2$d"></div>',
				$id,
				$post->ID
			),
			$actual
		);
		wp_reset_postdata();
	}

	/**
	 * Test a basic Crowdsignal rating.
	 *
	 * @since 7.4.0
	 */
	public function test_shortcodes_crowdsignal_rating() {
		global $post;

		$id      = 8755352;
		$content = '[crowdsignal rating=' . $id . ']';
		$post    = self::factory()->post->create_and_get( array( 'post_content' => $content ) );

		setup_postdata( $post );
		ob_start();
		the_content();
		$actual = ob_get_clean();
		$this->assertStringContainsString(
			sprintf(
				'<div class="cs-rating pd-rating" id="pd_rating_holder_%1$d_post_%2$d"></div>',
				$id,
				$post->ID
			),
			$actual
		);
		wp_reset_postdata();
	}

	/**
	 * Test that a rating passes its title to rating.js as plain text, not URL-encoded.
	 *
	 * @since $$next-version$$
	 */
	public function test_shortcodes_crowdsignal_rating_title_is_not_url_encoded() {
		update_option( 'polldaddy_load_poll_inline', true );

		do_shortcode( '[crowdsignal rating=8755352 title="Apprenez à votre IA : Don&#8217;t panic"]' );

		preg_match( '/PDRTJS_settings_\w+=(\{.*?\});/', wp_scripts()->get_inline_script_data( 'crowdsignal-rating', 'before' ), $matches );
		$settings = json_decode( $matches[1], true );
		$this->assertIsArray( $settings );

		$this->assertSame( 'Apprenez à votre IA : Don’t panic', $settings['title'] );
	}

	/**
	 * Test that the crowdsignal_link function prevents XSS attacks by not processing URLs inside HTML tags.
	 *
	 * This test verifies that malicious URLs embedded in HTML attributes are not processed
	 * by the crowdsignal_link function, preventing potential XSS vulnerabilities.
	 *
	 * @since 15.1
	 */
	public function test_crowdsignal_link_xss_prevention() {
		// Use the reporter's payload format with URLs on separate lines to trigger the regex
		$malicious_content = "<a title='\nhttps://a\"b\"c\"d\"e.survey.fm/' data-title=\"abc\nhttps://a'b'c'd'e.survey.fm/ tabindex=1 id=1 autofocus=1 onfocus=alert(1) \" class='a\"b\"c/def'>test</a>";

		// Test that the malicious content is processed by crowdsignal_link
		$processed_content = crowdsignal_link( $malicious_content );

		// With the secure jetpack_preg_replace_outside_tags, URLs inside HTML tags should NOT be processed
		// This prevents the XSS vulnerability
		$this->assertEquals( $malicious_content, $processed_content );

		// Verify that no shortcode was generated from the malicious URLs
		$this->assertStringNotContainsString( '[crowdsignal', $processed_content );
		$this->assertStringNotContainsString( 'type="iframe"', $processed_content );
		$this->assertStringNotContainsString( 'survey="true"', $processed_content );

		// The URLs inside HTML attributes should remain unchanged
		$this->assertStringContainsString( 'title=\'', $processed_content );
		$this->assertStringContainsString( 'data-title="abc', $processed_content );
	}

	/**
	 * Gets content with survey.fm links, and the expected result.
	 *
	 * @return array[] The test data.
	 */
	public static function get_survey_links() {
		return array(
			'link on its own line'       => array( "a\nhttps://7iger.survey.fm/test-embed\nb", 'a[crowdsignal type="iframe" survey="true" height="auto" domain="7iger" id="test-embed"]b' ),
			'domain across a line break' => array( "https://a\nb.survey.fm/x", "https://a\nb.survey.fm/x" ),
		);
	}

	/**
	 * Test that survey.fm links on their own line become shortcodes, and the domain stays on that line.
	 *
	 * @dataProvider get_survey_links
	 *
	 * @param string $content  The content.
	 * @param string $expected The expected content.
	 */
	#[DataProvider( 'get_survey_links' )]
	public function test_crowdsignal_link_survey( $content, $expected ) {
		$this->assertSame( $expected, crowdsignal_link( $content ) );
	}
}
