// @ts-check

(function () {
    'use strict';

    var AUTH_CHECK_INTERVAL = 10000;
    var VISIBILITY_POLL_INTERVAL = 15000;
    var LOGOUT_RELOAD_DELAY = 1000;

    /** @type {string|null|undefined} */
    var authToken = null;
    var authTokenInitialized = false;
    var authCheckPending = false;
    /** @type {number|null} */
    var pollTimer = null;

    /** @param {Response} response */
    function readAuthToken(response) {
        if (!response || !response.headers) return;

        var newToken = response.headers.get('Auth-Token');
        if (!newToken) return;

        if (!authTokenInitialized) {
            authToken = newToken;
            authTokenInitialized = true;

            return;
        }

        if (authToken === newToken) return;

        authToken = newToken;

        // The session changed in another tab. Give a pending logout a moment to settle
        // server-side, then reload so the whole shell matches the new session.
        if (response.headers.get('Is-Logged-In') === 'false') {
            setTimeout(function () { window.location.reload(); }, LOGOUT_RELOAD_DELAY);

            return;
        }

        window.location.reload();
    }

    function checkAuthStatus() {
        if (document.hidden || authCheckPending) return;

        authCheckPending = true;
        fetch(u('api/auth/check'), {
            method: 'HEAD',
            cache: 'no-store',
            priority: 'low',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(readAuthToken)
            .catch(function (error) { console.error('Auth status check failed:', error); })
            .finally(function () { authCheckPending = false; });
    }

    function startAuthCheck() {
        authToken = document.querySelector('meta[name="auth-token"]')?.getAttribute('content');
        if (!authToken) return;

        setInterval(checkAuthStatus, AUTH_CHECK_INTERVAL);
    }

    function pollTick() {
        if (!document.hidden) document.body.dispatchEvent(new CustomEvent('visibilityPoll'));
    }

    function startPolling() {
        if (!pollTimer) pollTimer = setInterval(pollTick, VISIBILITY_POLL_INTERVAL);
    }

    function stopPolling() {
        if (!pollTimer) return;

        clearInterval(pollTimer);
        pollTimer = null;
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            stopPolling();

            return;
        }

        pollTick();
        startPolling();
    });

    startAuthCheck();
    startPolling();
})();
