<?php
/**
 * Promos: Promo class.
 *
 * @package automattic/jetpack-premium-analytics
 */

namespace Automattic\Jetpack\PremiumAnalytics;

/**
 * Represents a promotional card the dashboard offers.
 *
 * @since 0.20.0
 */
final class Promo {

	/**
	 * Promo identifier, namespaced like `acme/offer`.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $slug;

	/**
	 * Where the promo renders.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $placement = '';

	/**
	 * Namespaced ID of the dashboard section a `section-footer` promo attaches to.
	 *
	 * @since $$next-version$$
	 * @var string|null
	 */
	public $target = null;

	/**
	 * Script module that draws the card's content region; the card keeps the frame.
	 *
	 * @since $$next-version$$
	 * @var string|null
	 */
	public $render_module = null;

	/**
	 * Sort order.
	 *
	 * @since 0.20.0
	 * @var int
	 */
	public $order = 10;

	/**
	 * Card title.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $title = '';

	/**
	 * Name of the icon the card draws beside the title, from the set the card knows.
	 *
	 * @since $$next-version$$
	 * @var string|null
	 */
	public $title_icon = null;

	/**
	 * Card description.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $description = '';

	/**
	 * Call-to-action label.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $cta_label = '';

	/**
	 * Call-to-action URL.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $cta_url = '';

	/**
	 * Call-to-action style: `primary` is filled, `secondary` is outlined.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $cta_variant = 'primary';

	/**
	 * Whether the user may dismiss the promo.
	 *
	 * @since 0.20.0
	 * @var bool
	 */
	public $dismissible = true;

	/**
	 * Days a dismissal lasts before the promo returns.
	 *
	 * @since 0.20.0
	 * @var int
	 */
	public $snooze_days = 90;

	/**
	 * Capability a user needs to be offered the promo. The Stats roles setting can let an editor or
	 * an author open the dashboard, and an upgrade is not theirs to buy.
	 *
	 * @since 0.20.0
	 * @var string
	 */
	public $capability = 'manage_options';

	/**
	 * Availability flag or callback; null when the registration declared none.
	 *
	 * @var bool|callable|null
	 */
	private $is_available = null;

	/**
	 * Constructor.
	 *
	 * @since 0.20.0
	 *
	 * @param string $slug Promo identifier.
	 * @param array  $args Optional. Promo arguments.
	 */
	public function __construct( $slug, $args = array() ) {
		$this->slug = $slug;

		$this->set_props( $args );
	}

	/**
	 * Returns whether this promo should be shown. A promo with no rule is not.
	 *
	 * @since 0.20.0
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( null === $this->is_available ) {
			return false;
		}

		if ( is_bool( $this->is_available ) ) {
			return $this->is_available;
		}

		return is_callable( $this->is_available )
			? (bool) call_user_func( $this->is_available, $this )
			: false;
	}

	/**
	 * Returns the representation sent to the browser.
	 *
	 * @since 0.20.0
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'slug'          => $this->slug,
			'placement'     => $this->placement,
			'target'        => $this->target,
			'render_module' => $this->render_module,
			'order'         => (int) $this->order,
			'title'         => $this->title,
			'title_icon'    => $this->title_icon,
			'description'   => $this->description,
			'cta_label'     => $this->cta_label,
			'cta_url'       => $this->cta_url,
			'cta_variant'   => $this->cta_variant,
			'dismissible'   => $this->dismissible,
			'snooze_days'   => $this->snooze_days,
		);
	}

	/**
	 * Hydrates promo properties from the args array.
	 *
	 * @param array $args Promo arguments.
	 * @return void
	 */
	private function set_props( $args ) {
		if ( ! is_array( $args ) ) {
			return;
		}

		if ( isset( $args['placement'] ) ) {
			$this->placement = (string) $args['placement'];
		}

		if ( isset( $args['target'] ) ) {
			$this->target = trim( (string) $args['target'] );
		}

		if ( isset( $args['render_module'] ) ) {
			$this->render_module = trim( (string) $args['render_module'] );
		}

		if ( isset( $args['order'] ) ) {
			$this->order = (int) $args['order'];
		}

		// Trimmed: whitespace alone would satisfy the required-field checks and render as an empty card.
		if ( isset( $args['title'] ) ) {
			$this->title = trim( (string) $args['title'] );
		}

		if ( isset( $args['title_icon'] ) ) {
			$this->title_icon = trim( (string) $args['title_icon'] );
		}

		if ( isset( $args['description'] ) ) {
			$this->description = trim( (string) $args['description'] );
		}

		if ( isset( $args['cta_label'] ) ) {
			$this->cta_label = trim( (string) $args['cta_label'] );
		}

		if ( isset( $args['cta_url'] ) ) {
			$this->cta_url = trim( (string) $args['cta_url'] );
		}

		if ( isset( $args['cta_variant'] ) ) {
			$this->cta_variant = trim( (string) $args['cta_variant'] );
		}

		if ( isset( $args['dismissible'] ) ) {
			$this->dismissible = (bool) $args['dismissible'];
		}

		if ( isset( $args['snooze_days'] ) ) {
			$this->snooze_days = (int) $args['snooze_days'];
		}

		if ( isset( $args['capability'] ) ) {
			$this->capability = trim( (string) $args['capability'] );
		}

		if ( array_key_exists( 'is_available', $args ) ) {
			$this->is_available = $args['is_available'];
		}
	}
}
