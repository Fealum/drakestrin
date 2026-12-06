# Drakestrin

## Testing

Feature tests use a separate MySQL service (`db-test`), account, and volume. There is no published port or access to the development database. The initial database is built from `devop/database/usr_l3s658_1.sql` and the application migrations, because the migrations extend the imported legacy schema.

Prepare it once, and again after adding migrations:

```bash
sh devop/prepare-tests.sh
```

Then run tests from the application container:

```bash
cd devop
docker compose exec -T app php artisan test
```

PHPUnit forces the dedicated test credentials. The test bootstrap rejects cached Laravel configuration and any database host, name, or account other than the dedicated test connection. Run `php artisan config:clear` in the app container before tests if configuration was cached. Test mail uses the array mailer.

The browser regression creates a disposable user/thread in the test database and runs Chromium with and without JavaScript:

```bash
sh devop/run-browser-tests.sh
```

It installs Playwright and Chromium inside a temporary Docker container, checks autosave/commands/quoting/source selection/errors/conflicts and ordinary form publication, and writes desktop/mobile screenshots under `storage/app/testing`. The script removes its database fixture and stops the test web server afterwards. Avoid running this browser script concurrently with the feature suite, which changes global permission defaults in some tests.

## Composer And Post Elements

The composer uses ordinary POST forms with Alpine and HTMX enhancement. HTMX commands return composer HTML, validation failures return an error fragment, and successful publication redirects to the published post. Autosave waits for the previous save; explicit commands wait for autosave. Cross-device conflicts preserve the local form and require opening the newer draft before further writes.

With JavaScript, navigating away warns while edits or commands remain unconfirmed, including after failed saves or cross-device conflicts. Confirmed publication and ordinary form submission do not trigger this warning. A response for an older autosave revision never marks newer edits as saved; they retain the unsaved status until their own save succeeds.

Messages accept the optional placeholders `[transfer /]`, `[poll /]`, and `[scene /]` (the space is optional; `[action /]` remains an alias). The **speichern** button applies pending changes and replaces placeholders across all messages with configurable draft elements. Publishing also applies pending changes, but if it expands placeholders it returns to the composer instead of publishing. Newly inserted blocks receive a yellow halo that fades over 2.7 seconds, without an insertion notice. This also works without JavaScript; reduced-motion preferences replace the fade with a stationary timed highlight. Fill in and review the new elements before publishing again. Scene placeholders begin a scene outside one and normally end it inside one; before a following transfer they instead change the scene and deliberately bind following draft transfers to the new context. Existing transfers still cannot be moved across scene boundaries. Conversion respects permissions and scene boundaries, leaves quoted/code examples literal, and rejects splitting inside BBCode formatting. Errors save the original text without partially converting it. JavaScript autosave never converts placeholders or applies staged removals or positions. Adjacent text sections merge on save when their smiley settings match, without redrawing the editor during autosave.

The composer displays neutral text slots before, between, and after non-message elements. Empty slots fade with CSS and are never persisted as draft or published content. Text sections have no move or removal controls; clear their contents to remove them. Textareas use native CSS `field-sizing: content`, with manual resizing available as a fallback. Without JavaScript, placeholders replace insertion buttons, while non-message blocks offer position selectors and removal checkboxes. Checked blocks collapse visually and can be restored by unchecking them before saving. Saving or publishing applies all staged edits together and validates the final scene layout; position ties resolve deterministically in original order, with moved blocks placed before or after their destination according to movement direction. JavaScript offers one shared formatting toolbar that stays below the navigation while scrolling, inserts blocks at the active text cursor through the same server-side marker conversion, and retains valid-destination arrows and immediate removal icons. New scene blocks default to the current date and time; deliberately cleared or previously unset dates stay empty and must be filled before publication.

Configured non-message blocks collapse to compact previews after an explicit save; completed transfers also collapse when focus leaves their block with JavaScript. Native details controls reopen their fields with or without JavaScript. Incomplete blocks and blocks returned with validation errors remain expanded. Preview readiness is only a display hint: publication still validates permissions, scene state, poll settings, and stock independently. Poll previews contain no voting controls, and transfer previews use only inventory already visible to the composer. Autosave never replaces the open editor or its selection, but refreshes server-calculated movement and insertion options. Empty text slots do not count as movement destinations.

