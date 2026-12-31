<?php
/**
 * The comment form.
 *
 * @package automattic/jetpack-comments
 */

namespace Automattic\Jetpack\Comments;

use Automattic\Jetpack\Assets;

/**
 * Replaces the core comment form, and accepts what it submits.
 */
class Comment_Form {

	const HANDLE       = 'jetpack-comments';
	const NONCE_ACTION = 'jetpack_comments_form';
	const NONCE_NAME   = 'jetpack_comments_form_nonce';
	const THEME_FORM   = 'jetpack_comments_theme_form';

	/**
	 * Singleton instance.
	 *
	 * @var Comment_Form|null
	 */
	private static $instance = null;

	/**
	 * Whether the settings blob has been printed.
	 *
	 * @var bool
	 */
	private $settings_printed = false;

	/**
	 * The form defaults last seen, for the must-log-in branch, which core fires with no arguments.
	 *
	 * @var array
	 */
	private $defaults = array();

	/**
	 * Register the form's hooks. Safe to call more than once.
	 *
	 * @return Comment_Form
	 */
	public static function init() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Take over the core comment form.
	 */
	private function __construct() {
		add_filter( 'comment_form_fields', array( $this, 'comment_form_fields' ) );
		add_filter( 'comment_form_logged_in', array( $this, 'comment_form_logged_in' ) );
		add_filter( 'comment_form_defaults', array( $this, 'comment_form_defaults' ), 20 );
		// Past 10, where Jetpack Subscriptions adds its checkboxes, so this sees them before replacing the field.
		add_filter( 'comment_form_submit_field', array( $this, 'render' ), 20, 2 );
		add_action( 'comment_form_must_log_in_after', array( $this, 'render_must_log_in' ) );
		add_filter( 'comment_reply_link', array( $this, 'comment_reply_link' ), 10, 4 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'pre_comment_on_post', array( $this, 'verify_nonce' ) );
	}

	/**
	 * Keep Reply moving the form when the site requires registration.
	 *
	 * @param string      $reply_link Markup for the reply link.
	 * @param array       $args       Reply link arguments.
	 * @param \WP_Comment $comment    Comment being replied to.
	 * @param \WP_Post    $post       Post being commented on.
	 * @return string
	 */
	public function comment_reply_link( $reply_link, $args, $comment, $post ) {
		if ( ! get_option( 'comment_registration' ) || ! self::enabled_for_post_type() ) {
			return $reply_link;
		}

		$comment = get_comment( $comment );
		$post    = get_post( $post );

		if ( ! $comment instanceof \WP_Comment || ! $post instanceof \WP_Post ) {
			return $reply_link;
		}

		$respond_id = esc_attr( $args['respond_id'] );
		$reply_to   = sprintf( $args['reply_to_text'], get_comment_author( $comment ) );

		// A theme may put an icon inside its reply link.
		$reply_text_html = array(
			'svg' => array(
				'class'           => true,
				'aria-hidden'     => true,
				'aria-labelledby' => true,
				'role'            => true,
				'xmlns'           => true,
				'width'           => true,
				'height'          => true,
				'viewbox'         => true,
			),
			'use' => array(
				'href'       => true,
				'xlink:href' => true,
			),
		);

		// The respond id alone, as core's link carries it, tells the app which form moved; core's own
		// click handler needs all four of its data attributes, so it still leaves this link to the onclick.
		$link = sprintf(
			'<a class="comment-reply-link" href="%s" data-respondelement="%s"%s onclick="return addComment.moveForm( \'%s-%d\', \'%d\', \'%s\', \'%d\' )">%s</a>',
			esc_url( add_query_arg( 'replytocom', $comment->comment_ID . '#' . $respond_id ) ),
			$respond_id,
			$args['show_reply_to_text'] ? '' : ' aria-label="' . esc_attr( $reply_to ) . '"',
			esc_attr( $args['add_below'] ),
			$comment->comment_ID,
			$comment->comment_ID,
			$respond_id,
			$post->ID,
			wp_kses( $args['show_reply_to_text'] ? $reply_to : $args['reply_text'], $reply_text_html )
		);

		return wp_kses( $args['before'], wp_kses_allowed_html( 'post' ) )
			. $link
			. wp_kses( $args['after'], wp_kses_allowed_html( 'post' ) );
	}

