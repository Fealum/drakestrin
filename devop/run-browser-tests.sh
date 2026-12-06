#!/bin/sh
set -eu
cd "$(dirname "$0")"
sh prepare-tests.sh

if [ "${1:-}" = notifications ]; then
    push_keys=$(docker compose exec -T app php -r 'require "vendor/autoload.php"; $keys = \Minishlink\WebPush\VAPID::createVapidKeys(); echo implode(" ", [$keys["publicKey"], $keys["privateKey"]]);')
    export TEST_WEB_PUSH_ENABLED=true
    export TEST_WEB_PUSH_PUBLIC_KEY="${push_keys%% *}"
    export TEST_WEB_PUSH_PRIVATE_KEY="${push_keys#* }"
    export BROWSER_TEST_SCRIPT=tests/Browser/notifications.mjs
else
    export BROWSER_TEST_SCRIPT=tests/Browser/composer.mjs
fi

docker compose --profile testing --profile browser-testing up -d --wait test-web
docker compose exec -T -e APP_ENV=testing app php tests/Browser/composer-fixture.php
cleanup() {
    test_status=$?
    trap - EXIT
    docker compose exec -T -e APP_ENV=testing app php tests/Browser/composer-fixture.php cleanup || test_status=1
    docker compose --profile testing --profile browser-testing stop test-web || test_status=1
    exit "$test_status"
}
trap cleanup EXIT
docker compose --profile testing --profile browser-testing run --rm -e BROWSER_TEST_SCRIPT browser-tests
