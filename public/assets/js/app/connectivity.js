// @ts-check
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker
            .register('/sw.js')
            .then(function (registration) {
                registration.update().catch(function () {});

                if (registration.waiting) {
                    registration.waiting.postMessage({ type: 'SKIP_WAITING' });
                }

                registration.addEventListener('updatefound', function () {
                    const worker = registration.installing;
                    if (!worker) return;

                    worker.addEventListener('statechange', function () {
                        if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                            worker.postMessage({ type: 'SKIP_WAITING' });
                        }
                    });
                });
            })
            .catch(function (err) {
                console.warn('ServiceWorker registration failed:', err);
            });
    });
}

window.addEventListener('online', function () {
    document.body.classList.remove('offline');
    if (window.location.pathname === '/offline') {
        window.location.href = '/';
    }
});

window.addEventListener('offline', function () {
    document.body.classList.add('offline');
});
