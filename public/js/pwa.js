(() => {
    const worker = window.isSecureContext && 'serviceWorker' in navigator
        ? navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).catch(() => null)
        : Promise.resolve(null);
    const settings = document.querySelector('[data-push-settings]');
    const check = document.querySelector('[data-push-check]');
    const appleMobile = /iPad|iPhone|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;

    function headers() {
        return {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        };
    }

    function urlBase64(bytes) {
        return btoa(String.fromCharCode(...new Uint8Array(bytes))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    async function endpointHash(endpoint) {
        const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(endpoint));
        return Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
    }

    async function isRegistered(subscription, vapidKey, currentHash) {
        return Notification.permission === 'granted'
            && subscription
            && urlBase64(subscription.options.applicationServerKey) === vapidKey
            && await endpointHash(subscription.endpoint) === currentHash;
    }

    if (check && 'Notification' in window && 'PushManager' in window) {
        const checkDevice = async () => {
            if (!await worker) return;
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.getSubscription();
            check.hidden = Boolean(await isRegistered(subscription, check.dataset.vapidKey, check.dataset.pushCheck));
        };
        window.addEventListener('focus', () => checkDevice().catch(() => {}));
        checkDevice().catch(() => {});
    }

    if (!settings) return;

    const activate = settings.querySelector('[data-push-activate]');
    const status = settings.querySelector('[data-push-status]');
    const localRemove = settings.querySelector('[data-push-remove-current]');

    async function setup() {
        if (appleMobile && !standalone) {
            status.textContent = 'Öffne Drachenstein vom Home-Bildschirm, um Benachrichtigungen zu aktivieren.';
            return;
        }

        if (!('Notification' in window) || !('PushManager' in window)) {
            status.textContent = 'Dieser Browser unterstützt hier keine Systembenachrichtigungen.';
            return;
        }

        if (!await worker) {
            status.textContent = 'Die Webapp konnte nicht geladen werden. Lade die Seite erneut über HTTPS.';
            return;
        }

        const registration = await navigator.serviceWorker.ready;
        let subscription;

        async function refresh() {
            if (Notification.permission === 'denied') {
                activate.hidden = true;
                status.textContent = 'Benachrichtigungen sind blockiert. Erlaube sie in den Browser- oder Systemeinstellungen.';
                return;
            }

            subscription = await registration.pushManager.getSubscription();
            const registered = await isRegistered(subscription, settings.dataset.vapidKey, settings.dataset.currentHash);

            activate.hidden = Boolean(registered);
            status.textContent = registered
                ? 'Systembenachrichtigungen sind für dieses Gerät aktiviert.'
                : 'Du kannst Systembenachrichtigungen für dieses Gerät aktivieren.';
        }

        activate.addEventListener('click', async () => {
            activate.disabled = true;
            try {
                if (subscription && urlBase64(subscription.options.applicationServerKey) !== settings.dataset.vapidKey) {
                    await subscription.unsubscribe();
                    subscription = null;
                    status.textContent = 'Die Registrierung wurde erneuert. Klicke erneut auf Aktivieren.';
                    return;
                }

                // Start subscribe directly in the click handler so WebKit retains the user gesture.
                subscription ??= await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: settings.dataset.vapidKey,
                });
                const browserData = subscription.toJSON();
                const response = await fetch(settings.dataset.pushSettings, {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({ endpoint: browserData.endpoint, keys: browserData.keys }),
                });

                if (response.status === 409) {
                    await subscription.unsubscribe();
                    subscription = null;
                    status.textContent = 'Die bisherige Browser-Registrierung wurde entfernt. Klicke erneut auf Aktivieren.';
                    return;
                }
                if (!response.ok) throw new Error('registration failed');

                window.location.reload();
            } catch {
                if (Notification.permission === 'denied') {
                    await refresh();
                } else {
                    status.textContent = 'Die Benachrichtigungen konnten nicht aktiviert werden. Bitte versuche es erneut.';
                }
            } finally {
                activate.disabled = false;
            }
        });

        if (localRemove) {
            localRemove.addEventListener('submit', async event => {
                event.preventDefault();
                const button = localRemove.querySelector('button');
                button.disabled = true;
                try {
                    const response = await fetch(localRemove.action, { method: 'DELETE', headers: headers() });
                    if (!response.ok) throw new Error('revocation failed');

                    // The server has stopped sending even if local browser cleanup fails.
                    await registration.pushManager.getSubscription().then(device => device?.unsubscribe()).catch(() => {});
                    window.location.reload();
                } catch {
                    status.textContent = 'Das Gerät konnte nicht entfernt werden. Bitte versuche es erneut.';
                    button.disabled = false;
                }
            });
        }

        const refreshStatus = () => refresh().catch(() => {
            status.textContent = 'Der Gerätestatus konnte nicht geprüft werden. Lade die Seite erneut.';
        });
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !activate.disabled) refreshStatus();
        });
        await refreshStatus();
    }

    setup().catch(() => {
        status.textContent = 'Die Benachrichtigungseinstellungen konnten nicht geladen werden.';
    });
})();
