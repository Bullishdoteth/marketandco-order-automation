<?php
/**
 * Customer out for delivery email (HTML).
 *
 * This template can be overridden by copying it to:
 * yourtheme/woocommerce/emails/customer-out-for-delivery.php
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

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p>
	<?php
	printf(
		/* translators: %s: customer first name */
		esc_html__( 'Hi %s,', 'market-co-order-automation' ),
		esc_html( $order->get_billing_first_name() )
	);
	?>
</p>

<p><?php esc_html_e( 'Good news — your order is out for delivery and should arrive soon.', 'market-co-order-automation' ); ?></p>

<?php
$target_delivery_date = $order->get_meta( '_mco_target_delivery_date' );
/**
 * Filter the calculated target delivery date exposed to templates/emails.
 *
 * @param string   $target_delivery_date Target delivery date (Y-m-d).
 * @param WC_Order $order                Order object.
 */
$target_delivery_date = apply_filters( 'mco_calculated_delivery_date', $target_delivery_date, $order );

if ( ! empty( $target_delivery_date ) ) :
	?>
	<p>
		<?php
		printf(
			/* translators: %s: target delivery date */
			esc_html__( 'Estimated delivery date: %s', 'market-co-order-automation' ),
			esc_html( $target_delivery_date )
		);
		?>
	</p>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );

if ( ! empty( $additional_content ) ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
