<?php
/**
 * Order list button, order screen box, preview page and form handlers.
 *
 * @package Inducive_Payment_Reminders
 */

defined( 'ABSPATH' ) || exit;

const INDUCIVE_PR_CAP = 'edit_shop_orders';

// A column of our own, because WooCommerce hides its Actions column by default.
add_filter( 'manage_woocommerce_page_wc-orders_columns', 'inducive_pr_list_column', 20 );
add_filter( 'manage_edit-shop_order_columns', 'inducive_pr_list_column', 20 );
add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'inducive_pr_list_cell', 10, 2 );
add_action( 'manage_shop_order_posts_custom_column', 'inducive_pr_list_cell', 10, 2 );
add_action( 'add_meta_boxes', 'inducive_pr_add_meta_box', 10, 2 );
add_action( 'admin_menu', 'inducive_pr_add_preview_page' );
add_action( 'admin_post_inducive_pr_send', 'inducive_pr_handle_send' );
add_action( 'admin_post_inducive_pr_mark', 'inducive_pr_handle_mark' );
add_action( 'admin_notices', 'inducive_pr_notice' );

function inducive_pr_preview_url( $order_id ) {
	return admin_url( 'admin.php?page=inducive-pr-preview&order_id=' . (int) $order_id );
}

function inducive_pr_list_column( $columns ) {
	if ( current_user_can( INDUCIVE_PR_CAP ) ) {
		$columns['inducive_pr'] = __( 'Reminder', 'inducive-payment-reminders-for-woocommerce' );
	}
	return $columns;
}

function inducive_pr_list_cell( $column, $order_or_id ) {
	if ( 'inducive_pr' !== $column ) {
		return;
	}
	$order = wc_get_order( $order_or_id );
	if ( inducive_pr_is_eligible( $order ) ) {
		echo '<a href="' . esc_url( inducive_pr_preview_url( $order->get_id() ) ) . '">' . esc_html__( 'Preview reminder', 'inducive-payment-reminders-for-woocommerce' ) . '</a>';
	}
}

function inducive_pr_add_meta_box( $screen_id, $post_or_order ) {
	if ( wc_get_page_screen_id( 'shop-order' ) !== $screen_id || ! current_user_can( INDUCIVE_PR_CAP ) ) {
		return;
	}
	$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
	if ( ! $order instanceof WC_Order || ( ! inducive_pr_can_mark_unpaid( $order ) && ! inducive_pr_is_eligible( $order ) ) ) {
		return;
	}
	add_meta_box(
		'inducive-pr',
		__( 'Payment reminder', 'inducive-payment-reminders-for-woocommerce' ),
		function () use ( $order ) {
			inducive_pr_meta_box( $order );
		},
		$screen_id,
		'side',
		'high'
	);
}

function inducive_pr_meta_box( $order ) {
	if ( inducive_pr_is_eligible( $order ) ) {
		echo '<p><a class="button button-primary" href="' . esc_url( inducive_pr_preview_url( $order->get_id() ) ) . '">' . esc_html__( 'Preview reminder', 'inducive-payment-reminders-for-woocommerce' ) . '</a></p>';
		echo '<p>' . esc_html__( 'Nothing is sent until you click Send on the preview.', 'inducive-payment-reminders-for-woocommerce' ) . '</p>';
	}
	if ( ! inducive_pr_can_mark_unpaid( $order ) ) {
		return;
	}
	$marked = 'yes' === $order->get_meta( INDUCIVE_PR_UNPAID_META );
	$url    = wp_nonce_url(
		admin_url( 'admin-post.php?action=inducive_pr_mark&order_id=' . $order->get_id() . '&unpaid=' . ( $marked ? '0' : '1' ) ),
		'inducive_pr_mark_' . $order->get_id()
	);
	if ( ! $marked ) {
		echo '<p>' . esc_html__( 'Completed but not paid for? Mark it unpaid to be able to send a reminder.', 'inducive-payment-reminders-for-woocommerce' ) . '</p>';
	}
	echo '<p><a class="button" href="' . esc_url( $url ) . '">';
	echo esc_html( $marked ? __( 'Remove unpaid mark', 'inducive-payment-reminders-for-woocommerce' ) : __( 'Mark as unpaid', 'inducive-payment-reminders-for-woocommerce' ) );
	echo '</a></p>';
}

