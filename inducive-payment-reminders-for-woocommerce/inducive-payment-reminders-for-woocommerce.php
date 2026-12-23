<?php
/**
 * Plugin Name: Inducive Payment Reminders for WooCommerce
 * Description: Preview the exact payment reminder for an unpaid order, then send it by hand. Nothing is sent automatically.
 * Version: 1.0.0
 * Requires at least: 7.1
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Inducive
 * Author URI: https://inducive.ai
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: inducive-payment-reminders-for-woocommerce
 * WC tested up to: 11.4
 *
 * @package Inducive_Payment_Reminders
 */

defined( 'ABSPATH' ) || exit;

define( 'INDUCIVE_PR_FILE', __FILE__ );

require __DIR__ . '/includes/orders.php';
require __DIR__ . '/includes/admin.php';

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', INDUCIVE_PR_FILE, true );
		}
	}
);

add_filter(
	'woocommerce_email_classes',
	function ( $emails ) {
		require_once __DIR__ . '/includes/class-inducive-pr-email.php';
		$emails['Inducive_PR_Email'] = new Inducive_PR_Email();
		return $emails;
	}
);
