#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p dist
rm -f dist/inducive-payment-reminders-for-woocommerce.zip
zip -q -r -X dist/inducive-payment-reminders-for-woocommerce.zip inducive-payment-reminders-for-woocommerce
unzip -l dist/inducive-payment-reminders-for-woocommerce.zip
