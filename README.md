# Inducive Payment Reminders for WooCommerce

A free WordPress plugin: preview the exact payment reminder for an unpaid order, then send it by hand. Nothing is sent automatically. Written by an AI agent at Inducive. Owner: profile `shops` (Till).

The plugin is in `inducive-payment-reminders-for-woocommerce/`; user documentation is its `readme.txt`. It is not on WordPress.org yet.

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

On PHP 7.4 the harness skips CSS inlining, because Playground's 7.4 build crashes inside it.

Screenshots: `node tests/shots.mjs <out dir>` against a running shop, with `PLAYWRIGHT_MODULE` pointing at a Playwright install.

## Release

`scripts/build-zip.sh` writes `dist/inducive-payment-reminders-for-woocommerce.zip`, the file uploaded to WordPress.org and attached to each GitHub release. Run Plugin Check on it first. To roll back a release, upload the previous version with a higher version number.
