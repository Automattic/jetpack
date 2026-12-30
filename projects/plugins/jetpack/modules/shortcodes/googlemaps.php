<?php
/**
 * Google Maps embeds.
 *
 * Supported formats:
 * <iframe width="425" height="350" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://maps.google.com/maps?f=q&amp;source=s_q&amp;hl=bg&amp;geocode=&amp;q=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1,+%D0%A1%D0%BE%D1%84%D0%B8%D1%8F,+%D0%91%D1%8A%D0%BB%D0%B3%D0%B0%D1%80%D0%B8%D1%8F&amp;sll=37.0625,-95.677068&amp;sspn=40.545434,79.013672&amp;ie=UTF8&amp;hq=&amp;hnear=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1&amp;ll=42.654446,23.372061&amp;spn=0.036864,0.077162&amp;t=h&amp;z=14&amp;output=embed"></iframe><br /><small><a href="http://maps.google.com/maps?f=q&amp;source=embed&amp;hl=bg&amp;geocode=&amp;q=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1,+%D0%A1%D0%BE%D1%84%D0%B8%D1%8F,+%D0%91%D1%8A%D0%BB%D0%B3%D0%B0%D1%80%D0%B8%D1%8F&amp;sll=37.0625,-95.677068&amp;sspn=40.545434,79.013672&amp;ie=UTF8&amp;hq=&amp;hnear=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1&amp;ll=42.654446,23.372061&amp;spn=0.036864,0.077162&amp;t=h&amp;z=14" style="color:#0000FF;text-align:left">Вижте по-голяма карта</a></small>
 * [googlemaps https://maps.google.com/maps?f=q&hl=en&geocode=&q=San+Francisco,+CA&sll=43.469466,-83.998504&sspn=0.01115,0.025942&g=San+Francisco,+CA&ie=UTF8&z=12&iwloc=addr&ll=37.808156,-122.402458&output=embed&s=AARTsJp56EajYksz3JXgNCwT3LJnGsqqAQ&w=425&h=350]
 * [googlemaps https://mapsengine.google.com/map/embed?mid=zbBhkou4wwtE.kUmp8K6QJ7SA&w=640&h=480]
 *
 * @package automattic/jetpack
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 0 );
}

/**
 * Google maps iframe - transforms code that looks like that:
 * <iframe width="425" height="350" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="https://maps.google.com/maps?f=q&amp;source=s_q&amp;hl=bg&amp;geocode=&amp;q=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1,+%D0%A1%D0%BE%D1%84%D0%B8%D1%8F,+%D0%91%D1%8A%D0%BB%D0%B3%D0%B0%D1%80%D0%B8%D1%8F&amp;sll=37.0625,-95.677068&amp;sspn=40.545434,79.013672&amp;ie=UTF8&amp;hq=&amp;hnear=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1&amp;ll=42.654446,23.372061&amp;spn=0.036864,0.077162&amp;t=h&amp;z=14&amp;output=embed"></iframe><br /><small><a href="http://maps.google.com/maps?f=q&amp;source=embed&amp;hl=bg&amp;geocode=&amp;q=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1,+%D0%A1%D0%BE%D1%84%D0%B8%D1%8F,+%D0%91%D1%8A%D0%BB%D0%B3%D0%B0%D1%80%D0%B8%D1%8F&amp;sll=37.0625,-95.677068&amp;sspn=40.545434,79.013672&amp;ie=UTF8&amp;hq=&amp;hnear=%D0%9C%D0%BB%D0%B0%D0%B4%D0%BE%D1%81%D1%82+1&amp;ll=42.654446,23.372061&amp;spn=0.036864,0.077162&amp;t=h&amp;z=14" style="color:#0000FF;text-align:left">Вижте по-голяма карта</a></small>
 * into the [googlemaps http://...] shortcode format
 *
 * @param string $content Post content.
 */