	/**
	 * Whether this form replaces core's for a post's type.
	 *
	 * @param int|null $post_id Post being commented on. Defaults to the current one.
	 * @return bool
	 */
	public static function enabled_for_post_type( $post_id = null ) {
		$post_type = $post_id ? get_post_type( $post_id ) : get_post_type();

		/** This filter is documented in projects/plugins/jetpack/modules/comments/comments.php */
		return (bool) apply_filters( 'jetpack_comment_form_enabled_for_' . $post_type, true );
	}

	/**
	 * Drop every field core would draw.
	 *
	 * @param array $fields Comment form fields, the textarea included.
	 * @return array
	 */
	public function comment_form_fields( $fields ) {
		return self::enabled_for_post_type() ? array() : $fields;
	}

	/**
	 * Suppress core's logged-in line.
	 *
	 * @param string $logged_in_as The "logged in as" markup.
	 * @return string
	 */
	public function comment_form_logged_in( $logged_in_as ) {
		return self::enabled_for_post_type() ? '' : $logged_in_as;
	}

	/**
	 * Set the form arguments the app reads back out.
	 *
	 * @param array|mixed $args Comment form arguments. Null when an earlier filter drops them.
	 * @return array
	 */
	public function comment_form_defaults( $args ) {
		if ( ! self::enabled_for_post_type() ) {
			return $args;
		}

		$defaults = array(
			'logged_in_as'         => '',
			'comment_notes_before' => '',
			'must_log_in'          => '',
			'label_submit'         => _x( 'Comment', 'verb', 'jetpack-comments' ),
		);

		$greeting = get_option( 'highlander_comment_form_prompt' );
		if ( is_string( $greeting ) && $greeting !== '' ) {
			$defaults['title_reply'] = esc_html( $greeting );
		}

		$this->defaults = array_merge( (array) $args, $defaults );

		return $this->defaults;
	}

	/**
	 * Replace the submit field with the app.
	 *
	 * @param string      $submit_field The submit field markup this replaces.
	 * @param array|mixed $args         Comment form arguments, after the theme's own. Anything from a theme-built form.
	 * @return string
	 */
	public function render( $submit_field, $args = array() ) {
		if ( ! self::enabled_for_post_type() ) {
			return $submit_field;
		}

		// A theme that builds its own form (Thesis) never runs comment_form(), so leave its form alone.
		if ( ! is_array( $args ) || ! $this->defaults ) {
			// The marker gives the comment its own Tracks event, and is where the script finds the form to
			// add the nonce to, as enqueue_assets() does for the app. Again on DOMContentLoaded, for an optimizer.
			return $submit_field
				. '<input type="hidden" name="' . self::THEME_FORM . '" value="1" />'
				. wp_get_inline_script_tag(
					sprintf(
						'(function(){function n(){Array.prototype.forEach.call(document.querySelectorAll(\'[name="%1$s"]\'),function(m){var f=m.form,i;if(f&&!f.querySelector(\'[name="%2$s"]\')){i=document.createElement("input");i.type="hidden";i.name="%2$s";i.value=%3$s;f.appendChild(i);}});}n();document.addEventListener("DOMContentLoaded",n);})();',
						self::THEME_FORM,
						self::NONCE_NAME,
						wp_json_encode( wp_create_nonce( self::NONCE_ACTION ), JSON_HEX_TAG | JSON_HEX_AMP )
					)
				);
		}

		// The subscribe checkboxes the host drew: Jetpack's in this field, WordPress.com's from its own
		// function. Drawn in the dialog under the host's names, so its gating and handlers still apply.
		$drawn = $submit_field;
		if ( function_exists( 'subscription_comment_form' ) ) {
			// Echoed and caught: its stub declares no return value.
			ob_start();
			subscription_comment_form( self::post_id() );
			$drawn .= (string) ob_get_clean();
		}

		$labels = array(
			'subscribe_comments' => __( 'Notify me of new comments by email.', 'jetpack-comments' ),
			'subscribe'          => __( 'Notify me of new comments by email.', 'jetpack-comments' ),
			'subscribe_blog'     => sprintf(
				/* translators: %s is the site's name. */
				__( 'Subscribe to keep up with %s.', 'jetpack-comments' ),
				self::site_name()
			),
		);

		$args['subscriptions'] = array();
		foreach ( $labels as $name => $label ) {
			if ( preg_match( '/<input\b[^>]*\bname="' . $name . '"[^>]*>/', $drawn, $input ) ) {
				$args['subscriptions'][] = array(
					'name'    => $name,
					'label'   => $label,
					'checked' => false !== strpos( $input[0], 'checked' ),
				);
			}
		}

		// Fires after this filter, and would draw the subscribe options again below the form.
		remove_action( 'comment_form', 'subscription_comment_form' );

		$this->enqueue_assets( $args );

		return $this->markup( $args );
	}

