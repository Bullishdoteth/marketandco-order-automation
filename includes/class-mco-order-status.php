<?php
/**
 * Registers the custom "Out for Delivery" order status.
 *
 * @package MarketCoOrderAutomation
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MCO_Order_Status
 */
class MCO_Order_Status {

	/**
	 * Status slug without wc- prefix.
	 */
	const STATUS_SLUG = 'out-for-delivery';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( $this, 'add_to_order_statuses' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', array( $this, 'mark_as_paid_status' ) );
	}

	/**
	 * Register the custom post status for orders.
	 *
	 * @return void
	 */
	public function register_status() {
		register_post_status(
			'wc-' . self::STATUS_SLUG,
			array(
				'label'                     => _x( 'Out for Delivery', 'Order status', 'market-co-order-automation' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop(
					'Out for Delivery <span class="count">(%s)</span>',
					'Out for Delivery <span class="count">(%s)</span>',
					'market-co-order-automation'
				),
			)
		);
	}

	/**
	 * Add status to WooCommerce order status list.
	 *
	 * @param array $order_statuses Existing statuses.
	 * @return array
	 */
	public function add_to_order_statuses( $order_statuses ) {
		$new_statuses = array();

		foreach ( $order_statuses as $key => $label ) {
			$new_statuses[ $key ] = $label;

			// Place "Out for Delivery" immediately after "Processing".
			if ( 'wc-processing' === $key ) {
				$new_statuses[ 'wc-' . self::STATUS_SLUG ] = _x( 'Out for Delivery', 'Order status', 'market-co-order-automation' );
			}
		}

		if ( ! isset( $new_statuses[ 'wc-' . self::STATUS_SLUG ] ) ) {
			$new_statuses[ 'wc-' . self::STATUS_SLUG ] = _x( 'Out for Delivery', 'Order status', 'market-co-order-automation' );
		}

		return $new_statuses;
	}

	/**
	 * Treat Out for Delivery as a paid status.
	 *
	 * @param array $statuses Paid statuses.
	 * @return array
	 */
	public function mark_as_paid_status( $statuses ) {
		if ( ! in_array( self::STATUS_SLUG, $statuses, true ) ) {
			$statuses[] = self::STATUS_SLUG;
		}

		return $statuses;
	}
}