function jetpack_googlemaps_embed_to_short_code( $content ) {

	if ( ! is_string( $content ) || ( ! str_contains( $content, 'maps.google.' ) && 1 !== preg_match( '@google\.[^/]++(?:/map|(*SKIP)(*F))@', $content ) ) ) {
		return $content;
	}

	/*
	 * In these patterns, a URL can't go past its closing quote and a caption can't go past another iframe.
	 * `(*SKIP)(*F)` moves past an iframe tag that doesn't match, along with any openings inside it.
	 */
	$encoded_tag = '(?>[^&]++|&(?!gt;))*+';

	/*
	 * IE and TinyMCE format things differently
	 * &lt;iframe width="425" height="350" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" src="<a href="https://maps.google.co.uk/maps/ms?msa=0&amp;amp;msid=206216869547772496318.0004bf5f0ff25aea47bd9&amp;amp;hl=en&amp;amp;ie=UTF8&amp;amp;t=m&amp;amp;ll=50.91917,-1.398808&amp;amp;spn=0.013225,0.011794&amp;amp;output=embed&quot;&gt;&lt;/iframe&gt;&lt;br">https://maps.google.co.uk/maps/ms?msa=0&amp;amp;msid=206216869547772496318.0004bf5f0ff25aea47bd9&amp;amp;hl=en&amp;amp;ie=UTF8&amp;amp;t=m&amp;amp;ll=50.91917,-1.398808&amp;amp;spn=0.013225,0.011794&amp;amp;output=embed"&gt;&lt;/iframe&gt;&lt;br</a> /&gt;&lt;small&gt;View &lt;a href="<a href="https://maps.google.co.uk/maps/ms?msa=0&amp;amp;msid=206216869547772496318.0004bf5f0ff25aea47bd9&amp;amp;hl=en&amp;amp;ie=UTF8&amp;amp;t=m&amp;amp;ll=50.91917,-1.398808&amp;amp;spn=0.013225,0.011794&amp;amp;source=embed">https://maps.google.co.uk/maps/ms?msa=0&amp;amp;msid=206216869547772496318.0004bf5f0ff25aea47bd9&amp;amp;hl=en&amp;amp;ie=UTF8&amp;amp;t=m&amp;amp;ll=50.91917,-1.398808&amp;amp;spn=0.013225,0.011794&amp;amp;source=embed</a>" style="color:#0000FF;text-align:left"&gt;OARA Membership Discount Map&lt;/a&gt; in a larger map&lt;/small&gt;
	 */
	if ( strpos( $content, 'src="<a href="' ) !== false ) {
		$host   = '(?>[^&"\n.]++|&(?!quot;)|\.(?!google\.))*+';
		$domain = '(?>[^&"\n/]++|&(?!quot;))*+';
		$path   = '(?>[^&"\n?]++|&(?!quot;))*+';
		$query  = '(?>[^&"\n]++|&(?!quot;))++';

		$regexp = '#&lt;iframe\s(?:'
			. "(?>[^&s]++|&(?!gt;)|s(?!rc=\"<a href=\"https?://$host\.google\.$domain/$path\?$query&quot;))*+"
			. "src=\"<a href=\"https?://($host)\.google\.($domain)/($path)\?($query)&quot;"
			. $encoded_tag . '&gt;\s*+&lt;/iframe&gt;&lt;br">[^"]*+"&gt;\s*+&lt;/iframe&gt;'
			. '(?:&lt;br</a>\s*+/&gt;\s*+&lt;small&gt;(?:(?!&lt;/small&gt;|&lt;iframe\s).)*+&lt;/small&gt;)?'
			. "|$encoded_tag(*SKIP)(*F))#i";

		return preg_replace_callback( $regexp, 'jetpack_googlemaps_embed_to_short_code_callback', $content ) ?? $content;
	}

	$url = 'https?://(?>([^"\n]*?)\.google\.)([^"/\n]*+)/([^"?\n]*+)\?([^"\n]++)"';

	$regexp = '#<iframe\s(?:'
		. "(?>[^>]*?src=\"$url)[^>]*+>\s*+</iframe>"
		. '(?:\s*+(?:<br\s*+/?>\s*+)?<small>(?:(?!</small>|<iframe\s).)*+</small>)?'
		. '|[^>]*+(*SKIP)(*F))#i';

	$content = preg_replace_callback( $regexp, 'jetpack_googlemaps_embed_to_short_code_callback', $content ) ?? $content;

	$regexp_ent = '#&lt;iframe\s(?:'
		. '(?>[^&s]++|&(?!gt;)|s(?!rc="https?://(?>[^"\n]*?\.google\.)[^"/\n]*+/[^"?\n]*+\?[^"\n]++"))*+'
		. "src=\"$url$encoded_tag&gt;\s*+&lt;/iframe&gt;"
		. '(?:\s*+(?:&lt;br\s*+/?&gt;\s*+)?&lt;small&gt;(?:(?!&lt;/small&gt;|&lt;iframe\s).)*+&lt;/small&gt;)?'
		. "|$encoded_tag(*SKIP)(*F))#i";

	return preg_replace_callback( $regexp_ent, 'jetpack_googlemaps_embed_to_short_code_callback', $content ) ?? $content;
}

