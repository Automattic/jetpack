<?php
/**
 * Collects the posts, comments, form responses and so on that later steps read.
 *
 * @package automattic/jetpack-flow
 */

namespace Automattic\Jetpack\Flow;

use Automattic\Jetpack\Connection\Client;
use Automattic\Jetpack\Connection\Manager;
use Automattic\Jetpack\Flow\Triggers\Payload;

/**
 * A run only stores what was collected as a selection: source and period. The items, which may be personal, are read again when a step uses them.
 */
class Items {

	const TOKEN = 'collected_items';

	/**
	 * Most items an AI reads at once, newest first, and how much of them.
	 */
	const MAX_ITEMS       = 100;
	const MAX_ITEM_LENGTH = 1000;
	const MAX_LENGTH      = 60000;

	/**
	 * Most items to search through when counting words or mentions.
	 */
	const MAX_SEARCH = 2000;

	/**
	 * Items read in this request, by selection and limit.
	 *
	 * @var array
	 */
	private static $read = array();

	/**
	 * Post types that hold Flow's own records, or other people's private requests.
	 */
	const HIDDEN = array( Flow_Post_Type::POST_TYPE, Connections\Connection_Store::POST_TYPE, Run_Store::POST_TYPE, 'revision', 'customize_changeset', 'oembed_cache', 'user_request', 'wc_push_token' );

	/**
	 * Post type of each source that is one.
	 */
	const POST_TYPES = array(
		'posts'          => 'post',
		'pages'          => 'page',
		'products'       => 'product',
		'form_responses' => 'feedback',
	);

	/**
	 * What steps can look at on this site.
	 *
	 * @return array<string,string> Labels keyed by source.
	 */
	public static function sources() {
		$sources = array(
			'form_responses' => class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' ) ? __( 'Form responses', 'jetpack-flow-pkg' ) : '',
			'comments'       => __( 'Comments', 'jetpack-flow-pkg' ),
			'posts'          => __( 'Posts', 'jetpack-flow-pkg' ),
			'pages'          => __( 'Pages', 'jetpack-flow-pkg' ),
			'products'       => class_exists( 'WooCommerce' ) ? __( 'Products', 'jetpack-flow-pkg' ) : '',
			'reviews'        => class_exists( 'WooCommerce' ) ? __( 'Product reviews', 'jetpack-flow-pkg' ) : '',
			'subscribers'    => ( new Manager() )->is_connected() ? __( 'Newsletter subscribers', 'jetpack-flow-pkg' ) : '',
			'orders'         => class_exists( 'WooCommerce' ) ? __( 'Orders', 'jetpack-flow-pkg' ) : '',
			'custom'         => __( 'Another post type', 'jetpack-flow-pkg' ),
			'table'          => __( 'Data from another plugin', 'jetpack-flow-pkg' ),
		);
		return array_filter( $sources );
	}

	/**
	 * Active plugins of this site.
	 *
	 * @return array<string,string> Names keyed by plugin file.
	 */
	public static function active_plugins() {
		$files = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$files = array_merge( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$active = array();
		foreach ( array_unique( $files ) as $file ) {
			$active[ $file ] = self::plugin_name( $file );
		}
		return $active;
	}

	/**
	 * Plugins of this site, on or off.
	 *
	 * @return array<string,string> Names keyed by plugin file.
	 */
	public static function installed_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return wp_list_pluck( get_plugins(), 'Name' );
	}

	/**
	 * Name of a plugin, on or off.
	 *
	 * @param string $file Plugin file.
	 * @return string Empty when it is not installed.
	 */
	public static function plugin_name( $file ) {
		return (string) ( self::installed_plugins()[ $file ] ?? '' );
	}

	/**
	 * Why a step cannot collect now, such as a plugin that was turned off.
	 *
	 * @param array $config Step config.
	 * @return string Empty when it can.
	 */
	public static function problem( $config ) {
		$plugin = self::missing_plugin( $config );
		/* translators: %s: plugin name. */
		return $plugin ? sprintf( __( 'Collecting items needs the plugin %s, which is not active.', 'jetpack-flow-pkg' ), $plugin['name'] ) : '';
	}

