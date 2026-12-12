<?php
/**
 * Plugin Name: Market & Co. Order Automation
 * Plugin URI: https://marketandco.ng
 * Description: Automates WooCommerce order status transitions and customer notifications using Action Scheduler.
 * Version: 1.0.0
 * Author: Market & Co.
 * Text Domain: market-co-order-automation
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 9.0
 *
 * @package MarketCoOrderAutomation
 */

defined( 'ABSPATH' ) || exit;

define( 'MCO_OA_VERSION', '1.0.0' );
define( 'MCO_OA_PLUGIN_FILE', __FILE__ );
define( 'MCO_OA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MCO_OA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MCO_OA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Declare WooCommerce HPOS compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Load plugin classes.
 */
require_once MCO_OA_PLUGIN_DIR . 'includes/class-mco-order-status.php';
require_once MCO_OA_PLUGIN_DIR . 'includes/class-mco-scheduler.php';
require_once MCO_OA_PLUGIN_DIR . 'includes/class-mco-admin.php';
require_once MCO_OA_PLUGIN_DIR . 'includes/class-mco-plugin.php';

/**
 * Initialize plugin after plugins are loaded.
 *
 * @return void
 */
function mco_oa_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>';
				echo esc_html__( 'Market & Co. Order Automation requires WooCommerce to be installed and active.', 'market-co-order-automation' );
				echo '</p></div>';
			}
		);
		return;
	}

	MCO_Plugin::instance();
}
add_action( 'plugins_loaded', 'mco_oa_init' );
