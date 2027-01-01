<?php
/**
 * WordPress.com HTML email template for the emails an Atomic site sends itself.
 *
 * Markup and inline CSS are copied from the WordPress.com `wpcom-2022` email
 * theme (html-emails/themes/wpcom-2022/html/component-*.php in wpcom).
 *
 * @package wpcomsh
 */

// Template colours and fonts.
const WPCOMSH_EMAIL_TEMPLATE_TEXT_COLOR  = '#1e1e1e';
const WPCOMSH_EMAIL_TEMPLATE_MUTED_COLOR = '#50575e';
const WPCOMSH_EMAIL_TEMPLATE_LINK_COLOR  = '#3858E9';
const WPCOMSH_EMAIL_TEMPLATE_FONT        = "-apple-system, BlinkMacSystemFont, 'SF Pro Text', 'Helvetica Neue', Helvetica, Arial, sans-serif";
const WPCOMSH_EMAIL_TEMPLATE_MONO_FONT   = "'Roboto Mono', ui-monospace, Menlo, Consolas, monospace";

/**
 * Render a full HTML email in the WordPress.com template.
 *
 * @param array $args {
 *     Parts of the email.
 *
 *     @type string $subject   Email subject, used as the document title.
 *     @type string $heading   Visible title. Defaults to the subject without its "[Site] " prefix.
 *     @type string $body      Body HTML, already escaped. Build it with the helpers below.
 *     @type array  $button    Optional main action after the body, with `label` and `url` keys.
 *     @type string $preheader Optional inbox preview text.
 * }
 * @return string
 */