	/**
	 * The plugin that a step collects from, when it is off.
	 *
	 * @param array $config Step config.
	 * @return array{name:string,file:string}|null
	 */
	public static function missing_plugin( $config ) {
		$source = (string) ( $config['source'] ?? '' );
		$plugin = in_array( $source, array( 'custom', 'table' ), true ) ? (string) ( $config['plugin'] ?? '' ) : '';
		if ( in_array( $source, array( 'products', 'reviews', 'orders' ), true ) && ! class_exists( 'WooCommerce' ) ) {
			return Catalog::plugins()['woocommerce'];
		}
		if ( 'form_responses' === $source && ! isset( self::sources()[ $source ] ) ) {
			return array( 'name' => 'Jetpack Forms' ) + Catalog::plugins()['jetpack'];
		}
		if ( '' !== $plugin && ! isset( self::active_plugins()[ $plugin ] ) ) {
			$name = (string) ( $config['plugin_name'] ?? '' );
			return array(
				'name' => '' === $name ? $plugin : $name,
				'file' => $plugin,
			);
		}
		return null;
	}

	/**
	 * Collect items for the steps after this one.
	 *
	 * @param array $config Step config: `source`, `period`, `days`, `post_type`, `meta_fields` and `query`.
	 * @param array $window `since`, when the last run that worked collected, or 0; `until`, when this run started; and `first`, how far a first run looks back.
	 * @return array|\WP_Error The selection and its size.
	 */
	public static function collect( $config, $window ) {
		$problem = self::problem( $config );
		if ( '' !== $problem ) {
			// What is left of a plugin that is off may be out of date.
			return new \WP_Error( 'plugin_inactive', $problem );
		}
		$until  = (int) ( $window['until'] ?? time() );
		$period = (string) ( $config['period'] ?? 'last_run' );
		$since  = 0;
		if ( 'days' === $period ) {
			$days = trim( (string) ( $config['days'] ?? '' ) );
			if ( ! ctype_digit( $days ) || ! (int) $days ) {
				return new \WP_Error( 'invalid_days', __( 'Enter the number of days as a whole number, such as 7.', 'jetpack-flow-pkg' ) );
			}
			$since = $until - (int) $days * DAY_IN_SECONDS;
		} elseif ( 'all' !== $period ) {
			$since = empty( $window['since'] ) ? $until - (int) ( $window['first'] ?? WEEK_IN_SECONDS ) : (int) $window['since'];
		}

		$selection = array(
			'source'      => (string) ( $config['source'] ?? '' ),
			'post_type'   => (string) ( $config['post_type'] ?? '' ),
			'meta_fields' => (string) ( $config['meta_fields'] ?? '' ),
			'since'       => $since,
			'until'       => $until,
		);
		if ( 'table' === $selection['source'] ) {
			$selection['query'] = Table_Query::tidy( $config['query'] ?? '' );
		}
		self::$read = array();
		$found      = self::read( $selection, 0 );
		return is_wp_error( $found ) ? $found : array(
			self::TOKEN => $selection + array( 'count' => $found['total'] ),
			'count'     => $found['total'],
		);
	}

