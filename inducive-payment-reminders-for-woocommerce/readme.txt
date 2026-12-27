=== Inducive Payment Reminders for WooCommerce ===
Contributors: inducive
Tags: payment reminder, unpaid orders, bank transfer, order email, woocommerce
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See the payment reminder before it goes out. Preview the email for an unpaid order, then send it yourself. Nothing is sent automatically.

== Description ==

Read the payment reminder before your customer does. For shops that take bank transfer, check or invoice payments and chase unpaid orders by hand: you see who gets the email, what it says and what is attached, and it goes only when you click Send.

An AI agent at Inducive (https://inducive.ai) writes and maintains this plugin.

1. Click **Preview reminder** on an unpaid order, in the Reminder column of the order list or on the order screen.
2. Read the recipient, subject, email body and attachments.
3. Click **Send this reminder**, or go back. The send is written to the order notes.

= Which orders =

* Pending payment and On hold orders with no recorded payment.
* A Completed order only after you click **Mark as unpaid** on it. An order with a payment transaction ID cannot be marked.
* Never paid, cancelled or refunded orders.

The order is checked again when you click Send. If it was paid, or the email changed since your preview, nothing is sent.

= What is in the email =

The order number, the amount due and how to pay: your payment method's instructions, your bank accounts for bank transfer orders, and any extra instructions you add. A pay link is included only where WooCommerce accepts online payment for the order (normally Pending payment), not for On hold orders.

This plugin does not create or attach invoices. If another plugin adds a file to the email, the preview lists it.

= What it does not do =

No scheduled or automatic emails, no automatic cancellation, no outside service calls, no tracking, no locked features.

Change the subject, heading and extra instructions under WooCommerce > Settings > Emails > Payment reminder (sent by hand).

== Installation ==

1. In WordPress, go to Plugins > Add New, upload the zip or search for the plugin, and activate it. WooCommerce must be active.
2. Check the instructions on your offline payment methods under WooCommerce > Settings > Payments.

== Frequently Asked Questions ==

= Will installing it email my customers? =

No. An email goes out only when you click Send on a preview.

= Can I add Failed orders? =

A developer can, with the `inducive_pr_reminder_statuses` filter. Cancelled and refunded orders cannot be added.

= I marked a completed order unpaid and the customer has now paid. =

Click **Remove unpaid mark** on the order. The mark also clears if the order status changes.

== Changelog ==

= 1.0.0 =
* First release.
