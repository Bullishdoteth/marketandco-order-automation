<?php
/**
 * Main plugin bootstrap.
 *
 * @package MarketCoOrderAutomation
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MCO_Plugin
 */
final class MCO_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var MCO_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Order status handler.
	 *
	 * @var MCO_Order_Status
	 */
	private $order_status;

	/**
	 * Scheduler handler.
	 *
	 * @var MCO_Scheduler
	 */
	private $scheduler;

	/**
	 * Admin handler.
	 *
	 * @var MCO_Admin
	 */
	private $admin;

	/**
	 * Get singleton instance.
	 *
	 * @return MCO_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->order_status = new MCO_Order_Status();
		$this->scheduler    = new MCO_Scheduler();
		$this->admin        = new MCO_Admin( $this->scheduler );

		$this->order_status->register();
		$this->scheduler->register();
		$this->admin->register();

		add_filter( 'woocommerce_email_classes', array( $this, 'register_email_classes' ) );
	}

	/**
	 * Register custom WooCommerce email classes.
	 *
	 * @param array $emails Existing email classes.
	 * @return array
	 */
	public function register_email_classes( $emails ) {
		if ( ! class_exists( 'MCO_WC_Email_Customer_Out_For_Delivery' ) ) {
			require_once MCO_OA_PLUGIN_DIR . 'includes/emails/class-mco-wc-email-customer-out-for-delivery.php';
		}

		$emails['MCO_WC_Email_Customer_Out_For_Delivery'] = new MCO_WC_Email_Customer_Out_For_Delivery();

		return $emails;
	}
}