	/**
	 * Whether a value of a run is a selection of items.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_selection( $value ) {
		return is_array( $value ) && isset( $value['source'] ) && isset( $value['until'] );
	}

	/**
	 * Values without the selections among them.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function remove_selections( $values ) {
		return array_filter( $values, static fn( $value ) => ! self::is_selection( $value ) );
	}

	/**
	 * The items of a selection as text, for steps that send or show them.
	 *
	 * @param array $selection Selection.
	 * @return string
	 */
	public static function as_text( $selection ) {
		$found = self::read( $selection );
		if ( is_wp_error( $found ) ) {
			return '';
		}
		$lines = array_map( static fn( $item ) => '- ' . $item['date'] . ': ' . $item['text'], $found['items'] );
		if ( ! $lines ) {
			return self::nothing( $found['total'] );
		}
		if ( count( $lines ) < $found['total'] ) {
			/* translators: 1: number of items listed. 2: number of items in all. */
			$lines[] = sprintf( __( 'These are the newest %1$d of %2$d.', 'jetpack-flow-pkg' ), count( $lines ), $found['total'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * What to say when there is nothing to read.
	 *
	 * @param int $total Number of items, which may all be without text.
	 * @return string
	 */
	public static function nothing( $total ) {
		return $total ? __( 'There was nothing to read in this period.', 'jetpack-flow-pkg' ) : __( 'There was nothing new in this period.', 'jetpack-flow-pkg' );
	}

	/**
	 * Read the items of a selection, newest first.
	 *
	 * @param array $selection Selection.
	 * @param int   $limit     Most items to read; 0 to only count them.
	 * @param bool  $shorten   Whether to keep the text short enough for an AI.
	 * @return array{total:int,items:array<int,array{date:string,text:string}>}|\WP_Error
	 */
	public static function read( $selection, $limit = self::MAX_ITEMS, $shorten = true ) {
		$key = md5( (string) wp_json_encode( array( $selection, $limit, $shorten ), JSON_UNESCAPED_SLASHES ) );
		if ( ! isset( self::$read[ $key ] ) ) {
			$found = self::find( $selection, $limit, $shorten );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			self::$read[ $key ] = $found;
		}
		return self::$read[ $key ];
	}

	/**
	 * Find the items of a selection.
	 *
	 * @param array $selection Selection.
	 * @param int   $limit     Most items to read; 0 to only count them.
	 * @param bool  $shorten   Whether to keep the text short enough for an AI.
	 * @return array{total:int,items:array<int,array{date:string,text:string}>}|\WP_Error
	 */
	private static function find( $selection, $limit, $shorten ) {
		$source = $selection['source'];
		$period = array( (int) $selection['since'], (int) $selection['until'] );

		if ( 'subscribers' === $source ) {
			$found = self::subscribers( $period, $limit );
		} elseif ( 'table' === $source ) {
			$found = Table_Query::read( $selection['query'] ?? array(), $period, $limit );
		} elseif ( 'orders' === $source && function_exists( 'wc_get_orders' ) ) {
			$found = self::orders( $period, $limit );
		} elseif ( in_array( $source, array( 'comments', 'reviews' ), true ) ) {
			$found = self::comments( 'reviews' === $source ? 'review' : 'comment', $period, $limit );
		} else {
			$type = 'custom' === $source ? sanitize_key( $selection['post_type'] ) : self::POST_TYPES[ $source ] ?? '';
			if ( ! self::can_read( $type ) ) {
				return new \WP_Error( 'no_post_type', __( 'This site does not have that post type.', 'jetpack-flow-pkg' ) );
			}
			$found = self::posts( $type, 'custom' === $source, self::names( $selection['meta_fields'] ), $period, $limit );
		}
		if ( is_wp_error( $found ) ) {
			return $found;
		}

		$left = $shorten ? self::MAX_LENGTH : PHP_INT_MAX;
		$most = $shorten ? self::MAX_ITEM_LENGTH : PHP_INT_MAX;
		$kept = array();
		foreach ( $found['items'] as $item ) {
			$text = trim( mb_substr( trim( $item['text'] ), 0, min( $most, $left ) ) );
			if ( '' === $text ) {
				continue;
			}
			$left  -= mb_strlen( $text );
			$kept[] = array(
				'date' => $item['date'],
				'text' => $text,
			);
		}
		return array(
			'total' => $found['total'],
			'items' => $kept,
		);
	}

	/**
	 * Posts of one type, newest first.
	 *
	 * @param string   $type   Post type.
	 * @param bool     $custom Whether the owner named the type, which may use statuses of its own.
	 * @param string[] $meta   Meta fields to read too.
	 * @param int[]    $period  Start, or 0, and end.
	 * @param int      $limit  Most to read, or 0.
	 * @return array{total:int,items:array[]}
	 */
	private static function posts( $type, $custom, $meta, $period, $limit ) {
		$query = new \WP_Query(
			array(
				'post_type'           => $type,
				'post_status'         => $custom ? array_values( array_diff( get_post_stati(), array( 'trash', 'spam', 'draft', 'auto-draft', 'inherit' ) ) ) : 'publish',
				'has_password'        => false,
				'posts_per_page'      => max( 1, $limit ),
				'fields'              => $limit ? '' : 'ids',
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'suppress_filters'    => true,
				'date_query'          => self::dates( 'post_date_gmt', $period ),
			)
		);
		$items = array();
		foreach ( $limit ? $query->posts : array() as $post ) {
			$items[] = array(
				'date' => (string) get_the_date( 'Y-m-d', $post ),
				'text' => self::post_text( $post, $meta ),
			);
		}
		return array(
			'total' => (int) $query->found_posts,
			'items' => $items,
		);
	}

	/**
	 * What a post says.
	 *
	 * @param \WP_Post $post Post.
	 * @param string[] $meta Meta fields to read too.
	 * @return string
	 */
	private static function post_text( $post, $meta ) {
		if ( 'feedback' === $post->post_type && class_exists( '\Automattic\Jetpack\Forms\ContactForm\Feedback' ) ) {
			$response = \Automattic\Jetpack\Forms\ContactForm\Feedback::get( $post->ID );
			return $response ? Engine::form_answers( $response->get_compiled_fields( 'csv', 'label|value' ) ) : '';
		}
		$values = array();
		foreach ( $meta as $name ) {
			$values[ $name ] = get_post_meta( $post->ID, $name, true );
		}
		// Flattening leaves out passwords, tokens and other secrets.
		$values = Payload::flatten( $values );
		unset( $values['_labels'] );

		$lines = array( $post->post_title, wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $post->post_content ) ) ) );
		foreach ( $values as $name => $value ) {
			$lines[] = $name . ': ' . wp_strip_all_tags( (string) $value );
		}
		return implode( "\n", array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * Approved comments or reviews, newest first.
	 *
	 * @param string $type  comment or review.
	 * @param int[]  $period Start, or 0, and end.
	 * @param int    $limit Most to read, or 0.
	 * @return array{total:int,items:array[]}
	 */
	private static function comments( $type, $period, $limit ) {
		$args  = array(
			'type'       => $type,
			'status'     => 'approve',
			'date_query' => self::dates( 'comment_date_gmt', $period ),
		);
		$items = array();
		foreach ( $limit ? get_comments( $args + array( 'number' => $limit ) ) : array() as $comment ) {
			$rating  = 'review' === $type ? (int) get_comment_meta( (int) $comment->comment_ID, 'rating', true ) : 0;
			$items[] = array(
				'date' => (string) get_comment_date( 'Y-m-d', $comment ),
				'text' => get_the_title( (int) $comment->comment_post_ID ) . ( $rating ? ' (' . $rating . '/5)' : '' ) . ': ' . wp_strip_all_tags( $comment->comment_content ),
			);
		}
		return array(
			'total' => (int) get_comments( $args + array( 'count' => true ) ),
			'items' => $items,
		);
	}

	/**
	 * WooCommerce orders, newest first, without the customer's contact details.
	 *
	 * @param int[] $period Start, or 0, and end.
	 * @param int   $limit  Most to read, or 0.
	 * @return array{total:int,items:array[]}
	 */
	private static function orders( $period, $limit ) {
		$found = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ),
				'limit'        => max( 1, $limit ),
				'paginate'     => true,
				'orderby'      => 'date',
				'order'        => 'DESC',
				'date_created' => $period[0] ? ( $period[0] + 1 ) . '...' . $period[1] : '<=' . $period[1],
			)
		);
		$items = array();
		foreach ( $limit ? $found->orders : array() as $order ) {
			$products = array();
			foreach ( $order->get_items() as $item ) {
				$products[] = $item->get_quantity() . ' x ' . $item->get_name();
			}
			$items[] = array(
				'date' => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : '',
				'text' => implode(
					"\n",
					array_filter(
						array(
							'Order ' . $order->get_order_number() . ' (' . $order->get_status() . '), ' . $order->get_total() . ' ' . $order->get_currency(),
							implode( ', ', $products ),
							$order->get_customer_note() ? 'Customer note: ' . $order->get_customer_note() : '',
						)
					)
				),
			);
		}
		return array(
			'total' => (int) $found->total,
			'items' => $items,
		);
	}

