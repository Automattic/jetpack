<?php
/**
 * The note that lets the page ask a commenter to subscribe after their comment posts.
 *
 * @package automattic/jetpack-comments
 */

namespace Automattic\Jetpack\Comments;

use WP_Comment;

/**
 * Leaves the note when a comment saves, and hands the page the prompt's config.
 *
 * @since $$next-version$$
 */
class Subscribe_Prompt {

	// Must not start with `comment_author_`, which page caches read as "skip the cache for this reader".
	const COOKIE     = 'jetpack_comments_subscribe_prompt';
	const SUBSCRIBED = 'subscribed';

	const SPAM_STATUSES = array( 'spam', 'trash' );

	/**
	 * Singleton instance.
	 *
	 * @var Subscribe_Prompt|null
	 */
	private static $instance = null;

	/**
	 * Each comment's decision, keyed by comment ID. Tracks asks on `comment_post`, before the note is written.
	 *
	 * @var array<int, array{ outcome: string, write: string }>
	 */
	private static $decisions = array();

	/**
	 * Register the hooks. Safe to call more than once.
	 *
	 * @since $$next-version$$
	 *
	 * @return Subscribe_Prompt
	 */
	public static function init() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Add the hooks.
	 */
	private function __construct() {
		add_action( 'set_comment_cookies', array( $this, 'leave_note' ), 10, 2 );
		add_action( 'jetpack_comments_reader_subscribed', array( $this, 'mark_subscribed' ) );
		add_filter( 'jetpack_subscriptions_comments_modal_email', array( $this, 'passport_email' ) );
	}

	/**
	 * Apply the rules to a saved comment.
	 *
	 * @since $$next-version$$
	 *
	 * @param int|string $status        The comment's `comment_approved`: 1, 0, `spam` or `trash`.
	 * @param array|null $config        What `jetpack_comments_subscribe_prompt` returned.
	 * @param bool       $is_team       Whether the commenter can edit the post.
	 * @param bool       $opted_in      Whether the commenter turned on the form's subscribe switch.
	 * @param bool       $is_subscribed What `jetpack_comments_commenter_is_subscribed` returned.
	 * @param string     $note          The note the browser sent, or ''.
	 * @return array{ outcome: string, write: string } `write` is '', 'subscribed' or 'id'.
	 */
	public static function decide( $status, $config, $is_team, $opted_in, $is_subscribed, $note ) {
		$note = (string) $note;

		if ( in_array( (string) $status, self::SPAM_STATUSES, true ) ) {
			return self::result( 'spam' );
		}

		if ( ! is_array( $config ) ) {
			return self::result( 'off' );
		}

		if ( $is_team ) {
			return self::result( 'team' );
		}

		if ( $opted_in ) {
			return self::result( 'opted_in', self::SUBSCRIBED );
		}

		if ( $is_subscribed ) {
			return self::result( 'already_subscribed', self::SUBSCRIBED );
		}

		if ( self::SUBSCRIBED === $note ) {
			return self::result( 'already_subscribed' );
		}

		if ( '' !== $note ) {
			return self::result( 'asked_recently' );
		}

		return self::result( 'queued', 'id' );
	}

	/**
	 * Shape a decision.
	 *
	 * @param string $outcome The outcome word.
	 * @param string $write   '', 'subscribed' or 'id'.
	 * @return array{ outcome: string, write: string }
	 */
	private static function result( $outcome, $write = '' ) {
		return array(
			'outcome' => $outcome,
			'write'   => $write,
		);
	}

	/**
	 * What the rules decided for a comment, for the `jetpack_comments_comment_posted` event.
	 *
	 * @since $$next-version$$
	 *
	 * @param int $comment_id The comment ID.
	 * @return string The outcome word, or '' for a comment this form did not post.
	 */
	public static function outcome( $comment_id ) {
		return self::decision( $comment_id )['outcome'];
	}

	/**
	 * The prompt's config as the page reads it, or null when this post has no prompt.
	 *
	 * @since $$next-version$$
	 *
	 * @param \WP_Post|null $post The post.
	 * @return array|null
	 */
	public static function settings( $post ) {
		$config = self::config( $post );

		if ( ! is_array( $config ) ) {
			return null;
		}

		// Key by key: `fields` and `results` hold POST field names and result words that must pass through untouched.
		$settings = array();

		if ( isset( $config['knock'] ) ) {
			$settings['knock'] = array(
				'fields' => (object) ( $config['knock']['fields'] ?? array() ),
			);
		}

		if ( isset( $config['form'] ) ) {
			$settings['form'] = array(
				'action' => (string) ( $config['form']['action'] ?? '' ),
				'fields' => (object) ( $config['form']['fields'] ?? array() ),
			);
		}

		if ( isset( $config['api'] ) ) {
			$settings['api'] = array(
				'siteId' => (int) ( $config['api']['site_id'] ?? 0 ),
			);
		}

		$settings['resultParam'] = (string) ( $config['result_param'] ?? '' );
		$settings['results']     = (object) ( $config['results'] ?? array() );

		return $settings;
	}

