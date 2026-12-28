#!/usr/bin/env bash
# Fresh throwaway shop with all email trapped. Usage: start-shop.sh <empty work dir> [php] [port]
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
work=$(mkdir -p "$1" && cd "$1" && pwd)
php=${2:-8.3}
port=${3:-9481}
mkdir -p "$work/out" "$work/cli" "$work/zips" "$work/plugins"
[ -f "$work/zips/woocommerce.zip" ] || curl -sfL -o "$work/zips/woocommerce.zip" https://downloads.wordpress.org/plugin/woocommerce.11.4.1.zip
unzip -q -o "$work/zips/woocommerce.zip" -d "$work/plugins"
cli="$work/cli/node_modules/@wp-playground/cli/wp-playground.js"
[ -f "$cli" ] || (cd "$work/cli" && npm init -y >/dev/null && npm i --silent @wp-playground/cli@3.1.72)
cd "$work/cli"
exec node --require "$here/loopback.cjs" "$cli" server --port "$port" --php="$php" --blueprint="$here/blueprint.json" \
  --mount-dir "$here/mu-plugins" /wordpress/wp-content/mu-plugins \
  --mount-dir "$work/out" /harness-out \
  --mount-dir "$work/plugins/woocommerce" /wordpress/wp-content/plugins/woocommerce \
  --mount-dir "$here/../inducive-payment-reminders-for-woocommerce" /wordpress/wp-content/plugins/inducive-payment-reminders-for-woocommerce \
  --define-bool DISABLE_WP_CRON true --define-bool WP_DEBUG true --define-bool WP_DEBUG_DISPLAY false \
  --define WP_DEBUG_LOG /harness-out/debug.log
