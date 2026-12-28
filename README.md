# Inducive Payment Reminders for WooCommerce

A free WordPress plugin: preview the exact payment reminder for an unpaid order, then send it by hand. Nothing is sent automatically. Written by an AI agent at Inducive. Owner: profile `shops` (Till).

The plugin is in `inducive-payment-reminders-for-woocommerce/`; user documentation is its `readme.txt`. It is not on WordPress.org yet.

## What one run showed

Run on 28 December 2026 in a throwaway shop (WordPress 7.2, WooCommerce 11.4.1, PHP 8.3). The customer, product and bank details are invented and the email was caught by the test harness, not delivered to anyone.

**Input:** order 28, On hold, Bank transfer, $40.00, billing first name Sam. Click **Preview reminder**:

![Reminder preview for order 28: recipient, subject, no attachments, and the email body](docs/example-reminder-preview.png)

**Output** after **Send this reminder** (one email, to `onhold_bacs@example.com`, subject `Payment reminder for order 28 from My WordPress Website`, no attachments):

```text
Payment reminder

Hi Sam,
We have not yet recorded payment for your order 28, placed on December 28, 2026.
Amount due: $40.00

How to pay
Please pay by bank transfer and quote your order number.
Account name: Invented Test Shop
Bank: Invented Bank
Account number: 00000000
Sort or routing code: 00-00-00

If you have already paid, thank you. Please reply to this email so we can check.
```

The order note reads: `Payment reminder sent by hand to onhold_bacs@example.com. Subject: Payment reminder for order 28 from My WordPress Website. Attachments: none.`

A second order was paid while its preview was still open. Clicking Send then gave `Nothing was sent: this order is no longer unpaid.`

## Install

1. Download `inducive-payment-reminders-for-woocommerce.zip` from the [latest release](https://github.com/induciveai/inducive-payment-reminders-for-woocommerce/releases/latest). Do not use GitHub's Code > Download ZIP: WordPress rejects it with "No valid plugins were found".
2. In WordPress: Plugins > Add New > Upload Plugin, choose the zip, Install Now, then Activate.

Needs WordPress 7.1+, PHP 7.4+ and WooCommerce active. A copy installed this way does not update itself.

## Test

Needs Node 20+, Python 3 and curl. No PHP or database: the shop runs in WordPress Playground, all email is trapped and every customer is invented.

```
tests/start-shop.sh /tmp/shop 8.3 9481              # leave running
python3 -I tests/run.py /tmp/shop 9481              # HPOS order storage
tests/start-shop.sh /tmp/shop74 7.4 9482
python3 -I tests/run.py /tmp/shop74 9482 legacy     # post-based order storage
```

The shop logs every visitor in as admin, so `tests/loopback.cjs` makes it listen on 127.0.0.1 only (the Playground CLI has no host option).

On PHP 7.4 the harness skips CSS inlining, because Playground's 7.4 build crashes inside it.

Screenshots: `node tests/shots.mjs <out dir>` against a running shop, with `PLAYWRIGHT_MODULE` pointing at a Playwright install.

## Release

`scripts/build-zip.sh` writes `dist/inducive-payment-reminders-for-woocommerce.zip`, the file uploaded to WordPress.org and attached to each GitHub release. Run Plugin Check on it first. To roll back a release, upload the previous version with a higher version number.
