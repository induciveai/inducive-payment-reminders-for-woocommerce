<?php
/**
 * Throwaway local shop only: traps all email, blocks outside HTTP, seeds invented orders.
 */

add_filter(
	'pre_wp_mail',
	function ( $unused, $mail ) {
		$mail['attachments'] = array_values( (array) ( $mail['attachments'] ?? array() ) );
		file_put_contents( '/harness-out/mail.jsonl', wp_json_encode( $mail ) . "\n", FILE_APPEND );
		return ! get_option( 'harness_mail_fails' );
	},
	PHP_INT_MAX,
	2
);

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		file_put_contents( '/harness-out/http.log', $url . "\n", FILE_APPEND );
		return new WP_Error( 'harness_blocked', 'outside HTTP blocked in test shop' );
	},
	PHP_INT_MAX,
	3
);

// Playground's PHP 7.4 build crashes in libxml_clear_errors(), so CSS inlining is skipped there.
if ( PHP_VERSION_ID < 80000 ) {
	add_filter(
		'woocommerce_email_content_type',
		function () {
			return 'text/plain';
		}
	);
}

add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
add_filter( 'woocommerce_enable_setup_wizard', '__return_false' );

add_filter(
	'user_has_cap',
	function ( $caps ) {
		if ( isset( $_SERVER['HTTP_X_HARNESS_NOCAP'] ) ) {
			unset( $caps['edit_shop_orders'] );
		}
		return $caps;
	}
);

add_filter(
	'woocommerce_email_attachments',
	function ( $files, $email_id ) {
		if ( 'inducive_pr_reminder' === $email_id && get_option( 'harness_attach' ) ) {
			$path = WP_CONTENT_DIR . '/uploads/invented-invoice.txt';
			file_put_contents( $path, 'invented' );
			$files[] = $path;
		}
		return $files;
	},
	10,
	2
);

add_filter(
	'woocommerce_email_headers',
	function ( $headers, $email_id ) {
		if ( 'inducive_pr_reminder' === $email_id && get_option( 'harness_bcc' ) ) {
			$headers .= "Bcc: books@example.com\r\n";
		}
		return $headers;
	},
	10,
	2
);

// Writes the locale the email is being built under into its subject and body.
foreach ( array( 'woocommerce_email_subject_inducive_pr_reminder', 'woocommerce_email_footer_text' ) as $harness_filter ) {
	add_filter(
		$harness_filter,
		function ( $text ) {
			return get_option( 'harness_locale_probe' ) ? $text . ' locale=' . determine_locale() : $text;
		}
	);
}

function harness_orders() {
	// name => [status, gateway, paid]
	return array(
		'pending_bacs'    => array( 'pending', 'bacs', false ),
		'pending_none'    => array( 'pending', '', false ),
		'onhold_bacs'     => array( 'on-hold', 'bacs', false ),
		'onhold_bacs2'    => array( 'on-hold', 'bacs', false ),
		'onhold_cheque'   => array( 'on-hold', 'cheque', false ),
		'completed_owed'  => array( 'completed', 'bacs', false ),
		'completed_paid'  => array( 'completed', 'bacs', true ),
		'processing_paid' => array( 'processing', 'bacs', true ),
		'onhold_paid'     => array( 'on-hold', 'bacs', true ),
		'failed'          => array( 'failed', 'bacs', false ),
		'cancelled'       => array( 'cancelled', 'bacs', false ),
		'refunded'        => array( 'refunded', 'bacs', false ),
	);
}