Scene controls offer only context-valid start/end/change choices. Location radios use searchable results in pages of twenty, retaining any selection outside the current results; ordinary search and paging buttons work without JavaScript. JavaScript fetches just the results and immediately applies scene-context changes. Story-time inputs and displayed timestamps both use the configured application timezone (`Europe/Berlin`). The author portrait stays beside the editor while scrolling, and the sticky toolbar softly fades the content below it.

JavaScript commands keep the form locked while its response may replace it. Insertion shows a temporary text split and loading placeholder at the cursor; removal hides the block immediately; movement applies the server-provided destination through CSS order without reordering indexed form fields. All visual changes are restored after rejection, server errors, or network failure. Hidden pending fields remain in the submitted form. Ordinary HTML submissions remain authoritative without JavaScript.

Composer POST requests do not prepare account-bar/sidebar queries or run subscription-mail catch-up. Online activity is still updated, publication still invokes its normal notification handler, and ordinary page visits retain globally throttled mail catch-up for installations without cron. Permission fetching uses its existing invalidated caches and eager-loads permit definitions on cache misses. Post indexes cover character/thread history and thread post cursors; stock and scene checks are never cached across requests.

Run `sh devop/profile-composer.sh` for an isolated, repeatable composer profile against the testing database. It creates and removes its own browser fixture, reports SQL counts, middleware timings and slow queries for cold/warm text saves and action insertion. This is an in-process server diagnostic, not a browser/network benchmark. Do not run it concurrently with other tests or browser fixtures.

Action sources and recipients use the reusable `entity-picker` Blade component: native radio choices with portraits or icons, plus local JavaScript filtering when there are more than six eligible recipients. Filtering never changes eligibility or clears a selected recipient. JavaScript source changes immediately switch the preloaded inventory; character changes refresh the composer while preserving message text. Without JavaScript, use the source/character confirmation buttons or save the draft to refresh its context. The author header shows the selected portrait and name alongside the character choices and creation tile; on small screens the editor uses the full available width.

Run the read-only migration verifier before and after the verification deployment:

```bash
docker compose -f devop/docker-compose.yml exec -T app php artisan forum:verify-post-elements
# Machine-readable output; returns a non-zero status if discrepancies exist:
docker compose -f devop/docker-compose.yml exec -T app php artisan forum:verify-post-elements --json
```

It checks element subtypes, transfer links, scene boundaries, and legacy poll settings/options/votes/participation. While the old columns exist, it also compares message bodies and smileys and verifies preserved character signatures. After cleanup, it explicitly reports that legacy message comparisons are no longer available. Discrepancies include representative record IDs.

The separate `2026_11_11_090000_drop_legacy_post_content_and_signatures` migration runs this audit before any schema changes. It refuses cleanup on discrepancies, then drops `posts.message`, `posts.smilies`, `posts.signature`, `characters.signature`, `users.hide_signature`, and `bb3_config.ch_signature`. Message text and per-message smileys live exclusively in `post_messages`; former character signatures remain in profile text. `thread_scenes` is still active and is not removed. Legacy poll data and scene anchors remain for their existing verification checks.

Deploy this cleanup in maintenance mode with a fresh, verified database backup. It is deliberately irreversible: `migrate:rollback` cannot reconstruct removed signature preferences. Older application releases still depend on the removed post columns, so a code-only Deployer rollback across this cleanup is not supported.

## Company Working Hours And History

See the [legacy economy parity checklist](docs/legacy-economy-parity.md) for
migration decisions, the release gate, and the proposed transport scope.

Each site works eight elapsed hours per day, initially starting at 08:00 in
Europe/Berlin. Owners and managers can change the start hour for the next local
day; overlapping shifts are rejected. Recipe durations mean working seconds.
Strikes preserve progress, and wages that end a strike resume eligibility at
the payment instant. The private site history is available to owners, managers,
and that site's foremen. Sellers retain their existing stock access.

The additive migration leaves the working calendar inactive. Deploy the code
and migrate under maintenance mode, then run:

```bash
php artisan economy:activate-work-calendar
php artisan up
```

Activation persists its cutoff, catches up legacy production through it,
converts unfinished work, and reconciles inventory, wages, mutations, and
completed runs before enabling the calendar. It uses the same database lock
as normal processing. On failure, keep maintenance mode enabled, resolve the
reported issue, and repeat the command; the original cutoff is retained.
Inert legacy assignments without a worker/site remain untouched.
Do not perform a code-only rollback after activation; restore a compatible
database backup. The history migration deliberately has no destructive down.