function wpcomsh_email_template_render( array $args ) {
	$subject   = (string) ( $args['subject'] ?? '' );
	$heading   = (string) ( $args['heading'] ?? wpcomsh_email_template_heading_from_subject( $subject ) );
	$body      = (string) ( $args['body'] ?? '' );
	$preheader = (string) ( $args['preheader'] ?? '' );

	if ( ! empty( $args['button']['url'] ) && ! empty( $args['button']['label'] ) ) {
		$body .= wpcomsh_email_template_button( $args['button']['label'], $args['button']['url'] );
	}

	$align = is_rtl() ? 'right' : 'left';
	$dir   = is_rtl() ? 'rtl' : 'ltr';

	ob_start();
	?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
<head>
	<title><?php echo esc_html( $subject ); ?></title>
	<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="x-apple-disable-message-reformatting">
	<style>
		* { box-sizing: border-box; }
		body { margin: 0; padding: 0; background-color: #eeeeee !important; }
		a[x-apple-data-detectors] { color: inherit !important; text-decoration: inherit !important; }
		p { line-height: inherit; }
		@media (max-width: 620px) {
			.row-content { width: 100% !important; }
			.column { padding-left: 24px !important; padding-right: 24px !important; }
			.responsive-heading { font-size: 26px !important; line-height: 32px !important; }
		}
	</style>
</head>
<body style="background-color: #eeeeee; margin: 0; padding: 2px; -webkit-text-size-adjust: none; text-size-adjust: none;">
	<?php if ( '' !== $preheader ) : ?>
	<div class="preheader" style="display:none; font-size:1px; color:#333333; line-height:1px; max-height:0px; max-width:0px; opacity:0; overflow:hidden;"><?php echo esc_html( $preheader ); ?></div>
	<?php endif; ?>
	<table class="nl-container" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation" style="mso-table-lspace: 0pt; mso-table-rspace: 0pt; background-color: #eeeeee;">
		<tbody>
			<tr>
				<td>
					<table class="row-content stack" align="center" border="0" cellpadding="0" cellspacing="0" role="presentation" style="mso-table-lspace: 0pt; mso-table-rspace: 0pt; background-color: #ffffff; color: #000000; width: 600px;" width="600">
						<tbody>
							<tr>
								<td class="column column-1" width="100%" style="text-align: <?php echo esc_attr( $align ); ?>; mso-table-lspace: 0pt; mso-table-rspace: 0pt; font-weight: 400; background-color: #ffffff; padding: 40px 48px; vertical-align: top; font-family: <?php echo esc_attr( WPCOMSH_EMAIL_TEMPLATE_FONT ); ?>; font-size: 16px; line-height: 24px; color: <?php echo esc_attr( WPCOMSH_EMAIL_TEMPLATE_TEXT_COLOR ); ?>;">
									<div align="<?php echo esc_attr( $align ); ?>" style="line-height: 10px; padding-bottom: 40px;">
										<img src="https://s0.wordpress.com/i/emails/marketing/wpcom/2024/WP-bb-logo.png" style="display: block; height: 23px; border: 0; width: 170px; max-width: 100%;" width="170" height="23" alt="<?php esc_attr_e( 'WordPress.com Logo and Wordmark', 'wpcomsh' ); ?>" title="<?php esc_attr_e( 'WordPress.com Logo and Wordmark', 'wpcomsh' ); ?>">
									</div>
									<?php if ( '' !== $heading ) : ?>
									<h1 class="responsive-heading" style="margin: 0 0 24px; font-family: <?php echo esc_attr( WPCOMSH_EMAIL_TEMPLATE_FONT ); ?>; font-size: 32px; line-height: 40px; font-weight: 500; color: <?php echo esc_attr( WPCOMSH_EMAIL_TEMPLATE_TEXT_COLOR ); ?>; text-align: <?php echo esc_attr( $align ); ?>;"><?php echo esc_html( $heading ); ?></h1>
									<?php endif; ?>
									<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from the escaping helpers below. ?>
								</td>
							</tr>
						</tbody>
					</table>
					<?php echo wpcomsh_email_template_footer(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
				</td>
			</tr>
		</tbody>
	</table>
</body>
</html>
	<?php
	return (string) ob_get_clean();
}

/**
 * The template's footer (component-footer.php) with the app, unsubscribe and learn blocks hidden.
 *
 * @return string
 */
function wpcomsh_email_template_footer() {
	$align       = is_rtl() ? 'right' : 'left';
	$bg          = '#f6f7f7';
	$link_style  = 'text-decoration: underline; text-underline-offset: 4px; color: ' . WPCOMSH_EMAIL_TEMPLATE_LINK_COLOR . ';';
	$text_style  = "margin: 0; font-size: 12px; text-align: {$align}; letter-spacing: normal; font-weight: 600;";
	$wrap_style  = "font-size: 12px; mso-line-height-alt: 21.6px; color: #101517; line-height: 19.2px; font-family: Inter, 'Helvetica Neue', Helvetica, Arial, sans-serif;";
	$row_open    = static function ( $top, $bottom ) use ( $bg, $align ) {
		return '<table class="row-content stack" align="center" border="0" cellpadding="0" cellspacing="0" role="presentation" style="mso-table-lspace: 0pt; mso-table-rspace: 0pt; background-color: ' . $bg . '; color: #000000; width: 600px;" width="600"><tbody><tr><td class="column column-1" width="100%" style="text-align: ' . $align . '; mso-table-lspace: 0pt; mso-table-rspace: 0pt; font-weight: 400; background-color: ' . $bg . '; padding-left: 48px; padding-right: 48px; vertical-align: top; padding-top: ' . $top . 'px; padding-bottom: ' . $bottom . 'px;">';
	};
	$row_close   = '</td></tr></tbody></table>';
	$support_url = 'https://wordpress.com/support/?utm_source=email&utm_medium=email&utm_campaign=email_footer';
	$contact_url = 'https://wordpress.com/sites?help-center=home&utm_source=email&utm_medium=email&utm_campaign=email_footer';
	$social      = array(
		array( 'https://twitter.com/wordpressdotcom', 'wpcom-social-x-2x.png', __( 'WordPress.com on X', 'wpcomsh' ) ),
		array( 'https://www.facebook.com/WordPresscom', 'wpcom-social-fb-2x.png', __( 'WordPress.com on Facebook', 'wpcomsh' ) ),
		array( 'https://www.instagram.com/wordpressdotcom', 'wpcom-social-ig-2x.png', __( 'WordPress.com on Instagram', 'wpcomsh' ) ),
		array( 'https://www.youtube.com/c/WordPressdotcom', 'wpcom-social-yt-2x.png', __( 'WordPress.com on YouTube', 'wpcomsh' ) ),
	);
	$logo_alt    = __( 'WordPress.com Logo and Wordmark', 'wpcomsh' );

	$html  = $row_open( 50, 0 ) . $row_close;
	$html .= $row_open( 0, 12 );
	$html .= '<div align="' . $align . '" style="line-height: 10px; padding-bottom: 12px;"><a href="https://wordpress.com" target="_blank" style="outline:none" tabindex="-1"><img src="https://s0.wordpress.com/i/emails/marketing/wpcom/2024/WP-bb-logo.png" style="display: block; height: 20.23px; border: 0; width: 150px; max-width: 100%;" width="150" height="20.23" alt="' . esc_attr( $logo_alt ) . '" title="' . esc_attr( $logo_alt ) . '"></a></div>';
	$html .= '<div style="padding-bottom: 5px; ' . $wrap_style . '">';
	$html .= '<p style="' . $text_style . ' padding-bottom: 8px;">' . sprintf(
		/* translators: %s: "Support Center" link. */
		esc_html__( 'Get answers in the %s.', 'wpcomsh' ),
		'<a href="' . esc_url( $support_url ) . '" target="_blank" rel="noopener" style="' . $link_style . '">' . esc_html__( 'Support Center', 'wpcomsh' ) . '</a>'
	) . '</p>';
	$html .= '<p style="' . $text_style . '">' . sprintf(
		/* translators: %s: "Contact us" link. */
		esc_html__( 'Have a question? %s.', 'wpcomsh' ),
		'<a href="' . esc_url( $contact_url ) . '" target="_blank" rel="noopener" style="' . $link_style . '">' . esc_html__( 'Contact us', 'wpcomsh' ) . '</a>'
	) . '</p>';
	$html .= '</div>' . $row_close;

	$html .= $row_open( 10, 0 );
	$html .= '<table class="social-table" width="152" border="0" cellpadding="0" cellspacing="0" role="presentation" style="mso-table-lspace: 0pt; mso-table-rspace: 0pt; display: inline-block; margin-top: 10px; margin-bottom: 12px;"><tr>';
	foreach ( $social as $i => $network ) {
		$padding = 0 === $i ? ( is_rtl() ? '0 0 0 10px' : '0 10px 0 0' ) : '0 10px';
		$html   .= '<td style="padding: ' . $padding . ';"><a href="' . esc_url( $network[0] . '?utm_source=email&utm_medium=email&utm_campaign=email_footer' ) . '" target="_blank"><img src="' . esc_url( 'https://s0.wordpress.com/i/emails/marketing/wpcom/footer/' . $network[1] ) . '" width="24" height="24" alt="' . esc_attr( $network[2] ) . '" title="' . esc_attr( $network[2] ) . '" style="display: block; height: auto; border: 0;"></a></td>';
	}
	$html .= '</tr></table>' . $row_close;

	$html .= $row_open( 0, 40 );
	$html .= '<div style="' . $wrap_style . ' line-height: 18px;"><p style="margin: 0; font-size: 12px; text-align: ' . $align . '; letter-spacing: normal;"><span style="font-weight: 600;">Automattic, Inc</span>. - 60 29th St. #343, San Francisco, CA 94110</p></div>';
	$html .= $row_close;

	return $html;
}

/**
 * Drop a leading "[Site name] " from a subject so it reads as a title.
 *
 * @param string $subject Email subject.
 * @return string
 */
function wpcomsh_email_template_heading_from_subject( $subject ) {
	return trim( (string) preg_replace( '/^\s*\[[^\]]*\]\s*/u', '', (string) $subject ) );
}

/**
 * A body paragraph.
 *
 * @param string $html  Escaped inline HTML.
 * @param string $style Extra inline CSS, e.g. a smaller muted size.
 * @return string
 */
function wpcomsh_email_template_paragraph( $html, $style = '' ) {
	$align = is_rtl() ? 'right' : 'left';
	return '<p style="margin: 0 0 16px; font-family: ' . esc_attr( WPCOMSH_EMAIL_TEMPLATE_FONT ) . '; font-size: 16px; line-height: 24px; color: ' . WPCOMSH_EMAIL_TEMPLATE_TEXT_COLOR . '; text-align: ' . $align . '; overflow-wrap: anywhere; ' . esc_attr( $style ) . '">' . $html . '</p>';
}

/**
 * A link in the template's link colour.
 *
 * @param string      $url  Destination.
 * @param string|null $text Visible text. Defaults to the URL.
 * @return string
 */
function wpcomsh_email_template_link( $url, $text = null ) {
	return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener" style="color: ' . WPCOMSH_EMAIL_TEMPLATE_LINK_COLOR . '; text-decoration: none; word-break: break-word;">' . esc_html( null === $text ? $url : $text ) . '</a>';
}

/**
 * The template's primary button (component-button.php, default variant).
 *
 * @param string $label Button text.
 * @param string $url   Destination.
 * @return string
 */
function wpcomsh_email_template_button( $label, $url ) {
	$bg = WPCOMSH_EMAIL_TEMPLATE_LINK_COLOR;
	return '<table class="button_block" border="0" cellpadding="0" cellspacing="0" role="presentation" style="mso-table-lspace: 0pt; mso-table-rspace: 0pt; margin: 8px 0 24px;"><tr>'
		. '<td class="pad" align="center" style="border-radius: 4px; background-color: ' . $bg . ';">'
		. '<a rel="noopener" target="_blank" href="' . esc_url( $url ) . '" style="background-color: ' . $bg . '; font-size: 16px; line-height: 24px; font-family: ' . esc_attr( WPCOMSH_EMAIL_TEMPLATE_FONT ) . '; font-weight: 500; text-decoration: none; padding: 13px 24px; color: #ffffff; border-radius: 4px; display: inline-block; mso-padding-alt: 0;">'
		. '<!--[if mso]><i style="letter-spacing: 25px; mso-font-width: -100%; mso-text-raise: 30pt;">&nbsp;</i><![endif]-->'
		. '<span style="mso-text-raise: 15pt;">' . esc_html( $label ) . '</span>'
		. '<!--[if mso]><i style="letter-spacing: 25px; mso-font-width: -100%;">&nbsp;</i><![endif]-->'
		. '</a></td></tr></table>';
}

/**
 * A gray code box with a medium-weight label above it.
 *
 * @param string $label Label text.
 * @param string $code  Plain text, shown as-is.
 * @return string
 */
function wpcomsh_email_template_code_box( $label, $code ) {
	return wpcomsh_email_template_paragraph( esc_html( $label ), 'margin-bottom: 8px; font-weight: 500;' )
		. '<div style="margin: 0 0 24px; padding: 12px 16px; background-color: #f6f7f7; border: 1px solid #dcdcde; border-radius: 4px; font-family: ' . esc_attr( WPCOMSH_EMAIL_TEMPLATE_MONO_FONT ) . '; font-size: 12px; line-height: 18px; color: #2c3338; white-space: pre-wrap; overflow-wrap: anywhere; word-break: break-word; text-align: left; direction: ltr;">'
		. esc_html( $code )
		. '</div>';
}

/**
 * Turn a plain-text email into template paragraphs with clickable links.
 *
 * The first URL matching a pattern in `$key_links` becomes the main button. When that
 * URL follows a short label on the same line ("Approve it: <url>"), the label is the
 * button text, so core's translated wording is kept; otherwise the mapped label is used.
 *
 * Details the reader needs are bolded: the value in "Label: value" lines, the name in
 * "- item (details)" lines, and every occurrence of the strings in `$emphasis`.
 *
 * @param string   $text      Plain-text body.
 * @param string[] $key_links Button labels keyed by a regex for the key link's URL.
 * @param string[] $emphasis  Strings to bold wherever they appear, e.g. a username.
 * @return string
 */
function wpcomsh_email_template_text_to_html( $text, array $key_links = array(), array $emphasis = array() ) {
	$text       = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
	$url_regex  = '#<?(https?://[^\s<>"]+?)>?(?=[.,;:!?)]*(?:\s|$))#u';
	$html       = '';
	$has_button = empty( $key_links );

	foreach ( preg_split( '/\n[ \t]*\n+/', $text ) as $block ) {
		$lines = array();
		foreach ( explode( "\n", $block ) as $line ) {
			$key = $has_button ? null : wpcomsh_email_template_key_link( $line, $key_links );
			if ( null !== $key ) {
				$has_button = true;
				if ( '' !== $key['text'] ) {
					$lines[] = esc_html( $key['text'] );
				}
				if ( $lines ) {
					$html .= wpcomsh_email_template_paragraph( implode( '<br>', $lines ) );
					$lines = array();
				}
				$html .= wpcomsh_email_template_button( $key['label'], $key['url'] );
				continue;
			}

			$detail = wpcomsh_email_template_detail_line( $line );
			if ( null !== $detail ) {
				$lines[] = $detail;
				continue;
			}

			$parts = preg_split( $url_regex, $line, -1, PREG_SPLIT_DELIM_CAPTURE );
			$out   = '';
			foreach ( $parts as $i => $part ) {
				$out .= 1 === $i % 2 ? wpcomsh_email_template_link( $part ) : wpcomsh_email_template_emphasize( $part, $emphasis );
			}
			$lines[] = $out;
		}
		if ( $lines ) {
			$html .= wpcomsh_email_template_paragraph( implode( '<br>', $lines ) );
		}
	}

	return $html;
}

/**
 * Bold text in the template's weight.
 *
 * @param string $html Escaped inline HTML.
 * @return string
 */
function wpcomsh_email_template_strong( $html ) {
	return '<strong style="font-weight: 600;">' . $html . '</strong>';
}

/**
 * Escape plain text, bolding every occurrence of the given strings.
 *
 * @param string   $text     Plain text.
 * @param string[] $emphasis Strings to bold.
 * @return string
 */
function wpcomsh_email_template_emphasize( $text, array $emphasis ) {
	$html     = esc_html( $text );
	$emphasis = array_filter(
		array_map( 'esc_html', $emphasis ),
		static function ( $value ) {
			return mb_strlen( $value ) > 1;
		}
	);
	if ( ! $emphasis ) {
		return $html;
	}
	// Longest first, so "Export Personal Data" wins over a shorter value inside it.
	usort(
		$emphasis,
		static function ( $a, $b ) {
			return mb_strlen( $b ) - mb_strlen( $a );
		}
	);
	$regex = '/' . implode( '|', array_map( 'preg_quote', $emphasis, array_fill( 0, count( $emphasis ), '/' ) ) ) . '/u';
	return (string) preg_replace_callback(
		$regex,
		static function ( $match ) {
			return wpcomsh_email_template_strong( $match[0] );
		},
		$html
	);
}

/**
 * Format a "Label: value" or "- item (details)" line with the value or item in bold.
 *
 * @param string $line One line of a plain-text email.
 * @return string|null HTML, or null when the line is neither.
 */
function wpcomsh_email_template_detail_line( $line ) {
	if ( preg_match( '/^-\s+(.+?)(\s+\(.*\))?\s*$/u', $line, $match ) ) {
		return '•&nbsp;' . wpcomsh_email_template_strong( esc_html( $match[1] ) ) . esc_html( $match[2] ?? '' );
	}
	if ( preg_match( '/^\s*([^:]{1,30}):[ \t]+(\S.{0,79}?)(\s+\(.*\))?\s*$/u', $line, $match ) && false === strpos( $line, '://' ) ) {
		return esc_html( $match[1] . ': ' ) . wpcomsh_email_template_strong( esc_html( $match[2] ) ) . esc_html( $match[3] ?? '' );
	}
	return null;
}

/**
 * If a line holds a key link, return its button label, URL and any text to keep above it.
 *
 * @param string   $line      One line of a plain-text email.
 * @param string[] $key_links Button labels keyed by a regex for the key link's URL.
 * @return array{label:string,url:string,text:string}|null
 */
function wpcomsh_email_template_key_link( $line, array $key_links ) {
	if ( ! preg_match( '#^\s*(?:(.*?)\s*:\s*)?<?(https?://\S+?)>?\s*$#u', $line, $match ) ) {
		return null;
	}
	foreach ( $key_links as $pattern => $label ) {
		if ( ! preg_match( $pattern, $match[2] ) ) {
			continue;
		}
		// A short prefix ("Approve it") names the action; a long one is a sentence to keep as text.
		if ( '' !== $match[1] && mb_strlen( $match[1] ) <= 30 ) {
			return array(
				'label' => $match[1],
				'url'   => $match[2],
				'text'  => '',
			);
		}
		return array(
			'label' => $label,
			'url'   => $match[2],
			'text'  => '' !== $match[1] ? $match[1] . ':' : '',
		);
	}
	return null;
}

/**
 * Set the Content-Type to HTML, keeping every other header.
 *
 * @param string|array $headers Headers as wp_mail() accepts them.
 * @return array
 */
function wpcomsh_email_template_html_headers( $headers ) {
	$existing = is_array( $headers ) ? $headers : preg_split( "/\r\n|\n|\r/", (string) $headers, -1, PREG_SPLIT_NO_EMPTY );
	$kept     = array();
	foreach ( (array) $existing as $header ) {
		if ( is_string( $header ) && 0 !== stripos( ltrim( $header ), 'content-type:' ) ) {
			$kept[] = $header;
		}
	}
	$kept[] = 'Content-Type: text/html; charset=UTF-8';
	return $kept;
}
