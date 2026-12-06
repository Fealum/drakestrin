const notificationsPath = '/benachrichtigungen';

function notificationUrl(path) {
    if (typeof path === 'string' && /^\/benachrichtigungen\/oeffnen\/[A-Za-z0-9_-]{1,2048}$/.test(path)) {
        return new URL(path, self.location.origin).href;
    }

    return new URL(notificationsPath, self.location.origin).href;
}

self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

self.addEventListener('push', event => {
    let payload;
    try {
        payload = event.data?.json();
    } catch {
        // Even an unreadable push needs a visible notification on Apple platforms.
    }

    event.waitUntil(self.registration.showNotification('Drachenstein', {
        body: typeof payload?.body === 'string' ? payload.body : 'Neue Benachrichtigung',
        icon: '/pwa/icon-192.png',
        tag: typeof payload?.tag === 'string' ? payload.tag : undefined,
        data: { path: payload?.path },
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const url = notificationUrl(event.notification.data?.path);

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const existing = windows.find(client => client.url === url);
        return existing ? existing.focus() : self.clients.openWindow(url);
    })());
});