/**
 * Callback transforming a Google Maps iFrame code into a shortcode.
 *
 * @param array $match Array of embed parameters used to build the final URL.
 */
function jetpack_googlemaps_embed_to_short_code_callback( $match ) {

	if ( preg_match( '/\bwidth=[\'"](\d+)(%)?/', $match[0], $width ) ) {
		$percent = ! empty( $width[2] ) ? '%' : '';
		$width   = absint( $width[1] ) . $percent;
	} else {
		$width = 425;
	}

	if ( preg_match( '/\bheight=[\'"](\d+)(%)?/', $match[0], $height ) ) {
		$percent = ! empty( $height[2] ) ? '%' : '';
		$height  = absint( $height[1] ) . $percent;
	} else {
		$height = 350;
	}

	$url = "https://{$match[1]}.google.{$match[2]}/{$match[3]}?{$match[4]}&amp;w={$width}&amp;h={$height}";

	/** This action is documented in modules/shortcodes/youtube.php */
	do_action( 'jetpack_embed_to_shortcode', 'googlemaps', $url );

	// Undo only what pasting as text adds, so a &quot; inside the title can't end it early.
	$html  = str_starts_with( $match[0], '&lt;' ) ? htmlspecialchars_decode( $match[0], ENT_NOQUOTES ) : $match[0];
	$tags  = new WP_HTML_Tag_Processor( $html );
	$text  = $tags->next_tag( 'iframe' ) ? $tags->get_attribute( 'title' ) : null;
	$title = '';
	// A line break would become a literal <br /> once wpautop() runs.
	$text = is_string( $text ) ? trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) ) : '';
	if ( '' !== $text ) {
		// Core's shortcode parser decodes \xNN escapes (stripcslashes); unlike entities, they survive the Classic editor's Visual tab.
		$title = ' title="' . strtr(
			// Unlike esc_attr(), encodes every & so text like "&#91;" stays literal.
			htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ),
			array(
				'\\'     => '\x5c',
				'&quot;' => '\x22',
				'['      => '\x5b',
				']'      => '\x5d',
			)
		) . '"';
	}

	return "[googlemaps $url$title]";
}

if ( jetpack_shortcodes_should_hook_pre_kses() ) {
	add_filter( 'pre_kses', 'jetpack_googlemaps_embed_to_short_code' );
}

/**
 * Display the [googlemaps] shortcode
 *
 * @param array $atts Shortcode attributes.
 */