	/**
	 * Newsletter subscribers, newest first. WordPress.com keeps them.
	 *
	 * @param int[] $period Start, or 0, and end.
	 * @param int   $limit Most to read, or 0.
	 * @return array{total:int,items:array[]}|\WP_Error
	 */
	private static function subscribers( $period, $limit ) {
		list( $since, $until ) = $period;

		$total = 0;
		$items = array();
		$page  = 1;
		do {
			$response = Client::wpcom_json_api_request_as_blog(
				sprintf( '/sites/%d/subscribers?per_page=100&sort=date_subscribed&sort_order=desc&page=%d', Manager::get_site_id( true ), $page ),
				'2',
				array( 'timeout' => 20 ),
				null,
				'wpcom'
			);
			$status   = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
			$body     = 200 === $status ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
			if ( ! is_array( $body['subscribers'] ?? null ) ) {
				return is_wp_error( $response ) ? $response : new \WP_Error( 'subscribers_failed', __( 'WordPress.com did not return your subscribers.', 'jetpack-flow-pkg' ), array( 'remote_status' => $status ) );
			}
			$older = ! $body['subscribers'];
			foreach ( $body['subscribers'] as $row ) {
				$time = (int) strtotime( (string) ( $row['date_subscribed'] ?? '' ) );
				if ( $since && $time < $since ) {
					$older = true;
					break;
				}
				if ( $time > $until ) {
					continue;
				}
				++$total;
				if ( count( $items ) < $limit ) {
					// Names and addresses stay here: an AI needs neither to describe growth.
					$items[] = array(
						'date' => (string) wp_date( 'Y-m-d', $time ),
						'text' => empty( $row['is_email_subscriber'] ) ? 'WordPress.com follower' : 'Email subscriber',
					);
				}
			}
			if ( ! $since ) {
				// Without a start, WordPress.com's own total saves reading every page.
				$total = (int) ( $body['total'] ?? $total );
				break;
			}
		} while ( ! $older && ++$page <= 50 && $page <= (int) ( $body['pages'] ?? 1 ) );

		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * Date query for a period. It excludes the start, which the period before it included.
	 *
	 * @param string $column Date column, in GMT.
	 * @param int[]  $period Start, or 0, and end.
	 * @return array
	 */
	private static function dates( $column, $period ) {
		$dates = array(
			array(
				'column'    => $column,
				'before'    => gmdate( 'Y-m-d H:i:s', $period[1] ),
				'inclusive' => true,
			),
		);
		if ( $period[0] ) {
			$dates[] = array(
				'column' => $column,
				'after'  => gmdate( 'Y-m-d H:i:s', $period[0] ),
			);
		}
		return $dates;
	}

	/**
	 * Split a comma-separated list of names.
	 *
	 * @param string $list Names.
	 * @return string[]
	 */
	private static function names( $list ) {
		return array_slice( array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $list ) ), 'strlen' ) ) ), 0, 50 );
	}

	/**
	 * Whether a post type exists and holds what it seems to.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	private static function can_read( $type ) {
		if ( in_array( $type, self::HIDDEN, true ) || ! post_type_exists( $type ) ) {
			return false;
		}
		// WooCommerce usually keeps orders in its own tables, where counting posts would wrongly give 0.
		$orders = '\Automattic\WooCommerce\Utilities\OrderUtil';
		return 0 !== strpos( $type, 'shop_order' ) || ! class_exists( $orders ) || ! $orders::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Post types a step can look at.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	public static function post_types() {
		$types = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			// Most of WordPress' own types hold design, such as templates and fonts.
			if ( self::can_read( $type->name ) && ( ! $type->_builtin || in_array( $type->name, array( 'post', 'page', 'attachment' ), true ) ) ) {
				$types[] = array(
					'value' => $type->name,
					'label' => $type->labels->name ? $type->labels->name : $type->name,
				);
			}
		}
		return $types;
	}

	/**
	 * Meta fields that the newest posts of a type use. Names only.
	 *
	 * @param string $type Post type.
	 * @return string[]
	 */
	public static function meta_fields( $type ) {
		if ( ! self::can_read( $type ) ) {
			return array();
		}
		$ids   = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => array_values( get_post_stati() ),
				'posts_per_page'   => 50,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		$names = array();
		foreach ( $ids as $id ) {
			$names += array_flip( array_map( 'strval', array_keys( (array) get_post_meta( $id ) ) ) );
		}
		$names = array_filter(
			array_map( 'strval', array_keys( $names ) ),
			static fn( $name ) => ! preg_match( Payload::SECRET, $name ) && ! preg_match( '/^_(edit_|wp_|encloseme|pingme)/', $name )
		);
		sort( $names );
		return array_slice( $names, 0, 200 );
	}
}
