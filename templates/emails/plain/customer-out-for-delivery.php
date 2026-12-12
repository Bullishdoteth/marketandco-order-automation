<?php
/**
 * Customer out for delivery email (plain text).
 *
 * This template can be overridden by copying it to:
 * yourtheme/woocommerce/emails/plain/customer-out-for-delivery.php
 *
 * @package MarketCoOrderAutomation
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

printf(
	/* translators: %s: customer first name */
	esc_html__( 'Hi %s,', 'market-co-order-automation' ),
	esc_html( $order->get_billing_first_name() )
);
echo "\n\n";

echo esc_html__( 'Good news — your order is out for delivery and should arrive soon.', 'market-co-order-automation' ) . "\n\n";

$target_delivery_date = $order->get_meta( '_mco_target_delivery_date' );
/** This filter is documented in templates/emails/customer-out-for-delivery.php */
$target_delivery_date = apply_filters( 'mco_calculated_delivery_date', $target_delivery_date, $order );

if ( ! empty( $target_delivery_date ) ) {
	printf(
		/* translators: %s: target delivery date */
		esc_html__( 'Estimated delivery date: %s', 'market-co-order-automation' ),
		esc_html( $target_delivery_date )
	);
	echo "\n\n";
}

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
echo "\n";
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
echo "\n";
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );
echo "\n";

if ( ! empty( $additional_content ) ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