	/**
	 * Draw the app, and a form to hold it, on the must-log-in branch.
	 *
	 * @return void
	 */
	public function render_must_log_in() {
		if ( ! self::enabled_for_post_type() ) {
			return;
		}

		$args = $this->defaults;

		$this->enqueue_assets( $args );

		printf(
			'<form action="%s" method="post" id="commentform" class="comment-form">%s</form>',
			esc_url( site_url( '/wp-comments-post.php' ) ),
			$this->markup( $args ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is built.
		);
	}

	/**
	 * The app's mount point, holding a plain form until the script takes over, and the hidden fields both post with.
	 *
	 * @param array $args Comment form arguments.
	 * @return string
	 */
	private function markup( $args = array() ) {
		$post_id   = self::post_id();
		$permalink = get_permalink( $post_id );
		$button    = sprintf(
			$args['submit_button'] ?? '<input name="%1$s" type="submit" id="%2$s" class="%3$s" value="%4$s" />',
			esc_attr( $args['name_submit'] ?? 'submit' ),
			esc_attr( $args['id_submit'] ?? 'submit' ),
			esc_attr( $args['class_submit'] ?? 'submit' ),
			esc_attr( $args['label_submit'] ?? _x( 'Comment', 'verb', 'jetpack-comments' ) )
		);

		// The classes come from the button template, not class_submit: on a block
		// theme the Post Comments Form block bakes the theme's button classes into it.
		$class = preg_match( '/\bclass="([^"]*)"/', $button, $match ) ? $match[1] : 'submit';

		// Values belonging to this form rather than to the page it sits on.
		$settings = array(
			'postId'        => $post_id,
			'loginUrl'      => wp_login_url( $permalink ),
			// wp_logout_url() runs the URL through esc_html(), which encodes single quotes too.
			'logoutUrl'     => is_user_logged_in() ? html_entity_decode( wp_logout_url( $permalink ), ENT_QUOTES ) : '',
			'submit'        => array(
				'id'        => $args['id_submit'] ?? 'submit',
				'name'      => $args['name_submit'] ?? 'submit',
				'class'     => $class,
				// The block wraps its button the way the Buttons block does, so block-level button styles reach it.
				'wrapClass' => false !== strpos( $class, 'wp-block-button__link' ) ? 'wp-block-button' : '',
				'label'     => $args['label_submit'] ?? _x( 'Comment', 'verb', 'jetpack-comments' ),
			),
			'subscriptions' => $args['subscriptions'] ?? array(),
		);

		$noscript = '';

		// A form that posts without the app, for a page whose settings another release rendered or whose script never ran.
		if ( get_option( 'comment_registration' ) && ! is_user_logged_in() ) {
			$plain = '<p class="must-log-in">' . sprintf(
				/* translators: %s is a link to the log-in page. */
				esc_html__( 'You must be %s to post a comment.', 'jetpack-comments' ),
				'<a href="' . esc_url( wp_login_url( $permalink ) ) . '">' . esc_html__( 'logged in', 'jetpack-comments' ) . '</a>'
			) . '</p>';
		} else {
			$required = (bool) get_option( 'require_name_email' );
			$lengths  = wp_get_comment_fields_max_lengths();
			$plain    = '';

			if ( ! is_user_logged_in() ) {
				// Without script a guest has no nonce to post, so they get a note in place of fields that cannot send.
				$noscript = '<noscript><style>.jetpack-comments{display:none!important}</style><p>'
					. esc_html__( 'Turn on JavaScript to leave a comment.', 'jetpack-comments' )
					. '</p></noscript>';

				$commenter = wp_get_current_commenter();
				$fields    = array(
					'author' => array( __( 'Name', 'jetpack-comments' ), 'text', $commenter['comment_author'], $required ),
					'email'  => array( __( 'Email', 'jetpack-comments' ), 'email', $commenter['comment_author_email'], $required ),
					'url'    => array( __( 'Website', 'jetpack-comments' ), 'text', $commenter['comment_author_url'], false ),
				);

				foreach ( $fields as $name => list( $label, $type, $value, $is_required ) ) {
					$plain .= sprintf(
						'<p class="comment-form-%1$s"><label for="%1$s">%2$s</label><input id="%1$s" name="%1$s" type="%3$s" value="%4$s"%5$s%6$s /></p>',
						$name,
						esc_html( $label ),
						$type,
						esc_attr( $value ),
						$is_required ? ' required' : '',
						'url' === $name ? ' maxlength="200"' : ''
					);
				}

				// Shown only when the app never mounts: the app asks for these in its dialog.
				$plain = '<div class="jetpack-comments__plain">' . $plain . '</div>';
			}

			// The box the app mounts, drawn the same way here so the swap moves nothing on the page.
			$plain .= '<div class="jetpack-comments__box">'
				. sprintf(
					'<textarea id="comment" name="comment" class="jetpack-comments__textarea" rows="2" required maxlength="%1$d" aria-label="%2$s" placeholder="%3$s"></textarea>',
					isset( $lengths['comment_content'] ) ? (int) $lengths['comment_content'] : 65525,
					esc_attr_x( 'Comment', 'noun', 'jetpack-comments' ),
					esc_attr__( 'Write a comment...', 'jetpack-comments' )
				)
				. '<div class="jetpack-comments__actions">'
				// The theme's own button template, which a no-script post submits through.
				. sprintf(
					'<span class="%1$s">%2$s</span>',
					esc_attr( trim( 'jetpack-comments__submit ' . $settings['submit']['wrapClass'] ) ),
					$button
				)
				. '<span class="jetpack-comments__identity"></span>'
				. '</div></div>';
		}

		return '<div class="jetpack-comments"'
			. ' data-jetpack-comments="' . esc_attr( (string) wp_json_encode( $settings, JSON_UNESCAPED_SLASHES | JSON_HEX_AMP ) ) . '">'
			. $plain
			. '</div>'
			. $noscript
			. get_comment_id_fields( $post_id );
	}

	/**
	 * The post being commented on.
	 *
	 * @return int
	 */
	public static function post_id() {
		$post = get_post();

		return $post ? $post->ID : 0;
	}

	/**
	 * The site's name, as plain text for the app to render.
	 *
	 * The option is saved through esc_html(), and the app renders text as written, entities and all.
	 * Decoded as core decodes it for its emails, so only what esc_html() encodes.
	 *
	 * @return string
	 */
	private static function site_name() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Register the bundle, and the stylesheet on a singular view.
	 *
	 * @return void
	 */
	public function register_assets() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		// The asset version is the script's hash, so a stylesheet-only change would ship under a cached URL.
		$asset = include dirname( __DIR__, 2 ) . '/build/comments.asset.php';

		Assets::register_script(
			self::HANDLE,
			'../../build/comments.js',
			__FILE__,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
				'version'   => $asset['version'] . '-' . (string) filemtime( dirname( __DIR__, 2 ) . '/build/comments.css' ),
			)
		);