Rehearse against a private SQL backup before deployment:

```bash
sh devop/rehearse-work-calendar.sh /private/path/production.sql.gz
```

This restores into disposable containers sharing an isolated loopback, runs migrations and
activation twice, verifies post elements, and removes the containers and
volumes. Its application storage is temporary; it does not put the local
website into maintenance mode. Mail is captured in memory.

The company browser regression uses the dedicated testing database:

```bash
docker compose -f devop/docker-compose.yml exec -T -e APP_ENV=testing app php tests/Browser/company-fixture.php
docker compose -f devop/docker-compose.yml --profile testing --profile browser-testing run --rm browser-tests sh -c 'apk add --no-cache chromium >/dev/null && npm install --prefix /tmp/composer-browser playwright@1.56.1 --no-audit --no-fund >/dev/null && node tests/Browser/company.mjs'
docker compose -f devop/docker-compose.yml exec -T -e APP_ENV=testing app php tests/Browser/company-fixture.php cleanup
```

It checks desktop/mobile layouts, JavaScript enabled/disabled, site navigation,
history filters, worker details, horizontal overflow, and unstyled sections.
Screenshots are written to the ignored storage/app/testing directory.

## Local email

The development Docker Compose stack captures all SMTP mail with Mailpit. Its inbox is available at http://localhost:8025; SMTP remains internal at `mailpit:1025` and does not deliver messages externally.

## Deployment

Deployer runs inside the application container, which has the deployment SSH key mounted as a Docker secret. The recipe in `deploy.php` deploys `master` to `zeus06.de:2222` under `~/html/drakestrin`.

Set `SSH_KEY` in `devop/.env` to the absolute path of the private key authorized by the deployment host, for example `SSH_KEY=/home/username/.ssh/hosting_key`. The placeholder file cannot authenticate. Passphrase-protected keys must also be loaded into the host SSH agent with `ssh-add`; Compose forwards the agent into the application container.

Before deploying, commit and push everything Deployer should publish. It fetches the repository from GitHub and cannot see uncommitted local files.

```bash
git status
git push origin master
docker compose -f devop/docker-compose.yml up -d app
docker exec -it drakestrin_app vendor/bin/dep deploy --branch=master zeus06.de
```

The deployment creates a release, installs production Composer dependencies, links the shared `.env`, `storage`, and `public/img`, caches Laravel configuration, routes, views, and events, runs `php artisan migrate --force`, and atomically switches the `current` symlink. Three releases are retained.

The web server's document root must point to `~/html/drakestrin/current/public`. On the first deployment, configure `~/html/drakestrin/shared/.env` with the production application, database, and SMTP settings. In particular, use `APP_ENV=production`, `APP_DEBUG=false`, the public `APP_URL`, and the real production mail server rather than Mailpit.

The public `APP_URL` supplies the host for canonical URLs and `/sitemap.xml`. For a preview that runs with `APP_ENV=production`, set `SEO_INDEXABLE=false` before caching the configuration.

Useful commands:

```bash
# Show deployed releases
docker exec -it drakestrin_app vendor/bin/dep releases zeus06.de

# Show production migration status
docker exec -it drakestrin_app vendor/bin/dep artisan:migrate:status zeus06.de

# Roll the current symlink back to the preceding release
docker exec -it drakestrin_app vendor/bin/dep rollback zeus06.de

# Clear a stale deployment lock after an interrupted deployment
docker exec -it drakestrin_app vendor/bin/dep deploy:unlock zeus06.de
```

A rollback changes the deployed code and symlink only. It does not reverse database migrations; incompatible migrations must be handled separately and deliberately.

### Drachenstein Webapp und Web Push

Das Manifest und der Service Worker können mit deaktiviertem Web Push ausgerollt werden. Der Worker verarbeitet Systembenachrichtigungen. Seiten, Lesestände und private Nachrichten werden weiterhin über HTTPS geladen.

Für die erste Bereitstellung ein verifiziertes Datenbank-Backup anlegen und die Migration im Wartungsfenster ausführen. Die Umstellung von `messages` auf InnoDB baut die Tabelle um und kann währenddessen Schreibvorgänge blockieren. Nach der Migration bestehende Konversationen öffnen und die Migration sowie die Tabellen-Engine prüfen. Den Engine-Wechsel bei einem Code-Rollback beibehalten, solange neue Releases die transaktionale Zustellung verwenden.

