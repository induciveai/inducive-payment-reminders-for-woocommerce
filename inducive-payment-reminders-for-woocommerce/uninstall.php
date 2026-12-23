<?php
/**
 * Removes the email settings. Order notes and order meta stay as the shop's own records.
 *
 * @package Inducive_Payment_Reminders
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_inducive_pr_reminder_settings' );
