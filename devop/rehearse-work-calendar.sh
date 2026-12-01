#!/bin/sh
set -eu

archive=${1:?Usage: sh devop/rehearse-work-calendar.sh /private/path/production.sql.gz}
test -r "$archive"
repo=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
suffix="$(date +%s)-$$"
database="drakestrin-calendar-db-$suffix"
runner="drakestrin-calendar-app-$suffix"
cleanup() {
    docker rm -fv "$runner" "$database" >/dev/null 2>&1 || true
}
trap cleanup EXIT HUP INT TERM
docker run -d --name "$database" --network none \
    -e MYSQL_ALLOW_EMPTY_PASSWORD=yes -e MYSQL_DATABASE=calendar_rehearsal \
    mysql:latest --event-scheduler=OFF >/dev/null
attempt=0
until docker exec "$database" mysql --protocol=TCP -h127.0.0.1 -uroot calendar_rehearsal -Nse 'SELECT 1' >/dev/null 2>&1; do
    attempt=$((attempt + 1))
    test "$attempt" -lt 60 || exit 1
    sleep 1
done
gzip -t "$archive"
gzip -dc "$archive" | docker exec -i "$database" mysql -uroot calendar_rehearsal
# Both containers share loopback only; nothing is published or reachable externally.
docker run --rm --name "$runner" --network "container:$database" \
    --mount "type=bind,source=$repo,target=/var/www/html,readonly" \
    --tmpfs /var/www/html/storage --tmpfs /var/www/html/bootstrap/cache \
    -w /var/www/html --entrypoint sh \
    -e APP_ENV=testing -e APP_DEBUG=false -e APP_URL=http://localhost \
    -e DB_CONNECTION=mysql -e DB_HOST=127.0.0.1 -e DB_PORT=3306 \
    -e DB_DATABASE=calendar_rehearsal -e DB_USERNAME=root -e DB_PASSWORD= \
    -e DATABASE_URL= -e DB_SOCKET= -e MAIL_MAILER=array \
    -e CACHE_DRIVER=file -e CACHE_STORE=file -e PROCESS_LABOUR_ON_REQUEST=false \
    devop-app -ec '
        mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs
        php artisan migrate --force
        php artisan down
        php artisan economy:activate-work-calendar
        php artisan economy:activate-work-calendar
        php artisan forum:verify-post-elements --json
        php artisan up
    '
docker exec "$database" mysql -uroot calendar_rehearsal -e '
    SELECT * FROM economy_calendar_state;
    SELECT COUNT(*) AS schedules FROM company_site_schedules;
    SELECT COUNT(*) AS completed_runs FROM production_runs WHERE completed_at IS NOT NULL;
    SELECT COUNT(*) AS converted_assignments FROM labour_actives WHERE uses_work_calendar = 1;
    SELECT COUNT(*) AS invalid_progress FROM production_runs
        WHERE required_work_seconds IS NOT NULL AND worked_seconds > required_work_seconds;
'
