<?php
/**
 * Customer Out for Delivery email.
 *
 * @package MarketCoOrderAutomation
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Email' ) ) {
	return;
}

/**
 * Class MCO_WC_Email_Customer_Out_For_Delivery
 */
class MCO_WC_Email_Customer_Out_For_Delivery extends WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'mco_customer_out_for_delivery';
		$this->customer_email = true;
		$this->title          = __( 'Out for Delivery order', 'market-co-order-automation' );
		$this->description    = __( 'This email is sent to customers when their order is marked Out for Delivery.', 'market-co-order-automation' );
		$this->template_html  = 'emails/customer-out-for-delivery.php';
		$this->template_plain = 'emails/plain/customer-out-for-delivery.php';
		$this->template_base  = MCO_OA_PLUGIN_DIR . 'templates/';
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
			'{site_title}'   => '',
		);

		// Triggered explicitly by the scheduler/admin handler for reliability.
		add_action( 'mco_send_out_for_delivery_email', array( $this, 'trigger' ), 10, 2 );

		parent::__construct();
	}

	/**
	 * Get default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Your {site_title} order #{order_number} is out for delivery', 'market-co-order-automation' );
	}

	/**
	 * Get default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your order is out for delivery', 'market-co-order-automation' );
	}

	/**
	 * Trigger the email.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order object.
	 * @return void
	 */
	public function trigger( $order_id, $order = null ) {
		$this->setup_locale();

		$order = $order instanceof WC_Order ? $order : wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			$this->restore_locale();
			return;
		}

		$this->object    = $order;
		$this->recipient = $order->get_billing_email();

		$this->placeholders['{order_date}']   = wc_format_datetime( $this->object->get_date_created() );
		$this->placeholders['{order_number}'] = $this->object->get_order_number();
		$this->placeholders['{site_title}']   = $this->get_blogname();

		// Idempotency: do not send duplicate emails.
		if ( $this->object->get_meta( MCO_Scheduler::META_OFD_EMAIL_SENT ) ) {
			$this->restore_locale();
			return;
		}

		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );

			if ( $sent ) {
				$this->object->update_meta_data( MCO_Scheduler::META_OFD_EMAIL_SENT, 1 );
				$this->object->save();
			}
		}

		$this->restore_locale();
	}

	/**
	 * Get HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Get plain content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'              => $this->object,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
			),
			'',
			$this->template_base
		);
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Thank you for shopping with us.', 'market-co-order-automation' );
	}
}