		if ( is_singular() && comments_open() ) {
			wp_enqueue_style( self::HANDLE );
			add_action( 'wp_head', array( __CLASS__, 'print_noscript_style' ) );
		}
	}

	/**
	 * Show the plain form where no script will ever replace it.
	 *
	 * @return void
	 */
	public static function print_noscript_style() {
		echo '<noscript><style>.jetpack-comments{visibility:visible!important}</style></noscript>';
	}

	/**
	 * Enqueue the bundle and hand it the settings for this form.
	 *
	 * @param array $args Comment form arguments.
	 * @return void
	 */
	public function enqueue_assets( $args = array() ) {
		$this->register_assets();

		if ( ! $this->settings_printed ) {
			$require_name_email = (bool) get_option( 'require_name_email' );
			$strings            = array(
				'reply'                      => _x( 'Reply', 'verb', 'jetpack-comments' ),
				'commentLabel'               => _x( 'Comment', 'noun', 'jetpack-comments' ),
				'replyLabel'                 => _x( 'Reply', 'noun', 'jetpack-comments' ),
				/* translators: The empty comment box's placeholder. */
				'placeholder'                => __( 'Write a comment...', 'jetpack-comments' ),
				/* translators: The empty reply box's placeholder. */
				'replyPlaceholder'           => __( 'Write a reply...', 'jetpack-comments' ),
				'name'                       => $require_name_email ? __( 'Name', 'jetpack-comments' ) : __( 'Name (optional)', 'jetpack-comments' ),
				'email'                      => $require_name_email ? __( 'Email', 'jetpack-comments' ) : __( 'Email (optional)', 'jetpack-comments' ),
				'emailHint'                  => __( 'Address never made public', 'jetpack-comments' ),
				'emailHasAccount'            => __( 'That email belongs to a WordPress.com account. Log in with WordPress.com to use it, or enter a different email.', 'jetpack-comments' ),
				'website'                    => __( 'Website (optional)', 'jetpack-comments' ),
				'intro'                      => $require_name_email ? __( 'Enter your name and email to comment.', 'jetpack-comments' ) : __( 'Enter your name and email, or leave them blank.', 'jetpack-comments' ),
				'continueAsGuest'            => __( 'Continue as a guest', 'jetpack-comments' ),
				'postWithoutSaving'          => __( 'No, thanks. I just want to post a comment', 'jetpack-comments' ),
				'save'                       => __( 'Save', 'jetpack-comments' ),
				'saveDetails'                => __( 'Save my name, email, and website in this browser for the next time I comment.', 'jetpack-comments' ),
				'close'                      => __( 'Close', 'jetpack-comments' ),
				'manageSubscriptions'        => __( 'Manage subscription', 'jetpack-comments' ),
				'mustLogIn'                  => __( 'You must be logged in to post a comment.', 'jetpack-comments' ),
				'logIn'                      => __( 'Log in', 'jetpack-comments' ),
				'logInWithWordPress'         => __( 'Log in with WordPress.com', 'jetpack-comments' ),
				'logOut'                     => __( 'Log out', 'jetpack-comments' ),
				'change'                     => _x( 'Change', 'edit the name and email a comment posts under', 'jetpack-comments' ),
				'editProfile'                => __( 'Edit profile', 'jetpack-comments' ),
				'addYourName'                => __( 'Add your name', 'jetpack-comments' ),
				'cancel'                     => __( 'Cancel', 'jetpack-comments' ),
				'signInFailed'               => __( 'We could not sign you in. Please try again.', 'jetpack-comments' ),
				'tooLong'                    => __( 'This comment is too long to post. Shorten it to send it.', 'jetpack-comments' ),
				'signInRateLimited'          => __( 'Too many sign-in attempts. Please wait a moment and try again.', 'jetpack-comments' ),
				'subscribePromptTitle'       => sprintf(
					/* translators: %s: The site's name. */
					__( 'Subscribe to %s', 'jetpack-comments' ),
					self::site_name()
				),
				'subscribePromptText'        => __( 'Get new posts by email.', 'jetpack-comments' ),
				'subscribePromptEmail'       => __( 'Email address', 'jetpack-comments' ),
				'subscribePromptEmailNeeded' => __( 'Enter your email address to subscribe.', 'jetpack-comments' ),
				'subscribePromptSubscribe'   => __( 'Subscribe', 'jetpack-comments' ),
				'subscribePromptDecline'     => __( 'No thanks', 'jetpack-comments' ),
				'subscribePromptWorking'     => __( 'Subscribing...', 'jetpack-comments' ),
				'subscribePromptCheckInbox'  => __( 'Check your inbox to confirm your subscription.', 'jetpack-comments' ),
				'subscribePromptSubscribed'  => __( 'You\'re subscribed.', 'jetpack-comments' ),
				'subscribePromptFailed'      => __( 'We couldn\'t subscribe you. Please try again later.', 'jetpack-comments' ),
				'subscribePromptClose'       => __( 'Close', 'jetpack-comments' ),
			);

			/**
			 * Filter the copy the comment form renders.
			 *
			 * @since 0.1.0
			 *
			 * @param array $strings Keyed by the name the app reads.
			 * @param array $args    Comment form arguments.
			 */
			$strings = apply_filters( 'jetpack_comments_strings', $strings, $args );
			$style   = wp_styles()->query( self::HANDLE );

			// Where a reader manages subscriptions to this site, which sends a WordPress.com account
			// to the Reader and anyone else to the email portal. Only where the Newsletter offers them
			// on this form; Simple stores an option's "off" as an empty string, Jetpack as 0.
			$offered = false;
			foreach ( array( 'stb_enabled', 'stc_enabled' ) as $option ) {
				$offered = $offered || ! in_array( get_option( $option, 1 ), array( '', '0', 0 ), true );
			}

			$manage = '';
			if ( $offered && ( function_exists( 'subscription_comment_form' ) || class_exists( 'Jetpack_Subscriptions' ) ) ) {
				$manage = 'https://subscribe.wordpress.com/?site=' . rawurlencode( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			}

			// Everything the app needs that only PHP knows.
			$settings = array_merge(
				array(
					'version'                => Comments::PACKAGE_VERSION,
					// The dialog's shadow root links it again; page styles stop at that boundary.
					// Decoded: WordPress.com's static-file filter joins its query with &amp;.
					'styleUrl'               => $style ? html_entity_decode( (string) add_query_arg( 'ver', $style->ver, $style->src ), ENT_QUOTES ) : '',
					'requireNameEmail'       => (bool) get_option( 'require_name_email' ),
					'mustLogIn'              => (bool) get_option( 'comment_registration' ) && ! is_user_logged_in(),
					'site'                   => array(
						'name'    => self::site_name(),
						'iconUrl' => (string) get_site_icon_url( 64 ),
					),
					'manageSubscriptionsUrl' => $manage,
					'tracks'                 => Tracks::is_enabled() ? array( 'platform' => Tracks::platform() ) : null,
					'strings'                => $strings,
				),
				Block_Editor::settings(),
				Identity::settings()
			);

			// Left out rather than null, so the page sees undefined.
			$prompt = Subscribe_Prompt::settings( get_post() );
			if ( null !== $prompt ) {
				$settings['subscribePrompt'] = $prompt;
			}

			// The nonce is added by script, so a bot posting the form's fields has none. Inline and ES5, so
			// a reader whose bundle never runs gets it too, and the plain form once the page has loaded.
			// Added again on DOMContentLoaded, for an optimizer that moves this script above the form.
			$fallback = sprintf(
				'(function(){function n(){Array.prototype.forEach.call(document.forms,function(f){var i;if(f.querySelector(".jetpack-comments")&&!f.querySelector(\'[name="%1$s"]\')){i=document.createElement("input");i.type="hidden";i.name="%1$s";i.value=%2$s;f.appendChild(i);}});}n();document.addEventListener("DOMContentLoaded",n);})();'
				. 'window.addEventListener("load",function(){Array.prototype.forEach.call(document.querySelectorAll(".jetpack-comments"),function(e){if(!/\\bis-(mounted|plain)\\b/.test(e.className)){e.className+=" is-plain";}});});',
				self::NONCE_NAME,
				wp_json_encode( wp_create_nonce( self::NONCE_ACTION ), JSON_HEX_TAG | JSON_HEX_AMP )
			);

			wp_add_inline_script(
				self::HANDLE,
				'window.JetpackComments = ' . wp_json_encode( $settings, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . ';' . $fallback,
				'before'
			);
			$this->settings_printed = true;
		}

		Assets::enqueue_script( self::HANDLE );
		wp_enqueue_style( self::HANDLE );
	}

	/**
	 * Require a comment to arrive with the nonce the script adds to the form, or a logged-in reader's from this site's own origin.
	 *
	 * A logged-out reader's is the same string for everybody, which a page cache serves
	 * past its expiry, so for them it only has to be there: a bot posting the form's fields has none.
	 *
	 * @param int $comment_post_id The post being commented on.
	 * @return void
	 */
	public function verify_nonce( $comment_post_id = 0 ) {
		if ( ! self::enabled_for_post_type( $comment_post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the nonce check.
		$nonce = isset( $_POST[ self::NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ) : '';

		if ( ! is_user_logged_in() && '' !== $nonce ) {
			return;
		}

		if ( wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		// A forged post carries the other site's Origin, so this site's own covers a nonce that outlived
		// its day or its login. Logged in only: a bot can send any Origin it likes.
		if ( is_user_logged_in() && ! empty( $_SERVER['HTTP_ORIGIN'] ) && Checkpoint::is_same_site_request() ) {
			return;
		}

		wp_die(
			esc_html__( 'Sorry, this comment could not be posted. Go back and try again.', 'jetpack-comments' ),
			esc_html__( 'Comment Submission Failure', 'jetpack-comments' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}
}