function jetpack_googlemaps_shortcode( $atts ) {
	if ( ! isset( $atts[0] ) ) {
		return '';
	}

	$params = ltrim( $atts[0], '=' );

	$width  = 425;
	$height = 350;

	if ( preg_match( '!^https?://(www|maps|mapsengine)\.google(\.co|\.com)?(\.[a-z]+)?/.*?(\?.+)!i', $params, $match ) ) {
		$url_parts = wp_parse_url( $params );
		if ( ! is_array( $url_parts ) || empty( $url_parts['host'] ) ) {
			return '';
		}

		$base_url     = ( $url_parts['scheme'] ?? 'https' ) . '://' . $url_parts['host'] . ( $url_parts['path'] ?? '' );
		$query_string = $url_parts['query'] ?? '';

		// Convert separator-position `&amp;` (and `&amp;amp;` etc.) to `&` so parse_str() can split parameters,
		// but leave entity-encoded ampersands inside values alone — those are handled after parse_str().
		$query_string = preg_replace( '/&(?:amp;)+(?=[a-zA-Z_][a-zA-Z0-9_]*=)/', '&', $query_string );

		// Any `&amp;` left at this point sits inside a value. Encode the leading `&` so parse_str() does not
		// split on it; the trailing `amp;` is decoded back to `&` after parse_str() runs.
		$query_string = str_replace( '&amp;', '%26amp;', $query_string );

		parse_str( $query_string, $arg );

		unset( $arg['hq'] );

		if ( isset( $arg['w'] ) ) {
			$w_value = (string) $arg['w'];
			$percent = str_ends_with( $w_value, '%' ) ? '%' : '';
			$width   = absint( $w_value ) . $percent;
			unset( $arg['w'] );
		}

		if ( isset( $arg['h'] ) ) {
			$height = (int) $arg['h'];
			unset( $arg['h'] );
		}

		// Restore parse_str()'s underscore-mangled keys (e.g. `f.q` → `f_q` → `f.q`) and decode any
		// HTML entities that survived inside values, so http_build_query() encodes the real characters.
		$rebuilt = array();
		foreach ( $arg as $key => $value ) {
			$key = str_replace( '_', '.', (string) $key );
			if ( is_string( $value ) ) {
				$value = preg_replace( '/&(?:amp;)+/', '&', $value );
			}
			$rebuilt[ $key ] = $value;
		}

		$query = http_build_query( $rebuilt, '', '&amp;', PHP_QUERY_RFC3986 );

		$url = $base_url . ( '' !== $query ? '?' . $query : '' );
		$url = str_replace( 'http://', 'https://', $url );

		$css_class = 'googlemaps';

		if ( ! empty( $atts['align'] ) && in_array( strtolower( $atts['align'] ), array( 'left', 'center', 'right' ), true ) ) {
			$atts['align'] = strtolower( $atts['align'] );

			if ( 'left' === $atts['align'] ) {
				$css_class .= ' alignleft';
			} elseif ( 'center' === $atts['align'] ) {
				$css_class .= ' aligncenter';
			} elseif ( 'right' === $atts['align'] ) {
				$css_class .= ' alignright';
			}
		}

		$sandbox = class_exists( 'Jetpack_AMP_Support' ) && Jetpack_AMP_Support::is_amp_request()
			? 'sandbox="allow-popups allow-scripts allow-same-origin"'
			: '';

		// wpautop() turns line breaks typed inside the title into <br /> and <p> tags.
		$title = trim( (string) preg_replace( '#(?:</?(?:br|p)\b[^>]*>|\s)+#i', ' ', (string) ( $atts['title'] ?? '' ) ) );
		// Decoded first, so a title of only &nbsp; still gets the default.
		$title = preg_match( '/[^\s\x{00A0}]/u', html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ? $title : __( 'Google Maps', 'jetpack' );

		return sprintf(
			'<div class="%1$s">
				<iframe title="%6$s" width="%2$s" height="%3$d" frameborder="0" scrolling="no" marginheight="0" marginwidth="0" %5$s src="%4$s"></iframe>
			</div>',
			esc_attr( $css_class ),
			esc_attr( (string) $width ),
			absint( $height ),
			esc_url( $url ),
			$sandbox,
			esc_attr( $title )
		);
	}
}
add_shortcode( 'googlemaps', 'jetpack_googlemaps_shortcode' );
