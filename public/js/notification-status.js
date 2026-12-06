(() => {
    const status = document.querySelector('[data-notification-status]');
    if (!status) return;

    const messages = status.querySelector('[data-notification-messages]');
    const threads = status.querySelector('[data-notification-threads]');
    const announcement = status.querySelector('[data-notification-announcement]');
    let pending = false;
    let lastRequest = 0;
    let signedOut = false;

    async function refresh() {
        if (signedOut || pending || document.hidden || Date.now() - lastRequest < 1000) return;

        lastRequest = Date.now();
        pending = true;
        const request = new AbortController();
        const timeout = window.setTimeout(() => request.abort(), 10000);
        try {
            const response = await fetch(status.dataset.notificationStatus, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
                signal: request.signal,
            });

            if (response.status === 401) {
                signedOut = true;
                messages.hidden = true;
                threads.hidden = true;
                return;
            }

            if (!response.ok) return;
            const unread = await response.json();
            const updates = [];
            if (messages.hidden && unread.private_messages) updates.push('Neue private Nachrichten.');
            if (threads.hidden && unread.subscribed_threads) updates.push('Neue Beiträge in abonnierten Themen.');

            messages.hidden = !unread.private_messages;
            threads.hidden = !unread.subscribed_threads;
            announcement.textContent = updates.join(' ');
        } catch {
            // Keep the last known state until the next successful refresh.
        } finally {
            window.clearTimeout(timeout);
            pending = false;
        }
    }

    window.setInterval(refresh, 30000);
    window.addEventListener('focus', refresh);
    window.addEventListener('pageshow', event => {
        if (event.persisted) refresh();
    });
    document.addEventListener('visibilitychange', refresh);
})();