function inducive_pr_handle_mark() {
	$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
	check_admin_referer( 'inducive_pr_mark_' . $order_id );
	$order = wc_get_order( $order_id );
	if ( ! current_user_can( INDUCIVE_PR_CAP ) || ! $order || ! inducive_pr_can_mark_unpaid( $order ) ) {
		wp_die( esc_html__( 'You cannot change this order.', 'inducive-payment-reminders-for-woocommerce' ), 403 );
	}
	if ( ! empty( $_GET['unpaid'] ) ) {
		$order->update_meta_data( INDUCIVE_PR_UNPAID_META, 'yes' );
		$order->add_order_note( __( 'Marked as unpaid for payment reminders.', 'inducive-payment-reminders-for-woocommerce' ), 0, true );
	} else {
		$order->delete_meta_data( INDUCIVE_PR_UNPAID_META );
		$order->add_order_note( __( 'Unpaid mark removed.', 'inducive-payment-reminders-for-woocommerce' ), 0, true );
	}
	$order->save();
	wp_safe_redirect( $order->get_edit_order_url() );
	exit;
}

function inducive_pr_handle_send() {
	$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
	check_admin_referer( 'inducive_pr_send_' . $order_id );
	$order = wc_get_order( $order_id );
	if ( ! current_user_can( INDUCIVE_PR_CAP ) || ! $order ) {
		wp_die( esc_html__( 'You cannot send this reminder.', 'inducive-payment-reminders-for-woocommerce' ), 403 );
	}
	$hash   = isset( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : '';
	$result = inducive_pr_send( $order_id, $hash );
	$url    = 'changed' === $result ? inducive_pr_preview_url( $order_id ) : $order->get_edit_order_url();
	wp_safe_redirect( add_query_arg( 'inducive_pr_result', $result, $url ) );
	exit;
}

function inducive_pr_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks a fixed message to show.
	$result   = isset( $_GET['inducive_pr_result'] ) ? sanitize_key( $_GET['inducive_pr_result'] ) : '';
	$messages = array(
		'sent'         => array( 'success', __( 'Payment reminder sent. It is recorded in the order notes.', 'inducive-payment-reminders-for-woocommerce' ) ),
		'failed'       => array( 'error', __( 'The site could not send the email. Check your email setup.', 'inducive-payment-reminders-for-woocommerce' ) ),
		'busy'         => array( 'warning', __( 'A reminder for this order is already being sent.', 'inducive-payment-reminders-for-woocommerce' ) ),
		'not_eligible' => array( 'warning', __( 'Nothing was sent: this order is no longer unpaid.', 'inducive-payment-reminders-for-woocommerce' ) ),
		'changed'      => array( 'warning', __( 'Nothing was sent: the email or the order changed since your preview. Check it again.', 'inducive-payment-reminders-for-woocommerce' ) ),
	);
	if ( isset( $messages[ $result ] ) ) {
		echo '<div class="notice notice-' . esc_attr( $messages[ $result ][0] ) . '"><p>' . esc_html( $messages[ $result ][1] ) . '</p></div>';
	}
}

function inducive_pr_add_preview_page() {
	$hook = add_submenu_page(
		'',
		__( 'Reminder preview', 'inducive-payment-reminders-for-woocommerce' ),
		'',
		INDUCIVE_PR_CAP,
		'inducive-pr-preview',
		'inducive_pr_preview_page'
	);
	add_action( 'load-' . $hook, 'inducive_pr_set_page_title' );
}

// A page with no menu parent gets no title from WordPress, which then passes null to strip_tags().
function inducive_pr_set_page_title() {
	global $title;
	$title = __( 'Reminder preview', 'inducive-payment-reminders-for-woocommerce' );
}

