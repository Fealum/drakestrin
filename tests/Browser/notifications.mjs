import assert from 'node:assert/strict';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');

const baseURL = process.env.BROWSER_BASE_URL || 'http://test-web:8001';
const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
    args: ['--no-sandbox', '--unsafely-treat-insecure-origin-as-secure=' + baseURL],
});

const context = await browser.newContext({ baseURL });
const page = await context.newPage();
await page.clock.install();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
await context.addInitScript(() => {
    Object.defineProperty(Notification, 'permission', {
        configurable: true,
        get: () => sessionStorage.getItem('notification-test-permission') || 'default',
    });
    if ('PushManager' in window) {
        PushManager.prototype.getSubscription = async function () {
            return null;
        };
        PushManager.prototype.subscribe = async function ({ userVisibleOnly, applicationServerKey }) {
            window.testPushOptions = { userVisibleOnly, applicationServerKey };
            return {
                toJSON: () => ({
                    endpoint: 'https://fcm.googleapis.com/fcm/send/testing-browser',
                    keys: { p256dh: applicationServerKey, auth: 'c2l4dGVlbi10ZXN0LWtleQ' },
                }),
            };
        };
    }
});

try {
    const home = await page.goto('/');
    assert.ok(home?.ok());
    assert.equal(await page.locator('link[rel=manifest]').getAttribute('href'), '/manifest.webmanifest');
    const manifest = await context.request.get('/manifest.webmanifest');
    assert.ok(manifest.ok());
    assert.equal((await manifest.json()).display, 'standalone');
    for (const { src } of (await manifest.json()).icons) assert.ok((await context.request.get(src)).ok());

    await page.locator('#userbar input[name="email"]').fill('composer-browser@example.test');
    await page.locator('#userbar input[name="password"]').fill('browser-test-only');
    await Promise.all([
        page.waitForNavigation(),
        page.locator('#userbar input[type="submit"]').click(),
    ]);

    const messages = page.locator('[data-notification-messages]');
    const threads = page.locator('[data-notification-threads]');
    await messages.waitFor({ state: 'hidden' });
    await threads.waitFor({ state: 'hidden' });

    let unread = { private_messages: true, subscribed_threads: true };
    await page.route('/benachrichtigungen/status', route => route.fulfill({ json: unread }));
    await page.evaluate(() => window.dispatchEvent(new Event('focus')));
    await messages.waitFor({ state: 'visible' });
    await threads.waitFor({ state: 'visible' });
    assert.match(await page.locator('[data-notification-announcement]').innerText(), /Neue private Nachrichten.*Neue Beiträge/);
    unread = { private_messages: false, subscribed_threads: false };
    await page.clock.runFor(30000);
    await messages.waitFor({ state: 'hidden' });
    await threads.waitFor({ state: 'hidden' });

    await page.goto('/benachrichtigungen');
    assert.ok((await page.evaluate(() => navigator.serviceWorker.ready.then(worker => worker.active.scriptURL))).endsWith('/sw.js'));
    const activate = page.getByRole('button', { name: 'Benachrichtigungen auf diesem Gerät aktivieren' });
    const status = page.locator('[data-push-status]');
    await activate.waitFor();
    assert.match(await status.innerText(), /aktivieren/);
    await page.evaluate(() => sessionStorage.setItem('notification-test-permission', 'denied'));
    await page.reload();
    await page.getByText('Benachrichtigungen sind blockiert.', { exact: false }).waitFor();
    assert.equal(await activate.isVisible(), false);
    await page.evaluate(() => sessionStorage.removeItem('notification-test-permission'));
    await page.reload();
    await activate.waitFor();

    const registration = page.waitForResponse(response => response.url().endsWith('/benachrichtigungen/geraete'));
    await activate.click();
    assert.equal((await registration).status(), 200);
    await page.getByRole('heading', { name: /registriert am/ }).waitFor();
    assert.equal(await page.getByText('Beiträge in abonnierten Themen', { exact: true }).locator('input').isChecked(), true);
    assert.deepEqual(errors, []);

    const worker = context.serviceWorkers().find(entry => entry.url().endsWith('/sw.js'));
    assert.ok(worker);
    const received = await worker.evaluate(async () => {
        let displayed;
        let destination;
        let focused = false;
        self.registration.showNotification = async (title, options) => { displayed = { title, ...options }; };
        self.clients.matchAll = async () => [];
        self.clients.openWindow = async url => { destination = url; };

        const dispatch = async (type, fields) => {
            const event = new Event(type);
            let task;
            Object.assign(event, fields, { waitUntil: promise => { task = promise; } });
            self.dispatchEvent(event);
            await task;
        };
        const path = '/benachrichtigungen/oeffnen/1A_b-c';
        await dispatch('push', { data: { json: () => ({ path, body: 'Neue private Nachricht', tag: 'shared' }) } });
        await dispatch('notificationclick', { notification: { data: displayed.data, close() {} } });
        const opened = destination;
        self.clients.matchAll = async () => [{ url: opened, focus: async () => { focused = true; } }];
        await dispatch('notificationclick', { notification: { data: displayed.data, close() {} } });
        await dispatch('notificationclick', { notification: { data: { path: '//example.test' }, close() {} } });
        return { displayed, opened, destination, focused };
    });

    assert.equal(received.displayed.body, 'Neue private Nachricht');
    assert.equal(received.displayed.tag, 'shared');
    assert.equal(received.opened, baseURL + '/benachrichtigungen/oeffnen/1A_b-c');
    assert.equal(received.destination, baseURL + '/benachrichtigungen');
    assert.equal(received.focused, true);
    console.log('Live-Hinweise, Berechtigungszustände und Service-Worker-Klickpfad geprüft.');
} finally {
    await browser.close();
}
