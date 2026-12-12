<?php
/**
 * Uninstall handler for Market & Co. Order Automation.
 *
 * Fired when the plugin is uninstalled.
 *
 * @package MarketCoOrderAutomation
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Unschedule any pending Action Scheduler actions registered by this plugin.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'mco_order_automation_out_for_delivery', null, 'mco-order-automation' );
	as_unschedule_all_actions( 'mco_order_automation_complete', null, 'mco-order-automation' );
}
