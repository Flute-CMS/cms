// @ts-check

/**
 * Uses fetch with an explicit CSRF header: jQuery's prefilter only existed after htmx's onLoad.
 *
 * @param {string} path
 * @param {string} method
 * @returns {Promise<Response>}
 */
function notificationRequest(path, method) {
    /** @type {Record<string, string>} */
    var headers = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (method !== 'GET') {
        headers['X-CSRF-Token'] = csrfToken();
    }

    return fetch(appUrl(path), {
        method: method,
        credentials: 'same-origin', cache: 'no-store',
        headers: headers,
    });
}

/**
 * @param {string} path
 * @returns {Promise<unknown[]>}
 */
function fetchNotificationList(path) {
    return notificationRequest(path, 'GET')
        .then(function (response) {
            if (!response.ok) {
                throw new Error('HTTP error! status: ' + response.status);
            }

            return response.json();
        })
        .then(function (data) {
            return Array.isArray(data && data.result) ? data.result : [];
        })
        .catch(function (error) {
            console.warn('Notifications request failed:', error);

            return [];
        });
}

/**
 * @param {string} tip
 * @returns {Promise<Response>}
 */
function completeTip(tip) {
    return fetch(appUrl('api/tip/complete'), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ tip: tip }),
    });
}

/**
 * @returns {Promise<unknown[]>}
 */
function getNotifications() {
    return fetchNotificationList('api/notifications/unread');
}

/**
 * @returns {Promise<unknown[]>}
 */
function getAllNotifications() {
    return fetchNotificationList('api/notifications/all');
}

/**
 * @returns {Promise<Response>}
 */
function clearNotifications() {
    return notificationRequest('api/notifications', 'DELETE');
}

/**
 * @param {string|number} id
 * @returns {Promise<Response>}
 */
function readNotification(id) {
    return notificationRequest('api/notifications/' + id, 'PUT');
}

/**
 * @param {string|number} id
 * @returns {Promise<Response>}
 */
function deleteNotification(id) {
    return notificationRequest('api/notifications/' + id, 'DELETE');
}

window.completeTip = completeTip;
window.getNotifications = getNotifications;
window.getAllNotifications = getAllNotifications;
window.clearNotifications = clearNotifications;
window.readNotification = readNotification;
window.deleteNotification = deleteNotification;
