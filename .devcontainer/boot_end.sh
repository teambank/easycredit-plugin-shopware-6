#!/bin/sh
# Dockware runs this with `sh` after shopware.tar.zst is unpacked and MySQL and Apache are up.
set -e

cd /var/www/html

ENV_FILE="/var/www/html/custom/plugins/EasyCreditRatenkauf/.env"
if [ -f "$ENV_FILE" ]; then
  # shellcheck disable=SC1090
  . "$ENV_FILE"
fi

./bin/console plugin:refresh
./bin/console plugin:install --activate EasyCreditRatenkauf

if [ -n "${EASYCREDIT_WEBSHOP_ID:-}" ]; then
  ./bin/console system:config:set EasyCreditRatenkauf.config.webshopId "$EASYCREDIT_WEBSHOP_ID"
fi

if [ -n "${EASYCREDIT_API_PASSWORD:-}" ]; then
  ./bin/console system:config:set EasyCreditRatenkauf.config.apiPassword "$EASYCREDIT_API_PASSWORD"
fi

if [ -n "${EASYCREDIT_API_SIGNATURE:-}" ]; then
  ./bin/console system:config:set EasyCreditRatenkauf.config.apiSignature "$EASYCREDIT_API_SIGNATURE"
fi

./bin/console cache:clear:all