Push mit einem eigenen VAPID-Schlüsselpaar pro Umgebung vorbereiten. Im Anwendungsverzeichnis lassen sich die Werte für `WEB_PUSH_PUBLIC_KEY` und `WEB_PUSH_PRIVATE_KEY` erzeugen:

```bash
php -r 'require "vendor/autoload.php"; $keys = \Minishlink\WebPush\VAPID::createVapidKeys(); printf("WEB_PUSH_PUBLIC_KEY=%s\nWEB_PUSH_PRIVATE_KEY=%s\n", $keys["publicKey"], $keys["privateKey"]);'
```

Die Schlüssel in der geschützten gemeinsamen `.env` ablegen und `WEB_PUSH_SUBJECT` auf die öffentliche HTTPS-Adresse der jeweiligen Umgebung setzen. Der private Schlüssel gehört ausschließlich auf den Server. Die CLI benötigt PHP mit cURL, mbstring und OpenSSL. Für die Worker-Zeitbegrenzung muss PCNTL vorhanden sein. Das Hosting muss ausgehendes HTTPS zu den Browser-Pushdiensten erlauben. Eine absichtliche VAPID-Rotation erfordert eine erneute Aktivierung auf den Geräten.

Einen Prozessmanager den Worker aus `~/html/drakestrin/current` starten und nach einem Exit neu starten lassen. In der lokalen Deployer-Konfiguration sorgt `after('deploy:publish', 'artisan:queue:restart');` dafür, dass Laravel-Worker beim Releasewechsel neu starten.

```bash
php artisan queue:work database --queue=web-push --sleep=1 --timeout=20
```

Falls nur Cron verfügbar ist, einen separaten Eintrag im Minutentakt ausführen. Falls der Host einen eigenen Pfad zur PHP-CLI vorgibt, diesen in Produktion einsetzen.

```cron
* * * * * cd "$HOME/html/drakestrin/current" && flock -n "$HOME/html/drakestrin/shared/web-push.lock" php artisan queue:work database --queue=web-push --stop-when-empty --max-time=50 --timeout=20
```

Lokal startet `docker compose --profile web-push up -d --build app web-push-worker` aus `devop` den Worker. `php artisan notifications:queue-status` meldet die Anzahl ausstehender Jobs, das Alter des ältesten fälligen Jobs und Zustellfehler der vergangenen 24 Stunden als JSON. Der Befehl endet mit Status 1, sobald ein fälliger Job mindestens zwei Minuten wartet oder ein aktueller Fehler vorliegt. Dann Worker, PHP-Konfiguration, HTTPS-Ausgang und die fehlgeschlagenen Jobs prüfen. Die Fehler enthalten Statuscodes, keine Endpunkte oder Nachrichtentexte.

Auf Staging `WEB_PUSH_ENABLED=true` setzen, die Laravel-Konfiguration neu cachen und den Worker neu starten. Mit zwei Konten eine Nachricht und einen Beitrag zu einem abonnierten Thema erstellen. Danach den Quelltab schließen und jeweils Zustellung sowie Klickziel auf Android in Chrome, auf iPhone/iPad in der installierten Webapp und in Desktop-Chrome, Edge, Firefox und Safari prüfen. Den gesperrten Bildschirm, das Lesen auf einem anderen Gerät sowie den Widerruf und Kontowechsel mitprüfen. Für den Produktionspiloten die IDs des Testkreises kommasepariert in `WEB_PUSH_PILOT_USER_IDS` eintragen. Das Feld nach bestandener Abnahme für die allgemeine Freigabe leeren. Zum Abschalten `WEB_PUSH_ENABLED=false` setzen. Nach jeder dieser Konfigurationsänderungen Laravel-Konfiguration neu cachen und Worker neu starten.

Die automatisierten Webapp- und Service-Worker-Prüfungen laufen gegen die isolierte Docker-Testdatenbank mit `sh devop/run-browser-tests.sh notifications`. Sie simulieren die Browserberechtigung und das Push-Ereignis. Die Geräteabnahme prüft die tatsächliche Zustellung über die Pushdienste und das Betriebssystem.
