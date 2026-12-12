<?php
/**
 * Handles scheduling and execution of automated order transitions.
 *
 * @package MarketCoOrderAutomation
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MCO_Scheduler
 */
class MCO_Scheduler {

	const GROUP               = 'mco-order-automation';
	const DISPATCH_HOOK       = 'mco_order_automation_out_for_delivery';
	const COMPLETE_HOOK       = 'mco_order_automation_complete';
	const META_SCHEDULED      = '_mco_automation_scheduled';
	const META_TARGET_DATE    = '_mco_target_delivery_date';
	const META_DISPATCH_TS    = '_mco_scheduled_dispatch_ts';
	const META_COMPLETION_TS  = '_mco_scheduled_completion_ts';
	const META_OFD_SENT       = '_mco_out_for_delivery_sent';
	const META_OFD_SENT_AT    = '_mco_out_for_delivery_sent_at';
	const META_OFD_EMAIL_SENT = '_mco_out_for_delivery_email_sent';
	const META_COMPLETED_SENT = '_mco_completed_sent';
	const META_COMPLETED_AT   = '_mco_completed_sent_at';
	const META_CANCELLED      = '_mco_automation_cancelled';
	const META_MANUAL_OFD     = '_mco_manual_out_for_delivery';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_order_status_processing', array( $this, 'maybe_schedule_automation' ), 10, 2 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'unschedule_for_order' ), 10, 2 );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'unschedule_for_order' ), 10, 2 );
		add_action( 'woocommerce_order_status_failed', array( $this, 'unschedule_for_order' ), 10, 2 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'unschedule_for_order' ), 10, 2 );

		// Handle manual admin override when order is moved to out-for-delivery.
		add_action( 'woocommerce_order_status_out-for-delivery', array( $this, 'handle_manual_out_for_delivery' ), 10, 2 );

		// Action Scheduler handlers.
		add_action( self::DISPATCH_HOOK, array( $this, 'handle_dispatch' ), 10, 1 );
		add_action( self::COMPLETE_HOOK, array( $this, 'handle_completion' ), 10, 1 );
	}

	/**
	 * Get Africa/Lagos timezone.
	 *
	 * @return DateTimeZone
	 */
	public static function get_timezone() {
		return new DateTimeZone( 'Africa/Lagos' );
	}

	/**
	 * Get the target delivery date (Y-m-d) for an order.
	 *
	 * Uses date_paid when available, falls back to date_created.
	 * Applies the 17:00:00 WAT cutoff rule.
	 *
	 * @param WC_Order $order Order object.
	 * @return DateTimeImmutable|null
	 */
	public static function calculate_target_delivery_date( WC_Order $order ) {
		$tz     = self::get_timezone();
		$source = $order->get_date_paid();
		if ( ! $source ) {
			$source = $order->get_date_created();
		}
		if ( ! $source ) {
			return null;
		}

		$timestamp = $source->getTimestamp();
		$dt        = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( $tz );
		$cutoff    = $dt->setTime( 17, 0, 0 );
		$days      = ( $dt < $cutoff ) ? 1 : 2;
		$target    = $dt->modify( '+' . $days . ' day' )->setTime( 0, 0, 0 );

		return $target;
	}

	/**
	 * Get the stored/calculated target delivery date for an order and expose filter.
	 *
	 * @param WC_Order $order Order object.
	 * @return string
	 */
	public static function get_target_delivery_date( WC_Order $order ) {
		$date = (string) $order->get_meta( self::META_TARGET_DATE );

		/**
		 * Filter the calculated target delivery date for an order.
		 *
		 * @param string   $date  Target delivery date (Y-m-d) or empty string.
		 * @param WC_Order $order Order object.
		 */
		return (string) apply_filters( 'mco_calculated_delivery_date', $date, $order );
	}

	/**
	 * Schedule automation when order enters processing.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order object (optional).
	 * @return void
	 */
	public function maybe_schedule_automation( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Idempotency: do not reschedule if already scheduled or already dispatched.
		if ( $order->get_meta( self::META_SCHEDULED ) || $order->get_meta( self::META_OFD_SENT ) ) {
			return;
		}

		$target = self::calculate_target_delivery_date( $order );
		if ( ! $target ) {
			$order->add_order_note( __( 'MCO automation: Could not calculate target delivery date; automation not scheduled.', 'market-co-order-automation' ) );
			$order->save();
			return;
		}

		$tz          = self::get_timezone();
		$target_date = $target->format( 'Y-m-d' );
		$dispatch_dt = new DateTimeImmutable( $target_date . ' 13:00:00', $tz );
		$complete_dt = new DateTimeImmutable( $target_date . ' 20:00:00', $tz );
		$dispatch_ts = $dispatch_dt->getTimestamp();
		$complete_ts = $complete_dt->getTimestamp();
		$now_ts      = ( new DateTimeImmutable( 'now', $tz ) )->getTimestamp();
		$args        = array( 'order_id' => (int) $order->get_id() );

		// If dispatch time is already past, schedule ASAP so guardrails can run safely.
		if ( $dispatch_ts <= $now_ts ) {
			$dispatch_ts = time() + 30;
		}

		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			$order->add_order_note( __( 'MCO automation: Action Scheduler is unavailable; automation not scheduled.', 'market-co-order-automation' ) );
			$order->save();
			return;
		}

		if ( ! as_next_scheduled_action( self::DISPATCH_HOOK, $args, self::GROUP ) ) {
			as_schedule_single_action( $dispatch_ts, self::DISPATCH_HOOK, $args, self::GROUP );
		}

		$completion_scheduled = false;
		if ( $complete_ts > $now_ts ) {
			if ( ! as_next_scheduled_action( self::COMPLETE_HOOK, $args, self::GROUP ) ) {
				as_schedule_single_action( $complete_ts, self::COMPLETE_HOOK, $args, self::GROUP );
			}
			$completion_scheduled = true;
		} else {
			$order->add_order_note( __( 'MCO automation: Completion time is in the past; completion was not auto-scheduled.', 'market-co-order-automation' ) );
		}

		$order->update_meta_data( self::META_SCHEDULED, 1 );
		$order->update_meta_data( self::META_CANCELLED, 0 );
		$order->update_meta_data( self::META_TARGET_DATE, $target_date );
		$order->update_meta_data( self::META_DISPATCH_TS, $dispatch_ts );
		$order->update_meta_data( self::META_COMPLETION_TS, $completion_scheduled ? $complete_ts : 0 );
		$order->add_order_note(
			sprintf(
				/* translators: 1: target date, 2: dispatch datetime, 3: completion datetime/status */
				__( 'MCO automation scheduled. Target delivery date: %1$s. Dispatch: %2$s WAT. Completion: %3$s.', 'market-co-order-automation' ),
				$target_date,
				wp_date( 'Y-m-d H:i:s', $dispatch_ts, $tz ),
				$completion_scheduled ? wp_date( 'Y-m-d H:i:s', $complete_ts, $tz ) . ' WAT' : __( 'not scheduled (past due)', 'market-co-order-automation' )
			)
		);
		$order->save();
	}

	/**
	 * Unschedule pending actions when an order is cancelled/refunded/failed/completed.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order object.
	 * @return void
	 */
	public function unschedule_for_order( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$had_actions = self::has_scheduled_actions( (int) $order->get_id() );
		self::unschedule_all( (int) $order->get_id() );

		if ( $had_actions ) {
			$order->add_order_note( __( 'MCO automation: Pending scheduled actions were unscheduled due to order status change.', 'market-co-order-automation' ) );
			$order->save();
		}
	}

	/**
	 * Handle manual admin transition to Out for Delivery.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order object.
	 * @return void
	 */
	public function handle_manual_out_for_delivery( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// If automation already marked it as sent, this is our own transition.
		if ( $order->get_meta( self::META_OFD_SENT ) ) {
			// Still ensure email is triggered for automation path if needed.
			if ( ! $order->get_meta( self::META_OFD_EMAIL_SENT ) ) {
				do_action( 'mco_send_out_for_delivery_email', (int) $order->get_id(), $order );
			}
			return;
		}

		// Manual override.
		$args = array( 'order_id' => (int) $order->get_id() );
		self::unschedule_dispatch( (int) $order->get_id() );

		$tz          = self::get_timezone();
		$target_date = (string) $order->get_meta( self::META_TARGET_DATE );
		if ( '' === $target_date ) {
			$target_date = ( new DateTimeImmutable( 'now', $tz ) )->format( 'Y-m-d' );
			$order->update_meta_data( self::META_TARGET_DATE, $target_date );
		}

		$order->update_meta_data( self::META_OFD_SENT, 1 );
		$order->update_meta_data( self::META_OFD_SENT_AT, gmdate( 'c' ) );
		$order->update_meta_data( self::META_MANUAL_OFD, 1 );
		$order->update_meta_data( self::META_SCHEDULED, 1 );

		$complete_ts = ( new DateTimeImmutable( $target_date . ' 20:00:00', $tz ) )->getTimestamp();
		$now_ts      = ( new DateTimeImmutable( 'now', $tz ) )->getTimestamp();

		if ( $complete_ts > $now_ts ) {
			if ( function_exists( 'as_next_scheduled_action' ) && ! as_next_scheduled_action( self::COMPLETE_HOOK, $args, self::GROUP ) ) {
				as_schedule_single_action( $complete_ts, self::COMPLETE_HOOK, $args, self::GROUP );
			}
			$order->update_meta_data( self::META_COMPLETION_TS, $complete_ts );
			$order->add_order_note( __( 'MCO automation: Manual Out for Delivery detected. Dispatch cancelled; completion scheduled for 20:00:00 WAT.', 'market-co-order-automation' ) );
		} else {
			// Do not retroactively auto-complete.
			self::unschedule_completion( (int) $order->get_id() );
			$order->update_meta_data( self::META_COMPLETION_TS, 0 );
			$order->add_order_note( __( 'MCO automation: Manual Out for Delivery detected after 20:00:00 WAT. No automatic completion scheduled.', 'market-co-order-automation' ) );
		}

		$order->save();

		// Trigger custom email for manual transition.
		do_action( 'mco_send_out_for_delivery_email', (int) $order->get_id(), $order );
	}

	/**
	 * Action Scheduler callback: mark order Out for Delivery.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_dispatch( $order_id ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return;
		}

		if ( $order->get_meta( self::META_OFD_SENT ) ) {
			return;
		}

		// Guardrail: only transition from processing.
		if ( 'processing' !== $order->get_status() ) {
			$order->add_order_note( __( 'MCO automation: Out-for-delivery dispatch skipped because order is no longer processing.', 'market-co-order-automation' ) );
			$order->save();
			return;
		}

		$order->update_meta_data( self::META_OFD_SENT, 1 );
		$order->update_meta_data( self::META_OFD_SENT_AT, gmdate( 'c' ) );
		$order->save();

		$order->update_status( 'out-for-delivery', __( 'Automated transition: Order marked Out for Delivery.', 'market-co-order-automation' ) );

		// Ensure email is triggered (also handled by status hook fallback).
		$refreshed_order = wc_get_order( absint( $order_id ) );
		if ( $refreshed_order && ! $refreshed_order->get_meta( self::META_OFD_EMAIL_SENT ) ) {
			do_action( 'mco_send_out_for_delivery_email', (int) $refreshed_order->get_id(), $refreshed_order );
		}
	}

	/**
	 * Action Scheduler callback: mark order Completed.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function handle_completion( $order_id ) {
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return;
		}

		if ( $order->get_meta( self::META_COMPLETED_SENT ) ) {
			return;
		}

		// Guardrails.
		if ( 'out-for-delivery' !== $order->get_status() ) {
			$order->add_order_note( __( 'MCO automation: Completion skipped because order is not Out for Delivery.', 'market-co-order-automation' ) );
			$order->save();
			return;
		}

		if ( ! $order->get_meta( self::META_OFD_SENT ) ) {
			$order->add_order_note( __( 'MCO automation: Completion skipped because out-for-delivery flag is missing.', 'market-co-order-automation' ) );
			$order->save();
			return;
		}

		$order->update_meta_data( self::META_COMPLETED_SENT, 1 );
		$order->update_meta_data( self::META_COMPLETED_AT, gmdate( 'c' ) );
		$order->save();

		$order->update_status( 'completed', __( 'Automated transition: Order marked Completed/Delivered.', 'market-co-order-automation' ) );
	}

	/**
	 * Unschedule dispatch action for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function unschedule_dispatch( $order_id ) {
		$order_id = absint( $order_id );
		$args     = array( 'order_id' => $order_id );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::DISPATCH_HOOK, $args, self::GROUP );
		}
	}

	/**
	 * Unschedule completion action for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function unschedule_completion( $order_id ) {
		$order_id = absint( $order_id );
		$args     = array( 'order_id' => $order_id );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::COMPLETE_HOOK, $args, self::GROUP );
		}
	}

	/**
	 * Unschedule all automation actions for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public static function unschedule_all( $order_id ) {
		self::unschedule_dispatch( $order_id );
		self::unschedule_completion( $order_id );
	}

	/**
	 * Check whether an order has any scheduled automation actions.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function has_scheduled_actions( $order_id ) {
		$order_id = absint( $order_id );
		$args     = array( 'order_id' => $order_id );

		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return false;
		}

		$dispatch = as_next_scheduled_action( self::DISPATCH_HOOK, $args, self::GROUP );
		$complete = as_next_scheduled_action( self::COMPLETE_HOOK, $args, self::GROUP );

		return ( false !== $dispatch || false !== $complete );
	}

	/**
	 * Get next scheduled timestamps for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array{dispatch:int|false,complete:int|false}
	 */
	public static function get_next_scheduled_timestamps( $order_id ) {
		$order_id = absint( $order_id );
		$args     = array( 'order_id' => $order_id );

		return array(
			'dispatch' => function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( self::DISPATCH_HOOK, $args, self::GROUP ) : false,
			'complete' => function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( self::COMPLETE_HOOK, $args, self::GROUP ) : false,
		);
	}

	/**
	 * Cancel automation for an order (unschedule + mark meta).
	 *
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public static function cancel_automation_for_order( WC_Order $order ) {
		self::unschedule_all( (int) $order->get_id() );
		$order->update_meta_data( self::META_CANCELLED, 1 );
		$order->update_meta_data( self::META_SCHEDULED, 0 );
		$order->update_meta_data( self::META_DISPATCH_TS, 0 );
		$order->update_meta_data( self::META_COMPLETION_TS, 0 );
		$order->add_order_note( __( 'MCO automation: Automation cancelled manually by admin.', 'market-co-order-automation' ) );
		$order->save();
	}
}