	/**
	 * Write the note the rules decided on, once core saved the comment.
	 *
	 * @since $$next-version$$
	 *
	 * @param WP_Comment $comment The comment.
	 * @return void
	 */
	public function leave_note( $comment ) {
		if ( ! $comment instanceof WP_Comment ) {
			return;
		}

		$write = self::decision( $comment->comment_ID )['write'];

		if ( self::SUBSCRIBED === $write ) {
			$this->mark_subscribed();
		} elseif ( 'id' === $write ) {
			self::set_note( (string) $comment->comment_ID, 30 * DAY_IN_SECONDS );
		}
	}

	/**
	 * Remember that the reader subscribed, so the page stops asking.
	 *
	 * @since $$next-version$$
	 *
	 * @return void
	 */
	public function mark_subscribed() {
		self::set_note( self::SUBSCRIBED, YEAR_IN_SECONDS );
	}

	/**
	 * The email of the reader the passport signed in, for a subscribe that has none.
	 *
	 * @since $$next-version$$
	 *
	 * @param string $email The email so far.
	 * @return string
	 */
	public function passport_email( $email ) {
		if ( ! empty( $email ) ) {
			return $email;
		}

		$passport = Passport::read();

		return is_array( $passport ) ? (string) $passport['email'] : $email;
	}

	/**
	 * Ask whether this post has a prompt, and how a yes gets sent.
	 *
	 * @param \WP_Post|null $post The post.
	 * @return mixed
	 */
	private static function config( $post ) {
		/**
		 * The post-comment subscribe prompt for a post. Printed into cached HTML, so it must be the same for every logged-out visitor.
		 *
		 * @since $$next-version$$
		 *
		 * @param array|null    $config Null for no prompt, or an array with any of `knock`, `form` and `api`, plus `result_param` and `results`.
		 * @param \WP_Post|null $post   The post.
		 */
		return apply_filters( 'jetpack_comments_subscribe_prompt', null, $post );
	}

	/**
	 * Work out a comment's decision once, and remember it.
	 *
	 * @param int|string $comment_id The comment ID.
	 * @return array{ outcome: string, write: string }
	 */
	private static function decision( $comment_id ) {
		$comment_id = (int) $comment_id;

		if ( isset( self::$decisions[ $comment_id ] ) ) {
			return self::$decisions[ $comment_id ];
		}

		$decision = self::result( '' );
		$comment  = get_comment( $comment_id );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Comment_Form::verify_nonce() checked it; its presence marks a comment this form sent.
		if ( $comment instanceof WP_Comment && ! empty( $_POST[ Comment_Form::NONCE_NAME ] ) && empty( $_POST[ Comment_Form::THEME_FORM ] ) ) {
			$status   = (string) $comment->comment_approved;
			$config   = self::config( get_post( (int) $comment->comment_post_ID ) );
			$is_team  = is_array( $config ) && $comment->user_id && user_can( (int) $comment->user_id, 'edit_post', (int) $comment->comment_post_ID );
			$opted_in = ! empty( $_POST['subscribe_blog'] );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared to a word or read as a flag.
			$note = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? wp_unslash( $_COOKIE[ self::COOKIE ] ) : '';

			// Answering may cost a lookup, so ask only when no earlier rule in decide() applies.
			$is_subscribed = false;
			if ( is_array( $config ) && ! $is_team && ! $opted_in && ! in_array( $status, self::SPAM_STATUSES, true ) ) {
				/**
				 * Whether the commenter already subscribes to this site, so the page need not ask.
				 *
				 * @since $$next-version$$
				 *
				 * @param bool       $is_subscribed Default false.
				 * @param WP_Comment $comment       The comment that saved.
				 * @param \WP_User   $user          The current user, ID 0 for a guest or a reader signed in through the popup.
				 */
				$is_subscribed = (bool) apply_filters( 'jetpack_comments_commenter_is_subscribed', false, $comment, wp_get_current_user() );
			}

			$decision = self::decide( $status, $config, $is_team, $opted_in, $is_subscribed, $note );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		self::$decisions[ $comment_id ] = $decision;

		return $decision;
	}

	/**
	 * Write the note. Not HttpOnly, since the page reads it, and no domain, so it stays with this site.
	 *
	 * @param string $value    A comment ID or `subscribed`.
	 * @param int    $lifetime Seconds until it expires.
	 * @return void
	 */
	private static function set_note( $value, $lifetime ) {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => time() + $lifetime,
				'path'     => COOKIEPATH,
				'domain'   => '',
				'secure'   => is_ssl(),
				'httponly' => false, // phpcs:ignore Jetpack.Functions.SetCookie.FoundNonHTTPOnlyFalse -- The page script reads it.
				'samesite' => 'Lax',
			)
		);
	}
}
