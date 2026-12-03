// @ts-check
/* Web push: shows the notification and opens its link; loaded by sw.js. */

sw.addEventListener('push', (event) => {
    event.waitUntil(showPushNotification(event));
});

/**
 * A push event must end in a visible notification or the browser posts its own
 * "site updated in the background" one. The notification is built from the
 * push payload alone ({title, body, icon, url, timestamp}); a payload-less push
 * gets the generic one.
 *
 * @param {PushEvent} event
 */
async function showPushNotification(event) {
    let data = null;

    try {
        data = event.data ? event.data.json() : null;
    } catch {
        data = null;
    }

    let notificationUrl = '/';
    if (data && data.url) {
        try {
            const parsed = new URL(data.url, sw.location.origin);
            if (parsed.origin === sw.location.origin) {
                notificationUrl = parsed.pathname + parsed.search;
            }
        } catch {
            notificationUrl = '/';
        }
    }

    const title = data && data.title ? String(data.title).slice(0, 200) : 'Flute';

    // Optional buttons: [{action, title, url}]; each opens its own same-origin url.
    const actions = [];
    /** @type {Record<string, string>} */
    const actionUrls = {};
    for (const item of (data && Array.isArray(data.actions) ? data.actions : []).slice(0, 2)) {
        if (!item || !item.action || !item.title) continue;
        const id = String(item.action).slice(0, 40);
        actions.push({ action: id, title: String(item.title).slice(0, 40) });
        actionUrls[id] = item.url || notificationUrl;
    }

    return sw.registration.showNotification(title, /** @type {NotificationOptions} */ ({
        body: String((data && data.body) || '').slice(0, 500),
        icon: (data && data.icon) || '/assets/img/logo.ico',
        badge: '/assets/img/logo.ico',
        data: { url: notificationUrl, actions: actionUrls },
        vibrate: [100, 50, 100],
        // A payload `tag` groups: a later notification with the same tag replaces the earlier one.
        tag: data && data.tag ? 'flute-' + String(data.tag).slice(0, 60) : 'flute-' + ((data && data.timestamp) || Date.now()),
        actions,
    }));
}

sw.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const rawUrl = event.notification.data?.actions?.[event.action] || event.notification.data?.url || '/';

    let targetUrl;
    try {
        const parsed = new URL(rawUrl, sw.location.origin);
        targetUrl = parsed.origin === sw.location.origin ? parsed.href : sw.location.origin + '/';
    } catch {
        targetUrl = sw.location.origin + '/';
    }

    event.waitUntil(
        sw.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then(async (windowClients) => {
                for (const client of windowClients) {
                    if (client.url.startsWith(sw.location.origin) && 'focus' in client) {
                        // navigate() rejects for clients this worker does not
                        // control; focusing the tab is still the right outcome.
                        if ('navigate' in client) {
                            await client.navigate(targetUrl).catch(() => {});
                        }

                        return client.focus();
                    }
                }

                return sw.clients.openWindow(targetUrl);
            }),
    );
});
