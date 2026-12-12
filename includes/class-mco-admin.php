<?php
/**
 * Admin UI for Market & Co. Order Automation.
 *
 * @package MarketCoOrderAutomation
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MCO_Admin
 */
class MCO_Admin {

	/**
	 * Scheduler instance.
	 *
	 * @var MCO_Scheduler
	 */
	private $scheduler;

	/**
	 * Constructor.
	 *
	 * @param MCO_Scheduler $scheduler Scheduler instance.
	 */
	public function __construct( MCO_Scheduler $scheduler ) {
		$this->scheduler = $scheduler;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		// Orders list columns (HPOS + legacy).
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_order_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_order_column' ), 20, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_order_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_order_column' ), 20, 2 );

		// Order details meta box.
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );

		// Admin action for cancelling automation.
		add_action( 'admin_post_mco_cancel_automation', array( $this, 'handle_cancel_automation' ) );
	}

	/**
	 * Add Scheduled Delivery column.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_order_column( $columns ) {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$new_columns['mco_scheduled_delivery'] = __( 'Scheduled Delivery', 'market-co-order-automation' );
			}
		}

		if ( ! isset( $new_columns['mco_scheduled_delivery'] ) ) {
			$new_columns['mco_scheduled_delivery'] = __( 'Scheduled Delivery', 'market-co-order-automation' );
		}

		return $new_columns;
	}

	/**
	 * Render HPOS orders list column.
	 *
	 * @param string   $column Column key.
	 * @param WC_Order $order  Order object.
	 * @return void
	 */
	public function render_hpos_order_column( $column, $order ) {
		if ( 'mco_scheduled_delivery' !== $column || ! $order instanceof WC_Order ) {
			return;
		}

		echo wp_kses_post( $this->get_column_html( $order ) );
	}

	/**
	 * Render legacy orders list column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_legacy_order_column( $column, $post_id ) {
		if ( 'mco_scheduled_delivery' !== $column ) {
			return;
		}

		$order = wc_get_order( absint( $post_id ) );
		if ( ! $order ) {
			return;
		}

		echo wp_kses_post( $this->get_column_html( $order ) );
	}

	/**
	 * Build column HTML.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	private function get_column_html( WC_Order $order ) {
		$target_date = MCO_Scheduler::get_target_delivery_date( $order );
		$next        = MCO_Scheduler::get_next_scheduled_timestamps( (int) $order->get_id() );
		$tz          = MCO_Scheduler::get_timezone();
		$state       = $this->get_automation_state_label( $order, $next, $tz );

		if ( empty( $target_date ) && empty( $state ) ) {
			return '<span style="color:#999;">—</span>';
		}

		$html = '';
		if ( ! empty( $target_date ) ) {
			$html .= '<strong>' . esc_html( $target_date ) . '</strong><br>';
		}
		$html .= '<span>' . esc_html( $state ) . '</span>';

		return $html;
	}

	/**
	 * Get human-readable automation state.
	 *
	 * @param WC_Order     $order Order object.
	 * @param array        $next  Next scheduled timestamps.
	 * @param DateTimeZone $tz    Timezone.
	 * @return string
	 */
	private function get_automation_state_label( WC_Order $order, $next, DateTimeZone $tz ) {
		if ( $order->get_meta( MCO_Scheduler::META_COMPLETED_SENT ) || 'completed' === $order->get_status() ) {
			return __( 'Completed', 'market-co-order-automation' );
		}

		if ( $order->get_meta( MCO_Scheduler::META_OFD_SENT ) || 'out-for-delivery' === $order->get_status() ) {
			if ( ! empty( $next['complete'] ) ) {
				return sprintf(
					/* translators: %s: scheduled completion time */
					__( 'Dispatched (Completes: %s WAT)', 'market-co-order-automation' ),
					wp_date( 'M j, g:i A', (int) $next['complete'], $tz )
				);
			}
			return __( 'Dispatched', 'market-co-order-automation' );
		}

		if ( $order->get_meta( MCO_Scheduler::META_CANCELLED ) ) {
			return __( 'Automation cancelled', 'market-co-order-automation' );
		}

		if ( ! empty( $next['dispatch'] ) ) {
			return sprintf(
				/* translators: %s: scheduled dispatch time */
				__( 'Scheduled: %s WAT', 'market-co-order-automation' ),
				wp_date( 'M j, g:i A', (int) $next['dispatch'], $tz )
			);
		}

		if ( $order->get_meta( MCO_Scheduler::META_SCHEDULED ) ) {
			return __( 'Scheduled (no pending action)', 'market-co-order-automation' );
		}

		return '';
	}

	/**
	 * Register meta boxes for order screens (HPOS + legacy).
	 *
	 * @return void
	 */
	public function add_meta_boxes() {
		$screens = array( 'shop_order' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		$screens = array_unique( array_filter( $screens ) );

		foreach ( $screens as $screen ) {
			add_meta_box(
				'mco-order-automation',
				__( 'Market & Co. Delivery Automation', 'market-co-order-automation' ),
				array( $this, 'render_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the order automation meta box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post or order object.
	 * @return void
	 */
	public function render_meta_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			echo '<p>' . esc_html__( 'Order not found.', 'market-co-order-automation' ) . '</p>';
			return;
		}

		$tz          = MCO_Scheduler::get_timezone();
		$target_date = MCO_Scheduler::get_target_delivery_date( $order );
		$next        = MCO_Scheduler::get_next_scheduled_timestamps( (int) $order->get_id() );
		$dispatch_ts = $next['dispatch'] ? (int) $next['dispatch'] : (int) $order->get_meta( MCO_Scheduler::META_DISPATCH_TS );
		$complete_ts = $next['complete'] ? (int) $next['complete'] : (int) $order->get_meta( MCO_Scheduler::META_COMPLETION_TS );
		$state       = $this->get_automation_state_label( $order, $next, $tz );

		echo '<p><strong>' . esc_html__( 'Target delivery date:', 'market-co-order-automation' ) . '</strong><br>';
		echo esc_html( $target_date ? $target_date : __( 'Not set', 'market-co-order-automation' ) ) . '</p>';

		echo '<p><strong>' . esc_html__( 'Automation state:', 'market-co-order-automation' ) . '</strong><br>';
		echo esc_html( $state ? $state : __( 'Not scheduled', 'market-co-order-automation' ) ) . '</p>';

		echo '<p><strong>' . esc_html__( 'Dispatch (Out for Delivery):', 'market-co-order-automation' ) . '</strong><br>';
		echo esc_html( $dispatch_ts > 0 ? wp_date( 'Y-m-d H:i:s', $dispatch_ts, $tz ) . ' WAT' : __( 'Not scheduled', 'market-co-order-automation' ) ) . '</p>';

		echo '<p><strong>' . esc_html__( 'Completion:', 'market-co-order-automation' ) . '</strong><br>';
		echo esc_html( $complete_ts > 0 ? wp_date( 'Y-m-d H:i:s', $complete_ts, $tz ) . ' WAT' : __( 'Not scheduled', 'market-co-order-automation' ) ) . '</p>';

		$can_cancel = ( ! empty( $next['dispatch'] ) || ! empty( $next['complete'] ) );
		if ( $can_cancel && current_user_can( 'manage_woocommerce' ) ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'   => 'mco_cancel_automation',
						'order_id' => (int) $order->get_id(),
					),
					admin_url( 'admin-post.php' )
				),
				'mco_cancel_automation_' . (int) $order->get_id()
			);

			echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '" onclick="return confirm(\'' . esc_js( __( 'Cancel scheduled automation for this order?', 'market-co-order-automation' ) ) . '\');">';
			echo esc_html__( 'Cancel Automation', 'market-co-order-automation' );
			echo '</a></p>';
		}
	}

	/**
	 * Handle manual cancellation of automation from the admin meta box.
	 *
	 * @return void
	 */
	public function handle_cancel_automation() {
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $order_id || ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'mco_cancel_automation_' . $order_id ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			wp_die( esc_html__( 'Invalid request.', 'market-co-order-automation' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'market-co-order-automation' ) );
		}

		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order ) {
			MCO_Scheduler::cancel_automation_for_order( $order );
		}

		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = $order instanceof WC_Order ? $order->get_edit_order_url() : admin_url( 'admin.php?page=wc-orders' );
		}

		wp_safe_redirect( $redirect );
		exit;
	}
}
