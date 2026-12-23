<?php
/**
 * Which orders may get a reminder, and sending one.
 *
 * @package Inducive_Payment_Reminders
 */

defined( 'ABSPATH' ) || exit;

const INDUCIVE_PR_UNPAID_META = '_inducive_pr_unpaid';
const INDUCIVE_PR_COUNT_META  = '_inducive_pr_sent_count';

add_action( 'woocommerce_order_status_changed', 'inducive_pr_clear_unpaid_mark' );
add_action( 'woocommerce_pre_payment_complete', 'inducive_pr_clear_unpaid_mark' );

function inducive_pr_amount_due( $order ) {
	return (float) $order->get_total() - (float) $order->get_total_refunded();
}

function inducive_pr_is_eligible( $order ) {
	if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() || inducive_pr_amount_due( $order ) <= 0 ) {
		return false;
	}
	if ( $order->has_status( 'completed' ) ) {
		return 'yes' === $order->get_meta( INDUCIVE_PR_UNPAID_META ) && inducive_pr_can_mark_unpaid( $order );
	}
	$statuses = array_diff(
		(array) apply_filters( 'inducive_pr_reminder_statuses', array( 'pending', 'on-hold' ) ),
		array( 'completed', 'cancelled', 'refunded' )
	);
	return $order->has_status( $statuses ) && ! $order->get_date_paid();
}

// WooCommerce stamps a paid date on every completed order, so only a gateway's transaction ID proves payment here.
function inducive_pr_can_mark_unpaid( $order ) {
	return $order->has_status( 'completed' ) && ! $order->get_transaction_id();
}

function inducive_pr_clear_unpaid_mark( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && $order->get_meta( INDUCIVE_PR_UNPAID_META ) ) {
		$order->delete_meta_data( INDUCIVE_PR_UNPAID_META );
		$order->save();
	}
}

function inducive_pr_email() {
	$emails = WC()->mailer()->get_emails();
	return $emails['Inducive_PR_Email'];
}

/**
 * The hash covers everything the owner sees plus the number of reminders already sent,
 * so a changed message or a resubmitted form cannot send.
 */
function inducive_pr_hash( $message, $order ) {
	$seen                = $message;
	$seen['attachments'] = array_map( 'wp_basename', $message['attachments'] );
	$seen['sent']        = (int) $order->get_meta( INDUCIVE_PR_COUNT_META );
	return wp_hash( (string) wp_json_encode( $seen ) );
}

/**
 * Returns sent, failed, busy, not_eligible or changed.
 */
function inducive_pr_send( $order_id, $previewed_hash ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$lock = 'inducive_pr_lock_' . $order_id;
	// Core's INSERT IGNORE lock: add_option() would let two simultaneous clicks both through.
	if ( ! WP_Upgrader::create_lock( $lock, MINUTE_IN_SECONDS ) ) {
		return 'busy';
	}
	$result = inducive_pr_send_locked( wc_get_order( $order_id ), $previewed_hash );
	WP_Upgrader::release_lock( $lock );
	return $result;
}

function inducive_pr_send_locked( $order, $previewed_hash ) {
	if ( ! inducive_pr_is_eligible( $order ) ) {
		return 'not_eligible';
	}
	$email   = inducive_pr_email();
	$message = $email->build( $order );
	if ( ! $message['can_send'] || ! hash_equals( inducive_pr_hash( $message, $order ), $previewed_hash ) ) {
		return 'changed';
	}
	$attachments = $message['attachments']
		? implode( ', ', array_map( 'wp_basename', $message['attachments'] ) )
		: __( 'none', 'inducive-payment-reminders-for-woocommerce' );

	if ( ! $email->send_message( $message ) ) {
		/* translators: %s: recipient email address. */
		$order->add_order_note( sprintf( __( 'Payment reminder to %s could not be sent.', 'inducive-payment-reminders-for-woocommerce' ), $message['to'] ), 0, true );
		return 'failed';
	}
	$order->update_meta_data( INDUCIVE_PR_COUNT_META, (int) $order->get_meta( INDUCIVE_PR_COUNT_META ) + 1 );
	$order->save();
	$order->add_order_note(
		sprintf(
			/* translators: 1: recipient email address, 2: email subject, 3: attachment file names or "none". */
			__( 'Payment reminder sent by hand to %1$s. Subject: %2$s. Attachments: %3$s.', 'inducive-payment-reminders-for-woocommerce' ),
			$message['to'],
			$message['subject'],
			$attachments
		),
		0,
		true
	);
	return 'sent';
}