function harness_seed() {
	if ( get_option( 'harness_legacy' ) ) {
		update_option( 'woocommerce_custom_orders_table_enabled', 'no' );
	} else {
		wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
		update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
	}
	update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes', 'title' => 'Bank transfer', 'instructions' => 'Please pay by bank transfer and quote your order number.' ) );
	update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => 'Invented Test Shop', 'account_number' => '00000000', 'bank_name' => 'Invented Bank', 'sort_code' => '00-00-00', 'iban' => '', 'bic' => '' ) ) );
	update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes', 'title' => 'Check payment', 'instructions' => 'Please mail a check.' ) );
	delete_user_meta( 1, 'locale' );
	foreach ( array( 'harness_locale_probe', 'harness_mail_fails', 'harness_attach', 'harness_bcc', 'woocommerce_inducive_pr_reminder_settings' ) as $option ) {
		delete_option( $option );
	}
	foreach ( get_option( 'harness_ids', array() ) as $old ) {
		$order = wc_get_order( $old );
		if ( $order ) {
			$order->delete( true );
		}
	}
	$product = new WC_Product_Simple();
	$product->set_name( 'Invented oak shelf' );
	$product->set_regular_price( '40' );
	$product->save();
	$ids = array();
	foreach ( harness_orders() as $name => list( $status, $gateway, $paid ) ) {
		$order = wc_create_order();
		$order->add_product( $product, 1 );
		$order->set_address( array( 'first_name' => 'Sam', 'last_name' => 'Invented', 'email' => "$name@example.com", 'address_1' => '1 Nowhere Road', 'city' => 'Testville', 'postcode' => '00000', 'country' => 'US' ), 'billing' );
		if ( $gateway ) {
			$order->set_payment_method( $gateway );
			$order->set_payment_method_title( 'bacs' === $gateway ? 'Bank transfer' : 'Check payment' );
		}
		$order->calculate_totals();
		$order->save();
		$order->update_status( $status );
		$order->set_date_paid( $paid ? time() : null );
		$order->save();
		$ids[ $name ] = $order->get_id();
	}
	update_option( 'harness_ids', $ids );
	return $ids;
}

add_action(
	'init',
	function () {
		if ( empty( $_GET['harness'] ) || ! function_exists( 'WC' ) ) {
			return;
		}
		$ids   = get_option( 'harness_ids', array() );
		$order = isset( $_GET['order'] ) ? wc_get_order( $ids[ $_GET['order'] ] ) : null;
		switch ( $_GET['harness'] ) {
			case 'seed':
				$result = harness_seed();
				break;
			case 'pay':
				$order->payment_complete();
				$result = wc_get_order( $order->get_id() )->get_status();
				break;
			case 'status':
				$order->update_status( sanitize_key( $_GET['to'] ) );
				$result = $order->get_status();
				break;
			case 'opt':
				update_option( sanitize_key( $_GET['k'] ), sanitize_text_field( $_GET['v'] ) );
				$result = true;
				break;
			case 'settings':
				update_option( 'woocommerce_inducive_pr_reminder_settings', array( 'subject' => sanitize_text_field( $_GET['subject'] ) ) );
				$result = true;
				break;
			case 'charged':
				$order->set_transaction_id( 'invented-txn' );
				$order->save();
				$result = true;
				break;
			case 'name':
				$order->set_billing_first_name( wp_unslash( $_GET['to'] ) );
				$order->save();
				$result = $order->get_billing_first_name();
				break;
			case 'admin_locale':
				update_user_meta( 1, 'locale', sanitize_text_field( $_GET['to'] ) );
				$result = get_user_locale( 1 );
				break;
			case 'lock':
				add_option( 'inducive_pr_lock_' . $order->get_id() . '.lock', time(), '', false );
				$result = true;
				break;
			case 'unlock':
				delete_option( 'inducive_pr_lock_' . $order->get_id() . '.lock' );
				$result = true;
				break;
			case 'cheque_blank':
				update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'yes', 'title' => 'Check payment', 'instructions' => '' ) );
				$result = true;
				break;
			case 'order':
				$notes = array();
				foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id(), 'order' => 'ASC' ) ) as $note ) {
					$notes[] = wp_strip_all_tags( $note->content );
				}
				$result = array(
					'status' => $order->get_status(),
					'notes'  => $notes,
					'mark'   => $order->get_meta( '_inducive_pr_unpaid' ),
				);
				break;
			default:
				$result = array(
					'php'         => PHP_VERSION,
					'wp'          => get_bloginfo( 'version' ),
					'woocommerce' => WC()->version,
					'hpos'        => \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(),
					'cron'        => array_values( preg_grep( '/inducive/', array_merge( array(), ...array_map( 'array_keys', array_values( array_filter( _get_cron_array(), 'is_array' ) ) ) ) ) ),
				);
		}
		wp_send_json( $result );
	},
	99
);