function inducive_pr_preview_page() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page, capability checked by WordPress.
	$order = wc_get_order( isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0 );
	echo '<div class="wrap">';
	if ( ! inducive_pr_is_eligible( $order ) ) {
		echo '<h1>' . esc_html__( 'Reminder preview', 'inducive-payment-reminders-for-woocommerce' ) . '</h1>';
		echo '<p>' . esc_html__( 'This order cannot get a payment reminder. Only unpaid orders can.', 'inducive-payment-reminders-for-woocommerce' ) . '</p></div>';
		return;
	}
	$email    = inducive_pr_email();
	$message  = $email->build( $order );
	$settings = admin_url( 'admin.php?page=wc-settings&tab=email&section=inducive_pr_email' );

	/* translators: %s: order number. */
	echo '<h1>' . esc_html( sprintf( __( 'Reminder preview: order %s', 'inducive-payment-reminders-for-woocommerce' ), $order->get_order_number() ) ) . '</h1>';
	echo '<p>' . esc_html__( 'Nothing has been sent.', 'inducive-payment-reminders-for-woocommerce' ) . ' ';
	/* translators: %d: number of reminders. */
	echo esc_html( sprintf( __( 'Reminders sent for this order so far: %d.', 'inducive-payment-reminders-for-woocommerce' ), (int) $order->get_meta( INDUCIVE_PR_COUNT_META ) ) ) . '</p>';

	echo '<table class="form-table" role="presentation">';
	inducive_pr_row( __( 'To', 'inducive-payment-reminders-for-woocommerce' ), $message['to'] ? $message['to'] : __( 'This order has no email address.', 'inducive-payment-reminders-for-woocommerce' ) );
	foreach ( preg_split( '/\r?\n/', $message['headers'] ) as $header ) {
		if ( preg_match( '/^(cc|bcc):\s*(.+)$/i', $header, $found ) ) {
			inducive_pr_row( ucfirst( strtolower( $found[1] ) ), $found[2] );
		}
	}
	inducive_pr_row( __( 'Subject', 'inducive-payment-reminders-for-woocommerce' ), $message['subject'] );
	inducive_pr_row(
		__( 'Attachments', 'inducive-payment-reminders-for-woocommerce' ),
		$message['attachments'] ? implode( ', ', array_map( 'wp_basename', $message['attachments'] ) ) : __( 'None. No invoice is attached.', 'inducive-payment-reminders-for-woocommerce' )
	);
	echo '</table>';

	// esc_attr() keeps existing entities, which would let the frame show something other than what is sent.
	$frame = str_replace( '&', '&amp;', $email->preview_html( $message['content'] ) );
	echo '<iframe sandbox title="' . esc_attr__( 'Email body', 'inducive-payment-reminders-for-woocommerce' ) . '" style="width:100%;max-width:760px;height:640px;border:1px solid #c3c4c7;background:#fff" srcdoc="' . esc_attr( $frame ) . '"></iframe>';

	if ( ! $message['can_send'] ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This cannot be sent: it needs an email address and a way to pay. Add instructions to the payment method, or under Extra payment instructions.', 'inducive-payment-reminders-for-woocommerce' ) . '</p></div>';
	}

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'inducive_pr_send_' . $order->get_id() );
	echo '<input type="hidden" name="action" value="inducive_pr_send">';
	echo '<input type="hidden" name="order_id" value="' . esc_attr( $order->get_id() ) . '">';
	echo '<input type="hidden" name="hash" value="' . esc_attr( inducive_pr_hash( $message, $order ) ) . '">';
	echo '<p class="submit">';
	if ( $message['can_send'] ) {
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Send this reminder', 'inducive-payment-reminders-for-woocommerce' ) . '</button> ';
	}
	echo '<a class="button" href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'Back to the order', 'inducive-payment-reminders-for-woocommerce' ) . '</a> ';
	if ( current_user_can( 'manage_woocommerce' ) ) {
		echo '<a class="button button-link" href="' . esc_url( $settings ) . '">' . esc_html__( 'Edit the email text', 'inducive-payment-reminders-for-woocommerce' ) . '</a>';
	}
	echo '</p></form></div>';
}

function inducive_pr_row( $label, $value ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
}
